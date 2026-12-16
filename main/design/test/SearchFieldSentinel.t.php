<?php
namespace design;

/**
 * Test-sentinelle : un critère d'un formulaire de recherche se pose par `\util\FormUi::searchField()`,
 * jamais par un `<fieldset>` écrit à la main, et sa rangée d'envoi par `\util\FormUi::searchSubmit()`,
 * jamais par un `util-search-submit` écrit à la main.
 *
 * Le helper rend la seule forme d'un critère de recherche : un fieldset nu, sa legend quand elle est
 * donnée, puis le champ, sans form-group ni enveloppe, la grille de `.util-search` plaçant elle-même
 * ce qu'elle range. Un fieldset écrit à la main recopie cette forme, et la copie diverge au premier
 * changement du helper sans que rien ne le signale ailleurs qu'à l'écran.
 *
 * Le relevé lit les fichiers de présentation suivis par git. Un critère écrit à la main est une chaîne
 * qui porte `<fieldset` dans une méthode, ou une vue, dont le source nomme `util-search`, hors du
 * fichier du helper. La méthode est la plus englobante : une closure passée à un champ appartient à
 * la recherche qui la pose.
 *
 * La rangée d'envoi suit la même raison : le bouton, la croix qui vide la recherche et le total ont une
 * seule forme, et les rangées recopiées avaient déjà divergé, une croix plus large que haute faute de
 * btn-only-icon. Le relevé prend toute chaîne qui pose `util-search-submit` dans un attribut `class`,
 * hors du fichier du helper, et la nomme par la méthode qui l'écrit, et n'en admet aucune : le helper
 * pose aussi ce qui précède le bouton, la croix qui nomme la valeur retenue et ce qui suit le total,
 * donc aucune recherche n'a de raison de l'écrire à la main.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une recherche dont la classe `util-search`
 * arrive par une variable ou par une autre méthode que celle qui écrit ses champs, une vue écrite en
 * fonction fléchée, du code hors de toute fonction, et un fieldset écrit en JavaScript. Pour la rangée
 * d'envoi : une classe passée par un tableau d'attributs, une valeur de `class` coupée par une
 * concaténation avant `util-search-submit`, et une rangée écrite en JavaScript.
 *
 * Lancement : dev/test package=design file=SearchFieldSentinel
 */
class SearchFieldSentinelTest extends \dev\SentinelTest {

	const HELPER = 'framework/util/ui/Form.u.php';

	/**
	 * Les critères de recherche encore écrits à la main, par fichier et en nombre.
	 */
	const HAND_WRITTEN = [];

	public function init() {

		foreach($this->getPhpTokens(['<fieldset']) as $file => $tokens) {

			if(self::isPresentation($file) === FALSE or $file === self::HELPER) {
				continue;
			}

			$this->addFound('searchFieldHandWritten', $file, self::findHandWritten($tokens));

		}

		foreach($this->getPhpTokens(['util-search-submit']) as $file => $tokens) {

			if(self::isPresentation($file) === FALSE or $file === self::HELPER) {
				continue;
			}

			foreach(self::findSubmitHandWritten($tokens) as [$method, $line]) {
				$this->addFoundKey('searchSubmitHandWritten', $file, $method, $line);
			}

		}

	}

	/**
	 * Les rangées d'envoi écrites à la main, par la méthode qui les écrit et leur ligne. Une chaîne
	 * traduite qui nomme la classe pour la documenter n'en écrit pas, d'où l'attribut `class=` exigé.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findSubmitHandWritten(array $tokens): array {

		$found = [];

		foreach(self::getFunctions($tokens) as [$start, $end]) {

			$method = self::getFunctionName($tokens, $start);

			foreach(array_slice($tokens, $start, $end - $start + 1) as $token) {
				if(
					in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE) and
					preg_match('/class=\\\\?["\'][^"\']*\butil-search-submit\b/', $token[1]) === 1
				) {
					$found[] = [$method, $token[2]];
				}
			}

		}

		return $found;

	}

	/**
	 * Les lignes des fieldsets écrits à la main dans une recherche.
	 *
	 * @return int[]
	 */
	private static function findHandWritten(array $tokens): array {

		$lines = [];

		foreach(self::getFunctions($tokens) as [$start, $end]) {

			$strings = array_filter(
				array_slice($tokens, $start, $end - $start + 1),
				fn($token) => in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE)
			);

			$isSearch = array_filter($strings, fn($token) => str_contains($token[1], 'util-search')) !== [];

			if($isSearch === FALSE) {
				continue;
			}

			foreach($strings as [, $text, $line]) {
				if(str_contains($text, '<fieldset')) {
					$lines[] = $line;
				}
			}

		}

		return $lines;

	}

	public function testDetector(): void {

		$this->assertEquals([7, 15], self::findHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			class A {
				public function search($form) {
					$h = $form->openAjax('/', ['class' => 'util-search']);
					$h .= $form->searchField($form->text('a'), s("A"));
					$h .= $form->dynamicField($e, 'b', function($d) { $d->name = 'b'; });
					$h .= '<fieldset>';
					return $h;
				}
				public function create($form) {
					return '<fieldset><legend>'.s("B").'</legend></fieldset>';
				}
			}
			new AdaptativeView('index', function($data, $t) {
				echo '<div class="util-search"><fieldset>'.$data->field.'</fieldset></div>';
			});
			PHP)));

	}

	public function testSubmitDetector(): void {

		$this->assertEquals([['search', 4], ['search', 6]], self::findSubmitHandWritten(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			class A {
				public function search($form) {
					$h = '<div class="util-search-submit">'.$form->submit(s("Chercher")).'</div>';
					$h .= $form->searchSubmit('/', TRUE);
					$h .= "<div class=\"util-search util-search-submit\">";
					$h .= s("util-search-submit tient le bouton");
					return $h;
				}
			}
			PHP)));

	}

	public function testSearchField(): void {

		$this->assertRatchet('searchFieldHandWritten', self::HAND_WRITTEN, 'critère de recherche écrit à la main (le poser par \\util\\FormUi::searchField(), qui prend le champ puis sa légende facultative ; une préparation du champ, une liste de valeurs par exemple, se calcule avant l\'appel)');

	}

	public function testSearchSubmit(): void {

		$this->assertDeclared('searchSubmitHandWritten', [], 'rangée d\'envoi d\'une recherche écrite à la main (le code fait foi : la poser par \\util\\FormUi::searchSubmit($resetUrl, $reset, $total, $before, $resetLabel, $after), la condition de la croix calculée par l\'appelant)');

	}

}
?>
