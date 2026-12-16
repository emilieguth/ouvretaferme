<?php
namespace invoicing;

class ElectronicAddressLib {

	public static function formatFullAddress(?string $scheme, ?string $value): ?string {

		if($scheme === NULL or $value === NULL) {
			return NULL;
		}

		return $scheme.':'.$value;

	}

	public static function extractScheme(?string $electronicAddress): ?string {

		if($electronicAddress === NULL or str_contains($electronicAddress, ':') === FALSE) {
			return NULL;
		}

		return first(explode(':', $electronicAddress));

	}

	public static function extractIdentifier(?string $electronicAddress): ?string {

		if($electronicAddress === NULL) {
			return NULL;
		}

		if(str_contains($electronicAddress, ':') === FALSE) {
			return $electronicAddress;
		}

		return last(explode(':', $electronicAddress));

	}

	public static function extractSiren(?string $electronicAddress): ?string {

		if($electronicAddress === NULL or str_contains($electronicAddress, ':') === FALSE) {
			return NULL;
		}

		return first(explode('_', self::extractIdentifier($electronicAddress)));

	}

	public static function checkScheme(string $scheme, \user\Country $eCountry): bool {

		return in_array($scheme, self::getSchemesByCountry($eCountry));

	}

	public static function checkValue(string $value, ?string $siret): bool {

		if($siret === NULL) {
			return FALSE;
		}

		$siren = mb_substr($siret, 0, 9);

		preg_match('/(\d{9})(?:_([a-zA-Z0-9]+))?(?:_([a-zA-Z0-9]+))?/m', $value, $matches);

		if(count($matches) < 1) {
			return FALSE;
		}

		// On ne vérifie pas le siren en dev
		if(OTF_DEMO) {

			$isSiren = TRUE;

		} else if(LIME_ENV === ENV_DEV) {

			// Les adresses du bac à sable de la plateforme ne portent pas le SIREN de la structure ; sans
			// plateforme, aucune ne passe pour elles.
			$sandbox = PlatformLib::getSandboxAddresses() ?? ['seller' => '', 'buyer' => ''];

			if(
				$matches[1] !== $siren and
				str_starts_with($sandbox['seller'], $matches[1]) === FALSE and
				str_starts_with($sandbox['buyer'], $matches[1]) === FALSE
			) {
				return FALSE;
			}

			$isSiren = TRUE;

		} else {

			$isSiren = $matches[1] === $siren;

		}

		if(str_contains($value, ':')) {
			$value = mb_substr($value, mb_strpos($value, ':') + 1);
		}
		$parts = str_contains($value, '_') + 1;

		if($parts === 1) {
			return $isSiren and $matches[1] === $value;
		}

		if($parts === 2) {
			return $isSiren;
		}

		if($parts === 3) {
			return $isSiren and $matches[2] === $siret;
		}

		return FALSE;
	}

	public static function getSchemesByCountry(\user\Country $eCountry): array {

		if($eCountry->isFrance()) {

			return [InvoicingSetting::FR_SCHEME_ID, InvoicingSetting::FR_PUBLIC_SCHEME_ID];

		}

		if($eCountry->isBelgium()) {

			return [InvoicingSetting::BE_SCHEME_ID, InvoicingSetting::BE_VAT_SCHEME_ID];

		}

		return [];
	}

	// getCustomerElectronicAddress() rend NULL quand aucune adresse n'est connue : un paramètre
	// non nullable y lèverait une TypeError au lieu de répondre non.
	public static function isPublic(?string $identifier): bool {

		return ($identifier !== NULL and str_starts_with($identifier, InvoicingSetting::FR_PUBLIC_SCHEME_ID));

	}

	/**
	 * Contournement bug SuperPDP (remonté à SuperPDP, non corrigé) :
	 * la route french_directory/entries renvoie le scheme ID 0225 pour les adresses publiques Chorus Pro
	 * (identifiants _FACTURES_PUBLIQUES), alors que le scheme correct de l'annuaire Chorus Pro
	 * officiel est 0224. Un scheme erroné fait rejeter la facture par Super PDP lors de son envoi.
	 * À RETIRER quand SuperPDP aura corrigé de son côté.
	 */
	public static function normalizePublicScheme(?string $identifier): ?string {

		if(
			$identifier !== NULL
			and str_starts_with($identifier, InvoicingSetting::FR_SCHEME_ID.':')
			and str_contains($identifier, InvoicingSetting::FR_PUBLIC_SUFFIX)
		) {
			return InvoicingSetting::FR_PUBLIC_SCHEME_ID.substr($identifier, strlen(InvoicingSetting::FR_SCHEME_ID));
		}

		return $identifier;

	}

}
?>
