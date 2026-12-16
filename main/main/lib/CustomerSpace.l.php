<?php
namespace main;

/**
 * L'espace client d'un utilisateur : les producteurs chez qui il commande, en AMAP, en boutique et en
 * vente directe, avec ses dernières commandes et ses dernières factures.
 *
 * `/mes-commandes` le rend, et l'accueil `/` aussi quand la communauté n'est pas ouverte au compte
 * (`$data->hasCommunityHome`) : les deux routes préparent la même donnée par `load()`. L'accueil communautaire ne
 * rend que les invitations, qu'il lit par `loadInvites()`.
 */
class CustomerSpaceLib {

	/**
	 * Tout ce que l'espace client montre vient de la commercialisation, ventes, boutiques et AMAP, que la version
	 * publique n'installe pas : elle n'a pas d'espace client.
	 */
	public static function load(\stdClass $data): void {

		self::loadInvites($data);

		if(\structure\StructureSetting::hasCommercialisationApp()) {

			$data->customerSpace = array_replace(
				$data->customerSpace + [
					'cPass' => \pass\PassLib::getByUser($data->eUserOnline),
					'cSaleBasket' => \pass\PassLib::getBasketsByUser($data->eUserOnline)
				],
				\selling\CustomerLib::getSpaceByUser($data->eUserOnline)
			);

		}

	}

	/**
	 * Ce que l'accueil communautaire lit de l'espace client : les invitations à s'abonner d'une AMAP, qu'il montre en tête
	 * avec celles des structures, et les demandes d'adhésion, qui en écartent une invitation en double (`filterInvites()`).
	 * Le reste de l'espace client est sur Mes commandes.
	 */
	public static function loadInvites(\stdClass $data): void {

		if(\structure\StructureSetting::hasCommercialisationApp()) {

			$data->customerSpace = [
				'cMembershipRequest' => \amap\MembershipRequestLib::getByUser($data->eUserOnline),
				'cSubscriptionInvitation' => \amap\SubscriptionInvitationLib::getSentByUser($data->eUserOnline)
			];

		} else {
			$data->customerSpace = [];
		}

	}

	/**
	 * Une fiche client rattachée au compte, chez un producteur : les fiches vivent dans la commercialisation.
	 */
	public static function hasCustomer(\user\User $eUser): bool {

		return (
			\structure\StructureSetting::hasCommercialisationApp() and
			\selling\CustomerLib::countByUser($eUser) > 0
		);

	}

	/**
	 * Une carte de l'espace client peut déjà mener à la fiche client qu'une invitation rattacherait :
	 * l'invitation en serait alors une seconde entrée. C'est le cas de la carte d'une demande d'adhésion
	 * acceptée, qui mène à la fiche client que l'invitation créée par l'acceptation rattacherait.
	 */
	public static function filterInvites(\Collection $cInvite, array $customerSpace): \Collection {

		$inviteIds = \selling\CustomerInviteLib::getInviteIdsByCustomers($cInvite, $customerSpace['cMembershipRequest']->getColumnCollection('customer')->getIds());

		return $cInvite->find(fn(\structure\Invite $eInvite) => in_array($eInvite['id'], $inviteIds, TRUE) === FALSE);

	}

}
?>
