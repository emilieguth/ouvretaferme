<?php
namespace design;

/**
 * Test-sentinelle : une bande de page publique s'écrit par `\main\DesignUi::getBand()`, et sa tête par
 * `\main\DesignUi::getBandHead()`, jamais par une balise `util-band` ou `util-band-head` écrite à la main.
 *
 * Les helpers tiennent la seule forme de ces deux blocs : la bande est une `section` qui enveloppe son
 * contenu dans un `container`, et sa tête pose un `h2` quand elle a un titre, puis ses chapôs. Écrite à la main,
 * la bande se recopie d'une page à l'autre et change de balise d'une copie à l'autre, et la tête perd son
 * h2 ou en change le niveau.
 *
 * Le relevé lit les fichiers PHP suivis par git que lisent toutes les sentinelles (hors `.claude/`,
 * `vendor` et les sentinelles elles-mêmes), hors du fichier des helpers et de la page du design system,
 * qui nomme les deux classes pour les présenter. Il prend toute chaîne qui ouvre une balise dont la
 * première classe est `util-band`, ou `util-band-head`, que d'autres attributs précèdent `class` ou non,
 * et la nomme par la fonction qui l'écrit. Aucune n'est admise : ce qu'une bande porte de plus, un id,
 * des attributs, un coup de pinceau avant le conteneur ou un conteneur à elle, et une tête sans titre ou à
 * plusieurs chapôs, passent par les arguments des helpers.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : une classe choisie par une expression ou passée
 * par une variable, une autre classe posée avant celle de la bande, un attribut assemblé avant `class`
 * dans la même balise, une bande écrite ailleurs qu'en PHP, et une bande écrite à la main dans une
 * fonction déjà déclarée, que sa clé `chemin:fonction` couvre avec celle qui l'est.
 *
 * Lancement : dev/test package=design file=BandSentinel
 */
class BandSentinelTest extends \dev\SentinelTest {

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
		'main/design/ui/Design.u.php',
	];

	public function init() {

		foreach($this->getPhpTokens(['util-band']) as $file => $tokens) {

			if(in_array($file, self::EXCLUDED, TRUE)) {
				continue;
			}

			foreach(self::findHandWritten($tokens, 'util-band') as [$function, $line]) {
				$this->addFoundKey('bandHandWritten', $file, $function, $line);
			}

			foreach(self::findHandWritten($tokens, 'util-band-head') as [$function, $line]) {
				$this->addFoundKey('bandHeadHandWritten', $file, $function, $line);
			}

		}

	}

	/**
	 * Les balises dont la première classe est `$class`, par la fonction de premier niveau qui les écrit et
	 * leur ligne. Une vue est une closure, nommée `{closure}`, et une chaîne hors de toute fonction est
	 * nommée `{fichier}`.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(array $tokens, string $class): array {

		$functions = self::getFunctions($tokens);
		$found = [];

		foreach($tokens as $position => $token) {

			if(
				in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE) === FALSE or
				preg_match('/<[a-z]+ [^>]*class=\\\\?["\']'.preg_quote($class, '/').'[ \\\\"\']/', $token[1]) !== 1
			) {
				continue;
			}

			$function = '{fichier}';

			foreach($functions as [$start, $end]) {
				if($position > $start and $position < $end) {
					$function = self::getFunctionName($tokens, $start);
				}
			}

			$found[] = [$function, $token[2]];

		}

		return $found;

	}

	public function testDetector(): void {

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			new AdaptativeView('index', function($data, $t) {
				$t->main = '<section class="util-band"><div class="container">'.$content.'</div></section>';
				$t->main = \main\DesignUi::getBand($content);
			});
			class A {
				public function getBand() {
					$items = array_map(function($item) { return $item; }, []);
					$h = '<div class="util-band" id="voisins">';
					$h = '<section class="util-band'.($alternate ? ' util-band-alt' : '').'">';
					$h = "<section class=\"util-band {$class}\">";
					$h = '<section id="chercher" class="util-band util-band-intro">';
				}
				public function getHead() {
					$h = '<div class="util-band-head mb-0">';
					$h = "<div class=\"util-band-head\">";
				}
				public function help() {
					$h = '<div class="util-band-lead">'.s("util-band").'</div>';
					$h = '<section class="'.$class.' util-band">';
					$h = '<div class="util-band-mascot">';
				}
			}
			echo '<section class=\'util-band\'>';
			PHP);

		$this->assertEquals([['{closure}', 3], ['getBand', 9], ['getBand', 10], ['getBand', 11], ['getBand', 12], ['{fichier}', 24]], self::findHandWritten($tokens, 'util-band'));
		$this->assertEquals([['getHead', 15], ['getHead', 16]], self::findHandWritten($tokens, 'util-band-head'));

	}

	public function testBand(): void {

		$this->assertDeclared('bandHandWritten', [], 'bande écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getBand(), qui pose la section util-band, son id et ses attributs, ce qui précède le conteneur et le conteneur lui-même)');

	}

	public function testBandHead(): void {

		$this->assertDeclared('bandHeadHandWritten', [], 'tête de bande écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getBandHead($title, $lead), qui pose le h2 s\'il y a un titre, puis un util-band-lead par chapô)');

	}

}
?>
