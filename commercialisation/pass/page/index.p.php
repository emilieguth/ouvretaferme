<?php
/**
 * La console des abonnements d'une structure : les tuiles des prochaines dates, puis une section par offre avec ses
 * abonnés en cours. La fonctionnalité Abonnements ouvre l'entrée du menu ; la console reste servie tant qu'un
 * abonnement souscrit a une livraison à faire.
 */
new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		if(\pass\PassSetting::isActive($data->eStructure) === FALSE) {
			throw new NotExistsAction();
		}

	})
	->get('/ferme/{id}/abonnements', function($data) {

		$data->eStructure->validate('canSelling');

		// Une offre archivée qui a des abonnés en cours reste sous les actives, ses dates fermées comptées par la tuile ;
		// les autres vont dans le pli des archivées
		$cOfferArchived = \pass\OfferLib::getArchivedByStructure($data->eStructure);

		$data->cOffer = \pass\OfferLib::getByStructure($data->eStructure);
		$data->ccPass = \pass\PassLib::getByOffers(new Collection($data->cOffer->getArrayCopy() + $cOfferArchived->getArrayCopy()));

		$data->cOfferArchived = $cOfferArchived->find(fn(\pass\Offer $e) => $data->ccPass->offsetExists($e['id']) === FALSE);

		foreach($cOfferArchived as $eOffer) {
			if($data->ccPass->offsetExists($eOffer['id'])) {
				$data->cOffer[$eOffer['id']] = $eOffer;
			}
		}

		// Sous le filtre « Reste dû », la console ne garde que les abonnés qui doivent, terminés et résiliés compris, sans
		// le pli des offres archivées. Sans filtre, le reste dû des seuls abonnés en cours donne leur pastille.
		$data->owedOnly = (GET('filter') === 'owed');

		// Les tuiles des dates comptent toutes les offres, filtre ou non
		$cOfferAll = $data->cOffer;

		if($data->owedOnly) {
			[$data->cOffer, $data->ccPass, $data->cPassEnded, $data->owed] = \pass\PassLib::getOwed($data->eStructure, $data->cOffer, $data->ccPass);
			$data->cOfferArchived = new Collection();
		} else {
			\pass\PaymentLib::fillLate($data->ccPass);
			$data->cPassEnded = new Collection();
			$data->owed = 0.0;
		}

		\pass\PassLib::fillNextClosed($data->cOffer, $data->ccPass);
		$data->lateDates = \pass\DeliveryLib::getLateDates($data->eStructure, $cOfferAll);
		$data->nextDates = \pass\DeliveryLib::getNextDates($data->eStructure, $cOfferAll);

		// La saisie de la recherche d'un abonné, que `PassSearch` garde dans l'adresse
		$data->search = GET('search', default: '');

		// Quand tous les abonnés d'une offre ont la même prochaine livraison, l'offre la dit une fois.
		foreach($data->cOffer as $eOffer) {

			$next = $data->ccPass->offsetExists($eOffer['id']) ? array_values(array_unique($data->ccPass[$eOffer['id']]->getColumn('next'))) : [];
			$eOffer['nextCommon'] = (count($next) === 1 and $eOffer->isCount() === FALSE) ? $next[0] : NULL;

		}

		$data->canCreate = new \pass\Offer(['structure' => $data->eStructure])->assertCreate();

		throw new ViewAction($data);

	});
?>
