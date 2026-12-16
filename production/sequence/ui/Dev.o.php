<?php
namespace sequence;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'sequence' => [
				'title' => s('Itinéraires techniques'),
				'description' => s('Vos modèles de culture : les espèces menées ensemble, leur conduite, et les interventions à mener sur chacune. Une série du plan de culture se déroule à partir d\'un itinéraire.')
			],
			'sequence\Sequence' => [
				'title' => s('Itinéraires'),
				'plural' => s('itinéraires techniques'),
				'singular' => s('itinéraire technique'),
				'gender' => 'm',
				'description' => s('Un modèle de culture, annuel ou pérenne, dont on déroule des séries. Les espèces qu\'il réunit s\'envoient à sa création et ne se changent plus ensuite.')
			],
			'sequence\Crop' => [
				'title' => s('Espèces d\'un itinéraire'),
				'plural' => s('espèces d\'itinéraire'),
				'singular' => s('espèce d\'itinéraire'),
				'gender' => 'f',
				'description' => s('Une espèce dans un itinéraire technique, avec sa conduite (écartements ou densité, semis, rendement attendu) et la répartition des variétés qu\'on y met. Une même espèce n\'y figure qu\'une fois.')
			],
			'sequence\Flow' => [
				'title' => s('Interventions d\'un itinéraire'),
				'plural' => s('interventions d\'itinéraire'),
				'singular' => s('intervention d\'itinéraire'),
				'gender' => 'f',
				'description' => s('Une intervention modèle, datée en semaines relatives plutôt qu\'en dates : c\'est ce que le plan de culture déroule en interventions le jour où une série est créée depuis l\'itinéraire. Elle porte sur une espèce, ou sur tout l\'itinéraire. Une intervention unique est datée par weekOnly et yearOnly, les champs de début, de fin et de fréquence à null. Une intervention répétée est datée par weekStart, yearStart, weekStop, yearStop et frequency, weekOnly et yearOnly à null. Les semaines vont de 1 à 52, l\'année vaut -1 pour l\'année qui précède la série, 0 pour celle de la série et 1 pour la suivante. Dans un itinéraire pérenne, seasonOnly, ou seasonStart et seasonStop, disent la saison de la culture, et les années restent à null.')
			],
			'sequence\Slice' => [
				'title' => s('Variétés d\'une espèce d\'itinéraire'),
				'plural' => s('parts de variété'),
				'singular' => s('part de variété'),
				'gender' => 'f',
				'description' => s('La part d\'une variété dans une espèce d\'itinéraire, en pourcentage. Se pose et se retire avec l\'espèce qui la porte.')
			]
		];

	}

	/**
	 * Les collections embarquées, qu'aucune colonne du module ne porte, et les champs qu'une création
	 * lit dans le corps sans les construire (Crop_0_1betaApi::load(), Flow_0_1betaApi::load()).
	 */
	public static function apiFields(): array {

		$sequence = [
			'type' => 'integer',
			'format' => 'int64',
			'gestures' => ['create'],
			'required' => TRUE,
			'example' => 1,
			'description' => s("Référence de l'itinéraire technique, qui ne change plus ensuite. Identifiant d'un élément `Sequence`."),
		];

		$action = fn(string $description) => [
			'type' => 'object',
			'properties' => [
				'week' => ['type' => 'string', 'example' => '2026-W12', 'description' => s("Semaine au format AAAA-Wss, dont seul le numéro est retenu")],
				'year' => ['type' => 'integer', 'enum' => [-1, 0, 1], 'example' => 0, 'description' => s("Année de la semaine, -1 pour l'année qui précède la série, 0 pour celle de la série et 1 pour la suivante")],
			],
			'description' => $description,
		];

		return [
			'sequence\Sequence' => [
				'description' => [
					'type' => 'string',
					'nullable' => TRUE,
					'example' => '<p>Semis sous abri en mars, plantation en avril</p>',
					'description' => s("Description de l'itinéraire, en HTML, ou null."),
				],
				'plantsList' => [
					'type' => 'array',
					'writeOnly' => TRUE,
					'gestures' => ['create'],
					'items' => ['type' => 'integer', 'format' => 'int64'],
					'example' => [1],
					'description' => s("Espèces que l'itinéraire réunit, au moins une, qui ne changent plus ensuite. Chaque référence est l'identifiant d'un élément `Plant` de la structure."),
				],
			],
			'sequence\Crop' => [
				'sequence' => $sequence,
				'varieties' => [
					'type' => 'array',
					'description' => s("Répartition des variétés de l'espèce, une part par variété. En écriture, chaque part donne variety, null pour une variété inconnue, et partPercent, et la liste remplace la répartition entière."),
					'items' => ['$ref' => '#/components/schemas/SequenceSlice'],
					'example' => [],
				],
				'actions' => [
					'type' => 'object',
					'writeOnly' => TRUE,
					'description' => s("Interventions d'implantation à créer avec l'espèce, une par clé, selon l'implantation choisie dans seedling, semis-direct pour un semis direct, semis-pepiniere et plantation pour un plant autoproduit, plantation pour un plant acheté. Une clé absente ou sans semaine ne crée rien."),
					'properties' => [
						ACTION_SEMIS_DIRECT => $action(s("Semis direct")),
						ACTION_SEMIS_PEPINIERE => $action(s("Semis en pépinière")),
						ACTION_PLANTATION => $action(s("Plantation")),
					],
					'example' => new \stdClass(),
				],
			],
			'sequence\Flow' => [
				'sequence' => $sequence,
				'methods' => [
					'type' => 'array',
					'items' => ['type' => 'integer', 'format' => 'int64'],
					'example' => [],
					'description' => s("Références des méthodes de travail de l'action. Une référence d'une autre action ou d'une autre structure est ignorée."),
				],
				'tools' => [
					'type' => 'array',
					'items' => ['type' => 'integer', 'format' => 'int64'],
					'example' => [],
					'description' => s("Références du matériel de la structure utilisé pour l'action. Un matériel qui ne sert pas à l'action est ignoré."),
				],
				'products' => [
					'type' => 'array',
					'items' => ['type' => 'integer', 'format' => 'int64'],
					'example' => [],
					'description' => s("Références des produits de la structure, engrais ou produits phytosanitaires selon l'action, un seul pour un traitement phytosanitaire. Vide pour une autre action."),
				],
				'fertilizer' => [
					'type' => 'object',
					'nullable' => TRUE,
					'properties' => [
						'n' => ['type' => 'number', 'nullable' => TRUE, 'example' => 30],
						'p' => ['type' => 'number', 'nullable' => TRUE, 'example' => NULL],
						'k' => ['type' => 'number', 'nullable' => TRUE, 'example' => NULL],
						'mgo' => ['type' => 'number', 'nullable' => TRUE, 'example' => NULL],
					],
					'example' => NULL,
					'description' => s("Apports en N, P, K et MgO d'une fertilisation, null pour une autre action. Une valeur inférieure à 0,1 vaut null."),
				],
			],
		];

	}

}
?>
