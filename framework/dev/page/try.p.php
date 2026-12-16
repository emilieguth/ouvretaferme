<?php
/**
 * L'essai d'une modification avant de la proposer (`dev\TryLib`).
 *
 *   php framework/lime.php -e dev dev/try
 *   php framework/lime.php -e dev dev/try base=upstream/main
 *
 * La dernière ligne dit `ESSAI VERT` et sort en 0, ou `ESSAI ROUGE : <n> refus` et sort en 1. Un argument
 * refusé ou un dépôt que git ne lit pas sortent en 2.
 */
new Page(function() {

	// Les étapes écrivent dans la base de dev (tests atteints) et lisent la configuration de l'installation.
	if(LIME_ENV !== ENV_DEV) {
		echo 'Error: dev/try ne se lance qu\'en dev'."\n";
		exit(2);
	}

})
	->cli('index', function($data) {

		$code = \dev\TryLib::run(GET('base', 'string', \dev\SentinelLib::getUpstream()));

		if($code === 2) {
			exit(2);
		}

		if($code === 1) {
			$action = new VoidAction();
			$action->setExitCode(1);
			throw $action;
		}

	})
	/**
	 * Le contrôle des appels de dev/try, dans un processus à lui : il charge des fichiers de l'arbre par
	 * `require_once`, et une erreur fatale ici n'emporte pas l'essai. Entrée et sortie sont des fichiers
	 * du dossier temporaire de dev/try (`TestCloneLib`).
	 */
	->cli('calls', function($data) {

		$input = GET('input');
		$output = GET('output');

		if(\dev\TestCloneLib::isExchangeFile($input) === FALSE or \dev\TestCloneLib::isExchangeFile($output) === FALSE or is_file($input) === FALSE or file_exists($output)) {
			echo 'Error: input= et output= nomment des fichiers du dossier temporaire de dev/try, le second encore à écrire'."\n";
			exit(2);
		}

		$entry = json_decode((string)file_get_contents($input), TRUE);

		if(is_array($entry['lignes'] ?? NULL) === FALSE) {
			echo 'Error: input= ne porte pas de lignes à lire'."\n";
			exit(2);
		}

		// Les chemins des lignes sont relatifs à la racine du dépôt.
		chdir(LIME_DIRECTORY);

		file_put_contents($output, json_encode(\dev\CallLib::run($entry['lignes']), JSON_UNESCAPED_UNICODE));

	})
	->cli('help', function($data) {

		echo 'php framework/lime.php -e dev dev/try [base=<référence>]'."\n\n";
		echo 'Essaie l\'arbre de travail, non commité compris, face à son point de départ sur l\'amont :'."\n";
		echo 'php -l, appels absents, sentinelles bornées au diff, tests atteints, modules à blanc, puis'."\n";
		echo 'un rejeu sur l\'amont des rouges.'."\n\n";
		echo '	base=<référence>'."\n";
		echo '		L\'amont, '.\dev\SentinelLib::getUpstream().' par défaut. Lu tel que ce dépôt le connaît, sans fetch.'."\n\n";
		echo \dev\TryLib::GAPS."\n";

	});
?>
