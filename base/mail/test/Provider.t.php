<?php
namespace mail;

/**
 * Le registre des fournisseurs (`ProviderLib`) : `base/mail` ne nomme aucun fournisseur, chacun se déclare par
 * un observateur de son package.
 *
 * Ce qui s'y prouve :
 *
 * 1. un fournisseur déclaré deux fois est refusé, comme un fournisseur que `mailEmail.provider` ne peut pas
 *    enregistrer ;
 * 2. un e-mail neuf prend un fournisseur tiré parmi les connecteurs de `MailSetting::$activeProviders` que
 *    l'installation déclare, SMTP n'entrant jamais au tirage, et SMTP quand elle n'en déclare aucun ;
 * 3. SMTP n'est déclaré que lorsque `MailSetting::$smtp` est posé, et un connecteur qui le déclare aussi est
 *    refusé ;
 * 4. sur une installation qui ne déclare aucun fournisseur, un e-mail neuf (enregistré en SMTP) et un e-mail
 *    Brevo déjà en attente passent en `Email::ERROR_PROVIDER`, jamais en `Email::SENT`, et chacun laisse une
 *    alerte : un fournisseur absent lève sous un code autre que 400, que `SendLib::doSend()` ne tait pas. Rien
 *    ne part par la fonction mail() de PHP (décidé le 2026-11-24).
 *
 * Le registre vidé l'est par réflexion, le temps du test, et remis à son chargement par tearDown(), avec
 * `MailSetting::$smtp` : aucun fournisseur n'est appelé. Les e-mails s'écrivent dans une transaction annulée par tearDown().
 *
 * Lancement : dev/test package=mail file=Provider
 */
class ProviderTest extends \dev\TransactionTest {

	const EMAIL = 'zzfournisseur@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return Email::model();
	}

	private ?array $smtp = NULL;

	public function setUp(): void {

		parent::setUp();

		$this->smtp = MailSetting::$smtp;

	}

	public function tearDown(): void {

		MailSetting::$smtp = $this->smtp;
		new \ReflectionProperty(ProviderLib::class, 'providers')->setValue(NULL, NULL);

		parent::tearDown();

	}

	public function testAProviderDeclaredTwiceIsRefused(): void {

		$send = fn(Email $eEmail) => NULL;

		$this->assertEquals([Email::BREVO, Email::MAILJET], array_keys(ProviderLib::check([[Email::BREVO => $send], [Email::MAILJET => $send]])));

		try {
			ProviderLib::check([[Email::BREVO => $send], [Email::BREVO => $send]]);
			$this->assertFail('un fournisseur déclaré deux fois doit lever');
		} catch(\Exception $e) {
			$this->assertException($e, 'Mail provider \'brevo\' is declared twice');
		}

		try {
			ProviderLib::check([['postmark' => $send]]);
			$this->assertFail('un fournisseur que mailEmail.provider ne peut pas enregistrer doit lever');
		} catch(\Exception $e) {
			$this->assertException($e, 'Mail provider \'postmark\' is not a value of mailEmail.provider');
		}

	}

	public function testSmtpIsDeclaredOnlyWhenSet(): void {

		MailSetting::$smtp = NULL;
		$this->resetRegistry();

		$this->assertFalse(array_key_exists(Email::SMTP, ProviderLib::getProviders()), 'sans serveur SMTP posé, SMTP n\'est pas déclaré');

		MailSetting::$smtp = ['host' => 'smtp.example.org', 'port' => 587, 'encryption' => SmtpLib::STARTTLS];
		$this->resetRegistry();

		$this->assertTrue(array_key_exists(Email::SMTP, ProviderLib::getProviders()), 'avec un serveur SMTP posé, SMTP est déclaré');

		$send = fn(Email $eEmail) => NULL;

		try {
			ProviderLib::check([[Email::SMTP => $send], [Email::SMTP => $send]]);
			$this->assertFail('un connecteur qui déclare aussi SMTP doit lever');
		} catch(\Exception $e) {
			$this->assertException($e, 'Mail provider \'smtp\' is declared twice');
		}

	}

	public function testTheDefaultActiveProvidersEndWithSmtp(): void {

		$this->assertEquals([Email::BREVO, Email::SMTP], new \ReflectionProperty(MailSetting::class, 'activeProviders')->getDefaultValue());

	}

	public function testTheProviderIsDrawnAmongDeclaredActiveProviders(): void {

		$send = fn(Email $eEmail) => NULL;
		$keep = fn(array $list) => $list;
		$reverse = fn(array $list) => array_reverse($list);

		$this->assertEquals(Email::MAILJET, ProviderLib::choose([Email::MAILJET, Email::BREVO], [Email::BREVO => $send, Email::MAILJET => $send], $keep), 'le premier du tirage');
		$this->assertEquals(Email::BREVO, ProviderLib::choose([Email::MAILJET, Email::BREVO], [Email::BREVO => $send, Email::MAILJET => $send], $reverse), 'le premier du tirage');
		$this->assertEquals(Email::BREVO, ProviderLib::choose([Email::MAILJET, Email::BREVO], [Email::BREVO => $send], $keep), 'un fournisseur actif non déclaré n\'est pas tiré');
		$this->assertEquals(Email::BREVO, ProviderLib::choose([Email::BREVO, Email::MAILJET], [Email::BREVO => $send], $reverse), 'un fournisseur actif non déclaré n\'est pas tiré');
		$this->assertEquals(Email::SMTP, ProviderLib::choose([Email::MAILJET, Email::BREVO], [], $reverse), 'sans fournisseur actif déclaré, l\'e-mail part par SMTP');
		$this->assertEquals(Email::SMTP, ProviderLib::choose([Email::BREVO], [Email::SMTP => $send], $keep), 'un SMTP déclaré hors des fournisseurs actifs prend l\'e-mail');
		$this->assertEquals(Email::BREVO, ProviderLib::choose([Email::SMTP, Email::BREVO], [Email::BREVO => $send, Email::SMTP => $send], $keep), 'SMTP n\'entre pas au tirage d\'un connecteur déclaré');
		$this->assertEquals(Email::BREVO, ProviderLib::choose([Email::BREVO, Email::SMTP], [Email::BREVO => $send, Email::SMTP => $send], $reverse), 'SMTP n\'entre pas au tirage d\'un connecteur déclaré');

		$drawnAmongBoth = [];
		$drawnAmongBrevo = [];

		for($i = 0; $i < 50; $i++) {
			$drawnAmongBoth[] = ProviderLib::choose([Email::BREVO, Email::MAILJET], [Email::BREVO => $send, Email::MAILJET => $send]);
			$drawnAmongBrevo[] = ProviderLib::choose([Email::MAILJET, Email::BREVO], [Email::BREVO => $send]);
		}

		$this->assertEquals([], array_diff($drawnAmongBoth, [Email::BREVO, Email::MAILJET]), 'le tirage par défaut reste parmi les fournisseurs déclarés');
		$this->assertEquals([Email::BREVO], array_values(array_unique($drawnAmongBrevo)), 'le tirage par défaut ne prend jamais un fournisseur non déclaré');

		// shuffle() tire de la graine de mt_rand() : fixée, la suite des tirages est la même à chaque lancement
		mt_srand(2026);

		$drawnSeeded = [];

		for($i = 0; $i < 20; $i++) {
			$drawnSeeded[] = ProviderLib::choose([Email::BREVO, Email::MAILJET], [Email::BREVO => $send, Email::MAILJET => $send]);
		}

		mt_srand();

		$this->assertEquals(2, count(array_unique($drawnSeeded)), 'le tirage par défaut mélange les fournisseurs déclarés');

	}

	public function testAnUndeclaredProviderThrowsAnAlert(): void {

		$this->emptyRegistry();

		try {
			ProviderLib::send(new Email(['provider' => Email::BREVO]));
			$this->assertFail('un fournisseur non déclaré doit lever');
		} catch(\Exception $e) {
			$this->assertException($e, 'No mail provider \'brevo\' declared');
			$this->assertTrue($e->getCode() !== 400, 'un code 400 serait tu par SendLib::doSend()');
		}

	}

	public function testANewEmailWithoutProviderIsInError(): void {

		$this->emptyRegistry();

		$libSend = new ProviderAiSendLib();

		$traces = $this->getTraces(fn() => $libSend
			->setTo(self::EMAIL)
			->setContent('Sujet', 'Corps')
			->send());

		$eEmail = $this->getEmail($libSend->getRecorded());

		$this->assertEquals([Email::SMTP, Email::ERROR_PROVIDER], [$eEmail['provider'], $eEmail['status']]);
		$this->assertEquals(['smtp mail error with mail #'.$eEmail['id'].' (No mail provider \'smtp\' declared)'], $traces, 'l\'e-mail perdu laisse une alerte');

	}

	public function testAWaitingEmailWithoutProviderIsInError(): void {

		$libSend = new ProviderAiSendLib(deliver: FALSE);
		$libSend
			->setTo(self::EMAIL)
			->setContent('Sujet', 'Corps')
			->send();

		// Sans `build()` : le fournisseur se tire à l'enregistrement, parmi ceux que l'installation déclare, et une copie
		// sans connecteur n'en tire aucun. Le cas pose celui d'un e-mail enregistré avant que Brevo cesse d'être déclaré.
		Email::model()->update($libSend->getRecorded(), ['provider' => Email::BREVO]);

		$eEmail = $this->getEmail($libSend->getRecorded());

		$this->assertEquals([Email::BREVO, Email::WAITING], [$eEmail['provider'], $eEmail['status']], 'un e-mail Brevo en attente');

		$this->emptyRegistry();

		$traces = $this->getTraces(fn() => new \ReflectionMethod(SendLib::class, 'doSend')->invoke(NULL, $eEmail));

		$this->assertEquals(Email::ERROR_PROVIDER, $this->getEmail($eEmail)['status']);
		$this->assertEquals(1, count($traces), 'l\'e-mail perdu laisse une alerte');

	}

	private function emptyRegistry(): void {
		new \ReflectionProperty(ProviderLib::class, 'providers')->setValue(NULL, []);
	}

	private function resetRegistry(): void {
		new \ReflectionProperty(ProviderLib::class, 'providers')->setValue(NULL, NULL);
	}

	private function getEmail(Email $eEmail): Email {

		return Email::model()
			->select(Email::getSelection())
			->whereId($eEmail['id'])
			->get();

	}

	/** Les traces que `trigger_error()` laisse pendant `$run`, que personne ne lit à l'écran. */
	private function getTraces(\Closure $run): array {

		$traces = [];

		set_error_handler(function(int $level, string $message) use (&$traces): bool {
			$traces[] = $message;
			return TRUE;
		});

		try {
			$run();
		} finally {
			restore_error_handler();
		}

		return $traces;

	}

}

/**
 * Un envoi dont seule l'adresse du test part en dev. Il enregistre l'e-mail et, sauf `deliver: FALSE`, le remet
 * aussitôt comme la dev le fait (`SendLib::deliver()`).
 */
class ProviderAiSendLib extends SendLib {

	private Email $eEmailRecorded;

	public function __construct(private bool $deliver = TRUE) {
		parent::__construct();
		$this->eEmailRecorded = new Email();
	}

	public function getRecorded(): Email {
		return $this->eEmailRecorded;
	}

	protected static function getDevSendOnly(): array {
		return [ProviderTest::EMAIL];
	}

	protected function record(): Email {
		return $this->eEmailRecorded = parent::record();
	}

	protected function deliver(): void {

		if($this->deliver) {
			parent::deliver();
		} else {
			$this->record();
		}

	}

}
?>
