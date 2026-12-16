<?php
namespace payment;

/**
 * Les pages Stripe et SumUp des réglages de commercialisation, une par prestataire, chacune avec son entrée dans les
 * réglages (décidé le 2026-11-16, à la place de la page « Paiement par carte » à deux onglets).
 */
class CardUi {

	public function getTitle(\structure\Structure $eStructure, string $partner, string $tools = ''): string {

		return \main\DesignUi::getPageHeader(
			self::getPartnerName($partner),
			back: \structure\StructureUi::urlSettingsCommercialisation($eStructure),
			tools: $tools
		);

	}

	// Un réseau relie Stripe depuis ses formations, seules à encaisser chez lui
	public function getCommunityTitle(\structure\Structure $eStructure): string {

		return \main\DesignUi::getPageHeader(
			self::getPartnerName(Configuration::STRIPE),
			back: '/groupe/'.$eStructure['id'].'/formations',
			backLabel: s("Formations")
		);

	}

	public static function getPartnerName(string $partner): string {

		return match($partner) {
			Configuration::STRIPE => \Asset::icon('stripe').' '.s("Stripe"),
			Configuration::SUMUP => PartnerUi::getLogo(Link::SUMUP).' '.s("SumUp"),
		};

	}

	/**
	 * La ligne « Moyen de paiement en ligne par défaut » d'un onglet, dans le `dl` de ses caractéristiques. Un
	 * prestataire qui ne peut pas encaisser garde la ligne, verrouillée sur « Non », avec sa raison, et le seul
	 * prestataire relié qui encaisse la garde verrouillée sur « Oui », sans texte (recettes du 11/10/2026). Passer à « Non »
	 * celui qui encaisse coupe la carte des boutiques (planche B2, C), et passer l'autre à « Oui » le remplace : les
	 * deux se confirment, puisque des clients perdent ou changent de moyen de paiement. `$locked` verrouille la ligne
	 * sans raison écrite dessous, quand l'onglet la dit déjà plus haut.
	 */
	public function getCardPartner(\structure\Structure $eStructure, string $partner, ?string $cardPartner, ?string $lockReason, bool $locked = FALSE): string {

		$eStructure->expects(['hasCardPartnerChoice']);

		$isCardPartner = ($cardPartner === $partner);
		$isLocked = ($locked or $lockReason !== NULL or $eStructure['hasCardPartnerChoice'] === FALSE);

		$attributes = [
			'data-ajax' => '/payment/card:doUpdateCardPartner',
			'post-structure' => $eStructure['id'],
			'post-partner' => $partner,
			'post-card-partner' => $isCardPartner ? Configuration::NONE : $partner,
		];

		if($isLocked) {
			$attributes['disabled'] = TRUE;
		} else if($isCardPartner) {
			$attributes['data-confirm'] = s("Ce choix désactivera {partner} sur les paiements en ligne de vos boutiques, et plus personne ne pourra y payer par carte. Voulez-vous confirmer ?", ['partner' => ConfigurationUi::p('cardPartner')->values[$partner]]);
		} else if($cardPartner !== NULL) {
			$attributes['data-confirm'] = s("Ce choix désactivera {partner} sur les paiements en ligne de vos boutiques. Voulez-vous confirmer ?", ['partner' => ConfigurationUi::p('cardPartner')->values[$cardPartner]]);
		}

		// Le libellé se centre sur l'interrupteur, et reste en tête de la ligne quand la raison du verrou s'écrit dessous
		$h = '<dt'.($lockReason === NULL ? ' style="align-self: center"' : '').'>'.ConfigurationUi::p('cardPartner')->label.'</dt>';
		$h .= '<dd>';
			$h .= \util\TextUi::switch($attributes, $isCardPartner, textOn: s("Oui"), textOff: s("Non"));
			if($lockReason !== NULL) {
				$h .= \util\FormUi::info($lockReason);
			}
		$h .= '</dd>';

		return $h;

	}

}
?>
