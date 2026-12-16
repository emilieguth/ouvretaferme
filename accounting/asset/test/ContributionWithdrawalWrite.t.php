<?php
namespace asset;

/**
 * L'apport en société et le retrait dans le patrimoine privé, écrits par le panneau Céder comme une vente
 * (chantier cession-immo, lot L7, plan v3 du 14/10/2026, décisions 1 à 13).
 *
 * Aucun prix ne s'encaisse : la contrepartie de l'apport est faite des titres reçus, au 261 et sur une fiche
 * neuve non amortie, celle du retrait est le compte de l'exploitant (108). Le 757 et le 44571 sont ceux
 * d'une vente. La TVA de l'apport est versée par la société à l'apporteur, d'où le 462 que l'opération
 * bancaire solde (décision 13), et la TVA d'un retrait est payée par l'exploitant lui-même, comprise dans
 * le 108. Ni l'un ni l'autre ne passe par le oui / non de la vente : la pièce s'écrit à la sortie, sauf au
 * livre des recettes, où aucun 757 ne s'écrit (décision 1).
 *
 * Montants posés à la main : 2 000 € HT au taux normal de 20 % font 400 € de TVA et 2 400 € TTC.
 *
 * Décor : F1, une EARL à l'engagement, assujettie, exercice 2026 ouvert, TVA sur les débits
 * (`SaleFixtureTest::setUp()`). Le retrait demande un exploitant individuel : le cas le pose sur
 * l'exercice (`setIndividual()`).
 *
 * Lancement : dev/test package=asset file=ContributionWithdrawalWrite
 */
class ContributionWithdrawalWriteTest extends SaleFixtureTest {

	// ----- L'apport -----

	public function testContributionWritesThePieceAndTheTitles(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$eThirdParty = $this->eThirdParty();

		// Sur non : l'apport ne passe pas par le oui / non de la vente, que le panneau ne lui montre pas.
		AssetLib::disposeFromInput($eAsset, $this->contributionInput(['thirdParty' => $eThirdParty['id']]), sale: FALSE);

		$cOperation = $this->getSaleOperations($eAsset);

		$this->assertEquals([
			['261', \journal\Operation::DEBIT, 2000.0],
			['462', \journal\Operation::DEBIT, 400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44571', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($cOperation), 'les titres au HT, la TVA due par la société, contre le produit et la TVA collectée');

		$eOperationProduct = $this->findByClass($cOperation, '757');

		$this->assertEquals([self::ENDED_DATE], array_values(array_unique($cOperation->getColumn('date'))), 'la pièce est datée de l\'apport');
		$this->assertEquals(self::VAT_RATE, (float)$eOperationProduct['vatRate'], 'le 757 porte le taux');
		$this->assertEquals($eOperationProduct['id'], $this->findByClass($cOperation, '44571')['operation']['id'], 'le 44571 désigne le 757, par où la déclaration isole les cessions');
		$this->assertEquals([$eThirdParty['id']], array_values(array_unique($cOperation->getColumnCollection('thirdParty')->getIds())), 'toute la pièce est sur la société bénéficiaire');

		$eAssetTitles = $this->getTitles($cOperation);

		$this->assertTrue($eAssetTitles->notEmpty(), 'les titres reçus ont leur fiche, rattachée à la ligne 261');
		$this->assertEquals('26100000', $eAssetTitles['accountLabel'], 'au compte choisi');
		$this->assertEquals(self::AMOUNT, (float)$eAssetTitles['value'], 'à la valeur d\'apport HT, sans la TVA que la société verse');
		$this->assertEquals([Asset::WITHOUT, Asset::WITHOUT], [$eAssetTitles['economicMode'], $eAssetTitles['fiscalMode']], 'non amortie');
		$this->assertEquals([self::ENDED_DATE, Asset::ONGOING], [$eAssetTitles['acquisitionDate'], $eAssetTitles['status']], 'acquise le jour de l\'apport, et en cours');

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertEquals([Asset::SOLD, Asset::CONTRIBUTION, self::VAT_RATE], [$eAssetReloaded['status'], $eAssetReloaded['disposalReason'], (float)$eAssetReloaded['vatRate']], 'le bien apporté est sorti, avec son taux');
		$this->assertTrue(AssetLib::isSaleWrittenFromSheet($eAssetReloaded), 'sa pièce est celle de la fiche : aucune opération bancaire ne lui rattache de 757');

	}

	/**
	 * La fiche apportée et la fiche de ses titres se citent l'une l'autre, par la pièce qui les tient ensemble
	 * (décision 16), et la fiche apportée nomme sa valeur d'apport comme le panneau (décision 17).
	 */
	public function testContributionAndTitlesCiteEachOther(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->contributionInput(), sale: FALSE);

		$eAssetTitles = $this->getTitles($this->getSaleOperations($eAsset));
		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertEquals($eAssetTitles['id'], AssetLib::getContributionCounterpart($eAssetReloaded)['id'], 'la fiche apportée cite ses titres');
		$this->assertEquals($eAsset['id'], AssetLib::getContributionCounterpart($eAssetTitles)['id'], 'et les titres, le bien apporté');

		$eAssetReloaded['eAssetCounterpart'] = AssetLib::getContributionCounterpart($eAssetReloaded);
		AssetLib::prepareSummary($eAssetReloaded, AssetLib::getDisposalFinancialYear($eAssetReloaded));
		$h = AssetUi::getSummary($this->getStructure(), $eAssetReloaded);

		$this->assertTrue(str_contains($h, '/immobilisation/'.$eAssetTitles['id'].'?'), 'la fiche apportée mène à ses titres');
		$this->assertDiffer(new RegisterUi()->getDisposalAmountLabel($eAssetReloaded, Asset::SALE), new RegisterUi()->getDisposalAmountLabel($eAssetReloaded, Asset::CONTRIBUTION), 'le montant d\'un apport ne se nomme pas comme celui d\'une vente (décision 17)');
		$this->assertTrue(str_contains($h, new RegisterUi()->getDisposalAmountLabel($eAssetReloaded, Asset::CONTRIBUTION)), 'et la fiche apportée le nomme ainsi');

		$eAssetTitles['eAssetCounterpart'] = AssetLib::getContributionCounterpart($eAssetTitles);
		AssetLib::prepareSummary($eAssetTitles, AssetLib::getDisposalFinancialYear($eAssetTitles));
		$h = AssetUi::getSummary($this->getStructure(), $eAssetTitles);

		$this->assertTrue(str_contains($h, '/immobilisation/'.$eAsset['id'].'?'), 'et les titres, au bien apporté');

		$this->assertTrue(AssetLib::getContributionCounterpart(AssetLib::getById($this->createAsset()['id']))->empty(), 'un bien qui n\'a pas été apporté n\'a pas de contrepartie');

	}

	/** Des titres ne s'apportent pas en société (cession-immo L10, décision 2) : l'apport posté est refusé, et aucun titre ne naît. */
	public function testContributionOfTitlesIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createShares();

		$cAssetTitlesBefore = $this->getTitlesAt(self::ENDED_DATE);

		// `dispose()` seul : le refus tombe avant sa transaction, alors que le rollBack() de `disposeFromInput()`
		// fermerait celle du test.
		$this->assertEquals('asset\\Asset::disposalReason.financial', $this->getRefusal(fn() => AssetLib::dispose($eAsset, $this->contributionInput(), simulate: FALSE)), 'l\'apport de titres est refusé');

		$this->assertEquals(Asset::ONGOING, AssetLib::getById($eAsset['id'])['status'], 'les titres restent en cours');
		$this->assertEquals(0, $this->getTitlesAt(self::ENDED_DATE)->find(fn($eAssetTitles) => $cAssetTitlesBefore->offsetExists($eAssetTitles['id']) === FALSE)->count(), 'sans fiche de titres reçus');

	}

	/** Le panneau Céder ne poste ni `operation` ni `assetInProgress` : un POST qui les forge ne rattache la fiche des titres à rien d'autre que sa ligne 261. */
	public function testContributionTitlesIgnoreAForgedPost(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		// Un premier apport donne au POST forgé une écriture et une fiche qui existent
		$eAssetOther = $this->createAsset(input: ['description' => 'Tracteur désigné par le POST forgé']);
		AssetLib::disposeFromInput($eAssetOther, $this->contributionInput(), sale: FALSE);
		$eOperationOther = AssetLib::getDisposalProducts($eAssetOther)->first();
		$eAssetTitlesOther = $this->getTitles($this->getSaleOperations($eAssetOther));

		$eAsset = $this->createAsset();

		$_POST['operation'] = (string)$eOperationOther['id'];
		$_POST['assetInProgress'] = (string)$eAssetTitlesOther['id'];

		try {
			AssetLib::disposeFromInput($eAsset, $this->contributionInput(), sale: FALSE);
		} finally {
			unset($_POST['operation'], $_POST['assetInProgress']);
		}

		$eAssetTitles = $this->getTitles($this->getSaleOperations($eAsset));

		$this->assertTrue($eAssetTitles->notEmpty(), 'les titres ont leur fiche');
		$this->assertEquals(1, \journal\OperationAsset::model()->whereAsset($eAssetTitles)->count(), 'rattachée à sa seule ligne 261');
		$this->assertEquals(Asset::ONGOING, AssetLib::getById($eAssetTitlesOther['id'])['status'], 'la fiche désignée par le POST reste en cours');
		$this->assertEquals(1, \journal\OperationAsset::model()->whereOperation($eOperationOther)->count(), 'et l\'écriture désignée ne porte que son propre lien');

	}

	/** Au livre des recettes, l'apport n'écrit rien, mais ses titres entrent au registre et son taux reste sur la fiche (décision 14). */
	public function testContributionAtCashReceiptsCreatesTheTitles(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		$cAssetTitlesBefore = $this->getTitlesAt(self::ENDED_DATE);

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->contributionInput(), sale: FALSE);

		$this->assertTrue(AssetLib::getDisposalProducts($eAsset)->empty(), 'aucun 757 au livre des recettes');

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertEquals([Asset::SOLD, self::VAT_RATE], [$eAssetReloaded['status'], (float)$eAssetReloaded['vatRate']], 'le bien sort avec son taux');

		$cAssetTitles = $this->getTitlesAt(self::ENDED_DATE)->find(fn($eAssetTitles) => $cAssetTitlesBefore->offsetExists($eAssetTitles['id']) === FALSE);

		$this->assertEquals(1, $cAssetTitles->count(), 'les titres reçus ont leur fiche');

		$eAssetTitles = $cAssetTitles->first();

		$this->assertEquals(['26100000', self::AMOUNT], [$eAssetTitles['accountLabel'], (float)$eAssetTitles['value']], 'au compte choisi, à la valeur d\'apport HT');
		$this->assertEquals([Asset::WITHOUT, Asset::ONGOING], [$eAssetTitles['economicMode'], $eAssetTitles['status']], 'non amortie, et en cours');
		$this->assertTrue(\journal\OperationAsset::model()->whereAsset($eAssetTitles)->exists() === FALSE, 'sans écriture qui la porte');
		$this->assertTrue(AssetLib::getContributionCounterpart($eAssetReloaded)->empty(), 'sans pièce, rien ne relie le bien apporté à ses titres');

	}

	/** Au livre des recettes, où l'apport n'écrit rien, l'apport de titres est refusé comme en comptabilité. */
	public function testContributionOfTitlesAtCashReceiptsIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createShares();

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		$cAssetTitlesBefore = $this->getTitlesAt(self::ENDED_DATE);

		// `dispose()` seul, comme au cas précédent
		$this->assertEquals('asset\\Asset::disposalReason.financial', $this->getRefusal(fn() => AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->contributionInput(), simulate: FALSE)), 'l\'apport de titres est refusé');

		$this->assertEquals(Asset::ONGOING, AssetLib::getById($eAsset['id'])['status'], 'les titres restent au registre');
		$this->assertEquals(0, $this->getTitlesAt(self::ENDED_DATE)->find(fn($eAssetTitles) => $cAssetTitlesBefore->offsetExists($eAssetTitles['id']) === FALSE)->count(), 'sans fiche de titres reçus');

	}

	/** Le règlement de la TVA par la société solde le 462, et rien d'autre : les titres ne s'encaissent pas. */
	public function testContributionSettlementIsTheVatOnly(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$operations = AssetLib::getSaleOperations($this->eFinancialYear(), self::AMOUNT, self::VAT_RATE, 'Apport', TRUE, Asset::CONTRIBUTION, \account\AccountSetting::PARTICIPATING_INTERESTS_CLASS);

		$this->assertEquals([
			['512', \journal\Operation::DEBIT, 400.0],
			['462', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($operations['settlement']), 'la banque reçoit la TVA');

		$untaxed = AssetLib::getSaleOperations($this->eFinancialYear(), self::AMOUNT, 0.0, 'Apport', TRUE, Asset::CONTRIBUTION, '271');

		$this->assertEquals([
			['271', \journal\Operation::DEBIT, 2000.0],
			['757', \journal\Operation::CREDIT, 2000.0],
		], $this->flatten($untaxed['sale']), 'à 0 %, ni 462 ni 44571, et le 271 choisi sans lien durable');
		$this->assertTrue($untaxed['settlement']->empty(), 'et rien à régler');

	}

	public function testContributionTitlesAccountIsFinancial(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = new Asset(['endedDate' => self::ENDED_DATE, 'amountSold' => self::AMOUNT, 'description' => 'Tracteur apporté']);

		// `buildTitles()` seul : le rollBack() de `disposeFromInput()` fermerait la transaction du test.
		$this->assertEquals('asset\\Asset::accountNumber.titles', $this->getRefusal(fn() => AssetLib::buildTitles($eAsset, ['titlesAccount' => '215'])), 'des titres reçus se rangent en 26 ou en 27');
		$this->assertTrue($this->getRefusal(fn() => AssetLib::buildTitles($eAsset, ['titlesAccount' => '462'])) !== NULL, 'et dans un compte d\'immobilisation, ce que la saisie d\'une fiche refuse déjà');
		$this->assertEquals(NULL, $this->getRefusal(fn() => AssetLib::buildTitles($eAsset, ['titlesAccount' => '271'])), '271 passe, sans lien durable');
		$this->assertEquals('asset\\Asset::accountNumber.asset', $this->getRefusal(fn() => AssetLib::buildTitles($eAsset, ['titlesAccount' => NULL])), 'un champ vidé se refuse par son compte, sans un second message sur le compte qui s\'en déduit');

	}

	// ----- Le retrait -----

	public function testWithdrawalWritesTheOwnerAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setIndividual($this->eFinancialYear());

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(['disposalReason' => Asset::WITHDRAWAL]), sale: FALSE);

		$cOperation = $this->getSaleOperations($eAsset);

		$this->assertEquals([
			['108', \journal\Operation::DEBIT, 2400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44571', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($cOperation), 'le compte de l\'exploitant au TTC, contre la valeur vénale et la TVA de la livraison à soi-même');

		$this->assertEquals([], $cOperation->getColumnCollection('thirdParty')->getIds(), 'sans tiers');
		$this->assertTrue($this->getTitles($cOperation)->empty(), 'et sans fiche de titres');

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertEquals([Asset::SOLD, Asset::WITHDRAWAL, self::VAT_RATE], [$eAssetReloaded['status'], $eAssetReloaded['disposalReason'], (float)$eAssetReloaded['vatRate']], 'le bien retiré est sorti, avec son taux');

		AssetLib::prepareSummary($eAssetReloaded, AssetLib::getDisposalFinancialYear($eAssetReloaded));
		$this->assertDiffer(new RegisterUi()->getDisposalAmountLabel($eAssetReloaded, Asset::SALE), new RegisterUi()->getDisposalAmountLabel($eAssetReloaded, Asset::WITHDRAWAL), 'le montant d\'un retrait ne se nomme pas comme celui d\'une vente (décision 17)');
		$this->assertTrue(str_contains(AssetUi::getSummary($this->getStructure(), $eAssetReloaded), new RegisterUi()->getDisposalAmountLabel($eAssetReloaded, Asset::WITHDRAWAL)), 'et la fiche retirée le nomme ainsi');

		$operations = AssetLib::getSaleOperations($this->eFinancialYear(), self::AMOUNT, self::VAT_RATE, 'Retrait', TRUE, Asset::WITHDRAWAL);

		$this->assertTrue($operations['settlement']->empty(), 'aucun règlement ne suit, rien ne s\'encaisse');

	}

	/** La TVA du retrait d'un bien qui l'a déduite est un fait de la livraison à soi-même, pas un reversement. */
	public function testWithdrawalOwesNoVatReversal(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setIndividual($this->eFinancialYear());

		$eAsset = $this->createAsset(input: ['accountNumber' => '213', 'accountLabel' => '21310000', 'description' => 'Hangar retiré']);
		$eAsset['disposalReason'] = Asset::WITHDRAWAL;

		$this->assertFalse(AssetLib::isVatReversalDue($eAsset, self::ENDED_DATE, 0.0), 'un retrait à 0 % ne reverse rien');

		$eAsset['disposalReason'] = Asset::CONTRIBUTION;

		$this->assertTrue(AssetLib::isVatReversalDue($eAsset, self::ENDED_DATE, 0.0), 'un apport à 0 % reverse comme une vente (décision 2)');

	}

	public function testWithdrawalIsRefusedToACompany(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertTrue($this->eFinancialYear()->isCompany(), 'le décor est une société');

		$eAsset = $this->createAsset();

		$refusal = $this->getRefusal(fn() => AssetLib::dispose($eAsset, $this->input(['disposalReason' => Asset::WITHDRAWAL]), simulate: FALSE));

		$this->assertEquals('asset\\Asset::endedDate.withdrawalCompany', $refusal, 'une société ne retire pas un bien dans un patrimoine privé');

	}

	// ----- La reprise par un associé -----

	public function testCompanyReasons(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertEquals(
			[Asset::SALE, Asset::CONTRIBUTION, Asset::SCRAPPING, Asset::LOSS, Asset::ASSOCIATE],
			AssetLib::getDisposalReasons($this->eFinancialYear()),
			'une société n\'a pas de retrait, et la reprise par un associé vient en dernier'
		);

		$this->setIndividual($this->eFinancialYear());

		$this->assertEquals(
			[Asset::SALE, Asset::CONTRIBUTION, Asset::WITHDRAWAL, Asset::SCRAPPING, Asset::LOSS],
			AssetLib::getDisposalReasons($this->eFinancialYear()),
			'un exploitant individuel a les cinq motifs'
		);

	}

	public function testAssociateIsASale(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$eThirdParty = $this->eThirdParty();

		$this->assertEquals(Asset::SALE, AssetLib::buildDisposalReason($eAsset, ['disposalReason' => Asset::ASSOCIATE]), 'l\'aperçu lit la reprise comme une vente');
		$this->assertEquals(NULL, AssetLib::buildDisposalReason($eAsset, ['disposalReason' => 'gift']), 'et un motif inconnu comme aucun');

		AssetLib::disposeFromInput($eAsset, $this->input(['disposalReason' => Asset::ASSOCIATE, 'thirdParty' => $eThirdParty['id']]), sale: TRUE);

		$this->assertEquals([
			['462', \journal\Operation::DEBIT, 2400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44571', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($this->getSaleOperations($eAsset)), 'la reprise écrit la pièce d\'une vente, la créance sur l\'associé');

		$this->assertEquals(Asset::SALE, AssetLib::getById($eAsset['id'])['disposalReason'], 'et la fiche la garde comme une vente');

	}

	/**
	 * Le panneau d'une société propose la reprise par un associé à la place du retrait, et la phrase qui l'y
	 * mène. Le JS montre le compte des titres à l'apport d'un bien dont la sortie fait naître les titres.
	 */
	public function testCompanyPanel(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$this->setDisposalReasons($eAsset);
		$eAsset['eAccountTitles'] = \account\AccountLib::askByClass(\account\AccountSetting::PARTICIPATING_INTERESTS_CLASS);

		$eStructure = $this->getStructure();

		$body = $this->getDisposePanel($eStructure, $eAsset);

		$this->assertFalse(str_contains($body, 'value="'.Asset::WITHDRAWAL.'"'), 'une société n\'a pas de retrait');
		$this->assertTrue(str_contains($body, 'value="'.Asset::ASSOCIATE.'"'), 'mais la reprise par un associé');
		$this->assertEquals(1, preg_match('/<[^>]*\bid="asset-dispose-associate-info"[^>]*>/', $body, $associateInfo), 'et la phrase qui l\'y mène, sous l\'id que le JS lit');
		$this->assertFalse(str_contains($associateInfo[0], 'hide'), 'visible avant le choix du motif (décision 18)');
		$this->assertTrue(str_contains($body, 'data-label-'.Asset::CONTRIBUTION.'="'), 'le JS a de quoi renommer le tiers d\'un apport');
		$this->assertTrue(str_contains($body, 'name="titlesAccount"'), 'le compte des titres se poste sous son nom, que `AssetLib::buildTitles()` lit');
		$this->assertEquals(1, preg_match('/data-wrapper="titlesAccount"[^>]*data-dispose-reasons="'.Asset::CONTRIBUTION.'"|data-dispose-reasons="'.Asset::CONTRIBUTION.'"[^>]*data-wrapper="titlesAccount"/', $body), 'à l\'apport');
		$this->assertEquals(1, preg_match('/id="asset-dispose-titles"[^>]*data-dispose-reasons="'.Asset::CONTRIBUTION.'"/', $body), 'la fiche des titres s\'annonce dans la pesée, à l\'apport');

		$this->setIndividual($this->eFinancialYear());
		$this->setDisposalReasons($eAsset);

		$body = $this->getDisposePanel($eStructure, $eAsset);

		$this->assertTrue(str_contains($body, 'value="'.Asset::WITHDRAWAL.'"'), 'un exploitant individuel a le retrait');
		$this->assertFalse(str_contains($body, 'value="'.Asset::ASSOCIATE.'"'), 'et pas la reprise par un associé');

	}

	/** Le panneau Céder de titres ne propose pas l'apport (cession-immo L10, décision 2), que leur sortie refuserait. */
	public function testPanelOfTitlesOffersNoContribution(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createShares();
		$this->setDisposalReasons($eAsset);

		$this->assertFalse(in_array(Asset::CONTRIBUTION, $eAsset['disposalReasons'], TRUE), 'l\'apport n\'est pas un motif des titres');

	}

	// ----- Les tenues -----

	/**
	 * En trésorerie, la pièce s'écrit à la sortie comme à l'engagement : aucun encaissement ne viendrait la
	 * porter. Au livre des recettes, la sortie seule, sans 757 (décision 1) : le retrait y garde son taux,
	 * que la déclaration lit sur la fiche (décision 12), et l'apport n'en porte aucun.
	 */
	public function testEachAccountingType(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setIndividual($this->eFinancialYear());

		$eFinancialYear = $this->eFinancialYear();

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear, ['accountingType' => \financialYear\FinancialYear::CASH]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eAssetCash = $this->createAsset();

		AssetLib::disposeFromInput($eAssetCash, $this->input(['disposalReason' => Asset::WITHDRAWAL]), sale: FALSE);

		$this->assertEquals([
			['108', \journal\Operation::DEBIT, 2400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44571', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($this->getSaleOperations($eAssetCash)), 'trésorerie : la pièce du retrait, à la sortie');

		// La fiche se saisit à l'engagement : au livre des recettes, le compte du décor ne passe pas
		// le contrôle de cohérence de la saisie.
		$this->setRegime($eFinancialYear, \financialYear\FinancialYear::ACCOUNTING, TRUE);
		$eAssetWithdrawal = $this->createAsset();
		$eAssetContribution = $this->createAsset();

		$this->setRegime($eFinancialYear, \financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		AssetLib::disposeFromInput($eAssetWithdrawal, $this->input(['disposalReason' => Asset::WITHDRAWAL]), sale: FALSE);
		AssetLib::disposeFromInput($eAssetContribution, $this->contributionInput(), sale: FALSE);

		$this->assertTrue(AssetLib::getDisposalProducts($eAssetWithdrawal)->empty(), 'livre des recettes : le retrait n\'écrit pas de 757');
		$this->assertEquals(self::VAT_RATE, (float)AssetLib::getById($eAssetWithdrawal['id'])['vatRate'], 'mais garde son taux');
		$this->assertEquals(\NotExpectedAction::class, $this->getRefusal(fn() => AssetLib::writeSale(AssetLib::getById($eAssetWithdrawal['id']))), 'et sa pièce se refuse');

		$this->assertTrue(AssetLib::getDisposalProducts($eAssetContribution)->empty(), 'l\'apport non plus');
		$this->assertEquals(self::VAT_RATE, (float)AssetLib::getById($eAssetContribution['id'])['vatRate'], 'et garde son taux, que la déclaration lit sur la fiche (décision 14)');

		$cAssetOrphan = AssetLib::getDisposalReconciliation($this->eFinancialYear())['orphanAssets']
			->find(fn($eAssetOrphan) => in_array($eAssetOrphan['id'], [$eAssetWithdrawal['id'], $eAssetContribution['id']]));

		$this->assertEquals(0, $cAssetOrphan->count(), 'la clôture n\'attend de 757 ni de l\'un ni de l\'autre');

	}

	/** Le contrôle de clôture compte l'apport et le retrait écrits comme des cessions complètes. */
	public function testClosingCountsTheInKindDisposalAsComplete(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		$before = AssetLib::getDisposalReconciliation($this->eFinancialYear());

		AssetLib::disposeFromInput($eAsset, $this->contributionInput(), sale: FALSE);

		$after = AssetLib::getDisposalReconciliation($this->eFinancialYear());

		$this->assertEquals($before['complete'] + 1, $after['complete'], 'l\'apport est une cession complète');
		$this->assertEquals($before['toComplete'], $after['toComplete'], 'et n\'ajoute rien à compléter');

	}

	// ----- Le décor -----

	private function contributionInput(array $values = []): array {

		return $this->input($values + [
			'disposalReason' => Asset::CONTRIBUTION,
			'titlesAccount' => \account\AccountSetting::PARTICIPATING_INTERESTS_CLASS,
		]);

	}

	/** Des titres immobilisés, que leur sortie écrit en 6671 et 7671, et qui ne s'apportent pas (`Asset::disposalReason.financial`). */
	private function createShares(): Asset {

		return $this->createAsset(acquisitionVat: NULL, input: [
			'accountNumber' => '271',
			'accountLabel' => '27100000',
			'description' => 'Parts sociales apportées',
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
		]);

	}

	/** Le corps du panneau Céder, que le champ du compte rend pour la structure de l'URL, comme la page. */
	private function getDisposePanel(\structure\Structure $eStructure, Asset $eAsset): string {

		$structure = $_GET['structure'] ?? NULL;
		$_GET['structure'] = (string)$eStructure['id'];

		AssetLib::prepareSummary($eAsset, AssetLib::getDisposalFinancialYear($eAsset));

		$body = new RegisterUi()->dispose($eStructure, $eAsset, TRUE, self::ENDED_DATE)->body;

		if($structure === NULL) {
			unset($_GET['structure']);
		} else {
			$_GET['structure'] = $structure;
		}

		return $body;

	}

	/** Les fiches de titres de participation acquises à la date, que l'apport au livre des recettes crée sans les lier à rien. */
	private function getTitlesAt(string $date): \Collection {

		return Asset::model()
			->select(['id', 'accountLabel', 'value', 'economicMode', 'status'])
			->whereAccountLabel('LIKE', \account\AccountSetting::PARTICIPATING_INTERESTS_CLASS.'%')
			->whereAcquisitionDate($date)
			->getCollection(index: 'id');

	}

	/** La fiche des titres reçus, lue par le lien ADD de la ligne 261 ou 271 de la pièce. */
	private function getTitles(\Collection $cOperation): Asset {

		$eOperationTitles = $cOperation->find(fn($e) => (
			\account\AccountLabelLib::isFromClass($e['accountLabel'], '26') or
			\account\AccountLabelLib::isFromClass($e['accountLabel'], '27')
		))->first() ?? new \journal\Operation();

		if($eOperationTitles->empty()) {
			return new Asset();
		}

		$eOperationAsset = \journal\OperationAsset::model()
			->select(['asset'])
			->whereOperation($eOperationTitles)
			->whereMode(\journal\OperationAsset::ADD)
			->get();

		return $eOperationAsset->empty() ? new Asset() : AssetLib::getById($eOperationAsset['asset']['id']);

	}

}
?>
