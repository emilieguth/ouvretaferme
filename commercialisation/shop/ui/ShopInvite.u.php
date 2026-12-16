<?php
namespace shop;

class ShopInviteUi {

	public function create(\structure\Invite $eInvite): \Panel {

		$eStructure = $eInvite['structure'];
		$eShop = $eInvite['eShop'];

		$form = new \util\FormUi();

		$h = $form->openAjax('/shop/shopInvite:doCreate', ['id' => 'invite-create']);

			$h .= $form->hidden('shop', $eShop);

			$description = '<div class="util-block-info">';
				$description .= '<p>'.s("Vous allez créer un lien pour inviter un producteur à vendre sur {value}. Il l'acceptera au nom de l'une de ses structures.", '<b>'.encode($eShop['name']).'</b>').'</p>';
				$description .= '<h4>'.s("Un producteur invité pourra :").'</h4>';
				$description .= '<ul>';
					$description .= '<li>'.s("Proposer ses catalogues de produits sur la boutique").'</li>';
					$description .= '<li>'.s("Consulter les commandes de la boutique et préparer les siennes").'</li>';
				$description .= '</ul>';
				$description .= '<h4>'.s("Un producteur invité ne pourra pas :").'</h4>';
				$description .= '<ul>';
					$description .= '<li>'.s("Organiser de nouvelles livraisons sur la boutique").'</li>';
					$description .= '<li>'.s("Configurer ou supprimer la boutique").'</li>';
					$description .= '<li>'.s("Accéder à votre structure {value}", encode($eStructure['name'])).'</li>';
				$description .= '</ul>';
			$description .= '</div>';

			$h .= $form->group(content: $description);

			if(
				$eShop['paymentCard'] and
				$eShop->acceptSharedCard()
			) {
				$h .= $form->group(content: '<div class="util-block-todo"><p>'.s("La carte bancaire est activée sur cette boutique. Si le producteur que vous invitez n'a pas relié son compte Stripe en 1 clic, son arrivée la désactive, et vous la réactivez une fois son compte relié.").'</p></div>');
			}

			$h .= $form->dynamicGroup($eInvite, 'expiresAt');
			$h .= $form->dynamicGroup($eInvite, 'email');
			$h .= $form->dynamicGroup($eInvite, 'limit');

			$h .= $form->group(
				content: $form->submit(s("Créer l'invitation"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-producer-invite',
			title: s("Inviter un producteur"),
			subTitle: \structure\StructureUi::getPanelHeader($eStructure),
			body: $h
		);

	}

}
?>
