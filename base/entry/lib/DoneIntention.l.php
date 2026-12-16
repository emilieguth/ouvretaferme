<?php
namespace entry;

/**
 * « désherbage carotte » puis Entrée : l'intervention de culture prévue passe faite (lot S4a). La phrase est
 * celle du temps (`TimeIntentionLib`) : la coche en délègue la lecture de l'objet et de l'espèce, et ne s'en
 * distingue, sans verbe, que par ce qu'elle trouve à cocher (`getImplicitPrecedence()`). Une durée tapée sans
 * verbe garde la phrase au temps, qui propose alors d'écrire aussi la coche (`isOffered()`) ; avec le verbe,
 * la coche écrit la durée sur l'intervention qu'elle coche (lot S4c).
 *
 * Les interventions cochables sont celles de l'action et de l'espèce, de culture, à faire, d'une série
 * ouverte ou hors série, prévues de `WEEKS_BEFORE` semaines avant à `WEEKS_AFTER` semaines après le jour dit
 * (19/10). Une seule se coche sans question ; plusieurs, le champ demande laquelle, la plus proche
 * du jour dit en tête, et « Toutes les séries » quand elles sont sur plusieurs séries : la plus proche de
 * chacune se coche (lot S4d). La coche date l'intervention du jour dit.
 *
 * Rien de prévu dans la fenêtre : l'intervention se crée faite au jour dit, sur la série que le champ demande
 * comme pour un temps qui ajoute la sienne au planning (lot S4b, 19/10), ou sur chacune des séries en
 * phase (lot S4d).
 *
 * Une action d'une autre catégorie que Culture (« rh fait ») coche ses interventions sans espèce de la même façon,
 * dans chacune de ses catégories. Rien de prévu, la phrase passe à l'intervention (`InterventionIntentionLib`), qui
 * la crée faite ou à faire, faite d'abord (HN-B18, 25/10).
 *
 * La lecture et l'écriture portent donc une collection d'interventions (`cTask`), d'une seule dans le cas
 * courant. Une durée dite se répartit à parts égales entre elles, comme Consigner le fait (`fair`).
 *
 * Les méthodes de travail, le matériel et la description se choisissent sous la ligne qui coche, comme sous
 * l'intervention saisie par le « + » (HN-B60, `InterventionIntentionLib`). Une intervention prévue les montre tels
 * qu'elle les porte, comme « Modifier une intervention » les montre cochés, et ne change que ce que la personne
 * touche (`getDetailProperties()`, HN-B62).
 *
 * Annuler remet à faire celles qui étaient prévues, si elles sont restées dans l'état où la coche les a
 * laissées (`\series\TaskLib::updateTodoIfLeft()`), puis retire le temps écrit avec chacune, et supprime celles
 * que la coche a créées, avec leur temps, si rien ne s'y est ajouté depuis (`CancelLib::isCreatedBy()`).
 */
class DoneIntentionLib extends IntentionLib {

	const int WEEKS_BEFORE = 8;
	const int WEEKS_AFTER = 3;

	/**
	 * Les interventions que la question propose au plus, les plus proches du jour dit : une structure en garde
	 * plus de cent d'une même action et d'une même espèce dans la fenêtre (hypothèse, recette de S4a).
	 */
	const int QUESTION_LIMIT = 10;

	public static function getWords(): array {
		return ['fait', 'faite', 'faits', 'faites', 'fini', 'finie', 'termine', 'terminee'];
	}

	// Le droit du planning, qui coche une intervention (`task.p.php`, `doUpdateDoneCollection`).
	public static function canWrite(\structure\Structure $eStructure): bool {
		return $eStructure->canPlanning();
	}

	public static function writesPlanning(): bool {
		return TRUE;
	}

	public static function readsUser(): bool {
		return TRUE;
	}

	// Les interventions de la semaine, et les récoltes quand la coche en porte une quantité.
	public static function getDashboardBlocks(): array {
		return ['series-week', 'planning-harvest'];
	}

	/**
	 * Le jour dit, et sans lui celui qu'une puce du temps a choisi seul pour la coche (`resolve()`) : le jour se
	 * reprend comme la personne, qu'il ait été tapé ou choisi.
	 */
	public static function getKeptDate(array $reading): ?string {

		$date = parent::getKeptDate($reading);

		if($date !== NULL) {
			return $date;
		}

		return ($reading['date'] < \Clock::date()) ? $reading['date'] : NULL;

	}

	/**
	 * Les objets du temps, plus ceux que la même phrase a lus avant que le jour dit ne change la semaine : ce
	 * que la coche cherche ne dépend pas de la semaine du jour dit, et le moteur refuserait sinon l'objet
	 * nommé (`dated`).
	 */
	public static function getObjects(\structure\Structure $eStructure, array $reading, \Collection $cElementRead = new \Collection()): \Collection {

		$cTaskObject = TimeIntentionLib::getObjects($eStructure, $reading, $cElementRead);

		foreach($cElementRead as $id => $eTaskRead) {

			if($cTaskObject->offsetExists($id) === FALSE) {
				$cTaskObject[$id] = $eTaskRead;
			}

		}

		return $cTaskObject;

	}

	public static function getListed(\Collection $cElement): \Collection {
		return TimeIntentionLib::getListed($cElement);
	}

	public static function getTyped(\Collection $cElement): \Collection {
		return TimeIntentionLib::getTyped($cElement);
	}

	public static function isImplicit(\Element $eElement, array $reading): bool {
		return TimeIntentionLib::isImplicit($eElement, $reading);
	}

	public static function widensObjects(array $reading): bool {
		return TimeIntentionLib::widensObjects($reading);
	}

	public static function isSearching(array $reading): bool {
		return TimeIntentionLib::isSearching($reading);
	}

	public static function getShown(\structure\Structure $eStructure, array $reading, \Collection $cElement): \Collection {
		return TimeIntentionLib::getShown($eStructure, $reading, $cElement);
	}

	public static function getShownClose(\structure\Structure $eStructure, array $reading, \Collection $cElementClose): \Collection {
		return TimeIntentionLib::getShownClose($eStructure, $reading, $cElementClose);
	}

	public static function readObject(\Collection $cElement, array &$words): \Element {
		return TimeIntentionLib::readObject($cElement, $words);
	}

	public static function getDateRefusal(string $date): ?array {
		return self::getPastRefusal($date);
	}

	/**
	 * Les puces de durée sous la coche, chacune ajoutée au temps déjà dit (`DurationComplementLib::getAdditions()`) :
	 * trois, la quatrième faisant défiler la liste au bureau (hypothèse, recette de S4a). La coche écrit son temps
	 * au jour dit.
	 */
	private static function getAdditions(\structure\Structure $eStructure, array $reading): array {

		$minutes = is_int($reading['complements']['duration']) ? $reading['complements']['duration'] : 0;

		return array_slice(DurationComplementLib::getAdditions($minutes, TimeIntentionLib::getWorked($eStructure, [$reading['date']], $reading['eUser'])), 0, 3, TRUE);

	}

	/**
	 * Les durées d'un nombre tapé sans son mot sous la coche (`DurationComplementLib::getChoices()`) : la coche ne
	 * s'écrit pas tant que la durée attend son mot (`EntryLib::readText()`), ses puces le posent.
	 */
	private static function getChoices(\structure\Structure $eStructure, array $reading): array {

		if($reading['complements']['duration'] !== DurationComplementLib::TYPING or $eStructure->hasTime() === FALSE) {
			return [];
		}

		return DurationComplementLib::getChoices($reading['typing']);

	}

	/**
	 * Sans verbe, la coche ne prend la phrase au temps que lorsqu'elle a une intervention à cocher, à choisir,
	 * à créer faite (`isOffered()`) ou déjà faite : sinon, la frappe de l'objet et les refus restent ceux du
	 * temps. Une durée dite garde toujours la phrase au temps, la grammaire « Entrée sans durée » réservant
	 * Entrée à la coche (19/10) : le temps propose alors la coche en seconde ligne.
	 */
	public static function getImplicitPrecedence(array $reading): int {

		if($reading['complements']['duration'] !== NULL) {
			return -1;
		}

		return (self::isOffered($reading) or ($reading['refusal'] === NULL and $reading['task']->notEmpty())) ? 1 : -1;

	}

	/**
	 * La coche a quelque chose à écrire, tout de suite ou après sa question : une intervention à cocher, à
	 * choisir, ou une série où la créer. Une déjà faite n'attend plus rien.
	 */
	public static function isOffered(array $reading): bool {

		return (
			$reading['refusal'] === NULL and (
				$reading['outcome'] === EntryLib::WRITE or
				($reading['question'] !== NULL and in_array($reading['question']['name'], ['task', 'series'], TRUE))
			)
		);

	}

	/**
	 * L'espèce, puis l'intervention à cocher. Sans candidate, l'intervention de l'action et de l'espèce faite le
	 * jour dit est retenue sans rien écrire : il n'y a plus rien à cocher, et un second Entrée n'en crée pas une
	 * autre. Sinon, une action de culture se crée faite (`resolveAdd()`).
	 */
	public static function resolve(\structure\Structure $eStructure, array &$reading, array $answers): void {

		// Refusé dès la lecture, comme `Timesheet::time.untracked` le refuserait à l'écriture. Une durée en
		// frappe ou hors bornes attend, ou se refuse, comme partout (`DurationComplementLib::apply()`).
		if(is_int($reading['complements']['duration']) and $eStructure->hasTime() === FALSE) {
			EntryLib::refuse($reading, ['reason' => 'untracked']);
			return;
		}

		// Le jour qu'une puce du temps choisit seul, à la place d'aujourd'hui, est celui de la coche de la même phrase,
		// qui reste proposée sous le temps au lieu de quitter la liste sous le doigt (`TimeIntentionUi::getResults()`).
		// Les puces se bornent d'abord à la semaine, comme le temps les lit (`TimeIntentionLib::getDates()`).
		$daysChosen = array_values(array_intersect(TimeIntentionLib::getDays($reading['date']), $answers['days']));

		if($reading['complementsNamed']['date'] === [] and count($daysChosen) === 1) {
			$reading['date'] = $daysChosen[0];
		}

		// Sur la phrase et non sur l'intervention : plusieurs cochées ensemble, ou créées sur plusieurs séries, n'en
		// laissent aucune à la lecture, et la durée tapée vaut pour toutes.
		$reading['choices'] = self::getChoices($eStructure, $reading);

		$eAction = $reading['object']['action'];
		$ePlant = $reading['object']['plant'];

		// Une action nommée seule, suivie de l'espèce, comme pour le temps.
		if($ePlant->empty()) {

			// Hors de Culture, l'action n'a ni espèce ni série : ses interventions sans espèce se cochent, dans
			// chacune de ses catégories. Suivie d'une espèce, elle n'a rien à cocher et le refus le dit plus bas.
			// Une action aussi de culture se range en Culture (`TimeIntentionLib::getCategory()`) : ses interventions
			// sans espèce de la fenêtre (« Irrigation » sur l'outil de production) se cochent quand même, dans toutes
			// ses catégories. Sans elles, la suite est celle d'une action de culture : l'espèce, ou le refus.
			if($reading['pending'] === NULL) {

				$cCategory = $reading['object']['cCategory'];

				if(
					TimeIntentionLib::isCulture($reading['object']['category']) === FALSE or
					self::getCandidates($eStructure, $cCategory, $eAction, $ePlant, $reading['date'])->notEmpty() or
					self::getDone($eStructure, $cCategory, $eAction, $ePlant, $reading['date'])->notEmpty()
				) {
					self::resolveTasks($eStructure, $reading, $answers, $cCategory, $eAction, $ePlant, $eAction['name']);
					return;
				}

			}

			$cPlant = ($reading['pending'] === NULL) ? new \Collection() : TimeIntentionLib::readPlants($eStructure, $reading['pending']);

			// Le début de plusieurs noms sous une action de culture (`asksPlant`) garde la question de l'espèce, et
			// reste en attente : l'espèce choisie le remplace.
			if($cPlant->count() > 1) {

				if($reading['object']['asksPlant'] and TimeIntentionLib::askPlant($eStructure, $reading, $cPlant)) {
					return;
				}

				$reading['pending'] = NULL;
				$reading['outcome'] = EntryLib::ASK;
				return;

			}

			if($cPlant->empty()) {

				// L'action seule de culture que la frappe propose (`TimeIntentionLib::getTyped()`) demande l'espèce,
				// comme pour le temps.
				if($reading['pending'] === NULL and $reading['object']['typed'] and $reading['object']['asksPlant'] and TimeIntentionLib::askPlant($eStructure, $reading)) {
					return;
				}

				self::refuseUnplanned($reading, $reading['object']['name']);
				return;

			}

			// Nommée par ses mots, comme pour le temps : le choix d'une série les retire du champ (`setSaid()`).
			$ePlant = $cPlant->first();
			$reading['plant'] = $ePlant;
			$reading['plantNamed'] = EntryLib::split($reading['pending']);
			$reading['pending'] = NULL;

		}

		$name = $eAction['name'].' '.mb_strtolower($ePlant['name']);

		$eCategory = \work\CategoryLib::getByStructure($eStructure, fqn: CATEGORIE_CULTURE);

		if($eCategory->empty()) {
			self::refuseUnplanned($reading, $name);
			return;
		}

		self::resolveTasks($eStructure, $reading, $answers, new \Collection([$eCategory['id'] => $eCategory]), $eAction, $ePlant, $name);

	}

	/**
	 * L'intervention à cocher parmi celles de l'action et de l'espèce, ou sans espèce, dans les catégories dites.
	 * Rien de prévu : une action de culture se crée faite (`resolveAdd()`), et une autre se crée par l'intervention,
	 * qui demande faite ou à faire, faite d'abord (HN-B18, 25/10).
	 */
	private static function resolveTasks(\structure\Structure $eStructure, array &$reading, array $answers, \Collection $cCategory, \work\Action $eAction, \plant\Plant $ePlant, string $name): void {

		$cTask = self::getCandidates($eStructure, $cCategory, $eAction, $ePlant, $reading['date']);

		if($cTask->empty()) {

			$eTaskDone = self::getDone($eStructure, $cCategory, $eAction, $ePlant, $reading['date']);

			// Une durée dite sur une intervention déjà faite ce jour-là est du temps passé en plus : la phrase se relit
			// sous le temps, qui l'écrit sur elle (`TimeIntentionLib::resolve()`).
			if($eTaskDone->notEmpty() and is_int($reading['complements']['duration'])) {
				$reading['handover'] = 'time';
			} else if($eTaskDone->notEmpty()) {
				// Faite le jour dit, donc dans sa semaine. Ses puces de durée la font passer au temps (`handover`).
				TimeIntentionLib::resolveUser($eStructure, $reading, $answers, $eTaskDone);
				$eTaskDone['timed'] = $eStructure->hasTime();
				$eTaskDone['additions'] = $eTaskDone['timed'] ? self::getAdditions($eStructure, $reading) : [];
				$reading['task'] = $eTaskDone;
				$reading['outcome'] = EntryLib::ASK;
			} else if($ePlant->empty()) {

				// Refusée sans verbe, où l'intervention ne se devine pas (`EntryLib::readText()`).
				self::refuseUnplanned($reading, $name);

				if($cCategory->notEmpty()) {
					$reading['handover'] = 'intervention';
				}

			} else if(
				// Relue pour ses catégories, que seule la création demande : la lecture de chaque phrase ne les paie pas.
				in_array($cCategory->first()['id'], \work\ActionLib::getByStructure($eStructure, id: $eAction['id'])['categories'])
			) {
				self::resolveAdd($eStructure, $reading, $answers, $cCategory->first(), $eAction, $ePlant);
			} else {
				self::refuseUnplanned($reading, $name);
			}

			return;

		}

		$cTaskBySeries = self::getNearestBySeries($cTask);

		if($cTask->count() === 1) {
			$eTask = $cTask->first();
		} else if($answers['task'] !== NULL and $cTask->offsetExists($answers['task'])) {
			$eTask = $cTask[$answers['task']];
		} else if($answers['all'] and $cTaskBySeries->count() > 1) {

			TimeIntentionLib::resolveUser($eStructure, $reading, $answers, new \series\Task());
			self::confirm($eStructure, $reading, $answers, $cTaskBySeries, FALSE);
			return;

		} else {

			// La liste montrée est bornée, « Toutes les séries » porte sur toute la fenêtre.
			EntryLib::ask($reading, [
				'name' => 'task',
				'cTask' => self::sliceShown($cTask, self::QUESTION_LIMIT),
				'cTaskAll' => ($cTaskBySeries->count() > 1) ? $cTaskBySeries : new \Collection(),
			]);

			return;

		}

		TimeIntentionLib::resolveUser($eStructure, $reading, $answers, $eTask);

		// Une durée ajoutée sans verbe fait de la phrase un temps, qui ne se pose que sur une intervention que le
		// temps propose au jour dit (`TimeIntentionLib::isProposed()`) : ailleurs, la durée chercherait une autre
		// intervention. Une durée déjà dite n'a plus à se proposer.
		$eTask['timed'] = (
			$reading['complements']['duration'] === NULL and
			$eStructure->hasTime() and
			TimeIntentionLib::isProposed($eTask, $reading['date'])
		);
		$eTask['additions'] = $eTask['timed'] ? self::getAdditions($eStructure, $reading) : [];

		$reading['task'] = $eTask;

		self::confirm($eStructure, $reading, $answers, new \Collection([$eTask['id'] => $eTask]), FALSE);

	}

	/**
	 * La plus proche du jour dit de chaque série, les candidates arrivant rangées ainsi (`getCandidates()`).
	 * Les interventions hors série en font une : ce sont des passages sur l'espèce, pas des séries.
	 */
	private static function getNearestBySeries(\Collection $cTask): \Collection {

		$cTaskNearest = new \Collection();
		$seen = [];

		foreach($cTask as $eTask) {

			$seriesId = $eTask['series']->empty() ? 0 : $eTask['series']['id'];

			if(in_array($seriesId, $seen, TRUE) === FALSE) {
				$seen[] = $seriesId;
				$cTaskNearest[$eTask['id']] = $eTask;
			}

		}

		return $cTaskNearest;

	}

	/**
	 * La question des séries où créer l'intervention faite, celle du temps qui ajoute la sienne au planning
	 * (`TimeIntentionLib::resolveAdd()`), mêmes réponses, posée même pour une seule culture : les cultures de
	 * l'espèce rangées pour l'action (`CultivationResolveLib::sortByPhase()`), puis « Hors série ».
	 *
	 * L'intervention se construit dès la lecture : un refus de `build()` vaut pour la lecture comme pour
	 * l'écriture.
	 */
	private static function resolveAdd(\structure\Structure $eStructure, array &$reading, array $answers, \work\Category $eCategory, \work\Action $eAction, \plant\Plant $ePlant): void {

		$cCultivation = CultivationResolveLib::sortByPhase(CultivationResolveLib::getByPlant($eStructure, $ePlant, $reading['date']), $eAction, toWeek($reading['date']));

		$cCultivationPhase = $cCultivation->find(fn(\series\Cultivation $eCultivation) => $eCultivation['inPhase']);

		if($answers['addCultivation'] !== NULL and $cCultivation->offsetExists($answers['addCultivation'])) {
			$cCultivationAdded = new \Collection([$cCultivation[$answers['addCultivation']]]);
		} else if($answers['addNoSeries'] === $ePlant['id']) {
			$cCultivationAdded = new \Collection([new \series\Cultivation()]);
		} else if($answers['all'] and $cCultivationPhase->count() > 1) {
			$cCultivationAdded = $cCultivationPhase;
		} else {

			HarvestIntentionLib::fillPlaces($cCultivation);

			EntryLib::ask($reading, [
				'name' => 'series',
				'ePlant' => $ePlant,
				'cCultivation' => $cCultivation,
				'cCultivationAll' => ($cCultivationPhase->count() > 1) ? $cCultivationPhase : new \Collection(),
			]);

			return;

		}

		$fw = new \FailWatch();

		$cTask = new \Collection();

		foreach($cCultivationAdded as $eCultivation) {
			$cTask[] = TimeIntentionLib::buildTask($eStructure, $eCategory, $eAction, $ePlant, $eCultivation, $reading['date'], \series\Task::DONE, self::getCreateInput($answers));
		}

		$fw->validate();

		foreach($cTask as $eTask) {

			// L'espèce lue, la même que celle que `build()` a posée hors série, porte ce que l'écran en montre.
			$eTask['plant'] = $ePlant;
			$eTask['timed'] = FALSE;
			$eTask['additions'] = [];

			TimeIntentionLib::fillNameWithSeason($eTask);

		}

		$reading['task'] = ($cTask->count() === 1) ? $cTask->first() : new \series\Task();

		TimeIntentionLib::resolveUser($eStructure, $reading, $answers, $reading['task']);
		self::confirm($eStructure, $reading, $answers, $cTask, TRUE);

	}

	/**
	 * Les interventions à cocher, par id, ou à créer, sans id encore, et la durée dite avec elles (`minutes`,
	 * sinon `NULL`). Une durée encore en frappe (`DurationComplementLib::TYPING`) attend la suite, que
	 * `EntryLib::readText()` arrête.
	 *
	 * Les méthodes, le matériel et la description que la personne a touchés se construisent dès la lecture sur
	 * celles qui se cochent, comme sur celles qui se créent (`TimeIntentionLib::buildTask()`) : un refus de `build()`
	 * vaut pour la lecture comme pour l'écriture. Les puces sont celles de l'action (`InterventionIntentionLib::resolve()`).
	 *
	 * Ce qu'elles montrent retenu est ce que toutes portent (`getShownDetails()`), et chacune reçoit l'écart que la personne
	 * y a fait (`getDetailInput()`) : plusieurs séries cochées ensemble gardent ce qu'elles portaient chacune et que
	 * la liste ne pouvait pas montrer.
	 */
	private static function confirm(\structure\Structure $eStructure, array &$reading, array $answers, \Collection $cTask, bool $created): void {

		$minutes = $reading['complements']['duration'];

		$properties = $created ? [] : self::getDetailProperties($answers);

		if($properties !== []) {

			// Ce que la liste montrait avant le geste, d'où se tire l'écart ; après `build()`, elle montre le résultat.
			$shownBefore = self::getShownDetails($cTask);

			$fw = new \FailWatch();

			foreach($cTask as $eTask) {
				$eTask->build($properties, self::getDetailInput($eTask, $shownBefore, $answers));
			}

			$fw->validate();

		}

		$eAction = $cTask->first()['action'];

		$shown = self::getShownDetails($cTask);

		$reading['confirmation'] = [
			'cTask' => $cTask,
			'date' => $reading['date'],
			'minutes' => is_int($minutes) ? $minutes : NULL,
			'created' => $created,
			'properties' => $properties,
			// Le matériel que porte une intervention cochée se montre même hors de l'action, comme son formulaire le
			// garde (`ToolLib::getForWork()`).
			'cMethod' => \work\MethodLib::getForWork($eStructure, $eAction),
			'cTool' => \work\ToolLib::getForWork($eStructure, $eAction, array_merge(...array_values($cTask->getColumn('tools')))),
			'methods' => $shown['methods'],
			'tools' => $shown['tools'],
			'toolsChosen' => in_array('tool', $answers['chosen'], TRUE),
			'description' => $shown['description'],
			'describing' => $answers['describing'],
		];

		$reading['outcome'] = EntryLib::WRITE;

	}

	/**
	 * Les familles que la personne a touchées (`chosen`), dont les jetons disent alors le tout. Les autres gardent
	 * ce que l'intervention cochée porte : une méthode qu'aucun jeton ne dit n'est pas une méthode retirée.
	 */
	private static function getDetailProperties(array $answers): array {

		$properties = [];

		foreach(['method' => 'methods', 'tool' => 'tools', 'description' => 'description'] as $chosen => $property) {

			if(in_array($chosen, $answers['chosen'], TRUE)) {
				$properties[] = $property;
			}

		}

		return $properties;

	}

	/**
	 * Ce que les puces disent, pour une intervention que la coche crée.
	 */
	private static function getCreateInput(array $answers): array {

		return [
			'methods' => $answers['methods'],
			'tools' => $answers['tools'],
			'description' => $answers['description'],
		];

	}

	/**
	 * Ce qu'une intervention cochée reçoit : ce qu'elle porte, moins ce que la personne a décoché de ce que la liste
	 * montrait retenu, plus ce qu'elle a coché. La description écrite remplace la sienne ; vidée, elle ne retire que
	 * celle que la liste montrait, et un champ laissé vide sous plusieurs descriptions différentes n'en efface aucune.
	 * Sur une seule intervention, la liste montre tout ce qu'elle porte : l'écart revient aux jetons.
	 */
	private static function getDetailInput(\series\Task $eTask, array $shown, array $answers): array {

		$input = [];

		foreach(['methods', 'tools'] as $property) {
			$input[$property] = array_values(array_unique(array_merge(
				array_diff($eTask[$property], array_diff($shown[$property], $answers[$property])),
				array_diff($answers[$property], $shown[$property])
			)));
		}

		if(trim($answers['description']) !== '') {
			$input['description'] = $answers['description'];
		} else {
			$input['description'] = ($shown['description'] === NULL) ? $eTask['description'] : '';
		}

		return $input;

	}

	/**
	 * Ce que la liste montre retenu : les méthodes et le matériel que portent toutes les interventions, et leur
	 * description quand elles ont la même.
	 */
	private static function getShownDetails(\Collection $cTask): array {

		$shown = [];

		foreach(['methods', 'tools'] as $property) {

			$lists = array_values($cTask->getColumn($property));

			$shown[$property] = array_values((count($lists) === 1) ? $lists[0] : array_intersect(...$lists));

		}

		$descriptions = array_values(array_unique($cTask->getColumn('description')));

		$shown['description'] = (count($descriptions) === 1) ? $descriptions[0] : NULL;

		return $shown;

	}

	private static function refuseUnplanned(array &$reading, string $name): void {

		EntryLib::refuse($reading, [
			'reason' => 'unplanned',
			'name' => $name,
			'from' => self::getWeekFrom($reading['date']),
			'to' => self::getWeekTo($reading['date']),
		]);

	}

	public static function getWeekFrom(string $date): string {
		return toWeek($date.' - '.self::WEEKS_BEFORE.' WEEKS');
	}

	public static function getWeekTo(string $date): string {
		return toWeek($date.' + '.self::WEEKS_AFTER.' WEEKS');
	}

	/**
	 * Les interventions à cocher, la plus proche de la semaine du jour dit en tête, puis la plus ancienne.
	 */
	private static function getCandidates(\structure\Structure $eStructure, \Collection $cCategory, \work\Action $eAction, \plant\Plant $ePlant, string $date): \Collection {

		\series\TaskLib::applyOpenSeries();

		$cTask = \series\Task::model()
			->select(self::getSelection())
			->whereStructure($eStructure)
			->whereStatus(\series\Task::TODO)
			->wherePlannedWeek('BETWEEN', new \Sql(\series\Task::model()->format(self::getWeekFrom($date)).' AND '.\series\Task::model()->format(self::getWeekTo($date))))
			->whereAction($eAction)
			->wherePlant($ePlant)
			->whereCategory('IN', $cCategory)
			->getCollection(index: 'id');

		$week = strtotime(toWeek($date));

		$cTask->sort(function(\series\Task $e1, \series\Task $e2) use($week) {

			$distance = abs(strtotime($e1['plannedWeek']) - $week) <=> abs(strtotime($e2['plannedWeek']) - $week);

			return ($distance !== 0) ? $distance : strcmp($e1['plannedWeek'], $e2['plannedWeek']);

		});

		return $cTask;

	}

	/**
	 * L'intervention de l'action et de l'espèce faite le jour dit, la dernière cochée s'il y en a plusieurs.
	 */
	private static function getDone(\structure\Structure $eStructure, \Collection $cCategory, \work\Action $eAction, \plant\Plant $ePlant, string $date): \series\Task {

		return \series\Task::model()
			->select(self::getSelection())
			->whereStructure($eStructure)
			->whereStatus(\series\Task::DONE)
			->whereDoneWeek(toWeek($date))
			->whereDoneDate($date)
			->whereAction($eAction)
			->wherePlant($ePlant)
			->whereCategory('IN', $cCategory)
			->sort(['updatedAt' => SORT_DESC, 'id' => SORT_DESC])
			->get();

	}

	private static function getSelection(): array {

		return [
			'id', 'structure',
			'action' => ['name', 'fqn'],
			'category' => ['name', 'fqn'],
			'plant' => ['name', 'fqn'],
			'series' => ['name'],
			'cultivation', 'methods', 'tools', 'description', 'status', 'plannedWeek', 'doneWeek', 'doneDate',
		];

	}

	/**
	 * Relues entières, en une requête, contrôlées comme le planning contrôle sa coche (`task.p.php`,
	 * `doUpdateDoneCollection`). Celles qui se créent se contrôlent comme des interventions neuves. Le temps
	 * dit avec elles se contrôle ensuite comme un temps seul (`TimeIntentionLib::prepareTime()`), sur la
	 * première : `writeByTasks()` le pose sur chacune, et ce qu'il contrôle, la personne et sa journée, ne
	 * dépend pas de l'intervention.
	 */
	public static function prepare(\structure\Structure $eStructure, array &$reading): void {

		$confirmation = $reading['confirmation'];

		if($confirmation['created']) {

			$cTask = $confirmation['cTask'];
			$cTask->validate('canCreate', 'acceptCreate');

		} else {

			$cTask = self::getTasks($eStructure, $confirmation['cTask']->getIds());

			if($cTask->count() !== $confirmation['cTask']->count()) {
				throw new \NotExistsAction();
			}

			$cTask->validate('isTodo', 'canWrite');

			// Ce que la lecture a construit (`confirm()`).
			foreach($cTask as $eTask) {

				foreach($confirmation['properties'] as $property) {
					$eTask[$property] = $confirmation['cTask'][$eTask['id']][$property];
				}

			}

			$reading['confirmation']['cTask'] = $cTask;

		}

		$reading['eTimesheet'] = ($confirmation['minutes'] === NULL) ?
			new \series\Timesheet() :
			TimeIntentionLib::prepareTime($eStructure, $cTask->first(), $reading['eUser'], $reading['date'], $confirmation['minutes']);

	}

	private static function getTasks(\structure\Structure $eStructure, array $ids): \Collection {

		return \series\Task::model()
			->select(\series\Task::getSelection())
			->whereId('IN', $ids)
			->whereStructure($eStructure)
			->getCollection(index: 'id');

	}

	/**
	 * Faites au jour dit et dans leur semaine, avec le temps dit. Pour chacune, ce que l'annulation exige encore
	 * (`$reading['tasks']`) : `taskLeft`, l'état où la coche la laisse, relu dans la même transaction, pour la
	 * remettre à faire ; `taskTouched`, l'empreinte de celle qu'elle crée, qui ne part que si rien ne l'a
	 * changée depuis ; `time`, le temps qu'elle y a écrit, que l'annulation retire ; `detailsLeft` et
	 * `detailsWritten`, les méthodes, le matériel ou la description qu'elle a changés sur une prévue, tels qu'ils
	 * étaient et tels qu'elle les a écrits. Relues entières, pour la réponse et la pastille.
	 */
	public static function write(\structure\Structure $eStructure, array &$reading): void {

		$cTask = $reading['confirmation']['cTask'];
		$created = $reading['confirmation']['created'];
		$properties = $reading['confirmation']['properties'];

		$details = [];

		if($created) {

			foreach($cTask as $eTask) {
				\series\TaskLib::create($eTask);
			}

		} else {

			foreach($cTask as $eTask) {

				$details[$eTask['id']] = [
					'detailsLeft' => self::getDetailsLocked($eTask, $properties),
					'detailsWritten' => $eTask->extracts($properties),
				];

				if($properties !== []) {
					\series\TaskLib::update($eTask, $properties);
				}

			}

			\series\TaskLib::updateDoneCollection($cTask, NULL, $reading['date']);

		}

		$cTask = self::getTasks($eStructure, $cTask->getIds());

		$times = array_fill_keys($cTask->getIds(), 0.0);

		// Comme le temps seul (`TimeIntentionLib::write()`), sur les interventions relues, qui portent leur série.
		// Le temps écrit sur chacune est l'écart à celui qu'elle avait déjà ce jour-là : la répartition le décide.
		if($reading['eTimesheet']->notEmpty()) {

			$eTimesheet = $reading['eTimesheet'];
			$eUser = $reading['eUser'];

			foreach($cTask as $eTask) {
				$times[$eTask['id']] = -\series\TimesheetLib::getTimeByDate($eTask, $eUser, $reading['date']);
			}

			\series\TimesheetLib::writeByTasks($cTask, $eTimesheet, $eTimesheet['time'], 'fair');

			$cTask = self::getTasks($eStructure, $cTask->getIds());

			foreach($cTask as $eTask) {
				$times[$eTask['id']] += \series\TimesheetLib::getTimeByDate($eTask, $eUser, $reading['date']);
			}

		}

		$reading['tasks'] = [];

		foreach($cTask as $eTask) {

			if($created) {
				TimeIntentionLib::fillNameWithSeason($eTask);
			}

			$reading['tasks'][$eTask['id']] = [
				'taskLeft' => $eTask->extracts(['status', 'plannedDate', 'doneWeek', 'harvest']),
				'taskTouched' => $created ? CancelLib::getTouched($eTask) : NULL,
				'time' => $times[$eTask['id']],
			] + ($created ? ['detailsLeft' => [], 'detailsWritten' => []] : $details[$eTask['id']]);

		}

		$reading['confirmation']['cTask'] = $cTask;

	}

	/**
	 * Ce que l'intervention porte au moment où la coche l'écrit, relu sous verrou dans la transaction : lu avant elle,
	 * ce serait un instantané qu'une écriture validée entre-temps aurait dépassé.
	 */
	private static function getDetailsLocked(\series\Task $eTask, array $properties): array {

		if($properties === []) {
			return [];
		}

		return \series\Task::model()
			->select($properties)
			->whereId($eTask['id'])
			->option('for-update')
			->get()
			->extracts($properties);

	}

	public static function afterCommit(\structure\Structure $eStructure, array &$reading): void {

		$ticket = bin2hex(random_bytes(16));

		\Cache::redis()->set(self::getCancelKey($eStructure, $ticket), [
			'user' => \user\ConnectionLib::getOnline()['id'],
			'worker' => $reading['eUser']['id'],
			'tasks' => $reading['tasks'],
			'date' => $reading['date'],
			'created' => $reading['confirmation']['created'],
		], EntrySetting::CANCEL_DELAY);

		$reading['undo'] = ['intention' => 'done', 'ticket' => $ticket];

	}

	public static function getModel(): \ModuleModel {
		return \series\Task::model();
	}

	public static function getCancelKey(\structure\Structure $eStructure, string $ticket): string {
		return 'entry-cancel-done-'.$eStructure['id'].'-'.$ticket;
	}

	public static function getCancelFail(): string {
		return 'entry\Entry::done.cancellable';
	}

	/**
	 * Le ticket vivant d'une coche de la personne connectée, sur des interventions de la structure :
	 * - `cTask` : les interventions du ticket encore là, dans leur état avant l'annulation, qui dit à la réponse
	 *   si elles étaient dans À faire ;
	 * - `cTaskReverted` : celles que l'annulation défait, jugé ici, hors transaction, comme pour le temps
	 *   (`TimeIntentionLib::prepareCancel()`) : une prévue restée dans l'état où la coche l'a laissée
	 *   (`taskLeft`, la condition de `updateTodoIfLeft()`), une créée où rien ne s'est ajouté depuis
	 *   (`CancelLib::isCreatedBy()`). Chacune porte `taskLeft`, `detailsLeft`, `detailsWritten` et `timeRemoved`,
	 *   le temps que l'annulation retire, jamais plus que ce que la personne a encore ce jour-là sur
	 *   l'intervention ;
	 * - `eUser` et `date` : la personne qui a reçu le temps de la coche, celle qui l'a saisie sinon, et son jour ;
	 * - `time` : le temps retiré en tout, en heures ;
	 * - `created` : la coche les a créées, le ticket le disant. Elles ne se remettent pas à faire, n'ayant
	 *   jamais été prévues ;
	 * - `key` : la clé du ticket.
	 */
	public static function getCancellation(\structure\Structure $eStructure, string $ticket): ?array {

		if(preg_match('/^[0-9a-f]{32}$/', $ticket) !== 1) {
			return NULL;
		}

		$key = self::getCancelKey($eStructure, $ticket);
		$value = \Cache::redis()->get($key);

		if($value === FALSE or $value['user'] !== \user\ConnectionLib::getOnline()['id']) {
			return NULL;
		}

		$cTask = self::getTasks($eStructure, array_keys($value['tasks']));

		if($cTask->empty()) {
			return NULL;
		}

		$cTask->validate('canWrite');

		$eUser = new \user\User(['id' => $value['worker']]);

		$cTaskReverted = new \Collection();
		$time = 0.0;

		foreach($cTask as $eTask) {

			$values = $value['tasks'][$eTask['id']];

			$timeRemoved = min($values['time'], \series\TimesheetLib::getTimeByDate($eTask, $eUser, $value['date']));

			$reverted = $value['created'] ?
				CancelLib::isCreatedBy($eTask, $eUser, [$value['date'] => $timeRemoved], $values['taskTouched']) :
				self::isLeft($eTask, $values['taskLeft']);

			if($reverted) {

				$eTaskReverted = clone $eTask;
				$eTaskReverted['taskLeft'] = $values['taskLeft'];
				$eTaskReverted['detailsLeft'] = $values['detailsLeft'];
				$eTaskReverted['detailsWritten'] = $values['detailsWritten'];
				$eTaskReverted['timeRemoved'] = $timeRemoved;

				$cTaskReverted[$eTask['id']] = $eTaskReverted;
				$time += $timeRemoved;

			}

		}

		return [
			'cTask' => $cTask,
			'cTaskReverted' => $cTaskReverted,
			'eUser' => $eUser,
			'date' => $value['date'],
			'time' => $time,
			'created' => $value['created'],
			'key' => $key,
		];

	}

	/**
	 * Remise à faire, elle reprend aussi ce que la coche lui avait changé : annuler défait tout le geste. Seul ce qui
	 * est resté tel que la coche l'a écrit se reprend, relu sous verrou : une retouche faite depuis, sur le planning,
	 * n'est pas celle de la coche.
	 */
	private static function revertDetails(\series\Task $eTask): void {

		$detailsLocked = self::getDetailsLocked($eTask, array_keys($eTask['detailsWritten']));

		$properties = [];

		foreach($eTask['detailsWritten'] as $property => $value) {

			if($detailsLocked[$property] === $value) {
				$eTask[$property] = $eTask['detailsLeft'][$property];
				$properties[] = $property;
			}

		}

		if($properties !== []) {
			\series\TaskLib::update($eTask, $properties);
		}

	}

	/**
	 * La condition de `\series\TaskLib::updateTodoIfLeft()`, lue sur l'intervention relue, pour que la pastille
	 * compte ce que l'annulation défera. La remise à faire la repose en base, au moment d'écrire.
	 */
	private static function isLeft(\series\Task $eTask, array $left): bool {

		return (
			$eTask['status'] === $left['status'] and
			$eTask['plannedDate'] === $left['plannedDate'] and
			$eTask['doneWeek'] === $left['doneWeek'] and
			(($left['harvest'] === NULL) ? ($eTask['harvest'] === NULL) : ($eTask['harvest'] !== NULL and round($eTask['harvest'], 2) === round($left['harvest'], 2)))
		);

	}

	/**
	 * Le ticket se retire d'abord, et c'est lui qui départage deux annulations simultanées, comme pour le
	 * temps (`TimeIntentionLib::cancel()`). Rien à défaire rend `FALSE`. Une remise à faire échoue quand
	 * l'intervention a bougé entre le jugement et l'écriture : elle reste alors faite, avec son temps,
	 * `EntryLib::cancel()` validant la transaction même sur ce refus, et le temps ne part donc qu'après elle.
	 * Aucune remise réussie rend `FALSE`. Une remise réussie rend à l'intervention les méthodes, le matériel et la
	 * description que la coche avait changés. Celles que la coche a créées partent avec leur temps.
	 */
	public static function cancel(array $cancellation): bool {

		if(\Cache::redis()->delete($cancellation['key']) === FALSE) {
			return FALSE;
		}

		$reverted = 0;

		foreach($cancellation['cTaskReverted'] as $eTask) {

			if($cancellation['created']) {

				\series\TaskLib::delete($eTask);
				$reverted++;

			} else if(\series\TaskLib::updateTodoIfLeft($eTask, $eTask['taskLeft'])) {

				$reverted++;

				self::revertDetails($eTask);

				if($eTask['timeRemoved'] > 0.0) {
					CancelLib::removeTime($eTask, $cancellation['eUser'], $cancellation['date'], $eTask['timeRemoved']);
				}

			}

		}

		return ($reverted > 0);

	}

}
?>
