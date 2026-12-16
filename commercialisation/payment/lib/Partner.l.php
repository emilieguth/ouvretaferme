<?php
namespace payment;

/**
 * Les prestataires par lesquels une structure encaisse en ligne : carte, lien de paiement, cagnotte.
 *
 * payment ne nomme aucun prestataire : chacun se déclare en répondant à l'événement `getPartners` par un
 * observateur `lib/Payment.o.php` de son package, qui rend `[valeur de Link.partner => classe]`, fille de
 * PartnerProviderLib. Une valeur se déclare au plus une fois.
 *
 * Sans prestataire déclaré, aucune structure n'est reliée : `ConfigurationLib::getCardPartner()` rend NULL, comme
 * pour une structure qui n'a relié aucun compte, et ses ventes se règlent en espèces, par chèque, par virement ou par
 * la cagnotte. Le retrait d'une connexion ne fait rien.
 *
 * Quand deux prestataires sont reliés, celui qui encaisse se choisit dans ConfigurationLib, dans l'ordre de
 * l'énumération, jamais dans l'ordre des déclarations.
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous les tenants,
 * d'où la mémoïsation statique sans index.
 *
 * Tests : `payment/test/Partner.t.php`.
 */
class PartnerLib {

	use \Notifiable;

	private static ?array $partners = NULL;

	/**
	 * @return array<string, class-string<PartnerProviderLib>> vide sans prestataire
	 */
	public static function getPartners(): array {

		return self::$partners ??= self::check(self::notify('getPartners'));

	}

	/**
	 * Refuse une valeur hors de l'énumération `Link.partner`, une valeur déclarée deux fois et une classe qui n'étend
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

				if(in_array($partner, Link::model()->getPropertyEnum('partner'), TRUE) === FALSE) {
					throw new \Exception('Payment partner \''.$partner.'\' is unknown');
				}

				if(array_key_exists($partner, $partners)) {
					throw new \Exception('Payment partner \''.$partner.'\' is declared twice');
				}

				if(is_subclass_of($class, PartnerProviderLib::class) === FALSE) {
					throw new \Exception('Payment partner class \''.$class.'\' does not extend PartnerProviderLib');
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

	public static function isLinked(\structure\Structure $eStructure, string $partner): bool {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? FALSE : $provider::isLinked($eStructure);

	}

	public static function isPayable(\structure\Structure $eStructure, string $partner): bool {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? FALSE : $provider::isPayable($eStructure);

	}

	public static function isLinkPayable(\structure\Structure $eStructure, string $partner): bool {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? FALSE : $provider::isLinkPayable($eStructure);

	}

	public static function acceptWalletOnline(\structure\Structure $eStructure, string $partner): bool {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? FALSE : $provider::acceptWalletOnline($eStructure);

	}

	// Sans prestataire déclaré, aucune connexion n'est lue, et il n'y a rien à retirer
	public static function deleteByStructure(\structure\Structure $eStructure, string $partner): void {

		$provider = self::getProvider($partner);

		if($provider !== NULL) {
			$provider::deleteByStructure($eStructure);
		}

	}

	/**
	 * Sans prestataire, lève : `isPayable()` rend FALSE avant qu'une boutique propose la carte. `$type` dit à l'avis de
	 * paiement quel package fait naître ce que la vente paie (`salePaid`), et ne vient jamais de la requête.
	 *
	 * @return array{id: string, url: string}
	 */
	public static function createSaleCheckout(\selling\Sale $eSale, string $successUrl, string $cancelUrl, int $expiresAt, string $partner, string $type = 'shop'): array {

		$provider = self::getProvider($partner);

		if($provider === NULL) {
			self::missing('createSaleCheckout');
		}

		return $provider::createSaleCheckout($eSale, $successUrl, $cancelUrl, $expiresAt, $type);

	}

	/**
	 * Sans prestataire, une page ouverte chez lui a pu être payée sans qu'on puisse le savoir : elle ne se dit pas
	 * fermée, et le règlement reste.
	 */
	public static function expireCheckout(Payment $ePayment, string $partner): bool {

		$ePayment->expects(['onlineCheckoutId']);

		$provider = self::getProvider($partner);

		if($provider === NULL) {
			return ($ePayment['onlineCheckoutId'] === NULL);
		}

		return $provider::expireCheckout($ePayment);

	}

	// Sans prestataire, la suppression d'un règlement dont la page a pu être payée chez lui est refusée
	public static function closeCheckout(Payment $ePayment, string $partner): void {

		$ePayment->expects(['onlineCheckoutId']);

		$provider = self::getProvider($partner);

		if($provider !== NULL) {
			$provider::closeCheckout($ePayment);
		} else if($ePayment['onlineCheckoutId'] !== NULL) {
			self::missing('closeCheckout');
		}

	}

	// Sans prestataire, la page ouverte chez lui ne se relit pas, et son état reste inconnu
	public static function getCheckoutStatus(Payment $ePayment, string $partner): ?string {

		$ePayment->expects(['onlineCheckoutId']);

		$provider = self::getProvider($partner);

		if($provider === NULL) {
			return ($ePayment['onlineCheckoutId'] === NULL) ? NULL : PaymentOnlineLib::CHECKOUT_UNVERIFIED;
		}

		return $provider::getCheckoutStatus($ePayment);

	}

	/**
	 * @return array{id: ?string, url: string}|null
	 */
	public static function createLink(Link $eLink, string $name, string $partner): ?array {

		$provider = self::getProvider($partner);

		if($provider === NULL) {
			self::missing('createLink');
		}

		return $provider::createLink($eLink, $name);

	}

	// Sans prestataire, un lien ouvert chez lui ne se désactive pas : il reste actif des deux côtés
	public static function deactivateLink(Link $eLink, string $partner): void {

		$provider = self::getProvider($partner);

		if($provider !== NULL) {
			$provider::deactivateLink($eLink);
			return;
		}

		$eLink->expects(['paymentLinkId', 'checkoutId']);

		if($eLink['paymentLinkId'] !== NULL or $eLink['checkoutId'] !== NULL) {
			self::missing('deactivateLink');
		}

	}

	public static function getCardMinimum(string $partner): float {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? 0.0 : $provider::getCardMinimum();

	}

	public static function isRefusal(\Throwable $e, string $partner): bool {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? FALSE : $provider::isRefusal($e);

	}

	public static function lose(\structure\Structure $eStructure, string $partner): void {

		$provider = self::getProvider($partner);

		if($provider !== NULL) {
			$provider::lose($eStructure);
		}

	}

	// Sans prestataire, aucune connexion n'a pu se perdre pendant `$run`
	public static function keepRefusal(\structure\Structure $eStructure, string $partner, \Closure $run): mixed {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? $run() : $provider::keepRefusal($eStructure, $run);

	}

	/**
	 * Le client qui revient d'une page de paiement ne dit pas chez quel prestataire il a payé : chaque prestataire
	 * déclaré relit la sienne. Sans prestataire, aucune page ne se relit, et la commande attend l'avis.
	 */
	public static function settleWaiting(\selling\Sale $eSale): bool {

		foreach(array_keys(self::getPartners()) as $partner) {

			$provider = self::getProvider($partner);

			if($provider::settleWaiting($eSale)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * @return int[]
	 */
	public static function getLinkedIds(\Collection $cStructure, string $partner): array {

		$provider = self::getProvider($partner);

		return ($provider === NULL or $cStructure->empty()) ? [] : $provider::getLinkedIds($cStructure);

	}

	public static function acceptReconnect(\structure\Structure $eStructure, string $partner): bool {

		$provider = self::getProvider($partner);

		return ($provider === NULL) ? FALSE : $provider::acceptReconnect($eStructure);

	}

	public static function clearCache(): void {

		foreach(array_keys(self::getPartners()) as $partner) {

			$provider = self::getProvider($partner);

			$provider::clearCache();

		}

	}

	/**
	 * Une opération qui écrit chez un prestataire, sur une installation qui ne le déclare pas. Les façades d'un seul
	 * prestataire l'appellent plutôt que de lever PartnerException depuis leur fichier : l'autoload ne relie pas cette
	 * classe à son nom, et l'appel charge le fichier qui la définit.
	 */
	public static function missing(string $operation): never {

		throw new PartnerException('No payment partner declared for \''.$operation.'\'', 500);

	}

}

/**
 * Une écriture chez un prestataire d'encaissement que l'installation ne déclare pas, ou que le prestataire a refusée.
 * Un répondant convertit ses propres exceptions en celle-ci, que le code ouvert peut nommer.
 */
class PartnerException extends \Exception {

}

/**
 * Le prestataire ne retrouve pas la session de paiement qu'on lui demande de lire.
 */
class PartnerCheckoutUnknownException extends PartnerException {

}
?>
