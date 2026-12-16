<?php
namespace selling;

/**
 * Ce qui se ferme sur une vente de caisse une fois corrigée (chantier caisse, lot corriger-b) : un second avoir, à la main
 * depuis la vente, le remplacement d'un mode, son ticket, et sa sortie de la caisse. Les mêmes questions à deux connexions
 * sont dans `MarketDeviceCorrectLock`.
 *
 * Lancement : dev/test package=selling file=MarketDeviceCorrectAfter
 */
class MarketDeviceCorrectAfterTest extends MarketDeviceCorrectFixtureTest {

	/** L'origine, relue, et son avoir de poste. */
	protected function correct(Sale $eSaleMarket): array {

		$eSale = $this->receive($eSaleMarket, 1);

		$eSaleCredit = $this->send($eSaleMarket, $this->getCorrection($eSale, 2));

		$this->assertTrue($eSaleCredit->notEmpty() and $eSaleCredit->exists(), 'l\'avoir de poste est reçu');

		return [SaleLib::getById($eSale['id']), SaleLib::getById($eSaleCredit['id'])];

	}

	protected function postCreditNote(Sale $eSale, float $unitPrice, array $input = []): \Action {

		return $this->executePage('doCreditNote', $input + $this->getCreditNoteInput($eSale, $unitPrice) + [
			'id' => $eSale['id'],
		], $this->getAdmin(), 'POST', 'selling/sale');

	}

	/** Les refus que porte l'action d'une route, vides pour toute autre action. */
	protected function getFails(\Action $action): array {

		if($action instanceof \FailAction === FALSE) {
			return [];
		}

		$fw = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

		return array_map(fn(array $line) => $line[1], $fw->get());

	}

	protected function assertRefusedBy(string $fail, \FailWatch $fw, string $label): void {

		$this->assertEquals([$fail], array_map(fn(array $line) => $line[1], $fw->get()), $label);

	}

	public function testManualCreditNoteIsRefusedOnACorrectedSale(): void {

		[$eSaleMarket] = $this->openMarket();

		[$eSale] = $this->correct($eSaleMarket);

		$this->assertFalse($eSale->acceptCreditNote(), 'la vente corrigée ne propose plus d\'avoir');

		$action = $this->postCreditNote($eSale, 3.0);

		$this->assertFalse($action instanceof \RedirectAction, 'la route refuse');
		$this->assertEquals(1, Sale::model()->whereDuplicateOf($eSale)->count(), 'aucun second avoir');

	}

	/** Une vente de caisse ne prend qu'un avoir, même partiel (décidé le 2026-11-06). */
	public function testManualCreditNoteIsUnique(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$action = $this->postCreditNote($eSale, 1.0);

		$this->assertEquals([], $this->getFails($action), 'l\'avoir partiel passe');

		$action = $this->postCreditNote(SaleLib::getById($eSale['id']), 1.0);

		$this->assertFalse($action instanceof \RedirectAction, 'le second avoir est refusé');
		$this->assertEquals(1, Sale::model()->whereDuplicateOf($eSale)->count(), 'un seul avoir');

	}

	/** Deux avoirs partiels construits ensemble : le second, écrit après le premier, est refusé par la garde relue sous verrou. */
	public function testSecondPartialCreditNoteIsRefusedUnderLock(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$fw = new \FailWatch();

		$eSaleFirst = SaleLib::buildCreditNote($eSale, $this->getCreditNoteInput($eSale, 1.0));
		$eSaleSecond = SaleLib::buildCreditNote($eSale, $this->getCreditNoteInput($eSale, 1.0));

		$this->assertTrue($fw->ok(), 'les deux avoirs se construisent');

		SaleLib::creditNote($eSaleFirst);
		SaleLib::creditNote($eSaleSecond);

		$this->assertRefusedBy('Sale::creditNote.exists', $fw, 'la garde sous verrou refuse le second');
		$this->assertEquals(1, Sale::model()->whereDuplicateOf($eSale)->count(), 'un seul avoir');

	}

	/** Un avoir annulé n'a rien rendu : il ne couvre rien. */
	public function testCanceledCreditNoteDoesNotCover(): void {

		[$eSaleMarket] = $this->openMarket();

		[$eSale, $eSaleCredit] = $this->correct($eSaleMarket);

		// Sans le Lib : seul compte l'état d'un avoir annulé, et build() n'aurait rien à y vérifier
		Sale::model()->update($eSaleCredit, ['preparationStatus' => Sale::CANCELED]);

		$this->assertFalse(SaleLib::hasCreditNote($eSale), 'la vente n\'a plus d\'avoir');

		$action = $this->postCreditNote($eSale, 3.0);

		$this->assertEquals([], $this->getFails($action), 'l\'avoir passe');

	}

	/** Un duplicata porte aussi `duplicateOf`, mais il ne rend rien. */
	public function testDuplicateIsNotACreditNote(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);
		$eSaleOther = $this->receive($eSaleMarket, 2);

		// Sans le Lib : seul compte le lien d'une vente à total positif, et build() n'a rien à y vérifier
		Sale::model()->update($eSaleOther, ['duplicateOf' => $eSale]);

		$this->assertFalse(SaleLib::hasCreditNote($eSale));

	}

	/** Une vente hors caisse garde ses avoirs libres : la règle ne vaut que pour la caisse. */
	public function testOrdinarySaleIsNotConcerned(): void {

		[$eSaleMarket] = $this->openMarket();

		[$eSale] = $this->correct($eSaleMarket);

		// Sans le Lib : la vente sort de la caisse sans son geste, qui refuse une vente livrée ; build() n'a rien à y dire
		Sale::model()->update($eSale, ['profile' => Sale::SALE, 'marketParent' => new Sale(), 'customer' => $this->createCustomerIndividual()]);

		$action = $this->postCreditNote(SaleLib::getById($eSale['id']), 3.0, ['preparationStatus' => Sale::DELIVERED]);

		$this->assertEquals([], $this->getFails($action), 'l\'avoir passe');

	}

	public function testReplaceMethodIsClosedOnTheOriginAndOnItsCorrection(): void {

		[$eSaleMarket] = $this->openMarket();

		[$eSale, $eSaleCredit] = $this->correct($eSaleMarket);

		$eMethodCash = $this->getMethodByFqn(\payment\MethodLib::CASH);
		$eMethodCheck = $this->getMethodByFqn(\payment\MethodLib::CHECK);

		foreach(['l\'origine' => $eSale, 'l\'avoir' => $eSaleCredit] as $label => $eSaleReplaced) {

			$ePayment = \payment\PaymentTransactionLib::getAll($eSaleReplaced)->first();

			$fw = new \FailWatch();

			$replaced = \payment\PaymentMarketLib::replaceMethod($eSaleReplaced, $ePayment, $eMethodCash, $eMethodCheck, \Clock::date().' 10:00:00', $this->getAdmin(), new MarketDevice());

			$this->assertFalse($replaced, $label.' garde son mode');
			$this->assertRefusedBy('Payment::method.replaceClosed', $fw, $label);
			$this->assertEquals($eMethodCash['id'], \payment\Payment::model()->whereId($ePayment)->getValue('method')['id'], $label.' n\'a pas changé en base');

		}

	}

	/** Un avoir manuel ferme aussi le remplacement : `whereCreditNote()` ne regarde pas d'où vient l'avoir. */
	public function testReplaceMethodIsClosedByAManualCreditNote(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$this->assertEquals([], $this->getFails($this->postCreditNote($eSale, 1.0)), 'l\'avoir manuel passe');

		$fw = new \FailWatch();

		$replaced = \payment\PaymentMarketLib::replaceMethod($eSale, \payment\PaymentTransactionLib::getAll($eSale)->first(), $this->getMethodByFqn(\payment\MethodLib::CASH), $this->getMethodByFqn(\payment\MethodLib::CHECK), \Clock::date().' 10:00:00', $this->getAdmin(), new MarketDevice());

		$this->assertFalse($replaced, 'le mode reste');
		$this->assertRefusedBy('Payment::method.replaceClosed', $fw, 'avoir manuel');

	}

	public function testDissociateIsRefusedOnTheOriginAndOnItsCorrection(): void {

		[$eSaleMarket] = $this->openMarket();

		[$eSale, $eSaleCredit] = $this->correct($eSaleMarket);

		foreach(['l\'origine' => $eSale, 'l\'avoir' => $eSaleCredit] as $label => $eSaleDissociated) {

			$fw = new \FailWatch();

			$this->assertFalse(MarketLib::dissociateMarketSale($eSaleDissociated), $label.' reste dans la caisse');
			$this->assertRefusedBy('Sale::market.status', $fw, $label);

		}

	}

	/** L'acte de `doTicket` sur une vente corrigée : l'appareil l'oublie, et la vente ne se ferme pas. */
	public function testTicketActIsRefusedOnACorrectedSale(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		[$eSale] = $this->correct($eSaleMarket);

		$fw = new \FailWatch();

		$taken = MarketLib::ticketFromMarketDevice($eSaleMarket, [
			'key' => self::KEY,
			'sequence' => $eSale['marketSequence'],
			'ticketSeal' => MarketDeviceLib::sealTicket($this->getSecret(self::KEY), $eMarketDevice, $eSale['marketSequence']),
		], $this->getAdmin());

		$this->assertFalse($taken, 'l\'acte n\'est pas pris');
		$this->assertEquals('refused', MarketDeviceLib::getTicketVerdict($fw, $taken), 'l\'appareil l\'oublie');
		$this->assertRefusedBy('Sale::marketCorrected', $fw, 'le refus dit pourquoi');
		$this->assertFalse(Sale::model()->whereId($eSale)->getValue('closed'), 'la vente ne se ferme pas');

	}

	/** L'acte joint à un envoi ne change pas `received` : il rend FALSE sans poser de fail, doTicket répondra. */
	public function testTicketJoinedToASendPosesNoFail(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		[$eSale] = $this->correct($eSaleMarket);

		$fw = new \FailWatch();

		$ticket = MarketLib::ticketFromMarketDeviceSent($eSale, 'received', $eMarketDevice, [
			'ticketSeal' => MarketDeviceLib::sealTicket($this->getSecret(self::KEY), $eMarketDevice, $eSale['marketSequence']),
		]);

		$this->assertFalse($ticket, 'l\'acte n\'est pas appliqué');
		$this->assertTrue($fw->ok(), 'aucun fail ne change le verdict de la vente : '.json_encode($fw->get()));
		$this->assertFalse(Sale::model()->whereId($eSale)->getValue('closed'), 'la vente ne se ferme pas');

	}

	public function testOnlineTicketIsRefusedOnACorrectedSale(): void {

		[$eSaleMarket] = $this->openMarket();

		[$eSale] = $this->correct($eSaleMarket);

		$action = $this->executePage('doCloseTicket', ['id' => $eSale['id']], $this->getAdmin(), 'POST', 'selling/market');

		$this->assertEquals(['Sale::marketCorrected'], $this->getFails($action), 'la route refuse');
		$this->assertFalse(\session\SessionLib::exists('sellingTicketOriginal-'.$eSale['id']), 'aucun original n\'est promis');
		$this->assertFalse(Sale::model()->whereId($eSale)->getValue('closed'), 'la vente ne se ferme pas');

	}

	/** Un courriel perdu après la fermeture ne ferme pas le ticket : la vente fermée reste à renvoyer, sans se refermer. */
	public function testClosedTicketStaysSendable(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSale = $this->receive($eSaleMarket, 1);

		$fw = new \FailWatch();

		$this->assertTrue(MarketLib::closeTicket($eSale), 'le premier envoi ferme la vente');

		$eSaleClosed = SaleLib::getById($eSale['id']);

		$this->assertTrue($eSaleClosed['closed']);
		$this->assertTrue($eSaleClosed->acceptSendTicket(), 'le geste reste ouvert');
		$this->assertTrue(MarketLib::closeTicket($eSaleClosed), 'le second envoi passe la même porte');
		$this->assertTrue($fw->ok(), 'sans refus');

	}

	/** La porte que `sendTicket()` emprunte après son PDF, le PDF réclamant un navigateur qu'un test n'a pas. */
	public function testCloseTicketClosesOnlyAnUncorrectedSale(): void {

		[$eSaleMarket] = $this->openMarket();

		[$eSale] = $this->correct($eSaleMarket);

		$fw = new \FailWatch();

		$this->assertFalse(MarketLib::closeTicket($eSale), 'refus sur l\'origine');
		$this->assertRefusedBy('Sale::marketCorrected', $fw, 'le refus dit pourquoi');

		$eSaleOther = $this->receive($eSaleMarket, 3);

		$this->assertTrue(MarketLib::closeTicket($eSaleOther), 'une autre vente ferme');
		$this->assertTrue(Sale::model()->whereId($eSaleOther)->getValue('closed'), 'fermée en base');
		$this->assertTrue(MarketLib::closeTicket(SaleLib::getById($eSaleOther['id'])), 'et le geste se rejoue sans erreur');

	}

	public function testCorrectionHasNoTicket(): void {

		[$eSaleMarket] = $this->openMarket();

		[$eSale, $eSaleCredit] = $this->correct($eSaleMarket);

		$this->assertFalse($eSaleCredit->acceptSendTicket(), 'l\'avoir de poste n\'a pas de ticket');
		$this->assertTrue($eSale->acceptSendTicket(), 'l\'origine reste vue comme une vente livrée, c\'est son avoir qui refuse');

		$this->assertTrue($eSaleCredit->isMarketDeviceCorrection());
		$this->assertFalse($eSale->isMarketDeviceCorrection());

	}

}
?>
