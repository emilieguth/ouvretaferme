<?php
namespace preaccounting;

/**
 * Une vente de caisse d'un marché éclaté entre en comptabilité sous le client du marché.
 *
 * Une vente de caisse n'a presque jamais de client (155 792 sur 164 924 sur la copie de dev) : son
 * argent est celui du marché, dont le client collectif est le seul tiers qui ait un sens. Tant que le
 * marché sort par son groupé, ce client est lu sur le marché et tout va bien. Dès que le marché est
 * éclaté (lot 1, `FecSaleMarketBank` : d'emblée sur un mode de `MethodLib::BANK` depuis la règle du
 * 23/09, ou par une vente de caisse prise au cahier ou en banque), ce sont les ventes de caisse qui
 * sortent une à une, et c'est leur client à elles qui était lu : un compte d'attente `47100000` sans
 * sous-compte à l'export, un tiers « Anonyme » créé à l'import, « Anonyme » à l'écran des règlements
 * sans trace. `Sale::getAccountingCustomer()` rend le client propre de la vente quand elle en porte un,
 * le client du marché pour une vente de caisse qui n'en a pas (recette du 23/09 : « préférer le
 * client quand c'est possible »), et les trois lecteurs l'appellent.
 *
 * Le nom du client ne se lit pas dans les lignes FEC : `FecLib::getFecLine()` écrit `compAuxNum` et
 * `compAuxLib` vides. Ce que l'export montre, c'est le sous-compte d'attente, `471` suivi du numéro
 * de client (`FecLib::getCounterparts()`) ; ce que l'import montre, c'est le tiers des écritures.
 *
 * Lancement : dev/test package=preaccounting file=FecSaleMarketCustomer
 */
class FecSaleMarketCustomerTest extends FecFixtureTest {

	const ACCOUNTING_TYPE = \financialYear\FinancialYear::CASH;

	const FIRST = 12.00;
	const SECOND = 8.00;
	const THIRD = 6.00;
	const ORDINARY = 5.00;

	/**
	 * Le mode du décor est le virement, de `MethodLib::BANK` : un marché de ce mode est éclaté d'emblée
	 * (règle du 23/09), ses ventes de caisse sortent une à une et se rapprochent en banque.
	 */
	protected function getMethod(): \payment\Method {

		return $this->getMethodTransfer();

	}

	/**
	 * Un marché clos de deux ventes de caisse, dont les articles portent un compte. Sur le mode du décor
	 * sans autre précision ; par chèque quand un cas a besoin d'un marché qui reste entier.
	 */
	private function createMarketOfTwo(\payment\Method $eMethod = new \payment\Method()): \selling\Sale {

		$eSaleMarket = $this->createMarket([self::FIRST, self::SECOND], \Clock::date(), $eMethod);

		$this->setMarketItemsAccount($eSaleMarket);

		return $eSaleMarket;

	}

	/**
	 * Un marché clos de trois ventes de caisse, pour que deux restent sans trace une fois la troisième
	 * rapprochée : l'une avec un client propre, l'autre sans, sous les mêmes filtres.
	 */
	private function createMarketOfThree(): \selling\Sale {

		$eSaleMarket = $this->createMarket([self::FIRST, self::SECOND, self::THIRD], \Clock::date());

		$this->setMarketItemsAccount($eSaleMarket);

		return $eSaleMarket;

	}

	/** Les ventes de caisse du marché, par identifiant, dans l'ordre de leur création. */
	private function getMarketSales(\selling\Sale $eSaleMarket): array {

		$ids = \selling\SaleLib::getByParent($eSaleMarket, FALSE)->getIds();
		sort($ids);

		return $ids;

	}

	/** Une vente ordinaire du jour, à son propre client, réglée par virement sans trace bancaire. */
	private function createOrdinarySale(): \selling\Sale {

		return $this->createSaleWithItems([[self::ORDINARY, 20.0]], eMethod: $this->getMethod());

	}

	/**
	 * Le décor ne pose jamais de client sur une vente de caisse (`MarketLib::createFromMarket()` la crée
	 * avec un client vide) : celui-ci se pose après coup, par le Lib, sur la vente relue entière.
	 */
	private function setOwnCustomer(int $saleId, \selling\Customer $eCustomer): void {

		$eSale = \selling\SaleLib::getById($saleId);
		$eSale['customer'] = $eCustomer;

		\selling\SaleLib::update($eSale, ['customer']);

	}

	/** Le client relu en base, avec son numéro et son tiers, que le décor ne pose pas à la création. */
	private function reloadCustomer(\selling\Customer $eCustomer): \selling\Customer {

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	/** Le règlement d'une vente sur le mode du décor. */
	private function getPaymentOfSale(int $saleId): \payment\Payment {

		return \payment\Payment::model()
			->select(['id', 'accountingHash'])
			->whereSale($saleId)
			->whereMethod($this->getMethod())
			->get();

	}

	/**
	 * L'export des ventes du jour, avec les filtres de l'écran, réduit aux lignes des ventes données :
	 * la structure hôte peut porter d'autres ventes du jour.
	 */
	private function export(array $ids): array {

		$search = $this->getSearch();
		$search->set('from', \Clock::date());
		$search->set('to', \Clock::date());

		[$fec, ] = new FecSaleLib(
			$this->getAccounts(),
			eStructure: $this->getStructureAccounting(),
			search: $search,
		)->generate();

		return array_values(array_filter($fec, fn($line) => in_array($line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID], $ids, TRUE)));

	}

	/** Le nombre de lignes d'une vente dans l'export, 0 quand elle n'y est pas. */
	private function countLines(array $fec, int $saleId): int {

		return count(array_filter($fec, fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $saleId));

	}

	/** Les libellés de compte d'attente d'une vente : ses lignes débitées en 471, sans doublon. */
	private function getWaitingLabels(array $fec, int $saleId): array {

		$labels = [];

		foreach($fec as $line) {

			$label = (string)$line[FecLib::FEC_COLUMN_ACCOUNT_LABEL];

			if(
				$line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $saleId and
				$line[FecLib::FEC_COLUMN_DEBIT] > 0 and
				str_starts_with($label, (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS)
			) {
				$labels[] = $label;
			}

		}

		return array_values(array_unique($labels));

	}

	/** Le sous-compte d'attente d'un client, tel que `FecLib::getCounterparts()` le construit hors import. */
	private function getWaitingLabelOf(\selling\Customer $eCustomer): string {

		return \account\AccountLabelLib::pad(\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS.$eCustomer['document']);

	}

	/**
	 * Le rapprochement par le chemin du produit, `build()` puis `create()` sur le même élément, comme
	 * `FecSaleMarketBank::reconciliate()` : c'est `build()` qui traverse l'étape `reconcilable`.
	 */
	private function reconciliate(int $paymentId): void {

		$ePayment = \payment\PaymentLib::getById($paymentId);

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $ePayment['amountIncludingVat'], 'Virement du décor');

		$fw = new \FailWatch();

		$eReconciliation = new \bank\Reconciliation(['source' => \bank\Reconciliation::SALE, 'payment' => $ePayment]);

		$eReconciliation->build(\bank\ReconciliationLib::getPropertiesCreate(), [
			'source' => \bank\Reconciliation::SALE,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => $ePayment['amountIncludingVat'],
		]);

		if($this->assertTrue($fw->ok(), 'le rapprochement du décor passe build()') === FALSE) {
			return;
		}

		\bank\ReconciliationLib::create($eReconciliation);

	}

	/** L'import des règlements de vente du mois, tel que l'écran le lance ; `ImportLib::do()` rend TRUE quand il a écarté un règlement. */
	private function import(): bool {

		$this->setAdminOnline();

		return ImportLib::do($this->getStructureAccounting(), 'sale', substr(\Clock::date(), 0, 7).'-01', $this->getRegister(), \invoicing\Invoicing::OUT);

	}

	/** Les tiers que portent les écritures d'un même groupe, par nom, sans doublon. */
	private function getThirdPartyNames(string $hash): array {

		$cOperation = \journal\Operation::model()
			->select(['id', 'thirdParty' => ['name']])
			->whereHash($hash)
			->getCollection();

		$names = [];

		foreach($cOperation as $eOperation) {
			$names[] = $eOperation['thirdParty']['name'] ?? NULL;
		}

		return array_values(array_unique($names));

	}

	private function countOperations(string $hash): int {

		return \journal\Operation::model()->whereHash($hash)->count();

	}

	private function countThirdPartiesNamed(string $name): int {

		return \thirdParty\ThirdParty::model()->whereName($name)->count();

	}

	/** Le règlement d'une vente parmi les règlements sans trace du jour, vide s'il n'y est pas. */
	private function getPendingPaymentOfSale(int $saleId): \payment\Payment {

		$cPayment = ResumeLib::getPendingPayments($this->eStructure, \Clock::date(), \Clock::date());

		foreach($cPayment as $ePayment) {

			if($ePayment['sale']->notEmpty() and $ePayment['sale']['id'] === $saleId) {
				return $ePayment;
			}

		}

		return new \payment\Payment();

	}

	/**
	 * Contrôle du contrôle, et il vient en premier : un marché entier sort par son groupé, sous le
	 * sous-compte d'attente de son client collectif, jamais sous le `471` nu. Il faut un marché par
	 * chèque pour le voir, un marché bancaire étant éclaté d'emblée : celui-ci ne sort pas son groupé,
	 * et ses ventes de caisse sortent chacune sous ce même sous-compte. Sans ce contrôle, l'état d'après
	 * ne prouverait rien.
	 */
	public function testWholeMarketExportsUnderItsCustomer(): void {

		$eCustomerCollective = $this->reloadCustomer($this->getCustomerCollective());
		$labelCollective = $this->getWaitingLabelOf($eCustomerCollective);

		$eSaleMarketCheck = $this->createMarketOfTwo($this->getMethodCheck());

		[$firstCheck, $secondCheck] = $this->getMarketSales($eSaleMarketCheck);

		$fec = $this->export([$eSaleMarketCheck['id'], $firstCheck, $secondCheck]);

		$this->assertTrue($eCustomerCollective['document'] !== NULL, 'le client collectif porte un numéro');
		$this->assertEquals([$labelCollective], $this->getWaitingLabels($fec, $eSaleMarketCheck['id']), 'le groupé d\'un marché par chèque sort sous le sous-compte d\'attente du client collectif');
		$this->assertTrue($labelCollective !== \account\AccountLabelLib::pad((string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS), 'et ce sous-compte n\'est pas le 471 nu');
		$this->assertEquals([0, 0], [$this->countLines($fec, $firstCheck), $this->countLines($fec, $secondCheck)], 'et ses ventes de caisse ne sortent pas, le groupé les porte');

		$eSaleMarket = $this->createMarketOfTwo();
		[$first, $second] = $this->getMarketSales($eSaleMarket);

		$fec = $this->export([$eSaleMarket['id'], $first, $second]);

		$this->assertEquals([], $this->getWaitingLabels($fec, $eSaleMarket['id']), 'le groupé d\'un marché par virement ne sort pas, le marché est éclaté d\'emblée');
		$this->assertEquals([$labelCollective], $this->getWaitingLabels($fec, $first), 'sa première vente de caisse sort sous le sous-compte d\'attente du client collectif');
		$this->assertEquals([$labelCollective], $this->getWaitingLabels($fec, $second), 'sa seconde aussi');

	}

	/**
	 * Le marché bancaire, éclaté d'emblée : sa vente de caisse sort sous le sous-compte d'attente du
	 * client du marché, avant comme après le rapprochement de sa voisine, qui prend alors la banque pour
	 * contrepartie. Une vente ordinaire du même export garde le sien.
	 */
	public function testSplitMarketSalesExportUnderTheMarketCustomer(): void {

		$eSaleMarket = $this->createMarketOfTwo();
		$eCustomerCollective = $this->reloadCustomer($this->getCustomerCollective());
		$eCustomer = $this->reloadCustomer($this->getCustomer());

		[$reconciled, $other] = $this->getMarketSales($eSaleMarket);
		$eSaleOrdinary = $this->createOrdinarySale();

		$fecBefore = $this->export([$eSaleMarket['id'], $other]);

		$this->assertEquals([], $this->getWaitingLabels($fecBefore, $eSaleMarket['id']), 'avant tout rapprochement, le groupé ne sort pas');
		$this->assertEquals([$this->getWaitingLabelOf($eCustomerCollective)], $this->getWaitingLabels($fecBefore, $other), 'et la vente de caisse sort déjà sous le sous-compte d\'attente du client du marché');

		$this->reconciliate($this->getPaymentOfSale($reconciled)['id']);

		$fec = $this->export([$eSaleMarket['id'], $reconciled, $other, $eSaleOrdinary['id']]);

		$this->assertEquals([], $this->getWaitingLabels($fec, $eSaleMarket['id']), 'le groupé ne sort toujours pas');
		$this->assertEquals([], $this->getWaitingLabels($fec, $reconciled), 'la vente rapprochée a la banque pour contrepartie, pas le compte d\'attente');
		$this->assertEquals($this->getWaitingLabels($fecBefore, $other), $this->getWaitingLabels($fec, $other), 'la vente de caisse qui reste sort sous le même sous-compte d\'attente qu\'avant');
		$this->assertEquals([$this->getWaitingLabelOf($eCustomerCollective)], $this->getWaitingLabels($fec, $other), 'et c\'est celui du client du marché');
		$this->assertEquals([$this->getWaitingLabelOf($eCustomer)], $this->getWaitingLabels($fec, $eSaleOrdinary['id']), 'la vente ordinaire garde le sous-compte de son propre client');

	}

	/**
	 * L'import de la vente de caisse rapprochée écrit ses écritures au tiers du client du marché, retrouvé
	 * ou créé et posé sur ce client, sans tiers « Anonyme ». Une vente ordinaire rapprochée dans le même
	 * import écrit au tiers de son propre client. Un second import ne bouge rien.
	 */
	public function testImportWritesTheMarketCustomerAsThirdParty(): void {

		$eSaleMarket = $this->createMarketOfTwo();
		[$reconciled, ] = $this->getMarketSales($eSaleMarket);
		$eSaleOrdinary = $this->createOrdinarySale();

		$this->reconciliate($this->getPaymentOfSale($reconciled)['id']);
		$this->reconciliate($this->getPaymentOfSale($eSaleOrdinary['id'])['id']);

		$this->assertTrue($this->import() === FALSE, 'l\'import des ventes du mois n\'écarte aucun règlement');

		$ePaymentReconciled = $this->getPaymentOfSale($reconciled);
		$ePaymentOrdinary = $this->getPaymentOfSale($eSaleOrdinary['id']);

		if($this->assertTrue($ePaymentReconciled['accountingHash'] !== NULL, 'la vente de caisse rapprochée est importée') === FALSE) {
			return;
		}

		if($this->assertTrue($ePaymentOrdinary['accountingHash'] !== NULL, 'la vente ordinaire rapprochée aussi') === FALSE) {
			return;
		}

		$eCustomerCollective = $this->reloadCustomer($this->getCustomerCollective());
		$eCustomer = $this->reloadCustomer($this->getCustomer());

		$this->assertEquals([$eCustomerCollective['name']], $this->getThirdPartyNames($ePaymentReconciled['accountingHash']), 'les écritures de la vente de caisse portent le tiers du client du marché');
		$this->assertEquals([$eCustomer['name']], $this->getThirdPartyNames($ePaymentOrdinary['accountingHash']), 'celles de la vente ordinaire le tiers de son propre client');

		$this->assertEquals(0, $this->countThirdPartiesNamed(s("Anonyme")), 'aucun tiers « Anonyme » n\'est né dans la base de structure');
		$this->assertEquals(1, $this->countThirdPartiesNamed($eCustomerCollective['name']), 'un seul tiers au nom du client du marché');

		$this->assertTrue($eCustomerCollective['thirdParty']->notEmpty(), 'le tiers est posé sur le client du marché');
		$this->assertEquals($eCustomerCollective['name'], \thirdParty\ThirdPartyLib::getById($eCustomerCollective['thirdParty']['id'])['name'], 'et c\'est bien le sien');

		$operationsBefore = $this->countOperations($ePaymentReconciled['accountingHash']);

		$this->assertTrue($this->import() === FALSE, 'un second import n\'écarte rien non plus');

		$this->assertEquals($ePaymentReconciled['accountingHash'], $this->getPaymentOfSale($reconciled)['accountingHash'], 'second import : le groupe d\'écritures de la vente de caisse est le même');
		$this->assertEquals($operationsBefore, $this->countOperations($ePaymentReconciled['accountingHash']), 'second import : autant d\'écritures');
		$this->assertEquals(1, $this->countThirdPartiesNamed($eCustomerCollective['name']), 'second import : toujours un seul tiers au nom du client du marché');

	}

	/**
	 * L'écran des règlements sans trace nomme le client que l'import écrira : celui du marché pour la
	 * vente de caisse qui reste, le sien pour une vente ordinaire de la même liste. La vente ordinaire
	 * prouve que `profile` est chargé par la sélection de `ResumeLib::getPendingPayments()` : sans lui,
	 * `Sale::isMarketSale()` lèverait sur elle.
	 */
	public function testPendingPaymentsNameTheMarketCustomer(): void {

		$eSaleMarket = $this->createMarketOfTwo();
		[$reconciled, $other] = $this->getMarketSales($eSaleMarket);
		$eSaleOrdinary = $this->createOrdinarySale();

		$this->reconciliate($this->getPaymentOfSale($reconciled)['id']);

		$ePaymentOther = $this->getPendingPaymentOfSale($other);
		$ePaymentOrdinary = $this->getPendingPaymentOfSale($eSaleOrdinary['id']);

		if($this->assertTrue($ePaymentOther->notEmpty(), 'la vente de caisse qui reste est un règlement sans trace') === FALSE) {
			return;
		}

		if($this->assertTrue($ePaymentOrdinary->notEmpty(), 'la vente ordinaire aussi') === FALSE) {
			return;
		}

		$this->assertEquals($this->getCustomerCollective()['id'], $ePaymentOther['sale']->getAccountingCustomer()['id'], 'la vente de caisse est nommée au client du marché');
		$this->assertEquals($this->getCustomer()['id'], $ePaymentOrdinary['sale']->getAccountingCustomer()['id'], 'la vente ordinaire à son propre client');

	}

	/**
	 * Le client propre d'une vente de caisse passe devant celui du marché : elle sort sous son sous-compte
	 * d'attente, s'importe à son tiers et s'affiche à son nom, pendant que l'autre vente de caisse du même
	 * marché, sans client, reste au client du marché. C'est ce cas qui porte la règle : ramener le résolveur
	 * au client du marché le fait tomber, avec les deux cas du client écarté qui lisent le même résolveur.
	 */
	public function testMarketSaleWithItsOwnCustomerComesUnderIt(): void {

		$eSaleMarket = $this->createMarketOfTwo();
		[$owned, $other] = $this->getMarketSales($eSaleMarket);

		$eCustomer = $this->reloadCustomer($this->getCustomer());
		$eCustomerCollective = $this->reloadCustomer($this->getCustomerCollective());

		$this->assertTrue($eCustomer->is($eCustomerCollective) === FALSE, 'le client propre n\'est pas celui du marché');
		$this->assertTrue($eCustomer['document'] !== NULL, 'et il porte un numéro');

		$this->setOwnCustomer($owned, $eCustomer);

		$this->reconciliate($this->getPaymentOfSale($other)['id']);

		$fec = $this->export([$eSaleMarket['id'], $owned, $other]);

		$this->assertEquals([$this->getWaitingLabelOf($eCustomer)], $this->getWaitingLabels($fec, $owned), 'la vente de caisse à client propre sort sous le sous-compte d\'attente de ce client');
		$this->assertTrue($this->getWaitingLabelOf($eCustomer) !== $this->getWaitingLabelOf($eCustomerCollective), 'qui n\'est pas celui du marché');

		$ePaymentOwned = $this->getPendingPaymentOfSale($owned);

		if($this->assertTrue($ePaymentOwned->notEmpty(), 'elle est un règlement sans trace') === FALSE) {
			return;
		}

		$this->assertEquals($eCustomer['id'], $ePaymentOwned['sale']->getAccountingCustomer()['id'], 'que l\'écran nomme par son client propre');

		$this->reconciliate($this->getPaymentOfSale($owned)['id']);

		$this->assertTrue($this->import() === FALSE, 'l\'import des ventes du mois n\'écarte aucun règlement');

		$ePaymentOwned = $this->getPaymentOfSale($owned);
		$ePaymentOther = $this->getPaymentOfSale($other);

		if($this->assertTrue($ePaymentOwned['accountingHash'] !== NULL and $ePaymentOther['accountingHash'] !== NULL, 'les deux ventes de caisse sont importées') === FALSE) {
			return;
		}

		$this->assertEquals([$eCustomer['name']], $this->getThirdPartyNames($ePaymentOwned['accountingHash']), 'les écritures de la vente à client propre portent le tiers de ce client');
		$this->assertEquals([$eCustomerCollective['name']], $this->getThirdPartyNames($ePaymentOther['accountingHash']), 'celles de la vente sans client le tiers du client du marché');
		$this->assertEquals(0, $this->countThirdPartiesNamed(s("Anonyme")), 'aucun tiers « Anonyme » n\'est né');

	}

	/**
	 * Le client écarté se lit là où la ligne prend son nom : « Toujours ignorer ce client » sur une vente de
	 * caisse à client propre écarte ce client, et la vente sort de l'écran comme de l'export. Sa voisine sans
	 * client propre, sous le client du marché, reste.
	 */
	public function testMarketSaleWithItsOwnCustomerIgnoredLeavesScreenAndExport(): void {

		$eSaleMarket = $this->createMarketOfThree();
		[$owned, $plain, $third] = $this->getMarketSales($eSaleMarket);

		$eCustomer = $this->reloadCustomer($this->getCustomer());
		$eCustomerCollective = $this->reloadCustomer($this->getCustomerCollective());

		$this->setOwnCustomer($owned, $eCustomer);
		\selling\CustomerLib::ignoreAccounting($eCustomer);

		$this->reconciliate($this->getPaymentOfSale($third)['id']);

		$this->assertTrue($this->getPendingPaymentOfSale($owned)->empty(), 'la vente de caisse dont le client propre est écarté n\'est plus un règlement sans trace');
		$this->assertTrue($this->getPendingPaymentOfSale($plain)->notEmpty(), 'celle sans client propre, sous le client du marché, l\'est toujours');

		$fec = $this->export([$eSaleMarket['id'], $owned, $plain, $third]);

		$this->assertEquals(0, $this->countLines($fec, $owned), 'la vente de caisse dont le client propre est écarté ne s\'exporte pas');
		$this->assertEquals([$this->getWaitingLabelOf($eCustomerCollective)], $this->getWaitingLabels($fec, $plain), 'celle sans client propre sort sous le sous-compte d\'attente du client du marché');

	}

	/**
	 * L'inverse : le client du marché écarté n'emporte que les ventes de caisse qui n'ont pas de client à
	 * elles. Celle qui en porte un reste à l'écran et dans l'export, sous ce client.
	 */
	public function testMarketCustomerIgnoredSparesTheSaleWithItsOwnCustomer(): void {

		$eSaleMarket = $this->createMarketOfThree();
		[$owned, $plain, $third] = $this->getMarketSales($eSaleMarket);

		$eCustomer = $this->reloadCustomer($this->getCustomer());
		$eCustomerCollective = $this->reloadCustomer($this->getCustomerCollective());

		$this->setOwnCustomer($owned, $eCustomer);
		\selling\CustomerLib::ignoreAccounting($eCustomerCollective);

		$this->reconciliate($this->getPaymentOfSale($third)['id']);

		$ePaymentOwned = $this->getPendingPaymentOfSale($owned);

		if($this->assertTrue($ePaymentOwned->notEmpty(), 'la vente de caisse à client propre reste un règlement sans trace quand le client du marché est écarté') === FALSE) {
			return;
		}

		$this->assertEquals($eCustomer['id'], $ePaymentOwned['sale']->getAccountingCustomer()['id'], 'nommée par son client propre');
		$this->assertTrue($this->getPendingPaymentOfSale($plain)->empty(), 'celle sans client propre suit le client du marché et sort de l\'écran');

		$fec = $this->export([$eSaleMarket['id'], $owned, $plain, $third]);

		$this->assertEquals([$this->getWaitingLabelOf($eCustomer)], $this->getWaitingLabels($fec, $owned), 'la vente de caisse à client propre s\'exporte sous son sous-compte d\'attente');
		$this->assertEquals(0, $this->countLines($fec, $plain), 'celle sans client propre ne s\'exporte pas');

	}

}
?>
