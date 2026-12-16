<?php
namespace main;

/**
 * Le commit que porte le dépôt de cette installation, lu dans les fichiers de git.
 *
 * Aucune commande n'est lancée : la lecture sert une requête web, et un `git` exécuté depuis PHP
 * dépendrait du compte du serveur web, de son PATH et de la propriété du dépôt.
 */
class HeadLib {

	use \Notifiable;

	const BRANCH = 'refs/heads/main';
	const UPSTREAM = 'refs/remotes/origin/main';

	/**
	 * Le commit de travail et celui de l'amont tel qu'il a été tiré la dernière fois. Les deux
	 * diffèrent pendant un `git pull --rebase` et tant que l'installation porte un commit à elle :
	 * c'est l'amont qui dit alors ce qui a été tiré.
	 */
	public static function get(string $directory = LIME_DIRECTORY.'/.git'): array {

		return [
			'head' => self::getHead($directory),
			'upstream' => self::getReference($directory, self::UPSTREAM),
		];

	}

	/**
	 * Les trois lignes de la route : le commit de travail, l'amont, et le dernier déroulé de mise en production.
	 * Le commit de travail ne suffit pas à dire ce qui est en production : un déroulé en cours, en attente ou
	 * arrêté peut avoir porté le dépôt à une tête que `revenir` peut encore défaire, et seul son statut le dit.
	 * Puis une ligne par étape que le déroulé a laissée derrière lui, `retenue <fichier> <numéro>` : la tête est
	 * acquise, mais ce que cette étape écrit ne l'est pas.
	 */
	public static function getText(string $directory = LIME_DIRECTORY): string {

		$head = self::get($directory.'/.git');
		$run = self::getRun($directory);

		return
			'head '.$head['head']."\n".
			'upstream '.$head['upstream']."\n".
			'run '.($run['statut'] ?? 'aucun').' '.($run['tete'] ?? '-')."\n".
			implode('', array_map(fn(array $retained) => 'retenue '.$retained['fichier'].' '.$retained['etape']."\n", $run['retenues'] ?? []));

	}

	/**
	 * Le statut du dernier déroulé et la tête qu'il a laissée, que rend le package de mise en production là où
	 * il est installé. NULL sans lui, sans déroulé ou sur un état illisible.
	 *
	 * @return ?array{statut: string, tete: ?string, retenues: list<array{fichier: string, etape: int}>}
	 */
	public static function getRun(string $directory = LIME_DIRECTORY): ?array {
		return self::notify('getHeadRun', $directory)[0] ?? NULL;
	}

	private static function getHead(string $directory): ?string {

		if(is_file($directory.'/HEAD') === FALSE) {
			return NULL;
		}

		$head = trim(file_get_contents($directory.'/HEAD'));

		// Pendant un rebase, HEAD ne nomme plus une branche, il porte le commit lui-même.
		if(str_starts_with($head, 'ref: ') === FALSE) {
			return self::filter($head);
		}

		return self::getReference($directory, substr($head, 5));

	}

	/**
	 * Une référence vit dans son fichier, ou dans `packed-refs` une fois que git l'y a rangée.
	 */
	private static function getReference(string $directory, string $reference): ?string {

		if(is_file($directory.'/'.$reference)) {
			return self::filter(trim(file_get_contents($directory.'/'.$reference)));
		}

		if(is_file($directory.'/packed-refs') === FALSE) {
			return NULL;
		}

		foreach(file($directory.'/packed-refs', FILE_IGNORE_NEW_LINES) as $line) {

			if(str_ends_with($line, ' '.$reference)) {
				return self::filter(substr($line, 0, strpos($line, ' ')));
			}

		}

		return NULL;

	}

	private static function filter(string $commit): ?string {
		return (preg_match('/^[0-9a-f]{40}$/', $commit) === 1) ? $commit : NULL;
	}

}
?>
