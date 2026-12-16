<?php
namespace learning;

/**
 * Ce que les formations apportent au Bureau d'une structure : les formations à la comptabilité dans
 * Ouvretaferme qu'elle peut suivre (chantier formations-compta, lot L2), et rien au poste du haut.
 */
class DashboardLib {

	/**
	 * Sous les colonnes, dans l'univers de la comptabilité, pour toute structure qui la tient. Lourd :
	 * les conditions d'une formation se lisent dans la comptabilité de la structure. `isMember` : une
	 * inscription se prend au nom d'une structure dont on est membre (`EnrollmentLib::getStructures()`),
	 * et ni l'école ni un groupe qui observe la structure ne s'inscrivent pour elle. Sans cache : une
	 * inscription confirmée doit retirer la formation au prochain affichage.
	 */
	public static function getBlocks(): array {

		return [
			'learning-training' => [
				'section' => 'accounting',
				'shape' => \dashboard\DashboardSetting::OPEN,
				'feature' => 'hasAccounting',
				'right' => 'isMember',
				'cost' => \dashboard\DashboardSetting::HEAVY
			]
		];

	}

	public static function getContributions(): array {
		return [];
	}

	/** Le bloc ne se centre sur rien : `$focus` reste sans lecteur ici. */
	public static function load(string $name, \structure\Structure $eStructure, ?string $focus = NULL): ?array {

		return match($name) {
			'learning-training' => self::getTraining($eStructure)
		};

	}

	/**
	 * Les tutoriels en ligne du même réseau : aucune page ne liste en production les dates des
	 * formations à la comptabilité dans Ouvretaferme (décidé le 2026-10-31).
	 */
	public static function getUrl(string $name, \structure\Structure $eStructure, ?array $data): string {
		return '/tutoriels';
	}

	/**
	 * Les formations que la structure peut suivre, ou `NULL` quand elle n'en a aucune, ou que la
	 * personne ne peut pas s'inscrire en son nom : une structure collective ou inactive n'inscrit
	 * personne. `load()` ne reçoit pas la personne, qui se lit ici une fois.
	 */
	private static function getTraining(\structure\Structure $eStructure): ?array {

		if(EnrollmentLib::getStructures()->offsetExists($eStructure['id']) === FALSE) {
			return NULL;
		}

		$courses = CourseLib::getForStructures(new \Collection([$eStructure['id'] => $eStructure]), \user\ConnectionLib::getOnline());

		return ($courses === []) ? NULL : $courses;

	}

}
?>
