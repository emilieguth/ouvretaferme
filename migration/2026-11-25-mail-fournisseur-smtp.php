<?php
return new class extends \data\UpgradeLib {

	/*
	 * La valeur `smtp` de `mailEmail.provider` : un e-mail enregistré pour partir par le serveur SMTP que
	 * l'installation pose dans `\mail\MailSetting::$smtp`. Une installation sans la table des e-mails n'a rien
	 * à jouer : `getColumnType()` y rend une chaîne vide.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			$type = \data\SchemaLib::getColumnType($base, 'mailEmail', 'provider');

			if($type !== '' and str_contains($type, "'smtp'") === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			$type = \data\SchemaLib::getColumnType($base, 'mailEmail', 'provider');

			if($type === '' or str_contains($type, "'smtp'")) {
				continue;
			}

			// Une valeur ajoutée en fin d'énumération ne change pas la taille stockée : MySQL l'écrit sur place,
			// sans recopier la table. Le jeu de caractères est celui de la colonne : omis, elle prendrait celui de la table.
			\data\SchemaLib::exec('ALTER TABLE '.$base.'.mailEmail MODIFY provider ENUM(\'brevo\',\'mailjet\',\'smtp\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'brevo\', ALGORITHM=INSTANT');

		}

	}

};
?>
