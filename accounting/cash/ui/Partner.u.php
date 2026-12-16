<?php
namespace cash;

/**
 * Les écrans des prestataires dont un cahier de caisse lit le compte, vus de cash : le pendant de PartnerLib.
 *
 * Chaque prestataire se déclare en répondant à l'événement `getCashPartnersUi` par un observateur `ui/Cash.o.php` de
 * son package, qui rend `[valeur de Import.partner => classe]`, fille de PartnerProviderUi. Sans déclaration, rien ne
 * s'affiche : aucun cahier n'a de compte à relier (`Register::isPartnerUnlinked()`).
 *
 * Tests : `cash/test/Partner.t.php`.
 */
class PartnerUi {

	use \Notifiable;

	private static ?array $partners = NULL;

	/**
	 * @return array<string, class-string<PartnerProviderUi>> vide sans prestataire
	 */
	public static function getPartners(): array {

		return self::$partners ??= self::check(self::notify('getCashPartnersUi'));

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

				if(in_array($partner, Import::model()->getPropertyEnum('partner'), TRUE) === FALSE) {
					throw new \Exception('Cash partner \''.$partner.'\' is unknown');
				}

				if(array_key_exists($partner, $partners)) {
					throw new \Exception('Cash partner \''.$partner.'\' is declared twice');
				}

				if(is_subclass_of($class, PartnerProviderUi::class) === FALSE) {
					throw new \Exception('Cash partner class \''.$class.'\' does not extend PartnerProviderUi');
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

	public static function getLogo(string $partner, ?string $class = NULL): string {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? '' : $provider::getLogo($class);

	}

	public static function getName(string $partner): string {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? '' : $provider::getName();

	}

	public static function getUnlinked(Register $eRegister, string $partner): string {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? '' : $provider::getUnlinked($eRegister);

	}

	public static function urlReconnect(Register $eRegister, string $partner): ?string {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? NULL : $provider::urlReconnect($eRegister);

	}

	public static function getStart(Register $eRegister, string $partner): string {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? '' : $provider::getStart($eRegister);

	}

	public static function getImportWarnings(array $result, string $partner): string {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? '' : $provider::getImportWarnings($result);

	}

	// La page n'ouvre le panneau que sur `acceptLinkPartner()`, qui suppose un prestataire déclaré
	public static function link(Register $eRegister, array $link, string $partner): \Panel {

		return (self::getProvider($partner) ?? throw new \Exception('No cash partner UI declared for \''.$partner.'\''))::link($eRegister, $link);

	}

	public static function urlLink(Register $eRegister, string $partner): string {

		return \structure\StructureUi::urlConnected('/cash/register:link').'&id='.$eRegister['id'].'&partner='.$partner;

	}

}
?>
