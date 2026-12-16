<?php
namespace learning;

/**
 * Le niveau qu'une personne se donne sur un objectif de la formation, à un moment : au départ
 * (`BEFORE`), à l'inscription ou par le lien de son e-mail, et à l'arrivée (`AFTER`). Une réponse
 * par inscription, objectif et moment. Elle garde le libellé de l'objectif du jour où elle a été
 * donnée, que l'export rend quand l'objectif a été retouché depuis.
 */
class ObjectiveAnswer extends ObjectiveAnswerElement {

	/**
	 * Une réponse se lit par l'équipe du réseau qui encadre la date, comme son inscription.
	 */
	public function canRead(): bool {

		$this->expects(['objective']);

		return $this['objective']->canRead();

	}

}
?>
