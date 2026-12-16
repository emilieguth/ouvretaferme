<?php
namespace mail;

/**
 * L'envoi de base/mail garde ses propres réglages : en dev, c'est `MailSetting::$devSendOnly` qui dit
 * à qui un e-mail part, et non `\main\MainSetting::$emailDevSendOnly`, celle de \main\MailLib dont la classe d'envoi hérite pourtant.
 *
 * La remise est remplacée par un double qui la compte : rien n'est enregistré ni envoyé. Les deux
 * listes sont remises en place par tearDown(). Aucune écriture en base.
 *
 * Lancement : dev/test package=mail file=Send
 */
class SendTest extends \Test {

	const EMAIL = 'zzmail@example.org';

	private array $devSendOnlyInitial = [];

	private array $devSendOnlyMainInitial = [];

	public function setUp(): void {
		$this->devSendOnlyInitial = MailSetting::$devSendOnly;
		$this->devSendOnlyMainInitial = \main\MainSetting::$emailDevSendOnly;
	}

	public function tearDown(): void {
		MailSetting::$devSendOnly = $this->devSendOnlyInitial;
		\main\MainSetting::$emailDevSendOnly = $this->devSendOnlyMainInitial;
	}

	/**
	 * Un envoi de base/mail dont la remise se compte au lieu d'enregistrer l'e-mail.
	 */
	protected function getSendLib(): SendLib {

		return new class extends SendLib {

			public array $delivered = [];

			protected function deliver(): void {
				$this->delivered[] = [$this->to, $this->getFrom()];
			}

		};

	}

	public function testDevReadsTheMailList(): void {

		MailSetting::$devSendOnly = [];
		\main\MainSetting::$emailDevSendOnly = [self::EMAIL];

		$libSend = $this->getSendLib();
		$libSend
			->setTo(self::EMAIL)
			->setContent('Sujet', 'Corps')
			->send();

		$this->assertEquals([], $libSend->delivered, 'une adresse hors de MailSetting::$devSendOnly ne part pas, même listée par MainSetting');

		MailSetting::$devSendOnly = [self::EMAIL];
		\main\MainSetting::$emailDevSendOnly = [];

		$libSend = $this->getSendLib();
		$libSend
			->setTo(self::EMAIL)
			->setContent('Sujet', 'Corps')
			->send();

		$this->assertEquals(1, count($libSend->delivered), 'une adresse de MailSetting::$devSendOnly part, même absente de MainSetting');
		$this->assertEquals('"'.MailSetting::$emailName.'" <'.MailSetting::EMAIL_FROM.'>', $libSend->delivered[0][1], 'sous l\'expéditeur de base/mail');

	}

}
?>
