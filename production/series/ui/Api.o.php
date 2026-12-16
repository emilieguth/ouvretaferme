<?php
namespace series;

/**
 * Le libellé du type d'événement que les séries déclarent à l'API (`ApiObserverLib::getWebhookTypes()`).
 */
class ApiObserverUi {

	/**
	 * @return array<string, string>
	 */
	public static function getWebhookTypeLabels(): array {

		return [
			ApiObserverLib::WEBHOOK_TASK_DONE => s("Intervention faite"),
		];

	}

	/**
	 * Une intervention remise à faire n'annonce rien : aucun type ne porte ce sens, et l'abonné qui tient un
	 * état doit le savoir avant de cocher.
	 *
	 * @return array<string, string>
	 */
	public static function getWebhookTypeConditions(): array {

		return [
			ApiObserverLib::WEBHOOK_TASK_DONE => s("Envoyé quand une intervention est marquée faite ou créée déjà faite, pas quand elle est remise à faire."),
		];

	}

}
?>
