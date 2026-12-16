<?php
namespace user;

/**
 * L'envoi des SMS, qui porte le code du défi d'un administrateur (`ChallengeLib`).
 *
 * L'expéditeur est une fermeture que l'installation pose par `SmsLib::setSender()` dans son
 * `secret.c.php`, celle que rend le connecteur de son service de SMS. Sans expéditeur, aucun SMS ne
 * part et le défi garde l'e-mail.
 */
class SmsLib {

	private static ?\Closure $sender = NULL;

	public static function setSender(?\Closure $sender): void {
		self::$sender = $sender;
	}

	public static function getSender(): ?\Closure {
		return self::$sender;
	}

	/**
	 * Le numéro tel que l'envoi l'attend, `+<indicatif><numéro>`, ou NULL quand il ne peut pas
	 * recevoir de SMS. Un mobile français saisi en dix chiffres prend l'indicatif 33 ; toute autre
	 * forme sans indicatif est écartée plutôt que devinée, un chiffre ôté ou ajouté enverrait le
	 * code à quelqu'un d'autre.
	 */
	public static function normalize(?string $phone): ?string {

		if($phone === NULL) {
			return NULL;
		}

		$phone = str_replace([' ', '.', '-'], '', $phone);

		if(preg_match('/^0([67][0-9]{8})$/D', $phone, $match) === 1) {
			return '+33'.$match[1];
		}

		if(preg_match('/^\+[0-9]{6,15}$/D', $phone) === 1) {
			return $phone;
		}

		return NULL;

	}

	/**
	 * Les deux derniers chiffres du numéro, ce que l'écran en montre, ou NULL sans numéro utilisable.
	 */
	public static function getEnd(?string $phone): ?string {

		$phone = self::normalize($phone);

		if($phone === NULL) {
			return NULL;
		}

		return substr($phone, -2);

	}

	/**
	 * Un SMS ne peut partir qu'une fois l'expéditeur posé. Sans lui, l'appelant garde son autre
	 * canal.
	 */
	public static function isEnabled(): bool {
		return (self::$sender !== NULL);
	}

	public static function send(string $phone, string $message): void {

		if(self::$sender === NULL) {
			throw new \Exception('No SMS sender');
		}

		(self::$sender)($phone, $message);

	}

}
?>
