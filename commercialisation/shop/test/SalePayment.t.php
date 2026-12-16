<?php
namespace shop;

/**
 * Le choix du moyen de règlement sur la page publique (`public.p.php`, `doCreatePayment`) part des
 * règlements que la page a lus en s'ouvrant. Un double envoi du formulaire fait courir deux requêtes sur la
 * même vente, et la seconde lit une liste que la première a changée depuis : le 27/09/2026, la vente 409641
 * d'une structure en a gardé deux virements non payés, et sa facture ne s'est plus créée
 * (« Too many not paid payment methods », 17 fois le 28/09).
 *
 * `createPayment()` verrouille donc la vente et relit ses règlements avant d'y toucher. La course elle-même
 * demande deux processus, que les tests ne savent pas lancer ; ce fichier prouve la relecture, en posant sous
 * la liste périmée le règlement qu'aurait écrit l'autre requête.
 *
 * Lancement : dev/test package=shop file=SalePayment
 */
class SalePaymentTest extends ShopPageFixtureTest {

	public function testPaymentsAreReadAgainBeforeReplace(): void {

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, 3);
		$eSale = $this->createSale($eShop, $eDate, \selling\Sale::BASKET);

		$eSaleReference = $this->getSaleReference($eShop, $eDate, $eSale);

		$this->assertEquals(0, $eSaleReference['cPayment']->count(), 'la vente neuve porte déjà un règlement');

		// Ce qu'une requête concurrente a validé après que la page a lu les règlements
		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER);

		\payment\PaymentTransactionLib::replaceCollection($eSale, new \Collection([
			new \payment\Payment([
				'method' => $eMethod,
				'amountIncludingVat' => NULL,
				'status' => \payment\Payment::NOT_PAID
			])
		]));

		SaleLib::createPayment(\payment\MethodLib::TRANSFER, $eSaleReference);

		$cPayment = \payment\PaymentTransactionLib::getAll($eSale);

		$this->assertEquals(1, $cPayment->count(), 'la vente garde plus d\'un règlement après un changement de moyen');
		$this->assertEquals(\payment\Payment::NOT_PAID, $cPayment->first()['status'], 'le virement choisi n\'est pas en attente');

		// Le règlement de l'autre requête a été vu, donc annulé comme un changement de moyen, et l'historique le dit
		$this->assertEquals(1, \selling\History::model()
			->whereSale($eSale)
			->whereEvent(\selling\EventLib::getByFqn('sale-update-payment'))
			->count(), 'le règlement posé par l\'autre requête n\'a pas été relu');

	}

}
?>
