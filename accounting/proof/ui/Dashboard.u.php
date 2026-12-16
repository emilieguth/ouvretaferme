<?php
namespace proof;

/**
 * Le libellé du raccourci des justificatifs, et son but dans la grille de démarrage de l'accueil du compte.
 */
class DashboardUi {

	public function getTitle(string $name): string {

		return match($name) {
			'proof-shortcut' => s("Déposer mes justificatifs")
		};

	}

	public function getUrlLabel(string $name): string {
		return '';
	}

	public function render(string $name, \structure\Structure $eStructure, array $values): string {

		return match($name) {
			'proof-shortcut' => s("Justificatifs")
		};

	}

}
?>
