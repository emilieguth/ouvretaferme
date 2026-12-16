<?php
namespace quotation;

/**
 * Ce que le package `quotation` apporte au centre de notifications côté affichage : les mots et
 * l'icône des prix du mois publiés.
 *
 * Pendant du `NotificationLib` du même package. Le contrat de la paire est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 * Nom fixe et sans suffixe `Ai`, pour la même raison que le Lib.
 */
class NotificationUi {

	public function getTypeName(string $type): string {

		return match($type) {
			NotificationLib::PRICES => s("Prix du mois publiés")
		};

	}

	public function getTypeDescription(string $type, \structure\Structure $eStructure): string {

		return match($type) {
			NotificationLib::PRICES => s("Les relevés de prix du mois écoulé sont disponibles, le 1er de chaque mois.")
		};

	}

	/** @return array [classes, svg] */
	public function getIcon(\notification\Notification $eNotification): array {

		return match($eNotification['type']) {
			NotificationLib::PRICES => ['util-icon-commercialisation', \Asset::icon('graph-up')]
		};

	}

	public function getText(\notification\Notification $eNotification): string {

		return match($eNotification['type']) {
			NotificationLib::PRICES => s("Les prix de la mercuriale sont publiés pour {month}", ['month' => $this->getActor($eNotification)])
		};

	}

	/** Le type ne se groupe pas (`group` à NULL) : la tête est seule, son texte est celui de la ligne. */
	public function getGroupText(\notification\Notification $eNotificationHead): string {

		return $this->getText($eNotificationHead);

	}

	public function getActor(\notification\Notification $eNotification): string {

		return \util\DateUi::textual($eNotification['content']['month'].'-01', \util\DateUi::MONTH_YEAR);

	}

	public function getDetails(\notification\Notification $eNotification): array {

		return [];

	}

	public function getGroupDetails(\notification\Notification $eNotificationHead): array {

		return [];

	}

}
?>
