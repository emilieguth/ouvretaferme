<?php
namespace financialYear;

/**
 * Les factures non parvenues et les factures à établir que la clôture sait proposer (bout 39a de
 * l'étude de l'engagement) : lues, jamais écrites ici. Trois familles, à la date de fin d'exercice.
 *
 * - Les factures électroniques reçues après la clôture dont la période de service commence dans
 *   l'exercice : une charge de l'exercice, sa dette au fournisseur. Une période qui déborde sur
 *   l'exercice suivant est ramenée à sa part de l'exercice, en jours, comme `DeferralLib` ramène une
 *   charge constatée d'avance. Un avoir vaut en négatif.
 * - Les ventes livrées dans l'exercice et facturées après : un produit de l'exercice, sa créance sur le
 *   client. La pièce est la facture, datée après la clôture, mais la ligne porte la vente : c'est elle
 *   qui dit ce qui a été livré et quand.
 * - Les ventes livrées dans l'exercice et encaissées au cahier de caisse après (D7) : la journée du
 *   cahier reste la pièce, datée de l'encaissement, donc la vente n'est entrée nulle part avant la
 *   clôture. Les montants sont ceux de la ligne du cahier, les comptes ceux de la vente, ajustés au
 *   montant de la ligne comme le cahier le fait à l'export.
 *
 * Les comptes viennent de la même répartition que celle des générateurs de l'import
 * (`RatioTransactionLib`, à l'engagement, sans règlement) : ce que l'écran montre est ce que
 * l'import aurait écrit. Une structure non assujettie voit ses achats en charge pour leur TTC, sans
 * TVA, par ce même chemin.
 *
 * Aucun filtre sur l'empreinte comptable des factures électroniques et des factures de vente : une
 * pièce importée dans l'exercice suivant reste une charge ou un produit de celui-ci. Une vente qui
 * porte déjà une empreinte est en revanche entrée quelque part, elle n'est plus à constater.
 *
 * Ces trois familles sont derrière `FinancialYear::isAccrualEnabled()`, comme tout l'engagement. La
 * trésorerie a les siennes, les pièces de l'exercice encore dues au dernier jour (`getCandidates()`).
 *
 * Le module `invoicing` et le cahier de caisse vivent dans la base de la structure, les ventes et les
 * factures dans la base commune : deux requêtes, jamais une jointure.
 *
 * L'utilisateur choisit (bout 39e) : chaque candidate porte une case, et une facture non parvenue
 * qui n'est arrivée par aucun de ces chemins se saisit à la main, avec son tiers, son libellé, son
 * compte et ses montants. Le groupe d'écritures passé est la seule mémoire de ce choix : une
 * candidate dont la pièce y est se relit cochée, une candidate qui n'y est pas décochée, une ligne
 * saisie s'y relit avec ce qu'elle portait. Aucune table de choix.
 */
class ClosingAccrualLib {

	/** Une charge de l'exercice dont la facture est arrivée après : dette au fournisseur. */
	const FAMILY_SUPPLIER = 'fnp';
	/** Un produit de l'exercice dont la facture ou l'encaissement est venu après : créance sur le client. */
	const FAMILY_CUSTOMER = 'fae';

	const SOURCE_INVOICING = 'invoicing';
	const SOURCE_SALE = 'sale';
	/** Une facture de vente de l'exercice, en trésorerie : elle est sa propre pièce. */
	const SOURCE_INVOICE = 'invoice';
	const SOURCE_CASH = 'cash';
	/** Saisie à la main dans le point, ou relue du groupe passé : aucune pièce d'origine. */
	const SOURCE_MANUAL = 'manual';
	/** Un justificatif d'achat de l'exercice que rien n'a rattaché au dernier jour (L3d) : sa facture est arrivée, pas son règlement. */
	const SOURCE_PROOF = 'proof';
	/**
	 * La part livrée d'une souscription d'abonnement (`getPassSales()`) : elle n'a pas de pièce à elle, la vente de
	 * souscription portant toutes les livraisons.
	 */
	const SOURCE_PASS = 'pass';
	/**
	 * En trésorerie, les acomptes d'une souscription repris en produit pour sa part livrée (`getUnsettledPasses()`). Une
	 * source à elle et non une seconde candidate `SOURCE_PASS` : la clé d'une candidate se fait de sa source et de son id
	 * (`getKey()`), et les deux lignes d'une même souscription se cochent chacune de son côté.
	 */
	const SOURCE_PASS_DEPOSIT = 'pass-deposit';
	/**
	 * Un acompte d'achat sans facture définitive au dernier jour (`getPurchaseDeposits()`) : sa commande, si elle était
	 * livrée, est une charge de l'exercice que sa facture n'a pas encore apportée.
	 */
	const SOURCE_PURCHASE_DEPOSIT = 'purchase-deposit';

	/** En trésorerie, une pièce encore due au dernier jour dont un règlement est rapproché d'une opération bancaire datée après. */
	const SETTLEMENT_BANK = 'bank';
	/** Réglée après le dernier jour sans opération bancaire : la date est celle de la saisie, qui peut être tardive. */
	const SETTLEMENT_LATE = 'late';
	/** Aucun règlement après le dernier jour. */
	const SETTLEMENT_NONE = 'none';

	/**
	 * Les groupes de l'écran de trésorerie, dans l'ordre où il les montre : les pièces datées d'un
	 * exercice précédent en tête, achats et ventes ensemble de la plus ancienne à la plus récente
	 * (applyPrevious()), puis les achats, puis les ventes rangées par ce qui prouve qu'elles étaient dues
	 * au dernier jour, de la preuve la plus forte à l'absence de preuve, et les saisies à la main sous
	 * leur famille. Les acomptes de souscription repris en produit viennent après les ventes, dans leur
	 * groupe : ils sont encaissés, aucun titre des ventes ne les dit.
	 */
	const GROUP_PREVIOUS = 'previous';
	const GROUP_SUPPLIER = 'supplier';
	const GROUP_SUPPLIER_MANUAL = 'supplier-manual';
	const GROUP_SUPPLIER_DEPOSIT = 'supplier-deposit';
	const GROUP_CUSTOMER_BANK = 'customer-bank';
	const GROUP_CUSTOMER_LATE = 'customer-late';
	const GROUP_CUSTOMER_NONE = 'customer-none';
	const GROUP_CUSTOMER_MANUAL = 'customer-manual';
	const GROUP_CUSTOMER_DEPOSIT = 'customer-deposit';

	const GROUPS = [self::GROUP_PREVIOUS, self::GROUP_SUPPLIER, self::GROUP_SUPPLIER_MANUAL, self::GROUP_SUPPLIER_DEPOSIT, self::GROUP_CUSTOMER_BANK, self::GROUP_CUSTOMER_LATE, self::GROUP_CUSTOMER_NONE, self::GROUP_CUSTOMER_MANUAL, self::GROUP_CUSTOMER_DEPOSIT];

	/**
	 * Les candidates de l'exercice, dans l'ordre des familles puis des dates.
	 *
	 * Chaque ligne porte les mêmes clés quelle que soit sa famille : `family`, `source`, `id`, `key`
	 * (la famille, la source et l'id, ce que la case de l'écran poste), `name` (le tiers), `document`,
	 * `documentDate`, `deliveredAt`, `periodStartDate`, `periodEndDate`, `daysInYear`, `daysTotal`,
	 * `amountExcludingVat`, `vat`, `amountIncludingVat`, `accounts` (`[numéro => ['amountExcludingVat',
	 * 'vat']]`), la pièce d'où elle vient sous `eInvoicing`, `eInvoice`, `eSale` ou `eCash`, les autres vides,
	 * pour que l'écran y mène, `isAccountMissing` quand une part n'a pas de compte, et son état,
	 * `isChecked` et `isNew`, que `applyWritten()` ou
	 * `applySelection()` posent : à la lecture tout est coché, rien n'est neuf, sauf en trésorerie
	 * (`isCheckedByDefault()`). Ce qui n'a pas de sens pour une famille vaut NULL. Les comptes de
	 * l'écriture viennent avec elle : `counterpartLabel`, le compte du tiers, et `vatLabels`, le
	 * compte de TVA de chacun de ses comptes, et `vatDeducted`, la part de cette TVA qu'une déclaration a
	 * déjà déduite et que l'écriture solde au 44585, sous les seuls comptes qu'elle couvre
	 * (`getVatDeducted()`). En trésorerie, elle dit aussi ce qui la range à l'écran :
	 * `settlement` (`SETTLEMENT_*`), le règlement qui en décide sous `ePaymentDeciding` avec sa date
	 * comptable `paymentDate`, et le nombre de ses autres règlements, `paymentsOther`.
	 *
	 * Deux jeux de sources. À l'engagement, les pièces arrivées après la clôture pour ce que
	 * l'exercice a livré ou reçu. En trésorerie (lot créances et dettes de la clôture), les pièces
	 * de l'exercice encore dues au dernier jour : leur produit ou leur charge n'est entré nulle part,
	 * le règlement seul l'apportant. Un exercice de type engagement dont la porte est fermée n'a que
	 * la saisie à la main, et le livre des recettes n'a pas le point. Hors du livre, les trois reçoivent
	 * aussi les acomptes d'achat sans facture définitive (getPurchaseDeposits()).
	 *
	 * En trésorerie, les pièces des exercices qui précèdent sans interruption, tenus eux aussi en
	 * trésorerie (getCashYearsBefore()), sont proposées tant qu'elles restent dues : l'ouverture a
	 * extourné la constatation de la clôture précédente (`OpeningLib::isReversing()`), et sans une
	 * nouvelle constatation cette extourne retirerait la charge ou le produit de l'exercice. Une pièce
	 * qu'une clôture a constatée sans que l'ouverture suivante l'extourne n'est pas proposée : sa dette
	 * ou sa créance est au bilan par les à-nouveaux (applyPrevious()). Elles portent `isPrevious`,
	 * `previousClosingDate`, le dernier jour de l'exercice précédent, et `isPreviousAccrued` quand sa
	 * clôture les a constatées. Un exercice clos garde la liste que sa clôture a eue, sans elles.
	 */
	public static function getCandidates(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount): array {

		return self::getCandidatesWithExcluded($eStructure, $eFinancialYear, $cAccount)['candidates'];

	}

	/**
	 * Les pièces que la clôture propose (getCandidates()), et sous `excluded` ce que l'écran dit des pièces anciennes
	 * qu'elle ne propose pas :
	 * - `eFinancialYearPrevious`, l'exercice précédent de la suite, vide sans suite ;
	 * - `notReversed`, le nombre et le TTC des pièces qu'une clôture de la suite a constatées sans que l'ouverture suivante
	 *   l'extourne (applyPrevious()) ;
	 * - `repriseFamilies`, `repriseCount` et `repriseAmountIncludingVat`, les familles, le nombre et le TTC des pièces
	 *   encore dues datées de l'exercice qui coupe la suite par ses écritures reprises d'un fichier FEC
	 *   (getCashYearsBefore()), sous `eFinancialYearReprise`. Elles se lisent avec les autres, la borne des lecteurs
	 *   remontant au premier jour de cet exercice, et sont retirées avant d'être marquées.
	 *
	 * @param ?array $passSales Les souscriptions de l'exercice, quand l'appelant les a déjà lues (getPassSales())
	 * @return array{candidates: list<array>, excluded: array}
	 */
	public static function getCandidatesWithExcluded(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount, ?array $passSales = NULL): array {

		$excluded = [
			'eFinancialYearPrevious' => new FinancialYear(),
			'notReversed' => ['count' => 0, 'amountIncludingVat' => 0.0],
			'eFinancialYearReprise' => new FinancialYear(),
			'repriseFamilies' => [],
			'repriseCount' => 0,
			'repriseAmountIncludingVat' => 0.0,
		];

		if($eFinancialYear->isCashReceipts()) {
			return ['candidates' => [], 'excluded' => $excluded];
		}

		if($eFinancialYear->isCashAccounting()) {

			// Un exercice clos garde la liste que sa clôture a eue
			$cFinancialYearBefore = $eFinancialYear->isClosed() ? new \Collection() : self::getCashYearsBefore($eFinancialYear);
			$eFinancialYearReprise = $eFinancialYear->isClosed() ? new FinancialYear() : self::getRepriseYearBefore($eFinancialYear, $cFinancialYearBefore);

			if($eFinancialYearReprise->notEmpty()) {
				$startDate = $eFinancialYearReprise['startDate'];
			} else {
				$startDate = $cFinancialYearBefore->empty() ? $eFinancialYear['startDate'] : $cFinancialYearBefore->last()['startDate'];
			}

			$hashesBefore = self::getAccrualHashes($cFinancialYearBefore);

			$candidates = self::getUnsettled($eStructure, $eFinancialYear, $cAccount, $startDate, $cFinancialYearBefore, $hashesBefore, $passSales);

			if($eFinancialYearReprise->notEmpty()) {

				$candidatesReprise = array_filter($candidates, fn(array $candidate) => $candidate['documentDate'] <= $eFinancialYearReprise['endDate']);
				$candidates = array_values(array_filter($candidates, fn(array $candidate) => $candidate['documentDate'] > $eFinancialYearReprise['endDate']));

				$excluded['eFinancialYearReprise'] = $eFinancialYearReprise;
				$excluded['repriseFamilies'] = array_values(array_unique(array_column($candidatesReprise, 'family')));
				$excluded['repriseCount'] = count($candidatesReprise);
				$excluded['repriseAmountIncludingVat'] = round(array_sum(array_column($candidatesReprise, 'amountIncludingVat')), 2);

			}

			['candidates' => $candidates, 'notReversed' => $excluded['notReversed']] = self::applyPrevious($candidates, $eFinancialYear, $cFinancialYearBefore, $hashesBefore, $cAccount);

			$excluded['eFinancialYearPrevious'] = $cFinancialYearBefore->empty() ? new FinancialYear() : $cFinancialYearBefore->first();

		} else if($eFinancialYear->isAccrualEnabled()) {

			$candidates = array_merge(
				self::getSupplierInvoices($eFinancialYear, $cAccount),
				self::getInvoicedSales($eStructure, $eFinancialYear, $cAccount),
				self::getCashSales($eStructure, $eFinancialYear, $cAccount),
				self::getPasses($eStructure, $eFinancialYear, $cAccount, $passSales),
			);

		} else {
			$candidates = [];
		}

		$candidates = array_merge($candidates, self::getPurchaseDeposits($eStructure, $eFinancialYear, $cAccount));

		foreach($candidates as $index => $candidate) {

			$candidates[$index] += [
				'key' => self::getKey($candidate),
				'eInvoice' => new \selling\Invoice(),
				'eProof' => new \proof\Proof(),
				'isThirdPartyMissing' => FALSE,
				'proofSettlement' => NULL,
				'isChecked' => TRUE,
				'isNew' => FALSE,
				'settlement' => NULL,
				'ePaymentDeciding' => new \payment\Payment(),
				'paymentDate' => NULL,
				'paymentsOther' => 0,
				'vatDeducted' => [],
				'vatDeductedPeriod' => NULL,
				'isPrevious' => FALSE,
				'isPreviousAccrued' => FALSE,
				'previousClosingDate' => NULL,
				'isAccountChosen' => self::isAccountChosen($candidate),
			];

			$candidates[$index] += self::getDefaultLabels($candidate);

			// Une part sans compte de produit ou de charge ne s'écrit pas, le journal refusant une ligne
			// sans compte : la pièce ne se coche pas tant que son article ou sa ligne n'en a pas, comme
			// l'import la laisse de côté (`ImportLib::IGNORED_MISSING_ACCOUNT`).
			$candidates[$index]['isAccountMissing'] = array_key_exists('', $candidate['accounts']);

			if($candidates[$index]['isAccountMissing']) {
				$candidates[$index]['isChecked'] = FALSE;
			}

		}

		// Après les défauts : la relecture d'un acompte constaté cherche sa ligne par sa contrepartie
		if($eFinancialYear->isClosed() === FALSE) {
			$candidates = self::applyPurchaseDepositsPrevious($candidates, $eFinancialYear, $cAccount);
		}

		return ['candidates' => $candidates, 'excluded' => $excluded];

	}

	/**
	 * Les pièces encore dues au dernier jour de l'exercice, datées depuis `$startDate` : le premier jour de
	 * la suite d'exercices en trésorerie qui finit avec lui pour la clôture en trésorerie (getCandidates()),
	 * celui de la première année d'une suite de livres pour le bilan d'entrée qui la suit (EntryBalanceLib),
	 * dont les créances et les dettes viennent de toutes ces années. Les règlements se comptent jusqu'au
	 * dernier jour de l'exercice, quelle que soit la borne.
	 *
	 * `$cFinancialYearBefore` porte les exercices de la suite dont la clôture a pu constater ces pièces :
	 * un justificatif rattaché à leur groupe reste proposé, et la taxe qu'une déclaration de ces exercices a
	 * déduite compte comme celle de l'exercice (`vat\DeclarationPurchaseLib::getDeductedDueAt()`).
	 *
	 * @param array<int, string> $hashesBefore Le groupe de constatation de ces exercices (getAccrualHashes())
	 * @param ?array $passSales Les souscriptions de l'exercice, quand l'appelant les a déjà lues (getPassSales())
	 */
	public static function getUnsettled(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount, string $startDate, \Collection $cFinancialYearBefore = new \Collection(), array $hashesBefore = [], ?array $passSales = NULL): array {

		$customerAccountLabels = \preaccounting\FecLib::getCustomerAccountLabels();

		return array_merge(
			self::getUnsettledInvoicings($eStructure, $eFinancialYear, $cAccount, $startDate, $cFinancialYearBefore),
			self::getUnsettledInvoices($eStructure, $eFinancialYear, $cAccount, $customerAccountLabels, $startDate),
			self::getUnsettledSales($eStructure, $eFinancialYear, $cAccount, $customerAccountLabels, $startDate),
			self::getUnsettledPasses($eStructure, $eFinancialYear, $cAccount, $startDate, $passSales),
			self::getUnsettledProofs($eStructure, $eFinancialYear, $cAccount, $startDate, $hashesBefore),
		);

	}

	/**
	 * Le groupe de constatation écrit par la clôture de chacun des exercices donnés.
	 *
	 * @return array<int, string> Sous l'identifiant de l'exercice, ceux qui n'en ont pas étant absents
	 */
	private static function getAccrualHashes(\Collection $cFinancialYear): array {

		if($cFinancialYear->empty()) {
			return [];
		}

		$hashes = [];

		foreach(Reconciliation::model()
			->select(['financialYear', 'hash'])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereCheckKey(ReconciliationLib::CHECK_ACCRUAL)
			->whereHash('!=', NULL)
			->getCollection() as $eReconciliation) {
			$hashes[$eReconciliation['financialYear']['id']] = $eReconciliation['hash'];
		}

		return $hashes;

	}

	/**
	 * Les exercices qui précèdent l'exercice sans interruption et tenus comme lui en trésorerie, du plus
	 * récent au plus ancien. La suite s'arrête à un exercice à l'engagement, dont la clôture a constaté
	 * sans extourne, à un exercice au livre des recettes, dont le bilan d'entrée de l'exercice qui le suit a
	 * repris les créances et les dettes (`EntryBalanceLib`), à un exercice qui porte des écritures reprises d'un
	 * fichier FEC (`ImportLib::hasImportedOperations()`), dont les à-nouveaux portent déjà ce que le cabinet a
	 * constaté sans que rien le relie aux pièces, et au premier exercice connu.
	 */
	public static function getCashYearsBefore(FinancialYear $eFinancialYear): \Collection {

		return FinancialYearLib::getPreviousContiguous($eFinancialYear, fn(FinancialYear $e) => (self::isCashYear($e) and ImportLib::hasImportedOperations($e) === FALSE));

	}

	private static function isCashYear(FinancialYear $eFinancialYear): bool {
		return ($eFinancialYear->isCashAccounting() and $eFinancialYear->isCashReceipts() === FALSE);
	}

	/**
	 * L'exercice repris d'un fichier FEC qui coupe la suite (getCashYearsBefore()), vide si elle s'arrête ailleurs : celui
	 * qui précède sans interruption le plus ancien de la suite, tenu en trésorerie, que la suite n'a refusé que pour ses
	 * écritures reprises. getAll() le donne sans requête.
	 */
	private static function getRepriseYearBefore(FinancialYear $eFinancialYear, \Collection $cFinancialYearBefore): FinancialYear {

		$cFinancialYear = FinancialYearLib::getPreviousContiguous($cFinancialYearBefore->empty() ? $eFinancialYear : $cFinancialYearBefore->last(), fn(FinancialYear $e) => self::isCashYear($e));

		return $cFinancialYear->empty() ? new FinancialYear() : $cFinancialYear->first();

	}

	/**
	 * Marque les pièces datées d'un exercice précédent (`isPrevious`) et range ces pièces en tête, de la plus
	 * ancienne à la plus récente, les autres gardant leur ordre. Une pièce que la clôture de l'exercice
	 * précédent a constatée (`isPreviousAccrued`) arrive cochée, comme cette clôture l'avait retenue ; une
	 * pièce qu'elle n'a pas constatée arrive décochée : rien ne dit qu'elle restait due à cette date. Un justificatif
	 * constaté reprend le compte que le groupe de l'exercice précédent lui a donné, son seul endroit (applyWritten()).
	 *
	 * Une pièce dont la dernière constatation n'a pas été extournée par l'ouverture qui la suit (getAccrualsBefore())
	 * est retirée : sa dette ou sa créance est restée au 401 ou au 411 par les à-nouveaux, et la constater de nouveau la
	 * compterait deux fois, sa charge ou son produit avec. Son nombre et son TTC reviennent sous `notReversed`, pour que
	 * l'écran le dise.
	 *
	 * @return array{candidates: list<array>, notReversed: array{count: int, amountIncludingVat: float}}
	 */
	private static function applyPrevious(array $candidates, FinancialYear $eFinancialYear, \Collection $cFinancialYearBefore, array $hashesBefore, \Collection $cAccount): array {

		$notReversed = ['count' => 0, 'amountIncludingVat' => 0.0];

		if($cFinancialYearBefore->empty()) {
			return ['candidates' => $candidates, 'notReversed' => $notReversed];
		}

		$ids = [];
		$passDocuments = [self::SOURCE_PASS => [], self::SOURCE_PASS_DEPOSIT => []];

		foreach($candidates as $candidate) {
			if($candidate['documentDate'] < $eFinancialYear['startDate']) {

				$ids[$candidate['source']][] = $candidate['id'];

				if(in_array($candidate['source'], [self::SOURCE_PASS, self::SOURCE_PASS_DEPOSIT], TRUE)) {
					$passDocuments[$candidate['source']][$candidate['document']] = $candidate['id'];
				}

			}
		}

		if($ids === []) {
			return ['candidates' => $candidates, 'notReversed' => $notReversed];
		}

		$eFinancialYearPrevious = $cFinancialYearBefore->first();
		$accruals = self::getAccrualsBefore($eFinancialYear, $cFinancialYearBefore, $hashesBefore);
		$accrued = self::getLatestAccrued($cFinancialYearBefore, $accruals, $ids, $passDocuments);

		$hashPrevious = $accruals[$eFinancialYearPrevious['id']]['hash'];

		$cOperationPrevious = (in_array($eFinancialYearPrevious['id'], $accrued[self::SOURCE_PROOF] ?? [], TRUE) === FALSE)
			? new \Collection()
			: \journal\Operation::model()
				->select(['document', 'accountLabel'])
				->whereHash($hashPrevious)
				->getCollection();

		$previous = [];
		$current = [];

		foreach($candidates as $candidate) {

			if($candidate['documentDate'] >= $eFinancialYear['startDate']) {
				$current[] = $candidate;
				continue;
			}

			$financialYearIdAccrued = $accrued[$candidate['source']][$candidate['id']] ?? NULL;

			if($financialYearIdAccrued !== NULL and $accruals[$financialYearIdAccrued]['isReversed'] === FALSE) {
				$notReversed['count']++;
				$notReversed['amountIncludingVat'] = round($notReversed['amountIncludingVat'] + $candidate['amountIncludingVat'], 2);
				continue;
			}

			$isAccrued = ($financialYearIdAccrued === $eFinancialYearPrevious['id']);

			if($isAccrued and $candidate['source'] === self::SOURCE_PROOF) {

				$eOperation = self::getProofOperationWritten($candidate, $cOperationPrevious);

				if($eOperation->notEmpty()) {
					$candidate = self::setProofAccount($candidate, $eOperation['accountLabel'], $cAccount);
				}

			}

			$previous[] = [
				'isPrevious' => TRUE,
				'isPreviousAccrued' => $isAccrued,
				'previousClosingDate' => $eFinancialYearPrevious['endDate'],
				'isChecked' => $isAccrued,
			] + $candidate;

		}

		// Le tri de PHP est stable : à date égale, les pièces gardent l'ordre de leurs familles
		usort($previous, fn(array $a, array $b) => $a['documentDate'] <=> $b['documentDate']);

		return ['candidates' => array_merge($previous, $current), 'notReversed' => $notReversed];

	}

	/**
	 * Le groupe de constatation de chaque exercice de la suite, et si l'ouverture de l'exercice qui le suit l'a extourné.
	 *
	 * L'extourne se reconnaît à son groupe : l'ouverture contre-passe toutes les lignes de constatation de l'exercice
	 * clos dans un seul groupe, dont le hash finit par les lettres de la constatation et des à-nouveaux
	 * (`OpeningLib::getReversableData()`), et rien d'autre n'écrit ce groupe dans un exercice qui suit un exercice en
	 * trésorerie. Elle manque quand le journal du groupe a été décoché à l'ouverture, et quand le groupe a été écrit
	 * après elle, dans l'exercice rouvert. Un groupe présent à l'ouverture est celui d'aujourd'hui : l'ouverture exige
	 * l'exercice précédent clos (`FinancialYear::acceptOpen()`), et la clôture a numéroté le groupe, qui ne se reprend
	 * plus.
	 *
	 * @param array<int, string> $hashesBefore getAccrualHashes()
	 * @return array<int, array{hash: ?string, isReversed: bool}> Sous l'identifiant de chaque exercice de la suite
	 */
	private static function getAccrualsBefore(FinancialYear $eFinancialYear, \Collection $cFinancialYearBefore, array $hashesBefore): array {

		// L'exercice qui suit chacun : l'exercice clôturé pour le plus récent, le précédent de la suite pour les autres
		$financialYearIdsNext = array_merge([$eFinancialYear['id']], $cFinancialYearBefore->getIds());

		$financialYearIdsReversing = \journal\Operation::model()
			->select('financialYear')
			->whereFinancialYear('IN', array_slice($financialYearIdsNext, 0, $cFinancialYearBefore->count()))
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL.\journal\JournalSetting::HASH_LETTER_RETAINED)
			->group('financialYear')
			->getColumn('financialYear')
			->getIds();

		$accruals = [];

		foreach($cFinancialYearBefore->getIds() as $rank => $financialYearId) {

			$hash = $hashesBefore[$financialYearId] ?? NULL;

			$accruals[$financialYearId] = [
				'hash' => $hash,
				'isReversed' => ($hash !== NULL and in_array($financialYearIdsNext[$rank], $financialYearIdsReversing, TRUE)),
			];

		}

		return $accruals;

	}

	/**
	 * L'exercice de la suite dont la clôture a constaté en dernier chacune des pièces données, par source puis par id :
	 * une facture ou une vente par ses traces (`Accrual`), un justificatif par son rattachement au groupe, une
	 * souscription par la pièce de sa ligne au 4181 dans le groupe, et ses acomptes repris par celle de leur ligne au
	 * 4191, la clôture ne leur posant pas de trace (`getAccrualToWrite()`). Une pièce qu'aucune clôture de la suite n'a
	 * constatée n'y est pas.
	 *
	 * @param array<int, array{hash: ?string, isReversed: bool}> $accruals getAccrualsBefore()
	 * @param array<string, list<int>> $ids Par source
	 * @param array<string, array<string, int>> $passDocuments L'id de chaque souscription sous sa pièce, par source, les deux posées
	 * @return array<string, array<int, int>> L'identifiant de l'exercice
	 */
	private static function getLatestAccrued(\Collection $cFinancialYearBefore, array $accruals, array $ids, array $passDocuments): array {

		// La suite va du plus récent au plus ancien : le rang le plus petit est la dernière clôture
		$ranks = array_flip($cFinancialYearBefore->getIds());

		$accrued = [];

		$keep = function(string $source, int $id, int $financialYearId) use(&$accrued, $ranks): void {

			$financialYearIdKept = $accrued[$source][$id] ?? NULL;

			if($financialYearIdKept === NULL or $ranks[$financialYearId] < $ranks[$financialYearIdKept]) {
				$accrued[$source][$id] = $financialYearId;
			}

		};

		foreach([
			self::SOURCE_INVOICING => fn(array $sourceIds) => AccrualLib::getByInvoicing($sourceIds),
			self::SOURCE_INVOICE => fn(array $sourceIds) => AccrualLib::getByInvoice($sourceIds),
			self::SOURCE_SALE => fn(array $sourceIds) => AccrualLib::getBySale($sourceIds),
		] as $source => $read) {

			foreach($read($ids[$source] ?? []) as $id => $cAccrual) {
				foreach($cAccrual as $eAccrual) {
					if(array_key_exists($eAccrual['financialYear']['id'], $ranks)) {
						$keep($source, $id, $eAccrual['financialYear']['id']);
					}
				}
			}

		}

		$financialYearIdsByHash = [];

		foreach($accruals as $financialYearId => $accrual) {
			if($accrual['hash'] !== NULL) {
				$financialYearIdsByHash[$accrual['hash']] = $financialYearId;
			}
		}

		if($financialYearIdsByHash !== [] and ($ids[self::SOURCE_PROOF] ?? []) !== []) {

			foreach(\proof\Operation::model()
				->select(['proof', 'hash'])
				->whereProof('IN', $ids[self::SOURCE_PROOF])
				->whereHash('IN', array_keys($financialYearIdsByHash))
				->getCollection() as $eProofOperation) {
				$keep(self::SOURCE_PROOF, $eProofOperation['proof']['id'], $financialYearIdsByHash[$eProofOperation['hash']]);
			}

		}

		// Les souscriptions d'un même client partagent une ligne au 4181, et leurs acomptes repris une ligne au 4191, dont
		// la pièce les cite toutes (`ClosingAccrualUi::getEntryDocument()`). Les deux lignes d'une souscription portent la
		// même pièce : c'est le compte qui dit laquelle des deux candidates la clôture a constatée.
		foreach([
			self::SOURCE_PASS => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS,
			self::SOURCE_PASS_DEPOSIT => \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS,
		] as $source => $class) {

			if($financialYearIdsByHash === [] or $passDocuments[$source] === []) {
				continue;
			}

			foreach(\journal\Operation::model()
				->select(['document', 'hash'])
				->whereHash('IN', array_keys($financialYearIdsByHash))
				->whereAccountLabel('LIKE', $class.'%')
				->getCollection() as $eOperation) {

				foreach(explode(', ', (string)$eOperation['document']) as $document) {
					if(array_key_exists($document, $passDocuments[$source])) {
						$keep($source, $passDocuments[$source][$document], $financialYearIdsByHash[$eOperation['hash']]);
					}
				}

			}

		}

		return $accrued;

	}

	public static function getKey(array $candidate): string {

		return $candidate['family'].'-'.$candidate['source'].'-'.$candidate['id'];

	}

	/**
	 * Les factures électroniques reçues après la clôture pour une période commencée avant.
	 *
	 * Le filtre est celui de l'import à l'engagement (`preaccounting\InvoicingLib`), moins la borne
	 * d'empreinte et avec la date renversée : datée après l'exercice, la facture ne peut pas y être
	 * entrée. Une facture sans période de service ne dit rien de l'exercice qu'elle charge, elle n'est
	 * pas proposée.
	 */
	private static function getSupplierInvoices(FinancialYear $eFinancialYear, \Collection $cAccount): array {

		$cInvoicing = \invoicing\InvoicingLib::whereAccountable(\invoicing\Invoicing::model())
			->select(\invoicing\Invoicing::getSelection())
			->whereStatus(\invoicing\Invoicing::SYNCHRONIZED)
			->where(\invoicing\InvoicingLib::getDirectionCondition(\invoicing\Invoicing::IN))
			->wherePdpStatus('!=', NULL)
			->wherePdpStatus('!=', \invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY)
			->whereDate('>', $eFinancialYear['endDate'])
			->wherePeriodStartDate('!=', NULL)
			->wherePeriodStartDate('<=', $eFinancialYear['endDate'])
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		if($cInvoicing->empty()) {
			return [];
		}

		\preaccounting\InvoicingLib::attachItemsToLines($cInvoicing);

		$candidates = [];

		foreach($cInvoicing as $eInvoicing) {

			$accounts = self::getAccountsFromRatio(new \preaccounting\RatioTransactionLib($eInvoicing, $cAccount, cPayment: new \Collection(), isAccrual: TRUE));

			[$daysInYear, $daysTotal] = self::getDays($eFinancialYear, $eInvoicing['periodStartDate'], $eInvoicing['periodEndDate']);
			$share = ($daysTotal === NULL) ? 1.0 : $daysInYear / $daysTotal;

			$amountExcludingVat = round(self::sumAccounts($accounts, 'amountExcludingVat') * $share, 2);
			$vat = round(self::sumAccounts($accounts, 'vat') * $share, 2);

			$candidates[] = self::sign([
				'family' => self::FAMILY_SUPPLIER,
				'source' => self::SOURCE_INVOICING,
				'id' => $eInvoicing['id'],
				'eInvoicing' => $eInvoicing,
				'eSale' => new \selling\Sale(),
				'eCash' => new \cash\Cash(),
				'name' => $eInvoicing['seller']['name'],
				'document' => $eInvoicing['number'],
				'documentDate' => $eInvoicing['date'],
				'deliveredAt' => NULL,
				'periodStartDate' => $eInvoicing['periodStartDate'],
				'periodEndDate' => $eInvoicing['periodEndDate'],
				'daysInYear' => $daysInYear,
				'daysTotal' => $daysTotal,
				'amountExcludingVat' => $amountExcludingVat,
				'vat' => $vat,
				'amountIncludingVat' => round($amountExcludingVat + $vat, 2),
				'accounts' => self::fitAccounts($accounts, $amountExcludingVat, $vat),
			], $eInvoicing->isReversedEntry() ? -1 : 1);

		}

		return $candidates;

	}

	/**
	 * Les ventes livrées dans l'exercice dont la facture est datée après.
	 *
	 * Le filtre est celui de l'import à l'engagement des ventes (`preaccounting\SaleLib`), la facture
	 * en plus au lieu d'en moins : c'est elle qui date la pièce. Le client écarté de la comptabilité
	 * s'exclut par anti-jointure, dans la base commune où vivent les trois tables.
	 */
	private static function getInvoicedSales(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount): array {

		$cSale = \selling\Sale::model()
			->select(self::getSaleSelection())
			->join(\selling\Customer::model(), 'm1.customer = m2.id AND m2.accountingIgnoredAt IS NOT NULL', 'LEFT')
			->join(\selling\Invoice::model(), 'm1.invoice = m3.id')
			->where('m2.id IS NULL')
			->where('m1.structure = '.$eStructure['id'])
			->where('m1.preparationStatus = '.\selling\Sale::model()->format(\selling\Sale::DELIVERED))
			->where('m1.profile = '.\selling\Sale::model()->format(\selling\Sale::SALE))
			// Une souscription est constatée pour les parts de ses livraisons faites, par `getPasses()`
			->where('m1.pass IS NULL')
			->where('m1.accountingIgnoredAt IS NULL')
			->where('m1.accountingHash IS NULL')
			->where('m1.priceExcludingVat != 0.0')
			->where('m1.deliveredAt BETWEEN '.\selling\Sale::model()->format($eFinancialYear['startDate']).' AND '.\selling\Sale::model()->format($eFinancialYear['endDate']))
			->where('m3.date > '.\selling\Sale::model()->format($eFinancialYear['endDate']))
			->where('m3.status NOT IN ('.\selling\Sale::model()->format(\selling\Invoice::DRAFT).', '.\selling\Sale::model()->format(\selling\Invoice::CANCELED).')')
			->sort(['m1.deliveredAt' => SORT_ASC, 'm1.id' => SORT_ASC])
			->getCollection();

		$candidates = [];

		foreach($cSale as $eSale) {

			$accounts = self::getAccountsFromRatio(new \preaccounting\RatioTransactionLib($eSale, $cAccount, cPayment: new \Collection(), isAccrual: TRUE));

			$amountExcludingVat = self::sumAccounts($accounts, 'amountExcludingVat');
			$vat = self::sumAccounts($accounts, 'vat');

			$candidates[] = [
				'family' => self::FAMILY_CUSTOMER,
				'source' => self::SOURCE_SALE,
				'id' => $eSale['id'],
				'eInvoicing' => new \invoicing\Invoicing(),
				'eSale' => $eSale,
				'eCash' => new \cash\Cash(),
				'name' => $eSale['customer']['name'],
				'document' => $eSale['invoice']['number'],
				'documentDate' => $eSale['invoice']['date'],
				'deliveredAt' => $eSale['deliveredAt'],
				'periodStartDate' => NULL,
				'periodEndDate' => NULL,
				'daysInYear' => NULL,
				'daysTotal' => NULL,
				'amountExcludingVat' => $amountExcludingVat,
				'vat' => $vat,
				'amountIncludingVat' => round($amountExcludingVat + $vat, 2),
				'accounts' => $accounts,
			];

		}

		return $candidates;

	}

	/**
	 * Les ventes livrées dans l'exercice et passées au cahier de caisse après (D7).
	 *
	 * Le cahier est dans la base de la structure, les ventes dans la base commune : les lignes d'abord,
	 * bornées par la date, puis leurs ventes. Une vente qui porte une autre empreinte que celle de sa
	 * ligne est entrée par un autre chemin, elle n'est plus à constater.
	 */
	private static function getCashSales(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount): array {

		// La ligne d'un cahier désactivé qui n'est pas en comptabilité n'y entrera plus (`CashLib::whereForAccounting()`) : la
		// vente reprise par un autre cahier sortirait deux fois
		$cCash = \cash\CashLib::whereForAccounting(\cash\Cash::model())
			->select(['id', 'register', 'date', 'position', 'type', 'sale', 'amountIncludingVat', 'amountExcludingVat', 'vat', 'accountingHash', 'createdAt'])
			->whereStatus(\cash\Cash::VALID)
			// La ligne au 416 d'un litige Stripe nomme aussi sa vente, sans l'encaisser
			->whereSource(\cash\Cash::SELL_SALE)
			->whereSale('!=', NULL)
			->whereDate('>', $eFinancialYear['endDate'])
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		if($cCash->empty()) {
			return [];
		}

		$cSale = \selling\Sale::model()
			->select(self::getSaleSelection())
			->whereStructure($eStructure)
			->whereId('IN', $cCash->getColumnCollection('sale')->getIds())
			// Un marché est une vente au comptant, jamais une créance (`preaccounting\FecLib::isSpotSale()`)
			->whereProfile(\selling\Sale::SALE)
			// Une souscription réglée au cahier après la clôture est constatée pour les parts de ses livraisons faites, par `getPasses()`
			->wherePass(NULL)
			->wherePreparationStatus(\selling\Sale::DELIVERED)
			->where('deliveredAt BETWEEN '.\selling\Sale::model()->format($eFinancialYear['startDate']).' AND '.\selling\Sale::model()->format($eFinancialYear['endDate']))
			->getCollection(index: 'id');

		$candidates = [];

		foreach($cCash as $eCash) {

			if($cSale->offsetExists($eCash['sale']['id']) === FALSE) {
				continue;
			}

			$eSale = $cSale[$eCash['sale']['id']];

			if($eSale['accountingHash'] !== NULL and $eSale['accountingHash'] !== $eCash['accountingHash']) {
				continue;
			}

			$accounts = self::getAccountsFromRatio(new \preaccounting\RatioTransactionLib($eSale, $cAccount, cPayment: new \Collection(), isAccrual: TRUE));

			// Une ligne sans TVA ne porte ni HT ni TVA (colonnes nullables du cahier) : le TTC est le
			// HT, comme `FecCashLib` le lit à l'export.
			$amountExcludingVat = $eCash['amountExcludingVat'] ?? $eCash['amountIncludingVat'];
			$vat = $eCash['vat'] ?? 0.0;

			$candidates[] = self::sign([
				'family' => self::FAMILY_CUSTOMER,
				'source' => self::SOURCE_CASH,
				'id' => $eCash['id'],
				'eInvoicing' => new \invoicing\Invoicing(),
				'eSale' => new \selling\Sale(),
				'eCash' => $eCash,
				'name' => $eSale['customer']['name'],
				// La journée du cahier est la pièce (D7) : elle n'a pas de numéro, seulement sa date.
				'document' => NULL,
				'documentDate' => $eCash['date'],
				'deliveredAt' => $eSale['deliveredAt'],
				'periodStartDate' => NULL,
				'periodEndDate' => NULL,
				'daysInYear' => NULL,
				'daysTotal' => NULL,
				'amountExcludingVat' => $amountExcludingVat,
				'vat' => $vat,
				'amountIncludingVat' => $eCash['amountIncludingVat'],
				'accounts' => self::fitAccounts($accounts, $amountExcludingVat, $vat),
			], match($eCash['type']) {
				\cash\Cash::DEBIT => -1,
				\cash\Cash::CREDIT => 1,
			});

		}

		return $candidates;

	}

	/**
	 * Les souscriptions d'abonnement de la structure vendues au plus tard le dernier jour de l'exercice, que
	 * l'engagement et la trésorerie constatent à mesure de leurs livraisons : la vente de souscription porte le
	 * produit de toutes les livraisons, que chaque livraison faite rend acquis (CGI, art. 38, 2 bis, étendu aux bénéfices
	 * agricoles par CGI, art. 72, I). Seule la vente que `Pass.sale` désigne est lue : l'avoir d'un abonnement porte
	 * aussi `Sale.pass`, il n'en est pas la pièce.
	 *
	 * Une ligne par souscription :
	 * - `eSale`, la vente, lue par la sélection des autres ventes (`getSaleSelection()`) et l'état de sa facture ;
	 * - `deliveries`, les livraisons prévues à la souscription, et `delivered`, celles faites au plus tard le dernier
	 *   jour (`pass\DeliveryLib::getDelivered()`), et `canceled`, celles annulées dont l'avoir est facturé au plus tard
	 *   ce jour (`pass\DeliveryLib::getCanceled()`), que l'écran affiche ;
	 * - `deliveredIncludingVat`, le TTC des parts des livraisons faites au plus tard le dernier jour, et
	 *   `deliveredExcludingVat` et `remainingExcludingVat`, le hors taxe livré et restant sous chaque taux de la vente
	 *   (`getPassSharesExcludingVat()`) : la part livrée et la part qui reste se mesurent par les parts des livraisons
	 *   (`pass\DeliveryLib::getSharesAt()`), jamais par le nombre de livraisons ;
	 * - `sharesDeliveredExcludingVat`, le hors taxe livré entier sous chaque taux, net des seuls avoirs. Il vaut
	 *   `deliveredExcludingVat`, sauf sur une souscription réglée par la cagnotte, dont `deliveredExcludingVat` est net du
	 *   débité (`isWallet`) : le report en trésorerie retire du produit entré le livré entier, que ce produit compte
	 *   débité ou non (`ClosingDeferralLib::getPasses()`) ;
	 * - `enteredAt`, le jour où son produit est entré en comptabilité au plus tard le dernier jour, NULL sinon. La
	 *   lecture est celle de `filterNotImported()` : une facture ni brouillon ni annulée datée au plus tard ce jour, ou
	 *   l'empreinte de la vente au journal à une date au plus tard ce jour, la plus ancienne ;
	 * - `document` et `documentDate`, la pièce : la facture qui n'est ni brouillon ni annulée, ou à défaut la vente,
	 *   sa propre pièce. Une facture confirmée n'a son numéro qu'à sa génération (`selling\InvoiceLib`) : d'ici là, le
	 *   numéro est celui de la vente, et la date celle de la facture ;
	 * - `isWallet`, la souscription d'une offre réglée par la cagnotte : sans facture ni acompte, elle entre en produit
	 *   par l'écriture de chaque débit, et le livré, le restant et `enteredAt` se lisent nets du débité
	 *   (`getPassWalletShares()`).
	 *
	 * Les souscriptions vivent dans la base commune, le journal dans celle de la structure : deux lectures.
	 *
	 * Les deux étapes de la clôture lisent les mêmes souscriptions, celle-ci et `ClosingDeferralLib`, et chacune est aussi
	 * appelée sans l'autre : le bilan d'entrée lit `getUnsettled()`, le dépôt d'une déclaration `getCandidates()`.
	 * `ClosingLib::getChecksData()`, qui les appelle toutes les deux, lit donc les souscriptions une fois et les leur
	 * passe (`$passSales`), et une étape qui ne les reçoit pas les lit elle-même. La lecture ne se garde pas sur
	 * l'exercice : une livraison, une facture ou un import la changent entre deux appels.
	 *
	 * @return list<array{eSale: \selling\Sale, isWallet: bool, deliveries: int, delivered: int, canceled: int, deliveredIncludingVat: float, deliveredExcludingVat: array<string, float>, sharesDeliveredExcludingVat: array<string, float>, remainingExcludingVat: array<string, float>, enteredAt: ?string, document: string, documentDate: string}>
	 */
	public static function getPassSales(\structure\Structure $eStructure, FinancialYear $eFinancialYear): array {

		$cSale = \selling\Sale::model()
			->select(array_merge(self::getSaleSelection(), [
				'invoice' => ['number', 'date', 'status', 'accountingHash', 'createdAt'],
			]))
			->join(\selling\Customer::model(), 'm1.customer = m2.id AND m2.accountingIgnoredAt IS NOT NULL', 'LEFT')
			->where('m2.id IS NULL')
			->where('m1.structure = '.$eStructure['id'])
			->where('m1.pass IS NOT NULL')
			->where('m1.preparationStatus = '.\selling\Sale::model()->format(\selling\Sale::DELIVERED))
			->where('m1.profile = '.\selling\Sale::model()->format(\selling\Sale::SALE))
			->where('m1.accountingIgnoredAt IS NULL')
			->where('m1.priceExcludingVat != 0.0')
			->where('m1.deliveredAt <= '.\selling\Sale::model()->format($eFinancialYear['endDate']))
			->sort(['m1.deliveredAt' => SORT_ASC, 'm1.id' => SORT_ASC])
			->getCollection(index: 'id');

		if($cSale->empty()) {
			return [];
		}

		$cPass = \pass\Pass::model()
			->select(['id', 'sale', 'deliveries', 'offer' => ['paymentMode']])
			->whereStructure($eStructure)
			->whereSale('IN', $cSale->getIds())
			->getCollection(index: 'sale');

		if($cPass->empty()) {
			return [];
		}

		$debited = self::getPassDebited($eStructure, $cPass, $eFinancialYear['endDate']);

		$delivered = \pass\DeliveryLib::getDelivered($eStructure, $cPass->getIds(), $eFinancialYear['endDate']);
		$canceled = \pass\DeliveryLib::getCanceled($eStructure, $cPass->getIds(), $eFinancialYear['endDate']);
		$shares = \pass\DeliveryLib::getSharesAt($eStructure, $cPass->getIds(), $eFinancialYear['endDate']);
		$credits = self::getPassCreditNotes($eStructure, $cSale, $eFinancialYear['endDate']);

		$hashes = array_values(array_filter($cSale->getColumn('accountingHash')));

		$enteredByHash = [];

		if($hashes !== []) {

			foreach(\journal\Operation::model()
				->select([
					'hash',
					// Une écriture de l'exercice ou d'un précédent peut être datée après la clôture : elle était déjà au journal à cette date
					'firstDate' => new \Sql('LEAST(MIN(date), '.\journal\Operation::model()->format($eFinancialYear['endDate']).')', 'string'),
				])
				->whereHash('IN', $hashes)
				->whereFinancialYear('IN', FinancialYearLib::getAllUntil($eFinancialYear))
				->group('hash')
				->getCollection() as $eOperation) {
				$enteredByHash[$eOperation['hash']] = $eOperation['firstDate'];
			}

		}

		$passSales = [];

		foreach($cSale as $eSale) {

			if($cPass->offsetExists($eSale['id']) === FALSE) {
				continue;
			}

			$ePass = $cPass[$eSale['id']];

			$isInvoiced = (
				$eSale['invoice']->notEmpty() and
				in_array($eSale['invoice']['status'], [\selling\Invoice::DRAFT, \selling\Invoice::CANCELED], TRUE) === FALSE
			);

			if($isInvoiced and $eSale['invoice']['date'] <= $eFinancialYear['endDate']) {
				$enteredAt = $eSale['invoice']['date'];
			} else {
				$enteredAt = ($eSale['accountingHash'] === NULL) ? NULL : ($enteredByHash[$eSale['accountingHash']] ?? NULL);
			}

			$sharesPass = $shares[$ePass['id']] ?? ['deliveredTtc' => 0.0, 'delivered' => [], 'remaining' => []];
			[$deliveredExcludingVat, $remainingExcludingVat] = self::getPassSharesExcludingVat($eSale, $sharesPass, $credits[$eSale['id']] ?? []);
			$deliveredIncludingVat = $sharesPass['deliveredTtc'];
			$sharesDeliveredExcludingVat = $deliveredExcludingVat;

			if($ePass['offer']['paymentMode'] === \pass\Offer::WALLET) {
				[$deliveredIncludingVat, $deliveredExcludingVat, $remainingExcludingVat, $enteredAt] = self::getPassWalletShares($eSale, $deliveredIncludingVat, $deliveredExcludingVat, $remainingExcludingVat, $debited[$eSale['id']] ?? ['amount' => 0.0, 'lastAt' => NULL]);
			}

			$passSales[] = [
				'eSale' => $eSale,
				'isWallet' => ($ePass['offer']['paymentMode'] === \pass\Offer::WALLET),
				'deliveries' => $ePass['deliveries'],
				'delivered' => $delivered[$ePass['id']] ?? 0,
				'canceled' => $canceled[$ePass['id']] ?? 0,
				'deliveredIncludingVat' => $deliveredIncludingVat,
				'deliveredExcludingVat' => $deliveredExcludingVat,
				'sharesDeliveredExcludingVat' => $sharesDeliveredExcludingVat,
				'remainingExcludingVat' => $remainingExcludingVat,
				'enteredAt' => $enteredAt,
				'document' => ($isInvoiced and $eSale['invoice']['number'] !== NULL) ? $eSale['invoice']['number'] : $eSale['document'],
				'documentDate' => $isInvoiced ? $eSale['invoice']['date'] : $eSale['deliveredAt'],
			];

		}

		return $passSales;

	}

	/**
	 * Ce que la cagnotte a débité de chaque souscription réglée par elle (`\pass\PassLib::debitWallet()`) au plus tard le
	 * `$date`, et que l'import a fait entrer au journal, sous l'id de sa vente : le montant, et la date du dernier débit.
	 * Un débit est un règlement de la vente payé par la cagnotte (`Payment.methodWallet`), que l'import des règlements par
	 * la cagnotte fait entrer en produit à sa date, aux deux tenues, sans facture ni pièce à attendre
	 * (`preaccounting\FecPaymentLib::isPassWalletShare()`), et marque de son empreinte (`Payment.accountingHash`). Un
	 * débit pas encore importé n'a pas porté le produit de sa part : la livraison reste au 4181 (CGI, art. 38, 2 bis ;
	 * PCG, compte 418).
	 *
	 * @return array<int, array{amount: float, lastAt: string}>
	 */
	private static function getPassDebited(\structure\Structure $eStructure, \Collection $cPass, string $date): array {

		$sales = [];

		foreach($cPass as $ePass) {

			if($ePass['offer']['paymentMode'] === \pass\Offer::WALLET) {
				$sales[] = $ePass['sale']['id'];
			}

		}

		if($sales === []) {
			return [];
		}

		$debited = [];

		foreach(\payment\Payment::model()
			->select([
				'sale',
				'amount' => new \Sql('SUM(amountIncludingVat)', 'float'),
				'lastAt' => new \Sql('MAX(paidAt)', 'string'),
			])
			->whereStructure($eStructure)
			->whereSale('IN', $sales)
			->whereStatus(\payment\Payment::PAID)
			->whereMethodWallet('!=', NULL)
			->whereAccountingHash('!=', NULL)
			->wherePaidAt('<=', $date)
			->group('sale')
			->getCollection() as $ePayment) {
			$debited[$ePayment['sale']['id']] = ['amount' => round($ePayment['amount'], 2), 'lastAt' => $ePayment['lastAt']];
		}

		return $debited;

	}

	/**
	 * La part d'une souscription réglée par la cagnotte que la clôture lit encore, nette des débits que l'import a fait
	 * entrer en produit (`getPassDebited()`) :
	 * - le livré qu'aucun débit importé ne porte, TTC et hors taxe au prorata, est la part que la clôture constate au
	 *   4181 (CGI, art. 38, 2 bis) ;
	 * - le débité au-delà du livré, par un règlement noté d'avance, est le produit des livraisons à faire, et lui seul
	 *   se reporte au 487 (PCG 1214-48 et 323-9), au prorata des parts restantes. La souscription est alors entrée en
	 *   comptabilité au dernier débit, ce que le report lit ; sans excédent, elle n'y est pas entrée et rien ne se reporte.
	 *
	 * Limite nommée : au régime général, la taxe d'une part débitée après sa livraison était exigible à la livraison
	 * (CGI, art. 269, 2, a), et l'import du débit la porte au jour du débit. C'est la règle commune à toute vente livrée
	 * et réglée plus tard, que la clôture ne corrige pas ici.
	 *
	 * @param array{amount: float, lastAt: ?string} $debited
	 * @return array{0: float, 1: array<string, float>, 2: array<string, float>, 3: ?string}
	 */
	private static function getPassWalletShares(\selling\Sale $eSale, float $deliveredIncludingVat, array $deliveredExcludingVat, array $remainingExcludingVat, array $debited): array {

		$notDebited = round($deliveredIncludingVat - $debited['amount'], 2);

		if($notDebited >= 0.0) {

			$ratio = ($deliveredIncludingVat > 0.0) ? $notDebited / $deliveredIncludingVat : 0.0;

			return [
				$notDebited,
				array_map(fn(float $amount) => round($amount * $ratio, 2), $deliveredExcludingVat),
				[],
				NULL,
			];

		}

		$remainingIncludingVat = round($eSale['priceIncludingVat'] - $deliveredIncludingVat, 2);
		$ratio = ($remainingIncludingVat > 0.0) ? min(1.0, -$notDebited / $remainingIncludingVat) : 0.0;

		return [
			0.0,
			array_map(fn(float $amount) => 0.0, $deliveredExcludingVat),
			array_filter(array_map(fn(float $amount) => round($amount * $ratio, 2), $remainingExcludingVat), fn(float $amount) => $amount > 0.0),
			$debited['lastAt'],
		];

	}

	/**
	 * Le hors taxe livré et restant d'une souscription, sous chaque taux de sa vente (`vatByRate`), depuis les parts de
	 * ses livraisons (`pass\DeliveryLib::getSharesAt()`). Le restant est celui des parts, au plus le produit comptabilisé
	 * du taux, net des avoirs facturés au plus tard le dernier jour, moins le livré, et jamais négatif (avis du
	 * 01/12/2026). Un taux sans livraison restante ne reporte rien.
	 *
	 * Les taux des parts sont ceux de la vente : `pass\PassLib::buildSale()` écrit une ligne par taux du contenu de
	 * l'abonnement, même à 0,00 €, et ni ce contenu ni les lignes ne changent après la souscription.
	 *
	 * @return array{0: array<string, float>, 1: array<string, float>}
	 */
	private static function getPassSharesExcludingVat(\selling\Sale $eSale, array $shares, array $credits): array {

		$booked = [];

		foreach($eSale['vatByRate'] as ['vatRate' => $vatRate, 'amountExcludingVat' => $amountExcludingVat]) {
			$rate = (string)(float)$vatRate;
			$booked[$rate] = round(($booked[$rate] ?? 0.0) + $amountExcludingVat - ($credits[$rate] ?? 0.0), 2);
		}

		$delivered = [];
		$remaining = [];

		foreach($booked as $rate => $amount) {

			$delivered[(string)$rate] = $shares['delivered'][$rate] ?? 0.0;

			// Le gardé est le reste, produit net moins reporté : les deux font le produit comptabilisé au centime
			if(array_key_exists($rate, $shares['remaining'])) {
				$remaining[(string)$rate] = min($shares['remaining'][$rate], max(0.0, round($amount - $delivered[(string)$rate], 2)));
			}

		}

		return [$delivered, $remaining];

	}

	/**
	 * Le hors taxe des avoirs de chaque souscription facturés au plus tard le `$date`, en positif sous l'id de sa vente
	 * et sous chaque taux : l'avoir d'une livraison annulée (`pass\PassLib::refund()`) retire sa part du produit
	 * comptabilisé.
	 *
	 * @return array<int, array<string, float>>
	 */
	private static function getPassCreditNotes(\structure\Structure $eStructure, \Collection $cSale, string $date): array {

		$credits = [];

		foreach(\selling\SaleLib::whereCreditNote(\selling\Sale::model(), 'm')
			->select(['duplicateOf', 'vatByRate'])
			->whereStructure($eStructure)
			->whereDuplicateOf('IN', $cSale->getIds())
			->wherePass('!=', NULL)
			->whereInvoice('IN', new \selling\InvoiceModel()
				->select('id')
				->whereStructure($eStructure)
				->whereDate('<=', $date)
				->getSql())
			->getCollection() as $eSaleCredit) {

			$saleId = $eSaleCredit['duplicateOf']['id'];

			foreach($eSaleCredit['vatByRate'] as ['vatRate' => $vatRate, 'amountExcludingVat' => $amountExcludingVat]) {
				$rate = (string)(float)$vatRate;
				$credits[$saleId][$rate] = round(($credits[$saleId][$rate] ?? 0.0) + abs($amountExcludingVat), 2);
			}

		}

		return $credits;

	}

	/**
	 * Les souscriptions dont le produit n'est pas entré en comptabilité au dernier jour, à l'engagement : la part
	 * livrée est un produit de l'exercice dont la facture ou l'import viendra après, comme une vente livrée et facturée
	 * après (`getInvoicedSales()`). C'est le complément exact des souscriptions que `ClosingDeferralLib` reporte au 487,
	 * sur les mêmes lignes (`getPassSales()`).
	 *
	 * La part est celle des livraisons faites depuis la souscription, pas seulement dans l'exercice : la constatation
	 * de l'exercice précédent, quand il était lui aussi à l'engagement, a été extournée à l'ouverture
	 * (`OpeningLib::isReversing()`). La suite d'exercices à l'engagement qui finit avec celui-ci borne donc la
	 * souscription, comme `getCashYearsBefore()` borne la trésorerie : une souscription d'avant cette suite n'a pas eu
	 * sa constatation extournée par une ouverture à l'engagement.
	 *
	 * La part n'a pas de pièce à elle : elle se constate au 4181 (`getDefaultLabels()`), et la clôture ne pose pas
	 * de trace (`getAccrualToWrite()`).
	 */
	private static function getPasses(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount, ?array $passSales): array {

		$passSales ??= self::getPassSales($eStructure, $eFinancialYear);

		if($passSales === []) {
			return [];
		}

		$cFinancialYearBefore = FinancialYearLib::getPreviousContiguous($eFinancialYear, fn(FinancialYear $e) => $e->isAccrualAccounting());
		$startDate = $cFinancialYearBefore->empty() ? $eFinancialYear['startDate'] : $cFinancialYearBefore->last()['startDate'];

		$cConfigurationHistory = \structure\ConfigurationHistoryLib::getByField($eStructure, 'vatChargeability');

		$candidates = [];

		foreach($passSales as $passSale) {

			$eSale = $passSale['eSale'];

			// Une souscription réglée par la cagnotte dont tout le livré est débité n'a plus rien à constater (`getPassWalletShares()`)
			if($passSale['enteredAt'] !== NULL or $passSale['delivered'] === 0 or $passSale['deliveredIncludingVat'] <= 0.0 or $eSale['deliveredAt'] < $startDate) {
				continue;
			}

			$accounts = self::getAccountsFromRatio(new \preaccounting\RatioTransactionLib($eSale, $cAccount, cPayment: new \Collection(), isAccrual: TRUE));

			$candidate = self::getPassCandidate(self::SOURCE_PASS, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS, $eSale, $passSale, $accounts, min(1.0, $passSale['deliveredIncludingVat'] / $eSale['priceIncludingVat']), []);
			$candidate['vatLabels'] = self::getVatLabels($candidate['accounts'], self::FAMILY_CUSTOMER, \preaccounting\FecLib::getSaleVatPendingAccount($eSale, $cConfigurationHistory), NULL);

			$candidates[] = $candidate;

		}

		return $candidates;

	}

	/**
	 * Les souscriptions encore dues au dernier jour pour leurs livraisons faites, en trésorerie, qu'elles aient une
	 * facture ou non, à un particulier ou à un professionnel : la part livrée est acquise (`getPassSales()`), ce qui en
	 * reste à régler est une créance. Le dû est le TTC de la part livrée moins les règlements importés au plus tard le
	 * dernier jour, sur la vente comme sur sa facture, nets des remboursements rendus, au plus bas zéro : rien n'est
	 * proposé quand le réglé couvre la part livrée. Un règlement payé que rien n'a importé n'est pas entré dans les
	 * comptes, et la créance le compte encore dû. Une souscription dont l'empreinte est au journal au plus tard le dernier jour y est entrée par sa
	 * pièce, comme le dit `filterNotImported()`.
	 *
	 * La facture d'une souscription n'est pas lue par `getUnsettledInvoices()`, ni la vente par `getUnsettledSales()` :
	 * la souscription entière n'est pas due avant ses livraisons. La créance se constate au 4181
	 * (`getPassCandidate()`) sans trace (`getAccrualToWrite()`).
	 *
	 * Un acompte encaissé n'est pas un produit : son import le porte au 4191, sa TVA au 44571 contre le 44587
	 * (`preaccounting\FecLib`, branche `$isDeposit`), et c'est la finale réglée qui le reprend. La part livrée qu'il a
	 * réglée est pourtant acquise à l'exercice (CGI, art. 38, 2 bis) : une seconde candidate la reprend en produit,
	 * 4191 au débit contre le produit pour le HT et le 44587 pour la TVA (`SOURCE_PASS_DEPOSIT`), au plus ce que
	 * les acomptes portent, au plus ce que la part livrée laisse après les autres règlements, déjà entrés en produit à
	 * leur import (avis du 01/12/2026). L'ouverture l'extourne (`OpeningLib::getReversableData()`), et la finale de l'exercice suivant
	 * reprend l'acompte entier. Seuls comptent les acomptes que le journal porte au 4191 au dernier jour, et rien pour
	 * ceux d'une souscription dont l'import d'un règlement de la finale les a déjà repris (`getDepositsBySale()`). Rien
	 * au livre des recettes, dont le bilan d'entrée lit cette méthode (`EntryBalanceLib`) : un acompte y est une
	 * recette, jamais au 4191.
	 *
	 * Les remboursements notés sur les avoirs des livraisons annulées sont des règlements de ces avoirs, pas de la vente
	 * (`getRefundsOnCreditNotes()`). Rendus à l'abonné, ils réduisent ce qu'il a réglé. Importés, ils ont déjà retiré du
	 * produit ce que la reprise y remet. Rendus sans être importés, leur montant reste au 4191, et la ligne de reprise le
	 * dit.
	 */
	private static function getUnsettledPasses(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount, string $startDate, ?array $passSales): array {

		// Lue une fois pour les deux étapes par `ClosingLib::getChecksData()`, ici quand l'étape est appelée seule (`getPassSales()`)
		$passSales = array_values(array_filter(
			$passSales ?? self::getPassSales($eStructure, $eFinancialYear),
			fn(array $passSale) => (
				$passSale['delivered'] > 0 and
				$passSale['eSale']['deliveredAt'] >= $startDate and
				$passSale['eSale']['priceIncludingVat'] > 0.0
			)
		));

		if($passSales === []) {
			return [];
		}

		$cSale = new \Collection();
		$saleIdsByInvoice = [];

		foreach($passSales as $passSale) {

			$cSale[$passSale['eSale']['id']] = $passSale['eSale'];

			if($passSale['eSale']['invoice']->notEmpty()) {
				$saleIdsByInvoice[$passSale['eSale']['invoice']['id']] = $passSale['eSale']['id'];
			}

		}

		$cSale = self::filterNotImported($cSale, $eFinancialYear);

		// Le règlement d'une facture porte aussi la vente : la collection, indexée par règlement, ne le compte qu'une fois
		$cPayment = self::getPaid($eStructure, 'sale', $cSale->getIds());
		$cPayment->mergeCollection(self::getPaid($eStructure, 'invoice', array_keys($saleIdsByInvoice)), reindex: FALSE);

		// Le débit de la cagnotte d'une souscription réglée par elle est déjà retiré de sa part livrée (`getPassWalletShares()`),
		// importé ou non : le compter ici comme un règlement le retirerait deux fois
		$salesWallet = array_map(fn(array $passSale) => $passSale['eSale']['id'], array_filter($passSales, fn(array $passSale) => $passSale['isWallet']));

		if($salesWallet !== []) {
			$cPayment = $cPayment->find(fn(\payment\Payment $ePayment) => (
				$ePayment['methodWallet']->empty() or
				$ePayment['sale']->empty() or
				in_array($ePayment['sale']['id'], $salesWallet, TRUE) === FALSE
			));
		}

		$getSaleId = function(\payment\Payment $ePayment) use($saleIdsByInvoice): int {

			if($ePayment['sale']->notEmpty()) {
				return $ePayment['sale']['id'];
			} else if($ePayment['invoiceFinal']->notEmpty()) {
				return $saleIdsByInvoice[$ePayment['invoiceFinal']['id']];
			} else {
				return $saleIdsByInvoice[$ePayment['invoice']['id']];
			}

		};

		$payments = self::sumPaid($cPayment, $eFinancialYear, $getSaleId);

		$refunds = self::getRefundsOnCreditNotes($eStructure, $cSale, $eFinancialYear);
		// Au livre des recettes, un règlement est une recette à sa date, que le bilan d'entrée lit sans le journal
		$imported = $eFinancialYear->isCashReceipts() ? [] : self::sumImported($cPayment, $eFinancialYear, $getSaleId);

		$cConfigurationHistory = \structure\ConfigurationHistoryLib::getByField($eStructure, 'vatChargeability');

		// Au livre des recettes, un acompte encaissé est une recette : rien n'attend au 4191
		if($eFinancialYear->isCashReceipts()) {
			$depositsBySale = [];
			$vatDepositsBySale = [];
			$enteredByTakeover = [];
		} else {
			['deposits' => $depositsBySale, 'vat' => $vatDepositsBySale, 'enteredByTakeover' => $enteredByTakeover] = self::getDepositsBySale($cPayment, $eFinancialYear, $getSaleId);
		}

		$candidates = [];

		foreach($passSales as $passSale) {

			$eSale = $passSale['eSale'];

			if($cSale->offsetExists($eSale['id']) === FALSE) {
				continue;
			}

			$paid = $payments[$eSale['id']] ?? self::getPaidEmpty();

			// L'avis du 01/12/2026, tout lu au journal sauf ce qui a été rendu : A les acomptes au 4191, R les remboursements
			// rendus à l'abonné au plus tard le dernier jour, Rp ceux que le journal porte déjà en produit négatif, S les
			// autres règlements importés, entrés en produit à leur import, et les acomptes que la reprise d'un règlement de
			// la finale y a mis sans qu'ils soient importés, L le livré. La créance est ce que l'abonné doit encore,
			// L - (S + A - R). La reprise remet en produit la part livrée que les acomptes nets ont réglée, et ce que les
			// remboursements importés en ont retiré : min(L - S, A - R) + Rp, jamais plus que A. Un remboursement rendu
			// sans être importé laisse son montant au 4191, et la ligne le dit (`refundMissing`)
			$deposits = $depositsBySale[$eSale['id']] ?? 0.0;
			$refunded = $refunds[$eSale['id']]['refunded'] ?? 0.0;
			$refundedImported = $refunds[$eSale['id']]['imported'] ?? 0.0;
			$received = $eFinancialYear->isCashReceipts() ? $paid['before'] : round(($imported[$eSale['id']] ?? 0.0) + ($enteredByTakeover[$eSale['id']] ?? 0.0), 2);
			$others = round($received - $deposits, 2);

			$delivered = $passSale['deliveredIncludingVat'];
			$due = round($delivered - ($others + $deposits - $refunded), 2);
			$depositReprise = round(min($deposits, max(0.0, min($delivered - $others, $deposits - $refunded)) + $refundedImported), 2);

			if($due <= 0.0 and $depositReprise <= 0.0) {
				continue;
			}

			$accounts = self::getAccountsFromRatio(new \preaccounting\RatioTransactionLib($eSale, $cAccount, cPayment: new \Collection(), isAccrual: TRUE));
			$settlement = self::getSettlement($paid);

			if($due > 0.0) {

				$candidate = self::getPassCandidate(self::SOURCE_PASS, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS, $eSale, $passSale, $accounts, $due / $eSale['priceIncludingVat'], [
					'isChecked' => self::isCheckedByDefault(self::FAMILY_CUSTOMER, $paid),
				] + $settlement);

				$candidate['vatLabels'] = self::getVatLabels($candidate['accounts'], self::FAMILY_CUSTOMER, \preaccounting\FecLib::getSaleVatPendingAccount($eSale, $cConfigurationHistory), NULL);

				$candidates[] = $candidate;

			}

			if($depositReprise > 0.0) {

				// Cochée quels que soient les règlements : l'acompte est encaissé, et décochée, la part livrée qu'il a
				// réglée n'entre en produit qu'avec la finale (arbitrage E1 du 30/11/2026)
				$candidate = self::getPassCandidate(self::SOURCE_PASS_DEPOSIT, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS, $eSale, $passSale, $accounts, $depositReprise / $eSale['priceIncludingVat'], [
					'isChecked' => TRUE,
				] + $settlement);

				// La TVA de la reprise est celle que les acomptes ont mise au 44587, entière quand la reprise prend tous les
				// acomptes, à sa part sinon : le 4191 et le 44587 de la souscription se soldent ensemble au centime. Sans
				// TVA d'acompte au journal, le HT et la TVA arrondis chacun par le prorata peuvent s'écarter d'un centime de ce
				// que les acomptes portent : la TVA prend l'écart, pour que la reprise rende au 4191 exactement ce qu'elle en retire
				if(array_key_exists($eSale['id'], $vatDepositsBySale)) {
					$candidate['vat'] = ($depositReprise === $deposits) ? $vatDepositsBySale[$eSale['id']] : round($vatDepositsBySale[$eSale['id']] * $depositReprise / $deposits, 2);
					$candidate['amountExcludingVat'] = round($depositReprise - $candidate['vat'], 2);
				} else {
					$candidate['vat'] = round($depositReprise - $candidate['amountExcludingVat'], 2);
				}

				$candidate['amountIncludingVat'] = $depositReprise;
				$candidate['accounts'] = self::fitAccounts($accounts, $candidate['amountExcludingVat'], $candidate['vat']);

				// La TVA de l'acompte attend au 44587 que la finale la régularise (`preaccounting\FecLib`, branche `$isDeposit`) :
				// la reprise en produit l'y solde pour la part reprise, comme la finale le fera pour le tout
				$candidate['vatLabels'] = array_fill_keys(array_keys($candidate['accounts']), \account\AccountLabelLib::pad(\account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS));
				$candidate['refundMissing'] = round($refunded - $refundedImported, 2);

				$candidates[] = $candidate;

			}

		}

		return $candidates;

	}

	/**
	 * Les acomptes de chaque souscription que le journal porte au 4191 au plus tard le dernier jour, sous l'id de sa vente,
	 * nets de leurs avoirs d'acompte, qui sont des règlements négatifs de même profil
	 * (`selling\InvoiceLib::createDepositCreditNote()`). Un acompte réglé que rien n'a encore importé n'a rien mis au 4191,
	 * et la reprise ne peut rendre que ce que le 4191 porte. Une souscription dont un règlement de la finale a débité le
	 * 4191 au plus tard ce jour n'y est pas : l'import de ce règlement a repris ses acomptes
	 * (`preaccounting\FecLib::reverseDepositItem()`). C'est le journal qui le dit, et non la date du règlement : la reprise
	 * de l'import n'est écrite qu'une fois, avec le règlement qui la porte (`preaccounting\FecLib::isDepositTakeoverPayment()`).
	 *
	 * La reprise retourne toutes les factures d'acompte de la finale, que leur règlement soit importé ou non
	 * (`preaccounting\FecLib::generateDepositTakeover()`) : ce qu'elle débite du 4191 au-delà des acomptes importés est
	 * entré en produit sans qu'aucune empreinte d'acompte le dise, et `enteredByTakeover` le porte sous l'id de la vente.
	 *
	 * Le règlement vit dans la base commune, le journal dans celle de la structure : deux requêtes, comme
	 * `filterNotImported()`.
	 *
	 * @param \Closure $getSaleId L'id de la vente d'un règlement
	 * `vat` porte sous l'id de la vente le solde, débit moins crédit, que l'import de ses acomptes comptés a mis au 44587,
	 * la TVA qui attend que la finale la régularise (`preaccounting\FecLib`, branche `$isDeposit`) ; une souscription
	 * sans TVA d'acompte n'y est pas.
	 *
	 * @return array{deposits: array<int, float>, vat: array<int, float>, enteredByTakeover: array<int, float>}
	 */
	private static function getDepositsBySale(\Collection $cPayment, FinancialYear $eFinancialYear, \Closure $getSaleId): array {

		$cPaymentJournal = $cPayment->find(fn($ePayment) => (
			in_array($ePayment['invoiceProfile'], [\payment\Payment::DEPOSIT, \payment\Payment::FINAL], TRUE) and
			$ePayment['accountingHash'] !== NULL
		));

		if($cPaymentJournal->empty()) {
			return ['deposits' => [], 'vat' => [], 'enteredByTakeover' => []];
		}

		$types = [];
		$debits = [];
		$vatDebits = [];

		foreach(\journal\Operation::model()
			->select(['hash', 'type', 'amount', 'accountLabel'])
			->whereHash('IN', $cPaymentJournal->getColumn('accountingHash'))
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS.'%'),
			)
			->whereFinancialYear('IN', FinancialYearLib::getAllUntil($eFinancialYear))
			->getCollection() as $eOperation) {

			$debit = ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];

			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS)) {
				$vatDebits[$eOperation['hash']] = round(($vatDebits[$eOperation['hash']] ?? 0.0) + $debit, 2);
			} else {
				$types[$eOperation['hash']][] = $eOperation['type'];
				$debits[$eOperation['hash']] = round(($debits[$eOperation['hash']] ?? 0.0) + $debit, 2);
			}

		}

		$deposits = [];
		$vat = [];
		$takenOver = [];

		foreach($cPaymentJournal as $ePayment) {

			$typesPayment = $types[$ePayment['accountingHash']] ?? [];
			$saleId = $getSaleId($ePayment);

			if($ePayment['invoiceProfile'] === \payment\Payment::DEPOSIT) {

				// Un acompte crédite le 4191, son avoir le débite
				$type = ($ePayment['amountIncludingVat'] < 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;

				if(in_array($type, $typesPayment, TRUE)) {

					$deposits[$saleId] = round(($deposits[$saleId] ?? 0.0) + (float)$ePayment['amountIncludingVat'], 2);

					if(array_key_exists($ePayment['accountingHash'], $vatDebits)) {
						$vat[$saleId] = round(($vat[$saleId] ?? 0.0) + $vatDebits[$ePayment['accountingHash']], 2);
					}

				}

			} else if(in_array(\journal\Operation::DEBIT, $typesPayment, TRUE)) {
				$takenOver[$saleId][$ePayment['accountingHash']] = $debits[$ePayment['accountingHash']];
			}

		}

		$enteredByTakeover = [];

		foreach($takenOver as $saleId => $debitsByHash) {
			$enteredByTakeover[$saleId] = round(array_sum($debitsByHash) - ($deposits[$saleId] ?? 0.0), 2);
		}

		return [
			'deposits' => array_diff_key($deposits, $takenOver),
			'vat' => array_diff_key($vat, $takenOver),
			'enteredByTakeover' => $enteredByTakeover,
		];

	}

	/**
	 * Ce que les règlements importés au plus tard le dernier jour ont reçu, sous l'id de la vente : un règlement payé que
	 * rien n'a importé n'est ni au 4191 ni en produit, et ne compte pas.
	 *
	 * @param \Closure $getSaleId L'id de la vente d'un règlement
	 * @return array<int, float>
	 */
	private static function sumImported(\Collection $cPayment, FinancialYear $eFinancialYear, \Closure $getSaleId): array {

		$hashesImported = self::getHashesImported($cPayment, $eFinancialYear);

		$imported = [];

		foreach($cPayment as $ePayment) {

			if(in_array($ePayment['accountingHash'], $hashesImported, TRUE)) {
				$saleId = $getSaleId($ePayment);
				$imported[$saleId] = round(($imported[$saleId] ?? 0.0) + (float)$ePayment['amountIncludingVat'], 2);
			}

		}

		return $imported;

	}

	/**
	 * Les empreintes des règlements que le journal porte au plus tard le dernier jour. Le règlement vit dans la base
	 * commune, le journal dans celle de la structure : deux requêtes, comme `filterNotImported()`.
	 *
	 * @return list<string>
	 */
	private static function getHashesImported(\Collection $cPayment, FinancialYear $eFinancialYear): array {

		$hashes = array_values(array_filter($cPayment->getColumn('accountingHash')));

		if($hashes === []) {
			return [];
		}

		return \journal\Operation::model()
			->whereHash('IN', $hashes)
			->whereFinancialYear('IN', FinancialYearLib::getAllUntil($eFinancialYear))
			->getColumn('hash');

	}

	/**
	 * Les remboursements notés sur les avoirs des livraisons annulées de chaque souscription (`pass\PassLib::refundOverpaid()`),
	 * en positif sous l'id de sa vente : `refunded`, ceux qui sont réglés au plus tard le dernier jour, à la date que
	 * l'import leur donne (`preaccounting\FecPaymentLib::getPaymentDate()`) comme aux autres règlements de la clôture, et
	 * `imported`, ceux que le journal porte à cette date. Chacun est compté jusqu'au montant de son avoir, comme
	 * `pass\PaymentLib::getPaid()` : au-delà, il ne rend rien que l'avoir fonde. Une souscription sans remboursement n'y
	 * est pas.
	 *
	 * @return array<int, array{refunded: float, imported: float}>
	 */
	private static function getRefundsOnCreditNotes(\structure\Structure $eStructure, \Collection $cSale, FinancialYear $eFinancialYear): array {

		if($cSale->empty()) {
			return [];
		}

		$cSaleCredit = \selling\SaleLib::whereCreditNote(\selling\Sale::model(), 'm')
			->select(['id', 'priceIncludingVat', 'duplicateOf'])
			->whereStructure($eStructure)
			->whereDuplicateOf('IN', $cSale->getIds())
			->wherePass('!=', NULL)
			->getCollection(index: 'id');

		if($cSaleCredit->empty()) {
			return [];
		}

		$cPayment = self::getPaid($eStructure, 'sale', $cSaleCredit->getIds());
		$hashesImported = self::getHashesImported($cPayment, $eFinancialYear);

		$byCreditNote = [];

		foreach($cPayment as $ePayment) {

			$saleCreditId = $ePayment['sale']['id'];
			$byCreditNote[$saleCreditId] ??= ['refunded' => 0.0, 'imported' => 0.0];

			if(\preaccounting\FecPaymentLib::getPaymentDate($ePayment) <= $eFinancialYear['endDate']) {
				$byCreditNote[$saleCreditId]['refunded'] -= (float)$ePayment['amountIncludingVat'];
			}

			if(in_array($ePayment['accountingHash'], $hashesImported, TRUE)) {
				$byCreditNote[$saleCreditId]['imported'] -= (float)$ePayment['amountIncludingVat'];
			}

		}

		$refunds = [];

		foreach($byCreditNote as $saleCreditId => $amounts) {

			$eSaleCredit = $cSaleCredit[$saleCreditId];
			$saleId = $eSaleCredit['duplicateOf']['id'];
			$limit = abs($eSaleCredit['priceIncludingVat']);

			$refunded = min(max(0.0, round($amounts['refunded'], 2)), $limit);

			$refunds[$saleId] ??= ['refunded' => 0.0, 'imported' => 0.0];
			$refunds[$saleId]['refunded'] = round($refunds[$saleId]['refunded'] + $refunded, 2);
			// Un remboursement importé est aussi rendu : la part importée ne dépasse pas ce qui l'est
			$refunds[$saleId]['imported'] = round($refunds[$saleId]['imported'] + min(max(0.0, round($amounts['imported'], 2)), $refunded), 2);

		}

		return $refunds;

	}

	/**
	 * Une candidate de souscription, sa créance au 4181 ou ses acomptes repris au 4191 : la part `$ratio` de la vente, HT
	 * et TVA ramenés ensemble pour que l'écriture tombe juste (`getUnsettledCandidate()`). Elle porte en plus
	 * `deliveriesDone` et `deliveriesTotal`, que l'écran cite.
	 *
	 * La contrepartie se pose ici et non par `getDefaultLabels()` seul : le bilan d'entrée qui suit un exercice en
	 * trésorerie lit `getUnsettled()` sans passer par `getCandidates()` (`EntryBalanceLib::getProposal()`).
	 */
	private static function getPassCandidate(string $source, string $counterpartClass, \selling\Sale $eSale, array $passSale, array $accounts, float $ratio, array $properties): array {

		return self::getUnsettledCandidate(self::FAMILY_CUSTOMER, $source, $eSale['id'], $accounts, $ratio, $properties + [
			'eSale' => $eSale,
			'name' => $eSale['customer']['name'],
			'document' => $passSale['document'],
			'documentDate' => $passSale['documentDate'],
			'counterpartLabel' => \account\AccountLabelLib::pad($counterpartClass),
			'deliveriesDone' => min($passSale['delivered'], $passSale['deliveries']),
			'deliveriesTotal' => $passSale['deliveries'],
		]);

	}

	/**
	 * Les factures électroniques de l'exercice encore dues au dernier jour, en trésorerie : reçues,
	 * une dette au fournisseur ; émises, une créance sur le client. Le filtre est celui de l'import à
	 * l'engagement (`preaccounting\InvoicingLib`), la facture datée de l'exercice. Une facture
	 * d'acompte n'a ni charge ni produit, seulement une avance : elle n'est pas proposée, et ce
	 * qu'elle a reçu compte sur sa facture finale.
	 */
	private static function getUnsettledInvoicings(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount, string $startDate, \Collection $cFinancialYearBefore): array {

		$cInvoicing = \invoicing\InvoicingLib::whereAccountable(\invoicing\Invoicing::model())
			->select(\invoicing\Invoicing::getSelection())
			->whereStatus(\invoicing\Invoicing::SYNCHRONIZED)
			->wherePdpStatus('!=', NULL)
			->wherePdpStatus('!=', \invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY)
			->whereProfile('!=', \invoicing\Invoicing::DEPOSIT)
			->where('paymentStatus IS NULL OR paymentStatus != '.\invoicing\Invoicing::model()->format(\invoicing\Invoicing::NEVER_PAID))
			->where('date BETWEEN '.\invoicing\Invoicing::model()->format($startDate).' AND '.\invoicing\Invoicing::model()->format($eFinancialYear['endDate']))
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		$cInvoicing = self::filterNotImported($cInvoicing, $eFinancialYear);

		if($cInvoicing->empty()) {
			return [];
		}

		\preaccounting\InvoicingLib::attachItemsToLines($cInvoicing);

		// Ce qu'une facture d'acompte a reçu se compte sur la finale qui la reprend.
		$finalByDeposit = [];

		foreach($cInvoicing as $eInvoicing) {
			foreach($eInvoicing['deposits'] as $depositId) {
				$finalByDeposit[(int)$depositId] = $eInvoicing['id'];
			}
		}

		$cPayment = self::getPaid($eStructure, 'invoicing', array_merge($cInvoicing->getIds(), array_keys($finalByDeposit)));
		$payments = self::sumPaid($cPayment, $eFinancialYear, fn(\payment\Payment $ePayment) => $finalByDeposit[$ePayment['invoicing']['id']] ?? $ePayment['invoicing']['id']);

		$candidates = [];

		$cConfigurationHistory = \structure\ConfigurationHistoryLib::getByField($eStructure, 'vatChargeability');

		$deducted = \vat\DeclarationPurchaseLib::getDeductedDueAt($eStructure, $cInvoicing->find(fn(\invoicing\Invoicing $eInvoicing) => $eInvoicing->isBuyer()), $eFinancialYear, $cFinancialYearBefore);
		// La déclaration qui a déduit la taxe, que l'écran nomme sous la facture tant qu'elle n'est pas constatée (getDeductedSignal())
		$deductedPeriods = \vat\DeclarationPurchaseLib::getDeductedPeriods($cInvoicing->find(fn(\invoicing\Invoicing $eInvoicing) => array_key_exists($eInvoicing['id'], $deducted)), $eFinancialYear, $cFinancialYearBefore);

		foreach($cInvoicing as $eInvoicing) {

			$isSupplier = $eInvoicing->isBuyer();
			$isDeducted = array_key_exists($eInvoicing['id'], $deducted);

			$paid = $payments[$eInvoicing['id']] ?? self::getPaidEmpty();
			$ratio = self::getRemainingRatio($eInvoicing['priceIncludingVat'], $paid);

			if($ratio === NULL) {
				continue;
			}

			// Les règlements des acomptes comptent parmi ceux de la finale : la part due se mesure sur la facture entière.
			$accounts = self::getAccountsFromRatio(new \preaccounting\RatioTransactionLib($eInvoicing, $cAccount, cPayment: new \Collection(), isAccrual: TRUE, isDepositIncluded: TRUE));

			if($isSupplier) {
				[$vatPendingAccount, $vatPendingServicePlan] = \preaccounting\FecLib::getPurchaseVatPending($eInvoicing, $eFinancialYear);
			} else {
				[$vatPendingAccount, $vatPendingServicePlan] = [\preaccounting\FecLib::getSaleVatPendingAccount($eInvoicing, $cConfigurationHistory), NULL];
			}

			$family = $isSupplier ? self::FAMILY_SUPPLIER : self::FAMILY_CUSTOMER;

			$candidate = self::getUnsettledCandidate($family, self::SOURCE_INVOICING, $eInvoicing['id'], $accounts, $ratio, [
				'eInvoicing' => $eInvoicing,
				'name' => \invoicing\InvoicingUi::getThirdPartyCounterpart($eInvoicing)['name'],
				'document' => $eInvoicing['number'],
				'documentDate' => $eInvoicing['date'],
				// La période se montre, elle ne répartit rien : en trésorerie, tout ce qui reste dû au dernier jour est de l'exercice
				'periodStartDate' => $eInvoicing['periodStartDate'],
				'periodEndDate' => $eInvoicing['periodEndDate'],
				'counterpartLabel' => \preaccounting\FecLib::getThirdPartyAccountLabel($eInvoicing) ?? self::getCollectiveLabel($family),
				'isChecked' => self::isCheckedByDefault($family, $paid, $isDeducted),
			] + self::getSettlement($paid));

			$candidate['vatLabels'] = self::getVatLabels($candidate['accounts'], $family, $vatPendingAccount, $vatPendingServicePlan);

			$sign = $eInvoicing->isReversedEntry() ? -1 : 1;

			// La trace se lit dans le sens de la pièce, comme ses comptes avant sign()
			$vatDeducted = $isDeducted ? self::getVatDeducted($candidate['accounts'], $deducted[$eInvoicing['id']], $vatPendingAccount, $vatPendingServicePlan) : [];
			$candidate['vatDeducted'] = array_map(fn(float $amount) => round($sign * $amount, 2), $vatDeducted);
			$candidate['vatDeductedPeriod'] = $deductedPeriods[$eInvoicing['id']] ?? NULL;

			$candidates[] = self::sign($candidate, $sign);

		}

		return $candidates;

	}

	/**
	 * Les factures de vente de l'exercice encore dues au dernier jour, en trésorerie. Le filtre est
	 * celui de l'import à l'engagement des factures (`preaccounting\InvoiceLib`), qui écarte une
	 * facture émise par la facturation électronique : c'est elle qui est la pièce, et
	 * `getUnsettledInvoicings()` la lit. Les règlements d'une finale comptent ceux de ses acomptes,
	 * qui la nomment (`payment.invoiceFinal`).
	 */
	private static function getUnsettledInvoices(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount, array $customerAccountLabels, string $startDate): array {

		// La facture d'une souscription n'est due que pour ses livraisons faites, par `getUnsettledPasses()`
		$mSalePass = new \selling\SaleModel()
			->where('s1.invoice', new \Sql('m1.id'))
			->where('s1.pass IS NOT NULL');

		$cInvoice = \selling\Invoice::model()
			->select(['id', 'accountingHash', 'priceIncludingVat'])
			->join(\selling\Customer::model(), 'm1.customer = m2.id')
			->where('m2.accountingIgnoredAt IS NULL')
			->where('m1.structure = '.$eStructure['id'])
			->where('m1.status NOT IN ('.\selling\Invoice::model()->format(\selling\Invoice::DRAFT).', '.\selling\Invoice::model()->format(\selling\Invoice::CANCELED).')')
			->where('m1.profile != '.\selling\Invoice::model()->format(\selling\Invoice::DEPOSIT))
			->where('m1.paymentStatus IS NULL OR m1.paymentStatus != '.\selling\Invoice::model()->format(\selling\Invoice::NEVER_PAID))
			->where('m1.invoicing IS NULL')
			->where('NOT '.$mSalePass->existsSql())
			->where('m1.priceExcludingVat != 0.0')
			->where('m1.date BETWEEN '.\selling\Invoice::model()->format($startDate).' AND '.\selling\Invoice::model()->format($eFinancialYear['endDate']))
			->getCollection(index: 'id');

		['ratios' => $ratios, 'payments' => $payments] = self::getRemainingRatios($eStructure, $eFinancialYear, $cInvoice, 'invoice', fn(\payment\Payment $ePayment) => $ePayment['invoiceFinal']->notEmpty() ? $ePayment['invoiceFinal']['id'] : $ePayment['invoice']['id']);

		if($ratios === []) {
			return [];
		}

		// Les règlements se lisent par `getPaid()`, qui compte ceux des acomptes avec la finale.
		$select = \preaccounting\InvoiceLib::getExportSelect();
		unset($select['cPayment']);
		$select[] = 'createdAt';

		$cInvoice = \selling\Invoice::model()
			->select($select)
			->whereStructure($eStructure)
			->whereId('IN', array_keys($ratios))
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		$cConfigurationHistory = \structure\ConfigurationHistoryLib::getByField($eStructure, 'vatChargeability');

		$candidates = [];

		foreach($cInvoice as $eInvoice) {

			$paid = $payments[$eInvoice['id']] ?? self::getPaidEmpty();
			$ratio = $ratios[$eInvoice['id']];

			// La répartition lit les articles de la facture, que ses ventes portent.
			$cItem = new \Collection();

			foreach($eInvoice['cSale'] as $eSale) {
				$cItem->mergeCollection($eSale['cItem']);
			}

			$eInvoice['cItem'] = $cItem;

			// Les règlements des acomptes comptent parmi ceux de la finale : la part due se mesure sur la facture entière.
			$accounts = self::getAccountsFromRatio(new \preaccounting\RatioTransactionLib($eInvoice, $cAccount, cPayment: new \Collection(), isAccrual: TRUE, isDepositIncluded: TRUE));

			$candidate = self::getUnsettledCandidate(self::FAMILY_CUSTOMER, self::SOURCE_INVOICE, $eInvoice['id'], $accounts, $ratio, [
				'eInvoice' => $eInvoice,
				'name' => $eInvoice['customer']['name'],
				'document' => $eInvoice['number'],
				'documentDate' => $eInvoice['date'],
				'counterpartLabel' => $customerAccountLabels[$eInvoice['customer']['id']] ?? self::getCollectiveLabel(self::FAMILY_CUSTOMER),
				'isChecked' => self::isCheckedByDefault(self::FAMILY_CUSTOMER, $paid),
			] + self::getSettlement($paid));

			$candidate['vatLabels'] = self::getVatLabels($candidate['accounts'], self::FAMILY_CUSTOMER, \preaccounting\FecLib::getSaleVatPendingAccount($eInvoice, $cConfigurationHistory), NULL);

			$candidates[] = $candidate;

		}

		return $candidates;

	}

	/**
	 * Les ventes livrées dans l'exercice sans facture et encore dues au dernier jour, en trésorerie :
	 * la vente est sa propre pièce (`preaccounting\FecLib::getDocumentDate()`). Le filtre est celui
	 * de l'import à l'engagement des ventes (`preaccounting\SaleLib`) : une vente aux particuliers,
	 * puisqu'une vente aux professionnels attend sa facture, qui entrera dans l'exercice où elle est
	 * datée ; ni marché ni vente de marché, qui sont au comptant (`FecLib::isSpotSale()`) ; ni
	 * autoconsommation, qui n'a pas de client à qui réclamer.
	 */
	private static function getUnsettledSales(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount, array $customerAccountLabels, string $startDate): array {

		$cSale = \selling\Sale::model()
			->select(['id', 'accountingHash', 'priceIncludingVat'])
			->join(\selling\Customer::model(), 'm1.customer = m2.id AND (m2.accountingIgnoredAt IS NOT NULL OR m2.accountingNature IS NOT NULL)', 'LEFT')
			->where('m2.id IS NULL')
			->where('m1.structure = '.$eStructure['id'])
			->where('m1.preparationStatus = '.\selling\Sale::model()->format(\selling\Sale::DELIVERED))
			->where('m1.profile = '.\selling\Sale::model()->format(\selling\Sale::SALE))
			->where('m1.type = '.\selling\Sale::model()->format(\selling\Sale::PRIVATE))
			// Une souscription n'est due que pour ses livraisons faites, par `getUnsettledPasses()`
			->where('m1.pass IS NULL')
			->where('m1.invoice IS NULL')
			->where('m1.paymentStatus IS NULL OR m1.paymentStatus != '.\selling\Sale::model()->format(\selling\Sale::NEVER_PAID))
			->where('m1.accountingIgnoredAt IS NULL')
			->where('m1.priceExcludingVat != 0.0')
			->where('m1.deliveredAt BETWEEN '.\selling\Sale::model()->format($startDate).' AND '.\selling\Sale::model()->format($eFinancialYear['endDate']))
			->getCollection(index: 'id');

		['ratios' => $ratios, 'payments' => $payments] = self::getRemainingRatios($eStructure, $eFinancialYear, $cSale, 'sale', fn(\payment\Payment $ePayment) => $ePayment['sale']['id']);

		if($ratios === []) {
			return [];
		}

		$cSale = \selling\Sale::model()
			->select(self::getSaleSelection())
			->whereStructure($eStructure)
			->whereId('IN', array_keys($ratios))
			->sort(['deliveredAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		$cConfigurationHistory = \structure\ConfigurationHistoryLib::getByField($eStructure, 'vatChargeability');

		$candidates = [];

		foreach($cSale as $eSale) {

			$paid = $payments[$eSale['id']] ?? self::getPaidEmpty();
			$ratio = $ratios[$eSale['id']];

			$accounts = self::getAccountsFromRatio(new \preaccounting\RatioTransactionLib($eSale, $cAccount, cPayment: new \Collection(), isAccrual: TRUE));

			$candidate = self::getUnsettledCandidate(self::FAMILY_CUSTOMER, self::SOURCE_SALE, $eSale['id'], $accounts, $ratio, [
				'eSale' => $eSale,
				'name' => $eSale['customer']['name'],
				'document' => $eSale['document'],
				'documentDate' => $eSale['deliveredAt'],
				'deliveredAt' => $eSale['deliveredAt'],
				'counterpartLabel' => $customerAccountLabels[$eSale['customer']['id']] ?? self::getCollectiveLabel(self::FAMILY_CUSTOMER),
				'isChecked' => self::isCheckedByDefault(self::FAMILY_CUSTOMER, $paid),
			] + self::getSettlement($paid));

			$candidate['vatLabels'] = self::getVatLabels($candidate['accounts'], self::FAMILY_CUSTOMER, \preaccounting\FecLib::getSaleVatPendingAccount($eSale, $cConfigurationHistory), NULL);

			$candidates[] = $candidate;

		}

		return $candidates;

	}

	/**
	 * Les justificatifs d'achat de l'exercice que rien n'a rattaché au dernier jour, en trésorerie
	 * (L3d) : la facture est arrivée, son règlement non, donc sa charge n'est entrée nulle part. La
	 * liste se lit à la date de fin, et non à l'instant : une facture de décembre réglée en janvier est
	 * rattachée quand on clôt en février, et elle était pourtant due au dernier jour (L3-30). Le même
	 * filtre écarte un justificatif déjà écrit dans l'exercice (L3c), sa ligne du journal y étant datée,
	 * sauf dans le groupe que ce point a écrit, qui le rattache (G4-3) : il s'y relit comme les autres.
	 *
	 * Un justificatif qui porte une facture électronique est écarté : `getUnsettledInvoicings()` la
	 * propose déjà. Une vente déposée (`OUT`) n'est pas une dette, et les créances viennent des factures
	 * et des ventes du produit, qu'elle compterait deux fois (L3-28).
	 *
	 * Montants et compte sont ceux que l'écriture d'un justificatif prendrait (`proof\WritingLib`) :
	 * les taux lus quand ils retombent sur le TTC, le taux seul sinon, le TTC en charge sans taux ni
	 * assujettissement. Le compte de charge est celui que le tiers a d'habitude (L3-1), à défaut aucun :
	 * la ligne le demande alors à l'écran (L3-29). La dette va au compte du tiers, à défaut au 408 comme
	 * une saisie à la main, faute de compte propre à lettrer (L3-31).
	 */
	private static function getUnsettledProofs(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount, string $startDate, array $hashesBefore): array {

		// Le groupe de l'exercice, et ceux des exercices précédents de la suite : applyPrevious() retire ensuite les
		// justificatifs d'un groupe que l'ouverture suivante n'a pas extourné
		$hashesWritten = array_merge(array_values($hashesBefore), Reconciliation::model()
			->select('hash')
			->whereFinancialYear($eFinancialYear)
			->whereCheckKey(ReconciliationLib::CHECK_ACCRUAL)
			->whereHash('!=', NULL)
			->getColumn('hash'));

		$cProof = \proof\Proof::model()
			->select([
				'id', 'fileName', 'nature', 'number', 'date', 'amount', 'vatByRate', 'currency', 'reading', 'edited', 'thirdPartyName', 'associate', 'createdAt',
				'thirdParty' => ['name', 'supplierAccountNumber'],
			])
			->whereStatus(\proof\Proof::ACTIVE)
			->whereDirection(\proof\Proof::IN)
			->whereInvoicing(NULL)
			->whereDate('>=', $startDate)
			->whereDate('<=', $eFinancialYear['endDate'])
			->whereAmount('!=', NULL)
			// Un autre document, devis ou bon de livraison, ne dit pas ce qui est dû (`Proof::isOther()`), ni
			// un mouvement de fonds à la banque, qui ne doit rien à personne (`Proof::isCashMovement()`), ni un échéancier,
			// dont le total couvre des échéances de l'exercice suivant (`Proof::isPaymentSchedule()`), ni un
			// paiement d'impôt, qui ne fait pas de charge (`Proof::isTaxPayment()`), ni une relance, dont la dette
			// est celle de la facture qu'elle réclame (`Proof::isReminder()`), ni un bulletin de paie, dont la dette
			// envers le salarié et les organismes ne se lit pas sur le net payé (`Proof::isPayslip()`), ni un relevé
			// bancaire, qui ne porte aucune dette (`Proof::isBankStatement()`)
			->or(
				fn() => $this->whereNature(NULL),
				fn() => $this->whereNature('NOT IN', [\proof\Proof::OTHER, \proof\Proof::CASH_WITHDRAWAL, \proof\Proof::CASH_DEPOSIT, \proof\Proof::CHEQUE_DEPOSIT, \proof\Proof::PAYMENT_SCHEDULE, \proof\Proof::TAX_PAYMENT, \proof\Proof::REMINDER, \proof\Proof::PAYSLIP, \proof\Proof::BANK_STATEMENT]),
			)
			->where(\proof\ProofLib::getTodoSql($eFinancialYear['endDate'], array_values(array_unique($hashesWritten))))
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		if($cProof->empty()) {
			return [];
		}

		$settlements = self::getProofSettlements($cProof->getIds());
		$vatPendingServicePlan = \vat\VatLib::getAccountingPlan($eFinancialYear);

		$candidates = [];
		$accountLabels = [];

		foreach($cProof as $eProof) {

			$type = \proof\WritingLib::getType($eProof);
			$fill = \proof\WritingLib::getFill($eProof, abs($eProof['amount']), $type);

			if($fill === NULL) {
				continue;
			}

			[$amountExcludingVat, $vat] = self::getProofAmounts($eStructure, $eProof, $fill);

			$candidate = self::getUnsettledCandidate(self::FAMILY_SUPPLIER, self::SOURCE_PROOF, $eProof['id'], ['' => ['amountExcludingVat' => $amountExcludingVat, 'vat' => $vat]], 1.0, [
				'eProof' => $eProof,
				'name' => $eProof['thirdParty']->empty() ? (string)$eProof['thirdPartyName'] : $eProof['thirdParty']['name'],
				'isThirdPartyMissing' => ($eProof['thirdParty']->empty() and $eProof['thirdPartyName'] !== NULL),
				'document' => $eProof->getDocument(),
				'documentDate' => $eProof['date'],
				'counterpartLabel' => $eProof['thirdParty']->empty()
					? \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS)
					: $eProof['thirdParty']->getSupplierAccountLabel(),
				'vatPendingServicePlan' => $vatPendingServicePlan,
				'proofSettlement' => $settlements[$eProof['id']] ?? NULL,
				'isChecked' => self::isCheckedByDefault(self::FAMILY_SUPPLIER, self::getPaidEmpty()),
			] + self::getSettlement(self::getPaidEmpty()));

			// Le compte habituel ne dépend que du tiers, et chacun coûte une requête sur le journal, sauf celui
			// d'un appel de cotisations sociales, qui dépend aussi de l'associé cotisant
			// (`WritingLib::getSocialContributionAccountLabel()`). Le compte mémoïsé peut être NULL, d'où
			// `array_key_exists()` plutôt que `??=`
			$accountKey = implode('-', [
				$eProof['thirdParty']->empty() ? 0 : $eProof['thirdParty']['id'],
				$eProof->isSocialContribution() ? ($eProof['associate']->empty() ? 0 : $eProof['associate']['id']) : '',
			]);

			if(array_key_exists($accountKey, $accountLabels) === FALSE) {
				$accountLabels[$accountKey] = \proof\WritingLib::getAccountLabel($eProof, \proof\WritingLib::FULL, $eFinancialYear);
			}

			$accountLabel = $accountLabels[$accountKey];

			$sign = match($type) {
				\journal\Operation::DEBIT => 1,
				\journal\Operation::CREDIT => -1,
			};

			$candidates[] = self::setProofAccount(self::sign($candidate, $sign), ($accountLabel === NULL) ? '' : \account\AccountLabelLib::pad($accountLabel), $cAccount);

		}

		return $candidates;

	}

	/**
	 * HT et TVA d'un justificatif, en valeur absolue : la règle de `proof\WritingLib::getOperations()`
	 * pour une écriture du TTC lu. Une structure qui n'est pas assujettie à la date de la pièce passe le
	 * TTC en charge.
	 */
	private static function getProofAmounts(\structure\Structure $eStructure, \proof\Proof $eProof, string $fill): array {

		$amountIncludingVat = round(abs($eProof['amount']), 2);

		if(\structure\ConfigurationLib::getHasVatByDate($eStructure, $eProof['date']) === FALSE) {
			return [$amountIncludingVat, 0.0];
		}

		$rates = \proof\WritingLib::getRates($eProof);

		if($fill === \proof\WritingLib::FULL and $rates !== []) {
			$vat = round(array_sum(array_column($rates, 'amount')), 2);
			return [round(array_sum(array_column($rates, 'base')), 2), $vat];
		}

		$rateKept = \proof\WritingLib::getRateKept($eProof, $fill);

		if($rateKept === NULL) {
			return [$amountIncludingVat, 0.0];
		}

		$vat = round($amountIncludingVat - $amountIncludingVat / (1 + $rateKept / 100), 2);

		return [round($amountIncludingVat - $vat, 2), $vat];

	}

	/**
	 * Ce qui a réglé le justificatif après le dernier jour, pour la colonne « Règlement » : `['methodName'
	 * => nom du moyen ou NULL, 'date' => date]`. Une opération bancaire prime sur une ligne du cahier,
	 * comme un règlement rapproché prime pour une pièce (`isMoreDeciding()`), puis la plus récente. Une
	 * opération bancaire dit le moyen que son libellé suggère, une ligne du cahier celui de son cahier.
	 * Une écriture seule ne dit rien du règlement. Les rattachements d'avant ne viennent jamais ici : ils
	 * ont écarté le justificatif.
	 */
	private static function getProofSettlements(array $proofIds): array {

		$settlements = [];

		$cProofCashflow = \proof\Cashflow::model()
			->select(['proof', 'cashflow' => ['date', 'suggestedMethod' => ['name']]])
			->whereProof('IN', $proofIds)
			->getCollection();

		foreach($cProofCashflow as $eProofCashflow) {

			$eCashflow = $eProofCashflow['cashflow'];
			$proofId = $eProofCashflow['proof']['id'];

			if(($settlements[$proofId]['isBank'] ?? FALSE) === FALSE or $eCashflow['date'] > $settlements[$proofId]['date']) {
				$settlements[$proofId] = [
					'isBank' => TRUE,
					'methodName' => $eCashflow['suggestedMethod']->empty() ? NULL : $eCashflow['suggestedMethod']['name'],
					'date' => $eCashflow['date'],
				];
			}

		}

		$cProofCash = \proof\Cash::model()
			->select(['proof', 'cash' => ['date', 'register' => ['paymentMethod' => ['name']]]])
			->whereProof('IN', $proofIds)
			->getCollection();

		foreach($cProofCash as $eProofCash) {

			$eCash = $eProofCash['cash'];
			$proofId = $eProofCash['proof']['id'];

			$settlement = $settlements[$proofId] ?? NULL;

			if($settlement === NULL or ($settlement['isBank'] === FALSE and $eCash['date'] > $settlement['date'])) {
				$settlements[$proofId] = [
					'isBank' => FALSE,
					'methodName' => $eCash['register']['paymentMethod']['name'],
					'date' => $eCash['date'],
				];
			}

		}

		return $settlements;

	}

	/**
	 * Le compte de charge d'un justificatif, celui que L3-1 propose, que l'écran fait choisir, ou que le
	 * groupe passé a écrit : tout le HT y va, dans le signe de la candidate, et sa TVA suit sa nature,
	 * une prestation attendant son paiement (44589), un bien se déduisant dès la facture (44586), comme
	 * une facture électronique reçue qui ne dit rien de son exigibilité
	 * (`FecLib::getPurchaseVatPending()`). Sans compte, la ligne ne se coche pas. Le compte du plan
	 * remplit le champ de la ligne.
	 */
	private static function setProofAccount(array $candidate, string $accountNumber, \Collection $cAccount): array {

		$candidate['eAccount'] = ($accountNumber === '') ? new \account\Account() : \account\AccountLib::findByAccountNumber($cAccount, $accountNumber);

		$candidate['accounts'] = [$accountNumber => [
			'amountExcludingVat' => $candidate['amountExcludingVat'],
			'vat' => $candidate['vat'],
		]];

		$candidate['vatLabels'] = ($accountNumber === '')
			? ['' => self::getDefaultVatLabel(self::FAMILY_SUPPLIER)]
			: self::getVatLabels($candidate['accounts'], self::FAMILY_SUPPLIER, \account\AccountSetting::VAT_BUY_PENDING_CLASS, $candidate['vatPendingServicePlan']);

		$candidate['isAccountMissing'] = ($accountNumber === '');

		return $candidate;

	}

	/**
	 * Les comptes que l'écran a postés sur les justificatifs et les acomptes d'achat, sous la clé de leur
	 * candidate (`accountNumber[fnp-proof-<id>]`), construits par `journal\Operation` comme la saisie à la main :
	 * un compte du plan de l'exercice. Un champ vidé retire le compte, et la case se décoche
	 * (`applySelection()` refuse alors une clé postée). Un refus s'accroche au champ de la ligne.
	 */
	public static function applyProofAccounts(FinancialYear $eFinancialYear, array $candidates, \Collection $cAccount, array $input): array {

		foreach($candidates as $index => $candidate) {

			if(self::isAccountChosen($candidate) === FALSE) {
				continue;
			}

			// Un champ absent du POST n'a rien choisi : le compte reste celui de la lecture
			$accountNumber = $input['accountNumber'][$candidate['key']] ?? NULL;

			if($accountNumber === NULL) {
				continue;
			}

			if($accountNumber === '') {
				$candidates[$index] = self::setAccountChosen($candidate, '', $cAccount);
				continue;
			}

			$fw = new \FailWatch();

			$eOperation = new \journal\Operation(['financialYear' => $eFinancialYear]);
			$eOperation->buildIndex(['accountNumber'], $input, $candidate['key']);

			if($fw->ok()) {

				$accountLabel = \account\AccountLabelLib::pad($eOperation['accountNumber']);

				// Un justificatif ou un acompte ne se constate qu'en charge : une immobilisation demande sa fiche, que le point ne crée pas (L3-47)
				if(\account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::CHARGE_ACCOUNT_CLASS)) {
					$candidates[$index] = self::setAccountChosen($candidate, $accountLabel, $cAccount);
				} else {
					\Fail::log('Reconciliation::proofAccountCharge', wrapper: 'accountNumber['.$candidate['key'].']');
				}

			}

		}

		return $candidates;

	}

	/** Les candidates dont le compte de charge se choisit sur leur ligne : un justificatif, un acompte d'achat. */
	public static function isAccountChosen(array $candidate): bool {

		return in_array($candidate['source'], [self::SOURCE_PROOF, self::SOURCE_PURCHASE_DEPOSIT], TRUE);

	}

	private static function setAccountChosen(array $candidate, string $accountNumber, \Collection $cAccount): array {

		return match($candidate['source']) {
			self::SOURCE_PROOF => self::setProofAccount($candidate, $accountNumber, $cAccount),
			self::SOURCE_PURCHASE_DEPOSIT => self::setPurchaseDepositAccount($candidate, $accountNumber, $cAccount),
		};

	}

	/**
	 * Les acomptes d'achat qu'aucune facture définitive ne solde au dernier jour de l'exercice, de cet exercice ou d'un
	 * précédent (décidé le 2026-12-07, avis du même jour). Une commande livrée sans sa facture est une charge de
	 * l'exercice, dette au 408 (PCG art. 1221-60, 408 « Fournisseurs - Factures non parvenues ») ; la livraison se
	 * demande, elle ne se déduit pas d'un acompte, donc chacun arrive décoché, et c'est sa case qui dit « livrée ».
	 *
	 * Le montant est celui de la répartition de l'acompte (`RatioTransactionLib`), le HT ou, pour une structure non
	 * assujettie, le TTC. La constatation a la forme d'une facture d'achat non parvenue, sa TVA au 44586 :
	 * - à l'engagement, l'import a écrit l'acompte au 409 pour son TTC, sa TVA au 44566 et contre-passée au 44587
	 *   (articles 269 et 271 du CGI) : la TVA passée au 44566 se déduit, le 44587 la tient en attente jusqu'à la
	 *   facture définitive, et la constatation porte toute sa TVA au 44586, que la déclaration ne lit pas, sans toucher
	 *   ni le 409 ni le 44587 (verdict de droit du 2026-12-07). Seul un acompte importé, sa ligne au 409 datée au plus
	 *   tard du dernier jour, se propose (filterPurchaseDepositsWritten()) ;
	 * - en trésorerie et à l'engagement porte fermée, l'acompte n'entre qu'avec son règlement, qui l'écrit de la même
	 *   façon, au 409 pour ce qu'il règle, sa TVA au 44566 contre-passée au 44587 : le règlement déduit sa TVA, le
	 *   44587 la tient en attente comme à l'engagement, et la constatation porte toute sa TVA, réglé ou non (verdict de
	 *   droit du 2026-12-07). Un acompte jamais réglé se propose aussi, la trésorerie constatant les dettes à la
	 *   clôture (article 74 du CGI).
	 *
	 * Une facture définitive datée au plus tard du dernier jour solde l'acompte. Datée après, l'acompte reste ouvert,
	 * sauf à l'engagement quand la définitive est elle-même proposée par sa période (getSupplierInvoices()) : la même
	 * charge serait constatée deux fois.
	 *
	 * Un acompte daté d'un exercice tenu au livre des recettes, ou d'avant, n'est pas proposé : ce livre l'a passé en charge
	 * à son paiement (`preaccounting\FecLib::isDepositAdvance()`), et le constater encore compterait la charge deux fois.
	 * Un acompte d'un exercice précédent que sa clôture a constaté arrive coché (applyPurchaseDepositsPrevious()).
	 *
	 * Le compte de charge se choisit sur la ligne, un acompte n'ayant pas de compte par ligne
	 * (`invoicing\Line::acceptUpdateAccountNumber()`) : celui que le fournisseur a d'habitude, à défaut aucun, et la
	 * case ne s'active qu'avec un compte. Un acompte de plusieurs natures se répartit par une saisie à la main.
	 */
	private static function getPurchaseDeposits(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount): array {

		$isAccrual = $eFinancialYear->isAccrualEnabled();

		$cFinancialYearReceipts = FinancialYearLib::getAll()->find(fn(FinancialYear $e) => $e->isCashReceipts() and $e['endDate'] < $eFinancialYear['startDate']);
		$dateReceipts = $cFinancialYearReceipts->empty() ? NULL : max($cFinancialYearReceipts->getColumn('endDate'));

		$selection = \invoicing\Invoicing::getSelection();
		$selection['depositOf'] = ['date', 'periodStartDate'];

		$cInvoicing = \invoicing\InvoicingLib::whereAccountable(\invoicing\Invoicing::model())
			->select($selection)
			->whereStatus(\invoicing\Invoicing::SYNCHRONIZED)
			->where(\invoicing\InvoicingLib::getDirectionCondition(\invoicing\Invoicing::IN))
			->wherePdpStatus('!=', NULL)
			->wherePdpStatus('!=', \invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY)
			->whereProfile(\invoicing\Invoicing::DEPOSIT)
			->where('paymentStatus IS NULL OR paymentStatus != '.\invoicing\Invoicing::model()->format(\invoicing\Invoicing::NEVER_PAID))
			->whereDate('<=', $eFinancialYear['endDate'])
			->whereDate('>', $dateReceipts, if: $dateReceipts !== NULL)
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id')
			->find(fn(\invoicing\Invoicing $eInvoicing) => self::isPurchaseDepositOpen($eInvoicing, $eFinancialYear, $isAccrual));

		if($isAccrual) {
			$cInvoicing = self::filterPurchaseDepositsWritten($cInvoicing, $eFinancialYear);
		}

		if($cInvoicing->empty()) {
			return [];
		}

		\preaccounting\InvoicingLib::attachItemsToLines($cInvoicing);

		$payments = $isAccrual ? [] : self::sumPaid(self::getPaid($eStructure, 'invoicing', $cInvoicing->getIds()), $eFinancialYear, fn(\payment\Payment $ePayment) => $ePayment['invoicing']['id']);

		$accountsProposed = [];
		$candidates = [];

		foreach($cInvoicing as $eInvoicing) {

			$accounts = self::getAccountsFromRatio(new \preaccounting\RatioTransactionLib($eInvoicing, $cAccount, cPayment: new \Collection(), isAccrual: TRUE));

			$paid = $payments[$eInvoicing['id']] ?? self::getPaidEmpty();
			$amountExcludingVat = self::sumAccounts($accounts, 'amountExcludingVat');
			$vat = round(self::sumAccounts($accounts, 'vat'), 2);

			$eThirdParty = $eInvoicing['seller'];
			$thirdPartyKey = $eThirdParty->empty() ? 0 : $eThirdParty['id'];

			// Le compte habituel coûte une requête sur le journal par fournisseur, et peut être NULL
			if(array_key_exists($thirdPartyKey, $accountsProposed) === FALSE) {
				$accountsProposed[$thirdPartyKey] = \bank\CashflowLib::suggestChargeAccountByThirdParty($eThirdParty);
			}

			$candidate = [
				'family' => self::FAMILY_SUPPLIER,
				'source' => self::SOURCE_PURCHASE_DEPOSIT,
				'id' => $eInvoicing['id'],
				'eInvoicing' => $eInvoicing,
				'eSale' => new \selling\Sale(),
				'eCash' => new \cash\Cash(),
				'name' => $eThirdParty->empty() ? '' : $eThirdParty['name'],
				'document' => $eInvoicing['number'],
				'documentDate' => $eInvoicing['date'],
				'deliveredAt' => NULL,
				'periodStartDate' => $eInvoicing['periodStartDate'],
				'periodEndDate' => $eInvoicing['periodEndDate'],
				'daysInYear' => NULL,
				'daysTotal' => NULL,
				'amountExcludingVat' => $amountExcludingVat,
				'vat' => $vat,
				'amountIncludingVat' => round($amountExcludingVat + $vat, 2),
				'isChecked' => FALSE,
				// Ce que l'écran de trésorerie dit du règlement de l'acompte, jamais lu à l'engagement
				'paidBefore' => $paid['before'],
			] + self::getSettlement($paid);

			$accountNumber = $accountsProposed[$thirdPartyKey];

			$candidates[] = self::setPurchaseDepositAccount($candidate, ($accountNumber === NULL) ? '' : \account\AccountLabelLib::pad($accountNumber), $cAccount);

		}

		return $candidates;

	}

	/**
	 * Un acompte d'un exercice précédent que la clôture de l'exercice qui précède a constaté, et dont l'ouverture a
	 * extourné le 408, arrive coché sur le compte que cette clôture lui a donné, comme une pièce de trésorerie
	 * (applyPrevious()) : sans nouvelle constatation, l'extourne retirerait la charge de l'exercice. La livraison a déjà
	 * été répondue. Constaté sans extourne, sa dette est restée au 408 par les à-nouveaux : il n'est plus proposé, sa
	 * charge compterait deux fois.
	 *
	 * Un acompte n'a pas de trace (getAccrualToWrite()) : sa ligne au 408 porte sa pièce et son fournisseur
	 * (getEntryLines()), c'est par les deux qu'il se retrouve dans le groupe de constatation de l'exercice précédent, deux
	 * fournisseurs pouvant numéroter leurs acomptes de la même façon.
	 */
	private static function applyPurchaseDepositsPrevious(array $candidates, FinancialYear $eFinancialYear, \Collection $cAccount): array {

		$documents = [];

		foreach($candidates as $candidate) {
			if($candidate['source'] === self::SOURCE_PURCHASE_DEPOSIT and $candidate['documentDate'] < $eFinancialYear['startDate']) {
				$documents[] = $candidate['document'];
			}
		}

		if($documents === []) {
			return $candidates;
		}

		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);
		// Un exercice précédent dont la clôture n'a rien constaté n'a pas de groupe, et getAccrualHashes() ne le nomme pas
		$hashPrevious = $eFinancialYearPrevious->empty() ? NULL : (self::getAccrualHashes(new \Collection([$eFinancialYearPrevious]))[$eFinancialYearPrevious['id']] ?? NULL);

		if($hashPrevious === NULL) {
			return $candidates;
		}

		$counterpartLabel = \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS);

		$cOperationPrevious = \journal\Operation::model()
			->select(['document', 'accountLabel', 'thirdParty'])
			->whereHash($hashPrevious)
			->whereDocument('IN', $documents)
			->getCollection();

		$accrued = [];

		foreach($cOperationPrevious as $eOperation) {
			if($eOperation['accountLabel'] === $counterpartLabel) {
				$accrued[] = self::getPurchaseDepositPreviousKey($eOperation['document'], $eOperation['thirdParty']);
			}
		}

		if($accrued === []) {
			return $candidates;
		}

		// L'extourne ne porte pas la pièce de l'acompte, mais celle de l'ouverture : elle se reconnaît à son groupe, qui
		// contre-passe toujours les lignes au 408 de la constatation, que l'ouverture extourne tout le groupe ou les seules
		// pièces au 408 (`OpeningLib::getReversableData()`), comme getAccrualsBefore() la reconnaît
		$isReversed = \journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL.\journal\JournalSetting::HASH_LETTER_RETAINED)
			->whereAccountLabel($counterpartLabel)
			->exists();

		$candidatesKept = [];

		foreach($candidates as $candidate) {

			if(
				$candidate['source'] !== self::SOURCE_PURCHASE_DEPOSIT or
				in_array(self::getPurchaseDepositPreviousKey($candidate['document'], $candidate['eInvoicing']['seller']), $accrued, TRUE) === FALSE
			) {
				$candidatesKept[] = $candidate;
				continue;
			}

			if($isReversed === FALSE) {
				continue;
			}

			$eOperation = self::getProofOperationWritten($candidate, $cOperationPrevious->find(fn(\journal\Operation $eOperation) => $eOperation['thirdParty']->is($candidate['eInvoicing']['seller'])));

			if($eOperation->notEmpty()) {
				$candidate = self::setPurchaseDepositAccount($candidate, $eOperation['accountLabel'], $cAccount);
			}

			$candidate['isPrevious'] = TRUE;
			$candidate['isPreviousAccrued'] = TRUE;
			$candidate['previousClosingDate'] = $eFinancialYearPrevious['endDate'];
			$candidate['isChecked'] = ($candidate['isAccountMissing'] === FALSE);

			$candidatesKept[] = $candidate;

		}

		return $candidatesKept;

	}

	private static function getPurchaseDepositPreviousKey(?string $document, \thirdParty\ThirdParty $eThirdParty): string {
		return ($eThirdParty->empty() ? '' : $eThirdParty['id']).' '.$document;
	}

	/** Une facture définitive datée au plus tard du dernier jour solde l'acompte, comme une définitive que la clôture propose déjà à l'engagement (getPurchaseDeposits()). */
	private static function isPurchaseDepositOpen(\invoicing\Invoicing $eInvoicing, FinancialYear $eFinancialYear, bool $isAccrual): bool {

		$eInvoicingFinal = $eInvoicing['depositOf'];

		if($eInvoicingFinal->empty()) {
			return TRUE;
		}

		if($eInvoicingFinal['date'] !== NULL and $eInvoicingFinal['date'] <= $eFinancialYear['endDate']) {
			return FALSE;
		}

		return (
			$isAccrual === FALSE or
			$eInvoicingFinal['periodStartDate'] === NULL or
			$eInvoicingFinal['periodStartDate'] > $eFinancialYear['endDate']
		);

	}

	/**
	 * À l'engagement, les acomptes que l'import a portés au 409 au plus tard le dernier jour, par l'empreinte qu'il leur
	 * a donnée : un acompte pas encore importé n'est au bilan nulle part, et l'import le fera entrer à sa date.
	 *
	 * Le 409 doit être ouvert au dernier jour, sans lettrage daté au plus tard de ce jour : une définitive qui l'a lettré
	 * l'a soldé, même sans le lien que la plateforme pose (`depositOf`), et sa charge est déjà au journal. Un lettrage
	 * partiel n'a pas de date et laisse le 409 ouvert (`journal\LetteringLib`).
	 */
	private static function filterPurchaseDepositsWritten(\Collection $cInvoicing, FinancialYear $eFinancialYear): \Collection {

		$hashes = array_values(array_filter($cInvoicing->getColumn('accountingHash')));

		if($hashes === []) {
			return new \Collection();
		}

		$hashesWritten = \journal\Operation::model()
			->whereHash('IN', $hashes)
			->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS.'%')
			->whereDate('<=', $eFinancialYear['endDate'])
			->where('letteredAt IS NULL OR letteredAt > '.\journal\Operation::model()->format($eFinancialYear['endDate']))
			->getColumn('hash');

		return $cInvoicing->find(fn(\invoicing\Invoicing $eInvoicing) => in_array($eInvoicing['accountingHash'], $hashesWritten, TRUE));

	}

	/**
	 * Le compte de charge d'un acompte d'achat, proposé, choisi à l'écran ou relu du groupe passé : tout le montant y
	 * va, et sa TVA encore due au 44586, comme une facture non parvenue saisie à la main. Sans compte, la ligne ne se
	 * coche pas.
	 */
	private static function setPurchaseDepositAccount(array $candidate, string $accountNumber, \Collection $cAccount): array {

		$candidate['eAccount'] = ($accountNumber === '') ? new \account\Account() : \account\AccountLib::findByAccountNumber($cAccount, $accountNumber);

		$candidate['accounts'] = [$accountNumber => [
			'amountExcludingVat' => $candidate['amountExcludingVat'],
			'vat' => $candidate['vat'],
		]];

		$candidate['vatLabels'] = [$accountNumber => self::getDefaultVatLabel(self::FAMILY_SUPPLIER)];
		$candidate['isAccountMissing'] = ($accountNumber === '');

		return $candidate;

	}

	/**
	 * Une candidate de trésorerie : ce qui reste dû de la pièce, au prorata de ce qu'elle porte, HT
	 * et TVA ramenés ensemble pour que l'écriture tombe juste.
	 */
	private static function getUnsettledCandidate(string $family, string $source, int $id, array $accounts, float $ratio, array $properties): array {

		$amountExcludingVat = round(self::sumAccounts($accounts, 'amountExcludingVat') * $ratio, 2);
		$vat = round(self::sumAccounts($accounts, 'vat') * $ratio, 2);

		return $properties + [
			'family' => $family,
			'source' => $source,
			'id' => $id,
			'eInvoicing' => new \invoicing\Invoicing(),
			'eInvoice' => new \selling\Invoice(),
			'eSale' => new \selling\Sale(),
			'eCash' => new \cash\Cash(),
			'deliveredAt' => NULL,
			'periodStartDate' => NULL,
			'periodEndDate' => NULL,
			'daysInYear' => NULL,
			'daysTotal' => NULL,
			'amountExcludingVat' => $amountExcludingVat,
			'vat' => $vat,
			'amountIncludingVat' => round($amountExcludingVat + $vat, 2),
			'accounts' => self::fitAccounts($accounts, $amountExcludingVat, $vat),
		];

	}

	/**
	 * Les pièces de vente encore dues au dernier jour, et la part qui en reste due, d'après une lecture qui ne porte que
	 * ce qui en décide : l'empreinte (`filterNotImported()`), le montant (`getRemainingRatio()`) et l'identifiant, par
	 * lequel `getPaid()` lit les règlements. Les articles, le client et les ventes d'une facture, qui pèsent le plus, ne se
	 * lisent ensuite que pour les pièces qui restent : la plupart sont réglées avant le dernier jour.
	 *
	 * @param string $property La colonne du règlement qui nomme la pièce (`getPaid()`)
	 * @param \Closure $getDocumentId La pièce d'un règlement (`sumPaid()`)
	 * @return array{ratios: array<int, float>, payments: array<int, array>} La part due par pièce restante, et les règlements de chaque pièce lue
	 */
	private static function getRemainingRatios(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cDocument, string $property, \Closure $getDocumentId): array {

		$cDocument = self::filterNotImported($cDocument, $eFinancialYear);

		if($cDocument->empty()) {
			return ['ratios' => [], 'payments' => []];
		}

		$cPayment = self::getPaid($eStructure, $property, $cDocument->getIds());
		$payments = self::sumPaid($cPayment, $eFinancialYear, $getDocumentId);

		$ratios = [];

		foreach($cDocument as $eDocument) {

			$ratio = self::getRemainingRatio($eDocument['priceIncludingVat'], $payments[$eDocument['id']] ?? self::getPaidEmpty());

			if($ratio !== NULL) {
				$ratios[$eDocument['id']] = $ratio;
			}

		}

		return ['ratios' => $ratios, 'payments' => $payments];

	}

	/**
	 * Les pièces dont l'empreinte comptable est posée dans l'exercice ou avant : leur produit ou leur
	 * charge y est entré par l'import de la pièce. Une empreinte posée dans l'exercice suivant laisse
	 * la pièce due au dernier jour. Un encaissement au cahier de caisse ne marque pas la pièce, son
	 * import pose l'empreinte sur le seul règlement de la ligne (`PaymentAccountingLib::setImported()`) :
	 * c'est le règlement, daté, qui la retire (`getPaid()`).
	 *
	 * Les pièces vivent dans la base commune ou dans celle de la structure, le journal dans celle de
	 * la structure : deux requêtes.
	 */
	private static function filterNotImported(\Collection $cDocument, FinancialYear $eFinancialYear): \Collection {

		$hashes = array_values(array_filter($cDocument->getColumn('accountingHash')));

		if($hashes === []) {
			return $cDocument;
		}

		$hashesImported = \journal\Operation::model()
			->whereHash('IN', $hashes)
			->whereFinancialYear('IN', FinancialYearLib::getAllUntil($eFinancialYear))
			->getColumn('hash');

		return $cDocument->find(fn($eDocument) => in_array($eDocument['accountingHash'], $hashesImported, TRUE) === FALSE);

	}

	/**
	 * Les règlements reçus des pièces, par la colonne qui les nomme. Le règlement vit dans la base
	 * commune, son mouvement bancaire dans celle de la structure : le cadriciel les lit en deux
	 * requêtes. Une facture se lit aussi par `invoiceFinal`, que portent les règlements de ses
	 * acomptes.
	 */
	private static function getPaid(\structure\Structure $eStructure, string $property, array $ids): \Collection {

		if($ids === []) {
			return new \Collection();
		}

		$mPayment = \payment\Payment::model()
			->select([
				'id', 'source', 'amountIncludingVat', 'paidAt', 'methodName', 'methodWallet', 'invoiceProfile', 'accountingHash',
				'sale' => ['deliveredAt'],
				'invoice' => ['date'],
				'invoiceFinal',
				'invoicing' => ['date'],
				'cashflow' => ['date'],
			])
			->whereStructure($eStructure)
			->whereStatus(\payment\Payment::PAID);

		if($property === 'invoice') {
			$mPayment->or(
				fn() => $this->whereInvoice('IN', $ids),
				fn() => $this->whereInvoiceFinal('IN', $ids),
			);
		} else {
			$mPayment->where($property, 'IN', $ids);
		}

		return $mPayment->getCollection(index: 'id');

	}

	/**
	 * Les règlements de chaque pièce, rangés avant ou après le dernier jour à la date que l'import
	 * leur donne (`preaccounting\FecPaymentLib::getPaymentDate()`) : `[id de la pièce => ['before'
	 * => somme, 'after' => somme, 'afterBank' => somme, 'count' => nombre, 'ePaymentDeciding' =>
	 * règlement]]`, `afterBank` ne comptant que ce qui est réglé après le dernier jour par une opération
	 * bancaire rapprochée.
	 *
	 * Le règlement qui décide est celui que l'écran montre pour dire pourquoi la pièce est rangée où
	 * elle l'est : parmi ceux d'après le dernier jour, le plus récent des rapprochés d'une opération
	 * bancaire, à défaut le plus récent. C'est la même hiérarchie que `isCheckedByDefault()`.
	 */
	private static function sumPaid(\Collection $cPayment, FinancialYear $eFinancialYear, \Closure $getDocumentId): array {

		$payments = [];

		foreach($cPayment as $ePayment) {

			$documentId = $getDocumentId($ePayment);
			$side = (\preaccounting\FecPaymentLib::getPaymentDate($ePayment) <= $eFinancialYear['endDate']) ? 'before' : 'after';

			$payments[$documentId] ??= self::getPaidEmpty();
			$payments[$documentId][$side] = round($payments[$documentId][$side] + (float)$ePayment['amountIncludingVat'], 2);
			$payments[$documentId]['count']++;

			if($side === 'after') {

				if($ePayment['cashflow']->notEmpty()) {
					$payments[$documentId]['afterBank'] = round($payments[$documentId]['afterBank'] + (float)$ePayment['amountIncludingVat'], 2);
				}

				if(self::isMoreDeciding($ePayment, $payments[$documentId]['ePaymentDeciding'])) {
					$payments[$documentId]['ePaymentDeciding'] = $ePayment;
				}

			}

		}

		return $payments;

	}

	/** Les règlements d'une pièce qui n'en a aucun, tels que `sumPaid()` les rendrait. */
	private static function getPaidEmpty(): array {
		return ['before' => 0.0, 'after' => 0.0, 'afterBank' => 0.0, 'count' => 0, 'ePaymentDeciding' => new \payment\Payment()];
	}

	private static function isMoreDeciding(\payment\Payment $ePayment, \payment\Payment $ePaymentDeciding): bool {

		if($ePaymentDeciding->empty()) {
			return TRUE;
		}

		if($ePayment['cashflow']->notEmpty() !== $ePaymentDeciding['cashflow']->notEmpty()) {
			return $ePayment['cashflow']->notEmpty();
		}

		return (\preaccounting\FecPaymentLib::getPaymentDate($ePayment) > \preaccounting\FecPaymentLib::getPaymentDate($ePaymentDeciding));

	}

	/**
	 * Ce qui range une pièce de trésorerie à l'écran, d'après ses règlements tels que `sumPaid()` les
	 * rend, ou `getPaidEmpty()` pour une pièce qui n'en a aucun.
	 */
	private static function getSettlement(array $paid): array {

		$ePaymentDeciding = $paid['ePaymentDeciding'];
		$count = $paid['count'];

		if($ePaymentDeciding->empty()) {
			$settlement = self::SETTLEMENT_NONE;
		} else if($ePaymentDeciding['cashflow']->notEmpty()) {
			$settlement = self::SETTLEMENT_BANK;
		} else {
			$settlement = self::SETTLEMENT_LATE;
		}

		return [
			'settlement' => $settlement,
			'ePaymentDeciding' => $ePaymentDeciding,
			'paymentDate' => $ePaymentDeciding->empty() ? NULL : \preaccounting\FecPaymentLib::getPaymentDate($ePaymentDeciding),
			'paymentsOther' => $ePaymentDeciding->empty() ? $count : $count - 1,
		];

	}

	/**
	 * La part de la pièce encore due au dernier jour, entre 0 exclu et 1, ou NULL quand il ne reste
	 * rien. Pièce et règlements se lisent dans le même signe, celui de la pièce : un avoir se
	 * rembourse en négatif. Un trop-perçu ne laisse rien à constater.
	 */
	private static function getRemainingRatio(float $amountIncludingVat, array $paid): ?float {

		if($amountIncludingVat === 0.0) {
			return NULL;
		}

		$remaining = round($amountIncludingVat - $paid['before'], 2);

		if($remaining === 0.0 or ($remaining > 0) !== ($amountIncludingVat > 0)) {
			return NULL;
		}

		return min(1.0, $remaining / $amountIncludingVat);

	}

	/**
	 * Décochée par défaut, parce qu'en trésorerie un encaissement passé en banque sans rapprochement
	 * ne laisse aucun règlement : la pièce paraîtrait due alors que son produit est déjà dans
	 * l'exercice (`creances-dettes/mesure.md`, 1 372 ventes de 2025 sans règlement en dev). Seule
	 * arrive cochée une créance dont un règlement est rapproché d'une opération bancaire datée après
	 * le dernier jour : cette date est la seule que l'utilisateur ne saisit pas, et la seule qui
	 * prouve que la vente était due au dernier jour. Un règlement saisi après coup, en espèces ou
	 * sans opération bancaire, ne le prouve pas : en dev, 556 des 668 ventes réglées après le
	 * dernier jour étaient des espèces de 2025 saisies en masse en 2026 (même fichier, mesure du 09/10/2026).
	 * Arbitrage du 09/10/2026, précisé le même jour sur cette mesure.
	 *
	 * Une facture reçue dont une déclaration a déjà déduit la taxe arrive cochée : décochée, la dette
	 * manquerait au bilan et la taxe déduite resterait au crédit du 44585 sans règlement pour la
	 * solder (`getVatDeducted()`).
	 */
	private static function isCheckedByDefault(string $family, array $paid, bool $isDeducted = FALSE): bool {

		return match($family) {
			self::FAMILY_CUSTOMER => ($paid['afterBank'] !== 0.0),
			self::FAMILY_SUPPLIER => $isDeducted,
		};

	}

	/**
	 * La part de la TVA de chaque compte d'une facture reçue qu'une déclaration a déjà déduite avant le
	 * règlement (CGI, art. 271, I, 2 et 3 ; CGI, art. 269, 2, a) : l'écriture de clôture la porte au
	 * débit du 44585, qui solde la constatation de la déclaration, au lieu de la poser une seconde fois
	 * en TVA à payer ou en attente (`getEntryLines()`). Le reste de la trace au dernier jour
	 * (`vat\DeclarationPurchaseLib::getDeductedDueAt()`) se prend compte par compte, la part 44562 sur les
	 * immobilisations comme la trace l'a coupée (`\asset\AssetLib::isAsset()`), la part 44566 sur les
	 * autres, chacun dans la limite de sa propre TVA : jamais plus que la TVA due de la facture, et ce
	 * que la trace ne couvre pas garde le compte de `getVatLabels()`. Les comptes dont la TVA est
	 * déductible dès la facture se servent d'abord : une prestation dont la TVA attend le règlement
	 * n'a de droit qu'au paiement, et ne prend que ce que la trace laisse, quand la déclaration l'a
	 * déduite sur le choix de la période.
	 *
	 * Un avoir solde au crédit du 44585 la constatation que sa déclaration a passée au débit, que ses montants soient
	 * négatifs ou positifs : le reste de la trace est positif, il se prend sur la TVA des comptes dans le sens de la
	 * pièce et rend la part dans le signe de ses comptes. Un avoir à montants positifs est ensuite retourné avec ses
	 * comptes (`sign()`), un avoir à montants négatifs l'est déjà. Un compte de signe contraire à la pièce, une remise
	 * sur une facture, ne prend rien.
	 *
	 * @return array<string, float> La part déduite, sous les seuls comptes qui en portent une
	 */
	private static function getVatDeducted(array $accounts, array $remaining, ?string $vatPendingAccount, ?string $vatPendingServicePlan): array {

		$isPending = fn(string $accountNumber) => \preaccounting\FecLib::isVatPendingOnAccount($vatPendingAccount, $vatPendingServicePlan, $accountNumber);

		// Le sens de la pièce : un avoir à montants négatifs porte une TVA négative, et sa part déduite le suit
		$direction = (array_sum(array_column($accounts, 'vat')) < 0.0) ? -1 : 1;

		$accountNumbers = array_map(strval(...), array_keys($accounts));
		usort($accountNumbers, fn(string $a, string $b) => $isPending($a) <=> $isPending($b));

		$vatDeducted = [];

		foreach($accountNumbers as $accountNumber) {

			$vat = $direction * $accounts[$accountNumber]['vat'];

			if($vat <= 0.0) {
				continue;
			}

			$property = \asset\AssetLib::isAsset($accountNumber) ? 'vatAsset' : 'vat';
			$share = round(min($vat, $remaining[$property]), 2);

			if($share <= 0.0) {
				continue;
			}

			$remaining[$property] = round($remaining[$property] - $share, 2);
			$vatDeducted[$accountNumber] = $direction * $share;

		}

		return $vatDeducted;

	}

	/** Le compte collectif du tiers, quand sa fiche ne lui en donne pas de propre. */
	private static function getCollectiveLabel(string $family): string {

		return \account\AccountLabelLib::pad(match($family) {
			self::FAMILY_SUPPLIER => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS,
			self::FAMILY_CUSTOMER => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS,
		});

	}

	/**
	 * Le compte de TVA de chaque compte d'une pièce : celui que l'import à l'engagement lui aurait
	 * donné, l'attente (44588, 44589) quand la TVA attend le règlement, sinon la TVA à établir ou à
	 * recevoir. C'est ce que le règlement soldera si l'exercice suivant passe à l'engagement.
	 */
	private static function getVatLabels(array $accounts, string $family, ?string $vatPendingAccount, ?string $vatPendingServicePlan): array {

		$vatLabels = [];

		foreach(array_keys($accounts) as $accountNumber) {

			$vatLabels[$accountNumber] = \preaccounting\FecLib::isVatPendingOnAccount($vatPendingAccount, $vatPendingServicePlan, (string)$accountNumber)
				? \account\AccountLabelLib::pad($vatPendingAccount)
				: self::getDefaultVatLabel($family);

		}

		return $vatLabels;

	}

	/**
	 * Les comptes d'une candidate que sa source ne donne pas : la saisie à la main et les pièces de
	 * l'engagement se constatent en 408 et 4181, leur TVA en 44586 et 44587.
	 */
	private static function getDefaultLabels(array $candidate): array {

		return [
			'counterpartLabel' => \account\AccountLabelLib::pad(match($candidate['family']) {
				self::FAMILY_SUPPLIER => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS,
				self::FAMILY_CUSTOMER => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS,
			}),
			'vatLabels' => array_fill_keys(array_keys($candidate['accounts']), self::getDefaultVatLabel($candidate['family'])),
		];

	}

	private static function getDefaultVatLabel(string $family): string {

		return \account\AccountLabelLib::pad(match($family) {
			self::FAMILY_SUPPLIER => \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS,
			self::FAMILY_CUSTOMER => \account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS,
		});

	}

	/**
	 * Les lignes d'écriture que la clôture passera pour ces candidates (bout 39c), dans la forme
	 * qu'attend `ReconciliationLib::writeEntry()`.
	 *
	 * Une FNP fait une écriture par pièce : ses comptes de charge au débit pour le HT, la TVA à payer
	 * (44586) au débit, le fournisseur à recevoir (408) au crédit pour le TTC. Les FAE d'un même
	 * client font une seule écriture, ventes facturées et lignes du cahier confondues : le client à
	 * établir (4181) au débit pour le TTC, les comptes de produit au crédit pour le HT, la TVA à
	 * établir (44587) au crédit. C'est le regroupement de la planche du bout 39 : le tiers se lettre
	 * ensuite en une fois, quand sa facture arrive.
	 *
	 * Ces comptes sont ceux de la candidate (`counterpartLabel`, `vatLabels`) : en trésorerie, une
	 * pièce de l'exercice se constate au compte propre de son tiers et à la TVA d'attente que l'import
	 * lui aurait donnée. Le compte du tiers entre dans la clé du regroupement : une pièce et une
	 * saisie à la main d'un même client restent deux écritures, que l'ouverture de l'exercice suivant
	 * sépare (`OpeningLib::getReversableData()`).
	 *
	 * Un avoir arrive en négatif : sa ligne s'écrit du côté opposé, en valeur absolue. Une candidate
	 * sans compte n'arrive pas jusqu'ici, elle ne se coche pas (`applySelection()`).
	 *
	 * Les sommes se font sur les comptes des candidates, déjà arrondis au centime, et le TTC en est
	 * la somme : l'écriture est équilibrée par construction. Le libellé et la pièce viennent de
	 * `ClosingAccrualUi`, la traduction n'étant pas l'affaire du Lib. Le tiers est celui de la
	 * facture électronique ou du client, jamais créé ici : une vente dont le client n'a pas encore de
	 * tiers s'écrit sans tiers, comme l'import le ferait après lui en avoir donné un.
	 */
	public static function getEntryLines(array $candidates, \Collection $cAccount, FinancialYear $eFinancialYear): array {

		$groups = [];

		foreach($candidates as $candidate) {

			// Deux lignes saisies sous le même libellé sont la même pièce : une seule écriture, comme deux
			// ventes d'un même client.
			$key = match($candidate['family']) {
				self::FAMILY_SUPPLIER => ($candidate['source'] === self::SOURCE_MANUAL) ? self::FAMILY_SUPPLIER.'-'.self::SOURCE_MANUAL.'-'.$candidate['document'] : self::getKey($candidate),
				self::FAMILY_CUSTOMER => $candidate['family'].'-'.$candidate['counterpartLabel'].'-'.$candidate['name'],
			};

			// Le vendeur lu sur un justificatif n'est pas un tiers : son nom va au libellé, pas aux lignes (L3-45)
			$groups[$key] ??= [
				'family' => $candidate['family'],
				'name' => ($candidate['source'] === self::SOURCE_PROOF and self::getThirdParty($candidate)->empty()) ? '' : $candidate['name'],
				'candidates' => [],
				'eThirdParty' => new \thirdParty\ThirdParty(),
				'counterpartLabel' => $candidate['counterpartLabel'],
				'isAwaitingDocument' => self::isAwaitingDocument($candidate['counterpartLabel']),
				'accounts' => [],
				'vat' => [],
			];

			$groups[$key]['candidates'][] = $candidate;

			if($groups[$key]['eThirdParty']->empty()) {
				$groups[$key]['eThirdParty'] = self::getThirdParty($candidate);
			}

			foreach($candidate['accounts'] as $accountNumber => $byAccount) {

				$vatLabel = $candidate['vatLabels'][$accountNumber];
				// Le compte que la déclaration n'a pas couvert n'est pas nommé (getVatDeducted())
				$vatDeducted = $candidate['vatDeducted'][$accountNumber] ?? 0.0;

				$groups[$key]['accounts'][$accountNumber] = round(($groups[$key]['accounts'][$accountNumber] ?? 0.0) + $byAccount['amountExcludingVat'], 2);
				$groups[$key]['vat'][$vatLabel] = round(($groups[$key]['vat'][$vatLabel] ?? 0.0) + $byAccount['vat'] - $vatDeducted, 2);

				if($vatDeducted !== 0.0) {
					$vatDeductedLabel = \account\AccountLabelLib::pad(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS);
					$groups[$key]['vat'][$vatDeductedLabel] = round(($groups[$key]['vat'][$vatDeductedLabel] ?? 0.0) + $vatDeducted, 2);
				}

			}

		}

		$lines = [];

		foreach($groups as $group) {

			$description = ClosingAccrualUi::getEntryDescription($group, $eFinancialYear);
			$document = ClosingAccrualUi::getEntryDocument($group);
			$amountIncludingVat = round(array_sum($group['accounts']) + array_sum($group['vat']), 2);
			$counterpartLabel = $group['counterpartLabel'];

			[$goodsType, $counterpartType] = match($group['family']) {
				self::FAMILY_SUPPLIER => [\journal\Operation::DEBIT, \journal\Operation::CREDIT],
				self::FAMILY_CUSTOMER => [\journal\Operation::CREDIT, \journal\Operation::DEBIT],
			};

			$line = fn(string $accountLabel, string $type, float $amount, \thirdParty\ThirdParty $eThirdParty, string $name) => \financialYear\ReconciliationLib::line(
				['eAccount' => \account\AccountLib::findByAccountNumber($cAccount, $accountLabel), 'accountLabel' => $accountLabel],
				($amount < 0) ? self::getOppositeType($type) : $type,
				abs($amount),
				$description,
				$document,
				$eThirdParty,
				$name
			);

			// La contrepartie ouvre l'écriture d'une FAE et termine celle d'une FNP : c'est l'ordre dans
			// lequel on lit un journal, le compte de tiers en tête d'une créance.
			if($group['family'] === self::FAMILY_CUSTOMER) {
				$lines[] = $line($counterpartLabel, $counterpartType, $amountIncludingVat, $group['eThirdParty'], $group['name']);
			}

			foreach($group['accounts'] as $accountNumber => $amountExcludingVat) {
				$lines[] = $line($accountNumber, $goodsType, $amountExcludingVat, $group['eThirdParty'], $group['name']);
			}

			// Le 44585 porte le tiers de la facture : son règlement relit ce que la clôture y a soldé par le fournisseur et
			// non par le seul numéro, que deux fournisseurs peuvent partager (`preaccounting\FecLib::getVatAccruedLines()`)
			$vatDeductedLabel = \account\AccountLabelLib::pad(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS);

			foreach($group['vat'] as $vatLabel => $vat) {

				if((string)$vatLabel === $vatDeductedLabel) {
					$lines[] = $line((string)$vatLabel, $goodsType, $vat, $group['eThirdParty'], $group['name']);
				} else {
					$lines[] = $line((string)$vatLabel, $goodsType, $vat, new \thirdParty\ThirdParty(), '');
				}

			}

			if($group['family'] === self::FAMILY_SUPPLIER) {
				$lines[] = $line($counterpartLabel, $counterpartType, $amountIncludingVat, $group['eThirdParty'], $group['name']);
			}

		}

		// Une ligne à zéro ne se propose pas : une pièce reçue sans montant, ou une TVA nulle, n'a rien
		// à constater, et le journal n'en voudrait pas.
		return array_values(array_filter($lines, fn($line) => round($line['amount'], 2) !== 0.0));

	}

	/**
	 * Ce que le point porte au-delà des candidates (bout 39e) : les lignes de la sélection, le montant
	 * de la marge, et ce qui a bougé depuis le groupe passé.
	 *
	 * Le montant est ce qui est constaté quand le groupe existe, ce qui est coché sinon : c'est le
	 * chiffre que l'utilisateur lit, et la signature du point le suit. Il reste absent tant que le
	 * point n'a rien à montrer, ni candidate, ni ligne saisie, ni groupe, pour que la marge ne dise
	 * pas « 0,00 € à constater » à côté d'un point vide. Le groupe diverge quand ce qui est coché ne
	 * donne plus les mêmes lignes que lui, une pièce ayant changé de montant depuis ; une candidate
	 * neuve se compte à part, elle est décochée et ne pèse pas dans les lignes.
	 */
	public static function getEntryData(array $candidates, array $manualCandidates, \Collection $cOperationWritten, \Collection $cAccount, FinancialYear $eFinancialYear): array {

		$selected = array_merge(
			array_values(array_filter($candidates, fn($candidate) => $candidate['isChecked'])),
			$manualCandidates
		);

		$entry = self::getEntryLines($selected, $cAccount, $eFinancialYear);

		$checkedTotal = self::sumDebit(array_map(fn($line) => ['type' => $line['type'], 'amount' => $line['amount']], $entry));
		$writtenTotal = self::sumDebit($cOperationWritten->getArrayCopy());
		$isWritten = $cOperationWritten->notEmpty();

		if($candidates === [] and $manualCandidates === [] and $isWritten === FALSE) {
			$amount = NULL;
		} else {
			$amount = $isWritten ? $writtenTotal : $checkedTotal;
		}

		return [
			'entry' => $entry,
			'amount' => $amount,
			'checkedTotal' => $checkedTotal,
			'writtenTotal' => $writtenTotal,
			'isDiverging' => ($isWritten and ($checkedTotal !== $writtenTotal or count($entry) !== $cOperationWritten->count())),
			'newCandidates' => count(array_filter($candidates, fn($candidate) => $candidate['isNew'])),
		];

	}

	/**
	 * Ce que l'écran de trésorerie montre en plus de la sélection (tour 2 de la planche,
	 * `creances-dettes/planche.md`) : les lignes rangées par groupe, et la pesée du geste.
	 *
	 * À part de `getEntryData()`, qui sert aussi à écrire et à signer le point : elle lit le résultat de
	 * l'exercice, que seul l'écran affiche. Elle ne s'appelle donc que là où l'écran se rend, sur un
	 * point qui porte déjà sa sélection et ses lignes (`entry`, `cOperationWritten`). À l'engagement,
	 * l'écran n'a ni groupe ni pesée, seulement la case du tableau, `isAllChecked`, que les deux
	 * régimes reçoivent.
	 *
	 * Chaque groupe porte ses lignes, leur nombre, leur TTC, s'il arrive tout coché, s'il s'ouvre de
	 * lui-même, sur la règle des piles du résumé du cahier, et sous `accrued` le nombre de ses pièces que
	 * la clôture de l'exercice précédent a constatées, que le titre des pièces anciennes dit quand le
	 * groupe replié cache leurs cases. Les huit groupes sont toujours là, l'écran taisant ceux qui sont
	 * vides.
	 *
	 * La pesée ne se fait que tant que rien n'est écrit : sur un point déjà passé, l'écran relit ce qui
	 * est écrit, et le geste qu'il propose est de le reprendre, pas de le passer. Le résultat avant le
	 * geste est donc celui de l'exercice tel quel, le résultat après lui ajoute l'écriture proposée. Ce
	 * qui reste hors du bilan se compte en ventes décochées, TTC : c'est la créance que le bilan ne
	 * montrera pas.
	 */
	public static function getScreenData(FinancialYear $eFinancialYear, array $check, array $manualPartials = []): array {

		// La case du tableau couvre aussi les lignes saisies, comme `FinancialYearReconciliation.updateGroups()`
		$isAllChecked = self::isAllChecked(array_merge($check['candidates'], $check['manualCandidates']));

		if($eFinancialYear->isCashAccounting() === FALSE) {
			return ['groups' => [], 'weigh' => [], 'isAllChecked' => $isAllChecked, 'proofsIncomplete' => 0, 'manualPartials' => $manualPartials];
		}

		$proofsIncomplete = $eFinancialYear->acceptCheck() ? self::countProofsIncomplete($eFinancialYear) : 0;

		$groups = [];

		foreach(self::GROUPS as $group) {
			$groups[$group] = ['key' => $group, 'candidates' => []];
		}

		foreach(array_merge($check['candidates'], $check['manualCandidates']) as $candidate) {
			$groups[self::getGroupKey($candidate)]['candidates'][] = $candidate + ['deductedSignal' => self::getDeductedSignal($candidate)];
		}

		foreach($groups as $group => ['candidates' => $candidates]) {

			$count = count($candidates);

			$partials = array_filter($manualPartials, fn($candidate) => self::getGroupKey($candidate) === $group);

			$groups[$group] += [
				'count' => $count,
				'amountIncludingVat' => round(array_sum(array_column(array_merge($candidates, $partials), 'amountIncludingVat')), 2),
				'isAllChecked' => self::isAllChecked($candidates),
				// La case d'une saisie à la main reste active, celle d'une candidate attend son compte (`getCandidateRow()`)
				'isCheckable' => array_filter($candidates, fn($candidate) => $candidate['source'] === self::SOURCE_MANUAL or $candidate['isAccountMissing'] === FALSE) !== [],
				'isOpen' => \cash\RegisterLib::isSummaryStackOpen($count),
				'accrued' => count(array_filter($candidates, fn($candidate) => $candidate['isPreviousAccrued'])),
				'notAccrued' => count(array_filter($candidates, fn($candidate) => $candidate['isPreviousAccrued'] === FALSE)),
			];

		}

		if($check['cOperationWritten']->notEmpty()) {
			return ['groups' => $groups, 'weigh' => [], 'isAllChecked' => $isAllChecked, 'proofsIncomplete' => $proofsIncomplete, 'manualPartials' => $manualPartials];
		}

		$selected = array_merge(
			array_filter($check['candidates'], fn($candidate) => $candidate['isChecked']),
			$check['manualCandidates'],
			$manualPartials
		);

		$sumFamily = fn(array $candidates, string $family, string $property) => round(array_sum(array_column(array_filter($candidates, fn($candidate) => $candidate['family'] === $family), $property)), 2);

		$resultBefore = round(\overview\IncomeStatementLib::computeResult($eFinancialYear), 2);

		return [
			'groups' => $groups,
			'isAllChecked' => $isAllChecked,
			'proofsIncomplete' => $proofsIncomplete,
			'manualPartials' => $manualPartials,
			'weigh' => [
				// Une ligne incomplète qui compte au total appelle le bouton qui l'enregistre, et son refus
				'isVerify' => ($check['entry'] === [] and $manualPartials === []),
				'resultBefore' => $resultBefore,
				// Une ligne incomplète pèse ce que son écriture pèsera : son HT, en produit ou en charge
				'resultAfter' => round($resultBefore + self::getResultEffect($check['entry']) + $sumFamily($manualPartials, self::FAMILY_CUSTOMER, 'amountExcludingVat') - $sumFamily($manualPartials, self::FAMILY_SUPPLIER, 'amountExcludingVat'), 2),
				'salesExcludingVat' => $sumFamily($selected, self::FAMILY_CUSTOMER, 'amountExcludingVat'),
				'purchasesExcludingVat' => $sumFamily($selected, self::FAMILY_SUPPLIER, 'amountExcludingVat'),
				// Des acomptes laissés au 4191 sont encaissés : ils ne comptent pas parmi les ventes non encaissées
				'salesLeftIncludingVat' => $sumFamily(array_filter($check['candidates'], fn($candidate) => $candidate['isChecked'] === FALSE and $candidate['source'] !== self::SOURCE_PASS_DEPOSIT), self::FAMILY_CUSTOMER, 'amountIncludingVat'),
				// Le livre des recettes ne lit que les encaissements : une créance constatée n'y entre pas.
				'hasIncomeBook' => (\journal\IncomeBookLib::getYearsByFinancialYear($eFinancialYear) !== []),
			],
		];

	}

	/**
	 * Ce que l'écran dit sous une facture d'achat dont une déclaration a déjà déduit la taxe (bout 1b-4c du lot
	 * tva-biens-periode-droit) : la période de cette déclaration et le reste de la trace au dernier jour, celui que
	 * l'écriture de clôture solde au débit du 44585 quand la facture est cochée (getEntryLines()). Décochée, ce reste
	 * demeure au crédit du 44585 sans dette fournisseur en face. NULL pour une facture sans trace comptée, pour une
	 * créance, et pour un avoir, dont le reste est au débit du 44585 : aucun texte ne le dit encore.
	 *
	 * @return array{from: string, to: string, amount: float}|null
	 */
	public static function getDeductedSignal(array $candidate): ?array {

		// Seule une facture électronique porte une trace : un justificatif, une pièce de caisse ou une ligne saisie n'en ont pas
		if($candidate['source'] !== self::SOURCE_INVOICING or $candidate['family'] !== self::FAMILY_SUPPLIER) {
			return NULL;
		}

		$period = $candidate['vatDeductedPeriod'];

		if($period === NULL) {
			return NULL;
		}

		$amount = round(array_sum($candidate['vatDeducted']), 2);

		if($amount <= 0.0) {
			return NULL;
		}

		return $period + ['amount' => $amount];

	}

	/**
	 * Le contrôle du 44585 à la clôture en trésorerie : le solde du compte au dernier jour, après l'écriture des dettes
	 * et créances, passée ou proposée. Une écriture passée est déjà dans la balance ; une écriture proposée s'y ajoute,
	 * comme `ClosingLib::withVatEntryEffect()` le fait pour la TVA. Créditeur, ce solde est une taxe déduite par une
	 * déclaration sur une facture qui n'a ni règlement enregistré ni dette constatée : le point est à vérifier, jamais
	 * bloquant, la structure gardant le choix de ne pas constater la dette. Soldé, il est conforme. Les factures se
	 * comptent par leur trace, celles qui restent décochées (getDeductedSignal()), pas par le solde.
	 *
	 * Le point ne paraît pas sans matière : aucune facture tracée et un compte soldé. Débiteur, il ne paraît pas non
	 * plus : aucun texte d'écran ne le dit, et le cas ne vient pas de ce bout (un avoir tracé laissé décoché).
	 *
	 * @param array $trialBalanceVat La balance des comptes 445, sous leur numéro (`ClosingLib::getChecksData()`)
	 * @return array{status: string, amount: ?float, count: int}|null
	 */
	public static function getDeductedCheck(array $candidates, array $entry, bool $isWritten, array $trialBalanceVat): ?array {

		$class = \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS;

		$balance = 0.0;

		foreach($trialBalanceVat as $accountLabel => $line) {
			if(str_starts_with((string)$accountLabel, $class)) {
				$balance += $line['debit'] - $line['credit'];
			}
		}

		if($isWritten === FALSE) {

			foreach($entry as $line) {
				if(str_starts_with((string)$line['accountLabel'], $class)) {
					$balance += match($line['type']) {
						\journal\Operation::DEBIT => $line['amount'],
						\journal\Operation::CREDIT => -$line['amount'],
					};
				}
			}

		}

		$balance = round($balance, 2);

		$traced = array_filter($candidates, fn(array $candidate) => self::getDeductedSignal($candidate) !== NULL);

		if($balance > 0.0 or ($balance === 0.0 and $traced === [])) {
			return NULL;
		}

		// Soldé, le point n'a pas de montant à montrer : « 0,00 € nul » ne dirait rien de plus que son libellé
		return [
			'status' => ($balance < 0.0) ? ClosingLib::STATUS_WATCH : ClosingLib::STATUS_OK,
			'amount' => ($balance < 0.0) ? $balance : NULL,
			'count' => count(array_filter($traced, fn(array $candidate) => $candidate['isChecked'] === FALSE)),
		];

	}

	/**
	 * Les justificatifs d'achat que `getUnsettledProofs()` ne peut pas proposer faute de valeurs
	 * (planche 14, G1-4) : à rattacher, sans facture électronique, déposés depuis le début de
	 * l'exercice, et sans date, ou datés dans l'exercice sans TTC. Le dépôt n'a pas de borne haute :
	 * sans date, rien ne dit à quel exercice le justificatif appartient.
	 */
	public static function countProofsIncomplete(FinancialYear $eFinancialYear): int {

		return \proof\Proof::model()
			->whereStatus(\proof\Proof::ACTIVE)
			->whereDirection(\proof\Proof::IN)
			->whereInvoicing(NULL)
			->whereCreatedAt('>=', $eFinancialYear['startDate'])
			->or(
				fn() => $this->whereDate(NULL),
				fn() => $this
					->whereDate('>=', $eFinancialYear['startDate'])
					->whereDate('<=', $eFinancialYear['endDate'])
					->whereAmount(NULL),
			)
			->where(\proof\ProofLib::getTodoSql())
			->count();

	}

	/** Une pièce sans compte ne se coche pas : la case d'en-tête ne regarde que les autres, comme `CheckboxField.all()` les saute. */
	private static function isAllChecked(array $candidates): bool {

		$candidatesCheckable = array_filter($candidates, fn($candidate) => $candidate['isAccountMissing'] === FALSE);

		return ($candidatesCheckable !== [] and array_filter($candidatesCheckable, fn($candidate) => $candidate['isChecked'] === FALSE) === []);

	}

	private static function getGroupKey(array $candidate): string {

		// Une ligne saisie n'a pas de pièce datée, elle est de l'exercice : sa source se lit d'abord, la ligne
		// partielle de l'aperçu ne portant que sa famille et ses montants (getManualPartials())
		if($candidate['source'] !== self::SOURCE_MANUAL and $candidate['isPrevious']) {
			return self::GROUP_PREVIOUS;
		}

		// Rangé par son règlement, un acompte tomberait sous « Achats non réglés » quand il est réglé
		if($candidate['source'] === self::SOURCE_PURCHASE_DEPOSIT) {
			return self::GROUP_SUPPLIER_DEPOSIT;
		}

		if($candidate['family'] === self::FAMILY_SUPPLIER) {
			return match($candidate['source']) {
				self::SOURCE_INVOICING, self::SOURCE_SALE, self::SOURCE_INVOICE, self::SOURCE_CASH, self::SOURCE_PROOF, self::SOURCE_PASS => self::GROUP_SUPPLIER,
				self::SOURCE_MANUAL => self::GROUP_SUPPLIER_MANUAL,
			};
		}

		if($candidate['source'] === self::SOURCE_MANUAL) {
			return self::GROUP_CUSTOMER_MANUAL;
		}

		// Rangés par leur règlement, des acomptes encaissés tomberaient sous un titre qui le nie
		if($candidate['source'] === self::SOURCE_PASS_DEPOSIT) {
			return self::GROUP_CUSTOMER_DEPOSIT;
		}

		return match($candidate['settlement']) {
			self::SETTLEMENT_BANK => self::GROUP_CUSTOMER_BANK,
			self::SETTLEMENT_LATE => self::GROUP_CUSTOMER_LATE,
			self::SETTLEMENT_NONE => self::GROUP_CUSTOMER_NONE,
		};

	}

	/** Ce que des lignes d'écriture font au résultat : un produit au crédit l'augmente, une charge au débit le diminue, et l'inverse les défait. */
	private static function getResultEffect(array $lines): float {

		$effect = 0.0;

		foreach($lines as $line) {

			if(
				str_starts_with($line['accountLabel'], (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS) === FALSE and
				str_starts_with($line['accountLabel'], (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS) === FALSE
			) {
				continue;
			}

			$effect = round($effect + match($line['type']) {
				\journal\Operation::CREDIT => $line['amount'],
				\journal\Operation::DEBIT => -$line['amount'],
			}, 2);

		}

		return $effect;

	}

	/**
	 * Passe le groupe de la sélection et garde la trace des pièces qu'il constate : les traces de
	 * l'exercice sont retirées, le groupe est écrit ou remplacé par `ReconciliationLib::writeEntry()`,
	 * puis une trace est posée par pièce cochée, pour la part que le groupe en constate. Le règlement de
	 * la pièce la lit pour savoir s'il solde une créance ou une dette (`preaccounting\FecLib`). Chaque
	 * trace passe par `build()` : les invariants du module valent aussi pour ce que la clôture écrit
	 * elle-même.
	 */
	public static function writeEntry(FinancialYear $eFinancialYear, Reconciliation $eReconciliation, array $candidates, array $entry, string $description): void {

		Accrual::model()->beginTransaction();

		AccrualLib::deleteByFinancialYear($eFinancialYear);

		ReconciliationLib::writeEntry($eFinancialYear, $eReconciliation, $entry, $description);

		if($eReconciliation['hash'] !== NULL) {

			foreach($candidates as $candidate) {

				// Une pièce sans compte n'entre pas dans le groupe (`getEntryLines()`), elle n'est donc pas constatée.
				if($candidate['isChecked'] === FALSE or $candidate['isAccountMissing']) {
					continue;
				}

				$eAccrual = self::getAccrualToWrite($candidate, $eFinancialYear);

				if($eAccrual->notEmpty()) {
					AccrualLib::create($eAccrual);
				}

				if($candidate['source'] === self::SOURCE_PROOF) {
					self::attachProof($candidate['eProof'], $eReconciliation['hash']);
				}

			}

		}

		Accrual::model()->commit();

	}

	/**
	 * La taxe qu'un dépôt de déclaration vient de constater au 44585, refaite dans l'écriture des dettes d'un exercice en
	 * trésorerie tant qu'elle se reprend : les lignes de taxe de chaque facture deviennent celles que « Reprendre les
	 * écritures » écrirait (getEntryLines()), la part déduite lue comme la reprise la lit
	 * (`vat\DeclarationPurchaseLib::getDeductedDueAt()`). Sans cela, la constatation créditait le 44585 et l'écriture
	 * gardait son débit au 44586, tous deux au bilan si l'écriture se figeait sans reprise. Les autres lignes, l'empreinte
	 * de l'écriture et ses traces (Accrual) ne changent pas : la charge, la dette et la taxe totale de la facture restent
	 * celles que la clôture a constatées.
	 *
	 * Appelée dans la transaction du dépôt (`vat\DeclarationPurchaseLib::writeFinding()`), une fois la trace marquée de
	 * l'empreinte de sa constatation, que getDeductedDueAt() lit alors. Les lignes de l'écriture se relisent sous verrou :
	 * une ligne numérotée ou rattachée à une déclaration ne change plus (`financialYear/page/index.p.php`,
	 * `journal\OperationLib::isValidated()`), et la clôture de l'exercice numérote toute l'écriture dans sa transaction.
	 * Une reprise qui la remplace pendant le dépôt attend que le dépôt finisse, ou l'a déjà remplacée, et l'écriture se
	 * relit alors sous sa nouvelle empreinte.
	 *
	 * Une facture dont le groupe écrit ne porte plus les comptes, les montants et la taxe totale que la clôture proposerait
	 * n'est pas touchée : l'écriture est périmée, et l'écran la dit à reprendre (getEntryData(), `isDiverging`).
	 *
	 * @param list<int> $invoicingIds Les factures dont le dépôt a crédité une part au 44585
	 * @return array<int, float> La part passée du 44586 au 44585 de chaque facture refaite, dans le signe de la pièce
	 */
	public static function writeDeducted(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $invoicingIds): array {

		if($invoicingIds === [] or $eFinancialYear->isCashAccounting() === FALSE or $eFinancialYear['status'] === FinancialYear::CLOSE) {
			return [];
		}

		$hash = ReconciliationLib::getEntryHash(ReconciliationLib::getByCheck($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL));

		if($hash === NULL) {
			return [];
		}

		$cOperation = self::getEntryForUpdate($hash);

		// Les lignes lues sous verrou ne sont plus là : une reprise validée pendant le dépôt a remplacé l'écriture, sans
		// lire la trace que le dépôt n'avait pas encore validée. Son empreinte se relit sous verrou, la reprise étant finie,
		// et ses lignes après elle.
		if($cOperation->empty()) {

			$hash = ReconciliationLib::getEntryHash(Reconciliation::model()
				->select(['hash'])
				->whereFinancialYear($eFinancialYear)
				->whereCheckKey(ReconciliationLib::CHECK_ACCRUAL)
				->option('for-update')
				->getCollection());

			if($hash === NULL) {
				return [];
			}

			$cOperation = self::getEntryForUpdate($hash);

		}

		$isFrozen = fn(\journal\Operation $eOperation) => ($eOperation['number'] !== NULL or $eOperation['vatDeclaration']->notEmpty());

		if($cOperation->empty() or $cOperation->find($isFrozen)->notEmpty()) {
			return [];
		}

		// Une liste et non la collection : les lignes du groupe se retrouvent par leur rang
		$operations = [];

		foreach($cOperation as $eOperation) {
			$operations[] = $eOperation;
		}
		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		$keys = array_map(fn(int $invoicingId) => self::getKey(['family' => self::FAMILY_SUPPLIER, 'source' => self::SOURCE_INVOICING, 'id' => $invoicingId]), $invoicingIds);

		$moved = [];

		foreach(self::getCandidates($eStructure, $eFinancialYear, $cAccount) as $candidate) {

			if(in_array($candidate['key'], $keys, TRUE) === FALSE or $candidate['isAccountMissing']) {
				continue;
			}

			$share = self::rewriteDeducted($eFinancialYear, $operations, self::getEntryLines([$candidate], $cAccount, $eFinancialYear), $candidate['vatLabels']);

			if($share !== 0.0) {
				$moved[$candidate['id']] = $share;
			}

		}

		return $moved;

	}

	/** Les lignes de l'écriture des dettes, dans l'ordre de leur écriture, lues sous verrou (writeDeducted()). */
	private static function getEntryForUpdate(string $hash): \Collection {

		return \journal\Operation::model()
			->select(['id', 'financialYear', 'journalCode', 'hash', 'accountLabel', 'thirdParty', 'description', 'document', 'type', 'amount', 'number', 'vatDeclaration'])
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection();

	}

	/**
	 * Les lignes de taxe du groupe écrit d'une facture, remplacées par celles de `$lines`, le groupe que la reprise
	 * écrirait. Le groupe se retrouve par sa contrepartie, qui porte le tiers de la facture, son libellé et sa pièce : deux
	 * fournisseurs qui partagent un numéro de facture ont deux contreparties. Ses lignes sont celles qui la précèdent sous
	 * le même libellé et la même pièce, dans l'ordre où getEntryLines() les a écrites, les lignes de taxe sans tiers, et le
	 * 44585 de la facture, qu'un dépôt précédent a pu ajouter après elle.
	 *
	 * @param list<\journal\Operation> $operations Les lignes de l'écriture, dans l'ordre de leur écriture
	 * @return float La part passée au 44585, zéro quand rien n'est refait
	 */
	private static function rewriteDeducted(FinancialYear $eFinancialYear, array $operations, array $lines, array $vatLabels): float {

		$vatDeductedLabel = \account\AccountLabelLib::pad(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS);
		$vatLabels = array_merge(array_map(strval(...), array_values($vatLabels)), [$vatDeductedLabel]);

		// Une FNP termine par sa contrepartie (getEntryLines())
		$counterpart = $lines[array_key_last($lines)];
		$eThirdParty = $counterpart['eThirdParty'];

		$isGroup = fn(\journal\Operation $eOperation) => ($eOperation['description'] === $counterpart['description'] and $eOperation['document'] === $counterpart['document']);

		$counterpartIndexes = array_keys(array_filter($operations, fn(\journal\Operation $eOperation) => (
			$isGroup($eOperation) and
			$eOperation['accountLabel'] === $counterpart['accountLabel'] and
			$eOperation['type'] === $counterpart['type'] and
			$eOperation['thirdParty']->is($eThirdParty)
		)));

		if(count($counterpartIndexes) !== 1) {
			return 0.0;
		}

		$counterpartIndex = $counterpartIndexes[0];
		$written = [$operations[$counterpartIndex]];

		for($index = $counterpartIndex - 1; $index >= 0; $index--) {

			$eOperation = $operations[$index];

			$isLine = ($isGroup($eOperation) and (
				$eOperation['thirdParty']->is($eThirdParty) or
				($eOperation['thirdParty']->empty() and in_array($eOperation['accountLabel'], $vatLabels, TRUE))
			));

			if($isLine === FALSE) {
				break;
			}

			$written[] = $eOperation;

		}

		for($index = $counterpartIndex + 1; $index < count($operations); $index++) {

			$eOperation = $operations[$index];

			if($isGroup($eOperation) and $eOperation['accountLabel'] === $vatDeductedLabel and $eOperation['thirdParty']->is($eThirdParty)) {
				$written[] = $eOperation;
			}

		}

		$signed = fn(string $type, float $amount) => match($type) {
			\journal\Operation::DEBIT => $amount,
			\journal\Operation::CREDIT => -$amount,
		};

		$signature = function(array $rows) use ($signed, $vatLabels): array {

			$accounts = [];
			$vat = 0.0;

			foreach($rows as $row) {

				if(in_array((string)$row['accountLabel'], $vatLabels, TRUE)) {
					$vat = round($vat + $signed($row['type'], (float)$row['amount']), 2);
				} else {
					$accounts[] = $row['accountLabel'].' '.$row['type'].' '.round((float)$row['amount'], 2);
				}

			}

			sort($accounts);

			return [$accounts, $vat];

		};

		// La charge, la dette et la taxe totale de la facture sont celles de l'écriture : seule la répartition de la taxe change
		if($signature($written) !== $signature($lines)) {
			return 0.0;
		}

		$operationsVat = [];

		foreach($written as $eOperation) {

			if(in_array($eOperation['accountLabel'], $vatLabels, TRUE) === FALSE) {
				continue;
			}

			// Deux lignes d'un même compte de taxe ne viennent pas de getEntryLines()
			if(isset($operationsVat[$eOperation['accountLabel']])) {
				return 0.0;
			}

			$operationsVat[$eOperation['accountLabel']] = $eOperation;

		}

		$linesVat = [];

		foreach($lines as $line) {
			if(in_array((string)$line['accountLabel'], $vatLabels, TRUE)) {
				$linesVat[(string)$line['accountLabel']] = $line;
			}
		}

		$before = isset($operationsVat[$vatDeductedLabel]) ? $signed($operationsVat[$vatDeductedLabel]['type'], (float)$operationsVat[$vatDeductedLabel]['amount']) : 0.0;
		$after = isset($linesVat[$vatDeductedLabel]) ? $signed($linesVat[$vatDeductedLabel]['type'], (float)$linesVat[$vatDeductedLabel]['amount']) : 0.0;

		if(round($after - $before, 2) === 0.0) {
			return 0.0;
		}

		foreach($operationsVat as $accountLabel => $eOperation) {

			if(isset($linesVat[$accountLabel]) === FALSE) {
				\journal\OperationLib::deleteClosingLine($eOperation);
				continue;
			}

			$line = $linesVat[$accountLabel];

			$eOperation['type'] = $line['type'];
			$eOperation['amount'] = $line['amount'];
			$eOperation['thirdParty'] = $line['eThirdParty'];

			\journal\OperationLib::update($eOperation, ['type', 'amount', 'thirdParty']);

		}

		$eOperationCounterpart = $operations[$counterpartIndex];

		foreach($linesVat as $accountLabel => $line) {

			if(isset($operationsVat[$accountLabel])) {
				continue;
			}

			foreach(ReconciliationLib::getOperations($eFinancialYear, [$line], $line['description'], $eOperationCounterpart['hash'], $eOperationCounterpart['journalCode']) as $eOperation) {
				\journal\OperationLib::create($eOperation);
			}

		}

		return round($after - $before, 2);

	}

	/**
	 * La dette constatée d'un justificatif le justifie : il se rattache au groupe, comme rattaché à la
	 * main, et passe dans les justificatifs traités (G4-3). Réécrire le groupe le détache avec lui.
	 */
	private static function attachProof(\proof\Proof $eProof, string $hash): void {

		$fw = new \FailWatch();

		$eProofOperation = new \proof\Operation();
		$eProofOperation->build(\proof\OperationLib::getPropertiesCreate(), [
			'proof' => $eProof['id'],
			'hash' => $hash,
		]);

		$fw->validate();

		\proof\OperationLib::create($eProofOperation);

	}

	private static function getAccrualToWrite(array $candidate, FinancialYear $eFinancialYear): Accrual {

		$document = match($candidate['source']) {
			self::SOURCE_INVOICING => ['invoicing' => $candidate['id']],
			self::SOURCE_INVOICE => ['invoice' => $candidate['id']],
			self::SOURCE_SALE => ['sale' => $candidate['id']],
			// La ligne du cahier est la pièce de l'écriture (D7), la vente celle que son règlement solde.
			self::SOURCE_CASH => ['sale' => $candidate['eCash']['sale']['id']],
			// Aucune facture ni vente dont un règlement solderait la constatation.
			self::SOURCE_MANUAL, self::SOURCE_PROOF => NULL,
			// La part livrée d'une souscription n'est qu'une part de sa vente : une trace ferait solder la constatation par
			// le règlement entier (`preaccounting\FecLib::isAccruedAtClosing()`) et retirerait la facture de l'import à
			// l'engagement (`preaccounting\InvoiceLib::getAccruedIds()`). Sans trace, l'ouverture l'extourne à chaque
			// exercice (`OpeningLib::getAccrualManualIds()`). Les acomptes repris de même, que solde la finale et non un règlement.
			self::SOURCE_PASS, self::SOURCE_PASS_DEPOSIT => NULL,
			// Une facture définitive solde l'acompte et non la constatation, que l'ouverture extourne par son 408
			// (`OpeningLib::getAccrualManualIds()`).
			self::SOURCE_PURCHASE_DEPOSIT => NULL,
		};

		if($document === NULL) {
			return new Accrual();
		}

		$fw = new \FailWatch();

		$eAccrual = new Accrual();
		$eAccrual->build(AccrualLib::getPropertiesCreate(), $document + [
			'financialYear' => $eFinancialYear['id'],
			'type' => match($candidate['family']) {
				self::FAMILY_SUPPLIER => Accrual::SUPPLIER,
				self::FAMILY_CUSTOMER => Accrual::CUSTOMER,
			},
			'amountExcludingVat' => $candidate['amountExcludingVat'],
			'vat' => $candidate['vat'],
		]);

		$fw->validate();

		return $eAccrual;

	}

	/**
	 * La sélection que l'écran a postée : cochée si sa clé y est, rien de neuf puisque l'utilisateur
	 * vient de tout voir. Une pièce sans compte n'a pas de case active, mais un POST se contourne : sa
	 * clé postée est refusée plutôt que tue.
	 */
	public static function applySelection(array $candidates, array $keys): array {

		foreach($candidates as $index => $candidate) {

			$isChecked = in_array($candidate['key'], $keys, TRUE);

			if($isChecked and $candidate['isAccountMissing']) {
				\Fail::log('Reconciliation::candidateAccountMissing');
			}

			$candidates[$index]['isChecked'] = ($isChecked and $candidate['isAccountMissing'] === FALSE);
			$candidates[$index]['isNew'] = FALSE;

		}

		return $candidates;

	}

	/**
	 * L'état des candidates relu depuis le groupe passé : cochée si sa pièce y est, décochée sinon,
	 * et neuve si sa pièce est née après lui, ce qui la distingue d'une candidate que l'utilisateur a
	 * écartée avant de passer les écritures. Rien de passé, chaque candidate garde l'état de sa
	 * lecture : cochée à l'engagement, selon `isCheckedByDefault()` en trésorerie.
	 *
	 * Une pièce se reconnaît à ce que `ClosingAccrualUi::getEntryDocument()` a écrit sur ses
	 * lignes, les factures d'un même client y étant citées ensemble. Deux candidates de même pièce
	 * ne se distinguent donc pas, et une candidate dont la pièce a changé de date ou de statut depuis
	 * le groupe, sans être née après lui, se relit décochée sans être dite neuve.
	 */
	public static function applyWritten(array $candidates, \Collection $cOperationWritten): array {

		if($cOperationWritten->empty()) {
			return $candidates;
		}

		$documents = self::getWrittenDocuments($cOperationWritten);
		$writtenAt = $cOperationWritten->first()['createdAt'];

		// La créance d'une souscription et ses acomptes repris portent la même pièce : chacune se relit par sa contrepartie
		$documentsByCounterpart = [];

		foreach([\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS] as $class) {
			$documentsByCounterpart[\account\AccountLabelLib::pad($class)] = self::getWrittenDocuments($cOperationWritten->find(fn($eOperation) => $eOperation['accountLabel'] === \account\AccountLabelLib::pad($class)));
		}

		foreach($candidates as $index => $candidate) {

			// Le compte d'un justificatif ou d'un acompte est choisi à l'écran, et il ne vit ensuite que dans le groupe
			if(self::isAccountChosen($candidate)) {

				$eOperation = self::getProofOperationWritten($candidate, $cOperationWritten);

				if($eOperation->notEmpty()) {
					$candidate = self::setAccountChosen($candidate, $eOperation['accountLabel'], \account\AccountLib::deferred(\structure\Structure::getConnected(), $eOperation['financialYear']));
					$candidates[$index] = $candidate;
				}

			}

			// Une pièce sans compte ne se relit jamais cochée, même quand son numéro est celui d'une pièce
			// écrite : sa case inactive ne laisserait aucun moyen de la décocher.
			$documentsCandidate = in_array($candidate['source'], [self::SOURCE_PASS, self::SOURCE_PASS_DEPOSIT], TRUE) ? $documentsByCounterpart[$candidate['counterpartLabel']] : $documents;

			$isChecked = ($candidate['isAccountMissing'] === FALSE and in_array(ClosingAccrualUi::getEntryDocument(['candidates' => [$candidate]]), $documentsCandidate, TRUE));

			$candidates[$index]['isChecked'] = $isChecked;
			$candidates[$index]['isNew'] = ($isChecked === FALSE and self::getCreatedAt($candidate) > $writtenAt);

		}

		return $candidates;

	}

	/**
	 * La ligne qui porte le compte qu'un justificatif ou un acompte d'achat a reçu dans le groupe passé : celle
	 * de sa pièce qui n'est ni sa contrepartie ni sa TVA, l'un et l'autre s'écrivant sur un seul compte.
	 */
	private static function getProofOperationWritten(array $candidate, \Collection $cOperationWritten): \journal\Operation {

		$vatClasses = [\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS, \account\AccountSetting::VAT_BUY_PENDING_CLASS];

		foreach($cOperationWritten as $eOperation) {

			if(
				$eOperation['document'] === $candidate['document'] and
				$eOperation['accountLabel'] !== $candidate['counterpartLabel'] and
				\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], $vatClasses) === FALSE
			) {
				return $eOperation;
			}

		}

		return new \journal\Operation();

	}

	/**
	 * Les lignes du groupe passé qu'aucune candidate ne réclame, rendues en candidates saisies : une
	 * facture non parvenue ajoutée à la main ne vit que dans le groupe, c'est de là qu'elle se relit,
	 * avec son tiers, son compte et ses montants. Une candidate disparue depuis les écritures se
	 * relit de la même façon, ses lignes sont dans le journal et c'est ce qu'il y a de vrai.
	 *
	 * Une écriture se reconnaît à sa contrepartie, 408 ou 401 pour une FNP, 4181 ou 411 pour une FAE,
	 * et à son compte de TVA, à payer ou d'attente ; le reste est la charge ou le produit. Les comptes
	 * lus reviennent sur la ligne de saisie, qui réécrit donc la même écriture. Une écriture qui mouvementait plusieurs
	 * comptes revient sur autant de lignes de saisie sous le même libellé, la TVA partagée au prorata,
	 * le dernier compte prenant le reste : elles redonnent la même écriture, groupées par ce libellé.
	 */
	public static function getCandidatesFromWritten(array $candidates, \Collection $cOperationWritten, \Collection $cAccount): array {

		$claimed = array_map(fn($candidate) => ClosingAccrualUi::getEntryDocument(['candidates' => [$candidate]]), $candidates);

		$counterpartClasses = [
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS,
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS,
			\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS,
			\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS,
		];

		// Des acomptes repris en produit dont la candidate a disparu ne reviennent pas en saisie : le 4191 n'est la
		// contrepartie d'aucune ligne saisie (`getManualFromOperations()`), et c'est la finale qui les reprendra. Leurs
		// lignes suivent leur ligne au 4191 sous la même pièce, jusqu'à la contrepartie de l'écriture suivante, lues par
		// id comme `getEntryLines()` les écrit. La créance et la reprise d'une même souscription portent la même pièce :
		// quand l'une des deux a disparu, l'autre réclame ses lignes, comme dans un groupe à plusieurs pièces
		$documentDeposit = NULL;

		$groups = [];

		foreach($cOperationWritten as $eOperation) {

			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS)) {
				$documentDeposit = $eOperation['document'];
				continue;
			}

			if(
				$eOperation['document'] !== $documentDeposit or
				\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], $counterpartClasses)
			) {
				$documentDeposit = NULL;
			}

			if($documentDeposit !== NULL) {
				continue;
			}

			if(array_intersect(explode(', ', $eOperation['document']), $claimed) !== []) {
				continue;
			}

			$groups[$eOperation['document']][] = $eOperation;

		}

		$manualCandidates = [];

		foreach($groups as $document => $operations) {

			foreach(self::getManualFromOperations((string)$document, $operations, $cAccount) as $candidate) {
				$manualCandidates[] = $candidate;
			}

		}

		foreach($manualCandidates as $index => $candidate) {
			$manualCandidates[$index]['id'] = $index;
			$manualCandidates[$index]['key'] = self::getKey($manualCandidates[$index]);
		}

		return $manualCandidates;

	}

	private static function getManualFromOperations(string $document, array $operations, \Collection $cAccount): array {

		$supplierClasses = [\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS];
		$isSupplier = array_filter($operations, fn($eOperation) => \account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], $supplierClasses)) !== [];

		// Le sens qui vaut positif : une charge se lit au débit, un produit au crédit.
		[$family, $counterpartClasses, $vatClasses, $signDebit] = $isSupplier
			? [self::FAMILY_SUPPLIER, $supplierClasses, [\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS, \account\AccountSetting::VAT_BUY_PENDING_CLASS, \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS], 1]
			: [self::FAMILY_CUSTOMER, [\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS], [\account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS, \account\AccountSetting::VAT_SELL_PENDING_CLASS], -1];

		$eThirdParty = new \thirdParty\ThirdParty();
		$counterpartLabel = NULL;
		$vatLabel = NULL;
		$vat = 0.0;
		$accounts = [];

		foreach($operations as $eOperation) {

			$amount = round($eOperation['amount'] * match($eOperation['type']) {
				\journal\Operation::DEBIT => $signDebit,
				\journal\Operation::CREDIT => -$signDebit,
			}, 2);

			if(\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], $counterpartClasses)) {
				$eThirdParty = $eOperation['thirdParty'];
				$counterpartLabel = $eOperation['accountLabel'];
				continue;
			}

			if(\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], $vatClasses)) {
				$vatLabel ??= $eOperation['accountLabel'];
				$vat = round($vat + $amount, 2);
				continue;
			}

			$accounts[$eOperation['accountLabel']] = round(($accounts[$eOperation['accountLabel']] ?? 0.0) + $amount, 2);

		}

		$totalExcludingVat = round(array_sum($accounts), 2);
		$lastAccountNumber = array_key_last($accounts);
		$fittedVat = 0.0;
		$manualCandidates = [];

		foreach($accounts as $accountNumber => $amountExcludingVat) {

			if($accountNumber === $lastAccountNumber) {
				$vatShare = round($vat - $fittedVat, 2);
			} else {
				$vatShare = ($totalExcludingVat === 0.0) ? 0.0 : round($vat * $amountExcludingVat / $totalExcludingVat, 2);
				$fittedVat = round($fittedVat + $vatShare, 2);
			}

			$manualCandidates[] = self::getManualCandidate(0, $family, $eThirdParty, $document, (string)$accountNumber, $cAccount, $amountExcludingVat, $vatShare, $counterpartLabel, $vatLabel);

		}

		return $manualCandidates;

	}

	/**
	 * Les lignes de saisie postées, construites une à une par `journal\Operation` : un tiers qui
	 * existe, un libellé, un compte du plan de l'exercice, un montant positif. Les refus de
	 * `journal\Operation` se lisent dans `journal/ui/Alert.u.php`, ceux de la saisie dans
	 * `financialYear/ui/Alert.u.php`, et tous s'accrochent à la cellule de la ligne, qui porte le wrapper.
	 * Une structure non assujettie n'a pas de TVA à saisir, la sienne vaut zéro quoi que le
	 * formulaire porte. Une ligne refusée ne rend rien, l'appelant valide son FailWatch avant de
	 * lire.
	 *
	 * Les index sont ceux des cases `manual[]` cochées : une ligne décochée n'est pas postée, c'est
	 * ainsi qu'elle se retire du groupe.
	 *
	 * Une ligne ne se saisit pas sous le numéro d'une pièce proposée : la facture est alors reçue ou
	 * établie, elle se coche, et la saisir la constaterait deux fois. Le libellé est aussi ce qui
	 * sépare, à l'ouverture, une saisie des pièces du groupe (`OpeningLib::getAccrualManualIds()`).
	 */
	public static function getManualCandidates(FinancialYear $eFinancialYear, \Collection $cAccount, bool $hasVat, array $candidates, array $input): array {

		$documentsProposed = array_column($candidates, 'document');
		$manualCandidates = [];

		foreach(array_keys($input['manual'] ?? []) as $index) {

			$fw = new \FailWatch();

			$eOperation = new \journal\Operation(['financialYear' => $eFinancialYear]);

			$properties = ['thirdParty', 'document'];

			// Un compte vide n'est pas un compte absent du plan : il se refuse avant `build()`, qui le dirait
			// inexistant.
			if(($input['accountNumber'][$index] ?? '') === '') {
				\Fail::log('Reconciliation::manualAccount', wrapper: 'accountNumber['.$index.']');
			} else {
				$properties[] = 'accountNumber';
			}

			// Le refus de `journal\Operation` renvoie au sens débit / crédit d'une écriture, que cette ligne ne
			// porte pas : le sens d'une dette ou d'une créance se lit dans sa famille, son montant HT ne se
			// saisit que positif.
			if(var_filter($input['amount'][$index] ?? NULL, 'float', 0.0) < 0.0) {
				\Fail::log('Reconciliation::manualAmountNegative', wrapper: 'amount['.$index.']');
			} else {
				$properties[] = 'amount';
			}

			$eOperation->buildIndex($properties, $input, $index);

			$family = var_filter($input['family'][$index] ?? NULL, [self::FAMILY_SUPPLIER, self::FAMILY_CUSTOMER]);

			if($family === NULL) {
				\Fail::log('Reconciliation::manualFamily');
			}

			if($fw->ok() === FALSE) {
				continue;
			}

			if(in_array($eOperation['document'], $documentsProposed, TRUE)) {
				\Fail::log('Reconciliation::manualDocumentProposed', wrapper: 'document['.$index.']');
				continue;
			}

			// Le tiers est nullable au schéma, une ligne sans tiers posté le laisse NULL ; construit, il ne
			// porte que son id, et la ligne a besoin de son nom et de savoir qu'il existe.
			$eThirdPartyBuilt = $eOperation['thirdParty'] ?? new \thirdParty\ThirdParty();
			$eThirdParty = $eThirdPartyBuilt->empty() ? new \thirdParty\ThirdParty() : \thirdParty\ThirdPartyLib::getById($eThirdPartyBuilt['id'], ['id', 'name']);

			if($eThirdParty->empty()) {
				\Fail::log('Operation::thirdParty.check', wrapper: 'thirdParty['.$index.']');
				continue;
			}

			$manualCandidates[] = self::getManualCandidate(
				count($manualCandidates),
				$family,
				$eThirdParty,
				$eOperation['document'],
				\account\AccountLabelLib::pad($eOperation['accountNumber']),
				$cAccount,
				round($eOperation['amount'], 2),
				$hasVat ? round(var_filter($input['vat'][$index] ?? NULL, 'float', 0.0), 2) : 0.0
			);

		}

		return $manualCandidates;

	}

	/**
	 * Les lignes saisies cochées que l'aperçu reçoit encore incomplètes, sous `partial[]` (G4-4) : leur
	 * montant compte au total de leur groupe et au total coché, pour que la somme suive la frappe, mais
	 * elles n'entrent jamais dans l'écriture, et l'enregistrement les refuse par `getManualCandidates()`.
	 * Un montant refusé par `build()` compte pour zéro sans rien dire : l'aperçu ne s'interrompt pas à
	 * chaque frappe, le refus s'accroche au champ à l'enregistrement. La ligne reste sélectionnée, ce qui
	 * retire « vérifier sans rien constater » : une ligne cochée compte par la sélection, pas par la
	 * validité de son montant.
	 */
	public static function getManualPartials(bool $hasVat, array $input): array {

		$manualPartials = [];

		foreach(var_filter($input['partial'] ?? NULL, 'array', []) as $index) {

			$fw = new \FailWatch();

			$eOperation = new \journal\Operation();
			$eOperation->buildIndex(['amount'], $input, $index);

			$family = var_filter($input['family'][$index] ?? NULL, [self::FAMILY_SUPPLIER, self::FAMILY_CUSTOMER]);

			if($family === NULL) {
				continue;
			}

			$isAmountValid = $fw->ok();

			$amountExcludingVat = $isAmountValid ? round($eOperation['amount'], 2) : 0.0;
			$vat = ($hasVat and $isAmountValid) ? round(var_filter($input['vat'][$index] ?? NULL, 'float', 0.0), 2) : 0.0;

			$manualPartials[] = [
				'family' => $family,
				'source' => self::SOURCE_MANUAL,
				'amountExcludingVat' => $amountExcludingVat,
				'vat' => $vat,
				'amountIncludingVat' => round($amountExcludingVat + $vat, 2),
			];

		}

		return $manualPartials;

	}

	/**
	 * Une candidate saisie, ou relue du groupe : ni pièce d'origine ni date, seulement ce que la ligne
	 * de saisie porte, et son compte du plan pour que l'écran le remontre. Relue, elle garde les
	 * comptes de tiers et de TVA du groupe ; saisie, elle prend ceux de la saisie à la main.
	 */
	private static function getManualCandidate(int $index, string $family, \thirdParty\ThirdParty $eThirdParty, string $document, string $accountNumber, \Collection $cAccount, float $amountExcludingVat, float $vat, ?string $counterpartLabel = NULL, ?string $vatLabel = NULL): array {

		$candidate = [
			'family' => $family,
			'accounts' => [$accountNumber => ['amountExcludingVat' => $amountExcludingVat, 'vat' => $vat]],
		];

		$labels = self::getDefaultLabels($candidate);

		$candidate = [
			'family' => $family,
			'source' => self::SOURCE_MANUAL,
			'id' => $index,
			'eInvoicing' => new \invoicing\Invoicing(),
			'eInvoice' => new \selling\Invoice(),
			'eSale' => new \selling\Sale(),
			'eCash' => new \cash\Cash(),
			'eProof' => new \proof\Proof(),
			'isThirdPartyMissing' => FALSE,
			'proofSettlement' => NULL,
			'eThirdParty' => $eThirdParty,
			'eAccount' => \account\AccountLib::findByAccountNumber($cAccount, $accountNumber),
			'name' => $eThirdParty->empty() ? '' : $eThirdParty['name'],
			'document' => $document,
			'documentDate' => NULL,
			'deliveredAt' => NULL,
			'periodStartDate' => NULL,
			'periodEndDate' => NULL,
			'daysInYear' => NULL,
			'daysTotal' => NULL,
			'amountExcludingVat' => $amountExcludingVat,
			'vat' => $vat,
			'amountIncludingVat' => round($amountExcludingVat + $vat, 2),
			'accounts' => [$accountNumber => ['amountExcludingVat' => $amountExcludingVat, 'vat' => $vat]],
			'counterpartLabel' => $counterpartLabel ?? $labels['counterpartLabel'],
			'vatLabels' => [$accountNumber => $vatLabel ?? $labels['vatLabels'][$accountNumber]],
			'isAccountMissing' => FALSE,
			'isChecked' => TRUE,
			'isNew' => FALSE,
			'settlement' => NULL,
			'ePaymentDeciding' => new \payment\Payment(),
			'paymentDate' => NULL,
			'paymentsOther' => 0,
			'vatDeducted' => [],
			'isPrevious' => FALSE,
			'isPreviousAccrued' => FALSE,
			'previousClosingDate' => NULL,
		];

		$candidate['key'] = self::getKey($candidate);

		return $candidate;

	}

	/** Les pièces que portent les lignes du groupe, une par facture quand une ligne en cite plusieurs. */
	private static function getWrittenDocuments(\Collection $cOperationWritten): array {

		$documents = [];

		foreach($cOperationWritten as $eOperation) {
			array_push($documents, ...explode(', ', $eOperation['document']));
		}

		return array_values(array_unique($documents));

	}

	/** La naissance de la pièce, ce qui dit si elle est apparue après le groupe passé. */
	private static function getCreatedAt(array $candidate): string {

		return match($candidate['source']) {
			self::SOURCE_INVOICING, self::SOURCE_PURCHASE_DEPOSIT => $candidate['eInvoicing']['createdAt'],
			// Une vente sans facture, en trésorerie, est sa propre pièce.
			self::SOURCE_SALE, self::SOURCE_PASS, self::SOURCE_PASS_DEPOSIT => $candidate['eSale']['invoice']->empty() ? $candidate['eSale']['createdAt'] : $candidate['eSale']['invoice']['createdAt'],
			self::SOURCE_INVOICE => $candidate['eInvoice']['createdAt'],
			self::SOURCE_CASH => $candidate['eCash']['createdAt'],
			self::SOURCE_PROOF => $candidate['eProof']['createdAt'],
		};

	}

	/** Le total d'un côté d'une écriture équilibrée : ce qu'elle constate. */
	private static function sumDebit(array $lines): float {

		$sum = 0.0;

		foreach($lines as $line) {
			if($line['type'] === \journal\Operation::DEBIT) {
				$sum = round($sum + $line['amount'], 2);
			}
		}

		return $sum;

	}

	/** Le tiers que porte la pièce : le vendeur d'une facture électronique, le tiers du client d'une vente, celui que la saisie a choisi ou que le justificatif a reconnu. Une ligne du cahier n'en porte pas. */
	private static function getThirdParty(array $candidate): \thirdParty\ThirdParty {

		if($candidate['source'] === self::SOURCE_MANUAL) {
			return $candidate['eThirdParty'];
		}

		if($candidate['source'] === self::SOURCE_PROOF) {
			return $candidate['eProof']['thirdParty'];
		}

		if($candidate['eInvoicing']->notEmpty()) {
			return $candidate['eInvoicing']['seller'];
		}

		if($candidate['eSale']->notEmpty()) {
			return $candidate['eSale']['customer']['thirdParty'];
		}

		return new \thirdParty\ThirdParty();

	}

	/**
	 * Une constatation qui attend sa pièce, au 408 ou au 4181 : une facture non parvenue ou à établir,
	 * et non une dette ou une créance sur une pièce que la comptabilité porte déjà. C'est la contrepartie
	 * qui le dit, comme à l'ouverture (`OpeningLib::getAccrualManualIds()`).
	 */
	private static function isAwaitingDocument(string $counterpartLabel): bool {

		return \account\AccountLabelLib::isFromClasses($counterpartLabel, [\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS]);

	}

	private static function getOppositeType(string $type): string {

		return match($type) {
			\journal\Operation::DEBIT => \journal\Operation::CREDIT,
			\journal\Operation::CREDIT => \journal\Operation::DEBIT,
		};

	}

	/** Ce que la répartition lit sur une vente, et ce que la ligne montre : la sélection de l'import à l'engagement, sans ses règlements. Les produits constatés d'avance (`ClosingDeferralLib`) lisent la même. */
	public static function getSaleSelection(): array {

		return [
			'id', 'customer' => ['name', 'type', 'thirdParty'], 'deliveredAt', 'document', 'structure', 'profile', 'taxes',
			'hasVat', 'priceExcludingVat', 'priceIncludingVat', 'vat', 'vatByRate', 'paymentAmount',
			'shipping', 'shippingVatRate', 'accountingHash', 'createdAt',
			'invoice' => ['number', 'date', 'accountingHash', 'createdAt'],
			'cItem' => \preaccounting\ResumeLib::selectSaleItems(),
		];

	}

	/**
	 * Les jours de la période qui tombent dans l'exercice, et ceux de la période entière, bornes
	 * comprises. Sans fin de période, rien à compter : tout est de l'exercice.
	 */
	private static function getDays(FinancialYear $eFinancialYear, string $periodStartDate, ?string $periodEndDate): array {

		if($periodEndDate === NULL) {
			return [NULL, NULL];
		}

		$daysTotal = (int)round((strtotime($periodEndDate) - strtotime($periodStartDate)) / 86400) + 1;

		$startInYear = max($eFinancialYear['startDate'], $periodStartDate);
		$endInYear = min($eFinancialYear['endDate'], $periodEndDate);

		$daysInYear = (int)round((strtotime($endInYear) - strtotime($startInYear)) / 86400) + 1;

		return [$daysInYear, $daysTotal];

	}

	/** Les comptes d'une répartition, tous taux confondus : à l'engagement sans règlement, elle ne porte qu'une part, entière. */
	private static function getAccountsFromRatio(\preaccounting\RatioTransactionLib $ratio): array {

		$accounts = [];

		foreach($ratio->getByVat() as $byVat) {

			foreach($byVat['splitByPayments'] as $byPayment) {

				foreach($byPayment['splitByAccounts'] as $byAccount) {

					// Le numéro complet, comme l'import l'écrit (`FecLib`) ; une ligne sans compte reste sans compte.
					$accountNumber = ((string)$byAccount['account'] === '') ? '' : \account\AccountLabelLib::pad((string)$byAccount['account']);

					$accounts[$accountNumber] ??= ['amountExcludingVat' => 0.0, 'vat' => 0.0];
					$accounts[$accountNumber]['amountExcludingVat'] = round($accounts[$accountNumber]['amountExcludingVat'] + $byAccount['amountExcludingVat'], 2);
					$accounts[$accountNumber]['vat'] = round($accounts[$accountNumber]['vat'] + $byAccount['vat'], 2);

				}

			}

		}

		return $accounts;

	}

	private static function sumAccounts(array $accounts, string $property): float {

		return round(array_sum(array_column($accounts, $property)), 2);

	}

	/**
	 * Les comptes ramenés à un montant, au prorata de ce qu'ils portaient, le dernier prenant le reste
	 * pour que la somme tombe juste : la règle de `FecCashLib` quand la ligne du cahier ne dit pas le
	 * total de la vente, et celle du prorata d'une période à cheval.
	 */
	private static function fitAccounts(array $accounts, float $amountExcludingVat, float $vat): array {

		$totalExcludingVat = self::sumAccounts($accounts, 'amountExcludingVat');
		$totalVat = self::sumAccounts($accounts, 'vat');

		if($accounts === [] or $totalExcludingVat === 0.0) {
			return $accounts;
		}

		$lastAccountNumber = array_key_last($accounts);
		$fittedExcludingVat = 0.0;
		$fittedVat = 0.0;

		foreach($accounts as $accountNumber => $byAccount) {

			if($accountNumber === $lastAccountNumber) {

				$accounts[$accountNumber] = [
					'amountExcludingVat' => round($amountExcludingVat - $fittedExcludingVat, 2),
					'vat' => round($vat - $fittedVat, 2),
				];

			} else {

				$accounts[$accountNumber] = [
					'amountExcludingVat' => round($byAccount['amountExcludingVat'] * $amountExcludingVat / $totalExcludingVat, 2),
					'vat' => ($totalVat === 0.0) ? 0.0 : round($byAccount['vat'] * $vat / $totalVat, 2),
				];

				$fittedExcludingVat = round($fittedExcludingVat + $accounts[$accountNumber]['amountExcludingVat'], 2);
				$fittedVat = round($fittedVat + $accounts[$accountNumber]['vat'], 2);

			}

		}

		return $accounts;

	}

	/** Un avoir, ou un remboursement au cahier, vaut en négatif sur chacun de ses montants. */
	private static function sign(array $candidate, int $sign): array {

		if($sign === 1) {
			return $candidate;
		}

		foreach(['amountExcludingVat', 'vat', 'amountIncludingVat'] as $property) {
			$candidate[$property] = round(-$candidate[$property], 2);
		}

		foreach($candidate['accounts'] as $accountNumber => $byAccount) {
			$candidate['accounts'][$accountNumber] = [
				'amountExcludingVat' => round(-$byAccount['amountExcludingVat'], 2),
				'vat' => round(-$byAccount['vat'], 2),
			];
		}

		return $candidate;

	}

}
?>
