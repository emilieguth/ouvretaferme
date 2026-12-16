<?php
namespace cash;

/**
 * L'intérieur de la carte des cahiers de caisse sur l'accueil d'une structure.
 *
 * Le cadre, le titre, l'icône de l'univers, le geste de pied et l'emplacement d'un bloc lourd sont au
 * socle (`base/dashboard/ui/Dashboard.u.php`). Tout ce qui suit se compose des rangs du système
 * de design (`util-rows`, `util-vignette`, `util-calendar`, `util-dot`) : aucune feuille n'est chargée.
 */
class DashboardUi {

	public function getTitle(string $name): string {

		return match($name) {
			'cash-registers' => s("Cahiers de caisse")
		};

	}

	public function getUrlLabel(string $name): string {

		return match($name) {
			'cash-registers' => s("Voir les cahiers")
		};

	}

	public function render(string $name, \structure\Structure $eStructure, array $values): string {

		return match($name) {
			'cash-registers' => $this->getRegisters($values)
		};

	}

	/**
	 * Un rang par cahier (L130, décidé le 2026-10-31) : la date de sa dernière clôture en pastille de
	 * calendrier, un tiret s'il n'a jamais été clôturé, puis son nom après un rond de sa couleur, et son
	 * solde à droite. Un cahier en retard porte l'accent « à faire », que la pastille prend. Un rang ne
	 * se clique pas, le pied du bloc mène aux cahiers.
	 */
	private function getRegisters(array $values): string {

		$rows = '';

		foreach($values['registers'] as $register) {

			$method = '<span class="util-dot" style="--util-dot: '.$register['color'].'"></span>'.encode($register['method']);

			$cells = \main\DesignUi::getVignette('div', \util\DateUi::calendar($register['closedAt']), '<span>'.$method.'</span>', truncate: TRUE);
			$cells .= '<div><b>'.\util\TextUi::money($register['balance']).'</b></div>';

			$rows .= \main\DesignUi::getRow('div', $cells, $register['late'] ? 'util-deck-accent-todo' : '');

		}

		return \main\DesignUi::getRows($rows);

	}

}
?>
