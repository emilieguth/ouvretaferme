<?php
return new class extends \data\UpgradeLib {

	/*
	 * Une capture d'étape (`block-item`) a désormais un format de 1500 px, que le rendu propose aux
	 * écrans à forte densité (`BlockTypeUi::getStepMedia()`). Une capture déposée avant ne l'a pas, et le
	 * navigateur qui le choisit afficherait une image cassée : chaque image active reçoit le sien, tiré
	 * de son original comme au dépôt (`ServerLib::buildFormat()`), une animation image par image.
	 *
	 * Le contrôle lit le disque et non la base : ce que le script pose est un fichier. Une image dont
	 * l'original manque sur le disque n'a rien dont tirer son format : elle n'est ni reprise ni comptée
	 * comme restant à faire, et la sortie la compte à part.
	 */
	public function check(): bool {
		return $this->getMissing()['missing'] === [];
	}

	public function run(): void {

		['missing' => $missing, 'orphans' => $orphans] = $this->getMissing();

		foreach($missing as $basename) {
			\storage\ServerLib::buildFormat('block-item', $basename, 'l');
		}

		echo 'Formats écrits : '.count($missing)."\n";
		echo 'Originaux absents, sans format : '.$orphans."\n";
		echo 'Concordance : '.(($this->getMissing()['missing'] === []) ? 'OK' : 'KO')."\n";

	}

	/**
	 * Les images actives dont le format de 1500 px manque, par leur chemin dans le stockage, et le
	 * nombre de celles dont l'original manque.
	 *
	 * @return array{missing: string[], orphans: int}
	 */
	private function getMissing(): array {

		$format = \media\MediaSetting::$types['block-item']['imageFormat']['l'];

		$cMedia = \media\Media::model()
			->select(['hash'])
			->whereType('block-item')
			->whereStatus(\media\Media::ACTIVE)
			->getCollection();

		$missing = [];
		$orphans = 0;

		foreach($cMedia as $eMedia) {

			$basename = 'block-item/'.$eMedia['hash'].'.'.\media\MediaUi::getExtension($eMedia['hash']);

			if(is_file(\storage\DriverLib::getFileName($basename)) === FALSE) {
				$orphans++;
			} else if(is_file(\storage\ServerLib::getAbsolutePath('block-item', $format, basename($basename))) === FALSE) {
				$missing[] = $basename;
			}

		}

		return ['missing' => $missing, 'orphans' => $orphans];

	}

};
?>
