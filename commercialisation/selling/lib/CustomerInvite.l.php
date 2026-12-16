<?php
namespace selling;

/**
 * Le lien entre une invitation de client et la fiche qu'elle rattache au compte qui l'accepte. Il vit
 * ici et non sur structure\Invite, l'invitation se tenant sans module de vente dans la version
 * publique.
 */
class CustomerInviteLib extends CustomerInviteCrud {

	public static function getByCustomer(Customer $eCustomer): \structure\Invite {

		$eCustomer->expects(['structure']);

		$mCustomerInvite = CustomerInvite::model()
			->select('invite')
			->whereCustomer($eCustomer);

		return \structure\Invite::model()
			->select(\structure\Invite::getSelection())
			->whereStructure($eCustomer['structure'])
			->whereId('IN', $mCustomerInvite->getSql())
			->whereStatus(\structure\Invite::PENDING)
			->get();

	}

	public static function getCustomerByInvite(\structure\Invite $eInvite): Customer {

		$eCustomerInvite = CustomerInvite::model()
			->select([
				'customer' => CustomerElement::getSelection()
			])
			->whereInvite($eInvite)
			->get();

		return $eCustomerInvite->empty() ? new Customer() : $eCustomerInvite['customer'];

	}

	/**
	 * L'invitation encore valable de chaque fiche, vide pour une fiche qui n'en a pas.
	 */
	public static function fillValidByCustomers(\Collection $cCustomer): void {

		$mInvite = new \structure\InviteModel()
			->select('id')
			->whereStatus(\structure\Invite::PENDING)
			->or(
				fn() => $this->whereLimit(NULL),
				fn() => $this->whereLimit('>', new \Sql(\structure\Invite::model()->field('used'))),
			)
			->or(
				fn() => $this->whereExpiresAt(NULL),
				fn() => $this->whereExpiresAt('>=', new \Sql('CURDATE()')),
			);

		$cCustomerInvite = CustomerInvite::model()
			->select([
				'customer',
				'invite' => \structure\Invite::getSelection()
			])
			->whereCustomer('IN', $cCustomer)
			->whereInvite('IN', $mInvite->getSql())
			->getCollection(index: 'customer');

		foreach($cCustomer as $eCustomer) {
			$eCustomer['invite'] = $cCustomerInvite->offsetExists($eCustomer['id']) ? $cCustomerInvite[$eCustomer['id']]['invite'] : new \structure\Invite();
		}

	}

	/**
	 * Les invitations de `$cInvite` dont la fiche est parmi `$customers`.
	 */
	public static function getInviteIdsByCustomers(\Collection $cInvite, array $customers): array {

		if($cInvite->empty() or $customers === []) {
			return [];
		}

		return CustomerInvite::model()
			->select('invite')
			->whereInvite('IN', $cInvite)
			->whereCustomer('IN', $customers)
			->getCollection()
			->getColumnCollection('invite')
			->getIds();

	}

	/**
	 * Une fiche n'a qu'une invitation qui court : les précédentes s'effacent avant que la nouvelle
	 * s'écrive. Une fiche qui a déjà un compte ne s'invite plus, et l'invitation ne s'écrit pas.
	 */
	public static function prepareInvite(\structure\Invite $eInvite): bool {

		$eInvite->expects(['eCustomer']);

		if(Customer::model()
			->whereUser(NULL)
			->exists($eInvite['eCustomer']) === FALSE) {
			return FALSE;
		}

		$cCustomerInvite = CustomerInvite::model()
			->select('invite')
			->whereCustomer($eInvite['eCustomer'])
			->getCollection();

		foreach($cCustomerInvite as $eCustomerInvite) {
			\structure\InviteLib::delete($eCustomerInvite['invite']);
		}

		$eInvite['expiresAt'] = new \Sql('CURDATE() + INTERVAL '.\structure\StructureSetting::INVITE_CUSTOMER_DELAY.' DAY');

		return TRUE;

	}

	public static function createByInvite(\structure\Invite $eInvite): void {

		$eInvite->expects(['id', 'structure', 'eCustomer']);

		self::create(new CustomerInvite([
			'structure' => $eInvite['structure'],
			'invite' => $eInvite,
			'customer' => $eInvite['eCustomer']
		]));

	}

	public static function updateCustomer(Customer $eCustomerFrom, Customer $eCustomerTo): void {

		// Écriture de masse : chaque invitation de la fiche absorbée passe à la fiche conservée
		CustomerInvite::model()
			->whereCustomer($eCustomerFrom)
			->update(['customer' => $eCustomerTo]);

	}

	public static function deleteByInvite(\structure\Invite $eInvite): void {

		$cCustomerInvite = CustomerInvite::model()
			->select('id')
			->whereInvite($eInvite)
			->getCollection();

		foreach($cCustomerInvite as $eCustomerInvite) {
			self::delete($eCustomerInvite);
		}

	}

	/**
	 * Une invitation reste acceptable à l'adresse où elle est partie, quelle que soit celle de la fiche
	 * (`structure\Invite::acceptEmail()`, puis `getCustomerByInvite()`) : celle qui attend encore à une
	 * autre adresse que celle de la fiche s'efface, sans quoi la personne de l'ancienne adresse
	 * rattacherait son compte à la fiche. Un lien sans adresse ne vise personne et reste.
	 *
	 * Seul un changement d'adresse efface : le formulaire de la fiche poste toujours `email`, et une
	 * fiche sans adresse peut porter une invitation partie à une adresse donnée à la main.
	 */
	public static function deleteByEmailChanged(Customer $eCustomer): void {

		$eCustomer->expects(['email', 'oldEmail']);

		if($eCustomer['email'] === $eCustomer['oldEmail']) {
			return;
		}

		$cCustomerInvite = CustomerInvite::model()
			->select([
				'invite' => ['email', 'status']
			])
			->whereCustomer($eCustomer)
			->getCollection();

		foreach($cCustomerInvite as $eCustomerInvite) {

			$eInvite = $eCustomerInvite['invite'];

			if(
				$eInvite->isPending() and
				$eInvite['email'] !== NULL and
				(
					$eCustomer['email'] === NULL or
					$eInvite->acceptEmail($eCustomer['email']) === FALSE
				)
			) {
				\structure\InviteLib::delete($eInvite);
			}

		}

	}

	public static function deleteByCustomer(Customer $eCustomer): void {

		$cCustomerInvite = CustomerInvite::model()
			->select('invite')
			->whereCustomer($eCustomer)
			->getCollection();

		foreach($cCustomerInvite as $eCustomerInvite) {
			\structure\InviteLib::delete($eCustomerInvite['invite']);
		}

	}

}
?>
