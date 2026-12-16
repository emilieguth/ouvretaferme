<?php
namespace entry;

/**
 * « courgette 3 caisses » : une récolte comptée en caisses s'écrit en kilos, au poids de caisse de l'espèce
 * (`plant.crateWeight`), par le calcul et l'arrondi du panneau Consigner (`\series\TaskLib::prepareHarvestForWeek()`,
 * `\planning\HarvestWeekLib::getCrateQuantity()`). Comme dans le panneau, les caisses ne valent qu'en kilos, et
 * le poids dit dans la phrase (« 3 caisses de 8 kg ») se règle sur l'espèce ; sans poids, la phrase le demande.
 */
class HarvestCrateTest extends EntryFixtureTest {

	/**
	 * Le poids d'une caisse de l'espèce du décor.
	 */
	private function setCrateWeight(?float $crateWeight): \plant\Plant {

		$ePlant = $this->getPlant();
		$ePlant['crateWeight'] = $crateWeight;

		// Sans `build()` : il lit le poids posté par le panneau et le refuse à qui ne peut pas écrire l'espèce,
		// alors que le décor fixe lui-même le poids, absent compris, que seule une écriture directe remet à NULL.
		\plant\PlantLib::update($ePlant, ['crateWeight']);

		return $ePlant;

	}

	public function testWords(): void {

		$this->createCultivationInPhase(TRUE);
		$this->setCrateWeight(8.0);

		foreach(['3 caisses ', '3 caisse ', '3 cs ', '3 Caisses', '3 c', '3 cai'] as $rest) {

			$reading = $this->read($this->getText($rest));

			$this->assertEquals(UnitComplementLib::CRATE, $reading['complements']['unit'], '« '.$rest.' » se lit en caisses');
			$this->assertEquals(EntryLib::WRITE, $reading['outcome'], '« '.$rest.' » s\'écrit');
			$this->assertEquals(24.0, $reading['confirmation']['quantity'], '« '.$rest.' » écrit 3 caisses de 8 kg');

		}

	}

	/**
	 * Trois caisses de 8 kg écrivent 24 kg sur la récolte de la semaine, et la confirmation garde le nombre de
	 * caisses que la phrase a dit.
	 */
	public function testWrite(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);
		$this->setCrateWeight(8.0);

		$reading = $this->read($this->getText('3 caisses '));

		$this->assertEquals(EntryLib::WRITE, $reading['outcome']);
		$this->assertEquals(24.0, $reading['confirmation']['quantity']);
		$this->assertEquals(3.0, $reading['confirmation']['crates']);
		$this->assertEquals(\series\Task::KG, $reading['confirmation']['unit']);

		EntryLib::write($this->eStructure, $reading);

		$cTask = $this->getHarvest($eCultivation);

		$this->assertEquals(1, $cTask->count());
		$this->assertEquals(24.0, (float)$cTask->first()['harvest'], '3 caisses de 8 kg écrivent 24 kg');
		$this->assertEquals(\series\Task::KG, $cTask->first()['harvestUnit']);

		// Sans poids dit, la saisie lit celui de l'espèce et n'y touche pas.
		$this->assertEquals(8.0, (float)\plant\PlantLib::getById($this->getPlant()['id'])['crateWeight'], 'la saisie ne touche pas au poids');

		// Le total du jour compte en kilos : la saisie suivante en kilos s'y ajoute.
		$reading = $this->read($this->getText('6 kg '));

		$this->assertEquals(30.0, $reading['confirmation']['today']);
		$this->assertEquals(NULL, $reading['confirmation']['crates']);

	}

	/**
	 * Le même arrondi au dixième de kilo que le panneau : 3 caisses de 2,25 kg écrivent 6,8 kg.
	 */
	public function testRounding(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);
		$ePlant = $this->setCrateWeight(2.25);

		$reading = $this->read($this->getText('3 caisses '));

		$this->assertEquals(\planning\HarvestWeekLib::getCrateQuantity($ePlant, 3.0), $reading['confirmation']['quantity'], 'la confirmation convertit comme le panneau');
		$this->assertEquals(6.8, $reading['confirmation']['quantity']);

		EntryLib::write($this->eStructure, $reading);

		$this->assertEquals(6.8, (float)$this->getHarvest($eCultivation)->first()['harvest'], 'l\'écriture convertit comme la confirmation');

	}

	/**
	 * Les caisses se comptent, comme les pièces et les bottes : la lecture leur refuse la virgule.
	 */
	public function testWhole(): void {

		$this->createCultivationInPhase(TRUE);
		$this->setCrateWeight(8.0);

		$reading = $this->read($this->getText('2,5 caisses '));

		$this->assertEquals(['reason' => 'whole', 'unit' => UnitComplementLib::CRATE], $reading['refusal']);
		$this->assertEquals(NULL, $reading['confirmation']);

	}

	/**
	 * Une espèce sans poids de caisse le demande, une fois le nombre de caisses dit, et rien ne s'écrit avant.
	 * Le mot seul attend d'abord le nombre.
	 */
	public function testWeightAwaited(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);
		$ePlant = $this->setCrateWeight(NULL);

		foreach(['caisses ', '3 caisses ', '3 caisses de '] as $rest) {

			$reading = $this->read($this->getText($rest));

			$this->assertEquals([EntryLib::ASK, NULL], [$reading['outcome'], $reading['refusal']], '« '.$rest.' » attend');

		}

		$reading = $this->read($this->getText('3 caisses '));

		$this->assertEquals(CrateWeightComplementUi::getQuestion($ePlant), HarvestIntentionUi::getAwaited($reading), 'la question est le poids');
		$this->assertTrue(in_array(UnitComplementLib::CRATE, array_column($reading['units'], 'unit'), TRUE), 'sous la question, la puce des caisses');

		$this->assertTrue(HarvestIntentionUi::getAwaited($this->read($this->getText('caisses '))) !== CrateWeightComplementUi::getQuestion($ePlant), 'sans nombre, la question est encore le nombre');

		$this->assertEquals(0, $this->getHarvest($eCultivation)->count());

	}

	/**
	 * « 3 caisses de 8 kg » : le poids dit convertit la récolte et s'écrit sur l'espèce avec elle, comme le champ
	 * du panneau Consigner. L'unité du poids peut se taire, et la virgule se lit comme le point.
	 */
	public function testWeightSaid(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);
		$ePlant = $this->setCrateWeight(NULL);

		foreach(['3 caisses de 8 kg ' => 24.0, '3 caisses de 8 ' => 24.0, '3 caisses de 8kg ' => 24.0, '3 caisses de 6,5 kg ' => 19.5, 'caisses de 8 kg 3 ' => 24.0] as $rest => $quantity) {

			$reading = $this->read($this->getText($rest));

			$this->assertEquals(EntryLib::WRITE, $reading['outcome'], '« '.$rest.' » s\'écrit');
			$this->assertEquals([$quantity, 3.0], [$reading['confirmation']['quantity'], $reading['confirmation']['crates']], '« '.$rest.' » convertit au poids dit');
			$this->assertTrue($reading['confirmation']['ePlantCrate']['crateWeightChanged'], '« '.$rest.' » change le poids de l\'espèce');

		}

		$this->assertEquals(NULL, $this->read($this->getText('3 caisses de 0'))['complements']['crateWeight'], 'le zéro en frappe commence 0,5');

		$reading = $this->read($this->getText('3 caisses de 8,'));
		$this->assertEquals([NULL, EntryLib::ASK], [$reading['complements']['crateWeight'], $reading['outcome']], 'la virgule en frappe attend sa décimale, rien ne s\'écrit');

		// Ni au poids de l'espèce quand elle en a un.
		$this->setCrateWeight(8.0);
		$this->assertEquals(EntryLib::ASK, $this->read($this->getText('3 caisses de 6,'))['outcome'], 'le poids en frappe n\'écrit pas au poids de l\'espèce');
		$this->setCrateWeight(NULL);

		foreach(['3 caisses de 0 kg ', '3 caisses de 200 kg '] as $rest) {
			$this->assertEquals(['reason' => 'crateWeight'], $this->read($this->getText($rest))['refusal'], '« '.$rest.' » sort des bornes du poids');
		}
		$this->assertEquals(NULL, $this->read($this->getText('3 caisses 8 '))['complements']['crateWeight'], 'sans liaison, le second nombre n\'est pas un poids');

		// Seule une liaison relie les caisses à leur poids : la place vide d'une espèce ou d'un jour n'en est pas une.
		$reading = $this->read('récolte caisses '.$this->getPlant()['name'].' 3 ');
		$this->assertEquals([NULL, 3.0], [$reading['complements']['crateWeight'], $reading['complements']['quantity']], 'le nombre qui suit l\'espèce est la quantité');

		$reading = $this->read($this->getText('caisses hier 3 '));
		$this->assertEquals([NULL, 3.0], [$reading['complements']['crateWeight'], $reading['complements']['quantity']], 'le nombre qui suit le jour est la quantité');

		$this->assertEquals(NULL, $this->read($this->getText('3 caisses hier 8 '))['complements']['crateWeight'], 'le second nombre après le jour n\'est pas un poids');
		$this->assertEquals(NULL, $this->read($this->getText('3 caisses du 12 '))['complements']['crateWeight'], 'seul « de » dit le poids, « du 12 » est un jour');

		$reading = $this->read($this->getText('3 caisses de 8 kg '));

		EntryLib::write($this->eStructure, $reading);

		$this->assertEquals(24.0, (float)$this->getHarvest($eCultivation)->first()['harvest'], 'la récolte au poids dit');
		$this->assertEquals(8.0, (float)\plant\PlantLib::getById($ePlant['id'])['crateWeight'], 'le poids s\'écrit sur l\'espèce');

		// Le poids réglé vaut ensuite sans être redit, et un autre le remplace.
		$this->assertEquals(16.0, $this->read($this->getText('2 caisses '))['confirmation']['quantity'], 'le poids réglé vaut ensuite');

		$reading = $this->read($this->getText('2 caisses de 8 kg '));

		$this->assertFalse($reading['confirmation']['ePlantCrate']['crateWeightChanged'], 'le même poids ne change rien');

		$reading = $this->read($this->getText('2 caisses de 6 kg '));

		$this->assertEquals(12.0, $reading['confirmation']['quantity']);

		EntryLib::write($this->eStructure, $reading);

		$this->assertEquals(6.0, (float)\plant\PlantLib::getById($ePlant['id'])['crateWeight'], 'un autre poids remplace le premier');

	}

	/**
	 * La puce de l'unité pose le mot des caisses devant le nombre tapé ensuite, et le jeton de la série remet
	 * l'espèce entre les deux (`body.prefix`, `entry.js`) : « récolte caisse mâche 3 ». Le poids se dit alors derrière
	 * le nombre, « 3 de 8 kg », et se montre en grisé à la même place. Tapée d'un trait, la phrase se lit de même.
	 */
	public function testWeightAfterCount(): void {

		$this->createCultivationInPhase(TRUE);
		$this->setCrateWeight(NULL);

		$prefix = 'récolte caisse '.$this->getPlant()['name'].' ';

		foreach([$prefix.'3 de 8 kg ' => 24.0, $prefix.'3 de 8 ' => 24.0, $prefix.'3 de 6,5 kg ' => 19.5, $prefix.'3 de 8' => 24.0, $this->getText('caisses 3 de 8 kg ') => 24.0] as $text => $quantity) {

			$reading = $this->read($text);

			$this->assertEquals(EntryLib::WRITE, $reading['outcome'], '« '.$text.' » s\'écrit');
			$this->assertEquals([$quantity, 3.0], [$reading['confirmation']['quantity'], $reading['confirmation']['crates']], '« '.$text.' » convertit au poids dit');

		}

		$this->assertEquals(['duration' => 480, 'crateWeight' => NULL], array_intersect_key($this->read($prefix.'3 de 8 h ')['complements'], ['duration' => TRUE, 'crateWeight' => TRUE]), 'un mot de durée reprend le nombre');
		$this->assertEquals(NULL, $this->read($prefix.'3 8 ')['complements']['crateWeight'], 'sans liaison, le second nombre n\'est pas un poids');
		$this->assertEquals(NULL, $this->read($this->getText('3 de 8 '))['complements']['crateWeight'], 'sans caisses, pas de poids de caisse');
		$this->assertEquals(NULL, $this->read($this->getText('3 de 8 caisses '))['complements']['crateWeight'], 'le mot des caisses dit après ne fait pas du second nombre leur poids');

		$hints = [
			'3' => ['complement' => 'crateWeight', 'place' => CrateWeightComplementLib::HINT_LINK, 'space' => TRUE],
			'3 ' => ['complement' => 'crateWeight', 'place' => CrateWeightComplementLib::HINT_LINK, 'space' => FALSE],
			'3 de' => ['complement' => 'crateWeight', 'place' => CrateWeightComplementLib::HINT_WEIGHT, 'space' => TRUE],
			'3 de ' => ['complement' => 'crateWeight', 'place' => CrateWeightComplementLib::HINT_WEIGHT, 'space' => FALSE],
			'3 de 8' => ['complement' => 'crateWeight', 'place' => CrateWeightComplementLib::HINT_UNIT, 'space' => TRUE],
			'3 de 8 kg' => NULL,
		];

		foreach($hints as $rest => $hint) {
			$text = $prefix.$rest;
			$this->assertEquals($hint, EntryLib::getHint($text, $this->read($text)), '« '.$rest.' »');
		}

		foreach(['3 caisses 8', '3 caisses 3', '3 caisses 3 de'] as $rest) {
			$this->assertEquals(NULL, EntryLib::getHint($this->getText($rest), $this->read($this->getText($rest))), '« '.$rest.' » : un nombre qui n\'est pas la quantité ne laisse pas la place du poids');
		}

	}

	/**
	 * Le poids se lit dès la frappe, « 3 caisses de 8 » sans espace : la durée, qui prend un nombre en frappe
	 * après la quantité pour le début d'une durée, ne le prend plus, et la question laisse la place à la ligne
	 * qui écrit.
	 */
	public function testWeightTyping(): void {

		$this->createCultivationInPhase(TRUE);
		$ePlant = $this->setCrateWeight(NULL);

		$reading = $this->read($this->getText('3 caisses de 8'));

		$this->assertEquals([8.0, NULL], [$reading['complements']['crateWeight'], $reading['complements']['duration']], 'le nombre en frappe est le poids');
		$this->assertEquals([EntryLib::WRITE, 24.0], [$reading['outcome'], $reading['confirmation']['quantity']], 'la récolte s\'écrit au poids tapé');
		$this->assertTrue(HarvestIntentionUi::getAwaited($reading) !== CrateWeightComplementUi::getQuestion($ePlant), 'la question est partie');

		$reading = $this->read($this->getText('3 caisses 8'));

		$this->assertEquals([DurationComplementLib::TYPING, NULL], [$reading['complements']['duration'], $reading['complements']['crateWeight']], 'sans liaison, le nombre en frappe reste le début d\'une durée');

		// Un mot qui suit le nombre le rend à la durée, à la date ou à la saison, qui le lisaient avant que le
		// poids se lise en frappe.
		$readings = [
			'3 caisses de 8 h' => ['duration' => 480],
			'3 caisses de 8 h ' => ['duration' => 480],
			'3 caisses de 30 min' => ['duration' => 30],
			'3 caisses de 1 h 30' => ['duration' => 90],
			'3 caisses de 12 octobre' => ['date' => \Clock::year().'-10-12'],
			'3 caisses de 2025' => ['season' => 2025],
		];

		foreach($readings as $rest => $complements) {

			$reading = $this->read($this->getText($rest));

			$this->assertEquals(NULL, $reading['complements']['crateWeight'], '« '.$rest.' » ne dit pas un poids');

			foreach($complements as $key => $value) {
				$this->assertEquals($value, $reading['complements'][$key], '« '.$rest.' »');
			}

		}

	}

	/**
	 * Le champ montre en grisé la place du poids tant qu'il manque (`EntryLib::getHint()`), puis l'unité derrière
	 * le poids en frappe.
	 */
	public function testHint(): void {

		$this->createCultivationInPhase(TRUE);
		$this->setCrateWeight(NULL);

		$hints = [
			'3 caisses' => ['complement' => 'crateWeight', 'place' => CrateWeightComplementLib::HINT_LINK, 'space' => TRUE],
			'3 caisses ' => ['complement' => 'crateWeight', 'place' => CrateWeightComplementLib::HINT_LINK, 'space' => FALSE],
			'3 caisses de' => ['complement' => 'crateWeight', 'place' => CrateWeightComplementLib::HINT_WEIGHT, 'space' => TRUE],
			'3 caisses de ' => ['complement' => 'crateWeight', 'place' => CrateWeightComplementLib::HINT_WEIGHT, 'space' => FALSE],
			'3 caisses de 8' => ['complement' => 'crateWeight', 'place' => CrateWeightComplementLib::HINT_UNIT, 'space' => TRUE],
			'3 caisses de 8 ' => NULL,
			'3 caisses de 8 kg' => NULL,
			'3 caisses de 8,' => NULL,
			'caisses' => NULL,
			'3 kg' => NULL,
		];

		foreach($hints as $rest => $hint) {
			$text = $this->getText($rest);
			$this->assertEquals($hint, EntryLib::getHint($text, $this->read($text)), '« '.$rest.' »');
		}

		$this->setCrateWeight(8.0);

		$this->assertEquals(NULL, EntryLib::getHint($this->getText('3 caisses'), $this->read($this->getText('3 caisses'))), 'une espèce qui a son poids n\'attend rien');
		$this->assertEquals(['complement' => 'crateWeight', 'place' => CrateWeightComplementLib::HINT_UNIT, 'space' => TRUE], EntryLib::getHint($this->getText('3 caisses de 6'), $this->read($this->getText('3 caisses de 6'))), 'sauf l\'unité d\'un autre poids tapé');

		// Le grisé ne se prend que sur un mot à taper tel quel, jamais sur la place du poids.
		foreach([CrateWeightComplementLib::HINT_LINK => FALSE, CrateWeightComplementLib::HINT_WEIGHT => FALSE, CrateWeightComplementLib::HINT_UNIT => TRUE] as $place => $takable) {
			$this->assertEquals($takable, CrateWeightComplementUi::getHint(['place' => $place, 'space' => TRUE])['takable'], $place);
		}

	}

	/**
	 * Le moteur ne lit que les intentions que l'utilisateur en ligne peut écrire (`EntryLib::getAllowed()`) :
	 * sans droit sur le planning, « 3 caisses » ne se lit pas en récolte.
	 */
	public function testNotReadWithoutPlanning(): void {

		$this->createCultivationInPhase(TRUE);
		$this->setCrateWeight(NULL);

		\user\ConnectionLib::setOnline(new \user\User());

		try {

			$reading = $this->read($this->getText('3 caisses '));

			$this->assertEquals([NULL, EntryLib::ASK, NULL], [$reading['intention'], $reading['outcome'], $reading['refusal']], 'sans membre en ligne, « 3 caisses » ne se lit pas en récolte');

		} finally {
			\user\ConnectionLib::setOnline($this->getMember());
		}

	}

	/**
	 * Une culture récoltée en bottes ne prend pas de caisses, qui se convertissent en kilos, et les caisses ne
	 * vont pas sur une autre intervention en kilos comme « 3 kg » : le panneau ne les offre qu'à l'unité de la
	 * récolte. Avec ou sans récolte de la semaine.
	 */
	public function testUnitNotKg(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);
		$this->setCrateWeight(8.0);

		// Sans `build()` : l'unité principale se choisit dans le formulaire de la culture, que le décor de `series`
		// ne poste pas.
		$eCultivation['mainUnit'] = \series\Cultivation::BUNCH;

		\series\Cultivation::model()
			->select(['mainUnit'])
			->update($eCultivation);

		$reading = $this->read($this->getText('3 caisses '));

		$this->assertEquals(['reason' => 'crateUnit', 'unit' => \series\Task::BUNCH], $reading['refusal'], 'sans récolte de la semaine');

		$this->createTaskTodo($eCultivation, '+0 day');

		$reading = $this->read($this->getText('3 caisses '));

		$this->assertEquals(['reason' => 'crateUnit', 'unit' => \series\Task::BUNCH], $reading['refusal'], 'avec une récolte de la semaine en bottes');
		$this->assertEquals(NULL, $reading['confirmation']);

	}

	/**
	 * Avec le temps, « courgette 3 caisses 30 min » : la récolte en kilos et le temps sur la même intervention.
	 */
	public function testTime(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);
		$this->setCrateWeight(8.0);

		if($this->assertDecorPresent($this->eStructure->hasTime(), 'la structure du décor suit le temps de travail') === FALSE) {
			return;
		}

		$reading = $this->read($this->getText('3 caisses 30 min '));

		$this->assertEquals(EntryLib::WRITE, $reading['outcome']);
		$this->assertEquals(24.0, $reading['confirmation']['quantity']);
		$this->assertEquals(30, $reading['confirmation']['minutes']);

		EntryLib::write($this->eStructure, $reading);

		$this->assertEquals(24.0, (float)$this->getHarvest($eCultivation)->first()['harvest']);

	}

	/**
	 * Annuler retire les kilos écrits, et l'intervention que la saisie avait créée.
	 */
	public function testCancel(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);
		$this->setCrateWeight(8.0);

		$reading = $this->read($this->getText('3 caisses '));

		EntryLib::write($this->eStructure, $reading);

		$eHarvest = $reading['confirmation']['eTask']['eHarvest'];

		$this->assertEquals(24.0, (float)$eHarvest['quantity']);

		$this->cancelUndo($reading['undo']);

		$this->assertEquals(0, $this->getHarvest($eCultivation)->count(), 'l\'intervention créée part avec ses kilos');

	}

	/**
	 * Annuler une récolte qui a dit le poids d'une caisse laisse ce poids à l'espèce.
	 */
	public function testCancelKeepsCrateWeight(): void {

		$this->createCultivationInPhase(TRUE);
		$this->setCrateWeight(NULL);

		$reading = $this->read($this->getText('3 caisses de 8 kg '));

		EntryLib::write($this->eStructure, $reading);

		$this->cancelUndo($reading['undo']);

		$this->assertEquals(8.0, (float)\plant\PlantLib::getById($this->getPlant()['id'])['crateWeight'], 'le poids dit reste après l\'annulation');

	}

	/**
	 * Le mot seul, sans quantité, attend le nombre de caisses.
	 */
	public function testQuantityMissing(): void {

		$this->createCultivationInPhase(TRUE);
		$this->setCrateWeight(8.0);

		$reading = $this->read($this->getText('caisses '));

		$this->assertEquals(EntryLib::ASK, $reading['outcome']);
		$this->assertEquals(NULL, $reading['refusal']);
		$this->assertEquals(UnitComplementLib::CRATE, $reading['complements']['unit']);

	}

}
?>
