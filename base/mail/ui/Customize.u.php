<?php
namespace mail;

class CustomizeUi {

	public function create(Customize $e, \selling\Sale $eSaleExample): \Panel {

		$e['template'] ??= self::getDefaultTemplate($e['type'], $eSaleExample);

		$h = '';

		if(
			in_array($e['type'], [Customize::SHOP_CONFIRMED_HOME, Customize::SHOP_CONFIRMED_PLACE]) and
			$eSaleExample['shop']->isPersonal()
		) {

			$h .= '<div class="util-block-info">';
				$h .= s("L'e-mail de confirmation de commande est le même pour toutes les commandes, quel que soit le mode de règlement utilisé. Vous devez en tenir compte lorsque vous le rédigez. Pensez à utiliser la variable <i>@payment</i> pour rappeler à votre client le mode de règlement qu'il a sélectionné. Notez que dans le cas où vous désactivez le choix du mode de règlement, la variable <i>@payment</i> sera vide.");
			$h .= '</div>';

		}

		return new \Panel(
			id: 'panel-customize-create',
			title: $this->getCreateTitle($e['type']),
			body: $this->getForm($e, ['template'], $this->getCreateVariables($e), $h, $this->getPreview($e, self::getSellingMail($e, $eSaleExample)))
		);

	}

	/**
	 * Avec `$mail`, le package garde une partie de l'e-mail hors du modèle : le champ se nomme d'après
	 * la place que le package lui donne (`$label`), le panneau porte seul le retour au
	 * texte par défaut, faute d'une page de réglages qui le proposerait, et l'aperçu ne renvoie pas à
	 * un bandeau que cet e-mail n'a pas.
	 */
	public function createDeclared(Customize $e, string $ui, \Element $eElementExample, ?\Closure $mail = NULL, ?\Closure $label = NULL, int $example = 0): \Panel {

		[$subject, $template] = $ui::getCustomizeDefault($e['type']);

		$e['subject'] ??= $subject;
		$e['template'] ??= $template;

		$preview = $this->getPreview($e, self::getDeclaredMail($e, $ui, $eElementExample, $mail), withConfiguration: $mail === NULL);

		return new \Panel(
			id: 'panel-customize-create',
			title: $ui::getCustomizeTitle($e['type']),
			subTitle: ($mail === NULL) ? NULL : encode($e['structure']['name']),
			body: $this->getForm(
				$e,
				['subject', 'template'],
				$ui::getCustomizeVariables($e['type']),
				'',
				$preview,
				($label === NULL) ? NULL : $label(),
				($mail === NULL) ? '' : $this->getReset($e),
				$example
			)
		);

	}

	protected function getReset(Customize $e): string {

		if($e->exists() === FALSE) {
			return '';
		}

		return ' <a data-ajax="/mail/customize:doDelete" post-id="'.$e['id'].'" data-confirm="'.s("Revenir sur le titre et le contenu par défaut ?").'" class="btn btn-outline-primary">'.s("Réinitialiser").'</a>';

	}

	protected function getForm(Customize $e, array $properties, array $variables, string $before, string $preview, ?string $templateLabel = NULL, string $submitAfter = '', int $example = 0): string {

		\Asset::css('mail', 'mail.css');
		\Asset::js('mail', 'customize.js');

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->openAjax('/mail/customize:doCreate', ['data-preview' => '/mail/customize:doPreview', 'onrender' => 'MailCustomize.init(this)']);

			$h .= '<div class="util-cards util-cards-2 util-cards-start mail-customize">';

				$h .= '<div>';

					$h .= $form->hidden('structure', $e['structure']);
					$h .= $form->hidden('type', $e['type']);

					if($e['shop']->notEmpty()) {
						$h .= $form->hidden('shop', $e['shop']);
					}

					// L'aperçu se recalcule sur l'élément d'où l'on vient.
					if($example > 0) {
						$h .= $form->hidden('example', $example);
					}

					$h .= $before;

					foreach($properties as $property) {
						$h .= $form->dynamicGroup($e, $property, ($property === 'template') ? function(\PropertyDescriber $d) use($variables, $templateLabel) {

							$d->after = $this->getVariables($variables);

							if($templateLabel !== NULL) {
								$d->label = $templateLabel;
							}

						} : NULL);
					}

					$h .= $form->group(
						content: $form->submit(s("Enregistrer")).$submitAfter
					);

				$h .= '</div>';

				$h .= $preview;

			$h .= '</div>';

		$h .= $form->close();

		return $h;

	}

	protected function getVariables(array $variables): string {

		$h = '<div class="mt-1">';
			$h .= '<div class="util-label">'.s("Variables").'</div>';
			$h .= '<table class="mail-customize-variables mt-1">';
				$h .= '<tbody>';

					foreach($variables as $name => $title) {

						$h .= '<tr>';
							$h .= '<td><button type="button" class="btn btn-sm btn-outline-primary" data-variable="@'.$name.'">@'.$name.'</button></td>';
							$h .= '<td>'.$title.'</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	public function getPreview(Customize $e, array $mail, bool $withConfiguration = TRUE): string {

		[$title, , $html] = $mail;

		$h = '<div id="mail-customize-preview" class="mail-customize-preview">';
			$h .= \main\DesignUi::getTitle('h3', s("Aperçu de l'e-mail"));
			if($withConfiguration) {
				$h .= \util\FormUi::info(s("Le bandeau et la signature se modifient sur la <link>page de configuration des e-mails</link>.", ['link' => '<a href="/structure/configuration:updateEmail?id='.$e['structure']->conf()['id'].'" target="_blank">']));
			}
			$h .= '<div class="util-label mt-1">'.s("Titre de l'e-mail").'</div>';
			$h .= '<p><b>'.encode($title).'</b></p>';
			$h .= '<div class="util-label">'.s("Contenu de l'e-mail").'</div>';
			$h .= '<div class="util-block util-block-sheet" style="font-weight: normal">'.$html.'</div>';
		$h .= '</div>';

		return $h;

	}

	public static function getSellingMail(Customize $e, \selling\Sale $eSaleExample): array {

		$eStructure = $e['structure'];

		switch($e['type']) {

			case Customize::SALE_ORDER_FORM_PRIVATE :
			case Customize::SALE_ORDER_FORM_PRO :
				return new \selling\PdfUi()->getOrderFormMail($eStructure, $eSaleExample, $e['type'], $e['template']);

			case Customize::SALE_DELIVERY_NOTE_PRIVATE :
			case Customize::SALE_DELIVERY_NOTE_PRO :
				return new \selling\PdfUi()->getDeliveryNoteMail($eStructure, $eSaleExample, $e['type'], $e['template']);

			case Customize::SALE_INVOICE_PRIVATE :
			case Customize::SALE_INVOICE_PRO :
				return new \selling\PdfUi()->getInvoiceMail($eStructure, $eSaleExample['invoice'], new \Collection([$eSaleExample]), $e['type'], $e['template']);

			case Customize::SALE_REMINDER_PRIVATE :
			case Customize::SALE_REMINDER_PRO :
			case Customize::SALE_REMINDER_SECOND_PRIVATE :
			case Customize::SALE_REMINDER_SECOND_PRO :
				return new \selling\PdfUi()->getReminderMail($eStructure, $eSaleExample['invoice'], new \Collection([$eSaleExample]), $e['type'], $e['template']);

			case Customize::SHOP_CONFIRMED_NONE :
			case Customize::SHOP_CONFIRMED_HOME :
			case Customize::SHOP_CONFIRMED_PLACE :

				$eSaleExample['shopPoint'] = match($e['type']) {
					Customize::SHOP_CONFIRMED_NONE => new \shop\Point(),
					Customize::SHOP_CONFIRMED_HOME => $eSaleExample['shopPoints'][\shop\Point::HOME],
					Customize::SHOP_CONFIRMED_PLACE => $eSaleExample['shopPoints'][\shop\Point::PLACE]
				};

				return \shop\MailUi::getSaleConfirmed($eSaleExample, $eSaleExample['cItem'], $eSaleExample['shop']->isShared(), $e['template']);

		}

	}

	/**
	 * Un titre vidé reprend celui par défaut, comme à l'envoi.
	 */
	public static function getDeclaredMail(Customize $e, string $ui, \Element $eElementExample, ?\Closure $mail = NULL): array {

		if($mail !== NULL) {
			return $mail($eElementExample, $e['subject'], $e['template']);
		}

		return self::getMail(
			$e['structure'],
			$e['subject'] ?? $ui::getCustomizeDefault($e['type'])[0],
			$e['template'],
			$ui::getCustomizeValues($e['type'], $eElementExample),
			$ui::getCustomizeBlocks($e['type'], $eElementExample)
		);

	}

	/**
	 * Un e-mail déclaré au registre, rendu sur son titre et son contenu : les valeurs arrivent encodées
	 * pour le HTML, comme celles de la vente, et le titre, qui part en texte, est décodé après remplacement.
	 */
	public static function getMail(\structure\Structure $eStructure, string $subject, string $template, array $variables, array $blocks, ?string $footer = NULL, ?string $footerText = NULL): array {

		$title = decode(\main\MailStructureUi::convertTemplate($subject, $variables));

		return \main\MailStructureUi::formatTemplate($eStructure, $title, $template, $variables, $blocks, footer: $footer, footerText: $footerText);

	}

	protected function getCreateTitle(string $type): string {

		return match($type) {

			Customize::SALE_ORDER_FORM_PRIVATE => s("Personnaliser l'e-mail pour les devis destinés aux clients particuliers"),
			Customize::SALE_ORDER_FORM_PRO => s("Personnaliser l'e-mail pour les devis destinés aux clients professionnels"),
			Customize::SALE_DELIVERY_NOTE_PRIVATE => s("Personnaliser l'e-mail pour les bons de livraison destinés aux clients particuliers"),
			Customize::SALE_DELIVERY_NOTE_PRO => s("Personnaliser l'e-mail pour les bons de livraison destinés aux clients professionnels"),
			Customize::SALE_INVOICE_PRIVATE => s("Personnaliser l'e-mail pour les factures destinées aux clients particuliers"),
			Customize::SALE_INVOICE_PRO => s("Personnaliser l'e-mail pour les factures destinées aux clients professionnels"),
			Customize::SALE_REMINDER_PRIVATE => s("Personnaliser l'e-mail pour les relances destinées aux clients particuliers"),
			Customize::SALE_REMINDER_PRO => s("Personnaliser l'e-mail pour les relances destinées aux clients professionnels"),
			Customize::SALE_REMINDER_SECOND_PRIVATE => s("Personnaliser l'e-mail pour les 2<sup>e</sup> relances destinées aux clients particuliers"),
			Customize::SALE_REMINDER_SECOND_PRO => s("Personnaliser l'e-mail pour les 2<sup>e</sup> relances destinées aux clients professionnels"),
			Customize::SHOP_CONFIRMED_NONE => s("Personnaliser l'e-mail de confirmation de commande"),
			Customize::SHOP_CONFIRMED_PLACE => s("Personnaliser l'e-mail de confirmation de commande pour les livraisons en point de retrait"),
			Customize::SHOP_CONFIRMED_HOME => s("Personnaliser l'e-mail de confirmation de commande pour les livraisons à domicile"),

		};

	}

	protected function getCreateVariables(Customize $e): array {

		return match($e['type']) {

			Customize::SALE_ORDER_FORM_PRIVATE, Customize::SALE_ORDER_FORM_PRO => [
				'number' => s("Numéro de devis"),
				'customer' => s("Nom du client"),
				'structure' => s("Nom de votre ferme"),
				'valid' => s("Date d'échéance du devis")
			],

			Customize::SALE_DELIVERY_NOTE_PRIVATE, Customize::SALE_DELIVERY_NOTE_PRO => [
				'number' => s("Numéro du bon de livraison"),
				'customer' => s("Nom du client"),
				'structure' => s("Nom de votre ferme"),
				'delivered' => s("Date de livraison")
			],

			Customize::SALE_INVOICE_PRIVATE, Customize::SALE_INVOICE_PRO,
			Customize::SALE_REMINDER_PRIVATE, Customize::SALE_REMINDER_PRO => [
				'number' => s("Numéro de facture"),
				'customer' => s("Nom du client"),
				'structure' => s("Nom de votre ferme"),
				'amount' => s("Montant de la facture"),
				'date' => s("Date de facturation"),
				'dueDate' => s("Date d'échéance"),
				'sales' => s("Ventes facturées")
			],

			Customize::SALE_REMINDER_SECOND_PRIVATE, Customize::SALE_REMINDER_SECOND_PRO => [
				'number' => s("Numéro de facture"),
				'customer' => s("Nom du client"),
				'structure' => s("Nom de votre structure"),
				'amount' => s("Montant de la facture"),
				'date' => s("Date de facturation"),
				'dueDate' => s("Date d'échéance"),
				'reminded' => s("Date de la première relance"),
				'sales' => s("Ventes facturées")
			],

			Customize::SHOP_CONFIRMED_NONE, Customize::SHOP_CONFIRMED_PLACE, Customize::SHOP_CONFIRMED_HOME => [
				'number' => s("Numéro de vente"),
				'structure' => s("Nom de votre ferme"),
				'customer' => s("Nom du client"),
				'amount' => s("Montant de la vente"),
				'products' => s("Liste des produits commandés"),
				'link' => s("Lien vers la page de confirmation de commande"),
				'payment' => s("Mode de règlement utilisé"),
				'delivery' => s("Date de livraison")
			] + (($e['type'] === Customize::SHOP_CONFIRMED_NONE) ? [] : [
				'address' => s("Adresse de livraison")
			]),

		};

	}

	public static function getSaleVariables(string $type, \structure\Structure $eStructure, ...$more): array {

		switch($type) {

			case Customize::SALE_ORDER_FORM_PRIVATE :
			case Customize::SALE_ORDER_FORM_PRO :

				[$eSale] = $more;

				return [
					'number' => $eSale->getOrderForm($eStructure),
					'customer' => encode($eSale['customer']->getLegalName()),
					'structure' => encode($eStructure['name']),
					'valid' => $eSale['orderFormValidUntil'] ? \util\DateUi::numeric($eSale['orderFormValidUntil']) : s("limite de validité inconnue"),
				];

			case Customize::SALE_DELIVERY_NOTE_PRIVATE :
			case Customize::SALE_DELIVERY_NOTE_PRO :

				[$eSale] = $more;

				return [
					'number' => $eSale->getDeliveryNote($eStructure),
					'customer' => encode($eSale['customer']->getLegalName()),
					'structure' => encode($eStructure['name']),
					'delivered' => \util\DateUi::numeric($eSale['deliveredAt'], \util\DateUi::DATE),
				];

			case Customize::SALE_INVOICE_PRIVATE :
			case Customize::SALE_INVOICE_PRO :
			case Customize::SALE_REMINDER_PRIVATE :
			case Customize::SALE_REMINDER_PRO :
			case Customize::SALE_REMINDER_SECOND_PRIVATE :
			case Customize::SALE_REMINDER_SECOND_PRO :

				[$eInvoice, $cSale] = $more;

				if($cSale->count() === 1) {
					$sales = s("Cette facture correspond à la livraison du {date}.", ['date' => \util\DateUi::numeric($cSale->first()['deliveredAt'])]);
				} else {

					$sales = s("Cette facture inclut :")."\n\n";

					foreach($cSale as $eSale) {
						$sales .= '- '.s("Livraison du {date} ({amount})", ['date' => \util\DateUi::numeric($eSale['deliveredAt']), 'amount' => \util\TextUi::money($eSale['priceIncludingVat'])])."\n";
					}

				}

				$variables = [
					'number' => encode($eInvoice['number']),
					'customer' => encode($eInvoice['customer']->getLegalName()),
					'structure' => encode($eStructure['name']),
					'amount' => \util\TextUi::money($eInvoice['priceIncludingVat']).($eInvoice['hasVat'] ? ' '.\selling\SaleUi::getTaxes(\selling\Sale::INCLUDING) : ''),
					'date' => \util\DateUi::textual($eInvoice['date']),
					'dueDate' => ($eInvoice['dueDate'] !== NULL) ? \util\DateUi::textual($eInvoice['dueDate']) : '?',
					'sales' => $sales
				];

				if(in_array($type, [Customize::SALE_REMINDER_SECOND_PRIVATE, Customize::SALE_REMINDER_SECOND_PRO], TRUE)) {
					$variables['reminded'] = \util\DateUi::textual($eInvoice['remindedAt']);
				}

				return $variables;

		}

	}

	public static function getShopVariables(string $type, \selling\Sale $eSale, \Collection $cItem, bool $group = TRUE): array {

		switch($type) {

			case Customize::SHOP_CONFIRMED_HOME :
			case Customize::SHOP_CONFIRMED_PLACE :
			case Customize::SHOP_CONFIRMED_NONE :

				$ePoint = $eSale['shopPoint'];

				if($eSale['hasVat'] and $eSale['type'] === \selling\Sale::PRO) {
					$amount = \util\TextUi::money($eSale['priceExcludingVat']).' '.$eSale->getTaxes();
				} else {
					$amount = \util\TextUi::money($eSale['priceIncludingVat']);
				}

				if($eSale['shop']['shared'] and $group) {

					$payment = self::getSharedPayment($eSale);
					$structure = NULL;
					$number = NULL;
					$customer = NULL;

					$products = '';

					foreach(self::getShopItemsByStructure($cItem) as [$name, $cItemStructure]) {

						$products .= '<u>'.encode($name).'</u>';
						$products .= "\n";
						$products .= self::getShopProducts($cItemStructure);
						$products .= "\n";

					}

				} else {

					if($eSale['shop']['hasPayment']) {

						if($eSale['cPayment']->empty()) {

							if($eSale['shop']['shared']) {
								$payment = s("Vous avez choisi de régler cette commande en direct avec vos producteurs.");
							} else {
								$payment = s("Vous avez choisi de régler cette commande en direct avec votre producteur.");
							}

						} else {

							$ePayment = $eSale['cPayment']->first();

							switch($ePayment['method']['fqn']) {

								case \payment\MethodLib::TRANSFER :
									$payment = s("Vous avez choisi de régler cette commande par virement bancaire.");
									break;

								case \payment\MethodLib::CARD :
									$payment = s("Vous avez choisi de régler cette commande par carte bancaire.")."\n";
									break;

								case \payment\MethodLib::ONLINE_CARD :
								case \payment\MethodLib::SUMUP_CARD :
									$payment = s("Vous avez choisi de régler cette commande par carte bancaire.")."\n";
									$payment .= s("Votre paiement a bien été accepté.");
									break;

								case \payment\MethodLib::WALLET :
									$payment = s("Vous avez choisi de régler cette commande avec votre cagnotte.")."\n";
									break;

								default :
									throw new \Exception('Not compatible');
							}
						}

					} else {
						$payment = '';
					}

					$paymentHow = self::getShopPaymentHow($eSale);

					if($paymentHow !== NULL) {
						$payment .= "\n".encode($paymentHow);
					}

					$products = self::getShopProducts($cItem);

					$structure = encode($eSale['structure']['name']);
					$number = $eSale['document'];
					$customer = encode($eSale['customer']->getName());

				}

				$products = rtrim($products);

				if(
					$eSale['shop']->isApproximate() and
					\selling\Item::containsApproximate($cItem)
				) {
					$products .= "\n\n".s("Certains produits de cette commande nécessitent une pesée, et le montant définitif pourra être légèrement différent.");
				}

				if($eSale->acceptUpdateByCustomer()) {
					$link = s("Vous pouvez consulter et modifier votre commande avec le lien suivant :")."\n";
				} else {
					$link = s("Vous pouvez consulter votre commande avec le lien suivant :")."\n";
				}
				$link .= \shop\ShopUi::confirmationUrl($eSale['shop'], $eSale['shopDate'], $eSale);

				$variables = [
					'number' => $number,
					'structure' => $structure,
					'customer' => $customer,
					'amount' => $amount,
					'products' => $products,
					'payment' => $payment,
					'link' => $link,
				];

				if($eSale['shopDate']['deliveryDate'] !== NULL) {

					$variables += [
						'delivery' => \util\DateUi::numeric($eSale['shopDate']['deliveryDate']),
					];

				}

				if($type !== Customize::SHOP_CONFIRMED_NONE) {

					$variables['address'] = self::getShopAddress($eSale);

				}

				return $variables;

		}

	}

	public static function getShopProducts(\Collection $cItem, string $mode = 'text'): string {

		$products = '';

		if($mode === 'html') {
			$products .= '<ul>';
		}

		foreach($cItem as $eItem) {

			$number = self::getShopNumber($eItem);

			if($mode === 'html') {
				$products .= '<li>';
				if($eItem['product']->notEmpty()) {
					$products .= \product\ProductUi::getVignette($eItem['product'], '1.5rem').'  ';
				}
			} else {
				$products .= '- ';
			}

			$products .= s("{name} : {number}", ['name' => encode($eItem['name']), 'number' => $number]);

			if($mode === 'html') {
				$products .= '</li>';
			} else {
				$products .= "\n";
			}

		}

		if($mode === 'html') {
			$products .= '</ul>';
		}

		return $products;

	}

	public static function getShopAddress(\selling\Sale $eSale, string $mode = 'text'): string {

		$ePoint = $eSale['shopPoint'];

		if($ePoint->empty()) {
			return '';
		}

		$eol = ($mode === 'html') ? '<br/>' : "\n";
		$line = fn(?string $value) => str_replace("\n", $eol, encode($value));

		return match($ePoint['type']) {

			\shop\Point::HOME => $line($eSale->getDeliveryAddress()),

			\shop\Point::PLACE => implode($eol, array_filter([
				$line($ePoint['name']),
				$line($ePoint['description']),
				$line($ePoint['address']),
				$line($ePoint['place'])
			]))

		};

	}

	/**
	 * Le libellé du point d'une vente et son panneau dans un e-mail au client, à n'appeler que sur une adresse non vide
	 * (`getShopAddress()`). Le libellé sert aussi à la version texte d'un e-mail qui le pose devant l'adresse.
	 */
	public static function getShopAddressPanel(\selling\Sale $eSale): array {

		$label = match($eSale['shopPoint']['type']) {
			\shop\Point::HOME => s("Adresse de livraison"),
			\shop\Point::PLACE => s("Point de retrait")
		};

		return [$label, \main\MailStructureUi::getPanel($label, self::getShopAddress($eSale, 'html'))];

	}

	/**
	 * Une commande collective payée par carte en une fois (`shop\SharedPaymentLib::notifyPaid()`) : le montant que
	 * chaque producteur a reçu, d'après les règlements de ses ventes. NULL pour une commande qui ne l'est pas.
	 */
	protected static function getSharedPayment(\selling\Sale $eSale): ?string {

		$items = self::getSharedPaymentItems($eSale);

		if($items === NULL) {
			return NULL;
		}

		$payment = s("Vous avez réglé cette commande par carte bancaire.");

		foreach($items as [$structure, $amount]) {
			$payment .= "\n".s("{amount} pour {structure}", ['amount' => $amount, 'structure' => $structure]);
		}

		return $payment;

	}

	// Les paires producteur, montant de `getSharedPayment()`, que le bloc « Règlement » pose en deux colonnes
	protected static function getSharedPaymentItems(\selling\Sale $eSale): ?array {

		if(
			$eSale['paymentStatus'] !== \selling\Sale::PAID or
			$eSale->offsetExists('cSale') === FALSE
		) {
			return NULL;
		}

		$items = [];

		foreach($eSale['cSale'] as $eSaleStructure) {

			foreach($eSaleStructure['cPayment'] as $ePayment) {

				if(
					$ePayment['status'] === \payment\Payment::PAID and
					$ePayment['method']['fqn'] === \payment\MethodLib::ONLINE_CARD
				) {
					$items[] = [encode($eSaleStructure['structure']['name']), \util\TextUi::money($ePayment['amountIncludingVat'])];
				}

			}

		}

		return $items;

	}

	// La ligne `@payment` des messages par défaut d'une boutique collective, posée seulement quand elle a un contenu
	protected static function getSharedPaymentLine(\selling\Sale $eSale): string {
		return (self::getSharedPayment($eSale) === NULL) ? '' : "\n\n@payment";
	}

	public static function getShopPaymentHow(\selling\Sale $eSale): ?string {

		if($eSale['shop']['hasPayment'] === FALSE) {
			return NULL;
		}

		if($eSale['cPayment']->empty()) {
			return $eSale['shop']['paymentOfflineHow'] ?: NULL;
		}

		return match($eSale['cPayment']->first()['method']['fqn']) {
			\payment\MethodLib::TRANSFER => $eSale['shop']['paymentTransferHow'] ?: NULL,
			default => NULL
		};

	}

	protected static function getShopNumber(\selling\Item $eItem): string {

		if($eItem['packaging'] === NULL) {
			return \product\UnitUi::getValue($eItem['number'], $eItem['unit']);
		}

		return p("{value} colis de {quantity}", "{value} colis de {quantity}", $eItem['number'], ['quantity' => \product\UnitUi::getValue($eItem['packaging'], $eItem['unit'])]);

	}

	public static function getShopItemsByStructure(\Collection $cItem): array {

		$groups = [];

		foreach($cItem->reindex(['product', 'structure']) as $cItemStructure) {
			$groups[] = [$cItemStructure->first()['structure']['name'], $cItemStructure];
		}

		return $groups;

	}

	public static function getShopItems(\Collection $cItem): array {

		$items = [];

		foreach($cItem as $eItem) {
			$items[] = [encode($eItem['name']), self::getShopNumber($eItem)];
		}

		return $items;

	}

	public static function getShopBlocks(string $type, \selling\Sale $eSale, \Collection $cItem, bool $group, array $variables): array {

		$blocks = [];

		if(($eSale['shop']['shared'] and $group) === FALSE) {

			$blocks['products'] = \main\MailStructureUi::getItems(self::getShopItems($cItem));

		} else {

			$blocks['products'] = '';

			foreach(self::getShopItemsByStructure($cItem) as [$name, $cItemStructure]) {
				$blocks['products'] .= \main\MailStructureUi::getItems(self::getShopItems($cItemStructure), encode($name));
			}

		}

		$sharedItems = ($eSale['shop']['shared'] and $group) ? self::getSharedPaymentItems($eSale) : NULL;

		// Le producteur à gauche, son montant à droite, comme les produits de la commande
		if($sharedItems !== NULL) {
			$blocks['payment'] = \main\MailStructureUi::getPanel(s("Règlement"), '<div style="padding-bottom: 8px;">'.s("Vous avez réglé cette commande par carte bancaire.").'</div>'.\main\MailStructureUi::getItemsTable($sharedItems));
		} else if(self::getShopPaymentHow($eSale) !== NULL) {
			$blocks['payment'] = \main\MailStructureUi::getPanel(s("Règlement"), nl2br($variables['payment']));
		}

		if(($variables['address'] ?? '') !== '') {
			[, $blocks['address']] = self::getShopAddressPanel($eSale);
		}

		$label = $eSale->acceptUpdateByCustomer() ? s("Voir et modifier ma commande") : s("Voir ma commande");

		$blocks['link'] = \main\MailStructureUi::getAction($label, \shop\ShopUi::confirmationUrl($eSale['shop'], $eSale['shopDate'], $eSale));

		return $blocks;

	}

	public static function getSaleBlocks(string $type, \structure\Structure $eStructure, ...$more): array {

		switch($type) {

			case Customize::SALE_INVOICE_PRIVATE :
			case Customize::SALE_INVOICE_PRO :
			case Customize::SALE_REMINDER_PRIVATE :
			case Customize::SALE_REMINDER_PRO :
			case Customize::SALE_REMINDER_SECOND_PRIVATE :
			case Customize::SALE_REMINDER_SECOND_PRO :

				[$eInvoice, $cSale] = $more;

				if($cSale->count() < 2) {
					return [];
				}

				$items = [];

				foreach($cSale as $eSale) {
					$items[] = [
						s("Livraison du {date}", ['date' => \util\DateUi::numeric($eSale['deliveredAt'])]),
						\util\TextUi::money($eSale['priceIncludingVat'])
					];
				}

				return ['sales' => \main\MailStructureUi::getItems($items, s("Livraisons facturées"))];

			default :
				return [];

		}

	}

	public static function getDefaultTemplate(string $type, ?\selling\Sale $eSale = NULL) {

		switch($type) {

			case Customize::SALE_ORDER_FORM_PRIVATE :
			case Customize::SALE_ORDER_FORM_PRO :
				return s("Bonjour,

Vous trouverez en pièce jointe notre proposition commerciale.

Cordialement,
@structure");

			case Customize::SALE_DELIVERY_NOTE_PRIVATE :
			case Customize::SALE_DELIVERY_NOTE_PRO :
				return s("Bonjour,

Vous trouverez en pièce jointe le bon de livraison pour la commande livrée le @delivered.

Cordialement,
@structure");

			case Customize::SALE_INVOICE_PRIVATE :
			case Customize::SALE_INVOICE_PRO :
				return s("Bonjour,

Vous trouverez en pièce jointe notre facture d'un montant de @amount.
@sales

Cordialement,
@structure");

			case Customize::SALE_REMINDER_PRIVATE :
			case Customize::SALE_REMINDER_PRO :
				return s("Bonjour,

Nous sommes toujours en attente de paiement pour la facture @number du @date d'un montant de @amount.
La date d'échéance de cette facture était fixée au @dueDate.

Nous vous prions de bien vouloir régulariser la situation.
Si vous avez déjà réglé cette facture, vous pouvez ignorer cette relance.

Cordialement,
@structure");

			case Customize::SALE_REMINDER_SECOND_PRIVATE :
				return s("Bonjour,

Nous vous avons relancé le @reminded au sujet de la facture @number du @date d'un montant de @amount, et nous n'avons toujours pas reçu son règlement.
Son échéance était fixée au @dueDate.

Nous vous demandons de régler cette facture sans attendre. Si un problème vous en empêche, répondez à ce message pour que nous trouvions une solution ensemble.
Si vous avez réglé cette facture entre-temps, vous pouvez ignorer cette relance.

Cordialement,
@structure");

			case Customize::SALE_REMINDER_SECOND_PRO :
				return s("Bonjour,

Malgré notre relance du @reminded, la facture @number du @date d'un montant de @amount reste impayée.
Son échéance était fixée au @dueDate.

Nous vous demandons de procéder à son règlement dans les plus brefs délais.
Si vous avez réglé cette facture entre-temps, vous pouvez ignorer cette relance.

Cordialement,
@structure");

			case Customize::SHOP_CONFIRMED_NONE :

				if($eSale['shop']['shared']) {

					if($eSale['shopDate']['deliveryDate'] === NULL) {
						$delivery = s("Votre commande a bien été enregistrée.");
					} else {
						$delivery = s("Votre commande pour le @delivery a bien été enregistrée.");
					}

					return s("Bonjour,

{delivery}

Vous avez commandé auprès des producteurs suivants :

@products{payment}

@link

Merci et à bientôt,
Vos producteurs", ['delivery' => $delivery, 'payment' => self::getSharedPaymentLine($eSale)]);

				} else {

					if($eSale['shopDate']['deliveryDate'] === NULL) {
						$delivery = s("Votre commande n°@number d'un montant de @amount a bien été enregistrée.");
					} else {
						$delivery = s("Votre commande n°@number d'un montant de @amount pour le @delivery a bien été enregistrée.");
					}

					return s("Bonjour,

{delivery}

Vous avez commandé :
@products

@payment

@link

Merci et à bientôt,
@structure", ['delivery' => $delivery]);

				}

			case Customize::SHOP_CONFIRMED_PLACE :

				if($eSale['shopDate']['deliveryDate'] === NULL) {
					$delivery = s("Vous pourrez venir retirer votre commande au point de retrait suivant :");
				} else {
					$delivery = s("Vous pourrez venir retirer votre commande le @delivery au point de retrait suivant :");
				}

				if($eSale['shop']['shared']) {

					return s("Bonjour,

Votre commande d'un montant total de @amount a bien été enregistrée.

Vous avez commandé auprès des producteurs suivants :

@products{payment}

{delivery}
@address

@link

Merci et à bientôt,
Vos producteurs", ['delivery' => $delivery, 'payment' => self::getSharedPaymentLine($eSale)]);

				} else {

					return s("Bonjour,

Votre commande n°@number d'un montant de @amount a bien été enregistrée.

Vous avez commandé :
@products

@payment

{delivery}
@address

@link

Merci et à bientôt,
@structure", ['delivery' => $delivery]);

				}

			case Customize::SHOP_CONFIRMED_HOME :

				if($eSale['shopDate']['deliveryDate'] === NULL) {
					$delivery = s("Votre commande vous sera livrée à l'adresse suivante :");
				} else {
					$delivery = s("Votre commande vous sera livrée le @delivery à l'adresse suivante :");
				}

				if($eSale['shop']['shared']) {

					return s("Bonjour,

Votre commande a bien été enregistrée.

Vous avez commandé auprès des producteurs suivants :

@products{payment}

{delivery}
@address

@link

Merci et à bientôt,
Vos producteurs", ['delivery' => $delivery, 'payment' => self::getSharedPaymentLine($eSale)]);

				} else {

					return s("Bonjour,

Votre commande n°@number d'un montant de @amount a bien été enregistrée.

Vous avez commandé :
@products

@payment

{delivery}
@address

@link

Merci et à bientôt,
@structure", ['delivery' => $delivery]);

				}

		}

	}

	/**
	 * L'e-mail tel qu'il partira, sous les gestes qui le personnalisent.
	 *
	 * `$fold` replie l'aperçu sous 768 px, pour une page qui liste plusieurs e-mails : leurs titres et
	 * leurs gestes tiennent alors dans l'écran. Un formulaire d'envoi le garde ouvert, l'aperçu y est ce
	 * qu'on valide.
	 *
	 * Le contenu est un document à part, qui porte ses styles en ligne : enveloppé, il échappe à ce que
	 * le bloc pose sur un tableau enfant (`.util-block > table`, `component.css`), écrit pour les
	 * tableaux du produit.
	 */
	public function getMailExample(string $title, string $content, bool $fold = FALSE): string {

		\Asset::css('mail', 'mail.css');

		$fields = '<dl class="util-presentation util-presentation-1 mail-customize-example-fields" style="column-gap: 2rem; row-gap: 0.5rem; max-width: 1000px">';
			$fields .= '<dt>'.s("Titre de l'e-mail").'</dt>';
			$fields .= '<dd><b>'.encode($title).'</b></dd>';
			$fields .= '<dt>'.s("Contenu de l'e-mail").'</dt>';
			$fields .= '<dd><div class="util-block util-block-sheet mail-customize-example-content" style="font-weight: normal"><div>'.$content.'</div></div></dd>';
		$fields .= '</dl>';

		if($fold === FALSE) {
			return '<div class="mt-2 mb-2 mail-customize-example">'.$fields.'</div>';
		}

		return \main\DesignUi::getFold(\main\DesignUi::getFoldHead('<b>'.s("Aperçu de l'e-mail").'</b>'), $fields, class: 'mt-2 mb-2 mail-customize-example util-fold-sm-down');

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Customize::model()->describer($property, [
			'subject' => s("Titre de l'e-mail"),
			'template' => s("Contenu de l'e-mail"),
		]);

		switch($property) {

			case 'template' :
				$d->attributes['style'] = 'height: 20rem';
				break;

		}

		return $d;

	}

}
?>
