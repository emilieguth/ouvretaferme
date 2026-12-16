<?php
namespace main;

/**
 * Sur une instance coupée, chaque page de chaque PDF porte « SANS VALEUR LÉGALE ».
 *
 * La marque se pose dans `main/main/nodejs/pdf.js`, que tout PDF du produit traverse, quand
 * `PdfLib::execute()` lui passe le verrou. Le rendu part vraiment dans Chromium : c'est le document
 * remis au lecteur qui est relu, page par page, par Ghostscript. La page imprimée est une adresse
 * `data:`, sans serveur ni base, de trois pages à fond plein, pour qu'une marque posée sous le
 * contenu ou sur la seule première page ne passe pas.
 *
 * `PdfLib::execute()` lit le verrou de l'instance (`MainSetting::isCutOff()`), que seul un secret pose
 * et que rien ne retire, ou la marque que `PdfLib::setCutOff()` pose hors d'une instance coupée. Les cas
 * passent par la seconde ; celui du verrou de l'instance le pose par réflexion, le temps de sa méthode.
 *
 * Lancement : dev/test package=main file=PdfMark
 */
class PdfMarkTest extends \Test {

	const MARK = 'SANS VALEUR LÉGALE';

	const WORDS = ['Premiere', 'Deuxieme', 'Troisieme'];

	const TEXT_TIMEOUT = 20;
	const TEXT_LENGTH = 100000;

	public function testUnlockedPdfCarriesNoMark(): void {

		$file = $this->render([]);

		if($file === NULL) {
			return;
		}

		foreach(self::WORDS as $position => $word) {

			$text = $this->getPageText($file, $position + 1);

			$this->assertTrue(str_contains($text, $word), 'la page '.($position + 1).' est bien celle qui porte « '.$word.' »');
			$this->assertFalse(str_contains($text, self::MARK), 'sans verrou, la page '.($position + 1).' ne porte pas la marque');

		}

		unlink($file);

	}

	public function testCutOffPdfCarriesMarkOnEveryPage(): void {

		PdfLib::setCutOff(TRUE);

		try {

			foreach(['portrait' => [], 'paysage' => ['landscape' => '1']] as $format => $arguments) {

				$file = $this->render($arguments);

				if($file === NULL) {
					return;
				}

				foreach(self::WORDS as $position => $word) {

					$text = $this->getPageText($file, $position + 1);

					$this->assertTrue(str_contains($text, $word), $format.', la page '.($position + 1).' est bien celle qui porte « '.$word.' »');
					$this->assertTrue(str_contains($text, self::MARK), $format.', la page '.($position + 1).' porte la marque');

				}

				unlink($file);

			}

		} finally {
			PdfLib::setCutOff(FALSE);
		}

	}

	/**
	 * Sur une instance coupée, `PdfLib::setCutOff(FALSE)` ne lève pas la marque. Le verrou de l'instance n'a pas
	 * de retour et aucun fichier suivi ne l'appelle (`EnvironmentMatchSentinel`) : sa propriété est posée puis
	 * remise par réflexion, ce que seul un test se permet.
	 */
	public function testInstanceLockMarksWhateverPdfLockSays(): void {

		$property = new \ReflectionProperty(MainSetting::class, 'cutOff');
		$initial = $property->getValue();

		$property->setValue(NULL, TRUE);
		PdfLib::setCutOff(FALSE);

		try {

			$file = $this->render([]);

			if($file === NULL) {
				return;
			}

			foreach(self::WORDS as $position => $word) {
				$this->assertTrue(str_contains($this->getPageText($file, $position + 1), self::MARK), 'instance coupée, la page '.($position + 1).' porte la marque malgré setCutOff(FALSE)');
			}

			unlink($file);

		} finally {
			$property->setValue(NULL, $initial);
		}

	}

	/**
	 * Le ticket de caisse sort sur une seule page à la largeur du rouleau, dont `pdf.js` mesure la
	 * hauteur : la marque suit la diagonale de cette page-là, pas celle d'un A4.
	 */
	public function testCutOffTicketCarriesMark(): void {

		PdfLib::setCutOff(TRUE);

		try {

			$file = $this->render(['width' => '80mm']);

			if($file === NULL) {
				return;
			}

			$text = $this->getPageText($file, 1);

			$this->assertTrue(str_contains($text, self::WORDS[0]), 'le ticket porte son contenu');
			$this->assertTrue(str_contains($text, self::MARK), 'le ticket porte la marque');

			unlink($file);

		} finally {
			PdfLib::setCutOff(FALSE);
		}

	}

	/**
	 * Une commande qui ne passe pas par `PdfLib::execute()` ne dit pas le verrou : `pdf.js` refuse
	 * d'imprimer, au lieu de rendre sans marque le PDF d'une instance coupée.
	 */
	public function testPdfIsRefusedWithoutLockArgument(): void {

		if($this->assertDecorPresent(is_file('/usr/bin/google-chrome'), 'Chrome installé, que pdf.js lance') === FALSE) {
			return;
		}

		$file = $this->getDestination();

		exec('node '.LIME_DIRECTORY.'/main/main/nodejs/pdf.js '.escapeshellarg('--url='.$this->getAddress()).' '.escapeshellarg('--destination='.$file).' 2>&1', $output, $code);

		$this->assertEquals(1, $code, 'pdf.js sort en erreur sans --cutOff : '.implode(' ', array_slice($output, 0, 3)));
		$this->assertFalse(is_file($file), 'aucun PDF n\'est écrit');

	}

	/**
	 * Imprime la page d'essai et rend le chemin du PDF, ou NULL quand le décor manque, le cas ayant alors échoué.
	 */
	private function render(array $arguments): ?string {

		if($this->assertDecorPresent(is_file('/usr/bin/google-chrome'), 'Chrome installé, que pdf.js lance') === FALSE) {
			return NULL;
		}

		$file = $this->getDestination();

		$code = PdfLib::execute([
			'url' => $this->getAddress(),
			'destination' => $file,
		] + $arguments, $output);

		if($this->assertDecorPresent($code === 0 and is_file($file), 'un PDF rendu par pdf.js, sorti en '.$code.' : '.implode(' ', array_slice($output, 0, 3))) === FALSE) {
			return NULL;
		}

		return $file;

	}

	/**
	 * Le nom que `tempnam()` réserve est un fichier vide sans extension, retiré ici pour ne rien laisser dans /tmp.
	 */
	private function getDestination(): string {

		$reserved = tempnam('/tmp', 'pdf-mark-');
		unlink($reserved);

		return $reserved.'.pdf';

	}

	private function getAddress(): string {

		$html = '<meta charset="utf-8"/>';
		$html .= '<style>div { break-after: page; height: 20cm; background: #224466; color: white; } div:last-child { break-after: auto; }</style>';

		foreach(self::WORDS as $word) {
			$html .= '<div>'.$word.'</div>';
		}

		return 'data:text/html;charset=utf-8,'.rawurlencode($html);

	}

	private function getPageText(string $file, int $page): string {

		$result = \media\GhostscriptLib::run(['-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-dFirstPage='.$page, '-dLastPage='.$page, '-sDEVICE=txtwrite', '-sOutputFile=-', $file], self::TEXT_TIMEOUT, self::TEXT_LENGTH);

		if($this->assertDecorPresent($result !== NULL and $result['code'] === 0, 'Ghostscript installé, qui relit le texte de la page '.$page) === FALSE) {
			return '';
		}

		return preg_replace('/\s+/u', ' ', $result['output']);

	}

}
?>
