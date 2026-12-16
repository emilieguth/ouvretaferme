<?php
namespace shop;

/**
 * La mise en route d'une boutique (lot 13) : `/shop/:doStart` pose en un seul envoi la boutique et sa
 * première livraison, ou la boutique seule quand la livraison est remise à plus tard.
 *
 * Ce que le fichier prouve, et que `build()` ne sait pas dire seul :
 * - la boutique et sa date naissent ensemble, et la date naît sans produit (le parcours n'en choisit
 *   aucun) ;
 * - « Passer cette étape » (`date=0`) crée la boutique sans date ;
 * - un refus sur la date n'écrit pas la boutique : la validation précède toute écriture ;
 * - la première date d'une boutique collective naît sans catalogue sous l'origine `start`, et seulement
 *   sous elle ;
 * - une structure sans mode de livraison en crée un dans le parcours, que la date porte seul, et qui
 *   se crée aussi quand la date est remise à plus tard ; passer l'étape des livraisons n'en crée aucun ;
 * - les tuiles se cumulent : deux points de retrait et une tournée naissent ensemble, la date les
 *   porte tous, et la série d'une tuile décochée ne crée rien ; ne rien cocher est refusé, avec son
 *   message, comme un point de retrait de plus que `ShopLib::START_PLACES_MAX` ;
 * - une AMAP ne se voit proposer que le point de retrait, avec son créneau ;
 * - chaque refus de l'étape du nom a son message, y compris l'e-mail qu'exige une boutique collective.
 *
 * Les refus sur une adresse ou un nom déjà pris annulent toute la transaction, celle du test comprise :
 * ils sont dans `ShopStartDuplicate`.
 *
 * Lancement : dev/test package=shop file=ShopStart
 */
class ShopStartTest extends ShopStartFixtureTest {

	public function testShopAndDateAreCreatedTogether(): void {

		$fqn = 'test-start-'.uniqid();
		$input = $this->getInput($fqn);

		$action = $this->runPage($input);

		$this->assertEquals(\RedirectAction::class, get_class($action), 'le parcours complet n\'a pas été accepté');

		$eShop = $this->getShopByFqn($fqn);
		$this->assertTrue($eShop->notEmpty(), 'la boutique n\'a pas été créée');

		$cDate = Date::model()
			->select(['id', 'deliveryDate', 'catalogs', 'points'])
			->whereShop($eShop)
			->getCollection();

		$this->assertEquals(1, $cDate->count(), 'une première date, et une seule');
		$this->assertEquals($input['deliveryDate'], $cDate->first()['deliveryDate']);
		$this->assertEquals(NULL, $cDate->first()['catalogs'], 'une date d\'une boutique personnelle vend ses produits en direct, sans catalogue');
		$points = $cDate->first()['points'];
		sort($points);
		sort($input['points']);
		$this->assertEquals($input['points'], $points, 'les modes cochés sont ceux de la date');

		$this->assertEquals(0, \catalog\Offer::model()->whereDate($cDate->first())->count(), 'la date naît sans produit');

	}

	/** « Quand ils veulent » ne demande aucune date : les champs d'une livraison restent vides et masqués. */
	public function testContinuousNeedsNoDeliveryDate(): void {

		$fqn = 'test-start-'.uniqid();
		$input = $this->getInput($fqn, [
			'continuous' => '1',
			'deliveryDate' => '',
			'orderStartAt' => '',
			'orderEndAt' => '',
		]);

		$action = $this->runPage($input);

		$this->assertEquals(\RedirectAction::class, get_class($action), 'la vente en continu a été refusée');

		$eShop = $this->getShopByFqn($fqn);

		$cDate = Date::model()
			->select(['id', 'deliveryDate'])
			->whereShop($eShop)
			->getCollection();

		$this->assertEquals(1, $cDate->count(), 'la vente en continu n\'a pas été créée');
		$this->assertEquals(NULL, $cDate->first()['deliveryDate'], 'la vente en continu porte un jour de livraison');

	}

	/**
	 * La case « Mes clients ne choisissent pas de mode de livraison » poste `hasPoint` à 0 après le
	 * champ caché : la boutique naît sans choix du mode, et sa date sans mode, même quand la structure
	 * en a et qu'aucun n'est coché.
	 */
	// Retour du 27/09 : les modes existants se choisissent, aucun n'est coché d'avance.
	public function testExistingPointsAreNotPrechecked(): void {

		$this->requirePoint();

		$eDate = ShopLib::getForStart($this->eStructure)['eDate'];

		$this->assertTrue($eDate['ccPoint']->notEmpty(), 'la structure de référence n\'a aucun mode : le cas ne se monte pas');
		$this->assertEquals([], $eDate['points'], 'des modes sont cochés d\'avance');
		$this->assertTrue($eDate['cPointCreate']->notEmpty(), 'une structure qui a déjà ses modes ne peut pas en créer');

	}

	// Planche « Finir la mise en route », question 1 tranchée B le 27/09 : les modes cochés et ceux que
	// créent les tuiles se cumulent sur la date.
	public function testCreatedPointIsAddedToExistingPoints(): void {

		$this->requirePoint();

		$fqn = 'test-start-'.uniqid();
		$input = $this->getInput($fqn, [
			'pointCreate' => [Point::PLACE],
			'point' => [
				'name' => ['place-0' => 'Point mise en route '.uniqid()],
				'place' => ['place-0' => 'Saint-Alban'],
				'address' => ['place-0' => '12 rue des Augustins'],
			],
		]);

		$this->assertTrue($input['points'] !== [], 'la structure de référence n\'a aucun mode : le cas ne se monte pas');

		$action = $this->runPage($input);

		$this->assertEquals(\RedirectAction::class, get_class($action), (string)new \FailWatch());

		$ePoint = Point::model()
			->select(['id'])
			->whereStructure($this->eStructure)
			->whereName($input['point']['name']['place-0'])
			->get();

		$this->assertTrue($ePoint->notEmpty(), 'le mode n\'a pas été créé à côté des modes existants');

		$eDate = Date::model()
			->select(['points'])
			->whereShop($this->getShopByFqn($fqn))
			->get();

		$expected = [...$input['points'], $ePoint['id']];
		sort($expected);

		$points = $eDate['points'];
		sort($points);

		$this->assertEquals($expected, $points, 'la date ne porte pas les modes cochés et le mode créé');

	}

	public function testEmptyChoiceWithExistingPointsIsRefused(): void {

		$fqn = 'test-start-'.uniqid();

		$fw = new \FailWatch();

		$action = $this->runPage($this->getInput($fqn, ['points' => []]));

		$this->assertEquals(\FailAction::class, get_class($action), 'aucun mode choisi a été accepté');
		$this->assertTrue($fw->has('Date::pointCreate.empty'), (string)$fw);
		$this->assertTrue($this->getShopByFqn($fqn)->empty(), 'la boutique a été écrite malgré le refus');

	}

	// Planche « Finir la mise en route », questions 2 et 3 tranchées B et A le 27/09 : une marche à la
	// fois, mesurée sur ce qui a été fait une fois.
	public function testWelcomeFollowsWhatWasDone(): void {

		$getWelcome = function(string $fqn): ?string {
			return ShopLib::getWelcome(Shop::model()->select(Shop::getSelection())->whereFqn($fqn)->get());
		};

		$fqnWithout = 'test-start-'.uniqid();
		$this->runPage($this->getInput($fqnWithout, ['date' => '0']));

		$this->assertEquals(Shop::WELCOME_DATE, $getWelcome($fqnWithout), 'une boutique sans livraison');

		$fqn = 'test-start-'.uniqid();
		$this->runPage($this->getInput($fqn));

		$this->assertEquals(Shop::WELCOME_PRODUCTS, $getWelcome($fqn), 'une livraison sans produit');

		$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure]);
		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), ['name' => 'Catalogue mise en route '.uniqid(), 'type' => \catalog\Catalog::PRIVATE, 'availability' => \catalog\Catalog::CUSTOM], new \PropertyList('create'));
		\catalog\CatalogLib::create($eCatalog);
		// CatalogLib::getByStructure() passe par le cache par structure de CatalogCrud : vidé pour voir le catalogue créé
		new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);

		$eDate = Date::model()
			->select(Date::getSelection())
			->whereShop($this->getShopByFqn($fqn))
			->get();

		// Une colonne json comparée à la chaîne '[]' ne l'égale jamais : la liste vide doit se lire vide
		$eDate['catalogs'] = [];
		DateLib::update($eDate, ['catalogs']);

		$this->assertEquals(Shop::WELCOME_PRODUCTS, $getWelcome($fqn), 'une livraison à la liste de catalogues vide');

		$eDate['catalogs'] = [$eCatalog['id']];
		DateLib::update($eDate, ['catalogs']);

		$this->assertEquals(NULL, $getWelcome($fqn), 'une livraison garnie garde l\'accueil');

	}

	public function testShopWithoutPointChoice(): void {

		$fqn = 'test-start-'.uniqid();
		$input = $this->getInput($fqn, [
			'hasPoint' => '0',
			'points' => [],
		]);

		$action = $this->runPage($input);

		$this->assertEquals(\RedirectAction::class, get_class($action), 'une boutique sans choix du mode de livraison a été refusée');

		$eShop = Shop::model()
			->select(['id', 'hasPoint'])
			->whereFqn($fqn)
			->get();

		$this->assertEquals(FALSE, $eShop['hasPoint'], 'la boutique propose le choix du mode de livraison');

		$eDate = Date::model()
			->select(['points'])
			->whereShop($eShop)
			->get();

		$this->assertTrue($eDate->notEmpty(), 'la date n\'a pas été créée');
		$this->assertEquals([], $eDate['points'], 'la date porte un mode de livraison');

	}

	public function testSkipCreatesShopWithoutDate(): void {

		$fqn = 'test-start-'.uniqid();

		// La date postée est fausse : sans `date`, elle n'est pas construite, donc pas refusée.
		$action = $this->runPage($this->getInput($fqn, ['date' => '0', 'deliveryDate' => '']));

		$this->assertEquals(\RedirectAction::class, get_class($action), 'passer la livraison a été refusé');

		$eShop = $this->getShopByFqn($fqn);
		$this->assertTrue($eShop->notEmpty(), 'la boutique n\'a pas été créée');
		$this->assertEquals(0, Date::model()->whereShop($eShop)->count(), 'une date a été créée alors qu\'elle était remise à plus tard');

	}

	public function testRefusedDateWritesNothing(): void {

		$fqn = 'test-start-'.uniqid();

		$fw = new \FailWatch();

		$action = $this->runPage($this->getInput($fqn, ['deliveryDate' => '']));

		$this->assertEquals(\FailAction::class, get_class($action), 'une date sans jour de livraison a été acceptée');
		$this->assertTrue($fw->has('Date::deliveryDate.required'), (string)$fw);
		$this->assertTrue($this->getShopByFqn($fqn)->empty(), 'la boutique a été écrite malgré le refus de sa date');

	}

	public function testRefusedShopStopsBeforeDate(): void {

		$fqn = 'test-start-'.uniqid();

		$fw = new \FailWatch();

		$action = $this->runPage($this->getInput($fqn, ['type' => '', 'deliveryDate' => '']));

		$this->assertEquals(\FailAction::class, get_class($action));
		$this->assertTrue($fw->has('Shop::type.check'), (string)$fw);
		$this->assertFalse($fw->has('Date::deliveryDate.required'), 'la date est construite alors que la boutique est refusée : son type n\'est pas connu');

	}

	public function testPointIsCreatedWithTheDate(): void {

		$this->withoutPoints();

		$fqn = 'test-start-'.uniqid();
		$input = $this->getPointInput($fqn);

		$action = $this->runPage($input);

		$this->assertEquals(\RedirectAction::class, get_class($action), 'le parcours avec création d\'un mode n\'a pas été accepté');

		$ePoint = Point::model()
			->select(['id', 'type', 'mode', 'place', 'address', 'status'])
			->whereStructure($this->eStructure)
			->whereName($input['point']['name']['place-0'])
			->get();

		$this->assertTrue($ePoint->notEmpty(), 'le mode n\'a pas été créé');
		$this->assertEquals([Point::PLACE, NULL, 'Saint-Alban', Point::ACTIVE], [$ePoint['type'], $ePoint['mode'], $ePoint['place'], $ePoint['status']]);

		$eDate = Date::model()
			->select(['points'])
			->whereShop($this->getShopByFqn($fqn))
			->get();

		$this->assertEquals([$ePoint['id']], $eDate['points'], 'la date porte le mode créé, et lui seul');

	}

	public function testPointIsCreatedWithoutDate(): void {

		$this->withoutPoints();

		$fqn = 'test-start-'.uniqid();
		$input = $this->getPointInput($fqn, [
			'date' => '0',
			'pointCreate' => [Point::TOUR],
			'point' => [
				'name' => ['tour-0' => 'Tournée mise en route '.uniqid()],
				'zone' => ['tour-0' => 'Villeurbanne'],
			],
		]);

		$action = $this->runPage($input);

		$this->assertEquals(\RedirectAction::class, get_class($action), (string)new \FailWatch());

		$ePoint = Point::model()
			->select(['type', 'mode', 'zone'])
			->whereStructure($this->eStructure)
			->whereName($input['point']['name']['tour-0'])
			->get();

		$this->assertEquals([Point::HOME, Point::TOUR, 'Villeurbanne'], [$ePoint['type'], $ePoint['mode'], $ePoint['zone']], 'le mode remis avec la date n\'a pas été créé');
		$this->assertEquals(0, Date::model()->whereShop($this->getShopByFqn($fqn))->count());

	}

	public function testLaterCreatesNoPoint(): void {

		$this->withoutPoints();

		$fqn = 'test-start-'.uniqid();

		$action = $this->runPage($this->getPointInput($fqn, ['date' => '0', 'pointCreate' => ['later']]));

		$this->assertEquals(\RedirectAction::class, get_class($action));
		$this->assertTrue($this->getShopByFqn($fqn)->notEmpty(), 'la boutique n\'a pas été créée');
		$this->assertTrue(PointLib::getByStructure($this->eStructure)->empty(), 'un mode a été créé alors qu\'il était remis à plus tard');

	}

	public function testPointsAccumulate(): void {

		$this->withoutPoints();

		$fqn = 'test-start-'.uniqid();
		$suffix = uniqid();

		$input = $this->getPointInput($fqn, [
			'pointCreate' => [Point::PLACE, Point::TOUR],
			'point' => [
				'name' => ['place-0' => 'Place A '.$suffix, 'place-3' => 'Place B '.$suffix, 'tour-0' => 'Tournée '.$suffix, 'shipping-0' => 'Transporteur '.$suffix],
				'place' => ['place-0' => 'Saint-Alban', 'place-3' => 'Lyon'],
				'address' => ['place-0' => '12 rue des Augustins', 'place-3' => '1 place Bellecour'],
				'zone' => ['tour-0' => 'Villeurbanne'],
			],
		]);

		$action = $this->runPage($input);

		$this->assertEquals(\RedirectAction::class, get_class($action), (string)new \FailWatch());

		$cPoint = Point::model()
			->select(['id', 'name'])
			->whereStructure($this->eStructure)
			->whereName('LIKE', '%'.$suffix)
			->getCollection();

		$this->assertEquals(['Place A '.$suffix, 'Place B '.$suffix, 'Tournée '.$suffix], $cPoint->getColumn('name'), 'la série du transporteur, tuile décochée, a été créée, ou une série cochée manque');

		$eDate = Date::model()
			->select(['points'])
			->whereShop($this->getShopByFqn($fqn))
			->get();

		$this->assertEquals($cPoint->getIds(), $eDate['points'], 'la date porte tous les modes créés');

	}

	public function testPointChoiceRefusals(): void {

		$eShop = ShopLib::getForStart(new \structure\Structure(['id' => 999999999, 'type' => \structure\Structure::PRODUCER]));

		$input = ['name' => [], 'place' => [], 'address' => []];

		foreach(range(0, ShopLib::START_PLACES_MAX) as $rank) {
			$input['name']['place-'.$rank] = 'Place '.$rank;
			$input['place']['place-'.$rank] = 'Lyon';
			$input['address']['place-'.$rank] = $rank.' rue de la République';
		}

		foreach([
			'Date::pointCreate.empty' => [[], $input],
			'Date::pointCreate.max' => [[Point::PLACE], $input],
		] as $fail => [$types, $points]) {

			$fw = new \FailWatch();

			ShopLib::prepareStartPoints($eShop['eDate'], $types, $points);

			$this->assertTrue($fw->has($fail), $fail.' : '.$fw);
			$this->assertTrue(AlertUi::getError($fail) !== NULL, 'aucun message pour '.$fail);

		}

	}

	public function testAmapIsOfferedOnlyPlaceWithSlot(): void {

		// Une AMAP sans aucun mode : l'id ne désigne aucune structure, donc aucun point.
		$eShop = ShopLib::getForStart(new \structure\Structure(['id' => 999999999, 'type' => \structure\Structure::AMAP]));

		$cPointCreate = $eShop['eDate']['cPointCreate'];

		$this->assertEquals([Point::PLACE], $cPointCreate->getKeys(), 'une AMAP ne livre qu\'en point de retrait');
		$this->assertTrue($cPointCreate[Point::PLACE]->acceptSlot(), 'le point de retrait d\'une AMAP porte un créneau');

		$eShop = ShopLib::getForStart(new \structure\Structure(['id' => 999999999, 'type' => \structure\Structure::PRODUCER]));
		$this->assertEquals([Point::PLACE, Point::TOUR, Point::SHIPPING], $eShop['eDate']['cPointCreate']->getKeys());

	}

	/** Un refus sans entrée dans `AlertUi` remonte un message NULL et laisse le champ rouge sans rien dire. */
	public function testNameStepRefusalsHaveMessage(): void {

		foreach([['email' => ''], ['email' => 'pas-une-adresse']] as $input) {

			$eShop = new Shop([
				'structure' => $this->eStructure,
				'shared' => TRUE,
			]);

			$fw = new \FailWatch();

			$eShop->build(['name', 'fqn', 'email'], $input + [
				'name' => '',
				'fqn' => 'pas valide !',
			], new \PropertyList('create'));

			$this->assertEquals(3, count($fw->get()), (string)$fw);

			foreach($fw->get() as [, $fail]) {
				$this->assertTrue(AlertUi::getError($fail) !== NULL, 'aucun message pour '.$fail);
			}

		}

	}

	/** La date d'une boutique collective, construite comme le fait `doStart`, avant qu'aucun producteur ait ouvert de catalogue. */
	public function testSharedDateWithoutCatalogOnlyAtStart(): void {

		foreach(['start' => TRUE, '' => FALSE] as $origin => $accepted) {

			$eShop = new Shop([
				'structure' => $this->eStructure,
				'shared' => TRUE,
				'hasPoint' => FALSE,
			]);

			$eDate = new Date([
				'shop' => $eShop,
				'structure' => $this->eStructure,
				'type' => Shop::PRIVATE,
				'continuous' => FALSE,
			]);

			$fw = new \FailWatch();

			$eDate->build(DateLib::getPropertiesCreate()($eDate), [
				'continuous' => '0',
				'deliveryDate' => date('Y-m-d', strtotime('+10 days')),
				'orderStartAt' => date('Y-m-d', strtotime('+2 days')).'T08:00',
				'orderEndAt' => date('Y-m-d', strtotime('+8 days')).'T20:00',
				'source' => 'date-catalog',
			], new \PropertyList('create', origin: ($origin === '') ? NULL : $origin));

			$this->assertEquals($accepted, $fw->has('Date::catalogs.source') === FALSE, 'origine '.var_export($origin, TRUE).' : '.$fw);

			if($accepted) {
				$this->assertEquals([], $eDate['catalogs'], 'la date naît avec une liste de catalogues vide');
			}

		}

	}

}
?>
