<?php
namespace aggregate;

/**
 * Le résumé « Densité et rendement attendu moyens » d'une espèce dit la densité de ses cartes,
 * sur la page telle qu'une structure l'ouvre : la pomme de terre, en plein champ, sur les planches
 * de 75-80 cm, vue de F1 du décor.
 *
 * Le cas est celui qui a fait arbitrer la règle le 2026-11-06 : le résumé disait 6,63, la moyenne
 * des densités saisies, quand la carte la plus pratiquée disait 5,56. Ce qu'il éprouve est la chaîne
 * entière de la page, filtres compris, à partir des lignes que lit la page. Deux conduites de cinq
 * structures du décor s'y ajoutent dans la transaction, pour que la page ait toujours au moins deux
 * cartes, sur une base où la projection n'a jamais tourné comme sur la dev de l'équipe, où elles se
 * mêlent aux cultures agrégées. CultivationConduct éprouve la règle elle-même, sur des cultures posées.
 *
 * Lancement : dev/test package=aggregate file=CultivationConductSummary
 */
class CultivationConductSummaryTest extends \dev\TransactionTest {

	/**
	 * La largeur de planche de la page, posée par l'adresse plutôt que lue du réglage de F1.
	 */
	const BED_WIDTH = 75;

	/**
	 * L'espèce du référentiel, pratiquée en plein champ par assez de fermes pour avoir plusieurs
	 * cartes de densités différentes.
	 */
	const PLANT = 'pomme-de-terre';

	/**
	 * Les structures de production du décor qui portent les cultures semées, cinq par conduite :
	 * CultivationSetting::CONDUCT_STRUCTURES_MIN, sous lequel une conduite n'a pas de carte.
	 */
	const STRUCTURES = [
		\structure\FixtureLib::F1, \structure\FixtureLib::F2, \structure\FixtureLib::F3, \structure\FixtureLib::F4, \structure\FixtureLib::F5,
		\structure\FixtureLib::F6, \structure\FixtureLib::F7, \structure\FixtureLib::F8, \structure\FixtureLib::F9, \structure\FixtureLib::F10,
	];

	private \structure\Structure $eStructure;

	protected function getTransactionModel(): \ModuleModel {
		return Cultivation::model();
	}

	/**
	 * Les filtres partent de la configuration du plan, qui vit dans la base de la structure. La base
	 * s'ouvre ici, avant la transaction de la méthode, parce que sa migration peut émettre un DDL, qui
	 * validerait les cultures semées.
	 */
	public function init(): void {

		$this->eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		if($this->eStructure->notEmpty()) {
			\structure\StructureLib::connectDatabase($this->eStructure, migrate: TRUE);
		}

	}

	/**
	 * Deux conduites en plein champ sur des planches de 75 cm à passe-pied de 45 cm, deux rangs à 30
	 * et à 40 cm, dans les lignes que pose la projection de nuit.
	 */
	private function seedConducts(\reference\Plant $ePlant): void {

		$conducts = [[30.0, 5.56], [40.0, 4.17]];

		foreach(self::STRUCTURES as $position => $structureId) {

			[$plantSpacing, $density] = $conducts[intdiv($position, CultivationSetting::CONDUCT_STRUCTURES_MIN)];

			$eCultivation = new Cultivation([
				'plant' => $ePlant,
				'seriesCultivation' => 2147480000 - $position,
				'structure' => new \structure\Structure(['id' => $structureId]),
				'season' => 2025,
				'startAction' => Cultivation::PLANTING,
				'seedling' => Cultivation::YOUNG_PLANT_BOUGHT,
				'mode' => Cultivation::OPEN_FIELD,
				'use' => Cultivation::BED,
				'bedWidth' => self::BED_WIDTH,
				'alleyWidth' => 45,
				'rows' => 2,
				'plantSpacing' => $plantSpacing,
				'density' => $density,
				'startWeek' => 14,
				'month' => 4,
				'harvestPeriod' => Cultivation::WEEK,
				'harvestFrom' => 28,
				'harvestTo' => 30,
				'harvestCount' => 3,
				'harvestWeeks' => [28, 29, 30],
				'mainUnit' => Cultivation::KG,
				'altitude' => 100,
				'structureSeries' => 50,
				'online' => TRUE,
				'createdAt' => '2026-01-01',
			]);

			// build() n'a rien à vérifier ici : ni $_POST ni formulaire, cette ligne est celle que pose le job de nuit, que le test reprend telle quelle.
			Cultivation::model()->insert($eCultivation);

		}

	}

	public function testOpenFieldSummaryIsTheWeightedCards(): void {

		$eStructure = $this->eStructure;
		$ePlant = \plant\CommunityLib::getPlantByFqn(self::PLANT);

		if($this->assertDecorPresent($eStructure->notEmpty() and $ePlant->notEmpty(), 'la structure F1 du décor et l\'espèce '.self::PLANT) === FALSE) {
			return;
		}

		$this->seedConducts($ePlant);

		$filters = \plant\CommunityLib::getFilters($eStructure, $ePlant, ['bedWidth' => (string)self::BED_WIDTH]) + \plant\CommunityHomeLib::getFilters([], $eStructure->conf(\map\Configuration::class));

		$conducts = CultivationCropPlanLib::getCropPlan($ePlant, $filters, $filters['bedWidth'])['conducts'];

		$cards = $conducts['modes'][Cultivation::OPEN_FIELD]['top'] ?? [];

		if($this->assertDecorPresent(count(array_unique(array_map(fn(array $card) => round($card['density'], 6), $cards))) >= 2, 'au moins deux cartes de densités différentes en plein champ') === FALSE) {
			return;
		}

		$density = $conducts['summary'][Cultivation::OPEN_FIELD]['density'];

		$structures = array_sum(array_column($cards, 'structures'));
		$weighted = array_sum(array_map(fn(array $card) => $card['density'] * $card['structures'], $cards)) / $structures;

		$this->assertEquals(round($weighted, 6), round($density['average'], 6), 'la moyenne des cartes en plein champ, pondérée par leurs fermes');

		// Les bornes tombent sur une valeur de la liste ferme par ferme, ou entre deux voisines de cette liste.
		$farms = array_merge(...array_map(fn(array $card) => array_fill(0, $card['structures'], $card['density']), $cards));
		sort($farms);

		foreach(['low' => CultivationSetting::CONDUCT_SPREAD_LOW, 'high' => CultivationSetting::CONDUCT_SPREAD_HIGH] as $bound => $share) {

			$rank = $share * (count($farms) - 1);
			$expected = $farms[(int)floor($rank)] + ($rank - floor($rank)) * ($farms[(int)ceil($rank)] - $farms[(int)floor($rank)]);

			$this->assertEquals(round($expected, 6), round($density[$bound], 6), 'la borne '.$bound.', ferme par ferme');

		}

		// Une conduite n'a qu'un chiffre sur la page : sa carte et la vue experte disent le même.
		foreach($cards as $card) {

			$mapped = array_values(array_filter($conducts['map']['conducts'], fn(array $conduct) => [$conduct['mode'], $conduct['rows'], $conduct['plantSpacing']] === [$card['mode'], $card['rows'], $card['plantSpacing']]));

			$this->assertEquals([$card['density']], array_column($mapped, 'density'), $card['rows'].' rangs à '.$card['plantSpacing'].' cm');

		}

	}

}
?>
