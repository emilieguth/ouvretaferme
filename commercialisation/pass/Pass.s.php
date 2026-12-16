<?php
namespace pass;

class PassSetting extends \Settings {

	/**
	 * Les structures où les abonnements sont ouverts, en dev comme en production, le temps qu'ils sortent
	 * (décidé le 2026-11-29). La fonctionnalité Abonnements et l'offre Gestion s'y ajoutent : elles disent ce
	 * que la structure a choisi, cette liste dit à qui le package se montre.
	 */
	#[\ClosedSource]
	const array STRUCTURES = [];

	/**
	 * Les structures que `isActive()` lit, `STRUCTURES` hors des tests : une propriété et non la constante, pour
	 * qu'un test ouvre la structure de son décor et joue une route du package jusqu'à son écriture.
	 */
	public static array $structures = self::STRUCTURES;

	/**
	 * Le package ouvert à une structure. Il garde chaque page et chaque action du package, l'entrée du menu,
	 * l'interrupteur de la fonctionnalité et sa carte sur l'écran Fonctionnalités.
	 */
	public static function isActive(\structure\Structure $eStructure): bool {

		return (
			$eStructure->notEmpty() and
			in_array($eStructure['id'], self::$structures, TRUE)
		);

	}

}
?>
