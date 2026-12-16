<?php
namespace media;

/**
 * Les images des sites internet. Un site et ses pages vivent dans la base de leur structure : un élément ne s'y retrouve
 * pas sans elle, et le ménage parcourt les bases.
 */
abstract class WebsiteMediaLib extends MediaLib {

	public function clean(): bool {

		\structure\StructureLib::keepConnection(function() {

			foreach(\reference\WebsiteDomainLib::getStructureIds() as $structureId) {

				\structure\StructureLib::connectDatabase(new \structure\Structure(['id' => $structureId]), migrate: FALSE);

				parent::clean();

			}

		});

		return TRUE;

	}

}
?>
