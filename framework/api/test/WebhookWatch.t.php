<?php
namespace api;

/**
 * La veille de nuit des abonnements (`api/cron/watch`) : elle coupe ceux dont la clé ne lit plus, prévient
 * d'un échec qui dure depuis la veille et d'une clé qui expire dans trente jours, chacun une seule fois pour
 * un passage par nuit, et ne nomme un abonnement que par son hôte.
 *
 * Lancement : dev/test package=api file=WebhookWatch
 */
class WebhookWatchTest extends WebhookFixtureTest {

	const TYPE = 'api.test.watch.created';

	const TYPES = [self::TYPE];

	const NOW = '2026-12-01 06:17:00';

	const URL_OTHER = 'https://93.184.215.16/autre?jeton=secret';

	/** Les administrateurs de `REFERENCE` ; l'autre structure du décor n'en a aucun. */
	const ADMINS = ['admin@example.org', 'autre@example.org'];

	private array $mails = [];

	private ?\Closure $mailerPrevious = NULL;
	private ?\Closure $resolverPrevious = NULL;

	public function setUp(): void {

		parent::setUp();

		$this->mails = [];

		$this->mailerPrevious = ApiSetting::setMailer(function(string $to, array $format): void {
			$this->mails[] = ['to' => $to] + $format;
		});

		// Aucune méthode ne rend le résolveur en place : le test le lit pour le remettre
		$this->resolverPrevious = new \ReflectionProperty(ApiSetting::class, 'webhookAdminEmailsResolver')->getValue();

		ApiSetting::setWebhookAdminEmailsResolver(fn(int $reference): array => ($reference === self::REFERENCE) ? self::ADMINS : []);

		$this->setClock(self::NOW);

	}

	public function tearDown(): void {

		ApiSetting::setMailer($this->mailerPrevious);

		new \ReflectionProperty(ApiSetting::class, 'webhookAdminEmailsResolver')->setValue(NULL, $this->resolverPrevious);

		parent::tearDown();

	}

	private function getWebhook(Webhook $e): Webhook {

		return Webhook::model()
			->select(Webhook::getSelection())
			->whereId($e['id'])
			->get();

	}

	/**
	 * Écriture directe : le décor veut des états que seuls le temps et les essais d'envoi produisent.
	 */
	private function setWebhook(Webhook $e, array $values): void {
		Webhook::model()->whereId($e['id'])->update($values);
	}

	private function getMailText(): string {
		return json_encode($this->mails, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	public function testResolver(): void {

		$this->assertEquals(self::ADMINS, ApiSetting::getWebhookAdminEmails(self::REFERENCE), 'les adresses sont celles que rend le résolveur pour la structure');

		new \ReflectionProperty(ApiSetting::class, 'webhookAdminEmailsResolver')->setValue(NULL, NULL);

		$this->assertEquals([], ApiSetting::getWebhookAdminEmails(self::REFERENCE), 'sans résolveur, personne ne reçoit rien');

	}

	public function testDisableByToken(): void {

		$keys = [
			'valable' => $this->createKey(self::REFERENCE),
			'révoquée' => $this->createKey(self::REFERENCE),
			'expirée' => $this->createKey(self::REFERENCE),
			'supprimée' => $this->createKey(self::REFERENCE),
			'd\'une autre structure, révoquée' => $this->createKey(self::REFERENCE_OTHER),
		];

		$webhooks = [];

		foreach($keys as $name => $eAccessToken) {
			$webhooks[$name] = $this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id']], $eAccessToken['reference']);
		}

		$webhooks['révoquée, en attente'] = $this->createWebhook(Webhook::PENDING, ['token' => $keys['révoquée']['id']]);
		$webhooks['révoquée, suspendu'] = $this->createWebhook(Webhook::PAUSED, ['token' => $keys['révoquée']['id']]);
		$webhooks['révoquée, déjà coupé'] = $this->createWebhook(Webhook::DISABLED, ['token' => $keys['révoquée']['id']]);

		// Écritures directes : la clé tombe après la création de l'abonnement, que build() refuserait sous elle
		$this->setWebhook($webhooks['révoquée, déjà coupé'], ['disabledReason' => Webhook::GONE]);

		AccessToken::model()->whereId('IN', [$keys['révoquée']['id'], $keys['d\'une autre structure, révoquée']['id']])->update(['revoked' => TRUE]);
		AccessToken::model()->whereId($keys['expirée']['id'])->update(['expiryDateTime' => '2026-12-01 06:16:59']);
		AccessToken::model()->whereId($keys['supprimée']['id'])->delete();

		WebhookLib::disableByToken();

		$this->assertEquals(Webhook::ACTIVE, $this->getWebhook($webhooks['valable'])['status'], 'l\'abonnement d\'une clé valable reste actif');

		foreach(['révoquée', 'expirée', 'supprimée', 'd\'une autre structure, révoquée', 'révoquée, en attente', 'révoquée, suspendu'] as $name) {

			$eWebhook = $this->getWebhook($webhooks[$name]);

			$this->assertEquals([Webhook::DISABLED, Webhook::TOKEN], [$eWebhook['status'], $eWebhook['disabledReason']], 'l\'abonnement d\'une clé '.$name.' est coupé pour sa clé');

		}

		$this->assertEquals(Webhook::GONE, $this->getWebhook($webhooks['révoquée, déjà coupé'])['disabledReason'], 'un abonnement déjà coupé garde sa raison');

		// Cinq abonnements coupés dans la structure, deux administrateurs ; l'autre structure n'en a aucun
		$this->assertEquals(10, count($this->mails), 'chaque coupure écrit à chaque administrateur de sa structure, une fois');
		$this->assertEquals(self::ADMINS, array_values(array_unique(array_column($this->mails, 'to'))), 'et à eux seuls');
		$this->assertFalse(str_contains($this->getMailText(), '/hook'), 'sans l\'adresse entière de l\'abonnement');

		$this->mails = [];

		WebhookLib::disableByToken();

		$this->assertEquals([], $this->mails, 'un second passage ne coupe ni n\'écrit rien de plus');

	}

	public function testMailFailing(): void {

		$since = [
			'depuis 23 h 59' => '2026-11-30 06:17:01',
			'depuis un jour' => '2026-11-30 06:17:00',
			'depuis presque deux jours' => '2026-11-29 06:17:01',
			'depuis deux jours' => '2026-11-29 06:17:00',
		];

		$eAccessToken = $this->createKey(self::REFERENCE);

		foreach($since as $failingSince) {
			$this->setWebhook($this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id']]), ['failingSince' => $failingSince]);
		}

		$this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id']]);
		$this->setWebhook($this->createWebhook(Webhook::PAUSED, ['token' => $eAccessToken['id']]), ['failingSince' => '2026-11-30 06:00:00']);
		$this->setWebhook($this->createWebhook(Webhook::DISABLED, ['token' => $eAccessToken['id']]), ['failingSince' => '2026-11-30 06:00:00']);

		WebhookLib::mailFailing();

		// Deux abonnements dans la fenêtre, deux administrateurs
		$this->assertEquals(4, count($this->mails), 'seul un abonnement actif en échec depuis un à deux jours fait écrire, une fois par administrateur');

		$text = $this->getMailText();

		$this->assertTrue(str_contains($text, '93.184.215.14'), 'l\'e-mail nomme l\'hôte de l\'abonnement');
		$this->assertFalse(str_contains($text, '/hook') or str_contains($text, 'https://93.184'), 'sans son adresse entière');

	}

	public function testMailTokenExpiring(): void {

		$this->assertEquals(30, ApiSetting::WEBHOOK_TOKEN_NOTICE_DAYS, 'les dates du cas sont écrites pour trente jours');

		$eAccessToken = $this->createKey(self::REFERENCE, ['name' => 'zzTest clé qui expire', 'expiryDateTime' => '2026-12-31 06:17:00']);

		$this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id']]);
		$this->createWebhook(Webhook::PENDING, ['token' => $eAccessToken['id']]);
		$this->createWebhook(Webhook::DISABLED, ['token' => $eAccessToken['id']]);

		$eWebhookOther = $this->createWebhook(Webhook::PAUSED, ['token' => $eAccessToken['id']]);

		// Écriture directe : une adresse dont le chemin et les paramètres portent un secret
		$this->setWebhook($eWebhookOther, ['url' => self::URL_OTHER]);

		// Écriture directe : aucun geste du produit ne range un abonnement sous une autre structure que sa clé
		$this->setWebhook($this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessToken['id']]), ['url' => 'https://93.184.215.17/hook', 'reference' => self::REFERENCE_OTHER]);

		$silent = [
			'qui expire dans trente jours et une seconde' => ['expiryDateTime' => '2026-12-31 06:17:01'],
			'qui expire dans vingt-neuf jours' => ['expiryDateTime' => '2026-12-30 06:17:00'],
			'révoquée' => ['expiryDateTime' => '2026-12-31 06:00:00', 'revoked' => TRUE],
		];

		foreach($silent as $values) {

			$eAccessTokenSilent = $this->createKey(self::REFERENCE);

			$this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessTokenSilent['id']]);

			// Écriture directe : la clé change après la création de l'abonnement, que build() refuserait sous une clé révoquée
			AccessToken::model()->whereId($eAccessTokenSilent['id'])->update($values);

		}

		// Écriture directe : une clé sans nom, que l'écran des clés ne crée pas mais que la colonne admet
		$eAccessTokenUnnamed = $this->createKey(self::REFERENCE);
		$this->setWebhook($this->createWebhook(Webhook::ACTIVE, ['token' => $eAccessTokenUnnamed['id']]), ['url' => 'https://93.184.215.18/hook']);
		AccessToken::model()->whereId($eAccessTokenUnnamed['id'])->update(['name' => NULL, 'expiryDateTime' => '2026-12-31 06:00:00']);

		// Une clé qui expire dans la fenêtre et qu'aucun abonnement n'emploie
		$this->createKey(self::REFERENCE, ['expiryDateTime' => '2026-12-31 06:00:00']);

		WebhookLib::mailTokenExpiring();

		$this->assertEquals(array_merge(self::ADMINS, self::ADMINS), array_column($this->mails, 'to'), 'une clé qui expire dans vingt-neuf à trente jours fait écrire une fois à chaque administrateur, pour tous ses abonnements');
		$this->assertTrue(str_contains($this->mails[2]['content'] ?? '', '93.184.215.18'), 'une clé sans nom est désignée par l\'hôte de son abonnement');

		$text = $this->getMailText();
		$content = $this->mails[0]['content'] ?? '';

		$this->assertTrue(str_contains($text, 'zzTest clé qui expire'), 'l\'e-mail nomme la clé');
		$this->assertEquals(1, substr_count($content, '93.184.215.14'), 'l\'hôte de ses abonnements vivants, une fois');
		$this->assertTrue(str_contains($content, '93.184.215.16'), 'et celui de l\'abonnement suspendu');
		$this->assertFalse(str_contains($text, '93.184.215.17'), 'sans l\'hôte d\'un abonnement rangé sous une autre structure que la clé');
		$this->assertFalse(str_contains($text, '/hook') or str_contains($text, '/autre') or str_contains($text, 'jeton=secret'), 'sans chemin ni paramètre d\'aucune adresse');

	}

}
?>
