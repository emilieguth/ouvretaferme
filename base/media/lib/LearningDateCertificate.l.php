<?php
namespace media;

/**
 * Les certificats de réalisation VIVEA d'une date de formation (`learning\DateCertificate`, lot G194) :
 * le PDF reçu de VIVEA tel que déposé, en attendant l'envoi, puis la page de chaque stagiaire.
 *
 * Un type à part, privé, sur le modèle de `LearningDateSheetLib` : son nettoyage de nuit garde les hashes
 * que la date et les pages portent encore, et un certificat porte le nom d'une personne.
 */
class LearningDateCertificateLib extends MediaLib {

	/**
	 * `MediaLib::__construct()` déduit le type du nom de la classe, où le suffixe Ai des fichiers
	 * écrits par IA donnerait `learning-date-certificate-ai`, que rien ne déclare.
	 */
	public function __construct() {

		$this->type = 'learning-date-certificate';
		$this->settings = MediaSetting::$types[$this->type];
		$this->field = $this->settings['field'];

	}

	/**
	 * Le PDF est écrit tel qu'il a été déposé ou découpé : une réécriture changerait le document que VIVEA
	 * délivre.
	 */
	public function send(\Element $eElement, &$hash, string $binary, int|string|null $fileType = NULL): bool {

		$this->addMedia($eElement, $hash, $fileType);

		MediaSetting::$mediaDriver->sendBinary($binary, $this->type.'/'.$hash.'.'.MediaUi::getExtension($hash));

		return TRUE;

	}

	/**
	 * Sans cette surcharge, `MediaLib::clean()` remettrait ACTIVE tout le type, `field` étant NULL :
	 * aucun certificat effacé ne quitterait le stockage.
	 */
	public function clean(): bool {

		$hashes = [
			...\learning\DateCertificate::model()->getColumn('hash'),
			...\learning\Date::model()->whereCertificateHash('!=', NULL)->getColumn('certificateHash'),
		];

		foreach(array_chunk(array_unique($hashes), 100) as $hashesChunk) {
			$this->activeMedias($hashesChunk);
		}

		return TRUE;

	}

}
?>
