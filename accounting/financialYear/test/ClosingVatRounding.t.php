<?php
namespace financialYear;

/**
 * L'arrondi de la déclaration de TVA à la clôture : sous 1 € d'écart entre le compte d'arrivée et le
 * montant déclaré, l'écriture de virement porte la différence en 658 ou 758, comme la liquidation.
 *
 * La déclaration est arrondie à l'euro le plus proche (CGI, art. 1724), ligne par ligne (notice
 * 3517-AGR-SD 2025), la comptabilité garde ses centimes. Les montants sont posés à la main : 1 557,14 €
 * de crédit pour 1 557 € déclarés, le cas qui a ouvert le lot, et les bornes du seuil, 0,99 € et 1,00 €.
 *
 * Le sens se contrôle contre `\vat\VatLib` (« Équilibrages des arrondis ») : déclarer plus de TVA due,
 * ou moins de TVA déductible donc moins de crédit, que la comptabilité est une charge (658),
 * l'inverse un produit (758).
 *
 * Les cas de la fin écrivent sur F1, exercice 2026, dans la transaction que AccountingTest annule.
 *
 * Lancement : dev/test package=financialYear file=ClosingVatRounding
 */
class ClosingVatRoundingTest extends \account\AccountingTest {

	private const DEBT = '44551000';
	private const REPORT = '44567000';
	private const REFUND = '44583000';
	private const CHARGE = '65800000';
	private const PRODUCT = '75800000';

	/** 0,14 € de crédit en trop dans la comptabilité : la créance déclarée est plus basse, l'écart est une charge. */
	public function testACreditDeclaredLowerIsACharge(): void {

		$rounding = ReconciliationLib::getVatRoundingLines([self::REFUND => self::balance('refund', self::REFUND, 1557.14, 1557.00)], self::accounts());

		$this->assertEquals([[self::CHARGE, \journal\Operation::DEBIT, 0.14], [self::REFUND, \journal\Operation::CREDIT, 0.14]], self::summary($rounding), 'le 658 au débit, le 44583 réduit d\'autant');

		$entry = ReconciliationLib::withVatRounding([
			self::line('44566000', \journal\Operation::CREDIT, 2102.58),
			self::line('44571000', \journal\Operation::DEBIT, 545.44),
			self::line(self::REFUND, \journal\Operation::DEBIT, 1557.14),
		], $rounding, self::accounts());

		$this->assertEquals([
			['44566000', \journal\Operation::CREDIT, 2102.58],
			['44571000', \journal\Operation::DEBIT, 545.44],
			[self::CHARGE, \journal\Operation::DEBIT, 0.14],
			[self::REFUND, \journal\Operation::DEBIT, 1557.00],
		], self::summary($entry), 'le 44583 reçoit le montant déclaré, en dernière ligne');

		$this->assertBalanced($entry);

	}

	/** 0,37 € de dette en trop dans la comptabilité : la dette déclarée est plus basse, l'écart est un produit. */
	public function testADebtDeclaredLowerIsAProduct(): void {

		$rounding = ReconciliationLib::getVatRoundingLines([self::DEBT => self::balance('debit', self::DEBT, 812.37, 812.00)], self::accounts());

		$entry = ReconciliationLib::withVatRounding([
			self::line('44571000', \journal\Operation::DEBIT, 3214.37),
			self::line('44566000', \journal\Operation::CREDIT, 2402.00),
			self::line(self::DEBT, \journal\Operation::CREDIT, 812.37),
		], $rounding, self::accounts());

		$this->assertEquals([
			['44571000', \journal\Operation::DEBIT, 3214.37],
			['44566000', \journal\Operation::CREDIT, 2402.00],
			[self::PRODUCT, \journal\Operation::CREDIT, 0.37],
			[self::DEBT, \journal\Operation::CREDIT, 812.00],
		], self::summary($entry), 'le 758 au crédit, le 44551 au montant déclaré');

		$this->assertBalanced($entry);

	}

	/**
	 * Les deux autres sens, déclaré au-dessus de la comptabilité, compte par compte contre la liquidation.
	 *
	 * Une dette déclarée plus haute est une TVA collectée déclarée au-delà du calculé, que la
	 * liquidation passe en 658 ; un crédit déclaré plus haut est une déductible déclarée au-delà, en 758.
	 */
	public function testDeclaredHigherFollowsTheLiquidation(): void {

		$this->assertEquals(
			[[self::CHARGE, \journal\Operation::DEBIT, 0.14], [self::DEBT, \journal\Operation::CREDIT, 0.14]],
			self::summary(ReconciliationLib::getVatRoundingLines([self::DEBT => self::balance('debit', self::DEBT, 812.86, 813.00)], self::accounts())),
			'0,14 € de dette en plus sur la déclaration : 658 au débit, 44551 crédité d\'autant'
		);

		$this->assertEquals(
			[[self::PRODUCT, \journal\Operation::CREDIT, 0.14], [self::REPORT, \journal\Operation::DEBIT, 0.14]],
			self::summary(ReconciliationLib::getVatRoundingLines([self::REPORT => self::balance('credit', self::REPORT, 1557.86, 1558.00)], self::accounts())),
			'0,14 € de crédit en plus sur la déclaration : 758 au crédit, 44567 débité d\'autant'
		);

	}

	/** Le seuil est strict : 0,99 € est un arrondi, 1,00 € n'en est plus un. */
	public function testTheLimitIsStrictlyUnderOneEuro(): void {

		$this->assertEquals(
			[[self::CHARGE, \journal\Operation::DEBIT, 0.99], [self::REFUND, \journal\Operation::CREDIT, 0.99]],
			self::summary(ReconciliationLib::getVatRoundingLines([self::REFUND => self::balance('refund', self::REFUND, 1557.99, 1557.00)], self::accounts())),
			'0,99 € : arrondi'
		);

		$this->assertEquals([], ReconciliationLib::getVatRoundingLines([self::REFUND => self::balance('refund', self::REFUND, 1558.00, 1557.00)], self::accounts()), '1,00 € : écart de fond');
		$this->assertEquals([], ReconciliationLib::getVatRoundingLines([self::REFUND => self::balance('refund', self::REFUND, 1557.00, 1558.00)], self::accounts()), '1,00 € dans l\'autre sens aussi');

	}

	/** Sans 658 ou sans 758 au plan, l'arrondi qui irait sur le compte absent n'est pas proposé, l'autre reste. */
	public function testAnAbsentAccountProposesNothing(): void {

		$withoutCharge = self::accounts();
		$withoutCharge['charge']['eAccount'] = new \account\Account();

		$withoutProduct = self::accounts();
		$withoutProduct['product']['eAccount'] = new \account\Account();

		$charge = [self::REFUND => self::balance('refund', self::REFUND, 1557.14, 1557.00)];
		$product = [self::DEBT => self::balance('debit', self::DEBT, 812.37, 812.00)];

		$this->assertEquals([], ReconciliationLib::getVatRoundingLines($charge, $withoutCharge), 'sans 658, pas de charge d\'arrondi');
		$this->assertEquals(2, count(ReconciliationLib::getVatRoundingLines($product, $withoutCharge)), 'mais le produit reste proposé');

		$this->assertEquals([], ReconciliationLib::getVatRoundingLines($product, $withoutProduct), 'sans 758, pas de produit d\'arrondi');
		$this->assertEquals(2, count(ReconciliationLib::getVatRoundingLines($charge, $withoutProduct)), 'mais la charge reste proposée');

		// Le plan se lit sur la racine exacte : un 658 retiré ne remonte pas à la classe 65
		$cAccount = new \Collection(['65' => self::account('65'), '758' => self::account('758')]);
		$accounts = ClosingLib::getVatRoundingAccounts($cAccount);

		$this->assertEquals([TRUE, '758'], [$accounts['charge']['eAccount']->empty(), $accounts['product']['eAccount']['class']], 'la classe 65 ne tient pas lieu de 658');

	}

	/** Deux lignes en écart, ou une déclaration du côté que la comptabilité ne porte pas, ne sont pas un arrondi. */
	public function testADisagreementIsNotARounding(): void {

		$this->assertEquals([], ReconciliationLib::getVatRoundingLines([
			self::DEBT => self::balance('debit', self::DEBT, 0.40, 0.00),
			self::REPORT => self::balance('credit', self::REPORT, 1557.14, 1557.00),
		], self::accounts()), 'deux lignes en écart');

		$this->assertEquals([], ReconciliationLib::getVatRoundingLines([
			self::DEBT => self::balance('debit', self::DEBT, NULL, 0.50),
		], self::accounts()), 'une dette déclarée que la comptabilité ne porte pas');

		$this->assertEquals([], ReconciliationLib::getVatRoundingLines([
			self::REFUND => self::balance('refund', self::REFUND, 1557.14, NULL),
		], self::accounts()), 'une ligne jamais confrontée');


		// 1 557,40 € déclaré pour 1 557,14 € : sous 1 €, mais à centimes
		$this->assertEquals([], ReconciliationLib::getVatRoundingLines([
			self::REPORT => self::balance('credit', self::REPORT, 1557.14, 1557.40),
		], self::accounts()), 'un montant déclaré à centimes');

	}

	/**
	 * Le point de la clôture, dans les quatre régimes : l'arrondi se propose partout où le point existe,
	 * s'enregistre avec le virement, et le point conclut ensuite à l'accord.
	 */
	public function testTheClosingPointAcrossRegimes(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		// 2 102,58 € de déductible pour 545,44 € de collectée : 1 557,14 € de crédit, déclaré 1 557 € à reporter
		$this->createEntry($eFinancialYear, '44566000', 2102.58);
		$this->createEntry($eFinancialYear, '44571000', -545.44);
		$this->state($eFinancialYear, self::REPORT, 1557.00);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			$checks = $this->getChecks($eFinancialYear, $accountingMode, $hasVat);

			if($hasVat === FALSE) {
				$this->assertEquals(FALSE, isset($checks['vat']), $label.'pas de point de TVA');
				return;
			}

			$check = $checks['vat'];

			$this->assertEquals(0.14, $check['balances'][self::REPORT]['gap'], $label.'la confrontation garde l\'écart du virement');
			$this->assertEquals([[self::CHARGE, \journal\Operation::DEBIT, 0.14], [self::REPORT, \journal\Operation::CREDIT, 0.14]], self::summary($check['rounding']), $label.'un arrondi en charge');
			$this->assertEquals([self::CHARGE, \journal\Operation::DEBIT, 0.14], self::summary([$check['entry'][count($check['entry']) - 2]])[0], $label.'porté par l\'écriture proposée');
			$this->assertEquals([self::REPORT, \journal\Operation::DEBIT, 1557.00], self::summary([end($check['entry'])])[0], $label.'qui finit sur le montant déclaré');
			$this->assertEquals(1557.00, $check['accounts'][self::REPORT]['after'], $label.'et le tableau des comptes montre le 44567 au montant déclaré');
			$this->assertEquals(FALSE, isset($check['accounts'][self::CHARGE]), $label.'sans le 658, qui n\'est pas un compte de TVA');
			$this->assertEquals(self::summary($check['entry']), self::summary(ClosingLib::getVatEntryLines($check, ReconciliationLib::VAT_REPORT)), $label.'la page réécrit la même écriture');
			$this->assertEquals(3, count(ClosingLib::getVatEntryLines($check, ReconciliationLib::VAT_REFUND)), $label.'une autre destination écarte l\'arrondi');

		});


		$check = $this->getChecks($eFinancialYear, FinancialYear::ACCOUNTING, TRUE)['vat'];

		ReconciliationLib::writeEntry($eFinancialYear, ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_VAT, self::REPORT), ClosingLib::getVatEntryLines($check, ReconciliationLib::VAT_REPORT), 'Solde des comptes de TVA 2026');

		$check = $this->getChecks($eFinancialYear, FinancialYear::ACCOUNTING, TRUE)['vat'];

		$this->assertEquals([0.0, []], [$check['balances'][self::REPORT]['gap'], $check['rounding']], 'enregistrée, l\'écriture laisse le 44567 au montant déclaré');
		$this->assertEquals(0.14, $this->sumWritten($check, self::CHARGE), 'et le 658 est au journal');
		$this->assertEquals(FALSE, isset($check['accounts'][self::CHARGE]), 'sans entrer au tableau des comptes de TVA');

		// Le montant déclaré corrigé après coup en 1 557,40 € : une déclaration ne porte pas de centimes,
		// ce n'est pas un arrondi et rien ne se propose
		$this->state($eFinancialYear, self::REPORT, 1557.40);

		$check = $this->getChecks($eFinancialYear, FinancialYear::ACCOUNTING, TRUE)['vat'];

		$this->assertEquals([], $check['rounding'], 'un montant déclaré à centimes n\'est pas un arrondi');
		$this->assertEquals([], $check['entry'], 'et l\'écriture passée n\'est pas réécrite');

		// Puis en 1 558 € : 1 557,14 € en comptabilité, 0,86 € de produit, et l'écriture réenregistrée
		// ne porte plus que lui, le 658 de 0,14 € retournant au 44567
		$this->state($eFinancialYear, self::REPORT, 1558.00);

		$check = $this->getChecks($eFinancialYear, FinancialYear::ACCOUNTING, TRUE)['vat'];

		$this->assertEquals([[self::PRODUCT, \journal\Operation::CREDIT, 0.86], [self::REPORT, \journal\Operation::DEBIT, 0.86]], self::summary($check['rounding']), 'un arrondi en produit, mesuré sur le virement seul');
		$this->assertEquals([
			['44566000', \journal\Operation::CREDIT, 2102.58],
			['44571000', \journal\Operation::DEBIT, 545.44],
			[self::PRODUCT, \journal\Operation::CREDIT, 0.86],
			[self::REPORT, \journal\Operation::DEBIT, 1558.00],
		], self::summary(self::sort($check['entry'])), 'une seule ligne d\'arrondi à la place du 658');
		$this->assertEquals(1558.00, $check['accounts'][self::REPORT]['after'], 'le tableau des comptes montre le 44567 au nouveau montant déclaré');

		$this->assertBalanced($check['entry']);

		ReconciliationLib::writeEntry($eFinancialYear, ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_VAT, self::REPORT), ClosingLib::getVatEntryLines($check, ReconciliationLib::VAT_REPORT), 'Solde des comptes de TVA 2026');

		$check = $this->getChecks($eFinancialYear, FinancialYear::ACCOUNTING, TRUE)['vat'];

		$this->assertEquals([0.0, []], [$check['balances'][self::REPORT]['gap'], $check['rounding']], 'réenregistrée, l\'écriture laisse le 44567 à 1 558 €');
		$this->assertEquals([0.0, 0.86], [$this->sumWritten($check, self::CHARGE), $this->sumWritten($check, self::PRODUCT)], 'le journal ne garde que le 758');

	}

	/** Un montant déclaré saisi après le virement : l'arrondi se propose sur l'écriture déjà passée. */
	public function testTheRoundingAfterTheTransfer(): void {

		$eFinancialYear = $this->financialYearByYear('2026');


		$this->createEntry($eFinancialYear, '44566000', 2102.58);
		$this->createEntry($eFinancialYear, '44571000', -545.44);

		$check = $this->getChecks($eFinancialYear, FinancialYear::ACCOUNTING, TRUE)['vat'];

		$this->assertEquals([], $check['rounding'], 'rien de déclaré, rien à arrondir');

		ReconciliationLib::writeEntry($eFinancialYear, ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_VAT, self::REPORT), ClosingLib::getVatEntryLines($check, ReconciliationLib::VAT_REPORT), 'Solde des comptes de TVA 2026');

		$this->state($eFinancialYear, self::REPORT, 1557.00);

		$check = $this->getChecks($eFinancialYear, FinancialYear::ACCOUNTING, TRUE)['vat'];

		$this->assertEquals([0.0, TRUE], [$check['net'], $check['isWritten']], 'le virement est passé, plus rien à virer');
		$this->assertEquals(0.14, $check['balances'][self::REPORT]['gap'], 'mais le 44567 porte les centimes');
		$this->assertEquals([
			['44566000', \journal\Operation::CREDIT, 2102.58],
			['44571000', \journal\Operation::DEBIT, 545.44],
			[self::CHARGE, \journal\Operation::DEBIT, 0.14],
			[self::REPORT, \journal\Operation::DEBIT, 1557.00],
		], self::summary(self::sort($check['entry'])), 'l\'écriture passée, réécrite avec l\'arrondi');

		ReconciliationLib::writeEntry($eFinancialYear, ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_VAT, self::REPORT), ClosingLib::getVatEntryLines($check, ReconciliationLib::VAT_REPORT), 'Solde des comptes de TVA 2026');

		$check = $this->getChecks($eFinancialYear, FinancialYear::ACCOUNTING, TRUE)['vat'];

		$this->assertEquals([0.0, []], [$check['balances'][self::REPORT]['gap'], $check['rounding']], 'réenregistrée, elle s\'accorde à la déclaration');
		$this->assertEquals(0.14, $this->sumWritten($check, self::CHARGE), 'avec un seul 658');

	}

	private function assertBalanced(array $entry): void {

		$signed = 0.0;

		foreach($entry as $line) {
			$signed += ($line['type'] === \journal\Operation::DEBIT) ? $line['amount'] : -$line['amount'];
		}

		$this->assertEquals(0.0, round($signed, 2), 'l\'écriture tombe juste');

	}

	private function sumWritten(array $check, string $accountLabel): float {

		$amount = 0.0;

		foreach($check['written'] as $line) {
			if($line['accountLabel'] === $accountLabel) {
				$amount += $line['amount'];
			}
		}

		return round($amount, 2);

	}

	/** Les lignes dans l'ordre des comptes, la ligne d'arrivée gardée en dernier comme la page l'attend. */
	private static function sort(array $entry): array {

		$last = array_pop($entry);
		usort($entry, fn($a, $b) => strcmp($a['accountLabel'], $b['accountLabel']));
		$entry[] = $last;

		return $entry;

	}

	private static function summary(array $lines): array {
		return array_map(fn($line) => [(string)$line['accountLabel'], $line['type'], round($line['amount'], 2)], $lines);
	}

	/** Une ligne de la confrontation, comme `ClosingLib::withVatReconciliation()` la rend. */
	private static function balance(string $side, string $accountLabel, ?float $accounting, ?float $stated): array {

		return [
			'accountNumber' => $accountLabel,
			'side' => $side,
			'accounting' => $accounting,
			'stated' => $stated,
			'gap' => ReconciliationLib::getGap($accounting ?? 0.0, $stated),
			'eAccount' => self::account(substr($accountLabel, 0, 5)),
		];

	}

	private static function accounts(): array {

		return [
			'charge' => ['eAccount' => self::account('658'), 'accountLabel' => self::CHARGE],
			'product' => ['eAccount' => self::account('758'), 'accountLabel' => self::PRODUCT],
		];

	}

	private static function line(string $accountLabel, string $type, float $amount): array {
		return ReconciliationLib::line(['eAccount' => self::account(substr($accountLabel, 0, 5)), 'accountLabel' => $accountLabel], $type, $amount);
	}

	private static function account(string $class): \account\Account {
		return new \account\Account(['id' => 1, 'class' => $class, 'description' => '']);
	}

	private function getChecks(FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): array {

		$eFinancialYear = clone $eFinancialYear;
		$eFinancialYear['accountingMode'] = $accountingMode;

		$hasVatSaved = \structure\Structure::getConnected()->conf()['hasVat'];
		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

		$checks = [];

		foreach(ClosingLib::getChecks($this->eStructure, $eFinancialYear, ClosingLib::getChecksData($this->eStructure, $eFinancialYear)) as $check) {
			$checks[$check['key']] = $check;
		}

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVatSaved;

		return $checks;

	}

	/** Le montant déclaré, sur la ligne de rapprochement que l'écran remplit. */
	private function state(FinancialYear $eFinancialYear, string $accountLabel, float $amount): void {

		$eReconciliation = ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_VAT, $accountLabel);

		// Sans build() : il ne vérifierait que le format décimal du montant, posé ici à la main
		$eReconciliation['amount'] = $amount;
		ReconciliationLib::update($eReconciliation, ['amount']);

	}

	/** Une écriture d'une ligne sur le compte, débit moins crédit, au dixième jour de l'exercice. */
	private function createEntry(FinancialYear $eFinancialYear, string $accountLabel, float $amount): void {

		\journal\OperationLib::createCollection(new \Collection([new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => substr($accountLabel, 0, 5),
			'accountLabel' => $accountLabel,
			'thirdParty' => new \thirdParty\ThirdParty(),
			'date' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 9 days')),
			'paymentDate' => NULL,
			'description' => 'TVA du décor',
			'document' => 'TVA-'.uniqid(),
			'amount' => abs($amount),
			'type' => ($amount > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
			'vatRate' => 0.0,
		])]));

	}

}
?>
