<?php
namespace util;

class FormRowTest extends \Test {

	public function testColumnsAccepted() {

		$this->assertEquals('util-fields-fill', FormUi::row(['name'])['grid']);
		$this->assertEquals('util-fields-2', FormUi::row(['name', 'season'], columns: 2)['grid']);
		$this->assertEquals('util-fields-2-1', FormUi::row(['name', 'season'], columns: [2, 1])['grid']);

	}

	public function testColumnsRefused() {

		foreach([1, 3, [1, 2], [2, 1, 1], ['2', '1'], [1 => 1, 0 => 2]] as $columns) {
			$this->assertColumnsRefused($columns);
		}

	}

	private function assertColumnsRefused(int|array $columns): void {

		try {
			FormUi::row(['name', 'season'], columns: $columns);
			$this->assertFail('Colonnes acceptées : '.json_encode($columns));
		} catch(\Exception $e) {
			$this->assertEquals('A row takes 2 or [2, 1] columns, or as many as the line holds', $e->getMessage());
		}

	}

}
?>
