<?php
namespace product;

/**
 * Une quantité et son unité telles que `UnitUi::getValue()` les écrit, sur l'écran de la caisse, le
 * ticket, la facture et le bon de livraison. Le texte est ici un contrat : c'est celui du document
 * remis au client.
 *
 * Le nombre s'écrit à la virgule, avec au plus les quatre décimales d'une quantité vendue
 * (`selling\Item.number`), sans zéro qui ne dit rien. Le singulier ou le pluriel se choisit sur le
 * nombre, pas sur le texte écrit.
 *
 * Rien n'est lu ni écrit en base.
 *
 * Lancement : dev/test package=product file=UnitValue
 */
class UnitValueTest extends \Test {

	/** L'espace entre le nombre et son unité, insécable par défaut. */
	private const SPACE = "\u{a0}";

	public function testDecimalComma(): void {

		$this->assertEquals('0,24'.self::SPACE.'kg', UnitUi::getValue(0.24, 'kg'), 'la tuile de tomates au kilo, relevée en « 0.24 kg »');
		$this->assertEquals('0,24', UnitUi::getValue(0.24, NULL), 'un nombre sans unité');
		$this->assertEquals('0,24', UnitUi::getValue(0.24, new Unit()), 'un nombre d\'un produit sans unité');

	}

	public function testFourDecimalsWithoutUselessZeros(): void {

		$this->assertEquals('6,2385'.self::SPACE.'kg', UnitUi::getValue(6.2385, 'kg'), 'un colis pesé au gramme garde ses quatre décimales');
		$this->assertEquals('6,2385'.self::SPACE.'kg', UnitUi::getValue(6.238512, 'kg'), 'la cinquième décimale ne s\'écrit pas');
		$this->assertEquals('2,5'.self::SPACE.'kg', UnitUi::getValue(2.5, 'kg'), 'une quantité courte ne gagne pas de zéros');

	}

	public function testInteger(): void {

		$this->assertEquals('2'.self::SPACE.'kg', UnitUi::getValue(2.0, 'kg'), 'un entier s\'écrit sans décimale');
		$this->assertEquals('2'.self::SPACE.'kg', UnitUi::getValue(1.99999, 'kg'), 'une valeur arrondie à l\'entier s\'écrit sans décimale');

	}

	public function testNegative(): void {

		$this->assertEquals('-1,5'.self::SPACE.'kg', UnitUi::getValue(-1.5, 'kg'), 'une consigne rendue');
		$this->assertEquals('-2'.self::SPACE.'p.', UnitUi::getValue(-2.0, 'unit', short: TRUE), 'une consigne rendue à la pièce');

	}

	public function testThousands(): void {

		$this->assertEquals(\util\TextUi::number(1250.5, 1).self::SPACE.'kg', UnitUi::getValue(1250.5, 'kg'), 'les milliers se séparent comme dans tout nombre écrit par \util\TextUi::number()');

	}

	public function testPluralReadsTheNumber(): void {

		$this->assertEquals('1,5'.self::SPACE.'botte', UnitUi::getValue(1.5, 'bunch'), 'moins de deux, au singulier');
		$this->assertEquals('2,5'.self::SPACE.'bottes', UnitUi::getValue(2.5, 'bunch'), 'deux et plus, au pluriel');
		$this->assertEquals('1,5'.self::SPACE.'pièce', UnitUi::getValue(1.5, 'unit'), 'la pièce compare le nombre à deux');
		$this->assertEquals('2,5'.self::SPACE.'pièces', UnitUi::getValue(2.5, 'unit'), 'la pièce au pluriel');
		$this->assertEquals('10,5'.self::SPACE.'pièces', UnitUi::getValue(10.5, 'unit'), 'le texte « 10,5 » se classe avant « 2 » : seul le nombre dit le pluriel');

		$eUnit = new Unit(['singular' => 'caisse', 'plural' => 'caisses', 'short' => 'c.']);

		$this->assertEquals('0,5'.self::SPACE.'caisse', UnitUi::getValue(0.5, $eUnit), 'une unité de la structure, au singulier');
		$this->assertEquals('3,25'.self::SPACE.'caisses', UnitUi::getValue(3.25, $eUnit), 'une unité de la structure, au pluriel');

	}

	/**
	 * Une quantité inconnue, celle d'un article d'un marché avant ses ventes, s'écrit « ? » dans toutes les
	 * formes, longues comprises, et prend le pluriel.
	 */
	public function testUnknownQuantity(): void {

		$eUnit = new Unit(['singular' => 'pot', 'plural' => 'pots', 'short' => 'pot']);

		$this->assertEquals('?'.self::SPACE.'pots', UnitUi::getValue(NULL, $eUnit), 'une unité de la structure, en forme longue');
		$this->assertEquals('?'.self::SPACE.'pot', UnitUi::getValue(NULL, $eUnit, TRUE), 'une unité de la structure, en forme courte');
		$this->assertEquals('?'.self::SPACE.'bottes', UnitUi::getValue(NULL, 'bunch'), 'une unité commune, en forme longue');
		$this->assertEquals('?'.self::SPACE.'pièces', UnitUi::getValue(NULL, 'unit'), 'la pièce, en forme longue');
		$this->assertEquals('?', UnitUi::getValue(NULL, NULL), 'sans unité');

	}

	/** Le nom d'une unité de la structure est saisi par elle : il s'affiche échappé, jusque chez ses clients de boutique. */
	public function testStructureUnitIsEncoded(): void {

		$eUnit = new Unit(['singular' => '<b>pot</b>', 'plural' => '<b>pots</b>', 'short' => '<i>p</i>']);

		$this->assertEquals('2'.self::SPACE.'&lt;b&gt;pots&lt;/b&gt;', UnitUi::getValue(2, $eUnit), 'la quantité, en forme longue');
		$this->assertEquals('2'.self::SPACE.'&lt;i&gt;p&lt;/i&gt;', UnitUi::getValue(2, $eUnit, TRUE), 'la quantité, en forme courte');
		$this->assertEquals('&lt;b&gt;pot&lt;/b&gt;', UnitUi::getSingular($eUnit), 'le singulier');
		$this->assertEquals('&lt;i&gt;p&lt;/i&gt;', UnitUi::getSingular($eUnit, short: TRUE), 'l\'abréviation');

	}

	public function testCallbackReceivesTheWrittenNumber(): void {

		$this->assertEquals('<b>0,24</b> kg', UnitUi::getValue(0.24, 'kg', noWrap: FALSE, callback: fn($value, $unit) => '<b>'.$value.'</b> '.$unit));

	}

	/** La pièce se nomme `unit` en récolte et `one` dans le référentiel des unités de vente, et le pluriel sans nombre suit les mêmes clés. */
	public function testSingularAndPlural(): void {

		$this->assertEquals('pièce', UnitUi::getSingular('one'), 'la pièce du référentiel');
		$this->assertEquals('pièce', UnitUi::getSingular('unit'), 'la pièce d\'une récolte');
		$this->assertEquals('p.', UnitUi::getSingular('one', short: TRUE));

		$this->assertEquals('kg', UnitUi::getPlural('kg'));
		$this->assertEquals('pièces', UnitUi::getPlural('unit'));
		$this->assertEquals('pièces', UnitUi::getPlural('one'));
		$this->assertEquals('bottes', UnitUi::getPlural('bunch'));
		$this->assertEquals('bte', UnitUi::getPlural('bunch', short: TRUE), 'la forme courte ne s\'accorde pas');
		$this->assertEquals('&lt;b&gt;pots&lt;/b&gt;', UnitUi::getPlural(new Unit(['singular' => '<b>pot</b>', 'plural' => '<b>pots</b>', 'short' => 'p'])), 'le pluriel d\'une unité de la structure, échappé');
		$this->assertEquals('', UnitUi::getPlural(new Unit()));

	}

}
?>
