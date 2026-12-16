<?php
new \sequence\CropPage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \sequence\CropLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->applyElement(function($data, \sequence\Crop $e) {
		$e['sequence'] = \sequence\SequenceLib::getById($e['sequence'])->validate('canWrite');
	})
	->quick(['yieldExpected', 'seedlingSeeds'])
	->doDelete(fn() => throw new ReloadAction());
?>
