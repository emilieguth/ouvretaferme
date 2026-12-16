<?php
namespace overview;

/**
 * Un rendu PDF qui échoue lève, au lieu de rendre un document vide.
 *
 * `pdf.js` sort en code 1 sans écrire de fichier quand Chromium ne démarre pas ou que la page ne
 * s'ouvre pas. `build()` lisait quand même le fichier : `file_get_contents()` rendait FALSE, que le
 * type de retour convertissait en chaîne vide, et `DocumentLib::generateWaiting()` passait le
 * document en SUCCESS avec un contenu de 0 octet (28 documents de la structure 4 en dev le
 * 2026-09-29, relevé). Levée, l'erreur suit le chemin prévu : le document repasse en
 * attente, puis en échec au dernier essai de la file.
 *
 * Le rendu part vraiment dans Chromium, sur une adresse qu'il ne peut pas ouvrir : c'est l'échec
 * de `pdf.js` qui est éprouvé, pas une simulation. La relâche du verrou est éprouvée par
 * `PdfLockRelease.t.php`.
 *
 * Lancement : dev/test package=overview file=PdfFailure
 */
class PdfFailureTest extends \Test {

	public function testAccountingPdfFailureThrows(): void {

		try {
			$content = \overview\PdfLib::build('http://127.0.0.1:1/'.uniqid(), NULL, NULL, NULL);
			$this->assertFail('un rendu impossible a rendu '.strlen($content).' octet(s) au lieu de lever');
		} catch(\Exception $e) {
			$this->assertTrue(str_starts_with($e->getMessage(), 'PDF not generated, pdf.js exited with 1'), $e->getMessage());
		}

	}

	public function testSellingPdfFailureThrows(): void {

		// selling\PdfLib::build() préfixe l'adresse par Lime::getUrl(), qui s'ouvre toujours : c'est une
		// largeur illisible qui fait échouer pdf.js, Chromium refusant une fenêtre de largeur NaN.
		try {
			$content = \selling\PdfLib::build('/'.uniqid(), NULL, 'illisible');
			$this->assertFail('un rendu impossible a rendu '.strlen((string)$content).' octet(s) au lieu de lever');
		} catch(\Exception $e) {
			$this->assertTrue(str_starts_with($e->getMessage(), 'PDF not generated, pdf.js exited with 1'), $e->getMessage());
		}

	}

}
?>
