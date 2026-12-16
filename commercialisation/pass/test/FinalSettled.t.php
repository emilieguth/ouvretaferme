<?php
namespace pass;

/**
 * La facture finale d'un abonnement que ses avoirs de livraisons soldent (`PaymentLib::getFinalsSettled()`) se dit
 * « Soldée » (`\selling\Sale::SETTLED`), avec ce que le client a réglé et ce que les avoirs déduisent : sur sa fiche,
 * dans la liste des factures, sur la fiche de l'abonnement et sur la commande que lit la cliente. Elle n'ouvre plus le
 * panneau de règlement. L'état est affiché, jamais écrit : la finale garde en base celui de ses règlements. Une finale
 * réglée en argent, une finale qui doit encore une échéance et une facture hors abonnement gardent leur état. La
 * recherche des factures retient les avoirs déduits sous « Déduit » (`\selling\SaleLib::SEARCH_DEDUCTED`), et plus sous
 * « Remboursé ».
 *
 * Une finale que ses avoirs couvrent, soldée ou à trop-perçu, n'attend plus rien : les requêtes l'écartent de ce qui
 * reste à encaisser et des relances (`PaymentLib::applyFinalsNotCovered()`), la relance d'une seule facture la refuse,
 * à l'écran comme par l'API, et la recherche la retient sous « Soldée » (`\selling\SaleLib::SEARCH_SETTLED`), ni sous
 * « Non payé » ni sous « Payé partiellement ». La règle est écrite deux fois, en SQL et en PHP
 * (`PaymentLib::getFinalsCovered()`) : `testSqlMatchesPhp()` compare les deux sur chaque décor.
 *
 * La finale à trop-perçu se dit « Trop-perçu » dans la liste des factures comme dans celle des ventes, et la recherche
 * de chacune la retient sous Trop-perçu, plus sous Payé. La recherche des ventes ne retient la souscription couverte
 * sous aucune valeur qui attend un règlement ; elle propose « Soldée » à une structure qui tient des abonnements, et y
 * retient la souscription soldée. Une facture ou une vente hors abonnement payée en trop garde l'état et le chiffre
 * qu'elle a en base, et sa place dans la recherche.
 *
 * L'offre : 30 € pour six livraisons à la demande, 5 € par livraison, en trois échéances de 10 €.
 *
 * Le rendu des vraies vues n'est lu que pour ce que l'œil ne voit pas, l'adresse du panneau de règlement. Les marques
 * et leur place se jugent dans Chrome.
 *
 * Lancement : dev/test package=pass file=FinalSettled
 */
class FinalSettledTest extends PassFixtureTest {

	/**
	 * La première échéance réglée, deux livraisons faites, résilié : l'avoir des quatre autres ramène le dû aux 10 €
	 * réglés. La finale de 30 € est soldée de 10 € réglés et de 20 € déduits par l'avoir.
	 */
	public function testFinalSettledByCreditNote(): void {

		[$ePass, $eSale, $eInvoice, $eInvoiceCredit] = $this->createCanceled(done: 2);

		if($this->assertDecorPresent([10.0, 10.0] === [PaymentLib::getDue($ePass, $eSale), PaymentLib::getPaid($eSale)], 'les avoirs ramènent le dû au réglé') === FALSE) {
			return;
		}

		$expected = ['paid' => 10.0, 'deducted' => 20.0, 'creditNotes' => [$eInvoiceCredit['number']], 'settledAt' => $eInvoiceCredit['date']];

		$this->assertTrue($eInvoiceCredit['number'] !== NULL, 'témoin : l\'avoir généré porte un numéro');
		$this->assertEquals(['settled' => [$eSale['id'] => $expected], 'overpaid' => []], PaymentLib::getFinalsSettled(new \Collection([$eSale])), 'la finale est soldée de 10 € réglés et 20 € déduits par son avoir, le jour de sa facture');

		// La facture, dans la liste des factures et sur sa fiche. Le règlement de l'échéance est resté sur la vente : la
		// finale n'en porte aucun
		$paymentStatus = $eInvoice['paymentStatus'];

		$this->assertTrue(in_array($paymentStatus, [NULL, \selling\Invoice::NOT_PAID], TRUE), 'témoin : en base, la finale n\'est pas payée');

		$cInvoice = new \Collection([$eInvoice['id'] => $eInvoice]);
		\selling\InvoiceLib::fillPaymentStatusShown($cInvoice);

		$this->assertEquals([\selling\Sale::SETTLED, $expected], [$eInvoice['paymentStatusShown'], $eInvoice['settledShown']], 'la facture se dit soldée, avec son détail');
		$this->assertEquals($paymentStatus, \selling\InvoiceLib::getById($eInvoice['id'])['paymentStatus'], 'en base, la finale garde l\'état de ses règlements');

		[, $htmlInvoice] = $this->renderView('selling/invoice', '/facture/{id}', ['id' => (string)$eInvoice['id']]);

		$this->assertFalse(str_contains($htmlInvoice, 'invoice:updatePayment?id='.$eInvoice['id']), 'sa fiche n\'ouvre plus le panneau de règlement');

		// La fiche de l'abonnement
		[$dataPass, $htmlPass] = $this->renderView('pass/pass', '/abonnement/{id}', ['id' => (string)$ePass['id']]);

		$this->assertEquals($expected, $dataPass->e['settledShown'], 'la fiche de l\'abonnement lit le même détail');
		$this->assertFalse(str_contains($htmlPass, 'invoice:updatePayment?id='.$eInvoice['id']), 'sans lien vers le panneau de la finale');

		// La liste des ventes de la structure et la commande de la cliente
		$cSale = \selling\SaleLib::getByIds([$eSale['id']]);
		\selling\SaleLib::fillPaymentStatusShown($cSale);

		$this->assertEquals([\selling\Sale::SETTLED, $expected, $expected], [$cSale->first()['paymentStatusShown'], $cSale->first()['settledShown'], $cSale->first()['invoice']['settledShown']], 'la souscription se dit soldée, et sa facture porte le détail pour la liste des ventes');

		[$dataOrder] = $this->runAs($this->getUser(), fn() => $this->renderView('selling/order', '/commande/{id}', ['id' => (string)$eSale['id']]));

		$this->assertEquals([\selling\Sale::SETTLED, $expected], [$dataOrder->e['paymentStatusShown'], $dataOrder->e['settledShown']], 'la cliente lit ce que lit la structure');

	}

	/**
	 * Résilié après une seule livraison faite, le client doit 5 € et en a réglé 10 : 5 € attendent de lui être rendus.
	 * La finale à trop-perçu ne se dit pas soldée, ni sur la facture ni sur la commande de la cliente.
	 */
	public function testFinalOverpaidIsNotSettled(): void {

		[$ePass, $eSale, $eInvoice] = $this->createCanceled(done: 1);

		if($this->assertDecorPresent([5.0, 10.0] === [PaymentLib::getDue($ePass, $eSale), PaymentLib::getPaid($eSale)], 'le client a réglé 5 € de trop') === FALSE) {
			return;
		}

		$this->assertEquals(['settled' => [], 'overpaid' => [$eSale['id'] => 5.0]], PaymentLib::getFinalsSettled(new \Collection([$eSale])), 'la finale à trop-perçu n\'est pas soldée, elle garde 5 € à rendre');

		$cInvoice = new \Collection([$eInvoice['id'] => $eInvoice]);
		\selling\InvoiceLib::fillPaymentStatusShown($cInvoice);

		$cSale = \selling\SaleLib::getByIds([$eSale['id']]);
		\selling\SaleLib::fillPaymentStatusShown($cSale);

		$this->assertTrue($eInvoice['paymentStatusShown'] !== \selling\Sale::SETTLED and $cSale->first()['paymentStatusShown'] !== \selling\Sale::SETTLED, 'ni la facture ni la vente ne le disent');

	}

	/**
	 * Résilié après trois livraisons faites, le client doit 15 € et en a réglé 10 : la finale attend encore 5 €, garde
	 * son état et son panneau de règlement. Les 5 € notés, ses règlements et son avoir la soldent.
	 */
	public function testFinalOwingIsUnchanged(): void {

		[$ePass, $eSale, $eInvoice] = $this->createCanceled(done: 3);

		if($this->assertDecorPresent([15.0, 10.0] === [PaymentLib::getDue($ePass, $eSale), PaymentLib::getPaid($eSale)], 'l\'avoir laisse 5 € à régler') === FALSE) {
			return;
		}

		$this->assertEquals(['settled' => [], 'overpaid' => []], PaymentLib::getFinalsSettled(new \Collection([$eSale])), 'la finale qui attend 5 € n\'est pas soldée');

		$cInvoice = new \Collection([$eInvoice['id'] => $eInvoice]);
		\selling\InvoiceLib::fillPaymentStatusShown($cInvoice);

		$this->assertEquals([NULL, NULL], [$eInvoice['paymentStatusShown'], $eInvoice['settledShown']], 'elle dit l\'état de ses règlements');

		[, $htmlInvoice] = $this->renderView('selling/invoice', '/facture/{id}', ['id' => (string)$eInvoice['id']]);

		$this->assertTrue(str_contains($htmlInvoice, 'invoice:updatePayment?id='.$eInvoice['id']), 'et ouvre son panneau de règlement');

	}

	/**
	 * Souscrit et réglé en une fois, sans livraison annulée : la finale est payée en argent, aucun avoir n'y déduit
	 * rien, et elle se dit Payé.
	 */
	public function testFinalPaidInMoneyIsUnchanged(): void {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		if($this->assertDecorPresent($eSale['invoice']->notEmpty(), 'la souscription réglée en une fois est facturée') === FALSE) {
			return;
		}

		self::setGenerated(\selling\InvoiceLib::getById($eSale['invoice']['id'], \selling\Invoice::getSelection()));

		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

		$this->assertEquals(\selling\Invoice::PAID, $eInvoice['paymentStatus'], 'témoin : la finale est payée');
		$this->assertEquals(['settled' => [], 'overpaid' => []], PaymentLib::getFinalsSettled(new \Collection([$eSale])), 'aucun avoir ne la solde');

		$cInvoice = new \Collection([$eInvoice['id'] => $eInvoice]);
		\selling\InvoiceLib::fillPaymentStatusShown($cInvoice);

		$this->assertEquals([NULL, NULL], [$eInvoice['paymentStatusShown'], $eInvoice['settledShown']], 'elle dit Payé, son état');

		$cSale = \selling\SaleLib::getByIds([$eSale['id']]);
		\selling\SaleLib::fillPaymentStatusShown($cSale);

		$this->assertEquals(NULL, $cSale->first()['paymentStatusShown'], 'sa souscription aussi');

	}

	/**
	 * Une facture de vente hors abonnement, générée et non réglée, n'est jamais soldée : elle garde son état et son
	 * panneau de règlement.
	 */
	public function testOrdinaryInvoiceIsUnchanged(): void {

		$eSale = $this->createSale();
		$this->createItem($eSale, unitPrice: 12.0);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$eInvoice = \selling\InvoiceLib::getNew($this->eStructure, \selling\Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
			'dueDate' => \Clock::date(),
		]);

		\selling\InvoiceLib::create($eInvoice);

		self::setGenerated(\selling\InvoiceLib::getById($eInvoice['id'], \selling\Invoice::getSelection()));

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

		$cInvoice = new \Collection([$eInvoice['id'] => $eInvoice]);
		\selling\InvoiceLib::fillPaymentStatusShown($cInvoice);

		$this->assertEquals([NULL, NULL], [$eInvoice['paymentStatusShown'], $eInvoice['settledShown']], 'une facture hors abonnement dit son état');

		$cSale = \selling\SaleLib::getByIds([$eSale['id']]);
		\selling\SaleLib::fillPaymentStatusShown($cSale);

		$this->assertEquals(NULL, $cSale->first()['paymentStatusShown'], 'sa vente aussi');

		[, $htmlInvoice] = $this->renderView('selling/invoice', '/facture/{id}', ['id' => (string)$eInvoice['id']]);

		$this->assertTrue(str_contains($htmlInvoice, 'invoice:updatePayment?id='.$eInvoice['id']), 'et ouvre son panneau de règlement');

	}

	/**
	 * La recherche des factures par état : la facture de l'avoir déduit sort sous Déduit, ni sous Remboursé ni sous
	 * À rembourser.
	 */
	public function testSearchDeducted(): void {

		[, , $eInvoice, $eInvoiceCredit] = $this->createCanceled(done: 2);

		$this->assertEquals([$eInvoiceCredit['id']], $this->searchInvoiceIds($eInvoiceCredit, \selling\SaleLib::SEARCH_DEDUCTED), 'Déduit retient la facture de l\'avoir déduit');
		$this->assertEquals([], $this->searchInvoiceIds($eInvoiceCredit, \selling\SaleLib::SEARCH_REFUNDED), 'Remboursé l\'écarte');
		$this->assertEquals([], $this->searchInvoiceIds($eInvoiceCredit, \selling\SaleLib::SEARCH_TO_REFUND), 'À rembourser aussi');

		$this->assertEquals([], $this->searchInvoiceIds($eInvoice, \selling\SaleLib::SEARCH_DEDUCTED), 'Déduit ne retient pas la finale');

	}

	/**
	 * La règle de la finale couverte, écrite en SQL (`PaymentLib::applyFinalsNotCovered()`, `applyFinalsSettled()`) et en
	 * PHP (`PaymentLib::getFinalsCovered()`, `\selling\InvoiceLib::getSettled()`), rend la même chose sur chaque décor,
	 * et ce qui reste à encaisser (`\selling\InvoiceLib::applyAwaitingPayment()`) est l'attente de la facture sans la
	 * finale couverte (`isAwaitingPayment()`). Chaque décor dit aussi ce qu'il attend, pour que les deux écritures ne
	 * puissent pas se tromper ensemble.
	 */
	public function testSqlMatchesPhp(): void {

		[, , $eInvoiceSettled] = $this->createCanceled(done: 2);
		$this->assertFinalRule($eInvoiceSettled, covered: TRUE, settled: TRUE, name: 'soldée', overpaid: FALSE);

		[, , $eInvoiceOverpaid] = $this->createCanceled(done: 1);
		$this->assertFinalRule($eInvoiceOverpaid, covered: TRUE, settled: FALSE, name: 'à trop-perçu', overpaid: TRUE);

		[, , $eInvoiceOwing] = $this->createCanceled(done: 3);
		$this->assertFinalRule($eInvoiceOwing, covered: FALSE, settled: FALSE, name: 'qui doit encore', overpaid: FALSE);

		$eInvoiceOrdinary = $this->createOrdinaryInvoice();
		$this->assertFinalRule($eInvoiceOrdinary, covered: FALSE, settled: FALSE, name: 'hors abonnement', overpaid: FALSE);

		// Réglée en entier sans livraison annulée : aucun avoir ne ramène le dû sous le prix
		$ePassPaid = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
		$eSalePaid = \selling\SaleLib::getById($ePassPaid['sale']['id']);

		if($this->assertDecorPresent($eSalePaid['invoice']->notEmpty(), 'la souscription réglée en une fois est facturée') === FALSE) {
			return;
		}

		$this->assertFinalRule($eSalePaid['invoice'], covered: FALSE, settled: FALSE, name: 'réglée en argent, sans avoir', overpaid: FALSE);

		// La finale soldée dont 3 € sont rendus sur l'avoir : le réglé net tombe à 7 € sous les 10 € dus
		[, $eSaleRefundedPart, $eInvoiceRefundedPart] = $this->createCanceled(done: 2);
		$this->insertPaid($this->getCreditNote($eSaleRefundedPart), -3.0);

		$this->assertFinalRule($eInvoiceRefundedPart, covered: FALSE, settled: FALSE, name: 'remboursement noté sur l\'avoir d\'une finale soldée', overpaid: FALSE);

		// Réglée en entier à la souscription, deux livraisons faites : l'avoir de 20 € laisse 20 € à rendre. Un
		// remboursement de 25 € noté sur l'avoir n'en compte que 20, son montant : le réglé net égale le dû
		[$ePassRefunded, $eSaleRefunded, $eInvoiceRefunded] = $this->createCanceledPaidInFull(done: 2);
		$eSaleCreditRefunded = $this->getCreditNote($eSaleRefunded);

		$this->assertFinalRule($eInvoiceRefunded, covered: TRUE, settled: FALSE, name: 'réglée en entier, avant le remboursement', overpaid: TRUE);

		$this->insertPaid($eSaleCreditRefunded, -25.0);

		if($this->assertDecorPresent([10.0, 10.0] === [PaymentLib::getDue($ePassRefunded, $eSaleRefunded), PaymentLib::getPaid($eSaleRefunded)], 'le remboursement au-delà de l\'avoir ne compte que son montant') === FALSE) {
			return;
		}

		$this->assertFinalRule($eInvoiceRefunded, covered: TRUE, settled: FALSE, name: 'remboursement noté au-delà de l\'avoir', overpaid: FALSE);

		// Un règlement d'une autre structure ne compte ni sur la souscription ni sur son avoir, comme dans `getPaid()`
		$eStructureOther = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

		$this->insertPaid($eSaleRefunded, -40.0, $eStructureOther);

		[, $eSaleSettled, $eInvoiceSettledOther] = $this->createCanceled(done: 2);
		$this->insertPaid($this->getCreditNote($eSaleSettled), -5.0, $eStructureOther);

		if($this->assertDecorPresent([10.0, 10.0] === [PaymentLib::getPaid($eSaleRefunded), PaymentLib::getPaid($eSaleSettled)], 'les règlements d\'une autre structure ne comptent pas') === FALSE) {
			return;
		}

		$this->assertFinalRule($eInvoiceRefunded, covered: TRUE, settled: FALSE, name: 'règlement de la souscription par une autre structure', overpaid: FALSE);
		$this->assertFinalRule($eInvoiceSettledOther, covered: TRUE, settled: TRUE, name: 'remboursement de l\'avoir par une autre structure', overpaid: FALSE);

		// L'avoir annulé ne retranche plus rien du dû : la finale attend de nouveau ses 20 €
		[, $eSaleCanceled, $eInvoiceCanceled] = $this->createCanceled(done: 2);

		// Écrit sans build() : aucun geste du produit n'annule l'avoir d'une résiliation, la règle le lit pourtant
		\selling\Sale::model()->update($this->getCreditNote($eSaleCanceled), ['preparationStatus' => \selling\Sale::CANCELED]);

		$this->assertFinalRule($eInvoiceCanceled, covered: FALSE, settled: FALSE, name: 'avoir annulé', overpaid: FALSE);

		// La finale soldée regroupée avec une autre vente sur la même facture : la facture attend aussi cette vente
		[, $eSaleGrouped, $eInvoiceGrouped] = $this->createCanceled(done: 2);
		$this->groupSale($eInvoiceGrouped);

		$this->assertFinalRule(\selling\InvoiceLib::getById($eInvoiceGrouped['id']), covered: FALSE, settled: FALSE, name: 'facture qui porte une autre vente', overpaid: FALSE);

		// L'avoir posé sur un autre abonnement que la souscription : `getDue()` ne le compte pas (`wherePass()`), et le SQL
		// non plus. `\pass\PassLib::refund()` ne crée jamais ce cas
		[, $eSaleOther, $eInvoiceOther] = $this->createCanceled(done: 2);
		$ePassOther = $this->subscribe($this->createCountOffer(), ['startAt' => NULL]);

		// Écrit sans build() : aucun geste ne change l'abonnement d'un avoir
		\selling\Sale::model()->update($this->getCreditNote($eSaleOther), ['pass' => $ePassOther]);

		$this->assertFinalRule($eInvoiceOther, covered: FALSE, settled: NULL, name: 'avoir d\'un autre abonnement');

	}

	/**
	 * Échue et sans règlement sur elle, la finale soldée attendrait en base sa 1re relance (`getPendingReminder()`). Elle
	 * n'entre ni dans les tuiles des relances (`getFigures()`), ni dans leur compte (`countReminder()`), ni dans leur file
	 * (`getForReminder()`), et le geste de la tuile ne la relance pas. Réglée en partie, elle n'entre pas non plus parmi
	 * les échues qu'aucune relance ne prend (`applyUnreminded()`). Sa couverture retirée, elle y entre : c'est elle seule
	 * qui l'en écartait. La finale à trop-perçu, à l'état `NULL`, sort des files de même.
	 */
	public function testReminderSkipsCovered(): void {

		[$ePass, $eSale, $eInvoice] = $this->createCanceled(done: 2);
		$this->setDue($eInvoice);

		$eStructure = \structure\StructureLib::getById($eInvoice['structure']['id']);
		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

		if($this->assertDecorPresent($eInvoice->getPendingReminder() === \selling\Invoice::REMINDER_FIRST, 'en base, la finale soldée attend sa 1re relance') === FALSE) {
			return;
		}

		$figures = \selling\InvoiceLib::getFigures($eStructure);
		$count = \selling\InvoiceLib::countReminder($eStructure);

		$this->assertFalse($this->inReminder($eStructure, $eInvoice), 'la file de la 1re relance ne la retient pas');

		$fw = new \FailWatch();

		$this->assertTrue(\selling\InvoiceLib::reminderCollection($eStructure, new \Collection([$eInvoice['id'] => $eInvoice]), \selling\Invoice::REMINDER_FIRST)->empty(), 'le geste de la tuile ne la relance pas');
		$this->assertTrue($fw->has('Invoice::noReminderFirst'), 'et dit qu\'aucune facture n\'attend la relance');

		// Réglée en partie, elle n'est dans aucune file et reste à encaisser en base
		// Écrit sans build() : l'état d'une facture ne s'écrit que par le recalcul de ses règlements
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::PARTIAL_PAID]);

		$this->assertFalse($this->inUnreminded($eStructure, $eInvoice), 'réglée en partie, les échues sans relance ne la retiennent pas');

		// Témoin : l'avoir annulé, la finale ne l'est plus et reprend sa place
		// Écrit sans build() : aucun geste du produit n'annule l'avoir d'une résiliation
		\selling\Sale::model()->update($this->getCreditNote($eSale), ['preparationStatus' => \selling\Sale::CANCELED]);

		$this->assertTrue($this->inUnreminded($eStructure, $eInvoice), 'témoin : sans sa couverture, elle est parmi les échues sans relance');

		// Écrit sans build() : l'état d'une facture ne s'écrit que par le recalcul de ses règlements
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => NULL]);

		$this->assertTrue($this->inReminder($eStructure, $eInvoice), 'témoin : sans sa couverture, elle attend sa 1re relance');
		$this->assertEquals($figures[\selling\Invoice::REMINDER_FIRST] + 1, \selling\InvoiceLib::getFigures($eStructure)[\selling\Invoice::REMINDER_FIRST], 'témoin : la tuile de la 1re relance la compte alors');
		$this->assertEquals($count[\selling\Invoice::REMINDER_FIRST] + 1, \selling\InvoiceLib::countReminder($eStructure)[\selling\Invoice::REMINDER_FIRST], 'témoin : son compte aussi');

		// La finale à trop-perçu, sans règlement sur elle
		[, , $eInvoiceOverpaid] = $this->createCanceled(done: 1);
		$this->setDue($eInvoiceOverpaid);
		$eInvoiceOverpaid = \selling\InvoiceLib::getById($eInvoiceOverpaid['id']);

		if($this->assertDecorPresent($eInvoiceOverpaid->getPendingReminder() === \selling\Invoice::REMINDER_FIRST, 'en base, la finale à trop-perçu attend sa 1re relance') === FALSE) {
			return;
		}

		$this->assertFalse($this->inReminder($eStructure, $eInvoiceOverpaid), 'la finale à trop-perçu n\'est pas dans la file');

	}

	/**
	 * La relance d'une seule facture refuse la finale couverte, sans rien envoyer : `\selling\InvoiceLib::reminder()` à
	 * l'écran, et la route `invoice/{id}/remind` de l'API, qui rend 412 `accept_reminder` comme pour une facture qui
	 * n'attend pas de relance.
	 */
	public function testSingleReminderRefused(): void {

		[, , $eInvoice] = $this->createCanceled(done: 2);
		$this->setDue($eInvoice);
		$this->setContent($eInvoice);

		$eStructure = \structure\StructureLib::getById($eInvoice['structure']['id']);
		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

		if($this->assertDecorPresent($eInvoice->acceptReminder(), 'la facture seule accepte la relance') === FALSE) {
			return;
		}

		$fw = new \FailWatch();

		\selling\InvoiceLib::reminder($eStructure, $eInvoice);

		$this->assertTrue($fw->has('Invoice::reminderCovered'), 'la relance est refusée, la finale est couverte');
		$this->assertEquals(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['remindedAt'], 'aucune relance n\'est datée');

		$response = $this->callApi('PATCH', 'invoice/{id}/remind', get: ['id' => $eInvoice['id']]);

		$this->assertEquals([412, ['accept_reminder']], [$response['status'], array_column($response['body'], 'code')], 'l\'API la refuse : '.json_encode($response['body']));
		$this->assertEquals(NULL, \selling\InvoiceLib::getById($eInvoice['id'])['remindedAt'], 'et ne la date pas');

	}

	/**
	 * Ce qui reste à encaisser ne compte pas la finale couverte : la tuile « Attente de règlement » et son reste dû
	 * (`getFigures()`), et la recherche `?awaiting`, que lit aussi le bloc des impayés de l'accueil. Ils comptent la finale
	 * qui doit encore.
	 */
	public function testAwaitingSkipsCovered(): void {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$figures = \selling\InvoiceLib::getFigures($eStructure);

		[, , $eInvoiceSettled] = $this->createCanceled(done: 2);
		[, , $eInvoiceOverpaid] = $this->createCanceled(done: 1);

		$this->assertEquals([$figures['awaiting'], $figures['due']], [\selling\InvoiceLib::getFigures($eStructure)['awaiting'], \selling\InvoiceLib::getFigures($eStructure)['due']], 'la finale soldée et la finale à trop-perçu ne comptent pas');
		$this->assertEquals([], $this->searchAwaitingIds($eInvoiceSettled), 'la recherche des factures en attente écarte la soldée');
		$this->assertEquals([], $this->searchAwaitingIds($eInvoiceOverpaid), 'et celle à trop-perçu');

		[, , $eInvoiceOwing] = $this->createCanceled(done: 3);

		$this->assertEquals([$figures['awaiting'] + 1, round($figures['due'] + 30.0, 2)], [\selling\InvoiceLib::getFigures($eStructure)['awaiting'], round(\selling\InvoiceLib::getFigures($eStructure)['due'], 2)], 'la finale qui doit encore compte, pour ses 30 € sans règlement sur elle');
		$this->assertEquals([$eInvoiceOwing['id']], $this->searchAwaitingIds($eInvoiceOwing), 'et la recherche la retient');

	}

	/**
	 * La recherche des factures par état : Non payé et Payé partiellement ne retiennent plus la finale soldée, que Soldée
	 * retient seule. La finale à trop-perçu n'est sous aucun des trois (`testSearchOverpaid()`).
	 */
	public function testSearchSettled(): void {

		[, , $eInvoice] = $this->createCanceled(done: 2);

		$this->assertEquals([], $this->searchInvoiceIds($eInvoice, \selling\Invoice::NOT_PAID), 'Non payé ne retient plus la finale soldée');
		$this->assertEquals([$eInvoice['id']], $this->searchInvoiceIds($eInvoice, \selling\SaleLib::SEARCH_SETTLED), 'Soldée la retient');

		// Écrit sans build() : l'état d'une facture ne s'écrit que par le recalcul de ses règlements
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::PARTIAL_PAID]);

		$this->assertEquals([], $this->searchInvoiceIds($eInvoice, \selling\Invoice::PARTIAL_PAID), 'Payé partiellement ne la retient plus');
		$this->assertEquals([$eInvoice['id']], $this->searchInvoiceIds($eInvoice, \selling\SaleLib::SEARCH_SETTLED), 'Soldée la retient sous cet état aussi');

		[, , $eInvoiceOverpaid] = $this->createCanceled(done: 1);

		foreach([\selling\Invoice::NOT_PAID, \selling\Invoice::PARTIAL_PAID, \selling\SaleLib::SEARCH_SETTLED] as $paymentStatus) {
			$this->assertEquals([], $this->searchInvoiceIds($eInvoiceOverpaid, $paymentStatus), $paymentStatus.' ne retient pas la finale à trop-perçu');
		}

		[, , $eInvoiceOwing] = $this->createCanceled(done: 3);

		$this->assertEquals([$eInvoiceOwing['id']], $this->searchInvoiceIds($eInvoiceOwing, \selling\Invoice::NOT_PAID), 'Non payé retient la finale qui doit encore');
		$this->assertEquals([], $this->searchInvoiceIds($eInvoiceOwing, \selling\SaleLib::SEARCH_SETTLED), 'Soldée ne la retient pas');

	}

	/**
	 * « Soldée le » date le jour où la finale l'est devenue, le plus tardif du dernier règlement de la finale et de la
	 * facture de l'avoir. Tant que la facture de l'avoir attend son numéro, la finale soldée n'a pas de date.
	 */
	public function testSettledAt(): void {

		[, $eSale, $eInvoice, $eInvoiceCredit] = $this->createCanceled(done: 2);

		// Écrit sans build() : la date de facture et celle du dernier règlement ne s'écrivent que par la génération et le
		// recalcul, que le décor ne joue pas à ces jours-là
		\selling\Invoice::model()->update($eInvoice, ['paidAt' => '2026-11-02']);
		\selling\Invoice::model()->update($eInvoiceCredit, ['date' => '2026-11-05']);

		$this->assertEquals('2026-11-05', $this->getSettledAt($eSale), 'l\'avoir arrivé après le dernier règlement date la finale soldée');

		// Écrit sans build() : même raison
		\selling\Invoice::model()->update($eInvoiceCredit, ['date' => '2026-10-30']);

		$this->assertEquals('2026-11-02', $this->getSettledAt($eSale), 'le règlement arrivé après l\'avoir la date');

		// Écrit sans build() : même raison
		\selling\Invoice::model()->update($eInvoiceCredit, ['number' => NULL]);

		$this->assertEquals(NULL, $this->getSettledAt($eSale), 'l\'avoir sans numéro ne la date pas');

	}

	/**
	 * La souscription dont les avoirs couvrent la finale au-delà de ce qu'elle doit se dit Trop-perçu dans la liste des
	 * ventes, sur la commande et dans la liste des factures, chiffré comme sur la fiche de l'abonnement
	 * (`PaymentLib::getOverpaid()`).
	 */
	public function testOverpaidFinalShown(): void {

		[$ePass, $eSale] = $this->createCanceled(done: 1);

		$overpaid = PaymentLib::getOverpaid($ePass, $eSale);

		if($this->assertDecorPresent($overpaid === 5.0, 'la fiche dit 5 € de trop-perçu') === FALSE) {
			return;
		}

		$cSale = \selling\SaleLib::getByIds([$eSale['id']]);
		\selling\SaleLib::fillPaymentStatusShown($cSale);

		$this->assertEquals([\selling\Sale::OVERPAID, $overpaid, $overpaid], [$cSale->first()['paymentStatusShown'], $cSale->first()['overpaidShown'], $cSale->first()['invoice']['overpaidShown']], 'la souscription se dit à trop-perçu du montant de la fiche, et sa facture le porte');

		// La liste des factures, que la finale soit réglée en base ou non
		foreach([NULL, \selling\Invoice::PAID] as $paymentStatus) {

			// Écrit sans build() : l'état d'une facture ne s'écrit que par le recalcul de ses règlements
			\selling\Invoice::model()->update($eSale['invoice'], ['paymentStatus' => $paymentStatus]);

			$cInvoice = new \Collection([$eSale['invoice']['id'] => \selling\InvoiceLib::getById($eSale['invoice']['id'])]);
			\selling\InvoiceLib::fillPaymentStatusShown($cInvoice);

			$this->assertEquals([\selling\Sale::OVERPAID, $overpaid, NULL], [$cInvoice->first()['paymentStatusShown'], $cInvoice->first()['overpaidShown'], $cInvoice->first()['settledShown']], 'la facture se dit à trop-perçu du montant de la fiche, à l\'état '.($paymentStatus ?? 'vide').' en base');

		}

	}

	/**
	 * Échue et sans règlement sur elle, la finale à trop-perçu attendrait en base sa 1re relance. Sa fiche ne propose pas
	 * de la relancer, comme pour une finale soldée : rien n'y reste à encaisser. Sa couverture retirée, la fiche le
	 * propose de nouveau.
	 */
	public function testOverpaidFinalNotReminded(): void {

		[, $eSale, $eInvoice] = $this->createCanceled(done: 1);
		$this->setDue($eInvoice);

		if($this->assertDecorPresent(\selling\InvoiceLib::getById($eInvoice['id'])->getPendingReminder() === \selling\Invoice::REMINDER_FIRST, 'en base, la finale à trop-perçu attend sa 1re relance') === FALSE) {
			return;
		}

		// La fiche se lit sous le producteur, que les appels à l'API des autres méthodes laissent connecté autrement
		$eUserAuthor = \user\User::model()->select('id')->whereEmail(\structure\FixtureLib::AUTHOR)->get();

		[, $html] = $this->runAs($eUserAuthor, fn() => $this->renderView('selling/invoice', '/facture/{id}', ['id' => (string)$eInvoice['id']]));

		$this->assertFalse(str_contains($html, 'invoice:doReminderFirstCollection'), 'sa fiche ne propose pas de la relancer');

		// Témoin : l'avoir annulé, la finale n'est plus couverte
		// Écrit sans build() : aucun geste du produit n'annule l'avoir d'une résiliation
		\selling\Sale::model()->update($this->getCreditNote($eSale), ['preparationStatus' => \selling\Sale::CANCELED]);

		[, $html] = $this->runAs($eUserAuthor, fn() => $this->renderView('selling/invoice', '/facture/{id}', ['id' => (string)$eInvoice['id']]));

		$this->assertTrue(str_contains($html, 'invoice:doReminderFirstCollection'), 'témoin : sans sa couverture, sa fiche propose la relance');

	}

	/**
	 * La recherche des factures par état : Trop-perçu retient la finale à trop-perçu quel que soit l'état de ses
	 * règlements en base, Payé ne la retient plus, et une finale qui ne sera pas payée n'est pas à trop-perçu.
	 */
	public function testSearchOverpaid(): void {

		[, , $eInvoice] = $this->createCanceled(done: 1);

		$this->assertEquals([$eInvoice['id']], $this->searchInvoiceIds($eInvoice, \selling\Invoice::OVERPAID), 'Trop-perçu retient la finale à trop-perçu');

		// Écrit sans build() : l'état d'une facture ne s'écrit que par le recalcul de ses règlements
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::PAID]);

		$this->assertEquals([$eInvoice['id']], $this->searchInvoiceIds($eInvoice, \selling\Invoice::OVERPAID), 'Trop-perçu la retient réglée en base');
		$this->assertEquals([], $this->searchInvoiceIds($eInvoice, \selling\Invoice::PAID), 'Payé ne la retient plus');

		// Écrit sans build() : même raison
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::NEVER_PAID]);

		$this->assertEquals([], $this->searchInvoiceIds($eInvoice, \selling\Invoice::OVERPAID), 'Trop-perçu ne retient pas la finale qui ne sera pas payée');

		// La finale soldée n'est pas à trop-perçu
		[, , $eInvoiceSettled] = $this->createCanceled(done: 2);

		$this->assertEquals([], $this->searchInvoiceIds($eInvoiceSettled, \selling\Invoice::OVERPAID), 'Trop-perçu ne retient pas la finale soldée');

	}

	/**
	 * Une facture hors abonnement payée en trop garde l'état que ses règlements lui donnent en base, Trop-perçu, chiffré
	 * par la facture elle-même : la liste ne lui montre aucun autre état, Trop-perçu la retient et Payé ne la retient pas.
	 * Payée sans écart, elle reste sous Payé.
	 */
	public function testOrdinaryOverpaidIsUnchanged(): void {

		$eInvoice = $this->createOrdinaryInvoice();

		// Écrit sans build() : l'état d'une facture ne s'écrit que par le recalcul de ses règlements, que le décor ne joue pas
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::OVERPAID]);

		$cInvoice = new \Collection([$eInvoice['id'] => \selling\InvoiceLib::getById($eInvoice['id'])]);
		\selling\InvoiceLib::fillPaymentStatusShown($cInvoice);

		$this->assertEquals([NULL, NULL, NULL], [$cInvoice->first()['paymentStatusShown'], $cInvoice->first()['overpaidShown'], $cInvoice->first()['settledShown']], 'la liste lui laisse son état et le chiffre de la facture');
		$this->assertEquals([$eInvoice['id']], $this->searchInvoiceIds($eInvoice, \selling\Invoice::OVERPAID), 'Trop-perçu la retient');
		$this->assertEquals([], $this->searchInvoiceIds($eInvoice, \selling\Invoice::PAID), 'Payé ne la retient pas');

		// Écrit sans build() : même raison
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::PAID]);

		$this->assertEquals([$eInvoice['id']], $this->searchInvoiceIds($eInvoice, \selling\Invoice::PAID), 'payée sans écart, Payé la retient');
		$this->assertEquals([], $this->searchInvoiceIds($eInvoice, \selling\Invoice::OVERPAID), 'et Trop-perçu ne la retient pas');

	}

	/**
	 * La recherche des ventes par état : Trop-perçu retient la souscription dont la finale est à trop-perçu, quel que soit
	 * l'état des règlements de sa finale en base, ni Payé ni À payer ne la retiennent, et celle dont la finale ne sera pas
	 * payée n'est pas à trop-perçu. La souscription soldée ne sort ni sous À payer ni sous Trop-perçu.
	 */
	public function testSearchOverpaidSale(): void {

		[, $eSale, $eInvoice] = $this->createCanceled(done: 1);
		$ids = [$eSale['id']];

		$this->assertEquals($ids, $this->searchSaleIds($ids, \selling\Sale::OVERPAID), 'Trop-perçu retient la souscription à trop-perçu');

		// Écrit sans build() : l'état d'une facture ne s'écrit que par le recalcul de ses règlements
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => NULL]);

		$this->assertEquals($ids, $this->searchSaleIds($ids, \selling\Sale::OVERPAID), 'Trop-perçu la retient quand sa finale est sans état');
		$this->assertEquals([], $this->searchSaleIds($ids, \selling\SaleLib::SEARCH_TO_PAY), 'À payer ne la retient pas');

		// Écrit sans build() : même raison
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::PAID]);

		$this->assertEquals($ids, $this->searchSaleIds($ids, \selling\Sale::OVERPAID), 'Trop-perçu la retient quand sa finale est réglée en base');
		$this->assertEquals([], $this->searchSaleIds($ids, \selling\Sale::PAID), 'Payé ne la retient pas');

		// Écrit sans build() : même raison
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::NEVER_PAID]);

		$this->assertEquals([], $this->searchSaleIds($ids, \selling\Sale::OVERPAID), 'Trop-perçu ne retient pas la souscription dont la finale ne sera pas payée');

		[, $eSaleSettled, $eInvoiceSettled] = $this->createCanceled(done: 2);
		$idsSettled = [$eSaleSettled['id']];

		if($this->assertDecorPresent(in_array($eInvoiceSettled['paymentStatus'], [NULL, \selling\Invoice::NOT_PAID, \selling\Invoice::PARTIAL_PAID], TRUE), 'la finale soldée attend encore un règlement en base') === FALSE) {
			return;
		}

		$this->assertEquals($idsSettled, $this->searchSaleIds($idsSettled, \selling\SaleLib::SEARCH_SETTLED), 'Soldée retient la souscription soldée');
		$this->assertEquals([], $this->searchSaleIds($ids, \selling\SaleLib::SEARCH_SETTLED), 'et pas celle à trop-perçu');
		$this->assertEquals([], $this->searchSaleIds($idsSettled, \selling\SaleLib::SEARCH_TO_PAY), 'À payer ne retient pas la souscription soldée');
		$this->assertEquals([], $this->searchSaleIds($idsSettled, $eInvoiceSettled['paymentStatus'] ?? \selling\Sale::NOT_PAID), 'ni l\'état des règlements de sa finale, gardé dans une adresse');
		$this->assertEquals([], $this->searchSaleIds($idsSettled, \selling\Sale::OVERPAID), 'ni Trop-perçu');

		// Écrit sans build() : l'état d'une facture ne s'écrit que par le recalcul de ses règlements
		foreach([\selling\Invoice::PARTIAL_PAID, \selling\Invoice::FAILED] as $paymentStatus) {

			\selling\Invoice::model()->update($eInvoiceSettled, ['paymentStatus' => $paymentStatus]);

			$this->assertEquals([], $this->searchSaleIds($idsSettled, \selling\SaleLib::SEARCH_TO_PAY), 'À payer ne retient pas la souscription soldée dont la finale est '.$paymentStatus.' en base');
			$this->assertEquals([], $this->searchSaleIds($idsSettled, $paymentStatus), 'ni la valeur '.$paymentStatus.', gardée dans une adresse');
			$this->assertEquals($idsSettled, $this->searchSaleIds($idsSettled, \selling\SaleLib::SEARCH_SETTLED), 'Soldée la retient');

		}

	}

	/**
	 * La recherche de la liste des ventes propose Soldée là où le menu ouvre les abonnements : la fonctionnalité allumée,
	 * le package ouvert à la structure. Sans l'un ou l'autre, la valeur ne se propose pas.
	 */
	public function testSettledOfferedWithContracts(): void {

		$offered = function(bool $open): bool {

			$eUserAuthor = \user\User::model()->select('id')->whereEmail(\structure\FixtureLib::AUTHOR)->get();

			$run = fn() => $this->runAs($eUserAuthor, fn() => $this->runPage('selling/index', '/ferme/{id}/ventes', 'GET', ['id' => (string)$this->eStructure['id']]));
			$data = $this->getViewData($open ? $this->runOpen($run) : $run());

			$fields = \selling\SaleUi::getSalesSearchFields($data->eStructure, $data->search, new \Collection(), $data->hasContracts);
			$field = array_find($fields, fn(array $field) => $field['name'] === 'paymentStatus');

			return array_key_exists(\selling\SaleLib::SEARCH_SETTLED, $field['values']);

		};

		$this->setContracts(TRUE);

		$this->assertTrue($offered(TRUE), 'les abonnements allumés et ouverts, Soldée se propose');
		$this->assertFalse($offered(FALSE), 'le package fermé à la structure, elle ne se propose pas');

		$this->setContracts(FALSE);

		$this->assertFalse($offered(TRUE), 'la fonctionnalité éteinte non plus');

	}

	/**
	 * Une vente hors abonnement payée en trop garde son état dans la liste des ventes et sa place dans la recherche,
	 * qu'elle soit facturée ou non : Trop-perçu la retient, Payé et À payer non. Payée sans écart, elle reste sous Payé.
	 */
	public function testOrdinaryOverpaidSaleIsUnchanged(): void {

		$eSale = $this->createSale();
		$this->createItem($eSale, unitPrice: 12.0);
		$ids = [$eSale['id']];

		// Écrit sans build() : l'état d'une vente ne s'écrit que par le recalcul de ses règlements, que le décor ne joue pas
		\selling\Sale::model()->update($eSale, ['paymentStatus' => \selling\Sale::OVERPAID]);

		$cSale = \selling\SaleLib::getByIds($ids);
		\selling\SaleLib::fillPaymentStatusShown($cSale);

		$this->assertEquals([NULL, NULL], [$cSale->first()['paymentStatusShown'], $cSale->first()['overpaidShown'] ?? NULL], 'la liste laisse son état à la vente non facturée');
		$this->assertEquals($ids, $this->searchSaleIds($ids, \selling\Sale::OVERPAID), 'Trop-perçu retient la vente non facturée');
		$this->assertEquals([], $this->searchSaleIds($ids, \selling\Sale::PAID), 'Payé ne la retient pas');
		$this->assertEquals([], $this->searchSaleIds($ids, \selling\SaleLib::SEARCH_TO_PAY), 'À payer non plus');

		$eInvoice = $this->createOrdinaryInvoice();
		$idsInvoiced = \selling\Sale::model()->whereInvoice($eInvoice)->getColumn('id');

		// Écrit sans build() : même raison, pour la facture
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::OVERPAID]);

		$cSaleInvoiced = \selling\SaleLib::getByIds($idsInvoiced);
		\selling\SaleLib::fillPaymentStatusShown($cSaleInvoiced);

		$this->assertEquals(NULL, $cSaleInvoiced->first()['paymentStatusShown'], 'la liste laisse à la vente facturée l\'état de sa facture');
		$this->assertEquals($idsInvoiced, $this->searchSaleIds($idsInvoiced, \selling\Sale::OVERPAID), 'Trop-perçu retient la vente dont la facture est payée en trop');
		$this->assertEquals([], $this->searchSaleIds($idsInvoiced, \selling\Sale::PAID), 'Payé ne la retient pas');

		// Écrit sans build() : même raison
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::PAID]);

		$this->assertEquals($idsInvoiced, $this->searchSaleIds($idsInvoiced, \selling\Sale::PAID), 'payée sans écart, Payé la retient');
		$this->assertEquals([], $this->searchSaleIds($idsInvoiced, \selling\Sale::OVERPAID), 'et Trop-perçu ne la retient pas');

	}

	/**
	 * Une finale couverte qui ne sera pas payée garde son état : elle ne se dit ni soldée, ni sur la fiche ni ailleurs, ni
	 * à trop-perçu.
	 */
	public function testNeverPaidNotSettled(): void {

		[$ePass, $eSale, $eInvoice] = $this->createCanceled(done: 2);

		// Écrit sans build() : « Ne sera pas payée » s'écrit par le panneau de règlement, que le décor ne joue pas
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::NEVER_PAID]);

		$eSale = \selling\SaleLib::getById($eSale['id']);
		$cSaleCredit = PaymentLib::getCreditNotes($eSale);

		$this->assertEquals([], PaymentLib::getFinalsSettled(new \Collection([$eSale]))['settled'], 'la finale qui ne sera pas payée n\'est pas soldée');
		$this->assertEquals(NULL, PaymentLib::getFinalSettled($eSale, $cSaleCredit, PaymentLib::getPaid($eSale, $cSaleCredit), PaymentLib::getDue($ePass, $eSale)), 'ni sur la fiche de l\'abonnement');
		$this->assertEquals([], \selling\InvoiceLib::getSettled(new \Collection([$eInvoice['id'] => \selling\InvoiceLib::getById($eInvoice['id'])])), 'ni dans la liste des factures');

		// La finale à trop-perçu qui ne sera pas payée ne se dit pas à trop-perçu non plus
		[, $eSaleOverpaid, $eInvoiceOverpaid] = $this->createCanceled(done: 1);

		// Écrit sans build() : même raison
		\selling\Invoice::model()->update($eInvoiceOverpaid, ['paymentStatus' => \selling\Invoice::NEVER_PAID]);

		$this->assertEquals(['settled' => [], 'overpaid' => []], PaymentLib::getFinalsSettled(new \Collection([\selling\SaleLib::getById($eSaleOverpaid['id'])])), 'la finale à trop-perçu qui ne sera pas payée garde son état');

	}

	// La règle de la finale couverte dans ses deux écritures, sur une facture. `$settled` et `$overpaid` à `NULL` ne
	// comparent que la couverture et l'attente
	private function assertFinalRule(\selling\Invoice $eInvoice, bool $covered, ?bool $settled, string $name, ?bool $overpaid = NULL): void {

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

		$coveredPhp = PaymentLib::getFinalsCovered(new \Collection([$eInvoice['id'] => $eInvoice]))->offsetExists($eInvoice['id']);

		$mInvoice = \selling\Invoice::model()->whereId($eInvoice);
		PaymentLib::applyFinalsNotCovered($mInvoice, 'm');
		$coveredSql = ($mInvoice->exists() === FALSE);

		$this->assertEquals([$covered, $covered], [$coveredPhp, $coveredSql], $name.' : couverte en PHP et en SQL');

		$mInvoice = \selling\Invoice::model()->whereId($eInvoice);
		\selling\InvoiceLib::applyAwaitingPayment($mInvoice);

		$this->assertEquals($eInvoice->isAwaitingPayment() and $coveredPhp === FALSE, $mInvoice->exists(), $name.' : à encaisser en PHP et en SQL');

		if($overpaid !== NULL) {

			// La liste dit Trop-perçu ou Payé par l'état qu'elle montre, ou par celui de la facture quand elle n'en montre pas
			$cInvoiceShown = new \Collection([$eInvoice['id'] => \selling\InvoiceLib::getById($eInvoice['id'])]);
			\selling\InvoiceLib::fillPaymentStatusShown($cInvoiceShown);
			$shown = $cInvoiceShown->first()['paymentStatusShown'] ?? $eInvoice['paymentStatus'];

			$this->assertEquals([$overpaid, $overpaid], [$shown === \selling\Invoice::OVERPAID, $this->searchInvoiceIds($eInvoice, \selling\Invoice::OVERPAID) === [$eInvoice['id']]], $name.' : à trop-perçu en PHP et sous Trop-perçu');
			$this->assertEquals($shown === \selling\Invoice::PAID, $this->searchInvoiceIds($eInvoice, \selling\Invoice::PAID) === [$eInvoice['id']], $name.' : Payé à l\'écran et sous Payé');

			// La liste des ventes dit l'état de chaque vente de la facture, celui qu'elle montre ou celui de la facture, et
			// Trop-perçu, Payé, À payer et Soldée retiennent chacune ce qu'elles disent, et elles seules
			$cSale = \selling\Sale::model()
				->select(\selling\Sale::getSelection())
				->whereInvoice($eInvoice)
				->getCollection(index: 'id');

			\selling\SaleLib::fillPaymentStatusShown($cSale);

			foreach($cSale as $eSale) {

				$shownSale = $eSale['paymentStatusShown'] ?? $eSale['invoice']['paymentStatus'];
				$ids = [$eSale['id']];

				$this->assertEquals(
					[
						'overpaid' => ($shownSale === \selling\Sale::OVERPAID),
						'paid' => ($shownSale === \selling\Sale::PAID),
						'to-pay' => in_array($shownSale, [NULL, \selling\Sale::NOT_PAID, \selling\Sale::PARTIAL_PAID, \selling\Sale::FAILED], TRUE),
						'settled' => ($shownSale === \selling\Sale::SETTLED)
					],
					[
						'overpaid' => ($this->searchSaleIds($ids, \selling\Sale::OVERPAID) === $ids),
						'paid' => ($this->searchSaleIds($ids, \selling\Sale::PAID) === $ids),
						'to-pay' => ($this->searchSaleIds($ids, \selling\SaleLib::SEARCH_TO_PAY) === $ids),
						'settled' => ($this->searchSaleIds($ids, \selling\SaleLib::SEARCH_SETTLED) === $ids)
					],
					$name.' : la liste des ventes retient la vente '.$eSale['id'].' sous ce qu\'elle en dit ('.($shownSale ?? 'sans état').')'
				);

			}

		}

		if($settled === NULL) {
			return;
		}

		$settledPhp = array_key_exists($eInvoice['id'], \selling\InvoiceLib::getSettled(new \Collection([$eInvoice['id'] => $eInvoice])));
		$settledSql = ($this->searchInvoiceIds($eInvoice, \selling\SaleLib::SEARCH_SETTLED) === [$eInvoice['id']]);

		$this->assertEquals([$settled, $settled], [$settledPhp, $settledSql], $name.' : soldée en PHP et en SQL');

	}

	// Une vente hors abonnement de 12 €, facturée seule, générée et non réglée
	private function createOrdinaryInvoice(): \selling\Invoice {

		$eSale = $this->createSale();
		$this->createItem($eSale, unitPrice: 12.0);
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$eInvoice = \selling\InvoiceLib::getNew($this->eStructure, \selling\Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
			'dueDate' => \Clock::date(),
		]);

		\selling\InvoiceLib::create($eInvoice);

		self::setGenerated(\selling\InvoiceLib::getById($eInvoice['id'], \selling\Invoice::getSelection()));

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	// Une vente hors abonnement ajoutée à la facture de la finale
	private function groupSale(\selling\Invoice $eInvoice): void {

		$eSale = $this->createSale();
		$this->createItem($eSale, unitPrice: 12.0);

		// Écrit sans build() : une finale d'abonnement ne se regroupe pas à l'écran, la règle doit pourtant refuser ce cas
		\selling\Sale::model()->update($eSale, ['invoice' => $eInvoice]);
		\selling\Invoice::model()->update($eInvoice, ['sales' => array_merge($eInvoice['sales'], [$eSale['id']])]);

	}

	/**
	 * Un abonnement réglé en entier à la souscription, résilié après `$done` livraisons faites, sa finale et la facture
	 * de son avoir posées générées.
	 *
	 * @return array{0: Pass, 1: \selling\Sale, 2: \selling\Invoice}
	 */
	private function createCanceledPaidInFull(int $done): array {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		return $this->cancel($ePass, $done);

	}

	private function getCreditNote(\selling\Sale $eSale): \selling\Sale {

		return \selling\Sale::model()
			->select(['id', 'structure', 'customer', 'invoice'])
			->whereDuplicateOf($eSale)
			->get();

	}

	// Un règlement reçu sur une vente, au montant donné, de la structure du décor ou de `$eStructure`
	private function insertPaid(\selling\Sale $eSale, float $amount, \structure\Structure $eStructure = new \structure\Structure()): void {

		$cMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer());

		// Écrit sans build() : `acceptCreditNoteAmount()` refuse un remboursement au-delà de l'avoir, et aucun geste ne
		// pose un règlement sous une autre structure que celle de la vente, deux cas que la règle borne pourtant à la lecture
		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::SALE,
			'sale' => $eSale,
			'customer' => $eSale['customer'],
			'structure' => $eStructure->empty() ? $this->eStructure : $eStructure,
			'method' => $cMethod->first(),
			'methodName' => $cMethod->first()['name'],
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => $amount,
			'paidAt' => \Clock::date(),
		]);

		\payment\Payment::model()->insert($ePayment);

	}

	// La facture émise et échue la veille
	private function setDue(\selling\Invoice $eInvoice): void {

		// Écrit sans build() : le décor veut une facture échue la veille, ce qu'aucun formulaire ne date
		\selling\Invoice::model()->update($eInvoice, ['status' => \selling\Invoice::GENERATED, 'dueDate' => date('Y-m-d', strtotime(\Clock::date().' - 1 day'))]);

	}

	private function inReminder(\structure\Structure $eStructure, \selling\Invoice $eInvoice): bool {
		return \selling\InvoiceLib::getForReminder($eStructure, \selling\Invoice::REMINDER_FIRST)->find(fn(\selling\Invoice $eInvoiceFound) => $eInvoiceFound->is($eInvoice))->notEmpty();
	}

	private function inUnreminded(\structure\Structure $eStructure, \selling\Invoice $eInvoice): bool {

		$mInvoice = \selling\Invoice::model()->whereId($eInvoice);
		\selling\InvoiceLib::applyUnreminded($mInvoice, $eStructure->conf(\selling\Configuration::class));

		return $mInvoice->exists();

	}

	private function getSettledAt(\selling\Sale $eSale): ?string {

		$eSale = \selling\SaleLib::getById($eSale['id']);

		return PaymentLib::getFinalsSettled(new \Collection([$eSale]))['settled'][$eSale['id']]['settledAt'];

	}

	// La recherche des factures qui attendent un règlement, bornée à une facture
	private function searchAwaitingIds(\selling\Invoice $eInvoice): array {

		return \selling\InvoiceLib::getByStructure($this->eStructure, search: new \Search([
			'ids' => (string)$eInvoice['id'],
			'awaiting' => '1',
		]))[0]->getIds();

	}

	/**
	 * Un abonnement en trois échéances dont la première est réglée, résilié après `$done` livraisons faites, sa finale et
	 * la facture de son avoir posées générées.
	 *
	 * @return array{0: Pass, 1: \selling\Sale, 2: \selling\Invoice, 3: \selling\Invoice}
	 */
	private function createCanceled(int $done): array {

		$ePass = $this->subscribe($this->createCountOffer(), ['startAt' => NULL, 'payments' => 3] + $this->getPaid(\Clock::date()));

		return $this->cancel($ePass, $done);

	}

	/**
	 * L'abonnement résilié après `$done` livraisons faites, sa finale et la facture de son avoir posées générées.
	 *
	 * @return array{0: Pass, 1: \selling\Sale, 2: \selling\Invoice, 3: \selling\Invoice}
	 */
	private function cancel(Pass $ePass, int $done): array {

		foreach($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] <= $done) as $eDelivery) {
			$this->assertTrue(DeliveryLib::done($eDelivery), 'décor : livraison faite');
		}

		$this->assertTrue(PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Déménagement',
			'cancelEnd' => DeliveryLib::getByPass($ePass)->find(fn(Delivery $e) => $e['status'] === Delivery::DONE)->last()['id']
		])), 'décor : résilié');

		$ePass = PassLib::getById($ePass['id']);
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$eSaleCredit = \selling\Sale::model()
			->select(['id', 'invoice'])
			->whereDuplicateOf($eSale)
			->get();

		self::setGenerated(\selling\InvoiceLib::getById($eSale['invoice']['id'], \selling\Invoice::getSelection()));
		self::setGenerated(\selling\InvoiceLib::getById($eSaleCredit['invoice']['id'], \selling\Invoice::getSelection()));

		return [$ePass, $eSale, \selling\InvoiceLib::getById($eSale['invoice']['id']), \selling\InvoiceLib::getById($eSaleCredit['invoice']['id'])];

	}

	/**
	 * Le PDF de la facture, que la relance lit avant de juger la couverture (`InvoiceLib::reminder()`, `fileEmpty`).
	 * `setGenerated()` ne le construit pas : le décor pose la ligne de contenu sans fichier, que rien ici ne télécharge.
	 */
	private function setContent(\selling\Invoice $eInvoice): void {

		// Sans `PdfLib::generateDocument()`, qui écrit aussi le fichier au stockage des médias : la ligne seule, comme
		// l'écrit `InvoiceLines.t.php` (`setIssued()`)
		$eInvoice['content'] = new \selling\PdfContent(['hash' => \media\UtilLib::generateHash().'f']);
		\selling\PdfContent::model()->insert($eInvoice['content']);

		\selling\InvoiceLib::update($eInvoice, ['content']);

	}

	private function createCountOffer(): Offer {
		return $this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]);
	}

	// La fonctionnalité Abonnements de la structure du décor, dans la transaction de la méthode
	private function setContracts(bool $value): void {

		$eFeature = \structure\FeatureLib::readByStructure($this->eStructure);

		// Écrit sans build() : l'interrupteur refuse d'éteindre les abonnements tant qu'un abonnement court, et le
		// décor ne change que ce que la liste des ventes lit
		$eFeature['hasContracts'] = $value;
		\structure\FeatureLib::update($eFeature, ['hasContracts']);

	}

	// La liste des ventes de la structure, bornée à des ventes
	private function searchSaleIds(array $ids, string $paymentStatus): array {

		return \selling\SaleLib::getSalesByStructure($this->eStructure, search: new \Search([
			'ids' => implode(',', $ids),
			'paymentStatus' => $paymentStatus,
		]))->getIds();

	}

	// La liste des factures de la structure, bornée à une facture
	private function searchInvoiceIds(\selling\Invoice $eInvoice, string $paymentStatus): array {

		return \selling\InvoiceLib::getByStructure($this->eStructure, search: new \Search([
			'ids' => (string)$eInvoice['id'],
			'paymentStatus' => $paymentStatus,
		]))[0]->getIds();

	}

	private function runAs(\user\User $eUser, \Closure $run): mixed {

		$eUserOnline = \user\ConnectionLib::getOnline();

		try {
			\user\ConnectionLib::setOnline($eUser);
			return $run();
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

}
?>
