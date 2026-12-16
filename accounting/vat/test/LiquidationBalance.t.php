<?php
namespace vat;

/**
 * L'équilibre de l'écriture de liquidation sur les cases que l'utilisateur peut saisir ou que le journal porte
 * sans écriture d'origine : les omissions de déduction (case 0059 : ligne 21 de la CA3, ligne 20 du 3517-AGR et
 * du 3517-S, article 208 de l'annexe II au CGI) et la TVA antérieurement déduite à reverser saisie à la main
 * (case 0600). Chacune entre dans le montant à payer ou le crédit : l'écriture doit en solder la contrepartie,
 * sans quoi elle part déséquilibrée et `createOperations()` la refuse.
 *
 * Test auto-contenu : écrit ses pièces sur une date isolée, dans la transaction annulée de `AccountingTest`.
 *
 * Lancement : dev/test package=vat file=LiquidationBalance
 */
class LiquidationBalanceTest extends \account\AccountingTest {

	const DATE = '2026-08-26'; // fenêtre isolée : aucune autre écriture ce jour-là
	const OMISSION = 88.17;

	private bool $ready = FALSE;

	public function init(): void {

		parent::init();

		// Les déclarations lisent le pays, le régime et l'assujettissement : la structure entière.
		$this->eStructure = \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get();

		$this->ready = (
			$this->financialYear()->notEmpty() and
			\asset\AssetFixtureTest::getUserByStructure($this->eStructure)->notEmpty()
		);

	}

	public function setUp(): void {

		parent::setUp();

		if($this->ready) {
			// Les écritures portent leur auteur, l'utilisateur connecté, que la ligne de commande n'a pas.
			\user\ConnectionLib::setOnline(\asset\AssetFixtureTest::getUserByStructure($this->eStructure));
		}

	}

	private function requireDecor(): bool {

		return $this->assertDecorPresent($this->ready, 'un exercice 2026 et un membre sur la structure '.self::STRUCTURE.', que le décor (FixtureLib) pose');

	}

	private function financialYear(): \financialYear\FinancialYear {

		foreach(\financialYear\FinancialYearLib::getAll() as $e) {
			if(str_starts_with($e['startDate'], '2026')) {
				return $e;
			}
		}

		return new \financialYear\FinancialYear();

	}

	private function search(): \Search {

		return new \Search(['minDate' => self::DATE, 'maxDate' => self::DATE, 'financialYear' => new \financialYear\FinancialYear()]);

	}

	/**
	 * Le formulaire applicable et la tenue se lisent sur l'exercice : les valeurs se posent sur une copie, que
	 * les appels reçoivent en deuxième argument. La liquidation ne lit ni la tenue ni l'assujettissement, que le
	 * parcours des régimes éprouve ; le livre des recettes ne la comptabilise pas (`Declaration::acceptAccount()`).
	 */
	private function setVatSettings(string $accountingMode, string $vatFrequency = \financialYear\FinancialYear::QUARTERLY): void {

		$eFinancialYear = clone $this->financialYear();
		$eFinancialYear['accountingMode'] = $accountingMode;
		$eFinancialYear['vatSystem'] = \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE;
		$eFinancialYear['vatFrequency'] = $vatFrequency;

		$this->eStructure['eFinancialYear'] = $eFinancialYear;

	}

	/** L'achat d'une immobilisation dont la TVA n'avait pas été déduite, saisi dans la période. */
	private function writeAssetPurchase(float $tax): void {

		$values = [
			'financialYear' => $this->financialYear()['id'],
			'date' => self::DATE,
			'description' => 'Achat dont la TVA a été omise',
			'hash' => \journal\OperationLib::generateHash(),
			'vatRule' => \journal\Operation::VAT_STD,
		];

		$eOperationAsset = \journal\OperationLib::createFromValues($values + [
			'accountNumber' => '2154',
			'accountLabel' => \account\AccountLabelLib::pad('2154'),
			'amount' => round($tax * 5, 2),
			'type' => \journal\Operation::DEBIT,
			'vatRate' => 20.0,
		]);

		// La TVA se lit par l'écriture qu'elle accompagne (`accountTaxUnder()`) : la ligne de 44562 la nomme
		\journal\OperationLib::createFromValues($values + [
			'accountNumber' => \account\AccountSetting::VAT_ASSET_CLASS,
			'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_ASSET_CLASS),
			'amount' => $tax,
			'type' => \journal\Operation::DEBIT,
			'vatRate' => 20.0,
			'operation' => $eOperationAsset['id'],
		]);

		\journal\OperationLib::createFromValues($values + [
			'accountNumber' => '512',
			'accountLabel' => \account\AccountLabelLib::pad('512'),
			'amount' => round($tax * 6, 2),
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 0.0,
		]);

	}

	/** Un reversement saisi à la main, comme une déduction opérée à tort (notice 3310-CA3-SD 2026, ligne 15). */
	private function writeManualReversal(float $amount): void {

		$hash = \journal\OperationLib::generateHash();

		foreach([['6352', \journal\Operation::DEBIT], [\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS, \journal\Operation::CREDIT]] as [$class, $type]) {
			\journal\OperationLib::createFromValues([
				'financialYear' => $this->financialYear()['id'],
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => self::DATE,
				'description' => 'Reversement saisi à la main',
				'amount' => $amount,
				'type' => $type,
				'hash' => $hash,
			]);
		}

	}

	/** Une vente de 1 000 € HT à 20 %, dont le 4457 passé porte `$tax` au lieu des 200 € de la base × taux. */
	private function writeSale(float $tax): void {

		$values = [
			'financialYear' => $this->financialYear()['id'],
			'date' => self::DATE,
			'description' => 'Vente à 20 %',
			'hash' => \journal\OperationLib::generateHash(),
			'vatRule' => \journal\Operation::VAT_STD,
		];

		$eOperationSale = \journal\OperationLib::createFromValues($values + [
			'accountNumber' => '7011',
			'accountLabel' => \account\AccountLabelLib::pad('7011'),
			'amount' => 1000.0,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 20.0,
		]);

		\journal\OperationLib::createFromValues($values + [
			'accountNumber' => \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT,
			'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT),
			'amount' => $tax,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 20.0,
			'operation' => $eOperationSale['id'],
		]);

		\journal\OperationLib::createFromValues($values + [
			'accountNumber' => '512',
			'accountLabel' => \account\AccountLabelLib::pad('512'),
			'amount' => round(1000.0 + $tax, 2),
			'type' => \journal\Operation::DEBIT,
			'vatRate' => 0.0,
		]);

	}

	/**
	 * La même vente que `writeSale()`, facturée au client puis réglée : le produit et le 4457 face au 411, puis le
	 * règlement du 411 par la banque, le même jour.
	 */
	private function writeSaleOnCredit(float $tax): void {

		$values = [
			'financialYear' => $this->financialYear()['id'],
			'date' => self::DATE,
			'description' => 'Vente à 20 % facturée',
			'hash' => \journal\OperationLib::generateHash(),
			'vatRule' => \journal\Operation::VAT_STD,
		];

		$eOperationSale = \journal\OperationLib::createFromValues($values + [
			'accountNumber' => '7011',
			'accountLabel' => \account\AccountLabelLib::pad('7011'),
			'amount' => 1000.0,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 20.0,
		]);

		\journal\OperationLib::createFromValues($values + [
			'accountNumber' => \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT,
			'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT),
			'amount' => $tax,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 20.0,
			'operation' => $eOperationSale['id'],
		]);

		\journal\OperationLib::createFromValues($values + [
			'accountNumber' => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS,
			'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS),
			'amount' => round(1000.0 + $tax, 2),
			'type' => \journal\Operation::DEBIT,
			'vatRate' => 0.0,
		]);

		$values['description'] = 'Règlement de la vente à 20 %';
		$values['hash'] = \journal\OperationLib::generateHash();
		$values['vatRule'] = \journal\Operation::VAT_STD;

		foreach([['512', \journal\Operation::DEBIT], [\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, \journal\Operation::CREDIT]] as [$class, $type]) {
			\journal\OperationLib::createFromValues($values + [
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'amount' => round(1000.0 + $tax, 2),
				'type' => $type,
				'vatRate' => 0.0,
			]);
		}

	}

	private function liquidate(array $input, string $cerfa = Declaration::CA3): array {

		$eDeclaration = new Declaration([
			'from' => self::DATE,
			'to' => self::DATE,
			'cerfa' => $cerfa,
			'refundEvent' => NULL,
			'cerfaYear' => 2026,
			'data' => [],
			'financialYear' => $this->eStructure['eFinancialYear'],
		]);

		$eDeclaration['data'] = VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $this->search(), precision: 2, input: $input, eDeclaration: $eDeclaration);

		return VatLib::generateOperationsFromDeclaration($this->eStructure, $eDeclaration);

	}

	/** Le solde signé de chaque compte de l'écriture, débit positif. */
	private function signed(\Collection $cOperation): array {

		$signed = [];

		foreach($cOperation as $eOperation) {
			$signed[$eOperation['accountNumber']] ??= 0.0;
			$signed[$eOperation['accountNumber']] += ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * $eOperation['amount'];
		}

		return array_map(fn(float $amount) => round($amount, 2), $signed);

	}

	/**
	 * Une omission saisie seule, sans écriture de TVA dans la période : aucun 4456 n'est à solder, et la
	 * déduction déclarée au-delà de la comptabilité se constate comme tout écart déclaré, au 758.
	 */
	public function testAnOmissionEnteredAloneIsBalanced(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			// Une structure non assujettie n'a pas de déclaration à liquider (vat.p.php) : seule la tenue se parcourt
			if($hasVat === FALSE) {
				return;
			}

			$label = $accountingMode;

			$this->setVatSettings($accountingMode);

			$signed = $this->signed($cOperation = $this->liquidate(['0059' => (string)self::OMISSION])['cOperation']);

			$this->assertEquals(-self::OMISSION, $signed[\account\AccountSetting::PRODUCT_OTHER_CLASS] ?? 0.0, $label.' : l\'écart au 758');
			$this->assertEquals(0.0, VatLib::getOperationsBalance($cOperation), $label.' : liquidation équilibrée');

		});

	}

	/**
	 * L'achat d'une immobilisation dont la TVA a été omise sur une déclaration de 2025, saisi en 2026 : la date ne
	 * dit pas que la déduction est une omission, l'utilisateur la passe de la ligne 19 à la ligne 21 (article 208
	 * de l'annexe II au CGI, « inscription distincte »). Le 44562 est soldé une fois, sans 658 ni 758.
	 */
	public function testAnOmissionMovedFromTheAssetLineIsBalanced(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			// Une structure non assujettie n'a pas de déclaration à liquider (vat.p.php) : seule la tenue se parcourt
			if($hasVat === FALSE) {
				return;
			}

			$label = $accountingMode;

			$this->setVatSettings($accountingMode);

			$this->writeAssetPurchase(self::OMISSION);

			$signed = $this->signed($cOperation = $this->liquidate(['0703' => '0', '0059' => (string)self::OMISSION])['cOperation']);

			$this->assertEquals(-self::OMISSION, $signed[\account\AccountSetting::VAT_ASSET_CLASS] ?? 0.0, $label.' : le 44562 soldé de l\'omission');
			$this->assertEquals(0.0, $signed[\account\AccountSetting::CHARGES_OTHER_CLASS] ?? 0.0, $label.' : aucun 658');
			$this->assertEquals(0.0, $signed[\account\AccountSetting::PRODUCT_OTHER_CLASS] ?? 0.0, $label.' : aucun 758');
			$this->assertEquals(0.0, VatLib::getOperationsBalance($cOperation), $label.' : liquidation équilibrée');

			// Écriture de masse hors Lib : la pièce de ce régime ne sort qu'au rollback de la méthode, et le suivant doit repartir sans elle
			\journal\Operation::model()->whereDate(self::DATE)->delete();

		});

	}

	/**
	 * Un 44552 crédité à la main : la ligne de reversement le compte, et la liquidation le solde au débit du même
	 * compte (article 1214-44 du règlement ANC n° 2014-03), sans 658 ni 758.
	 */
	public function testAManualReversalIsSettled(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			// Une structure non assujettie n'a pas de déclaration à liquider (vat.p.php) : seule la tenue se parcourt
			if($hasVat === FALSE) {
				return;
			}

			$label = $accountingMode;

			$this->setVatSettings($accountingMode);

			$this->writeManualReversal(50.0);

			$signed = $this->signed($cOperation = $this->liquidate([])['cOperation']);

			$this->assertEquals(50.0, $signed[\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS] ?? 0.0, $label.' : le 44552 soldé');
			$this->assertEquals(0.0, $signed[\account\AccountSetting::CHARGES_OTHER_CLASS] ?? 0.0, $label.' : aucun 658');
			$this->assertEquals(0.0, $signed[\account\AccountSetting::PRODUCT_OTHER_CLASS] ?? 0.0, $label.' : aucun 758');
			$this->assertEquals(0.0, VatLib::getOperationsBalance($cOperation), $label.' : liquidation équilibrée');

			// Écriture de masse hors Lib : la pièce de ce régime ne sort qu'au rollback de la méthode, et le suivant doit repartir sans elle
			\journal\Operation::model()->whereDate(self::DATE)->delete();

		});

	}

	/**
	 * 3517-AGR : la ligne du taux se déclare en base × taux. Un 4457 qui porte 30 € de plus est une taxe facturée,
	 * due du seul fait de sa facturation (CGI, art. 283, 3) : la liquidation refuse tant que la ligne ne la déclare
	 * pas, puis solde le 4457 tel qu'il est passé, sans 758.
	 */
	public function testAnExcessOfCollectedTaxMustBeDeclared(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			// Une structure non assujettie n'a pas de déclaration à liquider (vat.p.php) : seule la tenue se parcourt
			if($hasVat === FALSE) {
				return;
			}

			$label = $accountingMode;

			// Le régime agricole à fréquence annuelle déclare sur le 3517-AGR
			$this->setVatSettings($accountingMode, \financialYear\FinancialYear::ANNUALLY);

			$this->writeSale(230.0);

			$data = $this->liquidate([], Declaration::CA12A);

			$this->assertEquals(200.0, $data['cerfaCalculated']['0207'], $label.' : la ligne du taux en base × taux');
			$this->assertEquals(['0207' => 30.0], $data['rateTaxUndeclared'], $label.' : l\'excédent non déclaré');

			$data = $this->liquidate(['0207' => '230'], Declaration::CA12A);
			$signed = $this->signed($data['cOperation']);

			$this->assertEquals([], $data['rateTaxUndeclared'], $label.' : l\'excédent déclaré sur la ligne du taux');
			$this->assertEquals(230.0, $signed[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT] ?? 0.0, $label.' : le 4457 soldé tel qu\'il est passé');
			$this->assertEquals(0.0, $signed[\account\AccountSetting::PRODUCT_OTHER_CLASS] ?? 0.0, $label.' : aucun 758');
			$this->assertEquals(0.0, VatLib::getOperationsBalance($data['cOperation']), $label.' : liquidation équilibrée');

			// Écriture de masse hors Lib : la pièce de ce régime ne sort qu'au rollback de la méthode, et le suivant doit repartir sans elle
			\journal\Operation::model()->whereDate(self::DATE)->delete();

		});

	}

	/**
	 * 3517-AGR : un 4457 qui porte 10 € de moins que la base × taux laisse la ligne en base × taux, et l'écart passe
	 * en charge au 658 quand la liquidation solde le 4457.
	 */
	public function testAShortfallOfCollectedTaxGoesToCharges(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			// Une structure non assujettie n'a pas de déclaration à liquider (vat.p.php) : seule la tenue se parcourt
			if($hasVat === FALSE) {
				return;
			}

			$label = $accountingMode;

			// Le régime agricole à fréquence annuelle déclare sur le 3517-AGR
			$this->setVatSettings($accountingMode, \financialYear\FinancialYear::ANNUALLY);

			$this->writeSale(190.0);

			$data = $this->liquidate([], Declaration::CA12A);
			$signed = $this->signed($data['cOperation']);

			$this->assertEquals(200.0, $data['cerfaCalculated']['0207'], $label.' : la ligne du taux en base × taux');
			$this->assertEquals([], $data['rateTaxUndeclared'], $label.' : rien qui bloque');
			$this->assertEquals(190.0, $signed[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT] ?? 0.0, $label.' : le 4457 soldé tel qu\'il est passé');
			$this->assertEquals(10.0, $signed[\account\AccountSetting::CHARGES_OTHER_CLASS] ?? 0.0, $label.' : l\'écart au 658');
			$this->assertEquals(0.0, VatLib::getOperationsBalance($data['cOperation']), $label.' : liquidation équilibrée');

			// Écriture de masse hors Lib : la pièce de ce régime ne sort qu'au rollback de la méthode, et le suivant doit repartir sans elle
			\journal\Operation::model()->whereDate(self::DATE)->delete();

		});

	}

	/**
	 * 3517-AGR : l'écran et la liquidation relèvent l'écart d'une ligne du taux au centime, avec la tolérance d'un
	 * euro (`CerfaLib::RATE_TAX_TOLERANCE`). Un 4457 de 200,60 € sur une base de 1 000 € à 20 % s'écarte de 0,60 € :
	 * arrondi à l'euro, il compte 201 € contre 200 €, ce qui atteint la tolérance, et l'écran annonçait un blocage que
	 * la liquidation n'applique pas. Un 4457 de 201,40 € s'écarte de 1,40 € : l'écran avertit et la liquidation refuse.
	 */
	public function testRateTaxGapIsDecidedToTheCent(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			// Une structure non assujettie n'a pas de déclaration à liquider (vat.p.php) : seule la tenue se parcourt
			if($hasVat === FALSE) {
				return;
			}

			// Le régime agricole à fréquence annuelle déclare sur le 3517-AGR
			$this->setVatSettings($accountingMode, \financialYear\FinancialYear::ANNUALLY);

			foreach([[200.6, []], [201.4, ['0207' => 1.4]]] as [$tax, $expected]) {

				$label = $accountingMode.', 4457 de '.$tax.' €';

				$this->writeSale($tax);

				$eFinancialYear = $this->eStructure['eFinancialYear'];

				// La déclaration que l'écran affiche avant tout enregistrement, à l'euro (vat.p.php)
				$declared = VatLib::getVatDataDeclaration($this->eStructure, $eFinancialYear, $this->search(), precision: 0);

				$this->assertEquals(200.0, $declared['0207'], $label.' : la ligne du taux déclarée en base × taux');
				$this->assertEquals(['0207' => 1.0], Ca12a_2025Lib::getRateTaxGaps(VatLib::getCollectedData($this->eStructure, $eFinancialYear, $this->search(), 0)), $label.' : arrondis à l\'euro, les deux montants atteignent la tolérance');

				$rateTax = VatLib::getRateTaxGaps($this->eStructure, $eFinancialYear, $this->search(), $declared);

				$this->assertEquals($expected, $rateTax['gaps'], $label.' : l\'écart que l\'écran annonce');
				$this->assertEquals($expected, $rateTax['undeclared'], $label.' : le blocage que l\'écran annonce');
				$this->assertEquals($expected, $this->liquidate([], Declaration::CA12A)['rateTaxUndeclared'], $label.' : le refus de la liquidation');

				// Écriture de masse hors Lib : la pièce de ce cas ne sort qu'au rollback de la méthode, et le suivant doit repartir sans elle
				\journal\Operation::model()->whereDate(self::DATE)->delete();

			}

		});

	}

	/**
	 * 3517-AGR : une vente facturée au 411 puis réglée sort, sur les lignes du taux et la TVA collectée, comme la même
	 * vente encaissée au comptant. Le règlement ne porte ni produit ni TVA, et ne doit rien ajouter.
	 */
	public function testASaleOnCreditDeclaresLikeACashSale(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			// Une structure non assujettie n'a pas de déclaration à liquider (vat.p.php) : seule la tenue se parcourt
			if($hasVat === FALSE) {
				return;
			}

			$label = $accountingMode;

			// Le régime agricole à fréquence annuelle déclare sur le 3517-AGR
			$this->setVatSettings($accountingMode, \financialYear\FinancialYear::ANNUALLY);

			$fields = ['0207-base', '0207', '0207-accounted', '15-number'];
			$read = fn() => array_intersect_key(
				VatLib::getVatDataDeclaration($this->eStructure, $this->eStructure['eFinancialYear'], $this->search(), precision: 2),
				array_flip($fields)
			);

			$this->writeSale(230.0);
			$cash = $read();

			// Écriture de masse hors Lib : la pièce ne sort qu'au rollback de la méthode, et la vente suivante doit être seule
			\journal\Operation::model()->whereDate(self::DATE)->delete();

			$this->writeSaleOnCredit(230.0);
			$credit = $read();

			$this->assertEquals(1000.0, $cash['0207-base'], $label.' : au comptant, la base de la ligne du taux');
			$this->assertEquals(230.0, $cash['0207-accounted'], $label.' : au comptant, le 4457 de la comptabilité');

			foreach($fields as $field) {
				$this->assertEquals($cash[$field], $credit[$field], $label.' : case '.$field.' au 411 comme au comptant');
			}

			$this->assertEquals(['0207' => 30.0], $this->liquidate([], Declaration::CA12A)['rateTaxUndeclared'], $label.' : au 411, l\'excédent non déclaré relevé comme au comptant');

			// Écriture de masse hors Lib : le régime suivant de eachRegime() doit trouver un journal sans la vente de celui-ci
			\journal\Operation::model()->whereDate(self::DATE)->delete();

		});

	}

}
?>
