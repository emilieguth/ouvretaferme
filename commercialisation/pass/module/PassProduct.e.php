<?php
namespace pass;

class PassProduct extends PassProductElement {

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canSelling();

	}

}
?>
