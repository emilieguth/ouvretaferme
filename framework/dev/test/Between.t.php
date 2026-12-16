<?php
namespace dev;

/**
 * `BETWEEN` prend ses deux bornes en liste, `->whereCreatedAt('BETWEEN', [$from, $to])`, chacune
 * préparée comme une valeur de la colonne. Faute de cette forme, le dépôt écrivait les bornes en SQL,
 * `new \Sql($m->format($from).' AND '.$m->format($to))`, plus de cent fois.
 *
 * Lancement : dev/test package=dev file=Between
 */
class BetweenTest extends \Test {

	public function testBoundsArePreparedAsValues(): void {

		$sql = (string)\user\User::model()
			->select(['id'])
			->whereCreatedAt('BETWEEN', ['2026-01-01', "2026-12-31' OR '1"])
			->getSql();

		$this->assertTrue(str_contains($sql, "BETWEEN '2026-01-01' AND '2026-12-31\\' OR \\'1'"), 'chaque borne est échappée comme une valeur : '.$sql);

		$sql = (string)\user\User::model()
			->select(['id'])
			->whereCreatedAt('NOT BETWEEN', ['2026-01-01', '2026-12-31'])
			->getSql();

		$this->assertTrue(str_contains($sql, "NOT BETWEEN '2026-01-01' AND '2026-12-31'"), $sql);

	}

	public function testListCountsLikeTheWrittenForm(): void {

		$from = '2025-01-01 00:00:00';
		$to = '2025-12-31 23:59:59';

		$list = \user\User::model()
			->whereCreatedAt('BETWEEN', [$from, $to])
			->count();

		$written = \user\User::model()
			->whereCreatedAt('BETWEEN', new \Sql(\user\User::model()->format($from).' AND '.\user\User::model()->format($to)))
			->count();

		$this->assertEquals($written, $list);

	}

	public function testOtherShapesAreRefused(): void {

		foreach([[1], [1, 2, 3], ['from' => 1, 'to' => 2], [NULL, 2], ['', '2030-01-01'], [new \DateTime(), 'x'], [new \user\User(), new \user\User(['id' => 2])]] as $bounds) {

			try {
				\user\User::model()->whereCreatedAt('BETWEEN', $bounds)->getSql();
				$this->assertTrue(FALSE, var_export($bounds, TRUE).' devait lever');
			} catch(\Exception $e) {
				$this->assertTrue(str_contains($e->getMessage(), 'BETWEEN expects'), $e->getMessage());
			}

		}

	}

	public function testUnreadableBoundDesignatesNothing(): void {

		$this->assertTrue(str_contains((string)\user\User::model()->select(['id'])->whereId('BETWEEN', ['12abc', 20])->getSql(), '(0)'), 'un intervalle sur une borne illisible ne retient aucune ligne');
		$this->assertTrue(str_contains((string)\user\User::model()->select(['id'])->whereId('NOT BETWEEN', ['12abc', 20])->getSql(), '(1)'), 'son contraire n\'en écarte aucune');
		$this->assertTrue(str_contains((string)\user\User::model()->select(['id'])->whereId('BETWEEN', [new \user\User(['id' => 3]), 20])->getSql(), 'BETWEEN 3 AND 20'), 'un élément vaut son identifiant');

	}

}
?>
