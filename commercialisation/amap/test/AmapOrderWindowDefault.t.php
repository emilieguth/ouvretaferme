<?php
namespace amap;

/**
 * La fenêtre de commande par défaut d'une AMAP : celle qu'elle reçoit en naissant, et celle que la
 * reprise `commercialisation/amap/migration/2026-11-22-amap-fenetre-par-defaut.php` pose sur les AMAP
 * nées sans elle.
 *
 * Ce qui s'y prouve :
 * 1. la reprise pose la fenêtre entière sur une configuration qui n'en a pas, et sur une à qui
 *    manque une seule borne, puis se dit jouée ;
 * 2. elle laisse telle quelle une fenêtre que le bureau a réglée ;
 * 3. ses valeurs, écrites en littéral, sont celles de `Configuration::ORDER_WINDOW_DEFAULT` ;
 * 4. une AMAP qui nait reçoit cette fenêtre (`ConfigurationLib::createForStructure()`).
 *
 * La reprise se joue dans la transaction du cas, sur toutes les configurations que la dev porte :
 * l'annulation les remet. La création se joue sur l'AMAP du décor, dont la configuration est retirée
 * dans la transaction : créer une AMAP créerait une base, qu'aucune transaction n'annule.
 *
 * Lancement : dev/test package=amap file=AmapOrderWindowDefault
 */
class AmapOrderWindowDefaultTest extends AmapFixtureTest {

	const SCRIPT = LIME_DIRECTORY.'/commercialisation/amap/migration/2026-11-22-amap-fenetre-par-defaut.php';

	const WINDOW_POSED = [
		'orderStartDays' => 7,
		'orderStartTime' => '09:30:00',
		'orderEndDays' => 2,
		'orderEndTime' => '18:00:00',
	];

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	public function testScriptFillsAMissingWindow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$script = require self::SCRIPT;
		$eStructure = $this->getStructure($this->amap);

		$this->window($eStructure, array_fill_keys(array_keys(self::WINDOW_POSED), NULL));

		$this->assertFalse($script->check(), 'une AMAP sans fenêtre : la reprise reste à jouer');

		$script->run();

		$this->assertEquals($script::WINDOW, $this->read($eStructure), 'sans fenêtre, l\'AMAP reçoit la fenêtre par défaut');
		$this->assertTrue($script->check(), 'jouée, la reprise se dit jouée');

		// Une seule borne vide suffit : la fenêtre entière est posée, la borne gardée comprise.
		$this->window($eStructure, ['orderEndTime' => NULL] + self::WINDOW_POSED);

		$this->assertFalse($script->check(), 'une borne manque : la reprise reste à jouer');

		$script->run();

		$this->assertEquals($script::WINDOW, $this->read($eStructure), 'une borne manquante, l\'AMAP reçoit la fenêtre par défaut entière');

	}

	public function testScriptLeavesAPosedWindow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$script = require self::SCRIPT;
		$eStructure = $this->getStructure($this->amap);

		$this->window($eStructure, self::WINDOW_POSED);

		$script->run();

		$this->assertEquals(self::WINDOW_POSED, $this->read($eStructure), 'la fenêtre réglée par le bureau ne change pas');

	}

	public function testScriptWritesTheDefault(): void {

		$script = require self::SCRIPT;

		$this->assertEquals(Configuration::ORDER_WINDOW_DEFAULT, $script::WINDOW, 'la reprise et la création ne posent pas la même fenêtre');

	}

	public function testNewAmapGetsTheDefault(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// La boutique de l'AMAP nomme son auteur.
		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$eStructure = $this->getStructure($this->amap);

		ConfigurationLib::delete(ConfigurationLib::readByStructure($eStructure));

		$this->assertFalse(Configuration::model()->whereAmap($eStructure)->exists(), 'la configuration de l\'AMAP du décor n\'est pas retirée');

		ConfigurationLib::createForStructure($eStructure);

		$this->assertEquals(Configuration::ORDER_WINDOW_DEFAULT, $this->read($eStructure), 'une AMAP qui nait n\'a pas la fenêtre par défaut');

	}

	private function window(\structure\Structure $eStructure, array $window): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration->merge($window);

		ConfigurationLib::update($eConfiguration, array_keys($window));

	}

	private function read(\structure\Structure $eStructure): array {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		return array_intersect_key($eConfiguration->getArrayCopy(), self::WINDOW_POSED);

	}

}
?>
