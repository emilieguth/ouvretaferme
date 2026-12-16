<?php
namespace planning;

/**
 * L'écran Récoltes saisi par espèce (`HarvestPlantLib`), sur la grille de l'écran par série (`HarvestWeekUi`) : la
 * même tête, les colonnes Ventes et Stock, les sept jours en plis, la semaine et la précédente (décidé le 2026-12-08). Une
 * espèce tient un rang, ses unités (`HarvestPlantLib`, une ligne par espèce et par unité) l'une sous l'autre dans chaque
 * case. Le « + » du jour ouvert ouvre le pavé (`HarvestKeypadUi`), la saisie se répartit entre les séries qui
 * reçoivent ; les quantités d'un jour ouvrent ses récoltes (`getDaySheet()`) ; le total de la semaine déplie les
 * séries, chacune son cadenas et son « + ».
 */
class HarvestPlantUi extends HarvestWeekUi {

	/**
	 * `data-entry`, `data-sales` et `data-time` disent à `harvestWeek.v.php` la forme des lignes à l'écran, comme pour
	 * l'écran par série : une réponse d'une autre forme recharge la liste (`PlanningHarvest.align()`). `data-open` porte le jour
	 * ouvert sur lequel les lignes se sont calculées : ouvrir un autre pli recharge la liste sur lui
	 * (`PlanningHarvestPlant.follow()`).
	 */
	public function getList(\structure\Structure $eStructure, string $week, array $days, array $rows, \structure\Member $eMember, bool $canHarvest, bool $canCreate, bool $canSales, bool $sales, ?array $sold = NULL): string {

		$uiTab = new TabUi();

		$date = array_find_key($days, fn($day) => $day['open']);

		$h = '<div id="planning-harvest-list" data-structure="'.$eStructure['id'].'" data-week="'.$week.'" data-quick="1" data-entry="'.\structure\Member::PLANT.'" data-sales="'.($sales ? 1 : 0).'" data-time="'.($this->time ? 1 : 0).'" data-open="'.($date ?? '').'">';

			$h .= $uiTab->get($eStructure, $week, 'recoltes', $eMember);

			$h .= $this->getTools($eStructure, $eMember, $canHarvest, $canCreate, $canSales, $this->getCreateButton($eStructure, $week));

			if($rows === []) {

				$h .= \main\DesignUi::getBlockEmpty(
					s("Aucune culture en récolte cette semaine"),
					buttons: $canCreate ? $this->getEmptyButton($eStructure, $week) : ''
				);

				$h .= $this->getSold($eStructure, $week, $eMember, $sold, $canCreate, \structure\Member::PLANT, empty: TRUE);

			} else {
				$h .= $this->getPlantGrid($eStructure, $week, $days, $rows, $eMember, $canHarvest, $sales);
				$h .= $this->getSold($eStructure, $week, $eMember, $sold, $canCreate, \structure\Member::PLANT);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les lignes de chaque espèce, dans l'ordre de `HarvestPlantLib::get()`.
	 */
	public static function groupByPlant(array $rows): array {

		$plants = [];

		foreach($rows as $key => $row) {
			$plants[$row['ePlant']['id']][$key] = $row;
		}

		return $plants;

	}

	/**
	 * La grille de l'écran par série (`HarvestWeekUi::getGrid()`), une espèce par rang : la même tête, les mêmes plis et
	 * les mêmes colonnes, pour que les deux écrans se lisent pareil (décidé le 2026-12-08).
	 */
	protected function getPlantGrid(\structure\Structure $eStructure, string $week, array $days, array $rows, \structure\Member $eMember, bool $canHarvest, bool $sales): string {

		$h = $this->getGridStart($days, $sales, $eMember);

				$h .= $this->getHead($eStructure, $week, $days, $eMember, $sales, s("Espèce"));

				foreach(self::groupByPlant($rows) as $rowsPlant) {
					$h .= $this->getPlant($eStructure, $week, $days, $rowsPlant, $canHarvest, $sales);
				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected static function getDayLabel(array $days, string $date): string {
		return \util\DateUi::getDayName($days[$date]['day']).' '.$days[$date]['number'];
	}

	/**
	 * Une espèce : son rang, que la réponse d'une saisie remplace, ses unités l'une sous l'autre dans chaque case. Chaque
	 * jour passé dit ses quantités, sur sa bande repliée comme dans son panneau, où elles ouvrent les récoltes du jour
	 * (`harvestWeek:day`) ; le jour ouvert, celui sur lequel les lignes se sont calculées, porte en plus le temps et le
	 * « + ». Le détail de ses séries suit en sous-rangs (`getPlantDetail()`), repliés. Une espèce sans série qui reçoit
	 * est hors série : sa saisie part hors série, et « Associer » la rattache à une série depuis la feuille du jour
	 * (`getDaySheet()`, décidé le 2026-12-08). Comme une ligne de l'écran par série, seul son « + » ouvre le pavé, au
	 * clic comme à Entrée.
	 */
	public function getPlant(\structure\Structure $eStructure, string $week, array $days, array $rowsPlant, bool $canHarvest, bool $sales): string {

		$rowFirst = $rowsPlant[array_key_first($rowsPlant)];
		$ePlant = $rowFirst['ePlant'];
		$date = $rowFirst['date'];
		$detail = array_any($rowsPlant, fn($row) => self::hasDetail($row));

		// Les ventes et le stock de chaque unité de l'espèce, que la ligne du nom et les colonnes disent tous deux
		$sold = array_merge(...array_map(fn($row) => array_values($row['sales']['sold']), array_values($rowsPlant)));
		$stock = array_merge(...array_map(fn($row) => array_values($row['sales']['stock']), array_values($rowsPlant)));

		$h = '<div class="util-table-row planning-harvest-plant" id="planning-harvest-plant-'.$ePlant['id'].'" data-plant="'.$ePlant['id'].'">';

			// La cellule du nom entière déplie le détail, à toutes les largeurs (retour 84) : une tête de pli sans marge, dont
			// le chevron suit le nom et tourne avec le rang (`PlanningHarvestPlant.setDetail()`)
			if($detail) {
				$h .= '<a class="util-fold-head mb-0 planning-harvest-crop" data-planning-harvest-detail="'.$ePlant['id'].'">';
			} else {
				$h .= '<div class="planning-harvest-crop">';
			}
				$h .= '<span data-keypad-vignette-source>'.\plant\PlantUi::getVignette($ePlant, '2rem').'</span>';
				$h .= '<div>';
					$h .= '<div class="planning-harvest-crop-line">';
						$h .= '<b class="planning-harvest-section-name">'.encode($ePlant['name']).'</b>';
						if($detail) {
							$h .= \main\DesignUi::getFoldChevron('util-fold-chevron-deep');
						}
					$h .= '</div>';
					if($sales) {
						$h .= $this->getPlantSalesLine($sold, $stock);
					}
				$h .= '</div>';
			$h .= $detail ? '</a>' : '</div>';

			if($sales) {
				$h .= $this->getPlantSalesCells($sold, $stock);
			}

			foreach($days as $dateDay => $day) {

				$quantities = [];

				foreach($rowsPlant as $row) {
					if(isset($row['days'][$dateDay])) {
						$quantities[$row['unit']] = $row['days'][$dateDay];
					}
				}

				$h .= '<div class="'.$this->getDayClass($dateDay, $day).'">';
					$h .= '<div class="util-bellows-band">'.$this->getMark($quantities).'</div>';
					$h .= '<div class="util-bellows-panel planning-harvest-day-panel">'.$this->getPlantDay($eStructure, $week, $days, $ePlant, $dateDay, $rowsPlant, $canHarvest).'</div>';
				$h .= '</div>';

			}

			$h .= '<div class="text-end planning-harvest-total hide-xs-down">'.$this->getPlantWeek($rowsPlant).'</div>';
			$h .= '<div class="text-end planning-harvest-previous hide-lg-down">'.$this->getPlantPrevious($rowsPlant).'</div>';

			if($detail) {
				$h .= $this->getPlantDetail($eStructure, $week, $days, $ePlant, $rowsPlant, $canHarvest, $sales);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le panneau d'un jour d'une espèce : ses quantités, une unité par ligne, en gras, qui ouvrent les récoltes de ce jour
	 * (`harvestWeek:day`, sur `open`), d'où chacune se reprend. Le jour ouvert y ajoute son temps et le « + », qui ouvre le
	 * pavé ; la saisie se répartit entre les séries qui reçoivent ce jour-là. Un jour à venir n'a rien.
	 */
	protected function getPlantDay(\structure\Structure $eStructure, string $week, array $days, \plant\Plant $ePlant, string $date, array $rowsPlant, bool $canHarvest): string {

		if($days[$date]['future']) {
			return '';
		}

		$rowFirst = $rowsPlant[array_key_first($rowsPlant)];

		$values = '';

		foreach($rowsPlant as $row) {

			$quantity = $row['days'][$date] ?? 0.0;

			if($quantity !== 0.0) {
				$values .= '<div>'.self::getFigure($quantity, $row['unit'], TRUE).'</div>';
			}

		}

		if($values !== '') {
			$values = ($canHarvest === FALSE) ?
				'<div class="planning-harvest-stack">'.$values.'</div>' :
				'<a class="util-quick planning-harvest-stack" data-ajax="'.encode('/planning/harvestWeek:day?id='.$eStructure['id'].'&week='.$week.'&open='.$date.'&plant='.$ePlant['id']).'" data-ajax-method="get" data-ajax-class="Ajax.Query">'.$values.'</a>';
		}

		if($canHarvest === FALSE or $date !== $rowFirst['date']) {
			return $this->getQuantitiesWithAdd($values, '', $date);
		}

		$add = $this->getPlantOpener($eStructure, $week, $days, $ePlant, $date, self::getPlantUnits($rowsPlant));

		return $this->getQuantitiesWithAdd($values, $add, $date, $this->getDayMinutes($rowFirst['time']));

	}

	/**
	 * Le total de la semaine, une unité par ligne.
	 */
	protected function getPlantWeek(array $rowsPlant): string {

		$values = '';

		foreach($rowsPlant as $row) {
			if($row['week'] > 0.0) {
				$values .= '<div>'.self::getFigure($row['week'], $row['unit']).'</div>';
			}
		}

		return ($values === '') ? '' : self::getTotal('<div class="planning-harvest-stack">'.$values.'</div>');

	}

	/**
	 * La semaine précédente, une unité par ligne, comme la quantité d'un jour passé.
	 */
	protected function getPlantPrevious(array $rowsPlant): string {

		$h = '';

		foreach($rowsPlant as $row) {
			if($row['weekPrevious'] > 0.0) {
				$h .= '<div>'.self::getFigure($row['weekPrevious'], $row['unit']).'</div>';
			}
		}

		return $h;

	}

	/**
	 * Le « + » d'une espèce au jour `$date`, celui de son rang et celui d'une espèce vendue du bloc du bas
	 * (`harvestWeek:opener`), qui ouvre le pavé dans les unités `$units` ; la saisie se répartit entre les séries qui
	 * reçoivent, ou part hors série.
	 */
	public function getPlantOpener(\structure\Structure $eStructure, string $week, array $days, \plant\Plant $ePlant, string $date, array $units): string {

		return HarvestKeypadUi::getOpener(
			$ePlant['name'],
			self::getDayLabel($days, $date),
			$units,
			'/planning/harvestWeek:doHarvestSpecies',
			[
				'id' => $eStructure['id'],
				'week' => $week,
				'open' => $date,
				'date' => $date,
				'plant' => $ePlant['id'],
			],
			'planning-harvest-button',
			detail: HarvestWeekUi::urlOpenOutside($eStructure, $week, $ePlant, $date, 'add', species: TRUE),
			time: $this->time,
			ePlantCrate: $ePlant
		);

	}

	/**
	 * Les unités que le bouton de l'unité du pavé d'une espèce parcourt, toutes, comme à l'écran par série : la saisie se
	 * partage entre les séries qui reçoivent dans l'unité choisie, ou entre toutes celles qui reçoivent quand aucune n'a
	 * cette unité (`HarvestPlantLib::prepareOtherUnits()`). Le pavé s'ouvre sur l'unité de la plupart des séries qui
	 * reçoivent, et à égalité sur celle de la culture créée la première (décidé le 2026-12-08).
	 */
	protected static function getPlantUnits(array $rowsPlant): array {

		// Les séries d'une ligne qui récoltent dans son unité, et non celles qu'une autre unité lui prête
		$own = [];

		foreach($rowsPlant as $row) {

			$cultivations = array_values(array_filter(array_keys($row['receiving']), fn($cultivation) => $row['cCultivation'][$cultivation]['harvestUnitWeek'] === $row['unit']));

			if($cultivations !== []) {
				$own[$row['unit']] = $cultivations;
			}

		}

		if($own === []) {
			return HarvestKeypadUi::getUnits(array_column($rowsPlant, 'unit'));
		}

		uksort($own, fn($unit1, $unit2) => [count($own[$unit2]), min($own[$unit1])] <=> [count($own[$unit1]), min($own[$unit2])]);

		return HarvestKeypadUi::getUnits(array_keys($own));

	}

	protected static function getTotal(string $values): string {
		return '<span class="planning-harvest-total">'.$values.'</span>';
	}

	/**
	 * Une quantité et son unité comme le Prévisionnel : le nombre à l'encre, l'unité en annotation ; le récolté d'un jour
	 * et les ventes à venir en gras. L'unité d'une vente est celle du produit (`\product\Unit`).
	 */
	public static function getFigure(float $quantity, string|\product\Unit $unit, bool $bold = FALSE): string {

		$number = fn($value) => $bold ? '<b>'.$value.'</b>' : $value;
		$figure = fn($value, $unitName) => '<span class="util-unit">'.$number($value).\util\TextUi::nonBreaking(' ').'<span class="util-annotation">'.$unitName.'</span></span>';

		// `UnitUi::getValue()` ne passe par son `callback` que pour une unité de récolte, écrite en chaîne : celle d'un
		// produit se met en forme ici, pour que le chiffre d'une vente pèse comme celui d'une récolte
		if($unit instanceof \product\Unit) {
			$value = \product\UnitUi::getValue(round($quantity, 2), NULL);
			return $unit->empty() ? $number($value) : $figure($value, encode($unit['short']));
		}

		// Sans `noWrap`, qui rendrait insécables les espaces des balises : seul l'espace entre le nombre et l'unité l'est
		return \product\UnitUi::getValue(round($quantity, 2), $unit, short: TRUE, noWrap: FALSE, callback: $figure);

	}

	/**
	 * Les ventes à venir et le stock d'une espèce, dans leurs colonnes, une valeur par unité. Sous 768, elles n'ont pas
	 * de colonne et passent sous le nom (`getPlantSalesLine()`), comme le stock au-dessus quand le tableau est trop étroit
	 * pour sa colonne.
	 */
	protected function getPlantSalesCells(array $sold, array $stock): string {

		$h = '<div class="planning-harvest-sales text-end">';
			foreach($sold as $entry) {
				$h .= '<div>'.$this->getPlantSalesValue($entry, TRUE).'</div>';
			}
			if($sold === []) {
				$h .= \util\TextUi::none();
			}
		$h .= '</div>';

		$h .= '<div class="planning-harvest-stock text-end hide-sm-down">';
			foreach($stock as $entry) {
				$h .= '<div>'.$this->getPlantSalesValue($entry).'</div>';
			}
			if($stock === []) {
				$h .= \util\TextUi::none();
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Sous 768, les ventes et le stock n'ont pas de colonne : ils passent sous le nom de l'espèce, une ligne chacun, comme
	 * sous l'intertitre de l'écran par série, avec les mêmes libellés et les mêmes chiffres, la vente en gras. Au-dessus,
	 * le stock y passe seul quand le tableau est trop étroit pour sa colonne, comme à l'écran par série.
	 */
	protected function getPlantSalesLine(array $sold, array $stock): string {

		$h = '';

		// Une ligne chacun, que la grille éteint comme sa colonne quand le membre ne l'allume pas (décidé le 2026-12-08)
		if($sold !== []) {
			$h .= '<div class="planning-harvest-line-sold">'.$this->getSalesLabel($sold).'<div class="planning-harvest-line-figures">'.implode('', array_map(fn($entry) => '<div>'.$this->getPlantSalesFigure($entry, TRUE).'</div>', $sold)).'</div></div>';
		}

		if($stock !== []) {
			$h .= '<div class="planning-harvest-line-stock">'.$this->getStockLabel($stock).'<div class="planning-harvest-line-figures">'.implode('', array_map(fn($entry) => '<div>'.$this->getPlantSalesFigure($entry).'</div>', $stock)).'</div></div>';
		}

		// Second rendu des colonnes Ventes et Stock, sous le nom : une colonne de la grille ne passe pas sous une autre
		// cellule du rang sans le décaler. La feuille le retire au-dessus de 768, sauf le stock dans un tableau trop étroit
		// pour sa colonne
		return ($h === '') ? '' : '<div class="planning-harvest-plant-lines">'.$h.'</div>';

	}

	/**
	 * Une quantité vendue ou en stock, dans l'unité de la ligne quand elle y est convertie.
	 */
	protected function getPlantSalesFigure(array $entry, bool $bold = FALSE): string {

		if(isset($entry['converted'])) {
			return self::getFigure($entry['converted'], $entry['unitRow'], $bold);
		}

		return self::getFigure($entry['value'], $entry['unit'], $bold);

	}

	/**
	 * Une quantité vendue ou en stock. Convertie dans l'unité de la ligne, elle s'écrit dans celle-ci, avec la quantité
	 * d'origine dessous. Une vente à venir se met en valeur (`$bold`, décidé le 2026-12-08).
	 */
	protected function getPlantSalesValue(array $entry, bool $bold = FALSE): string {

		if(isset($entry['converted']) === FALSE) {
			return $this->getPlantSalesFigure($entry, $bold);
		}

		return $this->getPlantSalesFigure($entry, $bold).'<div class="util-annotation">'.\product\UnitUi::getValue($entry['value'], $entry['unit'], short: TRUE).'</div>';

	}

	protected static function hasDetail(array $row): bool {
		return (count($row['receiving']) > 1 and $row['week'] > 0.0);
	}

	/**
	 * Le détail d'une espèce, replié sous elle dans son rang, comme les parts d'une culture à l'écran par série : une
	 * sous-ligne par série qui reçoit, pour chaque unité qui en a plusieurs récoltées, aux sept jours et à la semaine. Le
	 * jour ouvert y porte la part de la série, son temps et son « + », qui ouvre le même pavé que celui de l'espèce et
	 * n'écrit que sur elle (`harvestWeek:doHarvestSeries`). Le jour suit la règle (cadenas fermés) ou a été réglé à la
	 * main (cadenas ouverts, sur chaque série), et un cadenas ouvert le rend à la règle (`harvestWeek:doHarvestRelease`).
	 */
	protected function getPlantDetail(\structure\Structure $eStructure, string $week, array $days, \plant\Plant $ePlant, array $rowsPlant, bool $canHarvest, bool $sales): string {

		$h = '';

		foreach($rowsPlant as $row) {

			if(self::hasDetail($row) === FALSE) {
				continue;
			}

			$date = $row['date'];
			$unit = $row['unit'];

			foreach($row['receiving'] as $cultivation => $weight) {

				$eCultivation = $row['cCultivation'][$cultivation];
				$share = $row['shares'][$cultivation];
				// Le cadenas dit l'état du jour : une part réglée écarte aussi de la répartition du total des séries
				// qu'on n'a pas touchées, et une part réglée peut retomber sur elle
				$hand = ($row['set'] and $row['total'] > 0.0);

				$quantityWeek = 0.0;

				foreach($eCultivation['harvestedDays'] as $quantities) {
					$quantityWeek += $quantities[$unit] ?? 0.0;
				}

				$h .= '<div class="planning-harvest-row-sub">';

					$h .= '<div class="planning-harvest-crop">';
						$h .= '<div class="planning-harvest-crop-line">'.$this->getName($eCultivation).'</div>';
					$h .= '</div>';

					if($sales) {
						$h .= $this->getSalesCellsBlank();
					}

					foreach($days as $dateDay => $day) {

						$quantity = $eCultivation['harvestedDays'][$dateDay][$unit] ?? 0.0;

						$h .= '<div class="'.$this->getDayClass($dateDay, $day).'">';
							$h .= '<div class="util-bellows-band">'.$this->getMark(($quantity === 0.0) ? [] : [$unit => $quantity]).'</div>';
							$h .= '<div class="util-bellows-panel planning-harvest-day-panel">';
								if($day['future'] === FALSE) {
									if($dateDay === $date) {
										$h .= $this->getPlantSeriesDay($eStructure, $week, $days, $ePlant, $row, $cultivation, $share, $hand, $canHarvest);
									} else if($quantity !== 0.0) {
										$h .= self::getFigure($quantity, $unit);
									}
								}
							$h .= '</div>';
						$h .= '</div>';

					}

					$h .= '<div class="text-end planning-harvest-total hide-xs-down">';
						if($quantityWeek > 0.0) {
							$h .= self::getTotal(self::getFigure($quantityWeek, $unit));
						}
					$h .= '</div>';

					$previous = $eCultivation['harvestedWeekPrevious'][$unit] ?? 0.0;

					$h .= '<div class="text-end planning-harvest-previous hide-lg-down">'.(($previous > 0.0) ? self::getFigure($previous, $unit) : '').'</div>';

				$h .= '</div>';

			}

		}

		return $h;

	}

	/**
	 * Le jour ouvert d'une série du détail : son cadenas et sa part, son temps sur une structure qui le suit, puis
	 * son « + ».
	 */
	protected function getPlantSeriesDay(\structure\Structure $eStructure, string $week, array $days, \plant\Plant $ePlant, array $row, int $cultivation, float $share, bool $hand, bool $canHarvest): string {

		$date = $row['date'];
		$unit = $row['unit'];
		$eCultivation = $row['cCultivation'][$cultivation];

		$part = '<div class="planning-harvest-series-day">';
			if($row['total'] > 0.0) {
				$part .= $this->getPadlock($eStructure, $week, $row, $cultivation, $hand, $canHarvest);
			}
			if($share > 0.0) {
				$part .= self::getFigure($share, $unit);
			}
			$part .= $this->getDayMinutes($eCultivation['harvestTimeDays'][$date] ?? 0.0);
		$part .= '</div>';

		$add = $canHarvest ? HarvestKeypadUi::getOpener(
			$ePlant['name'],
			self::getDayLabel($days, $date),
			[$unit],
			'/planning/harvestWeek:doHarvestSeries',
			[
				'id' => $eStructure['id'],
				'week' => $week,
				'open' => $date,
				'date' => $date,
				'plant' => $ePlant['id'],
				'cultivation' => $cultivation,
			],
			'planning-harvest-button',
			series: $this->getName($eCultivation),
			detail: HarvestWeekUi::urlOpenOutside($eStructure, $week, $ePlant, $date, 'add', species: TRUE),
			time: $this->time,
			ePlantCrate: $ePlant
		) : '';

		return '<div class="planning-harvest-day-total">'.$part.$add.'</div>';

	}

	/**
	 * Le cadenas d'une série dit l'état du jour, le même sur chaque série : fermé, le jour suit la règle ; ouvert, il a
	 * été réglé à la main, et le toucher rend le jour entier à la règle. Une part réglée peut écarter de la répartition
	 * du total des séries qu'on n'a pas touchées, et retomber sur elle : seul le jour se dit réglé, jamais une part.
	 */
	protected function getPadlock(\structure\Structure $eStructure, string $week, array $row, int $cultivation, bool $hand, bool $canHarvest): string {

		// Sans geste, le cadenas n'est qu'une icône : util-padlock montre au survol l'état où mène le clic
		if($hand === FALSE or $canHarvest === FALSE) {
			return '<span class="planning-harvest-padlock">'.\Asset::icon($hand ? 'unlock' : 'lock').'</span>';
		}

		$attributes = [
			'class' => 'util-padlock is-unlocked',
			'data-ajax' => '/planning/harvestWeek:doHarvestRelease',
			'post-id' => $eStructure['id'],
			'post-week' => $week,
			'post-open' => $row['date'],
			'post-date' => $row['date'],
			'post-plant' => $row['ePlant']['id'],
			'post-harvest-unit' => $row['unit'],
			'post-cultivation' => $cultivation,
			// Le cadenas vit dans le détail ouvert, que la réponse garde ouvert
			'post-detail' => $row['ePlant']['id'],
		];

		return '<a '.attrs($attributes).'>'.\Asset::icon('lock').\Asset::icon('unlock').'</a>';

	}

	/**
	 * « Associer » : les séries de l'espèce qu'une récolte hors série peut rejoindre (`HarvestPlantLib::getAssociate()`),
	 * puis la création d'une série.
	 */
	protected function getAssociate(\structure\Structure $eStructure, string $week, \plant\Plant $ePlant, \Collection $cCultivation): string {

		$h = '<div class="planning-harvest-associate">';
			$h .= '<a class="btn btn-sm btn-outline-primary dropdown-toggle" data-dropdown="bottom-start">'.s("Associer").'</a>';
			$h .= '<div class="dropdown-list planning-harvest-associate-list">';

				if($cCultivation->notEmpty()) {

					foreach($cCultivation as $eCultivation) {
						$h .= '<a data-ajax="/planning/harvestWeek:doAssociate" post-id="'.$eStructure['id'].'" post-week="'.$week.'" post-plant="'.$ePlant['id'].'" post-cultivation="'.$eCultivation['id'].'" class="dropdown-item">'.$this->getName($eCultivation).'</a>';
					}

					$h .= '<div class="dropdown-divider"></div>';

				}

				$h .= '<a href="/series/series:createFromPlant?structure='.$eStructure['id'].'&season='.week_year($week).'&plant='.$ePlant['id'].'" data-ajax-class="Ajax.Query" class="dropdown-item">'.\Asset::icon('plus-lg').' '.s("Créer une série").'</a>';

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les récoltes du jour d'une espèce, dans une feuille qui se pose sur la page : une par série, part (variété et
	 * calibre) et unité, puis le hors série, chaque libellé sur la ligne de sa quantité. Chacune ouvre le pavé en
	 * remplacement à la place de la feuille (`PlanningHarvestDay.open()`), comme sa quantité à l'écran par série
	 * (`HarvestWeekUi::getReplace()`) : chaque unité sur son intervention, une part sur son couple, le hors série sur
	 * sa récolte. Sous le hors série d'une espèce qui n'a pas de série qui reçoit,
	 * « Associer » rattache ses récoltes hors série de la semaine à une série (`$cCultivationAssociate`, décidé le
	 * 2026-12-08 : il quitte la ligne de l'espèce).
	 */
	public function getDaySheet(\structure\Structure $eStructure, string $week, array $days, string $date, \plant\Plant $ePlant, array $rowsPlant, ?\Collection $cCultivationAssociate): string {

		$entries = '';
		$cCultivation = new \Collection();

		foreach($rowsPlant as $row) {
			foreach($row['cCultivation'] as $eCultivation) {
				$cCultivation[$eCultivation['id']] = $eCultivation;
			}
		}

		$day = $days[$date];
		$vignette = \plant\PlantUi::getVignette($ePlant, '2rem');

		foreach($cCultivation as $eCultivation) {

			if($eCultivation['harvestedParts'] !== []) {

				foreach($eCultivation['harvestedParts'] as $part) {

					// Une unité dont les ajouts et les retraits du jour se compensent ne se lit pas « 0 kg » : les jours d'une
					// part ne sont pas filtrés, comme le sont ceux de la culture (`CultivationLib::filterHarvestedDays()`)
					$quantities = array_filter($part['days'][$date] ?? [], fn($quantity) => $quantity !== 0.0);

					foreach($quantities as $unit => $quantity) {
						$entries .= $this->getReplace($eStructure, $week, $eCultivation, $date, $day, $quantities, $unit, $this->getDayEntry($this->getName($eCultivation), self::getCoupleName($part['eVariety'], $part['eSize']), $quantity, $unit), $part, 'planning-harvest-day-entry', 'PlanningHarvestDay.open(this)', $vignette, $ePlant);
					}

				}

			} else {

				$quantities = $eCultivation['harvestedDays'][$date] ?? [];

				foreach($quantities as $unit => $quantity) {
					$entries .= $this->getReplace($eStructure, $week, $eCultivation, $date, $day, $quantities, $unit, $this->getDayEntry($this->getName($eCultivation), '', $quantity, $unit), class: 'planning-harvest-day-entry', onclick: 'PlanningHarvestDay.open(this)', vignette: $vignette, ePlantCrate: $ePlant);
				}

			}

		}

		$outside = FALSE;

		foreach($rowsPlant as $row) {
			foreach($row['outsideEntries'][$date] ?? [] as $entry) {
				if(($entry['quantities'][$row['unit']] ?? 0.0) !== 0.0) {
					$entries .= $this->getOutsideReplace($eStructure, $week, $ePlant, $date, $day, $entry, $this->getDayEntry(s("Hors série"), '', $entry['quantities'][$row['unit']], $row['unit']), $row['unit'], 'planning-harvest-day-entry', 'PlanningHarvestDay.open(this)', $vignette);
					$outside = TRUE;
				}
			}
		}

		if($outside and $cCultivationAssociate !== NULL) {
			$entries .= $this->getAssociate($eStructure, $week, $ePlant, $cCultivationAssociate);
		}

		$h = '<div class="util-sheet util-sheet-modal-sm-up" id="planning-harvest-day" onrender="PlanningHarvestDay.init(this)">';
			$h .= '<div class="util-sheet-scrim" onclick="PlanningHarvestDay.close()"></div>';
			$h .= '<div class="util-sheet-panel" tabindex="-1">';
				$h .= '<div class="util-sheet-grab"></div>';
				$h .= '<div class="util-sheet-head">';
					$h .= \plant\PlantUi::getVignette($ePlant, '2.25rem');
					$h .= '<div class="planning-harvest-keypad-title">';
						$h .= '<h3 class="text-break">'.encode($ePlant['name']).'</h3>';
						$h .= '<span class="util-annotation">'.self::getDayLabel($days, $date).'</span>';
					$h .= '</div>';
					$h .= '<a class="util-sheet-close" onclick="PlanningHarvestDay.close()">'.\Asset::icon('x-lg').'</a>';
				$h .= '</div>';
				$h .= '<div class="util-sheet-body util-sheet-body-inset">';
					if($entries === '') {
						$h .= \main\DesignUi::getEmpty(s("Aucune récolte ce jour-là."));
					} else {
						$h .= '<div class="planning-harvest-day-entries">'.$entries.'</div>';
					}
				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le contenu d'une récolte de la feuille du jour, dans le lien qui ouvre le pavé (`getDaySheet()`).
	 */
	protected function getDayEntry(string $name, string $couple, float $quantity, string $unit): string {

		$h = '<span class="planning-harvest-day-entry-name">';
			$h .= '<span>'.$name.'</span>';
			if($couple !== '') {
				$h .= '<span class="util-annotation">'.$couple.'</span>';
			}
		$h .= '</span>';
		$h .= '<span class="planning-harvest-day-entry-value">'.self::getFigure($quantity, $unit, TRUE).'</span>';
		$h .= \Asset::icon('chevron-right');

		return $h;

	}

}
?>
