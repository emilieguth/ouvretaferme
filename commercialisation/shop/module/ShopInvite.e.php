<?php
namespace shop;

class ShopInvite extends ShopInviteElement {

	public function canRead(): bool {
		return $this['structure']->canManage();
	}

}
?>
