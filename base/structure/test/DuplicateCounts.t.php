<?php
namespace structure;

/**
 * Les comptes de l'écran de duplication (`DuplicateLib::getCounts()`) se lisent sur la structure
 * source, qui n'est pas celle de la page : sa base s'ouvre le temps de la compter, et la structure
 * de la page reste connectée après.
 *
 * Décor : F1 compte, F2 est la structure de la page.
 *
 * Lancement : dev/test package=structure file=DuplicateCounts
 */
class DuplicateCountsTest extends \Test {

	public function testProductionCountsReadTheSource(): void {

		$eStructureSource = StructureLib::getById(FixtureLib::F1);
		$eStructurePage = StructureLib::getById(FixtureLib::F2);

		StructureLib::keepConnection(function() use($eStructureSource, $eStructurePage) {

			StructureLib::connectDatabase($eStructurePage, migrate: FALSE);

			$counts = DuplicateLib::getCounts($eStructureSource, ['production']);

			// Les espèces et les variétés vivent dans la base de la source : les attendus s'y lisent
			[$plants, $varieties] = StructureLib::keepConnection(function() use($eStructureSource) {

				StructureLib::connectDatabase($eStructureSource, migrate: FALSE);

				return [
					\plant\Plant::model()->whereStructure($eStructureSource)->count(),
					\plant\Variety::model()->whereStructure($eStructureSource)->count()
				];

			});

			$this->assertEquals($plants, $counts['production']['plants'], 'les espèces de la source');
			$this->assertEquals($varieties, $counts['production']['varieties'], 'ses variétés');
			$this->assertEquals(\map\Zone::model()->whereStructure($eStructureSource)->count(), $counts['production']['zones'], 'ses zones');
			$this->assertTrue(Structure::isConnected($eStructurePage), 'la structure de la page reste connectée');

		});

	}

}
?>
