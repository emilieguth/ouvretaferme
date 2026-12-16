<?php
namespace api;

/**
 * Le corps d'une réponse du journal, que l'écran des clés d'une structure et l'admin du site chargent au
 * dépliage d'une ligne.
 */
class LogUi {

	public function getResponse(Log $eLog): string {

		\Asset::css('api', 'log.css');

		if($eLog['responseBody'] === []) {
			return '<div class="api-log-response-empty">'.s("Cet appel n'a rien renvoyé.").'</div>';
		}

		// Le corps s'efface avant la ligne, et le cron peut passer entre le rendu de l'écran et le clic
		if($eLog['responseBody'] === NULL) {
			return '<div class="api-log-response-empty">'.s("Ouvretaferme a effacé le corps de cette réponse. Il garde le corps d'une réponse {hours} h après l'appel, et sa ligne {days} jours.", ['hours' => ApiSetting::LOG_BODY_RETENTION_HOURS, 'days' => ApiSetting::LOG_RETENTION_DAYS]).'</div>';
		}

		return '<pre class="api-log-response-body">'.encode(json_encode($eLog['responseBody'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)).'</pre>';

	}

}
?>
