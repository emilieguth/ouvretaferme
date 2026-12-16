<?php
namespace planning;

class DashboardUi {

	public function getTitle(string $name): string {

		return match($name) {
			'planning-harvest' => s("Récoltes de la semaine"),
			'planning-bilan' => s("Récoltes de l'année"),
			'planning-reminder' => s("Pense-bête"),
			'planning-sales' => s("Ventes à venir et récoltes")
		};

	}

	/** Les mots du pied de carte, dont l'adresse vient de `DashboardLib::getUrl()`. */
	public function getUrlLabel(string $name): string {

		return match($name) {
			'planning-harvest' => s("Voir les récoltes"),
			// Les mots suivent l'adresse de `DashboardLib::getUrl()`, qui ne mène à l'analyse qu'avec son droit.
			'planning-bilan' => \structure\Structure::getConnected()->canAnalyzeProduction() ? s("Analyser les récoltes") : s("Voir les récoltes"),
			'planning-reminder' => s("Voir le pense-bête"),
			'planning-sales' => s("Voir les ventes")
		};

	}

	public function render(string $name, \structure\Structure $eStructure, array $values): string {

		return match($name) {
			'planning-harvest' => $this->getHarvest($eStructure, $values),
			'planning-bilan' => $this->getBilan($values),
			'planning-reminder' => $this->getReminders($eStructure, $values),
			'planning-sales' => $this->getSales($eStructure, $values),
			'planning-shortcut' => s("Planning")
		};

	}

	/**
	 * Les rangs du pense-bête de la Semaine (`ReminderUi::getBlock()`) : la feuille, sa punaise, son titre
	 * et son pied sont au socle, que la déclaration du bloc fait poser (`shape`). Une rangée par rappel à
	 * faire, puis la rangée qui en ajoute un.
	 *
	 * Les gestes vont au droit de la Semaine, celui d'écrire une intervention : le planning limité lit la
	 * liste sans case ni ligne d'ajout.
	 */
	private function getReminders(\structure\Structure $eStructure, array $values): string {

		\Asset::css('planning', 'planning.css');

		$h = '<div id="dashboard-reminders">';

			$h .= $this->getReminderRows($eStructure, $values['reminders']);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les rangs de la note, que la réponse d'un changement de jour redessine ensemble (`planning/dashboard`).
	 * Sans rappel, la ligne d'ajout vient sous le titre sans la marge ni les filets qui séparent les rangs
	 * de ce qui les précède : seule, elle n'a rien à séparer (L152).
	 */
	public function getReminderRows(\structure\Structure $eStructure, array $reminders): string {

		$canWrite = $eStructure->canPlanning();

		$rows = '';

		foreach($reminders as $reminder) {
			$rows .= $this->getReminderRow($eStructure, $reminder, $canWrite);
		}

		if($canWrite) {
			$rows .= $this->getReminderAdd($eStructure);
		}

		return \main\DesignUi::getRows($rows, ($reminders === []) ? 'flush' : '', attributes: ['id' => self::getReminderRowsId()]);

	}

	/** La rangée d'un rappel, que la réponse d'un geste pose ou redessine seule (`planning/dashboard`). */
	public function getReminder(\structure\Structure $eStructure, array $reminder): string {

		return $this->getReminderRow($eStructure, $reminder, $eStructure->canPlanning());

	}

	/**
	 * Le texte à gauche et à droite ce que la Semaine écrit dans sa pastille (`ReminderUi::getReminder()`) :
	 * le jour daté ou la semaine d'un rappel resté, le jour d'un rappel de la semaine qui en a un. Pour qui écrit, la
	 * case coche et le texte se corrige sur place.
	 *
	 * Un rappel coché aujourd'hui reste jusqu'au soir, barré comme à la Semaine, sans son jour, qui n'a plus
	 * rien à rappeler. Sa case le décoche, et son texte ne s'ouvre plus : on corrige ce qui reste à faire.
	 */
	private function getReminderRow(\structure\Structure $eStructure, array $reminder, bool $canWrite): string {

		if($reminder['before']) {
			$badge = '<span class="badge badge-outline">'.ReminderUi::getBefore($reminder['week'], $reminder['date']).'</span>';
		} else if($reminder['done'] === FALSE and $reminder['date'] !== NULL) {
			$badge = '<span class="badge badge-outline">'.\util\DateUi::getDayNameShort((int)date('N', strtotime($reminder['date']))).'</span>';
		} else {
			$badge = '';
		}

		$label = '<span class="planning-reminder-label">'.encode($reminder['text']).'</span>';

		if($canWrite) {
			$cells = '<div class="util-tick-line">';
				$cells .= '<a data-ajax="/planning/dashboard:'.($reminder['done'] ? 'doReminderUncheck' : 'doReminderCheck').'" post-id="'.$eStructure['id'].'" post-reminder="'.$reminder['id'].'" class="util-tick">'.\Asset::icon($reminder['done'] ? 'check-circle' : 'circle').'</a>';
				$cells .= '<div>'.($reminder['done'] ? $label : $this->getReminderEdit($eStructure, $reminder)).'</div>';
			$cells .= '</div>';
		} else {
			$cells = '<div>'.$label.'</div>';
		}
		$cells .= '<div>'.$badge.'</div>';

		return \main\DesignUi::getRow('div', $cells, $reminder['done'] ? 'planning-reminder-done' : '', ['id' => self::getReminderId($reminder['id'])]);

	}

	/**
	 * Le texte qui devient champ sur place, avec dessous « Quand » et « Effacer » : la saisie d'une ligne
	 * de la Semaine (`ReminderUi::getEdit()`), postée aux routes de l'accueil. La semaine et le jour voyagent
	 * en champs cachés avec le texte, `doReminderUpdate` construisant les trois : un jour absent du
	 * formulaire s'y lirait comme un jour retiré.
	 */
	private function getReminderEdit(\structure\Structure $eStructure, array $reminder): string {

		$form = new \util\FormUi();

		$eReminder = new Reminder([
			'id' => $reminder['id'],
			'text' => $reminder['text'],
			'week' => $reminder['week'],
			'date' => $reminder['date'],
			'status' => $reminder['status'],
			'weeks' => $reminder['weeks'],
			'days' => $reminder['days']
		]);

		$id = 'dashboard-reminder-edit-'.$reminder['id'];

		$hidden = [
			'id' => $eStructure['id'],
			'reminder' => $reminder['id']
		];

		$field = '<div data-wrapper="text">'.$form->dynamicField($eReminder, 'text').'</div>';
		$field .= $form->hidden('when', $reminder['week']);
		$field .= $form->hidden('date', $reminder['date']);

		$h = \main\QuickInlineUi::get($id, \main\QuickInlineUi::open(encode($reminder['text'])), '/planning/dashboard:doReminderUpdate', $hidden, $field, submitOnBlur: TRUE);

		$linked = new ReminderUi()->getWhen($eStructure, $eReminder);
		$linked .= '<a data-ajax="/planning/dashboard:doReminderDelete" post-id="'.$eStructure['id'].'" post-reminder="'.$reminder['id'].'" data-confirm="'.s("Effacer ce rappel ?").'">'.s("Effacer").'</a>';

		$h .= \main\QuickInlineUi::linked($id, $linked, 'div', 'planning-reminder-edit');

		return $h;

	}

	/**
	 * La dernière rangée, qui ajoute un rappel à la semaine en cours : visible au repos, elle devient
	 * champ sur place comme le texte d'un rappel. Sortir du champ enregistre ce qui y est tapé, comme pour une
	 * correction : un texte tapé ne se perd pas, et un champ resté vide se referme sans rien envoyer.
	 * La Semaine ouvre un panneau pour le même geste (`ReminderUi::create()`), parce qu'elle y choisit
	 * aussi la semaine et le jour : ici le rappel naît sans jour dans la semaine en cours, et l'une et l'autre
	 * se posent en le corrigeant.
	 */
	public function getReminderAdd(\structure\Structure $eStructure): string {

		$form = new \util\FormUi();

		$field = '<div data-wrapper="text">';
			$field .= $form->dynamicField(new Reminder(['text' => NULL]), 'text', function(\PropertyDescriber $d) {
				$d->placeholder = s("À ne pas oublier cette semaine");
			});
		$field .= '</div>';

		$cells = \main\QuickInlineUi::get(
			'dashboard-reminder-create',
			\main\QuickInlineUi::action(\Asset::icon('plus-circle').' '.s("Ajouter un rappel")),
			'/planning/dashboard:doReminderCreate',
			['id' => $eStructure['id']],
			$field,
			submitOnBlur: TRUE
		);

		return \main\DesignUi::getRow('div', $cells, attributes: ['id' => self::getReminderAddId()]);

	}

	public static function getReminderId(int $reminder): string {
		return 'dashboard-reminder-'.$reminder;
	}

	public static function getReminderRowsId(): string {
		return 'dashboard-reminder-rows';
	}

	public static function getReminderAddId(): string {
		return 'dashboard-reminder-add';
	}

	/**
	 * Le total de la semaine en grand, une colonne par unité et jamais ajoutées (`getFigures()`), puis
	 * une rangée par espèce et par unité, avec le jour quand l'espèce n'a été récoltée qu'un jour. Le
	 * chiffre se suffit, sans libellé dessous (L147). Quand rien n'est saisi, le nombre de lignes de l'écran
	 * des récoltes devient le chiffre de la cellule, une ligne par culture : l'écran liste aussi des cultures
	 * récoltées la semaine d'avant, donc le libellé ne dit pas qu'elles sont à récolter (L152).
	 */
	private function getHarvest(\structure\Structure $eStructure, array $values): string {

		if($values['main'] === NULL) {

			if($values['listed'] > 0) {
				return \dashboard\DashboardUi::getValue(\util\TextUi::number($values['listed']).' <small>'.p("culture cette semaine", "cultures cette semaine", $values['listed']).'</small>');
			}

			return \main\DesignUi::getEmpty(s("Aucune récolte saisie cette semaine."));

		}

		$h = $this->getFigures($values['totals'], $values['main']);

		$rows = '';

		foreach($values['plants'] as $plant) {

			$name = encode($plant['plant']['name']);
			if($plant['date'] !== NULL) {
				$name .= ' <span class="util-annotation">'.mb_strtolower(\util\DateUi::getDayName((int)date('N', strtotime($plant['date'])))).'</span>';
			}

			$cells = \main\DesignUi::getVignette('div', \plant\PlantUi::getVignette(new \plant\Plant($plant['plant']), '1.5rem'), '<span>'.$name.'</span>');

			$cells .= '<div><b>'.$this->getQuantity($plant['quantity'], $plant['unit']).'</b></div>';

			$rows .= \main\DesignUi::getRow('div', $cells);

		}

		if($values['hidden'] > 0) {
			$rows .= \dashboard\DashboardUi::getOthers($eStructure, 'planning-harvest', p("{value} autre récolte", "{value} autres récoltes", $values['hidden']));
		}

		$h .= \main\DesignUi::getRows($rows);

		return $h;

	}

	/**
	 * Le nombre d'espèces à livrer, puis une rangée par espèce : sa vignette, son nom et ce qui en a été
	 * récolté cette semaine à gauche, ce qui est à livrer et le stock à droite. Les mots sont ceux de
	 * l'écran Récoltes, et rien ne rapproche les deux côtés : une vente se compte dans l'unité du produit,
	 * une récolte dans celle de la série, et aucune règle ne passe de l'une à l'autre.
	 *
	 * Une espèce sans récolte cette semaine n'a pas de seconde ligne : « Récoltes de la semaine », sa
	 * voisine dans la bande, dit déjà ce qui n'a pas été récolté.
	 *
	 * Pour un membre, qui seul a une préférence à écrire, la fenêtre se choisit par un jeton posé dans la
	 * phrase, à la place de la période qu'elle écrit. Une fenêtre sans rien à livrer le dit, et garde le
	 * jeton pour en choisir une autre.
	 */
	private function getSales(\structure\Structure $eStructure, array $values): string {

		$plants = count($values['plants']) + $values['hidden'];
		$period = $this->getSalesPeriod($eStructure, $values);

		\Asset::css('planning', 'planning.css');

		$h = '<div class="planning-dashboard-sales">';

			if($plants === 0) {
				return $h.\main\DesignUi::getEmpty(s("Rien à livrer {value}.", $period)).'</div>';
			}

			$h .= \dashboard\DashboardUi::getValue((string)$plants, p("espèce à livrer {value}", "espèces à livrer {value}", $plants, ['value' => $period]));

			$rows = '';

			foreach($values['plants'] as $plant) {

				$name = '<b>'.encode($plant['plant']['name']).'</b>';
				if($plant['harvested'] !== []) {
					$name .= '<br/><span class="color-muted">'.s("{value} récoltés cette semaine", implode(', ', array_map(fn(string $unit, float $quantity) => $this->getQuantity($quantity, $unit), array_keys($plant['harvested']), $plant['harvested']))).'</span>';
				}

				$cells = \main\DesignUi::getVignette('div', \plant\PlantUi::getVignette(new \plant\Plant($plant['plant']), '1.5rem'), '<span>'.$name.'</span>');

				$cells .= '<div>';
					$cells .= s("{value} à livrer", ['value' => '<b>'.$this->getUnitValues($plant['sold']).'</b>']);
					if($plant['stock'] !== []) {
						$cells .= '<br/><span class="color-muted">'.s("{value} en stock", $this->getUnitValues($plant['stock'])).'</span>';
					}
				$cells .= '</div>';

				$rows .= \main\DesignUi::getRow('div', $cells);

			}

			if($values['hidden'] > 0) {
				$rows .= \dashboard\DashboardUi::getOthers($eStructure, 'planning-sales', p("{value} autre espèce", "{value} autres espèces", $values['hidden']));
			}

			$h .= \main\DesignUi::getRows($rows);

		$h .= '</div>';

		return $h;

	}

	/**
	 * La période de la phrase, « aujourd'hui » ou « d'ici » son dernier jour. Le jeton d'un membre porte
	 * le libellé du planning, qui compte des jours, suivi du dernier jour derrière un point médian : la
	 * date est ce que le jeton règle, elle ne se lit pas hors de lui (retours du 01/11/2026).
	 */
	private function getSalesPeriod(\structure\Structure $eStructure, array $values): string {

		if($values['choose'] === FALSE) {
			return ($values['days'] === 0) ? s("aujourd'hui") : s("d'ici {value}", $this->getSalesEnd($values['end']));
		}

		$label = mb_strtolower(TaskWeekUi::getSalesDaysLabel($values['days']));

		if($values['days'] > 0) {
			$label = s("{days} · {end}", ['days' => $label, 'end' => $this->getSalesEnd($values['end'])]);
		}

		$chip = \main\DesignUi::getChipDropdown($label, $this->getSalesDays($eStructure, $values['days']), TRUE, state: 'is-inline');

		return ($values['days'] === 0) ? $chip : s("d'ici {value}", $chip);

	}

	/** Le jour et sa date ne se séparent pas d'une ligne à l'autre : coupés, ils ne se lisent plus comme une date. */
	private function getSalesEnd(string $date): string {
		return mb_strtolower(\util\DateUi::getDayName((int)date('N', strtotime($date)))).'&nbsp;'.\util\DateUi::numeric($date, \util\DateUi::DAY_MONTH);
	}

	/**
	 * Les fenêtres du planning, sous ses libellés : le choix est la même préférence que celle de l'écran
	 * Récoltes, et s'y retrouve.
	 */
	private function getSalesDays(\structure\Structure $eStructure, int $days): array {

		return array_map(fn(int $salesDays) => [
			'/planning/dashboard:doSalesDays',
			TaskWeekUi::getSalesDaysLabel($salesDays),
			$salesDays === $days,
			['id' => $eStructure['id'], 'viewPlanningSalesDays' => $salesDays]
		], PlanningSetting::SALES_DAYS);

	}

	/**
	 * Le chiffre de l'année en grand, une colonne par unité (`getFigures()`, L147), l'écart à la même
	 * période de l'an passé, qui ne compare que l'unité principale et se lit donc sous sa colonne, ses
	 * mois en barres, le mois en cours au bout, puis les premières espèces de l'année derrière leur
	 * vignette, chacune dans son unité (L71, piste C arbitrée le 2026-10-19, et L126 pour l'année).
	 */
	private function getBilan(array $values): string {

		$ui = new \dashboard\DashboardUi();

		$h = $this->getFigures($values['totals'], $values['main']);

		$h .= $ui->getComparison($values['variation'], s("sur la même période de {year}", ['year' => $values['year'] - 1]));

		$h .= $ui->getChart(
			$values['bars'],
			array_map(fn(int $month): string => mb_strtoupper(mb_substr(\util\DateUi::getMonthName($month), 0, 1)), $values['months']),
			fn(float $max) => $this->getQuantity($max, $values['main'])
		);

		if($values['plants'] !== []) {

			$h .= '<div class="util-vignettes mt-1">';

				foreach($values['plants'] as $plant) {

					$h .= \main\DesignUi::getVignette('span', \plant\PlantUi::getVignette(new \plant\Plant($plant['plant']), '1.5rem'), '<span>'.encode($plant['plant']['name']).' <b>'.$this->getQuantity($plant['quantity'], $plant['unit']).'</b></span>');

				}

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Un chiffre par unité, côte à côte et à la même taille, l'unité principale en premier : des kilos,
	 * des pièces et des bottes ne s'additionnent pas, et aucun n'est le détail d'un autre (L147).
	 */
	private function getFigures(array $totals, string $main): string {

		$h = '<div class="dashboard-univers-pair">';

			foreach([$main => $totals[$main]] + $totals as $unit => $total) {
				$h .= \dashboard\DashboardUi::getValue($this->getQuantity($total, $unit, fn(string $unit) => '<small>'.$unit.'</small>'));
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une quantité à la virgule, l'unité en forme courte comme sur l'écran des récoltes, l'espace qui
	 * les sépare insécable comme dans `UnitUi::getValue()`, qui n'applique son `callback` qu'aux unités
	 * de récolte.
	 *
	 * Les décimales se perdent avec la taille (retours du 01/11/2026) : aucune à partir de 100, une à
	 * partir de 10, deux en dessous. Sur « 11 640,5 kg », la décimale ne se lit pas, et elle compte
	 * encore sur « 0,25 kg ».
	 */
	private function getQuantity(float $value, string|\product\Unit|null $unit, ?\Closure $wrap = NULL): string {

		$number = \util\TextUi::number(round($value, self::getPrecision($value)), NULL);

		if($unit === NULL or ($unit instanceof \product\Unit and $unit->empty())) {
			return $number;
		}

		$label = \product\UnitUi::getSingular($unit, short: TRUE);

		return $number."\u{00A0}".(($wrap === NULL) ? $label : $wrap($label));

	}

	private static function getPrecision(float $value): int {

		if(abs($value) >= 100) {
			return 0;
		} else if(abs($value) >= 10) {
			return 1;
		} else {
			return 2;
		}

	}

	/** Une valeur par unité de produit, l'unité refaite depuis le tableau que le cache a gardé. */
	private function getUnitValues(array $entries): string {

		return implode(', ', array_map(
			fn(array $entry) => $this->getQuantity($entry['value'], ($entry['unit'] === NULL) ? NULL : new \product\Unit($entry['unit'])),
			$entries
		));

	}

}
?>
