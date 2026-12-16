<?php
namespace financialYear;

/**
 * Les charges et les produits constatés d'avance que la clôture sait proposer (bout 41 de l'étude
 * de l'engagement, piste B de D22), le choix de l'utilisateur, le groupe qu'elle en passe et la
 * mémoire qu'elle en garde (bout 42). Le pendant des factures non parvenues et à établir de
 * `ClosingAccrualLib`, dans l'autre sens du temps : une pièce entrée dans l'exercice dont une
 * part appartient au suivant.
 *
 * - Les factures électroniques reçues dans l'exercice dont la période de service finit après lui :
 *   la part des jours d'après la clôture est une charge de l'exercice suivant. Un avoir vaut en
 *   négatif.
 * - Les ventes facturées dans l'exercice et livrées après : la facture a fait entrer le produit, la
 *   livraison dit qu'il n'est pas encore acquis. Le miroir des factures à établir.
 * - Les souscriptions d'abonnement entrées en comptabilité : la vente de souscription porte toutes les
 *   livraisons, et la part de celles qui restent à faire au dernier jour n'est pas acquise
 *   (`getPasses()`). Elle n'a pas de période : son report est daté du lendemain de la clôture, que la
 *   relecture des reports qui débordent saute, et la clôture suivante le propose de nouveau par sa
 *   pièce, pour les parts des livraisons qui restent alors.
 * - Les ventes d'abonnement facturées et livrées dans l'exercice dont la période finit après lui :
 *   la part des jours d'après la clôture est un produit de l'exercice suivant. Le package des
 *   abonnements dit la période de chaque vente, par l'événement `getSalePeriods`.
 * - Les reports de l'exercice précédent qui débordent encore : ce que la clôture précédente a
 *   reporté (`journal\Deferral`, une ligne par compte reporté) est revenu en charge à l'ouverture
 *   par l'extourne (D5), et la part qui dépasse aussi cet exercice se reporte de nouveau, au prorata
 *   des jours qui restent.
 * - Ce que l'utilisateur saisit à la main : une écriture de charge ou de produit de l'exercice, la
 *   période qu'elle couvre, la part à reporter.
 *
 * La mémoire du report est une ligne de `journal\Deferral` par compte reporté, sur l'écriture qui
 * porte la charge ou le produit : la ligne de charge ou de produit du groupe passé pour une pièce,
 * l'écriture d'origine choisie pour une ligne saisie, seule façon de la relire complète. Les lignes
 * de l'exercice partent avec le groupe et se recréent à chaque enregistrement.
 *
 * Les montants sont hors taxes : la TVA a suivi la facture, seule la charge ou le produit s'étale.
 * Les comptes viennent de la même répartition que celle des générateurs de l'import
 * (`RatioTransactionLib`, à l'engagement, sans règlement), et une structure non assujettie voit sa
 * charge pour son TTC, par ce même chemin. Seuls les comptes de charges vont au 486 et seuls ceux de
 * produits au 487 (`getAccountsOfFamily()`) : une pièce qui n'en porte aucun n'a rien à reporter.
 *
 * Une facture reçue avant l'exercice n'est pas proposée, même si sa période le traverse : sa part
 * de cet exercice n'y est entrée que si la clôture précédente l'a reportée, et c'est alors le report
 * qui la porte. Aucun filtre sur l'empreinte comptable : une pièce datée de l'exercice en est. Une
 * souscription d'abonnement fait exception, sa pièce restant ouverte tant que des livraisons restent :
 * elle se propose si son produit est entré dans l'exercice, ou si la clôture précédente l'a reportée.
 *
 * Derrière `FinancialYear::isAccrualEnabled()` (D23), sauf la souscription d'abonnement d'une comptabilité tenue en
 * trésorerie : ce que ses règlements importés ont fait entrer en produit au-delà des livraisons faites se reporte au
 * 487, au plus la part des livraisons qui restent à faire (PCG 1214-48, CGI art. 38, 2 bis ; avis D2 du 30/11/2026 et
 * du 01/12/2026).
 * Rien d'autre ne s'y étale, ni charge ni ligne saisie. Pour les charges, c'est une lecture de l'article 74, a, du
 * CGI, et non la phrase d'un texte : la trésorerie ne constate à la clôture que les créances et les dettes, et
 * l'exploitant peut ne pas y constater les frais généraux payés à échéances régulières d'au plus un an, ce que sont la
 * plupart des abonnements ; aucun texte lu le 2026-12-06 n'y range une charge constatée d'avance. Le livre des recettes n'a rien à
 * reporter.
 *
 * Le module `invoicing` et les reports vivent dans la base de la structure, les ventes et les
 * factures dans la base commune : deux requêtes, jamais une jointure.
 */
class ClosingDeferralLib {

	use \Notifiable;

	/** Une charge de l'exercice dont une part appartient au suivant : compte 486. */
	const FAMILY_CHARGE = 'cca';
	/** Un produit de l'exercice dont une part appartient au suivant : compte 487. */
	const FAMILY_PRODUCT = 'pca';

	const SOURCE_INVOICING = 'invoicing';
	const SOURCE_SALE = 'sale';
	/** Une vente d'abonnement livrée dans l'exercice, dont la période d'accès finit après lui. */
	const SOURCE_SUBSCRIPTION = 'subscription';
	/** Un report de la clôture précédente qui déborde encore. */
	const SOURCE_DEFERRAL = 'deferral';
	/** Saisie à la main dans le point, ou relue du groupe passé : une écriture de l'exercice et sa fin de période. */
	const SOURCE_MANUAL = 'manual';
	/** La part d'une souscription d'abonnement dont les livraisons restent à faire après la clôture. */
	const SOURCE_PASS = 'pass';

	/**
	 * Les candidates de l'exercice, dans l'ordre des familles puis des dates.
	 *
	 * Chaque ligne porte les mêmes clés quelle que soit sa famille : `family`, `source`, `id`, `key`
	 * (ce que la case de l'écran poste), `name` (le tiers), `document`, `documentDate`, `deliveredAt`,
	 * `periodStartDate`, `periodEndDate`, `daysDeferred` (les jours de la période après la clôture),
	 * `daysTotal`, `periods` (les périodes d'une facture reçue, `getSupplierInvoices()`), `amountTotal` (le hors
	 * taxes de la pièce), `amountExcludingVat` (la part
	 * reportée), `accounts` (`[numéro => part reportée]`), la pièce d'où elle vient sous `eInvoicing`,
	 * `eSale` ou `eDeferral`, les deux autres vides, l'écriture d'origine sous `eOperation` pour une
	 * ligne saisie, et son état, `isChecked` et `isNew` : à la lecture tout est coché, rien n'est
	 * neuf. Ce qui n'a pas de sens pour une famille vaut NULL. Une souscription porte en plus
	 * `deliveriesRemaining` et `deliveriesTotal`, que l'écran cite.
	 */
	public static function getCandidates(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount): array {

		return self::getCandidatesWithExcluded($eStructure, $eFinancialYear, $cAccount)['candidates'];

	}

	/**
	 * Les candidates (getCandidates()), et sous `excluded` les souscriptions d'abonnement que l'écran montre sans les
	 * proposer : celles dont le plafond de la trésorerie ramène le report à zéro (`getPasses()`). Chacune porte les clés
	 * d'une candidate, sans `key`, `isChecked` ni `isNew`, une part reportée nulle, aucun compte, et sous
	 * `amountNotDeferred` le montant écarté. Ni l'écriture, ni les totaux, ni la sélection ne les lisent.
	 *
	 * @param ?array $passSales Les souscriptions de l'exercice, quand l'appelant les a déjà lues (`ClosingAccrualLib::getPassSales()`)
	 * @return array{candidates: list<array>, excluded: list<array>}
	 */
	public static function getCandidatesWithExcluded(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount, ?array $passSales = NULL): array {

		if($eFinancialYear->isAccrualEnabled()) {
			['candidates' => $passes, 'excluded' => $excluded] = self::getPasses($eStructure, $eFinancialYear, $cAccount, $passSales);
			$candidates = array_merge(
				self::getSupplierInvoices($eFinancialYear, $cAccount),
				self::getInvoicedSales($eStructure, $eFinancialYear, $cAccount),
				self::getSubscriptionSales($eStructure, $eFinancialYear, $cAccount),
				$passes,
				self::getRemainders($eFinancialYear),
			);
		} else if(self::acceptCashPasses($eFinancialYear)) {
			['candidates' => $candidates, 'excluded' => $excluded] = self::getPasses($eStructure, $eFinancialYear, $cAccount, $passSales);
		} else {
			return ['candidates' => [], 'excluded' => []];
		}

		// Chaque source arrive dans son ordre, et les ventes de plusieurs sources se suivent dans la
		// même famille : le tableau se lit par date de pièce puis par numéro, FA5 avant FA11. Un report
		// de la clôture précédente porte la date de sa pièce, d'un exercice passé, et se lit en tête,
		// comme une pièce sans date, que NULL range avant toute date.
		usort($candidates, fn(array $candidateA, array $candidateB) => (
			[$candidateA['family'] === self::FAMILY_PRODUCT, $candidateA['documentDate']] <=> [$candidateB['family'] === self::FAMILY_PRODUCT, $candidateB['documentDate']]
				?: strnatcmp($candidateA['document'] ?? '', $candidateB['document'] ?? '')
				?: $candidateA['id'] <=> $candidateB['id']
		));

		foreach($candidates as $index => $candidate) {
			$candidates[$index] += [
				'key' => self::getKey($candidate),
				'isChecked' => TRUE,
				'isNew' => FALSE,
			];
		}

		return ['candidates' => $candidates, 'excluded' => $excluded];

	}

	public static function getKey(array $candidate): string {

		return $candidate['family'].'-'.$candidate['source'].'-'.$candidate['id'];

	}

	/**
	 * L'exercice est tenu en trésorerie en comptabilité complète : seules s'y reportent les souscriptions entrées en
	 * produit (`getPasses()`). Un exercice à l'engagement que la porte ferme garde ce qu'il avait, rien de proposé.
	 */
	public static function acceptCashPasses(FinancialYear $eFinancialYear): bool {

		return ($eFinancialYear->isCashAccounting() and $eFinancialYear->isCashReceipts() === FALSE);

	}

	/**
	 * Les factures électroniques reçues dans l'exercice dont une période finit après : la sienne (BG-14), ou celle d'une
	 * de ses lignes (BG-26).
	 *
	 * Le filtre est celui des factures non parvenues, la date remise à l'endroit : datée de l'exercice,
	 * la facture y est entrée. Une facture sans aucune période ne dit rien de l'exercice qu'elle charge, elle
	 * n'est pas proposée.
	 *
	 * Chaque ligne se reporte au prorata de sa propre période, et une ligne sans période prend celle de la facture ;
	 * sans l'une ni l'autre, elle ne se reporte pas, aucune pièce ne disant ce qui reste à venir. C'est une déduction
	 * des textes, dont aucun ne parle de ligne ni d'en-tête de facture : ils mesurent la prestation, celle qui
	 * interviendra ultérieurement pour le 486 (PCG 1214-48), celle qui reste à réaliser (PCG 323-9), prise au fur et
	 * à mesure de son exécution (CGI art. 38, 2 bis, a ; BOI-BIC-BASE-20-10 § 140, qui y range les abonnements). Une
	 * ligne qui porte sa période décrit sa prestation plus exactement que la facture entière, et une facture sans
	 * période propre dont une ligne en porte une se propose aussi.
	 *
	 * La facture reste une seule candidate, de même clé et de même pièce. Sous `periods`, chaque période reportée
	 * porte ses bornes, ses jours, sa part et ses comptes ramenés à cette part (`getPeriodsDeferred()`), et
	 * `periodStartDate` et `periodEndDate` en sont l'enveloppe. Les jours ne se disent que pour une facture d'une
	 * seule période : ailleurs, aucun compte de jours ne s'applique à son hors taxes entier.
	 */
	private static function getSupplierInvoices(FinancialYear $eFinancialYear, \Collection $cAccount): array {

		$cInvoicing = \invoicing\InvoicingLib::whereAccountable(\invoicing\Invoicing::model())
			->select(\invoicing\Invoicing::getSelection())
			->whereStatus(\invoicing\Invoicing::SYNCHRONIZED)
			->where(\invoicing\InvoicingLib::getDirectionCondition(\invoicing\Invoicing::IN))
			->wherePdpStatus('!=', NULL)
			->wherePdpStatus('!=', \invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY)
			->whereDate('>=', $eFinancialYear['startDate'])
			->whereDate('<=', $eFinancialYear['endDate'])
			// Les lignes vivent dans la même base que la facture
			->where(new \Sql('(m1.periodEndDate > '.\invoicing\Invoicing::model()->format($eFinancialYear['endDate']).' OR '.\invoicing\Line::model()->whereInvoicing(new \Sql('m1.id'))->wherePeriodEndDate('>', $eFinancialYear['endDate'])->existsSql().')'))
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		if($cInvoicing->empty()) {
			return [];
		}

		\preaccounting\InvoicingLib::attachItemsToLines($cInvoicing);

		$candidates = [];

		foreach($cInvoicing as $eInvoicing) {

			// Le découpage par période ne change rien à ce que reçoit chaque compte (`RatioTransactionLib::splitByPeriods()`)
			$ratio = new \preaccounting\RatioTransactionLib($eInvoicing, $cAccount, cPayment: new \Collection(), isAccrual: TRUE, splitPeriods: TRUE);

			$accounts = self::getAccountsOfFamily(self::getAccountsFromRatio($ratio), self::FAMILY_CHARGE);
			$periods = self::getPeriodsFromRatio($ratio, $accounts);
			$periodsDeferred = self::getPeriodsDeferred($eFinancialYear, $periods);

			// Rien à reporter : aucun compte de charges, aucune période, ou des périodes finies à la clôture
			if($periodsDeferred === []) {
				continue;
			}

			$isSinglePeriod = (count($periods) === 1);

			$amountTotal = self::sum($accounts);
			$amountExcludingVat = round(array_sum(array_column($periodsDeferred, 'amountExcludingVat')), 2);

			$candidates[] = self::sign([
				'family' => self::FAMILY_CHARGE,
				'source' => self::SOURCE_INVOICING,
				'id' => $eInvoicing['id'],
				'eInvoicing' => $eInvoicing,
				'eSale' => new \selling\Sale(),
				'eDeferral' => new \journal\Deferral(),
				'eOperation' => new \journal\Operation(),
				'name' => $eInvoicing['seller']['name'],
				'document' => $eInvoicing['number'],
				'documentDate' => $eInvoicing['date'],
				'deliveredAt' => NULL,
				'periodStartDate' => min(array_column($periodsDeferred, 'periodStartDate')),
				'periodEndDate' => max(array_column($periodsDeferred, 'periodEndDate')),
				'daysDeferred' => $isSinglePeriod ? $periodsDeferred[0]['daysDeferred'] : NULL,
				'daysTotal' => $isSinglePeriod ? $periodsDeferred[0]['daysTotal'] : NULL,
				'periods' => $periodsDeferred,
				'amountTotal' => $amountTotal,
				'amountExcludingVat' => $amountExcludingVat,
				'accounts' => self::getAccountsFromPeriods($periodsDeferred),
			], $eInvoicing->isReversedEntry() ? -1 : 1);

		}

		return $candidates;

	}

	/**
	 * Les ventes facturées dans l'exercice et livrées après.
	 *
	 * Le filtre est celui des factures à établir, les deux dates échangées : la facture dans
	 * l'exercice, la livraison après. Le produit est entré entier par la facture, il se reporte entier.
	 * Le client écarté de la comptabilité s'exclut par anti-jointure, dans la base commune où vivent
	 * les trois tables.
	 */
	private static function getInvoicedSales(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount): array {

		$cSale = \selling\Sale::model()
			->select(ClosingAccrualLib::getSaleSelection())
			->join(\selling\Customer::model(), 'm1.customer = m2.id AND m2.accountingIgnoredAt IS NOT NULL', 'LEFT')
			->join(\selling\Invoice::model(), 'm1.invoice = m3.id')
			->where('m2.id IS NULL')
			->where('m1.structure = '.$eStructure['id'])
			->where('m1.preparationStatus NOT IN ('.\selling\Sale::model()->format(\selling\Sale::DRAFT).', '.\selling\Sale::model()->format(\selling\Sale::CANCELED).')')
			->where('m1.profile = '.\selling\Sale::model()->format(\selling\Sale::SALE))
			// Une souscription est reportée pour les parts de ses livraisons qui restent, par `getPasses()`
			->where('m1.pass IS NULL')
			->where('m1.accountingIgnoredAt IS NULL')
			->where('m1.priceExcludingVat != 0.0')
			->where('m1.deliveredAt > '.\selling\Sale::model()->format($eFinancialYear['endDate']))
			->where('m3.date BETWEEN '.\selling\Sale::model()->format($eFinancialYear['startDate']).' AND '.\selling\Sale::model()->format($eFinancialYear['endDate']))
			->where('m3.status NOT IN ('.\selling\Sale::model()->format(\selling\Invoice::DRAFT).', '.\selling\Sale::model()->format(\selling\Invoice::CANCELED).')')
			->sort(['m1.deliveredAt' => SORT_ASC, 'm1.id' => SORT_ASC])
			->getCollection();

		$candidates = [];

		foreach($cSale as $eSale) {

			$accounts = self::getAccountsOfFamily(self::getAccountsFromRatio(new \preaccounting\RatioTransactionLib($eSale, $cAccount, cPayment: new \Collection(), isAccrual: TRUE)), self::FAMILY_PRODUCT);

			if($accounts === []) {
				continue;
			}

			$amountTotal = self::sum($accounts);

			$candidates[] = [
				'family' => self::FAMILY_PRODUCT,
				'source' => self::SOURCE_SALE,
				'id' => $eSale['id'],
				'eInvoicing' => new \invoicing\Invoicing(),
				'eSale' => $eSale,
				'eDeferral' => new \journal\Deferral(),
				'eOperation' => new \journal\Operation(),
				'name' => $eSale['customer']['name'],
				'document' => $eSale['invoice']['number'],
				'documentDate' => $eSale['invoice']['date'],
				'deliveredAt' => $eSale['deliveredAt'],
				'periodStartDate' => NULL,
				'periodEndDate' => NULL,
				'daysDeferred' => NULL,
				'daysTotal' => NULL,
				'periods' => NULL,
				'amountTotal' => $amountTotal,
				'amountExcludingVat' => $amountTotal,
				'accounts' => $accounts,
			];

		}

		return $candidates;

	}

	/**
	 * Les souscriptions d'abonnement entrées en comptabilité au plus tard le dernier jour dont des livraisons restent
	 * à faire : la part de ces livraisons se reporte au 487 (PCG 1214-48 et 323-9), hors taxe et taux par taux. La
	 * lecture est celle des factures à établir (`ClosingAccrualLib::getPassSales()`), qui constatent le complément exact.
	 *
	 * La part se mesure par les parts des livraisons (`pass\DeliveryLib::getSharesAt()`), et non par leur nombre : un
	 * prix qui ne se divise pas au centime fait des livraisons de valeurs différentes. Le reporté est la part des
	 * livraisons qui restent, au plus le produit comptabilisé net des avoirs moins le livré, et le gardé le reste
	 * (`ClosingAccrualLib::getPassSharesExcludingVat()`).
	 *
	 * Une souscription entrée dans l'exercice se propose. Une souscription entrée avant se propose quand sa pièce est
	 * parmi les produits que la clôture précédente a reportés : l'extourne de l'ouverture a rendu ce report à
	 * l'exercice, et la part qui reste encore se reporte de nouveau. Une souscription que la clôture précédente n'a pas
	 * reportée, décochée ou tenue hors de l'engagement, ne l'est pas davantage ici. Les reports vivent dans la base de
	 * la structure, les souscriptions dans la base commune : deux lectures.
	 *
	 * En trésorerie, la souscription n'entre pas par sa facture mais par ses règlements importés, et le journal dit ce
	 * qu'ils ont fait entrer en produit (`getEnteredInJournal()`). Le report retire de ce produit ce qui dépasse le
	 * produit des livraisons faites, au plus la part des livraisons à faire, que la souscription soit réglée en entier
	 * ou en partie : le produit non livré se reporte dans la limite du produit comptabilisé (PCG 1214-48 et 323-9), et
	 * reporté plus gardé font ce produit. Le report ne dépasse pas non plus ce que l'exercice a reçu, augmenté de ce
	 * que la clôture précédente a reporté pour la pièce et que l'extourne de l'ouverture lui a rendu : c'est une règle
	 * du produit, la même qu'à l'engagement, où une souscription entrée avant l'exercice et non reportée ne se propose
	 * pas. Le montant que cette règle écarte, `amountNotDeferred`, est dit sur la ligne, et `isPreviousOpen` dit que
	 * l'exercice immédiatement précédent n'est pas clôturé : sa clôture peut encore reporter ce qu'il a reçu, sans que
	 * la ligne sache quelle part du montant écarté il a reçue. La souscription se propose quand l'exercice a reçu du
	 * produit, ou quand la clôture précédente l'a reportée. Quand l'exercice n'a rien reçu d'elle, la règle ramène son
	 * report à zéro : elle n'est pas proposée, et passe sous `excluded` avec le montant écarté, pour que l'étape le
	 * dise aussi. Une facture entrée à l'engagement un exercice précédent a son produit daté de cet exercice-là, et ne
	 * se reporte pas une seconde fois ici. La part livrée qui reste due est constatée au 4181 ou reprise du 4191
	 * (`ClosingAccrualLib::getUnsettledPasses()`).
	 *
	 * @return array{candidates: list<array>, excluded: list<array>}
	 */
	private static function getPasses(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount, ?array $passSales): array {

		// Lue une fois pour les deux étapes par `ClosingLib::getChecksData()`, ici quand l'étape est appelée seule (`ClosingAccrualLib::getPassSales()`)
		$passSales ??= ClosingAccrualLib::getPassSales($eStructure, $eFinancialYear);

		if($passSales === []) {
			return ['candidates' => [], 'excluded' => []];
		}

		$isCash = $eFinancialYear->isCashAccounting();
		$enteredInJournal = $isCash ? self::getEnteredInJournal($eStructure, $eFinancialYear, $passSales) : [];

		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		// Ce que la clôture précédente a reporté pour chaque pièce, hors taxe : un report par compte de produit
		$deferredByDocument = [];

		if($eFinancialYearPrevious->notEmpty()) {

			foreach(\journal\DeferralLib::getByFinancialYear($eFinancialYearPrevious) as $eDeferral) {

				if($eDeferral['type'] !== \journal\Deferral::PRODUCT) {
					continue;
				}

				$document = $eDeferral['operation']['document'];
				$deferredByDocument[$document] = round(($deferredByDocument[$document] ?? 0.0) + $eDeferral['amount'] * self::getSign($eDeferral['operation'], self::FAMILY_PRODUCT), 2);

			}

		}

		// L'écran de clôture se lit avant que les exercices précédents soient clos (`FinancialYear::acceptCloseView()`), et
		// seule la clôture de l'exercice immédiatement précédent peut encore reporter ce qu'il a reçu
		$isPreviousOpen = ($eFinancialYearPrevious->notEmpty() and $eFinancialYearPrevious['status'] !== FinancialYear::CLOSE);

		$candidates = [];
		$excluded = [];

		foreach($passSales as $passSale) {

			$eSale = $passSale['eSale'];
			// Une livraison annulée n'est plus due : son avoir a rendu sa part (`pass\PassLib::refund()`)
			$remaining = $passSale['deliveries'] - $passSale['delivered'] - $passSale['canceled'];
			$remainingByRate = $passSale['remainingExcludingVat'];
			$isDeferredBefore = array_key_exists($passSale['document'], $deferredByDocument);

			if($remainingByRate === []) {
				continue;
			}

			if($isCash) {
				$entered = $enteredInJournal[$eSale['id']] ?? ['total' => 0.0, 'year' => 0.0];
			} else if(
				$passSale['enteredAt'] === NULL or
				($passSale['enteredAt'] < $eFinancialYear['startDate'] and $isDeferredBefore === FALSE)
			) {
				continue;
			}

			$ratio = new \preaccounting\RatioTransactionLib($eSale, $cAccount, cPayment: new \Collection(), isAccrual: TRUE);
			$accounts = self::getAccountsOfFamily(self::getAccountsFromRatio($ratio), self::FAMILY_PRODUCT);

			$amountTotal = self::sum($accounts);
			// Le gardé est le reste du produit net des avoirs après le reporté : les deux font ce produit au centime
			$amountExcludingVat = round(array_sum($remainingByRate), 2);

			$amountNotDeferred = 0.0;

			// En trésorerie, le produit n'est entré qu'à mesure des règlements importés : le report n'en retire que ce qui
			// dépasse le produit des livraisons faites (avis du 01/12/2026). Il ne dépasse pas non plus ce que l'exercice a
			// reçu, augmenté de ce que l'extourne de l'ouverture lui a rendu du report de la clôture précédente : le reste est
			// resté au résultat d'un exercice passé, y compris après un report partiel, et la ligne dit ce montant. Le reçu
			// ne compte pas l'extourne, `getEnteredInJournal()` ne lisant que l'empreinte de la vente et de ses règlements
			if($isCash) {

				// Le produit entré d'une souscription réglée par la cagnotte compte aussi le débit de la cagnotte pour ses parts
				// déjà livrées : le livré se retire entier, débité ou non, et non net du débité (`deliveredExcludingVat`), sans
				// quoi un débit de part livrée passerait pour un produit d'avance (avis du 05/12/2026)
				$amountDelivered = round(array_sum($passSale['sharesDeliveredExcludingVat']), 2);
				$amountExcludingVat = min($amountExcludingVat, max(0.0, round($entered['total'] - $amountDelivered, 2)));

				// Un exercice qui a rendu plus qu'il n'a reçu n'a rien reçu : le montant écarté est alors tout le report
				$amountReceived = min($amountExcludingVat, max(0.0, round($entered['year'] + ($deferredByDocument[$passSale['document']] ?? 0.0), 2)));
				$amountNotDeferred = round($amountExcludingVat - $amountReceived, 2);
				$amountExcludingVat = $amountReceived;

			}

			if($amountExcludingVat <= 0.0 and $amountNotDeferred <= 0.0) {
				continue;
			}

			$candidate = [
				'family' => self::FAMILY_PRODUCT,
				'source' => self::SOURCE_PASS,
				'id' => $eSale['id'],
				'eInvoicing' => new \invoicing\Invoicing(),
				'eSale' => $eSale,
				'eDeferral' => new \journal\Deferral(),
				'eOperation' => new \journal\Operation(),
				'name' => $eSale['customer']['name'],
				'document' => $passSale['document'],
				'documentDate' => $passSale['documentDate'],
				'deliveredAt' => NULL,
				'periodStartDate' => NULL,
				'periodEndDate' => NULL,
				'daysDeferred' => NULL,
				'daysTotal' => NULL,
				'periods' => NULL,
				'deliveriesRemaining' => $remaining,
				'deliveriesTotal' => $passSale['deliveries'],
				'amountTotal' => $amountTotal,
				'amountExcludingVat' => $amountExcludingVat,
				'amountNotDeferred' => $amountNotDeferred,
				'isPreviousOpen' => ($isPreviousOpen and $amountNotDeferred > 0.0),
				'accounts' => [],
			];

			if($amountExcludingVat > 0.0) {

				// La part de chaque taux se répartit d'abord sur tous ses comptes, puis seuls ceux de produit restent : la part
				// d'un autre compte ne se reverse pas sur eux, elle sort du report
				$candidate['accounts'] = self::getAccountsOfFamily(self::fitAccountsByRate($ratio, $remainingByRate, $amountExcludingVat), self::FAMILY_PRODUCT);
				$candidate['amountExcludingVat'] = self::sum($candidate['accounts']);

				if($candidate['accounts'] !== []) {
					$candidates[] = $candidate;
				}

			} else {
				$excluded[] = $candidate;
			}

		}

		return ['candidates' => $candidates, 'excluded' => $excluded];

	}

	/**
	 * En trésorerie, le produit hors taxes que le journal porte dans l'exercice et ceux qui le précèdent pour chaque
	 * souscription, sous l'id de sa vente : `total` depuis son entrée, `year` dans l'exercice seul. Il se lit sur les empreintes de ses
	 * règlements et de sa pièce, celle de la vente ou de sa facture entrée à l'engagement un exercice précédent : c'est
	 * l'import qui fait entrer un règlement en produit, à la date qu'il lui donne, et un règlement payé que rien n'a
	 * importé n'y a rien mis. Un acompte n'y met rien non plus : son import le porte au 4191 (`preaccounting\FecLib`,
	 * branche `$isDeposit`), et c'est l'import d'un règlement de la finale qui le reprend en produit. Une souscription
	 * sans produit au journal n'y est pas.
	 *
	 * Les règlements vivent dans la base commune, le journal dans celle de la structure : deux requêtes. Le règlement
	 * d'une facture ne porte pas toujours sa vente, d'où la lecture par l'une ou l'autre.
	 *
	 * @return array<int, array{total: float, year: float}>
	 */
	private static function getEnteredInJournal(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $passSales): array {

		$saleIdsByHash = [];
		$saleIds = [];
		$saleIdsByInvoice = [];

		foreach($passSales as $passSale) {

			$eSale = $passSale['eSale'];
			$saleIds[] = $eSale['id'];

			if($eSale['accountingHash'] !== NULL) {
				$saleIdsByHash[$eSale['accountingHash']] = $eSale['id'];
			}

			if($eSale['invoice']->notEmpty()) {

				$saleIdsByInvoice[$eSale['invoice']['id']] = $eSale['id'];

				if($eSale['invoice']['accountingHash'] !== NULL) {
					$saleIdsByHash[$eSale['invoice']['accountingHash']] = $eSale['id'];
				}

			}

		}

		$mPayment = \payment\Payment::model()
			->select(['accountingHash', 'sale', 'invoice'])
			->whereStructure($eStructure)
			->whereStatus(\payment\Payment::PAID)
			->whereAccountingHash('!=', NULL);

		if($saleIdsByInvoice === []) {
			$mPayment->whereSale('IN', $saleIds);
		} else {
			$mPayment->or(
				fn() => $this->whereSale('IN', $saleIds),
				fn() => $this->whereInvoice('IN', array_keys($saleIdsByInvoice)),
			);
		}

		$cPayment = $mPayment->getCollection();

		foreach($cPayment as $ePayment) {

			if($ePayment['sale']->notEmpty() and in_array($ePayment['sale']['id'], $saleIds, TRUE)) {
				$saleIdsByHash[$ePayment['accountingHash']] = $ePayment['sale']['id'];
			} else {
				$saleIdsByHash[$ePayment['accountingHash']] = $saleIdsByInvoice[$ePayment['invoice']['id']];
			}

		}

		if($saleIdsByHash === []) {
			return [];
		}

		$entered = [];

		foreach(\journal\Operation::model()
			->select(['hash', 'type', 'amount', 'financialYear'])
			->whereHash('IN', array_keys($saleIdsByHash))
			->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_ACCOUNT_CLASS.'%')
			->whereFinancialYear('IN', FinancialYearLib::getAllUntil($eFinancialYear))
			->getCollection() as $eOperation) {

			$saleId = $saleIdsByHash[$eOperation['hash']];
			$amount = ($eOperation['type'] === \journal\Operation::CREDIT) ? $eOperation['amount'] : -$eOperation['amount'];

			$entered[$saleId] ??= ['total' => 0.0, 'year' => 0.0];
			$entered[$saleId]['total'] = round($entered[$saleId]['total'] + $amount, 2);

			if($eOperation['financialYear']->is($eFinancialYear)) {
				$entered[$saleId]['year'] = round($entered[$saleId]['year'] + $amount, 2);
			}

		}

		return $entered;

	}

	/**
	 * Les ventes d'abonnement livrées dans l'exercice, pour une période qui finit après.
	 *
	 * La vente est livrée le jour de son règlement, avant sa facture, donc `getInvoicedSales()` ne la
	 * voit pas : c'est la période d'accès qui dit ce qui n'est pas encore acquis. La part des jours
	 * d'après la clôture se reporte, au prorata, comme une facture reçue.
	 *
	 * La vente se borne par sa livraison, jamais par la date de sa facture : la facture est créée un
	 * ou deux jours après le règlement, et une vente livrée le 31/12 et facturée en janvier fait entrer
	 * son produit entier dans l'exercice par la facture à établir
	 * (`ClosingAccrualLib::getInvoicedSales()`). C'est la même livraison qui la fait entrer ici, et le
	 * report en retire la part d'après la clôture. Une vente livrée avant l'exercice a été proposée à
	 * la clôture précédente, et revient par `getRemainders()`. Une vente livrée après la clôture reste
	 * à `getInvoicedSales()`, qui la reporte entière, et ne se propose pas deux fois.
	 *
	 * Une vente n'a qu'une période : les articles ne disent pas à quelle ligne d'abonnement chacun
	 * appartient, donc une vente qui en porterait deux (une montée d'offre et la période suivante payées
	 * ensemble) reporte tout son hors taxes sur la période de sa ligne la plus longue
	 * (`subscription\FinancialYearObserverLib::getSalePeriods()`). Sa part se corrige alors à la main.
	 *
	 * La source n'est lue qu'à l'engagement, et aucune vente d'abonnement ne manque en trésorerie : seule SAS OTF vend
	 * ces abonnements, et SAS OTF tient sa comptabilité à l'engagement.
	 */
	private static function getSubscriptionSales(\structure\Structure $eStructure, FinancialYear $eFinancialYear, \Collection $cAccount): array {

		if(\structure\StructureSetting::hasSubscriptionPackage() === FALSE) {
			return [];
		}

		$periods = self::notify('getSalePeriods', $eStructure, $eFinancialYear['endDate'])[0];

		if($periods === []) {
			return [];
		}

		$cSale = \selling\Sale::model()
			->select(ClosingAccrualLib::getSaleSelection())
			->join(\selling\Customer::model(), 'm1.customer = m2.id AND m2.accountingIgnoredAt IS NOT NULL', 'LEFT')
			->join(\selling\Invoice::model(), 'm1.invoice = m3.id')
			->where('m2.id IS NULL')
			->where('m1.id', 'IN', array_keys($periods))
			->where('m1.structure = '.$eStructure['id'])
			->where('m1.preparationStatus NOT IN ('.\selling\Sale::model()->format(\selling\Sale::DRAFT).', '.\selling\Sale::model()->format(\selling\Sale::CANCELED).')')
			->where('m1.profile = '.\selling\Sale::model()->format(\selling\Sale::SALE))
			->where('m1.accountingIgnoredAt IS NULL')
			->where('m1.priceExcludingVat != 0.0')
			->where('m1.deliveredAt BETWEEN '.\selling\Sale::model()->format($eFinancialYear['startDate']).' AND '.\selling\Sale::model()->format($eFinancialYear['endDate']))
			->where('m3.status NOT IN ('.\selling\Sale::model()->format(\selling\Invoice::DRAFT).', '.\selling\Sale::model()->format(\selling\Invoice::CANCELED).')')
			->sort(['m1.deliveredAt' => SORT_ASC, 'm1.id' => SORT_ASC])
			->getCollection();

		$candidates = [];

		foreach($cSale as $eSale) {

			$period = $periods[$eSale['id']];

			$accounts = self::getAccountsOfFamily(self::getAccountsFromRatio(new \preaccounting\RatioTransactionLib($eSale, $cAccount, cPayment: new \Collection(), isAccrual: TRUE)), self::FAMILY_PRODUCT);

			if($accounts === []) {
				continue;
			}

			[$daysDeferred, $daysTotal] = self::getDays($eFinancialYear, $period['startDate'], $period['endDate']);

			$amountTotal = self::sum($accounts);
			$amountExcludingVat = round($amountTotal * $daysDeferred / $daysTotal, 2);

			$candidates[] = [
				'family' => self::FAMILY_PRODUCT,
				'source' => self::SOURCE_SUBSCRIPTION,
				'id' => $eSale['id'],
				'eInvoicing' => new \invoicing\Invoicing(),
				'eSale' => $eSale,
				'eDeferral' => new \journal\Deferral(),
				'eOperation' => new \journal\Operation(),
				'name' => $eSale['customer']['name'],
				'document' => $eSale['invoice']['number'],
				'documentDate' => $eSale['invoice']['date'],
				'deliveredAt' => NULL,
				'periodStartDate' => $period['startDate'],
				'periodEndDate' => $period['endDate'],
				'daysDeferred' => $daysDeferred,
				'daysTotal' => $daysTotal,
				'periods' => NULL,
				'amountTotal' => $amountTotal,
				'amountExcludingVat' => $amountExcludingVat,
				'accounts' => self::fitAccounts($accounts, $amountExcludingVat),
			];

		}

		return $candidates;

	}

	/**
	 * Les reports de l'exercice précédent dont la période finit après celui-ci.
	 *
	 * Le report porte la part que la clôture précédente a reportée et la période de sa pièce : la part
	 * couvre les jours de la période à partir du premier de cet exercice, et celle des jours d'après
	 * la clôture se reporte encore. Son compte, son tiers et sa pièce sont ceux de la ligne qui le
	 * porte, il n'y a pas de pièce à rouvrir.
	 */
	private static function getRemainders(FinancialYear $eFinancialYear): array {

		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if($eFinancialYearPrevious->empty()) {
			return [];
		}

		$candidates = [];

		foreach(\journal\DeferralLib::getByFinancialYear($eFinancialYearPrevious) as $eDeferral) {

			if($eDeferral['endDate'] <= $eFinancialYear['endDate']) {
				continue;
			}

			$candidates[] = self::getCandidateFromDeferral($eDeferral, $eFinancialYear, max($eDeferral['startDate'], $eFinancialYear['startDate']));

		}

		return $candidates;

	}

	/**
	 * Une candidate relue d'un report : la ligne qui le porte donne le compte, le tiers et la pièce, le
	 * report sa période et sa part. Les jours se comptent depuis `$coveredStart`, le premier jour que
	 * la part couvre encore.
	 */
	private static function getCandidateFromDeferral(\journal\Deferral $eDeferral, FinancialYear $eFinancialYear, string $coveredStart): array {

		$eOperation = $eDeferral['operation'];

		[$daysDeferred, $daysTotal] = self::getDays($eFinancialYear, $coveredStart, $eDeferral['endDate']);

		$amountTotal = round($eDeferral['amount'] * self::getSign($eOperation, self::getFamily($eDeferral)), 2);
		$amountExcludingVat = round($amountTotal * $daysDeferred / $daysTotal, 2);

		return [
			'family' => self::getFamily($eDeferral),
			'source' => self::SOURCE_DEFERRAL,
			'id' => $eDeferral['id'],
			'eInvoicing' => new \invoicing\Invoicing(),
			'eSale' => new \selling\Sale(),
			'eDeferral' => $eDeferral,
			'eOperation' => new \journal\Operation(),
			'name' => $eOperation['thirdParty']->empty() ? '' : $eOperation['thirdParty']['name'],
			'document' => $eOperation['document'],
			'documentDate' => $eOperation['documentDate'],
			'deliveredAt' => NULL,
			'periodStartDate' => $eDeferral['startDate'],
			'periodEndDate' => $eDeferral['endDate'],
			'daysDeferred' => $daysDeferred,
			'daysTotal' => $daysTotal,
			'periods' => NULL,
			'amountTotal' => $amountTotal,
			'amountExcludingVat' => $amountExcludingVat,
			'accounts' => [$eOperation['accountLabel'] => $amountExcludingVat],
		];

	}

	private static function getFamily(\journal\Deferral $eDeferral): string {

		return match($eDeferral['type']) {
			\journal\Deferral::CHARGE => self::FAMILY_CHARGE,
			\journal\Deferral::PRODUCT => self::FAMILY_PRODUCT,
		};

	}

	private static function getType(string $family): string {

		return match($family) {
			self::FAMILY_CHARGE => \journal\Deferral::CHARGE,
			self::FAMILY_PRODUCT => \journal\Deferral::PRODUCT,
		};

	}

	/**
	 * Le signe que porte une écriture pour sa famille : une charge se lit au débit sur son écriture
	 * d'origine et au crédit sur la ligne du groupe passé, qui la sort de l'exercice ; un produit à
	 * l'inverse. Le sens contraire est un avoir, négatif.
	 */
	private static function getSign(\journal\Operation $eOperation, string $family): int {

		$positive = match($family) {
			self::FAMILY_CHARGE => $eOperation->isWrittenByClosing() ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
			self::FAMILY_PRODUCT => $eOperation->isWrittenByClosing() ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
		};

		return ($eOperation['type'] === $positive) ? 1 : -1;

	}

	/**
	 * Les lignes d'écriture que la clôture passera pour ces candidates, dans la forme qu'attend
	 * `ReconciliationLib::writeEntry()`.
	 *
	 * Une écriture par candidate, pour qu'elle se relise pièce par pièce : les charges constatées
	 * d'avance (486) au débit pour la part reportée, chaque compte de charge au crédit pour la sienne ;
	 * chaque compte de produit au débit, les produits constatés d'avance (487) au crédit. Une facture reçue
	 * à plusieurs périodes écrit chaque compte une fois par période, et chaque ligne garde la période de sa
	 * part sous `periodStartDate` et `periodEndDate`, que `writeEntry()` reporte sur l'écriture qu'elle
	 * produit ; elles valent NULL ailleurs. Chaque ligne garde aussi la clé de sa candidate (`candidate`),
	 * qui rattache son écriture à son report. Les débits
	 * d'abord, comme on lit un journal. Un avoir arrive en négatif : sa ligne s'écrit du côté opposé,
	 * en valeur absolue. Une candidate dont une part n'a trouvé aucun compte n'entre pas dans
	 * l'écriture : le journal n'accepte pas de ligne sans compte, et le tableau la montre pour que
	 * l'utilisateur la saisisse à la main.
	 *
	 * Les parts par compte sont arrondies au centime et leur somme est la part reportée : l'écriture
	 * est équilibrée par construction. Le libellé et la pièce viennent de `ClosingDeferralUi`, la
	 * traduction n'étant pas l'affaire du Lib. Le tiers est celui de la pièce, jamais créé ici.
	 */
	public static function getEntryLines(array $candidates, \Collection $cAccount, FinancialYear $eFinancialYear): array {

		$lines = [];

		foreach($candidates as $candidate) {

			if(array_key_exists('', $candidate['accounts'])) {
				continue;
			}

			$description = ClosingDeferralUi::getEntryDescription($candidate, $eFinancialYear);
			$document = ClosingDeferralUi::getEntryDocument($candidate);
			$eThirdParty = self::getThirdParty($candidate);

			[$counterpartLabel, $goodsType, $counterpartType] = match($candidate['family']) {
				self::FAMILY_CHARGE => [
					\account\AccountLabelLib::pad(\account\AccountSetting::PREPAID_EXPENSE_CLASS),
					\journal\Operation::CREDIT,
					\journal\Operation::DEBIT,
				],
				self::FAMILY_PRODUCT => [
					\account\AccountLabelLib::pad(\account\AccountSetting::ACCRUED_EXPENSE_CLASS),
					\journal\Operation::DEBIT,
					\journal\Operation::CREDIT,
				],
			};

			$line = fn(string $accountLabel, string $type, float $amount, ?string $periodStartDate = NULL, ?string $periodEndDate = NULL) => ReconciliationLib::line(
				['eAccount' => \account\AccountLib::findByAccountNumber($cAccount, $accountLabel), 'accountLabel' => $accountLabel],
				($amount < 0) ? self::getOppositeType($type) : $type,
				abs($amount),
				$description,
				$document,
				$eThirdParty,
				$candidate['name']
			) + [
				'candidate' => $candidate['key'],
				'periodStartDate' => $periodStartDate,
				'periodEndDate' => $periodEndDate,
			];

			if($candidate['family'] === self::FAMILY_CHARGE) {
				$lines[] = $line($counterpartLabel, $counterpartType, $candidate['amountExcludingVat']);
			}

			if($candidate['periods'] === NULL) {

				foreach($candidate['accounts'] as $accountNumber => $amountExcludingVat) {
					$lines[] = $line((string)$accountNumber, $goodsType, $amountExcludingVat);
				}

			} else {

				foreach($candidate['periods'] as $period) {
					foreach($period['accounts'] as $accountNumber => $amountExcludingVat) {
						$lines[] = $line((string)$accountNumber, $goodsType, $amountExcludingVat, $period['periodStartDate'], $period['periodEndDate']);
					}
				}

			}

			if($candidate['family'] === self::FAMILY_PRODUCT) {
				$lines[] = $line($counterpartLabel, $counterpartType, $candidate['amountExcludingVat']);
			}

		}

		// Une ligne à zéro ne se propose pas : une part qui s'arrondit à rien n'a rien à reporter, et le
		// journal n'en voudrait pas.
		return array_values(array_filter($lines, fn($line) => round($line['amount'], 2) !== 0.0));

	}

	/** Le tiers que porte la pièce : le vendeur d'une facture électronique, le tiers du client d'une vente, celui de la ligne reportée ou de l'écriture choisie. */
	private static function getThirdParty(array $candidate): \thirdParty\ThirdParty {

		if($candidate['eOperation']->notEmpty()) {
			return $candidate['eOperation']['thirdParty'];
		}

		if($candidate['eInvoicing']->notEmpty()) {
			return $candidate['eInvoicing']['seller'];
		}

		if($candidate['eSale']->notEmpty()) {
			return $candidate['eSale']['customer']['thirdParty'];
		}

		if($candidate['eDeferral']->notEmpty()) {
			return $candidate['eDeferral']['operation']['thirdParty'];
		}

		return new \thirdParty\ThirdParty();

	}

	/**
	 * Ce que le point porte au-delà des candidates : les lignes de la sélection, le montant de la
	 * marge, et ce qui a bougé depuis le groupe passé. Même contrat que pour les FNP et FAE
	 * (`ClosingAccrualLib::getEntryData()`) : le montant est ce qui est reporté quand le groupe
	 * existe, ce qui est coché sinon, absent tant que le point n'a rien à montrer.
	 */
	public static function getEntryData(array $candidates, array $manualCandidates, \Collection $cOperationWritten, \Collection $cAccount, FinancialYear $eFinancialYear): array {

		$entry = self::getEntryLines(self::getSelected($candidates, $manualCandidates), $cAccount, $eFinancialYear);

		$checkedTotal = self::sumDebit($entry);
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
			'familyTotals' => self::getFamilyTotals($candidates, $manualCandidates),
		];

	}

	/**
	 * La part reportée de chaque famille, des candidates cochées et des lignes saisies : une charge et
	 * un produit reportés vont sur deux comptes de sens contraire, 486 et 487, et leur somme ne dirait
	 * rien. Une famille qui n'a aucune ligne, cochée ou non, vaut NULL.
	 *
	 * @return array<string, ?float> `[famille => part reportée]`
	 */
	public static function getFamilyTotals(array $candidates, array $manualCandidates): array {

		$totals = [];

		foreach([self::FAMILY_CHARGE, self::FAMILY_PRODUCT] as $family) {

			$isFamily = fn(array $candidate) => $candidate['family'] === $family;

			if(array_filter($candidates, $isFamily) === [] and array_filter($manualCandidates, $isFamily) === []) {
				$totals[$family] = NULL;
				continue;
			}

			$totals[$family] = round(array_sum(array_column(array_filter(self::getSelected($candidates, $manualCandidates), $isFamily), 'amountExcludingVat')), 2);

		}

		return $totals;

	}

	/** Les candidates cochées puis les lignes saisies, dans l'ordre où l'écriture les passe. */
	public static function getSelected(array $candidates, array $manualCandidates): array {

		return array_merge(
			array_values(array_filter($candidates, fn($candidate) => $candidate['isChecked'])),
			$manualCandidates
		);

	}

	/** La sélection que l'écran a postée : cochée si sa clé y est, rien de neuf puisque l'utilisateur vient de tout voir. */
	public static function applySelection(array $candidates, array $keys): array {

		foreach($candidates as $index => $candidate) {
			$candidates[$index]['isChecked'] = in_array($candidate['key'], $keys, TRUE);
			$candidates[$index]['isNew'] = FALSE;
		}

		return $candidates;

	}

	/**
	 * L'état des candidates relu depuis le groupe passé : cochée si sa pièce y est, décochée sinon,
	 * et neuve si sa pièce est née après lui. Rien de passé, tout reste coché. Une pièce se reconnaît
	 * à ce que `ClosingDeferralUi::getEntryDocument()` a écrit sur les lignes qui portent ses reports,
	 * celles du groupe (`writeEntry()`) : une ligne saisie sur l'écriture de la pièce écrit le même
	 * numéro dans le groupe, mais son report vit sur l'écriture d'origine, et la pièce décochée à côté
	 * d'elle le reste. Un report de la clôture précédente n'a pas de naissance, il n'est jamais neuf.
	 */
	public static function applyWritten(array $candidates, \Collection $cOperationWritten, \Collection $cDeferralWritten, ?string $writtenHash): array {

		if($cOperationWritten->empty()) {
			return $candidates;
		}

		$documents = [];

		foreach($cDeferralWritten as $eDeferral) {
			if($eDeferral['operation']['hash'] === $writtenHash) {
				$documents[] = $eDeferral['operation']['document'];
			}
		}

		$writtenAt = $cOperationWritten->first()['createdAt'];

		foreach($candidates as $index => $candidate) {

			$isChecked = in_array(ClosingDeferralUi::getEntryDocument($candidate), $documents, TRUE);

			$candidates[$index]['isChecked'] = $isChecked;
			$candidates[$index]['isNew'] = ($isChecked === FALSE and self::getCreatedAt($candidate) !== NULL and self::getCreatedAt($candidate) > $writtenAt);

		}

		return $candidates;

	}

	/**
	 * Ce que le groupe passé a reporté et qu'aucune candidate ne réclame, relu des reports de
	 * l'exercice : une ligne saisie à la main vit sur son écriture d'origine, elle revient en ligne de
	 * saisie, complète ; une pièce disparue depuis les écritures vit sur la ligne du groupe, elle
	 * revient telle que le journal la porte, ses comptes réunis sous sa pièce, et chaque report y garde sa
	 * période sous `periods` : une facture reçue à plusieurs périodes se réécrit comme elle a été passée.
	 *
	 * @return array{0: array, 1: array} les candidates saisies, et celles relues du groupe
	 */
	public static function getCandidatesFromWritten(array $candidates, \Collection $cDeferralWritten, ?string $writtenHash, FinancialYear $eFinancialYear): array {

		$claimed = array_map(fn($candidate) => ClosingDeferralUi::getEntryDocument($candidate), $candidates);

		$manualCandidates = [];
		$writtenCandidates = [];

		foreach($cDeferralWritten as $eDeferral) {

			if($eDeferral['operation']['hash'] !== $writtenHash) {
				$manualCandidates[] = self::getManualCandidate(count($manualCandidates), self::getFamily($eDeferral), $eDeferral['operation'], $eDeferral['startDate'], $eDeferral['endDate'], $eDeferral['amount']);
				continue;
			}

			$document = $eDeferral['operation']['document'];

			if(in_array($document, $claimed, TRUE)) {
				continue;
			}

			// La ligne du groupe porte déjà la part : le hors taxes affiché est cette part, sans prorata à annoter
			$candidate = self::getCandidateFromDeferral($eDeferral, $eFinancialYear, $eDeferral['startDate']);
			$candidate['daysDeferred'] = NULL;
			$candidate['daysTotal'] = NULL;
			$candidate['amountExcludingVat'] = $candidate['amountTotal'];
			$candidate['accounts'] = [$eDeferral['operation']['accountLabel'] => $candidate['amountTotal']];

			$period = [
				'periodStartDate' => $eDeferral['startDate'],
				'periodEndDate' => $eDeferral['endDate'],
				'daysDeferred' => NULL,
				'daysTotal' => NULL,
				'amountTotal' => $candidate['amountTotal'],
				'amountExcludingVat' => $candidate['amountTotal'],
				'accounts' => $candidate['accounts'],
			];

			if(array_key_exists($document, $writtenCandidates)) {

				$writtenCandidate = &$writtenCandidates[$document];

				$writtenCandidate['amountTotal'] = round($writtenCandidate['amountTotal'] + $candidate['amountTotal'], 2);
				$writtenCandidate['amountExcludingVat'] = $writtenCandidate['amountTotal'];
				// Un compte peut revenir une fois par période
				$writtenCandidate['accounts'][$eDeferral['operation']['accountLabel']] = round(($writtenCandidate['accounts'][$eDeferral['operation']['accountLabel']] ?? 0.0) + $candidate['amountTotal'], 2);
				$writtenCandidate['periods'][] = $period;
				$writtenCandidate['periodStartDate'] = min($writtenCandidate['periodStartDate'], $period['periodStartDate']);
				$writtenCandidate['periodEndDate'] = max($writtenCandidate['periodEndDate'], $period['periodEndDate']);

				unset($writtenCandidate);

			} else {
				$candidate['periods'] = [$period];
				$writtenCandidates[$document] = $candidate;
			}

		}

		foreach($writtenCandidates as $document => $candidate) {
			$writtenCandidates[$document] += [
				'key' => self::getKey($candidate),
				'isChecked' => TRUE,
				'isNew' => FALSE,
			];
		}

		return [$manualCandidates, array_values($writtenCandidates)];

	}

	/**
	 * Les lignes de saisie postées, telles que le serveur les complète : l'écriture choisie, le début
	 * de période posé à sa date s'il manque, la part au prorata des jours d'après la clôture si elle
	 * manque. Une écriture qui en remplace une autre repart de zéro, période et part comprises.
	 * `isFilled` dit que quelque chose a été complété, et l'aperçu remontre alors la ligne.
	 * `isComplete` dit qu'elle peut être construite : une écriture et une fin de période.
	 *
	 * `basePieces` est ce que les candidates cochées laissent de l'écriture (`getOperationBase()`), `base` ce qu'en
	 * laissent aussi les lignes au-dessus, dans l'ordre de l'écran : la part se calcule sur `base` et ne la dépasse pas,
	 * pour qu'une même charge ou un même produit ne se reporte pas deux fois (PCG 1214-48). Une ligne à part saisie prend
	 * sa part ; une ligne à part laissée vide prend tout ce qui reste, sa part au prorata de ce reste, et ne laisse rien
	 * aux lignes d'après (décidé le 2026-12-07, comme une candidate cochée prend toute sa pièce). La part calculée revient
	 * dans son champ avec sa copie dans `amountComputed` : reçue inchangée, elle compte encore comme laissée vide et se
	 * recalcule sur le reste du moment, sans quoi le premier aperçu la changerait en part saisie. Reçue différente, elle
	 * devient une part saisie et la ligne revient sans copie.
	 *
	 * Les index sont ceux des cases `manual[]` cochées : une ligne décochée n'est pas postée, c'est
	 * ainsi qu'elle se retire du groupe.
	 *
	 * Une charge dont ni le début ni la fin ne sont postés prend la période que disent les Factur-X rattachés à son
	 * écriture (`proof\ReadLib::getPeriodByHash()`), début et fin ensemble : la pièce dit la prestation, que le 486
	 * reporte pour ce qui en reste à venir (PCG 1214-48), et ses lignes l'emportent sur la facture comme pour une facture
	 * reçue (`getSupplierInvoices()`). Seul un Factur-X en donne une (décidé le 2026-12-06) ; sans lui, le début reste
	 * la date de l'écriture. Une période finie à la clôture ne se reprend pas, rien n'en restant à venir. Une date
	 * postée n'est jamais remplacée. `$facturx` remplace l'outil Factur-X dans les tests.
	 *
	 * @param array $candidates les candidates du point, cochées selon ce que l'écran poste (`applySelection()`)
	 * @return array<int, array{family: ?string, eOperation: \journal\Operation, basePieces: ?float, base: ?float, startDate: ?string, endDate: ?string, amount: ?float, amountComputed: ?float, isFilled: bool, isComplete: bool}>
	 */
	public static function getManualRows(FinancialYear $eFinancialYear, array $input, array $candidates, ?\Closure $facturx = NULL): array {

		// En trésorerie, l'étape ne reporte que les souscriptions entrées en produit (avis D2 du 30/11/2026)
		if($eFinancialYear->isCashAccounting()) {
			return [];
		}

		$accountsTaken = self::getAccountsTaken($candidates);

		// Ce qui reste de chaque écriture, par son id, une fois servies les lignes au-dessus
		$amountsLeft = [];

		$rows = [];

		// Une écriture postée sur plusieurs lignes ne relit ses Factur-X qu'une fois, chacun lançant node
		$periodsByHash = [];

		foreach(array_keys($input['manual'] ?? []) as $index) {

			// Un champ vide ou absent est NULL, jamais 0 : c'est sur ce NULL que la part et le début se complètent
			$read = fn(string $property, mixed $cast = '?string') => var_filter($input[$property][$index] ?? '', $cast);

			$operationId = $read('operation', '?int');
			$eOperation = ($operationId === NULL) ? new \journal\Operation() : \journal\OperationLib::getById($operationId);

			// La ligne porte l'écriture pour laquelle elle a été complétée : une autre écriture choisie à
			// sa place fait repartir la période et la part d'elle, sinon la ligne garderait les dates de
			// la précédente, qui ne sont pas les siennes.
			$operationCompletedId = $read('operationCompleted', '?int');
			$isReplaced = ($eOperation->notEmpty() and $operationCompletedId !== NULL and $operationCompletedId !== $eOperation['id']);

			$basePieces = $eOperation->empty() ? NULL : self::getOperationBase($eOperation, $accountsTaken);

			if($eOperation->notEmpty()) {
				$amountsLeft[$eOperation['id']] ??= $basePieces;
			}

			$row = [
				'family' => $read('family', [self::FAMILY_CHARGE, self::FAMILY_PRODUCT]),
				'eOperation' => $eOperation,
				'basePieces' => $basePieces,
				'base' => $eOperation->empty() ? NULL : $amountsLeft[$eOperation['id']],
				'startDate' => $isReplaced ? NULL : $read('startDate'),
				'endDate' => $isReplaced ? NULL : $read('endDate'),
				'amount' => $isReplaced ? NULL : $read('amount', '?float'),
				'amountComputed' => NULL,
				'isFilled' => $isReplaced,
			];

			$amountComputed = $isReplaced ? NULL : $read('amountComputed', '?float');

			if($row['amount'] !== NULL and $row['amount'] === $amountComputed) {
				$row['amount'] = NULL;
			} else if($row['amount'] !== NULL and $amountComputed !== NULL) {
				// Corrigée, la part devient saisie : la ligne se rend de nouveau sans sa copie, qu'un retour à la valeur
				// calculée ne doit pas retrouver
				$row['isFilled'] = TRUE;
			}

			if($eOperation->notEmpty() and $row['family'] === self::FAMILY_CHARGE and $row['startDate'] === NULL and $row['endDate'] === NULL) {

				$periodsByHash[$eOperation['hash']] ??= [\proof\ReadLib::getPeriodByHash($eOperation['hash'], $facturx)];
				$period = $periodsByHash[$eOperation['hash']][0];

				if($period !== NULL and $period[1] > $eFinancialYear['endDate']) {
					[$row['startDate'], $row['endDate']] = $period;
					$row['isFilled'] = TRUE;
				}

			}

			if($eOperation->notEmpty() and $row['family'] !== NULL and $row['startDate'] === NULL) {
				$row['startDate'] = $eOperation['date'];
				$row['isFilled'] = TRUE;
			}

			if($eOperation->notEmpty() and $row['family'] !== NULL and $row['base'] > 0.0 and $row['amount'] === NULL and $row['startDate'] !== NULL and $row['endDate'] !== NULL and $row['endDate'] >= $row['startDate']) {
				[$daysDeferred, $daysTotal] = self::getDays($eFinancialYear, $row['startDate'], $row['endDate']);
				$row['amount'] = max(0.0, round($row['base'] * $daysDeferred / $daysTotal, 2));
				$row['amountComputed'] = $row['amount'];
				// Une part recalculée à l'identique n'a pas à rendre sa ligne de nouveau
				$row['isFilled'] = ($row['isFilled'] or $row['amount'] !== $amountComputed);
				$amountsLeft[$eOperation['id']] = 0.0;
			} else if($eOperation->notEmpty() and $row['amount'] !== NULL and $row['amount'] > 0.0 and $row['amount'] <= $row['base']) {
				$amountsLeft[$eOperation['id']] = round($row['base'] - $row['amount'], 2);
			}

			$row['isComplete'] = ($eOperation->notEmpty() and $row['endDate'] !== NULL);

			$rows[(int)$index] = $row;

		}

		return $rows;

	}

	/**
	 * Les candidates saisies, construites une à une par `journal\Deferral` : une écriture de charge ou
	 * de produit de l'exercice, une période finie après la clôture, une part qui ne dépasse pas
	 * l'écriture. Les refus se lisent dans `journal/ui/Alert.u.php` et s'accrochent à la cellule de la
	 * ligne, qui porte le wrapper. En aperçu, une ligne incomplète ne se construit pas, elle attend ;
	 * à l'enregistrement elle est refusée. Une ligne refusée ne rend rien, l'appelant valide son
	 * FailWatch avant de lire.
	 *
	 * Une ligne ne reporte que ce que les candidates cochées laissent de son écriture (`base`) : rien quand elles la
	 * prennent toute, sinon une part qui ne dépasse pas ce reste. Les lignes d'une même écriture se le partagent dans
	 * l'ordre de l'écran (`getManualRows()`) : celle qui arrive sur un reste nul, ou dont la part le dépasse, se refuse.
	 */
	public static function getManualCandidates(FinancialYear $eFinancialYear, array $rows, bool $isPreview): array {

		$manualCandidates = [];

		foreach($rows as $index => $row) {

			if($isPreview and $row['isComplete'] === FALSE) {
				continue;
			}

			$fw = new \FailWatch();

			if($row['family'] === NULL) {
				\Fail::log('Reconciliation::deferralFamily');
				continue;
			}

			// Avant la part, que rien ne laisse à calculer
			if($row['basePieces'] === 0.0) {
				\Fail::log('Reconciliation::deferralOperationProposed', wrapper: 'operation['.$index.']');
				continue;
			}

			if($row['base'] === 0.0) {
				\Fail::log('Reconciliation::deferralOperationTaken', wrapper: 'operation['.$index.']');
				continue;
			}

			$eDeferral = new \journal\Deferral([
				'financialYear' => $eFinancialYear,
				'type' => self::getType($row['family']),
				'status' => \journal\Deferral::RECORDED,
			]);

			$eDeferral->buildIndex(['operation', 'startDate', 'endDate', 'amount'], [
				'operation' => [$index => $row['eOperation']->empty() ? NULL : $row['eOperation']['id']],
				'startDate' => [$index => $row['startDate']],
				'endDate' => [$index => $row['endDate']],
				'amount' => [$index => $row['amount']],
			], $index);

			if($fw->ok() === FALSE) {
				continue;
			}

			if($eDeferral['amount'] > $row['basePieces']) {
				\Fail::log('Reconciliation::deferralAmountLeft', wrapper: 'amount['.$index.']');
				continue;
			}

			if($eDeferral['amount'] > $row['base']) {
				\Fail::log('Reconciliation::deferralAmountShared', wrapper: 'amount['.$index.']');
				continue;
			}

			$manualCandidates[] = self::getManualCandidate(count($manualCandidates), $row['family'], $eDeferral['operation'], $eDeferral['startDate'], $eDeferral['endDate'], $eDeferral['amount']);

		}

		return $manualCandidates;

	}

	/**
	 * Ce que les candidates cochées prennent des écritures de leur pièce, par empreinte : le hors taxes de chaque compte
	 * dont elles reportent une part, ou NULL quand elles prennent toute la pièce. L'import à l'engagement pose
	 * l'empreinte sur la facture reçue, sur la facture de vente ou sur la vente sans facture (`preaccounting\ImportLib`),
	 * et passe une écriture par compte sous elle. Une facture reçue ne prend que les lignes des périodes qu'elle
	 * reporte : une ligne sans période, ou finie à la clôture, reste sur l'écriture de son compte. Une vente, une vente
	 * d'abonnement et une souscription se reportent sur tout leur produit. Une candidate décochée ne reporte rien et ne
	 * prend rien. Un report de la clôture précédente vit sur une écriture d'un exercice passé, qu'aucune ligne ne peut
	 * choisir.
	 *
	 * @return array<string, ?array<string, float>>
	 */
	private static function getAccountsTaken(array $candidates): array {

		$accountsTaken = [];

		foreach($candidates as $candidate) {

			if($candidate['isChecked'] === FALSE) {
				continue;
			}

			[$hashes, $accounts] = match($candidate['source']) {
				self::SOURCE_INVOICING => [[$candidate['eInvoicing']['accountingHash']], self::getAccountsFromPeriods(array_map(fn(array $period) => ['accounts' => $period['accountsTotal']], $candidate['periods']))],
				self::SOURCE_SALE, self::SOURCE_SUBSCRIPTION, self::SOURCE_PASS => [self::getSaleHashes($candidate['eSale']), NULL],
				self::SOURCE_DEFERRAL, self::SOURCE_MANUAL => [[], []],
			};

			foreach(array_filter($hashes) as $hash) {

				if(array_key_exists($hash, $accountsTaken) === FALSE) {
					$accountsTaken[$hash] = $accounts;
				} else if($accountsTaken[$hash] !== NULL) {

					if($accounts === NULL) {
						$accountsTaken[$hash] = NULL;
					} else {
						foreach($accounts as $accountNumber => $amount) {
							$accountsTaken[$hash][$accountNumber] = round(($accountsTaken[$hash][$accountNumber] ?? 0.0) + $amount, 2);
						}
					}

				}

			}

		}

		return $accountsTaken;

	}

	/** Le hors taxes que les candidates cochées laissent sur une écriture, celui d'un avoir compris (`getAccountsTaken()`) */
	private static function getOperationBase(\journal\Operation $eOperation, array $accountsTaken): float {

		if(array_key_exists($eOperation['hash'], $accountsTaken) === FALSE) {
			return $eOperation['amount'];
		}

		if($accountsTaken[$eOperation['hash']] === NULL) {
			return 0.0;
		}

		return max(0.0, round($eOperation['amount'] - abs($accountsTaken[$eOperation['hash']][$eOperation['accountLabel']] ?? 0.0), 2));

	}

	private static function getSaleHashes(\selling\Sale $eSale): array {

		return [$eSale['accountingHash'], $eSale['invoice']->empty() ? NULL : $eSale['invoice']['accountingHash']];

	}

	/**
	 * Une candidate saisie, ou relue de son report : l'écriture d'origine donne le tiers, la pièce, le
	 * hors taxes et le compte, la ligne sa période et sa part. Le signe est celui de l'écriture pour
	 * sa famille, un avoir choisi comme origine se reporte en négatif.
	 */
	private static function getManualCandidate(int $index, string $family, \journal\Operation $eOperation, string $startDate, string $endDate, float $amount): array {

		$sign = self::getSign($eOperation, $family);

		$candidate = [
			'family' => $family,
			'source' => self::SOURCE_MANUAL,
			'id' => $index,
			'eInvoicing' => new \invoicing\Invoicing(),
			'eSale' => new \selling\Sale(),
			'eDeferral' => new \journal\Deferral(),
			'eOperation' => $eOperation,
			'name' => $eOperation['thirdParty']->empty() ? '' : $eOperation['thirdParty']['name'],
			'document' => ($eOperation['document'] === NULL or $eOperation['document'] === '') ? $eOperation['description'] : $eOperation['document'],
			'documentDate' => $eOperation['documentDate'] ?? $eOperation['date'],
			'deliveredAt' => NULL,
			'periodStartDate' => $startDate,
			'periodEndDate' => $endDate,
			'daysDeferred' => NULL,
			'daysTotal' => NULL,
			'periods' => NULL,
			'amountTotal' => round($eOperation['amount'] * $sign, 2),
			'amountExcludingVat' => round($amount * $sign, 2),
			'accounts' => [$eOperation['accountLabel'] => round($amount * $sign, 2)],
			'isChecked' => TRUE,
			'isNew' => FALSE,
		];

		$candidate['key'] = self::getKey($candidate);

		return $candidate;

	}

	/**
	 * Passe le groupe de la sélection et en garde la mémoire : les reports de l'exercice sont retirés,
	 * le groupe est écrit ou remplacé par `ReconciliationLib::writeEntry()`, puis un report est posé
	 * par compte reporté, sur la ligne de charge ou de produit du groupe pour une pièce, sur
	 * l'écriture d'origine pour une ligne saisie. Chaque report passe par `build()` : les invariants du
	 * module valent aussi pour ce que la clôture écrit elle-même.
	 *
	 * `$entry` est ce que `getEntryLines()` rend : une écriture garde la candidate et la période de la ligne qui l'a
	 * produite, `ReconciliationLib::writeEntry()` rendant chacune sous l'index de sa ligne.
	 */
	public static function writeEntry(FinancialYear $eFinancialYear, Reconciliation $eReconciliation, array $selected, array $entry, string $description): void {

		\journal\Deferral::model()->beginTransaction();

		\journal\DeferralLib::deleteByFinancialYear($eFinancialYear);

		$cOperationCreated = ReconciliationLib::writeEntry($eFinancialYear, $eReconciliation, $entry, $description);

		// Chaque écriture revient à la candidate dont la ligne l'a produite, jamais à sa pièce : deux reports relus
		// d'une même facture partagent son numéro
		$operationsByCandidate = array_fill_keys(array_column($selected, 'key'), []);

		foreach($cOperationCreated as $index => $eOperation) {
			$operationsByCandidate[$entry[$index]['candidate']][] = [$eOperation, [$entry[$index]['periodStartDate'], $entry[$index]['periodEndDate']]];
		}

		foreach($selected as $candidate) {

			if(array_key_exists('', $candidate['accounts'])) {
				continue;
			}

			foreach(self::getDeferralsToWrite($candidate, $operationsByCandidate[$candidate['key']], $eFinancialYear) as $eDeferral) {
				\journal\DeferralLib::create($eDeferral);
			}

		}

		\journal\Deferral::model()->commit();

	}

	/**
	 * Les reports d'une candidate, un par écriture de charge ou de produit de ses lignes. La période est celle de la
	 * ligne qui a produit l'écriture quand elle en porte une (une facture reçue à plusieurs périodes), sinon
	 * celle de la pièce, ou le jour de sa livraison : le report de l'exercice suivant se compte sur la période de sa
	 * propre part (`getRemainders()`). Une souscription n'a ni l'une ni l'autre, son report est daté du lendemain de la
	 * clôture : `journal\Deferral` l'accepte, et `getRemainders()` ne le relit pas, la souscription se proposant de
	 * nouveau par sa pièce (`getPasses()`).
	 *
	 * @param list<array{0: \journal\Operation, 1: array{0: ?string, 1: ?string}}> $operations les écritures que les lignes de la candidate ont produites, chacune avec la période de sa ligne
	 */
	private static function getDeferralsToWrite(array $candidate, array $operations, FinancialYear $eFinancialYear): array {

		$nextDay = date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day'));

		$values = [
			'type' => self::getType($candidate['family']),
			'financialYear' => $eFinancialYear['id'],
			'status' => \journal\Deferral::RECORDED,
		];

		$period = ($candidate['source'] === self::SOURCE_PASS) ?
			[$nextDay, $nextDay] :
			[$candidate['periodStartDate'] ?? $candidate['deliveredAt'], $candidate['periodEndDate'] ?? $candidate['deliveredAt']];

		if($candidate['source'] === self::SOURCE_MANUAL) {

			$deferrals = [$candidate['eOperation']['id'] => [abs($candidate['amountExcludingVat']), $period]];

		} else {

			$deferrals = [];

			foreach($operations as [$eOperation, $periodLine]) {

				// Le 486 contre la charge, le 487 contre le produit (`getAccountsOfFamily()`) : ni la contrepartie, ni un
				// compte d'une autre classe
				if(self::isAccountOfFamily($eOperation['accountLabel'], $candidate['family']) === FALSE) {
					continue;
				}

				$deferrals[$eOperation['id']] = [$eOperation['amount'], ($periodLine[0] === NULL) ? $period : $periodLine];

			}

		}

		$cDeferral = [];

		foreach($deferrals as $operationId => [$amount, [$startDate, $endDate]]) {

			$fw = new \FailWatch();

			$eDeferral = new \journal\Deferral();
			$eDeferral->build(\journal\DeferralLib::getPropertiesCreate(), $values + ['operation' => $operationId, 'amount' => $amount, 'startDate' => $startDate, 'endDate' => $endDate]);

			$fw->validate();

			$cDeferral[] = $eDeferral;

		}

		return $cDeferral;

	}

	/** Le total d'un côté d'une écriture équilibrée : ce qu'elle reporte. */
	private static function sumDebit(array $lines): float {

		$sum = 0.0;

		foreach($lines as $line) {
			if($line['type'] === \journal\Operation::DEBIT) {
				$sum = round($sum + $line['amount'], 2);
			}
		}

		return $sum;

	}

	/** La naissance de la pièce, ce qui dit si elle est apparue après le groupe passé ; un report ou une ligne saisie n'en ont pas. */
	private static function getCreatedAt(array $candidate): ?string {

		return match($candidate['source']) {
			self::SOURCE_INVOICING => $candidate['eInvoicing']['createdAt'],
			self::SOURCE_SALE, self::SOURCE_SUBSCRIPTION => $candidate['eSale']['invoice']['createdAt'],
			// Une souscription sans facture est sa propre pièce
			self::SOURCE_PASS => $candidate['eSale']['invoice']->empty() ? $candidate['eSale']['createdAt'] : $candidate['eSale']['invoice']['createdAt'],
			self::SOURCE_DEFERRAL, self::SOURCE_MANUAL => NULL,
		};

	}

	private static function getOppositeType(string $type): string {

		return match($type) {
			\journal\Operation::DEBIT => \journal\Operation::CREDIT,
			\journal\Operation::CREDIT => \journal\Operation::DEBIT,
		};

	}

	/**
	 * Les jours de la période qui tombent après l'exercice, et ceux de la période entière, bornes
	 * comprises. Une période commencée après la clôture est entière à reporter.
	 *
	 * Le prorata en jours est un choix sans texte, défendable : aucun texte ne fixe l'unité de la mesure. La
	 * prestation se prend au fur et à mesure de son exécution (CGI art. 38, 2 bis, a), étalée sur la durée de sa
	 * réalisation (note sous PCG 323-9), et pour un accès ou une location le temps écoulé mesure cette exécution,
	 * dont le jour est l'unité la plus fine. Il ne vaut pas pour une prestation mesurée autrement, comme les
	 * livraisons d'une souscription, que `getPasses()` compte par livraison.
	 */
	private static function getDays(FinancialYear $eFinancialYear, string $periodStartDate, string $periodEndDate): array {

		$daysTotal = (int)round((strtotime($periodEndDate) - strtotime($periodStartDate)) / 86400) + 1;

		$startDeferred = max(date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day')), $periodStartDate);

		$daysDeferred = (int)round((strtotime($periodEndDate) - strtotime($startDeferred)) / 86400) + 1;

		return [$daysDeferred, $daysTotal];

	}

	/** Les comptes d'une répartition, tous taux confondus, hors taxes : à l'engagement sans règlement, elle ne porte qu'une part, entière. */
	private static function getAccountsFromRatio(\preaccounting\RatioTransactionLib $ratio): array {

		$accounts = [];

		foreach($ratio->getByVat() as $byVat) {

			foreach(self::getAccountsFromRatioVat($byVat) as $accountNumber => $amount) {
				$accounts[$accountNumber] = round(($accounts[$accountNumber] ?? 0.0) + $amount, 2);
			}

		}

		return $accounts;

	}

	// Les comptes d'un taux d'une répartition, hors taxes
	private static function getAccountsFromRatioVat(array $byVat): array {

		$accounts = [];

		foreach($byVat['splitByPayments'] as $byPayment) {

			foreach($byPayment['splitByAccounts'] as $byAccount) {

				// Le numéro complet, comme l'import l'écrit (`FecLib`) ; une ligne sans compte reste sans compte.
				$accountNumber = ((string)$byAccount['account'] === '') ? '' : \account\AccountLabelLib::pad((string)$byAccount['account']);

				$accounts[$accountNumber] = round(($accounts[$accountNumber] ?? 0.0) + $byAccount['amountExcludingVat'], 2);

			}

		}

		return $accounts;

	}

	/**
	 * Une répartition découpée par période (`splitPeriods`), tous taux confondus, hors taxes : par clé de période, ses
	 * bornes et ses comptes, nulles pour une part sans période. Seuls restent les comptes de `$accountsKept`, ceux que
	 * la candidate reporte.
	 *
	 * @return array<string, array{startDate: ?string, endDate: ?string, accounts: array<string, float>}>
	 */
	private static function getPeriodsFromRatio(\preaccounting\RatioTransactionLib $ratio, array $accountsKept): array {

		$periods = [];

		foreach($ratio->getByVat() as $byVat) {

			foreach($byVat['splitByPayments'] as $byPayment) {

				foreach($byPayment['splitByAccounts'] as $byAccount) {

					// Le numéro complet, comme `getAccountsFromRatioVat()`
					$accountNumber = ((string)$byAccount['account'] === '') ? '' : \account\AccountLabelLib::pad((string)$byAccount['account']);

					if(array_key_exists($accountNumber, $accountsKept) === FALSE) {
						continue;
					}

					foreach($byAccount['periods'] as $key => $period) {
						$periods[$key] ??= ['startDate' => $period['startDate'], 'endDate' => $period['endDate'], 'accounts' => []];
						$periods[$key]['accounts'][$accountNumber] = round(($periods[$key]['accounts'][$accountNumber] ?? 0.0) + $period['amountExcludingVat'], 2);
					}

				}

			}

		}

		return $periods;

	}

	/**
	 * Les périodes d'une facture reçue qui finissent après l'exercice, dans l'ordre de leurs dates, chacune avec ses
	 * jours, son hors taxes, sa part au prorata des jours et ses comptes ramenés à cette part. Une part sans période ne
	 * se reporte pas, et une période finie à la clôture ou dont la part est nulle n'a rien à reporter : une facture sans
	 * autre période n'est pas proposée.
	 */
	private static function getPeriodsDeferred(FinancialYear $eFinancialYear, array $periods): array {

		$periodsDeferred = [];

		foreach($periods as $period) {

			if($period['startDate'] === NULL or $period['endDate'] <= $eFinancialYear['endDate']) {
				continue;
			}

			[$daysDeferred, $daysTotal] = self::getDays($eFinancialYear, $period['startDate'], $period['endDate']);

			$amountTotal = self::sum($period['accounts']);
			$amountExcludingVat = round($amountTotal * $daysDeferred / $daysTotal, 2);

			// Des lignes qui s'annulent sur la période, ou une part qui s'arrondit à rien, n'ont rien à reporter
			if($amountExcludingVat === 0.0) {
				continue;
			}

			$accounts = self::fitAccounts($period['accounts'], $amountExcludingVat);

			$periodsDeferred[] = [
				'periodStartDate' => $period['startDate'],
				'periodEndDate' => $period['endDate'],
				'daysDeferred' => $daysDeferred,
				'daysTotal' => $daysTotal,
				'amountTotal' => $amountTotal,
				'amountExcludingVat' => $amountExcludingVat,
				'accounts' => $accounts,
				'accountsTotal' => $period['accounts'],
			];

		}

		usort($periodsDeferred, fn(array $periodA, array $periodB) => [$periodA['periodStartDate'], $periodA['periodEndDate']] <=> [$periodB['periodStartDate'], $periodB['periodEndDate']]);

		return $periodsDeferred;

	}

	/** Les comptes des périodes réunis : la part de chaque compte, toutes périodes confondues. */
	private static function getAccountsFromPeriods(array $periods): array {

		$accounts = [];

		foreach($periods as $period) {
			foreach($period['accounts'] as $accountNumber => $amount) {
				$accounts[$accountNumber] = round(($accounts[$accountNumber] ?? 0.0) + $amount, 2);
			}
		}

		return $accounts;

	}

	private static function sum(array $accounts): float {

		return round(array_sum($accounts), 2);

	}

	/**
	 * Les comptes de la classe de la famille, et une part sans compte, que l'écran montre pour qu'elle se saisisse. Le 486
	 * se débite « par le crédit des comptes de charges intéressés » (PCG 1214-48), que la classe 6 regroupe, et le 487 se
	 * crédite par le débit des comptes de produits, la classe 7. Un bien porté en classe 2 se consomme par son
	 * amortissement : le reporter aussi le retirerait deux fois du résultat de l'exercice suivant. Le compte que la
	 * structure a choisi décide : une licence portée en 651 se reporte, la même portée en classe 2 s'amortit.
	 */
	private static function getAccountsOfFamily(array $accounts, string $family): array {

		return array_filter($accounts, fn(int|string $accountNumber) => (
			$accountNumber === '' or
			self::isAccountOfFamily((string)$accountNumber, $family)
		), ARRAY_FILTER_USE_KEY);

	}

	/** Le compte est de la classe de la famille : 6 pour une charge, 7 pour un produit (`getAccountsOfFamily()`). */
	private static function isAccountOfFamily(string $accountNumber, string $family): bool {

		return match($family) {
			self::FAMILY_CHARGE => \account\AccountLabelLib::isChargeClass($accountNumber),
			self::FAMILY_PRODUCT => \account\AccountLabelLib::isProductClass($accountNumber),
		};

	}

	/**
	 * Les comptes d'une souscription ramenés à la part reportée de chaque taux, `$byRate`, et réunis : le report d'un
	 * taux ne passe pas sur les comptes d'un autre. Une part plafonnée en trésorerie, `$amountExcludingVat` sous la
	 * somme des taux, se répartit sur eux à leur prorata, le dernier prenant le reste. Un taux que la vente ne porte pas
	 * ramène tous les comptes ensemble, comme `fitAccounts()`.
	 */
	private static function fitAccountsByRate(\preaccounting\RatioTransactionLib $ratio, array $byRate, float $amountExcludingVat): array {

		$accountsByRate = [];

		foreach($ratio->getByVat() as $rate => $byVat) {
			$accountsByRate[(string)$rate] = self::getAccountsFromRatioVat($byVat);
		}

		if(array_diff(array_map(strval(...), array_keys($byRate)), array_map(strval(...), array_keys($accountsByRate))) !== []) {
			return self::fitAccounts(self::getAccountsFromRatio($ratio), $amountExcludingVat);
		}

		$total = round(array_sum($byRate), 2);
		$last = array_key_last($byRate);
		$rest = $amountExcludingVat;
		$accounts = [];

		foreach($byRate as $rate => $amountRate) {

			$amount = ($rate === $last or $total === 0.0) ? $rest : round($amountRate * $amountExcludingVat / $total, 2);
			$rest = round($rest - $amount, 2);

			foreach(self::fitAccounts($accountsByRate[(string)$rate], $amount) as $accountNumber => $amountAccount) {
				$accounts[$accountNumber] = round(($accounts[$accountNumber] ?? 0.0) + $amountAccount, 2);
			}

		}

		return $accounts;

	}

	/** Les comptes ramenés à la part reportée, au prorata de ce qu'ils portaient, le dernier prenant le reste pour que la somme tombe juste. */
	private static function fitAccounts(array $accounts, float $amountExcludingVat): array {

		$total = self::sum($accounts);

		if($accounts === [] or $total === 0.0) {
			return $accounts;
		}

		$lastAccountNumber = array_key_last($accounts);
		$fitted = 0.0;

		foreach($accounts as $accountNumber => $amount) {

			if($accountNumber === $lastAccountNumber) {
				$accounts[$accountNumber] = round($amountExcludingVat - $fitted, 2);
			} else {
				$accounts[$accountNumber] = round($amount * $amountExcludingVat / $total, 2);
				$fitted = round($fitted + $accounts[$accountNumber], 2);
			}

		}

		return $accounts;

	}

	/** Un avoir vaut en négatif sur chacun de ses montants, ceux de ses périodes compris. */
	private static function sign(array $candidate, int $sign): array {

		if($sign === 1) {
			return $candidate;
		}

		$candidate = self::negate($candidate);

		foreach($candidate['periods'] as $index => $period) {
			$candidate['periods'][$index] = self::negate($period);
		}

		return $candidate;

	}

	private static function negate(array $values): array {

		foreach(['amountTotal', 'amountExcludingVat'] as $property) {
			$values[$property] = round(-$values[$property], 2);
		}

		foreach($values['accounts'] as $accountNumber => $amount) {
			$values['accounts'][$accountNumber] = round(-$amount, 2);
		}

		return $values;

	}

}
?>
