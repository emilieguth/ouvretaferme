<?php
namespace planning;

/**
 * Le pavé de l'écran Récoltes (`main\KeypadUi`) : une feuille par page, que le « + » d'une espèce, d'une série du détail
 * ou d'une case de l'écran par série ouvre sur ce qu'il nomme (`PlanningHarvestKeypad.open()`). Le « + » porte la route
 * qu'OK poste et ce qu'elle reçoit (`getOpener()`). La feuille a la case Récolté et son unité, et la case Mon temps
 * de travail quand le « + » la demande. L'unité est un bouton à droite de Récolté, qui passe à l'unité suivante ; la
 * touche sous elle ajoute une personne au temps, et la saisie détaillée, sous les cases, porte le temps de chaque
 * personne puis, dans le pli « Plus de détails », ce que le tiroir d'ajout saisissait, retiré depuis le 2026-12-08 ;
 * ± retire, jusqu'à ce que le jour a récolté.
 */
class HarvestKeypadUi extends \main\KeypadUi {

	/**
	 * Le `data-dropdown-id` de la touche de la personne, que la liste de la saisie détaillée reprend suivi de `-list`
	 * (`HarvestEntryUi::getTimeAdd()`).
	 */
	const TEAM = 'planning-harvest-keypad-team';

	/**
	 * `PlanningHarvestKeypad` prolonge `MainKeypad` : son script vient après celui du socle, et hors de planning.js, que
	 * des écrans sans pavé chargent aussi.
	 */
	public function __construct() {

		parent::__construct();

		// Hors des Récoltes, le pavé arrive avec la réponse de `harvestWeek:opener` : ses feuilles viennent avec lui
		\Asset::css('planning', 'planning.css');
		\Asset::js('planning', 'planning.js');
		\Asset::js('planning', 'harvestKeypad.js');

	}

	/**
	 * La feuille, vide : `PlanningHarvestKeypad.open()` y pose le nom, le jour, la vignette, l'unité et les champs cachés
	 * du « + » touché. Son formulaire poste vers la route du « + », et la réponse la referme. `$eUserOnline` est la
	 * personne dont la case Mon temps de travail porte la vignette.
	 */
	public function getSheet(\user\User $eUserOnline): string {

		// Sur une colonne : la saisie détaillée, chargée dans ce formulaire, pose chaque libellé au-dessus de son champ
		$form = new \util\FormUi(['columns' => 1]);

		// La touche OK dit si elle ajoute au jour ou si elle remplace ce qu'il porte (retour 88, `PlanningHarvestKeypad.open()`)
		$h = '<div class="util-sheet util-sheet-modal-sm-up" id="planning-harvest-keypad" onrender="PlanningHarvestKeypad.init(this)" data-keypad-ok-add="'.s("Ajouter").'" data-keypad-ok-replace="'.s("Remplacer").'" hidden>';
			$h .= '<div class="util-sheet-scrim" onclick="PlanningHarvestKeypad.close()"></div>';
			$h .= '<div class="util-sheet-panel" tabindex="-1">';
				$h .= '<div class="util-sheet-grab"></div>';
				$h .= '<div class="util-sheet-head">';
					$h .= '<span class="planning-harvest-keypad-vignette" data-keypad-vignette></span>';
					$h .= '<div class="planning-harvest-keypad-title">';
						$h .= '<h3 class="text-break" data-keypad-name></h3>';
						$h .= '<span class="planning-harvest-keypad-series util-annotation" data-keypad-series></span>';
						$h .= '<span class="util-annotation" data-keypad-day></span>';
					$h .= '</div>';
					$h .= '<a class="util-sheet-close" onclick="PlanningHarvestKeypad.close()">'.\Asset::icon('x-lg').'</a>';
				$h .= '</div>';
				$h .= '<div class="util-sheet-body util-sheet-body-inset">';

					// Le choix de la semaine et du jour d'un pavé ouvert hors d'une ligne (`getPick()`), sur toute la largeur : la
					// tête, que partagent le titre et la croix, ne tient pas les sept jours
					$h .= '<div class="planning-harvest-keypad-pick" data-keypad-pick hidden></div>';

					$h .= $form->openAjax('', ['class' => 'util-keypad planning-harvest-keypad']);

						$h .= '<div class="planning-harvest-keypad-posted"></div>';
						$h .= $form->hidden('harvestUnit', NULL, ['data-keypad-unit-value' => '']);
						// Les caisses choisies partent en kilos avec `crate` (`HarvestWeekLib::buildCrate()`)
						$h .= $form->hidden('crate', 1, ['disabled' => TRUE, 'data-keypad-crate-value' => '']);
						$h .= $form->hidden('keypad', 1);

						$h .= '<div class="util-keypad-fields">';
							// Récolté et Mon temps de travail sur trois colonnes, l'unité et la personne dans la quatrième, le poids
							// d'une caisse dans la troisième, Récolté réduit aux deux premières : une case large du socle, que le
							// package range sur sa grille
							$h .= '<div class="util-keypad-field-wide planning-harvest-keypad-grid">';
								$h .= self::getField(
									s("Récolté"),
									'<div class="util-keypad-group">'.
										$form->number('harvestMore', NULL, ['class' => 'util-keypad-input', 'step' => 0.01, 'placeholder' => '0', 'data-keypad-number' => '']).
										// L'unité dans la case, comme « min » dans celle du temps (retour 43) : le bouton à droite la change
										'<span class="util-keypad-unit" data-keypad-unit-label></span>'.
									'</div>',
									'planning-harvest-keypad-quantity',
									['data-wrapper' => 'harvestMore', 'data-keypad-quantity' => '']
								);
								// L'unité, à droite de Récolté, de la forme d'une touche : un clic passe à l'unité suivante du « + »
								// (décidé le 2026-12-08)
								$h .= '<button type="button" class="btn btn-lg btn-neutral-secondary planning-harvest-keypad-unit" data-keypad-unit onmousedown="event.preventDefault()" onclick="PlanningHarvestKeypad.nextUnit()"></button>';
								// Les minutes de la personne connectée, que la colonne Temps des deux écrans demande : la case reste
								// celle du pavé dans la saisie détaillée (retour 44, 2026-12-08)
								$h .= self::getTimeField(
									$form,
									s("Mon temps de travail"),
									$eUserOnline,
									'time',
									NULL,
									['data-keypad-time' => '', 'disabled' => ''],
									'planning-harvest-keypad-time hide',
									['data-wrapper' => 'time', 'data-keypad-time-field' => '']
								);
								// La personne, à droite de Mon temps de travail, de la forme de l'unité : elle ouvre la liste de l'équipe, venue
								// avec la saisie détaillée, et la personne choisie prend sa ligne sous les durées (décidé le 2026-12-12).
								// Cachée tant que la liste n'est pas là (`PlanningHarvestKeypad.team()`). Au téléphone, la liste en plein
								// écran se referme par l'`id` de son bouton (`Lime.Dropdown.close()`)
								$h .= '<button type="button" class="btn btn-lg btn-only-icon btn-neutral-secondary planning-harvest-keypad-team hide" id="'.self::TEAM.'" data-dropdown="bottom-end" data-dropdown-id="'.self::TEAM.'" onmousedown="event.preventDefault()">'.\Asset::icon('person-plus').'<span class="util-icon-name">'.s("Ajouter une personne").'</span></button>';
								// Le poids d'une caisse, dans la rangée de Récolté, les caisses choisies : d'emblée pour une espèce qui n'en a
								// pas, avec le pli « Plus de détails » pour le changer (`PlanningHarvestKeypad.crate()`, décidé le 2026-12-08)
								$h .= self::getField(
									// Court, pour tenir dans sa colonne à 360 : la case dit kg à droite du nombre
									s("Une caisse"),
									'<div class="util-keypad-group">'.
										$form->number('crateWeight', NULL, ['class' => 'util-keypad-input', 'step' => 0.01, 'placeholder' => '0', 'data-keypad-crate-weight' => '', 'disabled' => '']).
										'<span class="util-keypad-unit">'.s("kg").'</span>'.
									'</div>',
									'planning-harvest-keypad-crate hide',
									['data-wrapper' => 'crateWeight', 'data-keypad-crate-field' => '', 'data-crate-plural' => s("caisses"), 'data-crate-unit' => s("caisses de {value} kg", '{value}')]
								);
								$h .= self::getTimeSteps('data-keypad-time-steps');
							$h .= '</div>';
						$h .= '</div>';

						// La saisie détaillée, chargée à l'ouverture (`HarvestEntryUi::getKeypadDetail()`), vide pavé fermé
						$h .= '<div class="planning-harvest-keypad-detail" data-keypad-detail></div>';

						// Sans touche de la quatrième colonne : OK tient les trois rangs du bas (retour 44)
						$h .= $this->getKeys('PlanningHarvestKeypad', ok: s("Ajouter"));

					$h .= $form->close();

				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une case du temps d'une personne, en minutes : Mon temps de travail, et le temps de chaque personne de la saisie
	 * détaillée, qui se saisit de la même façon (retour 92, `HarvestEntryUi::getKeypadTimeWindow()`). La vignette de la
	 * personne précède la valeur. « ? » tant qu'aucun temps n'est saisi (retour 44, 2026-12-08). Les chiffres se lisent
	 * en heures, les deux derniers étant les minutes (retour 82) : 1, 3, 0 se lit « 1 h 30 »
	 * (`PlanningHarvestKeypad.readHours()`), sans « min » à leur suite. `$value` est en chiffres, `$input` complète le champ,
	 * ses classes après celles de la case, et peut remplacer « ? » par une autre valeur indicative.
	 */
	public static function getTimeField(\util\FormUi $form, string $label, \user\User $eUser, ?string $name, ?string $value, array $input, string $class, array $attributes): string {

		$attributes['data-keypad-hours'] = s("{hours} h {minutes}", ['hours' => '{hours}', 'minutes' => '{minutes}']);

		// La classe du package porte la sélection des chiffres que cache leur lecture en heures (planning.css)
		$input['class'] = 'util-keypad-input planning-harvest-keypad-hours-input'.(isset($input['class']) ? ' '.$input['class'] : '');

		return self::getField(
			$label,
			'<span class="planning-harvest-keypad-who">'.\user\UserUi::getVignette($eUser, '1.25rem').'</span>'.
			'<div class="util-keypad-group">'.
				$form->number($name, $value, $input + ['step' => 1, 'min' => 0, 'placeholder' => '?']).
				'<span class="util-keypad-unit planning-harvest-keypad-minutes">'.s("min").'</span>'.
			'</div>',
			'planning-harvest-keypad-hours'.($class === '' ? '' : ' '.$class),
			$attributes
		);

	}

	/**
	 * Les durées toutes faites sous une case du temps (`getTimeField()`) : chacune ajoute ses minutes au temps saisi, et
	 * la dernière touche retire le dernier ajout (retour 82, `PlanningHarvestKeypad.addTime()`). Un groupe du socle,
	 * comme les pas d'une durée (`DurationUi::getStepped()`), de 5 minutes à une heure (retour 89, « vire 10min ajoute
	 * +1h »). `$attribute` dit à qui elles sont : Mon temps, cachées avec sa case jusqu'à ce que le « + » la demande
	 * (`PlanningHarvestKeypad.showTime()`), ou une personne de la saisie détaillée.
	 */
	public static function getTimeSteps(string $attribute): string {

		$h = '<div class="btn-group planning-harvest-keypad-steps'.($attribute === 'data-keypad-time-steps' ? ' hide' : '').'" '.$attribute.' onmousedown="event.preventDefault()">';

			foreach([5 => s("+{value} min", 5), 15 => s("+{value} min", 15), 30 => s("+{value} min", 30), 60 => s("+{value}h", 1)] as $minutes => $label) {
				$h .= '<button type="button" class="btn btn-outline-primary planning-harvest-keypad-step" onclick="PlanningHarvestKeypad.addTime(this, '.$minutes.')">'.$label.'</button>';
			}

			$h .= '<button type="button" class="btn btn-outline-primary btn-only-icon planning-harvest-keypad-step" data-keypad-time-undo onclick="PlanningHarvestKeypad.undoTime(this)" disabled>'.\Asset::icon('arrow-counterclockwise').'</button>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le « + » qui ouvre le pavé. `$name` et `$day` titrent la feuille, `$series` (en HTML) y nomme la série sous
	 * l'espèce, `$units` sont les unités que le bouton de l'unité parcourt, la première ouverte, `$url` la route qu'OK poste
	 * avec `$post`. La vignette est celle de l'espèce, sur sa ligne ou sur son intertitre (`[data-keypad-vignette-source]`).
	 * `$detail`, l'adresse de la saisie détaillée de la case (`harvestWeek:open` en ajout), que le pavé charge à
	 * l'ouverture. `$time` ajoute la case Mon temps de travail, que la route reçoit en minutes
	 * (`time`). `$ePlantCrate`, l'espèce d'une série ou hors série qui se pèse à la caisse (`crate`), ajoute ses
	 * caisses après les kilos, comme le « + » d'une espèce de l'écran par espèce (retour 23) : leur libellé, le poids d'une caisse, vide quand l'espèce n'en a pas, et le droit de
	 * le régler (décidé le 2026-12-08).
	 *
	 * Le « + » est dans l'ordre de tabulation, et Entrée l'ouvre (`planning.js`) : c'est le chemin du clavier vers le
	 * pavé, la ligne n'ouvrant plus rien (décidé le 2026-12-08).
	 *
	 * `$detailInline`, la saisie détaillée rendue avec le « + » au lieu d'une adresse (« Récolter » sur une sélection,
	 * `TaskBatchUi::getHarvest()`), que le pavé pose à l'ouverture sans retour au serveur.
	 */
	public static function getOpener(string $name, string $day, array $units, string $url, array $post, string $class = '', string $series = '', string $detail = '', bool $time = FALSE, \plant\Plant $ePlantCrate = new \plant\Plant(), string $pick = '', string $vignette = '', string $reload = '', string $detailInline = ''): string {

		$attributes = self::getOpenerAttributes($name, $day, $units, $url, $post, $series, $detail, $time, $ePlantCrate, $pick, $vignette, $reload);

		$inline = ($detailInline === '') ? '' : '<template data-keypad-detail-inline>'.$detailInline.'</template>';

		return '<a class="btn btn-sm btn-outline-primary btn-only-icon planning-harvest-plus'.($class === '' ? '' : ' '.$class).'" '.attrs($attributes).'>'.\Asset::icon('plus-lg').$inline.'</a>';

	}

	/**
	 * La quantité d'un jour, `$content`, qui ouvre le pavé en remplacement dans son unité (`$unit`), Récolté
	 * prérempli de ce que le jour y porte (`$current`), sur ce que désigne `$post` : une intervention, le couple
	 * d'une part ou la récolte hors série de la case (décidé le 2026-12-08, « tout passe sur le nouveau bloc »).
	 * La saisie détaillée de la case (`harvestWeek:open` en remplacement, `$detail`) se charge dès l'ouverture,
	 * pli « Plus de détails » fermé : elle porte le temps de chaque personne, dont celui de la personne connectée prérempli Mon temps, les
	 * autres unités du jour et la suppression. Comme le « + », elle entre dans l'ordre de tabulation.
	 */
	public static function getReplaceOpener(string $content, string $name, string $day, string $unit, float $current, string $url, array $post, string $detail, string $series = '', bool $time = FALSE, \plant\Plant $ePlantCrate = new \plant\Plant(), string $vignette = '', string $class = 'util-quick', string $onclick = ''): string {

		$attributes = self::getOpenerAttributes($name, $day, [$unit], $url, ['mode' => 'replace'] + $post, $series, $detail, $time, $ePlantCrate, vignette: $vignette);

		// La valeur d'un champ nombre, au point décimal
		$attributes['data-keypad-replace'] = (string)round($current, 3);

		if($onclick !== '') {
			$attributes['onclick'] = $onclick;
		}

		return '<a class="'.$class.'" '.attrs($attributes).'>'.$content.'</a>';

	}

	/**
	 * Ce que le « + » et la quantité posent sur leur lien (`getOpener()`, `getReplaceOpener()`).
	 */
	protected static function getOpenerAttributes(string $name, string $day, array $units, string $url, array $post, string $series = '', string $detail = '', bool $time = FALSE, \plant\Plant $ePlantCrate = new \plant\Plant(), string $pick = '', string $vignette = '', string $reload = ''): array {

		$labels = [];

		foreach($units as $unit) {
			$labels[$unit] = HarvestEntryUi::getUnitField($unit);
		}

		$attributes = [
			'tabindex' => '0',
			'onclick' => 'PlanningHarvestKeypad.open(this)',
			'data-keypad-name' => $name,
			'data-keypad-day' => $day,
			'data-keypad-series' => $series,
			'data-keypad-units' => json_encode($labels),
			'data-keypad-url' => $url,
		];

		if($detail !== '') {
			$attributes['data-keypad-detail'] = $detail;
		}

		if($time) {
			$attributes['data-keypad-time'] = 1;
		}

		// Ouvert hors d'une ligne (`harvestWeek:opener`) : le haut du corps choisit le jour (`getPick()`), changer de semaine relit
		// l'ouvreur (`$reload`), et la vignette vient avec lui
		if($pick !== '') {
			$attributes['data-keypad-pick'] = $pick;
			$attributes['data-keypad-reload'] = $reload;
		}

		if($vignette !== '') {
			$attributes['data-keypad-vignette'] = $vignette;
		}

		// Les caisses ne valent qu'en kilos : seulement pour une espèce pesée à la caisse, quand le « + » ouvre sur les kilos
		if($ePlantCrate->notEmpty() and $ePlantCrate['crate'] and $units[0] === \series\Task::KG) {
			$attributes['data-keypad-crate'] = HarvestEntryUi::getCrateUnit($ePlantCrate);
			$attributes['data-keypad-crate-plant'] = $ePlantCrate['id'];
			$attributes['data-keypad-crate-weight'] = $ePlantCrate['crateWeight'] ?? '';
			$attributes['data-keypad-crate-write'] = $ePlantCrate['crateWrite'] ? 1 : 0;
		}

		// `Element.prototype.post()` (`lime.js`) recompose le nom posté depuis l'attribut, que le HTML met en minuscules :
		// `harvestSize` s'écrit `post-harvest-size`
		foreach($post as $key => $value) {
			$attributes['post-'.strtolower(preg_replace('/[A-Z]/', '-$0', $key))] = $value;
		}

		return $attributes;

	}

	/**
	 * Le pavé que rend `harvestWeek:opener` hors d'une ligne : la feuille, en modèle que `PlanningHarvestKeypad.adopt()`
	 * pose sur la page qui ne l'a pas (S3, un rendu fixe sans rien de la requête), puis le « + » caché qui l'ouvre.
	 */
	public function getOpenerContainer(\user\User $eUserOnline, string $opener): string {

		return '<div id="planning-harvest-opener" hidden>'.
			'<template>'.$this->getSheet($eUserOnline).'</template>'.
			$opener.
		'</div>';

	}

	/**
	 * L'adresse de `harvestWeek:opener` depuis l'écran `$origin` : la recherche sans culture ni espèce, le pavé sinon.
	 */
	public static function urlOpener(\structure\Structure $eStructure, string $origin, array $arguments = []): string {

		return '/planning/harvestWeek:opener?'.http_build_query([
			'id' => $eStructure['id'],
			'origin' => $origin,
		] + $arguments);

	}

	/**
	 * Le « + » caché que rend `harvestWeek:opener` (`getOpenerContainer()`), sur une culture ou une espèce, au jour
	 * `$date` de la semaine `$week`, posté sur `$url` avec `$post` (S1). Sa saisie détaillée est celle du « + » de la
	 * ligne : la culture (`harvestWeek:open` en ajout), avec ce que la carte de la Semaine réémet (`$taskWeek`), sans
	 * quoi une carte dont la culture n'est pas listée ne s'ouvrirait pas ; l'espèce répartie entre ses séries quand
	 * elle ne poste pas sur `doHarvest`, son hors série sinon. `$reload` est l'adresse qu'une autre semaine relit.
	 */
	public static function getOpenerFor(\structure\Structure $eStructure, string $week, array $days, string $date, \series\Cultivation $eCultivation, \plant\Plant $ePlant, string $unit, string $url, array $post, string $pick, string $reload, bool $time, array $taskWeek = []): string {

		if($eCultivation->notEmpty()) {

			$name = $eCultivation['plant']['name'];
			$series = new HarvestWeekUi($time)->getName($eCultivation);

			$detail = HarvestWeekUi::urlOpen($eStructure, $week, $eCultivation, $date, 'add');

			if($taskWeek !== []) {
				$detail .= '&'.http_build_query(['origin' => 'semaine'] + $taskWeek);
			}

		} else {

			$species = ($url !== '/planning/harvestWeek:doHarvest');

			$name = $ePlant['name'];
			$series = $species ? '' : '<i class="planning-harvest-outside-label">'.s("hors série").'</i>';
			$detail = HarvestWeekUi::urlOpenOutside($eStructure, $week, $ePlant, $date, 'add', species: $species);

		}

		return self::getOpener(
			$name,
			\util\DateUi::getDayName($days[$date]['day']).' '.$days[$date]['number'],
			self::getUnits([$unit]),
			$url,
			$post,
			series: $series,
			detail: $detail,
			time: $time,
			ePlantCrate: $ePlant,
			pick: self::getPick($eStructure, $week, $days, $date, $pick),
			vignette: \plant\PlantUi::getVignette($ePlant, '2rem'),
			reload: $reload
		);

	}

	/**
	 * Le choix du jour d'un pavé ouvert sans jour imposé (retour 31), posé sous sa tête : la semaine, qui ouvre le calendrier des semaines passées
	 * des saisons de la structure (`$pick` vaut `week`), puis les jours de la semaine, ceux à venir grisés, le jour
	 * `$date` choisi. Une carte de la Semaine (`day`) ne choisit que le jour de la sienne. Le jour choisi part en `date`
	 * et en `open` (`PlanningHarvestKeypad.pickDay()`), une autre semaine relit l'ouvreur (`pickWeek()`).
	 */
	public static function getPick(\structure\Structure $eStructure, string $week, array $days, string $date, string $pick): string {

		$h = '';

		if($pick === 'week') {

			$h .= '<a class="planning-harvest-keypad-week dropdown-toggle" data-dropdown="bottom-start">'.s("Semaine {week}, {year}", ['week' => week_number($week), 'year' => week_year($week)]).'</a>';
			$h .= '<div class="dropdown-list dropdown-list-minimalist">';
				$h .= \util\FormUi::weekSelector(
					(int)week_year($week),
					onclickWeeks: 'PlanningHarvestKeypad.pickWeek(\'__CURRENT__\')',
					defaultWeek: $week,
					minYear: $eStructure->conf(\map\Configuration::class)->getFirstValidSeason(),
					maxYear: \Clock::year(),
					maxWeek: \Clock::week()
				);
			$h .= '</div>';

		}

		$h .= new TaskBatchUi()->getTimeDays($days, $date, 'data-keypad-pick-day');

		return $h;

	}

	/**
	 * La recherche de « Nouvelle récolte » (retours 29 et 30), seule dans une feuille légère : son choix redemande
	 * l'ouvreur sur la culture ou l'espèce (`PlanningHarvestSearch.select()`, `$url`), qui ouvre le pavé. Le champ est
	 * celui que la saisie choisie décide (`$query`, `TaskQueryLib::getField()`).
	 */
	public function getSearch(\structure\Structure $eStructure, string $week, array $query, string $url): string {

		$form = new \util\FormUi(['columns' => 1]);

		$h = '<div class="util-sheet util-sheet-modal-sm-up" id="planning-harvest-search" data-keypad-search="'.encode($url).'">';
			$h .= '<div class="util-sheet-scrim" onclick="PlanningHarvestSearch.close()"></div>';
			$h .= '<div class="util-sheet-panel" tabindex="-1">';
				$h .= '<div class="util-sheet-grab"></div>';
				$h .= '<div class="util-sheet-head">';
					$h .= '<h3>'.s("Nouvelle récolte").'</h3>';
					$h .= '<a class="util-sheet-close" onclick="PlanningHarvestSearch.close()">'.\Asset::icon('x-lg').'</a>';
				$h .= '</div>';
				$h .= '<div class="util-sheet-body util-sheet-body-inset planning-harvest-search-body">';
					$h .= $form->group(
						TaskQueryUi::getLabel($query),
						$form->dynamicField(new \series\Task(), 'cultivation', function(\PropertyDescriber $d) use($eStructure, $week, $query) {

							$d->prepend = \Asset::icon('flower2');
							$d->field = 'autocomplete';
							$d->placeholder = TaskQueryUi::getPlaceholder($query);
							$d->autocompleteUrl = '/planning/harvestWeek:query';
							$d->autocompleteBody = [
								'id' => $eStructure['id'],
								'week' => $week,
								'screen' => $query['screen'],
							];
							$d->autocompleteResults = fn(\series\Cultivation|\plant\Plant $e) => ($e instanceof \plant\Plant) ? TaskQueryUi::getPlant($e) : TaskQueryUi::getCultivation($e);
							$d->autocompleteDispatch = '#planning-harvest-search-field';

							// `onrender` remplace celui de `FormUi::autocomplete()`, qui démarre le champ : le reprendre. Le curseur
							// vient dans le champ sans ouvrir la liste, qui attend la première lettre (retour 78)
							$d->attributes['onrender'] = 'PlanningAutocomplete.start(this); AutocompleteField.focus(this);';
							$d->attributes['data-planning-task-query'] = 'true';

						}),
						['id' => 'planning-harvest-search-field', 'data-wrapper' => 'cultivation']
					);
				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les unités d'une saisie dans l'ordre du bouton de l'unité : celles de `$first`, puis les autres unités d'une récolte.
	 */
	public static function getUnits(array $first): array {
		return array_values(array_unique([...$first, \series\Task::KG, \series\Task::BUNCH, \series\Task::UNIT]));
	}

}
?>
