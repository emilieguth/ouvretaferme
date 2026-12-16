<?php
namespace reference;

class Plant extends PlantElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'family' => ['name', 'fqn'],
		];

	}

	// Les espèces que les copies citent : aucun écran ni aucune API ne les écrit.
	public function canRead(): bool {
		return TRUE;
	}

	public function canWrite(): bool {
		return FALSE;
	}

}
?>
