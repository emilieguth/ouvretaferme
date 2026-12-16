<?php
namespace note;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'note' => [
				'title' => s('Notes et carnets'),
				'description' => s("Les notes de votre structure, rangées dans des carnets et rattachées aux espèces, aux interventions et aux planches qu'elles concernent.")
			],
			'note\Note' => [
				'title' => s('Notes'),
				'plural' => s('notes'),
				'singular' => s('note'),
				'gender' => 'f',
				'description' => s("Une note de votre structure, avec son titre, son texte, son carnet et les personnes qui la lisent. Ses rattachements se remplacent tous ensemble par une route à part, comme son épingle, qui ne change pas sa date de modification.")
			],
			'note\Notebook' => [
				'title' => s('Carnets'),
				'plural' => s('carnets'),
				'singular' => s('carnet'),
				'gender' => 'm',
				'description' => s("Les carnets qui rangent les notes de votre structure. Un carnet se crée en dernier. Supprimer un carnet range ses notes dans les notes non classées.")
			]
		];

	}

	public static function apiRoutes(): array {

		return [
			'PUT note/{id}/targets' => [
				'label' => s("Remplacer les rattachements d'une note"),
				'body' => [
					'type' => 'object',
					'required' => ['targets'],
					'properties' => [
						'targets' => [
							'type' => 'array',
							'maxItems' => \note\NoteSetting::TARGETS_MAX,
							'items' => ['type' => 'string'],
							'description' => s("Les objets auxquels la note se rattache, une valeur <type>:<id> par objet. La liste remplace celle de la note, et une liste vide retire tous les rattachements."),
						],
					],
				],
			],
			'PUT note/{id}/pinned' => [
				'label' => s("Épingler une note ou la désépingler"),
				'body' => [
					'type' => 'object',
					'required' => ['pinned'],
					'properties' => [
						'pinned' => [
							'type' => 'boolean',
							'description' => s("Une note épinglée vient en tête de la liste. L'épingle ne change pas la date de modification."),
						],
					],
				],
			],
		];

	}

	public static function apiFields(): array {

		return [
			'note\Note' => [
				'targets' => [
					'type' => 'array',
					'items' => ['type' => 'string'],
					'description' => s("Les objets auxquels la note se rattache, une valeur <type>:<id> par objet, rangés par type puis par nom. Un objet supprimé n'y figure plus."),
				],
			],
		];

	}

}
?>
