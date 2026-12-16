<?php
namespace entry;

/**
 * En tête de la phrase, un mot d'intention en dit toujours le verbe. Ailleurs, il ne le dit que si la phrase se lit
 * avec lui : une phrase qu'il fait refuser se relit sans lui, quelle que soit l'intention qu'il nomme (HN-B115).
 */
class VerbPositionTest extends EntryFixtureTest {

	/**
	 * En tête, derrière le jour, ou derrière l'objet et sa quantité, le verbe se lit comme avant.
	 */
	public function testHeadAndEnd(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);

		$name = $this->getPlant()['name'];

		foreach([
			'récolte '.$name.' 12 kg ',
			'hier récolte '.$name.' 12 kg ',
			'12 kg de '.$name.' récolte ',
		] as $text) {

			$reading = $this->read($text);

			$this->assertEquals('harvest', $reading['intention'], $text);
			$this->assertEquals(['recolte'], $reading['verb'], $text);
			$this->assertEquals(EntryLib::WRITE, $reading['outcome'], $text);
			$this->assertEquals($eCultivation['id'], $reading['cultivation']['id'], $text);

		}

	}

	/**
	 * En frappe, un complément commencé derrière le verbe ne le fait pas perdre : la phrase garde son intention à
	 * chaque lettre.
	 */
	public function testTyping(): void {

		$this->createCultivationInPhase(TRUE);

		$name = $this->getPlant()['name'];

		foreach([
			$name.' récolte 2',
			$name.' récolte 2 k',
			$name.' récolte 2 kg',
		] as $text) {

			$reading = $this->read($text);

			$this->assertEquals('harvest', $reading['intention'], $text);
			$this->assertEquals(['recolte'], $reading['verb'], $text);

		}

	}

	/**
	 * Au milieu de la phrase, le mot d'une autre intention ne la prend pas : la phrase se lit sans lui, en récolte
	 * devinée, et s'écrit.
	 */
	public function testMiddleIgnored(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);

		$name = $this->getPlant()['name'];

		foreach(['fait', 'vente', 'temps', 'intervention'] as $verb) {

			$text = $name.' '.$verb.' 12 kg ';
			$reading = $this->read($text);

			$this->assertEquals('harvest', $reading['intention'], $text);
			$this->assertEquals([], $reading['verb'], $text.', le verbe se devine');
			$this->assertEquals(NULL, $reading['refusal'], $text);
			$this->assertEquals(EntryLib::WRITE, $reading['outcome'], $text);
			$this->assertEquals($eCultivation['id'], $reading['cultivation']['id'], $text);

		}

	}

	/**
	 * Derrière un verbe déjà lu, le mot d'une autre intention ne fait pas refuser la phrase.
	 */
	public function testSecondVerbIgnored(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);

		$name = $this->getPlant()['name'];

		foreach([
			'récolte '.$name.' fait 12 kg ',
			'récolte '.$name.' 12 kg fait ',
		] as $text) {

			$reading = $this->read($text);

			$this->assertEquals('harvest', $reading['intention'], $text);
			$this->assertEquals(NULL, $reading['refusal'], $text);
			$this->assertEquals(EntryLib::WRITE, $reading['outcome'], $text);
			$this->assertEquals($eCultivation['id'], $reading['cultivation']['id'], $text);

		}

	}

	/**
	 * Derrière une action et l'espèce qu'elle touche, la coche se lit comme en tête.
	 */
	public function testEndAfterPlant(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);

		$eAction = new \work\Action([
			'name' => 'Zzverbe'.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 10),
			'structure' => $this->eStructure,
			'categories' => [$this->getCategoryCulture()['id']],
		]);

		// Sans `build()` : le décor fixe le nom et la catégorie, que le formulaire d'action vérifierait.
		\work\ActionLib::create($eAction);

		$text = $eAction['name'].' '.$this->getPlant()['name'].' fait ';
		$reading = $this->read($text);

		$this->assertEquals('done', $reading['intention'], $text);
		$this->assertEquals(['fait'], $reading['verb'], $text);
		$this->assertEquals(NULL, $reading['refusal'], $text);
		$this->assertEquals(-$eAction['id'], $reading['object']['id'], $text.', l\'objet nomme l\'action');

		// Refusée sur son jour, la coche qui nomme déjà son action garde son verbe et son refus, plutôt qu'une
		// autre intention devinée sans lui.
		$text = $eAction['name'].' fait demain ';
		$reading = $this->read($text);

		$this->assertEquals('done', $reading['intention'], $text);
		$this->assertEquals(['fait'], $reading['verb'], $text);
		$this->assertEquals('future', $reading['refusal']['reason'] ?? NULL, $text);

	}

	/**
	 * Un objet mal tapé devant le verbe ne le fait pas perdre : la phrase est refusée sur l'objet, sous son
	 * intention.
	 */
	public function testMistypedObjectKeepsVerb(): void {

		$this->createCultivationInPhase(TRUE);

		$text = 'zzqxwv récolte 2 kg ';
		$reading = $this->read($text);

		$this->assertEquals('harvest', $reading['intention'], $text);
		$this->assertEquals(['recolte'], $reading['verb'], $text);
		$this->assertEquals('object', $reading['refusal']['reason'] ?? NULL, $text);

	}

	/**
	 * En tête, le verbe tient même quand la phrase se lirait sans lui : l'espèce qui suit n'en fait pas une récolte.
	 */
	public function testHeadKept(): void {

		$this->createCultivationInPhase(TRUE);

		$name = $this->getPlant()['name'];

		foreach(['fait' => 'done', 'intervention' => 'intervention'] as $verb => $intention) {

			$text = $verb.' '.$name.' 12 kg ';
			$reading = $this->read($text);

			$this->assertEquals($intention, $reading['intention'], $text);
			$this->assertEquals([$verb], $reading['verb'], $text);
			$this->assertTrue($reading['outcome'] !== EntryLib::WRITE, $text.', rien ne s\'écrit');

		}

	}

	/**
	 * Au milieu, le verbe tombe aussi pendant la frappe d'un complément, et quand la phrase sans lui nomme son
	 * objet, c'est son refus à elle qui s'affiche : la quantité nulle, plutôt qu'un objet qui n'existe pas.
	 */
	public function testMiddleIgnoredWhileTyping(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);

		$name = $this->getPlant()['name'];

		foreach([
			$name.' fait 2 k' => NULL,
			$name.' fait 0 kg ' => 'quantity',
		] as $text => $refusal) {

			$reading = $this->read($text);

			$this->assertEquals('harvest', $reading['intention'], $text);
			$this->assertEquals([], $reading['verb'], $text);
			$this->assertEquals($eCultivation['plant']['id'], $reading['object']['id'], $text);
			$this->assertEquals($refusal, $reading['refusal']['reason'] ?? NULL, $text);

		}

	}


	/**
	 * Au milieu, le verbe tombe aussi quand la phrase sans lui pose une question sans nommer d'objet : le début
	 * qui lit deux espèces reste à choisir, sous la récolte, sans refus.
	 */
	public function testMiddleIgnoredOnQuestion(): void {

		$this->createCultivation($this->createSeries('Série A'), $this->createPlant('Zzpréfixe un'));
		$this->createCultivation($this->createSeries('Série B'), $this->createPlant('Zzpréfixe deux'));

		$text = 'zzpréfixe fait 2 kg ';
		$reading = $this->read($text);

		$this->assertEquals('harvest', $reading['intention'], $text);
		$this->assertEquals(NULL, $reading['refusal'], $text);

	}

}
?>
