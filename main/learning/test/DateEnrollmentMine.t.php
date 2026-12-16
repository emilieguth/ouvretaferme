<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Ce que la personne inscrite à une date lit de sa place (G199e) : les annulées qui restent dans
 * « Mes inscriptions » jusqu'à la fin de leur date, l'annulation faite depuis cette liste qui y garde
 * la ligne, sa place que la carte d'une formation datée dit avec le jour de sa date, le prix qu'elle
 * réglera au réseau, que le formulaire rappelle avant l'envoi, et le retour vers sa demande que
 * l'écran qui suit l'envoi ne donne qu'à un compte connecté.
 *
 * Décor : le réseau G3 et sa ferme rattachée (`LearningNetworkFixtureTest`), des formations sur
 * place ouvertes aux membres, et le lecteur fictif membre du réseau. Tout s'écrit dans la transaction
 * du test.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentMine
 */
class DateEnrollmentMineTest extends LearningDateFixtureTest {

	/**
	 * Une ligne annulée par le réseau reste dans la lecture de Mes formations jusqu'à la fin de sa date,
	 * avec qui l'a annulée, et la lecture des seules lignes ouvertes ne la rend pas.
	 */
	public function testCanceledUntilEnd(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$eDate = $this->createDate($eCourse, 5);
		$eDateEnrollment = $this->enrollConfirmed($eDate, $this->eUserReader);

		// La ligne d'une autre personne, annulée elle aussi, ne vient pas dans la liste du lecteur
		$eDateEnrollmentOther = $this->enrollConfirmed($eDate, $this->createPerson());
		DateEnrollmentLib::cancel($eDateEnrollmentOther, DateEnrollment::COMMUNITY);

		DateEnrollmentLib::cancel($this->getLine($eDateEnrollment['id']), DateEnrollment::COMMUNITY);

		$lines = fn(\Collection $cDateEnrollment): array => $cDateEnrollment->getColumn('id');

		$this->assertEquals([], $lines(DateEnrollmentLib::getUpcomingByUser($this->eUserReader)), 'les lignes ouvertes seules');

		$cDateEnrollment = DateEnrollmentLib::getUpcomingByUser($this->eUserReader, withCanceled: TRUE);

		$this->assertEquals([$eDateEnrollment['id']], $lines($cDateEnrollment), 'l\'annulée reste dans Mes formations');

		if($cDateEnrollment->notEmpty()) {
			$this->assertEquals([DateEnrollment::CANCELED, DateEnrollment::COMMUNITY], [$cDateEnrollment->first()['status'], $cDateEnrollment->first()['canceledBy']], 'avec qui l\'a annulée');
			$this->assertTrue($cDateEnrollment->first()['canceledAt'] !== NULL, 'et quand');
		}

		$this->moveDate($eDate, -2);

		$this->assertEquals([], $lines(DateEnrollmentLib::getUpcomingByUser($this->eUserReader, withCanceled: TRUE)), 'la date finie, elle quitte la liste');

	}

	/**
	 * Une ligne annulée sans jeton, venue du panneau du membre, ne mène nulle part depuis Mes formations :
	 * la page de la date rouvrirait le formulaire d'inscription. Une ligne ouverte garde son adresse.
	 */
	public function testCanceledWithoutLink(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$eDateEnrollmentOpen = $this->enrollRequested($this->createDate($eCourse, 5), $this->eUserReader);
		$eDateEnrollmentCanceled = $this->enrollConfirmed($this->createDate($eCourse, 8), $this->eUserReader);
		DateEnrollmentLib::cancel($eDateEnrollmentCanceled, DateEnrollment::COMMUNITY);

		$this->actAs($this->eUserReader);
		$data = $this->executeView('mes-formations', []);

		if($this->assertDecorPresent($data instanceof \stdClass, 'Mes formations s\'ouvre pour le lecteur') === FALSE) {
			return;
		}

		$urls = [];

		foreach($data->cDateEnrollment as $eDateEnrollment) {
			$urls[$eDateEnrollment['id']] = DateEnrollmentUi::urlMine($eDateEnrollment);
		}

		$this->assertTrue(($urls[$eDateEnrollmentOpen['id']] ?? NULL) !== NULL, 'la demande ouverte mène à sa date');
		$this->assertTrue(array_key_exists($eDateEnrollmentCanceled['id'], $urls) and $urls[$eDateEnrollmentCanceled['id']] === NULL, 'la ligne annulée sans jeton ne mène nulle part');

	}

	/**
	 * Annulée depuis Mes formations, une demande y reste, et la liste se redessine sans recharger la
	 * page : elle n'est plus jamais vide après une annulation.
	 */
	public function testCancelFromMine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$eDateEnrollment = $this->enrollRequested($this->createDate($eCourse, 5), $this->eUserReader);

		$this->actAs($this->eUserReader);

		$data = NULL;
		$result = $this->executePage('learning/dateEnrollment:doCancel', ['id' => (string)$eDateEnrollment['id'], 'origin' => 'mine'], data: $data);

		$this->assertEquals(\ViewAction::class, $result[0], 'la liste se redessine');
		$this->assertEquals(DateEnrollment::CANCELED, $this->getLine($eDateEnrollment['id'])['status'], 'la demande est annulée');

		if($data instanceof \stdClass and property_exists($data, 'cDateEnrollment')) {
			$this->assertEquals([$eDateEnrollment['id']], $data->cDateEnrollment->getColumn('id'), 'la ligne annulée y reste');
		} else {
			$this->assertFail('la liste redessinée manque');
		}

	}

	/**
	 * La place que la carte d'une formation datée dit : la confirmée d'abord, sinon la demande ou
	 * l'attente, chacune avec le jour de sa date ; rien pour une place annulée, que la carte invite à
	 * reprendre.
	 */
	public function testCardPlace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourseConfirmed] = $this->seedCourse(quiz: FALSE);
		[$eCourseRequested] = $this->seedCourse(quiz: FALSE, first: FALSE);
		[$eCourseCanceled] = $this->seedCourse(quiz: FALSE, first: FALSE);

		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$eDateRequested = $this->createDate($eCourseConfirmed, 5);
		$eDateConfirmed = $this->createDate($eCourseConfirmed, 12);
		$this->enrollRequested($eDateRequested, $this->eUserReader);
		$this->enrollConfirmed($eDateConfirmed, $this->eUserReader);

		$eDateRequestedOnly = $this->createDate($eCourseRequested, 8);
		$this->enrollRequested($eDateRequestedOnly, $this->eUserReader);

		DateEnrollmentLib::cancel($this->enrollConfirmed($this->createDate($eCourseCanceled, 6), $this->eUserReader), DateEnrollment::COMMUNITY);

		$cCourse = new \Collection();

		foreach([$eCourseConfirmed, $eCourseRequested, $eCourseCanceled] as $eCourse) {
			$cCourse[$eCourse['id']] = $this->getCourse($eCourse['id']);
		}

		ShareLib::fillProposed($this->eUserReader, $cCourse);

		$place = fn(Course $eCourse): array => $eCourse['eDateEnrollment']->empty()
			? []
			: [$eCourse['eDateEnrollment']['status'], $eCourse['eDateEnrollment']['date']['startAt']];

		$this->assertEquals([DateEnrollment::CONFIRMED, DateLib::getById($eDateConfirmed['id'])['startAt']], $place($cCourse[$eCourseConfirmed['id']]), 'la place confirmée, et non la demande à une autre date');
		$this->assertEquals([DateEnrollment::REQUESTED, DateLib::getById($eDateRequestedOnly['id'])['startAt']], $place($cCourse[$eCourseRequested['id']]), 'la demande');
		$this->assertEquals([], $place($cCourse[$eCourseCanceled['id']]), 'aucune place annulée');

	}

	/**
	 * Le formulaire rappelle le prix d'une place réglée au réseau tant que l'envoi mène à une place :
	 * ni en liste d'attente, ni sur une date gratuite, ni sur une date que la personne paie en ligne.
	 */
	public function testPaymentOffline(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->customizeDate($this->createDate($eCourse, 5), ['price' => 120.0, 'priceFunded' => NULL]);

		$this->assertDecorPresent($eDate['offer'] !== Date::TRAINEE, 'une date réglée au réseau');

		$offline = function(Date $eDate, string $status): array {

			$eDateEnrollment = DateEnrollmentLib::getPublicCreateElement(DateLib::getById($eDate['id']), $this->eStructureNetwork, new \user\User());
			DateEnrollmentLib::fillPaymentOffline($eDateEnrollment, $status);

			return [$eDateEnrollment['paymentOffline'], $eDateEnrollment['paymentOfflineSubscribed']];

		};

		$this->assertEquals([120.0, NULL], $offline($eDate, DateEnrollment::REQUESTED), 'une demande sur une date à 120 €');
		$this->assertEquals([120.0, NULL], $offline($eDate, DateEnrollment::CONFIRMED), 'une place confirmée d\'office');
		$this->assertEquals([NULL, NULL], $offline($eDate, DateEnrollment::WAITING), 'la liste d\'attente ne paie rien à l\'envoi');

		$eDateFree = $this->customizeDate($this->createDate($eCourse, 6), ['price' => 0.0, 'priceFunded' => NULL]);
		$this->assertEquals([NULL, NULL], $offline($eDateFree, DateEnrollment::REQUESTED), 'une date gratuite');

		// L'offre posée sans `build()`, qui demanderait la connexion de paiement du réseau : le cas éprouve
		// seulement que le prix payé en ligne n'est pas rappelé comme réglé au réseau.
		$eDateTrainee = DateLib::getById($eDate['id']);
		$eDateTrainee['offer'] = Date::TRAINEE;
		DateLib::update($eDateTrainee, ['offer']);

		$this->assertEquals([NULL, NULL], $offline($eDate, DateEnrollment::REQUESTED), 'une date payée en ligne');

	}

	/**
	 * L'écran qui suit l'envoi mène un compte connecté à sa demande, par l'adresse nue de la date ; une
	 * ligne sans compte n'y reçoit pas ce lien, qui dirait si l'adresse tapée a un compte.
	 */
	public function testSentLink(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);
		$this->join($this->eUserReader, $this->eStructureNetwork, 'member');

		$eDate = $this->createDate($eCourse, 5);
		$eDateEnrollment = $this->enrollRequested($eDate, $this->eUserReader);

		$eStructure = \structure\StructureLib::getById($this->eStructureNetwork['id']);
		$eCommunity = \structure\CommunityLib::getByStructure($eStructure);

		$sent = function(DateEnrollment $eDateEnrollment) use($eStructure, $eCommunity): string {

			DateEnrollmentLib::fillCounts(new \Collection([$eDateEnrollment['date']]));
			DateEnrollmentLib::fillLessons(new \Collection([$eDateEnrollment]));
			DateEnrollmentLib::fillAccount($eDateEnrollment);

			return new DatePublicUi($eStructure, $eCommunity, FALSE)->getSent($eDateEnrollment);

		};

		$href = 'href="'.DatePublicUi::urlDate($eCommunity, $eDate).'"';

		$this->actAs($this->eUserReader);
		$this->assertTrue(str_contains($sent($this->getLine($eDateEnrollment['id'])), $href), 'un compte connecté retrouve sa demande');

		$this->actAs(new \user\User());
		$eDateEnrollmentPublic = $this->enrollPublicConfirmed($this->createDate($eCourse, 6), 'zztest.envoi-g199e@example.org');
		$this->assertFalse(str_contains($sent($eDateEnrollmentPublic), 'href="'.DatePublicUi::urlDate($eCommunity, $eDateEnrollmentPublic['date']).'"'), 'une ligne sans compte, aucun lien vers la date');

	}

}
?>
