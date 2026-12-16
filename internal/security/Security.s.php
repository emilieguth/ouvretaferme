<?php
namespace security;

class SecuritySetting extends \Settings {

	const MAX_BY_PAGE = 50;

	// Les seuils des événements d'accès, par heure, et les plafonds de leurs seaux, calés sur 59 journées de
	// production (du 01/10 au 28/11/2026), puis le nombre de structures où un compte refusé se signale dans la journée
	// (`RefusalLib`). Ils se ferment à la publication (décidé le 2026-12-10) : publiés, ils diraient à quel rythme un
	// balayage passe inaperçu. La copie publique les reçoit vides, et un type dont le seuil manque n'y est pas relevé
	// (`AccessEventLib::getThreshold()`).
	#[\ClosedSource]
	const THRESHOLDS = [];

	// Ce que lit `AccessEventLib::getThreshold()` : un test y pose la liste vide de la copie publique, ou un plafond bas.
	public static array $thresholds = self::THRESHOLDS;

	// Journal d'accès Nginx et sa rotation de la veille, que lit le cron des événements. Les chemins
	// sont ceux de la production ; une installation de développement n'a pas de journal Nginx à cet
	// endroit.
	public static string $accessLog = '/var/log/nginx/access.log';
	public static string $accessLogRotated = '/var/log/nginx/access.log.1';

	// Répertoire hors du dépôt et hors de la racine servie, où le cron des événements garde son
	// curseur de lecture du journal, en écriture pour l'utilisateur des crons. Vide, rien n'est relevé
	// et l'écran le dit : c'est le cas d'une installation de développement, dont Nginx tourne dans un
	// autre conteneur que PHP.
	public static string $accessDirectory = (LIME_ENV === ENV_PROD) ? '/var/www/access-report' : '';

}
?>
