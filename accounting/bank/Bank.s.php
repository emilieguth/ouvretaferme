<?php
namespace bank;

class BankSetting extends \Settings {

	const DEFAULT_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC = 3;
	const MAX_AMOUNT_DIFFERENCE_RECONCILIATION_AUTOMATIC = 5;

	// Seuils de la suggestion de compte de charge, décidés le 2026-11-02 : une suggestion fausse coûte
	// plus cher qu'une absence, donc on n'apprend que d'un passé fourni et unanime. Mesurée le
	// 2026-11-02 sur la saisie courante du parc, la règle du tiers à ces seuils est juste à 97,5 %.
	const SUGGESTION_FINGERPRINT_MIN = 5; // lignes d'écriture de charge portant la même empreinte de libellé
	const SUGGESTION_FINGERPRINT_RATIO = 1.0;
	const SUGGESTION_THIRD_PARTY_MIN = 5; // lignes d'écriture de charge du même tiers
	const SUGGESTION_THIRD_PARTY_RATIO = 1.0;

	// Opérations similaires proposées au panneau d'affectation, règle mesurée le 17/10/2026 sur les
	// opérations affectées en 2026
	const SIMILAR_MAX = 2;
	const SIMILAR_CANDIDATES = 20; // opérations examinées au plus, pour trouver les SIMILAR_MAX utilisables
	const SIMILAR_NEIGHBOUR = 0.5; // part des mots d'empreinte en commun, au-delà de laquelle deux libellés sont voisins
	const SIMILAR_ACCOUNTS_DISPLAY = 2; // Au-delà, la ligne d'une opération similaire compte les comptes au lieu de les nommer

	const CONNECTION_MUTE_DAYS = 3; // Au-delà, une connexion qui ne donne plus signe de vie est tenue pour perdue
	const ACCOUNT_NUMBER_CHANGE_DAYS = 14; // Le panneau de la banque dit son dernier changement de numéro tant qu'il date de moins de ces jours

	const MAX_ENABLE_BANKING_ACCOUNTS = 2; // Nombre maximal de connexions à enable banking en offre gestion (illimité en offre pilotage)

	const MAX_FOR_ATTACH = 20; // Nombre maximal d'opérations bancaires proposées au rattachement d'une écriture

	const RECONCILIATION_BY_AMOUNT_MAX = 3;

	// Les moyens dont un marché clos se rapproche par son seul règlement groupé, ses ventes de caisse n'étant
	// proposées qu'une fois le mode éclaté : des espèces ou des chèques se remettent en banque pour tout le
	// marché, là où un virement, une carte ou un Wero arrivent vente par vente (décidé le 2026-12-13)
	const RECONCILIATION_MARKET_GROUPED_METHODS = [\payment\MethodLib::CASH, \payment\MethodLib::CHECK];

	const STATEMENT_MAX = 3000; // Nombre maximal d'opérations d'un relevé bancaire en PDF

	const IMPORT_PDF_FILES_MAX = 12; // Relevés PDF déposés en une fois : une année de relevés mensuels
	const IMPORT_PDF_SIZE_MAX = 10 * 1024 * 1024;
	const IMPORT_PDF_PAGES_MAX = 30;
	const IMPORT_PDF_PAGES_TIMEOUT = 20; // Secondes de calcul pour compter les pages, pendant la requête de dépôt
	const IMPORT_PDF_TEXT_TIMEOUT = 60; // Secondes de calcul pour lire la couche de texte, dans la file de lecture
	const IMPORT_PDF_TEXT_LENGTH = 4 * 1024 * 1024; // Couche de texte lue au plus : bien au-delà de trente pages de relevé

	const ENABLE_BANKING_NEW_MAX_DATE = '2026-08-31';

	// Profondeur que toutes les banques transmettent. Au-delà, l'import demande la période la plus
	// longue que la banque accepte (EnableBankingLib::getStrategy())
	const ENABLE_BANKING_MAX_HISTORY_IN_DAYS = 89;

	public static function getEnableBankingMinImportFrom(): string {
		return date('Y-m-d', \Clock::shift(self::ENABLE_BANKING_MAX_HISTORY_IN_DAYS.' days ago'));
	}

	/**
	 * La date de départ que propose le formulaire de connexion : le lendemain du dernier mouvement,
	 * puis la date déjà choisie, puis le début du plus ancien exercice ouvert, que la structure n'a
	 * pas fini de tenir, puis le 1er janvier.
	 */
	public static function getEnableBankingImportFromDefault(?string $lastDate = NULL, ?string $storedDate = NULL, ?string $firstOpenDate = NULL): string {

		if($lastDate !== NULL) {
			$date = date('Y-m-d', strtotime($lastDate.' + 1 day'));
		} else if($storedDate !== NULL) {
			$date = $storedDate;
		} else if($firstOpenDate !== NULL) {
			$date = $firstOpenDate;
		} else {
			$date = \Clock::format('Y-01-01');
		}

		return min(\Clock::date(), $date);

	}

}
?>
