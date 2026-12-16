<?php
namespace amap;

class AmapSetting extends \Settings {

	/**
	 * Les structures de la bêta des AMAP : en production et en démo, leurs membres créent une AMAP, et
	 * les tutoriels leur montrent l'AMAP en bêta (`StructureObserverLib::getFeatures()`).
	 */
	#[\ClosedSource]
	const array BETA_STRUCTURES = [];

	/**
	 * Les comptes candidats de la bêta des AMAP : en production et en démo, ils créent une AMAP sans être
	 * membres d'une structure de `BETA_STRUCTURES`. Ils n'ouvrent rien aux tutoriels, qui se lisent par
	 * structure.
	 */
	#[\ClosedSource]
	const array BETA_USERS = [];

	/**
	 * Le drapeau qui ouvre la création d'une AMAP et sa documentation : en dev à tous, en production et
	 * en démo aux membres des structures de `BETA_STRUCTURES` et aux comptes de `BETA_USERS`. Il se lit
	 * sur un utilisateur et non sur une structure, parce que ni « Mon compte », d'où l'on crée une AMAP,
	 * ni la documentation n'ont de structure en contexte.
	 *
	 * La création demande en plus qu'une structure se crée sur place (`\structure\StructureLib::isAmapEnabled()`).
	 *
	 * Il ne ferme rien d'autre : une AMAP déjà créée garde tous ses écrans, et son site public reste
	 * ouvert.
	 *
	 * ⚠️ Une closure et non une constante calculée sur l'environnement : une constante se définit une
	 * fois par processus, et seule une closure laisse un test ou une recette éprouver le côté éteint,
	 * celui de tout le monde en production.
	 */
	private static \Closure $enabled;

	/**
	 * La réponse par identifiant d'utilisateur : une page de la documentation AMAP la demande deux fois,
	 * pour sa garde et pour son menu, et chaque lecture coûte une requête. Indexée par utilisateur et
	 * non un scalaire, parce qu'un même processus en sert plusieurs (tests, scripts).
	 */
	private static array $enabledByUser = [];

	public static function getEnabled(): \Closure {
		return self::$enabled;
	}

	/**
	 * Reposer la closure vide les réponses déjà lues, qui venaient de l'ancienne.
	 */
	public static function setEnabled(\Closure $enabled): void {
		self::$enabled = $enabled;
		self::$enabledByUser = [];
	}

	public static function isEnabled(\user\User $eUser): bool {

		if($eUser->empty()) {
			return (self::$enabled)($eUser);
		}

		return self::$enabledByUser[$eUser['id']] ??= (self::$enabled)($eUser);

	}

	/**
	 * Les structures que le drapeau ouvre : toutes en dev (`TRUE`), celles de la bêta en production, en démo
	 * et sur hier, aucune dans le bac à sable, dont les identifiants ne sont pas ceux de la production (décidé le
	 * 2026-11-17).
	 *
	 * L'environnement est un argument pour qu'un test lise la valeur de production, `LIME_ENV` étant
	 * fixée pour le processus.
	 */
	public static function getStructures(string $environment = LIME_ENV): bool|array {

		return match($environment) {
			ENV_DEV => TRUE,
			ENV_PROD, ENV_DEMO, ENV_YESTERDAY => self::BETA_STRUCTURES,
			ENV_SANDBOX => []
		};

	}

	/**
	 * Les comptes que le drapeau ouvre en plus des membres de ses structures, pour la même raison absents
	 * du bac à sable. Le dev n'en a pas besoin, ses structures valant `TRUE`.
	 */
	public static function getUsers(string $environment = LIME_ENV): array {

		return match($environment) {
			ENV_PROD, ENV_DEMO, ENV_YESTERDAY => self::BETA_USERS,
			ENV_DEV, ENV_SANDBOX => []
		};

	}

	/**
	 * La règle du drapeau, séparée de sa valeur : `TRUE` ouvre tout le monde, une liste de structures
	 * n'ouvre que leurs membres et les comptes de la liste d'utilisateurs. Un visiteur sans compte n'est
	 * dans aucune.
	 */
	public static function accepts(\user\User $eUser, bool|array $structures, array $users = []): bool {

		if(is_bool($structures)) {
			return $structures;
		}

		return (
			$eUser->notEmpty() and (
				in_array($eUser['id'], $users, TRUE) or
				array_any($structures, fn(int $structure): bool => \structure\MemberLib::isMember($eUser, new \structure\Structure(['id' => $structure])))
			)
		);

	}

}

AmapSetting::setEnabled(fn(\user\User $eUser): bool => AmapSetting::accepts($eUser, AmapSetting::getStructures(), AmapSetting::getUsers()));
?>
