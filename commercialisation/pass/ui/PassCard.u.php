<?php
namespace pass;

/**
 * La carte d'un abonnement à l'écran, que seul un prestataire sait rendre : le pendant de PassCardLib.
 *
 * Le prestataire se déclare en répondant à l'événement `getPassCardUi` par un observateur `ui/Pass.o.php` de son
 * package, qui rend sa classe, fille de PassCardProviderUi. Une installation en déclare au plus un. Sans
 * déclaration, rien ne s'affiche, et la page de la carte est déjà fermée (`Pass::acceptCard()`).
 *
 * Tests : `pass/test/CardEmpty.t.php`.
 */
class PassCardUi {

	use \Notifiable;

	private static ?array $passCard = NULL;

	/**
	 * @return class-string<PassCardProviderUi>|NULL
	 */
	public static function getProvider(): ?string {

		self::$passCard ??= self::check(self::notify('getPassCardUi'));

		return (self::$passCard === []) ? NULL : self::$passCard[0];

	}

	/**
	 * Les mêmes refus que `PassCardLib::check()`, sur le contrat de l'écran.
	 *
	 * @return array<class-string<PassCardProviderUi>> vide ou d'une seule classe
	 */
	public static function check(array $declarations): array {

		if($declarations === []) {
			return [];
		}

		if(count($declarations) > 1) {
			throw new \Exception('Only one pass card screen can be declared, '.count($declarations).' are');
		}

		$class = first($declarations);

		if(is_subclass_of($class, PassCardProviderUi::class) === FALSE) {
			throw new \Exception('Pass card screen \''.$class.'\' does not extend PassCardProviderUi');
		}

		return [$class];

	}

	public static function getName(): string {

		$provider = self::getProvider();

		return ($provider === NULL) ? '' : $provider::getName();

	}

	public static function getForm(array $form, string $content): string {

		$provider = self::getProvider();

		return ($provider === NULL) ? '' : $provider::getForm($form, $content);

	}

	public static function getUnlinked(\structure\Structure $eStructure): string {

		$provider = self::getProvider();

		return ($provider === NULL) ? '' : $provider::getUnlinked($eStructure);

	}

}
?>
