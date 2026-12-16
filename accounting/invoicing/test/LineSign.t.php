<?php
namespace invoicing;

/**
 * Le signe d'une ligne de facture électronique (UblBuilderLib::normalizeLineSign()).
 *
 * EN16931 traite les trois champs différemment : BR-27 refuse un prix unitaire (BT-146) négatif,
 * alors que la quantité (BT-129) et le montant de ligne (BT-131) peuvent l'être. Une ligne saisie
 * à prix négatif doit donc porter son signe sur la quantité.
 *
 * Ce n'est pas un cas de bord : 6 085 items du parc de développement portent un unitPrice
 * négatif, sur 4 208 ventes. La facture #31038 a été refusée par le PPF le 03/09/2026 sur deux
 * lignes à -0,50 et -0,10, avec un BR-27 en échec fatal et un BR-FR-DEC-03 en avertissement.
 *
 * La décision est vérifiée seule, sans facture ni base : c'est ce qui la rend éprouvable, comme
 * pour getDebitOptionCode() (cf. DebitOption).
 *
 * Lancement : dev/test package=invoicing file=LineSign
 */
class LineSignTest extends \Test {

	/** Une ligne ordinaire n'est pas touchée. */
	public function testPositivePriceIsUnchanged(): void {

		$this->assertEquals([2.50, 3.0], UblBuilderLib::normalizeLineSign(2.50, 3.0), 'prix positif : rien à redresser');
		$this->assertEquals([0.0, 1.0], UblBuilderLib::normalizeLineSign(0.0, 1.0), 'prix nul : rien à redresser non plus, BR-27 accepte zéro');

		// Facture #34497 (le 04/10/2026) : un article gratuit repris à -15 donnait un BT-146 « -0 »
		[$unitPrice, $quantity] = UblBuilderLib::normalizeLineSign(round(0.0 / -15.0, 2), -15.0);
		$this->assertEquals('0', (string)$unitPrice, 'prix nul sur une quantité négative : le zéro s\'écrit sans signe');
		$this->assertEquals(-15.0, $quantity, 'prix nul sur une quantité négative : la quantité garde son signe');

	}

	/** Le cas refusé en production : le signe passe du prix à la quantité. */
	public function testNegativePriceMovesSignToQuantity(): void {

		$this->assertEquals([0.50, -1.0], UblBuilderLib::normalizeLineSign(-0.50, 1.0), 'la ligne à -0,50 de la facture #31038');
		$this->assertEquals([0.10, -3.0], UblBuilderLib::normalizeLineSign(-0.10, 3.0), 'trois unités à -0,10');

	}

	/**
	 * Le montant de ligne (BT-131) ne bouge pas.
	 *
	 * C'est ce qui rend le redressement légitime : il change la façon d'écrire la ligne, pas ce
	 * qu'elle vaut. Sans cette assertion, une inversion du seul prix passerait le validateur en
	 * falsifiant la facture.
	 */
	public function testLineAmountIsPreserved(): void {

		foreach ([[-0.50, 1.0], [-0.10, 3.0], [-2.50, 1.0], [2.50, 3.0], [-0.10, -3.0]] as [$unitPrice, $quantity]) {

			[$normalizedPrice, $normalizedQuantity] = UblBuilderLib::normalizeLineSign($unitPrice, $quantity);

			$this->assertEquals(
				round($unitPrice * $quantity, 4),
				round($normalizedPrice * $normalizedQuantity, 4),
				'le produit prix x quantité est conservé pour '.$unitPrice.' x '.$quantity
			);

		}

	}

	/** Prix et quantité négatifs : la ligne vaut un montant positif, elle le reste. */
	public function testBothNegativeBecomeBothPositive(): void {

		$this->assertEquals([0.10, 3.0], UblBuilderLib::normalizeLineSign(-0.10, -3.0), 'deux signes qui s\'annulent');

	}

}
?>
