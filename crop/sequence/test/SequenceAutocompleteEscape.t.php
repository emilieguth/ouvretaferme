<?php
namespace sequence;

/**
 * Le nom d'un itinéraire technique et celui d'une espèce sont saisis par la structure : ils
 * n'atteignent la liste d'un champ d'itinéraire qu'échappés, puisque le navigateur l'insère telle
 * quelle (`itemHtml`, `framework/util/static/js/form.js`).
 *
 * Aucune écriture en base : les éléments sont construits en mémoire.
 *
 * Lancement : dev/test package=sequence file=SequenceAutocompleteEscape
 */
class SequenceAutocompleteEscapeTest extends \Test {

	const NAME = '<img src=x onerror=alert(1)>';

	public function testTheFieldValueEscapesTheName(): void {

		$d = new \PropertyDescriber('sequence');
		new SequenceUi()->query($d);

		$result = ($d->autocompleteResults)(new Sequence(['id' => 1, 'name' => self::NAME]));

		$this->assertEquals(encode(self::NAME), $result['itemHtml'], 'le HTML de la valeur porte le nom échappé');
		$this->assertEquals(self::NAME, $result['itemText'], 'le texte du champ garde le nom saisi');

	}

	public function testTheListEscapesTheSequenceAndThePlant(): void {

		$ePlant = new \plant\Plant(['id' => 1, 'name' => self::NAME, 'fqn' => 'carotte']);
		$eSequence = new Sequence(['id' => 1, 'name' => self::NAME, 'mode' => Sequence::OPEN_FIELD]);

		$eCrop = new Crop([
			'plant' => $ePlant,
			'sequence' => $eSequence,
			'startWeek' => NULL,
			'startAction' => NULL,
		]);
		$eCrop['cCrop'] = new \Collection([$eCrop]);

		$results = SequenceUi::getAutocomplete(new \Collection([new \Collection([$eCrop])]));

		$html = implode('', array_column($results, 'itemHtml'));

		$this->assertFalse(str_contains($html, self::NAME), 'aucun nom n\'atteint la liste tel quel');
		$this->assertEquals(3, substr_count($html, encode(self::NAME)), 'l\'espèce en titre, l\'itinéraire et l\'espèce de ses cultures y sont échappés');

	}

}
?>
