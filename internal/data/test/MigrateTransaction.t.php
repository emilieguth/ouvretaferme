<?php
namespace data;

/**
 * MigrateLib::live() ne migre pas au milieu d'une transaction ouverte.
 *
 * Une migration exécute du DDL (`rebuild()`, `ALTER`), et MySQL valide implicitement la transaction
 * ouverte sur la connexion au premier DDL. Or `live()` part de `StructureLib::connectDatabase()`, que
 * le code appelle souvent au milieu d'une écriture. Vu en production le 11/09/2026 pendant
 * `data/migrate`, sur `selling/market:doPaidMarketSale` : « There is no active transaction » au
 * commit de `MarketLib::doPaidMarketSale()`, la vente coupée en deux, une moitié validée par le DDL et
 * l'autre écrite hors transaction.
 *
 * Le test pose une structure en retard d'une migration, dans la transaction du test, puis appelle
 * `live()` : la version ne doit pas bouger et la transaction doit rester ouverte.
 *
 * Deux choses sur la structure posée. Elle n'a pas de base de structure, et c'est le filet du cas : si
 * la garde manquait, la migration rendrait la main sur son `hasDatabase()` sans exécuter le moindre
 * DDL, et le test échouerait sur la version sans rien casser. Et elle s'écrit par le modèle, quand tout
 * le reste du dépôt passe par le Lib : `StructureLib::create()` émet un `CREATE DATABASE`, donc un DDL,
 * qui validerait justement la transaction que ce fichier mesure.
 *
 * Lancement : dev/test package=data file=MigrateTransaction
 */
class MigrateTransactionTest extends \account\AccountingTest {

	public function testLiveWaitsForTheTransactionToEnd(): void {

		$pdo = \structure\Structure::model()->pdo();

		$this->assertTrue($pdo->inTransaction(), 'décor : le test tourne dans une transaction ouverte sur la connexion des structures');

		$version = (MigrateLib::VERSION - 1) * 10;

		$eStructure = $this->createStructure($version);

		$this->assertTrue($this->hasNoDatabase($eStructure), 'décor : la structure posée n\'a pas de base de structure, la migration ne pouvant alors exécuter aucun DDL');

		MigrateLib::live($eStructure);

		$versionAfter = (int)\structure\Structure::model()
			->select('version')
			->whereId($eStructure)
			->get()['version'];

		$this->assertEquals($version, $versionAfter, 'la version ne bouge pas : la migration attend la fin de la transaction');
		$this->assertTrue($pdo->inTransaction(), 'la transaction de l\'appelant est toujours ouverte');

	}

	/** Une structure en retard de `$version`, sans rien d'autre que ce que la table exige. */
	private function createStructure(int $version): \structure\Structure {

		$eStructure = new \structure\Structure([
			'name' => 'Structure du test de migration '.uniqid(),
			'legalEmail' => 'migrate-transaction-ai@example.org',
			'version' => $version,
		]);

		\structure\Structure::model()->insert($eStructure);

		return $eStructure;

	}

	private function hasNoDatabase(\structure\Structure $eStructure): bool {

		$pdo = \structure\Structure::model()->pdo();
		$base = \structure\StructureSetting::getDatabaseName($eStructure);

		return $pdo->select('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '.$pdo->quote($base))->fetch() === FALSE;

	}

}
?>
