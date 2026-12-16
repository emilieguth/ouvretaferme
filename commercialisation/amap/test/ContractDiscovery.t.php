<?php
namespace amap;

/**
 * K1 : chaque contrat ouvert de « Mes contrats » liste ses produits et leur prix avant le formulaire.
 *
 * Ce qui s'y prouve :
 * 1. la page pose les lignes du contrat et le prix d'une distribution à partir duquel il se prend,
 *    et le sachet du contrat ouvert mène à son formulaire ;
 * 2. sans la cotisation que le collectif exige, la liste et ses produits restent, sans « Souscrire » ;
 * 3. un contrat « commande par date » est dans la liste, et son sachet rend ses produits proposés, le
 *    prix porté par l'unité du produit ;
 * 4. sur l'accueil de l'AMAP, le client sans cotisation reçoit les contrats ouverts, sans
 *    « Souscrire », l'adhérent à jour qui ne tient aucun contrat les reçoit aussi (G11-14), et le
 *    contrat qu'un adhérent tient n'en fait pas partie.
 * 5. chez le producteur, le prix d'une ligne se lit avec l'unité du produit, dans l'onglet Produits
 *    comme dans la marche des formules.
 * 6. un contrat que l'adhérent a déjà souscrit, en brouillon ou signé, n'est plus proposé sous
 *    « Souscrire » : sa carte est celle de sa souscription.
 *
 * Lancement : dev/test package=amap file=ContractDiscovery
 */
class ContractDiscoveryTest extends SubscriptionFixtureTest {

	public function testAnOpenContractListsItsProductsAndTheirPrice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		$this->formula($eContract, 3.0);

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		[$data, $contracts] = $this->contracts($eStructureAmap);

		$this->assertTrue($data->cContractOpen->offsetExists($eContract['id']), 'le contrat ouvert n\'est pas dans la liste de l\'adhérent');
		$this->assertEquals(2, $data->cContractOpen[$eContract['id']]['cContractProduct']->count(), 'la page ne pose pas les deux lignes du contrat');
		$this->assertEquals([3.0, TRUE], [$data->cContractOpen[$eContract['id']]['priceFrom'], $data->cContractOpen[$eContract['id']]['priceSeveral']], 'le sachet ne part pas de la formule la moins chère, ou ne dit pas qu\'il y en a d\'autres');
		$this->assertTrue(str_contains($contracts, SubscriptionUi::urlSubscribe($eStructureAmap, $eContract)), 'le sachet du contrat ouvert ne mène pas à son formulaire');

	}

	public function testASubscribedContractIsNoLongerOffered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(8, 12.5);

		$eCustomer = $this->customer($eStructureAmap, 'Lison');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eCustomer['user'] = $this->getUser($this->userEmployee);
		\selling\CustomerLib::update($eCustomer, ['user']);

		$this->connect($this->userEmployee);

		[$data, $contracts] = $this->contracts($eStructureAmap);

		$this->assertEquals(1, $data->cSubscriptionRunning->count(), 'le décor n\'est pas celui d\'un adhérent qui a souscrit le contrat');
		$this->assertFalse($data->cContractOpen->offsetExists($eContract['id']), 'le contrat souscrit est encore dans les contrats ouverts');
		$this->assertFalse(str_contains($contracts, SubscriptionUi::urlSubscribe($eStructureAmap, $eContract)), 'le contrat souscrit propose encore « Souscrire »');

	}

	public function testWithoutMembershipTheProductsStayAndThePhraseReplacesSubscribe(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		$this->requireMembership($eStructureAmap);

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		[$data, $contracts] = $this->contracts($eStructureAmap);

		$this->assertTrue($data->membershipMissing, 'le décor n\'est pas celui d\'un client sans cotisation');
		$this->assertEquals(1, $data->cContractOpen[$eContract['id']]['cContractProduct']->count(), 'sans cotisation, la page ne pose plus les produits du contrat');
		$this->assertFalse(str_contains($contracts, SubscriptionUi::urlSubscribe($eStructureAmap, $eContract)), 'sans cotisation, la carte propose encore « Souscrire »');

	}

	public function testAnOrderByDateContractIsListedAndItsCardShowsItsProducts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct] = $this->scene(8, 5.5);

		$this->connect(self::USER);

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		$eStructureFirst = $this->getStructure($this->structureFirst);
		$eUnit = $this->inStructure($eStructureFirst, fn() => \product\UnitLib::getOneByStructure($eStructureFirst, 'kg'));

		if($this->assertDecorPresent($eUnit->notEmpty(), 'l\'unité kg de la structure productrice') === FALSE) {
			return;
		}

		$eProduct['unit'] = $eUnit;

		// Sans `build()`, qui jugerait un formulaire de produit : le décor veut seulement un produit
		// vendu au kilo, ce que `product()` de la fixture ne pose pas.
		$this->inStructure($eProduct['structure'], fn() => \product\Product::model()->select(['unit'])->update($eProduct));

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		[$data] = $this->contracts($eStructureAmap);

		$this->assertTrue($data->cContractOpen->offsetExists($eContract['id']), 'un contrat « commande par date » ouvert ne se souscrit pas');

		$cContract = new \Collection([$eContract['id'] => $eContract]);

		SubscriptionLib::fillPlacesLeft($cContract);
		SubscriptionLib::fillPlaceFreeFrom($cContract);
		ContractProductLib::fillContracts($cContract);
		SubscriptionLib::fillEngagement($cContract);
		SubscriptionLib::fillSeeds($cContract);

		$eContractProduct = $cContract[$eContract['id']]['cContractProduct']->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->is($eProduct))->first();

		$this->assertEquals(5.5, $eContractProduct['price'] ?? NULL, 'la carte d\'un contrat « commande par date » ne reçoit pas le prix de ses produits');
		$this->assertTrue($eContractProduct['product']['unit']->is($eUnit), 'la carte d\'un contrat « commande par date » ne reçoit pas l\'unité de ses produits');

	}

	public function testAnOrderByDateProductWithoutUnitShowsItsBarePrice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		// Le produit de la fixture n'a pas d'unité.
		[$eStructureAmap, $eContract, $eProduct] = $this->scene(8, 3.8);

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		$cContract = new \Collection([$eContract['id'] => $eContract]);

		SubscriptionLib::fillPlacesLeft($cContract);
		SubscriptionLib::fillPlaceFreeFrom($cContract);
		ContractProductLib::fillContracts($cContract);
		SubscriptionLib::fillEngagement($cContract);
		SubscriptionLib::fillSeeds($cContract);

		$eContractProduct = $cContract[$eContract['id']]['cContractProduct']->find(fn(ContractProduct $eContractProduct) => $eContractProduct['product']->is($eProduct))->first();

		$this->assertEquals(3.8, $eContractProduct['price'] ?? NULL, 'un produit sans unité ne reçoit pas son prix');
		$this->assertTrue($eContractProduct['product']['unit']->empty(), 'un produit sans unité en reçoit une');

	}

	public function testTheProducerReadsThePriceByUnit(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct] = $this->scene(8, 2.8);

		$eStructureFirst = $this->getStructure($this->structureFirst);
		$eUnit = $this->inStructure($eStructureFirst, fn() => \product\UnitLib::getOneByStructure($eStructureFirst, 'kg'));

		if($this->assertDecorPresent($eUnit->notEmpty(), 'l\'unité kg de la structure productrice') === FALSE) {
			return;
		}

		$eProduct['unit'] = $eUnit;

		// Sans `build()`, pour la raison écrite sur le test précédent.
		$this->inStructure($eProduct['structure'], fn() => \product\Product::model()->select(['unit'])->update($eProduct));

		$eProducer = $this->producer($eContract);
		$eContract = ContractLib::getByProducerAndId($eProducer, $eContract['id']);
		ContractLib::prepareSettings($eContract);

		$cContractProduct = ContractProductLib::getByContract($eContract);
		ContractProductLib::applyPrices($cContractProduct);
		ContractProductLib::fillIngredients($cContractProduct->getColumnCollection('product'), \Clock::date(), onlyPublic: FALSE);

		$eContract['cContractProduct'] = $cContractProduct;
		ContractProductLib::fillEngaged($eContract);
		$eContract['productsRemovable'] = FALSE;
		ContractProductLib::fillAmounts($eContract);

		$ccOffer = ContractProductLib::getOffersByContract($eContract);
		ContractProductLib::fillCandidates($eContract, $ccOffer);

		$price = \util\TextUi::money(2.8).\product\UnitUi::getBy($eUnit);

		$this->assertTrue(str_contains(new ContractProductUi()->getLines($eContract), $price), 'l\'onglet Produits donne le prix sans son unité');
		$this->assertTrue(str_contains(new ContractProductUi()->getTunnelLines($eProducer['producer'], $eContract, $ccOffer, ContractProductLib::getNewProduct($eContract)), $price), 'la marche des formules donne le prix sans son unité');

	}

	public function testOnTheHomeANonMemberSeesTheOpenContractsWithoutSubscribe(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		$this->requireMembership($eStructureAmap);

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		$this->forgetSeed();

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		$this->assertTrue($data->cContractOpen->offsetExists($eContract['id']), 'l\'accueil d\'un client sans cotisation ne pose pas les contrats ouverts');
		$this->assertFalse(str_contains($this->home($eStructureAmap), SubscriptionUi::urlSubscribe($eStructureAmap, $eContract)), 'l\'accueil propose « Souscrire » sans cotisation');

	}

	public function testOnTheHomeAMemberWithoutContractSeesTheOpenContracts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene(8, 12.5);

		$this->connect(self::USER);

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		$this->forgetSeed();

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		$this->assertFalse($data->membershipMissing, 'témoin : Lison n\'est pas à jour');
		$this->assertTrue($data->cContractOpen->offsetExists($eContract['id']), 'l\'accueil d\'un adhérent à jour sans contrat ne pose pas les contrats ouverts');

	}

	public function testOnTheHomeTheContractHeldIsNotOffered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(8, 12.5);

		$eCustomer = $this->customer($eStructureAmap, 'Lison');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		// Relié après l'engagement, comme dans `testASubscribedContractIsNoLongerOffered()` : le bureau
		// n'engage pas une fiche déjà reliée à un compte. Sans `build()` : il n'aurait vérifié que le
		// type du compte, aucune liste de propriétés du client ne construisant `user`, qu'aucun
		// formulaire ne poste. Le produit le pose à l'acceptation d'une invitation, que ce test ne joue pas.
		$eCustomer['user'] = $this->getUser($this->userEmployee);
		\selling\CustomerLib::update($eCustomer, ['user']);

		$this->connect($this->userEmployee);

		$this->forgetSeed();

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		$this->assertEquals(1, $data->cSubscriptionRunning->count(), 'témoin : Lison ne tient pas le contrat');
		$this->assertFalse($data->cContractOpen->offsetExists($eContract['id']), 'l\'accueil propose le contrat que l\'adhérent tient');

	}

	/**
	 * Sans `build()`, qui ne vérifierait que l'appartenance des fonctionnalités à leur liste et le
	 * signe du montant : le décor veut un état des réglages, pas le formulaire du bureau.
	 */
	private function requireMembership(\structure\Structure $eStructureAmap): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['membership'];

		ConfigurationLib::update($eConfiguration, ['features']);

		$this->setMembershipPrice($eStructureAmap, 25.0);

	}

	/** L'accueil de l'AMAP, préparé par sa route et rendu comme sa vue le rend. */
	private function home(\structure\Structure $eStructureAmap): string {

		$this->forgetSeed();

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		return new SubscriptionUi()->getSpace($data->eStructure, $data->cSubscriptionSubscribed, $data->subscribedFrom, $data->cSubscriptionContinued, $data->cSubscriptionRunning, $data->cSubscriptionOver, $data->cContractWaiting, $data->contractsRunning, $data->cContractOpen, $data->membershipMissing, $data->eConfiguration);

	}

	/** Ce que la route prépare, et la liste rendue comme sa vue la rend. */
	private function contracts(\structure\Structure $eStructureAmap): array {

		// `ConfigurationLib::getByStructure()` mémoïse la ligne par structure pour tout le processus.
		$this->forgetSeed();

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		$contracts = new SubscriptionUi()->getSpace($data->eStructure, $data->cSubscriptionSubscribed, $data->subscribedFrom, $data->cSubscriptionContinued, $data->cSubscriptionRunning, $data->cSubscriptionOver, $data->cContractWaiting, $data->contractsRunning, $data->cContractOpen, $data->membershipMissing, $data->eConfiguration);

		return [$data, $contracts];

	}

}
?>
