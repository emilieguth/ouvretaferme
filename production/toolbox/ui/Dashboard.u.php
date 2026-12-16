<?php
namespace toolbox;

/**
 * Le libellé des raccourcis de la Boîte à outils, celui de la carte de chaque outil.
 */
class DashboardUi {

	public function getTitle(string $name): string {
		return '';
	}

	public function getUrlLabel(string $name): string {
		return '';
	}

	public function render(string $name, \structure\Structure $eStructure, array $values): string {

		return match($name) {
			'toolbox-shortcut' => ToolUi::getName($values['tool'])
		};

	}

}
?>
