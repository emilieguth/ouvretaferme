<?php
namespace pass;

class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		return match($fqn) {

			'Offer::name.check' => s("Indiquez le nom de l'abonnement."),
			'Offer::type.check' => s("Choisissez la forme de l'abonnement."),
			'Offer::deliveries.check' => s("Indiquez un nombre de livraisons."),
			'Offer::frequency.check' => s("Choisissez un rythme dans la liste."),
			'Offer::weekday.check', 'Offer::weekday.expected' => s("Choisissez le jour de livraison."),
			'Offer::dates.check' => s("Cochez les dates de livraison."),
			'Offer::dates.count' => s("Cochez autant de dates que de livraisons."),
			'Offer::dates.future' => s("Les dates de livraison commencent aujourd'hui ou plus tard."),
			'Offer::shops.check', 'Offer::shops.owned' => s("Cochez une boutique pour particuliers qui accepte la carte bancaire."),
			'Offer::shops.wallet' => s("La boutique encaisse par carte, jamais par la cagnotte. Décochez les boutiques ou choisissez le règlement à la souscription."),
			'Offer::startsStartAt.check', 'Offer::startsEndAt.check' => s("Indiquez une date, ou laissez le champ vide."),
			'Offer::startsEndAt.order' => s("La seconde date tombe avant la première."),
			'Offer::startsEndAt.weekday' => s("Aucun {day} ne tombe entre ces deux dates.", ['day' => mb_strtolower(\util\DateUi::getDayName($options[0]['weekday']))]),
			'Offer::startsDelay.check' => s("Indiquez un nombre de jours, ou laissez le champ vide."),
			'Offer::startsDelay.open' => s("Plus aucun abonné ne pourrait démarrer à ces dates."),
			'Offer::price.check' => s("Indiquez un prix."),
			'Offer::paymentMode.check' => s("Choisissez le mode de règlement."),
			'Offer::products.check' => s("Choisissez au moins un produit."),
			'Offer::closedDates.next' => s("Aucune date à venir ne suit le {value}, ses livraisons ne peuvent pas être reportées.", PassUi::getDate($options['date'])),
			'Offer::closedDates.closed' => s("Cette date est déjà fermée."),
			'Offer::closedDates.reopen' => s("Cette date est déjà rouverte."),
			'Offer::status.check' => s("Choisissez un état dans la liste."),
			'Offer::status.reactivate' => s("Cet abonnement n'a plus de date de démarrage à venir, il ne peut pas être réactivé."),

			'OfferProduct::product.check', 'OfferProduct::product.owned' => s("Ce produit ne peut pas entrer dans un abonnement."),
			'OfferProduct::number.check' => s("Indiquez une quantité pour chaque produit coché."),

			'Pass::customer.check' => s("Choisissez un client."),
			'Pass::customer.owned' => s("Choisissez un client dans la liste."),
			'Pass::customer.private' => s("Choisissez un client particulier."),
			'Pass::customer.duplicate' => s("Déjà abonné à cette offre."),
			'Pass::customer.wallet' => s("Un point de vente n'a pas de cagnotte. Choisissez un client particulier."),
			'Pass::offer.paymentMode' => s("Le règlement de cette offre vient de changer, recommencez l'ajout."),
			'Pass::offer.unavailable' => s("Cet abonnement n'est plus en vente."),
			'Pass::payment.create' => s("Nous ne pouvons pas ouvrir la page de paiement par carte. Réessayez plus tard, et prévenez votre producteur si cela continue."),
			'Pass::shopPoint.check' => s("Choisissez un point de livraison."),
			'Pass::customer.shopPrivate' => s("Seuls les particuliers peuvent s'abonner à cette offre, et votre compte client est professionnel."),
			'Pass::customer.renewed' => s("Ce client n'est pas celui de l'abonnement renouvelé."),
			'Pass::customers.check' => s("Choisissez au moins un client."),
			'Pass::startAt.check', 'Pass::startAt.offered' => s("Choisissez la première livraison dans la liste."),
			'Pass::price.check' => s("Indiquez un prix."),
			'Pass::price.empty' => s("Indiquez un prix supérieur à 0 €."),
			'Pass::price.fixed' => s("Le prix de cet abonnement est celui de l'offre."),
			'Pass::method.check' => s("Choisissez un mode de règlement."),
			'Pass::payments.check' => s("Choisissez un nombre d'échéances dans la liste."),
			'Pass::paidAt.check' => s("Indiquez la date de paiement, aujourd'hui ou avant."),
			'Pass::paidAt.invoice' => s("La facture prend la date du paiement, qui ne peut pas précéder celle de votre dernière facture, le {value}.", \util\DateUi::numeric($options['date'])),

			'Delivery::date.check', 'Delivery::date.offered' => s("Choisissez une date dans la liste."),
			'Delivery::done' => s("Cette livraison est déjà faite."),
			'Delivery::doneCanceled' => s("Cette livraison est annulée, il n'y a plus rien à livrer."),
			'Delivery::future' => s("Vous marquerez cette livraison livrée le jour de sa date."),
			'Delivery::undo' => s("Cette livraison est déjà à livrer."),
			'Delivery::undo.wallet' => s("La cagnotte de ce client est désactivée. Réactivez-la pour remettre cette livraison à livrer."),
			'Delivery::move' => s("Cette livraison ne peut plus être décalée."),
			'Delivery::date.delivered' => s("Choisissez une date entre la souscription et aujourd'hui."),
			'Delivery::date.frozen' => s("Cette date tombe dans un exercice clos, choisissez-en une autre."),
			'Delivery::frozen' => s("Cette livraison tombe dans un exercice clos, elle ne peut plus changer."),
			'Delivery::pro' => s("Le client de cette livraison est devenu professionnel. Repassez sa fiche en client particulier pour la remettre à livrer."),
			'Delivery::updateDate' => s("La date de cette livraison ne peut plus être corrigée."),

			'Payment::noReminder' => s("Cette échéance n'attend pas de relance."),
			'Pass::invoice.missing' => s("La facture n'a pas pu être émise."),
			'Pass::cancel' => s("Cet abonnement est déjà résilié, ou n'a plus de livraison à venir."),
			'Pass::cancelEnd.check' => s("Choisissez la dernière livraison prise dans la liste."),
			'Pass::cancel.depositWaiting' => s("Une facture d'acompte de cet abonnement attend encore d'être générée. Réessayez dans quelques minutes."),
			'Pass::cancel.refund' => s("Indiquez comment les acomptes sont remboursés."),
			'Pass::cancelPayment' => s("Vous ne pouvez plus annuler ce règlement."),
			'Pass::refund' => s("Il n'y a plus rien à rembourser sur cet abonnement."),
			'Pass::refund.wallet' => s("La cagnotte ne rembourse pas un abonnement, choisissez un autre mode."),
			'Pass::card.create' => s("Le prestataire de paiement ne répond pas, réessayez dans quelques minutes."),
			'Pass::card.setup' => s("L'enregistrement de votre carte n'a pas abouti, saisissez-la de nouveau."),
			'Pass::card.refused' => s("Cet abonnement ne peut plus enregistrer de carte. Rechargez la page pour voir son état."),
			'Pass::cardRequested.today' => s("Vous avez déjà demandé sa carte au client aujourd'hui."),
			'Pass::card.stopping' => s("Le retrait de votre carte précédente n'a pas abouti, réessayez dans quelques minutes."),
			'Pass::refund.paidAt' => s("Le remboursement ne peut pas précéder votre dernière facture, le {value}.", \util\DateUi::numeric($options['date'])),
			'Delivery::cancel' => s("Cette livraison ne peut plus être annulée."),

			default => NULL

		};

	}

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'Offer::created' => s("L'abonnement a bien été créé."),
			'Offer::updated' => s("L'abonnement a bien été modifié."),
			'Offer::archived' => s("L'abonnement a bien été archivé."),
			'Offer::reactivated' => s("L'abonnement a bien été réactivé."),
			'Pass::created' => s("L'abonné a bien été ajouté."),
			'Pass::createdCollection' => s("Les abonnés ont bien été ajoutés."),
			'Pass::renewed' => s("L'abonnement a été renouvelé."),
			'Delivery::done' => s("La livraison est marquée livrée."),
			'Delivery::doneCollection' => s("Les livraisons sont marquées livrées."),
			'Delivery::undo' => s("La livraison est de nouveau à livrer."),
			'Delivery::moved' => s("La livraison a bien été décalée."),
			'Delivery::dateUpdated' => s("La date de la livraison a bien été corrigée."),
			'Delivery::salesCreated' => s("Les ventes ont bien été créées."),
			'Delivery::dateClosed' => s("Le {value} est fermé.", PassUi::getDate($options['date'])),
			'Delivery::dateReopened' => s("Le {value} est rouvert.", PassUi::getDate($options['date'])),
			'Payment::reminded' => s("La relance a bien été envoyée par e-mail au client."),
			'Pass::invoiced' => s("La facture a bien été émise."),
			'Pass::cardSaved' => s("Votre carte débitera les échéances de votre abonnement."),
			'Pass::cardRequested' => s("Le client a reçu votre demande de carte par e-mail."),
			'Pass::cardStopped' => s("La carte ne débite plus les échéances de l'abonnement."),
			'Pass::basketCanceled' => s("Vous avez abandonné la souscription."),
			'Pass::canceled' => s("L'abonnement est résilié."),
			'Pass::refunded' => s("Le remboursement est noté."),
			'Pass::paymentCanceled' => s("Le règlement est annulé."),
			'Delivery::canceled' => s("La livraison est annulée et son avoir émis."),
			'Delivery::canceledWallet' => s("La livraison est annulée."),

			default => NULL

		};

	}

}
?>
