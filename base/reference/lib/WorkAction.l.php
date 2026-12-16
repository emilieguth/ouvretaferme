<?php
namespace reference;

class WorkActionLib extends WorkActionCrud {

	public static function getAll(): \Collection {

		return WorkAction::model()
			->select(WorkAction::getSelection())
			->getCollection(index: 'id');

	}

}
?>
