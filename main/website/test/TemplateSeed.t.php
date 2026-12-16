<?php
namespace website;

/**
 * Une installation tirée de la copie publique reçoit les gabarits de page par `migration/2026-12-13-site-gabarits-de-depart.php`,
 * que `data/upgrade` joue : sans eux, un site créé n'y recevrait aucune page.
 *
 * Ce qui s'y prouve :
 * 1. sur une table vide, le script se dit à jouer, sème les sept gabarits, puis se dit joué, et un second passage
 *    n'ajoute rien ;
 * 2. sur une table qui porte déjà des gabarits, même incomplète, il se dit joué et ne recrée rien : un gabarit retiré
 *    par un script plus récent ne revient pas.
 *
 * Les gabarits se retirent dans la transaction de `TransactionTest`, annulée après chaque méthode.
 */
class TemplateSeedTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return new \reference\WebsiteTemplateModel();
	}

	public function testEmptyTableIsSeeded(): void {

		$this->deleteTemplates(\reference\WebsiteTemplate::model()->select(['id'])->getCollection());

		$script = $this->getScript();

		$this->assertFalse($script->check(), 'une table sans gabarit est à semer');

		$script->run();

		$this->assertTrue($script->check(), 'semée, la table se dit jouée');
		$this->assertEquals(['contact', 'distributions', 'homepage', 'membership', 'news', 'open', 'producers'], $this->getFqns(), 'le semis pose les sept gabarits de la production');
		$this->assertEquals(['homepage', 'producers', 'distributions', 'membership', 'contact', 'news'], $this->getAutocreateFqns(\structure\Structure::AMAP), 'une AMAP reçoit l\'accueil, ses quatre pages, puis les actualités');
		$this->assertEquals(['homepage', 'news'], $this->getAutocreateFqns(\structure\Structure::PRODUCER), 'un producteur reçoit l\'accueil puis les actualités');

		$script->run();

		$this->assertEquals(7, \reference\WebsiteTemplate::model()->count(), 'un second passage n\'ajoute rien');

	}

	public function testTemplateRemovedIsNotSeededAgain(): void {

		$this->deleteTemplates(\reference\WebsiteTemplate::model()->select(['id'])->whereFqn('contact')->getCollection());

		$before = $this->getFqns();
		$script = $this->getScript();

		$this->assertTrue($script->check(), 'une table qui porte des gabarits se dit jouée, même sans l\'un d\'eux');

		$script->run();

		$this->assertEquals($before, $this->getFqns(), 'le gabarit retiré ne revient pas');

	}

	/* ------------------------------------------------------------------ le décor de ce fichier */

	private function getScript(): \data\UpgradeLib {
		return require LIME_DIRECTORY.'/migration/2026-12-13-site-gabarits-de-depart.php';
	}

	private function deleteTemplates(\Collection $cWebsiteTemplate): void {

		foreach($cWebsiteTemplate as $eWebsiteTemplate) {
			\reference\WebsiteTemplateLib::delete($eWebsiteTemplate);
		}

	}

	private function getFqns(): array {

		$fqns = \reference\WebsiteTemplate::model()
			->select(['fqn'])
			->getColumn('fqn');

		sort($fqns);

		return $fqns;

	}

	private function getAutocreateFqns(string $type): array {
		return \reference\WebsiteTemplateLib::getAutocreate(new \structure\Structure(['type' => $type]))->getColumn('fqn');
	}

}
?>
