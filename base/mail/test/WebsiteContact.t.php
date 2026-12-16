<?php
namespace mail;

/**
 * Le visiteur qui écrit à une structure depuis son site ne devient pas un contact à qui elle peut
 * envoyer ses e-mails : `website\ContactLib::create()` émet `sendingToVisitor`, et mail répond en
 * faisant naître désactivé le contact que son envoi crée.
 *
 * L'envoi est un double qui garde le rappel au lieu de remettre l'e-mail. Aucune écriture en base.
 *
 * Lancement : dev/test package=mail file=WebsiteContact
 */
class WebsiteContactTest extends \Test {

	public function testVisitorContactIsBornInactive(): void {

		$observers = \Package::getObservers();

		$this->assertEquals(['mail'], $observers['lib']['website']['sendingToVisitor'], 'mail répond à l\'envoi au visiteur');

		$libSend = new class extends SendLib {

			public function getAutoCreateCallback(): ?\Closure {
				return $this->autoCreateCallback;
			}

		};

		WebsiteObserverLib::sendingToVisitor($libSend);

		$eContact = new Contact(['email' => 'zzvisitor@example.org']);

		$callback = $libSend->getAutoCreateCallback();
		$callback($eContact);

		$this->assertFalse($eContact['active'], 'le contact créé pour lui naît désactivé');

	}

}
?>
