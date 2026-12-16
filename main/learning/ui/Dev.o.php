<?php
namespace learning;

/**
 * Ce que la référence OpenAPI dit des formations, que le code ne peut pas dire : la section qui les
 * range et qui y a accès, les libellés des ressources et le résumé des routes qui ne sont ni une lecture ni une écriture de la ressource.
 */
class DevObserverUi {

	public static function apiScopes(): array {

		return [
			'learning' => [
				'title' => s("Formations et FAQ"),
				'description' => s("Ces routes ne répondent qu'à la clé d'un réseau d'accompagnement ou d'un groupe de formation dont les formations sont activées, avec le scope learning:read pour lire et learning:write pour écrire.")
			]
		];

	}

	public static function apiLabels(): array {

		return [
			// Le groupe des ressources qui n'en déclarent pas d'autre, la FAQ seule : un groupe d'une seule
			// ressource remonte sous sa section, et son titre ne s'affiche pas.
			'learning' => [
				'title' => s("Questions fréquentes")
			],
			// Des titres distincts de ceux des ressources et de la section : le même nom déclare deux
			// fois le tag, et GitBook n'affiche alors plus aucune catégorie de la référence.
			'learning:course' => [
				'title' => s("Contenu des formations"),
				'description' => s("Les formations écrites par le groupe, avec leurs phases, leurs modules, leurs leçons, les blocs qui composent une leçon, les questions de son quiz et le nombre de lecteurs qui suivent une formation.")
			],
			'learning:date' => [
				'title' => s("Dates et inscriptions"),
				'description' => s("Les dates des formations et leurs inscriptions, en lecture seule.")
			],
			'learning\Course' => [
				'title' => s("Formations"),
				'group' => 'learning:course',
				'plural' => s("formations"),
				'singular' => s("formation"),
				'gender' => 'f',
				'description' => s("Les formations de votre groupe. Les objectifs s'écrivent en HTML et se relisent enveloppés dans une balise main, format de stockage de l'éditeur.")
			],
			'learning\Chapter' => [
				'title' => s("Modules"),
				'group' => 'learning:course',
				'plural' => s("modules"),
				'singular' => s("module"),
				'gender' => 'm',
				'description' => s("Les modules d'une formation, qui regroupent ses leçons. Un module supprimé emporte ses leçons ; supprimer celui qui porte les dernières leçons d'une formation publiée qu'un inscrit a suivie en entier est refusé en 412.")
			],
			'learning\Lesson' => [
				'title' => s("Leçons"),
				'group' => 'learning:course',
				'plural' => s("leçons"),
				'singular' => s("leçon"),
				'gender' => 'f',
				'description' => s("Les leçons d'un module. Une leçon change de module à l'intérieur de sa formation, jamais d'une formation à une autre. Supprimer la dernière leçon d'une formation publiée qu'un inscrit a suivie en entier est refusé en 412. Le contenu s'écrit en HTML et se relit enveloppé dans une balise main, format de stockage de l'éditeur. Une leçon se compose de blocs, et son contenu se lit comme les textes de ces blocs mis bout à bout. Il ne s'écrit que sur une leçon sans bloc ou d'un seul bloc de texte, et l'écriture sur une leçon composée est refusée avec l'erreur Lesson::content.blocks. La forme (format) se lit et ne s'écrit pas : video quand la leçon porte une vidéo, sinon steps quand elle porte des étapes numérotées, sinon text quand elle porte un texte ou un quiz, sinon empty.")
			],
			'learning\Block' => [
				'title' => s("Blocs des leçons"),
				'group' => 'learning:course',
				'plural' => s("blocs"),
				'singular' => s("bloc"),
				'gender' => 'm',
				'description' => s("Les blocs qui composent une leçon, un par un. Un bloc d'étapes, de chiffres clés ou de réponses est créé avec son premier enfant, décrit par title et content, et chaque enfant suivant désigne son parent par parent. Le retrait du dernier enfant emporte son parent. Un Accordéon ou des Onglets sont créés avec leur premier volet ou onglet (block-panel), lui-même créé avec un bloc Texte qui reçoit content. Une Section, un Encadré et un volet ou onglet portent des blocs : un bloc posé dans l'un d'eux désigne son parent par parent, une Section n'admet pas de Section, un Encadré et un volet n'admettent aucun conteneur, et au premier niveau comme dans une Section, les blocs alternent dans n'importe quel ordre. Le content d'un conteneur écrit est refusé (Block::content.container). Une barre horizontale, block-divider, n'écrit rien et n'est admise qu'au premier niveau, sans parent : son corps ne porte que son type et sa leçon. Un bloc neuf est rangé en dernier dans sa fratrie et l'API ne change pas l'ordre des enfants : les enfants d'un parent sont créés dans leur ordre de lecture, une sous-étape juste après son étape. Une Section porte son fond dans variant, card pour une carte, transparent pour aucun fond, hero pour une carte au fond de la tête de la leçon, example pour un exemple chiffré, recap pour un résumé ou sources pour les sources d'un texte, sans fond, en plus petit et en gris : absent d'un corps complet, il vaut card à la création et reste inchangé à la modification. Un block-item sous un Accordéon ou des Onglets est refusé. Le type, la leçon et le parent ne changent jamais. Une liste d'étapes porte aussi des sous-étapes, block-substep, un texte et une image sans titre, chacune rattachée à l'étape qui la précède : une liste commence toujours par une étape, et retirer ou copier une étape emporte ou copie ses sous-étapes. Une Section porte aussi des sous-sections, block-subsection, un titre exigé et des blocs (contenus, Accordéon, Encadré), admises dans une Section seulement, à n'importe quel rang. Seul un enfant de type block-item ou block-substep porte une image, posée et retirée par sa propre route. Une liste d'étapes de variante numbers dont un enfant porte une image est lue en deux colonnes, les étapes d'un côté et l'image de l'étape choisie de l'autre : rien d'autre n'est à écrire pour cela, et les variantes inline et check restent sur une colonne. Les photos d'un texte sont déposées par block/image, et le texte les cite dans ses figures. Le sommaire, learning-summary, est posé une fois par leçon, au premier niveau, sans parent (un second est refusé en Block::type.placed, et la copie ne le reprend pas) : il liste à la lecture les Sections qui le suivent, et ses blocs, des contenus, forment la colonne posée à côté ; settings porte lead, son chapô lu en tête de la bande, texte simple de {value} caractères au plus, null ou absent, et sections, un booléen, false pour cacher la liste des sections (le chapô et la colonne restent), absent à la création pour la montrer et à la modification pour garder la valeur en base ; le retirer emporte ses blocs. Seul le sommaire porte une vidéo à venir, learning-video-soon, dont title, exigé, est son numéro (Vidéo 3.1) et settings porte minutes, sa durée prévue en minutes, null ou absente.", BlockTypeLib::SUMMARY_LEAD_LIMIT),
			],
			'learning\Faq' => [
				'title' => s("FAQ"),
				'plural' => s("questions"),
				'singular' => s("question"),
				'gender' => 'f',
				'description' => s("Les questions de la FAQ de votre groupe, avec leur réponse, l'écran qu'elles concernent quand elles en visent un, et un verdict qui dit si ce qui est demandé est possible, possible en partie, voulu ou pas possible aujourd'hui. Une question reste en brouillon tant qu'elle n'est pas publiée. Le module auquel une question peut renvoyer est toujours un module d'une formation de votre groupe.")
			],
			'learning\Phase' => [
				'title' => s("Phases"),
				'group' => 'learning:course',
				'plural' => s("phases"),
				'singular' => s("phase"),
				'gender' => 'f',
				'description' => s("Les phases d'une formation de votre groupe, qui rangent ses modules. Les phases se suivent dans l'ordre de leur création. Les phases d'une formation se listent par la route de la formation. Une phase supprimée n'emporte pas ses modules, qui restent dans la formation sans phase.")
			],
			'learning\Date' => [
				'title' => s("Dates"),
				'group' => 'learning:date',
				'plural' => s("dates"),
				'singular' => s("date"),
				'gender' => 'f',
				'description' => s("Les dates des formations sur place ou à distance de votre réseau, en lecture seule. Le lien de visioconférence est rendu à la clé du réseau, mais la page publique du réseau ne le montre pas.")
			],
			'learning\DateEnrollment' => [
				'title' => s("Inscriptions aux dates"),
				'group' => 'learning:date',
				'plural' => s("inscriptions"),
				'singular' => s("inscription"),
				'gender' => 'f',
				'description' => s("Les inscriptions aux dates de votre réseau, en lecture seule, avec les champs de l'export que le réseau télécharge à l'écran. Une inscription faite avec un compte rend l'identité de ce compte, une inscription faite sans compte l'identité saisie.")
			],
			'learning\Question' => [
				'title' => s("Questions des quiz"),
				'group' => 'learning:course',
				'plural' => s("questions"),
				'singular' => s("question"),
				'gender' => 'f',
				'description' => s("Les questions du quiz d'une leçon, chacune avec ses choix. Une question s'écrit toujours avec tous ses choix, et sa modification est toujours complète. Une question à une réponse a exactement un choix juste, une question à plusieurs réponses au moins un. Les images d'une question et de ses choix se déposent à l'écran, et une modification par l'API les garde. Supprimer la dernière question d'une leçon validée par son quiz, dans une formation publiée, est refusé avec l'erreur Question::deleteLastPublished. Une leçon passe en quiz par sa validation, une fois qu'elle a au moins une question.")
			]
		];

	}

	/**
	 * Une entrée remplace le schéma que la colonne donnerait : type et bornes y sont redits.
	 */
	public static function apiFields(): array {

		return [
			'learning\Block' => [
				'lesson' => [
					'type' => 'integer',
					'description' => s("Identifiant de la leçon qui porte le bloc"),
				],
				'media' => [
					'type' => 'string',
					'format' => 'uri',
					'nullable' => TRUE,
					'description' => s("Adresse de l'image d'un enfant de type block-item, ou null s'il n'en a pas. Elle ne s'écrit que par la route block/{id}/media"),
				],
				'anchor' => [
					'type' => 'string',
					'minLength' => 1,
					'maxLength' => 60,
					'pattern' => '^[a-z0-9]+(-[a-z0-9]+)*$',
					'nullable' => TRUE,
					'description' => s("Ancre d'un bloc, que la leçon rend en id=\"section-<anchor>\" et qu'un lien vise par #section-<anchor>. Le lien ouvre le volet qui la contient ou qu'elle désigne, et choisit l'étape qu'elle désigne. Elle ne se pose que sur un bloc block-section, block-subsection, block-text ou block-callout, sur un block-item d'un block-steps ou sur un block-panel d'un block-accordion, et un seul bloc de la leçon la porte. Facultative, elle reste telle quelle quand le corps ne la porte pas, et null ou une chaîne vide la retire. Renommer, déplacer ou copier la formation la garde, et un bloc dupliqué à l'écran n'a pas d'ancre"),
				],
			],
			'learning\Chapter' => [
				'name' => [
					'type' => 'string',
					'minLength' => 1,
					'maxLength' => 100,
					'description' => s("Nom du module, sans numéro, que l'écran ajoute devant le nom pour une formation en ligne"),
				],
			],
			// `subthemes` est rendu par `themeList`, sur l'élément `learning\Theme`, qui n'est pas une
			// ressource exposée : sa route vit dans le fichier d'API des formations, et les corrélations
			// se rattachent à la ressource du fichier qui les déclare (ApiDocFieldTypeSentinel). Le
			// schéma de la formation ne le publie pas, n'ayant pas ce champ dans sa liste.
			'learning\Course' => [
				'objectives' => [
					'type' => 'string',
					'nullable' => TRUE,
					'description' => s("Objectifs de la formation en texte HTML, l'ancienne forme, ou null. Une fois la liste des objectifs posée (objectiveList), l'API le rend null et refuse un texte envoyé avec l'erreur Course::objectives.listed ; null passe sans rien changer"),
				],
				'objectiveList' => [
					'type' => 'array',
					'nullable' => TRUE,
					'description' => s("Les objectifs de la formation dans leur ordre, que la fiche et l'attestation de présence lisent une fois la liste posée, même vide. Null tant que la liste n'a jamais été posée : le texte objectives tient alors lieu d'objectifs. La route course/{id}/objectiveList écrit la liste"),
					'items' => [
						'type' => 'object',
						'properties' => [
							'id' => ['type' => 'integer', 'description' => s("Identifiant de l'objectif")],
							'label' => ['type' => 'string', 'description' => s("Ce que la personne saura faire")],
						],
					],
				],
				'subtheme' => [
					'type' => 'integer',
					'nullable' => TRUE,
					'description' => s("Identifiant d'une sous-thématique de la thématique de la formation, que themeList rend avec chaque thématique, ou null. Exigée à la création et dans une modification complète, null compris. Une modification qui change la thématique sans elle vide la sous-thématique qui n'en fait plus partie"),
				],
				'subthemes' => [
					'type' => 'array',
					'description' => s("Les sous-thématiques de la thématique, dans leur ordre"),
					'items' => [
						'type' => 'object',
						'properties' => [
							'id' => ['type' => 'integer', 'description' => s("Identifiant de la sous-thématique")],
							'name' => ['type' => 'string', 'description' => s("Nom de la sous-thématique")],
							'position' => ['type' => 'integer', 'description' => s("Place dans la thématique, de zéro")],
						],
					],
				],
			],
			'learning\Date' => [
				'sequences' => [
					'type' => 'array',
					'description' => s("Les séances de la date, dans l'ordre où elles se tiennent, chacune sur un seul jour. Une date peut mêler des séances en présentiel et en visio, et ses séances en présentiel peuvent se tenir en plusieurs lieux"),
					'items' => [
						'type' => 'object',
						'properties' => [
							'startAt' => ['type' => 'string', 'format' => 'date-time', 'description' => s("Début de la séance")],
							'endAt' => ['type' => 'string', 'format' => 'date-time', 'description' => s("Fin de la séance, le même jour")],
							'mode' => ['type' => 'string', 'enum' => [DateSequence::ONSITE, DateSequence::REMOTE], 'description' => s("En présentiel ou en visio")],
							'place' => ['type' => 'string', 'nullable' => TRUE, 'description' => s("Lieu de la séance en présentiel, vide en visio")],
						],
					],
				],
				'priceCustom' => [
					'type' => 'boolean',
					'description' => s("Vrai quand la date porte ses propres prix et financements, vides compris. Faux quand elle suit ceux de sa formation, qui se lisent sur la formation, et price est alors vide"),
				],
			],
			'learning\DateEnrollment' => [
				'firstName' => [
					'type' => 'string',
					'nullable' => TRUE,
					'description' => s("Prénom, lu sur le compte de la personne quand elle s'est inscrite avec un compte"),
				],
				'lastName' => [
					'type' => 'string',
					'description' => s("Nom, lu sur le compte de la personne quand elle s'est inscrite avec un compte"),
				],
				'email' => [
					'type' => 'string',
					'format' => 'email',
					'description' => s("Adresse e-mail, lue sur le compte de la personne quand elle s'est inscrite avec un compte"),
				],
				'structureName' => [
					'type' => 'string',
					'nullable' => TRUE,
					'description' => s("La structure au nom de laquelle la personne s'est inscrite, ou celle qu'elle a saisie sans compte. Vide pour une inscription à titre personnel"),
				],
				// Le describer la nomme en heures, l'unité de sa saisie à l'écran : la colonne et la valeur rendue sont en minutes
				'attendedMinutes' => [
					'type' => 'integer',
					'nullable' => TRUE,
					'description' => s("Durée de présence en minutes, quand elle diffère de celle de la date, et vide quand elle lui est égale"),
				],
			],
			'learning\Lesson' => [
				'objective' => [
					'type' => 'string',
					'nullable' => TRUE,
					'maxLength' => Lesson::model()->getPropertyRange('objective')[1],
					'description' => s("Objectif de la leçon, en texte brut, ou null. Facultatif : absent d'une création, la leçon n'a pas d'objectif, et absent d'une modification complète, il reste tel quel"),
				],
				'mandatory' => [
					'type' => 'boolean',
					'description' => s("Vrai quand la leçon compte parmi celles qu'un lecteur doit avoir suivies pour que la formation soit terminée et que le groupe en soit prévenu. Facultatif : absent d'une création, la leçon est obligatoire, et absent d'une modification complète, il reste tel quel. Il s'envoie en true ou false : null vaut false et rend la leçon facultative"),
				],
				'content' => [
					'type' => 'string',
					'nullable' => TRUE,
					'description' => s("Contenu de la leçon en HTML, lu dans les textes de ses blocs mis bout à bout"),
				],
				'format' => [
					'type' => 'string',
					'enum' => [Lesson::VIDEO, Lesson::STEPS, Lesson::TEXT, Lesson::EMPTY],
					'description' => s("Forme de la leçon, calculée sur son contenu. Elle vaut video quand la leçon porte une vidéo, sinon steps quand elle porte des étapes numérotées, sinon text quand elle porte un texte ou un quiz, et empty quand elle n'a rien à lire"),
				],
			],
			'learning\Question' => [
				'lesson' => [
					'type' => 'integer',
					'description' => s("Identifiant de la leçon qui porte la question, donné à la création. Une question ne change jamais de leçon"),
				],
				'choices' => [
					'type' => 'array',
					'minItems' => Question::CHOICES_MIN,
					'maxItems' => Question::CHOICES_MAX,
					'description' => s("Les choix de la question dans leur ordre, de {min} à {max}. Un choix neuf se décrit par label et correct. Dans une modification, un choix déjà enregistré se désigne par son id, et un choix enregistré que la liste ne reprend pas est supprimé avec les réponses des lecteurs qui l'avaient coché : une liste renvoyée sans les id remplace donc tous les choix. Un id qui n'est pas celui d'un choix de la question est refusé en 404, un id répété avec l'erreur Question::choices.repeated, et un id qui n'est pas un entier positif avec l'erreur Question::choices.check.", ['min' => Question::CHOICES_MIN, 'max' => Question::CHOICES_MAX]),
					'items' => [
						'type' => 'object',
						'required' => ['label', 'correct'],
						'properties' => [
							'id' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("Identifiant d'un choix de cette question, à renvoyer pour le garder, absent ou null pour un choix neuf")],
							'label' => ['type' => 'string', 'nullable' => TRUE, 'maxLength' => Choice::model()->getPropertyRange('label')[1], 'description' => s("Libellé du choix")],
							'correct' => ['type' => 'boolean', 'description' => s("Vrai quand le choix est juste")],
							'position' => ['type' => 'integer', 'description' => s("Place du choix dans la question, de zéro, rendue en lecture")],
						],
					],
				],
			],
		];

	}

	public static function apiRoutes(): array {

		$integer = ['type' => 'integer'];

		$list = fn(array $properties) => [
			'type' => 'object',
			'properties' => [
				'list' => [
					'type' => 'array',
					'items' => ['type' => 'object', 'properties' => $properties]
				]
			]
		];

		// Les quatre routes de rang prennent la même liste et rendent le rang de chaque élément.
		$order = fn(string $description) => [
			'type' => 'object',
			'required' => ['ids'],
			'properties' => [
				'ids' => [
					'type' => 'array',
					'items' => $integer,
					'description' => $description,
				],
			],
		];

		$ordered = fn(string $description) => [
			'description' => $description,
			'schema' => $list([
				'id' => $integer,
				'position' => ['type' => 'integer', 'description' => s("Rang, de zéro")]
			])
		];

		return [
			'GET lesson/{id}/blocksList' => ['resource' => 'learning\Block', 'label' => s("Lister les blocs d'une leçon")],
			'PUT block/{id}/media' => [
				'label' => s("Déposer l'image d'un bloc"),
				'body' => [
					'type' => 'object',
					'required' => ['content'],
					'properties' => [
						'content' => [
							'type' => 'string',
							'format' => 'byte',
							'description' => s("Le fichier encodé en base64, {size} Mo au plus, refusé en 413 au-delà. Le format est établi en décodant le contenu, et jpeg, png, gif, bmp, webp et svg sont acceptés en entrée. L'original est gardé jusqu'à {length} px sur son plus grand côté, réduit au-delà, et des formats de {medium} et {large} px en sont tirés. Un gif ou un webp animé garde son animation jusqu'à {frames} images et {pixels} millions de pixels (nombre d'images fois l'aire du canevas), et il est refusé au-delà en 400 avec l'erreur media_invalid_format, comme un gif d'une seule image de plus de {pixels} millions de pixels.", [
								'size' => \media\MediaSetting::MAX_API_IMAGE_SIZE,
								'length' => \media\MediaSetting::$types['block-item']['imageMaxLength'],
								'medium' => \media\MediaSetting::$types['block-item']['imageFormat']['m'],
								'large' => \media\MediaSetting::$types['block-item']['imageFormat']['l'],
								'frames' => \media\MediaSetting::$types['block-item']['imageAnimated']['frames'],
								'pixels' => \media\MediaSetting::$types['block-item']['imageAnimated']['pixels'] / 1000000,
							]),
						],
					],
				],
			],
			'DELETE block/{id}/media' => [
				'label' => s("Retirer l'image d'un bloc"),
				'body' => FALSE,
			],
			'POST block/image' => [
				'label' => s("Déposer une photo pour le texte d'un bloc"),
				'body' => [
					'type' => 'object',
					'required' => ['lesson', 'content'],
					'properties' => [
						'lesson' => [
							'type' => 'integer',
							'description' => s("Identifiant de la leçon dont un texte citera la photo"),
						],
						'content' => [
							'type' => 'string',
							'format' => 'byte',
							'description' => s("Le fichier encodé en base64, {value} Mo au plus, refusé en 413 au-delà. Le format est établi en décodant le contenu, et seuls jpeg, png, gif et webp sont acceptés, tout autre format étant refusé en 400 avec l'erreur media_invalid_format.", \block\BlockSetting::FIGURE_API_SIZE_MAX),
						],
					],
				],
				'response' => [
					'description' => s("La photo hébergée, que le texte cite par son hash. La figure se colle telle quelle dans le content d'un bloc de texte, d'un onglet ou d'un pli, ou d'une leçon, une légende pouvant suivre l'image en figcaption. Une photo qu'aucun texte ne cite est retirée après cinq jours. Une figure que le nettoyage retirerait, parce que le bloc n'accepte pas de photo ou qu'un attribut manque, est refusée avec l'erreur Block::content.figure ou Lesson::content.figure."),
					'schema' => [
						'type' => 'object',
						'properties' => [
							'hash' => ['type' => 'string', 'description' => s("Identifiant de la photo, à poser en data-xyz")],
							'width' => ['type' => 'integer', 'description' => s("Largeur en pixels, à poser en data-w et data-xyz-w")],
							'height' => ['type' => 'integer', 'description' => s("Hauteur en pixels, à poser en data-h et data-xyz-h")],
							'color' => ['type' => 'string', 'description' => s("Couleur dominante, à poser en data-color")],
							'version' => ['type' => 'integer', 'description' => s("Version de la photo, à poser en data-xyz-version")],
							'url' => ['type' => 'string', 'format' => 'uri', 'description' => s("Adresse de la photo, à poser en data-url")],
							'figure' => ['type' => 'string', 'description' => s("La figure prête à coller, avec tous ces attributs")],
						],
					],
				],
			],
			'GET course/{id}/chapterList' => ['resource' => 'learning\Chapter', 'label' => s("Lister les modules d'une formation")],
			'GET course/{id}/phasesList' => ['resource' => 'learning\Phase', 'label' => s("Lister les phases d'une formation")],
			'GET chapter/{id}/lessonList' => ['resource' => 'learning\Lesson', 'label' => s("Lister les leçons d'un module")],
			'GET courseDate/{id}/enrollmentList' => ['resource' => 'learning\DateEnrollment', 'label' => s("Lister les inscriptions à une date")],
			'GET themeList' => [
				'label' => s("Lister les thématiques"),
				'response' => [
					'description' => s("Les thématiques qu'une formation peut porter, dans leur ordre."),
					'schema' => $list([
						'id' => $integer,
						'name' => ['type' => 'string'],
						'icon' => ['type' => 'string'],
						'color' => ['type' => 'string'],
						'position' => $integer
					])
				]
			],
			'GET levelList' => [
				'label' => s("Lister les niveaux"),
				'response' => [
					'description' => s("Les niveaux qu'une formation peut porter, dans leur ordre."),
					'schema' => $list([
						'id' => $integer,
						'name' => ['type' => 'string'],
						'position' => $integer
					])
				]
			],
			'GET lesson/{id}/questionsList' => ['resource' => 'learning\Question', 'label' => s("Lister les questions du quiz d'une leçon")],
			'GET course/{id}/usage' => [
				'label' => s("Lire le bilan d'une formation"),
				'response' => [
					'description' => s("Ce que les lecteurs font de la formation sur une période, en nombres et sans aucun lecteur nommé. La période va d'un lundi jusqu'à aujourd'hui, pour que chaque semaine soit entière, et le paramètre period choisit ce lundi. Avec 30d et 90d (par défaut), c'est le lundi qui précède le premier des 30 ou 90 derniers jours, aujourd'hui compris, ou ce premier jour s'il tombe un lundi. Avec 12m, c'est le lundi qui suit le premier jour du mois d'il y a onze mois, ou ce jour s'il tombe un lundi, ce qui donne toujours douze pas avec step=month. Avec all, c'est le lundi qui précède la première inscription confirmée, ou à défaut la publication de la formation, ou sa création si elle n'est pas publiée, ou ce jour s'il tombe un lundi. Les comptes sur la période partent de ce lundi. Avec step=month, la première barre de la série porte le premier jour de son mois mais ne compte qu'à partir de from. Le paramètre step donne le pas de la série, week (par semaine, par défaut) ou month (par mois), et month est refusé sur 30d. Une formation à dates n'a pas de bilan, et l'API la refuse en 400 avec l'erreur Course::usage.dated."),
					'schema' => [
						'type' => 'object',
						'properties' => [
							'course' => $integer,
							'period' => ['type' => 'string', 'enum' => UsageLib::PERIODS],
							'from' => ['type' => 'string', 'format' => 'date', 'description' => s("Premier jour de la période, toujours un lundi")],
							'to' => ['type' => 'string', 'format' => 'date', 'description' => s("Dernier jour de la période, aujourd'hui")],
							'step' => ['type' => 'string', 'enum' => UsageLib::STEPS, 'description' => s("Pas de la série")],
							'readers' => ['type' => 'integer', 'description' => s("Lecteurs inscrits à ce jour")],
							'readersEver' => ['type' => 'integer', 'description' => s("Inscriptions confirmées un jour, celles des lecteurs partis depuis comprises")],
							'readersCompleted' => ['type' => 'integer', 'description' => s("Lecteurs qui ont suivi toutes les leçons, à ce jour")],
							'completionRate' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("Part des inscriptions confirmées un jour dont le lecteur a suivi toutes les leçons, en pour cent, nulle sans inscription")],
							'enrolled' => ['type' => 'integer', 'description' => s("Inscriptions confirmées sur la période")],
							'readersActive' => ['type' => 'integer', 'description' => s("Lecteurs qui ont suivi au moins une leçon sur la période")],
							'completed' => ['type' => 'integer', 'description' => s("Lecteurs dont la dernière leçon suivie tombe dans la période")],
							'reviews' => [
								'type' => 'object',
								'description' => s("Avis affichés déposés sur la période"),
								'properties' => [
									'count' => $integer,
									'rating' => ['type' => 'number', 'nullable' => TRUE, 'description' => s("Note moyenne sur 5, nulle sans avis")],
									'distribution' => ['type' => 'object', 'description' => s("Nombre d'avis par note, de 5 à 1")]
								]
							],
							'series' => [
								'type' => 'array',
								'description' => s("Un élément par pas de la période, pas vides compris"),
								'items' => ['type' => 'object', 'properties' => [
									'date' => ['type' => 'string', 'format' => 'date', 'description' => s("Premier jour du pas")],
									'enrolled' => $integer,
									'readersActive' => $integer,
									'completed' => $integer,
									'reviews' => $integer
								]]
							],
							'lessons' => [
								'type' => 'array',
								'description' => s("Chaque leçon dans l'ordre du programme, sur la période"),
								'items' => ['type' => 'object', 'properties' => [
									'lesson' => $integer,
									'readersDone' => ['type' => 'integer', 'description' => s("Lecteurs qui l'ont suivie")],
									'medianSeconds' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("Temps médian passé par ses lecteurs, en secondes")],
									'quizFirstAttemptRate' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("Pour une leçon validée par quiz, part des premiers essais réussis, en pour cent")]
								]]
							]
						]
					]
				]
			],
			'PUT course/{id}/objectiveList' => [
				'label' => s("Écrire les objectifs d'une formation"),
				'body' => [
					'type' => 'object',
					'required' => ['objectives'],
					'properties' => [
						'objectives' => [
							'type' => 'array',
							'description' => s("Tous les objectifs de la formation, {max} au plus, dans l'ordre voulu. Décrivez un objectif neuf par son label, et un objectif déjà enregistré aussi par son id ; l'API retire un objectif enregistré que la liste ne reprend pas : une liste renvoyée sans les id remplace donc tous les objectifs. Une liste vide les retire tous. La première liste posée remplace le texte objectives, qui reste en base sans être ni lu ni écrit. Un id qui n'est pas celui d'un objectif de la formation, un id répété ou un label vide sont refusés avec l'erreur Course::objectiveList.check, une liste trop longue avec l'erreur Course::objectiveList.max, une liste qui retire un objectif sur lequel un stagiaire a donné son niveau avec l'erreur Course::objectiveList.answered, et rien ne change. Un tel objectif garde son id, et vous pouvez reprendre son label.", ['max' => Objective::MAX]),
							'items' => [
								'type' => 'object',
								'required' => ['label'],
								'properties' => [
									'id' => ['type' => 'integer', 'nullable' => TRUE, 'description' => s("Identifiant d'un objectif de cette formation, à renvoyer pour le garder, absent ou null pour un objectif neuf")],
									'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => Objective::model()->getPropertyRange('label')[1], 'description' => s("Ce que la personne saura faire")],
								],
							],
						],
					],
				],
			],
			'PUT course/{id}/chaptersOrder' => [
				'label' => s("Ranger les modules d'une formation"),
				'body' => $order(s("Les identifiants de tous les modules de la formation, chacun une fois, dans l'ordre voulu. Une liste qui en oublie un, en répète un ou en cite un d'une autre formation est refusée avec l'erreur Chapter::positionsIncomplete, et rien ne change.")),
				'response' => $ordered(s("Les modules de la formation dans leur nouvel ordre.")),
			],
			'PUT chapter/{id}/lessonsOrder' => [
				'label' => s("Ranger les leçons d'un module"),
				'body' => $order(s("Les identifiants de toutes les leçons du module, chacune une fois, dans l'ordre voulu. Une liste qui en oublie une, en répète une ou en cite une d'un autre module est refusée avec l'erreur Lesson::positionsIncomplete, et rien ne change.")),
				'response' => $ordered(s("Les leçons du module dans leur nouvel ordre.")),
			],
			'PUT lesson/{id}/blocksOrder' => [
				'label' => s("Ranger les blocs d'une leçon"),
				'body' => $order(s("Les identifiants de tous les blocs de premier niveau de la leçon, ceux dont parent est null, chacun une fois, dans l'ordre voulu. Les enfants d'un bloc gardent leur ordre, qui est celui de leur création. Une liste qui en oublie un, en répète un, cite un enfant ou un bloc d'une autre leçon est refusée avec l'erreur Block::positionsIncomplete, et rien ne change.")),
				'response' => $ordered(s("Les blocs de premier niveau de la leçon dans leur nouvel ordre.")),
			],
			'PUT lesson/{id}/questionsOrder' => [
				'label' => s("Ranger les questions du quiz d'une leçon"),
				'body' => $order(s("Les identifiants de toutes les questions de la leçon, chacune une fois, dans l'ordre voulu. Une liste qui en oublie une, en répète une ou en cite une d'une autre leçon est refusée avec l'erreur Question::positionsIncomplete, et rien ne change.")),
				'response' => $ordered(s("Les questions de la leçon dans leur nouvel ordre.")),
			],
		];

	}

}
?>
