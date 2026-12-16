<?php
namespace user;

/**
 * Un mot de passe qui commence ou finit par une espace se pose-t-il, et ouvre-t-il ensuite la connexion ?
 *
 * Le cast des propriétés rogne le mot de passe avant son hachage, et la connexion rogne la saisie (`POST()`), mais
 * `SignUpLib::matchBasicPassword()` comparait la confirmation brute : deux saisies identiques entourées d'espaces
 * étaient refusées comme différentes (`UserAuth::password.match`), à l'inscription, au changement, à la
 * réinitialisation et dans la boutique. Le changement de mot de passe lisait de même l'ancien brut.
 *
 * Le test passe par ce que lit la connexion, la saisie relue par `var_filter(…, 'string')` comme `POST()` la rend.
 *
 * Lancement : dev/test package=user file=PasswordBlank
 */
class PasswordBlankTest extends \Test {

	const PASSWORD = ' zzTestMotDePasse42 ';

	/** Le condensat posé, et le refus levé ou non. */
	private function match(string $password, string $passwordBis): array {

		$eUser = new User([
			'auth' => new UserAuth()
		]);

		$fw = new \FailWatch();

		SignUpLib::matchBasicPassword('create', $eUser, ['password' => $password, 'passwordBis' => $passwordBis]);

		return [$fw->ko() ? NULL : $eUser['auth']['password'], $fw->ko()];

	}

	/** Ce que la connexion compare au condensat (`ConnectionLib::logInBasic()`, saisie lue par `POST('password')`). */
	private function logs(string $typed, string $hash): bool {

		return password_verify(var_filter($typed, 'string'), $hash);

	}

	public function testEdgeSpacesAreAcceptedAndLogIn(): void {

		[$hash, $ko] = $this->match(self::PASSWORD, self::PASSWORD);

		$this->assertFalse($ko, 'deux saisies identiques acceptées');
		$this->assertTrue($hash !== NULL and $this->logs(self::PASSWORD, $hash), 'la même saisie ouvre la connexion');

	}

	/** Une espace insécable en bord reste dans le condensat, comme la connexion la garde dans la saisie (`trim()`). */
	public function testUnicodeBlanksAreKeptAndLogIn(): void {

		foreach(["\u{A0}zzTestMotDePasse42", "zzTestMotDePasse42\u{A0}", "zzTestMotDePasse42\u{202F}"] as $password) {

			[$hash, $ko] = $this->match($password, $password);

			$this->assertFalse($ko, 'deux saisies identiques acceptées : '.json_encode($password));
			$this->assertTrue($hash !== NULL and $this->logs($password, $hash), 'la même saisie ouvre la connexion : '.json_encode($password));

		}

	}

	public function testDifferentConfirmationIsRefused(): void {

		[, $ko] = $this->match(self::PASSWORD, 'zzTestMotDePasse43');

		$this->assertTrue($ko, 'une confirmation différente est refusée');

	}

	public function testPlainPasswordStillWorks(): void {

		[$hash, $ko] = $this->match('zzTestMotDePasse42', 'zzTestMotDePasse42');

		$this->assertFalse($ko, 'mot de passe ordinaire accepté');
		$this->assertTrue($hash !== NULL and $this->logs('zzTestMotDePasse42', $hash), 'il ouvre la connexion');

	}

}
?>
