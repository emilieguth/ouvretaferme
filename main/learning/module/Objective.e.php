<?php
namespace learning;

/**
 * Un objectif de la formation, ce que la personne saura faire. La liste est la seule source des
 * objectifs dès sa première pose (`Course::isObjectivesListed()`) : la fiche, l'attestation de
 * présence et les cartes du catalogue la lisent dans l'ordre de `position`.
 */
class Objective extends ObjectiveElement {

	/**
	 * Une liste se tient d'un coup d'œil, sur la fiche comme sur l'attestation.
	 */
	const MAX = 20;

	public function canRead(): bool {

		$this->expects(['course']);

		return $this['course']->canRead();

	}

}
?>
