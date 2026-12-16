<?php
namespace product;

class ProductSetting extends \Settings {

	const UNIT_DEFAULT_ID = 1;

	const STOCK_FACTOR = 3;
	const STOCK_LOW = 10;

	// Nombre maximal de paliers de remise sur volume, sur un produit comme sur une offre.
	// Trois lignes sous un prix est ce qu'une carte de boutique porte sans devenir un tableau, et
	// au-delà ce n'est plus une dégressivité mais une grille de prix, que le logiciel sait déjà
	// tenir.
	const PRICE_STEPS_MAX = 3;

	// Place que la description occupe sur une carte de boutique en grille, en
	// caractères. Une description qui y tient est affichée en entier ; au-delà,
	// c'est la longueur que se partagent l'extrait et « Lire la suite ». Compter
	// en caractères plutôt qu'en lignes fait varier la hauteur avec la largeur de
	// la carte — six à sept lignes dans une colonne de 235px.
	const DESCRIPTION_EXCERPT_LENGTH = 200;

	// Ce que « Lire la suite » prend sur cette place, à la fin de l'extrait.
	const DESCRIPTION_EXCERPT_LINK_LENGTH = 20;

	const VAT_UNKNOWN = 999;

	// Les zones dont la grille de taux diffère, lues sur l'adresse déclarée (Structure::getVatZone()).
	// La Guadeloupe, la Martinique et la Réunion ont leurs propres taux (CGI 296, LEGIARTI000028419532),
	// et la TVA n'est « provisoirement pas applicable » en Guyane ni à Mayotte (CGI 294, LEGIARTI000027978194).
	// Les territoires français dont Ouvretaferme n'a pas lu le régime (Saint-Pierre-et-Miquelon,
	// Saint-Barthélemy, Saint-Martin, Terres australes) n'ont que le 0 % et le taux inconnu, qui y reste
	// inconnu : les pays étrangers sans grille comptent au contraire leur taux inconnu à 0.
	const VAT_ZONE_FR = 'fr';
	const VAT_ZONE_FR_UNKNOWN = 'fr-unknown';
	const VAT_ZONE_DOM = 'dom';
	const VAT_ZONE_DOM_EXEMPT = 'dom-exempt';
	const VAT_ZONE_BE = 'be';

	public static function getVatAllowed(): array {
		return [\user\UserSetting::FR, \user\UserSetting::BE, \user\UserSetting::GP, \user\UserSetting::MQ, \user\UserSetting::RE];
	}

	public static function getStandardVat(\structure\Structure $eStructure): float {

		return match($eStructure->getVatZone()) {
			self::VAT_ZONE_FR, self::VAT_ZONE_DOM => 4,
			self::VAT_ZONE_DOM_EXEMPT => 0,
			self::VAT_ZONE_BE => 103,
			self::VAT_ZONE_FR_UNKNOWN, NULL => self::VAT_UNKNOWN,
		};

	}

	public static function getStandardVatRate(\structure\Structure $eStructure): float {

		return self::getVatRate($eStructure, self::getStandardVat($eStructure));

	}

	public static function getVatApi(): array {

		return [

			0 => 'FR_VAT_0',
			1 => 'FR_VAT_PARTICULIER',
			2 => 'FR_VAT_REDUIT',
			3 => 'FR_VAT_INTERMEDIAIRE',
			4 => 'FR_VAT_NORMAL',
			5 => 'FR_VAT_DOM_PARTICULIER',

			100 => 'BE_VAT_0',
			101 => 'BE_VAT_REDUIT',
			102 => 'BE_VAT_INTERMEDIAIRE',
			103 => 'BE_VAT_NORMAL',

			999 => 'UNKNOWN',

		];

	}

	public static function getVatRates(\structure\Structure $eStructure): array {
		return self::getVatRatesByZone($eStructure->getVatZone());
	}

	/**
	 * Les taux qu'une ligne de vente peut porter, là seulement où le texte qui les fixe a été lu : la
	 * métropole hors Corse, la Guadeloupe, la Martinique et La Réunion. NULL ailleurs, où rien n'est
	 * opposé : la Guyane et Mayotte, dont la zone est déduite du siège quand l'article 294 du CGI ne
	 * vise que les ventes faites sur place ; la Corse, dont le texte des taux propres n'a pas été lu,
	 * et que la grille de la métropole refuserait ; tout autre territoire ou pays.
	 *
	 * Les DOM y ajoutent le 1,05 % (CGI, art. 296 bis), qu'une ligne de vente peut porter sans que la
	 * grille des produits ait sa clé : une clé neuve demande ses lecteurs (l'API produit, le
	 * formulaire, les lignes des déclarations CA3 et CA12), que la comptabilité portera.
	 */
	public static function getVatRatesControlled(\structure\Structure $eStructure): ?array {

		$vatZone = $eStructure->getVatZone();

		if(
			in_array($vatZone, [self::VAT_ZONE_FR, self::VAT_ZONE_DOM], TRUE) === FALSE or
			($vatZone === self::VAT_ZONE_FR and str_starts_with((string)$eStructure['legalPostcode'], '20'))
		) {
			return NULL;
		}

		$vatRates = array_values(array_filter(self::getVatRates($eStructure), fn(int|float|null $vatRate) => $vatRate !== NULL));

		if($vatZone === self::VAT_ZONE_DOM) {
			$vatRates[] = 1.05;
			sort($vatRates);
		}

		return $vatRates;

	}

	/**
	 * Une clé désigne la même place d'une grille à l'autre, parce que les produits la stockent
	 * (product.vat) : la clé 1 porte le 2,1 % en métropole comme dans les DOM, et la clé 4 le taux
	 * normal de la zone. Les DOM n'ont ni 5,5 % ni 10 %, et leur 1,75 % (CGI, art. 296 bis, pour les
	 * ventes d'animaux vivants de boucherie à des non-assujettis de l'article 281 sexies du CGI) prend
	 * une clé à lui.
	 */
	public static function getVatRatesByZone(?string $vatZone): array {

		return match($vatZone) {
			self::VAT_ZONE_FR => [
				0 => 0,
				1 => 2.1,
				2 => 5.5,
				3 => 10,
				4 => 20,
				self::VAT_UNKNOWN => NULL,
			],
			self::VAT_ZONE_DOM => [
				0 => 0,
				5 => 1.75,
				1 => 2.1,
				4 => 8.5,
				self::VAT_UNKNOWN => NULL,
			],
			self::VAT_ZONE_DOM_EXEMPT, self::VAT_ZONE_FR_UNKNOWN => [
				0 => 0,
				self::VAT_UNKNOWN => NULL,
			],
			self::VAT_ZONE_BE => [
				100 => 0,
				101 => 6,
				102 => 12,
				103 => 21,
				self::VAT_UNKNOWN => NULL,
			],
			NULL => [
				self::VAT_UNKNOWN => 0
			],
		};

	}

	/**
	 * Le plus haut taux légal du pays, au-delà duquel un rapport TVA / HT ne décrit plus une TVA : une
	 * déduction partielle descend sous le taux légal, elle ne le dépasse jamais. NULL pour un pays dont
	 * la grille n'est pas connue, qui n'a donc aucun plafond à opposer.
	 */
	public static function getVatRateMax(\structure\Structure $eStructure): ?float {

		$vatRates = array_filter(self::getVatRates($eStructure));

		return ($vatRates === []) ? NULL : (float)max($vatRates);

	}

	public static function getVatRate(\structure\Structure $eStructure, int $rate): ?float {

		if($eStructure->conf()['hasVat'] === FALSE) {
			return 0.0;
		}

		$rates = self::getVatRates($eStructure);

		if(array_key_exists($rate, $rates) === FALSE) {
			throw new \Exception('Unknown rate '.$rate.' for structure '.$eStructure['id']);
		}

		return $rates[$rate];

	}

	/**
	 * Le taux que reçoit un produit agricole à sa création : le 5,5 % en métropole, et le 2,1 % qui
	 * en tient lieu dans les DOM.
	 */
	public static function getStartVat(\structure\Structure $eStructure): ?int {

		$eStructure->expects(['legalCountry', 'legalPostcode']);

		// Une structure qui n'a pas encore dit son pays n'a pas de taux de départ, pas même le taux inconnu
		if($eStructure['legalCountry']->empty()) {
			return NULL;
		}

		return self::getStartVatByZone($eStructure->getVatZone());

	}

	public static function getStartVatByZone(?string $vatZone): int {

		return match($vatZone) {
			self::VAT_ZONE_FR => 2,
			self::VAT_ZONE_DOM => 1,
			self::VAT_ZONE_DOM_EXEMPT => 0,
			self::VAT_ZONE_BE => 101,
			self::VAT_ZONE_FR_UNKNOWN, NULL => self::VAT_UNKNOWN,
		};

	}

	/**
	 * Un changement depuis une adresse française réaligne les produits, vers une autre adresse
	 * française ou vers une adresse sans grille. Un changement depuis une autre zone ne réaligne rien :
	 * le taux inconnu existe dans toutes les grilles, et le reste passe par le pays, que l'utilisateur
	 * ne change plus une fois vérifié.
	 */
	public static function isVatZoneChange(?string $vatZoneFrom, ?string $vatZoneTo): bool {

		$vatZones = [self::VAT_ZONE_FR, self::VAT_ZONE_FR_UNKNOWN, self::VAT_ZONE_DOM, self::VAT_ZONE_DOM_EXEMPT];

		return (
			$vatZoneFrom !== $vatZoneTo and
			in_array($vatZoneFrom, $vatZones, TRUE) and
			in_array($vatZoneTo, [...$vatZones, NULL], TRUE)
		);

	}

	/**
	 * Ce que devient chaque clé de la grille quand une structure change de zone en restant française
	 * (clé d'avant ⇒ clé d'après, une clé absente garde sa place) :
	 * - vers la Guadeloupe, la Martinique ou La Réunion, le 5,5 % et le 10 % prennent le 2,1 % qui en
	 *   tient lieu (CGI, art. 296), le taux normal garde sa clé ;
	 * - d'un DOM vers la métropole, le 2,1 % et le 1,75 % deviennent inconnus : le premier couvre des
	 *   produits qui sont à 5,5 % ou à 10 % en métropole, et rien ne dit lequel revient à chacun ;
	 * - depuis ou vers une zone qui n'a que le 0 % (`isVatZoneWithoutRates()`), ou vers une adresse
	 *   sans grille, toute clé devient inconnue : un 0 % imposé par l'absence de TVA ou choisi là où
	 *   aucun régime n'a été lu ne dit rien du taux de chaque produit, et aucune grille ne dit ce que
	 *   deviennent les autres.
	 */
	public static function getVatRealignment(?string $vatZoneFrom, ?string $vatZoneTo): array {

		if(self::isVatZoneChange($vatZoneFrom, $vatZoneTo) === FALSE) {
			return [];
		}

		if(self::isVatRealignmentUnknown($vatZoneFrom, $vatZoneTo)) {
			return array_fill_keys(array_diff(array_keys(self::getVatRatesByZone($vatZoneFrom)), [self::VAT_UNKNOWN]), self::VAT_UNKNOWN);
		}

		return match($vatZoneTo) {
			self::VAT_ZONE_DOM => [2 => 1, 3 => 1],
			self::VAT_ZONE_FR => [1 => self::VAT_UNKNOWN, 5 => self::VAT_UNKNOWN],
		};

	}

	/**
	 * Un changement qui rend tous les produits au taux inconnu (`getVatRealignment()`).
	 */
	private static function isVatRealignmentUnknown(?string $vatZoneFrom, ?string $vatZoneTo): bool {

		return (
			$vatZoneTo === NULL or
			self::isVatZoneWithoutRates($vatZoneFrom) or
			self::isVatZoneWithoutRates($vatZoneTo)
		);

	}

	/**
	 * Les déplacements de clés (`ProductLib::getVatMoves()`) lus en taux, pour les dire : les taux qui
	 * changent, du plus bas au plus haut, et ceux qui deviennent inconnus. Un taux qui ne change pas,
	 * dont le 0 %, n'est pas cité, et un produit déjà inconnu ne l'est pas davantage. L'inconnu se lit
	 * sur la clé et non sur le taux, que la grille d'une zone sans grille pose à 0.
	 */
	public static function getVatRateChanges(array $moves, string $vatZoneFrom, ?string $vatZoneTo): array {

		$vatRatesFrom = self::getVatRatesByZone($vatZoneFrom);
		$vatRatesTo = self::getVatRatesByZone($vatZoneTo);

		$changes = [];
		$unknown = [];

		foreach($moves as $vat => ['vat' => $vatTo, 'products' => $products]) {

			$vatRateFrom = $vatRatesFrom[$vat];
			$vatRateTo = $vatRatesTo[$vatTo];

			if($vatRateFrom === NULL) {
				continue;
			}

			if($vatTo === self::VAT_UNKNOWN) {
				$unknown[] = ['from' => $vatRateFrom, 'products' => $products];
			} else if($vatRateFrom !== $vatRateTo) {
				$changes[] = ['from' => $vatRateFrom, 'to' => $vatRateTo, 'products' => $products];
			}

		}

		usort($changes, fn(array $change1, array $change2) => $change1['from'] <=> $change2['from']);
		usort($unknown, fn(array $unknown1, array $unknown2) => $unknown2['from'] <=> $unknown1['from']);

		return [$changes, $unknown];

	}

	/**
	 * Le changement de zone tel que l'avertissement et le message le disent (`\product\VatZoneUi`),
	 * d'après les déplacements de clés des produits (`ProductLib::getVatMoves()`). Le nombre de tous
	 * les produits dit si ceux qui changent sont tous les produits de la structure.
	 */
	public static function getVatZoneChange(\structure\Structure $eStructureFrom, \structure\Structure $eStructureTo, array $moves): array {

		$vatZoneFrom = $eStructureFrom->getVatZone();
		$vatZoneTo = $eStructureTo->getVatZone();

		[$changes, $unknown] = self::getVatRateChanges($moves, $vatZoneFrom, $vatZoneTo);

		return [
			'vatZoneFrom' => $vatZoneFrom,
			'vatZoneTo' => $vatZoneTo,
			'vatCountryFrom' => $eStructureFrom->getVatCountry(),
			'vatCountryTo' => $eStructureTo->getVatCountry(),
			'changes' => $changes,
			'unknown' => $unknown,
			'products' => array_sum(array_column($moves, 'products')),
			'allUnknown' => self::isVatRealignmentUnknown($vatZoneFrom, $vatZoneTo),
		];

	}

	/**
	 * Le taux que prennent les nouveaux produits, d'après le taux par défaut des ventes. Un taux
	 * inconnu n'est pas un taux de départ, même quand la grille d'une zone sans grille le compte à 0.
	 */
	public static function getStartVatRate(?int $defaultVat, ?string $vatZone): ?float {

		if($defaultVat === NULL or $defaultVat === self::VAT_UNKNOWN) {
			return NULL;
		}

		return self::getVatRatesByZone($vatZone)[$defaultVat];

	}

	/**
	 * Le taux par défaut des ventes suit les correspondances, sauf quand il était le taux de départ de
	 * l'ancienne zone ou qu'il deviendrait inconnu : il prend alors le taux de départ de la nouvelle,
	 * que le message du changement annonce aux nouveaux produits. Une zone qui part du taux inconnu
	 * n'a pas de départ à offrir : le taux par défaut y garde sa correspondance, comme les produits.
	 */
	public static function getDefaultVatRealigned(int $defaultVat, string $vatZoneFrom, ?string $vatZoneTo): int {

		$vatRealignment = self::getVatRealignment($vatZoneFrom, $vatZoneTo);
		$defaultVatRealigned = $vatRealignment[$defaultVat] ?? $defaultVat;
		$startVatTo = self::getStartVatByZone($vatZoneTo);

		if($defaultVatRealigned === self::VAT_UNKNOWN) {
			return $startVatTo;
		}

		if(
			$defaultVat === self::getStartVatByZone($vatZoneFrom) and
			$startVatTo !== self::VAT_UNKNOWN
		) {
			return $startVatTo;
		}

		return $defaultVatRealigned;

	}

	/**
	 * La Guyane, Mayotte et les territoires dont le régime n'est pas lu partagent la grille qui n'a que
	 * le 0 % et le taux inconnu (`getVatRatesByZone()`).
	 */
	private static function isVatZoneWithoutRates(?string $vatZone): bool {
		return in_array($vatZone, [self::VAT_ZONE_DOM_EXEMPT, self::VAT_ZONE_FR_UNKNOWN], TRUE);
	}

}
?>
