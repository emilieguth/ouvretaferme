<?php
namespace design;

class DesignLib {

	/**
	 * Le design system se lit par les super-administrateurs et les comptes de `UserSetting::DESIGN_USERS`, et par
	 * tous en dev, où l'équipe s'en sert pour écrire et recetter les écrans. La communauté en lit les composants dans
	 * Construire (`/communaute/construire/design`). Au bac à sable, seuls les super-administrateurs : ses identifiants
	 * sont les siens, et un compte de la liste n'y désigne pas la même personne. `$super` vient de
	 * `ConnectionLib::isSuper()`, qui lit la session et pas seulement le compte, la liste se reçoit en argument parce
	 * que l'export la vide dans la copie publique, et l'environnement pour qu'un test, qui tourne en dev, éprouve le
	 * côté fermé.
	 */
	public static function canRead(string $env, \user\User $eUser, bool $super, array $users = \user\UserSetting::DESIGN_USERS): bool {

		if($env === ENV_DEV) {
			return TRUE;
		}

		// Le compte vide d'un visiteur écarté d'abord : il n'a pas d'identifiant à lire.
		if($eUser->empty()) {
			return FALSE;
		}

		if($super) {
			return TRUE;
		}

		return ($env !== ENV_SANDBOX and in_array($eUser['id'], $users, TRUE));

	}

	/**
	 * Liste les identifiants des <symbol> d'un sprite SVG, triés par ordre alphabétique
	 */
	public static function getSvgSymbols(string $package, string $file): array {

		$path = \Package::getPath($package).'/static/image/'.$file;

		if(is_file($path) === FALSE) {
			return [];
		}

		preg_match_all('/<symbol[^>]+id="([^"]+)"/', file_get_contents($path), $matches);

		$symbols = array_unique($matches[1]);

		sort($symbols);

		return $symbols;

	}

	/**
	 * Liste les fichiers SVG d'un dossier d'images, triés par ordre alphabétique
	 */
	public static function getSvgFiles(string $package, string $folder): array {

		$path = \Package::getPath($package).'/static/image/'.$folder;

		if(is_dir($path) === FALSE) {
			return [];
		}

		$files = array_map(fn($file) => basename($file, '.svg'), glob($path.'/*.svg'));

		sort($files);

		return $files;

	}

}
?>
