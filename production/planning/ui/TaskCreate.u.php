<?php
namespace planning;

/**
 * « Nouvelle intervention » de la Semaine et du Jour (L5d), panneau `creer()` de la maquette navigable :
 * faite ou à faire, fixé par l'entrée qui l'ouvre (piste F de R-CreationRapide), puis l'intervention, la
 * série, la semaine et le jour sous « Quand », le temps de chacun ou le temps prévu, les méthodes et le
 * matériel, la description et la répétition (`TaskCreateLib::createCollection()`).
 *
 * Quatre entrées l'ouvrent : « + À faire » et « + Fait » de la rangée des outils, le « + » d'un bloc
 * de la Semaine ou d'un groupe d'action du Jour, qui pose l'action (écart d), le « + » d'un jour à venir du
 * Jour, qui pose le jour, et « J'ai aussi fait » d'un jour passé du Jour ou du Temps de travail, qui pose le
 * jour et coche Fait (retour 293). Une action posée arrive repliée dans « Intervention » et se rechoisit d'un
 * clic ; seule la page d'une série qui la pose la fixe (R-SaisieEtapes).
 *
 * Les séries se choisissent par une autocomplétion (`taskDay:query`, écart c), en mode
 * multiple : chaque culture choisie donne une intervention, avec sa série et son espèce, et aucune culture
 * en donne une seule, hors série.
 */
class TaskCreateUi {

	public function __construct() {

		\Asset::css('planning', 'planning.css');
		\Asset::js('planning', 'planning.js');

	}

	/**
	 * L'adresse du panneau.
	 *
	 * @param string $page `taskWeek`, `taskDay`, `taskYear` ou `timeDay`, la page dont les routes ouvrent le panneau.
	 * @param ?string $current La semaine que l'Année affiche, quand le panneau prévoit une autre de ses semaines.
	 * @param ?string $status L'état du panneau, posé par « + À faire » et « + Fait », Fait pour « J'ai aussi fait »
	 *   (`TaskCreateLib::getStatus()`).
	 * @param \user\User $eUserTime La personne de la fiche de temps d'où vient le panneau, dont `$date` est le jour ouvert.
	 * @param ?string $view L'affichage de la Semaine, cartes ou grille (CW), que le panneau réémet pour que la réponse dessine l'écran que l'on regarde.
	 * @param \series\Series $eSeries La série de la fiche du plan d'assolement d'où vient le panneau (GM),
	 * qui le remplit de ses cultures et le fait poster sur la fiche.
	 * @param ?string $origin D'où vient le panneau qui poste ailleurs que sur sa page : la fiche du plan d'assolement, la page d'une série ou le registre phytosanitaire. Depuis la liste Cultures (`cultures`), la culture cochée s'ajoute à l'adresse (`Series.changeSelection()`).
	 * Le « + » l'ouvre aussi, sur la Semaine (`saisie`).
	 * @param array $prefill Ce que le « + » a déjà dit, que le panneau reprend (`TaskCreateLib::buildFromEntry()`).
	 */
	public static function url(\structure\Structure $eStructure, string $page, string $week, \work\Action $eAction = new \work\Action(), ?string $date = NULL, ?string $current = NULL, ?string $status = NULL, \user\User $eUserTime = new \user\User(), ?string $view = NULL, \series\Series $eSeries = new \series\Series(), ?string $origin = NULL, \series\Cultivation $eCultivation = new \series\Cultivation(), array $prefill = []): string {

		$arguments = [
			'id' => $eStructure['id'],
			'week' => $week,
		];

		if($eAction->notEmpty()) {
			$arguments['action'] = $eAction['id'];
		}

		if($date !== NULL) {
			$arguments['date'] = $date;
		}

		if($current !== NULL) {
			$arguments['current'] = $current;
		}

		if($status !== NULL) {
			$arguments['status'] = $status;
		}

		if($eUserTime->notEmpty()) {
			$arguments['user'] = $eUserTime['id'];
		}

		if($view !== NULL) {
			$arguments['view'] = $view;
		}

		if($origin !== NULL) {
			$arguments['origin'] = $origin;
		}

		if($eSeries->notEmpty()) {
			$arguments['series'] = $eSeries['id'];
		}

		if($eCultivation->notEmpty()) {
			$arguments['cultivation'] = $eCultivation['id'];
		}

		return '/planning/'.$page.':create?'.http_build_query($arguments + $prefill);

	}

	/**
	 * « + À faire » et « + Fait » de la rangée des outils (piste F de R-CreationRapide) : chacun ouvre le panneau
	 * sur son état, que le panneau ne change plus. Un état que la semaine ne peut pas porter n'a pas de bouton
	 * (`$canCreateByStatus`) : Fait sur une semaine dont aucun jour n'est passé. Les boutons sortent sans
	 * enveloppe : la barre de gestes n'habille que ses enfants directs (`component.css`, util-gestures-bar).
	 */
	public static function getButton(\structure\Structure $eStructure, string $page, string $week, array $canCreateByStatus, ?string $view = NULL, ?string $current = NULL): string {

		$buttons = '';

		foreach($canCreateByStatus as $status => $canCreate) {

			if($canCreate) {
				$buttons .= self::getButtonTo(self::url($eStructure, $page, $week, current: $current, status: $status, view: $view), $status);
			}

			if($canCreate and $status === \series\Task::DONE) {
				$buttons .= self::getHarvestButton($eStructure, $page, $week, 'btn-outline-primary');
			}

		}

		return $buttons;

	}

	/**
	 * Le bouton d'un état vers le panneau donné, « + À faire » ou « + Fait » : celui d'une colonne des Colonnes
	 * (V57), celui du Temps de travail, qui ouvre Fait sur son jour et sa personne (retours 291 et 293), et ceux
	 * de la fiche d'une série du plan d'assolement.
	 */
	public static function getButtonTo(string $url, string $status): string {

		return '<a href="'.encode($url).'" class="btn btn-outline-primary">'.\Asset::icon('plus-lg').' '.\series\TaskUi::p('status')->values[$status].'</a>';

	}

	/**
	 * « + Récolté », après « + Fait » sur la Semaine, le Jour et l'Année (retour 27) : une récolte se saisit au pavé,
	 * sur la culture ou l'espèce cherchée (`harvestWeek:opener`), et l'écran la reçoit comme une intervention faite.
	 * Seulement là où la page a dit qu'on récolte (`canHarvestDone`).
	 */
	public static function getHarvestButton(\structure\Structure $eStructure, string $page, string $week, string $class): string {

		if($eStructure['canHarvestDone'] === FALSE) {
			return '';
		}

		$url = HarvestKeypadUi::urlOpener($eStructure, $page, [
			'screen' => $week,
			'week' => $week,
		]);

		return '<a data-url="'.encode($url).'" onclick="PlanningTask.harvestDone(this)" class="btn '.$class.'">'.\Asset::icon('plus-lg').' '.s("Récolté").'</a>';

	}

	/**
	 * Les mêmes gestes dans l'état vide d'un écran sans aucune intervention, dont la rangée des outils est retirée
	 * (R-Retours-0410, point 18) : un bouton de `util-block-empty` par état que la semaine peut créer, l'état se
	 * fixant à l'ouverture du panneau (piste F de R-CreationRapide). « + À faire » est le plein de l'état vide et
	 * « + Fait » son second geste, en contour : les deux ne s'excluent pas, on peut ajouter l'un puis l'autre, et
	 * « + À faire » garde le plein que « + Fait » soit offert ou non. Les liens seuls, que
	 * `\main\DesignUi::getBlockEmpty()` pose dans `util-buttons`.
	 */
	public static function getEmptyButton(\structure\Structure $eStructure, string $page, string $week, array $canCreateByStatus, ?string $view = NULL): string {

		$h = '';

		foreach($canCreateByStatus as $status => $canCreate) {

			if($canCreate) {
				$h .= '<a href="'.encode(self::url($eStructure, $page, $week, status: $status, view: $view)).'" class="btn '.match($status) {
					\series\Task::TODO => 'btn-primary',
					\series\Task::DONE => 'btn-outline-primary',
				}.'">'.\Asset::icon('plus-lg').' '.\series\TaskUi::p('status')->values[$status].'</a>';
			}

			if($canCreate and $status === \series\Task::DONE) {
				$h .= self::getHarvestButton($eStructure, $page, $week, 'btn-outline-primary');
			}

		}

		return $h;

	}

	/**
	 * Le panneau, ouvert sur un état, fait ou à faire, que son titre dit et qui ne se change plus : il part en champ
	 * caché, et seuls les champs de cet état sont rendus. L'action se choisit d'abord, en pastille ou par la recherche
	 * (`getActionField()`), et le reste du formulaire attend ce choix (R-SaisieEtapes). Posée d'avance, par le « + »
	 * d'un bloc ou le registre phytosanitaire, elle arrive choisie et se rechoisit d'un clic ; la page d'une série
	 * qui la pose la fixe, et elle part alors en champ caché avec sa catégorie.
	 *
	 * « Quand » vient juste au-dessus de la récolte et du temps (retour 258), la semaine puis le jour (`getWhen()`).
	 * Faite, l'intervention prend le temps de chaque personne (retour 245), et une récolte sa quantité (retour 258) ;
	 * à faire, son temps prévu et sa répétition.
	 *
	 * Sous « Espèce ou série », « Partagé » puis les champs de l'ancien formulaire qui dépendent des séries
	 * choisies (`getShared()`, `getFields()`, retour 256). « Méthodes de travail » et « Matériel nécessaire »
	 * (`getWorkFields()`, retour 255) viennent sous le temps : ils valent pour Fait comme pour À faire.
	 *
	 * @param string $page La page dont les routes ouvrent le panneau, ou `placeSheet`, `seriesSheet` et `treatment` quand il
	 *   s'ouvre depuis la fiche d'une planche, la page d'une série ou le registre phytosanitaire, qui reçoit alors
	 *   l'envoi (`getCreateUrl()`).
	 * @param string $week La semaine de l'écran, que le panneau réémet pour que la réponse le dessine.
	 * @param string $when La semaine de l'intervention, celle de l'écran à l'ouverture.
	 * @param array $weeks Les semaines proposées en pastilles (`TaskCreateLib::getWeeks()`).
	 * @param \series\Task $eTask L'intervention du panneau et son action, vide quand elle se cherche.
	 * @param \Collection $cActionShortcut Les actions fréquentes en pastilles sous le champ (`TaskCreateLib::getShortcuts()`).
	 * @param string $status L'état du panneau (`TaskCreateLib::getStatus()`).
	 * @param array $days Les sept jours de `$when` (`TaskCreateLib::getDays()`).
	 * @param \Collection $cUserTime Les personnes du temps d'une intervention faite (`TaskCreateLib::getTimeUsers()`), aucune
	 *   sans suivi du temps : Fait n'a alors que le jour et la description.
	 * @param ?string $current La semaine que l'Année affiche, réémise telle quelle.
	 * @param array $post Les champs que la page réémet pour répondre par l'écran que l'on regarde, la personne et
	 *   le jour ouvert de la fiche de temps.
	 */
	public function create(\structure\Structure $eStructure, string $page, string $week, string $when, array $weeks, \series\Task $eTask, \work\Category $eCategoryAction, \Collection $cActionShortcut, ?string $date, string $status, array $days, \Collection $cUserTime = new \Collection(), ?string $current = NULL, array $post = []): \Panel {

		$form = new \util\FormUi();

		$eAction = $eTask['action'];
		$eSeries = $eTask['series'];

		$h = $form->hidden('id', $eStructure);
		$h .= $form->hidden('week', $week);
		$h .= $form->hidden('status', $status);

		if($current !== NULL) {
			$h .= $form->hidden('current', $current);
		}

		foreach($post as $name => $value) {
			$h .= $form->hidden($name, $value);
		}

		if($eSeries->notEmpty() and $eAction->notEmpty()) {

			$h .= $form->hidden('action', $eAction);
			$h .= $form->hidden('category', $eCategoryAction);

		} else {
			$h .= self::getActionField($form, $eStructure, $when, $cActionShortcut, $eAction, $eCategoryAction);
		}

		// Le reste du formulaire est rendu, caché tant que l'action n'est pas choisie, et `PlanningTaskAction.fold()`
		// le montre. Caché sans être désactivé : l'envoi sans action est refusé par le serveur (`Task::action.check`).
		$h .= '<div'.($eAction->empty() ? ' class="hide"' : '').' data-planning-task-create-rest>';

		if($eSeries->notEmpty()) {
			$h .= self::getCultivationsChosen($form, $eTask['cCultivationChosen']);
		} else {
			$h .= self::getCultivationField($form, $eStructure, $when, $eTask);
		}

		$h .= self::getShared();

		$h .= self::getFields($form, $eTask);

		$h .= $form->group(
			s("Quand").match($status) {
				\series\Task::DONE => \util\FormUi::asterisk(),
				\series\Task::TODO => '',
			},
			self::getWhenWrapper($eStructure, $status, $this->getWhen($eStructure, $weeks, $when, $days, $date, $status)).
			match($status) {
				\series\Task::DONE => '',
				\series\Task::TODO => self::getUnplanned($form, NULL, repeat: TRUE)
			},
			['data-wrapper' => 'when day planned plannedWeek plannedDate done']
		);

		// Répéter se déplie sous « Quand » par son lien, l'intervention neuve ne se répétant pas le plus souvent
		// (R-SaisieIntervention, A). À faire, le lien suit « Non planifié » (`getUnplanned()`). Faite, il n'y a pas
		// de case et le lien vient dans une ligne de liens, que partagent les compléments d'un traitement : chaque
		// occurrence naît faite, au même jour de la semaine et sans temps de travail, y compris dans les semaines à
		// venir (`TaskLib::createFromRepeat()`, décidé le 2026-12-16).
		if($status === \series\Task::DONE) {
			$h .= $form->group(content: \main\DesignUi::getFoldLinks(
				\main\DesignUi::getFoldLink('repeat', s("Répéter")),
				new \series\TaskUi()->getTreatmentComplementsLink($eTask)
			));
		}

		$h .= \main\DesignUi::getFoldLinked('repeat', $form->group(
			s("Répéter"),
			'<div class="planning-create-repeat">'.
				$form->select('frequency', \series\RepeatUi::p('frequency')->values, NULL, ['placeholder' => s("Une seule fois")]).
				'<div class="planning-create-repeat-stop">'.
					'<span class="util-label">'.s("jusqu'à").'</span>'.
					$form->week('stop').
				'</div>'.
			'</div>',
			['data-wrapper' => 'frequency stop repeatMaster']
		));

		// Les heures disent le moment du traitement : elles se saisissent après le jour.
		$h .= match($status) {
			\series\Task::DONE => new \series\TaskUi()->getTreatmentComplementsLinked($form, $eTask),
			\series\Task::TODO => new \series\TaskUi()->getTreatmentComplements($form, $eTask)
		};

		if($status === \series\Task::DONE) {
			$h .= '<div data-planning-task-create-time>'.$this->getTime($form, $cUserTime, $eTask['timeOnline']).'</div>';
		}

		if($status === \series\Task::TODO and $eStructure->hasTime()) {

			$h .= $form->group(
				s("Temps prévu"),
				new HarvestEntryUi()->getTimeExpectedField($form, $eTask['timeExpected']),
				['data-wrapper' => 'timeExpected']
			);

		}

		$h .= self::getWorkFields($form, $eTask);

		$h .= $form->dynamicGroup($eTask, 'description', function(\PropertyDescriber $d) {
			$d->label = s("Description");
		});

		$h .= $form->group(
			content: $form->submit(s("Ajouter l'intervention"))
		);

		$h .= '</div>';

		// Ouvert depuis la page d'une série, le panneau en reprend l'en-tête, où la série est dite et ne se choisit
		// plus. Le titre suit l'action, qui fait d'une intervention une récolte : `PlanningTaskAction.fold()` prend
		// l'un ou l'autre des deux titres posés sur le panneau.
		if($eSeries->notEmpty()) {
			$subTitle = \series\SeriesUi::getPanelHeader($eSeries);
		} else {
			$subTitle = NULL;
		}

		return new \Panel(
			id: 'panel-planning-task-create',
			title: new \series\TaskUi()->getCreateTitle(new \series\Task(['action' => $eAction, 'status' => $status])),
			subTitle: $subTitle,
			dialogOpen: $form->openAjax(self::getCreateUrl($page), ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			attributes: [
				'data-planning-task-create-title' => \series\TaskUi::getCreateTitleByStatus($status, FALSE),
				'data-planning-task-create-title-harvest' => \series\TaskUi::getCreateTitleByStatus($status, TRUE),
			]
		);

	}

	/**
	 * « Espèce ou série », dont les choix redessinent variété, calibre et « Partagé » (`PlanningTaskChoice`). Une
	 * action hors culture la refuse (`TaskCreateLib::prepare()`) : son `fieldset` est alors caché et désactivé
	 * (`PlanningTaskAction.toggle()`).
	 */
	protected static function getCultivationField(\util\FormUi $form, \structure\Structure $eStructure, string $when, \series\Task $eTask): string {

		return '<fieldset class="planning-task-create-for" data-planning-task-create-cultivation>'.$form->group(
			TaskQueryUi::getLabel($eTask['query']),
			$form->dynamicField(new \series\Task(['cultivation' => new \series\Cultivation()]), 'cultivation', function(\PropertyDescriber $d) use($eStructure, $when, $eTask) {

				$d->prepend = \Asset::icon('flower2');
				$d->field = 'autocomplete';
				$d->multiple = TRUE;
				$d->placeholder = TaskQueryUi::getPlaceholder($eTask['query']);
				$d->attributes = [
					'data-planning-task-escape' => 'true',
					'data-planning-task-query' => 'true',
					'data-planning-task-exclude' => 'true',
					'data-planning-task-choice' => 'true',
				];
				$d->autocompleteUrl = '/planning/taskDay:query';
				$d->autocompleteBody = [
					'id' => $eStructure['id'],
					'week' => $when,
				];

				if($eTask['query']['head']) {
					$d->autocompleteHead = TaskQueryUi::getHead($eTask['query']);
				}
				$d->autocompleteKeepQuery = TRUE;
				// « Plus d'options » du « + » pose aussi une espèce hors série (`TaskCreateLib::buildFromEntry()`).
				$d->autocompleteResults = fn(\series\Cultivation|\plant\Plant $e) => ($e instanceof \plant\Plant) ? TaskQueryUi::getPlant($e) : TaskQueryUi::getCultivation($e);
				$d->autocompleteDefault = $eTask['cCultivationChosen'];

				// Des cultures posées d'office n'émettent pas `autocompleteUpdate` : variété, calibre et « Partagé »
				// se demandent au rendu, sans quoi le panneau changerait de forme au premier geste. `onrender`
				// remplace celui de `FormUi::autocomplete()`, qui démarre le champ : le reprendre.
				if($eTask['cCultivationChosen']->notEmpty()) {
					$d->attributes['onrender'] = 'AutocompleteField.start(this); PlanningTaskChoice.update(this);';
				}

			}),
			['data-wrapper' => 'cultivation plant']
		).'</fieldset>';

	}

	/**
	 * Les cultures d'un panneau ouvert depuis la page d'une série, qui ne se choisissent pas : elles partent cachées,
	 * dans une liste que `PlanningTaskChoice` lit comme celle d'« Espèce ou série », pour demander au rendu leurs
	 * variétés, calibres et « Partagé ».
	 */
	protected static function getCultivationsChosen(\util\FormUi $form, \Collection $cCultivation): string {

		$id = 'planning-task-create-cultivations';

		$h = '<div id="'.$id.'">';
			foreach($cCultivation as $eCultivation) {
				$h .= $form->hidden('cultivation[]', $eCultivation);
			}
		$h .= '</div>';

		$h .= $form->hidden(NULL, NULL, [
			'data-planning-task-choice' => 'true',
			'data-autocomplete-items' => $id,
			'onrender' => 'PlanningTaskChoice.update(this);',
		]);

		return $h;

	}

	/**
	 * Où poste le panneau : la page d'où il s'ouvre, qui redessine ce que l'on regarde, ou la fiche d'une série du
	 * plan d'assolement (`placeSheet`) ou la page d'une série (`seriesSheet`), qui se redessinent, ou le registre
	 * phytosanitaire (`treatment`), qui se recharge.
	 */
	private static function getCreateUrl(string $page): string {

		return match($page) {
			'taskWeek', 'taskDay', 'taskYear', 'timeDay' => '/planning/'.$page.':doCreate',
			'placeSheet' => '/series/place:doCreate',
			'seriesSheet' => '/series/task:doCreateSheet',
			'treatment' => '/toolbox/treatment:doCreate'
		};

	}

	/**
	 * « Partagé » de l'ancien formulaire (retour 256), sous « Espèce ou série » : pour chaque culture choisie dont la
	 * série en compte plusieurs, la culture, choisie d'office, ou l'intervention de la série. Le conteneur est vide
	 * jusqu'au premier choix, que `PlanningTaskChoice` envoie à `taskDay:getCultivationFields`.
	 */
	public static function getShared(): string {

		return '<div data-ref="shared"></div>';

	}

	/**
	 * Le contenu de « Partagé », la réponse de `taskDay:getCultivationFields` : un choix par culture partageable
	 * (`TaskCreateLib::getNewForChoices()`), sous le nom de sa série, en une colonne comme dans l'ancien formulaire : la
	 * vignette de la culture abaisse la ligne de base de son libellé, que « Partagé » n'a pas. Une récolte n'est jamais
	 * partagée, comme dans l'ancien formulaire, et une action hors culture refuse la culture elle-même
	 * (`TaskCreateLib::prepare()`, `cultivation.category`) : le `fieldset` est alors caché et désactivé, et ne poste
	 * rien (`PlanningTaskAction.toggle()`).
	 */
	public static function getSharedFields(\util\FormUi $form, \series\Task $eTask): string {

		if($eTask['cCultivationShared']->empty()) {
			return '';
		}

		$harvest = ($eTask['action']->notEmpty() and $eTask['action']['fqn'] === ACTION_RECOLTE);
		$culture = ($eTask['category']->notEmpty() and $eTask['category']['fqn'] === CATEGORIE_CULTURE);
		$outside = ($eTask['category']->notEmpty() and $culture === FALSE);
		$hidden = ($harvest or $outside);

		$h = '<fieldset class="planning-task-create-for'.($hidden ? ' hide' : '').'" data-planning-task-create-shared'.($hidden ? ' disabled' : '').'>';

			foreach($eTask['cCultivationShared'] as $eCultivation) {

				$h .= $form->group(
					encode($eCultivation['series']['name']),
					$form->radios('shared['.$eCultivation['id'].']', [
						0 => \plant\PlantUi::getVignette($eCultivation['plant'], '2rem').' '.encode($eCultivation['plant']['name']),
						1 => s("Partagé"),
					], 0, [
						'required' => TRUE,
					])
				);

			}

		$h .= '</fieldset>';

		return $h;

	}

	/**
	 * Les champs de « Nouvelle intervention » repris de l'ancien formulaire, dans son ordre, sous « Espèce ou
	 * série » :
	 * - variété et calibre, qui dépendent des choix d'« Espèce ou série » : leurs conteneurs sont vides jusqu'au
	 *   premier choix (`PlanningTaskChoice`). Une action hors culture refuse la culture que la variété précise : son
	 *   `fieldset` est alors caché et désactivé. Sans action, rien n'est encore refusé et il reste ouvert ;
	 * - le produit ou les intrants, la fertilisation et le traitement (retour 256), qui ne valent que pour une action
	 *   de culture : hors culture, leur `fieldset` est caché et désactivé, et ne poste rien.
	 * « Méthodes de travail » et « Matériel nécessaire » viennent plus bas, sous les champs du statut
	 * (`getWorkFields()`). Ceux qui dépendent de l'action sont rendus pour celle de `$eTask`
	 * (`TaskCreateLib::getNew()`), et `PlanningTaskAction.fields()` les redessine ou les montre quand elle change.
	 */
	public static function getFields(\util\FormUi $form, \series\Task $eTask): string {

		$uiTask = new \series\TaskUi();

		$culture = ($eTask['category']->notEmpty() and $eTask['category']['fqn'] === CATEGORIE_CULTURE);
		$outside = ($eTask['category']->notEmpty() and $culture === FALSE);

		$h = '<fieldset class="planning-task-create-for'.($outside ? ' hide' : '').'" data-ref="variety" data-planning-task-create-variety'.($outside ? ' disabled' : '').'></fieldset>';

		$h .= '<div data-ref="size"></div>';

		$h .= '<fieldset class="planning-task-create-for'.($culture ? '' : ' hide').'" data-planning-task-create-culture'.($culture ? '' : ' disabled').'>';
			$h .= $uiTask->getProductsGroup($form, $eTask);
			$h .= $uiTask->getFertilizerField($form, $eTask);
			$h .= $uiTask->getTreatmentField($form, $eTask, 'choice');
		$h .= '</fieldset>';

		return $h;

	}

	/**
	 * « Méthodes de travail » et « Matériel nécessaire » (retour 255), sous les champs du statut (DI) : vides quand
	 * l'action n'en propose pas, `PlanningTaskAction.fields()` les redessine quand elle change.
	 */
	public static function getWorkFields(\util\FormUi $form, \series\Task $eTask): string {

		$uiTask = new \series\TaskUi();

		return $uiTask->getMethodsGroup($form, $eTask).
			$uiTask->getToolsGroup($form, $eTask);

	}

	/**
	 * La variété, la réponse de `taskDay:getCultivationFields` (R-SaisieIntervention, A) : repliée sur « Toutes »,
	 * que l'intervention neuve vaut toujours.
	 */
	public static function getVariety(\util\FormUi $form, \series\Task $eTask): string {

		return new \series\TaskUi()->getVarietyFold($form, $eTask, $eTask['cVariety'], s("Toutes"), $eTask['varietiesIntersect']);

	}

	/**
	 * Le calibre de récolte (retour 256), la réponse de `taskDay:getCultivationFields` : quand l'espèce choisie a des
	 * calibres, caché hors récolte comme dans l'ancien formulaire (`TaskUi::getHarvestSizeField()`).
	 */
	public static function getSize(\util\FormUi $form, \series\Task $eTask): string {

		if($eTask['cSize']->empty()) {
			return '';
		}

		return new \series\TaskUi()->getHarvestSizeField($form, $eTask);

	}

	/**
	 * « Quand » (piste A de R-CreationQuand) : un onglet par semaine proposée, relative à la semaine en cours
	 * (`TaskCreateLib::getWeeks()`), puis « Autre… », qui ouvre le calendrier des saisons de la structure, et sous
	 * l'onglet choisi le tiroir des jours de sa semaine (`util-week-picker`). Une semaine sans onglet prend celui
	 * d'« Autre… », renommé d'après elle. La semaine part dans le champ caché `when`, le jour dans `day`, vide pour
	 * « Non défini » (`PlanningTaskCreateDay`, `planning.js`), et `taskDay:getWhen` redessine le tout quand la
	 * semaine change (`PlanningTaskCreateWhen`).
	 *
	 * À faire, « Non défini » ouvre le tiroir, comme la colonne du Jour. Faite, l'intervention a un jour qui n'est
	 * pas à venir (retour 258) : les jours à venir sont grisés (`is-disabled`).
	 *
	 * « Modifier une intervention » (`$property`) poste la semaine et le jour sous les noms que lisent `Task::planned`
	 * et `Task::done`, et sa date ne part pas sans jour, la semaine seule étant alors retenue. Une intervention non
	 * planifiée (`$unplanned`, la case de `getUnplanned()`) s'y ouvre sans onglet choisi, tiroir caché, et ne poste
	 * ni semaine ni jour.
	 *
	 * @param ?string $property `planned` ou `done` pour « Modifier une intervention ».
	 * @param bool $unplanned « Non planifié » choisi, l'intervention à faire n'ayant pas de semaine.
	 */
	public function getWhen(\structure\Structure $eStructure, array $weeks, string $when, array $days, ?string $date, string $status, ?string $property = NULL, bool $unplanned = FALSE): string {

		$form = new \util\FormUi();

		if($property === NULL) {

			$h = $form->hidden('when', $when);
			$h .= $form->hidden('day', $date ?? '', ['data-planning-task-create-date' => 'true']);

		} else {

			$h = $form->hidden($property.'[week]', $when, $unplanned ? ['disabled'] : []);
			$h .= $form->hidden($property.'[date]', $date ?? '', ['data-planning-task-create-date' => 'optional'] + (($date === NULL or $unplanned) ? ['disabled'] : []));

		}

		$picker = '<div class="util-week-picker">';

			$picker .= '<div class="util-week-picker-weeks">';

				foreach($weeks as $week => $position) {
					$picker .= $this->getWeek(self::getWeekName($position), $week, ($week === $when and $unplanned === FALSE), 'data-planning-task-create-week="'.$week.'"');
				}

				$picker .= $this->getWeekOther($when, (array_key_exists($when, $weeks) or $unplanned) === FALSE);

				$picker .= '<div class="dropdown-list dropdown-list-minimalist">';
					$picker .= \util\FormUi::weekSelector(
						(int)week_year($when),
						onclickWeeks: 'PlanningTaskCreateWhen.select(\'__CURRENT__\')',
						defaultWeek: $when,
						minYear: $eStructure->conf(\map\Configuration::class)->getFirstValidSeason(),
						maxYear: $eStructure->conf(\map\Configuration::class)->getLastValidSeason(),
						// Aucun jour d'une semaine à venir ne peut porter Fait.
						maxWeek: match($status) {
							\series\Task::TODO => NULL,
							\series\Task::DONE => \Clock::week(),
						}
					);
				$picker .= '</div>';

			$picker .= '</div>';

			$choices = '';

			if($status === \series\Task::TODO) {
				$choices .= \main\DesignUi::getDayNone($date === NULL, ['data-planning-task-create-day' => '']);
			}

			foreach($days as $dateListed => $day) {

				$states = [];

				if($day['today']) {
					$states[] = 'today';
				}

				if($dateListed === $date) {
					$states[] = 'selected';
				}

				if($status === \series\Task::DONE and $day['done'] === FALSE) {
					$states[] = 'disabled';
				}

				$choices .= \main\DesignUi::getDay($dateListed, NULL, $states, link: ['data-planning-task-create-day' => $dateListed]);

			}

			$picker .= \main\DesignUi::getDays($choices, 'picker', class: $unplanned ? 'hide' : '');

		$picker .= '</div>';

		$h .= $picker;

		return $h;

	}

	/**
	 * « Non planifié » sous « Quand » d'une intervention à faire (retours du 31/10), hors du conteneur que
	 * `taskDay:getWhen` redessine. Cochée, la case retire la semaine et le jour, et cache « Répéter », une
	 * répétition partant d'une semaine ; une semaine choisie la décoche (`PlanningTaskCreateUnplanned`). À la
	 * création, elle poste `unplanned`, et dans « Modifier une intervention » elle retire `planned[week]` et
	 * `planned[date]`.
	 *
	 * À la création, le lien « Répéter » la suit sur sa ligne (`$repeat`, retour du 31/10). Il déplie son groupe par le
	 * geste de util-fold-links (`MainFold`), sans en prendre la ligne ni la tête : la feuille retire le groupe d'une
	 * ligne de liens quand son dernier lien s'ouvre, et ce groupe-ci est « Quand ».
	 */
	public static function getUnplanned(\util\FormUi $form, ?string $property, bool $unplanned = FALSE, bool $repeat = FALSE): string {

		$h = '<div class="planning-task-create-unplanned">';

			$h .= $form->checkbox(($property === NULL) ? 'unplanned' : NULL, '1', [
				'checked' => $unplanned,
				'data-planning-task-create-unplanned' => 'true',
				'callbackLabel' => fn(string $input) => $input.' '.s("Non planifié")
			]);

			if($repeat) {

				\Asset::js('main', 'fold.js');

				$h .= '<span class="planning-task-create-repeat'.($unplanned ? ' hide' : '').'">';
					$h .= '·<a data-fold="repeat">'.s("Répéter").\main\DesignUi::getFoldChevron().'</a>';
				$h .= '</span>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le conteneur de « Quand », que `taskDay:getWhen` remplit à chaque semaine choisie (`PlanningTaskCreateWhen`) :
	 * il porte ce que la route attend, la structure, l'état et, pour « Modifier une intervention », la propriété.
	 */
	public static function getWhenWrapper(\structure\Structure $eStructure, string $status, string $content, ?string $property = NULL): string {

		$h = '<div data-planning-task-create-when data-structure="'.$eStructure['id'].'" data-status="'.$status.'"'.($property === NULL ? '' : ' data-property="'.$property.'"').'>';
			$h .= $content;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nom d'un onglet de semaine de « Quand », d'après sa place par rapport à la semaine en cours
	 * (`TaskCreateLib::getWeeks()`).
	 */
	public static function getWeekName(string $position): string {

		return match($position) {
			'current' => s("Cette semaine"),
			'next' => s("Semaine prochaine"),
			'previous' => s("Semaine dernière"),
		};

	}

	/**
	 * Un onglet de semaine de « Quand » : son nom, puis ses dates. « Quand » d'un rappel le reprend
	 * (`ReminderUi::getWhen()`).
	 */
	/**
	 * Le dernier onglet, qui ouvre le calendrier des semaines : « Autre… », ou la semaine qu'il a prise quand elle
	 * n'a pas d'onglet (`$chosen`). Le chevron dit qu'il s'ouvre et que sa semaine se change (décidé le 2026-11-04).
	 */
	public function getWeekOther(string $week, bool $chosen): string {

		$chevron = ' '.\Asset::icon('chevron-down');

		if($chosen) {
			return $this->getWeek(s("Semaine {value}", week_number($week)).$chevron, $week, TRUE, 'data-dropdown="bottom-start"');
		} else {
			return '<a class="util-week-picker-week util-week-picker-other" data-dropdown="bottom-start"><span>'.s("Autre…").'</span>'.\Asset::icon('chevron-down').'</a>';
		}

	}

	public function getWeek(string $name, string $week, bool $selected, string $attributes): string {

		$h = '<a class="util-week-picker-week'.($selected ? ' selected' : '').'" '.$attributes.'>';
			$h .= '<span class="util-week-picker-week-name">'.$name.'</span>';
			$h .= '<span class="util-week-picker-week-dates">'.\util\DateUi::weekToDays($week, short: TRUE, withYear: FALSE).'</span>';
		$h .= '</a>';

		return $h;

	}

	/**
	 * « Temps de travail » d'une intervention faite, que `taskDay:getWhen` redessine pour les personnes de la
	 * semaine choisie (`TaskCreateLib::getTimeUsers()`). `$timeOnline` est le temps que la personne connectée a
	 * déjà dit dans le « + » (`TaskCreateLib::buildFromEntry()`).
	 */
	public function getTime(\util\FormUi $form, \Collection $cUserTime, ?float $timeOnline = NULL): string {

		if($cUserTime->empty()) {
			return '';
		}

		return $form->group(
			s("Temps de travail"),
			new HarvestEntryUi()->getPeople($form, $cUserTime, timeOnline: $timeOnline),
			['data-wrapper' => 'time timeTeam']
		);

	}

	/**
	 * Le champ « Intervention » de « Nouvelle intervention » (retour 192) :
	 * l'autocomplétion du cadriciel, qui cherche les actions de la structure par `taskDay:queryAction` et
	 * s'ouvre sur toutes. L'action choisie part sous le nom `action`, et sa catégorie, celle sous laquelle
	 * elle a été choisie, dans le champ caché `category`, que `PlanningTaskAction.select()` remplit.
	 *
	 * Sous le champ, les actions les plus fréquentes en pastilles (`getShortcuts()`). Le champ et les pastilles se
	 * replient ensemble sur l'action choisie (`PlanningTaskAction.fold()`), et se rouvrent d'un clic sur elle
	 * (R-SaisieEtapes).
	 *
	 * @param string $when La semaine de l'intervention, que la recherche poste sous `week`, le nom que lit le
	 *   constructeur de `taskDay`.
	 * @param bool $categoryFixed Vrai pour « Modifier une intervention », dont l'action ne quitte pas sa catégorie :
	 *   la recherche la poste et ne cherche que sous elle.
	 */
	public static function getActionField(\util\FormUi $form, \structure\Structure $eStructure, string $when, \Collection $cActionShortcut, \work\Action $eAction, \work\Category $eCategoryAction, bool $categoryFixed = FALSE): string {

		$body = [
			'id' => $eStructure['id'],
			'week' => $when,
		];

		if($categoryFixed) {
			$body['category'] = $eCategoryAction['id'];
		}

		$chosen = $eAction->empty() ? NULL : self::getActionResult($eAction, $eCategoryAction);

		$field = $form->dynamicField(new \series\Task(['action' => $eAction]), 'action', function(\PropertyDescriber $d) use($body, $chosen) {

			// Le describer de `Task::action` est celui des boutons de l'ancien planning : ici, ni liste à lire
			// (`cAction`), les actions venant de la recherche, ni `required` natif, le refus restant celui du
			// serveur (`Task::action.check`), affiché sous le champ comme pour les autres.
			$d->values = [];
			$d->required = FALSE;

			$d->prepend = \Asset::icon('list-task');
			$d->placeholder = s("Tapez un nom d'intervention");
			$d->field = 'autocomplete';
			$d->autocompleteUrl = '/planning/taskDay:queryAction';
			$d->autocompleteBody = $body;
			$d->autocompleteResults = fn() => $chosen;

			// `onrender` remplace celui de `FormUi::autocomplete()`, qui démarre le champ : le reprendre, sinon
			// rien ne se cherche.
			$d->attributes = [
				'data-planning-task-action' => 'true',
				'data-planning-task-escape' => 'true',
				'onrender' => 'PlanningAutocomplete.start(this);',
			];

			if($chosen !== NULL) {
				$d->attributes['data-planning-task-action-chosen'] = json_encode($chosen);
				$d->attributes['onrender'] .= ' PlanningTaskAction.start(this);';
			}

		});

		$h = $form->hidden('category', $eCategoryAction);

		$h .= $form->group(
			s("Intervention").\util\FormUi::asterisk(),
			\main\DesignUi::getFoldField($chosen === NULL ? '' : $chosen['itemHtml'], $field.self::getShortcuts($cActionShortcut), open: $chosen === NULL),
			['data-wrapper' => 'action category']
		);

		return $h;

	}

	/**
	 * Les actions les plus fréquentes en pastilles sous « Intervention », sous un titre de famille de l'omnibox
	 * (R-SaisieEtapes). Une pastille porte le résultat que la recherche rendrait pour elle, et la
	 * choisir remplit le champ comme un choix dans la liste (`planning.js`).
	 */
	protected static function getShortcuts(\Collection $cActionShortcut): string {

		if($cActionShortcut->empty()) {
			return '';
		}

		$h = '<div class="planning-task-create-shortcuts">';
			$h .= '<div class="util-omnibox-family util-omnibox-family-chips">';

				$h .= '<div class="util-omnibox-group">'.s("Les plus fréquentes").'</div>';

				foreach($cActionShortcut as $eAction) {
					$result = self::getActionResult($eAction, $eAction['eCategory']);
					$h .= '<a class="btn btn-sm btn-outline-secondary btn-wrap" data-planning-task-create-shortcut="'.encode(json_encode($result)).'">'.$result['itemHtml'].'</a>';
				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les résultats de `taskDay:queryAction`, rangés comme l'était le menu : chaque catégorie en intitulé, puis
	 * ses actions. Sans rien de tapé, les actions les plus fréquentes passent avant, sous « Fréquentes »
	 * (retour 257), et restent aussi à leur place dans leur catégorie.
	 *
	 * @param \Collection $cCategory Les catégories et leurs actions (`TaskDayLib::getCategoriesForCreate()`).
	 * @param \Collection $cActionFrequent Les actions fréquentes et leur catégorie (`TaskDayLib::getActionsFrequent()`).
	 */
	public static function getActionResults(\Collection $cCategory, \Collection $cActionFrequent): array {

		$results = [];

		if($cActionFrequent->notEmpty()) {

			// La forme de `TaskQueryUi::getTitle()`, qui est propre à « Espèce ou série » : les deux
			// champs ne partagent que le type `title` du cadriciel.
			$results[] = [
				'type' => 'title',
				'itemHtml' => '<div>'.s("Fréquentes").'</div>',
				'itemText' => s("Fréquentes"),
			];

			foreach($cActionFrequent as $eAction) {
				$results[] = self::getActionResult($eAction, $eAction['eCategory']);
			}

		}

		foreach($cCategory as $eCategory) {

			// Pas `TaskQueryUi::getTitle()`, qui pose un libellé de `s()` tel quel : le nom d'une
			// catégorie est saisi par la structure et s'échappe.
			$results[] = [
				'type' => 'title',
				'itemHtml' => '<div>'.encode($eCategory['name']).'</div>',
				'itemText' => $eCategory['name'],
			];

			foreach($eCategory['cAction'] as $eAction) {
				$results[] = self::getActionResult($eAction, $eCategory);
			}

		}

		return $results;

	}

	/**
	 * Une action de la liste, qui porte la catégorie sous laquelle elle est choisie, dit si elle est la récolte et
	 * si cette catégorie est celle des cultures, et porte son `fqn`, comme `data-fqn` dans l'ancien formulaire, que
	 * `PlanningTaskAction.select()` lit, et sa couleur quand elle en a une choisie, que prend le point du champ.
	 */
	private static function getActionResult(\work\Action $eAction, \work\Category $eCategory): array {

		return [
			'value' => $eAction['id'],
			'itemHtml' => \work\ActionUi::getCircle($eAction).encode($eAction['name']),
			'itemText' => $eAction['name'],
			'category' => $eCategory['id'],
			'harvest' => ($eAction['fqn'] === ACTION_RECOLTE),
			'fqn' => $eAction['fqn'],
			'culture' => ($eCategory['fqn'] === CATEGORIE_CULTURE),
			'color' => $eAction->hasColor() ? $eAction['color'] : NULL,
		];

	}

}
?>
