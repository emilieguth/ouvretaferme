<?php
namespace pass;

/**
 * Le côté client de l'abonnement : la souscription en ligne sur la page publique de la boutique (`page/public.p.php`),
 * dans les composants du panier de la boutique (le bloc « S'abonner », « Mon abonnement », le paiement et la
 * confirmation), puis les abonnements de son espace client.
 */
class SubscribeUi {

	public function __construct() {
		\Asset::js('pass', 'subscribe.js');
	}

	public static function url(\shop\Shop $eShop, Offer $eOffer, string $suffix = ''): string {
		return \shop\ShopUi::url($eShop).'/abonnement/'.$eOffer['id'].$suffix;
	}

	// Le bloc « S'abonner » de la page de la boutique, une carte par offre en vente (`OfferLib::getPublicByShop()`)
	public function getList(\shop\Shop $eShop, \Collection $cOffer): string {

		if($cOffer->empty()) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h3', \Asset::icon('arrow-repeat').' '.s("S'abonner"));

		$h .= '<div class="util-cards util-cards-2 mb-2">';

			foreach($cOffer as $eOffer) {

				$h .= '<a href="'.self::url($eShop, $eOffer).'" class="util-deck">';

					$h .= \main\DesignUi::getDeckHeadVisual(
						\product\ProductUi::getVignette($eOffer['cOfferProduct']->first()['product'], '2.5rem', public: TRUE),
						encode($eOffer['name']),
						self::getContentNames($eOffer),
						'chevron-right'
					);

					$h .= '<div class="util-deck-band">';
						$h .= '<div class="util-deck-figures">';
							$h .= \main\DesignUi::getDeckFigure(s("Livraisons"), self::getDeliveries($eOffer));
							$h .= \main\DesignUi::getDeckFigure(s("Prix de l'abonnement"), \util\TextUi::money($eOffer['publicPrice']));
						$h .= '</div>';
					$h .= '</div>';

				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	// Les livraisons d'une liste de dates à partir d'une première livraison, que le choix de la page reprend (`getStarts()`)
	private static function getListDeliveries(array $dates): string {

		if(count($dates) === 1) {
			return s("{value}, le {date}", ['value' => 1, 'date' => PassUi::getDate($dates[0])]);
		}

		return s("{value}, du {start} au {end}", [
			'value' => count($dates),
			'start' => \util\DateUi::textual($dates[0], PassUi::getDateFormat($dates[0])),
			'end' => \util\DateUi::textual($dates[count($dates) - 1], PassUi::getDateFormat($dates[count($dates) - 1])),
		]);

	}

	private static function getContentNames(Offer $eOffer): string {
		return implode(', ', $eOffer['cOfferProduct']->makeArray(fn(OfferProduct $eOfferProduct) => encode($eOfferProduct['product']->getName())));
	}

	// Le nombre de livraisons que la première date proposée donne, et leur rythme
	public static function getDeliveries(Offer $eOffer): string {

		$deliveries = $eOffer['publicDeliveries'];

		if($eOffer->isCount()) {
			return (string)$deliveries;
		}

		if($eOffer->isList()) {
			return self::getListDeliveries($eOffer['publicDates']);
		}

		$day = mb_strtolower(\util\DateUi::getDayName($eOffer['weekday']));

		return match($eOffer['frequency']) {
			Offer::W1 => s("{value}, chaque {day}", ['value' => $deliveries, 'day' => $day]),
			Offer::W2, Offer::W3, Offer::W4 => s("{value}, un {day} toutes les {weeks} semaines", ['value' => $deliveries, 'day' => $day, 'weeks' => substr($eOffer['frequency'], 1)]),
			Offer::M1 => s("{value}, chaque mois, un {day}", ['value' => $deliveries, 'day' => $day]),
		};

	}

	private function getTitle(Offer $eOffer): string {

		$h = '<h2>'.encode($eOffer['name']).'</h2>';

		$h .= '<div class="mb-2">';
			$h .= '<dl class="shop-summary shop-summary-2">';
				$h .= '<dt>'.s("Livraisons").'</dt>';
				// Les livraisons et le prix suivent la première livraison choisie (`PassSubscribe.changeStart()`)
				$h .= '<dd id="pass-subscribe-deliveries">'.self::getDeliveries($eOffer).'</dd>';
				$h .= '<dt>'.s("Prix de l'abonnement").'</dt>';
				$h .= '<dd class="pass-subscribe-price">'.\util\TextUi::money($eOffer['publicPrice']).'</dd>';
			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	// Sans compte, la souscription demande d'abord la connexion : l'abonnement se retrouve dans l'espace client
	public function getAuthenticate(Offer $eOffer, \user\User $eUser): string {

		$h = $this->getTitle($eOffer);

		$h .= '<div class="shop-block">';
			$h .= '<p class="mb-0">'.s("Pour vous abonner, connectez-vous à votre compte client.").'</p>';
		$h .= '</div>';

		$h .= '<div class="shop-identification">';
			$h .= '<div>';
				$h .= '<h2>'.s("Déjà inscrit ?").'</h2>';
				$h .= new \user\UserUi()->logInBasic();
			$h .= '</div>';
			$h .= '<div>';
				$h .= '<h2>'.s("Nouveau client ?").'</h2>';
				$h .= new \user\UserUi()->signUp('/inscription/client', $eUser, new \structure\Invite(), LIME_REQUEST, origin: 'shop');
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	public function getUnavailable(\shop\Shop $eShop): string {

		$h = '<div class="shop-block">';
			$h .= '<p>'.s("Cet abonnement n'est plus en vente.").'</p>';
			$h .= '<a href="'.\shop\ShopUi::url($eShop).'" class="btn btn-outline-secondary">'.encode($eShop['name']).'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * « Mon abonnement » : le contenu, la première livraison, le point ou l'adresse, le compte, puis la validation.
	 * Un client professionnel (`$private` à FALSE) lit le contenu, puis le refus de la souscription à la place du
	 * formulaire. Le client qui revient modifier son panier retrouve sa première livraison (`OfferLib::fillPublicStart()`)
	 * et son point `$ePointSelected`.
	 */
	public function getCreate(\shop\Shop $eShop, Offer $eOffer, \Collection $cPoint, \shop\Point $ePointSelected, \user\User $eUser, bool $private): string {

		$h = $this->getTitle($eOffer);

		$h .= \main\DesignUi::getTitle('h2', s("Contenu de chaque livraison"));
		$h .= '<div class="mb-2">';
			$h .= '<table class="table-unstyled stick-xs tr-bordered">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th colspan="2">'.s("Produit").'</th>';
						$h .= '<th class="text-end">'.s("Quantité").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';
					foreach($eOffer['cOfferProduct'] as $eOfferProduct) {
						$h .= '<tr>';
							$h .= '<td class="td-min-content">'.\product\ProductUi::getVignette($eOfferProduct['product'], '2rem', public: TRUE).'</td>';
							$h .= '<td class="basket-summary-product">'.encode($eOfferProduct['product']->getName()).'</td>';
							$h .= '<td class="text-end">'.\product\UnitUi::getValue($eOfferProduct['number'], $eOfferProduct['product']['unit'], TRUE).'</td>';
						$h .= '</tr>';
					}
				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		if($private === FALSE) {

			$h .= '<div class="shop-block">';
				$h .= '<p>'.AlertUi::getError('Pass::customer.shopPrivate').'</p>';
				$h .= '<a href="'.\shop\ShopUi::url($eShop).'" class="btn btn-outline-secondary">'.encode($eShop['name']).'</a>';
			$h .= '</div>';

			return $h;

		}

		$form = new \util\FormUi();

		$h .= $form->openAjax(self::url($eShop, $eOffer, ':doCreate'));

			$h .= $this->getStarts($form, $eOffer);

			if($cPoint->notEmpty()) {
				$h .= new \shop\PointUi()->getFieldPlace($eShop, $cPoint, $ePointSelected);
			} else {
				$h .= new \shop\BasketUi()->getAddress($eUser);
			}

			$h .= new \shop\BasketUi()->getAccount($eUser);

			$h .= \main\DesignUi::getTitle('h2', s("Valider mon abonnement de <span>{value}</span>", ['span' => '<span class="pass-subscribe-price">', 'value' => \util\TextUi::money($eOffer['publicPrice'])]));

			$h .= '<div>'.new \shop\BasketUi()->getTermsBasket($eShop).'</div>';

			$h .= $form->submit(s("Valider mon abonnement").' '.\Asset::icon('chevron-right'), ['class' => 'btn btn-lg btn-secondary']);

		$h .= $form->close();

		return $h;

	}

	// Le choix de la première livraison, dans la forme du choix du point de la même page (`\shop\PointUi::getPoints()`)
	private function getStarts(\util\FormUi $form, Offer $eOffer): string {

		if($eOffer->isCount()) {
			return '';
		}

		$starts = $eOffer['publicStarts'];

		if(
			count($starts) === 1 and
			count($starts[array_key_first($starts)]['dates']) === 1
		) {

			$date = array_key_first($starts);

			$h = $form->hidden('startAt', $date);
			$h .= '<div class="shop-block mb-2">';
				$h .= '<p class="mb-0">'.s("Il ne reste qu'une livraison, le {date}.", ['date' => PassUi::getDate($date)]).'</p>';
			$h .= '</div>';

			return $h;

		}

		$h = \main\DesignUi::getTitle('h2', s("Choisissez votre première livraison"));
		$h .= '<div class="shop-block point-place-wrapper mb-3" data-wrapper="startAt">';
			$h .= '<div class="point-list point-list-update">';

				foreach($starts as $start => $public) {

					$dates = $public['dates'];

					$h .= '<label class="point-element">';
						$h .= '<div class="point-name">';
							$h .= '<div class="point-update">';
								// Le prix suit la première livraison d'une liste, au prorata des livraisons qui restent, et le résumé de la page avec lui
								$h .= '<input type="radio" name="startAt" value="'.$start.'" '.($start === $eOffer['publicStart'] ? 'checked' : '').' data-price="'.encode(\util\TextUi::money($public['price'])).'" '.($eOffer->isList() ? 'data-deliveries="'.encode(self::getListDeliveries($dates)).'"' : '').' onchange="PassSubscribe.changeStart(this)"/>';
								$h .= '<div class="point-update-content">'.\Asset::icon('check-lg').'</div>';
							$h .= '</div>';
							$h .= '<div class="text-break">';
								$h .= '<h4>'.ucfirst(PassUi::getDate($start)).'</h4>';
								// Une liste finit à la même date pour toutes les lignes, que le résumé de la page dit déjà
								if($eOffer->isList() === FALSE) {
									$h .= '<div class="point-address">'.s("Dernière livraison le {date}", ['date' => PassUi::getDate(last($dates))]).'</div>';
								}
							$h .= '</div>';
							// La troisième colonne de `.point-name`, vide comme celle d'un point en lecture (`PointUi`)
							$h .= '<div></div>';
						$h .= '</div>';
					$h .= '</label>';

				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	// Le paiement, par la seule carte : le serveur fixe le prestataire (`PassLib::createCardPayment()`)
	public function getPayment(\shop\Shop $eShop, Offer $eOffer, \selling\Sale $eSale): string {

		$h = \main\DesignUi::getTitle('h2', encode($eOffer['name']), '<a href="'.self::url($eShop, $eOffer).'" class="btn btn-outline-primary">'.\Asset::icon('chevron-left').' '.s("Modifier l'abonnement").'</a>');
		$h .= '<div class="mb-2">';
			$h .= '<dl class="shop-summary shop-summary-2">';
				$h .= '<dt>'.s("Nom").'</dt>';
				$h .= '<dd>'.encode($eSale['customer']->getName()).'</dd>';
				$h .= '<dt>'.s("Montant à régler").'</dt>';
				$h .= '<dd>'.\util\TextUi::money($eSale['priceIncludingVat']).'</dd>';
			$h .= '</dl>';
		$h .= '</div>';

		$h .= '<div class="shop-block mb-2">';

			if($eSale['paymentStatus'] === \selling\Sale::FAILED) {
				$h .= '<h3>'.\Asset::icon('exclamation-triangle-fill').' '.s("Le paiement de votre abonnement a échoué").'</h3>';
				$h .= '<p class="mb-0">'.s("Le paiement par carte n'a pas abouti. Vous n'avez rien payé, et votre abonnement n'est pas encore confirmé.").'</p>';
			} else {
				// 45 minutes, l'échéance de la page de carte (`\shop\SaleLib::getCheckoutExpiresAt()`)
				$h .= '<h3>'.s("Votre abonnement n'est pas encore confirmé").'</h3>';
				$h .= '<p class="mb-0">'.s("Vous avez 45 minutes pour payer votre abonnement par carte bancaire.").'</p>';
			}

		$h .= '</div>';

		$h .= '<h2>'.s("Mon mode de règlement").'</h2>';

		$h .= '<div class="shop-payments">';
			$h .= '<a data-ajax="'.self::url($eShop, $eOffer, ':doCreatePayment').'" class="shop-block shop-payment">';
				$h .= '<div>';
					$h .= '<h4>'.s("Carte Bancaire").'</h4>';
					$h .= '<p class="shop-payment-description">'.s("Payez maintenant votre abonnement en ligne avec votre carte bancaire.").'</p>';
				$h .= '</div>';
				$h .= '<div>'.s("Après le paiement, vous ne pouvez plus annuler ni modifier cet abonnement.").'</div>';
				$h .= '<div class="shop-payment-submit">';
					$h .= '<span class="btn btn-secondary">'.($eSale['paymentStatus'] === \selling\Sale::FAILED ?
						s("Retenter un paiement") :
						s("Payer {value} par carte bancaire", \util\TextUi::money($eSale['priceIncludingVat']))
					).'</span>';
				$h .= '</div>';
			$h .= '</a>';
		$h .= '</div>';

		$h .= '<div class="shop-block mt-3">';
			$h .= '<h4>'.s("Vous ne souhaitez plus vous abonner ?").'</h4>';
			$h .= '<a data-ajax="'.self::url($eShop, $eOffer, ':doCancel').'" class="btn btn-outline-secondary" data-confirm="'.s("Voulez-vous annuler cet abonnement ?").'">'.s("Annuler l'abonnement").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Sur la commande d'une souscription, ce que la carte de l'abonnement dit au client et le lien vers sa page : la carte
	 * qui débite les échéances, celle retirée après deux refus, ou l'invitation à en enregistrer une. Rien quand
	 * l'abonnement ne peut pas recevoir de carte (`PassLib::fillCard()`). Un débit refusé d'une échéance encore à
	 * régler vient en tête, avec le lien de paiement de la vente : l'e-mail du refus ne part pas quand celui de
	 * l'échéance est déjà parti (`PaymentLib::emailCardFailed()`). Un membre de la structure (`$own` faux) lit ce que
	 * la carte fait pour le client, sans les gestes du client : la page de la carte ne s'ouvre qu'à lui
	 * (`Pass::canCustomer()`).
	 */
	public function getCardEntry(Pass $ePass, bool $own): string {

		return $this->getCardRefused($ePass, $own).$this->getCardLink($ePass, $own);

	}

	protected function getCardRefused(Pass $ePass, bool $own): string {

		$ePayment = $ePass['cardRefused'];

		if($ePayment->empty()) {
			return '';
		}

		$values = [
			'date' => \util\DateUi::textual($ePayment['dueAt']),
			'amount' => \util\TextUi::money($ePayment['amount'])
		];

		$h = '<div class="util-block-warning mb-2">';

			// Un débit qui n'a rien pris (`fillCard()`), une phrase par cas : l'échéancier ne la répète pas
			// (`PassUi::getPaymentCard()`). La validation qu'une banque demande ne se rattrape pas, le débit part sans le
			// client : la phrase dit ce qui a manqué, pas un geste à faire sur ce débit (décidé le 2026-12-09)
			if($own === FALSE) {

				// La structure note le règlement de l'échéance depuis la fiche de l'abonnement : sous un membre, ni lien ni geste
				$h .= '<p class="mb-0">'.match($ePayment['cardFailure']) {
					Payment::DECLINED, Payment::OTHER => s("La banque du client a refusé le débit de l'échéance du {date}, de {amount}.", $values),
					Payment::EXPIRED => s("La carte du client a expiré avant le débit de l'échéance du {date}, de {amount}.", $values),
					Payment::INSUFFICIENT => s("La banque du client a refusé le débit de l'échéance du {date}, de {amount}, faute de fonds suffisants.", $values),
					Payment::AUTHENTICATION => s("La banque du client a refusé le débit de l'échéance du {date}, de {amount}, faute de sa validation.", $values),
					Payment::UNREACHABLE => s("Le débit de l'échéance du {date}, de {amount}, n'a pas abouti.", $values),
				}.' '.s("Aucune somme n'a quitté le compte du client.").'</p>';

			} else {

				$h .= '<p>'.match($ePayment['cardFailure']) {
					Payment::DECLINED, Payment::OTHER => s("Votre banque a refusé le débit de l'échéance du {date}, de {amount}.", $values),
					Payment::EXPIRED => s("Votre carte a expiré avant le débit de l'échéance du {date}, de {amount}.", $values),
					Payment::INSUFFICIENT => s("Votre banque a refusé le débit de l'échéance du {date}, de {amount}, faute de fonds suffisants.", $values),
					Payment::AUTHENTICATION => s("Votre banque a refusé le débit de l'échéance du {date}, de {amount}, faute de votre validation.", $values),
					Payment::UNREACHABLE => s("Le débit de l'échéance du {date}, de {amount}, n'a pas abouti.", $values),
				}.' '.s("Aucune somme n'a quitté votre compte.").'</p>';

				if($ePass['cardLink']->notEmpty()) {
					$h .= '<p>'.s("Vous pouvez la régler en ligne jusqu'au {value}.", \util\DateUi::textual($ePass['cardLink']['validUntil'])).'</p>';
					$h .= '<a href="'.encode($ePass['cardLink']['url']).'" class="btn btn-primary">'.s("Régler l'échéance").'</a>';
				} else {
					$h .= '<p class="mb-0">'.s("Vous pouvez la régler au retrait de votre panier, ou directement auprès de {value}.", encode($ePass['structure']['name'])).'</p>';
				}

			}

		$h .= '</div>';

		return $h;

	}

	protected function getCardLink(Pass $ePass, bool $own): string {

		if($own === FALSE) {

			if($ePass->hasCard()) {
				$text = s("La carte que le client a enregistrée règle ses échéances, le matin de chacune.");
			} else if($ePass->acceptCard() and $ePass['cardStoppedFailed']) {
				$text = s("Après deux refus de suite, l'abonnement n'utilise plus la carte du client.");
			} else {
				return '';
			}

			return '<div class="util-block mb-2"><p class="mb-0">'.$text.'</p></div>';

		}

		if($ePass->hasCard()) {
			$text = s("La carte que vous avez enregistrée règle vos échéances, le matin de chacune.");
			$button = s("Gérer la carte");
		} else if($ePass->acceptCard()) {
			$text = $ePass['cardStoppedFailed'] ?
				s("Après deux refus de suite, votre abonnement n'utilise plus votre carte. Vous pouvez en enregistrer une autre pour régler les échéances suivantes.") :
				s("Vous pouvez faire débiter les échéances de votre abonnement sur votre carte, le matin de chacune.");
			$button = s("Régler par carte");
		} else {
			return '';
		}

		$h = '<div class="util-block mb-2">';
			$h .= '<p>'.$text.'</p>';
			$h .= '<a href="'.PassUi::urlCard($ePass).'" class="btn btn-secondary">'.\Asset::icon('credit-card').' '.$button.'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La page de la carte de l'abonnement : la carte qui débite les échéances et son retrait, ou l'accord et le
	 * formulaire du prestataire, ou ce qui empêche d'en enregistrer une.
	 */
	public function getCard(Pass $ePass): string {

		$h = '<h2>'.encode($ePass['offer']['name']).'</h2>';

		if($ePass->hasCard()) {
			$h .= $this->getCardSaved($ePass);
		} else if($ePass->acceptCard()) {
			$h .= $this->getCardConsent($ePass);
		} else if($ePass->hasCardStopping()) {

			// Le retrait chez le prestataire se reprend chaque nuit (`PassLib::forgetCards()`)
			$h .= '<div class="util-block">';
				$h .= '<p>'.s("Votre ancienne carte ne sert plus à cet abonnement.").'</p>';
			$h .= '</div>';

		} else {

			$h .= '<div class="util-block">';
				$h .= '<p>'.s("Cet abonnement n'a plus d'échéance à venir que votre carte pourrait régler.").'</p>';
			$h .= '</div>';

		}

		return $h;

	}

	protected function getCardSaved(Pass $ePass): string {

		$h = '<div class="util-block">';

			$h .= '<h3>'.s("Votre carte règle vos échéances").'</h3>';
			$h .= '<p>'.s("Vous avez enregistré cette carte le {value}. Le débit a lieu le matin de chaque échéance.", \util\DateUi::textual(substr($ePass['cardConsentAt'], 0, 10))).'</p>';

			if($ePass['cardNextAt'] !== NULL) {
				$h .= '<p>'.s("Le prochain débit aura lieu le {value}.", \util\DateUi::textual($ePass['cardNextAt'])).'</p>';
			}

			if($ePass['cPaymentCard']->notEmpty()) {
				$h .= $this->getCardPayments($ePass);
			}

			$h .= '<p>'.s("Après le retrait de la carte, vous réglez les échéances suivantes par le lien de chaque e-mail ou directement auprès de {value}.", encode($ePass['structure']['name'])).'</p>';

			$h .= '<a data-ajax="'.PassUi::urlCard($ePass).'/:doStopCard" class="btn btn-outline-primary" data-confirm="'.s("Retirer la carte ? Elle ne débitera plus les échéances de cet abonnement.").'">'.s("Retirer la carte").'</a>';

		$h .= '</div>';

		return $h;

	}

	// L'accord du client, au-dessus du formulaire du prestataire, dans les mots validés pour le débit des échéances
	protected function getCardConsent(Pass $ePass): string {

		$values = [
			'structure' => encode($ePass['structure']['name']),
			'offer' => encode($ePass['offer']['name']),
			'provider' => encode(PassCardUi::getName())
		];

		$h = '';

		// Revenu d'un refus à l'enregistrement (`stripeIntent.js`)
		if($ePass['cardDeclined']) {
			$h .= '<div class="util-block-warning mb-2">'.s("Votre banque a refusé cette carte. Aucune somme n'a quitté votre compte, vous pouvez saisir une autre carte.").'</div>';
		} else if($ePass['cardStoppedFailed']) {
			$h .= '<div class="util-block-warning mb-2">'.s("Après deux refus de suite, votre abonnement n'utilise plus votre carte précédente.").'</div>';
		}

		$content = '<h3>'.s("Régler vos échéances par carte").'</h3>';
		$content .= '<p>'.s("En enregistrant cette carte, vous autorisez {structure} à la débiter pour votre abonnement {offer}, aux dates et aux montants ci-dessous.", $values).'</p>';
		$content .= $this->getCardPayments($ePass);
		$content .= '<p>'.s("Le débit a lieu le matin de chaque échéance. Il ne dépasse jamais le montant affiché ici, et l'e-mail du jour vous dit le montant débité.").'</p>';
		$content .= '<p>'.s("Si un débit échoue, un e-mail vous le dit et vous indique comment régler l'échéance. Après deux refus de suite, votre abonnement n'utilise plus cette carte.").'</p>';
		$content .= '<p>'.s("Vous pouvez retirer la carte à tout moment depuis cette page. Vous réglez alors les échéances suivantes comme avant, par le lien de chaque e-mail ou directement auprès de {structure}.", $values).'</p>';
		$content .= '<p>'.s("{provider}, le prestataire de paiement de {structure}, conserve la carte. {structure} n'en voit jamais le numéro, et cette carte ne sert qu'à cet abonnement.", $values).'</p>';
		$content .= '<button type="submit" class="btn btn-lg btn-secondary" data-waiter="'.s("Enregistrement en cours...").'">'.s("Enregistrer la carte").'</button>';

		$url = PassUi::urlCard($ePass);

		$h .= '<div class="util-block">';
			$h .= PassCardUi::getForm([
				'setupUrl' => $url.'/:doCreateSetup',
				'saveUrl' => $url.'/:doSaveCard',
				'returnUrl' => \Lime::getUrl().$url,
				'declinedUrl' => $url.'?declined=1',
				'declined' => s("Votre banque a refusé cette carte. Aucune somme n'a quitté votre compte, vous pouvez saisir une autre carte."),
				'failed' => s("Votre banque n'a pas répondu. Aucune somme n'a quitté votre compte, vous pouvez réessayer dans quelques minutes.")
			], $content);
		$h .= '</div>';

		return $h;

	}

	// Les échéances que la carte débitera, à leur date et à leur montant
	protected function getCardPayments(Pass $ePass): string {

		$h = '<table>';
			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Débit le").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';
				// Chaque échéance non réglée : le jour où la carte la débitera, ou, quand la carte ne la prend pas (déjà
				// réclamée par e-mail, en retard, déjà tentée), qu'elle reste à régler
				foreach($ePass['cPayment']->find(fn(Payment $ePayment) => $ePayment['paid'] === FALSE) as $ePayment) {
					if($ePayment['cardDebitAt'] !== NULL) {
						$debit = \util\DateUi::numeric($ePayment['cardDebitAt'], \util\DateUi::DATE);
					} else if($ePayment['card'] === Payment::PROCESSING) {
						$debit = s("Débit en cours");
					} else {
						$debit = s("À régler");
					}

					$h .= '<tr>';
						$h .= '<td>'.$debit.'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($ePayment['amount']).'</td>';
					$h .= '</tr>';
				}
			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	/**
	 * Hors de l'application, dans l'espace client : le logo que la structure a déposé, sinon l'icône de l'abonnement, à
	 * la même taille, comme l'AMAP (`\amap\ListUi::getRealLogo()`).
	 */
	public static function getRealLogo(\structure\Structure $eStructure): string {

		if($eStructure['logo'] === NULL) {
			return '<div class="util-icon util-icon-round util-icon-commercialisation">'.\Asset::icon('arrow-repeat').'</div>';
		}

		return \structure\StructureUi::getRealLogo($eStructure, '2.5rem', 'util-icon-round');

	}

	/**
	 * L'abonnement né du paiement, ou le paiement dont l'avis n'est pas encore arrivé : le client revient de la page de
	 * carte avant lui.
	 */
	public function getConfirmation(\selling\Sale $eSale, \Collection $cDelivery, ?string $checkoutWaiting): string {

		$h = '<div class="basket-flow">';

			if($checkoutWaiting !== NULL) {

				$h .= '<h2>'.\Asset::icon('hourglass-split').' '.s("Votre paiement est en cours de validation").'</h2>';
				$h .= '<p>'.s("Votre abonnement sera confirmé dans quelques minutes. Vous n'avez rien à faire de plus.").'</p>';

			} else {

				$h .= '<h2>'.\Asset::icon('check').' '.s("Votre abonnement est confirmé et payé").'</h2>';

				$date = $cDelivery->empty() ? NULL : $cDelivery->first()['date'];

				if($date !== NULL) {

					$h .= '<p>';
						if($eSale['shopPoint']->notEmpty()) {
							$h .= s("Première livraison le {date}, à {point}.", ['date' => PassUi::getDate($date), 'point' => encode($eSale['shopPoint']['name'])]);
						} else {
							$h .= s("Première livraison le {date}.", ['date' => PassUi::getDate($date)]);
						}
					$h .= '</p>';

				}

				$h .= '<a href="'.\Lime::getUrl().'" class="btn btn-transparent">'.s("Mes abonnements").'</a>';

			}

		$h .= '</div>';

		return $h;

	}


	/**
	 * Le décompte d'un abonnement côté client (`PassLib::fillNext()`), sur sa carte de l'espace client et sur sa commande.
	 * Tant qu'une livraison reste à faire, quel que soit l'état de l'abonnement, ce qui reste se lit sous la prochaine
	 * livraison, ou sous « Livraisons » quand aucune date à venir ne la donne (un carnet, des livraisons dues à des dates
	 * passées). Quand il ne reste rien, les livraisons faites d'un abonnement résilié. Puis la dernière livraison.
	 */
	public static function getFigures(Pass $ePass): array {

		$figures = [];

		if($ePass['left'] === 0) {

			if($ePass['status'] === Pass::CANCELED and $ePass['total'] > 0) {
				$figures[] = \main\DesignUi::getDeckFigure(s("Livraisons"), s("{value} sur {total}", ['value' => $ePass['done'], 'total' => $ePass['total']]));
			}

		} else if($ePass['nextRank'] !== NULL and $ePass['nextDate'] !== NULL) {

			// La prochaine est la dernière par son rang, deux livraisons pouvant tomber le même jour
			if($ePass['nextRank'] === $ePass['total']) {
				return [\main\DesignUi::getDeckFigure(s("Dernière livraison"), ucfirst(PassUi::getDate($ePass['lastDate'])), [self::getLeft($ePass)])];
			}

			$figures[] = \main\DesignUi::getDeckFigure(s("Prochaine livraison"), ucfirst(PassUi::getDate($ePass['nextDate'])), [self::getLeft($ePass)]);

		} else {
			$figures[] = \main\DesignUi::getDeckFigure(s("Livraisons"), self::getLeft($ePass));
		}

		if($ePass['lastDate'] !== NULL) {
			$figures[] = \main\DesignUi::getDeckFigure(s("Dernière livraison"), ucfirst(PassUi::getDate($ePass['lastDate'])));
		}

		return $figures;

	}

	// Ce qui reste à livrer, et combien de ces livraisons tombent à une date passée sans que le producteur les ait marquées
	// livrées (`Delivery::isLate()`) : le client a pu recevoir son panier, la phrase ne dit que la date. Quand c'est tout le
	// reste, un « dont » compterait le reste comme une part de lui-même
	private static function getLeft(Pass $ePass): string {

		$h = p("{value} restante sur {total}", "{value} restantes sur {total}", $ePass['left'], ['total' => $ePass['total']]);

		if($ePass['late'] === $ePass['left']) {
			$h .= ', '.p("à une date passée", "à des dates passées", $ePass['late']);
		} else if($ePass['late'] > 0) {
			$h .= ', '.p("dont {value} à une date passée", "dont {value} à des dates passées", $ePass['late']);
		}

		return $h;

	}

	/**
	 * Les abonnements de l'espace client, avant les boutiques (`\main\HomeUi::getCustomerSpace()`), dans la forme de
	 * « Mon AMAP ». Chaque carte ouvre la commande de souscription, que le client voit déjà (`Sale::canCustomer()`).
	 * Les souscriptions en ligne qui attendent leur paiement (`PassLib::getBasketsByUser()`) viennent en tête.
	 */
	public function getHome(\Collection $cPass, \Collection $cSaleBasket): string {

		if($cPass->empty() and $cSaleBasket->empty()) {
			return '';
		}

		$h = '<h2>'.p("Mon abonnement", "Mes abonnements", $cPass->count() + $cSaleBasket->count()).'</h2>';

		$h .= '<div class="util-cards util-cards-2 mb-2">';

			foreach($cSaleBasket as $eSale) {
				$h .= $this->getHomeBasket($eSale);
			}

			foreach($cPass as $ePass) {

				$figures = self::getFigures($ePass);

				// La carte d'un abonnement en cours ne porte pas d'état
				$aside = ($ePass['status'] === Pass::ACTIVE) ? NULL : PassUi::getStatus($ePass);

				$h .= '<a href="/commande/'.$ePass['sale']['id'].'" class="util-deck util-deck-aside-below-xs-down">';

					$h .= \main\DesignUi::getDeckHeadVisual(
						self::getRealLogo($ePass['structure']),
						encode($ePass['offer']['name']),
						encode($ePass['structure']['name']),
						'chevron-right',
						$aside
					);

					if($figures !== []) {
						$h .= '<div class="util-deck-band">';
							$h .= '<div class="util-deck-figures">'.implode('', $figures).'</div>';
						$h .= '</div>';
					}

				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * La souscription en attente de paiement, dans la forme d'une demande d'adhésion de l'espace client
	 * (`\amap\HomeUi::getRequests()`) : le paiement se reprend sur la page de la boutique, et l'abandon annule la vente au
	 * panier. Un carnet n'a pas de date de livraison avant la première.
	 */
	protected function getHomeBasket(\selling\Sale $eSale): string {

		$eOffer = $eSale['eOffer'];

		$amount = '<b>'.\util\TextUi::money($eSale['priceIncludingVat']).'</b>';

		$text = [
			encode($eSale['structure']['name']),
			$eOffer->isCount() ?
				s("{amount} à payer", ['amount' => $amount]) :
				s("{amount} à payer, première livraison le {date}", ['amount' => $amount, 'date' => PassUi::getDate($eSale['deliveredAt'])])
		];

		$h = '<div class="util-deck util-deck-aside-below-xs-down">';

			$h .= \main\DesignUi::getDeckHeadVisual(
				self::getRealLogo($eSale['structure']),
				encode($eOffer['name']),
				$text,
				'',
				'<span class="badge badge-neutral badge-dot">'.s("En attente de paiement").'</span>'
			);

			$h .= '<div class="util-deck-band util-deck-band-doors">';
				$h .= '<a href="'.self::url($eSale['shop'], $eOffer, '/paiement').'" class="btn btn-sm btn-commercialisation">'.s("Reprendre le paiement").'</a>';
				$h .= '<a data-ajax="/pass/basket:doCancel" post-id="'.$eSale['id'].'" data-confirm="'.s("Abandonner cette souscription ? Vous n'avez rien payé.").'">'.s("Abandonner").'</a>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

}
?>
