<?php
new Page()
	->get('/paiement', function($data) {

		$eLink = \payment\LinkLib::getByPublicReference(GET('id', '?string', NULL));

		$data->eDateEnrollmentSale = ($eLink->notEmpty() and $eLink['source'] === \payment\Link::SALE)
			? \payment\DateEnrollmentSaleLib::getForPublic($eLink['sale'])
			: new \payment\DateEnrollmentSale();

		if(
			$data->eDateEnrollmentSale->notEmpty() and
			$eLink['status'] !== \payment\Link::PAID
		) {
			$data->eLink = $eLink->validate('acceptPublicPending');
		} else {
			$data->eLink = $eLink->validate('acceptPublic');
		}

		$data->eCommunity = new \structure\Community();

		// Ce que l'écran de retour d'une place dit de la suite : avant l'avis de paiement, l'adresse
		// où l'actualiser, construite depuis le lien ; ensuite le rappel d'avant la date, et le
		// compte à l'adresse d'une ligne sans accusé, où se connecter pour la voir
		if($data->eDateEnrollmentSale->notEmpty()) {

			if($eLink['status'] !== \payment\Link::PAID) {
				$data->eLink['urlPublic'] = '/paiement?id='.urlencode(\payment\LinkLib::getPublicReference($eLink));
			} else {

				$eDateEnrollment = $data->eDateEnrollmentSale['dateEnrollment'];
				$eDateEnrollment['remindAhead'] = \learning\DateEnrollmentLib::isRemindAhead($eDateEnrollment);

				if($eDateEnrollment['mailedAt'] === NULL) {
					\learning\DateEnrollmentLib::fillAccount($eDateEnrollment);
					$data->eCommunity = $data->eLink['sale']['structure']->community();
				}

			}

		}

		throw new ViewAction($data);

	});
?>
