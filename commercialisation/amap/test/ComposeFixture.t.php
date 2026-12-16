<?php
namespace amap;

/**
 * Le décor de la composition d'un contrat par l'AMAP, partagé par `ContractCompose.t.php` et
 * `ProducerManage.t.php` : un contrat ouvert de `structureFirst` avec une ligne, un produit que la
 * grille propose et qui n'y est pas encore, l'autorisation de gérer accordée ou non, et `userEmployee`
 * désigné référent du producteur, dans la transaction de chaque méthode.
 */
abstract class ComposeFixtureTest extends CompositeFixtureTest {

	/**
	 * Le contrat ouvert du décor, sa ligne, et un produit de la ferme qui n'y est pas encore et que
	 * la grille de la ligne propose. Le producteur laisse l'AMAP gérer ses contrats, ou non, et le
	 * référent est désigné, ou non.
	 *
	 * @return array{0: Contract, 1: ContractProduct, 2: \product\Product}
	 */
	protected function composeScene(bool $allowed, bool $designate = TRUE): array {

		$this->connect(self::USER);

		[, $eContract] = $this->scene(4);

		$this->connect(self::USER);

		$eContractProduct = ContractProductLib::getByContract($eContract)->first();

		$eProductFree = $this->product(4.0);
		$this->offer($eContractProduct['catalog'], $eProductFree);

		$eProducer = $this->producer($eContract);

		if($allowed) {
			$this->allow($eProducer);
		}

		if($designate) {
			$this->designate($eProducer);
		}

		return [$eContract, $eContractProduct, $eProductFree];

	}

	/**
	 * L'autorisation accordée par le Lib, sans `build()` : l'étape `answer` juge la réponse de la structure
	 * sur l'état d'avant, que `ProducerManage.t.php` éprouve, et le décor veut l'état d'après quel que soit
	 * celui qu'il trouve.
	 */
	protected function allow(Producer $eProducer): void {

		$eProducer['manage'] = Producer::GRANTED;
		ProducerLib::update($eProducer, ['manage']);

	}

	/** `userEmployee` désigné pour ce producteur, après sa fiche d'adhérent. */
	protected function designate(Producer $eProducer): void {

		$eUser = $this->getUser($this->userEmployee);
		$eStructureAmap = $this->getStructure($this->amap);

		if(\selling\Customer::model()->whereStructure($eStructureAmap)->whereUser($eUser)->exists() === FALSE) {
			$this->customer($eStructureAmap, 'Référent', $eUser);
		}

		// Sans `build()` : l'étape `designable` relit les adhérents qui ont un compte, que le décor vient
		// de poser lui-même, et le test éprouve ce que le référent peut faire, pas le panneau qui le désigne.
		ReferentLib::create(new Referent([
			'producer' => $eProducer,
			'user' => $eUser
		]));

	}

	/**
	 * Les sept routes que l'autorisation ouvre, avec ce qu'elles reçoivent et le droit qui les refuse. La
	 * roue délègue à `Contract::canCompose()` par `ContractProduct::canWrite()`, donc son refus se
	 * nomme d'après la paire du cadriciel.
	 */
	protected function getComposeRoutes(Contract $eContract, ContractProduct $eContractProduct, \product\Product $eProductFree): array {

		return [
			'createProduct' => [['id' => $eContract['id']], 'GET', 'canCompose'],
			'createProductPrice' => [['id' => $eContract['id'], 'product' => $eProductFree['id']], 'GET', 'canCompose'],
			'queryProduct' => [['id' => $eContract['id'], 'query' => ''], 'POST', 'canCompose'],
			'doCreateProduct' => [['id' => $eContract['id'], 'product' => $eProductFree['id'], 'catalog' => $eContractProduct['catalog']['id'], 'number' => '1'], 'POST', 'canCompose'],
			'updateProduct' => [['id' => $eContractProduct['id']], 'GET', 'canUpdate'],
			'doUpdateProduct' => [['id' => $eContractProduct['id'], 'number' => '3'], 'POST', 'canUpdate'],
			'doDeleteProduct' => [['id' => $eContractProduct['id']], 'POST', 'canDelete'],
		];

	}

	/** Connecté, et les mémoïsations du compte précédent oubliées (`getMemorizedProducerIdsByAmap()`). */
	protected function connectAs(int $user): void {

		$this->connect($user);
		$this->forgetSeed();

	}

}
?>
