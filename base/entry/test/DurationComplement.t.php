<?php
namespace entry;

class DurationComplementTest extends \Test {

	private function read(string $text, string $intention = 'harvest'): array {

		$words = EntryLib::split($text);
		$value = NULL;

		DurationComplementLib::read($words, $value, EntryLib::getTyping($text, $words), $intention);

		return [$value, array_values($words)];

	}

	public function testForms(): void {

		$this->assertEquals([30, ['courgette', '12']], $this->read('courgette 12 30 min '));
		$this->assertEquals([30, ['courgette']], $this->read('courgette 30min '));
		$this->assertEquals([45, ['courgette']], $this->read('courgette 45 minutes '));
		$this->assertEquals([10, ['courgette']], $this->read('courgette 10 mn '));
		$this->assertEquals([60, ['courgette']], $this->read('courgette 1 h '));
		$this->assertEquals([120, ['courgette']], $this->read('courgette 2 heures '));
		$this->assertEquals([90, ['courgette']], $this->read('courgette 1h30 '));
		$this->assertEquals([90, ['courgette']], $this->read('courgette 1h30min '));
		$this->assertEquals([90, ['courgette']], $this->read('courgette 1 h 30 '));
		$this->assertEquals([90, ['courgette']], $this->read('courgette 1 h 30 min '));
		$this->assertEquals([90, ['courgette']], $this->read('courgette 1,5 h '));
		$this->assertEquals([90, ['courgette']], $this->read('courgette 90 min '));

	}

	/**
	 * Un nombre nu reste à la quantité, et des minutes suivies d'une unité de récolte aussi :
	 * « 1 h 30 kg » dit une heure et 30 kilos.
	 */
	public function testQuantityKept(): void {

		$this->assertEquals([NULL, ['courgette', '12']], $this->read('courgette 12 '));
		$this->assertEquals([NULL, ['courgette', '12', 'kg']], $this->read('courgette 12 kg '));
		$this->assertEquals([60, ['courgette', '30', 'kg']], $this->read('courgette 1 h 30 kg '));

	}

	/**
	 * Seuls une unité de récolte et un mois laissent les minutes de « 1 h 30 » au nombre (HN-B69) : « 2 h 30 3
	 * caisses » dit deux heures et demie et trois caisses, en frappe comme la phrase finie, « 1 h 30 hier » une heure
	 * et demie la veille, sans quantité, et « 1 h 12 juillet » une heure le 12 juillet.
	 */
	public function testQuantityAfter(): void {

		$this->assertEquals([150, ['courgette', '3', 'caisses']], $this->read('courgette 2 h 30 3 caisses '));
		$this->assertEquals([150, ['courgette', '3', 'caisses', 'de']], $this->read('courgette 2 h 30 3 caisses de'));
		$this->assertEquals([150, ['courgette', '3,5', 'kg']], $this->read('courgette 2 h 30 3,5 kg '));
		$this->assertEquals([150, ['courgette', '3']], $this->read('courgette 2 h 30 3'));
		$this->assertEquals([90, ['courgette', 'hier']], $this->read('courgette 1 h 30 hier '));
		$this->assertEquals([90, ['courgette', 'le', '12']], $this->read('courgette 1 h 30 le 12 '));
		$this->assertEquals([60, ['courgette', '30', 'c']], $this->read('courgette 1 h 30 c'), 'un début d\'unité en frappe garde le nombre');
		$this->assertEquals([60, ['courgette', '12', 'juillet']], $this->read('courgette 1 h 12 juillet '), 'un mois garde le jour à la date');
		$this->assertEquals([60, ['courgette', '30', 'juin']], $this->read('courgette 1 h 30 juin '));
		$this->assertEquals([60, ['courgette', '14', 'juil']], $this->read('courgette 1 h 14 juil'));
		$this->assertEquals([60, ['courgette', '14', 'j']], $this->read('courgette 1 h 14 j'), 'un début de mois en frappe aussi');
		$this->assertEquals([60, ['courgette', '1', 'er', 'juillet']], $this->read('courgette 1 h 1 er juillet '));

	}

	/**
	 * En cours de frappe, un début de mot de durée suffit, et un nombre tapé après la quantité attend
	 * son mot sans être refusé. La frappe finie, il redevient un mot que personne ne lit.
	 */
	public function testTyping(): void {

		$this->assertEquals([30, ['courgette', '12', 'kg']], $this->read('courgette 12 kg 30 mi'));
		$this->assertEquals([NULL, ['courgette', '12', 'kg', '30', 'm']], $this->read('courgette 12 kg 30 m'), 'un « m » seul attend sa deuxième lettre');
		$this->assertEquals([60, ['courgette', '12', 'kg']], $this->read('courgette 12 kg 1 he'));
		$this->assertEquals([63, ['courgette']], $this->read('courgette 1h3'));
		$this->assertEquals([DurationComplementLib::TYPING, ['courgette', '12', 'kg']], $this->read('courgette 12 kg 30'));
		$this->assertEquals([NULL, ['courgette', '12']], $this->read('courgette 12'));
		$this->assertEquals([NULL, ['courgette', '12', 'kg', '30']], $this->read('courgette 12 kg 30 '));
		$this->assertEquals([NULL, ['courgette', '12', 'kg', '30', 'm']], $this->read('courgette 12 kg 30 m '));

		$this->assertFalse(DurationComplementLib::isComplete(DurationComplementLib::TYPING));
		$this->assertTrue(DurationComplementLib::isComplete(30));
		$this->assertTrue(DurationComplementLib::isComplete(NULL));

	}

	/**
	 * Un nombre tapé sans son mot dit des minutes ou des heures, ce que la liste propose : chacune se garde quand
	 * elle tombe sur une minute entière et tient dans la journée.
	 */
	public function testChoices(): void {

		$this->assertEquals([45], DurationComplementLib::getChoices('45'), '45 h passerait la journée');
		$this->assertEquals([2, 120], DurationComplementLib::getChoices('2'));
		$this->assertEquals([24, DurationComplementLib::DAY], DurationComplementLib::getChoices('24'), 'la journée entière se garde');
		$this->assertEquals([90], DurationComplementLib::getChoices('1,5'), 'une minute et demie ne se compte pas');
		$this->assertEquals([246], DurationComplementLib::getChoices('4,1'), 'un produit flottant inexact garde ses heures');
		$this->assertEquals([], DurationComplementLib::getChoices('0'));
		$this->assertEquals([], DurationComplementLib::getChoices('2000'));

	}

	/**
	 * Une durée nulle, de plus d'une journée, ou des minutes de 60 et plus après des heures : la phrase
	 * est refusée, rien ne s'arrondit à la place de l'utilisateur.
	 */
	public function testRefused(): void {

		$this->assertEquals([DurationComplementLib::OVERFLOW, ['courgette']], $this->read('courgette 1h75 '));
		$this->assertEquals([DurationComplementLib::OVERFLOW, ['courgette']], $this->read('courgette 1,5 h 30 '));

		foreach([
			[0, 'duration'],
			[DurationComplementLib::DAY + 1, 'duration'],
			[DurationComplementLib::OVERFLOW, 'minutes'],
		] as [$value, $reason]) {

			$reading = EntryLib::getEmptyReading();

			DurationComplementLib::apply($reading, $value);

			$this->assertEquals(['reason' => $reason], $reading['refusal'], (string)$value);

		}

		foreach([1, DurationComplementLib::DAY, NULL, DurationComplementLib::TYPING] as $value) {

			$reading = EntryLib::getEmptyReading();

			DurationComplementLib::apply($reading, $value);

			$this->assertEquals(NULL, $reading['refusal'], (string)$value);

		}

	}

	/**
	 * Les quatre pas se proposent toujours, pour garder leur place sous le pointeur, et celui qui franchirait une
	 * borne s'y arrête : en bas au plus petit pas, la durée ne pouvant être nulle, en haut à ce qui reste de la
	 * journée. Une puce déjà à sa borne redonne la même durée.
	 */
	public function testStepsBounded(): void {

		$this->assertEquals(DurationComplementLib::STEPS, array_keys(DurationComplementLib::getSteps(0)), 'sans durée dite, les quatre pas');
		$this->assertEquals([-60 => 15, -15 => 15, 15 => 45, 60 => 90], DurationComplementLib::getSteps(30), 'une heure ôtée de 30 min s\'arrête au plus petit pas');
		$this->assertEquals([-60 => 15, -15 => 15, 15 => 30, 60 => 75], DurationComplementLib::getSteps(15), 'au plus petit pas, les moins redonnent la même durée');

		$this->assertEquals([-60 => 1350, -15 => 1395, 15 => 1425, 60 => 1440], DurationComplementLib::getSteps(1410), 'une heure ajoutée près des 24 h s\'arrête à la fin de la journée');
		$this->assertEquals([-60 => 1380, -15 => 1425, 15 => 1440, 60 => 1440], DurationComplementLib::getSteps(1440), 'à 24 h, les plus redonnent la même durée');
		$this->assertEquals([-60 => 60, -15 => 105, 15 => 120, 60 => 120], DurationComplementLib::getSteps(120, 1320), 'avec 22 h déjà écrites, la journée s\'arrête à 2 h');

	}

	public function testLabels(): void {

		$this->assertEquals('30 min', DurationComplementUi::getDuration(30));
		$this->assertEquals('1 h', DurationComplementUi::getDuration(60));
		$this->assertEquals('1 h 05', DurationComplementUi::getDuration(65));

		// Chaque durée qu'une puce donne se relit en elle-même : son jeton est son libellé.
		foreach(DurationComplementLib::ADDITIONS as $minutes) {
			$this->assertEquals([$minutes, ['courgette']], $this->read('courgette '.DurationComplementUi::getDuration($minutes).' '));
		}

	}

}
?>
