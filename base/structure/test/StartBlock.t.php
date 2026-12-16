<?php
namespace structure;

/**
 * Le bloc « À essayer » de l'accueil (`structure-start`) : les entrées du catalogue de la page
 * d'arrivée que la ferme n'a jamais essayées, et rien quand elle les a toutes essayées.
 *
 * Monté sur F1. Les drapeaux de `structureFeature`, `hasCultivations` que lit le décompte compris,
 * se posent sur la ligne que `Structure::conf()` garde en
 * mémoire, sans écrire en base. La planification se lit sur la porte de saison, posée de même dans la
 * mémoire de `Structure::acceptSeasonPlanned()`. Seul le test du drapeau du site écrit un site, dans
 * la transaction.
 *
 * Lancement : dev/test package=structure file=StartBlock
 */
class StartBlockTest extends \dev\TransactionTest {

	const STRUCTURE = FixtureLib::F1;

	/** Les critères que le bloc lit, par entrée du catalogue : un drapeau, ou la porte de saison. */
	const array FLAGS = [
		'shop' => 'hasShops',
		'invoice' => 'hasInvoices',
		'pdp' => 'hasPdp',
		'market' => 'hasMarket',
		'accounting' => 'hasAccounting',
		'planning' => self::SEASON_PLANNED,
		'quotation' => 'hasQuotation',
		'website' => 'hasWebsite',
	];

	/** La porte de saison, que `setFlags()` pose comme un drapeau. */
	const string SEASON_PLANNED = 'seasonPlanned';

	protected Structure $eStructure;

	private array $appsInitial = [];

	private array $observersInitial = [];

	private array $packagesInitial = [];

	private \Closure $forumOpenInitial;

	private bool $forumPromotedInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new StructureModel();
	}

	public function init(): void {

		$this->eStructure = StructureLib::getById(self::STRUCTURE);

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.self::STRUCTURE.' introuvable : monte le décor par dev/test package=structure file=Fixture');
		}

	}

	public function setUp(): void {

		parent::setUp();

		$this->eStructure = StructureLib::getById(self::STRUCTURE);
		$this->setFlags([]);

		$this->appsInitial = \Lime::getApps();
		$this->observersInitial = \Package::getObservers();
		$this->packagesInitial = \Package::getList();
		$this->forumOpenInitial = \main\MainSetting::$forumOpen;
		$this->forumPromotedInitial = \main\MainSetting::$forumPromoted;

	}

	public function tearDown(): void {

		\Lime::setApps($this->appsInitial);
		\Package::setObservers($this->observersInitial);
		\Package::setList($this->packagesInitial);
		\main\MainSetting::$forumOpen = $this->forumOpenInitial;
		\main\MainSetting::$forumPromoted = $this->forumPromotedInitial;
		$this->getSeasonCache()->setValue(NULL, []);
		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	/**
	 * Chaque entrée est proposée tant que son critère est éteint, et disparaît quand il s'allume. Les
	 * autres restent : un critère ne parle que de son entrée.
	 */
	public function testEachFlagRemovesOnlyItsEntry(): void {

		$all = $this->getRemaining($this->eStructure);

		foreach(self::FLAGS as $name => $flag) {

			$this->setFlags([$flag]);

			$this->assertEquals(array_values(array_diff($all, [$name])), $this->getRemaining($this->eStructure), $flag.' allumé : seule l\'entrée '.$name.' n\'est plus proposée');

		}

	}

	/**
	 * Une structure qui a planifié autrefois, sans série depuis la saison précédente, perd ses pièces de
	 * production sur l'accueil, et l'invitation à planifier revient à leur place (L128, P2).
	 */
	public function testOldSeriesBringThePlanningBack(): void {

		$this->setFlags([]);
		$this->eStructure->conf(Feature::class)['hasCultivations'] = TRUE;

		$values = DashboardLib::load('structure-start', $this->eStructure);

		$this->assertTrue(in_array('planning', $values['remaining'], TRUE), 'des séries anciennes, la porte fermée : la planification est proposée');

		$this->setFlags([self::SEASON_PLANNED]);

		$this->assertFalse(in_array('planning', $this->getRemaining($this->eStructure), TRUE), 'une série cette saison : elle ne l\'est plus');

	}

	/**
	 * Une production désactivée ne se repropose pas sur l'accueil : la carte rouvrirait un univers que la
	 * structure a fermé (L67, relevé sur 5522). Les autres entrées restent.
	 */
	public function testADisabledProductionIsNotProposed(): void {

		$this->eStructure->conf(Feature::class)['production'] = FALSE;

		$remaining = $this->getRemaining($this->eStructure);

		$this->assertFalse(in_array('planning', $remaining, TRUE), 'production désactivée : la planification n\'est plus proposée');
		$this->assertTrue(in_array('website', $remaining, TRUE), 'le site reste proposé');

	}

	/**
	 * L'attendu se lit dans le catalogue de la page d'arrivée : une entrée qui y entre sans critère dans
	 * `DashboardLib::getStart()` ne serait jamais proposée, et c'est ici que ça se voit.
	 */
	public function testEverythingOffProposesTheCatalogue(): void {

		$remaining = $this->getRemaining($this->eStructure);

		$expected = [];

		foreach(new StructureUi()->getStartedFeatures($this->eStructure) as $feature) {

			if($feature['display'] ?? TRUE) {
				$expected[] = $feature['name'];
			}

		}

		$this->assertEquals($expected, $remaining, 'rien d\'essayé : tout le catalogue, dans son ordre');

	}

	/**
	 * Sans commercialisation/, comme dans la version publique, la boutique, les factures et la caisse
	 * mèneraient à des écrans absents : le catalogue ne les montre pas, et le bloc les tient pour
	 * essayées.
	 */
	public function testWithoutCommercialisationTheSellingEntriesLeave(): void {

		\Lime::setApps(array_values(array_diff($this->appsInitial, ['commercialisation'])));

		$remaining = $this->getRemaining($this->eStructure);

		foreach(['shop', 'invoice', 'market'] as $name) {
			$this->assertFalse(in_array($name, $remaining, TRUE), $name.' : pas proposé sans commercialisation/');
		}

		$this->assertTrue(in_array('website', $remaining, TRUE), 'le site reste proposé');

		$displayed = [];

		foreach(new StructureUi()->getStartedFeatures($this->eStructure) as $feature) {
			if($feature['display'] ?? TRUE) {
				$displayed[] = $feature['name'];
			}
		}

		$this->assertEquals([], array_intersect(['shop', 'invoice', 'market'], $displayed), 'la page d\'arrivée ne les montre pas non plus');

	}

	/**
	 * La page d'arrivée sans commercialisation/ : les invitations d'AMAP ne sont pas demandées, la page
	 * se rend sans les classes de l'AMAP, et « Passer cette étape » ne mène pas aux ventes.
	 */
	public function testWithoutCommercialisationTheStartPageStandsAlone(): void {

		\Lime::setApps(array_values(array_diff($this->appsInitial, ['commercialisation'])));

		$observers = \Package::getObservers();
		unset($observers['lib']['structure']['loadStart']);
		\Package::setObservers($observers);

		StructureLib::loadStart($this->eStructure, NULL);

		$this->assertFalse($this->eStructure->offsetExists('cInvite'), 'aucune invitation n\'est demandée à l\'AMAP');

		$this->eStructure['hasCrop'] = $this->eStructure->hasCropProduction();

		$html = new StructureUi()->getStarted($this->eStructure);

		$this->assertTrue(str_contains($html, 'href="'.StructureUi::url($this->eStructure).'"'), '« Passer cette étape » mène à l\'accueil');
		$this->assertFalse(str_contains($html, 'href="'.StructureUi::urlSellingSales($this->eStructure).'"'), 'et non aux ventes');
		// L'adresse écrite en clair : ce test est publié, et la copie publique n'emporte pas les classes de l'AMAP.
		$this->assertFalse(str_contains($html, 'href="/amap/'), 'ni à une AMAP à rejoindre');

	}

	/** Créer un site pose son drapeau d'usage, et l'entrée du site n'est plus proposée. */
	public function testCreatingAWebsiteSetsItsFlag(): void {

		$this->createWebsite();

		$eFeature = Feature::model()
			->select('hasWebsite')
			->whereStructure($this->eStructure)
			->get();

		$this->assertTrue($eFeature['hasWebsite'], 'un site créé : le drapeau est posé en base');
		$this->assertFalse(in_array('website', $this->getRemaining($this->eStructure), TRUE), 'et l\'entrée du site n\'est plus proposée');

	}

	/** Une structure n'a qu'un site : supprimé, elle redevient une structure qui n'en a jamais fait. */
	public function testDeletingAWebsiteClearsItsFlag(): void {

		\website\WebsiteLib::delete($this->createWebsite());

		$eFeature = Feature::model()
			->select('hasWebsite')
			->whereStructure($this->eStructure)
			->get();

		$this->assertFalse($eFeature['hasWebsite'], 'un site supprimé : le drapeau est éteint en base');
		$this->assertTrue(in_array('website', $this->getRemaining($this->eStructure), TRUE), 'et l\'entrée du site est de nouveau proposée');

	}

	/**
	 * Une production désactivée ferme l'entrée de la planification, même chez qui a planifié : la case
	 * cochée de l'accueil du compte rouvrirait un univers que la structure a fermé.
	 */
	public function testAClosedProductionClosesItsEntry(): void {

		$this->setFlags(['hasCultivations']);
		$this->eStructure->conf(Feature::class)['production'] = FALSE;

		$this->assertTrue($this->eStructure->getStartedFeaturesUsed()['planning'], 'la planification reste comptée comme apprise');
		$this->assertFalse($this->eStructure->getStartedFeaturesOpenable()['planning'], 'mais son entrée ne s\'ouvre plus');
		$this->assertFalse(in_array('planning', $this->getRemaining($this->eStructure), TRUE), 'et le tableau de bord ne la propose pas');

	}

	/** Tout essayé, le bloc n'a rien à dire et disparaît. */
	public function testEverythingTriedSaysNothing(): void {

		$this->setFlags(array_values(self::FLAGS));

		$this->assertEquals(NULL, DashboardLib::load('structure-start', $this->eStructure));

	}

	/**
	 * Le catalogue est celui d'une ferme ou d'une boutique : la déclaration du bloc le refuse à un groupe
	 * et à une AMAP, et le panneau de personnalisation ne le leur propose donc pas.
	 */
	public function testOnlyAProducerOrAShopGetsTheCatalogue(): void {

		$this->assertEquals('assertStartedFeatures', DashboardLib::getBlocks()['structure-start']['right'], 'le droit du bloc est celui que ce test éprouve');

		$this->assertTrue($this->eStructure->acceptStartedFeatures(), 'une ferme');
		$this->assertFalse(StructureLib::getById(FixtureLib::G3)->acceptStartedFeatures(), 'un groupe');
		$this->assertFalse(StructureLib::getById(FixtureLib::A1)->acceptStartedFeatures(), 'une AMAP');
		$this->assertTrue(StructureLib::getById(FixtureLib::B1)->acceptStartedFeatures(), 'une boutique');

	}

	/**
	 * Une boutique ne reçoit que les entrées des univers qu'elle peut ouvrir : ni la production, ni les
	 * relevés de prix, qui mèneraient à un écran qui la refuse.
	 */
	public function testAShopIsOfferedOnlyItsUniverses(): void {

		$remaining = $this->getRemaining(StructureLib::getById(FixtureLib::B1));

		$this->assertFalse(in_array('planning', $remaining, TRUE), 'pas de planification des cultures');
		$this->assertFalse(in_array('quotation', $remaining, TRUE), 'pas de relevés de prix');

	}

	/**
	 * La bienvenue et le champ de saisie du tableau de bord se décident sur ce compte : nul tant que la
	 * structure n'utilise rien, il quitte zéro au premier usage, une série un jour créée comprise
	 * (retours du 31/10/2026).
	 */
	public function testTheWelcomeLastsUntilTheFirstUse(): void {

		$this->assertEquals(0, $this->eStructure->countStartedFeatures(), 'rien d\'utilisé : la bienvenue');

		$this->setFlags(['hasInvoices']);
		$this->assertEquals(1, $this->eStructure->countStartedFeatures(), 'une facture : plus de bienvenue');

		$this->setFlags([]);
		$this->eStructure->conf(Feature::class)['hasCultivations'] = TRUE;
		$this->assertEquals(1, $this->eStructure->countStartedFeatures(), 'une série ancienne : plus de bienvenue');

	}

	/**
	 * Le décompte lit les drapeaux d'usage : la planification s'y compte par une série un jour créée,
	 * et non par la porte de saison, qui ne décide que du retour de sa carte.
	 */
	public function testTheCountReadsTheUsageFlags(): void {

		$this->assertEquals(0, $this->eStructure->countStartedFeatures(), 'rien d\'utilisé');

		$this->setFlags([self::SEASON_PLANNED]);
		$this->assertEquals(0, $this->eStructure->countStartedFeatures(), 'la porte de saison seule ne compte pas');

		$this->setFlags(['hasShops', 'hasWebsite', 'hasCultivations']);
		$this->assertEquals(3, $this->eStructure->countStartedFeatures(), 'une boutique, un site et une série un jour créée');

	}

	/**
	 * L'usage se dit pour chaque entrée du catalogue, que l'accueil lit par son nom. La version publique
	 * retire des entrées du catalogue, jamais de l'usage.
	 */
	public function testTheUsageCoversTheCatalogue(): void {

		$names = array_column(new StructureUi()->getStartedFeatures($this->eStructure), 'name');

		$this->assertEquals([], array_values(array_diff($names, array_keys($this->eStructure->getStartedFeaturesUsed()))), 'chaque entrée du catalogue a son usage');

	}

	/**
	 * L'accueil du compte propose « À essayer » sous trois entrées utilisées, et plus à partir de trois
	 * (`StructureSetting::START_HOME_LIMIT`).
	 */
	public function testTheHomeStopsProposingAtThree(): void {

		$this->setFlags(['hasInvoices', 'hasQuotation']);
		$this->assertTrue($this->eStructure->acceptStartedFeaturesHome(), 'deux entrées utilisées : l\'accueil propose');

		$this->setFlags(['hasInvoices', 'hasQuotation', 'hasMarket']);
		$this->assertFalse($this->eStructure->acceptStartedFeaturesHome(), 'trois : il ne propose plus');
		$this->assertTrue(DashboardLib::load('structure-start', $this->eStructure) !== NULL, 'et le bloc du tableau de bord propose toujours');

	}

	/** « À essayer » est un geste de qui gère la structure : un observateur n'a rien. */
	public function testOnlyAManagerGetsTheCatalogue(): void {

		\user\ConnectionLib::setOnline($this->getUser('decor.f1.admin'));
		$this->assertTrue($this->eStructure->assertStartedFeatures(), 'l\'administrateur');

		\user\ConnectionLib::setOnline($this->getUser('decor.f1.observateur'));
		$this->assertFalse($this->eStructure->assertStartedFeatures(), 'l\'observateur');

	}

	/** Un seul atelier de culture met le plan de culture en tête de « Par quoi démarrer », un élevage seul non. */
	public function testACropMakesThePlanComeFirst(): void {

		$productions = fn(array $fqns) => new Structure(['cProduction' => new \Collection(array_map(fn(string $fqn) => new Production(['fqn' => $fqn]), $fqns))]);

		$this->assertTrue($productions(['bovin', 'maraichage'])->hasCropProduction(), 'un élevage et un maraîchage');
		$this->assertFalse($productions(['bovin'])->hasCropProduction(), 'un élevage seul');
		$this->assertFalse($productions([])->hasCropProduction(), 'aucun atelier');

		$this->eStructure['hasCrop'] = TRUE;
		$this->assertEquals('planning', array_column(new StructureUi()->getStartedFeaturesInPage($this->eStructure), 'name')[0], 'qui cultive voit le plan de culture en tête');

		$this->eStructure['hasCrop'] = FALSE;
		$this->assertEquals(array_column(new StructureUi()->getStartedFeatures($this->eStructure), 'name'), array_column(new StructureUi()->getStartedFeaturesInPage($this->eStructure), 'name'), 'les autres gardent l\'ordre de l\'accueil');

	}

	/**
	 * La carte de la communauté, au socle de l'affiche de la page d'arrivée, suit la communauté promue au compte que
	 * `loadStart()` lit : ouverte et promue, elle mène à son accueil ; fermée, ou ouverte sans être promue comme en
	 * production jusqu'à l'ouverture de la Discussion, elle n'est pas rendue. Sans le package forum, absent de la copie
	 * publique, la communauté est fermée à tous.
	 */
	public function testTheCommunityCardFollowsTheCommunity(): void {

		\user\ConnectionLib::setOnline($this->getAuthor());
		\main\MainSetting::$forumOpen = fn(\user\User $eUser): bool => TRUE;
		\main\MainSetting::$forumPromoted = TRUE;

		StructureLib::loadStart($this->eStructure, NULL);

		if(StructureSetting::hasForumPackage() === FALSE) {
			$this->assertFalse($this->eStructure['hasCommunity'], 'sans le package forum, la communauté est fermée');
			return;
		}

		$this->assertTrue($this->eStructure['hasCommunity'], 'la communauté ouverte au compte');
		$this->assertTrue(in_array(\main\ForumUi::url('home'), array_column(new StructureUi()->getStartedLinks($this->eStructure), 4), TRUE), 'une carte mène à son accueil');

		\main\MainSetting::$forumPromoted = FALSE;

		StructureLib::loadStart($this->eStructure, NULL);

		$this->assertFalse($this->eStructure['hasCommunity'], 'la communauté ouverte sans être promue');
		$this->assertFalse(in_array(\main\ForumUi::url('home'), array_column(new StructureUi()->getStartedLinks($this->eStructure), 4), TRUE), 'aucune carte ne mène à la communauté qui ne se promeut pas');

		\main\MainSetting::$forumPromoted = TRUE;
		\main\MainSetting::$forumOpen = fn(\user\User $eUser): bool => FALSE;

		StructureLib::loadStart($this->eStructure, NULL);

		$this->assertFalse($this->eStructure['hasCommunity'], 'la communauté fermée au compte');
		$this->assertFalse(in_array(\main\ForumUi::url('home'), array_column(new StructureUi()->getStartedLinks($this->eStructure), 4), TRUE), 'aucune carte n\'y mène');

	}

	/**
	 * Sans le package des aides, absent de la copie publique, l'affiche n'a pas de carte des aides : communauté fermée,
	 * son socle est vide.
	 */
	public function testWithoutTheAidPackageNoAidCard(): void {

		\user\ConnectionLib::setOnline($this->getAuthor());
		\main\MainSetting::$forumOpen = fn(\user\User $eUser): bool => FALSE;
		\Package::setList(array_diff_key($this->packagesInitial, ['aid' => TRUE]));

		StructureLib::loadStart($this->eStructure, NULL);

		$this->assertEquals([], new StructureUi()->getStartedLinks($this->eStructure), 'aucune carte au socle');

	}

	/** Les entrées restantes, vides quand le bloc n'a rien à dire. */
	private function getRemaining(Structure $eStructure): array {

		$values = DashboardLib::load('structure-start', $eStructure);

		return ($values === NULL) ? [] : $values['remaining'];

	}

	private function createWebsite(): \website\Website {

		$eWebsite = new \website\Website([
			'structure' => $this->eStructure,
			'eWebsiteDomain' => new \reference\WebsiteDomain(['structure' => $this->eStructure])
		]);

		$fw = new \FailWatch();

		$eWebsite['eWebsiteDomain']->build(\reference\WebsiteDomainLib::getPropertiesCreate(), ['internalDomain' => 'zzstart'.uniqid()]);
		$eWebsite->build(\website\WebsiteLib::getPropertiesCreate(), [
			'name' => 'zzStart site'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('site refusé : '.json_encode($fw->get())));

		\website\WebsiteLib::create($eWebsite);

		return $eWebsite;

	}

	/**
	 * Pose les critères nommés, éteint les autres : les drapeaux sur la ligne de fonctionnalités en
	 * mémoire, la porte de saison dans la mémoire de `Structure::acceptSeasonPlanned()`.
	 */
	private function setFlags(array $flags): void {

		foreach([...self::FLAGS, 'hasCultivations'] as $flag) {

			if($flag === self::SEASON_PLANNED) {
				$this->getSeasonCache()->setValue(NULL, [$this->eStructure['id'] => in_array($flag, $flags, TRUE)]);
			} else {
				$this->eStructure->conf(Feature::class)[$flag] = in_array($flag, $flags, TRUE);
			}

		}

	}

	// Le compte entier, dont l'adresse : `loadStart()` cherche les invitations d'AMAP qui l'attendent.
	private function getAuthor(): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(FixtureLib::AUTHOR)
			->get();

	}

	private function getUser(string $local): \user\User {

		return \user\User::model()
			->select('id')
			->whereEmail($local.'@example.org')
			->get();

	}

	private function getSeasonCache(): \ReflectionProperty {
		return new \ReflectionProperty(Structure::class, 'seasonPlanned');
	}

}
?>
