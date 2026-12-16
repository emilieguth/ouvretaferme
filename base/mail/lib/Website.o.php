<?php
namespace mail;

class WebsiteObserverLib {

	public static function buildNewsletter(\structure\Structure $eStructure, array $input): Contact {

		$eContact = new Contact([
			'structure' => $eStructure
		]);
		$eContact->build(['email'], $input, new \PropertyList('create'));

		return $eContact;

	}

	public static function registerNewsletter(Contact $eContact): void {
		ContactLib::registerNewsletter($eContact);
	}

	/**
	 * Le contact créé pour le visiteur qui écrit depuis le site naît désactivé : écrire à une
	 * structure n'est pas s'inscrire à ses e-mails.
	 */
	public static function sendingToVisitor(SendLib $libSend): void {

		$libSend->setAutoCreateCallback(function(Contact $eContact) {
			$eContact['active'] = FALSE;
		});

	}

}
?>
