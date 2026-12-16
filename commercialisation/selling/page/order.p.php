<?php
new Page(function($data) {
		\user\ConnectionLib::checkLogged();
	})
	->get('/commandes/particuliers', function($data) {

		$data->ccCustomer = \selling\CustomerLib::getPrivateByUser($data->eUserOnline);
		$data->cSale = \selling\SaleLib::getByCustomers($data->ccCustomer);
		$data->sellerTypes = array_unique($data->cSale->getColumnCollection('structure')->getColumn('type'));

		throw new ViewAction($data);

	})
	->get('/factures/particuliers', function($data) {

		$data->ccCustomer = \selling\CustomerLib::getPrivateByUser($data->eUserOnline);
		$data->cInvoice = \selling\InvoiceLib::getByCustomers($data->ccCustomer, withDraft: FALSE);
		$data->sellerTypes = array_unique($data->cInvoice->getColumnCollection('structure')->getColumn('type'));

		throw new ViewAction($data);

	})
	->get('/commandes/professionnels/{structure}', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'))->validate();
		$data->eCustomer = \selling\CustomerLib::getByUserAndStructure($data->eUserOnline, $data->eStructure)->validate('isPro');

		$data->cSale = \selling\SaleLib::getSalesByCustomer($data->eCustomer);
		\amap\MembershipLib::fillBySales($data->cSale);
		\pass\PassLib::fillStatusBySales($data->cSale);
		\payment\DateEnrollmentSaleLib::fillBySales($data->cSale);
		$data->cInvoice = \selling\InvoiceLib::getByCustomer($data->eCustomer, withDraft: FALSE);

		throw new ViewAction($data);

	});

new \selling\SalePage(fn($data) => \structure\StructureLib::connectByIds(\selling\Sale::model(), [INPUT('id')]))
	->read('/commande/{id}', function($data) {

		$data->eStructure = $data->e['structure'];

		$data->cItem = \selling\ItemLib::getBySale($data->e, withIngredients: TRUE, public: TRUE);
		\amap\DistributionHolderLib::fillCompositionQuantitiesBySale($data->e, $data->cItem);
		$data->e['shopPoint'] = \shop\PointLib::getById($data->e['shopPoint']);

		$data->e['eDistribution'] = $data->e['shopDate']->empty() ? new \amap\Distribution() : \amap\DistributionLib::getByShopDate($data->e['shopDate']);
		$data->cSubscription = \amap\SubscriptionLib::getByItems($data->cItem);
		\amap\MembershipLib::fillBySales(new \Collection([$data->e]));
		\payment\DateEnrollmentSaleLib::fillBySales(new \Collection([$data->e]));

		// Le règlement dit l'état que la structure lit dans sa liste des ventes (`SaleLib::fillPaymentStatusShown()`)
		\selling\SaleLib::fillPaymentStatusShown(new \Collection([$data->e['id'] => $data->e]));

		// La souscription d'un abonnement réglé par la cagnotte nomme ce moyen avant le premier débit, comme chez la structure
		\pass\PaymentLib::fillPaymentMode(new \Collection([$data->e]));
		\selling\SaleLib::fillPaymentMethodAwaited(new \Collection([$data->e['id'] => $data->e]));

		// La souscription d'un abonnement montre au client son état et ses livraisons, comptées comme sur la carte de son
		// espace client, sans les annulées
		$data->ePass = new \pass\Pass();
		$data->calendar = [];

		if(
			$data->e->isPassSubscription() and
			\pass\PassSetting::isActive($data->eStructure)
		) {

			// La structure et le client de l'abonnement sont ceux de la vente, que la page a déjà lus, le type de l'offre
			// compte ses livraisons, son mode de règlement ouvre la carte et son nom fait l'objet de l'e-mail à la structure :
			// les relire enverrait trois fois les mêmes requêtes
			$properties = \pass\Pass::getSelection();
			$properties['offer'] = ['type', 'paymentMode', 'name'];
			unset($properties['structure'], $properties['customer']);

			$data->ePass = \pass\PassLib::getById($data->e['pass']['id'], $properties);
			$data->ePass['structure'] = $data->eStructure;
			$data->ePass['customer'] = $data->e['customer'];

			\pass\PassLib::fillDeliveries($data->ePass, \pass\PaymentLib::getCreditNotes($data->ePass['sale']), rankCanceled: FALSE);
			\pass\PassLib::fillNext(new \Collection([$data->ePass['id'] => $data->ePass]));
			\pass\PassLib::fillCard($data->ePass);
			\pass\PassLib::fillContact($data->ePass, $data->e);

			if(
				$data->ePass['offer']->isWallet() and
				$data->ePass['status'] === \pass\Pass::ACTIVE
			) {
				\pass\PaymentLib::fillWalletCustomer($data->ePass, $data->e);
			}

			$data->calendar = \main\DesignUi::getCalendarMonths($data->ePass['calendar'], NULL);

		}

		// La livraison et l'avoir d'un abonnement mènent à sa souscription, lue par ce qu'ils portent et non par le client
		$data->ePassDelivery = new \pass\Delivery();
		$data->ePassCredited = new \pass\Pass();

		if(\pass\PassSetting::isActive($data->eStructure)) {

			if($data->e->isPass()) {
				$data->ePassDelivery = \pass\DeliveryLib::getForCustomerSale($data->e);
			} else if($data->e->isCreditNote() and $data->e->hasPass()) {
				$data->ePassCredited = \pass\PassLib::getForCustomerCreditNote($data->e);
			}

		}

		throw new ViewAction($data);

	}, validate: ['canAccess', 'acceptAccess']);

/**
 * Le PDF d'une facture remise au client, sur www. Le producteur garde `/facture/{id}/telecharger`, qui sert aussi
 * ses brouillons : les deux audiences ne partagent pas de route, faute de pouvoir dire « le producteur, ou le
 * client sur une facture remise » par une conjonction de validations.
 */
new \selling\InvoicePage(function($data) {
		\user\ConnectionLib::checkLogged();
	})
	->read('/factures/{id}/telecharger', function($data) {

		if($data->e['content']->empty()) {
			throw new NotExistsAction();
		}

		$content = \selling\PdfLib::getContentByInvoice($data->e);
		$filename = new \selling\PdfUi()->getFilename(\selling\Pdf::INVOICE, $data->e['structure'], $data->e);

		throw new PdfAction($content, $filename);

	}, validate: ['canCustomer', 'acceptCustomerRead']);
?>
