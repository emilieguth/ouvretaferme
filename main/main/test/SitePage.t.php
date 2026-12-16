<?php
namespace main;

/**
 * Le code ouvert lit les adresses du site de présentation par `SiteUi::getSitePage()`, sans nommer le package
 * presentation. Ce test tient le lien : chaque page a l'adresse que le site public sert.
 *
 * La copie publique du dépôt n'a ni le package presentation ni de conditions générales
 * (`UserSetting::TOS_URL`, `#[\ClosedSource]`) : chaque page y rend NULL, et l'inscription n'y demande pas la case.
 */
class SitePageTest extends \Test {

	// Lu aussi par SitePageSentinelTest.
	const EXPECTED = [
		'legal' => '/presentation/mentions-legales',
		'compliance' => '/presentation/conformite',
		'faq' => '/presentation/faq',
		'newsletter' => '/infolettre',
		'offers' => '/presentation/offres',
		'data' => '/presentation/data',
		'trainings' => '/presentation/formations',
	];

	public function testSitePage(): void {

		$presentation = \structure\StructureSetting::hasPresentationPackage();

		foreach(self::EXPECTED as $page => $url) {
			$this->assertEquals($presentation ? $url : NULL, SiteUi::getSitePage($page), $page);
		}

		$this->assertEquals($presentation ? '/presentation/faq' : NULL, MailSoftwareUi::getFaqUrl());

	}

	// Une page inconnue lève une erreur au lieu de rendre un lien mort. Sans le site de présentation, aucune page n'a de lien.
	public function testUnknownPage(): void {

		if(\structure\StructureSetting::hasPresentationPackage() === FALSE) {
			$this->assertEquals(NULL, SiteUi::getSitePage('unknown'), 'sans le site de présentation, une page inconnue n\'a pas de lien');
			return;
		}

		$thrown = FALSE;

		try {
			SiteUi::getSitePage('unknown');
		} catch(\UnhandledMatchError) {
			$thrown = TRUE;
		}

		$this->assertTrue($thrown);

	}

	// Les conditions générales sont celles de l'exploitant : leur adresse est le réglage que lit l'inscription.
	public function testTos(): void {

		if(\user\UserSetting::TOS_URL === NULL) {
			$fw = new \FailWatch();
			\user\SignUpLib::checkTos([]);
			$this->assertTrue($fw->ok(), 'sans conditions générales, la case non cochée passe');
			return;
		}

		$this->assertEquals('/presentation/service', \user\UserSetting::TOS_URL);

		$fw = new \FailWatch();
		\user\SignUpLib::checkTos([]);
		$this->assertTrue($fw->has('User::tos.accepted'), 'la case non cochée est refusée');

		$fw = new \FailWatch();
		\user\SignUpLib::checkTos(['tos' => '1']);
		$this->assertTrue($fw->ok(), 'la case cochée passe');

		$this->assertTrue(str_contains(\user\UserUi::getTosLabel(), 'href="/presentation/service"'), 'le lien de la case mène aux conditions');

	}

}
?>
