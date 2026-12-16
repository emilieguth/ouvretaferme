<?php
namespace payment;

/**
 * Une carte bancaire créée par la structure (chantier caisse, lot cb-multiples, décidé le 2026-12-08) : son prestataire
 * en fait le nom, ou le nom donné à un autre prestataire, un prestataire ne s'ajoute qu'une fois, un autre prestataire
 * une fois par nom et jamais sans nom (décidé le 2026-12-09), une carte le reste et seul son prestataire change.
 *
 * La structure F1 du décor porte les modes. Toutes les écritures vivent dans une transaction annulée par tearDown().
 *
 * Lancement : dev/test package=payment file=MethodCardProvider
 */
class MethodCardProviderTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return Method::model();
	}

	public function tearDown(): void {

		parent::tearDown();

		MethodLib::deleteCache($this->getStructure());

	}

	private function getStructure(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::F1);
	}

	/** Le geste de « Ajouter un prestataire de carte bancaire » (`method.p.php`, `doCreateProvider`). */
	private function createProvider(string $cardProvider, string $cardProviderOther = '', string $status = Method::ACTIVE): array {

		$fw = new \FailWatch();

		$eMethod = new Method([
			'id' => NULL,
			'structure' => $this->getStructure(),
			'customerType' => Method::ALL,
			'fqn' => NULL,
			'cardProvider' => NULL,
		]);

		$eMethod->build(['cardProvider', 'cardProviderOther', 'customerType', 'status'], ['cardProvider' => $cardProvider, 'cardProviderOther' => $cardProviderOther, 'customerType' => Method::ALL, 'status' => $status], new \PropertyList('create'));

		if($fw->ok()) {
			MethodLib::create($eMethod);
		}

		return [$fw, $eMethod];

	}

	/** Le geste du panneau de modification, prestataire compris. */
	private function updateProvider(Method $eMethod, string $cardProvider, string $cardProviderOther = ''): \FailWatch {

		$fw = new \FailWatch();

		$eMethod = MethodLib::getById($eMethod['id']);
		$eMethod->build(['cardProvider', 'cardProviderOther'], ['cardProvider' => $cardProvider, 'cardProviderOther' => $cardProviderOther]);

		if($fw->ok()) {
			MethodLib::update($eMethod, ['cardProvider', 'cardProviderOther']);
		}

		return $fw;

	}

	public function testProviderMakesTheName(): void {

		[$fw, $eMethodSquare] = $this->createProvider(Method::SQUARE);

		$this->assertTrue($fw->ok(), 'Square s\'ajoute');
		$this->assertEquals('Carte bancaire par Square', MethodLib::getById($eMethodSquare['id'])['name'], 'son nom se fait du prestataire');

		[$fw] = $this->createProvider(Method::OTHER);
		$this->assertTrue($fw->has('Method::cardProviderOther.required'), 'un autre prestataire sans nom est refusé : la carte sans prestataire nommé est le cahier « Carte bancaire » fourni par défaut');

		[$fw] = $this->createProvider(Method::OTHER, '');
		$this->assertTrue($fw->has('Method::cardProviderOther.required'), 'un nom vide aussi');

		[$fw] = $this->createProvider('paypal');
		$this->assertTrue($fw->has('Method::cardProvider.check'), 'un prestataire hors de la liste est refusé');

		[$fw] = $this->createProvider('');
		$this->assertTrue($fw->has('Method::cardProvider.check'), 'une carte sans prestataire aussi');

	}

	public function testProviderIsAddedOnce(): void {

		[$fw, $eMethodSquare] = $this->createProvider(Method::SQUARE);
		$this->assertTrue($fw->ok());

		$this->assertEquals([Method::SQUARE], MethodLib::getCardKeys($this->getStructure()), 'le prestataire que la liste grise');

		[$fw] = $this->createProvider(Method::SQUARE);
		$this->assertTrue($fw->has('Method::cardProvider.duplicate'), 'un second Square est refusé');

		// L'envoi qui passerait `build()` avant que le premier soit écrit : la relecture sous verrou le refuse
		$fw = new \FailWatch();
		$eMethodTwin = new Method(['structure' => $this->getStructure(), 'customerType' => Method::ALL, 'cardProvider' => Method::SQUARE]);
		MethodLib::create($eMethodTwin);
		$this->assertTrue($fw->has('Method::cardProvider.duplicate'), 'refusé aussi à l\'écriture');
		$this->assertEquals(1, Method::model()->whereStructure($this->getStructure())->whereCardProvider(Method::SQUARE)->count(), 'un seul Square');

		// Supprimé, il ne retient plus le prestataire
		Method::model()->update($eMethodSquare, ['status' => Method::DELETED]);

		[$fw] = $this->createProvider(Method::SQUARE);
		$this->assertTrue($fw->ok(), 'un mode supprimé libère son prestataire');

	}

	public function testOnlyTheProviderChanges(): void {

		[, $eMethodSquare] = $this->createProvider(Method::SQUARE);
		[, $eMethodZettle] = $this->createProvider(Method::ZETTLE);

		$getProperties = MethodLib::getPropertiesUpdate();

		$properties = $getProperties(MethodLib::getById($eMethodSquare['id']));
		$this->assertTrue(in_array('cardProvider', $properties), 'une carte change de prestataire');
		$this->assertFalse(in_array('name', $properties), 'pas de nom');

		$eMethodPlain = new Method(['structure' => $this->getStructure(), 'name' => 'Mode du test '.uniqid(), 'customerType' => Method::ALL]);
		MethodLib::create($eMethodPlain);

		$properties = $getProperties(MethodLib::getById($eMethodPlain['id']));
		$this->assertTrue(in_array('name', $properties), 'un mode qui n\'est pas une carte garde son nom');
		$this->assertFalse(in_array('cardProvider', $properties), 'et ne devient pas une carte');

		$this->assertFalse(in_array('cardProvider', MethodLib::getPropertiesUpdate('api')(MethodLib::getById($eMethodSquare['id']))), 'l\'API ne change pas le prestataire');

		$this->assertTrue($this->updateProvider($eMethodSquare, Method::VIVA)->ok());
		$this->assertEquals('Carte bancaire par Viva', MethodLib::getById($eMethodSquare['id'])['name'], 'le nom suit le prestataire');

		$this->assertTrue($this->updateProvider($eMethodSquare, Method::ZETTLE)->has('Method::cardProvider.duplicate'), 'vers un prestataire déjà ajouté, refusé');
		$this->assertTrue($this->updateProvider($eMethodSquare, '')->has('Method::cardProvider.check'), 'une carte le reste');
		$this->assertEquals(Method::VIVA, MethodLib::getById($eMethodSquare['id'])['cardProvider']);

		$this->assertTrue($this->updateProvider($eMethodZettle, Method::ZETTLE)->ok(), 'son propre prestataire ne le retient pas');

	}

	public function testOtherProviderTakesItsName(): void {

		[$fw, $eMethodBank] = $this->createProvider(Method::OTHER, 'Terminal de la banque');
		$this->assertTrue($fw->ok());
		$this->assertEquals('Carte bancaire par Terminal de la banque', MethodLib::getById($eMethodBank['id'])['name'], 'le nom donné fait celui du mode');

		[$fw, $eMethodVillage] = $this->createProvider(Method::OTHER, 'Banque locale');
		$this->assertTrue($fw->ok(), 'un autre prestataire, sous un autre nom, s\'ajoute à côté');

		[$fw] = $this->createProvider(Method::OTHER, 'terminal DE LA BANQUE');
		$this->assertTrue($fw->has('Method::cardProviderOther.duplicate'), 'le même nom, à la casse près, est refusé');

		[$fw, $eMethodSquare] = $this->createProvider(Method::SQUARE);
		$this->assertTrue($fw->ok());

		[$fw] = $this->createProvider(Method::OTHER, 'square');
		$this->assertTrue($fw->has('Method::cardProviderOther.duplicate'), 'un nom qui double un prestataire de la liste est refusé');

		// Refusé aussi sous verrou, sans passer par `build()`
		$fw = new \FailWatch();
		$eMethodTwin = new Method(['structure' => $this->getStructure(), 'customerType' => Method::ALL, 'cardProvider' => Method::OTHER, 'cardProviderOther' => 'TERMINAL de la banque']);
		MethodLib::create($eMethodTwin);
		$this->assertTrue($fw->has('Method::cardProviderOther.duplicate'), 'refusé aussi à l\'écriture');

		// Le nom se vide dès que la carte change de prestataire, envoyé ou non
		$this->assertTrue($this->updateProvider($eMethodBank, Method::VIVA, 'Terminal de la banque')->ok());
		$eMethodBank = MethodLib::getById($eMethodBank['id']);
		$this->assertEquals(NULL, $eMethodBank['cardProviderOther'], 'le nom saisi est vidé');
		$this->assertEquals('Carte bancaire par Viva', $eMethodBank['name']);

		// Le nom se modifie, et une carte nommée garde son propre nom
		$this->assertTrue($this->updateProvider($eMethodVillage, Method::OTHER, 'Banque du village')->ok());
		$this->assertEquals('Carte bancaire par Banque du village', MethodLib::getById($eMethodVillage['id'])['name']);
		$this->assertTrue($this->updateProvider($eMethodVillage, Method::OTHER, 'Banque du Village')->ok(), 'son propre nom ne le retient pas');

		$this->assertTrue($this->updateProvider($eMethodVillage, Method::OTHER, str_repeat('a', 51))->has('Method::cardProviderOther.check'), 'pas plus de 50 caractères');
		$this->assertTrue($this->updateProvider($eMethodVillage, Method::OTHER, '')->has('Method::cardProviderOther.required'), 'le nom ne se vide pas à la modification');
		$this->assertTrue($this->updateProvider($eMethodBank, Method::OTHER)->has('Method::cardProviderOther.required'), 'une carte ne passe pas en autre prestataire sans nom');
		$this->assertEquals('Carte bancaire par Banque du Village', MethodLib::getById($eMethodVillage['id'])['name'], 'un refus ne touche pas au mode');

		[$fw] = $this->createProvider(Method::OTHER, 'Banque  du Villagé');
		$this->assertTrue($fw->has('Method::cardProviderOther.duplicate'), 'ni les accents ni les espaces ne distinguent deux noms');

	}

	public function testOtherProviderIsNeitherSumupNorStripe(): void {

		foreach(['SumUp', 'Sum Up', 'TPE sum-up', 'Stripe', 'STRÎPE en ligne'] as $name) {
			[$fw] = $this->createProvider(Method::OTHER, $name);
			$this->assertTrue($fw->has('Method::cardProviderOther.reserved'), $name.' est refusé');
		}

		$this->assertEquals(0, MethodLib::findSumupMethods($this->getStructure())->find(fn(Method $e) => $e['cardProvider'] !== NULL)->count(), 'aucune carte que SumUp prendrait pour la sienne');

		// Refusé aussi sous verrou, sans passer par `build()`
		$fw = new \FailWatch();
		$eMethod = new Method(['structure' => $this->getStructure(), 'customerType' => Method::ALL, 'cardProvider' => Method::OTHER, 'cardProviderOther' => 'Sumup']);
		MethodLib::create($eMethod);
		$this->assertTrue($fw->has('Method::cardProviderOther.reserved'), 'refusé aussi à l\'écriture');

		[$fw] = $this->createProvider(Method::OTHER, 'Summit');
		$this->assertTrue($fw->ok(), 'un nom voisin reste permis');

	}

	public function testStatusChosenAtCreation(): void {

		[$fw, $eMethod] = $this->createProvider(Method::SQUARE, status: Method::INACTIVE);
		$this->assertTrue($fw->ok());
		$this->assertEquals(Method::INACTIVE, MethodLib::getById($eMethod['id'])['status'], 'une carte ajoutée désactivée le reste');

		// La création ordinaire, par ses propriétés
		$fw = new \FailWatch();
		$eMethodPlain = new Method(['id' => NULL, 'structure' => $this->getStructure(), 'fqn' => NULL, 'customerType' => Method::ALL]);
		$eMethodPlain->build(MethodLib::getPropertiesCreate(), ['name' => 'Mode du test '.uniqid(), 'customerType' => Method::ALL, 'status' => Method::INACTIVE], new \PropertyList('create'));
		MethodLib::create($eMethodPlain);
		$this->assertTrue($fw->ok());
		$this->assertEquals(Method::INACTIVE, MethodLib::getById($eMethodPlain['id'])['status'], 'un mode créé désactivé le reste');

		[$fw] = $this->createProvider(Method::ZETTLE, status: Method::DELETED);
		$this->assertTrue($fw->has('Method::status.deleted'), 'un mode ne se crée pas supprimé');

	}

}
?>
