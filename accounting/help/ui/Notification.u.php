<?php
namespace help;

/**
 * Ce que le package `help` apporte au centre de notifications côté affichage : les mots et l'icône
 * d'une réponse de l'équipe à une demande d'aide comptable, et d'un changement d'état de la demande.
 *
 * Pendant du `NotificationLib` du même package. Le contrat de la paire est écrit dans
 * `base/notification/CLAUDE.md` et tenu par `base/notification/test/NotificationTypeSentinel.t.php`.
 * Nom fixe et sans suffixe `Ai`, pour la même raison que le Lib.
 */
class NotificationUi {

	public function getTypeName(string $type): string {

		return match($type) {
			NotificationLib::MESSAGE => s("Message de l'équipe Ouvretaferme sur votre demande d'aide comptable"),
			NotificationLib::STATUS => s("Avancement de votre demande d'aide comptable")
		};

	}

	public function getTypeDescription(string $type, \structure\Structure $eStructure): string {

		return match($type) {
			NotificationLib::MESSAGE => s("L'équipe Ouvretaferme vous écrit au sujet de la reprise de votre comptabilité."),
			NotificationLib::STATUS => s("L'équipe Ouvretaferme fait avancer votre demande de reprise de comptabilité.")
		};

	}

	/** @return array [classes, svg] */
	public function getIcon(\notification\Notification $eNotification): array {

		return match($eNotification['type']) {
			NotificationLib::MESSAGE => ['util-icon-accounting', \Asset::icon('chat-left-text')],
			NotificationLib::STATUS => ['util-icon-accounting', \Asset::icon('clipboard-check')]
		};

	}

	public function getText(\notification\Notification $eNotification): string {

		return match($eNotification['type']) {
			NotificationLib::MESSAGE => p("L'équipe Ouvretaferme vous a écrit un message", "L'équipe Ouvretaferme vous a écrit {value} messages", $eNotification['content']['messages']),
			NotificationLib::STATUS => self::getStatus($eNotification['content']['status'])
		};

	}

	/**
	 * Ces types ne se groupent pas (`group` à NULL) : une tête de groupe n'en porte jamais qu'une, et le
	 * texte d'un groupe ne s'affiche pas. Il existe pour le contrat de la paire.
	 */
	public function getGroupText(\notification\Notification $eNotificationHead): string {

		return $this->getText($eNotificationHead);

	}

	public function getActor(\notification\Notification $eNotification): string {

		return s("L'équipe Ouvretaferme");

	}

	/**
	 * Un envoi dit aussi où en est la demande : l'équipe choisit l'état au moment d'envoyer, et ce
	 * changement-là ne s'annonce pas à part. Le Lib n'y pose pas l'état qui ne s'annonce pas.
	 */
	public function getDetails(\notification\Notification $eNotification): array {

		if(
			$eNotification['type'] === NotificationLib::STATUS or
			$eNotification['content']['status'] === NULL
		) {
			return [];
		}

		return [self::getStatus($eNotification['content']['status'])];

	}

	public function getGroupDetails(\notification\Notification $eNotificationHead): array {

		return $this->getDetails($eNotificationHead);

	}

	private static function getStatus(string $status): string {

		return match($status) {
			\company\AccountingHelp::PROCESSING => s("Votre demande d'aide comptable est en cours de traitement"),
			\company\AccountingHelp::INCOMPLETE => s("Votre demande d'aide comptable attend un retour de votre part"),
			\company\AccountingHelp::DONE => s("Votre demande d'aide comptable est traitée")
		};

	}

}
?>
