<?php
namespace amap;

/**
 * L'invitation au partage hors de l'e-mail, et le partage lu sur la souscription (G10-13).
 *
 * Ce qui s'y prouve :
 * 1. l'invitation envoyée paraît sur l'accueil du compte vérifié qui porte l'adresse invitée, avec le lien
 *    qui y répond et le refus ;
 *    le titulaire ne la lit pas sur le sien ; refusée depuis la carte, elle quitte l'accueil ;
 * 2. une invitation échue, acceptée ou d'un collectif fermé ne paraît pas, et l'adresse se compare
 *    sans la casse, comme à la réponse (`SubscriptionInvitation::canAnswer()`) ;
 * 3. sur la souscription partagée, chacun des deux adhérents lit le nom de l'autre et la règle du
 *    retrait ; le second lit que le titulaire règle, selon le mode et le rythme du contrat, en vente
 *    à la distribution, en cagnotte, sur facture et sous l'échéancier ;
 * 4. un membre du bureau qui est aussi adhérent ne lit pas le partage d'une souscription qui n'est
 *    pas la sienne ;
 * 5. un compte dont l'adresse n'est pas vérifiée ne lit aucune invitation sur son accueil, ni celui
 *    qui vient de prendre l'adresse invitée, vérifié sur la précédente : la carte porte le jeton.
 *
 * Décor : `SubscriptionFixtureTest`, la souscription d'Agathe reliée au compte salarié du décor ;
 * l'invité est le compte producteur, qui n'a aucun droit sur l'AMAP.
 *
 * Lancement : dev/test package=amap file=SubscriptionInvitationHome
 */
class SubscriptionInvitationHomeTest extends SubscriptionFixtureTest {

	const EMAIL_MOVED = 'zztest.b2c.adresse-reprise@example.org';

	public function testTheInvitationReachesTheInviteeHome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$eSubscriptionInvitation = $this->sent($eSubscription, self::EMAIL_PRODUCER);

		$this->setVerified(TRUE);

		$home = $this->home($this->userProducer);

		foreach([
			SubscriptionInvitationUi::urlInvitation($eSubscriptionInvitation) => 'le lien qui répond',
			SubscriptionInvitationUi::urlAnswer($eStructureAmap).'/:doDecline" post-token="'.$eSubscriptionInvitation['token'].'"' => 'le refus'
		] as $expected => $what) {
			$this->assertTrue(str_contains($home, $expected), 'l\'accueil de l\'invité ne porte pas '.$what);
		}

		$this->assertFalse(str_contains($this->home($this->userEmployee), $eSubscriptionInvitation['token']), 'le titulaire lit son invitation sur son propre accueil');

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/'.$eStructureAmap['id'].'/partager/:doDecline', ['token' => $eSubscriptionInvitation['token']]), 'le refus depuis la carte est refusé');

		$this->assertEquals('', $this->home($this->userProducer), 'l\'invitation refusée reste sur l\'accueil');

	}

	public function testOnlyAnAnswerableInvitationReachesTheHome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		// L'adresse saisie par le titulaire garde sa casse, que la réponse ne regarde pas : la lecture de
		// l'accueil non plus, tant que la colonne garde sa collation insensible à la casse.
		$eSubscriptionInvitation = $this->sent($eSubscription, mb_strtoupper(self::EMAIL_PRODUCER));

		$this->setVerified(TRUE);

		$this->assertTrue(str_contains($this->home($this->userProducer), $eSubscriptionInvitation['token']), 'une adresse saisie en capitales n\'atteint pas l\'accueil du compte');

		// Le collectif fermé, posé en direct parce qu'aucun écran ne ferme une AMAP dans la transaction
		// d'un test : `build()` n'a rien à vérifier sur un statut que le test veut exactement.
		\structure\Structure::model()->update($eStructureAmap, ['status' => \structure\Structure::CLOSED]);
		$this->assertFalse(str_contains($this->home($this->userProducer), $eSubscriptionInvitation['token']), 'l\'invitation d\'un collectif fermé atteint l\'accueil');
		\structure\Structure::model()->update($eStructureAmap, ['status' => \structure\Structure::ACTIVE]);

		// Une invitation échue garde `SENT` : le test recule l'échéance, ce qu'aucun formulaire ne pose,
		// puisque c'est le temps qui la produit.
		SubscriptionInvitation::model()->update($eSubscriptionInvitation, ['expiresAt' => $this->day(-1)]);
		$this->assertEquals('', $this->home($this->userProducer), 'l\'invitation échue atteint l\'accueil');

		SubscriptionInvitation::model()->update($eSubscriptionInvitation, ['expiresAt' => $this->day(7)]);
		$this->assertTrue(str_contains($this->home($this->userProducer), $eSubscriptionInvitation['token']), 'témoin : l\'invitation rouverte n\'atteint pas l\'accueil');

		$this->customer($eStructureAmap, 'Basile', $this->getUser($this->userProducer));

		$this->connect($this->userProducer);
		$this->assertEquals(\RedirectAction::class, get_class($this->executePageAction('amap/'.$eStructureAmap['id'].'/partager/:doAccept', ['token' => $eSubscriptionInvitation['token']])), 'témoin : l\'acceptation est refusée');

		$this->assertEquals('', $this->home($this->userProducer), 'l\'invitation acceptée reste sur l\'accueil');

	}

	public function testAnUnverifiedAddressReadsNoInvitation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$eSubscriptionInvitation = $this->sent($eSubscription, self::EMAIL_PRODUCER);

		$this->setVerified(FALSE);

		$this->assertEquals(0, $this->invitations($this->userProducer)->count(), 'l\'accueil d\'un compte non vérifié montre l\'invitation');
		$this->assertFalse(str_contains($this->home($this->userProducer), $eSubscriptionInvitation['token']), 'l\'accueil d\'un compte non vérifié porte le jeton');

		$this->setVerified(TRUE);

		$this->assertEquals([$eSubscriptionInvitation['token']], $this->invitations($this->userProducer)->getColumn('token'), 'l\'adresse vérifiée ne retrouve pas l\'invitation sur l\'accueil');

	}

	public function testAnAddressTakenByAVerifiedAccountReadsNoInvitation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$eSubscriptionInvitation = $this->sent($eSubscription, self::EMAIL_MOVED);

		$this->setVerified(TRUE);

		// L'adresse invitée prise par un compte vérifié ailleurs, par le chemin du produit, qui la rend non vérifiée.
		$eUser = $this->getUser($this->userProducer);
		$eUser['email'] = self::EMAIL_MOVED;

		$this->assertTrue(\user\SignUpLib::updateEmail($eUser), 'témoin : le changement d\'adresse est refusé');
		$this->assertFalse($this->getUser($this->userProducer)['verified'], 'témoin : la nouvelle adresse est vérifiée sans lien');

		$this->assertEquals(0, $this->invitations($this->userProducer)->count(), 'l\'accueil montre l\'invitation à une adresse que le compte vient de prendre');
		$this->assertFalse(str_contains($this->home($this->userProducer), $eSubscriptionInvitation['token']), 'l\'accueil porte le jeton d\'une adresse que le compte vient de prendre');

	}

	public function testBothMembersReadTheShare(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$eCustomerInvited = $this->customer($eStructureAmap, 'Basile', $this->getUser($this->userProducer));

		$eSubscriptionInvitation = $this->sent($eSubscription, self::EMAIL_PRODUCER);

		$this->connect($this->userProducer);
		$this->executePageAction('amap/'.$eStructureAmap['id'].'/partager/:doAccept', ['token' => $eSubscriptionInvitation['token']]);

		$eSubscriptionSecond = $this->read($eSubscription, $this->userProducer);

		$this->assertTrue($eSubscriptionSecond['eCustomerPartner']->is($eSubscription['customer']), 'le second ne lit pas qu\'il partage avec le titulaire, qui règle');
		$this->assertEquals(Subscription::ALTERNATE, $eSubscriptionSecond['secondPickup'], 'le second ne lit pas la règle du retrait');

		$eSubscriptionHolder = $this->read($eSubscription, $this->userEmployee);

		$this->assertTrue($eSubscriptionHolder['eCustomerPartner']->is($eCustomerInvited), 'le titulaire ne lit pas avec qui il partage, ou se lit comme le second');
		$this->assertEquals(Subscription::ALTERNATE, $eSubscriptionHolder['secondPickup'], 'le titulaire ne lit pas la règle du retrait');

	}

	/**
	 * Le contrat passé en cagnotte, en facture à chacun de ses deux rythmes, puis à l'échéancier après
	 * le partage : la souscription ne déroge pas, elle suit le mode du contrat
	 * (`SubscriptionLib::getPaymentMode()`), et le second lit à chaque fois ce mode et ce rythme, au
	 * nom du titulaire.
	 */
	public function testTheSecondReadsTheHolderPaymentInEachMode(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->customer($eStructureAmap, 'Basile', $this->getUser($this->userProducer));

		$eSubscriptionInvitation = $this->sent($eSubscription, self::EMAIL_PRODUCER);

		$this->connect($this->userProducer);
		$this->executePageAction('amap/'.$eStructureAmap['id'].'/partager/:doAccept', ['token' => $eSubscriptionInvitation['token']]);

		$settings = [
			'wallet' => ['paymentMode' => Contract::WALLET],
			'invoice-monthly' => ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY],
			'invoice-by-delivery' => ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::BY_DELIVERY],
			'schedule' => ['paymentMode' => Contract::SCHEDULE]
		];

		foreach($settings as $name => $values) {

			$this->connect(self::USER);
			$this->tune($eSubscription['contract'], $values);

			$eSubscriptionSecond = $this->read($eSubscription, $this->userProducer);

			$this->assertTrue($eSubscriptionSecond['eCustomerPartner']->is($eSubscription['customer']), 'le second ne lit pas le règlement du titulaire en '.$name);
			$this->assertEquals(
				$values,
				array_intersect_key(['paymentMode' => $eSubscriptionSecond['paymentModeEffective'], 'invoicing' => $eSubscriptionSecond['invoicingEffective']], $values),
				'le second ne lit pas le règlement '.$name
			);

		}

	}

	/**
	 * Un membre du bureau qui a sa propre fiche d'adhérent ouvre, par l'écran de l'adhérent, la
	 * souscription partagée d'une autre adhérente : son droit vient du bureau
	 * (`Subscription::canRead()`), et il n'est ni le titulaire ni le second.
	 */
	public function testABureauMemberWhoSubscribesDoesNotReadTheShareOfAnother(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eSubscription] = $this->invitationScene();

		$this->customer($eStructureAmap, 'Basile', $this->getUser($this->userProducer));

		$eSubscriptionInvitation = $this->sent($eSubscription, self::EMAIL_PRODUCER);

		$this->connect($this->userProducer);
		$this->executePageAction('amap/'.$eStructureAmap['id'].'/partager/:doAccept', ['token' => $eSubscriptionInvitation['token']]);

		$this->connect(self::USER);
		$this->customer($eStructureAmap, 'Bruno', $this->getUser(self::USER));

		$this->assertTrue($this->read($eSubscription, self::USER)['eCustomerPartner']->empty(), 'le membre du bureau adhérent lit la souscription d\'une autre comme s\'il la partageait');

	}

	private function invitationScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['paymentMode' => Contract::SALE]);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		return [
			$eStructureAmap,
			SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection())
		];

	}

	/** L'invitation envoyée par le titulaire, telle qu'elle attend. */
	private function sent(Subscription $eSubscription, string $email): SubscriptionInvitation {

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionInvitation:doCreate', [
			'subscription' => $eSubscription['id'],
			'email' => $email,
			'pickup' => SubscriptionInvitation::ALTERNATE
		]), 'témoin : l\'invitation du titulaire est refusée');

		return SubscriptionInvitationLib::getRunningBySubscription($eSubscription);

	}

	/** Les invitations que l'accueil prépare pour ce compte. */
	private function invitations(int $user): \Collection {

		$data = new \stdClass();
		$data->eUserOnline = $this->getUser($user);

		\main\CustomerSpaceLib::load($data);

		return $data->customerSpace['cSubscriptionInvitation'];

	}

	/**
	 * Sans `UserLib`, dont seul le lien signé de l'e-mail vérifie l'adresse (`EmailLib`) : le cas veut
	 * l'un ou l'autre état du compte producteur du décor, que d'autres tests basculent, le temps de la
	 * transaction.
	 */
	private function setVerified(bool $verified): void {

		\user\User::model()->update(new \user\User(['id' => $this->userProducer]), ['verified' => $verified]);

	}

	/** Les cartes que l'accueil ajoute à la grille des invitations, préparées comme la page les prépare. */
	private function home(int $user): string {

		$data = new \stdClass();
		$data->eUserOnline = $this->getUser($user);

		\main\CustomerSpaceLib::load($data);

		return new \main\HomeUi()->getInvites(new \Collection(), $data->customerSpace);

	}

	/**
	 * La souscription telle que la route de la fiche de l'adhérent la prépare pour ce compte : l'autre
	 * adhérent du partage (`eCustomerPartner`), vide pour qui n'est ni l'un ni l'autre, et le règlement
	 * qui s'y applique.
	 */
	private function read(Subscription $eSubscription, int $user): Subscription {

		$this->connect($user);

		return $this->viewData('amap/'.$eSubscription['contract']['producer']['amap']['id'].'/souscriptions/'.$eSubscription['id'])->eSubscription;

	}

}
?>
