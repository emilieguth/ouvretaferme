<?php
namespace api;

/**
 * `WebhookLib::issue()` compte les abonnements d'une structure sous un verrou réellement pris par le moteur :
 * deux créations simultanées ne peuvent pas compter chacune sans voir l'autre.
 *
 * Le cas se joue sur une seconde connexion, à laquelle on donne une seconde d'attente, et sur un abonnement
 * validé en base : dans la transaction d'un `TransactionTest`, la ligne serait déjà tenue par son insertion
 * et le cas resterait vert sans la clause (modèle : `internal/securing/test/SignatureLock.t.php`). Le décor s'efface
 * donc à la main, avant et après.
 *
 * Lancement : dev/test package=api file=WebhookIssueLock
 */
class WebhookIssueLockTest extends \Test {

	/** Un entier sans structure derrière, propre à ce fichier : son décor est validé en base. */
	const REFERENCE = 999999977;

	const TYPE = 'api.test.lock.created';

	/** Le code MySQL de « Lock wait timeout exceeded ». */
	const LOCK_WAIT_TIMEOUT = 1205;

	private ?string $host = NULL;
	private ?\Closure $encrypterPrevious = NULL;

	public function init(): void {
		WebhookLib::autoload(fn() => [self::TYPE => 'gauge']);
	}

	public function setUp(): void {

		$this->clean();

		$this->host = \Lime::getHost();
		new \ReflectionProperty(\Lime::class, 'host')->setValue(NULL, WebhookFixtureTest::IP_HOST);

		$this->encrypterPrevious = ApiSetting::setWebhookEncrypter(fn(string $secret): string => WebhookFixtureTest::CIPHER.strrev($secret));

		\user\ConnectionLib::setOnline(\user\User::model()->select('id')->sort(['id' => SORT_ASC])->get());

	}

	public function tearDown(): void {

		ApiSetting::setWebhookEncrypter($this->encrypterPrevious);
		\user\ConnectionLib::setOnline(new \user\User());

		new \ReflectionProperty(\Lime::class, 'host')->setValue(NULL, $this->host);

		$this->clean();

	}

	/**
	 * Suppressions directes, par la référence du fichier : le décor validé comprend une clé, que
	 * `AccessTokenLib` ne supprime pas, et le défi d'un abonnement, qu'aucun geste ne retire.
	 */
	private function clean(): void {

		\queue\TaskLib::deleteByReference(self::REFERENCE, WebhookDeliveryLib::ACTION);

		WebhookDelivery::model()->whereReference(self::REFERENCE)->delete();
		Webhook::model()->whereReference(self::REFERENCE)->delete();
		AccessToken::model()->whereReference(self::REFERENCE)->delete();

	}

	private function build(AccessToken $eAccessToken): Webhook {

		$e = new Webhook(['reference' => self::REFERENCE]);
		$e->build(WebhookLib::getPropertiesCreate(), [
			'url' => WebhookFixtureTest::URL,
			'types' => [self::TYPE],
			'token' => $eAccessToken['id']
		]);

		return $e;

	}

	public function testIssueLocksTheSubscriptionsItCounts(): void {

		$eAccessToken = new AccessToken([
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'client' => ClientLib::getPersonalClient(),
			'user' => \user\ConnectionLib::getOnline(),
			'reference' => self::REFERENCE,
			'name' => 'zzTest clé',
			'scopes' => ApiSetting::PERSONAL_SCOPE_NAMES,
			'expiryDateTime' => '2036-01-01 00:00:00',
			'revoked' => FALSE,
		]);

		// Insertion directe : une clé nait d'un jeton signé que build() ne construit pas
		AccessToken::model()->insert($eAccessToken);

		$fw = new \FailWatch();

		$eWebhook = $this->build($eAccessToken);
		WebhookLib::issue($eWebhook);

		$this->assertTrue($fw->ok(), 'le premier abonnement du décor passe : '.$fw);
		$this->assertEquals(NULL, $this->lockConcurrently($eWebhook), 'validé, il se lit d\'une autre connexion : la sonde sait lire');

		Webhook::model()->beginTransaction();

			WebhookLib::issue($this->build($eAccessToken));

			$this->assertTrue($fw->ok(), 'une seconde création passe : '.$fw);
			$this->assertEquals(self::LOCK_WAIT_TIMEOUT, $this->lockConcurrently($eWebhook), 'tant que la seconde création n\'est pas validée, une autre connexion ne peut pas compter les abonnements de la structure');

		Webhook::model()->rollBack();

		$this->assertEquals(NULL, $this->lockConcurrently($eWebhook), 'la transaction annulée, le verrou est rendu');
		$this->assertEquals(1, Webhook::model()->whereReference(self::REFERENCE)->count(), 'et la seconde création annulée avec elle');

	}

	/**
	 * Le code d'erreur MySQL que rencontre une connexion neuve qui veut écrire l'abonnement déjà validé, ou
	 * NULL si elle y parvient. L'écriture ne change rien à la ligne, elle n'en demande que le verrou.
	 * L'insertion de la seconde création ne tient pas cette ligne : seule la lecture sous verrou d'`issue()`
	 * la retient.
	 */
	private function lockConcurrently(Webhook $e): ?int {

		$mWebhook = Webhook::model();

		$database = new \Database('api');
		$database->exec('SET SESSION innodb_lock_wait_timeout = 1');

		try {

			$database->exec('UPDATE `'.$mWebhook->getDatabase().'`.`'.$mWebhook->getTable().'` SET status = status WHERE id = '.(int)$e['id']);

			return NULL;

		} catch(\Exception $exception) {

			if(str_contains($exception->getMessage(), 'Lock wait timeout exceeded') === FALSE) {
				throw $exception;
			}

			return self::LOCK_WAIT_TIMEOUT;

		}

	}

}
?>
