<?php
namespace planning;

/**
 * Le bloc `planning-harvest` de l'accueil, ce qui a été récolté cette semaine unité par unité, et le bilan
 * `planning-bilan`, ce qui l'a été depuis le 1er janvier, mois par mois.
 *
 * L'heure est figée sur une semaine de 2010, antérieure à toute saisie du décor : les nombres se lisent
 * alors en absolu, la semaine et celle d'avant ne portant que ce que le test y pose.
 *
 * Isolation : la transaction de `SeriesFixtureTest`, annulée en tearDown().
 *
 * Lancement : dev/test package=planning file=DashboardHarvest
 */
class DashboardHarvestTest extends \series\SeriesFixtureTest {

	const string THURSDAY = '2010-06-17 10:00:00';
	const string MONDAY = '2010-06-21 10:00:00';

	/**
	 * Une intervention de récolte saisie dans l'unité donnée, et sa quantité, au jour donné, sur la
	 * culture du décor sauf mention.
	 */
	private function harvest(string $unit, float $quantity, string $date, \series\Cultivation $eCultivation = new \series\Cultivation()): \series\Task {

		$eTask = $this->createTaskHarvest($eCultivation, week: toWeek($date), date: $date);
		$eTask['harvestUnit'] = $unit;

		\series\TaskLib::update($eTask, ['harvestUnit']);

		// Une récolte datée d'un jour à venir est refusée (`Task::harvestDates.future`), mais la base en porte qui ont
		// été saisies avant ce refus : le tableau de bord doit toujours les écarter. Elle s'écrit donc ce jour-là.
		if(\util\DateLib::compare($date, \Clock::date()) > 0) {

			$now = \Clock::datetime();

			$this->setClock($date.' 10:00:00');
			$this->createHarvest($eTask, $quantity, $date);
			$this->setClock($now);

		} else {
			$this->createHarvest($eTask, $quantity, $date);
		}

		return $eTask;

	}

	/** Une récolte saisie sur une intervention qui porte le calibre donné. */
	private function harvestOnSize(\plant\Size $eSize, string $unit, float $quantity, string $date): void {

		$eTask = $this->harvest($unit, $quantity, $date);
		$eTask['harvestSize'] = $eSize;

		\series\TaskLib::update($eTask, ['harvestSize']);

	}

	/**
	 * Le kilo et la botte gardent chacun leur total, le chiffre en grand est celui du kilo, et la semaine
	 * passée n'entre dans aucun.
	 */
	public function testUnitsAreNeverSummed(): void {

		$this->setClock(self::THURSDAY);

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$this->harvest(\series\Harvest::KG, 2.5, \Clock::date());
		$this->harvest(\series\Harvest::BUNCH, 3.0, \Clock::date());
		$this->harvest(\series\Harvest::KG, 4.0, date('Y-m-d', strtotime(\Clock::date().' - 7 days')));

		$after = DashboardLib::load('planning-harvest', $this->eStructure);

		$this->assertEquals(\series\Harvest::KG, $after['main'], 'le kilo en grand dès qu\'il y en a');
		$this->assertEquals([\series\Harvest::KG => 2.5, \series\Harvest::BUNCH => 3.0], $after['totals'], 'chaque unité son total, sans la semaine passée');
		$this->assertEquals([[\series\Harvest::BUNCH, 3.0], [\series\Harvest::KG, 2.5]], array_map(fn(array $plant) => [$plant['unit'], $plant['quantity']], $after['plants']), 'une ligne par unité pour la même espèce, la plus grosse quantité d\'abord');

	}

	/**
	 * Le bilan compte l'année unité par unité, du 1er janvier à aujourd'hui inclus, compare le kilo seul à
	 * la même période de l'an passé, met le kilo en barres mois par mois jusqu'au mois en cours, et ne
	 * nomme que les quatre premières espèces de l'année, celles du kilo d'abord.
	 */
	public function testTheBilanComparesTheMainUnitOnly(): void {

		$this->setClock(self::MONDAY);

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$this->harvest(\series\Harvest::KG, 20.0, '2010-06-15');
		$this->harvest(\series\Harvest::KG, 10.0, '2010-06-16');
		$this->harvest(\series\Harvest::KG, 10.0, '2010-06-16', $this->createCultivation(ePlant: $this->createPlant()));
		$this->harvest(\series\Harvest::KG, 5.0, '2010-06-17', $this->createCultivation(ePlant: $this->createPlant()));
		$this->harvest(\series\Harvest::BUNCH, 8.0, '2010-06-18', $this->createCultivation(ePlant: $this->createPlant()));
		$this->harvest(\series\Harvest::KG, 9.0, \Clock::date());
		$this->harvest(\series\Harvest::KG, 99.0, '2010-06-22');
		$this->harvest(\series\Harvest::KG, 12.0, '2010-05-04');
		$this->harvest(\series\Harvest::KG, 3.0, '2010-01-02');
		$this->harvest(\series\Harvest::KG, 7.0, '2009-12-31');
		$this->harvest(\series\Harvest::KG, 25.0, '2009-06-21');
		$this->harvest(\series\Harvest::KG, 99.0, '2009-06-22');
		$this->harvest(\series\Harvest::BUNCH, 100.0, '2009-06-10');
		$this->harvest(\series\Harvest::BUNCH, 1.0, '2009-01-31');

		$values = DashboardLib::load('planning-bilan', $this->eStructure);

		$this->assertEquals(2010, $values['year']);
		$this->assertEquals(\series\Harvest::KG, $values['main'], 'le kilo en grand');
		$this->assertEquals(69.0, $values['value'], 'le chiffre est celui de l\'année, la récolte du jour comprise et celle de demain non');
		$this->assertEquals([1, 2, 3, 4, 5, 6], $values['months'], 'un mois par barre jusqu\'au mois en cours');
		$this->assertEquals([3.0, 0.0, 0.0, 0.0, 12.0, 54.0], $values['bars'], 'les kilos de chaque mois, rien de décembre 2009');
		$this->assertEquals([\series\Harvest::KG => 69.0, \series\Harvest::BUNCH => 8.0], $values['totals'], 'chaque unité son total');
		$this->assertEquals(176, $values['variation'], 'les kilos comparés aux 25 kg du 1er janvier au 21 juin 2009, ni ceux du 22 juin ni ceux du 31 décembre, les bottes jamais');
		$this->assertEquals([54.0, 10.0, 5.0, 8.0], array_column($values['plants'], 'quantity'), 'les quatre premières espèces de l\'année, chacune une fois par unité, les kilos avant les bottes');

	}

	/**
	 * Le bilan parle dès qu'une récolte a été saisie depuis le 1er janvier, dans l'unité de l'année, et
	 * se tait sans elle, une récolte de l'an passé ou à venir ne comptant pas.
	 */
	public function testTheBilanSpeaksWithAHarvestThisYear(): void {

		$this->setClock(self::THURSDAY);

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$this->harvest(\series\Harvest::KG, 3.0, '2009-12-30');
		$this->harvest(\series\Harvest::KG, 4.0, '2010-06-18');

		$this->assertEquals(NULL, DashboardLib::load('planning-bilan', $this->eStructure), 'ni une récolte de l\'an passé, ni une récolte à venir ne le font parler');

		$this->harvest(\series\Harvest::BUNCH, 2.0, '2010-04-20');

		$values = DashboardLib::load('planning-bilan', $this->eStructure);

		$this->assertEquals([\series\Harvest::BUNCH, 2.0, NULL], [$values['main'], $values['value'], $values['variation']], 'la botte en grand faute de kilo, sans comparaison faute de bottes l\'an passé');
		$this->assertEquals(2.0, $values['bars'][3], 'la récolte sur la barre d\'avril');

	}

	/**
	 * Le bilan ne se compare à l'an passé que si la structure récoltait avant le 1er février de l'an
	 * passé, dans n'importe quelle unité : une première récolte tardive ferait lire un écart énorme.
	 */
	public function testTheBilanComparesOnlyFromJanuaryLastYear(): void {

		$this->setClock(self::MONDAY);

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$this->harvest(\series\Harvest::KG, 5.0, '2009-02-01');
		$this->harvest(\series\Harvest::KG, 15.0, \Clock::date());

		$this->assertEquals(NULL, DashboardLib::load('planning-bilan', $this->eStructure)['variation'], 'première récolte le 1er février 2009');

		$this->harvest(\series\Harvest::BUNCH, 1.0, '2009-01-31');

		$this->assertEquals(200, DashboardLib::load('planning-bilan', $this->eStructure)['variation'], 'une botte le 31 janvier 2009 ouvre la comparaison des kilos');

	}

	/** Une semaine sans récolte saisie n'est pas `NULL`. */
	public function testAnEmptyWeekStillSpeaks(): void {

		$this->setClock(self::THURSDAY);

		$values = DashboardLib::load('planning-harvest', $this->eStructure);

		$this->assertEquals([NULL, [], []], [$values['main'], $values['totals'], $values['plants']]);

	}

	/**
	 * Une semaine sans récolte annonce les lignes de l'écran des récoltes, où mène son pied : une culture
	 * récoltée la semaine d'avant y a sa ligne, sans être prévue en récolte cette semaine (L152).
	 */
	public function testAnEmptyWeekCountsTheLinesOfTheHarvestScreen(): void {

		$this->setClock(self::THURSDAY);

		$listed = \series\CultivationLib::getForHarvestWeek($this->eStructure, \Clock::week())->count();

		$this->assertEquals($listed, DashboardLib::load('planning-harvest', $this->eStructure)['listed'], 'le décor');

		$this->harvest('kg', 3, '2010-06-10');

		$this->assertEquals($listed + 1, DashboardLib::load('planning-harvest', $this->eStructure)['listed'], 'la culture récoltée la semaine d\'avant manque au compte, l\'écran la liste');

		$this->harvest('kg', 1, '2010-06-17');

		$this->assertEquals(0, DashboardLib::load('planning-harvest', $this->eStructure)['listed'], 'une semaine récoltée montre ses quantités, et ne compte plus de lignes');

	}

	/**
	 * Le bilan de l'année ne compte pas une récolte posée sur un calibre exclu du rendement, ni dans son
	 * chiffre, ni dans ses espèces, ni dans l'an passé auquel il se compare, comme l'analyse des espèces
	 * vers laquelle il mène. Une récolte sans calibre ou sur un calibre du rendement y reste. La carte de
	 * la semaine les compte toutes, son pied menant aux interventions qui montrent chaque calibre.
	 *
	 * Relevé le 10/11 par une structure dont le bilan ne tombait pas sur le total de l'analyse.
	 */
	public function testTheBilanLeavesOutSizesWithoutYield(): void {

		$this->setClock(self::MONDAY);

		if($this->requireMember() === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE) {
			return;
		}

		$ePlant = $this->getCultivation()['plant'];

		$eSizeYield = $this->createSize($ePlant);

		$eSizeWithoutYield = $this->createSize($ePlant);
		$eSizeWithoutYield['yield'] = FALSE;

		\plant\SizeLib::update($eSizeWithoutYield, ['yield']);

		$this->harvest(\series\Harvest::KG, 10.0, \Clock::date());
		$this->harvestOnSize($eSizeYield, \series\Harvest::KG, 4.0, \Clock::date());
		$this->harvestOnSize($eSizeWithoutYield, \series\Harvest::KG, 6.0, \Clock::date());
		$this->harvest(\series\Harvest::KG, 20.0, '2009-01-15');
		$this->harvestOnSize($eSizeWithoutYield, \series\Harvest::KG, 5.0, '2009-03-10');

		$values = DashboardLib::load('planning-bilan', $this->eStructure);

		$this->assertEquals(14.0, $values['value'], 'les 6 kg du calibre exclu sortent du chiffre');
		$this->assertEquals([\series\Harvest::KG => 14.0], $values['totals'], 'et du total de l\'unité');
		$this->assertEquals([14.0], array_column($values['plants'], 'quantity'), 'et de l\'espèce');
		$this->assertEquals(-30, $values['variation'], '14 kg comparés aux 20 kg de 2009, sans les 5 kg du calibre exclu');

		$this->assertEquals([\series\Harvest::KG => 20.0], DashboardLib::load('planning-harvest', $this->eStructure)['totals'], 'la carte de la semaine compte chaque calibre');

	}

	/**
	 * Le bilan de l'année, gardé une heure, s'oublie quand le membre en ligne saisit ou retire une récolte,
	 * supprime l'intervention qui la porte ou la série entière : sans quoi la récolte du jour paraît dans
	 * la semaine et manque à l'année (L152).
	 */
	public function testAHarvestForgetsTheBilan(): void {

		$this->setClock(self::THURSDAY);

		$key = \dashboard\DashboardLib::getCacheKey('planning-bilan', $this->eStructure, \user\ConnectionLib::getOnline());

		try {

			\Cache::redis()->set($key, ['data' => NULL], 300);

			$eTask = $this->harvest('kg', 4, '2010-06-17');

			$this->assertFalse(\Cache::redis()->exists($key), 'une récolte saisie laisse le bilan d\'avant');

			$eHarvest = \series\Harvest::model()
				->select(\series\Harvest::getSelection())
				->whereStructure($this->eStructure)
				->whereDate('2010-06-17')
				->get();

			\Cache::redis()->set($key, ['data' => NULL], 300);

			\series\TaskLib::deleteHarvest(\series\TaskLib::getById($eTask['id']), $eHarvest);

			$this->assertFalse(\Cache::redis()->exists($key), 'une récolte retirée laisse le bilan d\'avant');

			$eTask = $this->harvest('kg', 2, '2010-06-17');

			\Cache::redis()->set($key, ['data' => NULL], 300);

			\series\TaskLib::delete(\series\TaskLib::getById($eTask['id']));

			$this->assertFalse(\Cache::redis()->exists($key), 'une intervention de récolte supprimée laisse le bilan d\'avant');

			$eSeries = $this->createSeries('Série supprimée');
			$this->harvest('kg', 3, '2010-06-17', $this->createCultivation($eSeries));

			\Cache::redis()->set($key, ['data' => NULL], 300);

			\series\SeriesLib::delete($eSeries);

			$this->assertFalse(\Cache::redis()->exists($key), 'une série supprimée avec sa récolte laisse le bilan d\'avant');

		} finally {
			\Cache::redis()->delete($key);
		}

	}

}
?>
