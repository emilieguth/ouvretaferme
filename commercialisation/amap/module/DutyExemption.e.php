<?php
namespace amap;

class DutyExemption extends DutyExemptionElement {

	/** La dispense se pose et se retire par le bureau de l'AMAP, seul compte à qui elle se lit. */
	public function canRead(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

}
?>
