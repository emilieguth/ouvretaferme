<?php
namespace sequence;

class SequenceUi {

	use \Notifiable;

	public function __construct() {
		\Asset::css('sequence', 'sequence.css');
		\Asset::js('sequence', 'sequence.js');
	}

	public static function link(Sequence $eSequence, bool $newTab = FALSE): string {

		$eSequence->expects(['id', 'name', 'status']);
		return '<a href="'.self::url($eSequence).'" '.($newTab ? 'target="_blank"' : '').' class="plant-link">'.self::name($eSequence).'</a>';

	}

	/**
	 * Le nom proposé pour la première copie, que seriesDuplicate.js écrit aussi pour chaque copie ajoutée : celui de
	 * l'itinéraire, sans suffixe, quel que soit le nombre de copies, comme une copie de série
	 * (SeriesUi::getDuplicateName()). Un nom qui porte @copy y reçoit le rang de la copie.
	 */
	public function getDuplicateName(Sequence $eSequence): string {
		return str_replace('@copy', '1', $eSequence['name']);
	}

	public static function name(Sequence $eSequence): string {

		$eSequence->expects(['id', 'name', 'mode']);

		return \series\SeriesUi::getNameWithIcon(encode($eSequence['name']), match($eSequence['mode']) {
			Sequence::GREENHOUSE => \Asset::icon('greenhouse', ['style' => 'margin-left: 0.5rem']),
			Sequence::MIX => \Asset::icon('mix', ['style' => 'margin-left: 0.5rem']),
			Sequence::OPEN_FIELD => ''
		});

	}

	public static function url(Sequence $eSequence): string {

		$eSequence->expects(['id', 'structure']);

		return \structure\StructureUi::urlStructure($eSequence['structure']).'/itineraire/'.$eSequence['id'];

	}

	// L'onglet des itinéraires archivés vit dans le chemin, que la recherche garde.
	public static function urlSearch(\structure\Structure $eStructure, string $status): string {
		return \structure\StructureUi::urlCultivationSequences($eStructure).($status === Sequence::CLOSED ? '/'.Sequence::CLOSED : '');
	}

	public static function urlCreateSeries(\structure\Structure $eStructure, Sequence $eSequence, int $season): string {
		return '/series/series:createFromSequence?structure='.$eStructure['id'].'&season='.$season.'&sequence='.$eSequence['id'];
	}

	/**
	 * La recherche des itinéraires, dans la tête, sous les noms que la page lit. L'espèce et le matériel se cherchent
	 * à la frappe par `/sequence/:query`.
	 */
	public function getOmnibox(\structure\Structure $eStructure, \Search $search, int $count): string {

		return \main\OmniboxUi::getFromSearch(
			self::getSearchQuery($search),
			self::getSearchFields($search),
			self::urlSearch($eStructure, $search->get('status')),
			placeholder: s("Nom, espèce, matériel..."),
			count: p("{value} itinéraire", "{value} itinéraires", $count),
			suggestionsUrl: '/sequence/:query',
			suggestionsBody: ['id' => $eStructure['id'], 'status' => $search->get('status')]
		);

	}

	// La page range l'espèce et le matériel en éléments, que l'adresse porte par leur id.
	public static function getSearchQuery(\Search $search): \Search {

		return new \Search([
			'name' => $search->get('name'),
			'plant' => $search->get('plant')->empty() ? NULL : $search->get('plant')['id'],
			'use' => $search->get('use'),
			'tool' => $search->get('tool')->empty() ? NULL : $search->get('tool')['id'],
		]);

	}

	/**
	 * @param \Closure $searchPlant Les espèces de la structure qui répondent au texte tapé, `[id => nom]`, que seule la
	 *                           route fournit, comme `$searchTool` pour le matériel.
	 */
	public static function getSearchFields(\Search $search, ?\Closure $searchPlant = NULL, ?\Closure $searchTool = NULL): array {

		$ePlant = $search->get('plant');
		$eTool = $search->get('tool');

		return [
			['name' => 'name', 'group' => s("Nom"), 'text' => s("Itinéraires nommés {value}", '{value}')],
			[
				'name' => 'plant',
				'group' => s("Espèce"),
				'search' => $searchPlant ?? fn(string $query) => [],
				'values' => $ePlant->empty() ? [] : [$ePlant['id'] => $ePlant['name']],
			],
			[
				'name' => 'use',
				'group' => s("Utilisation du sol"),
				'values' => self::p('use')->values,
				'chips' => TRUE,
			],
			[
				'name' => 'tool',
				'group' => s("Matériel"),
				'search' => $searchTool ?? fn(string $query) => [],
				'values' => $eTool->empty() ? [] : [$eTool['id'] => $eTool['name']],
			],
		];

	}

	public function getTabs(\structure\Structure $eStructure, \Search $search, array $sequences): string {

		if($sequences[Sequence::CLOSED] === 0) {
			return '';
		}

		$tabs = '<a href="'.\structure\StructureUi::urlCultivationSequences($eStructure).'" class="tab-item '.($search->get('status') === Sequence::ACTIVE ? 'selected' : '').'"><span><span class="tab-item-name">'.s("Itinéraires actifs").'</span> '.\main\DesignUi::getCounter($sequences[Sequence::ACTIVE], 'solid').'</span></a>';
		$tabs .= '<a href="'.\structure\StructureUi::urlCultivationSequences($eStructure).'/'.Sequence::CLOSED.'" class="tab-item '.($search->get('status') === Sequence::CLOSED ? 'selected' : '').'"><span><span class="tab-item-name">'.s("Itinéraires archivés").'</span> '.\main\DesignUi::getCounter($sequences[Sequence::CLOSED], 'solid').'</span></a>';

		return \main\DesignUi::getPageTabs($tabs, fold: TRUE);

	}

	public function getListByPlants(\structure\Structure $eStructure, \Collection $ccCrop, \Collection $cActionMain, ?\Search $search = NULL, bool $bar = TRUE) {

		if($ccCrop->empty()) {
			return '<div class="util-block util-block-empty">'.s("Il n'y a aucun itinéraire technique à afficher...").'</div>';
		}

		return $this->getPlan($eStructure, $ccCrop, $cActionMain, $search, $bar);

	}

	/**
	 * Les itinéraires sur la frise du plan de culture (`series\CultivationUi::displayByArea()`) : un itinéraire est une
	 * série relative, qui se lit sur les trente-six mois des années n-1, n et n+1, posées sur l'année en cours. La fenêtre
	 * s'ouvre sur l'année n, et la barre des années du bas de l'écran la déplace (`$bar`) ; le panneau d'une espèce, qui
	 * n'a pas de barre, garde l'année n.
	 *
	 * Les lignes ne portent pas l'étendue que seriesPlan.js lit pour masquer une série hors de la fenêtre : un itinéraire
	 * dont aucune étape ne tombe dans la fenêtre garde sa ligne, comme sa place dans la bibliothèque. Le wrapper ne porte
	 * pas non plus `data-series-plan-edit` : `SeriesPlanEdit.start()` y rouvrirait le mode « Modifier » du plan.
	 */
	public function getPlan(\structure\Structure $eStructure, \Collection $ccCrop, \Collection $cActionMain, ?\Search $search = NULL, bool $bar = TRUE): string {

		\Asset::css('series', 'series.css');
		\Asset::js('series', 'series.js');
		\Asset::css('series', 'seriesMarks.css');
		\Asset::js('series', 'seriesMarks.js');
		\Asset::css('series', 'seriesWrite.css');
		\Asset::css('series', 'seriesPlan.css');
		// seriesPlan.js inscrit sa barre auprès de MainBrush dès son chargement
		\Asset::js('main', 'brush.js');
		\Asset::js('series', 'seriesPlan.js');

		$season = \Clock::year();
		$active = ($search?->get('status', Sequence::ACTIVE) === Sequence::ACTIVE);

		$uiCultivation = new \series\CultivationUi();

		$eCalendar = \series\PlaceUi::getCalendarContinuous();
		$axis = new \series\PlaceUi()->getBounds($eCalendar, $season);

		// L'année n, douzième à vingt-troisième mois de l'axe. La règle et les glissés de series.js lisent cette fenêtre,
		// que seriesPlan.js remplace par celle de la barre
		$window = [12, 12];
		$firstTs = mktime(0, 0, 0, 1, 1, $season);
		$lastTs = mktime(0, 0, 0, 1, 1, $season + 1);
		$mondayTs = strtotime(week_date_starts(toWeek($firstTs)));

		$yearLabels = [
			$season - 1 => s("Année n-1"),
			$season => s("Année n"),
			$season + 1 => s("Année n+1"),
		];

		$h = '<script type="text/javascript">Series.labels = '.json_encode([
			'week' => s("s"),
			'weeksShort' => s("sem."),
			'withFollowing' => s("avec les suivantes"),
			'alone' => s("seule"),
		]).';</script>';

		// La fenêtre gardée se range sous sa clé (SeriesPlan.kept) : le panneau d'une espèce, sans barre pour en sortir, a la
		// sienne, que rien ne déplace, et s'ouvre toujours sur l'année n
		$key = $bar ? 'sequence' : 'sequence-plant';

		$h .= '<div id="series-wrapper" class="series-item-wrapper series-item-planning-wrapper series-plan sequence-plan-library util-overflow-md stick-md" data-structure="'.$eStructure['id'].'" data-start="'.$mondayTs.'" data-duration="'.($lastTs - $firstTs).'" data-offset="'.($mondayTs - $firstTs).'" data-days="'.(int)round(($lastTs - $firstTs) / 86400).'" '.$uiCultivation->getPlanAttributes($eStructure, $eCalendar, $season, $window, $key).' data-series-plan-settings="'.\structure\Member::YIELD_EXPECTED.'" onrender="SeriesPlan.start(this); Series.plugRuler()">';

			$h .= '<div class="series-item-header series-item-planning">';
				$h .= \main\DesignUi::getCheckbox('div', '', 'util-table-header');
				$h .= '<div class="util-table-header series-item-planning-title">'.s("Itinéraire").'</div>';
				$h .= '<div class="util-table-header series-plan-cols">';
					$h .= '<div class="series-plan-group" data-series-plan-group="yield">';
						$h .= '<div class="series-item-header-highlight text-center">'.s("Rendement par m²").'</div>';
						$h .= '<div class="series-plan-group-cols">';
							$h .= '<div class="series-plan-col" data-series-plan-setting="'.\structure\Member::YIELD_EXPECTED.'">'.s("Objectif").'</div>';
						$h .= '</div>';
					$h .= '</div>';
				$h .= '</div>';
				$h .= '<div class="util-table-header series-item-planning-timeline">';
					$h .= $uiCultivation->getListSeason($eCalendar, $season, hasWeeks: TRUE, yearLabels: $yearLabels);
				$h .= '</div>';
				$h .= '<div class="util-table-header"></div>';
			$h .= '</div>';

			$h .= '<div class="series-item-body">';

				$h .= $uiCultivation->getPlanGrid($eCalendar, $season);

				foreach($ccCrop as $cCrop) {

					$ePlant = $cCrop->first()['plant'];

					$h .= '<div class="series-item series-item-planning series-item-title series-plan-section">';
						$h .= \main\DesignUi::getCheckbox('div', '');
						$h .= '<div class="series-item-title-plant">';
							$h .= \plant\PlantUi::getVignette($ePlant, '1.5rem');
							$h .= '<span class="series-item-title-plant-name">'.encode($ePlant['name']).'</span>';
						$h .= '</div>';
						$h .= '<div class="series-item-planning-summary series-plan-cols"><div class="series-plan-col" data-series-plan-setting="'.\structure\Member::YIELD_EXPECTED.'"></div></div>';
						$h .= '<div class="series-item-planning-timeline"></div>';
						$h .= '<div></div>';
					$h .= '</div>';

					foreach($cCrop as $eCrop) {

						$eSequence = $eCrop['sequence'];

						$h .= '<div class="series-item series-item-planning series-item-planning-'.$eSequence['cycle'].'">';

							$h .= \main\DesignUi::getCheckbox('div', '');

							$h .= '<div class="series-item-planning-details">';
								$h .= '<a href="'.self::url($eSequence).'" class="series-item-planning-details-link">';
									$h .= '<span class="series-item-planning-details-title">';
										$h .= '<span class="series-item-planning-details-name">'.self::name($eSequence).'</span> ';
										$h .= CropUi::start($eCrop, $cActionMain, displayYear: TRUE);
									$h .= '</span>';
									$h .= '<span class="series-item-planning-details-info">';
										$h .= $this->getPlanVarieties($eCrop);
										if($eSequence['cycle'] === Sequence::PERENNIAL) {
											$h .= ' · '.s("pérenne");
										}
									$h .= '</span>';
								$h .= '</a>';
							$h .= '</div>';

							$h .= '<div class="series-item-planning-summary series-plan-cols">';
								$h .= '<div class="series-plan-col" data-series-plan-setting="'.\structure\Member::YIELD_EXPECTED.'">';
									$h .= $eCrop['yieldExpected'] ? $eCrop->format('yieldExpected', ['short' => TRUE]) : '';
								$h .= '</div>';
							$h .= '</div>';

							$h .= '<div class="series-item-planning-timeline">';
								$h .= $this->getPlanFrise(eCrop: $eCrop, season: $season, axis: $axis, writable: $eSequence->canWrite());
							$h .= '</div>';

							$h .= '<div class="sequence-plan-actions">';
								if($active) {
									$h .= $this->createSeries($eStructure, $eSequence, 'btn-sm btn-outline-primary', TRUE);
								}
							$h .= '</div>';

						$h .= '</div>';

					}

				}

			$h .= '</div>';

		$h .= '</div>';

		if($bar) {
			$h .= $uiCultivation->getPlanBar($eStructure, $season, 'sequence', $window, [
				$season - 1 => s("n-1"),
				$season => s("n"),
				$season + 1 => s("n+1"),
			]);
		}

		return $h;

	}

	/**
	 * Les variétés d'une production sous le nom de son itinéraire, sans leurs parts, comme sur le plan de culture
	 * (`\series\CultivationUi::getFieldInfo()`). Sans variété, la ligne le dit plutôt que de rester blanche.
	 */
	protected function getPlanVarieties(Crop $eCrop): string {

		$varieties = new SliceUi()->getLine($eCrop, $eCrop['cSlice'], withParts: FALSE);

		return ($varieties === '') ? '<i>'.s("Variété non renseignée").'</i>' : $varieties;

	}

	/**
	 * La frise d'une culture d'un itinéraire au rendu du plan de culture (`\series\CultivationUi::getTimeline()`), en
	 * lecture, pour la communauté. L'itinéraire se transpose en mémoire sur la saison `$season`, sans aucune base : une
	 * série du cycle de l'itinéraire, une culture dont la récolte prévue couvre chaque semaine des récoltes, et une
	 * intervention à faire par semaine de chaque autre intervention principale. Une intervention sur plusieurs semaines
	 * devient une suite de points reliés, comme une intervention étalée sur le plan. Une étape de l'année d'avant sort
	 * de l'axe, son pointillé entre par le bord gauche.
	 *
	 * L'axe est celui de `$weekMonths`, ou les bornes de `$axis`, comme dans `CultivationUi::getTimeline()`. `$writable`
	 * rend la frise modifiable comme sur la bibliothèque d'une ferme : une intervention d'une seule semaine glisse par son
	 * flux, une récolte par le flux qui la couvre seul, le ruban par l'itinéraire. Une intervention étalée, faite de
	 * plusieurs points, ne glisse pas : le flux entier bougerait sous un seul point.
	 *
	 * Les appels passent leurs arguments par nom, que d'autres arguments à valeur par défaut puissent s'ajouter sans
	 * les toucher.
	 */
	public function getPlanFrise(Crop $eCrop, int $season, array $weekMonths = [], array $axis = [], bool $writable = FALSE): string {

		$timeline = $this->getPlanTimeline($eCrop, $season);

		if($timeline === []) {
			return '';
		}

		[$eSeries, $eCultivation, $cTask] = $timeline;

		return new \series\CultivationUi()->getTimeline(new \structure\Structure(), $season, $eSeries, $eCultivation, $cTask, plan: TRUE, writable: $writable, weekMonths: $weekMonths, flows: TRUE, axis: $axis);

	}

	/**
	 * L'itinéraire transposé sur la saison `$season` que getPlanFrise() dessine, `[Series, Cultivation, cTask]`, vide
	 * quand aucune intervention de la culture n'est datée. La fiche de l'itinéraire en tire aussi l'axe commun de ses
	 * frises (getSheetFrises()).
	 */
	public function getPlanTimeline(Crop $eCrop, int $season): array {

		// Une pérenne se lit en première saison, sans fin connue : son ruban s'arrête alors au 31 décembre, quelle que soit sa
		// durée de vie (`CultivationUi::getTimestampBounds()`)
		$eSeries = new \series\Series([
			'season' => $season,
			'cycle' => $eCrop['sequence']['cycle'],
			'perennialSeason' => 1,
			'perennialLifetime' => NULL,
			'sequence' => $eCrop['sequence'],
		]);

		$week = fn(int $week, ?int $year) => Flow::toSeasonWeek($season, $week, $year);

		$harvestWeeks = [];
		$harvestFlows = [];
		$cTask = new \Collection();

		foreach($eCrop['cFlow'] as $cFlow) {

			foreach($cFlow as $eFlow) {

				if($eFlow['weekOnly'] !== NULL) {
					$weeks = [$week($eFlow['weekOnly'], $eFlow['yearOnly'])];
				} else if($eFlow['weekStart'] !== NULL and $eFlow['weekStop'] !== NULL) {

					$weeks = [];
					$stop = $week($eFlow['weekStop'], $eFlow['yearStop']);

					for($current = $week($eFlow['weekStart'], $eFlow['yearStart']); $current <= $stop; $current = toWeek(strtotime($current.' + 1 WEEK'))) {
						$weeks[] = $current;
					}

				} else {
					continue;
				}

				if($eFlow['action']['fqn'] === ACTION_RECOLTE) {

					array_push($harvestWeeks, ...$weeks);

					$harvestFlows[] = [
						'flow' => $eFlow['id'],
						'first' => strtotime($weeks[0]),
						'last' => strtotime(end($weeks)),
						'period' => ($eFlow['weekOnly'] === NULL),
					];

					continue;

				}

				foreach($weeks as $plannedWeek) {
					$cTask[] = new \series\Task([
						'action' => $eFlow['action'],
						'plannedWeek' => $plannedWeek,
						'doneWeek' => NULL,
						'status' => \series\Task::TODO,
						'eFlow' => ($eFlow['weekOnly'] === NULL) ? new Flow() : $eFlow,
					]);
				}

			}

		}

		if($harvestWeeks === [] and $cTask->empty()) {
			return [];
		}

		$harvestWeeks = array_values(array_unique($harvestWeeks));
		sort($harvestWeeks);

		$eCultivation = new \series\Cultivation([
			'harvestWeeks' => NULL,
			'harvestWeeksExpected' => ($harvestWeeks === []) ? NULL : $harvestWeeks,
			'harvestFlows' => $harvestFlows,
		]);

		return [$eSeries, $eCultivation, $cTask];

	}

	/**
	 * Les frises des productions de la fiche d'un itinéraire, par id de production, comme sur la fiche d'une série
	 * (`\series\CultivationUi::getSheetFrise()`) : lues sans geste, sur un axe commun resserré sur l'itinéraire, aux
	 * années n-1, n et n+1. Une production sans intervention datée y porte NULL.
	 */
	public function getSheetFrises(Sequence $eSequence): array {

		$season = \Clock::year();

		$frises = [];
		$timelines = [];

		foreach($eSequence['cCrop'] as $eCrop) {

			$frises[$eCrop['id']] = NULL;

			$timeline = $this->getPlanTimeline($eCrop, $season);

			if($timeline !== []) {
				$timelines[$eCrop['id']] = $timeline;
			}

		}

		if($timelines === []) {
			return $frises;
		}

		$uiCultivation = new \series\CultivationUi();

		$weekMonths = $uiCultivation->getSheetWeeks($season, $timelines);

		$yearLabels = [
			$season - 1 => s("Année n-1"),
			$season => s("Année n"),
			$season + 1 => s("Année n+1"),
		];

		foreach($timelines as $crop => [$eSeries, $eCultivation, $cTask]) {
			$frises[$crop] = $uiCultivation->getSheetAxis($season, $weekMonths, $uiCultivation->getTimeline(new \structure\Structure(), $season, $eSeries, $eCultivation, $cTask, plan: TRUE, writable: FALSE, weekMonths: $weekMonths, flows: TRUE), $yearLabels);
		}

		return $frises;

	}

	protected function createSeries(\structure\Structure $eStructure, Sequence $eSequence, string $btn, bool $short = FALSE): string {

		$h = '';

		// Le droit de la route series:createFromSequence : planifier, même sans pouvoir modifier l'itinéraire
		if(new \series\Series(['structure' => $eStructure])->canCreate()) {

			$seasons = $eStructure->conf(\map\Configuration::class)->getSeasons();

			$label = $short ?
				s("Créer une série") :
				\main\DesignUi::getActionLabel('plus-circle', s("Créer une série"));

			if(count($seasons) === 1) {

				$season = first($seasons);

				$h .= '<a href="'.self::urlCreateSeries($eStructure, $eSequence, $season).'" class="btn '.$btn.'">';
					$h .= $label;
				$h .= '</a>';


			} else {

				$h .= '<a class="dropdown-toggle btn '.$btn.'" data-dropdown="bottom-end">';
					if($short) {
						$h .= '<span class="hide-sm-up">'.\Asset::icon('plus-circle').'</span>';
						$h .= '<span class="hide-xs-down">'.s("Créer une série").'</span>';
					} else {
						$h .= $label;
					}
				$h .= '</a>';
				$h .= '<div class="dropdown-list">';
					$h .= '<div class="dropdown-title hide-sm-up">'.s("Créer une série").'</div>';

					foreach($eStructure->conf(\map\Configuration::class)->getSeasons() as $season) {

						$h .= '<a href="'.self::urlCreateSeries($eStructure, $eSequence, $season).'" class="dropdown-item">';
							$h .= s("Saison {value}", $season);
						$h .= '</a>';

					}

				$h .= '</div>';

			}
		}

		return $h;

	}

	public static function getPanelHeader(Sequence $eSequence): string {

		$eSequence->expects(['name']);

		return '<span class="hide-xs-down">'.s("Itinéraire technique").'</span> '.self::link($eSequence);

	}

	public function getTextualWeek(Flow $eFlow, \work\Action $eAction): string {

		$year = self::getTextualYear();

		$h = '<div class="sequence-item-period">';

			if($eFlow['seasonOnly'] !== NULL) {
				$h .= '<span class="sequence-item-season">'.s("en saison {seasonOnly}", $eFlow).'</span>';
			} else if($eFlow['seasonStart'] !== NULL and $eFlow['seasonStop'] !== NULL) {
				$h .= '<span class="sequence-item-season">'.s("en saison {seasonStart} à {seasonStop}", $eFlow).'</span>';
			} else if($eFlow['seasonStart'] !== NULL) {
				$h .= '<span class="sequence-item-season">'.s("dès saison {seasonStart}", $eFlow).'</span>';
			} else if($eFlow['seasonStop'] !== NULL) {
				$h .= '<span class="sequence-item-season">'.s("jusqu'à saison {seasonStop}", $eFlow).'</span>';
			}
	

			if($eFlow['weekOnly'] !== NULL) {
				if($eFlow['yearOnly'] === 0 or $eFlow['yearOnly'] === NULL) {
					$label = s("{week}", ['week' => $eFlow['weekOnly']]);
				} else {
					$label = s("{week} {year}", ['week' => $eFlow['weekOnly'], 'year' => $year[$eFlow['yearOnly']]]);
				}
			} else if($eFlow['weekStart'] !== NULL) {

				if($eFlow['yearStart'] === $eFlow['yearStop']) {

					$week = s("{weekStart} à {weekStop}", $eFlow);

					if($eFlow['yearStart'] === 0 or $eFlow['yearStart'] === NULL) {
						$label = $week;
					} else {
						$label = s("{week} {year}", ['week' => $week, 'year' => $year[$eFlow['yearStart']]]);
					}

				} else {

					if($eFlow['yearStart'] === 0 or $eFlow['yearStart'] === NULL) {
						$from = s("{week}", ['week' => $eFlow['weekStart']]);
					} else {
						$from = s("{week} {year}", ['week' => $eFlow['weekStart'], 'year' => $year[$eFlow['yearStart']]]);
					}

					if($eFlow['yearStop'] === 0 or $eFlow['yearStop'] === NULL) {
						$to = s("{week}", ['week' => $eFlow['weekStop']]);
					} else {
						$to = s("{week} {year}", ['week' => $eFlow['weekStop'], 'year' => $year[$eFlow['yearStop']]]);
					}

					$label = s("{from} à {to}", ['from' => $from, 'to' => $to]);

				}

			}

	
			$h .= '<span class="plant-start plant-start-background" style="background-color: '.$eAction['color'].'; color: white">';
				$h .= $label;
			$h .= '</span>';

		$h .= '</div>';

		return $h;

	}

	public static function getTextualYear(): array {

		return [
			-1 => '<span class="sequence-item-season">'.s("n-1").'</span>',
			1 => '<span class="sequence-item-season">'.s("n+1").'</span>'
		];

	}

	public function query(\PropertyDescriber $d) {

		$d->prepend = \Asset::icon('list-task');
		$d->field = 'autocomplete';

		$d->placeholder = s("Tapez un nom d'itinéraire technique...");

		$d->autocompleteUrl = '/sequence/sequence:query';
		$d->autocompleteResults = function(Sequence $e) {
			return [
				'value' => $e['id'],
				'itemText' => $e['name'],
				'itemHtml' => encode($e['name'])
			];
		};

	}

	public static function getAutocomplete(\Collection $ccCrop, \Collection $cActionMain = new \Collection()): array {

		\Asset::css('media', 'media.css');

		$results = [];

		foreach($ccCrop as $cCrop) {

			$ePlant = $cCrop->first()['plant'];

			$item = \plant\PlantUi::getVignette($ePlant, '1.5rem');
			$item .= '<div>'.encode($ePlant['name']).'</div>';

			$results[] = [
				'type' => 'title',
				'itemHtml' => $item
			];

			foreach($cCrop as $eCrop) {

				$eSequence = $eCrop['sequence'];

				$label = '<div>';
					$label .= self::name($eSequence).'<br/>';
					$label .= '<small class="color-muted">';
						$label .= implode(' / ', $eCrop['cCrop']->makeArray(fn($eCrop) => encode($eCrop['plant']['name']).' '.CropUi::start($eCrop, $cActionMain)));
					$label .= '</small>';
				$label .= '</div>';

				$results[] = [
					'value' => $eSequence['id'],
					'itemText' => $eSequence['name'],
					'itemHtml' => $label
				];

			}

		}


		return $results;

	}

	/**
	 * La publication de l'itinéraire dans la communauté (`forum\ItineraryUi::getSequenceHeader()`), lue une fois par la
	 * vue : son bouton, son badge et sa note vont dans la tête (getHeader()), ses gestes dans « Plus d'actions »
	 * (getMoreActions()). Quatre chaînes vides sans la communauté.
	 */
	public function getPublication(\structure\Structure $eStructure, Sequence $eSequence): array {

		if(\structure\StructureSetting::hasForumPackage() === FALSE) {
			return ['create' => '', 'context' => '', 'note' => '', 'items' => ''];
		}

		return self::notify('getPublication', $eStructure, $eSequence)[0];

	}

	/**
	 * La tête de la fiche, comme celle d'une série (`\series\SeriesUi::getHeader()`) : le nom, et dessous ce que
	 * l'itinéraire est, le badge et sa publication dans la communauté (`forum\ItineraryUi::getSequenceHeader()`), dont le
	 * bouton qui publie reste en tête. Ce qui le décrit et ses gestes sont dans la fiche (getRecord()).
	 */
	public function getHeader(\structure\Structure $eStructure, Sequence $eSequence, array $publication): string {

		$eSequence->setQuickAttribute('structure', $eSequence['structure']['id']);

		$context = '<div class="badge badge-info" style="margin-right: 0.5rem">'.s("Itinéraire technique").'</div>';
		$context .= $publication['context'];
		$context .= $publication['note'];

		$urlSequences = match($eSequence['status']) {
			Sequence::ACTIVE => \structure\StructureUi::urlCultivationSequences($eStructure),
			Sequence::CLOSED => \structure\StructureUi::urlCultivationSequences($eStructure).'/'.Sequence::CLOSED,
		};

		return \main\DesignUi::getPageHeader(
			$eSequence->quick('name', SequenceUi::name($eSequence)),
			context: $context,
			back: $urlSequences,
			create: $publication['create']
		);

	}

	/**
	 * Ce que l'itinéraire est, en rangées comme la fiche d'une série (`\series\SeriesUi::getRecord()`), et ses gestes en
	 * disques à côté (getActions()). La largeur de planche s'y modifie sur place, comme elle le faisait dans la tête.
	 */
	public function getRecord(\structure\Structure $eStructure, Sequence $eSequence, \Collection $cFlow, \Collection $ccSeries, array $publication): string {

		if($eSequence['cycle'] === Sequence::PERENNIAL) {
			$cycle = ($eSequence['perennialLifetime'] !== NULL) ?
				p("Pérenne, programmée pour {value} saison", "Pérenne, programmée pour {value} saisons", $eSequence['perennialLifetime']) :
				s("Pérenne");
		} else {
			$cycle = s("Annuelle");
		}

		$use = match($eSequence['use']) {
			Sequence::BED => $eSequence->quick('bedWidth', ($eSequence['alleyWidth'] !== NULL) ?
				s("Planche de {bed} cm, passe-pieds de {alley} cm", ['bed' => $eSequence['bedWidth'], 'alley' => $eSequence['alleyWidth']]) :
				s("Planche de {bed} cm", ['bed' => $eSequence['bedWidth']])),
			Sequence::BLOCK => s("Surface libre"),
		};

		$h = \main\DesignUi::getRecordItem(self::p('cycle')->label, $cycle);
		$h .= \main\DesignUi::getRecordItem(self::p('use')->label, $use);
		$h .= \main\DesignUi::getRecordItem(self::p('mode')->label, self::p('mode')->values[$eSequence['mode']]);

		if($ccSeries->notEmpty()) {
			$h .= \main\DesignUi::getRecordItem(s("Séries créées"), (string)$ccSeries->countByDepth(2));
		}

		$record = \main\DesignUi::getRecord('<ul class="util-record-list">'.$h.'</ul>'.$this->getRecordFoot($eSequence));
		$actions = $this->getActions($eStructure, $eSequence, $cFlow, $publication['items']);

		// Sans geste, la fiche prend toute la largeur : la colonne de côté resterait vide.
		if($actions === '') {
			return '<div class="mb-2">'.$record.'</div>';
		}

		return \main\DesignUi::getLayoutAside($record, $actions, 'md', attributes: ['class' => 'mb-2']);

	}

	/**
	 * Le lien d'écrire un commentaire, au pied de la fiche comme sur celle d'une série. Écrit, le commentaire se lit sous
	 * les productions (getComment()).
	 */
	protected function getRecordFoot(Sequence $eSequence): string {

		if($eSequence['comment'] !== NULL or $eSequence->canWrite() === FALSE) {
			return '';
		}

		return '<div class="util-record-foot"><div><a href="/sequence/sequence:updateComment?structure='.$eSequence['structure']['id'].'&id='.$eSequence['id'].'">'.\main\DesignUi::getActionLabel('plus-circle', s("Ajouter un commentaire")).'</a></div></div>';

	}

	/**
	 * Les gestes de l'itinéraire en disques, comme ceux d'une série (`\series\SeriesUi::getActions()`) : ce qui le change,
	 * puis ce qui en part, puis « Plus d'actions ». « Créer une série » suit le droit de planifier, même sans celui de
	 * modifier l'itinéraire (createSeries()), et attend une intervention à recopier.
	 */
	protected function getActions(\structure\Structure $eStructure, Sequence $eSequence, \Collection $cFlow, string $publication): string {

		$structure = $eSequence['structure']['id'];

		$h = '';

		if($eSequence->canWrite()) {
			$h .= \main\DesignUi::getDiscLink(s("Modifier l'itinéraire"), 'pencil', ['href' => '/sequence/sequence:update?structure='.$structure.'&id='.$eSequence['id']]);
		}

		if($cFlow->notEmpty() and new \series\Series(['structure' => $eStructure])->canCreate()) {

			$seasons = $eStructure->conf(\map\Configuration::class)->getSeasons();

			if(count($seasons) === 1) {
				$h .= \main\DesignUi::getDiscLink(s("Créer une série"), 'plus-circle', ['href' => self::urlCreateSeries($eStructure, $eSequence, first($seasons))]);
			} else {

				$h .= \main\DesignUi::getDiscLink(s("Créer une série"), 'plus-circle', ['data-dropdown' => 'bottom-start']);
				$h .= '<div class="dropdown-list">';
					foreach($seasons as $season) {
						$h .= '<a href="'.self::urlCreateSeries($eStructure, $eSequence, $season).'" class="dropdown-item">'.s("Saison {value}", $season).'</a>';
					}
				$h .= '</div>';

			}

		}

		if($eSequence->canWrite()) {
			$h .= \main\DesignUi::getDiscLink(s("Dupliquer l'itinéraire"), 'copy', ['href' => '/sequence/sequence:duplicate?structure='.$structure.'&id='.$eSequence['id']]);
			$h .= $this->getMoreActions($eSequence, $publication);
		}

		if($h === '') {
			return '';
		}

		return '<div class="util-record-actions util-discs">'.$h.'</div>';

	}

	/**
	 * « Plus d'actions », comme sur la fiche d'une série (`\series\SeriesUi::getMoreActions()`) : l'ajout d'une production
	 * et les gestes de la publication dans la communauté, puis après un trait l'archivage et la suppression.
	 */
	protected function getMoreActions(Sequence $eSequence, string $publication): string {

		$structure = $eSequence['structure']['id'];

		$items = '<a href="/sequence/sequence:update?structure='.$structure.'&id='.$eSequence['id'].'&add=1" class="dropdown-item">'.s("Ajouter une autre production").'</a>';
		// Les gestes de la publication s'ouvrent sur leur propre trait
		$items .= $publication;

		$danger = match($eSequence['status']) {
			Sequence::ACTIVE => '<a data-ajax="/sequence/sequence:doUpdateStatus" post-structure="'.$structure.'" post-id="'.$eSequence['id'].'" post-status="'.Sequence::CLOSED.'" class="dropdown-item">'.s("Archiver l'itinéraire").'</a>',
			Sequence::CLOSED => '<a data-ajax="/sequence/sequence:doUpdateStatus" post-structure="'.$structure.'" post-id="'.$eSequence['id'].'" post-status="'.Sequence::ACTIVE.'" class="dropdown-item">'.s("Désarchiver l'itinéraire").'</a>'
		};

		$danger .= '<a data-ajax="/sequence/sequence:doDelete" post-structure="'.$structure.'" post-id="'.$eSequence['id'].'" data-confirm="'.s("Voulez-vous réellement supprimer cet itinéraire technique ?").'" class="dropdown-item">'.s("Supprimer l'itinéraire").'</a>';

		return \main\DesignUi::getDiscMore($items, $danger);

	}

	public function getDetails(Sequence $eSequence): string {

		$h = '';

		if($eSequence['status'] === Sequence::CLOSED) {

			$h .= '<div class="util-block mt-1">';

				$h .= \Asset::icon('lock-fill');
				$h .= ' '.s("Cet itinéraire technique est archivé, il ne peut plus être utilisé sur de nouvelles séries.");

			$h .= '</div>';

		}

		if($eSequence['description'] !== NULL) {

			$h .= '<div class="sequence-header-description util-block">';

				$description = new \editor\EditorUi()->value($eSequence['description']);

				$h .= '<span class="sequence-header-description-icon">'.\Asset::icon('chat-right-text').'</span>';
				$h .= '<span>'.$description.'</span>';

			$h .= '</div>';

		}

		return $h;

	}

	public function getPhotos(Sequence $eSequence, \Collection $cPhoto): string {

		if($cPhoto->empty() and $eSequence->canWrite() === FALSE) {
			return '';
		}

		$h = '';

		$h .= '<h3 id="scroll-photos">'.s("Photos").'</h3>';

		if($eSequence->canWrite()) {

			$h .= '<p data-media="gallery" post-structure="'.$eSequence['structure']['id'].'" post-sequence="'.$eSequence['id'].'">';
				$h .= \Asset::icon('plus-circle').' '.new \media\GalleryUi()->getBothLinks();
			$h .= '</p>';

		}

		if($cPhoto->notEmpty()) {
			$h .= new \gallery\PhotoUi()->getList($cPhoto, NULL, 4);
		}

		return $h;

	}

	public function getSeries(Sequence $eSequence, \Collection $ccSeries): string {

		if($eSequence->canWrite() === FALSE or $ccSeries->empty()) {
			return '';
		}

		$template = 'grid-template-columns: 50px minmax(200px, 1fr) 75px'.str_repeat(' 75px 100px', $eSequence['cCrop']->count());

		$h = '';

		$h .= '<h3 id="sequence-series">'.s("Séries créées").'</h3>';

		$h .= '<div class="sequence-series-wrapper sequence-series-wrapper-'.$eSequence['cCrop']->count().'">';

			$h .= '<div class="sequence-series-header">';

				$h .= '<div class="sequence-series-item" style="'.$template.'">';

					$h .= '<div></div>';
					$h .= '<div></div>';
					$h .= '<div></div>';

					foreach($eSequence['cCrop'] as $eCrop) {

						$h .= '<div class="util-table-header text-center sequence-series-item-crop" style="grid-column: span 2">';
							$h .= \plant\PlantUi::getVignette($eCrop['plant'], '2rem').' ';
							$h .= encode($eCrop['plant']['name']);
						$h .= '</div>';

					}

				$h .= '</div>';

				$h .= '<div class="sequence-series-item" style="'.$template.'">';

					$h .= '<div class="util-table-header">'.s("Saison").'</div>';
					$h .= '<div class="util-table-header">'.s("Série").'</div>';
					$h .= '<div class="util-table-header">'.s("Surface").'</div>';

					foreach($eSequence['cCrop'] as $eCrop) {

						$h .= '<div class="util-table-header text-end">';
							$h .= s("Récolte");
						$h .= '</div>';

						$h .= '<div class="util-table-header text-end sequence-series-item-crop">';
							$h .= s("Rendement");
						$h .= '</div>';

					}

				$h .= '</div>';
			$h .= '</div>';

			$h .= '<div class="sequence-series-body">';

			foreach($ccSeries as $season => $cSeries) {

				foreach($cSeries as $eSeries) {

					$h .= '<div class="sequence-series-item" style="'.$template.'">';

						$h .= '<div class="sequence-series-item-season">';
							$h .= $season;
						$h .= '</div>';

						$h .= \series\SeriesUi::link($eSeries);

						$h .= '<div>';
							$h .= s("{area} m²", ['area' => $eSeries['area'] ?: '?']);
						$h .= '</div>';

						foreach($eSequence['cCrop'] as $eCrop) {

							if($eSeries['ccCultivation']->offsetExists($eCrop['plant']['id'])) {

								$cCultivation = $eSeries['ccCultivation'][$eCrop['plant']['id']];

								$h .= '<div class="text-end">';
									foreach($cCultivation as $eCultivation) {
										$h .= new \series\CultivationUi()->getHarvestedByUnits($eCultivation);
									}
								$h .= '</div>';

								$h .= '<div class="text-end sequence-series-item-crop">';
									foreach($cCultivation as $eCultivation) {
										$h .= '<span class="annotation">'.new \series\CultivationUi()->getYieldByUnits($eSeries, $eCultivation).'</span><br/>';
									}
								$h .= '</div>';

							} else {

								$h .= '<div class="text-end">';
									$h .= '-';
								$h .= '</div>';

								$h .= '<div class="text-end sequence-series-item-crop">';
									$h .= '-';
								$h .= '</div>';

							}

						}

					$h .= '</div>';

				}

			}

			$h .= '</div>';

		$h .= '</div>';


		return $h;

	}

	public function getComment(Sequence $eSequence): string {

		if($eSequence['comment'] === NULL) {
			return '';
		}

		$h = '<div class="util-note">';

			$h .= '<span class="util-note-pin">'.\Asset::icon('pin-angle-fill').'</span>';

			$h .= \main\DesignUi::getTitle('h3', s("Commentaire"), '<a href="/sequence/sequence:updateComment?structure='.$eSequence['structure']['id'].'&id='.$eSequence['id'].'" class="btn btn-only-icon btn-color-primary">'.\Asset::icon('pencil-fill').'</a>');

			$h .= new \editor\EditorUi()->value($eSequence['comment']);

		$h .= '</div>';

		return $h;

	}

	/**
	 * « Nouvel itinéraire » ouvre la recherche d'une espèce, comme le « + » du Plan de culture
	 * (\series\SeriesUi::createFrom()) : l'espèce choisie ouvre create() (sequence.js).
	 */
	public function createFrom(Sequence $eSequence): \Panel {

		$eSequence->expects(['structure']);

		$form = new \util\FormUi();

		$h = '<div id="sequence-create-from" data-structure="'.$eSequence['structure']['id'].'">';
			// La recherche d'une espèce est celle d'une production de série (\series\CultivationUi::p()), sous la loupe et le
			// libellé du « + » du Plan de culture (\series\SeriesUi::createFrom()). Elle ne propose pas d'itinéraire, qu'il
			// ne s'agit pas de recopier ici
			$h .= $form->dynamicField(new \series\Cultivation(['structure' => $eSequence['structure']]), 'plant', function($d) {
				$d->prepend = \Asset::icon('search');
				$d->placeholder = s("Espèce");
				$d->name = 'plant';
				$d->autocompleteDispatch = '#sequence-create-from';
				$d->autocompleteDefault = new \plant\Plant();
				$d->autocompleteWidth = 'group';
			});
		$h .= '</div>';

		return new \Panel(
			id: 'panel-sequence-create',
			title: s("Créer un itinéraire technique"),
			body: $h,
			width: \Panel::RECORD,
			attributes: ['class' => 'panel-series-create']
		);

	}

	/**
	 * Créer un itinéraire, en un panneau comme Ajouter une série (\series\SeriesUi::createFromPlant()) et sur le même
	 * formulaire que Modifier l'itinéraire (update()) : la production de l'espèce choisie, « Ajouter une production »
	 * pour une association, puis l'itinéraire. Tant qu'une production n'a pas sa semaine d'implantation, une phrase le
	 * dit et « Ajouter une production » attend (SeriesWrite.updateMissing()). Un itinéraire sans semaine reste créable :
	 * la phrase ne dit donc pas qu'il faut la poser pour terminer.
	 */
	public function create(Sequence $eSequence, \series\Cultivation $eCultivation, \plant\Plant $ePlant, \Collection $cAction, int $season): \Panel {

		$eSequence->expects(['structure', 'cycle', 'use']);

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->hidden('structure', $eSequence['structure']);
		$h .= $form->hidden('index', 0);
		$h .= $form->hidden('season', $season);

		$h .= '<div id="series-create-plant-list" '.attrs([
			'data-cycle' => $eSequence['cycle'],
			'data-production-name' => 'crop',
			'data-add-url' => '/sequence/sequence:createAddPlant',
		]).'>';
			$h .= new \series\SeriesUi()->addFromPlant($eCultivation['series'], $eCultivation, $ePlant, 0, $cAction, $form, itinerary: TRUE);
		$h .= '</div>';

		$h .= $this->getAddPlant($form, $eSequence);

		$h .= \main\DesignUi::getCallout('todo', s("Choisissez l'implantation de chaque production, puis sa semaine de semis direct ou de plantation."), attributes: ['data-series-create-missing']);

		$h .= $this->getLayout($form, $eSequence, ['name', 'cycle', 'perennialLifetime', 'mode'], [
			// Le nom suit les espèces tant qu'on ne l'a pas changé (Series.updateName())
			'name' => function(\PropertyDescriber $d) {
				$d->attributes['data-auto'] = 'true';
				$d->attributes['oninput'] = 'Series.changeNameAuto(this)';
			},
			'cycle' => fn(\PropertyDescriber $d) => $d->field = 'segments',
			'perennialLifetime' => function(\PropertyDescriber $d) {
				$d->groupLabel = TRUE;
				$d->prepend = NULL;
				$d->label = s("Durée de vie de la culture");
			},
			'description' => function(\PropertyDescriber $d) use($eSequence) {
				$d->options = ['draftIn' => $eSequence['structure']] + ($d->options ?? []);
			},
		]);

		return new \Panel(
			id: 'panel-sequence-create',
			title: s("Créer un itinéraire technique"),
			dialogOpen: $form->openAjax('/sequence/sequence:doCreate', ['id' => 'series-create-plant', 'class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(s("Créer l'itinéraire technique")),
			width: \Panel::RECORD,
			attributes: ['class' => 'panel-series-create']
		);

	}

	// « Ajouter une production », qu'on ouvre sur la recherche d'une espèce, dans Créer et Modifier l'itinéraire
	protected function getAddPlant(\util\FormUi $form, Sequence $eSequence, bool $open = FALSE): string {

		$h = '<div id="series-add-plant" class="series-write-add" '.($open ? 'onrender="Series.openAddPlant()"' : '').'>';
			$h .= '<a class="btn btn-outline-primary" data-series-add-open>'.\Asset::icon('plus-circle').' '.s("Ajouter une production").'</a>';
			$h .= '<div class="series-write-add-field hide" data-series-add-field>';
				// La recherche d'une espèce est celle d'une production de série (\series\CultivationUi::p())
				$h .= $form->dynamicField(new \series\Cultivation(['structure' => $eSequence['structure']]), 'plant', function($d) {
					$d->placeholder = s("Rechercher une espèce");
					$d->name = 'newPlant';
					$d->autocompleteDispatch = '#series-add-plant';
					$d->autocompleteDefault = new \plant\Plant();
					$d->autocompleteWidth = 'group';
				});
				$h .= '<a class="btn btn-outline-primary" data-series-add-cancel>'.s("Annuler").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La carte Itinéraire de Créer et de Modifier l'itinéraire : `$fields` en tête, puis l'utilisation du sol, la planche
	 * en deux champs côte à côte et la description, comme la carte Série d'une série. Le mode et l'utilisation du sol
	 * se choisissent en segments.
	 */
	protected function getLayout(\util\FormUi $form, Sequence $eSequence, array $fields, array $callbacks): string {

		array_push($fields,
			'use',
			\util\FormUi::row(['bedWidth', 'alleyWidth'], s("Planche"), after: \structure\StructureUi::getAlleyWarning(), attributes: [
				'class' => ($eSequence['use'] === Sequence::BED) ? '' : 'hide',
				'data-series-bed' => TRUE,
			], columns: 2),
			'description',
		);

		return $form->layout($eSequence, [
			[
				'title' => s("Itinéraire"),
				'attributes' => ['class' => 'form-columns form-columns-33 form-columns-xs'],
				'fields' => $fields,
			],
		], $callbacks + [
			'mode' => \series\SeriesUi::getModeSegments(...),
			'use' => function(\PropertyDescriber $d) {
				$d->field = 'segments';
				$d->attributes = [];
			},
			// Sous le libellé « Planche », chaque largeur garde ce qui la distingue de l'autre
			'bedWidth' => function(\PropertyDescriber $d) {
				$d->label = s("Largeur travaillée");
				$d->group = [];
			},
			'alleyWidth' => function(\PropertyDescriber $d) {
				$d->label = s("Passe-pied");
				$d->labelAfter = NULL;
				$d->group = [];
			},
		]);

	}

	/**
	 * Modifier l'itinéraire, en un panneau comme Modifier la série (\series\SeriesUi::update()), dont il reprend
	 * l'identifiant de formulaire, que visent les écoutes de series.js et seriesWrite.js : chaque production par le bloc
	 * de production d'une série (\series\SeriesUi::addFromPlant(), `itinerary`), sur les productions virtuelles de
	 * \series\CultivationLib::getForSequenceForm(), puis l'itinéraire. Une production retirée de l'écran part à
	 * « Enregistrer » (SequenceLib::prepareUpdate()). `$focus` ouvre l'écran sur une production, `$add` sur l'ajout.
	 */
	public function update(Sequence $eSequence, \Collection $cCultivation, \Collection $cAction, bool $add = FALSE, int $focus = 0): \Panel {

		$eSequence->expects(['structure', 'cycle', 'use', 'cCrop']);

		$form = new \util\FormUi(['columns' => 1]);

		$h = $form->hidden('structure', $eSequence['structure']);
		$h .= $form->hidden('id', $eSequence['id']);
		$h .= $form->hidden('index', $cCultivation->count() - 1);
		$h .= $form->hidden('season', $cCultivation->first()['series']['season']);

		// Comme sur une série, ce qui est propre à l'itinéraire vit dans le corps du panneau, que Lime repeint à chaque
		// ouverture. Les routes d'ajout et de changement d'espèce sont celles de l'itinéraire (series.js)
		$h .= '<div id="series-create-plant-list" '.attrs([
			'data-cycle' => $eSequence['cycle'],
			'data-cultivations' => implode(' ', $eSequence['cCrop']->getIds()),
			'data-production-name' => 'crop',
			'data-add-url' => '/sequence/sequence:addPlant',
			'data-change-url' => '/sequence/sequence:changePlant',
			'data-confirm-remove' => s("Vous allez supprimer de l'itinéraire les productions retirées, avec leurs interventions. Enregistrer quand même ?"),
			'onrender' => 'Series.showOrHideDeletePlant()',
		]).'>';

			$index = 0;

			foreach($cCultivation as $eCultivation) {
				$h .= new \series\SeriesUi()->addFromPlant($eCultivation['series'], $eCultivation, $eCultivation['plant'], $index, $cAction, $form, focus: ($eCultivation['crop']['id'] === $focus), itinerary: TRUE);
				$index++;
			}

		$h .= '</div>';

		$h .= $this->getAddPlant($form, $eSequence, open: $add);

		$fields = [
			'name',
			\util\FormUi::html($form->group(self::p('cycle')->label, self::p('cycle')->values[$eSequence['cycle']], attributes: ['for' => FALSE])),
		];

		if($eSequence['cycle'] === Sequence::PERENNIAL) {
			$fields[] = 'perennialLifetime';
		}

		$fields[] = 'mode';

		$h .= $this->getLayout($form, $eSequence, $fields, [
			// Le nom d'un itinéraire ne suit pas ses espèces (Series.updateName())
			'name' => fn(\PropertyDescriber $d) => $d->attributes['data-auto'] = 'false',
			'perennialLifetime' => function(\PropertyDescriber $d) {
				$d->groupLabel = TRUE;
				$d->prepend = NULL;
				$d->label = s("Durée de vie de la culture");
				$d->group = [];
			},
		]);

		return new \Panel(
			id: 'panel-sequence-update',
			title: s("Modifier l'itinéraire technique"),
			subTitle: self::getPanelHeader($eSequence),
			dialogOpen: $form->openAjax('/sequence/sequence:doUpdate', ['id' => 'series-create-plant', 'class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $form->submit(s("Enregistrer")),
			width: \Panel::RECORD,
			attributes: ['class' => 'panel-series-create']
		);

	}

	/**
	 * Dupliquer l'itinéraire, comme Dupliquer une série sans saison ni assolement : chaque copie se nomme et se décale en
	 * semaines sur la frise de la saison de référence, aux années n-1, n et n+1 de l'itinéraire. Sans rien changer,
	 * le panneau crée une seule copie de tout, à la même place.
	 *
	 * @param \Collection $cCultivation Les productions comme des cultures de série (CultivationLib::getForSequenceDuplicate())
	 * @param \Collection $cAction Les actions des interventions de l'itinéraire
	 * @param array $weekMonths L'axe, semaine => mois (SeriesLib::getDuplicateWeekMonthsOn())
	 * @param array $weekWindow La part de l'axe montrée à l'ouverture (SeriesLib::getDuplicateWindow())
	 */
	public function duplicate(Sequence $eSequence, int $season, \Collection $cCultivation, \Collection $cAction, array $weekMonths, array $weekWindow): \Panel {

		$eSequence->expects(['id', 'name', 'status', 'mode', 'structure']);

		\Asset::js('series', 'seriesDuplicate.js');
		\Asset::css('series', 'seriesWrite.css');
		\Asset::css('series', 'seriesPlan.css');
		\Asset::css('series', 'cultivation.css');

		$uiSeries = new \series\SeriesUi();
		$uiCultivation = new \series\CultivationUi();

		$form = new \util\FormUi();

		$eSeries = $cCultivation->notEmpty() ? $cCultivation->first()['series'] : new \series\Series(['season' => $season]);

		$yearLabels = [
			$season - 1 => s("Année n-1"),
			$season => s("Année n"),
			$season + 1 => s("Année n+1"),
		];

		// Sous les pastilles, l'année tient en peu de place : « s51, n-1 » reste lisible au bord de la frise
		$weekYearLabels = [
			$season - 1 => s("n-1"),
			$season + 1 => s("n+1"),
		];

		$texts = [
			'week' => s("s{value}", ['value' => '{value}']),
			'weekYear' => s("s{week}, {year}", ['week' => '{week}', 'year' => '{year}']),
			'yearLabels' => [-1 => $weekYearLabels[$season - 1], 1 => $weekYearLabels[$season + 1]],
			'weekOne' => s("1 semaine"),
			'weeks' => s("{value} semaines", ['value' => '{value}']),
		];

		$h = $form->openAjax('/sequence/sequence:doDuplicate', [
			'id' => 'series-duplicate',
			'data-series-duplicate' => TRUE,
			'onrender' => 'SeriesDuplicate.start(this)',
			'data-interval' => json_encode(['min' => -SequenceSetting::SHIFT_MAX, 'max' => SequenceSetting::SHIFT_MAX]),
			'data-copies' => \series\SeriesSetting::DUPLICATE_LIMIT,
			'data-many' => '0',
			'data-weeks' => count($weekMonths),
			'data-window' => json_encode($weekWindow),
			'style' => '--series-duplicate-weeks: '.count($weekMonths).'; --series-duplicate-from: '.$weekWindow['from'].'; --series-duplicate-visible: '.($weekWindow['to'] - $weekWindow['from'] + 1),
			'data-season' => $season,
			'data-texts' => json_encode($texts),
		]);

			$h .= $form->hidden('structure', $eSequence['structure']);
			$h .= $form->hidden('id', $eSequence);

			$h .= '<div class="series-duplicate-grid">';

				$h .= '<div class="series-duplicate-row series-duplicate-axis">';
					$h .= '<div></div>';
					$h .= '<div class="series-duplicate-shift-cell series-duplicate-shift-title">';
						$h .= '<div class="util-table-header hide-sm-down">'.s("Décaler la copie").'</div>';
					$h .= '</div>';
					$h .= '<div class="series-duplicate-frises"><div class="series-duplicate-cultivation"><div></div><div class="cultivation-frise series-duplicate-window"><div class="series-duplicate-track">'.$uiCultivation->getListSeason(new \map\Configuration(), $season, hasWeeks: TRUE, weekMonths: $weekMonths, yearLabels: $yearLabels).'</div></div></div></div>';
					$h .= '<div></div>';
				$h .= '</div>';

				$h .= '<div class="series-duplicate-body">';

					$h .= '<div class="series-duplicate-lines series-duplicate-window"><div class="series-duplicate-track">'.$uiCultivation->getListGrid(new \map\Configuration(), $season, hasWeeks: TRUE, weekMonths: $weekMonths).'</div></div>';

					$h .= '<div class="series-duplicate-row series-duplicate-original">';
						$h .= '<div class="series-duplicate-name"><span class="util-annotation">'.s("Original").'</span><br>'.self::link($eSequence).'</div>';
						$h .= '<div></div>';
						$h .= $uiSeries->getDuplicateWeeks($eSeries, $cCultivation, yearLabels: $weekYearLabels);
						$h .= $uiSeries->getDuplicateFrises($eSeries, $cCultivation, $weekMonths, FALSE, FALSE, $weekYearLabels);
						$h .= '<div></div>';
					$h .= '</div>';

					$h .= '<div class="series-duplicate-copy" data-copy="0">';

						$h .= '<div class="series-duplicate-row series-duplicate-series" data-season="'.$season.'" data-name="'.encode($eSequence['name']).'" data-field-name="name" data-field-interval="shift" data-field-wrapper="sequence-copy">';

							$h .= '<div class="series-duplicate-name" data-wrapper="sequence-copy-0-name">';
								$h .= $uiSeries->getDuplicateNameField($form, 'name[0]', $this->getDuplicateName($eSequence), Sequence::model()->getPropertyRange('name')[1]);
							$h .= '</div>';

							$h .= $uiSeries->getDuplicateShift($form, 'shift[0]', 'sequence-copy-0', limit: FALSE);
							$h .= $uiSeries->getDuplicateWeeks($eSeries, $cCultivation, TRUE, $weekYearLabels);
							$h .= $uiSeries->getDuplicateFrises($eSeries, $cCultivation, $weekMonths, TRUE, FALSE, $weekYearLabels);
							$h .= $uiSeries->getDuplicateRemove();

						$h .= '</div>';

					$h .= '</div>';

				$h .= '</div>';

				$h .= '<div class="series-duplicate-row">';
					$h .= '<div class="series-duplicate-add"><a class="btn btn-sm btn-outline-primary" data-series-duplicate-add>'.\Asset::icon('plus-circle').' '.s("Ajouter une copie").'</a></div>';
				$h .= '</div>';

			$h .= '</div>';

			if($cAction->notEmpty()) {

				$h .= $form->group(content: '<h3>'.s("Contenu").'</h3>');

				// L'implantation et la récolte se copient toujours (SequenceLib::duplicate())
				$h .= $uiSeries->getDuplicateActionsField($form, $cAction, [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION, ACTION_RECOLTE]);

			}

			$h .= $form->group(
				content: $form->submit(s("Dupliquer"), ['data-waiter' => s("Duplication en cours...")])
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-sequence-duplicate',
			title: s("Dupliquer l'itinéraire technique"),
			subTitle: self::getPanelHeader($eSequence),
			body: $h
		);

	}

	public function updateComment(Sequence $eSequence): \Panel {

		$form = new \util\FormUi();

		$h = '';

		$h .= $form->hidden('structure', $eSequence['structure']);
		$h .= $form->hidden('id', $eSequence['id']);
		$h .= $form->dynamicField($eSequence, 'comment');

		$footer = \main\DesignUi::getActionBar(
			$form->submit(s("Enregistrer")),
			($eSequence['comment'] !== NULL) ? '<a data-ajax="/sequence/sequence:doUpdateComment" post-structure="'.$eSequence['structure']['id'].'" post-id="'.$eSequence['id'].'" post-comment="" data-confirm="'.s("Supprimer le commentaire ?").'" class="btn btn-outline-primary">'.s("Supprimer").'</a>' : ''
		);

		return new \Panel(
			id: 'panel-sequence-update',
			title: s("Commentaire de l'itinéraire"),
			dialogOpen: $form->openAjax('/sequence/sequence:doUpdateComment', ['class' => 'panel-dialog']),
			dialogClose: $form->close(),
			body: $h,
			footer: $footer
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Sequence::model()->describer($property, [
			'name' => s("Nom de l'itinéraire technique"),
			'description' => s("Description de l'itinéraire technique"),
			'author' => s("Auteur"),
			'structure' => s("Structure"),
			'plantsList' => s("Espèces"),
			'duplicateOf' => s("Crée à partir de"),
			'use' => s("Utilisation du sol"),
			'bedWidth' => s("Largeur de planche"),
			'alleyWidth' => s("Largeur de passe-pieds entre les planches"),
			'mode' => s("Mode de culture"),
			'cycle' => s("Cycle de culture"),
			'createdAt' => s("Créé le"),
		]);

		switch($property) {

			case 'name' :
				$d->attributes = [
					'placeholder' => s("Ex. : Épinard de printemps")
				];
				break;

			case 'cycle' :
				$d->values = [
					Sequence::ANNUAL => s("Culture annuelle"),
					Sequence::PERENNIAL => s("Culture pérenne"),
				];
				$d->attributes = [
					'data-action' => 'sequence-cycle-change',
					'columns' => 2,
				];
				$d->required = TRUE;
				break;

			case 'perennialLifetime' :
				$d->groupLabel = FALSE;
				$d->prepend = s("Durée de vie de la culture").'&nbsp;&nbsp;'.\Asset::icon('arrow-right');
				$d->unit = s("saison(s)");
				$d->after = '<small>'.s("Vous pouvez laisser vide si la durée de vie n'est pas connue à ce jour.").'</small>';
				$d->group = function(Sequence $e) {

					$e->expects(['cycle']);

					return [
						'id' => 'sequence-write-perennial-lifetime',
						'style' => ($e['cycle'] === \sequence\Sequence::PERENNIAL) ? '' : 'display: none'
					];

				};
				break;

			case 'use' :
				$d->values = [
					Sequence::BED => s("Culture sur planches"),
					Sequence::BLOCK => s("Culture sur surface libre"),
				];
				$d->attributes = [
					'data-action' => 'sequence-use-change',
					'columns' => 2,
				];
				$d->required = TRUE;
				break;

			case 'bedWidth' :
				$d->unit = s("cm");
				$d->group = function(Sequence $e) {

					$use = $e['use'] ?? NULL;

					return [
						'style' => ($use === Sequence::BED) ? '' : 'display: none'
					];

				};
				break;

			case 'alleyWidth' :
				$d->unit = s("cm");
				$d->labelAfter = \structure\StructureUi::getAlleyWarning();
				$d->group = function(Sequence $e) {

					$use = $e['use'] ?? NULL;

					return [
						'style' => ($use === Sequence::BED) ? '' : 'display: none'
					];

				};
				break;

			case 'mode' :
				$d->values = [
					Sequence::GREENHOUSE => s("Sous abri"),
					Sequence::OPEN_FIELD => s("Plein champ"),
					Sequence::MIX => s("Mixte"),
				];
				$d->attributes = [
					'columns' => 3,
				];
				$d->required = TRUE;
				break;

		}

		return $d;

	}

}
?>
