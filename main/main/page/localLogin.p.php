<?php
new Page()
	// Dit le compte par lequel se connecter à l'installation (\main\LocalLoginLib), et lui tire un mot de passe.
	//
	//   php framework/lime.php -e dev main/localLogin
	//   … write=1 pour tirer le mot de passe d'un compte qui porte encore celui de l'archive, et l'afficher
	//   … write=1 new=1 pour en tirer un autre
	//
	// docker/install.sh le joue à chaque installation. Outil permanent, hors de page/configure/ pour être publié
	// avec install.sh. Refusé hors du dev : il écrit un mot de passe et l'imprime en clair.
	->cli('index', function($data) {

		if(LIME_ENV !== ENV_DEV) {
			throw new Exception('main/localLogin ne pose le mot de passe que d\'une installation de dev.');
		}

		$eUserAuth = \main\LocalLoginLib::getAuth();

		// Sans échec : install.sh tourne aussi sur une base de dev qui ne vient pas de l'archive, et la relance de
		// l'installation n'a pas à s'arrêter sur un compte que cette base ne porte pas.
		if($eUserAuth->empty()) {
			echo "Cette base ne vient pas de l'archive de la copie publique, et ce script n'y pose aucun mot de passe.\n";
			return;
		}

		echo 'Identifiant : '.$eUserAuth['login']."\n";

		if(
			GET('write') === '1' and
			(GET('new') === '1' or \main\LocalLoginLib::hasArchivePassword($eUserAuth))
		) {
			echo 'Mot de passe : '.\main\LocalLoginLib::draw($eUserAuth)."\n";
		} else if(\main\LocalLoginLib::hasArchivePassword($eUserAuth)) {
			echo "Mot de passe : celui de l'archive, que write=1 remplace par un mot de passe propre à l'installation\n";
		} else {
			echo "Mot de passe : celui que ce script a tiré au premier passage\n";
		}

	});
?>
