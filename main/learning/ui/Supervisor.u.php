<?php
namespace learning;

/**
 * Les encadrants d'un réseau, d'un groupe de formation ou de l'équipe Ouvretaferme : leur liste,
 * où on les ajoute, les désactive et les supprime, et le panneau de leur fiche. Leurs champs
 * servent aussi au panneau d'une formation, qui crée la personne en même temps que sa ligne
 * (`StaffUi::create()`).
 */
class SupervisorUi {

	public function __construct() {
		\Asset::css('learning', 'learning.css');
	}

	public static function urlCommunity(\structure\Structure $eStructure): string {
		return '/groupe/'.$eStructure['id'].'/formations/encadrants';
	}

	public static function urlAdmin(): string {
		return '/learning/admin/encadrants';
	}

	public static function urlUpdate(Supervisor $eSupervisor): string {
		return '/learning/supervisor:update?id='.$eSupervisor['id'];
	}

	/**
	 * Le titre de la liste d'un groupe : le retour vers les formations, le compte, l'ajout à droite.
	 */
	public function getCommunityTitle(\structure\Structure $eStructure, \Collection $cSupervisor): string {

		return \main\DesignUi::getPageHeader(
			s("Encadrants").self::getCounter($cSupervisor),
			back: '/groupe/'.$eStructure['id'].'/formations',
			create: \main\DesignUi::getCreateButton('/learning/supervisor:create?community='.$eStructure['id'], s("Ajouter un encadrant")),
			backLabel: s("Formations")
		);

	}

	/**
	 * Le titre de la liste de l'équipe, sous les onglets de son administration, sur la forme des
	 * thématiques ses voisines (`ThemeUi::getList()`).
	 */
	public function getAdminTitle(\Collection $cSupervisor): string {

		$h = \main\DesignUi::getTitle('h3', s("Encadrants").self::getCounter($cSupervisor), '<div><a href="/learning/supervisor:create" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter un encadrant").'</a></div>');

		return $h;

	}

	protected static function getCounter(\Collection $cSupervisor): string {

		if($cSupervisor->empty()) {
			return '';
		}

		return ' '.\main\DesignUi::getCounter($cSupervisor->count());

	}

	/**
	 * Tous les encadrants dans une seule liste, désactivés compris : un réseau en a peu, ils ne se
	 * rangent pas en onglets. Chacun porte son nombre de formations (`SupervisorLib::fillCourses()`).
	 * `$withAccount` n'est vrai que pour un administrateur de Ouvretaferme : l'équipe d'un réseau
	 * n'apprend pas si l'adresse qu'elle a tapée appartient à un compte.
	 */
	public function getList(\Collection $cSupervisor, bool $withAccount): string {

		if($cSupervisor->empty()) {

			return \main\DesignUi::getBlockEmpty(s("Aucun encadrant"));

		}

		$h = '<div class="util-table util-table-hover learning-table-supervisors util-table-stack util-table-stack-line util-list-cards">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Encadrant").'</div>';
				$h .= '<div>'.self::p('email')->label.'</div>';
				$h .= '<div class="text-end">'.s("Formations").'</div>';
				$h .= '<div>'.s("Proposé").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cSupervisor as $eSupervisor) {
				$h .= $this->getRow($eSupervisor, $withAccount);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne, que le changement de statut redessine seule (`supervisor:doUpdateStatus`). Désactivée,
	 * elle se lit en gris atténué ; l'interrupteur et le crayon gardent leur couleur. Le rang entier
	 * ouvre la fiche, que porte le lien du crayon : l'interrupteur, en réponse, passe au-dessus.
	 */
	public function getRow(Supervisor $eSupervisor, bool $withAccount): string {

		$eSupervisor->expects(['courses']);

		$isActive = ($eSupervisor['status'] === Supervisor::ACTIVE);

		$h = '<div class="util-table-row util-table-row-open'.($isActive ? '' : ' color-muted').'" id="supervisor-row-'.$eSupervisor['id'].'">';

			$h .= '<div>';
				$h .= '<b>'.encode($eSupervisor['name']).'</b>';
				// L'état « Désactivé » se lit déjà sur l'interrupteur et sur la ligne grisée.
				if($eSupervisor['state'] !== Supervisor::STATE_INACTIVE) {
					$h .= ' '.self::getState($eSupervisor);
				}
				if($eSupervisor['contact']) {
					$h .= ' <span class="badge badge-info">'.s("Contact").'</span>';
				}
				if($eSupervisor['handicap']) {
					$h .= ' <span class="badge badge-info">'.self::p('handicap')->label.'</span>';
				}
				if($withAccount and $eSupervisor['user']->empty()) {
					$h .= ' <span class="badge badge-info badge-outline">'.s("Sans compte").'</span>';
				}
				if(StaffUi::getRoleShown($eSupervisor['role']) !== NULL) {
					$h .= '<div>'.encode($eSupervisor['role']).'</div>';
				}
				if($eSupervisor['description'] !== NULL) {
					$h .= '<p class="util-annotation hide-sm-down">'.encode($eSupervisor['description']).'</p>';
				}
			$h .= '</div>';

			$h .= '<div class="util-table-stack-line-value">'.(($eSupervisor['email'] === NULL) ? '' : self::getEmail($eSupervisor['email'])).'</div>';

			// Au téléphone le nombre se lit seul sur la ligne de l'adresse : son unité n'y a pas d'en-tête de colonne pour la dire.
			$h .= '<div class="text-end util-table-stack-line-value learning-supervisor-courses">';
				$h .= $eSupervisor['courses'];
				$h .= '<span class="hide-md-up"> '.p("formation", "formations", $eSupervisor['courses']).'</span>';
			$h .= '</div>';

			$h .= '<div class="util-table-stack-line-block util-table-stack-answer util-table-stack-answer-end learning-supervisor-status" data-label="'.s("Proposé sur les dates").'">';
				$h .= \util\TextUi::switch([
					'id' => 'supervisor-switch-'.$eSupervisor['id'],
					'data-ajax' => '/learning/supervisor:doUpdateStatus',
					'post-id' => $eSupervisor['id'],
					'post-status' => $isActive ? Supervisor::INACTIVE : Supervisor::ACTIVE
				], $isActive);
			$h .= '</div>';

			$h .= '<div class="text-end util-table-stack-action">';
				$h .= '<a href="'.self::urlUpdate($eSupervisor).'">'.\Asset::icon('pencil').'</a>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'état de la fiche dans son réseau (`SupervisorLib::fillStates()`), en une marque : ce qui manque à
	 * la personne pour lire les inscrits des formations qu'elle encadre. Rien quand rien n'attend.
	 */
	public static function getState(Supervisor $eSupervisor): string {

		$dot = fn(string $text) => '<span class="badge badge-neutral badge-dot">'.$text.'</span>';

		return match($eSupervisor['state']) {
			Supervisor::STATE_INACTIVE => '<span class="badge badge-neutral">'.s("Désactivé").'</span>',
			Supervisor::STATE_INVITED, Supervisor::STATE_NOT_JOINED => $dot(s("N'a pas encore rejoint")),
			Supervisor::STATE_OUTSIDE => $dot(s("Pas dans le réseau")),
			Supervisor::STATE_NO_ACCESS => $dot(s("Sans accès aux inscrits")),
			NULL => ''
		};

	}

	/**
	 * Une adresse dans une colonne étroite : elle passe à la ligne après l'arobase et avant un point,
	 * et non au milieu d'un mot, que la cellule ne coupe plus qu'en dernier recours.
	 */
	public static function getEmail(string $email): string {
		return str_replace(['@', '.'], ['@<wbr>', '<wbr>.'], encode($email));
	}

	public function create(Supervisor $eSupervisor): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/supervisor:doCreate');

			if($eSupervisor['community']->notEmpty()) {
				$h .= $form->hidden('community', $eSupervisor['community']);
			}

			$h .= $form->dynamicGroups($eSupervisor, ['name*', 'role', 'description', 'email', 'contact', 'handicap']);

			$h .= $form->group(
				content: $form->submit(s("Ajouter l'encadrant"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-supervisor',
			title: s("Ajouter un encadrant"),
			body: $h
		);

	}

	/**
	 * La fiche de la personne : ce qui se règle une fois et vaut dans toutes ses formations, puis les
	 * formations qu'elle encadre, où se règlent son rôle et le contact de chacune. Le statut n'y est
	 * pas : il se change depuis la liste. `$origin`, posé par la page entière seule, voyage par
	 * l'enregistrement et par la suppression.
	 */
	public function update(Supervisor $eSupervisor, \Collection $cStaff, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/supervisor:doUpdate');

			$h .= $form->hidden('id', $eSupervisor);

			if($origin !== '') {
				$h .= $form->hidden('origin', $origin);
			}

			$h .= $form->dynamicGroups($eSupervisor, ['name*', 'role', 'description', 'email', 'contact', 'handicap']);

			if($cStaff->notEmpty()) {

				$h .= $form->group(
					s("Formations"),
					implode('', $cStaff->makeArray(fn(Staff $eStaff) => '<div><a href="'.CourseUi::urlEdition($eStaff['course']).'">'.encode($eStaff['course']['name']).'</a></div>'))
				);

			}

			$h .= $form->group(
				content: $this->getActions($form->submit(s("Enregistrer")), $eSupervisor, $origin)
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-supervisor',
			title: s("Modifier un encadrant"),
			body: $h
		);

	}

	/**
	 * Un encadrant qui encadre encore une formation ne se supprime pas : le bouton reste, grisé, et ce qui le
	 * retient se dit dessous, pour qu'on sache où le retirer d'abord.
	 */
	public function getDelete(Supervisor $eSupervisor, string $origin = ''): string {

		$eSupervisor->expects(['courses']);

		if($eSupervisor['courses'] > 0) {
			return '<span class="btn btn-outline-primary disabled">'.s("Supprimer l'encadrant").'</span>';
		}

		return '<a data-ajax="/learning/supervisor:doDelete" post-id="'.$eSupervisor['id'].'"'.($origin === '' ? '' : ' post-origin="'.$origin.'"').' class="btn btn-outline-primary" data-confirm="'.s("Supprimer cet encadrant ?").'" data-waiter>'.s("Supprimer l'encadrant").'</a>';

	}

	/**
	 * Les boutons du panneau de l'encadrant : enregistrer, supprimer, et sous eux ce qui retient la suppression.
	 */
	protected function getActions(string $submit, Supervisor $eSupervisor, string $origin): string {

		$h = \main\DesignUi::getActionBar($submit, $this->getDelete($eSupervisor, $origin));

		if($eSupervisor['courses'] > 0) {
			$h .= '<div class="util-annotation text-end mt-1">'.p("Encadre {value} formation", "Encadre {value} formations", $eSupervisor['courses']).'</div>';
		}

		return $h;

	}

	/**
	 * Les textes qui nomment le groupe d'un encadrant, selon ce qu'il est : un réseau, un groupe de
	 * formation, que ce package appelle « le groupe », ou l'équipe Ouvretaferme quand il est vide.
	 * L'équipe n'a pas d'« adresse » : une formation de l'équipe sans contact n'a pas de ligne
	 * « Contact » (`StaffUi::getContact()`).
	 */
	public static function getCommunityTexts(\structure\Structure $eStructure): array {

		if($eStructure->empty()) {

			return [
				'contact' => s("Contact de l'équipe"),
				'contactInfo' => s("Les stagiaires des formations qui n'ont pas désigné le leur reçoivent son nom et son adresse e-mail dans les e-mails de leur inscription. L'équipe n'a qu'un contact."),
				'pick' => s("Encadrant de l'équipe"),
				'courseContactInfo' => s("Les stagiaires de cette formation reçoivent son nom et son adresse e-mail dans les e-mails de leur inscription, à la place du contact de l'équipe. Une formation n'a qu'un contact."),
			];

		}

		return match($eStructure['communityType']) {

			\structure\Structure::NETWORK => [
				'contact' => s("Contact du réseau"),
				'contactInfo' => s("Les stagiaires des formations qui n'ont pas désigné le leur reçoivent son nom et son adresse e-mail dans les e-mails de leur inscription. Un réseau n'a qu'un contact."),
				'address' => s("Adresse du réseau"),
				'pick' => s("Encadrant du réseau"),
				'courseContactInfo' => s("Les stagiaires de cette formation reçoivent son nom et son adresse e-mail dans les e-mails de leur inscription, à la place du contact du réseau. Une formation n'a qu'un contact."),
			],

			\structure\Structure::EDUCATION => [
				'contact' => s("Contact du groupe"),
				'contactInfo' => s("Les stagiaires des formations qui n'ont pas désigné le leur reçoivent son nom et son adresse e-mail dans les e-mails de leur inscription. Un groupe n'a qu'un contact."),
				'address' => s("Adresse du groupe"),
				'pick' => s("Encadrant du groupe"),
				'courseContactInfo' => s("Les stagiaires de cette formation reçoivent son nom et son adresse e-mail dans les e-mails de leur inscription, à la place du contact du groupe. Une formation n'a qu'un contact."),
			],

		};

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Supervisor::model()->describer($property, [
			'name' => s("Nom"),
			'role' => s("Rôle habituel"),
			'description' => s("Présentation"),
			'email' => s("Adresse e-mail"),
			'handicap' => s("Référent handicap"),
		]);

		// Ce qu'un réglage change se lit sous son libellé : sous le champ ne va qu'une consigne de saisie.
		switch($property) {

			case 'role' :
				$d->placeholder = s("Ex. : autrice, relectrice, formateur");
				$d->labelAfter = \util\FormUi::info(s("Proposé comme rôle quand la personne est ajoutée à une formation."));
				break;

			case 'description' :
				$d->field = 'textarea';
				break;

			case 'handicap' :
				$d->field = 'yesNo';
				$d->labelAfter = \util\FormUi::info(s("Vaut dans toutes les formations qu'il encadre."));
				break;

			case 'contact' :
				$d->field = 'yesNo';
				$d->label = fn(Supervisor $e) => self::getCommunityTexts($e['community'])['contact'];
				$d->labelAfter = fn(Supervisor $e) => \util\FormUi::info(self::getCommunityTexts($e['community'])['contactInfo']);
				break;

		}

		return $d;

	}

}
?>
