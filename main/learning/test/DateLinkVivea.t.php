<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Le lien d'une visio que VIVEA finance : il part aux personnes cochées, se lit ligne à ligne, et
 * un POST sans case ne sert personne. Hors VIVEA, une confirmation après l'envoi porte le lien.
 *
 * Lancement : dev/test package=learning file=DateLinkVivea
 */
class DateLinkViveaTest extends LearningDateFixtureTest {

	const LINK = 'https://visio.example.org/zztest-vivea';

	private function createVivea(Course $eCourse = new Course()): Date {

		if($eCourse->empty()) {
			$eCourse = $this->seed(Course::REMOTE);
		}

		$eDate = $this->setLink($this->createDate($eCourse, 5), self::LINK);

		// Hors de `build()` : il vérifierait le financement parmi ceux de la formation, et le cas éprouve
		// l'envoi du lien, pas le formulaire de la date.
		Date::model()->update($eDate, ['priceCustom' => TRUE, 'funding' => new \Set(Course::VIVEA)]);

		return DateLib::getById($eDate['id']);

	}

	private function setLink(Date $eDate, string $link): Date {

		$eDate = DateLib::getById($eDate['id']);
		$eDate['link'] = $link;

		DateLib::update($eDate, ['link']);

		return DateLib::getById($eDate['id']);

	}

	public function testSendChecked(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createVivea();

		$eLine1 = $this->enrollConfirmed($eDate, $this->createPerson());
		$eLine2 = $this->enrollConfirmed($eDate, $this->createPerson());
		$eLine3 = $this->enrollConfirmed($eDate, $this->createPerson());

		// Hors de `build()` : il vérifierait que le blocage est une valeur de l'enum, et il l'est.
		DateEnrollment::model()->update($eLine3, ['viveaBlock' => DateEnrollment::ATTESTATION]);

		$this->assertEquals(2, $this->prepareDate($eDate)['linkRecipients'], 'une bloquée n\'est pas destinataire');

		$fw = new \FailWatch();
		$this->assertEquals(0, DateLib::sendLink(DateLib::getById($eDate['id']), []), 'un POST sans case n\'envoie rien');
		$this->assertEquals([['Date::linkNoRecipient', 'dateEnrollments']], $this->getFails($fw), 'et le dit sous les cases');

		$eDatePanel = $this->prepareDate($eDate);
		DateEnrollmentLib::fillLinkPanel($eDatePanel);

		$panel = new DateUi()->sendLink($eDatePanel, DateEnrollmentLib::getLinkPreviewMail($eDatePanel));
		$this->assertEquals(1, preg_match_all('/data-wrapper="dateEnrollments"/', $panel->body), 'le panneau porte la place du refus autour des cases');

		$fw = new \FailWatch();
		$this->assertEquals(0, DateLib::sendLink(DateLib::getById($eDate['id']), [$eLine3['id']]), 'une bloquée postée à la main ne part pas');
		$this->assertTrue($fw->ko(), 'et le dit');

		$this->assertEquals(1, DateLib::sendLink(DateLib::getById($eDate['id']), [(string)$eLine1['id']]), 'la cochée part');

		$this->assertTrue($this->getLine($eLine1['id'])->isLinkMailed(), 'elle lit le lien');
		$this->assertTrue($this->getLine($eLine2['id'])->isLinkAwaited(), 'la décochée l\'attend');
		$this->assertTrue($this->prepareDate($eDate)->acceptSendLink(), 'le geste reste pour elle');

		$this->assertEquals(1, DateLib::sendLink(DateLib::getById($eDate['id']), [$eLine1['id'], $eLine2['id']]), 'une personne servie ne reçoit pas un second e-mail');

		$this->assertFalse($this->prepareDate($eDate)->acceptSendLink(), 'la bloquée seule ne rouvre pas le geste');

		$this->setLink($eDate, 'https://visio.example.org/zztest-autre');
		$this->assertEquals(NULL, $this->getLine($eLine1['id'])['linkMailedAt'], 'un lien changé efface la trace de chaque ligne');

	}

	public function testBlockWithoutFunding(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createVivea();
		$eLine = $this->enrollConfirmed($eDate, $this->createPerson());

		// Hors de `build()` : il vérifierait que le blocage est une valeur de l'enum, et il l'est.
		DateEnrollment::model()->update($eLine, ['viveaBlock' => DateEnrollment::ATTESTATION]);
		$this->assertEquals(0, $this->prepareDate($eDate)['linkRecipients'], 'bloquée, financement présent');

		// Hors de `build()` : le cas éprouve le blocage resté en place, pas le formulaire de la date.
		Date::model()->update($eDate, ['priceCustom' => TRUE, 'funding' => new \Set(0)]);
		$this->assertEquals(1, $this->prepareDate($eDate)['linkRecipients'], 'financement retiré, le blocage ne retient plus');

		$this->assertEquals(1, DateLib::sendLink(DateLib::getById($eDate['id']), []), 'le lien lui part');
		$this->assertTrue($this->getLine($eLine['id'])->isLinkMailed(), 'la trace est posée');

	}

	public function testChangedLinkRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createVivea();
		$eLine = $this->enrollConfirmed($eDate, $this->createPerson());

		$eDateStale = DateLib::getById($eDate['id']);
		$this->setLink($eDate, 'https://visio.example.org/zztest-change');

		$fw = new \FailWatch();
		$this->assertEquals(0, DateLib::sendLink($eDateStale, [$eLine['id']]), 'le lien a changé depuis le panneau : rien ne part');
		$this->assertTrue($fw->ko(), 'et le dit');

		$this->assertEquals(NULL, $this->getLine($eLine['id'])['linkMailedAt'], 'aucune trace');

	}

	public function testConfirmAfterMail(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(Course::REMOTE);
		$eDate = $this->setLink($this->createDate($eCourse, 5), self::LINK);
		$this->enrollConfirmed($eDate, $this->createPerson());
		DateLib::sendLink($this->prepareDate($eDate));

		$eLine = $this->enrollRequested($eDate, $this->createPerson());
		$this->assertEquals(NULL, $this->getLine($eLine['id'])['linkMailedAt'], 'une demande ne lit pas le lien');

		DateEnrollmentLib::confirm($this->getLine($eLine['id']));
		$this->assertTrue($this->getLine($eLine['id'])->isLinkMailed(), 'hors VIVEA, la confirmation porte le lien');

		$eDateVivea = $this->createVivea($eCourse);
		$eLineSent = $this->enrollConfirmed($eDateVivea, $this->createPerson());
		DateLib::sendLink(DateLib::getById($eDateVivea['id']), [$eLineSent['id']]);

		$eLineVivea = $this->enrollRequested($eDateVivea, $this->createPerson());
		DateEnrollmentLib::confirm($this->getLine($eLineVivea['id']));
		$this->assertTrue($this->getLine($eLineVivea['id'])->isLinkAwaited(), 'sur une date VIVEA, elle attend d\'être cochée');

	}

}
?>
