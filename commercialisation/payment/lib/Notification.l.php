<?php
namespace payment;

/**
 * Ce que le package `payment` apporte au centre de notifications, hors affichage : les règlements
 * reçus par un lien de paiement en ligne et la connexion au compte Stripe perdue.
 *
 * Le contrat de la paire `NotificationLib` + `NotificationUi` est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 *
 * ⚠️ Le nom de cette classe est fixe, parce que c'est lui que la convention résout depuis le segment
 * qui précède le premier tiret du type (`payment-sale` → `payment`) : elle ne porte donc pas le
 * suffixe `Ai` des fichiers écrits par une IA (décidé le 2026-09-20, « Sans suffixe,
 * commentaires Ai »).
 */
class NotificationLib {

	/**
	 * Une vente et une facture réglées par un lien de paiement. **Deux types et non un** : le lien est
	 * effacé avant le traitement (`LinkLib::postPaymentSucceed()`), `reference` porte donc la vente ou
	 * la facture, et un seul type dédupliquerait entre elles une vente et une facture de même
	 * identifiant.
	 */
	const string SALE = 'payment-sale';
	const string INVOICE = 'payment-invoice';

	/**
	 * Une cagnotte créditée par un lien de paiement. `reference` porte le lien lui-même, qui n'est pas
	 * effacé dans ce cas et passe à `PAID` (`stripe\LinkLib`).
	 */
	const string WALLET = 'payment-wallet';

	/**
	 * La connexion au compte Stripe de la structure est perdue : Stripe refuse la clé ou le jeton, ou
	 * le compte relié en 1 clic a été déconnecté dans Stripe (lot D). `reference` porte la
	 * configuration, et la cause se relit dans son état au traitement.
	 */
	const string STRIPE = 'payment-stripe';

	/**
	 * Les types que ce package émet, et ce que chacun suppose (le détail des clés est dans
	 * `shop\NotificationLib::getTypes()`).
	 *
	 * La perte de la connexion Stripe n'est un type que si un fournisseur Stripe est branché : sans lui, rien
	 * ne l'émet et son clic ne mènerait nulle part (`PartnerUi::url()` rend une adresse vide).
	 */
	public static function getTypes(): array {

		$declaration = [
			'right' => 'selling',
			'family' => \notification\NotificationSetting::COMMERCIALISATION,
			'values' => [\notification\NotificationSetting::OFF, \notification\NotificationSetting::ON],
			'default' => \notification\NotificationSetting::ON,
			'once' => TRUE
		];

		$types = [
			self::SALE => $declaration + ['feature' => 'hasSales'],
			self::INVOICE => $declaration + ['feature' => 'hasInvoices'],
			self::WALLET => $declaration + ['feature' => 'hasWallet']
		];

		if(PartnerLib::getProvider(Link::STRIPE) !== NULL) {
			$types[self::STRIPE] = self::getStripeType();
		}

		return $types;

	}

	/**
	 * Réservé à qui administre, comme la page Paiement par carte. Obligatoire : la carte n'est plus
	 * proposée aux clients tant que la connexion n'est pas rétablie. `pilotage` à FALSE, la carte ne
	 * dépendant d'aucune offre. Seules les structures qui ont configuré Stripe le reçoivent
	 * (`receivable`), aucune fonctionnalité ne les désignant.
	 *
	 * `once` à FALSE : une perte, une reconnexion puis une nouvelle perte portent la même référence, et
	 * la seconde serait retenue derrière la première. Le rythme est tenu par `StripeLib::lose()`, qui
	 * n'émet qu'au passage de la connexion active à perdue.
	 */
	private static function getStripeType(): array {

		return [
			'right' => 'admin',
			'family' => \notification\NotificationSetting::COMMERCIALISATION,
			'values' => [\notification\NotificationSetting::OFF, \notification\NotificationSetting::ON],
			'default' => \notification\NotificationSetting::ON,
			'once' => FALSE,
			'mandatory' => TRUE,
			'pilotage' => FALSE,
			'receivable' => self::isStripeReceivable(...)
		];

	}

	/**
	 * La connexion de la plateforme n'est jamais marquée perdue (`StripeLib::lose()`) : son réglage ne
	 * commanderait rien. L'élément vide est écarté avant la comparaison : son identifiant vaut NULL, comme
	 * `PaymentSetting::PLATFORM_STRUCTURE` sur une installation qui ne nomme pas sa plateforme, et la
	 * comparaison le prendrait pour elle.
	 */
	public static function isStripeReceivable(\structure\Structure $eStructure): bool {

		return (
			$eStructure->notEmpty() and
			$eStructure['id'] !== PaymentSetting::PLATFORM_STRUCTURE and
			PartnerLib::isLinked($eStructure, Link::STRIPE)
		);

	}

	/**
	 * Appelée par `LinkLib::postPaymentSucceed()`, une fois le règlement validé et la transaction
	 * refermée.
	 */
	public static function paymentSucceeded(Link $eLink): void {

		match($eLink['source']) {
			Link::SALE => \notification\NotificationLib::emit($eLink['structure'], self::SALE, $eLink['sale']['id']),
			Link::INVOICE => \notification\NotificationLib::emit($eLink['structure'], self::INVOICE, $eLink['invoice']['id']),
			Link::WALLET => \notification\NotificationLib::emit($eLink['structure'], self::WALLET, $eLink['id'])
		};

	}

	// `$id` est celui de la connexion perdue, que `describeStripe()` relit par ConnectedAccountLib
	public static function stripeLost(\structure\Structure $eStructure, int $id): void {

		\notification\NotificationLib::emit($eStructure, self::STRIPE, $id);

	}

	/**
	 * Relit l'objet réglé au moment du traitement.
	 *
	 * ⚠️ Bornée par la structure partout : la vente, la facture et le lien vivent dans la base commune,
	 * où un identifiant seul désigne l'objet de n'importe quel tenant (précédent du 10/09/2026,
	 * `ThirdPartyLib::updateElectronicAddresses()`).
	 */
	public static function describe(string $type, \structure\Structure $eStructure, ?int $reference): \notification\Notification {

		return match($type) {
			self::SALE => self::describeSale($eStructure, $reference),
			self::INVOICE => self::describeInvoice($eStructure, $reference),
			self::WALLET => self::describeWallet($eStructure, $reference),
			self::STRIPE => self::describeStripe($eStructure, $reference)
		};

	}

	private static function describeSale(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$eSale = \selling\Sale::model()
			->select([
				'id', 'priceIncludingVat',
				'customer' => ['name']
			])
			->whereId($reference)
			->whereStructure($eStructure)
			->get();

		if($eSale->empty()) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => NULL,
			'content' => [
				'customer' => $eSale['customer']->empty() ? NULL : $eSale['customer']['name'],
				'amount' => $eSale['priceIncludingVat']
			]
		]);

	}

	private static function describeInvoice(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$eInvoice = \selling\Invoice::model()
			->select([
				'id', 'number', 'priceIncludingVat',
				'customer' => ['name']
			])
			->whereId($reference)
			->whereStructure($eStructure)
			->get();

		if($eInvoice->empty()) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => NULL,
			'content' => [
				'customer' => $eInvoice['customer']['name'],
				'number' => $eInvoice['number'],
				'amount' => $eInvoice['priceIncludingVat']
			]
		]);

	}

	/**
	 * Le lien de la cagnotte, relu seulement s'il est payé : un lien rendu inactif entre le geste et
	 * le traitement n'a rien crédité.
	 */
	private static function describeWallet(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$eLink = Link::model()
			->select([
				'id', 'amountIncludingVat',
				'customer' => ['name']
			])
			->whereId($reference)
			->whereStructure($eStructure)
			->whereSource(Link::WALLET)
			->whereStatus(Link::PAID)
			->get();

		if($eLink->empty()) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => NULL,
			'content' => [
				'customer' => $eLink['customer']['name'],
				'customerId' => $eLink['customer']['id'],
				'amount' => $eLink['amountIncludingVat']
			]
		]);

	}

	/**
	 * La configuration relue au traitement : une connexion rétablie, ou supprimée, entre la perte et le
	 * passage de la file n'a plus rien à annoncer. La cause lue ici est celle que la notification dira.
	 */
	private static function describeStripe(\structure\Structure $eStructure, ?int $reference): \notification\Notification {

		$status = ($reference === NULL) ? NULL : ConnectedAccountLib::getLostStatus($eStructure, $reference);

		if($status === NULL) {
			return new \notification\Notification();
		}

		return new \notification\Notification([
			'group' => NULL,
			'content' => [
				'status' => $status
			]
		]);

	}

	/** Le montant réglé. NULL pour une vente sans article chiffré, qui ne s'affiche alors pas, et pour la connexion perdue, qui n'annonce aucune somme. */
	public static function getAmount(\notification\Notification $eNotification): ?float {

		return match($eNotification['type']) {
			self::SALE, self::INVOICE, self::WALLET => $eNotification['content']['amount'],
			self::STRIPE => NULL
		};

	}

	/** Aucun type de ce package ne se groupe : le groupe ne désigne rien. */
	public static function getGroupName(\notification\Notification $eNotification): ?string {

		return NULL;

	}

	/**
	 * Où mène un clic : la vente, la facture, la fiche du client dont la cagnotte est créditée, ou la
	 * page du paiement par carte, construite depuis la structure qui reçoit et non la structure
	 * connectée, le clic se traitant sur une route du moteur.
	 */
	public static function getUrl(\notification\Notification $eNotification): string {

		return match($eNotification['type']) {
			self::SALE => \selling\SaleUi::url(new \selling\Sale(['id' => $eNotification['reference']])),
			self::INVOICE => \selling\InvoiceUi::url(new \selling\Invoice(['id' => $eNotification['reference']])),
			self::WALLET => \selling\CustomerUi::url(new \selling\Customer(['id' => $eNotification['content']['customerId']])),
			self::STRIPE => PartnerUi::url(new \structure\Structure(['id' => $eNotification['eStructure']['id']]), Link::STRIPE)
		};

	}

}
?>
