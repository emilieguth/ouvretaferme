<?php
namespace media;

class StructureLogoUi extends MediaUi {

	protected bool $crop = TRUE;

	/**
	 * Le logo déposé seul : une caméra qui montrerait le dessin d'une structure sans logo laisserait
	 * croire qu'elle en a déjà déposé un.
	 */
	protected function getCameraContent(\Element $eElement, int|string|null $size = NULL, int|string|null $width = NULL, int|string|null $height = NULL): string {
		return \structure\StructureUi::getRealLogo($eElement, $size);
	}

}
?>
