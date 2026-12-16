<?php
namespace website;

/**
 * Les pages qu'une AMAP reçoit en créant son site, et la suppression des pages autocréées.
 *
 * Ce qui s'y prouve :
 * 1. une AMAP reçoit six pages, dans l'ordre du menu décidé : l'accueil, ses quatre pages, puis les
 *    actualités, qui se remplissent avec le temps ;
 * 2. la page d'adhésion naît hors ligne, page et entrée de menu, tant que le formulaire d'adhésion
 *    est fermé : elle n'inviterait qu'à un geste impossible. Ouvert, elle naît en ligne ;
 * 3. seuls l'accueil et les actualités sont protégés de la suppression : le site n'existe pas sans
 *    accueil, et les actualités portent la liste des actualités. Toute autre page se supprime, y
 *    compris sur le site d'un producteur, où la règle remplace « seule une page libre se supprime ».
 *
 * Les gabarits sont ceux de la base, installés par `migration/2026-10-04-website-gabarits-amap.md` :
 * le test éprouve les lignes que le produit lit, pas une copie qui pourrait s'en écarter.
 *
 * Le décor vient de `amap\DistributionFixtureTest`, qui sème une AMAP et des structures productrices
 * sous le même propriétaire, et ouvre une transaction par méthode.
 */
class TemplateAmapPagesTest extends \amap\DistributionFixtureTest {

	public function setUp(): void {

		parent::setUp();

		$this->connect(self::USER);

	}

	public function testAmapGetsSixPagesInOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->form($eStructure, TRUE);

		$eWebsite = $this->createWebsite($this->getStructure($this->amap));
		$pages = $this->getMenuPages($eWebsite);

		$this->assertEquals(['homepage', 'producers', 'distributions', 'membership', 'contact', 'news'], array_keys($pages), 'une AMAP reçoit l\'accueil, ses quatre pages, puis les actualités (si les quatre manquent, jouer migration/2026-10-04-website-gabarits-amap.md)');
		$this->assertEquals(['Accueil', 'Producteurs', 'Distributions', 'Adhérer', 'Contact', 'Actualités'], MenuLib::getByWebsite($eWebsite)->getColumn('label'), 'le menu prend les libellés courts tranchés sur la planche');
		$this->assertEquals([Webpage::ACTIVE], array_values(array_unique($pages)), 'formulaire ouvert, les six pages naissent en ligne');

		$this->assertEquals(['homepage', 'news'], array_keys($this->getMenuPages($this->createWebsite($this->getStructure($this->producer)))), 'un producteur garde l\'accueil puis les actualités, rien de plus');

	}

	/**
	 * L'accueil du site neuf d'une AMAP dit la description saisie à la création, et non l'accueil
	 * commun du gabarit. Sans description, l'accueil commun reste.
	 */
	public function testHomepageSaysTheDescription(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$eWebsite = $this->createWebsite($eStructure, ['description' => 'zzTest Des paniers <bio> chaque jeudi']);

		$this->assertEquals('<main><p>zzTest Des paniers &lt;bio&gt; chaque jeudi</p></main>', $this->getWebpage($eWebsite, 'homepage')['content'], 'l\'accueil ne dit pas la description saisie, échappée');
		$this->assertEquals(\reference\WebsiteTemplateLib::getByFqn('news')['defaultContent'], $this->getWebpage($eWebsite, 'news')['content'], 'une autre page que l\'accueil prend la description');

		$eWebsiteProducer = $this->createWebsite($this->getStructure($this->producer));

		$this->assertEquals(\reference\WebsiteTemplateLib::getByFqn('homepage')['defaultContent'], $this->getWebpage($eWebsiteProducer, 'homepage')['content'], 'sans description, l\'accueil perd le texte du gabarit');

	}

	/**
	 * Un producteur qui remplit la description garde l'accueil du gabarit : seul l'accueil d'une AMAP
	 * la reprend (`WebsiteLib::getAutocreateContent()`).
	 */
	public function testAProducerDescriptionKeepsTheTemplateHomepage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->structureFirst);

		$this->assertFalse($eStructure->isAmap(), 'témoin : la structure du décor est une AMAP, ce cas ne prouve donc rien');

		$eWebsite = $this->createWebsite($eStructure, ['description' => 'zzTest Du pain au levain chaque samedi']);

		$this->assertEquals(\reference\WebsiteTemplateLib::getByFqn('homepage')['defaultContent'], $this->getWebpage($eWebsite, 'homepage')['content'], 'la description d\'un producteur remplace l\'accueil du gabarit');

	}

	public function testMembershipPageOfflineWhenFormClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->form($this->getStructure($this->amap), FALSE);

		$eWebsite = $this->createWebsite($this->getStructure($this->amap));
		$pages = $this->getMenuPages($eWebsite);

		$this->assertEquals(Webpage::INACTIVE, $pages['membership'] ?? NULL, 'formulaire fermé, la page d\'adhésion naît hors ligne');
		$this->assertEquals(5, count(array_keys($pages, Webpage::ACTIVE)), 'et elle seule');

		$eMenu = Menu::model()
			->select(['status'])
			->whereWebsite($eWebsite)
			->whereWebpage($this->getWebpage($eWebsite, 'membership'))
			->get();

		$this->assertEquals(Menu::INACTIVE, $eMenu['status'], 'son entrée de menu aussi, comme pour une page mise hors ligne à la main');

	}

	public function testOnlyHomepageAndNewsAreProtected(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eWebsiteAmap = $this->createWebsite($this->getStructure($this->amap));

		$this->assertEquals([\ReloadAction::class, NULL], $this->deletePage($this->getWebpage($eWebsiteAmap, 'producers')), 'une page AMAP autocréée se supprime');
		$this->assertTrue($this->getWebpage($eWebsiteAmap, 'producers')->empty(), 'et disparaît');

		$eWebsiteProducer = $this->createWebsite($this->getStructure($this->producer));

		foreach(['homepage', 'news'] as $fqn) {

			$eWebpage = $this->getWebpage($eWebsiteProducer, $fqn);

			$this->assertFalse($eWebpage->acceptDelete(), 'sur le site d\'un producteur, '.$fqn.' refuse la suppression');
			$this->assertEquals([\NotExpectedAction::class, 'acceptDelete'], $this->deletePage($eWebpage), 'et l\'action la refuse pour cette raison, pas faute de droit : '.$fqn);
			$this->assertTrue($this->getWebpage($eWebsiteProducer, $fqn)->notEmpty(), 'la page reste : '.$fqn);

		}

		$eWebpageOpen = new Webpage([
			'website' => $eWebsiteProducer,
			'structure' => $eWebsiteProducer['structure'],
			'template' => \reference\WebsiteTemplateLib::getByFqn('open'),
			'status' => Webpage::ACTIVE
		]);

		$fw = new \FailWatch();

		$eWebpageOpen->build(WebpageLib::getPropertiesCreate(), [
			'url' => 'zztest-libre',
			'title' => 'zzTest page libre'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('page refusée : '.json_encode($fw->get())));

		WebpageLib::create($eWebpageOpen);

		$this->assertEquals([\ReloadAction::class, NULL], $this->deletePage($this->getWebpage($eWebsiteProducer, 'open')), 'sur le site d\'un producteur, une page libre se supprime toujours');

	}

	/* ------------------------------------------------------------------ le décor de ce fichier */

	private function form(\structure\Structure $eStructure, bool $open): void {

		$eConfiguration = \amap\ConfigurationLib::readByStructure($eStructure);

		$fw = new \FailWatch();

		$eConfiguration->build(['features'], ['feature' => 'form', 'value' => $open ? '1' : '0']);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('interrupteur refusé : '.json_encode($fw->get())));

		\amap\ConfigurationLib::update($eConfiguration, ['features']);

		// `\amap\ConfigurationLib::getByStructure()` mémoïse la ligne par structure pour tout le processus.
		$this->forgetSeed();

	}

	private function createWebsite(\structure\Structure $eStructure, array $input = []): Website {

		$eWebsite = new Website([
			'structure' => $eStructure,
			'eWebsiteDomain' => new \reference\WebsiteDomain(['structure' => $eStructure])
		]);

		$fw = new \FailWatch();

		$eWebsite['eWebsiteDomain']->build(\reference\WebsiteDomainLib::getPropertiesCreate(), ['internalDomain' => 'zztest'.uniqid()]);
		$eWebsite->build(WebsiteLib::getPropertiesCreate(), $input + [
			'name' => 'zzTest site'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('site refusé : '.json_encode($fw->get())));

		WebsiteLib::create($eWebsite);

		return WebsiteLib::getByStructure($eStructure);

	}

	/** L'état de chaque page, indexé par son gabarit, dans l'ordre où le menu les range. */
	private function getMenuPages(Website $eWebsite): array {

		$webpages = [];

		foreach(MenuLib::getByWebsite($eWebsite, onlyActive: FALSE) as $eMenu) {
			$webpages[] = $eMenu['webpage']['id'];
		}

		$cWebpage = Webpage::model()
			->select(['id', 'status', 'template' => ['fqn']])
			->whereId('IN', $webpages)
			->getCollection(index: 'id');

		$pages = [];

		foreach($webpages as $webpage) {
			$pages[$cWebpage[$webpage]['template']['fqn']] = $cWebpage[$webpage]['status'];
		}

		return $pages;

	}

	private function getWebpage(Website $eWebsite, string $fqn): Webpage {

		return Webpage::model()
			->select(Webpage::getSelection())
			->whereWebsite($eWebsite)
			->whereTemplate(\reference\WebsiteTemplateLib::getByFqn($fqn))
			->get();

	}

	private function deletePage(Webpage $eWebpage): array {
		return $this->executePage('website/webpage:doDelete', ['structure' => $eWebpage['structure']['id'], 'id' => $eWebpage['id']]);
	}

}
?>
