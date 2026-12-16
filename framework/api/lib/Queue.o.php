<?php
namespace api;

class QueueObserverLib {

	/**
	 * ⚠️ Cette action prend une ligne de crontab à elle seule : la lecture de la ressource connecte la
	 * structure de la clé et le compte de l'API pour tout le processus, qu'aucune autre famille de tâches
	 * ne doit hériter (`main/main/test/QueueCrontabSentinel.t.php`).
	 */
	public static function getConsumers(): array {

		return [
			WebhookDeliveryLib::ACTION => fn(\queue\Task $eTask) => WebhookDeliveryLib::sendByTask($eTask),
		];

	}

}
?>
