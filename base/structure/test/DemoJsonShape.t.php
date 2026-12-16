<?php
namespace structure;

/**
 * La forme qu'un json de trace garde dans la démonstration (`DemoLib::getJsonShape()`), sans base :
 * l'écran d'un import relit des listes et des comptes, la démonstration publique ne doit lire ni
 * libellé, ni montant, ni identifiant pris au relevé.
 *
 * Lancement : dev/test package=structure file=DemoJsonShape
 */
class DemoJsonShapeTest extends \Test {

	const KEYS_COUNT = ['count'];

	public function testShapeKeepsListsCountsAndDates(): void {

		$shape = DemoLib::getJsonShape([
			'count' => 3,
			'date' => '2026-11-14 10:00:00',
			'day' => '2026-11-14',
			'imported' => [['amount' => 12.5, 'label' => 'Libellé'], ['amount' => 3.0, 'label' => 'Autre']],
		], self::KEYS_COUNT);

		$this->assertEquals([
			'count' => 3,
			'date' => '2026-11-14 10:00:00',
			'day' => '2026-11-14',
			'imported' => [['amount' => 0.0, 'label' => ''], ['amount' => 0.0, 'label' => '']],
		], $shape, 'Une liste, un compte ou une date de la trace ne garde pas sa forme');

	}

	public function testShapeClearsValuesTakenFromStatement(): void {

		$shape = DemoLib::getJsonShape([
			'ibanStart' => 'FR76',
			'operation' => 4512,
			'note' => '2026-11-14 virement reçu',
			'AB12CD' => ['label' => 'Mouvement'],
		], self::KEYS_COUNT);

		$this->assertEquals([
			'ibanStart' => '',
			'operation' => 0,
			'note' => '',
			3 => ['label' => ''],
		], $shape, 'Une valeur lue au relevé, ou une clé qui l\'identifie, reste dans la trace de la démonstration');

	}

}
?>
