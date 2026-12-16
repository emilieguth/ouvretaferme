<?php
namespace amap;

class RemindStop extends RemindStopElement {

	/**
	 * Une ligne s'écrit et se retire par la clé signée du pied de l'e-mail, sans compte connecté : la
	 * page vérifie la clé, pas un droit. Le bureau de l'AMAP est le seul compte à qui elle se lit.
	 */
	public function canRead(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

}
?>
