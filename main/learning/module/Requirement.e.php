<?php
namespace learning;

/**
 * Une case que la personne cochait avant de s'inscrire à une formation datée. Plus lue ni écrite
 * depuis le 2026-11-06 : chaque case est devenue une question `check` de sa formation
 * (`EnrollmentQuestion::CHECK`), par `migration/2026-11-06-learning-cases-en-questions.php`. La classe
 * et son modèle restent tant que la table vit, pour que le schéma décrive la base et que la recopie
 * la lise, et partent avec son `DROP`.
 */
class Requirement extends RequirementElement {

	/**
	 * Aucune page ni l'API ne la sert plus : seule la recopie la lit, sans droit à tenir.
	 */
	public function canRead(): bool {
		return FALSE;
	}

}
?>
