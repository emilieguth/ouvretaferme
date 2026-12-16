<?php
namespace quotation;

/**
 * Une filière de Ouvretaferme que le groupe ne propose pas.
 *
 * Les règles vivent dans `SectorLib`, qui seul décide de poser et de retirer une
 * ligne ; celui-ci n'existe que pour donner au Crud généré la classe qu'il attend.
 */
class CommunitySectorExclusionLib extends CommunitySectorExclusionCrud {

	/**
	 * `community` vient de la page — c'est le groupe dont on gère les filières —,
	 * jamais de l'entrée. Il n'y a pas d'update : une exclusion existe ou non.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['sector'];
	}

}
?>
