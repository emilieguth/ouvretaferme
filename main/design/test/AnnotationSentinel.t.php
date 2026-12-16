<?php
namespace design;

/**
 * Une précision posée sous ou à côté d'une valeur est un `util-annotation`, jamais `font-sm
 * color-muted` assemblé à la main (skill `ui`, « Conventions de l'interface »). Les deux utilitaires
 * donnent la taille et la couleur d'une annotation sans son interligne ni sa graisse : la même
 * précision se lit alors autrement d'un écran à l'autre, et un changement de l'annotation dans le
 * design system ne l'atteint pas.
 *
 * Est relevé un attribut `class` qui porte à la fois `font-sm` et `color-muted`, dans n'importe quel
 * ordre et au milieu d'autres classes.
 *
 * L'existant est déclaré fichier par fichier, en nombre, et ne peut que baisser. Il est pris sur
 * `origin/main` à `feab34c34` le 2026-10-27, jamais sur l'arbre de travail :
 * `git grep -oP 'class="(?=[^"]*(?<![\w-])font-sm(?![\w-]))(?=[^"]*(?<![\w-])color-muted(?![\w-]))[^"]*"' feab34c34 -- '*.u.php' '*.v.php'`
 * rend 70 attributs dans 43 fichiers, dont les 16 du package amap, convertis avec cette sentinelle.
 *
 * Un gabarit de `view/` sans suffixe `.v.php` est lu comme une vue : il rend du markup de la même
 * façon.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - `<small class="color-muted">`, qui n'a pas la taille d'une annotation et demande un arbitrage
 *   de taille avant d'être converti ;
 * - une classe posée par un tableau d'attributs (`'class' => …`) ou par `attr('class', …)`, aucune
 *   à la date de l'inventaire ;
 * - un attribut écrit entre apostrophes (`class='…'`) ou échappé (`class=\"…\"`), aucun non plus ;
 * - les deux classes posées sur deux éléments imbriqués.
 *
 * Lancement : dev/test package=design file=AnnotationSentinel
 */
class AnnotationSentinelTest extends \dev\SentinelTest {

	const RULE = 'annotation';

	const DECLARED = [
		// La comptabilité garde ces précisions telles quelles : util-annotation y changerait le contraste, la
		// couleur d'un lien ou la graisse, et la conversion s'est arrêtée là où le rendu ne restait pas le même.
		'accounting/journal/ui/Book.u.php' => 2,
		'accounting/journal/ui/ThirdPartyBalance.u.php' => 2,
		'accounting/taxReturn/ui/Control.u.php' => 1,
		'base/hr/ui/Absence.u.php' => 1,
		'base/notification/ui/Notification.u.php' => 1,
		'commercialisation/shop/ui/Date.u.php' => 1,
		'production/series/ui/Cultivation.u.php' => 1,
		'production/toolbox/ui/Maintenance.u.php' => 2,
	];

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(self::isPresentation($file) === FALSE and str_contains($file, '/view/') === FALSE) {
				continue;
			}

			$this->addFound(self::RULE, $file, self::findAnnotation(explode("\n", file_get_contents($path))));

		}

	}

	/**
	 * Une ligne est relevée autant de fois qu'elle porte d'attributs fautifs.
	 *
	 * @param string[] $lines
	 * @return int[]
	 */
	private static function findAnnotation(array $lines): array {

		$found = [];

		foreach($lines as $position => $line) {

			$count = preg_match_all('/class="(?=[^"]*(?<![\w-])font-sm(?![\w-]))(?=[^"]*(?<![\w-])color-muted(?![\w-]))[^"]*"/', $line);

			for($i = 0; $i < $count; $i++) {
				$found[] = $position + 1;
			}

		}

		return $found;

	}

	public function testDetectors(): void {

		$lines = explode("\n", <<<'HTML'
			$h .= '<div class="font-sm color-muted">'.$note.'</div>';
			$h .= '<span class="ml-1 color-muted font-sm">'.$a.'</span> <span class="color-muted '.$class.' font-sm">'.$b.'</span>';
			$h .= '<div class="util-annotation">'.$note.'</div>';
			$h .= '<div class="font-sm">'.$note.'</div><div class="color-muted">'.$note.'</div>';
			$h .= '<div class="font-sm color-muted-light">'.$note.'</div>';
			$h .= '<div class="font-sm-up color-muted">'.$note.'</div>';
			$h .= '<div class="x-font-sm x-color-muted">'.$note.'</div>';
			HTML);

		$this->assertEquals([1, 2, 2], self::findAnnotation($lines));

	}

	public function testAnnotation(): void {
		$this->assertRatchet(self::RULE, self::DECLARED, 'précision écrite font-sm color-muted (le code fait foi : une précision est un util-annotation, qui porte aussi son interligne et sa graisse ; un fichier neuf ne se déclare pas)');
	}

}
?>
