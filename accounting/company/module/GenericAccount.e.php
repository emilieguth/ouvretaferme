<?php
namespace company;

class GenericAccount extends GenericAccountElement {

	public function canRead(): bool {
		return TRUE;
	}

	public static function getSelection(): array {

		return parent::getSelection() + [
			'name' => new \Sql('CONCAT(class, ". ", description)'),
			'journalCode' => ['id', 'color', 'name'],
		];

	}

	public static function delegate(\Element $e, string $parentProperty): \Closure {

		return fn() => new GenericAccount(['class' => $e[$parentProperty]]);

	}

	public function fetch(\structure\Structure $eStructure = new \structure\Structure()): mixed {

		$this->expects(['class']);

		if($this['class'] === NULL) {

			return new GenericAccount();

		} else {

			return GenericAccountLib::askByClass($this['class']);

		}

	}

}
?>
