<?php
namespace preaccounting;

/**
 * Ce que le package `preaccounting` apporte au centre de notifications côté affichage : les mots et
 * l'icône des paiements à rapprocher d'un relevé bancaire.
 *
 * Pendant du `NotificationLib` du même package. Le contrat de la paire est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 * Nom fixe et sans suffixe `Ai`, pour la même raison que le Lib.
 *
 * Le vocabulaire est celui de l'écran que le clic ouvre (`PreaccountingUi::getLinkToReconciliate()`) :
 * « paiements à rapprocher », et la même icône.
 */
class NotificationUi {

	public function getTypeName(string $type): string {

		return match($type) {
			NotificationLib::SUGGESTION => s("Paiements à rapprocher")
		};

	}

	public function getTypeDescription(string $type, \structure\Structure $eStructure): string {

		return match($type) {
			NotificationLib::SUGGESTION => s("Un relevé bancaire importé contient des opérations qui correspondent à vos factures.")
		};

	}

	/** @return array [classes, svg] */
	public function getIcon(\notification\Notification $eNotification): array {

		return match($eNotification['type']) {
			NotificationLib::SUGGESTION => ['util-icon-accounting', \Asset::icon('fire')]
		};

	}

	public function getText(\notification\Notification $eNotification): string {

		return p("{value} paiement à rapprocher", "{value} paiements à rapprocher", $eNotification['content']['suggestions']);

	}

	/**
	 * Ce type ne se groupe pas (`group` à NULL) : une tête de groupe n'en porte jamais qu'une, et le
	 * texte d'un groupe ne s'affiche pas. Il existe pour le contrat de la paire.
	 */
	public function getGroupText(\notification\Notification $eNotificationHead): string {

		return $this->getText($eNotificationHead);

	}

	/**
	 * Le compte du relevé. Un relevé OFX peut avoir été traité avant d'être rattaché à un compte : la
	 * ligne se passe alors de nom plutôt que d'en inventer un.
	 */
	public function getActor(\notification\Notification $eNotification): string {

		if($eNotification['content']['account'] === NULL) {
			return s("Relevé bancaire");
		}

		return encode($eNotification['content']['account']);

	}

	public function getDetails(\notification\Notification $eNotification): array {

		return [$this->getActor($eNotification)];

	}

	public function getGroupDetails(\notification\Notification $eNotificationHead): array {

		return $this->getDetails($eNotificationHead);

	}

}
?>
