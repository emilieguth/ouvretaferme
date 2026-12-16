<?php
namespace overview;

class SigLib {

	const CHIFFRE_AFFAIRES = 'chiffre-affaires';
	const VENTE_MARCHANDISES = 'vente-marchandises';
	const COUT_ACHAT_MARCHANDISES = 'cout-achat-marchandises';
	const MARGE_COMMERCIALE = 'marge-commerciale';
	const PRODUCTION_VENDUE = 'production-vendue';
	const PRODUCTION_STOCKEE = 'production-stockee';
	const PRODUCTION_IMMOBILISEE = 'production-immobilisee';
	const PRODUCTION_EXERCICE = 'production-exercice';
	const ACHAT_ANIMAUX = 'achat-animaux';
	const PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX = 'production-exercice-nette-achat-animaux';
	const MP_APPROVISIONNEMENTS_CONSOMMES = 'mp-approvisionnements-consommes';
	const SOUS_TRAITANCE_DIRECTE = 'sous-traitance-directe';
	const MARGE_BRUTE_PRODUCTION = 'marge-brute-production';
	const MARGE_TOTALE = 'marge-totale';
	const AUTRES_ACHATS = 'autres-achats';
	const CHARGES_EXTERNES = 'charges-externes';
	const VALEUR_AJOUTEE = 'valeur-ajoutee';
	const SUBVENTIONS_EXPLOITATION = 'subventions-exploitation';
	const IMPOTS_TAXES_VERSEMENTS = 'impots-taxes-versements';
	const REMUNERATIONS = 'remunerations';
	const EBE = 'ebe';
	const AUTRES_PRODUITS_EXPLOITATION = 'autres-produits-exploitation';
	const REPRISE_AMORTISSEMENTS_PROVISIONS_TRANSFERTS = 'reprise-amortissements-provisions-transferts';
	const DOTATIONS_AMORTISSEMENTS_PROVISIONS = 'dotations-amortissements-provisions';
	const AUTRES_CHARGES_GESTION_COURANTE = 'autres-charges-gestion-courante';
	const RESULTAT_EXPLOITATION = 'resultat-exploitation';
	const QP_RESULTAT_POSITIF = 'qp-resultat-positif';
	const PRODUITS_FINANCIERS = 'produits-financiers';
	const QP_RESULTAT_NEGATIF = 'qp-resultat-negatif';
	const CHARGES_FINANCIERES = 'charges-financieres';
	const RCAI = 'rcai';
	const PRODUITS_EXCEPTIONNELS = 'produits-exceptionnels';
	const CHARGES_EXCEPTIONNELLES = 'charges-exceptionnelles';
	const RESULTAT_EXCEPTIONNEL = 'resultat-exceptionnel';
	const PARTICIPATION_SALARIES = 'participation-salaries';
	const IMPOTS_BENEFICES = 'impots-benefices';
	const RESULTAT_NET = 'resultat-net';

	const ACCOUNTS_TITLES = [
		self::CHIFFRE_AFFAIRES, self::MARGE_COMMERCIALE,
		self::PRODUCTION_EXERCICE, self::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX,
		self::MARGE_BRUTE_PRODUCTION, self::MARGE_TOTALE,
		self::VALEUR_AJOUTEE,
		self::EBE,
		self::RESULTAT_EXPLOITATION,
		self::RCAI,
		self::RESULTAT_EXCEPTIONNEL,
		self::RESULTAT_NET,
	];

	// Postes qui se retranchent : une hausse y est défavorable, une baisse favorable.
	// Sert à colorer la variation dans le bon sens d'une année sur l'autre.
	const ACCOUNTS_NEGATIVE = [
		self::COUT_ACHAT_MARCHANDISES, self::ACHAT_ANIMAUX,
		self::MP_APPROVISIONNEMENTS_CONSOMMES, self::SOUS_TRAITANCE_DIRECTE,
		self::AUTRES_ACHATS, self::CHARGES_EXTERNES,
		self::IMPOTS_TAXES_VERSEMENTS, self::REMUNERATIONS,
		self::DOTATIONS_AMORTISSEMENTS_PROVISIONS, self::AUTRES_CHARGES_GESTION_COURANTE,
		self::QP_RESULTAT_NEGATIF, self::CHARGES_FINANCIERES,
		self::CHARGES_EXCEPTIONNELLES,
		self::PARTICIPATION_SALARIES, self::IMPOTS_BENEFICES,
	];

	const ACCOUNTS_ORDER = [
		self::CHIFFRE_AFFAIRES,
		self::VENTE_MARCHANDISES, self::COUT_ACHAT_MARCHANDISES, self::MARGE_COMMERCIALE,
		self::PRODUCTION_VENDUE, self::PRODUCTION_STOCKEE, self::PRODUCTION_IMMOBILISEE, self::PRODUCTION_EXERCICE,
		self::ACHAT_ANIMAUX, self::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX,
		self::MP_APPROVISIONNEMENTS_CONSOMMES, self::SOUS_TRAITANCE_DIRECTE, self::MARGE_BRUTE_PRODUCTION, self::MARGE_TOTALE,
		self::AUTRES_ACHATS, self::CHARGES_EXTERNES, self::VALEUR_AJOUTEE,
		self::SUBVENTIONS_EXPLOITATION, self::IMPOTS_TAXES_VERSEMENTS, self::REMUNERATIONS, self::EBE,
		self::AUTRES_PRODUITS_EXPLOITATION, self::REPRISE_AMORTISSEMENTS_PROVISIONS_TRANSFERTS, self::DOTATIONS_AMORTISSEMENTS_PROVISIONS, self::AUTRES_CHARGES_GESTION_COURANTE, self::RESULTAT_EXPLOITATION,
		self::QP_RESULTAT_POSITIF, self::PRODUITS_FINANCIERS, self::QP_RESULTAT_NEGATIF, self::CHARGES_FINANCIERES, self::RCAI,
		self::PRODUITS_EXCEPTIONNELS, self::CHARGES_EXCEPTIONNELLES, self::RESULTAT_EXCEPTIONNEL,
		self::PARTICIPATION_SALARIES, self::IMPOTS_BENEFICES, self::RESULTAT_NET,
	];

	/**
	 * Les comptes de chaque catégorie, par racine. « 609! » ne lit que le compte 6090 et ses sous-comptes en 0,
	 * pour ne pas reprendre 6091 à 6098 que d'autres catégories rangent ; « -xxx » compte la racine en sens
	 * inverse, pour retrancher ce qu'une autre racine de la catégorie a déjà pris (« -611 », « -796 »).
	 */
	const ACCOUNTS = [
		self::VENTE_MARCHANDISES => ['707', '7097'],
		self::COUT_ACHAT_MARCHANDISES => ['607', '6087', '609!', '6097', '6036', '6037'],
		self::PRODUCTION_VENDUE => ['700!', '701', '702', '703', '709!', '7091', '7092', '7093','704', '705', '706', '708', '7094', '7095', '7096', '7098'],
		self::PRODUCTION_STOCKEE => ['71'],
		self::PRODUCTION_IMMOBILISEE => ['72', '73'],
		self::ACHAT_ANIMAUX => ['60117'],
		self::MP_APPROVISIONNEMENTS_CONSOMMES => ['600!', '601', '602', '608!', '6081', '6082', '6091', '6092', '603!', '6031', '6032', '6033', '6035'],
		self::SOUS_TRAITANCE_DIRECTE => ['604'],
		self::AUTRES_ACHATS => ['605', '606', '6084', '6085', '6086', '6094', '6095', '6096', '6098', '611'],
		self::CHARGES_EXTERNES => ['61', '-611', '62'],
		// La quote-part de subvention d'investissement virée au résultat est un produit calculé, contrepartie du 139 et
		// sans encaissement : elle sort de l'EBE pour les autres produits d'exploitation
		self::SUBVENTIONS_EXPLOITATION => ['74', '-747'],
		self::IMPOTS_TAXES_VERSEMENTS => ['63'],
		self::REMUNERATIONS => ['64'],
		self::AUTRES_PRODUITS_EXPLOITATION => ['747', '751', '752', '753', '754', '756', '758', '757'],
		// Toute la classe 79 hors 796 et 797, financiers et exceptionnels : le règlement ANC 2022-06 supprime les
		// transferts de charges, et range ceux de l'exercice précédent avec les reprises (dispositions de première
		// application). Les fonds dédiés d'une association se lisent en exploitation, l'utilisation (789) avec les
		// reprises et le report (689) avec les dotations, comme dans le modèle de compte de résultat du règlement
		// ANC 2018-06 : écritures calculées, en contrepartie du compte 19, sans place dans l'EBE ni avec l'impôt
		self::REPRISE_AMORTISSEMENTS_PROVISIONS_TRANSFERTS => ['781', '789', '79', '-796', '-797'],
		self::DOTATIONS_AMORTISSEMENTS_PROVISIONS => ['681', '689'],
		self::AUTRES_CHARGES_GESTION_COURANTE => ['65', '-655'],
		self::QP_RESULTAT_POSITIF => ['755'],
		self::PRODUITS_FINANCIERS => ['76', '786', '796'],
		self::QP_RESULTAT_NEGATIF => ['655'],
		self::CHARGES_FINANCIERES => ['66', '686'],
		self::PRODUITS_EXCEPTIONNELS => ['77', '787', '797'],
		self::CHARGES_EXCEPTIONNELLES => ['67', '687'],
		self::PARTICIPATION_SALARIES => ['691'],
		self::IMPOTS_BENEFICES => ['695', '696', '697', '698', '699'],
	];

	/**
	 * Les racines qu'un plan comptable donne à une autre catégorie que celle de `ACCOUNTS`, par catégorie
	 * d'arrivée. Au plan des associations, 73 est le compte des concours publics et 755 celui des
	 * contributions financières (ANC 2018-06, art. 320-2), deux produits d'exploitation du modèle de compte
	 * de résultat (ANC 2018-06, art. 422-1). Ce modèle met les concours publics sur la même ligne que les
	 * subventions d'exploitation, donc dans l'EBE, et les contributions financières dans le même groupe que
	 * les ressources de la générosité du public (754), que `ACCOUNTS` range dans les autres produits
	 * d'exploitation.
	 */
	const PLAN_ACCOUNTS = [
		\financialYear\FinancialYear::AGRICULTURAL => [],
		\financialYear\FinancialYear::GENERAL => [],
		\financialYear\FinancialYear::ASSOCIATION => [
			self::SUBVENTIONS_EXPLOITATION => ['73'],
			self::AUTRES_PRODUITS_EXPLOITATION => ['755'],
		],
	];

	/**
	 * Les racines de chaque catégorie au plan de l'exercice : celles de `ACCOUNTS`, dont chaque racine de
	 * `PLAN_ACCOUNTS` quitte sa catégorie pour celle que le plan lui donne.
	 */
	public static function getAccounts(\financialYear\FinancialYear $eFinancialYear): array {

		$eFinancialYear->expects(['plan']);

		$accounts = self::ACCOUNTS;

		foreach(self::PLAN_ACCOUNTS[$eFinancialYear['plan']] as $category => $planAccounts) {

			foreach($accounts as $categoryCurrent => $categoryAccounts) {
				$accounts[$categoryCurrent] = array_values(array_diff($categoryAccounts, $planAccounts));
			}

			$accounts[$category] = array_merge($accounts[$category], $planAccounts);

		}

		return $accounts;

	}

	// Une charge se lit au débit, un produit au crédit
	private static function getAmount(string $account, float $debit, float $credit): float {

		if(\account\AccountLabelLib::isChargeClass($account)) {
			return $debit - $credit;
		}

		return $credit - $debit;

	}

	/**
	 * L'exercice comparé porte-t-il quelque chose ?
	 *
	 * Même règle que sur le bilan et le compte de résultat : un exercice précédent
	 * existe en base sans forcément porter une écriture, et deux colonnes vides sur
	 * toute la hauteur du tableau (le solde et sa variation) n'apprennent rien.
	 */
	public static function hasComparison(array $values): bool {

		foreach($values as $value) {

			if((int)round((float)$value) !== 0) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Les soldes de l'exercice et ceux de l'exercice comparé, indexés par exercice. Un exercice comparé sans le
	 * moindre solde ne donne pas de colonne, ni la sienne ni celle de la variation : il revient vide.
	 *
	 * @return array{values: array<int, array>, eFinancialYearComparison: \financialYear\FinancialYear}
	 */
	public static function computeByFinancialYear(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): array {

		$values = [
			$eFinancialYear['id'] => self::compute($eFinancialYear),
		];

		if($eFinancialYearComparison->notEmpty()) {

			$valuesComparison = self::compute($eFinancialYearComparison);

			if(self::hasComparison($valuesComparison)) {
				$values[$eFinancialYearComparison['id']] = $valuesComparison;
			} else {
				$eFinancialYearComparison = new \financialYear\FinancialYear();
			}

		}

		return [
			'values' => $values,
			'eFinancialYearComparison' => $eFinancialYearComparison,
		];

	}

	public static function compute(\financialYear\FinancialYear $eFinancialYear): array {

		// Les soldes se lisent par compte, et chaque racine somme les comptes qui commencent par elle : une
		// somme par racine évaluée en SQL sur chaque écriture coûte dix fois plus que la lecture elle-même.
		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'debit' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, 0))', 'float'),
				'credit' => new \Sql('SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, 0))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->group('accountLabel')
			->getCollection();

		// Il n'y a aucune donnée
		if($cOperation->empty()) {
			return [];
		}

		$balances = [];

		foreach($cOperation as $eOperation) {
			$balances[$eOperation['accountLabel']] = [$eOperation['debit'], $eOperation['credit']];
		}

		// Une racine comptée dans deux catégories, ou deux racines imbriquées, comptent chacune leurs comptes
		$values = [];

		foreach(self::getAccounts($eFinancialYear) as $category => $categoryAccounts) {

			$amount = 0.0;

			foreach($categoryAccounts as $account) {

				if(mb_substr($account, -1) === '!') {
					$root = mb_substr($account, 0, -1);
					$prefix = $root.'0';
					$sign = 1;
				} else if(mb_substr($account, 0, 1) === '-') {
					$root = mb_substr($account, 1);
					$prefix = $root;
					$sign = -1;
				} else {
					$root = $account;
					$prefix = $account;
					$sign = 1;
				}

				// Une clé de tableau PHP rend un numéro de compte en entier
				foreach($balances as $accountLabel => [$debit, $credit]) {
					if(str_starts_with((string)$accountLabel, $prefix)) {
						$amount += $sign * self::getAmount($root, $debit, $credit);
					}
				}

			}

			// Des montants à deux décimales : le SQL rendait la somme exacte, que l'arrondi retrouve
			$values[$category] = round($amount, 2);

		}

		$values[self::CHIFFRE_AFFAIRES] = $values[self::VENTE_MARCHANDISES] + $values[self::PRODUCTION_VENDUE];
		$values[self::MARGE_COMMERCIALE] = $values[self::VENTE_MARCHANDISES] - $values[self::COUT_ACHAT_MARCHANDISES];
		$values[self::PRODUCTION_EXERCICE] = $values[self::PRODUCTION_VENDUE] + $values[self::PRODUCTION_STOCKEE] + $values[self::PRODUCTION_IMMOBILISEE];
		$values[self::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX] = $values[self::PRODUCTION_EXERCICE] - $values[self::ACHAT_ANIMAUX];
		$values[self::MARGE_BRUTE_PRODUCTION] = $values[self::PRODUCTION_EXERCICE] - $values[self::MP_APPROVISIONNEMENTS_CONSOMMES] - $values[self::SOUS_TRAITANCE_DIRECTE];
		$values[self::MARGE_TOTALE] = $values[self::MARGE_COMMERCIALE] + $values[self::MARGE_BRUTE_PRODUCTION];
		$values[self::VALEUR_AJOUTEE] = $values[self::MARGE_TOTALE] - $values[self::AUTRES_ACHATS] - $values[self::CHARGES_EXTERNES];
		$values[self::EBE] = $values[self::VALEUR_AJOUTEE] + $values[self::SUBVENTIONS_EXPLOITATION] - $values[self::IMPOTS_TAXES_VERSEMENTS] - $values[self::REMUNERATIONS];
		$values[self::RESULTAT_EXPLOITATION] = $values[self::EBE] + $values[self::AUTRES_PRODUITS_EXPLOITATION] + $values[self::REPRISE_AMORTISSEMENTS_PROVISIONS_TRANSFERTS] - $values[self::DOTATIONS_AMORTISSEMENTS_PROVISIONS] - $values[self::AUTRES_CHARGES_GESTION_COURANTE];
		$values[self::RCAI] = $values[self::RESULTAT_EXPLOITATION] + $values[self::QP_RESULTAT_POSITIF] + $values[self::PRODUITS_FINANCIERS] - $values[self::QP_RESULTAT_NEGATIF] - $values[self::CHARGES_FINANCIERES];
		$values[self::RESULTAT_EXCEPTIONNEL] = $values[self::PRODUITS_EXCEPTIONNELS] - $values[self::CHARGES_EXCEPTIONNELLES];
		$values[self::RESULTAT_NET] = $values[self::RCAI] + $values[self::RESULTAT_EXCEPTIONNEL] - $values[self::PARTICIPATION_SALARIES] - $values[self::IMPOTS_BENEFICES];

		return $values;

	}

	// Les six soldes + le CA qui résument l'exercice. Le tableau juste en dessous porte le détail :
	// le graphique ne sert qu'à situer l'ordre de grandeur et le sens de l'évolution.
	const KEY_BALANCES = [
		self::CHIFFRE_AFFAIRES,
		self::PRODUCTION_EXERCICE,
		self::MARGE_BRUTE_PRODUCTION,
		self::VALEUR_AJOUTEE,
		self::EBE,
		self::RESULTAT_EXPLOITATION,
		self::RESULTAT_NET,
	];

	public static function getKeyBalances(array $values): array {

		if(empty($values)) {
			return [];
		}

		$balances = [];

		foreach(self::KEY_BALANCES as $account) {
			$balances[$account] = round((float)($values[$account] ?? 0));
		}

		return $balances;

	}


}
?>
