<?php
namespace reference;

class WorkCategoryLib extends WorkCategoryCrud {

	public static function getAll(): \Collection {

		return WorkCategory::model()
			->select(WorkCategory::getSelection())
			->getCollection(index: 'id');

	}

}
?>
