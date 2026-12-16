<?php
namespace loan;

class LoanUi {

	public function __construct() {
		\Asset::css('loan', 'loan.css');
		\Asset::js('loan', 'loan.js');
	}

	public static function urlList(\structure\Structure $eStructure = new \structure\Structure()): string {
		return \structure\StructureUi::urlBase($eStructure).'/emprunts';
	}

	public static function url(Loan $eLoan, \structure\Structure $eStructure = new \structure\Structure()): string {

		$eLoan->expects(['id']);

		return \structure\StructureUi::urlBase($eStructure).'/emprunt/'.$eLoan['id'];

	}

	public function getListTitle(bool $canCreate): string {

		$create = $canCreate ?
			\main\DesignUi::getCreateButton(\structure\StructureUi::urlConnected('/loan/:create'), s("Nouvel emprunt")) :
			'';

		return \main\DesignUi::getPageHeader(s("Emprunts"), create: $create);

	}

	/** Une fonctionnalité jamais nourrie : ce qu'elle apporte, et le geste qui la lance. */
	public function getStart(bool $canCreate): string {

		return '<div id="loan">'.\main\DesignUi::getStartPoster(
			title: s("L'échéancier de vos emprunts"),
			word: s("emprunts"),
			content: '<p>'.s("Importez vos contrats d'emprunts ou vos échéanciers dans {siteName}. Vous voyez aussi le capital restant dû et la date de la dernière échéance.").'</p>',
			buttons: $canCreate ? '<a href="'.\structure\StructureUi::urlConnected('/loan/:create').'" class="btn btn-primary btn-xl">'.s("Saisir un emprunt").'</a>' : '',
			tools: [
				['table', s("Le tableau d'amortissement"), s("Toutes vos échéances calculées depuis votre contrat"), 'accounting'],
				['graph-up', s("Les intérêts au prévisionnel"), s("Les intérêts de l'année pris en compte dans vos charges financières"), 'accounting'],
			],
			toolsLayout: 'cards'
		).'</div>';

	}

	/**
	 * La frise des emprunts : une rangée par emprunt, son segment posé sur la grille des années, du déblocage
	 * à la dernière échéance, et le capital restant dû en colonne, totalisé en pied. Un envisagé n'est pas
	 * une dette : son capital se lit sous son badge, hors de la colonne et du total.
	 *
	 * @param array $timeline `LoanLib::prepareList()`
	 */
	public function getList(\Collection $cLoan, array $timeline): string {

		$years = count($timeline['years']);

		$h = '<div id="loan">';

			$h .= '<div class="util-table util-table-hover loan-timeline loan-timeline-grid" style="--loan-years: '.$years.'">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Emprunt").'</div>';
					$h .= '<div>'.$this->getGraduation($timeline['years'], $timeline['currentYear']).'</div>';
					$h .= '<div class="text-end">'.s("Capital restant dû").'</div>';
				$h .= '</div>';

				foreach($cLoan as $eLoan) {

					$h .= '<a href="'.self::url($eLoan).'" class="util-table-row">';
						$h .= '<div>'.$this->getListName($eLoan).'</div>';
						$h .= '<div>';
							$h .= $this->getRail($eLoan, $timeline['today']);
						$h .= '</div>';
						$h .= '<div class="text-end">'.$this->getListRemaining($eLoan).'</div>';
					$h .= '</a>';

				}

				$h .= '<div class="util-table-row loan-timeline-total">';
					$h .= '<div><b>'.s("Total restant dû").'</b></div>';
					$h .= '<div></div>';
					$h .= '<div class="text-end"><b>'.\util\TextUi::money($timeline['remaining']).'</b></div>';
				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/** Les années de la frise : l'année en cours en gras, les autres écrites quand `LoanLib` le dit. */
	protected function getGraduation(array $years, int $currentYear): string {

		$marks = [];

		foreach($years as $year => $isShown) {
			$marks[] = [$isShown ? (string)$year : '', $year === $currentYear];
		}

		return \main\DesignUi::getGraduation($marks, alone: TRUE);

	}

	protected function getListName(Loan $eLoan): string {

		$h = '<b class="loan-timeline-name">'.encode($eLoan['name']).'</b>';

		$context = [];

		switch($eLoan['state']) {

			case LoanSetting::STATE_PLANNED :
				$h .= ' <span class="badge badge-info">'.s("Envisagé").'</span>';
				$context[] = s("{value} à emprunter", \util\TextUi::money($eLoan['capital']));
				$context[] = $this->getPaymentByPeriod($eLoan, $eLoan['payment']);
				break;

			case LoanSetting::STATE_UPCOMING :
				$context[] = s("{value} à débloquer le {date}", ['value' => \util\TextUi::money($eLoan['capital']), 'date' => \util\DateUi::numeric($eLoan['releasedAt'], \util\DateUi::DATE)]);
				break;

			case LoanSetting::STATE_RUNNING :
				if($eLoan['accountLabel'] !== NULL) {
					$context[] = encode($eLoan['accountLabel']);
				}
				$context[] = $this->getPaymentByPeriod($eLoan, $eLoan['next']['total']);
				break;

			case LoanSetting::STATE_REPAID :
				if($eLoan['accountLabel'] !== NULL) {
					$context[] = encode($eLoan['accountLabel']);
				}
				break;

		}

		if($context !== []) {
			$h .= '<div class="util-annotation">'.implode(' · ', $context).'</div>';
		}

		return $h;

	}

	protected function getListRemaining(Loan $eLoan): string {

		return match($eLoan['state']) {
			LoanSetting::STATE_RUNNING => \util\TextUi::money($eLoan['remaining']),
			LoanSetting::STATE_REPAID => '<span class="color-muted">'.s("Remboursé").'</span>',
			LoanSetting::STATE_PLANNED, LoanSetting::STATE_UPCOMING => '',
		};

	}

	/**
	 * Le segment d'un emprunt : clair sur toute sa durée, plein jusqu'à aujourd'hui. Un envisagé n'a que du
	 * temps à venir, un emprunt remboursé passe en gris ; les années du déblocage et de la fin sous les bouts.
	 */
	protected function getRail(Loan $eLoan, float $today): string {

		$start = $eLoan['timeline']['start'];

		// La frise est en pour cent de la grille des années (`LoanLib::prepareList()`) : l'axe compte cent pas
		$ranges = [
			[$start, $start + $eLoan['timeline']['width'], ['light' => TRUE]],
		];

		if(in_array($eLoan['state'], [LoanSetting::STATE_RUNNING, LoanSetting::STATE_REPAID])) {
			$ranges[] = [$start, $start + $eLoan['timeline']['elapsed']];
		}

		// Posé entre les plages et les bornes dans le document, le repère du jour passe devant les unes et
		// derrière les autres sans couche à choisir : il ne barre pas une date
		$content = '<i class="loan-timeline-today" style="--at: '.$today.'"></i>';

		$content .= '<div class="loan-rail-bounds color-muted">';
			$content .= '<span style="margin-left: '.$start.'%">'.\util\DateUi::numeric($eLoan['releasedAt'], \util\DateUi::MONTH_YEAR).'</span>';
			$content .= '<span class="loan-rail-bound-end" style="margin-right: '.$eLoan['timeline']['right'].'%">'.\util\DateUi::numeric($eLoan['lastDueAt'], \util\DateUi::MONTH_YEAR).'</span>';
		$content .= '</div>';

		return \main\DesignUi::getRail(100, $ranges, color: ($eLoan['state'] === LoanSetting::STATE_REPAID) ? 'muted' : 'accounting', flat: TRUE, content: $content);

	}

	/** Un taux s'écrit à deux décimales, comme sur un contrat, et à trois seulement quand la troisième compte (3,125 %). */
	protected function getRate(float $rate): string {
		return \util\TextUi::number($rate, (round($rate, 2) === $rate) ? 2 : 3);
	}

	protected function getPaymentByPeriod(Loan $eLoan, float $amount): string {

		$amount = \util\TextUi::money($amount);

		return match($eLoan['frequency']) {
			Loan::MONTHLY => s("{value} par mois", $amount),
			Loan::QUARTERLY => s("{value} par trimestre", $amount),
			Loan::HALF_YEARLY => s("{value} par semestre", $amount),
			Loan::YEARLY => s("{value} par an", $amount),
		};

	}

	public function getTitle(Loan $eLoan): string {

		$title = encode($eLoan['name']);

		$title .= match($eLoan['state']) {
			LoanSetting::STATE_PLANNED => ' <span class="badge badge-info">'.s("Envisagé").'</span>',
			LoanSetting::STATE_REPAID => ' <span class="badge badge-off">'.s("Remboursé").'</span>',
			LoanSetting::STATE_RUNNING, LoanSetting::STATE_UPCOMING => '',
		};

		return \main\DesignUi::getPageHeader(
			$title,
			back: self::urlList(),
			settings: $this->getGear($eLoan)
		);

	}

	protected function getGear(Loan $eLoan): string {

		if($eLoan->assertUpdate() === FALSE and $eLoan->assertDelete() === FALSE) {
			return '';
		}

		$items = '';
		if($eLoan->assertUpdate()) {
			$items .= '<a href="'.\structure\StructureUi::urlConnected('/loan/:update').'&id='.$eLoan['id'].'" class="dropdown-item">'.s("Modifier").'</a>';
		}
		if($eLoan->assertRealign()) {
			$items .= '<a href="'.RealignmentUi::urlCreate($eLoan).'" class="dropdown-item">'.s("Recaler").'</a>';
		}
		// Un emprunt soldé change la date de son solde depuis la ligne du solde, dans le tableau
		if($eLoan->assertSettle() and $eLoan->isSettled() === FALSE) {
			$items .= '<a href="'.\structure\StructureUi::urlConnected('/loan/:settle').'&id='.$eLoan['id'].'" class="dropdown-item">'.s("Solder").'</a>';
		}
		if($eLoan->assertDelete()) {
			$items .= '<div class="dropdown-divider"></div>';
			$items .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/loan/:doDelete').'" post-id="'.$eLoan['id'].'" class="dropdown-item" data-confirm="'.s("Supprimer cet emprunt et son tableau d'amortissement ?").'">'.s("Supprimer").'</a>';
		}

		return \main\DesignUi::getGear($items, s("Emprunt"));

	}

	/** La fiche d'un emprunt : sa présentation, puis son tableau d'amortissement par année. */
	public function getRead(Loan $eLoan, bool $acceptAccount): string {

		$h = '<div id="loan">';
			$h .= $this->getPresentation($eLoan, $acceptAccount);

			if($eLoan->assertSign()) {
				$h .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/loan/:doSign').'" post-id="'.$eLoan['id'].'" class="btn btn-primary btn-lg" data-confirm="'.s("Passer cet emprunt en signé ? Il comptera dans ce que vous devez.").'">'.s("Le contrat est signé").'</a>';
			}

			if($eLoan['gap'] === NULL) {
				$h .= \main\DesignUi::getTitle('h3', s("Tableau d'amortissement"), class: 'mt-2');
			} else {
				$h .= $this->getGap($eLoan, $eLoan['gap']);
				$h .= \main\DesignUi::getTitle('h3', s("Tableau d'amortissement"));
			}

			$h .= $this->getTable($eLoan);
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'écart entre les tableaux et le compte de l'emprunt (E2, textes du 2026-10-22). Plusieurs emprunts
	 * signés sur le compte se comparent ensemble (CL-14), et la phrase parle alors de leurs tableaux. Recaler ne
	 * s'ouvre que sur un emprunt qui se recale encore.
	 */
	protected function getGap(Loan $eLoan, array $gap): string {

		$eStructure = \structure\Structure::getConnected();
		$accountLabel = encode($gap['accountLabel']);

		$title = p(
			"Le tableau d'amortissement ne correspond pas à vos écritures du compte {account}",
			"Les tableaux d'amortissement ne correspondent pas à vos écritures du compte {account}",
			$gap['cLoan']->count(),
			['account' => $accountLabel]
		);

		// Les autres emprunts du compte se nomment avec un lien vers leur fiche, pour que la somme du tableau s'y retrouve
		$names = [];
		foreach($gap['cLoan'] as $eLoanAccount) {
			$names[] = ($eLoanAccount->is($eLoan)) ? encode($eLoanAccount['name']) : '<a href="'.self::url($eLoanAccount).'">'.encode($eLoanAccount['name']).'</a>';
		}
		$nameLast = array_pop($names);

		$values = [
			'account' => $accountLabel,
			'names' => ($names === []) ? $nameLast : implode(', ', $names).' '.s("et").' '.$nameLast,
			'remaining' => \util\TextUi::money($gap['remaining']),
			'balance' => \util\TextUi::money($gap['balance']),
			'date' => \util\DateUi::numeric($gap['eFinancialYear']['endDate'], \util\DateUi::DATE),
			'gap' => \util\TextUi::money(abs($gap['gap'])),
		];

		$h = '<p>'.p(
			"Il y a un écart de {gap} entre le tableau qui indique {remaining} de capital restant dû et le compte {account} qui indique {balance} au {date}.",
			"Il y a un écart de {gap} entre les tableaux de vos {value} emprunts rattachés à ce compte ({names}) qui indiquent {remaining} de capital restant dû et le compte {account} qui indique {balance} au {date}.",
			$gap['cLoan']->count(),
			$values
		).'</p>';

		$h .= '<p>'.s("Vérifiez vos <journal>écritures comptables pour le compte {account}</journal> et corrigez vos écritures si nécessaire (<book>voir le grand livre</book>).", [
			'account' => $accountLabel,
			'journal' => '<a href="'.new \journal\JournalUi()->getBaseUrl($eStructure, $gap['eFinancialYear']).http_build_query(['accountLabel' => $gap['accountLabel']]).'">',
			'book' => '<a href="'.\journal\BookUi::url($eStructure, $gap['eFinancialYear'], ['accountLabel' => $gap['accountLabel']]).'">',
		]).'</p>';

		// Le lien recale l'emprunt de la fiche : les autres emprunts du compte se recalent depuis la leur, que la phrase du dessus relie
		if($eLoan->assertRealign()) {
			$link = '<a href="'.RealignmentUi::urlCreate($eLoan).'">';
		} else {
			$link = '<span>';
		}

		$h .= '<p>'.p(
			"Si les termes de votre emprunt ont changé, <link>recalez-le</link> sur Ouvretaferme pour le faire correspondre à la réalité.",
			"Si les termes de vos emprunts ont changé, <link>recalez-les</link> sur Ouvretaferme pour les faire correspondre à la réalité.",
			$gap['cLoan']->count(),
			['link' => $link]
		).'</p>';

		return \main\DesignUi::getAccentCard('todo', NULL, $title, $h);

	}

	/** Le socle met la valeur en gras : seule la valeur principale le reste, son complément passe en util-presentation-detail. */
	protected function getPresentation(Loan $eLoan, bool $acceptAccount): string {

		$detail = fn(string $text) => '<span class="util-presentation-detail">'.$text.'</span>';
		// Le différé détaille le nombre d'échéances au-dessus de lui : une ligne qui le précise, d'où sa taille réduite
		$below = fn(string $text) => '<div class="util-presentation-detail font-sm">'.$text.'</div>';

		$h = '<div class="util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';

				if($acceptAccount) {
					$h .= '<dt>'.s("Compte").'</dt>';
					if($eLoan['accountLabel'] === NULL) {
						$h .= '<dd><span class="util-empty">'.s("Aucun").'</span></dd>';
					} else {
						$h .= '<dd>'.encode($eLoan['accountLabel']).($eLoan['eAccount']->notEmpty() ? $detail(' · '.encode($eLoan['eAccount']['description'])) : '').'</dd>';
					}
				}

				$h .= '<dt>'.s("Capital emprunté").'</dt>';
				$h .= '<dd>'.\util\TextUi::money($eLoan['capital']).$detail(s(", débloqué le {value}", \util\DateUi::numeric($eLoan['releasedAt'], \util\DateUi::DATE))).'</dd>';

				$h .= '<dt>'.s("Taux").'</dt>';
				$h .= '<dd>';
					$h .= $this->getRate($eLoan['currentRate']).'&nbsp;%'.$detail(', '.mb_strtolower(self::p('method')->values[$eLoan['method']]));
					if($eLoan['currentRate'] !== $eLoan['rate']) {
						$h .= $below(s("{value}&nbsp;% au contrat", $this->getRate($eLoan['rate'])));
					}
				$h .= '</dd>';

				$h .= '<dt>'.s("Échéances").'</dt>';
				$h .= '<dd>';
					if($eLoan['scheduledDues'] === 0) {
						$h .= '<span class="util-empty">'.s("Aucune").'</span>';
					} else {
						$h .= $eLoan['scheduledDues'].$detail(' '.$this->getDuesDetail($eLoan));
					}
					if($eLoan['deferral'] > 0) {
						$h .= $below(match($eLoan['deferralType']) {
							Loan::PARTIAL => p("dont {value} de différé partiel", "dont {value} de différé partiel", $eLoan['deferral']),
							Loan::TOTAL => p("dont {value} de différé total", "dont {value} de différé total", $eLoan['deferral']),
						});
					}
				$h .= '</dd>';

				if($acceptAccount) {

					// Un envisagé n'a pas encore de prélèvements : son compte se choisit une fois le contrat signé
					$hasBankAccount = ($eLoan->isPlanned() === FALSE);

					/*
					 * Un dd.util-presentation-fill couvre la fin de la rangée de son dt, qui doit donc l'ouvrir : les
					 * prélèvements et la banque viennent après le compte, le capital, le taux et les échéances, un nombre
					 * pair de paires, et passent ensemble en rangées pleines dès que l'un porte un bouton, pour que la
					 * banque reste sous le compte qu'elle prélève
					 */
					$isFill = ($eLoan->assertUpdate() and (($hasBankAccount and $eLoan['bankAccount']->empty()) or $eLoan['thirdParty']->empty()));
					$dd = fn(string $value) => '<dd'.($isFill ? ' class="util-presentation-fill"' : '').'>'.$value.'</dd>';

					if($hasBankAccount) {
						$h .= '<dt>'.s("Prélèvements").'</dt>';
						if($eLoan['bankAccount']->notEmpty()) {
							$h .= $dd(encode(new \bank\BankAccountUi()->getName($eLoan['bankAccount'])).(($eLoan['bankAccount']['iban'] !== NULL) ? $detail(' · '.\bank\BankAccountUi::getIbanMasked($eLoan['bankAccount']['iban'])) : ''));
						} else {
							$h .= $dd($this->getPresentationChoice($eLoan, s("Choisir le compte bancaire"), s("Aucun")));
						}
					}

					$h .= '<dt>'.s("Banque").'</dt>';
					if($eLoan['thirdParty']->notEmpty()) {
						$h .= $dd(encode($eLoan['thirdParty']['name']));
					} else {
						$h .= $dd($this->getPresentationChoice($eLoan, s("Choisir la banque"), s("Aucune")));
					}

				}

				if($eLoan['insurance'] !== NULL) {
					$h .= '<dt>'.s("Assurance").'</dt>';
					$h .= '<dd>'.\util\TextUi::money($eLoan['insurance']).$detail(' '.s("par échéance")).'</dd>';
				}

				if($eLoan['fees'] !== NULL) {
					$h .= '<dt>'.s("Frais de dossier").'</dt>';
					$h .= '<dd>'.\util\TextUi::money($eLoan['fees']).'</dd>';
				}

				switch($eLoan['state']) {

					case LoanSetting::STATE_PLANNED :
					case LoanSetting::STATE_UPCOMING :
						$h .= '<dt>'.s("Première échéance").'</dt>';
						$h .= '<dd>'.\util\TextUi::money($eLoan['table'][0]['total']).$detail(' '.s("le {value}", \util\DateUi::numeric($eLoan['scheduledFirstAt'], \util\DateUi::DATE))).'</dd>';
						break;

					case LoanSetting::STATE_RUNNING :
						$h .= '<dt>'.s("Capital restant dû").'</dt>';
						$h .= '<dd>'.\util\TextUi::money($eLoan['remaining']).$detail(' '.s("aujourd'hui")).'</dd>';
						$h .= '<dt>'.s("Prochaine échéance").'</dt>';
						$h .= '<dd>'.\util\TextUi::money($eLoan['next']['total']).$detail(' '.s("le {value}", \util\DateUi::numeric($eLoan['next']['date'], \util\DateUi::DATE))).'</dd>';
						break;

					case LoanSetting::STATE_REPAID :
						$h .= '<dt>'.s("Remboursé").'</dt>';
						$h .= '<dd>'.\util\DateUi::numeric($eLoan['lastDueAt'], \util\DateUi::DATE).'</dd>';
						break;

				}

				if($eLoan['eReading']->notEmpty()) {
					$h .= '<dt>'.s("Justificatif").'</dt>';
					$h .= '<dd><a href="'.ReadingUi::urlDocument($eLoan['eReading']).'" target="_blank">'.\Asset::icon('file-pdf').' '.encode(ReadingUi::getDocumentName($eLoan['eReading'])).'</a></dd>';
				}

			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	/** Une valeur absente se choisit depuis la fiche, par le formulaire de l'emprunt, pour qui peut le modifier. */
	protected function getPresentationChoice(Loan $eLoan, string $label, string $empty): string {

		if($eLoan->assertUpdate() === FALSE) {
			return '<span class="util-empty">'.$empty.'</span>';
		}

		return '<a href="'.\structure\StructureUi::urlConnected('/loan/:update').'&id='.$eLoan['id'].'" class="btn btn-sm btn-outline-primary">'.$label.'</a>';

	}

	protected function getDuesDetail(Loan $eLoan): string {

		$dates = [
			'start' => \util\DateUi::numeric($eLoan['scheduledFirstAt'], \util\DateUi::DATE),
			'end' => \util\DateUi::numeric($eLoan['scheduledLastAt'], \util\DateUi::DATE),
		];

		return match($eLoan['frequency']) {
			Loan::MONTHLY => p("mensuelle, le {start}", "mensuelles, du {start} au {end}", $eLoan['scheduledDues'], $dates),
			Loan::QUARTERLY => p("trimestrielle, le {start}", "trimestrielles, du {start} au {end}", $eLoan['scheduledDues'], $dates),
			Loan::HALF_YEARLY => p("semestrielle, le {start}", "semestrielles, du {start} au {end}", $eLoan['scheduledDues'], $dates),
			Loan::YEARLY => p("annuelle, le {start}", "annuelles, du {start} au {end}", $eLoan['scheduledDues'], $dates),
		};

	}

	/** Une tête par année, l'année en cours ouverte, comme la projection des amortissements ; les échéances à venir en italique. */
	protected function getTable(Loan $eLoan): string {

		$h = '<div class="stick-sm">';
			$h .= '<table class="tbody-even tr-hover">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="text-center">'.s("N°").'</th>';
						$h .= '<th>'.s("Date").'</th>';
						$h .= '<th class="text-end hide-xs-down">'.s("Intérêts").'</th>';
						$h .= '<th class="text-end hide-xs-down">'.s("Capital").'</th>';
						$h .= '<th class="text-end">'.s("Échéance").'</th>';
						$h .= '<th class="text-end">'.s("Capital restant dû").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				foreach($eLoan['years'] as $year => $values) {

					$h .= '<tbody class="tbody-group tbody-group-head tbody-group-fold'.(in_array($year, $eLoan['openYears'], TRUE) ? ' tbody-group-open' : '').'">';
						$h .= '<tr class="tr-title">';
							$h .= '<td colspan="2">';
								$h .= '<a class="tbody-group-toggle" '.attr('onclick', 'this.closest("tbody").classList.toggle("tbody-group-open")').'>';
									$h .= $year.' '.\main\DesignUi::getCounter(count($values['rows']));
									$h .= \main\DesignUi::getFoldChevron();
								$h .= '</a>';
							$h .= '</td>';
							$h .= '<td class="text-end hide-xs-down">'.\util\TextUi::money($values['interest']).'</td>';
							$h .= '<td class="text-end hide-xs-down">'.\util\TextUi::money($values['principal']).'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($values['total']).'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($values['remaining']).'</td>';
						$h .= '</tr>';
					$h .= '</tbody>';

					$h .= '<tbody class="tbody-group-sub">';

						foreach($values['rows'] as $row) {

							if($row['realigned'] !== []) {
								$h .= '<tr class="tr-sub">';
									$h .= '<td colspan="6" class="font-sm">'.\Asset::icon('arrow-repeat').' '.$this->getRealigned($eLoan, $row['realigned']).'</td>';
								$h .= '</tr>';
							}

							if($row['settlement']) {
								$h .= '<tr class="tr-sub">';
									$h .= '<td colspan="6" class="font-sm">'.\Asset::icon('check-lg').' '.$this->getSettled($eLoan).'</td>';
								$h .= '</tr>';
							}

							$h .= '<tr class="tr-sub'.($row['isFuture'] ? ' tr-future' : '').'">';
								$h .= '<td class="text-center td-min-content">'.($row['settlement'] ? '' : $row['position']).'</td>';
								$h .= '<td>'.\util\DateUi::numeric($row['date'], \util\DateUi::DATE).'</td>';
								$h .= '<td class="text-end hide-xs-down">'.\util\TextUi::money($row['interest']).'</td>';
								$h .= '<td class="text-end hide-xs-down">'.\util\TextUi::money($row['principal']).'</td>';
								$h .= '<td class="text-end">'.$this->getCashflows($row['cCashflow']).'<b>'.\util\TextUi::money($row['total']).'</b></td>';
								$h .= '<td class="text-end">'.\util\TextUi::money($row['remaining']).'</td>';
							$h .= '</tr>';

						}

					$h .= '</tbody>';

				}

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	/** Une icône de banque par débit qui paie l'échéance : prélevée en deux parts, elle en porte deux. */
	protected function getCashflows(\Collection $cCashflow): string {

		$h = '';

		// Les débits de l'échéance sont ceux du compte des prélèvements de l'emprunt (DueLib::getCashflowsByLoan())
		foreach($cCashflow as $eCashflow) {
			$h .= \bank\CashflowUi::getOperationLinkIcon($eCashflow).' ';
		}

		return $h;

	}

	/**
	 * La ligne d'où l'échéance repart : un recalage se modifie, la ligne connue d'un emprunt déjà commencé se
	 * corrige dans la modification de l'emprunt.
	 */
	protected function getRealigned(Loan $eLoan, array $realigned): string {

		$values = [
			'date' => \util\DateUi::numeric($realigned['date'], \util\DateUi::DATE),
			'value' => \util\TextUi::money($realigned['remaining']),
		];

		if($realigned['eRealignment']->empty()) {
			return s("Repart de {value} de capital restant dû au {date}", $values);
		}

		$values['dues'] = $realigned['dues'];

		$eReading = $realigned['eRealignment']['reading'];

		if($eReading->empty()) {
			$h = p("Recalé au {date} · {value} en {dues} échéance", "Recalé au {date} · {value} en {dues} échéances", $realigned['dues'], $values);
		} else {
			$values['document'] = '<a href="'.ReadingUi::urlDocument($eReading).'" target="_blank">'.encode(ReadingUi::getDocumentName($eReading)).'</a>';
			$h = p("Recalé au {date} sur {document} · {value} en {dues} échéance", "Recalé au {date} sur {document} · {value} en {dues} échéances", $realigned['dues'], $values);
		}

		if($realigned['eRealignment']->assertUpdate()) {
			$h .= ' · <a href="'.\structure\StructureUi::urlConnected('/loan/realignment:update').'&id='.$realigned['eRealignment']['id'].'">'.s("Modifier").'</a>';
		}

		return $h;

	}

	protected function getSettled(Loan $eLoan): string {

		$h = s("Soldé le {value}", \util\DateUi::numeric($eLoan['endedAt'], \util\DateUi::DATE));

		if($eLoan->assertSettle()) {
			$h .= ' · <a href="'.\structure\StructureUi::urlConnected('/loan/:settle').'&id='.$eLoan['id'].'">'.s("Modifier").'</a>';
		}

		return $h;

	}

	/**
	 * Ce que la ventilation proposée sur une opération bancaire reprend de l'emprunt, rendu sous le choix de la
	 * trame (`\loan\DueLib::getByCashflow()`), et que ce choix retire par son identifiant. Statique : le panneau
	 * de la banque n'a besoin ni du style ni du script des emprunts.
	 */
	public static function getDueSuggestion(Loan $eLoan, array $due, string $part): string {

		$values = [
			'date' => \util\DateUi::numeric($due['date'], \util\DateUi::DATE),
			'loan' => '<a href="'.self::url($eLoan).'">'.encode($eLoan['name']).'</a>',
		];

		$text = match($part) {
			DueLib::TOTAL => s("Échéance du {date} de l'emprunt {loan}", $values),
			DueLib::PRINCIPAL => s("Part capital de l'échéance du {date} de l'emprunt {loan}", $values),
			DueLib::INTEREST => s("Part intérêts de l'échéance du {date} de l'emprunt {loan}", $values),
			DueLib::PRINCIPAL_INSURANCE => s("Part capital et assurance de l'échéance du {date} de l'emprunt {loan}", $values),
			DueLib::INTEREST_INSURANCE => s("Part intérêts et assurance de l'échéance du {date} de l'emprunt {loan}", $values),
		};

		return '<span id="loan-due">'.$text.'</span>';

	}

	/** Solder à une date : plus aucune échéance après, et ce qui reste dû ce jour-là se rembourse en une fois. */
	public function settle(Loan $eLoan): \Panel {

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax(\structure\StructureUi::urlConnected('/loan/:doSettle'), [
			'id' => 'loan-settle-form',
			'class' => 'panel-dialog',
			'data-calculate' => \structure\StructureUi::urlConnected('/loan/:calculateSettlement'),
			'onchange' => 'LoanForm.calculate(this)',
		]);

		$h = $form->hidden('id', $eLoan);
		$h .= $form->dynamicGroup($eLoan, 'endedAt*');
		$buttons = $form->submit($eLoan->isSettled() ? s("Enregistrer") : s("Solder"));

		if($eLoan->isSettled()) {
			$buttons .= ' <a data-ajax="'.\structure\StructureUi::urlConnected('/loan/:doUnsettle').'" post-id="'.$eLoan['id'].'" data-confirm="'.s("Annuler le solde ? L'emprunt reprendra les échéances de son tableau d'amortissement.").'" class="btn btn-outline-primary">'.s("Annuler le solde").'</a>';
		}

		$h .= $form->group(content: $buttons);

		return new \Panel(
			id: 'panel-loan-settle',
			title: $eLoan->isSettled() ? s("Modifier le solde") : s("Solder l'emprunt"),
			subTitle: encode($eLoan['name']),
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h,
		);

	}

	/** La phrase sous la date du solde, que `calculateSettlement` remplace ; cachée tant que la date n'est pas valide, comme `getPayment()`. */
	public function getSettlement(?float $settlement): string {

		if($settlement === NULL) {
			return \util\FormUi::info('', 'hide', 'loan-settlement');
		}

		return \util\FormUi::info(s("Plus aucune échéance après cette date. Le capital restant dû ce jour-là, {value}, est remboursé en une fois.", \util\TextUi::money($settlement)), id: 'loan-settlement');

	}

	/** Pendant la lecture du document de la banque, le panneau n'a pas encore de formulaire. */
	public function create(Loan $eLoan, bool $acceptAccount, bool $acceptProof, bool $tosFeature = FALSE): \Panel {

		if($eLoan['eReading']->notEmpty() and $eLoan['eReading']->isProcessing()) {

			return new \Panel(
				id: 'panel-loan-form',
				title: s("Nouvel emprunt"),
				body: new ReadingUi()->getDeposit(new \util\FormUi(), $eLoan['eReading'], $acceptProof).new ReadingUi()->getProcessing($eLoan['eReading']),
			);

		}

		return $this->getForm($eLoan, $acceptAccount, \structure\StructureUi::urlConnected('/loan/:doCreate'), s("Nouvel emprunt"), s("Créer l'emprunt"), $acceptProof, $tosFeature);

	}

	public function update(Loan $eLoan, bool $acceptAccount): \Panel {

		return $this->getForm($eLoan, $acceptAccount, \structure\StructureUi::urlConnected('/loan/:doUpdate'), s("Modifier l'emprunt"), s("Enregistrer"));

	}

	/**
	 * Le contrat en entier, puis le lien qui déplie l'emprunt déjà commencé, comme les immobilisations. Le
	 * formulaire redemande l'échéance à chaque saisie (`LoanForm.calculate()`), sans rien écrire.
	 */
	protected function getForm(Loan $eLoan, bool $acceptAccount, string $url, string $title, string $submit, bool $acceptProof = FALSE, bool $tosFeature = FALSE): \Panel {

		$form = new \util\FormUi();

		$dialogOpen = $form->openAjax($url, [
			'id' => 'loan-form',
			'class' => 'panel-dialog',
			'data-calculate' => \structure\StructureUi::urlConnected('/loan/:calculate'),
			'onchange' => 'LoanForm.calculate(this)',
		]);

		$h = '';

		$isExtracted = FALSE;

		if($eLoan->exists()) {

			$h .= $form->hidden('id', $eLoan);

		} else {

			$eReading = $eLoan['eReading'];

			$h .= new ReadingUi()->getDeposit($form, $eReading, $acceptProof, tosFeature: $tosFeature);

			if($eReading->notEmpty()) {

				$h .= $form->hidden('reading', $eReading);

				if($eReading->isRead()) {
					$h .= new ReadingUi()->getRead();
					$isExtracted = ($eLoan['knownCapital'] !== NULL);
				}

			}

		}

		$main = ['name*'];

		if($eLoan->exists() === FALSE) {
			$main[] = 'status*';
		}

		if($acceptAccount) {
			// Un envisagé n'a pas encore de prélèvements : son compte se choisit une fois le contrat signé
			array_push($main, ...(($eLoan->exists() and $eLoan->isPlanned()) ? ['accountLabel', 'thirdParty'] : ['accountLabel', 'bankAccount', 'thirdParty']));
		}

		$isKnown = ($eLoan['knownAt'] !== NULL);

		$known = \main\DesignUi::getFold(
			\main\DesignUi::getFoldHead(s("Cet emprunt a déjà commencé"), 'LoanForm.toggleKnown(this)'),
			$form->dynamicGroups($eLoan, ['knownCapital', 'knownAt'], [
				'knownCapital' => $isExtracted ? fn(\PropertyDescriber $d) => $d->after = \util\FormUi::info(s("Extrait du tableau de votre banque.")) : NULL,
			]),
			$isKnown
		);

		$deferral = $form->group(
			self::p('deferral')->label.\util\FormUi::asterisk(),
			'<div class="loan-deferral">'.$form->dynamicField($eLoan, 'deferral').'<div data-loan-deferral-type'.($eLoan['deferral'] > 0 ? '' : ' class="hide"').'>'.$form->dynamicField($eLoan, 'deferralType').'</div></div>',
			['data-wrapper' => 'deferral deferralType']
		);

		$extracted = fn(\PropertyDescriber $d) => $d->after = \util\FormUi::info(s("Extrait du tableau de votre banque."));

		$h .= $form->layout($eLoan, [
			[
				'title' => s("L'emprunt"),
				'fields' => $main,
			],
			[
				'title' => s("Le contrat"),
				'fields' => [
					\util\FormUi::row(['capital*', 'releasedAt*', 'rate*'], s("Prêt")),
					'method*',
					\util\FormUi::row(['frequency*', 'firstDueAt*', 'dues*'], s("Échéances"), after: $this->getPayment($eLoan, $eLoan['payment'], $eLoan['lastDueAt'])),
					\util\FormUi::html($known),
				],
			],
			[
				'title' => s("Différé, assurance et frais"),
				// La plupart des emprunts n'en ont pas : la rubrique ne reste ouverte que sur celui qui en porte
				'fold' => ($eLoan['deferral'] > 0 or $eLoan['insurance'] > 0 or $eLoan['fees'] > 0) ? \util\FormUi::FOLD_OPEN : \util\FormUi::FOLD_CLOSED,
				'summary' => $this->getOptionsSummary($eLoan),
				'fields' => [
					\util\FormUi::html($deferral),
					'insurance',
					'fees',
				],
			],
		], [
			'bankAccount' => $eLoan['bankAccountRead'] ? $extracted : NULL,
			'thirdParty' => $eLoan['thirdPartyRead'] ? $extracted : NULL,
		]);

		$h .= $form->group(content: $form->submit($submit));

		return new \Panel(
			id: 'panel-loan-form',
			title: $title,
			dialogOpen: $dialogOpen,
			dialogClose: $form->close(),
			body: $h,
		);

	}

	/**
	 * Ce que porte la rubrique repliée du différé, de l'assurance et des frais, sur une ligne. Écrit d'après les
	 * valeurs reçues, il s'efface dès qu'un de ses champs change (`data-form-fold`, `form.js`).
	 */
	protected function getOptionsSummary(Loan $eLoan): string {

		$parts = [];

		if($eLoan['deferral'] > 0) {
			$parts[] = ($eLoan['deferralType'] === NULL) ?
				p("Différé de {value} échéance", "Différé de {value} échéances", $eLoan['deferral']) :
				p("Différé {type} de {value} échéance", "Différé {type} de {value} échéances", $eLoan['deferral'], ['type' => self::p('deferralType')->values[$eLoan['deferralType']]]);
		} else {
			$parts[] = s("Sans différé");
		}

		$parts[] = ($eLoan['insurance'] > 0) ?
			s("assurance de {value} par échéance", \util\TextUi::money($eLoan['insurance'])) :
			s("sans assurance");

		$parts[] = ($eLoan['fees'] > 0) ?
			s("{value} de frais de dossier", \util\TextUi::money($eLoan['fees'])) :
			s("sans frais de dossier");

		return implode(' · ', $parts);

	}

	/**
	 * La phrase sous la rangée des échéances, que `calculate` remplace ; cachée tant que le contrat n'est pas
	 * complet.
	 */
	public function getPayment(Loan $eLoan, ?float $payment, ?string $lastDueAt): string {

		if($payment === NULL) {
			return \util\FormUi::info('', 'hide', 'loan-payment');
		}

		$values = [
			'value' => \util\TextUi::money($payment),
			'date' => \util\DateUi::numeric($lastDueAt, \util\DateUi::DATE),
		];

		$isDeferral = ($eLoan['deferral'] > 0);

		return \util\FormUi::info(match($eLoan['method']) {
			Loan::CONSTANT_PAYMENT => $isDeferral ?
				s("Soit {value} par échéance après le différé, jusqu'au {date}.", $values) :
				s("Soit {value} par échéance, jusqu'au {date}.", $values),
			Loan::CONSTANT_PRINCIPAL => $isDeferral ?
				s("Soit {value} à la première échéance après le différé, puis de moins en moins jusqu'au {date}.", $values) :
				s("Soit {value} à la première échéance, puis de moins en moins jusqu'au {date}.", $values),
			Loan::BULLET => s("Soit {value} d'intérêts par échéance, et le capital à la dernière, le {date}.", $values),
		}, id: 'loan-payment');

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Loan::model()->describer($property, [
			'name' => s("Libellé"),
			'status' => s("Statut"),
			'accountLabel' => s("Compte d'emprunt"),
			'bankAccount' => s("Compte bancaire des prélèvements"),
			'thirdParty' => s("Banque"),
			'capital' => s("Capital emprunté"),
			'releasedAt' => s("Date de déblocage"),
			'firstDueAt' => s("Première échéance"),
			'dues' => s("Nombre d'échéances"),
			'frequency' => s("Périodicité"),
			'rate' => s("Taux annuel"),
			'method' => s("Remboursement"),
			'deferral' => s("Différé"),
			'deferralType' => s("Type de différé"),
			'insurance' => s("Assurance"),
			'fees' => s("Frais de dossier"),
			'knownCapital' => s("Capital restant dû"),
			'knownAt' => s("À la date du"),
			'endedAt' => s("Remboursé le"),
		]);

		switch($property) {

			case 'name' :
				$d->placeholder = s("Prêt matériel");
				break;

			case 'status' :
				$d->field = 'radio';
				$d->values = [
					Loan::SIGNED => s("Signé"),
					Loan::PLANNED => s("Envisagé"),
				];
				$d->required = TRUE;
				$d->attributes['columns'] = 2;
				$d->attributes['onchange'] = 'LoanForm.changeStatus(this)';
				$d->labelAfter = \util\FormUi::info(s("Un emprunt envisagé compte au prévisionnel, pas dans ce que vous devez."));
				break;

			case 'accountLabel' :
				$d->placeholder = \account\AccountSetting::BANK_LOANS_CLASS;
				$d->labelAfter = \util\FormUi::info(s("Rattaché à un compte, l'emprunt est comparé à votre comptabilité."));
				new \account\AccountUi()->queryLabel($d, \structure\Structure::getConnected(), query: GET('query'));
				break;

			case 'bankAccount' :
				$d->field = 'select';
				$d->values = fn(Loan $e) => $e['cBankAccount']->makeArray(function(\bank\BankAccount $eBankAccount, &$key) {
					$key = $eBankAccount['id'];
					return new \bank\BankAccountUi()->getName($eBankAccount).(($eBankAccount['iban'] !== NULL) ? ' · '.\bank\BankAccountUi::getIbanMasked($eBankAccount['iban']) : '');
				});
				$d->placeholder = s("Choisir un compte");
				$d->group = fn(Loan $e) => $e->isPlanned() ? ['class' => 'hide'] : [];
				break;

			case 'thirdParty' :
				new \thirdParty\ThirdPartyUi()->query($d, \structure\Structure::getConnected());
				$d->labelAfter = \util\FormUi::info(s("Le tiers qui correspond à votre banque."));
				break;

			case 'capital' :
			case 'knownCapital' :
				$d->unit = s("€");
				break;

			case 'rate' :
				$d->attributes['step'] = 0.001;
				$d->unit = s("%");
				break;

			case 'method' :
				$d->field = 'radio';
				$d->values = [
					Loan::CONSTANT_PAYMENT => s("Échéances constantes"),
					Loan::CONSTANT_PRINCIPAL => s("Capital constant"),
					Loan::BULLET => s("In fine"),
				];
				$d->required = TRUE;
				$d->attributes['columns'] = 3;
				break;

			case 'frequency' :
				$d->field = 'select';
				$d->required = TRUE;
				$d->values = [
					Loan::MONTHLY => s("Mensuelle"),
					Loan::QUARTERLY => s("Trimestrielle"),
					Loan::HALF_YEARLY => s("Semestrielle"),
					Loan::YEARLY => s("Annuelle"),
				];
				break;

			case 'endedAt' :
				$d->default = fn(Loan $e) => $e['settlementAt'];
				$d->after = fn(\util\FormUi $form, Loan $e) => new LoanUi()->getSettlement($e['settlement']);
				break;

			case 'deferral' :
				$d->unit = s("échéances");
				$d->attributes['oninput'] = 'LoanForm.toggleDeferral(this)';
				break;

			case 'deferralType' :
				$d->field = 'radio';
				$d->values = [
					Loan::PARTIAL => s("partiel"),
					Loan::TOTAL => s("total"),
				];
				// Sans différé, le type s'efface à l'enregistrement (`Loan::properties()`) : aucun choix vide à proposer
				$d->required = TRUE;
				$d->attributes['columns'] = 2;
				break;

			case 'insurance' :
				$d->unit = s("€ par échéance");
				break;

			case 'fees' :
				$d->unit = s("€");
				break;

		}

		return $d;

	}

}
?>
