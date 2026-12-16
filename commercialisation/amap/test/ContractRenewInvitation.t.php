<?php
namespace amap;

/**
 * L'invitation à re-souscrire : la reconduction n'engage plus personne à la place de
 * l'adhérent, elle l'invite à signer lui-même le brouillon qui reprend sa saison précédente.
 *
 * Ce qui s'y prouve :
 * 1. chaque brouillon garde la souscription qu'il reprend et la date de l'invitation ; une fiche sans
 *    adresse e-mail n'est pas invitée, et le rapport le dit ; l'adhérent sans compte reçoit le lien
 *    de l'invitation à rejoindre le collectif, que l'envoi suivant reprend au lieu d'en créer une ;
 * 2. une souscription reprise ne donne qu'une invitation par cible, même quand deux envois partent
 *    du même rapport ;
 * 3. le suivi de l'onglet Souscriptions dit qui a re-souscrit, qui n'a pas repris et qui attend,
 *    des deux côtés ; seul le producteur relance, et la relance groupée ne s'annonce
 *    qu'à partir de deux invitations sans réponse ;
 * 4. la relance d'une personne repart de sa date et se refuse le même jour, avec sa raison ; une
 *    invitation signée ne se relance plus ;
 * 5. la relance groupée saute ceux qui ont déjà été relancés aujourd'hui et le dit dans son compte
 *    rendu, sans refuser le lot ;
 * 6. le second adhérent repris avec la souscription ne signe ni ne décline à la place du titulaire ;
 * 7. la page de l'invitation n'a la carte de l'adhésion que si celle-ci ne couvre pas le contrat, et
 *    sa signature la renouvelle, à régler, une fois pour toutes les invitations ; une signature
 *    refusée n'en laisse aucune, et le producteur qui signe pour l'adhérent ne la renouvelle pas ;
 *    l'adhésion renouvelée couvre le contrat, même quand une date fixe tombe avant lui ;
 * 8. une invitation déclinée sort de la grille, ne compte plus dans l'onglet, reste au suivi, et seul
 *    le producteur la renvoie ; le collectif lit au suivi quelles adhésions couvrent le contrat ;
 * 9. un contrat complet ne se relance ni ne se réinvite au suivi, hors de la relance groupée, et la
 *    page de l'invitation le sait et en refuse la signature ;
 * 10. un renouvellement dont la place ne se libère qu'après le début du contrat commence à cette
 *    place et se signe, au minimum d'engagement d'une souscription neuve née de la même place ; un
 *    brouillon écrit pour un tiers garde son refus, et une place qui a bougé depuis la lecture de la
 *    page refuse la signature sans rien écrire ;
 * 11. une invitée dont la fiche a perdu son adresse ne se relance ni ne se réinvite, à l'unité comme
 *    en lot, et garde sa réponse « Je ne reprends pas » ;
 * 12. le brouillon d'une invitation n'est qu'au suivi, son nom y mène à la souscription, et il ne
 *    compte pas dans l'onglet ; seul, il laisse l'onglet sans rangée, qui lit les dates du contrat à
 *    partir de la prochaine ; le brouillon d'une inscription reste dans la grille.
 *
 * Aucun e-mail n'atteint personne : `SendLib::send()` rend la main en dev pour une adresse hors de
 * `MailSetting::$devSendOnly`, et les fiches du décor sont en example.org. Ce qui s'observe est
 * donc ce que l'envoi décide : le lien qu'il porte, et l'invitation à rejoindre qu'il crée.
 *
 * Décor : celui de `ContractRenewTest`. La source est le contrat de la scène, la cible un second
 * contrat du même rattachement, ouvert le lendemain de la première distribution. Les courses de
 * verrou jouent sur le décor semé pour elles (`seedRace()`).
 *
 * Lancement : dev/test package=amap file=ContractRenewInvitation
 */
class ContractRenewInvitationTest extends SubscriptionFixtureTest {

	public function init(): void {

		parent::init();

		$this->seedRace();

	}

	public function testTheInvitationKeepsWhatItRenews(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution);

		$eCustomerAlice = $this->customer($eStructureAmap, 'Alice', $this->getUser($this->userEmployee), 'zzrenew.alice@example.org');
		$eCustomerBruno = $this->customer($eStructureAmap, 'Bruno', email: 'zzrenew.bruno@example.org');
		$eCustomerCarla = $this->customer($eStructureAmap, 'Carla');

		$eSubscriptionAlice = $this->engage($eStructureAmap, $eContractFrom, $eCustomerAlice, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContractFrom, $eCustomerBruno, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionCarla = $this->engage($eStructureAmap, $eContractFrom, $eCustomerCarla, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals([
			$eCustomerAlice['id'] => SubscriptionLib::RENEWAL_READY,
			$eCustomerBruno['id'] => SubscriptionLib::RENEWAL_READY,
			$eCustomerCarla['id'] => SubscriptionLib::RENEWAL_EMAIL
		], $this->report($eContractFrom, $eContractTo), 'le rapport ne met pas à part la fiche sans adresse e-mail');

		// L'heure se fige : l'invitation la date, et une seconde qui tourne pendant l'action la décalerait.
		$this->setClock(\Clock::datetime());
		$invitedAt = \Clock::datetime();

		// Carla est postée sans être invitable : la page ne reprend que les lignes prêtes.
		$action = $this->executePageAction('amap/contract:doRenew', [
			'id' => $eContractTo['id'],
			'from' => $eContractFrom['id'],
			'subscriptions' => [(string)$eSubscriptionAlice['id'], (string)$eSubscriptionBruno['id'], (string)$eSubscriptionCarla['id']]
		]);

		$this->assertTrue($action instanceof \ReloadAction, 'l\'invitation est refusée ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		$this->assertEquals(['created' => 2], new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action), 'le message ne compte pas les invitations');

		$cSubscriptionTo = $this->invited($eContractTo);

		$this->assertEquals([
			$eCustomerAlice['id'] => [Subscription::DRAFT, $eSubscriptionAlice['id'], $invitedAt, NULL],
			$eCustomerBruno['id'] => [Subscription::DRAFT, $eSubscriptionBruno['id'], $invitedAt, NULL]
		], $this->states($cSubscriptionTo), 'un brouillon ne garde pas la souscription qu\'il reprend ou la date de l\'invitation');

		// Bruno n'a pas de compte : son lien passe par l'invitation à rejoindre le collectif, créée sans
		// son propre e-mail. Alice en a un, et n'en reçoit aucune.
		$eInviteBruno = $this->invite($eStructureAmap, $eCustomerBruno);

		$this->assertTrue($eInviteBruno->notEmpty(), 'l\'adhérent sans compte n\'a pas d\'invitation à rejoindre le collectif');
		$this->assertTrue($this->invite($eStructureAmap, $eCustomerAlice)->empty(), 'l\'adhérent qui a un compte reçoit une invitation à rejoindre le collectif');

		$eSubscriptionBrunoTo = $this->of($cSubscriptionTo, $eCustomerBruno);

		[, $text] = MailUi::getRenewalMail(SubscriptionLib::getForMail($eSubscriptionBrunoTo), $eInviteBruno->getLink());
		$this->assertTrue(str_contains($text, $eInviteBruno->getLink()), 'l\'e-mail ne porte pas le lien de l\'invitation');

		[, $text] = MailUi::getRenewalMail(SubscriptionLib::getForMail($this->of($cSubscriptionTo, $eCustomerAlice)), 'https://example.org/souscription');
		$this->assertTrue(str_contains($text, 'https://example.org/souscription'), 'l\'e-mail de l\'adhérent qui a un compte ne mène pas à sa souscription');

		// La relance reprend l'invitation à rejoindre qui court, sans en créer une qui rendrait caduc le
		// lien du premier e-mail.
		$this->remindedYesterday($eSubscriptionBrunoTo);

		SubscriptionLib::remindRenewal($eSubscriptionBrunoTo);

		$this->assertEquals($eInviteBruno['key'], $this->invite($eStructureAmap, $eCustomerBruno)['key'], 'la relance remplace l\'invitation à rejoindre du premier e-mail');

	}

	/**
	 * L'invitation à rejoindre que porte l'e-mail de re-souscription se crée sans `build()`, avec
	 * l'adresse de la fiche, qui garde la casse saisie : elle s'enregistre en minuscules, celle que
	 * l'acceptation compare à l'adresse du compte. À l'invitation comme à la relance, qui en crée une
	 * nouvelle quand la première a expiré.
	 */
	public function testTheInvitationToJoinIsSavedInLowercase(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution);

		$eCustomer = $this->customer($eStructureAmap, 'Bruno', email: 'ZZrenew.G151.Bruno@Example.org');
		$eSubscription = $this->engage($eStructureAmap, $eContractFrom, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$action = $this->executePageAction('amap/contract:doRenew', [
			'id' => $eContractTo['id'],
			'from' => $eContractFrom['id'],
			'subscriptions' => [(string)$eSubscription['id']]
		]);

		$this->assertTrue($action instanceof \ReloadAction, 'l\'invitation à re-souscrire part ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		$eInvite = $this->invite($eStructureAmap, $eCustomer);

		$this->assertEquals('zzrenew.g151.bruno@example.org', \structure\InviteLib::getById($eInvite['id'], ['email'])['email'], 'l\'invitation à rejoindre est enregistrée en minuscules');

		// Expirée hier, sans Lib : seule la date compte pour que la relance en crée une autre.
		\structure\Invite::model()
			->whereId($eInvite)
			->update(['expiresAt' => date('Y-m-d', \Clock::shift('-1 day'))]);

		$this->remindedYesterday($this->of($this->invited($eContractTo), $eCustomer));

		$action = $this->executePageAction('amap/contract:doRemindRenewals', ['id' => $eContractTo['id']]);

		$this->assertEquals(['reminded' => 1, 'skipped' => 0], new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action), 'la relance part');

		$eInviteReminded = $this->invite($eStructureAmap, $eCustomer);

		$this->assertTrue($eInviteReminded->notEmpty() and $eInviteReminded->is($eInvite) === FALSE, 'la relance crée une nouvelle invitation à rejoindre');
		$this->assertEquals('zzrenew.g151.bruno@example.org', \structure\InviteLib::getById($eInviteReminded['id'], ['email'])['email'], 'enregistrée en minuscules');

	}

	public function testOneInvitationPerRenewedSubscription(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution);

		$eSubscriptionAlice = $this->engage($eStructureAmap, $eContractFrom, $this->customer($eStructureAmap, 'Alice', email: 'zzrenew.alice@example.org'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionBruno = $this->engage($eStructureAmap, $eContractFrom, $this->customer($eStructureAmap, 'Bruno', email: 'zzrenew.bruno@example.org'), $eProduct, $ePoint, $cDistribution);

		$ids = [$eSubscriptionAlice['id'], $eSubscriptionBruno['id']];

		// Deux envois partis du même rapport, lu avant le premier : c'est ce que voient deux producteurs
		// qui cliquent en même temps. La règle se relit sous le verrou du contrat.
		$cSubscriptionReport = SubscriptionLib::getRenewal($eContractFrom, SubscriptionLib::getNewForRenewal($eContractTo));

		$this->assertEquals(2, SubscriptionLib::renew($cSubscriptionReport, $ids), 'le premier envoi n\'invite pas les deux adhérents');
		$this->assertEquals(0, SubscriptionLib::renew($cSubscriptionReport, $ids), 'le second envoi du même rapport invite de nouveau');
		$this->assertEquals(2, $this->invited($eContractTo)->count(), 'une souscription reprise donne deux brouillons sur la cible');

		// Le rapport relu les met à part, et un envoi sans ligne prête se refuse.
		$this->assertEquals([SubscriptionLib::RENEWAL_PRESENT], array_values(array_unique($this->report($eContractFrom, $eContractTo))), 'le rapport relu propose de nouveau les invités');

		$this->assertEquals([\FailAction::class, 'Contract::renew.empty'], $this->executePage('amap/contract:doRenew', [
			'id' => $eContractTo['id'],
			'from' => $eContractFrom['id'],
			'subscriptions' => array_map(strval(...), $ids)
		]), 'un envoi sans personne à inviter n\'est pas refusé');

	}

	public function testTheFollowUpSaysWhoRenewed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractTo, $cSubscriptionTo, $customers] = $this->invitedScene(['Alice', 'Bruno', 'Dora']);

		$eSubscriptionAlice = $this->of($cSubscriptionTo, $customers['Alice']);
		$eSubscriptionDora = $this->of($cSubscriptionTo, $customers['Dora']);

		SubscriptionLib::sign(SubscriptionLib::getById($eSubscriptionAlice['id'], Subscription::getSelection()), $this->consent());

		$this->decline($eSubscriptionDora);

		// Le suivi que la page pose sur le contrat (`cSubscriptionRenewed`).
		$cSubscriptionRenewed = SubscriptionLib::getRenewedByContract($eContractTo);

		$this->assertEquals(Subscription::SIGNED, $cSubscriptionRenewed[$eSubscriptionAlice['id']]['status'], 'le suivi ne dit pas qui a reconduit');
		$this->assertTrue($cSubscriptionRenewed[$eSubscriptionDora['id']]['declinedAt'] !== NULL, 'le suivi ne dit pas qui ne reprend pas');

		// Le brouillon de Bruno est né de l'invitation : il attend sa signature, il n'est pas une réponse.
		$eSubscriptionBruno = $this->of($cSubscriptionTo, $customers['Bruno']);

		$this->assertEquals(
			[Subscription::RENEWED_SIGNED, Subscription::RENEWED_UNSIGNED, Subscription::RENEWED_DECLINED],
			[
				$cSubscriptionRenewed[$eSubscriptionAlice['id']]->getRenewedState(),
				$cSubscriptionRenewed[$eSubscriptionBruno['id']]->getRenewedState(),
				$cSubscriptionRenewed[$eSubscriptionDora['id']]->getRenewedState()
			],
			'le suivi ne dit pas que le brouillon de l\'invitation attend la signature'
		);

		$producer = $this->tab($eContractTo, Contract::PRODUCER);

		$this->assertEquals(0, substr_count($producer, 'doRemindRenewal"'), 'une invitation envoyée aujourd\'hui se relance');
		$this->assertFalse(str_contains($producer, 'doRemindRenewals'), 'la relance groupée s\'annonce pour une seule invitation sans réponse');

		// Dora de nouveau en attente : deux sans réponse, mais toutes deux invitées aujourd'hui, que la
		// relance groupée sauterait.
		$this->decline($eSubscriptionDora, NULL);

		$producer = $this->tab($eContractTo, Contract::PRODUCER);

		$this->assertFalse(str_contains($producer, 'doRemindRenewals'), 'la relance groupée compte les invitations envoyées aujourd\'hui');

		// Bruno et Dora attendent depuis hier.
		$this->remindedYesterday($this->of($cSubscriptionTo, $customers['Bruno']));
		$this->remindedYesterday($eSubscriptionDora);

		$producer = $this->tab($eContractTo, Contract::PRODUCER);

		$this->assertEquals(2, substr_count($producer, 'doRemindRenewal"'), 'chaque invitation sans réponse ne porte pas sa relance');
		$this->assertTrue(str_contains($producer, 'doRemindRenewals'), 'la relance groupée ne s\'annonce pas à deux invitations sans réponse');

		$collective = $this->tab($eContractTo, Contract::AMAP);

		$this->assertFalse(str_contains($collective, 'doRemindRenewal'), 'le collectif relance une invitation du producteur');

	}

	public function testARenewalDraftIsOnlyInTheFollowUp(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractTo, $cSubscriptionTo, $customers] = $this->invitedScene(['Alice', 'Bruno']);

		$eSubscriptionAlice = $this->of($cSubscriptionTo, $customers['Alice']);
		$eSubscriptionBruno = $this->of($cSubscriptionTo, $customers['Bruno']);

		$this->assertTrue(SubscriptionLib::getByContract($eContractTo)->empty(), 'le brouillon d\'une invitation est dans la grille des adhérents');
		$this->assertEquals(0, SubscriptionLib::countByContract($eContractTo), 'l\'onglet compte le brouillon d\'une invitation');

		$this->connect($this->userProducer);

		// Sans rangée, l'onglet lit les dates que la grille aurait portées, à partir de la prochaine.
		$eContractRead = $this->tabData($eContractTo, Contract::PRODUCER);

		$this->assertTrue($eContractRead['cSubscription']->empty(), 'l\'onglet lit le brouillon d\'une invitation dans la grille');
		$this->assertEquals(2, $eContractRead['renewalsUnsigned'], 'l\'onglet ne compte pas les deux invitations sans réponse');
		$this->assertTrue($eContractRead['cDistributionFollowing']->notEmpty(), 'l\'onglet ne lit pas les dates à venir sous le bloc vide');
		$this->assertEquals($eContractRead['eDistributionNext']['id'], $eContractRead['cDistributionFollowing']->first()['id'], 'les dates sous le bloc vide ne partent pas de la prochaine');
		$this->assertTrue($eContractRead['calendar'] !== [], 'l\'onglet ne lit pas le calendrier sous le bloc vide');

		// Le nom d'une invitation du suivi mène à sa souscription, d'un côté comme de l'autre.
		$producer = $this->tab($eContractTo, Contract::PRODUCER);

		foreach([$eSubscriptionAlice, $eSubscriptionBruno] as $eSubscription) {
			$this->assertTrue(str_contains($producer, 'href="/ferme/'.$this->structureFirst.'/amap/'.$eContractTo['producer']['id'].'/souscriptions/'.$eSubscription['id'].'"'), 'le nom du suivi ne mène pas à la souscription '.$eSubscription['id']);
		}

		$collective = $this->tab($eContractTo, Contract::AMAP);

		$this->assertTrue(str_contains($collective, 'href="'.ProducerUi::urlSheet($eContractTo['producer']).'/souscriptions/'.$eSubscriptionBruno['id'].'"'), 'le nom du suivi ne mène pas le collectif à la souscription');

		// Signé, le brouillon rejoint la grille ; celui d'une inscription y est déjà, avec son badge.
		$this->connect(self::USER);

		SubscriptionLib::sign(SubscriptionLib::getById($eSubscriptionAlice['id'], Subscription::getSelection()), $this->consent());

		$eCustomerCarla = $this->customer($eStructureAmap, 'Carla', email: 'zzrenew.carla@example.org');
		$eProduct = ContractProductLib::getByContract($eContractTo)->first()['product'];
		$ePoint = ProducerLib::getPointsByAmap($eStructureAmap)->first();
		$eSubscriptionCarla = $this->subscribe($eStructureAmap, $eContractTo, $this->post($eContractTo, $eCustomerCarla, $eProduct, $ePoint, ContractLib::getDistributionsByContract($eContractTo)->getIds()));

		$this->assertEquals(
			[$eSubscriptionAlice['id'], $eSubscriptionCarla['id']],
			SubscriptionLib::getByContract($eContractTo)->getIds(),
			'la grille ne porte pas la souscription signée et le brouillon de l\'inscription, ou porte encore le brouillon de l\'invitation'
		);
		$this->assertEquals(2, SubscriptionLib::countByContract($eContractTo), 'l\'onglet ne compte pas ce que la grille montre');

		$this->connect($this->userProducer);

		$eContractRead = $this->tabData($eContractTo, Contract::PRODUCER);

		$this->assertEquals([$eSubscriptionAlice['id'], $eSubscriptionCarla['id']], $eContractRead['cSubscription']->getIds(), 'la grille ne revient pas avec une souscription signée');
		$this->assertEquals(1, $eContractRead['renewalsUnsigned'], 'l\'onglet compte encore l\'invitation signée parmi celles sans réponse');

	}

	public function testARemindStartsAgainOncePerDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractTo, $cSubscriptionTo, $customers] = $this->invitedScene(['Alice', 'Bruno']);

		$eSubscriptionBruno = $this->of($cSubscriptionTo, $customers['Bruno']);

		$this->remindedYesterday($eSubscriptionBruno);

		// L'heure se fige : la relance la date, et une seconde qui tourne pendant l'action la décalerait.
		$this->setClock(\Clock::datetime());
		$remindedAt = \Clock::datetime();

		$action = $this->executePageAction('amap/subscription:doRemindRenewal', ['id' => $eSubscriptionBruno['id']]);

		$this->assertTrue($action instanceof \ReloadAction, 'la relance est refusée ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		$this->assertEquals($remindedAt, $this->states($this->invited($eContractTo))[$customers['Bruno']['id']][2], 'la relance ne repart pas de sa date');

		$this->assertEquals([\FailAction::class, 'Subscription::renewal.remindedToday'], $this->executePage('amap/subscription:doRemindRenewal', ['id' => $eSubscriptionBruno['id']]), 'une seconde relance part le même jour');

		$this->connect($this->userEmployee);

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscription:doRemindRenewal', ['id' => $eSubscriptionBruno['id']])[0], 'un autre que le producteur relance');

		$this->connect($this->userProducer);

		$eSubscriptionAlice = $this->of($cSubscriptionTo, $customers['Alice']);

		SubscriptionLib::sign(SubscriptionLib::getById($eSubscriptionAlice['id'], Subscription::getSelection()), $this->consent());

		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'Subscription::renewal.answered'], $this->executePage('amap/subscription:doRemindRenewal', ['id' => $eSubscriptionAlice['id']]), 'une invitation signée se relance');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus de la relance d\'une invitation signée laisse une transaction ouverte');

		// La page ne juge que le droit, et le Lib relit l'état sous le verrou : une signature peut tomber
		// entre la lecture de la page et l'écriture, et le refus referme sa transaction.
		$fw = new \FailWatch();
		$states = \ModuleModel::getTransactionStates();

		SubscriptionLib::remindRenewal($eSubscriptionAlice);

		$this->assertTrue($fw->has('Subscription::renewal.answered'), 'le Lib relance une invitation signée entre-temps');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus de la relance laisse une transaction ouverte');

		// Un contrat clos aux souscriptions ou archivé ne relance plus : l'e-mail ferait signer ce qu'il refuse.
		$this->remindedYesterday($eSubscriptionBruno);
		$this->tune($eContractTo, ['subscriptionEndAt' => date('Y-m-d', \Clock::shift('-1 day'))]);

		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'Subscription::closed'], $this->executePage('amap/subscription:doRemindRenewal', ['id' => $eSubscriptionBruno['id']]), 'une invitation se relance sur un contrat clos aux souscriptions');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus de la relance sur un contrat clos laisse une transaction ouverte');

		$this->tune($eContractTo, ['subscriptionEndAt' => NULL, 'status' => Contract::ARCHIVED]);

		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'Subscription::closed'], $this->executePage('amap/subscription:doRemindRenewal', ['id' => $eSubscriptionBruno['id']]), 'une invitation se relance sur un contrat archivé');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus de la relance sur un contrat archivé laisse une transaction ouverte');

		// La page restée ouverte sur le contrat d'avant : le Lib relit les colonnes du contrat sous son
		// verrou, et ne relance pas sur la foi de la lecture de la page.
		$eSubscriptionBrunoRead = SubscriptionLib::getById($eSubscriptionBruno['id'], Subscription::getSelection());
		$eSubscriptionBrunoRead['contract']['status'] = Contract::OPEN;

		$this->assertTrue($eSubscriptionBrunoRead->acceptRemindRenewal(), 'la lecture d\'avant l\'archivage ne relance plus');

		$fw = new \FailWatch();
		$states = \ModuleModel::getTransactionStates();
		$invitedAt = SubscriptionLib::getById($eSubscriptionBruno['id'], ['invitedAt'])['invitedAt'];

		SubscriptionLib::remindRenewal($eSubscriptionBrunoRead);

		$this->assertTrue($fw->has('Subscription::closed'), 'le Lib relance sur un contrat archivé depuis la lecture de la page');
		$this->assertEquals($invitedAt, SubscriptionLib::getById($eSubscriptionBruno['id'], ['invitedAt'])['invitedAt'], 'le refus de la relance sur un contrat archivé écrit sa date');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus de la relance sur un contrat archivé laisse une transaction ouverte');

	}

	public function testTheGroupRemindSkipsWhoWasRemindedToday(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractTo, $cSubscriptionTo, $customers] = $this->invitedScene(['Alice', 'Bruno', 'Carla', 'Dora']);

		// Alice, Bruno et Carla attendent depuis hier, Dora a été invitée aujourd'hui.
		foreach(['Alice', 'Bruno', 'Carla'] as $name) {
			$this->remindedYesterday($this->of($cSubscriptionTo, $customers[$name]));
		}

		$action = $this->executePageAction('amap/contract:doRemindRenewals', ['id' => $eContractTo['id']]);

		$this->assertTrue($action instanceof \ReloadAction, 'la relance groupée est refusée ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		$this->assertEquals(['reminded' => 3, 'skipped' => 1], new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action), 'la relance groupée ne saute pas l\'invitation du jour');

		$action = $this->executePageAction('amap/contract:doRemindRenewals', ['id' => $eContractTo['id']]);

		$this->assertEquals(['reminded' => 0, 'skipped' => 4], new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action), 'une relance groupée rejouée le même jour relance de nouveau');

		// Clos aux souscriptions, le contrat ne relance plus personne, et rien ne se compte comme sauté.
		foreach(['Alice', 'Bruno'] as $name) {
			$this->remindedYesterday($this->of($cSubscriptionTo, $customers[$name]));
		}

		$this->tune($eContractTo, ['subscriptionEndAt' => date('Y-m-d', \Clock::shift('-1 day'))]);

		$action = $this->executePageAction('amap/contract:doRemindRenewals', ['id' => $eContractTo['id']]);

		$this->assertEquals(['reminded' => 0, 'skipped' => 0], new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action), 'une relance groupée part sur un contrat clos aux souscriptions');

	}

	public function testTheSecondAdherentDoesNotSignForTheHolder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution);

		$eCustomerHolder = $this->customer($eStructureAmap, 'Alice', email: 'zzrenew.alice@example.org');
		$eCustomerSecond = $this->customer($eStructureAmap, 'Sam', $this->getUser($this->userEmployee), 'zzrenew.sam@example.org');

		$eSubscriptionFrom = $this->engage($eStructureAmap, $eContractFrom, $eCustomerHolder, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscriptionFrom['id'], 'customerSecond' => $eCustomerSecond['id'], 'secondPickup' => Subscription::EITHER]), 'témoin : le producteur ne désigne pas le second adhérent');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doRenew', [
			'id' => $eContractTo['id'],
			'from' => $eContractFrom['id'],
			'subscriptions' => [(string)$eSubscriptionFrom['id']]
		]), 'témoin : l\'invitation est refusée');

		$eSubscriptionTo = $this->invited($eContractTo)->first();

		$this->assertEquals($eCustomerSecond['id'], $eSubscriptionTo['customerSecond']['id'], 'le brouillon ne reprend pas le second adhérent');

		$this->connect($this->userEmployee);

		$this->assertEquals([\NotAllowedAction::class, 'canSign'], $this->executePage('amap/subscription:sign', ['id' => $eSubscriptionTo['id']], 'GET'), 'le second adhérent ouvre la signature du titulaire');
		$this->assertEquals([\NotAllowedAction::class, 'canSign'], $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionTo['id']] + $this->consent()), 'le second adhérent signe à la place du titulaire');

	}

	/**
	 * Le premier verrou des gestes qui invitent, éprouvé par deux processus réels, sur le modèle de
	 * `DistributionHolderCancelTest` : A tient le verrou du contrat du décor des courses cinq secondes, B lance
	 * le geste une seconde après et doit l'attendre plus d'une seconde, ce qui laisse à son démarrage
	 * le temps d'une machine chargée. Deux transactions annulées : le décor de la
	 * transaction du test est invisible aux processus lancés, et la course ne porte que sur le verrou.
	 *
	 * La relance unitaire part d'une souscription sans invitation, que `acceptRemindRenewal()` refuse
	 * une fois le verrou pris : aucun e-mail ne part, et l'attente seule est mesurée.
	 */
	public function testARemindWaitsForTheContractLikeTheGroupRemind(): void {

		if($this->assertRace() === FALSE) {
			return;
		}

		$processA = $this->spawn($this->holdContract($this->raceContract));

		sleep(1);

		$processB = $this->spawn(
			'\\amap\\Subscription::model()->beginTransaction();'
			.'$e = \\amap\\SubscriptionLib::getById('.$this->raceSubscription.', \\amap\\Subscription::getSelection());'
			.'$t = microtime(TRUE);'
			.'\\amap\\SubscriptionLib::remindRenewal($e);'
			.'echo "WAIT:", microtime(TRUE) - $t;'
			.'\\amap\\Subscription::model()->rollBack();'
		);

		$outputB = $this->finish($processB);
		$outputA = $this->finish($processA);

		$this->assertTrue(str_contains($outputA, 'LOCKED'), 'le premier processus ne verrouille pas : '.$outputA);
		$this->assertTrue(preg_match('/WAIT:([0-9.]+)/', $outputB, $match) === 1 and (float)$match[1] > 1.0, 'la relance unitaire n\'attend pas le verrou du contrat : '.$outputB);

	}

	/**
	 * L'envoi prend le même verrou avant de relire les invitations déjà posées (H2). Le processus B
	 * l'appelle sur une source fabriquée, dont la création lève une fois le verrou pris : il mesure
	 * l'attente jusqu'à cette levée, et sa transaction est annulée.
	 */
	public function testRenewWaitsForTheContract(): void {

		if($this->assertRace() === FALSE) {
			return;
		}

		$processA = $this->spawn($this->holdContract($this->raceContract));

		sleep(1);

		$processB = $this->spawn(
			'\\amap\\Subscription::model()->beginTransaction();'
			.'$c = new \\Collection([new \\amap\\Subscription(["id" => 0, "renewal" => \\amap\\SubscriptionLib::RENEWAL_READY, "eSubscriptionRenewed" => new \\amap\\Subscription(["contract" => new \\amap\\Contract(["id" => '.$this->raceContract.'])])])]);'
			.'$t = microtime(TRUE);'
			.'try { \\amap\\SubscriptionLib::renew($c, [0]); } catch(\\Throwable $e) {}'
			.'echo "WAIT:", microtime(TRUE) - $t;'
			.'\\amap\\Subscription::model()->rollBack();'
		);

		$outputB = $this->finish($processB);
		$outputA = $this->finish($processA);

		$this->assertTrue(str_contains($outputA, 'LOCKED'), 'le premier processus ne verrouille pas : '.$outputA);
		$this->assertTrue(preg_match('/WAIT:([0-9.]+)/', $outputB, $match) === 1 and (float)$match[1] > 1.0, 'l\'envoi n\'attend pas le verrou du contrat : '.$outputB);

	}

	public function testTheRenewalPageAsksForTheMembershipOnlyWhenItLapses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractTo, $cSubscriptionTo, $customers] = $this->invitedScene(['Alice']);

		$eCustomerAlice = $this->account($customers['Alice']);
		$eSubscriptionAlice = $this->of($cSubscriptionTo, $eCustomerAlice);

		$this->membershipRequired($eStructureAmap);

		$this->connect($this->userEmployee);

		$data = $this->renewalData($eStructureAmap, $eSubscriptionAlice);

		$this->assertTrue($data->renewal, 'le brouillon d\'une invitation ouverte n\'a pas sa page de signature');

		$page = $this->renewalPage($data);

		$this->assertTrue(str_contains($page, 'name="price"'), 'la carte de l\'adhésion ne propose pas le tarif');
		$this->assertTrue(str_contains($page, 'doDeclineRenewal'), 'la page n\'offre pas de répondre qu\'on ne reprend pas');

		$header = $this->memberHeader($eStructureAmap, $data->eSubscription, sign: FALSE);

		$this->assertFalse(str_contains($header, SubscriptionUi::urlSign($data->eSubscription)), 'l\'en-tête de la page de l\'invitation ouvre aussi le panneau de signature');

		// Une adhésion qui couvre le début du contrat n'a plus rien à renouveler.
		$this->connect(self::USER);
		$this->covering($eStructureAmap, $eCustomerAlice, $eContractTo['startAt']);
		$this->connect($this->userEmployee);

		$page = $this->renewalPage($this->renewalData($eStructureAmap, $eSubscriptionAlice));

		$this->assertFalse(str_contains($page, 'name="price"'), 'l\'adhésion qui couvre le contrat propose encore son tarif');

	}

	public function testSigningTheInvitationRenewsTheMembershipOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution);
		$eContractOther = $this->target($eContractFrom, $eProduct, $cDistribution);

		$eCustomerAlice = $this->customer($eStructureAmap, 'Alice', $this->getUser($this->userEmployee), 'zzrenew.alice@example.org');
		$eSubscriptionFrom = $this->engage($eStructureAmap, $eContractFrom, $eCustomerAlice, $eProduct, $ePoint, $cDistribution);

		foreach([$eContractTo, $eContractOther] as $eContract) {
			SubscriptionLib::renew(SubscriptionLib::getRenewal($eContractFrom, SubscriptionLib::getNewForRenewal($eContract)), [$eSubscriptionFrom['id']]);
		}

		$cMembershipPrice = $this->membershipRequired($eStructureAmap);

		$eSubscriptionTo = $this->invited($eContractTo)->first();
		$eSubscriptionOther = $this->invited($eContractOther)->first();

		$this->decline($eSubscriptionTo);

		$this->connect($this->userEmployee);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', [
			'id' => $eSubscriptionTo['id'],
			'price' => (string)$cMembershipPrice->first()['id']
		] + $this->consent()), 'la signature de l\'invitation est refusée');

		$eSubscriptionTo = SubscriptionLib::getById($eSubscriptionTo['id'], Subscription::getSelection());

		$this->assertEquals([Subscription::SIGNED, NULL], [$eSubscriptionTo['status'], $eSubscriptionTo['declinedAt']], 'la signature ne répond pas à l\'invitation déclinée');

		$this->assertTrue(MembershipLib::getDueByCustomer($eStructureAmap, $eCustomerAlice)->notEmpty(), 'la signature ne laisse pas d\'adhésion à régler');

		$eMembership = MembershipLib::getByCustomer($eCustomerAlice)->first();

		$this->assertEquals(
			[Membership::VALID, Membership::FORM, 25.0, MembershipPriceUi::getNameDefault()],
			[$eMembership['status'], $eMembership['source'], $eMembership['amount'], $eMembership['priceName']],
			'l\'adhésion renouvelée ne naît pas comme celle qu\'accepte le bureau'
		);
		$this->assertTrue($eMembership['endAt'] >= $eContractTo['startAt'], 'l\'adhésion renouvelée ne couvre pas le contrat');

		// La seconde invitation, signée ensuite, est couverte par l'adhésion que la première a renouvelée.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionOther['id']] + $this->consent()), 'la seconde signature est refusée');

		$this->assertEquals(1, MembershipLib::getByCustomer($eCustomerAlice)->count(), 'deux signatures renouvellent deux adhésions');

	}

	public function testARefusedSignatureRenewsNoMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractTo, $cSubscriptionTo, $customers] = $this->invitedScene(['Alice', 'Bruno']);

		$eCustomerAlice = $this->account($customers['Alice']);

		$price = (string)$this->membershipRequired($eStructureAmap)->first()['id'];
		$this->tune($eContractTo, ['places' => 1]);

		// Bruno prend la dernière place, signé par le producteur sur une adhésion qui couvre déjà le contrat.
		$this->covering($eStructureAmap, $customers['Bruno'], $eContractTo['startAt']);
		SubscriptionLib::sign(SubscriptionLib::getById($this->of($cSubscriptionTo, $customers['Bruno'])['id'], Subscription::getSelection()), $this->consent());

		$this->connect($this->userEmployee);

		$this->assertEquals([\FailAction::class, 'Subscription::contract.signFull'], $this->executePage('amap/subscription:doSign', ['id' => $this->of($cSubscriptionTo, $customers['Alice'])['id'], 'price' => $price] + $this->consent()), 'la signature sur un contrat complet n\'est pas refusée');

		$this->assertEquals(0, MembershipLib::getByCustomer($eCustomerAlice)->count(), 'une signature refusée laisse une adhésion');

	}

	public function testTheProducerDoesNotRenewTheMembershipForTheAdherent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractTo, $cSubscriptionTo, $customers] = $this->invitedScene(['Alice']);

		$price = (string)$this->membershipRequired($eStructureAmap)->first()['id'];

		$this->connect($this->userProducer);

		$this->assertEquals([\FailAction::class, 'Subscription::customer.membership'], $this->executePage('amap/subscription:doSign', ['id' => $this->of($cSubscriptionTo, $customers['Alice'])['id'], 'price' => $price] + $this->consent()), 'le producteur renouvelle l\'adhésion en signant pour l\'adhérent');

		$this->assertEquals(0, MembershipLib::getByCustomer($customers['Alice'])->count(), 'la signature refusée du producteur laisse une adhésion');

		// La page vue par qui signe pour l'adhérent n'a ni le choix de l'adhésion ni l'envoi.
		$this->connect(self::USER);
		$eCustomerAlice = $this->account($customers['Alice']);
		$this->connect($this->userEmployee);

		$data = $this->renewalData($eStructureAmap, $this->of($cSubscriptionTo, $eCustomerAlice));
		$data->eSubscription['forOther'] = TRUE;
		$page = $this->renewalPage($data);

		$this->assertFalse(str_contains($page, 'name="price"'), 'qui signe pour l\'adhérent choisit le tarif de son adhésion');
		$this->assertFalse(str_contains($page, 'name="acceptConditions"'), 'qui ne peut pas envoyer a une case d\'engagement qui ne mène nulle part');

		$this->connect($this->userProducer);

		// L'adhésion qui couvre déjà le contrat laisse le producteur signer pour lui.
		$this->connect(self::USER);
		$this->covering($eStructureAmap, $customers['Alice'], $eContractTo['startAt']);
		$this->connect($this->userProducer);

		// Le producteur répond pour l'adhérent comme il signe pour lui, et la réponse se dit à la
		// troisième personne. Déclinée, l'invitation se signe encore.
		$action = $this->executePageAction('amap/subscription:doDeclineRenewal', ['id' => $this->of($cSubscriptionTo, $customers['Alice'])['id']]);

		$this->assertTrue($action instanceof \ReloadAction, 'le producteur ne répond pas pour l\'adhérent ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		$this->assertEquals('Subscription::renewalDeclinedForOther', new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action), 'la réponse du producteur reçoit le message écrit pour l\'adhérent');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $this->of($cSubscriptionTo, $customers['Alice'])['id']] + $this->consent()), 'le producteur ne signe plus pour l\'adhérent dont l\'adhésion couvre le contrat');

	}

	public function testADeclinedInvitationLeavesTheGridAndCanBeSentAgain(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractTo, $cSubscriptionTo, $customers] = $this->invitedScene(['Alice']);

		$eCustomerAlice = $this->account($customers['Alice']);
		$eSubscriptionAlice = $this->of($cSubscriptionTo, $eCustomerAlice);

		$this->connect($this->userEmployee);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doDeclineRenewal', ['id' => $eSubscriptionAlice['id']]), 'l\'adhérent ne peut pas répondre qu\'il ne reprend pas');
		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'Subscription::renewal.answered'], $this->executePage('amap/subscription:doDeclineRenewal', ['id' => $eSubscriptionAlice['id']]), 'une invitation se décline deux fois');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus d\'un second déclin laisse une transaction ouverte');

		$this->assertTrue(SubscriptionLib::getById($eSubscriptionAlice['id'], Subscription::getSelection())['declinedAt'] !== NULL, 'la réponse n\'est pas écrite');
		$this->assertFalse(SubscriptionLib::getByContract($eContractTo)->offsetExists($eSubscriptionAlice['id']), 'le brouillon décliné reste dans la grille des adhérents');
		$this->assertEquals(SubscriptionLib::getByContract($eContractTo)->count(), SubscriptionLib::countByContract($eContractTo), 'l\'onglet compte le brouillon décliné que la grille ne montre pas');

		// Le collectif lit, seul le producteur réinvite.
		$this->connect($this->userProducer);

		$producer = $this->tab($eContractTo, Contract::PRODUCER);
		$this->assertTrue(str_contains($producer, 'doReinviteRenewal'), 'l\'invitation déclinée, seule de la saison, n\'offre pas de réinviter');

		$this->remindedYesterday($eSubscriptionAlice);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doReinviteRenewal', ['id' => $eSubscriptionAlice['id']]), 'le producteur ne peut pas réinviter');
		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'Subscription::renewal.reinvited'], $this->executePage('amap/subscription:doReinviteRenewal', ['id' => $eSubscriptionAlice['id']]), 'une invitation qui attend sa réponse se réinvite');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus de la réinvitation laisse une transaction ouverte');

		$eSubscriptionAlice = SubscriptionLib::getById($eSubscriptionAlice['id'], Subscription::getSelection());

		$this->assertEquals([NULL, \Clock::date()], [$eSubscriptionAlice['declinedAt'], substr($eSubscriptionAlice['invitedAt'], 0, 10)], 'la réinvitation n\'efface pas la réponse ou ne repart pas d\'aujourd\'hui');

	}

	public function testTheFollowUpSaysWhoseMembershipIsRenewed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractTo, $cSubscriptionTo, $customers] = $this->invitedScene(['Alice', 'Bruno', 'Carla']);

		// Carla a signé avant que le collectif exige l'adhésion : plus d'invitation où la renouveler.
		SubscriptionLib::sign(SubscriptionLib::getById($this->of($cSubscriptionTo, $customers['Carla'])['id'], Subscription::getSelection()), $this->consent());

		$this->membershipRequired($eStructureAmap);
		$this->covering($eStructureAmap, $customers['Alice'], $eContractTo['startAt']);

		$this->connect($this->userProducer);

		$covered = [];

		foreach($this->tabData($eContractTo, Contract::AMAP)['cSubscriptionRenewed'] as $eSubscription) {
			$covered[$eSubscription['customer']['id']] = $eSubscription['membershipCovered'];
		}

		ksort($covered);

		$expected = [$customers['Alice']['id'] => TRUE, $customers['Bruno']['id'] => FALSE, $customers['Carla']['id'] => FALSE];
		ksort($expected);

		$this->assertEquals($expected, $covered, 'le suivi ne sait pas quelle adhésion couvre le contrat');

	}

	public function testAFullContractIsSaidInsteadOfSigned(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractTo, $cSubscriptionTo, $customers] = $this->invitedScene(['Alice', 'Bruno', 'Carla', 'Dora']);

		$eCustomerAlice = $this->account($customers['Alice']);
		$eSubscriptionAlice = $this->of($cSubscriptionTo, $eCustomerAlice);

		$this->remindedYesterday($eSubscriptionAlice);
		$this->remindedYesterday($this->of($cSubscriptionTo, $customers['Bruno']));

		// Carla prend la seule place : Alice et Bruno attendent sur un contrat complet, Dora a décliné.
		$this->tune($eContractTo, ['places' => 1]);
		SubscriptionLib::sign(SubscriptionLib::getById($this->of($cSubscriptionTo, $customers['Carla'])['id'], Subscription::getSelection()), $this->consent());
		$this->decline($this->of($cSubscriptionTo, $customers['Dora']));

		$this->connect($this->userProducer);

		$eContractRead = $this->tabData($eContractTo, Contract::PRODUCER);

		$this->assertEquals([TRUE, 0], [$eContractRead['renewalFull'], $eContractRead['renewalsAwaited']], 'le suivi ne sait pas que le contrat est complet');

		$producer = $this->tab($eContractTo, Contract::PRODUCER);

		$this->assertEquals(0, substr_count($producer, 'doRemindRenewal"'), 'une invitation se relance sur un contrat complet');
		$this->assertFalse(str_contains($producer, 'doReinviteRenewal'), 'une invitation déclinée se renvoie sur un contrat complet');
		$this->assertFalse(str_contains($producer, 'doRemindRenewals'), 'la relance groupée compte les invitations d\'un contrat complet');

		$this->connect($this->userEmployee);

		$data = $this->renewalData($eStructureAmap, $eSubscriptionAlice);

		$this->assertFalse($data->eSubscription->acceptSignPlaces(), 'la page de l\'invitation ne sait pas que le contrat est complet');

		$page = $this->renewalPage($data);

		$this->assertTrue(str_contains($page, 'doDeclineRenewal'), 'la page de l\'invitation ne laisse plus répondre qu\'on ne reprend pas');

		$this->assertEquals([\FailAction::class, 'Subscription::contract.signFull'], $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionAlice['id']] + $this->consent()), 'la signature passe sur un contrat complet');

	}

	public function testARenewalStartsAtThePlaceAndSigns(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscriptionAlice, $cDistributionTo] = $this->placeFreeLater();

		$placeFreeFrom = $this->getDeliveryDate($this->nth($cDistributionTo, 2));
		$positionsFree = range(2, $cDistributionTo->count() - 1);

		$this->connect($this->userEmployee);

		$data = $this->renewalData($eStructureAmap, $eSubscriptionAlice);

		$this->assertTrue($data->eSubscription->acceptSignPlaces(), 'témoin : le contrat se dit complet alors qu\'une place s\'y libère');
		$this->assertEquals(NULL, $data->placeFreeFrom, 'la page refuse encore la signature d\'un renouvellement que la place dépasse');
		$this->assertEquals($placeFreeFrom, $data->eSubscription['startAt'], 'la page n\'annonce pas le début à la place libre');
		$this->assertEquals(count($positionsFree), $data->counts[SubscriptionDistribution::KEPT], 'la page compte encore les distributions d\'avant la place');
		$this->assertEquals(count($positionsFree), $data->eSubscription['billedDistributions'], 'le montant annoncé compte encore les distributions d\'avant la place');

		$page = $this->renewalPage($data);

		$this->assertTrue(preg_match('/<input[^>]* name="startAt"[^>]*>/', $page, $input) === 1 and str_contains($input[0], 'value="'.$placeFreeFrom.'"'), 'la date lue ne voyage pas dans le formulaire');
		$this->assertTrue(str_contains($page, 'data-wrapper="startAt"'), 'les boutons ne portent pas le refus d\'une place qui a bougé');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionAlice['id'], 'startAt' => $placeFreeFrom] + $this->consent()), 'la signature du renouvellement recalé est refusée');

		$eSubscription = SubscriptionLib::getById($eSubscriptionAlice['id'], Subscription::getSelection());

		$this->assertEquals(Subscription::SIGNED, $eSubscription['status'], 'le renouvellement recalé n\'est pas signé');
		$this->assertEquals($placeFreeFrom, $eSubscription['startAt'], 'la souscription signée ne commence pas à la place');
		$this->assertEquals($this->dates($cDistributionTo, $positionsFree), $this->kept($eSubscription), 'la souscription signée garde des distributions d\'avant la place');
		$this->assertEquals($data->eSubscription['amountShown'], $this->viewData('amap/'.$eStructureAmap['id'].'/souscriptions/'.$eSubscription['id'], ['id' => $eStructureAmap['id'], 'subscription' => $eSubscription['id']])->eSubscription['amountShown'], 'la fiche signée n\'engage pas le montant que la page annonçait');

	}

	/**
	 * Le délai du changement de formule que le panneau nomme se compte sur les dates qui restent à
	 * partir de la place : un délai de six sur un brouillon recalé de moins de six dates vise la
	 * dernière qu'il porte, et non la sixième, qu'il ne porte plus.
	 */
	public function testARenewalAtThePlaceNamesTheChangeOnItsDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscriptionAlice, $cDistributionTo] = $this->placeFreeLater(['changeDelay' => 6]);

		$positionsFree = range(2, $cDistributionTo->count() - 1);

		if($this->assertDecorPresent(count($positionsFree) < 6, 'un brouillon recalé de moins de six dates, pour que le délai dépasse ce qui reste') === FALSE) {
			return;
		}

		$this->connect($this->userEmployee);

		$data = $this->renewalData($eStructureAmap, $eSubscriptionAlice);

		$this->assertEquals(count($positionsFree), $data->counts[SubscriptionDistribution::KEPT], 'témoin : la page ne recale pas le brouillon à la place');
		$this->assertEquals(count($positionsFree), $data->eSubscription['changeRank'], 'le délai du changement de formule compte encore les distributions d\'avant la place');

	}

	public function testADraftWrittenForAnotherKeepsTheRefusal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscriptionAlice, $cDistributionTo] = $this->placeFreeLater();

		// Sans `build()` : seule la reprise distingue le brouillon d'une invitation de celui qu'un
		// producteur écrit pour un tiers, et aucun formulaire ne retire la reprise d'un brouillon.
		$eSubscriptionAlice['renewedFrom'] = new Subscription();
		Subscription::model()->select(['renewedFrom'])->update($eSubscriptionAlice);

		$this->connect($this->userEmployee);

		$this->assertEquals([\FailAction::class, 'Subscription::contract.signFreeFrom'], $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionAlice['id']] + $this->consent()), 'le brouillon écrit pour un tiers se signe en perdant ses distributions d\'avant la place');

		$eSubscription = SubscriptionLib::getById($eSubscriptionAlice['id'], Subscription::getSelection());

		$this->assertEquals(Subscription::DRAFT, $eSubscription['status'], 'le brouillon refusé est signé');
		$this->assertEquals($this->dates($cDistributionTo, range(0, $cDistributionTo->count() - 1)), $this->kept($eSubscription), 'le brouillon refusé a perdu des distributions');

	}

	public function testAPlaceThatMovesSinceTheReadingRefusesTheSignature(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscriptionAlice, $cDistributionTo, $cSubscriptionTo, $customers] = $this->placeFreeLater();

		$this->connect($this->userEmployee);

		$startAtRead = $this->renewalData($eStructureAmap, $eSubscriptionAlice)->eSubscription['startAt'];

		$this->assertEquals($this->getDeliveryDate($this->nth($cDistributionTo, 2)), $startAtRead, 'témoin : la page n\'annonce pas le début à la place libre');

		// Sans `build()` : l'arrêt de Bruno reculé d'une distribution après la lecture de la page, que
		// rien dans le produit ne fait d'un geste, pour que la place bouge entre la lecture et l'envoi.
		$eSubscriptionBruno = $this->of($cSubscriptionTo, $customers['Bruno']);
		$eSubscriptionBruno['endAt'] = $this->getDeliveryDate($this->nth($cDistributionTo, 2));
		Subscription::model()->select(['endAt'])->update($eSubscriptionBruno);

		$action = $this->executePageAction('amap/subscription:doSign', ['id' => $eSubscriptionAlice['id'], 'startAt' => $startAtRead] + $this->consent());

		$this->assertTrue($action instanceof \FailAction, 'la signature passe sur une place qui a bougé depuis la lecture ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);

		[[$failName, $message, $wrapper]] = $fail->format();

		$this->assertEquals('Subscription::startAt.placeMoved', $failName, 'le refus n\'est pas celui d\'une place qui a bougé');
		$this->assertEquals('startAt', $wrapper, 'le refus ne se rattache pas aux boutons de la page');
		$this->assertEquals($this->getDeliveryDate($this->nth($cDistributionTo, 3)), array_column($fail->get(), 2)[0][0]['startAtSigned'], 'le refus ne dit pas la nouvelle date de la place');
		$this->assertTrue(str_contains($message, '<a onclick="location.reload()">'), 'le refus n\'offre pas de recharger la page');

		$eSubscription = SubscriptionLib::getById($eSubscriptionAlice['id'], Subscription::getSelection());

		$this->assertEquals(Subscription::DRAFT, $eSubscription['status'], 'le brouillon est signé sur une place qui a bougé');
		$this->assertEquals($this->dates($cDistributionTo, range(0, $cDistributionTo->count() - 1)), $this->kept($eSubscription), 'le refus a retiré des distributions');

		$data = $this->renewalData($eStructureAmap, $eSubscriptionAlice);

		$this->assertEquals($this->getDeliveryDate($this->nth($cDistributionTo, 3)), $data->eSubscription['startAt'], 'la page relue n\'annonce pas la nouvelle place');
		$this->assertEquals($cDistributionTo->count() - 3, $data->counts[SubscriptionDistribution::KEPT], 'la page relue ne compte pas les distributions de la nouvelle place');

	}

	public function testARenewalUnderTheMinimumTakesTheProrataMinimum(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Exactement 3 absences sur 7 : l'invitation reprend les quatre premières distributions de la
		// cible. Le contrat passe ensuite à exactement 1 absence, et la place libre à la troisième, qui
		// retire deux dates, n'en laisse que deux sur les quatre que demandent les cinq qui restent : les
		// deux suivantes les remplacent. Sans ce changement, les dates qu'une invitation reprend d'office
		// ne tombent jamais sous ce que permet le maximum d'absences, la place passée ne comptant pas
		// dans les absences (`SubscriptionLib::getRenewalShift()`). En déduction, seul régime qui
		// connait le minimum.
		[$eStructureAmap, $eSubscriptionAlice, $cDistributionTo] = $this->placeFreeLater(['absence' => Contract::DEDUCT, 'absencesMin' => 3, 'absencesMax' => 3]);

		$this->tune($eSubscriptionAlice['contract'], ['absencesMin' => 1, 'absencesMax' => 1]);

		$this->assertEquals($this->dates($cDistributionTo, [0, 1, 2, 3]), $this->kept($eSubscriptionAlice), 'témoin : l\'invitation ne reprend pas les quatre premières distributions');

		$placeFreeFrom = $this->getDeliveryDate($this->nth($cDistributionTo, 2));

		$this->connect($this->userEmployee);

		$data = $this->renewalData($eStructureAmap, $eSubscriptionAlice);

		$this->assertEquals(4, $data->counts[SubscriptionDistribution::KEPT], 'la page n\'annonce pas le minimum à partir de la place');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionAlice['id'], 'startAt' => $placeFreeFrom] + $this->consent()), 'la signature du renouvellement recalé sous le minimum est refusée');

		$this->assertEquals($this->dates($cDistributionTo, [2, 3, 4, 5]), $this->kept(SubscriptionLib::getById($eSubscriptionAlice['id'], Subscription::getSelection())), 'le renouvellement recalé ne retient pas le minimum à partir de la place');

	}

	public function testARenewalOneShortOfTheMinimumTakesTheNextDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Exactement 1 absence sur 7 : l'invitation reprend les six premières distributions. Le contrat
		// ne permet ensuite plus aucune absence, la place libre à la troisième n'en laisse que cinq,
		// toutes dues, et les quatre gardées n'en appellent qu'une seule, la dernière. En déduction, seul
		// régime qui connait le minimum.
		[$eStructureAmap, $eSubscriptionAlice, $cDistributionTo] = $this->placeFreeLater(['absence' => Contract::DEDUCT, 'absencesMin' => 1, 'absencesMax' => 1]);

		$this->tune($eSubscriptionAlice['contract'], ['absencesMin' => NULL, 'absencesMax' => 0]);

		$this->assertEquals($this->dates($cDistributionTo, [0, 1, 2, 3, 4, 5]), $this->kept($eSubscriptionAlice), 'témoin : l\'invitation ne reprend pas les six premières distributions');

		$placeFreeFrom = $this->getDeliveryDate($this->nth($cDistributionTo, 2));

		$this->connect($this->userEmployee);

		$data = $this->renewalData($eStructureAmap, $eSubscriptionAlice);

		$this->assertEquals(5, $data->counts[SubscriptionDistribution::KEPT], 'la page n\'annonce pas la distribution qui manque au minimum');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionAlice['id'], 'startAt' => $placeFreeFrom] + $this->consent()), 'la signature du renouvellement à une distribution du minimum est refusée');

		$this->assertEquals($this->dates($cDistributionTo, [2, 3, 4, 5, 6]), $this->kept(SubscriptionLib::getById($eSubscriptionAlice['id'], Subscription::getSelection())), 'le renouvellement recalé ne reprend pas la distribution qui manque au minimum');

	}

	public function testTheRenewedMembershipCoversTheContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractTo, $cSubscriptionTo, $customers] = $this->invitedScene(['Alice']);

		$this->membershipRequired($eStructureAmap);

		// La date fixe tombe la veille du contrat : la période ordinaire s'arrêterait avant lui.
		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['membershipRenewAt'] = Configuration::FIXED_DATE;
		$eConfiguration['membershipRenewDate'] = date('Y-m-d', strtotime($eContractTo['startAt'].' - 1 day'));
		// Sans `build()` : il vérifierait la date saisie au formulaire, et le décor la veut à un jour près.
		ConfigurationLib::update($eConfiguration, ['membershipRenewAt', 'membershipRenewDate']);

		$this->assertTrue(MembershipLib::getDefaultEndAt(ConfigurationLib::readByStructure($eStructureAmap), \Clock::date()) < $eContractTo['startAt'], 'témoin : la période ordinaire couvre déjà le contrat');

		$eContractToFull = ContractLib::getById($eContractTo['id']);

		// La date à couvrir est la première distribution du contrat, au plus tôt son début.
		$membershipDate = SubscriptionLib::getMembershipDateByContract($eContractToFull, $eContractTo['startAt']);

		$eMembership = SubscriptionLib::getMembershipRenewal($this->of($cSubscriptionTo, $customers['Alice']), $eContractToFull, $membershipDate);

		$this->assertEquals(\Clock::date(), $eMembership['startAt'], 'l\'adhésion ne commence pas à la signature');
		$this->assertTrue($eMembership['endAt'] >= $membershipDate, 'l\'adhésion renouvelée ne couvre pas la première distribution du contrat');
		$this->assertFalse($eMembership['renewed'], 'une première adhésion se dit renouvelée');

	}

	public function testTheSecondAdherentDoesNotDeclineForTheHolder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution);

		$eCustomerHolder = $this->customer($eStructureAmap, 'Alice', email: 'zzrenew.alice@example.org');
		$eCustomerSecond = $this->customer($eStructureAmap, 'Sam', $this->getUser($this->userEmployee), 'zzrenew.sam@example.org');

		$eSubscriptionFrom = $this->engage($eStructureAmap, $eContractFrom, $eCustomerHolder, $eProduct, $ePoint, $cDistribution);

		$this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscriptionFrom['id'], 'customerSecond' => $eCustomerSecond['id'], 'secondPickup' => Subscription::EITHER]);
		SubscriptionLib::renew(SubscriptionLib::getRenewal($eContractFrom, SubscriptionLib::getNewForRenewal($eContractTo)), [$eSubscriptionFrom['id']]);

		$eSubscriptionTo = $this->invited($eContractTo)->first();

		$this->assertEquals($eCustomerSecond['id'], $eSubscriptionTo['customerSecond']['id'], 'témoin : le brouillon ne reprend pas le second adhérent');

		$this->connect($this->userEmployee);

		$this->assertEquals([\NotAllowedAction::class, 'canSign'], $this->executePage('amap/subscription:doDeclineRenewal', ['id' => $eSubscriptionTo['id']]), 'le second adhérent répond à la place du titulaire');

	}

	/**
	 * Une invitée dont la fiche a perdu son adresse après l'invitation : l'e-mail ne partirait pas, donc
	 * ni la relance ni la réinvitation ne s'offrent ou ne s'écrivent, à l'unité comme en lot, et
	 * l'adhérent garde sa réponse « Je ne reprends pas ».
	 */
	public function testAnInvitationWithoutEmailIsNeitherRemindedNorReinvited(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContractTo, $cSubscriptionTo, $customers] = $this->invitedScene(['Alice', 'Bruno']);

		$eCustomerAlice = $this->account($customers['Alice']);

		$fw = new \FailWatch();

		// La chaîne vide est la fiche dont on efface l'adresse, enregistrée NULL.
		$eCustomerAlice->build(['email'], ['email' => ''], new \PropertyList('update'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adresse d\'Alice refusée : '.json_encode($fw->get())));

		\selling\CustomerLib::update($eCustomerAlice, ['email']);

		$eSubscriptionAlice = $this->of($cSubscriptionTo, $eCustomerAlice);

		if($this->assertDecorPresent(SubscriptionLib::getById($eSubscriptionAlice['id'], Subscription::getSelection())['customer']['email'] === NULL, 'une invitée dont la fiche n\'a plus d\'adresse') === FALSE) {
			return;
		}

		foreach(['Alice', 'Bruno'] as $name) {
			$this->remindedYesterday($this->of($cSubscriptionTo, $customers[$name]));
		}

		$invitedAt = $this->states($this->invited($eContractTo))[$eCustomerAlice['id']][2];

		$this->assertEquals(1, $this->tabData($eContractTo, Contract::PRODUCER)['renewalsAwaited'], 'le suivi compte à relancer une invitée sans adresse');

		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'Subscription::renewal.email'], $this->executePage('amap/subscription:doRemindRenewal', ['id' => $eSubscriptionAlice['id']]), 'une invitée sans adresse se relance');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus de la relance sans adresse laisse une transaction ouverte');

		$action = $this->executePageAction('amap/contract:doRemindRenewals', ['id' => $eContractTo['id']]);

		$this->assertEquals(['reminded' => 1, 'skipped' => 0], new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action), 'la relance groupée relance une invitée sans adresse');

		$this->assertEquals($invitedAt, $this->states($this->invited($eContractTo))[$eCustomerAlice['id']][2], 'une relance écrit la date d\'une invitation qu\'aucun e-mail ne porte');

		// L'adhérent répond sans adresse : sa réponse ne passe pas par un e-mail.
		$this->connect($this->userEmployee);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doDeclineRenewal', ['id' => $eSubscriptionAlice['id']]), 'l\'adhérent sans adresse ne peut plus répondre qu\'il ne reprend pas');

		$this->connect($this->userProducer);

		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'Subscription::renewal.email'], $this->executePage('amap/subscription:doReinviteRenewal', ['id' => $eSubscriptionAlice['id']]), 'une invitée sans adresse se réinvite');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus de la réinvitation sans adresse laisse une transaction ouverte');

		$this->assertEquals($invitedAt, $this->states($this->invited($eContractTo))[$eCustomerAlice['id']][2], 'une réinvitation écrit la date d\'une invitation qu\'aucun e-mail ne porte');

	}

	/**
	 * Une source dont les adhérents nommés sont engagés, et leur invitation déjà envoyée sur la
	 * cible, aujourd'hui. Chaque fiche porte une adresse, sans compte.
	 *
	 * @return array{0: \structure\Structure, 1: Contract, 2: \Collection, 3: array<string, \selling\Customer>}
	 */
	private function invitedScene(array $names, array $tuneTo = []): array {

		[$eStructureAmap, $eContractFrom, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContractTo = $this->target($eContractFrom, $eProduct, $cDistribution);

		if($tuneTo !== []) {
			$this->tune($eContractTo, $tuneTo);
		}

		$customers = [];
		$ids = [];

		foreach($names as $name) {
			$customers[$name] = $this->customer($eStructureAmap, $name, email: 'zzrenew.'.strtolower($name).'@example.org');
			$ids[] = $this->engage($eStructureAmap, $eContractFrom, $customers[$name], $eProduct, $ePoint, $cDistribution)['id'];
		}

		$cSubscriptionReport = SubscriptionLib::getRenewal($eContractFrom, SubscriptionLib::getNewForRenewal($eContractTo));

		if(SubscriptionLib::renew($cSubscriptionReport, $ids) !== count($names)) {
			throw new \Exception('invitations du décor refusées');
		}

		return [$eStructureAmap, $eContractTo, $this->invited($eContractTo), $customers];

	}

	/**
	 * Alice invitée à re-souscrire sur une cible de deux places, que Bruno et Carla prennent en signant
	 * les leurs. Bruno s'arrête après la deuxième distribution : la place ne se libère qu'à la
	 * troisième, et le brouillon d'Alice garde les distributions d'avant.
	 *
	 * @return array{0: \structure\Structure, 1: Subscription, 2: \Collection, 3: \Collection, 4: array}
	 */
	private function placeFreeLater(array $tuneTo = []): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContractTo, $cSubscriptionTo, $customers] = $this->invitedScene(['Alice', 'Bruno', 'Carla'], $tuneTo);

		$eSubscriptionAlice = $this->of($cSubscriptionTo, $this->account($customers['Alice']));

		$this->tune($eContractTo, ['places' => 2]);

		foreach(['Bruno', 'Carla'] as $name) {
			SubscriptionLib::sign(SubscriptionLib::getById($this->of($cSubscriptionTo, $customers[$name])['id'], Subscription::getSelection()), $this->consent());
		}

		$cDistributionTo = SubscriptionLib::getDistributionsOffered(ContractLib::getById($eContractTo['id']));

		SubscriptionLib::cancel(SubscriptionLib::getById($this->of($cSubscriptionTo, $customers['Bruno'])['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistributionTo, 1)),
			'canceledReason' => 'zzTest arrêt'
		]);

		return [$eStructureAmap, $eSubscriptionAlice, $cDistributionTo, $cSubscriptionTo, $customers];

	}

	/** Les dates de livraison des distributions de ces rangs. */
	private function dates(\Collection $cDistribution, array $positions): array {
		return array_map(fn(int $position) => $this->getDeliveryDate($this->nth($cDistribution, $position)), $positions);
	}

	/** Les dates de livraison que la souscription retient, dans l'ordre du calendrier. */
	private function kept(Subscription $eSubscription): array {

		$dates = [];

		foreach(SubscriptionDistributionLib::getBySubscription($eSubscription) as $eSubscriptionDistribution) {
			$dates[] = $eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'];
		}

		sort($dates);

		return $dates;

	}

	/** La cible, posée comme `ContractRenewTest` la pose : de la deuxième à la dernière date de la source. */
	private function target(Contract $eContractFrom, \product\Product $eProduct, \Collection $cDistribution): Contract {

		$eProducer = $this->producer($eContractFrom);

		$eContractTo = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 1)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->line($eContractTo, $eProduct, ContractProductLib::getByContract($eContractFrom)->first()['catalog']);
		$this->open($eContractTo);

		return ContractLib::getByProducerAndId($eProducer, $eContractTo['id']);

	}

	/** @return array<int, string> L'issue de chaque adhérent de la source, indexée par sa fiche. */
	private function report(Contract $eContractFrom, Contract $eContractTo): array {

		$report = [];

		foreach(SubscriptionLib::getRenewal($eContractFrom, SubscriptionLib::getNewForRenewal($eContractTo)) as $eSubscriptionFrom) {
			$report[$eSubscriptionFrom['customer']['id']] = $eSubscriptionFrom['renewal'];
		}

		return $report;

	}

	/**
	 * L'onglet Souscriptions de la cible, rendu par sa vue : côté producteur sous le compte qui tient la
	 * ferme, côté collectif sous l'administrateur de l'AMAP. La connexion revient ensuite au producteur,
	 * celle que la scène laisse.
	 */
	private function tab(Contract $eContract, string $side): string {

		if($side === Contract::PRODUCER) {

			$html = $this->renderView(
				'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'],
				'amap/contract',
				'/ferme/{id}/amap/{amap}/contrats/{contract@int}'
			);

		} else {

			$this->connect(self::USER);

			$html = $this->renderView(
				'ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'],
				'amap/contract',
				'/ferme/{id}/producteurs/{producer}/contrats/{contract@int}'
			);

			$this->connect($this->userProducer);

		}

		return $html;

	}

	/** Le contrat que la page de l'onglet Souscriptions prépare, côté producteur ou côté collectif, comme `tab()` le rend. */
	private function tabData(Contract $eContract, string $side): Contract {

		if($side === Contract::PRODUCER) {
			$path = 'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'];
		} else {
			$this->connect(self::USER);
			$path = 'ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'];
		}

		$eContractRead = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction($path, [], 'GET'))->eContract;

		if($side !== Contract::PRODUCER) {
			$this->connect($this->userProducer);
		}

		return $eContractRead;

	}

	/** Les brouillons nés d'une invitation sur la cible, indexés par leur identifiant. */
	private function invited(Contract $eContract): \Collection {

		return Subscription::model()
			->select(Subscription::getSelection())
			->whereContract($eContract)
			->whereRenewedFrom('!=', NULL)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	private function of(\Collection $cSubscription, \selling\Customer $eCustomer): Subscription {
		return $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['customer']->is($eCustomer))->first();
	}

	/** @return array<int, array{0: string, 1: int, 2: ?string, 3: ?string}> */
	private function states(\Collection $cSubscription): array {

		$states = [];

		foreach($cSubscription as $eSubscription) {
			$states[$eSubscription['customer']['id']] = [$eSubscription['status'], $eSubscription['renewedFrom']['id'], $eSubscription['invitedAt'], $eSubscription['declinedAt']];
		}

		return $states;

	}

	private function invite(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): \structure\Invite {

		return \structure\Invite::model()
			->select(['id', 'key', 'expiresAt'])
			->whereStructure($eStructureAmap)
			->whereId('IN', \selling\CustomerInvite::model()->select('invite')->whereCustomer($eCustomer)->getSql())
			->whereStatus(\structure\Invite::PENDING)
			->get();

	}

	/**
	 * L'invitation repart de la veille. Écrite sans `build()` ni Lib : `invitedAt` ne se poste pas, le
	 * produit ne l'écrit qu'à l'envoi, et c'est un envoi d'hier que le test veut.
	 */
	private function remindedYesterday(Subscription $eSubscription): void {

		$eSubscription['invitedAt'] = date('Y-m-d H:i:s', \Clock::shift('-1 day'));

		Subscription::model()
			->select(['invitedAt'])
			->update($eSubscription);

	}

	/**
	 * La réponse « Je ne reprends pas », ou son retrait, posée sans `build()` ni Lib : le geste
	 * (`doDeclineRenewal`) a son propre test, et le suivi se lit ici sur l'état qu'il écrit, retrait
	 * compris, qu'aucun geste ne fait.
	 */
	private function decline(Subscription $eSubscription, ?string $declinedAt = 'now'): void {

		$eSubscription['declinedAt'] = ($declinedAt === NULL) ? NULL : \Clock::datetime();

		Subscription::model()
			->select(['declinedAt'])
			->update($eSubscription);

	}

	/** La fiche reliée au compte du décor que les pages de l'adhérent connectent. */
	private function account(\selling\Customer $eCustomer): \selling\Customer {

		$eCustomer['user'] = $this->getUser($this->userEmployee);
		// Sans `build()` : le compte d'une fiche ne se poste pas, il se rattache par l'invitation au
		// collectif, que le décor n'a pas à rejouer pour donner un compte à l'adhérent.
		\selling\CustomerLib::update($eCustomer, ['user']);

		return $eCustomer;

	}

	/**
	 * Le collectif exige l'adhésion, à un tarif de 25 €, une fois les invitations parties : le décor
	 * n'a pas à régler d'adhésion pour engager la saison précédente.
	 */
	private function membershipRequired(\structure\Structure $eStructureAmap): \Collection {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['membership'];
		// Sans `build()` : il ne vérifierait que la bascule d'une fonctionnalité à la fois, et le décor
		// veut exactement cette liste, sans le formulaire public qu'une autre bascule laisserait.
		ConfigurationLib::update($eConfiguration, ['features']);

		return $this->setMembershipPrice($eStructureAmap, 25.0);

	}

	/**
	 * Une adhésion valide jusqu'à cette date, sans cotisation. Écrite par le Lib sans `build()` : la
	 * période et la source ne se postent pas ensemble, et le décor veut exactement cette fin.
	 */
	private function covering(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer, string $endAt): void {

		MembershipLib::create(new Membership([
			'amap' => $eStructureAmap,
			'customer' => $eCustomer,
			'eConfiguration' => ConfigurationLib::readByStructure($eStructureAmap),
			'amount' => NULL,
			'startAt' => \Clock::date(),
			'endAt' => $endAt,
			'status' => Membership::VALID,
			'source' => Membership::OFFICE
		]));

	}

	private function renewalData(\structure\Structure $eStructureAmap, Subscription $eSubscription): \stdClass {
		return $this->viewData('amap/'.$eStructureAmap['id'].'/souscriptions/'.$eSubscription['id'], ['id' => $eStructureAmap['id'], 'subscription' => $eSubscription['id']]);
	}

	private function renewalPage(\stdClass $data): string {
		return new SubscriptionUi()->getRenewal($data->eSubscription, $data->counts, $data->placeFreeFrom);
	}

	private function success(\ReloadAction $action): string {

		$fqn = new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action);
		$options = new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action);

		return new AlertUi()->getSuccess($fqn, $options);

	}

	private function holdContract(int $contract): string {

		return '\\amap\\Contract::model()->beginTransaction();'
			.'\\amap\\Contract::model()->whereId('.$contract.')->getForUpdate();'
			.'echo "LOCKED";'
			.'sleep(5);'
			.'\\amap\\Contract::model()->rollBack();';

	}

	/**
	 * Un processus PHP lancé à part, sur le modèle de `RemindPaymentTest::spawn()` : le code passe par
	 * l'environnement, la commande n'est faite que de littéraux, ce que `ShellCommandSentinel` exige
	 * de tout `proc_open()`.
	 */
	private function spawn(string $code): array {

		$process = proc_open(
			['php', 'framework/lime.php', '-e', 'dev', '-r', 'eval(getenv(\'RENEWAL_RACE\'));'],
			[1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
			$pipes,
			LIME_DIRECTORY,
			['RENEWAL_RACE' => $code] + getenv()
		);

		return [$process, $pipes];

	}

	private function finish(array $spawned): string {

		[$process, $pipes] = $spawned;

		$output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);

		return $output;

	}

}
?>
