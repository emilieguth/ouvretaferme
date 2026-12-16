<?php
namespace media;

/**
 * Les photos de la galerie (`gallery\Photo`), rattachées à une série, une intervention ou un itinéraire.
 */
class GalleryLib extends StructureVignetteLib {

	protected function getHashesByStructure(\structure\Structure $eStructure): array {

		return \gallery\Photo::model()
			->whereStructure($eStructure)
			->getColumn('hash');

	}

}
?>
