<?php
namespace amap;

require_once __DIR__.'/LoginRequestFixture.php';

/**
 * « Mon espace », dans le menu du site d'une AMAP.
 *
 * Ce qui s'y prouve :
 * 1. le lien passe par la connexion et revient sur l'accueil de l'AMAP, par une adresse absolue : le
 *    site vit sur un autre domaine que l'accueil ;
 * 2. la connexion renvoie tout droit sur l'accueil de l'AMAP une personne déjà connectée, et
 *    demande ses identifiants aux autres ;
 * 3. le menu du site d'une AMAP porte l'entrée, et celui d'une autre structure ne la porte pas.
 *
 * Isolation : une transaction par méthode, annulée en tearDown() (`DistributionFixtureTest`).
 * Lancement : dev/test package=amap file=WebsiteSpace
 */
class WebsiteSpaceTest extends DistributionFixtureTest {

	public function testUrlGoesThroughLogin(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->assertEquals(
			\Lime::getUrl().'/user/log:form?redirect='.urlencode(\Lime::getUrl().'/amap/'.$this->amap),
			HomeUi::urlSpaceAbsolute($eStructureAmap),
			'la connexion, puis l\'accueil de l\'AMAP'
		);

	}

	public function testLoginSendsTheLoggedStraightHome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$home = \Lime::getUrl().'/amap/'.$this->amap;

		$this->connect(self::USER);

		$action = $this->executePageAction('user/log:form', ['redirect' => $home], 'GET');

		$this->assertEquals(\RedirectAction::class, get_class($action), 'connecté, la connexion ne se redemande pas');
		$this->assertEquals($home, new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), 'et mène à l\'accueil de l\'AMAP');

		\user\ConnectionLib::setOnline(new \user\User());

		// La connexion ne rend son formulaire qu'à l'adresse où son hôte la sert, et celle de la requête est figée
		// par le lanceur : l'observateur du décor, inscrit seul, fait de cette adresse celle de la connexion
		$observersInitial = \Package::getObservers();

		$observers = $observersInitial;
		$observers['ui']['user']['getAccountUrl'] = ['amapFixture'];

		\Package::setObservers($observers);

		try {
			$action = $this->executePageAction('user/log:form', ['redirect' => $home], 'GET');
		} finally {
			\Package::setObservers($observersInitial);
		}

		$this->assertEquals(\ViewAction::class, get_class($action), 'sans compte connecté, le formulaire de connexion');

	}

	public function testMenuEndsWithTheSpace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$nav = $this->nav($this->website($eStructureAmap));

		$this->assertTrue(str_contains($nav, '<a href="'.HomeUi::urlSpaceAbsolute($eStructureAmap).'"'), 'le menu ne mène plus à l\'espace de l\'adhérent : '.$nav);

		$eStructureOther = $this->getStructure($this->producer);

		$this->assertFalse(str_contains($this->nav($this->website($eStructureOther)), HomeUi::urlSpaceAbsolute($eStructureOther)), 'le site d\'une autre structure ne la porte pas');

	}

	/** Le menu du gabarit, sur les données que `website/public` prépare pour la page d'accueil. */
	private function nav(\website\Website $eWebsite): string {

		$data = new \stdClass();
		$data->eWebsite = $eWebsite;
		$data->url = \website\WebsiteUi::url($eWebsite['eWebsiteDomain']);
		$data->cMenu = \website\MenuLib::getByWebsite($eWebsite);
		$data->eWebpage = new \website\Webpage();
		$data->eWebpageNews = \website\WebpageLib::getNewsByWebsite($eWebsite);
		$data->eWebpageNews['inMenu'] = \website\MenuLib::containsWebpage($data->cMenu, $data->eWebpageNews);
		$data->cNews = new \Collection();

		require_once \Package::getFileFromUri('website/public', 'view');

		$template = new \ReflectionClass(\WebsiteTemplate::class)->newInstanceWithoutConstructor();
		$template->setData($data);

		return new \ReflectionMethod(\WebsiteTemplate::class, 'getNav')->invoke($template);

	}

	/**
	 * Un site par le chemin du produit. `build()` en vérifie le nom et le domaine interne, que le décor
	 * pose valables.
	 */
	private function website(\structure\Structure $eStructure): \website\Website {

		$eWebsite = \website\WebsiteLib::getByStructure($eStructure);

		if($eWebsite->notEmpty()) {
			return $eWebsite;
		}

		$eWebsite = new \website\Website([
			'structure' => $eStructure,
			'eWebsiteDomain' => new \reference\WebsiteDomain(['structure' => $eStructure])
		]);

		$fw = new \FailWatch();

		$eWebsite['eWebsiteDomain']->build(\reference\WebsiteDomainLib::getPropertiesCreate(), ['internalDomain' => 'zztest'.uniqid()]);
		$eWebsite->build(\website\WebsiteLib::getPropertiesCreate(), [
			'name' => 'zzTest site'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('site refusé : '.json_encode($fw->get())));

		\website\WebsiteLib::create($eWebsite);

		return \website\WebsiteLib::getByStructure($eStructure);

	}

}
?>
