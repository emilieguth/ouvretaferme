<?php
namespace preaccounting;

/**
 * La vente de marché dit où en est chaque moyen (chantier virements-marche, lot 3).
 *
 * Le tableau « Modes de règlement » d'un marché clos porte une colonne « Comptabilité » qui dit, mode par
 * mode, ce qui est au cahier de caisse, rapproché en banque, ignoré ou en comptabilité, et ce qui reste
 * avec son geste. La donnée vient de `PaymentMarketLib::getMethodSummary()`, calculée sur les règlements
 * déjà chargés des ventes de caisse ; `split` s'y lit localement et doit dire la même chose que
 * `isMarketSplit()`, la règle que l'export et le rapprochement bancaire appliquent : c'est la condition
 * posée par l'architecte pour accepter une lecture locale (`lot-3/architecte.md`, point 1). Depuis le
 * 23/09/2026, la règle éclate d'office un mode de `MethodLib::BANK` dont le groupé n'est pas traité
 * (« en cas de virement il faut toujours éclater les paiements », recette du lot 1 bis) : le
 * virement du décor est donc éclaté avant tout geste, et redevient entier quand son groupé est pris.
 *
 * Le geste « Importer dans » d'un groupé dont le marché est déjà éclaté sur son mode écrit les ventes de
 * caisse en attente une à une (`SuggestionLib::import()`), et un tel groupé ne s'ignore pas en entier,
 * avec sa propre clé de message (`Cash::ignoreSplitMarket`), distincte de celle du groupé SumUp.
 *
 * Le décor est un marché à deux modes, chèque (le cahier) et virement (la banque), monté dans la
 * transaction de la méthode par `RegisterFixtureTest::createMarket()` ; le rapprochement bancaire suit
 * `build()` puis `ReconciliationLib::create()`, comme `FecSaleMarketBank`. Le cahier relié SumUp est
 * tenu par `cash/test/SumupMarket`.
 *
 * Lancement : dev/test package=preaccounting file=PaymentMarketMethodSummary
 */
class PaymentMarketMethodSummaryTest extends FecFixtureTest {

	const CHECK_FIRST = 12.00;
	const CHECK_SECOND = 8.00;
	const CHECK_THIRD = 6.00;
	const TRANSFER_FIRST = 5.00;
	const TRANSFER_SECOND = 9.00;

	/** Le mode du décor de caisse est le chèque : un cahier peut le recevoir, la banque le rapprocher. */
	protected function getMethod(): \payment\Method {

		return $this->getMethodCheck();

	}

	/** Un marché clos de cinq ventes de caisse, trois par chèque et deux par virement. */
	private function createMixedMarket(): \selling\Sale {

		return $this->createMarket([
			[self::CHECK_FIRST, $this->getMethodCheck()],
			[self::CHECK_SECOND, $this->getMethodCheck()],
			[self::CHECK_THIRD, $this->getMethodCheck()],
			[self::TRANSFER_FIRST, $this->getMethodTransfer()],
			[self::TRANSFER_SECOND, $this->getMethodTransfer()],
		], \Clock::date());

	}

	/** Le résumé tel que la page le demande, relu depuis la base à chaque appel. */
	private function getSummary(\selling\Sale $eSaleMarket, \payment\Method $eMethod): array {

		$eSaleMarket = \selling\SaleLib::getById($eSaleMarket['id']);

		foreach(\payment\PaymentMarketLib::getMethodSummary($eSaleMarket, \selling\SaleLib::getByParent($eSaleMarket)) as $summary) {

			if($summary['ePaymentGroup']['method']->is($eMethod)) {
				return $summary;
			}

		}

		$this->assertFail('le marché du décor n\'a pas de groupé sur le mode '.$eMethod['fqn']);

		return [];

	}

	private function getGroup(\selling\Sale $eSaleMarket, \payment\Method $eMethod): \payment\Payment {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereSale($eSaleMarket)
			->whereMethod($eMethod)
			->get();

	}

	/** Les règlements des ventes de caisse d'un mode, dans l'ordre des montants du décor. */
	private function getSalePayments(\selling\Sale $eSaleMarket, \payment\Method $eMethod): array {

		$cSale = \selling\Sale::model()
			->select('id')
			->whereMarketParent($eSaleMarket)
			->getCollection();

		return \payment\Payment::model()
			->select('id')
			->whereSale('IN', $cSale)
			->whereMethod($eMethod)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->getIds();

	}

	private function reconciliate(int $paymentId): void {

		$ePayment = \payment\PaymentLib::getById($paymentId);

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $ePayment['amountIncludingVat'], 'Encaissement du marché du décor');

		$fw = new \FailWatch();

		$eReconciliation = new \bank\Reconciliation(['source' => \bank\Reconciliation::SALE, 'payment' => $ePayment]);

		$eReconciliation->build(\bank\ReconciliationLib::getPropertiesCreate(), [
			'source' => \bank\Reconciliation::SALE,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $ePayment['method']['id'],
			'amount' => $ePayment['amountIncludingVat'],
		]);

		if($this->assertTrue($fw->ok(), 'le rapprochement du décor passe build()') === FALSE) {
			return;
		}

		\bank\ReconciliationLib::create($eReconciliation);

	}

	/**
	 * Le point d'accord avec l'architecte : `split` lu localement et `isMarketSplit()` disent la même
	 * chose, dans les deux sens, sur le chèque comme sur le virement.
	 */
	private function assertSplit(\selling\Sale $eSaleMarket, \payment\Method $eMethod, bool $expected, string $case): void {

		$eSaleMarket = \selling\SaleLib::getById($eSaleMarket['id']);

		$this->assertEquals($expected, $this->getSummary($eSaleMarket, $eMethod)['split'], $case.' : le résumé dit '.($expected ? 'éclaté' : 'entier'));
		$this->assertEquals($expected, \payment\PaymentMarketLib::isMarketSplit($eSaleMarket, $eMethod), $case.' : isMarketSplit() dit '.($expected ? 'éclaté' : 'entier'));

	}

	/** Le nom du fail que porte une `FailAction`, qu'elle ne rend par aucun accesseur. */
	private function getFailName(\FailAction $action): string {

		return new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

	}

	private function getCell(array $summary, \Collection $cRegister): string {

		$ui = new class extends \selling\SaleUi {
			public function cell(array $summary, \Collection $cRegister, \structure\Structure $eStructure): string {
				return strip_tags($this->getMarketMethodCell($summary, $cRegister, $eStructure));
			}
		};

		return $ui->cell($summary, $cRegister, $this->getStructureFull());

	}

	/** Un marché où rien n'est fait : tout en attente, le chèque entier, le virement éclaté d'office. */
	public function testFreshMarket(): void {

		$eSaleMarket = $this->createMixedMarket();

		$check = $this->getSummary($eSaleMarket, $this->getMethodCheck());

		$this->assertFalse($check['handled'], 'le groupé chèque n\'est pas traité');
		$this->assertTrue($check['handledBy'] === NULL, 'par rien');
		$this->assertFalse($check['isBank'], 'le chèque n\'est pas un mode bancaire');
		$this->assertEquals([0, 0, 0, 0, 3], [$check['imported'], $check['reconciled'], $check['accounted'], $check['ignored'], $check['waiting']], 'ses trois ventes de caisse attendent');
		$this->assertEquals(self::CHECK_FIRST + self::CHECK_SECOND + self::CHECK_THIRD, $check['waitingAmount'], 'pour leur montant');
		$this->assertEquals(3, count($check['payments']), 'et sont listées');
		$this->assertTrue($check['eRegister']->empty(), 'aucun cahier');

		$transfer = $this->getSummary($eSaleMarket, $this->getMethodTransfer());

		$this->assertTrue($transfer['isBank'], 'le virement est un mode bancaire');
		$this->assertEquals([2, self::TRANSFER_FIRST + self::TRANSFER_SECOND], [$transfer['waiting'], $transfer['waitingAmount']], 'ses deux ventes de caisse attendent');

		$this->assertSplit($eSaleMarket, $this->getMethodCheck(), FALSE, 'rien de fait, chèque');
		$this->assertSplit($eSaleMarket, $this->getMethodTransfer(), TRUE, 'rien de fait, virement');

	}

	/**
	 * Un marché qui vient d'être créé ou dupliqué n'a pas encore de vente de caisse : `getByParent()` rend
	 * alors une collection vide, sans les clés de statut, et la page de la vente lisait `delivered` dessus
	 * (devError du 23/09/2026 à 21:59:17 sur un marché dupliqué, et du 24/09 sur un marché créé).
	 */
	public function testMarketWithoutSale(): void {

		$this->setAdminOnline();

		$eSaleMarket = new \selling\Sale([
			'structure' => $this->getStructureFull(),
			'profile' => \selling\Sale::MARKET,
			'customer' => $this->getCustomerCollective(),
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		\selling\SaleLib::fillVat($eSaleMarket);
		\selling\SaleLib::create($eSaleMarket);

		$eSaleMarket = \selling\SaleLib::getById($eSaleMarket['id']);

		$ccSaleMarket = \selling\SaleLib::getByParent($eSaleMarket);

		$this->assertTrue($ccSaleMarket->empty(), 'le marché n\'a aucune vente de caisse');

		// En CLI, un avertissement PHP ne fait pas échouer le cas : il faut le recueillir pour le voir.
		$warnings = [];

		set_error_handler(function(int $code, string $message, string $file, int $line) use(&$warnings): bool {
			$warnings[] = $message.' ('.basename($file).':'.$line.')';
			return TRUE;
		});

		try {
			$summaries = \payment\PaymentMarketLib::getMethodSummary($eSaleMarket, $ccSaleMarket);
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings, 'aucun avertissement PHP · '.implode(' · ', $warnings));
		$this->assertEquals([], $summaries, 'et un résumé vide');

	}

	/** Une vente par virement rapprochée en banque laisse le virement éclaté, et le chèque entier. */
	public function testReconciledInBank(): void {

		$eSaleMarket = $this->createMixedMarket();
		$payments = $this->getSalePayments($eSaleMarket, $this->getMethodTransfer());

		$this->assertSplit($eSaleMarket, $this->getMethodTransfer(), TRUE, 'avant tout rapprochement');

		$this->reconciliate($payments[0]);

		$transfer = $this->getSummary($eSaleMarket, $this->getMethodTransfer());

		$this->assertEquals([1, self::TRANSFER_FIRST], [$transfer['reconciled'], $transfer['reconciledAmount']], 'une vente rapprochée en banque, pour son montant');
		$this->assertEquals([1, self::TRANSFER_SECOND], [$transfer['waiting'], $transfer['waitingAmount']], 'l\'autre attend');
		$this->assertFalse($transfer['handled'], 'le groupé n\'est pas traité pour autant');

		$this->assertSplit($eSaleMarket, $this->getMethodTransfer(), TRUE, 'une rapprochée');
		$this->assertSplit($eSaleMarket, $this->getMethodCheck(), FALSE, 'une rapprochée sur l\'autre mode');

		$this->reconciliate($payments[1]);

		$transfer = $this->getSummary($eSaleMarket, $this->getMethodTransfer());

		$this->assertEquals([2, 0], [$transfer['reconciled'], $transfer['waiting']], 'les deux rapprochées, rien n\'attend');

	}

	/**
	 * Un chèque rapproché en banque éclate le chèque : le cahier reçoit alors les ventes une à une, jamais le
	 * groupé, dont « Importer dans » écrit ce qui reste, une seule fois, et qui ne s'ignore plus en entier.
	 *
	 * Le premier éclatement vient de la banque : sur un marché entier, le cahier ne propose que le groupé
	 * (`getSplitCondition()`), une vente de caisse seule n'y entre pas.
	 */
	public function testImportedAtRegister(): void {

		$eSaleMarket = $this->createMixedMarket();
		$payments = $this->getSalePayments($eSaleMarket, $this->getMethodCheck());
		$ePaymentGroup = $this->getGroup($eSaleMarket, $this->getMethodCheck());

		$eRegister = $this->createRegisterOpen(0.0, $this->getMethodCheck());

		$this->assertTrue(\cash\SuggestionLib::import($eRegister, \cash\Cash::SELL_SALE, $payments[1])->empty(), 'une vente de caisse d\'un marché entier n\'entre pas seule au cahier');

		$this->reconciliate($payments[0]);

		\cash\SuggestionLib::import($eRegister, \cash\Cash::SELL_SALE, $payments[1]);

		$check = $this->getSummary($eSaleMarket, $this->getMethodCheck());

		$this->assertEquals([1, self::CHECK_SECOND], [$check['imported'], $check['importedAmount']], 'une vente au cahier, pour son montant');
		$this->assertEquals([1, self::CHECK_FIRST], [$check['reconciled'], $check['reconciledAmount']], 'une en banque');
		$this->assertEquals([1, self::CHECK_THIRD], [$check['waiting'], $check['waitingAmount']], 'la troisième attend');
		$this->assertEquals($eRegister['id'], $check['eRegister']['id'], 'le cahier est celui de la vente importée');

		$this->assertSplit($eSaleMarket, $this->getMethodCheck(), TRUE, 'une importée');
		$this->assertSplit($eSaleMarket, $this->getMethodTransfer(), TRUE, 'une importée sur l\'autre mode, le virement l\'est d\'office');

		try {

			\cash\SuggestionLib::ignore(\cash\Cash::SELL_SALE, $ePaymentGroup['id']);

			$this->assertFail('le groupé d\'un marché éclaté a été ignoré en entier');

		} catch(\FailAction $action) {
			$this->assertEquals('cash\Cash::ignoreSplitMarket', $this->getFailName($action), 'le refus porte la clé du marché éclaté, pas celle de SumUp');
		}

		$this->assertEquals(\payment\Payment::WAITING, \payment\PaymentLib::getById($ePaymentGroup['id'], ['cashStatus'])['cashStatus'], 'le groupé reste en attente');

		\cash\SuggestionLib::import($eRegister, \cash\Cash::SELL_SALE, $ePaymentGroup['id']);

		$cCash = \cash\Cash::model()
			->select(['payment'])
			->wherePayment('IN', $payments)
			->whereStatus('!=', \cash\Cash::DELETED)
			->getCollection();

		$this->assertEquals([$payments[1], $payments[2]], $cCash->getColumnCollection('payment')->getIds(), 'importer le groupé a écrit la vente qui restait, sans réécrire celle qui y était ni toucher celle de la banque');
		$this->assertEquals(0, \cash\Cash::model()->wherePayment($ePaymentGroup['id'])->whereStatus('!=', \cash\Cash::DELETED)->count(), 'le groupé n\'a pas de ligne');

		$check = $this->getSummary($eSaleMarket, $this->getMethodCheck());

		$this->assertEquals([2, 1, 0], [$check['imported'], $check['reconciled'], $check['waiting']], 'deux au cahier, une en banque, rien n\'attend');
		$this->assertFalse($check['handled'], 'le groupé lui-même n\'est pas au cahier');

	}

	/** Une vente ignorée seule n'éclate rien : le groupé reste entier, et s'ignore. */
	public function testIgnoredAlone(): void {

		$eSaleMarket = $this->createMixedMarket();
		$payments = $this->getSalePayments($eSaleMarket, $this->getMethodCheck());
		$ePaymentGroup = $this->getGroup($eSaleMarket, $this->getMethodCheck());

		\cash\SuggestionLib::ignore(\cash\Cash::SELL_SALE, $payments[0]);

		$check = $this->getSummary($eSaleMarket, $this->getMethodCheck());

		$this->assertEquals([1, 2, self::CHECK_SECOND + self::CHECK_THIRD], [$check['ignored'], $check['waiting'], $check['waitingAmount']], 'une ignorée, les autres attendent');

		$this->assertSplit($eSaleMarket, $this->getMethodCheck(), FALSE, 'une ignorée seule');

		\cash\SuggestionLib::ignore(\cash\Cash::SELL_SALE, $ePaymentGroup['id']);

		$check = $this->getSummary($eSaleMarket, $this->getMethodCheck());

		$this->assertTrue($check['handled'], 'le groupé entier s\'ignore');
		$this->assertEquals(\payment\PaymentMarketLib::HANDLED_IGNORED, $check['handledBy'], 'et le dit');

	}

	/**
	 * « Annuler » sur un groupé ignoré, depuis le marché ou la pastille qui suit l'écart : le mode revient
	 * à ce qu'il était, sauf si le groupé est parti en comptabilité entre-temps.
	 */
	public function testIgnoreCancelled(): void {

		$eSaleMarket = $this->createMixedMarket();
		$payments = $this->getSalePayments($eSaleMarket, $this->getMethodCheck());
		$ePaymentGroup = $this->getGroup($eSaleMarket, $this->getMethodCheck());

		\cash\SuggestionLib::ignore(\cash\Cash::SELL_SALE, $payments[0]);
		\cash\SuggestionLib::cancelIgnore(\cash\Cash::SELL_SALE, $payments[0]);

		$check = $this->getSummary($eSaleMarket, $this->getMethodCheck());

		$this->assertEquals([0, 3], [$check['ignored'], $check['waiting']], 'la vente de caisse ignorée attend de nouveau');

		\cash\SuggestionLib::ignore(\cash\Cash::SELL_SALE, $ePaymentGroup['id']);

		$this->assertEquals(\payment\PaymentMarketLib::HANDLED_IGNORED, $this->getSummary($eSaleMarket, $this->getMethodCheck())['handledBy'], 'le contrôle du contrôle : le groupé est ignoré');

		\cash\SuggestionLib::cancelIgnore(\cash\Cash::SELL_SALE, $ePaymentGroup['id']);

		$check = $this->getSummary($eSaleMarket, $this->getMethodCheck());

		$this->assertFalse($check['handled'], 'le groupé n\'est plus ignoré');
		$this->assertEquals([3, self::CHECK_FIRST + self::CHECK_SECOND + self::CHECK_THIRD], [$check['waiting'], $check['waitingAmount']], 'ses ventes de caisse attendent de nouveau');
		$this->assertEquals(\payment\Payment::WAITING, \payment\PaymentLib::getById($ePaymentGroup['id'], ['cashStatus'])['cashStatus'], 'le groupé est en attente');

		\cash\SuggestionLib::ignore(\cash\Cash::SELL_SALE, $ePaymentGroup['id']);

		// Décor : la marque de l'export des ventes, que seul l'export pose et que build() ne connaît pas
		\payment\Payment::model()->update($ePaymentGroup, ['accountingHash' => 'cancelignoretest0001']);

		\cash\SuggestionLib::cancelIgnore(\cash\Cash::SELL_SALE, $ePaymentGroup['id']);

		$this->assertEquals(\payment\Payment::IGNORED, \payment\PaymentLib::getById($ePaymentGroup['id'], ['cashStatus'])['cashStatus'], 'un groupé parti en comptabilité reste ignoré');

	}

	/**
	 * Le groupé pris en entier : au cahier avec sa ligne et son cahier, ou parti en comptabilité. Le groupé
	 * par virement parti en comptabilité est l'exception de la règle bancaire : pris, il n'éclate plus rien.
	 */
	public function testGroupHandled(): void {

		$eSaleMarket = $this->createMixedMarket();
		$ePaymentGroup = $this->getGroup($eSaleMarket, $this->getMethodCheck());
		$payments = $this->getSalePayments($eSaleMarket, $this->getMethodTransfer());

		$eRegister = $this->createRegisterOpen(0.0, $this->getMethodCheck());

		\cash\SuggestionLib::import($eRegister, \cash\Cash::SELL_SALE, $ePaymentGroup['id']);

		$check = $this->getSummary($eSaleMarket, $this->getMethodCheck());

		$this->assertTrue($check['handled'], 'le groupé entier est au cahier');
		$this->assertEquals(\payment\PaymentMarketLib::HANDLED_CASH, $check['handledBy'], 'par le cahier');
		$this->assertEquals([0, 0], [$check['imported'], $check['waiting']], 'ses ventes de caisse ne comptent plus');
		$this->assertEquals($eRegister['id'], $check['eRegister']['id'], 'et mène au cahier qui l\'a reçu');
		$this->assertEquals(0, \cash\Cash::model()->wherePayment('IN', $this->getSalePayments($eSaleMarket, $this->getMethodCheck()))->whereStatus('!=', \cash\Cash::DELETED)->count(), 'ses ventes de caisse n\'ont pas de ligne');

		$this->assertSplit($eSaleMarket, $this->getMethodTransfer(), TRUE, 'groupé virement encore en attente');

		\payment\PaymentAccountingLib::setImported($this->getGroup($eSaleMarket, $this->getMethodTransfer()), str_repeat('a', 20));
		\payment\PaymentAccountingLib::setImported(\payment\PaymentLib::getById($payments[0]), str_repeat('b', 20));

		$transfer = $this->getSummary($eSaleMarket, $this->getMethodTransfer());

		$this->assertEquals(\payment\PaymentMarketLib::HANDLED_ACCOUNTING, $transfer['handledBy'], 'un groupé parti en comptabilité le dit');
		$this->assertEquals([1, self::TRANSFER_FIRST, 0], [$transfer['accounted'], $transfer['accountedAmount'], $transfer['waiting']], 'une vente en comptabilité est comptée, et rien n\'attend derrière un groupé pris');

		$this->assertSplit($eSaleMarket, $this->getMethodTransfer(), FALSE, 'groupé virement en comptabilité');

	}

	/**
	 * La cellule, sur les formes de la planche (`lot-3/planche.md`) : le marché n°131 tel quel, avec deux
	 * virements rapprochés, le n°117 rapproché en entier, le n°424 pointé en partie, un moyen sans lieu.
	 */
	public function testCell(): void {

		$eRegister = $this->createRegisterOpen(0.0, $this->getMethodCheck());
		$cRegister = new \Collection([$eRegister['id'] => $eRegister]);

		$summary = fn(array $values) => $values + [
			'ePaymentGroup' => new \payment\Payment(['id' => 1, 'method' => $this->getMethodCheck()]),
			'isBank' => FALSE,
			'handled' => FALSE,
			'handledBy' => NULL,
			'split' => FALSE,
			'imported' => 0,
			'importedAmount' => 0.0,
			'reconciled' => 0,
			'reconciledAmount' => 0.0,
			'accounted' => 0,
			'accountedAmount' => 0.0,
			'ignored' => 0,
			'waiting' => 0,
			'waitingAmount' => 0.0,
			'payments' => [],
			'eRegister' => new \cash\Register(),
			'reconciledRegister' => 0,
		];

		$transfer = fn(array $values) => $summary($values + ['ePaymentGroup' => new \payment\Payment(['id' => 2, 'method' => $this->getMethodTransfer()]), 'isBank' => TRUE]);

		$waiting = $this->getCell($transfer(['waiting' => 5, 'waitingAmount' => 58.10]), $cRegister);
		$this->assertTrue(str_contains($waiting, '5 à rapprocher en banque') and str_contains($waiting, '58,10') === FALSE, 'n°131, virement, rien de fait : le reste seul, sans montant ('.$waiting.')');

		$partial = $this->getCell($transfer(['split' => TRUE, 'reconciled' => 2, 'reconciledAmount' => 10.80, 'waiting' => 3, 'waitingAmount' => 47.30]), $cRegister);
		$this->assertTrue(str_contains($partial, '2 rapprochées en banque, 10,80') and str_contains($partial, '3 à rapprocher en banque, 47,30'), 'n°131, deux virements rapprochés : le fait puis le reste avec les montants ('.$partial.')');

		$all = $this->getCell($transfer(['split' => TRUE, 'reconciled' => 1, 'reconciledAmount' => 18.00]), $cRegister);
		$this->assertTrue(str_contains($all, 'Rapproché en banque') and str_contains($all, '18,00') === FALSE, 'n°117, rapproché en entier : le mot seul ('.$all.')');

		$whole = $this->getCell($summary(['handled' => TRUE, 'handledBy' => \payment\PaymentMarketLib::HANDLED_CASH, 'eRegister' => $eRegister]), $cRegister);
		$this->assertTrue(str_contains($whole, 'Cahier n°'.$eRegister['id']) and str_contains($whole, 'Importé'), 'n°131, chèque importé en groupé : le cahier et « Importé » ('.$whole.')');

		$part = $this->getCell($summary(['split' => TRUE, 'imported' => 3, 'importedAmount' => 39.10, 'waiting' => 2, 'waitingAmount' => 51.20, 'eRegister' => $eRegister]), $cRegister);
		$this->assertTrue(str_contains($part, '3 importées, 39,10') and str_contains($part, '2 ventes, 51,20') and str_contains($part, 'à importer dans') and str_contains($part, 'Cahier n°'.$eRegister['id']) and str_contains($part, 'Importer dans') === FALSE, 'n°424, carte pointée en partie : le fait, puis le reste à importer et non le groupé entier ('.$part.')');

		$fresh = $this->getCell($summary(['waiting' => 9, 'waitingAmount' => 214.30]), $cRegister);
		$this->assertTrue(str_starts_with(trim($fresh), 'Importer dans') and str_contains($fresh, 'Cahier n°'.$eRegister['id']), 'chèque, rien de fait, un cahier : le geste d\'aujourd\'hui ('.$fresh.')');

		$done = $this->getCell($summary(['split' => TRUE, 'imported' => 2, 'importedAmount' => 20.00, 'eRegister' => $eRegister]), $cRegister);
		$this->assertTrue(str_starts_with(trim($done), 'Cahier n°'.$eRegister['id']) and str_contains($done, '2 importées, 20,00'), 'tout importé une à une : le cahier devant le fait ('.$done.')');

		$ignored = $this->getCell($summary(['ignored' => 1, 'waiting' => 1, 'waitingAmount' => 8.00]), $cRegister);
		$this->assertTrue(str_contains($ignored, '1 ignorée') and str_contains($ignored, 'Importer dans'), 'une ignorée : dite en passant, le reste garde son geste ('.$ignored.')');

		$none = $this->getCell($summary(['waiting' => 1, 'waitingAmount' => 5.00]), new \Collection());
		$this->assertEquals('-', $none, 'un moyen sans cahier ni banque : le tiret');

		$nothing = $this->getCell($summary([]), $cRegister);
		$this->assertEquals('', $nothing, 'un cahier, rien à faire ni de fait : rien');

		$bank = $this->getCell($summary(['handled' => TRUE, 'handledBy' => \payment\PaymentMarketLib::HANDLED_BANK]), $cRegister);
		$this->assertTrue(str_contains($bank, 'Rapproché en banque'), 'groupé rapproché en entier ('.$bank.')');

		$accounting = $this->getCell($summary(['handled' => TRUE, 'handledBy' => \payment\PaymentMarketLib::HANDLED_ACCOUNTING]), $cRegister);
		$this->assertTrue(str_contains($accounting, 'En comptabilité'), 'groupé parti en comptabilité ('.$accounting.')');

	}

}
?>
