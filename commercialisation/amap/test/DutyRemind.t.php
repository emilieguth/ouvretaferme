<?php
namespace amap;

/**
 * Les deux passes de nuit des permanences (lot F3) : le rappel à chaque personne inscrite
 * (`amap/cron/duty:remind`) et l'alerte au bureau sur une distribution qui garde un poste vide
 * (`amap/cron/duty:alert`).
 *
 * Ce qui s'y prouve :
 *
 * 1. la fenêtre, des deux côtés : aucun délai réglé et rien ne part, un délai trop court et rien ne
 *    part non plus, le dernier jour de la fenêtre en faisant partie ;
 * 2. la fonctionnalité : permanences éteintes, les deux passes sautent l'AMAP, son délai restât-il
 *    réglé, parce que c'est `hasFeature('duties')` et non la seule colonne qui décide ;
 * 3. le rappel : un courriel par inscrit joignable, `remindedAt` posé sur le poste, rien au second
 *    passage, et **aucune marque** sur un poste que personne ne tient ou dont les inscrits sont
 *    injoignables, si bien que la nuit suivante le reprend ;
 * 4. l'alerte : un courriel et un seul par distribution non pourvue, aucun quand tous les postes le
 *    sont, `dutyAlertEmailedAt` posé, rien au second passage ;
 * 5. le texte que le bureau personnalise est celui que le rappel envoie, le pied restant hors du
 *    modèle, et « Réinitialiser » rend le texte par défaut ; les quatre aperçus de la page Rappels se
 *    construisent sans avertissement.
 * 6. deux inscrits sur un même poste reçoivent chacun le rappel qui les salue, et aucun ne porte le
 *    prénom de l'autre.
 *
 * L'envoi se lit sur le compte que rendent `remind()` et `alert()` et sur les deux marques, jamais sur
 * `mailEmail` : en dev, `SendLib::send()` n'écrit aucune ligne pour une adresse hors de
 * `MailSetting::$devSendOnly`, et l'y ajouter ferait partir un vrai courriel. Même choix que
 * `MembershipRemindTest`.
 *
 * Isolation : une transaction par méthode. Les deux passes parcourent **toutes** les AMAP de la base,
 * donc leur compte ne s'assertit qu'en `>= n` ; tout le reste se lit sur les deux lectures bornées à
 * l'AMAP du décor (`getRemindable()`, `getAlertable()`) et sur les marques des lignes posées ici.
 *
 * Lancement : dev/test package=amap file=DutyRemind
 */
class DutyRemindTest extends DutyFixtureTest {

	private function readRemindedAt(Duty $eDuty): ?string {

		return Duty::model()
			->whereId($eDuty['id'])
			->getValue('remindedAt');

	}

	private function readAlertedAt(Distribution $eDistribution): ?string {

		return Distribution::model()
			->whereId($eDistribution['id'])
			->getValue('dutyAlertEmailedAt');

	}

	/**
	 * La fenêtre du rappel, et son dernier jour.
	 *
	 * Le délai se compte en jours avant la distribution, et la borne est inclusive : un poste tenu dans
	 * trois jours entre dans une fenêtre de trois jours, pas dans celle de deux. C'est la seule règle de
	 * date de la passe, et elle ne se lit pas dans `BETWEEN CURRENT_DATE AND …` sans la calculer.
	 */
	public function testRemindWindow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->seasonNear($eStructure, [3, 9]);

		[$eDistributionNear, $eDistributionFar] = $this->ranked($cDistribution);

		$eDutyNear = $this->duty($eDistributionNear, 'zzTest Paniers');
		$eDutyFar = $this->duty($eDistributionFar, 'zzTest Rangement');

		$this->signupCustomer($eDutyNear, $this->customer($eStructure, 'Anouk', 'zztest.anouk@example.org'));
		$this->signupCustomer($eDutyFar, $this->customer($eStructure, 'Basile', 'zztest.basile@example.org'));

		$this->delays($eStructure, remind: 2, alert: NULL);

		$this->assertTrue(DutyLib::getRemindable($this->configuration($eStructure))->empty(), 'à J-3 avec un délai de 2 jours, la fenêtre n\'est pas ouverte');

		$this->delays($eStructure, remind: 3, alert: NULL);

		$this->assertEquals([$eDutyNear['id']], DutyLib::getRemindable($this->configuration($eStructure))->getIds(), 'le dernier jour de la fenêtre en fait partie, et la date lointaine reste dehors');

		$this->delays($eStructure, remind: 9, alert: NULL);

		$this->assertEquals([$eDutyNear['id'], $eDutyFar['id']], DutyLib::getRemindable($this->configuration($eStructure))->getIds(), 'la fenêtre élargie prend les deux dates');

		// Aucun délai réglé : la passe ne lit même pas l'AMAP, et la marque le dit
		$this->delays($eStructure, remind: NULL, alert: NULL);

		DutyLib::remind();

		$this->assertEquals(NULL, $this->readRemindedAt($eDutyNear), 'sans délai réglé, rien ne part');

	}

	/**
	 * Ce que la passe envoie et ce qu'elle marque.
	 *
	 * La marque est le cœur du lot : elle ne se pose que lorsqu'un courriel est réellement parti, sans
	 * quoi un poste que personne ne tient serait tenu pour rappelé et ne le serait jamais.
	 */
	public function testRemindSendsOnceAndMarks(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->seasonNear($eStructure, [3]);

		$eDistribution = $cDistribution->first();

		$eDutyStaffed = $this->duty($eDistribution, 'zzTest Paniers', places: 2);
		$eDutyEmpty = $this->duty($eDistribution, 'zzTest Rangement');

		$this->signupCustomer($eDutyStaffed, $this->customer($eStructure, 'Capucine', 'zztest.capucine@example.org'));
		$this->signupCustomer($eDutyStaffed, $this->customer($eStructure, 'Dorian', 'zztest.dorian@example.org'));

		$this->delays($eStructure, remind: 5, alert: NULL);

		$this->assertEquals([$eDutyStaffed['id'], $eDutyEmpty['id']], DutyLib::getRemindable($this->configuration($eStructure))->getIds(), 'les deux postes de la date sont lus, celui que personne ne tient compris');

		$this->assertTrue(DutyLib::remind() >= 2, 'un courriel par inscrit');

		$remindedAt = $this->readRemindedAt($eDutyStaffed);

		$this->assertTrue($remindedAt !== NULL and str_starts_with($remindedAt, \Clock::date()), 'le rappel est daté du jour : '.var_export($remindedAt, TRUE));
		$this->assertEquals(NULL, $this->readRemindedAt($eDutyEmpty), 'un poste que personne ne tient n\'est pas marqué, donc la nuit suivante le reprend');

		$this->assertEquals([$eDutyEmpty['id']], DutyLib::getRemindable($this->configuration($eStructure))->getIds(), 'le poste rappelé sort de la lecture, l\'autre y reste');

		DutyLib::remind();

		$this->assertEquals($remindedAt, $this->readRemindedAt($eDutyStaffed), 'le second passage ne rappelle pas');

	}

	public function testTheCustomizedTextIsTheOneThatLeaves(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->seasonNear($eStructure, [3]);

		$eDuty = $this->duty($cDistribution->first(), 'zzTest Paniers');
		$this->signupCustomer($eDuty, $this->customer($eStructure, 'Capucine', 'zztest.capucine@example.org'));

		$this->delays($eStructure, remind: 5, alert: NULL);

		// Les quatre rappels allumés en mémoire seulement, rubrique des rappels comprise : la page montre
		// alors les quatre aperçus.
		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = ['duties', 'remind'];
		$eConfiguration['remindDistributionDays'] = 3;
		$eConfiguration['remindPaymentDays'] = 2;

		$examples = RemindLib::getExamples($eConfiguration, $eStructure);

		$this->assertEquals([Configuration::CUSTOMIZE_REMIND_DUTY, Configuration::CUSTOMIZE_REMIND_DISTRIBUTION, Configuration::CUSTOMIZE_REMIND_PAYMENT, Configuration::CUSTOMIZE_REMIND_UNPAID], array_keys($examples), 'la page montre un aperçu par rappel allumé, dans son ordre');

		new ConfigurationUi()->getRemindMails($examples, new \Collection());

		$type = Configuration::CUSTOMIZE_REMIND_DUTY;

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('mail/customize:create', ['structure' => $eStructure['id'], 'type' => $type], 'GET'), 'le panneau s\'ouvre sur l\'exemple fabriqué');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('mail/customize:doCreate', [
			'structure' => $eStructure['id'],
			'type' => $type,
			'subject' => '@duty, le @date',
			'template' => "Merci @customer.\n\n@facts\n@structure"
		]), 'le panneau enregistre le titre et le contenu');

		[$title, $text, $html] = $this->mail($eStructure);

		$this->assertTrue(str_starts_with($title, 'zzTest Paniers, le '), 'le titre personnalisé remplace ses variables : '.$title);
		$this->assertTrue(str_starts_with($text, "Merci Capucine.\n\n"), 'le contenu personnalisé part et salue la personne inscrite');
		$this->assertTrue(str_contains($html, 'zzTest Paniers'), 'le bloc de la permanence est rendu');

		$eCustomize = \mail\CustomizeLib::getByType($eStructure, $type);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('mail/customize:doDelete', ['id' => $eCustomize['id']]), '« Réinitialiser »');

		[$title, $text] = $this->mail($eStructure);

		$this->assertTrue(str_starts_with($title, str_replace('@date', '', MailUi::getCustomizeDefault($type)[0])), 'et le texte par défaut revient : '.$title);
		$this->assertTrue(str_starts_with($text, "Bonjour Capucine,\n\n"), 'le texte par défaut salue la personne inscrite, comme les autres rappels');

	}

	/**
	 * Deux inscrits sur un même poste : chacun reçoit le rappel qui le salue, et aucun ne porte le
	 * prénom de l'autre. Un destinataire posé une fois par poste, et non par inscrit, saluerait les
	 * deux du prénom du premier.
	 */
	public function testEachMailGreetsItsOwnVolunteer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->seasonNear($eStructure, [3]);

		$eDuty = $this->duty($cDistribution->first(), 'zzTest Paniers', places: 2);
		$this->signupCustomer($eDuty, $this->customer($eStructure, 'Capucine', 'zztest.capucine@example.org'));
		$this->signupCustomer($eDuty, $this->customer($eStructure, 'Dorian', 'zztest.dorian@example.org'));

		$this->delays($eStructure, remind: 5, alert: NULL);

		$texts = [];

		foreach($this->mails($eStructure) as [$to, , [, $text, $html]]) {
			$texts[$to] = [$text, $html];
		}

		ksort($texts);

		$this->assertEquals(['zztest.capucine@example.org', 'zztest.dorian@example.org'], array_keys($texts), 'un rappel par inscrit');

		foreach([['zztest.capucine@example.org', 'Capucine', 'Dorian'], ['zztest.dorian@example.org', 'Dorian', 'Capucine']] as [$to, $firstName, $firstNameOther]) {

			[$text, $html] = $texts[$to];

			$this->assertTrue(str_starts_with($text, 'Bonjour '.$firstName.",\n\n"), 'le rappel à '.$to.' salue '.$firstName.' : '.$text);
			$this->assertFalse(str_contains($text.$html, $firstNameOther), 'le rappel à '.$to.' ne porte pas le prénom de '.$firstNameOther);

		}

	}

	/** Les rappels que la passe remet à l'envoi pour le premier poste à rappeler (`DutyLib::getRemindMails()`). */
	private function mails(\structure\Structure $eStructure): array {

		$eConfiguration = $this->configuration($eStructure);

		return DutyLib::getRemindMails($eConfiguration, DutyLib::getRemindable($eConfiguration)->first(), \mail\CustomizeLib::getByType($eStructure, Configuration::CUSTOMIZE_REMIND_DUTY), []);

	}

	/** Le contenu du rappel au premier inscrit du premier poste à rappeler. */
	private function mail(\structure\Structure $eStructure): array {
		return $this->mails($eStructure)[0][2];
	}

	/**
	 * Les inscrits que la passe saute, et ce qu'elle en conclut sur la marque.
	 *
	 * Un poste dont aucun inscrit n'est joignable reste à `remindedAt IS NULL`, exactement comme un
	 * poste vide : une adresse ajoutée ensuite le fait partir au passage suivant.
	 */
	public function testRemindSkipsUnreachableMembers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->seasonNear($eStructure, [3]);

		$eDistribution = $cDistribution->first();

		$eDuty = $this->duty($eDistribution, 'zzTest Paniers', places: 2);

		$eCustomerNoEmail = $this->customer($eStructure, 'Elsa', NULL);
		$eCustomerInactive = $this->customer($eStructure, 'Félix', 'zztest.felix@example.org');

		$this->signupCustomer($eDuty, $eCustomerNoEmail);
		$this->signupCustomer($eDuty, $eCustomerInactive);

		\selling\Customer::model()->update($eCustomerInactive, ['status' => \selling\Customer::INACTIVE]);

		$this->delays($eStructure, remind: 5, alert: NULL);

		DutyLib::remind();

		$this->assertEquals(NULL, $this->readRemindedAt($eDuty), 'sans adresse et retiré, personne n\'est joignable : aucune marque');

		\selling\Customer::model()->update($eCustomerNoEmail, ['email' => 'zztest.elsa@example.org']);

		DutyLib::remind();

		$this->assertTrue($this->readRemindedAt($eDuty) !== NULL, 'l\'adresse posée, le rappel part au passage suivant');

	}

	/**
	 * Les permanences éteintes coupent les deux passes.
	 *
	 * Le délai reste réglé, et c'est le cas qui compte : l'AMAP qui a essayé les permanences puis les a
	 * éteintes garde ses deux colonnes remplies, et la requête des passes ne filtre que sur elles.
	 */
	public function testBothPassesStopWithTheFeature(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->seasonNear($eStructure, [3]);

		$eDistribution = $cDistribution->first();
		$eDuty = $this->duty($eDistribution, 'zzTest Paniers', places: 2);

		$this->signupCustomer($eDuty, $this->customer($eStructure, 'Gaspard', 'zztest.gaspard@example.org'));

		$this->delays($eStructure, remind: 5, alert: 5);
		$this->features($eStructure, []);

		DutyLib::remind();
		DutyLib::alert();

		$this->assertEquals(NULL, $this->readRemindedAt($eDuty), 'permanences éteintes, aucun rappel');
		$this->assertEquals(NULL, $this->readAlertedAt($eDistribution), 'permanences éteintes, aucune alerte');

		$this->features($eStructure, ['duties']);

		DutyLib::remind();
		DutyLib::alert();

		$this->assertTrue($this->readRemindedAt($eDuty) !== NULL, 'rallumées, le rappel part');
		$this->assertTrue($this->readAlertedAt($eDistribution) !== NULL, 'rallumées, l\'alerte part');

	}

	/**
	 * L'alerte au bureau : une distribution, un courriel, et seulement s'il manque du monde.
	 *
	 * Elle se compte par **distribution** et non par poste : le bureau reçoit la liste de ce qui manque
	 * sur cette date, et deux postes vides ne font pas deux courriels.
	 */
	public function testAlertSendsOncePerDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$cDistribution = $this->seasonNear($eStructure, [3, 9]);

		[$eDistributionUnstaffed, $eDistributionStaffed] = $this->ranked($cDistribution);

		$eDutyHalf = $this->duty($eDistributionUnstaffed, 'zzTest Paniers', places: 2);
		$this->duty($eDistributionUnstaffed, 'zzTest Rangement');

		$eDutyFull = $this->duty($eDistributionStaffed, 'zzTest Paniers');

		$this->signupCustomer($eDutyHalf, $this->customer($eStructure, 'Hortense', 'zztest.hortense@example.org'));
		$this->signupCustomer($eDutyFull, $this->customer($eStructure, 'Ismaël', 'zztest.ismael@example.org'));

		$this->delays($eStructure, remind: NULL, alert: 2);

		$this->assertTrue(DutyLib::getAlertable($this->configuration($eStructure))->empty(), 'à J-3 avec un délai de 2 jours, la fenêtre n\'est pas ouverte');

		$this->delays($eStructure, remind: NULL, alert: 9);

		$this->assertEquals([$eDistributionUnstaffed['id']], DutyLib::getAlertable($this->configuration($eStructure))->getIds(), 'seule la date qui garde un poste vide est alertée, deux postes vides ne faisant qu\'une alerte');

		$this->assertTrue(DutyLib::alert() >= 1, 'le bureau est prévenu');

		$alertedAt = $this->readAlertedAt($eDistributionUnstaffed);

		$this->assertTrue($alertedAt !== NULL and str_starts_with($alertedAt, \Clock::date()), 'l\'alerte est datée du jour : '.var_export($alertedAt, TRUE));
		$this->assertEquals(NULL, $this->readAlertedAt($eDistributionStaffed), 'une date entièrement pourvue n\'alerte pas');

		DutyLib::alert();

		$this->assertEquals($alertedAt, $this->readAlertedAt($eDistributionUnstaffed), 'le second passage n\'alerte pas');
		$this->assertTrue(DutyLib::getAlertable($this->configuration($eStructure))->empty(), 'plus rien à alerter');

	}

}
?>
