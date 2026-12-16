<?php
namespace pass;

/**
 * Ce que le package `pass` apporte au centre de notifications, hors affichage : un abonnement souscrit en ligne sur
 * une boutique, et le débit d'une échéance sur la carte d'un abonné qui n'aboutit pas.
 *
 * Le contrat de la paire `NotificationLib` + `NotificationUi` est écrit dans `base/notification/CLAUDE.md` et tenu par
 * `base/notification/test/NotificationTypeSentinel.t.php`.
 *
 * ⚠️ Le nom de cette classe est fixe, parce que c'est lui que la convention résout depuis le segment qui précède le
 * premier tiret du type (`pass-subscription` → `pass`) : elle ne porte donc pas le suffixe `Ai` des fichiers écrits par
 * une IA (décidé le 2026-09-20, « Sans suffixe, commentaires Ai »).
 */
class NotificationLib {

	/**
	 * Un abonnement souscrit et payé par un client sur une boutique en ligne, `reference` portant l'abonnement et `group`
	 * l'offre : deux abonnés du même jour à la même offre font une ligne. Il suit la commande reçue de la boutique
	 * (`shop-sale`), qui ne lit que les ventes datées d'un créneau, ce qu'une souscription n'a pas.
	 */
	const string SUBSCRIPTION = 'pass-subscription';

	/**
	 * Le débit d'une échéance sur la carte de l'abonné refusé, ou resté illisible (`PaymentLib::followCard()`),
	 * `reference` portant l'échéance et `group` l'offre. Une échéance ne se débite qu'une fois par carte : elle ne se
	 * notifie qu'une fois.
	 */
	const string CARD_FAILED = 'pass-card-failed';

	/**
	 * Les types que ce package émet (le détail des clés est dans `shop\NotificationLib::getTypes()`).
	 *
	 * Le type suit la fonctionnalité Abonnements et les structures où le package est ouvert, comme l'entrée du menu
	 * (`structure\MenuLib`). Une souscription en ligne ne vient que d'un particulier, d'où un réglage sans portée.
	 */
	public static function getTypes(): array {

		return [
			self::SUBSCRIPTION => [
				'right' => 'selling',
				'feature' => 'hasContracts',
				'receivable' => PassSetting::isActive(...),
				'family' => \notification\NotificationSetting::COMMERCIALISATION,
				'values' => [\notification\NotificationSetting::OFF, \notification\NotificationSetting::ON],
				'default' => \notification\NotificationSetting::ON,
				'once' => TRUE
			],
			self::CARD_FAILED => [
				'right' => 'selling',
				'feature' => 'hasContracts',
				'receivable' => PassSetting::isActive(...),
				'family' => \notification\NotificationSetting::COMMERCIALISATION,
				'values' => [\notification\NotificationSetting::OFF, \notification\NotificationSetting::ON],
				'default' => \notification\NotificationSetting::ON,
				'once' => TRUE
			]
		];

	}

	public static function subscribed(Pass $ePass): void {

		$ePass->expects(['structure']);

		\notification\NotificationLib::emit($ePass['structure'], self::SUBSCRIPTION, $ePass['id']);

	}

	public static function cardFailed(Payment $ePayment): void {

		$ePayment->expects(['structure']);

		\notification\NotificationLib::emit($ePayment['structure'], self::CARD_FAILED, $ePayment['id']);

	}

	public static function describe(string $type, \structure\Structure $eStructure, ?int $reference): \notification\Notification {

		return match($type) {
			self::SUBSCRIPTION => self::describeSubscription($eStructure, $reference),
			self::CARD_FAILED => self::describeCardFailed($eStructure, $reference)
		};

	}

	/**
	 * L'abonnement, relu.
	 *
	 * ⚠️ Borné par la structure : `Pass` vit dans la base commune, où un identifiant seul désigne l'abonnement de
	 * n'importe quel tenant, et `QueueLib::push()` est public. Et borné à un abonnement né en boutique : celui que la
	 * structure ajoute elle-même n'a rien à lui apprendre, et ressort vide comme un abonnement disparu.
	 *
	 * `content` ne garde ni adresse ni moyen de joindre le client : il reste trente jours dans le centre.
	 */
	private static function describeSubscription(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$ePass = Pass::model()
			->select([
				'id', 'price', 'deliveries', 'startAt',
				'customer' => ['name'],
				'offer' => ['name'],
				'sale' => ['shop' => ['name']]
			])
			->whereId($reference)
			->whereStructure($eStructure)
			->get();

		if(
			$ePass->empty() or
			$ePass['sale']['shop']->empty()
		) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => $ePass['offer']['id'],
			'content' => [
				'customer' => $ePass['customer']['name'],
				'offer' => $ePass['offer']['name'],
				'shop' => $ePass['sale']['shop']['name'],
				'startAt' => $ePass['startAt'],
				'deliveries' => $ePass['deliveries'],
				'amount' => $ePass['price']
			]
		]);

	}

	/**
	 * L'échéance, relue, bornée par la structure pour la même raison que l'abonnement. Une échéance réglée depuis, ou
	 * dont le débit a été repris, n'a plus rien à dire.
	 */
	private static function describeCardFailed(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$ePayment = Payment::model()
			->select([
				'id', 'dueAt', 'amount', 'card', 'cardFailure',
				'pass' => ['customer' => ['name'], 'offer' => ['name']]
			])
			->whereId($reference)
			->whereStructure($eStructure)
			->whereCard('IN', [Payment::FAILED, Payment::UNKNOWN])
			->get();

		if($ePayment->empty()) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => $ePayment['pass']['offer']['id'],
			'content' => [
				'pass' => $ePayment['pass']['id'],
				'customer' => $ePayment['pass']['customer']['name'],
				'offer' => $ePayment['pass']['offer']['name'],
				'dueAt' => $ePayment['dueAt'],
				'card' => $ePayment['card'],
				'failure' => $ePayment['cardFailure'],
				// Lu à l'émission, le nom du prestataire ou NULL : le dossier finit par être validé, et la notification garde
				// la cause du jour
				'chargesPending' => ($ePayment['cardFailure'] === Payment::UNREACHABLE and PassCardLib::isChargesPending($eStructure)) ? PassCardLib::getProviderName() : NULL,
				'amount' => $ePayment['amount']
			]
		]);

	}

	public static function getAmount(\notification\Notification $eNotification): ?float {

		return match($eNotification['type']) {
			self::SUBSCRIPTION, self::CARD_FAILED => $eNotification['content']['amount']
		};

	}

	/**
	 * Ce que `group` désigne, dit au lecteur : l'offre. Le nom sort de `content` : la ligne dit l'offre d'alors, même
	 * renommée depuis.
	 */
	public static function getGroupName(\notification\Notification $eNotification): ?string {

		return match($eNotification['type']) {
			self::SUBSCRIPTION, self::CARD_FAILED => $eNotification['content']['offer']
		};

	}

	public static function getUrl(\notification\Notification $eNotification): string {

		return match($eNotification['type']) {
			self::SUBSCRIPTION => PassUi::url(new Pass(['id' => $eNotification['reference']])),
			self::CARD_FAILED => PassUi::url(new Pass(['id' => $eNotification['content']['pass']]))
		};

	}

}
?>
