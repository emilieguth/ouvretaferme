<?php
namespace planning;

/**
 * Le bloc du bas de l'écran Récoltes (retour 19, 2026-12-08) : les espèces vendues dans la fenêtre du membre qui
 * n'ont pas de ligne (`HarvestWeekLib::getSoldAbsent()`), la carte qui les énumère aux deux saisies
 * (`HarvestWeekUi::getSold()`), et le « + » que le nom d'une espèce demande au serveur (`harvestWeek:opener`).
 * Les réponses ciblées qui le redessinent se comparent dans `FingerprintTest` (`testSold*`).
 *
 * Le décor est monté dans la transaction de la méthode, sur la structure du décor `series` : des espèces, leurs
 * produits et des ventes d'un client, posés par `HarvestFixtureTest`.
 *
 * Lancement : dev/test package=planning file=HarvestSold
 */
class HarvestSoldTest extends HarvestFixtureTest {

	/**
	 * Les espèces vendues sans ligne, par unité de produit, triées par nom : une espèce listée n'y est pas, la
	 * fenêtre borne les ventes, et un produit supprimé ou à variantes ne compte pas, comme dans la colonne des ventes.
	 */
	public function testAbsent(): void {

		$ePlantA = $this->createPlantNamed('A');
		$ePlantB = $this->createPlantNamed('B');
		$ePlantListed = $this->createPlantNamed('C');

		$this->createSaleWith($this->createProduct('Au kilo', $this->getUnit(\series\Task::KG), ePlant: $ePlantB), 2.0, 1);
		$this->createSaleWith($this->createProduct('Au kilo', $this->getUnit(\series\Task::KG), ePlant: $ePlantB), 1.5, 2);
		$this->createSaleWith($this->createProduct('En bottes', $this->getUnit(\series\Task::BUNCH), ePlant: $ePlantB), 4.0, 1);
		$this->createSaleWith($this->createProduct('Au kilo', $this->getUnit(\series\Task::KG), ePlant: $ePlantA), 3.0, 5);
		$this->createSaleWith($this->createProduct('Au kilo', $this->getUnit(\series\Task::KG), ePlant: $ePlantListed), 3.0, 1);

		$eProductDeleted = $this->createProduct('Supprimé', $this->getUnit(\series\Task::KG), ePlant: $ePlantA);
		$this->createSaleWith($eProductDeleted, 10.0, 1);
		\product\Product::model()->update($eProductDeleted, ['status' => \product\Product::DELETED]);

		$read = fn(int $salesDays) => array_map(
			fn($entry) => array_values(array_map(fn($sold) => $sold['value'].' '.$sold['unit']['fqn'], $entry['sold'])),
			array_intersect_key(HarvestWeekLib::getSoldAbsent($this->eStructure, $salesDays, [$ePlantListed['id']]), array_flip([$ePlantA['id'], $ePlantB['id'], $ePlantListed['id']]))
		);

		$this->assertEquals([
			$ePlantA['id'] => ['3 kg'],
			$ePlantB['id'] => ['3.5 kg', '4 bunch'],
		], $read(7), 'à 7 jours, les espèces vendues sans ligne, leurs unités ou leur ordre ne sont pas ceux attendus');

		$this->assertEquals([
			$ePlantB['id'] => ['2 kg', '4 bunch'],
		], $read(1), 'à 1 jour, la fenêtre ne borne pas les ventes du bloc');

	}

	/**
	 * La carte aux deux saisies, colonnes des ventes allumées comme éteintes, sur la fenêtre du membre : une ligne par
	 * espèce vendue, dont le nom demande son « + ». Ce que la carte dessine se juge dans Chrome.
	 */
	public function testRender(): void {

		$ePlant = $this->createPlantNamed('Vendue');
		$this->createSaleWith($this->createProduct('Au kilo', $this->getUnit(\series\Task::KG), ePlant: $ePlant), 2.0, 1);

		foreach([\structure\Member::SERIES, \structure\Member::PLANT] as $entry) {

			$this->setEntry($entry);

			foreach([TRUE, FALSE] as $sales) {

				[$document, $data] = $this->render(sales: $sales);

				if($this->assertDecorPresent($data->canSales, 'le membre du décor vend sur la structure '.static::STRUCTURE) === FALSE) {
					return;
				}

				$case = 'saisie '.$entry.', ventes '.($sales ? 'allumées' : 'éteintes');

				$row = $document->getElementById('planning-harvest-sold-'.$ePlant['id']);

				if($this->assertTrue(isset($data->sold[$ePlant['id']]) and $row !== NULL, $case.' : le bloc du bas ne liste pas l\'espèce vendue') === FALSE) {
					continue;
				}

				$this->assertEquals([2.0], array_values(array_map(fn($sold) => $sold['value'], $data->sold[$ePlant['id']]['sold'])), $case.' : le bloc ne porte pas la vente de l\'espèce');
				$this->assertTrue(str_contains($row->querySelector('[data-keypad-opener]')?->getAttribute('data-keypad-opener') ?? '', 'harvestWeek:opener?') and str_contains($row->querySelector('[data-keypad-opener]')->getAttribute('data-keypad-opener'), 'plant='.$ePlant['id']), $case.' : le nom de l\'espèce ne demande pas son « + »');

			}

		}

		// La fenêtre d'aujourd'hui seul ne voit pas la vente du lendemain
		\structure\MemberLib::setView('viewPlanningSalesDays', \structure\StructureLib::getById($this->eStructure['id']), 0);

		$this->setEntry(\structure\Member::SERIES);
		[$document, $data] = $this->render();

		$this->assertFalse(isset($data->sold[$ePlant['id']]), 'aujourd\'hui, la vente du lendemain est dans le bloc du bas');
		$this->assertTrue($document->getElementById('planning-harvest-sold-'.$ePlant['id']) === NULL, 'aujourd\'hui, l\'espèce vendue le lendemain a sa ligne dans le bloc');

	}

	/**
	 * La fenêtre des ventes part d'aujourd'hui : seule la semaine en cours énumère les espèces vendues, aux deux saisies.
	 * Une semaine passée garde la carte et Nouvelle récolte, sans liste (décidé le 2026-12-08) ; une semaine
	 * sans ligne garde son bloc vide et son bouton, la carte restant vide comme avant.
	 */
	public function testWeek(): void {

		$ePlant = $this->createPlantNamed('Vendue');
		$this->createSaleWith($this->createProduct('Au kilo', $this->getUnit(\series\Task::KG), ePlant: $ePlant), 2.0, 1);

		$weekPast = toWeek(strtotime(\Clock::date().' - 14 days'));

		foreach([\structure\Member::SERIES, \structure\Member::PLANT] as $entry) {

			$this->setEntry($entry);

			[$document, $data] = $this->render(sales: TRUE);

			if($this->assertDecorPresent($data->canSales and $data->canCreate, 'la semaine en cours, saisie '.$entry.', pour un membre qui vend et récolte') === FALSE) {
				return;
			}

			$this->assertTrue(isset($data->sold[$ePlant['id']]) and $document->getElementById('planning-harvest-sold-'.$ePlant['id']) !== NULL, 'saisie '.$entry.', la semaine en cours n\'énumère pas l\'espèce vendue');

			[$document, $data] = $this->render(week: $weekPast, sales: TRUE);

			$this->assertEquals([], $data->sold, 'saisie '.$entry.', une semaine passée énumère des espèces vendues');
			$this->assertTrue($document->getElementById('planning-harvest-sold-'.$ePlant['id']) === NULL, 'saisie '.$entry.', une semaine passée a une ligne d\'espèce vendue');
			$card = $document->getElementById('planning-harvest-sold');

			$this->assertTrue($card !== NULL and ($card->firstElementChild === NULL or $card->querySelector('[data-planning-harvest-create]') !== NULL), 'saisie '.$entry.', une semaine passée perd sa carte ou Nouvelle récolte');

		}

	}

	/**
	 * Une semaine à venir ne reçoit pas de saisie : la carte n'énumère rien et n'offre pas Nouvelle récolte, et le
	 * « + » d'une espèce se refuse.
	 */
	public function testFutureWeek(): void {

		$ePlant = $this->createPlantNamed('Vendue');
		$this->createSaleWith($this->createProduct('Au kilo', $this->getUnit(\series\Task::KG), ePlant: $ePlant), 2.0, 1);

		$week = toWeek(strtotime(\Clock::date().' + 14 days'));

		[$document, $data] = $this->render(week: $week);

		if($this->assertDecorPresent($data->canSales and $data->canCreate === FALSE, 'une semaine à venir sans saisie, pour un membre qui vend') === FALSE) {
			return;
		}

		$this->assertTrue($document->getElementById('planning-harvest-sold-'.$ePlant['id']) === NULL, 'semaine à venir, la carte énumère l\'espèce vendue');
		$this->assertTrue($document->querySelector('#planning-harvest-sold [data-planning-harvest-create]') === NULL, 'semaine à venir, la carte offre Nouvelle récolte');

		$action = $this->executePage('planning/harvestWeek:opener', ['id' => $this->eStructure['id'], 'week' => $week, 'plant' => $ePlant['id']], 'GET');

		$this->assertFalse($action instanceof \ViewAction, 'semaine à venir, le « + » d\'une espèce vendue est rendu');

	}

	/**
	 * Le « + » d'une espèce vendue ouvre le pavé de « Nouvelle récolte » sur elle : par série, la saisie hors série
	 * (`doHarvest` avec `plant`) ; par espèce, celle de l'espèce (`doHarvestSpecies`), au jour ouvert. L'espèce d'une autre structure
	 * se refuse.
	 */
	public function testOpener(): void {

		$ePlant = $this->createPlantNamed('Vendue');

		foreach([
			\structure\Member::SERIES => '/planning/harvestWeek:doHarvest',
			\structure\Member::PLANT => '/planning/harvestWeek:doHarvestSpecies',
		] as $entry => $url) {

			$this->setEntry($entry);

			[, $instructions, $action] = $this->call('opener', ['plant' => $ePlant['id'], 'open' => \Clock::date(), 'origin' => 'recoltes', 'screen' => \Clock::week()], 'GET');

			if($this->assertTrue($action instanceof \ViewAction, 'saisie '.$entry.', le « + » d\'une espèce est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
				continue;
			}

			$html = json_encode($instructions);

			$this->assertTrue(str_contains($html, 'data-keypad-url=\"'.str_replace('/', '\/', $url).'\"'), 'saisie '.$entry.', le « + » ne poste pas vers '.$url);
			$this->assertTrue(str_contains($html, 'PlanningHarvestKeypad.adopt('), 'saisie '.$entry.', la réponse n\'ouvre pas le pavé');

		}

		$action = $this->executePage('planning/harvestWeek:opener', ['id' => $this->eStructure['id'], 'week' => \Clock::week(), 'plant' => $this->createPlantForeign()['id']], 'GET');

		$this->assertFalse($action instanceof \ViewAction, 'l\'espèce d\'une autre structure ouvre un « + »');

	}

	private function createPlantNamed(string $prefix): \plant\Plant {

		$ePlant = $this->createPlant();

		\plant\Plant::model()->update($ePlant, ['name' => $prefix.' '.$ePlant['name']]);

		return \plant\PlantLib::getById($ePlant['id']);

	}

	private function setEntry(string $entry): void {

		\structure\MemberLib::setView('viewPlanningHarvestEntry', \structure\StructureLib::getById($this->eStructure['id']), $entry);

	}

}
?>
