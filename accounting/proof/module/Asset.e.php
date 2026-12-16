<?php
namespace proof;

class Asset extends AssetElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'proof' => Proof::getLinkSelection(),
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

	// Un document de l'immobilisation ne justifie aucune écriture : aucun exercice clos ne le fige.
	public function acceptDelete(): bool {
		return new Proof()->acceptCreate();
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

		$l->property('asset')
			->addAfterCheck('empty', function(\asset\Asset &$eAsset): bool {

				$eAsset = \asset\AssetLib::getById($eAsset);

				return $eAsset->exists();

			})
			->addAfterCheck('already', function(\asset\Asset $eAsset, \PropertyList $l): bool {

				if($l->isBuilt('proof') === FALSE) {
					return TRUE;
				}

				return AssetLib::exists($this['proof'], $eAsset) === FALSE;

			});

	}

}
?>
