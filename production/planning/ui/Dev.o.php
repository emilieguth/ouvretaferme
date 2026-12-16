<?php
namespace planning;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'planning' => [
				'title' => s('Planning'),
				'description' => s('Le planning de la semaine, et son pense-bête partagé par toute l\'équipe.')
			],
			'planning\Reminder' => [
				'title' => s('Pense-bête'),
				'plural' => s('rappels'),
				'singular' => s('rappel'),
				'gender' => 'm',
				'description' => s('Les rappels du pense-bête : une ligne de texte rattachée à une semaine, avec un jour en option, qu\'on coche une fois faite. Un rappel ne se crée pas dans une semaine passée. Un rappel coché dans une semaine passée ne se corrige plus et ne s\'efface plus. La liste rend chaque rappel dans sa semaine, sans le recopier dans les semaines où il reste à faire.')
			]
		];

	}

	public static function apiFields(): array {

		return [
			'planning\Reminder' => [
				'week' => [
					'type' => 'string',
					'example' => '2026-W16',
					'gestures' => ['create'],
					'required' => FALSE,
					'description' => s("Semaine ISO du rappel, au format AAAA-Wss. À la création, envoyez-la avec date à null pour un rappel sans jour, ou avec un jour de cette semaine. Sans elle, le rappel prend la semaine de date. Une modification ne l'écrit pas et la semaine suit le jour, mais nous refusons un jour qui ne tombe pas dans la semaine envoyée."),
				],
				'date' => [
					'type' => 'string',
					'format' => 'date',
					'nullable' => TRUE,
					'example' => '2026-04-15',
					'description' => s("Jour du rappel dans sa semaine, au format AAAA-MM-JJ, ou null pour un rappel sans jour. Envoyé sans week, il donne sa semaine au rappel. En modification, un jour d'une autre semaine déplace le rappel dans celle-ci. Une semaine passée ne prend pas de rappel, et un rappel coché ne change de jour que dans sa semaine."),
				],
			],
		];

	}

	/** Sans ces libellés, la référence affiche un résumé fabriqué depuis le nom de la route. */
	public static function apiRoutes(): array {

		return [
			'PATCH reminder/{id}/check' => [
				'label' => s("Cocher un rappel"),
				'body' => FALSE,
			],
			'PATCH reminder/{id}/uncheck' => [
				'label' => s("Décocher un rappel"),
				'body' => FALSE,
			],
		];

	}

}
?>
