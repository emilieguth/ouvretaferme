<?php
namespace plant;

class ForecastUi {

	public function __construct() {

		\Asset::css('plant', 'forecast.css');
		\Asset::js('plant', 'forecast.js');

	}

	/**
	 * Le panneau d'une ligne, l'espèce dans une unité de vente.
	 */
	public static function urlPlant(\structure\Structure $eStructure, int $season, Forecast $eForecast): string {
		return '/plant/forecast:plant?structure='.$eStructure['id'].'&season='.$season.'&plant='.$eForecast['plant']['id'].'&unit='.$eForecast['unit'];
	}

	/**
	 * L'adresse de l'écran, avec le tri de son tableau quand ce n'est pas celui par défaut.
	 */
	public static function url(\structure\Structure $eStructure, int $season, \Search $search): string {

		$url = \structure\StructureUi::urlCultivationForecast($eStructure, season: $season);

		return ($search->getSort() === Forecast::SORT_DEFAULT) ? $url : \util\HttpUi::setArgument($url, 'sort', $search->getSort());

	}

	/**
	 * Le tableau seul, rendu trié sans quitter la page (`forecast:list`).
	 */
	public static function urlList(\structure\Structure $eStructure, int $season): string {
		return '/plant/forecast:list?structure='.$eStructure['id'].'&season='.$season;
	}

	/**
	 * Une saison sans ligne n'a pas de tableau. Vide, elle propose à sa place les deux façons de la remplir, à qui en a
	 * le droit : une première série, dont les espèces entrent au prévisionnel, ou une ligne saisie avec ses objectifs de
	 * vente. Le bouton de la tête laisse alors l'ajout d'une ligne au bloc. Une saison dont toutes les lignes sont
	 * retirées (`$hidden`) n'est pas vide : elle le dit, et garde le bouton de la tête. `$eCompositionPlan` est le plan
	 * de paniers de la saison (`ForecastCompositionLib::getPlan()`), que les trois points proposent de reprendre.
	 */
	public function display(\structure\Structure $eStructure, int $season, \Collection $ccForecast, \Search $search, bool $hidden = FALSE, \toolbox\CompositionPlan $eCompositionPlan = new \toolbox\CompositionPlan()): string {

		$create = new Forecast(['structure' => $eStructure])->canCreate();
		$createSeries = new \series\Series(['structure' => $eStructure])->canCreate();
		$urlCreate = '/plant/forecast:create?structure='.$eStructure['id'].'&season='.$season;

		$end = '<div>';
			if($create and ($ccForecast->notEmpty() or $hidden)) {
				$end .= '<a href="'.$urlCreate.'" class="btn btn-sm btn-outline-secondary">'.\Asset::icon('plus-circle').' '.s("Ajouter une ligne").'</a>';
			}
			$end .= $this->getMore($eStructure, $season, $ccForecast, $eCompositionPlan);
		$end .= '</div>';

		$h = \main\DesignUi::getTitle('h3', s("Par espèce"), $end);

		if($ccForecast->notEmpty()) {

			$h .= $this->getList($eStructure, $season, $ccForecast, $search);

		} else if($hidden) {

			$h .= \main\DesignUi::getEmpty(s("Toutes les lignes de la saison {value} sont retirées.", $season));

		} else if($create or $createSeries) {

			$buttons = '';

			if($createSeries) {
				$buttons .= '<a data-get="/series/series:createFrom?structure='.$eStructure['id'].'&season='.$season.'" data-ajax-class="Ajax.Query" class="btn btn-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter une série").'</a>';
			}

			if($create) {
				$buttons .= '<a href="'.$urlCreate.'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter une ligne").'</a>';
			}

			if($create and $createSeries) {
				$text = s("Commencez par une série, ou ajoutez une ligne dans le prévisionnel avec vos objectifs de vente.");
			} else if($create) {
				$text = s("Ajoutez une ligne avec vos objectifs de vente.");
			} else {
				$text = s("Commencez par une série, et ses espèces entreront au prévisionnel.");
			}

			$h .= \main\DesignUi::getBlockEmpty(s("Votre prévisionnel est vide"), $text, $buttons);

		}

		return $h;

	}

	public static function urlPrices(\structure\Structure $eStructure, int $season): string {
		return '/plant/forecast:prices?structure='.$eStructure['id'].'&season='.$season;
	}

	public static function urlComposition(\structure\Structure $eStructure, int $season): string {
		return '/plant/forecast:composition?structure='.$eStructure['id'].'&season='.$season;
	}

	/**
	 * Les actions complémentaires du tableau, derrière les trois points, à qui peut écrire le prévisionnel : la reprise
	 * des prix vendus l'année d'avant dès qu'une ligne est au tableau, que ses prix soient vides ou saisis, et celle du
	 * plan de paniers quand il compose la saison, qui peut aussi ajouter des lignes. Les ventes et les paniers ne sont
	 * lus qu'à l'ouverture du dialogue, qui dit alors s'il y a une valeur à reprendre.
	 */
	protected function getMore(\structure\Structure $eStructure, int $season, \Collection $ccForecast, \toolbox\CompositionPlan $eCompositionPlan): string {

		if(new Forecast(['structure' => $eStructure])->assertWrite() === FALSE) {
			return '';
		}

		$h = '';

		if($ccForecast->notEmpty()) {
			$h .= '<a href="'.self::urlPrices($eStructure, $season).'" class="dropdown-item">'.s("Reprendre les prix de vente {value}", Forecast::getPriceYear($season)).'</a>';
		}

		if($eCompositionPlan->notEmpty()) {
			$h .= '<a href="'.self::urlComposition($eStructure, $season).'" class="dropdown-item">'.s("Reprendre le plan de paniers {value}", $season).'</a>';
		}

		return ($h === '') ? '' : \main\DesignUi::getMoreActions($h);

	}

	/**
	 * Le panneau de la reprise des prix : une ligne par prévision dont l'espèce a été vendue dans la même unité à un
	 * autre prix que le sien (`ForecastPriceLib::getSold()`). Chaque prix proposé remplit un champ, où il se corrige
	 * avant d'être enregistré, et le prix déjà saisi qu'il remplacerait se lit dessous. Une ligne qui ne remplit que
	 * des prix vides est cochée ; celle qui remplacerait un prix saisi ne l'est pas, pour qu'aucun ne change sans
	 * geste. Chaque champ part avec le prix affiché, que l'écriture seule remplace. Une ligne décochée n'est pas
	 * écrite, et le bouton compte les prix qui partiront (forecast.js, `PlantForecastPrices`).
	 */
	public function getPrices(\structure\Structure $eStructure, int $season, \Collection $cForecast): \Panel {

		$year = Forecast::getPriceYear($season);
		$title = s("Reprendre les prix de vente {value}", $year);

		if($cForecast->empty()) {

			return new \Panel(
				id: 'panel-forecast-prices',
				title: $title,
				body: \main\DesignUi::getEmpty(s("Vos ventes de {value} ne donnent aucun prix nouveau aux espèces de votre prévisionnel, dans l'unité de chacune.", $year)),
				attributes: ['class' => 'util-panel-narrow']
			);

		}

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax('/plant/forecast:doUpdatePrices', ['id' => 'forecast-prices-form', 'class' => 'panel-dialog', 'oninput' => 'PlantForecastPrices.refresh(this)']);

		$h = $form->hidden('structure', $eStructure);
		$h .= $form->hidden('season', $season);

		$h .= \main\DesignUi::getCallout('info', s("Chaque prix est le prix moyen de vos ventes de {value}.", $year));

		$multiple = [];

		foreach($cForecast as $eForecast) {
			$multiple[$eForecast['plant']['id']] = array_key_exists($eForecast['plant']['id'], $multiple);
		}

		$count = 0;

		$h .= '<table class="tbody-even td-vertical-align-middle">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="td-checkbox"><label>'.$form->inputCheckbox(NULL, '1', ['checked' => ($cForecast->contains(fn(Forecast $eForecast) => $eForecast['replacesPrice']) === FALSE), 'data-all' => 1, 'oninput' => 'PlantForecastPrices.toggleAll(this)']).'</label></th>';
					$h .= '<th class="td-min-content hide-xs-down"></th>';
					$h .= '<th>'.s("Espèce").'</th>';
					$h .= '<th><span class="color-private">'.s("Particuliers").'</span>'.self::getTaxesLabel($eStructure, 'private').'</th>';
					$h .= '<th><span class="color-pro">'.s("Professionnels").'</span>'.self::getTaxesLabel($eStructure, 'pro').'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cForecast as $eForecast) {

					$ePlant = $eForecast['plant'];
					$id = $eForecast['id'];
					$unit = \product\UnitUi::getSingular($eForecast['unit'], short: TRUE);
					$checkboxId = 'forecast-prices-'.$id;

					$h .= '<tr>';
						$h .= '<td class="td-checkbox"><label>'.$form->inputCheckbox('forecasts[]', $id, ['id' => $checkboxId, 'checked' => ($eForecast['replacesPrice'] === FALSE)]).'</label></td>';
						$h .= '<td class="td-min-content hide-xs-down">'.PlantUi::getVignette($ePlant, '2rem').'</td>';
						$h .= '<td>';
							$h .= '<label for="'.$checkboxId.'"><b>'.encode($ePlant['name']).'</b></label>';
							if($multiple[$ePlant['id']] or $eForecast['unit'] !== Forecast::KG) {
								$h .= ' <span class="util-annotation">'.mb_strtolower(self::p('unit')->values[$eForecast['unit']]).'</span>';
							}
						$h .= '</td>';

						foreach(['private', 'pro'] as $channel) {

							$h .= '<td>';

								if($eForecast['pricesSold'][$channel] === NULL) {
									$h .= $this->getPartPrice($eForecast, $channel);
								} else {

									if($eForecast['replacesPrice'] === FALSE) {
										$count++;
									}

									// Le prix affiché part avec le champ : l'écriture ne remplace que lui. Il précède le champ, que
									// le prix actuel suit (`.input-group + .form-info`)
									$h .= $form->hidden($channel.'PriceShown['.$id.']', ($eForecast[$channel.'Price'] === NULL) ? '' : number_format($eForecast[$channel.'Price'], 2, '.', ''));

									$h .= $form->inputGroup(
										// Le champ d'une ligne décochée ne part pas, et se lit grisé comme forecast.js le grise ensuite
										$form->text($channel.'Price['.$id.']', number_format($eForecast['pricesSold'][$channel], 2, ',', ''), ['inputmode' => 'decimal', 'disabled' => $eForecast['replacesPrice'] ? 'disabled' : NULL]).
										// Au téléphone le champ garde la place du prix : l'unité se lit à côté du nom, sauf le kilo
										$form->unit('€<span class="hide-xs-down"> / '.$unit.'</span>'),
										['data-wrapper' => $channel.'Price['.$id.']']
									);

									if($eForecast[$channel.'Price'] !== NULL) {
										$h .= \util\FormUi::info(s("Actuellement {value}", \util\TextUi::money($eForecast[$channel.'Price'])));
									}

								}

							$h .= '</td>';

						}

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		$submit = $form->submit(s("Reprendre {value} prix", $count), ['data-label' => s("Reprendre {value} prix", '{value}'), 'disabled' => ($count === 0) ? 'disabled' : NULL]);

		return new \Panel(
			id: 'panel-forecast-prices',
			title: $title,
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h,
			footer: $submit,
			attributes: ['class' => 'util-panel-narrow']
		);

	}

	/**
	 * Le dialogue de la reprise du plan de paniers : une ligne par espèce et par unité de vente dont le plan change le
	 * volume ou le prix aux particuliers (`ForecastCompositionLib::getProposed()`), qu'elle soit au prévisionnel ou
	 * qu'elle y entre. Chaque valeur proposée remplit un champ, où elle se corrige avant d'être enregistrée, et la
	 * valeur saisie qu'elle remplacerait se lit dessous ; une valeur que le plan ne change pas se lit telle qu'elle est.
	 * Une ligne qui ne remplit que des valeurs vides est cochée, celle qui remplacerait une valeur saisie ne l'est pas,
	 * pour qu'aucune ne change sans geste. Chaque champ part avec la valeur affichée, que l'écriture seule remplace. La
	 * case et le bouton se tiennent comme dans la reprise des prix (forecast.js, `PlantForecastPrices`).
	 */
	public function getComposition(\structure\Structure $eStructure, int $season, \Collection $cForecast): \Panel {

		$title = s("Reprendre le plan de paniers {value}", $season);

		if($cForecast->empty()) {

			return new \Panel(
				id: 'panel-forecast-composition',
				title: $title,
				body: \main\DesignUi::getEmpty(s("Votre plan de paniers de {value} ne change aucune valeur de votre prévisionnel.", $season)),
				attributes: ['class' => 'util-panel-narrow']
			);

		}

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax('/plant/forecast:doUpdateComposition', ['id' => 'forecast-composition-form', 'class' => 'panel-dialog', 'oninput' => 'PlantForecastPrices.refresh(this)']);

		$h = $form->hidden('structure', $eStructure);
		$h .= $form->hidden('season', $season);

		$h .= \main\DesignUi::getCallout('info', s("Chaque volume est ce que vos paniers de {value} contiennent sur l'année, et chaque prix le prix moyen de l'espèce dans ces paniers.", $season));

		// Le nombre d'unités de vente de chaque espèce, par la part de la clé qui la désigne
		$units = [];

		foreach($cForecast as $key => $eForecast) {
			$plantKey = strstr($key, '-', TRUE);
			$units[$plantKey] = ($units[$plantKey] ?? 0) + 1;
		}

		$count = 0;

		$h .= '<table class="tbody-even td-vertical-align-middle">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="td-checkbox"><label>'.$form->inputCheckbox(NULL, '1', ['checked' => ($cForecast->contains(fn(Forecast $eForecast) => $eForecast['replacesValue']) === FALSE), 'data-all' => 1, 'oninput' => 'PlantForecastPrices.toggleAll(this)']).'</label></th>';
					$h .= '<th class="td-min-content hide-xs-down"></th>';
					$h .= '<th>'.s("Espèce").'</th>';
					$h .= '<th>'.s("Volume").'</th>';
					$h .= '<th><span class="color-private">'.s("Particuliers").'</span>'.self::getTaxesLabel($eStructure, 'private').'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cForecast as $key => $eForecast) {

					$ePlant = $this->getCompositionPlant($eForecast);
					$unit = \product\UnitUi::getSingular($eForecast['unit'], short: TRUE);
					$checkboxId = 'forecast-composition-'.$key;

					if($eForecast['replacesValue'] === FALSE) {
						$count += count($eForecast['composition']);
					}

					$h .= '<tr>';
						$h .= '<td class="td-checkbox"><label>'.$form->inputCheckbox('forecasts[]', $key, ['id' => $checkboxId, 'checked' => ($eForecast['replacesValue'] === FALSE)]).'</label></td>';
						$h .= '<td class="td-min-content hide-xs-down">'.PlantUi::getVignette($ePlant, '2rem').'</td>';
						$h .= '<td>';
							$h .= '<label for="'.$checkboxId.'"><b>'.encode($ePlant['name']).'</b></label>';
							if($units[strstr($key, '-', TRUE)] > 1 or $eForecast['unit'] !== Forecast::KG) {
								$h .= ' <span class="util-annotation">'.mb_strtolower(self::p('unit')->values[$eForecast['unit']]).'</span>';
							}
							if($eForecast['id'] === NULL) {
								$h .= '<div class="util-annotation">'.s("Nouvelle ligne").'</div>';
							}
						$h .= '</td>';

						$h .= '<td>';
							if(array_key_exists('quantity', $eForecast['composition'])) {
								$h .= $this->getCompositionField($form, $eForecast, $key, 'quantity', (string)$eForecast['composition']['quantity'], $unit);
								if($eForecast['quantity'] !== NULL) {
									$h .= \util\FormUi::info(s("Actuellement {value}", \util\TextUi::number($eForecast['quantity'], 0).' '.$unit));
								}
							} else {
								$h .= ($eForecast['quantity'] === NULL) ? self::getNone() : '<span class="util-unit">'.\util\TextUi::number($eForecast['quantity'], 0).' '.$unit.'</span>';
							}
						$h .= '</td>';

						$h .= '<td>';
							if(array_key_exists('privatePrice', $eForecast['composition'])) {
								// Au téléphone le champ garde la place du prix : l'unité se lit à côté du nom, sauf le kilo
								$h .= $this->getCompositionField($form, $eForecast, $key, 'privatePrice', number_format($eForecast['composition']['privatePrice'], 2, ',', ''), '€<span class="hide-xs-down"> / '.$unit.'</span>');
								if($eForecast['privatePrice'] !== NULL) {
									$h .= \util\FormUi::info(s("Actuellement {value}", \util\TextUi::money($eForecast['privatePrice'])));
								}
							} else {
								$h .= $this->getPartPrice($eForecast, 'private');
							}
						$h .= '</td>';

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		$submit = $form->submit(s("Reprendre dans le prévisionnel"), ['data-label' => s("Reprendre dans le prévisionnel"), 'disabled' => ($count === 0) ? 'disabled' : NULL]);

		return new \Panel(
			id: 'panel-forecast-composition',
			title: $title,
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h,
			footer: $submit,
			attributes: ['class' => 'util-panel-narrow']
		);

	}

	/**
	 * L'espèce d'une ligne de la reprise du plan de paniers : celle de la structure, ou l'espèce du référentiel qu'elle
	 * recopiera à l'écriture.
	 */
	protected function getCompositionPlant(Forecast $eForecast): Plant|\reference\Plant {
		return $eForecast['plant']->notEmpty() ? $eForecast['plant'] : $eForecast['ePlantReference'];
	}

	/**
	 * Le champ d'une valeur proposée par le plan de paniers, précédé de la valeur affichée, qui part avec lui :
	 * l'écriture ne remplace qu'elle.
	 */
	protected function getCompositionField(\util\FormUi $form, Forecast $eForecast, string $key, string $property, string $value, string $unit): string {

		$shown = match($property) {
			'quantity' => ($eForecast['quantity'] === NULL) ? '' : (string)$eForecast['quantity'],
			'privatePrice' => ($eForecast['privatePrice'] === NULL) ? '' : number_format($eForecast['privatePrice'], 2, '.', ''),
		};

		$h = $form->hidden($property.'Shown['.$key.']', $shown);

		$h .= $form->inputGroup(
			// Le champ d'une ligne décochée ne part pas, et se lit grisé comme forecast.js le grise ensuite
			$form->text($property.'['.$key.']', $value, ['inputmode' => ($property === 'quantity') ? 'numeric' : 'decimal', 'disabled' => $eForecast['replacesValue'] ? 'disabled' : NULL]).
			$form->unit($unit),
			['data-wrapper' => $property.'['.$key.']']
		);

		return $h;

	}

	/**
	 * Le tableau de la saison, une ligne par espèce et par unité de vente. Les volumes et les ventes sont en plus grand,
	 * la surface mise en culture en gris ; la ligne ouvre le panneau de l'espèce, où tout se saisit. L'intitulé d'une
	 * colonne la trie, par `forecast:list`, qui ne remplace que le tableau : il est sous la tête de la page, que le
	 * rechargement de l'écran ramènerait devant lui. Un montant, un volume et une surface se lisent d'abord par le
	 * plus élevé.
	 */
	public function getList(\structure\Structure $eStructure, int $season, \Collection $ccForecast, \Search $search): string {

		\Asset::js('main', 'tableGroup.js');

		$url = \structure\StructureUi::urlCultivationForecast($eStructure, season: $season);
		$ajax = self::urlList($eStructure, $season);

		$taxes = [
			'private' => self::getTaxesLabel($eStructure, 'private'),
			'pro' => self::getTaxesLabel($eStructure, 'pro'),
			'sales' => self::getTaxesLabel($eStructure, 'sales')
		];

		$h = '<table id="forecast-list" class="tbody-even util-table-stack util-table-stack-equal util-table-stack-equal-head util-list-cards util-link-cover-wide forecast-list">';

			$h .= '<thead class="thead-sticky">';
				// Au téléphone, les noms des valeurs de chaque carte, une fois au-dessus de toutes (util-table-stack-equal-head) ;
				// premier rang, il laisse au dernier, celui des intitulés du bureau, le filet de l'en-tête collant
				$h .= '<tr class="util-table-stack-head util-table-stack-card-only">';
					$h .= '<th>'.s("Prix particulier").$taxes['private'].'</th>';
					$h .= '<th>'.s("Prix pro").$taxes['pro'].'</th>';
					$h .= '<th>'.s("Objectif").$taxes['sales'].'</th>';
					$h .= '<th>'.s("Plan de culture").$taxes['sales'].'</th>';
				$h .= '</tr>';
				$h .= '<tr class="util-table-groups">';
					$h .= '<th colspan="2"></th>';
					$h .= self::getGroupHead(1, '', '', s("Prix moyen"), '');
					$h .= self::getGroupHead(2, '', self::getGoalIcon('forecast-icon-head'), s("Objectifs de vente"), s("Ce que vous visez"));
					// De 768 à 991 px, la Surface laisse sa place (décidé le 2026-12-01) : la bande du groupe couvre alors deux
					// colonnes, d'où sa seconde forme
					$h .= self::getGroupHead(3, 'forecast-mec hide-md-down', self::getCultivatedIcon('forecast-icon-head'), s("Plan de culture"), s("Ce que vos séries prévoient"));
					$h .= self::getGroupHead(2, 'forecast-mec hide-lg-up', self::getCultivatedIcon('forecast-icon-head'), s("Plan de culture"), s("Ce que vos séries prévoient")); // second rendu : le colspan d'un th ne se change pas en CSS, la Surface masquée de 768 à 991 px
					$h .= '<th class="util-table-group-rule hide-lg-down"></th>';
					$h .= '<th></th>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th></th>';
					$h .= '<th>'.$search->linkSort('plant', s("Espèce"), url: $url, ajax: $ajax).'</th>';
					$h .= '<th class="util-table-group-rule">';
						$h .= '<div class="forecast-parts-head">';
							$h .= '<span class="color-private">'.$search->linkSort('privatePrice', s("Particuliers"), SORT_DESC, $url, $ajax).$taxes['private'].'</span>';
							$h .= '<span class="color-pro">'.$search->linkSort('proPrice', s("Professionnels"), SORT_DESC, $url, $ajax).$taxes['pro'].'</span>';
						$h .= '</div>';
					$h .= '</th>';
					$h .= '<th class="text-end util-table-group-rule">'.$search->linkSort('quantity', s("Volume"), SORT_DESC, $url, $ajax).'</th>';
					$h .= '<th class="text-end">'.$search->linkSort('salesForecast', s("Ventes"), SORT_DESC, $url, $ajax).$taxes['sales'].'</th>';
					$h .= '<th class="text-end forecast-mec util-table-group-rule hide-md-down">'.$search->linkSort('area', s("Surface"), SORT_DESC, $url, $ajax).'</th>';
					$h .= '<th class="text-end forecast-mec util-table-group-rule-md-down">'.$search->linkSort('harvestKept', s("Volume"), SORT_DESC, $url, $ajax).'</th>';
					$h .= '<th class="text-end forecast-mec">'.$search->linkSort('salesSeries', s("Ventes"), SORT_DESC, $url, $ajax).$taxes['sales'].'</th>';
					$h .= '<th class="text-center util-table-group-rule forecast-cultivated-head hide-lg-down">';
						$h .= '<span><span>'.self::getCultivatedIcon().'<span class="color-muted">/</span>'.self::getGoalIcon().'</span></span>';
					$h .= '</th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($ccForecast as $cForecast) {
				$h .= $this->getPlantRows($eStructure, $season, $cForecast);
			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le prévisionnel dit la base de ses prix et de ses montants à une structure redevable de la TVA. Un rendu sans
	 * structure, celui d'une structure vide, n'a pas de réglage à lire et ne dit rien.
	 */
	public static function hasTaxes(\structure\Structure $eStructure): bool {
		return ($eStructure->notEmpty() and $eStructure->hasVat());
	}

	/**
	 * La base dans laquelle se lit un prix ou un montant du prévisionnel, rien sans `hasTaxes()` : le prix aux
	 * particuliers toutes taxes comprises, le prix aux professionnels et les ventes hors taxes, dans les mots des prix
	 * d'un produit (`\product\ProductUi::getTaxes()`).
	 */
	public static function getTaxes(\structure\Structure $eStructure, string $for): string {

		if(self::hasTaxes($eStructure) === FALSE) {
			return '';
		}

		return \product\ProductUi::getTaxes(($for === 'private') ? 'private' : 'pro');

	}

	/**
	 * `getTaxes()` à la suite d'un intitulé, sans peser comme lui.
	 */
	public static function getTaxesLabel(\structure\Structure $eStructure, string $for): string {

		$taxes = self::getTaxes($eStructure, $for);

		return ($taxes === '') ? '' : ' <span class="util-annotation">'.$taxes.'</span>';

	}

	/**
	 * L'unité d'un prix du prévisionnel, avec sa base chez une structure redevable de la TVA : « € TTC / kg ».
	 */
	public static function getPriceUnit(\structure\Structure $eStructure, string $for, string $unit): string {

		$taxes = self::getTaxes($eStructure, $for);

		return ($taxes === '') ?
			s("€ / {value}", $unit) :
			s("€ {taxes} / {value}", ['taxes' => $taxes, 'value' => $unit]);

	}

	/**
	 * L'icône des objectifs de vente, une cible : sur la hauteur du nom et de la description de leur groupe
	 * (forecast-icon-head), à la taille du texte dans le titre de leur bloc du panneau (forecast-icon-title), et sur
	 * l'anneau (forecast-icon-col).
	 */
	public static function getGoalIcon(string $size = 'forecast-icon-col'): string {
		return self::getIcon('cible', $size);
	}

	/**
	 * L'icône du plan de culture, une plante, aux mêmes tailles.
	 */
	public static function getCultivatedIcon(string $size = 'forecast-icon-col'): string {
		return self::getIcon('plante', $size);
	}

	/**
	 * L'icône des semences, une graine, aux mêmes tailles.
	 */
	public static function getSeedIcon(string $size = 'forecast-icon-col'): string {
		return self::getIcon('graine', $size);
	}

	/**
	 * Un symbole de forecast.svg, dont les couleurs sont des jetons que le <use> transmet.
	 */
	protected static function getIcon(string $name, string $size): string {
		return '<svg class="forecast-icon '.$size.'"><use xlink:href="'.\Asset::getPath('plant', 'forecast.svg', 'image').'#'.$name.'"/></svg>';
	}

	/**
	 * L'en-tête d'un groupe de colonnes, sur sa bande (util-table-group-band) : son icône à la hauteur de son nom et de
	 * ce qu'il montre. Le seul rendu des groupes de la Saisie et du Réalisé, pour que leur forme change ensemble.
	 */
	public static function getGroupHead(int $colspan, string $class, string $icon, string $name, string $description): string {

		// Le filet de colonne monte jusqu'à la bande, que son retrait garde à distance (décidé le 2026-12-01)
		$h = '<th colspan="'.$colspan.'" class="util-table-group-band util-table-group-rule'.($class === '' ? '' : ' '.$class).'">';
			$h .= '<div class="forecast-group-title">';
				$h .= $icon;
				$h .= '<div>';
					$h .= '<div>'.$name.'</div>';
					if($description !== '') {
						$h .= '<div class="util-annotation forecast-group-description">'.$description.'</div>';
					}
				$h .= '</div>';
			$h .= '</div>';
		$h .= '</th>';

		return $h;

	}

	/**
	 * Les lignes d'une espèce, chacune dans son tbody : le fond alterne d'une ligne à l'autre, deux unités de vente d'une
	 * même espèce comprises (décidé le 2026-12-02). `data-forecast-plant` les rattache à leur espèce, clé des envois de
	 * forecast.js.
	 */
	public function getPlantRows(\structure\Structure $eStructure, int $season, \Collection $cForecast): string {

		$h = '';
		$multiple = ($cForecast->count() > 1);

		foreach($cForecast as $eForecast) {

			$h .= '<tbody id="forecast-row-'.$eForecast['id'].'" class="tbody-group" data-forecast-plant="'.$eForecast['plant']['id'].'">';
				$h .= $this->getRowContent($eStructure, $season, $eForecast, $multiple);
			$h .= '</tbody>';

		}

		return $h;

	}

	/**
	 * Le contenu du tbody d'une ligne, `$multiple` quand son espèce en a plusieurs : `outerHtml()` lit sa réponse par
	 * DOMParser (lime.js, renderOuter()), qui ôte un tbody hors de sa table, alors que `innerHtml()` pose la ligne dans
	 * le tbody en place.
	 */
	public function getRowContent(\structure\Structure $eStructure, int $season, Forecast $eForecast, bool $multiple): string {

		$ePlant = $eForecast['plant'];
		$unit = $eForecast['unit'];
		$canCreate = new \series\Series(['structure' => $eStructure])->canCreate();

		// Chaque ligne ouvre son panneau et porte son plateau (décidé le 2026-12-02)
		$url = self::urlPlant($eStructure, $season, $eForecast);

		$harvest = $eForecast['harvestKept'];
		$unitShort = \product\UnitUi::getSingular($unit, short: TRUE);

		$h = '<tr class="util-table-stack-lead">';
			// La vignette au milieu du nom et de ses badges, posés sur deux lignes
			$h .= '<td class="td-vertical-align-middle">'.PlantUi::getVignette($ePlant, '2rem').'</td>';
			$h .= '<td class="util-list-subject">';
				$h .= '<a href="'.$url.'" class="util-link-cover"><b>'.encode($ePlant['name']).'</b></a>';
				// L'unité suit le nom, sur sa ligne : sur la seconde, elle allongerait la plus longue du tableau, qui tient
				// sans retour (forecast.css, .forecast-second)
				if($multiple or $eForecast['unit'] !== Forecast::KG) {
					$h .= ' <span class="util-annotation">'.mb_strtolower(self::p('unit')->values[$eForecast['unit']]).'</span>';
				}
				// La conservation que le calcul par mois emploie, saisie par la structure ou à défaut celle du référentiel,
				// à droite du nom
				$storage = PlantUi::getStorageDuration($ePlant['storageWeeks']);
				if($storage !== '') {
					$h .= ' <span class="util-annotation forecast-storage">'.\Asset::icon('box').' '.$storage.'</span>';
				}
				$h .= '<div class="util-annotation forecast-second">'.$this->getSubject($eStructure, $season, $eForecast, $canCreate).'</div>';
			$h .= '</td>';
			$h .= '<td class="util-table-group-rule util-table-stack-table-only">'.$this->getParts($eForecast).'</td>';
			// La carte du téléphone ne garde que les deux prix et les deux ventes, sur une rangée (décidé le 2026-12-01)
			$h .= '<td class="util-table-stack-card-only color-private" data-label="'.s("Prix particulier").'">'.$this->getPartPrice($eForecast, 'private').'</td>';
			$h .= '<td class="util-table-stack-card-only color-pro" data-label="'.s("Prix pro").'">'.$this->getPartPrice($eForecast, 'pro').'</td>';
			// La taille des volumes et des ventes est portée par leur valeur : posée sur la cellule, elle grossirait aussi
			// son libellé dans la carte du téléphone (data-label)
			$h .= '<td class="text-end util-table-group-rule util-table-stack-table-only">'.$this->getVolume($eForecast, $ePlant, $url).'</td>';
			$h .= '<td class="text-end" data-label="'.s("Objectif").'">'.$this->getSales($eForecast['salesForecast']).'</td>';
			// Sans série, le groupe Plan de culture n'a rien à montrer : il propose d'en créer une de l'espèce à qui
			// en a le droit. La carte du téléphone écrit le tiret dans sa quatrième colonne, et le bouton suit le nom
			// (getSubject()). Sans ce droit, Surface, Volume et Ventes valent zéro et portent chacune leur tiret.
			if($eForecast['cCultivation']->empty() and $canCreate) {
				$h .= '<td class="util-table-stack-card-only" data-label="'.s("Plan de culture").'">'.$this->getSales(0.0).'</td>';
				// La Surface reste une cellule à part, que 768 à 991 px masquent comme celle des autres rangs
				$h .= '<td class="forecast-mec util-table-group-rule util-table-stack-table-only hide-md-down"></td>';
				$h .= '<td colspan="2" class="text-center forecast-mec util-table-group-rule-md-down util-table-stack-table-only">';
					$h .= '<a href="'.self::urlCreateSeries($eStructure, $season, $ePlant).'" data-ajax-class="Ajax.Query" class="btn btn-sm btn-outline-primary">'.s("Ajouter une série").'</a>';
				$h .= '</td>';
			} else {
				$h .= '<td class="text-end color-muted forecast-mec util-table-group-rule util-table-stack-table-only hide-md-down">';
					if($eForecast['area'] > 0) {
						$h .= s("{value} m²", \util\TextUi::number($eForecast['area'], 0));
					} else {
						$h .= self::getNone();
					}
				$h .= '</td>';
				$h .= '<td class="text-end forecast-mec util-table-group-rule-md-down util-table-stack-table-only">';
					if($harvest > 0) {
						$h .= '<span class="util-unit font-lg">'.\util\TextUi::number($harvest, 0).' '.$unitShort.'</span>';
					} else {
						$h .= self::getNone();
					}
				$h .= '</td>';
				$h .= '<td class="text-end forecast-mec" data-label="'.s("Plan de culture").'">'.$this->getSales($eForecast['salesSeries']).'</td>';
			}
			$h .= '<td class="text-center util-table-group-rule hide-lg-down">'.$this->getCultivatedShare($eForecast).'</td>';
			$h .= '<td class="util-table-stack-action">'.\Asset::icon($eForecast->assertWrite() ? 'pencil-fill' : 'chevron-right').'</td>';
			$h .= \main\DesignUi::getListSwipe($this->getSwipe($eStructure, $season, $eForecast));
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Sous le nom de l'espèce : le nombre de séries, en lien de texte, et le badge des cultures qui n'ont pas d'objectif
	 * de rendement. Les deux ouvrent le panneau des séries, où le rendement se complète sur place. Sans série,
	 * « Ajouter une série » au téléphone, où la carte n'a pas la colonne du plan de culture qui le propose au bureau
	 * (décidé le 2026-12-01).
	 */
	protected function getSubject(\structure\Structure $eStructure, int $season, Forecast $eForecast, bool $canCreate): string {

		$cCultivation = $eForecast['cCultivation'];
		$url = self::urlSeries($eStructure, $season, $eForecast['plant']);

		$bits = [];

		if($cCultivation->empty()) {
			$bits[] = '<span class="util-table-stack-table-only">'.\Asset::icon('exclamation-circle').' '.s("Aucune série").'</span>';
			if($canCreate) {
				$bits[] = '<a href="'.self::urlCreateSeries($eStructure, $season, $eForecast['plant']).'" data-ajax-class="Ajax.Query" class="btn btn-sm btn-outline-primary util-table-stack-card-only">'.s("Ajouter une série").'</a>';
			}
		} else {
			$bits[] = '<a href="'.$url.'" class="forecast-series-link">'.p("{value} série", "{value} séries", $cCultivation->count()).'</a>';
		}

		if($eForecast['withoutYield'] > 0) {
			$bits[] = '<a href="'.$url.'" class="btn btn-badge btn-sm badge badge-danger">'.p("{value} sans rendement", "{value} sans rendement", $eForecast['withoutYield']).'</a>';
		}

		return implode(' ', $bits);

	}

	/**
	 * Une culture dont la récolte reste à connaître, faute de surface ou de rendement, séries clôturées à part
	 * (`harvestMissing`, posé par `ForecastLib::fillCultivations()`).
	 */
	protected function isMissing(\series\Cultivation $eCultivation): bool {
		return $eCultivation['harvestMissing'];
	}

	/**
	 * Le prix moyen de chaque canal, sous l'en-tête de son canal, ou son tiret quand il manque.
	 */
	protected function getParts(Forecast $eForecast): string {

		$h = '<div class="forecast-parts">';
			$h .= '<span class="color-private">'.$this->getPartPrice($eForecast, 'private').'</span>';
			$h .= '<span class="color-pro">'.$this->getPartPrice($eForecast, 'pro').'</span>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le volume de l'objectif de vente, et dessous sa répartition entre les deux canaux. Qui peut écrire la tire dans
	 * le tableau (forecast.js, `PlantForecastSplit`), et la souris lit le volume de chaque canal dans une bulle. La carte du
	 * téléphone n'affiche pas cette cellule.
	 */
	protected function getVolume(Forecast $eForecast, Plant $ePlant, string $url): string {

		if($eForecast['quantity'] === NULL) {
			return $this->getMissing($url);
		}

		$unit = \product\UnitUi::getSingular($eForecast['unit'], short: TRUE);
		[$private, $pro] = self::getVolumes($eForecast);

		$h = '<span class="util-unit font-lg">'.\util\TextUi::number($eForecast['quantity'], 0).' '.$unit.'</span>';

		// Un seul canal a un prix : il prend tout le volume, et la répartition n'a rien à régler
		if($eForecast->hasSinglePrice()) {
			return $h;
		}

		if($eForecast->assertWrite()) {

			$h .= '<div class="forecast-split" data-structure="'.$eForecast['structure']['id'].'" data-id="'.$eForecast['id'].'" data-plant="'.encode($ePlant['name']).'" data-quantity="'.$eForecast['quantity'].'" data-unit="'.encode($unit).'">';
				$h .= \main\ShareRangeUi::get('privatePart', $eForecast['privatePart'], 'bg-private forecast-parts-segment', 'bg-pro forecast-parts-segment', compact: TRUE);
			$h .= '</div>';

		} else {
			$h .= '<div class="forecast-split">'.$this->getPartsBar($eForecast['privatePart']).'</div>';
		}

		$h .= '<div class="util-annotation forecast-split-volumes">';
			$h .= '<span class="color-private">'.\util\TextUi::number($private, 0)."\u{00A0}".$unit.'</span>';
			$h .= '<span class="color-pro">'.\util\TextUi::number($pro, 0)."\u{00A0}".$unit.'</span>';
		$h .= '</div>';

		return $h;

	}

	protected function getPartsBar(int $privatePart): string {

		$h = '<div class="util-progress-marked forecast-parts-bar">';
			$h .= '<div class="util-progress">';
				$h .= '<div class="util-progress-part forecast-parts-segment bg-private" style="width: '.$privatePart.'%"></div>';
				$h .= '<div class="util-progress-part forecast-parts-segment bg-pro" style="width: '.(100 - $privatePart).'%"></div>';
			$h .= '</div>';
			if($privatePart > 0 and $privatePart < 100) {
				$h .= '<i class="util-progress-marker" style="left: '.$privatePart.'%"></i>';
			}
		$h .= '</div>';

		return $h;

	}

	protected function getPartPrice(Forecast $eForecast, string $channel): string {

		$price = $eForecast[$channel.'Price'];

		if($price === NULL) {
			return self::getNone();
		}

		// Le prix pèse comme les ventes, l'unité le suit sans peser, comme le prix unitaire d'une ligne de facture
		// (invoicing/ui/Line.u.php)
		return '<span class="util-unit"><b class="font-lg">'.\util\TextUi::money($price).'</b><span class="util-annotation">'.\product\UnitUi::getBy($eForecast['unit'], short: TRUE).'</span></span>';

	}

	/**
	 * Les volumes de l'objectif de vente aux particuliers et aux professionnels, le premier arrondi à l'unité et le
	 * second son complément, comme forecast.js les recalcule dans le panneau.
	 */
	public static function getVolumes(Forecast $eForecast): array {

		if($eForecast['quantity'] === NULL) {
			return [NULL, NULL];
		}

		$private = (int)round($eForecast['quantity'] * $eForecast['privatePart'] / 100);

		return [$private, $eForecast['quantity'] - $private];

	}

	/**
	 * Une valeur à saisir est marquée d'un tiret, lien vers le panneau qui la saisit et qui dit ce qui manque.
	 */
	protected function getMissing(string $url): string {
		return '<a href="'.$url.'">—</a>';
	}

	/**
	 * La part de l'objectif de vente que les séries couvrent, en volume : un changement de prix ne la bouge pas.
	 * Rien tant que l'objectif est à saisir, « Inconnue » quand aucune série n'a de récolte prévue faute de surface
	 * ou de rendement, et « au moins » quand une partie seulement en a une. Une série clôturée n'attend plus de saisie
	 * et ne compte pas parmi elles : une espèce dont toutes les séries sont clôturées sans rendement affiche 0 %.
	 * L'anneau s'arrête à 100 %.
	 */
	protected function getCultivatedShare(Forecast $eForecast): string {

		if(($eForecast['quantity'] ?? 0) <= 0) {
			return '';
		}

		$cCultivation = $eForecast['cCultivation'];
		$missing = $cCultivation->reduce(fn($eCultivation, $n) => $n + (int)$this->isMissing($eCultivation), 0);

		if($missing > 0 and $missing === $cCultivation->count()) {
			return '<span class="util-annotation">'.s("Inconnue").'</span>';
		}

		$share = (int)round($eForecast['harvestKept'] / $eForecast['quantity'] * 100);
		if($share >= 100) {
			$state = 'success';
		} else if($share >= 50) {
			$state = 'warning';
		} else {
			$state = 'danger';
		}
		$arc = min($share, 100);

		$text = '<span>'.s("{value} %", $share).'</span>';

		if($missing > 0) {
			$text = '<span class="forecast-at-least">'.s("au moins").' </span>'.$text;
		}

		$h = '<div class="forecast-cultivated">';
			$h .= \main\DesignUi::getRing([[$arc, $state], [100 - $arc, 'border']], '1.75rem', TRUE);
			$h .= '<span class="forecast-cultivated-text color-'.$state.'">'.$text.'</span>';
		$h .= '</div>';

		return $h;

	}

	protected function getSales(float $value): string {
		return ($value > 0) ? '<b class="forecast-figure font-xl">'.\util\TextUi::money($value, precision: 0).'</b>' : self::getNone();
	}

	/**
	 * La marque d'une valeur absente du prévisionnel, au tableau comme dans le panneau et dans l'onglet Réalisé
	 * (`ForecastSoldUi`), le tiret cadratin grisé de `\util\TextUi::none()`, comme le volume absent
	 * (`getMissing()`). forecast.js écrit la même.
	 */
	public static function getNone(): string {
		return \util\TextUi::none();
	}

	/**
	 * Les ventes d'un bloc du panneau : le montant, ou le tiret quand rien ne se calcule encore, que forecast.js
	 * remplace en direct. `$taxes` redit sa base à sa suite, chez une structure redevable de la TVA.
	 */
	protected function getPanelSales(float $value, string $taxes): string {

		if($value <= 0) {
			return self::getNone();
		}

		return \util\TextUi::money($value, precision: 0).(($taxes === '') ? '' : ' <span class="util-annotation">'.$taxes.'</span>');

	}

	/**
	 * Le panneau d'une ligne, l'espèce dans une unité de vente (décidé le 2026-12-02) : ses prix et son objectif, qui
	 * se saisit canal par canal ou par son total et sa répartition, puis la carte de l'espèce. Tout s'enregistre en
	 * une fois.
	 */
	public function getPlant(\structure\Structure $eStructure, int $season, Plant $ePlant, Forecast $eForecast): \Panel {

		$write = $eForecast->assertWrite();

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax('/plant/forecast:doUpdatePlant', ['id' => 'forecast-plant-form', 'class' => 'panel-dialog']);

		$h = $form->hidden('structure', $eStructure);
		$h .= $form->hidden('season', $season);
		$h .= $form->hidden('plant', $ePlant);
		$h .= $form->hidden('unit', $eForecast['unit']);

		$h .= '<div class="util-cards util-cards-1 mb-2">';

			$h .= $this->getPlantCard($eStructure, $form, $eForecast, $write);

			$h .= '<div class="util-card">';
				$h .= \main\DesignUi::getTitle('h3', s("Espèce"));
				$h .= $this->getStorage($form, $ePlant);
			$h .= '</div>';

		$h .= '</div>';

		// Au pied du panneau, comme ceux qui envoient un formulaire : calés sur le bord des blocs, et visibles sans
		// descendre jusqu'à la durée de conservation
		$submit = NULL;

		if($write) {

			$save = '<div>'.$form->submit(s("Enregistrer")).'</div>';

			// Au bord droit, la suppression de la ligne, tant qu'aucune série ne la tient au prévisionnel
			// (Forecast::deleteUsed), puis son retrait de la saison (`hidden`), séries ou non
			$remove = '<div>';
				if($eForecast['cCultivation']->empty()) {
					$remove .= '<a data-ajax="/plant/forecast:doDelete" post-structure="'.$eForecast['structure']['id'].'" post-id="'.$eForecast['id'].'" class="btn btn-outline-primary" data-confirm="'.s("Supprimer cette ligne du prévisionnel ?").'">'.s("Supprimer").'</a> ';
				}
				$remove .= '<a '.self::getHideAttributes($eStructure, $season, $eForecast, 'doHide').' class="btn btn-outline-primary">'.s("Retirer de {value}", $season).'</a>';
			$remove .= '</div>';

			$submit = \main\DesignUi::getActionBar($save, $remove);

		}

		$dialogClose = $form->close();

		return new \Panel(
			id: 'panel-forecast-plant',
			title: PlantUi::getVignette($ePlant, '2rem').' '.encode($ePlant['name']),
			documentTitle: encode($ePlant['name']),
			subTitle: self::p('unit')->values[$eForecast['unit']],
			dialogOpen: $dialogOpen,
			dialogClose: $dialogClose,
			body: $h,
			footer: $submit,
			width: \Panel::SHORT
		);

	}

	/**
	 * Les gestes d'une ligne au téléphone, découverts par un glissé de sa carte : la retirer de la saison, et ouvrir
	 * les séries de son espèce quand elle en a.
	 */
	protected function getSwipe(\structure\Structure $eStructure, int $season, Forecast $eForecast): string {

		if($eForecast->assertWrite() === FALSE) {
			return '';
		}

		$h = \main\DesignUi::getListSwipeAction('eye-slash', s("Retirer"), 'primary', self::getHideAttributes($eStructure, $season, $eForecast, 'doHide'));

		if($eForecast['cCultivation']->notEmpty()) {
			$h .= \main\DesignUi::getListSwipeAction('list-ul', s("Séries"), 'secondary', 'href="'.self::urlSeries($eStructure, $season, $eForecast['plant']).'"');
		}

		return $h;

	}

	/**
	 * Le geste qui retire une ligne de la saison (`doHide`) ou l'y remet (`doShow`).
	 */
	protected static function getHideAttributes(\structure\Structure $eStructure, int $season, Forecast $eForecast, string $action): string {
		return 'data-ajax="/plant/forecast:'.$action.'" post-structure="'.$eStructure['id'].'" post-season="'.$season.'" post-plant="'.$eForecast['plant']['id'].'" post-unit="'.$eForecast['unit'].'"';
	}

	/**
	 * Sous le tableau, une phrase par ligne retirée de la saison, que « Remettre » rend au tableau et aux totaux.
	 * L'unité y suit toujours l'espèce : l'autre unité de la même espèce peut être restée au tableau.
	 */
	public function getHidden(\structure\Structure $eStructure, int $season, \Collection $ccForecastHidden): string {

		if($ccForecastHidden->empty()) {
			return '';
		}

		$write = new Forecast(['structure' => $eStructure])->assertWrite();

		$h = '<div class="mt-2">';

			foreach($ccForecastHidden as $cForecastHidden) {

				foreach($cForecastHidden as $eForecast) {
					$h .= '<p class="util-annotation">';
						$h .= s("La ligne {plant} {unit} est retirée de {season}, hors des totaux.", ['plant' => encode($eForecast['plant']['name']), 'unit' => mb_strtolower(self::p('unit')->values[$eForecast['unit']]), 'season' => $season]);
						if($write) {
							$h .= ' <a '.self::getHideAttributes($eStructure, $season, $eForecast, 'doShow').'>'.s("Remettre").'</a>';
						}
					$h .= '</p>';
				}

			}

		$h .= '</div>';

		return $h;

	}

	public static function urlSeries(\structure\Structure $eStructure, int $season, Plant $ePlant): string {
		return '/plant/forecast:series?structure='.$eStructure['id'].'&season='.$season.'&plant='.$ePlant['id'];
	}

	/**
	 * Le panneau des séries d'une espèce : une ligne par série avec sa surface et son objectif de rendement, qui se
	 * complètent sur place (écriture rapide de la série et de la culture), puis sa récolte. Il ne dépend pas du droit
	 * d'écrire le prévisionnel : chaque valeur s'écrit à qui peut écrire la série.
	 */
	public function getSeries(\structure\Structure $eStructure, int $season, Plant $ePlant, \Collection $cForecast, \Collection $cActionMain): \Panel {

		// Les routes de série et de culture chargent la structure par la requête : chaque saisie sur place la poste, avec
		// son origine, pour que la réponse mette aussi à jour l'écran derrière le panneau
		\series\Series::setQuickAttribute('structure', $eStructure['id']);
		\series\Series::setQuickAttribute('origin', 'forecast');

		if($cForecast->contains(fn($eForecast) => $eForecast['cCultivation']->notEmpty()) === FALSE) {
			$h = \main\DesignUi::getEmpty(s("Aucune série"));
		} else {
			$h = $this->getSeriesList($cForecast, $cActionMain);
		}

		$footer = NULL;

		if(new \series\Series(['structure' => $eStructure])->canCreate()) {
			$footer = '<a href="'.self::urlCreateSeries($eStructure, $season, $ePlant).'" data-ajax-class="Ajax.Query" class="btn btn-primary">'.s("Ajouter une série").'</a>';
		}

		return new \Panel(
			id: 'panel-forecast-series',
			title: PlantUi::getVignette($ePlant, '2rem').' '.encode($ePlant['name']),
			documentTitle: encode($ePlant['name']),
			subTitle: p("{value} série", "{value} séries", $cForecast->reduce(fn($eForecast, $n) => $n + $eForecast['cCultivation']->count(), 0)),
			body: $h,
			footer: $footer,
			width: \Panel::SHORT
		);

	}

	/**
	 * Une seule table pour toutes les unités de vente, pour qu'une colonne garde la même place d'une unité à l'autre ;
	 * chaque unité ouvre son groupe par un intertitre quand l'espèce en a plusieurs.
	 */
	protected function getSeriesList(\Collection $cForecast, \Collection $cActionMain): string {

		$multiple = ($cForecast->count() > 1);

		$h = '<table class="tr-even util-table-stack util-list-cards">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Série").'</th>';
					$h .= '<th class="text-end">'.s("Surface").'</th>';
					$h .= '<th class="text-end">'.s("Rendement").'</th>';
					$h .= '<th class="text-end">'.s("Récolte").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($cForecast as $eForecast) {

				$unit = \product\UnitUi::getSingular($eForecast['unit'], short: TRUE);

				$h .= '<tbody>';

					if($multiple) {
						$h .= '<tr class="tr-title"><td colspan="4">'.self::p('unit')->values[$eForecast['unit']].'</td></tr>';
					}

					if($eForecast['cCultivation']->empty()) {
						$h .= '<tr><td colspan="4">'.\main\DesignUi::getEmpty(s("Aucune série")).'</td></tr>';
					}

					foreach($eForecast['cCultivation'] as $eCultivation) {

						$eSeries = $eCultivation['series'];
						$harvest = $eCultivation['harvestKept'];

						$h .= '<tr>';
							$h .= '<td class="util-list-subject">'.\series\SeriesUi::link($eSeries).new \series\CultivationUi()->getClosed($eSeries).' '.\sequence\CropUi::start($eCultivation, $cActionMain).\series\CultivationUi::getPerennialSeason($eSeries).'</td>';
							$h .= '<td class="text-end" data-label="'.s("Surface").'">'.$this->getSeriesArea($eSeries).'</td>';
							$h .= '<td class="text-end" data-label="'.s("Rendement").'">'.$eCultivation->quick('yieldExpected', ($eCultivation['yieldExpected'] === NULL) ?
								self::getQuickAdd($eCultivation, s("Saisir")) :
								s("{value} / m²", $eCultivation->format('yieldExpected', ['short' => TRUE]))
							).'</td>';
							$h .= '<td class="text-end" data-label="'.s("Récolte").'">'.(($harvest > 0) ? \util\TextUi::number($harvest, 0).' '.$unit : self::getNone()).'</td>';
						$h .= '</tr>';

					}

				$h .= '</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * La surface de la série : celle de ses emplacements quand elle en a, sinon son objectif, qui se saisit sur place,
	 * en mètres linéaires pour une série en planches.
	 */
	protected function getSeriesArea(\series\Series $eSeries): string {

		if($eSeries['area'] !== NULL) {
			return s("{value} m²", \util\TextUi::number($eSeries['area'], 0));
		}

		if($eSeries['use'] === \series\Series::BED) {
			return $eSeries->quick('lengthTarget', ($eSeries['lengthTarget'] === NULL) ? self::getQuickAdd($eSeries, s("Longueur")) : s("{value}\u{00A0}mL", $eSeries['lengthTarget']));
		}

		return $eSeries->quick('areaTarget', ($eSeries['areaTarget'] === NULL) ? self::getQuickAdd($eSeries, s("Surface")) : s("{value} m²", \util\TextUi::number($eSeries['areaTarget'], 0)));

	}

	/**
	 * La largeur d'un champ util-inplace-field-fit sous Firefox, qui n'a pas field-sizing : celle de sa valeur, que
	 * forecast.js tient à jour à la frappe.
	 */
	protected static function getFieldSize(int|float|string|null $value): int {
		return max(1, mb_strlen((string)$value));
	}

	/**
	 * L'invitation à saisir une valeur vide sur place ; sans droit d'écriture, le « + » serait un bouton mort et la
	 * valeur vide se lit en tiret.
	 */
	protected static function getQuickAdd(\Element $e, string $label): string {

		if($e->assertUpdate() === FALSE) {
			return self::getNone();
		}

		return '<span class="btn btn-sm btn-outline-primary">'.\Asset::icon('plus-lg').' '.$label.'</span>';

	}

	public static function urlCreateSeries(\structure\Structure $eStructure, int $season, Plant $ePlant): string {
		return '/series/series:createFromPlant?structure='.$eStructure['id'].'&season='.$season.'&plant='.$ePlant['id'];
	}

	/**
	 * Les deux blocs d'une unité de vente : le prix moyen de chaque canal en tête, puis l'objectif de vente, son volume,
	 * ses ventes et sa répartition (décidé le 2026-12-01). Une enveloppe les tient ensemble pour forecast.js, qui
	 * recalcule l'un quand l'autre change.
	 *
	 * Le panneau d'une ligne et l'ajout d'une ligne les partagent. Une prévision sans `id` est celle de l'ajout : ses
	 * champs portent le nom de leur propriété, que `doCreate` construit, et non celui que `buildIndex()` lit par ligne.
	 * L'unité s'y choisit après coup, d'où chaque unité écrite dans un `data-ref` que `Forecast.changeUnit()` réécrit.
	 *
	 * Le formulaire d'une série en reprend les prix sous chaque production (`\series\SeriesUi::getForecast()`), ses
	 * champs suffixés par l'index de la production (`$index`), comme ceux de la culture. Ni l'objectif de vente ni les
	 * ventes qui en découlent ne s'y montrent (décidé le 2026-12-05) : ils se règlent au prévisionnel financier.
	 */
	public function getPlantCard(\structure\Structure $eStructure, \util\FormUi $form, Forecast $eForecast, bool $write, ?int $index = NULL): string {

		$id = $eForecast['id'];
		$series = ($index !== NULL);

		if($series) {
			$name = fn(string $property) => $property.'['.$index.']';
			$key = 'series-'.$index.'-'.$eForecast['unit'];
		} else {
			$name = fn(string $property) => ($id === NULL) ? $property : $property.'['.$id.']';
			$key = $id ?? 'new';
		}

		// Une carte dans le panneau ; dans la rubrique « Prix de vente » de la série, un groupe sous son libellé, qui ne
		// répète pas la légende de la rubrique. Le libellé vise plusieurs champs, d'où `for` à FALSE, et chaque champ
		// marque lui-même son erreur : le groupe ne reprend pas le `data-wrapper` du dernier champ rendu
		$block = fn(string $title, string $content) => $series ?
			$form->group($title, $content, ['for' => FALSE, 'data-wrapper' => '']) :
			'<div class="util-card">'.\main\DesignUi::getTitle('h3', $title).$content.'</div>';
		$unit = \product\UnitUi::getSingular($eForecast['unit'], short: TRUE);
		$unitRef = '<span data-ref="forecast-unit">'.encode($unit).'</span>';
		// Sans le droit d'écrire, chaque valeur s'affiche en texte, à la place du champ qui la saisirait
		$field = fn(string $input, ?float $value, string $suffix) => $write ?
			$input :
			(($value === NULL) ? '—' : \util\TextUi::number($value, ($suffix === $unit) ? 0 : 2).' '.$suffix);

		[$private, $pro] = self::getVolumes($eForecast);
		$channels = [
			'private' => [s("Particuliers"), $private],
			'pro' => [s("Professionnels"), $pro]
		];

		$round = s("Les parts sont enregistrées en pour cent entiers, soit {private} aux particuliers et {pro} aux professionnels, pour {sales}.", ['private' => '{private}', 'pro' => '{pro}', 'sales' => '{sales}']);

		// Les ventes du panneau sont hors taxes chez une structure redevable, comme celles du tableau : forecast.js retire
		// du prix aux particuliers le taux que `ForecastLib` a posé sur la prévision, et redit la base à côté du montant
		$taxes = self::getTaxes($eStructure, 'sales');

		// La série ne montre que les prix, que rien ne recompte (forecast.js)
		$h = $series ?
			'<div class="forecast-channels forecast-channels-prices">' :
			'<div class="forecast-channels" data-unit="'.encode($unit).'" data-round="'.encode($round).'" data-vat-rate="'.$eForecast['privateVatRate'].'" data-taxes="'.encode($taxes).'" oninput="PlantForecastPanel.change(this, event.target)">';

			$prices = '<div class="forecast-prices">';

				foreach($channels as $channel => [$label]) {

					$price = $eForecast[$channel.'Price'];

					// Le prix dans un champ de formulaire encadré, que les volumes sans cadre n'imitent pas (décidé le
					// 2026-12-01). Un champ texte, pour la virgule que `\Filter::normalize()` accepte
					$value = ($price === NULL) ? NULL : number_format($price, 2, ',', '');
					$fieldId = 'forecast-price-'.$channel.'-'.$key;

					$prices .= '<div class="forecast-price">';
						$prices .= '<label for="'.$fieldId.'" class="forecast-field-label color-'.$channel.'">'.$label.'</label>';
						$prices .= $field($form->inputGroup(
							$form->text($name($channel.'Price'), $value, ['id' => $fieldId, 'inputmode' => 'decimal', 'data-price' => $channel]).
							$form->unit(self::getPriceUnit($eStructure, $channel, $unitRef)),
							// Un prix refusé se marque sur son champ, et ouvre la rubrique repliée qui le porte (form.js)
							['data-wrapper' => $name($channel.'Price')]
						), $price, self::getPriceUnit($eStructure, $channel, $unit));
						if($series === FALSE) {
							$prices .= '<b class="forecast-figure" data-sales="'.$channel.'">'.$this->getPanelSales($this->getChannelSales($eForecast, $channel), $taxes).'</b>';
						}
					$prices .= '</div>';

				}

			$prices .= '</div>';

			$h .= $block(s("Prix moyen"), $prices);

			if($series === FALSE) {

				$volume = '<div class="forecast-volume">';

					$volume .= '<div class="forecast-volume-total">';
						$volume .= '<div class="forecast-volume-quantity">';
							$volume .= '<label for="forecast-quantity-'.$key.'" class="forecast-field-label">'.s("Volume").'</label>';
							$volume .= $field($form->inputGroup(
								$form->number($name('quantity'), $eForecast['quantity'], ['id' => 'forecast-quantity-'.$key, 'min' => 0, 'step' => 1, 'data-total' => 1]).
								$form->unit($unitRef)
							), $eForecast['quantity'], $unit);
						$volume .= '</div>';
						$volume .= '<b class="forecast-figure" data-sum>'.$this->getPanelSales($eForecast['salesForecast'], $taxes).'</b>';
					$volume .= '</div>';

					// Un seul canal a un prix : la répartition ne compte pas, forecast.js la remontre dès que les deux en ont un
					$single = $eForecast->hasSinglePrice() ? ' hide' : '';

					$volume .= '<div class="forecast-volume-sides'.$single.'">';
						// Le volume de chaque canal en champ sans cadre, dans la phrase qui le nomme ; seul le nom du canal en
						// prend la couleur (décidé le 2026-12-01). Sans volume, comme à l'ajout, un 0 en attente précède
						// l'unité
						foreach($channels as $channel => [$label, $channelVolume]) {
							$volume .= '<label class="forecast-volume-side color-'.$channel.'">';
								$volume .= $label.' ';
								$volume .= '<span class="forecast-volume-value">'.($write ?
									$form->text(NULL, $channelVolume, ['class' => 'util-inplace-field util-inplace-field-inline util-inplace-field-fit', 'inputmode' => 'numeric', 'size' => self::getFieldSize($channelVolume), 'placeholder' => '0', 'data-channel' => $channel, 'data-label' => $label]).' '.$unitRef :
									$field('', $channelVolume, $unit)
								).'</span>';
							$volume .= '</label>';
						}
					$volume .= '</div>';

					$volume .= '<div class="forecast-volume-range'.$single.'">'.($write ? \main\ShareRangeUi::get($name('privatePart'), $eForecast['privatePart'], 'bg-private forecast-parts-segment', 'bg-pro forecast-parts-segment', percents: ['color-private', 'color-pro']) : $this->getPartsBar($eForecast['privatePart'])).'</div>';

					$volume .= \util\FormUi::info('', 'forecast-channels-round');

				$volume .= '</div>';

				$h .= $block(self::getGoalIcon('forecast-icon-title').' '.s("Objectif de vente"), $volume);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les ventes d'un canal, calculées comme celles de toute la prévision (`Forecast::getSales()`) : sur la part en pour
	 * cent et non sur le volume arrondi du canal, pour que les deux canaux fassent la somme que le tableau affiche, et
	 * hors taxes comme elle.
	 */
	protected function getChannelSales(Forecast $eForecast, string $channel): float {

		if($eForecast['quantity'] === NULL or $eForecast[$channel.'Price'] === NULL) {
			return 0.0;
		}

		$sales = $eForecast['quantity'] * $eForecast->getSalesPart($channel) / 100 * $eForecast[$channel.'Price'];

		return ($channel === 'private') ? $sales / (1 + $eForecast['privateVatRate'] / 100) : $sales;

	}

	protected function getStorage(\util\FormUi $form, Plant $ePlant): string {

		$default = $ePlant['storageDefault'];

		$info = ($default > 0) ?
			p("Laissée vide, la durée retenue est {value} semaine, la valeur habituelle pour cette espèce.", "Laissée vide, la durée retenue est {value} semaines, la valeur habituelle pour cette espèce.", $default) :
			s("Laissée vide, la durée retenue est 0 semaine, sans conservation après récolte.");

		if($ePlant->canUpdate()) {
			$field = $form->dynamicField($ePlant, 'storage');
		} else {
			$weeks = $ePlant['storage'] ?? $default;
			$field = ($weeks > 0) ? p("{value} semaine", "{value} semaines", $weeks) : '';
		}

		return $form->group(PlantUi::p('storage')->label, $field.\util\FormUi::info($info));

	}

	/**
	 * Le menu de la tête de page, qui télécharge le tableau de la saison. Le PDF est un document de travail, sous le droit
	 * de la page ; le tableur et le CSV sont des fichiers de données, réservés à qui administre la structure
	 * (`plant/page/csv.p.php`).
	 */
	public static function getDownload(\structure\Structure $eStructure, int $season): string {

		$pdf = 'href="'.PdfUi::urlForecast($eStructure, $season).'" data-ajax-download data-waiter="'.s("Création en cours").'" data-waiter-timeout="8"';

		// Sans droit sur les fichiers de données, le PDF reste seul : un bouton direct plutôt qu'un menu d'un seul choix
		if($eStructure->canManage() === FALSE) {
			return '<a '.$pdf.' class="btn btn-outline-secondary">'.\main\DesignUi::getGestureLabel('file-pdf', s("PDF")).'</a>';
		}

		$h = '<a class="btn btn-outline-secondary dropdown-toggle" data-dropdown="bottom-end">'.\main\DesignUi::getGestureLabel('download', s("Télécharger")).'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<a '.$pdf.' class="dropdown-item">'.\Asset::icon('file-pdf').' '.s("PDF").'</a>';
			$h .= '<a href="/plant/csv:exportForecastXlsx?structure='.$eStructure['id'].'&season='.$season.'" class="dropdown-item" data-ajax-download>'.\Asset::icon('file-spreadsheet').' '.s("Tableur").'</a>';
			$h .= '<a href="/plant/csv:exportForecast?structure='.$eStructure['id'].'&season='.$season.'" class="dropdown-item" data-ajax-download>'.\Asset::icon('filetype-csv').' '.s("CSV").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'ajout d'une ligne, sur le modèle du panneau d'une ligne (décidé le 2026-12-03) : l'espèce et l'unité de vente,
	 * que l'ajout seul choisit, puis les mêmes blocs du prix moyen et de l'objectif de vente (`getPlantCard()`), avec
	 * leurs recalculs. La prévision vient vide de la page, aux valeurs que la base poserait.
	 */
	public function create(Forecast $eForecast): \Panel {

		$form = new \util\FormUi();

		// Les unités au singulier, que `Forecast.changeUnit()` reporte dans les blocs quand une autre unité est cochée
		$attributes = [
			'id' => 'forecast-create-form',
			'class' => 'panel-dialog',
			'data-kg' => \product\UnitUi::getSingular(Forecast::KG, short: TRUE),
			'data-bunch' => \product\UnitUi::getSingular(Forecast::BUNCH, short: TRUE),
			'data-unit' => \product\UnitUi::getSingular(Forecast::UNIT, short: TRUE)
		];

		$dialogOpen = $form->openAjax('/plant/forecast:doCreate', $attributes);

		$h = $form->hidden('structure', $eForecast['structure']);
		$h .= $form->hidden('season', $eForecast['season']);

		$h .= '<div class="util-cards util-cards-1 mb-2">';

			$h .= '<div class="util-card">';
				$h .= $form->dynamicGroups($eForecast, ['plant*', 'unit*']);
			$h .= '</div>';

			$h .= $this->getPlantCard($eForecast['structure'], $form, $eForecast, TRUE);

		$h .= '</div>';

		$submit = \main\DesignUi::getActionBar('<div>'.$form->submit(s("Ajouter")).'</div>');

		$dialogClose = $form->close();

		return new \Panel(
			id: 'panel-forecast-create',
			title: s("Ajouter une ligne au prévisionnel"),
			dialogOpen: $dialogOpen,
			dialogClose: $dialogClose,
			body: $h,
			footer: $submit,
			width: \Panel::SHORT
		);

	}

	/**
	 * Describe properties
	 */
	public static function p(string $property): \PropertyDescriber {

		$d = Forecast::model()->describer($property, [
			'quantity' => s("Objectif de volume"),
			'privatePrice' => s("Prix moyen pour les particuliers"),
			'proPrice' => s("Prix moyen pour les professionnels"),
			'plant' => s("Espèce"),
			'unit' => s("Unité de vente"),
		]);

		switch($property) {

			case 'plant' :
				$d->autocompleteBody = function(\util\FormUi $form, Forecast $e) {
					$e->expects(['structure']);
					return [
						'structure' => $e['structure']['id']
					];
				};
				new \plant\PlantUi()->query($d);
				break;

			case 'unit' :
				$d->values = [
					Forecast::UNIT => s("À la pièce"),
					Forecast::BUNCH => s("À la botte"),
					Forecast::KG => s("Au kg")
				];
				$d->attributes += [
					'callbackRadioAttributes' => function() {
						return ['oninput' => 'Forecast.changeUnit(this, "forecast-unit")'];
					}
				];
				break;

		}

		return $d;

	}

}
?>
