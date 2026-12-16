<?php
namespace mail;

class LearningObserverUi {

	public static function getCustomizeUrl(\structure\Structure $eStructure, string $type, int $example): string {
		return '/mail/customize:create?structure='.$eStructure['id'].'&type='.$type.'&example='.$example;
	}

	/**
	 * L'e-mail que learning rend, présenté comme dans les autres panneaux qui envoient. learning est
	 * publié et ne nomme pas ce package : sans lui, le panneau n'a pas d'aperçu.
	 */
	public static function getMailExample(string $title, string $html): string {
		return new CustomizeUi()->getMailExample($title, $html);
	}

}
?>
