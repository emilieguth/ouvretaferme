<?php
namespace learning;

/**
 * L'accueil d'un réseau vu par son équipe (`/groupe/{id}`), dans la présentation de l'accueil d'une
 * structure : la date et les raccourcis en tête, puis les colonnes « À faire » et « À suivre », en
 * onglets au téléphone (`\dashboard\DashboardUi::getColumnsGrid()`). « À faire » reste affichée
 * vide, et dit qu'il n'y a rien à faire : c'est la colonne que l'équipe vient lire.
 * « À suivre » range les tuiles que l'accueil montrait avant, telles quelles.
 *
 * Le nœud `#dashboard` borne les sélecteurs de `dashboard.css`, chargée par `DashboardUi`.
 */
class NetworkHomeUi {

	/**
	 * `$today` vient de `\dashboard\DashboardLib::getToday()`, `$todo` de `NetworkHomeLib::getTodo()`,
	 * `$figures` est le rendu des deux chiffres de la bande, `$follow` les tuiles de « À suivre » et
	 * `$below` la tuile des dernières inscriptions. Celle-ci est un tableau à quatre colonnes : dans
	 * une colonne de la grille, ses cellules se chevaucheraient, elle passe donc en pleine largeur sous
	 * la grille. `$courseCreate` est le droit de la route de création d'une formation.
	 */
	public function get(\structure\Structure $eStructure, array $today, array $todo, string $figures, array $follow, string $below, bool $manage, bool $courseCreate): string {

		$ui = new \dashboard\DashboardUi();

		$h = '<div id="dashboard">';

			$h .= '<div class="dashboard-head-type">';
				// Les deux chiffres à droite de la semaine, où la bande les portait à droite du titre.
				$h .= \dashboard\DashboardUi::getHeadDate($today, $figures);
				$h .= $this->getShortcuts($eStructure, $manage, $courseCreate);
			$h .= '</div>';

			// « Bilan » n'a rien sur un réseau : ses deux colonnes se partagent la largeur (`learning.css`).
			$h .= '<div class="dashboard-board dashboard-columns learning-home-columns">';
				$h .= $ui->getColumnsGrid($eStructure, [
					\dashboard\DashboardSetting::TODO => $this->getTodo($eStructure, $todo),
					\dashboard\DashboardSetting::FOLLOW => implode('', $follow),
					\dashboard\DashboardSetting::REVIEW => ''
				]);

				if($below !== '') {
					// L'écart des colonnes de la grille (`--space-xl`), au-dessus de la tuile comme entre deux tuiles.
					$h .= \main\DesignUi::getTiles($below, ['1'], 'mt-2');
				}
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'accueil d'un encadrant de formations qui n'est pas de l'équipe : la tête datée avec les deux
	 * chiffres de la bande, la prochaine date qu'il anime (`DateUpcomingUi::getSupervisedCard()`) à côté
	 * de `$dates`, la tuile des dates à venir de ses formations, qui mène à toutes ses dates, passées
	 * comprises, puis les questionnaires qu'il a à envoyer dans la file de l'équipe. `$others` porte les
	 * tuiles de l'adhérent, `$below` ses dernières inscriptions. `$supervision` vient de
	 * `NetworkHomeLib::getSupervision()`.
	 * Planche « formations-compta-accueil-encadrant » (piste C).
	 */
	public function getSupervision(\structure\Structure $eStructure, array $today, string $figures, array $supervision, string $dates, string $others, string $below): string {

		$ui = new \dashboard\DashboardUi();

		$card = $supervision['eDateNext']->notEmpty() ? new DateUpcomingUi()->getSupervisedCard($supervision['eDateNext']) : '';

		$h = '<div id="dashboard">';

			$h .= '<div class="dashboard-head-type">';
				$h .= \dashboard\DashboardUi::getHeadDate($today, $figures);
			$h .= '</div>';

			if($card !== '' and $dates !== '') {
				$h .= \main\DesignUi::getTiles(\main\DesignUi::getTiles($card.$dates, ['2', 'even'], 'util-tile-wide'), class: 'mt-2');
			} else if($card !== '') {
				$h .= \main\DesignUi::getTiles($card, ['2'], 'mt-2');
			} else if($dates !== '') {
				// La tuile des dates, seule, prend la largeur (`DateUpcomingUi::getDashboard()`, `$wide`).
				$h .= \main\DesignUi::getTiles($dates, ['1'], 'mt-2');
			} else {
				$tile = '<div class="util-tile util-tile-wide">';
					$tile .= $this->getTitle('mortarboard-fill', s("Formations"));
					$tile .= '<div class="util-empty"><p>'.s("Les formations que vous encadrez n'ont pas de date à venir.").'</p></div>';
					$tile .= \structure\StructureCommunityUi::getDashboardMore(DateUpcomingUi::url($eStructure), s("Toutes les dates"));
				$tile .= '</div>';

				$h .= \main\DesignUi::getTiles($tile, ['1'], 'mt-2');
			}

			// Les questionnaires à envoyer des seules dates qu'il a animées, sous le geste de l'équipe. Ils
			// viennent après la prochaine séance (piste C) : une date finie n'a plus sa place sur la carte.
			if($supervision['cDateSurvey']->notEmpty()) {
				$h .= \main\DesignUi::getTiles('<div class="util-tile util-tile-wide dashboard-queue is-stacked">'.$ui->getQueueGroup($this->getTitle('mortarboard-fill', s("À faire")), $this->getSurveyLines($supervision['cDateSurvey'])).'</div>', ['1'], 'mt-2');
			}

			if($others !== '') {
				$h .= '<div class="mt-2">'.$others.'</div>';
			}

			if($below !== '') {
				$h .= \main\DesignUi::getTiles($below, ['1'], 'mt-2');
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les raccourcis de la maquette, chacun à qui la route qu'il ouvre l'accepte : « Nouvelle
	 * formation » à qui peut créer une formation, « Inviter des membres » à l'administrateur.
	 */
	private function getShortcuts(\structure\Structure $eStructure, bool $manage, bool $courseCreate): string {

		$chip = fn(string $url, string $icon, string $label): string => \main\DesignUi::getChip('a', \Asset::icon($icon).' '.$label, states: ['link'], attributes: ['href' => $url]);

		$chips = '';

		if($courseCreate) {
			$chips .= $chip('/learning/course:create?community='.$eStructure['id'], 'plus-circle', s("Nouvelle formation"));
		}

		if($manage) {
			$chips .= $chip('/structure/invite:createMember?structure='.$eStructure['id'], 'person-plus-fill', s("Inviter des membres"));
		}

		$chips .= $chip(DateEnrollmentLastUi::url($eStructure), 'list-check', s("Inscriptions"));
		$chips .= $chip(DateUpcomingUi::url($eStructure), 'calendar3', s("Toutes les dates"));

		$h = '<div class="dashboard-head-shortcuts">';
			$h .= \main\DesignUi::getChips($chips, 'lg');
		$h .= '</div>';

		return $h;

	}

	/**
	 * La file de « À faire », sous les titres de la maquette, « Formations » puis « Membres ». Sans
	 * ligne, la tuile dit qu'il n'y a rien à faire.
	 */
	private function getTodo(\structure\Structure $eStructure, array $todo): string {

		$ui = new \dashboard\DashboardUi();

		$items = [];

		if($todo['requested'] !== NULL) {

			[$url, $label] = $this->getRequestedLink($eStructure, $todo['requested']);

			$items[] = $this->getLine(
				$todo['requested']['count'],
				p("demande d'inscription à confirmer", "demandes d'inscription à confirmer", $todo['requested']['count']),
				$this->getCourses($todo['requested']['cCourse']),
				$url,
				$label
			);

		}

		if($todo['waiting'] !== NULL) {
			$items[] = $this->getLine(
				$todo['waiting']['count'],
				p("personne en liste d'attente", "personnes en liste d'attente", $todo['waiting']['count']),
				$this->getCourses($todo['waiting']['cCourse']),
				$todo['waiting']['eDate']->notEmpty() ? DateEnrollmentUi::urlList($todo['waiting']['eDate']) : DateUpcomingUi::url($eStructure).'?state='.DateLib::STATE_WAITING,
				s("Voir les inscrits")
			);
		}

		if($todo['cCourseDraft']->notEmpty()) {

			$cCourseDraft = $todo['cCourseDraft'];
			$drafts = $cCourseDraft->count();

			if($drafts === 1) {
				$eCourse = $cCourseDraft->first();
				$why = s("{course}, le {date}", ['course' => encode($eCourse['name']), 'date' => \util\DateUi::textual($eCourse['firstStartAt'], \util\DateUi::DAY_MONTH)]);
				$url = '/learning/course:publish?id='.$eCourse['id'];
				$label = s("Publier");
			} else {
				$why = $this->getCourses($cCourseDraft);
				$url = '/groupe/'.$eStructure['id'].'/formations?state='.CourseLib::STATE_DRAFT;
				// La liste des brouillons les montre tous, datés ou non, quand la ligne ne compte que les datés.
				$label = s("Voir tous les brouillons");
			}

			$items[] = $this->getLine($drafts, p("brouillon avec une date", "brouillons avec une date", $drafts), $why, $url, $label);

		}

		if($todo['reviews'] !== NULL) {
			$items[] = $this->getLine(
				$todo['reviews']['count'],
				p("avis à lire", "avis à lire", $todo['reviews']['count']),
				$this->getCourses($todo['reviews']['cCourse']),
				ReviewUi::urlInbox($eStructure),
				s("Voir les avis")
			);
		}

		array_push($items, ...$this->getSurveyLines($todo['cDateSurvey']));
		array_push($items, ...$this->getClosingLines($eStructure, $todo['cDateAttendance'], $todo['cDateCertificate'], $todo['certificateGrouped']));

		$h = '';

		if($items !== []) {
			$h .= $ui->getQueueGroup($this->getTitle('mortarboard-fill', s("Formations")), $items);
		}

		if($todo['invites'] !== NULL) {
			$h .= $ui->getQueueGroup($this->getTitle('people-fill', s("Membres")), [$this->getInvites($eStructure, $todo['invites'])]);
		}

		if($h === '') {
			return '<div class="util-tile util-tile-wide">'.$this->getTitle('mortarboard-fill', s("Formations")).'<div class="util-empty"><p>'.s("Rien à faire aujourd'hui").'</p></div></div>';
		}

		return '<div class="util-tile util-tile-wide dashboard-queue is-stacked">'.$h.'</div>';

	}

	/**
	 * Une ligne par date dont le questionnaire attend son envoi, dans la tuile « À faire ». Le geste ouvre
	 * le panneau d'envoi, après lequel l'accueil se recharge sans la ligne.
	 */
	private function getSurveyLines(\Collection $cDate): array {

		$items = [];

		foreach($cDate as $eDate) {
			$items[] = $this->getLine(
				$eDate['confirmed'],
				p("stagiaire à qui envoyer le questionnaire", "stagiaires à qui envoyer le questionnaire", $eDate['confirmed']),
				$this->getDateCourse($eDate),
				'/learning/date:sendSurvey?id='.$eDate['id'],
				s("Envoyer le questionnaire")
			);
		}

		return $items;

	}

	/**
	 * Les dates VIVEA passées à clôturer (`NetworkHomeLib::getClosing()`) : une ligne par date à pointer,
	 * qui mène à sa page, puis une ligne par date qui attend ses certificats, dont le geste ouvre le
	 * panneau du mail de clôture, et qui nomme le dépôt du PDF de VIVEA tant qu'il manque, le premier
	 * envoi l'attendant (`Date::acceptClosingSend()`). Groupées (`$certificateGrouped`), une seule ligne
	 * les compte toutes et mène à leur liste. Elle les nomme date par date : deux dates d'une même
	 * formation font deux entrées, comme dans le compte.
	 */
	private function getClosingLines(\structure\Structure $eStructure, \Collection $cDateAttendance, \Collection $cDateCertificate, bool $certificateGrouped): array {

		$items = [];

		foreach($cDateAttendance as $eDate) {
			$items[] = $this->getLine(
				$eDate['confirmed'],
				p("présence à pointer", "présences à pointer", $eDate['confirmed']),
				$this->getDateCourse($eDate),
				DateEnrollmentUi::urlList($eDate),
				s("Pointer les présences")
			);
		}

		if($certificateGrouped) {

			$cCourse = new \Collection();

			foreach($cDateCertificate as $eDate) {
				$cCourse[] = $eDate['course'];
			}

			$items[] = $this->getLine(
				$cDateCertificate->count(),
				p("formation attend ses certificats VIVEA", "formations attendent leurs certificats VIVEA", $cDateCertificate->count()),
				$this->getCourses($cCourse),
				DateUpcomingUi::url($eStructure).'?state='.DateLib::STATE_CLOSING,
				s("Voir les dates")
			);

			return $items;

		}

		foreach($cDateCertificate as $eDate) {

			$why = s("{date}, {attended}", [
				'date' => $this->getDateCourse($eDate),
				'attended' => DateUpcomingUi::getAttended($eDate)
			]);

			$items[] = ($eDate['certificateHash'] === NULL) ?
				$this->getLine($eDate['attended'], p("stagiaire attend son certificat VIVEA", "stagiaires attendent leur certificat VIVEA", $eDate['attended']), $why, DateCertificateUi::urlPanel($eDate), s("Déposer le PDF de VIVEA")) :
				$this->getLine($eDate['attended'], p("stagiaire à qui envoyer les documents de fin", "stagiaires à qui envoyer les documents de fin", $eDate['attended']), $why, DateCertificateUi::urlPanel($eDate), s("Envoyer les documents"));

		}

		return $items;

	}

	/**
	 * La formation d'une date et tous ses jours, comme le panneau d'envoi les écrit : la ligne ne vient
	 * qu'au dernier.
	 */
	private function getDateCourse(Date $eDate): string {
		return s("{course}, {days}", ['course' => encode($eDate['course']['name']), 'days' => lcfirst(DateUi::getDays($eDate, withYear: FALSE))]);
	}

	/**
	 * La ligne des invitations : la plus ancienne se renvoie d'ici quand elle est seule et que
	 * `Invite::acceptResend()` l'accepte, sinon le geste ouvre l'invitation ou la liste des membres.
	 */
	private function getInvites(\structure\Structure $eStructure, array $invites): string {

		$eInvite = $invites['eInvite'];
		$sentAt = \util\DateUi::numeric($eInvite['createdAt'], \util\DateUi::DAY_MONTH);

		if($invites['count'] > 1) {
			$why = s("la plus ancienne envoyée le {value}", $sentAt);
			$button = '<a href="'.\structure\StructureUi::urlCommunityMembers($eStructure).'" class="btn btn-outline-secondary">'.s("Voir les invitations").'</a>';
		} else {

			$why = s("envoyée le {value}", $sentAt);

			$button = $invites['resend'] ?
				'<a data-ajax="/structure/invite:doResend" post-id="'.$eInvite['id'].'" class="btn btn-outline-secondary" data-waiter>'.s("Renvoyer l'invitation").'</a>' :
				'<a href="/structure/invite:show?id='.$eInvite['id'].'" class="btn btn-outline-secondary">'.s("Voir l'invitation").'</a>';

		}

		return new \dashboard\DashboardUi()->getQueueLine($invites['count'], p("invitation sans réponse", "invitations sans réponse", $invites['count']), $why, NULL).$button;

	}

	/**
	 * Le geste de la ligne des demandes, sa cible et son libellé ensemble, que le libellé dise où le bouton
	 * mène (`NetworkHomeLib::REQUESTED_*`). Les libellés nomment ce que la page montre, comme les autres
	 * lignes : « Voir les inscrits » est celui de la liste d'attente, qui mène à la même liste.
	 *
	 * @return array{0: string, 1: string} l'adresse, puis le libellé
	 */
	public function getRequestedLink(\structure\Structure $eStructure, array $requested): array {

		return match($requested['target']) {
			NetworkHomeLib::REQUESTED_DATE => [DateEnrollmentUi::urlList($requested['eDate']), s("Voir les inscrits")],
			NetworkHomeLib::REQUESTED_COURSE => [ProgressUi::urlTrack($requested['eCourse']), s("Voir le suivi")],
			NetworkHomeLib::REQUESTED_ENROLLMENTS => [DateEnrollmentLastUi::url($eStructure), s("Voir les inscriptions")],
			NetworkHomeLib::REQUESTED_DATES => [DateUpcomingUi::url($eStructure).'?state='.DateLib::STATE_REQUESTED, s("Voir les dates")]
		};

	}

	private function getLine(int $count, string $what, string $why, string $url, string $label): string {
		return new \dashboard\DashboardUi()->getQueueLine($count, $what, $why, NULL).'<a href="'.$url.'" class="btn btn-outline-secondary">'.$label.'</a>';
	}

	/** Le nom de la première formation, et combien d'autres la suivent. */
	private function getCourses(\Collection $cCourse): string {

		$name = encode($cCourse->first()['name']);
		$others = $cCourse->count() - 1;

		if($others === 0) {
			return $name;
		}

		return p("{course} et {value} autre formation", "{course} et {value} autres formations", $others, ['course' => $name]);

	}

	/** Le titre d'une suite de lignes, à la pastille neutre : un réseau n'a pas d'univers de structure. */
	private function getTitle(string $icon, string $title): string {
		return '<h3 class="util-tile-title"><span class="util-icon util-icon-sm util-icon-round util-icon-muted">'.\Asset::icon($icon).'</span>'.$title.'</h3>';
	}

}
?>
