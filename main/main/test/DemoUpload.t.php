<?php
namespace main;

/**
 * Sur la démo, aucun fichier ne se dépose : `PageLib::common()` refuse une requête qui en porte un.
 *
 * La garde ne joue que sous `OTF_DEMO`, qui ne se pose pas en dev : ce qui s'éprouve ici est ce qu'elle tient pour un
 * fichier reçu (`PageLib::hasUpload()`). Un formulaire dont le champ de fichier est resté vide le poste quand même,
 * et ne doit pas être refusé : le refus d'une facture ou un signalement sans pièce jointe restent ouverts sur la démo.
 *
 * Lancement : dev/test package=main file=DemoUpload
 */
class DemoUploadTest extends \Test {

	public function testEmptyFieldIsNotAnUpload(): void {

		$this->assertFalse(PageLib::hasUpload([]), 'une requête sans champ de fichier');
		$this->assertFalse(PageLib::hasUpload(['attachment' => self::getFile(UPLOAD_ERR_NO_FILE)]), 'un champ resté vide');
		$this->assertFalse(PageLib::hasUpload(['files' => self::getFiles([UPLOAD_ERR_NO_FILE, UPLOAD_ERR_NO_FILE])]), 'un champ multiple resté vide');

	}

	public function testReceivedFileIsAnUpload(): void {

		$this->assertTrue(PageLib::hasUpload(['attachment' => self::getFile(UPLOAD_ERR_OK)]), 'un fichier reçu');
		$this->assertTrue(PageLib::hasUpload(['attachment' => self::getFile(UPLOAD_ERR_INI_SIZE)]), 'un fichier envoyé que PHP a refusé pour son poids');
		$this->assertTrue(PageLib::hasUpload(['empty' => self::getFile(UPLOAD_ERR_NO_FILE), 'attachment' => self::getFile(UPLOAD_ERR_OK)]), 'un fichier reçu derrière un champ vide');
		$this->assertTrue(PageLib::hasUpload(['files' => self::getFiles([UPLOAD_ERR_NO_FILE, UPLOAD_ERR_OK])]), 'un fichier reçu dans un champ multiple');
		$this->assertTrue(PageLib::hasUpload(['files' => self::getFiles(['proof' => [UPLOAD_ERR_NO_FILE, UPLOAD_ERR_OK]])]), 'un fichier reçu dans un champ imbriqué');

	}

	/**
	 * Un champ de fichier tel que PHP le range dans `$_FILES`.
	 */
	private static function getFile(int $error): array {
		return ['name' => 'piece.pdf', 'type' => 'application/pdf', 'tmp_name' => '', 'error' => $error, 'size' => 0];
	}

	/**
	 * Un champ multiple ou imbriqué : PHP y range chaque propriété en tableau, de la forme du nom du champ.
	 */
	private static function getFiles(array $errors): array {
		return ['name' => [], 'type' => [], 'tmp_name' => [], 'error' => $errors, 'size' => []];
	}

}
?>
