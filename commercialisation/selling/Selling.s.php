<?php
namespace selling;

class SellingSetting extends \Settings {

	const CUSTOMER = 'C';
	const ORDER_FORM = 'DE';
	const DELIVERY_NOTE = 'BL';
	const INVOICE = 'FA';

	// Factures dans un même .zip de PDF. 100 factures font 8 Mo, rendus en 0,7 à 1,3 s (mesuré en dev le 2026-11-29)
	const INVOICE_DOWNLOAD = 100;

	// Adresses par champ d'envoi des documents d'un client (décidé le 2026-11-12) : chacune reçoit son message au
	// nom de la structure, et une clé d'API peut créer le client puis déclencher l'envoi
	const CUSTOMER_DOCUMENT_EMAILS = 5;

	const EXAMPLE_SALE_PRO = 1736;
	const EXAMPLE_SALE_PRIVATE = 3133;

	const SALE_INVOICE_STATUS = [Sale::DELIVERED];
	// Une vente payée en entier se facture avant sa livraison (décidé le 2026-12-09)
	const SALE_INVOICE_PAID_STATUS = [Sale::CONFIRMED, Sale::PREPARED];
	const SALE_DEPOSIT_STATUS = [Sale::CONFIRMED, Sale::PREPARED];

	// L'émission par une plateforme agréée devient obligatoire aux micro-entreprises et aux PME au
	// 1er septembre 2027 (article 26 de la loi n° 2022-1157, III, A, LEGIARTI000053546715).
	const ELECTRONIC_ADDRESS_MANDATORY = '2027-09-01';

	const COMPOSITION_LOCKED = 30; // Nombre de jours qui permet de créer, modifier ou supprimer une composition dans le passé
	const COMPOSITION_GAUGE_SCALE = 1.5;
	const COMPOSITION_RETURNS = 5;

	const SOLD_DAYS = [15, 30, 60];

	// Les jours que couvre au plus le cumul des ventes par produit (`AnalyzeLib::getProductsBetween()`), bornes comprises : une
	// année entière, comme l'onglet Produits de l'analyse. Sur 366 jours, la requête du cumul lit l'index
	// sellingItem_index_10 seul et prend de 0,11 à 0,23 s sur la structure de la base de dev qui compte le plus
	// d'articles, 81 087 (EXPLAIN et durée par mysql, mesuré en dev le 2026-12-12)
	const PRODUCTS_PERIOD_MAX = 366;

	// Les pas du même cumul découpé dans le temps, ceux d'une série du bilan d'une formation (`\learning\UsageLib::STEPS`)
	const PRODUCTS_STEPS = [\learning\UsageLib::MONTH, \learning\UsageLib::WEEK];

	/**
	 * Les lignes que rend au plus ce cumul découpé par pas : une par produit, unité et pas. Sur 366 jours, une espèce par
	 * semaine en rend 373 au plus dans toute la base de dev, et toute la structure par mois reste sous la borne pour
	 * 1 285 des 1 322 structures qui ont vendu ; la structure qui en rend le plus en donne 1 902 par mois et 4 956 par
	 * semaine (mesuré par mysql, en dev le 2026-12-13). Une propriété et non la seule constante : un test la baisse pour
	 * éprouver le refus sur quelques lignes.
	 */
	public static int $productsStepLines = 500;

	// La pièce jointe d'une campagne (décidé le 2026-10-18) : un fichier de 5 Mo part chez chaque destinataire
	const CAMPAIGN_ATTACHMENT_SIZE = 5; // En Mo
	const CAMPAIGN_ATTACHMENT_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

	// Plafonds de la caisse hors ligne (décidé le 2026-10-14). Aucun des 8 534 marchés de la copie de production
	// n'a eu plus de 5 vendeurs, et le plus chargé compte 281 ventes : un appareil qui rend toute sa journée après
	// la clôture passe en entier
	const MARKET_DEVICE_OPEN = 10; // Services ouverts en même temps sur un marché
	const MARKET_DEVICE_CREATED = 30; // Services pris en tout sur un marché
	const MARKET_DEVICE_SET_ASIDE_BY_DEVICE = 500; // Envois mis de côté par service
	const MARKET_DEVICE_SET_ASIDE_BY_MARKET = 2000; // Envois mis de côté par marché
	const MARKET_DEVICE_SET_ASIDE_DECLARED = 20; // Ventes déclarées sans sceau en attente, par personne et par marché
	const MARKET_DEVICE_DRAFTS = 50; // Ventes en cours partagées par un poste de caisse (lot R17)

	// Le silence d'un poste de caisse qui partage ses ventes en cours toutes les 15 secondes, en secondes, au-delà duquel
	// ses ventes se lisent « sans réseau » et qu'on ne lui transfère plus de vente (lots R17 et R18, F1 et E1)
	const MARKET_DEVICE_SILENCE = 60;

	// Les Réglages de la caisse montrent les postes fermés ou perdus de cette période, et les premiers seulement
	// tant que la personne ne demande pas les autres (décidé le 2026-10-16, planche L2c-écran)
	const MARKET_DEVICE_ENDED_DAYS = 30;
	const MARKET_DEVICE_ENDED_FIRST = 3;

	// Sous ce nombre de ventes, la liste des caisses rappelle qu'une vente ne se supprime pas librement (`SaleUi::getWarning()`)
	const WARNING_SALES = 5;

	// Les jours passés où une commande confirmée ou préparée compte en retard de livraison. Au-delà, une commande jamais
	// marquée livrée est un oubli de saisie plus qu'une livraison à faire : sur trente jours, 456 des 972 structures qui
	// vendent en portaient, et 69 plus de vingt (mesuré le 2026-10-19 sur une base de dev figée au 2026-10-14, L67 du
	// chantier dashboard)
	const LATE_DELIVERY_DAYS = 7;

	// Les deux vues de « Produits les plus vendus » sur l'accueil (L147 du chantier dashboard), par produit d'abord,
	// que le menu du bloc rappelle en `?focus=`.
	const DASHBOARD_TOP_PRODUCT = 'product';
	const DASHBOARD_TOP_PLANT = 'plant';

	// La coupure globale de la caisse sur l'appareil (chantier caisse, lot L3d). Chaque marché la choisit par son
	// premier geste (`Sale::acceptMarketDeviceSession()`) ; FALSE la retire partout, service worker compris, dont la
	// requête ne porte aucune structure
	const IS_MARKET_DEVICE_ACTIVE = TRUE;

	private static bool $marketDeviceActive = self::IS_MARKET_DEVICE_ACTIVE;

	public static function isMarketDeviceActive(): bool {
		return self::$marketDeviceActive;
	}

	/**
	 * Seuls les tests la posent, pour éprouver ce qui reste ouvert aux postes pris avant la coupure : le produit ne la
	 * change que par la constante (décidé le 2026-11-16).
	 */
	public static function setMarketDeviceActive(bool $active): void {
		self::$marketDeviceActive = $active;
	}

	// Plafonds d'une vente envoyée entière par un appareil (décidé le 2026-10-14). La plus longue vente de caisse de
	// la copie de production compte 40 articles, la plus partagée 3 règlements
	const MARKET_SALE_ITEMS = 100; // Articles par vente
	const MARKET_SALE_PAYMENTS = 10; // Règlements par vente

	// Morte : la clé des routes ->remote() vit dans Lime::setRemoteKey(). Gardée tant que les
	// fichiers secret.c.php, qui ne sont pas versionnés, la posent encore.
	public static $remoteKey;
}

?>
