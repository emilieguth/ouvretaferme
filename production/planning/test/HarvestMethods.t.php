<?php
namespace planning;

/**
 * Les méthodes d'une saisie de récolte (M-Methodes, décidé le 2026-11-06) : une saisie qui dit ses méthodes
 * rejoint la récolte de la semaine qui porte les mêmes, sans ordre, et en ouvre une autre sinon, comme
 * l'ancien planning ; une saisie qui n'en dit aucune rejoint la récolte de la semaine, comme avant. Chaque cas
 * passe par la vraie route (`harvestWeek:doHarvest`), avec ses `build()`.
 *
 * Lancement : dev/test package=planning file=HarvestMethods
 */
class HarvestMethodsTest extends HarvestFixtureTest {

	/**
	 * Deux saisies dans le même contenant écrivent sur la même récolte, une saisie dans un autre en ouvre une
	 * seconde, et une saisie sans méthode rejoint une récolte de la semaine, celle que la règle d'avant désigne.
	 */
	public function testSameMethodsJoin(): void {

		[$eMethodCrate, $eMethodBox] = $this->createMethods();

		$eCultivation = $this->createCultivation();

		$this->post($eCultivation, ['harvestMore' => '2', 'methods' => [$eMethodCrate['id']]]);
		$this->post($eCultivation, ['harvestMore' => '3', 'methods' => [$eMethodCrate['id']]]);

		$cTask = $this->getTasks($eCultivation);

		if($this->assertEquals(1, $cTask->count(), 'deux saisies dans le même contenant ouvrent deux récoltes') === FALSE) {
			return;
		}

		$eTaskCrate = $cTask->first();

		$this->assertEquals([$eMethodCrate['id']], $eTaskCrate['methods'], 'la récolte créée ne porte pas la méthode saisie');
		$this->assertEquals(5.0, $eTaskCrate['harvest'], 'la seconde saisie ne rejoint pas la récolte du même contenant');

		$this->post($eCultivation, ['harvestMore' => '4', 'methods' => [$eMethodBox['id'], $eMethodCrate['id']]]);

		$cTask = $this->getTasks($eCultivation);

		$this->assertEquals(2, $cTask->count(), 'une saisie dans un autre ensemble de méthodes n\'ouvre pas une récolte de plus');
		$this->assertEquals(5.0, $cTask[$eTaskCrate['id']]['harvest'], 'une saisie dans un autre contenant écrit sur la récolte du premier');

		$this->post($eCultivation, ['harvestMore' => '1', 'methods' => [$eMethodCrate['id'], $eMethodBox['id']]]);
		$this->post($eCultivation, ['harvestMore' => '1']);

		$cTask = $this->getTasks($eCultivation);

		$this->assertEquals(2, $cTask->count(), 'les mêmes méthodes dans un autre ordre, ou aucune, ouvrent une récolte de plus');
		$this->assertEquals(11.0, $cTask->sum('harvest'), 'une saisie sans méthode ne rejoint pas une récolte de la semaine');

	}

	/**
	 * Une récolte de la semaine sans méthode ne reçoit pas une saisie qui en dit une.
	 */
	public function testWeekWithoutMethods(): void {

		[$eMethodCrate] = $this->createMethods();

		$eCultivation = $this->createCultivation();
		$eTask = $this->createTask($eCultivation, ACTION_RECOLTE, \series\Task::TODO, \Clock::week());

		$this->post($eCultivation, ['harvestMore' => '2', 'methods' => [$eMethodCrate['id']]]);

		$cTask = $this->getTasks($eCultivation);

		$this->assertEquals(2, $cTask->count(), 'une saisie avec une méthode complète la récolte de la semaine qui n\'en a pas');
		$this->assertEquals(0.0, (float)$cTask[$eTask['id']]['harvest'], 'la récolte de la semaine sans méthode reçoit la quantité');

	}

	/**
	 * Une saisie d'un couple variété · calibre dans d'autres méthodes ouvre sa récolte dans l'unité que la saisie
	 * annonce, celle de la récolte du couple dans la semaine, et non dans l'unité de la culture. La culture
	 * entière n'a pas ce cas : son unité de référence est celle de la culture.
	 */
	public function testOtherMethodsKeepUnit(): void {

		[$eMethodCrate, $eMethodBox] = $this->createMethods();

		$eCultivation = $this->createCultivation();
		$eVariety = $this->createVariety($eCultivation['plant']);
		$this->createSlice($eCultivation, $eVariety, 100.0);

		$this->post($eCultivation, ['harvestMore' => '2', 'variety' => $eVariety['id'], 'harvestUnit' => \series\Task::UNIT, 'methods' => [$eMethodCrate['id']]]);
		$this->post($eCultivation, ['harvestMore' => '3', 'variety' => $eVariety['id'], 'harvestUnit' => \series\Task::UNIT, 'methods' => [$eMethodBox['id']]]);

		$cTask = $this->getTasks($eCultivation);

		$this->assertEquals(2, $cTask->count(), 'une saisie dans un autre contenant n\'ouvre pas une récolte de plus');
		$this->assertEquals([\series\Task::UNIT, \series\Task::UNIT], array_values($cTask->getColumn('harvestUnit')), 'la récolte dans un autre contenant ne prend pas l\'unité annoncée');

	}

	/**
	 * Dans une autre unité que celle de la semaine, une saisie rejoint la récolte de cette unité qui porte ses
	 * méthodes, même quand une autre récolte de l'unité, dans d'autres méthodes, est plus récente.
	 */
	public function testOtherUnitSameMethods(): void {

		[$eMethodCrate, $eMethodBox] = $this->createMethods();

		$eCultivation = $this->createCultivation();

		$this->post($eCultivation, ['harvestMore' => '1']);
		$this->post($eCultivation, ['harvestMore' => '2', 'harvestUnit' => \series\Task::BUNCH, 'methods' => [$eMethodCrate['id']]]);
		$this->post($eCultivation, ['harvestMore' => '1', 'harvestUnit' => \series\Task::BUNCH, 'methods' => [$eMethodBox['id']]]);
		$this->post($eCultivation, ['harvestMore' => '3', 'harvestUnit' => \series\Task::BUNCH, 'methods' => [$eMethodCrate['id']]]);

		$cTask = $this->getTasks($eCultivation);

		$this->assertEquals(3, $cTask->count(), 'la saisie en bottes dans le premier contenant ouvre une récolte de plus');
		$this->assertEquals([1.0, 5.0, 1.0], array_values(array_map(floatval(...), $cTask->getColumn('harvest'))), 'la saisie en bottes ne rejoint pas la récolte de son contenant');

	}

	/**
	 * Une saisie sans méthode rejoint la récolte de la semaine qui n'en porte aucune, même quand une récolte
	 * dans un contenant est ouverte après elle.
	 */
	public function testWithoutMethodsJoinWithout(): void {

		[$eMethodCrate] = $this->createMethods();

		$eCultivation = $this->createCultivation();

		$this->post($eCultivation, ['harvestMore' => '1']);
		$this->post($eCultivation, ['harvestMore' => '2', 'methods' => [$eMethodCrate['id']]]);
		$this->post($eCultivation, ['harvestMore' => '4']);

		$cTask = $this->getTasks($eCultivation);

		$this->assertEquals(2, $cTask->count(), 'la saisie sans méthode ouvre une récolte de plus');
		$this->assertEquals([[], [$eMethodCrate['id']]], array_values($cTask->getColumn('methods')), 'les récoltes ne portent pas leurs méthodes');
		$this->assertEquals([5.0, 2.0], array_values(array_map(floatval(...), $cTask->getColumn('harvest'))), 'la saisie sans méthode rejoint la récolte du contenant');

	}

	/**
	 * « Remplacer par » sur un jour partagé entre deux contenants (glaçon du 2026-11-06) : la baisse part de la
	 * dernière récolte ouverte, puis remonte.
	 */
	public function testReplaceSpread(): void {

		[$eMethodCrate] = $this->createMethods();

		$eCultivation = $this->createCultivation();

		$this->post($eCultivation, ['harvestMore' => '1']);
		$this->post($eCultivation, ['harvestMore' => '2', 'methods' => [$eMethodCrate['id']]]);
		$this->post($eCultivation, ['mode' => 'replace', 'harvestDay' => '0.5']);

		$this->assertEquals([0.5, 0.0], array_values(array_map(floatval(...), $this->getTasks($eCultivation)->getColumn('harvest'))), 'la baisse ne part pas de la dernière récolte ouverte');

	}

	/**
	 * Une saisie sans méthode trouve la récolte sans méthode par la règle commune à toutes les écritures
	 * (`TaskLib::getHarvestForWeek()`) : la saisie en phrase, « Récolter » en lot et « Supprimer » désignent celle
	 * que le tiroir montre, même quand une récolte dans un contenant est faite après elle.
	 */
	public function testWeekRuleWithoutMethods(): void {

		[$eMethodCrate] = $this->createMethods();

		$eCultivation = $this->createCultivation();

		$this->post($eCultivation, ['harvestMore' => '1']);
		$this->post($eCultivation, ['harvestMore' => '2', 'methods' => [$eMethodCrate['id']]]);

		$cTaskWeek = \series\TaskLib::getHarvestForWeek($this->eStructure, new \Collection([$eCultivation['id'] => $eCultivation]), \Clock::week());

		$this->assertEquals([], $cTaskWeek[$eCultivation['id']]['methods'], 'la règle de la semaine retient la récolte du contenant');

	}

	/**
	 * Un remplacement de la culture entière sur un jour dont une part est ventilée par variété ne se répartit
	 * pas : il se refuse sous le message du jour, comme avant la répartition, même quand la ventilée, ouverte la
	 * première, viendrait après les contenants qui couvrent la baisse.
	 */
	public function testReplaceSpreadVentilated(): void {

		[$eMethodCrate] = $this->createMethods();

		$eCultivation = $this->createCultivation();
		$eVariety = $this->createVariety($eCultivation['plant']);
		$this->createSlice($eCultivation, $eVariety, 100.0);

		$this->post($eCultivation, ['harvestMore' => '1', 'variety' => $eVariety['id']]);
		$this->post($eCultivation, ['harvestMore' => '1']);
		$this->post($eCultivation, ['harvestMore' => '2', 'methods' => [$eMethodCrate['id']]]);

		$action = $this->send($eCultivation, ['mode' => 'replace', 'harvestDay' => '0.5']);

		$this->assertEquals(['Task::harvestDay.ventilated'], $this->getFails($action), 'le remplacement sur un jour ventilé ne se refuse pas sous le message du jour');

	}

	/**
	 * Un remplacement en caisses ramené à zéro, réparti entre deux contenants, n'écrit pas le poids de caisse
	 * posté : aucune caisse n'a été saisie.
	 */
	public function testReplaceSpreadCrateZero(): void {

		[$eMethodCrate] = $this->createMethods();

		$eCultivation = $this->createCultivation();

		$this->post($eCultivation, ['harvestMore' => '1']);
		$this->post($eCultivation, ['harvestMore' => '2', 'methods' => [$eMethodCrate['id']]]);

		$crateWeight = \plant\Plant::model()->select('crateWeight')->whereId($eCultivation['plant'])->get()['crateWeight'];

		$this->post($eCultivation, ['mode' => 'replace', 'harvestDay' => '0', 'crate' => '1', 'crateWeight' => '7']);

		$this->assertEquals(0.0, (float)$this->getTasks($eCultivation)->sum('harvest'), 'le remplacement à zéro ne vide pas les deux contenants');
		$this->assertEquals($crateWeight, \plant\Plant::model()->select('crateWeight')->whereId($eCultivation['plant'])->get()['crateWeight'], 'zéro caisse écrit le poids de caisse posté');

	}

	/**
	 * « + Récolté » sur une série (`taskDay:doHarvestCreate`) écrit comme le pavé des Récoltes : un autre contenant
	 * ouvre une récolte de plus.
	 */
	public function testTaskDay(): void {

		[$eMethodCrate, $eMethodBox] = $this->createMethods();

		$eCultivation = $this->createCultivation();

		foreach([$eMethodCrate, $eMethodBox] as $eMethod) {

			$action = $this->executePage('planning/taskDay:doHarvestCreate', [
				'id' => $this->eStructure['id'],
				'week' => \Clock::week(),
				'cultivation' => $eCultivation['id'],
				'when' => \Clock::week(),
				'date' => \Clock::date(),
				'harvestMore' => '2',
				'methods' => [$eMethod['id']],
			], 'POST');

			$this->assertTrue($action instanceof \ViewAction, 'la saisie est refusée : '.implode(', ', $this->getFails($action)));

		}

		$cTask = $this->getTasks($eCultivation);

		$this->assertEquals(2, $cTask->count(), 'deux contenants depuis « Nouvelle intervention » écrivent sur la même récolte');
		$this->assertEquals([[$eMethodCrate['id']], [$eMethodBox['id']]], array_values($cTask->getColumn('methods')), 'les récoltes ne portent pas leur méthode');

	}

	/**
	 * Deux méthodes de l'action Récolte, un contenant chacune.
	 */
	private function createMethods(): array {

		$methods = [];

		foreach(['Caisse', 'Cagette'] as $name) {
			$eMethod = new \work\Method(['structure' => $this->eStructure, 'action' => $this->getAction(ACTION_RECOLTE), 'name' => $name.' '.uniqid()]);
			\work\MethodLib::create($eMethod);
			$methods[] = $eMethod;
		}

		return $methods;

	}

	private function post(\series\Cultivation $eCultivation, array $input): void {

		$action = $this->send($eCultivation, $input);

		$this->assertTrue($action instanceof \ViewAction, 'la saisie est refusée : '.implode(', ', $this->getFails($action)));

	}

	private function send(\series\Cultivation $eCultivation, array $input): ?\Action {

		return $this->executePage('planning/harvestWeek:doHarvest', $input + [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'cultivation' => $eCultivation['id'],
			'date' => \Clock::date(),
			'mode' => 'add',
		], 'POST');

	}

	private function getTasks(\series\Cultivation $eCultivation): \Collection {

		return \series\Task::model()
			->select(['id', 'harvest', 'harvestUnit', 'methods'])
			->whereCultivation($eCultivation)
			->whereAction($this->getAction(ACTION_RECOLTE))
			->getCollection(index: 'id');

	}

}
?>
