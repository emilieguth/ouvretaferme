<?php
namespace series;

/**
 * Ce que les séries déclarent à l'API : le type d'événement qu'une intervention faite émet vers les
 * abonnements aux webhooks (`TaskLib::emitDone()`, `TaskLib::emitDoneCollection()`), avec la ressource que son message porte.
 */
class ApiObserverLib {

	const WEBHOOK_TASK_DONE = 'series.task.done';

	/**
	 * L'intervention se relit par `task/{id}`, sous sa structure.
	 *
	 * @return array<string, string>
	 */
	public static function getWebhookTypes(): array {

		return [
			self::WEBHOOK_TASK_DONE => 'task',
		];

	}

}
?>
