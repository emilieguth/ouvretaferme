<?php
namespace shop;

class HeaderUi {

	public static function getShop(\structure\Structure $eStructure, Shop $eShopCurrent, \Collection $ccShop): string {

		$pages = [
			['title' => s("Les boutiques")]
		];

		foreach($ccShop as $key => $cShop) {

			if($cShop->empty()) {
				continue;
			}

			if($key === 'admin') {
				$pages[] = ['subtitle' => s("Administrateur")];
			} else if($key === 'selling' and $ccShop['admin']->notEmpty()) {
				$pages[] = ['subtitle' => s("Producteur")];
			}

			foreach($cShop as $eShop) {

				if($eShop['status'] === Shop::DELETED) {
					continue;
				}

				$label = encode($eShop['name']);

				if($eShop['shared']) {
					$label .= ' <span class="badge badge-primary">'.ShopUi::getSharedLabel($eShop).'</span>';
				}

				$pages[] = [
					'url' => ShopUi::adminUrl($eStructure, $eShop),
					'label' => $label,
					'selected' => ($eShop->is($eShopCurrent))
				];

			}

		}

		if(new Shop(['structure' => $eStructure, 'shared' => NULL])->assertCreate()) {
			$pages[] = NULL;
			$pages[] = [
				'url' => '/shop/:create?structure='.$eStructure['id'],
				'label' => \Asset::icon('plus-circle').' '.s("Nouvelle boutique"),
				'selected' => FALSE
			];
		}

		// L'état se dit dans les deux sens : sans pastille quand la boutique est ouverte, la tête perdrait une ligne au
		// téléphone à chaque réouverture, et ce qui suit remonterait sous le doigt qui vient de basculer l'interrupteur.
		// Une boutique supprimée ne porte aucune pastille, son écran le dit déjà, même quand l'AMAP a éteint sa fonction boutique.
		$state = '';

		if($eShopCurrent->isDeleted() === FALSE) {

			if($eShopCurrent->isClosedToCustomers()) {
				$state = '<span class="btn btn-badge btn-sm btn-readonly badge badge-neutral badge-dot">'.s("Fermée").'</span>';
			} else if($eShopCurrent->isOpen()) {
				$state = '<span class="btn btn-badge btn-sm btn-readonly badge badge-success badge-dot">'.s("Ouverte").'</span>';
			}

		}

		$settings = '';

		if($eShopCurrent->assertWrite()) {

			$items = '<a href="/shop/configuration:update?id='.$eShopCurrent['id'].'" class="dropdown-item">'.s("Paramétrer la boutique").'</a>';

			$items .= '<a href="'.ShopUi::url($eShopCurrent).'?customize=1" class="dropdown-item">'.s("Personnaliser l'apparence de la boutique").ShopUi::getDesignStamp($eShopCurrent, menu: TRUE).'</a>';
			$items .= '<a href="/shop/:website?id='.$eShopCurrent['id'].'&structure='.$eStructure['id'].'" class="dropdown-item">'.s("Intégrer la boutique sur un site internet").'</a>';
			$items .= '<a href="'.\structure\StructureUi::urlCommunicationsContact($eStructure).'?shop='.$eShopCurrent['id'].'&source=shop" class="dropdown-item">'.s("Obtenir les adresses e-mail des clients").'</a>';

			$danger = '';

			if($eShopCurrent->acceptShare()) {
				$danger .= '<a href="/shop/:share?id='.$eShopCurrent['id'].'" class="dropdown-item">'.s("Accueillir d'autres producteurs").'</a>';
			}

			if($eShopCurrent->acceptUnshare()) {
				$danger .= '<a href="/shop/:unshare?id='.$eShopCurrent['id'].'" class="dropdown-item">'.s("Revenir à une boutique personnelle").'</a>';
			}

			if($eShopCurrent->assertDelete()) {
				$danger .= '<a data-ajax="/shop/:doDelete" post-id="'.$eShopCurrent['id'].'" class="dropdown-item" data-confirm="'.s("Voulez-vous réellement supprimer de manière irréversible cette boutique ? Les ventes qui ont eu lieu dans la boutique ne seront pas supprimées.").'">'.s("Supprimer la boutique").'</a>';
			}

			if($danger !== '') {
				$items .= '<div class="dropdown-divider"></div>';
				$items .= '<div class="dropdown-subtitle">'.\Asset::icon('exclamation-circle').'  '.s("Zone de danger").'  '.\Asset::icon('exclamation-circle').'</div>';
				$items .= $danger;
			}

			$settings = \main\DesignUi::getGear($items, encode($eShopCurrent['name']));

		}

		return \main\DesignUi::getPageHeader(
			encode($eShopCurrent['name']),
			logo: new ShopLogoUi()->getCamera($eShopCurrent, size: '3rem'),
			state: $state,
			pages: new \main\DesignUi()->getPages($pages, html: TRUE),
			settings: $settings
		);

	}
}
?>
