<?php
namespace invoicing;

/**
 * Option pour le paiement de la TVA d'après les débits (BT-8) dans la facture émise.
 *
 * BT-8 n'est pas un champ « exigibilité » à remplir dans tous les cas : la XP Z12-012 le décrit,
 * dans ses neuf feuilles de mapping, comme le « champ permettant de spécifier l'option pour le
 * paiement de la taxe d'après les débits », et sa cardinalité 0..1 se lit « si renseignée ».
 *
 * Le champ suit donc la mention « Option pour le paiement de la TVA d'après les débits » que la
 * facture imprime sur le PDF (`mentionDebitsOption`, décidée à l'émission par
 * `selling\InvoiceLib::isDebitsOptionMentioned()`), et non l'exigibilité : une structure aux débits
 * qui n'a pas opté n'a rien à déclarer. Le renseigner à 35 la déclarait au
 * contraire sur les débits, puisque BR-FR-MAP-29 impose au PPF de convertir 35 en 3.
 *
 * Le code est vérifié seul, sans facture ni base : c'est une décision pure, et la sortir du
 * constructeur de UblBuilderLib est ce qui la rend éprouvable.
 *
 * Lancement : dev/test package=invoicing file=DebitOption
 */
class DebitOptionTest extends \Test {

	/** Le seul cas où la norme attend le champ, et la seule valeur que le PPF accepte en UBL. */
	public function testDeclaredOptionIsDeclared(): void {

		$this->assertEquals(3, UblBuilderLib::getDebitOptionCode(TRUE), 'option pour les débits : BT-8 vaut 3');

	}

	/** Sans option, rien à déclarer, que la structure soit aux encaissements ou aux débits. */
	public function testNoOptionDeclaresNothing(): void {

		$this->assertEquals(NULL, UblBuilderLib::getDebitOptionCode(FALSE), 'sans option : pas de BT-8');

	}

	/** 35 était la valeur émise à tort : elle ne doit plus jamais sortir de cette méthode. */
	public function testDeliveryCodeIsNeverEmitted(): void {

		foreach([TRUE, FALSE] as $mentionDebitsOption) {
			$this->assertTrue(UblBuilderLib::getDebitOptionCode($mentionDebitsOption) !== 35, 'aucune option ne rend 35');
		}

	}

}
?>
