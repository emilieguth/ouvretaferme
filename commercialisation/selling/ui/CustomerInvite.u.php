<?php
namespace selling;

class CustomerInviteUi {

	public function create(\structure\Invite $eInvite): \Panel {

		$eCustomer = $eInvite['eCustomer'];
		$isAmap = $eInvite['structure']->isAmap();

		$resend = (
			$isAmap and
			$eInvite['eInvitePending']->notEmpty() and
			$eInvite['eInvitePending']->acceptExpired()
		);

		if($resend) {
			$title = s("Renvoyer l'invitation");
			$submit = s("Renvoyer l'invitation");
		} else if($isAmap) {
			$title = s("Inviter à rejoindre l'AMAP");
			$submit = s("Inviter");
		} else {
			$title = s("Inviter un client à créer un compte");
			$submit = s("Inviter le client");
		}

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->openAjax('/selling/customerInvite:doCreate');

			$h .= $form->hidden('customer', $eCustomer);

			$description = '<div class="util-block-info">';
				if($isAmap) {
					// Sous circuitscourts.fr, le nom du logiciel n'est pas celui du site où l'adhérent arrivera.
					$description .= '<p>'.(\Lime::isSessionHost(\Lime::getServerName())
						? s("En invitant cet adhérent à rejoindre l'AMAP, vous lui permettrez de retrouver depuis son accueil :")
						: s("En invitant cet adhérent à rejoindre l'AMAP sur {siteName}, vous lui permettrez de retrouver depuis son accueil :")).'</p>';
					$description .= '<ul>';
						$description .= '<li>'.s("Les points de retrait et les producteurs de l'AMAP").'</li>';
						$description .= '<li>'.s("Ses coordonnées, qu'il pourra tenir à jour lui-même").'</li>';
					$description .= '</ul>';
					$description .= '<p>'.s("Il recevra un e-mail lui donnant les instructions à suivre, et devra les réaliser dans un délai de {value} jours.", \structure\StructureSetting::INVITE_CUSTOMER_DELAY).'</p>';
					if($resend) {
						$description .= '<p>'.s("L'invitation envoyée le {date} ne sera plus valable.", ['date' => \util\DateUi::numeric($eInvite['eInvitePending']['createdAt'], \util\DateUi::DATE)]).'</p>';
					}
				} else {
					$description .= '<p>'.s("En invitant un client à créer un compte client sur {siteName}, vous lui permettrez d'accéder aux données le concernant :").'</p>';
					$description .= '<ul>';
						$description .= '<li>'.s("Ses commandes passées et futures").'</li>';
						$description .= '<li>'.s("Ses données personnelles (numéro de téléphone, adresse de livraison...)").'</li>';
					$description .= '</ul>';
					$description .= '<p>'.s("Pour permettre à ce client de créer son compte, saisissez son adresse e-mail. Il recevra un e-mail lui donnant les instructions à suivre, et devra les réaliser dans un délai de {value} jours.", \structure\StructureSetting::INVITE_CUSTOMER_DELAY).'</p>';
				}
			$description .= '</div>';

			$h .= $form->group(content: $description);

			if($isAmap === FALSE) {
				$h .= $form->group(s("Nom du client"), '<b>'.encode($eCustomer->getName()).'</b>');
			}

			$h .= $form->dynamicGroup($eInvite, 'email');

			$h .= $form->group(
				content: $form->submit($submit, ['data-waiter' => s("Invitation en cours...")])
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-customer-invite',
			title: $title,
			subTitle: $isAmap ? encode($eCustomer->getName()) : NULL,
			body: $h
		);

	}

}
?>
