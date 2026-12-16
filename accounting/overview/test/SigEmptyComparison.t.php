<?php
namespace overview;

/**
 * Rendu du tableau des soldes intermédiaires de gestion quand un des deux exercices n'a aucune
 * écriture.
 *
 * `SigLib::compute()` rend un tableau **vide** dans ce cas, pas un tableau de zéros : aucune clé de
 * compte n'y existe. La vue sait déjà écarter l'exercice affiché quand il est vide, mais pas celui
 * auquel on le compare, qui arrivait tel quel jusqu'à `getTBody()`. La page tombait alors sur
 * « Undefined array key "chiffre-affaires" », puis sur un TypeError, `getComparison()` attendant
 * deux float (cas vu en production sur /1890/exercice/1/etats-financiers/sig).
 *
 * Test de rendu pur : aucune base, les valeurs sont injectées telles que `compute()` les produit.
 *
 * Lancement : dev/test package=overview file=SigEmptyComparison
 */
class SigEmptyComparisonTest extends \Test {

	private const YEAR_CURRENT = 12;
	private const YEAR_COMPARISON = 11;

	private function financialYearCurrent(): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			'id' => self::YEAR_CURRENT,
			'startDate' => '2026-01-01',
			'endDate' => '2026-12-31',
		]);

	}

	private function financialYearComparison(): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			'id' => self::YEAR_COMPARISON,
			'startDate' => '2025-01-01',
			'endDate' => '2025-12-31',
		]);

	}

	/**
	 * Un exercice renseigné, sous la forme rendue par `SigLib::compute()` : toutes les clés
	 * présentes, et des montants qui arrivent de SQL en chaînes.
	 */
	private function values(float $amount): array {

		$values = [];

		foreach(SigLib::ACCOUNTS_ORDER as $account) {
			$values[$account] = number_format($amount, 2, '.', '');
		}

		return $values;

	}

	private function render(array $values, string $for = 'web'): string {

		return new SigUi()->getTBody(
			$this->financialYearCurrent(),
			$this->financialYearComparison(),
			$values,
			$for,
		);

	}

	/** Le cas de production : l'exercice de comparaison n'a aucune écriture. */
	public function testEmptyComparisonRenders(): void {

		$h = $this->render([
			self::YEAR_CURRENT => $this->values(1000),
			self::YEAR_COMPARISON => [],
		]);

		$this->assertDiffer('', $h, 'le tableau est rendu malgré la comparaison vide');

	}

	/** Même absence côté exercice affiché : la clé peut manquer tout autant. */
	public function testEmptyCurrentRenders(): void {

		$h = $this->render([
			self::YEAR_CURRENT => [],
			self::YEAR_COMPARISON => $this->values(1000),
		]);

		$this->assertDiffer('', $h, 'le tableau est rendu malgré un exercice affiché vide');

	}

	/** Les deux exercices absents des valeurs : la vue ne doit pas non plus se rompre. */
	public function testNoValuesAtAllRenders(): void {

		$h = $this->render([]);

		$this->assertDiffer('', $h, 'le tableau est rendu sans aucune valeur');

	}

	/**
	 * Le PDF ajoute des lignes de report qui lisaient les mêmes clés sans défaut : elles tombaient
	 * sur la même erreur, et le tableau papier est justement ce qu'on envoie au comptable.
	 */
	public function testEmptyComparisonRendersInPdf(): void {

		$h = $this->render([
			self::YEAR_CURRENT => $this->values(1000),
			self::YEAR_COMPARISON => [],
		], 'pdf');

		$this->assertTrue(str_contains($h, 'sig-category-name'), 'le tableau PDF est rendu malgré la comparaison vide');

	}

	/**
	 * Contrôle du contrôle : sans lui, un test vert ne dirait pas si le tableau calcule encore
	 * quelque chose. Exercice comparé antérieur, 1 000 contre 800, soit +200 et +25 %.
	 */
	public function testComparisonStillComputesVariation(): void {

		$h = $this->render([
			self::YEAR_CURRENT => $this->values(1000),
			self::YEAR_COMPARISON => $this->values(800),
		]);

		$this->assertTrue(str_contains($h, '200'), 'la variation en valeur est calculée');
		$this->assertTrue(str_contains($h, '25'), 'la variation en pourcentage est calculée');

	}

}
?>
