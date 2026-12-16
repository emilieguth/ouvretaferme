<?php
namespace amap;

/**
 * Une borne de commande par date que le schéma refuse se refuse sous son champ, par chacune des
 * routes qui écrivent une ligne de contrat, et rien ne s'écrit.
 *
 * Le minimum se construit avant le maximum (`ContractProductLib::getPropertiesQuantity()`), et
 * l'étape `belowMinimum` du maximum le relit. Un minimum refusé n'est pas posé sur la ligne : relu
 * avant de demander s'il a été refusé, il levait une `ElementException` à la place du message, sur
 * les trois routes qui partent d'une ligne neuve. La roue relit une ligne existante, qui porte déjà
 * son minimum : elle sert ici de témoin.
 *
 * Décor : `SubscriptionFixtureTest` sans sa scène, l'AMAP et ses distributions, le rattachement de
 * `structureFirst`, qui tient toutes les dates, et un contrat en commande par date à son nom.
 *
 * Lancement : dev/test package=amap file=ContractProductBoundRefused
 */
class ContractProductBoundRefusedTest extends SubscriptionFixtureTest {

	/** Les minimums que le schéma refuse (`amap.yml`, `orderMin`), chacun sous un maximum valide. */
	const MINIMUMS_REFUSED = ['0', '-1', 'abc'];

	public function testTheEntryRefusesTheMinimum(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContract = $this->orderContract();

		foreach(self::MINIMUMS_REFUSED as $orderMin) {

			$this->assertEquals([\FailAction::class, 'ContractProduct::orderMin.check'], $this->outcome('amap/contract:doCreateNewProduct', [
				'id' => $eContract['id'],
				'name' => 'zzTest borne '.uniqid(),
				'profile' => \product\Product::FOOD,
				'privatePrice' => '6',
				'vat' => '2',
				'orderMin' => $orderMin,
				'orderMax' => '3'
			]), 'le nouveau produit ne refuse pas le minimum '.$orderMin.' sous son champ');

		}

		$this->assertEquals(0, ContractProductLib::getByContract($eContract)->count(), 'un minimum refusé a écrit une ligne');

		$this->assertEquals(\RedirectAction::class, $this->outcome('amap/contract:doCreateNewProduct', [
			'id' => $eContract['id'],
			'name' => 'zzTest borne '.uniqid(),
			'profile' => \product\Product::FOOD,
			'privatePrice' => '6',
			'vat' => '2',
			'orderMin' => '',
			'orderMax' => '3'
		])[0], 'témoin : un minimum vide sous un maximum ne crée pas la ligne');

	}

	public function testTheExistingProductRefusesTheMinimum(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContract = $this->orderContract();
		$eProduct = $this->product();

		foreach(self::MINIMUMS_REFUSED as $orderMin) {

			$this->assertEquals([\FailAction::class, 'ContractProduct::orderMin.check'], $this->outcome('amap/contract:doCreateProduct', [
				'id' => $eContract['id'],
				'product' => (string)$eProduct['id'],
				'catalog' => '',
				'orderMin' => $orderMin,
				'orderMax' => '3'
			]), 'le produit existant ne refuse pas le minimum '.$orderMin.' sous son champ');

		}

		$this->assertEquals(0, ContractProductLib::getByContract($eContract)->count(), 'un minimum refusé a écrit une ligne');

	}

	public function testTheProductsStepRefusesTheMinimum(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContract = $this->orderContract();
		$eProduct = $this->product();

		foreach(self::MINIMUMS_REFUSED as $orderMin) {

			// Ce que la marche des produits poste pour un rang coché.
			$this->assertEquals([\FailAction::class, 'ContractProduct::orderMin.check'], $this->outcome('amap/contract:doUpdateProducts', [
				'id' => $eContract['id'],
				'origin' => 'tunnel',
				'product' => [$eProduct['id'] => (string)$eProduct['id']],
				'catalog' => [$eProduct['id'] => ''],
				'orderMin' => [$eProduct['id'] => $orderMin],
				'orderMax' => [$eProduct['id'] => '3']
			]), 'la marche des produits ne refuse pas le minimum '.$orderMin.' sous son champ');

		}

		$this->assertEquals(0, ContractProductLib::getByContract($eContract)->count(), 'un minimum refusé a écrit une ligne');

	}

	/**
	 * Témoin : la roue relit la ligne en base, qui porte son minimum, et refusait déjà. La ligne garde
	 * ses bornes.
	 */
	public function testTheWheelRefusesTheMinimum(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContract = $this->orderContract();
		$eContractProduct = $this->line($eContract, $this->product(), new \catalog\Catalog(), NULL);

		foreach(self::MINIMUMS_REFUSED as $orderMin) {

			$this->assertEquals([\FailAction::class, 'ContractProduct::orderMin.check'], $this->outcome('amap/contract:doUpdateProduct', [
				'id' => $eContractProduct['id'],
				'orderMin' => $orderMin,
				'orderMax' => '3'
			]), 'la roue ne refuse pas le minimum '.$orderMin.' sous son champ');

		}

		$eContractProductRead = ContractProduct::model()->select(['orderMin', 'orderMax'])->whereId($eContractProduct['id'])->get();

		$this->assertEquals([NULL, NULL], [$eContractProductRead['orderMin'], $eContractProductRead['orderMax']], 'un minimum refusé a changé les bornes de la ligne');

	}

	/**
	 * Ce que rend la route. Une `ElementException` levée au milieu du `build()` est le défaut que ce
	 * fichier éprouve : rendue comme une valeur, elle se lit dans l'échec de l'assertion au lieu
	 * d'interrompre le fichier.
	 *
	 * @return array{0: string, 1: ?string}
	 */
	private function outcome(string $path, array $input): array {

		try {
			return $this->executePage($path, $input);
		} catch(\ElementException $e) {
			return [\ElementException::class, $e->getMessage()];
		}

	}

	/**
	 * L'AMAP du décor et ses distributions, le rattachement de `structureFirst` qui en tient toutes les
	 * dates, et un contrat en commande par date sur la saison, joué au nom du producteur.
	 */
	private function orderContract(): Contract {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);

		$this->shop($eStructureAmap);
		$this->point($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, 4);

		$eProducer = $this->link($this->structureFirst);

		$distributions = [];

		foreach($cDistribution as $eDistribution) {
			$distributions[] = $eDistribution;
		}

		$this->hold($eProducer, $cDistribution, ...$distributions);

		$this->connect($this->userProducer);

		$eContract = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		return $eContract;

	}

}
?>
