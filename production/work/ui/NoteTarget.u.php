<?php
namespace work;

/**
 * Ce qu'une note montre d'une intervention à laquelle elle est rattachée (`NoteTargetLib`).
 */
class NoteTargetUi extends \note\TargetUi {

	public static function getGroup(): string {
		return s("Intervention");
	}

	public static function getLabel(\Element $eAction): string {
		return $eAction['name'];
	}

}
?>
