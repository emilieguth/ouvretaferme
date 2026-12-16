<?php
namespace learning;

/**
 * Les encadrants d'une formation : leur onglet dans l'éditeur, et leurs panneaux.
 */
class StaffUi {

	public function __construct() {
		\Asset::js('learning', 'learning.js');
	}

	public static function urlUpdate(Staff $eStaff): string {
		return '/learning/staff:update?id='.$eStaff['id'];
	}

	/**
	 * L'onglet « Encadrants » de l'éditeur (retour du 30/09, point 5, qui les sort de la
	 * roue), sur la forme des dates, sa voisine : titre, compteur et ajout à droite, puis un deck par
	 * encadrant, qui mène au panneau où l'on modifie et où l'on retire. Dans un réseau, chaque deck dit
	 * en un seul état ce qui manque à la personne pour lire ses inscrits, avec le geste qui le lève
	 * (`SupervisorLib::fillStates()`). La ligne « Contact », celle que reçoivent les stagiaires, ne
	 * vient sous les decks que lorsque ce contact n'en a pas.
	 */
	public function getEditionSection(Course $eCourse, \Collection $cStaff): string {

		$add = fn(string $class) => '<a href="/learning/staff:create?course='.$eCourse['id'].'" class="btn '.$class.'">'.\Asset::icon('plus-circle').' '.s("Ajouter un encadrant").'</a>';

		// Elle ouvre l'onglet Encadrants, sans marge haute (`CourseUi::getEditionTabs()`).
		$h = \main\DesignUi::getTitle('h3', s("Encadrants").($cStaff->empty() ? '' : ' '.\main\DesignUi::getCounter($cStaff->count())), $cStaff->notEmpty() ? '<div>'.$add('btn-outline-primary').'</div>' : '');

		if($cStaff->empty()) {
			$h .= \main\DesignUi::getBlockEmpty(s("Aucun encadrant"), buttons: $add('btn-primary'));
		}

		foreach($cStaff as $eStaff) {
			$h .= $this->getDeck($eCourse, $eStaff);
		}

		$eSupervisorContact = $eCourse['eSupervisorContact'];

		if($cStaff->contains(fn(Staff $eStaff) => $eStaff['supervisor']->is($eSupervisorContact)) === FALSE) {

			$contact = self::getContact($eCourse, $cStaff);

			if($contact !== '') {
				$h .= CourseUi::getFicheTable([s("Contact") => $contact]);
			}

		}

		return $h;

	}

	/**
	 * Le rôle d'une ligne dont on ne dit rien : celui que l'onglet lui donne déjà par son nom.
	 */
	public static function getRoleDefault(): string {
		return s("Encadrant");
	}

	/**
	 * Le rôle ne se lit que s'il dit autre chose qu'encadrant.
	 */
	public static function getRoleShown(?string $role): ?string {

		if(
			$role === NULL or
			in_array(mb_strtolower($role), [mb_strtolower(s("Encadrant")), mb_strtolower(s("Encadrante"))], TRUE)
		) {
			return NULL;
		}

		return $role;

	}

	/**
	 * Le geste qui lève l'état de la personne dans le réseau, depuis l'onglet ou le panneau : inviter
	 * ou renvoyer l'invitation, à qui écrit la formation ; donner l'accès aux inscrits, à
	 * l'administrateur du réseau seul, qui change les rôles.
	 */
	public static function getStateGesture(Staff $eStaff, string $class = 'btn btn-sm btn-outline-primary'): string {

		$eSupervisor = $eStaff['supervisor'];
		$invite = fn(string $label) => '<a data-ajax="/learning/staff:doInvite" post-id="'.$eStaff['id'].'" class="'.$class.'" data-waiter>'.$label.'</a>';

		return match($eSupervisor['state']) {
			Supervisor::STATE_INVITED => $invite(s("Renvoyer l'invitation")),
			Supervisor::STATE_OUTSIDE => ($eSupervisor['email'] === NULL) ? '' : $invite(s("Inviter au réseau")),
			Supervisor::STATE_NO_ACCESS => $eSupervisor['community']->canManage() ? '<a href="/structure/member:update?id='.$eSupervisor['eMember']['id'].'" class="'.$class.'">'.s("Donner l'accès").'</a>' : '',
			Supervisor::STATE_INACTIVE, Supervisor::STATE_NOT_JOINED, NULL => ''
		};

	}

	/**
	 * La valeur de la ligne « Contact » de l'onglet des encadrants : l'encadrant que la formation
	 * désigne, sinon le contact de son réseau, tous deux posés par la page (`eSupervisorContact`, par
	 * `SupervisorLib::getContactByCourse()`), sinon l'adresse légale du groupe auteur. Une formation de
	 * l'équipe sans contact n'a pas de ligne. L'onglet marque ce qui ne vient pas de la formation : la
	 * carte du contact désigné porte déjà « Contact », celui du réseau peut ne pas encadrer la
	 * formation et n'a alors pas de carte.
	 */
	public static function getContact(Course $eCourse, \Collection $cStaff): string {

		$eCourse->expects(['community', 'eSupervisorContact']);

		$eSupervisorContact = $eCourse['eSupervisorContact'];

		if($eSupervisorContact->notEmpty()) {

			$h = encode($eSupervisorContact['name']).', <a href="mailto:'.encode($eSupervisorContact['email']).'">'.encode($eSupervisorContact['email']).'</a>';

			if($cStaff->contains(fn(Staff $eStaff) => $eStaff['contact']) === FALSE) {
				$h .= ' <span class="badge badge-info">'.SupervisorUi::getCommunityTexts($eCourse['community'])['contact'].'</span>';
			}

			return $h;

		}

		if($eCourse['community']->empty()) {
			return '';
		}

		return '<a href="mailto:'.encode($eCourse['community']['legalEmail']).'">'.encode($eCourse['community']['legalEmail']).'</a> <span class="badge badge-info">'.SupervisorUi::getCommunityTexts($eCourse['community'])['address'].'</span>';

	}

	/**
	 * Le deck d'un encadrant : son rôle quand il diffère et son adresse, puis ce qu'il est dans la
	 * formation (le contact, le référent handicap), puis la date de l'invitation qui attend. L'état
	 * et son geste se posent à droite, hors du lien vers le panneau.
	 */
	protected function getDeck(Course $eCourse, Staff $eStaff): string {

		$eSupervisor = $eStaff['supervisor'];
		$role = self::getRoleShown($eStaff['role']);

		$lines = [
			implode(' · ', array_filter([
				($role === NULL) ? NULL : encode($role),
				($eSupervisor['email'] === NULL) ? s("Sans adresse e-mail") : encode($eSupervisor['email'])
			])),
			implode(' · ', array_filter([
				$eStaff['contact'] ? s("Contact de la formation") : NULL,
				$eSupervisor['handicap'] ? SupervisorUi::p('handicap')->label : NULL
			]))
		];

		if($eSupervisor['state'] === Supervisor::STATE_INVITED) {
			$lines[] = s("Invitation envoyée le {value}", \util\DateUi::numeric($eSupervisor['eInvite']['createdAt'], \util\DateUi::DATE));
		}

		$aside = trim(SupervisorUi::getState($eSupervisor).' '.self::getStateGesture($eStaff));

		$h = '<div class="util-deck util-deck-aside-below-xs-down mb-1">';
			$h .= \main\DesignUi::getDeckHeadVisual(
				'<div class="util-icon util-icon-round '.ThemeUi::getIconClass($eCourse['theme']).'">'.\Asset::icon('person').'</div>',
				encode($eSupervisor['name']),
				$lines,
				'pencil',
				$aside,
				more: ($eSupervisor['description'] === NULL) ? '' : '<p class="util-annotation">'.encode($eSupervisor['description']).'</p>',
				url: self::urlUpdate($eStaff),
				arrowUrl: self::urlUpdate($eStaff)
			);
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'ajout d'un encadrant, par deux chemins exclusifs : choisir une personne que le réseau connait
	 * déjà (`cSupervisor`, posé sur la ligne par la page : les personnes actives qui n'encadrent pas
	 * encore la formation), ou en saisir une nouvelle, qui nait dans le réseau de la formation. Le
	 * premier propose aussi les membres du réseau qui n'ont pas encore de fiche (`cSupervisorMember`,
	 * `SupervisorLib::getMembersForCourse()`), groupés par le nom de leur rôle. Quand il n'y a
	 * personne à choisir, le panneau ne porte que le second, sans onglets.
	 *
	 * Chaque chemin a son champ `source`, que l'action lit : `Lime.Tab` désactive le `fieldset` du
	 * chemin non retenu, un seul des deux est donc posté. Le rôle dans la formation et le contact se
	 * règlent ensuite, sur la ligne (`update()`) ; la présentation et la marque « Référent handicap »,
	 * sur la fiche de la personne. Dans un réseau, une adresse saisie invite la personne au réseau dans
	 * la foulée, et le bouton le dit (`LearningStaff.changeEmail()`).
	 */
	public function create(Staff $eStaff, Supervisor $eSupervisor): \Panel {

		$eStaff->expects(['cSupervisor', 'cSupervisorMember']);

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/staff:doCreate');

			$h .= $form->hidden('course', $eStaff['course']);

			if(
				$eStaff['cSupervisor']->empty() and
				$eStaff['cSupervisorMember']->empty()
			) {

				$h .= $this->getCreateNew($form, $eStaff, $eSupervisor);

			} else {

				$h .= '<div class="tabs tabs-h tabs-exclusive">';
					$h .= '<div class="tabs-item tabs-form">';
						$h .= \main\DesignUi::getTabItem('pick', SupervisorUi::getCommunityTexts($eStaff['course']['community'])['pick'], TRUE, onSelect: 'LearningStaff.changeEmail(this)');
						$h .= \main\DesignUi::getTabItem('new', s("Nouvel encadrant"), onSelect: 'LearningStaff.changeEmail(this)');
					$h .= '</div>';
					$h .= '<div class="tab-panel selected" data-tab="pick">';
						$h .= '<fieldset>';
							$h .= $form->hidden('source', 'pick');
							$h .= $form->dynamicGroups($eStaff, ['supervisor*']);
						$h .= '</fieldset>';
					$h .= '</div>';
					$h .= '<div class="tab-panel" data-tab="new">';
						$h .= '<fieldset disabled>';
							$h .= $this->getCreateNew($form, $eStaff, $eSupervisor);
						$h .= '</fieldset>';
					$h .= '</div>';
				$h .= '</div>';

			}

			$h .= $form->group(
				content: $form->submit(s("Ajouter l'encadrant"), [
					'data-add' => s("Ajouter l'encadrant"),
					'data-invite' => s("Ajouter et inviter au réseau")
				])
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-staff',
			title: s("Ajouter un encadrant"),
			body: $h
		);

	}

	protected function getCreateNew(\util\FormUi $form, Staff $eStaff, Supervisor $eSupervisor): string {

		$h = $form->hidden('source', 'new');
		$h .= $form->dynamicGroups($eSupervisor, ['name*']);
		$h .= $form->dynamicGroups($eSupervisor, ['email'], ['email' => function(\PropertyDescriber $d) use($eStaff) {

			if(
				$eStaff['course']['community']->notEmpty() and
				$eStaff['course']['community']->isNetwork()
			) {
				$d->attributes['oninput'] = 'LearningStaff.changeEmail(this)';
			}

		}]);

		return $h;

	}

	/**
	 * Ce qu'une formation règle d'un encadrant : le rôle qu'il y tient, et s'il en est le contact.
	 * Son nom, son adresse, sa présentation et la marque « Référent handicap » sont ceux de la
	 * personne, les mêmes dans toutes ses formations : ils se corrigent sur sa fiche, que « Modifier la
	 * fiche » ouvre. `$origin`, posé par la page entière seule, voyage par l'enregistrement et par le
	 * retrait.
	 */
	public function update(Staff $eStaff, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/learning/staff:doUpdate');

			$h .= $form->hidden('id', $eStaff);

			if($origin !== '') {
				$h .= $form->hidden('origin', $origin);
			}

			$supervisor = '<b>'.encode($eStaff['supervisor']['name']).'</b>';

			if($eStaff['supervisor']->assertUpdate()) {
				$supervisor .= '<a href="'.SupervisorUi::urlUpdate($eStaff['supervisor']).'" class="btn btn-sm btn-outline-primary ml-1">'.s("Modifier la fiche").'</a>';
			}

			$h .= $form->group(self::p('supervisor')->label, $supervisor);

			if($eStaff['course']->isNetwork()) {
				$h .= $form->group(s("Réseau"), $this->getNetwork($eStaff));
			}

			// Le champ ne montre le rôle que s'il dit autre chose qu'encadrant, que porte le placeholder.
			$h .= $form->dynamicGroups($eStaff, ['role', 'contact'], ['role' => function(\PropertyDescriber $d) {
				$d->default = fn(Staff $e) => self::getRoleShown($e['role']);
			}]);

			$h .= $form->group(
				content: '<div class="flex-buttons">'.$form->submit(s("Enregistrer")).'<a data-ajax="/learning/staff:doDelete" post-id="'.$eStaff['id'].'"'.($origin === '' ? '' : ' post-origin="'.$origin.'"').' class="btn btn-outline-primary" data-confirm="'.s("Retirer cet encadrant de la formation ?").'" data-waiter>'.s("Retirer de la formation").'</a></div>'
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-staff',
			title: s("Modifier un encadrant"),
			body: $h
		);

	}

	/**
	 * La ligne Réseau du panneau : l'état de la personne et son geste, la date de l'invitation qui
	 * attend, ou « Membre du réseau ». Sans adresse, la personne ne s'invite pas : le geste mène à sa
	 * fiche. Une personne qui a quitté le réseau n'y revient que par son administrateur, et
	 * retrouve alors toutes les formations où sa fiche est restée (`former`, posé par la page).
	 */
	protected function getNetwork(Staff $eStaff): string {

		$eSupervisor = $eStaff['supervisor'];
		$button = 'btn btn-sm btn-outline-primary ml-1';

		if($eSupervisor['state'] === NULL) {
			return s("Membre du réseau");
		}

		$h = SupervisorUi::getState($eSupervisor);

		if($eSupervisor['state'] === Supervisor::STATE_INVITED) {
			$h .= ' '.s("Invitation envoyée le {value}", \util\DateUi::numeric($eSupervisor['eInvite']['createdAt'], \util\DateUi::DATE));
		}

		if(
			$eSupervisor['state'] === Supervisor::STATE_OUTSIDE and
			$eSupervisor['email'] === NULL
		) {
			$h .= $eSupervisor->assertUpdate() ? '<a href="'.SupervisorUi::urlUpdate($eSupervisor).'" class="'.$button.'">'.s("Ajouter son adresse e-mail").'</a>' : '';
		} else {
			$h .= self::getStateGesture($eStaff, $button);
		}

		if($eSupervisor['former']) {
			$h .= \util\FormUi::info(s("Cette personne a quitté le réseau. L'inviter de nouveau lui rend toutes les formations qu'elle encadrait, et leurs inscrits."));
		}

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Staff::model()->describer($property, [
			'supervisor' => s("Encadrant"),
			'role' => s("Rôle affiché"),
			'contact' => s("Contact de la formation"),
		]);

		switch($property) {

			// Les personnes à proposer sont posées sur la ligne par la page (`cSupervisor`).
			case 'supervisor' :
				// Un membre sans fiche se poste `user-<compte>` : sa fiche n'existe pas encore, et
				// `doCreate` la crée depuis le compte relu dans la liste du serveur. Les membres
				// groupent la liste par le nom de leur rôle, les fiches viennent en tête.
				$d->field = function(\util\FormUi $form, Staff $e) {

					$e->expects(['supervisor', 'cSupervisor', 'cSupervisorMember', 'eUserOnline']);

					// La personne en ligne se reconnait dans la liste : elle s'y ajoute souvent elle-même.
					$option = fn(Supervisor $eSupervisor, string $value) => [
						'value' => $value,
						'label' => ($eSupervisor['user']->notEmpty() and $eSupervisor['user']->is($e['eUserOnline'])) ? s("{value} (vous)", $eSupervisor['name']) : $eSupervisor['name'],
						'attributes' => []
					];

					$values = $e['cSupervisor']->makeArray(fn(Supervisor $eSupervisor) => $option($eSupervisor, (string)$eSupervisor['id']));

					$attributes = [];

					if($e['cSupervisorMember']->notEmpty()) {

						$groups = [];

						if($values !== []) {
							$groups[] = ['label' => s("Encadrants du réseau"), 'values' => $values];
						}

						foreach($e['cSupervisorMember'] as $user => $eSupervisorMember) {
							$groups[$eSupervisorMember['role']] ??= ['label' => $eSupervisorMember['role'], 'values' => []];
							$groups[$eSupervisorMember['role']]['values'][] = $option($eSupervisorMember, 'user-'.$user);
						}

						$values = array_values($groups);
						$attributes['group'] = TRUE;

					}

					return $form->select(
						'supervisor',
						$values,
						$e['supervisor'],
						attributes: $attributes
					);

				};
				break;

			case 'role' :
				$d->placeholder = self::getRoleDefault();
				break;

			// Ce que la désignation change se lit sous le libellé : sous le champ ne va qu'une consigne
			// de saisie (retours du 01/10, points 20 et 21, qui passent aussi les cases en
			// oui / non).
			case 'contact' :
				$d->field = 'yesNo';
				$d->labelAfter = fn(Staff $e) => \util\FormUi::info(SupervisorUi::getCommunityTexts($e['course']['community'])['courseContactInfo']);
				break;

		}

		return $d;

	}

}
?>
