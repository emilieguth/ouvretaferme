<?php
namespace selling;

class AnalyzeUi {

	const ROW_PRODUCT = 'product';
	const ROW_FAMILY = 'family';
	const ROW_VARIANT = 'variant';

	public function __construct() {

		\Asset::css('main', 'chart.css');
		\Asset::js('main', 'chart.js');

		\Asset::css('selling', 'analyzeVariant.css');
		\Asset::js('selling', 'analyzeVariant.js');

	}

	public function getTurnover(\structure\Structure $eStructure, \Collection $cSaleTurnover, ?int $year, ?string $month, ?string $week): string {

		$figures = [];

		foreach($cSaleTurnover as $eSaleTurnover) {
			$figures[] = \main\DesignUi::getFigure(
				\util\TextUi::money($eSaleTurnover['turnover'], precision: 0),
				(string)$eSaleTurnover['year'],
				\structure\StructureUi::urlAnalyzeSelling($eStructure, $eSaleTurnover['year'], \structure\Member::ITEM).'?'.http_build_query(['week' => $week, 'month' => $month]),
				($eSaleTurnover['year'] === $year) ? 'selected' : '',
				labelTop: TRUE
			);
		}

		return \main\DesignUi::getFigures($figures, layout: 'overflow');
	}

	public function getShopTurnover(\structure\Structure $eStructure, \shop\Shop $eShop, \Collection $cSaleTurnover, ?int $year): string {

		$figures = [];

		foreach($cSaleTurnover as $eSaleTurnover) {
			$figures[] = \main\DesignUi::getFigure(
				\util\TextUi::money($eSaleTurnover['turnover'], precision: 0),
				(string)$eSaleTurnover['year'],
				\structure\StructureUi::urlAnalyzeSelling($eStructure, $eSaleTurnover['year'], \structure\Member::SHOP).'?shop='.$eShop['id'],
				($eSaleTurnover['year'] === $year) ? 'selected' : '',
				labelTop: TRUE
			);
		}

		return \main\DesignUi::getFigures($figures, layout: 'overflow');
	}

	public function getPeriod(\structure\Structure $eStructure, int $year, \Collection $cItemMonth, \Collection $cItemMonthBefore, \Collection $cItemWeek, \Collection $cItemWeekBefore, \Search $search): string {

		$h = $this->getSearch($eStructure, $search);

		if($cItemMonth->empty()) {

			$h .= \main\DesignUi::getBlockEmpty(s("Aucune vente n'a été enregistrée pour cette année"));

			return $h;

		}

		$h .= '<h2>'.s("Synthèse mensuelle").'</h2>';
		$h .= '<div class="analyze-chart-table">';
			$h .= $this->getPeriodMonthTable($cItemMonth, search: $search, year: $year);
			if($cItemMonthBefore->notEmpty()) {
				$h .= $this->getDoublePeriodMonthChart('turnover', $cItemMonth, $year, $cItemMonthBefore, $year - 1);
			} else {
				$h .= $this->getPeriodMonthChart('turnover', $cItemMonth);
			}
		$h .= '</div>';

		$h .= '<br/>';

		$h .= '<h2>'.s("Synthèse hebdomadaire").'</h2>';
		if($cItemMonthBefore->notEmpty()) {
			$h .= $this->getDoublePeriodWeekChart('turnover', $cItemWeek, $year, $cItemWeekBefore, $year - 1);
		} else {
			$h .= $this->getPeriodWeekChart('turnover', $cItemWeek);
		}

		return $h;

	}

	/**
	 * La case d'un mois sans valeur dans une grille sur douze mois de l'année `$year`. Un mois à venir n'a pas encore de valeur
	 * à écrire : sa case reste vide. Un mois passé sans valeur écrit le tiret. Sans année, la grille ne dit pas de quel mois
	 * elle parle et aucun mois n'est à venir. Les ventes se rangent par date de livraison, l'année est l'année civile.
	 */
	private function getMonthNone(?int $year, int $month): string {

		return ($year !== NULL and sprintf('%04d-%02d', $year, $month) > \Clock::month()) ? '' : \util\TextUi::none();

	}

	protected function getPeriodMonthTable(\Collection $cItemMonth, \product\Product|\plant\Plant|Customer|null $e = NULL, \Search $search = new \Search(), ?int $year = NULL): string {

		$totalTurnover = $cItemMonth->sum('turnover');

		if($e === NULL) {
			$totalTurnoverPrivate = $cItemMonth->sum('turnoverPrivate');
			$totalTurnoverPro = $cItemMonth->sum('turnoverPro');
		}

		// Au téléphone, la synthèse d'un produit est une liste de cartes : le mois sur la première rangée, puis ses ventes, leur
		// part, le volume et le prix sous leur nom, les noms une fois en tête des cartes (util-table-stack-equal-head).
		$stack = ($e instanceof \product\Product);

		$label = fn(string $name) => $stack ? ' data-label="'.$name.'"' : '';

		$h = $stack ? '' : '<div class="util-overflow util-overflow-xs stick-xs">';

			$h .= '<table class="tr-even analyze-values'.($stack ? ' util-table-stack util-list-cards util-table-stack-equal util-table-stack-equal-head' : '').'">';

				$h .= '<thead>';
					if($stack) {
						$h .= '<tr class="util-table-stack-head util-table-stack-card-only">';
							$h .= '<th>'.s("Ventes").'</th>';
							$h .= '<th>'.s("Part").'</th>';
							$h .= '<th>'.s("Volume").'</th>';
							$h .= '<th>'.s("Prix").'</th>';
						$h .= '</tr>';
					}
					$h .= '<tr>';
						$h .= '<th>'.s("Mois").'</th>';
						$h .= '<th class="text-end">'.s("Ventes").'</th>';
						$h .= '<th></th>';
						if($e === NULL and $search->isFiltered('type') === FALSE) {
							$h .= '<th class="text-end color-private">'.s("Dont<br/>particuliers").'</th>';
							$h .= '<th></th>';
							$h .= '<th class="color-pro">'.s("Dont<br/>professionnels").'</th>';
						}

						if($e instanceof \product\Product) {
							$h .= '<th class="text-end">'.s("Volume").'</th>';
							$h .= '<th class="text-end">'.s("Prix").'</th>';
						}

						if($e instanceof \plant\Plant) {
							$h .= '<th class="text-center" colspan="2">'.s("Volume").'</th>';
							$h .= '<th class="text-end">'.s("Prix").'</th>';
						}

					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

					for($month = 1; $month <= 12; $month++) {

						if($cItemMonth->offsetExists($month)) {

							$eItemMonth = $cItemMonth[$month];
							$turnover = $eItemMonth['turnover'];

							if($e === NULL) {
								$turnoverPrivate = $eItemMonth['turnoverPrivate'];
								$turnoverPro = $eItemMonth['turnoverPro'];
							}

						} else {

							$eItemMonth = new Item();
							$turnover = NULL;

							if($e === NULL) {
								$turnoverPrivate = NULL;
								$turnoverPro = NULL;
							}

						}

						$h .= '<tr>';
							$h .= '<td'.($stack ? ' class="util-list-subject"' : '').'>';
								$h .= ucfirst(\util\DateUi::getMonthName($month));
							$h .= '</td>';
							$h .= '<td class="text-end"'.$label(s("Ventes")).'>';
								if($turnover !== NULL) {
									$h .= \util\TextUi::money($turnover, precision: 0);
								} else {
									$h .= $this->getMonthNone($year, $month);
								}
							$h .= '</td>';
							$h .= '<td'.$label(s("Part")).'>';
								if($turnover !== NULL and $totalTurnover > 0) {
									$h .= '<div class="util-annotation">';
										$h .= \util\TextUi::pc($turnover / $totalTurnover * 100);
									$h .= '</div>';
								}
							$h .= '</td>';

							if($e === NULL and $search->isFiltered('type') === FALSE) {

								$h .= '<td class="text-end color-private">';
									if($turnoverPrivate !== NULL) {
										$h .= \util\TextUi::money($turnoverPrivate, precision: 0);
									} else {
										$h .= $this->getMonthNone($year, $month);
									}
								$h .= '</td>';
								$h .= '<td class="td-min-content">';
									if((float)$turnover !== 0.0) {

										$partPrivate = round($turnoverPrivate / $turnover * 100);
										$partPro = 100 - $partPrivate;

										$h .= '<div class="analyze-values-balance" style="width: 10rem">';
											if($partPrivate > 0) {
												$h .= '<div class="analyze-values-private" style="width: '.$partPrivate.'%">'.s("{value}<small> %</small>", $partPrivate).'</div>';
											}
											if($partPro > 0) {
												$h .= '<div class="analyze-values-pro" style="width: '.$partPro.'%">'.s("{value}<small> %</small>", $partPro).'</div>';
											}
										$h .= '</div>';

									}
								$h .= '</td>';
								$h .= '<td class="color-pro">';
									if($turnoverPro !== NULL) {
										$h .= \util\TextUi::money($turnoverPro, precision: 0);
									} else {
										$h .= $this->getMonthNone($year, $month);
									}
								$h .= '</td>';

							} else if($e instanceof \product\Product) {

								if($eItemMonth->empty()) {
									$h .= '<td class="text-end" data-label="'.s("Volume").'">'.$this->getMonthNone($year, $month).'</td>';
									$h .= '<td class="text-end" data-label="'.s("Prix").'">'.$this->getMonthNone($year, $month).'</td>';
								} else {

									$h .= '<td class="text-end" data-label="'.s("Volume").'">';
										$h .= \product\UnitUi::getValue(round($eItemMonth['quantity']), $e['unit'], short: TRUE);
									$h .= '</td>';
									$h .= '<td class="text-end" data-label="'.s("Prix").'">';
										$h .= ($eItemMonth['quantity'] > 0) ? \util\TextUi::money($turnover / $eItemMonth['quantity'], precision: 2) : \util\TextUi::none();
									$h .= '</td>';

								}

							} else if($e instanceof \plant\Plant) {

								if($eItemMonth->empty()) {
									$h .= '<td class="text-end">'.$this->getMonthNone($year, $month).'</td>';
									$h .= '<td></td>';
									$h .= '<td class="text-end">'.$this->getMonthNone($year, $month).'</td>';
								} else {

									$cItem = $eItemMonth['cItem'];

									$h .= $this->getMonthlyQuantity(NULL, $cItem);
									$h .= $this->getMonthlyAverage(NULL, $cItem);

								}

							}

						$h .= '</tr>';

					}

					$h .= '<tr class="tr-bold">';
						$h .= '<td'.($stack ? ' class="util-list-subject"' : '').'>';
							$h .= s("Total");
						$h .= '</td>';
						$h .= '<td class="text-end"'.$label(s("Ventes")).'>';
							$h .= \util\TextUi::money($totalTurnover, precision: 0);
						$h .= '</td>';
						$h .= '<td'.$label(s("Part")).'></td>';

						if($e === NULL and $search->isFiltered('type') === FALSE) {

							$h .= '<td class="text-end color-private">';
								$h .= \util\TextUi::money($totalTurnoverPrivate, precision: 0);
							$h .= '</td>';
							$h .= '<td class="td-min-content">';
								if($totalTurnover > 0) {

									$partPrivate = round($totalTurnoverPrivate / $totalTurnover * 100);
									$partPro = 100 - $partPrivate;

									$h .= '<div class="analyze-values-balance" style="width: 10rem">';
										if($partPrivate > 0) {
											$h .= '<div class="analyze-values-private" style="width: '.$partPrivate.'%">'.s("{value}<small> %</small>", $partPrivate).'</div>';
										}
										if($partPro > 0) {
											$h .= '<div class="analyze-values-pro" style="width: '.$partPro.'%">'.s("{value}<small> %</small>", $partPro).'</div>';
										}
									$h .= '</div>';

								}
							$h .= '</td>';
							$h .= '<td class="color-pro">';
								$h .= \util\TextUi::money($totalTurnoverPro, precision: 0);
							$h .= '</td>';

						} else if($e instanceof \product\Product) {

							$totalQuantity = $cItemMonth->sum('quantity');

							$h .= '<td class="text-end" data-label="'.s("Volume").'">';
								$h .= \product\UnitUi::getValue(round($totalQuantity), $e['unit'], short: TRUE);
							$h .= '</td>';
							$h .= '<td class="text-end" data-label="'.s("Prix").'">';
								$h .= ($totalQuantity > 0) ? \util\TextUi::money($totalTurnover / $totalQuantity, precision: 2) : \util\TextUi::none();
							$h .= '</td>';

						} else if($e instanceof \plant\Plant) {

							$h .= $this->getMonthlyQuantity(NULL, $e['cItem']);
							$h .= $this->getMonthlyAverage(NULL, $e['cItem']);

						}

					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';

		if($stack === FALSE) {
			$h .= '</div>';
		}

		return $h;

	}

	public function getPeriodMonthChart(string $chart, \Collection $cItemMonth, \structure\Structure $eStructureChart = new \structure\Structure()): string {

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');

		[$values, $labels] = $this->extractMonthChartValues($cItemMonth, $chart);

		$title = match($chart) {
			\structure\Member::TURNOVER => s("Ventes"),
			\structure\Member::QUANTITY => s("Volumes")
		};

		$suffix = match($chart) {
			\structure\Member::TURNOVER => '€',
			\structure\Member::QUANTITY => ''
		};

		$h = '<div>';
			$h .= '<div class="analyze-bar">';
				$h .= '<canvas '.attr('onrender', 'UtilChart.createBar(this, "'.$title.'", '.json_encode($values).', '.json_encode($labels).', "'.$suffix.'")').'</canvas>';
			$h .= '</div>';
			$h .= $this->getChartLink($chart, $eStructureChart);
		$h .= '</div>';

		return $h;

	}

	public function getDoublePeriodMonthChart(?string $chart, \Collection $cItemMonthNow, int $yearNow, \Collection $cItemMonthBefore, int $yearBefore, \structure\Structure $eStructureChart = new \structure\Structure()): string {

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');

		$chart ??= $eStructureChart->getView('viewAnalyzeChart');

		[$turnoversNow, $labelsNow] = $this->extractMonthChartValues($cItemMonthNow, $chart);
		[$turnoversBefore] = $this->extractMonthChartValues($cItemMonthBefore, $chart);

		$title = fn($year) => match($chart) {
			\structure\Member::TURNOVER => s("Ventes {value}", $year),
			\structure\Member::QUANTITY => s("Volumes {value}", $year)
		};

		$suffix = match($chart) {
			\structure\Member::TURNOVER => '€',
			\structure\Member::QUANTITY => ''
		};

		$h = '<div>';
			$h .= '<div class="analyze-bar">';
				$h .= '<canvas '.attr('onrender', 'UtilChart.createDoubleBar(this, "'.$title($yearNow).'", '.json_encode($turnoversNow).', "'.$title($yearBefore).'", '.json_encode($turnoversBefore).', '.json_encode($labelsNow).', "'.$suffix.'")').'</canvas>';
			$h .= '</div>';
			$h .= $this->getChartLink($chart, $eStructureChart);
		$h.= '</div>';

		return $h;

	}

	protected function getChartLink(string $chart, \structure\Structure $eStructure): string {

		if($eStructure->empty()) {
			return '';
		}

		$h = '<div class="text-center mt-1">';
			$h .= match($chart) {
				\structure\Member::TURNOVER => '<a data-ajax="'.\util\HttpUi::setArgument(LIME_REQUEST, 'chart', \structure\Member::QUANTITY).'" data-ajax-method="get" style="text-decoration: underline; color: var(--muted)">'.s("Voir les volumes").'</a>',
				\structure\Member::QUANTITY => '<a data-ajax="'.\util\HttpUi::setArgument(LIME_REQUEST, 'chart', \structure\Member::TURNOVER).'" data-ajax-method="get" style="text-decoration: underline; color: var(--muted)">'.s("Voir les ventes").'</a>'
			};
		$h.= '</div>';

		return $h;

	}

	protected function extractMonthChartValues(\Collection $cItemMonth, string $chart): array {

		$values = [];
		$labels = [];

		for($month = 1; $month <= 12; $month++) {

			if($cItemMonth->offsetExists($month)) {

				$eItemMonth = $cItemMonth[$month];

				$values[] = round($eItemMonth[$chart]);

			} else {
				$values[] = 0;
			}

			$labels[] = \util\DateUi::getMonthName($month, type: 'short');

		}

		return [$values, $labels];

	}

	public function getPeriodWeekChart(?string $chart, \Collection $cItemWeek): string {

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');

		[$values, $labels] = $this->extractWeekChartValues($cItemWeek, $chart);

		$title = match($chart) {
			\structure\Member::TURNOVER => s("Ventes"),
			\structure\Member::QUANTITY => s("Volumes")
		};

		$suffix = match($chart) {
			\structure\Member::TURNOVER => '€',
			\structure\Member::QUANTITY => ''
		};

		$h = '<div class="analyze-bar">';
			$h .= '<canvas '.attr('onrender', 'UtilChart.createBar(this, "'.$title.'", '.json_encode($values).', '.json_encode($labels).', "'.$suffix.'")').'</canvas>';
		$h .= '</div>';

		return $h;

	}

	public function getDoublePeriodWeekChart(?string $chart, \Collection $cItemWeekNow, int $yearNow, \Collection $cItemWeekBefore, int $yearBefore, \structure\Structure $eStructureChart = new \structure\Structure()): string {

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');

		[$valuesNow, $labelsNow] = $this->extractWeekChartValues($cItemWeekNow, $chart);
		[$valuesBefore] = $this->extractWeekChartValues($cItemWeekBefore, $chart);

		$title = fn($year) => match($chart) {
			\structure\Member::TURNOVER => s("Ventes {value}", $year),
			\structure\Member::QUANTITY => s("Volumes {value}", $year)
		};

		$suffix = match($chart) {
			\structure\Member::TURNOVER => '€',
			\structure\Member::QUANTITY => ''
		};

		$h = '<div>';
			$h .= '<div class="analyze-bar">';
				$h .= '<canvas '.attr('onrender', 'UtilChart.createDoubleBar(this, "'.$title($yearNow).'", '.json_encode($valuesNow).', "'.$title($yearBefore).'", '.json_encode($valuesBefore).', '.json_encode($labelsNow).', "'.$suffix.'")').'</canvas>';
			$h .= '</div>';
			$h .= $this->getChartLink($chart, $eStructureChart);
		$h .= '</div>';

		return $h;

	}

	protected function extractWeekChartValues(\Collection $cItemWeek, string $chart): array {

		$values = [];
		$labels = [];

		for($week = 1; $week <= 52; $week++) {

			if($cItemWeek->offsetExists($week)) {

				$eItemWeek = $cItemWeek[$week];
				$values[] = round($eItemWeek[$chart]);

			} else {
				$values[] = 0;
			}

			$labels[] = $week;

		}

		return [$values, $labels];

	}

	public function getBestCustomers(\structure\Structure $eStructure, \Collection $ccItemCustomer, \Collection $ccItemCustomerMonthly, int $year, ?int $month, ?string $week, ?string $monthly, \Search $search): string {

		$h = $this->getSearch($eStructure, $search);

		if($ccItemCustomer->offsetExists($year) === FALSE) {

			$h .= \main\DesignUi::getBlockEmpty(s("Aucune vente n'a été enregistrée pour cette année"));

			return $h;

		}

		$h .= '<h2>'.s("Meilleurs clients").'</h2>';

		$h .= '<div class="'.($monthly ? '' : 'analyze-chart-table').'">';
			if($monthly === NULL) {
				$h .= $this->getBestCustomersPie($ccItemCustomer, $year);
			}
			$h .= $this->getBestCustomersTable($ccItemCustomer, $year, ccItemCustomerMonthly: $ccItemCustomerMonthly, monthly: $monthly, search: $search, zoom: ($month === NULL and $week === NULL));
		$h .= '</div>';

		return $h;

	}

	protected function getBestCustomersTable(\Collection $ccItemCustomer, int $year, ?int $limit = NULL, \Collection $ccItemCustomerMonthly = new \Collection(), ?string $monthly = NULL, ?\Search $search = NULL, bool $zoom = TRUE): string {

		$search ??= new \Search()
			->sort(GET('sort'))
			->validateSort(['customer', 'turnover'], 'turnover-');

		$ccItemCustomer[$year]->sort($search->buildSort([
			'customer' => fn($direction) => [
				'customer' => ['name' => $direction]
			]
		]));

		$turnover = $ccItemCustomer[$year]->sum('turnover');
		$turnoverBefore = $ccItemCustomer->offsetExists($year - 1) ? $ccItemCustomer[$year - 1]->sum('turnover') : 0;

		$h = '<div class="'.($monthly ? 'util-overflow-lg' : '').' stick-xs">';

			$monthlyClass = match($monthly) {
				'turnover' => 'analyze-month-table-5',
				NULL => '',
			};

			$h .= '<table class="tr-even analyze-values '.$monthlyClass.'">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th rowspan="2">'.$search->linkSort('customer', s("Client")).'</th>';
						$h .= '<th colspan="'.($monthly === NULL ? 4 : 2 + 12).'" class="text-center">'.s("Ventes").'</th>';
						$h .= '<th rowspan="2"></th>';
					$h .= '</tr>';

					$h .= '<tr>';
						$h .= '<th class="text-end">';
							$h .= $search->linkSort('turnover', $year, SORT_DESC);
						$h .= '</th>';
						$h .= '<th>';
							$h .= new \main\ChartUi()->getMonthlyLink($monthly, 'turnover');
						$h .= '</th>';

						switch($monthly) {

							case 'turnover' :

								for($month = 1; $month <= 12; $month++) {
									$h .= '<th class="text-center">'.\util\DateUi::getMonthName($month, type: 'short').'</th>';
								}

								break;

							default :

								$h .= '<th class="text-end">'.($year - 1).'</th>';
								$h .= '<th></th>';

								break;

						}

					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

				$again = $limit;

				foreach($ccItemCustomer[$year] as $eItem) {

					if($again !== NULL and $again-- === 0) {
						break;
					}

					$h .= '<tr>';
						$h .= '<td>';
							$h .= CustomerUi::link($eItem['customer']);
						$h .= '</td>';
						$h .= '<td class="text-end">';
							$h .= \util\TextUi::money($eItem['turnover'], precision: 0);
						$h .= '</td>';
						$h .= '<td class="util-annotation">';
							if($turnover > 0) {
								$h .= \util\TextUi::pc($eItem['turnover'] / $turnover * 100, 0);
							}
						$h .= '</td>';

						switch($monthly) {

							case 'turnover' :

								for($month = 1; $month <= 12; $month++) {

									$eItemMonthly = $ccItemCustomerMonthly[$eItem['customer']['id']][$month] ?? new Item();

									if($eItemMonthly->notEmpty()) {
										$h .= '<td class="text-end analyze-month-value">'.\util\TextUi::money($eItemMonthly['turnover'], precision: 0).'</td>';
									} else {
										// Centré comme son mois : en fin de cellule, le tiret se lirait comme le signe du montant suivant
										$h .= '<td class="text-center analyze-month-value">'.$this->getMonthNone($year, $month).'</td>';
									}

								}

								break;

							default :

								$eItemBefore = $ccItemCustomer[$year - 1][$eItem['customer']['id']] ?? new Item();

								if($eItemBefore->notEmpty()) {
									$h .= '<td class="text-end">';
										$h .= \util\TextUi::money($eItemBefore['turnover'], precision: 0);
									$h .= '</td>';
									$h .= '<td class="util-annotation">';
										if($turnoverBefore > 0) {
											$h .= \util\TextUi::pc($eItemBefore['turnover'] / $turnoverBefore * 100, 0);
										}
									$h .= '</td>';
								} else {
									$h .= '<td class="text-end">'.\util\TextUi::none().'</td>';
									$h .= '<td></td>';
								}

								break;

						}

						$h .= '<td class="td-min-content">';
							if($zoom) {
								$h .= '<a href="/selling/customer:analyze?id='.$eItem['customer']['id'].'&year='.$year.'" class="btn btn-only-icon btn-sm btn-outline-primary">'.\Asset::icon('search').'</a>';
							}
						$h .= '</td>';

					$h .= '</tr>';

				}

				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		if($limit !== NULL and $ccItemCustomer->count() > $limit) {
			$h .= '<p class="util-info" style="margin-top: -1rem">';
				$h .= p("+ {value} autre client", "+ {value} autres clients", $ccItemCustomer->count() - $limit);
			$h .= '</p>';
		}

		return $h;

	}

	protected function getBestCustomersByProductTable(\product\Product $eProduct, \Collection $ccItemCustomer, \Collection $ccItemType, int $year, ?int $limit = NULL): string {

		$turnover = $ccItemCustomer[$year]->sum('turnover');
		$turnoverBefore = $ccItemCustomer->offsetExists($year - 1) ? $ccItemCustomer[$year - 1]->sum('turnover') : 0;

		$labelSales = s("Ventes {year}", ['year' => $year]);
		$labelSalesBefore = s("Ventes {year}", ['year' => $year - 1]);
		$labelShare = s("Part {year}", ['year' => $year]);
		$labelShareBefore = s("Part {year}", ['year' => $year - 1]);

		// Au téléphone, chaque client est une carte : son nom sur la première rangée, puis les ventes et la part de
		// chaque année, le volume et le prix sous leur nom, les noms une fois en tête des cartes.
		$line = function($eItem, $eItemBefore) use($eProduct, $turnover, $turnoverBefore, $labelSales, $labelSalesBefore, $labelShare, $labelShareBefore) {

			$h = '<td class="text-end" data-label="'.$labelSales.'">';
				$h .= \util\TextUi::money($eItem['turnover'], precision: 0);
			$h .= '</td>';
			$h .= '<td data-label="'.$labelShare.'">';
				$h .= '<div class="util-annotation">';
					$h .= ($turnover > 0) ? \util\TextUi::pc($eItem['turnover'] / $turnover * 100) : '';
				$h .= '</div>';
			$h .= '</td>';

			if($eItemBefore->notEmpty()) {
				$h .= '<td class="text-end" data-label="'.$labelSalesBefore.'">';
					$h .= \util\TextUi::money($eItemBefore['turnover'], precision: 0);
				$h .= '</td>';
				$h .= '<td data-label="'.$labelShareBefore.'">';
					$h .= '<div class="util-annotation">';
						$h .= ($turnoverBefore > 0) ? \util\TextUi::pc($eItemBefore['turnover'] / $turnoverBefore * 100, 0) : '';
					$h .= '</div>';
				$h .= '</td>';
			} else {
				$h .= '<td class="text-end" data-label="'.$labelSalesBefore.'">'.\util\TextUi::none().'</td>';
				$h .= '<td data-label="'.$labelShareBefore.'"></td>';
			}

			$h .= '<td class="text-end" data-label="'.s("Volume").'">';
				$h .= \product\UnitUi::getValue(round($eItem['quantity']), $eProduct['unit'], short: TRUE);
			$h .= '</td>';

			$h .= '<td class="text-end" data-label="'.s("Prix").'">';
				$h .= ($eItem['quantity'] > 0) ? \util\TextUi::money(round($eItem['turnover'] / $eItem['quantity'], 2)) : \util\TextUi::none();
			$h .= '</td>';

			return $h;

		};

		$h = '<table class="analyze-values util-table-stack util-list-cards util-table-stack-equal util-table-stack-equal-head">';

			$h .= '<thead>';

				$h .= '<tr class="util-table-stack-head util-table-stack-card-only">';
					$h .= '<th>'.$labelSales.'</th>';
					$h .= '<th>'.$labelShare.'</th>';
					$h .= '<th>'.$labelSalesBefore.'</th>';
					$h .= '<th>'.$labelShareBefore.'</th>';
					$h .= '<th>'.s("Volume").'</th>';
					$h .= '<th>'.s("Prix").'</th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<th rowspan="2">'.s("Client").'</th>';
					$h .= '<th colspan="4" class="text-center">'.s("Ventes").'</th>';
					$h .= '<th class="text-end">'.s("Volume").'</th>';
					$h .= '<th class="text-end">'.s("Prix").'</th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<th class="text-end">'.$year.'</th>';
					$h .= '<th></th>';
					$h .= '<th class="text-end">'.($year - 1).'</th>';
					$h .= '<th></th>';
					$h .= '<th class="text-end">'.$year.'</th>';
					$h .= '<th class="text-end">'.$year.'</th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';

				$again = $limit;

				foreach($ccItemCustomer[$year] as $eItem) {

					if($again !== NULL and $again-- === 0) {
						break;
					}

					$eItemBefore = $ccItemCustomer[$year - 1][$eItem['customer']['id']] ?? new Item();

					$h .= '<tr>';
						$h .= '<td class="util-list-subject">';
							$h .= CustomerUi::link($eItem['customer']);
						$h .= '</td>';
						$h .= $line($eItem, $eItemBefore);
					$h .= '</tr>';

				}

				if($ccItemType->notEmpty()) {

					foreach(($ccItemType[$year] ?? new \Collection()) as $eItem) {

						$eItemBefore = $ccItemType[$year - 1][$eItem['type']] ?? new Item();

						$h .= '<tr class="color-'.$eItem['type'].'" style="'.($eItem['type'] === Customer::PRIVATE ? 'border-top: 0.25rem solid var(--primary)' : '').'">';
							$h .= '<td class="util-list-subject">';
								$h .= match($eItem['type']) {
									Customer::PRIVATE => s("Clients particuliers"),
									Customer::PRO => s("Clients professionnels")
								};
							$h .= '</td>';
							$h .= $line($eItem, $eItemBefore);
						$h .= '</tr>';

					}

				}

			$h .= '</tbody>';
		$h .= '</table>';

		if($limit !== NULL and $ccItemCustomer->count() > $limit) {
			$h .= '<p class="util-info" style="margin-top: -1rem">';
				$h .= p("+ {value} autre client", "+ {value} autres clients", $ccItemCustomer->count() - $limit);
			$h .= '</p>';
		}

		return $h;

	}

	protected function getBestCustomersByPlantTable(\plant\Plant $ePlant, \Collection $ccItemCustomer, \Collection $ccItemType, int $year, ?int $limit = NULL): string {

		$turnover = $ccItemCustomer[$year]->sum('turnover');
		$turnoverBefore = $ccItemCustomer->offsetExists($year - 1) ? $ccItemCustomer[$year - 1]->sum('turnover') : 0;

		$line = function($eItem, $eItemBefore) use($ePlant, $turnover, $turnoverBefore) {

			$h = '<td class="text-end">';
				$h .= \util\TextUi::money($eItem['turnover'], precision: 0);
			$h .= '</td>';
			$h .= '<td>';
				$h .= '<div class="util-annotation">';
					$h .= ($turnover > 0 ? \util\TextUi::pc($eItem['turnover'] / $turnover * 100) : '');
				$h .= '</div>';
			$h .= '</td>';

			if($eItemBefore->notEmpty()) {
				$h .= '<td class="text-end">';
					$h .= \util\TextUi::money($eItemBefore['turnover'], precision: 0);
				$h .= '</td>';
				$h .= '<td class="util-annotation">';
					$h .= ($turnoverBefore > 0 ? \util\TextUi::pc($eItemBefore['turnover'] / $turnoverBefore * 100) : '');
				$h .= '</td>';
			} else {
				$h .= '<td class="text-end">'.\util\TextUi::none().'</td>';
				$h .= '<td></td>';
			}

			return $h;

		};

		$h = '<div class="util-overflow-xs stick-xs">';

			$h .= '<table class="tr-even analyze-values">';

				$h .= '<thead>';

					$h .= '<tr>';
						$h .= '<th rowspan="2">'.s("Client").'</th>';
						$h .= '<th colspan="4" class="text-center">'.s("Ventes").'</th>';
					$h .= '</tr>';

					$h .= '<tr>';
						$h .= '<th class="text-end">'.$year.'</th>';
						$h .= '<th></th>';
						$h .= '<th class="text-end">'.($year - 1).'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

					$again = $limit;

					foreach($ccItemCustomer[$year] as $eItem) {

						if($again !== NULL and $again-- === 0) {
							break;
						}

						$eItemBefore = $ccItemCustomer[$year - 1][$eItem['customer']['id']] ?? new Item();

						$h .= '<tr>';
							$h .= '<td>';
								$h .= CustomerUi::link($eItem['customer']);
							$h .= '</td>';
							$h .= $line($eItem, $eItemBefore);
						$h .= '</tr>';

					}

					if($ccItemType->notEmpty()) {

						foreach($ccItemType[$year] as $eItem) {

							$eItemBefore = $ccItemType[$year - 1][$eItem['type']] ?? new Item();

							$h .= '<tr class="color-'.$eItem['type'].'" style="'.($eItem['type'] === Customer::PRIVATE ? 'border-top: 0.25rem solid var(--primary)' : '').'">';
								$h .= '<td>';
									$h .= match($eItem['type']) {
										Customer::PRIVATE => s("Clients particuliers"),
										Customer::PRO => s("Clients professionnels")
									};
								$h .= '</td>';
								$h .= $line($eItem, $eItemBefore);
							$h .= '</tr>';

						}

					}

				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		if($limit !== NULL and $ccItemCustomer->count() > $limit) {
			$h .= '<p class="util-info" style="margin-top: -1rem">';
				$h .= p("+ {value} autre client", "+ {value} autres clients", $ccItemCustomer->count() - $limit);
			$h .= '</p>';
		}

		return $h;

	}

	protected function getBestProductsByPlantTable(\plant\Plant $ePlant, \Collection $cItemTurnover, int $year): string {

		$turnover = $cItemTurnover->sum('turnover');

		$h = '<div class="util-overflow-xs stick-xs">';

			$h .= '<table class="tr-even analyze-values">';

				$h .= '<thead>';

					$h .= '<tr>';
						$h .= '<th rowspan="2">'.s("Produit").'</th>';
						$h .= '<th class="text-end">'.s("Volume").'</th>';
						$h .= '<th class="text-end">'.s("Ventes").'</th>';
						$h .= '<th></th>';
						$h .= '<th class="text-end">'.s("Prix").'</th>';
					$h .= '</tr>';

				$h .= '</thead>';
				$h .= '<tbody>';

					foreach($cItemTurnover as $eItem) {

						$h .= '<tr>';
							$h .= '<td>';
								$h .= \main\DesignUi::getVignette('span', \product\ProductUi::getVignette($eItem['product'], '2rem'), '<span>'.\product\ProductUi::link($eItem['product']).'</span>');
							$h .= '</td>';
							$h .= '<td class="text-end">';
								$h .= \product\UnitUi::getValue(round($eItem['quantity']), $eItem['unit'], short: TRUE);
							$h .= '</td>';
							$h .= '<td class="text-end">';
								$h .= \util\TextUi::money($eItem['turnover'], precision: 0);
							$h .= '</td>';
							$h .= '<td class="util-annotation">';
								$h .= ($turnover > 0 ? \util\TextUi::pc($eItem['turnover'] / $turnover * 100) : '');
							$h .= '</td>';
							$h .= '<td class="text-end">';
								$h .= ($eItem['quantity'] > 0) ? \util\TextUi::money($eItem['turnover'] / $eItem['quantity'], precision: 2) : \util\TextUi::none();
							$h .= '</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	public function getBestCustomersPie(\Collection $ccItemCustomer, int $year): string {

		$cItemCustomer = $ccItemCustomer[$year];

		return new \main\ChartUi()->buildPie(
			s("Répartition des ventes par client en {value}", $year),
			$cItemCustomer,
			'turnover',
			fn($eTimesheet) => $eTimesheet['customer']->getName()
		);

	}

	public function getEmptyShop(): string {

		$h = \main\DesignUi::getBlockEmpty(s("Vous n'avez pas ouvert de boutique en ligne sur {siteName}"));

		return $h;

	}

	public function getShop(\structure\Structure $eStructure, \Collection $cShop, \shop\Shop $eShopSelected, \Collection $cSaleTurnover, \Collection $cItemProduct, \Collection $cItemProductMonthly, \Collection $cPlant, \Collection $cccItemPlantMonthly, \Collection $ccItemCustomer, int $year, ?string $monthly): string {

		if($cShop->count() === 1) {
			$shopTitle = encode($eShopSelected['name']);
		} else {

			$shopTitle = '<a data-dropdown="bottom-start" class="dropdown-toggle" data-dropdown-hover="true">'.encode($eShopSelected['name']).'</a>';
			$shopTitle .= ' <div class="dropdown-list">';
				foreach($cShop as $eShop) {
					$shopTitle .= '<a href="'.\structure\StructureUi::urlAnalyzeSelling($eStructure, $year, \structure\Member::SHOP).'?shop='.$eShop['id'].'" class="dropdown-item '.($eShopSelected->is($eShop) ? 'selected' : '').'">'.encode($eShop['name']).'</a>';
				}
			$shopTitle .= '</div>';

		}

		$h = \main\DesignUi::getTitle(
			'h2',
			$shopTitle,
			'<div>'.($cItemProduct->contains(fn($eItemProduct) => $eItemProduct['containsComposition'] or $eItemProduct['containsIngredient']) ? SaleUi::getCompositionSwitch($eStructure, 'btn-outline-primary').' ' : '').'</div>'
		);

		$h .= $this->getShopTurnover($eStructure, $eShopSelected, $cSaleTurnover, $year);

		if($cItemProduct->empty() and $cPlant->empty()) {

			$h .= \main\DesignUi::getBlockEmpty(s("Aucune vente en ligne n'a été enregistrée pour cette année"));

			return $h;

		} else {

			$h .= '<div class="tabs tabs-h" id="selling-analyze" onrender="'.encode('Lime.Tab.restore(this, "analyze-product", "'.GET('tab', ['analyze-product', 'analyze-plant'], '').'")').'">';

				$h .= '<div class="tabs-item">';
					$h .= \main\DesignUi::getTabItem('analyze-product', s("Par produit"), TRUE);
					if($cPlant->notEmpty()) {
						$h .= \main\DesignUi::getTabItem('analyze-plant', s("Par espèce"));
					}
					$h .= \main\DesignUi::getTabItem('analyze-customer', s("Par client"));
				$h .= '</div>';

				$h .= '<div class="tab-panel selected '.($monthly ? '' : 'analyze-chart-table').'" data-tab="analyze-product">';
					if($cItemProduct->empty()) {
						$h .= \main\DesignUi::getBlockEmpty(s("Aucune vente de produit n'a été enregistrée pour cette année"));
					} else {

						if($monthly === NULL) {
							$h .= $this->getBestProductsPie($cItemProduct);
						}

						$h .= $this->getBestProductsTable($cItemProduct, $year, cItemProductMonthly: $cItemProductMonthly, monthly: $monthly, zoom: FALSE);

					}

				$h .= '</div>';

				if($cPlant->notEmpty()) {
					$h .= '<div class="tab-panel '.($monthly ? '' : 'analyze-chart-table').'" data-tab="analyze-plant">';
						if($monthly === NULL) {
							$h .= $this->getBestPlantsPie($cPlant);
						}
						$h .= $this->getBestPlantsTable($cPlant, $year, cccItemPlantMonthly: $cccItemPlantMonthly, monthly: $monthly, zoom: FALSE);
					$h .= '</div>';
				}

				$h .= '<div class="tab-panel analyze-chart-table" data-tab="analyze-customer">';
					if($ccItemCustomer->empty()) {
						$h .= \main\DesignUi::getBlockEmpty(s("Aucun client n'a été trouvé pour cette année"));
					} else {
						$h .= $this->getBestCustomersPie($ccItemCustomer, $year);
						$h .= $this->getBestCustomersTable($ccItemCustomer, $year, zoom: FALSE);
					}
				$h .= '</div>';

			$h .= '</div>';

		}

		return $h;

	}

	public function getBestSeller(\structure\Structure $eStructure, \Collection $cItemProduct, \Collection $cItemProductMonthly, \Collection $cPlant, \Collection $cccItemPlantMonthly, \Collection $cItemCategory, int $year, \Collection $cItemProductCompare, \Collection $cPlantCompare, \Collection $cItemCategoryCompare, ?int $yearCompare, array $years, ?string $monthly, ?string $month, ?string $week, \Search $search, \Collection $ccItemProductVariant = new \Collection()): string {

		$h = $this->getSearch($eStructure, $search);

		if($cItemProduct->empty() and $cPlant->empty()) {

			$h .= \main\DesignUi::getBlockEmpty(s("Aucune vente sur des cultures en production n'a été enregistrée sur cette période"));

			return $h;

		}

		$actions = '';

		if(
			$cItemProduct->contains(fn($eItemProduct) => $eItemProduct['containsComposition'] or $eItemProduct['containsIngredient']) or
			$cItemProductCompare->contains(fn($eItemProduct) => $eItemProduct['containsComposition'] or $eItemProduct['containsIngredient'])
		) {
			$actions .= SaleUi::getCompositionSwitch($eStructure, 'btn-outline-primary').' ';
		}

		if(count($years) > 1) {
			$actions .= '<a data-dropdown="bottom-end" class="btn btn-outline-primary dropdown-toggle">'.s("Comparer").'</a>';
			$actions .= ' <div class="dropdown-list">';
				foreach($years as $selectedYear => $sales) {
					if($year !== $selectedYear) {
						$actions .= '<a href="'.\structure\StructureUi::urlAnalyzeSelling($eStructure, $year, \structure\Member::ITEM).'/compare/'.$selectedYear.LIME_REQUEST_ARGS.'" class="dropdown-item">'.s("avec {value}", $selectedYear).'</a>';
					}
				}
				if($cItemProductCompare->notEmpty()) {
					$actions .= '<a href="'.\structure\StructureUi::urlAnalyzeSelling($eStructure, $year, \structure\Member::ITEM).LIME_REQUEST_ARGS.'" class="dropdown-item">'.s("ne plus comparer").'</a>';
				}
			$actions .= '</div>';
		}

		$h .= \main\DesignUi::getTitle('h2', s("Meilleures ventes"), '<div>'.$actions.'</div>');

		// Sans aucun produit vendu rangé dans une catégorie, l'onglet n'aurait qu'une ligne « Sans catégorie »
		$hasCategory = $cItemCategory->contains(fn($eItemCategory) => $eItemCategory['category']->notEmpty());

		$h .= '<div class="tabs tabs-h" id="selling-analyze" onrender="'.encode('Lime.Tab.restore(this, "analyze-product", "'.GET('tab', ['analyze-product', 'analyze-plant', 'analyze-category'], '').'")').'">';

			$h .= '<div class="tabs-item tabs-item-sticked">';
				$h .= \main\DesignUi::getTabItem('analyze-product', s("Par produit"), TRUE);
				if($cPlant->notEmpty()) {
					$h .= \main\DesignUi::getTabItem('analyze-plant', s("Par espèce"));
				}
				if($hasCategory) {
					$h .= \main\DesignUi::getTabItem('analyze-category', s("Par catégorie"));
				}
			$h .= '</div>';

			if($yearCompare === NULL) {

				$h .= '<div class="tab-panel selected '.($monthly ? '' : 'analyze-chart-table').'" data-tab="analyze-product">';
					if($cItemProduct->empty()) {
						$h .= \main\DesignUi::getBlockEmpty(s("Aucune vente de produit n'a été enregistrée pour cette année"));
					} else {
						if($monthly === NULL) {
							$h .= $this->getBestProductsPie($cItemProduct);
						}
						$h .= $this->getBestProductsTable($cItemProduct, $year, cItemProductMonthly: $cItemProductMonthly, monthly: $monthly, search: clone $search, zoom: ($month === NULL and $week === NULL), ccItemProductVariant: $ccItemProductVariant, month: $month, week: $week, variantsUrl: '/ferme/'.$eStructure['id'].'/analyses/ventes/variantesAi');
					}
				$h .= '</div>';

				if($cPlant->notEmpty()) {
					$h .= '<div class="tab-panel '.($monthly ? '' : 'analyze-chart-table').'" data-tab="analyze-plant">';
						if($monthly === NULL) {
							$h .= $this->getBestPlantsPie($cPlant);
						}
						$h .= $this->getBestPlantsTable($cPlant, $year, cccItemPlantMonthly: $cccItemPlantMonthly, monthly: $monthly, search: clone $search, zoom: ($month === NULL and $week === NULL));
					$h .= '</div>';
				}

				if($hasCategory) {
					$h .= '<div class="tab-panel analyze-chart-table" data-tab="analyze-category">';
						$h .= $this->getBestCategoriesPie($cItemCategory);
						$h .= $this->getBestCategoriesTable($cItemCategory, $year, search: clone $search);
					$h .= '</div>';
				}

			} else {

				$h .= '<div class="tab-panel selected" data-tab="analyze-product">';
					if($cItemProduct->empty()) {
						$h .= \main\DesignUi::getBlockEmpty(s("Aucune vente de produit n'a été enregistrée pour cette année"));
					} else {
						$h .= $this->getBestProductsTable($cItemProduct, $year, cItemProductCompare: $cItemProductCompare, yearCompare: $yearCompare);
					}
				$h .= '</div>';

				if($cPlant->notEmpty()) {
					$h .= '<div class="tab-panel selected" data-tab="analyze-plant">';
						$h .= $this->getBestPlantsTable($cPlant, $year, cPlantCompare: $cPlantCompare, yearCompare: $yearCompare);
					$h .= '</div>';
				}

				if($hasCategory) {
					$h .= '<div class="tab-panel" data-tab="analyze-category">';
						$h .= $this->getBestCategoriesTable($cItemCategory, $year, cItemCategoryCompare: $cItemCategoryCompare, yearCompare: $yearCompare);
					$h .= '</div>';
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les valeurs d'une ligne du tableau des meilleures ventes. Une analyse arrondit le chiffre d'affaires à l'euro et la
	 * quantité à l'unité, `exact` les écrit au centime et à la décimale près : sur un seul marché, une consigne à
	 * -0,60 € ou 0,755 kg de tomates se lisent tels quels.
	 */
	private function getProductValues(Item $eItem, bool $compare, float $totalTurnover, \Collection $cItemProductMonthly, ?string $monthly, array $hide, bool $exact, string $class = '', ?int $year = NULL): string {

		if($eItem->empty()) {
			$h = '<td class="text-end '.$class.'">'.\util\TextUi::none().'</td>';
			$h .= '<td class="text-end '.$class.'">'.\util\TextUi::none().'</td>';
			$h .= '<td class="pl-0"></td>';
			$h .= '<td class="text-end '.$class.'">'.\util\TextUi::none().'</td>';
			return $h;
		}

		$turnover = fn($eItem) => $exact ? \util\TextUi::money($eItem['turnover']) : \util\TextUi::money($eItem['turnover'], precision: 0);
		$quantity = fn($eItem) => ($eItem['quantity'] !== NULL) ? ($exact ? \util\TextUi::number($eItem['quantity'], NULL) : \util\TextUi::number(round($eItem['quantity']), 0)) : \util\TextUi::none();
		$average = fn($eItem) => ($eItem['average'] !== NULL) ? \util\TextUi::money(round($eItem['average'], 2)) : \util\TextUi::none();

		$h = '';

		if($monthly === NULL or $monthly === 'turnover') {
			$h .= '<td class="text-end '.$class.'">';
				$h .= $turnover($eItem);
			$h .= '</td>';
			if($compare === FALSE) {
				$h .= '<td class="util-annotation '.$class.'">';
					if($totalTurnover > 0) {
						$h .= \util\TextUi::pc($eItem['turnover'] / $totalTurnover * 100);
					}
				$h .= '</td>';
			}
		}

		if($monthly === NULL or $monthly === 'quantity') {
			$h .= '<td class="text-end '.$class.'">';
				$h .= $quantity($eItem);
			$h .= '</td>';
			$h .= '<td class="'.$class.' pl-0">';
				if($eItem['unit']->notEmpty()) {
					$h .= \product\UnitUi::getSingular($eItem['unit'], short: TRUE);
				}
			$h .= '</td>';
		}

		if(
			in_array('average', $hide) === FALSE and
			($monthly === NULL or $monthly === 'average')
		) {
			// En vue mensuelle, un prix absent se centre comme un mois sans valeur et n'a pas d'unité : en fin de cellule, le tiret
			// se lirait comme le signe du prix de janvier
			$absent = ($monthly !== NULL and $eItem['average'] === NULL);
			$h .= '<td class="'.($absent ? 'text-center' : 'text-end').' '.$class.'">';
				$h .= $average($eItem);
				if($monthly and $absent === FALSE) {
					$h .= \product\UnitUi::getBy($eItem['unit'], short: TRUE);
				}
			$h .= '</td>';
		}

		if($monthly) {

			if($eItem['product']['id'] !== NULL) {

				$unitMonthly = $eItem['unit']->empty() ? 0 : $eItem['unit']['id'];

				for($month = 1; $month <= 12; $month++) {

					$eItemMonthly = $cItemProductMonthly[$eItem['product']['id']][$unitMonthly][$month] ?? new Item();

					// Un mois sans valeur centre son tiret comme l'en-tête de son mois : en fin de cellule, le tiret se lirait comme le
					// signe du nombre suivant. $monthly nomme la propriété que la cellule affiche
					if($eItemMonthly->empty() or $eItemMonthly[$monthly] === NULL) {
						$h .= '<td class="text-center analyze-month-value">'.$this->getMonthNone($year, $month).'</td>';
					} else {
						$h .= '<td class="text-end analyze-month-value">';
							$h .= match($monthly) {
								'turnover' => $turnover($eItemMonthly),
								'quantity' => $quantity($eItemMonthly),
								'average' => $average($eItemMonthly),
							};
						$h .= '</td>';
					}

				}

			} else {
				$h .= '<td class="text-end analyze-month-value analyze-empty" colspan="12"></td>';

			}

		}

		return $h;

	}

	private function getBestProductRow(Item $eItem, string $key, string $role, bool $compare, float $totalTurnover, \Collection $cItemProductMonthly, ?string $monthly, array $hide, \Collection $cItemProductCompare, ?int $year, \Search $search, bool $zoom, ?\Closure $moreTd, bool $exact, ?string $variantsQuery = NULL): string {

		$eProduct = $eItem['product'];

		$h = '<tr'.($role === self::ROW_VARIANT ? ' class="tr-sub"' : '').'>';

			$h .= '<td>';
				$h .= match($role) {
					self::ROW_PRODUCT => $this->getBestProductName($eProduct),
					self::ROW_FAMILY => $this->getBestProductName($eProduct, $variantsQuery === NULL ? '' : $this->getBestProductVariantsToggle($eProduct, $eItem['unit'], $key, $variantsQuery)),
					self::ROW_VARIANT => $this->getBestProductName($eProduct, muted: TRUE)
				};
			$h .= '</td>';

			$h .= $this->getProductValues($eItem, $compare, $totalTurnover, $cItemProductMonthly, $monthly, $hide, $exact, year: $year);

			if($moreTd !== NULL) {
				$h .= $moreTd($eItem);
			}

			if($compare) {
				$h .= $this->getProductValues($cItemProductCompare[$key] ?? new Item(), $compare, $totalTurnover, $cItemProductMonthly, $monthly, $hide, $exact, 'color-muted', $year);
			} else if($zoom) {
				$h .= '<td class="td-min-content">';
					if($eProduct['id'] !== NULL) {
						$h .= '<a href="/selling/product:analyze?id='.$eProduct['id'].'&year='.$year.'&type='.$search->get('type').'" class="btn btn-only-icon btn-outline-primary">';
							$h .= \Asset::icon('search');
						$h .= '</a>';
					}
				$h .= '</td>';
			}

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Le nom d'un produit dans les tableaux de l'analyse, précédé de sa vignette quand le produit a sa fiche. `$after`
	 * arrive rendu et suit le nom, dans le texte de la vignette : le bouton des variantes d'une famille. `$muted` grise
	 * le texte d'une variante et laisse la vignette en enfant direct de la cellule, où la règle `td > .util-vignette`
	 * l'aligne sur la ligne de base des chiffres.
	 */
	private function getBestProductName(\product\Product $eProduct, string $after = '', bool $muted = FALSE): string {

		$after = ($after === '') ? '' : ' '.$after;

		if($eProduct['id'] === NULL) {
			$name = encode($eProduct['name']).$after;
			return $muted ? '<span class="color-muted">'.$name.'</span>' : $name;
		}

		return \main\DesignUi::getVignette('span', \product\ProductUi::getVignette($eProduct, '2rem'), '<span'.($muted ? ' class="color-muted"' : '').'>'.\product\ProductUi::link($eProduct).$after.'</span>');

	}

	private function getBestProductVariantsToggle(\product\Product $eProduct, \product\Unit $eUnit, string $keyFamily, string $variantsQuery): string {

		$count = p("{value} variante", "{value} variantes", $eProduct['variants']);

		$url = \util\HttpUi::setArgument(LIME_REQUEST, 'variants', $keyFamily, FALSE);
		// `product` et non `id` : la route vit sous `/ferme/{id}/…`, où `id` désigne déjà la structure.
		$ajax = \util\HttpUi::setArgument($variantsQuery, 'product', $eProduct['id'], FALSE);
		$ajax = \util\HttpUi::setArgument($ajax, 'unit', $eUnit->empty() ? 0 : $eUnit['id'], FALSE);

		$h = '<a class="btn btn-outline-primary btn-sm analyze-family-toggle analyze-family-expand" href="'.$url.'" data-ajax="'.$ajax.'" data-ajax-method="get">';
			$h .= $count.' '.\Asset::icon('chevron-down');
		$h .= '</a>';

		// Sans href : `return false` n'arrête que l'action par défaut, pas la propagation, et le
		// délégué de navigation ajax suivrait le lien — un repli local rechargerait tout l'écran.
		$h .= '<a class="btn btn-outline-primary btn-sm analyze-family-toggle analyze-family-collapse" onclick="SellingAnalyzeVariant.collapseFamily(this)">';
			$h .= $count.' '.\Asset::icon('chevron-up');
		$h .= '</a>';

		return $h;

	}

	public function getBestProductVariants(\Collection $cItemVariant, bool $compare, float $totalTurnover, \Collection $cItemProductMonthly, ?string $monthly, array $hide, \Collection $cItemProductCompare, ?int $year, \Search $search, bool $zoom, ?\Closure $moreTd = NULL, bool $exact = FALSE): string {

		$h = '';

		foreach($cItemVariant as $key => $eItem) {
			$h .= $this->getBestProductRow($eItem, $key, self::ROW_VARIANT, $compare, $totalTurnover, $cItemProductMonthly, $monthly, $hide, $cItemProductCompare, $year, $search, $zoom, $moreTd, $exact);
		}

		return $h;

	}

	public function getBestProductsTable(\Collection $cItemProduct, ?int $year = NULL, \Collection $cItemProductMonthly = new \Collection(), ?string $monthly = NULL, \Collection $cItemProductCompare = new \Collection(), ?int $yearCompare = NULL, ?int $limit = NULL, ?\Search $search = NULL, bool $zoom = TRUE, bool $expand = TRUE, array $hide = [], ?string $moreTh = NULL, ?\Closure $moreTd = NULL, \Collection $ccItemProductVariant = new \Collection(), ?int $month = NULL, ?string $week = NULL, ?string $variantsUrl = NULL, bool $exact = FALSE): string {

		$search ??= new \Search()->sort(GET('sort'));
		$search->validateSort(['product', 'average', 'turnover', 'quantity'], 'turnover-');

		$cItemProduct->sort($search->buildSort([
			'product' => fn($direction) => [
				'product' => ['name' => $direction]
			]
		]));

		$compare = $cItemProductCompare->notEmpty();
		$totalTurnover = $cItemProduct->sum('turnover');

		$variantsQuery = ($variantsUrl === NULL or $compare) ? NULL : $variantsUrl.'?'.http_build_query(array_filter([
			'year' => $year,
			'month' => $month,
			'week' => $week,
			'monthly' => $monthly,
			'type' => $search->get('type'),
			'total' => $totalTurnover
		], fn($value) => ($value !== NULL and $value !== '')));

		$h = '<div class="'.($monthly ? 'util-overflow-lg' : 'util-overflow-xs').' stick-xs">';

			$monthlyClass = match($monthly) {
				'turnover' => 'analyze-month-table-5',
				'quantity' => 'analyze-month-table-5',
				'average' => 'analyze-month-table-4',
				NULL => '',
			};

			$h .= '<table class="analyze-values analyze-family-table '.$monthlyClass.'">';

				$h.= '<thead>';

					if($compare === FALSE) {

						$h .= '<tr>';
							$h .= '<th>'.$search->linkSort('product', s("Produit")).'</th>';

							if($monthly === NULL or $monthly === 'turnover') {
								$h .= '<th class="text-center" colspan="2">';
									$h .= '<div class="analyze-month-th">';
										$h .= $search->linkSort('turnover', s("Ventes"), SORT_DESC);
										if($expand) {
											$h .= new \main\ChartUi()->getMonthlyLink($monthly, 'turnover');
										}
									$h .= '</div>';
								$h .= '</th>';
							}

							if($monthly === NULL or $monthly === 'quantity') {
								$h .= '<th class="text-center" colspan="2">';
									$h .= '<div class="analyze-month-th">';
										$h .= $search->linkSort('quantity', s("Volume"), SORT_DESC);
										if($expand) {
											$h .= new \main\ChartUi()->getMonthlyLink($monthly, 'quantity');
										}
									$h .= '</div>';
								$h .= '</th>';
							}

							if(
								in_array('average', $hide) === FALSE and
								($monthly === NULL or $monthly === 'average')
							) {
								$h .= '<th class="text-end">';
									$h .= '<div class="analyze-month-th">';
										$h .= $search->linkSort('average', s("Prix"), SORT_DESC);
										if($expand) {
											$h .= new \main\ChartUi()->getMonthlyLink($monthly, 'average');
										}
									$h .= '</div>';
								$h .= '</th>';
							}
							if($monthly) {

								for($month = 1; $month <= 12; $month++) {
									$h .= '<th class="text-center">'.\util\DateUi::getMonthName($month, type: 'short').'</th>';
								}
							}

							if($moreTh !== NULL) {
								$h .= $moreTh;
							}

							if($zoom) {
								$h .= '<th></th>';
							}

						$h .= '</tr>';

					} else {

						$h .= '<tr>';
							$h .= '<th rowspan="2">'.$search->linkSort('product', s("Produit")).'</th>';
							$h .= '<th class="text-center" colspan="4">'.$year.'</th>';
							$h .= '<th class="text-center color-muted" colspan="4">'.$yearCompare.'</th>';
						$h .= '</tr>';

						$h .= '<tr>';
							$h .= '<th class="text-end">'.$search->linkSort('turnover', s("Ventes"), SORT_DESC).'</th>';
							$h .= '<th class="text-center" colspan="2">'.$search->linkSort('quantity', s("Volume"), SORT_DESC).'</th>';
							$h .= '<th class="text-end">'.$search->linkSort('average', s("Prix"), SORT_DESC).'</th>';
							$h .= '<th class="text-end color-muted">'.s("Ventes").'</th>';
							$h .= '<th class="text-center color-muted" colspan="2">'.s("Volume").'</th>';
							$h .= '<th class="text-end color-muted">'.s("Prix").'</th>';
						$h .= '</tr>';

					}

				$h .= '</thead>';

				$again = $limit;

				$row = 0;

				foreach($cItemProduct as $key => $eItem) {

					if($again !== NULL and $again-- === 0) {
						break;
					}

					$parity = (($row++ % 2) === 0) ? 'analyze-row-odd' : 'analyze-row-even';

					$eProduct = $eItem['product'];

					if($eProduct['id'] === NULL or $eProduct['variants'] === 0) {

						$h .= '<tbody class="'.$parity.'">';
							$h .= $this->getBestProductRow($eItem, $key, self::ROW_PRODUCT, $compare, $totalTurnover, $cItemProductMonthly, $monthly, $hide, $cItemProductCompare, $year, $search, $zoom, $moreTd, $exact);
						$h .= '</tbody>';

						continue;

					}

					$cItemVariant = $ccItemProductVariant[$key] ?? new \Collection();

					$h .= '<tbody id="analyze-family-'.$key.'" class="analyze-family tbody-group '.$parity.($cItemVariant->notEmpty() ? ' analyze-family-open' : '').'">';
						$h .= $this->getBestProductRow($eItem, $key, self::ROW_FAMILY, $compare, $totalTurnover, $cItemProductMonthly, $monthly, $hide, $cItemProductCompare, $year, $search, $zoom, $moreTd, $exact, $variantsQuery);
					$h .= '</tbody>';

					$h .= '<tbody id="analyze-family-'.$key.'-variants" class="analyze-family-variants tbody-group-sub '.$parity.'">';
						$h .= $this->getBestProductVariants($cItemVariant, $compare, $totalTurnover, $cItemProductMonthly, $monthly, $hide, $cItemProductCompare, $year, $search, $zoom, $moreTd, $exact);
					$h .= '</tbody>';

				}

			$h .= '</table>';

		$h .= '</div>';

		if($limit !== NULL and $cItemProduct->count() > $limit) {
			$h .= '<p class="util-info" style="margin-top: -1rem">';
				$h .= p("+ {value} autre produit moins vendu", "+ {value} autres produits moins vendus", $cItemProduct->count() - $limit);
			$h .= '</p>';
		}

		return $h;

	}

	protected function getMonthlyQuantity(?string $monthly, \Collection $cItem, string $class = ''): string {

		if($monthly !== NULL and $monthly !== 'quantity') {
			return '';
		}

		$quantity = fn($eItem) => \util\TextUi::number(round($eItem['quantity']), 0);

		$h = '<td class="text-end '.$class.'">';
			$position = 0;
			foreach($cItem as $eItem) {
				$h .= '<div style="'.(($position++ % 2) ? 'opacity: 0.66' : '').'">';
					$h .= $quantity($eItem);
				$h .= '</div>';
			}
		$h .= '</td>';
		$h .= '<td class="'.$class.' pl-0">';
			$position = 0;
			foreach($cItem as $eItem) {
				$h .= '<div style="'.(($position++ % 2) ? 'opacity: 0.66' : '').'">';
					if($eItem['unit']->notEmpty()) {
						$h .= \product\UnitUi::getSingular($eItem['unit'], short: TRUE);
					} else {
						// Une vente sans unité n'en écrit pas : l'espace insécable garde la ligne en face de son volume
						$h .= '&nbsp;';
					}
				$h .= '</div>';
			}
		$h .= '</td>';

		return $h;

	}

	protected function getMonthlyAverage(?string $monthly, \Collection $cItem, string $class = ''): string {

		if($monthly !== NULL and $monthly !== 'average') {
			return '';
		}

		$average = fn($eItem) => ($eItem['average'] !== NULL) ? \util\TextUi::money(round($eItem['average'], 2)) : \util\TextUi::none();

		$h = '<td class="text-end '.$class.'">';
			$position = 0;
			foreach($cItem as $eItem) {
				// En vue mensuelle, un prix absent se centre comme un mois sans valeur et n'a pas d'unité : en fin de cellule, le tiret
				// se lirait comme le signe du prix de janvier
				$absent = ($monthly !== NULL and $eItem['average'] === NULL);
				$h .= '<div'.($absent ? ' class="text-center"' : '').' style="'.(($position++ % 2) ? 'opacity: 0.66' : '').'">';
					$h .= $average($eItem);
					if($monthly and $absent === FALSE) {
						$h .= \product\UnitUi::getBy($eItem['unit'], short: TRUE);
					}
				$h .= '</div>';
			}
		$h .= '</td>';

		return $h;

	}

	public function getBestProductsPie(\Collection $cItemProduct): string {

		return new \main\ChartUi()->buildPie(
			s("Répartition des ventes par produit"),
			$cItemProduct,
			'turnover',
			fn($eItemProduct) => $eItemProduct['product']->getName().($eItemProduct['unit']->notEmpty() ? ' ('.$eItemProduct['unit']['singular'].')' : '')
		);

	}

	protected function getBestPlantsTable(\Collection $cPlant, int $year, \Collection $cccItemPlantMonthly = new \Collection(), ?string $monthly = NULL, \Collection $cPlantCompare = new \Collection(), ?int $yearCompare = NULL, ?\Search $search = NULL, bool $zoom = TRUE): string {

		$search ??= new \Search()->sort(GET('sort'));
		$search->validateSort(['plant', 'turnover', 'quantity', 'average'], 'turnover-');

		$cPlant->sort($search->buildSort([
			'plant' => fn($direction) => [
				'name' => $direction
			]
		]));

		$compare = $cPlantCompare->notEmpty();
		$globalTurnover = $cPlant->sum('turnover');

		$h = '<div class="'.($monthly ? 'util-overflow-lg' : 'util-overflow-xs').' stick-xs">';

			$monthlyClass = match($monthly) {
				'turnover' => 'analyze-month-table-5',
				'quantity' => 'analyze-month-table-5',
				'average' => 'analyze-month-table-4',
				NULL => '',
			};

			$h .= '<table class="tr-even analyze-values '.$monthlyClass.'">';

				$h .= '<thead>';

					if($compare === FALSE) {

						$h .= '<tr>';
							$h .= '<th>'.$search->linkSort('plant', s("Espèce")).'</th>';

							if($monthly === NULL or $monthly === 'turnover') {
								$h .= '<th class="text-center" colspan="2">';
									$h .= '<div class="analyze-month-th">';
										$h .= $search->linkSort('turnover', s("Ventes"), SORT_DESC);
										$h .= new \main\ChartUi()->getMonthlyLink($monthly, 'turnover');
									$h .= '</div>';
								$h .= '</th>';
							}

							if($monthly === NULL or $monthly === 'quantity') {
								$h .= '<th class="text-center" colspan="2">';
									$h .= '<div class="analyze-month-th">';
										$h .= $search->linkSort('quantity', s("Volume"), SORT_DESC);
										$h .= new \main\ChartUi()->getMonthlyLink($monthly, 'quantity');
									$h .= '</div>';
								$h .= '</th>';
							}

							if($monthly === NULL or $monthly === 'average') {
								$h .= '<th class="text-end">';
									$h .= '<div class="analyze-month-th">';
										$h .= $search->linkSort('average', s("Prix"), SORT_DESC);
										$h .= new \main\ChartUi()->getMonthlyLink($monthly, 'average');
									$h .= '</div>';
								$h .= '</th>';
							}

							if($monthly) {
								for($month = 1; $month <= 12; $month++) {
									$h .= '<th class="text-center">'.\util\DateUi::getMonthName($month, type: 'short').'</th>';
								}
							}

							$h .= '<th></th>';
						$h .= '</tr>';

					} else {

						$h .= '<tr>';
							$h .= '<th rowspan="2">'.$search->linkSort('plant', s("Espèce")).'</th>';
							$h .= '<th class="text-center" colspan="4">'.$year.'</th>';
							$h .= '<th class="text-center color-muted" colspan="4">'.$yearCompare.'</th>';
						$h .= '</tr>';

						$h .= '<tr>';
							$h .= '<th class="text-end">'.$search->linkSort('turnover', s("Ventes"), SORT_DESC).'</th>';
							$h .= '<th class="text-center" colspan="2">'.$search->linkSort('quantity', s("Volume"), SORT_DESC).'</th>';
							$h .= '<th class="text-end">'.$search->linkSort('average', s("Prix"), SORT_DESC).'</th>';
							$h .= '<th class="text-end color-muted">'.s("Ventes").'</th>';
							$h .= '<th class="text-center color-muted" colspan="2">'.s("Volume").'</th>';
							$h .= '<th class="text-end color-muted">'.s("Prix").'</th>';
						$h .= '</tr>';

					}

				$h .= '</thead>';

				$displayItem = function(\plant\Plant $ePlant, \Collection $cItem, string $class = '') use($compare, $globalTurnover, $cccItemPlantMonthly, $monthly, $year) {

					if($cItem->empty()) {
						$h = '<td class="text-end '.$class.'">'.\util\TextUi::none().'</td>';
						$h .= '<td class="text-end '.$class.'">'.\util\TextUi::none().'</td>';
						$h .= '<td class="pl-0"></td>';
						$h .= '<td class="text-end '.$class.'">'.\util\TextUi::none().'</td>';
						return $h;
					}

					$itemTurnover = $cItem->sum('turnover');

					$turnover = fn(float $value) => \util\TextUi::money($value, precision: 0);
					$quantity = fn($eItem) => \util\TextUi::number(round($eItem['quantity']), 0);
					$average = fn($eItem) => \util\TextUi::money(round($eItem['average'], 2));

					$h = '';

					if($monthly === NULL or $monthly === 'turnover') {
						$h .= '<td class="text-end '.$class.'">';
							$h .= $turnover($itemTurnover);
						$h .= '</td>';
						if($compare === FALSE) {
							$h .= '<td class="util-annotation '.$class.'">';
								if($globalTurnover > 0) {
									$h .= \util\TextUi::pc($itemTurnover / $globalTurnover * 100, 0);
								}
							$h .= '</td>';
						}
					}

					$h .= $this->getMonthlyQuantity($monthly, $cItem, $class);
					$h .= $this->getMonthlyAverage($monthly, $cItem, $class);

					if($monthly) {

						for($month = 1; $month <= 12; $month++) {

							$cItemMonthly = $cccItemPlantMonthly[$ePlant['id']][$month] ?? new \Collection();

							// Un mois sans valeur centre son tiret comme l'en-tête de son mois : en fin de cellule, le tiret se lirait comme le
							// signe du nombre suivant
							$h .= '<td class="'.($cItemMonthly->empty() ? 'text-center' : 'text-end').' analyze-month-value">';

								if($cItemMonthly->empty()) {
									$h .= $this->getMonthNone($year, $month);
								} else {

									switch($monthly) {

										case 'turnover' :
											$h .= $turnover($cItemMonthly->sum('turnover'));
											break;

										case 'quantity' :
										case 'average' :

											$position = 0;

											foreach($cItem as $eItem) {

												$eItemMonthly = $cItemMonthly[$eItem['unit']->empty() ? 0 : $eItem['unit']['id']] ?? new Item();

												$absent = ($eItemMonthly->empty() or $eItemMonthly[$monthly] === NULL);

												$h .= '<div'.($absent ? ' class="text-center"' : '').' style="'.(($position++ % 2) ? 'opacity: 0.66' : '').'">';
													if($absent) {
														$h .= $this->getMonthNone($year, $month);
													} else {
														$h .= match($monthly) {
															'quantity' => $quantity($eItemMonthly),
															'average' => $average($eItemMonthly)
														};
													}
												$h .= '</div>';

											}

											break;

									}

								}

							$h .= '</td>';

						}

					}

					return $h;

				};

				$h .= '<tbody>';

					foreach($cPlant as $key => $ePlant) {

						$h .= '<tr>';
							$h .= '<td>';
								$h .= \main\DesignUi::getVignette('span', \plant\PlantUi::getVignette($ePlant, '2rem'), '<span>'.\plant\PlantUi::link($ePlant).'</span>');
							$h .= '</td>';

							$h .= $displayItem($ePlant, $ePlant['cItem']);

							if($compare) {
								$h .= $displayItem($ePlant, $cPlantCompare[$key]['cItem'] ?? new \Collection(), 'color-muted');
							} else {
								$h .= '<td class="td-min-content">';
									if($zoom) {
										$h .= '<a href="/selling/plant:analyze?structure='.\structure\Structure::getConnected()['id'].'&id='.$ePlant['id'].'&year='.$year.'&type='.$search->get('type').'" class="btn btn-only-icon btn-outline-primary">';
											$h .= \Asset::icon('search');
										$h .= '</a>';
									}
								$h .= '</td>';
							}

						$h .= '</tr>';

					}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Au téléphone, chaque catégorie est une carte : son nom sur la première rangée, puis ses ventes, leur part, le volume et
	 * le prix sous leur nom. En comparaison, l'année comparée suit sous les mêmes noms, suivis de l'année.
	 */
	protected function getBestCategoriesTable(\Collection $cItemCategory, int $year, \Collection $cItemCategoryCompare = new \Collection(), ?int $yearCompare = NULL, ?\Search $search = NULL): string {

		$search ??= new \Search()->sort(GET('sort'));
		$search->validateSort(['category', 'turnover'], 'turnover-');

		$cItemCategory->sort($search->buildSort([
			'category' => fn($direction) => [
				'position' => $direction
			]
		]));

		$compare = ($yearCompare !== NULL);
		$globalTurnover = $cItemCategory->sum('turnover');

		$displayItem = function(\Collection $cItem, ?int $yearLabel, string $class = '') use($compare, $globalTurnover) {

			$label = fn(string $name) => ' data-label="'.($yearLabel === NULL ? $name : s("{name} {year}", ['name' => $name, 'year' => $yearLabel])).'"';

			$lines = function(\Closure $value) use($cItem) {
				$h = '';
				$position = 0;
				foreach($cItem as $eItem) {
					$h .= '<div style="'.(($position++ % 2) ? 'opacity: 0.66' : '').'">'.$value($eItem).'</div>';
				}
				return $h;
			};

			$itemTurnover = $cItem->sum('turnover');

			$h = '<td class="text-end '.$class.'"'.$label(s("Ventes")).'>';
				$h .= $cItem->empty() ? \util\TextUi::none() : \util\TextUi::money($itemTurnover, precision: 0);
			$h .= '</td>';

			if($compare === FALSE) {
				$h .= '<td class="'.$class.'"'.$label(s("Part")).'>';
					if($globalTurnover > 0) {
						$h .= '<div class="util-annotation">'.\util\TextUi::pc($itemTurnover / $globalTurnover * 100, 0).'</div>';
					}
				$h .= '</td>';
			}

			$h .= '<td class="text-end '.$class.'"'.$label(s("Volume")).'>';
				$h .= $cItem->empty() ? \util\TextUi::none() : $lines(fn($eItem) => \util\TextUi::number(round($eItem['quantity']), 0).($eItem['unit']->notEmpty() ? ' '.\product\UnitUi::getSingular($eItem['unit'], short: TRUE) : ''));
			$h .= '</td>';

			$h .= '<td class="text-end '.$class.'"'.$label(s("Prix")).'>';
				$h .= $cItem->empty() ? \util\TextUi::none() : $lines(fn($eItem) => ($eItem['average'] !== NULL) ? \util\TextUi::money(round($eItem['average'], 2)) : \util\TextUi::none());
			$h .= '</td>';

			return $h;

		};

		$h = '<table class="analyze-values util-table-stack util-list-cards">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.$search->linkSort('category', s("Catégorie")).'</th>';
					$h .= '<th class="text-end">'.$search->linkSort('turnover', $compare ? s("Ventes {value}", $year) : s("Ventes"), SORT_DESC).'</th>';
					if($compare === FALSE) {
						$h .= '<th></th>';
					}
					$h .= '<th class="text-end">'.($compare ? s("Volume {value}", $year) : s("Volume")).'</th>';
					$h .= '<th class="text-end">'.($compare ? s("Prix {value}", $year) : s("Prix")).'</th>';
					if($compare) {
						$h .= '<th class="text-end color-muted">'.s("Ventes {value}", $yearCompare).'</th>';
						$h .= '<th class="text-end color-muted">'.s("Volume {value}", $yearCompare).'</th>';
						$h .= '<th class="text-end color-muted">'.s("Prix {value}", $yearCompare).'</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cItemCategory as $key => $eItemCategory) {

					$eCategory = $eItemCategory['category'];

					$h .= '<tr>';
						$h .= '<td class="util-list-subject">';
							if($eCategory->empty()) {
								$h .= '<i>'.s("Sans catégorie").'</i>';
							} else {
								$h .= \main\DesignUi::getVignette('span', \product\CategoryUi::getVignette($eCategory, '2rem'), '<span>'.encode($eCategory['name']).'</span>');
							}
						$h .= '</td>';

						$h .= $displayItem($eItemCategory['cItem'], $compare ? $year : NULL);

						if($compare) {
							$h .= $displayItem($cItemCategoryCompare[$key]['cItem'] ?? new \Collection(), $yearCompare, 'color-muted');
						}

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	public function getBestCategoriesPie(\Collection $cItemCategory): string {

		return new \main\ChartUi()->buildPie(
			s("Répartition des ventes"),
			$cItemCategory,
			'turnover',
			fn($eItemCategory) => $eItemCategory['category']->empty() ? s("Sans catégorie") : $eItemCategory['category']['name']
		);

	}

	public function getBestPlantsPie(\Collection $cPlant): string {

		return new \main\ChartUi()->buildPie(
			s("Répartition des ventes"),
			$cPlant,
			'turnover',
			fn($ePlant) => $ePlant['name']
		);

	}

	public function getCustomer(Customer $e, int $year, \Collection $cSaleTurnover, \Collection $cItemProduct, \Collection $cItemMonth, \Collection $cItemMonthBefore, \Collection $cItemWeek, \Collection $cItemWeekBefore): \Panel {

		$h = $this->getCustomerTurnover($cSaleTurnover, $year, $e);

		$h .= \main\DesignUi::getTitle(
			'h3',
			s("Produits les plus vendus"),
			'<div>'.($cItemProduct->contains(fn($eItemProduct) => $eItemProduct['containsComposition'] or $eItemProduct['containsIngredient']) ? SaleUi::getCompositionSwitch($e['structure'], 'btn-outline-primary').' ' : '').'</div>'
		);
		$h .= '<div class="analyze-chart-table">';
			$h .= $this->getBestProductsTable($cItemProduct, $year, limit: 30, expand: FALSE);
			$h .= $this->getBestProductsPie($cItemProduct);
		$h .= '</div>';

		$h .= '<h3>'.s("Synthèse mensuelle").'</h3>';
		$h .= '<div class="analyze-chart-table">';
			$h .= $this->getPeriodMonthTable($cItemMonth, $e, year: $year);
			if($cItemMonthBefore->notEmpty()) {
				$h .= $this->getDoublePeriodMonthChart('turnover', $cItemMonth, $year, $cItemMonthBefore, $year - 1);
			} else {
				$h .= $this->getPeriodMonthChart('turnover', $cItemMonth);
			}
		$h .= '</div>';

		$h .= '<br/>';

		$h .= '<h3>'.s("Synthèse hebdomadaire").'</h3>';;
		if($cItemMonthBefore->notEmpty()) {
			$h .= $this->getDoublePeriodWeekChart('turnover', $cItemWeek, $year, $cItemWeekBefore, $year - 1);
		} else {
			$h .= $this->getPeriodWeekChart('turnover', $cItemWeek);
		}

		return new \Panel(
			id: 'panel-customer-analyze',
			title: s("{value} en {year}", ['value' => encode($e['name']), 'year' => $year]),
			body: $h,
		);

	}

	// Les tuiles du panneau d'analyse d'un client, une par année vendue : la fiche du client les résume par son pied (getRecordFoot()).
	public function getCustomerTurnover(\Collection $cSaleTurnover, int $year, Customer $eCustomer): string {

		// Une seule tuile, déjà affichée, ne mène nulle part
		if($cSaleTurnover->count() === 1 and $cSaleTurnover->first()['year'] === $year) {
			return '';
		}

		$figures = [];

		foreach($cSaleTurnover as $eSaleTurnover) {
			$figures[] = \main\DesignUi::getFigure(
				\util\TextUi::money($eSaleTurnover['turnover'], precision: 0),
				(string)$eSaleTurnover['year'],
				tone: ($eSaleTurnover['year'] === $year) ? 'selected' : '',
				labelTop: TRUE,
				attributes: ['data-ajax' => '/selling/customer:analyze?id='.$eCustomer['id'].'&year='.$eSaleTurnover['year'], 'data-ajax-method' => 'get']
			);
		}

		return \main\DesignUi::getFigures($figures, layout: 'overflow');

	}

	public function getPlantSales(\structure\Structure $eStructure, \plant\Plant $e, bool $switchComposition, int $year, \Collection $cItemTurnover, \Collection $cItemYear, \Collection $cItemCustomer, \Collection $cItemType, \Collection $cItemMonth, \Collection $cItemMonthBefore, \Collection $cItemWeek, $cItemWeekBefore, \Search $search): \Panel {

		$h = '';

		$h .= $this->getSearch($eStructure, $search);

		if($cItemYear->notEmpty()) {

			$h .= $this->getPlantTurnover($cItemYear, $year, $e, $search);

			if($cItemCustomer->offsetExists($year)) {

				if($e['structure']->canPersonalData()) {

					$h .= '<h3>'.s("Ventes par client").'</h3>';
					$h .= '<div class="analyze-chart-table">';
						$h .= $this->getBestCustomersPie($cItemCustomer, $year);
						$h .= $this->getBestCustomersByPlantTable($e, $cItemCustomer, $search->isFiltered('type') ? new \Collection() : $cItemType, $year, 10);
					$h .= '</div>';

					$h .= '<br/>';

				}

				if($cItemTurnover->count() > 1) {

					$h .= '<h3>'.s("Ventes par produit").'</h3>';
					$h .= '<div class="analyze-chart-table">';
						$h .= $this->getBestProductsPie($cItemTurnover);
						$h .= $this->getBestProductsByPlantTable($e, $cItemTurnover, $year);
					$h .= '</div>';

					$h .= '<br/>';

				}

				$h .= '<h3>'.s("Synthèse mensuelle").'</h3>';
				$h .= '<div class="analyze-chart-table">';
					$h .= $this->getPeriodMonthTable($cItemMonth, $e, year: $year);
					if($cItemMonthBefore->notEmpty()) {
						$h .= $this->getDoublePeriodMonthChart('turnover', $cItemMonth, $year, $cItemMonthBefore, $year - 1);
					} else {
						$h .= $this->getPeriodMonthChart('turnover', $cItemMonth);
					}
				$h .= '</div>';

				$h .= '<br/>';

				$h .= '<h3>'.s("Synthèse hebdomadaire").'</h3>';
				if($cItemMonthBefore->notEmpty()) {
					$h .= $this->getDoublePeriodWeekChart('turnover', $cItemWeek, $year, $cItemWeekBefore, $year - 1);
				} else {
					$h .= $this->getPeriodWeekChart('turnover', $cItemWeek);
				}

			} else {
				$h .= '<p class="util-empty">';
					$h .= s("Il n'y a aucune vente pour ce produit en {value}.", $year);
				$h .= '</p>';
			}

		} else {

			$h .= '<p class="util-empty">';
				$h .= s("Vous n'avez encore jamais vendu la production de cette plante.");
			$h .= '</p>';

		}

		$title = s("{value} en {year}", ['value' => encode($e['name']), 'year' => $year]);
		$product = '<h2 class="panel-title">'.\plant\PlantUi::getVignette($e, '3rem').' '.$title.'</h2>';

		$gestures = '<div>';
			$gestures .= '<a '.attr('onclick', 'Lime.Search.toggle("#analyze-selling-search-'.LIME_TIME.'")').' class="btn btn-outline-primary">';
				$gestures .= \Asset::icon('search').' '.s("Filtrer");
			$gestures .= '</a>';

			if($switchComposition) {
				$gestures .= ' '.SaleUi::getCompositionSwitch($e['structure'], 'btn-outline-primary');
			}
		$gestures .= '</div>';

		$header = \main\DesignUi::getActionBar($product, $gestures);

		return new \Panel(
			id: 'panel-plant-analyze',
			documentTitle: $title,
			body: $h,
			header: '<h4>'.s("ESPÈCE CULTIVÉE").'</h4>'.$header,
		);

	}

	public function getPlantTurnover(\Collection $cItemYear, ?int $year, ?\plant\Plant $ePlantLink, \Search $search = new \Search()): string {

		// Une seule tuile, déjà affichée, ne mène nulle part
		if($cItemYear->count() === 1 and $cItemYear->first()['year'] === $year) {
			return '';
		}

		$figures = [];

		foreach($cItemYear as $eItemYear) {
			$figures[] = \main\DesignUi::getFigure(
				\util\TextUi::money($eItemYear['turnover'], precision: 0),
				(string)$eItemYear['year'],
				'/selling/plant:analyze?structure='.\structure\Structure::getConnected()['id'].'&id='.$ePlantLink['id'].'&year='.$eItemYear['year'].($search->get('type') ? '&type='.$search->get('type') : ''),
				($eItemYear['year'] === $year) ? 'selected' : '',
				labelTop: TRUE,
				sublabel: ($eItemYear['share'] === NULL) ? '' : s("{value} des ventes", \util\TextUi::pc($eItemYear['share'], 0)),
				attributes: ['data-ajax-method' => 'get']
			);
		}

		return \main\DesignUi::getFigures($figures, layout: 'overflow');

	}

	public function getProduct(\product\Product $e, bool $switchComposition, int $year, \Collection $cItemYear, \Collection $cItemUnit, \product\Unit $eUnitSelected, \Collection $ccItemCustomer, \Collection $cItemType, \Collection $cItemMonth, \Collection $cItemMonthBefore, \Collection $cItemWeek, \Collection $cItemWeekBefore, \Search $search = new \Search(), \Collection $cItemVariant = new \Collection()): \Panel {

		$h = '';

		if($e['variantOf']->notEmpty()) {

			$h .= \main\DesignUi::getCallout(
				'info',
				s("Ces chiffres sont ceux de cette seule variante. <link>Voir les ventes de {principal}</link>", [
					'principal' => encode($e['variantOf']['name']),
					'link' => '<a href="/selling/product:analyze?id='.$e['variantOf']['id'].'&year='.$year.'">'
				]),
				'mb-1'
			);

		}

		$h .= $this->getSearch($e['structure'], $search);

		if($cItemYear->notEmpty()) {

			$h .= $this->getProductYear($cItemYear, $year, $e, $search);

			if($cItemUnit->count() > 1) {

				$h .= '<div class="tabs-item mb-2">';

					foreach($cItemUnit as $eItemUnit) {

						$eUnit = $eItemUnit['unit'];

						$h .= '<a href="'.\util\HttpUi::setArgument(LIME_REQUEST, 'unit', $eUnit->empty() ? '' : $eUnit['id']).'" class="tab-item '.($eUnit->is($eUnitSelected) ? 'selected' : '').'">';
							if($eUnit->empty()) {
								$h .= s("Sans unité");
							} else {
								$h .= mb_ucfirst(\product\UnitUi::getSingular($eUnit));
							}
						$h .= '</a>';

					}

				$h .= '</div>';
			}

			if($ccItemCustomer->offsetExists($year)) {

				if($cItemVariant->notEmpty()) {

					$h .= '<h3>'.s("Ventes par variante").'</h3>';
					$h .= '<div class="'.($cItemVariant->count() > 1 ? 'analyze-chart-table' : '').'">';
						if($cItemVariant->count() > 1) {
							$h .= $this->getBestProductsPie($cItemVariant);
						}
						$h .= $this->getBestProductsTable($cItemVariant, $year, search: new \Search()->sort('turnover-'), expand: FALSE, hide: ['average']);
					$h .= '</div>';

					$h .= '<br/>';

				}

				if($e['structure']->canPersonalData()) {

					$h .= '<h3>'.s("Ventes par client").'</h3>';
					$h .= '<div class="analyze-chart-table">';
						$h .= $this->getBestCustomersPie($ccItemCustomer, $year);
						$h .= $this->getBestCustomersByProductTable($e, $ccItemCustomer, $search->isFiltered('type') ? new \Collection() : $cItemType, $year, 10);
					$h .= '</div>';

				}

				$h .= '<h3>'.s("Synthèse mensuelle").'</h3>';
				$h .= '<div class="analyze-chart-table">';
					$h .= $this->getPeriodMonthTable($cItemMonth, $e, year: $year);
					if($cItemMonthBefore->notEmpty()) {
						$h .= $this->getDoublePeriodMonthChart($e['structure']->getView('viewAnalyzeChart'), $cItemMonth, $year, $cItemMonthBefore, $year - 1, $e['structure']);
					} else {
						$h .= $this->getPeriodMonthChart($e['structure']->getView('viewAnalyzeChart'), $cItemMonth, $e['structure']);
					}
				$h .= '</div>';

				$h .= '<br/>';

				$h .= '<h3>'.s("Synthèse hebdomadaire").'</h3>';
				if($cItemMonthBefore->notEmpty()) {
					$h .= $this->getDoublePeriodWeekChart($e['structure']->getView('viewAnalyzeChart'), $cItemWeek, $year, $cItemWeekBefore, $year - 1, $e['structure']);
				} else {
					$h .= $this->getPeriodWeekChart($e['structure']->getView('viewAnalyzeChart'), $cItemWeek);
				}

			} else {
				$h .= '<p class="util-empty">';
					$h .= s("Aucune transaction n'a été trouvée en {value}.", $year);
				$h .= '</p>';
			}

		} else {

			$h .= '<p class="util-empty">';
				$h .= s("Aucune transaction n'a été trouvée.");
			$h .= '</p>';

		}

		$title = s("{value} en {year}", ['value' => encode($e['name']), 'year' => $year]);
		$product = '<h2 class="panel-title">';
			$product .= \product\ProductUi::getVignette($e, '3rem').' '.$title;
			if($e['status'] === \product\Product::DELETED) {
				$product .= ' <span class="badge badge-neutral">'.\Asset::icon('x-circle-fill').' '.s("Supprimé").'</span>';
			}
		$product .= '</h2>';

		$gestures = '<div>';
			$gestures .= '<a '.attr('onclick', 'Lime.Search.toggle("#analyze-selling-search-'.LIME_TIME.'")').' class="btn btn-outline-primary">';
				$gestures .= \Asset::icon('search').' '.s("Filtrer");
			$gestures .= '</a>';

			if($switchComposition) {
				$gestures .= ' '.SaleUi::getCompositionSwitch($e['structure'], 'btn-outline-primary');
			}
		$gestures .= '</div>';

		$header = \main\DesignUi::getActionBar($product, $gestures);

		return new \Panel(
			id: 'panel-product-analyze',
			documentTitle: $title,
			body: $h,
			header: '<h4>'.s("PRODUIT").'</h4>'.$header,
		);

	}

	public function getProductYear(\Collection $cItemYear, ?int $year, ?\product\Product $eProductLink, \Search $search = new \Search()): string {

		// Une seule tuile, déjà affichée, ne mène nulle part
		if($cItemYear->count() === 1 and $cItemYear->first()['year'] === $year) {
			return '';
		}

		$figures = [];

		foreach($cItemYear as $eItemYear) {
			$figures[] = \main\DesignUi::getFigure(
				\util\TextUi::money($eItemYear['turnover'], precision: 0),
				(string)$eItemYear['year'],
				'/selling/product:analyze?id='.$eProductLink['id'].'&year='.$eItemYear['year'].($search->get('type') ? '&type='.$search->get('type') : ''),
				tone: ($eItemYear['year'] === $year) ? 'selected' : '',
				labelTop: TRUE,
				sublabel: ($eItemYear['share'] === NULL) ? '' : s("{value} des ventes", \util\TextUi::pc($eItemYear['share'], 0))
			);
		}

		return \main\DesignUi::getFigures($figures, layout: 'overflow');

	}

	/**
	 * Le pied de la fiche d'un produit ou d'un client : le chiffre d'affaires de l'année en cours, ou de la dernière
	 * vendue, suivi de sa part des ventes quand la fiche la donne, puis une barre pour chacune des cinq années de
	 * getRecordFootYears(). Chaque année vendue mène à l'analyse de la fiche sur cette année, celle en avant en teinte
	 * pleine.
	 *
	 * @param \Collection $cElement Les années vendues, de la plus récente à la plus ancienne, chacune avec year et turnover,
	 * et share quand $share est vrai.
	 * @param \Closure $url fn(int $year): string, l'adresse de l'analyse de la fiche sur cette année.
	 */
	public static function getRecordFoot(\Collection $cElement, \Closure $url, bool $share): string {

		$byYear = [];

		foreach($cElement as $eElement) {
			$byYear[$eElement['year']] = $eElement;
		}

		$current = \Clock::year();

		$years = self::getRecordFootYears($cElement->first()['year'], $current);

		$eElementLead = $byYear[$current] ?? $cElement->first();

		$eElementBest = $eElementLead;

		foreach($years as $year) {
			if(isset($byYear[$year]) and $byYear[$year]['turnover'] > $eElementBest['turnover']) {
				$eElementBest = $byYear[$year];
			}
		}

		$max = max($eElementBest['turnover'], 0);

		$bars = '';
		$axis = '';

		// L'intitulé sur sa ligne, puis le chiffre d'affaires suivi de sa part des ventes (util-record-foot-narrow).
		$heading = function(\Element $eElement) use($share): string {

			$h = '<span class="util-record-label">'.s("Ventes en {year}", ['year' => $eElement['year']]).'</span>';
			$h .= '<span class="util-annotation">';
				$h .= '<span class="util-record-lead">'.\util\TextUi::money($eElement['turnover'], precision: 0).'</span>';
				if($share and $eElement['share'] !== NULL) {
					$h .= ' '.s("{value} des ventes", \util\TextUi::pc($eElement['share'], 0));
				}
			$h .= '</span>';

			return $h;

		};

		foreach($years as $year) {

			if(isset($byYear[$year])) {

				$eElement = $byYear[$year];
				$bar = ($max > 0) ? round(max($eElement['turnover'], 0) / $max, 3) : 0;

				// L'en-tête du pied pour cette année, que le survol de la barre pose à la place de celui de l'année en avant (recordFoot.js).
				$bars .= '<a '.attrs([
					'href' => $url($year),
					'class' => ($year === $eElementLead['year']) ? 'util-bars-selected' : NULL,
					'style' => '--bar: '.$bar
				]).'><template>'.$heading($eElement).'</template></a>';

			} else {
				$bars .= '<span></span>';
			}

			$axis .= '<span>'.$year.'</span>';

		}

		\Asset::js('selling', 'recordFoot.js');

		$h = '<div class="util-record-foot selling-record-foot">';
			$h .= $heading($eElementLead);
			$h .= '<div>';
				if($eElementBest['year'] !== $eElementLead['year'] and $max > 0) {
					$h .= '<div class="util-bars-max">'.\util\TextUi::money($max, precision: 0).'</div>';
				}
				$h .= '<div class="util-bars util-bars-thin color-secondary" style="--bars: '.count($years).'; --bars-height: var(--space-xxl)">'.$bars.'</div>';
				$h .= '<div class="util-bars-axis" style="--bars: '.count($years).'">'.$axis.'</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les cinq années du pied de la fiche d'un produit ou d'un client, qui finissent à l'année en cours, ou à la
	 * dernière vendue quand elle est plus récente (une vente livrée l'an prochain) ou plus ancienne que ces cinq années
	 * (un produit qui ne se vend plus, un client qui n'achète plus).
	 *
	 * @return int[]
	 */
	public static function getRecordFootYears(int $newest, int $current): array {

		$last = ($newest >= $current - 4) ? max($newest, $current) : $newest;

		return range($last - 4, $last);

	}

	public function getSearch(\structure\Structure $eStructure, \Search $search): string {

		$h = '<div id="analyze-selling-search-'.LIME_TIME.'" class="util-block-search '.($search->empty() ? 'hide' : '').'">';

			$h .= \Asset::icon('search');

			$private = s("Clients {value}", '<span class="badge badge-private">'.s("Particuliers").'</span>');
			$pro = s("Clients {value}", '<span class="badge badge-pro">'.s("Professionnels").'</span>');

			$h .= '<a class="btn btn-lg btn-outline-primary dropdown-toggle ml-1" data-dropdown="bottom-start" data-dropdown-hover="true">';
				$h .= match($search->get('type')) {
					Customer::PRIVATE => $private,
					Customer::PRO => $pro,
					default => s("Clients")
				};
			$h .= '</a>';
			$h .= '<div class="dropdown-list">';
				if($search->get('type') !== NULL) {
					$h .= '<a href="'.\util\HttpUi::setArgument(LIME_REQUEST, 'type', NULL).'" class="dropdown-item">'.s("Tous les clients").'</a>';
				}
				$h .= '<a href="'.\util\HttpUi::setArgument(LIME_REQUEST, 'type', Customer::PRIVATE).'" class="dropdown-item">'.$private.'</a>';
				$h .= '<a href="'.\util\HttpUi::setArgument(LIME_REQUEST, 'type', Customer::PRO).'" class="dropdown-item">'.$pro.'</a>';
			$h .= '</div>';

			if($eStructure->conf(\structure\Feature::class)['hasPurchases']) {

				$h .= '<a class="btn btn-lg btn-outline-primary dropdown-toggle ml-1" data-dropdown="bottom-start" data-dropdown-hover="true">';
					$h .= match($search->get('transaction')) {
						'sale' => s("Ventes"),
						'purchase' => s("Achats"),
						default => s("Transactions")
					};
				$h .= '</a>';
				$h .= '<div class="dropdown-list">';
					if($search->get('transaction') !== NULL) {
						$h .= '<a href="'.\util\HttpUi::setArgument(LIME_REQUEST, 'transaction', NULL).'" class="dropdown-item">'.s("Tous les transactions").'</a>';
					}
					$h .= '<a href="'.\util\HttpUi::setArgument(LIME_REQUEST, 'transaction', 'sale').'" class="dropdown-item">'.s("Ventes").'</a>';
					$h .= '<a href="'.\util\HttpUi::setArgument(LIME_REQUEST, 'transaction', 'purchase').'" class="dropdown-item">'.s("Achats").'</a>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getExportInvoicesHeader(\structure\Structure $eStructure, array $vatRates): array {

		$header = [
			'invoice_number',
			'customer_name',
			'customer_siret',
			'customer_vat',
			'date',
			'due_date',
			'payment_method',
			'payment_status'
		];

		if($eStructure->conf()['hasVat']) {
			$header[] = 'amount_excluding_vat';
			foreach($vatRates as $vatRate) {
				$header[] = 'vat_'.$vatRate;
			}
			$header[] = 'amount_including_vat';
		} else {
			$header[] = 'amount';
		}

		$header[] = 'url';

		return $header;

	}

	public function getExportSalesHeader(\structure\Structure $eStructure): array {

		$header = [
			'sale_id',
			'invoice_id',
			'customer_name',
			'type',
			'delivery_date',
			'items',
			'shop',
			'payment_method'
		];

		if($eStructure->conf()['hasVat']) {
			$header[] = 'amount_excluding_vat';
			$header[] = 'vat';
			$header[] = 'amount_including_vat';
		} else {
			$header[] = 'amount';
		}

		return $header;

	}

	public function getExportItemsHeader(\structure\Structure $eStructure): array {

		$header = [
			'sale_id',
			'invoice_id',
			'item_id',
			'label',
			'product_id',
			'product_type',
		];

		if($eStructure->hasAccounting()) {
			$header[] = 'product_account';
		}

		$header = array_merge($header, [
			'customer_name',
			'type',
			'delivery_date',
			'quantity',
			'unit'
		]);

		$header[] = 'amount';
		if($eStructure->conf()['hasVat']) {
			$header[] = 'vat';
			$header[] = 'net_amount_excluding_vat';
			$header[] = 'net_amount_including_vat';
		} else {
			$header[] = 'net_amount';
		}

		return $header;

	}

	public function getExportCustomersHeader(\structure\Structure $eStructure): array {

		return [
			'number',
			'type',
			'private_first_name',
			'private_last_name',
			'pro_commercial_name',
			'pro_legal_name',
			'account',
			'email',
			'phone',
			'groups',
			'pro_contact_name',
			'pro_siret',
			'pro_vat',
			'invoice_street_1',
			'invoice_street_2',
			'invoice_postcode',
			'invoice_city',
			'invoice_country',
			'delivery_street_1',
			'delivery_street_2',
			'delivery_postcode',
			'delivery_city',
			'delivery_country',
			'discount',
			'opt_in',
		];

	}

}
?>
