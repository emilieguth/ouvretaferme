<?php
namespace company;

class DictionaryItemHistory extends DictionaryItemHistoryElement {

	// La table est commune au parc : une ligne ne se lit que depuis la structure qu'elle porte, l'équipe la lit
	// depuis la veille sans passer par l'élément.
	public function canRead(): bool {

		$eStructure = \structure\Structure::getConnected();

		return (
			$this['structure']->is($eStructure) and
			$eStructure->canObserveAccounting()
		);

	}

	public function canWrite(): bool {

		return (
			$this->canRead() and
			\structure\Structure::getConnected()->canManageAccounting()
		);

	}

}
?>
