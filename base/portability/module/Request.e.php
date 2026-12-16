<?php
namespace portability;

class Request extends RequestElement {

	// L'état que `RequestLib::fillStatus()` pose sur la ligne, jamais écrit en base : il se déduit de la ligne et
	// de la tâche qui la porte.
	const NONE = 'none';
	const PREPARING = 'preparing';
	const READY = 'ready';
	const FAILED = 'failed';

	// L'archive porte toutes les données de la structure, comptes de l'équipe compris : celles que seul le
	// propriétaire voit
	public function canRead(): bool {

		$this->expects(['structure']);

		return $this['structure']->canPersonalData();

	}

	/**
	 * Une archive se prépare de nouveau quand aucune ne l'est déjà : deux demandes pendant la préparation
	 * n'en font qu'une, et une archive prête ou échouée se remplace.
	 */
	public function acceptRequest(): bool {

		$this->expects(['status']);

		return ($this['status'] !== self::PREPARING);

	}

}
?>
