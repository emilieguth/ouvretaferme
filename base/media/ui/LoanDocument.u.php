<?php
namespace media;

/**
 * Sert à retrouver le fichier d'un hash (`getBasenameByHash()`) : un document d'emprunt se télécharge
 * par une route qui vérifie les droits, jamais par l'adresse publique du stockage.
 */
class LoanDocumentUi extends MediaUi {

	/**
	 * Le constructeur parent charge les scripts d'envoi d'une image, et celui du type, qui n'existe pas :
	 * le document arrive par le formulaire de l'emprunt, et cette classe ne sert qu'à nommer son fichier.
	 */
	public function __construct() {

		$this->type = 'loan-document';
		$this->settings = MediaSetting::$types[$this->type];
		$this->field = $this->settings['field'];

	}

}
?>
