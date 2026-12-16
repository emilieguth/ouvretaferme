<?php
namespace fees;

class Declaration extends DeclarationElement {

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function isDeclared(): bool {

		$this->expects(['status']);

		return ($this['status'] === Declaration::DECLARED);

	}

	/**
	 * Les choix de la structure (DSN, nature, montant), le dépôt et le rattrapage par l'annuaire ne s'écrivent que sur
	 * un brouillon. Une déclaration pas encore née, que le premier choix crée, se lit comme un brouillon.
	 */
	public function acceptUpdate(): bool {

		if($this->exists() === FALSE) {
			return TRUE;
		}

		return ($this->isDeclared() === FALSE);

	}

	public function acceptReopen(): bool {

		if($this->exists() === FALSE) {
			return FALSE;
		}

		return $this->isDeclared();

	}

}
?>
