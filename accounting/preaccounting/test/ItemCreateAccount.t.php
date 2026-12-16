<?php
namespace preaccounting;

/**
 * Le compte choisi à l'ajout d'un article sans produit (`/selling/item:create`, bouton « Personnaliser pour
 * la comptabilité ») s'enregistre avec l'article. Le formulaire postait `accountNumber[0]` depuis le
 * 02/12/2025, mais `ItemLib::getPropertiesCreate()` ne construisait pas la propriété : l'article naissait
 * sans compte, et la clôture de l'exercice le relevait comme « Numéro de compte manquant ».
 *
 * Au livre des recettes, le formulaire ne propose pas le compte (`ItemUi::create()`) et la vente se range
 * au compte 70 : un compte posté n'est alors pas lu, comme en modification. La création par l'API ne
 * le lit pas non plus.
 *
 * Sur F8, comptabilité complète, exercice 2026 ouvert.
 *
 * Lancement : dev/test package=preaccounting file=ItemCreateAccount
 */
class ItemCreateAccountTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F8;

	public function setUp(): void {

		parent::setUp();

		$this->setClock('2026-06-15 10:00:00');

	}

	public function testAccountChosenAtCreationIsSaved(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setRegime($accountingMode, $hasVat);

			$expected = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => '7011',
				\financialYear\FinancialYear::CASH_RECEIPTS => NULL,
			};

			$this->assertEquals($expected, $this->getAccountNumberStored($this->createItem($hasVat, '7011')), $label.', compte choisi dans le formulaire d\'ajout');
			$this->assertEquals(NULL, $this->getAccountNumberStored($this->createItem($hasVat, '')), $label.', champ laissé vide');

		});

	}

	/** Le compte posté passe par les étapes de `Item::properties()`, et son refus porte le nom du champ indexé. */
	public function testThirdPartyAccountWithVatIsRefused(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE);

		$fw = new \FailWatch();

		\selling\ItemLib::buildFromInput($this->createSale(TRUE), $this->getInput(TRUE, '411'), TRUE);

		$wrappers = [];

		foreach($fw->get() as [, $name, , $wrapper]) {
			if($name === 'Item::accountNumber.checkVatThirdParty') {
				$wrappers[] = $wrapper;
			}
		}

		$this->assertEquals(['accountNumber[0]'], $wrappers, 'compte de tiers avec un taux de TVA non nul, refusé sur le champ de la ligne : '.json_encode($fw->get()));

	}

	/** La création par l'API garde son contrat publié, qui ne porte pas le compte. */
	public function testApiCreationIgnoresAccount(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, FALSE);

		$eSale = $this->createSale(FALSE);

		$fw = new \FailWatch();
		$cItem = \selling\ItemLib::buildFromInput($eSale, ['productsList' => [$this->getLine(FALSE, '7011')]], TRUE, 'api');
		$this->assertTrue($fw->ok(), 'article refusé : '.json_encode($fw->get()));

		\selling\ItemLib::createCollection($eSale, $cItem);

		$this->assertEquals(NULL, $this->getAccountNumberStored($cItem->first()), 'compte posté par l\'API');

	}

	/**
	 * Une vente créée avec ses articles et une date refusée : les articles, qui se construisent à la date de
	 * la vente, ne se jugent pas, et seul le refus de la date remonte.
	 */
	public function testSaleWithInvalidDateSkipsItems(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, FALSE);

		$eSale = new \selling\Sale([
			'structure' => $this->getStructureFull(),
			'profile' => \selling\Sale::SALE,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		$fw = new \FailWatch();

		$eSale->build(\selling\SaleLib::getPropertiesCreate()($eSale), [
			'customer' => $this->createCustomer()['id'],
			'deliveredAt' => '',
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'source' => 'sale-direct',
		] + $this->getInput(FALSE, '7011'), new \PropertyList('create'));

		$this->assertTrue($fw->has('Sale::deliveredAt.check'), 'la date refusée : '.json_encode($fw->get()));
		$this->assertFalse($fw->has('Item::createCollectionError'), 'les articles ne sont pas jugés');

	}

	/** L'article tel que le formulaire d'ajout le poste, sans produit, avec ou sans compte. */
	private function createItem(bool $hasVat, string $accountNumber): \selling\Item {

		$eSale = $this->createSale($hasVat);

		$fw = new \FailWatch();
		$cItem = \selling\ItemLib::buildFromInput($eSale, $this->getInput($hasVat, $accountNumber), TRUE);
		$this->assertTrue($fw->ok(), 'article refusé : '.json_encode($fw->get()));

		\selling\ItemLib::createCollection($eSale, $cItem);

		return $cItem->first();

	}

	private function getInput(bool $hasVat, string $accountNumber): array {

		$input = [];

		foreach($this->getLine($hasVat, $accountNumber) as $property => $value) {
			$input[$property][0] = $value;
		}

		return $input;

	}

	private function getLine(bool $hasVat, string $accountNumber): array {

		$line = [
			'product' => '',
			'locked' => \selling\Item::PRICE,
			'nature' => \selling\Item::GOOD,
			'name' => 'Article du décor de compte',
			'organic' => \product\Product::NO,
			'packaging' => '',
			'unit' => '',
			'unitPrice' => 10,
			'unitPriceDiscount' => '',
			'number' => 2,
			'price' => 20,
			'accountNumber' => $accountNumber,
		];

		if($hasVat) {
			$line['vatRate'] = 5.5;
		}

		return $line;

	}

	private function getStructureFull(): \structure\Structure {

		return \structure\StructureLib::getById($this->eStructure['id']);

	}

	private function createCustomer(): \selling\Customer {

		// Sans build() : le décor veut un client quelconque, que la fiche du formulaire accepterait telle quelle
		$eCustomer = new \selling\Customer([
			'structure' => $this->getStructureFull(),
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'name' => 'Client du décor de compte',
			'firstName' => 'Décor',
			'lastName' => 'Compte',
			'email' => 'item-create-account-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	private function createSale(bool $hasVat): \selling\Sale {

		// Sans build() : la vente du décor est celle que le formulaire de vente crée pour ce client à cette date
		$eSale = new \selling\Sale([
			'structure' => $this->getStructureFull(),
			'profile' => \selling\Sale::SALE,
			'customer' => $this->createCustomer(),
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => $hasVat,
			'vatApplication' => \selling\Sale::NORMAL,
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'deliveredAt' => \Clock::date(),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		\selling\SaleLib::create($eSale);

		return \selling\SaleLib::getById($eSale['id']);

	}

	private function getAccountNumberStored(\selling\Item $eItem): ?string {

		return \selling\Item::model()
			->select(['accountNumber'])
			->whereId($eItem['id'])
			->get()['accountNumber'];

	}

	/** Le régime de l'exercice du jour et l'assujettissement de la structure, posés pour la transaction du cas. */
	private function setRegime(string $accountingMode, bool $hasVat): void {

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				},
			]);

		// Sans build() : changer l'assujettissement demande à l'écran de configuration de confirmer son historique
		// (étape `historyConfirmed`), ce qu'un cas qui parcourt les régimes n'éprouve pas
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

}
?>
