<?php
namespace dev;

/**
 * Une requête avec jointure rend sa jointure même quand sa lecture lève.
 *
 * `Xxx::model()` est un singleton : une jointure qui survit à une lecture avortée s'ajoute à la
 * requête suivante du même module, puis à la suivante, et la requête grossit à chaque appel sans
 * que rien ne lève. Le défaut ne se voit que si un appelant rattrape l'exception, ce qui est le
 * cas d'un `try` autour d'une lecture ou d'une boucle sur le parc qui continue après une erreur.
 *
 * La lecture est forcée à lever par une condition de jointure sur une colonne qui n'existe pas.
 * Chaque cas part d'un modèle neuf, pour ne rien laisser au singleton des autres tests, et lit ce
 * qu'il reste de la requête par `getSql()`, qui rend le SQL de la prochaine lecture.
 *
 * Lancement : dev/test package=dev file=JoinReset
 */
class JoinResetTest extends \Test {

	private function model(): \selling\ItemModel {

		return new \selling\ItemModel()
			->select(['id'])
			->join(\selling\Sale::model(), 'm2.absentColumn = m1.sale');

	}

	private function assertJoinReset(\selling\ItemModel $mItem, string $method): void {

		$sql = (string)$mItem
			->select('id')
			->whereId(0)
			->getSql();

		$this->assertFalse(str_contains($sql, 'JOIN'), $method."() a laissé sa jointure à la requête suivante : ".$sql);

	}

	private function assertThrows(\Closure $read): void {

		$thrown = FALSE;

		try {
			$read();
		} catch(\Exception) {
			$thrown = TRUE;
		}

		$this->assertTrue($thrown, "la lecture lève, sans quoi ce test n'éprouve rien");

	}

	public function testGetCollection(): void {

		$mItem = $this->model();
		$this->assertThrows(fn() => $mItem->getCollection(0, 1));
		$this->assertJoinReset($mItem, 'getCollection');

	}

	public function testGet(): void {

		$mItem = $this->model();
		$this->assertThrows(fn() => $mItem->get());
		$this->assertJoinReset($mItem, 'get');

	}

	public function testRecordset(): void {

		$mItem = $this->model();
		$this->assertThrows(function() use($mItem) {
			foreach($mItem->recordset()->getCollection(0, 1) as $value) {
			}
		});
		$this->assertJoinReset($mItem, 'recordset');

	}

}
?>
