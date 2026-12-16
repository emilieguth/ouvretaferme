<?php
namespace structure;

/**
 * `StructureLib::disconnectDatabase()` rend les rattachements de packages qu'on lui passe, vide la
 * structure connectée et le cache de bases des modèles.
 *
 * Rien n'est lu ni écrit en base : `connectDatabase()` appelé avec `migrate: FALSE` ne fait que
 * rattacher des packages à un nom de base, et un modèle ne se connecte qu'à sa première requête.
 * La structure est donc un élément construit à la main, dont seul l'id sert, à nommer la base.
 *
 * Le test lit l'état de départ au lieu de le supposer, puis vérifie ses deux prémisses : un package
 * de structure que la configuration rattache à la base commune (`account`), un autre qu'elle ne
 * rattache à rien (`journal`). Sans elles, le retour à l'état de départ ne se distinguerait pas de
 * l'absence de retour.
 *
 * Lancement : dev/test package=structure file=DisconnectDatabase
 */
class DisconnectDatabaseTest extends \Test {

	const STRUCTURE_ID = FixtureLib::F1;

	private array $packages = [];
	private Structure $eStructure;

	/**
	 * L'état de départ se lit une fois par fichier, avant toute méthode : `tearDown()` tourne aussi
	 * quand `setUp()` n'a pas tourné, et rendrait alors un tableau vide, qui détache tous les packages
	 * du processus, celui du lanceur compris.
	 */
	public function init(): void {

		$this->packages = \Database::getPackages();
		$this->eStructure = new Structure(['id' => self::STRUCTURE_ID]);

	}

	public function tearDown(): void {

		StructureLib::disconnectDatabase($this->packages);

	}

	public function testStartState(): void {

		$this->assertTrue(
			array_key_exists('account', $this->packages),
			'prémisse : le package account est rattaché avant toute connexion'
		);

		$this->assertFalse(
			array_key_exists('journal', $this->packages),
			'prémisse : le package journal n\'est rattaché à rien avant toute connexion, sinon un fichier précédent a laissé sa connexion'
		);

		$this->assertFalse(Structure::isConnected($this->eStructure), 'prémisse : aucune structure connectée');

	}

	public function testConnectThenDisconnect(): void {

		$base = StructureSetting::getDatabaseName($this->eStructure);

		StructureLib::connectDatabase($this->eStructure, migrate: FALSE);

		$this->assertTrue(Structure::isConnected($this->eStructure), 'la structure est connectée');
		$this->assertEquals($base, \account\Account::model()->getDatabase(), 'account lit la base de la structure');
		$this->assertEquals($base, \journal\Operation::model()->getDatabase(), 'journal lit la base de la structure');

		StructureLib::disconnectDatabase($this->packages);

		$this->assertFalse(Structure::isConnected($this->eStructure), 'plus aucune structure connectée');
		$this->assertEquals($this->packages, \Database::getPackages(), 'les rattachements sont ceux de départ');

		$this->assertEquals(
			$this->packages['account'],
			\account\Account::model()->getDatabase(),
			'account relit la base que la configuration lui donne'
		);

		try {
			\journal\Operation::model()->getDatabase();
			$this->assertFail('journal ne lit plus aucune base');
		} catch(\Exception $e) {
			$this->assertException($e, 'Package \'journal\' is not registered');
		}

	}

	public function testGetConnectedAfterDisconnect(): void {

		StructureLib::connectDatabase($this->eStructure, migrate: FALSE);
		StructureLib::disconnectDatabase($this->packages);

		try {
			Structure::getConnected();
			$this->assertFail('getConnected() lève quand rien n\'est connecté');
		} catch(\Exception $e) {
			$this->assertException($e, 'No connected structure');
		}

	}

	/**
	 * Chaque package de structure revient à ce que l'état de départ en disait : sa base s'il y était,
	 * rien sinon. Les deux listes sont nommées, pour qu'un écart dise de quel package il s'agit.
	 */
	public function testEveryStructurePackage(): void {

		StructureLib::connectDatabase($this->eStructure, migrate: FALSE);
		StructureLib::disconnectDatabase($this->packages);

		$packagesWrong = [];
		$packagesLeft = [];

		foreach(StructureSetting::getPackages() as $package) {

			try {
				$base = \Database::getBase($package);
			} catch(\Exception) {
				$base = NULL;
			}

			if(array_key_exists($package, $this->packages)) {

				if($base !== $this->packages[$package]) {
					$packagesWrong[] = $package;
				}

			} else if($base !== NULL) {
				$packagesLeft[] = $package;
			}

		}

		$this->assertEquals([], $packagesWrong, 'packages qui ne relisent pas leur base de départ : '.implode(', ', $packagesWrong));
		$this->assertEquals([], $packagesLeft, 'packages restés rattachés à la base de la structure : '.implode(', ', $packagesLeft));

	}

}
?>
