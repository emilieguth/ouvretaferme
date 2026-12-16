<?php
namespace mail;

class MainObserverLib {

	public static function getSendLib(): SendLib {
		return new SendLib();
	}

	// Le formulaire de l'accueil : une installation sans infolettre n'en propose pas, et un inscrit ne la revoit pas.
	public static function hasNewsletterForm(\user\User $eUser): bool {

		return (
			MailSetting::NEWSLETTER_STRUCTURE !== NULL and
			ContactLib::hasNewsletter($eUser) === FALSE
		);

	}

}
?>
