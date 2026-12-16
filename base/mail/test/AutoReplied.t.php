<?php
namespace mail;

/**
 * Un e-mail qui répond tout seul à un autre porte `Auto-Submitted: auto-replied` (RFC 3834), pour qu'aucun
 * répondeur en face ne lui réponde à son tour, et le drapeau ne survit pas à son envoi. L'en-tête que chaque
 * fournisseur en tire est éprouvé dans son package (`connector/<service>/test/Message.t.php`). Aucune écriture
 * en base, aucun envoi : la remise est remplacée par un double qui la compte.
 *
 * Lancement : dev/test package=mail file=AutoReplied
 */
class AutoRepliedTest extends \Test {

	const EMAIL = 'zzmail@example.org';

	public function testTheFlagDoesNotOutliveItsSend(): void {

		$devSendOnly = MailSetting::$devSendOnly;
		MailSetting::$devSendOnly = [self::EMAIL];

		$libSend = new class extends SendLib {

			public array $delivered = [];

			protected function deliver(): void {
				$this->delivered[] = $this->autoReplied;
			}

		};

		$libSend
			->setTo(self::EMAIL)
			->setContent('Réponse', 'Corps')
			->setAutoReplied()
			->send();

		$libSend
			->setTo(self::EMAIL)
			->setContent('Sujet', 'Corps')
			->send();

		MailSetting::$devSendOnly = $devSendOnly;

		$this->assertEquals([TRUE, FALSE], $libSend->delivered, 'le second envoi du même objet ne part pas comme une réponse automatique');

	}

}
?>
