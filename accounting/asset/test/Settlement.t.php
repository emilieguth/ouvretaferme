<?php
namespace asset;

/**
 * La bascule de la TVA d'une cession au règlement de la créance (chantier cession-immo, lot L1b, plan
 * du 08/10/2026). Vendue à l'engagement par une structure dont la TVA est exigible sur les
 * encaissements, la cession porte sa TVA au 44588 (lot L1). Chaque règlement du 462, saisi à
 * l'affectation d'une opération bancaire, en bascule la part réglée au 44571, et le lien SETTLEMENT
 * relie le 462 et les deux lignes de bascule à la fiche.
 *
 * Montants posés à la main : 500 € HT à 20 % font 100 € de TVA et 600 € TTC. Trois règlements de
 * 200 € basculent 200 / 600 × 100 = 33,33, puis 33,33, et le dernier prend ce qui reste, 33,34.
 *
 * Les cas rejouent l'action `bank/cashflow:doAllocate` dans son ordre (`prepareOperations()` puis
 * `AssetLib::writeVatFlip()`, quand rien n'a échoué) : la page n'est pas appelable d'ici.
 *
 * Décor : F1, à l'engagement, assujettie, exercice 2026 ouvert, son plan portant le 462 ; la TVA
 * exigible sur les encaissements, posée par chaque cas (`SaleFixtureTest::setVatChargeability()`).
 *
 * Lancement : dev/test package=asset file=Settlement
 */
class SettlementTest extends SaleFixtureTest {

	private const AMOUNT_SOLD = '500';
	private const SETTLEMENT_DATE = '2026-07-15';
	private const SALE_DATE_2027 = '2027-03-01';
	private const SETTLEMENT_DATE_2027 = '2027-04-15';

	private \bank\BankAccount $eBankAccount;

	public function setUp(): void {

		parent::setUp();

		$this->eBankAccount = new \bank\BankAccount();
		$this->setVatChargeability(\structure\Configuration::CASH);

		$_POST = [];

	}

	public function tearDown(): void {

		$_POST = [];

		parent::tearDown();

	}

	// ----- Les cessions proposées -----

	public function testSingleSaleIsProposedAndPrefilled(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->eThirdParty();
		$eAsset = $this->sell($eThirdParty);

		$cAsset = AssetLib::getSettleable($eThirdParty);

		$this->assertEquals([$eAsset['id']], $cAsset->getIds(), 'la cession de l\'acquéreur est proposée');
		$this->assertEquals([600.0, 600.0, 100.0, self::VAT_RATE], [$cAsset->first()['amountIncludingVat'], $cAsset->first()['amountLeft'], $cAsset->first()['vatLeft'], (float)$cAsset->first()['vatRate']], 'avec son prix TTC, tout à régler, toute sa TVA à basculer, au taux du 757');

		$html = $this->renderAssetField($cAsset);

		$this->assertTrue(str_contains($html, 'data-settlement'), 'le champ de la ligne 462 est celui du règlement');
		$this->assertEquals(1, preg_match('/<input[^>]*name="asset\[0\]"[^>]*value="'.$eAsset['id'].'"/', $html), 'une seule cession ouverte : le champ arrive rempli, et la poste');

	}

	public function testTwoSalesAreListedWithoutPrefill(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->eThirdParty();
		$eAssetFirst = $this->sell($eThirdParty, ['description' => 'Tracteur vendu A']);
		$eAssetSecond = $this->sell($eThirdParty, ['description' => 'Tracteur vendu B']);

		$cAsset = AssetLib::getSettleable($eThirdParty);

		$this->assertEquals([$eAssetFirst['id'], $eAssetSecond['id']], array_values(array_intersect([$eAssetFirst['id'], $eAssetSecond['id']], $cAsset->getIds())), 'les deux cessions sont proposées');
		$this->assertEquals(2, $cAsset->count(), 'et elles seules');

		$html = $this->renderAssetField($cAsset);

		$this->assertEquals(0, preg_match('/<input[^>]*name="asset\[0\]"/', $html), 'deux cessions : le champ reste à choisir');

	}

	public function testWithoutThirdPartyListsEverySale(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eAssetFirst = $this->sell($this->eThirdParty());
		$eAssetSecond = $this->sell($this->eThirdParty());

		$ids = AssetLib::getSettleable(new \thirdParty\ThirdParty())->getIds();

		$this->assertTrue(in_array($eAssetFirst['id'], $ids) and in_array($eAssetSecond['id'], $ids), 'sans tiers, les cessions de tous les acquéreurs');

	}

	public function testDebitChargeabilityHasNothingToFlip(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$this->setVatChargeability(\structure\Configuration::DEBIT);

		$eThirdParty = $this->eThirdParty();
		$this->sell($eThirdParty);

		$this->assertEquals(0, AssetLib::getSettleable($eThirdParty)->count(), 'sur les débits, la TVA de la vente est déjà au 44571 : rien n\'attend');

	}

	// ----- La bascule -----

	public function testPartialSettlementsSplitTheVat(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->eThirdParty();
		$eAsset = $this->sell($eThirdParty);

		$expected = [33.33, 33.33, 33.34];

		foreach($expected as $round => $vat) {

			$input = $this->getAllocationInput($this->createSettlementCashflow(200.0), $eThirdParty, $eAsset, 200.0);

			$cAssetPreview = AssetLib::getVatFlipsFromInput($input);

			[$fw, $hash] = $this->allocate($input);

			$this->assertTrue($fw->ok(), 'règlement '.($round + 1).' : l\'affectation passe');

			$this->assertEquals([
				['44588', \journal\Operation::DEBIT, $vat],
				['44571', \journal\Operation::CREDIT, $vat],
			], $this->flatten($this->getFlipOperations($hash)), 'règlement '.($round + 1).' : la bascule au prorata, le dernier prend le reste');

			$this->assertEquals(
				$this->flatten($cAssetPreview[$eAsset['id']]['cOperationFlip']),
				$this->flatten($this->getFlipOperations($hash)),
				'règlement '.($round + 1).' : le tableau du panneau est la bascule écrite'
			);

			$this->assertEquals(3, $this->getSettlementLinks($hash, $eAsset)->count(), 'règlement '.($round + 1).' : le 462 et les deux lignes de bascule sont rattachés à la fiche');

		}

		$this->assertEquals(0, AssetLib::getSettleable($eThirdParty)->count(), 'la créance soldée, la cession n\'est plus proposée');

	}

	/**
	 * Le journal de l'opération bancaire est facultatif : la bascule s'écrit aussi sans lui, hors journal
	 * comme la ligne qu'elle accompagne.
	 */
	public function testFlipWithoutJournal(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->eThirdParty();
		$eAsset = $this->sell($eThirdParty);

		$input = $this->getAllocationInput($this->createSettlementCashflow(600.0), $eThirdParty, $eAsset, 600.0);

		// Un avertissement ne fait pas échouer la suite, et c'est lui qui casse la réponse ajax de l'affectation
		$warnings = [];
		set_error_handler(function(int $errno, string $message) use(&$warnings) {
			$warnings[] = $message;
			return TRUE;
		});

		try {
			[$fw, $hash] = $this->allocate($input, hasJournal: FALSE);
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings, 'l\'affectation sans journal ne lève aucun avertissement');
		$this->assertTrue($fw->ok(), 'l\'affectation sans journal passe');
		$this->assertEquals([
			['44588', \journal\Operation::DEBIT, 100.0],
			['44571', \journal\Operation::CREDIT, 100.0],
		], $this->flatten($this->getFlipOperations($hash)), 'la bascule s\'écrit sans journal');

	}

	public function testFlipLinesFollowTheSettlement(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->eThirdParty();
		$eAsset = $this->sell($eThirdParty);
		$eCashflow = $this->createSettlementCashflow(600.0);

		[$fw, $hash] = $this->allocate($this->getAllocationInput($eCashflow, $eThirdParty, $eAsset, 600.0));

		$this->assertTrue($fw->ok(), 'l\'affectation passe');

		$cOperation = $this->getFlipOperations($hash);

		foreach($cOperation as $eOperation) {
			$this->assertEquals([self::SETTLEMENT_DATE, $eThirdParty['id'], 'VIR ACQUEREUR', self::VAT_RATE, \journal\Operation::VAT_STD_COLLECTED, TRUE], [$eOperation['date'], $eOperation['thirdParty']['id'], $eOperation['description'], (float)$eOperation['vatRate'], $eOperation['vatRule'], $eOperation['operation']->empty()], 'chaque ligne de bascule a la date, le tiers et le libellé du règlement, le taux de la vente, et aucune écriture liée');
		}

		$this->assertEquals(
			$cOperation->count(),
			\journal\OperationCashflow::model()->whereOperation('IN', $cOperation->getIds())->whereCashflow($eCashflow)->whereHash($hash)->count(),
			'et chacune est rattachée à l\'opération bancaire, par le hash de la pièce'
		);

	}

	public function testOverpaymentIsCapped(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->eThirdParty();
		$eAsset = $this->sell($eThirdParty);

		[$fw, $hash] = $this->allocate($this->getAllocationInput($this->createSettlementCashflow(700.0), $eThirdParty, $eAsset, 700.0));

		$this->assertTrue($fw->ok(), 'un règlement supérieur au reste passe');
		$this->assertEquals([
			['44588', \journal\Operation::DEBIT, 100.0],
			['44571', \journal\Operation::CREDIT, 100.0],
		], $this->flatten($this->getFlipOperations($hash)), 'la bascule s\'arrête à la TVA de la vente');

	}

	/** 599,99 € basculent déjà 100,00 à l'arrondi : le centime qui reste à régler garde la cession proposée. */
	public function testLastCentStaysSettleable(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->eThirdParty();
		$eAsset = $this->sell($eThirdParty);

		[$fw, $hash] = $this->allocate($this->getAllocationInput($this->createSettlementCashflow(599.99), $eThirdParty, $eAsset, 599.99));

		$this->assertTrue($fw->ok(), 'le premier règlement passe');
		$this->assertEquals([
			['44588', \journal\Operation::DEBIT, 100.0],
			['44571', \journal\Operation::CREDIT, 100.0],
		], $this->flatten($this->getFlipOperations($hash)), 'l\'arrondi bascule toute la TVA');

		$cAsset = AssetLib::getSettleable($eThirdParty);

		$this->assertEquals([$eAsset['id']], $cAsset->getIds(), 'la cession reste proposée');
		$this->assertEquals([0.01, 0.0], [$cAsset->first()['amountLeft'], $cAsset->first()['vatLeft']], 'pour son dernier centime, sans TVA à basculer');

		[$fw, $hash] = $this->allocate($this->getAllocationInput($this->createSettlementCashflow(0.01), $eThirdParty, $eAsset, 0.01));

		$this->assertTrue($fw->ok(), 'le centime se règle');
		$this->assertEquals(0, $this->getFlipOperations($hash)->count(), 'sans bascule');
		$this->assertEquals(0, AssetLib::getSettleable($eThirdParty)->count(), 'et la cession quitte la liste');

	}

	/**
	 * Deux lignes 462 désignent la même fiche, la première au tiers acquéreur, la seconde à un autre : seule
	 * la seconde est refusée, chaque ligne se contrôlant sur son propre tiers.
	 */
	public function testSameAssetUnderAnotherThirdPartyIsRefused(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->eThirdParty();
		$eAsset = $this->sell($eThirdParty);

		$input = $this->getAllocationInput($this->createSettlementCashflow(400.0), $eThirdParty, $eAsset, 200.0);

		foreach(['date', 'accountNumber', 'accountLabel', 'description', 'document', 'type', 'vatRate', 'vatValue', 'asset'] as $property) {
			$input[$property][1] = $input[$property][0];
		}

		$input['amount'][1] = 200.0;
		$input['thirdParty'][1] = $this->eThirdParty()['id'];

		[$fw, $hash] = $this->allocate($input);

		$this->assertTrue($fw->has('Operation::asset.settlement'), 'la ligne d\'un autre tiers est refusée');

		// has() ne lit que le nom du refus : le champ qu'il vise se lit dans la liste des fails
		$wrappers = array_column(array_filter($fw->get(), fn($fail) => $fail[1] === 'Operation::asset.settlement'), 3);
		$this->assertEquals(['asset[1]'], array_values($wrappers), 'le refus porte sur la ligne de l\'autre tiers, pas sur celle de l\'acquéreur');

		$this->assertEquals([
			['44588', \journal\Operation::DEBIT, 33.33],
			['44571', \journal\Operation::CREDIT, 33.33],
		], $this->flatten($this->getFlipOperations($hash)), 'seule la ligne de l\'acquéreur bascule');

	}

	/**
	 * Une saisie groupée ne règle pas une cession : à l'engagement, `CashflowLib::attach()` refuse tout
	 * rattachement de la pièce à une opération bancaire, et doAllocateGroup n'atteint pas la bascule.
	 */
	public function testGroupAllocationIsRefusedOnAccrual(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->eThirdParty();
		$eAsset = $this->sell($eThirdParty);

		$eCashflowFirst = $this->createSettlementCashflow(300.0, '2026-07-10');
		$eCashflowSecond = $this->createSettlementCashflow(300.0);

		$cCashflow = \bank\CashflowLib::getForAllocateGroup([$eCashflowFirst['id'], $eCashflowSecond['id']], $eCashflowFirst);

		$this->assertEquals(2, $cCashflow->count(), 'les deux encaissements forment un groupe');

		$input = $this->getAllocationInput($eCashflowSecond, $eThirdParty, $eAsset, 600.0);
		unset($input['cashflow']);

		$_POST = ['journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL)['id']];

		$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), $input);

		$_POST = [];

		// La garde de attach() lue sur la sélection que attachOperations() lui passe, plutôt que l'appel : son
		// exception sort de la transaction qu'il ouvre sans la refermer, et le test perdrait la sienne.
		$cOperationAttach = \journal\OperationLib::getOperationsForAttach($cOperation->getIds());

		$this->assertEquals(1, $cOperationAttach->count(), 'la pièce porte son 462, la banque venant de chaque opération rattachée');
		$this->assertTrue($cOperationAttach->contains(fn(\journal\Operation $e) => $e->acceptCashflowLinkEdit() === FALSE), 'et attach() en refuse le rattachement à l\'engagement');

	}

	public function testAssetOutsideTheListIsRefused(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eAsset = $this->sell($this->eThirdParty());

		[$fw, $hash] = $this->allocate($this->getAllocationInput($this->createSettlementCashflow(200.0), $this->eThirdParty(), $eAsset, 200.0));

		$this->assertTrue($fw->has('Operation::asset.settlement'), 'la cession d\'un autre acquéreur est refusée sur son champ');
		$this->assertEquals(0, $this->getFlipOperations($hash)->count(), 'et rien n\'est basculé');

	}

	/**
	 * Condition c de l'architecte : défaire l'affectation emporte la bascule et ses liens, et la TVA
	 * revient en attente.
	 */
	public function testDeallocationRemovesTheFlip(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->eThirdParty();
		$eAsset = $this->sell($eThirdParty);
		$eCashflow = $this->createSettlementCashflow(200.0);

		[$fw, $hash] = $this->allocate($this->getAllocationInput($eCashflow, $eThirdParty, $eAsset, 200.0));

		$this->assertTrue($fw->ok(), 'l\'affectation passe');
		$this->assertEquals(66.67, AssetLib::getSettleable($eThirdParty)->first()['vatLeft'], 'le premier règlement a basculé 33,33');

		\journal\OperationLib::unlinkCashflow(\bank\CashflowLib::getById($eCashflow['id']), 'delete');

		$this->assertEquals(0, $this->getFlipOperations($hash)->count(), 'les deux lignes de bascule sont supprimées avec la pièce');
		$this->assertEquals(0, $this->getSettlementLinks($hash, $eAsset)->count(), 'et les trois liens SETTLEMENT avec elles');
		$this->assertEquals([600.0, 100.0], [AssetLib::getSettleable($eThirdParty)->first()['amountLeft'], AssetLib::getSettleable($eThirdParty)->first()['vatLeft']], 'toute la créance et toute la TVA attendent de nouveau');

	}

	/**
	 * Un règlement en 2027 d'une cession de 2026, après l'ouverture de 2027 : l'à-nouveau du 462 et du
	 * 44588 n'a ni tiers ni pièce, la cession se retrouve par sa fiche, et la bascule s'écrit en 2027 à la
	 * date du règlement.
	 */
	public function testSettlementInTheNextFinancialYear(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->eThirdParty();
		$eAsset = $this->sell($eThirdParty);

		$eFinancialYearNext = \financialYear\FinancialYearLib::getOpenFinancialYearByDate('2027-01-12');

		if($this->assertDecorPresent($eFinancialYearNext->notEmpty(), 'un exercice 2027 qui suit celui de la vente, sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		\financialYear\OpeningLib::open($this->eFinancialYear(), $eFinancialYearNext, []);

		// Sans FinancialYearLib::close(), qui contrôlerait et écrirait toute la clôture : seul le statut de
		// l'exercice de la vente est lu ici, par la liste des cessions et par l'affectation en 2027.
		\financialYear\FinancialYear::model()->update($this->eFinancialYear(), ['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => '2027-01-05']);

		$cAsset = AssetLib::getSettleable($eThirdParty);
		$item = AssetUi::getSettlementAutocomplete(\structure\Structure::getConnected(), $cAsset->first());

		$this->assertEquals([$eAsset['id']], $cAsset->getIds(), 'la cession d\'un exercice clos reste proposée');
		$this->assertTrue($cAsset->first()['eFinancialYearSale']->isClosed(), 'avec son exercice de vente, clos');

		$eAssetOpen = clone $cAsset->first();
		$eAssetOpen['eFinancialYearSale'] = clone $eAssetOpen['eFinancialYearSale'];
		$eAssetOpen['eFinancialYearSale']['status'] = \financialYear\FinancialYear::OPEN;

		$this->assertDiffer(AssetUi::getSettlementAutocomplete(\structure\Structure::getConnected(), $eAssetOpen)['itemHtml'], $item['itemHtml'], 'et la liste dit son exercice clos');

		$eCashflow = $this->createSettlementCashflow(600.0, '2027-01-12');

		[$fw, $hash] = $this->allocate($this->getAllocationInput($eCashflow, $eThirdParty, $eAsset, 600.0, $eFinancialYearNext));

		$this->assertTrue($fw->ok(), 'l\'affectation passe en 2027');

		$cOperation = $this->getFlipOperations($hash);

		$this->assertEquals([
			['44588', \journal\Operation::DEBIT, 100.0],
			['44571', \journal\Operation::CREDIT, 100.0],
		], $this->flatten($cOperation), 'toute la TVA de la vente bascule');
		$this->assertEquals([$eFinancialYearNext['id']], array_values(array_unique($cOperation->getColumnCollection('financialYear')->getIds())), 'sur l\'exercice du règlement');

	}

	// ----- La déclaration -----

	/**
	 * La TVA basculée d'une cession se déclare en ligne 10 de la CA12, base et taxe, et la ligne du taux
	 * ne bouge pas. La base de la ligne 10 se déduit de la taxe, par la formule qui l'ajoute à la ligne
	 * du taux (`VatLib::getForCheck()`) : un écart d'un centime au plus reste admis sur cette ligne.
	 */
	public function testFlipIsDeclaredOnTheAssetDisposalLine(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->eThirdParty();
		$eAsset = $this->sell($eThirdParty);

		$before = $this->getCa12(self::SETTLEMENT_DATE);

		[$fw] = $this->allocate($this->getAllocationInput($this->createSettlementCashflow(200.0), $eThirdParty, $eAsset, 200.0));

		$after = $this->getCa12(self::SETTLEMENT_DATE);

		$this->assertTrue($fw->ok(), 'l\'affectation passe');

		$delta = fn(string $box) => round(($after[$box] ?? 0) - ($before[$box] ?? 0), 2);

		$this->assertEquals(166.65, $delta('0970-base'), 'ligne 10, la base de la part réglée, 33,33 / 20 %');
		$this->assertEquals(33.33, $delta('0970'), 'ligne 10, la TVA basculée');
		$this->assertTrue(abs($delta('0207-base')) <= 0.01, 'ligne 04, la base du taux normal ne bouge pas, au centime près');
		$this->assertEquals(0.0, $delta('0207'), 'ligne 04, ni sa taxe');

	}

	/**
	 * Le CIBS au 1er janvier 2027 : une structure aux débits qui cède un bien corporel le 01/03/2027 n'est plus
	 * couverte par l'option (`AssetSetting::SALE_DEBITS_OPTION_CLOSED_FROM`), sa TVA attend au 44588 comme
	 * aux encaissements, bascule au règlement du 462, et ne se déclare que sur la période du règlement.
	 */
	public function testDebitsTangibleSaleFrom2027FlipsAtSettlement(): void {

		if($this->requireSettlementDecor() === FALSE) {
			return;
		}

		$eFinancialYear2027 = \financialYear\FinancialYearLib::getOpenFinancialYearByDate(self::SALE_DATE_2027);

		if(
			$this->assertDecorPresent($eFinancialYear2027->notEmpty(), 'un exercice ouvert au '.self::SALE_DATE_2027.' sur la structure '.static::STRUCTURE) === FALSE or
			$this->assertDecorPresent($eFinancialYear2027->isAccrualEnabled(), 'l\'exercice 2027 de la structure '.static::STRUCTURE.' à l\'engagement, porte ouverte') === FALSE or
			$this->assertDecorPresent(\structure\ConfigurationLib::getHasVatByDate($this->eStructure, self::SALE_DATE_2027), 'la structure '.static::STRUCTURE.' assujettie au '.self::SALE_DATE_2027) === FALSE
		) {
			return;
		}

		$this->setVatChargeability(\structure\Configuration::DEBIT);

		$checkSaleBefore = $this->getVatCheck($eFinancialYear2027, self::SALE_DATE_2027);
		$checkSettlementBefore = $this->getVatCheck($eFinancialYear2027, self::SETTLEMENT_DATE_2027);

		$eThirdParty = $this->eThirdParty();
		$eAsset = $this->sell($eThirdParty, endedDate: self::SALE_DATE_2027);

		$this->assertEquals([
			['462', \journal\Operation::DEBIT, 600.0],
			['757', \journal\Operation::CREDIT, 500.0],
			['44588', \journal\Operation::CREDIT, 100.0],
		], $this->flatten($this->getSaleOperations($eAsset)), 'aux débits, la pièce du 01/03/2027 porte sa TVA en attente');

		$this->assertEquals([$eAsset['id']], AssetLib::getSettleable($eThirdParty)->getIds(), 'la cession est proposée au règlement');

		[$fw, $hash] = $this->allocate($this->getAllocationInput($this->createSettlementCashflow(600.0, self::SETTLEMENT_DATE_2027), $eThirdParty, $eAsset, 600.0, $eFinancialYear2027));

		$this->assertTrue($fw->ok(), 'l\'affectation passe');

		$this->assertEquals([
			['44588', \journal\Operation::DEBIT, 100.0],
			['44571', \journal\Operation::CREDIT, 100.0],
		], $this->flatten($this->getFlipOperations($hash)), 'le règlement bascule toute la TVA au 44571');

		$sale = $this->getVatCheckDelta($checkSaleBefore, $this->getVatCheck($eFinancialYear2027, self::SALE_DATE_2027));
		$settlement = $this->getVatCheckDelta($checkSettlementBefore, $this->getVatCheck($eFinancialYear2027, self::SETTLEMENT_DATE_2027));

		$this->assertEquals([0.0, 0.0], $sale, 'au jour de la cession, ni base ni TVA collectée');
		$this->assertEquals([500.0, 100.0], $settlement, 'au jour du règlement, la base et la TVA collectée');

	}

	// ----- Le décor -----

	private function requireSettlementDecor(): bool {

		return (
			$this->requireDecor() and
			$this->assertDecorPresent(\account\AccountLib::askByClass(\account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS, $this->eFinancialYear())->notEmpty(), 'le compte 462 au plan de la structure '.static::STRUCTURE) and
			$this->assertDecorPresent(\journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL)->notEmpty(), 'le journal des ventes de la structure '.static::STRUCTURE)
		);

	}

	private function sell(\thirdParty\ThirdParty $eThirdParty, array $input = [], string $endedDate = self::ENDED_DATE): Asset {

		$eAsset = $this->createAsset(input: $input);

		AssetLib::disposeFromInput($eAsset, $this->input(['thirdParty' => $eThirdParty['id'], 'amountSold' => self::AMOUNT_SOLD, 'endedDate' => $endedDate]), sale: TRUE);

		return AssetLib::getById($eAsset['id']);

	}

	private function createSettlementCashflow(float $amount, string $date = self::SETTLEMENT_DATE): \bank\Cashflow {

		if($this->eBankAccount->empty()) {
			$this->eBankAccount = \bank\BankFixtureTest::createBankAccount();
		}

		$eCashflow = new \bank\Cashflow([
			'import' => \bank\BankFixtureTest::createImport($this->eBankAccount),
			'date' => $date,
			'type' => \bank\Cashflow::CREDIT,
			'amount' => $amount,
			'memo' => 'VIR ACQUEREUR',
			'status' => \bank\Cashflow::WAITING,
			'cashStatus' => \bank\Cashflow::WAITING,
		]);

		\bank\CashflowLib::create($eCashflow);

		// Sans build() : aucun geste du produit n'écrit le compte d'un mouvement, il vient de l'import.
		$eCashflow['account'] = $this->eBankAccount;
		\bank\Cashflow::model()->select('account')->update($eCashflow);

		return \bank\CashflowLib::getById($eCashflow['id']);

	}

	private function getAllocationInput(\bank\Cashflow $eCashflow, \thirdParty\ThirdParty $eThirdParty, Asset $eAsset, float $amount, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): array {

		$eMethod = \bank\BankFixtureTest::createTransferMethod($this->eStructure);

		return [
			'financialYear' => ($eFinancialYear->empty() ? $this->eFinancialYear() : $eFinancialYear)['id'],
			'cashflow' => $eCashflow['id'],
			'paymentMethod' => $eMethod['id'],
			'paymentDate' => $eCashflow['date'],
			'date' => [0 => $eCashflow['date']],
			'accountNumber' => [0 => \account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS],
			'accountLabel' => [0 => \account\AccountLabelLib::pad(\account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS)],
			'description' => [0 => 'VIR ACQUEREUR'],
			'document' => [0 => ''],
			'thirdParty' => [0 => $eThirdParty['id']],
			'type' => [0 => \journal\Operation::CREDIT],
			'amount' => [0 => $amount],
			'vatRate' => [0 => '0'],
			'vatValue' => [0 => '0'],
			'asset' => [0 => $eAsset['id']],
		];

	}

	/**
	 * L'action `bank/cashflow:doAllocate`, sans sa page : `prepareOperations()` lit le journal et le mode
	 * de règlement dans la superglobale.
	 *
	 * @return array{0: \FailWatch, 1: string}
	 */
	private function allocate(array $input, bool $hasJournal = TRUE): array {

		$_POST = [
			'journalCode' => $hasJournal ? \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL)['id'] : '',
			'paymentMethod' => $input['paymentMethod'],
		];

		$fw = new \FailWatch();

		$eCashflow = \bank\CashflowLib::getById($input['cashflow']);

		$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'create', $eCashflow);

		if($fw->ok()) {
			AssetLib::writeVatFlip($cOperation, $eCashflow, $input);
		}

		$_POST = [];

		return [$fw, $cOperation->first()['hash']];

	}

	private function getFlipOperations(string $hash): \Collection {

		return \journal\Operation::model()
			->select(['id', 'accountLabel', 'type', 'amount', 'date', 'description', 'vatRate', 'vatRule', 'operation', 'thirdParty', 'financialYear'])
			->whereHash($hash)
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_PENDING_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%'),
			)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	private function getSettlementLinks(string $hash, Asset $eAsset): \Collection {

		return \journal\OperationAsset::model()
			->select(['operation'])
			->whereAsset($eAsset)
			->whereMode(\journal\OperationAsset::SETTLEMENT)
			->whereOperation('IN', new \journal\OperationModel()->select('id')->whereHash($hash)->getSql())
			->getCollection();

	}

	private function renderAssetField(\Collection $cAssetSettleable): string {

		$form = new \util\FormUi();
		$form->open('bank-cashflow-allocate');

		$eOperation = new \journal\Operation([
			'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS),
		]);

		return \journal\OperationWriteUi::getAssetField($form, $eOperation, $this->eFinancialYear(), '[0]', 0, $cAssetSettleable);

	}

	/**
	 * Le contrôle de TVA d'un seul jour (`VatLib::getForCheck()`), comme l'onglet de contrôle le lit.
	 */
	private function getVatCheck(\financialYear\FinancialYear $eFinancialYear, string $date): array {

		$eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get();

		return \vat\VatLib::getForCheck($eStructure, new \Search(['minDate' => $date, 'maxDate' => $date, 'financialYear' => $eFinancialYear]));

	}

	/**
	 * Ce qu'un jour gagne entre deux lectures du contrôle, au taux de la vente : la base des ventes et la
	 * TVA collectée au 44571.
	 *
	 * @return array{0: float, 1: float}
	 */
	private function getVatCheckDelta(array $before, array $after): array {

		$key = (string)self::VAT_RATE;

		$base = fn(array $check) => (float)($check['sales'][$key]['amount'] ?? 0);
		$tax = fn(array $check) => (float)array_sum(array_column($check['taxes'][\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT] ?? [], 'amount'));

		return [round($base($after) - $base($before), 2), round($tax($after) - $tax($before), 2)];

	}

	/** La CA12 annuelle du seul jour du règlement, posée sur une copie de l'exercice, comme `SaleWriteTest`. */
	private function getCa12(string $date): array {

		$eFinancialYear = clone $this->eFinancialYear();
		$eFinancialYear['vatSystem'] = \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE;
		$eFinancialYear['vatFrequency'] = \financialYear\FinancialYear::ANNUALLY;

		$eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get();
		$eStructure['eFinancialYear'] = $eFinancialYear;

		$search = new \Search(['minDate' => $date, 'maxDate' => $date, 'financialYear' => new \financialYear\FinancialYear()]);

		return \vat\VatLib::getVatDataDeclaration($eStructure, $eFinancialYear, $search, precision: 2);

	}

}
?>
