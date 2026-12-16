<?php
namespace amap;

/**
 * La description facultative d'un contrat, 80 caractères au plus, que la carte du contrat à
 * rejoindre montre à l'adhérent à la place de la liste des produits.
 *
 * Ce qui s'y prouve :
 * 1. `build()` la borne au schéma : 80 caractères passent, 81 sont refusés sous le champ, et une
 *    description vide ou faite d'espaces s'enregistre vide ;
 * 2. la marche « Ce que vous proposez » l'écrit avec ses lignes, jamais sans elles quand l'une est
 *    refusée, et l'onglet Produits, qui ne la poste pas, la laisse telle quelle ;
 * 3. l'accueil de l'adhérent la reçoit avec le contrat, et la carte ne nomme alors plus les
 *    produits, qu'elle nomme sans description ;
 * 4. une description hostile sort échappée de la carte comme du champ qui la reprend ;
 * 5. la copie d'un contrat garde la description de l'original.
 *
 * L'onglet Paramètres, qui la poste avec le reste des réglages, se prouve dans
 * `ContractSettingsFormTest`.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de huit distributions hebdomadaires, et Lison,
 * adhérente qui a son compte.
 *
 * Lancement : dev/test package=amap file=ContractDescription
 */
class ContractDescriptionTest extends SubscriptionFixtureTest {

	private const string HOSTILE = '<script>alert(1)</script>"><img src=x onerror=alert(2)>';

	public function testBuildBoundsTheDescription(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContract = $this->draft();

		[, $max] = Contract::model()->getPropertyRange('description');

		$this->assertEquals(80, $max, 'la carte tient deux lignes à 360 px jusqu\'à 80 caractères, et le schéma en accepte un autre nombre');

		$build = function(string $description) use($eContract): \FailWatch {

			$fw = new \FailWatch();

			$eContract->build(ContractLib::getPropertiesPresentation(), ['description' => $description], new \PropertyList('update'));

			return $fw;

		};

		$this->assertTrue($build(str_repeat('é', $max))->ok(), 'une description de 80 caractères est refusée');
		$this->assertEquals(str_repeat('é', $max), $eContract['description'], 'la description de 80 caractères n\'est pas gardée entière');

		$this->assertTrue($build(str_repeat('é', $max + 1))->has('Contract::description.check'), 'une description de 81 caractères ne remonte pas son refus sous son champ');
		$this->assertTrue(AlertUi::getError('Contract::description.check') !== NULL, 'le refus de la description n\'a pas de message');

		$this->assertTrue($build('')->ok(), 'une description vide est refusée');
		$this->assertEquals(NULL, $eContract['description'], 'une description vide ne s\'enregistre pas vide');

		$this->assertTrue($build("  \t ")->ok(), 'une description faite d\'espaces est refusée');
		$this->assertEquals(NULL, $eContract['description'], 'une description faite d\'espaces ne s\'enregistre pas vide');

		$this->assertTrue($build('  Confitures bio  ')->ok(), 'une description entourée d\'espaces est refusée');
		$this->assertEquals('Confitures bio', $eContract['description'], 'la description garde les espaces qui l\'entourent');

	}

	public function testTheProductsStepWritesItAndTheProductsTabKeepsIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContract = $this->draft();

		$this->executePage('amap/contract:doUpdateProducts', ['id' => $eContract['id'], 'origin' => 'tunnel', 'description' => 'Confitures bio, 50 parfums au choix']);

		$this->assertEquals('Confitures bio, 50 parfums au choix', $this->read($eContract), 'la marche « Ce que vous proposez » n\'écrit pas la description');

		$this->assertEquals(
			[\FailAction::class, 'Contract::description.check'],
			$this->executePage('amap/contract:doUpdateProducts', ['id' => $eContract['id'], 'origin' => 'tunnel', 'description' => str_repeat('a', 81)]),
			'la marche accepte une description de 81 caractères'
		);

		$this->assertEquals('Confitures bio, 50 parfums au choix', $this->read($eContract), 'le refus a changé la description');

		// L'onglet Produits enregistre ses lignes par la même route, sans le champ.
		$this->executePage('amap/contract:doUpdateProducts', ['id' => $eContract['id']]);

		$this->assertEquals('Confitures bio, 50 parfums au choix', $this->read($eContract), 'l\'onglet Produits, qui ne poste pas la description, l\'efface');

		$this->executePage('amap/contract:doUpdateProducts', ['id' => $eContract['id'], 'origin' => 'tunnel', 'description' => '']);

		$this->assertEquals(NULL, $this->read($eContract), 'la marche ne vide pas une description effacée');

	}

	/**
	 * Une ligne refusée arrête la marche avant la description, qui ne s'enregistre pas seule, et
	 * c'est le refus de la ligne que la marche rend, même sous une description trop longue.
	 */
	public function testARefusedLineLeavesTheDescriptionUnwritten(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContract = $this->draft();

		// Un produit que la base ne connait pas : `synchronize()` le refuse sous sa ligne.
		$line = ['product' => [0 => PHP_INT_MAX]];

		[$class, $fail] = $this->executePage('amap/contract:doUpdateProducts', ['id' => $eContract['id'], 'origin' => 'tunnel', 'description' => 'Confitures bio, 50 parfums au choix'] + $line);

		$this->assertEquals(\FailAction::class, $class, 'la marche accepte une ligne au produit inconnu');
		$this->assertTrue(str_starts_with((string)$fail, 'ContractProduct::'), 'la marche ne rend pas le refus de la ligne, mais '.var_export($fail, TRUE));
		$this->assertEquals(NULL, $this->read($eContract), 'une ligne refusée laisse la description écrite');

		[, $fail] = $this->executePage('amap/contract:doUpdateProducts', ['id' => $eContract['id'], 'origin' => 'tunnel', 'description' => str_repeat('a', 81)] + $line);

		$this->assertTrue(str_starts_with((string)$fail, 'ContractProduct::'), 'une description trop longue masque le refus de la ligne, la marche rend '.var_export($fail, TRUE));

	}

	public function testTheHomeCarriesItAndTheCardDropsTheProducts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct] = $this->contractsScene();

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		if($this->assertDecorPresent($data->cContractOpen->offsetExists($eContract['id']), 'le contrat du décor parmi les contrats à rejoindre') === FALSE) {
			return;
		}

		$eContractOpen = $data->cContractOpen[$eContract['id']];

		$this->assertEquals(NULL, $eContractOpen['description'], 'un contrat sans description en porte une à l\'accueil');
		$this->assertTrue(str_contains($this->card($data), encode($eProduct['name'])), 'sans description, la carte ne nomme pas le produit du contrat');

		$this->describe($eContract, 'Paniers de légumes, trois tailles');

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));
		$eContractOpen = $data->cContractOpen[$eContract['id']];

		$this->assertEquals('Paniers de légumes, trois tailles', $eContractOpen['description'], 'l\'accueil ne reçoit pas la description du contrat');
		$this->assertEquals(1, $eContractOpen['cContractProduct']->count(), 'témoin : le contrat décrit a perdu sa ligne');

		$card = $this->card($data);

		$this->assertTrue(str_contains($card, 'Paniers de légumes, trois tailles'), 'la carte ne montre pas la description');
		$this->assertFalse(str_contains($card, encode($eProduct['name'])), 'avec une description, la carte nomme encore le produit du contrat');

	}

	public function testAHostileDescriptionIsEscaped(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->contractsScene();

		$this->describe($eContract, self::HOSTILE);

		$this->assertEquals(self::HOSTILE, $this->read($eContract), 'témoin : la description hostile n\'est pas enregistrée telle quelle');

		$data = $this->viewData(ltrim(SubscriptionUi::urlContracts($eStructureAmap), '/'));

		if($this->assertDecorPresent($data->cContractOpen->offsetExists($eContract['id']), 'le contrat du décor parmi les contrats à rejoindre') === FALSE) {
			return;
		}

		$card = $this->card($data);

		$this->assertTrue(str_contains($card, encode(self::HOSTILE)), 'la carte ne montre pas la description échappée');
		$this->assertFalse(str_contains($card, '<script>alert(1)') or str_contains($card, '<img src=x'), 'la carte sort la description sans l\'échapper');

		$field = new \util\FormUi()->dynamicField($data->cContractOpen[$eContract['id']], 'description');

		$this->assertTrue(str_contains($field, encode(self::HOSTILE)), 'le champ ne reprend pas la description échappée');
		$this->assertFalse(str_contains($field, '"><img') or str_contains($field, '<script>alert(1)'), 'le champ sort la description sans l\'échapper, dans son attribut');

	}

	public function testTheCopyKeepsTheDescription(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, , , $cDistribution] = $this->scene();

		$this->describe($eContract, 'Pain au levain, farines de la ferme');

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doDuplicate', [
			'id' => $eContract['id'],
			'startAt' => $this->getDeliveryDate($this->nth($cDistribution, 0)),
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1)),
			'name' => 'zzTest copie décrite'
		]), 'la duplication est refusée');

		$eContractCopy = Contract::model()
			->select(['description'])
			->whereDuplicatedFrom($eContract)
			->get();

		$this->assertTrue($eContractCopy->notEmpty(), 'la copie n\'est pas écrite');
		$this->assertEquals('Pain au levain, farines de la ferme', $eContractCopy['description'], 'la copie ne garde pas la description de l\'original');

	}

	/** Un contrat brouillon du producteur, sur la saison du décor, et le producteur connecté. */
	private function draft(): Contract {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);

		$cDistribution = $this->season($eStructureAmap, 8);

		$eProducer = $this->link($this->structureFirst);

		$distributions = [];

		foreach($cDistribution as $eDistribution) {
			$distributions[] = $eDistribution;
		}

		$this->hold($eProducer, $cDistribution, ...$distributions);

		$eContract = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->connect($this->userProducer);

		return $eContract;

	}

	/** La scène de la souscription, et Lison, adhérente qui a son compte, connectée. */
	private function contractsScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->connect($this->userEmployee);

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution];

	}

	/** La description posée comme le produit la pose, par `build()` puis le Lib. */
	private function describe(Contract $eContract, string $description): void {

		$fw = new \FailWatch();

		$eContract->build(ContractLib::getPropertiesPresentation(), ['description' => $description], new \PropertyList('update'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('description refusée : '.json_encode($fw->get())));

		ContractLib::update($eContract, ContractLib::getPropertiesPresentation());

	}

	private function read(Contract $eContract): ?string {

		return Contract::model()
			->select(['description'])
			->whereId($eContract['id'])
			->get()['description'];

	}

	/** Les cartes « À rejoindre », rendues sur ce que l'onglet Contrats prépare. */
	private function card(\stdClass $data): string {
		return new SubscriptionUi()->getContractsOpen($data->eStructure, $data->cContractOpen, $data->membershipMissing, $data->eConfiguration, $data->cSubscriptionSubscribed);
	}

}
?>
