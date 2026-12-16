<?php
namespace plant;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'plant' => [
				'title' => s('Espèces et variétés'),
				'description' => s('Ce que vous cultivez : vos espèces et leurs variétés, les calibres et les tags qui les décrivent, et les récoltes attendues saison par saison.')
			],
			'plant\Plant' => [
				'title' => s('Espèces'),
				'plural' => s('espèces'),
				'singular' => s('espèce'),
				'gender' => 'f',
				'description' => s('Les espèces cultivées par votre structure.')
			],
			'plant\Family' => [
				'title' => s("Familles botaniques"),
				'plural' => s("familles botaniques"),
				'singular' => s("famille botanique"),
				'gender' => 'f',
				'description' => s("Le référentiel des familles botaniques, commun à toutes les structures et consultable uniquement. Les ids servent à renseigner la famille d'une espèce.")
			],
			'plant\Forecast' => [
				'title' => s('Prévisionnels de récolte'),
				'plural' => s('prévisionnels de récolte'),
				'singular' => s('prévisionnel de récolte'),
				'gender' => 'm',
				'description' => s('Les prévisionnels de récolte par espèce et par saison (quantité attendue, répartition professionnel / autoconsommation).')
			],
			'plant\Size' => [
				'title' => s('Calibres'),
				'plural' => s('calibres'),
				'singular' => s('calibre'),
				'gender' => 'm',
				'description' => s('Les calibres définis pour vos espèces (ex. petit / moyen / gros), utilisés notamment pour distinguer les rendements par calibre.')
			],
			'plant\PlantGlobal' => [
				'title' => s('Espèces de référence'),
				'plural' => s('espèces de référence'),
				'singular' => s('espèce de référence'),
				'gender' => 'f',
				'description' => s('Le référentiel national des espèces, en lecture seule, que le champ reference d\'une espèce désigne.'),
			],
			'plant\Tag' => [
				'title' => s("Tags de variétés"),
				'plural' => s("tags de variétés"),
				'singular' => s("tag de variété"),
				'gender' => 'm',
				'description' => s("Le vocabulaire commun par lequel on décrit une variété (couleur, forme, usage…), partagé par toutes les structures et consultable uniquement. Le filtre plant donne les tags qu'une espèce accepte.")
			],
			'plant\Variety' => [
				'title' => s('Variétés'),
				'plural' => s('variétés'),
				'singular' => s('variété'),
				'gender' => 'f',
				'description' => s('Les variétés cultivées pour chacune de vos espèces, avec leurs fournisseurs de semences et de plants.')
			],
			'plant\VarietyGlobal' => [
				'title' => s('Variétés de référence'),
				'plural' => s('variétés de référence'),
				'singular' => s('variété de référence'),
				'gender' => 'f',
				'description' => s('Le référentiel national des variétés, en lecture seule, que le champ reference d\'une variété désigne.'),
			]
		];

	}

	/** La vignette sort en adresse, pas sous la forme stockée en base. */
	/** Sans ces libellés, la référence affiche un résumé fabriqué depuis le nom de la route. */
	public static function apiRoutes(): array {

		return [
			'PUT plant/{id}/vignette' => [
				'label' => s("Déposer la vignette d'une culture"),
				'body' => [
					'type' => 'object',
					'required' => ['content'],
					'properties' => [
						'content' => [
							'type' => 'string',
							'format' => 'byte',
							'description' => s("Le fichier encodé en base64, 10 Mo au plus. Le format est établi en décodant le contenu : jpeg, png, gif, bmp, webp et svg sont acceptés en entrée."),
						],
					],
				],
			],
			'DELETE plant/{id}/vignette' => [
				'label' => s("Retirer la vignette d'une culture"),
				'body' => FALSE,
			],
			'GET plant/{id}/community' => [
				'label' => s("Lire la bibliothèque de cultures d'une espèce"),
				'response' => [
					'description' => s("Ce que la bibliothèque de cultures montre de l'espèce dans sa vue simplifiée, d'après les plans de culture des structures qui la partagent : les créneaux d'implantation, un par mois, avec leurs semaines médianes et les variétés que les structures y cultivent, et les conduites les plus pratiquées. La route sert l'espèce du référentiel dont l'espèce de la structure est la copie, si c'est un légume annuel. Elle demande de gérer la structure, et que la structure cultive des légumes et partage ses plans de culture. Un mois ne devient un créneau qu'à {slot} structures, une variété n'y figure qu'à {variety} structures. Sans filtre de climat, la route lit le climat que la personne a retenu dans la bibliothèque, et tous les climats quand il réunit trop peu de structures (climateFallback). Pour les espèces que les structures saisissent en plantation comme en semis (fqn {merged}), action est sans effet, la route lit les deux ensemble et la réponse dit planting.", ['merged' => implode(', ', \plant\PlantSetting::COMMUNITY_MERGED_PLANTS), 'slot' => \aggregate\CultivationSetting::SLOT_STRUCTURES_MIN, 'variety' => \aggregate\CultivationSetting::SLOT_VARIETY_STRUCTURES_MIN]),
					'schema' => [
						'type' => 'object',
						'properties' => [
							'plant' => [
								'type' => 'object',
								'properties' => [
									'id' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Identifiant de l'espèce de la structure")],
									'name' => ['type' => 'string'],
								],
							],
							'filters' => [
								'type' => 'object',
								'description' => s("L'échantillon lu"),
								'properties' => [
									'action' => ['type' => 'string', 'enum' => [\series\Cultivation::PLANTING, \series\Cultivation::SOWING], 'description' => s("Plantation ou semis direct, celle que l'espèce pratique le plus quand action n'est pas passé")],
									'mode' => ['type' => 'string', 'nullable' => TRUE, 'enum' => [\series\Series::OPEN_FIELD, \series\Series::GREENHOUSE], 'description' => s("Plein champ ou sous abri, null pour les deux")],
									'climate' => ['type' => 'string', 'nullable' => TRUE, 'enum' => \aggregate\CultivationSetting::CLIMATES, 'description' => s("Le climat lu, null pour tous")],
									'climateFallback' => ['type' => 'boolean', 'description' => s("Vrai quand le climat demandé réunit trop peu de structures, et que la route lit tous les climats")],
									'altitude' => ['type' => 'string', 'nullable' => TRUE, 'enum' => array_keys(\aggregate\CultivationSetting::ALTITUDES), 'description' => s("Le palier d'altitude en mètres, null pour tous")],
									'bedWidth' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("La largeur de planche des conduites, en centimètres, 0 pour toutes, qui ne rend que les moyennes par mode, sans top, null sans conduite")],
								],
							],
							'structures' => ['type' => 'integer', 'description' => s("Nombre de structures de l'échantillon")],
							'cultivations' => ['type' => 'integer', 'description' => s("Nombre de cultures de l'échantillon")],
							'slots' => [
								'type' => 'array',
								'description' => s("Les créneaux, de janvier à décembre. Les semaines vont de 1 à 52, à lire par rapport à startWeek : un semis en pépinière d'une semaine plus grande tombe l'année d'avant, une semaine de récolte plus petite tombe l'année d'après."),
								'items' => [
									'type' => 'object',
									'properties' => [
										'month' => ['type' => 'integer', 'description' => s("Mois d'implantation, de 1 à 12")],
										'structures' => ['type' => 'integer', 'description' => s("Nombre de structures qui implantent ce mois-là")],
										'greenhouse' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("Part des cultures sous abri en pourcents, null jusqu'à {max} %", ['max' => \aggregate\CultivationSetting::GREENHOUSE_SHOWN_MAX])],
										'seedlingWeek' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("Semaine médiane du semis en pépinière, null pour un semis direct ou quand trop peu de structures le datent")],
										'startWeek' => ['type' => 'integer', 'description' => s("Semaine médiane de l'implantation")],
										'harvestFromWeek' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("Semaine médiane du début de la récolte, null quand trop peu de structures la datent")],
										'harvestToWeek' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("Semaine médiane de la fin de la récolte")],
										'delay' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("Nombre de semaines de l'implantation au début de la récolte")],
										'varieties' => [
											'type' => 'array',
											'description' => s("Les variétés les plus cultivées ce mois-là, la plus cultivée en tête"),
											'items' => [
												'type' => 'object',
												'properties' => [
													'id' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Identifiant de la variété du référentiel national")],
													'name' => ['type' => 'string'],
													'structures' => ['type' => 'integer', 'description' => s("Nombre de structures qui la cultivent ce mois-là")],
												],
											],
										],
									],
								],
							],
							'conducts' => [
								'type' => 'object',
								'properties' => [
									'yieldUnit' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Unité des rendements, kg, unit ou bunch, par mètre carré")],
									'modes' => [
										'type' => 'object',
										'description' => s("Par mode, open-field ou greenhouse : les conduites les plus pratiquées sur la largeur de planche, puis la densité et le rendement attendu de ces conduites, en moyenne et entre leurs bornes basse et haute"),
										'additionalProperties' => [
											'type' => 'object',
											'properties' => [
												'top' => [
													'type' => 'array',
													'items' => [
														'type' => 'object',
														'properties' => [
															'bedWidth' => ['type' => 'integer', 'description' => s("Largeur de planche en centimètres")],
															'rows' => ['type' => 'integer', 'description' => s("Nombre de rangs")],
															'plantSpacing' => ['type' => 'number', 'description' => s("Écartement sur le rang en centimètres")],
															'structures' => ['type' => 'integer', 'description' => s("Nombre de structures qui la pratiquent")],
															'density' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Plants, ou plantes en semis direct, par mètre carré, passe-pieds inclus")],
															'yieldExpected' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Rendement attendu médian, null quand trop peu de structures l'annoncent")],
														],
													],
												],
												'density' => ['type' => 'object', 'nullable' => TRUE, 'properties' => ['average' => ['type' => 'number'], 'low' => ['type' => 'number'], 'high' => ['type' => 'number']]],
												'yieldExpected' => ['type' => 'object', 'nullable' => TRUE, 'properties' => ['average' => ['type' => 'number'], 'low' => ['type' => 'number'], 'high' => ['type' => 'number']]],
											],
										],
									],
								],
							],
						],
					],
				],
			],
		];

	}

	public static function apiFields(): array {

		return [
			'plant\Plant' => [
				'vignette' => [
					'type' => 'string',
					'format' => 'uri',
					'nullable' => TRUE,
					'description' => s("Adresse de la vignette, ou null si la culture n'en a pas"),
				],
			],
		];

	}

}
?>
