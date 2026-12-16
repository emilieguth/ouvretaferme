<?php
namespace payment;

/**
 * Le compte connecté d'une structure, que seul un prestataire propose : il n'entre donc pas dans le contrat commun de
 * PartnerLib.
 *
 * payment ne nomme pas le prestataire : il se déclare en répondant à l'événement `getConnectedAccount` par un
 * observateur `lib/Payment.o.php` de son package, qui rend sa classe, fille de ConnectedAccountProviderLib. Une
 * installation en déclare au plus un.
 *
 * Sans déclaration, aucune structure n'a de compte connecté : les lectures rendent FALSE ou 0, et il n'y a rien à
 * oublier. Une boutique collective n'allume donc pas la carte.
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous les tenants,
 * d'où la mémoïsation statique sans index.
 *
 * Tests : `payment/test/Partner.t.php`.
 */
class ConnectedAccountLib {

	use \Notifiable;

	// Les causes d'une connexion perdue, que la notification `payment-stripe` garde dans son contenu
	const LOST_REFUSED = 'refused';
	const LOST_DEAUTHORIZED = 'deauthorized';

	private static ?array $connectedAccount = NULL;

	/**
	 * @return class-string<ConnectedAccountProviderLib>|NULL
	 */
	public static function getProvider(): ?string {

		self::$connectedAccount ??= self::check(self::notify('getConnectedAccount'));

		return (self::$connectedAccount === []) ? NULL : self::$connectedAccount[0];

	}

	/**
	 * Refuse deux déclarations et une classe qui n'étend pas le contrat. Pure, pour être éprouvée sur des déclarations
	 * construites par un test sans toucher au registre chargé.
	 *
	 * @return array<class-string<ConnectedAccountProviderLib>> vide ou d'une seule classe
	 */
	public static function check(array $declarations): array {

		if($declarations === []) {
			return [];
		}

		if(count($declarations) > 1) {
			throw new \Exception('Only one connected account provider can be declared, '.count($declarations).' are');
		}

		$class = first($declarations);

		if(is_subclass_of($class, ConnectedAccountProviderLib::class) === FALSE) {
			throw new \Exception('Connected account provider \''.$class.'\' does not extend ConnectedAccountProviderLib');
		}

		return [$class];

	}

	public static function isConnectedAccount(\structure\Structure $eStructure): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? FALSE : $provider::isConnectedAccount($eStructure);

	}

	public static function countShared(\structure\Structure $eStructure): int {

		$provider = self::getProvider();

		return ($provider === NULL) ? 0 : $provider::countShared($eStructure);

	}

	public static function clearCache(): void {

		$provider = self::getProvider();

		if($provider !== NULL) {
			$provider::clearCache();
		}

	}

	// NULL sans déclaration : aucune structure n'a de connexion, et la condition se retire de la requête qui la cite
	public static function getLinkedSql(\Sql $structure): ?\Sql {

		$provider = self::getProvider();

		return ($provider === NULL) ? NULL : $provider::getLinkedSql($structure);

	}

	/**
	 * @return array<int, string>
	 */
	public static function getAdminSummary(\Collection $cStructure): array {

		$provider = self::getProvider();

		return ($provider === NULL or $cStructure->empty()) ? [] : $provider::getAdminSummary($cStructure);

	}

	// NULL sans déclaration : aucune connexion n'est perdue
	public static function getLostStatus(\structure\Structure $eStructure, int $id): ?string {

		$provider = self::getProvider();

		return ($provider === NULL) ? NULL : $provider::getLostStatus($eStructure, $id);

	}

}
?>
