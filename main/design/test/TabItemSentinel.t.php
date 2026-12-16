<?php
namespace design;

/**
 * Test-sentinelle : un onglet se pose par `\main\DesignUi::getTabItem()`, jamais écrit à la main.
 *
 * Le helper rend la seule forme d'un onglet du design system, sa classe, son état choisi et son
 * geste `Lime.Tab.select(this)`. Un onglet écrit à la main recopie ces trois choses, et la copie
 * diverge au premier changement du helper sans que rien ne le signale ailleurs qu'à l'écran.
 *
 * Le relevé lit les fichiers PHP suivis par git, hors tests. Un onglet écrit à la main est une
 * chaîne qui porte `Lime.Tab.select(this`, hors du fichier du helper : une vue qui choisit un onglet
 * par `Lime.Tab.select(qs(…))` ne l'écrit pas. Chacun se désigne par l'identifiant que sa ligne
 * lui donne, à défaut par son `data-tab`, chaque morceau concaténé remplacé par `*`.
 *
 * Elle n'en admet aucun : le helper pose aussi l'identifiant de l'onglet et le geste qui suit son
 * choix.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture : un onglet écrit en JavaScript, et un onglet
 * dont le geste passe par un autre appel que `Lime.Tab.select()`.
 *
 * Lancement : dev/test package=design file=TabItemSentinel
 */
class TabItemSentinelTest extends \dev\SentinelTest {

	const HELPER = 'main/main/ui/Design.u.php';

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			// Un test monte le markup qu'il éprouve, il ne le rend à personne.
			if(str_ends_with($file, '.t.php') or $file === self::HELPER) {
				continue;
			}

			$code = file_get_contents($path);

			if(str_contains($code, 'Lime.Tab.select(this') === FALSE) {
				continue;
			}

			foreach(self::findHandWritten($code) as [$key, $line]) {
				$this->addFoundKey('tabItemHandWritten', $file, $key, $line);
			}

		}

	}

	/**
	 * Les onglets écrits à la main d'un source, par leur identifiant et leur ligne.
	 *
	 * @return array<array{string, int}>
	 */
	private static function findHandWritten(string $code): array {

		$lines = explode("\n", $code);
		$found = [];

		foreach(\dev\SentinelLib::getTokens($code) as [$type, $text, $line]) {

			if(in_array($type, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE) === FALSE or str_contains($text, 'Lime.Tab.select(this') === FALSE) {
				continue;
			}

			$source = $lines[$line - 1];

			if(preg_match('/ id=\\\\?"(.*?)\\\\?"/', $source, $match) === 0) {
				preg_match('/data-tab=\\\\?"(.*?)\\\\?"/', $source, $match);
			}

			$found[] = [preg_replace("/'\\..*?\\.'/", '*', $match[1] ?? ''), $line];

		}

		return $found;

	}

	public function testDetector(): void {

		$this->assertEquals([['a', 2], ['block-tab-*', 3], ['*', 4], ['{$tab}', 7]], self::findHandWritten(<<<'PHP'
			<?php
			$h .= '<a class="tab-item selected" data-tab="a" onclick="Lime.Tab.select(this)">'.s("A").'</a>';
			$h .= '<a class="tab-item" id="block-tab-'.$e['id'].'" data-tab="block-'.$e['id'].'" onclick="Lime.Tab.select(this)">'.$label.'</a>';
			$h .= '<a class="tab-item" data-tab="'.$tab.'" onclick="Lime.Tab.select(this); Other.go()">';
			$h .= \main\DesignUi::getTabItem('b', s("B"));
			// Lime.Tab.select(this) dans un commentaire
			$h .= "<a class=\"tab-item\" data-tab=\"{$tab}\" onclick=\"Lime.Tab.select(this)\">";
			$h .= '<a onclick="Lime.Tab.restore(this)">';
			$t->js()->eval('Lime.Tab.select(qs("#tabs [data-tab=\"'.$tab.'\"]"))');
			PHP));

	}

	public function testTabItem(): void {

		$this->assertDeclared('tabItemHandWritten', [], 'onglet écrit à la main (le code fait foi : le poser par \\main\\DesignUi::getTabItem($tab, $label, $selected, $class, $id, $onSelect), un libellé sur plusieurs lignes s\'assemblant d\'abord dans une variable ; un identifiant passe par $id, un geste enchaîné par $onSelect)');

	}

}
?>
