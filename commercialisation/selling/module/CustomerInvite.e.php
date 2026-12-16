<?php
namespace selling;

class CustomerInvite extends CustomerInviteElement {

	public function canRead(): bool {
		return $this['structure']->canSelling();
	}

}
?>
