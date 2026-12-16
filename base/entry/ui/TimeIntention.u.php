<?php
namespace entry;

/**
 * Ce que le temps seul dit à l'écran : son jeton, ses interventions, sa question, sa confirmation et sa
 * pastille. Comme pour la récolte, la liste pose ses libellés en `textContent`, et la pastille
 * (`getSuccess()`, `getCancelled()`, `getToastDetail()`) en `innerHTML` : ce que la structure a nommé y
 * est encodé ici.
 *
 * Le nom d'une action ne dit pas son genre : aucune phrase ne l'accorde, il vient en tête de ligne, dans
 * le détail, ou cité entre guillemets, jamais pris dans la phrase.
 */
class TimeIntentionUi extends IntentionUi {

	public static function getLabel(): string {
		return s("Temps de travail");
	}

	public static function getVignette(): ?array {
		return ['label' => self::getLabel(), 'icon' => 'stopwatch'];
	}

	public static function getKnownKind(): ?string {
		return 'action';
	}

	// « Temps de travail » laisserait « travail » à un mot que personne ne lit.
	public static function getToken(): string {
		return s("Temps");
	}

	public static function getChips(): array {
		return [self::getDurationGroup(), self::getDayGroup(), self::getUserGroup()];
	}

	public static function getDays(array $reading): ?array {

		if($reading['outcome'] === EntryLib::WRITE) {
			return $reading['confirmation']['dates'];
		}

		// Avant la durée, les puces disent déjà les jours retenus.
		if($reading['days'] !== []) {
			return array_column(array_filter($reading['days'], fn(array $day) => $day['selected']), 'date');
		}

		return NULL;

	}

	private static function getDayGroup(): string {
		return s("Jours");
	}

	private static function getDurationGroup(): string {
		return s("Durée");
	}

	private static function getUserGroup(): string {
		return s("Par");
	}

	/**
	 * Les interventions de la semaine tant qu'aucune n'est nommée, et les actions que la frappe commence, une ligne
	 * par intervention quand plusieurs répondent au nom, les espèces de la saison sous une action seule, ou une
	 * ligne par série où ajouter celle qui manque, puis la durée et les jours de la semaine en puces, avec le bouton
	 * qui écrit une fois la durée dite. Sous l'écriture, sous la question de série et sous le refus (`getRefusalResults()`),
	 * la coche de la même phrase quand elle a quelque chose à écrire (`$reading['discarded']['done']`, lot S4c) : «
	 * Ajouter 2 h et marquer comme faite ». La coche n'écrit que le jour dit : elle se retire dès qu'une puce en
	 * ajoute un autre, sans quoi elle laisserait les autres de côté.
	 */
	public static function getResults(\structure\Structure $eStructure, array $reading, \Collection $cElement, \Collection $cAction, ?string $doneSub = NULL): array {

		$results = [];

		if($reading['object']->empty()) {

			// Une action seule n'arrive que commencée par la frappe (`TimeIntentionLib::getShown()`) : elle n'est pas
			// une intervention de la semaine.
			foreach($cElement as $eTaskObject) {

				if($eTaskObject['listed'] === FALSE) {
					$group = self::getQuestion();
				} else if($eTaskObject['plannedWeekLate'] === NULL) {
					$group = self::getObjectGroup($reading['date']);
				} else {
					$group = self::getLateGroup();
				}

				$result = [
					'group' => $group,
					'label' => $eTaskObject['name'],
					'value' => 'object:'.$eTaskObject['id'],
				];

				if($eTaskObject['plannedWeekLate'] !== NULL) {
					$result['sub'] = encode(self::getPlannedWeek($eTaskObject['plannedWeekLate']));
				} else if($eTaskObject['done'] and $doneSub !== NULL) {
					$result['sub'] = encode($doneSub);
				}

				if($eTaskObject['plant']->notEmpty() and $eTaskObject['plant']['fqn'] !== NULL) {
					$result['icon'] = \plant\PlantUi::getVignetteHref($eTaskObject['plant']['fqn']);
				}

				$results[] = $result;

			}

			return $results;

		}

		if($reading['question'] !== NULL and $reading['question']['name'] === 'series') {
			return array_merge(self::getSeriesResults($reading, $cAction, self::getSeriesQuestion()), self::getDoneResults($reading));
		}

		if($reading['question'] !== NULL and $reading['question']['name'] === 'plant') {
			return self::getPlantResults($reading['object']['action'], $reading['question']['cPlant']);
		}

		if($reading['question'] !== NULL and $reading['question']['name'] === 'category') {
			return self::getCategoryResults($reading['question']['cCategory']);
		}

		if($reading['question'] !== NULL) {

			foreach($reading['question']['cTask'] as $eTask) {

				$result = [
					'group' => self::getQuestion(),
					'label' => self::getTaskLabel($eTask),
					'value' => 'task:'.$eTask['id'],
					'sub' => encode(self::getTaskSub($eTask)),
				];

				$detail = self::getTaskDetail($eTask, $reading['date']);

				if($detail !== NULL) {
					$result['detail'] = $detail;
				}

				$results[] = $result;

			}

			return $results;

		}

		if($reading['outcome'] === EntryLib::WRITE) {

			$results[] = self::getWriteResult($reading);
			$results = array_merge($results, DurationComplementUi::getStepResults(self::getDurationGroup(), $reading['confirmation']['minutes'], $reading['steps']));
			$results = array_merge($results, self::getDayResults($reading['days']));
			$results = array_merge($results, self::getUserResults($reading));

			// La coche écrit un seul jour, le sien : elle ne se propose que si le temps va sur lui seul, celui que la
			// phrase dit ou que la seule puce choisie dit (`DoneIntentionLib::resolve()`).
			if($reading['discarded']['done'] !== NULL and $reading['confirmation']['dates'] === [$reading['discarded']['done']['date']]) {
				$results = array_merge($results, self::getDoneResults($reading));
			}

			return $results;

		}

		return array_merge(
			DurationComplementUi::getStepResults(self::getDurationGroup(), NULL, $reading['steps']),
			DurationComplementUi::getChoiceResults(self::getDurationGroup(), $reading['choices']),
			self::getDayResults($reading['days']),
			self::getUserResults($reading)
		);

	}

	/**
	 * Les personnes dont le temps peut s'écrire, en puces sous les jours (`TimeIntentionLib::resolveUser()`), qui
	 * saisit en tête sous « Vous ». Une puce pose la personne en jeton, « Vous », sans id, le retire : le temps de
	 * qui saisit n'a pas de jeton. Le temps comme la coche les proposent.
	 *
	 * Repliées (`usersFolded`), elles ne le sont qu'au plein écran posé en bas (`foldedBottom`) : au bureau, l'équipe
	 * tient sur peu de rangs et ne cache rien. « Vous » y reste en vue sans être retenu (`kept`), pour qu'on revienne
	 * à soi d'un toucher.
	 */
	public static function getUserResults(array $reading): array {

		$group = self::getUserGroup();

		$results = [];

		foreach($reading['cUser'] as $eUser) {

			$result = [
				'group' => $group,
				'label' => $eUser->isOnline() ? s("Vous") : self::getUserName($eUser),
				'token' => self::getUserName($eUser),
				'value' => 'user:'.($eUser->isOnline() ? '' : $eUser['id']),
				'selected' => ($eUser['id'] === $reading['eUser']['id']),
			];

			if($reading['usersFolded']) {
				$result['folded'] = s("Choisir une autre personne");
				$result['foldedBottom'] = TRUE;
				$result['kept'] = $eUser->isOnline();
			}

			$results[] = $result;

		}

		return $results;

	}

	/**
	 * La liste pose ses libellés en texte : `getName()`, déjà encodé, s'y afficherait encodé deux fois.
	 */
	private static function getUserName(\user\User $eUser): string {
		return ($eUser['firstName'] === NULL) ? $eUser['lastName'] : $eUser['firstName'].' '.$eUser['lastName'];
	}

	/**
	 * Le jeton de la personne dont le temps s'est écrit, que le champ garde avec le jour pour la saisie suivante,
	 * `NULL` pour qui saisit, qui n'en a pas.
	 */
	public static function getUserToken(\user\User $eUser): ?array {

		if($eUser->isOnline()) {
			return NULL;
		}

		return ['value' => $eUser['id'], 'label' => self::getUserName($eUser)];

	}

	/**
	 * Le prénom de la personne dont le temps s'écrit, que le bouton et la pastille nomment, `NULL` pour qui saisit.
	 */
	public static function getWorker(\user\User $eUser): ?string {

		if($eUser->isOnline()) {
			return NULL;
		}

		return ($eUser['firstName'] === NULL) ? $eUser['lastName'] : $eUser['firstName'];

	}

	/**
	 * Les jours de la semaine en puces, avec le bouton qui écrit (`TimeIntentionLib::getDays()`). Une puce pose
	 * son jour en jeton, et les jetons s'ajoutent au jour dit. Les trois derniers jours se nomment comme les puces
	 * du jour des autres intentions (`DateComplementUi::getResults()`), et « Autre jour » mène, comme chez elles,
	 * hors de la semaine : le temps s'écrit sur plusieurs jours, que ces puces seules ne sauraient pas choisir.
	 */
	private static function getDayResults(array $days): array {

		$group = self::getDayGroup();

		$results = array_map(fn(array $day) => [
			'group' => $group,
			'label' => DateComplementUi::getRelative($day['date']) ?? DateComplementUi::getChip($day['date']),
			'value' => 'day:'.$day['date'],
			'selected' => $day['selected'],
		], $days);

		$results[] = [
			'group' => $group,
			'label' => DateComplementUi::getOther(),
			'value' => 'dateOther',
			'selected' => FALSE,
		];

		return $results;

	}

	/**
	 * Une espèce sans intervention de la semaine n'est pas une faute de la phrase : le refus se range sous son nom.
	 */
	public static function getStateGroup(array $reading): ?string {

		return match($reading['refusal']['reason']) {
			'plant' => $reading['refusal']['object']['name'],
			default => NULL,
		};

	}

	/**
	 * Sous le refus du temps aussi : « hier » un lundi tombe une autre semaine, où le temps ne trouve pas
	 * l'intervention que la coche vise encore. Une action hors de Culture sans durée se reprend sous le verbe du
	 * temps, qui demande la durée.
	 */
	public static function getRefusalResults(\structure\Structure $eStructure, array $reading): array {

		if($reading['refusal']['reason'] === 'implicitDuration') {

			return [[
				'group' => s("À corriger"),
				'label' => s("Temps de travail sur {value}", $reading['refusal']['object']['name']),
				'value' => 'intention:time',
			]];

		}

		return self::getDoneResults($reading);

	}

	/**
	 * La coche de la même phrase, que la lecture a écartée avec quelque chose à écrire.
	 */
	private static function getDoneResults(array $reading): array {

		$readingDone = $reading['discarded']['done'];

		return ($readingDone === NULL) ? [] : [DoneIntentionUi::getTimedResult($readingDone)];

	}

	/**
	 * Les espèces de la saison où l'action seule peut s'ajouter au planning, celles qu'une intervention de
	 * l'action vise déjà dans la saison en tête (`acted`), sous un seul groupe quand aucune ne l'est.
	 */
	public static function getPlantResults(\work\Action $eAction, \Collection $cPlant): array {

		$acted = $cPlant->find(fn(\plant\Plant $ePlant) => $ePlant['acted'])->notEmpty();

		$results = [];

		foreach([TRUE, FALSE] as $actedGroup) {

			foreach($cPlant->find(fn(\plant\Plant $ePlant) => $ePlant['acted'] === $actedGroup) as $ePlant) {

				$result = [
					'group' => $acted ? self::getPlantGroup($eAction, $actedGroup) : self::getSeasonPlantGroup(),
					'label' => $ePlant['name'],
					'value' => 'plant:'.$ePlant['id'],
				];

				if($ePlant['fqn'] !== NULL) {
					$result['icon'] = \plant\PlantUi::getVignetteHref($ePlant['fqn']);
				}

				$results[] = $result;

			}

		}

		return $results;

	}

	private static function getPlantGroup(\work\Action $eAction, bool $acted): string {

		return $acted ?
			s("{value} cette saison", $eAction['name']) :
			s("Autres espèces de la saison");

	}

	private static function getSeasonPlantGroup(): string {
		return s("Espèces de la saison");
	}

	/**
	 * La question d'une intervention à ajouter au planning : une ligne par culture de l'espèce, comme celles
	 * d'une récolte, puis « Hors série » en dernier. La coche pose la même quand rien n'est prévu, sous son
	 * propre titre (`DoneIntentionUi`).
	 */
	public static function getSeriesResults(array $reading, \Collection $cAction, string $group): array {

		$ePlant = $reading['question']['ePlant'];
		$icon = self::getPlantIcon($ePlant);

		$results = [];

		foreach($reading['question']['cCultivation'] as $eCultivation) {

			$result = [
				'group' => $group,
				'label' => $eCultivation['series']['name'],
				'value' => 'addCultivation:'.$eCultivation['id'],
			];

			$badge = \sequence\CropUi::start($eCultivation, $cAction);

			if($badge !== '') {
				$result['badge'] = $badge;
			}

			if($icon !== NULL) {
				$result['icon'] = $icon;
			}

			// La même seconde ligne que la question de la récolte : deux séries d'un même nom se départagent
			// par leur saison, leur démarrage et leurs lieux.
			$sub = HarvestIntentionUi::getCultivationSub($eCultivation, new \series\Task());

			if($sub !== '') {
				$result['sub'] = $sub;
			}

			$results[] = $result;

		}

		$results[] = [
			'group' => $group,
			'label' => self::getNoSeries(),
			'value' => 'addNoSeries:'.$ePlant['id'],
		];

		return $results;

	}

	public static function getAwaitedStep(): string {
		return 'duration';
	}

	public static function getAwaited(array $reading): ?string {
		return self::getDurationPlaceholder();
	}

	public static function getPlaceholder(array $reading, string $step): string {

		return match($step) {
			'object' => self::getObjectPlaceholder(),
			'question' => match($reading['question']['name']) {
				'series' => self::getSeriesPlaceholder(),
				'plant' => HarvestIntentionUi::getObjectPlaceholder(),
				'task' => self::getQuestion(),
				'category' => self::getCategoryQuestion(),
			},
			'duration' => self::getDurationPlaceholder(),
			// La durée est dite, posée par une puce ou tapée : le champ dit ce qu'Entrée écrit, comme la coche.
			'write' => self::getWriteLabel($reading),
		};

	}

	public static function getRefusal(array $reading): ?string {

		$refusal = $reading['refusal'];

		return match($refusal['reason']) {
			'none' => self::getNoneRefusal($refusal['name'], $reading['date']),
			'unclaimed' => self::getUnclaimed($reading['complements']['duration'] !== NULL),
			'future' => self::getFutureRefusal(),
			'past' => self::getPastRefusal($refusal['days']),
			'dated' => self::getDatedRefusal($refusal['object']),
			'implicitDuration' => s("Pour {action}, ajoutez une durée ou tapez « temps {name} ».", ['action' => $refusal['object']['name'], 'name' => mb_strtolower($refusal['object']['name'])]),
			'plant' => (toWeek($reading['date']) === \Clock::week()) ?
				s("Pas d'intervention {plant} cette semaine. Nommez l'intervention avec l'espèce.", ['plant' => self::of($refusal['object']['name'])]) :
				s("Pas d'intervention {plant} cette semaine-là. Nommez l'intervention avec l'espèce.", ['plant' => self::of($refusal['object']['name'])]),
			default => NULL,
		};

	}

	/**
	 * Une intervention se montre par l'espèce qu'elle porte.
	 */
	public static function getObjectIcon(\Element $eElement): ?string {
		return self::getPlantIcon($eElement['plant']);
	}

	/**
	 * Le bouton dit ce qu'il écrit, la durée, la personne quand ce n'est pas qui saisit et le jour quand ce n'est pas
	 * aujourd'hui, comme la pastille le dira (`getSuccess()`) : une puce choisie ne laisse dans le champ qu'un jeton,
	 * que le plein écran du téléphone ne montre pas toujours (`EntryField.ASIDE`). « Enregistrer 2 h de travail de
	 * Claire hier », et pour plusieurs jours « Enregistrer 2 h de travail par jour lundi 20 et aujourd'hui ».
	 */
	public static function getWriteLabel(array $reading): string {

		$confirmation = $reading['confirmation'];

		$values = [
			'work' => self::getWork($confirmation['minutes'], self::getWorker($reading['eUser'])),
			'day' => DateComplementUi::getDays($confirmation['dates']),
		];

		if($values['day'] === NULL) {
			return s("Enregistrer {work}", $values);
		} else if(count($confirmation['dates']) > 1) {
			return s("Enregistrer {work} par jour {day}", $values);
		} else {
			return s("Enregistrer {work} {day}", $values);
		}

	}

	/**
	 * « 2 h de travail », « 2 h de travail de Claire » quand le temps va à une autre personne que qui saisit, en texte
	 * brut.
	 */
	public static function getWork(int $minutes, ?string $worker): string {

		$duration = DurationComplementUi::getDuration($minutes);

		return ($worker === NULL) ?
			s("{duration} de travail", ['duration' => $duration]) :
			s("{duration} de travail {user}", ['duration' => $duration, 'user' => self::of($worker, lower: FALSE)]);

	}

	/**
	 * L'intervention qui reçoit le temps, que le bouton ne nomme pas.
	 */
	public static function getWriteDetail(array $reading): string {
		return self::getConfirmationDetail($reading['object'], $reading['task']);
	}

	public static function getWriteToast(array $reading): array {

		$confirmation = $reading['confirmation'];

		return [
			'package' => 'entry',
			'fqn' => 'Entry::timed',
			'options' => [
				'minutes' => $confirmation['minutes'],
				'dates' => $confirmation['dates'],
				'user' => self::getWorker($reading['eUser']),
			],
			'icon' => self::getPlantIcon($confirmation['eTask']['plant']),
			'detail' => self::getToastDetail($reading['object'], $confirmation['eTask'], $confirmation['created']),
		];

	}

	public static function getWriteEvent(\structure\Structure $eStructure, array $reading): array {
		return EntryUi::getEvent($eStructure, $reading['confirmation']['eTask'], $reading['confirmation']['date']);
	}

	public static function getCancelToast(array $cancellation): array {

		return [
			'package' => 'entry',
			'fqn' => 'Entry::timeCancelled',
			'options' => [
				'minutes' => $cancellation['minutes'],
				'dates' => $cancellation['dates'],
			],
			'icon' => self::getPlantIcon($cancellation['eTask']['plant']),
		];

	}

	public static function getCancelEvent(\structure\Structure $eStructure, array $cancellation): array {
		return EntryUi::getEvent($eStructure, $cancellation['eTask'], $cancellation['date']);
	}

	public static function getObjectPlaceholder(): string {
		return s("Quelle intervention ?");
	}

	/**
	 * Le groupe des interventions dans la liste : celles de la semaine du jour dit, que le groupe nomme
	 * quand ce n'est pas celle d'aujourd'hui.
	 */
	public static function getObjectGroup(string $date): string {

		return (toWeek($date) === \Clock::week()) ?
			s("Interventions de la semaine") :
			s("Interventions de la semaine {value}", week_number(toWeek($date)));

	}

	/**
	 * Le groupe des interventions restées à faire des semaines passées, sous celles de la semaine, nommé comme
	 * la section du PDF de la semaine qui les montre (`\planning\TaskWeekPdfUi::getDelayed()`).
	 */
	public static function getLateGroup(): string {
		return s("Retardé");
	}

	public static function getPlannedWeek(string $week): string {
		return s("prévue en semaine\u{00A0}{value}", week_number($week));
	}

	public static function getDurationPlaceholder(): string {
		return s("Combien de temps ?");
	}

	public static function getQuestion(): string {
		return s("Quelle intervention ?");
	}

	/**
	 * Le titre des séries où ajouter l'intervention que la semaine n'a pas. L'action et l'espèce sont
	 * déjà dans le champ, juste au-dessus.
	 */
	public static function getSeriesQuestion(): string {
		return s("Ajouter au planning");
	}

	public static function getSeriesPlaceholder(): string {
		return s("Sur quelle série ?");
	}

	/**
	 * Les catégories d'une action qui en a plusieurs hors de Culture, où ajouter son intervention
	 * (`TimeIntentionLib::resolveCategory()`). Chacune répond par un jeton, comme une série.
	 */
	public static function getCategoryResults(\Collection $cCategory): array {

		$results = [];

		foreach($cCategory as $eCategory) {
			$results[] = [
				'group' => self::getCategoryQuestion(),
				'label' => $eCategory['name'],
				'value' => 'category:'.$eCategory['id'],
			];
		}

		return $results;

	}

	public static function getCategoryQuestion(): string {
		return s("Dans quelle catégorie ?");
	}

	public static function getNoSeries(): string {
		return s("Hors série");
	}

	/**
	 * Une ligne de la question : la série, sinon la description, sinon l'action. Toutes les lignes d'une
	 * question partagent l'action et l'espèce, que le jeton montre déjà.
	 */
	public static function getTaskLabel(\series\Task $eTask): string {

		if($eTask['series']->notEmpty()) {
			return $eTask['series']['name'];
		}

		return $eTask['description'] ?? $eTask['action']['name'];

	}

	/**
	 * Sa seconde ligne, en texte brut : son état, puis sa description quand la série la nomme déjà, ce qui
	 * départage deux interventions de la même série, ou sa catégorie hors de Culture, qui départage celles d'une
	 * action de plusieurs catégories. La semaine ne s'y dit que d'une intervention en retard, les autres étant de
	 * la semaine du jour dit.
	 */
	public static function getTaskSub(\series\Task $eTask): string {

		$status = match($eTask['status']) {
			\series\Task::TODO => s("à faire"),
			\series\Task::DONE => s("faite"),
		};

		if($eTask['late']) {
			$status .= ', '.self::getPlannedWeek($eTask['plannedWeek']);
		}

		if($eTask['series']->notEmpty() and $eTask['description'] !== NULL) {
			return $status.' · '.$eTask['description'];
		}

		if($eTask['category']['fqn'] !== CATEGORIE_CULTURE) {
			return $status.' · '.$eTask['category']['name'];
		}

		return $status;

	}

	/**
	 * Son détail : le temps que la personne y a déjà ce jour-là, rien sans temps.
	 */
	public static function getTaskDetail(\series\Task $eTask, string $date): ?string {

		if($eTask['timeDay'] <= 0.0) {
			return NULL;
		}

		$duration = DurationComplementUi::getDuration((int)round($eTask['timeDay'] * 60));
		$day = DateComplementUi::getDay($date);

		return ($day === NULL) ?
			s("{value} aujourd'hui", $duration) :
			s("{value} {day}", ['value' => $duration, 'day' => $day]);

	}

	/**
	 * « Désherbage carotte · FREIJA 01 · à faire » : l'intervention qui reçoit le temps, en texte brut.
	 * Celle qu'un temps ajoute au planning se dit par sa série, ou « Hors série », ou hors de Culture par sa
	 * catégorie, sans l'action ni l'espèce que le champ montre déjà.
	 */
	public static function getConfirmationDetail(\series\Task $eTaskObject, \series\Task $eTask): string {

		if($eTask->exists() === FALSE) {
			return self::getAddedDetail($eTask, s("à ajouter au planning"));
		}

		$parts = [self::getObjectName($eTaskObject, $eTask)];

		$label = self::getTaskLabel($eTask);

		if($label !== $eTaskObject['name'] and $label !== $eTask['action']['name']) {
			$parts[] = $label;
		}

		$parts[] = self::getTaskSub($eTask);

		return implode(' · ', $parts);

	}

	/**
	 * La seconde ligne de la pastille, en HTML. `$created` dit que l'écriture a ajouté l'intervention au
	 * planning.
	 */
	public static function getToastDetail(\series\Task $eTaskObject, \series\Task $eTask, bool $created): string {

		return encode($created ?
			self::getObjectName($eTaskObject, $eTask).' · '.self::getAddedDetail($eTask, s("ajoutée au planning")) :
			self::getConfirmationDetail($eTaskObject, $eTask));

	}

	/**
	 * Une action nommée seule ne dit pas l'espèce, que dit alors l'intervention, quand elle en a une.
	 */
	public static function getObjectName(\series\Task $eTaskObject, \series\Task $eTask): string {

		return ($eTaskObject['plant']->empty() and $eTask['plant']->notEmpty()) ?
			$eTaskObject['name'].' '.mb_strtolower($eTask['plant']['name']) :
			$eTaskObject['name'];

	}

	public static function getAddedDetail(\series\Task $eTask, string $state): string {

		$parts = [];

		// Hors de Culture, une intervention n'a jamais de série : sa catégorie la situe (« Administration »).
		if($eTask['category']['fqn'] !== CATEGORIE_CULTURE) {
			$parts[] = $eTask['category']['name'];
		} else if($eTask['series']->empty()) {
			$parts[] = self::getNoSeries();
		} else {

			$parts[] = $eTask['series']['name'];

			if($eTask['nameWithSeason']) {
				$parts[] = SeasonComplementUi::getSeason($eTask['series']['season']);
			}

		}

		$parts[] = $state;

		return implode(' · ', $parts);

	}

	/**
	 * « 2 h de travail ajoutées », titre de la pastille, et le jour quand ce n'est pas aujourd'hui : « 2 h de
	 * travail ajoutées hier », ou les jours, « 2 h de travail ajoutées par jour lundi 20 et aujourd'hui ». Le temps
	 * d'une autre personne la nomme, avec l'élision d'un prénom : « 2 h de travail de Claire ajoutées », « d'Anastasia ».
	 */
	public static function getSuccess(array $options): string {

		$minutes = $options['minutes'];

		$values = [
			'duration' => DurationComplementUi::getDuration($minutes),
		];

		if($options['user'] === NULL) {
			$added = DurationComplementUi::isSingular($minutes) ?
				s("{duration} de travail ajoutée", $values) :
				s("{duration} de travail ajoutées", $values);
		} else {
			$values['user'] = encode(self::of($options['user'], lower: FALSE));
			$added = DurationComplementUi::isSingular($minutes) ?
				s("{duration} de travail {user} ajoutée", $values) :
				s("{duration} de travail {user} ajoutées", $values);
		}

		$day = DateComplementUi::getDays($options['dates']);

		if($day === NULL) {
			return $added;
		} else if(count($options['dates']) > 1) {
			return s("{added} par jour {day}", ['added' => $added, 'day' => encode($day)]);
		} else {
			return s("{added} {day}", ['added' => $added, 'day' => encode($day)]);
		}

	}

	/**
	 * « 2 h de travail annulées », et son jour quand ce n'est pas aujourd'hui, de la même forme que
	 * `getSuccess()`.
	 */
	public static function getCancelled(array $options): string {

		$minutes = $options['minutes'];

		$values = [
			'duration' => DurationComplementUi::getDuration($minutes),
		];

		$cancelled = DurationComplementUi::isSingular($minutes) ?
			s("{duration} de travail annulée", $values) :
			s("{duration} de travail annulées", $values);

		$day = DateComplementUi::getDays($options['dates']);

		if($day === NULL) {
			return $cancelled;
		} else if(count($options['dates']) > 1) {
			return s("{cancelled} par jour {day}", ['cancelled' => $cancelled, 'day' => encode($day)]);
		} else {
			return s("{cancelled} {day}", ['cancelled' => $cancelled, 'day' => encode($day)]);
		}

	}

	public static function getFutureRefusal(): string {
		return s("Un temps de travail ne se saisit pas à l'avance.");
	}

	public static function getPastRefusal(int $days): string {
		return s("Au-delà de {value} jours, le temps de travail se saisit depuis la fiche de temps.", $days);
	}

	/**
	 * Une intervention nommée que la semaine du jour dit n'a pas.
	 */
	public static function getDatedRefusal(\series\Task $eTaskObject): string {
		return s("Pas d'intervention « {value} » cette semaine-là.", $eTaskObject['name']);
	}

	/**
	 * Une action, suivie de ce que la personne a tapé après elle, sans intervention de la semaine, quand
	 * aucune ne peut s'ajouter au planning : l'action seule, plusieurs espèces, ou une action qui ne porte
	 * pas d'espèce (`TimeIntentionLib::resolveAdd()`).
	 */
	public static function getNoneRefusal(string $name, string $date): string {

		return (toWeek($date) === \Clock::week()) ?
			s("Pas d'intervention « {value} » cette semaine.", $name) :
			s("Pas d'intervention « {value} » cette semaine-là.", $name);

	}

	/**
	 * Un mot que rien ne réclame : la durée manque, ou elle est dite et le mot est de trop.
	 */
	public static function getUnclaimed(bool $duration): string {

		return $duration ?
			s("Un mot de la saisie n'est pas compris.") :
			s("Indiquez une durée, par exemple 30 min ou 1 h 30.");

	}

}
?>
