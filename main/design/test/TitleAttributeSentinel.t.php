<?php
namespace design;

/**
 * Test-sentinelle : aucun attribut `title` dans un fichier de présentation.
 *
 * Une info-bulle ne s'affiche qu'au survol d'une souris : sur un écran tactile, elle n'existe pas.
 * Ce qu'un `title` porte est donc perdu pour une partie des utilisateurs, et le contrôle qui en
 * dépend se lit à moitié. Décidé le 2026-10-04 : « Pas de title de toute façon ça sert à
 * rien on les voit pas sur mobile ». Un contrôle se nomme par un libellé visible, et la raison d'un
 * contrôle verrouillé s'écrit en texte sous lui (skill `ui`, « Conventions de l'interface »).
 *
 * L'existant est déclaré fichier par fichier, en nombre, et ne peut que baisser. Il est pris sur
 * `origin/main` à `a196e8c8b` le 2026-10-04, jamais sur l'arbre de travail :
 * `git grep -o -P '(?<![\w-])title="' origin/main -- '*.u.php' '*.v.php'` rend 454 attributs dans
 * 166 fichiers. Seuls les fichiers que git suit sont lus (`\dev\SentinelLib::getFiles()`), donc deux
 * postes alignés sur le même commit rendent le même verdict.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - un `title` posé par un tableau d'attributs (`'title' => …`), que rien ne distingue ici d'une
 *   clé de donnée homonyme, le titre d'un panneau ou d'une page ;
 * - un attribut écrit entre guillemets échappés dans une chaîne à guillemets doubles ;
 * - un `title` posé en JavaScript.
 * Un `data-title="…"` n'est pas un attribut `title` et n'est pas compté.
 *
 * Lancement : dev/test package=design file=TitleAttributeSentinel
 */
class TitleAttributeSentinelTest extends \dev\SentinelTest {

	const RULE = 'titleAttribute';

	const DECLARED = [
		'main/design/ui/Pdf.u.php' => 1,
	];

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(self::isPresentation($file) === FALSE) {
				continue;
			}

			$this->addFound(self::RULE, $file, self::findTitle(explode("\n", file_get_contents($path))));

		}

	}

	/**
	 * Une ligne est relevée autant de fois qu'elle porte d'attributs `title`.
	 *
	 * @param string[] $lines
	 * @return int[]
	 */
	private static function findTitle(array $lines): array {

		$found = [];

		foreach($lines as $position => $line) {

			$count = preg_match_all('/(?<![\w-])title="/', $line);

			for($i = 0; $i < $count; $i++) {
				$found[] = $position + 1;
			}

		}

		return $found;

	}

	public function testDetectors(): void {

		$lines = explode("\n", <<<'HTML'
			<a title="Effacer">
			<div title="Un"> <span title="Deux">
			<div data-title="Donnée"> <div class="util-title">
			<title>Page</title>
			HTML);

		$this->assertEquals([1, 2, 2], self::findTitle($lines));

	}

	public function testTitleAttribute(): void {
		$this->assertRatchet(self::RULE, self::DECLARED, 'attribut title dans un fichier de présentation (le code fait foi : un contrôle se nomme par un libellé visible et la raison d\'un verrou s\'écrit en texte sous lui, une info-bulle ne se voyant pas au doigt ; un fichier neuf ne se déclare pas)');
	}

}
?>
