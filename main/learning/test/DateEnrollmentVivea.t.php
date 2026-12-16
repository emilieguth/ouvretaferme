<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Le suivi VIVEA d'une inscription : les deux questions, le blocage et la demande d'attestation.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentVivea
 */
class DateEnrollmentViveaTest extends LearningDateFixtureTest {

	private function createLine(Course $eCourse, string $vivea = DateEnrollment::FARMER): DateEnrollment {

		$eDate = $this->createDate($eCourse, 5);

		// Hors de `build()` : il vérifierait le financement parmi ceux de la formation, et cette date
		// n'est pas ce que le cas éprouve.
		Date::model()->update($eDate, ['priceCustom' => TRUE, 'funding' => new \Set(Course::VIVEA)]);

		$eLine = $this->enrollConfirmed($eDate, $this->createPerson());
		// Hors de `build()` : il vérifierait le statut posté avec le trainee, dont aucun formulaire
		// ne change la valeur d'une ligne confirmée, et testQuestions() éprouve ce chemin.
		DateEnrollment::model()->update($eLine, ['vivea' => $vivea]);

		return $this->getLine($eLine['id']);

	}

	public function testQuestions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$build = function(array $input): array {

			$eLine = new DateEnrollment(['vivea' => NULL, 'viveaAlready' => NULL, 'viveaChanged' => NULL]);

			$fw = new \FailWatch();
			$eLine->build(['vivea', 'viveaAlready', 'viveaChanged'], $input);

			return array_column($fw->get(), 1);

		};

		$this->assertEquals([], $build(['vivea' => DateEnrollment::PUBLIC]), 'non finançable : aucune question');
		$this->assertTrue($build(['vivea' => DateEnrollment::FARMER]) !== [], 'finançable : la première est due');
		$this->assertEquals([], $build(['vivea' => DateEnrollment::FARMER, 'viveaAlready' => '0']), 'première formation : la seconde ne se pose pas');
		$this->assertTrue($build(['vivea' => DateEnrollment::FARMER, 'viveaAlready' => '1']) !== [], 'déjà formée : la seconde est due');
		$this->assertEquals([], $build(['vivea' => DateEnrollment::FARMER, 'viveaAlready' => '1', 'viveaChanged' => '0']), 'les deux réponses suffisent');

	}

	public function testPages(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(Course::REMOTE);
		$eLine = $this->createLine($eCourse);
		$id = (string)$eLine['id'];

		$this->actAs($this->createPerson());
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/dateEnrollment:updateVivea', ['id' => $id], 'GET'), 'un tiers n\'ouvre pas le panneau');
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/dateEnrollment:doMailAttestation', ['id' => $id]), 'un tiers ne demande pas l\'attestation');
		$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/dateEnrollment:doUpdateVivea', ['id' => $id, 'viveaBlock' => DateEnrollment::ATTESTATION, 'viveaCapped' => '1']), 'une personne quelconque ne pointe pas');

		$this->actAs($this->eUserAdmin);
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doUpdateVivea', ['id' => $id, 'vivea' => DateEnrollment::FARMER, 'viveaBlock' => DateEnrollment::ATTESTATION, 'viveaCapped' => '1']), 'le réseau pointe');

		$eLine = $this->getLine($eLine['id']);
		$this->assertEquals([DateEnrollment::ATTESTATION, TRUE], [$eLine['viveaBlock'], $eLine['viveaCapped']], 'le pointage est écrit');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doMailAttestation', ['id' => $id]), 'la demande part');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/dateEnrollment:doMailAttestation', ['id' => $id]), 'la suivante attend');

		// Hors de `build()` : la ligne a changé de statut depuis son blocage, ce qu'aucun formulaire
		// n'écrit d'un geste, et c'est le seul cas où le blocage doit encore se lever.
		DateEnrollment::model()->update($eLine, ['vivea' => DateEnrollment::PUBLIC]);
		$this->assertTrue($this->getLine($eLine['id'])->acceptUpdateVivea(), 'un blocage posé se lève toujours');

	}

	public function testBlockNotPersonal(): void {

		foreach(['viveaBlock', 'viveaCapped', 'viveaAttestationMailedAt'] as $property) {
			$this->assertFalse(in_array($property, DateEnrollmentLib::getPropertiesPersonal(), TRUE), $property.' ne se poste pas depuis le formulaire d\'inscription');
		}

	}

	/**
	 * `LearningDate.changeVivea()` bascule des champs que seul le formulaire d'une date porte : sur le
	 * statut d'une formation en ligne, elle lèverait au rendu et ferait tomber les `onrender` suivants
	 * de la page.
	 */
	public function testToggleOnlyOnDate(): void {

		$this->assertEquals('LearningDate.changeVivea(this)', DateEnrollmentUi::p('vivea')->attributes['onrender'] ?? NULL, 'le statut d\'une date bascule ses questions au rendu');
		$this->assertEquals('LearningDate.changeVivea(this)', DateEnrollmentUi::p('viveaAlready')->attributes['oninput'] ?? NULL, 'la première question bascule la seconde');

		foreach(['vivea', 'phone', 'birthDate', 'sex'] as $property) {
			$this->assertFalse(str_contains(json_encode(EnrollmentUi::p($property)->attributes), 'LearningDate.'), $property.' d\'une formation en ligne n\'appelle aucune bascule d\'une date');
		}

	}

	public function testMailAttestation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(Course::REMOTE);

		$eLine = $this->createLine($eCourse);
		$this->assertFalse($eLine->acceptMailAttestation(), 'pas de blocage, pas de demande');

		// Hors de `build()` : il vérifierait que le blocage est une valeur de l'enum, et il l'est.
		DateEnrollment::model()->update($eLine, ['viveaBlock' => DateEnrollment::ATTESTATION]);
		$eLine = $this->getLine($eLine['id']);
		$this->assertTrue($eLine->acceptMailAttestation(), 'bloquée pour attestation : la demande s\'ouvre');

		[$title] = DateEnrollmentLib::getMails($eLine, 'attestationAsked')[0]['content'];
		$this->assertTrue($title !== '', 'l\'e-mail se compose');

		DateEnrollmentLib::mailAttestation($eLine);
		$this->assertFalse($this->getLine($eLine['id'])->acceptMailAttestation(), 'le délai retient la suivante');

		$eLineSecond = $this->getLine($eLine['id']);
		$fw = new \FailWatch();
		DateEnrollmentLib::mailAttestation($eLineSecond);
		$this->assertTrue($fw->has('DateEnrollment::attestationRecent'), 'un second geste simultané échoue');

		$eLinePublic = $this->createLine($eCourse, DateEnrollment::PUBLIC);
		// Hors de `build()` : `DateEnrollmentLib::updateVivea()` le lève au passage en non finançable,
		// et c'est cette ligne que le cas éprouve.
		DateEnrollment::model()->update($eLinePublic, ['viveaBlock' => DateEnrollment::ATTESTATION]);
		$this->assertFalse($this->getLine($eLinePublic['id'])->acceptMailAttestation(), 'non finançable : pas de demande');

	}

	/**
	 * Le contact du mail d'attestation : à défaut d'encadrant contact, l'adresse légale du réseau.
	 */
	public function testAttestationContact(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(Course::REMOTE);
		$eStructureNetwork = \structure\StructureLib::getById($this->eStructureNetwork['id']);

		if(
			$eStructureNetwork['legalEmail'] === '' or
			SupervisorLib::getContactByCommunity($eStructureNetwork)->notEmpty()
		) {
			$this->assertFail('le repli sur l\'adresse légale ne peut pas se lire sur ce réseau');
			return;
		}

		$eLine = $this->createLine($eCourse);

		$this->assertTrue(
			str_contains($this->getAttestationMail($eLine), $eStructureNetwork['legalEmail']),
			'sans encadrant contact, le réseau'
		);

		$this->actAs($this->eUserAdmin);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/staff:doCreate', [
			'course' => (string)$eCourse['id'],
			'name' => 'Ada Contact',
			'role' => 'formatrice',
			'description' => '',
			'email' => 'zztest.ada-contact@example.org',
			'contact' => '1'
		]), 'encadrant contact');

		$this->assertTrue(
			str_contains($this->getAttestationMail($eLine), 'zztest.ada-contact@example.org'),
			'avec un encadrant contact, son adresse'
		);

	}

	private function getAttestationMail(DateEnrollment $eLine): string {
		return implode(' ', DateEnrollmentLib::getMails($this->getLine($eLine['id']), 'attestationAsked')[0]['content']);
	}

	/**
	 * Un compte fermé efface ce que la personne a dit de sa situation et le blocage qui en découle.
	 */
	public function testClosedAccount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eUser = $this->createPerson();
		$eLine = $this->createBlockedLine($eUser);

		\user\DropLib::closeNow($eUser);

		$eLine = $this->getLine($eLine['id']);

		foreach(['viveaAlready', 'viveaChanged', 'viveaBlock', 'viveaAttestationMailedAt'] as $property) {
			$this->assertEquals(NULL, $eLine[$property], $property.' effacé');
		}

		$this->assertEquals(FALSE, $eLine['viveaCapped'], 'viveaCapped effacé');

	}

	/**
	 * Une réinscription repose les questions et efface la trace de l'envoi, et garde le blocage : le
	 * réseau l'a posé sur la personne, et il n'a pas changé parce qu'elle revient.
	 */
	public function testReopen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eUser = $this->createPerson();
		$eLine = $this->createBlockedLine($eUser);

		DateEnrollmentLib::cancel($eLine, DateEnrollment::USER);

		$eLineReopened = $this->enrollRequested($eLine['date'], $eUser);

		$this->assertEquals($eLine['id'], $eLineReopened['id'], 'la même ligne');
		$this->assertEquals(DateEnrollment::ATTESTATION, $eLineReopened['viveaBlock'], 'le blocage reste');
		$this->assertEquals(NULL, $eLineReopened['linkMailedAt'], 'la trace repart à vide');
		$this->assertEquals(NULL, $eLineReopened['viveaAlready'], 'la question repart à vide');
		$this->assertEquals(NULL, $eLineReopened['viveaChanged'], 'la question repart à vide');

	}

	/**
	 * « Je ne sais pas » au statut VIVEA, posté par le formulaire d'inscription : la ligne s'écrit
	 * finançable, avec le doute, et prend la place finançable. L'équipe qui pose le statut dans le
	 * suivi VIVEA lève le doute, qu'elle garde la personne finançable ou non.
	 */
	public function testUnsure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eCourse['catalog'] = Course::ACCEPTED;
		CourseLib::updateCatalog($eCourse);

		$this->fundByVivea($eCourse);

		$eDate = $this->createDate($eCourse, 10);

		// Hors de `build()`, qui vérifierait que les places finançables sont un entier positif, ce
		// qu'elles sont : le formulaire de la date n'est pas ce que le cas éprouve.
		Date::model()->update($eDate, ['seatsVivea' => 2]);

		$enroll = function(array $input) use($eDate): array {

			$eUser = $this->createPerson();

			$this->actAs($eUser);

			$result = $this->executePage('learning/dateEnrollment:doCreate', $input + [
				'date' => (string)$eDate['id'],
				'commitment' => ['presence', 'cancel', 'conditions'],
				'structure' => '',
				'trainee' => DateEnrollment::FARMER,
			] + self::PERSONAL);

			$this->actAs($this->eUserAdmin);

			return [$result, DateEnrollmentLib::getByDateAndUser($eDate, $eUser)];

		};

		[$result] = $enroll(['vivea' => DateEnrollment::VIVEA_UNSURE, 'viveaAlready' => '0', 'commitment' => ['presence', 'conditions']]);
		$this->assertTrue($result[0] === \FailAction::class and str_contains($result[1], 'DateEnrollment::vivea.cancel'), 'comme une personne finançable, elle s\'engage à annuler au plus tôt ('.$result[1].')');

		[$result] = $enroll(['vivea' => DateEnrollment::VIVEA_UNSURE]);
		$this->assertTrue($result[0] === \FailAction::class and str_contains($result[1], 'DateEnrollment::viveaAlready.required'), 'comme une personne finançable, elle dit si elle a déjà suivi une formation VIVEA ('.$result[1].')');

		[$result, $eLine] = $enroll(['vivea' => DateEnrollment::VIVEA_UNSURE, 'viveaAlready' => '0']);
		$this->assertEquals([\ReloadAction::class, NULL], $result, 'l\'inscription passe');
		$this->assertEquals([DateEnrollment::FARMER, TRUE, FALSE], [$eLine['vivea'], $eLine['viveaUnsure'], $eLine['viveaAlready']], 'finançable, avec le doute');

		$eDateCounted = DateLib::getById($eDate['id']);
		DateEnrollmentLib::fillCounts(new \Collection([$eDateCounted]));
		$this->assertEquals(1, $eDateCounted['takenVivea'], 'elle prend une place finançable');

		[$result, $eLineSure] = $enroll(['vivea' => DateEnrollment::FARMER, 'viveaAlready' => '0']);
		$this->assertEquals([\ReloadAction::class, NULL, FALSE], [...$result, $eLineSure['viveaUnsure']], 'une personne qui se dit finançable n\'a pas de doute');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doUpdateVivea', ['id' => (string)$eLine['id'], 'vivea' => DateEnrollment::PUBLIC, 'viveaCapped' => '0']), 'l\'équipe la passe en non finançable');
		$eLine = $this->getLine($eLine['id']);
		$this->assertEquals([DateEnrollment::PUBLIC, FALSE], [$eLine['vivea'], $eLine['viveaUnsure']], 'non finançable, le doute levé');

		[$result, $eLineKept] = $enroll(['vivea' => DateEnrollment::VIVEA_UNSURE, 'viveaAlready' => '0']);
		$this->assertEquals(TRUE, $eLineKept['viveaUnsure'], 'décor : une seconde personne qui ne sait pas');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doUpdateVivea', ['id' => (string)$eLineKept['id'], 'vivea' => DateEnrollment::FARMER, 'viveaCapped' => '0']), 'l\'équipe la confirme finançable');
		$eLineKept = $this->getLine($eLineKept['id']);
		$this->assertEquals([DateEnrollment::FARMER, FALSE], [$eLineKept['vivea'], $eLineKept['viveaUnsure']], 'finançable, le doute levé');

	}

	/**
	 * La reprise de la migration, bornée à la date du cas : une personne confirmée garde sa lecture du
	 * lien, une demande et une ligne annulée n'en reçoivent pas. Le SQL est recopié de
	 * `migration/2026-11-02-learning-vivea-suivi.md`, qui disparait une fois joué.
	 */
	public function testBackfill(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eCourse = $this->seed(Course::REMOTE);
		$eDate = $this->createDate($eCourse, 5);

		$eLineConfirmed = $this->enrollConfirmed($eDate, $this->createPerson());
		$eLineRequested = $this->enrollRequested($eDate, $this->createPerson());

		$mailedAt = '2026-01-15 10:00:00';

		// Hors de `build()` : seul l'envoi pose cette date sur la ligne, et l'état d'avant la migration
		// n'est plus productible, puisque cet envoi écrit aussi la trace de chaque personne.
		Date::model()->update($eDate, ['linkMailedAt' => $mailedAt]);
		DateEnrollment::model()->whereDate($eDate)->update(['linkMailedAt' => NULL]);

		$base = DateEnrollment::model()->getDatabase();

		DateEnrollment::model()->pdo()->exec('UPDATE '.$base.'.learningDateEnrollment e JOIN '.$base.'.learningDate d ON d.id = e.date SET e.linkMailedAt = d.linkMailedAt WHERE e.status = "confirmed" AND d.linkMailedAt IS NOT NULL AND d.id = '.$eDate['id']);

		$this->assertEquals($mailedAt, $this->getLine($eLineConfirmed['id'])['linkMailedAt'], 'la personne confirmée');
		$this->assertEquals(NULL, $this->getLine($eLineRequested['id'])['linkMailedAt'], 'la demande');

	}

	/**
	 * Une personne servie, bloquée pour attestation, après avoir répondu qu'elle avait déjà suivi une
	 * formation cette année.
	 */
	private function createBlockedLine(\user\User $eUser): DateEnrollment {

		$eDate = $this->createDate($this->seed(Course::REMOTE), 5);

		// Hors de `build()` : le financement et cet état de la ligne se posent ensemble pour le cas,
		// le formulaire et l'envoi sont éprouvés dans testQuestions() et DateLinkVivea.t.php.
		Date::model()->update($eDate, ['priceCustom' => TRUE, 'funding' => new \Set(Course::VIVEA)]);

		$eLine = $this->enrollConfirmed($eDate, $eUser);

		DateEnrollment::model()->update($eLine, [
			'viveaAlready' => TRUE,
			'viveaChanged' => FALSE,
			'viveaBlock' => DateEnrollment::ATTESTATION,
			'viveaCapped' => TRUE,
			'viveaAttestationMailedAt' => \Clock::datetime(),
			'linkMailedAt' => \Clock::datetime()
		]);

		return $this->getLine($eLine['id']);

	}

}
?>
