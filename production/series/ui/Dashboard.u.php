<?php
namespace series;

/**
 * Le bloc des interventions de la semaine, son panneau « Choisir », et les chiffres de la semaine passée.
 *
 * Les rangs sont ceux du système de design (`util-rows`), le panneau celui de « Personnaliser le planning »
 * (`util-deck`, poignée, pastille d'action), avec un interrupteur par rang : rien de neuf n'est dessiné,
 * seul l'alignement de la pastille et de son nom est propre au bloc.
 */
class DashboardUi {

	public function __construct() {
		\Asset::css('series', 'dashboard.css');
		\Asset::lib('util', 'Sortable-1.11.0.js');
		\Asset::js('series', 'dashboard.js');
	}

	public function getTitle(string $name): string {

		return match($name) {
			'series-week' => s("Interventions de la semaine")
		};

	}

	/**
	 * Les mots du bouton que le socle pose en pied de carte, là où l'adresse vient de
	 * `DashboardLib::getUrl()` : un `.l.php` n'a pas le droit d'appeler `s()`, et c'est ce qui range
	 * le libellé ici et l'adresse là-bas. La flèche reste au socle, le bloc ne rend que les mots.
	 */
	public function getUrlLabel(string $name): string {

		return match($name) {
			'series-week' => s("Voir le planning")
		};

	}

	public function render(string $name, \structure\Structure $eStructure, array $values): string {

		return match($name) {
			'series-week' => $this->getWeek($eStructure, $values),
			'series-shortcut-series' => s("Plan de culture"),
			'series-shortcut-soil' => s("Plan d'assolement")
		};

	}

	/**
	 * Ce qui reste à faire en grand, retards compris, et sa barre, puis une ligne par action suivie, dans
	 * l'ordre du membre : sa pastille, son nom, et à droite ce qu'il en reste à faire, retards compris.
	 * Le retard d'une action ne fait plus une ligne à part (L106, 78) : la seule échéance séparait les
	 * deux lignes d'une même action. Une ligne qui a des interventions cette semaine se déplie sur elles,
	 * chacune avec la marque « Fait » du planning, qui la coche sans quitter l'accueil ; une ligne qui n'a
	 * que des retards mène au planning, où « Retardé » les montre. Une action sans rien cette semaine ni en
	 * retard ne se montre pas (L108, décidé le 2026-10-27) : la ligne qui les nommait
	 * ensemble ne disait rien qu'on ait à faire.
	 *
	 * `<details>` et non un bouton, comme le pli du socle (`DashboardUi::getFold()`) : le pli tient sans
	 * une ligne de JS. Le pli n'est pas celui du socle, dont la tête est un intitulé sous lequel la liste
	 * se déplie : ici la tête est le rang de l'action dans `util-rows`, avec son compte, et la réponse
	 * d'une coche la remplace par son id. Cette réponse ne remplace que la ligne de l'intervention et la
	 * tête de son action (`series/dashboard:doDone`), jamais le pli entier, qui se refermerait.
	 */
	private function getWeek(\structure\Structure $eStructure, array $values): string {

		if($values['actions'] === []) {
			return \main\DesignUi::getEmpty(s("Aucune intervention suivie."));
		}

		\Asset::css('planning', 'planning.css');

		$h = $this->getWeekValue($values['done'], $values['todo'], $values['late']);

		$rows = '';

		foreach($values['actions'] as $action) {

			if($action['done'] + $action['todo'] + $action['late'] > 0) {
				$rows .= $this->getWeekAction($eStructure, $values['week'], $values['lateUrl'], $action);
			}

		}

		$h .= \main\DesignUi::getRows($rows, class: 'series-dashboard-week', attributes: ['id' => self::getWeekId(), 'data-structure' => $eStructure['id']]);

		return $h;

	}

	public static function getWeekId(): string {
		return 'series-dashboard-week';
	}

	public static function getWeekValueId(): string {
		return 'series-dashboard-week-value';
	}

	public static function getWeekActionId(int $action): string {
		return 'series-dashboard-action-'.$action;
	}

	public static function getWeekSummaryId(int $action): string {
		return 'series-dashboard-summary-'.$action;
	}

	public static function getWeekTaskId(int $task): string {
		return 'series-dashboard-task-'.$task;
	}

	/**
	 * Un seul chiffre, ce qui reste à faire, retards compris, dont le retard se dit en rouge à côté, puis
	 * la barre de ses deux parts, la semaine puis le retard (L106, 78). Une semaine dont tout est fait
	 * se dit par la coche de la ligne conforme à la place du zéro (décidé le 2026-10-31), sur la ligne
	 * de la phrase et non en chiffre, la phrase à l'encre du texte (retours du 01/11/2026) ; sans aucune
	 * faite, le zéro reste, rien n'ayant été accompli.
	 */
	public function getWeekValue(int $done, int $todo, int $late): string {

		$total = $todo + $late;

		$h = '<div id="'.self::getWeekValueId().'">';

			if($total === 0 and $done > 0) {

				$h .= '<p><span class="color-success">'.\Asset::icon('check-lg').'</span> '.s("Tout est fait cette semaine").'</p>';

			} else {

				$label = p("intervention à faire", "interventions à faire", $total);

				if($late > 0) {
					$label .= ', <b class="color-danger">'.s("{value} en retard", \util\TextUi::number($late)).'</b>';
				}

				$h .= \dashboard\DashboardUi::getValue(\util\TextUi::number($total), $label);

			}

			if($total > 0) {
				$h .= \main\DesignUi::getProgress([[$todo, 'production'], [$late, 'danger']], $total, attributes: ['class' => 'mt-1 mb-1']);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le pli d'une action : ses retards d'abord, les plus anciens en tête comme dans « Retardé » au
	 * planning, puis la semaine (retours du 01/11/2026). `$open` le rend ouvert, quand la réponse d'une
	 * coche le redessine sous la main du membre.
	 */
	public function getWeekAction(\structure\Structure $eStructure, string $week, string $lateUrl, array $action, bool $open = FALSE): string {

		$h = '<details id="'.self::getWeekActionId($action['id']).'" class="series-dashboard-fold"'.($open ? ' open' : '').'>';

			$h .= $this->getWeekSummary($action);

			$h .= '<div class="series-dashboard-tasks">';

				foreach($action['tasksLate'] as $task) {
					$h .= $this->getWeekTask($eStructure, $week, $task, late: TRUE);
				}

				$hidden = $action['late'] - count($action['tasksLate']);

				if($hidden > 0) {
					$h .= '<a href="'.$lateUrl.'" class="series-dashboard-task color-danger">'.p("{value} autre en retard, au planning", "{value} autres en retard, au planning", $hidden).'</a>';
				}

				foreach($action['tasks'] as $task) {
					$h .= $this->getWeekTask($eStructure, $week, $task);
				}

			$h .= '</div>';

		$h .= '</details>';

		return $h;

	}

	/** La tête du pli : la ligne de l'action telle qu'elle se lit repliée, et le chevron qui la déplie. */
	public function getWeekSummary(array $action): string {

		$cells = $this->getWeekName($action);

		$cells .= '<div class="series-dashboard-count">';
			$cells .= $this->getCount($action);
			$cells .= \main\DesignUi::getFoldChevron('util-fold-chevron-deep');
		$cells .= '</div>';

		return \main\DesignUi::getRow('summary', $cells, attributes: ['id' => self::getWeekSummaryId($action['id'])]);

	}

	/**
	 * Une intervention, nommée comme sur la grille de la Semaine (`TaskWeekGridUi::getName()`), et la marque
	 * de sa carte (`TaskCardUi::getMark()`), qui ne se clique qu'avec le droit d'écrire au planning : le
	 * planning limité, qui voit le bloc, la lit éteinte. Le nom ouvre la page de l'intervention par le lien
	 * de la carte (`TaskCardUi`), sous le même droit `Task::canRead()`.
	 */
	public function getWeekTask(\structure\Structure $eStructure, string $week, array $task, bool $late = FALSE): string {

		if($task['series'] !== NULL) {
			$name = SeriesUi::name(new Series($task['series']));
		} else if($task['plant'] !== NULL) {
			$name = encode($task['plant']);
		} else if($task['description'] !== NULL) {
			$name = encode($task['description']);
		} else {
			$name = '<span class="color-muted">'.s("Sans description").'</span>';
		}

		$eTask = new Task([
			'id' => $task['id'],
			'status' => $task['status'],
			'structure' => $eStructure
		]);

		$h = '<div id="'.self::getWeekTaskId($task['id']).'" class="series-dashboard-task">';
			if($eTask->canRead()) {
				$h .= '<a href="'.\planning\TaskDetailUi::url($eTask, $week).'" class="series-dashboard-task-name">'.$name.'</a>';
			} else {
				$h .= '<div class="series-dashboard-task-name">'.$name.'</div>';
			}
			if($late) {
				$h .= '<b class="util-text-state util-deck-accent-danger">'.s("en retard").'</b>';
			}
			$h .= new \planning\TaskCardUi()->getMark($eTask);
		$h .= '</div>';

		return $h;

	}

	/**
	 * La pastille et le nom de l'action, puis dessous le retard s'il y en a, et les espèces de la semaine
	 * sinon : le retard presse davantage, et les espèces de la semaine ne nomment pas celles des
	 * interventions en retard, que le pli liste en tête.
	 */
	private function getWeekName(array $action): string {

		$h = '<div class="series-dashboard-action">';
			$h .= \work\ActionUi::getCircle(new \work\Action(['color' => $action['color']]));
			$h .= '<div>'.encode($action['name']).'</div>';
			if($action['late'] > 0) {
				// Sous le nom d'une action comme sur la ligne d'une intervention, le retard prend l'encre d'alerte, sans
				// fond ni compteur, et son nombre le gras (skill `ui`, « un retard prend l'encre d'alerte, en gras, sans
				// fond ni badge »).
				$late = '<b>'.$action['late'].'</b>';
				$h .= '<div class="util-annotation"><span class="util-text-state util-deck-accent-danger">'.(($action['todo'] > 0) ? s("dont {value} en retard", $late) : s("{value} en retard", $late)).'</span></div>';
			} else if($action['plants'] !== []) {
				$h .= '<div class="util-annotation">'.$this->getPlants($action).'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les espèces, nommées seules : ce qui en est fait se lit au compte à droite et, intervention par
	 * intervention, dans le pli.
	 */
	private function getPlants(array $action): string {

		$plants = array_map(fn(string $plant) => encode($plant), $action['plants']);

		if($action['plantsHidden'] > 0) {
			$plants[] = p("{value} autre", "{value} autres", $action['plantsHidden']);
		}

		return implode(', ', $plants);

	}

	/**
	 * Ce qui reste à faire, retards compris, sans rouge : le retard se dit une fois, à l'encre d'alerte sous
	 * le nom de l'action (L152). Le nombre porte le gras du rang tant que rien n'est en retard ; en retard, le gras
	 * passe au nombre en retard (skill `ui`, « Le gras marque un seul niveau »). Une action dont tout est fait cette
	 * semaine le dit.
	 */
	private function getCount(array $action): string {

		$remaining = $action['todo'] + $action['late'];

		if($remaining === 0) {
			return p("{value} faite", "{value} faites", $action['done'], ['value' => '<b>'.$action['done'].'</b>']);
		}

		return s("{value} à faire", ($action['late'] > 0) ? $remaining : '<b>'.$remaining.'</b>');

	}

	/**
	 * Le contenu du panneau « Choisir » : toutes les actions que le bloc peut suivre, une ligne chacune
	 * avec sa poignée, sa pastille, son nom et son interrupteur, les suivies d'abord dans l'ordre du
	 * bloc. L'ordre des lignes allumées est l'ordre du bloc : glisser une ligne ou basculer un
	 * interrupteur enregistre toute la liste (`SeriesDashboard.save()`).
	 */
	public function getChoice(string $name, \structure\Structure $eStructure, array $choice): string {

		$rows = '';

		foreach($choice['actions'] as $action) {

			$rows .= '<div class="util-deck-row" data-action="'.$action['id'].'">';
				$rows .= \main\DesignUi::getDragHandle();
				$rows .= \work\ActionUi::getCircle(new \work\Action(['color' => $action['color']]));
				$rows .= '<span class="util-deck-row-name">'.encode($action['name']).'</span>';
				$rows .= '<div class="util-deck-aside">'.\util\TextUi::switch(['onclick' => 'SeriesDashboard.toggle(this)'], on: $action['followed']).'</div>';
			$rows .= '</div>';

		}

		return \main\DesignUi::getDeckFold($rows, 'series-dashboard-choice', foldAttributes: [
			'onrender' => 'SeriesDashboard.initSort(this)',
			'data-save-url' => '/series/dashboard:doUpdateActions',
			'post-id' => $choice['member'],
		]);

	}

}
?>
