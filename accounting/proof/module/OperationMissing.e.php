<?php
namespace proof;

class OperationMissing extends OperationMissingElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'date' => OperationLib::getDateSql(),
		];

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptCreate(): bool {

		$this->expects(['hash']);

		return OperationMissingLib::isMarkable($this['hash']);

	}

	// Ni retrait, ni changement de motif sur un exercice clos (R-23, CL-74)
	public function acceptUpdate(): bool {

		$this->expects(['date']);

		return ProofLib::isClosedDate($this['date']) === FALSE;

	}

	public function acceptDelete(): bool {
		return $this->acceptUpdate();
	}

	public static function properties(\PropertyList $l): void {

		$l->property('reasonText')
			->addAfterCheck('required', function(?string &$reasonText, \PropertyList $l): bool {

				if($l->isBuilt('reason') === FALSE) {
					return TRUE;
				}

				if($this['reason'] !== OperationMissing::OTHER) {
					$reasonText = NULL;
					return TRUE;
				}

				return ($reasonText !== NULL);

			});

	}

}
?>
