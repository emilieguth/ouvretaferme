<?php
namespace quotation;

/**
 * L'e-mail qu'un réseau écrit aux fermes cochées dans la section Fermes d'une collecte.
 *
 * Ce qui s'y prouve :
 * 1. chaque ferme et chaque réponse qui a une adresse porte sa case, une invitation en attente
 *    n'en a pas, et les raccourcis rangent les rangées comme la colonne Réponse : une réponse sans
 *    compte sans réponse, une ferme qui a envoyé ayant répondu, une ferme à la même adresse et une
 *    ferme qui ne contribue pas ni l'un ni l'autre ;
 * 2. les destinataires sont les rangées cochées, dans l'ordre de l'écran, une fois par adresse, et
 *    une case qui ne nomme aucune rangée ne compte pas ;
 * 3. une ferme sortie du groupe depuis la fin d'une collecte n'a pas de case ;
 * 4. l'envoi écrit une ligne `message` par adresse, qui n'entre pas dans le délai des relances, et
 *    un titre ou un contenu vide le refuse sans rien écrire ;
 * 5. l'aperçu du panneau est l'e-mail que l'envoi rend ;
 * 6. une case d'invitation forgée dans le POST n'écrit à personne ;
 * 7. les routes selon le droit, la collecte et les cases.
 *
 * Décor : `CommunityDecorTest`. Ses trois fermes partagent une adresse, et la troisième ne contribue
 * pas. Les adresses sont en example.org, et `SendLib` n'écrit en dev qu'à `MailSetting::$devSendOnly`.
 *
 * Planche « mercuriale-L10f-maquette »
 *
 * Lancement : dev/test package=quotation file=CommunityMessage
 */
class CommunityMessageTest extends CommunityDecorTest {

	const EMAIL_INVITED = 'zztest.message.invitee@example.org';
	const EMAIL_RESPONSE = 'zztest.message.sanscompte@example.org';
	const NAME_RESPONSE = 'zzTest message sans compte';

	/** L'adresse que les fermes du décor partagent. */
	const EMAIL_PRODUCER = 'zztest.entree@example.org';

	/**
	 * Une collecte en cours, une ferme qui a envoyé, une invitation en attente et une réponse sans
	 * compte.
	 */
	private function seedRespondents(): Collect {

		$eCollect = $this->seedCollect(new \DateTime(\Clock::date())->modify('+10 day')->format('Y-m-d'), TRUE, 'zzTest collecte message');

		SubmissionLib::confirm($this->producers[self::NAME_PRODUCER_FIRST], new \Collection());

		InvitationLib::create(new Invitation(['community' => $this->eStructureNetwork, 'email' => self::EMAIL_INVITED]));

		ResponseLib::create(new Response([
			'community' => $this->eStructureNetwork,
			'name' => self::NAME_RESPONSE,
			'email' => self::EMAIL_RESPONSE,
			'legalPostcode' => '69003',
			'organic' => Response::YES,
		]));

		return $eCollect;

	}

	/** La section Fermes telle que la page d'une collecte la prépare. */
	private function getSection(Collect $eCollect): \stdClass {
		return $this->callRoute($this->eUserAdmin, $this->getPath().'/collecte/'.$eCollect['id']);
	}

	/** Les cases de la section, par nom de rangée, une invitation par son adresse. */
	private function getRows(\stdClass $data): array {

		$rows = [];

		foreach($data->cInvitationPending as $eInvitation) {
			$rows[$eInvitation['email']] = $eInvitation;
		}

		foreach($data->cMember as $eStructureProducer) {
			$rows[$eStructureProducer['name']] = $eStructureProducer;
		}

		foreach($data->cResponse as $eResponse) {
			$rows[$eResponse['name']] = $eResponse;
		}

		return $rows;

	}

	/**
	 * Une action de la page, jouée comme `HttpRoute` la résout, forme de
	 * `CommunityReportTest::callCollectRead()` pour une lecture et de `CommunityInviteTest::callPage()`
	 * pour une écriture. Rend la donnée préparée avec la classe de l'action levée.
	 */
	private function callPage(\user\User $eUser, string $page, string $method, array $input): \stdClass {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		$this->forgetMemoization();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = ($method === 'GET') ? [$input, [], $input] : [[], $input, $input];

		$data = new \stdClass();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'quotation/community:'.$page), $data);
			$data->action = 'aucune action';
		} catch(\Action $action) {
			$data->action = get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($this->eUserInitial);
			$this->forgetMemoization();
		}

		return $data;

	}

	private function countMessages(Collect $eCollect): int {

		return CommunityMail::model()
			->whereCommunity($this->eStructureNetwork)
			->whereCollect($eCollect)
			->whereType(CommunityMail::MESSAGE)
			->count();

	}

	/**
	 * 1. Les cases et les raccourcis.
	 */
	public function testTargets(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$data = $this->getSection($this->seedRespondents());
		$rows = $this->getRows($data);

		if($this->assertDecorPresent(count($rows) === 5, 'les trois fermes, l\'invitation et la réponse sans compte ont chacune leur rangée ('.implode(', ', array_keys($rows)).')') === FALSE) {
			return;
		}

		$this->assertEquals(
			[
				self::EMAIL_INVITED => NULL,
				self::NAME_PRODUCER_FIRST => 'structure-'.$this->producers[self::NAME_PRODUCER_FIRST]['id'],
				self::NAME_PRODUCER_SECOND => 'structure-'.$this->producers[self::NAME_PRODUCER_SECOND]['id'],
				self::NAME_PRODUCER_SILENT => 'structure-'.$this->producers[self::NAME_PRODUCER_SILENT]['id'],
				self::NAME_RESPONSE => 'response-'.$rows[self::NAME_RESPONSE]['id'],
			],
			array_map(fn(\Element $e) => $e['messageKey'], $rows),
			'chaque ferme et chaque réponse porte la case de sa population, une invitation en attente aucune'
		);

		$this->assertEquals(
			[
				self::EMAIL_INVITED => NULL,
				self::NAME_PRODUCER_FIRST => CommunityMail::MESSAGE_ANSWERED,
				self::NAME_PRODUCER_SECOND => NULL,
				self::NAME_PRODUCER_SILENT => NULL,
				self::NAME_RESPONSE => CommunityMail::MESSAGE_UNANSWERED,
			],
			array_map(fn(\Element $e) => $e['selectAnswer'], $rows),
			'les raccourcis suivent la colonne Réponse, hors même adresse, ferme qui ne contribue pas et invitation sans case'
		);

		$this->assertEquals(
			[['total' => 4], [CommunityMail::MESSAGE_UNANSWERED => 1, CommunityMail::MESSAGE_ANSWERED => 1]],
			[$data->eCollect['messageTargets'], $data->eCollect['selectAnswers']],
			'la collecte porte le nombre de cases et celui de chaque raccourci'
		);

	}

	/**
	 * 2. Les destinataires des cases cochées.
	 */
	public function testRecipients(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$data = $this->getSection($this->seedRespondents());
		$rows = $this->getRows($data);

		if($this->assertDecorPresent(count($rows) === 5, 'les cinq rangées de la section') === FALSE) {
			return;
		}

		$keys = array_values(array_filter(array_map(fn(\Element $e) => $e['messageKey'], $rows)));

		$recipients = CommunityLib::getMessageRecipients($data->cMember, $data->cResponse, [...$keys, 'invitation-'.$rows[self::EMAIL_INVITED]['id'], 'structure-0', 'response-'.PHP_INT_MAX, ['structure-1']]);

		$this->assertEquals(
			[
				['key' => $rows[self::NAME_PRODUCER_FIRST]['messageKey'], 'name' => self::NAME_PRODUCER_FIRST, 'email' => self::EMAIL_PRODUCER],
				['key' => $rows[self::NAME_RESPONSE]['messageKey'], 'name' => self::NAME_RESPONSE, 'email' => self::EMAIL_RESPONSE],
			],
			$recipients,
			'toutes les cases : une adresse par boîte, dans l\'ordre de l\'écran, sans l\'invitation ni les cases inconnues'
		);

		$recipients = CommunityLib::getMessageRecipients($data->cMember, $data->cResponse, [$rows[self::NAME_PRODUCER_SILENT]['messageKey'], $rows[self::NAME_PRODUCER_SECOND]['messageKey']]);

		$this->assertEquals(
			[['key' => $rows[self::NAME_PRODUCER_SECOND]['messageKey'], 'name' => self::NAME_PRODUCER_SECOND, 'email' => self::EMAIL_PRODUCER]],
			$recipients,
			'deux fermes à la même adresse : un seul e-mail, au nom de la première rangée cochée'
		);

		$this->assertEquals([], CommunityLib::getMessageRecipients($data->cMember, $data->cResponse, ['structure-0']), 'aucune case connue, aucun destinataire');

	}

	/**
	 * 3. Une ferme qu'une collecte a arrêtée et qui a quitté le groupe depuis reste dans la liste,
	 * sans case.
	 */
	public function testLeft(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		// Une ferme du décor commun, que le réseau du test n'a jamais affiliée : elle tient le rôle d'une
		// ferme arrêtée par une collecte puis sortie du groupe.
		$eStructureLeft = new \structure\Structure(['id' => \structure\FixtureLib::F1]);

		$cStructure = CommunityLib::getMembers($this->eStructureNetwork, [$eStructureLeft['id'], $this->producers[self::NAME_PRODUCER_FIRST]['id']]);

		if($this->assertDecorPresent($cStructure->offsetExists($eStructureLeft['id']), 'la ferme arrêtée hors du réseau est dans la liste') === FALSE) {
			return;
		}

		$this->assertEquals(
			[TRUE, FALSE],
			[$cStructure[$eStructureLeft['id']]['left'], $cStructure[$this->producers[self::NAME_PRODUCER_FIRST]['id']]['left']],
			'seule la ferme sortie du groupe porte left'
		);

		// Les états que `getRespondentCounts()` et `addAnswers()` posent, ici sans réponse.
		foreach($cStructure as $eStructureProducer) {
			$eStructureProducer['sameEmailAs'] = NULL;
			$eStructureProducer['unanswered'] = TRUE;
			$eStructureProducer['answeredAt'] = NULL;
		}

		$targets = CommunityLib::fillMessageTargets($cStructure, new \Collection(), new \Collection());

		$this->assertEquals(NULL, $cStructure[$eStructureLeft['id']]['messageKey'], 'la ferme sortie du groupe n\'a pas de case');
		$this->assertEquals($cStructure->count() - 1, $targets['total'], 'et ne compte pas parmi les cases');

	}

	/**
	 * 4. L'envoi, sa trace et ses refus.
	 */
	public function testSend(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedRespondents();
		$data = $this->getSection($eCollect);
		$rows = $this->getRows($data);

		if($this->assertDecorPresent(count($rows) === 5, 'les cinq rangées de la section') === FALSE) {
			return;
		}

		$recipients = CommunityLib::getMessageRecipients($data->cMember, $data->cResponse, array_values(array_filter(array_map(fn(\Element $e) => $e['messageKey'], $rows))));

		foreach([
			'titre vide' => ['subject' => '', 'template' => 'zzTest contenu'],
			'contenu vide' => ['subject' => 'zzTest titre', 'template' => ''],
		] as $case => $input) {

			$eCustomize = CommunityMailLib::getMessageCustomize($this->eStructureNetwork);
			$eCustomize->build(\mail\CustomizeLib::getPropertiesCreate(), $input, new \PropertyList('create'));

			try {
				CommunityMailLib::sendMessage($this->eStructureNetwork, $eCollect, $eCustomize, $recipients);
				$this->assertFail('un '.$case.' refuse l\'envoi');
			} catch(\FailAction) {
				$this->assertEquals(0, $this->countMessages($eCollect), 'un '.$case.' refuse l\'envoi sans rien écrire');
			}

		}

		$eCustomize = CommunityMailLib::getMessageCustomize($this->eStructureNetwork);
		$eCustomize->build(\mail\CustomizeLib::getPropertiesCreate(), ['subject' => 'zzTest réunion', 'template' => "Bonjour,\n\nzzTest contenu"], new \PropertyList('create'));

		CommunityMailLib::sendMessage($this->eStructureNetwork, $eCollect, $eCustomize, $recipients);

		$emails = CommunityMail::model()
			->select(['email', 'date'])
			->whereCommunity($this->eStructureNetwork)
			->whereCollect($eCollect)
			->whereType(CommunityMail::MESSAGE)
			->getCollection()
			->getColumn('email');

		$this->assertEquals($this->sorted(array_column($recipients, 'email')), $this->sorted($emails), 'une ligne message par adresse écrite, sur la collecte');

		$recent = CommunityMailLib::getRecent($this->eStructureNetwork, $eCollect);

		foreach($recipients as $recipient) {
			$this->assertEquals(NULL, CommunityMailLib::findByEmail($recent, $recipient['email']), $recipient['email'].' reste relançable');
		}

	}

	/**
	 * 5. L'aperçu porte l'e-mail que l'envoi rend, et rien d'autre ne le rend : la ferme lit ce que
	 * le réseau a vu dans le panneau.
	 */
	public function testPreview(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCustomize = CommunityMailLib::getMessageCustomize($this->eStructureNetwork);
		$eCustomize->build(\mail\CustomizeLib::getPropertiesCreate(), ['subject' => 'zzTest <réunion>', 'template' => "Bonjour,\n\nzzTest & contenu"], new \PropertyList('create'));

		[$title, , $html] = new MailUi()->getCommunityMessageMail($this->eStructureNetwork, $eCustomize['subject'], $eCustomize['template']);

		$preview = new CollectUi()->getWritePreview($this->eStructureNetwork, $eCustomize);

		$this->assertEquals('zzTest <réunion>', $title, 'le titre part tel qu\'écrit');
		$this->assertTrue(str_contains($preview, $html), 'l\'aperçu porte l\'e-mail envoyé');
		$this->assertTrue(str_contains($preview, encode($title)), 'et son titre');

	}

	/**
	 * 6. Une invitation en attente n'a pas de case, et une case d'invitation forgée dans le POST
	 * n'écrit à personne : le réseau n'écrit librement qu'aux fermes du groupe et à celles qui ont
	 * répondu (décidé le 18/11). L'invitation garde sa relance.
	 */
	public function testInvitationRefused(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedRespondents();
		$rows = $this->getRows($this->getSection($eCollect));

		if($this->assertDecorPresent(array_key_exists(self::EMAIL_INVITED, $rows), 'l\'invitation en attente a sa rangée') === FALSE) {
			return;
		}

		$this->assertEquals(NULL, $rows[self::EMAIL_INVITED]['messageKey'], 'l\'invitation en attente n\'a pas de case');

		$forged = 'invitation-'.$rows[self::EMAIL_INVITED]['id'];

		$post = [
			'id' => $this->eStructureNetwork['id'],
			'collect' => $eCollect['id'],
			'ids' => [$forged, $rows[self::NAME_RESPONSE]['messageKey']],
			'subject' => 'zzTest réunion',
			'template' => 'zzTest contenu',
		];

		$this->assertEquals(\ReloadAction::class, $this->callPage($this->eUserAdmin, 'doWrite', 'POST', $post)->action, 'l\'envoi part à la réponse cochée');

		$emails = CommunityMail::model()
			->select(['email'])
			->whereCommunity($this->eStructureNetwork)
			->whereCollect($eCollect)
			->whereType(CommunityMail::MESSAGE)
			->getCollection()
			->getColumn('email');

		$this->assertEquals([self::EMAIL_RESPONSE], $emails, 'la case d\'invitation forgée n\'écrit pas à l\'invitée');

		$this->assertEquals(\NotExpectedAction::class, $this->callPage($this->eUserAdmin, 'doWrite', 'POST', ['ids' => [$forged]] + $post)->action, 'une case d\'invitation seule ne donne aucun destinataire');

	}

	/**
	 * 7. Les routes.
	 */
	public function testRoutes(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedRespondents();
		$rows = $this->getRows($this->getSection($eCollect));

		if($this->assertDecorPresent(count($rows) === 5, 'les cinq rangées de la section') === FALSE) {
			return;
		}

		$ids = array_values(array_filter(array_map(fn(\Element $e) => $e['messageKey'], $rows)));
		$get = ['id' => $this->eStructureNetwork['id'], 'collect' => $eCollect['id'], 'ids' => $ids];

		$this->assertEquals(\NotAllowedAction::class, $this->callPage($this->eUserMember, 'writeCollect', 'GET', $get)->action, 'le panneau est refusé à un membre');
		$this->assertEquals(\NotExpectedAction::class, $this->callPage($this->eUserAdmin, 'writeCollect', 'GET', ['ids' => []] + $get)->action, 'sans case, pas de panneau');

		$data = $this->callPage($this->eUserAdmin, 'writeCollect', 'GET', $get);

		$this->assertEquals(\ViewAction::class, $data->action, 'le panneau s\'ouvre sur les cases');
		$this->assertEquals(2, count($data->recipients), 'et nomme une adresse par boîte');

		// La collecte d'un autre réseau, celui du décor commun.
		$eCollectOther = new Collect([
			'community' => new \structure\Structure(['id' => \structure\FixtureLib::G3]),
			'name' => 'zzTest collecte d\'un autre réseau',
			'endsAt' => new \DateTime(\Clock::date())->modify('+10 day')->format('Y-m-d'),
			'requestedAt' => NULL,
		]);

		CollectLib::create($eCollectOther);

		$post = $get + ['subject' => 'zzTest réunion', 'template' => 'zzTest contenu'];

		$this->assertEquals(\NotExpectedAction::class, $this->callPage($this->eUserAdmin, 'doWrite', 'POST', ['collect' => $eCollectOther['id']] + $post)->action, 'refusé sur la collecte d\'un autre réseau');
		$this->assertEquals(\NotAllowedAction::class, $this->callPage($this->eUserMember, 'doWrite', 'POST', $post)->action, 'refusé à un membre');
		$this->assertEquals(\FailAction::class, $this->callPage($this->eUserAdmin, 'doWrite', 'POST', ['subject' => ''] + $post)->action, 'un titre vide échoue sur le champ');
		$this->assertEquals(0, $this->countMessages($eCollect), 'aucun refus n\'écrit');

		$this->assertEquals(\ReloadAction::class, $this->callPage($this->eUserAdmin, 'doWrite', 'POST', $post)->action, 'l\'envoi recharge la page');
		$this->assertEquals(2, $this->countMessages($eCollect), 'une ligne par boîte');

		$this->assertEquals(\FailAction::class, $this->callPage($this->eUserAdmin, 'doWritePreview', 'POST', ['subject' => str_repeat('a', 151)] + $post)->action, 'l\'aperçu tient les bornes de l\'onglet E-mails');
		$this->assertEquals(\ViewAction::class, $this->callPage($this->eUserAdmin, 'doWritePreview', 'POST', ['subject' => ''] + $post)->action, 'et se rend sur un titre encore vide');

	}

}
?>
