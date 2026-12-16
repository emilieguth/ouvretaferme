<?php
namespace amap;

/**
 * L'e-mail qui prévient un candidat à l'essai de l'outil AMAP que la création de son AMAP lui est
 * ouverte. Il part une fois, par `amap/configure/betaOpening`, aux comptes de `AmapSetting::BETA_USERS`.
 */
class BetaUi {

	/** L'adresse de réponse de l'e-mail, qui part de `MailSetting::EMAIL_FROM`, sans boite de réception. */
	const CONTACT = 'contact@ouvretaferme.org';

	/**
	 * Le nom d'AMAP vient de la candidature : un compte ouvert sans candidature reçoit le même e-mail,
	 * sans le nom.
	 */
	public static function getOpeningMail(\user\User $eUser, ?string $amapName): array {

		$content = '<p>'.s("Bonjour {value},", encode($eUser['firstName'])).'</p>';

		if($amapName !== NULL) {
			$content .= '<p>'.s("Vous avez proposé {value} pour l'essai de l'outil AMAP de Ouvretaferme. La création d'une AMAP est maintenant ouverte sur votre compte.", '<b>'.encode($amapName).'</b>').'</p>';
		} else {
			$content .= '<p>'.s("Vous avez proposé votre AMAP pour l'essai de l'outil AMAP de Ouvretaferme. La création d'une AMAP est maintenant ouverte sur votre compte.").'</p>';
		}

		$content .= '<p>'.s("Connectez-vous avec l'adresse qui reçoit cet e-mail, puis suivez le bouton ci-dessous.").'</p>';

		$contentAfter = '<p>'.s("Cette fonctionnalité est en phase de test. Participer à cette version bêta, c'est contribuer activement à son amélioration sur le serveur Discord de Ouvretaferme, dont vous trouverez le lien en bas de page sur www.ouvretaferme.org. Merci par avance.").'</p>';
		$contentAfter .= '<p>'.s("Si vous ne voyez pas les salons AMAP, répondez à cet e-mail.").'</p>';

		return \main\MailSoftwareUi::format(
			s("Vous pouvez créer votre AMAP sur Ouvretaferme"),
			$content,
			buttonLabel: s("Créer mon AMAP"),
			buttonUrl: \Lime::getUrl().'/demarrer/amap',
			contentAfter: $contentAfter,
			// Le pied dit que l'adresse d'envoi ne reçoit pas de réponse, alors que cet e-mail demande d'y répondre : la
			// réponse va à CONTACT, posée en adresse de réponse par le script.
			footer: FALSE
		);

	}

}
?>
