<?php
namespace pass;

/**
 * La souscription d'un abonnement reste Livré en base, l'état que lisent sa facture, sa comptabilité et la clôture,
 * et dit Souscrit partout où l'état se lit (`selling\SaleUi::getPreparationStatusLabel()`) : fiche et liste des ventes,
 * commande vue par le client, ventes à facturer, export. Son avoir et une vente ordinaire disent toujours Livré.
 * Aucun geste ne la fait changer d'état, et elle n'a pas de bon de livraison (`selling\Sale::acceptDeliveryNote()`).
 *
 * Le libellé est un texte remis au client (sa commande, l'export) : il s'éprouve ici.
 *
 * Lancement : dev/test package=pass file=SubscriptionStatusLabel
 */
class SubscriptionStatusLabelTest extends PassFixtureTest {

	public function testSubscriptionInvoiced(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		if($this->assertDecorPresent($eSale['invoice']->notEmpty(), 'la souscription réglée a sa facture') === FALSE) {
			return;
		}

		$this->assertEquals(\selling\Sale::DELIVERED, $eSale['preparationStatus'], 'la souscription reste Livré en base');
		$this->assertSubscribed($eSale);

	}

	public function testSubscriptionNotInvoiced(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL]);
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		if($this->assertDecorPresent($eSale['invoice']->empty(), 'la souscription sans règlement n\'a pas de facture') === FALSE) {
			return;
		}

		$this->assertSubscribed($eSale);

	}

	public function testCreditNoteDelivered(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$this->doneDeliveries($ePass, 2);

		$cDeliveryDone = DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['status'] === Delivery::DONE);

		$this->assertTrue(PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Déménagement',
			'cancelEnd' => $cDeliveryDone->last()['id']
		])), 'résilié');

		$eSaleCredit = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereDuplicateOf($ePass['sale'])
			->get();

		if($this->assertDecorPresent($eSaleCredit->notEmpty() and $eSaleCredit['preparationStatus'] === \selling\Sale::DELIVERED, 'la résiliation écrit un avoir livré') === FALSE) {
			return;
		}

		$this->assertEquals($this->getDeliveredLabel(), \selling\SaleUi::getPreparationStatusLabel($eSaleCredit), 'l\'avoir de la souscription dit Livré');

	}

	public function testOrdinarySaleDelivered(): void {

		$eSale = new \selling\Sale([
			'profile' => \selling\Sale::SALE,
			'preparationStatus' => \selling\Sale::DELIVERED,
			'pass' => new Pass(),
			'duplicateOf' => new \selling\Sale(),
		]);

		$this->assertEquals($this->getDeliveredLabel(), \selling\SaleUi::getPreparationStatusLabel($eSale), 'une vente ordinaire dit Livré');

	}

	public function testSubscriptionCanceled(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL]);
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$eSale['preparationStatus'] = \selling\Sale::CANCELED;

		$this->assertEquals(\selling\SaleUi::p('preparationStatus')->values[\selling\Sale::CANCELED], \selling\SaleUi::getPreparationStatusLabel($eSale), 'une souscription annulée dit Annulé');

	}

	// Ce qu'une souscription montre et permet, réglée ou non
	private function assertSubscribed(\selling\Sale $eSale): void {

		$this->assertEquals('Souscrit', \selling\SaleUi::getPreparationStatusLabel($eSale), 'libellé');
		$this->assertTrue(str_contains(\selling\SaleUi::getStatusBadge($eSale), 'Souscrit'), 'titre de la fiche');
		$this->assertTrue(str_contains(\selling\SaleUi::getPreparationStatusForCustomer($eSale), 'Souscrit'), 'commande vue par le client');

		// Le badge de la fiche et de la liste ne s'ouvre sur aucun état
		$this->assertFalse($eSale->acceptStatusConfirmed(), 'pas de retour à Confirmé');
		$this->assertFalse($eSale->acceptStatusPrepared(), 'pas de passage à Préparé');
		$this->assertFalse($eSale->acceptStatusDelivered(), 'pas de passage à Livré');
		$this->assertFalse($eSale->acceptStatusDraft(), 'pas de retour au brouillon');
		$this->assertFalse($eSale->acceptStatusCanceled(), 'pas d\'annulation');
		$this->assertFalse($eSale->acceptDelete(), 'pas de suppression');

		// Les documents ouverts aux particuliers, sans quoi la souscription d'un particulier n'en aurait aucun
		\selling\ConfigurationLib::updateProperty($this->eStructure, 'documentTarget', \selling\Configuration::ALL);
		$this->assertTrue($eSale->acceptDocumentTarget(), 'témoin : les documents sont ouverts aux particuliers');

		$this->assertFalse($eSale->acceptDeliveryNote(), 'pas de bon de livraison');
		$this->assertFalse($eSale->acceptGenerateDeliveryNote(), 'ni de génération');

	}

	private function getDeliveredLabel(): string {
		return \selling\SaleUi::p('preparationStatus')->values[\selling\Sale::DELIVERED];
	}

	private function createCountOffer(): Offer {
		return $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]);
	}

	private function doneDeliveries(Pass $ePass, int $number): void {

		foreach($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] <= $number and $e['status'] === Delivery::PLANNED) as $eDelivery) {
			$this->assertTrue(DeliveryLib::done($eDelivery));
		}

	}

}
