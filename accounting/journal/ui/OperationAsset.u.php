<?php
namespace journal;

Class OperationAssetUi {

	public static function p(string $property): \PropertyDescriber {

		$d = Operation::model()->describer($property, [
			'operation' => s("Écriture comptable"),
			'asset' => s("Immobilisation ou subvention")
		]);

		switch($property) {

			case 'asset':
				$d->autocompleteBody = function() {
					return [
					];
				};
				new \asset\AssetUi()->query($d, GET('structure', 'structure\Structure'), action: 'attach');
				break;


		}

		return $d;

	}
}
