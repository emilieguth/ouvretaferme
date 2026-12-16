<?php
namespace main;

/**
 * Le pied des e-mails du logiciel renvoie à l'aide, jamais plus à la documentation, qui n'en est que le
 * repli (`help.p.php`). Il propose aussi la foire aux questions du site de présentation, et s'en
 * passe quand le site n'est pas installé, comme dans la version publique : l'adresse viendrait sinon
 * d'une page qui n'existe pas.
 *
 * Le package est retiré par `Package::setList()`, remis en place par tearDown(). Aucune écriture en
 * base.
 *
 * Lancement : dev/test package=main file=MailSoftwareFooter
 */
class MailSoftwareFooterTest extends \Test {

	private array $listInitial = [];

	public function setUp(): void {
		$this->listInitial = \Package::getList();
	}

	public function tearDown(): void {
		\Package::setList($this->listInitial);
	}

	/** Une installation sans le site de présentation, comme la copie publique du dépôt, n'a que le second temps. */
	public function testFooterFollowsThePresentationPackage(): void {

		$urlFaq = MailSoftwareUi::getFaqUrl();

		if(\structure\StructureSetting::hasPresentationPackage()) {

			$this->assertTrue($urlFaq !== NULL, 'le site de présentation donne sa foire aux questions');

			[, $text, $html] = MailSoftwareUi::format('Sujet', '<p>Corps</p>');

			$this->assertTrue(str_contains($text, \Lime::getUrl().$urlFaq), 'le corps texte la propose');
			$this->assertTrue(str_contains($html, \Lime::getUrl().$urlFaq), 'le corps HTML aussi');

		}

		$list = $this->listInitial;
		unset($list['presentation']);
		\Package::setList($list);

		$this->assertEquals(NULL, MailSoftwareUi::getFaqUrl(), 'sans le site de présentation, pas de foire aux questions');

		[, $text, $html] = MailSoftwareUi::format('Sujet', '<p>Corps</p>');

		if($urlFaq !== NULL) {
			$this->assertFalse(str_contains($text, $urlFaq), 'le corps texte ne la propose plus');
			$this->assertFalse(str_contains($html, $urlFaq), 'le corps HTML non plus');
		}

		$this->assertTrue(str_contains($html, \Lime::getUrl().MailSoftwareUi::URL_HELP), 'l\'aide reste');

	}

	public function testFooterLeadsToHelp(): void {

		foreach([TRUE, FALSE] as $presentation) {

			$list = $this->listInitial;

			if($presentation === FALSE) {
				unset($list['presentation']);
			}

			\Package::setList($list);

			[, $text, $html] = MailSoftwareUi::format('Sujet', '<p>Corps</p>');

			$label = $presentation ? 'avec' : 'sans';

			$this->assertTrue(str_contains($text, \Lime::getUrl().'/aide'."\n"), 'le corps texte donne l\'adresse de l\'aide ('.$label.' le site de présentation)');
			$this->assertTrue(str_contains($html, 'href="'.encode(\Lime::getUrl().'/aide').'"'), 'le lien du corps HTML mène à l\'aide ('.$label.' le site de présentation)');
			$this->assertFalse(str_contains($text.$html, \Lime::getUrl().'/doc/'), 'la documentation n\'y est plus ('.$label.' le site de présentation)');

		}

	}

}
?>
