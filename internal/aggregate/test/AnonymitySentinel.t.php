<?php
namespace aggregate;

/**
 * Test-sentinelle : ce que les tables agrégées savent des structures, et qui les lit.
 *
 * `aggregate` met à plat des données de toutes les structures pour qu'une page les montre à
 * n'importe quelle autre. Deux régimes y cohabitent :
 *
 * - les cultures ne sont pas anonymisées en table : `structure` et `seriesCultivation` désignent une
 *   structure et l'une de ses cultures, et ce sont les seuils appliqués à la lecture
 *   (`CultivationSetting`) qui empêchent d'en isoler une ;
 * - les compositions ne portent aucun identifiant (`ANONYMOUS`) : aucune colonne ne mène à une
 *   structure, une vente ni un produit. Leurs colonnes réunies en désignent pourtant presque toujours
 *   une (semaine, valeur et nombre de lignes suffisent pour 2 419 compositions sur 2 522 en dev) :
 *   le seuil appliqué à la lecture reste leur protection aussi, et un identifiant ajouté la rendrait
 *   inutile.
 *
 * Trois choses peuvent donc rompre l'anonymat sans erreur et sans rien à l'écran le jour où elles
 * arrivent : une colonne qui en dit plus sur une structure, un identifiant ajouté à une table
 * anonymisée, et un nouveau lecteur qui n'applique pas les seuils.
 *
 * Le test déclare les colonnes et les lecteurs, avec leur raison, et compare dans les deux sens :
 *
 * 1. chaque colonne de chaque module du package, rangée dans une nature (`IDENTIFIER`, `REFERENCE`,
 *    `FACT`) ; une colonne qui mène à une structure est un identifiant, une table anonymisée n'en
 *    porte aucun, et une colonne texte n'est admise que si elle recopie le référentiel arbitré,
 *    jamais une saisie libre d'une structure ;
 * 2. chaque fichier hors du package qui nomme une classe de `aggregate`.
 *
 * Lancement : dev/test package=aggregate file=AnonymitySentinel
 */
class AnonymitySentinelTest extends \Test {

	/** Désigne une structure ou l'une de ses lignes : ne sort jamais d'un calcul qui applique les seuils. */
	const IDENTIFIER = 'identifier';

	/** Recopié du référentiel partagé, identique pour toutes les structures qui l'emploient. */
	const REFERENCE = 'reference';

	/** Une valeur de conduite ou de calendrier, sans identité propre. */
	const FACT = 'fact';

	/**
	 * Les modules anonymisés en table : aucune colonne `IDENTIFIER`.
	 */
	const ANONYMOUS = [
		'aggregate\Calendar',
		'aggregate\Composition',
		'aggregate\CompositionItem',
		'aggregate\Price',
		'aggregate\Sale',
		'aggregate\SaleTotal',
	];

	/**
	 * Les colonnes de chaque module, leur nature et leur raison.
	 */
	const COLUMNS = [
		'aggregate\Calendar' => [
			'id' => [self::FACT, 'clé de la ligne, refaite à chaque calcul'],
			'climate' => [self::FACT, 'l\'un des quatre climats du calendrier, où sont rangées des centaines de structures'],
			'plant' => [self::REFERENCE, 'espèce de référence (`plant.reference`), jamais l\'espèce propre d\'une structure'],
			'harvestWeeks' => [self::FACT, 'semaines de récolte habituelles de l\'espèce, retenues au-dessus d\'une part des structures qui la cultivent : aucune ne vient d\'une seule structure'],
			'weeks' => [self::FACT, 'les mêmes semaines, prolongées par la conservation du référentiel (`plant.storage`)'],
			'structures' => [self::FACT, 'nombre de structures derrière la ligne, celui de tous les climats en repli : un compte, lu par aucun écran'],
			'fallback' => [self::FACT, 'dit que la saison est celle de tous les climats, le climat seul comptant trop peu de structures'],
			'online' => [self::FACT, 'ligne au seuil de contributeurs, la seule que les lecteurs servent'],
		],
		'aggregate\Composition' => [
			'id' => [self::FACT, 'clé de la ligne, refaite chaque nuit dans un ordre mélangé, reliée à aucune vente'],
			'contributor' => [self::FACT, 'rang de la structure, tiré au mélange à chaque passage : compte les structures d\'une tranche pour appliquer le seuil ; le numéro change à chaque passage'],
			'composedProduct' => [self::FACT, 'rang du produit composé, tiré au mélange à chaque passage : reconnaît deux tailles de panier sans désigner un produit'],
			'year' => [self::FACT, 'année ISO de livraison'],
			'week' => [self::FACT, 'semaine ISO de livraison, la 53 rangée en 52'],
			'altitude' => [self::FACT, 'altitude brute de la structure, filtrée par paliers à la lecture'],
			'value' => [self::FACT, 'montant TTC constaté sur la composition, découpé en tranches à la lecture'],
			'lines' => [self::FACT, 'nombre de lignes de la composition, y compris celles sans espèce de référence'],
			'online' => [self::FACT, 'version servie ou en préparation'],
		],
		'aggregate\CompositionItem' => [
			'id' => [self::FACT, 'clé de la ligne, refaite chaque nuit'],
			'composition' => [self::FACT, 'composition anonymisée de rattachement, qui ne porte aucun identifiant'],
			'plant' => [self::REFERENCE, 'espèce de référence (`plant.reference`), jamais l\'espèce propre d\'une structure'],
			'quantity' => [self::FACT, 'quantité par panier dans l\'unité de la ligne, colisage compris'],
			'unit' => [self::REFERENCE, 'unité du référentiel (structure IS NULL) de même fqn, jamais le clone de la structure'],
			'online' => [self::FACT, 'version servie ou en préparation'],
		],
		'aggregate\Cultivation' => [
			'id' => [self::FACT, 'clé de la ligne, refaite à chaque nuit et reliée à aucune donnée vive'],
			'plant' => [self::REFERENCE, 'espèce de référence (`reference\Plant`), jamais l\'espèce propre d\'une structure'],
			'seriesCultivation' => [self::IDENTIFIER, 'départage les égalités dans CultivationCropPlanLib, jamais rendu à la page'],
			'structure' => [self::IDENTIFIER, 'compte les structures d\'un créneau pour appliquer les seuils, jamais rendu à la page'],
			'season' => [self::FACT, 'saison de la culture'],
			'startAction' => [self::FACT, 'semis direct ou plantation'],
			'seedling' => [self::FACT, 'itinéraire de pépinière'],
			'mode' => [self::FACT, 'mode de la série'],
			'use' => [self::FACT, 'planche ou bloc, porté par la série'],
			'bedWidth' => [self::FACT, 'largeur travaillée de la planche, en centimètres : c\'est elle qui groupe les conduites, et un groupe ne s\'affiche qu\'au-dessus du seuil de structures'],
			'alleyWidth' => [self::FACT, 'largeur du passe-pied, en centimètres, recopiée brute de la série. Elle ne sort pas : elle désigne avec la largeur la planche la plus pratiquée d\'une conduite, la conduite et non la planche passant le seuil de structures, sur laquelle se calcule sa densité (CultivationConductLib::getMostPracticedBed())'],
			'rows' => [self::FACT, 'nombre de rangs sur la planche'],
			'rowSpacing' => [self::FACT, 'écartement entre les rangs, en centimètres'],
			'plantSpacing' => [self::FACT, 'écartement sur le rang, en centimètres'],
			'density' => [self::FACT, 'densité de plantation par unité de surface, déjà calculée par la culture source'],
			'startWeek' => [self::FACT, 'semaine de départ ramenée dans l\'année'],
			'month' => [self::FACT, 'mois de la semaine de départ'],
			'seedlingIndex' => [self::FACT, 'semaine de semis en pépinière, en index continu'],
			'harvestPeriod' => [self::FACT, 'récolte prévue à la semaine ou au mois'],
			'harvestFrom' => [self::FACT, 'première semaine de récolte, en index continu'],
			'harvestTo' => [self::FACT, 'dernière semaine de récolte, en index continu'],
			'harvestCount' => [self::FACT, 'nombre de semaines de récolte'],
			'harvestWeeks' => [self::FACT, 'numéros des semaines de récolte'],
			'harvestDoneFrom' => [self::FACT, 'première semaine de récolte réalisée, en index continu, sur une saison close'],
			'harvestDoneCount' => [self::FACT, 'nombre de semaines de récolte réalisées, sur une saison close'],
			'yieldExpected' => [self::FACT, 'rendement attendu recopié brut de la culture source, protégé comme altitude par les seuils appliqués à la lecture'],
			'mainUnit' => [self::FACT, 'unité dans laquelle se compte le rendement : un objectif ne s\'agrège qu\'avec ceux de la même unité'],
			'altitude' => [self::FACT, 'altitude brute de la structure, filtrée par paliers à la lecture : un palier regroupe des centaines de structures'],
			'structureSeries' => [self::FACT, 'nombre de séries de la structure, comparé à un seuil à la lecture'],
			'online' => [self::FACT, 'version servie ou en préparation'],
			'createdAt' => [self::FACT, 'date de la projection, la même pour toutes les lignes d\'une nuit'],
		],
		'aggregate\CultivationVariety' => [
			'id' => [self::FACT, 'clé de la ligne, refaite à chaque nuit'],
			'cultivation' => [self::IDENTIFIER, 'ligne agrégée de rattachement, qui porte la structure et sa culture : rattache la variété à son créneau, jamais rendu à la page'],
			'plant' => [self::REFERENCE, 'espèce de référence'],
			'structure' => [self::IDENTIFIER, 'compte les structures qui emploient une variété pour appliquer les seuils, jamais rendu à la page'],
			'variety' => [self::REFERENCE, 'variété de référence, jamais la variété propre d\'une structure'],
			'name' => [self::REFERENCE, 'nom arbitré de la variété de référence'],
			'online' => [self::FACT, 'version servie ou en préparation'],
		],
		'aggregate\Harvesting' => [
			'id' => [self::FACT, 'clé de la ligne, refaite à chaque projection'],
			'structure' => [self::IDENTIFIER, 'la ferme qui a récolté : ne sort jamais de la table, la carte n\'en publie que des comptes de fermes distinctes à partir de PlantingSetting::MAP_REGION_FARMS, par PlantingLib::getDiscs()'],
			'department' => [self::REFERENCE, 'code de département lu sur la fiche de la ferme (`structure\\System.placeDepartment`), pris dans la liste partagée des départements de QuotationSetting::REGIONS'],
			'plant' => [self::REFERENCE, 'espèce de référence (`plant.reference`), jamais l\'espèce propre d\'une structure'],
			'date' => [self::FACT, 'jour de la récolte (`series\\Harvest.date`), qui ne sort de la table que par le jour moyen des autres fermes (PlantingLib::getAverageDays()), au même seuil d\'espèce'],
			'week' => [self::FACT, 'semaine ISO du jour, celle que lit la carte'],
			'online' => [self::FACT, 'version servie ou en préparation'],
		],
		'aggregate\Planting' => [
			'id' => [self::FACT, 'clé de la ligne, refaite à chaque projection'],
			'structure' => [self::IDENTIFIER, 'la ferme qui a planté : ne sort jamais de la table, la carte n\'en publie que des comptes de fermes distinctes à partir de PlantingSetting::MAP_REGION_FARMS, par PlantingLib::getDiscs()'],
			'department' => [self::REFERENCE, 'code de département lu sur la fiche de la ferme (`structure\\System.placeDepartment`), pris dans la liste partagée des départements de QuotationSetting::REGIONS'],
			'plant' => [self::REFERENCE, 'espèce de référence (`plant.reference`), jamais l\'espèce propre d\'une structure'],
			'date' => [self::FACT, 'jour de la plantation, qui ne sort de la table que par le jour moyen des autres fermes (PlantingLib::getAverageDays()), au même seuil d\'espèce'],
			'week' => [self::FACT, 'semaine ISO du jour, celle que lit la carte'],
			'online' => [self::FACT, 'version servie ou en préparation'],
		],
		'aggregate\Price' => [
			'id' => [self::FACT, 'clé de la ligne, refaite à chaque passage et reliée à aucune vente'],
			'week' => [self::FACT, 'semaine ISO du relevé, la 53 rangée en 52 comme pour une composition, et sans année : le prix est saisonnier et non millésimé'],
			'plant' => [self::REFERENCE, 'espèce de référence (`plant.reference`), jamais l\'espèce propre d\'une structure'],
			'unit' => [self::REFERENCE, 'unité du référentiel (structure IS NULL) de même fqn, jamais le clone de la structure'],
			'contributors' => [self::FACT, 'nombre de structures distinctes derrière la ligne : porte le seuil, et c\'est lui que online traduit'],
			'median' => [self::FACT, 'prix médian au détail des structures de la ligne, qui désignerait la seule structure d\'une ligne sous le seuil : c\'est le seuil qui l\'en empêche, comme pour la quantité d\'une ligne de panier'],
			'low' => [self::FACT, '10e centile du même relevé, sous le même seuil'],
			'high' => [self::FACT, '90e centile du même relevé, sous le même seuil'],
			'quantityMedian' => [self::FACT, 'quantité médiane vendue dans l\'unité de la ligne, sous le même seuil'],
			'online' => [self::FACT, 'le seuil de contributeurs, et non l\'état d\'une version comme sur les autres tables : une ligne sous le seuil est écrite et ne passera jamais en ligne'],
		],
		'aggregate\Sale' => [
			'id' => [self::FACT, 'clé de la case, refaite à chaque passage et reliée à aucune vente'],
			'plant' => [self::REFERENCE, 'espèce de référence (`plant.reference`), jamais l\'espèce propre d\'une structure'],
			'month' => [self::FACT, 'mois civil de livraison, sans année : une saison de vente et non un millésime'],
			'contributors' => [self::FACT, 'nombre de structures distinctes derrière la case, jamais sous le seuil : une case qui ne le passe pas n\'est pas écrite'],
			'amount' => [self::FACT, 'chiffre des structures de la case, qui en réunit au moins autant que le seuil'],
		],
		'aggregate\SaleTotal' => [
			'id' => [self::FACT, 'clé du total, refaite à chaque passage et reliée à aucune vente'],
			'plant' => [self::REFERENCE, 'espèce de référence du total d\'une espèce, vide pour le total d\'un mois ou de l\'année'],
			'month' => [self::FACT, 'mois civil du total d\'un mois, vide pour le total d\'une espèce ou de l\'année'],
			'contributors' => [self::FACT, 'nombre de structures distinctes derrière le total : un total n\'est écrit que si son reste, ce qu\'il ajoute aux cases servies, passe lui-même le seuil, donc jamais sous le seuil ni déductible par différence'],
			'amount' => [self::FACT, 'somme de toutes les cases du mois, de l\'espèce ou de l\'année, y compris celles sous le seuil que Sale n\'écrit pas'],
		],
		'aggregate\VarietyRating' => [
			'id' => [self::FACT, 'clé de la ligne, refaite à chaque vote'],
			'structure' => [self::IDENTIFIER, 'compte les structures qui notent une référence pour appliquer le seuil des avis, jamais rendu à la page'],
			'variety' => [self::IDENTIFIER, 'variété propre de la structure, qui ne sert qu\'à retrouver sa ligne à chaque vote, jamais rendue à la page'],
			'reference' => [self::REFERENCE, 'variété de référence notée'],
			'overall' => [self::FACT, 'note globale de la structure, rendue moyennée au-dessus du seuil de structures (`plant\\VarietyLib::getCommunityAverage()`)'],
			'criteria' => [self::FACT, 'notes par critère du référentiel, rendues moyennées critère par critère au-dessus du même seuil'],
			'updatedAt' => [self::FACT, 'heure du dernier vote, lue par aucun écran'],
		],
		'aggregate\VegetableHours' => [
			'id' => [self::FACT, 'clé de la ligne, refaite à chaque calcul'],
			'structure' => [self::IDENTIFIER, 'compte les structures de chaque nature de travail pour appliquer le plancher du groupe, jamais rendu à la page'],
			'year' => [self::FACT, 'année civile des feuilles de temps'],
			'fqn' => [self::REFERENCE, 'code de l\'une des catégories que le produit donne à chaque structure, NULL pour une catégorie qu\'elle s\'est créée : jamais son nom'],
			'hours' => [self::FACT, 'somme des heures de la structure dans la nature, rendue à la page seulement sommée sur le groupe, au-dessus du plancher'],
			'online' => [self::FACT, 'version servie ou en préparation'],
		],
		'aggregate\VegetablePlan' => [
			'id' => [self::FACT, 'clé de la ligne, refaite à chaque calcul'],
			'structure' => [self::IDENTIFIER, 'compte les structures du groupe au seuil de séries et au plancher, jamais rendu à la page'],
			'season' => [self::FACT, 'saison des séries'],
			'series' => [self::FACT, 'nombre de séries de la structure, comparé au seuil à la lecture'],
			'cultivations' => [self::FACT, 'nombre de cultures, rendu sommé sur le groupe'],
			'harvested' => [self::FACT, 'nombre de cultures récoltées, rendu sommé sur le groupe'],
			'species' => [self::FACT, 'nombre d\'espèces de référence, rendu en tranches au-dessus du plancher'],
			'area' => [self::FACT, 'surface développée, rendue en tranches au-dessus du plancher'],
			'greenhouse' => [self::FACT, 'surface développée sous abri, rendue en part par tranches au-dessus du plancher'],
			'online' => [self::FACT, 'version servie ou en préparation'],
			'createdAt' => [self::FACT, 'heure du passage qui a écrit la ligne, lue en minimum par saison pour dater l\'écran'],
		],
		'aggregate\VegetableSpecies' => [
			'id' => [self::FACT, 'clé de la ligne, refaite à chaque calcul'],
			'structure' => [self::IDENTIFIER, 'compte les structures qui cultivent une espèce pour appliquer le plancher, jamais rendu à la page'],
			'season' => [self::FACT, 'saison des cultures'],
			'plant' => [self::REFERENCE, 'espèce de référence'],
			'cultivations' => [self::FACT, 'nombre de cultures de l\'espèce, rendu sommé sur le groupe'],
			'months' => [self::FACT, 'mois de récolte prévus dans la saison, comptés par structure au-dessus du plancher'],
			'online' => [self::FACT, 'version servie ou en préparation'],
		],
	];

	/**
	 * Les fichiers hors du package qui nomment une classe de `aggregate`, et pourquoi ils le
	 * peuvent. Un lecteur ajouté ici doit passer par CultivationCropPlanLib, qui applique les
	 * seuils, ou dire pourquoi il n'en a pas besoin.
	 */
	const READERS = [
		'base/structure/page/community.p.php' => 'les fermes d\'un groupe : ne lit de VegetablePlan que la dernière saison en ligne de chaque membre qui partage sa production avec le groupe (VegetablePlanLib::getLastSeasons()), pour ouvrir son plan à cette saison ; rien d\'un autre membre ni d\'une structure hors du groupe, n\'affiche aucune valeur agrégée',
		'community/exploration/lib/Map.l.php' => 'la rubrique Carte de la communauté : lit les fermes par département par PlantingLib::getFarms() et ne rend que ce que PlantingLib::getMap() publie, par PlantingLib::getDiscs() qui applique les seuils de région, de département et d\'espèce ; Vos plantations ne lit que la ferme du lecteur, dans sa propre base, et le jour moyen des autres fermes par PlantingLib::getAverageDays(), au seuil d\'espèce',
		'community/exploration/test/Map.t.php' => 'éprouve dans sa transaction les seuils de la carte sur des fermes fictives et des lignes qu\'il dépose, n\'affiche rien',
		'community/exploration/test/MapProducers.t.php' => 'n\'interroge aucune table agrégée : relit la région d\'un département et la liste des régions de PlantingSetting pour vérifier les comptes de la carte des producteurs',
		'community/exploration/ui/Map.u.php' => 'n\'interroge rien : rend ce que MapLib lui passe, déjà passé par les seuils, et ne nomme le package que pour la liste des régions et les seuils, qu\'elle écrit sous la carte',
		'community/forum/ui/Farm.u.php' => 'n\'interroge aucune table agrégée : relit la région d\'un département et les départements de chaque région par PlantingSetting::getRegionByDepartment() et getDepartmentsByRegion() pour teinter et nommer la région sous les cartes d\'une fiche de ferme et d\'un itinéraire publié',
		'community/forum/lib/Itinerary.l.php' => 'n\'interroge aucune table agrégée : range et filtre les itinéraires publiés par région avec la liste des départements de PlantingSetting',
		'community/forum/page/itinerary.p.php' => 'n\'interroge aucune table agrégée : borne la région choisie aux régions de PlantingSetting::getDepartmentsByRegion()',
		'community/forum/test/Itinerary.t.php' => 'n\'interroge aucune table agrégée : parcourt les régions de PlantingSetting pour vérifier qu\'aucune ne montre un itinéraire sans département, n\'affiche rien',
		'community/forum/lib/Showcase.l.php' => 'n\'interroge aucune table agrégée : range les instantanés par région avec la liste des départements de PlantingSetting::getDepartmentsByRegion()',
		'community/forum/lib/Sighting.l.php' => 'n\'interroge aucune table agrégée : relit la liste des départements par région et l\'âge minimal des fermes de PlantingSetting, pour appliquer aux alertes ses propres seuils de ForumSetting',
		'community/forum/module/Profile.e.php' => 'n\'interroge aucune table agrégée : borne la région choisie aux régions de PlantingSetting::getDepartmentsByRegion()',
		'community/forum/page/index.p.php' => 'n\'interroge aucune table agrégée : borne le jeton de retour d\'une fiche ouverte depuis la carte des producteurs aux régions de PlantingSetting::getDepartmentsByRegion()',
		'community/forum/page/map.p.php' => 'n\'interroge aucune table agrégée : relit la région d\'un département par PlantingSetting::getRegionByDepartment() pour revenir à la carte des alertes',
		'commercialisation/selling/lib/CompositionProjection.l.php' => 'projette la nuit les paniers des structures consentantes dans Composition et CompositionItem, sans identifiant de structure, de vente ni de produit, n\'affiche rien : le seuil s\'applique à la lecture, par CompositionSourceLib',
		'commercialisation/selling/lib/PriceProjection.l.php' => 'projette la nuit les prix au détail des structures consentantes dans Price, sans identifiant de structure, n\'affiche rien : le seuil de structures s\'applique à la lecture',
		'commercialisation/selling/lib/SaleProjection.l.php' => 'projette la nuit les saisons de vente des structures consentantes dans Sale et SaleTotal, sans identifiant de structure, n\'affiche rien : le seuil s\'applique à la lecture',
		'commercialisation/selling/test/CompositionProjection.t.php' => 'rejoue la projection des compositions dans sa transaction et la compare aux ventes, n\'affiche rien',
		'commercialisation/selling/test/PriceProjection.t.php' => 'rejoue la projection des prix dans sa transaction et la compare aux ventes, n\'affiche rien',
		'commercialisation/selling/test/SaleProjection.t.php' => 'rejoue la projection des saisons de vente dans sa transaction et la compare aux ventes, n\'affiche rien',
		'main/presentation/ui/Data.u.php' => 'la page /presentation/data : n\'interroge rien, elle écrit les seuils de CultivationSetting en lisant les constantes, pour que ce qu\'elle promet suive ce que le code applique',
		'production/series/test/StructureHistory.t.php' => 'éprouve dans sa transaction l\'historique d\'une structure, lu dans ses propres tables et rendu à elle seule, sans seuil puisqu\'il ne montre rien d\'une autre, n\'affiche rien',
		'production/series/lib/Nursery.l.php' => 'la Pépinière d\'une structure : n\'interroge aucune table agrégée, elle relit les bornes d\'écart entre semis et plantation de CultivationSetting (SEEDLING_GAP_MIN et _MAX) pour écarter les saisies contradictoires de ses propres séries',
		'production/plant/page/community.p.php' => 'la bibliothèque de cultures : le plan, la liste des variétés et la fiche d\'une variété par CultivationCropPlanLib, qui applique les seuils aux créneaux, aux cohortes, à la liste, à la fiche et, sous un filtre, l\'itinéraire ou le plant le moins pratiqué, ou un petit échantillon, au calendrier ; les comptes de fermes et de cultures de la tête de page restent sans seuil, celui des variétés suit la liste',
		'production/plant/lib/Community.l.php' => 'les filtres de la bibliothèque : la conduite la plus pratiquée de l\'espèce, un compte sur toutes les structures qui ne rend qu\'un itinéraire et un plant ; le plan par CultivationCropPlanLib, qui applique les seuils ; les durées estimées dans le lieu de la structure par CultivationCropPlanLib::getDurations(), qui n\'en donne aucune sous SLOT_STRUCTURES_MIN structures (getDurations(), getPlace()), rendues à la frise du formulaire d\'une série avec l\'historique de la structure, lu dans ses seules tables par CultivationCropPlanLib::getStructureHistory() ; pour le menu Source des données de la frise, les mêmes durées par lieu, le lieu de la structure avec ses replis et chaque palier, climat et l\'ensemble sans repli, par CultivationCropPlanLib::getDurationsAndSeasonsByPlaces(), qui ne donne ni durée ni compte de fermes sous SLOT_STRUCTURES_MIN structures (getDurationsBySources()), et pour chacun la saison de chaque mois d\'implantation, qui ne dit rien d\'un mois sous SLOT_STRUCTURES_MIN structures et au-dessus un seul état, sous abri ou plein champ, au seuil de SEASON_GREENHOUSE_SHARE_MIN (getSeasons()) ; la bibliothèque lue par l\'API et l\'assistant IA (getCropPlanForApi()), le plan de la page par CultivationCropPlanLib, dont elle ne rend que les créneaux du calendrier avec leurs variétés et les conduites, passés par les seuils, et les comptes de fermes et de cultures de la tête de page, sans seuil comme à la page',
		'production/plant/api/Plant_0_1beta.a.php' => 'la bibliothèque de cultures par l\'API : n\'interroge aucune table agrégée, borne ses filtres aux climats et aux paliers d\'altitude de CultivationSetting et rend ce que CommunityLib::getCropPlanForApi() lui passe',
		'production/plant/ui/Dev.o.php' => 'n\'interroge rien : documente la route de la bibliothèque de cultures avec les climats, les paliers d\'altitude et les seuils de CultivationSetting, qu\'elle écrit au lieu de les cacher',
		'production/plant/test/PlantCommunityApi.t.php' => 'compare la route de la bibliothèque au plan que CultivationCropPlanLib rend à la page, déjà passé par les seuils, et vérifie les seuils de CultivationSetting sur sa réponse, n\'affiche rien',
		'connector/mcp/Mcp.s.php' => 'n\'interroge rien : borne les arguments de l\'outil bibliotheque aux climats de CultivationSetting',
		'connector/mcp/ui/Tool.u.php' => 'n\'interroge rien : écrit dans les textes de l\'outil bibliotheque le seuil de la part sous abri et les largeurs de planche de CultivationSetting',
		'connector/mcp/test/ToolsLibrary.t.php' => 'joue l\'outil bibliotheque, qui lit la route de la bibliothèque, et compare ses paliers d\'altitude à ceux de CultivationSetting, n\'affiche rien',
		'production/series/ui/Cultivation.u.php' => 'la frise du formulaire de création : n\'interroge aucune table agrégée, elle relit SLOT_STRUCTURES_MIN de CultivationSetting pour dire « moins de 10 fermes » d\'un lieu dont getDurationsBySources() ne rend aucun compte',
		'production/plant/ui/Community.u.php' => 'n\'interroge rien : rend ce que la page lui passe, créneaux, cohortes et conduites passés par les seuils de CultivationCropPlanLib et de CultivationConductLib, le calendrier aussi sous un filtre, l\'itinéraire ou le plant le moins pratiqué, ou un petit échantillon, les comptes de fermes et de cultures de la tête de page tels quels, sans seuil, celui des variétés tel que la liste le seuille, et le calendrier d\'un échantillon d\'au moins VARIETY_STRUCTURES_MIN structures de l\'itinéraire et du plant les plus pratiqués, sans filtre tel quel, semaine par semaine. Elle ne nomme le package que pour des constantes et des libellés, jamais pour interroger : les libellés du mode de culture, leur ordre (CultivationConductLib::MODES), les climats de Calendar et les seuils eux-mêmes, qu\'elle écrit sous le bloc des conduites au lieu de les cacher (arbitré le 2026-09-20 : « le seuil d\'anonymat s\'affiche au lieu d\'être caché »)',
		'production/plant/lib/CommunityMonth.l.php' => 'l\'année de la communauté et les espèces d\'un mois, par CultivationMonthLib, qui applique les seuils d\'un créneau à chaque case',
		'production/plant/lib/CommunityHome.l.php' => 'les espèces d\'un mois en implantation ou en récolte, par CultivationMonthLib, qui applique à chaque case les seuils de l\'accueil : VARIETY_STRUCTURES_MIN structures sur l\'échantillon de la conduite, VARIETY_MONTH_STRUCTURES_MIN sur le mois, sans part minimale (CultivationCropPlanLib::isHomeMonthShown())',
		'production/plant/test/CommunityCalendar.t.php' => 'construit des cultures fictives qu\'il n\'écrit pas, les fait passer par CultivationCropPlanLib::getCropPlanOn(), qui applique les seuils, et vérifie le rendu du Calendrier de l\'espèce, n\'affiche rien',
		'production/plant/test/CommunityHome.t.php' => 'compare ce que l\'arrivée rend aux deux tableaux qu\'elle lit, tous deux déjà passés par les seuils',
		'production/plant/test/CommunityKeepScroll.t.php' => 'n\'interroge aucune table agrégée : prend un climat de Calendar pour bâtir les adresses attendues des filtres de la bibliothèque, n\'affiche rien',
		'production/plant/lib/Variety.l.php' => 'écrit à chaque vote la ligne de la variété dans VarietyRating, compte les lignes pour la barre de la campagne, et ne rend la note globale d\'une référence qu\'au-dessus du seuil de structures (getCommunityAverage()), lue chez les seules structures consentantes (VarietyRatingLib::getByReferences())',
		'production/plant/lib/VarietyRating.l.php' => 'la fiche d\'une variété de la bibliothèque : la note globale et chaque critère passés par le même seuil de structures, lus chez les seules structures consentantes (VarietyRatingLib::getByReferences())',
		'production/plant/test/VarietyRatingCommon.t.php' => 'éprouve dans sa transaction que la ligne de la table suit les gestes de notation d\'une variété, n\'affiche rien',
		'production/plant/test/VarietyCommunityRating.t.php' => 'éprouve dans sa transaction les seuils et le consentement des avis, et vérifie que la table ne porte pas le commentaire, n\'affiche rien',
		'production/plant/page/cron/community.p.php' => 'lance les projections nocturnes des cultures, des compositions, des prix, des saisons de vente et de l\'année en cours du tableau de bord maraîchage (et de l\'année écoulée le 1er janvier), n\'affiche rien',
		'production/plant/test/CommunitySlotCreate.t.php' => 'construit à la main, sans rien lire ni écrire, les cultures agrégées d\'une conduite, pour comparer sa carte (CultivationConductLib::getConducts()) au menu « Reprendre une densité », n\'affiche rien',
		'production/plant/test/CommunityDuration.t.php' => 'compare les durées de la structure à celles de CultivationCropPlanLib::getDurations() dans son lieu, réécrit dans sa transaction, n\'affiche rien',
		'production/plant/test/CommunityDefaultPlant.t.php' => 'remplace dans sa transaction les lignes des espèces qu\'il éprouve et joue la route de la bibliothèque, n\'affiche rien',
		'production/plant/test/CommunityTabDefault.t.php' => 'remplace dans sa transaction les lignes des espèces qu\'il éprouve et joue la route de la bibliothèque pour lire l\'onglet ouvert d\'abord, n\'affiche rien',
		'production/series/lib/VegetableDashboard.l.php' => 'le tableau de bord maraîchage d\'un groupe : applique à la lecture le seuil de séries et le plancher (`VegetableDashboardLib::FLOOR`) à toute valeur rendue',
		'production/series/test/VegetableDashboard.t.php' => 'refait dans sa transaction les lignes des structures du groupe qu\'il éprouve, n\'affiche rien',
		'production/series/test/VegetableDashboardFixture.t.php' => 'sème le décor du tableau de bord et projette ses seules structures, n\'affiche rien',
		'production/toolbox/lib/Composition.l.php' => 'la règle de composition des paniers : ne lit l\'agrégé que par CompositionSourceLib, qui applique le seuil de structures ou de contributeurs à la disponibilité, aux quantités et à la part à la semaine ; la part à l\'année est un rapport sur tous les paniers en ligne, modulée par le poids d\'un mois dans les ventes d\'une espèce, lu sur les seules cases au seuil et sur des totaux qui ne s\'écrivent que derrière une case au seuil ; rien de ce qui est lu ne se rattache à une structure. Le calendrier type se lit par CalendarLib::getByClimate() et, pour la liste des espèces qu\'il date, par CalendarLib::getPlantIds(), qui ne servent que les lignes au seuil, et CalendarLib::getClimate() ne lit que la structure qui ouvre son propre départ ; CalendarProjectionLib::PIECE_MIN, la seule constante qu\'il lit de la projection, est le nombre de semaines sous lequel un morceau de saison se retire (r72)',
		'production/toolbox/page/compositionFormula.p.php' => 'le panneau « Ajouter une formule » : écrit sous le champ prix l\'intervalle du premier au troisième quartile de tous les paniers partagés en ligne (`CompositionSourceLib::getBasketPriceQuartiles()`), une position dans la distribution nationale qui ne se rattache à aucune structure, sans rien proposer dans le champ ; c\'est le seul écran qui les dise',
		'production/toolbox/test/CompositionFixture.t.php' => 'écrit dans la transaction du cas les paniers de SLOT_STRUCTURES_MIN contributeurs numérotés, que l\'agrégé ne relie à aucune structure, et pose dans la mémoire de CompositionLib::getSource() une source inventée, sans lire aucune table, n\'affiche rien',
		'production/toolbox/test/CompositionFrequency.t.php' => 'module un relevé construit à la main par CompositionSourceLib::applySeasonality(), appelée par réflexion, sans lire aucune table, n\'affiche rien',
		'production/toolbox/test/CompositionRule.t.php' => 'éprouve la règle et « Recommencer » dans sa transaction, n\'affiche rien',
		'production/toolbox/test/CompositionSeasonShort.t.php' => 'n\'interroge rien : compare le seuil des morceaux courts à la constante CalendarProjectionLib::PIECE_MIN, n\'affiche rien',
		'migration/2026-12-13-paniers-calendrier-de-depart.php' => 'n\'interroge aucune ligne agrégée : sème Calendar depuis le fichier figé par CalendarLib::seed() sur une table vide, compte ses lignes pour savoir s\'il a à jouer, n\'affiche rien',
	];

	private function getModules(): array {

		$modules = [];

		foreach(glob(\Package::getPath('aggregate').'/module/*.m.php') as $file) {
			$modules[] = 'aggregate\\'.basename($file, '.m.php');
		}

		sort($modules);

		return $modules;

	}

	public function testColumnsAreDeclared(): void {

		$modules = $this->getModules();

		$this->assertEquals(array_keys(self::COLUMNS), $modules, 'modules du package face à la déclaration');

		foreach($modules as $module) {

			$properties = $module::model()->getProperties();
			$declared = array_keys(self::COLUMNS[$module] ?? []);

			$undeclared = array_diff($properties, $declared);
			$stale = array_diff($declared, $properties);

			$this->assertEquals([], array_values($undeclared), $module.' : colonne non déclarée, dire ce qu\'elle révèle d\'une structure : '.implode(', ', $undeclared));
			$this->assertEquals([], array_values($stale), $module.' : déclaration périmée, la colonne n\'existe plus : '.implode(', ', $stale));

		}

	}

	/**
	 * Une colonne qui mène à une structure est un identifiant, qu'elle la désigne directement ou
	 * par une ligne agrégée qui en porte un : la déclarer en `FACT` la ferait passer pour une
	 * valeur sans identité. Une colonne entière (`seriesCultivation`) ne se relie à rien que le
	 * modèle sache nommer, sa nature reste celle de la déclaration.
	 */
	public function testLinksToStructureAreIdentifiers(): void {

		$found = [];

		foreach($this->getModules() as $module) {

			$mModule = $module::model();

			foreach($mModule->getProperties() as $property) {

				if(str_starts_with($mModule->getPropertyType($property), 'element') === FALSE) {
					continue;
				}

				$target = $mModule->getProperty($property)[1];

				if(
					$target === 'structure\Structure' or
					in_array(self::IDENTIFIER, array_column(self::COLUMNS[$target] ?? [], 0), TRUE)
				) {
					$found[$module.'.'.$property] = self::COLUMNS[$module][$property][0] ?? NULL;
				}

			}

		}

		$this->assertTrue(count($found) >= 3, 'le relevé doit trouver les deux `structure` et `CultivationVariety.cultivation`');

		$notIdentifier = array_keys(array_filter($found, fn($nature) => $nature !== self::IDENTIFIER));

		$this->assertEquals([], $notIdentifier, 'colonne qui mène à une structure sans être déclarée identifiant : '.implode(', ', $notIdentifier));

	}

	public function testAnonymousModulesHaveNoIdentifier(): void {

		$modules = $this->getModules();

		$missing = array_diff(self::ANONYMOUS, $modules);

		$this->assertEquals([], array_values($missing), 'module anonymisé déclaré qui n\'existe plus : '.implode(', ', $missing));

		$found = [];

		foreach(array_intersect(self::ANONYMOUS, $modules) as $module) {

			foreach(self::COLUMNS[$module] ?? [] as $property => [$nature]) {

				if($nature === self::IDENTIFIER) {
					$found[] = $module.'.'.$property;
				}

			}

		}

		$this->assertEquals([], $found, 'identifiant dans une table anonymisée, aucun seuil ne le protège : '.implode(', ', $found));

	}

	public function testTextColumnsComeFromReference(): void {

		$found = [];

		foreach($this->getModules() as $module) {

			$mModule = $module::model();

			foreach($mModule->getProperties() as $property) {

				$type = $mModule->getPropertyType($property);

				if(str_starts_with($type, 'text') or $type === 'editor') {
					$found[$module.'.'.$property] = self::COLUMNS[$module][$property][0] ?? NULL;
				}

			}

		}

		$this->assertTrue($found !== [], 'le relevé doit trouver les colonnes texte de CultivationVariety');

		$free = array_keys(array_filter($found, fn($nature) => $nature !== self::REFERENCE));

		$this->assertEquals([], $free, 'colonne texte qui ne recopie pas le référentiel : '.implode(', ', $free));

	}

	public function testReadersAreDeclared(): void {

		$package = substr(\Package::getPath('aggregate'), strlen(\dev\SentinelLib::getRoot()) + 1).'/';
		$found = [];

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(str_starts_with($file, $package)) {
				continue;
			}

			foreach(\dev\SentinelLib::getTokens(file_get_contents($path)) as [$type, $text]) {

				if(
					($type === T_NAME_FULLY_QUALIFIED or $type === T_NAME_QUALIFIED) and
					str_starts_with(ltrim($text, '\\'), 'aggregate\\')
				) {
					$found[] = $file;
					break;
				}

			}

		}

		$undeclared = array_diff($found, array_keys(self::READERS));
		// Un lecteur privé que l'export retire de la copie publiée ne s'y lit plus : il reste déclaré pour le dépôt de l'équipe.
		$stale = array_filter(
			array_diff(array_keys(self::READERS), $found),
			fn(string $file) => \dev\SentinelLib::isRemovedByExport($file) === FALSE
		);

		$this->assertEquals([], array_values($undeclared), 'nouveau lecteur des tables agrégées, dire comment il applique les seuils : '.implode(', ', $undeclared));
		$this->assertEquals([], array_values($stale), 'lecteur déclaré qui ne lit plus les tables agrégées : '.implode(', ', $stale));

	}

}
?>
