<?php
namespace invoicing;

/**
 * La facture électronique d'une finale d'abonnement que ses avoirs soldent ne change pas de règlements, comme sa facture
 * (`\selling\Invoice::acceptUpdatePaymentUnsettled()`, lu par `Invoicing::acceptUpdatePaymentUnsettled()`).
 *
 * Relevé le 09/12/2026 par la passe sécurité du chantier abonnement : la facture refusait le panneau des règlements de la
 * finale soldée, et sa facture électronique l'ouvrait encore (`/@/invoicing/invoicing:updatePayment`), son envoi
 * compris. Le règlement qu'on y note porte sur la vente de la facture (`\payment\PaymentTransactionLib::getSaleSettled()`)
 * : un virement attendu ne s'y serait jamais dit payé. La fiche de la facture électronique dit aussi l'état de la fiche
 * de la facture, Soldée sans panneau (`\selling\InvoiceLib::fillPaymentStatusShown()`). La finale qui doit encore garde
 * son panneau.
 *
 * La garde ne lit ni l'exercice ni le régime : elle lit la facture et ses avoirs, d'où un seul régime joué, celui de la
 * structure du décor de l'abonnement (`\pass\PassFixtureTest`), dans la transaction du cas. Aucune plateforme n'est appelée : la facture électronique est posée comme la plateforme l'écrit au
 * premier envoi, synchronisée, que la fiche ne redemande pas (`Invoicing::acceptSynchronize()`).
 *
 * Lancement : dev/test package=invoicing file=FinalSettledInvoicing
 */
class FinalSettledInvoicingTest extends \pass\PassFixtureTest {

	public function testSettledFinalRefusesPayments(): void {

		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER);

		foreach([
			'soldée' => [2, FALSE],
			'qui doit encore' => [3, TRUE],
		] as $case => [$done, $accepted]) {

			$eInvoicing = $this->send($this->createCanceledFinal($done));

			$this->assertTrue($eInvoicing->acceptUpdatePayment(), 'la finale '.$case.' : témoin, la garde ordinaire laisse passer');
			$this->assertEquals($accepted, $eInvoicing->acceptUpdatePaymentUnsettled(), 'la finale '.$case.' : règlements ouverts');

			$input = ['id' => $eInvoicing['id'], 'structure' => $this->eStructure['id']];

			$this->assertEquals($accepted === FALSE, $this->runPage('invoicing/invoicing', '/@/invoicing/invoicing:updatePayment', 'GET', $input) instanceof \NotExpectedAction, 'la finale '.$case.' : le panneau de règlement se refuse');

			// La fiche dit l'état de la facture, Soldée ou celui de ses règlements, et n'ouvre le panneau que sur la finale qui doit encore
			[$data, $body] = $this->renderView('invoicing/invoicing', '/@/facturation-electronique/facture/{id}', $input);

			$this->assertEquals($accepted ? NULL : \selling\Sale::SETTLED, $data->e['invoice']['paymentStatusShown'], 'la finale '.$case.' : l\'état que dit la fiche');
			$this->assertEquals($accepted, str_contains($body, '/invoicing/invoicing:updatePayment?id='.$eInvoicing['id']), 'la finale '.$case.' : la fiche ouvre le panneau de règlement');

			// La ligne de la souscription dans la liste des ventes dit l'état de sa facture électronique, de même
			$eSale = \selling\SaleLib::getById(first($data->e['invoice']['sales']));

			$dataList = $this->getViewData($this->runOpen(fn() => $this->runPage('selling/index', '/ferme/{id}/ventes', 'GET', ['id' => $this->eStructure['id'], 'ids' => (string)$eSale['id']])));

			$this->assertEquals([$eSale['id']], $dataList->cSale->getIds(), 'la finale '.$case.' : la liste porte la souscription');

			// La vue de la liste (`:sellingSales`) ne rend que cette liste autour de son gabarit
			$bodyList = $this->runOpen(fn() => new \selling\SaleUi()->getListSales($dataList->eStructure, $dataList->cSale, $dataList->search, cPaymentMethod: $dataList->cPaymentMethod));
			$this->assertEquals($accepted, str_contains($bodyList, '/invoicing/invoicing:updatePayment?id='.$eInvoicing['id']), 'la finale '.$case.' : la liste des ventes ouvre le panneau de règlement');

			if($accepted === FALSE) {

				// L'envoi du panneau, forgé : un virement attendu, sans montant, puis la ligne vide que le formulaire poste en dernier
				$action = $this->runPage('invoicing/invoicing', '/@/invoicing/invoicing:doUpdatePaymentCollection', 'POST', $input + [
					'payment' => ['', ''],
					'method' => [$eMethod['id'], ''],
					'status' => [\payment\Payment::NOT_PAID, ''],
					'amountIncludingVat' => ['', ''],
					'paidAt' => ['', ''],
				]);

				$this->assertTrue($action instanceof \NotExpectedAction, 'la finale soldée : l\'envoi du panneau se refuse ('.get_class($action).($action instanceof \FailAction ? ' '.json_encode($action->getFailWatch()->get()) : '').')');
				$this->assertEquals(0, \payment\Payment::model()->whereStructure($this->eStructure)->whereInvoicing($eInvoicing)->count(), 'la finale soldée ne reçoit aucun règlement sur sa facture électronique');

			}

		}

	}

	/**
	 * La facture électronique de la finale, comme la plateforme l'écrit à son premier envoi, liée à sa facture.
	 */
	private function send(\selling\Invoice $eInvoice): Invoicing {

		// Sans build() : la facture électronique naît de la réponse de la plateforme, que le décor remplace ici
		$eInvoicing = new Invoicing([
			'partnerId' => 990000000 + mt_rand(1000, 9999999),
			'partner' => 1,
			'direction' => Invoicing::OUT,
			'processingRule' => InvoicingSetting::PROCESSING_RULE_B2B,
			'profile' => Invoicing::FINAL,
			'number' => $eInvoice['number'],
			'type' => 380,
			'date' => $eInvoice['date'],
			'status' => Invoicing::SYNCHRONIZED,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => $eInvoice,
			'priceExcludingVat' => $eInvoice['priceExcludingVat'],
			'priceIncludingVat' => $eInvoice['priceIncludingVat'],
			'netPriceIncludingVat' => $eInvoice['priceIncludingVat'],
			'amountDueForPayment' => $eInvoice['priceIncludingVat'],
			'hasVat' => $eInvoice['hasVat'],
			'vat' => $eInvoice['vat'],
			'pdpStatus' => InvoicingSetting::STATUS_RECEIVED,
			'createdAt' => \Clock::datetime(),
		]);

		InvoicingLib::create($eInvoicing);

		// Sans build() : la plateforme pose le lien à l'envoi (`InvoicingLib::afterCreate()`), aucun formulaire
		\selling\Invoice::model()->update($eInvoice, ['invoicing' => $eInvoicing]);

		$eInvoicing = InvoicingLib::getById($eInvoicing['id']);
		$eInvoicing['invoice'] = \selling\InvoiceLib::getById($eInvoice['id']);

		return $eInvoicing;

	}

}
?>
