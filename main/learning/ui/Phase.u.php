<?php
namespace learning;

/**
 * Une phase n'a pas d'écran à elle : elle s'écrit par l'API, et se montre en bande dans le sommaire
 * des tutoriels (`TutorialUi`) et de l'aide (`HelpUi`).
 */
class PhaseUi {

	/**
	 * La teinte de la bande d'une phase de l'aide : celle de son univers, la marque sinon.
	 */
	public static function getTint(Phase $ePhase): string {

		return match($ePhase['color']) {
			Phase::PRODUCTION => 'util-tint-production',
			Phase::COMMERCIALISATION => 'util-tint-commercialisation',
			Phase::ACCOUNTING => 'util-tint-accounting',
			Phase::SETTINGS => 'util-tint-settings',
			NULL => 'util-tint-neutral',
		};

	}

	/**
	 * Le nom de l'univers d'une phase, à sa teinte. Une phase neutre n'en a pas.
	 */
	public static function getBadge(Phase $ePhase): string {

		if($ePhase['color'] === NULL) {
			return '';
		}

		return '<span class="badge badge-tint">'.self::p('color')->values[$ePhase['color']].'</span>';

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Phase::model()->describer($property, [
			'name' => s("Nom de la phase"),
			'summary' => s("Présentation"),
			'color' => s("Couleur"),
		]);

		switch($property) {

			case 'color' :
				$d->values = [
					Phase::PRODUCTION => s("Production"),
					Phase::COMMERCIALISATION => s("Commercialisation"),
					Phase::ACCOUNTING => s("Comptabilité"),
					Phase::SETTINGS => s("Paramétrage"),
				];
				break;

		}

		return $d;

	}

}
?>
