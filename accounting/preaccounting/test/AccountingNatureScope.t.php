<?php
namespace preaccounting;

/**
 * Portée de l'exclusion par la nature comptable : un seul jeu de requêtes a le droit de l'appliquer.
 *
 * La règle, et la seule raison d'être de ce fichier : un anti-join sur `accountingNature` ne se
 * justifie que là où la vente écartée est reprise ailleurs. Une vente livrée jamais réglée d'un client
 * déclaré quitte « Règlements sans trace » parce que sa valeur est saisie au point de clôture
 * « Autoconsommation » (`financialYear\ClosingSelfConsumptionLib`). Écarter au-delà fait disparaître des
 * lignes que plus rien ne reprend : elles ne sont comptabilisées nulle part, et aucune erreur ne le
 * signale.
 *
 * Le lot 3 s'est trompé deux fois sur cette portée, dans les deux sens, et les deux fois la règle ne
 * vivait que dans un commentaire. Ce test la déplace dans du code qui tourne : il pose un client, une
 * vente réglée et une facture, puis vérifie que déclarer la nature ne les retire d'aucun des quatre
 * points d'entrée qui alimentent l'export et les écrans de contrôle.
 *
 * Chaque cas porte sa propre variante prouvante : la même mesure avec `accountingIgnoredAt` posé au
 * lieu de la nature doit, elle, retirer la ligne. Sans elle, un test vert ne distinguerait pas une
 * exclusion correctement retirée d'une requête qui ne trouve rien pour une autre raison.
 *
 * Tout est posé par le test et rien n'est cherché en base, comme l'exige le préambule de
 * AccountingTest ; la transaction du parent annule l'ensemble, y compris les écritures dans
 * `ouvretaferme`, qui partagent la connexion.
 *
 * Lancement : dev/test package=preaccounting file=AccountingNatureScope
 */
class AccountingNatureScopeTest extends \account\AccountingTest {

	private \selling\Customer $eCustomer;
	private \selling\Sale $eSale;
	private \selling\Invoice $eInvoice;
	private \financialYear\FinancialYear $eFinancialYear;
	private \payment\Method $eMethod;
	private string $from;
	private string $to;

	public function setUp(): void {

		parent::setUp();

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		if($eFinancialYear->empty()) {
			throw new \Exception('La structure de référence n\'a pas d\'exercice ouvert : les bornes de période ne peuvent pas être posées');
		}

		$this->eFinancialYear = $eFinancialYear;
		$this->from = $eFinancialYear['startDate'];
		$this->to = $eFinancialYear['endDate'];

		$this->eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'name' => 'Ai portée nature '.uniqid(),
			'firstName' => 'Ai',
			'lastName' => 'Portée',
			'email' => 'ai-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\Customer::model()->insert($this->eCustomer);

		$this->eSale = new \selling\Sale([
			'structure' => $this->eStructure,
			'customer' => $this->eCustomer,
			'profile' => \selling\Sale::SALE,
			'type' => \selling\Sale::PRIVATE,
			'taxes' => \selling\Sale::EXCLUDING,
			'hasVat' => FALSE,
			'preparationStatus' => \selling\Sale::DELIVERED,
			'paymentStatus' => \payment\Payment::PAID,
			'priceExcludingVat' => 20.00,
			'priceIncludingVat' => 20.00,
			'deliveredAt' => $this->from,
		]);

		\selling\Sale::model()->insert($this->eSale);

		$this->eMethod = $this->createMethod();

		// Réglée hors cahier de caisse : filterForAccountingCheck() écarte cash IS NOT NULL, et c'est
		// le règlement qui fait de cette vente une vente ordinaire que l'autoconsommation ne prend pas.
		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::SALE,
			'sale' => $this->eSale,
			'customer' => $this->eCustomer,
			'structure' => $this->eStructure,
			'amountIncludingVat' => 20.00,
			'method' => $this->eMethod,
			'methodName' => 'Ai',
			'status' => \payment\Payment::PAID,
			'paidAt' => $this->from,
		]);

		\payment\Payment::model()->insert($ePayment);

		$this->eInvoice = new \selling\Invoice([
			'structure' => $this->eStructure,
			'customer' => $this->eCustomer,
			'taxes' => \selling\Invoice::EXCLUDING,
			'hasVat' => FALSE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => 30.00,
			'priceIncludingVat' => 30.00,
			'netPriceIncludingVat' => 30.00,
			'status' => \selling\Invoice::CONFIRMED,
			'date' => $this->from,
		]);

		\selling\Invoice::model()->insert($this->eInvoice);

	}

	private function createMethod(): \payment\Method {

		$eMethod = new \payment\Method([
			'structure' => $this->eStructure,
			'fqn' => NULL,
			'name' => 'Ai portée nature '.uniqid(),
			'online' => FALSE,
			'status' => \payment\Method::ACTIVE,
		]);

		\payment\MethodLib::create($eMethod);

		return $eMethod;

	}

	/** Pose la nature, l'ignorance, ou remet le client dans son état ordinaire. */
	private function setNature(?string $nature, ?string $ignoredAt): void {

		\selling\Customer::model()
			->whereId($this->eCustomer)
			->update([
				'accountingNature' => $nature,
				'accountingIgnoredAt' => $ignoredAt,
			]);

	}

	/**
	 * Pose la tenue de l'exercice et l'assujettissement, en exploitant individuel, dont la contrepartie est le
	 * 108 du plan.
	 */
	private function setRegime(string $accountingMode, bool $hasVat): void {

		// Sans build() : le cas pose le régime d'un exercice ouvert, que l'écran ne laisse pas changer d'un geste
		\financialYear\FinancialYear::model()
			->whereId($this->eFinancialYear['id'])
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				},
				'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			]);

		// Sans build() : le cas pose l'assujettissement, que le formulaire de la configuration n'a pas à valider ici
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\ConfigurationLib::forget($this->eStructure);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Les lignes que l'export écrit pour la vente réglée, [compte, débit, crédit], triées par compte, filtré ou non par mode de règlement. */
	private function exportSale(\payment\Method $eMethod = new \payment\Method()): array {

		$eFinancialYear = \financialYear\FinancialYearLib::getById($this->eFinancialYear['id']);
		$cAccount = \account\AccountLib::deferred($this->eStructure, $eFinancialYear);

		$eSale = SaleLib::getForAccounting($this->eStructure, $this->search())->find(fn($eSale) => $eSale['id'] === $this->eSale['id'])->first();

		[$fecData, ] = new FecSaleLib($cAccount, eStructure: $this->eStructure, eSale: $eSale)->generate(eMethod: $eMethod);

		$lines = array_map(fn(array $line) => [
			$line[FecLib::FEC_COLUMN_ACCOUNT_LABEL],
			(float)$line[FecLib::FEC_COLUMN_DEBIT],
			(float)$line[FecLib::FEC_COLUMN_CREDIT],
		], $fecData);

		sort($lines);

		return $lines;

	}

	private function search(): \Search {
		return new \Search(['from' => $this->from, 'to' => $this->to]);
	}

	/**
	 * Cherche par la colonne et non par la clé : les accesseurs relus n'indexent pas tous leur
	 * collection par id, et un offsetExists() rendrait FALSE partout sans que rien ne le signale.
	 */
	private function contains(\Collection $cElement, int $id): bool {
		return $cElement->find(fn($e) => $e['id'] === $id)->count() > 0;
	}

	/** Les ventes que l'export FEC écrit : SaleLib::filterForAccountingCheck(). */
	private function saleIsExported(\selling\Sale $eSale): bool {
		return $this->contains(SaleLib::getForAccounting($this->eStructure, $this->search()), $eSale['id']);
	}

	/** Les ventes réglées de la période, source des écrans de contrôle des articles. */
	private function saleIsChecked(\selling\Sale $eSale): bool {
		return in_array($eSale['id'], SaleLib::getPaidSaleIdsForPeriod($this->eStructure, $this->from, $this->to), TRUE);
	}

	/** Les factures que l'export FEC écrit : InvoiceLib::getForExport(). */
	private function invoiceIsExported(): bool {
		return $this->contains(InvoiceLib::getForExport($this->eStructure, $this->search()), $this->eInvoice['id']);
	}

	/** Les factures sans règlement à contrôler : InvoiceLib::filterForAccountingCheck(). */
	private function invoiceIsChecked(): bool {
		return $this->contains(InvoiceLib::getForAccountingCheck($this->eStructure, $this->search()), $this->eInvoice['id']);
	}

	/** Les ventes de « Règlements sans trace » : ResumeLib::filterUnpaidSales(). */
	private function isUnpaid(\selling\Sale $eSale): bool {
		return $this->contains(ResumeLib::getUnpaidSales($this->eStructure, $this->from, $this->to), $eSale['id']);
	}

	/**
	 * Le contrôle sait-il trouver ? Sans quoi tout ce qui suit serait vert pour la mauvaise raison.
	 *
	 * Un client ordinaire doit être présent partout : si l'une de ces quatre mesures rendait FALSE, la
	 * fixture serait fautive et les tests suivants ne mesureraient pas la portée de la nature.
	 */
	public function testOrdinaryCustomerIsEverywhere(): void {

		$this->setNature(NULL, NULL);

		$this->assertTrue($this->saleIsExported($this->eSale), 'client ordinaire : sa vente réglée part au FEC');
		$this->assertTrue($this->saleIsChecked($this->eSale), 'client ordinaire : sa vente réglée est contrôlée');
		$this->assertTrue($this->invoiceIsExported(), 'client ordinaire : sa facture part au FEC');
		$this->assertTrue($this->invoiceIsChecked(), 'client ordinaire : sa facture est contrôlée');

	}

	/**
	 * Le cœur de la règle : déclarer la nature ne retire rien de ce que l'autoconsommation ne prend pas.
	 *
	 * Une vente réglée et une facture sont toujours lues : l'argent est entré. Si l'une de ces quatre lectures
	 * tombe, c'est qu'un anti-join sur accountingNature a été rendu à un jeu de requêtes qui écarte plus large
	 * que ce que la source d'autoconsommation reprend. Ce qui change, c'est l'écriture du règlement de 20,00 à
	 * l'export : la contrepartie de l'autoconsommation, le 108 de l'exploitant individuel, au lieu du produit,
	 * dont la valeur vient du point de clôture. Au réel la trésorerie est débitée en face, au compte d'attente
	 * pour ce règlement qu'aucun mouvement bancaire ne rapproche, comme celui d'un client ordinaire. Au livre des
	 * recettes, le mouvement en tient lieu. Filtré par mode de règlement, l'export garde ce règlement sur son
	 * mode et l'écarte sur un autre, comme celui d'une vente ordinaire.
	 */
	public function testDeclaredCustomerLosesNothing(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode, $hasVat);
			$this->setNature(\selling\Customer::SELF_CONSUMPTION, NULL);

			$this->assertTrue($this->saleIsExported($this->eSale), $label.', nature déclarée, la vente réglée part toujours au FEC');
			$this->assertTrue($this->saleIsChecked($this->eSale), $label.', nature déclarée, la vente réglée est toujours contrôlée');
			$this->assertTrue($this->invoiceIsExported(), $label.', nature déclarée, la facture part toujours au FEC');
			$this->assertTrue($this->invoiceIsChecked(), $label.', nature déclarée, la facture est toujours contrôlée');

			$expected = [[\account\AccountLabelLib::pad((string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS), 0.0, 20.0]];

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
				$expected[] = [\account\AccountLabelLib::pad((string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS), 20.0, 0.0];
			}

			$this->assertEquals($expected, $this->exportSale(), $label.', le règlement crédite le 108, rien au produit');
			$this->assertEquals($expected, $this->exportSale($this->eMethod), $label.', filtré sur son mode, le règlement part');
			$this->assertEquals([], $this->exportSale($this->createMethod()), $label.', filtré sur un autre mode, il ne part pas');

		});

	}

	/**
	 * La variante qui prouve que les quatre mesures savent retirer une ligne.
	 *
	 * L'ignorance, elle, écarte partout et c'est juste : rien de ce qui concerne un client ignoré ne
	 * doit être écrit. Sans ce test, les assertions ci-dessus ne distingueraient pas une exclusion
	 * correctement retirée d'une requête devenue incapable d'exclure quoi que ce soit.
	 */
	public function testIgnoredCustomerIsRemovedEverywhere(): void {

		$this->setNature(NULL, date('Y-m-d H:i:s'));

		$this->assertFalse($this->saleIsExported($this->eSale), 'client ignoré : sa vente ne part pas au FEC');
		$this->assertFalse($this->saleIsChecked($this->eSale), 'client ignoré : sa vente n\'est pas contrôlée');
		$this->assertFalse($this->invoiceIsExported(), 'client ignoré : sa facture ne part pas au FEC');
		$this->assertFalse($this->invoiceIsChecked(), 'client ignoré : sa facture n\'est pas contrôlée');

	}

	/**
	 * L'autre moitié : une vente livrée jamais réglée d'un client déclaré quitte bien « Règlements sans
	 * trace » et l'export, parce que sa valeur est saisie au point de clôture. C'est le seul endroit où
	 * l'exclusion par la nature est juste.
	 */
	public function testUnpaidSaleLeavesUnpaidSales(): void {

		$eSaleUnpaid = new \selling\Sale([
			'structure' => $this->eStructure,
			'customer' => $this->eCustomer,
			'profile' => \selling\Sale::SALE,
			'type' => \selling\Sale::PRIVATE,
			'taxes' => \selling\Sale::EXCLUDING,
			'hasVat' => FALSE,
			'preparationStatus' => \selling\Sale::DELIVERED,
			'priceExcludingVat' => 10.00,
			'priceIncludingVat' => 10.00,
			'deliveredAt' => $this->from,
		]);

		\selling\Sale::model()->insert($eSaleUnpaid);

		$this->setNature(NULL, NULL);

		$this->assertTrue($this->isUnpaid($eSaleUnpaid), 'client ordinaire : sa vente non réglée est un règlement à retrouver');

		$this->setNature(\selling\Customer::SELF_CONSUMPTION, NULL);

		$this->assertFalse($this->isUnpaid($eSaleUnpaid), 'nature déclarée : sa vente non réglée n\'est plus un règlement à retrouver');
		$this->assertFalse($this->saleIsExported($eSaleUnpaid), 'nature déclarée : cette vente-là quitte le jeu ordinaire, parce qu\'elle est reprise au point de clôture');
		$this->assertTrue($this->saleIsExported($this->eSale), 'nature déclarée : la vente réglée du même client, elle, y reste');

	}

}
?>
