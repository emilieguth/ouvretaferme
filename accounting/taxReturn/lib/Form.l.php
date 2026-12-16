<?php
namespace taxReturn;

/**
 * Contrat commun aux formulaires de la liasse fiscale, millésime par millésime : la correspondance
 * des comptes vers les cases, que le moteur de TaxReturnLib (getCase(), compute()) applique sans rien
 * savoir du formulaire.
 *
 * Un millésime = une classe, inscrite dans TaxReturnLib::FORMS sous 'class'. Ajouter un millésime :
 * créer une classe qui étend celle du millésime précédent et ne surcharger que ce qui change.
 *
 * Une constante laissée vide ici est une notion que le formulaire n'a pas : la 2033 n'a pas de comptes
 * d'impôt sur les bénéfices à bloquer, puisque la société les déclare (CORPORATE_TAX).
 */
abstract class FormLib {

	/**
	 * Pour chaque case, les débuts de numéro qui l'alimentent, et le sens de solde exigé quand le compte
	 * peut aller à l'actif comme au passif : [case, préfixes] ou [case, préfixes, sens].
	 */
	const ACCOUNTS = [];

	/**
	 * Les règles que le plan comptable change, ajoutées à ACCOUNTS selon le plan de l'exercice, au même
	 * format : un même numéro n'a pas le même sens au plan agricole et au plan général (604, achats
	 * d'animaux au premier, prestations de services au second). Le plan des associations suit le plan
	 * général.
	 */
	const ACCOUNTS_AGRICULTURAL_PLAN = [];
	const ACCOUNTS_GENERAL_PLAN = [];

	/**
	 * Les règles d'un exercice ouvert avant que le règlement ANC 2022-06 ne ferme les comptes exceptionnels
	 * (FinancialYear::hasExceptionalClassesClosed()), au même format, qui l'emportent sur les deux précédentes :
	 * un compte que ce règlement range ailleurs garde pour cet exercice la case de l'ancien plan.
	 */
	const ACCOUNTS_BEFORE_EXCEPTIONAL_CLASSES_CLOSED = [];

	/**
	 * Les débuts de numéro qui n'entrent dans aucune case, déclarés pour qu'un préfixe plus court ne
	 * les attrape pas.
	 */
	const NOT_CLASSIFIED = [];

	/**
	 * Les comptes non subdivisés, reconnus aux zéros de fin, vers leur case.
	 */
	const BARE = [];

	/**
	 * Les comptes dont le solde bloque le dépôt, par le contrôle `corporateTax`.
	 */
	const CORPORATE_TAX = [];

	/**
	 * Les cases « dont » calculées, vers les débuts de numéro qu'elles relisent quel que soit leur sens.
	 */
	const PARTS = [];

	/**
	 * Les cases « dont » calculées que le plan comptable change, ajoutées à PARTS selon le plan de
	 * l'exercice : un même numéro n'a pas le même sens au plan agricole et au plan général.
	 */
	const PARTS_AGRICULTURAL_PLAN = [];
	const PARTS_GENERAL_PLAN = [];

	/**
	 * Les cases « dont » qui ne relisent que les comptes d'un sens, celui de la ligne qu'elles détaillent.
	 */
	const PARTS_SENSE = [];

	/**
	 * Les cases « dont » qu'alimente aussi un compte non subdivisé.
	 */
	const PARTS_BARE = [];

	/**
	 * Chaque « dont » vers la ligne dont il n'est qu'une partie, dans l'ordre du formulaire.
	 */
	const PART_LINES = [];

	/**
	 * Les cases « dont » qu'aucun compte n'isole et qu'un montant lu ailleurs que dans les soldes déplace d'une
	 * ligne vers une autre, vers ces deux lignes : [ligne qui cède, ligne qui reçoit]. Le montant vient de
	 * l'appelant de TaxReturnLib::compute().
	 */
	const TRANSFERS = [];

	/**
	 * Les cases à renseigner, qu'aucun compte du plan n'isole.
	 */
	const TO_FILL = [];

	/**
	 * Les cases « dont » pré-calculées au solde de leurs comptes, et modifiables.
	 */
	const PRECOMPUTED = [];

	/**
	 * Les cases dont le montant se lit au crédit.
	 */
	const CREDIT = [];

	/**
	 * Les cases totalisées, avec le signe de chacune des cases qu'elles additionnent, dans l'ordre du
	 * calcul.
	 */
	const TOTALS = [];

	/**
	 * Chaque ligne de l'actif, du brut vers ses amortissements et provisions.
	 */
	const DEPRECIATIONS = [];

	/**
	 * Le total de l'actif brut et celui du passif, que le contrôle `balance` compare.
	 */
	const TOTAL_ASSETS = NULL;
	const TOTAL_LIABILITIES = NULL;

	/**
	 * La case des dettes où vont les comptes de liaison, que le contrôle `liaison` y cherche.
	 */
	const LIAISON_CASE = NULL;

	/**
	 * La case des créances clients, où mène le contrôle d'une tenue de trésorerie.
	 */
	const CUSTOMERS = NULL;

	/**
	 * La case des ventes restées non ventilées, qu'a seul un formulaire qui ventile les ventes par
	 * production : le contrôle `sales` la lit.
	 */
	const UNVENTILATED_SALES = NULL;

	/**
	 * Les versions de la photo du dépôt que les tables EDI ci-dessous savent lire (DepositLib::encodePhoto()) : une
	 * photo d'une autre version range ses cases autrement, et la transcrire sans relire les tables enverrait des
	 * montants sous un autre code. Une version antérieure n'y reste que si DepositLib::getFromPhoto() la met à niveau.
	 */
	const EDI_PHOTO_VERSIONS = [];

	/**
	 * Par imprimé de l'EDI-TDFC, chaque clé de getEdiValues() vers [code de la donnée, segment, ligne du dictionnaire
	 * des données 2026]. Une case à cocher (CCI) y ajoute la table de ses valeurs, une date (DTM) son format, un texte
	 * (FTX) son nombre de zones.
	 */
	const EDI_CODES = [];

	/**
	 * Par imprimé, les codes que le dictionnaire répète par ligne de tableau (indice 0001) : leur valeur est une liste,
	 * une entrée par ligne, et la donnée part avec son numéro de ligne.
	 */
	const EDI_LINES = [];

	/**
	 * Par imprimé, le code de sa case néant, servie seule quand l'imprimé ne porte aucune donnée.
	 */
	const EDI_EMPTY_CODES = [];

	/**
	 * Par imprimé, les clés qui partent même à zéro : un zéro ailleurs ne se transmet pas.
	 */
	const EDI_ZERO = [];

	/**
	 * Par imprimé, les clés qui partent à zéro quand ni elles ni leur pendante n'ont de montant, [clé => pendante].
	 */
	const EDI_ZERO_ALONE = [];

	/**
	 * Par imprimé, les clés que l'EDI ne transmet pas, avec la raison.
	 */
	const EDI_IGNORED = [];

	/**
	 * La classe de la déclaration qui part en tête de l'annexe, avec ses propres tables, quand l'annexe en a une à part :
	 * la 2065 devant la 2033. Ses valeurs sont dans celles de getEdiValues(). La 2065 n'est pas une annexe et n'étend pas
	 * FormLib : elle ne porte que les tables EDI qu'elle partage avec lui.
	 *
	 * @var class-string<Form2065_2026Lib>|null
	 */
	const EDI_DECLARATION = NULL;

	/**
	 * L'imprimé et la clé de l'adresse du siège, [imprimé, clé], que l'envoi reprend du F-IDENTIF, ou NULL quand la
	 * liasse n'en déclare pas.
	 */
	const EDI_HEAD_OFFICE_KEY = NULL;

	/**
	 * L'imprimé et la clé de l'ancienne adresse, [imprimé, clé], qui part découpée depuis l'adresse figée de l'exercice
	 * précédent (TaxReturnLib::getOldAddress()), ou NULL.
	 */
	const EDI_OLD_ADDRESS_KEY = NULL;

	/**
	 * L'imprimé et les clés des associés personnes physiques dont l'EDI exige le prénom et la naissance, [imprimé,
	 * désignation, date, lieu], ou NULL quand rien ne l'exige.
	 */
	const EDI_BIRTH_KEYS = NULL;

	/**
	 * Les valeurs que l'EDI-TDFC transmet, lues sur les données de la liasse déposée, par imprimé puis par clé
	 * d'EDI_CODES.
	 */
	public static function getEdiValues(array $taxReturnData): array {
		return [];
	}

	/**
	 * Le tableau des associés qui détiennent au moins 10 % du capital (2033-F, 2153) : les totaux sous les clés de
	 * $totals, puis une ligne par associé, numérotée à part chez les personnes morales et chez les personnes physiques,
	 * le Cerfa leur donnant un cadre chacune.
	 *
	 * @param array $totals [nature d'associé => [clé du nombre, clé des parts]]
	 */
	protected static function getEdiCapital(array $capital, array $totals): array {

		$values = [];

		foreach($totals as $type => [$count, $shares]) {
			$values[$count] = $capital['totals'][$type]['count'];
			$values[$shares] = $capital['totals'][$type]['shares'];
		}

		$lines = array_fill_keys([
			'legal-associate', 'legal-shares', 'legal-capitalShare',
			'natural-associate', 'natural-shares', 'natural-capitalShare', 'natural-birthDate', 'natural-birthPlace',
		], []);

		foreach($capital['cAssociateListed'] as $eAssociate) {

			if($eAssociate['type'] === Associate::LEGAL) {

				$lines['legal-associate'][] = [
					'identifier' => $eAssociate['siren'],
					'names' => TdfcLib::getLegalNames($eAssociate['legalName'], $eAssociate['legalCategory']),
				] + self::getEdiAddress($eAssociate);
				$lines['legal-shares'][] = $eAssociate['shares'];
				$lines['legal-capitalShare'][] = $eAssociate['capitalShare'];

			} else {

				$lines['natural-associate'][] = [
					'identifier' => NULL,
					'names' => [
						trim($eAssociate['lastName'].' '.$eAssociate['firstNames']),
						$eAssociate['usageName'] ?? '',
						TdfcLib::getTitle($eAssociate['title']),
					],
				] + self::getEdiAddress($eAssociate);
				$lines['natural-shares'][] = $eAssociate['shares'];
				$lines['natural-capitalShare'][] = $eAssociate['capitalShare'];
				$lines['natural-birthDate'][] = $eAssociate['birthDate'];
				$lines['natural-birthPlace'][] = self::getEdiBirthPlace($eAssociate);

			}

		}

		return $values + $lines;

	}

	/**
	 * L'adresse d'un associé ou d'une filiale, telle que l'envoi la découpe en NAD.
	 */
	protected static function getEdiAddress(\Element $e): array {

		return [
			'street1' => $e['street1'],
			'street2' => $e['street2'],
			'postcode' => $e['postcode'],
			'city' => $e['city'],
			'country' => $e['country'],
		];

	}

	/**
	 * Le lieu de naissance d'un associé personne physique, sans voie, le département à la place du code postal, ou NULL
	 * sans commune.
	 */
	protected static function getEdiBirthPlace(Associate $eAssociate): ?array {

		if($eAssociate['birthCity'] === NULL) {
			return NULL;
		}

		return [
			'identifier' => NULL,
			'names' => [],
			'street1' => NULL,
			'street2' => NULL,
			'postcode' => $eAssociate['birthDepartment'],
			'city' => $eAssociate['birthCity'],
			'country' => $eAssociate['birthCountry'],
		];

	}

	/**
	 * Les filiales et participations (2033-G, 2154) : leur nombre, puis une ligne chacune.
	 */
	protected static function getEdiSubsidiaries(\Collection $cSubsidiary): array {

		$values = [
			'subsidiary-count' => $cSubsidiary->count(),
			'subsidiary' => [],
			'subsidiary-share' => [],
		];

		foreach($cSubsidiary as $eSubsidiary) {

			$values['subsidiary'][] = [
				'identifier' => $eSubsidiary['siren'],
				'names' => TdfcLib::getLegalNames($eSubsidiary['legalName'], $eSubsidiary['legalCategory']),
			] + self::getEdiAddress($eSubsidiary);
			$values['subsidiary-share'][] = $eSubsidiary['share'];

		}

		return $values;

	}

}
?>
