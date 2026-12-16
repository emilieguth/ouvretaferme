<?php
namespace taxReturn;

/**
 * Le 2149 de la 2143 (Provision2143Lib), depuis des mouvements et des saisies posés à la main : aucune requête.
 *
 * Lancement : dev/test package=taxReturn file=Form2143Provision
 */
class Form2143ProvisionTest extends \Test {

	/**
	 * Le préfixe le plus long l'emporte, sauf pour un compte nu qui est lui-même un préfixe de la liste, et ce qui n'a
	 * pas sa ligne tombe dans celle des autres.
	 */
	public function testLines(): void {

		$line = fn(string $accountLabel) => ProvisionLib::getLine($accountLabel, Form2143_2026Lib::PROVISION_ACCOUNTS);

		$this->assertEquals(ProvisionLib::EXCESS, $line('14500000'));
		$this->assertEquals(ProvisionLib::REGULATED, $line('14800000'), 'la provision de l\'article 73 A n\'a pas de compte à elle');
		$this->assertEquals(Form2143_2026Lib::LITIGATION, $line('15110000'));
		$this->assertEquals(Form2143_2026Lib::MAINTENANCE, $line('15250000'));
		$this->assertEquals(ProvisionLib::RISKS, $line('15100000'), '151 nu');
		$this->assertEquals(ProvisionLib::RISKS, $line('15160000'), 'pertes sur contrats');
		$this->assertEquals(ProvisionLib::RISKS, $line('15270000'), 'autres provisions pour charges');
		$this->assertEquals(Form2143_2026Lib::DEPRECIATION_INTANGIBLE, $line('29050000'));
		$this->assertEquals(Form2143_2026Lib::DEPRECIATION_TANGIBLE, $line('29310000'));
		$this->assertEquals(Form2143_2026Lib::DEPRECIATION_TANGIBLE, $line('29000000'), '29 nu, comme au 2144 : les zéros ne disent pas 290 (audit du 03/11/2026)');
		$this->assertEquals(Form2143_2026Lib::DEPRECIATION_TANGIBLE, $line('29500000'), 'un 29 hors des comptes du plan, comme au 2144');
		$this->assertEquals(Form2143_2026Lib::DEPRECIATION_FINANCIAL, $line('29740000'));
		$this->assertEquals(ProvisionLib::STOCKS, $line('39300000'));
		$this->assertEquals(ProvisionLib::CUSTOMERS, $line('49100000'));
		$this->assertEquals(ProvisionLib::OTHERS, $line('59000000'));
		$this->assertEquals(NULL, $line('28150000'), 'un amortissement n\'est pas une provision');

	}

	/**
	 * Les lignes saisies se retirent de la ligne de comptes qui les porte, et le total reste celui des comptes. Les
	 * « dont » ne lisent que les dotations et les reprises de provisions et de dépréciations.
	 */
	public function testProvisions(): void {

		$amounts = Provision2143Lib::getAmounts([
			'14500000' => ['opening' => -1000.0, 'debit' => 100.0, 'credit' => 400.0],
			'14800000' => ['opening' => -5000.0, 'debit' => 0.0, 'credit' => 2000.0],
			'15110000' => ['opening' => 0.0, 'debit' => 0.0, 'credit' => 300.0],
			'15200000' => ['opening' => -800.0, 'debit' => 200.0, 'credit' => 0.0],
			'49100000' => ['opening' => -173.46, 'debit' => 0.0, 'credit' => 72.99],
			'68110000' => ['opening' => 0.0, 'debit' => 9999.0, 'credit' => 0.0],
			'68150000' => ['opening' => 0.0, 'debit' => 300.0, 'credit' => 0.0],
			'68174000' => ['opening' => 0.0, 'debit' => 72.99, 'credit' => 0.0],
			'68725000' => ['opening' => 0.0, 'debit' => 400.0, 'credit' => 0.0],
			'68740000' => ['opening' => 0.0, 'debit' => 2000.0, 'credit' => 0.0],
			'78112000' => ['opening' => 0.0, 'debit' => 0.0, 'credit' => 500.0],
			'78150000' => ['opening' => 0.0, 'debit' => 0.0, 'credit' => 200.0],
			'78725000' => ['opening' => 0.0, 'debit' => 0.0, 'credit' => 100.0],
		]);

		$entered = array_fill_keys(Form2143_2026Lib::PROVISIONS_ENTRIES, NULL);
		$entered['2143-5H'] = 3000;
		$entered['2143-5I'] = 1500;
		$entered['2143-3R'] = 500;
		$entered['2143-3S'] = 100;

		$provisions = Provision2143Lib::compute($amounts, $entered);
		$cases = $provisions['cases'];

		$this->assertEquals([1000, 400, 100, 1300], [$cases['2C'], $cases['TG'], $cases['TH'], $cases['TI']], 'dérogatoires');
		$this->assertEquals([3000, 1500, 0, 4500], [$cases['5H'], $cases['5I'], $cases['5J'], $cases['5K']], 'vaches, la fin déduite');
		$this->assertEquals([2000, 500, 0, 2500], [$cases['2D'], $cases['TJ'], $cases['TK'], $cases['TL']], 'les vaches se retirent des autres provisions réglementées');
		$this->assertEquals([0, 0, 0, 0], [$cases['2A'], $cases['TA'], $cases['TB'], $cases['TC']]);
		$this->assertEquals([6000, 2400, 100, 8300], [$cases['2E'], $cases['TM'], $cases['TN'], $cases['TO']], 'le total I est celui des comptes 14');

		$this->assertEquals([0, 300, 0, 300], [$cases['2F'], $cases['2G'], $cases['2H'], $cases['2I']], 'litiges');
		$this->assertEquals([500, 100, 0, 600], [$cases['3R'], $cases['3S'], $cases['3T'], $cases['3U']], 'congés à payer');
		$this->assertEquals([300, -100, 200, 0], [$cases['3V'], $cases['3W'], $cases['3X'], $cases['3Y']], 'les congés à payer se retirent du 152 nu');
		$this->assertEquals([800, 300, 200, 900], [$cases['3Z'], $cases['TP'], $cases['TQ'], $cases['TR']], 'le total II est celui des comptes 15');

		$this->assertEquals([173, 73, 0, 246], [$cases['4R'], $cases['4S'], $cases['4T'], $cases['4U']]);
		$this->assertEquals([173, 73, 0, 246], [$cases['4Z'], $cases['TS'], $cases['TT'], $cases['TU']]);
		$this->assertEquals([6973, 2773, 300, 9446], [$cases['5A'], $cases['TV'], $cases['TW'], $cases['TX']], 'le total général est celui des comptes');

		$this->assertEquals(373, $cases['5B'], '6815 et 6817, sans la dotation aux amortissements');
		$this->assertEquals(200, $cases['5C'], '7815, sans la reprise sur amortissements');
		$this->assertEquals(0, $cases['5D']);
		$this->assertEquals(0, $cases['5E']);
		$this->assertEquals(2400, $cases['5F'], 'dérogatoires et autres provisions réglementées');
		$this->assertEquals(100, $cases['5G']);

		$this->assertEquals(['3W' => ['line' => ProvisionLib::RISKS, 'entered' => 100, 'available' => 0]], $provisions['exceeds'], 'une dotation saisie sur un compte qui n\'en a pas');
		$this->assertEquals(['start' => '2143-3R', 'dotation' => '2143-3S', 'recovery' => '2143-3T'], $provisions['entries'][Form2143_2026Lib::PAID_LEAVE]);

	}

	/**
	 * La dotation au dérogatoire passée au 687 nu contre le 145 (TaxReturnLib::getExcessChargeBare()) s'ajoute au 5F,
	 * que le 68725 porte par son préfixe 6872 ; le 6871, amortissement exceptionnel, n'y entre pas.
	 */
	public function testExcessChargeBare(): void {

		$amounts = Provision2143Lib::getAmounts([
			'14500000' => ['opening' => -1000.0, 'debit' => 0.0, 'credit' => 650.0],
			'68700000' => ['opening' => 0.0, 'debit' => 250.0, 'credit' => 0.0],
			'68710000' => ['opening' => 0.0, 'debit' => 70.0, 'credit' => 0.0],
			'68725000' => ['opening' => 0.0, 'debit' => 400.0, 'credit' => 0.0],
		], 250.0);

		$this->assertEquals(650, $amounts['movements']['5F'], 'le 68725 et le 687 nu contre le 145, sans le 6871');

		$this->assertEquals(400, Provision2143Lib::getAmounts(['68725000' => ['opening' => 0.0, 'debit' => 400.0, 'credit' => 0.0]])['movements']['5F'], 'sans 687 nu, le 68725 seul');

	}

	/** Une reprise écrite au 781 nu, faute de 7815 au plan agricole, compte au 5C ; une reprise sur amortissements non. */
	public function testRecoveryWithoutDetail(): void {

		$amounts = Provision2143Lib::getAmounts([
			'15100000' => ['opening' => -900.0, 'debit' => 300.0, 'credit' => 0.0],
			'78100000' => ['opening' => 0.0, 'debit' => 0.0, 'credit' => 300.0],
			'78110000' => ['opening' => 0.0, 'debit' => 0.0, 'credit' => 50.0],
		]);

		$this->assertEquals(300, $amounts['movements']['5C']);

	}

	/** Le plafond de l'article 73 A et sa minoration se lisent sur la ligne saisie, comme au 2139-E. */
	public function testCowsCeiling(): void {

		$entered = array_fill_keys(Form2143_2026Lib::PROVISIONS_ENTRIES, NULL);
		$entered['2143-5I'] = 16000;

		$provisions = Provision2143Lib::compute(Provision2143Lib::getAmounts([
			'14800000' => ['opening' => 0.0, 'debit' => 0.0, 'credit' => 16000.0],
		]), $entered);

		$this->assertEquals([], $provisions['exceeds']);
		$this->assertEquals(['dotation' => 16000, 'ceiling' => 15000, 'reducedCeiling' => 12000, 'reduction' => 20, 'year' => 2026], ProvisionLib::getCowsGaps($provisions['provisions'], 15000, '2026-12-31')['cowsCeiling']);
		$this->assertEquals(['dotation' => 16000, 'reduction' => 20, 'year' => 2026, 'reducedCeiling' => 12000, 'reduced' => 12000], ProvisionLib::getCowsGaps($provisions['provisions'], 15000, '2026-12-31')['cowsReduction'], 'la minoration se lit sur la ligne saisie, comme au 2139-E');

	}

	/**
	 * Les saisies suivent l'ordre des lignes saisies, trois par ligne, ce que l'écran suppose pour les nommer ; aucune
	 * case n'a deux codes.
	 */
	public function testCodes(): void {

		$entries = [];

		foreach(array_keys(Form2143_2026Lib::PROVISIONS_ENTERED) as $line) {
			foreach(array_keys(ProvisionLib::COWS_COLUMNS) as $position) {
				$entries[] = Provision2143Lib::getEntryCode($line, $position);
			}
		}

		$this->assertEquals(Form2143_2026Lib::PROVISIONS_ENTRIES, $entries);
		$this->assertEquals([], array_diff(Form2143_2026Lib::PROVISIONS_ENTRIES, Form2143_2026Lib::TO_FILL, Form2143_2026Lib::OPTIONAL));
		$this->assertEquals(array_keys(Form2143_2026Lib::PROVISION_ACCOUNTS), array_keys(Form2143_2026Lib::PROVISIONS));

		$codes = array_merge(
			array_keys(Form2143_2026Lib::PROVISIONS_DOTATIONS),
			array_keys(Form2143_2026Lib::PROVISIONS_RECOVERIES),
			Form2143_2026Lib::PROVISIONS_TOTAL,
			...array_values(Form2143_2026Lib::PROVISIONS),
			...array_values(Form2143_2026Lib::PROVISIONS_SUBTOTAL_CODES)
		);

		$this->assertEquals(count($codes), count(array_unique($codes)));

	}

}
?>
