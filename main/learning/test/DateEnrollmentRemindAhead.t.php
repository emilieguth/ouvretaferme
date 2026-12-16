<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Ce que l'écran de retour du paiement annonce du rappel d'avant la date (lot G164) :
 * `isRemindAhead()` dit vrai pour une ligne que le passage du cron prendra, et ce passage la prend
 * en effet (`getRemindable()` à l'heure annoncée) ; faux pour une ligne confirmée trop tard, déjà
 * rappelée, sur une date annulée ou sur un réseau fermé. L'heure des constantes est celle du cron.
 *
 * L'horloge part de midi du jour réel (`LearningDateFixtureTest::setUp()`), `NOW()` la suit.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentRemindAhead
 */
class DateEnrollmentRemindAheadTest extends LearningDateFixtureTest {

	private const CRON = 'main/learning/page/cron/dateEnrollment.p.php';

	/**
	 * Confirmée à midi pour dans trois jours : le passage de J-1 la prend. Confirmée à midi pour
	 * dans deux jours : aucun passage ne la prend, ni celui de ce matin, déjà passé, ni celui de
	 * demain, moins d'un jour après la confirmation. Confirmée hier soir pour dans deux jours : celui
	 * de demain la prend.
	 */
	public function testWindow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$today = \Clock::date();
		$days = array_map(fn(int $offset) => $this->day($offset), [1, 2]);

		$eDateEnrollmentEarly = $this->enrollConfirmed($this->createDate($eCourse, 3), $this->createPerson());
		$eDateEnrollmentLate = $this->enrollConfirmed($this->createDate($eCourse, 2), $this->createPerson());
		$eDateEnrollmentEvening = $this->confirmAt($this->enrollConfirmed($this->createDate($eCourse, 2), $this->createPerson()), $this->day(-1).' 20:00:00');

		$this->assertTrue(DateEnrollmentLib::isRemindAhead($eDateEnrollmentEarly), 'confirmée trois jours avant : le rappel est annoncé');
		$this->assertFalse(DateEnrollmentLib::isRemindAhead($eDateEnrollmentLate), 'confirmée à midi deux jours avant : aucun passage ne la prend');
		$this->assertTrue(DateEnrollmentLib::isRemindAhead($eDateEnrollmentEvening), 'confirmée la veille au soir : le passage de demain la prend');

		$this->setClock($days[0].' '.LearningSetting::REMIND_TIME);
		$remindable = DateEnrollmentLib::getRemindable()->getIds();
		$this->assertTrue(in_array($eDateEnrollmentEvening['id'], $remindable), 'au passage de demain, la ligne de la veille au soir est rappelée');
		$this->assertFalse(in_array($eDateEnrollmentLate['id'], $remindable), 'pas celle de midi');

		$this->setClock($days[1].' '.LearningSetting::REMIND_TIME);
		$this->assertTrue(in_array($eDateEnrollmentEarly['id'], DateEnrollmentLib::getRemindable()->getIds()), 'au passage annoncé, la ligne confirmée trois jours avant est rappelée');

		// Au passage même, la phrase ne promet plus rien
		$this->assertFalse(DateEnrollmentLib::isRemindAhead($this->getLine($eDateEnrollmentEarly['id'])), 'au passage lui-même, le rappel n\'est plus annoncé');

		$this->setClock($today.' 12:00:00');

	}

	/**
	 * Déjà rappelée, d'un compte fermé, sur une date annulée, sur un réseau qui a fermé ses
	 * formations : rien n'est annoncé.
	 */
	public function testClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDateEnrollmentReminded = $this->enrollConfirmed($this->createDate($eCourse, 3), $this->createPerson());

		// Hors du Lib, qui ne pose le rappel qu'au passage du cron, après son e-mail : seule la trace
		// compte ici
		DateEnrollment::model()->update($eDateEnrollmentReminded, ['remindedAt' => new \Sql('NOW()')]);

		$this->assertFalse(DateEnrollmentLib::isRemindAhead($this->getLine($eDateEnrollmentReminded['id'])), 'déjà rappelée');

		$eUserClosed = $this->createPerson();
		$eDateEnrollmentAccount = $this->enrollConfirmed($this->createDate($eCourse, 3), $eUserClosed);
		\user\DropLib::closeNow($eUserClosed);
		$this->assertFalse(DateEnrollmentLib::isRemindAhead($this->getLine($eDateEnrollmentAccount['id'])), 'compte fermé : le passage la marque rappelée sans e-mail');

		$eDateCanceled = $this->createDate($eCourse, 3);
		$eDateEnrollmentCanceled = $this->enrollConfirmed($eDateCanceled, $this->createPerson());
		$this->assertTrue(DateEnrollmentLib::isRemindAhead($eDateEnrollmentCanceled), 'avant l\'annulation, le rappel est annoncé');

		DateLib::cancel(DateLib::getById($eDateCanceled['id']));
		$this->assertFalse(DateEnrollmentLib::isRemindAhead($this->getLine($eDateEnrollmentCanceled['id'])), 'date annulée');

		$eDateEnrollmentClosed = $this->enrollConfirmed($this->createDate($eCourse, 3), $this->createPerson());

		$eFeature = \structure\FeatureLib::readByStructure($this->eStructureNetwork);
		$eFeature['hasCommunityLearning'] = FALSE;
		\structure\FeatureLib::update($eFeature, ['hasCommunityLearning']);

		$this->assertFalse(DateEnrollmentLib::isRemindAhead($eDateEnrollmentClosed), 'réseau fermé');

	}

	/**
	 * L'heure des constantes est celle à laquelle le cron passe : la porte du push lit l'intervalle
	 * en clair dans la page, le test le relie à `REMIND_TIME`.
	 */
	public function testCronTime(): void {

		\Page::includeFile(self::CRON);

		$interval = array_column(\Page::all()[self::CRON], NULL, 'name')['remind']['interval'];
		[$hour, $minute] = explode(':', LearningSetting::REMIND_TIME);

		$this->assertEquals((int)$minute.' '.(int)$hour.' * * *', $interval, 'le cron passe à REMIND_TIME');

	}

	/**
	 * La confirmation datée à `$datetime`, hors du Lib, qui n'a pas de raison de dater une
	 * confirmation dans le passé.
	 */
	private function confirmAt(DateEnrollment $eDateEnrollment, string $datetime): DateEnrollment {

		DateEnrollment::model()->update($eDateEnrollment, ['confirmedAt' => $datetime]);

		return $this->getLine($eDateEnrollment['id']);

	}

}
?>
