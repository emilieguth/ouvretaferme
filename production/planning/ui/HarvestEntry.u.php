<?php
namespace planning;

/**
 * La saisie détaillée du pavé de l'écran Récoltes (`HarvestKeypadUi`), ouvert aussi hors d'une ligne pour une culture
 * que la liste ne montre pas (`HarvestKeypadUi::getOpenerFor()`) : ce que le pavé ne saisit pas, qu'il poste avec
 * sa quantité sur `doHarvest`, dont la réponse remplace les lignes touchées.
 *
 * Une saisie vise un couple variété · calibre. Ouverte depuis une part (`$part`, `HarvestWeekLib::getPart()`), elle
 * porte son couple, que le pavé poste. Ouverte depuis la culture en ajout, elle le fait choisir quand la culture en
 * propose un (`getChoiceGroups()`) : « Toutes » les variétés et « Non spécifié » pour le calibre par défaut, la même
 * saisie qu'avant pour qui ne ventile pas.
 *
 * Toute quantité se saisit dans un champ `float` (`FormUi::number()`, par le describer de
 * `\series\Task`) : le navigateur y lit la virgule française et poste un point. Le temps passe par le
 * champ par pas commun au planning, ouvert dès l'ouverture sous chaque personne (`getTimeWindow()`), et dans le pavé
 * par la case de chacune (`getKeypadTimeWindow()`).
 */
class HarvestEntryUi {

	public function __construct() {

		\Asset::css('planning', 'planning.css');
		\Asset::css('series', 'task.css');
		\Asset::js('planning', 'planning.js');

	}

	/**
	 * La saisie détaillée du pavé (`HarvestKeypadUi`), sous les cases à la place du tiroir, retiré le 2026-12-08 : ce que
	 * le tiroir saisissait et que le pavé ne saisit pas, sans la quantité ni l'envoi, que le pavé porte. D'abord le temps
	 * de chaque personne (`getDrawerTime()`), où la case Temps du pavé tient la ligne de la personne connectée (retour 44).
	 * Puis, dans le pli « Plus de détails » (`getKeypadMore()`) : en ajout, la variété et le calibre d'une culture sans
	 * part, et les unités de chaque couple (`getChoiceGroups()`) ; en remplacement, les autres unités récoltées ce
	 * jour-là (`$others`, `getOthers()`) ; « Ajouter à un stock » et les méthodes de travail en ajout. Les
	 * caisses sont au « + » (`HarvestKeypadUi::getOpener()`), et le poids d'une caisse dans une case du pavé (décidé
	 * le 2026-12-08).
	 *
	 * Le pavé la charge à l'ouverture (`PlanningHarvestKeypad.load()`). En remplacement, chaque personne y
	 * porte son temps du jour, que remplace sa durée, le temps que la saisie ne remplace pas se lit sous elles
	 * (`$timeKept`), et la suppression du jour s'y prépare (`$deletable`, `getKeypadDelete()`), que Récolté vidé
	 * puis OK déclenche.
	 */
	public function getKeypadDetail(\structure\Structure $eStructure, \series\Cultivation $eCultivation, string $date, array $days, array $part, array $units, \Collection $cUserTime, \series\Task $eTaskStock, \series\Task $eTaskMethods, string $mode = 'add', string $week = '', \series\Task $eTaskChosen = new \series\Task(), float $timeKept = 0.0, array $others = [], bool $deletable = FALSE): string {

		$form = new \util\FormUi(['columns' => 1]);

		$h = $this->getKeypadTime($form, $eStructure, $date, $days, $cUserTime, $mode, $timeKept);

		$more = '';

		if($mode === 'add') {

			if($part === []) {
				$more .= $this->getChoiceGroups($form, $eCultivation, $units, $date);
			}

		} else if($others !== []) {
			$more .= $form->group(s("Autres quantités du jour"), $this->getOthers($form, $others), ['for' => FALSE]);
		}

		$more .= $this->getKeypadFields($form, $eTaskStock, $eTaskMethods);

		$h .= self::getKeypadMore($form, $more);

		if($deletable) {
			$h .= $this->getKeypadDelete($eStructure, $week, $eCultivation, $date, $part, $eTaskChosen);
		}

		return $h;

	}

	/**
	 * La saisie détaillée du pavé d'une espèce hors série (`HarvestWeekLib::getOutsideDetail()`) : « Ajouter à un
	 * stock », les méthodes en ajout et le temps de chaque personne. En remplacement, comme celle d'une série
	 * (`getKeypadDetail()`), sur la récolte que la case désigne (`$eTaskChosen`).
	 */
	public function getOutsideKeypadDetail(\structure\Structure $eStructure, string $date, array $days, \Collection $cUserTime, \series\Task $eTaskStock, \series\Task $eTaskMethods, string $mode = 'add', string $week = '', \plant\Plant $ePlant = new \plant\Plant(), \series\Task $eTaskChosen = new \series\Task(), array $quantities = [], float $timeKept = 0.0, bool $deletable = FALSE): string {

		$form = new \util\FormUi(['columns' => 1]);

		$h = $this->getKeypadTime($form, $eStructure, $date, $days, $cUserTime, $mode, $timeKept);
		$h .= self::getKeypadMore($form, $this->getKeypadFields($form, $eTaskStock, $eTaskMethods));

		if($deletable) {
			$h .= $this->getOutsideKeypadDelete($eStructure, $week, $ePlant, $date, $eTaskChosen, $quantities);
		}

		return $h;

	}

	/**
	 * La saisie détaillée du pavé d'une espèce de l'écran par espèce (décidé le 2026-12-08) : « Ajouter à un stock »,
	 * celui de l'espèce sans culture dans l'unité de la saisie, qui reçoit la quantité entière une fois (retour 27), les
	 * méthodes, que la saisie ajoute à chaque récolte qui reçoit une part, et le temps de chaque personne, au seul jour
	 * de la saisie, que `HarvestPlantLib::writeTime()` partage entre ces récoltes. Variété et calibre restent au « + »
	 * d'une série.
	 *
	 * « Séries » suit le temps quand plusieurs séries reçoivent (`$cCultivationReceiving`), toutes cochées : en décocher
	 * réduit la saisie à celles qui restent (retour 87, `HarvestPlantLib::getReceivingKept()`). Chacune se nomme par sa
	 * semaine de départ, à la pastille de la culture (`\sequence\CropUi::start()`), puis son assolement.
	 *
	 * « Répartition » vient ensuite quand plusieurs clés valent (`$distributions`), avec les libellés de « Récolter ».
	 * Aucune n'est cochée : sans choix, l'ajout suit la récolte prévue, comme un « + » sans saisie détaillée.
	 */
	public function getSpeciesKeypadDetail(\structure\Structure $eStructure, string $date, array $days, \Collection $cUserTime, \series\Task $eTaskStock, \series\Task $eTaskMethods, array $distributions, \Collection $cCultivationReceiving = new \Collection()): string {

		$form = new \util\FormUi(['columns' => 1]);

		$h = $this->getKeypadTime($form, $eStructure, $date, $days, $cUserTime);

		$more = '';

		if($cCultivationReceiving->notEmpty()) {

			$cActionMain = \work\WorkSetting::getMainActions($eStructure);
			$uiTaskCard = new TaskCardUi();

			$values = [];

			foreach($cCultivationReceiving as $eCultivation) {

				$places = $uiTaskCard->getPlaces($eCultivation['series']['use'], $eCultivation['series']['cccPlace']);

				$values[$eCultivation['id']] = \sequence\CropUi::start($eCultivation, $cActionMain).($places === '' ? '' : ' <span class="util-annotation">'.$places.'</span>');

			}

			// Toutes décochées, les cases ne posteraient rien, que la route lit comme toutes les séries :
			// `PlanningHarvestKeypad` en garde une cochée au moins
			$more .= $form->group(
				s("Séries"),
				$form->checkboxes('cultivations[]', $values, array_keys($values), ['all' => FALSE, 'data-keypad-cultivations' => '']),
				['data-wrapper' => 'cultivations']
			);

		}

		if($distributions !== []) {
			$more .= $form->group(
				s("Répartition"),
				// Sans valeur vide : rien de coché, la répartition de la ligne s'applique tant qu'aucune clé n'est choisie
				$form->radios('distribution', array_intersect_key(TaskBatchUi::getDistributions(), array_flip($distributions)), NULL, ['required' => TRUE]),
				['data-wrapper' => 'distribution']
			);
		}

		$more .= $this->getKeypadFields($form, $eTaskStock, $eTaskMethods);

		return $h.self::getKeypadMore($form, $more);

	}

	/**
	 * Le temps de chaque personne, en tête de la saisie détaillée, sous la case Mon temps de travail (retour 80) : il se
	 * lit sans rien ouvrir, et la touche de la personne, à côté de Mon temps, lui ajoute une personne (décidé le
	 * 2026-12-12).
	 */
	protected function getKeypadTime(\util\FormUi $form, \structure\Structure $eStructure, string $date, array $days, \Collection $cUserTime, string $mode = 'add', float $timeKept = 0.0): string {

		if($eStructure->hasTime()) {
			return $this->getDrawerTime($form, $date, $days, $cUserTime, $mode, $timeKept);
		} else {
			return '';
		}

	}

	/**
	 * Le reste de la saisie détaillée, sous le temps de chaque personne, dans un pli « Plus de détails » qui ne se
	 * referme plus une fois ouvert (décidé le 2026-12-12, `PlanningHarvestKeypad.more()`). Rien quand il n'y a rien à
	 * ouvrir : la tête ne promet que ce que le pli contient.
	 */
	public static function getKeypadMore(\util\FormUi $form, string $content): string {

		if($content === '') {
			return '';
		}

		// Dans un groupe de formulaire, la tête s'aligne sur les champs et le groupe l'écarte des touches (component.css).
		// Le groupe ne porte le refus d'aucun champ : sans `data-wrapper`, il prendrait celui de la dernière durée construite
		return \main\DesignUi::getFold(
			$form->group(content: \main\DesignUi::getFoldHead(s("Plus de détails"), 'PlanningHarvestKeypad.more()'), attributes: ['data-wrapper' => '']),
			$content,
			attributes: ['data-keypad-more' => '']
		);

	}

	/**
	 * Chaque champ de la saisie détaillée dans un groupe de formulaire, qui l'écarte du suivant comme dans tout
	 * formulaire (décidé le 2026-12-08).
	 */
	protected function getKeypadFields(\util\FormUi $form, \series\Task $eTaskStock, \series\Task $eTaskMethods): string {

		$h = '';

		if($eTaskStock->notEmpty()) {
			$h .= $this->getStock($form, 'planning-harvest-keypad-stock', $eTaskStock);
		}

		if($eTaskMethods->notEmpty() and $eTaskMethods['hasMethods']->notEmpty()) {
			$h .= $form->group(\series\TaskUi::p('methods')->label, '<div data-ref="methods" data-structure="'.$eTaskMethods['structure']['id'].'">'.$form->dynamicField($eTaskMethods, 'methods').'</div>', ['data-wrapper' => 'methods']);
		}

		return $h;

	}

	protected function getQuantities(array $quantities): string {

		return implode(', ', array_map(fn($unit, $quantity) => \product\UnitUi::getValue($quantity, $unit, short: TRUE), array_keys($quantities), $quantities));

	}

	/**
	 * La suppression d'une récolte hors série en remplacement, comme celle d'une série (`getKeypadDelete()`) : elle
	 * poste l'espèce, le jour et la récolte que la case désigne (`harvestWeek:doHarvestDelete`).
	 */
	protected function getOutsideKeypadDelete(\structure\Structure $eStructure, string $week, \plant\Plant $ePlant, string $date, \series\Task $eTaskChosen, array $quantities): string {

		// Deux récoltes hors série peuvent partager un jour : la confirmation nomme ce qui part, pas le jour (07/11).
		$arguments = ['value' => $this->getQuantities($quantities), 'day' => mb_strtolower(TimeDayUi::getPanelDay($date))];

		// Une récolte hors série vit aussi de son seul temps (`HarvestWeekLib::getOutsideEntries()`).
		if($quantities === []) {
			$confirm = s("Supprimer le temps saisi du {day} ?", $arguments);
		} else if($eTaskChosen['spent'] > 0.0) {
			$confirm = s("Supprimer {value} du {day} et le temps saisi ?", $arguments);
		} else {
			$confirm = s("Supprimer {value} du {day} ?", $arguments);
		}

		$attributes = [
			'data-ajax' => '/planning/harvestWeek:doHarvestDelete',
			'post-id' => $eStructure['id'],
			'post-week' => $week,
			'post-plant' => $ePlant['id'],
			'post-outside-task' => $eTaskChosen['id'],
			'post-date' => $date,
			'post-open' => $date,
			'post-origin' => 'list',
			'post-keypad' => 1,
			'data-confirm' => $confirm,
			'data-planning-harvest-stock-copy' => 'true',
			'data-keypad-delete' => '',
		];

		return '<a class="hide" '.attrs($attributes).'></a>';

	}

	/**
	 * La suppression du jour en remplacement, que Récolté vidé puis OK déclenche (`PlanningHarvestKeypad.validate()`,
	 * décidé le 2026-12-08) quand le jour porte une quantité ou un temps à la saisie (`HarvestWeekLib::hasEntry()`) :
	 * un lien caché, qui poste ce qui désigne la case, le jour, le couple d'une part et l'intervention que la case
	 * désigne, et rien de ce que le formulaire porte (`harvestWeek:doHarvestDelete`). Sa confirmation reste.
	 */
	protected function getKeypadDelete(\structure\Structure $eStructure, string $week, \series\Cultivation $eCultivation, string $date, array $part, \series\Task $eTaskChosen): string {

		$attributes = [
			'data-ajax' => '/planning/harvestWeek:doHarvestDelete',
			'post-id' => $eStructure['id'],
			'post-week' => $week,
			'post-cultivation' => $eCultivation['id'],
			'post-date' => $date,
			'post-open' => $date,
			'post-keypad' => 1,
			'data-confirm' => $eStructure->hasTime() ? s("Supprimer la quantité récoltée ce jour et le temps saisi ?") : s("Supprimer la quantité récoltée ce jour ?"),
			'data-planning-harvest-stock-copy' => 'true',
			'data-keypad-delete' => '',
		];

		if($eTaskChosen->notEmpty()) {
			$attributes['post-task'] = $eTaskChosen['id'];
		}

		if($part !== []) {

			// `Element.prototype.post()` (`lime.js`) recompose le nom posté depuis l'attribut, tirets en majuscules :
			// `harvestSize` s'écrit `post-harvest-size`.
			foreach(HarvestWeekUi::getCoupleArguments($part) as $name => $value) {
				$attributes['post-'.strtolower(preg_replace('/[A-Z]/', '-$0', $name))] = $value;
			}

		}

		return '<a class="hide" '.attrs($attributes).'></a>';

	}

	/**
	 * Le temps de la saisie détaillée (R-Retours-0810, 224) : une `util-table`, une ligne par personne, sa case du temps,
	 * sans titre : elles suivent la case Mon temps de travail du pavé (retour 80).
	 * Le temps s'écrit sur le jour du pavé, que `timeDate` poste : celui de sa case, ou celui que choisissent les jours sous
	 * sa tête (`HarvestKeypadUi::getPick()`), le menu du jour sous les personnes, qui le redisait, étant parti (retour 90,
	 * « doublon »). Le refus d'une durée se lit sous la ligne de sa personne. En remplacement, chaque durée part du temps
	 * de sa personne ce jour-là.
	 *
	 * La case d'où s'ouvre le pavé dit le temps de toutes les interventions récoltées ce jour-là, et les
	 * personnes ne portent que celui de l'intervention qu'il écrit : le reste (`$timeKept`) se lit sous
	 * elles (`getTimeKept()`), avec son jour.
	 *
	 * Il se pose en groupe de formulaire, comme les autres champs de la saisie détaillée du pavé (décidé le 2026-12-08),
	 * et le groupe porte le refus.
	 */
	protected function getDrawerTime(\util\FormUi $form, string $date, array $days, \Collection $cUserTime, string $mode, float $timeKept): string {

		$replace = ($mode === 'replace');

		$h = '<div class="form-group planning-harvest-entry-time" data-wrapper="timeDate time">';

			$h .= $form->hidden('timeDate', $date);

			$h .= $this->getPeople($form, $cUserTime, $replace, $date, keypad: TRUE);

			$h .= $this->getTimeKept($date, $days[$date], $timeKept);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le temps que le jour compte et que la saisie ne remplace pas (`HarvestWeekLib::getTimeKept()`), dit sous
	 * les durées de la saisie détaillée, et seulement quand il y en a. La phrase ne dit pas d'où il vient :
	 * une autre intervention de récolte, ou sur la même une personne que la saisie ne montre pas.
	 */
	protected function getTimeKept(string $date, array $day, float $timeKept): string {

		if($timeKept > 0.0) {
			return '<div class="util-annotation">'.s("{day} compte aussi {time} de récolte.", ['day' => $this->getDayName($date, $day), 'time' => DurationUi::formatDuration($timeKept)]).'</div>';
		} else {
			return '';
		}

	}

	/**
	 * La table des personnes et de leur temps, dans la saisie détaillée du pavé, dans « Nouvelle intervention » faite
	 * (retour 245) et dans « Récolter » (HM) : une ligne par personne, sa case du temps, qui la nomme comme au pavé
	 * (`DurationUi::getStepField()`), et ses durées toutes faites, le refus de sa durée sous elles, et « Ajouter une
	 * personne » pour dernière ligne.
	 * `$replace` et `$date` ne valent que dans la saisie détaillée du pavé, qui remplace le temps d'un jour en
	 * remplacement. `$withSpent` fait porter à chaque personne son temps passé, même hors remplacement.
	 * Une carte faite du Jour ne porte d'abord que la personne connectée, et son « Ajouter une personne » lit l'équipe
	 * au clic (`$urlAdd`, E4 de R-SaisieEquipe).
	 * `$timeOnline` est le temps que la personne connectée a déjà dit, posé sous elle seule (`getTimeWindow()`).
	 * Dans le pavé (`$keypad`), chaque personne a sa case du temps, nommée par elle, comme Mon temps de travail
	 * (`getKeypadTimeWindow()`, retour 92), et la table n'a pas de dernière ligne : la touche de la personne, à côté de
	 * Mon temps, ouvre la liste (`getTimeAdd()`).
	 */
	public function getPeople(\util\FormUi $form, \Collection $cUserTime, bool $replace = FALSE, ?string $date = NULL, bool $withSpent = FALSE, ?string $urlAdd = NULL, ?float $timeOnline = NULL, bool $keypad = FALSE): string {

		$h = '<div class="util-table planning-harvest-entry-people">';

			foreach($cUserTime as $eUser) {

				$person = '<div class="util-table-row planning-harvest-entry-time-row">';

					if($keypad) {
						$person .= $this->getKeypadTimeWindow($form, $eUser, $replace ? $eUser['spent'] : NULL, $date, $eUser['timeLine'] === 'shown');
					} else {
						$person .= '<div class="planning-harvest-entry-time-line">';
							$person .= $this->getTimeWindow($form, $eUser, wrapped: FALSE, spent: ($replace or $withSpent) ? $eUser['spent'] : NULL, date: $date, replace: $replace, shown: ($eUser['timeLine'] === 'shown'), timeDefault: $eUser['isOnline'] ? $timeOnline : NULL);
						$person .= '</div>';
					}

				$person .= '</div>';

				$person .= '<div class="planning-harvest-entry-refusal" data-wrapper="time['.$eUser['id'].']"></div>';

				$h .= $this->getTimePerson('planning-harvest-entry-person', $eUser, $person);

			}

			$h .= ($urlAdd === NULL) ? $this->getTimeAdd($cUserTime, $keypad) : $this->getTimeAddRead($urlAdd);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une personne du temps d'une saisie, que `PlanningHarvestTime.team()` montre ou cache : la personne
	 * connectée toujours, une autre quand « Ajouter une personne » l'a montrée, ou quand la saisie remplace et
	 * qu'elle a du temps sur l'intervention (`data-planning-harvest-worked`). Chacune est rendue, montrée ou non.
	 */
	protected function getTimePerson(string $class, \user\User $eUser, string $content): string {

		$h = '<div class="'.$class.($eUser['timeLine'] === 'hidden' ? ' hide' : '').'" data-planning-harvest-person="'.$eUser['id'].'"'.($eUser['isOnline'] ? ' data-planning-harvest-online' : '').($eUser['worked'] ? ' data-planning-harvest-worked' : '').'>';
			$h .= $content;
		$h .= '</div>';

		return $h;

	}

	/**
	 * « Ajouter une personne », comme sur la page d'une intervention (`TaskDetailUi::getGridAdd()`) : la liste
	 * des autres personnes, celles qui sont montrées y restant cachées, pour qu'un changement de geste n'ait
	 * qu'à les montrer ou les cacher (`PlanningHarvestTime.team()`). Le lien se cache avec la dernière.
	 *
	 * Dans le pavé (`$keypad`), la liste seule, que la touche de la personne ouvre de la tête de la feuille
	 * (`HarvestKeypadUi::getSheet()`) : elle s'y rattache par son `data-dropdown-id`, la feuille restant en place quand
	 * la saisie détaillée change (décidé le 2026-12-12).
	 */
	protected function getTimeAdd(\Collection $cUserTime, bool $keypad = FALSE): string {

		$list = '';
		$left = FALSE;

		foreach($cUserTime as $eUser) {

			if($eUser['isOnline']) {
				continue;
			}

			$shown = ($eUser['timeLine'] === 'shown');
			$left = ($left or $shown === FALSE);

			$list .= '<a class="dropdown-item'.($shown ? ' hide' : '').'" data-planning-harvest-add="'.$eUser['id'].'">'.\user\UserUi::getPerson($eUser, '1.5rem').'</a>';

		}

		if($list === '') {
			return '';
		}

		if($keypad) {
			return '<div class="dropdown-list planning-harvest-time-add-list" data-dropdown-id="'.HarvestKeypadUi::TEAM.'-list">'.$list.'</div>';
		}

		$h = \main\DesignUi::getTableAdd(s("Ajouter une personne"), 'person-plus', ['data-dropdown' => 'bottom-start'], 'planning-harvest-time-add'.($left ? '' : ' hide'));
		$h .= '<div class="dropdown-list planning-harvest-time-add-list">'.$list.'</div>';

		return $h;

	}

	/**
	 * « Ajouter une personne » d'un tableau qui n'a pas encore lu l'équipe : la réponse le remplace par le tableau de
	 * toute l'équipe, sa liste ouverte (`taskDay:timeTeam`).
	 */
	protected function getTimeAddRead(string $url): string {
		return \main\DesignUi::getTableAdd(s("Ajouter une personne"), 'person-plus', ['data-ajax' => $url, 'data-ajax-method' => 'get'], 'planning-harvest-time-add');
	}

	/**
	 * Une rangée par autre unité récoltée ce jour-là (`HarvestWeekLib::getOthers()`, HN-B2c), sous Récolté, qui
	 * garde l'unité de la ligne ou de la part, ses caisses, son temps et son stock : chaque rangée remplace sa
	 * quantité dans son unité, et rien d'autre.
	 */
	protected function getOthers(\util\FormUi $form, array $others): string {

		$h = '';

		foreach($others as $unit => $quantity) {

			$h .= '<div class="planning-harvest-entry-amount" data-planning-harvest-row="'.$unit.'">';

				$h .= '<div class="planning-harvest-entry-quantity" data-wrapper="harvestDay['.$unit.']">'.$form->dynamicField(new \series\Task(['harvestDay' => $quantity]), 'harvestDay', function(\PropertyDescriber $d) use($unit) {
					$d->name = 'harvestOther['.$unit.']';
					$d->attributes['inputmode'] = 'decimal';
					$d->unit = $this->getUnitField($unit);
					$d->inputGroup = ['class' => 'planning-harvest-entry-number'];
				}).'</div>';

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Le jour d'une saisie, « Aujourd'hui » ou « Lundi 5 », par la même construction que le panneau d'un jour
	 * de Temps de travail (`TimeDayUi::getPanelDay()`, qui écrit « 1er »).
	 */
	protected function getDayName(string $date, array $day): string {

		return $day['today'] ? s("Aujourd'hui") : TimeDayUi::getPanelDay($date);

	}

	/**
	 * La saisie détaillée du pavé pose le couple en groupes de formulaire, comme ses autres champs.
	 * Le pavé passe son jour (`$date`), dont il lit le récolté de chaque couple, et range Variété et Calibre sur une
	 * rangée, chacun son libellé au-dessus (retour 33, `FormUi::row()`).
	 */
	protected function getChoiceGroups(\util\FormUi $form, \series\Cultivation $eCultivation, array $units, ?string $date = NULL): string {

		$h = $this->getChoiceFields($form, $eCultivation, new \plant\Variety(), new \plant\Size(), row: $date !== NULL);

		if($h === '') {
			return '';
		}

		return '<div data-planning-harvest-units="'.encode(json_encode($this->getUnits($eCultivation, $date, $units))).'">'.$h.'</div>';

	}

	/**
	 * Les champs Variété et Calibre d'une culture (`cVarietyChoice`, `cSizeChoice`), sans leur conteneur : celui de
	 * la saisie détaillée du pavé dit l'unité de chaque couple (`getChoiceGroups()`), celui de « Récolter » recharge la saisie détaillée
	 * du pavé (`TaskBatchUi::getHarvestDetail()`, HM2). La variété ne se montre que si elle se choisit (`choiceVariety`). Sur une
	 * rangée (`$row`), les deux se posent côte à côte quand les deux se choisissent.
	 */
	public function getChoiceFields(\util\FormUi $form, \series\Cultivation $eCultivation, \plant\Variety $eVariety, \plant\Size $eSize, bool $row = FALSE): string {

		$varieties = $eCultivation['choiceVariety'] ? $this->getVarieties($eCultivation) : [];
		$sizes = $this->getSizes($eCultivation);

		$row = ($row and $varieties !== [] and $sizes !== []);

		$h = '';

		if($varieties !== []) {
			$h .= $form->group(s("Variété"), $form->select('variety', $varieties, $eVariety, ['placeholder' => s("Toutes")]), ['data-wrapper' => 'variety'], nested: $row);
		}

		if($sizes !== []) {
			$h .= $form->group(s("Calibre"), $form->select('harvestSize', $sizes, $eSize, ['placeholder' => s("Non spécifié")]), ['data-wrapper' => 'harvestSize'], nested: $row);
		}

		// La rangée de `FormUi::row()` à deux colonnes égales, hors de `layout()`
		if($row) {
			return $form->group(NULL, '<div class="util-fields util-fields-2">'.$h.'</div>', ['class' => 'form-group-row', 'for' => FALSE]);
		}

		return $h;

	}

	protected function getVarieties(\series\Cultivation $eCultivation): array {

		return $eCultivation['cVarietyChoice']->makeArray(fn($eVariety) => $eVariety['name'], preserveKeys: TRUE);

	}

	protected function getSizes(\series\Cultivation $eCultivation): array {

		return $eCultivation['cSizeChoice']->makeArray(fn($eSize) => $eSize['name'], preserveKeys: TRUE);

	}

	/**
	 * Ce que l'écran affiche de l'unité de chaque couple, `*` pour un couple qui n'a pas encore
	 * d'intervention cette semaine et prendra l'unité principale de la culture : son libellé, que prend le bouton
	 * de l'unité du pavé (`PlanningHarvestKeypad.couple()`), et le récolté du jour dans cette unité (`$date`).
	 */
	protected function getUnits(\series\Cultivation $eCultivation, ?string $date, array $units): array {

		$units['*'] = $eCultivation['mainUnit'];

		return array_map(fn($unit) => $this->getUnit($eCultivation, $date, $unit), $units);

	}

	protected function getUnit(\series\Cultivation $eCultivation, ?string $date, string $unit): array {

		return [
			'value' => $unit,
			'label' => $this->getUnitField($unit),
			'short' => \product\UnitUi::getSingular($unit, short: TRUE),
			'crate' => ($unit === \series\Task::KG and $eCultivation['plant']['crate']),
			'current' => ($date === NULL) ? 0.0 : ($eCultivation['harvestedDays'][$date][$unit] ?? 0.0),
		];

	}

	/**
	 * « Ajouter à un stock » d'une saisie de récolte (DG-4), le champ de l'ancien planning
	 * (`\series\TaskUi::getStockField()`) sous son propre identifiant (`$id`), pour qu'un écran qui porte
	 * plusieurs saisies redessine le bon. Le cadre dit de quelle récolte il s'agit (`$eTaskReference`,
	 * `HarvestStockLib::getReference()`), avec les stocks qu'elle propose (`HarvestStockLib::fill()`), et
	 * `PlanningHarvestStock` le relit quand la variété ou l'unité de la saisie change. Sans stock compatible, le
	 * champ est un cadre vide, qui reste là pour le rechargement.
	 */
	public function getStock(\util\FormUi $form, string $id, \series\Task $eTaskReference): string {

		$h = '<div class="planning-harvest-stock-field" data-planning-harvest-stock="'.$id.'"';
		$h .= ' data-plant="'.$eTaskReference['plant']['id'].'"';
		$h .= ' data-cultivation="'.($eTaskReference['cultivation']->empty() ? '' : $eTaskReference['cultivation']['id']).'"';
		$h .= ' data-variety="'.($eTaskReference['variety']->empty() ? '' : $eTaskReference['variety']['id']).'"';
		$h .= ' data-unit="'.$eTaskReference['harvestUnit'].'">';

		return $h.new \series\TaskUi()->getStockField($form, $eTaskReference, $eTaskReference['cProductStock'], $eTaskReference['eProductBookmark'], $id).'</div>';

	}

	/**
	 * Le mot au bout du champ de quantité, au pluriel comme « caisses » à côté de lui : on y compte des
	 * bottes ou des pièces, quel que soit le nombre tapé.
	 */
	public static function getUnitField(string $unit): string {

		return \product\UnitUi::getPlural($unit);

	}

	/**
	 * Les caisses dans le choix de l'unité, avec leur poids quand il est réglé (« caisses de 10 kg », retour
	 * 284), que le pavé reçoit par `data-keypad-crate` (`HarvestKeypadUi`).
	 */
	public static function getCrateUnit(\plant\Plant $ePlant): string {

		$weight = $ePlant['crateWeight'];

		return ($weight === NULL) ?
			s("caisses") :
			s("caisses de {value} kg", \util\TextUi::number($weight, NULL));

	}

	/**
	 * Le temps passé d'une personne dans une saisie de récolte, dans la saisie détaillée du pavé et au panneau
	 * « Nouvelle intervention », par les pas du champ (R-Retours-0810, 208). Ils
	 * sont ouverts dès l'ouverture, en ligne sous la personne, sans tuile (`DurationUi::getStepInline()`, lot BW,
	 * retours 280 et 290). Ils n'ont pas d'« Enregistrer » : chaque pas reporte aussitôt la durée dans le formulaire
	 * (`PlanningHarvestTime`), et elle part avec « Ajouter », en heures, par le champ caché `time[<user>]`
	 * (R-Retours-0810, 224), actif seulement au-dessus de zéro. Sans temps, rien n'est posté pour la personne.
	 * Seul le serveur sait ce que la journée porte déjà : un temps qui lui ferait dépasser 24 heures revient en
	 * refus à l'envoi, sous les pas (`time[<user>]`, et `time` pour une personne refusée). La table des personnes
	 * (`getPeople()`) le reçoit ailleurs, et passe `$wrapped` à `FALSE`.
	 *
	 * Une saisie qui peut remplacer porte le temps que la personne a passé chaque jour sur l'intervention
	 * (`$spent`, R-Retours-0810, 219). En remplacement (`$replace`), la durée part de celui du jour `$date`, et
	 * la durée part toujours, 0 compris : elle remplace ce temps, quand ailleurs elle s'ajoute. La durée
	 * d'une personne cachée (`$shown`) ne part pas.
	 *
	 * Une durée déjà dite (`$timeDefault`, dans le « + » qui a ouvert « Nouvelle intervention ») part posée, et
	 * son champ caché actif : elle s'envoie sans qu'on retouche les pas.
	 */
	public function getTimeWindow(\util\FormUi $form, \user\User $eUser, bool $wrapped = TRUE, ?array $spent = NULL, ?string $date = NULL, bool $replace = FALSE, bool $shown = TRUE, ?float $timeDefault = NULL): string {

		$prefilled = ($replace === FALSE and $timeDefault !== NULL);
		$time = $replace ? $spent[$date] : ($timeDefault ?? 0.0);
		$name = 'time['.$eUser['id'].']';

		$attributes = '';

		if($wrapped) {
			$attributes .= ' data-wrapper="time '.$name.'"';
		}

		if($spent !== NULL) {
			$attributes .= ' data-planning-harvest-spent="'.encode(json_encode($spent)).'"';
		}

		if($replace) {
			$attributes .= ' data-planning-harvest-replace';
		}

		$h = '<div class="planning-harvest-time" data-planning-harvest-user="'.$eUser['id'].'"'.$attributes.'>';
			$h .= new DurationUi()->getStepInline('harvest-'.$eUser['id'], $time, eUser: $eUser);
			$h .= (($replace and $shown) or $prefilled) ?
				$form->hidden($name, $time) :
				$form->hidden($name, $replace ? $time : '', ['disabled' => TRUE]);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le temps d'une personne dans le pavé (retour 92, « le temps d'une personne s'ajoute comme la personne
	 * principale ») : sa case, nommée par elle, et ses durées toutes faites, celles de Mon temps de travail
	 * (`HarvestKeypadUi::getTimeField()`, `HarvestKeypadUi::getTimeSteps()`). Les touches du pavé écrivent dans la case
	 * qui a le focus, et `PlanningHarvestKeypad.writePerson()` reporte ses minutes en heures dans le champ caché
	 * `time[<user>]`, que `PlanningHarvestTime` active ou non, comme celui de `getTimeWindow()`, dont le reste vaut ici.
	 *
	 * En remplacement (`$spent`), la case part des minutes de la personne ce jour-là : une durée plus courte, 0 compris,
	 * remplace la sienne, ce qui retire du temps, et la case vidée la laisse telle qu'elle est en montrant ce temps en
	 * grisé, comme valeur indicative : « 45 min », « 1 h 30 ». Une durée toute faite s'ajoute alors à ce temps
	 * (`PlanningHarvestKeypad.getHintMinutes()`), et Annuler rend la case vidée. Sans temps ce jour-là, elle part vide et
	 * montre « ? », comme Mon temps, pour qu'on ne la lise pas comme un temps enregistré (retour 44). En ajout, elle part
	 * vide et la durée s'ajoute, comme avec les pas. `data-sent` porte la durée en heures, que `PlanningHarvestTime.team()`
	 * relit, et `data-keypad-initial` la durée d'où la case part, que rien ne réécrit.
	 */
	protected function getKeypadTimeWindow(\util\FormUi $form, \user\User $eUser, ?array $spent, ?string $date, bool $shown): string {

		$replace = ($spent !== NULL);
		$time = $replace ? $spent[$date] : 0.0;
		$name = 'time['.$eUser['id'].']';

		$h = '<div class="planning-harvest-time planning-harvest-keypad-person" data-planning-harvest-user="'.$eUser['id'].'" data-sent="'.$time.'" data-keypad-initial="'.$time.'"'.($replace ? ' data-planning-harvest-spent="'.encode(json_encode($spent)).'" data-planning-harvest-replace' : '').'>';

			$h .= '<div class="util-keypad-fields planning-harvest-keypad-person-fields">';
				$h .= HarvestKeypadUi::getTimeField(
					$form,
					\user\UserUi::name($eUser),
					$eUser,
					NULL,
					($replace and $time > 0) ? self::getMinutesDigits($time) : NULL,
					['class' => 'planning-harvest-keypad-person-input', 'data-keypad-person-time' => ''] + (($replace and $time > 0) ? ['placeholder' => self::getMinutesHint($time)] : []),
					'util-keypad-field-wide'.(($replace and $time > 0) ? ' planning-harvest-keypad-hint' : '').(($replace and round($time * 60) >= 60) ? ' planning-harvest-keypad-hint-hours' : ''),
					[]
				);
				$h .= HarvestKeypadUi::getTimeSteps('data-keypad-person-steps');
			$h .= '</div>';

			$h .= ($replace and $shown) ?
				$form->hidden($name, $time) :
				$form->hidden($name, $replace ? $time : '', ['disabled' => TRUE]);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une durée en heures, écrite comme la case du temps la lit (`PlanningHarvestKeypad.readHours()`) : les minutes
	 * seules sous l'heure, que suit l'unité de la case, « 1 h 30 » au-delà.
	 */
	public static function getMinutesHint(float $time): string {

		$minutes = (int)round($time * 60);

		if($minutes < 60) {
			return (string)$minutes;
		}

		return s("{hours} h {minutes}", ['hours' => intdiv($minutes, 60), 'minutes' => str_pad((string)($minutes % 60), 2, '0', STR_PAD_LEFT)]);

	}

	/**
	 * Une durée en heures dans les chiffres d'une case du temps du pavé, les deux derniers étant les minutes
	 * (`PlanningHarvestKeypad.toDigits()`) : 1,5 h s'écrit 130, et 0,75 h 45.
	 */
	public static function getMinutesDigits(float $time): string {

		$minutes = (int)round($time * 60);

		return (string)($minutes < 60 ? $minutes : intdiv($minutes, 60) * 100 + $minutes % 60);

	}

	/**
	 * Le temps prévu de « Nouvelle intervention » (L5d), saisi dans la fenêtre des pas
	 * (`DurationUi::getStepWindow()`) hors des saisies de récolte, sans la marque d'un temps passé. `planning.js`
	 * (`PlanningHarvestTime`) écrit le total en heures dans le champ caché, et ne l'active qu'au-dessus de zéro.
	 * « Modifier une intervention » y reprend le temps prévu de l'intervention, que le champ porte alors actif.
	 */
	public function getTimeExpectedField(\util\FormUi $form, ?float $time = NULL): string {

		$h = '<div class="planning-harvest-time">';
			$h .= new DurationUi()->getStepWindow('harvest', $time ?? 0.0, wrapper: NULL, spent: FALSE);
			$h .= $form->hidden('timeExpected', $time ?? '', $time === NULL ? ['disabled' => TRUE] : []);
		$h .= '</div>';

		return $h;

	}

}
?>
