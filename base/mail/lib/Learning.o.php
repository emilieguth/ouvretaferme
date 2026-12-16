<?php
namespace mail;

class LearningObserverLib {

	/**
	 * @return array{0: ?string, 1: ?string} le titre et le texte que le réseau a écrits, ou rien
	 */
	public static function getMailTemplate(\structure\Structure $eStructure, string $type): array {

		$eCustomize = CustomizeLib::getByType($eStructure, $type);

		if($eCustomize->empty()) {
			return [NULL, NULL];
		}

		return [$eCustomize['subject'], $eCustomize['template']];

	}

}
?>
