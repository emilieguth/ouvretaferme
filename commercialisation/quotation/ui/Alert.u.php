<?php
namespace quotation;

/**
 * Messages rendus après une action sur les relevés de prix.
 *
 * Le nom de cette classe est imposé par le framework — Instruction::success()
 * compose \<package>\AlertUi — elle échappe donc au suffixe Ai des fichiers que
 * je crée.
 */
class AlertUi {

	public static function getError(string $fqn): mixed {

		return match($fqn) {

			'Suggestion::consentRequired' => s("Les relevés de prix demandent d'accepter le partage de données anonymisées."),
			'Suggestion::postcodeRequired' => s("Le code postal est nécessaire pour situer vos prix par région."),
			'Suggestion::postcodeUnknown' => s("Vérifiez ce code postal, il ne correspond à aucun département français."),
			'Suggestion::siretRequired' => s("Le numéro SIRET est nécessaire pour accéder aux relevés de prix."),
			'Quotation::unit.check', 'Quotation::unit.community' => s("Une cotation de groupe se compte à la pièce, à la botte ou au kilo."),
			'Quotation::plant.check' => s("Cette espèce n'existe pas dans le catalogue."),
			'Tracking::productRequired' => s("Le suivi automatique a besoin d'au moins un produit rattaché à cette cotation pour savoir quel prix suivre."),
			'Product::product.check', 'Product::product.sellable' => s("Ce produit ne peut pas alimenter les relevés de prix : il doit être un produit actif de votre catalogue, ne pas être en achat-revente et ne pas être un produit principal à variantes."),
			'Product::plant.check' => fn(?string $product) => s("Ce produit est rangé sous l'espèce {value}, qui n'est pas celle de cette cotation.", '<u>'.encode($product ?? '').'</u>'),
			'Product::quotation.check', 'Product::quotation.active' => s("Cette cotation n'est plus proposée."),
			'Tracking::quotation.check', 'Tracking::quotation.active' => s("Cette cotation n'est plus proposée."),
			'Suggestion::quotation.check', 'Suggestion::quotation.active' => s("Cette cotation n'est plus proposée."),
			'Suggestion::type.check' => s("Ce circuit de vente n'existe pas."),
			'Configuration::quotationAlert.check' => s("Choisissez une fréquence d'envoi parmi celles proposées."),
			'Pause::quotation.check' => s("Cette cotation n'est plus proposée."),
			'CommunityQuotation::quotation.check', 'CommunityQuotation::quotation.active' => s("Cette cotation n'est pas proposée à votre réseau."),
			'CommunityQuotation::quotation.sector' => s("La filière de cette cotation est désactivée pour votre réseau."),
			'Collect::name.check' => s("Donnez un nom à cette collecte, les fermes le verront."),
			'Collect::description.check' => s("La description d'une collecte fait au plus {value} caractères.", Collect::model()->getPropertyRange('description')[1]),
			'Collect::endsAt.check' => s("Indiquez la date de fin de la collecte."),
			'Collect::endsAt.future' => s("Une collecte se termine au plus tôt demain."),
			'Collect::departments.check', 'Collect::departments.unknown' => s("Un des départements cochés n'existe pas."),
			'Collect::organic.check' => s("Choisissez les fermes que vise la collecte."),
			'Collect::scope' => s("Aucune ferme de ces sous-groupes ne partage ses prix avec le réseau, et une ferme sans compte ne peut pas faire partie d'un sous-groupe. Choisissez d'autres sous-groupes."),
			'Collect::scopeDepartments' => s("Aucune ferme de ces sous-groupes qui partage ses prix ne se trouve dans ces départements, et une ferme sans compte ne peut pas faire partie d'un sous-groupe. Choisissez d'autres sous-groupes ou d'autres départements."),
			'Collect::scopeOrganic' => s("Aucune ferme de ces sous-groupes qui partage ses prix n'est en agriculture biologique, et une ferme sans compte ne peut pas faire partie d'un sous-groupe. Choisissez d'autres sous-groupes ou un autre mode de production."),
			'Collect::scopeDepartmentsOrganic' => s("Aucune ferme de ces sous-groupes qui partage ses prix dans ces départements n'est en agriculture biologique, et une ferme sans compte ne peut pas faire partie d'un sous-groupe. Choisissez d'autres sous-groupes, d'autres départements ou un autre mode de production."),
			'Collect::sectors' => s("Cochez au moins une filière."),
			'Collect::requested' => s("La demande de prix de cette collecte est déjà partie."),
			'Collect::requestedNobody' => s("Aucune ferme de cette collecte n'a d'adresse où recevoir la demande. Invitez d'abord des fermes."),
			'Collect::closed' => s("Le relevé auquel ce lien vous invitait est terminé."),
			'Collect::outside.check', 'Collect::outside.required' => s("Choisissez d'inclure ou non les fermes de la mercuriale générale."),
			'Collect::word.check' => s("Le mot fait au plus {value} caractères.", Collect::model()->getPropertyRange('word')[1]),
			'Collect::minimum.check', 'Collect::minimum.required' => s("Le nombre de fermes requis doit être compris entre {min} et {max}.", ['min' => Collect::model()->getPropertyRange('minimum')[0], 'max' => Collect::model()->getPropertyRange('minimum')[1]]),
			'Collect::trimLow.check', 'Collect::trimLow.required' => s("La part écartée en bas doit être comprise entre {min} et {max} %.", ['min' => Collect::model()->getPropertyRange('trimLow')[0], 'max' => Collect::model()->getPropertyRange('trimLow')[1]]),
			'Collect::trimHigh.check', 'Collect::trimHigh.required' => s("La part écartée en haut doit être comprise entre {min} et {max} %.", ['min' => Collect::model()->getPropertyRange('trimHigh')[0], 'max' => Collect::model()->getPropertyRange('trimHigh')[1]]),
			'Collect::ratioHigh.check' => s("Le facteur au-dessus de la moyenne doit être compris entre {min} et {max}.", ['min' => \util\TextUi::number(Collect::model()->getPropertyRange('ratioHigh')[0]), 'max' => \util\TextUi::number(Collect::model()->getPropertyRange('ratioHigh')[1])]),
			'Collect::ratioLow.check' => s("Le facteur en dessous de la moyenne doit être compris entre {min} et {max}.", ['min' => \util\TextUi::number(Collect::model()->getPropertyRange('ratioLow')[0]), 'max' => \util\TextUi::number(Collect::model()->getPropertyRange('ratioLow')[1])]),
			'Collect::ratioHigh.paired', 'Collect::ratioLow.paired' => s("Les deux facteurs s'activent ensemble : renseignez-les tous les deux, ou décochez le filtre."),
			'Collect::downloadEmpty' => s("Aucun prix publié pour ce choix. Essayez une autre zone ou un autre circuit."),
			'Collect::rebuildLocked' => s("Le relevé est en train de partir aux fermes, ses réglages ne changent plus."),
			'Collect::rebuildSent' => s("Le relevé est déjà parti aux fermes, ses réglages ne changent plus."),
			'Collect::excludeLocked' => s("Le relevé est en train de partir aux fermes, ses fermes ne changent plus."),
			'Collect::excludeSent' => s("Le relevé est déjà parti aux fermes, ses fermes ne changent plus."),
			'Collect::excludedAlready' => s("Les fermes sélectionnées sont déjà exclues de cette collecte."),
			'CollectSection::section.check', 'CollectSection::section.owned' => s("Un des sous-groupes cochés n'existe pas dans votre réseau."),
			'CollectSector::sector.check', 'CollectSector::sector.owned' => s("Une des filières cochées n'est pas proposée à votre réseau."),
			'CommunityMail::reportSent' => s("Ce relevé est déjà parti à toutes les fermes."),
			'CommunityMail::reportLocked' => s("Ce relevé est en train de partir aux fermes, réactualisez la page d'ici quelques instants."),
			'CommunityMail::reportEmpty' => s("Ce relevé ne publie encore aucun prix, il n'y a rien à envoyer."),
			'CommunityMail::subject.empty' => s("Indiquez le titre de l'e-mail."),
			'CommunityMail::template.empty' => s("Écrivez le contenu de l'e-mail."),
			'Product::status.check' => s("Un rattachement s'accepte ou s'écarte, rien d'autre."),
			// Une closure et non une chaîne : le message nomme les deux unités, et
			// Fail::format() ne les passe qu'à une closure (`$message->call()`).
			'Product::unit.check' => fn(?string $product, ?string $quotation) => s(
				"Ce produit se vend {product} et cette cotation se compte {quotation} : les relevés de prix ne sait pas convertir l'un en l'autre, le rattachement n'alimenterait aucun prix.",
				['product' => $product ?? s("dans une unité inconnue"), 'quotation' => $quotation ?? '?']
			),
			'Contribute::sector.check' => s("Choisissez une filière pour commencer."),
			'Follow::sector.minimum' => s("Cochez au moins une production, les relevés de prix ne peuvent vous proposer que les prix de ce que vous produisez."),
			'Follow::sector.check', 'Follow::sector.exists', 'Follow::sector.available' => s("Cette filière ne vous est pas proposée."),
			'Sector::name.check' => s("Le nom d'une filière fait de {min} à {max} caractères.", ['min' => Sector::model()->getPropertyRange('name')[0], 'max' => Sector::model()->getPropertyRange('name')[1]]),
			'Sector::name.duplicate' => s("Votre groupe a déjà une filière de ce nom."),
			'Sector::deleteQuotations' => fn(int $quotations) => p("Cette filière porte encore une cotation : déplacez-la avant de la supprimer.", "Cette filière porte encore {value} cotations : déplacez-les avant de la supprimer.", $quotations),
			'CommunitySectorExclusion::sector.check', 'CommunitySectorExclusion::sector.shared' => s("Seule une filière de Ouvretaferme se désactive : les vôtres se suppriment."),
			'Quotation::sector.check', 'Quotation::sector.owned' => s("Cette filière n'est pas proposée à votre groupe."),
			'Quotation::name.check' => s("Le nom d'une cotation fait de {min} à {max} caractères.", ['min' => Quotation::model()->getPropertyRange('name')[0], 'max' => Quotation::model()->getPropertyRange('name')[1]]),
			'Quotation::name.duplicate' => s("Une autre cotation de votre groupe porte déjà ce nom, dans cette filière et cette unité. Changez le nom ou l'espèce."),
			'Quotation::name.duplicateInactive' => s("Votre groupe a retiré une cotation de ce nom et de cette espèce, dans cette filière et cette unité. Changez le nom ou l'espèce."),
			'Quotation::seasonMonths.check', 'Quotation::seasonMonths.cast', 'CommunityQuotation::seasonMonths.check', 'CommunityQuotation::seasonMonths.cast' => s("Choisissez les mois de la saison parmi les douze de l'année."),
			'Quotation::seasonMonths.empty', 'CommunityQuotation::seasonMonths.empty' => s("Cochez au moins un mois de saison."),
			'CommunityQuotation::seasonMonths.general' => s("Vous ne réglez ici que la saison d'une cotation de la mercuriale générale."),
			'Contribute::prices.minimum' => s("Renseignez au moins {value} prix pour continuer : en dessous, votre contribution n'alimenterait presque rien.", QuotationSetting::MINIMUM_PRICES),
			'Response::prices.minimum' => fn(int $minimum) => p("Renseignez au moins un prix pour continuer.", "Renseignez au moins {value} prix pour continuer.", $minimum),
			'Response::prices.minimumOrEmpty' => fn(int $minimum) => p("Renseignez au moins un prix, ou videz toute la grille pour retirer vos prix des relevés.", "Renseignez au moins {value} prix, ou videz toute la grille pour retirer vos prix des relevés.", $minimum),
			'Response::name.check' => s("Le nom de votre ferme fait de {min} à {max} caractères.", ['min' => Response::model()->getPropertyRange('name')[0], 'max' => Response::model()->getPropertyRange('name')[1]]),
			'Response::email.check' => s("Indiquez une adresse e-mail valide."),
			'Response::legalPostcode.check' => s("Indiquez le code postal de votre ferme."),
			'Response::consent.accepted' => s("Merci d'accepter que vos prix entrent dans les relevés de prix du réseau."),
			'Response::organic.check' => s("Indiquez si vous êtes en agriculture biologique : les prix bio et conventionnels sont relevés séparément."),
			'Suggestion::prices.minimum' => s("Renseignez au moins {value} prix : les relevés de prix sont un échange, et en dessous ils n'ont presque rien à vous rendre.", QuotationSetting::MINIMUM_PRICES),
			// Les deux bornes dans le message : le refus vient d'un prix nul comme d'un
			// prix invraisemblable, et « ce prix n'est pas valide » seul laisserait
			// chercher lequel des deux est en cause. Le produit aussi : le tunnel public
			// construit le prix par build() et non buildIndex(), son refus ne nomme pas de
			// champ et tombe dans le bandeau, loin de sa ligne. Chaque appelant pose donc la
			// cotation sur l'élément avant de construire le prix.
			'Suggestion::price.check' => fn(Suggestion $eSuggestion) => s("Le prix saisi pour {product} n'est pas valide. Indiquez un montant entre {min} et {max}, ou laissez la case vide si vous ne vendez pas ce produit.", [
				'product' => encode($eSuggestion['quotation']['name']),
				'min' => \util\TextUi::money(QuotationSetting::MIN_PRICE, precision: 2),
				'max' => \util\TextUi::money(QuotationSetting::MAX_PRICE, precision: 0),
			]),
			'Contribute::siret.empty' => s("Un numéro SIRET à 14 chiffres est nécessaire pour renseigner vos prix."),
			'Contribute::legalCountry.covered' => s("Les relevés de prix ne couvrent pas ce pays."),
			'Contribute::legalPostcode.unknown' => s("Vérifiez ce code postal, il ne correspond à aucun département français."),
			'Contribute::consent.accepted' => s("Les relevés de prix demandent d'accepter le partage de données anonymisées."),
			'Contribute::organic.check' => s("Indiquez si vous êtes en agriculture biologique : les prix bio et conventionnels sont relevés séparément."),
			'Invitation::email.check' => fn(Invitation $eInvitation, ?string $email) => ($email === NULL) ? s("Cette adresse e-mail n'est pas valide.") : s("L'adresse {value} n'est pas valide.", encode($email)),
			'Invitation::email.duplicate' => fn(string $date, string $email) => s("Vous avez déjà invité {email} le {date}.", ['email' => encode($email), 'date' => \util\DateUi::numeric($date, \util\DateUi::DATE)]),
			'Invitation::email.attached' => fn(string $farm, \structure\Structure $eStructureCommunity, string $email) => s("{farm} est déjà rattachée à {your} avec l'adresse {email}.", ['farm' => encode($farm), 'your' => \structure\StructureUi::getText($eStructureCommunity, 'your'), 'email' => encode($email)]),
			'Invitation::emails.empty' => s("Indiquez au moins une adresse e-mail."),
			'Invitation::emails.limit' => s("Vous pouvez inviter {value} fermes à la fois, envoyez les suivantes dans un second temps.", QuotationSetting::INVITATION_COMMUNITY),

			default => NULL

		};

	}

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'Suggestion::updated' => s("Vos prix ont bien été enregistrés !"),
			'Suggestion::identityUpdated' => s("Merci, vos informations sont bien enregistrées !"),
			'Suggestion::sectorsUpdated' => s("Vos filières ont bien été enregistrées !"),
			'Suggestion::contributionUpdated' => s("Nous avons bien enregistré à qui vos prix sont transmis."),
			'Product::attached' => s("Vos produits ont bien été rattachés !"),
			'Community::updated' => s("Les réglages des relevés de prix du groupe sont enregistrés."),
			'Community::quotationCreated' => s("La cotation a bien été ajoutée à vos relevés de prix."),
			'Community::quotationDeleted' => s("La cotation ne sera plus proposée aux fermes du groupe."),
			'Quotation::updated' => s("La cotation a bien été modifiée."),
			'CommunityQuotation::seasonUpdated' => s("La saison de la cotation a bien été modifiée pour votre réseau."),
			'CommunityQuotation::seasonUpdatedCollection' => s("La saison des cotations a été modifiée."),
			'Community::quotationDeletedCollection' => p("Une cotation de votre réseau a été supprimée.", "{value} cotations de votre réseau ont été supprimées.", $options['count']),
			'Community::reminded' => s("Les fermes sans réponse ont reçu un message leur demandant leurs prix."),
			'CommunityMail::tested' => s("L'e-mail de test est parti à {value}.", encode($options['email'])),
			'CommunityMail::messageSent' => p("L'e-mail est parti à une ferme.", "L'e-mail est parti à {value} fermes.", $options['count']),
			'Invitation::sentCommunity' => p("L'invitation a bien été envoyée !", "Les {value} invitations ont bien été envoyées !", $options['count']),
			'Collect::opened' => s("La collecte est ouverte."),
			'Collect::requested' => s("Les fermes du réseau ont reçu la demande de prix."),
			'Collect::updated' => s("La collecte est modifiée."),
			'Collect::closed' => s("La collecte est terminée."),
			'Collect::deleted' => s("La collecte est supprimée."),
			'Collect::wordUpdated' => s("Le mot du réseau est enregistré."),
			'Collect::reportSent' => s("Le relevé est parti aux fermes."),
			'Collect::rebuilt' => s("Le relevé est reconstruit avec ces réglages."),
			'Collect::excluded' => s("Les fermes sélectionnées ne comptent plus dans les relevés de cette collecte."),
			'Collect::settingsUpdated' => s("Les réglages sont enregistrés, le relevé sera construit avec eux."),
			'Community::responseDeleted' => s("Cette réponse ne compte plus dans vos relevés, et ses prix sont effacés."),
			'Sector::created' => s("La filière a bien été ajoutée."),
			'Sector::deleted' => s("La filière ne sera plus proposée aux fermes du groupe."),
			'Sector::disabled' => s("La filière est désactivée pour votre groupe."),
			'Sector::enabled' => s("La filière est de nouveau proposée à votre groupe."),

			default => NULL

		};

	}

}
?>
