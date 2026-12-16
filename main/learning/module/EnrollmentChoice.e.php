<?php
namespace learning;

/**
 * Un choix d'une question d'inscription à choix unique ou multiples. Une réponse en copie le
 * libellé (`EnrollmentAnswer::value`) : modifier ou retirer un choix ne change aucune réponse donnée.
 */
class EnrollmentChoice extends EnrollmentChoiceElement {

	/**
	 * Un choix se lit et s'écrit avec sa question. `canWrite()` retombe ici.
	 */
	public function canRead(): bool {

		$this->expects(['question']);

		return $this['question']->canRead();

	}

}
?>
