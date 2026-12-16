<?php
namespace preaccounting;

/**
 * La période d'une cagnotte en précomptabilité, quand la cagnotte et son rapprochement bancaire ne
 * vivent pas dans la même base.
 *
 * Une cagnotte rapprochée en banque se date de son rapprochement, les autres de leur création.
 * `ResumeLib::getWallets()`, `filterWallets()` et `WalletLib::filterForAccounting()` le lisaient par
 * jointure entre `paymentWallet` (base commune) et `bankReconciliation` (base de la structure), ce
 * qui est interdit (.claude/rules/code.md, Sécurité multi-tenant). `WalletLib::getIdsForPeriod()` lit les
 * rapprochements et les cagnottes de la période, chaque liste bornée par elle, et
 * `getReconciliatedIds()` dit lesquelles, parmi des cagnottes données, un rapprochement porte.
 *
 * Lancement : dev/test package=preaccounting file=WalletReconciliationPeriod
 */
class WalletReconciliationPeriodTest extends \bank\BankFixtureTest {

	/** Une date que ni un exercice ouvert ni la période testée ne contiennent. */
	const OUTSIDE = '2015-06-15';

	private string $month;
	private string $from;
	private string $to;

	public function init(): void {

		parent::init();

		$this->eStructure['cFinancialYear'] = \financialYear\FinancialYearLib::getAll();
		$this->eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::loadFinancialYear($this->eStructure, TRUE);

		$this->month = date('Y-m', strtotime('first day of last month'));
		$this->from = $this->month.'-01';
		$this->to = date('Y-m-t', strtotime($this->from));

	}

	private function getMethodWallet(): \payment\Method {

		return $this->once('methodWallet', fn() => self::createMethodByFqn($this->eStructure, \payment\MethodLib::WALLET, 'Cagnotte'));

	}

	private function createWallet(string $source, string $createdAt, \bank\Cashflow $eCashflow = new \bank\Cashflow()): \payment\Wallet {

		$eWallet = new \payment\Wallet([
			'customer' => $this->getCustomer(),
			'structure' => $this->eStructure,
			'balance' => 25.0,
			'amount' => 25.0,
			'source' => $source,
			'cashflow' => $eCashflow,
			'createdAt' => $createdAt.' 12:00:00',
		]);

		\payment\Wallet::model()->insert($eWallet);

		return $eWallet;

	}

	private function createCashflowOn(string $date): \bank\Cashflow {

		$eImport = $this->getImport();

		$eCashflow = new \bank\Cashflow([
			'date' => $date,
			'bookingDate' => $date,
			'type' => \bank\Cashflow::CREDIT,
			'amount' => 25.0,
			'fitid' => 'TEST-'.uniqid(),
			'name' => '',
			'memo' => 'Test période des cagnottes',
			'account' => $eImport['account'],
			'import' => $eImport,
			'status' => \bank\Cashflow::WAITING,
			'apiOrder' => 0,
		]);

		\bank\Cashflow::model()->insert($eCashflow);

		return $eCashflow;

	}

	/** Le rapprochement d'une cagnotte, écrit directement : la création du Lib exige un mouvement rapprochable et n'ajoute rien à ce que le test lit. */
	private function createReconciliation(\payment\Wallet $eWallet, \bank\Cashflow $eCashflow, ?string $accountingHash = NULL): void {

		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => $eCashflow,
			'wallet' => $eWallet,
			'amount' => 25.0,
			'source' => \bank\Reconciliation::WALLET,
			'paidAt' => $eCashflow['date'],
			'paymentMethod' => $this->getMethodWallet(),
			'accountingHash' => $accountingHash,
		]);

		\bank\Reconciliation::model()->insert($eReconciliation);

	}

	/** Une cagnotte rapprochée dans le mois, créée bien avant : c'est la date du rapprochement qui la place. */
	private function createWalletReconciliatedInPeriod(string $source, ?string $accountingHash = NULL): \payment\Wallet {

		$eCashflow = $this->createCashflowOn($this->month.'-10');
		$eWallet = $this->createWallet($source, self::OUTSIDE, $eCashflow);
		$this->createReconciliation($eWallet, $eCashflow, $accountingHash);

		return $eWallet;

	}

	/** Une cagnotte créée dans le mois mais rapprochée bien avant : le rapprochement l'emporte, elle sort. */
	private function createWalletReconciliatedOutside(string $source): \payment\Wallet {

		$eCashflow = $this->createCashflowOn(self::OUTSIDE);
		$eWallet = $this->createWallet($source, $this->month.'-10', $eCashflow);
		$this->createReconciliation($eWallet, $eCashflow);

		return $eWallet;

	}

	private function contains(\Collection $cWallet, \payment\Wallet $eWallet): bool {

		return $cWallet->find(fn($e) => $e->is($eWallet))->notEmpty();

	}

	/** Les listes lues d'un côté, bornées par la période ou par les cagnottes données. */
	public function testReconciliatedIds(): void {

		$eWalletInPeriod = $this->createWalletReconciliatedInPeriod(\payment\Wallet::IN_PAYMENT);
		$eWalletOutside = $this->createWalletReconciliatedOutside(\payment\Wallet::IN_PAYMENT);
		$eWalletImported = $this->createWalletReconciliatedInPeriod(\payment\Wallet::IN_PAYMENT, 'AI00000000000000TEST');
		$eWalletFree = $this->createWallet(\payment\Wallet::IN_MANUAL, $this->month.'-10');
		$eWalletFreeOutside = $this->createWallet(\payment\Wallet::IN_MANUAL, self::OUTSIDE);

		$ids = [$eWalletInPeriod['id'], $eWalletOutside['id'], $eWalletImported['id'], $eWalletFree['id']];

		$reconciliated = WalletLib::getReconciliatedIds($ids);
		$this->assertTrue(in_array($eWalletInPeriod['id'], $reconciliated, TRUE) and in_array($eWalletOutside['id'], $reconciliated, TRUE) and in_array($eWalletImported['id'], $reconciliated, TRUE), 'les trois cagnottes rapprochées sont listées');
		$this->assertFalse(in_array($eWalletFree['id'], $reconciliated, TRUE), 'la cagnotte sans rapprochement ne l\'est pas');
		$this->assertEquals([], WalletLib::getReconciliatedIds([]), 'sans cagnotte à examiner, rien n\'est lu');

		$imported = WalletLib::getReconciliatedIds($ids, imported: TRUE);
		$this->assertTrue(in_array($eWalletImported['id'], $imported, TRUE), 'le rapprochement importé est listé comme tel');
		$this->assertFalse(in_array($eWalletInPeriod['id'], $imported, TRUE), 'celui jamais importé ne l\'est pas');

		$inPeriod = WalletLib::getIdsForPeriod($this->eStructure, $this->from, $this->to);
		$this->assertTrue(in_array($eWalletInPeriod['id'], $inPeriod, TRUE), 'rapprochée dans le mois, créée avant : dans la période');
		$this->assertTrue(in_array($eWalletImported['id'], $inPeriod, TRUE), 'rapprochée et importée dans le mois : dans la période');
		$this->assertTrue(in_array($eWalletFree['id'], $inPeriod, TRUE), 'jamais rapprochée, créée dans le mois : dans la période');
		$this->assertFalse(in_array($eWalletOutside['id'], $inPeriod, TRUE), 'créée dans le mois mais rapprochée avant : hors période');
		$this->assertFalse(in_array($eWalletFreeOutside['id'], $inPeriod, TRUE), 'jamais rapprochée, créée avant : hors période');

	}

	/** L'écran des cagnottes de la synthèse : le rapprochement date la cagnotte rapprochée, la création date les autres. */
	public function testGetWalletsUsesReconciliationDate(): void {

		$eWalletReconciliatedInPeriod = $this->createWalletReconciliatedInPeriod(\payment\Wallet::IN_MANUAL);
		$eWalletReconciliatedOutside = $this->createWalletReconciliatedOutside(\payment\Wallet::IN_MANUAL);
		$eWalletCreatedInPeriod = $this->createWallet(\payment\Wallet::IN_MANUAL, $this->month.'-10');
		$eWalletCreatedOutside = $this->createWallet(\payment\Wallet::IN_MANUAL, self::OUTSIDE);

		$cWallet = ResumeLib::getWallets($this->eStructure, $this->from, $this->to);

		$this->assertTrue($this->contains($cWallet, $eWalletReconciliatedInPeriod), 'rapprochée dans le mois, créée avant : listée');
		$this->assertFalse($this->contains($cWallet, $eWalletReconciliatedOutside), 'créée dans le mois, rapprochée avant : écartée');
		$this->assertTrue($this->contains($cWallet, $eWalletCreatedInPeriod), 'jamais rapprochée, créée dans le mois : listée');
		$this->assertFalse($this->contains($cWallet, $eWalletCreatedOutside), 'jamais rapprochée, créée avant : écartée');

	}

	/** La frise : une cagnotte dont le rapprochement est déjà importé ne compte plus parmi les restes à importer. */
	public function testCountNotImportedSkipsImportedReconciliation(): void {

		$before = ResumeLib::countNotImportedWallet($this->eStructure, WalletLib::getMonthsForPeriod($this->eStructure, $this->from, $this->to));
		$before = $before->offsetExists($this->month) ? $before[$this->month]['count'] : 0;

		$this->createWallet(\payment\Wallet::IN_MANUAL, $this->month.'-10');
		$eWalletImported = $this->createWallet(\payment\Wallet::IN_MANUAL, $this->month.'-12');
		$this->createReconciliation($eWalletImported, $this->createCashflowOn($this->month.'-12'), 'AI00000000000000TEST');

		$after = ResumeLib::countNotImportedWallet($this->eStructure, WalletLib::getMonthsForPeriod($this->eStructure, $this->from, $this->to));
		$after = $after->offsetExists($this->month) ? $after[$this->month]['count'] : 0;

		$this->assertEquals($before + 1, $after, 'une seule cagnotte de plus à importer : celle dont le rapprochement n\'est pas importé');

	}

	/** L'export : une cagnotte de règlement n'entre que rapprochée en banque, et à la date du rapprochement. */
	public function testExportRequiresReconciliationForPaymentWallets(): void {

		$eWalletReconciliatedInPeriod = $this->createWalletReconciliatedInPeriod(\payment\Wallet::IN_PAYMENT);
		$eWalletReconciliatedOutside = $this->createWalletReconciliatedOutside(\payment\Wallet::IN_PAYMENT);
		$eWalletNotReconciliated = $this->createWallet(\payment\Wallet::IN_PAYMENT, $this->month.'-10', $this->createCashflowOn($this->month.'-10'));
		$eWalletManual = $this->createWallet(\payment\Wallet::IN_MANUAL, $this->month.'-10');

		$cWallet = WalletLib::getForAccounting($this->eStructure, new \Search(['from' => $this->from, 'to' => $this->to]), FALSE);

		$this->assertTrue($this->contains($cWallet, $eWalletReconciliatedInPeriod), 'rapprochée dans le mois : exportée');
		$this->assertFalse($this->contains($cWallet, $eWalletReconciliatedOutside), 'rapprochée hors du mois : écartée');
		$this->assertFalse($this->contains($cWallet, $eWalletNotReconciliated), 'jamais rapprochée : écartée, même créée dans le mois');
		$this->assertTrue($this->contains($cWallet, $eWalletManual), 'une cagnotte manuelle entre sur sa création');

	}

}
?>
