<?php
namespace pass;

/**
 * L'avoir des livraisons d'un abonnement cite la facture finale qu'il corrige, « Avoir de la facture {numéro} du {date} »
 * (décidé le 2026-12-10), et attend donc qu'elle ait son numéro (`\selling\InvoiceLib::isWaitingCorrected()`). L'avoir
 * d'acompte garde sa phrase et n'attend rien. Le cas d'un avoir ordinaire est dans `\selling\CreditNoteReferenceTest`.
 *
 * La passe se joue facture par facture (`generateWaitingOne()`) : `generateWaiting()` lirait toutes les factures en
 * attente de la base, et annule la transaction ouverte quand l'une échoue.
 *
 * Lancement : dev/test package=pass file=CreditNoteReference
 */
class CreditNoteReferenceTest extends PassFixtureTest {

	private array $hashes = [];

	public function tearDown(): void {

		// Le PDF d'une facture générée s'écrit dans le stockage, que l'annulation de la transaction ne retire pas
		foreach($this->hashes as $hash) {
			\media\MediaSetting::$mediaDriver->delete(new \media\PdfContentUi()->getBasenameByHash($hash));
		}

		$this->hashes = [];

		parent::tearDown();

	}

	public function testCreditNoteWaitsForItsInvoice(): void {

		foreach([
			'livraison annulée' => fn() => $this->createDeliveryCreditNote(),
			'abonnement résilié' => fn() => $this->createCancelCreditNote(),
		] as $case => $create) {

			[$eInvoice, $eInvoiceCredit] = $create();

			if($this->assertDecorPresent($eInvoice['number'] === NULL and $eInvoice['generation'] === \selling\Invoice::WAITING and $eInvoiceCredit['generation'] === \selling\Invoice::WAITING, $case.' : la finale et l\'avoir attendent la passe') === FALSE) {
				continue;
			}

			$this->assertEquals([], $this->getSentences($eInvoiceCredit), $case.' : aucune phrase sans numéro');

			$eInvoiceCredit = $this->generate($eInvoiceCredit);

			$this->assertEquals([\selling\Invoice::WAITING, \selling\Invoice::CONFIRMED, NULL], [$eInvoiceCredit['generation'], $eInvoiceCredit['status'], $eInvoiceCredit['number']], $case.' : l\'avoir passe son tour');

			$eInvoice = $this->generate($eInvoice);

			$this->assertEquals([\selling\Invoice::SUCCESS, \selling\Invoice::GENERATED], [$eInvoice['generation'], $eInvoice['status']], $case.' : la finale ne l\'attend pas');

			$eInvoiceCredit = $this->generate($eInvoiceCredit);

			$this->assertEquals([\selling\Invoice::SUCCESS, \selling\Invoice::GENERATED], [$eInvoiceCredit['generation'], $eInvoiceCredit['status']], $case.' : l\'avoir est généré au tour suivant');
			$this->assertTrue($eInvoiceCredit['document'] > $eInvoice['document'], $case.' : sous un numéro plus grand');
			$this->assertEquals(['Avoir de la facture '.encode($eInvoice['number']).' du '.\util\DateUi::numeric($eInvoice['date'])], $this->getSentences($eInvoiceCredit), $case.' : et cite la finale');

		}

	}

	// Une finale qui échoue après son numéro, par son PDF ou son XML, ne retient plus l'avoir
	public function testInvoiceFailedAfterItsNumber(): void {

		[$eInvoice, $eInvoiceCredit] = $this->createDeliveryCreditNote();

		$this->assertTrue(\selling\InvoiceLib::isWaitingCorrected($eInvoiceCredit), 'sans numéro, l\'avoir attend');
		$this->assertFalse(\selling\InvoiceLib::isWaitingCorrected($eInvoice), 'la finale n\'attend rien');

		\selling\InvoiceLib::associateDocument($eInvoice);

		$this->assertEquals(\selling\Invoice::WAITING, $this->load($eInvoice)['generation'], 'témoin : la finale n\'est pas générée');
		$this->assertFalse(\selling\InvoiceLib::isWaitingCorrected($this->load($eInvoiceCredit)), 'numérotée, l\'avoir part');

	}

	// Un avoir dont aucune facture n'est connue ne reste pas en attente d'un numéro qui ne viendra pas
	public function testCreditNoteWithoutInvoice(): void {

		[$eInvoice, $eInvoiceCredit] = $this->createDeliveryCreditNote();

		// Aucun geste ne retire la finale d'un abonnement de sa vente : l'état se pose par le modèle
		\selling\Sale::model()
			->whereInvoice($eInvoice)
			->update(['invoice' => new \selling\Invoice()]);

		$this->assertTrue(\selling\InvoiceLib::getCorrectedByCreditNote($eInvoiceCredit)->empty(), 'témoin : aucune facture connue');
		$this->assertEquals(\selling\Invoice::GENERATED, $this->generate($eInvoiceCredit)['status'], 'l\'avoir est généré');
		$this->assertEquals([], $this->getSentences($eInvoiceCredit), 'sans phrase');

	}

	/**
	 * Une génération arrêtée depuis plus d'une heure remet la finale en attente sans que rien ne le montre, et l'avoir attend
	 * avec elle : la passe le signale, une fois.
	 */
	public function testStoppedGenerationIsReported(): void {

		[$eInvoice] = $this->createDeliveryCreditNote();

		if($this->assertDecorPresent(\selling\Invoice::model()->whereGeneration(\selling\Invoice::PROCESSING)->count() === 0, 'aucune autre facture en cours de génération') === FALSE) {
			return;
		}

		// L'état que laisse un processus arrêté après `generate()`
		\selling\Invoice::model()->update($eInvoice, [
			'generation' => \selling\Invoice::PROCESSING,
			'generationAt' => new \Sql('NOW() - INTERVAL 2 HOUR'),
		]);

		$errors = [];

		set_error_handler(function(int $code, string $message) use(&$errors, $eInvoice): bool {
			$errors[] = [$code, str_contains($message, '#'.$eInvoice['id'].' ')];
			return TRUE;
		});

		try {
			\selling\InvoiceLib::generateFail();
			\selling\InvoiceLib::generateFail();
		} finally {
			restore_error_handler();
		}

		$this->assertEquals(\selling\Invoice::WAITING, $this->load($eInvoice)['generation'], 'remise en attente');
		$this->assertEquals([[E_USER_WARNING, TRUE]], $errors, 'un seul message, qui nomme la facture');

	}

	// L'avoir d'acompte : son acompte est déjà numéroté, et sa phrase ne change pas
	public function testDepositCreditNote(): void {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL, 'payments' => 2] + $this->getPaid(\Clock::date()));

		$eInvoiceDeposit = \selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereDepositSale($ePass['sale'])
			->get();

		if($this->assertDecorPresent($eInvoiceDeposit->notEmpty(), 'la facture d\'acompte de la première échéance') === FALSE) {
			return;
		}

		$this->assertTrue(PassLib::cancelPayment($ePass, $eInvoiceDeposit['depositPayment'], NULL), 'le règlement annulé');

		$eInvoiceCredit = \selling\Invoice::model()
			->select(\selling\Invoice::getSelection())
			->whereCreditNoteOf($eInvoiceDeposit)
			->get();

		$this->assertFalse(\selling\InvoiceLib::isWaitingCorrected($eInvoiceCredit), 'il n\'attend rien');
		$this->assertEquals(
			[s("Avoir de la facture d'acompte {number} du {date}", ['number' => encode($eInvoiceDeposit['number']), 'date' => \util\DateUi::numeric($eInvoiceDeposit['date'])])],
			$this->getSentences($eInvoiceCredit),
			'sa phrase, une seule fois'
		);

	}

	/**
	 * La finale d'un abonnement réglé en une fois et l'avoir de sa troisième livraison annulée.
	 *
	 * @return array{\selling\Invoice, \selling\Invoice}
	 */
	private function createDeliveryCreditNote(): array {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$getDelivery = fn(int $position) => $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();

		$this->assertTrue(DeliveryLib::done($getDelivery(1)), 'une livraison faite');
		$this->assertTrue(DeliveryLib::cancel($getDelivery(3)), 'une livraison annulée');

		return $this->getInvoices($ePass);

	}

	/**
	 * La finale et l'avoir d'un abonnement réglé en une fois, résilié après une livraison.
	 *
	 * @return array{\selling\Invoice, \selling\Invoice}
	 */
	private function createCancelCreditNote(): array {

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$eDelivery = $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first();

		$this->assertTrue(DeliveryLib::done($eDelivery), 'une livraison faite');
		$this->assertTrue(PassLib::cancel(new Pass([
			'id' => $ePass['id'],
			'canceledReason' => 'Déménagement',
			'cancelEnd' => $eDelivery['id'],
		])), 'résilié');

		return $this->getInvoices($ePass);

	}

	private function getInvoices(Pass $ePass): array {

		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);
		$eSaleCredit = \selling\Sale::model()
			->select(['id', 'invoice'])
			->whereDuplicateOf($eSale)
			->get();

		return [$this->load($eSale['invoice']), $this->load($eSaleCredit['invoice'])];

	}

	private function load(\selling\Invoice $eInvoice): \selling\Invoice {
		return \selling\InvoiceLib::getById($eInvoice['id'], \selling\Invoice::getSelection());
	}

	// Le tour de la facture dans la passe, puis la facture relue
	private function generate(\selling\Invoice $eInvoice): \selling\Invoice {

		\selling\InvoiceLib::generateWaitingOne($eInvoice);

		$eInvoice = $this->load($eInvoice);

		if($eInvoice['content']->notEmpty()) {
			$this->hashes[] = \selling\PdfContent::model()
				->whereId($eInvoice['content'])
				->getValue('hash');
		}

		return $eInvoice;

	}

	private function getSentences(\selling\Invoice $eInvoice): array {

		$eInvoice = $this->load($eInvoice);

		\selling\SaleLib::fillForInvoice($eInvoice);

		preg_match_all('#<div>(Avoir de la facture [^<]*)</div>#', new \selling\PdfUi()->getInvoice($eInvoice, \structure\StructureLib::getById($this->eStructure['id'])), $matches);

		return $matches[1];

	}

}
?>
