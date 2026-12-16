<?php
return new class extends \data\UpgradeFloorLib {

	/*
	 * Le plancher des scripts de migration : la dernière colonne de la base commune posée par un fichier
	 * `.md` avant le premier script (`2026-10-28-beta-amap-pseudo-discord.md`, sur une table du code
	 * ouvert). Une base qui ne la porte pas a manqué des migrations qu'aucun script ne rejoue. Le nom du
	 * fichier le range avant tout script, pour qu'il s'arrête avant d'en jouer un seul.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structureBetaAmap', 'discordName') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

};
?>
