<?php
namespace external;

/**
 * Un contenu dont l'unité imprimée n'est ni un poids ni un volume connus (« 3 boisseaux ») laisse la
 * ligne sans unité ni conditionnement, sans avertissement de PHP. Relevé en production le 19/11/2026,
 * où la lecture d'un bon de commande prenait une clé nulle dans `\product\UnitLib::CONVERSIONS`.
 * La lecture est celle du décor.
 *
 * Lancement : dev/test package=external file=ReadUnitUnknown
 */
class ReadUnitUnknownTest extends ImportFixtureTest {

	const HEADER_ORDER = [
		'type' => 'commande',
		'nature' => 'vente',
		'date_livraison' => '2026-10-15',
		'total' => NULL,
		'tva' => NULL,
		'especes' => NULL,
		'hors_especes' => NULL,
	];

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

	}

	public function testUnknownContentUnitLeavesTheLineWithoutUnit(): void {

		$warnings = [];
		set_error_handler(function(int $errno, string $message) use(&$warnings) {
			$warnings[] = $message;
			return TRUE;
		});

		try {
			$eDocument = $this->readDocument(self::HEADER_ORDER, [
				$this->getArticleOrder('15474', 'Pommes', 'Panier de 3 boisseaux', ['quantite' => 3, 'unite' => 'boisseaux']),
				$this->getArticleOrder('15481', 'Echalotes', 'Sachet 250 g', ['quantite' => 250, 'unite' => 'g']),
			], pdf: TRUE);
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings, 'la lecture ne lève aucun avertissement');
		$this->assertEquals(Document::READ, $eDocument['status']);

		$cLine = LineLib::getByDocument($eDocument);

		$eLineUnknown = $cLine->find(fn(Line $eLine) => $eLine['label'] === 'Pommes', limit: 1);
		if($this->assertDecorPresent($eLineUnknown !== NULL, 'la ligne au contenu inconnu lue') === FALSE) {
			return;
		}

		$this->assertTrue($eLineUnknown['unit']->empty(), 'aucune unité');
		$this->assertEquals(NULL, $eLineUnknown['packaging'], 'aucun conditionnement');

		$eLineKnown = $cLine->find(fn(Line $eLine) => $eLine['label'] === 'Echalotes', limit: 1);

		if($this->assertDecorPresent($eLineKnown !== NULL, 'la ligne au contenu en grammes lue') === FALSE) {
			return;
		}

		$this->assertEquals('kg', $eLineKnown['unit']['fqn'], 'un contenu en grammes se range dans le kilo');
		$this->assertEquals(0.25, $eLineKnown['packaging']);

	}

	private function getArticleOrder(string $number, string $label, string $packaging, array $content): array {

		return [
			'numero' => $number,
			'libelle' => $label,
			'quantite' => 10,
			'unite' => NULL,
			'pieces' => NULL,
			'passages' => NULL,
			'montant' => NULL,
			'montant_ht' => NULL,
			'tva' => NULL,
			'taux' => NULL,
			'conditionnement' => $packaging,
			'contenu' => $content,
			'photo' => 1,
		];

	}

}
?>
