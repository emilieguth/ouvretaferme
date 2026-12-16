<?php
namespace selling;

/**
 * Les réglages commerciaux d'une structure. Chaque formulaire reçoit la ligne de configuration à
 * laquelle la page a accroché la structure entière, dont ses champs lisent le pays, les moyens de
 * paiement et les adresses ; les documents d'exemple lisent `$eStructure->conf(Configuration::class)`.
 */
class ConfigurationUi {

	public function __construct() {

		\Asset::css('selling', 'configuration.css');

	}

	public function updateCommercialisation(Configuration $eConfiguration): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/selling/configuration:doUpdateCommercialisation', ['id' => 'selling-configuration-commercialisation', 'autocomplete' => 'off']);

			$h .= $form->hidden('id', $eConfiguration);

			$h .= $form->dynamicGroups($eConfiguration, ['pdfGrid', 'pdfNaturalOrder']);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return $h;

	}

	public function updateMarket(Configuration $eConfiguration): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/selling/configuration:doUpdateMarket', ['id' => 'selling-configuration-market', 'autocomplete' => 'off']);

			$h .= $form->hidden('id', $eConfiguration);

			$h .= $form->dynamicGroups($eConfiguration, ['marketSaleGroup', 'marketSalePaymentMethod', 'marketRound', 'marketSaleDefaultDecimal', 'marketReceiptRollSize', 'marketSaleClosing']);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return $h;

	}

	/**
	 * Les taux de TVA proposés par défaut aux ventes, sous la TVA de la structure, que seule une
	 * structure redevable voit.
	 */
	public function updateVat(\structure\Structure $eStructure): string {

		$eConfiguration = $eStructure->conf(Configuration::class);

		$form = new \util\FormUi();

		$h = $form->openAjax('/selling/configuration:doUpdateVat', ['id' => 'selling-configuration-vat', 'autocomplete' => 'off']);

			$h .= $form->hidden('id', $eConfiguration);

			$h .= $form->group(content: '<h3>'.s("Taux par défaut").'</h3>');

			// Les taux proposés suivent l'adresse de la structure affichée par l'écran, pas la ligne de
			// configuration, qui ne désigne la sienne que par son identifiant.
			$h .= $form->dynamicGroups($eConfiguration, ['defaultVat', 'defaultVatShipping'], [
				'defaultVat' => function(\PropertyDescriber $d) use($eStructure) {
					$d->values = \product\ProductUi::getVat($eStructure);
				},
				'defaultVatShipping' => function(\PropertyDescriber $d) use($eStructure) {
					$d->values = \product\ProductUi::getVat($eStructure);
				},
			]);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return $h;

	}

	/**
	 * Les devis, les bons de livraison et les factures sur une seule page, en onglets : ce qui leur est
	 * commun, puis un onglet par document, chacun avec son formulaire et son exemple, puis les cinq envois
	 * par e-mail. $tab ouvre un onglet nommé, celui d'une ancienne adresse ; sinon le dernier choisi revient.
	 */
	public function updateDocuments(Configuration $eConfiguration, Sale $eSaleExample, \Collection $cCustomize, ?string $tab): string {

		$eStructure = $eConfiguration['structure'];

		$form = new \util\FormUi();

		$tabs = \main\DesignUi::getTabItem('all', s("Tous"));
		$tabs .= \main\DesignUi::getTabItem('order-form', s("Devis"));
		$tabs .= \main\DesignUi::getTabItem('delivery-note', s("Bons de livraison"));
		$tabs .= \main\DesignUi::getTabItem('invoice', s("Factures"));
		$tabs .= \main\DesignUi::getTabItem('mails', s("E-mails"));

		$panels = '<div class="tab-panel" data-tab="all">';

			$panels .= $form->openAjax('/selling/configuration:doUpdateDocuments', ['id' => 'selling-configuration-documents', 'autocomplete' => 'off']);

				$panels .= $form->hidden('id', $eConfiguration);

				$panels .= $form->dynamicGroups($eConfiguration, ['documentContacts', 'documentItemDetails', 'documentTarget', 'documentCopy', 'paymentMode']);

				$panels .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			$panels .= $form->close();

		$panels .= '</div>';

		$panels .= '<div class="tab-panel" data-tab="order-form">';

			$panels .= $form->openAjax('/selling/configuration:doUpdateOrderForm', ['id' => 'selling-configuration-order-form', 'class' => 'mb-3', 'autocomplete' => 'off']);

				$panels .= $form->hidden('id', $eConfiguration);

				$panels .= $form->dynamicGroups($eConfiguration, ['orderFormDelivery', 'orderFormPaymentCondition', 'orderFormHeader', 'orderFormFooter']);

				$panels .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			$panels .= $form->close();

			$panels .= $this->getExample(new PdfUi()->getOrderForm($eSaleExample, $eSaleExample->getOrderForm($eStructure), $eStructure, $eSaleExample['cItem']));

		$panels .= '</div>';

		$panels .= '<div class="tab-panel" data-tab="delivery-note">';

			$panels .= $form->openAjax('/selling/configuration:doUpdateDeliveryNote', ['id' => 'selling-configuration-delivery-note', 'class' => 'mb-3', 'autocomplete' => 'off']);

				$panels .= $form->hidden('id', $eConfiguration);

				$panels .= $form->dynamicGroups($eConfiguration, ['deliveryNoteHeader', 'deliveryNoteFooter']);

				$panels .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			$panels .= $form->close();

			$panels .= $this->getExample(new PdfUi()->getDeliveryNote($eSaleExample, $eSaleExample->getDeliveryNote($eStructure), $eStructure, $eSaleExample['cItem']));

		$panels .= '</div>';

		$panels .= '<div class="tab-panel" data-tab="invoice">';

			$panels .= $form->openAjax('/selling/configuration:doUpdateInvoice', ['id' => 'selling-configuration-invoice', 'class' => 'mb-3', 'autocomplete' => 'off']);

				$panels .= $form->hidden('id', $eConfiguration);

				$panels .= $form->section('<h3>'.s("Mentions obligatoires des factures").'</h3>');
				$panels .= $form->dynamicGroups($eConfiguration, ['invoiceVatArticle293', 'invoiceCollection*', 'invoiceLateFees*', 'invoiceDiscount*']);

				$panels .= $form->section('<h3>'.s("Paiement des factures").'</h3>');

				$panels .= $form->group(
					self::p('invoiceDue')->label,
					$this->getInvoiceDueField($form, $eConfiguration),
					['data-wrapper' => 'invoiceDue invoiceDueDays invoiceDueMonth']
				);
				$panels .= $form->dynamicGroups($eConfiguration, ['invoiceSecondReminderDays', 'invoicePaymentCondition']);

				$panels .= $form->section('<h3>'.s("Textes des factures").'</h3>');

				$panels .= $form->dynamicGroups($eConfiguration, ['invoiceHeader', 'invoiceFooter']);

				$panels .= '<div class="util-block-info">';
					$panels .= '<h4>'.s("Personnaliser la nomenclature des factures").'</h4>';
					$panels .= '<p>'.s("La loi interdit de supprimer une facture et les documents comptables doivent être tenus sans altération d’aucune sorte. L’administration fiscale a besoin de vérifier la bonne continuité de votre numérotation de facturation. Un trou dans la numérotation constitue une infraction fiscale.").'</p>';
					$panels .= '<p>'.s("Si vous intégrez dans le préfixe de numérotation des factures l'année en cours, {siteName} se chargera chaque 1<sup>er</sup>
 janvier de mettre la nouvelle année et recommencer la numérotation à 1.").'</p>';
					$panels .= $form->dynamicGroups($eConfiguration, ['invoicePrefix', 'documentInvoices']);
				$panels .= '</div>';

				$panels .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			$panels .= $form->close();

			$panels .= $this->getExample(new PdfUi()->getInvoiceFromSale($eSaleExample['invoice'], $eSaleExample, $eStructure, $eSaleExample['cItem']));

		$panels .= '</div>';

		$panels .= '<div class="tab-panel" data-tab="mails">';

			$panels .= '<div class="tabs tabs-v" id="selling-configuration-mails" onrender="'.encode('Lime.Tab.restore(this, "order-form")').'">';

				$panels .= '<div class="tabs-item">';
					$panels .= \main\DesignUi::getTabItem('order-form', s("Devis"));
					$panels .= \main\DesignUi::getTabItem('delivery-note', s("Bons de livraison"));
					$panels .= \main\DesignUi::getTabItem('invoice', s("Factures"));
					$panels .= \main\DesignUi::getTabItem('reminder', s("Relances"));
					// Un onglet se range en flex, qui mangerait l'espace après l'exposant : le libellé reste un seul enfant
					$panels .= \main\DesignUi::getTabItem('reminder-second', '<span>'.s("2<sup>e</sup> relances").'</span>');
				$panels .= '</div>';

				$panels .= '<div class="tabs-panel">';

					foreach(['order-form', 'delivery-note', 'invoice', 'reminder', 'reminder-second'] as $type) {

						$panels .= '<div data-tab="'.$type.'" class="tab-panel'.($type === 'order-form' ? ' selected' : '').'">';
							$panels .= $this->updateDocumentMail($type, $eStructure, $eSaleExample, $cCustomize);
						$panels .= '</div>';

					}

				$panels .= '</div>';

			$panels .= '</div>';

		$panels .= '</div>';

		return \main\DesignUi::getPageTabs($tabs, panels: $panels, attributes: [
			'id' => 'selling-configuration-tabs',
			'onrender' => 'Lime.Tab.restore(this, "all", '.($tab === NULL ? 'null' : '"'.$tab.'"').')',
		]);

	}

	protected function getInvoiceDueField(\util\FormUi $form, Configuration $eConfiguration): string {

		$h = '<div class="selling-configuration-due">';
			$h .= '<div>';
				$h .= $form->dynamicField($eConfiguration, 'invoiceDue');
			$h .= '</div>';
			$h .= '<div class="selling-configuration-due-date">';
				$h .= $form->dynamicField($eConfiguration, 'invoiceDueDays');
				$h .= $form->dynamicField($eConfiguration, 'invoiceDueMonth');
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected function getExample(string $document): string {

		$h = '<div class="selling-configuration-example-wrapper">';
			$h .= '<div class="selling-configuration-example">';
				$h .= $document;
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	public function updateWallet(Configuration $eConfiguration): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/selling/configuration:doUpdateWallet', ['id' => 'selling-configuration-wallet', 'autocomplete' => 'off']);

			$h .= $form->hidden('id', $eConfiguration);

			$h .= $form->dynamicGroups($eConfiguration, ['walletPublic']);

			$h .= $form->section(content: '<h3 id="wallet-online">'.s("Paiement en ligne").'</h3>');
			$h .= $form->dynamicGroups($eConfiguration, ['walletOnline']);
			$h .= '<div class="selling-configuration-wallet-online">';
				if($eConfiguration['amapProducer']) {
					$h .= $form->section(content: \main\DesignUi::getCallout('info', s("Une échéance payée par carte recharge la cagnotte de l'adhérent de son montant arrondi à l'euro supérieur, au moins du minimum ci-dessous, et le surplus reste dans sa cagnotte. Une échéance qui dépasse le maximum n'est pas payable par carte.")));
				}
				$h .= $form->dynamicGroups($eConfiguration, ['walletOnlineDefault', 'walletOnlineMin', 'walletOnlineMax']);
			$h .= '</div>';

			$h .= '<div class="util-block mt-2">';
				$h .= $form->section('<h3>'.s("Paramétrage expert pour les boutiques en ligne").'</h3>'.\main\DesignUi::getCallout('info', s("Ces paramètres peuvent provoquer des incompréhensions avec vos clients s'ils sont mal configurés.")));
				$h .= $form->dynamicGroups($eConfiguration, ['walletShopNegative', 'walletShopAutoCreate', 'walletShopPaymentStatus']);
			$h .= '</div>';

			if($eConfiguration['structure']->hasAccounting()) {

				$h .= '<div class="util-block selling-configuration-wallet-accounting mt-2">';
					$h .= $form->section(content: '<h3>'.s("Comptabilité").'</h3>');
					$h .= $form->dynamicGroups($eConfiguration, ['walletHasAccounts', 'walletCustomerAccountNumber', 'walletGiftVoucherAccountNumber']);
				$h .= '</div>';

			}

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return $h;

	}

	public function updateDocumentMail(string $type, \structure\Structure $eStructure, Sale $eSaleExample, \Collection $cCustomize): string {

		$customizePrivate = match($type) {
			'order-form' => \mail\Customize::SALE_ORDER_FORM_PRIVATE,
			'delivery-note' => \mail\Customize::SALE_DELIVERY_NOTE_PRIVATE,
			'invoice' => \mail\Customize::SALE_INVOICE_PRIVATE,
			'reminder' => \mail\Customize::SALE_REMINDER_PRIVATE,
			'reminder-second' => \mail\Customize::SALE_REMINDER_SECOND_PRIVATE,
		};

		$customizePro = match($type) {
			'order-form' => \mail\Customize::SALE_ORDER_FORM_PRO,
			'delivery-note' => \mail\Customize::SALE_DELIVERY_NOTE_PRO,
			'invoice' => \mail\Customize::SALE_INVOICE_PRO,
			'reminder' => \mail\Customize::SALE_REMINDER_PRO,
			'reminder-second' => \mail\Customize::SALE_REMINDER_SECOND_PRO,
		};

		$h = '<div class="tabs tabs-h mb-3" id="selling-configure-mail-'.$type.'" onrender="'.encode('Lime.Tab.restore(this, "private")').'">';

			$h .= '<div class="tabs-item">';
				$h .= \main\DesignUi::getTabItem('private', s("Aux particuliers"));
				$h .= \main\DesignUi::getTabItem('pro', s("Aux professionnels"));
			$h .= '</div>';

			$h .= '<div data-tab="private" class="tab-panel selected">';

				$eCustomize = $cCustomize[$customizePrivate] ?? new \mail\Customize();

				$h .= \main\DesignUi::getTitle(
					NULL,
					'<div>'.\main\DesignUi::getCallout(
						'info',
						match($type) {
							'order-form' => s("Cet e-mail est envoyé lorsque vous envoyez un devis par e-mail à un client particulier."),
							'delivery-note' => s("Cet e-mail est envoyé lorsque vous envoyez un bon de livraison par e-mail à un client particulier."),
							'invoice' => s("Cet e-mail est envoyé lorsque vous envoyez une facture par e-mail à un client particulier."),
							'reminder' => s("Cet e-mail est envoyé lorsque vous envoyez une relance de paiement à un client particulier."),
							'reminder-second' => s("Cet e-mail est envoyé lorsque vous envoyez une 2<sup>e</sup> relance de paiement à un client particulier."),
						},
						'mb-0'
					).'</div>',
					'<div>'.
						'<a href="/mail/customize:create?structure='.$eStructure['id'].'&type='.$customizePrivate.'" class="btn btn-outline-primary">'.s("Personnaliser l'e-mail").'</a>'.
						($eCustomize->notEmpty() ? ' <a data-ajax="/mail/customize:doDelete" post-id="'.$eCustomize['id'].'" data-confirm="'.s("Revenir sur le titre et le contenu par défaut ?").'" class="btn btn-outline-primary">'.s("Réinitialiser").'</a>' : '').
					'</div>'
				);

				$h .= $this->getMailExample($type, $eStructure, $eSaleExample, $customizePrivate, $eCustomize->empty() ? NULL : $eCustomize['template']);

			$h .= '</div>';

			$h .= '<div data-tab="pro" class="tab-panel">';

				$eCustomize = $cCustomize[$customizePro] ?? new \mail\Customize();

				// La deuxième relance a son propre texte par défaut pour les professionnels, que
				// `InvoiceLib::reminder()` leur envoie sans passer par l'e-mail des particuliers.
				if($eCustomize->notEmpty() or $type === 'reminder-second') {

					$h .= \main\DesignUi::getTitle(
						NULL,
						'<div>'.\main\DesignUi::getCallout(
							'info',
							match($type) {
								'order-form' => s("Cet e-mail est envoyé lorsque vous envoyez un devis par e-mail à un client professionnel."),
								'delivery-note' => s("Cet e-mail est envoyé lorsque vous envoyez un bon de livraison par e-mail à un client professionnel."),
								'invoice' => s("Cet e-mail est envoyé lorsque vous envoyez une facture par e-mail à un client professionnel."),
								'reminder' => s("Cet e-mail est envoyé lorsque vous envoyez une relance de paiement à un client professionnel."),
								'reminder-second' => s("Cet e-mail est envoyé lorsque vous envoyez une 2<sup>e</sup> relance de paiement à un client professionnel."),
							},
							'mb-0'
						).'</div>',
						'<div>'.
							'<a href="/mail/customize:create?structure='.$eStructure['id'].'&type='.$customizePro.'" class="btn btn-outline-primary">'.s("Personnaliser l'e-mail").'</a>'.
							($eCustomize->notEmpty() ? ' <a data-ajax="/mail/customize:doDelete" post-id="'.$eCustomize['id'].'" data-confirm="'.s("Revenir sur le titre et le contenu par défaut ?").'" class="btn btn-outline-primary">'.s("Réinitialiser").'</a>' : '').
						'</div>'
					);

					$h .= $this->getMailExample($type, $eStructure, $eSaleExample, $customizePro, $eCustomize->empty() ? NULL : $eCustomize['template']);

				} else {

					$h .= '<div class="util-block-info">';
						$h .= '<p>';
							$h .= match($type) {
								'order-form' => s("Vous n'avez pas personnalisé l'e-mail pour les devis des clients professionnels. Vos clients professionnels recevront l'e-mail configuré pour les clients particuliers."),
								'delivery-note' => s("Vous n'avez pas personnalisé l'e-mail pour les bons de livraison des clients professionnels. Vos clients professionnels recevront l'e-mail configuré pour les clients particuliers."),
								'invoice' => s("Vous n'avez pas personnalisé l'e-mail pour les factures des clients professionnels. Vos clients professionnels recevront l'e-mail configuré pour les clients particuliers."),
								'reminder' => s("Vous n'avez pas personnalisé l'e-mail pour les relances de paiement aux clients professionnels. Vos clients professionnels recevront l'e-mail configuré pour les clients particuliers."),
							};
						$h .= '</p>';
						$h .= '<a href="/mail/customize:create?structure='.$eStructure['id'].'&type='.$customizePro.'" class="btn btn-secondary">'.s("Personnaliser l'e-mail").'</a>';
					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getMailExample(string $type, \structure\Structure $eStructure, Sale $eSaleExample, string $customize, ?string $template): string {

		[$title, , $html] = match($type) {
			'order-form' => new PdfUi()->getOrderFormMail($eStructure, $eSaleExample, $customize, $template),
			'delivery-note' => new PdfUi()->getDeliveryNoteMail($eStructure, $eSaleExample, $customize, $template),
			'invoice' => new PdfUi()->getInvoiceMail($eStructure, $eSaleExample['invoice'], new \Collection([$eSaleExample]), $customize, $template),
			'reminder', 'reminder-second' => new PdfUi()->getReminderMail($eStructure, $eSaleExample['invoice'], new \Collection([$eSaleExample]), $customize, $template),
		};

		return new \mail\CustomizeUi()->getMailExample($title, $html);

	}

	public function getInvoiceMention(string $type): string {

		return match($type) {
			'collection' => s("En cas de retard, une indemnité forfaitaire pour frais de recouvrement de 40 € sera exigée."),
			'lateFees' => s("Tout retard de paiement engendre une pénalité exigible à compter de la date d'échéance, calculée sur la base de trois fois le taux d'intérêt légal."),
			'discount' => s("Les règlements reçus avant la date d'échéance ne donneront pas lieu à escompte."),
		};

	}

	/**
	 * Les deux comptes des cagnottes se choisissent dans le plan comptable, par leur classe. Un numéro
	 * enregistré que le plan ne connaît plus garde sa valeur et se signale en erreur.
	 */
	private static function describeWalletAccount(\PropertyDescriber $d, string $delegate, string $class): void {

		$property = $d->property;

		$d->autocompleteDefault = function(Configuration $e) use($property, $delegate): \account\Account|\company\GenericAccount {

			if($e[$property]) {
				return $e[$delegate]()->fetch($e['structure']);
			}

			return new \account\Account();

		};

		$d->autocompleteBody = ['classPrefix' => $class];
		$d->wrapper = $property;
		$d->group = function(Configuration $e) use($property, $delegate): array {

			if(
				$e[$property] and
				$e[$delegate]()->fetch($e['structure'])->empty()
			) {
				return ['class' => 'form-error-wrapper'];
			}

			return [];

		};

		new \account\AccountUi()->query($d, GET('structure', 'structure\Structure'));

	}

	/**
	 * Les coordonnées qu'une structure peut renseigner pour ses documents. Le site se renseigne avec
	 * la présentation de la structure, que toutes n'ont pas.
	 */
	public static function getDocumentContactLabels(\structure\Structure $eStructure): array {

		$labels = [
			Configuration::EMAIL => s("E-mail"),
			Configuration::PHONE => s("Téléphone"),
		];

		if($eStructure->acceptPresentation()) {
			$labels[Configuration::WEBSITE] = s("Site internet");
		}

		return $labels;

	}

	/**
	 * Les coordonnées renseignées, telles qu'elles s'impriment sur les documents, à encoder. Le site
	 * perd son protocole et sa barre finale, qui allongent la ligne sans rien apprendre au client.
	 */
	public static function getDocumentContacts(\structure\Structure $eStructure): array {

		$contacts = [
			Configuration::EMAIL => $eStructure['legalEmail'],
		];

		if($eStructure['phone'] !== NULL) {
			$contacts[Configuration::PHONE] = $eStructure['phone'];
		}

		if(
			$eStructure->acceptPresentation() and
			$eStructure['url'] !== NULL
		) {
			$contacts[Configuration::WEBSITE] = preg_replace(['#^https?://#i', '#/+$#'], '', $eStructure['url']);
		}

		return $contacts;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Configuration::model()->describer($property, [
			'documentInvoices' => s("Prochain numéro de facture ou d'avoir"),
			'documentTarget' => s("Permettre l'édition de devis et de bons de livraison"),
			'documentContacts' => s("Coordonnées à afficher sur les devis, bons de livraison et factures"),
			'documentItemDetails' => s("Détail des articles à afficher sur les devis, bons de livraison et factures"),
			'defaultVat' => s("Taux de TVA par défaut sur vos produits"),
			'defaultVatShipping' => s("Taux de TVA par défaut sur les frais de livraison"),
			'defaultElectronicAddress' => s("Adresse de facturation électronique"),
			'paymentMode' => s("Modes de règlement affichés sur les devis et les factures"),
			'deliveryNoteHeader' => s("Ajouter un texte personnalisé affiché en haut des bons de livraison"),
			'deliveryNoteFooter' => s("Ajouter un texte personnalisé affiché en bas des bons de livraison"),
			'orderFormDelivery' => s("Afficher la date de livraison de la commande sur les devis"),
			'orderFormPaymentCondition' => s("Conditions de paiement affichées sur les devis"),
			'orderFormHeader' => s("Ajouter un texte personnalisé affiché en haut des devis"),
			'orderFormFooter' => s("Ajouter un texte personnalisé affiché en bas des devis"),
			'invoicePrefix' => s("Préfixe pour la numérotation des factures"),
			'invoiceDue' => s("Date d'échéance par défaut sur les factures"),
			'invoiceSecondReminderDays' => s("Permettre l'envoi d'une 2<sup>e</sup> relance"),
			'invoicePaymentCondition' => s("Conditions de paiement affichées sur les factures"),
			'invoiceHeader' => s("Ajouter un texte personnalisé affiché en haut des factures"),
			'invoiceFooter' => s("Ajouter un texte personnalisé affiché en bas des factures"),
			'invoiceCollection' => s("Mention relative aux frais de recouvrement"),
			'invoiceLateFees' => s("Mention relative aux pénalités de retard"),
			'invoiceDiscount' => s("Mention relative à l’escompte ou à son absence"),
			'invoiceVatArticle293' => s("Mention <i>TVA non applicable, art. 293 B du Code général des impôts</i> si vous n'êtes pas redevable de la TVA"),
			'documentCopy' => s("Recevoir une copie sur l'adresse e-mail de la structure des documents que vous envoyez aux clients"),
			'marketSaleClosing' => s("Clôture des ventes de la caisse"),
			'pdfGrid' => s("Nombre de commandes par page dans les exports PDF"),
			'pdfNaturalOrder' => s("Trier les commandes et les étiquettes exportées en PDF pour faciliter la découpe"),
			'emailDefaultTime' => s("Heure préférée pour l'envoi des campagnes d'e-mailing"),
			'marketSalePaymentMethod' => s("Moyen de paiement par défaut"),
			'marketSaleDefaultDecimal' => s("Quelle valeur voulez-vous saisir par défaut dans la caisse enregistreuse pour les produits vendus au poids ?"),
			'marketReceiptRollSize' => s("Quelle largeur souhaitez-vous utiliser pour l'impression du ticket de caisse ?"),
			'marketRound' => s("Arrondir les ventes aux 10 centimes inférieurs"),
			'marketSaleGroup' => s("Groupage des produits dans la caisse"),
			'walletPublic' => s("Permettre aux clients de consulter le solde et l'historique de leur cagnotte sur leur compte client"),
			'walletShopNegative' => s("Autoriser les clients à avoir un solde de cagnotte négatif lors de leurs achats sur les boutiques en ligne"),
			'walletShopAutoCreate' => s("Activer automatiquement et sans intervention de votre part la cagnotte pour les clients qui choisissent ce moyen de paiement dans les boutiques en ligne"),
			'walletShopPaymentStatus' => s("Débiter à la commande la cagnotte des clients dans les boutiques en ligne ?"),
			'walletOnline' => s("Autoriser les clients à recharger leur cagnotte en ligne par carte bancaire"),
			'walletOnlineDefault' => s("Montant proposé par défaut aux clients"),
			'walletOnlineMin' => s("Montant minimal demandé pour recharger la cagnotte"),
			'walletOnlineMax' => s("Montant maximal autorisé pour recharger la cagnotte"),
			'walletHasAccounts' => s("Enregistrer des numéros de compte pour les opérations liées aux cagnottes"),
			'walletCustomerAccountNumber' => s("Numéro de compte utilisé pour enregistrer les encaissements sur les cagnottes"),
			'walletGiftVoucherAccountNumber' => s("Numéro de compte utilisé pour enregistrer les cadeaux clients sur les cagnottes"),
		]);

		switch($property) {

			case 'documentInvoices' :
				$d->labelAfter = \util\FormUi::info(s("Si le numéro indiqué est déjà utilisé, alors le système affectera le premier numéro suivant non utilisé."));
				break;

			case 'defaultVat' :
				$d->field = 'select';
				$d->required = TRUE;
				break;

			case 'defaultVatShipping' :
				$d->field = 'select';
				$d->placeholder = s("Calculé automatiquement en fonction du taux de TVA des articles vendus");
				break;

			case 'marketSaleClosing' :
				$d->field = 'select';
				$d->required = TRUE;
				$d->values = [
					7 => s("Clôture automatique 7 jours après la vente"),
					30 => s("Clôture automatique 30 jours après la vente"),
					60 => s("Clôture automatique 60 jours après la vente"),
					90 => s("Clôture automatique 90 jours après la vente"),
					365 => s("Clôture automatique 1 an après la vente"),
				];
				$d->after = \util\FormUi::info(s("Vous avez l'obligation légale de clôturer les ventes réalisées avec la caisse enregistreuse. {siteName} le fait automatiquement avec un délai après la vente que vous choisissez."));
				break;

			case 'paymentMode' :
				$d->placeholder = s("Ex. : Paiement en espèces ou par virement bancaire. Coordonnées bancaires : FR76 XXXX XXXX XXXX XXXX XXX");
				$d->after = \util\FormUi::info(s("Indiquez ici les modes de règlement autorisés pour régler vos devis et factures."));
				break;

			case 'orderFormDelivery' :
			case 'documentCopy' :
			case 'invoiceDue' :
			case 'invoiceVatArticle293':
				$d->field = 'yesNo';
				break;

			case 'marketRound' :
				$d->field = fn(\util\FormUi $form, Configuration $e) => $form->radios('marketRound', [
					Configuration::ROUND_NO => s("non"),
					Configuration::ROUND_BUTTON => s("avec le bouton Arrondir"),
					Configuration::ROUND_AUTO => s("automatiquement"),
				], $e->getRoundMode(), ['required' => TRUE, 'columns' => 3]);
				break;

			case 'pdfGrid' :
				$d->field = 'select';
				$d->required = TRUE;
				$d->values = [
					Configuration::GRID_2X2 => s("Grille 2 x 2"),
					Configuration::GRID_3X2 => s("Grille 3 x 2"),
					Configuration::GRID_3X3 => s("Grille 3 x 3"),
				];
				break;

			case 'pdfNaturalOrder' :
				$d->field = 'yesNo';
				$d->labelAfter = \util\FormUi::info(s("Les étiquettes devront être coupées empilées après impression et déposées l'une sur l'autre du coin haut gauche au coin bas droite des feuilles pour conserver le tri"));
				break;

			case 'defaultElectronicAddress' :
				$d->prepend = \Asset::image('main', 'facturation-electronique-logo.png', ['style' => 'height: 1rem;']);
				break;

			case 'emailDefaultTime' :
				$d->labelAfter = \util\FormUi::info(s("En laissant ce champ vide, l'heure actuelle sera proposée par défaut"));
				break;

			case 'marketSalePaymentMethod' :
				$d->values = fn(Configuration $e) => $e['structure']['cPaymentMethod'] ?? $e->expects(['structure' => ['cPaymentMethod']]);
				break;

			case 'marketSaleDefaultDecimal' :
				$d->values = [
					Configuration::NUMBER => s("Saisir la quantité par défaut"),
					Configuration::PRICE => s("Saisir le prix par défaut")
				];
				break;

			case 'marketReceiptRollSize' :
				$d->values = [
					Configuration::SIZE_57 => s("57mm"),
					Configuration::SIZE_80 => s("80mm"),
				];
				$d->field = 'select';
				$d->required = TRUE;
				break;

			case 'marketSaleGroup':
				$d->values = [
					Configuration::CATEGORY => s("Grouper par catégorie"),
				];
				$d->field = 'select';
				$d->placeholder = s("Ne pas grouper les produits");
				break;

			case 'documentContacts' :
				$d->field = function(\util\FormUi $form, Configuration $e) {

					$labels = ConfigurationUi::getDocumentContactLabels($e['structure']);

					$values = [];
					foreach(ConfigurationUi::getDocumentContacts($e['structure']) as $contact => $value) {
						$values[$contact] = \util\FormUi::radioOption($labels[$contact], str_replace(['@', '.'], ['@<wbr>', '.<wbr>'], encode($value)));
					}

					return $form->checkboxes('documentContacts[]', $values, $e['documentContacts'], ['all' => FALSE, 'columns' => 2]);

				};
				$d->labelAfter = function(Configuration $e) {

					$missing = array_diff_key(ConfigurationUi::getDocumentContactLabels($e['structure']), ConfigurationUi::getDocumentContacts($e['structure']));

					if($missing === []) {
						return '';
					}

					return \util\FormUi::info(implode(', ', $missing).' <a href="'.\structure\StructureUi::urlStructureGeneral($e['structure']).'">'.s("Renseigner").'</a>');

				};
				break;

			case 'documentItemDetails' :
				$d->values = [
					Configuration::ADDITIONAL => s("Complément d'information"),
					Configuration::PACKAGING => s("Conditionnement"),
					Configuration::FROZEN => s("Surgelé"),
					Configuration::REFERENCE => s("Référence du produit"),
				];
				// Ce que PdfUi::getItemRow() imprime toujours sur une ligne d'article, montré coché en tête pour qu'on
				// voie à quoi s'ajoutent les réglages. Désactivées, ces cases ne se postent pas, et un groupe
				// entièrement décoché reste vide.
				$printed = [
					'name' => s("Nom"),
					'variety' => s("Variété"),
					'origin' => s("Origine"),
				];
				$d->field = fn(\util\FormUi $form, Configuration $e) => $form->checkboxes('documentItemDetails[]', $printed + $d->values, array_merge(array_keys($printed), $e['documentItemDetails']->values()), [
					'all' => FALSE,
					'columns' => 2,
					'callbackCheckboxAttributes' => fn($option, $key) => isset($printed[$key]) ? ['disabled' => 'disabled'] : [],
				]);
				break;

			case 'documentTarget' :
				$d->values = [
					Configuration::ALL => s("Pour tous les clients"),
					Configuration::PRIVATE => s("Pour les clients particuliers"),
					Configuration::PRO => s("Pour les clients professionnels"),
					Configuration::DISABLED => s("Désactiver cette fonctionnalité"),
				];
				$d->field = 'select';
				$d->required = TRUE;
				$d->after = \util\FormUi::info(s("L'édition des factures reste toujours disponible pour tous les clients."));
				break;

			case 'orderFormPaymentCondition' :
				$d->placeholder = s("Ex. : Acompte de 20 % à la signature du devis, et solde à la livraison.");
				$d->after = \util\FormUi::info(s("Indiquez ici les conditions de paiement données à vos clients après acceptation d'un devis."));
				break;

			case 'invoiceDueDays' :
				$d->prepend = s("À date de facturation").'   '.\Asset::icon('plus');
				$d->unit = s("jours");
				break;

			case 'invoiceSecondReminderDays' :
				$d->append = s("jours après la première relance");
				$d->after = \util\FormUi::info(s("Laissez vide pour ne pas proposer de 2<sup>e</sup> relance"));
				break;

			case 'invoiceDueMonth' :
				$d->attributes['callbackLabel'] = fn($input) => $input.'  '.s("Fin de mois");
				break;

			case 'invoicePrefix' :
				$d->placeholder = SellingSetting::INVOICE;
				break;

			case 'invoicePaymentCondition' :
				$d->placeholder = s("Ex. : Paiement à réception de facture.");
				$d->labelAfter = \util\FormUi::info(s("Indiquez ici les conditions de paiement données à vos clients pour régler vos factures."));
				break;

			case 'walletPublic' :
				$d->field = 'yesNo';
				$d->after = \util\FormUi::info(s("L'activation de cette option suppose une gestion de la cagnotte irréprochable car les clients verront l'ensemble des flux sur leur compte client."));
				break;

			case 'walletShopNegative' :
				$d->field = 'yesNo';
				$d->after = \util\FormUi::info(s("Si vous permettez à vos clients de dépenser leur cagnotte au delà de ce qui est disponible, c'est à vous de gérer la relation commerciale pour recouvrer les fonds qui vous seront dus."));
				break;

			case 'walletShopAutoCreate' :
				$d->field = 'yesNo';
				$d->after = \util\FormUi::info(s("Cette option ne fonctionne que si vous autorisez vos clients à avoir un solde négatif"));
				$d->before = \main\DesignUi::getCallout('info', '<b>'.s("Option non disponible").'</b>', 'selling-configuration-wallet-autocreate-disabled');
				break;

			case 'walletShopPaymentStatus' :
				$d->field = 'select';
				$d->required = TRUE;
				$d->values = [
					Configuration::PAID => s("Oui, et marquer la commande comme payée"),
					Configuration::NOT_PAID => s("Non, et laisser la commande comme non payée"),
				];

				$info = '<ul>';
					$info .= '<li>'.s("Si vous choisissez <b>OUI</b>, les clients ne pourront pas modifier ou annuler leur commande").'</li>';
					$info .= '<li>'.s("Si vous choisissez <b>NON</b>, ce sera à vous de marquer les ventes comme payées pour débiter les cagnottes de vos clients").'</li>';
					$info .= '<li>'.s("Les commandes passées dans les boutiques configurées avec des prix approximatifs seront toujours marquées comme non payées quelque soit la configuration que vous choisissez ici").'</li>';
				$info .= '</ul>';

				$d->after = \util\FormUi::info($info);
				break;

			case 'walletOnline' :
				$d->field = 'yesNo';
				$d->after = function(\util\FormUi $form, Configuration $e) {

					$h = s("Cette option sera sans effet si vous n'avez pas <link>relié votre compte {stripe} Stripe ou {sumup} SumUp</link>. <doc>En savoir plus</doc>.<br/>Les clients pourront recharger leur cagnotte :", ['link' => '<a href="'.\structure\StructureUi::urlPaymentStripe($e['structure']).'">', 'doc' => \learning\HelpUi::getLinkOpening(\learning\HelpUi::url('paiement-cagnotte')), 'stripe' => \Asset::icon('stripe'), 'sumup' => \payment\PartnerUi::getLogo(\payment\Link::SUMUP)]);
					$h .= '<ul>';
						$h .= '<li>'.s("depuis la page d'accueil de leur espace client sur {siteName}, si vous avez aussi activé {option} ;", ['option' => '<b>'.self::p('walletPublic')->label.'</b>']).'</li>';
						$h .= '<li>'.s("sur la page de choix du mode de règlement d'une boutique où la cagnotte est acceptée, quand elle ne suffit pas à régler la commande ;").'</li>';
						$h .= '<li>'.s("depuis le lien suivant, que vous pouvez leur communiquer.").'<br/>'.\Lime::getUrl().\payment\WalletUi::urlCustomerCredit($e['structure']).'</li>';
					$h .= '</ul>';

					return \util\FormUi::info($h);

				};
				break;

			case 'walletOnlineDefault' :
			case 'walletOnlineMin' :
			case 'walletOnlineMax' :
				$d->unit = s("€");
				break;

			case 'walletHasAccounts':
				$d->field = 'yesNo';
				$d->after = \util\FormUi::info(s("En enregistrant directement des numéros de compte pour les opérations liées aux cagnottes, vous pourrez les importer très facilement dans votre comptabilité."));
				break;

			case 'walletCustomerAccountNumber':
				self::describeWalletAccount($d, 'walletCustomerAccount?', \structure\StructureSetting::WALLET_CUSTOMER_CLASS);
				$d->labelAfter = \util\FormUi::info(s("Le compte 419 est fréquemment utilisé pour enregistrer les avances des clients."));
				break;

			case 'walletGiftVoucherAccountNumber':
				self::describeWalletAccount($d, 'walletGiftVoucherAccount?', \structure\StructureSetting::WALLET_GIFT_VOUCHER_CLASS);
				$d->labelAfter = \util\FormUi::info(s("Le compte 623 est fréquemment utilisé pour enregistrer les cadeaux aux clients."));
				break;

		}

		return $d;

	}

}
?>
