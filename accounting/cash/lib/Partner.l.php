<?php
namespace cash;

/**
 * Les prestataires dont un cahier de caisse lit le compte : paiements, remboursements et versements, importés puis
 * rapprochés dans cash.
 *
 * cash ne nomme aucun prestataire : chacun se déclare en répondant à l'événement `getCashPartners` par un observateur
 * `lib/Cash.o.php` de son package, qui rend `[valeur de Import.partner => classe]`, fille de PartnerProviderLib. Une
 * valeur se déclare au plus une fois.
 *
 * Sans prestataire déclaré, un cahier non relié n'a rien à lire et se tient à la main. Un cahier relié refuse : son
 * import finit en erreur, jamais avec zéro mouvement importé, et sa reprise ne se calcule pas.
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous les tenants,
 * d'où la mémoïsation statique sans index.
 *
 * Tests : `cash/test/Partner.t.php`, `cash/test/PartnerEmpty.t.php`.
 */
class PartnerLib {

	use \Notifiable;

	// L'état du compte de la structure chez un prestataire, vu par un cahier qui n'y est pas encore relié
	const ACCOUNT_NONE = 'none';
	const ACCOUNT_REVOKED = 'revoked';
	const ACCOUNT_INCOMPLETE = 'incomplete';
	const ACCOUNT_ACTIVE = 'active';

	private static ?array $partners = NULL;

	/**
	 * @return array<string, class-string<PartnerProviderLib>> vide sans prestataire
	 */
	public static function getPartners(): array {

		return self::$partners ??= self::check(self::notify('getCashPartners'));

	}

	/**
	 * Refuse une valeur hors de l'énumération `Import.partner`, une valeur déclarée deux fois et une classe qui n'étend
	 * pas le contrat. Pure, pour être éprouvée sur des déclarations construites par un test sans toucher au registre
	 * chargé.
	 *
	 * @param array<array<string, string>> $declarations une déclaration par observateur
	 * @return array<string, class-string<PartnerProviderLib>>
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

				if(is_subclass_of($class, PartnerProviderLib::class) === FALSE) {
					throw new \Exception('Cash partner class \''.$class.'\' does not extend PartnerProviderLib');
				}

				$partners[$partner] = $class;

			}

		}

		return $partners;

	}

	/**
	 * @return class-string<PartnerProviderLib>|NULL
	 */
	public static function getProvider(string $partner): ?string {

		return self::getPartners()[$partner] ?? NULL;

	}

	public static function getAccountId(\structure\Structure $eStructure, string $partner): ?int {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? NULL : $provider::getAccountId($eStructure);

	}

	/**
	 * @return array{state: string, revokedAt: ?string}
	 */
	public static function getAccount(\structure\Structure $eStructure, string $partner): array {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? ['state' => self::ACCOUNT_NONE, 'revokedAt' => NULL] : $provider::getAccount($eStructure);

	}

	public static function acceptLink(Register $eRegister, string $partner): bool {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? FALSE : $provider::acceptLink($eRegister);

	}

	// Sans prestataire, un cahier relié ne lit rien : il refuse, comme un compte d'une autre structure
	public static function checkLinked(Register $eRegister, string $partner): void {

		self::getProviderOrFail($partner, 'checkLinked')::checkLinked($eRegister);

	}

	public static function import(Register $eRegister, Import $eImport, string $fromDate, string $toDate, string $partner): array {

		return self::getProviderOrFail($partner, 'import')::import($eRegister, $eImport, $fromDate, $toDate);

	}

	public static function getBalance(Register $eRegister, string $partner): ?float {

		return self::getProviderOrFail($partner, 'getBalance')::getBalance($eRegister);

	}

	/**
	 * @return array{balance: float, isReliable: bool}
	 */
	public static function getBalanceAt(Register $eRegister, string $date, string $partner): array {

		return self::getProviderOrFail($partner, 'getBalanceAt')::getBalanceAt($eRegister, $date);

	}

	public static function getFirstDate(Register $eRegister, string $from, string $partner): ?string {

		return self::getProviderOrFail($partner, 'getFirstDate')::getFirstDate($eRegister, $from);

	}

	// Sans prestataire, la règle de cash : la reprise ne lit de toute façon aucun solde
	public static function proposeDate(Register $eRegister, string $dateMinimum, ?string $dateFirst, string $partner): string {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? RegisterLib::getPartnerProposedDate($eRegister, $partner, $dateMinimum, $dateFirst) : $provider::proposeDate($eRegister, $dateMinimum, $dateFirst);

	}

	public static function prepareLink(Register $eRegister, string $fromDate, array $input, string $partner): Cash {

		return self::getProviderOrFail($partner, 'prepareLink')::prepareLink($eRegister, $fromDate, $input);

	}

	/**
	 * @return class-string<PartnerProviderLib>
	 */
	private static function getProviderOrFail(string $partner, string $operation): string {

		return self::getProvider($partner) ?? self::missing($operation);

	}

	/**
	 * Une lecture du compte d'un cahier, sur une installation qui ne déclare pas son prestataire, ou que le prestataire
	 * a refusée. Le répondant convertit ses propres exceptions en celle-ci, que le code ouvert peut nommer.
	 */
	public static function missing(string $operation): never {

		throw new PartnerException('No cash partner declared for \''.$operation.'\'', 500);

	}

	// Le compte n'a pas répondu : le répondant passe par ici pour la même raison que par `missing()`
	public static function unreachable(\Throwable $previous): never {

		throw new PartnerException($previous->getMessage(), 0, $previous);

	}

}

/**
 * Une lecture chez un prestataire que l'installation ne déclare pas, ou que le prestataire n'a pas pu servir.
 */
class PartnerException extends \Exception {

}
?>
