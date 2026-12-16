<?php
namespace projection;

/**
 * Le prévisionnel financier en quatre onglets : le compte de résultat commenté, la trésorerie mois par
 * mois (`TreasuryUi`), la cascade des ventes à ce qui reste, et Paramétrage, où chaque ligne se choisit
 * ou se saisit (planches des lots 1 et 3, retenues le 2026-10-19 et le 2026-10-28). Tout ce qui
 * s'affiche est préparé par `ProjectionLib::prepare()`.
 */
class ProjectionUi {

	public function __construct() {

		\Asset::css('projection', 'projection.css');
		\Asset::js('projection', 'projection.js');

	}

	public static function url(\structure\Structure $eStructure, ?string $start = NULL): string {
		return \structure\StructureUi::urlBase($eStructure).'/previsionnel-financier'.($start === NULL ? '' : '?start='.$start);
	}

	/** « Janvier à décembre 2026 », « Octobre 2026 à septembre 2027 » */
	public static function getPeriod(string $startDate, string $endDate): string {

		$from = ucfirst(\util\DateUi::getMonthName((int)substr($startDate, 5, 2)));
		$to = \util\DateUi::getMonthName((int)substr($endDate, 5, 2));

		if(substr($startDate, 0, 4) === substr($endDate, 0, 4)) {
			return s("{from} à {to} {year}", ['from' => $from, 'to' => $to, 'year' => substr($endDate, 0, 4)]);
		}

		return s("{from} {fromYear} à {to} {toYear}", ['from' => $from, 'fromYear' => substr($startDate, 0, 4), 'to' => $to, 'toYear' => substr($endDate, 0, 4)]);

	}

	/** L'année d'une période dans un titre de colonne : « 2026 », ou « 2026-2027 » à cheval sur deux années. */
	public static function getYear(string $startDate, string $endDate): string {

		if(substr($startDate, 0, 4) === substr($endDate, 0, 4)) {
			return substr($startDate, 0, 4);
		}

		return substr($startDate, 0, 4).'-'.substr($endDate, 0, 4);

	}

	public function getTitle(Projection $eProjection, array $periods, bool $hasDashboard): string {

		$eStructure = \structure\Structure::getConnected();

		$choices = [];

		foreach($periods as $startDate => $endDate) {
			$choices[] = [
				'url' => self::url($eStructure, substr($startDate, 0, 7)),
				'label' => self::getPeriod($startDate, $endDate),
				'selected' => ($startDate === $eProjection['startDate']),
			];
		}

		// L'écran n'a pas d'entrée de menu tant que celle du Bureau n'existe pas : la flèche y ramène, ou à la
		// comptabilité pour une structure à qui le Bureau n'est pas ouvert, son adresse n'y menant qu'à une erreur
		return \main\DesignUi::getPageHeader(
			s("Prévisionnel financier"),
			back: $hasDashboard ? \dashboard\DashboardUi::url($eStructure) : \structure\StructureUi::urlOverview($eStructure),
			season: new \main\DesignUi()->getSeason(self::getPeriod($eProjection['startDate'], $eProjection['endDate']), $choices, title: s("Changer de période"))
		);

	}

	/**
	 * La redevabilité de la TVA, demandée avant le prévisionnel, seule sur la page : tous ses montants en
	 * dépendent (décision du 2026-10-19). Quand le réglage est renseigné mais qu'aucun changement
	 * daté ne couvre le début de la période, la réponse se donne dans le paramétrage de la TVA, où elle se
	 * date.
	 */
	public function getHasVat(\structure\Structure $eStructure, Projection $eProjection, \structure\Configuration $eConfiguration, bool $hasVatConfigured): string {

		// Une question seule garde la largeur d'une lecture, oui et non à portée l'un de l'autre
		$h = '<div class="util-block util-reading">';

			$h .= '<h3>'.s("Avant votre prévisionnel").'</h3>';
			$h .= '<p>'.s("Le prévisionnel se calcule hors taxes ou TVA comprise selon que votre structure est redevable de la TVA ou non.").'</p>';

			if($hasVatConfigured) {

				$h .= '<p>'.s("Le paramétrage de la TVA de votre structure ne dit pas si elle était redevable au {date}.", ['date' => \util\DateUi::numeric($eProjection['startDate'], \util\DateUi::DATE)]).'</p>';
				$h .= '<a href="'.\structure\StructureUi::urlStructureVat($eStructure).'" class="btn btn-primary">'.s("Compléter le paramétrage de la TVA").'</a>';

			} else {

				// Dans un bloc à la largeur d'une lecture, le libellé passe au-dessus de son champ, comme le formulaire empilé du design system
				$form = new \util\FormUi(['columns' => 1]);

				$h .= $form->openAjax('/structure/configuration:doUpdateHasVat', ['autocomplete' => 'off']);

					$h .= $form->hidden('id', $eConfiguration);

					$h .= $form->group(
						s("Votre structure est-elle redevable de la TVA ?"),
						$form->yesNo('hasVat')
					);

					if(\structure\StructureSetting::$legalOpen) {
						$h .= $form->dynamicGroup($eConfiguration, 'vatNumber');
					}

					$h .= $form->group(
						content: $form->submit(s("Enregistrer"))
					);

				$h .= $form->close();

			}

		$h .= '</div>';

		return $h;

	}

	public function get(\structure\Structure $eStructure, Projection $eProjection): string {

		$h = $this->getStart($eProjection);

		$tabs = \main\DesignUi::getTabItem('projection-result', s("Résultat"));
		$tabs .= \main\DesignUi::getTabItem('projection-treasury', s("Trésorerie"));
		$tabs .= \main\DesignUi::getTabItem('projection-cascade', s("Cascade"));
		$tabs .= \main\DesignUi::getTabItem('projection-settings', s("Paramétrage").' '.$this->getCounter($eProjection));

		// Les notes valent pour tous les onglets : elles disent sur quoi tout le prévisionnel se calcule
		$notes = $this->getNotes($eProjection);

		$panels = '<div class="tab-panel" data-tab="projection-result">';
			$panels .= $notes;
			$panels .= $this->getResult($eStructure, $eProjection);
		$panels .= '</div>';

		$panels .= '<div class="tab-panel" data-tab="projection-treasury">';
			$panels .= $notes;
			$panels .= new TreasuryUi()->getTreasury($eStructure, $eProjection);
		$panels .= '</div>';

		$panels .= '<div class="tab-panel" data-tab="projection-cascade">';
			$panels .= $notes;
			$panels .= $this->getCascade($eProjection);
		$panels .= '</div>';

		$groups = '';

		foreach(array_keys($eProjection['settingsGroups']) as $group) {
			$groups .= $this->getGroup($eStructure, $eProjection, $group);
		}

		$panels .= '<div class="tab-panel" data-tab="projection-settings">';
			$panels .= $notes;
			$panels .= $this->getSettingsFigures($eProjection);
			$panels .= \main\DesignUi::getLayoutAsideStart($this->getGroupMenu($eProjection), $groups, '16rem', 'nav', attributes: ['id' => 'projection-settings-groups']);
		$panels .= '</div>';

		$h .= \main\DesignUi::getPageTabs($tabs, panels: $panels, attributes: [
			'id' => 'projection',
			'onrender' => 'Lime.Tab.restore(this, "projection-result")'
		]);

		return $h;

	}

	/** Le nombre de lignes dont le calcul a changé depuis la saisie, sur l'onglet où elles se reprennent. */
	public function getCounter(Projection $eProjection): string {

		$h = '<span id="projection-counter">';
			if($eProjection['changed'] > 0) {
				$h .= \main\DesignUi::getCounter($eProjection['changed']);
			}
		$h .= '</span>';

		return $h;

	}

	/**
	 * L'écran jamais nourri, au-dessus des onglets.
	 * Hors de cet écran, rien ne précède les onglets, qui montent alors dans la tête de la page.
	 */
	public function getStart(Projection $eProjection): string {

		if($eProjection['isEmpty'] === FALSE) {
			return '';
		}

		$h = '<div id="projection-start">';

			$h .= \main\DesignUi::getStartPoster(
				title: s("Le prévisionnel financier"),
				word: s("prévisionnel financier"),
				content: '<p>'.s("Prévoyez vos ventes de l'année pour remplir la première ligne. Un signal vous prévient quand le calcul change sur une ligne que vous avez saisie.").'</p>',
				buttons: '<a onclick="ProjectionGroup.open(\''.ProjectionSetting::SELL.'\')" class="btn btn-primary btn-xl">'.s("Prévoir mes ventes").'</a>',
				tools: [
					$eProjection['hasAccounting'] ?
						['arrow-repeat', s("Des lignes préremplies"), s("à partir de vos ventes et de votre comptabilité, dès qu'elles existent"), 'accounting'] :
						['arrow-repeat', s("Vos ventes préremplies"), s("à partir de votre prévisionnel des ventes ou de vos ventes des 12 derniers mois, dès qu'ils existent"), 'accounting'],
					['pencil', s("Vos propres montants"), s("à la place de tout calcul, ligne par ligne"), 'accounting'],
				],
				toolsLayout: 'cards'
			);

		$h .= '</div>';

		return $h;

	}

	/** Deux constats sans rapport restent deux notes. */
	public function getNotes(Projection $eProjection): string {

		$h = '';

		foreach($eProjection['cFinancialYearIrregular'] as $eFinancialYear) {

			$dates = [
				'months' => $eFinancialYear['months'],
				'start' => \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE),
				'end' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE),
			];

			$content = '<p>';
				$content .= $eFinancialYear['isCurrent'] ?
					s("Votre exercice en cours dure {months} mois, du {start} au {end}.", $dates) :
					s("Votre exercice du {start} au {end} dure {months} mois.", $dates);
				$content .= ' '.s("Le prévisionnel couvre toujours douze mois.");
			$content .= '</p>';

			$h .= \main\DesignUi::getCallout('info', $content, 'mb-1');

		}

		if($eProjection['hasVat'] === FALSE) {
			$h .= \main\DesignUi::getCallout('info', '<p>'.s("Votre structure n'étant pas redevable de la TVA, les montants sont ceux que vous payez et encaissez, TVA comprise.").'</p>', 'mb-1');
		}

		return $h;

	}

	/* ---------------------------------------------------------------- ce qui rentre et ce qui sort */

	/**
	 * L'en-tête des onglets Résultat et Cascade : ce qui rentre, ce qui sort, puis leur somme sous un trait,
	 * dans un bloc qui la sépare du compte de résultat ou de la cascade qui la détaille.
	 */
	public function getShare(Projection $eProjection): string {

		// Un résultat à estimer garde l'en-tête tant qu'un côté est connu : il dit ce qui rentre, et ce qu'il manque pour conclure
		if($eProjection['products'] === NULL and $eProjection['result'] === NULL) {
			return '';
		}

		$share = $eProjection['share'];

		$h = '';

		// Au-dessus des chiffres qu'elle nuance, une seule fois par onglet
		if($eProjection['missing'] > 0) {
			$content = p("{value} ligne n'a aucune donnée et n'a pas été prise en compte.", "{value} lignes n'ont aucune donnée et n'ont pas été prises en compte.", $eProjection['missing']);
			$content .= ' '.$this->getSettingsLink(s("Les estimer dans Paramétrage"), $eProjection['missingGroup']);

			$h .= \main\DesignUi::getCallout('todo', $content);
		}

		$rows = '';

		$income = [];

		foreach($share['inParts'] as $group => $value) {
			$income[] = $this->getShareIncome($group, $value, $eProjection['isCashReceipts']);
		}

		$rows .= \main\DesignUi::getShareRow(
			s("Ce qui rentre"),
			$this->getSigned($share['in']),
			detail: implode(', ', $income),
			parts: ($share['inWidth'] === NULL) ? [] : [[$share['inWidth'], 'accounting']]
		);

		if($share['hasCharges']) {

			$parts = [];
			$legend = [];

			// Une part sans largeur n'a pas de segment : sa ligne de légende reste, sans pastille qui la ferait chercher dans la barre
			foreach($share['outParts'] as $key => $part) {

				if($share['hasOutBar'] and $part['width'] !== NULL) {
					$parts[$key] = [$part['width'], $this->getShareColor($part)];
				}

				$legend[$key] = $this->getShareLabel($part).' '.$this->getMoney($part['value']);

			}

			$rows .= \main\DesignUi::getShareRow(
				s("Ce qui sort"),
				$this->getSigned(-$share['out']),
				detail: $this->getShareOutcome($eProjection['isCashReceipts'], $share['hasOperator']),
				parts: $parts,
				legend: $legend
			);

		}

		if($share['result'] === NULL) {
			$rows .= \main\DesignUi::getShareTotal(s("Résultat"), s("à estimer"));
		} else if($share['isProfit']) {
			$rows .= \main\DesignUi::getShareTotal(s("Bénéfice"), '= '.$this->getMoney($share['result']));
		} else {
			$rows .= \main\DesignUi::getShareTotal(s("Perte"), '= '.$this->getMoney($share['result']), 'danger');
		}

		$h .= \main\DesignUi::getShare($rows, class: 'util-block bg-background mb-3');

		return $h;

	}

	/** Une part de ce qui rentre, dans la phrase qui détaille la ligne. */
	protected function getShareIncome(string $group, float $value, bool $isCashReceipts): string {

		return match($group) {
			ProjectionSetting::SELL => s("{value} de ventes et de production", $this->getMoney($value)),
			ProjectionSetting::GRANTS => s("{value} d'aides", $this->getMoney($value)),
			ProjectionSetting::OTHER => $isCashReceipts ? s("{value} d'autres recettes", $this->getMoney($value)) : s("{value} d'autres produits", $this->getMoney($value)),
		};

	}

	/** Le détail de ce qui sort, qui ne nomme l'exploitant que lorsque sa part se lit dans la légende. */
	protected function getShareOutcome(bool $isCashReceipts, bool $hasOperator): string {

		if($hasOperator) {
			return $isCashReceipts ?
				s("vos dépenses, dont la rémunération et les cotisations de l'exploitant") :
				s("vos charges, dont la rémunération et les cotisations de l'exploitant");
		} else {
			return $isCashReceipts ? s("vos dépenses") : s("vos charges");
		}

	}

	/** Une part de ce qui sort : son poste, ou sa ligne quand elle est prise à son poste. */
	protected function getShareLabel(array $part): string {

		if($part['line'] === NULL) {
			return self::getGroupShort($part['group']);
		} else {
			return ProjectionLineUi::p('line')->values[$part['line']];
		}

	}

	/**
	 * La teinte d'une part de ce qui sort, au format de `\main\DesignUi::getProgress()` : celle de son poste, sauf
	 * l'exploitant, qui n'est pas un poste et garde la teinte que le dossier de gestion lui donne. Les salaires gardent
	 * celle du travail.
	 */
	protected function getShareColor(array $part): array {

		if($part['line'] === ProjectionLine::OPERATOR_REMUNERATION) {
			return \overview\ManagementFileUi::SHARE_OWNER;
		} else {
			return self::getGroupColor($part['group']);
		}

	}

	/* ---------------------------------------------------------------- onglet Résultat */

	/** Le compte de résultat commenté : chaque ligne sous le seul solde intermédiaire qu'elle nourrit. */
	public function getResult(\structure\Structure $eStructure, Projection $eProjection): string {

		$isReference = $eProjection['isReference'];
		$hasGaps = $eProjection['hasGaps'];

		if($hasGaps) {
			$columns = ' projection-lines-done';
		} else if($isReference) {
			$columns = ' projection-lines-same';
		} else {
			$columns = '';
		}

		$h = '<div id="projection-result">';

			$h .= $this->getShare($eProjection);

			if($eProjection['monthly'] === 'result') {
				$h .= $this->getResultByMonth($eStructure, $eProjection);
				$h .= '</div>';
				return $h;
			}

			$h .= '<div class="util-table util-table-hover projection-lines'.$columns.'">';

				$h .= '<div class="util-table-head">';
					$h .= '<div class="text-end">'.$this->getMonthlyLink($eStructure, $eProjection, 'result').'</div>';
					if($isReference) {
						$h .= '<div class="text-end projection-done">'.s("Réalisé {year}", ['year' => $this->getReferenceYear($eProjection)]).'</div>';
					}
					$h .= '<div class="text-end">'.s("Prévu {year}", ['year' => self::getYear($eProjection['startDate'], $eProjection['endDate'])]).'</div>';
					if($hasGaps) {
						$h .= '<div class="text-end">'.s("Écart").'</div>';
					}
				$h .= '</div>';

				foreach(ProjectionSetting::BALANCES as $balance) {

					foreach($eProjection['balanceLines'][$balance] as $line) {

						$eProjectionLine = $eProjection['cProjectionLine'][$line];

						$h .= '<div class="util-table-row'.($eProjectionLine['isChanged'] ? ' util-table-row-state util-deck-accent-todo' : '').'">';

							$h .= '<div>'.$this->getResultLabel($eProjectionLine).'</div>';

							if($isReference) {
								$h .= '<div class="text-end projection-done'.$this->getNegativeClass($eProjectionLine['reference']).'">'.$this->getMoney($eProjectionLine['reference']).'</div>';
							}

							$h .= '<div class="text-end'.$this->getNegativeClass($eProjectionLine['value']).'">';
								$h .= ($eProjectionLine['value'] === NULL) ?
									$this->getSettingsLink(s("Saisir"), $eProjectionLine['group']) :
									$this->getMoney($eProjectionLine['value']);
							$h .= '</div>';

							if($hasGaps) {
								$h .= '<div class="text-end">'.$this->getVariation($eProjectionLine['variation']).'</div>';
							}

						$h .= '</div>';

					}

					$h .= '<div class="util-table-row projection-balance">';

						$h .= '<div>';
							$h .= '<b>'.self::getBalanceTitle($balance).'</b>';
							$h .= '<div class="font-sm">'.self::getBalanceExplanation($balance).'</div>';
						$h .= '</div>';

						if($isReference) {
							$h .= '<div class="text-end projection-done'.$this->getNegativeClass($eProjection['referenceBalances'][$balance]).'"><b>'.$this->getMoney($eProjection['referenceBalances'][$balance]).'</b></div>';
						}

						$h .= '<div class="text-end'.$this->getNegativeClass($eProjection['balances'][$balance]).'"><b>'.(($eProjection['balances'][$balance] === NULL) ? s("à estimer") : $this->getMoney($eProjection['balances'][$balance])).'</b></div>';

						if($hasGaps) {
							$h .= '<div class="text-end">'.$this->getVariation($eProjection['balancesVariation'][$balance]).'</div>';
						}

					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le compte de résultat ouvert au mois, une colonne par mois de la période puis l'année (Q1 A, planche
	 * q6-a). Les libellés y perdent leurs précisions, que l'année garde, et la colonne qui les porte reste
	 * figée quand les mois défilent (CL-48). Le réalisé mois par mois viendra avec la trésorerie (R33).
	 */
	protected function getResultByMonth(\structure\Structure $eStructure, Projection $eProjection): string {

		$h = '<div class="'.($eProjection['isMonthsWide'] ? 'util-overflow-xl' : 'util-overflow-lg').' stick-xs">';
			$h .= '<div class="util-table util-table-hover util-table-sticky util-table-sticky-column projection-lines projection-months">';

				$h .= '<div class="util-table-head">';
					$h .= '<div class="projection-months-unit">'.s("En euros").' '.$this->getMonthlyLink($eStructure, $eProjection, 'result').'</div>';
					foreach($eProjection['months'] as $month) {
						$h .= '<div class="text-end">'.\util\DateUi::monthYearShort($month).'</div>';
					}
					$h .= '<div class="text-end">'.s("Année").'</div>';
				$h .= '</div>';

				foreach(ProjectionSetting::BALANCES as $balance) {

					foreach($eProjection['balanceLines'][$balance] as $line) {

						$eProjectionLine = $eProjection['cProjectionLine'][$line];

						$h .= '<div class="util-table-row'.($eProjectionLine['isChanged'] ? ' util-table-row-state util-deck-accent-todo' : '').'">';

							$h .= '<div>';
								$h .= '<div class="projection-label">';
									$h .= '<span class="projection-sign">'.($eProjectionLine['product'] ? '+' : '-').'</span>';
									$h .= '<div>'.ProjectionLineUi::p('line')->values[$line].'</div>';
								$h .= '</div>';
							$h .= '</div>';

							if($eProjectionLine['months'] === NULL) {

								$h .= str_repeat('<div></div>', count($eProjection['months']));
								$h .= '<div class="text-end">'.$this->getSettingsLink(s("Saisir"), $eProjectionLine['group']).'</div>';

							} else {

								foreach($eProjectionLine['months'] as $value) {
									$h .= '<div class="text-end'.$this->getNegativeClass($value).'">'.$this->getMonthAmount($value).'</div>';
								}

								$h .= '<div class="text-end'.$this->getNegativeClass($eProjectionLine['value']).'">'.$this->getMonthAmount($eProjectionLine['value']).'</div>';

							}

						$h .= '</div>';

					}

					$h .= '<div class="util-table-row projection-balance">';

						$h .= '<div><b>'.self::getBalanceTitle($balance).'</b></div>';

						// Un solde à estimer le dit une fois, dans la colonne de l'année
						foreach($eProjection['balancesByMonth'][$balance] as $value) {
							$h .= '<div class="text-end'.$this->getNegativeClass($value).'"><b>'.(($value === NULL) ? '' : $this->getNumber($value)).'</b></div>';
						}

						$h .= '<div class="text-end'.$this->getNegativeClass($eProjection['balances'][$balance]).'"><b>'.(($eProjection['balances'][$balance] === NULL) ? s("à estimer") : $this->getNumber($eProjection['balances'][$balance])).'</b></div>';

					$h .= '</div>';

				}

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'icône qui ouvre ou referme le compte de résultat ou la trésorerie au mois, sur l'adresse de la
	 * page : la période et le poste de Paramétrage s'y gardent, même quand une saisie redessine l'onglet.
	 * Un poste choisi dans le menu change l'adresse sans recharger : `ProjectionGroup.select()` reporte le
	 * poste sur le lien.
	 */
	protected function getMonthlyLink(\structure\Structure $eStructure, Projection $eProjection, string $monthly): string {

		$url = self::url($eStructure, substr($eProjection['startDate'], 0, 7));

		if($eProjection['selectedGroup'] !== NULL) {
			$url = \util\HttpUi::setArgument($url, 'group', $eProjection['selectedGroup']);
		}

		return '<span class="projection-monthly">'.new \main\ChartUi()->getMonthlyLink($eProjection['monthly'], $monthly, $url).'</span>';

	}

	/** Un montant d'une ligne au mois, sans unité : la tête de la table la donne une fois. Un mois à zéro s'efface. */
	protected function getMonthAmount(float $value): string {

		if(round($value) === 0.0) {
			return '<span class="color-muted">0</span>';
		}

		return $this->getNumber($value);

	}

	protected function getResultLabel(ProjectionLine $eProjectionLine): string {

		$parts = [];

		if($eProjectionLine['bank'] === FALSE) {
			$parts[] = s("Hors banque");
		}

		if($eProjectionLine['isChanged']) {
			$parts[] = s("Le calcul a changé depuis votre saisie").' · '.$this->getSettingsLink(s("Voir dans Paramétrage"), $eProjectionLine['group']);
		} else if($eProjectionLine['isEntered']) {
			$parts[] = s("Saisi le {date}", ['date' => \util\DateUi::numeric($eProjectionLine['updatedAt'], \util\DateUi::DATE)]);
		}

		$h = '<div class="projection-label">';
			$h .= '<span class="projection-sign">'.($eProjectionLine['product'] ? '+' : '-').'</span>';
			$h .= '<div>';
				$h .= ProjectionLineUi::p('line')->values[$eProjectionLine['line']];
				if($parts !== []) {
					$h .= '<div class="font-sm">'.implode(' · ', $parts).'</div>';
				}
				$h .= $this->getSignal($eProjectionLine);
				$h .= $this->getComment($eProjectionLine);
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/** Un montant tiré tel quel d'une source qui surprend le dit sur sa ligne (décision 11 B du 2026-10-19). */
	protected function getSignal(ProjectionLine $eProjectionLine): string {

		if($eProjectionLine['signal'] === NULL) {
			return '';
		}

		$text = match($eProjectionLine['signal']['type']) {
			'negative' => s("Montant négatif, à vérifier dans votre comptabilité"),
			'short' => s("Sur {value} mois seulement, pour un prévisionnel de 12 mois", $eProjectionLine['signal']['months']),
		};

		return '<div class="font-sm color-todo">'.\Asset::icon('exclamation-circle').' '.$text.'</div>';

	}

	/* ---------------------------------------------------------------- onglet Cascade */

	/** Chaque poste avance ou recule depuis le précédent, sur une même échelle, jusqu'à ce qui reste. */
	public function getCascade(Projection $eProjection): string {

		$cascade = $eProjection['cascade'];
		$zero = '<span class="projection-cascade-zero" style="left: '.$cascade['zero'].'%"></span>';

		$h = '<div id="projection-cascade">';

			$h .= $this->getShare($eProjection);

			$h .= '<div class="util-card projection-cascade">';

				$h .= '<div class="projection-cascade-head font-sm">';
					$h .= ($eProjection['hasVat'] === FALSE) ?
						s("De vos ventes à ce qui reste, en {year}, TVA comprise", ['year' => self::getYear($eProjection['startDate'], $eProjection['endDate'])]) :
						s("De vos ventes à ce qui reste, en {year}, hors taxes", ['year' => self::getYear($eProjection['startDate'], $eProjection['endDate'])]);
				$h .= '</div>';

				$isFirst = TRUE;

				foreach($eProjection['groups'] as $group => $values) {

					$classBar = $values['isProduct'] ? 'projection-cascade-in' : 'projection-cascade-out';

					if($values['value'] === NULL) {
						$amount = $this->getSettingsLink(s("Saisir"), $group);
					} else {
						$amount = $this->getSigned($values['isProduct'] ? $values['value'] : -$values['value']);
					}

					$h .= '<div class="projection-cascade-step">';

						$h .= '<div class="projection-cascade-label"><span>'.self::getGroupTitle($group).'</span><span>'.$amount.'</span></div>';

						// Le zéro vient après la barre pour passer devant elle
						$h .= '<div class="projection-cascade-track">';
							if($values['value'] !== NULL) {
								$h .= '<div class="projection-cascade-bar '.$classBar.'" style="left: '.$cascade['steps'][$group]['left'].'%; width: '.$cascade['steps'][$group]['width'].'%"></div>';
							}
							$h .= $zero;
						$h .= '</div>';

						if($isFirst and $cascade['isBelowZero']) {
							$h .= '<div class="projection-cascade-zero-label font-sm" style="left: '.$cascade['zero'].'%">'.$this->getMoney(0).'</div>';
						}

						if($values['changed'] > 0) {
							$h .= '<div class="font-sm color-todo">'.\Asset::icon('exclamation-circle').' '.s("Le calcul a changé depuis votre saisie").' · '.$this->getSettingsLink(s("Voir dans Paramétrage"), $group).'</div>';
						}

					$h .= '</div>';

					if($group === ProjectionSetting::LABOUR) {
						$h .= $this->getCascadeMark(s("Ce que l'activité dégage (EBE)"), $eProjection['balances'][ProjectionSetting::GROSS_OPERATING_SURPLUS], $cascade['grossOperatingSurplus'], $zero);
					}

					$isFirst = FALSE;

				}

				$h .= $this->getCascadeMark(s("Ce qui reste à la fin de l'année"), $eProjection['result'], $cascade['result'], $zero, 'projection-cascade-final');

				if($eProjection['isReference']) {
					$h .= '<p class="font-sm projection-cascade-note">'.s("En {year}, l'activité a dégagé {grossOperatingSurplus} et l'année s'est terminée à {result}.", [
						'year' => $this->getReferenceYear($eProjection),
						'grossOperatingSurplus' => $this->getMoney($eProjection['referenceBalances'][ProjectionSetting::GROSS_OPERATING_SURPLUS]),
						'result' => $this->getMoney($eProjection['referenceBalances'][ProjectionSetting::RESULT]),
					]).'</p>';
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	protected function getCascadeMark(string $label, ?float $value, float $position, string $zero, string $class = ''): string {

		$h = '<div class="projection-cascade-mark'.($class === '' ? '' : ' '.$class).'">';
			$h .= '<div class="projection-cascade-label"><span>'.$label.'</span><b>'.($value === NULL ? s("à estimer") : $this->getMoney($value)).'</b></div>';
			$h .= '<div class="projection-cascade-track projection-cascade-track-mark">'.$zero.'<span class="projection-cascade-tick" style="left: '.$position.'%"></span></div>';
		$h .= '</div>';

		return $h;

	}

	/* ---------------------------------------------------------------- onglet Paramétrage */

	public function getSettingsFigures(Projection $eProjection): string {

		$previous = $this->getReferenceYear($eProjection);

		$figures = [
			[$eProjection['products'], $eProjection['isCashReceipts'] ? s("Recettes prévues") : s("Produits prévus"), $eProjection['productsDifference']],
			[$eProjection['charges'], $eProjection['isCashReceipts'] ? s("Dépenses prévues") : s("Charges prévues"), $eProjection['chargesDifference']],
			[$eProjection['result'], s("Résultat prévu"), $eProjection['resultDifference']],
		];

		$items = [];

		foreach($figures as [$value, $label, $variation]) {

			$items[] = \main\DesignUi::getFiguresLineItem(
				$value === NULL ? s("à estimer") : $this->getMoney($value),
				$label,
				// « = sur 2025 » ne se lit pas : un écart nul n'écrit rien sous le chiffre
				more: ($variation === NULL or $variation['good'] === NULL) ? '' : \main\DesignUi::getFigureVariation(s("{value} sur {year}", ['value' => $this->getVariationText($variation), 'year' => $previous]), $variation['good'] ? 'good' : 'bad')
			);

		}

		return \main\DesignUi::getFiguresLine($items, 'mb-2', id: 'projection-settings-figures');

	}

	/**
	 * Les postes en menu, un seul montré à la fois, dans la colonne de côté. La colonne reste une colonne sous 992 px :
	 * les sept montants s'y comparent d'un coup d'œil, là où une rangée qui défile en cacherait la moitié.
	 */
	protected function getGroupMenu(Projection $eProjection): string {

		$options = '';

		// Les postes que la période montre, le poste TVA d'un redevable seulement
		foreach(array_keys($eProjection['settingsGroups']) as $group) {

			$label = '<span>'.self::getGroupName($group).'</span>';

			if(self::hasGroupMenuValue($eProjection, $group)) {
				$label .= $this->getGroupMenuValue($eProjection, $group);
			}

			$options .= \main\DesignUi::getFilterOption($label, ['id' => 'projection-option-'.$group, 'data-group' => $group, 'onclick' => 'ProjectionGroup.select(this)'], $group === $eProjection['selectedGroup']);

		}

		return \main\DesignUi::getFilterNav($options, 'menu');

	}

	/**
	 * Le dernier poste se lit en solde signé, que sa tête seule dit : le menu ne signale que ce qui reste à
	 * estimer. La trésorerie n'a pas de total, ses lignes ne s'additionnent pas.
	 * Les investissements n'ont rien à estimer : sans achat prévu, le menu ne porte pas de montant.
	 */
	public static function hasGroupMenuValue(Projection $eProjection, string $group): bool {

		$values = $eProjection['settingsGroups'][$group];

		if($values['isTreasury']) {
			return ($values['missing'] > 0);
		}

		if($values['isInvestment']) {
			return $eProjection['cProjectionInvestment']->notEmpty();
		}

		return (
			$group !== ProjectionSetting::OTHER or
			$values['value'] === NULL
		);

	}

	/**
	 * La valeur d'un poste au bout de son entrée du menu, un montant ou « à estimer ». C'est une valeur et non un
	 * compte : elle s'écrit en texte, pas dans un compteur.
	 */
	public function getGroupMenuValue(Projection $eProjection, string $group): string {

		$value = $eProjection['settingsGroups'][$group]['value'];

		return '<span id="projection-menu-'.$group.'" class="util-filter-option-value">'.($value === NULL ? s("à estimer") : $this->getMoney($value)).'</span>';

	}

	/**
	 * Un poste, sa question, ce qu'il vaut et d'où, et ses lignes, montré quand le menu le choisit. Les
	 * investissements s'ajoutent par un bouton au-dessus du poste, qui se montre et se cache avec lui.
	 */
	public function getGroup(\structure\Structure $eStructure, Projection $eProjection, string $group): string {

		$values = $eProjection['settingsGroups'][$group];

		$h = '<div id="projection-deck-'.$group.'" class="projection-deck'.($group === $eProjection['selectedGroup'] ? '' : ' hide').'" data-group="'.$group.'">';

			if($values['isInvestment'] and $eProjection['canUpdate']) {
				$h .= \main\DesignUi::getTitle('h3', self::getGroupName($group), '<div><a href="'.ProjectionInvestmentUi::urlCreate($eProjection).'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter un investissement").'</a></div>');
			}

			$h .= '<div class="util-deck util-deck-open">';

				$h .= $this->getGroupHead($eStructure, $eProjection, $group);

				$fold = '';

				if($values['isVat']) {
					$fold .= $this->getVatSystem($eStructure, $eProjection);
					$fold .= $this->getVatCredit($eStructure, $eProjection);
					$fold .= $this->getVatDeposit($eStructure, $eProjection);
				}

				if($values['isInvestment']) {
					foreach($eProjection['cProjectionInvestment'] as $eProjectionInvestment) {
						$fold .= $this->getInvestment($eProjection, $eProjectionInvestment);
					}
				}

				foreach($values['cProjectionLine'] as $eProjectionLine) {
					$fold .= $this->getLine($eStructure, $eProjection, $eProjectionLine);
				}

				// Un poste sans rangée, les investissements avant le premier achat, n'a pas de pli : son filet resterait seul sous la tête
				if($fold !== '') {
					$h .= '<div class="util-deck-fold">'.$fold.'</div>';
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un investissement prévu : son mois, et quand la TVA s'en déduit, son taux et ce qui sort du compte, taxes
	 * comprises. Son montant et sa roue l'ouvrent au panneau de modification.
	 */
	protected function getInvestment(Projection $eProjection, ProjectionInvestment $eProjectionInvestment): string {

		$month = \util\DateUi::textual($eProjectionInvestment['monthKey'].'-01', \util\DateUi::MONTH_YEAR);

		if($eProjectionInvestment['vat'] === NULL) {
			$sub = s("En {month}", ['month' => $month]);
		} else {
			$sub = s("En {month} · TVA à {rate}, soit {value} TTC", [
				'month' => $month,
				'rate' => self::getRate($eProjectionInvestment['vatRate']),
				'value' => $this->getMoney($eProjectionInvestment['amountIncludingVat']),
			]);
		}

		$amount = $this->getMoney($eProjectionInvestment['amount']);

		$h = '<div id="projection-investment-'.$eProjectionInvestment['id'].'" class="util-deck-row">';

			$h .= '<div class="util-deck-row-name">';
				$h .= '<b>'.encode($eProjectionInvestment['name']).'</b>';
				$h .= '<div class="font-sm">'.$sub.'</div>';
			$h .= '</div>';

			$h .= '<div class="text-end projection-amount">';

				if($eProjection['canUpdate']) {

					$url = ProjectionInvestmentUi::urlUpdate($eProjectionInvestment, $eProjection);

					$items = '<a href="'.$url.'" class="dropdown-item">'.s("Modifier").'</a>';
					$items .= '<div class="dropdown-divider"></div>';
					$items .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/projection/investment:doDelete').'" post-id="'.$eProjectionInvestment['id'].'"'.$this->getMonthlyPost($eProjection).' class="dropdown-item" data-confirm="'.s("Supprimer cet investissement ?").'">'.s("Supprimer").'</a>';

					$h .= '<a href="'.$url.'" class="util-quick">'.$amount.'</a> ';
					$h .= \main\DesignUi::getGear($items, encode($eProjectionInvestment['name']));

				} else {
					$h .= $amount;
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	public function getGroupHead(\structure\Structure $eStructure, Projection $eProjection, string $group): string {

		$values = $eProjection['settingsGroups'][$group];

		if($values['isTreasury']) {
			// Ses lignes vont dans les deux sens et ne font pas un total : la question suffit
			$summary = '';
		} else if($values['isInvestment']) {

			if($eProjection['cProjectionInvestment']->empty()) {
				$summary = s("Aucun achat prévu");
			} else if($eProjection['hasVat'] === FALSE) {
				$summary = s("{value} · ne change pas votre résultat", $this->getMoney($values['value']));
			} else {
				$summary = s("{value} HT · ne change pas votre résultat", $this->getMoney($values['value']));
			}

		} else if($values['value'] === NULL) {
			$summary = s("À estimer");
		} else {

			// Chaque poste est d'un seul côté et se lit sans signe, sauf le dernier, qui mêle produits et charges et se lit en solde
			$summary = ($group === ProjectionSetting::OTHER) ?
				$this->getSign($values['isProduct'] ? $values['value'] : -$values['value']).$this->getMoney($values['value']) :
				$this->getMoney($values['value']);

			// Une saisie compte parmi les origines du total, sans quoi il passerait pour un calcul
			$origins = $values['hasEntered'] ? [s("votre saisie")] : [];

			foreach($values['origins'] as $source) {
				$origins[] = $this->getSourcePhrase($eStructure, $eProjection, $source, link: FALSE);
			}

			if($origins !== []) {
				$summary .= ' · '.s("d'après {value}", implode(' '.s("et").' ', $origins));
			}

		}

		if($values['changed'] > 0) {
			$aside = s("Le calcul a changé");
		} else if($values['missing'] > 0) {
			$aside = p("{value} ligne à saisir", "{value} lignes à saisir", $values['missing']);
		} else {
			$aside = NULL;
		}

		// Seul à l'écran, le poste ne se replie pas : le menu en choisit un autre
		return \main\DesignUi::getDeckHead(
			self::getGroupIcon($group),
			'accounting',
			self::getGroupQuestion($group),
			$summary,
			aside: $aside,
			attributes: ['id' => 'projection-group-'.$group],
			asideAttributes: ['class' => 'color-todo']
		);

	}

	/**
	 * Une ligne de Paramétrage : ce qu'elle contient, d'où vient son calcul, sa saisie, et sous elle la
	 * case qui s'ouvre au clic sur le montant, sur toute la largeur pour ne pas élargir la colonne.
	 */
	public function getLine(\structure\Structure $eStructure, Projection $eProjection, ProjectionLine $eProjectionLine): string {

		$line = $eProjectionLine['line'];
		$canUpdate = $eProjection['canUpdate'];
		$id = 'projection-edit-'.$line;

		$description = ProjectionLineUi::getDescription($line);

		$h = '<div id="projection-line-'.$line.'">';

			$h .= '<div class="util-deck-row'.($eProjectionLine['isChanged'] ? ' util-deck-row-state util-deck-accent-todo' : '').'">';

				$h .= '<div class="util-deck-row-name">';
					$h .= '<b>'.$this->getLineName($eProjection, $line).'</b>';
					if($description !== NULL) {
						$h .= '<div class="util-annotation">'.$description.'</div>';
					}
					// Un investissement prévu n'a pas de fiche d'immobilisation, donc pas de dotation calculée (Q4)
					if($line === ProjectionLine::DEPRECIATION and $eProjection['cProjectionInvestment']->notEmpty()) {
						$h .= '<div class="util-annotation">'.s("Vos investissements prévus n'ajoutent aucune dotation. Saisissez-la ici si vous la connaissez.").'</div>';
					}
					$h .= $this->getSourceLine($eStructure, $eProjection, $eProjectionLine);
					$h .= $this->getLoansMissing($eStructure, $eProjectionLine);
					$h .= $this->getSignal($eProjectionLine);
					$h .= $this->getEntered($eStructure, $eProjection, $eProjectionLine);
					$h .= $this->getComment($eProjectionLine);
				$h .= '</div>';

				$h .= '<div class="text-end projection-amount">';

					if($eProjectionLine['isEntered'] and $eProjectionLine['calculated'] !== NULL) {
						$h .= '<s>'.$this->getMoney($eProjectionLine['calculated']).'</s> ';
					}

					$amount = ($eProjectionLine['value'] === NULL) ? s("Saisir") : $this->getMoney($eProjectionLine['value']);

					$h .= $canUpdate ? \main\QuickInlineUi::open($amount, $id) : $amount;

				$h .= '</div>';

			$h .= '</div>';

			if($canUpdate) {
				$h .= $this->getEdit($eStructure, $eProjection, $eProjectionLine, $id);
			}

		$h .= '</div>';

		return $h;

	}

	/** Le nom d'une ligne ; celui de la TVA d'avant la période dit laquelle. */
	protected function getLineName(Projection $eProjection, string $line): string {

		if($line !== ProjectionLine::VAT_PREVIOUS) {
			return ProjectionLineUi::p('line')->values[$line];
		}

		$previous = $eProjection['vat']['previous'];

		$values = [
			'period' => $this->getVatPeriod($eProjection['vat']['frequency'], $previous['from']),
			'month' => \util\DateUi::textual($previous['limit'].'-01', \util\DateUi::MONTH_YEAR),
		];

		// L'annuelle du simplifié agricole solde une année dont les acomptes sont déjà versés
		return ($eProjection['vat']['cerfa'] === \vat\Declaration::CA12A) ?
			s("TVA {period}, soldée en {month}", $values) :
			s("TVA {period}, déclarée en {month}", $values);

	}

	/**
	 * Une période de déclaration dans une phrase : « du 4e trimestre 2025 », « de décembre 2025 », « de 2025 », ou
	 * « de l'exercice 2025-2026 » pour une annuelle sur l'exercice.
	 */
	/** L'année d'une CA12A après « due » : « due pour 2025 » se lit mieux que « due de 2025 ». */
	protected function getVatYearFor(string $from): string {

		$year = substr($from, 0, 4);

		return (substr($from, 5) === '01-01') ?
			s("pour {year}", ['year' => $year]) :
			s("pour l'exercice {year}-{next}", ['year' => $year, 'next' => (int)$year + 1]);

	}

	protected function getVatPeriod(string $vatFrequency, string $from): string {

		$year = substr($from, 0, 4);

		return match($vatFrequency) {
			Projection::MONTHLY => s("de {month}", ['month' => \util\DateUi::textual($from, \util\DateUi::MONTH_YEAR)]),
			Projection::QUARTERLY => match(intdiv((int)substr($from, 5, 2) - 1, 3) + 1) {
				1 => s("du 1er trimestre {year}", ['year' => $year]),
				2 => s("du 2e trimestre {year}", ['year' => $year]),
				3 => s("du 3e trimestre {year}", ['year' => $year]),
				4 => s("du 4e trimestre {year}", ['year' => $year]),
			},
			Projection::ANNUALLY => (substr($from, 5) === '01-01') ?
				s("de {year}", ['year' => $year]) :
				s("de l'exercice {year}-{next}", ['year' => $year, 'next' => (int)$year + 1]),
		};

	}

	/**
	 * Le régime et la fréquence de TVA que le prévisionnel suppose, d'après l'exercice qui couvre son début, et
	 * leur choix dans un menu qui ne propose que les couples qui existent.
	 */
	protected function getVatSystem(\structure\Structure $eStructure, Projection $eProjection): string {

		$vat = $eProjection['vat'];

		$parts = [];

		if($vat['isSystemEntered'] === FALSE) {
			$parts[] = match($vat['systemSource']) {
				'financialYear' => s("D'après votre exercice {year}", ['year' => $vat['eFinancialYear']->getLabel()]),
				'projection' => s("D'après votre prévisionnel de {period}", ['period' => lcfirst(self::getPeriod($eProjection['eProjectionPrevious']['startDate'], $eProjection['eProjectionPrevious']['endDate']))]),
				'normal' => s("Le réel simplifié de votre exercice {year} disparaît, le prévisionnel suppose donc le réel normal chaque trimestre", ['year' => $vat['eFinancialYear']->getLabel()]),
				'default' => $vat['eFinancialYear']->empty() ?
					s("Sans comptabilité dans Ouvretaferme, le prévisionnel suppose le simplifié agricole") :
					s("Votre exercice ne dit pas comment vous déclarez la TVA, le prévisionnel suppose donc le simplifié agricole"),
			};
		} else {
			$parts = array_merge($parts, $this->getVatEntered($eStructure, $eProjection, 'system'));
		}

		if($vat['isComputed'] === FALSE) {
			$parts[] = s("La TVA du réel simplifié n'entre pas encore dans la trésorerie");
		}

		$value = $this->getVatSystemName($vat['system'], $vat['frequency']);

		if($eProjection['canUpdate']) {

			$choices = '';

			foreach($vat['choices'] as [$vatSystem, $vatFrequency]) {

				$selected = ($vatSystem === $vat['system'] and $vatFrequency === $vat['frequency']);

				$choices .= '<a data-ajax="/projection/projection:doUpdateVat" post-structure="'.$eStructure['id'].'" post-start="'.substr($eProjection['startDate'], 0, 7).'" post-panel="system" post-vat-system="'.$vatSystem.'" post-vat-frequency="'.$vatFrequency.'"'.$this->getMonthlyPost($eProjection).' class="dropdown-item'.($selected ? ' selected' : '').'">'.$this->getVatSystemName($vatSystem, $vatFrequency).'</a>';

			}

			$value = '<a class="dropdown-toggle util-quick" data-dropdown="bottom-end">'.$value.'</a><div class="dropdown-list"><div class="dropdown-title">'.s("Vous déclarez la TVA").'</div>'.$choices.'</div>';

		}

		return $this->getVatRow('system', s("Régime et fréquence"), $parts, $value, $vat['isSystemEntered']);

	}

	/** Le crédit d'une CA3 ou d'une CA12A : remboursé dès le seuil, ou reporté (R25). */
	protected function getVatCredit(\structure\Structure $eStructure, Projection $eProjection): string {

		$vat = $eProjection['vat'];

		if($vat['isComputed'] === FALSE) {
			return '';
		}

		$parts = [];

		if($vat['isCreditEntered'] === FALSE) {
			$parts[] = match($vat['creditSource']) {
				'declaration' => s("Comme votre dernière déclaration, qui reporte son crédit"),
				'default' => ($vat['cerfa'] === \vat\Declaration::CA12A) ?
					s("Un crédit se rembourse à partir de {minimum}", ['minimum' => $this->getMoney(\vat\VatSetting::REFUND_MINIMUM_ANNUAL)]) :
					s("Un crédit se rembourse à partir de {minimum}, ou de {december} en fin d'année", ['minimum' => $this->getMoney(\vat\VatSetting::REFUND_MINIMUM_PERIODIC), 'december' => $this->getMoney(\vat\VatSetting::REFUND_MINIMUM_ANNUAL)]),
			};
		} else {
			$parts = array_merge($parts, $this->getVatEntered($eStructure, $eProjection, 'credit'));
		}

		$value = ProjectionUi::p('vatCredit')->values[$vat['credit']];

		if($eProjection['canUpdate']) {

			$choices = '';

			foreach([Projection::REFUND, Projection::CARRY] as $vatCredit) {
				$choices .= '<a data-ajax="/projection/projection:doUpdateVat" post-structure="'.$eStructure['id'].'" post-start="'.substr($eProjection['startDate'], 0, 7).'" post-panel="credit" post-vat-credit="'.$vatCredit.'"'.$this->getMonthlyPost($eProjection).' class="dropdown-item'.($vatCredit === $vat['credit'] ? ' selected' : '').'">'.ProjectionUi::p('vatCredit')->values[$vatCredit].'</a>';
			}

			$value = '<a class="dropdown-toggle util-quick" data-dropdown="bottom-end">'.$value.'</a><div class="dropdown-list"><div class="dropdown-title">'.s("Un crédit de TVA est").'</div>'.$choices.'</div>';

		}

		return $this->getVatRow('credit', s("Crédit de TVA"), $parts, $value, $vat['isCreditEntered']);

	}

	/**
	 * Les acomptes d'une CA12A (R22) : le montant de chacun, d'après la déclaration ou la comptabilité de
	 * l'année d'avant, la TVA de chaque trimestre la première année, ou à saisir. Il se saisit.
	 */
	protected function getVatDeposit(\structure\Structure $eStructure, Projection $eProjection): string {

		$vat = $eProjection['vat'];

		if($vat['isComputed'] === FALSE or $vat['cerfa'] !== \vat\Declaration::CA12A) {
			return '';
		}

		$year = $vat['years'][1];

		$values = [
			'year' => $this->getVatPeriod(Projection::ANNUALLY, $vat['years'][0]['from']),
			'yearFor' => $this->getVatYearFor($vat['years'][0]['from']),
			'maximum' => $this->getMoney(\vat\VatSetting::DEPOSIT_EXEMPTION_MAXIMUM),
		];

		$parts = [];

		if($vat['isDepositEntered']) {
			$parts = array_merge($parts, $this->getVatEntered($eStructure, $eProjection, 'deposit'));
		} else if($vat['depositSource'] === 'firstYear') {
			$parts[] = s("Votre première année redevable, chaque acompte vaut la TVA de son trimestre");
		} else if($vat['depositSource'] === 'unknown') {
			$parts[] = s("Ni déclaration ni exercice clos ne disent la TVA due {yearFor}", $values);
		} else {
			$parts[] = match($vat['depositReason']) {
				'nothingDue' => s("Aucune TVA due {yearFor}", $values),
				'exempt' => s("Aucun acompte, la TVA {year} avant immobilisations reste sous {maximum}", $values),
				'share' => match($vat['depositSource']) {
					'declaration' => s("Un cinquième de la TVA due {yearFor}, d'après votre déclaration", $values),
					'accounting' => s("Un cinquième de la TVA due {yearFor}, d'après votre comptabilité", $values),
				},
			};
		}

		$months = array_map(fn(string $month) => \util\DateUi::getMonthName((int)substr($month, 5, 2)), $year['depositMonths']);
		$last = array_pop($months);

		if($vat['deposit'] === NULL) {
			$value = ($vat['depositSource'] === 'firstYear') ? s("TVA de chaque trimestre") : s("Saisir");
		} else if($vat['deposit'] === 0.0) {
			$value = s("Aucun");
		} else {
			$value = s("{value} en {list} et {last}", ['value' => $this->getMoney($vat['deposit']), 'list' => implode(', ', $months), 'last' => $last]);
		}

		// Comme une ligne saisie, le calcul remplacé reste lisible
		$calculated = ($vat['isDepositEntered'] and $vat['computedDeposit'] !== NULL) ? '<s>'.$this->getMoney($vat['computedDeposit']).'</s> ' : '';

		if($eProjection['canUpdate']) {

			$id = 'projection-vat-deposit-field';

			$form = new \util\FormUi();

			$field = $form->inputGroup(
				$form->number('vatDeposit', $vat['deposit'], ['class' => 'text-end', 'step' => 0.01, 'min' => 0]).
				$form->unit(s("€ par acompte")),
				['data-wrapper' => 'vatDeposit']
			);

			$value = \main\QuickInlineUi::get($id, \main\QuickInlineUi::open($value), '/projection/projection:doUpdateVat', [
				'structure' => $eStructure['id'],
				'start' => substr($eProjection['startDate'], 0, 7),
				'panel' => 'deposit',
				'monthly' => $eProjection['monthly'],
			], $field, submitOnBlur: TRUE, class: 'util-quick-inline-fill util-quick-inline-amount');

		}

		return $this->getVatRow('deposit', s("Acomptes"), $parts, $calculated.$value, $vat['isDepositEntered']);

	}

	/** Une hypothèse saisie se dit comme une ligne saisie, et se défait par le retour au calcul de son panneau. */
	protected function getVatEntered(\structure\Structure $eStructure, Projection $eProjection, string $panel): array {

		$parts = [s("Saisi par vous")];

		if($eProjection['canUpdate']) {
			$parts[] = $this->getVatReset($eStructure, $eProjection, $panel);
		}

		return $parts;

	}

	protected function getVatReset(\structure\Structure $eStructure, Projection $eProjection, string $panel): string {
		return '<a data-ajax="/projection/projection:doResetVat" post-structure="'.$eStructure['id'].'" post-start="'.substr($eProjection['startDate'], 0, 7).'" post-panel="'.$panel.'"'.$this->getMonthlyPost($eProjection).'>'.s("Revenir au calcul").'</a>';
	}

	protected function getVatRow(string $panel, string $label, array $parts, string $value, bool $isEntered): string {

		$h = '<div id="projection-vat-'.$panel.'">';
			$h .= '<div class="util-deck-row">';
				$h .= '<div class="util-deck-row-name">';
					$h .= '<b>'.$label.'</b>';
					if($parts !== []) {
						// Le même découpage que l'origine d'une ligne (getSourceLine())
						$h .= '<div class="font-sm">'.implode("\u{A0}· ", array_map(fn(string $part) => '<span class="projection-source-part">'.$part.'</span>', $parts)).'</div>';
					}
				$h .= '</div>';
				$h .= '<div class="text-end projection-amount">'.$value.'</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected function getVatSystemName(string $vatSystem, string $vatFrequency): string {

		return s("{system}, {frequency}", [
			'system' => ProjectionUi::p('vatSystem')->values[$vatSystem],
			'frequency' => ProjectionUi::p('vatFrequency')->values[$vatFrequency],
		]);

	}

	/** Un taux de TVA à la précision qu'il a : « 5,5 % », « 20 % ». */
	public static function getRate(float $rate): string {

		$precision = 0;

		while($precision < 2 and round($rate, $precision) !== round($rate, 2)) {
			$precision++;
		}

		return \util\TextUi::number($rate, $precision).'&nbsp;%';

	}

	/**
	 * Le taux de TVA d'une ligne en banque, quand le prévisionnel calcule une CA3 ou une CA12A, et son choix parmi les taux
	 * de la structure, le calcul en tête.
	 */
	protected function getVatRate(\structure\Structure $eStructure, Projection $eProjection, ProjectionLine $eProjectionLine): ?string {

		if($eProjectionLine['vatRateValue'] === NULL) {
			return NULL;
		}

		$rate = self::getRate($eProjectionLine['vatRateValue']);

		$text = match($eProjectionLine['vatRateSource']) {
			'entered' => s("TVA à {rate}", ['rate' => $rate]),
			'reference' => $eProjection['isReferenceClosed'] ?
				s("TVA à {rate}, comme en {year}", ['rate' => $rate, 'year' => $eProjection['reference']['eFinancialYear']->getLabel()]) :
				s("TVA à {rate}, comme dans votre comptabilité", ['rate' => $rate]),
			'default' => s("TVA à {rate} par défaut", ['rate' => $rate]),
		};

		if($eProjection['canUpdate'] === FALSE) {
			return $text;
		}

		$post = 'data-ajax="/projection/projection:doUpdateLine" post-structure="'.$eStructure['id'].'" post-start="'.substr($eProjection['startDate'], 0, 7).'" post-line="'.$eProjectionLine['line'].'"'.$this->getMonthlyPost($eProjection);

		$computedRate = self::getRate($eProjectionLine['vatRateComputed']);

		if($eProjectionLine['vatRateSource'] === 'default' or ($eProjectionLine['vatRateSource'] === 'entered' and $eProjection['referenceVatRates'][$eProjectionLine['line']] === NULL)) {
			$computed = s("Par défaut, {rate}", ['rate' => $computedRate]);
		} else if($eProjection['isReferenceClosed']) {
			$computed = s("Comme en {year}, {rate}", ['year' => $eProjection['reference']['eFinancialYear']->getLabel(), 'rate' => $computedRate]);
		} else {
			$computed = s("Comme dans votre comptabilité, {rate}", ['rate' => $computedRate]);
		}

		$h = '<a class="dropdown-toggle" data-dropdown="bottom-start">'.s("Changer").'</a>';

		$h .= '<div class="dropdown-list">';

			$h .= '<div class="dropdown-title">'.s("Taux de TVA").'</div>';

			$h .= '<a '.$post.' post-vat-rate="" class="dropdown-item'.($eProjectionLine['vatRate'] === NULL ? ' selected' : '').'">'.$computed.'</a>';

			foreach($eProjection['vatRates'] as $vatRate) {
				$selected = ($eProjectionLine['vatRate'] !== NULL and round($eProjectionLine['vatRate'], 2) === round($vatRate, 2));
				$h .= '<a '.$post.' post-vat-rate="'.$vatRate.'" class="dropdown-item'.($selected ? ' selected' : '').'">'.self::getRate($vatRate).'</a>';
			}

		$h .= '</div>';

		return $text.' '.$h;

	}

	protected function getSourceLine(\structure\Structure $eStructure, Projection $eProjection, ProjectionLine $eProjectionLine): string {

		$parts = [];

		if($eProjectionLine['bank'] === FALSE) {
			$parts[] = s("Hors banque");
		}

		if($eProjectionLine['chosen'] !== NULL) {

			$source = s("D'après {value}", $this->getSourcePhrase($eStructure, $eProjection, $eProjectionLine['chosen'], link: TRUE));

			// « Changer » change l'origine du montant, pas le découpage : il s'y colle, sans le séparateur des morceaux
			if(count($eProjectionLine['sources']) > 1 and $eProjection['canUpdate']) {
				$source .= ' '.$this->getSourceChoice($eStructure, $eProjection, $eProjectionLine);
			}

			$parts[] = $source;

		} else if($eProjectionLine['line'] === ProjectionLine::VAT_PREVIOUS and $eProjection['hasAccounting']) {
			// La déclaration se calcule sur l'écran de TVA, d'où elle revient une fois enregistrée
			$parts[] = s("Aucune déclaration enregistrée pour cette période, <link>la calculer</link>", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&from='.$eProjection['vat']['previous']['from'].'&tab=cerfa">']);
		} else if($eProjectionLine['isEntered'] === FALSE) {

			// Un montant saisi n'est plus à estimer, `getEntered()` le date. Une ligne qui vaut zéro par construction,
			// sans source ni demande, n'a rien à estimer non plus (`prepareLine()`)
			if($eProjectionLine['line'] === ProjectionLine::VAT_PREVIOUS) {
				$parts[] = s("À estimer");
			} else if($eProjectionLine['calculated'] === NULL) {
				$parts[] = s("Aucune donnée dans Ouvretaferme, à estimer");
			}

		}

		$vatRate = $this->getVatRate($eStructure, $eProjection, $eProjectionLine);

		if($vatRate !== NULL) {
			$parts[] = $vatRate;
		}

		if($eProjectionLine['isLoansEmpty']) {
			$parts[] = '<a href="'.\loan\LoanUi::urlList($eStructure).'">'.s("Saisir vos emprunts").'</a>';
		}

		$split = $this->getSplit($eProjection, $eProjectionLine);

		if($split !== NULL) {

			// Comme celui de la source, « Changer » se colle à ce qu'il change
			if($eProjectionLine['acceptSplitEqual'] and $eProjection['canUpdate']) {
				$split .= ' '.$this->getSplitChoice($eStructure, $eProjection, $eProjectionLine);
			}

			$parts[] = $split;

		}

		if($parts === []) {
			return '';
		}

		// Chaque morceau passe à la ligne d'un bloc, sauf à être plus long que la ligne. Le séparateur se pose hors du
		// morceau, que peut terminer le menu de « Changer », et l'espace insécable le lie au morceau qui le précède
		$spans = array_map(fn(string $part) => '<span class="projection-source-part">'.$part.'</span>', $parts);

		return '<div class="font-sm">'.implode("\u{A0}· ", $spans).'</div>';

	}

	/**
	 * Comment la ligne se découpe en mois, à la suite de l'origine de son montant (R3). Rien quand il n'y a
	 * rien à répartir, ni quand le découpage suit l'échéancier qui fait déjà le montant.
	 */
	protected function getSplit(Projection $eProjection, ProjectionLine $eProjectionLine): ?string {

		if($eProjectionLine['value'] === NULL or round($eProjectionLine['value']) === 0.0) {
			return NULL;
		}

		return $this->getSplitText($eProjection, $eProjectionLine['split']);

	}

	protected function getSplitText(Projection $eProjection, array $split): ?string {

		$text = match($split['type']) {
			'loans', 'stock' => NULL,
			'months' => s("Mois par mois"),
			'equal' => s("Réparti à parts égales"),
			'sales' => ($split['covered'] >= ProjectionSetting::MONTHS) ?
				s("Réparti comme vos ventes des 12 derniers mois") :
				p("Réparti comme votre mois de ventes", "Réparti comme vos {value} mois de ventes", $split['covered']),
			'reference' => $this->getSplitReference($eProjection, $split['covered']),
			'compensated', 'compensatedSales' => s("Répartition équitable sur toute l'année"),
		};

		if($text !== NULL and $split['isInvoiceDate']) {
			$text = s("{split}, selon la date de vos factures", ['split' => $text]);
		}

		return $text;

	}

	protected function getSplitReference(Projection $eProjection, int $covered): string {

		if($eProjection['isReferenceClosed']) {
			return s("Réparti comme en {year}", ['year' => $eProjection['reference']['eFinancialYear']->getLabel()]);
		}

		if($covered >= ProjectionSetting::MONTHS) {
			return s("Réparti comme vos 12 derniers mois de comptabilité");
		}

		return p("Réparti comme votre mois de comptabilité", "Réparti comme vos {value} mois de comptabilité", $covered);

	}

	/** Une comptabilité qui porte des emprunts que la structure n'a pas saisis le dit sur la ligne des charges financières (CL-02). */
	protected function getLoansMissing(\structure\Structure $eStructure, ProjectionLine $eProjectionLine): string {

		if($eProjectionLine['isLoansMissing'] === FALSE) {
			return '';
		}

		return '<div class="font-sm color-todo">'.\Asset::icon('exclamation-circle').' '.s("Votre comptabilité porte des emprunts que vous n'avez pas saisis").' · <a href="'.\loan\LoanUi::urlList($eStructure).'">'.s("Saisir vos emprunts").'</a></div>';

	}

	/**
	 * Le choix des parts égales (R13), sur une ligne dont le découpage par défaut suit un profil : la seule
	 * où il y a deux façons de répartir.
	 */
	protected function getSplitChoice(\structure\Structure $eStructure, Projection $eProjection, ProjectionLine $eProjectionLine): string {

		$h = '<a class="dropdown-toggle" data-dropdown="bottom-start">'.s("Changer").'</a>';

		$h .= '<div class="dropdown-list">';

			$h .= '<div class="dropdown-title">'.s("Répartir").'</div>';

			foreach([FALSE, TRUE] as $isSplitEqual) {

				$text = $isSplitEqual ? s("À parts égales") : $this->getSplitChoiceText($eProjection, $eProjectionLine['splitDefault']);
				$selected = ($eProjectionLine['isSplitEqual'] === $isSplitEqual);

				$h .= '<a data-ajax="/projection/projection:doUpdateLine" post-structure="'.$eStructure['id'].'" post-start="'.substr($eProjection['startDate'], 0, 7).'" post-line="'.$eProjectionLine['line'].'" post-is-split-equal="'.($isSplitEqual ? 1 : 0).'"'.$this->getMonthlyPost($eProjection).' class="dropdown-item'.($selected ? ' selected' : '').'">'.$text.'</a>';

			}

		$h .= '</div>';

		return $h;

	}

	/** Le découpage par défaut dans le menu qui le choisit, sous « Répartir » : « Comme en 2025 ». */
	protected function getSplitChoiceText(Projection $eProjection, array $split): string {

		return match($split['type']) {
			'reference' => $eProjection['isReferenceClosed'] ?
				s("Comme en {year}", ['year' => $this->getReferenceYear($eProjection)]) :
				s("Comme vos mois de comptabilité"),
			'sales' => s("Comme vos ventes"),
		};

	}

	protected function getSourceChoice(\structure\Structure $eStructure, Projection $eProjection, ProjectionLine $eProjectionLine): string {

		$h = '<a class="dropdown-toggle" data-dropdown="bottom-start">'.s("Changer").'</a>';

		$h .= '<div class="dropdown-list">';

			$h .= '<div class="dropdown-title">'.s("Calculer d'après").'</div>';

			foreach($eProjectionLine['sources'] as $key => $source) {

				$selected = ($eProjectionLine['chosen']['source'] === $key);

				$h .= '<a data-ajax="/projection/projection:doUpdateLine" post-structure="'.$eStructure['id'].'" post-start="'.substr($eProjection['startDate'], 0, 7).'" post-line="'.$eProjectionLine['line'].'" post-source="'.$key.'"'.$this->getMonthlyPost($eProjection).' class="dropdown-item util-scope-line-item'.($selected ? ' selected' : '').'">';
					$h .= '<span>'.$this->getSourceName($eStructure, $eProjection, $source).'</span>';
					$h .= '<span>'.$this->getMoney($source['amount']).'</span>';
				$h .= '</a>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getEntered(\structure\Structure $eStructure, Projection $eProjection, ProjectionLine $eProjectionLine): string {

		if($eProjectionLine['isEntered'] === FALSE) {
			return '';
		}

		$date = \util\DateUi::numeric($eProjectionLine['updatedAt'], \util\DateUi::DATE);

		if($eProjectionLine['variationPercent'] !== NULL) {
			$parts = [s("Saisi le {date}, {variation} sur {year}", ['date' => $date, 'variation' => $this->getPercent($eProjectionLine['variationPercent']), 'year' => $this->getReferenceYear($eProjection)])];
		} else {
			$parts = [s("Saisi le {date}", ['date' => $date])];
		}

		if($eProjectionLine['isChanged']) {

			// Une évolution se mesure à la référence, un montant au calcul de la source
			$current = ($eProjectionLine['variationPercent'] !== NULL) ? $eProjectionLine['reference'] : $eProjectionLine['calculated'];

			if($current === NULL) {
				$parts[] = s("Le calcul n'a plus de donnée");
			} else if($eProjectionLine['computed'] === NULL) {
				$parts[] = s("Le calcul vaut désormais {value}", $this->getMoney($current));
			} else {
				$parts[] = s("Le calcul est passé de {before} à {after}", ['before' => $this->getMoney($eProjectionLine['computed']), 'after' => $this->getMoney($current)]);
			}

		}

		if($eProjection['canUpdate']) {

			// Douze montants, ou un montant qu'une note explique, ne s'effacent pas sur un clic de mégarde
			if($eProjectionLine['isMonthly'] and $eProjectionLine['comment'] !== NULL) {
				$confirm = s("Revenir au calcul et effacer les montants saisis mois par mois ? Votre note reste.");
			} else if($eProjectionLine['isMonthly']) {
				$confirm = s("Revenir au calcul et effacer les montants saisis mois par mois ?");
			} else if($eProjectionLine['comment'] !== NULL) {
				$confirm = s("Revenir au calcul et effacer le montant saisi ? Votre note reste.");
			} else {
				$confirm = NULL;
			}

			$parts[] = '<a data-ajax="/projection/projection:doResetLine" post-structure="'.$eStructure['id'].'" post-start="'.substr($eProjection['startDate'], 0, 7).'" post-line="'.$eProjectionLine['line'].'"'.$this->getMonthlyPost($eProjection).($confirm === NULL ? '' : ' '.attr('data-confirm', $confirm)).'>'.s("Revenir au calcul").'</a>';

		}

		return '<div class="font-sm">'.implode(' · ', $parts).'</div>';

	}

	/** La note de la structure sur sa ligne, qui dit pourquoi cette hypothèse. */
	protected function getComment(ProjectionLine $eProjectionLine): string {

		if($eProjectionLine['comment'] === NULL) {
			return '';
		}

		return '<div class="font-sm projection-comment"><span class="projection-comment-icon">'.\Asset::icon('chat-left-text').'</span><span>'.\util\TextUi::multiline($eProjectionLine['comment']).'</span></div>';

	}

	/**
	 * La case de saisie, et sous le montant la note qui l'accompagne. Une ligne se saisit en montant de
	 * l'année, mois par mois (R12), et quand la référence est une comptabilité close de douze mois en
	 * évolution sur elle. Le montant et l'évolution partagent une case, que le choix du mode renomme ; les
	 * douze mois ont leur grille, et le mode quitté désactive ses champs, si bien qu'un seul jeu part.
	 * L'aperçu dit ce que donnent en euros l'évolution, ou les douze mois sur l'année.
	 */
	protected function getEdit(\structure\Structure $eStructure, Projection $eProjection, ProjectionLine $eProjectionLine, string $id): string {

		$form = new \util\FormUi();

		$line = $eProjectionLine['line'];
		$isMonthly = $eProjectionLine['isMonthly'];
		$isPercent = ($eProjectionLine['variationPercent'] !== NULL and $eProjectionLine['acceptPercent']);

		$isExcludingVat = $this->isExcludingVat($eProjection, $eProjectionLine);
		$isStock = ($eProjectionLine['split']['type'] === 'stock');

		$addonAmount = $isExcludingVat ? s("€ HT") : s("€");
		$addonPercent = s("%");

		if($isMonthly) {
			$mode = 'months';
		} else if($isPercent) {
			$mode = 'variationPercent';
		} else {
			$mode = 'amount';
		}

		$modes = ['amount' => s("Un montant")];

		if($eProjectionLine['acceptPercent']) {
			$modes['variationPercent'] = s("Une évolution sur {year}", ['year' => $this->getReferenceYear($eProjection)]);
		}

		// Un solde se lit à une date : il n'a pas de mois, et seul, son montant n'a pas de mode à choisir
		if($isStock === FALSE) {
			$modes['months'] = s("Mois par mois");
		}

		$h = '<div class="util-deck-content projection-edit">';

			if(count($modes) > 1) {
				$h .= \main\QuickInlineUi::linked($id, $form->radios('projection-mode-'.$line, $modes, $mode, [
					'columns' => count($modes),
					'required' => TRUE,
					'callbackRadioAttributes' => fn($option, $key) => ['onchange' => 'ProjectionLine.mode("'.$id.'", "'.$key.'", "'.($key === 'variationPercent' ? $addonPercent : $addonAmount).'")'],
				]), class: 'projection-mode');
			}

			// La case unique porte le montant ou l'évolution ; une ligne mois par mois la rouvre en montant
			$name = $isPercent ? 'variationPercent' : 'amount';
			$value = $isPercent ? $eProjectionLine['variationPercent'] : $eProjectionLine['amount'];

			$field = '<div class="util-quick-inline-fill-fields"'.($isMonthly ? ' data-monthly="'.encode(s("Les 12 montants saisis seront remplacés.")).'"' : '').'>';
				// Les refus des deux propriétés se rangent sous la case, quel que soit le mode qui l'a nommée
				$field .= '<div data-wrapper="amount variationPercent" class="projection-year-field'.($isMonthly ? ' hide' : '').'">';
					$field .= $form->inputGroup(
						$form->number($name, $value, [
							'class' => 'text-end',
							'step' => 0.01,
							'data-reference' => $eProjectionLine['reference'],
							'oninput' => 'ProjectionLine.preview("'.$id.'")',
						] + ($isMonthly ? ['disabled' => 'disabled'] : [])).
						$form->addon($isPercent ? $addonPercent : $addonAmount)
					);
				$field .= '</div>';
				if($isStock === FALSE) {
					$field .= $this->getEditMonths($form, $eProjection, $eProjectionLine, $id);
				}
				$field .= '<div data-wrapper="comment" class="util-quick-inline-fill-note">';
					$field .= $form->textarea('comment', $eProjectionLine['comment'], [
						'rows' => 2,
						'placeholder' => s("Une note sur cette hypothèse"),
					]);
				$field .= '</div>';
			$field .= '</div>';

			// Une note commencée ne se perd pas d'un clic ailleurs : la sortie enregistre, Échap abandonne
			$h .= \main\QuickInlineUi::get($id, '', '/projection/projection:doUpdateLine', [
				'structure' => $eStructure['id'],
				'start' => substr($eProjection['startDate'], 0, 7),
				'line' => $line,
				'monthly' => $eProjection['monthly'],
			], $field, submitOnBlur: TRUE, class: 'util-quick-inline-fill util-quick-inline-amount'.($isMonthly ? ' util-quick-inline-stack' : ''));

			if($eProjectionLine['acceptPercent']) {

				$preview = s("Soit {value}, pour {reference} en {year}", [
					'value' => '<span class="projection-preview-value">'.($isPercent ? $this->getMoney($eProjectionLine['value']) : '').'</span>',
					'reference' => $this->getMoney($eProjectionLine['reference']),
					'year' => $this->getReferenceYear($eProjection),
				]);

				$h .= \main\QuickInlineUi::linked($id, '<div class="font-sm projection-preview'.($isPercent ? '' : ' hide').'" data-mode="variationPercent">'.$preview.'</div>');

			}

			$value = '<span class="projection-preview-value">'.($isMonthly ? $this->getMoney($eProjectionLine['value']) : '').'</span>';

			if($eProjectionLine['calculated'] === NULL) {
				$preview = $isExcludingVat ?
					s("Soit {value} HT sur l'année", ['value' => $value]) :
					s("Soit {value} sur l'année", ['value' => $value]);
			} else {
				$preview = $isExcludingVat ?
					s("Soit {value} HT sur l'année, pour {calculated} HT au calcul", ['value' => $value, 'calculated' => $this->getMoney($eProjectionLine['calculated'])]) :
					s("Soit {value} sur l'année, pour {calculated} au calcul", ['value' => $value, 'calculated' => $this->getMoney($eProjectionLine['calculated'])]);
			}

			if($isStock === FALSE) {
				$h .= \main\QuickInlineUi::linked($id, '<div class="font-sm projection-preview'.($isMonthly ? '' : ' hide').'" data-mode="months">'.$preview.'</div>');
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les douze mois, chacun rangé sous son nom pour que son refus s'y affiche (`amount[<rang>]`, le rang
	 * du mois dans la période), et préremplis de ce que la ligne vaut aujourd'hui au mois : saisir un mois
	 * fige les onze autres à leur valeur (R10). Une répartition se préremplit à l'euro, comme les montants
	 * de l'écran, et une saisie telle qu'elle a été faite.
	 */
	protected function getEditMonths(\util\FormUi $form, Projection $eProjection, ProjectionLine $eProjectionLine, string $id): string {

		$isMonthly = $eProjectionLine['isMonthly'];

		$h = '<div class="projection-months-fields'.($isMonthly ? '' : ' hide').'">';

			$h .= $form->hidden('mode', 'months', $isMonthly ? [] : ['disabled' => 'disabled']);

			// La précision hors taxes se dit une fois pour les douze cases, qui ne gardent que le symbole et laissent leur largeur au montant
			if($this->isExcludingVat($eProjection, $eProjectionLine)) {
				$h .= '<div class="projection-months-fields-unit util-annotation">'.s("Montants en € HT").'</div>';
			}

			foreach($eProjection['months'] as $position => $month) {

				$name = 'amount['.($position + 1).']';

				if($eProjectionLine['months'] === NULL) {
					$value = 0.0;
				} else if($isMonthly) {
					$value = $eProjectionLine['months'][$month];
				} else {
					$value = round($eProjectionLine['months'][$month]);
				}

				$h .= $form->group(
					\util\DateUi::monthYearShort($month),
					$form->inputGroup(
						$form->number($name, $value, [
							'class' => 'text-end',
							'step' => 0.01,
							'oninput' => 'ProjectionLine.preview("'.$id.'")',
						] + ($isMonthly ? [] : ['disabled' => 'disabled'])).
						$form->unit(s("€"))
					),
					['class' => 'projection-months-field']
				);

			}

		$h .= '</div>';

		return $h;

	}

	/* ---------------------------------------------------------------- les sources */

	/** Le nom d'une source dans la liste qui la choisit : « Comptabilité 2025 ». */
	public function getSourceName(\structure\Structure $eStructure, Projection $eProjection, array $source): string {

		return match($source['source']) {
			SourceLib::FORECAST => s("Prévisionnel des ventes {season}", ['season' => $source['season']]),
			SourceLib::SERIES => s("Plan de culture {season}", ['season' => $source['season']]),
			SourceLib::SALES => s("Ventes des 12 derniers mois"),
			SourceLib::ACCOUNTING, SourceLib::OWNER_BANK => $this->getAccountingName($eProjection['reference']),
			SourceLib::OPENING_BALANCE => s("Solde de vos comptes de banque et de caisse au {date}", ['date' => \util\DateUi::numeric($source['date'], \util\DateUi::DATE)]),
			SourceLib::OPENING_PROJECTION => s("Fin de votre prévisionnel de {period}", ['period' => lcfirst(self::getPeriod($source['startDate'], $source['endDate']))]),
			SourceLib::AMORTIZATION => s("Simulation des amortissements {year}", ['year' => $source['eFinancialYear']->getLabel()]),
			SourceLib::DEDICATED_FUNDS => s("Solde de vos fonds dédiés à l'ouverture"),
			SourceLib::VAT_PREVIOUS => s("Votre déclaration de TVA enregistrée"),
			SourceLib::VAT_PREVIOUS_COMPUTED => s("Comptabilité {year}, moins les acomptes versés", ['year' => $source['eFinancialYear']->getLabel()]),
			SourceLib::VAT_PREVIOUS_PROJECTION => s("Votre prévisionnel de {period}", ['period' => lcfirst(self::getPeriod($source['startDate'], $source['endDate']))]),
			SourceLib::LOANS => ($source['accounting'] === NULL) ?
				s("L'échéancier de vos emprunts") :
				s("L'échéancier de vos emprunts, et pour le reste {accounting}", ['accounting' => $this->getSourcePhrase($eStructure, $eProjection, $source['accounting'], link: FALSE)]),
		};

	}

	protected function getAccountingName(array $reference): string {

		if($reference['eFinancialYear']->notEmpty()) {
			return s("Comptabilité {year}", ['year' => $reference['eFinancialYear']->getLabel()]);
		}

		if($reference['months'] >= ProjectionSetting::MONTHS) {
			return s("Comptabilité des 12 derniers mois");
		}

		return s("Comptabilité depuis le {date}, {months} mois seulement", ['date' => \util\DateUi::numeric($reference['firstDate'], \util\DateUi::DATE), 'months' => $reference['months']]);

	}

	/** La source dite dans une phrase, « d'après votre comptabilité 2025 », avec le lien vers ce qu'elle lit. */
	public function getSourcePhrase(\structure\Structure $eStructure, Projection $eProjection, array $source, bool $link): string {

		$reference = $eProjection['reference'];

		switch($source['source']) {

			case SourceLib::FORECAST :
				$text = s("votre prévisionnel des ventes {season}", ['season' => $source['season']]);
				$url = \structure\StructureUi::urlCultivationForecast($eStructure, $source['season']);
				break;

			case SourceLib::SERIES :
				$text = s("votre plan de culture {season}", ['season' => $source['season']]);
				$url = \structure\StructureUi::urlCultivationForecast($eStructure, $source['season']);
				break;

			case SourceLib::SALES :
				$text = s("vos ventes des 12 derniers mois");
				$url = \structure\StructureUi::urlAnalyzeSelling($eStructure);
				break;

			// Les prélèvements et les apports se lisent sur la même comptabilité que le résultat, en banque seulement
			case SourceLib::ACCOUNTING :
			case SourceLib::OWNER_BANK :
				if($reference['eFinancialYear']->notEmpty()) {
					$text = s("votre comptabilité {year}", ['year' => $reference['eFinancialYear']->getLabel()]);
					$url = \structure\StructureUi::urlJournal($eStructure, $reference['eFinancialYear']).'/balance';
				} else {

					$text = ($reference['months'] >= ProjectionSetting::MONTHS) ?
						s("votre comptabilité des 12 derniers mois") :
						s("votre comptabilité depuis le {date}, sur {months} mois seulement", ['date' => \util\DateUi::numeric($reference['firstDate'], \util\DateUi::DATE), 'months' => $reference['months']]);

					// Les douze mois glissants n'ont pas de balance à eux : celle de l'exercice en cours en porte la fin
					$url = \structure\StructureUi::urlJournal($eStructure, $eProjection['eFinancialYearCurrent']).'/balance';

				}
				break;

			case SourceLib::AMORTIZATION :
				$text = s("la simulation de vos amortissements {year}", ['year' => $source['eFinancialYear']->getLabel()]);
				$url = \structure\StructureUi::urlAssets($eStructure);
				break;

			case SourceLib::DEDICATED_FUNDS :
				$text = s("le solde de vos fonds dédiés (19) à l'ouverture");
				$url = NULL;
				break;

			case SourceLib::LOANS :
				$text = s("l'échéancier de vos emprunts");
				$url = \loan\LoanUi::urlList($eStructure);
				break;

			case SourceLib::VAT_PREVIOUS :
				$text = s("votre déclaration de TVA enregistrée");
				$url = \structure\StructureUi::urlConnected('/declaration-de-tva', $eStructure).'&from='.$source['eDeclaration']['from'].'&tab=cerfa';
				break;

			// Les acomptes de l'année d'avant le début, pris égaux à ceux de l'année faute de base, sont à vérifier (CL-64)
			case SourceLib::VAT_PREVIOUS_COMPUTED :
				$values = [
					'year' => $source['eFinancialYear']->getLabel(),
					'deposit' => $this->getMoney($source['deposit']),
				];
				if($source['deposit'] === 0.0) {
					$text = $source['isEstimated'] ?
						s("votre comptabilité {year}, sans acompte versé comme cette année, à vérifier", $values) :
						s("votre comptabilité {year}, sans acompte versé", $values);
				} else {
					$text = $source['isEstimated'] ?
						s("votre comptabilité {year}, moins quatre acomptes de {deposit} supposés égaux à ceux de cette année, à vérifier", $values) :
						s("votre comptabilité {year}, moins quatre acomptes de {deposit}", $values);
				}
				$url = \structure\StructureUi::urlJournal($eStructure, $source['eFinancialYear']).'/balance';
				break;

			// Une veille à venir se lit à aujourd'hui : la date dit de quand est le solde (CL-28)
			case SourceLib::OPENING_BALANCE :
				$text = s("le solde de vos comptes de banque et de caisse au {date}", ['date' => \util\DateUi::numeric($source['date'], \util\DateUi::DATE)]);
				$url = NULL;
				break;

			// Le prévisionnel précédent finit recalé sur la comptabilité quand il a du réalisé, sur sa prévision sinon
			case SourceLib::OPENING_PROJECTION :
				$values = ['period' => lcfirst(self::getPeriod($source['startDate'], $source['endDate']))];
				$text = $source['isActual'] ?
					s("la fin de votre prévisionnel de {period}, recalée sur votre comptabilité", $values) :
					s("la fin prévue de votre prévisionnel de {period}", $values);
				$url = self::url($eStructure, substr($source['startDate'], 0, 7));
				break;

			case SourceLib::VAT_PREVIOUS_PROJECTION :
				$text = s("ce que votre prévisionnel de {period} laisse à régler", ['period' => lcfirst(self::getPeriod($source['startDate'], $source['endDate']))]);
				$url = self::url($eStructure, substr($source['startDate'], 0, 7));
				break;

		}

		$phrase = ($link and $url !== NULL) ? '<a href="'.$url.'">'.$text.'</a>' : $text;

		// Le reste des charges financières vient de la comptabilité, que la phrase nomme avec son propre lien
		if($source['source'] === SourceLib::LOANS and $source['accounting'] !== NULL) {
			$phrase .= ' '.s("et").' '.$this->getSourcePhrase($eStructure, $eProjection, $source['accounting'], $link);
		}

		return $phrase;

	}

	/* ---------------------------------------------------------------- textes */

	/**
	 * Le mode du Résultat, posté par chaque action de Paramétrage : la réponse redessine l'onglet, qui
	 * reste au mois s'il y était.
	 */
	protected function getMonthlyPost(Projection $eProjection): string {
		return ($eProjection['monthly'] === NULL) ? '' : ' post-monthly="'.$eProjection['monthly'].'"';
	}

	/**
	 * Un montant saisi se dit hors taxes chez un redevable, sauf sur une ligne de trésorerie : un solde en
	 * banque, un apport, un prélèvement, une subvention d'investissement ne portent pas de TVA, et la TVA
	 * d'avant la période en est.
	 */
	protected function isExcludingVat(Projection $eProjection, ProjectionLine $eProjectionLine): bool {
		return ($eProjection['hasVat'] !== FALSE and array_key_exists($eProjectionLine['line'], ProjectionSetting::LINES));
	}

	/** Le renvoi vers Paramétrage : il sélectionne l'onglet et le poste. */
	protected function getSettingsLink(string $text, string $group): string {
		return '<a onclick="ProjectionGroup.open(\''.$group.'\')">'.$text.'</a>';
	}

	protected function getReferenceYear(Projection $eProjection): ?string {
		return $eProjection['isReference'] ? $eProjection['reference']['eFinancialYear']->getLabel() : NULL;
	}

	/** À l'euro : un montant qui s'arrondit à zéro s'affiche « 0 € », sans le signe d'un reste de centimes. */
	protected function getMoney(float $value): string {
		return \util\TextUi::money(round($value), precision: 0);
	}

	/** À l'euro et sans unité, et sans signe pour ce qui s'arrondit à zéro, comme `getMoney()`. */
	protected function getNumber(float $value): string {

		$rounded = round($value);

		return \util\TextUi::number(($rounded === 0.0) ? 0 : $rounded, 0);

	}

	/**
	 * Le signe d'un montant ou d'un écart tel qu'il s'affiche, devant sa valeur absolue : nul à l'arrondi
	 * de l'affichage, il n'en porte aucun. Les deux signes se collent à la valeur, le moins comme le trait
	 * d'union de `TextUi::money()` : un écart s'écrit alors de la même façon partout sur l'écran.
	 */
	protected function getSign(float $value, int $precision = 0): string {

		$rounded = round($value, $precision);

		if($rounded > 0) {
			return '+';
		} else if($rounded < 0) {
			return '-';
		} else {
			return '';
		}

	}

	/**
	 * Un montant qui entre ou qui sort, signé selon son sens, et coloré quand il entre. Le signe et la couleur
	 * se décident ensemble sur le montant arrondi : un montant qui s'affiche « 0 € » n'entre ni ne sort.
	 */
	protected function getSigned(float $value): string {

		$rounded = round($value);

		if($rounded > 0) {
			return '<span class="projection-in-text">'.$this->getSign($value).$this->getMoney(abs($value)).'</span>';
		} else if($rounded < 0) {
			return $this->getSign($value).$this->getMoney(abs($value));
		} else {
			return $this->getMoney($value);
		}

	}

	/** Un montant du compte de résultat négatif à l'euro près, en rouge comme dans les SIG (`sig-negative`). */
	protected function getNegativeClass(?float $value): string {
		return ($value !== NULL and round($value) < 0) ? ' projection-negative' : '';
	}

	/** Deux décimales, comme `TextUi::number()` les donne à une évolution saisie. */
	protected function getPercent(float $value): string {
		return $this->getSign($value, 2).\util\TextUi::number(abs($value)).'&nbsp;%';
	}

	protected function getVariationText(array $variation): string {

		$sign = $this->getSign($variation['value']);

		return match($variation['type']) {
			'percent' => $sign.abs($variation['value']).'&nbsp;%',
			'amount' => $sign.$this->getMoney(abs($variation['value'])),
		};

	}

	/**
	 * L'écart sur la référence, dans le sens métier et non dans celui du signe : une charge qui baisse est une bonne
	 * nouvelle. Deux montants égaux à l'euro près s'écrivent « = », un pourcentage arrondi à zéro « 0 % », l'un et
	 * l'autre sans ton ; une ligne à zéro des deux côtés n'écrit rien.
	 */
	protected function getVariation(?array $variation): string {

		if($variation === NULL) {
			return '';
		}

		if($variation['good'] === NULL) {
			return \main\DesignUi::getVariation(match($variation['type']) {
				'amount' => '=',
				'percent' => $this->getVariationText($variation),
			});
		}

		return \main\DesignUi::getVariation($this->getVariationText($variation), $variation['good'] ? 'good' : 'bad');

	}

	public static function getBalanceTitle(string $balance): string {

		return match($balance) {
			ProjectionSetting::VALUE_ADDED => s("Valeur ajoutée"),
			ProjectionSetting::GROSS_OPERATING_SURPLUS => s("Excédent brut d'exploitation (EBE)"),
			ProjectionSetting::OPERATING_RESULT => s("Résultat d'exploitation"),
			ProjectionSetting::RESULT => s("Résultat"),
		};

	}

	public static function getBalanceExplanation(string $balance): string {

		return match($balance) {
			ProjectionSetting::VALUE_ADDED => s("Ce que votre production vaut de plus que ce qu'elle a consommé"),
			ProjectionSetting::GROSS_OPERATING_SURPLUS => s("Ce que l'activité dégage pour vivre, rembourser et investir"),
			ProjectionSetting::OPERATING_RESULT => s("Ce qui reste une fois l'usure du matériel comptée"),
			ProjectionSetting::RESULT => s("Ce qui reste à la fin de l'année, après les emprunts et l'exceptionnel"),
		};

	}

	/** Le poste dans la cascade. */
	public static function getGroupTitle(string $group): string {

		return match($group) {
			ProjectionSetting::SELL => s("Ce que vous produisez et vendez"),
			ProjectionSetting::GRANTS => s("Les aides que vous touchez"),
			ProjectionSetting::PURCHASES => s("Ce que vous achetez pour produire"),
			ProjectionSetting::COSTS => s("Vos frais de fonctionnement"),
			ProjectionSetting::LABOUR => s("Ce que coûte le travail"),
			ProjectionSetting::WEAR => s("L'usure du matériel et des bâtiments"),
			ProjectionSetting::OTHER => s("Le reste, plus rare"),
		};

	}

	/** Le poste dans Paramétrage. */
	public static function getGroupQuestion(string $group): string {

		return match($group) {
			ProjectionSetting::SELL => s("Combien pensez-vous produire et vendre ?"),
			ProjectionSetting::GRANTS => s("Quelles aides allez-vous toucher ?"),
			ProjectionSetting::PURCHASES => s("Combien allez-vous dépenser pour produire ?"),
			ProjectionSetting::COSTS => s("Combien coûtera le fonctionnement ?"),
			ProjectionSetting::LABOUR => s("Combien coûtera le travail ?"),
			ProjectionSetting::WEAR => s("Combien vous coûte l'usure du matériel ?"),
			ProjectionSetting::OTHER => s("Avez-vous d'autres produits ou charges ?"),
			ProjectionSetting::INVESTMENT => s("Qu'allez-vous acheter cette année ?"),
			ProjectionSetting::VAT => s("Comment déclarez-vous la TVA ?"),
			ProjectionSetting::TREASURY => s("Combien aurez-vous en banque ?"),
		};

	}

	public static function getGroupIcon(string $group): string {

		return match($group) {
			ProjectionSetting::SELL => 'basket',
			ProjectionSetting::GRANTS => 'bank',
			ProjectionSetting::PURCHASES => 'cart',
			ProjectionSetting::COSTS => 'gear',
			ProjectionSetting::LABOUR => 'people',
			ProjectionSetting::WEAR => 'tools',
			ProjectionSetting::OTHER => 'three-dots',
			ProjectionSetting::INVESTMENT => 'truck',
			ProjectionSetting::VAT => 'percent',
			ProjectionSetting::TREASURY => 'piggy-bank',
		};

	}

	/** Le poste dans le menu de Paramétrage. */
	public static function getGroupName(string $group): string {

		return match($group) {
			ProjectionSetting::SELL => s("Ventes"),
			ProjectionSetting::GRANTS => s("Aides"),
			ProjectionSetting::PURCHASES => s("Achats"),
			ProjectionSetting::COSTS => s("Fonctionnement"),
			ProjectionSetting::LABOUR => s("Travail"),
			ProjectionSetting::WEAR => s("Usure du matériel"),
			ProjectionSetting::OTHER => s("Le reste"),
			ProjectionSetting::INVESTMENT => s("Investissements"),
			ProjectionSetting::VAT => s("TVA"),
			ProjectionSetting::TREASURY => s("Trésorerie"),
		};

	}

	/** Le poste dans la légende de la barre des charges ; le dernier y est le reste des charges. */
	public static function getGroupShort(string $group): string {

		return match($group) {
			ProjectionSetting::PURCHASES => s("Achats"),
			ProjectionSetting::COSTS => s("Frais de fonctionnement"),
			ProjectionSetting::LABOUR => s("Travail"),
			ProjectionSetting::WEAR => s("Usure du matériel"),
			ProjectionSetting::OTHER => s("Reste des charges"),
		};

	}

	/**
	 * La teinte d'un poste sur la barre des charges et dans sa légende, dans l'ordre de la palette des graphiques
	 * (UtilChart.getDefaultColors(), main/static/js/chart.js) que suit la carte « Où part l'argent » du tableau de
	 * bord : les teintes d'état disent une alerte ou un inactif, et secondary vaut accounting dans la comptabilité.
	 * Les achats et le travail ont leur jeton dans projection.css. --projection-purchases s'écarte du premier rang, la
	 * marque, qui ne s'emploie que pour un visiteur déconnecté (règle du 2026-10-30) et se confondait avec la barre
	 * « Ce qui rentre ». --projection-labour suit le troisième, que chart.js nomme --color-terracota, une autre teinte.
	 */
	public static function getGroupColor(string $group): array {

		return match($group) {
			ProjectionSetting::PURCHASES => ['color' => 'var(--projection-purchases)'],
			ProjectionSetting::COSTS => ['color' => 'var(--color-vert-emeraude)'],
			ProjectionSetting::LABOUR => ['color' => 'var(--projection-labour)'],
			ProjectionSetting::WEAR => ['color' => 'var(--accounting-light)'],
			ProjectionSetting::OTHER => ['color' => 'var(--color-lavande)'],
		};

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Projection::model()->describer($property, [
			'vatSystem' => s("Régime de TVA"),
			'vatFrequency' => s("Fréquence de déclaration"),
			'vatCredit' => s("Crédit de TVA"),
			'vatDeposit' => s("Acompte de TVA"),
		]);

		switch($property) {

			case 'vatSystem' :
				$d->values = [
					Projection::SIMPLIFIE_AGRICOLE => s("Simplifié agricole"),
					Projection::REEL_NORMAL => s("Réel normal"),
					Projection::REEL_SIMPLIFIE => s("Réel simplifié"),
				];
				break;

			case 'vatFrequency' :
				$d->values = [
					Projection::MONTHLY => s("chaque mois"),
					Projection::QUARTERLY => s("chaque trimestre"),
					Projection::ANNUALLY => s("chaque année"),
				];
				break;

			case 'vatCredit' :
				$d->values = [
					Projection::REFUND => s("Remboursé dès le seuil"),
					Projection::CARRY => s("Reporté"),
				];
				break;

		}

		return $d;

	}

}
?>
