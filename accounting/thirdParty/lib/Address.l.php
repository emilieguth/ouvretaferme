<?php
namespace thirdParty;

class AddressLib {

	public static function checkByThirdParty(ThirdParty $eThirdParty, string $electronicAddress): bool {

		$eThirdParty->expects(['country', 'siren']);

		$scheme = \invoicing\ElectronicAddressLib::extractScheme($electronicAddress);
		$value = \invoicing\ElectronicAddressLib::extractIdentifier($electronicAddress);

		return (
			($scheme === NULL or \invoicing\ElectronicAddressLib::checkScheme($scheme , $eThirdParty['country'])) and
			\invoicing\ElectronicAddressLib::checkValue($value, $eThirdParty['siren'])
		);

	}

	public static function isAddressUsed(string $electronicAddress): bool {

		return (\selling\Invoice::model()
			->or(
				fn() => $this->whereCustomerElectronicAddress($electronicAddress),
				fn() => $this->whereStructureElectronicAddress($electronicAddress),
			)
      ->count() > 0 or
		\invoicing\Invoicing::model()
			->or(
				fn() => $this->whereBuyerElectronicAddress($electronicAddress),
				fn() => $this->whereSellerElectronicAddress($electronicAddress),
			)
			->count() > 0 or
		\selling\Customer::model()
			->whereElectronicAddress($electronicAddress)
			->count() > 0);


	}

	public static function areAdressesUsed(array $addresses): bool {

		return (
			\selling\Invoice::model()
				->or(
					fn() => $this->whereCustomerElectronicAddress('IN', $addresses),
					fn() => $this->whereStructureElectronicAddress('IN', $addresses),
				)
        ->count() > 0 or
			\invoicing\Invoicing::model()
				->or(
					fn() => $this->whereBuyerElectronicAddress('IN', $addresses),
					fn() => $this->whereSellerElectronicAddress('IN', $addresses),
				)
				->count() > 0 or
			\selling\Customer::model()
				->whereElectronicAddress('IN', $addresses)
				->count() > 0
		);

	}

}
