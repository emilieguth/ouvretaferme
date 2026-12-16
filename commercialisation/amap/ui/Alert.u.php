<?php
namespace amap;

class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		return match($fqn) {

			'Producer::producer.check' => s("Pour livrer l'AMAP, choisissez une structure que vous administrez et qui ne la livre pas encore."),
			'Producer::producer.joinable' => s("Vous n'administrez pas cette structure, ou elle livre déjà l'AMAP."),
			'Producer::full' => s("Cette AMAP accueille déjà {value} producteurs et ne peut pas en recevoir davantage.", \shop\ShopSetting::PRODUCERS_MAX),
			'Producer::closeServing' => s("Une livraison à venir ou un règlement attendu retient encore l'AMAP. Rouvrez le panneau pour voir lequel."),
			'Producer::absenceBy.archived', 'Producer::manage.archived', 'Producer::contentAnnouncedDays.archived', 'Producer::emailSubscription.archived' => s("Vous ne livrez plus cette AMAP, et rien n'a changé."),
			// La présentation est écrite par le bureau, qui ne livre rien.
			'Producer::description.archived' => s("Ce producteur ne fait plus partie de l'AMAP, et rien n'a changé."),
			'Producer::manageRequest' => s("Vous ne pouvez plus envoyer cette demande, rechargez la page."),
			'Producer::manageRemove' => s("Vous ne pouvez plus retirer cette autorisation, rechargez la page."),
			'Producer::manageCancel' => s("Vous ne pouvez plus annuler cette demande, rechargez la page."),
			'Producer::manageRemind' => s("Vous ne pouvez plus relancer cette demande, rechargez la page."),
			'Producer::manageRemindedToday' => s("La demande est déjà partie aujourd'hui."),
			'Producer::manage.check', 'Producer::manage.answer' => s("Cette réponse n'est plus possible, rechargez la page."),
			'Producer::shopFull' => s("La boutique de l'AMAP accueille déjà {value} producteurs, dont certains retirés qui y livrent encore leurs adhérents, et ne peut pas en recevoir un nouveau avant que l'un d'eux en sorte.", \shop\ShopSetting::PRODUCERS_MAX),
			'Producer::producer.duplicate' => s("Cette structure livre déjà l'AMAP."),
			'Producer::legal' => s("Renseignez d'abord {missing} de votre structure.", ['missing' => \structure\StructureUi::getLegalMissingList($options['missing'])]),
			'Producer::restoreLegal' => s("Le producteur doit d'abord compléter sa structure."),
			'Producer::description.check' => s("Cette présentation n'est pas enregistrée, reprenez-la."),
			'Producer::join.type' => s("Ce lien n'invite pas à livrer une AMAP, vérifiez celui que vous avez reçu par e-mail."),
			// Les règles de retrait de la ferme dans l'AMAP, qui étaient des colonnes du contrat.
			'Producer::absenceBy.check' => s("Choisissez qui peut déclarer une absence."),
			'Producer::contentAnnouncedDays.check' => s("Merci d'indiquer un nombre de jours positif ou nul, ou de laisser le champ vide."),
			'Producer::datesFrequency.check' => s("Choisissez un rythme dans la liste."),
			'Producer::datesStartAt.check', 'Producer::datesEndAt.check' => s("Merci d'indiquer une période valide."),
			'Producer::datesEndAt.period' => \shop\AlertUi::getError('Date::periodEnd.check'),
			'Producer::datesEndAt.order' => \shop\AlertUi::getError('Date::periodEnd.order'),
			'Producer::datesEndAt.long' => fn(Producer $eProducer) => \shop\AlertUi::getError('Date::periodEnd.long')($eProducer->getDatesEndMax()),
			'Producer::creditCollection' => fn(\Collection $cCustomer) => p(
				"Aucune cagnotte n'a changé. Corrigez la ligne {list}, puis créditez de nouveau.",
				"Aucune cagnotte n'a changé. Corrigez les lignes {list}, puis créditez de nouveau.",
				$cCustomer->count(),
				['list' => \entry\IntentionUi::of(\structure\ConfigurationUi::getEnumeration($cCustomer->makeArray(fn(\selling\Customer $eCustomer) => encode($eCustomer->getName()))), lower: FALSE)]
			),
			'Producer::creditCollectionEmpty' => s("Indiquez le montant d'au moins une cagnotte à créditer."),

			'Referent::user.check' => s("Choisissez une personne dans la liste."),
			'Referent::user.designable' => s("Cette personne n'est pas adhérente de l'AMAP avec un compte."),
			'Referent::user.duplicate' => s("Cette personne est déjà référente de ce producteur."),
			'Referent::producers.check' => s("Cochez un producteur que cette personne ne suit pas encore."),

			'Balance::startAt.check' => s("Indiquez la date de début"),
			'Balance::endAt.check' => s("Indiquez la date de fin"),
			'Balance::endAt.consistency' => s("La date de fin ne peut pas être antérieure à la date de début"),

			'Configuration::day.check' => s("Ce jour de distribution n'est pas reconnu."),
			'Configuration::day.required' => s("Choisissez le jour de distribution de l'AMAP."),
			'Configuration::pointDefault.check', 'Configuration::pointDefault.owned' => s("Ce point de retrait n'est pas un point de retrait de l'AMAP."),
			'Configuration::orderStartDays.check', 'Configuration::orderEndDays.check' => s("Merci d'indiquer un nombre de jours de {min} à {max}.", self::getRange(Configuration::model(), 'orderStartDays')),
			'Configuration::orderStartTime.check', 'Configuration::orderEndTime.check' => s("Merci d'indiquer une heure valide."),
			// Le nombre de jours et l'heure partagent le champ de leur borne, sous son libellé : chaque
			// message ne nomme que sa moitié, pour que les deux vides ne disent pas deux fois la même chose.
			'Configuration::orderStartDays.required', 'Configuration::orderEndDays.required' => s("Indiquez le nombre de jours avant la distribution."),
			'Configuration::orderStartTime.required', 'Configuration::orderEndTime.required' => s("Indiquez l'heure."),
			'Configuration::orderEndTime.consistency' => s("La fermeture des commandes par date doit avoir lieu après leur ouverture."),
			// L'ouverture, qui ne se montre pas boutique éteinte, garde un jour avant la fin.
			'Configuration::orderEndDays.opening' => s("Merci d'indiquer un nombre de jours de {min} à {max}.", ['max' => Configuration::model()->getPropertyRange('orderStartDays')[1] - 1] + self::getRange(Configuration::model(), 'orderStartDays')),
			// L'étape a posé sur l'élément les contrats qu'elle refuse de fermer.
			'Configuration::orderStartDays.contractClosed' => fn(Configuration $eConfiguration, int $orderStartDays) => \amap\AlertUi::getContractsClosed($eConfiguration['cContractClosed'], $orderStartDays),
			'Configuration::features.toggle' => s("Cette fonctionnalité n'a pas changé."),
			'Configuration::membershipPer.check' => s("Choisissez si chaque adhérent ou chaque ménage règle une cotisation."),
			'Configuration::membershipPaidOn.check' => s("Choisissez quand les adhérents règlent la cotisation."),
			'Configuration::membershipMethods.check', 'Configuration::membershipMethods.available' => s("Choisissez les moyens acceptés parmi ceux que l'AMAP encaisse."),
			'Configuration::membershipCheckOrder.check' => s("Reprenez l'ordre du chèque."),
			'Configuration::membershipIban.check' => s("Cet IBAN n'a pas la longueur d'un IBAN."),
			'Configuration::membershipIban.required' => s("Merci d'indiquer l'IBAN sur lequel virer la cotisation."),
			'Configuration::membershipTransferLabel.check' => s("Merci d'indiquer un libellé de 60 caractères au plus."),
			'Configuration::membershipTransferLabel.required' => s("Merci d'indiquer le libellé du virement."),
			'MembershipPrice::name.check' => s("Nommez le tarif, en 50 caractères au plus."),
			'MembershipPrice::name.duplicate' => s("Deux tarifs portent ce nom. Donnez-leur des noms différents."),
			'MembershipPrice::amount.check' => s("Merci d'indiquer un montant de {min} à {max}.", self::getRange(MembershipPrice::model(), 'amount', \util\TextUi::money(...))),
			'MembershipPrice::amount.max' => s("Ce montant est trop élevé pour une cotisation."),
			'MembershipPrice::tooMany' => s("La liste ne porte pas plus de {value} tarifs.", MembershipPrice::LIMIT),
			'Configuration::membershipRenewAt.check' => s("Choisissez la date de renouvellement des adhésions."),
			'Configuration::membershipRenewDate.check' => s("Merci d'indiquer une date valide."),
			'Configuration::membershipRenewDate.missing' => s("Merci d'indiquer la date du renouvellement annuel des adhésions."),
			'Configuration::emailMembershipDays.check' => s("Merci d'indiquer un délai entre 1 et 30 jours."),
			'Configuration::dutyMode.check' => s("Choisissez qui inscrit les adhérents aux postes."),
			'Configuration::dutySignupDays.check', 'Configuration::dutyRemindDays.check', 'Configuration::dutyAlertDays.check', 'Configuration::remindDistributionDays.check' => s("Merci d'indiquer un nombre de jours de {min} à {max}, ou de le laisser vide.", self::getRange(Configuration::model(), 'dutySignupDays')),
			'Configuration::dutiesRequired.check' => s("Merci d'indiquer un nombre de permanences de {min} à {max}, ou de le laisser vide.", self::getRange(Configuration::model(), 'dutiesRequired')),
			'Configuration::formFields.toggle' => s("Ce champ du formulaire n'a pas changé."),
			'Configuration::formFields.charter' => s("Rédigez d'abord la charte ou joignez-lui un PDF, la case renverrait sinon à une page vide."),
			'Configuration::startPostponed.postpone' => s("Cette étape de la mise en route ne peut pas être remise à plus tard."),
			'Configuration::charter.check' => s("Cette charte n'est pas enregistrée."),
			'Configuration::charter.required' => s("Le formulaire demande d'accepter la charte, qui ne peut donc pas rester sans texte ni PDF. Éteignez d'abord « Faire accepter la charte »."),
			'Configuration::charterFile.type' => s("Le fichier joint à la charte doit être un PDF."),
			'Configuration::charterFile.missing' => s("Choisissez le PDF à joindre à la charte."),
			'Configuration::charterFile.received' => s("Le PDF n'est pas arrivé, réessayez."),
			'Configuration::charterFile.required' => s("Le PDF porte seul la charte que le formulaire demande. Rédigez son texte ou éteignez d'abord « Faire accepter la charte »."),
			'Configuration::formConfirmDays.check' => s("Merci d'indiquer un nombre de jours de {min} à {max}.", ['min' => Configuration::model()->getPropertyRange('formConfirmDays')[0], 'max' => Configuration::model()->getPropertyRange('formConfirmDays')[1]]),
			'Configuration::formWelcome.check' => s("Le texte d'accueil est trop long, raccourcissez-le à {value} caractères au maximum.", Configuration::model()->getPropertyRange('formWelcome')[1]),
			'Configuration::formCapacity.check' => s("Merci d'indiquer un nombre maximum d'adhérents supérieur à zéro, ou de laisser le champ vide."),

			'MembershipRequest::firstName.check' => s("Merci d'indiquer votre prénom, en 30 caractères au plus."),
			'MembershipRequest::lastName.check' => s("Merci d'indiquer votre nom, en 30 caractères au plus."),
			'MembershipRequest::email.check' => s("L'adresse e-mail n'est pas valide."),
			'MembershipRequest::phone.check' => s("Merci d'indiquer un numéro de téléphone."),
			'MembershipRequest::fields.check' => s("Reprenez les réponses de ce formulaire."),
			'MembershipRequest::fields.charter' => s("Acceptez la charte de l'AMAP pour envoyer votre demande."),
			'MembershipRequest::priceName.check', 'MembershipRequest::priceName.offered' => s("Choisissez un des tarifs proposés."),
			'MembershipRequest::method.check', 'MembershipRequest::method.accepted' => s("Choisissez un des moyens de règlement proposés."),
			// Le nom est tapé par un visiteur sur le formulaire public.
			'MembershipRequest::status.answered' => fn(MembershipRequest $eMembershipRequest) => s("{name} a déjà reçu une réponse.", ['name' => encode($eMembershipRequest['firstName'].' '.$eMembershipRequest['lastName'])]),
			'MembershipRequest::resendTooSoon' => s("L'e-mail vient de partir. Attendez une minute avant de le redemander."),
			'MembershipRequest::refusedReason.check' => s("Ce message n'est pas enregistré, reprenez-le."),

			'Membership::customer.check' => s("Choisissez un adhérent dans la liste."),
			'Membership::customer.owned' => s("Cette personne ne fait pas partie des adhérents de l'AMAP."),
			'Membership::amount.check' => s("Merci d'indiquer un montant de {min} à {max}.", self::getRange(Membership::model(), 'amount', \util\TextUi::money(...))),
			'Membership::amount.expected' => s("Merci d'indiquer le montant de la cotisation."),
			'Membership::amount.saleable' => s("Complétez les informations légales de l'AMAP avant d'encaisser une cotisation."),
			'Membership::amount.vat' => s("Paramétrez la TVA du produit d'adhésion avant d'encaisser une cotisation."),
			'Membership::amount.sold' => s("Vous avez déjà enregistré cette cotisation, son montant ne peut donc être ni vide ni nul. Indiquez un montant positif, ou laissez le montant actuel."),
			'Membership::startAt.check', 'Membership::endAt.check' => s("Merci d'indiquer une période valide."),
			'Membership::endAt.consistency' => s("La fin de l'adhésion doit tomber après son début."),
			// Sous la période du panneau, individuel ou de lot : le refus nomme chaque fiche, et rien ne
			// s'enregistre (`MembershipLib::lockOverlapping()`).
			'Membership::endAt.overlap' => fn(\Collection $cCustomer) => p(
				"{value} a déjà une adhésion sur cette période. Choisissez une autre période.",
				"{value} ont déjà une adhésion sur cette période. Retirez ces adhérents de la sélection ou choisissez une autre période.",
				$cCustomer->count(),
				['value' => \amap\AlertUi::getList($cCustomer->makeArray(fn(\selling\Customer $eCustomer) => encode($eCustomer->getName())))]
			),
			'Membership::paid.amount' => s("Cette cotisation n'a pas de montant, vous ne pouvez pas la marquer réglée. Choisissez « À encaisser »."),
			'Membership::paid.expired' => s("Cette adhésion est déjà terminée, notez le règlement de sa cotisation depuis sa vente. Choisissez « À encaisser »."),
			'Membership::priceName.check', 'Membership::priceName.offered' => s("Choisissez un des tarifs proposés."),
			'Membership::method.check', 'Membership::method.accepted' => s("Choisissez un des moyens de règlement proposés."),
			'Membership::method.manual' => s("Vous ne pouvez pas choisir ce mode de règlement ici."),
			'Membership::method.paid' => s("Choisissez le moyen de règlement de la cotisation réglée."),
			'Membership::method.sumup' => s("Avec la carte SumUp, marquez la cotisation payée depuis sa vente, qui retrouve la transaction. Choisissez « À encaisser »."),
			'Membership::saleClosed' => s("La cotisation est clôturée et vous ne pouvez plus l'annuler. Vous ne pouvez donc pas supprimer l'adhésion."),
			'Membership::payCollectionSumup' => s("Une des cotisations sélectionnées passe par la carte SumUp. Marquez-la réglée depuis sa vente, qui retrouve la transaction, et retirez-la de la sélection pour marquer réglées les autres."),
			'Membership::payCollection' => s("Vous ne pouvez plus marquer réglée d'ici une des cotisations sélectionnées, elle l'est sans doute déjà. Rechargez la page pour voir celles qui restent à régler."),
			'SubscriptionPayment::payCollection' => fn(int $count) => p(
				"Cette échéance n'est plus à encaisser. Rechargez la page pour voir celles qui restent.",
				"Vous ne pouvez plus noter réglée d'ici une des échéances sélectionnées, elle est sans doute déjà réglée. Rechargez la page pour voir celles qui restent à encaisser.",
				$count
			),
			'SubscriptionPayment::method.check' => s("Choisissez un moyen de règlement."),
			'SubscriptionPayment::unpay' => s("Cette échéance ne peut plus être remise à régler d'ici. La banque, la comptabilité, un cahier de caisse, la plateforme de facturation ou une recharge en ligne a déjà repris son règlement."),
			'SubscriptionPayment::redate' => s("La date de réception de cette échéance ne change plus. La banque, la comptabilité, un cahier de caisse, la plateforme de facturation ou une recharge en ligne a déjà repris son règlement."),
			'SubscriptionPayment::receivedAt.future' => s("Indiquez une date de réception passée ou celle d'aujourd'hui."),
			'SubscriptionPayment::receiveCheck' => s("Ces chèques ne sont plus à remettre. Rechargez la page pour lire leur état."),
			'SubscriptionPayment::unreceiveCheck' => s("Ce chèque n'est plus noté reçu, ou son échéance est réglée."),
			'SubscriptionPayment::postpone' => s("Vous ne pouvez plus reporter cette échéance. Elle est réglée, déjà reportée, son chèque est reçu, ou aucune échéance ne la suit."),
			'SubscriptionPayment::unpostpone' => s("Cette échéance n'est plus reportée, ou elle est réglée."),
			'Membership::renewCollection' => fn(\selling\Customer $eCustomer) => s("{value} n'a pas d'adhésion qui arrive à son terme, ou son adhésion est déjà renouvelée. Retirez cet adhérent de la sélection pour renouveler les autres.", encode($eCustomer->getName())),
			'Customer::email.empty' => s("Indiquez l'adresse e-mail de l'adhérent."),
			'Customer::inviteCollection' => fn(\selling\Customer $eCustomer) => s("Corrigez la fiche de {value}, ou retirez cet adhérent de la sélection pour inviter les autres.", encode($eCustomer->getName())),
			'CustomerLink::customers.check' => s("Vous ne pouvez plus ajouter un des clients cochés, il est sans doute devenu adhérent entre-temps. Rechargez le panneau pour voir ceux qui restent."),
			'CustomerLink::customers.empty' => s("Cochez au moins un client."),
			'CustomerLink::producer.check' => s("Choisissez la structure dont vous ajoutez les clients."),
			'Membership::updateMethodCollection' => s("Vous ne pouvez plus changer le moyen de règlement d'une des cotisations sélectionnées, elle est sans doute déjà réglée. Rechargez la page pour voir celles qui restent à régler."),
			'Membership::saleReaderCheckout' => s("Le paiement de la cotisation est en cours sur le TPE. Attendez qu'il aboutisse ou annulez l'envoi pour supprimer l'adhésion."),

			'Distribution::slotStart.check', 'Distribution::slotEnd.check' => s("Merci d'indiquer une heure valide."),
			'Distribution::slotEnd.incomplete' => s("Merci d'indiquer le début et la fin du créneau, ou de laisser les deux vides pour reprendre celui du point de retrait."),
			'Distribution::slotEnd.consistency' => s("La fin du créneau doit tomber après son début."),
			'Distribution::slotStart.beforeOrderStart' => fn(Distribution $eDistribution) => s("Les commandes de la distribution du {date} ouvrent le {opening}. Choisissez un créneau qui commence après.", [
				// L'ouverture porte l'année, la distribution ne la répète pas.
				'date' => \util\DateUi::textual($eDistribution['shopDate']['deliveryDate'], \util\DateUi::DAY_MONTH),
				'opening' => \util\DateUi::textual($eDistribution['shopDate']['orderStartAt'], \util\DateUi::DATE_HOUR_MINUTE)
			]),
			'Distribution::deliveryDate.free' => s("Une autre distribution a déjà lieu ce jour-là."),
			'Distribution::point.check' => s("Choisissez un point de retrait de l'AMAP."),
			'Distribution::deliveryDate.canceled' => s("Cette distribution est annulée. Rétablissez-la d'abord pour la déplacer."),
			'Distribution::move.deleted' => s("Quelqu'un vient de retirer cette distribution du calendrier. Votre modification n'est pas enregistrée."),
			'Distribution::cancel.sales' => fn(\Collection $cSale) => s("Rien n'est annulé.").' '.\amap\AlertUi::getSalesByCustomer($cSale),
			'Distribution::contractArchived' => s("Cette distribution est passée et un contrat archivé la livre. Vous ne pouvez plus l'annuler ni la rétablir."),
			'Distribution::cancel.changed' => s("Quelqu'un d'autre vient d'annuler une de ces distributions. Rechargez la page pour voir ce qui reste."),
			'Distribution::deliveryDate.contract' => fn(\Collection $cContract, string $deliveryDate) => s("La distribution n'a pas bougé.").' '.\amap\AlertUi::getContractsLeft($cContract, $deliveryDate),
			'Distribution::deliveryDate.sales' => fn(\Collection $cSale) => s("La distribution n'a pas bougé.").' '.\amap\AlertUi::getSalesByCustomer($cSale),
			'Distribution::seasonPoint' => s("Ajoutez un point de retrait avant de poser les dates."),
			'Distribution::seasonDay' => s("Choisissez le jour de distribution dans les paramètres du calendrier avant de poser les dates."),
			'Distribution::collectionDates' => s("Une des dates cochées ne fait pas partie du calendrier de cette période. Rechargez le panneau et cochez-les de nouveau."),
			'Distribution::salesNone' => s("Il n'y a aucune vente à créer sur cette distribution."),
			'Distribution::salesVat' => DistributionUi::getSalesVatRefusal($options[0]),
			'Distribution::salesDeadline' => DistributionUi::getSalesDeadlineReason($options['eDistribution']),
			'Distribution::salesNext' => s("Vous pourrez créer les ventes de cette distribution une fois la précédente passée."),

			'DistributionContent::content.check' => s("Ce contenu est trop long."),
			'DistributionContent::composition' => s("Un des produits est maintenant composé et sa composition donne son contenu. Le contenu n'est pas enregistré, rechargez la page pour reprendre."),
			'DistributionContent::foreign' => s("Vous ne livrez plus un des produits à cette date, et le contenu n'est pas enregistré. Rechargez la page pour reprendre."),

			'DistributionHolder::distribution.check' => s("Choisissez une distribution dans la liste."),
			'DistributionHolder::distribution.designable' => s("Cette distribution n'est plus ouverte à la désignation."),
			'DistributionHolder::producer.check' => s("Choisissez des producteurs dans la liste."),
			'DistributionHolder::producer.designable' => s("Ce producteur ne fait plus partie de l'AMAP."),
			'DistributionHolder::message.check' => s("Le message est trop long."),
			'DistributionHolder::cancel.sales' => fn(\Collection $cSale) => s("Rien n'est annulé.").' '.\amap\AlertUi::getSalesByCustomer($cSale),
			'DistributionHolder::status.changed' => s("Quelqu'un d'autre vient d'annuler cette livraison. Votre annulation n'est pas enregistrée."),
			'DistributionHolder::status.distributionCanceled' => s("Le bureau vient d'annuler cette distribution, et votre livraison n'a pas changé."),
			'DistributionHolder::status.past' => s("La date de cette livraison est passée, et la livraison n'a pas changé."),
			'DistributionHolder::postponedTo.missing' => s("Choisissez la distribution qui reçoit la livraison."),
			'DistributionHolder::postponedTo.check' => s("Cette distribution ne peut plus recevoir la livraison. Rechargez la page pour en choisir une autre."),
			'DistributionHolder::postponedTo.order' => s("Vous ne pouvez pas reporter une livraison de commandes par date, ses produits sont ceux du jour."),
			'DistributionHolder::postpone.sales' => fn(\Collection $cSale) => s("Rien n'est reporté.").' '.\amap\AlertUi::getSalesByCustomer($cSale),
			'DistributionHolder::postpone.changed' => s("Quelqu'un d'autre vient d'annuler ou de reporter cette livraison. Votre report n'est pas enregistré."),

			'Duty::empty' => s("Déclarez au moins un poste."),
			'Duty::name.check' => s("Nommez le poste, en 50 caractères au plus."),
			'Duty::name.duplicate' => s("Deux postes portent ce nom : donnez-leur des noms différents."),
			'Duty::places.check' => s("Merci d'indiquer au moins une personne attendue sur ce poste."),
			'Duty::point.check' => s("Choisissez un point de retrait de l'AMAP."),
			'Duty::point.available' => s("Ce point de retrait n'est pas l'un de ceux de l'AMAP pour cette distribution."),
			'Duty::tooMany' => s("La liste ne porte pas plus de {value} postes.", Duty::LIMIT),
			'Duty::taken' => s("Quelqu'un vient de s'inscrire à ce poste. Désinscrivez-le avant de le retirer."),
			'Duty::listChanged' => s("La liste des postes a changé depuis l'ouverture de cette page, et la vôtre n'est pas enregistrée. Rechargez la page avant de recommencer."),

			'Volunteer::duty.deleted' => s("Quelqu'un vient de retirer ce poste de la distribution."),
			'Volunteer::customer.check' => s("Choisissez un adhérent dans la liste."),
			'Volunteer::customer.registrable' => s("Vous ne pouvez pas inscrire cette personne à ce poste."),
			'Volunteer::customer.duplicate' => s("Cette personne est déjà inscrite à ce poste."),
			// Le plafond est celui du poste, relu derrière son verrou de ligne : deux inscriptions
			// simultanées sur la dernière place font donc tomber la seconde ici, et non à la lecture.
			'Volunteer::customer.full' => p("Ce poste n'attend qu'une personne, et elle est inscrite.", "Ce poste n'attend que {value} personnes, et elles sont inscrites.", $options[0]),

			// Le contrat et ses lignes ferment la liste plutôt que de suivre la configuration, dont ils
			// dépendent : deux blocs voisins dans ce `match` se rendent en un seul hunk, et deux lots qui
			// travaillent en même temps ne peuvent alors plus pousser l'un sans l'autre.
			'Contract::description.check' => s("Décrivez le contrat en {max} caractères au plus.", self::getRange(Contract::model(), 'description')),
			'Contract::name.check' => s("Nommez le contrat en {max} caractères au plus.", self::getRange(Contract::model(), 'name')),
			'Contract::profile.check' => s("Choisissez le type de contrat."),
			'Contract::startAt.check', 'Contract::endAt.check' => s("Merci d'indiquer une période valide."),
			'Contract::startAt.heldDates' => s("Choisissez d'abord les distributions que vous livrez."),
			'Contract::startAt.held' => s("Choisissez la période du contrat sur les distributions que vous livrez."),
			'Contract::endAt.pair' => s("Merci d'indiquer le début et la fin du contrat."),
			'Contract::endAt.consistency' => s("La fin du contrat doit tomber après son début."),
			'Contract::distributionsNone' => s("Choisissez au moins une distribution."),
			'Contract::places.check' => s("Merci d'indiquer un nombre de places de {min} à {max}, ou de laisser le champ vide pour ne pas en limiter le nombre.", self::getRange(Contract::model(), 'places')),
			'Contract::subscriptionEndAt.check' => s("Merci d'indiquer une date valide."),
			'Contract::subscriptionEndAt.period' => s("Choisissez d'abord la période du contrat, puis la clôture des souscriptions."),
			'Contract::subscriptionEndAt.inPeriod' => s("La clôture des souscriptions ne peut pas tomber après la fin du contrat."),
			'Contract::subscriptionEndAt.early' => s("La clôture des souscriptions ne peut pas tomber plus d'un an avant le début du contrat."),
			'Contract::subscriptionEndAt.closesOrder' => ContractUi::getClosesOrderRefusal($options[0], $options[1]),
			// Sur la marche « La période », qui n'a pas le champ de la clôture : le refus de celle-ci va au
			// bandeau, et ce lien ouvre l'option qui la corrige, comme le conflit `CONFLICT_LATE`.
			'Contract::periodClosing' => fn(Contract $eContract) => s("Changez d'abord la clôture des souscriptions, puis la période.").' <a href="'.ContractUi::urlUpdateRule($eContract, ContractLib::RULE_SUBSCRIPTIONS).'">'.s("Changer les souscriptions").'</a>',
			'Contract::subscriptionEndClosesOrder.check' => s("Indiquez si la clôture des souscriptions fige la commande de l'adhérent."),
			'Contract::subscriptionEndClosesOrder.signed' => s("Une souscription est déjà signée sur ce contrat, ce choix ne peut plus changer et la clôture ne peut plus avancer."),
			'Contract::subscriptionDelay.check' => s("Merci d'indiquer un nombre de jours de {min} à {max}, ou de laisser le champ vide.", self::getRange(Contract::model(), 'subscriptionDelay')),
			'Contract::subscriptionLate.check' => s("Choisissez ce qu'il advient d'une souscription arrivée en cours de contrat."),
			'Contract::distributionsMin.check' => s("Merci d'indiquer un nombre de distributions de {min} à {max}, ou de laisser le champ vide.", self::getRange(Contract::model(), 'distributionsMin')),
			// $options[0] est l'élément en cours de construction, que `build()` passe à `fail()` : la
			// collection y a été posée par le Lib avant l'appel, l'étape `tooHigh` l'ayant elle-même lue.
			'Contract::distributionsMin.tooHigh' => ContractUi::getDistributionsTooHighRefusal($options[0]),
			'Contract::orderDelay.check' => s("Merci d'indiquer un nombre de jours de {min} à {max}, ou de laisser le champ vide.", self::getRange(Contract::model(), 'orderDelay')),
			'Contract::orderDelay.afterSlot' => s("Une distribution de ce contrat n'a pas de créneau, ses commandes ne peuvent pas fermer le jour même. Choisissez au moins 1 jour."),
			// Même lecture que `distributionsMin.tooHigh` : une ouverture le jour même ne se compte pas en jours.
			'Contract::orderDelay.beforeStart' => fn(Contract $eContract) => (
				($eContract['eConfiguration']['orderStartDays'] === 0)
					? s("Les commandes de l'AMAP ouvrent le jour de la distribution, celles de ce contrat ne peuvent pas fermer plus tôt.")
					: p(
						"Les commandes de l'AMAP ouvrent {value} jour avant la distribution, celles de ce contrat doivent donc fermer moins de {value} jour avant.",
						"Les commandes de l'AMAP ouvrent {value} jours avant la distribution, celles de ce contrat doivent donc fermer moins de {value} jours avant.",
						$eContract['eConfiguration']['orderStartDays']
					)
			).' '.ContractUi::getOrderDelayMaxChoice($eContract['eConfiguration']['orderStartDays'] - 1),
			'Contract::absencesMin.check' => s("Merci d'indiquer un nombre d'absences de {min} à {max}, ou de laisser le champ vide.", self::getRange(Contract::model(), 'absencesMin')),
			// $options[0] est l'élément en cours de construction, comme pour `distributionsMin.tooHigh`.
			'Contract::absencesMin.tooHigh' => ContractUi::getAbsencesTooHighRefusal($options[0]),
			'Contract::absencesMin.aboveMaximum' => ContractUi::getAbsencesAboveMaximumRefusal(),
			'Contract::absencesMin.locked' => fn(Contract $eContract) => p(
				"Une souscription signée compte moins de {minimum}. Choisissez un minimum plus bas, ou laissez le champ vide.",
				"{value} souscriptions signées comptent moins de {minimum}. Choisissez un minimum plus bas, ou laissez le champ vide.",
				$eContract['subscriptionsBelow'],
				['minimum' => p("une absence", "{value} absences", $eContract['absencesMinRefused'])]
			),
			'Contract::absencesMax.check' => s("Merci d'indiquer un nombre d'absences de {min} à {max}, ou de laisser le champ vide.", self::getRange(Contract::model(), 'absencesMax')),
			'Contract::absencesMax.tooHigh' => ContractUi::getAbsencesTooHighRefusal($options[0]),
			'Contract::absence.check' => s("Choisissez ce qu'il advient d'une distribution manquée."),
			'Contract::absence.locked' => s("Ce contrat compte déjà une absence, ce qu'il advient d'une distribution manquée ne peut plus changer."),
			'Contract::absenceDelay.check' => s("Merci d'indiquer un délai de prévenance de {min} à {max} jours.", self::getRange(Contract::model(), 'absenceDelay')),
			'Contract::changeDelay.check' => s("Merci d'indiquer un nombre de distributions de {min} à {max}, ou de laisser le champ vide.", self::getRange(Contract::model(), 'changeDelay')),
			'Contract::saleDelay.check' => s("Merci d'indiquer un nombre de jours de {min} à {max}.", self::getRange(Contract::model(), 'saleDelay')),
			'Contract::paymentDates.check' => s("Une date d'échéance n'est pas valide, reprenez-la."),
			'Contract::paymentDates.afterEnd' => s("Les échéances ne peuvent pas tomber après la dernière distribution."),
			'Contract::paymentDates.duplicate' => s("Vous avez posé deux fois la même date d'échéance."),
			'Contract::paymentDates.tooMany' => s("Il ne peut pas y avoir plus d'échéances que de distributions sur la période du contrat."),
			'Contract::paymentCounts.check' => s("Un nombre de règlements n'est pas valide, reprenez-le."),
			'Contract::paymentCounts.duplicate' => s("Vous avez coché deux fois le même nombre de règlements."),
			'Contract::paymentCounts.range' => s("Il ne peut pas y avoir plus de règlements que de dates."),
			'Contract::paymentMin.check' => s("Merci d'indiquer un montant entier de {min} à {max} €, ou de laisser le champ vide.", self::getRange(Contract::model(), 'paymentMin')),
			'Contract::paymentMethods.check' => s("Choisissez au moins un moyen de règlement."),
			'Contract::paymentMethods.available' => s("Votre structure n'encaisse pas ce moyen de règlement."),
			'Contract::paymentMethods.empty' => s("Choisissez au moins un moyen de règlement pour les adhérents."),
			'Contract::paymentMethodDefault.check', 'Contract::paymentMethodDefault.accepted' => s("Choisissez le moyen par défaut parmi les moyens acceptés."),
			'Contract::paymentCheckOrder.check' => s("Merci d'indiquer l'ordre des chèques, en 255 caractères au plus."),
			'Contract::paymentIban.check' => s("Cet IBAN n'a pas la longueur d'un IBAN."),
			'Contract::paymentIban.required' => s("Merci d'indiquer l'IBAN sur lequel virer le règlement."),
			'Contract::paymentTransferLabel.check' => s("Merci d'indiquer un libellé de 60 caractères au plus."),
			'Contract::paymentTransferLabel.required' => s("Merci d'indiquer le libellé du virement."),
			'Contract::paymentOnline.check' => s("Indiquez si le règlement en ligne est ouvert."),
			'Contract::paymentMode.check' => s("Choisissez comment les adhérents règlent."),
			'Contract::paymentMode.paid' => s("Des échéances de ce contrat sont déjà réglées. Pour changer de mode de règlement, remettez-les d'abord à régler dans l'onglet Règlements."),
			'Contract::invoicing.check' => s("Choisissez comment vous émettez les factures."),
			'Contract::conditions.check' => s("Ces conditions ne sont pas enregistrées, reprenez-les."),
			// Les refus de `ContractLib::publish()`, un par entrée de `Contract::getPublishRefusals()`, que
			// l'écran ne laisse pas atteindre : il dit la même phrase à la place du bouton, d'où sa source
			// unique dans `ContractUi`. Aucun champ n'est affiché en face, et le refus tombe dans le bandeau
			// global, pour l'appelant qui publie sans passer par l'écran.
			'Contract::producer.archived' => ContractUi::getPublishRefusal($options[0], Contract::PUBLISH_REFUSED_PRODUCER),
			'Contract::products.empty' => ContractUi::getPublishRefusal($options[0], Contract::PUBLISH_REFUSED_PRODUCTS),
			'Contract::products.vat' => ContractUi::getPublishRefusal($options[0], Contract::PUBLISH_REFUSED_VAT),
			'Contract::products.negative' => ContractUi::getPublishRefusal($options[0], Contract::PUBLISH_REFUSED_NEGATIVE),
			'Contract::period.missing' => ContractUi::getPublishRefusal($options[0], Contract::PUBLISH_REFUSED_PERIOD),
			'Contract::distributions.held' => ContractUi::getPublishRefusal($options[0], Contract::PUBLISH_REFUSED_DISTRIBUTIONS),
			'Contract::paymentMethods.missing' => ContractUi::getPublishRefusal($options[0], Contract::PUBLISH_REFUSED_PAYMENT_METHODS),
			'Contract::renew.empty' => s("Cochez au moins un adhérent à inviter."),
			'Contract::renew.refused' => s("Ce contrat ne reçoit plus de souscription, et aucune invitation n'est partie."),

			'ContractExclusion::distribution.check' => s("Choisissez une date dans le calendrier du contrat."),
			'ContractExclusion::distribution.held' => s("Cette date ne fait pas partie des distributions livrées sur cette période."),

			'ContractProduct::product.check' => s("Choisissez un produit dans la liste."),
			'ContractProduct::product.sellable' => s("Ce produit n'est pas un produit de votre structure."),
			'ContractProduct::product.duplicate' => s("Ce produit figure deux fois dans la liste."),
			// Le refus que `ContractProductLib::create()` lève depuis l'unique de la table, et qui ne
			// pouvait pas emprunter la clé au-dessus : celle-là dit « deux fois dans ce que vous postez »,
			// celle-ci dit « déjà en base ». Deux phrases, deux noms.
			'ContractProduct::product.existing' => s("Ce produit est déjà une ligne de ce contrat."),
			'ContractProduct::product.homonym' => s("Un produit de ce nom est déjà une ligne de ce contrat."),
			'ContractProduct::product.price' => s("Indiquez un prix positif ou nul."),
			// Le champ est un jeu de boutons radio dont la valeur vide **est** une option libellée et
			// cochée d'office (« Prix de base du produit ») : « laissez le champ vide » demandait un geste
			// qui n'est pas à l'écran.
			'ContractProduct::catalog.check' => s("Choisissez un prix, ou le prix de base du produit."),
			'ContractProduct::catalog.attached' => s("Ce produit ne figure pas dans ce catalogue."),
			'ContractProduct::number.check' => s("Merci d'indiquer une quantité supérieure à zéro, avec deux décimales au plus, ou de laisser le champ vide."),
			'ContractProduct::orderMin.check' => s("Merci d'indiquer une quantité supérieure à zéro, avec deux décimales au plus, ou de laisser le champ vide."),
			'ContractProduct::orderMax.check' => s("Merci d'indiquer une quantité supérieure à zéro, avec deux décimales au plus, ou de laisser le champ vide."),
			'ContractProduct::orderMax.belowMinimum' => s("Le maximum ne peut pas être inférieur au minimum."),
			'ContractProduct::ingredients.empty' => s("Indiquez une quantité, ou retirez ce produit."),
			'ContractProduct::tooMany' => s("La liste ne porte pas plus de {value} produits.", ContractProduct::LIMIT),
			// Les produits sont nommés et non comptés : le refus rend la liste entière au producteur, qui
			// n'a plus qu'à remettre ces lignes. `encode()` ici et non dans le Lib, qui rend la donnée
			// brute : c'est la couche de présentation qui sait qu'elle écrit du HTML.
			'ContractProduct::engaged' => p(
				"Une souscription engage {names}, qui ne peut pas sortir du contrat. Rien n'a changé.",
				"Des souscriptions engagent {names}, qui ne peuvent pas sortir du contrat. Rien n'a changé.",
				count($options['names']),
				['names' => implode(', ', array_map(encode(...), $options['names']))]
			),
			// La règle de `Contract::products.empty` prolongée tant que le contrat est ouvert. Aucun champ
			// en face, ni dans la roue ni dans la marche 3 : bandeau global.
			'ContractProduct::empty' => s("Un contrat ouvert propose toujours au moins un produit. Ajoutez l'autre produit avant de retirer celui-ci. Rien n'a changé."),
			// Même régime que les deux noms du contrat plus haut : aucun champ en face, et c'est voulu.
			// Le refus porte sur la table entière, postée sous une forme qu'aucun formulaire ne produit,
			// donc il n'y a ni rang ni colonne à désigner.
			'ContractProduct::malformed' => s("La liste des produits n'a pas pu être lue."),

			'ContractWaiting::customer.duplicate' => s("Vous êtes déjà sur la liste d'attente de ce contrat."),
			'ContractWaiting::contract.full' => s("Plus aucune place n'est libre sur ce contrat."),
			'ContractWaiting::status.listed' => s("Cette personne a quitté la liste d'attente, ou elle a déjà reçu la proposition de place."),

			'Subscription::contract.check' => s("Choisissez un contrat dans la liste."),
			'Subscription::paymentCount.check', 'Subscription::paymentCount.offered' => s("Choisissez en combien de fois vous réglez parmi ceux que le producteur propose."),
			'Subscription::paymentCount.kept' => s("Ce nombre ne laisse aucune échéance pour ce qui reste dû. Choisissez-en un plus grand."),
			'Subscription::contract.subscribable' => s("Ce contrat n'est plus ouvert à la souscription."),
			'Subscription::contract.full' => s("Ce contrat n'a plus de place disponible."),
			// Aucun champ en face : le refus vient de l'état du collectif ou du contrat
			// (`Subscription::acceptCreate()`), et se lit dans le bandeau.
			'Subscription::closed' => s("Ce contrat ne prend plus de souscription."),
			'Subscription::status.signed' => s("Cette souscription est déjà signée."),
			'Subscription::renewal.answered' => s("Cet adhérent a déjà répondu à l'invitation."),
			'Subscription::continuation.answered' => s("Vous avez déjà répondu pour ce contrat, ou vous y avez souscrit entre-temps."),
			'Subscription::renewal.remindedToday' => s("Une relance de l'invitation est déjà partie aujourd'hui, la prochaine pourra partir demain."),
			'Subscription::renewal.reinvited' => s("Cet adhérent a déjà reçu une nouvelle invitation, ou a signé entre-temps."),
			'Subscription::renewal.email' => s("Cet adhérent n'a plus d'adresse e-mail, et l'invitation n'est pas partie."),
			'Subscription::leave.check' => s("Dites si vous gardez ou annulez la souscription."),
			'Subscription::leave.cancel' => s("Vous ne pouvez plus annuler cette souscription en sortant l'adhérent de l'AMAP."),
			// Le côté part en caché depuis la roue de la fiche : ces refus ne se lisent qu'après un envoi
			// retouché, ou après la perte du droit entre l'ouverture du panneau et son envoi.
			'Subscription::side.cast', 'Subscription::side.check', 'Subscription::side.act',
			'Subscription::canceledBy.check', 'Subscription::canceledBy.side' => s("Vous ne pouvez pas faire ce geste depuis cette fiche."),
			'Subscription::contract.signFull' => s("D'autres adhérents ont pris toutes les places du contrat depuis la création de ce brouillon."),
			'Subscription::contract.signPlaces' => fn(int $placesLeft, int $places) => p(
				"Ce brouillon prend {places} places et il n'en reste qu'une sur ce contrat.",
				"Ce brouillon prend {places} places et il n'en reste que {value} sur ce contrat.",
				$placesLeft,
				['places' => $places]
			),
			'Subscription::contract.freeFrom' => fn(string $date) => s("La place n'est libre qu'à partir du {value}. Retirez les distributions d'avant cette date.", \amap\ContractWaitingUi::getDay($date)),
			'Subscription::contract.signAbsencesMin' => fn(int $minimum, int $missing) => p(
				"Ce contrat demande au moins {absences}, et il en manque une. Le producteur peut supprimer ce brouillon pour une nouvelle inscription dans cette limite.",
				"Ce contrat demande au moins {absences}, et il en manque {value}. Le producteur peut supprimer ce brouillon pour une nouvelle inscription dans cette limite.",
				$missing,
				['absences' => p("une absence", "{value} absences", $minimum)]
			),
			'Subscription::contract.signFreeFrom' => fn(string $date) => s("La place n'est libre qu'à partir du {value}, et ce brouillon garde des distributions d'avant. Le producteur peut le supprimer pour une nouvelle inscription à partir de cette date.", \amap\ContractWaitingUi::getDay($date)),
			'Subscription::contract.held' => s("Vous avez déjà une souscription en cours à ce contrat. Vous la retrouvez dans l'onglet Contrats de votre espace."),
			// Le bureau qui inscrit enregistre l'adhésion lui-même, au lieu d'être renvoyé à lui-même par
			// courriel, et `membership:create` repasse son droit et l'état de l'AMAP. Le lien crée toujours :
			// aucun chemin n'écrit plus d'adhésion en attente de règlement depuis `8885b4903`
			// (`DashboardLib::getMemberships()`), seule autre forme qu'un adhérent refusé pourrait avoir.
			'Subscription::customer.membership' => fn(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer) => $eStructureAmap->canManage()
				? s("Cet adhérent n'a pas d'adhésion à jour.").' <a href="'.MembershipUi::urlCreateForCustomer($eCustomer).'">'.s("Enregistrer son adhésion").'</a>'
				: s("Cet adhérent n'a pas d'adhésion à jour. Le bureau de {value} l'enregistre.", encode($eStructureAmap['name'])).' <a href="mailto:'.encode($eStructureAmap['legalEmail']).'">'.s("Écrire au bureau").'</a>',
			'Subscription::customer.check' => s("Choisissez un adhérent dans la liste."),
			'Subscription::customer.owned' => s("Vous ne pouvez pas souscrire au nom de cette personne."),
			'Subscription::customerSecond.check' => s("Choisissez un adhérent dans la liste, ou laissez le champ vide."),
			'Subscription::customerSecond.owned' => s("Cette personne ne fait pas partie des adhérents de l'AMAP."),
			'Subscription::customerSecond.duplicate' => s("Choisissez quelqu'un d'autre pour partager cette souscription."),
			'Subscription::product.check', 'Subscription::product.missing' => s("Choisissez un produit dans la liste."),
			'Subscription::product.unexpected' => s("Les adhérents commandent ce contrat date par date, sans choisir de produit à la souscription."),
			'Subscription::product.selectable' => s("Ce produit ne fait pas partie de ce contrat."),
			'Subscription::product.priced' => s("Ce produit n'a pas de prix, vous ne pouvez pas le souscrire."),
			'Subscription::product.unsubscribable' => s("Vous ne pouvez pas souscrire à ce contrat pour le moment, aucun de ses produits n'a un prix positif. Vous pouvez prévenir le producteur."),
			'Subscription::product.negative' => s("Avec ce produit, le total de chaque distribution passerait sous zéro. Choisissez un autre produit."),
			'Subscription::product.vat' => s("Vous ne pouvez pas souscrire ce produit pour le moment."),
			'Subscription::product.sales' => fn(\Collection $cSale) => \amap\AlertUi::getSalesByDate($cSale, p(
				"Régularisez-la d'abord pour changer de produit.",
				"Régularisez-les d'abord pour changer de produit.",
				$cSale->count()
			)),
			'Subscription::number.check' => s("Merci d'indiquer une quantité de {min} à {max}.", self::getRange(Subscription::model(), 'number', fn(float $value) => \util\TextUi::number($value, NULL))),
			'Subscription::number.integer' => s("Le producteur vend ce produit à la pièce, indiquez un nombre entier."),
			// Une souscription prend une place par part quand sa formule porte sa quantité
			// (`SubscriptionLib::getPlacesFor()`). Un contrat au-delà de ses places a un reste négatif.
			'Subscription::number.full' => fn(int $placesLeft) => ($placesLeft <= 0)
				? s("Ce contrat n'a plus de place disponible.")
				: p("Il ne reste qu'une place sur ce contrat, choisissez moins de parts.", "Il ne reste que {value} places sur ce contrat, choisissez moins de parts.", $placesLeft),
			'Subscription::shopPoint.check' => s("Choisissez un point de retrait."),
			'Subscription::shopPoint.served' => s("Ce contrat ne dessert pas ce point de retrait."),
			'Subscription::paymentMode.check' => s("Choisissez comment cet adhérent règle."),
			'Subscription::paymentMode.paid' => s("Le producteur a déjà noté réglées des échéances de cette souscription. Il doit d'abord les remettre à régler pour changer de mode de règlement."),
			'Subscription::invoicing.check', 'Subscription::invoicing.missing' => s("Choisissez comment vous émettez les factures de cet adhérent."),
			'Subscription::startAt.check' => s("Merci d'indiquer une période valide."),
			// La fin n'est postée que par la résiliation, qui la fait choisir parmi les distributions.
			'Subscription::endAt.check' => s("Choisissez la dernière distribution prise."),
			// `startAtSigned` est le début que `sign()` vient de calculer sous le verrou : le message dit
			// la date que la page rechargée annoncera. Le lien recharge par `location.reload()` et non par
			// `href=""`, que le `<base href>` des pages mène à l'accueil.
			'Subscription::startAt.placeMoved' => fn(\amap\Subscription $eSubscription) => s("La souscription commence désormais le {date}, et vous n'avez encore rien signé. <link>Rechargez la page</link> pour voir les dates et le montant du contrat.", [
				'date' => \amap\ContractWaitingUi::getDay($eSubscription['startAtSigned']),
				'link' => '<a onclick="location.reload()">'
			]),
			'Subscription::endAt.consistency' => s("La fin de la souscription doit tomber après son début."),
			'Subscription::endAt.delivered' => s("Une distribution de cette souscription est déjà livrée, vous ne pouvez plus la résilier sans distribution."),
			'Subscription::endAt.extended' => fn(string $endAt) => s("Cette souscription prend déjà fin le {date}, une résiliation ne peut pas la prolonger.", ['date' => \util\DateUi::textual($endAt, \util\DateUi::DATE)]),
			'Subscription::endAt.within' => s("La souscription doit tenir dans la période du contrat."),
			'Subscription::endAt.sales' => fn(\Collection $cSale) => \amap\AlertUi::getSalesByDate($cSale),
			'Subscription::canceledReason.check' => s("Ce motif n'est pas enregistré, reprenez-le."),
			// Ni sujet, ni impératif : le même message se pose sous la case que l'adhérent coche pour
			// lui-même et sous celle que le producteur coche pour quelqu'un d'autre, et
			// `Fail::format()` ne donne à `getError()` que le nom du fail, jamais l'élément qui dirait
			// lequel des deux. « Acceptez » s'adressait donc au producteur pour un engagement qui
			// n'est pas le sien, juste sous une case qui dit « L'adhérent accepte ». Le message dit ce
			// que la signature demande, et personne ne le reçoit à la place d'un autre. Les mots sont
			// ceux des deux cases, « conditions particulières du contrat » et « charte de l'AMAP ».
			'Subscription::acceptConditions.check' => s("La signature demande d'accepter les conditions particulières du contrat."),
			'Subscription::acceptConditions.selection' => s("La signature demande d'accepter les conditions particulières des contrats."),
			'Subscription::acceptCharter.check' => s("La signature demande de confirmer la lecture de la charte de l'AMAP."),
			// $options[0] est le minimum déjà borné par ce qui reste à prendre : une souscription tardive
			// lit ici le nombre de distributions restantes, et non celui que le contrat demande sur la
			// saison entière, qu'elle ne pourrait pas atteindre.
			'Subscription::dates.minimum' => p("Retenez au moins une distribution.", "Retenez au moins {value} distributions.", $options[0]),
			'Subscription::kept.absencesMin' => fn(int $minimum, int $missing) => p(
				"Le contrat demande maintenant au moins {absences}. Décochez encore une distribution.",
				"Le contrat demande maintenant au moins {absences}. Décochez encore {value} distributions.",
				$missing,
				['absences' => p("une absence", "{value} absences", $minimum)]
			),
			'Subscription::kept.absencesMax' => fn(int $maximum, int $over) => (($maximum === 0)
				? s("Le contrat ne permet aucune absence.")
				: s("Le contrat permet au plus {value}.", p("une absence", "{value} absences", $maximum))
			).' '.p("Cochez de nouveau une distribution.", "Cochez de nouveau {value} distributions.", $over),
			'Subscription::postponedTo.missing' => s("Choisissez la distribution qui reçoit cette livraison."),
			'Subscription::postponedTo.host' => s("Choisissez l'une des distributions retenues de la liste."),
			'Subscription::kept.maximum' => fn(Subscription $eSubscription) => p("Retenez au plus une distribution.", "Retenez au plus {value} distributions.", $eSubscription['keptMax']),
			'Subscription::dates.preparing' => fn(\Collection $cDistribution) => p(
				"Le producteur ne peut plus rien ajouter à la commande de cet adhérent du {dates}, décochez cette distribution.",
				"Le producteur ne peut plus rien ajouter aux commandes de cet adhérent des {dates}, décochez ces distributions.",
				$cDistribution->count(),
				['dates' => implode(', ', $cDistribution->makeArray(fn(Distribution $eDistribution) => \util\DateUi::numeric($eDistribution['shopDate']['deliveryDate'], \util\DateUi::DATE)))]
			),
			'Subscription::dates.preparingOwn' => fn(\Collection $cDistribution) => p(
				"Le producteur ne peut plus rien ajouter à votre commande du {dates}, décochez cette distribution.",
				"Le producteur ne peut plus rien ajouter à vos commandes du {dates}, décochez ces distributions.",
				$cDistribution->count(),
				['dates' => implode(', ', $cDistribution->makeArray(fn(Distribution $eDistribution) => \util\DateUi::numeric($eDistribution['shopDate']['deliveryDate'], \util\DateUi::DATE)))]
			),

			'SubscriptionRequest::product.check', 'SubscriptionRequest::product.offered' => s("Choisissez un des produits proposés."),
			'SubscriptionRequest::distribution.check', 'SubscriptionRequest::distribution.open' => s("Choisissez une des distributions proposées."),
			'SubscriptionRequest::waiting' => s("Une demande est déjà en cours sur cette souscription."),
			'SubscriptionRequest::answered' => s("Cette demande a déjà reçu une réponse."),
			'SubscriptionRequest::idle' => s("Cet arrêt ne retire aujourd'hui aucune livraison, il n'y a rien à accepter ni à refuser."),
			'SubscriptionRequest::distribution.closed' => s("La dernière distribution de cette souscription est passée, le producteur ne livrerait le nouveau produit à aucune distribution."),
			'SubscriptionRequest::product.withdrawn' => s("Le contrat ne propose plus le produit demandé."),
			// La nouvelle formule prend les places de l'ancienne, encore signée à la signature
			// (`SubscriptionRequest::acceptSignFrom()`) : seules celles qu'elle ajoute se pèsent.
			'SubscriptionRequest::product.full' => fn(int $placesLeft, int $placesAdded) => ($placesLeft <= 0)
				? p("Le nouveau produit prend une place de plus, et ce contrat n'en a plus de libre.", "Le nouveau produit prend {value} places de plus, et ce contrat n'en a plus de libre.", $placesAdded)
				: p("Le nouveau produit prend {added} places de plus, et il n'en reste qu'une sur ce contrat.", "Le nouveau produit prend {added} places de plus, et il n'en reste que {value} sur ce contrat.", $placesLeft, ['added' => $placesAdded]),
			'SubscriptionRequest::removed' => s("Quelqu'un a retiré ce changement entre-temps, vous ne pouvez plus le signer."),
			'SubscriptionRequest::subscription.canceledSince' => s("La souscription que ce changement remplaçait est résiliée depuis, vous ne pouvez plus signer la nouvelle."),
			'SubscriptionRequest::distribution.over' => s("La dernière distribution de cette souscription est passée, il ne reste rien à annuler."),
			'SubscriptionRequest::subscription.canceled' => s("Cette souscription est déjà résiliée."),
			'SubscriptionRequest::refusedReason.check', 'SubscriptionRequest::refusedReason.missing' => s("Dites en quelques mots pourquoi vous refusez."),

			'Subscription::secondPickup.check' => s("Choisissez qui retire les produits."),

			'SubscriptionInvitation::email.check' => s("Indiquez l'adresse e-mail de la personne à inviter."),
			'SubscriptionInvitation::email.holder' => s("C'est l'adresse de votre compte. Indiquez celle de la personne avec qui vous partagez le contrat."),
			'SubscriptionInvitation::email.account' => s("Cette invitation vise une autre adresse que celle de votre compte."),
			'SubscriptionInvitation::pickup.check' => s("Choisissez qui retire les produits."),
			'SubscriptionInvitation::household.check' => s("Cette valeur n'est pas valide."),
			'SubscriptionInvitation::subscription.second' => s("Cette souscription a déjà un second adhérent."),
			'SubscriptionInvitation::subscription.running' => s("Une invitation attend déjà sa réponse sur cette souscription."),
			'SubscriptionInvitation::status.answered' => s("Cette invitation a déjà reçu sa réponse, son auteur l'a retirée, ou elle a expiré."),
			'SubscriptionInvitation::status.closed', 'SubscriptionInvitation::producer.retired', 'SubscriptionInvitation::subscription.stopped', 'SubscriptionInvitation::subscription.ended' => SubscriptionInvitationUi::getShareRefusalReason(substr($fqn, strlen('SubscriptionInvitation::')), $options['producer']).' '.s("Vous ne pouvez plus accepter cette invitation."),
			'SubscriptionInvitation::customer.membership' => s("Pour partager ce contrat, adhérez d'abord à l'AMAP."),
			'SubscriptionInvitation::customer.holder' => s("Vous êtes déjà titulaire de cette souscription."),
			'SubscriptionInvitation::customer.attached' => s("Votre fiche de l'AMAP est maintenant rattachée à un autre compte. Contactez le bureau de l'AMAP."),
			'SubscriptionInvitation::customer.member' => s("Votre adhésion est déjà en cours, acceptez l'invitation sans demander à adhérer."),
			'SubscriptionInvitation::customer.form' => s("Le bureau ne reçoit pas les demandes d'adhésion en ligne. Contactez-le pour adhérer, puis acceptez l'invitation."),

			'SubscriptionDistribution::distribution.check' => s("Choisissez la distribution manquée dans la liste."),
			'SubscriptionDistribution::distribution.selectable' => s("Cette distribution ne fait pas partie de ce contrat."),
			'SubscriptionDistribution::distribution.absentable' => s("Cette distribution n'accepte plus d'absence."),
			'SubscriptionDistribution::postponedTo.check' => s("Choisissez une distribution dans la liste, ou laissez le champ vide."),
			'SubscriptionDistribution::postponedTo.selectable' => s("Cette distribution ne fait pas partie de ce contrat."),
			'SubscriptionDistribution::postponedTo.missing' => s("Choisissez la date qui accueille le panier."),
			'SubscriptionDistribution::postponedTo.deducted' => s("Ce contrat ne reporte pas les paniers d'une absence, il les déduit de son montant."),
			'SubscriptionDistribution::postponedTo.host' => s("Vous ne pouvez reporter le panier qu'à une autre date à venir de cette souscription."),
			'SubscriptionDistribution::absent.exhausted' => \amap\SubscriptionDistributionUi::getExhausted($options[0], $options[1]),
			'SubscriptionDistribution::absent.hosted' => \amap\SubscriptionDistributionUi::getHosted($options[0]),
			'SubscriptionDistribution::absent.sales' => fn(\Collection $cSale) => \amap\AlertUi::getSalesByDate($cSale, p(
				"Régularisez-la d'abord pour poser l'absence.",
				"Régularisez-les d'abord pour poser l'absence.",
				$cSale->count()
			)),
			'SubscriptionDistribution::keep.sales' => fn(\Collection $cSale) => \amap\AlertUi::getSalesByDate($cSale, p(
				"Régularisez-la d'abord pour annuler l'absence.",
				"Régularisez-les d'abord pour annuler l'absence.",
				$cSale->count()
			)),
			'SubscriptionDistribution::absent.refused' => s("Cette date n'accepte plus d'absence. Rechargez la page pour voir son état."),
			'SubscriptionDistribution::keep.refused' => s("Vous ne pouvez plus annuler cette absence. Rechargez la page pour voir son état."),
			'SubscriptionDistribution::status.check' => s("Cet état n'est pas reconnu."),
			'SubscriptionDistribution::number.check' => s("Merci d'indiquer une quantité de {min} à {max}, ou de laisser le champ vide.", self::getRange(SubscriptionDistribution::model(), 'number', fn(float $value) => \util\TextUi::number($value, NULL))),
			'SubscriptionDistribution::collect.early' => s("Vous pourrez émarger cette livraison à partir du jour de sa distribution."),
			'SubscriptionDistribution::collect.refused' => s("Cette livraison n'est plus à émarger sur cette distribution. Rechargez la page pour voir son état."),
			'SubscriptionDistribution::collectCancel.refused' => s("Cette livraison n'est pas émargée. Rechargez la page pour voir son état."),
			'SubscriptionDistribution::method.manual' => s("Vous ne pouvez pas choisir ce mode de règlement ici."),
			'SubscriptionDistribution::pay.empty' => s("Il ne reste rien à régler pour cet adhérent. Rechargez la page pour voir son état."),
			'SubscriptionDistribution::pay.notOwed' => p(
				"La vente du {dates} n'a plus rien à régler, et ne compte pas ce règlement. Rechargez la page pour voir son état.",
				"Les ventes des {dates} n'ont plus rien à régler, et ne comptent pas ce règlement. Rechargez la page pour voir leur état.",
				$options['cSale']->count(),
				['dates' => self::getDeliveryDates($options['cSale'])]
			),
			'SubscriptionDistribution::pay.readerCheckoutSent' => p(
				"Le paiement de la vente du {dates} est en cours sur le TPE, et la vente ne compte pas ce règlement. Attendez qu'il aboutisse ou annulez l'envoi.",
				"Les paiements des ventes des {dates} sont en cours sur le TPE, et les ventes ne comptent pas ce règlement. Attendez qu'ils aboutissent ou annulez les envois.",
				$options['cSale']->count(),
				['dates' => self::getDeliveryDates($options['cSale'])]
			),
			'SubscriptionDistributionProduct::number.check' => s("Merci d'indiquer une quantité positive, ou de laisser la case vide."),
			'SubscriptionDistributionProduct::number.selectable' => s("Le producteur ne propose pas ce produit à cette date."),
			'SubscriptionDistributionProduct::number.priced' => s("Ce produit n'a pas de prix, vous ne pouvez pas le commander."),
			'SubscriptionDistributionProduct::number.unsubscribable' => s("Vous ne pouvez pas souscrire à ce contrat pour le moment, aucun de ses produits n'a un prix positif. Vous pouvez prévenir le producteur."),
			'SubscriptionDistributionProduct::number.negative' => s("Avec {product}, le total de cette date passerait sous zéro. Ajoutez un autre produit ou réduisez cette quantité.", ['product' => encode($options['product'])]),
			'SubscriptionDistributionProduct::number.vat' => s("Vous ne pouvez pas commander ce produit pour le moment."),
			'SubscriptionDistributionProduct::number.past' => s("Cette date est passée, sa commande ne peut plus changer."),
			'SubscriptionDistributionProduct::number.closed' => s("Le producteur n'accepte plus de changement sur cette date."),
			'SubscriptionDistributionProduct::number.ordersClosed' => s("Les commandes de cette date sont fermées, la quantité ne peut plus changer."),
			'SubscriptionDistributionProduct::number.subscriptions' => s("Cette commande est figée, seul le producteur peut la changer."),
			'SubscriptionDistributionProduct::number.postponed' => s("Le panier de cette date est reporté, aucune commande n'est possible."),
			// Le produit est nommé : sur le téléphone, la grille se lit date par date et la case ne dit
			// plus de quel produit elle est la quantité.
			'SubscriptionDistributionProduct::number.min' => s("Pour {product}, commandez au moins {value}, ou laissez la case vide.", ['product' => encode($options['product']), 'value' => \util\TextUi::number($options['bound'], NULL)]),
			'SubscriptionDistributionProduct::number.max' => s("Pour {product}, commandez au plus {value}.", ['product' => encode($options['product']), 'value' => \util\TextUi::number($options['bound'], NULL)]),

			default => NULL

		};

	}

	// Le cadriciel l'appelle par le nom de la classe, sans vérifier qu'elle existe : sans elle,
	// n'importe quelle page rend 500 sur un `?success=amap\…` forgé (`util\TextUi::success()`).
	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			// Le nom n'est posé que par « Ajouter et saisir le suivant », dont le panneau vidé ne dit plus qui vient d'être ajouté.
			'Customer::created' => isset($options['name']) ? s("{value} fait maintenant partie des adhérents.", encode($options['name'])) : s("Vous avez ajouté l'adhérent."),
			'Customer::updated' => s("Les coordonnées de l'adhérent sont enregistrées."),
			'Customer::retired' => s("Cet adhérent ne fait plus partie de l'AMAP."),
			'Customer::restored' => s("Cet adhérent fait de nouveau partie de l'AMAP."),
			'Customer::dutiesExempted' => s("Vous avez dispensé cet adhérent des permanences."),
			'Customer::dutiesUnexempted' => s("Vous avez retiré la dispense de cet adhérent."),
			'Customer::invitedCollection' => p("L'invitation est partie.", "Les {value} invitations sont parties.", $options['count']),
			'Customer::renewedCollection' => p("Vous avez renouvelé l'adhésion, sa cotisation reste à régler.", "Vous avez renouvelé les {value} adhésions, leurs cotisations restent à régler.", $options['count']),
			'Customer::membershipCreatedCollection' => self::getMembershipCreatedCollection($options),
			'Customer::retiredCollection' => self::getRetiredCollection($options),
			'Customer::restoredCanceled' => s("Cet adhérent fait de nouveau partie de l'AMAP. Ses souscriptions déjà résiliées le restent."),
			'CustomerLink::created' => p("Vous avez ajouté l'adhérent.", "Vous avez ajouté les {value} adhérents.", $options['count']),

			'Producer::updated' => s("La présentation de ce producteur est enregistrée."),
			'Producer::absenceUpdated' => s("Votre choix pour les absences est enregistré."),
			'Producer::emailUpdated' => s("Vos e-mails sont enregistrés."),
			'Producer::manageRequested' => s("Le producteur a reçu votre demande."),
			'Producer::manageGranted' => s("L'AMAP peut désormais gérer vos contrats en votre nom."),
			'Producer::manageRefused' => s("Vous avez refusé la demande de l'AMAP."),
			'Producer::manageRemoved' => s("L'AMAP ne gère plus vos contrats en votre nom."),
			'Producer::manageRemovedByAmap' => s("L'AMAP ne gère plus les contrats de ce producteur."),
			'Producer::manageReminded' => s("Le producteur a reçu la demande une nouvelle fois."),
			'Producer::manageCanceled' => s("Vous avez annulé la demande."),
			'Producer::archived' => s("Ce producteur ne fait plus partie de l'AMAP."),
			'Producer::left' => s("Votre structure a quitté cette AMAP."),
			'Producer::restored' => s("Ce producteur livre de nouveau l'AMAP."),
			'Producer::invitationPending' => s("L'invitation de l'AMAP reste en attente."),
			'Producer::holderUpdated' => s("Les distributions du producteur sont enregistrées."),
			'Producer::datesChosen' => s("Vos distributions sont enregistrées."),
			'Producer::credited' => s("Vous avez crédité la cagnotte."),
			'Producer::creditedCollection' => p("Vous avez crédité la cagnotte.", "Vous avez crédité les {value} cagnottes.", $options['count']),

			'SubscriptionPayment::paid' => s("Vous avez noté l'échéance réglée."),
			'SubscriptionPayment::paidSeveral' => s("Vous avez noté les échéances réglées."),
			'SubscriptionPayment::unpaid' => s("L'échéance est de nouveau à régler."),
			'SubscriptionPayment::checkReceived' => p("Vous avez noté le chèque reçu.", "Vous avez noté les {value} chèques reçus.", $options['count']),
			'SubscriptionPayment::checkUnreceived' => s("Le chèque est de nouveau à remettre."),
			'SubscriptionPayment::postponed' => s("Vous avez reporté l'échéance."),
			'SubscriptionPayment::unpostponed' => s("L'échéance est revenue à sa date."),
			'SubscriptionPayment::checksReminded' => ($options['reminded'] === 0) ?
				p("L'adhérent avait déjà reçu sa relance aujourd'hui.", "Les {value} adhérents avaient déjà reçu leur relance aujourd'hui.", $options['skipped']) :
				p("{value} adhérent a reçu sa relance.", "{value} adhérents ont reçu leur relance.", $options['reminded']).(
					($options['skipped'] > 0) ? ' '.p("{value} autre avait déjà reçu la sienne aujourd'hui.", "{value} autres avaient déjà reçu la leur aujourd'hui.", $options['skipped']) : ''
				),

			'Referent::created' => s("Cette personne est désormais référente de ce producteur."),
			'Referent::createdCollection' => s("Cette personne est désormais référente de ces producteurs."),
			'Referent::deleted' => s("Cette personne n'est plus référente de ce producteur."),
			'Referent::deletedCollection' => s("Cette personne n'est plus référente de ses producteurs."),

			'Configuration::updated' => s("Les paramètres du calendrier sont enregistrés."),
			'Configuration::pointDefaultUpdated' => s("Les distributions que vous ajouterez recevront ce point de retrait."),
			'Configuration::featureEnabled' => s("Vous avez allumé la fonctionnalité."),
			'Configuration::featureDisabled' => s("Vous avez éteint la fonctionnalité, ses données restent en place."),
			'Configuration::membershipUpdated' => s("Les paramètres de la cotisation sont enregistrés."),
			'Configuration::dutyListUpdated' => s("La liste des postes est enregistrée."),
			'Configuration::dutyListReported' => s("La liste des postes est enregistrée, et les distributions à venir portent maintenant ces postes."),
			'Configuration::dutySignupUpdated' => s("Les paramètres d'inscription sont enregistrés."),
			'Configuration::dutyEmailsUpdated' => s("Les envois automatiques sont enregistrés."),
			'Configuration::remindUpdated' => s("Les rappels aux adhérents sont enregistrés."),
			'Configuration::formAddressEnabled' => s("Le formulaire demande maintenant l'adresse postale."),
			'Configuration::formAddressDisabled' => s("Le formulaire ne demande plus l'adresse postale."),
			'Configuration::formHouseholdEnabled' => s("Le formulaire demande maintenant le nombre de personnes du ménage."),
			'Configuration::formHouseholdDisabled' => s("Le formulaire ne demande plus le nombre de personnes du ménage."),
			'Configuration::formCharterEnabled' => s("La charte est à accepter pour adhérer."),
			'Configuration::formCharterDisabled' => s("La charte n'est plus à accepter pour adhérer."),
			'Configuration::formEmailEnabled' => s("Le bureau reçoit un e-mail à chaque demande."),
			'Configuration::formEmailDisabled' => s("Le bureau ne reçoit plus d'e-mail pour les demandes."),
			'Configuration::formConfirmDaysUpdated' => s("La validité du lien de confirmation est enregistrée."),
			'Configuration::formWelcomeUpdated' => s("Le texte d'accueil est enregistré."),
			'Configuration::formCapacityUpdated' => s("Le nombre maximum d'adhérents est enregistré."),
			'Configuration::charterUpdated' => s("La charte est enregistrée."),
			'Configuration::charterFileUploaded' => s("Vous avez joint le PDF à la charte."),
			'Configuration::charterFileDeleted' => s("Vous avez retiré le PDF de la charte."),

			'Membership::created' => s("L'adhésion est enregistrée."),
			'Membership::createdPaid' => s("L'adhésion est enregistrée, et sa cotisation est payée."),
			'Membership::updated' => s("Vous avez modifié l'adhésion."),
			'Membership::deleted' => s("Vous avez supprimé l'adhésion."),
			'Membership::paidCollection' => p("Vous avez marqué la cotisation réglée.", "Vous avez marqué les {value} cotisations réglées.", $options['count']),
			'Membership::methodUpdatedCollection' => p("Vous avez changé le moyen de règlement de la cotisation.", "Vous avez changé le moyen de règlement des {value} cotisations.", $options['count']),

			'MembershipRequest::resent' => s("L'e-mail est reparti."),
			'MembershipRequest::created' => s("Votre demande est bien arrivée."),
			'MembershipRequest::accepted' => s("L'adhérent fait désormais partie de l'AMAP."),
			'MembershipRequest::refused' => s("Vous avez refusé la demande."),
			'MembershipRequest::acceptedCollection' => p("Vous avez accepté la demande.", "Vous avez accepté {value} demandes.", $options['count']),
			'MembershipRequest::refusedCollection' => p("Vous avez refusé la demande.", "Vous avez refusé {value} demandes.", $options['count']),

			'SubscriptionDistribution::absent' => s("Vous avez posé l'absence."),
			'SubscriptionDistribution::kept' => s("Vous avez annulé l'absence."),
			'SubscriptionDistribution::paid' => s("Le règlement est enregistré."),

			'Distribution::createdCollection' => DistributionUi::getCollectionMessage($options['added'], NULL, $options['notified']),
			'Distribution::salesCreated' => s("Les ventes de cette distribution sont prêtes."),
			'Distribution::updated' => s("La distribution est enregistrée."),
			'Distribution::holdersChosen' => s("Les producteurs de la date sont enregistrés."),
			'Distribution::movedNotified' => p("Vous avez déplacé la distribution, un e-mail est parti.", "Vous avez déplacé la distribution, {value} e-mails sont partis.", $options['count']),
			'Distribution::slotUpdatedCollection' => s("Le créneau est enregistré."),
			'Distribution::canceled' => s("Vous avez annulé la distribution."),
			'Distribution::canceledSeveral' => s("Vous avez annulé les distributions."),
			'Distribution::canceledCollection' => p("Vous avez annulé la distribution.", "Vous avez annulé les {value} distributions.", $options['count']),
			'Distribution::canceledNotified' => p("Vous avez annulé la distribution, un e-mail est parti.", "Vous avez annulé la distribution, {value} e-mails sont partis.", $options['sent']),
			'Distribution::canceledCollectionNotified' => p("Vous avez annulé les {distributions} distributions, un e-mail est parti.", "Vous avez annulé les {distributions} distributions, {value} e-mails sont partis.", $options['sent'], ['distributions' => $options['count']]),
			'DistributionHolder::canceled' => s("Vous avez annulé votre livraison, et les adhérents sont prévenus."),
			'DistributionHolder::postponed' => s("Vous avez reporté votre livraison, et les adhérents sont prévenus."),
			'DistributionHolder::postponedByAmap' => s("Vous avez reporté la livraison, et les adhérents et le producteur sont prévenus."),
			'Distribution::restoredCollection' => p("La distribution fait de nouveau partie du calendrier.", "Les {value} distributions font de nouveau partie du calendrier.", $options['count']),

			'DistributionContent::saved' => s("Le contenu est enregistré."),
			'DistributionHolder::contentQuantitiesUpdated' => s("Votre choix pour les quantités est enregistré."),

			'Duty::created' => s("Vous avez ajouté le poste à cette distribution."),
			'Duty::updated' => s("Le poste est enregistré."),
			'Duty::deleted' => s("Vous avez retiré le poste de cette distribution."),

			'Volunteer::created' => s("L'inscription est enregistrée."),
			'Volunteer::deleted' => s("Vous avez retiré l'inscription."),

			'Contract::created' => s("Vous avez créé le contrat."),
			'Contract::updated' => s("Les paramètres du contrat sont enregistrés."),
			'Contract::productsUpdated' => s("La liste des produits est enregistrée."),
			'Contract::productCreated' => s("Vous avez créé le produit et l'avez ajouté au contrat."),
			'Contract::productAdded' => s("Vous avez ajouté le produit au contrat."),
			'Contract::published' => s("Vous avez publié le contrat, les adhérents peuvent y souscrire."),
			'Contract::archived' => s("Ce contrat est archivé."),
			'Contract::archivedNotified' => s("Ce contrat est archivé et son producteur a reçu son bilan par e-mail."),
			'Contract::duplicated' => s("La copie est prête, en brouillon, avec ses produits."),
			'Contract::renewed' => p("{value} adhérent a reçu une invitation à re-souscrire.", "{value} adhérents ont reçu une invitation à re-souscrire.", $options['created']),
			'Contract::renewalsReminded' => p("{value} invitation a reçu sa relance.", "{value} invitations ont reçu leur relance.", $options['reminded']).(
				($options['skipped'] > 0) ? ' '.p("{value} autre avait déjà reçu sa relance aujourd'hui.", "{value} autres avaient déjà reçu leur relance aujourd'hui.", $options['skipped']) : ''
			),
			'Contract::deleted' => s("Vous avez supprimé le contrat."),

			'ContractProduct::updated' => s("Vous avez modifié le produit du contrat."),
			'ContractProduct::deleted' => s("Vous avez retiré le produit du contrat."),

			'ContractWaiting::created' => s("Votre inscription sur la liste d'attente est enregistrée."),
			'ContractWaiting::left' => s("Vous avez quitté la liste d'attente."),
			'ContractWaiting::offered' => s("Vous avez proposé la place."),
			'ContractWaiting::declined' => s("Vous ne prenez pas la place, et vous sortez de la liste d'attente."),

			'Subscription::created' => s("La souscription est enregistrée."),
			'Subscription::subscribed' => s("Votre inscription au contrat est enregistrée."),
			'Subscription::updated' => s("La souscription est enregistrée."),
			'Subscription::orderUpdated' => s("La commande est enregistrée."),
			'Subscription::signed' => s("La souscription est signée."),
			'Subscription::signCreated' => s("L'adhérent est inscrit, et sa souscription est signée."),
			'Subscription::continuationDeclined' => s("Votre réponse est enregistrée. Vous pouvez encore signer tant que les souscriptions sont ouvertes."),
			'Subscription::renewalReminded' => s("La relance de l'invitation est partie."),
			'Subscription::renewalDeclined' => s("Votre réponse est enregistrée. Vous pouvez encore signer tant que le contrat est ouvert aux souscriptions."),
			'Subscription::renewalDeclinedForOther' => s("La réponse de l'adhérent est enregistrée. Il peut encore signer tant que le contrat est ouvert aux souscriptions."),
			'Subscription::renewalReinvited' => s("L'invitation est repartie."),
			'Subscription::canceled' => s("La souscription est résiliée."),
			'Subscription::deleted' => s("Vous avez supprimé la souscription."),

			'SubscriptionRequest::created' => s("Le producteur a reçu votre demande."),
			'SubscriptionRequest::withdrawn' => s("Vous avez retiré votre demande."),
			'SubscriptionRequest::accepted' => s("Vous avez accepté la demande, l'adhérent reçoit sa nouvelle souscription à signer."),
			'SubscriptionRequest::refused' => s("Vous avez refusé la demande, et l'adhérent est prévenu."),
			'SubscriptionRequest::cancelAccepted' => s("Vous avez accepté l'annulation, la souscription est résiliée."),
			'SubscriptionRequest::cancelRefused' => s("Vous avez refusé l'annulation, la souscription continue."),
			'SubscriptionRequest::stopAccepted' => s("Vous avez accepté l'arrêt, la souscription est résiliée."),
			'SubscriptionRequest::stopRefused' => s("Vous avez refusé l'arrêt, et l'adhérent est prévenu."),
			'Subscription::shareLeft' => s("Vous avez quitté le partage."),

			'SubscriptionInvitation::created' => s("L'invitation est partie."),
			'SubscriptionInvitation::canceled' => s("Vous avez retiré l'invitation, vous pouvez en envoyer une autre."),
			'SubscriptionInvitation::accepted' => s("Vous partagez maintenant ce contrat, il est dans vos contrats."),
			'SubscriptionInvitation::declined' => s("Vous ne partagez pas ce contrat, et le titulaire le verra sur sa souscription."),

			default => NULL

		};

	}

	/**
	 * Publique et appelée par son nom complet depuis le `match` : `FailWatch::format()` lie chaque
	 * closure de message au FailWatch par `call()` (`framework/core/Fail.php:414`), où `self::`
	 * désignerait le FailWatch et où une méthode privée d'ici serait hors de portée.
	 */
	public static function getSalesByCustomer(\Collection $cSale): string {

		$sentences = self::getStateSentences($cSale, function(string $state, \Collection $cSaleState) {

			$values = [
				'baskets' => p(
					"La vente de {names}",
					"Les ventes de {names}",
					$cSaleState->count(),
					['names' => self::getCustomerNames($cSaleState)]
				)
			];

			return match($state) {
				'paid' => p("{baskets} est réglée.", "{baskets} sont réglées.", $cSaleState->count(), $values),
				'invoiced' => p("{baskets} est facturée.", "{baskets} sont facturées.", $cSaleState->count(), $values),
				'delivered' => p("{baskets} est livrée.", "{baskets} sont livrées.", $cSaleState->count(), $values),
				'closed' => p("{baskets} est clôturée.", "{baskets} sont clôturées.", $cSaleState->count(), $values),
				'draft' => p("{baskets} est en brouillon.", "{baskets} sont en brouillon.", $cSaleState->count(), $values),
				'locked' => p("{baskets} ne peut plus changer.", "{baskets} ne peuvent plus changer.", $cSaleState->count(), $values)
			};

		});

		$producers = [];

		foreach($cSale as $eSale) {
			$producers[$eSale['structure']['id']] = TRUE;
		}

		if(count($producers) === 1) {
			$sentences[] = p(
				"Son producteur doit d'abord le régulariser.",
				"Leur producteur doit d'abord les régulariser.",
				$cSale->count()
			);
		} else {
			$sentences[] = s("Leurs producteurs doivent d'abord les régulariser.");
		}

		return implode(' ', $sentences);

	}

	public static function getContractsLeft(\Collection $cContract, string $deliveryDate): string {

		$contracts = [];

		foreach($cContract as $eContract) {

			$values = [
				'name' => '<b>'.encode($eContract['name']).'</b>'
			];

			if($deliveryDate > $eContract['endAt']) {
				$contracts[] = s("du contrat {name}, qui finit le {date}", $values + ['date' => \util\DateUi::textual($eContract['endAt'], \util\DateUi::DATE)]);
			} else {
				$contracts[] = s("du contrat {name}, qui commence le {date}", $values + ['date' => \util\DateUi::textual($eContract['startAt'], \util\DateUi::DATE)]);
			}

		}

		return s("Au {date}, elle sortirait {contracts}.", [
			'date' => \util\DateUi::textual($deliveryDate, \util\DateUi::DATE),
			'contracts' => self::getList($contracts)
		]);

	}

	/**
	 * Les contrats triés du plus long délai au plus court (`ContractLib::getClosedByOpening()`) : le
	 * premier donne l'ouverture minimale.
	 */
	public static function getContractsClosed(\Collection $cContract, int $orderStartDays): string {

		$contracts = [];

		foreach($cContract as $eContract) {
			$contracts[] = p(
				"« {contract} » de {producer} (fermeture {value} jour avant la distribution)",
				"« {contract} » de {producer} (fermeture {value} jours avant la distribution)",
				$eContract['orderDelay'],
				[
					'contract' => encode($eContract['name']),
					'producer' => encode($eContract['producer']['producer']['name'])
				]
			);
		}

		$sentences = [
			p(
				"Avec cette ouverture, {contracts} ne prendrait plus aucune commande.",
				"Avec cette ouverture, {contracts} ne prendraient plus aucune commande.",
				$cContract->count(),
				['contracts' => self::getList($contracts)]
			),
			($cContract->count() === 1)
				? p(
					"Pour le garder tel quel, ouvrez les commandes au moins {value} jour avant la distribution.",
					"Pour le garder tel quel, ouvrez les commandes au moins {value} jours avant la distribution.",
					$cContract->first()['orderDelay'] + 1
				)
				: p(
					"Pour les garder tels quels, ouvrez les commandes au moins {value} jour avant la distribution.",
					"Pour les garder tels quels, ouvrez les commandes au moins {value} jours avant la distribution.",
					$cContract->first()['orderDelay'] + 1
				)
		];

		// Une ouverture le jour même ne laisse au contrat qu'un champ vide, une ouverture la veille ne lui
		// laisse que le jour même.
		$max = $orderStartDays - 1;

		if($max === 0) {
			$sentences[] = ($cContract->count() === 1)
				? s("Sinon, ramenez d'abord la fermeture des commandes de ce contrat à 0 jour, dans ses paramètres.")
				: s("Sinon, ramenez d'abord la fermeture des commandes de ces contrats à 0 jour, dans leurs paramètres.");
		} else if($max > 0) {
			$sentences[] = ($cContract->count() === 1)
				? p(
					"Sinon, ramenez d'abord la fermeture des commandes de ce contrat à {value} jour ou moins, dans ses paramètres.",
					"Sinon, ramenez d'abord la fermeture des commandes de ce contrat à {value} jours ou moins, dans ses paramètres.",
					$max
				)
				: p(
					"Sinon, ramenez d'abord la fermeture des commandes de ces contrats à {value} jour ou moins, dans leurs paramètres.",
					"Sinon, ramenez d'abord la fermeture des commandes de ces contrats à {value} jours ou moins, dans leurs paramètres.",
					$max
				);
		} else {
			$sentences[] = ($cContract->count() === 1)
				? s("Sinon, videz d'abord le champ de fermeture des commandes de ce contrat, dans ses paramètres.")
				: s("Sinon, videz d'abord le champ de fermeture des commandes de ces contrats, dans leurs paramètres.");
		}

		return implode(' ', $sentences);

	}

	/**
	 * `$closing` remplace la dernière phrase, qui dit quoi faire et dépend donc du geste refusé.
	 */
	public static function getSalesByDate(\Collection $cSale, ?string $closing = NULL): string {

		$sentences = self::getStateSentences($cSale, function(string $state, \Collection $cSaleState) {

			$values = [
				'sales' => p(
					"La vente du {dates}",
					"Les ventes des {dates}",
					$cSaleState->count(),
					['dates' => self::getDeliveryDates($cSaleState)]
				)
			];

			return match($state) {
				'paid' => p("{sales} est réglée.", "{sales} sont réglées.", $cSaleState->count(), $values),
				'invoiced' => p("{sales} est facturée.", "{sales} sont facturées.", $cSaleState->count(), $values),
				'delivered' => p("{sales} est livrée.", "{sales} sont livrées.", $cSaleState->count(), $values),
				'closed' => p("{sales} est clôturée.", "{sales} sont clôturées.", $cSaleState->count(), $values),
				'draft' => p("{sales} est en brouillon.", "{sales} sont en brouillon.", $cSaleState->count(), $values),
				'locked' => p("{sales} ne peut plus changer.", "{sales} ne peuvent plus changer.", $cSaleState->count(), $values)
			};

		});

		$sentences[] = $closing ?? p(
			"Régularisez-la d'abord, ou choisissez une dernière distribution qui la garde.",
			"Régularisez-les d'abord, ou choisissez une dernière distribution qui les garde.",
			$cSale->count()
		);

		return implode(' ', $sentences);

	}

	/**
	 * Les deux bornes qu'un refus du schéma dit, lues sur le modèle : un message qui n'en dirait
	 * qu'une laisserait l'autre se découvrir par un second refus, et une borne recopiée se
	 * périmerait au premier changement de colonne.
	 */
	private static function getRange(\ModuleModel $mModule, string $property, ?\Closure $format = NULL): array {

		[$min, $max] = $mModule->getPropertyRange($property);

		return [
			'min' => ($format === NULL) ? $min : $format($min),
			'max' => ($format === NULL) ? $max : $format($max)
		];

	}

	/**
	 * `$sentence` écrit la phrase d'un état : le producteur lit ses ventes, le bureau et l'adhérent
	 * lisent des paniers, et l'accord du participe suit le nom.
	 */
	private static function getStateSentences(\Collection $cSale, \Closure $sentence): array {

		$sentences = [];

		foreach(['paid', 'invoiced', 'delivered', 'closed', 'draft', 'locked'] as $state) {

			$cSaleState = $cSale->find(fn(\selling\Sale $eSale) => self::getState($eSale) === $state);

			if($cSaleState->empty()) {
				continue;
			}

			$sentences[] = $sentence($state, $cSaleState);

		}

		return $sentences;

	}

	private static function getState(\selling\Sale $eSale): string {

		if($eSale['preparationStatus'] === \selling\Sale::DRAFT) {
			return 'draft';
		} else if($eSale['closed']) {
			return 'closed';
		} else if($eSale['invoice']->notEmpty()) {
			return 'invoiced';
		} else if($eSale->hasSuccessfulPayment()) {
			return 'paid';
		} else if($eSale['preparationStatus'] === \selling\Sale::DELIVERED) {
			return 'delivered';
		} else {
			return 'locked';
		}

	}

	private static function getCustomerNames(\Collection $cSale): string {

		$names = [];

		foreach($cSale as $eSale) {
			$names[$eSale['customer']['id']] = '<b>'.encode($eSale['customer']->getName()).'</b>';
		}

		return self::getList(array_values($names));

	}

	private static function getDeliveryDates(\Collection $cSale): string {

		$dates = [];

		foreach($cSale as $eSale) {
			$dates[$eSale['deliveredAt']] = \util\DateUi::textual($eSale['deliveredAt'], \util\DateUi::DATE);
		}

		ksort($dates);

		return self::getList(array_values($dates));

	}

	private static function getMembershipCreatedCollection(array $options): string {

		if($options['paid']) {
			return p("L'adhésion est enregistrée, et sa cotisation est payée.", "Les {value} adhésions sont enregistrées, et leur cotisation est payée.", $options['count']);
		} else if($options['due']) {
			return p("L'adhésion est enregistrée, sa cotisation est à encaisser.", "Les {value} adhésions sont enregistrées, leur cotisation est à encaisser.", $options['count']);
		} else {
			return p("L'adhésion est enregistrée.", "Les {value} adhésions sont enregistrées.", $options['count']);
		}

	}

	/**
	 * La sortie de plusieurs adhérents (`customer:doRetireCollection`) : combien sont sortis, et qui reste,
	 * l'adhérent qui a pris un contrat depuis l'ouverture du panneau. Publique : quand personne n'est
	 * sorti, le panneau la reprend en information (`CustomerUi::retireCollectionNone()`).
	 */
	public static function getRetiredCollection(array $options): string {

		if($options['count'] === 0) {
			$h = s("Aucun adhérent n'est sorti de l'AMAP.");
		} else {
			$h = p("{value} adhérent ne fait plus partie de l'AMAP.", "{value} adhérents ne font plus partie de l'AMAP.", $options['count']);
		}

		if($options['stay'] !== []) {
			$h .= ' '.p("{list} reste dans l'AMAP, avec un contrat en cours.", "{list} restent dans l'AMAP, avec un contrat en cours.", count($options['stay']), ['list' => self::getList(array_map(encode(...), $options['stay']))]);
		}

		return $h;

	}

	// Publique : un message en closure s'exécute lié au FailWatch (`FailWatch::getMessage()`).
	public static function getList(array $values): string {

		if(count($values) === 1) {
			return $values[0];
		}

		$last = array_pop($values);

		return s("{list} et {last}", ['list' => implode(', ', $values), 'last' => $last]);

	}

}
?>
