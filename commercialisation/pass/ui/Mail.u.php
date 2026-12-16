<?php
namespace pass;

/**
 * Les e-mails d'une échéance au client : celui du jour de l'échéance, puis les deux relances que le producteur envoie
 * depuis la fiche. Les relances reprennent celles d'une facture (`\mail\Customize::SALE_REMINDER_PRIVATE` et
 * `SALE_REMINDER_SECOND_PRIVATE`), sans pièce jointe : une échéance n'a de facture qu'une fois réglée.
 */
class MailUi {

	/**
	 * L'e-mail de l'échéance, avec la liste des échéances de l'abonnement, réglées ou non, puis ce qui reste à livrer. Il
	 * part le jour de l'échéance, ou plus tard quand il attendait l'issue du débit de la carte
	 * (`PaymentLib::emailCardResult()`).
	 *
	 * @param Pass $ePass L'abonnement passé par `PaymentLib::fill()` et `PassLib::fillNext()`
	 */
	// `$debited` : le montant débité ce matin sur la carte de l'abonnement, qui peut être plus bas que l'échéance
	public static function getDueMail(Pass $ePass, Payment $ePayment, ?float $debited = NULL): array {

		$ePass->expects(['structure', 'offer' => ['name'], 'cPayment', 'total', 'left']);

		$eStructure = $ePass['structure'];

		$items = [];

		foreach($ePass['cPayment'] as $ePaymentItem) {

			$today = ($ePaymentItem['dueAt'] === \Clock::date());

			$label = s("{rank}, {date}", [
				'rank' => PassUi::getPaymentRank($ePaymentItem['position']),
				'date' => $today ? s("aujourd'hui") : PassUi::getDate($ePaymentItem['dueAt'])
			]);

			if($ePaymentItem['paid']) {
				$value = s("{value} payés", \util\TextUi::money($ePaymentItem['amount']));
			} else if($ePaymentItem->is($ePayment)) {
				$value = s("{value} à régler", \util\TextUi::money($ePaymentItem['amount']));
			} else {
				$value = \util\TextUi::money($ePaymentItem['amount']);
			}

			$items[] = [$label, $value];

		}

		$title = s("Échéance de votre abonnement {value}", $ePass['offer']['name']);

		$due = ($ePayment['dueAt'] === \Clock::date()) ?
			s("La @rank de votre abonnement @offer tombe aujourd'hui, @day.") :
			s("La @rank de votre abonnement @offer tombait le @day.");

		if($debited !== NULL) {

			$template = s("Bonjour,

{due} Le débit de @debited sur la carte que vous avez enregistrée pour cet abonnement a abouti.
@items{left}

Cordialement,
@structure", ['due' => $due, 'left' => self::getLeftParagraph($ePass)]);

		} else {

			$template = s("Bonjour,

{due} Son montant est de @amount.
Vous pouvez la régler au retrait de votre panier.
@items{left}

Cordialement,
@structure", ['due' => $due, 'left' => self::getLeftParagraph($ePass)]);

		}

		$variables = self::getVariables($ePass, $ePayment) + [
			'day' => PassUi::getDate($ePayment['dueAt']),
			'debited' => ($debited === NULL) ? NULL : \util\TextUi::money($debited),
			'items' => rtrim(\main\MailStructureUi::getItemsText($items)),
			'left' => self::getLeft($ePass),
		];

		$blocks = [
			'items' => \main\MailStructureUi::getItems($items, s("Vos échéances")),
		];

		return \main\MailStructureUi::formatTemplate($eStructure, $title, $template, $variables, $blocks);

	}

	/**
	 * L'e-mail de cagnotte basse d'un abonnement réglé par la cagnotte : ce qui manque, puis le solde quand la structure le
	 * montre à ses clients (`walletPublic`), les parts dues et les deux prochaines livraisons, et ce qui reste à livrer. Le bouton de recharge ne paraît que si le client peut
	 * recharger par carte depuis son compte, sinon une phrase renvoie au retrait du panier, comme l'e-mail d'échéance.
	 *
	 * @param Pass $ePass L'abonnement passé par `PaymentLib::fillWalletLow()` et `PassLib::fillNext()`
	 */
	public static function getWalletLowMail(Pass $ePass): array {

		$ePass->expects(['structure', 'offer' => ['name'], 'customer', 'cDeliveryWallet', 'walletBalance', 'walletPublic', 'walletMissing', 'walletRefill', 'total', 'left']);

		$eStructure = $ePass['structure'];

		$items = $ePass['walletPublic'] ?
			[[s("Solde"), \util\TextUi::money($ePass['walletBalance'])]] :
			[];

		foreach($ePass['cDeliveryWallet'] as $eDelivery) {

			$label = ($eDelivery['date'] === NULL) ?
				PassUi::getRank($eDelivery['rank']) :
				s("{rank}, {date}", ['rank' => PassUi::getRank($eDelivery['rank']), 'date' => PassUi::getDate($eDelivery['date'])]);

			$value = $eDelivery['walletDue'] ?
				s("{value} à régler", \util\TextUi::money($eDelivery['walletAmount'])) :
				\util\TextUi::money($eDelivery['walletAmount']);

			$items[] = [$label, $value];

		}

		$title = s("La cagnotte de votre abonnement {value}", $ePass['offer']['name']);

		$variables = [
			'offer' => encode($ePass['offer']['name']),
			'missing' => \util\TextUi::money($ePass['walletMissing']),
			'structure' => encode($eStructure['name']),
			'items' => rtrim(\main\MailStructureUi::getItemsText($items)),
			'left' => self::getLeft($ePass),
		];

		$blocks = [
			'items' => \main\MailStructureUi::getItems($items, s("Votre cagnotte")),
		];

		if($ePass['walletRefill']) {

			$url = \Lime::getUrl().'/payment/wallet:refill?id='.$ePass['customer']['id'];

			$template = s("Bonjour,

Votre cagnotte ne couvre plus vos prochaines livraisons de l'abonnement @offer. Il y manque @missing.
@items{left}
@refill

Cordialement,
@structure", ['left' => self::getLeftParagraph($ePass, "\n")]);

			$variables['refill'] = s("Recharger ma cagnotte")."\n".$url;
			$blocks['refill'] = \main\MailStructureUi::getAction(s("Recharger ma cagnotte"), $url);

		} else {

			$template = s("Bonjour,

Votre cagnotte ne couvre plus vos prochaines livraisons de l'abonnement @offer. Il y manque @missing.
Vous pouvez la recharger au retrait de votre panier.
@items{left}

Cordialement,
@structure", ['left' => self::getLeftParagraph($ePass)]);

		}

		return \main\MailStructureUi::formatTemplate($eStructure, $title, $template, $variables, $blocks);

	}

	/**
	 * La 1re ou la 2e relance d'une échéance passée et non réglée.
	 */
	public static function getReminderMail(Pass $ePass, Payment $ePayment, string $reminder): array {

		$ePass->expects(['structure', 'offer' => ['name']]);

		$eStructure = $ePass['structure'];

		$variables = self::getVariables($ePass, $ePayment) + [
			'dueDate' => \util\DateUi::textual($ePayment['dueAt']),
		];

		switch($reminder) {

			case \selling\Invoice::REMINDER_FIRST :

				$title = s("Relance de paiement pour votre abonnement {value}", $ePass['offer']['name']);

				$template = s("Bonjour,

Nous sommes toujours en attente de paiement pour la @rank de votre abonnement @offer, d'un montant de @amount.
Cette échéance était fixée au @dueDate.

Nous vous prions de bien vouloir régulariser la situation.
Si vous avez déjà réglé cette échéance, vous pouvez ignorer cette relance.

Cordialement,
@structure");

				break;

			case \selling\Invoice::REMINDER_SECOND :

				$ePayment->expects(['remindedAt']);

				$title = s("Deuxième relance pour votre abonnement {value}", $ePass['offer']['name']);

				$template = s("Bonjour,

Nous vous avons envoyé une relance le @reminded pour la @rank de votre abonnement @offer, d'un montant de @amount, et nous n'avons toujours pas reçu son règlement.
Cette échéance était fixée au @dueDate.

Nous vous demandons de régler cette échéance sans attendre. Si un problème vous en empêche, répondez à ce message pour que nous trouvions une solution ensemble.
Si vous avez réglé cette échéance entre-temps, vous pouvez ignorer cette relance.

Cordialement,
@structure");

				$variables['reminded'] = \util\DateUi::textual($ePayment['remindedAt']);

				break;

		}

		return \main\MailStructureUi::formatTemplate($eStructure, $title, $template, $variables);

	}

	/**
	 * L'e-mail que le producteur envoie depuis la fiche pour demander au client d'enregistrer sa carte, avec le lien
	 * vers la page de la carte, sous sa commande (`PassLib::requestCard()`).
	 */
	public static function getCardRequestMail(Pass $ePass): array {

		$ePass->expects(['structure', 'offer' => ['name']]);

		$url = \Lime::getUrl().PassUi::urlCard($ePass);

		$title = s("Régler votre abonnement {value} par carte", $ePass['offer']['name']);

		$template = s("Bonjour,

Vous pouvez faire débiter les échéances de votre abonnement @offer sur votre carte, le matin de chacune. Pour enregistrer votre carte, ouvrez cette page :
@link

Cordialement,
@structure");

		$variables = [
			'offer' => encode($ePass['offer']['name']),
			'structure' => encode($ePass['structure']['name']),
			'link' => $url,
		];

		$blocks = [
			'link' => \main\MailStructureUi::getAction(s("Enregistrer ma carte"), $url),
		];

		return \main\MailStructureUi::formatTemplate($ePass['structure'], $title, $template, $variables, $blocks);

	}

	/**
	 * L'e-mail d'un débit refusé sur la carte de l'abonnement, à la place de celui du jour de l'échéance : le lien de
	 * paiement de l'échéance quand la structure en propose, sinon le règlement auprès d'elle, et la carte retirée
	 * après le second refus de suite.
	 */
	public static function getCardFailedMail(Pass $ePass, Payment $ePayment, \payment\Link $eLink, bool $stopped): array {

		$ePass->expects(['structure', 'offer' => ['name']]);

		$eStructure = $ePass['structure'];

		$title = s("Échéance de votre abonnement {value} non débitée", $ePass['offer']['name']);

		$lines = [
			s("Bonjour,"),
			'',
			($ePayment['cardFailure'] === Payment::UNREACHABLE) ?
				s("Le débit de la @rank de votre abonnement @offer, de @amount, sur la carte que vous avez enregistrée n'a pas abouti. Aucune somme n'a quitté votre compte.") :
				s("Votre banque a refusé le débit de la @rank de votre abonnement @offer, de @amount, sur la carte que vous avez enregistrée. Aucune somme n'a quitté votre compte."),
		];

		if($eLink->notEmpty()) {
			$lines[] = s("Le lien ci-dessous vous permet de régler cette échéance en ligne jusqu'au @validUntil.");
			$lines[] = '@link';
		} else {
			$lines[] = s("Vous pouvez régler cette échéance au retrait de votre panier, ou directement auprès de @structure.");
		}

		if($stopped) {
			$lines[] = '';
			$lines[] = s("Après ce deuxième refus de suite, votre abonnement n'utilise plus cette carte. Vous réglez les échéances suivantes par le lien de chaque e-mail, ou vous enregistrez une autre carte depuis votre commande.");
		}

		$lines[] = '';
		$lines[] = s("Cordialement,");
		$lines[] = '@structure';

		$template = implode("\n", $lines);

		$variables = self::getVariables($ePass, $ePayment);
		$blocks = [];

		if($eLink->notEmpty()) {
			$variables['validUntil'] = \util\DateUi::textual($eLink['validUntil']);
			$variables['link'] = $eLink['url'];
			$blocks['link'] = \main\MailStructureUi::getAction(s("Régler l'échéance"), $eLink['url']);
		}

		return \main\MailStructureUi::formatTemplate($eStructure, $title, $template, $variables, $blocks);

	}

	/**
	 * L'e-mail à la structure d'un abonnement souscrit et payé sur une boutique, sous le réglage des commandes de la
	 * boutique (`emailNewSale`), avec les faits de l'e-mail de commande (`shop\MailUi::getNewStructureSale()`). Une offre
	 * au nombre de livraisons n'a pas de première livraison.
	 *
	 * @param \selling\Sale $eSale La vente payée, avec sa boutique et son point
	 */
	public static function getNewStructurePass(Pass $ePass, \selling\Sale $eSale): array {

		$ePass->expects(['offer' => ['name'], 'startAt', 'deliveries', 'price']);
		// Le point sans ses colonnes : une vente sans point en porte un vide
		$eSale->expects(['customer', 'shop' => ['name'], 'shopPoint']);

		$customer = $eSale['customer']->getName();

		$facts = [
			s("Boutique") => encode($eSale['shop']['name'])
		];

		if($ePass['startAt'] !== NULL) {
			$facts[s("Première livraison")] = PassUi::getDate($ePass['startAt']);
		}

		$facts[s("Nombre de livraisons")] = $ePass['deliveries'];

		if($eSale['shopPoint']->notEmpty()) {

			$label = match($eSale['shopPoint']['type']) {
				\shop\Point::PLACE => s("Point de retrait"),
				\shop\Point::HOME => s("Livraison à domicile")
			};

			$facts[$label] = encode($eSale['shopPoint']['name']);

		}

		$facts[s("Montant réglé")] = s("{amount} par carte bancaire", ['amount' => \util\TextUi::money($ePass['price'])]);

		// Le sujet part en texte brut, le corps en HTML : les noms ne s'échappent que pour le second
		$title = s("{customer} s'abonne à {offer}", ['customer' => $customer, 'offer' => $ePass['offer']['name']]);

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("<b>{customer}</b> s'abonne à <b>{offer}</b>.", [
			'customer' => encode($customer),
			'offer' => encode($ePass['offer']['name'])
		]).'</p>';

		return \main\MailSoftwareUi::format(
			$title,
			$content,
			facts: $facts,
			buttonLabel: s("Voir l'abonnement"),
			buttonUrl: \Lime::getUrl().PassUi::url($ePass),
			footer: FALSE
		);

	}

	/**
	 * L'e-mail au client d'un abonnement souscrit et payé sur une boutique, avec le point et le bouton de l'e-mail de
	 * commande (`\mail\CustomizeUi::getShopBlocks()`), sans en reprendre le modèle, qui lit la date de livraison de la
	 * boutique, absente d'une vente de souscription.
	 *
	 * @param \selling\Sale $eSale La vente payée, avec sa structure et son point relu en entier
	 */
	public static function getSubscribedMail(Pass $ePass, \selling\Sale $eSale): array {

		$ePass->expects(['offer' => ['name'], 'startAt', 'deliveries', 'price']);
		$eSale->expects(['structure' => ['name'], 'shopPoint']);

		$eStructure = $eSale['structure'];

		$items = [];

		if($ePass['startAt'] !== NULL) {
			$items[] = [s("Première livraison"), PassUi::getDate($ePass['startAt'])];
		}

		$items[] = [s("Nombre de livraisons"), $ePass['deliveries']];
		$items[] = [s("Montant réglé"), s("{amount} par carte bancaire", ['amount' => \util\TextUi::money($ePass['price'])])];

		$url = \Lime::getUrl().\selling\OrderUi::url($eSale);
		$address = \mail\CustomizeUi::getShopAddress($eSale);

		// Toutes posées, vides comprises : une variable absente laisserait son nom dans l'e-mail
		$variables = [
			'offer' => encode($ePass['offer']['name']),
			'structure' => encode($eStructure['name']),
			'items' => rtrim(\main\MailStructureUi::getItemsText($items)),
			'address' => '',
			'link' => s("Voir mon abonnement")."\n".$url,
		];

		$blocks = [
			'items' => \main\MailStructureUi::getItems($items, s("Votre abonnement")),
			'link' => \main\MailStructureUi::getAction(s("Voir mon abonnement"), $url),
		];

		// Le libellé du point dans les deux versions, pour que le texte brut ne lise pas l'adresse comme la suite du montant
		if($address !== '') {

			[$label, $blocks['address']] = \mail\CustomizeUi::getShopAddressPanel($eSale);

			$variables['address'] = $label."\n".$address;

		}

		// Le sujet part en texte brut : le nom de l'offre ne s'y échappe pas
		$title = s("Abonnement à {offer} validé", ['offer' => $ePass['offer']['name']]);

		// La ligne `@address` n'est posée qu'avec un point : vide, elle laisserait une rangée blanche dans le HTML
		$template = s("Bonjour,

@structure a bien reçu votre abonnement à @offer et son règlement.

@items{address}

@link

Merci et à bientôt,
@structure", ['address' => ($address === '') ? '' : "\n\n@address"]);

		return \main\MailStructureUi::formatTemplate($eStructure, $title, $template, $variables, $blocks);

	}

	// Ce qui reste à livrer de l'abonnement (`PassLib::fillNext()`), que les e-mails d'échéance et de cagnotte basse ne
	// disent qu'en paragraphe à part, après la liste, et seulement s'il en reste
	private static function getLeft(Pass $ePass): ?string {

		return ($ePass['left'] > 0) ?
			p("Il vous reste {value} livraison sur {total}.", "Il vous reste {value} livraisons sur {total}.", $ePass['left'], ['total' => $ePass['total']]) :
			NULL;

	}

	// La ligne `@left` n'est posée qu'avec un reste : vide, elle laisserait une rangée blanche dans le HTML. `$after` la
	// sépare de ce qui la suit sans ligne vide dans le gabarit, le bouton de recharge
	private static function getLeftParagraph(Pass $ePass, string $after = ''): string {
		return ($ePass['left'] > 0) ? "\n\n@left".$after : '';
	}

	// Les valeurs communes aux trois e-mails ; les noms écrits par le producteur sont encodés, le gabarit insérant ses valeurs telles quelles (`MailStructureUi::convertTemplate()`)
	protected static function getVariables(Pass $ePass, Payment $ePayment): array {

		return [
			'rank' => PassUi::getPaymentRank($ePayment['position']),
			'offer' => encode($ePass['offer']['name']),
			'amount' => \util\TextUi::money($ePayment['amount']),
			'structure' => encode($ePass['structure']['name']),
		];

	}

}
?>
