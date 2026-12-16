<?php
namespace toolbox;

class ToolboxSetting extends \Settings {

	/**
	 * L'inventaire des outils de la Boite à outils. Un outil n'est pas un module : il est l'une de ces
	 * valeurs, qui le nomme partout, dans les outils d'une structure (`structure\Feature.hasToolbox`)
	 * comme dans ceux qu'une personne épingle à son menu (`structure\Member.viewToolboxFavorites`).
	 * L'ordre de `TOOLS` est celui des cartes de la Boite à outils.
	 */
	const TOOL_RAIN = 'rain';
	const TOOL_BASKET = 'basket';
	const TOOL_TREATMENT = 'treatment';
	const TOOL_DENSITY = 'density';
	const TOOL_CATALOG = 'catalog';
	const TOOL_MAINTENANCE = 'maintenance';
	const TOOL_WATER = 'water';
	const TOOL_FERTILIZATION = 'fertilization';
	const TOOL_AID = 'aid';

	const TOOLS = [
		self::TOOL_RAIN,
		self::TOOL_BASKET,
		self::TOOL_TREATMENT,
		self::TOOL_DENSITY,
		self::TOOL_CATALOG,
		self::TOOL_MAINTENANCE,
		self::TOOL_WATER,
		self::TOOL_FERTILIZATION,
		self::TOOL_AID,
	];

	/**
	 * Un outil ouvert est un outil que la Boite propose à la personne connectée : sa carte, son favori
	 * et les gestes de son en-tête. Sa page peut s'ouvrir plus largement, jamais plus étroitement, sans
	 * quoi une entrée mènerait à une page refusée. Tout outil est ouvert, sauf les paniers, réservés
	 * aux gestionnaires des structures productrices (`Structure::acceptComposition()`), comme leur page.
	 *
	 * La question se pose à l'écriture d'un favori (`structure\Member::properties()`) et à sa lecture
	 * (`ToolLib::getFavorites()`) : un favori posé quand l'outil était ouvert survit à sa fermeture, que
	 * la structure cesse de produire ou que la personne perde la gestion, et le menu proposerait alors
	 * ce que la Boite ne propose plus.
	 */
	public static function isOpen(\structure\Structure $eStructure, string $tool): bool {

		return match($tool) {
			self::TOOL_BASKET => ($eStructure->acceptComposition() and $eStructure->canManage()),
			self::TOOL_AID => \structure\StructureSetting::hasAidPackage(),
			self::TOOL_RAIN, self::TOOL_TREATMENT, self::TOOL_DENSITY, self::TOOL_CATALOG, self::TOOL_MAINTENANCE, self::TOOL_WATER, self::TOOL_FERTILIZATION => TRUE
		};

	}

	/**
	 * Les outils qu'une personne peut épingler à son menu (arbitrage QO2 A de la planche pf-outils) :
	 * l'onglet Boite à outils les montre en sous-menu, et au-delà le menu de la production s'allongerait
	 * pour des outils qu'on ouvre de toute façon depuis la Boite à outils.
	 */
	const FAVORITES_MAX = 3;

	/**
	 * Les produits autorisés par page (retour du 29/09, « ajoute une pagination à 100 ») :
	 * sans critère, la liste porte tout le catalogue, plus de mille produits.
	 */
	const CATALOG_PER_PAGE = 100;

	/**
	 * Les lignes de l'historique d'un matériel par page (retour du 01/10, « pagination à 20
	 * entrées sur la table d'historique des interventions ») : un relevé par jour l'allonge vite.
	 */
	const MAINTENANCE_HISTORY_PER_PAGE = 20;

	/**
	 * Le poids courant d'une unité du panier, en kilos, par espèce du référentiel partagé
	 * (`plant\Plant.fqn`) puis par unité (`product\Unit.fqn`) : le dernier recours du poids d'une
	 * pièce ou d'une botte (`CompositionLib::getWeightReference()`), quand ni la structure ni ses
	 * cultures n'en disent un. Les chiffres sont posés par Ouvretaferme pour ne pas demander ce poids
	 * à chacun (arbitrage L3 du 24/09, validés le même jour, tels que proposés).
	 *
	 * Ils partent des poids que les cultures de la communauté portent (relevé du 24/09, 15 structures,
	 * la médiane arrondie quand plusieurs structures pèsent la même espèce), et d'une valeur courante
	 * pour les espèces que la communauté sert à la botte ou à la pièce sans jamais les peser (herbes,
	 * choux, courge, radis rave). La tomate à la pièce n'y est pas : son poids varie trop d'une
	 * variété à l'autre pour qu'un chiffre commun veuille dire quelque chose.
	 */
	const COMPOSITION_WEIGHTS = [
		'ail' => ['bunch' => 0.15, 'one' => 0.05],
		'basilic' => ['bunch' => 0.1],
		'betterave' => ['bunch' => 0.5],
		'blette' => ['bunch' => 0.4],
		'carotte' => ['bunch' => 0.5],
		'chou-blanc' => ['one' => 1.5],
		'chou-pak-choi' => ['one' => 0.3],
		'chou-pe-tsai' => ['one' => 1.0],
		'chou-rave' => ['one' => 0.4],
		'ciboule-de-chine' => ['bunch' => 0.1],
		'ciboulette' => ['bunch' => 0.1],
		'concombre' => ['one' => 0.4],
		'coriandre' => ['bunch' => 0.1],
		'courge' => ['one' => 1.5],
		'fenouil' => ['one' => 0.25],
		'laitue' => ['one' => 0.3],
		'melon' => ['one' => 1.5],
		'navet' => ['bunch' => 0.5],
		'oignon' => ['bunch' => 0.3],
		'persil' => ['bunch' => 0.1],
		'poireau' => ['bunch' => 0.5],
		'radis-botte' => ['bunch' => 0.3],
		'radis-rave' => ['one' => 0.4],
	];

}
?>
