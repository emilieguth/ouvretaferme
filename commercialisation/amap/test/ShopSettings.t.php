<?php
namespace amap;

/**
 * Les réglages de la boutique d'une AMAP. L'écran de paramètres d'une boutique est celui d'une ferme, refusé à l'AMAP,
 * qui règle le seul réglage de sa boutique dont elle a l'usage, les produits en rupture de stock, depuis la carte
 * « Boutique en ligne » de ses paramètres (`/shop/configuration:updateOutOfStock`, `doUpdateOutOfStock`).
 *
 * Ce qui se prouve :
 * 1. le bureau écrit `outOfStock`, et rien d'autre, même posté avec d'autres propriétés ;
 * 2. le panneau et son action sont refusés à qui n'administre pas l'AMAP, à la boutique d'une ferme et à une AMAP dont
 *    la boutique est éteinte, et une valeur hors de l'enum est refusée ;
 * 3. les routes qui écrivent une boutique par l'écran d'une ferme (`doUpdate`, `doUpdateEmail`, `doUpdateTerms`,
 *    `doUpdatePoint`) sont refusées au bureau sur la boutique de l'AMAP (`acceptNotAmap`), sans rien
 *    écrire, et restent ouvertes à une ferme sur la sienne (témoin) ;
 * 4. « Paramétrer la boutique » conduit l'AMAP à la carte de sa boutique dans ses paramètres, qui porte la rangée ;
 * 5. sur l'écran de boutique d'une structure productrice, l'interrupteur d'état de la boutique de l'AMAP porte à côté de
 *    lui un lien vers la carte de la boutique dans les paramètres de l'AMAP, à qui l'administre, et rien à qui ne l'administre
 *    pas. Le lien est un contrat (son adresse), d'où sa lecture dans le rendu. Fermer la boutique de l'AMAP depuis cet
 *    interrupteur demande confirmation, la rouvrir non ;
 * 6. la carte « Boutique en ligne » dit la boutique fermée pour l'instant, à côté de son interrupteur.
 *
 * Décor : `DistributionFixtureTest`. Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=amap file=ShopSettings
 */
class ShopSettingsTest extends DistributionFixtureTest {

	const COLUMNS = ['outOfStock', 'name', 'fqn', 'type', 'status', 'hasPoint', 'terms', 'emailNewSale'];

	public function testTheBoardSetsOutOfStockOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructure);
		$this->enableShop($eStructure);

		$before = $this->read($eShop);

		$this->assertEquals([\ReloadAction::class, 'Shop::updated', NULL], $this->actionOutcome('shop/configuration:doUpdateOutOfStock', ['id' => $eShop['id'], 'outOfStock' => \shop\Shop::HIDE]), 'le bureau ne cache pas les produits en rupture');
		$this->assertEquals(\shop\Shop::HIDE, $this->read($eShop)['outOfStock'], 'les produits en rupture ne sont pas cachés');

		$this->assertEquals([\ReloadAction::class, 'Shop::updated', NULL], $this->actionOutcome('shop/configuration:doUpdateOutOfStock', ['id' => $eShop['id'], 'outOfStock' => \shop\Shop::SHOW]), 'le bureau ne montre pas les produits en rupture');
		$this->assertEquals(\shop\Shop::SHOW, $this->read($eShop)['outOfStock'], 'les produits en rupture ne sont pas montrés');

		$this->executePage('shop/configuration:doUpdateOutOfStock', [
			'id' => $eShop['id'],
			'outOfStock' => \shop\Shop::HIDE,
			'name' => 'zzTest renommée',
			'fqn' => 'zztest-renommee-'.uniqid(),
			'type' => \shop\Shop::PRO,
			'hasPoint' => '0'
		]);

		$this->assertEquals([...$before, 'outOfStock' => \shop\Shop::HIDE], $this->read($eShop), 'le panneau écrit autre chose que les produits en rupture');

	}

	public function testThePanelIsRefusedOutsideItsAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructure);
		$this->enableShop($eStructure);

		$before = $this->read($eShop);

		[$class] = $this->executePage('shop/configuration:updateOutOfStock', ['id' => $eShop['id']], 'GET');
		$this->assertEquals(\ViewAction::class, $class, 'le panneau ne s\'ouvre pas au bureau');

		$this->assertEquals(\FailAction::class, $this->executePage('shop/configuration:doUpdateOutOfStock', ['id' => $eShop['id'], 'outOfStock' => 'maybe'])[0], 'une valeur hors de l\'enum est acceptée');
		$this->assertEquals($before, $this->read($eShop), 'une valeur hors de l\'enum écrit');

		$this->disableShop($eStructure);

		$this->assertEquals([\NotExpectedAction::class, 'acceptAmapShop'], $this->executePage('shop/configuration:updateOutOfStock', ['id' => $eShop['id']], 'GET'), 'le panneau s\'ouvre sur une boutique éteinte');
		$this->assertEquals([\NotExpectedAction::class, 'acceptAmapShop'], $this->executePage('shop/configuration:doUpdateOutOfStock', ['id' => $eShop['id'], 'outOfStock' => \shop\Shop::HIDE]), 'une boutique éteinte s\'écrit');
		$this->assertEquals($before, $this->read($eShop), 'une boutique éteinte est écrite');

		$this->enableShop($eStructure);

		$this->connect($this->userProducer);

		[$class] = $this->executePage('shop/configuration:updateOutOfStock', ['id' => $eShop['id']], 'GET');
		$this->assertTrue(is_subclass_of($class, \NotAction::class), 'le panneau s\'ouvre à qui n\'administre pas l\'AMAP, rendu '.$class);

		[$class] = $this->executePage('shop/configuration:doUpdateOutOfStock', ['id' => $eShop['id'], 'outOfStock' => \shop\Shop::HIDE]);
		$this->assertTrue(is_subclass_of($class, \NotAction::class), 'qui n\'administre pas l\'AMAP écrit sa boutique, rendu '.$class);
		$this->assertEquals($before, $this->read($eShop), 'qui n\'administre pas l\'AMAP a écrit sa boutique');

		$eShopFarm = $this->farmShop();
		$beforeFarm = $this->read($eShopFarm);

		$this->assertEquals([\NotExpectedAction::class, 'isAmap'], $this->executePage('shop/configuration:updateOutOfStock', ['id' => $eShopFarm['id']], 'GET'), 'le panneau de l\'AMAP s\'ouvre sur la boutique d\'une ferme');
		$this->assertEquals([\NotExpectedAction::class, 'isAmap'], $this->executePage('shop/configuration:doUpdateOutOfStock', ['id' => $eShopFarm['id'], 'outOfStock' => \shop\Shop::HIDE]), 'l\'action de l\'AMAP écrit la boutique d\'une ferme');
		$this->assertEquals($beforeFarm, $this->read($eShopFarm), 'l\'action de l\'AMAP a écrit la boutique d\'une ferme');

	}

	public function testTheFarmScreenRoutesAreClosedToTheAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructure);
		$this->enableShop($eStructure);

		$before = $this->read($eShop);

		foreach($this->getFarmRoutes($eShop) as $route => [$path, $input]) {
			$this->assertEquals([\NotExpectedAction::class, 'acceptNotAmap'], $this->executePage($path, $input), $route.' est ouverte au bureau sur la boutique de l\'AMAP');
		}

		$this->assertEquals($before, $this->read($eShop), 'une route de l\'écran d\'une ferme a écrit la boutique de l\'AMAP');

	}

	public function testTheFarmKeepsItsScreenRoutes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect($this->userProducer);

		$eShopFarm = $this->farmShop();

		$written = [
			'doUpdate' => ['name' => 'zzTest renommée'],
			'doUpdateEmail' => ['emailNewSale' => FALSE],
			// L'éditeur range le texte posté sous sa racine.
			'doUpdateTerms' => ['terms' => '<main><p>zzTest conditions</p></main>'],
			'doUpdatePoint' => ['hasPoint' => FALSE]
		];

		foreach($this->getFarmRoutes($eShopFarm) as $route => [$path, $input]) {

			[$class] = $this->executePage($path, $input);

			$this->assertEquals(\ReloadAction::class, $class, 'témoin : '.$route.' est refusée à la ferme sur sa boutique');
			$this->assertEquals($written[$route], array_intersect_key($this->read($eShopFarm), $written[$route]), 'témoin : '.$route.' n\'écrit pas la boutique de la ferme');

		}

	}

	public function testTheGearLeadsToTheShopCard(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructure);

		$this->assertEquals(\structure\StructureUi::urlSettingsCommercialisation($eStructure).'#'.ConfigurationUi::getFeatureId('shop'), $this->redirection('shop/configuration:update', ['id' => $eShop['id']], 'GET'), '« Paramétrer la boutique » ne mène pas à la carte de la boutique');

	}

	/**
	 * Fermée pour l'instant depuis l'écran de la boutique, la boutique reste une fonctionnalité allumée : la carte le dit à
	 * côté de son interrupteur, et le bureau le lit sans administrer aucune ferme.
	 */
	public function testTheCardSaysTheShopIsClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructure);
		$this->enableShop($eStructure);

		$this->assertFalse($this->isCardClosed($eStructure), 'la carte dit fermée une boutique ouverte');

		[$class] = $this->executePage('shop/:doUpdateStatus', ['id' => $eShop['id'], 'status' => \shop\Shop::CLOSED]);
		$this->assertEquals(\ReloadAction::class, $class, 'le bureau ne ferme pas la boutique de l\'AMAP');

		$this->assertTrue($this->isCardClosed($eStructure), 'la carte ne dit pas la fermeture de la boutique');

	}

	/** La boutique que la page des fonctionnalités prépare pour la carte « Boutique en ligne » est fermée. */
	private function isCardClosed(\structure\Structure $eStructure): bool {

		$this->forgetSeed();

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/configuration/fonctionnalites', ['id' => $eStructure['id']], 'GET');
		$eShop = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eConfiguration['eShop'];

		return ($eShop->notEmpty() and $eShop['status'] === \shop\Shop::CLOSED);

	}

	public function testTheProducerScreenLeadsToTheAmapSettings(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructure);
		$this->enableShop($eStructure);

		// L'adresse de la roue, dont la redirection mène à la carte de la boutique (`testTheGearLeadsToTheShopCard()`).
		$settings = '/shop/configuration:update?id='.$eShop['id'];

		// Le compte du bureau administre la structure productrice `producer` du décor, le compte producteur la structure
		// `structureFirst`, sans administrer l'AMAP : chacune entre sur la boutique dans la transaction de la méthode.
		$this->connect(self::USER);
		$this->join($this->getStructure($this->producer), $eShop);

		$this->assertEquals(['switch-confirm', $settings], $this->getStatusLinks($this->producer, $eShop), 'qui administre l\'AMAP ne trouve pas la carte de sa boutique depuis l\'écran d\'un producteur, ou ferme la boutique de tous les adhérents sans confirmation');

		// Rouvrir ne retire rien à personne : pas de confirmation.
		$this->executePage('shop/:doUpdateStatus', ['id' => $eShop['id'], 'status' => \shop\Shop::CLOSED]);
		$this->assertEquals(['switch', $settings], $this->getStatusLinks($this->producer, $eShop), 'rouvrir la boutique de l\'AMAP demande confirmation');
		$this->executePage('shop/:doUpdateStatus', ['id' => $eShop['id'], 'status' => \shop\Shop::OPEN]);

		$this->connect($this->userProducer);
		$this->join($this->getStructure($this->structureFirst), $eShop);

		$this->assertEquals(['switch'], $this->getStatusLinks($this->structureFirst, $eShop), 'le lien vers les paramètres de l\'AMAP paraît à qui ne l\'administre pas');

		// Un membre de l'AMAP qui lit sa boutique (`Shop::canRead()`, le droit `selling`) sans l'administrer : le lien suit
		// l'administration, pas la lecture.
		$eRoleReferent = \structure\RoleLib::getOne($eStructure, 'referent');

		if($this->assertDecorPresent($eRoleReferent->notEmpty(), 'l\'AMAP semée porte un rôle de référent, qui n\'administre pas') === FALSE) {
			return;
		}

		$eRoleReferent['selling'] = TRUE;
		\structure\RoleLib::update($eRoleReferent, ['selling']);

		// Sans `build()` : son étape `status.can` n'admet un statut posé à la main que pour un fantôme, l'équipe se
		// rejoignant par invitation. Le test pèse ce qu'un membre déjà dans l'équipe voit, pas le chemin qui l'y fait entrer.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userProducer),
			'structure' => $eStructure,
			'role' => $eRoleReferent,
			'status' => \structure\Member::IN
		]));

		$this->forgetSeed();

		$eStructureRead = $this->getStructure($this->amap);

		if($this->assertDecorPresent(($eStructureRead->canSelling() and $eStructureRead->canManage() === FALSE), 'le référent lit la boutique de l\'AMAP sans l\'administrer') === FALSE) {
			return;
		}

		$this->assertEquals(['switch'], $this->getStatusLinks($this->structureFirst, $eShop), 'le lien vers les paramètres de l\'AMAP paraît à un membre qui lit sa boutique sans l\'administrer');

	}

	/**
	 * Les liens et l'interrupteur de la rangée d'état de la boutique, sur l'écran de boutique de la structure productrice :
	 * l'adresse de chaque lien vers des paramètres, et `switch` pour l'interrupteur, `switch-confirm` quand il demande
	 * confirmation avant d'agir.
	 *
	 * @return list<string>
	 */
	private function getStatusLinks(int $structure, \shop\Shop $eShop): array {

		$this->forgetSeed();

		$html = $this->renderView('ferme/'.$structure.'/boutique/'.$eShop['id'], 'shop/index', '/ferme/{id}/boutique/{shop}', ['id' => $structure, 'shop' => $eShop['id']], title: FALSE);

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html.'</body>', LIBXML_NOERROR);

		$links = [];

		foreach($document->querySelectorAll('dl.util-presentation dd a, dl.util-presentation dd button') as $node) {

			if($node->classList->contains('field-switch')) {
				$links[] = $node->hasAttribute('data-confirm') ? 'switch-confirm' : 'switch';
			} else if(str_contains($node->getAttribute('href') ?? '', 'configuration')) {
				$links[] = $node->getAttribute('href');
			}

		}

		return $links;

	}

	private function join(\structure\Structure $eStructureProducer, \shop\Shop $eShop): void {

		if(\shop\Share::model()->whereShop($eShop)->whereStructure($eStructureProducer)->exists() === FALSE) {
			$this->inStructure($eStructureProducer, fn() => \shop\ShareLib::create(new \shop\Share(['shop' => $eShop, 'structure' => $eStructureProducer])));
		}

	}

	/**
	 * Les quatre routes de l'écran d'une ferme qui écrivent sa boutique, chacune avec ce qu'elle poste. `doUpdate` poste
	 * les propriétés de l'écran de paramètres, telles qu'elles sont, à l'exception du nom.
	 *
	 * @return array<string, array{0: string, 1: array}>
	 */
	private function getFarmRoutes(\shop\Shop $eShop): array {

		$eShopFull = \shop\ShopLib::getById($eShop['id']);

		$input = [];

		foreach(['fqn', 'type', 'email', 'description', 'openingDelivery', 'openingFrequencySeveral', 'orderMin', 'shipping', 'shippingUntil', 'hasPoint', 'comment', 'commentCaption', 'approximate', 'anonymous', 'outOfStock', 'datesNotOpen', 'accurateStock', 'preserveCategory', 'productInput', 'sharedGroup', 'sharedExport'] as $property) {

			$value = $eShopFull[$property];

			if($value !== NULL) {
				$input[$property] = is_bool($value) ? (int)$value : $value;
			}

		}

		return [
			'doUpdate' => ['shop/configuration:doUpdate', ['id' => $eShop['id'], 'name' => 'zzTest renommée'] + $input],
			'doUpdateEmail' => ['shop/configuration:doUpdateEmail', ['id' => $eShop['id'], 'emailNewSale' => '0', 'emailEndDate' => (int)$eShopFull['emailEndDate'], 'emailOpen' => '0']],
			'doUpdateTerms' => ['shop/configuration:doUpdateTerms', ['id' => $eShop['id'], 'terms' => '<p>zzTest conditions</p>', 'termsField' => (int)$eShopFull['termsField']]],
			'doUpdatePoint' => ['shop/:doUpdatePoint', ['id' => $eShop['id'], 'hasPoint' => '0']]
		];

	}

	/** Les colonnes que les routes de l'écran d'une ferme écrivent, relues en base. */
	private function read(\shop\Shop $eShop): array {

		$eShopRead = \shop\Shop::model()
			->select(self::COLUMNS)
			->whereId($eShop)
			->get();

		return $eShopRead->extracts(self::COLUMNS);

	}

	/**
	 * Une boutique propre à la structure productrice du décor, que son utilisateur administre. Écrite sans build(), qui
	 * vérifierait le format et l'unicité de fqn, type et shared tels qu'un formulaire de création les poste : le test
	 * pose lui-même des valeurs valides et uniques.
	 */
	private function farmShop(): \shop\Shop {

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$eShop = new \shop\Shop([
			'name' => 'zzTest Boutique '.uniqid(),
			'fqn' => 'zztest-boutique-'.uniqid(),
			'structure' => $eStructureProducer,
			'type' => \shop\Shop::PRIVATE,
			'shared' => FALSE
		]);

		$this->inStructure($eStructureProducer, fn() => \shop\ShopLib::create($eShop));

		return $eShop;

	}

	/** Le pendant d'`enableShop()` : l'AMAP éteint sa boutique en ligne. */
	private function disableShop(\structure\Structure $eStructureAmap): void {

		$this->inStructure($eStructureAmap, function() use($eStructureAmap) {

			$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
			$eConfiguration['features'] = array_values(array_diff($eConfiguration['features'], ['shop']));
			ConfigurationLib::update($eConfiguration, ['features']);

		});

		$this->forgetSeed();

	}

}
?>
