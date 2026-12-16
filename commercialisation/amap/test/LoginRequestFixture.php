<?php
namespace amapFixture;

/**
 * Un hôte qui sert la connexion à l'adresse de la requête en cours, comme www la sert à `/user/log:form` quand
 * c'est elle qu'on lui demande. La page de connexion renvoie toute autre adresse vers celle de l'hôte
 * (`base/user/page/log.p.php`), et l'adresse d'une requête est une constante que le lanceur de tests fixe à la
 * sienne : sans cet observateur, aucun test n'atteint le formulaire. Le package `amapFixture` n'existe pas, et
 * n'entre donc ni dans `\Package::getList()` ni dans la production. Ce fichier est chargé par `require_once`
 * depuis `WebsiteSpace.t.php`, le lanceur ne prenant que les `.t.php`, et l'observateur n'est inscrit que le
 * temps d'un cas.
 */
class UserObserverUi {

	public static function getAccountUrl(string $page, \user\User $eUser): string {

		return match($page) {
			'login' => LIME_REQUEST_PATH,
			default => ''
		};

	}

}
?>
