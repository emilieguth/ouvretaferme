<?php
namespace overview;

/**
 * Un rendu PDF relâche son verrou en sortant, qu'il réussisse ou qu'il échoue.
 *
 * Chaque générateur pose sur l'adresse du document un verrou `Cache::lock()`, qui n'est qu'un ajout
 * avec expiration. Il n'était jamais relâché : un second rendu de la même adresse dans les 5 s
 * répondait « Ce PDF est déjà en cours de création », et un rendu plus long que 5 s laissait partir
 * un second rendu identique en parallèle. Relâché en `finally`, son délai ne borne plus que le
 * verrou d'un processus mort en plein rendu (`MainSetting::PDF_LOCK_TIMEOUT`).
 *
 * Les rendus partent vraiment dans Chromium, sur une adresse qu'il ne peut pas ouvrir, pour un
 * échec rapide : c'est le chemin le plus sévère, l'exception traversant la fermeture qui tient le
 * verrou. Deux appels de suite sur la même adresse : sans la relâche, le second lève `fileLocked`.
 *
 * Lancement : dev/test package=overview file=PdfLockRelease
 */
class PdfLockReleaseTest extends \Test {

	public function testAccountingPdfReleasesLock(): void {

		$url = 'http://127.0.0.1:1/'.uniqid();

		foreach([1, 2] as $attempt) {

			try {
				\overview\PdfLib::build($url, NULL, NULL, NULL);
				$this->assertFail('le rendu '.$attempt.' d\'une adresse impossible n\'a pas levé');
			} catch(\FailAction $e) {
				$this->assertFail('le rendu '.$attempt.' a trouvé le verrou du précédent');
			} catch(\Exception $e) {
				$this->assertTrue(str_starts_with($e->getMessage(), 'PDF not generated'), $e->getMessage());
			}

		}

		$this->assertFalse(\Cache::redis()->get('pdf-'.$url), 'le verrou est resté posé');

	}

	public function testMainPdfReleasesLock(): void {

		// \main\PdfLib::build() préfixe l'adresse par Lime::getUrl(), qui s'ouvre toujours : c'est une
		// largeur illisible qui fait échouer pdf.js, Chromium refusant une fenêtre de largeur NaN.
		$url = '/'.uniqid();

		foreach([1, 2] as $attempt) {

			try {
				\main\PdfLib::build($url, NULL, 'illisible');
				$this->assertFail('le rendu '.$attempt.' d\'une largeur illisible n\'a pas levé');
			} catch(\FailAction $e) {
				$this->assertFail('le rendu '.$attempt.' a trouvé le verrou du précédent');
			} catch(\Exception $e) {
				$this->assertTrue(str_starts_with($e->getMessage(), 'PDF not generated'), $e->getMessage());
			}

		}

		$this->assertFalse(\Cache::redis()->get('pdf-'.$url), 'le verrou est resté posé');

	}

}
?>
