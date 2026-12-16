<?php
namespace pass;

/**
 * « Noter le règlement » de l'échéancier d'un abonnement : un seul, sur la première échéance non réglée, en retard ou
 * à venir, et il ouvre le panneau de règlement de la vente sur une ligne neuve à Payé (`selling/sale:updatePayment`
 * avec `new`). Sans `new`, le panneau reste celui de tous ses autres appelants. Le champ « Règlement » rendu de
 * nouveau par `pass/pass:payments` sait s'il sert l'ajout de plusieurs abonnés.
 *
 * Le rendu n'est lu que pour ce qui se suit ou se poste : l'adresse du lien, et l'état et le montant de chaque ligne
 * du formulaire des règlements.
 *
 * Lancement : dev/test package=pass file=PaymentNote
 */
class PaymentNoteTest extends PassFixtureTest {

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		// Le lien et le panneau demandent qui écrit dans les ventes de la structure
		$this->eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select('id')->whereEmail(\structure\FixtureLib::AUTHOR)->get());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	public function testNoteOnUpcoming(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$ePass = $this->getPass($ePass);

		$this->assertTrue($ePass['cPayment'][1]['paid'], 'prémisse : la 1re échéance est réglée');
		$this->assertFalse($ePass['cPayment'][2]['late'], 'prémisse : la 2e est à venir');

		$this->assertEquals([0, 1, 0], $this->countNotes($ePass), 'le lien est sur la 2e échéance, à venir');

	}

	public function testSingleNote(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3]);
		$cPayment = PaymentLib::getByPass($ePass);

		$this->setClock(date('Y-m-d', strtotime($cPayment[2]['dueAt'].' + 1 day')));

		$ePass = $this->getPass($ePass);

		$this->assertTrue($ePass['cPayment'][1]['late'] and $ePass['cPayment'][2]['late'], 'prémisse : deux échéances en retard');
		$this->assertFalse($ePass['cPayment'][3]['late'], 'prémisse : la 3e à venir');

		$this->assertEquals([1, 0, 0], $this->countNotes($ePass), 'un seul lien, sur la première échéance non réglée');

		$rows = $this->getRows($ePass);
		$this->assertTrue(str_contains($rows[1], 'pass/payment:doRemind'), 'la 2e échéance en retard garde sa relance');
		$this->assertFalse(str_contains($rows[2], 'pass/payment:doRemind'), 'la 3e, à venir, n\'a pas de relance');

	}

	public function testPanelNewWithoutPayment(): void {

		$eSale = \selling\SaleLib::getById($this->subscribe($this->createOffer(), ['payments' => 3])['sale']['id']);

		$this->assertEquals([[\payment\Payment::PAID, '10.00']], $this->getLines($eSale, TRUE), 'la ligne unique s\'ouvre à Payé, au montant de la 1re échéance');
		$this->assertEquals([[\payment\Payment::NOT_PAID, '10.00']], $this->getLines($eSale, FALSE), 'sans new, elle reste à Non payé');

	}

	public function testPanelNewAfterPayment(): void {

		$eSale = \selling\SaleLib::getById($this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()))['sale']['id']);

		$this->assertEquals([[NULL, '10'], [\payment\Payment::PAID, '10.00']], $this->getLines($eSale, TRUE), 'la ligne neuve à Payé suit le règlement noté, au montant de la 2e échéance');
		$this->assertEquals([[NULL, '10']], $this->getLines($eSale, FALSE), 'sans new, le panneau n\'a que le règlement noté');

	}

	// Ouvert par « Noter le règlement », le panneau reçoit l'échéance qu'il note, dont il tire son titre ; ouvert
	// d'ailleurs, il garde celui de la vente
	public function testPanelNamesThePayment(): void {

		$ePass = $this->subscribe($this->createOffer(), ['payments' => 3] + $this->getPaid(\Clock::date()));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$ePayment = PaymentLib::getByPass($ePass)[2];

		$ePassPayment = $this->getPanelData($eSale, TRUE)->ePassPayment;

		$this->assertEquals([2, $ePayment['dueAt'], 10.0, 10.0], [$ePassPayment['position'], $ePassPayment['dueAt'], $ePassPayment['amount'], $ePassPayment['amountLeft']], 'le panneau note la 2e échéance, la première non réglée');
		$this->assertTrue($this->getPanelData($eSale, FALSE)->ePassPayment->empty(), 'sans new, le panneau est celui de la vente');

		// « Ne sera pas payée » marque la vente entière et laisse l'échéancier dû : le panneau d'une échéance ne poste pas
		// vers cette route, celui de la vente si
		$eSaleNew = \selling\SaleLib::getById($this->subscribe($this->createOffer(['name' => 'Panier sans règlement']), ['payments' => 3], $this->getCustomerOther())['sale']['id']);

		$getPanel = function(bool $new) use ($eSaleNew): string {
			$data = $this->getPanelData($eSaleNew, $new);
			return new \selling\SaleUi()->updatePayment($data->e, $data->cInvoiceDeposit, $data->paymentNext, $data->paymentSteps, $data->paymentNew, $data->ePassPayment)->body;
		};

		$this->assertTrue(str_contains($getPanel(FALSE), ':doUpdateNeverPaid'), 'témoin : le panneau de la vente garde le geste');
		$this->assertFalse(str_contains($getPanel(TRUE), ':doUpdateNeverPaid'), 'le panneau de l\'échéance ne le propose pas');

	}

	/**
	 * Un moyen choisi sans règlement (« Choisir » de la fiche, ligne Non payé) : la ligne notée est celle-là, à Payé au
	 * montant de l'échéance. Une ligne neuve après elle ferait poster deux lignes, que l'enregistrement passe toutes deux
	 * à Payé, la Non payé valant le prix entier.
	 */
	public function testPanelNewOnPending(): void {

		$eSale = \selling\SaleLib::getById($this->subscribe($this->createOffer(), ['payments' => 3])['sale']['id']);
		\payment\PaymentTransactionLib::updateNotPaidMethod($eSale, \payment\MethodLib::getById($this->getPaid(\Clock::date())['method']));
		$eSale = \selling\SaleLib::getById($eSale['id']);

		$this->assertEquals([[\payment\Payment::NOT_PAID, '30.00']], $this->getLines($eSale, FALSE), 'prémisse : sans new, la ligne Non payé au prix entier');
		$this->assertEquals([[\payment\Payment::PAID, '10.00']], $this->getLines($eSale, TRUE), 'avec new, cette ligne seule, à Payé, au montant de la 1re échéance');

	}

	/** Les autres appelants du formulaire, sans le paramètre, rendent ce qu'ils rendaient. */
	public function testOtherCallersUnchanged(): void {

		$eSale = \selling\SaleLib::getById($this->subscribe($this->createOffer(), ['payments' => 3])['sale']['id']);
		$data = $this->getPanelData($eSale, FALSE);

		$this->assertFalse($data->paymentNew, 'sans new dans l\'adresse, le panneau ne l\'est pas');

		$this->assertEquals(
			$this->normalize(new \payment\PaymentTransactionUi()->getPaymentForm($data->e, $data->cInvoiceDeposit, $data->paymentNext, $data->paymentSteps)),
			$this->normalize(new \selling\SaleUi()->updatePayment($data->e, $data->cInvoiceDeposit, $data->paymentNext, $data->paymentSteps)->body),
			'le panneau de la vente sans le 5e argument est le formulaire à 4 arguments'
		);

		$this->assertEquals(
			$this->normalize(new \payment\PaymentTransactionUi()->update($data->e, $data->e['cPayment'], $data->e['cPaymentMethod'])),
			$this->normalize(new \payment\PaymentTransactionUi()->update($data->e, $data->e['cPayment'], $data->e['cPaymentMethod'], NULL, [], FALSE)),
			'update() à 3 arguments, comme la caisse SumUp et les tests l\'appellent, n\'ouvre pas de ligne à Payé'
		);

		$this->assertEquals([[\payment\Payment::NOT_PAID, '30.00']], $this->getLinesOf(new \payment\PaymentTransactionUi()->update($data->e, $data->e['cPayment'], $data->e['cPaymentMethod'])), 'à 3 arguments, la ligne unique reste à Non payé, au montant de la vente');

	}

	/**
	 * Réglée en entier, la souscription est facturée et son panneau ne se recharge plus : l'enregistrement ouvre une page.
	 * Ouvert depuis la fiche de l'abonnement (`origin`), il y ramène ; d'ailleurs, il ouvre la vente comme avant.
	 */
	public function testRedirectOrigin(): void {

		$redirect = function(string $origin): array {

			$ePass = $this->subscribe($this->createOffer());
			$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

			$action = $this->runOpen(fn() => $this->runPage('selling/sale', 'doUpdatePaymentCollection', 'POST', [
				'id' => $eSale['id'],
				'origin' => $origin,
				'payment' => ['', ''],
				'method' => [$this->getPaid(\Clock::date())['method'], ''],
				'status' => [\payment\Payment::PAID, ''],
				'amountIncludingVat' => ['30', ''],
				'paidAt' => [\Clock::date(), '']
			]));

			$this->assertEquals(\RedirectAction::class, get_class($action), 'la souscription réglée en entier ouvre une page');

			return [
				new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action),
				PassUi::url($ePass),
				\selling\SaleUi::url($eSale)
			];

		};

		// Le lien de la fiche porte l'origine (`countNotes()`), que le formulaire réémet
		$eSale = \selling\SaleLib::getById($this->subscribe($this->createOffer())['sale']['id']);
		$data = $this->getPanelData($eSale, TRUE);

		$getBefore = $_GET;
		$_GET['origin'] = 'pass';

		try {
			$html = new \selling\SaleUi()->updatePayment($data->e, $data->cInvoiceDeposit, $data->paymentNext, $data->paymentSteps, $data->paymentNew)->body;
		} finally {
			$_GET = $getBefore;
		}

		$this->assertEquals(1, preg_match('/<input[^>]*name="origin"[^>]*value="pass"/', $html), 'le formulaire poste l\'origine du lien');

		[$url, $urlPass] = $redirect('pass');
		$this->assertEquals($urlPass.'?success=selling\\Sale::updatedPayment', $url, 'depuis la fiche de l\'abonnement, la fiche');

		[$url, , $urlSale] = $redirect('');
		$this->assertEquals($urlSale.'?success=selling\\Sale::updatedPayment', $url, 'sans origine, la vente');

	}

	/**
	 * Résilié après une livraison faite et sans rien réglé, l'abonnement est facturé : la finale émise par la résiliation
	 * porte la souscription entière, l'avoir en déduit les livraisons annulées, et l'échéance qui reste dit ce que le
	 * client doit. La vente facturée ne reçoit plus de règlement (`\selling\Sale::acceptUpdatePayment()`) : « Noter le
	 * règlement » ouvre le panneau de la finale, au montant de l'échéance et non au net de la facture, et l'enregistrement
	 * ramène à la fiche, où l'échéance est réglée. Tant que la finale attend sa génération, elle ne reçoit pas de
	 * règlement, et l'échéance n'a pas de geste.
	 */
	public function testNoteOnInvoicedDebt(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL, 'payments' => 3]);

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first();
		$this->assertTrue(DeliveryLib::done($eDelivery), 'prémisse : la 1re livraison est faite');

		$this->assertTrue(PassLib::cancel(new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $eDelivery['id']])), 'prémisse : résilié après la livraison faite');

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$eInvoice = \selling\InvoiceLib::getById($eSale['invoice']['id']);

		$this->assertEquals([\selling\Invoice::FINAL, \selling\Invoice::CONFIRMED], [$eInvoice['profile'], $eInvoice['status']], 'prémisse : la finale émise attend sa génération');

		$ePassRead = $this->getPass($ePass);
		$due = PaymentLib::getDue($ePassRead, $eSale);

		$this->assertTrue($due > 0.0 and $due < $eInvoice['netPriceIncludingVat'], 'prémisse : le dû est sous le net de la finale, l\'avoir en déduit une part');
		$this->assertEquals([0], $this->countNotesBy($ePassRead, 'updatePayment?id='), 'finale en attente de génération : l\'échéance n\'a pas de geste');

		PassFixtureTest::setGenerated($eInvoice);

		$url = '/selling/invoice:updatePayment?id='.$eInvoice['id'].'&new=1&origin=pass';

		$ePassRead = $this->getPass($ePass);
		$this->assertEquals([1], $this->countNotesBy($ePassRead, $url), 'finale générée : l\'échéance ouvre le panneau de la finale');

		$data = $this->getViewData($this->runOpen(fn() => $this->runPage('selling/invoice', 'updatePayment', 'GET', ['id' => $eInvoice['id'], 'new' => 1])));

		$this->assertEquals($due, $data->paymentNext, 'le panneau propose le montant de l\'échéance');
		$this->assertEquals([1, $due], [$data->ePassPayment['position'], $data->ePassPayment['amountLeft']], 'et porte son nom');
		$this->assertEquals([[\payment\Payment::PAID, number_format($due, 2, '.', '')]], $this->getLinesOf(new \selling\InvoiceUi()->updatePayment($data->e, $data->cInvoiceDeposit, $data->paymentNext, $data->paymentNew)->body), 'une ligne à Payé, au montant de l\'échéance');

		$action = $this->runOpen(fn() => $this->runPage('selling/invoice', 'doUpdatePaymentCollection', 'POST', [
			'id' => $eInvoice['id'],
			'origin' => 'pass',
			'payment' => ['', ''],
			'method' => [$this->getPaid(\Clock::date())['method'], ''],
			'status' => [\payment\Payment::PAID, ''],
			'amountIncludingVat' => [(string)$due, ''],
			'paidAt' => [\Clock::date(), '']
		]));

		$this->assertEquals(\RedirectAction::class, get_class($action), 'l\'enregistrement ouvre une page');
		$this->assertEquals(PassUi::url($ePass).'?success=selling\\Invoice::updatedPayment', new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), 'depuis la fiche de l\'abonnement, la fiche');

		$this->assertEquals(1, \payment\Payment::model()->whereSale($eSale)->whereStatus(\payment\Payment::PAID)->count(), 'un seul règlement, sur la vente de la souscription');

		$ePassRead = $this->getPass($ePass);

		$this->assertEquals([TRUE], array_values($ePassRead['cPayment']->getColumn('paid')), 'l\'échéance est réglée');
		$this->assertEquals([0], $this->countNotesBy($ePassRead, 'updatePayment?id='), 'plus rien à noter');

		// L'avoir et le règlement de l'échéance soldent la finale (`\selling\Invoice::acceptUpdatePaymentUnsettled()`)
		$this->assertTrue($this->runOpen(fn() => $this->runPage('selling/invoice', 'updatePayment', 'GET', ['id' => $eInvoice['id'], 'new' => 1])) instanceof \NotExpectedAction, 'rouvert par son adresse, le panneau de la finale soldée se refuse');

	}

	public function testPaymentsCollection(): void {

		$eOffer = $this->createOffer();
		$input = [
			'offer' => $eOffer['id'],
			'startAt' => OfferLib::getStarts($eOffer)[0],
			'price' => $eOffer['price'],
			'payments' => 3,
		];

		// La fonctionnalité Abonnements, que `acceptSubscribe()` exige, comme dans Renew : écrite sans build(),
		// l'interrupteur refusant une structure hors de `PassSetting::STRUCTURES`, refus qui n'est pas le sujet
		$eFeature = \structure\FeatureLib::readByStructure($this->eStructure);
		$eFeature['hasContracts'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasContracts']);

		$action = $this->runOpen(fn() => $this->runPage('pass/pass', 'payments', 'POST', $input + ['collection' => 1]));
		$this->assertTrue($this->getViewData($action)->collection, 'le panneau de plusieurs abonnés le dit à la route');
		$this->assertFalse($this->getViewData($this->runOpen(fn() => $this->runPage('pass/pass', 'payments', 'POST', $input)))->collection, 'celui d\'un abonné, non');

	}

	// Le nombre de liens « Noter le règlement » de chaque échéance, qui ouvrent le panneau à Payé
	private function countNotes(Pass $ePass): array {

		$url = '/selling/sale:updatePayment?id='.$ePass['sale']['id'].'&new=1&origin=pass';

		return array_map(fn(string $row) => substr_count($row, $url), $this->getRows($ePass));

	}

	// Le nombre de rangs d'échéance qui portent `$needle`
	private function countNotesBy(Pass $ePass, string $needle): array {
		return array_map(fn(string $row) => substr_count($row, $needle), $this->getRows($ePass));
	}

	// La fiche lit les échéances complétées par la carte (`PassLib::fillCard()`), avant de les rendre
	private function getRows(Pass $ePass): array {

		PassLib::fillCard($ePass);

		$html = new \ReflectionMethod(PassUi::class, 'getPayments')->invoke(new PassUi(), $ePass, TRUE);

		return array_slice(explode('<div class="util-table-row', $html), 1);

	}

	private function getPass(Pass $ePass): Pass {

		$ePass = PassLib::getById($ePass['id'], Pass::getSelection());
		PassLib::fillPayment($ePass);
		PaymentLib::fill($ePass);

		return $ePass;

	}

	private function getPanelData(\selling\Sale $eSale, bool $new): \stdClass {
		return $this->getViewData($this->runOpen(fn() => $this->runPage('selling/sale', 'updatePayment', 'GET', ['id' => $eSale['id']] + ($new ? ['new' => 1] : []))));
	}

	// Chaque ligne du formulaire des règlements telle qu'elle se poste : son état (NULL sur une ligne close) et son montant
	private function getLines(\selling\Sale $eSale, bool $new): array {

		$data = $this->getPanelData($eSale, $new);

		return $this->getLinesOf(new \selling\SaleUi()->updatePayment($data->e, $data->cInvoiceDeposit, $data->paymentNext, $data->paymentSteps, $data->paymentNew)->body);

	}

	private function getLinesOf(string $html): array {

		// Le gabarit de « Ajouter un autre paiement » porte des noms en [] sans rang
		preg_match_all('/<input[^>]*name="amountIncludingVat\[(\d+)\]"[^>]*>/', $html, $amounts, PREG_SET_ORDER);
		preg_match_all('/<input[^>]*name="status\[(\d+)\]"[^>]*>/', $html, $statuses, PREG_SET_ORDER);

		$value = fn(string $input) => preg_match('/ value="([^"]*)"/', $input, $match) ? $match[1] : '';

		$status = [];

		foreach($statuses as $input) {
			$status[$input[1]] = $value($input[0]);
		}

		$lines = [];

		foreach($amounts as $input) {
			$lines[] = [$status[$input[1]] ?? NULL, $value($input[0])];
		}

		return $lines;

	}

	// Les identifiants de champ changent à chaque rendu
	private function normalize(string $html): string {
		return preg_replace('/field-[0-9a-f]+/', 'field', $html);
	}

}
?>
