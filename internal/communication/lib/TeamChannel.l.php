<?php
namespace communication;

/**
 * Envoi d'un message dans un salon de l'équipe.
 *
 * À réserver aux alertes que toute l'équipe doit voir passer — une veille réglementaire, un service
 * tiers qui ne répond plus. Le message part par un porteur que l'installation pose dans son
 * `secret.c.php` par `setSender()`, comme l'expéditeur des SMS (`\user\SmsLib`) : sans porteur, l'envoi
 * ne fait rien et rend FALSE, ce que la production journalise. Les blocs enrichis et `DESCRIPTION_LENGTH`
 * sont ceux du seul porteur connu, un webhook Discord.
 *
 * Le salon de sécurité ne reçoit rien hors production, les tests de la dev y déclenchant les alertes ;
 * les autres salons restent ouverts à la dev, d'où part la publication des migrations.
 */
class TeamChannelLib {

	const TEAM = 'team';
	const MIGRATION = 'migration';
	const SECURITY = 'security';
	const LAW = 'law';
	const AID = 'aid';

	const CHANNELS = [self::TEAM, self::MIGRATION, self::SECURITY, self::LAW, self::AID];

	// La longueur d'une description de bloc enrichi que le porteur accepte, en caractères.
	const DESCRIPTION_LENGTH = 4096;

	private static ?\Closure $sender = NULL;

	/**
	 * Le porteur reçoit le contenu, les blocs et le salon, et rend TRUE quand le message est parti.
	 */
	public static function setSender(?\Closure $sender): void {
		self::$sender = $sender;
	}

	public static function getSender(): ?\Closure {
		return self::$sender;
	}

	/**
	 * @param array $embeds Blocs enrichis (titre, champs, couleur…)
	 * @param string $channel Salon visé, TEAM, MIGRATION, SECURITY, LAW ou AID
	 */
	public static function send(string $content, array $embeds = [], string $channel = self::TEAM): bool {

		if(in_array($channel, self::CHANNELS, TRUE) === FALSE) {
			throw new \Exception('Unknown team channel \''.$channel.'\'');
		}

		if($channel === self::SECURITY and LIME_ENV !== ENV_PROD) {
			return FALSE;
		}

		$sender = self::getSender();

		// Une installation peut se passer des salons de l'équipe, pas la production : ses alertes de veille ne
		// partent que par eux, et un porteur manquant les perdrait sans que personne le voie.
		if($sender === NULL) {

			if(LIME_ENV === ENV_PROD) {
				trigger_error('No team channel sender, set by TeamChannelLib::setSender() in secret.c.php', E_USER_WARNING);
			}

			return FALSE;

		}

		return $sender($content, $embeds, $channel);

	}

}
?>
