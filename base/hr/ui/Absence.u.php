<?php
namespace hr;

class AbsenceUi {

	/**
	 * L'onglet de l'équipe, à côté de `Member::TEAM` et `Member::ROLE`. Il n'est pas une valeur de
	 * `Member.viewTeamCategory` : l'onglet Absences ne se retient pas comme écran d'arrivée de l'équipe.
	 */
	const string TAB = 'absences';

	public static function urlStructure(\structure\Structure $eStructure, ?int $year = NULL): string {
		return '/ferme/'.$eStructure['id'].'/equipe/absences'.($year === NULL ? '' : '?year='.$year);
	}

	/**
	 * Les jours d'une absence, avec la demi-journée ou les heures quand elle ne couvre pas un jour entier.
	 */
	public static function getDates(Absence $eAbsence): string {

		$from = substr($eAbsence['from'], 0, 10);
		$to = substr($eAbsence['to'], 0, 10);

		// Une absence à cheval sur deux années les dit sur ses deux dates : « du 28/12 au 03/01 » se lirait à l'envers.
		$format = (substr($from, 0, 4) === substr($to, 0, 4)) ? \util\DateUi::DAY_MONTH : \util\DateUi::DATE;

		$fromDay = \util\DateUi::numeric($from, $format);
		$toDay = \util\DateUi::numeric($to, $format);

		if($from === $to) {

			$part = $eAbsence->getPartOn($from);

			if($part === NULL) {
				return s("le {date}", ['date' => $fromDay]);
			}

			if($eAbsence['unit'] === Absence::HOUR) {
				return s("le {date} de {from} à {to}", ['date' => $fromDay, 'from' => self::getHour($part['from']), 'to' => self::getHour($part['to'])]);
			}

			return ($part['to'] !== NULL) ?
				s("le {date} matin", ['date' => $fromDay]) :
				s("le {date} après-midi", ['date' => $fromDay]);

		}

		$partFrom = $eAbsence->getPartOn($from);
		$partTo = $eAbsence->getPartOn($to);

		return s("du {from} au {to}", [
			'from' => ($partFrom === NULL) ? $fromDay : s("{date} après-midi", ['date' => $fromDay]),
			'to' => ($partTo === NULL) ? $toDay : s("{date} matin", ['date' => $toDay])
		]);

	}

	/**
	 * Ce que le planning dit d'une personne absente un jour, toute la journée quand `$part` est nul, sinon la part
	 * qu'en donne `Absence::getPartOn()`. Jamais le motif.
	 */
	public static function getAbsent(?array $part): string {

		if($part === NULL) {
			return s("Absent");
		}

		if($part['from'] !== NULL and $part['to'] !== NULL) {
			return s("Absent de {from} à {to}", ['from' => self::getHour($part['from']), 'to' => self::getHour($part['to'])]);
		}

		return ($part['to'] !== NULL) ? s("Absent le matin") : s("Absent l'après-midi");

	}

	public static function getHour(string $time): string {

		[$hour, $minute] = explode(':', $time);

		return ($minute === '00') ?
			s("{hour} h", ['hour' => (int)$hour]) :
			s("{hour} h {minute}", ['hour' => (int)$hour, 'minute' => $minute]);

	}

	public static function getDuration(Absence $eAbsence): string {

		if($eAbsence['unit'] === Absence::HOUR) {

			$minutes = (int)round($eAbsence['duration'] * 60);

			return self::getHour(sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60));

		}

		return p("{value} jour", "{value} jours", $eAbsence['duration'], ['value' => \util\TextUi::number($eAbsence['duration'], NULL)]);

	}

	public static function getStatus(Absence $eAbsence): string {

		return match($eAbsence['status']) {
			Absence::PENDING => '<span class="badge badge-draft">'.s("en attente").'</span>',
			Absence::VALIDATED => '<span class="badge badge-success">'.s("validée").'</span>',
			Absence::REFUSED => '<span class="badge badge-danger">'.s("refusée").'</span>'
		};

	}

	/**
	 * L'onglet Absences de l'équipe : les demandes qui attendent une réponse, puis les absences validées de
	 * l'année, par mois. Une année vide porte son geste d'ajout dans le bloc qui le dit, et une année remplie au bout
	 * de son titre, comme « Mes absences » du planning (`\planning\AbsenceUi::get()`).
	 */
	public function getManage(\structure\Structure $eStructure, int $year, \Collection $cAbsencePending, array $months): string {

		\Asset::css('hr', 'absence.css');

		$empty = (
			$cAbsencePending->empty() and
			$months === []
		);

		$navigation = '<div class="flex-buttons">';
			$navigation .= '<h2 class="mb-0">'.s("Absences").'</h2>';
			$navigation .= '<a href="'.self::urlStructure($eStructure, $year - 1).'" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('chevron-left').'</a>';
			$navigation .= '<h2 class="mb-0">'.$year.'</h2>';
			// L'année suivante reste visible et inactive sur l'année en cours, comme sur l'onglet Personnes.
			if($year < \Clock::year()) {
				$navigation .= '<a href="'.self::urlStructure($eStructure, $year + 1).'" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('chevron-right').'</a>';
			} else {
				$navigation .= '<a class="btn btn-only-icon btn-outline-primary disabled">'.\Asset::icon('chevron-right').'</a>';
			}
		$navigation .= '</div>';

		$h = \main\DesignUi::getTitle(NULL, $navigation, $empty ? '' : '<div>'.$this->getManageCreate($eStructure, 'btn btn-outline-primary').'</div>');

		if($empty) {
			$h .= \main\DesignUi::getBlockEmpty(s("Aucune absence"), buttons: $this->getManageCreate($eStructure, 'btn btn-primary'));
		} else {
			$h .= $this->getTeam($cAbsencePending, $months);
		}

		return $h;

	}

	/**
	 * Le geste d'ajout de l'onglet Absences de l'équipe, où le gérant choisit la personne.
	 */
	protected function getManageCreate(\structure\Structure $eStructure, string $class): string {
		return '<a href="/hr/absence:create?structure='.$eStructure['id'].'" class="'.$class.'">'.\Asset::icon('plus-circle').' '.s("Ajouter une absence").'</a>';
	}

	/**
	 * Les absences de l'équipe sur l'année, demandes en tête, puis par mois. Chaque groupe s'ouvre déplié et sa tête
	 * le replie. Sous 768 px, chaque ligne se lit en carte (util-table-stack, util-list-cards).
	 */
	protected function getTeam(\Collection $cAbsencePending, array $months): string {

		// La cellule du crayon, que seul le téléphone montre, n'a pas d'en-tête : au bureau, elle est masquée.
		$h = '<table class="tr-even hr-absence-table util-table-stack util-list-cards">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th colspan="2">'.s("Personne").'</th>';
					$h .= '<th>'.s("Motif").'</th>';
					$h .= '<th>'.s("Dates").'</th>';
					$h .= '<th class="text-end">'.s("Durée").'</th>';
					$h .= '<th class="td-min-content"></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			if($cAbsencePending->notEmpty()) {

				$h .= $this->getGroup(s("À valider").' '.\main\DesignUi::getCounter($cAbsencePending->count(), 'solid'));

				$h .= '<tbody class="tbody-group-sub">';
					foreach($cAbsencePending as $eAbsence) {
						$h .= $this->getRow($eAbsence, $this->getDecision($eAbsence), requested: TRUE);
					}
				$h .= '</tbody>';

			}

			foreach($months as $month => $cAbsence) {

				$h .= $this->getGroup(ucfirst(\util\DateUi::getMonthName($month)).' '.\main\DesignUi::getCounter($cAbsence->count()));

				$h .= '<tbody class="tbody-group-sub">';
					foreach($cAbsence as $eAbsence) {
						$h .= $this->getRow($eAbsence, $this->getActions($eAbsence, s("Modifier l'absence"), s("Supprimer l'absence")), requested: FALSE);
					}
				$h .= '</tbody>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * La tête d'un groupe de l'onglet, ouverte, qui replie ses lignes.
	 */
	protected function getGroup(string $title): string {

		$h = '<tbody class="tbody-group tbody-group-head tbody-group-fold tbody-group-open">';
			$h .= '<tr class="tr-title">';
				$h .= '<td colspan="10">';
					$h .= '<a class="tbody-group-toggle" onclick="this.closest(\'tbody\').classList.toggle(\'tbody-group-open\')">';
						$h .= $title;
						$h .= \main\DesignUi::getFoldChevron();
					$h .= '</a>';
				$h .= '</td>';
			$h .= '</tr>';
		$h .= '</tbody>';

		return $h;

	}

	/**
	 * Les absences validées du mois à venir, à l'onglet Absences du planning : qui et quand seulement, ni motif ni
	 * durée (décidé le 19/10), le motif pouvant dire la santé et la durée se lisant aux dates. Chaque
	 * personne a sa frise, celle de l'onglet Personnes bornée au mois, et ses dates écrites dessous ; une demande
	 * en attente n'y paraît pas. `$upcoming` vient de `AbsenceLib::getUpcoming()`.
	 */
	public function getUpcoming(\structure\Structure $eStructure, array $upcoming): string {

		[
			'cUser' => $cUser,
			'days' => $days,
			'graduation' => $graduation
		] = $upcoming;

		if($cUser->empty()) {
			return \main\DesignUi::getBlockEmpty(s("Personne n'est absent"));
		}

		\Asset::css('hr', 'teammate.css');
		\Asset::css('hr', 'absence.css');

		$uiTeammate = new TeammateUi();

		// Un trait sous chaque date de l'axe traverse toutes les lignes (demandé le 20/10) : il tombe au
		// centre de la case du jour, là où la graduation écrit la date. Les jours ont le leur, plus discret
		// (demandé le 22/10), dessiné en fond sur `--days` cases (absence.css).
		$weeks = '<div class="hr-absence-upcoming-weeks"><div style="--days: '.$days.'">';

			foreach(array_keys($graduation) as $index) {
				$weeks .= '<i class="hr-absence-upcoming-week" style="left: '.round(($index + 0.5) / $days * 100, 3).'%"></i>';
			}

		$weeks .= '</div></div>';

		$h = '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th colspan="2">'.s("Personne").'</th>';
					$h .= '<th style="width: 60%">'.$this->getGraduation($days, $graduation).'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cUser as $eUser) {

					$dates = [];

					// Les dates ouvrent aussi l'absence, pour qui peut la modifier : à 360 px, la bande d'un jour fait
					// 6 px, trop peu pour un doigt.
					foreach($eUser['cAbsence'] as $eAbsence) {
						$dates[] = $eAbsence->assertUpdate() ?
							'<a href="'.self::urlUpdate($eAbsence).'">'.self::getDates($eAbsence).'</a>' :
							self::getDates($eAbsence);
					}

					$h .= '<tr>';

						$h .= '<td class="td-min-content td-vertical-align-middle">';
							$h .= \user\UserUi::getVignette($eUser, '2.5rem');
						$h .= '</td>';

						$h .= '<td class="td-vertical-align-middle">'.$eUser->getName().'</td>';

						// Une ligne de dates sous chaque frise, absence ou non, comme dans l'onglet Personnes : sans elle,
						// la frise d'une personne sans absence descend au milieu de sa ligne et ne s'aligne plus sur
						// celles des autres. Elle reprend aussi sa taille, `font-sm` (`TeammateUi::getRows()`) : c'est la
						// légende de la frise, qui se lit après elle.
						$h .= '<td class="td-vertical-align-middle hr-absence-upcoming-rail">';
							$h .= $weeks;
							$h .= $uiTeammate->getRail($eStructure, $eUser['ranges'], $eUser['segments'], $days, NULL, absencesXs: TRUE, segmentsAbsence: $eUser['segmentsAbsence']);
							// Pas util-annotation : les dates sont des liens de modification, que .util-annotation a repeindrait
							// en gris souligné.
							$h .= '<div class="font-sm color-muted">'.($dates === [] ? s("aucune absence") : implode(', ', $dates)).'</div>';
						$h .= '</td>';

					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * La date de chaque lundi, toujours avec son mois (demandé le 22/10), en gras sur le premier lundi
	 * de la frise et sur celui qui ouvre un mois.
	 */
	protected function getGraduation(int $days, array $graduation): string {

		$marks = [];

		for($index = 0; $index < $days; $index++) {
			if(isset($graduation[$index]) === FALSE) {
				$marks[] = '';
			} else {
				$marks[] = [\util\DateUi::numeric($graduation[$index]['date'], \util\DateUi::DAY_MONTH), $graduation[$index]['month']];
			}
		}

		return \main\DesignUi::getGraduation($marks, alone: TRUE);

	}

	/**
	 * Les absences validées de la semaine, sous les jours de l'onglet Temps de travail d'une ferme qui ne suit pas le temps
	 * (décidé le 17/10), aux colonnes de Bureau › Équipe › Absences (`getTeam()`). Le motif ne se montre
	 * qu'au gérant.
	 */
	public function getWeek(\structure\Structure $eStructure, \Collection $cAbsence): string {

		$withType = $eStructure->canManage();

		$h = \main\DesignUi::getTitle('h3', s("Absences de la semaine").' '.\main\DesignUi::getCounter($cAbsence->count()), class: 'mt-2');

		if($cAbsence->empty()) {
			$h .= \main\DesignUi::getBlockEmpty(s("Personne n'est absent"));
			return $h;
		}

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th colspan="2">'.s("Personne").'</th>';
					if($withType) {
						$h .= '<th class="hide-xs-down">'.s("Motif").'</th>';
					}
					$h .= '<th>'.s("Dates").'</th>';
					$h .= '<th class="text-end">'.s("Durée").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';
				foreach($cAbsence as $eAbsence) {
					$h .= $this->getRow($eAbsence, NULL, requested: FALSE, withType: $withType);
				}
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Une ligne d'absence ; sans `$actions`, la ligne se lit seulement et n'a pas leur colonne. Avec, c'est une ligne de
	 * l'onglet Absences ou de la fiche d'une personne, que le téléphone lit en rang (util-table-stack) : le motif y reste
	 * à toutes les largeurs, la roue en part, ses gestes étant au panneau que le rang ouvre, et une demande y garde sa
	 * réponse. Sur la fiche (`$person`), la personne est le titre de la page : la ligne n'a ni vignette ni nom, et une
	 * demande ou un refus porte son état, que l'onglet dit par son groupe.
	 */
	protected function getRow(Absence $eAbsence, ?string $actions, bool $requested, bool $withType = TRUE, bool $person = FALSE): string {

		$tab = ($actions !== NULL);

		// Dans l'onglet, la ligne est l'enfant d'un groupe et en prend le retrait (`tr-sub`) ; la fiche n'a pas de groupe.
		$h = '<tr class="hr-absence-row'.($person ? '' : ' tr-sub util-table-stack-lead').(($tab and $requested) ? ' util-table-row-open' : '').'">';

			if($person === FALSE) {

				$h .= '<td class="td-min-content td-vertical-align-middle hr-absence-vignette">';
					$h .= \user\UserUi::getVignette($eAbsence['user'], '2.5rem');
				$h .= '</td>';

				$h .= '<td class="td-vertical-align-middle hr-absence-user">'.$eAbsence['user']->getName().'</td>';

			}

			if($withType) {
				$h .= '<td class="td-vertical-align-middle hr-absence-type'.($tab ? '' : ' hide-xs-down').'">'.self::p('type')->values[$eAbsence['type']].'</td>';
			}

			$h .= '<td class="td-vertical-align-middle hr-absence-dates util-list-subject">';
				$h .= self::getDates($eAbsence);
				// Sur la fiche, une absence validée est l'état attendu et ne porte pas de badge ; celui d'une demande dit
				// qu'on attend une réponse, celui d'un refus qu'elle n'aura pas lieu.
				if($person) {
					$h .= match($eAbsence['status']) {
						Absence::VALIDATED => '',
						Absence::PENDING, Absence::REFUSED => ' '.self::getStatus($eAbsence)
					};
				}
				// Au téléphone, la date de la demande se lit dans le panneau que le rang ouvre.
				if($requested) {
					$h .= '<div class="color-muted hide-sm-down">'.s("demandée le {value}", \util\DateUi::numeric(substr($eAbsence['createdAt'], 0, 10), \util\DateUi::DAY_MONTH)).'</div>';
				}
			$h .= '</td>';

			$h .= '<td class="text-end td-vertical-align-middle util-unit hr-absence-duration">'.self::getDuration($eAbsence).'</td>';

			// Le crayon précède les gestes du bureau : la dernière cellule de la ligne prend la marge de fin du tableau,
			// qu'une cellule masquée au bureau garderait pour elle.
			if($tab) {

				$h .= $this->getOpen($eAbsence);

				if($requested) {
					$h .= '<td class="td-min-content text-end td-vertical-align-middle util-table-stack-answer">'.$actions.'</td>';
				} else {
					$h .= '<td class="td-min-content text-end td-vertical-align-middle hide-sm-down">'.$actions.'</td>';
				}

			}

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Le crayon d'une ligne de l'onglet, que seul le téléphone montre : la ligne y devient un rang touché entier, qui
	 * ouvre le panneau de modification, où la roue du bureau a ses gestes. La cellule est rendue à toutes les
	 * largeurs et masquée au bureau, parce que le CSS ne peut pas la tirer de la roue : un lien de menu n'ouvre pas
	 * le rang, et une absence que le gérant ne retouche pas n'a ni roue ni crayon.
	 */
	protected function getOpen(Absence $eAbsence): string {

		$h = '<td class="td-min-content td-vertical-align-middle hide-md-up hr-absence-open util-table-stack-action">';
			if($eAbsence->assertUpdate()) {
				$h .= '<a href="'.self::urlUpdate($eAbsence).'" class="util-link-cover">'.\Asset::icon('pencil').'</a>';
			}
		$h .= '</td>';

		return $h;

	}

	public static function urlUpdate(Absence $eAbsence): string {
		return '/hr/absence:update?structure='.$eAbsence['structure']['id'].'&id='.$eAbsence['id'];
	}

	/**
	 * Valider et Refuser, sur la forme des demandes d'adhésion d'une AMAP (`amap\MembershipRequestUi::getActions()`),
	 * puis la roue, où le gérant retouche la demande avant d'y répondre. En `btn-sm`, les deux boutons et la roue
	 * tiennent dans la hauteur d'une absence validée, que la liste aligne sous la demande une fois répondue. Sous
	 * 768 px, la roue part : ses gestes sont au panneau que le rang ouvre.
	 */
	protected function getDecision(Absence $eAbsence): string {

		if($eAbsence->assertValidate() === FALSE) {
			return '';
		}

		$h = $this->getAnswer($eAbsence);
		$h .= '<span class="hide-sm-down">'.$this->getActions($eAbsence, s("Modifier la demande"), s("Supprimer la demande"), 'btn-sm').'</span>';

		return $h;

	}

	/**
	 * La réponse à une demande, que l'onglet, la fiche d'une personne et le panneau de la demande portent tous trois,
	 * pour qu'elle se fasse sans ouvrir autre chose.
	 */
	protected function getAnswer(Absence $eAbsence, string $class = 'btn-sm'): string {

		$class = 'btn btn-outline-primary'.($class === '' ? '' : ' '.$class);

		$h = '<a data-ajax="/hr/absence:doValidate" post-structure="'.$eAbsence['structure']['id'].'" post-id="'.$eAbsence['id'].'" class="'.$class.'">'.s("Valider").'</a>';
		$h .= '<a data-ajax="/hr/absence:doRefuse" post-structure="'.$eAbsence['structure']['id'].'" post-id="'.$eAbsence['id'].'" data-confirm="'.s("Refuser la demande d'absence de {user} {dates} ?", ['user' => encode($eAbsence['user']->getName()), 'dates' => self::getDates($eAbsence)]).'" class="'.$class.'">'.s("Refuser").'</a>';

		return $h;

	}

	protected function getActions(Absence $eAbsence, string $update, string $delete, string $class = ''): string {

		if($eAbsence->assertUpdate() === FALSE) {
			return '';
		}

		$items = '<a href="'.self::urlUpdate($eAbsence).'" class="dropdown-item">'.$update.'</a>';
		$items .= '<div class="dropdown-divider"></div>';
		$items .= '<a data-ajax="/hr/absence:doDelete" post-structure="'.$eAbsence['structure']['id'].'" post-id="'.$eAbsence['id'].'" data-confirm="'.self::getDeleteConfirm($eAbsence).'" class="dropdown-item">'.$delete.'</a>';

		return \main\DesignUi::getGear($items, class: $class);

	}

	/**
	 * Une demande se supprime sous le même libellé chez le gérant et chez qui l'a faite, puisque c'est le même geste.
	 */
	protected static function getDeleteConfirm(Absence $eAbsence): string {
		return $eAbsence->isPending() ? s("Supprimer cette demande d'absence ?") : s("Supprimer cette absence ?");
	}

	/**
	 * Les absences d'une personne dans l'onglet Absences de son planning, et leur état. Le motif y reste : c'est
	 * la sienne. Une demande se retire ; une absence tranchée ne se retouche que par le gérant, la sienne comprise.
	 * Sans absence, le bloc qui le dit porte `$create`, le geste d'ajout, vide pour qui ne peut pas en ajouter.
	 */
	public function getRequester(\Collection $cAbsence, string $create): string {

		if($cAbsence->empty()) {
			return \main\DesignUi::getBlockEmpty(s("Aucune absence cette année"), buttons: $create);
		}

		$h = '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Motif").'</th>';
					$h .= '<th>'.s("Dates").'</th>';
					$h .= '<th class="text-end">'.s("Durée").'</th>';
					$h .= '<th>'.s("État").'</th>';
					$h .= '<th class="td-min-content"></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cAbsence as $eAbsence) {

					$h .= '<tr>';
						$h .= '<td class="td-vertical-align-middle">'.self::p('type')->values[$eAbsence['type']].'</td>';
						$h .= '<td class="td-vertical-align-middle">'.self::getDates($eAbsence).'</td>';
						$h .= '<td class="text-end td-vertical-align-middle">'.self::getDuration($eAbsence).'</td>';
						$h .= '<td class="td-vertical-align-middle">'.self::getStatus($eAbsence).'</td>';
						if($eAbsence->isPending()) {
							$actions = $this->getActions($eAbsence, s("Modifier la demande"), s("Supprimer la demande"));
						} else {
							$actions = $this->getActions($eAbsence, s("Modifier l'absence"), s("Supprimer l'absence"));
						}
						$h .= '<td class="text-end td-vertical-align-middle">'.$actions.'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les absences d'une personne sur sa fiche, pour le gérant, dans le tableau de l'onglet Absences (`getRow()`), une
	 * ligne par absence, de la plus récente à la plus ancienne : au bureau, une liste qui peut grandir se lit en
	 * colonnes (décidé le 2026-11-07), et au téléphone en cartes, comme dans l'onglet. Une demande porte sa réponse
	 * au bout de la ligne, comme dans l'onglet.
	 */
	public function getLines(\Collection $cAbsence, string $create): string {

		if($cAbsence->empty()) {
			return \main\DesignUi::getBlockEmpty(s("Aucune absence"), buttons: $create);
		}

		\Asset::css('hr', 'absence.css');

		// La cellule du crayon, que seul le téléphone montre, n'a pas d'en-tête : au bureau, elle est masquée.
		$h = '<table class="tbody-even hr-absence-table util-table-stack util-list-cards">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Motif").'</th>';
					$h .= '<th>'.s("Dates").'</th>';
					$h .= '<th class="text-end">'.s("Durée").'</th>';
					$h .= '<th class="td-min-content"></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			// Les lignes se lisent comme un groupe de l'onglet Absences, d'un seul fond (`tbody-even`) et, au bureau,
			// séparées par un filet pointillé (`tbody-group-sub`).
			$h .= '<tbody class="tbody-group-sub">';
				foreach($cAbsence as $eAbsence) {
					if($eAbsence->isPending()) {
						$h .= $this->getRow($eAbsence, $this->getDecision($eAbsence), requested: TRUE, person: TRUE);
					} else {
						$h .= $this->getRow($eAbsence, $this->getActions($eAbsence, s("Modifier l'absence"), s("Supprimer l'absence")), requested: FALSE, person: TRUE);
					}
				}
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le geste d'ajout des absences, sur la fiche d'une personne : au bout du titre de la section, ou dans le bloc qui
	 * dit qu'elle est vide (`MemberUi::getUserRecord()`).
	 */
	public static function getCreate(\structure\Member $eMember, string $class): string {
		return '<a href="/hr/absence:create?structure='.$eMember['structure']['id'].'&user='.$eMember['user']['id'].'" class="'.$class.'">'.\Asset::icon('plus-circle').' '.s("Ajouter une absence").'</a>';
	}

	/**
	 * Le gérant saisit pour une personne qu'il choisit, l'absence étant validée d'emblée ; une personne au
	 * planning demande pour elle-même. Depuis « Mes absences » du planning, le gérant saisit pour lui-même, et
	 * sa personne se lit comme au panneau de modification.
	 */
	public function create(\structure\Structure $eStructure, Absence $eAbsence): \Panel {

		$form = new \util\FormUi();

		$manage = $eStructure->canManage();

		$h = $form->openAjax('/hr/absence:doCreate', ['class' => 'form-columns form-columns-33 form-columns-xs']);

			$h .= $form->hidden('structure', $eStructure);

			if($eAbsence['chooseUser']) {
				$h .= $form->dynamicGroup($eAbsence, 'user');
			} else if($manage) {
				$h .= $form->hidden('origin', 'planning');
				$h .= $form->group(
					s("Personne"),
					$eAbsence['user']->getName()
				);
			}

			$h .= $this->getFields($form, $eAbsence);

			$h .= $form->group(
				content: $form->submit($manage ? s("Ajouter l'absence") : s("Envoyer la demande"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-absence-create',
			title: $manage ? s("Ajouter une absence") : s("Demander une absence"),
			body: $h,
			close: 'reload',
			width: \Panel::SHORT
		);

	}

	public function update(Absence $eAbsence): \Panel {

		$form = new \util\FormUi();

		$h = '';

		// La réponse se donne d'ici aussi : qui ouvre la demande pour la retoucher y répond sans refermer le panneau.
		if($eAbsence->assertValidate()) {
			$h .= '<div class="util-block-todo">';
				$h .= '<div class="util-block-info-text">';
					$h .= '<div class="util-block-info-title">'.s("Demandée le {value}", \util\DateUi::numeric(substr($eAbsence['createdAt'], 0, 10), \util\DateUi::DAY_MONTH)).'</div>';
				$h .= '</div>';
				$h .= '<div class="util-block-info-actions">'.$this->getAnswer($eAbsence, '').'</div>';
			$h .= '</div>';
		}

		$h .= $form->openAjax('/hr/absence:doUpdate', ['class' => 'form-columns form-columns-33 form-columns-xs']);

			$h .= $form->hidden('structure', $eAbsence['structure']);
			$h .= $form->hidden('id', $eAbsence);

			$h .= $form->group(
				s("Personne"),
				$eAbsence['user']->getName()
			);

			$h .= $this->getFields($form, $eAbsence);

			// La suppression se fait d'ici : sur la fiche, l'absence n'a pas d'autre geste que son rang, qui
			// ouvre ce panneau.
			$h .= $form->group(
				content: \main\DesignUi::getActionBar($form->submit(s("Enregistrer")), '<a data-ajax="/hr/absence:doDelete" post-structure="'.$eAbsence['structure']['id'].'" post-id="'.$eAbsence['id'].'" data-confirm="'.self::getDeleteConfirm($eAbsence).'" class="btn btn-outline-primary">'.($eAbsence->isPending() ? s("Supprimer la demande") : s("Supprimer")).'</a>')
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-absence-update',
			title: $eAbsence->isPending() ? s("Modifier la demande") : s("Modifier l'absence"),
			body: $h,
			close: 'reload',
			width: \Panel::SHORT
		);

	}

	/**
	 * Le motif, puis les bornes et la durée, par jour ou par heure. Les deux onglets postent les mêmes noms : seul
	 * celui qui est choisi les envoie, `tabs-exclusive` désactivant le `fieldset` de l'autre.
	 */
	protected function getFields(\util\FormUi $form, Absence $eAbsence): string {

		$hour = ($eAbsence['unit'] === Absence::HOUR);

		$from = ($eAbsence['from'] === NULL) ? NULL : substr($eAbsence['from'], 0, 10);
		$fromTime = ($eAbsence['from'] === NULL) ? NULL : substr($eAbsence['from'], 11);
		$to = ($eAbsence['to'] === NULL) ? NULL : substr($eAbsence['to'], 0, 10);
		$toTime = ($eAbsence['to'] === NULL) ? NULL : substr($eAbsence['to'], 11);

		$h = $form->dynamicGroup($eAbsence, 'type');

		$h .= '<div class="tabs tabs-exclusive">';

			$h .= '<div class="tabs-item tabs-form">';
				$h .= \main\DesignUi::getTabItem('day', s("Par jour"), $hour === FALSE);
				$h .= \main\DesignUi::getTabItem('hour', s("Par heure"), $hour);
			$h .= '</div>';

			$h .= '<div class="tabs-panel">';

				$h .= '<div class="tab-panel'.($hour ? '' : ' selected').'" data-tab="day">';
					$h .= '<fieldset'.($hour ? ' disabled' : '').'>';

						$h .= $form->hidden('unit', Absence::DAY);

						$h .= $form->group(
							s("Premier jour"),
							$form->inputGroup(
								$form->date('from[date]', $from).
								$form->select('from[half]', [
									'all' => s("toute la journée"),
									'afternoon' => s("l'après-midi")
								], ($hour === FALSE and $fromTime === AbsenceLib::NOON) ? 'afternoon' : 'all', ['required' => TRUE])
							),
							['data-wrapper' => 'from']
						);

						$h .= $form->group(
							s("Dernier jour"),
							$form->inputGroup(
								$form->date('to[date]', $to).
								$form->select('to[half]', [
									'all' => s("toute la journée"),
									'morning' => s("le matin")
								], ($hour === FALSE and $toTime === AbsenceLib::NOON) ? 'morning' : 'all', ['required' => TRUE])
							),
							['data-wrapper' => 'to']
						);

						$h .= $this->getDurationGroup($form, $eAbsence, Absence::DAY);

					$h .= '</fieldset>';
				$h .= '</div>';

				$h .= '<div class="tab-panel'.($hour ? ' selected' : '').'" data-tab="hour">';
					$h .= '<fieldset'.($hour ? '' : ' disabled').'>';

						$h .= $form->hidden('unit', Absence::HOUR);

						$h .= $form->group(
							s("Jour"),
							$form->date('from[date]', $from),
							['data-wrapper' => 'from']
						);

						$h .= $form->group(
							s("Heures"),
							$form->inputGroup(
								$form->time('from[time]', $hour ? substr($fromTime, 0, 5) : NULL).
								$form->addon(s("à")).
								$form->time('to[time]', $hour ? substr($toTime, 0, 5) : NULL)
							),
							['data-wrapper' => 'to']
						);

						$h .= $this->getDurationGroup($form, $eAbsence, Absence::HOUR);

					$h .= '</fieldset>';
				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La durée se saisit, en jours ou en heures selon l'onglet ; une durée enregistrée dans l'autre unité ne se
	 * recopie pas, elle n'y aurait pas de sens.
	 */
	protected function getDurationGroup(\util\FormUi $form, Absence $eAbsence, string $unit): string {

		return $form->dynamicGroup($eAbsence, 'duration', function(\PropertyDescriber $d) use($unit) {
			$d->default = fn(Absence $e) => ($e['unit'] === $unit) ? $e['duration'] : NULL;
			$d->unit = match($unit) {
				Absence::DAY => s("jours"),
				Absence::HOUR => s("h")
			};
		});

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Absence::model()->describer($property, [
			'from' => s("Début de l'absence"),
			'to' => s("Fin de l'absence"),
			'duration' => s("Durée"),
			'user' => s("Personne"),
			'type' => s("Motif"),
		]);

		switch($property) {

			case 'type' :
				$d->field = 'radio';
				$d->values = [
					Absence::VACATION => s("Congés payés"),
					Absence::RTT => s("RTT"),
					Absence::RECOVERY => s("Récupération"),
					Absence::SICKNESS => s("Maladie"),
					Absence::WORK_ACCIDENT => s("Accident du travail"),
					Absence::PARENTAL => s("Maternité ou paternité"),
					Absence::FAMILY_EVENT => s("Événement familial"),
					Absence::UNPAID => s("Congé sans solde"),
					Absence::OTHER => s("Autre motif")
				];
				$d->attributes = [
					'columns' => 3,
					'required' => TRUE
				];
				break;

			case 'user' :
				$d->values = fn(Absence $e) => $e['cUser'] ?? $e->expects(['cUser']);
				break;

		}

		return $d;

	}

}
?>
