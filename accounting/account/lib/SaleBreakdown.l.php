<?php
namespace account;

/**
 * La ventilation des ventes de produits finis, exigée par la liasse fiscale BA.
 *
 * La 2139 et la 2143 rangent les ventes de production en quatre cases, EA à ED à la 2139, FC, FF, FI
 * et FL à la 2143, qui répondent aux comptes 7011 à 7014 du plan comptable agricole. Une vente passée sur 701 seul, ou sur une
 * subdivision de 701 hors de ces quatre comptes, n'a pas de case : elle tombe dans l'écart de la
 * liasse. D'où les règles R-701-1 à R-701-4 du correctif 701, tranchées le 24/09/2026 :
 * - un compte de vente se choisit parmi 7011 à 7014 et leurs subdivisions ;
 * - au journal, seul 701 lui-même est refusé, une subdivision comme 701001 reste utilisable ;
 * - rien de l'existant n'est réécrit, la clôture propose le reclassement.
 *
 * Tout ne vaut qu'au plan agricole et au réel (simplifié ou normal) : au micro, aucune liasse ne
 * ventile les ventes, et au plan général 701 n'a pas de subdivision à proposer.
 */
class SaleBreakdownLib {

	/**
	 * Ce que l'autocomplétion d'un compte retire de sa liste (paramètre `breakdown`) : 701 et ses
	 * subdivisions hors 7011 à 7014 pour un compte de vente, 701 seul pour une écriture.
	 */
	const SEARCH_SALE = 'sale';
	const SEARCH_JOURNAL = 'journal';

	public static function isRequired(\financialYear\FinancialYear $eFinancialYear): bool {

		if($eFinancialYear->empty()) {
			return FALSE;
		}

		$eFinancialYear->expects(['plan', 'taxSystem']);

		return (
			$eFinancialYear['plan'] === \financialYear\FinancialYear::AGRICULTURAL and
			in_array($eFinancialYear['taxSystem'], [\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL])
		);

	}

	/**
	 * L'exercice sur lequel juger la règle (décidé le 24/09/2026) : celui qui couvre la date quand on la
	 * connaît, celui d'une écriture ; sinon le dernier exercice ouvert, et à défaut le dernier exercice,
	 * pour ce qui ne porte pas de date (un compte de produit, de profil, de ligne de vente, un compte
	 * du plan). Sans exercice, la règle ne s'applique pas.
	 */
	public static function getFinancialYear(?string $date = NULL): \financialYear\FinancialYear {

		if($date !== NULL) {
			return \financialYear\FinancialYearLib::getByDate($date);
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		if($eFinancialYear->empty()) {
			return \financialYear\FinancialYearLib::getLastFinancialYear();
		}

		return $eFinancialYear;

	}

	/**
	 * La connexion à la base de la structure ne se fait que pour une structure qui tient une
	 * comptabilité, et seulement quand un compte refusé a été posé (`isRefused()`), ce qui laisse
	 * sans requête le cas courant d'un compte déjà ventilé.
	 */
	public static function isRequiredForStructure(\structure\Structure $eStructure): bool {

		if($eStructure->hasAccounting() === FALSE) {
			return FALSE;
		}

		\structure\StructureLib::connectDatabase($eStructure);

		return self::isRequired(self::getFinancialYear());

	}

	/**
	 * Un compte que le choix d'un compte de vente refuse : 701 et toute subdivision qui ne relève pas
	 * de 7011 à 7014. Vaut pour un numéro de compte (`701001`) comme pour un compte sur huit chiffres
	 * (`70100100`), `isFromClass()` comparant sans les zéros de fin.
	 */
	public static function isRefused(?string $class): bool {

		if($class === NULL or $class === '') {
			return FALSE;
		}

		return (
			AccountLabelLib::isFromClass($class, AccountSetting::PRODUCT_FINISHED_ACCOUNT_CLASS) and
			AccountLabelLib::isFromClasses($class, AccountSetting::PRODUCT_FINISHED_BREAKDOWN_CLASSES) === FALSE
		);

	}

	public static function isRefusedForStructure(\structure\Structure $eStructure, ?string $class): bool {

		return (
			self::isRefused($class) and
			self::isRequiredForStructure($eStructure)
		);

	}

	/**
	 * Les exercices où la règle s'applique, parmi ceux que propose le formulaire de création d'un
	 * compte : l'avertissement suit l'exercice choisi (planche, point 5), sans rechargement.
	 */
	public static function getRequiredFinancialYearIds(\Collection $cFinancialYear): array {

		return $cFinancialYear
			->find(fn(\financialYear\FinancialYear $eFinancialYear) => self::isRequired($eFinancialYear))
			->getIds();

	}

	/**
	 * Depuis un package de la base de la structure (une ligne de facture électronique), déjà connectée :
	 * `isRefusedForStructure()` s'y reconnecterait, et chaque connexion rejoue la migration.
	 */
	public static function isRefusedForConnected(?string $class): bool {

		return (
			self::isRefused($class) and
			self::isRequired(self::getFinancialYear())
		);

	}

	/**
	 * Au journal, 701 lui-même et lui seul (C7) : une subdivision propre à la structure se range sous
	 * 701 comme un compte de vente, mais une écriture reste libre de s'en servir. La liasse la montre
	 * dans son écart.
	 *
	 * L'exercice donné est celui de l'écriture : une écriture d'un exercice au micro reste libre
	 * d'employer 701, même quand l'exercice suivant est au réel.
	 */
	public static function isRefusedForJournal(\financialYear\FinancialYear $eFinancialYear, ?string $class): bool {

		return (
			$class === AccountSetting::PRODUCT_FINISHED_ACCOUNT_CLASS and
			self::isRequired($eFinancialYear)
		);

	}

	/**
	 * Pose sur la recherche de comptes ce que le champ refuserait de toute façon, pour qu'il ne soit
	 * pas proposé : la liste ne porte que ce qui se choisit (arbitrage de la planche, variante A). Au
	 * journal, la date de la ligne choisit l'exercice, comme pour le contrôle de l'écriture.
	 */
	public static function applySearch(\Search $search, \structure\Structure $eStructure, ?string $breakdown, ?string $date = NULL): void {

		if($breakdown === self::SEARCH_SALE and self::isRequiredForStructure($eStructure)) {
			$search->set('breakdownSale', TRUE);
		} else if($breakdown === self::SEARCH_JOURNAL and self::isRequired(self::getFinancialYear($date))) {
			$search->set('classExclude', array_merge($search->get('classExclude') ?: [], [AccountSetting::PRODUCT_FINISHED_ACCOUNT_CLASS]));
		}

	}

	/**
	 * Parmi les champs de compte donnés (nom de la propriété => numéro de compte), ceux dont le
	 * numéro est refusé. Rend une liste vide quand la structure n'est pas tenue de ventiler : c'est ce
	 * que l'écran lit pour dire, sous le champ, qu'il faut changer de compte (R-701-4).
	 */
	public static function getRefusedProperties(\structure\Structure $eStructure, array $accountNumbers): array {

		$properties = array_keys(array_filter($accountNumbers, fn(?string $accountNumber) => self::isRefused($accountNumber)));

		if($properties === [] or self::isRequiredForStructure($eStructure) === FALSE) {
			return [];
		}

		return $properties;

	}

	/**
	 * La même chose pour les comptes par défaut des profils de produit, tels que
	 * `Configuration.profileAccountNumber` les range : les propriétés rendues sont celles que
	 * `Configuration::properties()` déclare (`transformedPrivateAccountNumber`…), qui nomment aussi
	 * le champ du formulaire.
	 */
	public static function getRefusedProfileProperties(\structure\Structure $eStructure, array $profileAccountNumber): array {

		$accountNumbers = [];

		foreach($profileAccountNumber as $profile => $accounts) {
			$accountNumbers[$profile.'PrivateAccountNumber'] = $accounts['privateAccountNumber'] ?? NULL;
			$accountNumbers[$profile.'ProAccountNumber'] = $accounts['proAccountNumber'] ?? NULL;
		}

		return self::getRefusedProperties($eStructure, $accountNumbers);

	}

}
?>
