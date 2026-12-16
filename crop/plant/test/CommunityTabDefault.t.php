<?php
namespace plant;

/**
 * L'onglet qu'une espèce ouvre d'abord : le Calendrier quand il a de quoi montrer, la conduite technique quand il est vide.
 * En vue experte, des courbes suffisent (décidé le 2026-11-06) ; en vue simplifiée, qui n'a plus de courbes, il faut un
 * créneau (L3-calendrier-espece, 2026-12-06). L'administratrice de F1 lit la bibliothèque en vue simplifiée, celle du
 * réglage par défaut (`MemberModel`, `viewCommunity`).
 *
 * Le test joue la route et lit ce qu'elle remet à la vue. Les lignes de chaque espèce sont remplacées dans la
 * transaction de la méthode, pour que les seuils ne dépendent pas de la base. F1 du décor y devient adhérente, la
 * bibliothèque ne servant que les adhérentes.
 *
 * Lancement : dev/test package=plant file=CommunityTabDefault
 */
class CommunityTabDefaultTest extends \dev\TransactionTest {

	private const CURVES_ONLY = 'endive';
	private const EMPTY = 'gombo';

	private int $seriesCultivation = 2147470000;

	protected function getTransactionModel(): \ModuleModel {
		return \aggregate\Cultivation::model();
	}

	/**
	 * Sous préfixe, le décor de la transaction n'atteint pas les clés Redis que lit toute la dev.
	 */
	public function setUp(): void {

		parent::setUp();

		\RedisCache::setPrefix($this->getRedisPrefix());

		// La bibliothèque ne sert que le maraîchage et le légume de plein champ (Structure::acceptIntelligenceCropPlan()), et le
		// décor n'a aucune production. Posée dans la mémoïsation de Structure::productions() et non en base, elle n'atteint pas
		// le cache Redis des productions, qui survivrait à la transaction.
		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, [\structure\FixtureLib::F1 => new \Collection([new \structure\Production(['fqn' => 'maraichage'])])]);

	}

	public function tearDown(): void {

		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, []);

		\RedisCache::setPrefix('');

		$client = \Cache::redis()->getClient();
		$keys = $client->keys($this->getRedisPrefix().'*');

		if($keys !== []) {
			$client->del(...$keys);
		}

		parent::tearDown();

	}

	private function getRedisPrefix(): string {
		return 'plant-community-tab-default-test-'.getmypid().':';
	}

	/**
	 * Les lignes de l'espèce, `$structuresByMonth` donnant pour chaque mois de plantation le nombre de structures.
	 */
	private function setCultivations(string $fqn, array $structuresByMonth): void {

		$ePlant = CommunityLib::getPlantReference()->find(fn(\reference\Plant $ePlant) => $ePlant['fqn'] === $fqn)->first() ?? new \reference\Plant();

		$this->assertTrue($ePlant->notEmpty(), $fqn.' doit être dans le référentiel de la bibliothèque');

		// Les lignes réelles sortent sans passer par un Lib, qui n'a pas d'écriture : la projection de nuit est seule à écrire cette table, et rollBack() les rend.
		\aggregate\Cultivation::model()->wherePlant($ePlant)->delete();

		$structureId = 1;

		foreach($structuresByMonth as $month => $structures) {

			$week = ($month - 1) * 4 + 2;

			for($last = $structureId + $structures; $structureId < $last; $structureId++) {

				$this->seriesCultivation--;

				$eCultivation = new \aggregate\Cultivation([
					'plant' => $ePlant,
					'seriesCultivation' => $this->seriesCultivation,
					'structure' => new \structure\Structure(['id' => $structureId]),
					'season' => 2025,
					'startAction' => \aggregate\Cultivation::PLANTING,
					'seedling' => \aggregate\Cultivation::YOUNG_PLANT_BOUGHT,
					'mode' => \aggregate\Cultivation::OPEN_FIELD,
					'use' => \aggregate\Cultivation::BED,
					'bedWidth' => 80,
					'alleyWidth' => 20,
					'rows' => 4,
					'plantSpacing' => 10.0,
					'density' => 40.0,
					'startWeek' => $week,
					'month' => $month,
					'harvestPeriod' => \aggregate\Cultivation::WEEK,
					'harvestFrom' => $week + 10,
					'harvestTo' => $week + 12,
					'harvestCount' => 3,
					'harvestWeeks' => [$week + 10, $week + 11, $week + 12],
					'mainUnit' => \aggregate\Cultivation::KG,
					'altitude' => 100,
					'structureSeries' => 50,
					'online' => TRUE,
					'createdAt' => '2026-01-01',
				]);

				// build() n'a rien à vérifier ici : ni $_POST ni formulaire, cette ligne est celle que pose le job de nuit, aux effectifs que le test éprouve.
				\aggregate\Cultivation::model()->insert($eCultivation);

			}

		}

	}

	/**
	 * Ce que la route remet à la vue pour une espèce, lu par l'administratrice de F1.
	 */
	private function play(string $fqn): \stdClass {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get();

		\user\ConnectionLib::setOnline($eUser);

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'GET');

		$getBefore = $_GET;
		$requestBefore = $_REQUEST;
		$_GET = ['id' => (string)\structure\FixtureLib::F1, 'plant' => $fqn];
		$_REQUEST = $_GET;

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		try {
			\Page::execute(\Route::getCompatiblePages('ferme/'.\structure\FixtureLib::F1.'/bibliotheque/'.$fqn), $data);
			$this->assertFail('la bibliothèque n\'a levé aucune action');
		} catch(\ViewAction) {
		} finally {
			$_GET = $getBefore;
			$_REQUEST = $requestBefore;
			$method->setValue(NULL, $methodBefore);
			\user\ConnectionLib::setOnline(new \user\User());
		}

		return $data;

	}

	/**
	 * Douze structures, six par mois : assez pour les courbes de l'espèce, trop peu sur un même mois pour un créneau. La
	 * vue simplifiée, qui ne montre plus les courbes, ouvre la conduite (le kiwano de la relecture de L3) ; la vue experte
	 * ouvre ses courbes.
	 */
	public function testCurvesWithoutSlotOpenTheCalendarInExpertViewOnly(): void {

		$this->setCultivations(self::CURVES_ONLY, [4 => 6, 5 => 6]);

		$data = $this->play(self::CURVES_ONLY);
		$cropPlan = $data->cropPlan;

		if($this->assertDecorPresent($data->filters['view'] === PlantSetting::COMMUNITY_VIEW_SIMPLE, 'l\'administratrice de F1 lit en vue simplifiée') === FALSE) {
			return;
		}

		$this->assertEquals([], $cropPlan['slots'], 'le décor ne tient aucun créneau');
		$this->assertTrue($cropPlan['series']['implantation']['total'] > 0, 'le décor tient ses courbes');
		$this->assertEquals('conducts', $cropPlan['tabDefault'], 'en vue simplifiée, un Calendrier sans mois ne s\'ouvre pas');
		$this->assertEquals('slots', CommunityLib::getTabDefault($cropPlan, PlantSetting::COMMUNITY_VIEW_EXPERT), 'en vue experte, les courbes ouvrent le Calendrier');

	}

	/**
	 * Deux structures : ni courbe ni créneau, mais des cultures, donc des onglets.
	 */
	public function testEmptyCalendarOpensTheConducts(): void {

		$this->setCultivations(self::EMPTY, [4 => 2]);

		$cropPlan = $this->play(self::EMPTY)->cropPlan;

		$this->assertTrue($cropPlan['cultivations'] > 0, 'le décor a des cultures, la page montre ses onglets');
		$this->assertEquals([], $cropPlan['slots']);
		$this->assertEquals(0, $cropPlan['series']['implantation']['total']);
		$this->assertEquals(0, $cropPlan['series']['harvest']['total']);
		$this->assertEquals('conducts', $cropPlan['tabDefault']);
		$this->assertEquals('conducts', CommunityLib::getTabDefault($cropPlan, PlantSetting::COMMUNITY_VIEW_EXPERT));

	}

	/**
	 * Vingt structures sur un mois : un créneau, et le Calendrier, comme avant le 2026-11-06.
	 */
	public function testSlotsOpenTheCalendar(): void {

		$this->setCultivations(self::CURVES_ONLY, [4 => 20]);

		$cropPlan = $this->play(self::CURVES_ONLY)->cropPlan;

		$this->assertTrue($cropPlan['slots'] !== [], 'le décor tient un créneau');
		$this->assertEquals('slots', $cropPlan['tabDefault']);
		$this->assertEquals('slots', CommunityLib::getTabDefault($cropPlan, PlantSetting::COMMUNITY_VIEW_EXPERT));

	}

}
?>
