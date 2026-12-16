<?php
namespace aggregate;

/**
 * Les cultures de la communauté, mises à plat pour la bibliothèque de cultures.
 *
 * Une ligne par culture retenue, sur toutes les structures, reconstruite chaque
 * nuit par CultivationProjectionLib. La page lisait auparavant les tables vives —
 * mesuré à 1 120 981 lignes lues par affichage, dont un parcours complet de
 * `seriesTask` — pour un résultat que rien ne rendait dépendant de l'instant.
 *
 * ⚠ Une colonne de cette table ne doit jamais dépendre de l'échantillon ni d'un
 * réglage. Les valeurs qui se calculent sur l'échantillon filtré — plancher de
 * délai, plafond de créneau, parts de mode — changent avec les filtres et n'ont
 * donc pas de valeur fixe à stocker ; elles restent dans CultivationCropPlanLib. Les
 * seuils de CultivationSetting sont eux aussi appliqués à la lecture, ce qui permet de
 * les bouger sans reconstruire : c'est pourquoi on trouve ici l'altitude brute et
 * non son palier, le nombre de séries de la structure et non le verdict du seuil,
 * l'index de pépinière brut et non l'écart borné.
 *
 * Ne sont cuites que les règles qui ne sont pas des boutons : semaines aberrantes,
 * séries pérennes, fermes fermées, saisons à venir.
 */
class CultivationLib extends CultivationCrud {

	// Lignes par requête d'insertion. Une espèce en compte jusqu'à douze mille, ce qui
	// tiendrait dans un seul INSERT ici mais dépend d'un réglage serveur
	// (`max_allowed_packet`) qu'on ne maîtrise pas partout.
	private const CHUNK = 2000;

	/**
	 * Une plantation réunit le plant autoproduit et le plant acheté, et seulement eux : une culture plantée
	 * déclarée en semis ou sans origine ne dit pas d'où vient son plant.
	 */
	private const SEEDLINGS_PLANTING = [Cultivation::YOUNG_PLANT, Cultivation::YOUNG_PLANT_BOUGHT];

	/**
	 * Sélection explicite plutôt que getSelection() : `plant` est déjà le critère des
	 * requêtes, et `seriesCultivation` ne sert qu'à départager les égalités.
	 */
	private static function getSelectionCropPlan(): array {

		return [
			'id', 'seriesCultivation', 'structure',
			'startAction', 'mode', 'startWeek', 'month',
			'use', 'bedWidth', 'alleyWidth', 'rows', 'plantSpacing', 'density',
			'seedlingIndex',
			'harvestPeriod', 'harvestFrom', 'harvestTo', 'harvestCount', 'harvestWeeks', 'harvestDoneFrom', 'harvestDoneCount',
			'yieldExpected', 'mainUnit',
			'altitude', 'structureSeries',
		];

	}

	/**
	 * Les cultures d'une espèce qui emploient une variété, avec leur saison en plus de ce que
	 * rend getByPlant().
	 *
	 * Une culture à deux parts de la même variété ressort une fois, par l'index sur `id`.
	 */
	public static function getByVariety(\reference\Plant $ePlant, \reference\PlantVariety $ePlantVariety, ?string $action): \Collection {

		return Cultivation::model()
			->select([...self::getSelectionCropPlan(), 'season'])
			// `m2.plant` et `m2.online` ne filtrent rien de plus qu'une variété, qui n'a qu'une
			// espèce : ils donnent à la jointure l'index (plant, online), sans lequel `variety`
			// parcourt toutes les parts en ligne du parc.
			->join(CultivationVariety::model(), 'm1.id = m2.cultivation')
			->where('m2.plant', $ePlant['id'])
			->where('m2.online', TRUE)
			->where('m2.variety', $ePlantVariety['id'])
			->where('m1.online', TRUE)
			->where('m1.startAction', $action, if: $action !== NULL)
			->where('m1.seedling', 'IN', self::SEEDLINGS_PLANTING, if: $action === Cultivation::PLANTING)
			->getCollection(index: 'id');

	}

	/**
	 * Les cultures d'une espèce de référence, prêtes à agréger.
	 *
	 * Les seuls filtres posés ici sont ceux qui portent sur une colonne : ils
	 * réduisent le volume rendu sans rien décider. Tout le reste — altitude,
	 * mode, seuil de séries — se filtre à la lecture, dans
	 * CultivationCropPlanLib, parce que ce sont des réglages.
	 */
	public static function getByPlant(\reference\Plant $ePlant, ?string $action, ?string $seedling = NULL): \Collection {

		// Une origine du plant demandée ne réunit plus les deux : la croissance d'un plant acheté, déjà levé, ne dit rien de celle d'un plant semé sur place.
		$seedlings = ($seedling === NULL) ? self::SEEDLINGS_PLANTING : [$seedling];

		return Cultivation::model()
			->select(self::getSelectionCropPlan())
			->wherePlant($ePlant)
			->whereOnline(TRUE)
			->whereStartAction($action, if: $action !== NULL)
			->whereSeedling('IN', $seedlings, if: $action === Cultivation::PLANTING)
			->getCollection(index: 'id');

	}

	/**
	 * La conduite la plus pratiquée d'une espèce : son itinéraire et, parmi ses cultures plantées,
	 * l'origine de son plant.
	 *
	 * L'itinéraire sert de vue par défaut à une espèce que l'accueil ne montre pas, les autres
	 * s'ouvrant sur la conduite de l'accueil (CommunityLib::getFilters()). Une valeur en dur ne
	 * pouvait pas convenir : la courgette se plante à 94 %, la carotte se sème en
	 * place à 99 %, et ouvrir la carotte sur la plantation montrait 68 cultures au
	 * lieu de 4 943. L'origine du plant ne choisit aucune vue, la plantation réunissant
	 * les deux : elle donne le plant d'une série à créer, l'ail planté s'achetant
	 * à 95 %.
	 *
	 * Départage à la plantation et au plant autoproduit en cas d'égalité ou d'échantillon vide.
	 */
	public static function getDominantByPlant(\reference\Plant $ePlant): array {

		$cCultivation = Cultivation::model()
			->select([
				'startAction',
				'seedling',
				'total' => new \Sql('COUNT(*)', 'int'),
			])
			->wherePlant($ePlant)
			->whereOnline(TRUE)
			->group(['startAction', 'seedling'])
			->getCollection();

		$actions = [Cultivation::SOWING => 0, Cultivation::PLANTING => 0];
		$seedlings = [Cultivation::YOUNG_PLANT => 0, Cultivation::YOUNG_PLANT_BOUGHT => 0];

		foreach($cCultivation as $eCultivation) {

			$actions[$eCultivation['startAction']] += $eCultivation['total'];

			if($eCultivation['startAction'] === Cultivation::PLANTING and in_array($eCultivation['seedling'], array_keys($seedlings), TRUE)) {
				$seedlings[$eCultivation['seedling']] += $eCultivation['total'];
			}

		}

		return [
			'action' => ($actions[Cultivation::SOWING] > $actions[Cultivation::PLANTING]) ? Cultivation::SOWING : Cultivation::PLANTING,
			'seedling' => ($seedlings[Cultivation::YOUNG_PLANT_BOUGHT] > $seedlings[Cultivation::YOUNG_PLANT]) ? Cultivation::YOUNG_PLANT_BOUGHT : Cultivation::YOUNG_PLANT,
		];

	}

	/**
	 * Dépose d'un bloc les lignes d'une espèce, hors ligne.
	 *
	 * Écriture directe et par lot, à rebours de la règle du dépôt : cette table n'est
	 * la source de rien, elle ne porte ni règle de module, ni horodatage de mise à
	 * jour, ni journalisation, et personne ne la modifie à la main. Passer par
	 * create() ligne à ligne n'ajouterait aucune de ces choses, seulement 99 000
	 * requêtes par nuit.
	 */
	public static function createByPlant(\Collection $cCultivation): void {

		foreach(array_chunk($cCultivation->getArrayCopy(), self::CHUNK) as $chunk) {

			$cChunk = new \Collection($chunk);

			Cultivation::model()->insert($cChunk);

		}

	}

	/**
	 * Les lignes d'une espèce en cours de préparation.
	 *
	 * La reconstruction en a besoin pour rattacher les variétés : elles désignent une
	 * ligne de faits par son identifiant, et celui-ci n'est connu qu'une fois la ligne
	 * écrite. Le filtre hors ligne est ce qui distingue la version en préparation de
	 * celle que la page est en train de servir.
	 */
	public static function getOfflineByPlant(\reference\Plant $ePlant): \Collection {

		return Cultivation::model()
			->select(['id', 'structure', 'seriesCultivation'])
			->wherePlant($ePlant)
			->whereOnline(FALSE)
			->getCollection();

	}

	/**
	 * Jette la version en préparation.
	 *
	 * Appelée au début de la reconstruction : ce qui traîne hors ligne est le reliquat
	 * d'un passage interrompu, une version que personne n'a jamais servie et qui ne
	 * décrit plus l'état des tables vives.
	 */
	public static function deleteOffline(): void {

		Cultivation::model()
			->whereOnline(FALSE)
			->delete();

	}

	/**
	 * Jette la version en ligne, puis met la préparation à sa place.
	 *
	 * Les deux mouvements sont indissociables : entre les deux, l'espèce n'aurait
	 * aucune ligne à servir. C'est l'appelant qui les enferme dans une transaction.
	 */
	public static function deleteOnline(): void {

		Cultivation::model()
			->whereOnline(TRUE)
			->delete();

	}

	public static function publish(): void {

		Cultivation::model()
			->whereOnline(FALSE)
			->update(['online' => TRUE]);

	}

}
?>
