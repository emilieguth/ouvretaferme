<?php
namespace media;

class PlantVignetteLib extends StructureVignetteLib {

	public function buildElement(): \plant\Plant {

		$eStructure = $this->connectStructure(fn(\structure\Structure $eStructure) => $eStructure->canManage());

		$ePlant = POST('id', 'plant\Plant');

		if(
			$ePlant->empty() or
			\plant\Plant::model()
				->select(['vignette', 'structure', 'fqn'])
				->whereStructure($eStructure)
				->get($ePlant) === FALSE
		) {
			throw new \NotExistsAction('Plant');
		}

		if($ePlant->isOwner() === FALSE) {
			throw new \NotAllowedAction();
		}

		return $ePlant;

	}

	protected function getHashesByStructure(\structure\Structure $eStructure): array {

		return \plant\Plant::model()
			->whereStructure($eStructure)
			->whereVignette('!=', NULL)
			->getColumn('vignette');

	}

}
?>
