<?php
namespace plant;

/**
 * Ce qu'une note montre d'une espèce à laquelle elle est rattachée (`NoteTargetLib`).
 */
class NoteTargetUi extends \note\TargetUi {

	public static function getGroup(): string {
		return s("Espèce");
	}

	public static function getLabel(\Element $ePlant): string {
		return $ePlant['name'];
	}

	public static function getIcon(\Element $ePlant): ?string {
		return PlantUi::hasVignette($ePlant['fqn']) ? PlantUi::getVignetteHref($ePlant['fqn']) : NULL;
	}

	public static function getUrl(\Element $ePlant): ?string {
		return PlantUi::url($ePlant);
	}

}
?>
