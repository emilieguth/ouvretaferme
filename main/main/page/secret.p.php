<?php
new Page()
	// Dit les clés que le secret de la machine ne pose pas (\main\SecretLib), ou les y ajoute, chacune tirée au
	// hasard. N'imprime que leur nom, jamais une valeur.
	//
	//   php framework/lime.php -e dev main/secret
	//   … write=1 pour les écrire dans main/secret.c.php
	//
	// docker/install.sh le joue à chaque installation. Outil permanent, hors de page/configure/ pour être publié
	// avec install.sh. Refusé hors du dev : sur un autre serveur, une clé absente se pose à la main, sa valeur
	// étant souvent la même que celle d'une autre machine.
	->cli('index', function($data) {

		if(LIME_ENV !== ENV_DEV) {
			throw new Exception('main/secret ne complète que le secret d\'une installation de dev.');
		}

		$missing = \main\SecretLib::getMissing();

		foreach($missing as $key) {
			echo $key."\n";
		}

		if($missing === []) {
			echo "DEJA JOUEE\n";
		} else if(GET('write') === '1') {
			\main\SecretLib::complete(LIME_DIRECTORY.'/main/secret.c.php', $missing);
			echo 'ecritures='.count($missing)."\n";
		} else {
			echo "A JOUER\n";
		}

	});
?>
