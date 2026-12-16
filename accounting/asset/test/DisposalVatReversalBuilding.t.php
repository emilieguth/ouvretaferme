<?php
namespace asset;

/**
 * Le reversement de la TVA déduite sur un immeuble vendu sans TVA (chantier cession-immo, lot L5, plan v3
 * du 13/10/2026).
 *
 * Un immeuble immobilisé régularise sa déduction par vingtième pendant vingt années, dont celle où il
 * commence à être utilisé (article 207 de l'annexe II au CGI, II-1 et II-3 ; article L231-31 du CIBS au
 * 1er janvier 2027). Cédé sans que la cession soit soumise à la taxe, il reverse la somme des régularisations
 * des années restantes de la période, comptées avec un coefficient de taxation nul (même article, III-1-1°
 * et III-2-1°). L'année de la cession est une année de la période où le bien a servi : restent les
 * suivantes. Mis en service en 2020, vendu en 2026, il reverse donc 2039 − 2026 = 13 vingtièmes.
 *
 * La vente sans TVA se lit sur son taux, 0 % (décision du 13/10, Q1). Le taux est celui que
 * `AssetLib::getDisposalVatRate()` choisit, que la page et la sortie lisent toutes deux.
 *
 * Décor : F1, exercice 2026 ouvert, à l'engagement, assujetti, sur les débits (`SaleFixtureTest`). La fiche
 * est un bâtiment au 2131, reprise sur l'exercice 2026, sans amortissement pour que la sortie ne porte que
 * ce que le cas éprouve.
 *
 * Lancement : dev/test package=asset file=DisposalVatReversalBuilding
 */
class DisposalVatReversalBuildingTest extends SaleFixtureTest {

	private const VALUE = 100000.0;
	private const START_DATE = '2020-03-01';

	/** La taxe initiale d'un bâtiment déduit sans pièce liée : la valeur au taux normal, 20 000 €. */
	private const ACQUISITION_TAX = 20000.0;

	/** 13 vingtièmes de la taxe initiale. */
	private const REVERSAL = 13000.0;

	// ----- Ce qui est dû -----

	public function testExemptSaleReversesTheRemainingTwentieths(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			// La fiche se saisit en comptabilité complète : au livre des recettes, son compte 21 ne passe pas le
			// contrôle de cohérence de la saisie.
			$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, TRUE);
			$eAsset = $this->createBuilding();

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$this->disposeAndWrite($eAsset, $this->saleInput(), sale: $this->eFinancialYear()->isCashReceipts() === FALSE);

			$expected = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING and $hasVat) ? self::REVERSAL : 0.0;

			$this->assertEquals($expected, $this->getReversal($eAsset), $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : '.($expected > 0 ? '13 vingtièmes de la taxe initiale' : 'aucune OD, faute de bilan ou de TVA'));

			if($expected > 0) {
				$this->assertEquals($expected, $this->getCharge($eAsset), 'contre une charge au 6352 du même montant');
			}

		});

	}

	public function testNothingIsDueWhenTheSaleIsNotExempt(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();

		$this->disposeAndWrite($eAsset, $this->saleInput(['vatRate' => '20', 'vatReversal' => '5000']), sale: TRUE);

		$this->assertEquals(0.0, $this->getReversal($eAsset), 'une vente taxée ne reverse rien, et le montant posté est ignoré');

	}

	public function testNothingIsDueOnceThePeriodIsOver(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding(['startDate' => '2005-03-01', 'acquisitionDate' => '2005-03-01']);

		$this->disposeAndWrite($eAsset, $this->saleInput(), sale: TRUE);

		$this->assertEquals(0.0, $this->getReversal($eAsset), 'mis en service en 2005, la période finit en 2024');

	}

	public function testNothingIsDueWithoutDeduction(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding(acquisitionVat: FALSE);

		$this->disposeAndWrite($eAsset, $this->saleInput(), sale: TRUE);

		$this->assertEquals(0.0, $this->getReversal($eAsset), 'rien n\'a été déduit, rien n\'est reversé');

	}

	public function testNothingIsDueOnAnExemptMovable(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding(['accountNumber' => '2154', 'accountLabel' => '21540000']);

		$this->disposeAndWrite($eAsset, $this->saleInput(), sale: TRUE);

		$this->assertEquals(0.0, $this->getReversal($eAsset), 'un meuble vendu à 0 % n\'entre pas dans le lot');

	}

	public function testNothingIsDueWithoutAnyDate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();

		// Sans build() : la saisie refuse une fiche sans date, que des reprises anciennes portent pourtant.
		Asset::model()->update($eAsset, ['startDate' => NULL, 'acquisitionDate' => NULL]);
		$eAsset = AssetLib::getById($eAsset['id']);

		$this->assertEquals(NULL, $this->getProposed($eAsset, $this->saleInput(), sale: TRUE), 'sans aucune date, la période ne se compte pas : pas de champ');

		$this->disposeAndWrite($eAsset, $this->saleInput(), sale: TRUE);

		$this->assertEquals(0.0, $this->getReversal($eAsset), 'ni d\'écriture');

	}

	// ----- Le point de départ -----

	public function testOriginFallsBackOnAcquisition(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetWithoutStart = $this->createBuilding();

		// Sans build() : la saisie exige une date de mise en service, qu'une fiche reprise peut ne pas porter.
		Asset::model()->update($eAssetWithoutStart, ['startDate' => NULL]);

		$this->assertEquals(self::REVERSAL, $this->getProposed(AssetLib::getById($eAssetWithoutStart['id']), $this->saleInput(), sale: TRUE), 'sans mise en service, la période part de l\'acquisition en 2020');

		$eAssetStartedBefore = $this->createBuilding();

		// Sans build() : la saisie refuse une mise en service antérieure à l'acquisition, que le cas éprouve.
		Asset::model()->update($eAssetStartedBefore, ['startDate' => '2019-06-01']);

		$this->assertEquals(self::REVERSAL, $this->getProposed(AssetLib::getById($eAssetStartedBefore['id']), $this->saleInput(), sale: TRUE), 'une mise en service avant l\'acquisition ne compte pas : 2020, et non 2019');

	}

	// ----- Le montant -----

	public function testUnknownDeductionShowsTheFieldAtZero(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding(acquisitionVat: NULL);

		$this->assertEquals(0.0, $this->getProposed($eAsset, $this->saleInput(), sale: TRUE), 'TVA d\'achat inconnue et sans pièce : le champ s\'affiche à 0');

		$this->disposeAndWrite($eAsset, $this->saleInput(), sale: TRUE);

		$this->assertEquals(0.0, $this->getReversal($eAsset), 'et rien ne s\'écrit sans montant saisi');

	}

	public function testEnteredAmountIsWritten(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();

		$this->disposeAndWrite($eAsset, $this->saleInput(['vatReversal' => '12345.67']), sale: TRUE);

		$this->assertEquals(12345.67, $this->getReversal($eAsset), 'le montant corrigé remplace le défaut');

	}

	public function testNegativeAmountIsRefused(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();

		$refusal = $this->getRefusal(fn() => AssetLib::dispose($eAsset, $this->saleInput(['vatReversal' => '-10']), simulate: TRUE, sale: TRUE));

		$this->assertEquals('asset\\Asset::vatReversal.check', $refusal, 'un montant négatif est refusé');

		$refusal = $this->getRefusal(fn() => AssetLib::dispose(AssetLib::getById($eAsset['id']), $this->saleInput(['vatReversal' => '100000000']), simulate: TRUE, sale: TRUE));

		$this->assertEquals('asset\\Asset::vatReversal.check', $refusal, 'un montant que l\'écriture ne peut pas porter aussi');

	}

	public function testPartialDisposalReversesItsShare(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();

		AssetLib::disposeFromInput($eAsset, $this->saleInput(['disposedValue' => (string)(self::VALUE / 4)]), sale: TRUE);

		$this->assertEquals(round(self::REVERSAL / 4, 2), $this->getReversal($eAsset), 'le quart cédé reverse le quart');

	}

	public function testSimulationProposesWhatTheDisposalWrites(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();

		$proposed = $this->getProposed($eAsset, $this->saleInput(), sale: TRUE);

		$this->disposeAndWrite(AssetLib::getById($eAsset['id']), $this->saleInput(), sale: TRUE);

		$this->assertEquals(self::REVERSAL, $proposed, 'le champ propose 13 vingtièmes');
		$this->assertEquals($proposed, $this->getReversal($eAsset), 'et la sortie écrit ce que l\'aperçu montrait');

		$search = new \Search(['minDate' => self::ENDED_DATE, 'maxDate' => self::ENDED_DATE, 'financialYear' => new \financialYear\FinancialYear()]);
		$this->assertEquals(self::REVERSAL, \vat\RawLib::vatReversal($search, 2), 'que la ligne 0600 de la déclaration reprend');

	}

	// ----- Un seul taux pour la page et la sortie -----

	/**
	 * (a) À l'engagement, la case « créer les écritures » décochée : la vente n'est pas écrite par le panneau
	 * et son produit n'est pas encore au journal. Le taux posté, que le groupe garde caché, ne vaut pas.
	 */
	public function testUncheckedSaleOperationIgnoresThePostedRate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();

		$this->assertEquals(NULL, $this->getProposed($eAsset, $this->saleInput(), sale: FALSE), 'aucun champ');

		$this->disposeAndWrite(AssetLib::getById($eAsset['id']), $this->saleInput(), sale: FALSE);

		$this->assertEquals(0.0, $this->getReversal($eAsset), 'et rien d\'écrit');

	}

	/**
	 * (b) Le produit déjà comptabilisé depuis la banque à 0 % : le panneau ne poste pas de taux, c'est celui
	 * du produit qui vaut, pour le champ comme pour l'écriture.
	 */
	public function testProductAlreadyBookedAtZeroGivesTheRate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();

		$this->attachProduct($eAsset, $this->insertProduct(0.0));
		$eAsset = AssetLib::getById($eAsset['id']);

		$input = $this->saleInput();
		unset($input['vatRate']);

		$this->assertEquals(self::REVERSAL, $this->getProposed($eAsset, $input, sale: FALSE), 'le champ s\'affiche avec le défaut');

		$this->disposeAndWrite(AssetLib::getById($eAsset['id']), $input, sale: FALSE);

		$this->assertEquals(self::REVERSAL, $this->getReversal($eAsset), 'et la sortie l\'écrit');

	}

	/** En trésorerie, le panneau demande le taux d'un immeuble sans le proposer (décision du 13/10, Q3). */
	public function testCashAccountingAsksTheRate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();

		// Sans build() : le décor pose la tenue que le cas éprouve, sans passer par l'écran de l'exercice,
		// qui refuserait de la changer sur un exercice qui porte des écritures.
		\financialYear\FinancialYear::model()->update($this->eFinancialYear(), ['accountingType' => \financialYear\FinancialYear::CASH]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);
		$this->setVatChargeability(\structure\Configuration::CASH);

		$this->assertEquals(NULL, AssetLib::getSaleVatRateCashAccounting($this->eStructure, $eAsset, self::ENDED_DATE), 'aucun taux proposé pour un immeuble');

		$input = $this->saleInput(['vatRate' => '']);

		$this->assertEquals(NULL, $this->getProposed($eAsset, $input, sale: FALSE), 'sans taux saisi, aucun champ');

		$this->assertEquals(self::REVERSAL, $this->getProposed(AssetLib::getById($eAsset['id']), $this->saleInput(), sale: FALSE), 'saisi à 0 %, le champ s\'affiche');

		$this->disposeAndWrite(AssetLib::getById($eAsset['id']), $this->saleInput(), sale: FALSE);

		$this->assertEquals(self::REVERSAL, $this->getReversal($eAsset), 'et la sortie écrit le reversement');

	}

	public function testCashAccountingRefusesTheDisposalWithoutRate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createBuilding();

		// Sans build() : comme au cas précédent, la tenue posée sur un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($this->eFinancialYear(), ['accountingType' => \financialYear\FinancialYear::CASH]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);
		$this->setVatChargeability(\structure\Configuration::CASH);

		// `dispose()` seul : le refus tombe avant sa transaction, alors que le rollBack() de `disposeFromInput()`
		// fermerait celle du test.
		$refusal = $this->getRefusal(fn() => AssetLib::dispose($eAsset, $this->saleInput(['vatRate' => '']), simulate: FALSE));

		$this->assertEquals('asset\\Asset::vatRate.missing', $refusal, 'la sortie ne s\'écrit pas sans le taux qui décide du reversement');

	}

	// ----- Le rendu du groupe -----

	public function testGroupIsRenderedOnlyWhenItChanges(): void {

		$state = fn(string $shown, ?string $default, ?string $entered) => [
			'vatReversalShown' => $shown,
			'vatReversalDefault' => $default ?? '',
			'vatReversal' => $entered ?? '',
		];

		$this->assertTrue(AssetLib::isVatReversalRender($state('0', NULL, NULL), self::REVERSAL), 'masqué, et un reversement devient dû : on l\'affiche');
		$this->assertTrue(AssetLib::isVatReversalRender($state('1', '13000', '13000'), NULL), 'affiché, et plus rien n\'est dû : on le masque');
		$this->assertFalse(AssetLib::isVatReversalRender($state('0', NULL, NULL), NULL), 'masqué et rien de dû : rien à faire');
		$this->assertFalse(AssetLib::isVatReversalRender($state('1', '13000', '1300'), 1300.0), 'une frappe dans le champ ne le redessine pas');
		$this->assertFalse(AssetLib::isVatReversalRender($state('1', '13000', ''), 13000.0), 'un champ vidé non plus');
		$this->assertFalse(AssetLib::isVatReversalRender($state('1', '13000', ''), 12000.0), 'ni quand le défaut change : la saisie reprend peut-être');
		$this->assertTrue(AssetLib::isVatReversalRender($state('1', '13000', '13000'), 12000.0), 'resté au défaut, le champ suit un défaut qui change avec la date');
		$this->assertFalse(AssetLib::isVatReversalRender($state('1', '13000', '12500'), 12500.0), 'corrigé, il garde la saisie');

	}

	// ----- Outils -----

	private function createBuilding(array $input = [], ?bool $acquisitionVat = TRUE): Asset {

		return $this->createAsset($acquisitionVat, $input + [
			'accountNumber' => '2131',
			'accountLabel' => '21310000',
			'description' => 'Bâtiment vendu',
			'value' => self::VALUE,
			'acquisitionDate' => self::START_DATE,
			'startDate' => self::START_DATE,
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'resumeDate' => $this->eFinancialYear()['startDate'],
		]);

	}

	private function saleInput(array $values = []): array {

		return $values + $this->input([
			'vatRate' => '0',
			'thirdParty' => (string)$this->eThirdParty()['id'],
		]);

	}

	/** Le montant que la page proposerait, lu sur la simulation comme `calculateDispose` le lit. */
	private function getProposed(Asset $eAsset, array $input, bool $sale): ?float {

		$cOperation = AssetLib::dispose($eAsset, $input, simulate: TRUE, sale: $sale);

		return AssetLib::getVatReversalProposed($eAsset, $input, $sale, $cOperation, 1.0);

	}

	private function disposeAndWrite(Asset $eAsset, array $input, bool $sale): void {

		AssetLib::disposeFromInput($eAsset, $input, $sale);

	}

	private function getReversal(Asset $eAsset): float {

		return $this->sumLinked($eAsset, \account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS, \journal\Operation::CREDIT);

	}

	private function getCharge(Asset $eAsset): float {

		return $this->sumLinked($eAsset, (string)\account\AccountSetting::CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS, \journal\Operation::DEBIT);

	}

	private function sumLinked(Asset $eAsset, string $class, string $type): float {

		$cOperation = \journal\OperationAsset::model()
			->select(['operation' => ['accountLabel', 'type', 'amount']])
			->whereAsset($eAsset)
			->whereMode(\journal\OperationAsset::DISPOSAL)
			->getCollection()
			->getColumnCollection('operation')
			->find(fn($eOperation) => \account\AccountLabelLib::isFromClass($eOperation['accountLabel'], $class) and $eOperation['type'] === $type);

		return round($cOperation->sum('amount'), 2);

	}

	private function insertProduct(float $vatRate): \journal\Operation {

		$eOperation = new \journal\Operation([
			'financialYear' => $this->eFinancialYear(),
			'accountNumber' => '757',
			'accountLabel' => \account\AccountLabelLib::pad('757'),
			'date' => self::ENDED_DATE,
			'description' => 'Vente du bâtiment, saisie depuis la banque',
			'amount' => self::AMOUNT,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => $vatRate,
			'vatRule' => \journal\Operation::VAT_STD_COLLECTED,
			'hash' => \journal\OperationLib::generateHash(),
		]);

		// Hors build() : seule la saisie construit `vatRule`, et le cas pose la ligne qu'il éprouve sans passer
		// par la grille d'affectation. La transaction de la méthode emporte la ligne.
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $eOperation;

	}

	/** Le rattachement du panneau, construit comme `doAttach` le construit. */
	private function attachProduct(Asset $eAsset, \journal\Operation $eOperation): void {

		$fw = new \FailWatch();

		$eOperationAsset = new \journal\OperationAsset();
		$eOperationAsset->build(['mode', 'asset', 'operation', 'amount'], [
			'mode' => \journal\OperationAsset::DISPOSAL,
			'asset' => $eAsset['id'],
			'operation' => $eOperation['id'],
			'amount' => (string)$eOperation['amount'],
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('rattachement du décor refusé : '.json_encode($fw->get())));

		AssetLib::attach($eOperationAsset);

	}

}
?>
