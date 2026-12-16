<?php
namespace journal;

Class OperationCashflowUi {

	public static function p(string $property): \PropertyDescriber {

		$d = Operation::model()->describer($property, [
			'operation' => s("Écriture comptable"),
			'cashflow' => s("Opération bancaire")
		]);

		switch($property) {

			case 'operation':
				$d->autocompleteBody = function() {
					return [
					];
				};
				new OperationWriteUi()->query($d, GET('structure', 'structure\Structure'), new \bank\Cashflow());
				break;


		}

		return $d;

	}
}
