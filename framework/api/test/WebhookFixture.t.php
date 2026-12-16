<?php
namespace api;

/**
 * Le décor commun aux tests des webhooks : une clé personnelle par structure, l'hôte du produit, le
 * chiffrement du secret et le compte connecté, posés à chaque méthode et remis après elle.
 *
 * Les références sont des entiers sans structure derrière : `framework/api` ne connait pas les structures.
 * L'adresse d'abonnement est une IP publique écrite, que `\util\CrawlLib::resolveOutside()` juge sans
 * recherche de nom, et l'hôte du produit en est une autre : l'étape `url.outside` passe ainsi sans rien
 * demander au réseau.
 *
 * Abstraite, donc ignorée par l'exécuteur. Chaque fichier déclare ses types sous des noms à lui (`TYPES`) :
 * `WebhookLib::autoload()` ajoute à une liste qu'aucun test ne vide, et les fichiers d'un package tournent
 * dans un seul processus, où un nom déclaré deux fois lèverait. Chaque type envoie `RESOURCE_READABLE`, une
 * ressource que l'API expose : l'étape `token.scope` demande au catalogue entier le scope de sa route de
 * lecture (`WebhookLib::getTypeScopes()`), et une ressource sans route y lèverait. Aucun cas d'ici ne la relit.
 */
abstract class WebhookFixtureTest extends \dev\TransactionTest {

	const REFERENCE = 999999971;
	const REFERENCE_OTHER = 999999973;

	const URL = 'https://93.184.215.14/hook';
	const IP_HOST = '93.184.215.15';

	const TYPES = [];

	const RESOURCE_READABLE = 'gauge';

	const CIPHER = 'chiffre-de-test:';

	protected \user\User $eUser;

	private ?string $host = NULL;
	private bool $sealed = FALSE;
	private ?\Closure $encrypterPrevious = NULL;
	private ?\Closure $decrypterPrevious = NULL;

	protected function getTransactionModel(): \ModuleModel {
		return new WebhookModel();
	}

	public function init(): void {
		WebhookLib::autoload(fn() => array_fill_keys(static::TYPES, self::RESOURCE_READABLE));
	}

	// L'hôte du produit et le sceau se lisent avant la première écriture : tearDown() les remet même quand le cas lève.
	public function setUp(): void {

		$this->host = \Lime::getHost();
		$this->sealed = \util\CurlLib::isSealed();

		parent::setUp();

		$this->setHost(self::IP_HOST);

		$this->encrypterPrevious = ApiSetting::setWebhookEncrypter(fn(string $secret): string => self::CIPHER.strrev($secret));
		$this->decrypterPrevious = ApiSetting::setWebhookDecrypter(fn(string $encrypted): ?string => str_starts_with($encrypted, self::CIPHER) ? strrev(substr($encrypted, strlen(self::CIPHER))) : NULL);

		// `createdBy` d'un abonnement est le compte connecté, dont rien d'autre n'est lu
		$this->eUser = \user\User::model()
			->select('id')
			->sort(['id' => SORT_ASC])
			->get();

		\user\ConnectionLib::setOnline($this->eUser);

	}

	public function tearDown(): void {

		ApiSetting::setWebhookEncrypter($this->encrypterPrevious);
		ApiSetting::setWebhookDecrypter($this->decrypterPrevious);

		\user\ConnectionLib::setOnline(new \user\User());

		$this->setHost($this->host);
		$this->setSealed($this->sealed);

		parent::tearDown();

	}

	protected function setHost(?string $host): void {
		new \ReflectionProperty(\Lime::class, 'host')->setValue(NULL, $host);
	}

	// Aucune méthode ne lève le sceau d'un processus : le test l'écrit pour jouer une installation scellée
	protected function setSealed(bool $sealed): void {
		new \ReflectionProperty(\util\CurlLib::class, 'sealed')->setValue(NULL, $sealed);
	}

	protected function createClient(bool $isPersonal, bool $isOfficial): Client {

		$eClient = new Client([
			'clientId' => 'zzTest-webhook-'.bin2hex(random_bytes(8)),
			'name' => 'zzTest application',
			'secret' => bin2hex(random_bytes(16)),
			'redirectUris' => ['https://example.org/callback'],
			'isConfidential' => TRUE,
			'isPersonal' => $isPersonal,
			'isOfficial' => $isOfficial,
		]);

		// Insertion directe : build() refuserait un clientId qu'aucun formulaire ne poste, et le décor veut
		// exactement ces valeurs
		Client::model()->insert($eClient);

		return $eClient;

	}

	protected function createKey(int $reference, array $values = [], Client $eClient = new Client()): AccessToken {

		if($eClient->empty()) {
			$eClient = ClientLib::getPersonalClient();
		}

		$eAccessToken = new AccessToken($values + [
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'client' => $eClient,
			'user' => $this->eUser,
			'reference' => $reference,
			'name' => 'zzTest clé',
			'scopes' => ApiSetting::PERSONAL_SCOPE_NAMES,
			'expiryDateTime' => '2036-01-01 00:00:00',
			'revoked' => FALSE,
		]);

		// Insertion directe : une clé nait d'un jeton signé que build() ne construit pas, et le décor veut
		// des clés révoquées, échues ou d'une autre structure
		AccessToken::model()->insert($eAccessToken);

		return $eAccessToken;

	}

	/**
	 * Le parcours d'une page de création : `reference` posée par l'appelant, puis `build()`.
	 */
	protected function build(array $input = [], int $reference = self::REFERENCE): Webhook {

		$input += [
			'url' => self::URL,
			'types' => [static::TYPES[0]],
		];

		if(array_key_exists('token', $input) === FALSE) {
			$input['token'] = $this->createKey($reference)['id'];
		}

		$e = new Webhook(['reference' => $reference]);
		$e->build(WebhookLib::getPropertiesCreate(), $input);

		return $e;

	}

	/**
	 * Un abonnement enregistré, dans l'état demandé, sans le défi ni la tâche que son enregistrement écrit :
	 * chaque cas compte ses propres envois, et le plafond horaire des défis arrêterait un décor de plus de
	 * `WEBHOOK_CHALLENGE_LIMIT_HOUR` abonnements. Un cas qui éprouve le défi appelle `WebhookLib::issue()`.
	 */
	protected function createWebhook(string $status = Webhook::PENDING, array $input = [], int $reference = self::REFERENCE): Webhook {

		$fw = new \FailWatch();

		$e = $this->build($input, $reference);

		if($fw->ok()) {
			WebhookLib::issue($e);
		}

		$this->assertTrue($fw->ok(), 'l\'abonnement du décor passe : '.$fw);

		// Suppression directe du défi : aucun geste du produit ne le retire
		$cWebhookDelivery = WebhookDelivery::model()
			->select('id')
			->whereWebhook($e)
			->getCollection();

		\queue\TaskLib::deleteByReference($reference, WebhookDeliveryLib::ACTION, $cWebhookDelivery->getIds());

		WebhookDelivery::model()
			->whereWebhook($e)
			->delete();

		if($status !== Webhook::PENDING) {

			// Écriture directe : le décor veut aussi l'état suspendu et l'état coupé, sans jouer le défi ni
			// le geste qui y mènent. Hors de l'attente, un abonnement ne porte plus de défi.
			$e['status'] = $status;
			$e['challenge'] = NULL;
			Webhook::model()->select(['status', 'challenge'])->update($e);

		}

		return $e;

	}

	/**
	 * Un envoi posé tel quel, sans tâche. Insertion directe : le décor veut la date de création d'un envoi,
	 * son rang et son état, que les gestes du produit posent eux-mêmes. L'insertion pose son `id`.
	 */
	protected function createDelivery(Webhook $eWebhook, string $kind, array $values = []): WebhookDelivery {

		$eWebhookDelivery = new WebhookDelivery($values + [
			'webhook' => $eWebhook,
			'event' => new WebhookEvent(),
			'reference' => $eWebhook['reference'],
			'kind' => $kind,
			'messageId' => bin2hex(random_bytes(16)),
		]);

		WebhookDelivery::model()->insert($eWebhookDelivery);

		return $eWebhookDelivery;

	}

	protected function countDeliveries(int $reference, ?string $kind = NULL): int {

		return WebhookDelivery::model()
			->whereReference($reference)
			->whereKind($kind, if: $kind !== NULL)
			->count();

	}

	protected function countEvents(int $reference): int {

		return WebhookEvent::model()
			->whereReference($reference)
			->count();

	}

}
?>
