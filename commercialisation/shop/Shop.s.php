<?php
namespace shop;

class ShopSetting extends \Settings {

	public static string $domain = '';

	/**
	 * Thème par défaut d'une boutique — le thème historique, « Classique ».
	 *
	 * L'identifiant sert de valeur par défaut à la colonne customDesign ; le fqn
	 * sert à retrouver la feuille de style quand le thème d'une boutique n'a pas
	 * pu être résolu, la feuille s'appelant design-<fqn>.css. Les deux désignent
	 * la même ligne de la table des thèmes.
	 */
	const DESIGN_DEFAULT_ID = 1;
	const DESIGN_DEFAULT_FQN = 'classique';

	/**
	 * Combien de jours vit le code d'invitation d'une boutique collective.
	 *
	 * Le code circule hors de l'application, par mail ou par message, et les
	 * producteurs le saisissent quand ils s'y mettent. Une durée trop courte le
	 * tue avant qu'ils aient agi : avec 7 jours, 59 des 60 boutiques collectives
	 * qui avaient un code en portaient un mort (mesuré le 23/08/2026).
	 */

	/**
	 * À partir de combien de produits une boutique affiche son menu.
	 *
	 * Ce n'est plus un réglage : en dessous du seuil le catalogue du jour tient
	 * sous les yeux et un menu n'aide personne, au-dessus il devient nécessaire.
	 * La structure n'a donc rien à décider, la boutique s'ajuste à ce qu'elle
	 * met en vente ce jour-là.
	 */
	const MENU_MIN_PRODUCTS = 10;

	/**
	 * Combien de producteurs une boutique collective et une AMAP accueillent au plus.
	 *
	 * La page publique d'une boutique lit le catalogue de chaque producteur dans la base de sa structure : le
	 * plafond borne ce qu'un affichage ouvre (décidé le 2026-11-08). La boutique collective la plus fournie en
	 * comptait 11 ce jour-là sur la copie de dev. L'AMAP le lit aussi : ses producteurs entrent sur sa boutique.
	 */
	const PRODUCERS_MAX = 20;

	/**
	 * La couleur contrastante d'une boutique qui n'en a jamais choisi.
	 *
	 * C'est celle que la feuille de style de l'application donne à --secondary :
	 * la boutique s'affichait déjà ainsi, la valeur n'était simplement écrite
	 * nulle part.
	 */
	const COLOR_DEFAULT = '#3b4790';

	const BACKGROUND_DEFAULT = '#f0f2f4';

	/**
	 * La carte bancaire d'une boutique collective, encaissée par chaque producteur sur son propre compte Stripe, s'ouvre
	 * d'abord à quelques organisatrices pilotes. La liste se lit sur la structure qui tient la boutique : c'est elle qui
	 * active la carte.
	 */
	const IS_SHARED_CARD_ACTIVE = FALSE;

	// Une organisatrice pilote voit l'écran annoncer la carte à ses clients : aucune ne s'ouvre en production avant le
	// paiement du client (lot L3). En dev, l'organisatrice d'une boutique collective, que reprend le décor de recette.
	#[\ClosedSource]
	const SHARED_CARD_PILOTS_DEV = [];

	const SHARED_CARD_PILOTS = (LIME_ENV === ENV_DEV) ? self::SHARED_CARD_PILOTS_DEV : [];

	/**
	 * ⚠️ Une closure et non une constante : une constante se définit une fois par processus, et seule une closure laisse
	 * un test éprouver une organisatrice hors de la liste, comme la production les sert presque toutes.
	 */
	public static \Closure $sharedCard;

	public static function isSharedCardActive(\structure\Structure $eStructure): bool {
		return (self::$sharedCard)($eStructure);
	}

}

ShopSetting::$domain = 'boutique.'.\Lime::getDomain();

ShopSetting::$sharedCard = fn(\structure\Structure $eStructure): bool => (
	ShopSetting::IS_SHARED_CARD_ACTIVE or
	in_array($eStructure['id'], ShopSetting::SHARED_CARD_PILOTS, TRUE)
);

?>
