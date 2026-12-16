<?php
namespace invoicing;

Class EventUi {

	const PLATEFORME_E = 'emission';
	const PLATEFORME_R = 'reception';
	const SELLER = 'seller';
	const BUYER = 'buyer';

	/**
	 * L'historique de la facture dans la colonne de côté de sa page, en fil comme celui d'une facture de
	 * vente (`\selling\HistoryUi::getRows()`), du plus récent au plus ancien : chaque statut en phrase
	 * entière, sa pièce jointe, sa date et qui l'a donné, puis son motif et l'action que son émetteur attend,
	 * et chaque passage en comptabilité (`InvoicingLib::getAccountingHistory()`), qui mène à ses écritures.
	 */
	public function getHistory(Invoicing $eInvoicing, \Collection $cEvent, array $accountingHistory): string {

		$entries = [];

		foreach($cEvent as $eEvent) {
			$entries[] = [$eEvent['createdAt'], $this->getHistoryEvent($eInvoicing, $eEvent)];
		}

		foreach($accountingHistory as $accounting) {
			$entries[] = [$accounting['date'], $this->getHistoryAccounting($accounting)];
		}

		usort($entries, fn(array $entry1, array $entry2) => strcmp($entry2[0], $entry1[0]));

		$h = \main\DesignUi::getProcedure(implode('', array_column($entries, 1)), 'dots', class: 'mb-0');

		return $h;

	}

	private function getHistoryEvent(Invoicing $eInvoicing, Event $eEvent): string {

		$status = $this->getStatusText($eEvent['statusCode'], $eInvoicing, $eEvent['details']);

		if($eEvent->acceptDownloadAttachment()) {
			$status .= ' <a href="'.\structure\StructureUi::urlConnected('/invoicing/event:downloadAttachment').'&id='.$eEvent['id'].'" data-ajax-download data-waiter class="badge badge-accounting">'.\Asset::icon('paperclip').'</a>';
		}

		$details = [\util\DateUi::numeric($eEvent['createdAt'], \util\DateUi::DATE_HOUR_MINUTE)];

		if($eEvent['user']->notEmpty()) {
			$details[] = s("par {value}", $eEvent['user']->getName());
		}

		$stepContent = '<div>'.$status.'</div>';
		$stepContent .= '<div class="util-annotation">'.implode(' · ', $details).'</div>';

		if($eEvent['reason']) {

			$stepContent .= '<div class="util-annotation">'.$this->reasonText($eEvent['reason']).'</div>';

			$requestedActionCode = Event::getRequestedActionCode($eEvent['details']);

			if($requestedActionCode !== NULL) {
				$stepContent .= '<div class="util-annotation">'.$this->requestedActionText($requestedActionCode).'</div>';
			}

		}

		$h = \main\DesignUi::getProcedureStep($stepContent);

		return $h;

	}

	/**
	 * Un passage en comptabilité, avec les mots et la teinte de l'historique d'une facture de vente
	 * (`\selling\HistoryUi::getTint()`).
	 *
	 * @param array{fqn: string, hash: string, date: string, user: \user\User} $accounting
	 */
	private function getHistoryAccounting(array $accounting): string {

		$name = match($accounting['fqn']) {
			\preaccounting\InvoiceHistoryLib::PAYMENT => s("Règlement intégré en comptabilité"),
			\preaccounting\InvoiceHistoryLib::INVOICE => s("Facture intégrée en comptabilité"),
		};

		$url = \structure\StructureUi::urlConnected('/journal/livre-journal').'&hash='.$accounting['hash'].'&financialYearReset';

		$details = [\util\DateUi::numeric($accounting['date'], \util\DateUi::DATE_HOUR_MINUTE)];

		if($accounting['user']->notEmpty()) {
			$details[] = s("par {value}", $accounting['user']->getName());
		}

		$stepContent = '<div><a href="'.$url.'">'.$name.'</a></div>';
		$stepContent .= '<div class="util-annotation">'.implode(' · ', $details).'</div>';
		$h = \main\DesignUi::getProcedureStep($stepContent, tint: 'var(--accounting)');

		return $h;

	}

	/**
	 * Les statuts que la structure a envoyés à la plateforme sans qu'ils aboutissent, à relancer.
	 */
	public function getAbandonedWarning(Invoicing $eInvoicing): string {

		$h = '';

		foreach($eInvoicing['cOutgoingEventAbandoned'] as $eOutgoingEvent) {

			$content = s("L'envoi du statut « {value} » n'a pas abouti après plusieurs tentatives. Relancez-le depuis les actions de la facture s'il est disponible et nécessaire.", $this->getShortStatusText($eOutgoingEvent['statusCode']));

			if($eOutgoingEvent['lastError'] !== NULL) {
				$content .= ' '.s("La plateforme a répondu en dernier « {value} ».", encode($eOutgoingEvent['lastError']));
			}

			$h .= \main\DesignUi::getCallout('warning', $content, 'mb-1');

		}

		return $h;

	}


	public function add(Invoicing $eInvoicing, string $status): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= '<div class="util-block-optional">';
			$h .= new InvoicingUi()->getSummary($eInvoicing);
		$h .= '</div>';

		$h .= \main\DesignUi::getCallout('info', match($status) {
			InvoicingSetting::STATUS_REFUSED => s("Vous souhaitez refuser cette facture, choisissez la raison de votre refus pour informer votre fournisseur."),
			InvoicingSetting::STATUS_APPROVED_PARTIALLY => s("Pour approuver partiellement cette facture, indiquez la raison et ne conservez que les lignes que vous approuvez. Si vous ne pouvez pas approuver partiellement, refusez juste la facture et demandez à votre fournisseur de vous renvoyer une facture corrigée."),
			InvoicingSetting::STATUS_SUSPENDED => s("Vous souhaitez suspendre cette facture, choisissez la raison de cette suspension pour informer votre fournisseur."),
			InvoicingSetting::STATUS_DISPUTE => s("Vous souhaitez indiquer un litige sur cette facture, choisissez la raison du litige pour informer votre fournisseur."),
			InvoicingSetting::STATUS_COMPLETED => s("Vous souhaitez compléter cette facture"),
		});


		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/invoicing/invoicing:doAddEvent'), ['id' => 'invoicing-event-create', 'autocomplete' => 'off', 'binary' => TRUE]);

		$h .= $form->asteriskInfo();

		$h .= $form->hidden('id', $eInvoicing['id']);
		$h .= $form->hidden('statusCode', $status);

		$reasons = $this->getReasonsByStatus($status);

		$eEvent = new Event();

		if(count($reasons) > 0) {

			$h .= $form->dynamicGroup($eEvent, 'reason*', function(\PropertyDescriber $d) use ($reasons) {
				$d->field = 'select';
				usort($reasons, fn($val1, $val2) => $val1['label'] <=> $val2['label']);
				$d->values = $reasons;
			});

		}

		if(in_array($status, InvoicingSetting::WITH_NOTE_STATUSES)) {
			$h .= $form->group(s("Commentaire"), $form->textarea('note', attributes: ['placeholder' => s("Précisez le motif à destination de votre fournisseur (optionnel).")]));
		}

		if($status === InvoicingSetting::STATUS_COMPLETED) {

			\Asset::js('invoicing', 'invoicing.js');

			$file = '<label id="label-file" class="btn btn-outline-primary" onclick="Invoicing.uploadFile();">';
				$file .= s("Choisir un fichier sur mon ordinateur");
			$file .= '</label>';
			$file .= ' <span id="label-file-name" class="util-annotation"></span>';
			$h .= $form->group(s("Pièce jointe"), $file.$form->file('attachment', ['class' => 'hide', 'accept' => '.pdf,.jpg,.jpeg,.png', 'onchange' => 'Invoicing.updateFileName(this);']));

		}

		if($status === InvoicingSetting::STATUS_APPROVED_PARTIALLY) {

			$articles = '<table class="tr-even tr-hover">';
				$articles .= '<thead>';
					$articles .= '<tr>';
						$articles .= '<td class="td-checkbox"></td>';
						$articles .= '<th class="td-min-content">'.s("Référence").'</th>';
						$articles .= '<th>'.s("Désignation").'</th>';
						$articles .= '<th class="text-end">'.s("Quantité").'</th>';
						$articles .= '<th class="text-end">'.s("Prix unitaire").'</th>';
						$articles .= '<th class="text-end">'.s("Montant");
							if($eInvoicing['hasVat']) {
								$articles .= ' <span class="util-annotation">'.s("HT").'</span>';
							}
						$articles .= '</td>';
						$articles .= '<td>'.s("TVA").'</td>';
					$articles .= '</tr>';
				$articles .= '</thead>';
				$articles .= '<tbody>';

				foreach($eInvoicing['cLine'] as $eLine) {

					if($eLine->isAccountable() === FALSE) {
						continue;
					}

					$unit = LineUi::getFqnFromCode($eLine['unitCodeQuantity']);

					$articles .= '<tr>';
						$articles .= '<td class="td-checkbox">';
							$articles .= '<input type="checkbox" name="lines[]" value="'.$eLine['id'].'" checked/>';
						$articles .= '</td>';
						$articles .= '<td class="td-min-content">'.encode($eLine['identifier']).'</td>';
						$articles .= '<td>';
							$articles .= LineUi::getName($eInvoicing, $eLine);
							if(empty($eLine['attributes']) === FALSE) {
								foreach($eLine['attributes'] as $attribute) {
									$articles .= '<div class="item-item-product-description">'.encode($attribute['name']). ' : '.encode($attribute['value']).'</div>';
								}
							}
						$articles .= '</td>';

						$articles .= '<td class="item-item-number text-end">'.LineUi::getNumber($eLine, $unit).'</td>';
						$articles .= '<td class="text-end">';
							$articles .= LineUi::getUnitPrice($eLine);
							if($unit !== NULL) {
								$articles .= ' <span class="util-annotation">'.\product\UnitUi::getBy($unit, short: TRUE).'</span>';
							}
						$articles .= '</td>';
						$articles .= '<td class="item-item-number text-end">';
							$articles .= ($eLine['netPriceExcludingVat'] === NULL ? '' : \util\TextUi::money($eLine['netPriceExcludingVat']));
						$articles .= '</td>';
						if($eInvoicing['hasVat']) {
							$articles .= '<td class="text-center">'.s('{value} %', $eLine['vatRate']).'</td>';
						}
					$articles .= '</tr>';

				}

				$articles .= '</tbody>';
			$articles .= '</table>';

			$h .= $form->group(s("Articles approuvés"), $articles);

		}

		$h .= $form->group(
			content: $form->submit(s("Enregistrer"))
		);

		$h .= $form->close();

		return new \Panel(
			id: 'invoicing-invoice-thirdParty-update',
			title: match($status) {
				InvoicingSetting::STATUS_REFUSED => s("Refuser une facture"),
				InvoicingSetting::STATUS_APPROVED_PARTIALLY => s("Approuver partiellement une facture"),
				InvoicingSetting::STATUS_SUSPENDED => s("Suspendre une facture"),
				InvoicingSetting::STATUS_DISPUTE => s("Indiquer un litige sur une facture"),
				InvoicingSetting::STATUS_COMPLETED => s("Compléter une facture"),
			},
			body: $h
		);

	}

	public function getReasonsByStatus(string $status): array {

		$reasons = match($status) {

			InvoicingSetting::STATUS_REFUSED => [
				EventSetting::REASON_VAT_RATE,
				EventSetting::REASON_TOTAL_AMOUNT,
				EventSetting::REASON_CALCULATION,
				EventSetting::REASON_NOT_COMPLIANT,
				EventSetting::REASON_DUPLICATE,
				EventSetting::REASON_RECEIVER,
				EventSetting::REASON_UNKNOWN_TRANSACTION,
				EventSetting::REASON_UNKNOWN_SUPPLIER,
				EventSetting::REASON_CONTRACT_OVER,
				EventSetting::REASON_ALREADY_INVOICED,
				EventSetting::REASON_ORDER_NUMBER, // Utilisable uniquement si un numéro de commande a été fourni par l'acheteur avant la facturation
				EventSetting::REASON_E_ADDRESS,
				EventSetting::REASON_CONTRACT_REFERENCE_MISSING,
			],
			InvoicingSetting::STATUS_DISPUTE => [
				EventSetting::REASON_OTHER,
				EventSetting::REASON_BANK_ACCOUNT_ERROR,
				EventSetting::REASON_VAT_RATE,
				EventSetting::REASON_TOTAL_AMOUNT,
				EventSetting::REASON_CALCULATION,
				EventSetting::REASON_NOT_COMPLIANT,
				EventSetting::REASON_DUPLICATE,
				EventSetting::REASON_RECEIVER,
				EventSetting::REASON_UNKNOWN_TRANSACTION,
				EventSetting::REASON_UNKNOWN_SUPPLIER,
				EventSetting::REASON_CONTRACT_OVER,
				EventSetting::REASON_ALREADY_INVOICED,
				EventSetting::REASON_ORDER_NUMBER, // Utilisable uniquement si un numéro de commande a été fourni par l'acheteur avant la facturation
				EventSetting::REASON_E_ADDRESS,
				EventSetting::REASON_SIRET,
				EventSetting::REASON_ROUTAGE,
				EventSetting::REASON_CONTRACT_REFERENCE_MISSING,
				EventSetting::REASON_INCORRECT_REFERENCE,
				EventSetting::REASON_UNIT_PRICE,
				EventSetting::REASON_DISCOUNT,
				EventSetting::REASON_QUANTITY,
				EventSetting::REASON_ITEM,
				EventSetting::REASON_PAYMENT_MODE,
				EventSetting::REASON_QUALITY,
				EventSetting::REASON_PARTIAL_DELIVERY,
			],
			InvoicingSetting::STATUS_APPROVED_PARTIALLY => [
				EventSetting::REASON_OTHER,
				EventSetting::REASON_ORDER_NUMBER, // Utilisable uniquement si un numéro de commande a été fourni par l'acheteur avant la facturation
				EventSetting::REASON_SIRET,
				EventSetting::REASON_ROUTAGE,
				EventSetting::REASON_CONTRACT_REFERENCE_MISSING,
				EventSetting::REASON_INCORRECT_REFERENCE,
				EventSetting::REASON_UNIT_PRICE,
				EventSetting::REASON_DISCOUNT,
				EventSetting::REASON_QUANTITY,
				EventSetting::REASON_ITEM,
				EventSetting::REASON_PAYMENT_MODE,
				EventSetting::REASON_QUALITY,
				EventSetting::REASON_PARTIAL_DELIVERY,
			],
			InvoicingSetting::STATUS_SUSPENDED => [
				EventSetting::REASON_DOCUMENT,
				EventSetting::REASON_BANK_ACCOUNT_ERROR,
				EventSetting::REASON_ORDER_NUMBER, // Utilisable uniquement si un numéro de commande a été fourni par l'acheteur avant la facturation
				EventSetting::REASON_SIRET,
				EventSetting::REASON_ROUTAGE,
				EventSetting::REASON_CONTRACT_REFERENCE_MISSING,
				EventSetting::REASON_INCORRECT_REFERENCE,
			],
			default => [],

		};

		return array_map(fn($reason) => ['value' => $reason, 'label' => $this->reasonText($reason)], $reasons);

	}

	public function reasonText(string $reason): string {

		return match($reason) {
			EventSetting::REASON_DOCUMENT => s("Justificatif absent ou insuffisant"),
			EventSetting::REASON_VAT_RATE => s("Taux de TVA erroné"),
			EventSetting::REASON_TOTAL_AMOUNT => s("Montant total erroné"),
			EventSetting::REASON_CALCULATION => s("Erreur de calcul de la facture"),
			EventSetting::REASON_NOT_COMPLIANT => s("Mention légale manquante"),
			EventSetting::REASON_DUPLICATE => s("Facture en doublon"),
			EventSetting::REASON_RECEIVER => s("Erreur de destinataire"),
			EventSetting::REASON_UNKNOWN_TRANSACTION => s("Transaction inconnue"),
			EventSetting::REASON_UNKNOWN_SUPPLIER => s("Emetteur de facture inconnu"),
			EventSetting::REASON_CONTRACT_OVER => s("Contrat terminé"),
			EventSetting::REASON_ALREADY_INVOICED => s("Déjà facturé sur une autre facture"),
			EventSetting::REASON_ORDER_NUMBER => s("N° de commande erroné, inexistant ou déjà facturé"),
			EventSetting::REASON_E_ADDRESS => s("Adresse de facturation électronique du destinataire erronée"),
			EventSetting::REASON_CONTRACT_REFERENCE_MISSING => s("Référence contractuelle nécessaire et absente"),
			EventSetting::REASON_INCORRECT_REFERENCE => s("Référence incorrecte"),
			EventSetting::REASON_OTHER => s("Autre (ajouter une note)"),
			EventSetting::REASON_BANK_ACCOUNT_ERROR => s("Erreur de coordonnées bancaires"),
			EventSetting::REASON_SIRET => s("SIRET erroné ou absent"),
			EventSetting::REASON_ROUTAGE => s("Code routage erroné ou absent"), // Si exigé
			EventSetting::REASON_UNIT_PRICE => s("Prix unitaires incorrects"),
			EventSetting::REASON_DISCOUNT => s("Remise erronée"),
			EventSetting::REASON_QUANTITY => s("Quantité facturée incorrecte"),
			EventSetting::REASON_ITEM => s("Article facturé incorrect"),
			EventSetting::REASON_PAYMENT_MODE => s("Modalités de paiement incorrectes"),
			EventSetting::REASON_QUALITY => s("Qualité d'article livré incorrecte"),
			EventSetting::REASON_PARTIAL_DELIVERY => s("Problème de livraison"),

			// Motifs de rejet fonctionnel posés par le PPF (fr:213)
			EventSetting::REASON_REJ_SEMAN => s("Analyse du format sémantique"),
			EventSetting::REASON_REJ_UNI => s("Contrôle d'unicité"),
			EventSetting::REASON_REJ_COH => s("Contrôle de cohérence des données"),
			EventSetting::REASON_REJ_ADR => s("Contrôle d'adressage"),
			EventSetting::REASON_REJ_CONT_B2G => s("Contrôle B2G (n° d'engagement)"),
			EventSetting::REASON_REJ_REF_PJ => s("Référence de pièce jointe erronée"),
			EventSetting::REASON_REJ_ASS_PJ => s("Erreur d'association de la pièce jointe"),
			EventSetting::REASON_REJ_PER => s("Contrôle de période"),
			EventSetting::REASON_REJ_INC => s("Incohérence des statuts du cycle de vie"),
			EventSetting::REASON_REJ_INEX => s("Statut inexistant"),
			EventSetting::REASON_REJ_RG => s("Règle de gestion non respectée"),
			EventSetting::REASON_REJ_HAB => s("Erreur d'habilitation ou de rôle"),
			EventSetting::REASON_REJ_ENCAISSEMENT => s("Encaissement non réparti par taux de TVA"),
			EventSetting::REASON_REJ_VAL_INC => s("Valeur incorrecte"),

			// Motifs d'irrecevabilité posés par le PPF (fr:501)
			EventSetting::REASON_IRR_TAILLE => s("Taille du flux non conforme"),
			EventSetting::REASON_IRR_UNICITE => s("Flux en doublon"),
			EventSetting::REASON_IRR_VIDE => s("Flux vide"),
			EventSetting::REASON_IRR_FORM => s("Format du nom de l'enveloppe non conforme"),
			EventSetting::REASON_IRR_TYPE => s("Type ou extension du flux non conforme"),
			EventSetting::REASON_IRR_ANTIVIRUS => s("Échec du contrôle antivirus"),
			EventSetting::REASON_IRR_CODE_INTER => s("Code interface inconnu"),
			EventSetting::REASON_IRR_EXTRAC => s("Archive du flux illisible"),
			EventSetting::REASON_IRR_CODE_APP => s("Aucun raccordement pour ce code application"),
			EventSetting::REASON_IRR_VIDE_F => s("Fichier du flux vide"),
			EventSetting::REASON_IRR_TYPE_F => s("Type ou extension de fichier non conforme"),
			EventSetting::REASON_IRR_SYNTAX => s("Erreur de syntaxe dans un fichier du flux"),
			EventSetting::REASON_IRR_TAILLE_PJ => s("Taille de pièce jointe non conforme"),
			EventSetting::REASON_IRR_NOM_PJ => s("Nom de pièce jointe non conforme"),
			EventSetting::REASON_IRR_VID_PJ => s("Pièce jointe vide"),
			EventSetting::REASON_IRR_EXT_DOC => s("Extension de pièce jointe non conforme"),
			EventSetting::REASON_IRR_TAILLE_F => s("Taille de fichier non conforme"),
			EventSetting::REASON_IRR_NOM_F => s("Nom de fichier non conforme"),

			default => $reason,
		};

	}

	/**
	 * Action attendue par l'émetteur du statut (MDT-121, RequestedActionCode)
	 */
	public function requestedActionText(string $requestedActionCode): string {

		return match($requestedActionCode) {
			EventSetting::REQUESTED_ACTION_NONE => s("Aucune action requise"),
			EventSetting::REQUESTED_ACTION_COMPLETE => s("Votre client attend un complément d'information, sans réémission de facture"),
			EventSetting::REQUESTED_ACTION_CORRECTED_INVOICE => s("Votre client attend une facture rectificative"),
			EventSetting::REQUESTED_ACTION_FULL_CREDIT_NOTE => s("Votre client attend un avoir total"),
			EventSetting::REQUESTED_ACTION_PARTIAL_CREDIT_NOTE => s("Votre client attend un avoir partiel"),
			EventSetting::REQUESTED_ACTION_REFUND => s("Votre client attend le remboursement du paiement de la facture"),
			EventSetting::REQUESTED_ACTION_OTHER => s("Une action est attendue de votre part"),
			default => trigger_error('Unknown '.$requestedActionCode.' requested action code'),
		};

	}

	public function getShortStatusText(string $status): string {

		return match($status) {
			InvoicingSetting::STATUS_SENT => s("Déposée"),
			InvoicingSetting::STATUS_SENT_BY_PLATFORM => s("Envoyée"),
			InvoicingSetting::STATUS_RECEIVED => s("Reçue"),
			InvoicingSetting::STATUS_CASHED => s("Règlement reçu"),
			InvoicingSetting::STATUS_AVAILABLE => s("Mise à disposition"),
			InvoicingSetting::STATUS_SUPPORTED => s("Prise en charge"),
			InvoicingSetting::STATUS_APPROVED => s("Approuvée"),
			InvoicingSetting::STATUS_APPROVED_PARTIALLY => s("Approuvée partiellement"),
			InvoicingSetting::STATUS_DISPUTE => s("En litige"),
			InvoicingSetting::STATUS_SUSPENDED => s("Suspendue"),
			InvoicingSetting::STATUS_COMPLETED => s("Complétée"),
			InvoicingSetting::STATUS_REFUSED => s("Refusée"),
			InvoicingSetting::STATUS_PAYMENT_SENT => s("Règlement envoyé"),
			InvoicingSetting::STATUS_REVIEWED => s("Visée"),
			InvoicingSetting::STATUS_CANCELED => s("Annulée"),
			InvoicingSetting::STATUS_ASK_FOR_DIRECT_PAYMENT => s("Demande de paiement direct"),
			InvoicingSetting::STATUS_FACTORED => s("Affacturée"),
			InvoicingSetting::STATUS_FACTORED_CONFIDENTIAL => s("Affacturée confidentiel"),
			InvoicingSetting::STATUS_CHANGE_PAYMENT_ACCOUNT => s("Changement de compte à payer"),
			InvoicingSetting::STATUS_NOT_FACTORED => s("Non affacturée"),
			InvoicingSetting::STATUS_INADMISSIBLE => s("Irrecevable"),

			InvoicingSetting::STATUS_API_UPLOADED => s("Téléversée"),
			InvoicingSetting::STATUS_API_VALIDATED => s("Validée"),
			InvoicingSetting::STATUS_API_RECEIVED => s("Reçue"),
			InvoicingSetting::STATUS_API_SENT => s("Envoyée"),
			InvoicingSetting::STATUS_API_ACCEPTED => s("Acceptée"),
			InvoicingSetting::STATUS_API_REJECTED => s("Rejetée"),
			InvoicingSetting::STATUS_API_INVALID => s("Non conforme"),

			InvoicingSetting::STATUS_REJECTED_BY_PLATFORM => s("Rejetée"),
			InvoicingSetting::STATUS_ERROR => s("Erreur"),

			// Même raison que dans getStatusText() : ce mode court le court-circuite, il lui faut donc
			// son propre repli.
			default => $status,
		};

	}
	
	// Liste de messages connus du PPF à traduire
	private const NOTE_ROUTING_ADDRESS_NOT_ACTIVE = '/^Routing address validity period has not started yet \(valid_from: (?<validFromDate>\d{4}-\d{2}-\d{2})\)$/';
	private const NOTE_INVOICE_ALREADY_RECEIVED = '/^invoice (?<invoiceNumber>.+) already received$/';
	// Arrivé en français sur le rejet REJ_UNI d'une facture, le 07/10/2026, sans
	// le numéro en cause : le libellé dit le contrôle, la facture affichée porte le numéro.
	private const NOTE_INVOICE_DUPLICATE = '/^Facture en doublon \(déjà émise \/ reçue\)$/u';
	private const NOTE_INVOICE_MATRICULE_INCONSISTENCY = '/matricule_plateforme \((?<matriculeGot>\d+)\).*expected matricule \((?<matriculeExpected>\d+)\)/';
	// Celui-ci arrive déjà en français, mais « ligne d'adressage » est le vocabulaire de l'annuaire
	// du PPF, pas celui du produit. L'identifiant est un SIREN dans les cas vus, sans garantie : le
	// motif ne présume pas de sa forme.
	private const NOTE_NO_ROUTING_ADDRESS = '/^Aucune ligne d\'adressage pour l\'identifiant (?<identifier>\S+)$/';
	// Arrivé le 15/12/2026 sur le refus d'une facture émise : le destinataire n'a pas d'adresse dans
	// l'annuaire. L'identifiant suit son schéma (0009 pour un SIRET), dont le motif ne présume pas : un
	// autre schéma se rend comme NOTE_NO_ROUTING_ADDRESS.
	private const NOTE_UNKNOWN_RECIPIENT = '/^Destinataire inconnu dans l\'annuaire ?: ?(?<scheme>\d{4})=(?<identifier>\S+)$/';
	// Arrivé le 04/10/2026 à une structure, sur le SIRET de son client : la plateforme ne connaît pas le
	// destinataire. Un émetteur sans compte ne pourrait pas déposer la facture.
	private const NOTE_NO_ACCOUNT_FOR_SIRET = '/^Aucun compte avec ce SIRET n\'existe ?: ?(?<siret>\d{14})$/';
	// Le PPF l'envoie sur un rejet ADR_ERR sans dire de quelle adresse il parle, et une note se rend
	// sans connaître le sens de la facture : le libellé ne peut donc désigner ni l'émetteur ni le
	// destinataire.
	private const NOTE_INVALID_PEPPOL_ADDRESS = '/^invalid peppol address$/';
	// Arrivé sur le rejet fr:213 de deux factures reçues par une même structure, les 27 et 29/10/2026 : le
	// fichier déposé n'était pas une facture électronique lisible, et la facture est restée vide. Le libellé
	// peut nommer le fournisseur : une facture émise part toujours dans un format que la plateforme lit.
	private const NOTE_NO_VALIDATOR_FOR_FORMAT = '/^Aucun validateur de trouvé pour ce format de fichier$/';
	// Arrivé sur le rejet fr:213 d'une facture reçue, le 02/11/2026 : les métadonnées
	// XMP du Factur-X déposé déclaraient le profil MINIMUM. La plateforme compare ce profil à celui du XML
	// depuis sa version 1.38.0.beta (26/10/2026). Le profil se lit dans le message, aucun n'est supposé, et
	// le libellé peut nommer le fournisseur pour la même raison que NOTE_NO_VALIDATOR_FOR_FORMAT.
	private const NOTE_INVALID_XMP_PROFILE = '/^invalid file: invalid profile in XMP got (?<profile>.+)$/';
	// Arrivé deux fois le 07/12/2026 : les métadonnées XMP du Factur-X déposé ne déclaraient aucun profil
	// (fx:ConformanceLevel). Le libellé nomme le fournisseur : main/main/nodejs/facturx.js écrit ce champ
	// dans chaque Factur-X émis, le refus vise donc toujours une facture reçue.
	private const NOTE_MISSING_XMP_CONFORMANCE_LEVEL = '/^invalid file: missing ConformanceLevel in XMP$/';

	/**
	 * Un rejet pour non-conformité (fr:213, motif REJ_SEMAN) cite les règles de validation enfreintes,
	 * une par ligne, sous la forme « [BR-CO-14]-<énoncé anglais> at <XPath du noeud fautif> », ou pour
	 * les règles françaises « [BR-FR-CO-07/BT-9] : <énoncé français> », qui nomme aussi le champ fautif.
	 */
	private const NOTE_BUSINESS_RULE = '/^\[(?<code>[A-Z][A-Z0-9-]*)(?:\/[A-Z0-9-]+)?\](?:-| :)/';

	/**
	 * Ce qui a déjà été signalé, pour ne le remonter qu'une fois par requête. Même raison que
	 * TranslationUi::$unknownNoteCodes : la note se rend à chaque affichage de la facture, et la liste
	 * des factures en rend une par ligne.
	 */
	private static array $reportedMessages = [];

	private function translateNote(string $content, bool $summary): string {

		if(preg_match(self::NOTE_BUSINESS_RULE, $content, $matches) === 1) {
			return $this->businessRuleText($matches['code'], $summary);
		} else if(preg_match(self::NOTE_ROUTING_ADDRESS_NOT_ACTIVE, $content, $matches) === 1) {
			return s("L'adresse de facturation électronique du destinataire n'est pas encore active, activation le {value}", \util\DateUi::numeric($matches['validFromDate'], \util\DateUi::DATE));
		} else if(preg_match(self::NOTE_INVOICE_ALREADY_RECEIVED, $content, $matches) === 1) {
			return s("La plateforme a déjà reçu une facture portant le numéro {value}", $matches['invoiceNumber']);
		} else if(preg_match(self::NOTE_INVOICE_DUPLICATE, $content) === 1) {
			return s("La plateforme a déjà reçu une facture portant ce numéro");
		} else if(preg_match(self::NOTE_INVOICE_MATRICULE_INCONSISTENCY, $content, $matches) === 1) {
			return s("La facture et l'une de ses lignes ne sont pas rattachées à la même structure (facture : {expected}, ligne : {got}). Veuillez vérifier le rattachement de la ligne.", ['expected' => $matches['matriculeExpected'], 'got' => $matches['matriculeGot']]);
		} else if(preg_match(self::NOTE_NO_ROUTING_ADDRESS, $content, $matches) === 1) {
			return s("Aucune adresse de facturation électronique n'est déclarée dans l'annuaire pour l'identifiant {value}. Le destinataire doit être enregistré auprès d'une plateforme pour recevoir cette facture.", $matches['identifier']);
		} else if(preg_match(self::NOTE_UNKNOWN_RECIPIENT, $content, $matches) === 1) {
			if($matches['scheme'] === InvoicingSetting::SIRET_IDENTIFIER) {
				return s("Aucune adresse de facturation électronique n'est déclarée dans l'annuaire pour le SIRET {value}. Le destinataire doit être enregistré auprès d'une plateforme pour recevoir cette facture.", $matches['identifier']);
			} else {
				return s("Aucune adresse de facturation électronique n'est déclarée dans l'annuaire pour l'identifiant {value}. Le destinataire doit être enregistré auprès d'une plateforme pour recevoir cette facture.", $matches['identifier']);
			}
		} else if(preg_match(self::NOTE_NO_ACCOUNT_FOR_SIRET, $content, $matches) === 1) {
			return s("Aucun compte n'est enregistré sur la plateforme pour le SIRET {value}. Le destinataire doit être inscrit auprès d'une plateforme pour recevoir cette facture.", $matches['siret']);
		} else if(preg_match(self::NOTE_INVALID_PEPPOL_ADDRESS, $content) === 1) {
			return s("L'adresse de facturation électronique portée par la facture n'est pas valide");
		} else if(preg_match(self::NOTE_NO_VALIDATOR_FOR_FORMAT, $content) === 1) {
			return s("La plateforme n'a pas pu lire le fichier de cette facture. Demandez à votre fournisseur de vous la renvoyer au format électronique (Factur-X, UBL ou CII).");
		} else if(preg_match(self::NOTE_INVALID_XMP_PROFILE, $content, $matches) === 1) {
			return s("La plateforme refuse le profil Factur-X {value} déclaré dans les métadonnées du fichier de cette facture. Demandez à votre fournisseur de vous la renvoyer.", $matches['profile']);
		} else if(preg_match(self::NOTE_MISSING_XMP_CONFORMANCE_LEVEL, $content) === 1) {
			return s("La plateforme refuse le fichier de cette facture, dont les métadonnées ne déclarent pas le profil Factur-X. Demandez à votre fournisseur de vous la renvoyer.");
		} else {
			$this->report("FE - Traduction inconnue pour l'erreur PPF ".$content);
			return s("Anomalie signalée par la plateforme");
		}

	}

	/**
	 * L'énoncé de la norme est une phrase entière, parfois un paragraphe : un résumé s'en tient au
	 * code de la règle, qui suffit à l'émetteur pour retrouver ce qu'il a mal produit.
	 */
	private function businessRuleText(string $code, bool $summary): string {

		$rule = BusinessRuleUi::get($code);

		if($rule === NULL) {
			$this->report("FE - Règle de validation inconnue : ".$code);
		}

		if($rule === NULL or $summary) {
			return s("Règle {value} non respectée", $code);
		}

		return s("Règle {code} non respectée : {rule}", ['code' => $code, 'rule' => $rule]);

	}

	private function report(string $message): void {

		if(array_key_exists($message, self::$reportedMessages) === FALSE) {

			self::$reportedMessages[$message] = TRUE;

			trigger_error($message);

		}

	}

	/**
	 * Les notes écrites par une partie à la facture se lisent telles quelles, celles du PPF doivent être
	 * rendues lisibles.
	 */
	private function getNoteMessages(string $status, array $detail, bool $summary): array {

		$notes = Event::getNotes($status, $detail);

		if(in_array($status, InvoicingSetting::PARTY_NOTE_STATUSES) === FALSE) {
			$notes = array_map(fn($note) => $this->translateNote($note, $summary), $notes);
		}

		return array_map(encode(...), $notes);

	}

	/**
	 * Un bloc de montants (normalisé par EventLib::extractAmounts()) peut contenir plusieurs sens
	 * différents (ex: fr:206 mélange MAPTTC approuvé et MNATTC non approuvé) : ne pas tout sommer
	 * indistinctement, sinon on retombe sur le total de la facture au lieu du seul montant pertinent
	 * pour l'affichage de ce statut.
	 */
	private function getRelevantAmounts(string $status, array $amounts): array {

		if($status === InvoicingSetting::STATUS_APPROVED_PARTIALLY) {
			return array_filter($amounts, fn($amount) => $amount['type_code'] === InvoicingSetting::AMOUNT_APPROVED_INCLUDING_VAT);
		}

		return $amounts;

	}

	/**
	 * Le montant d'une approbation partielle, à côté de son libellé court : c'est ce qu'elle approuve,
	 * et le libellé ne dit pas combien. Vide pour tout autre état.
	 */
	public function getShortStatusAmount(string $status, Invoicing $eInvoicing, array $details): string {

		if($status !== InvoicingSetting::STATUS_APPROVED_PARTIALLY) {
			return '';
		}

		return $this->getStatusMore($status, $eInvoicing, $details, summary: TRUE, withNotes: FALSE)[0];

	}

	/**
	 * Le montant et les notes que les blocs de l'événement ajoutent à la phrase de l'état. Les notes
	 * ne se traduisent que si on les affiche : une note inconnue est signalée à sa traduction.
	 */
	private function getStatusMore(string $status, Invoicing $eInvoicing, array $details, bool $summary, bool $withNotes): array {

		$more = [];
		$moreAmount = '';

		if($this->showsEventAmounts($status, $eInvoicing, $summary)) {

			foreach(Event::getBlocks($details) as $detail) {

				if(empty($detail)) {
					continue;
				}

				$amounts = EventLib::extractAmounts($detail);

				if($amounts) {
					$sum = array_sum(array_column($this->getRelevantAmounts($status, $amounts), 'net_amount'));
					$moreAmount = \util\TextUi::money($sum, precision: 2);
				}

				if($withNotes) {
					array_push($more, ...$this->getNoteMessages($status, $detail, $summary));
				}

			}
		}

		return [$moreAmount, $more];

	}

	public function getStatusText(string $status, Invoicing $eInvoicing, array $details, bool $summary = FALSE, bool $short = FALSE): string {

		// Le mode court dit l'état et rien d'autre : qui a agi, les notes et les montants se lisent dans
		// la phrase entière, que la page de la facture donne. Le montant d'une approbation partielle se lit
		// à côté, par getShortStatusAmount().
		if($short) {
			return $this->getShortStatusText($status);
		}

		$values = $this->getAuthors($eInvoicing, sentence: TRUE);

		[$moreAmount, $more] = $this->getStatusMore($status, $eInvoicing, $details, $summary, withNotes: TRUE);

		if($more) {
			$more = '<div class="util-annotation">'.join(', ', array_unique($more)).'</div>';
		} else {
			$more = '';
		}

		if($moreAmount) {
			$more = ' ('.$moreAmount.') '.$more;
		}

		return match($status) {
			InvoicingSetting::STATUS_SENT => s("Déposée sur {emission}", $values),
			InvoicingSetting::STATUS_SENT_BY_PLATFORM => s("Envoyée par {emission} sur {reception}", $values),
			InvoicingSetting::STATUS_RECEIVED => s("Reçue par {reception}", $values),
			InvoicingSetting::STATUS_CASHED => s("Règlement reçu par {seller}", $values),
			InvoicingSetting::STATUS_AVAILABLE => s("Mise à disposition par {reception}", $values),
			InvoicingSetting::STATUS_SUPPORTED => s("Prise en charge par {buyer}", $values),
			InvoicingSetting::STATUS_APPROVED => s("Approuvée par {buyer}", $values),
			InvoicingSetting::STATUS_APPROVED_PARTIALLY => s("Approuvée partiellement par {buyer}", $values),
			InvoicingSetting::STATUS_DISPUTE => s("En litige par {buyer}", $values),
			InvoicingSetting::STATUS_SUSPENDED => s("Suspendue par {buyer}", $values),
			InvoicingSetting::STATUS_COMPLETED => s("Complétée par {seller}", $values),
			InvoicingSetting::STATUS_REFUSED => s("Refusée par {buyer}", $values),
			InvoicingSetting::STATUS_PAYMENT_SENT => $eInvoicing->isBuyer()
				? s("Règlement émis par {buyer}", $values)
				: s("Règlement transmis par {buyer}", $values),
			InvoicingSetting::STATUS_REVIEWED => s("Visée"),
			InvoicingSetting::STATUS_CANCELED => s("Annulée par {seller}", $values),
			InvoicingSetting::STATUS_ASK_FOR_DIRECT_PAYMENT => s("Demande de paiement direct par {seller}", $values),
			InvoicingSetting::STATUS_FACTORED => s("Affacturée par {seller}", $values),
			InvoicingSetting::STATUS_FACTORED_CONFIDENTIAL => s("Affacturée confidentiel par {seller}", $values),
			InvoicingSetting::STATUS_CHANGE_PAYMENT_ACCOUNT => s("Changement de compte à payer par {seller}", $values),
			InvoicingSetting::STATUS_NOT_FACTORED => s("Non affacturée par {seller}", $values),
			InvoicingSetting::STATUS_INADMISSIBLE => s("Irrecevable par {buyer}", $values),

			InvoicingSetting::STATUS_API_UPLOADED => s("Téléversée sur {emission}", $values),
			InvoicingSetting::STATUS_API_VALIDATED => s("Validée par {emission}", $values),
			InvoicingSetting::STATUS_API_RECEIVED => s("Reçue par {emission}", $values),
			InvoicingSetting::STATUS_API_SENT => s("Envoyée par {emission}", $values),
			InvoicingSetting::STATUS_API_ACCEPTED => s("Acceptée par {emission}", $values),
			InvoicingSetting::STATUS_API_REJECTED => s("Rejetée par {emission}", $values),
			InvoicingSetting::STATUS_API_INVALID => s("Jugée non conforme par {emission}", $values),

			InvoicingSetting::STATUS_REJECTED_BY_PLATFORM => s("Rejetée par {reception}", $values),
			InvoicingSetting::STATUS_ERROR => s("Erreur routage par {reception}", $values),

			// Le référentiel de la norme est plus large que ce que les plateformes servent aujourd'hui,
			// et il s'étoffera : un statut sans texte doit s'afficher tel quel, pas faire tomber la fiche.
			default => s("Statut {value}", encode($status)),
		}.$more;


	}

	/**
	 * Un résumé n'additionne pas plusieurs encaissements : il n'affiche leurs montants que s'il n'y
	 * en a qu'un. Et sur une facture arrivée déjà réglée, le montant d'un fr:212 n'apprend rien que
	 * la facture ne dise déjà, quand il ne la contredit pas (cf. SuperpdpSynchronizerLib::updateInvoicePdpPaymentStatus()).
	 */
	private function showsEventAmounts(string $status, Invoicing $eInvoicing, bool $summary): bool {

		if($status !== InvoicingSetting::STATUS_CASHED) {
			return TRUE;
		}

		if($eInvoicing->isPrepaid()) {
			return FALSE;
		}

		return (
			$summary === FALSE or
			$eInvoicing['cEvent']->find(fn($e) => $e['statusCode'] === $status)->count() === 1
		);

	}

	/**
	 * Qui peut donner un statut sur cette facture, par rôle de `getStatusRole()` : les deux plateformes suivent le
	 * sens du flux, qui ne s'inverse pas en autofacturation, le vendeur et l'acheteur suivent `isSeller()`, qui
	 * s'inverse. `$sentence` écrit la plateforme d'en face pour le milieu d'une phrase, sinon pour le début d'une
	 * précision.
	 *
	 * @return array{emission: string, reception: string, seller: string, buyer: string}
	 */
	private function getAuthors(Invoicing $eInvoicing, bool $sentence): array {

		$us = '<b>'.encode(\structure\Structure::getConnected()['name']).'</b>';
		$usPlatform = PlatformUi::name();

		$eThirdPartyCounterpart = InvoicingUi::getThirdPartyCounterpart($eInvoicing);
		$isSeller = $eInvoicing->isSeller();

		$they = '<b>'.($eThirdPartyCounterpart->notEmpty()
			? encode(\thirdParty\ThirdPartyUi::getName($eThirdPartyCounterpart))
			: ($isSeller ? s("votre client") : s("votre fournisseur"))
		).'</b>';
		$theyPlatform = $sentence ? s("la plateforme de {value}", $they) : s("Plateforme de {value}", $they);

		return [
			self::PLATEFORME_E => ($eInvoicing['direction'] === Invoicing::OUT) ? $usPlatform : $theyPlatform,
			self::PLATEFORME_R => ($eInvoicing['direction'] === Invoicing::OUT) ? $theyPlatform : $usPlatform,
			self::SELLER => $isSeller ? $us : $they,
			self::BUYER => $isSeller ? $they : $us,
		];

	}

	/**
	 * Le rôle de celui qui donne chaque statut sur une facture ordinaire, là où la norme XP Z12-014 (annexe A,
	 * version 1.3 du 26 février 2026) en désigne un seul : une plateforme, le vendeur ou l'acheteur. Les étapes du
	 * suivi l'appliquent aussi à une autofacture, la rangée « Facture électronique » non.
	 * Ailleurs il n'y a pas de rôle, et rien ne nomme d'auteur. La norme ne tranche pas pour le rejet (213), que la
	 * plateforme d'émission pose à l'émission et celle de réception en réception sous le même code, ni pour
	 * l'annulation (220), posée par le vendeur ou par l'acheteur. Elle fait transmettre « Irrecevable » (501) par
	 * une plateforme sans dire laquelle, et le visa (214) par un mandataire que la facture ne nomme pas. Les statuts
	 * `api:*` sont ceux de la plateforme d'émission, hors de la norme.
	 */
	public function getStatusRole(string $status): ?string {

		return match($status) {
			InvoicingSetting::STATUS_SENT,
			InvoicingSetting::STATUS_SENT_BY_PLATFORM,
			InvoicingSetting::STATUS_API_UPLOADED,
			InvoicingSetting::STATUS_API_VALIDATED,
			InvoicingSetting::STATUS_API_RECEIVED,
			InvoicingSetting::STATUS_API_SENT,
			InvoicingSetting::STATUS_API_ACCEPTED,
			InvoicingSetting::STATUS_API_REJECTED,
			InvoicingSetting::STATUS_API_INVALID => self::PLATEFORME_E,

			InvoicingSetting::STATUS_RECEIVED,
			InvoicingSetting::STATUS_AVAILABLE,
			InvoicingSetting::STATUS_ERROR => self::PLATEFORME_R,

			InvoicingSetting::STATUS_CASHED,
			InvoicingSetting::STATUS_COMPLETED,
			InvoicingSetting::STATUS_ASK_FOR_DIRECT_PAYMENT,
			InvoicingSetting::STATUS_FACTORED,
			InvoicingSetting::STATUS_FACTORED_CONFIDENTIAL,
			InvoicingSetting::STATUS_CHANGE_PAYMENT_ACCOUNT,
			InvoicingSetting::STATUS_NOT_FACTORED => self::SELLER,

			InvoicingSetting::STATUS_SUPPORTED,
			InvoicingSetting::STATUS_APPROVED,
			InvoicingSetting::STATUS_APPROVED_PARTIALLY,
			InvoicingSetting::STATUS_DISPUTE,
			InvoicingSetting::STATUS_SUSPENDED,
			InvoicingSetting::STATUS_REFUSED,
			InvoicingSetting::STATUS_PAYMENT_SENT => self::BUYER,

			default => NULL,
		};

	}

	/**
	 * Qui a donné le statut, pour suivre « Par » au milieu d'une phrase, ou rien s'il n'a pas d'auteur connu. En
	 * autofacturation, la norme (§ 3.2.18.2) inverse les statuts de traitement et pas ceux du règlement ni de
	 * l'affacturage, ce que l'inversion d'ensemble de `getAuthors()` ne sait pas dire : aucun auteur n'y est nommé.
	 */
	public function getStatusAuthor(string $status, Invoicing $eInvoicing): string {

		if($eInvoicing->isSelfBilled()) {
			return '';
		}

		$role = $this->getStatusRole($status);

		return ($role === NULL) ? '' : $this->getAuthors($eInvoicing, sentence: TRUE)[$role];

	}

	public function getStatusDetails(string $status, Invoicing $eInvoicing, array $details, bool $summary = FALSE): array {

		$values = $this->getAuthors($eInvoicing, sentence: FALSE);

		$more = [];

		if($this->showsEventAmounts($status, $eInvoicing, $summary)) {
			foreach(Event::getBlocks($details) as $detail) {

				if(empty($detail)) {
					continue;
				}

				$amounts = EventLib::extractAmounts($detail);

				foreach($this->getRelevantAmounts($status, $amounts) as $amount) {
					$more[] = \util\TextUi::money($amount['net_amount'], precision: 2);
				}

				array_push($more, ...$this->getNoteMessages($status, $detail, $summary));

			}
		}

		$role = $this->getStatusRole($status);

		// L'envoi par la plateforme nomme aussi celle qui reçoit, les autres statuts leur seul auteur
		$who = match($status) {
			InvoicingSetting::STATUS_SENT_BY_PLATFORM => s("par {emission} sur {reception}", $values),
			default => ($role === NULL) ? '' : $values[$role],
		};

		// Le libellé court du badge, sauf là où la précision qui le suit en dit plus
		$label = match($status) {
			InvoicingSetting::STATUS_PAYMENT_SENT => $eInvoicing->isBuyer() ? s("Règlement émis") : s("Règlement transmis"),
			InvoicingSetting::STATUS_CHANGE_PAYMENT_ACCOUNT => s("Changement de compte"),
			InvoicingSetting::STATUS_ERROR => s("Erreur routage"),
			default => $this->getShortStatusText($status),
		};

		// Même repli que getStatusText(), dont cette méthode est la variante en deux parties : un statut que le
		// référentiel gagnera un jour ne doit pas faire tomber la fiche, et getShortStatusText() le rend tel quel
		if($label === $status) {
			$label = s("Statut {value}", encode($status));
		}

		return [
			$label,
			$who,
			($more ? ' ('.join(', ', $more).')' : ''),
		];

	}

	public function getStatusBadge(string $status): string {

		return match($status) {
			/*InvoicingSetting::STATUS_SENT => 'success',
			InvoicingSetting::STATUS_SENT_BY_PLATFORM => 'success',
			InvoicingSetting::STATUS_RECEIVED => 'success',
			InvoicingSetting::STATUS_CASHED => 'success',
			InvoicingSetting::STATUS_AVAILABLE => 'success',
			InvoicingSetting::STATUS_SUPPORTED => 'success',
			InvoicingSetting::STATUS_APPROVED => 'success',
			InvoicingSetting::STATUS_COMPLETED => 'success',
			InvoicingSetting::STATUS_PAYMENT_SENT => 'success',

			InvoicingSetting::STATUS_APPROVED_PARTIALLY => 'warning',

			InvoicingSetting::STATUS_API_UPLOADED => 'transparent',
			InvoicingSetting::STATUS_API_VALIDATED => 'transparent',
			InvoicingSetting::STATUS_API_RECEIVED => 'transparent',
			InvoicingSetting::STATUS_API_SENT => 'transparent',
			InvoicingSetting::STATUS_API_ACCEPTED => 'transparent',*/

			InvoicingSetting::STATUS_DISPUTE => 'warning',
			InvoicingSetting::STATUS_SUSPENDED => 'warning',
			InvoicingSetting::STATUS_ASK_FOR_DIRECT_PAYMENT => 'warning',
			InvoicingSetting::STATUS_FACTORED_CONFIDENTIAL => 'warning',
			InvoicingSetting::STATUS_CHANGE_PAYMENT_ACCOUNT => 'warning',
			InvoicingSetting::STATUS_NOT_FACTORED => 'warning',

			InvoicingSetting::STATUS_REFUSED => 'danger',
			InvoicingSetting::STATUS_REVIEWED => 'danger',
			InvoicingSetting::STATUS_CANCELED => 'danger',
			InvoicingSetting::STATUS_FACTORED => 'danger',
			InvoicingSetting::STATUS_INADMISSIBLE => 'danger',

			InvoicingSetting::STATUS_REJECTED_BY_PLATFORM => 'danger',
			InvoicingSetting::STATUS_API_REJECTED => 'danger',
			InvoicingSetting::STATUS_API_INVALID => 'danger',
			InvoicingSetting::STATUS_ERROR => 'danger',

			default => '',
		};

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Event::model()->describer($property, [
			'statusCode' => s("Statut"),
			'reason' => s("Raison"),
		]);

		switch($property) {

			case 'reason':
				$d->values = fn(Event $e) => $e['cUser'] ?? $e->expects(['cUser']);
				break;

		}

		return $d;

	}
}
