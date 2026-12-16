<?php
namespace entry;

/**
 * La série qu'une récolte a retenue d'office, la seule à récolter ou la seule en phase, se change en puce comme la
 * variété (HN-B135) : les séries de l'espèce suivent la ligne qui écrit, avant les unités, la retenue allumée, et
 * chacune répond comme la question des séries.
 */
class HarvestSeriesChipTest extends EntryFixtureTest {

	public function setUp(): void {

		parent::setUp();

		$this->setClockInSeason();

	}

	private function getResults(string $text, array $answers = []): array {

		$cElement = new \Collection();
		$reading = EntryLib::read($this->eStructure, $text, $answers, cElement: $cElement);

		$results = EntryUi::getResults($this->eStructure, $reading, EntryLib::findObjects($cElement, $reading['pending']), EntryLib::findIntentions($this->eStructure, $reading['pending']));

		return [$reading, array_values(array_filter($results, fn(array $result) => str_starts_with($result['value'] ?? '', 'cultivation:')))];

	}

	/**
	 * Deux séries en phase, une seule à récolter : la récolte la retient sans question, et les deux séries
	 * s'offrent en puces, la retenue allumée, avant les unités.
	 */
	public function testDeducedSeriesIsChangeable(): void {

		$eCultivationTarget = $this->createCultivationInPhase(TRUE, 'Série A');
		$eCultivationOther = $this->createCultivationInPhase(TRUE, 'Série B');
		$this->createTaskTodo($eCultivationTarget, '+0 days');

		[$reading, $chips] = $this->getResults($this->getText('12 '));

		$this->assertEquals(EntryLib::WRITE, $reading['outcome'], 'la série à récolter s\'écrit sans question');
		$this->assertEquals($eCultivationTarget['id'], $reading['cultivation']['id']);
		$values = array_column($chips, 'value');
		sort($values);
		$expected = ['cultivation:'.$eCultivationTarget['id'], 'cultivation:'.$eCultivationOther['id']];
		sort($expected);

		$this->assertEquals($expected, $values, 'les deux séries en puces');
		$this->assertEquals(['cultivation:'.$eCultivationTarget['id']], array_column(array_filter($chips, fn(array $chip) => $chip['selected']), 'value'), 'la retenue allumée');

		$cElement = new \Collection();
		$results = EntryUi::getResults($this->eStructure, $reading, EntryLib::findObjects($cElement, $reading['pending']), EntryLib::findIntentions($this->eStructure, $reading['pending']));
		$values = array_column($results, 'value');
		$positionUnit = min(array_keys(array_filter($values, fn(string $value) => str_starts_with($value, 'unit:'))));

		$this->assertEquals('write', $values[0], 'la ligne qui écrit d\'abord');
		$this->assertTrue(max(array_keys(array_filter($values, fn(string $value) => str_starts_with($value, 'cultivation:')))) < $positionUnit, 'les séries avant les unités');

		// La puce de l'autre série répond comme la question : la quantité tapée reste, la série change.
		[$reading, $chips] = $this->getResults($this->getText('12 '), ['cultivation' => $eCultivationOther['id']]);

		$this->assertEquals([EntryLib::WRITE, $eCultivationOther['id'], 12.0], [$reading['outcome'], $reading['cultivation']['id'], (float)$reading['complements']['quantity']], 'l\'autre série, à la même quantité');
		$this->assertEquals(['cultivation:'.$eCultivationOther['id']], array_column(array_filter($chips, fn(array $chip) => $chip['selected']), 'value'), 'la choisie allumée');
		$this->assertEquals(2, count($chips), 'les puces restent après le choix');

		// Sans quantité, la phrase attend son nombre, et la série se change déjà.
		[$reading, $chips] = $this->getResults($this->getText());

		$this->assertEquals([EntryLib::ASK, $eCultivationTarget['id']], [$reading['outcome'], $reading['cultivation']['id']]);
		$this->assertEquals(2, count($chips), 'les puces dès l\'espèce dite');

	}

	/**
	 * Une seule série n'a rien à changer, et la case ou une série nommée dans la phrase disent déjà la leur.
	 */
	public function testNoChipWhenSeriesIsSaid(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE, 'Série A');

		[$reading, $chips] = $this->getResults($this->getText('12 '));

		$this->assertEquals([EntryLib::WRITE, []], [$reading['outcome'], $chips], 'une seule série, aucune puce');

		$eCultivationOther = $this->createCultivationInPhase(TRUE, 'Série B');
		$this->createTaskTodo($eCultivation, '+0 days');

		$cell = EntryLib::getCell($this->eStructure, [
			'cultivation' => (string)$eCultivationOther['id'],
			'date' => \Clock::date(),
			'variety' => '',
			'harvestSize' => '',
		]);

		[$reading, $chips] = $this->getResults('12 kg ', ['cell' => $cell]);

		$this->assertEquals([$eCultivationOther['id'], []], [$reading['cultivation']['id'], $chips], 'la case dit sa série');

		[$reading, $chips] = $this->getResults($this->getText('série b 12 '));

		$this->assertEquals([$eCultivationOther['id'], []], [$reading['cultivation']['id'], $chips], 'la série nommée se corrige dans la phrase');

	}

	/**
	 * Une variété dite borne les puces aux séries qui la cultivent, comme elle borne la question : une autre
	 * série la refuserait.
	 */
	public function testVarietyBoundsTheChips(): void {

		$eCultivationA = $this->createCultivationInPhase(TRUE, 'Série A');
		$eCultivationB = $this->createCultivationInPhase(TRUE, 'Série B');
		$eCultivationC = $this->createCultivationInPhase(TRUE, 'Série C');
		$eVariety = $this->createVarietyOn('Noire', $eCultivationA);
		$this->createSlice($eCultivationB, $eVariety);
		$this->createTaskTodo($eCultivationA, '+0 days');

		[$reading, $chips] = $this->getResults($this->getText($eVariety['name'].' 12 '));

		$this->assertEquals($eCultivationA['id'], $reading['cultivation']['id']);
		$values = array_column($chips, 'value');
		$valuesSorted = $values;
		sort($valuesSorted);
		$expected = ['cultivation:'.$eCultivationA['id'], 'cultivation:'.$eCultivationB['id']];
		sort($expected);
		$this->assertEquals($expected, $valuesSorted, 'les deux séries de la variété, sans la série C');

		[$reading, $chips] = $this->getResults($this->getText($eVariety['name'].' 12 '), ['cultivation' => $eCultivationB['id']]);

		$this->assertEquals([EntryLib::WRITE, $eCultivationB['id']], [$reading['outcome'], $reading['cultivation']['id']], 'la puce de la série B s\'écrit');
		$this->assertEquals($values, array_column($chips, 'value'), 'la choisie s\'allume à sa place, l\'ordre ne bouge pas sous le doigt');
		$this->assertFalse(in_array('cultivation:'.$eCultivationC['id'], array_column($chips, 'value')), 'la série C reste hors des puces');

	}

	/**
	 * Une variété au nom que la phrase redit, suivi de lettres seules : un chiffre se lirait comme une quantité.
	 */
	private function createVarietyOn(string $name, \series\Cultivation $eCultivation): \plant\Variety {

		$eVariety = new \plant\Variety([
			'name' => $name.' '.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 8),
			'structure' => $this->eStructure,
			'plant' => $eCultivation['plant'],
			'fqn' => NULL,
			'reference' => new \reference\PlantVariety(),
			'supplierSeed' => new \work\Supplier(),
			'supplierPlant' => new \work\Supplier(),
		]);

		// Sans `build()` : il vérifierait le nom et les fournisseurs postés par le formulaire de variété, alors que
		// le décor fixe un nom que la phrase redit, chiffre compris.
		\plant\VarietyLib::create($eVariety);

		$this->createSlice($eCultivation, $eVariety);

		return $eVariety;

	}

}
