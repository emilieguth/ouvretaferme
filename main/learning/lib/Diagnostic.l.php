<?php
namespace learning;

/**
 * Le diagnostic de positionnement d'un réseau de formation, repris à l'identique du questionnaire que
 * C4C Consulting a écrit hors du produit (version 14, décidé le 2026-12-13) : onze étapes dont deux
 * posées seulement aux candidats au niveau 2, des points par réponse, un score de prérequis du niveau 2
 * et sept domaines.
 *
 * Un diagnostic propre à ce questionnaire, et non un moteur : les questions, leurs points et les seuils
 * vivent ici, leurs textes dans `DiagnosticUi`. Un réseau l'a quand une formation publiée porte chaque
 * niveau (`Course::diagnostic`), et le résultat recommande l'une ou l'autre.
 *
 * Les réponses sont un tableau d'entiers par étape : le rang de l'option choisie, la liste des rangs pour
 * une question à choix multiples, le cran (0 pas encore, 1 avec de l'aide, 2 seul·e) de chaque ligne
 * d'une grille.
 */
class DiagnosticLib extends DiagnosticCrud {

	const STEPS = ['Q1', 'Q3', 'Q4', 'TB', 'Q7', 'VM', 'V2', 'TB2', 'QA', 'V7', 'Q5'];

	// Les deux étapes posées seulement quand le socle est acquis et les prérequis à 60 % au moins (`isGateOpen()`).
	const STEPS_ADVANCED = ['QA', 'V7'];

	const SITUATION = ['Q1a' => 7, 'Q1b' => 5, 'Q1c' => 7];

	// Les points de chaque option, dans l'ordre des options.
	const POINTS = [
		'Q3' => [0, 1, 2, 3, 3, 3],
		'Q4' => [0, 0, 1, 1, 2, 3, 3, 2, 0],
		'TB' => [0, 1, 2],
		'VM' => [0, 2, 0, 0],
		'V2' => [0, 2, 3, 0, 0],
		'TB2' => [0, 2, 0, 0, 0],
		'V7' => [0, 3, 0, 0],
		'Q5' => [1, 1, 1, 2, 1, 2, 2, 0],
	];

	// Le rang de « Je ne sais pas » dans chaque mise en situation.
	const DONT_KNOW = ['VM' => 3, 'V2' => 4, 'TB2' => 4, 'V7' => 3];

	// Le domaine que chaque question note, et son axe : K les connaissances vérifiées, P les pratiques.
	const DOMAINS = ['Q3' => 'doc', 'Q4' => 'pil', 'VM' => 'mar', 'V2' => 'doc', 'V7' => 'sim'];
	const AXES = ['Q3' => 'P', 'Q4' => 'P', 'VM' => 'K', 'V2' => 'K', 'V7' => 'K'];

	// Le domaine de chaque ligne des deux grilles d'auto-évaluation, l'axe S des savoir-faire déclarés.
	const GRIDS = [
		'Q7' => ['doc', 'doc', 'doc', 'tre', 'mar'],
		'QA' => ['fin', 'fin', 'cout', 'sim', 'pil', 'pil'],
	];


	// « Je n'utilise pas d'outil particulier » décoche les autres outils.
	const Q4_NONE = 0;
	const Q5_MAX = 2;

	const WEIGHT_KNOWLEDGE = 0.60;
	const WEIGHT_SKILLS = 0.25;
	const WEIGHT_PRACTICES = 0.15;


	/**
	 * Les deux formations que le diagnostic d'un réseau recommande, indexées par leur niveau, ou une
	 * collection vide quand le réseau n'a pas le diagnostic : il faut une formation publiée pour chaque
	 * niveau, et une seule. Deux formations au même niveau ne laissent pas choisir la première venue.
	 */
	public static function getCoursesByCommunity(\structure\Structure $eStructureCommunity): \Collection {

		$cCourse = Course::model()
			->select(Course::getSelection())
			->whereCommunity($eStructureCommunity)
			->whereDiagnostic('!=', NULL)
			->whereStatus(Course::PUBLISHED)
			->getCollection();

		$cCourseLevel = new \Collection();

		foreach($cCourse as $eCourse) {

			$level = Diagnostic::getCourseLevel($eCourse);

			if($cCourseLevel->offsetExists($level)) {
				return new \Collection();
			}

			$cCourseLevel[$level] = $eCourse;

		}

		if($cCourseLevel->count() !== 2) {
			return new \Collection();
		}

		return $cCourseLevel;

	}

	/**
	 * Le dernier diagnostic du compte pour le réseau, vide sans compte ou sans diagnostic.
	 */
	public static function getLastByUser(\structure\Structure $eStructureCommunity, \user\User $eUser): Diagnostic {

		if($eUser->empty()) {
			return new Diagnostic();
		}

		return Diagnostic::model()
			->select(Diagnostic::getSelection())
			->whereCommunity($eStructureCommunity)
			->whereUser($eUser)
			->sort(['id' => SORT_DESC])
			->get();

	}

	/**
	 * Le diagnostic qu'une inscription du compte à `$eDate` emporte : le dernier du compte pour le réseau,
	 * quand la formation de la date est l'une de celles que le diagnostic recommande.
	 */
	public static function getForEnrollment(Date $eDate, \user\User $eUser): Diagnostic {

		$eDate->expects(['course' => ['community', 'diagnostic']]);

		if($eDate['course']['diagnostic'] === NULL) {
			return new Diagnostic();
		}

		return self::getLastByUser($eDate['course']['community'], $eUser);

	}

	/**
	 * Le diagnostic à remplir par le compte, ses réponses reprises du dernier pour « Modifier mes
	 * réponses ».
	 */
	public static function getCreateElement(\structure\Structure $eStructureCommunity, \user\User $eUser): Diagnostic {

		$eDiagnosticLast = self::getLastByUser($eStructureCommunity, $eUser);

		return new Diagnostic([
			'community' => $eStructureCommunity,
			'user' => $eUser,
			'answers' => $eDiagnosticLast->empty() ? [] : $eDiagnosticLast['answers'],
		]);

	}

	/**
	 * Les étapes que la personne voit, dans l'ordre : `QA` et `V7` seulement pour un candidat au niveau 2.
	 *
	 * @return string[]
	 */
	public static function getSteps(array $answers): array {

		$gate = self::isGateOpen($answers);

		return array_values(array_filter(
			self::STEPS,
			fn(string $step): bool => (
				$gate or
				in_array($step, self::STEPS_ADVANCED, TRUE) === FALSE
			)
		));

	}

	public static function isAnswered(array $answers, string $step): bool {

		return match($step) {
			'Q1' => array_all(array_keys(self::SITUATION), fn(string $key): bool => ($answers[$key] ?? NULL) !== NULL),
			'Q4' => (
				($answers['Q4'] ?? NULL) !== NULL and (
					in_array(self::Q4_NONE, $answers['Q4'], TRUE) === FALSE or
					count($answers['Q4']) === 1
				)
			),
			'Q5' => (
				($answers['Q5'] ?? NULL) !== NULL and
				count($answers['Q5']) <= self::Q5_MAX
			),
			'Q7', 'QA' => count(array_filter($answers[$step] ?? [], fn(?int $level): bool => $level !== NULL)) === count(self::GRIDS[$step]),
			'Q3', 'TB', 'VM', 'V2', 'TB2', 'V7' => ($answers[$step] ?? NULL) !== NULL
		};

	}

	/**
	 * Chaque étape que la personne voit jusqu'à `$step` compris est répondue.
	 */
	public static function isAnsweredUntil(array $answers, string $step): bool {

		$steps = self::getSteps($answers);
		$until = array_search($step, $steps, TRUE);

		if($until === FALSE) {
			return FALSE;
		}

		foreach(array_slice($steps, 0, $until + 1) as $stepVisible) {
			if(self::isAnswered($answers, $stepVisible) === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	/**
	 * Les points de la réponse à une question à choix unique, 0 sans réponse.
	 */
	protected static function getPoints(array $answers, string $step): int {

		$option = $answers[$step] ?? NULL;

		return ($option === NULL) ? 0 : self::POINTS[$step][$option];

	}

	/**
	 * Q4 se note au niveau des outils cochés et non à leur nombre : la moitié de leurs points, au plus 3.
	 */
	protected static function getPointsQ4(array $answers): int {

		$points = array_sum(array_map(fn(int $option): int => self::POINTS['Q4'][$option], $answers['Q4'] ?? []));

		return min(3, intdiv($points, 2));

	}

	protected static function getMaximum(string $step): int {
		return ($step === 'Q4') ? 3 : max(self::POINTS[$step]);
	}

	/**
	 * Le score de prérequis du niveau 2 avant bonus, sur les questions des bases : connaissances (VM et V2,
	 * sur 5), savoir-faire déclarés (la grille Q7, sur 10) et pratiques (Q3 et Q4, sur 6), pondérés 60, 25
	 * et 15.
	 *
	 * @return array{knowledge: float, skills: float, practices: float, score: float}
	 */
	public static function getPrerequisiteParts(array $answers): array {

		$knowledge = 100 * (self::getPoints($answers, 'VM') + self::getPoints($answers, 'V2')) / 5;
		$skills = 100 * array_sum(array_map(fn(?int $level): int => $level ?? 0, $answers['Q7'] ?? [])) / 10;
		$practices = 100 * (self::getPoints($answers, 'Q3') + self::getPointsQ4($answers)) / 6;

		$score = (self::WEIGHT_KNOWLEDGE * $knowledge + self::WEIGHT_SKILLS * $skills + self::WEIGHT_PRACTICES * $practices) / (self::WEIGHT_KNOWLEDGE + self::WEIGHT_SKILLS + self::WEIGHT_PRACTICES);

		return ['knowledge' => $knowledge, 'skills' => $skills, 'practices' => $practices, 'score' => $score];

	}

	protected static function isBaseDone(array $answers): bool {

		return (
			self::isAnswered($answers, 'Q3') and
			self::isAnswered($answers, 'Q4') and
			self::isAnswered($answers, 'V2') and
			self::isAnswered($answers, 'VM') and
			self::isAnswered($answers, 'Q7')
		);

	}

	/**
	 * La règle bloquante : chacun des trois domaines des bases est acquis, à 75 % au moins. Un domaine
	 * « En construction » ou « À découvrir » écarte le niveau 2, quel que soit le score.
	 */
	public static function isBasicAcquired(array $answers): bool {

		if(self::isBaseDone($answers) === FALSE) {
			return FALSE;
		}

		$scores = array_fill_keys(Diagnostic::BASIC, 0);
		$maximums = array_fill_keys(Diagnostic::BASIC, 0);

		foreach(['Q3', 'V2', 'VM'] as $step) {
			$domain = self::DOMAINS[$step];
			$scores[$domain] += self::getPoints($answers, $step);
			$maximums[$domain] += self::getMaximum($step);
		}

		foreach(self::GRIDS['Q7'] as $row => $domain) {
			$scores[$domain] += $answers['Q7'][$row];
			$maximums[$domain] += 2;
		}

		foreach(Diagnostic::BASIC as $domain) {
			if(
				$maximums[$domain] > 0 and
				self::round($scores[$domain] / $maximums[$domain] * 100) < Diagnostic::ACQUIRED_BASIC
			) {
				return FALSE;
			}
		}

		return TRUE;

	}

	/**
	 * QA et V7 se posent quand les bases sont répondues et acquises, et les prérequis à 60 % au moins.
	 */
	public static function isGateOpen(array $answers): bool {

		return (
			self::isBaseDone($answers) and
			self::isBasicAcquired($answers) and
			self::getPrerequisiteParts($answers)['score'] >= Diagnostic::THRESHOLD_CALL
		);

	}

	/**
	 * L'arrondi de leur script (`Math.round`), au demi supérieur, que `round()` rejoint sur les nombres
	 * positifs que le diagnostic calcule.
	 */
	protected static function round(float $value): int {
		return (int)floor($value + 0.5);
	}

	/**
	 * Le résultat d'un diagnostic répondu, sur les seules étapes que la personne a vues.
	 *
	 * @return array{result: string, level: int, call: bool, concertation: bool, band: string, prerequisite: int, domains: array<string, ?int>, basic: bool, gate: bool, advanced: bool, mastery: int, beyond: bool, spreadsheet: ?array{level: string, ok: bool, declared: int}, flags: string[], undiscovered: string[], dontKnow: int, questions: int, needsBasic: int, needsAdvanced: int}
	 */
	public static function compute(array $answers): array {

		$scores = array_fill_keys(array_merge(Diagnostic::BASIC, Diagnostic::ADVANCED), 0);
		$maximums = $scores;

		$axes = ['K' => [0, 0], 'S' => [0, 0], 'P' => [0, 0]];
		$advanced = ['K' => [0, 0], 'S' => [0, 0]];

		$dontKnow = 0;
		$questions = 0;

		$add = function(string $domain, int $points, int $maximum, string $axis) use(&$scores, &$maximums, &$axes, &$advanced): void {

			$scores[$domain] += $points;
			$maximums[$domain] += $maximum;

			$axes[$axis][0] += $points;
			$axes[$axis][1] += $maximum;

			if(
				$axis !== 'P' and
				in_array($domain, Diagnostic::ADVANCED, TRUE)
			) {
				$advanced[$axis][0] += $points;
				$advanced[$axis][1] += $maximum;
			}

		};

		$steps = self::getSteps($answers);

		foreach($steps as $step) {

			if(isset(self::GRIDS[$step])) {

				foreach(self::GRIDS[$step] as $row => $domain) {
					$add($domain, $answers[$step][$row], 2, 'S');
				}

			} else if(isset(self::DOMAINS[$step])) {

				if($step === 'Q4') {
					$points = self::getPointsQ4($answers);
				} else {

					$points = self::getPoints($answers, $step);

					if(self::AXES[$step] === 'K') {

						$questions++;

						if($answers[$step] === self::DONT_KNOW[$step]) {
							$dontKnow++;
						}

					}

				}

				$add(self::DOMAINS[$step], $points, self::getMaximum($step), self::AXES[$step]);

			}

		}

		$gate = self::isGateOpen($answers);
		$isAdvanced = in_array('QA', $steps, TRUE);

		$needs = array_values(array_filter(array_map(fn(int $option): int => self::POINTS['Q5'][$option], $answers['Q5'] ?? [])));
		$needsBasic = count(array_filter($needs, fn(int $need): bool => $need === 1));
		$needsAdvanced = count(array_filter($needs, fn(int $need): bool => $need === 2));

		$knowledge = $axes['K'][0] / $axes['K'][1] * 100;
		$skills = ($axes['S'][1] > 0) ? $axes['S'][0] / $axes['S'][1] * 100 : 0;

		$masteryMaximum = $advanced['K'][1] + $advanced['S'][1];
		$mastery = ($masteryMaximum > 0) ? self::round(($advanced['K'][0] + $advanced['S'][0]) / $masteryMaximum * 100) : 0;

		$bonus = (
			$isAdvanced and
			self::getPoints($answers, 'V7') === 3
		) ? Diagnostic::BONUS_V7 : 0;

		$prerequisite = min(100, self::getPrerequisiteParts($answers)['score'] + $bonus);
		$v2 = self::getPoints($answers, 'V2');

		$beyond = (
			$isAdvanced and
			$mastery >= Diagnostic::BEYOND_ADVANCED and
			$prerequisite >= Diagnostic::THRESHOLD_ADVANCED
		);

		$basic = self::isBasicAcquired($answers);
		$call = FALSE;
		$flags = [];

		if(
			$basic and
			$prerequisite >= Diagnostic::THRESHOLD_ADVANCED and
			$v2 >= 2
		) {
			$level = 2;
			$band = 'solid';
		} else if(
			$basic and
			$prerequisite >= Diagnostic::THRESHOLD_CALL
		) {
			$level = 2;
			$call = TRUE;
			$band = 'upper';
		} else if($prerequisite >= Diagnostic::THRESHOLD_CALL) {
			$level = 1;
			$band = 'consolidate';
		} else if($prerequisite >= Diagnostic::THRESHOLD_BEGINNER) {
			$level = 1;
			$band = 'intermediate';
		} else {
			$level = 1;
			$band = 'beginner';
		}

		$spreadsheet = self::getSpreadsheet($answers);

		if(
			$level === 2 and
			$call === FALSE and
			$spreadsheet !== NULL and
			$spreadsheet['level'] === 'fragile'
		) {
			$call = TRUE;
		}

		if($axes['S'][1] > 0) {

			if($knowledge - $skills >= 40) {
				$flags[] = 'underestimate';
			}

			if($skills - $knowledge >= 40) {
				$flags[] = 'overestimate';
			}

		}

		if($dontKnow >= 2) {
			$flags[] = 'dontKnow';
		}

		if(
			$level === 2 and
			$needsBasic >= 2 and
			$needsAdvanced === 0
		) {
			$flags[] = 'needsBasic';
		}

		if(
			$level === 1 and
			$needsAdvanced >= 2 and
			$needsBasic === 0
		) {
			$flags[] = 'needsAdvanced';
		}

		$domains = [];

		foreach($scores as $domain => $score) {
			$domains[$domain] = ($maximums[$domain] > 0) ? self::round($score / $maximums[$domain] * 100) : NULL;
		}

		$undiscovered = array_values(array_filter(
			Diagnostic::ADVANCED,
			fn(string $domain): bool => $domains[$domain] !== NULL and $domains[$domain] < Diagnostic::DISCOVER_BELOW
		));

		$concertation = (
			$level === 2 and
			$isAdvanced and
			count($undiscovered) >= 2
		);

		if($concertation) {
			$level = 1;
			$call = TRUE;
			$band = 'concertation';
		}

		if($concertation) {
			$result = Diagnostic::CONCERTATION;
		} else if($level === 2) {
			$result = $call ? Diagnostic::CALL : Diagnostic::LEVEL_2;
		} else {
			$result = Diagnostic::LEVEL_1;
		}

		return [
			'result' => $result,
			'level' => $level,
			'call' => $call,
			'concertation' => $concertation,
			'band' => $band,
			'prerequisite' => self::round($prerequisite),
			'domains' => $domains,
			'basic' => $basic,
			'gate' => $gate,
			'advanced' => $isAdvanced,
			'mastery' => $mastery,
			'beyond' => $beyond,
			'spreadsheet' => $spreadsheet,
			'flags' => $flags,
			'undiscovered' => $undiscovered,
			'dontKnow' => $dontKnow,
			'questions' => $questions,
			'needsBasic' => $needsBasic,
			'needsAdvanced' => $needsAdvanced,
		];

	}

	/**
	 * L'aisance avec le tableur, de ce que la personne déclare (TB) et de la formule qu'elle trouve (TB2) :
	 * confirmée, fragile ou à vérifier.
	 *
	 * @return ?array{level: string, ok: bool, declared: int}
	 */
	public static function getSpreadsheet(array $answers): ?array {

		if(
			($answers['TB'] ?? NULL) === NULL or
			($answers['TB2'] ?? NULL) === NULL
		) {
			return NULL;
		}

		$declared = self::getPoints($answers, 'TB');
		$ok = (self::getPoints($answers, 'TB2') === 2);

		if(
			$ok and
			$declared >= 1
		) {
			$level = 'confirmed';
		} else if(
			$ok === FALSE and
			$declared === 0
		) {
			$level = 'fragile';
		} else {
			$level = 'check';
		}

		return ['level' => $level, 'ok' => $ok, 'declared' => $declared];

	}

	/**
	 * Ce que les écrans lisent d'un diagnostic écrit : le calcul sur ses réponses (`computed`) et les
	 * points clés qui justifient le résultat (`keyPoints`).
	 */
	public static function fill(Diagnostic $e): void {

		$e['computed'] = self::compute($e['answers']);
		$e['keyPoints'] = self::getKeyPoints($e);

	}

	/**
	 * Les points clés qui justifient le résultat, pour le réseau, dans l'ordre de leur grille : chacun un
	 * état (`ok`, `alert`, `blocking`, `info`), un code que `DiagnosticUi` met en phrase, et ses valeurs.
	 *
	 * @return array<int, array{state: string, code: string, values: array}>
	 */
	public static function getKeyPoints(Diagnostic $eDiagnostic): array {

		$eDiagnostic->expects(['answers', 'callAt', 'callSlot']);

		$answers = $eDiagnostic['answers'];
		$computed = self::compute($answers);
		$domains = $computed['domains'];

		$points = [];

		if($computed['concertation']) {
			$points[] = ['state' => 'alert', 'code' => 'concertation', 'values' => ['domains' => $computed['undiscovered']]];
			$points[] = ['state' => 'info', 'code' => 'callTopics', 'values' => ['needs' => $answers['Q5'] ?? [], 'spreadsheet' => $computed['spreadsheet']['level'] ?? NULL, 'documents' => $answers['Q3']]];
		}

		$blocking = array_values(array_filter(Diagnostic::BASIC, fn(string $domain): bool => $domains[$domain] !== NULL and $domains[$domain] < Diagnostic::ACQUIRED_BASIC));

		$points[] = ($blocking === [])
			? ['state' => 'ok', 'code' => 'basicAcquired', 'values' => ['domains' => array_intersect_key($domains, array_flip(Diagnostic::BASIC))]]
			: ['state' => 'blocking', 'code' => 'basicMissing', 'values' => ['domains' => array_intersect_key($domains, array_flip($blocking))]];

		$parts = self::getPrerequisiteParts($answers);

		$points[] = [
			'state' => ($computed['prerequisite'] >= Diagnostic::THRESHOLD_CALL) ? 'ok' : 'alert',
			'code' => 'prerequisite',
			'values' => [
				'score' => $computed['prerequisite'],
				'knowledge' => self::round($parts['knowledge']),
				'skills' => self::round($parts['skills']),
				'practices' => self::round($parts['practices']),
			]
		];

		$points[] = match(self::getPoints($answers, 'V2')) {
			3 => ['state' => 'ok', 'code' => 'cashDistinguished', 'values' => []],
			2 => ['state' => 'alert', 'code' => 'cashPartial', 'values' => []],
			default => ['state' => 'blocking', 'code' => 'cashMissing', 'values' => []]
		};

		if($computed['advanced']) {

			$points[] = (self::getPoints($answers, 'V7') === 3)
				? ['state' => 'ok', 'code' => 'priceAnticipated', 'values' => ['bonus' => Diagnostic::BONUS_V7]]
				: ['state' => 'alert', 'code' => 'priceUnderestimated', 'values' => []];

			$points[] = ['state' => $computed['beyond'] ? 'ok' : 'info', 'code' => 'mastery', 'values' => ['mastery' => $computed['mastery'], 'beyond' => $computed['beyond']]];

		}

		if($computed['spreadsheet'] !== NULL) {

			$spreadsheet = $computed['spreadsheet'];

			$points[] = match($spreadsheet['level']) {
				'confirmed' => ['state' => 'ok', 'code' => 'spreadsheetConfirmed', 'values' => []],
				'fragile' => ['state' => 'alert', 'code' => 'spreadsheetFragile', 'values' => ['call' => ($computed['call'] and $computed['level'] === 2)]],
				'check' => ['state' => 'alert', 'code' => 'spreadsheetCheck', 'values' => ['ok' => $spreadsheet['ok']]]
			};

		}

		// Le niveau 2 sous réserve d'un échange, que leur grille signale avant les autres alertes ; le choix
		// de la personne en concertation n'y figure pas, la date où elle s'inscrit le dit (décidé le 2026-12-13).
		if($computed['result'] === Diagnostic::CALL) {
			$points[] = ['state' => 'alert', 'code' => 'callToSchedule', 'values' => []];
		}

		foreach($computed['flags'] as $flag) {
			$points[] = ['state' => 'alert', 'code' => $flag, 'values' => ['dontKnow' => $computed['dontKnow'], 'questions' => $computed['questions']]];
		}

		if($computed['concertation'] === FALSE) {
			$points[] = $eDiagnostic->hasCall()
				? ['state' => 'alert', 'code' => 'callRequested', 'values' => ['slot' => $eDiagnostic['callSlot']]]
				: ['state' => 'info', 'code' => 'callNone', 'values' => []];
		}

		return $points;

	}

	/**
	 * Le statut du formulaire d'inscription que la situation de Q1 donne, ou NULL quand elle ne le dit
	 * pas : les exploitants, associés, conjoints collaborateurs et aides familiaux cotisent comme chefs
	 * d'exploitation, et « Autre situation » ne se range nulle part.
	 */
	public static function getTrainee(Diagnostic $eDiagnostic): ?string {

		if($eDiagnostic->empty()) {
			return NULL;
		}

		return match($eDiagnostic['answers']['Q1a'] ?? NULL) {
			0, 1, 2, 3 => DateEnrollment::FARMER,
			4 => DateEnrollment::SOLIDARITY,
			5 => DateEnrollment::PROJECT,
			default => NULL
		};

	}

	/**
	 * Écrit le diagnostic répondu, son résultat figé. Un second envoi des mêmes réponses dans la minute,
	 * un double clic, rend la ligne déjà écrite au lieu d'en ajouter une. Chaque diagnostic refait reste
	 * une ligne : l'inscription garde celui qu'elle a emporté, et une clé unique sur le compte et le
	 * réseau le réécrirait.
	 */
	public static function create(Diagnostic $e): void {

		$e->expects(['community', 'user', 'answers']);

		$computed = self::compute($e['answers']);

		$e['result'] = $computed['result'];
		$e['prerequisite'] = $computed['prerequisite'];

		Diagnostic::model()->beginTransaction();

			// Le compte se verrouille d'abord : deux premiers envois simultanés n'ont encore aucun
			// diagnostic à verrouiller, et le second attend ici de lire celui que le premier a écrit.
			\user\User::model()
				->select('id')
				->whereId($e['user'])
				->option('for-update')
				->get();

			$eDiagnosticLast = Diagnostic::model()
				->select(['id', 'answers', 'createdAt'])
				->whereCommunity($e['community'])
				->whereUser($e['user'])
				->sort(['id' => SORT_DESC])
				->option('for-update')
				->get();

			// `==` et non `===` sur les réponses : la colonne JSON de MySQL range les clés à sa façon.
			if(
				$eDiagnosticLast->notEmpty() and
				$eDiagnosticLast['answers'] == $e['answers'] and
				$eDiagnosticLast['createdAt'] > date('Y-m-d H:i:s', \Clock::shift('NOW - 1 MINUTE'))
			) {
				$e['id'] = $eDiagnosticLast['id'];
			} else {
				parent::create($e);
			}

		Diagnostic::model()->commit();

	}

	/**
	 * La demande d'échange, une fois, puis l'e-mail au réseau.
	 */
	public static function call(Diagnostic $e): void {

		$e['callAt'] = new \Sql('NOW()');

		$affected = Diagnostic::model()
			->select(['callPhone', 'callSlot', 'callNote', 'callAt'])
			->whereCallAt(NULL)
			->update($e);

		if($affected === 0) {
			return;
		}

		$e['callAt'] = \Clock::datetime();

		self::sendToCommunity($e, new DateEnrollment());

	}

	/**
	 * L'e-mail au réseau, à son adresse de contact (`legalEmail`, celle des autres e-mails qu'il reçoit de
	 * ses formations) : à chaque demande d'échange et à chaque inscription qui porte un diagnostic.
	 */
	public static function sendToCommunity(Diagnostic $e, DateEnrollment $eDateEnrollment): void {

		$eStructureCommunity = \structure\StructureLib::getById($e['community'], ['id', 'name', 'legalEmail']);

		if($eStructureCommunity['legalEmail'] === NULL) {
			return;
		}

		$eUser = \user\UserLib::getById($e['user'], ['id', 'firstName', 'lastName', 'email']);

		$e['user'] = $eUser;
		self::fill($e);

		\main\MailLib::getInstance()
			->setTo($eStructureCommunity['legalEmail'])
			->setReplyTo($eUser['email'])
			->setContent(...DiagnosticUi::getCommunityMail($e, $eDateEnrollment))
			->send();

	}

}
?>
