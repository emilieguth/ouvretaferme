<?php
namespace media;

class ToolVignetteLib extends StructureVignetteLib {

	public function buildElement(): \work\Tool {

		$eStructure = $this->connectStructure(fn(\structure\Structure $eStructure) => $eStructure->canManage());

		$eTool = POST('id', 'work\Tool');

		if(
			$eTool->empty() or
			\work\Tool::model()
				->select(['vignette', 'structure', 'routineName'])
				->whereStructure($eStructure)
				->get($eTool) === FALSE
		) {
			throw new \NotExistsAction('Tool');
		}

		if($eTool->canWrite() === FALSE) {
			throw new \NotAllowedAction();
		}

		return $eTool;

	}

	protected function getHashesByStructure(\structure\Structure $eStructure): array {

		return \work\Tool::model()
			->whereStructure($eStructure)
			->whereVignette('!=', NULL)
			->getColumn('vignette');

	}

}
?>
