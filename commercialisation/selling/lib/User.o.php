<?php
namespace selling;

class UserObserverLib {

	public static function signUpCreate(\user\User $eUser) {

		$ids = Customer::model()
			->whereEmail($eUser['email'])
			->whereStatus(Customer::ACTIVE)
			->group('structure')
			->getColumn(new \Sql('MIN(id)', 'int'));

		if($ids) {

			Customer::model()
				->whereId('IN', $ids)
				->update([
					'user' => $eUser,
				]);

		}

	}

	/**
	 * Lorsque l'utilisateur est mis à jour, modifier ses données clients particulier. `$eUserBefore`
	 * porte les villes d'avant l'écriture, sauf au changement d'e-mail, qui n'écrit aucune adresse.
	 */
	public static function update(\user\User $eUser, array $properties, \user\User $eUserBefore = new \user\User()): void {

		$values = [];

		if(in_array('firstName', $properties) or in_array('lastName', $properties)) {

			$eUser->expects(['firstName', 'lastName']);

			$values['firstName'] = $eUser['firstName'];
			$values['lastName'] = $eUser['lastName'];
			$values['name'] = CustomerLib::getNameFromUser($eUser);

		}

		if(in_array('phone', $properties)) {
			$values['phone'] = $eUser['phone'];
		}

		if(in_array('email', $properties)) {
			$values['email'] = $eUser['email'];
		}

		$typesCountry = [];

		foreach(['invoice', 'delivery'] as $type) {

			$address = [$type.'Street1', $type.'Street2', $type.'Postcode', $type.'City', $type.'Country'];

			if(array_intersect($address, $properties)) {

				$eUser->expects($address);
				$eUserBefore->expects([$type.'City']);

				if(
					$eUser[$type.'City'] === NULL and
					$eUserBefore[$type.'City'] === NULL
				) {
					$typesCountry[] = $type;
					continue;
				}

				foreach($address as $property) {
					$values[$property] = $eUser[$property];
				}

			}

		}

		if($values !== []) {

			Customer::model()
				->whereUser($eUser)
				->update($values);

		}

		foreach($typesCountry as $type) {
			self::updateCountry($eUser, $type);
		}

	}

	/**
	 * Un compte sans adresse, ni avant ni après l'écriture, n'efface pas celle que la structure a saisie
	 * sur la fiche : seul son pays suit, sur les fiches sans adresse. Le pays de facturation d'une fiche
	 * sans adresse de facturation est celui de sa livraison (`CustomerLib::update()`), que le compte ne
	 * change que s'il en a une.
	 */
	private static function updateCountry(\user\User $eUser, string $type): void {

		$eUser->expects(['deliveryCity']);

		Customer::model()
			->whereUser($eUser)
			->where($type.'City', NULL)
			->whereDeliveryCity(NULL, if: $eUser->hasDeliveryAddress() === FALSE)
			->update([
				$type.'Country' => $eUser[$type.'Country']
			]);

	}

}
?>
