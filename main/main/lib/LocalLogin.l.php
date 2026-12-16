<?php
namespace main;

/**
 * Le compte par lequel on se connecte à une installation tirée de la copie publique.
 *
 * L'archive SQL de la copie publique porte les comptes de la démonstration, tous sous le mot de passe de la
 * démonstration (`structure\DemoArchiveLib::checkPasswords()`), que le dépôt publie. Le décor des tests ne peut pas
 * en servir : il monte aussi en production, où un mot de passe connu du dépôt serait une porte, et le script du décor
 * refuse un compte du décor qui a un moyen de connexion (`structure\FixtureLib::USERS`). `docker/install.sh` tire donc,
 * par `main/localLogin`, un mot de passe propre à l'installation sur un administrateur de la démonstration, et l'affiche.
 */
class LocalLoginLib {

	/**
	 * L'authentification du premier administrateur de la démonstration, par identifiant de compte, parmi ceux dont
	 * l'identifiant de connexion est l'adresse que la recopie de la nuit, dans le package du bac à sable, fabrique
	 * depuis l'identifiant du compte. Hors d'une base tirée de l'archive, aucun compte ne répond, et rien ne
	 * s'écrit.
	 */
	public static function getAuth(): \user\UserAuth {

		$users = \structure\MemberLib::getAdminsByStructure(new \structure\Structure(['id' => \structure\Structure::DEMO]))
			->getColumnCollection('user')
			->getIds();

		if($users === []) {
			return new \user\UserAuth();
		}

		$cUserAuth = \user\UserAuth::model()
			->select('id', 'user', 'login', 'password')
			->whereType(\user\UserAuth::BASIC)
			->whereUser('IN', $users)
			->sort('user')
			->getCollection();

		return $cUserAuth->find(
			fn($eUserAuth) => ($eUserAuth['login'] !== NULL and str_starts_with($eUserAuth['login'], $eUserAuth['user']['id'].'@')),
			limit: 1,
			default: new \user\UserAuth()
		);

	}

	public static function hasArchivePassword(\user\UserAuth $eUserAuth): bool {

		// Un compte connecté par un autre moyen n'a pas de mot de passe
		return (
			$eUserAuth['password'] !== NULL and
			password_verify(\structure\DemoLib::PASSWORD, $eUserAuth['password'])
		);

	}

	/**
	 * Tire un mot de passe, l'écrit sur le compte par le chemin du mot de passe oublié, qui ferme aussi les sessions
	 * ouvertes sur le compte, et le rend en clair : il ne se relit plus ensuite.
	 */
	public static function draw(\user\UserAuth $eUserAuth): string {

		$password = bin2hex(random_bytes(8));

		$eUser = $eUserAuth['user'];
		$eUser['auth'] = new \user\UserAuth(['id' => $eUserAuth['id']]);

		$fw = new \FailWatch();

		\user\SignUpLib::matchBasicPassword('reset', $eUser, ['password' => $password]);

		$fw->validate();

		\user\SignUpLib::updatePassword($eUser);

		$fw->validate();

		return $password;

	}

}
?>
