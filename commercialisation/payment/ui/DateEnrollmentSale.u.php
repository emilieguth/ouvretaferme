<?php
namespace payment;

class DateEnrollmentSaleUi {

	/**
	 * Ce que la page de paiement de Stripe nomme pour une place : la formation et sa date, que le
	 * stagiaire reconnait, plutôt que le numéro de la vente, qu'il n'a jamais vu.
	 */
	public static function getStripeName(\learning\Date $eDate): string {

		$eDate->expects(['startAt', 'endAt', 'course' => ['name']]);

		return s("{course} · {days}", [
			'course' => $eDate['course']['name'],
			'days' => \learning\DateUi::getDays($eDate),
		]);

	}

	/**
	 * Au réseau, à la place de l'e-mail d'un paiement ordinaire (`LinkUi::getPaymentReceivedEmail()`),
	 * quand une personne vient de régler sa place par un lien (`LinkLib::getStructureEmail()`),
	 * en s'inscrivant ou par le lien que l'équipe lui a envoyé. L'inscription se dit dans son état
	 * après le paiement, et la vente reste à un clic. Une place confirmée au-delà des places de la
	 * date (`$over`), seule à appeler un geste du réseau, prend l'objet et le titre ; une ligne
	 * annulée que le paiement confirme de nouveau (`$reactivated`) le dit dans le titre et le fait
	 * « Inscription ». Les deux ne valent que pour une place confirmée, `getStructureEmail()` en juge.
	 */
	public static function getPaidCommunityMail(\learning\DateEnrollment $eDateEnrollment, Link $eLink, bool $reactivated = FALSE, bool $over = FALSE): array {

		$eDate = $eDateEnrollment['date'];
		$eCourse = $eDate['course'];
		$eSale = $eLink['sale'];

		$values = [
			'name' => $eDateEnrollment->getName(),
			'course' => encode($eCourse['name']),
		];

		$facts = [];

		if($over) {
			$facts[s("Places")] = s("{taken} sur {seats}", $eDate->extracts(['taken', 'seats']));
		}

		$facts[s("Date")] = \learning\DateUi::getDays($eDate);

		if($reactivated) {
			$facts[s("Inscription")] = s("Confirmée de nouveau");
		} else {
			$facts[s("Inscription")] = \learning\DateEnrollmentUi::p('status')->values[$eDateEnrollment['status']];
		}

		$facts[s("Montant réglé")] = \util\TextUi::money($eLink['amountIncludingVat']);
		$facts[s("Vente")] = s("<link>n°{value}</link>", [
			'value' => encode($eSale['document']),
			'link' => \main\MailSoftwareUi::linkTag(\Lime::getUrl().\selling\SaleUi::url($eSale)),
		]);

		if($over) {
			$subject = s("{taken} places prises sur {seats} pour « {course} » {day}", $eDate->extracts(['taken', 'seats']) + [
				'course' => $values['course'],
				'day' => \learning\DateEnrollmentUi::getDayOn($eDateEnrollment),
			]);
			$heroTitle = s("Inscription confirmée au-delà des places");
		} else {
			$subject = s("{name} a réglé sa place pour « {course} »", $values);
			$heroTitle = $reactivated ? s("Inscription confirmée de nouveau") : s("Place réglée");
		}

		return \main\MailSoftwareUi::format(
			$subject,
			heroTitle: $heroTitle,
			heroText: s("{name} a réglé sa place à la formation « {course} » par {partner}.", $values + ['partner' => LinkUi::p('partner')->values[$eLink['partner']]]),
			facts: $facts,
			buttonLabel: s("Voir les inscrits"),
			buttonUrl: \Lime::getUrl().\learning\DateEnrollmentUi::urlList($eDate)
		);

	}

	/**
	 * Le retour de Stripe sur une place de formation : un titre qui dit l'état, ce qui est parti et ce
	 * qui arrive ensuite, puis la carte de la date. Avant l'avis de paiement, la page dit seulement
	 * qu'il n'est pas encore confirmé. Une place confirmée annonce l'e-mail s'il est parti, le rappel
	 * d'avant la date s'il partira (`remindAhead`), et, sans e-mail, le compte où se connecter quand
	 * l'adresse en a un (`accountExists`), ce que la page pose. Tout autre paiement reçu se dit
	 * seulement transmis au réseau.
	 *
	 * L'adresse de retour reste ouverte à qui la tient tant que le lien est payé, rien ne la fermant.
	 * Elle montre le statut de la ligne, le lieu des séances, l'adresse où part l'e-mail, celle du
	 * compte pour une inscription liée à un compte et non celle du paiement, et, sur la carte du
	 * compte, qu'un compte existe à cette adresse. Jamais le nom, le jeton ni le lien de visio
	 * (`getLine()` sans la ligne). La redirection de connexion est construite ici, contrôlée à
	 * l'arrivée par `Lime::isSameSite()`.
	 */
	public function getPublic(Link $eLink, DateEnrollmentSale $eDateEnrollmentSale, \structure\Community $eCommunity): string {

		$eDateEnrollment = $eDateEnrollmentSale['dateEnrollment'];
		$eDate = $eDateEnrollment['date'];
		$paid = ($eLink['status'] === Link::PAID);

		$community = encode($eLink['sale']['structure']['name']);
		$band = '';
		$after = '';

		if($paid === FALSE) {

			$title = s("Paiement pas encore confirmé");
			$text = '<p>'.s("Ne payez pas une seconde fois. Actualisez la page dans un instant.").'</p>';
			$text .= '<p><a href="'.encode($eLink['urlPublic']).'" class="btn btn-outline-primary">'.s("Actualiser la page").'</a></p>';

		} else if($eDate['status'] === \learning\Date::CANCELED) {

			$title = s("Paiement reçu, date annulée");
			$text = '<p>'.s("Cette date n'a plus lieu, et {community} est prévenu de votre paiement.", ['community' => $community]).'</p>';
			$band = '<div class="util-deck-band util-deck-band-state">'.s("Annulée").'</div>';

		} else if($eDateEnrollment['status'] === \learning\DateEnrollment::CONFIRMED) {

			$title = s("Paiement reçu, place réservée");

			$lines = [];

			if($eDateEnrollment['mailedAt'] !== NULL) {

				$email = $eDateEnrollment->getEmail();

				$lines[] = ($email === NULL)
					? s("Vous avez reçu un e-mail de confirmation.")
					: s("Vous avez reçu un e-mail de confirmation à {email}.", ['email' => '<b class="text-break">'.encode($email).'</b>']);

			} else if(
				$eDateEnrollment['accountExists'] and
				$eDateEnrollment->getEmail() !== NULL
			) {
				$after = $this->getAccountCard($eDateEnrollment, $eCommunity);
			}

			if($eDateEnrollment['remindAhead']) {
				$lines[] = \learning\DateEnrollmentUi::getRemindAhead();
			}

			$text = ($lines === []) ? '' : '<p>'.implode('<br/>', $lines).'</p>';

		} else {

			$title = s("Paiement reçu");
			$text = '<p>'.s("{community} est prévenu de votre paiement.", ['community' => $community]).'</p>';

		}

		$h = '<div class="mt-4" style="max-width: 600px;">';

			$h .= '<h2>'.$title.'</h2>';
			$h .= $text;

			$h .= '<div class="mt-2">';
				$h .= '<div class="util-deck mb-1">';
					$h .= \main\DesignUi::getDeckHeadVisual(
						\util\DateUi::calendar($eDate['startAt']),
						encode($eDate['course']['name']),
						\learning\DateUi::getDays($eDate).'<br/>'.\learning\DateUi::getLine($eDate),
						more: '<div class="util-deck-figures">'.\main\DesignUi::getDeckFigure(s("Réseau"), $community).\main\DesignUi::getDeckFigure($paid ? s("Montant réglé") : s("Montant"), \util\TextUi::money($eLink['amountIncludingVat'])).'</div>'
					);
					$h .= $band;
				$h .= '</div>';
			$h .= '</div>';

			$h .= $after;

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le compte qui existe à l'adresse d'une place payée sans e-mail : s'y connecter mène à la date
	 * publique, où l'inscription se voit, par l'adresse de connexion des dates publiques. La carte
	 * du formulaire (`DatePublicUi::getAccountCard()`) parle d'une inscription à reprendre et des
	 * leçons qui s'ouvriront à la confirmation ; celle-ci suit une place déjà payée et confirmée.
	 */
	protected function getAccountCard(\learning\DateEnrollment $eDateEnrollment, \structure\Community $eCommunity): string {

		$h = '<p>'.s("Connectez-vous avec l'adresse {email} pour voir votre inscription.", ['email' => '<b class="text-break">'.encode($eDateEnrollment->getEmail()).'</b>']).'</p>';
		$h .= '<a href="'.\learning\DatePublicUi::urlLogin($eCommunity, $eDateEnrollment['date']).'" class="btn btn-outline-primary">'.s("Voir mon inscription").'</a>';

		return \main\DesignUi::getAccentCard('info', NULL, s("Vous avez déjà un compte"), $h, margin: 'mt-2');

	}

	/**
	 * La fiche d'une vente de place, vue par le réseau qui l'encaisse : qui l'a payée, pour quelle date,
	 * et son règlement, que la boite permet de corriger. Le client se lit sans lien, sa fiche étant un
	 * écran de ferme. La date mène à ses inscrits. La boite n'a ni le bouton du remboursement ni le TPE
	 * de `SaleUi::getPayment()` : un remboursement appelle un avoir, que l'article d'une place, sans
	 * produit, ne permet pas, et un réseau n'a pas de TPE. Pour la même raison, le badge de Stripe dit ce
	 * qui est rendu ou perdu sans réclamer d'avoir.
	 */
	public function getSalePresentation(\selling\Sale $eSale, DateEnrollmentSale $eDateEnrollmentSale): string {

		$h = '<div class="sale-presentation util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';

				$h .= '<dt>'.s("Client").'</dt>';
				$h .= '<dd>'.encode($eSale['customer']->getName()).'</dd>';

				if($eDateEnrollmentSale->notEmpty()) {

					$eDate = $eDateEnrollmentSale['dateEnrollment']['date'];

					$h .= '<dt>'.s("Formation").'</dt>';
					$h .= '<dd>'.encode($eDate['course']['name']).'</dd>';

					$h .= '<dt>'.s("Date").'</dt>';
					$h .= '<dd><a href="'.\learning\DateEnrollmentUi::urlList($eDate).'">'.\learning\DateUi::getDays($eDate).'</a></dd>';

				}

				if($eSale['invoice']->empty()) {
					$payment = PaymentTransactionUi::getPaymentBox($eSale, optimize: TRUE, afterStatus: OnlineRefundUi::getBadge($eSale, alert: FALSE));
				} else {
					$payment = PaymentTransactionUi::getPaymentBox($eSale['invoice'], optimize: TRUE, afterStatus: OnlineRefundUi::getBadge($eSale['invoice'], alert: FALSE), isGrouped: count($eSale['invoice']['sales']) > 1);
				}

				// Une inscription annulée sans règlement, ou que le lecteur ne règle pas, n'a rien à dire sous ce libellé
				if($payment !== '') {
					$h .= '<dt>'.s("Mode de règlement").'</dt>';
					$h .= '<dd>'.$payment.'</dd>';
				}

			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Au réseau, un paiement arrivé pour une ligne partie payer qu'il ne fait pas entrer
	 * (`DateEnrollmentSaleLib::synchronize()`) : la ligne ne paraît pas dans la liste des inscrits,
	 * l'e-mail mène à la vente. L'objet ne porte pas le nom, saisi sur la page publique.
	 */
	public static function getPayingUnmatchedMail(\learning\DateEnrollment $eDateEnrollment, \selling\Sale $eSale): array {

		$eDate = $eDateEnrollment['date'];
		$eCourse = $eDate['course'];

		return \main\MailSoftwareUi::format(
			s("Paiement à vérifier pour « {value} »", encode($eCourse['name'])),
			heroTitle: s("Paiement à vérifier"),
			heroText: s("Un paiement est arrivé pour {name}, qui n'avait pas terminé son inscription à la formation « {course} ». Cette inscription ne figure pas dans la liste des inscrits, et elle n'a pas changé. Vérifiez la vente.", [
				'name' => $eDateEnrollment->getName(),
				'course' => encode($eCourse['name']),
			]),
			facts: [
				s("Date") => \learning\DateUi::getDays($eDate),
			],
			buttonLabel: s("Voir la vente"),
			buttonUrl: \Lime::getUrl().\selling\SaleUi::url($eSale)
		);

	}

}
?>
