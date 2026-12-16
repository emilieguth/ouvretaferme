<?php
namespace shop;

/**
 * Ce que le package `shop` apporte au centre de notifications, hors affichage : les types qu'il
 * émet, ce que chacun suppose, et ce qu'une occurrence désigne.
 *
 * Le moteur (`base/notification`) ne connaît aucun type. Il balaie les packages et demande à la
 * paire `NotificationLib` + `NotificationUi` de chacun tout ce qui est propre à ses types, comme
 * `Fail::format()` va chercher le message d'un fail dans le `AlertUi` du package qui l'a levé
 * (`framework/core/Fail.php`). Le contrat de la paire est écrit dans `base/notification/CLAUDE.md`
 * et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 *
 * ⚠️ Le nom de cette classe est fixe, parce que c'est lui que la convention résout depuis le segment
 * qui précède le premier tiret du type (`shop-sale` → `shop`) : elle ne porte donc pas le suffixe
 * `Ai` des fichiers écrits par une IA, exception au `CLAUDE.md` décidée le 2026-09-20
 * (« Sans suffixe, commentaires Ai »), qui laisse le fichier au régime de commentaires des fichiers
 * Ai.
 */
class NotificationLib {

	/**
	 * Une commande de boutique reçue par la structure.
	 *
	 * `reference` porte la vente, `group` le créneau de livraison : deux commandes du même jour pour
	 * le même créneau se regroupent en une ligne (D7-B).
	 */
	const string SALE = 'shop-sale';

	/**
	 * Une commande modifiée, puis annulée, par le client. Mêmes `reference` et `group` qu'une commande
	 * reçue : les trois suivent les e-mails que la structure reçoit déjà (`ShopObserverLib`), et
	 * partagent donc leur relecture.
	 *
	 * Une modification se notifie à chaque fois (`once` à FALSE), une annulation une seule. ⚠️ Deux
	 * modifications posées avant que la file ne passe n'en font qu'une : la file tient une tâche par
	 * objet (`queue\Task`, unique sur la structure, l'action et l'objet), et la seconde ravive la
	 * première au lieu de s'y ajouter.
	 */
	const string SALE_UPDATED = 'shop-sale-updated';
	const string SALE_CANCELED = 'shop-sale-canceled';

	/**
	 * La fin des commandes d'un créneau de livraison, `reference` portant le créneau. Chaque
	 * structure qui vend sur ce créneau reçoit la sienne : tout le créneau pour celle qui tient la
	 * boutique, ses seules commandes pour un producteur d'une boutique collective.
	 */
	const string DATE_END = 'shop-date-end';

	/**
	 * Une structure qui rejoint une boutique collective, `reference` portant la participation
	 * (`Share`). Seule la structure qui tient la boutique la reçoit.
	 */
	const string SHARE = 'shop-share';

	/**
	 * Les valeurs du réglage d'une commande, au-delà d'OFF : toutes, celles des particuliers ou celles
	 * des professionnels, lues sur `selling\Sale.type`.
	 */
	const string ALL = 'all';
	const string PRIVATE = 'private';
	const string PRO = 'pro';

	/**
	 * Les types que ce package émet, et ce que chacun suppose.
	 *
	 * - `right` : le droit qu'une adhésion doit tenir pour recevoir le type, au sens de
	 *   `Member::isRole()` — un administrateur les reçoit donc tous ;
	 * - `feature` : la fonctionnalité de la structure, au sens de `Structure::conf()`. Sans
	 *   elle, la notion n'existe pas dans cette structure : l'écran des réglages masque le type, même
	 *   verrouillé, et il réapparaît allumé le jour où la fonctionnalité s'active, aucun réglage
	 *   n'ayant pu être écrit sur un type qu'on ne voyait pas ;
	 * - `family` : la famille sous laquelle l'écran des réglages le range. Le moteur en tient la
	 *   liste et l'ordre, le package ne fait que désigner la sienne ;
	 * - `values` : les valeurs que le réglage accepte, `OFF` en tête, dans l'ordre où l'écran les
	 *   propose. Une valeur autre qu'ON et OFF est tranchée par `isWanted()` ;
	 * - `default` : la valeur d'un membre qui n'a rien choisi ;
	 * - `once` : TRUE si un objet ne se notifie qu'une fois à un même membre, sur la durée de vie
	 *   d'une notification ; FALSE si chaque occurrence se notifie, le moteur ne retranchant alors que
	 *   ce que la même tâche a déjà écrit (`notification\NotificationLib::treat()`).
	 *
	 * @return array [type => ['right' => …, 'feature' => …, 'family' => …, 'values' => […], 'default' => …, 'once' => bool]]
	 */
	public static function getTypes(): array {

		$sale = [
			'right' => 'selling',
			'feature' => 'hasShops',
			'family' => \notification\NotificationSetting::COMMERCIALISATION,
			'values' => [\notification\NotificationSetting::OFF, self::ALL, self::PRIVATE, self::PRO]
		];

		$binary = [
			'right' => 'selling',
			'feature' => 'hasShops',
			'family' => \notification\NotificationSetting::COMMERCIALISATION,
			'values' => [\notification\NotificationSetting::OFF, \notification\NotificationSetting::ON],
			'default' => \notification\NotificationSetting::ON,
			'once' => TRUE
		];

		// Une modification de commande est éteinte par défaut : un client qui ajuste son panier le fait
		// souvent, et la commande reçue a déjà annoncé la vente. Allumée, elle annonce chaque
		// modification et non la seule première (recette du lot 3b, 21/09 : « Une par
		// modification »).
		return [
			self::SALE => $sale + ['default' => self::ALL, 'once' => TRUE],
			self::SALE_UPDATED => $sale + ['default' => \notification\NotificationSetting::OFF, 'once' => FALSE],
			self::SALE_CANCELED => $sale + ['default' => self::ALL, 'once' => TRUE],
			self::DATE_END => $binary,
			self::SHARE => $binary
		];

	}

	/**
	 * Les deux événements de commande que la notification suit, et leurs filtres.
	 *
	 * Elle suit l'e-mail « nouvelle commande » que la structure reçoit déjà (`ShopObserverLib`) :
	 * mêmes événements, mêmes filtres. Une commande réglée sur place, par virement ou sans mode passe
	 * par `saleConfirmed`, une commande réglée en ligne ou sur le porte-monnaie par `salePaid`, et
	 * jamais par les deux (`lib/Sale.l.php`, `createDirectPayment()`, `createWalletPayment()` et
	 * `paymentSucceeded()`).
	 *
	 * Appelées par `ShopObserverLib` et non déclarées comme un observateur de plus : `Package::notify()`
	 * ne construit qu'une classe d'observateur par couple (package, événement), et c'est celle du
	 * package qui émet l'événement.
	 */
	public static function saleConfirmed(\selling\Sale $eSale, bool $group): void {

		// La vente commune d'une boutique partagée est une vue d'ensemble pour le client : chaque
		// producteur reçoit la sienne par un second appel, `$group` à FALSE.
		if($group) {
			return;
		}

		self::emit($eSale, self::SALE);

	}

	public static function salePaid(?string $paymentType, \selling\Sale $eSale): void {

		if($paymentType !== 'shop') {
			return;
		}

		self::emit($eSale, self::SALE);

	}

	/**
	 * La vente commune d'une boutique partagée ne notifie rien, comme pour une commande reçue : les
	 * producteurs sont notifiés vente par vente, par `sharedSaleUpdated()` pour une modification, et
	 * par ce même observateur pour une annulation (`shop\SaleLib` avertit chaque vente, puis la vente
	 * commune).
	 */
	public static function saleUpdated(\selling\Sale $eSale, bool $group): void {

		if($group) {
			return;
		}

		self::emit($eSale, self::SALE_UPDATED);

	}

	public static function saleCanceled(\selling\Sale $eSale, bool $group): void {

		if($group) {
			return;
		}

		self::emit($eSale, self::SALE_CANCELED);

	}

	/**
	 * Une commande modifiée sur une boutique partagée, annoncée à chaque producteur concerné (décidé en
	 * recette du lot 3b, 21/09 : « Oui, chaque producteur »).
	 *
	 * `SaleLib::updateForShop()` n'avertit que la vente commune, et l'e-mail s'arrête là. La
	 * notification descend aux ventes des producteurs en comparant les ventes d'avant la modification
	 * (`$cSaleExisting`, indexées par structure) à celles d'après (`$cSaleNew`) : une vente présente
	 * des deux côtés est modifiée, une vente apparue est pour son producteur une commande reçue, une
	 * vente disparue a été annulée par `updateForShop()` faute d'article. Chaque cas prend le type que
	 * le producteur a réglé pour lui, sans quoi un réglage « commande reçue » ou « commande annulée »
	 * serait contourné par la modification qui la produit.
	 */
	public static function sharedSaleUpdated(\Collection $cSaleExisting, \Collection $cSaleNew): void {

		$structures = [];

		foreach($cSaleNew as $eSale) {

			$structures[] = $eSale['structure']['id'];

			$type = $cSaleExisting->offsetExists($eSale['structure']['id']) ? self::SALE_UPDATED : self::SALE;

			self::emit($eSale, $type);

		}

		foreach($cSaleExisting as $eSale) {

			if(in_array($eSale['structure']['id'], $structures, TRUE) === FALSE) {
				self::emit($eSale, self::SALE_CANCELED);
			}

		}

	}

	private static function emit(\selling\Sale $eSale, string $type): void {

		\notification\NotificationLib::emit($eSale['structure'], $type, $eSale['id']);

	}

	/**
	 * La fin des commandes d'un créneau, à chaque structure qui y vend (`DateLib::getStructuresByShare()`).
	 */
	public static function dateEnded(Date $eDate, \Collection $cStructure): void {

		foreach($cStructure as $eStructure) {
			\notification\NotificationLib::emit($eStructure, self::DATE_END, $eDate['id']);
		}

	}

	/**
	 * Une structure a rejoint une boutique collective. La structure qui tient la boutique la rejoint
	 * elle-même quand elle la partage (`ShopLib::share()`) : ce geste-là n'annonce rien à personne.
	 */
	public static function shareJoined(Shop $eShop, Share $eShare): void {

		$eShop->expects(['structure']);

		if($eShare['structure']->is($eShop['structure'])) {
			return;
		}

		\notification\NotificationLib::emit($eShop['structure'], self::SHARE, $eShare['id']);

	}

	/**
	 * Relit l'objet au moment du traitement et rend ce que la notification montre. Les trois types de
	 * commande partagent leur relecture, et donc leur contenu.
	 */
	public static function describe(string $type, \structure\Structure $eStructure, ?int $reference): \notification\Notification {

		return match($type) {
			self::SALE, self::SALE_UPDATED, self::SALE_CANCELED => self::describeSale($type, $eStructure, $reference),
			self::DATE_END => self::describeDate($eStructure, $reference),
			self::SHARE => self::describeShare($eStructure, $reference)
		};

	}

	/**
	 * La commande, relue.
	 *
	 * Une commande effacée entre le geste et le traitement rend une notification vide : il n'y a plus
	 * rien à annoncer, et ce n'est pas un échec.
	 *
	 * ⚠️ La lecture est bornée par la structure, et pas seulement par l'identifiant. `selling\Sale`
	 * vit dans la base commune, où un identifiant seul désigne la commande de n'importe quel tenant,
	 * et `QueueLib::push()` est une API publique : un couple (structure, élément) qui ne va pas
	 * ensemble ferait partir le nom d'un client, sa date de livraison et un montant à tous les
	 * membres d'une autre structure. Précédent : `ThirdPartyLib::updateElectronicAddresses()`, qui a
	 * fait partir une facture chez le mauvais destinataire le 10/09/2026 faute de cette borne.
	 *
	 * ⚠️ Et par le créneau, pour la même raison : `selling\Sale.shop`, `shopDate` et `customer` sont
	 * nullables, une vente saisie à la main n'en porte aucun, et la notification se construirait alors
	 * sur des clés absentes. La lecture ne trouve donc qu'une commande de boutique, et tout le reste
	 * ressort vide, donc effacé, par le même chemin qu'une commande disparue.
	 *
	 * Une annulation n'est annoncée que si la commande l'est encore au traitement : une commande
	 * rétablie entre les deux ne doit pas se lire annulée.
	 */
	private static function describeSale(string $type, \structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$eSale = \selling\Sale::model()
			->select([
				'id', 'type', 'priceIncludingVat',
				'customer' => ['name'],
				'shop' => ['name'],
				'shopDate' => ['deliveryDate']
			])
			->whereId($reference)
			->whereStructure($eStructure)
			->where('shopDate IS NOT NULL')
			->wherePreparationStatus(\selling\Sale::CANCELED, if: $type === self::SALE_CANCELED)
			->get();

		if($eSale->empty()) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => $eSale['shopDate']['id'],
			'content' => [
				'customer' => $eSale['customer']['name'],
				'shop' => $eSale['shop']['name'],
				'deliveryDate' => $eSale['shopDate']['deliveryDate'],
				'amount' => $eSale['priceIncludingVat'],
				'saleType' => $eSale['type']
			]
		]);

	}

	/**
	 * Le créneau, et ce qui s'y est vendu : les commandes confirmées, préparées ou livrées, comme le
	 * récapitulatif envoyé par e-mail (`DateLib::sendEndEmail()`), et sur le même périmètre. La
	 * structure qui tient la boutique compte tout le créneau, un producteur d'une boutique collective
	 * ses seules commandes (recette du lot 3b, 21/09 : « Toute la livraison »).
	 *
	 * ⚠️ Bornée par la structure de deux façons, parce que deux structures y ont droit : celle qui
	 * tient la boutique, et une participante de la boutique collective. Un créneau d'une autre
	 * boutique ressort vide, et le comptage ne s'élargit qu'après ce contrôle.
	 */
	private static function describeDate(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$eDate = Date::model()
			->select([
				'id', 'structure', 'deliveryDate',
				'shop' => ['name']
			])
			->whereId($reference)
			->whereDeliveryDate('!=', NULL)
			->get();

		if(
			$eDate->empty() or
			(
				$eDate['structure']->is($eStructure) === FALSE and
				ShareLib::match($eDate['shop'], $eStructure) === FALSE
			)
		) {
			return new \notification\Notification();
		}

		$eSale = \selling\Sale::model()
			->select([
				'number' => new \Sql('COUNT(*)', 'int'),
				'amount' => new \Sql('SUM(priceIncludingVat)', 'float')
			])
			->whereShopDate($eDate)
			->whereStructure($eStructure, if: $eDate['structure']->is($eStructure) === FALSE)
			->whereProfile(\selling\Sale::SALE)
			->wherePreparationStatus('IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED])
			->get();

		return new \notification\Notification([
			'group' => NULL,
			'content' => [
				'shop' => $eDate['shop']['name'],
				'deliveryDate' => $eDate['deliveryDate'],
				'sales' => $eSale['number'],
				'amount' => $eSale['amount']
			]
		]);

	}

	/**
	 * La participation, relue : la structure qui a rejoint et la boutique. Bornée par la boutique,
	 * qui doit être tenue par la structure qui reçoit.
	 */
	private static function describeShare(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$eShare = Share::model()
			->select([
				'id',
				'structure' => ['name'],
				'shop' => ['name', 'structure']
			])
			->whereId($reference)
			->get();

		if(
			$eShare->empty() or
			$eShare['shop']['structure']->is($eStructure) === FALSE
		) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => NULL,
			'content' => [
				'structure' => $eShare['structure']['name'],
				'shop' => $eShare['shop']['name'],
				'shopId' => $eShare['shop']['id']
			]
		]);

	}

	/**
	 * Ce membre veut-il cette commande, avec cette valeur de réglage ? Appelée par le moteur une fois
	 * la commande relue, pour les seules valeurs qu'il ne sait pas lire lui-même.
	 */
	public static function isWanted(string $value, \notification\Notification $eNotification): bool {

		return match($value) {
			self::ALL => TRUE,
			self::PRIVATE => ($eNotification['content']['saleType'] === \selling\Sale::PRIVATE),
			self::PRO => ($eNotification['content']['saleType'] === \selling\Sale::PRO)
		};

	}

	/**
	 * Le montant d'une commande, NULL quand elle n'a aucun article chiffré (`selling\Sale.priceIncludingVat`
	 * est nullable) : il ne s'affiche pas, plutôt qu'un zéro qui serait faux.
	 */
	public static function getAmount(\notification\Notification $eNotification): ?float {

		return match($eNotification['type']) {
			self::SALE, self::SALE_UPDATED, self::SALE_CANCELED, self::DATE_END => $eNotification['content']['amount'],
			self::SHARE => NULL
		};

	}

	/**
	 * Ce que `group` désigne, dit au lecteur : la boutique du créneau de livraison. Le centre le
	 * montre quand la journée en porte plusieurs, deux commandes livrées le même jour par deux
	 * boutiques donnant sinon deux lignes au texte identique. Le nom sort de `content` et non de la
	 * base : la ligne dit la boutique d'alors, même renommée depuis.
	 */
	public static function getGroupName(\notification\Notification $eNotification): ?string {

		return $eNotification['content']['shop'];

	}

	/**
	 * Où mène un clic sur la notification : la commande qu'elle annonce, le créneau, ou les producteurs
	 * de la boutique. Le créneau passe par l'adresse qui redirige chaque structure vers sa propre page
	 * (`page/date.p.php`), une participante n'ayant pas accès à celle de la structure qui tient la
	 * boutique.
	 */
	public static function getUrl(\notification\Notification $eNotification): string {

		return match($eNotification['type']) {
			self::SALE, self::SALE_UPDATED, self::SALE_CANCELED => \selling\SaleUi::url(new \selling\Sale(['id' => $eNotification['reference']])),
			self::DATE_END => '/ferme/'.$eNotification['eStructure']['id'].'/date/'.$eNotification['reference'],
			self::SHARE => ShopUi::producersUrl($eNotification['eStructure'], new Shop(['id' => $eNotification['content']['shopId']]))
		};

	}

}
?>
