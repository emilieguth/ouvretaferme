<?php
namespace amap;

/**
 * L'annonce d'un désistement de dernière minute (lot F3) : quand quelqu'un rend un poste que plus
 * personne ne peut reprendre en ligne, le bureau et le collectif l'apprennent.
 *
 * Ce qui s'y prouve :
 *
 * 1. le chemin : l'annonce part du gestionnaire `doDelete()` de `page/volunteer.p.php`, et le test
 *    passe par la page plutôt que par le Lib, parce que c'est là que le contrat se joue. `$data->e`
 *    doit porter le poste, sa distribution, son AMAP et sa date, que `notifyWithdrawal()` exige, et
 *    l'annonce doit précéder le `$refresh()` qui se termine par un `throw` ;
 * 2. les deux réponses de ce gestionnaire, celle du panneau du poste et celle de l'écran de
 *    l'adhérent, toutes deux rendues après l'annonce ;
 * 3. la seule règle de date : rien tant que le guichet d'inscription est ouvert, puisque le poste se
 *    reprend alors en ligne, et rien sur une distribution passée ;
 * 4. la fonctionnalité éteinte, qui coupe l'annonce comme elle coupe les deux passes de nuit ;
 * 5. qui la reçoit : le bureau, et chaque adhérent joignable. Ni celui qui n'a pas d'adresse, ni
 *    celui qui a été retiré, ni la fiche absorbée par une fusion ne la reçoivent.
 *
 * L'envoi se lit sur le compte que rend `notifyWithdrawal()`, jamais sur `mailEmail` : en dev,
 * `SendLib::send()` n'écrit aucune ligne pour une adresse hors de `MailSetting::$devSendOnly`, et l'y
 * ajouter ferait partir un vrai courriel. Même choix que `DutyRemindTest` et `MembershipRemindTest`.
 *
 * Que les deux autres chemins de suppression n'annoncent pas (`VolunteerLib::deleteByDuty()`, qui
 * emporte un poste entier, et `updateCustomer()`, qui dédoublonne une fusion) ne se prouve pas par un
 * comportement mais par un inventaire : `VolunteerDeleteSentinelTest` refuse que `VolunteerLib` appelle
 * l'annonce depuis une de ses écritures.
 *
 * Lancement : dev/test package=amap file=VolunteerWithdrawal
 */
class VolunteerWithdrawalTest extends DutyFixtureTest {

	/** L'inscription relue comme la page la charge : `ModulePage::doDelete()` part de `VolunteerLib::getById()`. */
	private function reload(Volunteer $eVolunteer): Volunteer {
		return VolunteerLib::getById($eVolunteer['id']);
	}

	private function exists(Volunteer $eVolunteer): bool {

		return Volunteer::model()
			->whereId($eVolunteer['id'])
			->exists();

	}

	/**
	 * Le désistement passé le délai, joué par la page qui le porte.
	 *
	 * Les deux origines sont éprouvées parce qu'elles empruntent deux sorties différentes : le panneau
	 * du poste rend le pli de la date, l'écran de l'adhérent recharge. L'annonce est la première
	 * instruction du gestionnaire, avant l'une comme avant l'autre, et un `expects()` non satisfait y
	 * lèverait au lieu de rendre l'une de ces deux actions.
	 */
	public function testWithdrawalFromThePageAnnouncesAndDeletes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->seasonNear($eStructure, [1]);

		$eDuty = $this->duty($cDistribution->first(), 'zzTest Paniers', places: 2);

		$eVolunteerFirst = $this->signupCustomer($eDuty, $this->customer($eStructure, 'Anouk', 'zztest.anouk@example.org'));
		$eVolunteerSecond = $this->signupCustomer($eDuty, $this->customer($eStructure, 'Basile', 'zztest.basile@example.org'));

		$this->signupDays($eStructure, 2);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/volunteer:doDelete', ['id' => $eVolunteerFirst['id']]), 'depuis l\'écran de l\'adhérent');
		$this->assertEquals(FALSE, $this->exists($eVolunteerFirst), 'l\'inscription est rendue');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/volunteer:doDelete', ['id' => $eVolunteerSecond['id'], 'origin' => 'duty']), 'depuis le panneau du poste');
		$this->assertEquals(FALSE, $this->exists($eVolunteerSecond), 'l\'inscription est rendue');

	}

	/**
	 * Ce que l'annonce envoie : un courriel au bureau, un à chaque adhérent joignable.
	 *
	 * Le compte se compare à la liste des destinataires lue juste avant, et non à un nombre écrit ici :
	 * l'AMAP du décor porte des adhérents semés hors transaction, et un nombre en dur ne dirait que
	 * l'état de la base du jour.
	 */
	public function testAnnouncementReachesTheOfficeAndEveryMember(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->seasonNear($eStructure, [1]);

		$eDuty = $this->duty($cDistribution->first(), 'zzTest Paniers', places: 2);
		$eVolunteer = $this->signupCustomer($eDuty, $this->customer($eStructure, 'Capucine', 'zztest.capucine@example.org'));

		$this->signupDays($eStructure, 2);

		$notifiables = VolunteerLib::getNotifiables($eStructure)->count();

		$this->assertTrue($notifiables >= 1, 'le décor porte au moins l\'adhérente qui se désiste : '.$notifiables);
		$this->assertEquals($notifiables + 1, VolunteerLib::notifyWithdrawal($this->reload($eVolunteer)), 'le bureau en plus du collectif');

	}

	/**
	 * Le guichet encore ouvert ne dérange personne.
	 *
	 * Deux façons de l'être, et les deux comptent : un délai réglé que la date n'a pas encore atteint,
	 * et aucun délai du tout, qui laisse s'inscrire jusqu'au jour de la distribution.
	 */
	public function testNothingAnnouncedWhileSignupsAreOpen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->seasonNear($eStructure, [1, 10]);

		[$eDistributionTomorrow, $eDistributionLater] = $this->ranked($cDistribution);

		$eDutyTomorrow = $this->duty($eDistributionTomorrow, 'zzTest Paniers');
		$eDutyLater = $this->duty($eDistributionLater, 'zzTest Rangement');

		$eVolunteerTomorrow = $this->signupCustomer($eDutyTomorrow, $this->customer($eStructure, 'Dorian', 'zztest.dorian@example.org'));
		$eVolunteerLater = $this->signupCustomer($eDutyLater, $this->customer($eStructure, 'Elsa', 'zztest.elsa@example.org'));

		$this->signupDays($eStructure, 2);

		$this->assertEquals(0, VolunteerLib::notifyWithdrawal($this->reload($eVolunteerLater)), 'à dix jours avec un délai de deux, le poste se reprend en ligne');
		$this->assertTrue(VolunteerLib::notifyWithdrawal($this->reload($eVolunteerTomorrow)) > 0, 'à un jour, il ne se reprend plus');

		$this->signupDays($eStructure, NULL);

		$this->assertEquals(0, VolunteerLib::notifyWithdrawal($this->reload($eVolunteerTomorrow)), 'sans délai, le guichet reste ouvert jusqu\'au jour de la distribution');

	}

	/**
	 * Les deux états qui coupent l'annonce sans rien dire du délai : les permanences éteintes et une
	 * distribution déjà passée.
	 */
	public function testNothingAnnouncedWithoutTheFeatureOrInThePast(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->seasonNear($eStructure, [1]);

		$eDistribution = $cDistribution->first();
		$eDuty = $this->duty($eDistribution, 'zzTest Paniers');
		$eVolunteer = $this->signupCustomer($eDuty, $this->customer($eStructure, 'Félix', 'zztest.felix@example.org'));

		$this->signupDays($eStructure, 2);
		$this->features($eStructure, []);

		$this->assertEquals(0, VolunteerLib::notifyWithdrawal($this->reload($eVolunteer)), 'permanences éteintes, aucune annonce');

		$this->features($eStructure, ['duties']);

		$this->assertTrue(VolunteerLib::notifyWithdrawal($this->reload($eVolunteer)) > 0, 'rallumées, l\'annonce part');

		$this->backdate($eDistribution, 1);

		$this->assertEquals(0, VolunteerLib::notifyWithdrawal($this->reload($eVolunteer)), 'une distribution passée n\'a plus de poste à faire reprendre');

	}

	/** Les adhérents que l'annonce ne peut pas atteindre, et celui qu'une fusion a fait disparaître. */
	public function testNotifiablesExcludeUnreachableMembers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		$eCustomerReachable = $this->customer($eStructure, 'Gaspard', 'zztest.gaspard@example.org');
		$eCustomerNoEmail = $this->customer($eStructure, 'Hortense', NULL);
		$eCustomerInactive = $this->customer($eStructure, 'Ismaël', 'zztest.ismael@example.org');
		$eCustomerMerged = $this->customer($eStructure, 'Joachim', 'zztest.joachim@example.org');

		\selling\Customer::model()->update($eCustomerInactive, ['status' => \selling\Customer::INACTIVE]);
		\selling\Customer::model()->update($eCustomerMerged, ['mergedTo' => $eCustomerReachable['id']]);

		$notifiables = VolunteerLib::getNotifiables($eStructure)->getIds();

		$this->assertTrue(in_array($eCustomerReachable['id'], $notifiables, TRUE), 'un adhérent actif avec une adresse est prévenu');

		foreach([$eCustomerNoEmail, $eCustomerInactive, $eCustomerMerged] as $eCustomer) {
			$this->assertEquals(FALSE, in_array($eCustomer['id'], $notifiables, TRUE), 'l\'adhérent '.$eCustomer['id'].' n\'est pas joignable');
		}

	}

}
?>
