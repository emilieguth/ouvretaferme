<?php
namespace quotation;

/**
 * L'invitation de fermes par leur réseau, depuis la page d'une collecte ouverte (lot inviter, B9,
 * puis lot saisie-collecte du 13/10/2026 : plusieurs adresses, et plus rien hors d'une collecte).
 *
 * Ce qui s'y prouve :
 * 1. une adresse valide crée l'invitation, en minuscules et avec son lien personnel ;
 * 2. une adresse déjà invitée par ce réseau est refusée, avec l'adresse et la date de la
 *    dernière invitation, quelle que soit sa casse ;
 * 3. une adresse invalide est refusée par le schéma, et une saisie vide par le Lib ;
 * 4. l'adresse d'une ferme déjà rattachée est refusée, en la nommant, et le message nomme le réseau
 *    (décision du 16/09) ;
 * 5. l'action n'est ouverte qu'à l'administrateur du réseau, exige une collecte et recharge l'onglet ;
 * 6. le panneau porte une zone de texte, une adresse par ligne ;
 * 7. l'invitation porte le hash de la collecte dans son lien, et une collecte close ou étrangère
 *    au réseau n'invite personne (retour du 03/10) ;
 * 8. plusieurs adresses partent ensemble ou pas du tout, chaque refus nomme la sienne, et un envoi
 *    est plafonné.
 *
 * Décor : `CommunityDecorTest`. Les invitations s'écrivent dans la transaction de chaque méthode.
 * Aucun message ne part : les adresses sont en example.org, que `MailSetting::$devSendOnly` ne
 * laisse pas sortir en dev.
 *
 * Lancement : dev/test package=quotation file=CommunityInvite
 */
class CommunityInviteTest extends CommunityDecorTest {

	const EMAIL_INVITED = 'zztest.invitee@example.org';

	/** L'adresse légale que le décor pose sur ses structures, fermes rattachées comprises. */
	const EMAIL_ATTACHED = 'zztest.entree@example.org';

	/**
	 * 1. Une adresse valide crée l'invitation.
	 */
	public function testInviteCreates(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->assertEquals([NULL, NULL], $this->invite('ZZTest.Invitee@Example.org'), 'une adresse valide passe');

		$cInvitation = InvitationLib::getByCommunity($this->eStructureNetwork);

		$this->assertEquals([self::EMAIL_INVITED], $cInvitation->getColumn('email'), 'une seule invitation, écrite en minuscules');
		$this->assertTrue(strlen((string)$cInvitation->first()['token']) > 0, 'avec son lien personnel');
		$this->assertTrue(InvitationLib::getSent($this->eStructureNetwork, self::EMAIL_INVITED)->notEmpty(), 'et retrouvée comme envoyée par le réseau');

	}

	/**
	 * 2. Une adresse déjà invitée est refusée, avec la date de la dernière invitation.
	 */
	public function testDuplicateRefused(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->invite(self::EMAIL_INVITED);

		$eInvitation = InvitationLib::getSent($this->eStructureNetwork, self::EMAIL_INVITED);

		$message = s("Vous avez déjà invité {email} le {date}.", ['email' => self::EMAIL_INVITED, 'date' => \util\DateUi::numeric($eInvitation['createdAt'], \util\DateUi::DATE)]);

		$this->assertEquals(['Invitation::email.duplicate', $message], $this->invite(self::EMAIL_INVITED), 'la même adresse est refusée, date comprise');
		$this->assertEquals(['Invitation::email.duplicate', $message], $this->invite(' ZZTEST.Invitee@example.ORG '), 'sous une autre casse aussi');
		$this->assertEquals(1, InvitationLib::getByCommunity($this->eStructureNetwork)->count(), 'et rien ne s\'écrit');

	}

	/**
	 * 3. Une adresse invalide est refusée par le schéma.
	 */
	public function testInvalidRefused(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		foreach(['pas-une-adresse', 'zztest@'] as $email) {
			$this->assertEquals(['Invitation::email.check', s("L'adresse {value} n'est pas valide.", $email)], $this->invite($email), '« '.$email.' » est refusée par le schéma, et le message la nomme');
		}

		foreach(['', "  \n\r\n  "] as $lines) {
			$this->assertEquals('Invitation::emails.empty', $this->invite($lines)[0], 'une saisie sans aucune adresse est refusée avant tout build()');
		}

		$this->assertEquals(0, InvitationLib::getByCommunity($this->eStructureNetwork)->count(), 'rien ne s\'écrit');

	}

	/**
	 * 4. L'adresse d'une ferme rattachée est refusée : la demande et les relances lui parviennent déjà.
	 */
	public function testAttachedRefused(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->assertEquals(
			['Invitation::email.attached', self::NAME_PRODUCER_SECOND.' est déjà rattachée à votre réseau avec l\'adresse '.self::EMAIL_ATTACHED.'.'],
			$this->invite(strtoupper(self::EMAIL_ATTACHED)),
			'refusée en nommant la première des fermes rattachées qui portent l\'adresse'
		);

		$this->assertEquals(0, InvitationLib::getByCommunity($this->eStructureNetwork)->count(), 'rien ne s\'écrit');

	}

	/**
	 * 5. L'action, par la page : administrateur seulement.
	 */
	public function testPageAction(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+3 days')), FALSE, 'zzTest collecte action');

		$input = ['id' => $this->eStructureNetwork['id'], 'emails' => self::EMAIL_INVITED, 'collect' => $eCollect['id']];

		$this->assertEquals(\NotAllowedAction::class, $this->callPage($this->eUserMember, $input), 'un membre du réseau n\'invite pas');
		$this->assertEquals(\NotExpectedAction::class, $this->callPage($this->eUserAdmin, ['id' => $this->eStructureNetwork['id'], 'emails' => self::EMAIL_INVITED]), 'et l\'administrateur n\'invite pas hors d\'une collecte');
		$this->assertEquals(0, InvitationLib::getByCommunity($this->eStructureNetwork)->count(), 'rien ne s\'écrit');

		$this->assertEquals(\ReloadAction::class, $this->callPage($this->eUserAdmin, $input), 'l\'administrateur invite, et l\'onglet se recharge');
		$this->assertEquals(1, InvitationLib::getByCommunity($this->eStructureNetwork)->count(), 'l\'invitation est écrite');

		$this->assertEquals(\FailAction::class, $this->callPage($this->eUserAdmin, $input), 'une seconde fois, l\'action échoue sur le champ');

	}

	/**
	 * 6. Le panneau d'invitation d'une collecte poste les adresses et la collecte à l'action
	 * d'invitation.
	 */
	public function testInvitePanel(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+3 days')), FALSE, 'zzTest collecte panneau');

		// Le panneau montre l'e-mail envoyé : la page lui pose le réseau et la communauté, comme ici.
		$eCollect = CommunityMailLib::getCustomizeExample($this->eStructureNetwork, \structure\CommunityLib::getByStructure($this->eStructureNetwork), $eCollect);

		$panel = new CollectUi()->inviteCollect($this->eStructureNetwork, $eCollect, new \mail\Customize());

		$this->assertTrue(str_contains($panel->body, 'data-ajax-form="/quotation/community:doInvite"'), 'il poste à l\'action d\'invitation');
		$this->assertTrue(str_contains($panel->body, 'name="emails"'), 'un champ nommé emails');
		$this->assertTrue(str_contains($panel->body, 'data-wrapper="emails"'), 'où les refus se rattachent');
		$this->assertTrue(str_contains($panel->body, 'name="collect"') and str_contains($panel->body, 'value="'.$eCollect['id'].'"'), 'la collecte voyage avec lui');

	}

	/**
	 * 7. L'invitation depuis une collecte. Le message ne s'observe pas sur `mailEmail` : en dev,
	 * `SendLib::send()` n'écrit rien pour une adresse hors de `MailSetting::$devSendOnly`. Le test
	 * lit donc le lien que `send()` met dans le message, par la méthode qu'il appelle.
	 */
	public function testCollectInvite(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollectOpen = $this->seedCollect(date('Y-m-d', \Clock::shift('+3 days')), FALSE, 'zzTest collecte invitation');
		$eCollectClosed = $this->seedCollect(date('Y-m-d', \Clock::shift('-3 days')), FALSE, 'zzTest collecte close');

		$input = ['id' => $this->eStructureNetwork['id'], 'emails' => self::EMAIL_INVITED];

		$this->assertTrue(\ReloadAction::class !== $this->callPage($this->eUserAdmin, $input + ['collect' => $eCollectClosed['id']]), 'une collecte terminée n\'invite personne');
		$this->assertTrue(\ReloadAction::class !== $this->callPage($this->eUserAdmin, $input + ['collect' => $eCollectOpen['id'] + 1000000]), 'ni une collecte que le réseau ne porte pas');
		$this->assertEquals(0, InvitationLib::getByCommunity($this->eStructureNetwork)->count(), 'et rien ne s\'écrit');

		$this->assertEquals(\ReloadAction::class, $this->callPage($this->eUserAdmin, $input + ['collect' => $eCollectOpen['id']]), 'une collecte ouverte invite');

		$eInvitation = InvitationLib::getByCommunity($this->eStructureNetwork)->first();

		$url = InvitationLib::getUrl($this->eStructureNetwork, $eInvitation, $eCollectOpen);

		$this->assertTrue(str_ends_with($url, '/invitation/'.$eInvitation['token'].'?collect='.$eCollectOpen['hash']), 'le lien du message mène à la collecte, par son hash');

	}

	/**
	 * 8. Plusieurs adresses : toutes ou aucune.
	 *
	 * Une seule adresse refusée et rien ne part, pour que la saisie gardée par le champ soit
	 * encore celle qu'il reste à envoyer : un envoi partiel obligerait à trier à la main ce qui
	 * est parti de ce qui ne l'est pas.
	 */
	public function testInviteMany(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$lines = "zztest.lot1@example.org\r\n\r\n  zztest.lot2@example.org  \nZZTest.Lot1@Example.org\nzztest.lot3@example.org\n";

		$this->assertEquals([], $this->inviteMany($lines), 'trois adresses passent, lignes vides, espaces et doublon de casse écartés');
		$this->assertEquals(
			['zztest.lot1@example.org', 'zztest.lot2@example.org', 'zztest.lot3@example.org'],
			$this->getInvited(),
			'trois invitations, une par adresse'
		);

		$fails = $this->inviteMany("zztest.lot4@example.org\npas-une-adresse\nzztest.lot2@example.org\nzztest.lot5@example.org");

		$this->assertEquals(['Invitation::email.check', 'Invitation::email.duplicate'], array_column($fails, 0), 'une adresse invalide et une déjà invitée : deux refus, dans l\'ordre des lignes');
		$this->assertTrue(str_contains($fails[0][1], 'pas-une-adresse'), 'le premier nomme son adresse');
		$this->assertTrue(str_contains($fails[1][1], 'zztest.lot2@example.org'), 'le second la sienne');
		$this->assertEquals(3, count($this->getInvited()), 'et rien ne part, pas même les deux adresses valides du lot');

		$limit = QuotationSetting::INVITATION_COMMUNITY;

		$many = fn(int $count) => implode("\n", array_map(fn(int $position) => 'zztest.plafond'.$position.'@example.org', range(1, $count)));

		$this->assertEquals(['Invitation::emails.limit'], array_column($this->inviteMany($many($limit + 1)), 0), 'une adresse au-dessus du plafond est refusée');
		$this->assertEquals(3, count($this->getInvited()), 'sans rien écrire');

		$this->assertEquals([], $this->inviteMany($many($limit)), 'le plafond lui-même passe');
		$this->assertEquals(3 + $limit, count($this->getInvited()), 'et écrit toutes ses invitations');

	}

	/**
	 * Les adresses invitées par le réseau du décor, triées.
	 */
	private function getInvited(): array {

		$emails = InvitationLib::getByCommunity($this->eStructureNetwork)->getColumn('email');
		sort($emails);

		return $emails;

	}

	/**
	 * L'invitation du réseau par le Lib que la page appelle. Rend le nom et le message du premier
	 * refus, ou `[NULL, NULL]`.
	 *
	 * @return array{0: ?string, 1: ?string}
	 */
	private function invite(string $lines): array {
		return $this->inviteMany($lines)[0] ?? [NULL, NULL];
	}

	/**
	 * La même, avec tous ses refus : le nom et le message de chacun, dans l'ordre où ils sont levés.
	 * La collecte est celle d'une page ouverte, que l'invitation exige désormais.
	 */
	private function inviteMany(string $lines): array {

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+3 days')), FALSE, 'zzTest collecte invitation');

		try {
			InvitationLib::inviteCommunity($this->eStructureNetwork, $lines, $eCollect);
			return [];
		} catch(\FailAction $action) {
			return array_map(fn(array $fail) => [$fail[0], $fail[1]], new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->format());
		}

	}

	/**
	 * `doInvite` joué comme une requête ajax par le lecteur donné, forme de `callPage()` dans
	 * `amap/test/Settings.t.php`. Rend la classe de l'action levée.
	 */
	private function callPage(\user\User $eUser, array $input): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		$this->forgetMemoization();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'quotation/community:doInvite'), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($this->eUserInitial);
			$this->forgetMemoization();
		}

	}

}
?>
