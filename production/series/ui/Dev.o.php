<?php
namespace series;

class DevObserverUi {

	public static function apiLabels(): array {

		return [
			'series' => [
				'title' => s('Plan de culture'),
				'description' => s('Votre plan de culture pour la saison : les séries, ce qui y est mis en culture, et les interventions planifiées avec leurs commentaires.')
			],
			'series\Comment' => [
				'title' => s('Commentaires d\'interventions'),
				'plural' => s('commentaires d\'interventions'),
				'singular' => s('commentaire d\'intervention'),
				'gender' => 'm',
				'description' => s('Les commentaires laissés sur une intervention du planning. Chaque commentaire est rattaché à une intervention, et hérite d\'elle sa série et sa mise en culture.')
			],
			'series\Cultivation' => [
				'title' => s('Mises en culture'),
				'plural' => s('mises en culture'),
				'singular' => s('mise en culture'),
				'gender' => 'f',
				'description' => s('La culture d\'une variété au sein d\'une série, sur une saison donnée (surface, densité, dates, itinéraire technique).')
			],
			'series\Series' => [
				'title' => s('Séries'),
				'plural' => s('séries'),
				'singular' => s('série'),
				'gender' => 'f',
				'description' => s('Les séries de votre plan de culture : un regroupement de cultures menées ensemble, sur les mêmes emplacements (planches), pour une saison donnée.')
			],
			'series\Place' => [
				'title' => s('Emplacements'),
				'plural' => s('emplacements'),
				'singular' => s('emplacement'),
				'gender' => 'm',
				'description' => s('L\'occupation des planches : une ligne par planche et par série, avec le linéaire et la surface qu\'elle y occupe. Une intervention posée hors série y figure aussi, sans dimensions. L\'assolement se modifie par les actions de la ressource série.')
			],
			'series\Slice' => [
				'title' => s('Répartitions de culture'),
				'plural' => s('répartitions de culture'),
				'singular' => s('répartition de culture'),
				'gender' => 'f',
				'description' => s('La part (en %, m², mL, nombre de plants ou de plateaux) qu\'une variété occupe au sein d\'une mise en culture, sur les différentes planches d\'une série.')
			],
			'series\Task' => [
				'title' => s('Interventions'),
				'plural' => s('interventions'),
				'singular' => s('intervention'),
				'gender' => 'f',
				'description' => s('Les interventions planifiées dans le planning. Chaque intervention est une occurrence d\'une action (semis, désherbage, récolte...), liée à une culture et éventuellement à une série. Le filtre updatedAtFrom ne rend que les interventions créées ou modifiées à partir de l\'instant donné, borne comprise, pour relire ce qui a changé depuis un passage précédent. Relisez à partir du plus grand updatedAt reçu, moins une marge de quelques minutes : une modification enregistrée pendant votre lecture peut porter une date antérieure à celle-ci. Une intervention peut alors revenir deux fois. Une intervention supprimée n\'est pas rendue par ce filtre.')
			],
			'series\Harvest' => [
				'title' => s('Récoltes'),
				'plural' => s('récoltes'),
				'singular' => s('récolte'),
				'gender' => 'f',
				'description' => s('Ce qui a été récolté, jour par jour : une ligne par intervention de récolte et par date, avec sa quantité et son unité. Les récoltes se saisissent sur l\'intervention, qui met à jour les cumuls de la mise en culture : elles sont ici en lecture seule. La période est obligatoire.')
			],
			'series\Timesheet' => [
				'title' => s('Temps de travail'),
				'plural' => s('temps de travail'),
				'singular' => s('temps de travail'),
				'gender' => 'm',
				'description' => s('Le temps passé sur une intervention : une ligne par intervention, par personne et par date. L\'intervention se désigne à la création et donne à la ligne sa série, sa mise en culture et son espèce. Seule la durée se modifie ensuite. La période est obligatoire.')
			]
		];

	}

	/** Sans ces libellés, la référence affiche un résumé fabriqué depuis le nom de la route. */
	public static function apiRoutes(): array {

		$beds = ['beds' => [
			'type' => 'array',
			'items' => ['type' => 'integer', 'format' => 'int64'],
			'example' => [1],
			'description' => s("Planches de la série. Chaque référence est l'identifiant d'un élément `Bed` de la structure."),
		]];

		// La taille se lit selon l'utilisation de la série : en mètres linéaires pour une série en
		// planches, en m² pour une série en bloc (PlaceLib::buildFromBeds()).
		$size = ['size' => [
			'type' => 'integer',
			'example' => 10,
			'description' => s("Linéaire en mètres pour une série en planches, surface en m² pour une série en bloc"),
		]];

		$batch = [
			'type' => 'array',
			'items' => ['type' => 'integer', 'format' => 'int64'],
			'example' => [1],
			'description' => s("Interventions du lot, au plus {value}. Chaque référence est l'identifiant d'un élément `Task` de la structure, et une référence inconnue refuse tout le lot (Task::tasks.unknown).", \series\SeriesSetting::TASK_BATCH_LIMIT),
		];

		$batchResponse = [
			'type' => 'object',
			'properties' => [
				'list' => [
					'type' => 'array',
					'items' => ['$ref' => '#/components/schemas/Task'],
				],
				'changed' => [
					'type' => 'array',
					'items' => ['type' => 'integer', 'format' => 'int64'],
				],
			],
		];

		return [
			'PATCH series/{id}/addBeds' => [
				'label' => s("Assoler une série sur des planches"),
				'body' => [
					'type' => 'object',
					'required' => ['beds'],
					'properties' => $beds + ['size' => $size['size'] + ['description' => s("Taille posée sur chaque planche ajoutée, ramenée à la longueur de la planche si elle la dépasse. Sans elle, la série prend ce que la planche a de libre.")]],
				],
			],
			'PATCH series/{id}/removeBeds' => [
				'label' => s("Retirer des planches d'une série"),
				'body' => [
					'type' => 'object',
					'required' => ['beds'],
					'properties' => $beds,
				],
			],
			'PATCH series/{id}/bedSize' => [
				'label' => s("Changer la taille occupée sur une planche"),
				'body' => [
					'type' => 'object',
					'required' => ['bed', 'size'],
					'properties' => ['bed' => ['type' => 'integer', 'format' => 'int64', 'example' => 1, 'description' => s("Planche déjà occupée par la série. Identifiant d'un élément `Bed` de la structure.")]] + $size,
				],
			],
			'PATCH series/{id}/clearBeds' => [
				'label' => s("Désassoler entièrement une série"),
				'body' => FALSE,
			],
			'PATCH series/{id}/close' => [
				'label' => s("Clôturer une série"),
				'body' => [
					'type' => 'object',
					'properties' => [
						'outcome' => [
							'type' => 'string',
							'nullable' => TRUE,
							'enum' => [Series::SUCCESS, Series::FAILURE, Series::CANCELED, Series::MIXED],
							'description' => s("Dénouement de la série. Absent, il reste tel quel."),
						],
						'comment' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Commentaire de la série, en HTML. Absent, il reste tel quel.")],
					],
				],
			],
			'PATCH series/{id}/open' => [
				'label' => s("Réouvrir une série clôturée"),
				'body' => FALSE,
			],
			'PATCH series/{id}/continue' => [
				'label' => s("Continuer une culture pérenne sur la saison suivante"),
				'body' => FALSE,
				'response' => [
					'description' => s("La série de la saison suivante, que la route crée avec ses cultures, ses interventions tirées de l'itinéraire technique et ses emplacements. Elle garde perennialFirst et prend perennialSeason + 1 ; la série continuée passe en perennialStatus continued. L'API refuse en 400 Series::perennialStatus.continue une série qui n'est pas pérenne, dont vous avez déjà continué ou arrêté la saison, ou dont la structure n'a pas ouvert la saison suivante, et Series::duplicatePlaceConsistency une série dont un emplacement n'existe plus la saison suivante."),
					'schema' => ['$ref' => '#/components/schemas/Series'],
				],
			],
			'PATCH series/{id}/finish' => [
				'label' => s("Arrêter une culture pérenne"),
				'body' => FALSE,
				'response' => [
					'description' => s("La série relue, en perennialStatus finished, sa durée de vie ramenée à sa saison. L'API refuse en 400 Series::perennialStatus.finish une série qui n'est pas pérenne, ou dont vous avez déjà continué ou arrêté la saison."),
					'schema' => ['$ref' => '#/components/schemas/Series'],
				],
			],
			'POST timesheet/distribution' => [
				'label' => s("Répartir un temps sur plusieurs interventions"),
				'body' => [
					'type' => 'object',
					'required' => ['tasks', 'user', 'date', 'time'],
					'properties' => [
						'tasks' => [
							'type' => 'array',
							'items' => ['type' => 'integer', 'format' => 'int64'],
							'description' => s("Références des interventions entre lesquelles répartir le temps"),
						],
						'user' => ['type' => 'integer', 'format' => 'int64', 'description' => s("Membre de l'équipe qui a travaillé")],
						'date' => ['type' => 'string', 'format' => 'date', 'description' => s("Jour travaillé, qui ne peut pas être dans le futur")],
						'time' => ['type' => 'number', 'description' => s("Temps à répartir, en heures")],
						'distribution' => [
							'type' => 'string',
							'enum' => \series\Timesheet_0_1betaApi::DISTRIBUTIONS,
							'description' => s("Clé de répartition : parts égales par défaut, sinon au prorata de la surface de la série, de ses plants, ou de ce qui a été récolté ce jour-là"),
						],
					],
				],
			],
			'PATCH task/{id}/harvest' => [
				'label' => s("Saisir une récolte sur une intervention"),
				'body' => [
					'type' => 'object',
					'required' => ['quantity', 'date'],
					'properties' => [
						'quantity' => [
							'type' => 'number',
							'description' => s("Quantité récoltée, ajoutée au total de l'intervention. Négative pour corriger une saisie de trop, tant que ni le total ni la journée ne deviennent négatifs."),
						],
						'date' => [
							'type' => 'string',
							'format' => 'date',
							'description' => s("Jour de la récolte, qui date la ligne du journal des récoltes. Une quantité ajoutée est datée d'aujourd'hui au plus tard."),
						],
						'unit' => [
							'type' => 'string',
							'enum' => [Task::KG, Task::UNIT, Task::BUNCH],
							'description' => s("Unité de récolte, posée une seule fois. Une intervention qui en a déjà une refuse toute autre unité."),
						],
					],
				],
			],
			'PATCH task/{id}/done' => [
				'label' => s("Marquer une intervention faite"),
				'body' => [
					'type' => 'object',
					'required' => ['done'],
					'properties' => [
						'done' => [
							'type' => 'object',
							'example' => ['date' => '2026-04-15'],
							'description' => s("Moment où l'intervention a été faite, au jour près par date, ou à la semaine près par week quand le jour n'est pas connu. date l'emporte si les deux sont envoyés, et ne peut pas être un jour à venir. Un traitement avec produit demande date. À la semaine seule, l'intervention est faite à la plus tardive de cette semaine, de sa semaine prévue et de celle du dernier temps saisi, et son jour est son jour prévu ou celui du dernier temps quand il tombe dans cette semaine, aujourd'hui quand c'est la semaine en cours, sinon il reste null. La semaine doit tomber à un an au plus de la saison de la série, ou à moins de cinq ans d'aujourd'hui pour une intervention hors série. Seule une intervention à faire est marquée faite."),
							'properties' => [
								'date' => [
									'type' => 'string',
									'format' => 'date',
									'example' => '2026-04-15',
									'description' => s("Jour où l'intervention a été faite, au format AAAA-MM-JJ"),
								],
								'week' => [
									'type' => 'string',
									'example' => '2026-W16',
									'description' => s("Semaine ISO où l'intervention a été faite, au format AAAA-Wss, de W01 à W53"),
								],
							],
						],
					],
				],
			],
			'PATCH task/{id}/todo' => [
				'label' => s("Remettre une intervention à faire"),
				'body' => FALSE,
			],
			'POST task/plannedIncrement' => [
				'label' => s("Décaler plusieurs interventions"),
				'body' => [
					'type' => 'object',
					'required' => ['tasks', 'increment'],
					'properties' => [
						'tasks' => $batch,
						'increment' => [
							'type' => 'integer',
							'example' => 1,
							'description' => s("Nombre de semaines du décalage, négatif pour avancer les interventions, entre -26 et 26 et différent de zéro. Le jour prévu suit la semaine, et les interventions perdent leur ordre dans la semaine."),
						],
					],
				],
				'response' => [
					'description' => s("Les interventions du lot relues (list), et les références de celles que l'appel a changées (changed), ici tout le lot. La route refuse le lot entier, sans rien écrire, si une intervention est faite, n'a pas de semaine prévue ou appartient à une série clôturée (Task::tasks.postpone)."),
					'schema' => $batchResponse,
				],
			],
			'POST task/plannedUsers' => [
				'label' => s("Affecter une personne à plusieurs interventions"),
				'body' => [
					'type' => 'object',
					'required' => ['tasks', 'user', 'action'],
					'properties' => [
						'tasks' => $batch,
						'user' => [
							'type' => 'integer',
							'format' => 'int64',
							'example' => 1,
							'description' => s("Membre de l'équipe à affecter ou à retirer. La route ne l'affecte que s'il est dans l'équipe chaque semaine où tombe l'une des interventions. Identifiant d'un élément `{value}`.", 'User'),
						],
						'action' => [
							'type' => 'string',
							'enum' => ['add', 'delete'],
							'description' => s("add affecte la personne aux interventions, delete la leur retire."),
						],
					],
				],
				'response' => [
					'description' => s("Les interventions du lot relues (list), et les références de celles que l'appel a changées (changed) : une intervention qui porte déjà la personne, ou ne la porte pas pour un retrait, ne change pas. La route refuse le lot entier, sans rien écrire, si une intervention est faite (Task::tasks.todo), et pour add si une intervention n'a pas de semaine prévue ou tombe une semaine où la personne n'est pas dans l'équipe (Task::plannedUsers.absent)."),
					'schema' => $batchResponse,
				],
			],
		];

	}

	/**
	 * Les collections embarquées, qu'aucune colonne du module ne porte, et les champs qu'une création
	 * lit dans le corps sans les construire (Task_0_1betaApi::load(), Timesheet_0_1betaApi::load()).
	 */
	public static function apiFields(): array {

		// L'élément désigné se nomme comme le générateur nomme les autres références, pour que le client
		// sache quelle liste lit ses identifiants
		$reference = fn(string $description, string $element, bool $nullable = FALSE) => [
			'type' => 'integer',
			'format' => 'int64',
			'nullable' => $nullable,
			'gestures' => ['create'],
			'required' => ($nullable === FALSE),
			'example' => $nullable ? NULL : 1,
			'description' => rtrim($description, '.').'. '.s("Identifiant d'un élément `{value}`.", $element),
		];

		return [
			'series\Task' => [
				'status' => [
					'type' => 'string',
					'enum' => [Task::TODO, Task::DONE],
					'gestures' => ['create'],
					'required' => TRUE,
					'description' => s("Statut de l'intervention, à faire ou faite. Il est choisi à la création et décide de la date attendue, planned pour une intervention à faire, done pour une intervention faite. Il change ensuite par les actions done et todo de l'intervention, jamais par une modification."),
				],
				'planned' => [
					'type' => 'object',
					'nullable' => TRUE,
					'writeOnly' => TRUE,
					'description' => s("Moment où l'intervention est prévue, pour le statut todo et ignoré pour une intervention faite. Il se donne au jour près par date, ou à la semaine près par week quand le jour n'est pas encore fixé, et date l'emporte si les deux sont envoyés. Null ou un objet vide laisse l'intervention sans date prévue. Il se relit dans plannedDate et plannedWeek, plannedDate restant null quand seule la semaine est donnée. La semaine doit tomber à un an au plus de la saison de la série, ou à moins de cinq ans d'aujourd'hui pour une intervention hors série."),
					'properties' => [
						'date' => [
							'type' => 'string',
							'format' => 'date',
							'example' => '2026-04-15',
							'description' => s("Jour où l'intervention est prévue, au format AAAA-MM-JJ"),
						],
						'week' => [
							'type' => 'string',
							'example' => '2026-W16',
							'description' => s("Semaine ISO où l'intervention est prévue, au format AAAA-Wss, de W01 à W53"),
						],
					],
				],
				'done' => [
					'type' => 'object',
					'writeOnly' => TRUE,
					'description' => s("Moment où l'intervention a été faite, à envoyer avec le statut done et ignoré pour une intervention à faire. Il se donne au jour près par date, ou à la semaine près par week quand le jour n'est pas connu, et date l'emporte si les deux sont envoyés. Il se relit dans doneDate et doneWeek, doneDate restant null quand seule la semaine est donnée. La semaine doit tomber à un an au plus de la saison de la série, ou à moins de cinq ans d'aujourd'hui pour une intervention hors série."),
					'properties' => [
						'date' => [
							'type' => 'string',
							'format' => 'date',
							'example' => '2026-04-15',
							'description' => s("Jour où l'intervention a été faite, au format AAAA-MM-JJ"),
						],
						'week' => [
							'type' => 'string',
							'example' => '2026-W16',
							'description' => s("Semaine ISO où l'intervention a été faite, au format AAAA-Wss, de W01 à W53"),
						],
					],
				],
				'updatedAt' => [
					'type' => 'string',
					'format' => 'date-time',
					'nullable' => FALSE,
					'description' => s("Date et heure de la dernière modification de l'intervention, ou de sa création si elle n'a jamais été modifiée. C'est la date que compare le filtre updatedAtFrom."),
				],
				'category' => $reference(s("Référence de la catégorie de travail, qui borne les interventions possibles"), 'WorkCategory'),
				'series' => $reference(s("Référence de la série, ou null pour une intervention hors série"), 'Series', TRUE),
				'cultivation' => $reference(s("Référence de la mise en culture dans la série, ou null pour une intervention qui vaut pour toute la série. Obligatoire pour un travail de culture sur une série d'une seule espèce."), 'Cultivation', TRUE),
				// Deux champs construits que les sondes du générateur n'atteignent pas : seule une intervention de
				// culture les lit, et getPropertiesCreate() décide sur la catégorie que porte l'élément.
				'plant' => ['required' => FALSE] + $reference(s("Référence de l'espèce, pour une intervention de culture hors série. Dans une série, elle vient de la mise en culture."), 'Plant', TRUE),
				'variety' => ['required' => FALSE] + $reference(s("Référence de la variété cultivée, pour une intervention de culture"), 'Variety', TRUE),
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
					'description' => s("Apports en N, P, K et MgO d'une intervention de fertilisation, null pour une autre action. Une valeur inférieure à 0,1 vaut null."),
				],
				'treatment' => [
					'type' => 'object',
					'nullable' => TRUE,
					'description' => s("Traitement d'une intervention de l'action Traitement, ignoré pour une autre action. Sans dose ni bouillie, l'intervention prend celles de son produit à la création. Une clé part ou area absente ou nulle garde sa valeur, une chaîne vide l'efface. Une clé unit absente ou nulle garde sa valeur tant qu'une dose reste et que le produit ne change pas. En modification, une clé dose ou water absente garde sa valeur, sauf si le corps change de produit, en pose un premier ou retire le sien. Elles s'effacent alors, l'unité avec la dose, même quand properties ne nomme pas treatment. Sans part ni surface, il ne reste rien et treatment devient null. Un client qui corrige ou retire un produit renvoie donc sa dose et son unité, une dose sans unité est refusée, et un produit à créer, par son AMM ou par new, est refusé sans elles. Renvoyer le produit de l'intervention, ou l'AMM de ce produit, ne change rien. Un id qui ne désigne aucun produit de la structure retire le produit et garde dose et bouillie. Une modification sans properties, avec treatment nul, efface tout le traitement."),
					'properties' => [
						'dose' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Dose par hectare, dans l'unité de unit. Nulle ou vide, elle s'efface.")],
						'unit' => ['type' => 'string', 'nullable' => TRUE, 'enum' => \work\RoutineLib::PHYTO_UNITS, 'description' => s("Unité de la dose")],
						'water' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("Volume de bouillie, en litres par hectare. Nul ou vide, il s'efface. Il remplit celui du produit quand le produit n'en a pas, sauf sur un produit prêt à l'emploi.")],
						'part' => ['type' => 'number', 'nullable' => TRUE, 'minimum' => 1, 'maximum' => 100, 'description' => s("Part de la série traitée, en %, au dixième. 100 remet la série entière. Ignorée hors série.")],
						'area' => ['type' => 'number', 'nullable' => TRUE, 'minimum' => 0.1, 'description' => s("Surface traitée en m², pour une intervention hors série. Ignorée dans une série.")],
					],
				],
			],
			'series\Timesheet' => [
				'task' => $reference(s("Référence de l'intervention sur laquelle le temps a été passé. Elle donne à la ligne sa série, sa mise en culture et son espèce."), 'Task'),
			],
			'series\Series' => [
				'season' => [
					'type' => 'integer',
					'example' => 2026,
					'description' => s("Année de la saison de la série, parmi les saisons ouvertes dans le plan de culture de la structure."),
				],
				'sequence' => [
					'type' => 'integer',
					'format' => 'int64',
					'nullable' => TRUE,
					'example' => NULL,
					'description' => s("Itinéraire technique dont la série est tirée, ou null pour une série sans itinéraire. Avec un itinéraire, à la création comme à la modification, il faut une clé qui a le scope production.sequence:read, et à la création chaque culture de cultivations désigne son espèce de l'itinéraire par crop, obligatoire. Sans cultivations, la série prend une culture par espèce de l'itinéraire, avec sa conduite et ses variétés, le cycle et la durée de vie de l'itinéraire, et son nom, son utilisation du sol, son mode et ses largeurs quand le corps ne les donne pas. Identifiant d'un élément `Sequence`."),
				],
				'plants' => [
					'type' => 'array',
					'writeOnly' => TRUE,
					'gestures' => ['create'],
					'items' => ['type' => 'integer', 'format' => 'int64'],
					'example' => [1, 2],
					'description' => s("Espèces de la structure à cultiver, sans cultivations ni itinéraire : la série prend une culture neuve par espèce, sans conduite ni récolte attendue, et sans nom le nom de ses espèces ; en planches, sans largeurs, celles du plan de culture. Une espèce répétée (Series::plantsDuplicate) ou que la structure n'a pas (Series::plantsUnknown), et plants posé avec un itinéraire (Series::plantsSequence), sont refusés. Ignorée avec cultivations. Identifiants d'éléments `Plant`."),
				],
				'cultivations' => [
					'type' => 'array',
					'gestures' => ['create'],
					'description' => s("Cultures de la série, une par espèce, rendues sur demande par withCultivations. Sans elles, la route compose la série depuis son itinéraire (sequence) ou ses espèces (plants). Avec elles et sans itinéraire, une série sans nom prend le nom de ses espèces, et en planches, sans largeurs, celles du plan de culture. La création d'une série porte ses cultures, dans la même forme : chacune donne plant, varietiesUnit, varietiesTool, varieties, distance, density, rows, plantSpacing, rowSpacing, seedling, seedlingSeeds, mainUnit, yieldExpected, harvestPeriodExpected, harvestMonthsExpected et harvestWeeksExpected, actions, les semaines des interventions d'implantation à créer avec la culture (semis-direct, semis-pepiniere ou plantation selon seedling, au format AAAA-Wss), et crop quand la série est créée depuis un itinéraire, l'identifiant de l'espèce de cet itinéraire dont la culture est l'exemplaire. Avec un itinéraire, l'API refuse une culture sans crop (Cultivation::crop.missing), avec crop à null (Series::cropsCheck) ou avec l'espèce d'un autre itinéraire (Cultivation::crop.sequence). Pour une série créée depuis un itinéraire, les trois champs harvest* sont ignorés. Ses autres champs sont ignorés."),
					'items' => ['$ref' => '#/components/schemas/Cultivation'],
					'example' => [[
						'plant' => 1,
						'varietiesUnit' => Cultivation::PERCENT,
						'varietiesTool' => NULL,
						'varieties' => [],
						'distance' => Cultivation::SPACING,
						'density' => NULL,
						'rows' => 3,
						'plantSpacing' => 30,
						'rowSpacing' => NULL,
						'seedling' => Cultivation::YOUNG_PLANT_BOUGHT,
						'seedlingSeeds' => NULL,
						'mainUnit' => Cultivation::KG,
						'yieldExpected' => 2.5,
						'harvestPeriodExpected' => Cultivation::MONTH,
						'harvestMonthsExpected' => ['2026-07', '2026-08'],
						'harvestWeeksExpected' => NULL,
					]],
				],
				// Construit à la création hors de getPropertiesCreate(), après les cultures (SeriesLib::prepareCreate())
				'perennialLifetime' => [
					'type' => 'integer',
					'gestures' => ['create'],
					'nullable' => TRUE,
					'minimum' => 2,
					'example' => NULL,
					'description' => s("Nombre de saisons pendant lesquelles une culture pérenne reste en place, ou null quand cette durée n'est pas connue. Ignoré pour une série annuelle. En modification, seule une série pérenne qui n'a pas été reconduite sur une saison suivante l'accepte."),
				],
				'startWeek' => [
					'type' => 'integer',
					'writeOnly' => TRUE,
					'gestures' => ['create'],
					'minimum' => 1,
					'maximum' => 52,
					'description' => s("Semaine où commence l'itinéraire technique de la série, qui décale toutes ses interventions. Sans elle, l'itinéraire garde ses semaines. Ignorée sans itinéraire."),
				],
				'startYear' => [
					'type' => 'integer',
					'writeOnly' => TRUE,
					'gestures' => ['create'],
					'enum' => [-1, 0],
					'description' => s("0 si l'itinéraire commence l'année de la série, -1 s'il commence l'année d'avant. Vaut 0 par défaut. Ignorée sans itinéraire."),
				],
			],
			'series\Cultivation' => [
				'varietiesTool' => [
					'type' => 'integer',
					'format' => 'int64',
					'nullable' => TRUE,
					'example' => NULL,
					'description' => s("Référence de l'élément `Tool`, un plateau de semis de la structure, quand varietiesUnit vaut tray, et null pour toute autre unité."),
				],
				'harvestMonthsExpected' => [
					'type' => 'array',
					'nullable' => TRUE,
					'items' => ['type' => 'string', 'example' => '2026-07'],
					'example' => ['2026-07', '2026-08'],
					'description' => s("Mois de récolte attendus, au format AAAA-MM, lus quand harvestPeriodExpected vaut month. Les semaines de harvestWeeksExpected en sont alors déduites."),
				],
				'harvestWeeksExpected' => [
					'type' => 'array',
					'nullable' => TRUE,
					'items' => ['type' => 'string', 'example' => '2026-W28'],
					'example' => NULL,
					'description' => s("Semaines ISO de récolte attendues, au format AAAA-Wss, lues quand harvestPeriodExpected vaut week. Les mois de harvestMonthsExpected en sont alors déduits."),
				],
				'varieties' => [
					'type' => 'array',
					'description' => s("Répartition des variétés de la culture, une part par variété. En écriture, chaque part donne variety, null pour une variété inconnue, et sa part dans l'unité de varietiesUnit (partPercent, partArea, partLength, partPlant ou partTray), et la liste remplace la répartition entière."),
					'example' => [],
					// Deux modules portent le nom Slice depuis l'exposition de l'itinéraire technique :
					// le générateur les préfixe de leur paquet (ApiDocLib::buildUniqueNames()).
					'items' => ['$ref' => '#/components/schemas/SeriesSlice'],
				],
			],
		];

	}

}
?>
