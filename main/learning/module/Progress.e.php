<?php
namespace learning;

class Progress extends ProgressElement {

	public function canRead(): bool {

		$this->expects(['user']);

		return $this['user']->isOnline();

	}

	/**
	 * Seule une leçon déclarée suivie à la main se retire. Une ligne qu'un quiz a touchée ne se retire
	 * pas, que la leçon soit encore au quiz ou que l'équipe l'ait retiré : rouverte, une réussite se
	 * perdrait et le stagiaire referait le quiz. Le score suffit à la reconnaitre : chaque tentative
	 * l'écrit (`ProgressLib::attempt()`) avant toute réussite (`Progress::QUIZ`).
	 */
	public function acceptUndo(): bool {

		$this->expects(['score']);

		return ($this['score'] === NULL);

	}

}
?>
