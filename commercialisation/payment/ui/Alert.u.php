<?php
namespace payment;

class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		return match($fqn) {

			'Payment::unexpected' => s("Le format des règlements n'est pas reconnu"),
			'Payment::payments.missing' => s("Indiquez les règlements voulus, ou une liste vide pour tous les supprimer."),
			'Payment::status.check' => s("Un règlement est payé ou non payé, et seul un règlement déjà en échec peut le rester."),
			'Payment::passPartial' => s("Un abonnement est réglé pour son montant entier, ou par échéances entières s'il est réglé en plusieurs fois."),
			'Payment::passCreditNote' => s("Le remboursement noté sur l'avoir d'une livraison ne peut pas dépasser ce qui reste à rendre sur cet avoir."),
			'Payment::concurrent' => s("Les règlements viennent d'être modifiés par ailleurs, et rien n'a été enregistré. Rechargez-les avant de recommencer."),
			'Payment::overpaidAllocationFrozen' => s("Votre comptabilité a déjà écrit ce que devient le trop-perçu, et ces règlements le déferaient. Les règlements restent tels qu'ils étaient."),
			'Payment::method.empty' => s("Veuillez choisir un mode de règlement"),
			'Payment::method.allowed' => s("Ce mode de règlement n'est pas proposé par cette structure"),
			'Payment::method.passWallet' => s("Le client règle cet abonnement par sa cagnotte, à chaque livraison faite."),
			'Payment::method.contract' => s("Le contrat d'AMAP de cette vente n'accepte pas ce mode de règlement"),
			'Payment::method.customerType' => s("Ce mode de règlement n'est pas proposé à ce type de client"),
			'Payment::method.replaceTarget' => s("Ce mode de règlement n'est pas proposé par la caisse"),
			'Payment::method.replaceClosed' => s("Le ticket est imprimé, la vente est corrigée ou le marché est clôturé, elle ne se modifie plus."),
			'Payment::method.replaceUnknown' => s("Ce règlement n'existe plus dans la vente."),
			'Payment::method.replaceCard' => s("Un règlement par carte bancaire encaissé au TPE ou en ligne ne change pas de mode."),
			'Payment::method.replaceSumup' => s("Ce règlement est déjà repris par le cahier de caisse, la banque ou la comptabilité, il ne devient plus une carte bancaire par SumUp."),
			'Payment::method.replaceExists' => s("La vente a déjà un règlement dans ce mode."),
			'Payment::method.replaceWallet' => s("Un règlement qui recrédite la cagnotte ne change pas de mode, et un règlement encaissé ne passe en cagnotte qu'avec le réseau, pour un client qui en a une."),
			'Payment::method.replaceWalletBalance' => fn() => s("La cagnotte du client a {value}, ce qui ne couvre pas ce règlement.", \util\TextUi::money($options[0])),
			'Payment::paidAt.empty' => s("Veuillez indiquer une date de paiement"),
			'Payment::paidAt.check' => s("Indiquez la date de paiement sous la forme d'un jour du calendrier."),
			'Payment::paidAt.future' => s("Vous ne pouvez pas indiquer une date de paiement dans le futur"),
			'Payment::future' => s("Vous ne pouvez pas indiquer une date de paiement dans le futur"),
			'Payment::payCollectionMonthsSale' => s("Les ventes sélectionnées ne sont pas toutes du même mois. Sélectionnez les ventes d'un seul mois pour indiquer leur date de paiement."),
			'Payment::payCollectionMonthsInvoice' => s("Les factures sélectionnées ne sont pas toutes du même mois. Sélectionnez les factures d'un seul mois pour indiquer leur date de paiement."),
			'Payment::paidAt.notUpdatable' => s("Vous ne pouvez plus changer la date de ce règlement."),
			'Payment::paidAt.pastWallet' => s("Vous ne pouvez pas indiquer une autre date qu'aujourd'hui pour un paiement avec la cagnotte"),
			'Payment::amountIncludingVat.empty' => s("Veuillez saisir un montant"),
			'Payment::amountIncludingVat.check' => s("Le montant doit être un nombre compris entre {min} et {max}", ['min' => \util\TextUi::money(Payment::model()->getPropertyRange('amountIncludingVat')[0]), 'max' => \util\TextUi::money(Payment::model()->getPropertyRange('amountIncludingVat')[1])]),
			'Payment::externalId.notFound' => s("Aucun paiement SumUp de ce montant reçu ce jour-là n'est encore disponible. Vérifiez le montant et la date, ou laissez le règlement non payé."),
			'Payment::externalId.choose' => s("Plusieurs paiements de ce montant ont été reçus ce jour-là par SumUp. Choisissez celui de ce règlement."),
			'Payment::externalId.chooseApi' => s("Plusieurs paiements de ce montant ont été reçus ce jour-là par SumUp. Indiquez celui de ce règlement dans transaction, parmi {value}.", implode(', ', $options[0])),
			'Payment::externalId.unreachable' => s("SumUp ne répond pas pour le moment, le paiement par carte SumUp ne peut pas être vérifié. Réessayez dans quelques instants."),
			'Payment::method.online' => fn() => AlertUi::getOnlineRefusal($options[0] ?? NULL),
			'Payment::method.onlineWaiting' => s("Ce règlement par carte bancaire avec Stripe attend encore le paiement du client. Pour enregistrer un autre règlement, changez d'abord son mode ou supprimez-le."),
			'Payment::method.onlineRefund' => $options[0] ?
				s("Pour rembourser votre client sur Stripe, utilisez le bouton Rembourser de cet avoir.") :
				s("Pour enregistrer un remboursement Stripe, remboursez depuis votre compte Stripe et créez un avoir : son règlement sera enregistré au prochain import de votre compte"),

			'Configuration::cardPartner.check' => s("Ce moyen de paiement en ligne n'existe pas."),
			'Configuration::cardPartner.notPayable' => s("Ce prestataire ne peut pas encaisser les paiements en ligne pour le moment."),
			'Configuration::cardPartner.onlyPartner' => s("Ce prestataire est le seul relié à votre structure, il encaisse les paiements en ligne de vos boutiques."),
			'Configuration::cardPartner.notEffective' => s("Ce prestataire n'encaisse plus les paiements en ligne de vos boutiques. Rechargez la page pour voir celui qui les encaisse."),
			'Configuration::demo.write' => s("Vous ne pouvez pas configurer le paiement sur le site de démo."),
			'Configuration::yesterday.write' => s("Le paiement n'est pas disponible sur ce site, qui montre vos données telles qu'elles étaient hier. Configurez et encaissez vos paiements sur Ouvretaferme."),

			'Link::source.element' => s("Choisissez une vente ou une facture à faire payer par ce lien."),
			'Link::partner.check', 'Link::partner.connected' => s("Ce moyen de paiement n'est pas activé pour votre structure."),
			'Link::disabled' => s("Votre producteur n'a pas activé le paiement en ligne"),
			'Link::noCustomerEmail' => s("Vous n'avez pas renseigné d'adresse e-mail pour ce client."),
			'Link::amountIncludingVat.passPartial' => s("Le lien de paiement d'un abonnement porte tout le montant restant à régler, ou des échéances entières."),

			'Cb::error' => s("Une erreur est intervenue pendant la procédure, la commande n'a pas abouti."),

			'Method::excludeCustomers.consistency' => s("Vous ne pouvez pas à la fois autoriser et interdire un mode de règlement à certains clients."),
			'Method::deleteUsed' => s("Ce mode de règlement ne peut pas être supprimé car il est utilisée dans une vente."),
			'Method::cardProvider.check' => s("Choisissez un prestataire dans la liste."),
			'Method::cardProvider.duplicate' => s("Votre structure a déjà ce prestataire de carte bancaire. Activez son mode de règlement dans la liste plutôt que d'en créer un second."),
			'Method::cardProviderOther.required' => s("Indiquez le nom du prestataire."),
			'Method::cardProviderOther.check' => s("Le nom du prestataire ne dépasse pas 50 caractères."),
			'Method::cardProviderOther.reserved' => s("SumUp et Stripe ont déjà leur carte bancaire dans la liste des modes de règlement."),
			'Method::cardProviderOther.duplicate' => s("Votre structure a déjà une carte bancaire à ce nom. Donnez un autre nom au prestataire, ou activez la carte existante dans la liste."),
			'Method::phone.check', 'Method::phone.format', 'Method::phone.number' => s("Le numéro de téléphone est invalide."),
			'Method::deleteCashUsed' => s("Ce mode de règlement ne peut pas être supprimé car il est utilisé dans un cahier de caisse."),
			'Method::status.deleted' => s("Un mode de règlement fourni par Ouvretaferme ne peut être qu'activé ou désactivé, jamais supprimé"),
			'Method::status.wallet' => s("Vous ne pouvez pas désactiver ce mode de règlement car certains de vos clients ont une cagnotte active"),

			'Wallet::onlineAmount.check' => s("Veuillez indiquer un montant compris entre les bornes autorisées"),
			'Wallet::online.generic' => s("Vous n'avez pas de cagnotte enregistrée sur cette ferme."),
			'Wallet::amount.check', 'Wallet::amount.positive' => s("Vous devez indiquer un montant positif."),
			'Wallet::amount.bounds' => s("Avec ce montant, le solde de la cagnotte dépasserait ce qu'elle peut contenir."),
			'Wallet::description.check' => s("La description est trop longue."),
			'Wallet::accountNumber.account' =>s("Vous n'avez pas indiqué de numéro de compte"),
			'Wallet::balance.check' => s("Indiquez un solde en euros que la cagnotte peut contenir."),
			'Wallet::balance.bounds' => s("La cagnotte ne peut pas contenir un solde de cette taille."),
			'Wallet::balance.negative' => s("La cagnotte ne peut pas être négative"),
			'Wallet::balance.notNull' => s("La cagnotte doit être à {value} pour être désactivée.", \util\TextUi::money(0.0)),
			'Wallet::disable.pass' => s("Cette cagnotte règle encore un abonnement de ce client. Vous pourrez la désactiver quand toutes ses livraisons seront faites et réglées."),
			'Wallet::amount.cashflowTooMuch' => s("Le montant ne peut pas excéder le montant restant à rapprocher"),

			'Payment::sentToReader' => s("Ce règlement est parti au TPE, il ne se modifie plus depuis la caisse."),
			'Payment::notUpdatable' => s("Ce règlement est déjà encaissé, son montant et son mode de règlement ne se modifient plus."),

			default => null

		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Payment::deleted' => s("Le mode de règlement a bien été supprimé."),

			'Method::created' => s("Le mode de règlement a bien été créé."),
			'Method::updatedActive' => s("Le mode de règlement a bien été activé."),
			'Method::updatedInactive' => s("Le mode de règlement a bien été désactivé."),
			'Method::updated' => s("Le mode de règlement a bien été mis à jour."),
			'Method::deleted' => s("Le mode de règlement a bien été supprimé."),

			'Wallet::created' => s("La cagnotte a bien été mise à jour pour ce client."),
			'Wallet::enabled' => s("Le suivi de cagnotte a bien été activé pour ce client."),
			'Wallet::disabled' => s("Le suivi de cagnotte a bien été désactivé pour ce client."),

			'Link::created' => s("Le lien de paiement a bien été généré."),
			'Link::deleted' => s("Le lien de paiement a bien été supprimé."),
			'Link::sent' => s("Le lien de paiement a bien été envoyé."),


			default => null

		};


	}

	// Le refus nomme la pièce quand l'appelant la connaît : le geste groupé « Payé » en porte plusieurs
	public static function getOnlineRefusal(mixed $e): string {

		if($e instanceof \selling\Sale and $e['document'] !== NULL) {
			return s("Seul le paiement en ligne du client enregistre le règlement par carte bancaire avec Stripe de la vente n°{value}.", $e['document']);
		} else if($e instanceof \selling\Invoice) {
			return s("Seul le paiement en ligne du client enregistre le règlement par carte bancaire avec Stripe de la facture {value}.", \selling\InvoiceUi::getNumber($e));
		} else {
			return s("Seul le paiement en ligne du client enregistre un règlement par carte bancaire avec Stripe.");
		}

	}

}
?>
