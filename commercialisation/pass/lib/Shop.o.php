<?php
namespace pass;

// Une offre d'abonnement se vend sur la page d'une boutique, qui ne nomme pas ce package : elle demande ses offres et
// prévient de son paiement par des événements, le type posé dans les métadonnées de la page de carte disant à qui
// revient la vente (`PassLib::createCardPayment()`).
class ShopObserverLib {

	public static function salePaid(?string $paymentType, \selling\Sale $eSale): void {

		if($paymentType !== 'pass') {
			return;
		}

		$ePass = PassLib::subscribeFromSale($eSale);

		if($ePass->empty()) {
			return;
		}

		NotificationLib::subscribed($ePass);

		// La confirmation au client, que l'observateur de la boutique n'envoie qu'à une commande
		if($eSale['customer']['email'] !== NULL) {

			$eSale['shopPoint'] = \shop\PointLib::getById($eSale['shopPoint']);

			new \mail\SendLib()
				->setStructure($eSale['structure'])
				->setCustomer($eSale['customer'])
				->setFromName($eSale['structure']['name'])
				->setTo($eSale['customer']['email'])
				->setReplyTo(\shop\SaleLib::getStructureEmail($eSale))
				->setContent(...MailUi::getSubscribedMail($ePass, $eSale))
				->send();

		}

		// La vente reçue, et non celle que l'abonnement relit : elle porte la boutique et la structure dont l'adresse se
		// déduit (`\shop\SaleLib::getStructureEmail()`)
		if($eSale['shop']['emailNewSale']) {

			new \mail\SendLib()
				->setTo(\shop\SaleLib::getStructureEmail($eSale))
				->setReplyTo($eSale['customer']['email'])
				->setContent(...MailUi::getNewStructurePass($ePass, $eSale))
				->send();

		}

	}

	// Une carte refusée laisse la vente au panier, d'où le client retente un paiement
	public static function saleFailed(?string $paymentType, \selling\Sale $eSale): void {

	}

	public static function deleted(\shop\Shop $eShop): void {
		OfferLib::dissociateShop($eShop);
	}

	public static function getPublicOffers(\shop\Shop $eShop): array {
		return ['pass' => OfferLib::getPublicByShop($eShop)];
	}

}
?>
