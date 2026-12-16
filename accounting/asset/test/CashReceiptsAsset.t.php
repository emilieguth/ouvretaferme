<?php
namespace asset;

/**
 * Au livre des recettes, la fiche porte le compte du bien, et ne se déprécie pas (chantier cession-immo, lot L27).
 *
 * Le registre du livre ne s'écrit pas au journal, et le livre n'a pas de clôture. Jusqu'ici la saisie forçait
 * le compte à 21, ce qui refusait sans message tout autre compte et rangeait un terrain parmi les biens
 * amortissables (`FixedAssetLib::getNature()`). La dotation, elle, ne s'écrit qu'à une clôture que le livre
 * n'a pas, et réduisait pourtant la valeur nette du registre sans jamais atteindre le journal.
 *
 * Décor : F1, celui de `SaleFixtureTest`, l'exercice 2026 posé tour à tour dans chacun des quatre régimes.
 *
 * Lancement : dev/test package=asset file=CashReceiptsAsset
 */
class CashReceiptsAssetTest extends SaleFixtureTest {

	public function testEachRegimeTheAssetKeepsItsAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			foreach(['2154' => TRUE, '211' => FALSE] as $accountNumber => $isAmortizable) {

				[$eAsset, $errors] = $this->build($accountingMode, $accountNumber);

				$this->assertEquals([], $errors, $regime.' : le compte '.$accountNumber.' est accepté');
				$this->assertEquals(\account\AccountLabelLib::pad($accountNumber), $eAsset['accountLabel'], $regime.' : la fiche porte le compte '.$accountNumber);
				$this->assertEquals($isAmortizable, \taxReturn\FixedAssetLib::getNature($eAsset['accountLabel']), $regime.' : nature du compte '.$accountNumber);

			}

		});

	}

	public function testEachRegimeTheRegisterOfTheBookHoldsOnlyAssets(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$refusals = [
				'131' => 'Asset::accountNumber.grant',
				'231' => 'Asset::accountNumber.cashReceipts',
				'2911' => 'Asset::accountNumber.cashReceipts',
			];

			foreach($refusals as $accountNumber => $fail) {

				[, $errors] = $this->build($accountingMode, $accountNumber);

				$this->assertEquals($isCashReceipts, in_array($fail, $errors), $regime.' : '.$fail.' sur le compte '.$accountNumber);

				// Un refus sans message ne s'affiche pas (`FailWatch::format()`) : l'écran ne disait rien
				$this->assertTrue(AlertUi::getError($fail) !== NULL, $fail.' a son message');

			}

		});

	}

	/**
	 * L'import construit ses propriétés dans l'ordre de ses clés : un numéro construit avant son compte
	 * s'abandonnait au livre, et la fiche partait en base sans numéro.
	 */
	public function testEachRegimeTheImportKeepsTheAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$eFinancialYear = $this->eFinancialYear();

			$eAccount = \account\Account::model()
				->select(['id', 'class'])
				->whereClass('2154')
				->whereFinancialYear($eFinancialYear)
				->get();

			$this->assertTrue($eAccount->notEmpty(), $regime.' : le décor porte un compte 2154');

			$description = 'Import '.$regime.' '.uniqid();

			CsvLib::importAssets($eFinancialYear, [[
				'accountId' => $eAccount['id'],
				'account' => '2154',
				'description' => $description,
				'value' => 1200.0,
				'residualValue' => 0.0,
				'economicMode' => Asset::WITHOUT,
				'economicDuration' => NULL,
				'fiscalMode' => Asset::WITHOUT,
				'fiscalDuration' => 60,
				'economicAmortization' => 0.0,
				'acquisitionDate' => $eFinancialYear['startDate'],
				'startDate' => $eFinancialYear['startDate'],
			]]);

			$eAsset = Asset::model()
				->select(['accountNumber', 'accountLabel'])
				->whereDescription($description)
				->get();

			$this->assertEquals(['2154', '21540000'], [$eAsset['accountNumber'], $eAsset['accountLabel']], $regime.' : la fiche importée porte son compte et son numéro');

		});

	}

	/**
	 * Au livre, la plus-value d'une cession se calcule sur des amortissements linéaires réputés
	 * (CGI art. 64 bis, I ; CGI art. 50-0, 1 ; CGI art. 102 ter, 1) : la durée se demande pour un bien qui se
	 * déprécie, le mode suit le compte, et la mise en service se saisit, l'acquisition en tenant lieu à défaut.
	 * Ailleurs, rien ne change.
	 */
	public function testEachRegimeTheBookAsksTheFiscalDuration(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$startDate = $this->eFinancialYear()['startDate'];
			$startDateLater = date('Y-m-d', strtotime($startDate.' +2 months'));

			// À l'engagement, le formulaire n'ouvre la durée fiscale qu'avec un mode : sans mode, il ne la poste pas
			$duration = fn(string $fiscalDuration) => $isCashReceipts ? ['fiscalDuration' => $fiscalDuration] : [];

			[$eAsset, $errors] = $this->build($accountingMode, '2154', $duration('10') + ['startDate' => $startDateLater]);

			$this->assertEquals([], $errors, $regime.' : un bien qui se déprécie est accepté');
			$this->assertEquals(
				$isCashReceipts ? [Asset::LINEAR, 120, $startDateLater] : [Asset::WITHOUT, NULL, $startDateLater],
				[$eAsset['fiscalMode'], $eAsset['fiscalDuration'], $eAsset['startDate']],
				$regime.' : mode, durée et mise en service'
			);

			[, $errors] = $this->build($accountingMode, '2154', $duration(''));

			$this->assertEquals($isCashReceipts, in_array('Asset::fiscalDuration.missing', $errors), $regime.' : la durée est due au livre');

			[, $errors] = $this->build($accountingMode, '2154', $duration('0'));

			$this->assertEquals($isCashReceipts, in_array('Asset::fiscalDuration.unexpected', $errors), $regime.' : une durée nulle est refusée au livre');

			// La sortie fiscale d'un bien du livre (`doUpdateFiscal`) ne construit pas de durée économique à recopier :
			// une durée vidée, en années, doit y rester absente
			if($isCashReceipts) {

				[$eAssetFiscal] = $this->build($accountingMode, '2154', $duration('10'));
				AssetLib::create($eAssetFiscal);

				$fw = new \FailWatch();
				$eAssetFiscal->build(AssetLib::getPropertiesUpdateFiscal(), [
					'acquisitionDate' => $startDate,
					'startDate' => $startDate,
					'fiscalDuration' => '',
					'fiscalDurationScale' => 'year',
				]);
				$errors = array_map(fn(array $fail) => $fail[1], $fw->get());

				$this->assertEquals(
					[TRUE, FALSE],
					[in_array('Asset::fiscalDuration.missing', $errors), in_array('Asset::fiscalDuration.unexpected', $errors)],
					$regime.' : à la sortie fiscale, une durée vidée est absente, pas nulle'
				);

			}

			[$eAsset, $errors] = $this->build($accountingMode, '211', $duration('10'));

			$this->assertEquals([], $errors, $regime.' : un terrain est accepté');
			$this->assertEquals([Asset::WITHOUT, NULL], [$eAsset['fiscalMode'], $eAsset['fiscalDuration']], $regime.' : un terrain n\'a ni mode ni durée');

			if($isCashReceipts) {

				[$eAsset] = $this->build($accountingMode, '2154', ['startDate' => '']);

				$this->assertEquals($eAsset['acquisitionDate'], $eAsset['startDate'], $regime.' : sans mise en service postée, l\'acquisition en tient lieu');

			}

			foreach(['Asset::fiscalDuration.missing', 'Asset::fiscalDuration.unexpected'] as $fail) {
				$this->assertTrue(AlertUi::getError($fail) !== NULL, $fail.' a son message');
			}

		});

	}

	public function testEachRegimeTheBookOffersNoDepreciation(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		// La fiche se saisit à l'engagement, où le compte 2154 ouvre un plan, puis l'exercice change de tenue
		$this->setRegime($this->eFinancialYear(), \financialYear\FinancialYear::ACCOUNTING, TRUE);
		$eAsset = $this->createAsset();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eAsset) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			foreach([Depreciation::DOTATION, Depreciation::RECOVERY] as $way) {

				$eDepreciation = new Depreciation([
					'asset' => $eAsset,
					'financialYear' => $this->eFinancialYear(),
					'way' => $way,
				]);

				$this->assertEquals($accountingMode === \financialYear\FinancialYear::ACCOUNTING, $eDepreciation->acceptCreate(), $regime.' : '.$way);

			}

		});

	}

	/**
	 * Le registre du livre (`AmortizationLib::getCashReceiptsRegister()`) tient une ligne par fiche, groupée par
	 * compte, et compte dans ses totaux le bien sorti dans l'année, qui reste à son registre. Il ne lit que les
	 * lignes qu'il reçoit et l'année : aucun régime n'y change rien, d'où un cas unique.
	 */
	public function testTheCashReceiptsRegisterHoldsEveryAsset(): void {

		$this->setClock('2026-06-15 12:00:00');

		$eFinancialYear = new \financialYear\FinancialYear(['startDate' => '2026-01-01', 'endDate' => '2026-12-31']);

		$row = fn(string $accountLabel, Asset $eAsset) => [
			'accountLabel' => $accountLabel,
			'accountDescription' => 'Compte '.$accountLabel,
			'asset' => $eAsset,
		];

		$eAssetTractor = new Asset(['id' => 1, 'acquisitionDate' => '2025-07-01', 'startDate' => '2025-07-01', 'value' => 12000.0, 'fiscalDuration' => 120, 'endedDate' => NULL]);
		$eAssetTrailer = new Asset(['id' => 2, 'acquisitionDate' => NULL, 'startDate' => '2026-02-01', 'value' => 3000.5, 'fiscalDuration' => 60, 'endedDate' => '2026-03-20']);
		$eAssetLand = new Asset(['id' => 3, 'acquisitionDate' => '2026-12-31', 'startDate' => '2027-01-15', 'value' => 20000.0, 'fiscalDuration' => NULL, 'endedDate' => '2027-02-01']);
		$eAssetBarn = new Asset(['id' => 4, 'acquisitionDate' => '2027-01-10', 'startDate' => '2027-01-10', 'value' => 50000.0, 'fiscalDuration' => 240, 'endedDate' => NULL]);
		$eAssetHoe = new Asset(['id' => 5, 'acquisitionDate' => NULL, 'startDate' => '2027-03-01', 'value' => 800.0, 'fiscalDuration' => 36, 'endedDate' => NULL]);

		$register = AmortizationLib::getCashReceiptsRegister(AmortizationLib::applyEnteredByFinancialYear([
			$row('21540000', $eAssetTractor),
			$row('21540000', $eAssetTrailer),
			$row('21100000', $eAssetLand),
			$row('21310000', $eAssetBarn),
			$row('21540000', $eAssetHoe),
		], $eFinancialYear), $eFinancialYear);

		$this->assertEquals(['21540000', '21100000'], array_column($register['accounts'], 'accountLabel'), 'un groupe par compte, dans l\'ordre du registre, sans le bâtiment acquis après l\'année');
		$this->assertEquals(2, count($register['accounts']['21540000']['lines']), 'une ligne par fiche, sans la houe mise en service après l\'année et sans date d\'acquisition');
		$this->assertEquals(1, count($register['accounts']['21100000']['lines']), 'le terrain acquis le dernier jour de l\'année y entre, sa mise en service après elle n\'y change rien');
		$this->assertEquals(15000.5, $register['accounts']['21540000']['total'], 'le bien sorti compte au total de son compte');
		$this->assertEquals(35000.5, $register['total'], 'le total général compte toutes les fiches');
		$this->assertEquals(TRUE, $register['hasDisposal'], 'une sortie dans l\'année pose la colonne');
		$this->assertEquals(TRUE, $register['accounts']['21540000']['lines'][1]['isDisposed'], 'sorti le 20/03/2026');
		$this->assertEquals(FALSE, $register['accounts']['21100000']['lines'][0]['isDisposed'], 'une sortie après l\'année n\'est pas de cette année');

		$register = AmortizationLib::getCashReceiptsRegister([$row('21540000', $eAssetTractor)], $eFinancialYear);

		$this->assertEquals(FALSE, $register['hasDisposal'], 'sans sortie, pas de colonne');

	}

	/**
	 * Ce que poste le formulaire de chaque tenue (`RegisterUi`) : au livre, ni numéro de compte, ni valeur
	 * résiduelle, ni mode, la fiche les déduisant, mais la durée fiscale, que `$input` complète ou remplace.
	 */
	private function build(string $accountingMode, string $accountNumber, array $input = []): array {

		$eFinancialYear = $this->eFinancialYear();

		$input += [
			'description' => 'Bien '.$accountNumber,
			'accountNumber' => $accountNumber,
			'value' => '1200',
			'acquisitionDate' => $eFinancialYear['startDate'],
			'acquisitionVat' => '1',
			'startDate' => $eFinancialYear['startDate'],
		];

		if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
			$input += [
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'residualValue' => '0',
				'economicMode' => Asset::WITHOUT,
				'fiscalMode' => Asset::WITHOUT,
			];
		} else {
			$input += [
				'fiscalDuration' => '5',
				'fiscalDurationScale' => 'year',
			];
		}

		$fw = new \FailWatch();

		$eAsset = new Asset();
		$eAsset->build(AssetLib::getPropertiesCreate(), $input);

		return [$eAsset, array_map(fn(array $fail) => $fail[1], $fw->get())];

	}

}
?>
