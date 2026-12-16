<?php
namespace company;

class DictionaryItemStructure extends DictionaryItemStructureElement {

	// La table est commune au parc : une ligne ne se lit et ne s'écrit que depuis la structure qu'elle porte.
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
