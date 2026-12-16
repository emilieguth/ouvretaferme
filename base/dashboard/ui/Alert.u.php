<?php
namespace dashboard;

class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		return match($fqn) {

			'Preference::name.check' => s("Ce réglage n'existe pas."),
			'Preference::position.check' => s("L'ordre n'a pas pu être enregistré, merci de recharger la page."),
			'Preference::positionsIncomplete' => s("L'ordre n'a pas pu être enregistré, merci de recharger la page."),
			'Preference::column.check' => s("Cette colonne n'existe pas."),
			'Preference::column.block' => s("Ce bloc ne change pas de colonne."),
			'Preference::view.check' => s("Cette vue n'existe pas."),
			'PreferenceColumn::column.check' => s("Cette colonne n'existe pas."),
			'PreferenceColumn::title.check' => s("Le nom d'une colonne tient en 40 caractères."),

			default => NULL

		};

	}

}
?>
