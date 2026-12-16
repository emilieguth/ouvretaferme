<?php
namespace quotation;

class Configuration extends ConfigurationElement {

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canManage();

	}

}
?>
