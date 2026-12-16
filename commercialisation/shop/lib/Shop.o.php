<?php
namespace shop;

class ShopObserverLib {

	public static function saleConfirmed(\selling\Sale $eSale, \Collection $cItem, bool $group): void {

		NotificationLib::saleConfirmed($eSale, $group);

		$eSale->expects([
			'shop' => ['shared', 'email', 'emailNewSale'],
		]);

		\selling\CustomerLib::deleteAnonymousSession();

		if(
			$eSale['shop']->isPersonal() or
			($eSale['shop']->isShared() and $group)
		) {

			self::newSend($eSale)
				->setTo($eSale['customer']['email'])
				->setContent(...MailUi::getSaleConfirmed($eSale, $cItem, $group, self::getTemplate($eSale)))
				->send();

		}

		if(
			$eSale['shop']['emailNewSale'] and
			$group === FALSE
		) {

			new \mail\SendLib()
				->setTo(SaleLib::getStructureEmail($eSale))
				->setReplyTo($eSale['customer']['email'])
				->setContent(...MailUi::getNewStructureSale('confirmed', $eSale, $cItem))
				->send();

		}

	}

	public static function saleUpdated(\selling\Sale $eSale, \Collection $cItem, bool $group): void {

		NotificationLib::saleUpdated($eSale, $group);

		$eSale->expects([
			'shop' => ['email', 'shared'],
		]);

		if(
			$eSale['shop']->isPersonal() or
			($eSale['shop']->isShared() and $group)
		) {

			self::newSend($eSale)
				->setTo($eSale['customer']['email'])
				->setContent(...MailUi::getSaleUpdated($eSale, $cItem, $group, self::getTemplate($eSale)))
				->send();

		}

		if(
			$eSale['shop']['emailNewSale'] and
			$group === FALSE
		) {

			new \mail\SendLib()
				->setTo(SaleLib::getStructureEmail($eSale))
				->setReplyTo($eSale['customer']['email'])
				->setContent(...MailUi::getNewStructureSale('updated', $eSale, $cItem))
				->send();

		}

	}

	public static function salePaid(?string $paymentType, \selling\Sale $eSale, \Collection $cItem): void {

		NotificationLib::salePaid($paymentType, $eSale);

		if($paymentType !== 'shop' or $paymentType === NULL) { // TODO clean (supprimer $source === NULL le 31 mars 2026)
			return;
		}

		$eSale->expects([
			'shop' => [
				'email',
				'structure' => ['name']
			],
			'structure' => ['name'],
			'customer' => ['user'],
			'shopPoint'
		]);

		$eSale['shopPoint'] = PointLib::getById($eSale['shopPoint']);

		self::newSend($eSale)
			->setTo($eSale['customer']['email'])
			->setContent(...MailUi::getSaleConfirmed($eSale, $cItem, FALSE, self::getTemplate($eSale)))
			->send();

		if($eSale['shop']['emailNewSale']) {

			new \mail\SendLib()
				->setTo(SaleLib::getStructureEmail($eSale))
				->setReplyTo($eSale['customer']['email'])
				->setContent(...MailUi::getNewStructureSale('confirmed', $eSale, $cItem))
				->send();

		}

	}

	private static function getTemplate(\selling\Sale $eSale): ?string {

		return \mail\CustomizeLib::getTemplateByShop($eSale['shop'], $eSale['shopPoint']->notEmpty() ? match($eSale['shopPoint']['type']) {
			Point::PLACE => \mail\Customize::SHOP_CONFIRMED_PLACE,
			Point::HOME => \mail\Customize::SHOP_CONFIRMED_HOME,
		} : \mail\Customize::SHOP_CONFIRMED_NONE);

	}

	public static function saleFailed(?string $paymentType, \selling\Sale $eSale): void {

		if($paymentType !== 'shop' or $paymentType === NULL) { // TODO clean (supprimer $source === NULL le 31 mars 2026)
			return;
		}

		$eSale->expects([
			'shop' => [
				'email',
				'structure' => ['name']
			],
			'structure' => ['name'],
			'customer' => ['user']
		]);

		if($eSale->isPaymentOnline()) {

				self::newSend($eSale)
					->setTo($eSale['customer']['email'])
					->setContent(...MailUi::getCardSaleFailed($eSale))
					->send();

		}

	}

	public static function saleCanceled(\selling\Sale $eSale, bool $group): void {

		NotificationLib::saleCanceled($eSale, $group);

		$eSale->expects([
			'shop' => ['email'],
			'structure' => ['name'],
			'customer' => ['user']
		]);

		if(
			$eSale['shop']->isPersonal() or
			($eSale['shop']->isShared() and $group)
		) {

			if($eSale['customer']['email'] !== NULL) {

				self::newSend($eSale)
					->setTo($eSale['customer']['email'])
					->setContent(...MailUi::getSaleCanceled($eSale))
					->send();

			}

		}

		if(
			$eSale['shop']['emailNewSale'] and
			$group === FALSE
		) {

			new \mail\SendLib()
				->setTo(SaleLib::getStructureEmail($eSale))
				->setContent(...MailUi::getCancelStructureSale($eSale))
				->send();

		}

		// On remet en circuit les produits en stock
		if($group === FALSE) {

			$cItem = \selling\Item::model()
				->select(\selling\Item::getSelection())
				->whereSale($eSale)
				->whereIngredientOf(NULL)
				->getCollection();

			\catalog\OfferLib::addAvailable($cItem);

		}

	}

	/**
	 * Une commande collective que la carte n'a pas validée (`SharedPaymentLib::expire()`) : le client, et
	 * l'organisatrice à l'adresse de la structure de la boutique. Le client dont la part due d'une souscription
	 * d'AMAP reste à régler (`$cSaleKept`) apprend que ses achats en plus sont retirés.
	 */
	public static function sharedCardUnwound(\selling\Sale $eSale, \Collection $cEntry, \Collection $cSaleKept, \Collection $cItemRemoved): void {

		$eSale->expects([
			'shop' => ['shared', 'email', 'name', 'structure' => ['name', 'legalEmail']],
			'shopDate' => ['deliveryDate'],
			'customer' => ['user']
		]);

		if($eSale['customer']['email'] !== NULL) {

			self::newSend($eSale)
				->setTo($eSale['customer']['email'])
				->setContent(...($cSaleKept->empty() ? MailUi::getSharedCardUnwound($eSale, $cEntry) : MailUi::getSharedCardSubscriptionKept($eSale, $cEntry, $cSaleKept, $cItemRemoved)))
				->send();

		}

		if($eSale['shop']['structure']['legalEmail'] !== NULL) {

			new \mail\SendLib()
				->setTo($eSale['shop']['structure']['legalEmail'])
				->setContent(...MailUi::getSharedCardUnwoundOrganizer($eSale, $cEntry))
				->send();

		}

	}

	// Une commande collective que la carte a débitée après sa date de livraison : l'organisatrice l'apprend
	public static function sharedCardPaidLate(\selling\Sale $eSale): void {

		$eSale->expects([
			'shop' => ['name', 'structure' => ['legalEmail']],
			'shopDate' => ['deliveryDate']
		]);

		if($eSale['shop']['structure']['legalEmail'] !== NULL) {

			new \mail\SendLib()
				->setTo($eSale['shop']['structure']['legalEmail'])
				->setContent(...MailUi::getSharedCardPaidLate($eSale))
				->send();

		}

	}

	private static function newSend(\selling\Sale $eSale): \mail\SendLib {

		$eCustomer = $eSale['customer'];
		$eShop = $eSale['shop'];
		$eStructure = $eSale['shop']['structure'];

		return new \mail\SendLib()
			->setStructure($eStructure)
			->setCustomer($eCustomer)
			->setReplyTo(self::getReplyTo($eStructure, $eShop))
			->setFromName($eStructure['name']);

	}

	private static function getReplyTo(\structure\Structure $eStructure, Shop $eShop): ?string {

		$eShop->expects(['shared', 'email']);

		if($eShop['shared']) {
			return $eShop['email'];
		} else {
			return $eShop['email'] ?? $eStructure['legalEmail'];
		}

	}

}
?>
