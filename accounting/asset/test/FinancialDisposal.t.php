<?php
namespace asset;

/**
 * La cession d'une immobilisation financière, titres de participation (26) ou autres titres immobilisés
 * (271, 272), par le panneau Céder (chantier cession-immo, lot L10, plan v3 du 16/10/2026).
 *
 * Le titre sort du bilan pour sa valeur d'entrée, contre le 6671, et son prix va au 7671, en résultat
 * financier. Une dépréciation se dote au 6866 et se reprend au 7866, à la clôture comme à la sortie. La
 * vente de titres est exonérée de TVA (article 261 C du CGI, 1°, e, puis article L213-142 du CIBS au
 * 1er janvier 2027) : aucune ligne de TVA ne s'écrit, assujettie ou non, même avec un taux posté.
 *
 * Cas chiffré (g) : un titre de 1 000 €, déprécié de 300 €, vendu 800 € plus de deux ans après son
 * acquisition. La sortie écrit 1 000 au 6671 et reprend 300 au 7866 : le résultat comptable est de
 * 800 − (1 000 − 300) = 100 €.
 *
 * Décor : F1, une EARL à l'engagement, assujettie, exercices 2026 et 2027 ouverts, 2025 clos
 * (`SaleFixtureTest`). Un plan d'exercice ne suit pas les ajouts du plan générique
 * (`AccountLib::duplicateForFinancialYear()`) : les cas du compte du produit en retirent eux-mêmes le 7671,
 * pour éprouver l'exercice ouvert avant la migration `migration/2026-10-16-comptabilite-comptes-7671-7866.md`.
 *
 * Lancement : dev/test package=asset file=FinancialDisposal
 */
class FinancialDisposalTest extends SaleFixtureTest {

	private const VALUE = 1000.0;
	private const PRICE = 800.0;
	private const DEPRECIATION = 300.0;

	/** Plus de deux ans avant la cession du 30/06/2026 : la plus-value d'un titre y est à long terme. */
	private const ACQUISITION_DATE = '2023-03-01';

	// ----- Les écritures -----

	public function testEachRegimeWritesNoVat(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			// La fiche se saisit en comptabilité complète : au livre des recettes, son compte 27 ne passe pas le
			// contrôle de cohérence de la saisie.
			$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, TRUE);
			$eAsset = $this->createTitle('271');

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			// Le taux posté par défaut, 20 %, ne vaut rien pour des titres.
			AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->titleInput(), sale: $this->eFinancialYear()->isCashReceipts() === FALSE);

			$cOperationSale = $this->getSaleOperations($eAsset);

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {

				$this->assertEquals([], $this->describeLinked($eAsset), $regime.' : la sortie n\'écrit rien, le registre seul tient l\'actif');
				$this->assertTrue($cOperationSale->empty(), $regime.' : ni produit de cession');

			} else {

				$this->assertEquals([
					'27100000 '.\journal\Operation::CREDIT.' 1000.00',
					'66710000 '.\journal\Operation::DEBIT.' 1000.00',
				], $this->describeLinked($eAsset), $regime.' : le titre sort à sa valeur d\'entrée, contre le 6671');

				$this->assertEquals([
					['462', \journal\Operation::DEBIT, self::PRICE],
					['7671', \journal\Operation::CREDIT, self::PRICE],
				], $this->flatten($cOperationSale), $regime.' : le prix au 7671, sans ligne de TVA');

				$eOperationProduct = $this->findByClass($cOperationSale, '7671');

				$this->assertEquals([0.0, NULL, \journal\Operation::VAT_0], [(float)$eOperationProduct['vatRate'], $eOperationProduct['vatAccountNumber'], $eOperationProduct['vatRule']], $regime.' : le produit est exonéré');

			}

			$this->assertEquals(Asset::SOLD, AssetLib::getById($eAsset['id'])['status'], $regime.' : la fiche est sortie');

		});

	}

	/** Le cas (g) : 1 000 €, dépréciés de 300 €, vendus 800 € chez un exploitant individuel au réel. */
	public function testDepreciatedTitleRecoversItsDepreciation(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearClosed = $this->findFinancialYearByYear('2025');

		if($this->assertDecorPresent($eFinancialYearClosed->notEmpty(), 'l\'exercice 2025 sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$this->setIndividual($this->eFinancialYear());

		$eAsset = $this->createTitle('261');
		$this->createDepreciation($eAsset, $eFinancialYearClosed, Depreciation::DOTATION, Depreciation::NORMAL);

		$cOperationSimulated = AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->titleInput(), simulate: TRUE, sale: TRUE);
		$disposal = AssetLib::getDisposalResult($cOperationSimulated, Asset::SALE, self::PRICE);

		$this->assertEquals([700.0, 100.0], [$disposal['netValue'], $disposal['result']], 'la valeur comptable déduit la dépréciation reprise : 800 − 700 = 100');

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->titleInput(), sale: TRUE);

		$this->assertEquals([
			'26100000 '.\journal\Operation::CREDIT.' 1000.00',
			'29610000 '.\journal\Operation::DEBIT.' 300.00',
			'66710000 '.\journal\Operation::DEBIT.' 1000.00',
			'78660000 '.\journal\Operation::CREDIT.' 300.00',
		], $this->describeLinked($eAsset), 'la sortie au 6671, et la reprise du 296 au 7866');

		$this->assertEquals([
			['462', \journal\Operation::DEBIT, self::PRICE],
			['7671', \journal\Operation::CREDIT, self::PRICE],
		], $this->flatten($this->getSaleOperations($eAsset)), 'le prix au 7671');

		$eAssetSold = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSummary($eAssetSold, AssetLib::getDisposalFinancialYear($eAssetSold));

		$this->assertEquals([700.0, 100.0], [$eAssetSold['netValue'], $eAssetSold['disposalResult']], 'la fiche dit le même résultat que le panneau');

	}

	/** Annulés, les titres sortent à prix nul : toute la valeur d'entrée est une perte. */
	public function testCancelledTitlesLeaveWithoutProduct(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271');

		AssetLib::disposeFromInput($eAsset, $this->titleInput(['disposalReason' => Asset::SCRAPPING, 'amountSold' => '']), sale: FALSE);

		$this->assertEquals([
			'27100000 '.\journal\Operation::CREDIT.' 1000.00',
			'66710000 '.\journal\Operation::DEBIT.' 1000.00',
		], $this->describeLinked($eAsset), 'la sortie seule');
		$this->assertTrue(AssetLib::getDisposalProducts($eAsset)->empty(), 'sans produit');

		$eAssetCancelled = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSummary($eAssetCancelled, AssetLib::getDisposalFinancialYear($eAssetCancelled));

		$this->assertEquals(-1000.0, $eAssetCancelled['disposalResult'], 'et la valeur d\'entrée entière en perte');

	}

	public function testWithdrawalWritesTheOwnerAccountAtTheMarketValue(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setIndividual($this->eFinancialYear());

		$eAsset = $this->createTitle('271');

		AssetLib::disposeFromInput($eAsset, $this->titleInput(['disposalReason' => Asset::WITHDRAWAL, 'thirdParty' => '']), sale: FALSE);

		$this->assertEquals([
			['108', \journal\Operation::DEBIT, self::PRICE],
			['7671', \journal\Operation::CREDIT, self::PRICE],
		], $this->flatten($this->getSaleOperations($eAsset)), 'le compte de l\'exploitant contre la valeur vénale, sans TVA');

	}

	public function testWithdrawalAtCashReceiptsWritesNothing(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setIndividual($this->eFinancialYear());

		$eAsset = $this->createTitle('271');

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->titleInput(['disposalReason' => Asset::WITHDRAWAL, 'thirdParty' => '']), sale: FALSE);

		$this->assertEquals([], $this->describeLinked($eAsset), 'au livre des recettes, le retrait n\'écrit rien');
		$this->assertTrue(AssetLib::getDisposalProducts($eAsset)->empty(), 'ni 108 ni 7671');
		$this->assertEquals(Asset::SOLD, AssetLib::getById($eAsset['id'])['status'], 'et la fiche est sortie');

	}

	// ----- La nature et les motifs -----

	public function testLinearModeIsRefusedOnATitle(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		try {
			self::asset($this->eFinancialYear(), ['accountNumber' => '271', 'accountLabel' => '27100000']);
			$refusal = NULL;
		} catch(\Exception $e) {
			$refusal = $e->getMessage();
		}

		$this->assertTrue(str_contains((string)$refusal, 'economicMode.incompatible'), 'un titre ne s\'amortit pas');

	}

	/** Une fiche saisie en linéaire avant le lot garde son mode, et sort sans dotation. */
	public function testLinearTitleAlreadyRegisteredLeavesWithoutAmortization(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271');

		// Sans build() : la saisie refuse désormais le linéaire sur un titre, que des fiches anciennes portent.
		Asset::model()->update($eAsset, ['economicMode' => Asset::LINEAR, 'fiscalMode' => Asset::LINEAR, 'economicDuration' => 60, 'fiscalDuration' => 60]);

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->titleInput(), sale: TRUE);

		$this->assertEquals([
			'27100000 '.\journal\Operation::CREDIT.' 1000.00',
			'66710000 '.\journal\Operation::DEBIT.' 1000.00',
		], $this->describeLinked($eAsset), 'aucune dotation ni 28x, la sortie au 6671');

	}

	public function testClosedClassesAreNotDisposable(): void {

		$accept = fn(string $class) => new Asset([
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'status' => Asset::ONGOING,
			'isGrant' => FALSE,
		])->acceptDispose();

		foreach(['267', '268', '269', '273', '274', '275', '276', '279'] as $class) {
			$this->assertFalse($accept($class), $class.' : créances, prêts, dépôts et TIAP ne se cèdent pas par le panneau');
		}

		foreach(['261', '262', '2715', '272'] as $class) {
			$this->assertTrue($accept($class), $class.' : des titres se cèdent');
		}

	}

	public function testReasonsOfATitle(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271');

		$this->assertEquals([Asset::SALE, Asset::SCRAPPING, Asset::ASSOCIATE], AssetLib::getDisposalReasons($this->eFinancialYear(), $eAsset), 'une société vend, annule ou cède à un associé');

		$this->setIndividual($this->eFinancialYear());

		$this->assertEquals([Asset::SALE, Asset::WITHDRAWAL, Asset::SCRAPPING], AssetLib::getDisposalReasons($this->eFinancialYear(), $eAsset), 'un exploitant vend, retire ou annule');

		foreach([Asset::CONTRIBUTION, Asset::LOSS] as $disposalReason) {
			$this->assertEquals(
				'asset\\Asset::disposalReason.financial',
				$this->getRefusal(fn() => AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->titleInput(['disposalReason' => $disposalReason]), simulate: TRUE)),
				$disposalReason.' : refusé sur un titre, même posté'
			);
		}

	}

	public function testNominalValueIsProposedOnCooperativeShares(): void {

		$default = fn(string $class) => AssetLib::getAmountSoldDefault(new Asset([
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'value' => self::VALUE,
			'residualValue' => 0.0,
		]));

		foreach(['2621', '2622', '2715'] as $class) {
			$this->assertEquals(self::VALUE, $default($class), $class.' : des parts sociales se remboursent au nominal');
		}

		foreach(['261', '2711', '272'] as $class) {
			$this->assertEquals(NULL, $default($class), $class.' : aucun prix ne se devine');
		}

	}

	/** Une part cédée se rembourse au nominal de cette part, au prorata de la valeur cédée sur la valeur de la fiche. */
	public function testNominalValueFollowsThePartDisposed(): void {

		$eAsset = new Asset([
			'accountLabel' => \account\AccountLabelLib::pad('2622'),
			'value' => self::VALUE,
			'residualValue' => 0.0,
		]);

		$this->assertEquals(self::VALUE, AssetLib::getAmountSoldDefault($eAsset, NULL), 'sortie entière : le nominal de la fiche');
		$this->assertEquals(400.0, AssetLib::getAmountSoldDefault($eAsset, 400.0), 'part cédée de 400 sur 1 000 : 400');

		$this->assertTrue(AssetLib::isAmountSoldDefaultRender(['amountSold' => '1000', 'amountSoldDefault' => '1000'], 400.0), 'le prix laissé au nominal proposé suit la part cédée');
		$this->assertFalse(AssetLib::isAmountSoldDefaultRender(['amountSold' => '900', 'amountSoldDefault' => '1000'], 400.0), 'un prix saisi reste celui de l\'utilisateur');
		$this->assertFalse(AssetLib::isAmountSoldDefaultRender(['amountSold' => '400', 'amountSoldDefault' => '400'], 400.0), 'un nominal inchangé ne se redessine pas');
		$this->assertFalse(AssetLib::isAmountSoldDefaultRender(['amountSold' => '', 'amountSoldDefault' => ''], NULL), 'sans nominal, rien ne se propose');

		$this->assertTrue(AssetLib::isAmountSoldDefaultRender(['amountSold' => '400', 'amountSoldDefault' => '400'], NULL), 'le nominal laissé se vide quand le motif n\'en propose plus');
		$this->assertFalse(AssetLib::isAmountSoldDefaultRender(['amountSold' => '350', 'amountSoldDefault' => '400'], NULL), 'un prix saisi reste au changement de motif');
		$this->assertTrue(AssetLib::isAmountSoldDefaultRender(['amountSold' => '', 'amountSoldDefault' => ''], 400.0), 'revenu à la vente, le champ vidé retrouve le nominal');

	}

	// ----- La dépréciation -----

	public function testDepreciationOfATitleGoesToFinancialAccounts(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		foreach([Depreciation::NORMAL, Depreciation::EXCEPTIONAL] as $type) {

			$eAsset = $this->createTitle('271');
			$this->createDepreciation($eAsset, $this->eFinancialYear(), Depreciation::DOTATION, $type);

			DepreciationLib::write($this->eFinancialYear(), AssetLib::getById($eAsset['id']), $eJournalCode, simulate: FALSE);

			$this->assertEquals([
				'29710000 '.\journal\Operation::CREDIT.' 300.00',
				'68660000 '.\journal\Operation::DEBIT.' 300.00',
			], $this->describeLinked($eAsset, \journal\OperationAsset::AMORTIZATION), $type.' : la dotation au 6866, rattachée à la fiche');

		}

		$eFinancialYearClosed = $this->findFinancialYearByYear('2025');

		if($this->assertDecorPresent($eFinancialYearClosed->notEmpty(), 'l\'exercice 2025 sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271');
		$this->createDepreciation($eAsset, $eFinancialYearClosed, Depreciation::DOTATION, Depreciation::NORMAL);
		$this->createDepreciation($eAsset, $this->eFinancialYear(), Depreciation::RECOVERY, Depreciation::NORMAL);

		DepreciationLib::write($this->eFinancialYear(), AssetLib::getById($eAsset['id']), $eJournalCode, simulate: FALSE);

		$this->assertEquals([
			'29710000 '.\journal\Operation::DEBIT.' 300.00',
			'78660000 '.\journal\Operation::CREDIT.' 300.00',
		], $this->describeLinked($eAsset, \journal\OperationAsset::AMORTIZATION), 'la reprise annuelle au 7866, rattachée à la fiche');

	}

	// ----- Le compte du produit -----

	/** En trésorerie, le prix se saisit depuis l'opération bancaire : le 7671 doit exister avant elle. */
	public function testCashAccountingCreatesTheProductAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$cFinancialYearAfter = \financialYear\FinancialYearLib::getOpenFinancialYears()->find(fn($eFinancialYear) => $eFinancialYear['endDate'] >= self::ENDED_DATE);

		if($this->assertDecorPresent($cFinancialYearAfter->count() === 2, 'les exercices 2026 et 2027 ouverts sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		foreach($cFinancialYearAfter as $eFinancialYear) {
			$this->removeAccount($eFinancialYear, '7671');
		}

		$eAsset = $this->createTitle('271');

		$this->setCash();

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->titleInput(), sale: FALSE);

		foreach($cFinancialYearAfter as $eFinancialYear) {
			$this->assertTrue($this->hasAccount($eFinancialYear, '7671'), 'le 7671 existe dans l\'exercice '.$eFinancialYear['startDate'].' après la sortie');
		}

		$this->assertEquals([
			'27100000 '.\journal\Operation::CREDIT.' 1000.00',
			'66710000 '.\journal\Operation::DEBIT.' 1000.00',
		], $this->describeLinked($eAsset), 'la sortie s\'écrit à la validation');

		$this->assertTrue(in_array($eAsset['id'], AssetLib::getForDisposalProduct($this->getStructure(), new \Search(['accountLabel' => '76710000']))->getIds()), 'la fiche se propose sous le 7671');
		$this->assertFalse(in_array($eAsset['id'], AssetLib::getForDisposalProduct($this->getStructure(), new \Search(['accountLabel' => '75700000']))->getIds()), 'et pas sous le 757');

		$eOperation = $this->insertProduct(self::ENDED_DATE);

		$this->assertEquals([], $this->getAttachErrors($eAsset, $eOperation), 'l\'opération bancaire 512 / 7671 se rattache');

		$eFinancialYearLater = $this->insertFinancialYearAfter($cFinancialYearAfter->last());

		\account\AccountLib::duplicateForFinancialYear($eFinancialYearLater);

		$this->assertTrue($this->hasAccount($eFinancialYearLater, '7671'), 'un exercice ouvert après la sortie hérite du 7671');

	}

	public function testCashReceiptsCreatesTheProductAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->removeAccount($this->eFinancialYear(), '7671');

		$eAsset = $this->createTitle('271');

		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::CASH_RECEIPTS, TRUE);

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->titleInput(), sale: FALSE);

		$this->assertTrue($this->hasAccount($this->eFinancialYear(), '7671'), 'le 7671 existe après la sortie');

		$eOperation = $this->insertProduct(self::ENDED_DATE);

		$this->assertEquals([], $this->getAttachErrors($eAsset, $eOperation), 'et le 7671 se rattache au livre des recettes, comme le 757');

	}

	/** À l'engagement, une vente que la sortie n'écrit pas se saisit ensuite au livre journal, sur le 7671. */
	public function testAccrualWithoutSaleCreatesTheProductAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->removeAccount($this->eFinancialYear(), '7671');

		$eAsset = $this->createTitle('271');

		AssetLib::disposeFromInput(AssetLib::getById($eAsset['id']), $this->titleInput(), sale: FALSE);

		$this->assertTrue(AssetLib::getDisposalProducts($eAsset)->empty(), 'la vente n\'est pas écrite');
		$this->assertTrue($this->hasAccount($this->eFinancialYear(), '7671'), 'mais le 7671 existe pour la saisir');

	}

	// ----- La liasse -----

	public function testTaxReturnCountsTheDisposalOnce(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271');

		$countDisposals = fn() => count(\taxReturn\FixedAssetLib::getDisposals($this->eFinancialYear(), AmortizationLib::getByFinancialYear($this->eFinancialYear(), 'asset')));

		$before = $countDisposals();

		AssetLib::disposeFromInput($eAsset, $this->titleInput(), sale: TRUE);

		$this->assertEquals($before + 1, $countDisposals(), 'la fiche seule, ses 6671 et 7671 rattachés n\'y ajoutent pas une cession sans fiche');

	}

	/** Sans dépréciation, la tuile part de la valeur d'entrée : 800 − 1 000, une moins-value à long terme. */
	public function testTileOfATitleWithoutDepreciation(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createTitle('271');

		AssetLib::disposeFromInput($eAsset, $this->titleInput(), sale: TRUE);

		$disposal = \taxReturn\FixedAssetLib::getAssetDisposal(AssetLib::getById($eAsset['id']), $this->eFinancialYear());

		$this->assertEquals(\taxReturn\FixedAssetLib::NOT_AMORTIZABLE, $disposal['rule'], 'un titre ne s\'amortit pas');
		$this->assertEquals(200.0, $disposal['amounts'][\taxReturn\FixedAssetLib::LONG_LOSS], 'moins-value à long terme de 200 €');

	}

	// ----- Le décor -----

	private function createTitle(string $class): Asset {

		return $this->createAsset(acquisitionVat: NULL, input: [
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'description' => 'Titres '.$class,
			'value' => self::VALUE,
			'acquisitionDate' => self::ACQUISITION_DATE,
			'startDate' => self::ACQUISITION_DATE,
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
			'resumeDate' => $this->eFinancialYear()['startDate'],
		]);

	}

	private function titleInput(array $values = []): array {

		return $values + $this->input([
			'amountSold' => (string)self::PRICE,
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]);

	}

	private function createDepreciation(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, string $way, string $type): void {

		// Sans build() : le formulaire de dépréciation borne le montant par la valeur à la clôture, que le décor
		// pose lui-même, et l'exercice clos qu'il vise n'accepte plus de saisie.
		DepreciationLib::create(new Depreciation([
			'asset' => AssetLib::getById($eAsset['id']),
			'financialYear' => $eFinancialYear,
			'amount' => self::DEPRECIATION,
			'type' => $type,
			'way' => $way,
			'reason' => 'Décor',
		]));

	}

	/** Les lignes rattachées à la fiche dans un mode, par compte, sens et montant. */
	private function describeLinked(Asset $eAsset, ?string $mode = NULL): array {

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['mode', 'operation' => ['accountLabel', 'type', 'amount']])
			->whereAsset($eAsset)
			->getCollection();

		$cOperation = new \Collection();

		foreach($cOperationAsset as $eOperationAsset) {

			$eOperation = $eOperationAsset['operation'];

			$isLinked = ($mode === NULL)
				? (\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::PRODUCT_ACCOUNT_CLASS) === FALSE or \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::RECOVERY_FINANCIAL_ON_ASSET_DEPRECIATION))
				: ($eOperationAsset['mode'] === $mode);

			if($isLinked) {
				$cOperation[] = $eOperation;
			}

		}

		return $this->describeEntries($cOperation);

	}

	private function removeAccount(\financialYear\FinancialYear $eFinancialYear, string $class): void {

		$cAccount = \account\Account::model()
			->select(['id', 'financialYear'])
			->whereFinancialYear($eFinancialYear)
			->whereClass($class)
			->getCollection();

		// Sans acceptDelete() : un compte du plan standard ne se supprime pas à l'écran, et le cas éprouve
		// justement l'exercice ouvert avant que le plan générique ne le porte.
		foreach($cAccount as $eAccount) {
			\account\AccountLib::delete($eAccount);
		}

	}

	private function hasAccount(\financialYear\FinancialYear $eFinancialYear, string $class): bool {

		return \account\Account::model()
			->whereFinancialYear($eFinancialYear)
			->whereClass($class)
			->exists();

	}

	private function setCash(): void {

		// Sans build() : le décor pose la tenue que le cas éprouve, sans passer par l'écran de l'exercice,
		// qui refuserait de la changer sur un exercice qui porte des écritures.
		\financialYear\FinancialYear::model()->update($this->eFinancialYear(), ['accountingType' => \financialYear\FinancialYear::CASH]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function insertProduct(string $date): \journal\Operation {

		$eOperation = new \journal\Operation([
			'financialYear' => $this->eFinancialYear(),
			'accountNumber' => '7671',
			'accountLabel' => \account\AccountLabelLib::pad('7671'),
			'date' => $date,
			'description' => 'Vente des titres, saisie depuis la banque',
			'amount' => self::PRICE,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 0.0,
			'vatRule' => \journal\Operation::VAT_0,
			'hash' => \journal\OperationLib::generateHash(),
		]);

		// Hors build() : seule la saisie construit `vatRule`, et le cas pose la ligne qu'il éprouve sans passer
		// par la grille d'affectation. La transaction de la méthode emporte la ligne.
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $eOperation;

	}

	/** Le rattachement du panneau, construit comme `doAttach` le construit. */
	private function getAttachErrors(Asset $eAsset, \journal\Operation $eOperation): array {

		$fw = new \FailWatch();

		new \journal\OperationAsset()->build(['mode', 'asset', 'operation', 'amount'], [
			'mode' => \journal\OperationAsset::DISPOSAL,
			'asset' => $eAsset['id'],
			'operation' => $eOperation['id'],
			'amount' => (string)$eOperation['amount'],
		]);

		return array_map(fn(array $fail) => $fail[1], $fw->get());

	}

	/** Un exercice qui suit le dernier, tel que l'ouverture le crée avant d'y dupliquer le plan. */
	private function insertFinancialYearAfter(\financialYear\FinancialYear $eFinancialYearLast): \financialYear\FinancialYear {

		$eFinancialYear = \financialYear\FinancialYear::model()
			->select(\financialYear\FinancialYear::model()->getProperties())
			->whereId($eFinancialYearLast['id'])
			->get();

		unset($eFinancialYear['id']);
		$eFinancialYear['startDate'] = date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' + 1 day'));
		$eFinancialYear['endDate'] = date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' + 1 year'));

		// Sans build() : l'ouverture d'un exercice crée aussi ses journaux et ses à-nouveaux, et le cas n'éprouve que
		// le plan qu'elle duplique. La transaction de la méthode emporte la ligne.
		\financialYear\FinancialYear::model()->insert($eFinancialYear);

		return $eFinancialYear;

	}

}
?>
