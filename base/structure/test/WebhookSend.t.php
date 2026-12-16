<?php
namespace structure;

/**
 * L'envoi d'un événement de webhook rend à l'adresse abonnée la ressource telle que la clé de l'abonnement
 * la lit, dans la structure de l'événement et dans aucune autre, et un refus de la lecture clôt l'envoi sans
 * que rien parte.
 *
 * Le parcours est celui du produit : l'abonnement nait par `WebhookLib::issue()`, son défi l'active, un
 * geste émet l'événement, la tâche de l'envoi est servie. Seul le transport est remplacé, par une closure
 * qui note ce qu'elle reçoit. La ressource éprouvée est le pluviomètre, dont la table vit dans la base de
 * chaque structure : un même numéro y désigne deux lignes sans rapport.
 *
 * Le fichier vit ici et non avec les tests du cadriciel, qui ne nomme pas le paquet des structures.
 *
 * Lancement : dev/test package=structure file=WebhookSend
 */
class WebhookSendTest extends \dev\ApiTest {

	const TYPE = 'structure.test.send.updated';

	const RESOURCE = 'gauge';

	const URL = 'https://93.184.215.14/hook';
	const IP_HOST = '93.184.215.15';

	const CIPHER = 'chiffre-de-test:';

	const NOW = '2026-12-01 10:00:00';

	private \structure\Structure $eStructureOther;

	private array $sent = [];
	private array $answers = [];
	private array $mails = [];

	private ?string $host = NULL;
	private ?\Closure $transportPrevious = NULL;
	private ?\Closure $mailerPrevious = NULL;
	private ?\Closure $encrypterPrevious = NULL;
	private ?\Closure $decrypterPrevious = NULL;

	protected function getTransactionModel(): \ModuleModel {
		return new \api\WebhookModel();
	}

	/**
	 * Les deux structures se migrent ici, avant toute transaction : la lecture d'une ressource connecte la
	 * structure de la clé en migrant sa base, et une instruction DDL validerait le décor du cas.
	 */
	public function init(): void {

		$this->eStructureOther = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F2)
			->get();

		if($this->eStructureOther->empty()) {
			throw new \Exception('Structure de référence #'.\structure\FixtureLib::F2.' introuvable : sème le décor par structure/configure/fixtureAi write=1');
		}

		\structure\StructureLib::connectDatabase($this->eStructureOther, migrate: TRUE);

		\api\WebhookLib::autoload(fn() => [self::TYPE => self::RESOURCE]);

		parent::init();

	}

	// L'hôte du produit se lit avant la première écriture : tearDown() le remet même quand le cas lève.
	public function setUp(): void {

		$this->host = \Lime::getHost();

		parent::setUp();

		new \ReflectionProperty(\Lime::class, 'host')->setValue(NULL, self::IP_HOST);

		$this->sent = [];
		$this->answers = [];
		$this->mails = [];

		$this->transportPrevious = \api\WebhookDeliveryLib::setTransport(function(string $url, string $ip, array $headers, string $body): array {

			$this->sent[] = ['url' => $url, 'ip' => $ip, 'headers' => $headers, 'body' => $body];

			return array_shift($this->answers) ?? ['error' => NULL, 'code' => 200, 'body' => ''];

		});

		// Aucun e-mail ne part d'un test : les administrateurs sont ceux du décor, par le résolveur du produit
		$this->mailerPrevious = \api\ApiSetting::setMailer(function(string $to, array $format): void {
			$this->mails[] = ['to' => $to] + $format;
		});

		$this->encrypterPrevious = \api\ApiSetting::setWebhookEncrypter(fn(string $secret): string => self::CIPHER.strrev($secret));
		$this->decrypterPrevious = \api\ApiSetting::setWebhookDecrypter(fn(string $encrypted): ?string => str_starts_with($encrypted, self::CIPHER) ? strrev(substr($encrypted, strlen(self::CIPHER))) : NULL);

		\user\ConnectionLib::setOnline($this->getAdmin());

		$this->setClock(self::NOW);

	}

	public function tearDown(): void {

		\api\WebhookDeliveryLib::setTransport($this->transportPrevious);
		\api\ApiSetting::setMailer($this->mailerPrevious);
		\api\ApiSetting::setWebhookEncrypter($this->encrypterPrevious);
		\api\ApiSetting::setWebhookDecrypter($this->decrypterPrevious);

		\user\ConnectionLib::setOnline(new \user\User());

		new \ReflectionProperty(\Lime::class, 'host')->setValue(NULL, $this->host);

		parent::tearDown();

	}

	public function testEventCarriesTheResourceAsItsKeyReadsIt(): void {

		$eGauge = $this->createGauge($this->eStructure);
		$eAccessToken = $this->createKey($this->eStructure);

		$eWebhook = $this->createActiveWebhook($this->eStructure, $eAccessToken);

		$this->assertEquals(\api\Webhook::ACTIVE, $this->getWebhook($eWebhook)['status'], 'le défi renvoyé par l\'adresse rend l\'abonnement actif');

		$states = \ModuleModel::getTransactionStates();

		\api\WebhookEventLib::emit($this->eStructure['id'], self::TYPE, self::RESOURCE, $eGauge['id']);

		$eWebhookDelivery = $this->getEventDelivery($eWebhook);

		$this->assertTrue($eWebhookDelivery->notEmpty(), 'l\'événement prépare un envoi pour l\'abonnement');
		$this->assertEquals(1, \queue\TaskLib::getByElements($this->eStructure['id'], \api\WebhookDeliveryLib::ACTION, [$eWebhookDelivery['id']])->count(), 'et sa tâche');

		$this->sent = [];

		$this->assertEquals(NULL, $this->serve($eWebhookDelivery), 'la tâche servie finit');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'sans laisser de transaction ouverte');
		$this->assertEquals(1, count($this->sent), 'après un envoi');

		$output = \ApiRoute::read(self::VERSION, self::RESOURCE, $eGauge['id'], $eAccessToken, $this->eStructure['id']);

		$this->assertEquals(
			json_encode(['type' => self::TYPE, 'timestamp' => date('c', strtotime(self::NOW)), 'data' => $output], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
			$this->sent[0]['body'],
			'le corps porte le type de l\'événement, sa date et la ressource telle que la clé la lit'
		);
		$this->assertEquals($eGauge['id'], json_decode($this->sent[0]['body'], TRUE)['data']['id'], 'le pluviomètre de l\'événement');
		$this->assertEquals($eWebhookDelivery['messageId'], $this->sent[0]['headers']['webhook-id'], 'sous l\'identifiant de l\'envoi');

		$eWebhookDeliveryStored = $this->getDelivery($eWebhookDelivery);

		$this->assertEquals([\api\WebhookDelivery::SUCCESS, 1, 200, NULL, NULL], [$eWebhookDeliveryStored['status'], $eWebhookDeliveryStored['tries'], $eWebhookDeliveryStored['code'], $eWebhookDeliveryStored['error'], $eWebhookDeliveryStored['nextTryAt']], 'l\'envoi est clos en succès');
		$this->assertEquals(self::NOW, $this->getWebhook($eWebhook)['lastSuccessAt'], 'et l\'abonnement note son dernier succès');

	}

	public function testResourceIsReadAgainAtEachTry(): void {

		$eGauge = $this->createGauge($this->eStructure);
		$eWebhook = $this->createActiveWebhook($this->eStructure, $this->createKey($this->eStructure));

		\api\WebhookEventLib::emit($this->eStructure['id'], self::TYPE, self::RESOURCE, $eGauge['id']);

		$eWebhookDelivery = $this->getEventDelivery($eWebhook);

		$this->sent = [];
		$this->answers = [['error' => NULL, 'code' => 503, 'body' => '']];

		$this->assertEquals(1, $this->serve($eWebhookDelivery), 'un refus de l\'adresse reporte l\'envoi d\'une minute');
		$this->assertEquals('active', json_decode($this->sent[0]['body'], TRUE)['data']['status'], 'le premier essai porte le pluviomètre actif');

		// Écriture directe, comme le décor du pluviomètre : le cas veut seulement que la ligne ait changé entre deux essais
		\structure\StructureLib::runByStructures(new \Collection([$this->eStructure]), fn() => \toolbox\Gauge::model()->whereId($eGauge['id'])->update(['status' => \toolbox\Gauge::INACTIVE]));

		$this->assertEquals(NULL, $this->serve($eWebhookDelivery), 'le second essai passe');
		$this->assertEquals('inactive', json_decode($this->sent[1]['body'], TRUE)['data']['status'], 'et porte le pluviomètre tel qu\'il est devenu');
		$this->assertEquals($this->sent[0]['headers']['webhook-id'], $this->sent[1]['headers']['webhook-id'], 'sous le même identifiant de message');

	}

	public function testEachSubscriberReceivesTheRowOfItsStructure(): void {

		$id = $this->getFreeGaugeId();

		$this->createGauge($this->eStructure, $id, \toolbox\Gauge::ACTIVE);
		$this->createGauge($this->eStructureOther, $id, \toolbox\Gauge::INACTIVE);

		$eWebhook = $this->createActiveWebhook($this->eStructure, $this->createKey($this->eStructure));
		$eWebhookOther = $this->createActiveWebhook($this->eStructureOther, $this->createKey($this->eStructureOther));

		\api\WebhookEventLib::emit($this->eStructure['id'], self::TYPE, self::RESOURCE, $id);

		$this->assertTrue($this->getEventDelivery($eWebhookOther)->empty(), 'l\'événement d\'une structure ne prépare rien pour l\'abonné d\'une autre');

		\api\WebhookEventLib::emit($this->eStructureOther['id'], self::TYPE, self::RESOURCE, $id);

		$this->sent = [];

		$this->serve($this->getEventDelivery($eWebhookOther));
		$this->serve($this->getEventDelivery($eWebhook));

		$this->assertEquals(
			['inactive', 'active'],
			[json_decode($this->sent[0]['body'], TRUE)['data']['status'], json_decode($this->sent[1]['body'], TRUE)['data']['status']],
			'servis à la suite par le même processus, chaque abonné reçoit la ligne de sa structure sous le même numéro'
		);

	}

	public function testRefusedReadSendsNothing(): void {

		$eUserForeign = (\api\ApiSetting::$devAccessTokenUser)($this->eStructureOther['id']);

		$cases = [
			'une ressource qui n\'existe plus' => [NULL, \api\WebhookDelivery::SKIPPED, \api\Webhook::ACTIVE, NULL],
			'une clé qui a perdu le scope de la ressource' => [['scopes' => ['commercialisation:read']], \api\WebhookDelivery::SKIPPED, \api\Webhook::ACTIVE, NULL],
			'un porteur qui n\'administre plus la structure' => [['user' => $eUserForeign], \api\WebhookDelivery::FAILED, \api\Webhook::DISABLED, \api\Webhook::TOKEN],
		];

		foreach($cases as $case => [$values, $status, $statusWebhook, $reason]) {

			$eGauge = $this->createGauge($this->eStructure);
			$eAccessToken = $this->createKey($this->eStructure);
			$eWebhook = $this->createActiveWebhook($this->eStructure, $eAccessToken);

			$id = ($values === NULL) ? $this->getFreeGaugeId() : $eGauge['id'];

			\api\WebhookEventLib::emit($this->eStructure['id'], self::TYPE, self::RESOURCE, $id);

			if($values !== NULL) {
				// Écriture directe : la clé change après la création de l'abonnement, que build() jugerait sous elle
				\api\AccessToken::model()->whereId($eAccessToken['id'])->update($values);
			}

			$eWebhookDelivery = $this->getEventDelivery($eWebhook);

			$this->sent = [];
			$this->mails = [];

			$this->assertEquals(NULL, $this->serve($eWebhookDelivery), $case.' : la tâche finit');

			$eWebhookDeliveryStored = $this->getDelivery($eWebhookDelivery);
			$eWebhookStored = $this->getWebhook($eWebhook);

			$this->assertEquals([$status, \api\WebhookDelivery::ACCESS, 0, NULL], [$eWebhookDeliveryStored['status'], $eWebhookDeliveryStored['error'], $eWebhookDeliveryStored['tries'], $eWebhookDeliveryStored['nextTryAt']], $case.' : l\'envoi est clos sans être parti');
			$this->assertEquals([$statusWebhook, $reason], [$eWebhookStored['status'], $eWebhookStored['disabledReason']], $case.' : l\'abonnement est dans l\'état attendu');
			$this->assertEquals([], $this->sent, $case.' : rien ne part');
			$this->assertEquals(
				($reason !== NULL) ? \api\ApiSetting::getWebhookAdminEmails($this->eStructure['id']) : [],
				array_column($this->mails, 'to'),
				$case.' : un e-mail part sur une coupure seulement, aux administrateurs de la structure de l\'abonnement et à eux seuls'
			);

		}

	}

	public function testAdminsOfTheStructureReceiveTheMails(): void {

		$emails = \api\ApiSetting::getWebhookAdminEmails($this->eStructure['id']);

		$expected = [];

		foreach(\structure\MemberLib::getAdminsByStructure($this->eStructure) as $eMember) {
			if($eMember['user']['email'] !== NULL) {
				$expected[] = $eMember['user']['email'];
			}
		}

		$this->assertTrue($emails !== [], 'la structure du décor a un administrateur joignable');
		$this->assertEquals($expected, $emails, 'les e-mails d\'un abonnement partent aux administrateurs de sa structure');
		$this->assertTrue(array_intersect($emails, \api\ApiSetting::getWebhookAdminEmails($this->eStructureOther['id'])) === [], 'et à aucun d\'une autre structure');

	}

	/**
	 * Un passage de la file sur l'envoi : les minutes de son report, ou NULL quand la tâche est finie.
	 * `\queue\QueueLib::run()` annulerait la transaction du test sur un report.
	 */
	private function serve(\api\WebhookDelivery $e): ?int {

		$eTask = new \queue\Task([
			'reference' => $e['reference'],
			'element' => $e['id']
		]);

		try {
			\api\WebhookDeliveryLib::sendByTask($eTask);
		} catch(\queue\TaskPostponed $postponed) {
			return $postponed->minutes;
		}

		return NULL;

	}

	/**
	 * Un abonnement né par `issue()` et activé par son défi, que le transport du test renvoie.
	 */
	private function createActiveWebhook(\structure\Structure $eStructure, \api\AccessToken $eAccessToken): \api\Webhook {

		$fw = new \FailWatch();

		$e = new \api\Webhook(['reference' => $eStructure['id']]);
		$e->build(\api\WebhookLib::getPropertiesCreate(), [
			'url' => self::URL,
			'types' => [self::TYPE],
			'token' => $eAccessToken['id']
		]);

		if($fw->ok()) {
			\api\WebhookLib::issue($e);
		}

		if($fw->ko()) {
			throw new \Exception('L\'abonnement du décor est refusé : '.$fw);
		}

		$eWebhookDelivery = \api\WebhookDelivery::model()
			->select(\api\WebhookDelivery::getSelection())
			->whereWebhook($e)
			->whereKind(\api\WebhookDelivery::VERIFY)
			->get();

		$this->answers[] = ['error' => NULL, 'code' => 200, 'body' => json_encode(['challenge' => $this->getWebhook($e)['challenge']])];

		$this->serve($eWebhookDelivery);

		// Écriture directe : le plafond horaire de la structure ne doit pas arrêter un cas qui monte plusieurs abonnements
		\api\WebhookDelivery::model()->whereId($eWebhookDelivery['id'])->update(['createdAt' => '2026-12-01 08:00:00']);

		return $e;

	}

	private function getWebhook(\api\Webhook $e): \api\Webhook {

		return \api\Webhook::model()
			->select(\api\Webhook::getSelection())
			->whereId($e['id'])
			->get();

	}

	private function getDelivery(\api\WebhookDelivery $e): \api\WebhookDelivery {

		return \api\WebhookDelivery::model()
			->select(\api\WebhookDelivery::getSelection())
			->whereId($e['id'])
			->get();

	}

	private function getEventDelivery(\api\Webhook $e): \api\WebhookDelivery {

		return \api\WebhookDelivery::model()
			->select(\api\WebhookDelivery::getSelection())
			->whereWebhook($e)
			->whereKind(\api\WebhookDelivery::EVENT)
			->get();

	}

	/**
	 * Une clé personnelle valable de la structure, portée par un de ses administrateurs.
	 *
	 * La clé s'insère directement : `PersonalAccessTokenLib::issue()` signe un JWT avec la paire RSA, qui n'est
	 * pas versionnée, et rien de ce que le test mesure ne dépend de la signature. Hors `build()`, qui jugerait le
	 * nom et les scopes postés par l'écran des clés.
	 */
	private function createKey(\structure\Structure $eStructure): \api\AccessToken {

		$eAccessToken = new \api\AccessToken([
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'client' => \api\ClientLib::getPersonalClient(),
			'user' => (\api\ApiSetting::$devAccessTokenUser)($eStructure['id']),
			'reference' => $eStructure['id'],
			'name' => 'zzTest clé',
			'scopes' => \api\ApiSetting::PERSONAL_SCOPE_NAMES,
			'expiryDateTime' => '2036-01-01 00:00:00',
			'revoked' => FALSE,
		]);

		\api\AccessToken::model()->insert($eAccessToken);

		return $eAccessToken;

	}

	/**
	 * Un pluviomètre de la ferme entière, écrit dans la base de sa structure, sous un numéro choisi quand le cas
	 * en demande un.
	 *
	 * Par le modèle, hors `build()` et hors Lib : `build()` ne vérifierait que la zone, que le pluviomètre n'a
	 * pas, et `GaugeLib::create()` inscrirait la pluviométrie parmi les outils de la structure, que le cas ne
	 * lit pas.
	 */
	private function createGauge(\structure\Structure $eStructure, ?int $id = NULL, string $status = \toolbox\Gauge::ACTIVE): \toolbox\Gauge {

		return \structure\StructureLib::runByStructures(new \Collection([$eStructure]), function(\structure\Structure $eStructure) use ($id, $status): \toolbox\Gauge {

			$eGauge = new \toolbox\Gauge([
				'structure' => $eStructure,
				'zone' => new \map\Zone(),
				'status' => $status,
			]);

			if($id !== NULL) {
				$eGauge['id'] = $id;
			}

			\toolbox\Gauge::model()->insert($eGauge);

			return $eGauge;

		})[$eStructure['id']];

	}

	/** Un numéro que ni l'une ni l'autre base ne porte. */
	private function getFreeGaugeId(): int {

		$maximums = \structure\StructureLib::runByStructures(
			new \Collection([$this->eStructure, $this->eStructureOther]),
			fn() => (int)\toolbox\Gauge::model()->getValue(new \Sql('MAX(id)', 'int'))
		);

		return max($maximums) + 1;

	}

}
?>
