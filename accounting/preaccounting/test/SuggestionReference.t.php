<?php
namespace preaccounting;

/**
 * La référence d'un document se reconnaît dans le libellé d'un mouvement (`SuggestionLib::matchesReference()`),
 * y compris quand la banque l'a découpée en une année suivie de son numéro
 * (`SuggestionInvoiceLib::matchesYearAndNumber()`) : « FA-2026-421 » écrit « Vernier 2026 421 ».
 *
 * Lancement : dev/test package=preaccounting file=SuggestionReference
 */
class SuggestionReferenceTest extends \Test {

	public function testTheYearAndTheNumberFollowEachOther(): void {

		foreach([
			['FA-2026-421', 'Virement en votre faveur vir inst de m anatole vernier ou Vernier 2026 421', TRUE, 'l\'année et le numéro, sans mot de contexte'],
			['FA-2026-421', 'VIR VERNIER 2026-421', TRUE, 'séparés par une ponctuation'],
			['FA-2026-0421', 'VIR VERNIER 2026 421', TRUE, 'les zéros de tête de la référence ne comptent pas'],
			['FA-2026-421', 'VIR VERNIER 2026 0421', TRUE, 'ni ceux du libellé'],
			['FA-2026-5', 'VIR 2026 5', TRUE, 'un numéro court collé à son année'],
			['FA-2026-421', 'VIR VERNIER 421', FALSE, 'le numéro court seul'],
			['FA-2026-421', 'VIR VERNIER 421 2026', FALSE, 'dans l\'autre ordre'],
			['FA-2026-421', 'VIR VERNIER 2026 4210', FALSE, 'un autre numéro, que le sien commence'],
			['FA-2026-421', 'VIR VERNIER 12026 421', FALSE, 'une année prolongée par un chiffre'],
			['FA-2026-421', 'VIR VERNIER 2026 ABC 421', FALSE, 'un mot entre l\'année et le numéro'],
			['FA-2026-5', 'CB 03/04/2026 5 KG', FALSE, 'une année qui termine une date'],
			['FA-2026-5', 'PRLV ECHEANCE 2026-05-12', FALSE, 'une année suivie de son mois'],
			['FA-421', 'VIR VERNIER 2026 421', FALSE, 'une référence sans année'],
			['FA-12-421', 'VIR LOT 12 421', FALSE, 'deux nombres dont aucun n\'est une année'],
		] as [$reference, $label, $expected, $message]) {

			$this->assertEquals($expected, SuggestionLib::matchesReference($reference, $label), $message);

		}

	}

	public function testTheWholeReferenceStillCounts(): void {

		$this->assertTrue(SuggestionLib::matchesReference('FA-2026-421', 'VIR FA-2026-421'), 'écrite en entier');
		$this->assertTrue(SuggestionLib::matchesReference('4162432', 'VIR FAC 4162432'), 'un numéro long, sans année');
		$this->assertFalse(SuggestionLib::matchesReference('', 'VIR 2026 421'), 'sans référence, rien à lire');

	}

}
?>
