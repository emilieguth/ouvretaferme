<?php
namespace preaccounting;

/**
 * Contreparties de l'export FEC de la précomptabilité.
 *
 * Trois choses y sont éprouvées :
 * - un règlement partiel sur une vente à plusieurs taux de TVA : le reliquat impayé se cumule sur tous
 *   les taux, l'écriture reste équilibrée ;
 * - la contrepartie choisie (411 ou 471) porte le numéro de client sur toutes ses lignes, le règlement
 *   non rapproché comme le reliquat impayé, et 471 est la contrepartie par défaut ;
 * - le filtre par mode de règlement atteint les factures, que leur requête ne filtre pas.
 *
 * Les deux premiers cas empruntaient une vente à la copie de production : la 202204 pour ses deux taux
 * de TVA, la 92641 pour son client numéroté, chacune sous une garde qui décrivait la forme attendue et
 * échouait quand un rechargement l'avait déplacée. Le troisième exportait décembre 2025 et cherchait
 * dans son résultat deux modes de règlement réellement employés par la structure : un mois sans facture
 * réglée, et le filtre n'était plus éprouvé du tout. Les trois posent désormais leurs ventes, leurs
 * factures et leurs modes, et n'affirment que sur eux.
 *
 * Le règlement partiel reste posé en mémoire et n'est pas écrit : ce que le cas éprouve est la
 * ventilation d'un montant réglé inférieur au TTC, pas le geste qui le produit.
 *
 * Lancement : dev/test package=preaccounting file=FecCounterpart
 */
class FecCounterpartTest extends FecFixtureTest {

	const ACCOUNTING_TYPE = \financialYear\FinancialYear::CASH;

	/** Deux taux sur une même vente : c'est sur eux que se mesure le cumul du reliquat impayé. */
	private const ITEMS_MULTI_VAT = [[60.00, 5.5], [40.00, 20.0]];

	private const ITEMS_SIMPLE = [[100.00, 5.5]];

	/** Le compte des encaissements par cagnotte, un compte client du plan de la structure de référence (classe 41 exigée). */
	private const ACCOUNT_WALLET = '4197';

	public function testPartialPaymentBalancesOnEveryVatRate(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eSale = $this->getSaleForFec($this->createSaleWithItems(self::ITEMS_MULTI_VAT)['id']);

		$this->assertEquals(2, count($eSale['vatByRate']), 'la vente posée porte bien deux taux de TVA');
		$this->assertEquals(1, $eSale['cPayment']->count(), 'et un seul règlement');

		$priceIncludingVat = round($eSale['priceIncludingVat'], 2);

		$this->setPaid($eSale, round($priceIncludingVat / 2, 2));

		$totals = $this->totals($this->generate($eSale, NULL));

		$this->assertEquals($priceIncludingVat, $totals['debit'], 'règlement + reliquat impayé = TTC');
		$this->assertEquals($priceIncludingVat, $totals['credit'], 'produits + TVA = TTC');

	}

	public function testCounterpartCarriesCustomerNumber(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eSale = $this->getSaleForFec($this->createSaleWithItems(self::ITEMS_SIMPLE)['id']);

		// `CustomerLib::create()` numérote tout client qu'il écrit : c'est ce numéro que la contrepartie
		// doit reporter sur chacune de ses lignes.
		$document = $eSale['customer']['document'];

		$this->assertTrue($document !== NULL, 'le client du décor porte un numéro');

		$this->setPaid($eSale, round($eSale['priceIncludingVat'] / 2, 2));

		$cases = [
			'sans choix' => [NULL, \account\AccountSetting::WAITING_ACCOUNT_SUBCLASS],
			'471' => [(string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS, \account\AccountSetting::WAITING_ACCOUNT_SUBCLASS],
			'411' => [\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS],
		];

		foreach($cases as $case => [$counterpart, $class]) {

			$labels = array_column(
				array_filter($this->generate($eSale, $counterpart), fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_IS_SUMMED] === 0),
				FecLib::FEC_COLUMN_ACCOUNT_LABEL
			);

			$this->assertEquals(2, count($labels), $case.' : une ligne pour le règlement, une pour le reliquat');
			$this->assertEquals([\account\AccountLabelLib::pad($class.$document)], array_values(array_unique($labels)), $case.' : '.implode(', ', $labels));

		}

	}

	/**
	 * Le règlement en cagnotte d'un marché est un agrégat virtuel de ceux de ses ventes
	 * (`PaymentMarketLib::calculateAggregation()`) : c'est la vente du client qui débite sa cagnotte, et
	 * l'agrégat ne porte aucun mouvement de cagnotte. Son mode suffit à dire où va l'argent, et le compte
	 * d'attente n'a pas à le recevoir (une structure en prod, 20 marchés exportés en 471 au lieu du 4190).
	 */
	public function testMarketWalletPaymentGoesToWalletAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setWalletCustomerAccountNumber(self::ACCOUNT_WALLET);

		$eSale = $this->getSaleForFec($this->createSaleWithItems(self::ITEMS_SIMPLE)['id']);

		// Posé en mémoire comme l'agrégat du marché, que rien n'écrit sur un règlement d'un document
		$ePayment = $eSale['cPayment']->first();
		$ePayment['method'] = $this->getMethodWallet();
		$ePayment['methodWallet'] = new \payment\Wallet();
		$ePayment['status'] = \payment\Payment::PAID;

		$this->setPaid($eSale, round($eSale['priceIncludingVat'], 2));

		$labels = array_column(
			array_filter($this->generate($eSale, NULL), fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_IS_SUMMED] === 0),
			FecLib::FEC_COLUMN_ACCOUNT_LABEL
		);

		$this->assertEquals([\account\AccountLabelLib::pad(self::ACCOUNT_WALLET)], array_values(array_unique($labels)), 'la contrepartie est le compte de la cagnotte : '.implode(', ', $labels));

	}

	public function testMethodFilterReachesInvoices(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eMethodKept = $this->getMethodCheck();
		$eMethodFiltered = $this->getMethodTransfer();

		$this->createInvoice($this->createSaleWithItems(self::ITEMS_SIMPLE, eMethod: $eMethodKept));
		$this->createInvoice($this->createSaleWithItems(self::ITEMS_SIMPLE, eMethod: $eMethodFiltered));

		// Sans filtre, les deux factures sortent : c'est ce qui prouve que le cas sait trouver, et qu'un
		// export vide ne le rendrait pas vert.
		$names = $this->getInvoiceMethodNames(NULL);

		$this->assertTrue(in_array($eMethodKept['name'], $names), 'sans filtre, la facture réglée en « '.$eMethodKept['name'].' » est exportée');
		$this->assertTrue(in_array($eMethodFiltered['name'], $names), 'sans filtre, celle réglée en « '.$eMethodFiltered['name'].' » aussi');

		$leaks = array_filter(
			$this->getExport($eMethodKept['id']),
			fn($line) => in_array($line[FecLib::EXTRA_FEC_COLUMN_ORIGIN], ['sale', 'invoice', 'invoicing']) and $line[FecLib::FEC_COLUMN_PAYMENT_METHOD] === $eMethodFiltered['name']
		);

		$this->assertEquals(0, count($leaks), 'filtré sur « '.$eMethodKept['name'].' », aucune ligne en « '.$eMethodFiltered['name'].' »');

	}

	// -------------------------------------------------------------------------

	/**
	 * Le montant réglé, posé en mémoire sur la vente et son règlement : la ventilation le lit là, et
	 * l'écrire ferait passer la vente par des règles de solde qui ne sont pas l'objet du cas.
	 */
	private function setPaid(\selling\Sale $eSale, float $amount): void {

		$eSale['cPayment']->first()['amountIncludingVat'] = $amount;
		$eSale['paymentAmount'] = $amount;

	}

	private function generate(\selling\Sale $eSale, ?string $counterpart): array {

		[$fec, ] = new FecSaleLib($this->getAccounts(), eStructure: $this->eStructure, eSale: $eSale)->generate($counterpart);

		return $fec;

	}

	/** L'export du jour, où le décor date toutes ses écritures, filtré ou non par mode de règlement. */
	private function getExport(?int $methodId): array {

		$search = new \Search([
			'from' => \Clock::date(),
			'to' => \Clock::date(),
			'counterpart' => NULL,
			'accountNumber' => NULL,
			'customer' => new \selling\Customer(),
			'filter' => NULL,
		]);

		return FecLib::getExport($this->getStructureAccounting(), $search, $methodId, 0)['operations'];

	}

	private function getInvoiceMethodNames(?int $methodId): array {

		return array_values(array_unique(array_column(
			array_filter(
				$this->getExport($methodId),
				fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ORIGIN] === 'invoice' and $line[FecLib::FEC_COLUMN_PAYMENT_METHOD] !== ''
			),
			FecLib::FEC_COLUMN_PAYMENT_METHOD
		)));

	}

}
?>
