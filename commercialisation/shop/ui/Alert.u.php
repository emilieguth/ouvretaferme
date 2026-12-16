<?php
namespace shop;

class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		return match($fqn) {

			'Date::points.check', 'Date::points.owned' => s("Merci de conserver au moins un mode de livraison."),
			'Date::points.ids' => s("Les modes de livraison envoyés ne sont pas reconnus."),
			'Date::orderStartAt.required' => s("Merci d'indiquer le début de la prise des commandes."),
			'Date::orderEndAt.required' => s("Merci d'indiquer la fin de la prise des commandes."),
			'Date::orderEndAt.consistency' => s("La fin de la prise des commandes doit avoir lieu après le début de prise des commandes."),
			'Date::deliveryDate.required' => s("Merci d'indiquer la date de livraison."),
			'Date::deliveryDate.check', 'Date::deliveryDate.expired' => s("La date de livraison ne peut pas avoir lieu dans le passé"),
			'Date::deliveryDate.consistency' => s("La fin des retraits doit avoir lieu après le début des retraits."),
			'Date::deliveryDate.distributed' => s("Le jour de cette livraison ne peut pas être changé, car des paniers y sont prévus."),
			'Date::catalogs.check', 'Date::catalogs.source' => s("Merci de sélectionner au moins un catalogue proposé sur cette boutique."),
			'Date::source.check' => s("Le mode de composition de cette vente n'est pas reconnu."),
			'Date::continuous.check' => s("Le type de livraison demandé n'est pas reconnu."),
			'Date::continuous.unique' => s("Cette boutique vend déjà en continu."),
			'Date::periodEnd.check' => s("Merci d'indiquer le début et la fin de la période."),
			'Date::periodEnd.order' => s("La fin de la période ne peut pas précéder son début."),
			'Date::periodEnd.long' => fn(string $periodEndMax) => s("La période dépasse deux ans, elle peut finir au plus tard le {value}.", lcfirst(\util\DateUi::getDayName((int)date('N', strtotime($periodEndMax)))).' '.\util\DateUi::textual($periodEndMax, \util\DateUi::DATE)),
			'Date::orderEndAt.expired' => fn(string $date, int $weekday) => s("La prise des commandes pour la livraison du {value} est déjà fermée : décochez cette date ou changez la fermeture.", lcfirst(\util\DateUi::getDayName($weekday)).' '.\util\DateUi::textual($date)),
			'Date::periodStart.expired' => s("La période ne peut pas commencer dans le passé."),
			'Date::days.check' => s("Merci de choisir au moins un jour de livraison."),
			'Date::dates.check' => s("Une des dates de livraison demandées ne correspond pas à la période ou aux jours choisis."),
			'Date::dates.empty' => s("Merci de cocher au moins une date de livraison qui n'existe pas déjà."),
			'Date::dates.max' => fn(int|string $excess) => s("Vous ne pouvez pas créer plus de {max} dates de livraison à la fois, décochez-en {value}.", ['max' => DateLib::COLLECTION_MAX, 'value' => $excess]),
			'Date::pointCreate.empty' => s("Merci de choisir comment vos clients reçoivent leur commande, ou de passer cette étape."),
			'Date::pointCreate.max' => s("Vous pouvez créer jusqu'à {value} points de retrait ici, et les suivants depuis les modes de livraison de la boutique.", ShopLib::START_PLACES_MAX),
			'Date::canNotOrder' => s("Votre commande a été annulée car vous êtes hors de la période de commande. Vous pourrez passer commander la prochaine fois !"),

			'Point::name.check', 'Point::name.notNull' => s("Merci d'indiquer un nom."),
			'Point::name.duplicate' => s("Un mode de livraison porte déjà ce nom, merci d'en choisir un autre."),
			'Point::place.check', 'Point::place.notNull' => s("Merci d'indiquer la ville du point de retrait."),
			'Point::address.check', 'Point::address.notNull' => s("Merci d'indiquer l'adresse du point de retrait."),
			'Point::zone.check', 'Point::zone.notNull' => s("Merci d'indiquer les zones de livraison."),
			'Point::payment.check' => s("Veuillez sélectionner au moins un mode de règlement."),
			'Point::slotStart.check', 'Point::slotEnd.check' => s("Merci d'indiquer une heure valide."),
			'Point::slotEnd.paired' => s("Merci d'indiquer le début et la fin du créneau, ou de laisser les deux vides."),
			'Point::slotEnd.consistency' => s("La fin du créneau doit avoir lieu après son début."),

			'Range::missingDate' => s("Veuillez choisir si vous souhaitez retirer le catalogue de toutes les ventes en cours sur la boutique ou non."),
			'Range::duplicate' => s("Ce catalogue a déjà été associé à la boutique."),
			'Range::catalog.check' => s("Ce catalogue ne peut pas être proposé sur cette boutique."),
			'Range::datesList.check' => s("Une des ventes sélectionnées n'est pas ouverte sur cette boutique."),
			'Range::department.check' => s("Ce rayon n'existe pas sur cette boutique."),
			'Share::paymentMethod.check' => s("Ce mode de règlement n'est pas disponible pour votre structure."),
			'Share::full' => s("Cette boutique accueille déjà {value} producteurs et ne peut pas en recevoir davantage.", ShopSetting::PRODUCERS_MAX),
			'Share::positionsIncomplete' => s("L'ordre envoyé ne correspond pas aux producteurs de cette boutique : rechargez la page et recommencez"),

			'Sale::wallet.check' => fn() => s("Vous ne pouvez pas utiliser votre cagnotte pour finaliser cette commande car elle n'est pas suffisamment approvisionnée ({value}).", \util\TextUi::money($options[0]['wallet'])),
			'Sale::update.payment' => s("Vous ne pouvez pas modifier votre panier alors qu'un paiement est en cours."),
			'Sale::update.account' => s("Pour modifier ou annuler cette commande, connectez-vous avec le compte qui a servi à la passer."),
			'Sale::terms' => s("Veuillez accepter les conditions générales de vente pour continuer."),

			'Shop::name.check' => s("Merci d'indiquer le nom de la boutique."),
			'Shop::fqn.check' => s("Merci d'indiquer une adresse internet faite de chiffres, de lettres ou de tirets."),
			'Shop::fqn.duplicate' => s("Une boutique existe déjà avec la même adresse."),
			'Shop::status.check' => s("Une boutique ne peut être qu'ouverte ou fermée."),
			'Shop::email.check' => s("Merci d'indiquer une adresse e-mail valide."),
			'Shop::email.empty' => s("Merci d'indiquer l'adresse e-mail de contact de la boutique."),
			'Shop::type.check' => s("Choisissez la grille tarifaire de la boutique."),
			'Shop::embedOnly.url' => s("Indiquez l'adresse de votre site internet pour que vos clients n'accèdent à la boutique que depuis celui-ci."),
			'Shop::paymentCard.cardPartnerNone', 'Point::paymentCard.cardPartnerNone' => fn() => ShopUi::getCardPartnerNone($options[0]['structure']),
			'Shop::paymentCard.shared' => s("Le paiement par carte n'est pas encore proposé sur les boutiques collectives."),
			'Shop::paymentCard.sharedLinked' => s("La carte bancaire ne peut être activée que lorsque tous les producteurs de la boutique ont relié leur compte Stripe en 1 clic."),
			'Shop::payment.check' => s("Veuillez sélectionner au moins un mode de règlement, ou alternativement désactiver la page de choix du mode de règlement."),
			'Shop::terms.check', 'Shop::terms.content' => s("Vos conditions générales de vente ne doivent pas être vides de texte."),
			'Shop::payment.createOwner' => s("La transaction ne peut pas aboutir avec ce mode de règlement à cause d'une erreur de configuration : {message}.", ['message' => encode($options['message'])]),
			'Shop::payment.create' => s("La transaction ne peut pas aboutir avec ce mode de règlement à cause d'une erreur de configuration, veuillez vous rapprocher de votre producteur ou utiliser un autre mode de règlement."),
			'Shop::payment.sharedClosed' => s("Les commandes sont fermées pour cette livraison. Votre commande n'a pas été confirmée et aucun paiement n'a été débité."),
			'Shop::payment.sharedChanged' => s("Votre commande a changé depuis la saisie de votre carte et aucun paiement n'a été débité. Vérifiez le nouveau montant puis payez de nouveau."),
			'Shop::payment.sharedUnsaved' => s("Votre carte n'a pas été enregistrée et aucun paiement n'a été débité. Saisissez-la de nouveau pour payer."),
			'Shop::payment.cardMinimum' => BasketUi::getCardMinimumModify($options['amount']),
			'Shop::payment.unverified' => s("Nous ne savons pas encore si votre premier paiement par carte a abouti. Pour ne pas payer deux fois, attendez quelques minutes avant de payer de nouveau."),
			'Shop::customColor.contrast' => s("La couleur contrastante est trop claire : les textes en blanc qui se posent dessus, comme sur les boutons, n'y seraient pas lisibles. Merci de choisir une teinte plus foncée."),
			'Shop::customBackground.light' => s("La couleur d'arrière plan est trop foncée, merci de choisir une teinte plus claire pour préserver la lisibilité de votre boutique."),
			'Shop::customFont.check', 'Shop::customTitleFont.check' => s("Cette police n'est pas disponible."),
			'Shop::closeSharedCard' => s("Une commande collective en cours de paiement par carte n'a pas pu être dénouée, et la structure n'est pas fermée. Réessayez dans quelques minutes."),
			'Shop::payment.waitingCard' => s("Une commande de la boutique attend son paiement par carte. Réessayez quand ce paiement sera réglé ou abandonné."),
			'Shop::emailOpenWeekday.check', 'Shop::emailOpenWeekday.required' => s("Choisissez le jour d'envoi de l'e-mail d'ouverture des ventes."),
			'Shop::emailOpenTime.check', 'Shop::emailOpenTime.required' => s("Choisissez l'heure d'envoi de l'e-mail d'ouverture des ventes."),
			'Shop::shared.structure' => s("Votre structure ne peut pas créer ce type de boutique."),
			'Shop::join.type' => s("Ce code n'invite pas à vendre dans une boutique, vérifiez celui que vous avez reçu par e-mail."),
			'Shop::join.joinable' => s("Vous vendez déjà sur cette boutique."),
			'Shop::basket' => s("Veuillez corriger les erreurs pour valider votre commande."),

			default => NULL

		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Date::copied' => s("La livraison a bien été copiée à partir d'une précédente !"),
			'Date::created' => s("La livraison a bien été créée !"),
			'Date::createdCollection' => s("Les dates de livraison ont bien été créées !"),
			'Date::deleted' => s("La livraison a bien été supprimée"),
			'Date::deletedCollection' => s("Les livraisons ont bien été supprimées."),
			'Date::updated' => s("Le paramétrage a bien été enregistré."),
			'Date::updatedCollection' => s("Les livraisons ont bien été modifiées."),

			'Share::updated' => s("Le paramétrage a bien été mis à jour."),
			'Share::deleted' => s("Le producteur a bien été retiré de la boutique."),
			'Share::deletedSelf' => s("Vous avez bien quitté cette boutique collective."),

			'Shop::opened' => s("Votre boutique a bien été ouverte !"),
			'Shop::openedAmap' => s("La boutique de l'AMAP est ouverte."),
			'Shop::closed' => s("Votre boutique a bien été fermée !"),
			'Shop::closedAmap' => s("La boutique de l'AMAP a bien été fermée."),
			'Shop::paymentOn' => s("La page de choix des modes de règlement a bien été activée pour vos clients !"),
			'Shop::paymentOff' => s("La page de choix des modes de règlement a bien été désactivée pour vos clients !"),
			'Shop::pointOn' => s("Le choix du mode de livraison a bien été activé pour vos clients !"),
			'Shop::pointOff' => s("Le choix du mode de livraison a bien été désactivé pour vos clients !"),
			'Shop::created' => s("Votre boutique a bien été créée. Vous pouvez maintenant paramétrer votre première vente !"),
			'Shop::shared' => s("Votre boutique est désormais collective. Invitez les producteurs qui vendront avec vous !"),
			'Shop::notShared' => s("Votre boutique est de nouveau personnelle. Vérifiez les produits de vos livraisons à venir !"),
			'Shop::updated' => s("Votre boutique a bien été mise à jour."),
			'Shop::updatedEmbed' => s("La configuration de l'intégration a bien été mise à jour !"),
			'Shop::customized' => s("Le style de votre boutique a bien été enregistré."),
			'Shop::collected' => s("La collecte des fonds a bien été lancée."),
			'Shop::deleted' => s("La boutique a bien été supprimée."),
			'Shop::joined' => s("Vous avez rejoint la boutique !"),
			'Shop::deletedMember' => s("Le producteur a bien été retiré de la boutique !"),
			'Shop::sharedCardWithdrawn' => s("Le paiement par carte n'est plus proposé pour cette commande. Vous réglerez chaque producteur en direct."),

			'Point::home.created' => s("Le mode de livraison à domicile a bien été créé. Vous pouvez aller l'activer sur les boutiques sur lequel vous souhaitez l'autoriser pour vos clients."),
			'Point::home.createdAmap' => s("Le mode de livraison à domicile a bien été créé."),
			'Point::home.updated' => s("Le mode de livraison à domicile a bien été mis à jour."),
			'Point::home.deleted' => s("Le mode de livraison à domicile a bien été supprimé."),

			'Point::place.created' => s("Le point de retrait a bien été créé. Vous pouvez aller l'activer sur les boutiques sur lequel vous souhaitez l'autoriser pour vos clients."),
			'Point::place.createdAmap' => s("Le point de retrait a bien été créé."),
			'Point::place.updated' => s("Le point de retrait a bien été mis à jour."),
			'Point::place.deleted' => s("Le point de retrait a bien été supprimé."),

			'Department::icon.check' => s("Cette icône n'existe pas."),
			'Department::created' => s("Le rayon a bien été créé."),
			'Department::updated' => s("Le rayon a bien été mis à jour."),
			'Department::deleted' => s("Le rayon a bien été supprimé."),

			'Range::created' => s("Le catalogue a bien été associé à la boutique."),
			'Range::deleted' => s("Le catalogue a bien été dissocié de la boutique."),

			'Sale::phone' => s("Votre numéro de téléphone a bien été enregistré, vous pouvez maintenant valider votre mode de livraison !"),
			'Sale::address' => s("Votre adresse a bien été enregistré, vous pouvez maintenant valider votre commande !"),
			'Sale::canceled' => s("Votre commande a bien été annulée."),

			default => NULL

		};

	}

}
?>
