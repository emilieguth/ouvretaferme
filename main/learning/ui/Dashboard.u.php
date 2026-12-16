<?php
namespace learning;

/**
 * Ce que les formations montrent au Bureau : les cartes des formations à la comptabilité dans
 * Ouvretaferme, au bouton de l'univers.
 */
class DashboardUi {

	public function getTitle(string $name): string {

		return match($name) {
			'learning-training' => s("Apprendre à tenir sa comptabilité sur Ouvretaferme")
		};

	}

	public function getUrlLabel(string $name): string {
		return s("Voir les tutoriels");
	}

	public function render(string $name, \structure\Structure $eStructure, array $values): string {

		return match($name) {
			'learning-training' => $this->getTraining($values)
		};

	}

	private function getTraining(array $courses): string {

		$h = '<p class="util-annotation">'.DateUpcomingUi::getHighlightSubtitle().'</p>';
		$h .= new DateUpcomingUi()->getHighlightCards($courses);

		return $h;

	}

}
?>
