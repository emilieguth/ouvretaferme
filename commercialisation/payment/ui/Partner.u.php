<?php
namespace payment;

/**
 * Les écrans des prestataires d'encaissement en ligne, vus du code ouvert : le pendant de PartnerLib.
 *
 * Chaque prestataire se déclare en répondant à l'événement `getPartnersUi` par un observateur `ui/Payment.o.php` de
 * son package, qui rend `[valeur de Link.partner => classe]`, fille de PartnerProviderUi. Sans déclaration, rien ne
 * s'affiche : aucune structure n'est reliée (`PartnerLib`).
 *
 * Tests : `payment/test/Partner.t.php`.
 */
class PartnerUi {

	use \Notifiable;

	private static ?array $partners = NULL;

	/**
	 * @return array<string, class-string<PartnerProviderUi>> vide sans prestataire
	 */
	public static function getPartners(): array {

		return self::$partners ??= self::check(self::notify('getPartnersUi'));

	}

	/**
	 * Les mêmes refus que `PartnerLib::check()`, sur le contrat de l'écran.
	 *
	 * @param array<array<string, string>> $declarations une déclaration par observateur
	 * @return array<string, class-string<PartnerProviderUi>>
	 */
	public static function check(array $declarations): array {

		$partners = [];

		foreach($declarations as $declaration) {

			foreach($declaration as $partner => $class) {

				if(in_array($partner, Link::model()->getPropertyEnum('partner'), TRUE) === FALSE) {
					throw new \Exception('Payment partner \''.$partner.'\' is unknown');
				}

				if(array_key_exists($partner, $partners)) {
					throw new \Exception('Payment partner \''.$partner.'\' is declared twice');
				}

				if(is_subclass_of($class, PartnerProviderUi::class) === FALSE) {
					throw new \Exception('Payment partner class \''.$class.'\' does not extend PartnerProviderUi');
				}

				$partners[$partner] = $class;

			}

		}

		return $partners;

	}

	/**
	 * @return class-string<PartnerProviderUi>|NULL
	 */
	private static function getProvider(string $partner): ?string {

		return self::getPartners()[$partner] ?? NULL;

	}

	public static function url(\structure\Structure $eStructure, string $partner): string {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? '' : $provider::url($eStructure);

	}

	public static function getWarning(string $partner): string {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? '' : $provider::getWarning();

	}

	public static function getLogo(string $partner, ?string $class = NULL): string {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? '' : $provider::getLogo($class);

	}

	public static function getName(string $partner): string {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? '' : $provider::getName();

	}

	public static function getConnectButton(\structure\Structure $eStructure, string $partner, string $label, string $class = 'btn btn-primary', int $register = 0): string {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? '' : $provider::getConnectButton($eStructure, $label, $class, $register);

	}

}
?>
