<?php
namespace payment;

/**
 * Ce que le package `payment` apporte au centre de notifications côté affichage : les mots et l'icône
 * des règlements reçus par un lien de paiement et de la connexion au compte Stripe perdue.
 *
 * Les phrases de la connexion perdue sont celles du lot D du chantier stripe (`n1` et `n2`).
 *
 * Pendant du `NotificationLib` du même package. Le contrat de la paire est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 * Nom fixe et sans suffixe `Ai`, pour la même raison que le Lib.
 */
class NotificationUi {

	public function getTypeName(string $type): string {

		return match($type) {
			NotificationLib::SALE => s("Vente réglée en ligne"),
			NotificationLib::INVOICE => s("Facture réglée en ligne"),
			NotificationLib::WALLET => s("Cagnotte créditée en ligne"),
			NotificationLib::STRIPE => s("Connexion à Stripe perdue")
		};

	}

	public function getTypeDescription(string $type, \structure\Structure $eStructure): string {

		return match($type) {
			NotificationLib::SALE => s("Un client règle une vente par carte bancaire, depuis un lien de paiement."),
			NotificationLib::INVOICE => s("Un client règle une facture par carte bancaire, depuis un lien de paiement."),
			NotificationLib::WALLET => s("Un client crédite sa cagnotte par carte bancaire, depuis un lien de paiement."),
			NotificationLib::STRIPE => s("Stripe refuse l'accès de {siteName} à votre compte, ou votre compte a été déconnecté dans Stripe.")
		};

	}

	/** @return array [classes, svg] */
	public function getIcon(\notification\Notification $eNotification): array {

		return match($eNotification['type']) {
			NotificationLib::SALE, NotificationLib::INVOICE => ['util-icon-commercialisation', \Asset::icon('credit-card')],
			NotificationLib::WALLET => ['util-icon-commercialisation', \Asset::icon('piggy-bank')],
			NotificationLib::STRIPE => ['util-icon-commercialisation', \Asset::icon('stripe')]
		};

	}

	public function getText(\notification\Notification $eNotification): string {

		return match($eNotification['type']) {
			NotificationLib::SALE => s("Vente de {customer} réglée en ligne", ['customer' => $this->getActor($eNotification)]),
			NotificationLib::INVOICE => s("Facture {number} de {customer} réglée en ligne", [
				'number' => encode($eNotification['content']['number']),
				'customer' => $this->getActor($eNotification)
			]),
			NotificationLib::WALLET => s("Cagnotte de {customer} créditée en ligne", ['customer' => $this->getActor($eNotification)]),
			NotificationLib::STRIPE => match($eNotification['content']['status']) {
				ConnectedAccountLib::LOST_REFUSED => s("Stripe refuse l'accès de {siteName} à votre compte"),
				ConnectedAccountLib::LOST_DEAUTHORIZED => s("Votre compte Stripe a été déconnecté dans Stripe")
			}
		};

	}

	/** Aucun type de ce package ne se groupe (`group` à NULL) : la tête est seule, son texte est celui de la ligne. */
	public function getGroupText(\notification\Notification $eNotificationHead): string {

		return $this->getText($eNotificationHead);

	}

	/** Le nom d'un élément dans un groupe, qui ne se forme jamais pour la connexion perdue : le compte lui-même. */
	public function getActor(\notification\Notification $eNotification): string {

		return match($eNotification['type']) {
			NotificationLib::SALE, NotificationLib::INVOICE, NotificationLib::WALLET => ($eNotification['content']['customer'] === NULL) ? s("Anonyme") : encode($eNotification['content']['customer']),
			NotificationLib::STRIPE => s("Compte Stripe")
		};

	}

	public function getDetails(\notification\Notification $eNotification): array {

		return match($eNotification['type']) {
			NotificationLib::SALE, NotificationLib::INVOICE, NotificationLib::WALLET => [\notification\NotificationUi::getMoney($eNotification['amount'])],
			NotificationLib::STRIPE => [s("La carte bancaire par Stripe n'est plus proposée à vos clients.")]
		};

	}

	public function getGroupDetails(\notification\Notification $eNotificationHead): array {

		return $this->getDetails($eNotificationHead);

	}

}
?>
