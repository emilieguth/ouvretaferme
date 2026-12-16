<?php
namespace amap;

/**
 * Les sept onglets de Mon espace (chantier mon-espace-onglets, L2) : quelles pages l'adhérent a, sous
 * quelle fonction de l'AMAP, et où mènent les adresses qu'il tenait d'avant.
 *
 * Ce qui s'y prouve :
 * 1. toutes fonctions allumées, l'adhérent a sept onglets dans l'ordre : Tableau de bord, Distributions,
 *    Contrats, Règlements, Permanences, Adhésion, Découvrir, et la rangée de tête comme la feuille du
 *    téléphone lisent leurs adresses et leurs noms au même endroit ;
 * 2. chaque fonction éteinte une à une retire son onglet, ou rien : les permanences retirent Permanences,
 *    la cotisation et la charte retirent Adhésion ensemble seulement, la boutique et le formulaire ne
 *    retirent rien ;
 * 3. le retiré n'a que le tableau de bord, et chaque autre onglet l'y ramène ;
 * 4. un bouton d'e-mail d'une date (`?date=`) mène à l'onglet Distributions, la charte mène l'adhérent
 *    à l'onglet Adhésion, et l'onglet Adhésion n'existe pas dans une AMAP sans cotisation ni charte.
 * 5. l'onglet Adhésion d'une AMAP sans cotisation s'appelle « Charte », dans la rangée de tête comme dans la
 *    feuille du téléphone.
 *
 * Décor : `SubscriptionFixtureTest`, une souscription signée au nom d'une adhérente reliée au compte
 * salarié du décor. Les fonctions de l'AMAP se règlent sans l'interrupteur, que `ConfigurationTest` éprouve.
 *
 * Lancement : dev/test package=amap file=SpaceTabs
 */
class SpaceTabsTest extends SubscriptionFixtureTest {

	const ALL = ['home', 'distribution', 'contract', 'payment', 'duty', 'membership', 'discover'];

	const CHARTER = '<p>Chaque foyer tient deux permanences par an.</p>';

	public function testEveryFeatureOnGivesSevenTabs(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap] = $this->memberScene();

		$this->features($eStructureAmap, ['duties', 'remind', 'membership', 'form', 'charter', 'shop'], self::CHARTER);

		$this->connect($this->userEmployee);

		$pages = CustomerLib::getSpace($eStructureAmap);

		$this->assertEquals(self::ALL, $pages, 'les sept onglets ne sont pas tous là, ou pas dans l\'ordre');

		$tabs = HomeUi::getTabs($eStructureAmap, $pages, 'contract');

		foreach($pages as $page) {
			$this->assertTrue(str_contains($tabs, '<a href="'.HomeUi::urlSpace($eStructureAmap, $page).'" class="tab-item'.($page === 'contract' ? ' selected' : '').'">'.HomeUi::getSpaceLabel($page).'</a>'), $page.' : l\'onglet de tête ne porte pas son adresse et son nom');
		}

		$this->assertEquals(['Tableau de bord', 'Distributions', 'Contrats', 'Règlements', 'Permanences', 'Adhésion', 'Découvrir'], array_map(fn(string $page) => HomeUi::getSpaceLabel($page), $pages), 'un onglet ne porte pas le nom validé');
		$this->assertEquals('/amap/'.$eStructureAmap['id'].'/distribution', HomeUi::urlSpace($eStructureAmap, 'distribution'), 'Distributions ne reprend pas l\'adresse déjà en service');

		// La feuille du téléphone lit les mêmes adresses et les mêmes noms.
		$sheet = new \structure\StructureAmapUi()->getGroupTabs($eStructureAmap, ['amap-space' => $pages, 'amap-referent-space' => []])['amap-space']['pages'];

		foreach($pages as $page) {
			$this->assertEquals([HomeUi::urlSpace($eStructureAmap, $page), HomeUi::getSpaceLabel($page)], [$sheet[$page]['href'], $sheet[$page]['label']], $page.' : la feuille du téléphone ne dit pas la même chose que la rangée de tête');
		}

		// Chaque onglet s'ouvre à l'adhérente.
		foreach($pages as $page) {

			$action = $this->executePageAction(ltrim(HomeUi::urlSpace($eStructureAmap, $page), '/'), [], 'GET');

			$this->assertEquals(\AmapAction::class, $action === NULL ? NULL : get_class($action), $page.' : l\'onglet ne s\'ouvre pas à l\'adhérente');

		}

	}

	public function testEachFeatureOffRemovesItsTabOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap] = $this->memberScene();

		$all = ['duties', 'remind', 'membership', 'form', 'charter', 'shop'];

		foreach([
			'permanences éteintes' => [array_diff($all, ['duties']), self::CHARTER, array_values(array_diff(self::ALL, ['duty']))],
			'cotisation éteinte, charte allumée' => [array_diff($all, ['membership']), self::CHARTER, self::ALL],
			'charte éteinte, cotisation allumée' => [array_diff($all, ['charter']), self::CHARTER, self::ALL],
			'charte allumée sans texte, cotisation éteinte' => [array_diff($all, ['membership']), NULL, array_values(array_diff(self::ALL, ['membership']))],
			'cotisation et charte éteintes' => [array_diff($all, ['membership', 'charter']), self::CHARTER, array_values(array_diff(self::ALL, ['membership']))],
			'boutique et formulaire éteints' => [array_diff($all, ['shop', 'form']), self::CHARTER, self::ALL],
			'rappels éteints' => [array_diff($all, ['remind']), self::CHARTER, self::ALL],
		] as $case => [$features, $charter, $expected]) {

			$this->connect(self::USER);
			$this->features($eStructureAmap, array_values($features), $charter);

			$this->connect($this->userEmployee);

			$this->assertEquals($expected, CustomerLib::getSpace($eStructureAmap), $case.' : les onglets ne suivent pas les fonctions de l\'AMAP');

			// Sans l'onglet, son adresse n'existe pas.
			$action = $this->executePageAction('amap/'.$eStructureAmap['id'].'/adhesion', [], 'GET');

			$this->assertEquals(in_array('membership', $expected, TRUE) ? \AmapAction::class : \NotExistsAction::class, $action === NULL ? NULL : get_class($action), $case.' : l\'adresse de l\'onglet Adhésion');

		}

	}

	/**
	 * Point 5. L'onglet Adhésion d'une AMAP sans cotisation ne porte que la charte et en prend le nom, dans la rangée de
	 * tête comme dans la feuille du téléphone ; avec la cotisation, il reste « Adhésion ».
	 */
	public function testTheMembershipTabIsCalledCharterWithoutFee(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap] = $this->memberScene();

		$this->assertTrue(HomeUi::getSpaceLabel('membership', TRUE) !== HomeUi::getSpaceLabel('membership', FALSE), 'témoin : l\'onglet a le même nom avec et sans cotisation');

		foreach([
			'cotisation allumée' => [['duties', 'membership', 'charter'], TRUE],
			'cotisation éteinte' => [['duties', 'charter'], FALSE],
		] as $case => [$features, $fee]) {

			$this->connect(self::USER);
			$this->features($eStructureAmap, $features, self::CHARTER);

			$this->connect($this->userEmployee);

			$pages = CustomerLib::getSpace($eStructureAmap);
			$label = HomeUi::getSpaceLabel('membership', $fee);

			$tabs = HomeUi::getTabs($eStructureAmap, $pages, 'membership');

			$this->assertTrue(str_contains($tabs, '<a href="'.HomeUi::urlSpace($eStructureAmap, 'membership').'" class="tab-item selected">'.$label.'</a>'), $case.' : l\'onglet de tête ne porte pas son nom');

			$sheet = new \structure\StructureAmapUi()->getGroupTabs($eStructureAmap, ['amap-space' => $pages, 'amap-referent-space' => []])['amap-space']['pages'];

			$this->assertEquals($label, $sheet['membership']['label'], $case.' : la feuille du téléphone ne porte pas le nom de l\'onglet');

		}

	}

	public function testTheRetiredMemberKeepsOnlyTheDashboard(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eCustomer, $eSubscription] = $this->memberScene();

		$this->features($eStructureAmap, ['duties', 'remind', 'membership', 'form', 'charter', 'shop'], self::CHARTER);

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0, 'leave' => [$eSubscription['id'] => CustomerLib::LEAVE_CANCEL]]);

		$this->assertEquals(\ReloadAction::class, $action === NULL ? NULL : get_class($action), 'témoin : le bureau ne retire pas l\'adhérente');

		$this->connect($this->userEmployee);

		$this->assertEquals(['home'], CustomerLib::getSpace($eStructureAmap), 'le retiré garde d\'autres onglets que le tableau de bord');

		foreach(array_diff(self::ALL, ['home', 'duty']) as $page) {

			$action = $this->executePageAction(ltrim(HomeUi::urlSpace($eStructureAmap, $page), '/'), [], 'GET');

			$this->assertEquals(
				[\RedirectAction::class, HomeUi::url($eStructureAmap)],
				[$action === NULL ? NULL : get_class($action), $action instanceof \RedirectAction ? new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action) : NULL],
				$page.' : l\'onglet ne ramène pas le retiré au tableau de bord'
			);

		}

		// Une date d'un e-mail ne le fait pas tourner entre le tableau de bord et l'onglet Distributions.
		$action = $this->executePageAction('amap/'.$eStructureAmap['id'], ['date' => $this->day(7)], 'GET');

		$this->assertEquals(\AmapAction::class, $action === NULL ? NULL : get_class($action), 'le tableau de bord du retiré ne s\'ouvre pas sous une date');

	}

	public function testOldAddressesLeadToTheirTab(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap] = $this->memberScene();

		$this->features($eStructureAmap, ['duties', 'remind', 'membership', 'form', 'charter', 'shop'], self::CHARTER);

		$this->connect($this->userEmployee);

		$date = $this->day(7);

		$this->assertEquals(
			[\RedirectAction::class, '/amap/'.$eStructureAmap['id'].'/distribution?date='.$date],
			$this->redirectTo('amap/'.$eStructureAmap['id'], ['date' => $date]),
			'le bouton d\'un e-mail déjà parti ne mène pas à la distribution de sa date'
		);

		$this->assertEquals(
			[\RedirectAction::class, HomeUi::urlSpace($eStructureAmap, 'membership')],
			$this->redirectTo('amap/'.$eStructureAmap['id'].'/charte', []),
			'la charte ne mène pas l\'adhérente à l\'onglet Adhésion'
		);

		$this->assertEquals('/amap/'.$eStructureAmap['id'].'/contrats?success='.urlencode('Subscription::created'), SubscriptionUi::urlContracts($eStructureAmap, 'Subscription::created'), 'le retour d\'une souscription ne mène pas à l\'onglet Contrats');

		// Un visiteur lit toujours la charte, sans espace.
		\user\ConnectionLib::setOnline(new \user\User());
		$this->forgetSeed();

		$action = $this->executePageAction('amap/'.$eStructureAmap['id'].'/charte', [], 'GET');

		$this->assertEquals(\AmapAction::class, $action === NULL ? NULL : get_class($action), 'la charte ne se lit plus sans connexion');

	}

	/**
	 * Une flèche de l'onglet Distributions change de date sans recharger l'onglet, comme sur l'accueil d'avant
	 * l'onglet : elle porte l'origine que la page lit, et la page ne rend alors que les voisines et le deck. Sans
	 * cette origine, la même adresse rend l'onglet entier, ouvert dans un nouvel onglet ou rechargé.
	 */
	public function testAnArrowChangesTheDateWithoutReload(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap] = $this->memberScene();

		$this->connect($this->userEmployee);

		$path = ltrim(HomeUi::urlDistribution($eStructureAmap), '/');
		$date = $this->day(7);

		$data = $this->viewData($path);

		$this->assertTrue($data->eDistributionHome['eDistributionNext']->notEmpty(), 'témoin : la première distribution n\'a pas de suivante');

		$next = $data->eDistributionHome['eDistributionNext']['shopDate']['deliveryDate'];
		$neighbours = new HomeUi()->getDistributionNeighbours($data->eStructure, $data->eDistributionHome);
		$url = HomeUi::urlDistribution($eStructureAmap, $next);

		$this->assertTrue(str_contains($neighbours, 'id="'.HomeUi::getDistributionNeighboursId().'"'), 'les voisines n\'ont pas le nœud que la réponse remplace');
		$this->assertTrue(str_contains($neighbours, '<a href="'.$url.'" data-ajax="'.$url.'" data-ajax-method="get" data-ajax-origin="'.HomeUi::NEIGHBOUR.'"'), 'la flèche ne change pas de date par une requête qui porte son origine');

		$origin = new \ReflectionProperty(\Route::class, 'requestedOrigin');

		try {

			$origin->setValue(NULL, HomeUi::NEIGHBOUR);

			$action = $this->executePageAction($path, ['date' => $date], 'GET');

			$this->assertEquals(\ViewAction::class, $action === NULL ? NULL : get_class($action), 'la flèche rend une page entière');
			$this->assertEquals(':neighbour', new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action), 'la flèche ne rend pas la seule réponse des voisines et du deck');

		} finally {
			$origin->setValue(NULL, NULL);
		}

		$action = $this->executePageAction($path, ['date' => $date], 'GET');

		$this->assertEquals(\AmapAction::class, $action === NULL ? NULL : get_class($action), 'l\'adresse d\'une date ne rend plus l\'onglet entier');

	}

	/** Distributions et Règlements d'une AMAP sans donnée le disent en une ligne, au lieu de rester vides. */
	public function testAnEmptyTabSaysSo(): void {

		$eStructure = new \structure\Structure(['id' => 1]);

		$this->assertTrue(str_contains(new HomeUi()->getSpaceDistribution($eStructure, new Distribution(), new \Collection()), s("Aucune distribution")), 'Distributions sans distribution reste vide');
		$this->assertTrue(str_contains(SubscriptionPaymentUi::getSpace($eStructure, new \Collection(), new \Collection()), s("Aucune échéance")), 'Règlements sans échéance reste vide');

	}

	/** Une adhérente reliée au compte salarié du décor, qui tient une souscription signée. */
	private function memberScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 6);

		$eCustomer = $this->customer($eStructureAmap, 'Inès', $this->getUser($this->userEmployee), 'zzines-onglets@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		return [$eStructureAmap, \selling\CustomerLib::getById($eCustomer['id']), $eSubscription];

	}

	private function features(\structure\Structure $eStructureAmap, array $features, ?string $charter): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);

		$eConfiguration['features'] = $features;
		$eConfiguration['charter'] = ($charter === NULL) ? NULL : new \editor\XmlLib()->fromHtml($charter);
		$eConfiguration['charterFile'] = NULL;

		ConfigurationLib::update($eConfiguration, ['features', 'charter', 'charterFile']);

		$this->forgetSeed();

	}

	private function redirectTo(string $path, array $input): array {

		$action = $this->executePageAction($path, $input, 'GET');

		return [$action === NULL ? NULL : get_class($action), $action instanceof \RedirectAction ? new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action) : NULL];

	}

}
?>
