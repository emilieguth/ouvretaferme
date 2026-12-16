<?php
namespace projection;

/**
 * L'onglet Trésorerie (planche du lot 3, q1-c, retenue le 2026-10-28) : en tête le solde de fin de période,
 * le mois le plus bas et une barre par mois, puis le tableau, à l'année ou au mois comme le Résultat. Tout ce
 * qui s'affiche est préparé par `TreasuryLib::prepare()`. Il reprend les montants et les renvois de
 * `ProjectionUi`, dont il est un onglet.
 */
class TreasuryUi extends ProjectionUi {

	public function getTreasury(\structure\Structure $eStructure, Projection $eProjection): string {

		$treasury = $eProjection['treasury'];

		$h = '<div id="projection-treasury">';

			// Les lignes reprennent les montants hors taxes du résultat, et seules une CA3 et une CA12A ajoutent leur TVA, par deux rangs
			if($eProjection['hasVat'] and $eProjection['vat']['isComputed'] === FALSE) {
				$h .= \main\DesignUi::getCallout('info', '<p>'.s("Les montants sont hors taxes. La TVA de vos ventes et de vos achats n'y entre pas encore.").'</p>', 'mb-1');
			}

			if($treasury['actual'] === NULL) {
				$h .= $this->getFigures($eProjection);
			} else {
				$h .= $this->getFiguresActual($eProjection);
			}

			if($eProjection['monthly'] === 'treasury') {
				if($treasury['actual'] !== NULL) {
					$h .= $this->getDrivers($eProjection, $treasury['actual']);
				}
				$h .= $this->getByMonth($eStructure, $eProjection, $treasury);
			} else if($treasury['actual'] === NULL) {
				$h .= $this->getByYear($eStructure, $eProjection, $treasury);
			} else {
				$h .= $this->getCumul($eStructure, $eProjection, $treasury['actual']);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le solde de fin de période et le mois le plus bas quand il passe dessous, nommés en clair, puis le solde de chaque fin de mois
	 * en barres. Les entrées et les sorties se lisent au total du tableau, juste dessous.
	 */
	protected function getFigures(Projection $eProjection): string {

		$treasury = $eProjection['treasury'];
		$lowest = $treasury['lowest'];
		$bars = $treasury['bars'];

		$items = [];

		$items[] = \main\DesignUi::getFiguresLineItem($this->getMoney($treasury['end']), s("en banque au {date}", ['date' => \util\DateUi::textual($eProjection['endDate'], \util\DateUi::DATE)]), tone: self::getTone($treasury['end']));

		if($lowest !== NULL) {
			$items[] = \main\DesignUi::getFiguresLineItem($this->getMoney($lowest['amount']), s("au plus bas, fin {month}", ['month' => \util\DateUi::textual($lowest['month'].'-01', \util\DateUi::MONTH_YEAR)]), tone: self::getTone($lowest['amount']));
		}

		$items[] = $this->getBars($eProjection, $bars, isActual: FALSE);

		return \main\DesignUi::getFiguresLine($items, 'mb-2');

	}

	/**
	 * La tête quand des mois sont finis (R33) : ce qu'il y a en banque à la fin du dernier et son écart au prévu,
	 * la fin de période recalée en face du prévu de départ, le plus bas d'ici là quand il descend sous la banque
	 * d'aujourd'hui, puis les barres, les mois à venir pâlis.
	 */
	protected function getFiguresActual(Projection $eProjection): string {

		$treasury = $eProjection['treasury'];
		$actual = $treasury['actual'];
		$lowest = $actual['lowest'];

		if(round($actual['endGap']) > 0) {
			$variation = '<div class="util-figure-variation util-figure-variation-up"><span>'.s("{value} de plus que prévu", ['value' => $this->getMoney($actual['endGap'])]).'</span></div>';
		} else if(round($actual['endGap']) < 0) {
			$variation = '<div class="util-figure-variation util-figure-variation-down"><span>'.s("{value} de moins que prévu", ['value' => $this->getMoney(abs($actual['endGap']))]).'</span></div>';
		} else {
			$variation = '<div class="util-figure-variation"><span>'.s("comme prévu").'</span></div>';
		}

		$items = [];

		$items[] = \main\DesignUi::getFiguresLineItem($this->getMoney($actual['endReal']), s("en banque au {date}", ['date' => \util\DateUi::textual($actual['endRealDate'], \util\DateUi::DATE)]), tone: self::getTone($actual['endReal']), more: $variation);

		$items[] = \main\DesignUi::getFiguresLineItem($this->getMoney($actual['end']), s("en banque au {date}", ['date' => \util\DateUi::textual($eProjection['endDate'], \util\DateUi::DATE)]), tone: self::getTone($actual['end']), more: '<div class="util-figure-variation"><span>'.s("contre {value} prévus au départ", ['value' => $this->getMoney($treasury['end'])]).'</span></div>');

		if($lowest !== NULL) {
			$items[] = \main\DesignUi::getFiguresLineItem($this->getMoney($lowest['amount']), s("au plus bas d'ici là, fin {month}", ['month' => \util\DateUi::textual($lowest['month'].'-01', \util\DateUi::MONTH_YEAR)]), tone: self::getTone($lowest['amount']));
		}

		$items[] = $this->getBars($eProjection, $actual['bars'], isActual: TRUE);

		return \main\DesignUi::getFiguresLine($items, 'mb-2');

	}

	/**
	 * Le solde de chaque fin de mois en barres signées.
	 *
	 * @param bool $isActual Les barres du réalisé, dont chaque mois dit s'il est à venir (`isFuture`) pour pâlir
	 */
	protected function getBars(Projection $eProjection, array $bars, bool $isActual): string {

		$h = '<div class="util-bars-max">'.$this->getMoney($bars['max']).'</div>';
		$h .= '<div class="util-bars-signed color-accounting">';
			foreach($bars['months'] as $bar) {
				$h .= '<span'.(($isActual and $bar['isFuture']) ? ' class="projection-bars-future"' : '').' style="--up: '.$bar['up'].'; --down: '.$bar['down'].'"></span>';
			}
		$h .= '</div>';
		$h .= '<div class="util-bars-axis">';
			foreach($eProjection['months'] as $month) {
				$h .= '<span>'.mb_strtoupper(mb_substr(\util\DateUi::getMonthName((int)substr($month, 5, 2)), 0, 1)).'</span>';
			}
		$h .= '</div>';

		return \main\DesignUi::getFiguresLineItem(NULL, s("en banque en fin de mois"), more: $h, class: 'projection-bars');

	}

	/**
	 * Un solde sous zéro prend l'encre danger, sans le fond d'un geste attendu.
	 */
	private static function getTone(float $amount): string {
		return (round($amount) < 0) ? 'negative' : '';
	}

	/**
	 * « Ce qui a le plus pesé » (R33) dans la vue au mois, dont les colonnes sont des mois : un tableau à part,
	 * avec les montants du cumul. À l'année, ces lignes ouvrent le tableau du cumul (`getCumul()`). Sur
	 * téléphone, le prévu s'efface et l'écart reste.
	 */
	protected function getDrivers(Projection $eProjection, array $actual): string {

		if($actual['drivers'] === []) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h3', $this->getDriversTitle($actual));

		$h .= '<div class="util-table projection-lines projection-drivers">';

			$h .= '<div class="util-table-head">';
				$h .= '<div></div>';
				$h .= '<div class="text-end">'.s("Réalisé").'</div>';
				$h .= '<div class="text-end projection-cumul-plan">'.s("Prévu").'</div>';
				$h .= '<div class="text-end">'.s("Écart").'</div>';
			$h .= '</div>';

			foreach($actual['drivers'] as $row) {

				$h .= '<div class="util-table-row">';
					$h .= '<div>'.$this->getRowLabel($eProjection, $row, isMonthly: TRUE).'</div>';
					$h .= '<div class="text-end">'.$this->getMoney($row['cumul']['actual']).'</div>';
					$h .= '<div class="text-end projection-cumul-plan">'.$this->getCumulValue($row, $this->getCumulPlan($row)).'</div>';
					$h .= '<div class="text-end">'.$this->getVariation($row['cumul']['gap']).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/** « Ce qui a le plus pesé depuis janvier », du premier mois fini. */
	protected function getDriversTitle(array $actual): string {
		return s("Ce qui a le plus pesé depuis {month}", ['month' => \util\DateUi::getMonthName((int)substr($actual['months'][0], 5, 2))]);
	}

	/** Le tableau de l'année : en banque au début, ce qui rentre, ce qui sort, en banque à la fin (R35). */
	protected function getByYear(\structure\Structure $eStructure, Projection $eProjection, array $treasury): string {

		$h = '<div class="util-table util-table-hover projection-lines">';

			$h .= '<div class="util-table-head">';
				$h .= '<div class="text-end">'.$this->getMonthlyLink($eStructure, $eProjection, 'treasury').'</div>';
				$h .= '<div class="text-end">'.s("Prévu {year}", ['year' => self::getYear($eProjection['startDate'], $eProjection['endDate'])]).'</div>';
			$h .= '</div>';

			foreach($treasury['rows'] as $row) {

				$h .= '<div class="util-table-row'.$this->getRowClass($row).'">';

					$h .= '<div>'.$this->getRowLabel($eProjection, $row, isMonthly: FALSE).'</div>';

					$h .= '<div class="text-end'.(in_array($row['type'], ['opening', 'closing']) ? $this->getNegativeClass($row['value']) : '').'">';
						$h .= $this->getRowValue($row, $this->getMoney(...));
					$h .= '</div>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le tableau de l'année quand des mois sont finis (R33) : depuis le début de la période jusqu'à la fin du
	 * dernier, le réalisé, le prévu et leur écart, puis le prévu des mois qui restent et l'année. Sur téléphone,
	 * le prévu cumulé et l'année, qui se lisent à côté de leurs voisins, s'effacent.
	 *
	 * « Ce qui a le plus pesé » l'ouvre sous son intertitre (planche previsionnel-colonnes-cumul, piste C, retenue
	 * le 2026-10-31) : ses lignes sont des rangs du tableau, pris une seconde fois, et leurs colonnes sont donc
	 * celles du détail qui suit. Une bande les tient ensemble et un écart les sépare du détail, qui les répète.
	 */
	protected function getCumul(\structure\Structure $eStructure, Projection $eProjection, array $actual): string {

		$h = '<div class="util-table util-table-hover projection-lines projection-cumul">';

			$h .= '<div class="util-table-head util-table-groups">';
				$h .= '<div></div>';
				$h .= '<div class="projection-cumul-done">'.$this->getCumulPeriod($actual['months']).'</div>';
				$h .= '<div>'.s("Prévu").'</div>';
				$h .= '<div class="projection-cumul-year"></div>';
			$h .= '</div>';

			$h .= '<div class="util-table-head">';
				$h .= '<div class="text-end">'.$this->getMonthlyLink($eStructure, $eProjection, 'treasury').'</div>';
				$h .= '<div class="text-end">'.s("Réalisé").'</div>';
				$h .= '<div class="text-end projection-cumul-plan">'.s("Prévu").'</div>';
				$h .= '<div class="text-end">'.s("Écart").'</div>';
				$h .= '<div class="text-end">'.$this->getMonthsRange($actual['monthsPlanned']).'</div>';
				$h .= '<div class="text-end projection-cumul-year">'.self::getYear($eProjection['startDate'], $eProjection['endDate']).'</div>';
			$h .= '</div>';

			if($actual['drivers'] !== []) {

				$h .= \main\DesignUi::getStackGroup($this->getDriversTitle($actual), NULL, layout: 'title');

				foreach($actual['drivers'] as $row) {
					$h .= $this->getCumulRow($eProjection, $row, ' util-table-group-sub', isDriver: TRUE);
				}

			}

			foreach($actual['rows'] as $position => $row) {
				$h .= $this->getCumulRow($eProjection, $row, ($position === 0 and $actual['drivers'] !== []) ? ' projection-cumul-detail' : '', isDriver: FALSE);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un rang du cumul, suivi de son prévu des mois qui restent et de son année.
	 *
	 * @param bool $isDriver Le rang repris dans « Ce qui a le plus pesé », que le détail répète avec sa précision
	 */
	protected function getCumulRow(Projection $eProjection, array $row, string $class, bool $isDriver): string {

		$cumul = $row['cumul'];
		$isBalance = in_array($row['type'], ['opening', 'closing']);

		$h = '<div class="util-table-row'.$this->getRowClass($row).$class.'">';

			$h .= '<div>';
				// Le libellé de la vue au mois, sans la précision qui dit comment le prévu se découpe : à côté d'un réalisé, elle n'apprend rien.
				// Celle de la TVA versée reste, elle dit ce que la période reporte ou règle après sa fin, qu'aucune colonne ne montre
				$h .= match($row['type']) {
					'opening' => '<b>'.s("En banque en début de période").'</b>',
					'closing' => '<b>'.s("En banque en fin de période").'</b>',
					'vatPayments' => $this->getRowLabel($eProjection, $row, isMonthly: $isDriver),
					default => $this->getRowLabel($eProjection, $row, isMonthly: TRUE),
				};
			$h .= '</div>';

			$h .= '<div class="text-end'.($isBalance ? $this->getNegativeClass($cumul['actual']) : '').'">'.$this->getCumulValue($row, $cumul['actual']).'</div>';
			$h .= '<div class="text-end projection-cumul-plan'.($isBalance ? $this->getNegativeClass($cumul['plan']) : '').'">'.$this->getCumulValue($row, $this->getCumulPlan($row)).'</div>';
			$h .= '<div class="text-end">'.$this->getVariation($cumul['gap']).'</div>';

			$h .= '<div class="text-end'.($isBalance ? $this->getNegativeClass($cumul['remaining']) : '').'">'.$this->getCumulValue($row, $cumul['remaining']).'</div>';
			$h .= '<div class="text-end projection-cumul-year'.($isBalance ? $this->getNegativeClass($row['value']) : '').'">'.$this->getRowValue($row, $this->getMoney(...)).'</div>';

		$h .= '</div>';

		return $h;

	}

	/** Le prévu cumulé à montrer : aucun pour une ligne à estimer, dont l'écart compte le réalisé contre zéro. */
	protected function getCumulPlan(array $row): ?float {
		return ($row['value'] === NULL) ? NULL : $row['cumul']['plan'];
	}

	/** Une cellule du cumul, écrite comme l'année du rang, vide sans valeur. */
	protected function getCumulValue(array $row, ?float $value): string {

		if($value === NULL) {
			return '';
		}

		return $this->getRowValue(['value' => $value] + $row, $this->getMoney(...));

	}

	/** « De janvier à fin septembre », les mois finis qu'un cumul couvre. */
	protected function getCumulPeriod(array $months): string {

		if(count($months) === 1) {
			return ucfirst(\util\DateUi::getMonthName((int)substr($months[0], 5, 2)));
		}

		return ucfirst(s("{from} à fin {to}", [
			'from' => \preaccounting\SaleUi::getMonthOf($months[0]),
			'to' => \util\DateUi::getMonthName((int)substr(end($months), 5, 2)),
		]));

	}

	/** « Oct. à déc. », les mois qui restent au prévu, en noms courts. */
	protected function getMonthsRange(array $months): string {

		$from = ucfirst(\util\DateUi::monthShort((int)substr($months[0], 5, 2)));

		if(count($months) === 1) {
			return $from;
		}

		return s("{from} à {to}", ['from' => $from, 'to' => \util\DateUi::monthShort((int)substr(end($months), 5, 2))]);

	}

	/**
	 * Le tableau ouvert au mois, comme le Résultat (`getResultByMonth()`) : en banque en début de mois en tête,
	 * en fin de mois en pied. Le mois en cours est marqué.
	 *
	 * Sans mois fini, c'est le prévu, et un mois qui finit sous zéro se teinte sur toute sa colonne (planche
	 * q4-b). Avec des mois finis (R33), les rangs sont ceux du réalisé : deux groupes, Réalisé puis Prévu, le
	 * second voilé, et un solde sous zéro se lit à sa seule cellule, la teinte de colonne se confondant avec le
	 * voile.
	 */
	protected function getByMonth(\structure\Structure $eStructure, Projection $eProjection, array $treasury): string {

		$actual = $treasury['actual'];

		if($actual === NULL) {
			$rows = $treasury['rows'];
			$negativeMonths = array_flip($treasury['negativeMonths']);
			$isMonthsWide = $treasury['isMonthsWide'];
			$closedMonths = [];
		} else {
			$rows = $actual['rows'];
			$negativeMonths = [];
			$isMonthsWide = $actual['isMonthsWide'];
			$closedMonths = array_flip($actual['months']);
		}

		$h = '<div class="'.($isMonthsWide ? 'util-overflow-xl' : 'util-overflow-lg').' stick-xs">';
			$h .= '<div class="util-table util-table-hover util-table-sticky util-table-sticky-column projection-lines projection-months">';

				if($actual !== NULL) {
					$h .= '<div class="util-table-head util-table-groups">';
						$h .= '<div></div>';
						$h .= '<div style="grid-column: span '.count($actual['months']).'">'.s("Réalisé").'</div>';
						$h .= '<div class="util-table-veil" style="grid-column: span '.count($actual['monthsPlanned']).'">'.s("Prévu").'</div>';
						$h .= '<div></div>';
					$h .= '</div>';
				}

				$h .= '<div class="util-table-head">';
					$h .= '<div class="projection-months-unit">'.s("En euros").' '.$this->getMonthlyLink($eStructure, $eProjection, 'treasury').'</div>';
					foreach($eProjection['months'] as $month) {
						$h .= '<div class="text-end'.$this->getMonthClass($negativeMonths, $closedMonths, $actual !== NULL, $month).'">';
							$h .= \util\DateUi::monthYearShort($month);
							if($month === $treasury['currentMonth']) {
								$h .= '<div>'.s("en cours").'</div>';
							}
						$h .= '</div>';
					}
					$h .= '<div class="text-end">'.s("Année").'</div>';
				$h .= '</div>';

				foreach($rows as $row) {

					$isBalance = in_array($row['type'], ['opening', 'closing']);
					$isTotal = in_array($row['type'], ['opening', 'closing', 'in', 'out']);

					$h .= '<div class="util-table-row'.$this->getRowClass($row).'">';

						$h .= '<div>'.$this->getRowLabel($eProjection, $row, isMonthly: TRUE).'</div>';

						foreach($row['months'] as $month => $value) {

							$class = 'text-end'.$this->getMonthClass($negativeMonths, $closedMonths, $actual !== NULL, $month);

							// Une ligne à estimer n'a pas de prévu, seulement le réalisé de ses mois finis
							if($row['value'] === NULL and $row['type'] === 'line' and array_key_exists($month, $closedMonths) === FALSE) {
								$h .= '<div class="'.$class.'"></div>';
								continue;
							}

							if($isTotal) {
								$amount = '<b>'.$this->getNumber($value).'</b>';
							} else if($this->isSignedRow($row)) {
								$amount = (round($value) === 0.0) ? '<span class="color-muted">0</span>' : $this->getSignedNumber($value);
							} else {
								$amount = $this->getMonthAmount($value);
							}

							$h .= '<div class="'.$class.($isBalance ? $this->getNegativeClass($value) : '').'">'.$amount.'</div>';

						}

						$h .= '<div class="text-end'.($isBalance ? $this->getNegativeClass($row['value']) : '').'">';
							$h .= $this->getRowValue($row, $this->getNumber(...));
						$h .= '</div>';

					$h .= '</div>';

				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/** Les deux rangs de TVA et « Autres mouvements » vont dans les deux sens : ils se lisent signés. */
	protected function isSignedRow(array $row): bool {
		return in_array($row['type'], ['vatFlows', 'vatPayments', 'others']);
	}

	/** Signé et sans unité, comme `getSigned()` au mois, sous une tête qui donne l'unité. */
	protected function getSignedNumber(float $value): string {

		$text = $this->getSign($value).$this->getNumber(abs($value));

		return (round($value) > 0) ? '<span class="projection-in-text">'.$text.'</span>' : $text;

	}

	/** Le voile d'une colonne : un mois sous zéro au prévu, un mois à venir quand des mois sont finis. */
	protected function getMonthClass(array $negativeMonths, array $closedMonths, bool $isActual, string $month): string {

		if($isActual) {
			return array_key_exists($month, $closedMonths) ? '' : ' util-table-veil';
		}

		return array_key_exists($month, $negativeMonths) ? ' util-table-veil projection-month-negative' : '';

	}

	protected function getRowClass(array $row): string {

		if(in_array($row['type'], ['opening', 'closing', 'in', 'out'])) {
			return ' projection-balance';
		}

		if($row['eProjectionLine']->notEmpty() and $row['eProjectionLine']['isChanged']) {
			return ' util-table-row-state util-deck-accent-todo';
		}

		return '';

	}

	/**
	 * Le montant d'un rang en dernière colonne, en gras pour un solde ou un total. Une ligne sans montant se
	 * saisit dans son poste de Paramétrage ; le solde d'ouverture, qui compte zéro tant qu'il manque, aussi.
	 *
	 * @param \Closure $format `getMoney()` à l'année, `getNumber()` au mois, sous une tête qui donne l'unité
	 */
	protected function getRowValue(array $row, \Closure $format): string {

		if($row['value'] === NULL) {
			return $this->getSettingsLink(s("Saisir"), $row['eProjectionLine']['group']);
		}

		if($this->isSignedRow($row)) {
			$text = $this->getSign($row['value']).$format(abs($row['value']));
			return (round($row['value']) > 0) ? '<span class="projection-in-text">'.$text.'</span>' : $text;
		}

		if($row['type'] === 'line' or in_array($row['type'], ['released', 'loans', 'investments'])) {
			return $format($row['value']);
		}

		return '<b>'.$format($row['value']).'</b>';

	}

	/**
	 * Le libellé d'un rang : ses soldes datés, un rang de ligne sous le nom de la ligne du résultat, avec son
	 * découpage comme au résultat. Au mois, les précisions s'effacent, comme au Résultat (CL-48).
	 */
	protected function getRowLabel(Projection $eProjection, array $row, bool $isMonthly): string {

		switch($row['type']) {

			case 'opening' :
				return '<b>'.($isMonthly ?
					s("En banque en début de mois") :
					s("En banque au {date}", ['date' => \util\DateUi::textual($eProjection['startDate'], \util\DateUi::DATE)])).'</b>';

			case 'closing' :
				return '<b>'.($isMonthly ?
					s("En banque en fin de mois") :
					s("En banque au {date}", ['date' => \util\DateUi::textual($eProjection['endDate'], \util\DateUi::DATE)])).'</b>';

			case 'in' :
				return '<b>'.s("Ce qui rentre").'</b>';

			case 'out' :
				return '<b>'.s("Ce qui sort").'</b>';

			case 'released' :
				$sign = '+';
				$label = s("Capital emprunté");
				$sub = s("D'après vos emprunts, à leur déblocage");
				break;

			case 'loans' :
				$sign = '-';
				$label = s("Échéances d'emprunt");
				$sub = s("D'après vos emprunts, capital et intérêts");
				break;

			case 'investments' :
				$sign = '-';
				$label = s("Investissements");
				$sub = implode(' · ', $eProjection['cProjectionInvestment']->makeArray(fn(ProjectionInvestment $eProjectionInvestment) => s("{name}, en {month}", [
					'name' => encode($eProjectionInvestment['name']),
					'month' => \util\DateUi::getMonthName((int)substr($eProjectionInvestment['monthKey'], 5, 2)),
				])));
				break;

			case 'vatFlows' :
				$sign = '±';
				$label = s("TVA des flux du mois");
				$sub = $eProjection['cProjectionInvestment']->empty() ?
					s("Encaissée sur vos ventes, moins celle payée sur vos achats") :
					s("Encaissée sur vos ventes, moins celle payée sur vos achats et vos investissements");
				break;

			case 'vatPayments' :
				$sign = '±';
				$label = s("TVA versée ou remboursée par l'État");
				// Avec un réalisé, les versements des mois à venir se recalculent sur les flux des mois finis (`TreasuryLib::getActual()`)
				$sub = $this->getVatPaymentsSub($eProjection, ($eProjection['treasury']['actual'] === NULL) ? $eProjection['treasury']['vatPayments'] : $eProjection['treasury']['actual']['vatPayments']);
				break;

			case 'others' :
				$sign = '±';
				$label = s("Autres mouvements");
				$sub = NULL;
				break;

			case 'line' :

				$eProjectionLine = $row['eProjectionLine'];

				$sign = $eProjectionLine['product'] ? '+' : '-';
				$label = ProjectionLineUi::p('line')->values[$eProjectionLine['line']];

				if($row['isOutsideLoans']) {
					$sub = s("Hors intérêts de vos emprunts, comptés dans leurs échéances");
				} else {
					$sub = $this->getSplit($eProjection, $eProjectionLine);
				}
				break;

		}

		$h = '<div class="projection-label">';
			$h .= '<span class="projection-sign">'.$sign.'</span>';
			$h .= '<div>';
				$h .= $label;
				if($isMonthly === FALSE and $sub !== NULL) {
					$h .= '<div class="font-sm">'.$sub.'</div>';
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Quand la TVA se verse, puis ce que le prévisionnel ne règle pas pendant ses douze mois : la TVA d'avant la
	 * période à saisir, les acomptes à estimer, un crédit reporté au-delà de la fin, ce qui se règle après elle
	 * (R23) et les mois d'une période à cheval sur le début, laissés de côté (CL-59).
	 */
	protected function getVatPaymentsSub(Projection $eProjection, array $payments): string {

		$vat = $eProjection['vat'];

		$lines = [];

		if($vat['cerfa'] === \vat\Declaration::CA12A) {

			$year = $vat['years'][1];
			$months = array_map(fn(string $month) => \util\DateUi::getMonthName((int)substr($month, 5, 2)), $year['depositMonths']);
			$last = array_pop($months);

			$lines[] = s("Le solde en {limit}, les acomptes en {list} et {last}", [
				'limit' => \util\DateUi::getMonthName((int)substr($year['limit'], 5, 2)),
				'list' => implode(', ', $months),
				'last' => $last,
			]);

		} else {

			$lines[] = match($vat['frequency']) {
				Projection::MONTHLY => s("Chaque mois, le mois qui suit"),
				Projection::QUARTERLY => ($vat['system'] === Projection::SIMPLIFIE_AGRICOLE) ?
					s("Chaque trimestre, le 5 du deuxième mois") :
					s("Chaque trimestre, le mois qui suit"),
			};

		}

		if(
			$vat['previous'] !== NULL and
			$eProjection['cProjectionLineTreasury'][ProjectionLine::VAT_PREVIOUS]['value'] === NULL
		) {
			$lines[] = $this->getSettingsLink(s("La TVA {period} reste à saisir", ['period' => $this->getVatPeriod($vat['frequency'], $vat['previous']['from'])]), ProjectionSetting::VAT);
		}

		if($vat['isDepositAsked']) {
			$lines[] = $this->getSettingsLink(s("Les acomptes {period} restent à saisir", ['period' => $this->getVatPeriod($vat['frequency'], $vat['years'][1]['from'])]), ProjectionSetting::VAT);
		}

		foreach($payments['after'] as $after) {

			$values = [
				'period' => $this->getVatPeriod($vat['frequency'], $after['from']),
				'value' => $this->getMoney(abs($after['amount'])),
				'month' => \util\DateUi::textual($after['month'].'-01', \util\DateUi::MONTH_YEAR),
			];

			// Une période à cheval sur la fin du prévisionnel n'en compte que les mois
			if($after['to'] > $eProjection['endDate']) {
				$values['to'] = \util\DateUi::numeric($eProjection['endDate'], \util\DateUi::DATE);
				$lines[] = match($after['type']) {
					'deposit' => s("L'acompte {period}, {value}, sera versé en {month}", $values),
					'due' => s("La TVA {period} jusqu'au {to}, {value}, sera versée en {month}", $values),
					'excess' => s("L'excédent d'acomptes {period} jusqu'au {to}, {value}, sera restitué en {month}", $values),
					'credit' => s("Le crédit {period} jusqu'au {to}, {value}, sera remboursé en {month}", $values),
				};
			} else {
				$lines[] = match($after['type']) {
					'deposit' => s("L'acompte {period}, {value}, sera versé en {month}", $values),
					'due' => s("La TVA {period}, {value}, sera versée en {month}", $values),
					'excess' => s("L'excédent d'acomptes {period}, {value}, sera restitué en {month}", $values),
					'credit' => s("Le crédit {period}, {value}, sera remboursé en {month}", $values),
				};
			}

		}

		if($payments['carried'] !== NULL) {
			$lines[] = s("Crédit de {value} reporté au-delà de {month}", [
				'value' => $this->getMoney($payments['carried']['amount']),
				'month' => \util\DateUi::textual($payments['carried']['month'].'-01', \util\DateUi::MONTH_YEAR),
			]);
		}

		if($payments['partial'] !== NULL) {
			$lines[] = s("La TVA du {from} au {to}, avant le début du prévisionnel, n'est pas comptée", [
				'from' => \util\DateUi::numeric($payments['partial']['from'], \util\DateUi::DATE),
				'to' => \util\DateUi::numeric($payments['partial']['to'], \util\DateUi::DATE),
			]);
		}

		return implode('<br/>', $lines);

	}

}
?>
