<?php
namespace bank;

/**
 * Ce que le package `bank` apporte au centre de notifications côté affichage : les mots et l'icône
 * d'une connexion bancaire à renouveler.
 *
 * Pendant du `NotificationLib` du même package. Le contrat de la paire est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 * Nom fixe et sans suffixe `Ai`, pour la même raison que le Lib.
 *
 * Le vocabulaire et l'icône sont ceux de la bannière que le clic ouvre (`CashflowUi::getSummarize()`) :
 * une connexion « à renouveler », jamais « expirée » ni « en panne », parce que c'est le cours normal
 * d'un accès que la banque borne dans le temps.
 */
class NotificationUi {

	public function getTypeName(string $type): string {

		return match($type) {
			NotificationLib::ACCESS_EXPIRED => s("Connexion bancaire à renouveler")
		};

	}

	public function getTypeDescription(string $type, \structure\Structure $eStructure): string {

		return match($type) {
			NotificationLib::ACCESS_EXPIRED => s("L'accès que votre banque accorde pour synchroniser vos opérations bancaires est arrivé à son terme.")
		};

	}

	/** @return array [classes, svg] */
	public function getIcon(\notification\Notification $eNotification): array {

		return match($eNotification['type']) {
			NotificationLib::ACCESS_EXPIRED => ['util-icon-accounting', \Asset::icon('arrow-repeat')]
		};

	}

	/**
	 * La banque est facultative sur un compte (`bank.yml`) : la phrase s'en passe plutôt que
	 * d'afficher un blanc.
	 */
	public function getText(\notification\Notification $eNotification): string {

		if($eNotification['content']['bank'] === NULL) {
			return s("Connexion bancaire à renouveler");
		}

		return s("Connexion à {bank} à renouveler", ['bank' => encode($eNotification['content']['bank'])]);

	}

	/**
	 * Ce type ne se groupe pas (`group` à NULL) : une tête de groupe n'en porte jamais qu'une, et le
	 * texte d'un groupe ne s'affiche pas. Il existe pour le contrat de la paire.
	 */
	public function getGroupText(\notification\Notification $eNotificationHead): string {

		return $this->getText($eNotificationHead);

	}

	public function getActor(\notification\Notification $eNotification): string {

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
