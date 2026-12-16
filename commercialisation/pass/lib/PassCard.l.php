<?php
namespace pass;

/**
 * La carte qu'un client enregistre pour le débit des échéances de son abonnement : un accord donné une fois, puis un
 * débit le matin de chaque échéance, et un lien de paiement quand un débit échoue. Ce qui écrit l'abonnement et ses
 * échéances reste dans PassLib et PaymentLib ; ce qui parle au prestataire passe par ici.
 *
 * pass ne nomme pas le prestataire : il se déclare en répondant à l'événement `getPassCard` par un observateur
 * `lib/Pass.o.php` de son package, qui rend sa classe, fille de PassCardProviderLib. Une installation en déclare au
 * plus un.
 *
 * Sans déclaration, aucune carte ne s'enregistre, et les échéances se règlent comme avant, par le lien de chaque
 * e-mail ou auprès de la structure. Une opération qui suppose une carte chez le prestataire lève
 * `payment\PartnerException` sans rien écrire.
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous les tenants,
 * d'où la mémoïsation statique sans index.
 *
 * Tests : `pass/test/CardEmpty.t.php`.
 */
class PassCardLib {

	use \Notifiable;

	// L'issue d'un débit (`debit()`, `resume()`) : payé, refusé, libéré sans rien débiter, en attente, illisible, ou
	// pas tenté parce que l'échéance n'est plus à débiter
	const PAID = 'paid';
	const FAILED = 'failed';
	const RELEASED = 'released';
	const WAITING = 'waiting';
	const UNKNOWN = 'unknown';
	const SKIPPED = 'skipped';

	private static ?array $passCard = NULL;

	/**
	 * @return class-string<PassCardProviderLib>|NULL
	 */
	public static function getProvider(): ?string {

		self::$passCard ??= self::check(self::notify('getPassCard'));

		return (self::$passCard === []) ? NULL : self::$passCard[0];

	}

	/**
	 * Refuse deux déclarations et une classe qui n'étend pas le contrat. Pure, pour être éprouvée sur des déclarations
	 * construites par un test sans toucher au registre chargé.
	 *
	 * @return array<class-string<PassCardProviderLib>> vide ou d'une seule classe
	 */
	public static function check(array $declarations): array {

		if($declarations === []) {
			return [];
		}

		if(count($declarations) > 1) {
			throw new \Exception('Only one pass card provider can be declared, '.count($declarations).' are');
		}

		$class = first($declarations);

		if(is_subclass_of($class, PassCardProviderLib::class) === FALSE) {
			throw new \Exception('Pass card provider \''.$class.'\' does not extend PassCardProviderLib');
		}

		return [$class];

	}

	// Sans prestataire, aucune structure ne peut débiter une carte
	public static function isUnlinked(\structure\Structure $eStructure): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? TRUE : $provider::isUnlinked($eStructure);

	}

	// Le nom du prestataire déclaré, que la structure lit quand c'est chez lui qu'elle a un geste à faire
	public static function getProviderName(): ?string {

		$provider = self::getProvider();

		return ($provider === NULL) ? NULL : $provider::getName();

	}

	// Sans prestataire, aucune structure n'a de dossier en attente chez lui
	public static function isChargesPending(\structure\Structure $eStructure): bool {

		$provider = self::getProvider();

		return ($provider === NULL) ? FALSE : $provider::isChargesPending($eStructure);

	}

	// Sans prestataire, aucun client n'a été laissé chez lui
	public static function forgetOrphans(): void {

		$provider = self::getProvider();

		if($provider !== NULL) {
			$provider::forgetOrphans();
		}

	}

	/*
	 * Les opérations qui suivent n'ont de sens que sur une carte enregistrée chez le prestataire. Sans lui, un appel vient
	 * d'une page restée ouverte ou d'un processus qui garde l'ancienne déclaration : il refuse avant toute écriture.
	 */
	public static function createSetup(Pass $ePass, \user\User $eUser): string {

		$provider = self::getProvider();

		if($provider === NULL) {
			\payment\PartnerLib::missing('createSetup');
		}

		return $provider::createSetup($ePass, $eUser);

	}

	public static function readSetup(Pass $ePass, string $externalId): bool {

		$provider = self::getProvider();

		if($provider === NULL) {
			\payment\PartnerLib::missing('readSetup');
		}

		return $provider::readSetup($ePass, $externalId);

	}

	public static function debit(Payment $ePayment): string {

		$provider = self::getProvider();

		if($provider === NULL) {
			\payment\PartnerLib::missing('debit');
		}

		return $provider::debit($ePayment);

	}

	public static function resume(Payment $ePayment): string {

		$provider = self::getProvider();

		if($provider === NULL) {
			\payment\PartnerLib::missing('resume');
		}

		return $provider::resume($ePayment);

	}

	public static function forget(Pass $ePass): bool {

		$provider = self::getProvider();

		if($provider === NULL) {
			\payment\PartnerLib::missing('forget');
		}

		return $provider::forget($ePass);

	}

}
?>
