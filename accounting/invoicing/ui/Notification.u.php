<?php
namespace invoicing;

/**
 * Ce que le package `invoicing` apporte au centre de notifications côté affichage : les mots et
 * l'icône d'une facture électronique reçue.
 *
 * Pendant du `NotificationLib` du même package. Le contrat de la paire est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 * Nom fixe et sans suffixe `Ai`, pour la même raison que le Lib.
 */
class NotificationUi {

	public function getTypeName(string $type): string {

		return match($type) {
			NotificationLib::RECEIVED => s("Facture électronique reçue")
		};

	}

	public function getTypeDescription(string $type, \structure\Structure $eStructure): string {

		return match($type) {
			NotificationLib::RECEIVED => s("Un fournisseur vous adresse une facture par la plateforme de facturation électronique.")
		};

	}

	/** @return array [classes, svg] */
	public function getIcon(\notification\Notification $eNotification): array {

		return match($eNotification['type']) {
			NotificationLib::RECEIVED => ['util-icon-accounting', \Asset::icon('receipt')]
		};

	}

	/**
	 * Le fournisseur et le numéro sont facultatifs sur une facture reçue (`invoicing.yml`) : la phrase
	 * se passe de celui qui manque plutôt que d'afficher un blanc.
	 */
	public function getText(\notification\Notification $eNotification): string {

		$number = $eNotification['content']['number'];

		if($eNotification['content']['seller'] === NULL) {

			if($number === NULL) {
				return s("Facture électronique reçue");
			}

			return s("Facture {number} reçue", ['number' => encode($number)]);

		}

		if($number === NULL) {
			return s("Facture reçue de {seller}", ['seller' => $this->getActor($eNotification)]);
		}

		return s("Facture {number} reçue de {seller}", [
			'number' => encode($number),
			'seller' => $this->getActor($eNotification)
		]);

	}

	/**
	 * Ce type ne se groupe pas (`group` à NULL) : une tête de groupe n'en porte jamais qu'une, et le
	 * texte d'un groupe ne s'affiche pas. Il existe pour le contrat de la paire.
	 */
	public function getGroupText(\notification\Notification $eNotificationHead): string {

		return $this->getText($eNotificationHead);

	}

	public function getActor(\notification\Notification $eNotification): string {

		if($eNotification['content']['seller'] === NULL) {
			return s("Fournisseur inconnu");
		}

		return encode($eNotification['content']['seller']);

	}

	public function getDetails(\notification\Notification $eNotification): array {

		$details = [\notification\NotificationUi::getMoney($eNotification['amount'])];

		if($eNotification['content']['dueDate'] !== NULL) {
			$details[] = s("Échéance le {date}", ['date' => \util\DateUi::numeric($eNotification['content']['dueDate'])]);
		}

		return $details;

	}

	public function getGroupDetails(\notification\Notification $eNotificationHead): array {

		return $this->getDetails($eNotificationHead);

	}

}
?>
