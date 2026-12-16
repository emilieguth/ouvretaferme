<?php
namespace website;

/**
 * La portée et l'ordre des gabarits autocréés à la création d'un site (`\reference\WebsiteTemplateLib::getAutocreate()`).
 *
 * Ce qui s'y prouve :
 * 1. `Template.structureType` reprend exactement les valeurs de `Structure.type` : le gabarit se
 *    compare au type de la structure par sa valeur, donc une valeur ajoutée d'un seul côté ferait
 *    manquer à ce type toutes ses pages, sans erreur ;
 * 2. une structure productrice reçoit l'accueil et les actualités, dans cet ordre, et rien d'autre ;
 * 3. un gabarit réservé aux AMAP n'est créé que sur le site d'une AMAP, qui reçoit aussi ceux de
 *    tout le monde ;
 * 4. le menu d'un site neuf suit `position`, et non l'ordre d'insertion des gabarits.
 *
 * Le décor vient de `amap\DistributionFixtureTest`, qui sème une AMAP et des structures productrices
 * sous le même propriétaire, et ouvre une transaction par méthode : les gabarits posés ici n'en
 * sortent pas.
 */
class TemplateAmapTest extends \amap\DistributionFixtureTest {

	public function testStructureTypeFollowsStructure(): void {

		$this->assertEquals(
			\structure\Structure::model()->getPropertyEnum('type'),
			\reference\WebsiteTemplate::model()->getPropertyEnum('structureType'),
			'un gabarit vise un type de structure par sa valeur : les deux énumérations de website.yml et de structure.yml portent les mêmes valeurs'
		);

	}

	public function testProducerGetsHomepageThenNews(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertEquals(['homepage', 'news'], $this->getMenuTemplates($this->createWebsite($this->getStructure($this->structureFirst))), 'un producteur reçoit l\'accueil puis les actualités');

	}

	public function testAmapTemplateStaysOnAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Inséré après lui, le second gabarit passe devant le premier par sa seule position.
		$this->createTemplate('zzTestAmapLast', \reference\WebsiteTemplate::AMAP, 20);
		$this->createTemplate('zzTestAmapFirst', \reference\WebsiteTemplate::AMAP, 10);

		$this->assertEquals(['homepage', 'producers', 'distributions', 'membership', 'contact', 'news', 'zzTestAmapFirst', 'zzTestAmapLast'], $this->getMenuTemplates($this->createWebsite($this->getStructure($this->amap))), 'une AMAP reçoit les gabarits de tous et les siens, rangés par position');
		$this->assertEquals(['homepage', 'news'], $this->getMenuTemplates($this->createWebsite($this->getStructure($this->structureFirst))), 'un producteur ne reçoit pas ceux d\'une AMAP');

	}

	/* ------------------------------------------------------------------ le décor de ce fichier */

	private function createTemplate(string $fqn, string $structureType, int $position): void {

		$eWebsiteTemplate = new \reference\WebsiteTemplate([
			'fqn' => $fqn,
			'name' => $fqn,
			'description' => $fqn,
			'defaultUrl' => strtolower($fqn),
			'defaultLabel' => $fqn,
			'defaultTitle' => $fqn,
			'autocreate' => TRUE,
			'structureType' => $structureType,
			'position' => $position
		]);

		// Sans `build()` : `WebsiteTemplateLib` ne déclare aucune propriété à construire, un gabarit n'étant
		// jamais saisi dans le produit. Les valeurs sont celles qu'une migration insérerait.
		\reference\WebsiteTemplateLib::create($eWebsiteTemplate);

	}

	private function createWebsite(\structure\Structure $eStructure): Website {

		$eWebsite = new Website([
			'structure' => $eStructure,
			'eWebsiteDomain' => new \reference\WebsiteDomain(['structure' => $eStructure])
		]);

		$fw = new \FailWatch();

		$eWebsite['eWebsiteDomain']->build(\reference\WebsiteDomainLib::getPropertiesCreate(), ['internalDomain' => 'zztest'.uniqid()]);
		$eWebsite->build(WebsiteLib::getPropertiesCreate(), [
			'name' => 'zzTest site'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('site refusé : '.json_encode($fw->get())));

		WebsiteLib::create($eWebsite);

		return WebsiteLib::getByStructure($eStructure);

	}

	/** Le gabarit de chaque entrée du menu, en ligne ou non, dans l'ordre où le site public les range. */
	private function getMenuTemplates(Website $eWebsite): array {

		$webpages = [];

		foreach(MenuLib::getByWebsite($eWebsite, onlyActive: FALSE) as $eMenu) {
			$webpages[] = $eMenu['webpage']['id'];
		}

		$cWebpage = Webpage::model()
			->select(['id', 'template' => ['fqn']])
			->whereId('IN', $webpages)
			->getCollection(index: 'id');

		return array_map(fn(int $webpage) => $cWebpage[$webpage]['template']['fqn'], $webpages);

	}

}
?>
