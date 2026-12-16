<?php
namespace entry;

/**
 * Ce que l'intervention dit à l'écran : ses actions, ses questions d'espèce et de série, que le temps pose de
 * même (`TimeIntentionUi`), puis son récapitulatif en puces, à la manière de la vente (`SaleIntentionUi`) :
 * l'état, le jour d'une intervention faite ou la semaine d'une intervention à faire, le temps passé ou prévu,
 * les méthodes de travail et le matériel de l'action, la description, et le bouton qui écrit.
 *
 * Les mots que les puces de semaine posent en jeton ne se traduisent pas : la phrase se relit avec eux
 * (`WeekComplementLib`). « Cette semaine » se dit aussi en jeton, bien qu'elle soit la semaine par défaut : la
 * semaine dite garde l'intervention à faire, que la phrase sans elle rendrait faite (`getStatus()`).
 */
class InterventionIntentionUi extends IntentionUi {

	public static function getLabel(): string {
		return s("Nouvelle intervention");
	}

	public static function getKnownKind(): ?string {
		return 'action';
	}

	// « Nouvelle » n'est pas un mot du verbe (`InterventionIntentionLib::getWords()`) : le jeton se relit sans lui.
	public static function getToken(): string {
		return s("Intervention");
	}

	// Une seule vignette pour l'intervention à faire et l'intervention faite, que le champ propose ensuite
	// (décidé le 2026-10-29), sous l'icône du planning qui les montre.
	public static function getVignette(): ?array {
		return ['label' => self::getToken(), 'icon' => 'calendar3', 'intentions' => ['intervention', 'done']];
	}

	public static function getVignetteLabel(): string {
		return s("À faire");
	}

	public static function getVignetteStatus(): ?string {
		return \series\Task::TODO;
	}

	public static function getChips(): array {
		return [self::getStatusGroup(), self::getDateGroup(), self::getWeekGroup(), self::getSpentGroup(), self::getExpectedGroup(), self::getMethodGroup(), self::getToolGroup()];
	}

	private static function getStatusGroup(): string {
		return s("État");
	}

	private static function getDateGroup(): string {
		return s("Date");
	}

	private static function getWeekGroup(): string {
		return s("Semaine");
	}

	private static function getSpentGroup(): string {
		return s("Temps passé");
	}

	private static function getExpectedGroup(): string {
		return s("Temps prévu");
	}

	// Les noms des champs du formulaire du planning, qui propose les mêmes. La coche les reprend (`DoneIntentionUi`).
	public static function getMethodGroup(): string {
		return \series\TaskUi::p('methods')->label;
	}

	public static function getToolGroup(): string {
		return \series\TaskUi::p('tools')->label;
	}

	private static function getDescriptionGroup(): string {
		return s("Description");
	}

	/**
	 * Les actions tant qu'aucune n'est nommée, les espèces de la saison sous l'action, les séries de l'espèce,
	 * puis le récapitulatif.
	 */
	public static function getResults(\structure\Structure $eStructure, array $reading, \Collection $cElement, \Collection $cAction): array {

		if($reading['object']->empty()) {

			$results = [];

			foreach($cElement as $eTaskObject) {

				$results[] = [
					'group' => TimeIntentionUi::getQuestion(),
					'label' => $eTaskObject['name'],
					'value' => 'object:'.$eTaskObject['id'],
				];

			}

			return $results;

		}

		if($reading['question'] !== NULL) {

			return match($reading['question']['name']) {
				'plant' => TimeIntentionUi::getPlantResults($reading['object']['action'], $reading['question']['cPlant']),
				'series' => TimeIntentionUi::getSeriesResults($reading, $cAction, TimeIntentionUi::getSeriesPlaceholder()),
				'category' => TimeIntentionUi::getCategoryResults($reading['question']['cCategory']),
			};

		}

		if($reading['outcome'] === EntryLib::WRITE) {
			return self::getRecapResults($reading);
		}

		return [];

	}

	/**
	 * L'état, puis le jour d'une intervention faite ou la semaine d'une intervention à faire, le temps passé (quand
	 * la structure le suit) ou prévu, les méthodes et le matériel quand l'action en a, la description, et la ligne
	 * qui écrit. Pendant que la description s'écrit, Entrée la note : c'est sa ligne qui porte le curseur.
	 */
	private static function getRecapResults(array $reading): array {

		$confirmation = $reading['confirmation'];

		$results = self::getStatusResults($confirmation['status']);

		if($confirmation['status'] === \series\Task::DONE) {

			$results = array_merge($results, DateComplementUi::getResults(self::getDateGroup(), $confirmation['date']));

			if($confirmation['tracked']) {
				$results = array_merge($results, DurationComplementUi::getAdditionResults(self::getSpentGroup(), $confirmation['additions']));
			}

		} else {

			$results = array_merge(
				$results,
				self::getWeekResults($confirmation),
				DurationComplementUi::getAdditionResults(self::getExpectedGroup(), $confirmation['additions'])
			);

		}

		$results = array_merge(
			$results,
			self::getChoiceResults(self::getMethodGroup(), 'method', $confirmation['cMethod'], $confirmation['eTask']['methods']),
			self::getToolResults($confirmation['cTool'], $confirmation['eTask']['tools'], $confirmation['toolsChosen']),
			[self::getDescriptionResult($confirmation['eTask']['description'], $confirmation['describing'])]
		);

		$resultWrite = self::getWriteResult($reading);
		$resultWrite['cursor'] = ($confirmation['describing'] === FALSE);

		$results[] = $resultWrite;

		if($confirmation['options']) {
			$results[] = self::getOptionsResult($confirmation);
		}

		return $results;

	}

	/**
	 * « Plus d'options », avec le bouton qui écrit, d'un traitement ou d'une fertilisation : « Nouvelle intervention »
	 * du planning, dans l'état du champ et rempli de ce que la phrase a dit (`TaskCreateLib::buildFromEntry()`), où
	 * l'on complète ce qu'elle ne sait pas dire.
	 */
	private static function getOptionsResult(array $confirmation): array {

		$eTask = $confirmation['eTask'];

		// Le temps passé va à la personne connectée, le temps prévu à l'intervention.
		[$week, $date, $argumentsTime] = match($confirmation['status']) {
			\series\Task::DONE => [$eTask['doneWeek'], $confirmation['date'], ['time' => $confirmation['time']]],
			\series\Task::TODO => [$eTask['plannedWeek'], $eTask['plannedDate'], ['timeExpected' => $eTask['timeExpected']]],
		};

		$arguments = [
			'methods' => $eTask['methods'],
			'tools' => $eTask['tools'],
		] + $argumentsTime;

		if($eTask['cultivation']->empty() and $eTask['plant']->notEmpty()) {
			$arguments['plant'] = $eTask['plant']['id'];
		}

		$result = [
			'group' => s("Formulaire"),
			'label' => s("Plus d'options"),
			'value' => 'options',
			'url' => \planning\TaskCreateUi::url($eTask['structure'], 'taskWeek', $week, $eTask['action'], date: $date, status: $confirmation['status'], origin: 'saisie', eCultivation: $eTask['cultivation'], prefill: $arguments),
			'vignette' => \Asset::icon('sliders'),
			'detail' => match($eTask['action']['fqn']) {
				ACTION_TRAITEMENT => s("Produit, dose et surface traitée"),
				ACTION_FERTILISATION => s("Intrants et apports"),
			},
		];

		// La description est un texte libre : elle ne voyage pas dans l'adresse, qui finit dans les journaux et dont la
		// longueur est bornée, mais se pose dans le champ du panneau une fois ouvert.
		if($eTask['description'] !== NULL) {
			$result['fill'] = ['description' => $eTask['description']];
		}

		return $result;

	}

	/**
	 * Les méthodes ou le matériel de l'action, plusieurs à la fois : chaque puce pose ou retire son jeton. Une famille
	 * repliée (`$folded`, le libellé de la ligne qui la déplie) ne montre que ce qui est retenu (`UtilOmnibox.render()`).
	 */
	public static function getChoiceResults(string $group, string $kind, \Collection $cElement, array $selected, ?string $folded = NULL): array {

		$results = [];

		foreach($cElement as $eElement) {

			$result = [
				'group' => $group,
				'label' => $eElement['name'],
				'value' => $kind.':'.$eElement['id'],
				'selected' => in_array($eElement['id'], $selected, TRUE),
			];

			if($folded !== NULL) {
				$result['folded'] = $folded;
			}

			$results[] = $result;

		}

		return $results;

	}

	/**
	 * Le matériel se replie tant qu'on n'y a pas touché, partout où le champ le propose (décidé le 2026-11-01). Le
	 * matériel déjà retenu, repris de la série ou de l'itinéraire, reste en vue : rien n'est retenu sans se voir. Une
	 * fois ouverte ou une puce touchée (`chosen`, `EntryField.choose()`), la famille reste dépliée jusqu'à ce que le
	 * champ reparte de zéro, pour qu'on en prenne plusieurs sans la rouvrir.
	 */
	public static function getToolResults(\Collection $cTool, array $selected, bool $chosen): array {

		if($chosen) {
			$folded = NULL;
		} else if($selected === []) {
			$folded = s("Choisir le matériel");
		} else {
			$folded = s("Voir tout le matériel");
		}

		return self::getChoiceResults(self::getToolGroup(), 'tool', $cTool, $selected, $folded);

	}

	/**
	 * La ligne qui ouvre l'écriture de la description, ou qui la note pendant qu'elle s'écrit. Notée, la description
	 * en est le libellé, et la ligne la rouvre. Celle qu'une intervention cochée porte déjà, sans jeton, revient dans
	 * le champ par `token` (`DoneIntentionUi`).
	 */
	public static function getDescriptionResult(?string $description, bool $describing): array {

		return [
			'group' => self::getDescriptionGroup(),
			'label' => ($description === NULL) ? s("Écrire une description") : $description,
			'value' => $describing ? 'description' : 'describe',
			'token' => $description ?? '',
			'vignette' => \Asset::icon('pencil'),
			'cursor' => $describing,
		];

	}

	public static function getDescriptionPlaceholder(): string {
		return s("Décrivez l'intervention");
	}

	private static function getStatusResults(string $statusSelected): array {

		$results = [];

		foreach([\series\Task::DONE, \series\Task::TODO] as $status) {

			$results[] = [
				'group' => self::getStatusGroup(),
				'label' => match($status) {
					\series\Task::DONE => s("Faite"),
					\series\Task::TODO => s("À faire"),
				},
				'value' => 'status:'.$status,
				'selected' => ($status === $statusSelected),
			];

		}

		return $results;

	}

	/**
	 * Cette semaine, la prochaine, ou une autre, qui se tape (« semaine 46 ») et que la puce dit ensuite.
	 */
	private static function getWeekResults(array $confirmation): array {

		return [
			[
				'group' => self::getWeekGroup(),
				'label' => s("Cette semaine"),
				'value' => 'week:'.WeekComplementLib::THIS.' '.WeekComplementLib::WORD,
				'selected' => ($confirmation['weekChoice'] === 'this'),
			],
			[
				'group' => self::getWeekGroup(),
				'label' => s("Semaine prochaine"),
				'value' => 'week:'.WeekComplementLib::WORD.' '.WeekComplementLib::NEXT[0],
				'selected' => ($confirmation['weekChoice'] === 'next'),
			],
			[
				'group' => self::getWeekGroup(),
				'label' => ($confirmation['weekChoice'] === 'other') ? WeekComplementUi::getWeek($confirmation['eTask']['plannedWeek']) : s("Autre semaine"),
				'value' => 'weekOther',
				'selected' => ($confirmation['weekChoice'] === 'other'),
			],
		];

	}

	/**
	 * Sous le refus d'un jour ou d'une semaine qu'une intervention faite n'admet pas, l'état, qui la passe à
	 * faire d'un geste.
	 */
	public static function getRefusalResults(\structure\Structure $eStructure, array $reading): array {

		if(in_array($reading['refusal']['reason'], ['future', 'doneWeek'], TRUE)) {
			return self::getStatusResults(\series\Task::DONE);
		}

		return [];

	}

	public static function getAwaitedStep(): string {
		return 'duration';
	}

	public static function getPlaceholder(array $reading, string $step): string {

		return match($step) {
			'object' => TimeIntentionUi::getObjectPlaceholder(),
			'question' => match($reading['question']['name']) {
				'plant' => HarvestIntentionUi::getObjectPlaceholder(),
				'series' => TimeIntentionUi::getSeriesPlaceholder(),
				'category' => TimeIntentionUi::getCategoryQuestion(),
			},
			'duration' => TimeIntentionUi::getDurationPlaceholder(),
			'write' => $reading['confirmation']['describing'] ? self::getDescriptionPlaceholder() : TimeIntentionUi::getDurationPlaceholder(),
		};

	}

	public static function getRefusal(array $reading): ?string {

		$refusal = $reading['refusal'];

		return match($refusal['reason']) {
			'plant' => s("Tapez le nom de l'espèce."),
			'unclaimed' => s("Un mot de la saisie n'est pas compris."),
			'future' => s("Une intervention faite ne se saisit pas à l'avance. Choisissez « À faire » pour la planifier."),
			'past' => s("Au-delà de {value} jours, une intervention faite se saisit depuis le planning.", $refusal['days']),
			'doneWeek' => s("Une intervention faite se date d'un jour, hier ou lundi par exemple."),
			'plannedPast' => s("Une intervention à faire se planifie à un jour à venir, ou à une semaine, semaine 46 par exemple."),
			default => NULL,
		};

	}

	public static function getObjectIcon(\Element $eElement): ?string {
		return NULL;
	}

	public static function getWriteLabel(array $reading): string {
		return s("Enregistrer l'intervention");
	}

	/**
	 * « Faite aujourd'hui · 1 h », « Semaine 44 · 30 min », « Semaine 44 · mardi 28 octobre » : le jour ou la
	 * semaine, puis le temps quand il est dit. L'action, l'espèce et la série sont dans le champ.
	 */
	public static function getWriteDetail(array $reading): string {

		$confirmation = $reading['confirmation'];
		$eTask = $confirmation['eTask'];

		if($confirmation['status'] === \series\Task::DONE) {
			$parts = [ucfirst(DoneIntentionUi::getDoneDay($eTask))];
			$minutes = $confirmation['minutes'];
		} else {

			$parts = [WeekComplementUi::getWeek($eTask['plannedWeek'])];

			if($eTask['plannedDate'] !== NULL) {
				$parts[] = DateComplementUi::getDate($eTask['plannedDate']);
			}

			$minutes = $confirmation['expected'];

		}

		if($minutes > 0) {
			$parts[] = DurationComplementUi::getDuration($minutes);
		}

		return implode(' · ', $parts);

	}

	public static function getWriteToast(array $reading): array {

		$confirmation = $reading['confirmation'];
		$eTask = $confirmation['eTask'];

		$toast = match($confirmation['status']) {
			\series\Task::DONE => [
				'fqn' => 'Entry::done',
				'options' => [
					'date' => $confirmation['date'],
					'minutes' => ($confirmation['minutes'] > 0) ? $confirmation['minutes'] : NULL,
					'count' => 1,
					// Une intervention écrit le temps de qui saisit (`IntentionLib::readsUser()`), que la pastille ne nomme pas.
					'user' => NULL,
				],
			],
			\series\Task::TODO => [
				'fqn' => 'Entry::planned',
				'options' => [
					'week' => $eTask['plannedWeek'],
				],
			],
		};

		return $toast + [
			'package' => 'entry',
			'icon' => self::getPlantIcon($eTask['plant']),
			'detail' => encode(TimeIntentionUi::getObjectName($reading['object'], $eTask).' · '.TimeIntentionUi::getAddedDetail($eTask, s("ajoutée au planning"))),
		];

	}

	public static function getWriteEvent(\structure\Structure $eStructure, array $reading): array {
		return EntryUi::getEvent($eStructure, $reading['confirmation']['eTask'], $reading['confirmation']['date']);
	}

	public static function getCancelToast(array $cancellation): array {

		return [
			'package' => 'entry',
			'fqn' => 'Entry::doneRemoved',
			'options' => [
				'count' => 1,
			],
			'icon' => self::getPlantIcon($cancellation['eTask']['plant']),
		];

	}

	public static function getCancelEvent(\structure\Structure $eStructure, array $cancellation): array {
		return EntryUi::getEvent($eStructure, $cancellation['eTask'], $cancellation['date']);
	}

	/**
	 * « Intervention planifiée en semaine 44 », titre de la pastille d'une intervention à faire.
	 */
	public static function getPlanned(array $options): string {
		return s("Intervention planifiée en semaine\u{00A0}{value}", week_number($options['week']));
	}

}
?>
