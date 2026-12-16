<?php
namespace reference;

class WebsiteTemplateLib extends WebsiteTemplateCrud {

	public static function getAutocreate(\structure\Structure $eStructure): \Collection {

		$eStructure->expects(['type']);

		return WebsiteTemplate::model()
			->select(WebsiteTemplate::getSelection())
			->whereAutocreate(TRUE)
			->or(
				fn() => $this->whereStructureType(NULL),
				fn() => $this->whereStructureType($eStructure['type'])
			)
			->sort('position')
			->getCollection();

	}

}
?>
