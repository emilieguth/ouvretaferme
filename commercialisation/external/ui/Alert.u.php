<?php
namespace external;

class AlertUi {

	public static function getError(string $fqn, array $options): mixed {

		return match($fqn) {

			'File::size' => s("Un fichier dépasse 5 Mo."),
			'File::type' => s("Déposez des photos JPEG ou PNG, un PDF, ou une feuille de distribution AmapJ en .xls."),

			'Document::files.count' => s("Déposez une facture en PDF, une feuille AmapJ en .xls, ou un ticket en une à {value} photos.", ExternalSetting::FILES_MAX),
			'Document::files.size' => fn(string $size) => s("Les photos pèsent ensemble {value} Mo, au-delà de ce qu'un envoi peut porter. Retirez-en une, ou déposez le document en PDF.", $size),
			'Document::files.pdf' => s("Déposez un seul PDF, un seul fichier Excel, ou les photos d'un même ticket."),
			'Document::status' => s("Ce document n'est plus à importer."),
			'Document::proofContent' => s("Nous ne retrouvons plus les fichiers de ce justificatif. Importez la vente depuis son fichier d'origine."),
			'Document::unread' => s("Le total du document n'a pas été lu. Déposez-le de nouveau, avec une photo du bas du ticket pour un ticket."),
			'Document::unreadVat' => s("La TVA totale du document n'a pas été lue. Déposez-le de nouveau, avec une photo du bas du ticket pour un ticket."),
			'Document::reportImported' => s("Cette vente est déjà comptée dans un rapport Z importé, elle compterait deux fois."),
			'Document::reportDeduction' => s("Un ticket déjà importé ne se retire pas de ce rapport Z. Vérifiez la lecture du ticket et celle du rapport."),
			'Document::reportCovered' => s("Les tickets déjà importés couvrent tout ce rapport Z, il ne reste aucune vente à créer."),
			'Document::reportChanged' => s("Un ticket de la période de ce rapport Z vient d'être importé ou retiré. Rechargez la page avant d'importer."),
			'Document::weight' => fn(array $labels) => p("Le poids de l'article {labels} n'a pas été lu. Corrigez sa ligne avant d'importer.", "Le poids des articles {labels} n'a pas été lu. Corrigez leurs lignes avant d'importer.", count(array_unique($labels)), ['labels' => DocumentUi::getLabels($labels)]),
			'Document::controlAmount' => s("Le total des lignes ne correspond pas au total du document."),
			'Document::controlVat' => s("La TVA des lignes ne correspond pas à celle du document."),
			'Document::rate' => fn(int $lines) => p("La TVA lue sur une ligne ne correspond à aucun de vos taux. Vérifiez-la sur le document.", "La TVA de {value} lignes ne correspond à aucun de vos taux. Corrigez-les avant d'importer.", $lines),
			'Document::rateMissing' => fn(array $labels) => p("Le taux de TVA de l'article {labels} manque. Modifiez la ligne pour saisir sa TVA.", "Le taux de TVA des articles {labels} manque. Modifiez ces lignes pour saisir leur TVA.", count($labels), ['labels' => encode(implode(', ', $labels))]),
			'Document::empty' => s("Le document n'a aucune ligne à importer."),
			'Document::openOrder' => fn(int $lines) => p("Une ligne reste à associer à un produit.", "{value} lignes restent à associer à un produit.", $lines),
			'Document::quantityMissing' => fn(array $labels) => p("Indiquez la quantité de {labels}, ou supprimez la ligne.", "Indiquez la quantité de {labels}, ou supprimez ces lignes.", count(array_unique($labels)), ['labels' => DocumentUi::getLabels($labels)]),
			'Document::price' => fn(int $lines) => p("Indiquez un prix unitaire qui donne un montant à l'article de la vente.", "Indiquez un prix unitaire qui donne un montant aux {value} articles de la vente.", $lines),
			'Document::duplicateOrder' => fn(\selling\Sale $eSale) => s("La commande de {customer} livrée le {date} est déjà importée, dans la vente n°{number}. Ajoutez-y les produits depuis la vente.", [
				'number' => $eSale['document'],
				'customer' => encode($eSale['customer']->getName()),
				'date' => \util\DateUi::numeric($eSale['deliveredAt'], \util\DateUi::DATE)
			]),
			'Document::open' => fn(int $lines) => p("Une ligne reste à associer à un produit, ou à transformer en article sans référence de produit.", "{value} lignes restent à associer à un produit, ou à transformer en article sans référence de produit.", $lines),
			'Document::duplicate' => fn(\selling\Sale $eSale) => s("Ce document est déjà importé, dans la vente n°{number} à {customer} du {date}.", [
				'number' => $eSale['document'],
				'customer' => encode($eSale['customer']->getName()),
				'date' => \util\DateUi::numeric($eSale['deliveredAt'], \util\DateUi::DATE)
			]),
			'Document::duplicateProbable' => fn(\selling\Sale $eSale) => DocumentUi::getDuplicateProbable($eSale),
			'Document::shippingRates' => s("Les frais de livraison de ce document portent deux taux de TVA différents. Associez l'une de leurs lignes à un autre produit, ou faites-en un article sans référence de produit."),
			'Document::shippingNegative' => s("Les frais de livraison de ce document ont un montant négatif. Associez la ligne à un autre produit, ou faites-en un article sans référence de produit."),
			'Document::composition' => fn(array $labels) => p("Le produit composé {labels} n'a pas de composition à la date de vente. Ajoutez-lui une composition à cette date, ou changez la date de vente.", "Les produits composés {labels} n'ont pas de composition à la date de vente. Ajoutez-leur une composition à cette date, ou changez la date de vente.", count($labels), ['labels' => DocumentUi::getLabels($labels)]),
			'Document::unit' => fn(Line $eLine, \product\Product $eProduct) => LineUi::getIncompatible($eLine, $eProduct).' '.s("Associez-la à un autre produit, ou faites-en un article sans référence de produit."),
			'Document::seller' => s("Confirmez que cette facture a été émise par votre structure."),
			'Document::dateDeduced' => s("Confirmez la date de la commande."),
			'Document::date.check' => s("Choisissez la date de vente."),
			'Document::date.future' => s("La date de la vente ne peut pas être dans le futur."),
			'Document::customer' => s("Ce client n'existe plus ou a été fusionné avec un autre. Choisissez le client de la vente."),
			'Document::customer.check' => s("Choisissez le client de la vente."),
			'Document::customer.exempt' => s("Ce client est exonéré de TVA alors que le document en porte. Choisissez un autre client pour la vente."),
			'Document::paid.check' => s("Dites si la facture est déjà payée ou reste à régler."),
			'Document::pricing.check' => s("Choisissez les prix de la vente."),
			'Document::pricing.required' => s("Choisissez les prix de la vente."),
			'Document::sheetMembers' => fn(\selling\Sale $eSale) => s("Des adhérents de cette feuille ont déjà leur vente de ce jour, dont la vente n°{number} à {customer}. Choisissez une vente par adhérent pour importer les autres.", [
				'number' => $eSale['document'],
				'customer' => encode($eSale['customer']->getName()),
			]),
			'Document::sheetChanged' => s("Les articles de cette feuille ont été modifiés, et les ventes des adhérents ne reprennent pas ces modifications. Abandonnez la feuille et déposez-la de nouveau, ou choisissez une vente pour la feuille."),
			'Document::sheetNothing' => s("La vente de chaque adhérent de cette feuille est déjà importée, ou a été annulée."),
			'Document::payments' => fn(float $amount) => s("La somme des règlements doit être égale au total du document, {value}.", \util\TextUi::money($amount)),

			'SheetMapping::sales.check' => s("Choisissez les ventes à créer."),

			'Line::product.check' => s("Choisissez un produit actif de votre gamme."),
			'Line::product.unit' => s("Ce produit ne se vend pas dans l'unité de la ligne."),
			'Line::label.check' => s("Indiquez le libellé de la ligne."),
			'Line::number.check' => s("Le numéro sur la balance ne peut pas dépasser 20 caractères."),
			'Line::quantity.check' => s("Indiquez la quantité vendue."),
			'Line::quantity.required' => s("Indiquez la quantité vendue."),
			'Line::unit.check' => s("Choisissez une unité de votre gamme, ou aucune."),
			'Line::amountIncludingVat.check' => s("Indiquez le montant TTC de la ligne."),
			'Line::amountIncludingVat.required' => s("Indiquez le montant TTC de la ligne."),
			'Line::vatAmount.check' => s("Indiquez la TVA de la ligne, 0 s'il n'y en a pas."),
			'Line::vatAmount.required' => s("Indiquez la TVA de la ligne, 0 s'il n'y en a pas."),
			'Line::vatAmount.amount' => s("La TVA ne peut pas dépasser le montant de la ligne."),
			'Line::free.order' => s("Associez la ligne à un produit de votre gamme, car sans montant lu elle n'a pas de prix."),
			'Line::quantitySale.check' => s("Indiquez la quantité vendue."),
			'Line::quantitySale.required' => s("Indiquez la quantité vendue."),
			'Line::quantitySale.order' => s("La quantité vendue se saisit seulement sur une commande."),
			'Line::quantitySale.zero' => s("Supprimez l'article s'il n'est plus commandé."),
			'Line::unitPrice.check' => s("Indiquez un prix unitaire positif."),
			'Line::unitPrice.order' => s("Le prix unitaire se saisit seulement sur une commande."),

			default => NULL

		};

	}

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'Document::imported' => s("La vente a bien été importée du document."),
			'Document::importedSheet' => s("Les ventes des adhérents ont bien été importées de la feuille."),
			'Document::abandoned' => s("Le document a bien été abandonné."),
			'Line::deleted' => s("La ligne a bien été supprimée."),

			default => NULL

		};

	}

}
?>
