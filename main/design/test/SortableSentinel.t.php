<?php
namespace design;

/**
 * Test-sentinelle : une liste qu'on range à la poignée s'arme par le socle, `\main\SortUi` pour une
 * liste qui enregistre son ordre, `\main\FormRowsUi` pour des lignes de formulaire, et non par un
 * `new Sortable(` écrit dans le script d'un package. Chaque package qui armait le sien avait sa façon
 * d'envoyer l'ordre, et aucune ne reprenait l'ordre enregistré après un refus : l'écran gardait un
 * ordre que la base n'avait pas.
 *
 * Seul `main/main/static/js/sort.js` construit un Sortable, et la bibliothèque elle-même
 * (`framework/util/static/lib/`) n'est pas lue. Les scripts qui en construisent encore sont déclarés,
 * par nombre d'appels, avec ce qui les tient hors du socle.
 *
 * Ce qu'elle ne voit pas : un glisser sans Sortable (le plan des jardins, `production/map/static/js/plan.js`,
 * et la bande d'un itinéraire, `flow.js`), et un appel remplacé par un autre dans le même fichier, dont
 * le nombre ne change pas. Seuls les scripts que git suit sont lus (`\dev\SentinelLib::getFiles()`).
 *
 * Lancement : dev/test package=design file=SortableSentinel
 */
class SortableSentinelTest extends \dev\SentinelTest {

	const RULE = 'sortable';

	const SOCLE = 'main/main/static/js/sort.js';

	const LIBRARY = 'framework/util/static/lib/';

	/**
	 * Les scripts qui construisent encore un Sortable, par nombre d'appels.
	 */
	const DECLARED = [
		// Un arbre, dont un bloc passe d'une liste à l'autre
		'base/block/static/js/block.js' => 3,
		// Le passage d'une colonne à l'autre, qui poste des noms
		'base/dashboard/static/js/preference.js' => 2,
		// Deux listes jumelles, aux colonnes figées
		'base/product/static/js/variant.js' => 1,
		// Une liste simple, à passer à \main\SortUi
		'commercialisation/shop/static/js/share.js' => 1,
		// Deux niveaux, salons et espaces
		'community/forum/static/js/organize.js' => 2,
		// Des lignes de formulaire avec un minimum, à passer à \main\FormRowsUi
		'community/forum/static/js/poll.js' => 1,
		// Les médias d'une figure : framework/ ne dépend pas de main
		'framework/editor/static/js/editor.js' => 2,
		// Un menu à deux niveaux
		'main/website/static/js/manage.js' => 1,
		// Il poste un déplacement, la ligne et sa suivante, et non une liste
		'production/planning/static/js/planning.js' => 1,
		// Il ne poste que les lignes allumées
		'production/series/static/js/dashboard.js' => 1,
		// Des numéros postés avec le formulaire, aux colonnes figées
		'production/series/static/js/series.js' => 1,
	];

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.js') as $file => $path) {

			if($file === self::SOCLE or str_starts_with($file, self::LIBRARY)) {
				continue;
			}

			$this->addFound(self::RULE, $file, self::findSortables(file_get_contents($path)));

		}

	}

	/**
	 * Les lignes qui construisent un Sortable. Une ligne de commentaire ne compte pas : vider les
	 * commentaires d'un script entier se tromperait sur un `/*` écrit dans une chaîne ou une
	 * expression régulière, et effacerait la suite du fichier.
	 *
	 * @return int[]
	 */
	private static function findSortables(string $js): array {

		$found = [];

		foreach(explode("\n", $js) as $position => $line) {

			if(preg_match('/^\s*(\/\/|\/\*|\*)/', $line) === 1) {
				continue;
			}

			$count = preg_match_all('/\bnew\s+Sortable\s*\(|\bSortable\s*\.\s*create\s*\(/', $line);

			for($call = 0; $call < $count; $call++) {
				$found[] = $position + 1;
			}

		}

		return $found;

	}

	public function testDetector(): void {

		$js = <<<'JS'
			new Sortable(node, {});
			Sortable.create(node, {});
			// new Sortable(node)
			if(Sortable.get(node)) {}
			const sortable = new  Sortable (node);
			 * Sortable.create(node)
			MainSort.create(node, '[data-sort-id]');
			JS;

		$this->assertEquals([1, 2, 5], self::findSortables($js));

	}

	public function testSortable(): void {
		$this->assertRatchet(self::RULE, self::DECLARED, 'un Sortable construit hors du socle (le code fait foi : une liste qui enregistre son ordre s\'arme par \\main\\SortUi::getAttributes(), des lignes de formulaire par \\main\\FormRowsUi::getAttributes())');
	}

}
?>
