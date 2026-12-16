<?php
namespace proof;

/**
 * Le nom d'un justificatif dans le ZIP de l'exercice (ExportLib::getPath()) : le nom donné par la
 * structure l'emporte comme à l'écran (R-40), avec l'extension du fichier, que le nom donné peut déjà
 * porter. Sans nom donné, c'est le nom du fichier.
 *
 * Aucune base : le chemin se calcule sur l'élément, sans requête.
 *
 * Lancement : dev/test package=proof file=ExportPath
 */
class ExportPathTest extends \Test {

	public function testTheFileNameIsKeptWithoutAGivenName(): void {

		$this->assertEquals('2026-10/2026-10-03 scan_0042.pdf', $this->getPath(NULL, 'scan_0042.pdf'));

	}

	public function testTheGivenNameTakesTheFileExtension(): void {

		$this->assertEquals('2026-10/2026-10-03 Facture de la coopérative.pdf', $this->getPath('Facture de la coopérative', 'scan_0042.pdf'));

	}

	public function testAGivenNameWithTheExtensionIsNotDoubled(): void {

		$this->assertEquals('2026-10/2026-10-03 Facture de la coopérative.PDF', $this->getPath('Facture de la coopérative.PDF', 'scan_0042.pdf'));

	}

	public function testAGivenNameWithAnotherExtensionKeepsTheFileOne(): void {

		$this->assertEquals('2026-10/2026-10-03 Relevé v1.2.pdf', $this->getPath('Relevé v1.2', 'scan_0042.pdf'));

	}

	private function getPath(?string $name, string $fileName): string {

		$paths = [];

		$eProof = new Proof([
			'name' => $name,
			'fileName' => $fileName,
			'type' => Proof::PDF,
			'files' => 1,
			'folder' => NULL,
			'customFolder' => new Folder(),
			'date' => '2026-10-03',
			'createdAt' => '2026-10-05 09:00:00',
		]);

		return ExportLib::getPath($eProof, [], $paths);

	}

}
?>
