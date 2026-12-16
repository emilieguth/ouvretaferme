<?php
namespace amap;

/**
 * Le contenu d'une date pour une formule dont le produit est composé : la composition valable ce
 * jour-là en tient lieu, et le producteur n'a rien à écrire.
 *
 * 1. le pli compte la date à annoncer tant que la composition manque, le texte d'une formule composée
 *    n'y comptant pas, et annoncée dès qu'elle couvre la date ;
 * 2. le panneau ne garde de brouillon que pour la formule simple, et pose sur le produit composé la
 *    composition de la date de livraison, pas celle du jour ;
 * 3. un contenu posté pour une formule composée fait refuser tout le geste, sans rien écrire ;
 * 4. l'adhérent lit la composition publique à la place du texte, rien d'une composition cachée, et
 *    le texte écrit seulement sur une date sans composition ;
 * 5. la feuille porte la composition, même cachée, et la formule composée sans composition reste une
 *    ligne à lire, quand la formule simple sans contenu n'en a pas ;
 * 6. une composition close avant la date, ou sans ligne, ne la couvre pas ;
 * 7. le producteur cache les quantités d'une date, de cette date seule, et d'une date qu'il tient ;
 * 8. l'adhérent lit alors les ingrédients sans quantités sur sa carte, quand le choix est celui de son
 *    producteur à sa date ;
 * 9. le détail de sa commande de cette date les tait aussi, pas celui d'une autre date ni d'un autre
 *    producteur.
 *
 * Décor : `CompositeFixtureTest`. La saison part dans trente jours et la composition vaut à partir de
 * la deuxième date : la première n'en a aucune, et aujourd'hui non plus.
 *
 * Lancement : dev/test package=amap file=DistributionContentComposed
 */
class DistributionContentComposedTest extends CompositeFixtureTest {

	public function testTheDateWaitsForTheCompositionNotForItsText(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $eProductComposite, , $cDistribution] = $this->composedScene();

		$eProducer = $this->producer($eContract);
		$eContractProduct = $this->contractProduct($eContract, $eProduct);
		$eContractProductComposite = $this->contractProduct($eContract, $eProductComposite);

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$eDistributionRead = $this->held($eProducer, $eDistributionFirst);

		$this->assertEquals([$eContractProductComposite['id']], $eDistributionRead['cContractProductWithoutComposition']->getKeys(), 'la première date ne dit pas la formule composée sans composition');
		$this->assertEquals(1, $eDistributionRead['contentUnwritten'], 'la formule simple sans contenu ne compte pas');
		$this->assertTrue($eDistributionRead['contentWritable'], 'la date d\'une formule simple n\'a rien à écrire');

		$this->writeDirectly($eDistributionFirst, $eContractProductComposite, 'Carottes et poireaux');

		$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistributionFirst, [
			$eContractProduct['id'] => '1 kg de pommes'
		]));

		$eDistributionRead = $this->held($eProducer, $eDistributionFirst);

		$this->assertEquals(0, $eDistributionRead['contentUnwritten'], 'la formule simple écrite compte encore');
		$this->assertEquals(DistributionContent::TO_ANNOUNCE, $eDistributionRead['contentState'], 'le texte d\'une formule composée tient lieu de composition');

		$eDistributionRead = $this->held($eProducer, $eDistributionSecond);

		$this->assertTrue($eDistributionRead['cContractProductWithoutComposition']->empty(), 'la composition de la deuxième date n\'est pas lue');
		$this->assertEquals(DistributionContent::TO_ANNOUNCE, $eDistributionRead['contentState'], 'la formule simple sans contenu ne laisse pas la date à annoncer');

		$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistributionSecond, [
			$eContractProduct['id'] => '2 kg de pommes'
		]));

		$this->assertEquals(DistributionContent::ANNOUNCED, $this->held($eProducer, $eDistributionSecond)['contentState'], 'la composition ne fait pas annoncer la date');

		// Toutes les formules composées : rien n'est à écrire, et la composition suffit à annoncer.
		$this->removeLine($eContractProduct);

		$eDistributionRead = $this->held($eProducer, $eDistributionSecond);

		$this->assertFalse($eDistributionRead['contentWritable'], 'une date sans formule simple a encore un contenu à écrire');
		$this->assertEquals(DistributionContent::ANNOUNCED, $eDistributionRead['contentState'], 'une date dont la seule formule est composée n\'est pas annoncée par sa composition');

	}

	public function testThePanelReadsTheCompositionOfItsDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $eProductComposite, , $cDistribution] = $this->composedScene();

		$eProducer = $this->producer($eContract);
		$eContractProduct = $this->contractProduct($eContract, $eProduct);
		$eContractProductComposite = $this->contractProduct($eContract, $eProductComposite);

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		// Le texte de la formule composée, écrit avant qu'elle le soit, ne fait pas repartir d'une date.
		$this->writeDirectly($eDistributionFirst, $eContractProductComposite, 'Carottes et poireaux');

		$eDistributionPanel = $this->panel($eProducer, $eDistributionSecond);

		$this->assertTrue($eDistributionPanel['eDistributionPrevious']->empty(), 'le texte d\'une formule composée fait repartir d\'une date');

		$eContractProductPanel = $eDistributionPanel['cContractProductContent'][$eContractProductComposite['id']];

		$this->assertEquals([$this->ingredientName($eProductComposite)], $eContractProductPanel['product']['cItemIngredient']->makeArray(fn(\selling\Item $eItem) => $eItem['name']), 'le panneau ne lit pas la composition de la date de livraison');
		$this->assertEquals(\product\Product::PRIVATE, $eContractProductPanel['product']['compositionVisibility'], 'le panneau ne lit pas la visibilité de la composition');
		$this->assertTrue($eDistributionPanel['cContractProductContent'][$eContractProduct['id']]->offsetExists('eDistributionContentDraft'), 'la formule simple n\'a pas de brouillon');
		$this->assertFalse($eContractProductPanel->offsetExists('eDistributionContentDraft'), 'la formule composée a un brouillon');

		$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistributionFirst, [
			$eContractProduct['id'] => '1 kg de pommes'
		]));

		$eDistributionPanel = $this->panel($eProducer, $eDistributionSecond);

		$this->assertEquals($eDistributionFirst['id'], $eDistributionPanel['eDistributionPrevious']['id'], 'le contenu de la formule simple ne fait pas repartir de la date d\'avant');
		$this->assertTrue($this->panel($eProducer, $eDistributionFirst)['cContractProductContent'][$eContractProductComposite['id']]['product']['cItemIngredient']->empty(), 'une date sans composition lit celle d\'une autre date');

	}

	public function testAContentPostedForAComposedFormulaRefusesTheGesture(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $eProductComposite, , $cDistribution] = $this->composedScene();

		$eProducer = $this->producer($eContract);
		$eContractProduct = $this->contractProduct($eContract, $eProduct);
		$eContractProductComposite = $this->contractProduct($eContract, $eProductComposite);

		$eDistribution = $this->nth($cDistribution, 0);

		[, $fails] = $this->executePage('amap/index:doContent', $this->input($eProducer, $eDistribution, [
			$eContractProduct['id'] => '1 kg de pommes',
			$eContractProductComposite['id'] => 'Carottes et poireaux'
		]));

		$this->assertEquals('DistributionContent::composition', $fails, 'un contenu posté pour une formule composée ne refuse pas le geste par son nom');
		$this->assertEquals([], $this->contents($eDistribution), 'le geste refusé a écrit');

	}

	public function testTheMemberReadsThePublicCompositionInsteadOfTheText(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , $eProductComposite, $ePoint, $cDistribution] = $this->composedScene();

		$eContractProductComposite = $this->contractProduct($eContract, $eProductComposite);

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$eCustomer = $this->customer($eStructureAmap, 'Noé');
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProductComposite, $ePoint, $cDistribution);

		$this->writeDirectly($eDistributionFirst, $eContractProductComposite, 'Carottes et poireaux');
		$this->writeDirectly($eDistributionSecond, $eContractProductComposite, 'Poireaux seuls');

		$this->assertEquals(['Carottes et poireaux', []], $this->home($eStructureAmap, $eCustomer), 'sans composition, l\'adhérent ne lit pas le texte écrit pour la date');

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistributionFirst))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$this->assertEquals([NULL, []], $this->home($eStructureAmap, $eCustomer), 'une composition cachée laisse lire le texte ou ses lignes');

		$this->publish($eProductComposite);

		$this->assertEquals([NULL, [$this->ingredientName($eProductComposite)]], $this->home($eStructureAmap, $eCustomer), 'l\'adhérent ne lit pas la composition publique à la place du texte');

	}

	public function testTheSheetReadsTheCompositionEvenHidden(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, $eProduct, $eProductComposite, , $cDistribution] = $this->composedScene();

		$eProducer = $this->producer($eContract);
		$eContractProduct = $this->contractProduct($eContract, $eProduct);
		$eContractProductComposite = $this->contractProduct($eContract, $eProductComposite);

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$cContractProductSheet = $this->sheetContent($eProducer, $eDistributionSecond);

		$this->assertEquals([$eContractProductComposite['id']], $cContractProductSheet->getKeys(), 'la feuille porte la formule simple sans contenu, ou pas la formule composée');
		$this->assertEquals([$this->ingredientName($eProductComposite)], $cContractProductSheet[$eContractProductComposite['id']]['product']['cItemIngredient']->makeArray(fn(\selling\Item $eItem) => $eItem['name']), 'la feuille ne lit pas la composition cachée');

		$this->executePage('amap/index:doContent', $this->input($eProducer, $eDistributionFirst, [
			$eContractProduct['id'] => '1 kg de pommes'
		]));

		$cContractProductSheet = $this->sheetContent($eProducer, $eDistributionFirst);

		$this->assertEquals([$eContractProduct['id'], $eContractProductComposite['id']], $cContractProductSheet->getKeys(), 'la feuille ne range pas la formule écrite et la formule composée comme le contrat');
		$this->assertTrue($cContractProductSheet[$eContractProductComposite['id']]['product']['cItemIngredient']->empty(), 'la feuille lit une composition sur une date qui n\'en a pas');
		$this->assertTrue($cContractProductSheet[$eContractProductComposite['id']]['eDistributionContent']->empty(), 'la formule composée porte un contenu qui n\'a pas été écrit');

	}

	public function testTheQuantitiesGestureWritesItsDateOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , , , $cDistribution] = $this->composedScene();

		$eProducer = $this->producer($eContract);

		[$eDistributionFirst, $eDistributionSecond, $eDistributionThird] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		$this->assertEquals([TRUE, TRUE, TRUE], $this->quantities($eProducer, [$eDistributionFirst, $eDistributionSecond, $eDistributionThird]), 'une date neuve ne montre pas les quantités');

		$this->assertEquals([\ViewAction::class, NULL], $this->hideQuantities($eProducer, $eDistributionSecond), 'le geste des quantités est refusé');
		$this->assertEquals([TRUE, FALSE, TRUE], $this->quantities($eProducer, [$eDistributionFirst, $eDistributionSecond, $eDistributionThird]), 'le geste n\'a pas écrit la date visée seule');

		// Une livraison annulée n'est plus une date que le producteur tient.
		DistributionHolder::model()
			->whereProducer($eProducer)
			->whereDistribution($eDistributionThird)
			->update(['status' => DistributionHolder::CANCELED]);

		$this->assertEquals(\NotExistsAction::class, $this->hideQuantities($eProducer, $eDistributionThird)[0], 'le geste sur une date que le producteur ne tient pas ne rend pas 404');
		$this->assertEquals([TRUE], $this->quantities($eProducer, [$eDistributionThird]), 'le geste refusé a écrit');

	}

	public function testTheMemberReadsTheIngredientsWithoutQuantities(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , $eProductComposite, $ePoint, $cDistribution] = $this->composedScene();

		$eProducer = $this->producer($eContract);
		$eContractProductComposite = $this->contractProduct($eContract, $eProductComposite);

		[$eDistributionFirst, $eDistributionSecond, $eDistributionThird] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1), $this->nth($cDistribution, 2)];

		$eCustomer = $this->customer($eStructureAmap, 'Noé');
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProductComposite, $ePoint, $cDistribution);

		$this->publish($eProductComposite);

		// La carte lit la deuxième date, la première de la composition.
		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistributionFirst))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$this->hideByOtherProducer($eStructureAmap, $eProducer, $eDistributionSecond);
		$this->hideQuantities($eProducer, $eDistributionThird);

		$this->assertTrue($this->homeLine($eStructureAmap, $eCustomer)['contentQuantities'], 'le choix d\'un autre producteur ou d\'une autre date cache les quantités');

		$this->hideQuantities($eProducer, $eDistributionSecond);

		$eSubscriptionDistribution = $this->homeLine($eStructureAmap, $eCustomer);

		$this->assertFalse($eSubscriptionDistribution['contentQuantities'], 'la carte montre les quantités que le producteur cache à cette date');
		$this->assertEquals($this->ingredientName($eProductComposite), DistributionContentUi::getMemberContent($eSubscriptionDistribution), 'l\'adhérent ne lit pas les ingrédients seuls');

		$eContractProductPanel = $this->panel($eProducer, $eDistributionSecond)['cContractProductContent'][$eContractProductComposite['id']];

		$this->assertEquals([$this->ingredientName($eProductComposite)], $eContractProductPanel['product']['cItemIngredient']->makeArray(fn(\selling\Item $eItem) => $eItem['name']), 'le panneau ne lit plus la composition cachée sans quantités');
		$this->assertEquals([$this->ingredientName($eProductComposite)], $this->sheetContent($eProducer, $eDistributionSecond)[$eContractProductComposite['id']]['product']['cItemIngredient']->makeArray(fn(\selling\Item $eItem) => $eItem['name']), 'la feuille ne lit plus la composition');

	}

	public function testTheOrderOfAHiddenDateShowsNoQuantities(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , $eProductComposite, $ePoint, $cDistribution] = $this->composedScene();

		$eProducer = $this->producer($eContract);

		[$eDistributionFirst, $eDistributionSecond] = [$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)];

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProductComposite, $ePoint, $cDistribution);
		$this->publish($eProductComposite);
		$this->serve($eContract, $cDistribution, 2);

		$eSale = $this->saleRead($this->salesOn($eDistributionSecond)->first());

		if($this->assertDecorPresent($this->orderQuantities($eSale) === [TRUE], 'la vente de la deuxième date porte une ligne composée qui garde ses ingrédients') === FALSE) {
			return;
		}

		$this->hideByOtherProducer($eStructureAmap, $eProducer, $eDistributionSecond);
		$this->hideQuantities($eProducer, $eDistributionFirst);

		$this->assertEquals([TRUE], $this->orderQuantities($eSale), 'le choix d\'un autre producteur ou d\'une autre date cache les quantités de la commande');

		$this->hideQuantities($eProducer, $eDistributionSecond);

		$this->assertEquals([FALSE], $this->orderQuantities($eSale), 'la commande montre les quantités que le producteur cache à sa date');

	}

	/**
	 * Une composition ne couvre une date que si elle a commencé, n'est pas close, et porte au moins
	 * une ligne : une composition vidée ne donne aucun contenu à lire, et la fiche dirait annoncée une
	 * date que le panneau dit sans composition.
	 */
	public function testACompositionClosedOrEmptyDoesNotCoverTheDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , $eProductComposite, , $cDistribution] = $this->composedScene();

		$eProducer = $this->producer($eContract);
		$eContractProductComposite = $this->contractProduct($eContract, $eProductComposite);

		[$dateFirst, $dateSecond, $dateThird] = [
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, 1)),
			$this->getDeliveryDate($this->nth($cDistribution, 2))
		];

		$cProduct = new \Collection([$eProductComposite]);
		$dates = [$dateFirst, $dateSecond, $dateThird];

		$this->assertEquals([$eProductComposite['id'] => [$dateFirst => FALSE, $dateSecond => TRUE, $dateThird => TRUE]], \selling\SaleLib::getHasIngredientsByDates($cProduct, $dates), 'la composition ne couvre pas les dates à partir de la sienne');

		$eSale = \selling\Sale::model()
			->select('id')
			->whereCompositionOf($eProductComposite)
			->get();

		// Close le jour de la deuxième date, comme `SaleLib::reorderComposition()` la refermerait la
		// veille d'une composition suivante : en poster une seconde par l'API n'éprouverait rien de plus
		// que la borne, et la transaction de la méthode défait l'écriture.
		\selling\Sale::model()->update($eSale, ['compositionEndAt' => $dateSecond]);

		$this->assertEquals([$eProductComposite['id'] => [$dateFirst => FALSE, $dateSecond => TRUE, $dateThird => FALSE]], \selling\SaleLib::getHasIngredientsByDates($cProduct, $dates), 'une composition close couvre encore la date d\'après, ou plus son dernier jour');

		// Une composition sans ligne, état que des compositions de la dev portent : ses lignes sont
		// retirées en direct, la transaction de la méthode les remettant.
		\selling\Item::model()
			->whereSale($eSale)
			->delete();

		$this->assertEquals([$eProductComposite['id'] => [$dateFirst => FALSE, $dateSecond => FALSE, $dateThird => FALSE]], \selling\SaleLib::getHasIngredientsByDates($cProduct, $dates), 'une composition sans ligne couvre la date');
		$this->assertEquals([$eContractProductComposite['id']], $this->held($eProducer, $this->nth($cDistribution, 1))['cContractProductWithoutComposition']->getKeys(), 'la fiche ne dit pas sans composition une date dont la composition est vide');

	}

	/**
	 * Le contrat de `scene()`, sa formule simple, et une formule composée dont la composition vaut à
	 * partir de la deuxième date. Les pages s'éprouvent au nom du producteur, comme
	 * `ContractComposed.t.php`.
	 */
	private function composedScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 3);

		$eProductComposite = $this->composite($eContract, $this->getDeliveryDate($this->nth($cDistribution, 1)));

		$this->connect($this->userProducer);

		return [$eStructureAmap, $eContract, $eProduct, $eProductComposite, $ePoint, $cDistribution];

	}

	private function contractProduct(Contract $eContract, \product\Product $eProduct): ContractProduct {

		return ContractProduct::model()
			->select(['id'])
			->whereContract($eContract)
			->whereProduct($eProduct)
			->get();

	}

	/** Le nom de l'unique ingrédient de la composition, celui que `postComposition()` a posé. */
	private function ingredientName(\product\Product $eProductComposite): string {

		return \selling\Item::model()
			->select(['name'])
			->join(\selling\Sale::model(), 'm1.sale = m2.id')
			->where('m2.compositionOf', $eProductComposite)
			->get()['name'];

	}

	/**
	 * Un texte écrit pour une formule composée : le panneau le refuse, et ce texte n'existe que pour
	 * une formule écrite avant de devenir composée. Le Lib l'écrit sans `build()`, qui ne jugerait
	 * qu'une longueur que le décor choisit.
	 */
	private function writeDirectly(Distribution $eDistribution, ContractProduct $eContractProduct, string $content): void {

		DistributionContentLib::create(new DistributionContent([
			'distribution' => $eDistribution,
			'contractProduct' => $eContractProduct,
			'content' => $content
		]));

	}

	/**
	 * La composition rendue publique, écrite en direct : `CompositeFixtureTest` la monte cachée, et
	 * `build()` ne jugerait que l'appartenance de la valeur à son enum.
	 */
	private function publish(\product\Product $eProduct): void {

		$eProduct['compositionVisibility'] = \product\Product::PUBLIC;

		\product\Product::model()->select(['compositionVisibility'])->update($eProduct);

	}

	/** La formule retirée du contrat par le Lib, avec ses contenus. */
	private function removeLine(ContractProduct $eContractProduct): void {

		ContractProduct::model()
			->select(['contract' => ['status'], 'product' => ['name']])
			->get($eContractProduct);

		ContractProductLib::fillEngaged($eContractProduct['contract']);
		ContractProductLib::delete($eContractProduct);

	}

	private function input(Producer $eProducer, Distribution $eDistribution, array $content): array {

		return [
			'id' => $eProducer['producer']['id'],
			'producer' => $eProducer['id'],
			'distribution' => $eDistribution['id'],
			'content' => $content
		];

	}

	/** Les contenus écrits de la date, indexés par formule. */
	private function contents(Distribution $eDistribution): array {

		$contents = [];

		foreach(DistributionContent::model()->select(['contractProduct', 'content'])->whereDistribution($eDistribution)->getCollection() as $eDistributionContent) {
			$contents[$eDistributionContent['contractProduct']['id']] = $eDistributionContent['content'];
		}

		return $contents;

	}

	/** La date telle que la lecture du pli la prépare. */
	private function held(Producer $eProducer, Distribution $eDistribution): Distribution {

		$action = $this->executePageAction('amap/index:heldDeck', $this->input($eProducer, $eDistribution, []), 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistribution;

	}

	/** La date telle que la lecture du panneau la prépare. */
	private function panel(Producer $eProducer, Distribution $eDistribution): Distribution {

		$action = $this->executePageAction('amap/index:content', $this->input($eProducer, $eDistribution, []), 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistribution;

	}

	/**
	 * Ce que la carte de l'adhérent lit pour sa formule à sa prochaine date : le texte écrit, et les
	 * noms des lignes de la composition.
	 */
	private function home(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): array {

		$cSubscription = SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer);

		$eSubscriptionDistribution = SubscriptionDistributionLib::getHome($cSubscription, NULL)['cSubscriptionDistribution']->first();

		return [
			$eSubscriptionDistribution['eDistributionContent']->empty() ? NULL : $eSubscriptionDistribution['eDistributionContent']['content'],
			$eSubscriptionDistribution['subscription']['product']['cItemIngredient']->makeArray(fn(\selling\Item $eItem) => $eItem['name'])
		];

	}

	/** Le geste « Non » de l'interrupteur des quantités du panneau. */
	private function hideQuantities(Producer $eProducer, Distribution $eDistribution): array {

		return $this->executePage('amap/index:doUpdateContentQuantities', [
			'id' => $eProducer['producer']['id'],
			'producer' => $eProducer['id'],
			'distribution' => $eDistribution['id'],
			'contentQuantities' => 0
		]);

	}

	/** Le choix des quantités du producteur à chacune de ces dates, dans leur ordre. */
	private function quantities(Producer $eProducer, array $distributions): array {

		return array_map(fn(Distribution $eDistribution) => DistributionHolder::model()
			->select(['contentQuantities'])
			->whereProducer($eProducer)
			->whereDistribution($eDistribution)
			->get()['contentQuantities'], $distributions);

	}

	/**
	 * Un autre producteur de la même AMAP, qui livre cette date en cachant ses quantités : posé en
	 * direct, la structure de l'AMAP tenant lieu de la sienne, puisque seul son choix compte ici.
	 */
	private function hideByOtherProducer(\structure\Structure $eStructureAmap, Producer $eProducer, Distribution $eDistribution): void {

		$eProducerOther = new Producer([
			'amap' => $eStructureAmap,
			'producer' => $eStructureAmap,
			'user' => Producer::model()->select(['user'])->whereId($eProducer['id'])->get()['user']
		]);

		Producer::model()->insert($eProducerOther);

		$eDistributionHolderOther = new DistributionHolder([
			'distribution' => $eDistribution,
			'producer' => $eProducerOther,
			'contentQuantities' => FALSE
		]);

		DistributionHolder::model()->insert($eDistributionHolderOther);

	}

	/** La ligne de la carte de l'adhérent à sa prochaine date, telle que la carte et l'e-mail la lisent. */
	private function homeLine(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): SubscriptionDistribution {

		$cSubscription = SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer);

		return SubscriptionDistributionLib::getHome($cSubscription, NULL)['cSubscriptionDistribution']->first();

	}

	/**
	 * Ce que le détail de la commande, côté adhérent, lit de chaque ligne composée qui garde ses
	 * ingrédients : montre-t-il leurs quantités. Lu comme `/commande/{id}` et `/local/commande/{id}`.
	 */
	private function orderQuantities(\selling\Sale $eSale): array {

		$cItem = \selling\ItemLib::getBySale($eSale, withIngredients: TRUE, public: TRUE);

		DistributionHolderLib::fillCompositionQuantitiesBySale($eSale, $cItem);

		return array_values($cItem->find(fn(\selling\Item $eItem) => $eItem['composition']->notEmpty())->makeArray(fn(\selling\Item $eItem) => $eItem['compositionQuantities']));

	}

	/** Les formules que la feuille lit dans le bloc du producteur. */
	private function sheetContent(Producer $eProducer, Distribution $eDistribution): \Collection {

		$eDistributionSheet = DistributionLib::getById($eDistribution['id']);
		$cProducer = new \Collection([$eProducer['id'] => $eProducer]);

		DistributionContentLib::fillSheet($eDistributionSheet, $cProducer);

		return $eProducer['cContractProductContent'];

	}

}
?>
