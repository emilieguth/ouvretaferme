<?php
namespace learning;

/**
 * La copie d'une formation (`CourseLib::duplicate()`) reprend ses propriétés par soustraction : tout
 * ce que le modèle porte, moins `CourseLib::PROPERTIES_NOT_COPIED`. Une colonne ajoutée dans un lot
 * suivant part donc dans la copie sans que personne l'ait décidé, et une table fille ajoutée (un
 * partage, un avis) n'y part jamais. Aucun code du package ne le rappellera à son auteur.
 *
 * L'inventaire déclare, pour chaque module rattaché à une formation, s'il est copié, et pour chaque
 * propriété d'un module copié, si elle est reprise ou non, avec sa raison. Il est comparé dans les
 * deux sens au modèle et à la liste du Lib.
 *
 * Lancement : dev/test package=learning file=CourseCopySentinel
 */
class CourseCopySentinelTest extends \Test {

	/**
	 * Les modules qui portent une formation et que la copie laisse, avec leur raison.
	 */
	const MODULES_NOT_COPIED = [
		'Announcement' => 'les comptes prévenus de l\'ouverture de l\'original ; la copie naît en brouillon, et ses propres partages l\'annonceront',
		'Date' => 'les sessions de l\'original, tenues à un jour et en un lieu qui sont les siens ; la copie naît en brouillon et se date à son tour',
		'DateSheet' => 'les feuilles signées des dates de l\'original, preuves de présences qui ont eu lieu ; elles suivent les dates, que la copie ne reprend pas',
		'Enrollment' => 'les lecteurs de l\'original, qui ne se sont pas inscrits à la copie',
		'EnrollmentAnswer' => 'les réponses des inscrits de l\'original, qui suivent leur inscription',
		'EnrollmentQuestionExclusion' => 'les questions du réseau que l\'original ne pose pas : la copie naît en les posant toutes',
		'Faq' => 'la FAQ appartient à la structure, pas à une formation : sa propriété `question` en est le texte, pas une question de quiz, et son renvoi vers un module reste sur le module de l\'original',
		'Progress' => 'la progression de ces lecteurs, qui suit leur inscription',
		'Reading' => 'les lectures des stagiaires de l\'original, qui suivent leur inscription',
		'Requirement' => 'plus lue ni écrite depuis que ses cases sont des questions `check` de leur formation (décidé le 2026-11-06), qui partent avec la copie ; la table attend son `DROP`',
		'Response' => 'les tentatives des lecteurs de l\'original, à ses questions à lui',
		'Review' => 'les avis de l\'original, donnés par ceux qui l\'ont suivi ; la copie naît en brouillon, hors du catalogue public',
		'Share' => 'les promotions de l\'original : une copie naît en brouillon, et seule une formation publiée se partage',
		'SurveyAnswer' => 'les réponses au questionnaire de satisfaction des dates de l\'original, qui suivent leur questionnaire',
		'SurveyQuestion' => 'les questionnaires de satisfaction envoyés aux dates de l\'original, copiés au jour de l\'envoi ; la copie naît sans date',
	];

	/**
	 * Chaque propriété des modules copiés : `TRUE` reprise, `FALSE` laissée, et pourquoi.
	 */
	const PROPERTIES = [
		'Course' => [
			'id' => [FALSE, 'posé par la base'],
			'community' => [FALSE, 'le groupe qui reçoit la copie, posé par la page'],
			'type' => [TRUE, 'le type, que la copie garde dans son groupe'],
			'name' => [FALSE, 'le titre de la copie, posté'],
			'summary' => [TRUE, 'la présentation'],
			'description' => [TRUE, 'les enjeux, lus avant de s\'inscrire à une date'],
			'audience' => [TRUE, 'le public visé'],
			'prerequisites' => [TRUE, 'les prérequis'],
			'checks' => [TRUE, 'ce que Ouvretaferme vérifie avant l\'inscription, que la copie garde (décidé le 2026-10-31)'],
			'objectives' => [TRUE, 'le texte des objectifs, lu tant que la liste n\'est pas posée'],
			'objectivesListedAt' => [TRUE, 'la liste posée, que la copie reprend avec ses objectifs'],
			'access' => [TRUE, 'les modalités d\'accès'],
			'accessibility' => [TRUE, 'l\'accessibilité'],
			'recognition' => [TRUE, 'la reconnaissance'],
			'preparation' => [TRUE, 'ce que la personne prépare avant une date, du même contenu que la présentation'],
			'theme' => [TRUE, 'le classement, que la copie garde pour être publiable'],
			'subtheme' => [TRUE, 'la sous-thématique, qui suit la thématique reprise'],
			'level' => [TRUE, 'le niveau'],
			'diagnostic' => [FALSE, 'le niveau de la formation dans le diagnostic de son réseau, qui n\'en tient qu\'une par niveau : une copie dans le même réseau l\'éteindrait (décidé le 2026-12-13)'],
			'vignette' => [FALSE, 'dupliquée à part sous un hash neuf, pour que chacune la remplace sans toucher l\'autre'],
			'status' => [FALSE, 'la copie naît brouillon'],
			'catalog' => [FALSE, 'posé par create() d\'après l\'auteur de la copie'],
			'catalogReason' => [FALSE, 'le motif d\'une décision sur l\'original, qui ne regarde pas la copie (lot L14)'],
			'catalogAt' => [FALSE, 'la date d\'une demande ou d\'une décision sur l\'original (lot L14)'],
			'featured' => [FALSE, 'le choix de l\'équipe pour « Premiers pas » porte sur l\'original, et la copie naît hors catalogue (lot catalogue-attractif)'],
			'featuredAt' => [FALSE, 'la date de ce choix, qui ne regarde pas la copie (lot catalogue-attractif)'],
			'help' => [FALSE, 'le réseau des tutoriels ne tient qu\'une aide (`Course::help.unique`) : la copie naît sans la tenir, et se désigne par l\'API'],
			'open' => [FALSE, 'la copie naît réservée aux comptes, la lecture libre se rouvre à la main'],
			'offer' => [FALSE, 'la copie naît sans offre : chaque réseau choisit la sienne, et ce qu\'il paie ou fait payer ne se décide pas par la copie d\'un autre (lot L15a)'],
			'priceFunded' => [FALSE, 'la copie naît sans prix : la reprise dans le même réseau, décidée le 02/10, reste à écrire (lot tarification)'],
			'price' => [FALSE, 'la copie naît sans prix : la reprise dans le même réseau, décidée le 02/10, reste à écrire (lot tarification)'],
			'funding' => [FALSE, 'la copie naît sans prix : la reprise dans le même réseau, décidée le 02/10, reste à écrire (lot tarification)'],
			'fundingNote' => [FALSE, 'la copie naît sans prix : la reprise dans le même réseau, décidée le 02/10, reste à écrire (lot tarification)'],
			'priceSubscribed' => [FALSE, 'la copie naît sans prix, donc sans prix pour les structures abonnées (lots G133 et G168)'],
			'externalOnly' => [FALSE, 'la copie naît ouverte à l\'inscription sur Ouvretaferme : où s\'inscrire est le choix de chaque réseau, pas celui de l\'original (lot annuaire)'],
			'externalUrl' => [FALSE, 'l\'adresse de la formation sur le site de l\'organisme de l\'original, qui ne désigne pas la copie (lot annuaire)'],
			'enrollmentPaused' => [FALSE, 'la copie naît ouverte aux inscriptions : la pause est un geste du réseau sur sa formation, pas une propriété du contenu (lot T13)'],
			'enrollmentEndDays' => [TRUE, 'le délai de clôture des inscriptions, une règle de la formation que la copie garde et que chaque date applique (lot G153)'],
			'courseOnline' => [FALSE, 'posé : celle de l\'original dans le même réseau, aucune dans un autre, où elle ne serait pas lisible (lot G73)'],
			'copiedFrom' => [FALSE, 'posé : l\'original s\'il est de l\'équipe, sinon son origine'],
			'publishedAt' => [FALSE, 'la copie n\'a jamais été publiée'],
			'createdAt' => [FALSE, 'posé par la base'],
			'createdBy' => [FALSE, 'le compte qui copie, posé par le cadriciel'],
			'updatedAt' => [FALSE, 'posé par la base'],
		],
		'Chapter' => [
			'id' => [FALSE, 'posé par la base'],
			'course' => [FALSE, 'la copie'],
			'phase' => [FALSE, 'reposée sur la phase copiée qui correspond, par CourseLib::duplicate()'],
			'name' => [TRUE, 'le titre du module'],
			'summary' => [TRUE, 'son résumé'],
			'position' => [FALSE, 'recompté par ChapterLib::create(), dans l\'ordre de l\'original'],
			'token' => [FALSE, 'le lien de partage de l\'original ne s\'ouvre que sur son module, et l\'index unique refuserait le même jeton (lot G154)'],
			'createdAt' => [FALSE, 'posé par la base'],
		],
		'Phase' => [
			'id' => [FALSE, 'posé par la base'],
			'course' => [FALSE, 'la copie'],
			'name' => [TRUE, 'le titre de la phase'],
			'summary' => [TRUE, 'son résumé'],
			'color' => [TRUE, 'la couleur de son univers'],
			'position' => [FALSE, 'recompté par PhaseLib::create(), dans l\'ordre de l\'original'],
			'createdAt' => [FALSE, 'posé par la base'],
		],
		'Lesson' => [
			'id' => [FALSE, 'posé par la base'],
			'course' => [FALSE, 'la copie'],
			'chapter' => [FALSE, 'le module copié qui correspond'],
			'name' => [TRUE, 'le titre de la leçon'],
			'objective' => [TRUE, 'son objectif'],
			'format' => [TRUE, 'sa forme'],
			'minutes' => [TRUE, 'sa durée'],
			'activityMinutes' => [TRUE, 'la durée de son activité'],
			'validation' => [TRUE, 'sa validation'],
			'quizThreshold' => [TRUE, 'le seuil du quiz'],
			'deliverable' => [TRUE, 'le livrable attendu'],
			'mandatory' => [TRUE, 'son caractère obligatoire'],
			'feature' => [TRUE, 'la fonctionnalité qu\'elle présente, la copie restant dans le réseau de l\'original'],
			'written' => [TRUE, 'écrite ou vide, comme l\'original, dont les blocs sont copiés tels quels'],
			'position' => [FALSE, 'recompté par LessonLib::create(), dans l\'ordre de l\'original'],
			'createdAt' => [FALSE, 'posé par la base'],
			'updatedAt' => [FALSE, 'posé par la base'],
		],
		'Objective' => [
			'id' => [FALSE, 'posé par la base'],
			'course' => [FALSE, 'la copie'],
			'label' => [TRUE, 'le libellé de l\'objectif'],
			'position' => [TRUE, 'son rang, dans l\'ordre de l\'original'],
			'createdAt' => [FALSE, 'posé par la base'],
		],
		'Staff' => [
			'id' => [FALSE, 'posé par la base'],
			'course' => [FALSE, 'la copie'],
			'supervisor' => [FALSE, 'la personne de l\'original, la copie restant dans son groupe : posée par CourseLib::duplicate(), ligne par ligne'],
			'role' => [TRUE, 'son rôle dans la formation'],
			'contact' => [TRUE, 'le contact de la formation, seul de sa copie comme il l\'était de l\'original'],
			'position' => [FALSE, 'recompté par StaffLib::create(), dans l\'ordre de l\'original'],
		],
		'EnrollmentQuestion' => [
			'id' => [FALSE, 'posé par la base'],
			'community' => [FALSE, 'le réseau de la copie, le même que celui de l\'original'],
			'course' => [FALSE, 'la copie'],
			'label' => [TRUE, 'la question posée à l\'inscription, que la copie garde avec les cases à cocher (décidé le 2026-11-06)'],
			'kind' => [TRUE, 'posée à l\'inscription ou au questionnaire de satisfaction, que la copie pose au même endroit'],
			'replaces' => [TRUE, 'la question du réseau qu\'elle remplace dans le questionnaire, la même pour une copie dans le même réseau ; dans un autre, CourseLib::duplicate() laisse la remplaçante'],
			'type' => [TRUE, 'son type'],
			'scaleLow' => [TRUE, 'le libellé du 1 d\'une échelle'],
			'scaleHigh' => [TRUE, 'le libellé du 5 d\'une échelle'],
			'other' => [TRUE, 'le choix « Autre, à préciser »'],
			'summary' => [TRUE, 'le rôle de la question dans la synthèse du réseau, repris tel quel'],
			'required' => [TRUE, 'obligatoire ou non'],
			'position' => [FALSE, 'recompté par EnrollmentQuestionLib::create(), dans l\'ordre de l\'original'],
			'status' => [TRUE, 'active, seules les questions actives étant copiées'],
			'createdAt' => [FALSE, 'posé par la base'],
			'createdBy' => [FALSE, 'le compte qui copie, posé par le cadriciel'],
		],
		'EnrollmentChoice' => [
			'id' => [FALSE, 'posé par la base'],
			'question' => [FALSE, 'la question copiée qui correspond'],
			'label' => [TRUE, 'le libellé'],
			'position' => [TRUE, 'le rang dans la question, repris tel quel'],
		],
		'Attachment' => [
			'id' => [FALSE, 'posé par la base'],
			'lesson' => [FALSE, 'la leçon copiée qui correspond'],
			'course' => [FALSE, 'la copie'],
			'name' => [TRUE, 'le nom affiché'],
			'hash' => [TRUE, 'le même média, gardé par le nettoyage tant qu\'une ligne le porte'],
			'position' => [FALSE, 'recompté par AttachmentLib::create(), dans l\'ordre de l\'original'],
			'createdAt' => [FALSE, 'posé par la base'],
			'createdBy' => [FALSE, 'le compte qui copie, posé par le cadriciel'],
		],
		'Question' => [
			'id' => [FALSE, 'posé par la base'],
			'lesson' => [FALSE, 'la leçon copiée qui correspond'],
			'statement' => [TRUE, 'l\'énoncé'],
			'image' => [TRUE, 'la même image, gardée par le nettoyage tant qu\'une question ou un choix la porte'],
			'type' => [TRUE, 'une ou plusieurs réponses justes'],
			'explanation' => [TRUE, 'l\'explication montrée après la réponse'],
			'position' => [FALSE, 'recompté par QuestionLib::create(), dans l\'ordre de l\'original'],
		],
		'Choice' => [
			'id' => [FALSE, 'posé par la base'],
			'question' => [FALSE, 'la question copiée qui correspond'],
			'label' => [TRUE, 'le libellé'],
			'image' => [TRUE, 'la même image, comme celle de la question'],
			'correct' => [TRUE, 'juste ou non'],
			'position' => [TRUE, 'le rang dans la question, repris tel quel'],
		],
	];

	/**
	 * Tout module du package rattaché à une formation, directement ou par sa leçon ou sa question,
	 * est déclaré, copié ou laissé.
	 */
	public function testModules(): void {

		$modules = [];

		foreach(glob(__DIR__.'/../module/*.m.php') as $path) {

			$module = basename($path, '.m.php');
			$class = __NAMESPACE__.'\\'.$module;

			if($module !== 'Course' and array_intersect(['course', 'lesson', 'question'], $class::model()->getProperties()) === []) {
				continue;
			}

			$modules[] = $module;

		}

		$declared = array_merge(array_keys(self::PROPERTIES), array_keys(self::MODULES_NOT_COPIED));

		$undeclared = array_diff($modules, $declared);
		$obsolete = array_diff($declared, $modules);

		$this->assertEquals([], array_values($undeclared), 'module rattaché à une formation que la copie ne déclare ni copier ni laisser : '.implode(', ', $undeclared));
		$this->assertEquals([], array_values($obsolete), 'module déclaré qui n\'est plus rattaché à une formation : '.implode(', ', $obsolete));

		$copied = array_map(fn(string $class) => substr($class, strlen(__NAMESPACE__) + 1), array_keys(CourseLib::PROPERTIES_NOT_COPIED));

		$this->assertEquals([], array_values(array_diff(array_keys(self::PROPERTIES), $copied)), 'module déclaré copié sans liste dans CourseLib::PROPERTIES_NOT_COPIED : '.implode(', ', array_diff(array_keys(self::PROPERTIES), $copied)));
		$this->assertEquals([], array_values(array_diff($copied, array_keys(self::PROPERTIES))), 'module de CourseLib::PROPERTIES_NOT_COPIED absent de l\'inventaire : '.implode(', ', array_diff($copied, array_keys(self::PROPERTIES))));

	}

	/**
	 * Chaque propriété d'un module copié est déclarée, et ce qui est déclaré laissé est exactement
	 * ce que le Lib laisse.
	 */
	public function testProperties(): void {

		foreach(self::PROPERTIES as $module => $properties) {

			$class = __NAMESPACE__.'\\'.$module;

			$real = $class::model()->getProperties();

			$undeclared = array_diff($real, array_keys($properties));
			$obsolete = array_diff(array_keys($properties), $real);

			$this->assertEquals([], array_values($undeclared), $module.', propriété que la copie reprendrait sans l\'avoir décidé : '.implode(', ', $undeclared));
			$this->assertEquals([], array_values($obsolete), $module.', propriété déclarée qui n\'existe plus : '.implode(', ', $obsolete));

			$notCopied = array_keys(array_filter($properties, fn(array $declaration) => $declaration[0] === FALSE));
			$notCopiedLib = CourseLib::PROPERTIES_NOT_COPIED[$class];

			$missing = array_diff($notCopied, $notCopiedLib);
			$extra = array_diff($notCopiedLib, $notCopied);

			$this->assertEquals([], array_values($missing), $module.', déclarée laissée mais reprise par CourseLib::duplicate() : '.implode(', ', $missing));
			$this->assertEquals([], array_values($extra), $module.', laissée par CourseLib::duplicate() mais déclarée reprise : '.implode(', ', $extra));

		}

	}

}
?>
