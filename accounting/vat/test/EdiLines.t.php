<?php
namespace vat;

/**
 * Ligne du formulaire portée par chaque case transcrite en EDI-TVA, par laquelle un refus d'envoi la nomme (R-96). Les
 * autres constantes de l'envoi portent déjà la ligne de leurs cases : une ligne de transcription qui les contredirait
 * ferait nommer au refus une autre case que celle qui le cause.
 *
 * Test purement unitaire : aucune connexion à la base n'est ouverte.
 *
 * Lancement : dev/test package=vat file=EdiLines
 */
class EdiLinesTest extends \Test {

	const array CLASSES = [Ca3_2026Lib::class, Ca12a_2025Lib::class];

	// La colonne du crédit d'accise constaté n'a pas de repère sur le formulaire
	const array UNMARKED = ['electricite', 'gaz', 'charbon', 'others', 'electricite-majoration', 'gaz-majoration', 'charbon-majoration', 'total'];

	public function testEveryFieldHasItsLine(): void {

		foreach(self::CLASSES as $class) {

			$unmarked = [];

			foreach($class::EDI_CODES + $class::EDI_ANNEX_CODES as $field => $transcription) {

				$this->assertEquals(3, count($transcription), $class.' '.$field.' porte son code, son segment et sa ligne');

				if($transcription[2] === '') {
					$unmarked[] = $field;
				}

			}

			$this->assertEquals(self::UNMARKED, $unmarked, $class.' seul le crédit d\'accise constaté est sans repère');

			foreach($unmarked as $field) {
				$this->assertTrue(DeclarationUi::getPlaces([[$field, '']]) !== '', $class.' '.$field.' se nomme sans repère');
			}

		}

	}

	public function testLinesAgreeWithTheOtherConstants(): void {

		foreach(self::CLASSES as $class) {

			$lines = array_map(fn(array $transcription) => $transcription[2], $class::EDI_CODES + $class::EDI_ANNEX_CODES);

			$expected = [];

			foreach($class::COLLECTED_LINES as $field => [$line]) {
				$expected[] = [$field, $line, 'COLLECTED_LINES'];
			}

			// La base ou le nombre d'une paire est sur la ligne de sa taxe
			foreach($class::EDI_PAIRED as $field => [$fieldPaired, $line]) {
				$expected[] = [$field, $line, 'EDI_PAIRED'];
				$expected[] = [$fieldPaired, $line, 'EDI_PAIRED'];
			}

			foreach($class::EDI_RATIOS + $class::EDI_BASE_RATIOS as $field => [, , , $line]) {
				$expected[] = [$field, $line, 'EDI_RATIOS'];
			}

			foreach($class::EDI_REQUIRED as $field => [, $line]) {
				$expected[] = [$field, $line, 'EDI_REQUIRED'];
			}

			foreach($class::EDI_AT_MOST as [$field, , $line]) {
				$expected[] = [$field, $line, 'EDI_AT_MOST'];
			}

			foreach($expected as [$field, $line, $constant]) {
				$this->assertEquals($line, $lines[$field] ?? NULL, $class.' '.$field.' est sur la ligne que lui donne '.$constant);
			}

		}

	}

}
?>
