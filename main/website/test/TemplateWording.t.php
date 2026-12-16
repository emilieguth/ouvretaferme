<?php
namespace website;

/**
 * Les pages qu'un site neuf reçoit de ses gabarits ne disent « ferme » nulle part : une AMAP les
 * reçoit aussi, et ce qu'elle reçoit au clic sur « Créer le site » est ce que ses adhérents liront.
 *
 * Le texte vit dans la table des gabarits et non dans le code : ce test échoue donc sur une base où
 * `migration/2026-10-04-website-gabarits-textes-neutres.md` n'a pas été joué, et il le nomme.
 *
 * Le décor vient de `amap\DistributionFixtureTest`, qui ouvre une transaction par méthode.
 */
class TemplateWordingTest extends \amap\DistributionFixtureTest {

	public function testNewSiteSaysNothingAboutFarms(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eWebsite = $this->createWebsite($this->getStructure($this->amap));

		$cWebpage = Webpage::model()
			->select(['title', 'description', 'content'])
			->whereWebsite($eWebsite)
			->getCollection();

		$this->assertEquals(6, $cWebpage->count(), 'témoin : le site neuf d\'une AMAP porte ses six pages');

		$texts = [];

		foreach($cWebpage as $eWebpage) {
			$texts[] = $eWebpage['title'].' '.$eWebpage['description'].' '.$eWebpage['content'];
		}

		$this->assertFalse(str_contains(implode(' ', $texts), 'ferme'), 'le site neuf d\'une AMAP ne dit « ferme » nulle part : sinon jouer migration/2026-10-04-website-gabarits-textes-neutres.md');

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

}
?>
