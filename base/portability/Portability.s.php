<?php
namespace portability;

/**
 * L'archive qu'un propriétaire télécharge pour faire tourner sa structure sur sa propre installation du logiciel
 * ouvert : une demande, une tâche de la file qui l'écrit, et sept jours pour la télécharger.
 */
class PortabilitySetting extends \Settings {

	// La famille de la tâche dans la file, sur sa propre ligne de crontab : l'export d'une grosse structure dure
	// plusieurs dizaines de secondes, et ferait attendre toute famille rapide servie après elle. Cette ligne part une
	// fois par nuit, à une heure tirée au hasard, et non chaque heure (décidé le 2026-11-30) : une demande attend la
	// nuit, et une tâche reprise après la fin du runner attend la nuit suivante.
	const ARCHIVE = 'portability.archive';

	// L'heure de cette ligne, que l'écran dit au propriétaire, tenue égale à la crontab par RequestNightTest
	const NIGHT = '04:56';

	// Le temps laissé au propriétaire pour télécharger l'archive prête, après quoi la purge l'efface.
	const DAYS = 7;

	/**
	 * L'archive est montrée et servie, pour la structure qu'elle reçoit. Ouverte à toutes en dev et en production
	 * (décidé le 2026-12-06) : ni hier, qui porte les données réelles de la veille, ni la
	 * démonstration, ni le bac à sable ne l'ouvrent.
	 *
	 * ⚠️ Une closure et non une constante : une constante se définit une fois par processus, et seule une closure
	 * laisse un test éprouver le côté fermé.
	 */
	public static \Closure $open;

	/**
	 * Le dossier des archives, hors de tout vhost et hors de `/var/www/storage/`, que la sauvegarde de nuit emporte
	 * et garde au-delà des sept jours promis. Une installation par dossier : le `secret.c.php` d'une installation
	 * seconde le pose. Un test le pose sur un dossier à lui et rend ensuite la valeur qu'il a lue. En dev, un
	 * chemin fixe et non `sys_get_temp_dir()`, qui suit le `TMPDIR` de chaque processus : la tâche lancée d'un
	 * terminal écrirait là où le serveur web ne lit pas.
	 */
	public static ?string $directory = NULL;

	/**
	 * Le poids auquel l'export d'une structure ferme une part, et l'envoi des référentiels une page. Une propriété et
	 * non la seule constante : un test la baisse pour éprouver le découpage sur quelques centaines de lignes.
	 */
	public static int $exportPartBytes = ExportLib::PART_BYTES;

	/**
	 * La barrière tient ici et non dans la closure, que les tests remplacent : une structure que l'export refuse
	 * (`ExportLib::acceptPortability()`) ne voit rien, quel que soit le drapeau.
	 */
	public static function isOpen(\structure\Structure $eStructure): bool {

		return (
			ExportLib::acceptPortability($eStructure) and
			(self::$open)($eStructure)
		);

	}

	public static function getDirectory(): string {

		return self::$directory ?? match(LIME_ENV) {
			ENV_DEV => '/var/tmp/otf-portability',
			ENV_PROD, ENV_DEMO, ENV_SANDBOX, ENV_YESTERDAY => '/var/www/portability',
		};

	}

}

PortabilitySetting::$open = fn(\structure\Structure $eStructure): bool => match(LIME_ENV) {
	ENV_DEV, ENV_PROD => TRUE,
	ENV_DEMO, ENV_SANDBOX, ENV_YESTERDAY => FALSE
};
?>
