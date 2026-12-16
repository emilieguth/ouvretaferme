<?php
namespace account;

class AncillaryMove extends AncillaryMoveElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'account' => Account::getSelection(),
			'createdBy' => ['id', 'firstName', 'lastName'],
		];

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	// Un déplacement annulé ne se rejoue pas : ce qu'il remettait sur le compte parent y est déjà
	public function acceptCancel(): bool {

		return (
			Account::isAncillaryWritable() and
			$this['status'] === AncillaryMove::DONE
		);

	}

}
?>
