<?php
namespace selling;

/**
 * Une vente annulée se supprime, sauf à la caisse.
 *
 * L'annulation laissait la roue grisée : une vente annulée sans règlement restait dans la liste
 * sans que rien ne permette de l'effacer. Elle se supprime désormais aux conditions d'une vente en
 * cours, que `Sale::acceptDelete()` garde inchangées. Ce qui s'y prouve :
 *
 * 1. une vente annulée, ordinaire ou d'achat, se supprime ;
 * 2. annulée, elle reste non supprimable quand elle est sécurisée, facturée, payée, ou qu'un
 *    remboursement Stripe est parti ;
 * 3. un marché annulé et une vente de caisse annulée ne se suppriment pas : le marché porte les ventes
 *    annulées avec lui, que sa suppression rendrait autonomes, et la vente de caisse reste dans le compte
 *    de sa journée.
 *
 * La règle tient à l'élément seul : les ventes se bâtissent en mémoire, sans écriture.
 *
 * Lancement : dev/test package=selling file=SaleDeleteCanceled
 */
class SaleDeleteCanceledTest extends \Test {

	public function testACanceledSaleIsDeletable(): void {

		$this->assertTrue($this->sale(Sale::CANCELED)->acceptDelete(), 'une vente annulée sans règlement ne se supprime pas');
		$this->assertTrue($this->sale(Sale::CANCELED, ['profile' => Sale::PURCHASE])->acceptDelete(), 'un achat annulé ne se supprime pas');
		$this->assertTrue($this->sale(Sale::CANCELED, ['paymentStatus' => Sale::FAILED])->acceptDelete(), 'une vente annulée au paiement échoué ne se supprime pas');

	}

	public function testACanceledSaleKeepsTheOtherConditions(): void {

		$this->assertFalse($this->sale(Sale::CANCELED, ['secured' => TRUE])->acceptDelete(), 'une vente annulée sécurisée se supprime');
		$this->assertFalse($this->sale(Sale::CANCELED, ['invoice' => new Invoice(['id' => 1])])->acceptDelete(), 'une vente annulée facturée se supprime');
		$this->assertFalse($this->sale(Sale::CANCELED, ['paymentStatus' => Sale::PAID])->acceptDelete(), 'une vente annulée payée se supprime');

		$ePaymentRefund = new \payment\Payment([
			'onlineCheckoutId' => \payment\Payment::REFUND_KEY_PREFIX.'test'
		]);

		$this->assertFalse($this->sale(Sale::CANCELED, ['cPayment' => new \Collection([$ePaymentRefund])])->acceptDelete(), 'une vente annulée remboursée par Stripe se supprime');

	}

	public function testACanceledMarketIsNotDeletable(): void {

		$this->assertFalse($this->sale(Sale::CANCELED, ['profile' => Sale::MARKET])->acceptDelete(), 'un marché annulé se supprime');
		$this->assertFalse($this->sale(Sale::CANCELED, ['profile' => Sale::SALE_MARKET])->acceptDelete(), 'une vente de caisse annulée se supprime');

		// Témoin : la vente de caisse vide et sans appareil se supprime tant qu'elle est en cours
		$this->assertTrue($this->sale(Sale::DRAFT, ['profile' => Sale::SALE_MARKET])->acceptDelete(), 'témoin : une vente de caisse vide en cours ne se supprime pas');

	}

	/**
	 * Une vente ordinaire supprimable dans tout ce que `acceptDelete()` lit d'autre que son état : ni
	 * sécurisée, ni facturée, ni payée, sans article, appareil ni remboursement Stripe.
	 */
	private function sale(string $preparationStatus, array $values = []): Sale {

		return new Sale($values + [
			'profile' => Sale::SALE,
			'preparationStatus' => $preparationStatus,
			'paymentStatus' => Sale::NOT_PAID,
			'secured' => FALSE,
			'invoice' => new Invoice(),
			'pass' => new \pass\Pass(),
			'shopDate' => new \shop\Date(),
			'items' => 0,
			'marketDevice' => new MarketDevice(),
			'cPayment' => new \Collection()
		]);

	}

}
?>
