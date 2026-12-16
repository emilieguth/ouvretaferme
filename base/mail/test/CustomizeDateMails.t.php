<?php
namespace mail;

require_once __DIR__.'/../../../main/learning/test/LearningDateFixture.t.php';

/**
 * Les e-mails qu'un geste de l'équipe fait partir aux inscrits d'une date (lot G131-2) : le titre et
 * le texte que le réseau a écrits partent dans l'e-mail réel, lus en base et encodés ; ceux d'un
 * autre groupe n'y entrent jamais ; l'aperçu tourne sur une inscription fabriquée, sur une date du
 * réseau qui personnalise.
 *
 * Les e-mails se lisent par ce que rendent `getMails()` et les aperçus des panneaux, sans partir.
 *
 * Lancement : dev/test package=mail file=CustomizeDateMails
 */
class CustomizeDateMailsTest extends \learning\LearningDateFixtureTest {

	const EMAIL = 'zztest.g131-envois@example.org';

	/**
	 * Chaque e-mail lit la personnalisation de son type, et d'aucun autre : le titre remplace celui du
	 * code, le texte vient au-dessus de ce que le code garde.
	 */
	public function testTemplateInMails(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse();
		$eDate = $this->createDate($eCourse, 10);
		$eDateOther = $this->createDate($eCourse, 20);
		$eDateEnrollment = $this->enrollPublicConfirmed($eDate, self::EMAIL);

		$types = [
			\learning\DateEnrollment::CUSTOMIZE_QUIZ_OPENED,
			\learning\DateEnrollment::CUSTOMIZE_DATE_CANCELED,
			\learning\DateEnrollment::CUSTOMIZE_COURSE_DELETED,
			\learning\DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY,
			\learning\DateEnrollment::CUSTOMIZE_ADDED,
			\learning\DateEnrollment::CUSTOMIZE_MOVED,
		];

		foreach($types as $type) {
			$this->createCustomize($this->eStructureNetwork, $type);
		}

		$this->forgetMemoization();

		$mails = [
			\learning\DateEnrollment::CUSTOMIZE_QUIZ_OPENED => \learning\DateEnrollmentLib::getQuizPreviewMail($this->prepareDate($eDate)),
			\learning\DateEnrollment::CUSTOMIZE_DATE_CANCELED => \learning\DateEnrollmentLib::getCancelPreviewMail(\learning\DateLib::getById($eDate['id'])),
			\learning\DateEnrollment::CUSTOMIZE_COURSE_DELETED => \learning\DateEnrollmentLib::getCourseDeletedMails($eCourse)[0]['content'] ?? [],
			\learning\DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY => \learning\DateEnrollmentLib::getCancelByCommunityPreviewMail($eDateEnrollment),
			\learning\DateEnrollment::CUSTOMIZE_ADDED => \learning\DateEnrollmentLib::getMails($eDateEnrollment, 'added')[0]['content'] ?? [],
			\learning\DateEnrollment::CUSTOMIZE_MOVED => \learning\DateEnrollmentLib::getMovePreviewMail(\learning\DateEnrollmentLib::getMoveElement($eDateEnrollment, $this->prepareDate($eDateOther))),
		];

		foreach($mails as $type => $mail) {

			if($this->assertDecorPresent($mail !== [], $type.' : l\'e-mail à la personne inscrite') === FALSE) {
				continue;
			}

			[$title, , $html] = $mail;

			$this->assertEquals('zzTitre '.$type.' '.$eCourse['name'], $title, $type.' : le titre du réseau');
			$this->assertTrue(str_contains($html, 'zzTexte '.$type.' &lt;b&gt;'.encode($eCourse['name']).'&lt;/b&gt;.'), $type.' : le texte du réseau, encodé : '.$html);
			$this->assertFalse(str_contains($html, '<b>'.$eCourse['name']), $type.' : aucune balise du texte ne passe');

			foreach(array_diff($types, [$type]) as $typeOther) {
				$this->assertFalse(str_contains($html, 'zzTexte '.$typeOther.' '), $type.' : sans le texte de '.$typeOther);
			}

		}

	}

	/**
	 * L'attestation de présence lit la personnalisation de son type.
	 */
	public function testTemplateInAttestation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 10);
		$eDateEnrollment = $this->enrollPublicConfirmed($eDate, self::EMAIL);

		$type = \learning\DateEnrollment::CUSTOMIZE_ATTESTATION;

		$this->createCustomize($this->eStructureNetwork, $type);
		$this->forgetMemoization();

		$eDateEnrollment = $this->getLine($eDateEnrollment['id']);
		\learning\DateEnrollmentLib::fillLessons(new \Collection([$eDateEnrollment]));

		$mails = \learning\DateEnrollmentLib::getMails($eDateEnrollment, 'attestationMailed');

		if($this->assertDecorPresent($mails !== [], 'l\'attestation à la personne inscrite') === FALSE) {
			return;
		}

		[$title, , $html] = $mails[0]['content'];

		$this->assertEquals('zzTitre '.$type.' '.$eCourse['name'], $title, 'le titre du réseau');
		$this->assertTrue(str_contains($html, 'zzTexte '.$type.' &lt;b&gt;'.encode($eCourse['name']).'&lt;/b&gt;.'), 'le texte du réseau, encodé : '.$html);

	}

	/**
	 * Le mail de clôture d'une date que VIVEA finance (lot G194) lit la personnalisation de son type :
	 * le titre du réseau vaut pour l'e-mail avec le certificat, celui du replay seul garde le titre du
	 * code, qui ne promet pas de certificat, et le texte du réseau entre dans les deux.
	 */
	public function testTemplateInClosing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 10);
		$eDateEnrollment = $this->enrollPublicConfirmed($eDate, self::EMAIL);

		$type = \learning\DateEnrollment::CUSTOMIZE_CLOSING;

		$this->createCustomize($this->eStructureNetwork, $type);
		$this->forgetMemoization();

		$eDateEnrollment = $this->getLine($eDateEnrollment['id']);
		$eDateEnrollment['date']['replayUrl'] = 'https://replay.example.org/zztest';

		// Une page fabriquée : l'aperçu ne lit pas son fichier, et le titre ne dépend que de sa présence.
		$eDateEnrollment['eDateCertificate'] = new \learning\DateCertificate(['id' => 1, 'hash' => str_repeat('x', 20)]);

		[$title, , $html] = \learning\DateEnrollmentLib::getMails($eDateEnrollment, 'closingMailed', preview: TRUE)[0]['content'];

		$this->assertEquals('zzTitre '.$type.' '.$eCourse['name'], $title, 'avec le certificat, le titre du réseau');
		$this->assertTrue(str_contains($html, 'zzTexte '.$type.' &lt;b&gt;'.encode($eCourse['name']).'&lt;/b&gt;.'), 'le texte du réseau, encodé : '.$html);

		$eDateEnrollment['eDateCertificate'] = new \learning\DateCertificate();

		[$title, , $html] = \learning\DateEnrollmentLib::getMails($eDateEnrollment, 'closingMailed')[0]['content'];

		$this->assertFalse(str_starts_with($title, 'zzTitre '), 'le replay seul garde le titre du code : '.$title);
		$this->assertTrue(str_contains($html, 'zzTexte '.$type.' '), 'et le texte du réseau');

	}

	/**
	 * La demande d'inscription à une formation en ligne, annulée par l'équipe, lit la personnalisation
	 * de son type.
	 */
	public function testTemplateInEnrollment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed();

		\learning\EnrollmentLib::create(new \learning\Enrollment([
			'user' => $this->eUserReader,
			'course' => new \learning\Course(['id' => $eCourse['id']]),
			'structure' => $this->eStructureFarm
		]));

		$eEnrollment = \learning\Enrollment::model()
			->select('id')
			->whereCourse($eCourse)
			->whereUser($this->eUserReader)
			->get();

		$type = \learning\Enrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY;

		$this->createCustomize($this->eStructureNetwork, $type);
		$this->forgetMemoization();

		$mail = \learning\EnrollmentLib::getMail($eEnrollment, 'canceledByCommunity');

		if($this->assertDecorPresent($mail !== [], 'l\'e-mail au lecteur, qui a une adresse') === FALSE) {
			return;
		}

		[$title, , $html] = $mail['content'];

		$this->assertEquals('zzTitre '.$type.' '.$eCourse['name'], $title, 'le titre du réseau');
		$this->assertTrue(str_contains($html, 'zzTexte '.$type.' &lt;b&gt;'.encode($eCourse['name']).'&lt;/b&gt;.'), 'le texte du réseau, encodé : '.$html);

	}

	/**
	 * Le jeton d'une place tient lieu de connexion à sa page publique : l'aperçu de l'envoi du lien,
	 * dont le bouton y mène, en pose un d'exemple.
	 */
	public function testPreviewWithoutToken(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$eDate = $this->createDate($eCourse, 10);
		$eDateEnrollment = $this->enrollPublicConfirmed($eDate, self::EMAIL);

		$mail = \learning\DateEnrollmentLib::getLinkPreviewMail($this->prepareDate($eDate));

		if($this->assertDecorPresent($mail !== [], 'l\'e-mail du lien à la personne confirmée') === FALSE) {
			return;
		}

		[, , $html] = $mail;

		$this->assertTrue(str_contains($html, '/exemple'), 'le jeton d\'exemple dans le bouton : '.$html);
		$this->assertFalse(str_contains($html, $eDateEnrollment['token']), 'jamais celui de la personne');

	}

	/**
	 * Le texte d'un autre groupe, pour le même e-mail, n'entre pas dans celui du réseau.
	 */
	public function testOtherCommunity(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse();
		$eDate = $this->createDate($eCourse, 10);
		$this->enrollPublicConfirmed($eDate, self::EMAIL);

		$this->createCustomize($this->getCommunity(self::COMMUNITY_EDUCATION), \learning\DateEnrollment::CUSTOMIZE_DATE_CANCELED);

		$this->forgetMemoization();

		$mail = \learning\DateEnrollmentLib::getCancelPreviewMail(\learning\DateLib::getById($eDate['id']));

		if($this->assertDecorPresent($mail !== [], 'l\'e-mail d\'annulation à la personne inscrite') === FALSE) {
			return;
		}

		[$title, , $html] = $mail;

		$this->assertFalse(str_starts_with($title, 'zzTitre'), 'le titre du code');
		$this->assertFalse(str_contains($html, 'zzTexte'), 'sans le texte de l\'autre groupe');

	}

	/**
	 * L'exemple de l'aperçu et de l'e-mail de test : la date d'où l'on vient si elle est au réseau,
	 * jamais celle d'un autre groupe, et une inscription fabriquée, sans inscrit réel.
	 */
	public function testExample(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse();
		$eDate = $this->createDate($eCourse, 10);
		$this->enrollPublicConfirmed($eDate, self::EMAIL);

		$type = \learning\DateEnrollment::CUSTOMIZE_CANCELED_BY_COMMUNITY;

		$e = \learning\DateEnrollmentLib::getCustomizeExample($type, $this->eStructureNetwork, $eDate['id']);

		$this->assertEquals($eDate['id'], $e['date']['id'], 'la date d\'où l\'on vient');
		$this->assertFalse($e->exists(), 'une inscription fabriquée');
		$this->assertEquals('exemple@example.org', $e['email'], 'une adresse réservée, jamais celle d\'un inscrit');
		$this->assertFalse($e->isRequest(), 'l\'annulation par l\'équipe montre une place confirmée');

		// Une formation où une place est confirmée ne se supprime pas : son e-mail ne part qu'à des
		// demandes, et le panneau de personnalisation le montre comme celui de la suppression.
		$this->assertTrue(\learning\DateEnrollmentLib::getCustomizeExample(\learning\DateEnrollment::CUSTOMIZE_COURSE_DELETED, $this->eStructureNetwork, $eDate['id'])->isRequest(), 'la suppression d\'une formation montre une demande');

		// Une date d'une formation d'un autre réseau du décor : une école ne date pas ses formations
		$eCourseOutside = $this->createCourse($this->getCommunity(\structure\FixtureLib::G4), \learning\Course::PUBLISHED, \learning\Course::PRIVATE, type: \learning\Course::ONSITE);
		$eDateOutside = $this->createDate($eCourseOutside, 12);

		$e = \learning\DateEnrollmentLib::getCustomizeExample($type, $this->eStructureNetwork, $eDateOutside['id']);

		$this->assertFalse($e['date']->is($eDateOutside), 'jamais la date d\'un autre groupe');

		[$title] = \learning\DateEnrollmentLib::getTestMail($eDate, $type);

		$this->assertTrue(str_starts_with($title, '[test] '), 'l\'e-mail de test se signale par son titre');

	}

	/**
	 * La version publique n'a pas ce package : le texte enregistré ne s'y lit pas, l'e-mail part avec
	 * celui du code.
	 */
	public function testWithoutMailPackage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse();
		$eDate = $this->createDate($eCourse, 10);
		$this->enrollPublicConfirmed($eDate, self::EMAIL);

		$this->createCustomize($this->eStructureNetwork, \learning\DateEnrollment::CUSTOMIZE_DATE_CANCELED);

		$this->forgetMemoization();

		$listInitial = \Package::getList();
		$list = $listInitial;
		unset($list['mail']);
		\Package::setList($list);

		try {

			$mail = \learning\DateEnrollmentLib::getCancelPreviewMail(\learning\DateLib::getById($eDate['id']));

			if($this->assertDecorPresent($mail !== [], 'l\'e-mail d\'annulation à la personne inscrite') === FALSE) {
				return;
			}

			[$title, , $html] = $mail;

			$this->assertFalse(str_starts_with($title, 'zzTitre'), 'le titre du code');
			$this->assertFalse(str_contains($html, 'zzTexte'), 'sans le texte du réseau');
			$this->assertFalse(\learning\MailTemplateUi::hasPreview($mail), 'aucun aperçu sans le package');

		} finally {
			\Package::setList($listInitial);
		}

	}

	private function createCustomize(\structure\Structure $eStructure, string $type): void {

		// Hors de `build()`, qui juge le titre et le texte du formulaire : ce test pose ce que le réseau aurait écrit, balise comprise.
		CustomizeLib::create(new Customize([
			'structure' => $eStructure,
			'type' => $type,
			'shop' => new \shop\Shop(),
			'subject' => 'zzTitre '.$type.' @formation',
			'template' => 'zzTexte '.$type.' <b>@formation</b>.'
		]));

	}

}
?>
