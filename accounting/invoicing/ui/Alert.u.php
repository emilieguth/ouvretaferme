<?php
namespace invoicing;

class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		return match($fqn) {

			'Line::accountNumber.empty' => s("Un numéro de compte ne peut pas être vidé. Choisissez-en un autre, ou laissez celui qui est en place."),
			'Line::accountNumber.classes' => s("Choisissez un compte de produit, de charge, de tiers ou d'immobilisation."),
			'Line::accountNumber.breakdown' => s("Choisissez un compte de 7011 à 7014 ou une de leurs subdivisions, conformément au plan comptable agricole"),

			'LineShare::amount.check' => s("La part ne peut pas être négative."),
			'LineShare::amount.sum' => fn(float $sum, float $total) => s("Les parts font {sum} au lieu de {total}.", ['sum' => \util\TextUi::money($sum), 'total' => \util\TextUi::money($total)]),

			'Pdf::fileLocked' => s("Ce PDF est déjà en cours de création. Réessayez dans quelques secondes."),
			'Invoicing::reason.notAllowed' => s("Veuillez choisir une raison dans la liste proposée"),
			'Invoicing::processingRuleMismatch' => s("Ce destinataire n'est pas reconnu par {pdp} comme joignable par la facturation électronique. Vérifiez son adresse électronique sur sa fiche : il lui faut une adresse d'annuaire, et non un simple numéro SIREN ou SIRET.", ['pdp' => PlatformUi::name()]),
			'Invoicing::unsendable' => s("La facture n'a pas pu être envoyée à cause d'un problème technique. L'équipe en a été informée. Veuillez réessayer ultérieurement."),
			'Invoicing::receiverNotExistsPeppol' => s("L'adresse du destinataire n'a pas été retrouvée dans l'annuaire, la facture n'a pas pu être envoyée."),
			'Invoicing::receiverNotAcceptingDocument' => s("Le destinataire n'est pas encore en mesure de recevoir cette facture électronique, la facture n'a pas pu être envoyée."),
			'Invoicing::alreadyExists' => s("Cette facture existe déjà sur la plateforme agréée (référence {value}), l'envoi a été annulé.", $options[0]),
			'Invoicing::invalidBeforeSend' => s("La facture ne respecte pas le format attendu et n'a pas pu être envoyée. L'équipe en a été informée."),

			'Event::notSent' => s("Le statut n'a pas pu être envoyé. Veuillez vérifier votre compte sur {pdp}. <linkParam>Voir mes paramètres de facturation électronique</linkParam>", [
				'pdp' => PlatformUi::name(),
				'linkParam' => '<a class="btn btn-transparent" href="'.\structure\StructureUi::urlSettingsInvoicing(\structure\Structure::getConnected()).'">',
			]),

			'Event::expired' => s("Cette opération n'a pas pu aboutir car la connexion avec {pdp} a expiré. <link>Reconnectez-vous depuis vos paramètres de facturation électronique</link>", [
				'pdp' => PlatformUi::name(),
				'link' => '<a href="'.\structure\StructureUi::urlSettingsInvoicing(\structure\Structure::getConnected()).'">',
			]),

			'Event::expiredSend' => s("Aucune facture n'a été envoyée car la connexion avec {pdp} a expiré. <link>Reconnectez-vous depuis vos paramètres de facturation électronique</link>", [
				'pdp' => PlatformUi::name(),
				'link' => '<a href="'.\structure\StructureUi::urlSettingsInvoicing(\structure\Structure::getConnected()).'">',
			]),

			'Event::attachmentInvalid' => s("Le fichier joint doit être au format PDF, JPEG ou PNG."),

			default => null

		};

	}

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'Line::updatedSeveral' => s("Les articles ont bien été mis à jour."),

			'Invoicing::synchronized' => s("Vos factures ont bien été resynchronisées avec la plateforme agréée."),

			'Invoicing::updatedPayment' => s("Le règlement a bien été mis à jour."),

			'Invoicing::status.queued' => s("Le statut est en attente d'envoi sur la plateforme agréé et sera envoyé dès que possible."),

			'Invoicing::status.supported' => s("Le statut de prise en charge a bien été envoyé sur la plateforme agréée."),
			'Invoicing::status.approved' => s("L'approbation de la facture a bien été envoyée sur la plateforme agréée."),
			'Invoicing::status.paymentSent' => s("L'information que le paiement a été transmis a bien été envoyée sur la plateforme agréée."),
			'Invoicing::status.refused' => s("Le refus de la facture a bien été envoyé sur la plateforme agréée."),
			'Invoicing::status.added' => match($options[0]) {
				\invoicing\InvoicingSetting::STATUS_REFUSED => s("Le refus de la facture a bien été envoyé sur la plateforme agréée."),
				\invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY => s("L'approbation partielle de la facture a bien été envoyée sur la plateforme agréée."),
				\invoicing\InvoicingSetting::STATUS_SUSPENDED => s("La suspension de la facture a bien été envoyée sur la plateforme agréée."),
				\invoicing\InvoicingSetting::STATUS_DISPUTE => s("Le litige a bien été envoyé sur la plateforme agréée."),
				\invoicing\InvoicingSetting::STATUS_COMPLETED => s("L'information a bien été envoyée sur la plateforme agréée."),
			},

			default => null

		};


	}

}
?>
