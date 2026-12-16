<?php
new Page()
	// Monte le décor des tests sur les identifiants de StructureSetting::FIXTURE_STRUCTURES, ou dit
	// ce qui le sépare de sa déclaration dans FixtureLib::DECOR.
	//
	//   php framework/lime.php -e dev structure/fixture
	//   … write=1 pour écrire ce qui manque, puis relire
	//
	// Outil permanent : il se rejoue à chaque changement du décor, en dev comme en production.
	// Hors de page/configure/ pour être publié : l'archive SQL de la copie publique porte le décor, et une
	// installation tirée de cette copie le remet au niveau du code par ce script après une mise à jour.
	//
	// En ->cli() et jamais en ->get() : un ->get() s'exécute sur une requête HTTP sans
	// authentification, et celui-ci crée des structures et des comptes.
	->cli('index', function($data) {

		if(GET('write') === '1') {
			echo 'ecritures='.\structure\FixtureLib::apply()."\n";
		}

		$gaps = \structure\FixtureLib::check();

		foreach($gaps as $gap) {
			echo $gap."\n";
		}

		if($gaps === []) {
			echo "DEJA JOUEE\n";
		} else if(GET('write') === '1') {
			throw new Exception(count($gaps).' écart(s) que ce script ne redresse pas : voir base/structure/CLAUDE.md.');
		} else {
			echo "A JOUER\n";
		}

	});
?>
