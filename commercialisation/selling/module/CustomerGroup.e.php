<?php
namespace selling;

class CustomerGroup extends CustomerGroupElement {

	public function canRead(): bool {
		return $this->canWrite();
	}

	public function canWrite(): bool {
		$this->expects(['structure']);
		return $this['structure']->canManage();
	}


	public static function properties(\PropertyList $l): void {

		$l->property('name')
			->addAfterCheck('comma', function(string $name): bool {
				return str_contains($name, ',') === FALSE;
			});

	}

}
?>