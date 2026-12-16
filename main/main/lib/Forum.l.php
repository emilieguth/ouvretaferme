<?php
namespace main;

/**
 * Ce que le code publié lit de la communauté, que l'export public retire (`StructureSetting::hasForumPackage()`) :
 * sans elle, la communauté est fermée à tous, et rien ne la nomme.
 */
class ForumLib {

	use \Notifiable;

	/**
	 * La communauté ouverte au compte passé, et non au compte connecté : le profil d'une ferme se construit pour qui
	 * l'enregistre (`\structure\StructureLib::getPropertiesProfile()`).
	 */
	public static function isOpen(\user\User $eUser): bool {

		return (
			\structure\StructureSetting::hasForumPackage() and
			(MainSetting::$forumOpen)($eUser)
		);

	}

	/**
	 * La communauté ouverte au compte se promeut hors de ses pages (`MainSetting::$forumPromoted`) : l'accueil, le
	 * parcours de création d'une structure, sa page d'arrivée et les fonctionnalités ne la nomment qu'alors.
	 */
	public static function isPromoted(\user\User $eUser): bool {

		return (
			MainSetting::$forumPromoted and
			self::isOpen($eUser)
		);

	}

	/**
	 * La réponse de la communauté, que la closure de `MainSetting::$forumOpen` lit hors des tests.
	 */
	public static function isOpenByForum(\user\User $eUser): bool {
		return self::notify('isForumOpen', $eUser)[0];
	}

	/**
	 * Ce que la partie communauté de l'accueil montre au compte, les derniers instantanés et les derniers sujets, les
	 * siens et les gestes qu'il peut y faire, que `ForumUi::getHome()` rend. `NULL` quand la communauté ne se promeut pas
	 * au compte (`isPromoted()`) : l'accueil reste alors celui qui n'a pas de partie communauté.
	 */
	public static function getHome(\user\User $eUser): ?array {

		if(self::isPromoted($eUser) === FALSE) {
			return NULL;
		}

		return self::notify('getForumHome', $eUser)[0];

	}

	/**
	 * Les `$number` dernières annonces du salon des nouveautés de Ouvretaferme que le compte lit, pour l'accueil :
	 * `['url' => adresse du salon, 'news' => [['id', 'title', 'url', 'publishedAt', 'image'], …]]`, `image` en `['type' => type de média, 'hash', 'version']` ou `NULL`, dont la vue fait l'adresse. `NULL` quand la communauté
	 * lui est fermée, qu'aucun salon ne tient le rôle ou qu'il n'y lit rien : l'accueil garde alors le blog. Les annonces
	 * se lisent sans promotion (`isPromoted()`), comme le blog qu'elles remplacent (décidé le 2026-12-14).
	 */
	public static function getNews(\user\User $eUser, int $number): ?array {

		if(self::isOpen($eUser) === FALSE) {
			return NULL;
		}

		return self::notify('getForumNews', $number, $eUser)[0];

	}

	/**
	 * Les contrôles que la communauté pose autour de ses fichiers de test (`\dev\TestLib::addFileCheck()`), en
	 * `[packages, closure]` : aucun sans elle.
	 */
	public static function getTestFileChecks(): array {
		return self::notify('getForumTestFileChecks');
	}

}
?>
