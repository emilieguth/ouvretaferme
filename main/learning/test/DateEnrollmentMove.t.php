<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'équipe déplace une inscription vers une autre date de la même formation
 * (`dateEnrollment:doMove`, lot G127) : la même ligne change de date, confirmée, et un seul e-mail
 * part à la personne. La place quittée suit la règle de l'annulation. Une date fermée, où la
 * personne est déjà inscrite, ou où sa ligne annulée est payée, se refuse ; sa ligne annulée y est
 * remplacée sinon. Une date en pause ou pleine reçoit la personne, l'équipe en est avertie (lot
 * G137). Une place réglée, en ligne ou en espèces, ne se déplace pas.
 *
 * Le réseau est G3, dont le compte `USER_ADMIN` est conseiller le temps du test, et les adresses sont en
 * `example.org` : en dev, `SendLib` n'écrit rien pour elles, et l'e-mail se lit par
 * `DateEnrollmentLib::getMails()`. Tout s'écrit dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentMove
 */
class DateEnrollmentMoveTest extends LearningDateFixtureTest {

	/**
	 * La ligne garde son id, son jeton et sa personne, passe sur la date choisie, confirmée, et
	 * l'e-mail « moved » lui donne la nouvelle date, l'ancienne barrée. Aucune adresse réelle
	 * n'est écrite.
	 */
	public function testSameLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDateFrom, $eDateTo] = $this->seedDates();

		$eUser = $this->createPerson();
		$e = $this->enrollConfirmed($eDateFrom, $eUser);

		$data = $this->executeView('learning/dateEnrollment:move', ['id' => $e['id']]);
		$this->assertEquals([$eDateTo['id']], $data->cDate->getIds(), 'le panneau propose l\'autre date de la formation');
		$this->assertEquals(NULL, $data->cDate[$eDateTo['id']]['moveRefusal'], 'ouverte au déplacement');

		$data = $this->executeView('learning/dateEnrollment:doMovePreview', ['id' => $e['id'], 'date' => $eDateTo['id']], 'POST');
		[$subject] = $data->mail;
		$this->assertEquals('Votre inscription change de date', $subject, 'l\'aperçu montre l\'e-mail du déplacement');

		$sent = $this->getLastMail();

		$this->assertEquals([\ReloadAction::class, NULL], $this->move($e, $eDateTo), 'le déplacement passe');

		$eDateEnrollmentMoved = $this->getLine($e['id']);

		$this->assertTrue($eDateEnrollmentMoved['date']->is($eDateTo), 'la même ligne, sur la nouvelle date');
		$this->assertEquals([DateEnrollment::CONFIRMED, $e['token'], $eUser['id']], [$eDateEnrollmentMoved['status'], $eDateEnrollmentMoved['token'], $eDateEnrollmentMoved['user']['id']], 'confirmée, son jeton et sa personne gardés');
		$this->assertTrue(DateEnrollmentLib::getByDateAndUser($eDateFrom, $eUser)->empty(), 'plus rien sur la date quittée');
		$this->assertEquals($sent, $this->getLastMail(), 'aucune adresse réelle écrite');

		$eDateEnrollmentMoved['eDateFrom'] = $eDateFrom;
		$mails = DateEnrollmentLib::getMails($eDateEnrollmentMoved, 'moved');

		$this->assertEquals([$eUser['email']], array_column($mails, 'to'), 'un seul e-mail, à la personne');

		// L'e-mail est un document remis à la personne : la date quittée s'y lit barrée.
		$this->assertTrue(str_contains($mails[0]['content'][2], '<s>'.DateUi::getDays($eDateFrom).'</s>'), 'l\'ancienne date barrée');

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->move($this->getLine($e['id']), $eDateTo), 'un second envoi de la même demande ne fait rien');

	}

	/**
	 * La place quittée revient à la première personne en attente, sur un réseau qui donne les places
	 * libérées d'office, comme à l'annulation.
	 */
	public function testAdvanceWaiting(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setAdvanceWaiting(TRUE);

		[$eCourse, $eDateFrom, $eDateTo] = $this->seedDates();

		$this->setSeats($eDateFrom, 1, TRUE);

		[$eUserA, $eUserB] = [$this->createPerson(), $this->createPerson()];

		$eDateEnrollmentA = $this->enrollConfirmed($eDateFrom, $eUserA);
		// Le chemin d'`enrollRequested()`, qui attend une place libre : la date complète met B en attente.
		$eDateEnrollmentB = DateEnrollmentLib::getCreateElement($eDateFrom, $eUserB);
		$eDateEnrollmentB['structure'] = new \structure\Structure();
		$eDateEnrollmentB['trainee'] = DateEnrollment::FARMER;
		$eDateEnrollmentB['committedAt'] = \Clock::datetime();

		DateEnrollmentLib::create($eDateEnrollmentB);

		$this->assertEquals(DateEnrollment::WAITING, $this->getLine($eDateEnrollmentB['id'])['status'], 'décor : B attend');

		$data = $this->executeView('learning/dateEnrollment:doMovePreview', ['id' => $eDateEnrollmentA['id'], 'date' => $eDateTo['id']], 'POST');
		$this->assertTrue($data->eDateEnrollment['advancesWaiting'], 'le panneau le dit');

		$this->assertEquals([\ReloadAction::class, NULL], $this->move($eDateEnrollmentA, $eDateTo), 'A passe sur l\'autre date');

		$this->assertTrue(in_array($this->getLine($eDateEnrollmentB['id'])['status'], [DateEnrollment::CONFIRMED, DateEnrollment::REQUESTED], TRUE), 'la place de A revient à B');

	}

	/**
	 * Ce qui ferme une date au déplacement se refuse par la route, même postée à la main.
	 */
	public function testRefusals(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDateFrom, $eDateTo] = $this->seedDates();

		$eUser = $this->createPerson();
		$e = $this->enrollConfirmed($eDateFrom, $eUser);

		$this->assertEquals([\FailAction::class, 'DateEnrollment::date.check'], $this->executePage('learning/dateEnrollment:doMove', ['id' => (string)$e['id']]), 'sans date choisie');

		// Le refus se pose sur le groupe que son nom désigne (`[data-wrapper~="date"]`), celui des dates
		// proposées, et non dans le bandeau.
		$data = $this->executeView('learning/dateEnrollment:move', ['id' => $e['id']]);

		$this->assertEquals(1, preg_match(
			'/<div[^>]*data-wrapper="date"[^>]*>(?:(?!data-wrapper=).)*name="date"/s',
			new DateEnrollmentUi()->move($data->e, $data->cDate)->body
		), 'le refus de la date se range sous ses boutons');

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->move($e, $eDateFrom), 'pas sur sa propre date');

		[$eCourseOther] = $this->seedCourse(quiz: FALSE, first: FALSE);
		$eDateOther = $this->createDate($eCourseOther, 30);

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->move($e, $eDateOther), 'pas sur une date d\'une autre formation');

		$this->enrollConfirmed($eDateTo, $eUser);
		$this->assertEquals([\FailAction::class, 'DateEnrollment::move.enrolled'], $this->move($e, $eDateTo, $wrappers), 'déjà inscrite à cette date');
		$this->assertEquals(['DateEnrollment::move.enrolled' => 'date'], $wrappers, 'le refus se range sous le champ de la date, pas dans le bandeau');

		$this->assertEquals($eDateFrom['id'], $this->getLine($e['id'])['date']['id'], 'la ligne n\'a pas bougé');

	}

	/**
	 * Une date en pause, celle de sa formation, ou pleine reçoit la personne : l'équipe en est avertie
	 * au panneau (`Date::getEnrollAlerts()`), et la route l'accepte. La date pleine prend une personne de
	 * plus que ses places. Une date en pause et pleine dit les deux.
	 */
	public function testAlerts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDateFrom, $eDateTo] = $this->seedDates();
		$eDateOther = $this->createDate($eCourse, 30);

		// Hors de `build()` : la pause d'une date se pose depuis sa liste, que le cas n'éprouve pas.
		Date::model()->update($eDateTo, ['enrollmentPaused' => TRUE]);

		$e = $this->enrollConfirmed($eDateFrom, $this->createPerson());

		$data = $this->executeView('learning/dateEnrollment:move', ['id' => $e['id']]);
		$this->assertEquals([NULL, ['paused'], TRUE], [$data->cDate[$eDateTo['id']]['moveRefusal'], $data->cDate[$eDateTo['id']]->getEnrollAlerts(), $data->e['moveOpen']], 'la date en pause se choisit, avec son alerte');

		$this->assertEquals([\ReloadAction::class, NULL], $this->move($e, $eDateTo), 'une date en pause reçoit la personne');
		$this->assertTrue($this->getLine($e['id'])['date']->is($eDateTo), 'la ligne est sur la date en pause');

		// La date complète : une place, prise par une autre personne, liste d'attente ouverte.
		$this->setSeats($eDateOther, 1, TRUE);
		$this->enrollConfirmed($eDateOther, $this->createPerson());

		$data = $this->executeView('learning/dateEnrollment:move', ['id' => $e['id']]);
		$this->assertEquals([NULL, ['noSeat']], [$data->cDate[$eDateOther['id']]['moveRefusal'], $data->cDate[$eDateOther['id']]->getEnrollAlerts()], 'la date pleine se choisit, avec son alerte');

		$this->assertEquals([\ReloadAction::class, NULL], $this->move($this->getLine($e['id']), $eDateOther), 'une date pleine reçoit la personne');

		$eDateCounted = DateLib::getById($eDateOther['id']);
		DateEnrollmentLib::fillCounts(new \Collection([$eDateCounted]));

		$this->assertEquals([2, 1], [$eDateCounted['taken'], $eDateCounted['seats']], 'une personne de plus que ses places');

		// Hors de `build()`, comme la pause de la date.
		Course::model()->update($eCourse, ['enrollmentPaused' => TRUE]);

		$data = $this->executeView('learning/dateEnrollment:move', ['id' => $e['id']]);
		$this->assertEquals(['paused'], $data->cDate[$eDateFrom['id']]->getEnrollAlerts(), 'la pause de la formation avertit sur chaque date');

		$this->assertEquals([\ReloadAction::class, NULL], $this->move($this->getLine($e['id']), $eDateFrom), 'la formation en pause reçoit la personne');

		// La date de nouveau pleine, sous la pause de sa formation : l'une ne cache pas l'autre.
		$data = $this->executeView('learning/dateEnrollment:move', ['id' => $e['id']]);
		$this->assertEquals([NULL, ['paused', 'noSeat']], [$data->cDate[$eDateOther['id']]['moveRefusal'], $data->cDate[$eDateOther['id']]->getEnrollAlerts()], 'la date en pause et pleine dit les deux');

	}

	/**
	 * Une place réglée en ligne garde sa date : le geste est fermé, la fiche le dit.
	 */
	public function testPaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDateFrom, $eDateTo] = $this->seedDates();

		$e = $this->enrollConfirmed($eDateFrom, $this->createPerson());

		$data = $this->executeView('learning/dateEnrollment:get', ['id' => $e['id']]);
		$this->assertFalse($data->e['paidSale'], 'sans vente, la fiche laisse déplacer la place');

		// Hors de `build()` : `paidAt` ne se pose qu'au retour du paiement, que le cas n'éprouve pas.
		DateEnrollment::model()->update($e, ['price' => 30.0, 'paidAt' => \Clock::datetime()]);

		$e = $this->getLine($e['id']);

		$this->assertFalse($e->acceptMove(), 'une place payée ne se déplace pas');
		$this->assertEquals([\NotExpectedAction::class, NULL], $this->move($e, $eDateTo), 'même postée à la main');

	}

	/**
	 * La ligne annulée de la personne sur la date d'arrivée laisse sa place à la ligne déplacée, sans
	 * e-mail ; payée, elle ferme la date, son remboursement étant à l'équipe.
	 */
	public function testReplacesCanceled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDateFrom, $eDateTo] = $this->seedDates();

		$eUser = $this->createPerson();
		$e = $this->enrollConfirmed($eDateFrom, $eUser);

		$eDateEnrollmentCanceled = $this->enrollConfirmed($eDateTo, $eUser);
		DateEnrollmentLib::cancel($eDateEnrollmentCanceled, DateEnrollment::COMMUNITY);

		// Hors de `build()` : `paidAt` ne se pose qu'au retour du paiement, que le cas n'éprouve pas.
		DateEnrollment::model()->update($eDateEnrollmentCanceled, ['price' => 30.0, 'paidAt' => \Clock::datetime()]);

		$this->assertEquals([\FailAction::class, 'DateEnrollment::move.replacedPaid'], $this->move($e, $eDateTo, $wrappers), 'sa ligne annulée et payée ferme la date');
		$this->assertEquals(['DateEnrollment::move.replacedPaid' => 'date'], $wrappers, 'sous le champ de la date');

		DateEnrollment::model()->update($eDateEnrollmentCanceled, ['price' => NULL, 'paidAt' => NULL]);

		$this->assertEquals([\ReloadAction::class, NULL], $this->move($e, $eDateTo), 'sa ligne annulée est remplacée');

		$this->assertTrue($this->getLine($eDateEnrollmentCanceled['id'])->empty(), 'la ligne annulée est partie');
		$this->assertTrue($this->getLine($e['id'])['date']->is($eDateTo), 'la ligne déplacée a pris sa date');

	}

	/**
	 * Ce que `getMoveRefusal()` dit d'une date passée, annulée, et d'une ligne annulée d'un autre
	 * compte à la même adresse, que l'équipe ne touche pas.
	 */
	public function testMoveRefusal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDateFrom, $eDateTo] = $this->seedDates();

		$e = $this->enrollConfirmed($eDateFrom, $this->createPerson());

		$getDate = function(array $values) use($eDateTo): Date {

			$eDate = DateLib::getById($eDateTo['id']);
			DateEnrollmentLib::fillCounts(new \Collection([$eDate]));
			$eDate['cDateEnrollmentPerson'] = new \Collection();
			$eDate['structureEnrolled'] = FALSE;

			return $eDate->merge($values);

		};

		$this->assertEquals(NULL, DateEnrollmentLib::getMoveRefusal($e, $getDate([])), 'la date à venir est ouverte');
		$this->assertEquals('closed', DateEnrollmentLib::getMoveRefusal($e, $getDate(['endAt' => $this->day(-1).' 17:00:00'])), 'une date passée');
		$this->assertEquals('closed', DateEnrollmentLib::getMoveRefusal($e, $getDate(['status' => Date::CANCELED])), 'une date annulée');

		$eDateEnrollmentOther = new DateEnrollment([
			'status' => DateEnrollment::CANCELED,
			'user' => $this->createPerson(),
			'paidAt' => NULL
		]);

		$this->assertEquals('move.emailEnrolled', DateEnrollmentLib::getMoveRefusal($e, $getDate(['cDateEnrollmentPerson' => new \Collection([$eDateEnrollmentOther])])), 'la ligne annulée d\'un autre compte à la même adresse');

		$data = $this->executeView('learning/dateEnrollment:move', ['id' => $e['id']]);
		$this->assertTrue($data->e['moveOpen'], 'une date accueille la personne : le panneau propose de déplacer');

		// Hors de `build()` : la pause se pose par son propre geste, que ce cas n'éprouve pas.
		Date::model()->update($eDateTo, ['enrollmentPaused' => TRUE]);

		$data = $this->executeView('learning/dateEnrollment:move', ['id' => $e['id']]);
		$this->assertEquals([NULL, TRUE], [$data->cDate[$eDateTo['id']]['moveRefusal'], $data->e['moveOpen']], 'la seule autre date en pause l\'accueille');

		// Le seul refus qui reste est celui de la personne : déjà inscrite, la date ne l'accueille pas.
		// L'inscription du décor passe par la page publique, que la pause ferme : elle se lève hors de
		// `build()`, comme elle s'est posée.
		Date::model()->update($eDateTo, ['enrollmentPaused' => FALSE]);
		$this->enrollConfirmed($eDateTo, $e['user']);

		$data = $this->executeView('learning/dateEnrollment:move', ['id' => $e['id']]);
		$this->assertEquals(['move.enrolled', FALSE], [$data->cDate[$eDateTo['id']]['moveRefusal'], $data->e['moveOpen']], 'la seule autre date l\'a déjà : aucune ne l\'accueille');

	}

	/**
	 * Un refus de la date choisie s'affiche sous le champ « Nouvelle date », seul champ du panneau, et
	 * non dans le bandeau : à la route, et sous le verrou de `move()` quand la date change entre le
	 * choix et l'envoi.
	 */
	public function testRefusalWrapper(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDateFrom, $eDateTo] = $this->seedDates();

		$eUser = $this->createPerson();
		$e = $this->enrollConfirmed($eDateFrom, $eUser);

		$eDateEnrollmentOther = $this->enrollConfirmed($eDateTo, $eUser);
		DateEnrollmentLib::cancel($eDateEnrollmentOther, DateEnrollment::COMMUNITY);

		// Hors de `build()` : une ligne annulée d'un autre compte à la même adresse naît du
		// rattachement d'une adresse à un compte, que ce cas n'éprouve pas. L'adresse posée sur la
		// ligne déplacée la fait retrouver par `applyPerson()`.
		DateEnrollment::model()->update($e, ['email' => $eUser['email']]);
		DateEnrollment::model()->update($eDateEnrollmentOther, ['user' => $this->createPerson(), 'email' => $eUser['email']]);

		$e = $this->getLine($e['id']);

		$this->assertEquals([\FailAction::class, 'DateEnrollment::move.emailEnrolled'], $this->move($e, $eDateTo, $wrappers), 'la ligne annulée d\'un autre compte à la même adresse ferme la date');
		$this->assertEquals(['DateEnrollment::move.emailEnrolled' => 'date'], $wrappers, 'sous le champ de la date : le refus tient à la date choisie, le panneau n\'a pas de champ pour la personne');

		// Hors de `build()`, comme l'adresse s'est posée : la ligne de l'autre compte quitte la personne.
		DateEnrollment::model()->update($eDateEnrollmentOther, ['email' => 'zztest.autre-compte@example.org']);

		// La date choisie au panneau est ouverte, puis la personne y est inscrite avant l'envoi
		$eDateArrival = DateLib::getById($eDateTo['id']);
		DateEnrollmentLib::fillMoveDate($e, $eDateArrival);

		$this->assertEquals(NULL, $eDateArrival['moveRefusal'], 'décor : la date est ouverte au choix');

		$eDateEnrollmentMoving = DateEnrollmentLib::getMoveElement($e, $eDateArrival);

		$this->enrollConfirmed($eDateTo, $eUser);

		$fw = new \FailWatch();

		DateEnrollmentLib::move($eDateEnrollmentMoving);

		$this->assertEquals([['DateEnrollment::move.enrolled', 'date']], array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get()), 'sous le verrou, le refus vise aussi le champ de la date');
		$this->assertTrue($this->getLine($e['id'])['date']->is($eDateFrom), 'la ligne n\'a pas bougé');

	}

	/**
	 * Une personne finançable qui arrive sur une date dont les places VIVEA sont prises y part en
	 * non finançable, au prix de ce statut, comme le panneau le lui pose : l'aperçu et l'envoi
	 * partent du même statut. L'envoi d'un prix dû suppose le paiement en ligne, que
	 * commercialisation/payment/test/DateEnrollmentPayment.t.php éprouve.
	 */
	public function testViveaFull(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDateFrom, $eDateTo] = $this->seedDates();

		// Hors de `build()` : il vérifierait le financement parmi ceux de la formation, et ces dates
		// ne sont pas ce que le cas éprouve.
		Date::model()->update($eDateFrom, ['priceCustom' => TRUE, 'funding' => new \Set(Course::VIVEA)]);
		Date::model()->update($eDateTo, ['priceCustom' => TRUE, 'funding' => new \Set(Course::VIVEA), 'seatsVivea' => 0, 'offer' => Date::TRAINEE, 'priceFunded' => 0.0, 'price' => 150.0]);

		$e = $this->enrollConfirmed($eDateFrom, $this->createPerson());
		// Hors de `build()` : aucun formulaire ne change le statut d'une ligne confirmée sans repasser
		// par les questions VIVEA, que DateEnrollmentVivea éprouve.
		DateEnrollment::model()->update($e, ['vivea' => DateEnrollment::FARMER]);
		$e = $this->getLine($e['id']);

		$eDateArrival = DateLib::getById($eDateTo['id']);
		DateEnrollmentLib::fillMoveDate($e, $eDateArrival);

		$this->assertTrue($eDateArrival->isViveaFull(), 'les places VIVEA de l\'arrivée sont prises');

		$eDateEnrollmentMoving = DateEnrollmentLib::getMoveElement($e, $eDateArrival);

		$this->assertEquals([DateEnrollment::PUBLIC, 150.0], [$eDateEnrollmentMoving['vivea'], $eDateEnrollmentMoving['price']], 'non finançable, au prix de ce statut');

		// Au choix de la date, rien n'est posté : l'aperçu est celui de l'élément que le panneau rend.
		$data = $this->executeView('learning/dateEnrollment:doMovePreview', ['id' => $e['id'], 'date' => $eDateTo['id']], 'POST');

		$this->assertEquals([DateEnrollment::PUBLIC, 150.0, FALSE], [$data->eDateEnrollment['vivea'], $data->eDateEnrollment['price'], $data->eDateEnrollment['priceCustom']], 'l\'aperçu part du statut que l\'envoi postera');

	}

	/**
	 * Un nom à apostrophe, dans le titre du panneau et dans ce que le geste fera : `getName()` rend
	 * déjà le nom encodé, une seule fois.
	 */
	public function testApostropheName(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse, $eDateFrom, $eDateTo] = $this->seedDates();

		$eUser = $this->createPerson();

		// Hors de `build()` : le nom n'éprouve que l'encodage de l'écran, le compte du décor naît sans apostrophe.
		\user\User::model()->update($eUser, ['firstName' => 'Anne', 'lastName' => 'D\'Aubigné']);

		$e = $this->enrollConfirmed($eDateFrom, $eUser);

		$data = $this->executeView('learning/dateEnrollment:move', ['id' => $e['id']]);
		$subTitle = new DateEnrollmentUi()->move($data->e, $data->cDate)->subTitle;

		$this->assertTrue(str_contains($subTitle, 'Anne '.encode('D\'Aubigné')), 'le titre du panneau porte le nom');
		$this->assertFalse(str_contains($subTitle, encode(encode('D\'Aubigné'))), 'encodé une seule fois');

		$data = $this->executeView('learning/dateEnrollment:doMovePreview', ['id' => $e['id'], 'date' => $eDateTo['id']], 'POST');
		$detail = new DateEnrollmentUi()->getMoveDetail(new \util\FormUi(), $data->eDateEnrollment, $data->mail);

		$this->assertTrue(str_contains($detail, 'Anne '.encode('D\'Aubigné')), 'ce que le geste fera porte le nom');
		$this->assertFalse(str_contains($detail, encode(encode('D\'Aubigné'))), 'encodé une seule fois');

	}

	private function move(DateEnrollment $e, Date $eDateTo, ?array &$wrappers = NULL): array {

		\user\ThrottleLib::clear('learning-community-mail', $this->eStructureNetwork['id']);

		return $this->executePage('learning/dateEnrollment:doMove', [
			'id' => (string)$e['id'],
			'date' => (string)$eDateTo['id'],
		], wrappers: $wrappers);

	}

	/**
	 * Une formation du réseau et deux dates à venir, dans dix et vingt jours.
	 *
	 * @return array{0: Course, 1: Date, 2: Date}
	 */
	private function seedDates(): array {

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		return [$eCourse, $this->createDate($eCourse, 10), $this->createDate($eCourse, 20)];

	}

	/**
	 * Hors de `build()` : le nombre de places n'a qu'une borne basse, que 1 et NULL respectent, et la
	 * liste d'attente ne se juge pas ici.
	 */
	private function setSeats(Date $eDate, ?int $seats, bool $waitingList): void {
		Date::model()->update($eDate, ['seats' => $seats, 'waitingList' => $waitingList]);
	}

}
?>
