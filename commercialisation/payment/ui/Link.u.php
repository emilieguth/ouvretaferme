<?php
namespace payment;

class LinkUi {

	public static function getList(\selling\Sale|\selling\Invoice $eElement): string {

		if($eElement['cLink']->empty()) {
			return '';
		}

		$h = '<h3>';
			$h .= s("Liens de paiement").'  '.\main\DesignUi::getCounter($eElement['cLink']->count());
		$h .= '</h3>';
		$h .= new LinkUi()->showExistingLinks($eElement['cLink']);

		return $h;

	}

	public static function sentLinkToClient(Link $eLink): array {

		if($eLink['source'] === Link::SALE) {

			$eElement = $eLink['sale'];
			$name = \selling\SaleUi::getName($eElement);

		} else if($eLink['source'] === Link::INVOICE) {

			$eElement = $eLink['invoice'];
			$name = \selling\InvoiceUi::getName($eElement);

		}

		$eStructure = $eElement['structure'];

		$arguments = [
			'structureName' => encode($eStructure['name']),
			'amount' => \util\TextUi::money($eLink['amountIncludingVat']),
			'name' => encode($name),
			'url' => $eLink['url'],
		];

		$title = s("{value} vous envoie un lien pour régler votre commande", $eStructure['name']);

		$before = s("Bonjour,")."\n\n".s("{structureName} vous envoie un lien pour régler votre commande.", $arguments);
		$after = s("Merci et à bientôt,")."\n".$arguments['structureName'];

		$items = [
			[s("Référence"), $arguments['name']],
			[s("Montant"), $arguments['amount']],
		];

		$text = \main\MailStructureUi::toText($before)."\n\n";
		$text .= s("Référence : {name}", $arguments)."\n";
		$text .= s("Montant : {amount}", $arguments)."\n\n";
		$text .= s("Lien de paiement :")."\n".$arguments['url']."\n\n";
		$text .= \main\MailStructureUi::toText($after);

		$rows = \main\MailStructureUi::getText(nl2br($before));
		$rows .= \main\MailStructureUi::getItems($items);
		$rows .= \main\MailStructureUi::getAction(s("Régler ma commande"), $eLink['url']);
		$rows .= \main\MailStructureUi::getText(nl2br($after));

		return \main\MailStructureUi::formatRows($eStructure, $title, $text, $rows);

	}

	public static function getPaymentReceivedEmail(Link $eLink): array {

		if($eLink['source'] === Link::SALE) {

			$eElement = $eLink['sale'];
			$name = \selling\SaleUi::getName($eElement);
			$url = \Lime::getUrl().'/vente/'.$eElement['id'];
			$label = s("Voir la vente");

		} else if($eLink['source'] === Link::INVOICE) {

			$eElement = $eLink['invoice'];
			$name = \selling\InvoiceUi::getName($eElement);
			$url = \Lime::getUrl().'/ferme/'.$eLink['structure']['id'].'/factures/?name='.$eElement['number'];
			$label = s("Voir la facture");

		}

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("Un règlement a été effectué depuis un lien de paiement {partner}.", ['partner' => self::p('partner')->values[$eLink['partner']]]).'</p>';

		return \main\MailSoftwareUi::format(
			s("Paiement de {value} depuis un lien de paiement", $eElement['customer']->getName()),
			$content,
			facts: [
				s("Référence") => encode($name),
				s("Client") => encode($eElement['customer']->getName()),
				s("Montant payé") => \util\TextUi::money($eLink['amountIncludingVat']),
			],
			buttonLabel: $label,
			buttonUrl: $url,
			footer: FALSE
		);

	}

	public static function getPaymentConfirmationEmail(Link $eLink): array {

		if($eLink['source'] === Link::SALE) {

			$eElement = $eLink['sale'];
			$reference = s("commande {value}", $eElement['document']);
			$item = [s("Commande"), s("n°{id}", ['id' => $eElement['document']])];

		} else if($eLink['source'] === Link::INVOICE) {

			$eElement = $eLink['invoice'];
			$reference = s("facture {value}", $eElement['number']);
			$item = [s("Facture"), encode($eElement['number'])];

		}

		$title = s("Confirmation de paiement pour la {value}", $reference);

		$before = s("Bonjour,")."\n\n".s("Nous vous confirmons que votre paiement a bien été enregistré.");

		$items = [
			$item,
			[s("Montant réglé"), \util\TextUi::money($eLink['amountIncludingVat'])],
		];

		$after = s("Merci et à bientôt,")."\n".encode($eElement['structure']['name']);

		return \main\MailStructureUi::formatRows(
			$eElement['structure'],
			$title,
			self::getConfirmationText($before, $items, $after),
			\main\MailStructureUi::getText(nl2br($before)).\main\MailStructureUi::getItems($items).\main\MailStructureUi::getText(nl2br($after))
		);

	}

	protected static function getConfirmationText(string $before, array $items, string $after): string {

		return \main\MailStructureUi::toText($before)."\n\n"
			.\main\MailStructureUi::getItemsText($items)."\n"
			.\main\MailStructureUi::toText($after);

	}

	public static function getWalletRefillEmail(Link $eLink): array {

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("Une cagnotte a été créditée par carte bancaire avec {partner}.", ['partner' => self::p('partner')->values[$eLink['partner']]]).'</p>';

		return \main\MailSoftwareUi::format(
			s("Cagnotte créditée par {value}", $eLink['customer']->getName()),
			$content,
			facts: [
				s("Client") => encode($eLink['customer']->getName()),
				s("Montant payé") => \util\TextUi::money($eLink['amountIncludingVat']),
			],
			footer: FALSE
		);

	}

	public static function getWalletRefillConfirmationEmail(Link $eLink): array {

		$title = s("Confirmation de paiement par carte bancaire");

		$before = s("Bonjour,")."\n\n".s("Nous vous confirmons que votre cagnotte a bien été créditée.");

		$items = [
			[s("Montant réglé"), \util\TextUi::money($eLink['amountIncludingVat'])],
		];

		$after = s("Merci et à bientôt,")."\n".encode($eLink['customer']['structure']['name']);

		return \main\MailStructureUi::formatRows(
			$eLink['customer']['structure'],
			$title,
			self::getConfirmationText($before, $items, $after),
			\main\MailStructureUi::getText(nl2br($before)).\main\MailStructureUi::getItems($items).\main\MailStructureUi::getText(nl2br($after))
		);

	}

	public function create(\selling\Invoice|\selling\Sale $eElement, \Collection $cLink, array $partners, bool $sumupReconnect, bool $sumupLinkPayable): \Panel {

		if($eElement instanceof \selling\Invoice) {
			$source = Link::INVOICE;
		} else if($eElement instanceof \selling\Sale) {
			$source = Link::SALE;
		} else {
			throw new \UnsupportedException();
		}

		if($eElement instanceof \selling\Sale and $eElement['shop']->notEmpty()) {

			$h = '<div class="util-block-info">';
				$h .= '<h3>'.s("Il n'est pas possible de créer de lien de paiement pour les ventes des boutiques en ligne").'</h3>';
				$h .= '<p>'.s("Dissociez d'abord la vente de la boutique pour pouvoir créer un lien de paiement.").'</p>';
			$h .= '</div>';

		} else if($partners === []) {

			$h = '<div class="util-block-info">';
				$h .= '<p>'.self::getSumupReconnectText().'</p>';
				if($eElement['structure']->canManage()) {
					$h .= PartnerUi::getConnectButton($eElement['structure'], Link::SUMUP, s("Reconnecter mon compte SumUp"));
				}
			$h .= '</div>';

		} else {

			$form = new \util\FormUi();

			$h = $form->openAjax('/payment/link:doCreate');

			$h .= new LinkUi()->showExistingLinks($cLink);

			if($cLink->notEmpty()) {
				$h .= '<h3 class="mt-2">'.s("Créer un autre lien de paiement").'</h3>';
			}

			if($eElement['remaining'] > 0 and $eElement['remaining'] < $eElement['priceIncludingVat']) {
				$remaining = \main\DesignUi::getCallout(
					'info',
					$eElement instanceof \selling\Sale ?
						s("Il reste {value} à régler sur cette vente.", \util\TextUi::money($eElement['remaining'])) :
						s("Il reste {value} à régler sur cette facture.", \util\TextUi::money($eElement['remaining'])),
					'mt-1'
				);
			} else {
				$remaining = '';
			}

			if($eElement instanceof \selling\Invoice) {

				$h .= $form->group(
					s("Facture"),
					\selling\InvoiceUi::link($eElement)
				);

				if($eElement['priceIncludingVat'] !== NULL) {
					$h .= $form->group(
						s("Montant de la facture"),
						\util\TextUi::money($eElement['priceIncludingVat']).$remaining
					);
				}

			} else if($eElement instanceof \selling\Sale) {

				$h .= $form->group(
					s("Vente"),
					\selling\SaleUi::link($eElement)
				);

				if($eElement['priceIncludingVat'] !== NULL) {
					$h .= $form->group(
						s("Montant de la vente"),
						\util\TextUi::money($eElement['priceIncludingVat']).$remaining
					);
				}

			}

			$h .= $form->hidden('structure', $eElement['structure']['id']);
			$h .= $form->hidden('customer', $eElement['customer']['id']);
			$h .= $form->hidden('source', $source);
			if($eElement instanceof \selling\Invoice) {
				$h .= $form->hidden('invoice', $eElement['id']);
			} else if($eElement instanceof \selling\Sale) {
				$h .= $form->hidden('sale', $eElement['id']);
			}

			// Un compte SumUp sans le droit de paiement reste proposé à côté de Stripe, pour qu'on voie ce qui manque
			if(
				count($partners) > 1 or
				$sumupReconnect
			) {
				$h .= $form->dynamicGroup(new Link(), 'partner*', function(\PropertyDescriber $d) use($partners, $sumupLinkPayable, $eElement) {
					$d->required = TRUE;
					$d->values = [
						Link::STRIPE => self::getPartner(Link::STRIPE),
						$sumupLinkPayable ?
							[
								'value' => Link::SUMUP,
								'label' => self::getPartner(Link::SUMUP)
							] :
							[
								'value' => Link::SUMUP,
								'label' => self::getPartner(Link::SUMUP).\util\FormUi::info(self::getSumupReconnect($eElement['structure'])),
								'attributes' => ['disabled' => 'disabled']
							]
					];
					$d->default = $partners[0];
				});
			} else {
				$h .= $form->hidden('partner', $partners[0]);
			}

			$h .= $form->dynamicGroups(new Link(), ['validUntil*', 'amountIncludingVat*'], ['validUntil*' => function($d) use($form, $eElement) {
				$d->default = date('Y-m-d', \Clock::shift('now + 5 days'));
				$d->attributes = ['min' => date('Y-m-d', \Clock::shift('now + 1 day'))];
			},'amountIncludingVat*' => function($d) use($form, $eElement) {
				$d->default = $eElement['remaining'];
			}]);

			$h .= $form->group(
				content: $form->submit(s("Créer le lien de paiement"), ['data-waiter' => s("Création en cours")])
			);

			$h .= $form->close();

		}

		// Sans prestataire utilisable, le panneau ne s'ouvre que pour reconnecter SumUp (Sale::acceptDisplayPaymentLink())
		if($partners === []) {
			$title = s("Créer un lien de paiement par carte bancaire en ligne avec {partner}", ['partner' => self::getPartner(Link::SUMUP)]);
		} else if(
			count($partners) === 1 and
			$sumupReconnect === FALSE
		) {
			$title = s("Créer un lien de paiement par carte bancaire en ligne avec {partner}", ['partner' => self::getPartner($partners[0])]);
		} else {
			$title = s("Créer un lien de paiement par carte bancaire en ligne");
		}

		return new \Panel(
			id: 'panel-'.$source.'-update',
			title: $title,
			body: $h
		);

	}

	private static function getSumupReconnectText(): string {
		return s("Pour créer des liens de paiement avec SumUp, votre compte SumUp doit être reconnecté avec les autorisations nécessaires.");
	}

	private static function getSumupReconnect(\structure\Structure $eStructure): string {

		$reconnect = self::getSumupReconnectText();

		if($eStructure->canManage()) {
			$reconnect .= ' '.PartnerUi::getConnectButton($eStructure, Link::SUMUP, s("Reconnecter mon compte SumUp"), '');
		}

		return $reconnect;

	}

	protected static function getPartner(string $partner): string {

		return PartnerUi::getLogo($partner).' '.self::p('partner')->values[$partner];

	}

	public function showExistingPaymentLinksBlock(\Collection $cLink): string {

		if($cLink->empty()) {
			return '';
		}

		$h = '<div class="util-block-optional">';
			$h .= '<h3>'.p("Vous avez un lien de paiement actif", "Vous avez {value} liens de paiement actifs", $cLink->count()).'</h3>';
			$h .= new LinkUi()->showExistingLinks($cLink);
		$h .= '</div>';

		return $h;
	}

	public function showExistingLinks(\Collection $cLink): string {

		if($cLink->empty()) {
			return '';
		}

		// Avant SumUp, tous les liens passaient par Stripe : le prestataire ne se montre que lorsqu'il change
		$showPartner = in_array(Link::SUMUP, $cLink->getColumn('partner'));

		\Asset::css('payment', 'payment.css');

		$h = '<div class="util-cards util-cards-2 mb-2">';

			foreach($cLink as $eLink) {

				$actions = $this->getActions($eLink);

				$title = \util\TextUi::money($eLink['amountIncludingVat']);
				$title .= '<span class="badge '.match($eLink['status']) {
					Link::ACTIVE => 'badge-info',
					Link::PAID => 'badge-success',
					Link::EXPIRED, Link::INACTIVE => 'badge-off',
				}.'">'.self::p('status')->values[$eLink['status']].'</span>';

				$text = [s("Valable jusqu'au {value}", \util\DateUi::numeric($eLink['validUntil']))];

				if($showPartner) {
					$text[] = self::getPartner($eLink['partner']);
				}

				$more = '';

				if($eLink['sentToClientAt'] !== NULL) {
					$more .= '<p class="color-success">'.\Asset::icon('check-circle').' '.s("Envoyé par e-mail").'</p>';
				}

				$more .= '<p><a href="'.$eLink['url'].'" id="payment-url-'.$eLink['id'].'" class="payment-link-url">'.$eLink['url'].'</a></p>';

				$h .= '<div class="util-deck">';

					$h .= \main\DesignUi::getDeckHeadVisual('', $title, $text, aside: $actions ?: NULL, more: $more);

					if($eLink['status'] !== Link::PAID) {
						$h .= '<div class="util-deck-band util-deck-band-doors">';
							$h .= \util\TextUi::copy('#payment-url-'.$eLink['id'], s("Lien copié"), s("Copier le lien"), 'btn btn-sm btn-commercialisation-light');
						$h .= '</div>';
					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;
	}

	public function getActions(Link $eLink): string {

		if($eLink['status'] === Link::PAID) {
			return '';
		}

		$primaryList = '';

		if($eLink->acceptSend()) {
			$primaryList .= '<a data-ajax="/payment/link:doSend" post-id="'.$eLink['id'].'" class="dropdown-item">'.s("Envoyer au client par e-mail").'</a>';
		}

		$secondaryList = '';

		if($eLink->acceptDelete()) {
			$secondaryList .= '<a data-ajax="/payment/link:doDelete" post-id="'.$eLink['id'].'" class="dropdown-item">'.s("Supprimer").'</a>';
		}

		if($primaryList === '' and $secondaryList === '') {
			return '';
		}

		$items = $primaryList;

		if($secondaryList) {
			$items .= '<div class="dropdown-divider"></div>';
			$items .= $secondaryList;
		}

		return \main\DesignUi::getGear($items, s("Lien de paiement de {value}", \util\TextUi::money($eLink['amountIncludingVat'])));

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Link::model()->describer($property, [
			'validUntil' => s("Date limite de validité du lien"),
			'url' => s("Lien à communiquer au client"),
			'amountIncludingVat' => s("Montant du paiement demandé au client"),
			'status' => s("Statut du lien"),
			'partner' => s("Paiement par"),
		]);

		switch($property) {

			case 'amountIncludingVat':
				$d->unit = s("€ TTC");
				break;

			case 'partner':
				$d->field = 'radio';
				$d->values = [
					Link::STRIPE => s("Stripe"),
					Link::SUMUP => s("SumUp"),
				];
				break;

			case 'status':
				$d->values = [
					Link::ACTIVE => s("En attente de paiement"),
					Link::PAID => s("Payé"),
					Link::EXPIRED => s("Expiré"),
					Link::INACTIVE => s("Désactivé"),
				];
				break;

		}

		return $d;

	}

}
