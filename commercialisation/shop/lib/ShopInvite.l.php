<?php
namespace shop;

/**
 * Le lien entre une invitation de producteur et la boutique collective qu'elle propose de rejoindre. Il
 * vit ici et non sur structure\Invite, l'invitation se tenant sans boutique dans la version publique.
 */
class ShopInviteLib extends ShopInviteCrud {

	public static function getProducersByShop(Shop $eShop): \Collection {

		$mShopInvite = ShopInvite::model()
			->select('invite')
			->whereShop($eShop);

		$cInvite = \structure\Invite::model()
			->select(\structure\Invite::getSelection())
			->whereId('IN', $mShopInvite->getSql())
			->whereType(\structure\Invite::PRODUCER)
			->whereStatus(\structure\Invite::PENDING)
			// Une invitation épuisée reste PENDING jusqu'à son nettoyage (`InviteLib::clean()`) : elle a servi, il n'y a plus personne à attendre ni d'invitation à annuler.
			->or(
				fn() => $this->whereLimit(NULL),
				fn() => $this->whereLimit('>', new \Sql(\structure\Invite::model()->field('used'))),
			)
			->sort(['createdAt' => SORT_ASC])
			->getCollection();

		foreach($cInvite as $eInvite) {
			$eInvite['eShop'] = $eShop;
		}

		return $cInvite;

	}

	/**
	 * La boutique de chaque invitation de producteur de `$cInvite`, que les écrans et les e-mails de
	 * l'invitation nomment.
	 */
	public static function fillShopByInvites(\Collection $cInvite): void {

		$cInviteProducer = $cInvite->find(fn(\structure\Invite $eInvite) => $eInvite['type'] === \structure\Invite::PRODUCER, clone: FALSE);

		if($cInviteProducer->empty()) {
			return;
		}

		$cShopInvite = ShopInvite::model()
			->select([
				'invite',
				'shop' => ['name', 'fqn', 'shared', 'status', 'structure']
			])
			->whereInvite('IN', $cInviteProducer)
			->getCollection(index: 'invite');

		foreach($cInviteProducer as $eInvite) {
			$eInvite['eShop'] = $cShopInvite->offsetExists($eInvite['id']) ? $cShopInvite[$eInvite['id']]['shop'] : new Shop();
		}

	}

	public static function createByInvite(\structure\Invite $eInvite): void {

		$eInvite->expects(['id', 'structure', 'eShop']);

		self::create(new ShopInvite([
			'structure' => $eInvite['structure'],
			'invite' => $eInvite,
			'shop' => $eInvite['eShop']
		]));

	}

	public static function deleteByInvite(\structure\Invite $eInvite): void {

		$cShopInvite = ShopInvite::model()
			->select('id')
			->whereInvite($eInvite)
			->getCollection();

		foreach($cShopInvite as $eShopInvite) {
			self::delete($eShopInvite);
		}

	}

}
?>
