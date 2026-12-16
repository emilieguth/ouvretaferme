<?php
namespace hr;

class TeammateUi {

	/**
	 * L'affiche du suivi RH, sous la liste des personnes tant que la RH ne s'atteint pas (décidé le 2026-11-15).
	 * `$featureOffer` est l'offre que la page a lue (`StructureLib::getFeatureOffer()`) : vide, la structure tient
	 * l'offre et l'affiche mène à la page Fonctionnalités, où la RH s'allume ; sinon le pied de l'affiche nomme
	 * l'offre qui l'ouvre, seul geste de l'affiche. Elle se pose sur la forme de ce que la RH montre, une ligne par
	 * personne, son avatar en rond et ses jours, en barres neutres (`hr-teammate-locked-*`) qui se voient autour d'elle.
	 */
	public function getStart(\structure\Structure $eStructure, array $featureOffer): string {

		if($featureOffer === []) {

			$buttons = '<a href="'.\structure\StructureUi::urlSettingsFeatures($eStructure).'" class="btn btn-xl btn-primary">'.s("Activer le suivi RH").'</a>';
			$buttons .= ' <a href="'.\learning\HelpUi::url('suivi-rh').'" data-ajax-navigation="never" target="_blank" class="btn btn-xl btn-outline-primary">'.s("Lire l'aide").'</a>';

			$offer = [];

		} else {

			$buttons = '';

			// Le pied ne porte pas de titre : l'affiche dit déjà de quoi il s'agit, et la phrase nomme l'offre.
			$offer = \structure\StructureUi::getObserverEntries(
				'getFeaturePosterOffers',
				$eStructure,
				\structure\Structure::FEATURE_HR,
				$featureOffer,
				'',
				fn(string $offer) => s("Le suivi RH est inclus dans l'offre {offer}.", ['offer' => $offer])
			)[0];

		}

		\Asset::css('hr', 'teammate.css');

		$poster = \main\DesignUi::getStartPoster(
			title: s("Suivez le temps de travail et les absences de votre équipe"),
			word: s("le temps de travail et les absences"),
			content: '<p>'.s("Chaque personne a son contrat, saisit ses journées et demande ses absences. En fin de mois, sa synthèse s'exporte pour la paie.").'</p>',
			buttons: $buttons,
			friend: 'fourmi-ardoise',
			companion: 'papillon-jaune',
			tools: [
				['clock-history', s("Temps de travail"), s("Le temps de chaque journée, et les heures supplémentaires calculées sur le contrat, en heures par semaine ou annualisé."), 'production'],
				['calendar-x', s("Absences"), s("Vos salariés demandent leurs congés payés et leurs autres absences, que vous validez et qui s'affichent au planning."), 'production'],
			],
			toolsLayout: 'cards',
			offer: $offer,
			offerLast: TRUE,
			offerFriendBesideName: TRUE,
			friendAbove: TRUE
		);

		$bar = \main\DesignUi::getLockedBar(...);

		$people = '';

		// Dix fois les mêmes personnes, vingt rangées : le fond doit descendre au-delà du point où le fondu s'éteint, à
		// toute largeur et avec ou sans pied d'offre.
		foreach(array_merge(...array_fill(0, 10, [[9, [3, 3, 5, 3]], [7, [3, 6, 3]], [10, [5, 3, 3, 3]], [8, [3, 3, 3]]])) as [$name, $days]) {

			$people .= '<div class="hr-teammate-locked-person">';
				$people .= '<i class="hr-teammate-locked-avatar"></i>';
				$people .= '<div class="hr-teammate-locked-lines">';
					$people .= \main\DesignUi::getLockedTitle($name);
					$people .= '<div class="hr-teammate-locked-days">'.implode('', array_map($bar, $days)).'</div>';
				$people .= '</div>';
			$people .= '</div>';

		}

		return \main\DesignUi::getLockedPoster($people, $poster);

	}

	/**
	 * L'onglet Personnes d'une structure de production. « Planning » met chaque personne de l'équipe
	 * sur la barre de ses périodes de l'année, rangée selon qu'elle est là, partie dans l'année ou partie avant ;
	 * `$team` vient de `TeammateLib::group()`. « Hors planning » liste dessous ceux qui ont un accès sans être dans
	 * l'équipe, puis les invitations.
	 */
	public function getManage(\structure\Structure $eStructure, array $team, int $year, \Collection $cMemberOutside, \Collection $cInvite, \Collection $cInviteFinished): string {

		// RH éteinte, la colonne Contrat part des deux tableaux : un même drapeau les gouverne, et ils restent alignés.
		// La roue des invitations, seul geste resté sur une ligne, pose de même sa colonne dans les deux.
		$hr = $eStructure->acceptHr();
		$invites = ($cInvite->notEmpty() or $cInviteFinished->notEmpty());

		$h = $this->getTeam($eStructure, $team, $year, $hr, $invites);
		$h .= $this->getOutside($eStructure, $cMemberOutside, $cInvite, $cInviteFinished, $hr, $invites);

		return $h;

	}

	protected function getTeam(\structure\Structure $eStructure, array $team, int $year, bool $hr, bool $invites): string {

		\Asset::css('hr', 'teammate.css');

		[
			'groups' => $groups,
			'days' => $days,
			'today' => $today,
			'isCurrent' => $isCurrent
		] = $team;

		$h = \main\DesignUi::getTitle(NULL, '<div class="flex-buttons"><h2 class="mb-0">'.s("Planning").'</h2>'.$this->getYearNavigation($eStructure, $year, $isCurrent).'</div>');

		if(
			$groups['now']->empty() and
			$groups['year']->empty() and
			$groups['before']->empty()
		) {
			$h .= \main\DesignUi::getBlockEmpty($isCurrent ? s("Personne n'est encore dans l'équipe") : s("Personne n'a travaillé dans l'équipe en {value}", $year));
			return $h;
		}

		$h .= '<table class="tr-even hr-teammate-table util-table-stack util-list-cards util-link-cover-wide">';

			$h .= $this->getHead($this->getGraduation(), s("Contrat"), $hr, $invites);

			if($isCurrent) {
				$h .= $this->getGroup(s("Actuellement"), $groups['now'], $days, $today, $hr, $invites);
				$h .= $this->getGroup(s("Partis cette année"), $groups['year'], $days, $today, $hr, $invites);
			} else {
				$h .= $this->getGroup(s("En {value}", $year), $groups['year'], $days, $today, $hr, $invites);
			}

			$h .= $this->getGroup(s("Partis avant {value}", $year), $groups['before'], $days, $today, $hr, $invites, fold: TRUE);

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les personnes sans compte y entrent comme celles qui ont un accès : elles n'ont pas d'autre place sur l'écran.
	 * RH allumée, la colonne Contrat y reste vide pour l'alignement sur le tableau de l'équipe.
	 */
	protected function getOutside(\structure\Structure $eStructure, \Collection $cMemberOutside, \Collection $cInvite, \Collection $cInviteFinished, bool $hr, bool $invites): string {

		if(
			$cMemberOutside->empty() and
			$cInvite->empty() and
			$cInviteFinished->empty()
		) {
			return '';
		}

		$h = '<div class="mt-2">';

			$h .= \main\DesignUi::getTitle('h2', s("Hors planning").($cMemberOutside->empty() ? '' : ' '.\main\DesignUi::getCounter($cMemberOutside->count())));

			$h .= '<table class="tr-even hr-teammate-table util-table-stack util-list-cards util-link-cover-wide">';

				$h .= $this->getHead(s("Ajouté"), '', $hr, $invites);

				if($cMemberOutside->notEmpty()) {

					$h .= '<tbody class="tbody-group-sub">';

						foreach($cMemberOutside as $eMember) {

							$urlPlanning = '/hr/teammate:create?structure='.$eStructure['id'].'&user='.$eMember['user']['id'];

							$h .= '<tr class="tr-sub util-table-stack-lead">';

								$h .= '<td class="td-min-content td-vertical-align-middle">';
									$h .= \user\UserUi::getVignette($eMember['user'], '2.5rem');
								$h .= '</td>';

								$h .= '<td class="td-vertical-align-middle util-list-subject">';
									$h .= $this->getName($eMember['user'], $eMember);
								$h .= '</td>';

								// Le bouton prend la colonne de la frise, celle où la personne apparaîtra : posé en bout de ligne,
								// il élargirait la dernière colonne de ce tableau seul, et les deux tableaux ne s'aligneraient
								// plus.
								$h .= '<td class="td-vertical-align-middle hr-teammate-period">';
									$h .= '<span class="util-annotation util-table-stack-mark" data-label="'.s("ajout le").'">'.\util\DateUi::numeric($eMember['createdAt'], \util\DateUi::DATE).'</span>';
									$h .= '<a href="'.$urlPlanning.'" class="btn btn-outline-primary ml-2">'.\Asset::icon('person-plus-fill').' '.s("Ajouter au planning").'</a>';
								$h .= '</td>';

								if($hr) {
									$h .= '<td></td>';
								}

								$h .= '<td class="td-vertical-align-middle hr-teammate-access">'.$this->getAccess($eMember['user'], $eStructure['id'], $eMember).'</td>';

								if($invites) {
									$h .= '<td></td>';
								}

								$h .= $this->getOpen('/structure/member:show?id='.$eMember['id']);

							$h .= '</tr>';

						}

					$h .= '</tbody>';

				}

				$h .= $this->getInvites(s("Invitations en attente"), $cInvite, $hr, fold: FALSE);
				$h .= $this->getInvites(s("Invitations terminées"), $cInviteFinished, $hr, fold: TRUE);

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'en-tête que partagent les deux tableaux de l'onglet. Toutes les colonnes sauf Personne ont leur largeur :
	 * la dernière, celle de la roue des invitations, est vide au-dessus, et sa largeur écrite, celle de la roue avec
	 * le jeu de la cellule, la tient pareille dans les deux tableaux. Personne prend le reste, le même au-dessus et
	 * en dessous, et les deux tableaux s'alignent. Les lignes repliées n'y comptent pas, ce qui fait que déplier un
	 * groupe ne déplace rien.
	 */
	protected function getHead(string $first, string $contract, bool $hr, bool $invites): string {

		// Sous 768 px, le tableau se lit en rangs (util-table-stack), et ses colonnes n'ont plus d'en-tête à porter.
		$h = '<thead class="hide-sm-down">';
			$h .= '<tr>';
				$h .= '<th colspan="2">'.s("Personne").'</th>';
				$h .= '<th style="width: 32%">'.$first.'</th>';
				if($hr) {
					$h .= '<th style="width: 20%">'.$contract.'</th>';
				}
				$h .= '<th style="width: 15%">'.s("Rôle").'</th>';
				if($invites) {
					$h .= '<th style="width: 6.5rem"></th>';
				}
				$h .= '<th></th>';
			$h .= '</tr>';
		$h .= '</thead>';

		return $h;

	}

	protected function getInvites(string $title, \Collection $cInvite, bool $hr, bool $fold): string {

		if($cInvite->empty()) {
			return '';
		}

		$uiInvite = new \structure\InviteUi();

		$h = $this->getGroupTitle($title, $cInvite->count(), $fold);

		$h .= '<tbody class="tbody-group-sub">';

			foreach($cInvite as $eInvite) {

				$h .= '<tr class="tr-sub util-table-stack-lead">';

					$h .= '<td class="td-min-content td-vertical-align-middle">';
						$h .= \user\UserUi::getVignette(new \user\User(), '2.5rem');
					$h .= '</td>';

					$h .= '<td class="td-vertical-align-middle util-list-subject">';
						// Une adresse ne se coupe qu'aux points et après l'arobase : sans ces césures, une adresse longue
						// élargirait la colonne Personne de ce tableau seul, et les deux tableaux ne s'aligneraient plus.
						if($eInvite['email'] !== NULL) {
							$h .= str_replace(['@', '.'], ['@<wbr>', '.<wbr>'], encode($eInvite['email']));
						} else {
							$h .= $uiInvite->getCode($eInvite).' <span class="util-annotation">'.s("sans adresse").'</span>';
						}
					$h .= '</td>';

					$h .= '<td class="td-vertical-align-middle hr-teammate-period">';
						if($eInvite['expiresAt'] !== NULL) {
							$h .= '<span class="util-annotation util-table-stack-mark">'.s("expire le {value}", \util\DateUi::numeric($eInvite['expiresAt'])).'</span>';
						}
					$h .= '</td>';

					if($hr) {
						$h .= '<td></td>';
					}

					$h .= '<td class="td-vertical-align-middle hr-teammate-access">'.encode($eInvite['memberRole']['name']).'</td>';

					$h .= '<td class="text-end td-vertical-align-middle hr-teammate-actions">';
						$h .= $uiInvite->getActions($eInvite);
					$h .= '</td>';

					$h .= $this->getOpen($eInvite->assertUpdate() ? '/structure/invite:show?id='.$eInvite['id'] : '');

				$h .= '</tr>';

			}

		$h .= '</tbody>';

		return $h;

	}

	/**
	 * Le pas d'une année à l'autre reprend celui du planning à la semaine (`planning\CalendarUi::getWeek()`).
	 * L'année suivante reste visible et inactive sur l'année en cours, la page ne montrant pas l'avenir.
	 */
	protected function getYearNavigation(\structure\Structure $eStructure, int $year, bool $isCurrent): string {

		$url = \structure\StructureUi::urlTeam($eStructure).'?year=';

		$h = '<div class="flex-buttons">';
			$h .= '<a href="'.$url.($year - 1).'" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('chevron-left').'</a>';
			$h .= '<h2 class="mb-0">'.$year.'</h2>';
			if($isCurrent) {
				$h .= '<a class="btn btn-only-icon btn-outline-primary disabled">'.\Asset::icon('chevron-right').'</a>';
			} else {
				$h .= '<a href="'.$url.($year + 1).'" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('chevron-right').'</a>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les initiales des mois : à 1199 px, chacun des douze mois tient dans une case d'environ 23 px.
	 */
	protected function getGraduation(): string {

		$marks = [];

		for($month = 1; $month <= 12; $month++) {
			$marks[] = mb_strtoupper(mb_substr(\util\DateUi::getMonthName($month), 0, 1));
		}

		return \main\DesignUi::getGraduation($marks, alone: TRUE);

	}

	/**
	 * Les trois groupes ont la même tête et les mêmes lignes filles : seul celui des personnes parties avant
	 * l'année se replie, et ses lignes n'ont rien à montrer sur la barre de l'année.
	 */
	protected function getGroup(string $title, \Collection $cTeammate, int $days, ?int $today, bool $hr, bool $invites, bool $fold = FALSE): string {

		if($cTeammate->empty()) {
			return '';
		}

		$h = $this->getGroupTitle($title, $cTeammate->count(), $fold);

		$h .= '<tbody class="tbody-group-sub">';
			$h .= $this->getRows($cTeammate, $days, $today, $hr, $invites, $fold === FALSE);
		$h .= '</tbody>';

		return $h;

	}

	/**
	 * La tête d'un groupe, celle des personnes de l'équipe comme celle des invitations. Un groupe replié s'ouvre sur
	 * sa tête.
	 */
	protected function getGroupTitle(string $title, int $count, bool $fold): string {

		$h = '<tbody class="tbody-group tbody-group-head'.($fold ? ' tbody-group-fold' : '').'">';
			$h .= '<tr class="tr-title">';
				$h .= '<td colspan="10">';
					if($fold) {
						$h .= '<a class="tbody-group-toggle" onclick="this.closest(\'tbody\').classList.toggle(\'tbody-group-open\')">';
							$h .= $title.' '.\main\DesignUi::getCounter($count);
							$h .= \main\DesignUi::getFoldChevron();
						$h .= '</a>';
					} else {
						$h .= $title.' '.\main\DesignUi::getCounter($count);
					}
				$h .= '</td>';
			$h .= '</tr>';
		$h .= '</tbody>';

		return $h;

	}

	protected function getRows(\Collection $cTeammate, int $days, ?int $today, bool $hr, bool $invites, bool $withRail): string {

		$h = '';

		foreach($cTeammate as $eTeammate) {

			$eMember = $eTeammate['eMember'];
			$ePresence = $eTeammate['ePresenceShown'];

			$h .= '<tr class="tr-sub util-table-stack-lead">';

				$h .= '<td class="td-min-content td-vertical-align-middle">';
					$h .= \user\UserUi::getVignette($eTeammate['user'], '2.5rem');
				$h .= '</td>';

				$h .= '<td class="td-vertical-align-middle util-list-subject">';
					$h .= $this->getName($eTeammate['user'], $eMember);
				$h .= '</td>';

				$h .= '<td class="td-vertical-align-middle hr-teammate-period">';
					if($withRail) {
						$h .= $this->getRail($eTeammate['structure'], $eTeammate['ranges'], $eTeammate['segments'], $days, $today, rangesPresence: $eTeammate['rangesPresence'], segmentsAbsence: $eTeammate['segmentsAbsence'], class: 'util-table-stack-block');
					}
					$h .= '<div class="font-sm util-table-stack-mark">';
						$h .= new PresenceUi()->getPeriod($ePresence);
						if($eTeammate['periodsBefore'] > 0) {
							$h .= ' <span class="color-muted">'.p("et {value} période de présence avant", "et {value} périodes de présence avant", $eTeammate['periodsBefore']).'</span>';
						}
					$h .= '</div>';
					if($withRail) {
						foreach($eTeammate['cPresenceComing'] as $ePresenceComing) {
							$h .= '<div class="font-sm hr-teammate-coming util-table-stack-mark util-table-stack-block">'.new PresenceUi()->getPeriod($ePresenceComing).'</div>';
						}
					}
				$h .= '</td>';

				if($hr) {
					$h .= '<td class="td-vertical-align-middle hr-teammate-contract">';
						if($ePresence->notEmpty()) {
							$h .= $ePresence['eContract']->empty() ? \util\TextUi::none() : ContractUi::getText($ePresence['eContract']);
						}
					$h .= '</td>';
				}

				$h .= '<td class="td-vertical-align-middle hr-teammate-access">'.$this->getAccess($eTeammate['user'], $eTeammate['structure']['id'], $eMember).'</td>';

				if($invites) {
					$h .= '<td></td>';
				}

				if($eMember->notEmpty()) {
					$h .= $this->getOpen('/structure/member:show?id='.$eMember['id']);
				} else if($withRail and $ePresence->notEmpty()) {
					$h .= $this->getOpen('/hr/presence:update?structure='.$eTeammate['structure']['id'].'&id='.$ePresence['id'], keep: TRUE);
				} else {
					$h .= $this->getOpen('');
				}

			$h .= '</tr>';

		}

		return $h;

	}

	/**
	 * Le chevron d'une ligne, qui la clôt : au téléphone la ligne devient un rang touché entier, qui ouvre `$url`, et
	 * ses boutons partent sur l'écran qu'il ouvre (`teammate.css`). Le bureau ouvre la même page par le rang entier.
	 * Une ligne sans `$url` n'a pas d'autre écran, et garde ses boutons ; avec `$keep`, l'écran ouvert ne les porte
	 * pas (la période d'une personne sans fiche, que le bureau ouvre par la frise), et ils restent aussi. La cellule
	 * porte son propre lien, le CSS ne pouvant pas le tirer d'un lien voisin : le nom d'une invitation n'en porte pas,
	 * et son écran ne s'ouvre que par ce chevron.
	 */
	protected function getOpen(string $url, bool $keep = FALSE): string {

		$h = '<td class="td-min-content td-vertical-align-middle hr-teammate-open util-table-stack-action'.($keep ? ' hr-teammate-open-keep' : '').'">';
			if($url !== '') {
				$h .= '<a href="'.$url.'" class="util-link-cover">'.\Asset::icon('chevron-right').'</a>';
			}
		$h .= '</td>';

		return $h;

	}

	/**
	 * Une période d'un jour garde un pour cent de large, sans quoi elle ne se verrait pas (`DesignUi::getRailRange()`).
	 *
	 * Les absences validées de chaque période (`$segments`, `TeammateLib::fillSegments()`) se posent par-dessus,
	 * hachurées, sans couper la période, qui reste d'un seul tenant (décidé le 17/10). Elles vivent
	 * dans la période, qui les rogne à ses bouts arrondis. Sur une année, une bande d'un jour ferait moins d'un
	 * pixel sous 576 px : la frise n'y montre alors que les périodes. Sur un mois, un jour y fait encore 6 px,
	 * et l'onglet Absences du planning garde ses bandes (`$absencesXs`).
	 *
	 * Avec `$rangesPresence`, les identifiants des périodes dans l'ordre de `$ranges`, chaque période ouvre sa
	 * modification (décidé le 20/10). Le lien couvre la période sous ses absences au lieu de la
	 * remplacer, une absence ne pouvant pas devenir à son tour un lien à l'intérieur d'un lien.
	 *
	 * Avec `$segmentsAbsence` (`TeammateLib::fillSegments()`), chaque absence ouvre aussi la sienne, par un lien
	 * frère posé sur sa propre étendue et non sur la bande : une bande réunit des absences voisines, dont
	 * chacune doit ouvrir la bonne. Le lien suit la bande, effacé sous 576 px avec elle.
	 */
	public function getRail(\structure\Structure $eStructure, array $ranges, array $segments, int $days, ?int $today, bool $absencesXs = FALSE, array $rangesPresence = [], array $segmentsAbsence = [], string $class = ''): string {

		// La frise sort aussi hors de l'onglet Personnes, sur la fiche d'une personne, et ses périodes et absences
		// n'ont de forme que par cette feuille.
		\Asset::css('hr', 'teammate.css');

		$railRanges = [];

		foreach($ranges as $index => [$start, $stop]) {

			// Les absences se placent en pour cent de leur période, qui les rogne à ses bouts arrondis
			$absences = '';

			foreach($segments[$index] as [$absenceStart, $absenceStop]) {
				$absences .= '<i class="hr-teammate-absence'.($absencesXs ? '' : ' hide-xs-down').'" style="left: '.round(($absenceStart - $start) / ($stop - $start) * 100, 3).'%; width: '.round(($absenceStop - $absenceStart) / ($stop - $start) * 100, 3).'%"></i>';
			}

			// Les liens suivent la plage au lieu d'y entrer : la plage rogne ce qu'elle contient à ses bouts arrondis,
			// et la cible de la souris doit pouvoir être plus haute que le trait. Ils prennent l'étendue dessinée de la
			// période, qu'une période courte élargit, et une absence s'y place ; son lien vient après celui de la
			// période pour recevoir le clic.
			[$left, $width] = \main\DesignUi::getRailRange($days, $start, $stop);

			$links = '';

			if($rangesPresence !== []) {
				$links .= '<a href="/hr/presence:update?structure='.$eStructure['id'].'&id='.$rangesPresence[$index].'" class="hr-teammate-range-link" style="left: '.$left.'%; width: '.$width.'%"></a>';
			}

			if($segmentsAbsence !== []) {
				foreach($segmentsAbsence[$index] as [$absenceId, $absenceStart, $absenceStop]) {
					$links .= '<a href="/hr/absence:update?structure='.$eStructure['id'].'&id='.$absenceId.'" class="hr-teammate-absence-link'.($absencesXs ? '' : ' hide-xs-down').'" style="left: '.round($left + ($absenceStart - $start) / ($stop - $start) * $width, 3).'%; width: '.round(($absenceStop - $absenceStart) / ($stop - $start) * $width, 3).'%"></a>';
				}
			}

			$railRanges[] = [$start, $stop, ['class' => 'hr-teammate-range', 'content' => $absences, 'after' => $links]];

		}

		// Le repère du jour au milieu de sa case
		return \main\DesignUi::getRail($days, $railRanges, marker: ($today === NULL) ? NULL : $today + 0.5, color: 'secondary', class: $class);

	}

	/**
	 * Le nom mène à la fiche dès que la personne a une adhésion, ce qui est le cas de toute l'équipe, et son lien couvre
	 * le rang, que le tableau ouvre ainsi entier au bureau aussi (`util-link-cover-wide`). Un badge dit à côté ce qui
	 * manque à son accès (décidé le 22/10) : un compte fermé, pas de compte, ou plus de rôle.
	 */
	protected function getName(\user\User $eUser, \structure\Member $eMember): string {

		if($eMember->notEmpty()) {
			$h = '<a href="/structure/member:show?id='.$eMember['id'].'" class="util-button util-link-cover">'.$eUser->getName().'</a>';
		} else {
			$h = $eUser->getName();
		}

		if($eUser['status'] === \user\User::CLOSED) {
			$h .= ' <span class="badge badge-neutral">'.s("Compte fermé").'</span>';
		} else if(
			$eMember->empty() or
			$eMember->acceptInvite()
		) {
			$h .= ' <span class="badge badge-neutral">'.s("Sans compte").'</span>';
		} else if($eMember->isRevoked()) {
			$h .= ' <span class="badge badge-neutral">'.s("Sans accès").'</span>';
		}

		return $h;

	}

	/**
	 * Un compte fermé n'a plus rien à recevoir. Une personne sans compte s'invite à en créer un, une personne
	 * sans accès à le retrouver.
	 */
	protected function getAccess(\user\User $eUser, int $structure, \structure\Member $eMember): string {

		if($eUser['status'] === \user\User::CLOSED) {
			return '';
		}

		if(
			$eMember->empty() or
			$eMember->acceptInvite()
		) {
			return $this->getInvite($structure, $eMember);
		}

		if($eMember->isRevoked()) {
			return $this->getGiveBack($structure, $eMember);
		}

		return encode($eMember['role']['name']);

	}

	/**
	 * L'invitation existante à l'adresse du compte, ou le geste qui en crée une : l'acceptation rend son adhésion
	 * gardée à la personne (`structure\InviteLib::acceptMember()`).
	 */
	protected function getGiveBack(int $structure, \structure\Member $eMember): string {

		if($eMember['eInvite']->notEmpty()) {
			return \structure\InviteUi::getSentToMember($eMember['eInvite']);
		}

		return '<a href="/structure/invite:createMember?structure='.$structure.'&revoked='.$eMember['id'].'" class="btn btn-sm btn-outline-primary">'.s("Redonner un accès").'</a>';

	}

	/**
	 * L'invitation existante, que seule une personne qui administre ouvre, comme l'écran qui la porte.
	 * Celle d'une personne sans compte la désigne, pour que le compte qui l'accepte reprenne son passé.
	 */
	protected function getInvite(int $structure, \structure\Member $eMember): string {

		if(
			$eMember->notEmpty() and
			$eMember['eInvite']->notEmpty()
		) {
			return \structure\InviteUi::getSentToMember($eMember['eInvite']);
		}

		$url = '/structure/invite:createMember?structure='.$structure;

		if(
			$eMember->notEmpty() and
			$eMember->acceptInvite()
		) {
			$url .= '&member='.$eMember['id'];
		}

		return '<a href="'.$url.'" class="btn btn-sm btn-outline-primary">'.s("Inviter à créer un compte").'</a>';

	}

	public function create(\structure\Structure $eStructure, Teammate $eTeammate, Presence $ePresence, Contract $eContract): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/hr/teammate:doCreate', ['class' => 'form-columns form-columns-33 form-columns-xs']);

			$h .= $form->hidden('structure', $eStructure);

			// Une personne qui a déjà un compte arrive de sa ligne « Hors planning » ou de sa fiche, et `build()` refait
			// au POST la vérification qu'elle est membre de la structure, de tout statut, et pas déjà dans l'équipe.
			if($eTeammate['user']->notEmpty()) {

				$h .= $form->hidden('source', 'member');
				$h .= $form->hidden('user', $eTeammate['user']);
				$h .= $form->group(
					self::p('user')->label,
					$eTeammate['user']->getName(),
					['data-wrapper' => 'user']
				);

			} else {
				$h .= $form->hidden('source', 'ghost');
				$h .= $form->dynamicGroups(new \user\User(), ['firstName', 'lastName']);
			}

			$h .= $form->dynamicGroups($ePresence, ['from', 'to']);
			$h .= ContractUi::getFields($form, $eContract);

			$h .= $form->group(
				content: $form->submit($eTeammate['user']->notEmpty() ? s("Ajouter au planning") : s("Ajouter la personne"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-teammate-create',
			title: $eTeammate['user']->notEmpty() ? s("Ajouter au planning") : s("Ajouter une personne sans compte"),
			body: $h,
			close: 'reload'
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Teammate::model()->describer($property, [
			'user' => s("Personne"),
		]);

		return $d;

	}

}
?>
