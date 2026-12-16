<?php
namespace shop;

/**
 * Le champ de la carte d'une commande collective, que seul un prestataire sait rendre : le pendant de SharedCardLib.
 *
 * Le prestataire se déclare en répondant à l'événement `getSharedCardUi` par un observateur `ui/Shop.o.php` de son
 * package, qui rend sa classe, fille de SharedCardProviderUi. Une installation en déclare au plus un. Sans
 * déclaration, rien ne s'affiche, et la page de la carte est déjà fermée (`SharedPaymentLib::isCardPayable()`).
 *
 * Tests : `shop/test/SharedCardEmpty.t.php`.
 */
class SharedCardUi {

	use \Notifiable;

	private static ?array $sharedCard = NULL;

	/**
	 * @return class-string<SharedCardProviderUi>|NULL
	 */
	public static function getProvider(): ?string {

		self::$sharedCard ??= self::check(self::notify('getSharedCardUi'));

		return (self::$sharedCard === []) ? NULL : self::$sharedCard[0];

	}

	/**
	 * Les mêmes refus que `SharedCardLib::check()`, sur le contrat de l'écran.
	 *
	 * @return array<class-string<SharedCardProviderUi>> vide ou d'une seule classe
	 */
	public static function check(array $declarations): array {

		if($declarations === []) {
			return [];
		}

		if(count($declarations) > 1) {
			throw new \Exception('Only one shared card screen can be declared, '.count($declarations).' are');
		}

		$class = first($declarations);

		if(is_subclass_of($class, SharedCardProviderUi::class) === FALSE) {
			throw new \Exception('Shared card screen \''.$class.'\' does not extend SharedCardProviderUi');
		}

		return [$class];

	}

	public static function getForm(array $form, string $content): string {

		$provider = self::getProvider();

		return ($provider === NULL) ? '' : $provider::getForm($form, $content);

	}

}
?>
