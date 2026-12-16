<?php
namespace planning;

/**
 * Le remplacement d'une récolte au pavé, qui prend la place du tiroir et de la feuille (plan 6, décidé le 2026-12-08) :
 * chaque quantité du jour ouvre le pavé sur elle (`HarvestKeypadUi::getReplaceOpener()`), dans son unité et sur son
 * intervention, une part sur son couple, la feuille du jour de l'écran par espèce de même ; une carte de la Semaine ne
 * remplace pas. Le pavé (`PlanningHarvestKeypad`) se joue dans `node`, sa classe extraite de `harvestKeypad.js` et
 * posée sur une feuille simulée : rien ne part avant la saisie détaillée, le pli « Plus de détails » fermé ne poste pas
 * ses champs, Récolté vidé supprime, Mon temps ne part qu'une fois, et inchangé ne se poste pas.
 *
 * Lancement : dev/test package=planning file=HarvestReplace
 */
class HarvestReplaceTest extends HarvestFixtureTest {

	/**
	 * Un jour récolté en kilos et en bottes porte deux quantités, chacune un pavé : l'unité de la semaine sans
	 * intervention, l'autre sur la sienne, que la saisie détaillée reçoit seule, sans `harvestUnit`.
	 */
	public function testUnitOpeners(): void {

		[$eCultivation, $eTaskBunch] = $this->createTwoUnits();

		[$document] = $this->render();

		$openers = $this->getOpeners($document, $eCultivation);

		if($this->assertEquals(2, count($openers), 'le jour en deux unités n\'a pas une quantité par unité') === FALSE) {
			return;
		}

		$byUnit = [];

		foreach($openers as $opener) {
			$byUnit[array_key_first(json_decode($opener->getAttribute('data-keypad-units'), TRUE))] = $opener;
		}

		$this->assertEquals([\series\Task::BUNCH, \series\Task::KG], array_values(array_intersect([\series\Task::BUNCH, \series\Task::KG], array_keys($byUnit))), 'les deux quantités n\'ouvrent pas chacune leur unité');

		$kg = $byUnit[\series\Task::KG] ?? NULL;
		$bunch = $byUnit[\series\Task::BUNCH] ?? NULL;

		$this->assertEquals(['replace', NULL, '2'], [$kg?->getAttribute('post-mode'), $kg?->getAttribute('post-task'), $kg?->getAttribute('data-keypad-replace')], 'les kilos ne remplacent pas la quantité de la semaine sans intervention');
		$this->assertEquals([(string)$eTaskBunch['id'], '5'], [$bunch?->getAttribute('post-task'), $bunch?->getAttribute('data-keypad-replace')], 'les bottes n\'ouvrent pas leur intervention');

		$detail = html_entity_decode($bunch?->getAttribute('data-keypad-detail') ?? '');

		$this->assertTrue(str_contains($detail, 'task='.$eTaskBunch['id']) and str_contains($detail, 'harvestUnit') === FALSE, 'la saisie détaillée des bottes ne vise pas leur seule intervention');

		[$data, , $action] = $this->call('open', $this->getQuery($detail), 'GET');

		if($this->assertTrue($data !== NULL, 'la saisie détaillée des bottes est refusée : '.implode(', ', $this->getFails($action)))) {
			$this->assertEquals([$eTaskBunch['id'], \series\Task::BUNCH], [$data->eTaskChosen['id'] ?? NULL, $data->eCultivation['harvestUnitWeek']], 'la saisie détaillée des bottes ne s\'ouvre pas sur leur intervention');
		}

	}

	/**
	 * Une part garde son couple, sans intervention : sa saisie détaillée le reçoit, et `open` y trouve la part.
	 */
	public function testPartOpener(): void {

		$ePlant = $this->createPlant();
		$eCultivation = $this->createCultivation($this->createSeries('Série en deux variétés'), $ePlant);
		$eVariety = $this->createVariety($ePlant);
		$this->createSlice($eCultivation, $eVariety, 50.0);
		$this->createSlice($eCultivation, $this->createVariety($ePlant), 50.0);
		$this->createTaskHarvest($eCultivation, \Clock::week(), \Clock::date());

		[, , $action] = $this->call('doHarvest', [
			'open' => \Clock::date(),
			'date' => \Clock::date(),
			'cultivation' => $eCultivation['id'],
			'mode' => 'add',
			'harvestMore' => '3',
			'harvestUnit' => \series\Task::KG,
			'variety' => $eVariety['id'],
			'harvestSize' => '',
			'keypad' => '1',
		], 'POST');

		if($this->assertEquals([], $this->getFails($action), 'la récolte de la variété est refusée') === FALSE) {
			return;
		}

		[$document, $data] = $this->render();

		$key = array_key_first($data->cCultivation[$eCultivation['id']]['harvestedParts'] ?? []);

		if($this->assertDecorPresent($key !== NULL, 'la part de la variété') === FALSE) {
			return;
		}

		$opener = $this->getOpeners($document, $eCultivation, $key)[0] ?? NULL;

		$this->assertEquals([(string)$eVariety['id'], NULL, '3'], [$opener?->getAttribute('post-variety'), $opener?->getAttribute('post-task'), $opener?->getAttribute('data-keypad-replace')], 'la part ne remplace pas sur son couple, sans intervention');

		$detail = html_entity_decode($opener?->getAttribute('data-keypad-detail') ?? '');

		$this->assertFalse(str_contains($detail, 'task='), 'la saisie détaillée de la part nomme une intervention');

		[$data, , $action] = $this->call('open', $this->getQuery($detail), 'GET');

		if($this->assertTrue($data !== NULL, 'la saisie détaillée de la part est refusée : '.implode(', ', $this->getFails($action)))) {
			$this->assertEquals($eVariety['id'], $data->part['eVariety']['id'] ?? NULL, 'la saisie détaillée ne s\'ouvre pas sur la part');
		}

	}

	/**
	 * La feuille du jour de l'écran par espèce ouvre chaque unité sur son intervention, comme la ligne.
	 */
	public function testDaySheet(): void {

		[$eCultivation, $eTaskBunch] = $this->createTwoUnits();

		$action = $this->executePage('planning/harvestWeek:day', [
			'id' => $this->eStructure['id'],
			'week' => \Clock::week(),
			'open' => \Clock::date(),
			'plant' => $eCultivation['plant']['id'],
		], 'GET');

		if($this->assertTrue($action instanceof \ViewAction, 'la feuille du jour n\'est pas rendue') === FALSE) {
			return;
		}

		[$data] = $this->runView('day', $action);

		$html = new HarvestPlantUi()->getDaySheet($data->eStructure, $data->week, $data->days, $data->date, $data->ePlant, $data->rows, $data->cCultivationAssociate);
		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);

		$tasks = [];

		foreach($document->querySelectorAll('.planning-harvest-day-entry[data-keypad-replace]') as $entry) {
			$tasks[array_key_first(json_decode($entry->getAttribute('data-keypad-units'), TRUE))] = $entry->getAttribute('post-task');
			$this->assertEquals('PlanningHarvestDay.open(this)', $entry->getAttribute('onclick'), 'une récolte de la feuille du jour n\'ouvre pas le pavé à sa place');
		}

		ksort($tasks);

		$this->assertEquals([\series\Task::BUNCH => (string)$eTaskBunch['id'], \series\Task::KG => NULL], $tasks, 'la feuille du jour n\'ouvre pas chaque unité sur son intervention');

	}

	/**
	 * Une espèce qui se pèse à la caisse remplace ses kilos avec ses caisses au bouton, et ouvre sur les kilos.
	 */
	public function testCrate(): void {

		[$eCultivation] = $this->createTwoUnits();

		\plant\Plant::model()->update($eCultivation['plant'], ['crateWeight' => 12.0]);

		[$document] = $this->render();

		foreach($this->getOpeners($document, $eCultivation) as $opener) {

			$unit = array_key_first(json_decode($opener->getAttribute('data-keypad-units'), TRUE));

			$this->assertEquals($unit === \series\Task::KG, $opener->hasAttribute('data-keypad-crate'), 'les caisses ne suivent pas les seuls kilos ('.$unit.')');

		}

	}

	/**
	 * OK avant la saisie détaillée ne poste rien ; le pli « Plus de détails » fermé ne poste pas ses champs, ouvert il les
	 * poste ; Mon temps part une seule fois, sur la ligne de la personne connectée ;
	 * Récolté vidé déclenche la suppression, ou remet à zéro une unité qui n'en a pas, et vide en caisses ne fait rien ;
	 * Mon temps inchangé ne se poste pas.
	 */
	public function testKeypad(): void {

		[$results, $output] = $this->runKeypad();

		if($this->assertTrue(is_array($results), 'le pavé ne se joue pas : '.$output) === FALSE) {
			return;
		}

		$this->assertEquals(0, $results['loading'], 'OK avant la saisie détaillée poste le formulaire');
		$this->assertEquals([1, '0'], $results['emptyHidden'], 'Récolté vidé sans suppression proposée ne remet pas son unité à zéro');
		$this->assertEquals([0, 1], $results['emptyDelete'], 'Récolté vidé ne déclenche pas la suppression');
		$this->assertEquals([0, 0], $results['emptyCrate'], 'Récolté vide en caisses supprime ou écrit le jour');
		$this->assertEquals([1, TRUE, FALSE], $results['kept'], 'Mon temps inchangé part avec le formulaire, ou reste éteint après');
		$this->assertEquals([1, FALSE], $results['changed'], 'Mon temps changé ne part pas');
		$this->assertEquals([1, TRUE, TRUE, FALSE, TRUE], $results['foldClosed'], 'le pli fermé poste ses champs, ou ne rallume pas après l\'envoi les seuls qu\'il a éteints');
		$this->assertEquals([1, FALSE, TRUE], $results['foldOpen'], 'le pli ouvert ne poste pas ses champs');
		$this->assertEquals(['time[1]=0.25'], $results['timeOnce'], 'Mon temps part deux fois, ou pas sur la ligne de la personne connectée');

	}

	/**
	 * Le pavé sur une feuille simulée : chaque sélecteur que la classe lit répond par un nœud de `state`.
	 */
	private function runKeypad(): array {

		$source = file_get_contents(LIME_DIRECTORY.'/production/planning/static/js/harvestKeypad.js');

		$start = strpos($source, 'class PlanningHarvestKeypad extends MainKeypad {');
		$end = strpos($source, "\n}\n", $start);

		$class = substr($source, $start, $end - $start + 2);

		$script = '
			const vm = require("vm");

			const node = (properties = {}) => Object.assign({
				dataset: {},
				hidden: false,
				disabled: false,
				value: "",
				name: "",
				clicks: 0,
				click() { this.clicks++; },
				classList: {toggle() {}},
				toggleAttribute() {}
			}, properties);

			const build = (state) => {

				const form = node();
				// Sans saisie détaillée, le conteneur reste vide (`getDetail()`)
				const zone = node({childElementCount: state.hidden ? 0 : 1});
				const online = state.online ? node({value: "", name: "time[1]", disabled: true}) : null;
				const time = node({value: state.time, name: state.online ? "" : "time"});
				const number = node({value: state.number});
				const timeField = node({dataset: {keypadTimeAsked: ""}});
				const durations = state.durations.map(value => node({time: value}));
				const foldInputs = state.inputs.map(disabled => node({disabled}));
				const remove = state.delete ? node() : null;
				const crate = node({disabled: state.crate !== true});

				form.submits = 0;
				form.timeDisabledAtSubmit = null;
				form.foldAtSubmit = null;
				form.postedTime = null;
				form.requestSubmit = () => {
					form.submits++;
					form.timeDisabledAtSubmit = time.disabled;
					form.foldAtSubmit = foldInputs.map(input => input.disabled);
					// Les champs de temps qui partent : un nom et pas éteints
					form.postedTime = [time, online].filter(field => field !== null && field.name !== "" && field.disabled === false).map(field => field.name + "=" + field.value);
				};

				if(state.more) {
					form.dataset.keypadMoreOpen = "";
				}

				if(state.loading) {
					form.dataset.keypadLoading = "";
				}

				const sheet = node();

				sheet.qs = (selector) => ({
					"form": form,
					"[data-keypad-detail]": zone,
					"[data-keypad-detail] [data-planning-harvest-online] input[name^=\"time[\"]": online,
					"[data-keypad-time-asked]": timeField,
					"[data-keypad-time]": time,
					"[data-keypad-number]": number,
					"[data-keypad-crate-value]": crate
				})[selector] ?? null;

				form.qs = (selector) => ({
					"[data-keypad-number]": number,
					"[data-keypad-time]:enabled": time.disabled ? null : time,
					"[data-keypad-time]": time,
					"[data-keypad-detail] [data-keypad-delete]": remove
				})[selector] ?? null;

				form.qsa = (selector, callback) => {
					if(selector === "[data-keypad-detail] .planning-harvest-time" && zone.childElementCount > 0) {
						durations.forEach(callback);
					}
				};

				// Les champs du pli « Plus de détails », que `foldOff()` éteint le temps de l\'envoi
				sheet.qsa = (selector) => (selector === "[data-keypad-detail] [data-keypad-more] > .util-fold-content :is(input, select, textarea):enabled") ?
					foldInputs.filter(input => input.disabled === false) :
					[];

				return {sheet, form, time, number, remove, foldInputs, online};

			};

			const context = vm.createContext({
				MainKeypad: class {},
				PlanningHarvestTime: {get: wrapper => wrapper.time},
				PlanningHarvestStock: {reload() {}},
				PlanningTaskBatchHarvest: {update() {}},
				Number, String, parseInt, parseFloat, Math
			});

			vm.runInContext('.json_encode($class).' + "\nthis.Keypad = PlanningHarvestKeypad;", context);

			const Keypad = context.Keypad;

			const play = (state, prefill = null, replace = true) => {
				const built = build(state);
				Keypad.sheet = built.sheet;
				Keypad.opener = node({dataset: replace ? {keypadReplace: "2"} : {}});
				Keypad.timePrefill = prefill;
				Keypad.validate();
				return built;
			};

			const results = {};

			results.loading = play({loading: true, hidden: true, number: "3", time: "", durations: [], inputs: [], delete: true}).form.submits;

			let built = play({hidden: true, number: "", time: "", durations: [1], inputs: [], delete: false});
			results.emptyHidden = [built.form.submits, built.number.value];

			built = play({hidden: true, number: "", time: "", durations: [], inputs: [], delete: true});
			results.emptyDelete = [built.form.submits, built.remove.clicks];

			built = play({hidden: true, number: "", time: "", durations: [], inputs: [], delete: true, crate: true});
			results.emptyCrate = [built.form.submits, built.remove.clicks];

			built = play({hidden: true, number: "3", time: "30", durations: [], inputs: [], delete: true}, "30");
			results.kept = [built.form.submits, built.form.timeDisabledAtSubmit, built.time.disabled];

			built = play({hidden: true, number: "3", time: "45", durations: [], inputs: [], delete: true}, "30");
			results.changed = [built.form.submits, built.form.timeDisabledAtSubmit];

			built = play({hidden: false, number: "3", time: "", durations: [], inputs: [false, true], delete: false}, null, false);
			results.foldClosed = [built.form.submits, ...built.form.foldAtSubmit, ...built.foldInputs.map(input => input.disabled)];

			built = play({hidden: false, more: true, number: "3", time: "", durations: [], inputs: [false, true], delete: false}, null, false);
			results.foldOpen = [built.form.submits, ...built.form.foldAtSubmit];

			built = play({hidden: false, online: true, number: "3", time: "15", durations: [], inputs: [], delete: false}, null, false);
			results.timeOnce = built.form.postedTime;

			process.stdout.write(JSON.stringify(results));
		';

		return $this->runNode($script);

	}

	/**
	 * Une culture récoltée aujourd'hui en kilos, sur la récolte de la semaine, et en bottes, sur une autre.
	 */
	private function createTwoUnits(): array {

		$eCultivation = $this->createCultivation($this->createSeries('Série en deux unités'));

		$eTaskKg = $this->createTaskHarvest($eCultivation, \Clock::week(), \Clock::date());
		$this->createHarvest($eTaskKg, 2.0, \Clock::date());

		$eTaskBunch = new \series\Task([
			'structure' => $this->eStructure,
			'series' => $eCultivation['series'],
			'cultivation' => $eCultivation,
			'plant' => $eCultivation['plant'],
			'action' => $this->getAction(ACTION_RECOLTE),
			'category' => $this->getCategoryCulture(),
			'status' => \series\Task::DONE,
			'doneWeek' => \Clock::week(),
			'doneDate' => \Clock::date(),
			'harvest' => NULL,
			'harvestUnit' => \series\Task::BUNCH,
			'repeatMaster' => new \series\Repeat(),
		]);

		// Sans build() : le décor veut une récolte faite dans une autre unité, que l'écran n'éprouve qu'à la lecture
		\series\TaskLib::create($eTaskBunch);
		$this->createHarvest($eTaskBunch, 5.0, \Clock::date());

		return [$eCultivation, $eTaskBunch];

	}

	/**
	 * Les quantités du jour qui ouvrent le pavé en remplacement, sur la ligne de la culture ou d'une de ses parts.
	 */
	private function getOpeners(\Dom\HTMLDocument $document, \series\Cultivation $eCultivation, ?string $key = NULL): array {

		$row = $document->getElementById('planning-harvest-'.$eCultivation['id'].(($key === NULL) ? '' : '-'.$key));

		$openers = [];

		foreach($row?->querySelectorAll('[data-keypad-replace][post-date="'.\Clock::date().'"]') ?? [] as $opener) {
			// Une part est un rang dans le rang de sa culture : la culture ne compte que les siens
			if($key !== NULL or $opener->closest('.planning-harvest-row-sub') === NULL) {
				$openers[] = $opener;
			}
		}

		return $openers;

	}

	/** Les arguments d'une adresse de `harvestWeek:open`, sans ce que `call()` pose lui-même. */
	private function getQuery(string $url): array {

		parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

		unset($query['id'], $query['week']);

		return $query;

	}

}
?>
