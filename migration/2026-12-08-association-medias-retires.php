<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les médias du type `association-document`, reçus des adhésions et des dons à l'association, ont été exportés le
	 * 2026-12-02 puis retirés de la production par deux étapes à la main, dont le code est parti avec le package. Une
	 * base chargée d'une copie d'avant le 2026-12-08 les porte encore, et `2026-12-08-association-table-retiree`, qui
	 * suit ce script dans l'ordre des noms, refuse alors de retirer la valeur de l'énumération. Le script les retire,
	 * avec leurs fichiers au stockage, quel que soit leur statut.
	 *
	 * Il ne lit que la base et le stockage, sans aucun code de l'ancien package ni le module `media\Media` : le type n'y
	 * est plus déclaré, et la sélection du module suit le code du jour.
	 */
	const IRREVERSIBLE = 'Les lignes media du type association-document et leurs fichiers au stockage, reçus des adhésions et des dons à l\'association exportés le 2026-12-02, sur une base chargée d\'une copie d\'avant leur retrait du 2026-12-08';

	private const MEDIA_TYPE = 'association-document';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if($this->count($base) > 0) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		$database = \structure\Structure::model()->pdo();

		foreach($this->getBases() as $base) {

			$medias = $database->select('SELECT id, hash FROM `'.$base.'`.`media` WHERE type = '.$database->quote(self::MEDIA_TYPE).' ORDER BY id')->fetchAll(\PDO::FETCH_KEY_PAIR);

			// Le chemin du fichier se bâtit sur le hash : un caractère qui pourrait sortir du dossier du type, ou une
			// lettre d'extension inconnue, arrête tout avant le premier retrait.
			foreach($medias as $id => $hash) {

				if(preg_match('/^[0-9A-Za-z]{19}['.implode('', array_keys(\media\MediaSetting::IMAGES_EXTENSIONS)).']$/', $hash) !== 1) {
					throw new \Exception($base.'.media '.$id.' has a hash of another form, nothing is deleted');
				}

			}

			// Le fichier part avant sa ligne : une coupure laisse une ligne sans fichier, que le rappel retire, jamais un
			// fichier que plus aucune ligne ne nomme.
			foreach($medias as $id => $hash) {

				$path = self::MEDIA_TYPE.'/'.$hash.'.'.\media\MediaUi::getExtension($hash);

				\media\MediaSetting::$mediaDriver->delete($path);
				\media\MediaSetting::$mediaDriver->delete($path.'.txt');

				\data\SchemaLib::exec('DELETE FROM `'.$base.'`.`media` WHERE id = '.(int)$id.' AND type = '.$database->quote(self::MEDIA_TYPE));

			}

			echo 'Dans '.$base.', '.count($medias).' lignes media du type '.self::MEDIA_TYPE.' retirées'."\n";

		}

	}

	// Sur une base où l'énumération n'a plus la valeur, la comparaison rend 0 sans erreur.
	private function count(string $base): int {

		$database = \structure\Structure::model()->pdo();

		return (int)$database->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`media` WHERE type = '.$database->quote(self::MEDIA_TYPE));

	}

};
?>
