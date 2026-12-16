<?php
namespace vat;

/**
 * Calculs du bloc "TVA brute"
 */
class RawLib {

	/**
	 * Acomptes de TVA versés sur la période, en positif.
	 *
	 * Un acompte versé est une créance sur l'État : il se passe au DÉBIT du 44581. La somme est donc
	 * orientée débit, comme celle de VatLib::getForCheck() sur le même compte. Orientée crédit, elle
	 * rendait un montant négatif que l'écriture de liquidation écartait par son garde « > 0 » : le
	 * 44581 n'était jamais soldé sur une déclaration annuelle, et l'ajustement 658/758 partait faux.
	 */
	public static function deposit(\Search $search, int $precision): float {

		return round(
			\journal\OperationLib::applySearch($search)
				->select([
				'amount' => new \Sql('SUM(IF(type = "debit", amount, -1 * amount))', 'float'),
				])
				->whereAccountLabel('LIKE', \account\AccountSetting::VAT_DEPOSIT_CLASS.'%')
				->get()['amount'] ?? 0.0,
			$precision
		);

	}

	public static function dueTaxIntracom(\Search $search, int $precision): float {

		return round(
			\journal\OperationLib::applySearch($search)
				->select([
				'amount' => new \Sql('SUM(IF(type = "credit", amount, -1 * amount))', 'float'),
				])
				->whereAccountLabel('LIKE', \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS.'%')
				->get()['amount'] ?? 0.0,
			$precision
		);

	}

	public static function deductibleTaxIntracom(\Search $search, int $precision): float {

		return round(
			\journal\OperationLib::applySearch($search)
				->select([
				'amount' => new \Sql('SUM(IF(type = "debit", amount, -1 * amount))', 'float'),
				])
				->whereAccountLabel('LIKE', \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS.'%')
				->get()['amount'] ?? 0.0,
			$precision
		);

	}

	public static function exportations(\Search $search, int $precision): float {

		return round(
			\journal\OperationLib::applySearch($search)
				->select([
				'amount' => new \Sql('SUM(IF(type = "credit", amount, -1 * amount))', 'float'),
				])
				->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'%')
				->whereVatRule(\journal\Operation::VAT_0_EXPORT)
				->get()['amount'] ?? 0.0,
			$precision
		);

	}

	public static function intracom(\Search $search, int $precision): float {

		return round(
			\journal\OperationLib::applySearch($search)
				->select([
				'amount' => new \Sql('SUM(IF(type = "credit", amount, -1 * amount))', 'float'),
				])
				->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'%')
				->whereVatRule(\journal\Operation::VAT_0_INTRACOM)
				->get()['amount'] ?? 0.0,
			$precision
		);

	}

	/**
	 * Base HT des opérations autoliquidées, ventilée entre biens et prestations de services.
	 *
	 * Les deux ne se déclarent pas sur la même ligne : acquisition intracommunautaire de biens
	 * (CGI, art. 256 bis) contre achat de prestations auprès d'un assujetti non établi en France
	 * (art. 283-2). La nature se déduit du compte de charge, selon le plan comptable.
	 *
	 * Les immobilisations (classe 2) sont incluses : une immobilisation acquise dans l'Union est
	 * une acquisition intracommunautaire au même titre qu'un achat stocké. Les contreparties de TVA
	 * (445662 / 4452) sont en classe 4, donc hors de ce périmètre.
	 *
	 * Ventilée aussi par taux, comme la taxe : la CA3 déclare ces bases dans la ligne du taux, en
	 * plus de la ligne qui les recense au cadre A.
	 *
	 * @return array{goods: array<string, float>, services: array<string, float>}
	 */
	public static function intracomAcquisitionByNature(\Search $search, \structure\Structure $eStructure, string $plan, int $precision): array {

		$cOperation = \journal\OperationLib::applySearch($search)
			->select([
				'accountLabel', 'vatRate',
				'amount' => new \Sql('SUM(IF(type = "debit", amount, -1 * amount))', 'float'),
			])
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::CHARGE_ACCOUNT_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_GENERAL_CLASS.'%'),
			)
			->whereVatRule(\journal\Operation::VAT_AUTO_LIQUIDATION)
			->group(['accountLabel', 'vatRate'])
			->getCollection();

		$split = ['goods' => [], 'services' => []];

		foreach($cOperation as $eOperation) {

			$nature = \account\AccountLabelLib::isService($eOperation['accountLabel'], $plan) ? 'services' : 'goods';
			$vatRate = (string)VatLib::getClosestVatRate($eStructure, $eOperation['vatRate']);

			$split[$nature][$vatRate] = round(($split[$nature][$vatRate] ?? 0) + $eOperation['amount'], $precision);

		}

		return $split;

	}

	/**
	 * TVA due sur autoliquidation (4452), ventilée entre biens et prestations.
	 *
	 * La ligne de TVA ne porte pas elle-même la nature de l'opération : on la lit sur l'écriture de
	 * charge à laquelle elle est rattachée.
	 *
	 * Ventilée aussi par taux : les formulaires dépourvus de ligne pour les acquisitions de biens
	 * (CA3, 3517-S) doivent reporter cette part-là dans la ligne du taux correspondant.
	 *
	 * @return array{goods: array<string, float>, services: array<string, float>}
	 */
	public static function dueTaxIntracomByNature(\Search $search, \structure\Structure $eStructure, string $plan, int $precision): array {

		$cOperation = \journal\OperationLib::applySearch($search)
			->select([
				'amount', 'type',
				'operation' => ['accountLabel', 'vatRate'],
			])
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS.'%')
			->whereOperation('!=', NULL)
			->getCollection();

		$split = ['goods' => [], 'services' => []];

		foreach($cOperation as $eOperation) {

			$accountLabel = $eOperation['operation']['accountLabel'] ?? NULL;

			if($accountLabel === NULL) {
				continue;
			}

			$nature = \account\AccountLabelLib::isService($accountLabel, $plan) ? 'services' : 'goods';
			$vatRate = (string)VatLib::getClosestVatRate($eStructure, $eOperation['operation']['vatRate']);

			$amount = ($eOperation['type'] === \journal\Operation::CREDIT ? 1 : -1) * $eOperation['amount'];

			$split[$nature][$vatRate] = round(($split[$nature][$vatRate] ?? 0) + $amount, $precision);

		}

		return $split;

	}

	/**
	 * Case 0033 — « Autres opérations non imposables » (E2 sur la CA3, ligne 03 sur le 3517-S,
	 * ligne 02 sur le 3517-AGR) : les ventes exonérées, commune aux trois formulaires.
	 *
	 * Le code de case est partagé, la règle ne l'est pas : chaque formulaire a sa notice, et seule
	 * celle du 3517-AGR y fait entrer les subventions (nonTaxableSubsidies(), que Ca12a_2025Lib ajoute).
	 * La notice du 3517-S (n° 5424, millésime 2025) énumère la ligne 03 sans les citer. Celle de la
	 * CA3 (n° 5426, millésime 2026) finit sa liste de la ligne E2 par « les autres opérations non
	 * imposables », sans dire si une subvention hors champ en est : aucune n'y entre tant qu'un texte
	 * ne le dit pas.
	 */
	public static function otherNonTaxable(\Search $search, int $precision): float {

		return round(
			\journal\OperationLib::applySearch($search)
				->select([
				'amount' => new \Sql('SUM(IF(type = "credit", amount, -1 * amount))', 'float'),
				])
				->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'%')
				->whereVatRule(\journal\Operation::VAT_0)
				// Le produit d'une pièce de régularisation corrige une vente déjà déclarée
				->where('NOT '.VatLib::getRegularizationPieceSql())
				->get()['amount'] ?? 0.0,
			$precision
		);

	}

	/**
	 * Primes et aides de la ligne 02 du 3517-AGR, que la notice de ce formulaire (n° 5406,
	 * millésime 2025) y fait entrer : « Indiquez les opérations exonérées de TVA constituant votre
	 * chiffre d'affaires autres que les exportations ou les livraisons intracommunautaires,
	 * notamment les primes et aides diverses ».
	 *
	 * Une subvention n'entre dans la base taxable que liée au prix d'une opération (article 266 du
	 * CGI, 1, a : « y compris les subventions directement liées au prix de ces opérations ») : en
	 * règle taxée, elle se déclare avec cette opération et reste dehors. Sans ce lien elle est hors
	 * champ, qu'elle porte la règle exonérée, hors champ ou aucune règle, la saisie ne la posant pas
	 * toujours sur une subvention.
	 *
	 * Deux exclusions sont déduites, sans texte lu qui les fonde : la règle hors chiffre d'affaires,
	 * et le 747, qui étale une subvention d'investissement plutôt qu'il ne constate une aide de l'exercice.
	 */
	public static function nonTaxableSubsidies(\Search $search, int $precision): float {

		return self::subsidies($search, $precision)
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS.'%')
			->get()['amount'] ?? 0.0;

	}

	/**
	 * Les subventions hors champ que le formulaire écarte de la case 0033 sans qu'un texte lu fonde
	 * l'exclusion : la déclaration les montre, compte et montant, pour que la structure tranche.
	 * Le 747 sur le 3517-AGR, tout le 74 sur la CA3, dont la ligne E2 ne dit pas si une subvention
	 * hors champ en est. Le 3517-S n'en a pas : sa notice ferme la liste de la ligne 03.
	 *
	 * @return array<string, float> Montant écarté par compte, nul exclu
	 */
	public static function getUnverifiedSubsidies(?string $cerfa, \Search $search, int $precision): array {

		$investmentGrant = round(
			self::subsidies($search, $precision)
				->whereAccountLabel('LIKE', \account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS.'%')
				->get()['amount'] ?? 0.0,
			$precision
		);

		$amounts = match($cerfa) {
			Declaration::CA12A => [\account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS => $investmentGrant],
			Declaration::CA3 => [(string)\account\AccountSetting::PRODUCT_SUBVENTION_ACCOUNT_CLASS => round(self::nonTaxableSubsidies($search, $precision) + $investmentGrant, $precision)],
			Declaration::CA12, NULL => [],
		};

		return array_filter($amounts, fn(float $amount) => $amount !== 0.0);

	}

	/**
	 * Les primes et aides de la ligne 02 du 3517-AGR passées contre un compte de subvention ou de produit
	 * à recevoir, et non contre leur versement : une aide constatée à recevoir à la clôture, ou l'extourne
	 * à l'ouverture de celle de l'exercice précédent. La ligne 02 les compte l'année de leur écriture
	 * (nonTaxableSubsidies()), et aucun texte lu ne dit si une aide s'y porte l'année où elle est
	 * comptabilisée ou celle où elle est versée (BOI-TVA-SECT-80-30-30, BOI-TVA-SECT-80-30-20-10,
	 * BOI-TVA-SECT-80-30-60-10, BOI-TVA-DECLA-20-20, article 298 bis du CGI, notice n° 5406, lus le
	 * 15/11/2026) : la déclaration les montre, une par écriture, pour que la structure tranche.
	 *
	 * Le critère est la contrepartie, et non l'absence de banque dans la pièce : une aide versée sur le
	 * compte de l'exploitant (108) ou compensée avec des cotisations (646) est un versement. Les comptes
	 * de contrepartie sont ceux du plan de comptes de l'article 1121-1 du règlement ANC n° 2014-03,
	 * version 2025 : 441 (État - Subventions et aides à recevoir), 4482 (État - Produits à recevoir) et
	 * 467 (Divers comptes débiteurs et produits à recevoir), dont le libellé couvre aussi des débiteurs
	 * qui ne sont pas des produits à recevoir. Le plan d'avant 2025 n'a pas été lu : un compte qu'il
	 * propose seul n'est pas reconnu. Une pièce qui porte à la fois l'aide, sa créance et sa banque est
	 * montrée comme non versée.
	 */
	public static function getSubsidiesToReceive(\Search $search, int $precision): \Collection {

		$accounts = [
			\account\AccountSetting::THIRD_ACCOUNT_GRANT_TO_GET_CLASS,
			\account\AccountSetting::STATE_PRODUCT_TO_RECEIVE_CLASS,
			\account\AccountSetting::OTHER_DEBTOR_CLASS,
		];

		return self::subsidyOperations($search)
			->select([
				'id', 'date', 'accountLabel',
				'amount' => new \Sql('ROUND(IF(type = "credit", amount, -1 * amount), '.$precision.')', 'float'),
			])
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS.'%')
			->where(new \journal\OperationModel()
				->where('s1.hash', new \Sql('m1.hash'))
				->or(...array_map(fn(string $account) => fn() => $this->whereAccountLabel('LIKE', $account.'%'), $accounts))
				->existsSql())
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Ce que la ligne des livraisons à soi-même liste sous elle (`getWithdrawals()`), avec la forme qui en choisit le
	 * texte : l'entreprise individuelle a sa dispense, la société non (BOI-TVA-CHAMP-10-20-20-20200826, § 110), et le
	 * GAEC reste entre les deux (code rural et de la pêche maritime, art. L. 323-13). La CA3
	 * n'a pas de ligne dédiée, et le livre des recettes n'est pas relu pour ce cas : rien à lister.
	 *
	 * @return array{isIndividual: bool, isGaec: bool, pieces: array}
	 */
	public static function getWithdrawalsForCerfa(?string $cerfa, \financialYear\FinancialYear $eFinancialYear, \Search $search): array {

		return [
			'isIndividual' => $eFinancialYear->isIndividual(),
			'isGaec' => $eFinancialYear->isGaec(),
			'pieces' => match($cerfa) {
				Declaration::CA12A, Declaration::CA12 => $eFinancialYear->isCashReceipts() ? [] : self::getWithdrawals($search),
				Declaration::CA3, NULL => [],
			},
		];

	}

	/**
	 * Les pièces qui peuvent être un prélèvement de l'exploitant ou d'un associé, que la ligne des livraisons à soi-même
	 * du 3517-AGR (ligne 11) et du 3517-S (ligne 12) ne compte pas : l'écran les liste sous cette ligne, sans rien
	 * déplacer. Le prélèvement d'un bien de l'entreprise pour des besoins privés est assimilé à une livraison (CGI,
	 * art. 257, II, 1, 1°), imposable seulement si ce bien ou ce qui a servi à le produire a ouvert droit à déduction
	 * (CGI, annexe II, art. 173), sur son prix d'achat ou, à défaut, son prix de revient (CGI, art. 266, 1, c ;
	 * BOI-TVA-BASE-10-20-50-20120912, § 20 et § 30). Le chef d'une entreprise individuelle en est dispensé pour ses
	 * besoins privés normaux et ceux de sa famille à charge (BOI-TVA-CHAMP-10-20-20-20200826, § 110 ;
	 * BOI-TVA-SECT-80-30-10-20220629, § 300), la TVA déduite étant alors à reverser (BOI-TVA-DED-60-30-20200826, § 60 et
	 * § 140), mais pas pour la nourriture de son personnel (BOI-TVA-SECT-80-30-10-20220629, § 310).
	 *
	 * Le motif : une pièce dont tous les débits sont au compte de l'exploitant (108) ou à un compte courant d'associé
	 * (455), et tous les crédits à un compte de produits 70, 72 (726 compris) ou 73, ou de TVA collectée, hors valeurs
	 * d'autoconsommation écrites par l'outil de clôture, que la ligne compte déjà (`getSelfConsumptionSql()`). Un autre
	 * débit ou un crédit de trésorerie fait du 108 ou du 455 un moyen de règlement parmi d'autres : la pièce est une
	 * vente encaissée, et reste dehors. Le motif ne distingue pas un prélèvement d'une vente encaissée en entier par
	 * l'exploitant ou un associé, que rien dans l'écriture ne sépare : c'est pourquoi l'écran avertit au lieu de calculer.
	 *
	 * Axes écartés. La CA3 n'a pas de ligne dédiée (la base va en A2 et la taxe dans la ligne de son taux, notice
	 * 3310-CA3-SD), et son formulaire n'est pas relu pour ce cas : `getWithdrawalsForCerfa()` ne l'appelle pas pour elle. Le livre des
	 * recettes non plus : ses quelques débits au 108 ou au 455 relevés en dev le 2026-11-17 sont presque tous des
	 * apports ou des retraits de trésorerie, et sa déclaration n'a pas été relue pour ce cas.
	 *
	 * @return array<int, array{date: string, debit: string[], credit: string[], amount: float, vat: float}> Une ligne par
	 *         pièce, par date ; `amount` est le montant crédité aux comptes de produits, `vat` le solde créditeur du 4457
	 */
	public static function getWithdrawals(\Search $search): array {

		$debitAccounts = [\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS];
		$productAccounts = [
			\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS,
			\account\AccountSetting::CAPITALIZED_PRODUCTION_ACCOUNT_CLASS,
			\account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS,
		];
		$creditAccounts = array_merge($productAccounts, [\account\AccountSetting::VAT_SELL_CLASS_PREFIX]);

		$mOperationOwner = new \journal\OperationModel()
			->whereHash(new \Sql('m1.hash'))
			->whereType(\journal\Operation::DEBIT)
			->or(...array_map(fn($account) => fn() => $this->whereAccountLabel('LIKE', $account.'%'), $debitAccounts));

		$mOperationOtherDebit = new \journal\OperationModel()
			->whereHash(new \Sql('m1.hash'))
			->whereType(\journal\Operation::DEBIT);

		foreach($debitAccounts as $account) {
			$mOperationOtherDebit->whereAccountLabel('NOT LIKE', $account.'%');
		}

		$mOperationOtherCredit = new \journal\OperationModel()
			->whereHash(new \Sql('m1.hash'))
			->whereType(\journal\Operation::CREDIT);

		foreach($creditAccounts as $account) {
			$mOperationOtherCredit->whereAccountLabel('NOT LIKE', $account.'%');
		}

		$cOperation = \journal\OperationLib::applySearch($search)
			->select([
				'hash',
				'date' => new \Sql('MIN(m1.date)'),
			])
			->whereHash('!=', NULL)
			->whereType(\journal\Operation::CREDIT)
			->or(...array_map(fn($account) => fn() => $this->whereAccountLabel('LIKE', $account.'%'), $productAccounts))
			->where($mOperationOwner->existsSql())
			->where('NOT '.$mOperationOtherDebit->existsSql())
			->where('NOT '.$mOperationOtherCredit->existsSql())
			->where('NOT '.self::getSelfConsumptionSql())
			->group('m1.hash')
			->getCollection();

		if($cOperation->empty()) {
			return [];
		}

		$withdrawals = [];

		foreach($cOperation as $eOperation) {
			$withdrawals[$eOperation['hash']] = ['date' => $eOperation['date'], 'debit' => [], 'credit' => [], 'amount' => 0.0, 'vat' => 0.0];
		}

		$cOperationLine = \journal\Operation::model()
			->select(['hash', 'type', 'accountLabel', 'amount'])
			->whereHash('IN', array_keys($withdrawals))
			->sort(['accountLabel' => SORT_ASC])
			->getCollection();

		foreach($cOperationLine as $eOperationLine) {

			$hash = $eOperationLine['hash'];
			$accountLabel = $eOperationLine['accountLabel'];
			$isCredit = ($eOperationLine['type'] === \journal\Operation::CREDIT);
			$side = $isCredit ? 'credit' : 'debit';

			if(in_array($accountLabel, $withdrawals[$hash][$side], TRUE) === FALSE) {
				$withdrawals[$hash][$side][] = $accountLabel;
			}

			if(str_starts_with($accountLabel, \account\AccountSetting::VAT_SELL_CLASS_PREFIX)) {
				$withdrawals[$hash]['vat'] = round($withdrawals[$hash]['vat'] + ($isCredit ? 1 : -1) * $eOperationLine['amount'], 2);
			} else if($isCredit) {
				$withdrawals[$hash]['amount'] = round($withdrawals[$hash]['amount'] + $eOperationLine['amount'], 2);
			}

		}

		usort($withdrawals, fn(array $a, array $b) => strcmp($a['date'], $b['date']));

		return $withdrawals;

	}

	/**
	 * Les écritures de subvention sans lien avec le prix d'une opération, donc hors champ, que la
	 * saisie les ait posées en règle exonérée, hors champ ou sans règle.
	 */
	private static function subsidies(\Search $search, int $precision): \journal\OperationModel {

		return self::subsidyOperations($search)
			->select([
				'amount' => new \Sql('ROUND(SUM(IF(type = "credit", amount, -1 * amount)), '.$precision.')', 'float'),
			]);

	}

	private static function subsidyOperations(\Search $search): \journal\OperationModel {

		return \journal\OperationLib::applySearch($search)
			->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_SUBVENTION_ACCOUNT_CLASS.'%')
			->or(
				fn() => $this->whereVatRule('IN', [\journal\Operation::VAT_0, \journal\Operation::VAT_HC]),
				fn() => $this->whereVatRule(NULL),
			);

	}

	/**
	 * Case 0037 — « Achats en franchise » (F6 sur la CA3, ligne 01 sur le 3517-S, 00 sur le 3517-AGR).
	 *
	 * ⚠️ Le périmètre est plus large que celui du CERFA. L'achat en franchise y désigne l'achat en
	 * suspension de taxe, sur attestation (CGI, art. 275), alors qu'on ramène ici tous les achats de
	 * classe 60 passés en règle VAT_0 — un achat exonéré ordinaire y entre donc aussi.
	 *
	 * Laissé en l'état volontairement : restreindre demande soit une règle de TVA dédiée à la
	 * suspension, soit de passer la case en saisie, et le choix est doctrinal. En attendant, la case
	 * est pré-remplie et corrigeable, et l'écart avec la comptabilité reste signalé à l'écran.
	 */
	public static function dutyFreePurchase(\Search $search, int $precision): float {

		return round(
			\journal\OperationLib::applySearch($search)
				->select([
				'amount' => new \Sql('SUM(IF(type = "debit", amount, -1 * amount))', 'float'),
				])
				->whereAccountLabel('LIKE', \account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS.'%')
				->whereVatRule(\journal\Operation::VAT_0)
				->get()['amount'] ?? 0.0,
			$precision
		);

	}

	/**
	 * Base HT des cessions d'immobilisations : les écritures du compte de produits de cession (757),
	 * hors retrait d'un bien dans le patrimoine privé, qui se déclare en livraison à soi-même
	 * (`assetWithdrawal()`).
	 *
	 * C'est le compte qui identifie une cession : le produit d'une vente peut se saisir à la main,
	 * depuis l'opération bancaire, sans lien vers la fiche. Seul le retrait se reconnaît à sa fiche,
	 * le panneau Céder écrivant toujours son 757 avec le lien de la sortie (`AssetLib::writeSale()`).
	 */
	public static function assetDisposal(\Search $search, \structure\Structure $eStructure, int $precision): array {

		$byRate = self::getAssetProductByRate($search, $eStructure, $precision, FALSE);

		// La cession dont la TVA attendait revient par sa bascule, dont la pièce de règlement ne porte
		// pas le produit : sa base se déduit de la taxe, par la formule qui l'ajoute à la ligne du taux
		// (`VatLib::getForCheck()`), pour que les formulaires l'en retranchent exactement.
		foreach(self::assetSettlementTaxByRate($search, $eStructure) as $vatRate => $tax) {
			$byRate[$vatRate] = round(($byRate[$vatRate] ?? 0) + round($tax / (float)$vatRate * 100, 2), $precision);
		}

		return $byRate;

	}

	/**
	 * Base HT des retraits d'un bien dans le patrimoine privé passés au journal, ventilée par taux :
	 * le 757 que la sortie rattache à une fiche retirée. Sans pièce au livre des recettes, le retrait
	 * s'y lit sur la fiche (`assetInKindFromSheet()`).
	 *
	 * @return array<string, float>
	 */
	public static function assetWithdrawal(\Search $search, \structure\Structure $eStructure, int $precision): array {

		return self::getAssetProductByRate($search, $eStructure, $precision, TRUE);

	}

	/**
	 * Les 757 d'une sortie, par taux : ceux des retraits taxés, ou tous les autres. Même périmètre que
	 * `VatLib::getTurnoverOperations()`, dont les formulaires retranchent ce total : une cession dont la
	 * TVA attend n'y est pas, elle ne se retranche donc pas.
	 *
	 * @return array<string, float>
	 */
	private static function getAssetProductByRate(\Search $search, \structure\Structure $eStructure, int $precision, bool $withdrawal): array {

		$cOperation = \journal\OperationLib::applySearch($search)
			->select([
				'vatRate',
				'amount' => new \Sql('SUM(IF(type = "credit", amount, -1 * amount))', 'float'),
			])
			->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS.'%')
			->whereVatRule('IN', [\journal\Operation::VAT_STD, \journal\Operation::VAT_STD_COLLECTED])
			->or(
				fn() => $this->whereVatAccountNumber(NULL),
				fn() => $this->whereVatAccountNumber('NOT LIKE', \account\AccountSetting::VAT_SELL_PENDING_CLASS.'%'),
			)
			// Un retrait sans taxe n'est pas une livraison à soi-même (décision 5) : il reste parmi les sorties non taxées
			->where(($withdrawal ? '' : 'NOT ').'('.self::getWithdrawalSql('m1.id').' AND m1.vatRate > 0)')
			->group('vatRate')
			->getCollection();

		$byRate = [];

		foreach($cOperation as $eOperation) {

			$vatRate = (string)VatLib::getClosestVatRate($eStructure, $eOperation['vatRate']);

			$byRate[$vatRate] = round(($byRate[$vatRate] ?? 0) + $eOperation['amount'], $precision);

		}

		return $byRate;

	}

	/**
	 * Le 757 désigné par `$operation` est-il celui d'un retrait ? Il porte le lien DISPOSAL vers sa fiche,
	 * dans la même base : la citation reste dans `structure_<id>`.
	 */
	private static function getWithdrawalSql(string $operation): \Sql {

		return new \journal\OperationAssetModel()
			->whereOperation(new \Sql($operation))
			->whereMode(\journal\OperationAsset::DISPOSAL)
			->whereAsset('IN', new \asset\AssetModel()->select('id')->whereDisposalReason(\asset\Asset::WITHDRAWAL)->getSql('t'))
			->existsSql();

	}

	/**
	 * Base et taxe des apports et des retraits taxés qu'un exercice au livre des recettes n'écrit pas : la
	 * fiche seule, sa valeur d'apport ou sa valeur vénale et son taux (`AssetLib::dispose()`), par motif puis
	 * par taux (décisions 12 et 14). La tenue se lit sur l'exercice qui contient la sortie de chaque fiche, une
	 * déclaration annuelle d'un exercice décalé en couvrant deux.
	 *
	 * @return array<string, array{base: array<string, float>, tax: array<string, float>}>
	 */
	public static function assetInKindFromSheet(\Search $search, \structure\Structure $eStructure, int $precision): array {

		$cAsset = \asset\Asset::model()
			->select(['disposalReason', 'vatRate', 'amountSold'])
			->whereDisposalReason('IN', [\asset\Asset::CONTRIBUTION, \asset\Asset::WITHDRAWAL])
			->whereStatus(\asset\Asset::SOLD)
			->whereVatRate('>', 0)
			->whereEndedDate('>=', $search->get('minDate'))
			->whereEndedDate('<=', $search->get('maxDate'))
			->where(
				new \financialYear\FinancialYearModel()
					->whereAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS)
					->where('s1.startDate <= m1.endedDate')
					->where('s1.endDate >= m1.endedDate')
					->existsSql()
			)
			->getCollection();

		$byReason = [
			\asset\Asset::CONTRIBUTION => ['base' => [], 'tax' => []],
			\asset\Asset::WITHDRAWAL => ['base' => [], 'tax' => []],
		];

		foreach($cAsset as $eAsset) {

			$reason = $eAsset['disposalReason'];
			$vatRate = (string)VatLib::getClosestVatRate($eStructure, $eAsset['vatRate']);

			$byReason[$reason]['base'][$vatRate] = round(($byReason[$reason]['base'][$vatRate] ?? 0) + $eAsset['amountSold'], $precision);
			$byReason[$reason]['tax'][$vatRate] = round(($byReason[$reason]['tax'][$vatRate] ?? 0) + round($eAsset['amountSold'] * $eAsset['vatRate'] / 100, 2), $precision);

		}

		return $byReason;

	}

	/**
	 * TVA antérieurement déduite à reverser qu'un exercice au livre des recettes n'écrit pas : le montant que
	 * la sortie a gardé sur la fiche (`AssetLib::dispose()`). La tenue se lit sur l'exercice qui contient la
	 * sortie de chaque fiche, comme pour `assetInKindFromSheet()` : en comptabilité, la fiche porte le même
	 * montant que l'OD, que `vatReversal()` compte déjà.
	 */
	public static function vatReversalFromSheet(\Search $search, int $precision): float {

		return round(self::getVatReversalSheets($search)->select(['vatReversal'])->getCollection()->sum('vatReversal'), $precision);

	}

	private static function getVatReversalSheets(\Search $search): \asset\AssetModel {

		return \asset\Asset::model()
			->whereVatReversal('!=', NULL)
			->whereEndedDate('>=', $search->get('minDate'))
			->whereEndedDate('<=', $search->get('maxDate'))
			->where(
				new \financialYear\FinancialYearModel()
					->whereAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS)
					->where('s1.startDate <= m1.endedDate')
					->where('s1.endDate >= m1.endedDate')
					->existsSql()
			);

	}

	/**
	 * TVA antérieurement déduite à reverser : les crédits du 44552, qu'ils viennent de la sortie d'une
	 * immobilisation (`AssetLib::writeVatReversal()`), du groupe de la TVA rendue sur l'autoconsommation
	 * (`\financialYear\SelfConsumptionReversalLib::write()`) ou d'une saisie à la main, comme une déduction
	 * opérée à tort (notice 3310-CA3-SD 2026, ligne 15). La liquidation les solde au débit du même compte
	 * (article 1214-44 du règlement ANC n° 2014-03).
	 *
	 * Les crédits seuls : le débit de la liquidation est rattaché à la déclaration, que la recherche relit,
	 * et l'annulerait. Limite connue : une extourne passée au débit du 44552 pendant la période ne vient pas
	 * en déduction de la ligne, qui garde le crédit qu'elle annule.
	 */
	public static function vatReversal(\Search $search, int $precision): float {

		return round(
			self::getVatReversalCredits($search)
				->select(['amount'])
				->getCollection()
				->sum('amount'),
			$precision
		);

	}

	/**
	 * Les crédits du 44552 saisis à la main, sans sortie d'immobilisation ni autoconsommation. Pour une déduction
	 * opérée à tort, la notice de la CA3 demande au cadre de la correspondance la nature de l'erreur, la
	 * déclaration qu'elle entache et le calcul de la correction (notice 3310-CA3-SD 2026, ligne 15) ; celles des
	 * déclarations annuelles ne demandent que la nature de l'erreur, dans une note annexe (notices 3517-S-SD 2025,
	 * ligne 18, et 3517-AGR-SD 2025, ligne 14).
	 */
	public static function getVatReversalEntered(\Search $search): \Collection {

		return self::getVatReversalCredits($search)
			->select(['id', 'date', 'accountNumber', 'accountLabel', 'description', 'amount'])
			->where('NOT '.self::getVatReversalDisposalSql())
			->where('NOT '.self::getVatReversalSelfConsumptionSql())
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/** L'écriture désignée par `m1` est-elle le crédit de la pièce de sortie d'une immobilisation (`AssetLib::writeVatReversal()`) ? */
	private static function getVatReversalDisposalSql(): \Sql {

		return new \journal\OperationAssetModel()
			->whereOperation(new \Sql('m1.id'))
			->whereMode(\journal\OperationAsset::DISPOSAL)
			->existsSql();

	}

	/** L'écriture désignée par `m1` est-elle du groupe de la TVA rendue sur l'autoconsommation (`\financialYear\SelfConsumptionReversalLib::write()`) ? */
	private static function getVatReversalSelfConsumptionSql(): \Sql {

		return new \financialYear\SelfConsumptionReversalModel()
			->whereHash(new \Sql('m1.hash'))
			->existsSql();

	}

	/**
	 * Les crédits de TVA déductible rattachés à leur écriture hors taxe : les avoirs de fournisseurs. Le 3517-AGR
	 * les déclare en TVA antérieurement déduite à reverser, et laisse les lignes 17 et 18 au montant des factures
	 * (notice 3517-AGR-SD 2025, ligne 14). Le crédit de la liquidation, sans écriture hors taxe, n'en est pas un.
	 *
	 * Un avoir daté avant la période est une écriture rattrapée : sa TVA reste dans la ligne des omissions de
	 * déduction, nette des factures rattrapées avec lui (VatLib::getCaughtUpTaxes()), et ne vient pas ici.
	 */
	public static function getDeductibleTaxCredits(\Search $search): \Collection {

		return \journal\OperationLib::applySearch($search)
			->select(['id', 'date', 'accountNumber', 'accountLabel', 'description', 'amount'])
			->whereVatRule('IN', [\journal\Operation::VAT_STD, \journal\Operation::VAT_STD_COLLECTED, \journal\Operation::VAT_STD_DEDUCTIBLE, \journal\Operation::VAT_AUTO_LIQUIDATION])
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::VAT_CREDIT_CLASS.'%')
			->whereType(\journal\Operation::CREDIT)
			->whereOperation('!=', NULL)
			->whereDate('>=', $search->get('minDate'))
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Ce que la ligne de TVA antérieurement déduite à reverser reprend, par origine, une ligne par écriture, fiche ou
	 * ligne de TVA rendue : `date`, `description`, `accountNumber` (NULL pour ce qu'aucune écriture ne porte, au livre
	 * des recettes) et `amount`. Les origines se partagent les crédits du 44552 sans recouvrement, et leur somme est
	 * celle que la déclaration pré-remplit (`getVatReversalContext()`) : le détail affiché et la case ont une seule
	 * source.
	 *
	 * - `credit` : les avoirs de fournisseurs (`getDeductibleTaxCredits()`), que seul le 3517-AGR range ici ;
	 * - `disposal` : le crédit de la pièce de sortie d'une immobilisation, et au livre des recettes la fiche
	 *   (`vatReversalFromSheet()`) ;
	 * - `selfConsumption` : le groupe de la TVA rendue sur l'autoconsommation, et au livre des recettes sa ligne
	 *   (`vatReversalFromSelfConsumption()`) ;
	 * - `entered` : les autres crédits du 44552 (`getVatReversalEntered()`).
	 *
	 * @return array{credit: list<array>, disposal: list<array>, selfConsumption: list<array>, entered: list<array>}
	 */
	public static function getVatReversalDetail(\Search $search): array {

		$operationRows = fn(\Collection $cOperation) => $cOperation->makeArray(fn(\journal\Operation $eOperation) => [
			'date' => $eOperation['date'],
			'description' => $eOperation['description'],
			'accountNumber' => (string)$eOperation['accountNumber'],
			'amount' => (float)$eOperation['amount'],
		]);

		$properties = ['id', 'date', 'accountNumber', 'description', 'amount'];

		$cOperationDisposal = self::getVatReversalCredits($search)
			->select($properties)
			->where(self::getVatReversalDisposalSql())
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$cOperationSelfConsumption = self::getVatReversalCredits($search)
			->select($properties)
			->where('NOT '.self::getVatReversalDisposalSql())
			->where(self::getVatReversalSelfConsumptionSql())
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$cAsset = self::getVatReversalSheets($search)
			->select(['endedDate', 'description', 'vatReversal'])
			->sort(['endedDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$cSelfConsumptionReversal = self::getVatReversalSelfConsumptionLines($search)
			->select(['date', 'amount'])
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		return [
			'credit' => $operationRows(self::getDeductibleTaxCredits($search)),
			'disposal' => array_merge(
				$operationRows($cOperationDisposal),
				$cAsset->makeArray(fn(\asset\Asset $eAsset) => [
					'date' => $eAsset['endedDate'],
					'description' => $eAsset['description'],
					'accountNumber' => NULL,
					'amount' => (float)$eAsset['vatReversal'],
				]),
			),
			'selfConsumption' => array_merge(
				$operationRows($cOperationSelfConsumption),
				$cSelfConsumptionReversal->makeArray(fn(\financialYear\SelfConsumptionReversal $eSelfConsumptionReversal) => [
					'date' => $eSelfConsumptionReversal['date'],
					'description' => NULL,
					'accountNumber' => NULL,
					'amount' => (float)$eSelfConsumptionReversal['amount'],
				]),
			),
			'entered' => $operationRows(self::getVatReversalEntered($search)),
		];

	}

	/** La somme du détail, au centime, toutes origines confondues. */
	public static function getVatReversalTotal(array $detail): float {

		$total = 0.0;

		foreach($detail as $rows) {
			$total += array_sum(array_column($rows, 'amount'));
		}

		return round($total, 2);

	}

	/**
	 * Ce que les formulaires lisent du détail, au centime : `vatReversal`, le reversement hors avoirs, que les trois
	 * formulaires déclarent, et `deductibleTaxCredits`, la TVA des avoirs par compte, que le 3517-AGR y ajoute
	 * (`Ca12a_2025Lib::vatReversalWithCredits()`). Chaque formulaire arrondit une fois, sur la somme qu'il déclare :
	 * arrondir les parts avant de les additionner ferait différer la case du total arrondi que le panneau affiche.
	 *
	 * @return array{vatReversal: float, deductibleTaxCredits: array<string, float>}
	 */
	public static function getVatReversalContext(array $detail): array {

		$credits = [];

		foreach($detail['credit'] as $row) {
			$credits[$row['accountNumber']] = round(($credits[$row['accountNumber']] ?? 0.0) + $row['amount'], 2);
		}

		return [
			'vatReversal' => self::getVatReversalTotal(['disposal' => $detail['disposal'], 'selfConsumption' => $detail['selfConsumption'], 'entered' => $detail['entered']]),
			'deductibleTaxCredits' => $credits,
		];

	}

	private static function getVatReversalCredits(\Search $search): \journal\OperationModel {

		return \journal\OperationLib::applySearch($search)
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS.'%')
			->whereType(\journal\Operation::CREDIT);

	}

	/**
	 * TVA déduite rendue sur l'autoconsommation qu'un exercice au livre des recettes n'écrit pas : le montant
	 * gardé sur la ligne (`\financialYear\SelfConsumptionReversalLib::write()`), par sa date, comme
	 * `vatReversalFromSheet()`. En comptabilité, la ligne a son groupe au journal, que `vatReversal()` compte
	 * déjà. « J'ai déjà rendu cette TVA » ne se déclare pas.
	 */
	public static function vatReversalFromSelfConsumption(\Search $search, int $precision): float {

		return round(self::getVatReversalSelfConsumptionLines($search)->select(['amount'])->getCollection()->sum('amount'), $precision);

	}

	private static function getVatReversalSelfConsumptionLines(\Search $search): \financialYear\SelfConsumptionReversalModel {

		return \financialYear\SelfConsumptionReversal::model()
			->whereStatus(\financialYear\SelfConsumptionReversal::ENTERED)
			->whereDate('>=', $search->get('minDate'))
			->whereDate('<=', $search->get('maxDate'))
			->where(
				new \financialYear\FinancialYearModel()
					->whereId(new \Sql('m1.financialYear'))
					->whereAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS)
					->existsSql()
			);

	}

	/**
	 * Base hors taxe des valeurs d'autoconsommation taxées, livraisons à soi-même, par taux : le crédit du 73
	 * de leur groupe (`\financialYear\SelfConsumptionLib::write()`), reconnu à son hash. La lettre du hash
	 * ne suffit pas, l'ancien import mensuel l'emploie aussi, ni le compte, qu'une saisie à la main emploie.
	 *
	 * @return array<string, float>
	 */
	public static function selfConsumptionBase(\Search $search, \structure\Structure $eStructure, int $precision): array {

		$cOperation = \journal\OperationLib::applySearch($search)
			->select([
				'vatRate',
				'amount' => new \Sql('SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, -1 * amount))', 'float'),
			])
			->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS.'%')
			->whereVatRate('>', 0)
			->where(self::getSelfConsumptionSql())
			->group('vatRate')
			->getCollection();

		$byRate = [];

		foreach($cOperation as $eOperation) {

			$vatRate = (string)VatLib::getClosestVatRate($eStructure, $eOperation['vatRate']);

			$byRate[$vatRate] = round(($byRate[$vatRate] ?? 0) + $eOperation['amount'], $precision);

		}

		return $byRate;

	}

	/**
	 * TVA collectée sur les valeurs d'autoconsommation taxées, par le taux du 73 auquel elle est rattachée.
	 *
	 * @return array<string, float>
	 */
	public static function selfConsumptionTaxByRate(\Search $search, \structure\Structure $eStructure, int $precision): array {

		$cOperation = \journal\OperationLib::applySearch($search)
			->select([
				'amount', 'type',
				'operation' => ['vatRate'],
			])
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%')
			->whereOperation('!=', NULL)
			->where(self::getSelfConsumptionSql())
			->getCollection();

		$byRate = [];

		foreach($cOperation as $eOperation) {

			$vatRate = (string)VatLib::getClosestVatRate($eStructure, $eOperation['operation']['vatRate']);
			$amount = ($eOperation['type'] === \journal\Operation::CREDIT ? 1 : -1) * $eOperation['amount'];

			$byRate[$vatRate] = round(($byRate[$vatRate] ?? 0) + $amount, $precision);

		}

		return $byRate;

	}

	/**
	 * L'écriture désignée par `m1` est-elle du groupe d'une valeur d'autoconsommation ? Le hash est indexé
	 * des deux côtés, dans la même base : la citation reste dans `structure_<id>`.
	 */
	private static function getSelfConsumptionSql(): \Sql {

		return new \financialYear\SelfConsumptionModel()
			->whereHash(new \Sql('m1.hash'))
			->existsSql();

	}

	/**
	 * TVA collectée sur les cessions d'immobilisations, ventilée par taux, hors retrait
	 * (`assetWithdrawalTaxByRate()`).
	 *
	 * La ligne de TVA ne porte pas la nature de l'opération : on la reconnaît à l'écriture de
	 * produit à laquelle elle est rattachée. Les formulaires qui isolent les cessions sur une ligne
	 * dédiée doivent retirer cette part de la ligne du taux, sous peine de la compter deux fois.
	 *
	 * @return array<string, float>
	 */
	public static function assetDisposalTaxByRate(\Search $search, \structure\Structure $eStructure, int $precision): array {

		$byRate = self::getAssetTaxByRate($search, $eStructure, $precision, FALSE);

		foreach(self::assetSettlementTaxByRate($search, $eStructure) as $vatRate => $tax) {
			$byRate[$vatRate] = round(($byRate[$vatRate] ?? 0) + $tax, $precision);
		}

		return $byRate;

	}

	/**
	 * TVA collectée sur les retraits d'un bien dans le patrimoine privé passés au journal, ventilée par taux.
	 *
	 * @return array<string, float>
	 */
	public static function assetWithdrawalTaxByRate(\Search $search, \structure\Structure $eStructure, int $precision): array {

		return self::getAssetTaxByRate($search, $eStructure, $precision, TRUE);

	}

	/**
	 * La TVA collectée rattachée à un 757, par taux : celle des retraits, ou toute l'autre.
	 *
	 * @return array<string, float>
	 */
	private static function getAssetTaxByRate(\Search $search, \structure\Structure $eStructure, int $precision, bool $withdrawal): array {

		$cOperation = \journal\OperationLib::applySearch($search)
			->select([
				'amount', 'type',
				'operation' => ['accountLabel', 'vatRate'],
			])
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%')
			->whereOperation('!=', NULL)
			->where(($withdrawal ? '' : 'NOT ').self::getWithdrawalSql('m1.operation'))
			->getCollection();

		$byRate = [];

		foreach($cOperation as $eOperation) {

			$accountLabel = $eOperation['operation']['accountLabel'] ?? NULL;

			if(
				$accountLabel === NULL or
				\account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS) === FALSE
			) {
				continue;
			}

			$vatRate = (string)VatLib::getClosestVatRate($eStructure, $eOperation['operation']['vatRate']);
			$amount = ($eOperation['type'] === \journal\Operation::CREDIT ? 1 : -1) * $eOperation['amount'];

			$byRate[$vatRate] = round(($byRate[$vatRate] ?? 0) + $amount, $precision);

		}

		return $byRate;

	}

	/**
	 * La TVA d'une cession exigible sur les encaissements, devenue exigible au règlement de la créance
	 * de cession : la ligne de TVA collectée de sa bascule, sans écriture liée, qui se reconnaît au lien
	 * SETTLEMENT que `AssetLib::writeVatFlip()` lui pose.
	 *
	 * @return array<string, float>
	 */
	private static function assetSettlementTaxByRate(\Search $search, \structure\Structure $eStructure): array {

		$cOperation = \journal\OperationLib::applySearch($search)
			->select(['amount', 'type', 'vatRate'])
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%')
			->whereOperation(NULL)
			->where(
				new \journal\OperationAssetModel()
					->whereOperation(new \Sql('m1.id'))
					->whereMode(\journal\OperationAsset::SETTLEMENT)
					->existsSql()
			)
			->getCollection();

		$byRate = [];

		foreach($cOperation as $eOperation) {

			$vatRate = (string)VatLib::getClosestVatRate($eStructure, $eOperation['vatRate']);
			$amount = ($eOperation['type'] === \journal\Operation::CREDIT ? 1 : -1) * $eOperation['amount'];

			$byRate[$vatRate] = ($byRate[$vatRate] ?? 0.0) + $amount;

		}

		return $byRate;

	}

}
