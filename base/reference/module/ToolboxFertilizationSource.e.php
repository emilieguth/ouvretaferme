<?php
namespace reference;

/**
 * Un document publié dont le référentiel des besoins en fertilisation tire ses valeurs. Comme le reste
 * du référentiel, il ne s'écrit que par `toolbox\FertilizationLib::seedReference()` et se lit sans condition.
 */
class ToolboxFertilizationSource extends ToolboxFertilizationSourceElement {

	public function canRead(): bool {
		return TRUE;
	}

	public function canWrite(): bool {
		return FALSE;
	}

}
?>
