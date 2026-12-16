<?php
namespace taxReturn;

class EntryUi {

	public static function p(string $property): \PropertyDescriber {

		$d = Entry::model()->describer($property, [
			'label' => s("Libellé"),
			'value' => s("Montant"),
			'workforce' => s("Effectif moyen"),
		]);

		switch($property) {

			case 'value' :
				$d->unit = s("€");
				break;

		}

		return $d;

	}

}
?>
