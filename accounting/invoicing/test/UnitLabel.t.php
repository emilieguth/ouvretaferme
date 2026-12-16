<?php
namespace invoicing;

/**
 * Toute unité qu'une facture reçue peut porter doit être traduite par product\UnitUi.
 *
 * LineUi::getFqnFromCode() traduit le code UN/ECE d'une ligne (BT-130) en unité du produit, et
 * product\UnitUi rend cette unité. Les deux vivent dans des packages différents et personne ne les
 * confrontait : une unité ajoutée au premier sans l'être au second tombait dans le `default` de
 * UnitUi, qui rendait le nom interne en anglais (« liter », « tray ») et, dans getValue(),
 * perdait la quantité au passage. Mesuré le 08/09/2026 sur le parc de développement : 45 lignes de
 * facture affichaient une unité anglaise sans son nombre.
 *
 * Le contrôle porte sur l'appartenance au `match`, et non sur ce qu'il rend : « kg » se traduit
 * par lui-même, et comparer la sortie au nom interne l'accuserait à tort.
 *
 * Aucune des deux listes n'est déclarée ici : elles sont relues dans le corps des méthodes, donc une
 * unité ajoutée de part et d'autre entre d'elle-même dans le contrôle.
 *
 * Lancement : dev/test package=invoicing file=UnitLabel
 */
class UnitLabelTest extends \Test {

	public function testEveryUnitOfAReceivedLineIsRendered(): void {

		$missing = array_diff(
			self::getUnits(\invoicing\LineUi::class, 'getFqnFromCode', right: TRUE),
			self::getUnits(\product\UnitUi::class, 'getValue', right: FALSE)
		);

		$this->assertEquals([], $missing, 'unités sans rendu dans UnitUi::getValue() : '.implode(', ', $missing));

	}

	public function testEveryUnitOfAReceivedLineHasASingular(): void {

		$missing = array_diff(
			self::getUnits(\invoicing\LineUi::class, 'getFqnFromCode', right: TRUE),
			self::getUnits(\product\UnitUi::class, 'getSingular', right: FALSE)
		);

		$this->assertEquals([], $missing, 'unités sans singulier dans UnitUi::getSingular() : '.implode(', ', $missing));

	}

	/**
	 * Contrôle du contrôle : la lecture se fait au motif dans le corps des méthodes, et une écriture
	 * reformulée pourrait n'en rendre plus rien. Les deux tests précédents passeraient alors au vert
	 * en ne comparant que des listes vides.
	 */
	public function testBothListsAreActuallyRead(): void {

		$codes = self::getUnits(\invoicing\LineUi::class, 'getFqnFromCode', right: TRUE);
		$labels = self::getUnits(\product\UnitUi::class, 'getValue', right: FALSE);

		$this->assertTrue(count($codes) >= 10, 'getFqnFromCode() ne rend que '.count($codes).' unités');
		$this->assertTrue(count($labels) >= 10, 'getValue() ne rend que '.count($labels).' unités');
		$this->assertTrue(in_array('liter', $codes), 'le litre, cas qui a révélé le défaut, doit être lu côté réception');
		$this->assertTrue(in_array('liter', $labels), 'le litre doit être lu côté rendu');

	}

	/**
	 * Les unités nommées dans le `match` d'une méthode : à droite des flèches pour la traduction d'un
	 * code UN/ECE, à gauche pour le rendu qui les reçoit. Un `match` ne s'énumère pas autrement, ni
	 * par la réflexion ni par l'appel, et redéclarer les listes ici reviendrait à recopier ce que ce
	 * test existe pour ne pas recopier.
	 */
	private static function getUnits(string $class, string $method, bool $right): array {

		$reflection = new \ReflectionMethod($class, $method);

		$body = implode('', array_slice(
			file($reflection->getFileName()),
			$reflection->getStartLine(),
			$reflection->getEndLine() - $reflection->getStartLine()
		));

		$pattern = $right ? "/=>\s*'([a-z][a-z0-9-]*)'/" : "/'([a-z][a-z0-9-]*)'\s*=>/";

		preg_match_all($pattern, $body, $matches);

		return array_values(array_unique($matches[1]));

	}

}
?>
