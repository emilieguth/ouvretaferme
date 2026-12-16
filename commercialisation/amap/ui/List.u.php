<?php
namespace amap;

/**
 * Les AMAP qu'une ferme livre, côté ferme.
 *
 * La forme est celle de la liste des boutiques (`shop\ShopManageUi::getList()`) : une ligne par
 * collectif, cliquable en entier, logo, nom, commune. C'est la même question posée au même endroit
 * du produit — « qu'est-ce que je livre, et où j'entre pour le suivre » —, elle se lit donc pareil.
 *
 * Chaque carte dit en plus la prochaine date tenue et l'état de ses ventes, dans les mots de la
 * bande de la fiche. Rien ne s'y lit : la page pose tout sur le rattachement
 * (`ProducerLib::fillDistributionNext()`).
 */
class ListUi {

	public static function url(\structure\Structure $eStructureProducer): string {
		return '/ferme/'.$eStructureProducer['id'].'/amap';
	}

	/**
	 * L'adresse d'une AMAP se prend à la ligne de rattachement et non à la structure : c'est elle
	 * qui dit que cette ferme-ci livre cette AMAP-là, et elle seule que la page sait relire bornée.
	 *
	 * La chaîne de requête s'assemble depuis les arguments non vides : posés chacun avec son propre
	 * `?`, deux d'entre eux donneraient une adresse dont le second argument ne se lit pas. L'ancre
	 * reste à l'appelant, qui la concatène donc après la requête.
	 */
	public static function urlAmap(\structure\Structure $eStructureProducer, Producer $eProducer, string $success = '', string $origin = ''): string {

		$arguments = array_filter([
			'success' => $success,
			'origin' => $origin
		], fn(string $value) => $value !== '');

		return self::url($eStructureProducer).'/'.$eProducer['id'].($arguments === [] ? '' : '?'.http_build_query($arguments));

	}

	public static function urlJoin(\structure\Structure $eStructureProducer): string {
		return '/amap/index:join?id='.$eStructureProducer['id'];
	}

	public function getTitle(\Collection $cProducer): string {
		return \main\DesignUi::getPageHeader(s("AMAP").($cProducer->empty() ? '' : ' '.\main\DesignUi::getCounter($cProducer->count())));
	}

	/**
	 * `$archived` dit que la structure a un rattachement archivé dans une AMAP encore ouverte
	 * (`ProducerLib::hasArchivedInActiveAmap()`), lu seulement quand elle n'en livre aucune.
	 */
	public function getList(\structure\Structure $eStructureProducer, \Collection $cProducer, bool $archived = FALSE): string {

		if($cProducer->empty()) {
			return $this->getEmpty($archived);
		}

		$h = '<div class="util-cards util-cards-2 mb-2">';

			foreach($cProducer as $eProducer) {

				$eStructureAmap = $eProducer['amap'];
				$eDistribution = $eProducer['eDistributionNext'];

				$accent = $eDistribution->empty() ? '' : DistributionUi::getHeldDeckAccent($eDistribution);

				// `util-deck-top` cale le corps en haut de la tête : les têtes d'une rangée ne portent pas
				// le même nombre de figures (aucune sans date, une seconde avec un créneau), et la grille
				// les étire à la même hauteur, donc sans lui le titre de la plus courte descendrait au
				// milieu.
				$h .= '<a href="'.self::urlAmap($eStructureProducer, $eProducer).'" class="util-deck util-deck-top'.$accent.'">';

					$h .= \main\DesignUi::getDeckHeadVisual(
						self::getLogo($eStructureAmap),
						encode($eStructureAmap['name']),
						[
							// Le paragraphe ne se rend pas sans commune : la date de rattachement en est
							// partie (elle reste sur la fiche), et un `<p>` vide garderait sa marge.
							($eStructureAmap['legalCity'] === NULL) ? '' : \Asset::icon('geo-fill').' '.encode($eStructureAmap['legalCity']),
							($eProducer['requestsWaiting'] > 0) ? \Asset::icon('arrow-left-right').' '.p("{value} demande sur une souscription à traiter", "{value} demandes sur des souscriptions à traiter", $eProducer['requestsWaiting']) : '',
							($eProducer['placesToOffer'] > 0) ? \Asset::icon('door-open').' '.p("{value} place à proposer", "{value} places à proposer", $eProducer['placesToOffer']) : ''
						],
						'chevron-right',
						more: $eDistribution->empty() ? '' : '<div class="util-deck-figures">'.$this->getNextFigures($eDistribution).'</div>'
					);

					// Pendant la mise en route, la bande dit l'étape en cours, ses dates puis son contrat
					// (`StartUi::getProducerState()`). Dès le contrat publié, les ventes reprennent la
					// bande : c'est là que les commandes s'ouvrent.
					//
					// Sans date, la bande dit le vide comme celle de la liste des boutiques
					// (`shop\ShopManageUi::getList()`) : une même liste de cartes le dit d'une seule
					// façon d'un écran à l'autre. Une AMAP qui a des distributions à venir dit que la
					// structure n'en livre aucune, et une AMAP sans calendrier qu'elle n'en a aucune.
					if($eProducer['start'] !== NULL and $eProducer['start']['done']['contract'] === FALSE) {
						$h .= '<div class="util-deck-band util-deck-band-state">'.StartUi::getProducerState($eProducer).'</div>';
					} else if($eDistribution->empty()) {
						$band = ($eProducer['distributionsDesignable'] === 0)
							? s("Aucune distribution à venir")
							: s("Vous ne livrez aucune des distributions à venir");
						$h .= '<div class="util-deck-band util-deck-band-state">'.$band.'</div>';
					} else {
						$h .= DistributionUi::getSalesBand($eDistribution);
					}

				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La prochaine date tenue et son créneau, dans les mots du titre d'une date
	 * (`DistributionUi::getDistributionTitle()`).
	 *
	 * Le créneau disparaît quand il n'existe pas, plutôt que d'afficher un vide, comme sur la fiche
	 * (`DistributionUi::getSlotFigure()`).
	 */
	protected function getNextFigures(Distribution $eDistribution): string {

		$h = \main\DesignUi::getDeckFigure(s("Prochaine"), DistributionUi::getDistributionTitle($eDistribution));
		$h .= DistributionUi::getSlotFigure($eDistribution);

		return $h;

	}

	/**
	 * Ce que l'état vide ne fait pas : proposer de rejoindre une AMAP.
	 *
	 * Le rattachement ne part jamais de la ferme, il part de l'invitation que le bureau envoie
	 * (R-77, et la seule voie d'écriture d'une ligne `amapProducer`, `structure\InviteLib::accept()`).
	 * Coller le lien reçu se fait depuis la mise en route (`join()`), qui mène à cette invitation.
	 */
	protected function getEmpty(bool $archived): string {

		// `util-block-empty` et non `util-block-cta` : le second appelle un geste de la ferme, et une
		// ferme ne rejoint pas une AMAP d'elle-même, c'est l'AMAP qui invite (R-77, tranché à C3). Une
		// structure archivée dans une AMAP, partie ou sortie, y revient de même, par le bureau.
		return \main\DesignUi::getBlockEmpty(
			$archived ? s("Vous ne livrez plus aucune AMAP") : s("Vous ne livrez aucune AMAP"),
			$archived ? s("Une AMAP vous fait revenir en vous réactivant ou en vous invitant de nouveau.") : self::getJoinRule().' '.s("L'AMAP apparait ensuite ici.")
		);

	}

	/**
	 * Rejoindre une AMAP, demandé depuis le déroulant d'une AMAP ou la mise en route de la structure :
	 * le rattachement part toujours de l'invitation du bureau (R-77), et le panneau reçoit le lien
	 * qu'elle a envoyé, pour le producteur qui a quitté la page d'invitation sans accepter. Il mène à
	 * cette page, qui seule accepte.
	 */
	public function join(\structure\Structure $eStructureProducer): \Panel {

		$form = new \util\FormUi();

		$h = '<p>'.self::getJoinRule().'</p>';

		$h .= $form->openAjax('/amap/index:doJoin');

			$h .= $form->hidden('id', $eStructureProducer);

			$h .= $form->group(
				s("Lien ou code de l'invitation"),
				$form->inputGroup(
					$form->text('invitation', NULL, ['placeholder' => s("Collez le lien reçu")]).
					$form->submit(s("Continuer"))
				)
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-amap-join',
			title: s("Rejoindre une AMAP"),
			body: $h
		);

	}

	/**
	 * La phrase est partagée par l'état vide de la liste et par le panneau, pour que les deux disent
	 * la même règle avec les mêmes mots.
	 */
	protected static function getJoinRule(): string {
		return s("L'AMAP vous invite en vous envoyant un lien, puis vous choisissez la structure qui la livrera.");
	}

	/** Le logo d'une AMAP à la taille d'un `util-icon`, 2,5 rem, celle des cartes voisines. */
	public static function getLogo(\structure\Structure $eStructureAmap): string {
		return \structure\StructureUi::getLogo($eStructureAmap, '2.5rem', 'util-icon-round');
	}

	/**
	 * Le même hors de l'application, dans l'espace d'un adhérent : le logo que l'AMAP a déposé, sinon
	 * l'icône du collectif, à la même taille.
	 */
	public static function getRealLogo(\structure\Structure $eStructureAmap): string {

		if($eStructureAmap['logo'] === NULL) {
			return '<div class="util-icon util-icon-round util-icon-amap">'.\Asset::icon('people-fill').'</div>';
		}

		return \structure\StructureUi::getRealLogo($eStructureAmap, '2.5rem', 'util-icon-round');

	}

}
?>
