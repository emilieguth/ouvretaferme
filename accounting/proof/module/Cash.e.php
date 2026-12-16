<?php
namespace proof;

class Cash extends CashElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'proof' => Proof::getLinkSelection(),
			'cash' => ['register' => ['color', 'paymentMethod' => ['name']], 'position', 'date', 'amountIncludingVat', 'description', 'source', 'type', 'status', 'accountingHash'],
		];

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptCreate(): bool {
		return new Proof()->acceptCreate();
	}

	// Détacher vaut dans les deux offres (CL-53, décidé le 2026-10-03), et plus du tout hors offre
	// (CL-44) : en Gestion, le justificatif déjà effacé se détache sans son fichier et se rattache
	// ailleurs. Seul le passé ne se réécrit pas : un rattachement d'un exercice clos reste (R-23),
	// alors que rattacher y reste permis (CL-49).
	public function acceptDelete(): bool {

		$this->expects(['cash' => ['date']]);

		return (
			new Proof()->acceptCreate() and
			ProofLib::isClosedDate($this['cash']['date']) === FALSE
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('proof')
			->addAfterCheck('empty', function(Proof &$eProof): bool {

				$eProof = ProofLib::getById($eProof);

				return $eProof->exists();

			})
			->addAfterCheck('attach', function(Proof $eProof): bool {
				return ($eProof->exists() === FALSE or $eProof->acceptAttach());
			});

		$l->property('cash')
			->addAfterCheck('empty', function(\cash\Cash &$eCash): bool {

				$eCash = \cash\CashLib::getById($eCash, ['id', 'date', 'status']);

				return $eCash->exists();

			})
			->addAfterCheck('attachable', function(\cash\Cash $eCash): bool {
				return CashLib::isAttachable($eCash);
			})
			->addAfterCheck('already', function(\cash\Cash $eCash, \PropertyList $l): bool {

				if($l->isBuilt('proof') === FALSE) {
					return TRUE;
				}

				return CashLib::exists($this['proof'], $eCash) === FALSE;

			});

	}

}
?>
