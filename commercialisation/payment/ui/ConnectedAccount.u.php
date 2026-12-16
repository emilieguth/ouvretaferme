<?php
namespace payment;

/**
 * L'écran du compte connecté, que seul un prestataire propose : le pendant de ConnectedAccountLib.
 *
 * Le prestataire se déclare en répondant à l'événement `getConnectedAccountUi` par un observateur `ui/Payment.o.php`
 * de son package, qui rend sa classe, fille de ConnectedAccountProviderUi. Une installation en déclare au plus un.
 * Sans déclaration, rien ne s'affiche.
 *
 * Tests : `payment/test/Partner.t.php`.
 */
class ConnectedAccountUi {

	use \Notifiable;

	private static ?array $connectedAccount = NULL;

	/**
	 * @return class-string<ConnectedAccountProviderUi>|NULL
	 */
	public static function getProvider(): ?string {

		self::$connectedAccount ??= self::check(self::notify('getConnectedAccountUi'));

		return (self::$connectedAccount === []) ? NULL : self::$connectedAccount[0];

	}

	/**
	 * Les mêmes refus que `ConnectedAccountLib::check()`, sur le contrat de l'écran.
	 *
	 * @return array<class-string<ConnectedAccountProviderUi>> vide ou d'une seule classe
	 */
	public static function check(array $declarations): array {

		if($declarations === []) {
			return [];
		}

		if(count($declarations) > 1) {
			throw new \Exception('Only one connected account screen can be declared, '.count($declarations).' are');
		}

		$class = first($declarations);

		if(is_subclass_of($class, ConnectedAccountProviderUi::class) === FALSE) {
			throw new \Exception('Connected account screen \''.$class.'\' does not extend ConnectedAccountProviderUi');
		}

		return [$class];

	}

	// `$summary` vient de `ConnectedAccountLib::getAdminSummary()`, NULL pour une structure sans connexion
	public static function getAdminUsage(?string $summary): string {

		$provider = self::getProvider();

		return ($provider === NULL or $summary === NULL) ? '' : $provider::getAdminUsage($summary);

	}

}
?>
