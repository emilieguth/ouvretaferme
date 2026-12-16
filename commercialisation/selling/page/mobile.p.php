<?php
/**
 * L'adresse de retour de la connexion de la caisse mobile, revendiquée pour l'application sur chaque domaine
 * (`commercialisation/selling/page/wellKnown.p.php`) : iOS et Android l'ouvrent dans l'appli, qui lit le code dans
 * l'adresse. Le navigateur n'arrive ici que sur un téléphone où l'appli manque, et la page le dit.
 *
 * Le code d'autorisation reste dans l'adresse, donc au journal d'accès : il ne vaut qu'une minute, une seule fois et
 * avec le secret PKCE de l'appli qui l'a demandé. La page ne le recopie nulle part, ni dans son HTML ni dans l'en-tête
 * `Referer` d'un lien qu'on suivrait depuis elle.
 */
new Page()
	->get('/caisse-mobile/oauth', function($data) {

		header('Referrer-Policy: no-referrer');

		throw new ViewAction($data);

	});
?>
