<?php
namespace vat;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'vat' => [
				'title' => s('TVA'),
				'description' => s('Vos déclarations de TVA, telles que le logiciel les a établies à partir de votre journal.')
			],
			'vat\Declaration' => [
				'title' => s('Déclarations de TVA'),
				'plural' => s('déclarations de TVA'),
				'singular' => s('déclaration de TVA'),
				'gender' => 'f',
				'description' => s('Les déclarations de TVA de votre structure, avec leur période, le formulaire retenu et son millésime, et les dates auxquelles elles ont été déclarées, comptabilisées et payées. En lecture seule.')
			]
		];

	}

	/** Le contenu du formulaire, dont la forme dépend du cerfa et de son millésime. */
	public static function apiFields(): array {

		return [
			'vat\Declaration' => [
				// Vérifié en base sur une quinzaine de structures : les cases sont stockées en
				// chaînes, jamais en nombres, et certaines portent une structure (les acomptes de la
				// CA12, les codes des taxes assimilées). Annoncer un type ici serait faux.
				'data' => [
					'type' => 'object',
					'description' => s("Cases du formulaire, indexées par leur identifiant. Les montants sont transmis en chaîne, et quelques cases portent une structure plutôt qu'une valeur."),
				],
			],
		];

	}

}
?>
