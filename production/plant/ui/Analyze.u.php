<?php
namespace plant;

class AnalyzeUi {

	public function __construct() {

		\Asset::css('plant', 'analyze.css');

		\Asset::css('main', 'chart.css');
		\Asset::js('main', 'chart.js');

	}

	public function getArea(array $seasons, int $season, array $area, array $areaByGreenhouse): string {

		$h = $this->getAreaByGreenhouse($areaByGreenhouse);
		$h .= $this->getAreaSummary($seasons, $season, $area);
		$h .= $this->getAreaContent($seasons, $area);

		return $h;

	}

	public function getAreaByGreenhouse(array $areaByGreenhouse): string {

		$h = '<div class="util-cards util-cards-3 mb-2">';

			foreach([
				'area' => s("Surface des planches"),
				'areaField' => s("En plein champ"),
				'areaGreenhouse' => s("Sous abri")
			] as $key => $label) {

				$h .= '<div class="util-card">';
					$h .= '<div class="util-card-title">'.$label.'</div>';
					$h .= '<div class="analyze-plant-area-value">'.s("{value} m²", \util\TextUi::number($areaByGreenhouse[$key], 0)).'</div>';

					if($key !== 'area' and $areaByGreenhouse['area'] > 0) {
						$h .= '<div class="util-annotation">'.s("{value} % de la surface", round($areaByGreenhouse[$key] / $areaByGreenhouse['area'] * 100)).'</div>';
					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getAreaSummary(array $seasons, int $currentSeason, array $area): string {

		$h = '<br/>';

		$h .= '<h3>'.s("Surfaces développées").'</h3>';

		$h .= '<div class="util-overflow-md mb-2">';

			$h .= '<table class="tr-even">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th></th>';
						foreach($seasons as $season) {
							$h .= '<th class="text-end">'.s("Saison {value}", $season).'</th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

					foreach(['Annual', 'Perennial'] as $type) {

						$h .= '<tr>';
							$h .= '<td>';
								$h .= match($type) {
									'Annual' => s("Espèces annuelles"),
									'Perennial' => s("Espèces pérennes"),
								};
							$h .= '</td>';

							foreach($seasons as $season) {
								$h .= '<td class="text-end '.($season === $currentSeason ? ' selected' : '').'">'.s("{value} m²", \util\TextUi::number($area[$season]['bedsAreaDeveloped'.$type] + $area[$season]['blockAreaDeveloped'.$type], precision: 0)).'</td>';
							}

						$h .= '</tr>';

					}

				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}


	public function getAreaContent(array $seasons, array $area): string {

		$h = '<h3>'.s("Cultures sur planches permanentes").'</h3>';

		$h .= '<div class="util-overflow-md stick-xs">';

			$h .= '<table class="tr-even analyze-plant-area">';
				$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th></th>';
					foreach($seasons as $season) {
						$h .= '<th class="analyze-plant-area-season">'.$season.'</th>';
						$h .= '<th></th>';
					}
				$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';
					$h .= '<tr>';
						$h .= '<td>'.s("Nombre de planches déclarées").'</td>';
						foreach($seasons as $season) {
							$h .= '<td class="text-end">'.$area[$season]['beds'].'</td>';
							$h .= '<td></td>';
						}
					$h .= '</tr>';
					$h .= '<tr>';
						$h .= '<td>'.s("Surface des planches déclarées").'</td>';
						foreach($seasons as $season) {
							$h .= '<td class="text-end">'.s("{value} m²", \util\TextUi::number($area[$season]['bedsArea'], 0)).'</td>';
							$h .= '<td></td>';
						}
					$h .= '</tr>';
					if($area[$season]['beds'] > 0) {

						$h .= '<tr>';
							$h .= '<td class="text-sm">&nbsp;&nbsp;'.\Asset::icon('arrow-return-right').'&nbsp;&nbsp;'.s("Surface cultivée avec des espèces annuelles").'</td>';
							foreach($seasons as $season) {
								$h .= '<td class="text-end">'.s("{value} m²", \util\TextUi::number($area[$season]['bedsAreaAnnual'], 0)).'</td>';
								$h .= '<td>';
									if($area[$season]['bedsArea'] > 0) {
										$h .= '<div class="util-annotation">';
											$h .= \util\TextUi::pc($area[$season]['bedsAreaAnnual'] / $area[$season]['bedsArea'] * 100);
										$h .= '</div>';
									}
								$h .= '</td>';
							}
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td class="text-sm">&nbsp;&nbsp;'.\Asset::icon('arrow-return-right').'&nbsp;&nbsp;'.s("Surface cultivée avec des espèces pérennes").'</td>';
							foreach($seasons as $season) {
								$h .= '<td class="text-end">'.s("{value} m²", \util\TextUi::number($area[$season]['bedsAreaPerennial'], 0)).'</td>';
								$h .= '<td>';
									if($area[$season]['bedsArea'] > 0) {
										$h .= '<div class="util-annotation">';
											$h .= \util\TextUi::pc($area[$season]['bedsAreaPerennial'] / $area[$season]['bedsArea'] * 100);
										$h .= '</div>';
									}
								$h .= '</td>';
							}
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td>'.s("Nombre d'espèces cultivées").'</td>';
							foreach($seasons as $season) {
								$h .= '<td class="text-end">'.$area[$season]['bedsPlants'].'</td>';
								$h .= '<td></td>';
							}
						$h .= '</tr>';

					}

				$h .= '</tbody>';
			$h .= '</table>';
			$h .= '<br/>';
			$h .= '<h4>'.s("Pour les espèces annuelles").'</h4>';
			$h .= '<table class="tr-even analyze-plant-area">';
				$h .= '<thead class="analyze-plant-area-developed">';
					$h .= '<tr>';
						$h .= '<th></th>';
						foreach($seasons as $season) {
							$h .= '<th class="analyze-plant-area-season">'.$season.'</th>';
							$h .= '<th></th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';
					$h .= '<tr>';
						$h .= '<td>';
							$h .= s("Surface développée");
							$h .= '<div class="util-annotation">'.s("Surface réellement couverte par des séries au cours de la saison").'</div>';
						$h .= '</td>';
						foreach($seasons as $season) {
							$h .= '<td class="text-end">'.s("{value} m²", \util\TextUi::number($area[$season]['bedsAreaDevelopedAnnual'])).'</td>';
							$h .= '<td></td>';
						}
					$h .= '</tr>';
					$h .= '<tr>';
						$h .= '<td>'.s("Taux d'utilisation annuel des planches cultivées").'</td>';
						foreach($seasons as $season) {
							$h .= '<td class="text-end">'.($area[$season]['bedsAreaRateAnnual'] ? \util\TextUi::number($area[$season]['bedsAreaRateAnnual'], 1) : \util\TextUi::none()).'</td>';
							$h .= '<td></td>';
						}
					$h .= '</tr>';
				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		$h .='<br/>';
		$h .= '<h3>'.s("Cultures sur surfaces libres et planches temporaires").'</h3>';

		$h .= '<div class="util-overflow-md stick-xs">';

			$h .= '<table class="tr-even analyze-plant-area">';
				$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th></th>';
					foreach($seasons as $season) {
						$h .= '<th class="analyze-plant-area-season">'.$season.'</th>';
						$h .= '<th></th>';
					}
				$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';
					$h .= '<tr>';
						$h .= '<td>'.s("Surface développée avec des espèces annuelles").'</td>';
						foreach($seasons as $season) {
							$h .= '<td class="text-end">'.s("{value} m²", \util\TextUi::number($area[$season]['blockAreaDevelopedAnnual'], 0)).'</td>';
							$h .= '<td></td>';
						}
					$h .= '</tr>';
					$h .= '<tr>';
						$h .= '<td>'.s("Surface développée avec des espèces pérennes").'</td>';
						foreach($seasons as $season) {
							$h .= '<td class="text-end">'.s("{value} m²", \util\TextUi::number($area[$season]['blockAreaDevelopedPerennial'], 0)).'</td>';
							$h .= '<td></td>';
						}
					$h .= '</tr>';
					$h .= '<tr>';
						$h .= '<td>'.s("Nombre d'espèces cultivées").'</td>';
						foreach($seasons as $season) {
							$h .= '<td class="text-end">'.$area[$season]['blockPlants'].'</td>';
							$h .= '<td></td>';
						}
					$h .= '</tr>';
				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	public function getPlant(int $season, \Collection $ccCultivationPlant, \Search $search): string {

		$h = '';

		if($ccCultivationPlant->offsetExists($season) === FALSE) {
			$h = \main\DesignUi::getEmpty(s("Aucune espèce n'a été cultivée dans une série cette année."));
		} else {
			$h .= '<div>';
				$h .= $this->getSearch($search, 'analyze-plant-search');
			$h .= '</div>';
			$h .= '<div class="analyze-chart-table">';
				$h .= $this->getBestPlantsPie($ccCultivationPlant, $season);
				$h .= $this->getBestPlantsTable($ccCultivationPlant, $season, clone $search);
			$h .= '</div>';
		}


		return $h;

	}

	public function getFamily(int $season, array $area, \Collection $ccCultivationFamily, \Search $search): string {

		$h = '';

		if($ccCultivationFamily->offsetExists($season) === FALSE) {
			$h = \main\DesignUi::getEmpty(s("Aucune famille botanique n'a été cultivée dans une série cette année."));
		} else {
			$h .= '<div>';
				$h .= $this->getSearch($search, 'analyze-family-search');
			$h .= '</div>';
			$h .= '<div class="analyze-chart-table">';
				$h .= $this->getBestFamiliesPie($ccCultivationFamily, $season);
				$h .= $this->getBestFamiliesTable($ccCultivationFamily, $area, $season, clone $search);
			$h .= '</div>';
		}


		return $h;

	}

	public function getRotation(\structure\Structure $eStructure, array $seasons, array $area, \Collection $cPlantFamily, \Collection $cBed, array $rotations): string {

		$h = '';

		if($cPlantFamily->empty()) {
			$h .= \main\DesignUi::getEmpty(s("Aucune famille botanique n'a été cultivée sur planche permanente cette année."));
		} else {

			$h .= \main\DesignUi::getCallout('info', s("Les rotations ne peuvent être affichées que pour les planches permanentes."));

			$h .= '<div class="tabs tabs-v" id="plant-rotation" onrender="'.encode('Lime.Tab.restore(this, "family-'.$cPlantFamily->first()['id'].'")').'">';

				$h .= '<div class="tabs-item">';
					foreach($cPlantFamily as $ePlantFamily) {
						$h .= \main\DesignUi::getTabItem('family-'.$ePlantFamily['id'], encode($ePlantFamily['name']));
					}
				$h .= '</div>';
				$h .= '<div class="tabs-panel">';

				foreach($cPlantFamily as $ePlantFamily) {

					$h .= '<div class="tab-panel" data-tab="family-'.$ePlantFamily['id'].'">';
						$h .= $this->getRotationByFamily($eStructure, $seasons, $area, $ePlantFamily, $cBed, $rotations);
					$h .= '</div>';

				}

				$h .= '</div>';
			$h .= '</div>';

		}


		return $h;

	}

	protected function getRotationByFamily(\structure\Structure $eStructure, array $seasons, array $area, \reference\PlantFamily $ePlantFamily, \Collection $cBed, array $rotations): string {

		$seasonsDisplayed = count($seasons);
		$currentSeason = last($seasons);

		$beds = $this->getRotationByBed($ePlantFamily, $cBed, $rotations);

		$h = '<h2>'.encode($ePlantFamily['name']).'</h2>';
		$h .= '<div class="util-overflow-sm">';
			$h .= '<table class="analyze-rotation">';
				$h .= '<thead>';
					$h .= '<tr>';
						foreach($seasons as $season) {
							$h .= '<th class="text-center">'.$season.'</th>';
						}
						$h .= '<th class="text-end">'.s("Surface").'</th>';
						$h .= '<th></th>';
						$h .= '<th class="text-center">'.s("Planches").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

					$h .= '<tr>';
						$h .= '<td class="analyze-rotation-seen" colspan="'.$seasonsDisplayed.'">';
							if(count($seasons) > 1) {
								$h .= '<span class="analyze-rotation-label">'.s("Pas vu sur la période").'</span>';
							}
							$h .= '<span class="color-muted">'.str_repeat(' '.\Asset::icon('x-circle'), count($seasons)).'</span>';
						$h .= '</td>';

						$h .= $this->getRotationDisplay(
							$eStructure, $currentSeason,
							$ePlantFamily,
							$this->getRotationByNumber($cBed, $beds, 0),
							$area,
							['seen' => 0]
						);

					$h .= '</tr>';

					foreach(array_reverse($seasons) as $seasonLine) {

						$h .= '<tr>';

							foreach($seasons as $seasonColumn) {

								if($seasonColumn === $seasonLine) {
									$h .= '<td class="analyze-rotation-yes">'.\Asset::icon('check-circle').'</td>';
								} else if($seasonColumn > $seasonLine) {
									$h .= '<td class="analyze-rotation-no">'.\Asset::icon('x-circle').'</td>';
								} else {
									$h .= '<td class="analyze-rotation-unknown">?</td>';
								}

							}

							$h .= $this->getRotationDisplay(
								$eStructure, $currentSeason,
								$ePlantFamily,
								$this->getRotationBySeason($ePlantFamily, $seasonLine, $rotations),
								$area,
								['last' => $seasonLine]
							);

						$h .= '</tr>';

					}


					if(count($seasons) > 1) {

						for($i = 1; $i <= $seasonsDisplayed; $i++) {

							$h .= '<tr>';

								$h .= '<td class="analyze-rotation-seen" colspan="'.$seasonsDisplayed.'">';
									$h .= '<span class="analyze-rotation-label">'.p("Vu {value} fois sur la période", "Vu {value} fois sur la période", $i).'</span>';
									$h .= '<span class="color-success">'.str_repeat(' '.\Asset::icon('check-circle'), $i).'</span>';
								$h .= '</td>';

								$h .= $this->getRotationDisplay(
									$eStructure, $currentSeason,
									$ePlantFamily,
									$this->getRotationByNumber($cBed, $beds, $i),
									$area,
									['seen' => $i]
								);

							$h .= '</tr>';

						}

					}

				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	protected function getRotationDisplay(\structure\Structure $eStructure, int $currentSeason, \reference\PlantFamily $ePlantFamily, array $stats, array $area, array $search) {

		[
			'area' => $areaBeds,
			'cBed' => $cBed
		] = $stats;

		$h = '<td class="text-end">';
			$h .= s("{value} m²", \util\TextUi::number($areaBeds, 0));
		$h .= '</td>';
		$h .= '<td class="util-annotation td-min-content">';
			if($area['bedsArea'] > 0) {
				$h .= \util\TextUi::pc($areaBeds / $area['bedsArea'] * 100);
			}
		$h .= '</td>';

		$h .= '<td class="text-center">';
			if($cBed->count() > 0) {
				$h .= '<a href="'.\structure\StructureUi::urlHistory($eStructure, $currentSeason).'?'.http_build_query(['family' => $ePlantFamily['id']] + $search + ['bed' => 1]).'" class="btn btn-outline-primary">'.$cBed->count().'</a>';
			}
		$h .= '</td>';

		return $h;

	}

	public function getRotationByBed(\reference\PlantFamily $ePlantFamily, \Collection $cBed, array $rotations) {

		$beds = [];
		foreach($cBed as $eBed) {
			$beds[$eBed['id']] = 0;
		}

		return array_replace($beds, $rotations[$ePlantFamily['id']]['bed'] ?? []);

	}

	public function getRotationByNumber(\Collection $cBed, array $beds, int $seen) {

		$area = 0;
		$cBedSelected = new \Collection();

		foreach($beds as $bed => $bedSeen) {

			if($seen === $bedSeen) {

				$eBed = $cBed[$bed];

				$area += $eBed['area'];
				$cBedSelected[] = $eBed;

			}

		}

		return [
			'area' => $area,
			'cBed' => $cBedSelected
		];

	}

	public function getRotationBySeason(\reference\PlantFamily $ePlantFamily, int $season, array $rotations) {

		$list = $rotations[$ePlantFamily['id']]['last'][$season] ?? [];

		$area = 0;
		$cBedSelected = new \Collection();

		foreach($list as $bed => ['bed' => $eBed, 'plants' => $cPlant]) {
			$area += $eBed['area'];
			$cBedSelected[] = $eBed;
		}

		return [
			'area' => $area,
			'cBed' => $cBedSelected
		];

	}

	public function getSearch(\Search $search, string $id): string {

		$h = '<div id="'.$id.'" class="util-block-search '.($search->empty() ? 'hide' : '').' mt-1">';

			$form = new \util\FormUi();
			$url = LIME_REQUEST_PATH;

			$h .= $form->openAjax($url, ['method' => 'get', 'class' => 'util-search']);
				$h .= $form->searchField($form->select('cycle', [
					Plant::ANNUAL => s("Annuelles"),
					Plant::PERENNIAL => s("Pérennes"),
				], $search->get('cycle')), s("Cycle"));
				$h .= $form->searchField($form->select('use', [
					\series\Series::BED => s("Cultures sur planches"),
					\series\Series::BLOCK => s("Cultures sur surfaces libres"),
				], $search->get('use')), s("Utilisation du sol"));
				$h .= $form->searchSubmit($url, TRUE);
			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	protected function getBestPlantsTable(\Collection $ccCultivationPlant, int $season, \Search $search, ?int $limit = NULL): string {

		$search->validateSort(['plant', 'area'], 'area-');

		$ccCultivationPlant[$season]->sort($search->buildSort([
			'plant' => fn($direction) => [
				'plant' => ['name' => $direction]
			]
		]));

		$area = $ccCultivationPlant[$season]->sum('area');
		$areaBefore = $ccCultivationPlant->offsetExists($season - 1) ? $ccCultivationPlant[$season - 1]->sum('area') : 0;

		$h = '<div class="util-overflow-xs stick-xs">';

			$h .= '<table class="tr-even analyze-values">';

				$h .= '<thead>';

					$h .= '<tr>';
						$h .= '<th></th>';
						$h .= '<th colspan="4" class="text-center">'.$season.'</th>';
						$h .= '<th colspan="4" class="text-center color-muted">'.($season - 1).'</th>';
					$h .= '</tr>';

					$h .= '<tr>';
						$h .= '<th>'.$search->linkSort('plant', s("Espèce")).'</th>';
						$h .= '<th colspan="2" class="text-center">'.$search->linkSort('area', s("Surface"), SORT_DESC).'</th>';
						$h .= '<th colspan="2" class="text-center">'.s("Récolté").'</th>';
						$h .= '<th colspan="2" class="text-center color-muted">'.s("Surface").'</th>';
						$h .= '<th colspan="2" class="text-center color-muted">'.s("Récolté").'</th>';
					$h .= '</tr>';

				$h .= '</thead>';
				$h .= '<tbody>';

					$again = $limit;

					foreach($ccCultivationPlant[$season] as $eCultivationPlant) {

						if($again !== NULL and $again-- === 0) {
							break;
						}

						$eCultivationPlantBefore = $ccCultivationPlant[$season - 1][$eCultivationPlant['plant']['id']] ?? new \series\Cultivation();

						$h .= '<tr>';
							$h .= '<td>';
								$h .= PlantUi::getVignette($eCultivationPlant['plant'], '2rem').'&nbsp;&nbsp;';
								$h .= PlantUi::link($eCultivationPlant['plant']);
							$h .= '</td>';
							$h .= $this->getBestPlantsYear($eCultivationPlant, $area);
							$h .= $this->getBestPlantsYear($eCultivationPlantBefore, $areaBefore, 'color-muted');
						$h .= '</tr>';

					}

				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		if($limit !== NULL and $ccCultivationPlant->count() > $limit) {
			$h .= '<p class="util-info" style="margin-top: -1rem">';
				$h .= p("+ {value} autre espèce", "+ {value} autres espèces", $ccCultivationPlant->count() - $limit);
			$h .= '</p>';
		}

		return $h;

	}

	protected function getBestPlantsYear(\series\Cultivation $eCultivation, int $area, string $class = '') {

		if($eCultivation->empty()) {

			$h = '<td class="text-end '.$class.'">'.\util\TextUi::none().'</td>';
			$h .= '<td></td>';
			$h .= '<td class="text-end '.$class.'">'.\util\TextUi::none().'</td>';
			$h .= '<td></td>';

			return $h;

		}

		$h = '<td class="text-end '.$class.'">';
			$h .= s("{value} m²", \util\TextUi::number($eCultivation['area']));
		$h .= '</td>';
		$h .= '<td class="util-annotation">';
			if($area > 0) {
				$h .= \util\TextUi::pc($eCultivation['area'] / $area * 100);
			}
		$h .= '</td>';
		$h .= '<td class="text-end '.$class.'">';

			// Sans récolte pesée, le tiret ; l'unité reste vide, elle appartient à sa valeur
			if(($eCultivation['harvested'] ?? []) === []) {
				$h .= \util\TextUi::none();
			} else {

				$position = 0;

				foreach($eCultivation['harvested'] as $unit => $value) {

						$h .= '<div style="'.(($position++ % 2) ? 'opacity: 0.66' : '').'">';
							$h .= \util\TextUi::number(round($value), 0);
						$h .= '</div>';

				}

			}

		$h .= '</td>';
		$h .= '<td class="'.$class.' pl-0">';

			if($eCultivation['harvested'] !== NULL) {

				$position = 0;

				foreach($eCultivation['harvested'] as $unit => $value) {

						$h .= '<div style="'.(($position++ % 2) ? 'opacity: 0.66' : '').'">';
							$h .= \product\UnitUi::getSingular($unit, short: TRUE);
						$h .= '</div>';

				}

			}

		$h .= '</td>';

		return $h;

	}

	public function getBestPlantsPie(\Collection $ccCultivationPlant, int $season): string {

		$cCultivationPlant = $ccCultivationPlant[$season];

		return new \main\ChartUi()->buildPie(
			s("Répartition des espèces pour la saison {value}", $season),
			$cCultivationPlant,
			'area',
			fn($eCultivationPlant) => $eCultivationPlant['plant']['name']
		);

	}

	protected function getBestFamiliesTable(\Collection $ccCultivationFamily, array $area, int $season, \Search $search, ?int $limit = NULL): string {

		$search->validateSort(['family', 'area'], 'area-');

		$ccCultivationFamily[$season]->sort($search->buildSort([
			'family' => fn($direction) => [
				'family' => ['name' => $direction]
			]
		]));

		$areaCurrent = $ccCultivationFamily[$season]->sum('area');
		$areaBefore = $ccCultivationFamily->offsetExists($season - 1) ? $ccCultivationFamily[$season - 1]->sum('area') : 0;

		$h = '<div class="util-overflow-xs stick-xs">';

			$h .= '<table class="tr-even analyze-values">';

				$h .= '<thead>';

					$h .= '<tr>';
						$h .= '<th rowspan="2">'.$search->linkSort('family', s("Espèce")).'</th>';
						$h .= '<th colspan="4" class="text-center">'.s("Surface").'</th>';
						if($search->get('use') === \series\Series::BED) {
							$h .= '<th colspan="4" class="text-center">'.s("Années de retour<br/><small>(sur planches permanentes)</small>").'</th>';
						}
					$h .= '</tr>';

					$h .= '<tr>';
						$h .= '<th class="text-end">'.$search->linkSort('area', $season, SORT_DESC).'</th>';
						$h .= '<th></th>';
						$h .= '<th class="text-end">'.($season - 1).'</th>';
						$h .= '<th></th>';
						if($search->get('use') === \series\Series::BED) {
							$h .= '<th class="text-end">'.$season.'</th>';
							$h .= '<th class="text-end">'.($season - 1).'</th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

					$again = $limit;

					foreach($ccCultivationFamily[$season] as $familyKey => $eCultivationFamily) {

						if($again !== NULL and $again-- === 0) {
							break;
						}

						$eCultivationFamilyBefore = $ccCultivationFamily[$season - 1][$familyKey] ?? new \series\Cultivation();

						$h .= '<tr>';
							$h .= '<td>';
								if($eCultivationFamily['family']->empty()) {
									$h .= '<i>'.s("Non renseignée").'</i>';
								} else {
									$h .= encode($eCultivationFamily['family']['name']);
								}
							$h .= '</td>';
							$h .= '<td class="text-end">';
								$h .= s("{value} m²", \util\TextUi::number($eCultivationFamily['area']));
							$h .= '</td>';
							$h .= '<td class="util-annotation">';
								if($areaCurrent > 0) {
									$h .= \util\TextUi::pc($eCultivationFamily['area'] / $areaCurrent * 100);
								}
							$h .= '</td>';

							if($eCultivationFamilyBefore->notEmpty()) {
								$h .= '<td class="text-end">';
									$h .= s("{value} m²", \util\TextUi::number($eCultivationFamilyBefore['area']));
								$h .= '</td>';
								$h .= '<td class="util-annotation">';
									if($areaBefore > 0) {
										$h .= \util\TextUi::pc($eCultivationFamilyBefore['area'] / $areaBefore * 100);
									}
								$h .= '</td>';
							} else {
								$h .= '<td class="text-end">'.\util\TextUi::none().'</td>';
								$h .= '<td></td>';
							}

							if(
								$search->get('use') === \series\Series::BED and
								$search->get('cycle') !== \series\Series::PERENNIAL
							) {

								$bedsArea = ($search->get('cycle') === \series\Series::ANNUAL) ? 'bedsAreaAnnual' : 'bedsArea';

								$h .= '<td class="text-end">';
									// Sans surface permanente, il n'y a pas de taux d'utilisation : la cellule reste vide
									if($eCultivationFamily['areaPermanent'] > 0) {
										$h .= \util\TextUi::number($area[$season][$bedsArea] / $eCultivationFamily['areaPermanent'], 1);
									}
								$h .= '</td>';

								$h .= '<td class="text-end">';
									// Une famille absente l'an d'avant n'a pas de comparaison : le tiret. Sans surface permanente, il n'y a pas de taux : la cellule reste vide
									if($eCultivationFamilyBefore->empty()) {
										$h .= \util\TextUi::none();
									} else if($eCultivationFamilyBefore['areaPermanent'] > 0) {
										$h .= \util\TextUi::number($area[$season - 1][$bedsArea] / $eCultivationFamilyBefore['areaPermanent'], 1);
									}
								$h .= '</td>';

							}

						$h .= '</tr>';

					}

				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		if($limit !== NULL and $ccCultivationFamily->count() > $limit) {
			$h .= '<p class="util-info" style="margin-top: -1rem">';
				$h .= p("+ {value} autre espèce", "+ {value} autres espèces", $ccCultivationFamily->count() - $limit);
			$h .= '</p>';
		}

		return $h;

	}

	public function getBestFamiliesPie(\Collection $ccCultivationFamily, int $season): string {

		$cCultivationFamily = $ccCultivationFamily[$season];

		return new \main\ChartUi()->buildPie(
			s("Répartition des familles pour la saison {value}", $season),
			$cCultivationFamily,
			'area',
			fn($eCultivationFamily) => $eCultivationFamily['family']->empty() ? s("Non renseignée") : $eCultivationFamily['family']['name']
		);

	}

	public function getSeason(array $seasons, int $selectedSeason, \Closure $url): string {

		if(count($seasons) === 1) {
			return s("Saison {value}", $selectedSeason);
		}

		$items = [];

		foreach($seasons as $season) {
			$items[] = [
				'url' => $url($season),
				'label' => s("Saison {value}", $season),
				'selected' => ($season === $selectedSeason)
			];
		}

		return new \main\DesignUi()->getSeason(s("Saison {value}", $selectedSeason), $items);

	}

}
?>
