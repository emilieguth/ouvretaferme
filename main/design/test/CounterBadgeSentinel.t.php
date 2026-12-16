<?php
namespace design;

/**
 * Un nombre se pose en `util-counter`, jamais en `badge` (skill `ui`, « Conventions de
 * l'interface »). Un badge dit un état qu'on lit ; un compteur dit combien il en reste, et la
 * convention des compteurs additionnés ne se tient que s'ils ont tous la même forme.
 *
 * Un badge compte quand son contenu commence par un nombre calculé : `->count()`, `count(`, un
 * `p(…)`, qui par construction dépend d'un nombre, une variable `$count` ou `$nXxx` ; ou quand le JS
 * des actions groupées y écrit le nombre d'éléments cochés, ce que demande un attribut
 * `data-batch-…="count"` (`framework/util/static/js/batch.js`). Un contenu posé à la ligne qui suit
 * la balise ouvrante est lu aussi. Un `badge-dot` est un état et n'est pas compté.
 *
 * L'existant est déclaré fichier par fichier, en nombre, et ne peut que baisser. Il est pris sur
 * `origin/main` à `7cc5d8130` le 2026-10-27, en jouant ce détecteur sur l'arbre extrait par
 * `git archive 7cc5d8130`, jamais sur l'arbre de travail.
 *
 * Un gabarit de `view/` sans suffixe `.v.php` est lu comme une vue : il rend du markup de la même
 * façon.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - un nombre préparé dans une variable au nom libre, comme `$articles` dans `selling\ItemUi` ;
 * - un nombre rendu par un appel de méthode, comme `getMapRemaining()` dans `map\PlanUi` ;
 * - un nombre écrit en JavaScript dans le badge, comme le `data-label` des filtres de l'omnibox ou
 *   le `data-cashflow-total` des actions groupées de `bank\CashflowUi` ;
 * - un nombre littéral écrit dans le texte.
 *
 * Lancement : dev/test package=design file=CounterBadgeSentinel
 */
class CounterBadgeSentinelTest extends \dev\SentinelTest {

	const RULE = 'counterBadge';

	const DECLARED = [
		'accounting/invoicing/ui/Line.u.php' => 1,
		'accounting/journal/ui/OperationRead.u.php' => 2,
		'base/dashboard/ui/Dashboard.u.php' => 1,
		'base/hr/ui/Recap.u.php' => 1,
		'commercialisation/amap/ui/Contract.u.php' => 2,
		// Le rang d'arrivée d'une demande (« 3e arrivée ») qualifie la demande et ne compte rien : un badge, dont le p()
		// ne choisit que l'ordinal (décidé le 2026-12-14)
		'commercialisation/amap/ui/MembershipRequest.u.php' => 1,
		'commercialisation/amap/ui/Subscription.u.php' => 1,
		// « N sans rendement » est un état dont le nombre fait partie du libellé, et la pastille le couvre entier (décidé le 2026-12-01)
		'production/plant/ui/Forecast.u.php' => 1,
	];

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(self::isPresentation($file) === FALSE and str_contains($file, '/view/') === FALSE) {
				continue;
			}

			$this->addFound(self::RULE, $file, self::findCounter(explode("\n", file_get_contents($path))));

		}

	}

	/**
	 * Une ligne est relevée autant de fois qu'elle porte de badges qui comptent.
	 *
	 * @param string[] $lines
	 * @return int[]
	 */
	private static function findCounter(array $lines): array {

		$badge = 'class="(?=[^"]*(?<![\w-])badge(?![\w-]))(?![^"]*badge-dot)[^"]*"';
		$number = '(?:p\(|\$\w+(?:\[[^\]]*\])*->count\(\)|count\(|\$(?:n[A-Z]\w*|count)\s*\.)';

		$found = [];

		foreach($lines as $position => $line) {

			$count = preg_match_all('/'.$badge.'[^>]*>\'\s*\.\s*'.$number.'/', $line);
			$count += preg_match_all('/'.$badge.'[^>]*data-batch-[a-z-]+="[^"]*count/', $line);

			// Une balise ouvrante qui finit la ligne reçoit son contenu à l'instruction suivante.
			if(preg_match('/'.$badge.'[^>]*>\';\s*$/', $line)) {

				$next = self::nextLine($lines, $position);

				if(preg_match('/^\s*\$\w+ \.= '.$number.'/', $next)) {
					$count++;
				}

			}

			for($i = 0; $i < $count; $i++) {
				$found[] = $position + 1;
			}

		}

		return $found;

	}

	/**
	 * @param string[] $lines
	 */
	private static function nextLine(array $lines, int $position): string {

		for($next = $position + 1; $next < count($lines); $next++) {

			if(trim($lines[$next]) !== '') {
				return $lines[$next];
			}

		}

		return '';

	}

	public function testDetectors(): void {

		$lines = explode("\n", <<<'HTML'
			$h .= '<span class="badge badge-primary">'.$cSale->count().'</span>';
			$h .= '<span class="badge badge-info">'.p("{value} absent", "{value} absents", $absents).'</span>';
			$h .= '<span class="badge badge-danger">'.$count.'</span> <span class="badge">'.count($lines).'</span>';
			$h .= '<span class="batch-item-count badge badge-primary" data-batch-contains="count"></span>';
			$h .= '<span class="badge badge-primary" data-batch-test="accept" data-batch-contains="count"></span>';
			$h .= '<span class="badge badge-info">'.p("Dernière place", "{value} dernières places", $n).'</span>';
			$h .= '<div class="badge badge-primary">';

				$h .= p("{value} structure", "{value} structures", $nStructure);
			$h .= '</div>';
			$h .= '<span class="util-counter">'.$cSale->count().'</span>';
			$h .= '<span class="badge badge-success badge-dot">'.$nSale.'</span>';
			$h .= '<span class="badge badge-primary">'.s("Provisoire").'</span>';
			$h .= '<span class="btn-badge">'.$nSale.'</span>';
			$h .= '<div class="badge badge-primary">';
				$h .= s("Provisoire");
			$h .= '</div>';
			$h .= '<span class="batch-item-count">'.$nSale.'</span>';
			HTML);

		$this->assertEquals([1, 2, 3, 3, 4, 5, 6, 7], self::findCounter($lines));

	}

	public function testCounterBadge(): void {
		$this->assertRatchet(self::RULE, self::DECLARED, 'nombre posé dans un badge (le code fait foi : un nombre est un util-counter, util-counter-solid quand le fond bouge, util-counter-danger pour une alerte ; un fichier neuf ne se déclare pas)');
	}

}
?>
