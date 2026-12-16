<?php
namespace financialYear;

class FinancialYearSetting extends \Settings {

	const MAX_FINANCIAL_YEAR_OPEN = 2;

	/**
	 * Les mots d'un libellé de compte de tiers qui ne nomment personne (« Fournisseurs divers »,
	 * « Clients attente ») : un libellé fait seulement de ces mots est proposé sans tiers à l'étape Tiers
	 * de l'import d'un FEC.
	 */
	const IMPORT_THIRD_PARTY_GENERIC_WORDS = ['divers', 'client', 'clients', 'fournisseur', 'fournisseurs', 'nouveau', 'tva', 'banque', 'caisse', 'attente'];

	/**
	 * Les groupes de libellés que l'étape Tiers de l'import d'un FEC pose au plus, ceux qui portent le plus
	 * de lignes : chacun rend deux champs, et la page reste lisible et légère à cette borne.
	 */
	const IMPORT_THIRD_PARTY_GROUPS_MAX = 500;

	/**
	 * La comptabilité à l'engagement est ouverte à toute structure qui la choisit à la création d'un
	 * exercice, sauf à celles de cette liste. Elles avaient choisi l'engagement quand il n'était qu'un
	 * libellé, et leur exercice ouvert est tenu en trésorerie : y ouvrir la porte ferait entrer à leur
	 * date les ventes déjà comptées à leur règlement (relevé du 19/10/2026, chantier engagement).
	 * Chacune est contactée, et sort de la liste le jour où elle choisit : à l'engagement tout de suite,
	 * ou en trésorerie pour l'exercice ouvert (`financialYear/configure/accountingType`), l'exercice
	 * suivant se créant alors à l'engagement par son propre choix.
	 *
	 * La liste est la même en dev, copie de la production : une recette y voit ces structures comme
	 * elles se verront.
	 */
	#[\ClosedSource]
	const ACCRUAL_STRUCTURE_EXCLUDED = [];

	/**
	 * La liasse fiscale est fermée au grand nombre (chantier liasse-fiscale, R23 : « tout ce code doit
	 * être featuré et pas dispo au grand nombre pour le moment », 24/09/2026) : la correspondance des
	 * comptes et des cases n'a pas encore été confrontée aux liasses déposées. Hors de la liste, ni
	 * écran, ni carte, ni lien. Même mécanisme que ApiSetting::IS_API_ACTIVE et API_STRUCTURE_BETA.
	 */
	const IS_TAX_RETURN_ACTIVE = FALSE;

	/**
	 * En dev, les structures de la recette de l'incrément 1 : trois pour les exercices clos et ouverts,
	 * une pour la trésorerie, une pour l'exercice vide, deux pour les balances déséquilibrées. S'y
	 * ajoutent, pour la 2033, la seule société à l'impôt sur les sociétés au réel simplifié qui porte des
	 * immobilisations, et pour la 2143, la seule structure agricole au réel normal qui porte des soldes.
	 * Pour les feuillets 2147, 2148 et 2150, la structure que sème taxReturn/configure/lot2143B2Recette :
	 * un nouvel import de la dev l'efface, et le décor rejoué en crée une autre, dont l'identifiant
	 * remplace le sien dans la liste. Pour le dépôt de la 2143, la seule dont l'exercice est terminé,
	 * que sème taxReturn/configure/lot2143B5DepositRecette.
	 */
	#[\ClosedSource]
	const TAX_RETURN_STRUCTURE_BETA_DEV = [];

	/**
	 * Hors du dev, la liasse s'ouvre à la 3994, qui doit produire avec le logiciel toutes ses déclarations (06/12/2026).
	 */
	#[\ClosedSource]
	const TAX_RETURN_STRUCTURE_BETA_PROD = [];

	const TAX_RETURN_STRUCTURE_BETA = (LIME_ENV === ENV_DEV) ? self::TAX_RETURN_STRUCTURE_BETA_DEV : self::TAX_RETURN_STRUCTURE_BETA_PROD;

	/**
	 * La micro-entreprise reçoit le livre-journal des recettes, le registre des achats et la carte de ses seuils,
	 * sans rien de plus : fermée en production (« non on n'active rien pour le moment », 01/11/2026). Même
	 * mécanisme que la liasse. En dev, les sept structures déjà en micro-entreprise et F1, que les tests
	 * mettent dans ce régime.
	 */
	const IS_MICRO_ENTREPRISE_ACTIVE = FALSE;

	#[\ClosedSource]
	const MICRO_ENTREPRISE_STRUCTURE_BETA_DEV = [];

	const MICRO_ENTREPRISE_STRUCTURE_BETA = (LIME_ENV === ENV_DEV) ? [\structure\FixtureLib::F1, ...self::MICRO_ENTREPRISE_STRUCTURE_BETA_DEV] : [];

	/**
	 * Le dossier de gestion reste fermé hors du dev tant que ses sept pages ne sont pas toutes écrites,
	 * sauf pour les structures de la liste bêta (R56 de la spécification, décidé le
	 * 15/10/2026). Seul `isManagementFileActive()` lit les deux, par
	 * `FinancialYear::acceptManagementFile()`, qui garde l'écran et son entrée de menu. Le jour du
	 * lancement, cette constante passe à TRUE et la liste se vide.
	 */
	const IS_MANAGEMENT_FILE_ACTIVE = (LIME_ENV === ENV_DEV);

	#[\ClosedSource]
	const MANAGEMENT_FILE_STRUCTURE_BETA = [];

	public static function isManagementFileActive(\structure\Structure $eStructure): bool {

		return (
			self::IS_MANAGEMENT_FILE_ACTIVE or
			in_array($eStructure['id'], self::MANAGEMENT_FILE_STRUCTURE_BETA, TRUE)
		);

	}

	/**
	 * Les deux réels hors bénéfice agricole (`FinancialYear::REAL_GENERAL`) ne sont ni pris en charge ni proposés :
	 * seules les structures de cette liste les voient et peuvent les choisir (« on n'est pas supposés les prendre en
	 * charge (ou les featurer) », 06/12/2026). Seule sa copie `FinancialYear::$taxSystemGeneralStructures` la lit, et
	 * les tests remplacent cette copie. Un exercice qui porte déjà l'une de ces valeurs la garde.
	 */
	#[\ClosedSource]
	const TAX_SYSTEM_GENERAL_STRUCTURE_BETA = [];

	/**
	 * La revue manuelle d'un exercice n'est ouverte qu'aux utilisateurs de cette liste pour l'instant
	 * (arbitrage sur la planche du lot revue-expert, 14/10/2026) : elle ne couvre encore que les deux
	 * premiers cycles du référentiel.
	 */
	#[\ClosedSource]
	const REVIEW_USERS = [];

	/**
	 * En dev, la structure du décor F1 : ses utilisateurs sont semés par les tests, qui éprouvent ainsi
	 * les routes de la revue, aucun utilisateur de `REVIEW_USERS` n'étant dans un décor.
	 */
	const REVIEW_STRUCTURES_DEV = (LIME_ENV === ENV_DEV) ? [\structure\FixtureLib::F1] : [];

	public static function isReviewOpen(\user\User $eUser, \structure\Structure $eStructure): bool {

		return (
			($eUser->notEmpty() and in_array($eUser['id'], self::REVIEW_USERS, TRUE)) or
			in_array($eStructure['id'], self::REVIEW_STRUCTURES_DEV, TRUE)
		);

	}

	/**
	 * Ce que l'attestation de conformité du FEC écrit de celui qui atteste : son nom tel qu'il prend
	 * place dans une phrase, avec son article, le signataire, sa qualité et le lieu de signature. Elle
	 * est propre à l'exploitant, la copie publique la reçoit vide (décidé le 2026-11-22, « Oui,
	 * constante marquée »).
	 *
	 * La société qui atteste est celle de `MainSetting::SAS`. Son nom et sa ville sont recopiés ici
	 * parce qu'une valeur marquée ne s'écrit qu'en littéraux, que l'export sait vider.
	 */
	#[\ClosedSource]
	const FEC_ATTESTATION = [];

	/**
	 * Ce que lisent l'attestation et ses gardes : un test y pose la valeur d'une installation qui n'a
	 * personne pour attester.
	 */
	public static array $fecAttestation = self::FEC_ATTESTATION;

	/**
	 * Une attestation à laquelle il manque celui qui atteste, son signataire, sa qualité ou son lieu
	 * n'atteste rien : elle n'est alors ni imprimée ni proposée, c'est le cas de toute installation
	 * qui n'a pas rempli `FEC_ATTESTATION`.
	 */
	public static function hasFecAttestation(): bool {

		foreach(['legalName', 'signatory', 'quality', 'city'] as $key) {

			if((self::$fecAttestation[$key] ?? '') === '') {
				return FALSE;
			}

		}

		return TRUE;

	}

}
