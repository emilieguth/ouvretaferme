<?php
namespace preaccounting;

/**
 * Contrôle des ACOMPTES : les écritures d'une facture d'acompte et de la facture finale qui la reprend
 * sont équilibrées, des deux côtés — à l'import, où c'est le règlement qui les produit
 * (`FecPaymentLib`), et au document, où c'est la facture (`FecInvoiceLib`).
 *
 * Le cas listait à la main deux factures finales de la copie de production (23936 et 23939) sur une
 * fenêtre de juillet 2026, avec en tête un « ⚠️ À RENSEIGNER » qui demandait au lecteur d'aller
 * chercher lui-même des identifiants. Il cumulait ses verdicts dans un `$allBalanced` initialisé à
 * vrai et n'affirmait qu'une fois, à la fin : une fenêtre vide, une facture déplacée par un
 * rechargement, et le fichier passait au vert sans avoir rien contrôlé, ce qui est le seul défaut qu'un
 * contrôle ne peut pas se permettre.
 *
 * Le cas pose désormais sa vente, son acompte et sa finale, et compte ce qu'il a trouvé avant de juger.
 *
 * En l'atteignant il a trouvé un défaut que personne n'avait mesuré : à l'import, l'écriture du
 * règlement d'une finale qui reprend un acompte sortait déséquilibrée du montant de l'acompte.
 * `Payment::getAccountingGap()` comparait le TTC de la facture à son seul `paymentAmount`, qui ne
 * compte que les règlements de la facture elle-même : la reprise d'acompte était donc annoncée comme un
 * écart comptable et logeait ses euros en compte d'attente une seconde fois. Corrigé en comparant à
 * `netPriceIncludingVat`, qui est le solde attendu et vaut le TTC en l'absence d'acompte ;
 * `testDepositTakeoverLeavesNoAccountingGap()` le tient.
 *
 * L'ancien fichier ne pouvait pas le voir : ses deux factures, la 23936 et la 23939, portent
 * `deposits = []`. Il croyait contrôler des acomptes et n'en contrôlait aucun.
 *
 * L'acompte est passé à l'état généré avant que la finale ne soit créée :
 * `InvoiceLib::handleDepositsBeforeCreate()` lève sur un acompte encore confirmé, et supprime un
 * acompte resté en brouillon. Entre les deux, l'état généré est le seul qui laisse la finale le
 * reprendre.
 *
 * Lancement : dev/test package=preaccounting file=DumpDeposit
 */
class DumpDepositTest extends FecFixtureTest {

	/** La vente reprise par l'acompte puis par la finale, à deux taux : un acompte se proratise. */
	private const ITEMS = [[120.00, 5.5], [80.00, 20.0]];

	/** L'acompte versé, et ce qu'il laisse à solder sur la finale. */
	private const DEPOSIT_AMOUNT = 50.00;

	/** Ce qu'il manque à la facture du contre-exemple, pour que l'écart cherché ait une valeur connue. */
	private const UNDERPAID_GAP = 2.00;

	/** L'assujettissement de la structure avant le cas, que la transaction ne rend pas à sa mémoire. */
	private bool $hasVat;

	public function setUp(): void {

		parent::setUp();

		$this->hasVat = \structure\Structure::getConnected()->conf()['hasVat'];

	}

	/** `Structure::conf()` mémoïse la configuration hors de la transaction : sans cette remise, l'assujettissement posé par un cas suit les classes lancées après celle-ci. */
	public function tearDown(): void {

		parent::tearDown();

		\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVat;

	}

	private function dump(string $label, array $fec): float {

		echo "\n=== ".$label." ===\n";

		$totalDebit = 0.0;
		$totalCredit = 0.0;

		foreach($fec as $operation) {

			$debit = (float)$operation[FecLib::FEC_COLUMN_DEBIT];
			$credit = (float)$operation[FecLib::FEC_COLUMN_CREDIT];

			$totalDebit += $debit;
			$totalCredit += $credit;

			echo sprintf("  %-10s  D %8.2f  C %8.2f  %s\n", $operation[FecLib::FEC_COLUMN_ACCOUNT_LABEL], $debit, $credit, $operation[FecLib::FEC_COLUMN_PAYMENT_METHOD] ?? '');

		}

		echo sprintf("  %-10s    %8.2f    %8.2f\n", 'TOTAL', $totalDebit, $totalCredit);

		return round($totalDebit - $totalCredit, 2);

	}

	/**
	 * Une vente réglée en deux fois : un acompte, facturé et rapproché, puis le solde, facturé par la
	 * finale et rapproché à son tour. Rendues les deux factures, acompte d'abord.
	 */
	private function createSaleWithDeposit(): array {

		$eSale = $this->createSaleWithItems(self::ITEMS, withPayment: FALSE);

		$ePaymentDeposit = $this->createPayment($eSale, self::DEPOSIT_AMOUNT, $this->getMethodTransfer());

		$eInvoiceDeposit = $this->setInvoiceGenerated($this->createInvoiceDeposit($eSale, $ePaymentDeposit));

		$this->reconcileInvoicePayment($eInvoiceDeposit, self::DEPOSIT_AMOUNT);

		$eInvoiceFinal = $this->createInvoice($eSale);

		$remaining = round($eInvoiceFinal['priceIncludingVat'] - self::DEPOSIT_AMOUNT, 2);

		$this->createPayment($eInvoiceFinal, $remaining, $this->getMethodTransfer());
		$this->reconcileInvoicePayment($eInvoiceFinal, $remaining);

		return [$eInvoiceDeposit, \selling\InvoiceLib::getById($eInvoiceFinal['id'])];

	}

	public function testDepositsAreBalanced(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		[$eInvoiceDeposit, $eInvoiceFinal] = $this->createSaleWithDeposit();

		$this->assertEquals([$eInvoiceDeposit['id']], array_map(intval(...), $eInvoiceFinal['deposits']), 'la finale reprend l\'acompte posé');

		$ids = [$eInvoiceDeposit['id'], $eInvoiceFinal['id']];

		// Chemin IMPORT : c'est le règlement qui porte l'écriture
		$cPayment = ResumeLib::getPayments($this->getStructureAccounting(), 'invoice', \Clock::date(), \Clock::date(), \invoicing\Invoicing::OUT)
			->find(fn($ePayment) => in_array((int)$ePayment['invoice']['id'], $ids));

		$this->assertEquals(2, $cPayment->count(), 'les deux règlements, celui de l\'acompte et celui du solde, sont servis à l\'import');

		foreach($cPayment as $ePayment) {

			$label = '[IMPORT] règlement de '.$ePayment['invoice']['number'].' ('.$ePayment['invoice']['profile'].') payé '.$ePayment['amountIncludingVat'];

			$this->assertEquals(0.0, $this->dump($label, $ePayment['operations']), $label.' : équilibré');

		}

		// Chemin DOCUMENT : c'est la facture qui porte l'écriture
		$cInvoice = InvoiceLib::getDepositsByIds($ids);

		$this->assertEquals(2, count($cInvoice), 'les deux factures sont ventilables au document');

		foreach($ids as $id) {

			$eInvoice = $cInvoice[$id];
			$label = '[DOCUMENT] facture '.$eInvoice['number'].' ('.$eInvoice['profile'].')';

			[$fec, ] = new FecInvoiceLib($this->getAccounts(), eStructure: $this->getStructureAccounting(), eInvoice: $eInvoice, forImport: TRUE)->generate();

			$this->assertTrue(count($fec) > 0, $label.' : génère des lignes');
			$this->assertEquals(0.0, $this->dump($label, $fec), $label.' : équilibré');

		}

	}

	/**
	 * L'acompte repris par la finale n'est pas un écart comptable.
	 *
	 * `paymentAmount` ne compte que les règlements portés par la facture elle-même, et celui de l'acompte
	 * est porté par la facture d'acompte : une finale soldée semble donc impayée du montant de l'acompte
	 * si on la compare à son TTC. Le contre-exemple est là pour la raison habituelle : un contrôle qui ne
	 * trouve rien ne vaut que s'il sait trouver, et une facture sous-payée de 10 doit annoncer 10.
	 */
	public function testDepositTakeoverLeavesNoAccountingGap(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		[, $eInvoiceFinal] = $this->createSaleWithDeposit();

		$this->assertEquals(0.0, $this->getPaymentGap($eInvoiceFinal), 'la finale soldée n\'a plus rien à régler : l\'acompte repris n\'est pas un écart');

		$this->assertEquals(self::UNDERPAID_GAP, $this->getPaymentGap($this->createInvoiceUnderpaid()), 'une facture sous-payée annonce bien ce qu\'il lui manque');

	}

	/**
	 * Le livre des recettes ne connaît que le compte de ventes : la finale et la reprise de son acompte y
	 * reconnaissent le produit sur 70000000, au règlement comme au document. La comptabilité d'engagement
	 * le reconnaît au document seul, sur les comptes fins des articles.
	 */
	public function testDepositTakeoverFollowsTheSalesAccountOfTheRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setHasVat($hasVat);

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->setAccountingType(\financialYear\FinancialYear::CASH);
			}

			[, $eInvoiceFinal] = $this->createSaleWithDeposit();

			$ePayment = ResumeLib::getPayments($this->getStructureAccounting(), 'invoice', \Clock::date(), \Clock::date(), \invoicing\Invoicing::OUT)
				->find(fn($ePayment) => (int)$ePayment['invoice']['id'] === $eInvoiceFinal['id'])
				->first();

			[$fecDocument, ] = new FecInvoiceLib($this->getAccounts(), eStructure: $this->getStructureAccounting(), eInvoice: InvoiceLib::getDepositsByIds([$eInvoiceFinal['id']])[$eInvoiceFinal['id']], forImport: TRUE)->generate();

			$classAccount = \account\AccountLabelLib::pad((string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS);

			foreach([
				'règlement' => $ePayment['operations'],
				'document' => $fecDocument,
			] as $path => $fec) {

				$accounts = array_values(array_unique(array_filter(
					array_map(strval(...), array_column($fec, FecLib::FEC_COLUMN_ACCOUNT_LABEL)),
					fn($account) => \account\AccountLabelLib::isFromClass($account, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS)
				)));

				if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
					$this->assertEquals([$classAccount], $accounts, $label.' / '.$path.' : le produit et sa reprise ne connaissent que le compte de ventes');
				} else if($path === 'règlement') {
					$this->assertEquals([], $accounts, $label.' / '.$path.' : à l\'engagement, le règlement solde le client sans reconnaître de produit');
				} else {
					$this->assertTrue(count($accounts) > 0 and in_array($classAccount, $accounts) === FALSE, $label.' / '.$path.' : le produit et sa reprise gardent les comptes des articles');
				}

			}

		});

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Sans build() : le décor pose un booléen déjà typé, il n'y a ni saisie ni borne à valider
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	/** Une facture sans acompte, réglée et rapprochée à UNDERPAID_GAP près. */
	private function createInvoiceUnderpaid(): \selling\Invoice {

		$eInvoice = $this->createInvoice($this->createSaleWithItems(self::ITEMS, withPayment: FALSE));

		$paid = round($eInvoice['priceIncludingVat'] - self::UNDERPAID_GAP, 2);

		$this->createPayment($eInvoice, $paid, $this->getMethodTransfer());
		$this->reconcileInvoicePayment($eInvoice, $paid);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

	/**
	 * L'écart comptable d'une facture, lu par le chemin de l'écran : `ResumeLib::getPayments()` est ce
	 * qui le pose sur le règlement, et c'est la même lecture qui alimente l'export.
	 */
	private function getPaymentGap(\selling\Invoice $eInvoice): float {

		$cPayment = ResumeLib::getPayments($this->getStructureAccounting(), 'invoice', \Clock::date(), \Clock::date(), \invoicing\Invoicing::OUT)
			->find(fn($ePayment) => (int)$ePayment['invoice']['id'] === $eInvoice['id']);

		$this->assertEquals(1, $cPayment->count(), 'le règlement de '.$eInvoice['number'].' est servi à l\'import');

		return $cPayment->first()['accountingGap'];

	}

}
?>
