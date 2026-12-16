<?php
namespace network;

/**
 * L'annuaire d'un réseau et la fiche d'une personne qu'il suit, vus par son équipe. Les membres y sont lus sur leur
 * adhésion, que leur fiche (`/structure/member:show`) porte ; les autres personnes sur la fiche que le réseau tient.
 */
class PersonUi {

	public function __construct() {

		\Asset::js('network', 'network.js');

	}

	public static function url(Person $e): string {

		$e->expects(['community']);

		return '/groupe/'.$e['community']['id'].'/personne/'.$e['id'];

	}

	public static function urlList(\structure\Structure $eStructure, string $status = Person::ACTIVE): string {

		return \structure\StructureUi::urlCommunityMembers($eStructure).($status === Person::INACTIVE ? '?status='.Person::INACTIVE : '');

	}

	public static function urlInvite(Person $e): string {

		return '/structure/invite:createMember?structure='.$e['community']['id'].'&person='.$e['id'];

	}

	/**
	 * Le nom d'une fiche, ou son adresse quand elle n'en a pas : une fiche porte l'un ou l'autre (`Person::empty`).
	 */
	public static function getName(Person $e): string {

		$name = trim($e['firstName'].' '.$e['lastName']);

		return ($name !== '') ? $name : (string)$e['email'];

	}

	/**
	 * Le nom à afficher d'une fiche dont l'adhésion est posée (`PersonLib::fillMember()`), échappé : celui du compte
	 * pour un membre, que `\user\User::getName()` échappe déjà, celui de la fiche sinon. Nu, pour une phrase, dont
	 * l'élision lit la première lettre (`\entry\IntentionUi::of()`).
	 */
	public static function getNameEncoded(Person $e): string {

		return $e['member']->notEmpty() ? $e['member']['user']->getName() : encode(self::getName($e));

	}

	/**
	 * Le même nom, suivi du logo pour un membre, là où il se lit seul. Le logo se lit sur l'adhésion et jamais sur le
	 * compte de la fiche : il ne dit pas qu'une adresse saisie a un compte.
	 */
	public static function getNameWithLogo(Person $e): string {

		return $e['member']->notEmpty() ? \main\DesignUi::getOtfName(self::getNameEncoded($e)) : self::getNameEncoded($e);

	}

	/**
	 * L'ajout d'une personne : l'équipe qui administre le réseau l'invite ou tient seulement sa fiche, un conseiller,
	 * qui n'invite pas (`Invite::canWrite()`), n'a que la fiche. Forme de `\structure\HeaderUi::getTeamAdd()`, en
	 * contour comme le bouton d'invitation qu'il remplace.
	 */
	public static function getCreate(\structure\Structure $eStructure): string {

		$label = \Asset::icon('person-plus-fill').' '.s("Ajouter une personne");
		$urlCreate = '/network/person:create?community='.$eStructure['id'];

		if($eStructure->canManage() === FALSE) {
			return '<a href="'.$urlCreate.'" class="btn btn-outline-primary">'.$label.'</a>';
		}

		$h = '<a class="btn btn-outline-primary dropdown-toggle" data-dropdown="bottom-end">'.$label.'</a>';

		$h .= '<div class="dropdown-list">';

			$h .= '<a href="/structure/invite:createMember?structure='.$eStructure['id'].'" class="dropdown-item">';
				$h .= '<div class="util-item-label">'.s("Envoyer une invitation par e-mail à rejoindre le réseau").'</div>';
				$h .= '<div class="util-item-more">'.s("La personne crée son compte sur Ouvretaferme ou se connecte, puis devient membre du réseau.").'</div>';
			$h .= '</a>';

			$h .= '<a href="'.$urlCreate.'" class="dropdown-item">';
				$h .= '<div class="util-item-label">'.s("Ajouter une personne sans l'inviter").'</div>';
				$h .= '<div class="util-item-more">'.s("Vous tenez sa fiche pour le réseau. Elle n'accède pas au réseau sur Ouvretaferme.").'</div>';
			$h .= '</a>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les personnes du réseau et celles qui l'ont quitté, forme de `\amap\CustomerUi::getFilters()`, ou la chaine vide
	 * tant que personne n'est parti. Il se pose sur la ligne du titre de l'annuaire (`getDirectory()`).
	 */
	protected function getFilters(\structure\Structure $eStructure, array $counts, string $status): string {

		if($counts[Person::INACTIVE] === 0) {
			return '';
		}

		$h = '';

		foreach([Person::ACTIVE => s("Dans le réseau"), Person::INACTIVE => s("Anciens")] as $key => $label) {
			$h .= \main\DesignUi::getFilterOption($label, ['href' => self::urlList($eStructure, $key)], $status === $key, (string)$counts[$key]);
		}

		return \main\DesignUi::getFilterOptions($h);

	}

	/**
	 * L'annuaire de l'équipe : une table par nom puis prénom, où les membres, lus sur leur adhésion et marqués du logo,
	 * côtoient les personnes que le réseau suit sans qu'elles le soient, « Invitation envoyée » quand une invitation
	 * les attend. Les colonnes et la forme au téléphone sont celles de
	 * `\structure\StructureCommunityUi::getMembersManage()`, dont les invitations restent à qui administre. Parmi les
	 * anciens, il n'y a que des fiches.
	 *
	 * Les fermes d'un membre sont celles de sa fiche (`ePerson`), comme pour une personne sans adhésion.
	 */
	public function getDirectory(\structure\Structure $eStructure, \Collection $ccMember, \Collection $cPerson, \Collection $cInvite, \Collection $cInviteFinished, \Collection $cSection, \structure\Section $eSection, array $counts, string $status): string {

		$class = \structure\StructureUi::getClass($eStructure);
		$hasSection = $cSection->notEmpty();
		$canManage = $eStructure->canManage();

		// Un sous-groupe ne range que des membres : les anciens n'y ont pas de place.
		$filters = $eSection->empty() ? $this->getFilters($eStructure, $counts, $status) : '';

		$entries = [];

		if($status === Person::ACTIVE) {

			foreach($ccMember as $cMember) {
				foreach($cMember as $eMember) {
					$entries[] = [Person::getMemberSortKey($eMember), $eMember];
				}
			}

		}

		foreach($cPerson as $ePerson) {
			$entries[] = [$ePerson->getSortKey(), $ePerson];
		}

		usort($entries, fn($entry1, $entry2) => strcmp($entry1[0], $entry2[0]));

		$h = '<div class="community-members-manage">';

		if($cInvite->notEmpty()) {
			$h .= '<div class="community-members-manage-invites">';
				$h .= '<h3>'.s("Les invitations en cours").'</h3>';
				$h .= new \structure\InviteUi()->getManage($cInvite, $hasSection ? $class::getText($eStructure, 'section') : NULL);
			$h .= '</div>';
		}

		$h .= '<div class="community-members-manage-members">';

		if(
			$cInvite->notEmpty() or
			$cInviteFinished->notEmpty() or
			$filters !== ''
		) {
			$h .= \main\DesignUi::getTitle('h3', match($status) {
				Person::ACTIVE => s("Les personnes du réseau"),
				Person::INACTIVE => s("Les anciens du réseau")
			}, $filters);
		}

		// Seule la liste des anciens peut être vide : l'équipe qui lit l'annuaire en est membre, et s'y lit.
		if($entries === []) {

			$h .= '<div class="util-empty">'.s("Aucune personne n'a quitté le réseau.").'</div>';

		} else {

			$h .= '<table class="tr-even util-table-stack util-list-cards community-stack-table">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th colspan="2">'.s("Nom").'</th>';
						$h .= '<th>'.s("Ferme").'</th>';
						if($hasSection) {
							$h .= '<th>'.$class::getText($eStructure, 'section').'</th>';
						}
						$h .= '<th>'.s("Ajouté").'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($entries as [, $e]) {

						$h .= ($e instanceof \structure\Member)
							? $this->getDirectoryMember($eStructure, $e, $cSection, $canManage)
							: $this->getDirectoryPerson($e, $hasSection);

					}

				$h .= '</tbody>';

			$h .= '</table>';

		}

		$h .= '</div>';

		if($cInviteFinished->notEmpty()) {
			$h .= '<h3 class="mt-2">'.s("Les invitations terminées").'</h3>';
			$h .= new \structure\InviteUi()->getManage($cInviteFinished, $hasSection ? $class::getText($eStructure, 'section') : NULL);
		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un membre, sa fiche ouverte par son adhésion. Son rôle, que la liste d'aujourd'hui donnait en titre de groupe, passe
	 * sous son nom, à toutes les largeurs : la liste ne se range pas par rôle, et sans lui il faudrait ouvrir chaque fiche.
	 */
	protected function getDirectoryMember(\structure\Structure $eStructure, \structure\Member $eMember, \Collection $cSection, bool $canManage): string {

		$url = '/structure/member:show?id='.$eMember['id'];

		$h = '<tr class="util-table-stack-lead">';

			$h .= '<td class="td-min-content">';
				$h .= \user\UserUi::getVignette($eMember['user'], '2rem');
			$h .= '</td>';

			$h .= '<td class="util-list-subject">';
				$h .= '<a href="'.$url.'" class="util-button">'.\main\DesignUi::getOtfName($eMember['user']->getName()).'</a>';
				$h .= '<div class="util-annotation">'.encode($eMember['role']['name']).'</div>';
			$h .= '</td>';

			$h .= $this->getDirectoryProducers($eStructure, $eMember['ePerson']->empty() ? new \Collection() : $eMember['ePerson']['cProducer'], $cSection->notEmpty());

			if($cSection->notEmpty()) {

				$cSectionMember = $eMember['cSection'];

				$h .= '<td'.($cSectionMember->empty() ? ' class="hide-sm-down"' : '').'>';

					if($cSectionMember->empty()) {
						$h .= \util\TextUi::none();
					} else {
						foreach($cSectionMember as $eSection) {
							$h .= '<span class="badge badge-outline">'.encode($eSection['name']).'</span> ';
						}
					}

				$h .= '</td>';

			}

			$h .= '<td class="hide-sm-down">';
				$h .= '<span class="util-annotation">'.\util\DateUi::numeric($eMember['createdAt'], \util\DateUi::DATE).'</span>';
			$h .= '</td>';

			// Le chevron n'a pas de jumeau au bureau : le nom y ouvre la fiche sans couvrir le rang, qui garde ses liens
			// et sa roue, et le CSS ne peut pas faire du lien du nom celui qui couvre le rang au téléphone.
			$h .= '<td class="td-min-content hide-md-up util-table-stack-action">';
				$h .= '<a href="'.$url.'" class="util-link-cover">'.\Asset::icon('chevron-right').'</a>';
			$h .= '</td>';

			$h .= '<td class="text-end hide-sm-down">';
				if($canManage) {
					$h .= \structure\StructureCommunityUi::getMembersManageActions($eStructure, $eMember, $cSection);
				}
			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Une personne sans adhésion. La cellule de la vignette reste, vide, pour garder les colonnes du bureau ; au
	 * téléphone, sans vignette, le nom commence au bord de la carte.
	 */
	protected function getDirectoryPerson(Person $ePerson, bool $hasSection): string {

		$url = self::url($ePerson);

		$h = '<tr>';

			$h .= '<td class="td-min-content"></td>';

			$h .= '<td class="util-list-subject">';
				$h .= '<a href="'.$url.'" class="util-button">'.encode(self::getName($ePerson)).'</a>';
				if(
					$ePerson['status'] === Person::ACTIVE and
					$ePerson['invited']
				) {
					$h .= ' '.self::getInvited();
				}
			$h .= '</td>';

			$h .= $this->getDirectoryProducers($ePerson['community'], $ePerson['cProducer'], $hasSection);

			if($hasSection) {
				$h .= '<td class="hide-sm-down">'.\util\TextUi::none().'</td>';
			}

			$h .= '<td class="hide-sm-down">';
				$h .= '<span class="util-annotation">'.\util\DateUi::numeric($ePerson['createdAt'], \util\DateUi::DATE).'</span>';
			$h .= '</td>';

			// Le chevron n'a pas de jumeau au bureau : le nom y ouvre la fiche sans couvrir le rang, qui garde ses liens
			// et sa roue, et le CSS ne peut pas faire du lien du nom celui qui couvre le rang au téléphone.
			$h .= '<td class="td-min-content hide-md-up util-table-stack-action">';
				$h .= '<a href="'.$url.'" class="util-link-cover">'.\Asset::icon('chevron-right').'</a>';
			$h .= '</td>';

			$h .= '<td class="text-end hide-sm-down">';
				$h .= $this->getGear($ePerson);
			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Les fermes d'une fiche, membre ou non, dans la cellule « Ferme » de l'annuaire.
	 */
	protected function getDirectoryProducers(\structure\Structure $eStructure, \Collection $cProducer, bool $hasSection): string {

		$h = '<td class="'.($hasSection ? '' : 'community-stack-full').($cProducer->empty() ? ' hide-sm-down' : '').'">';

			if($cProducer->empty()) {
				$h .= \util\TextUi::none();
			}

			foreach($cProducer as $eProducer) {
				$h .= '<div>'.ProducerUi::getLink($eProducer, $eStructure).'</div>';
			}

		$h .= '</td>';

		return $h;

	}

	/**
	 * La marque d'une personne qu'une invitation attend, que la roue n'invite plus tant qu'elle court : une seconde ne
	 * la remplacerait pas (`Invite::email.duplicate`). Diluée et sans geste, en forme de bouton comme les marques de la
	 * colonne. Sous 768 px, la liste ne la montre pas, la fiche la garde.
	 */
	protected static function getInvited(): string {

		return '<span class="btn btn-badge btn-sm btn-readonly badge badge-info hide-sm-down">'.s("Invitation envoyée").'</span>';

	}

	/**
	 * Les gestes d'une fiche, dans la roue de la liste et en barre sur sa page : la corriger et la retirer tant qu'elle
	 * est dans le réseau, pour toute l'équipe, inviter la personne tant qu'elle n'est pas membre, pour qui administre.
	 *
	 * @return array<string, string> les gestes rendus par `$render(label, attributs)`
	 */
	protected function getGestures(Person $ePerson, \Closure $render): array {

		$gestures = [];

		if($ePerson->acceptWrite()) {
			$gestures['update'] = $render(s("Modifier"), 'href="/network/person:update?id='.$ePerson['id'].'"');
		}

		if(
			$ePerson['community']->canManage() and
			$ePerson['invited'] === FALSE and
			$ePerson->acceptInvite()
		) {
			$gestures['invite'] = $render(s("Inviter à rejoindre le réseau"), 'href="'.self::urlInvite($ePerson).'"');
		}

		if($ePerson->acceptUpdateStatus()) {
			$gestures['retire'] = $render(s("Retirer du réseau"), 'data-ajax="/network/person:doUpdateStatus" post-id="'.$ePerson['id'].'" post-status="'.Person::INACTIVE.'" data-confirm="'.encode(self::getRetireConfirm($ePerson)).'"');
		}

		return $gestures;

	}

	public static function getRetireConfirm(Person $ePerson): string {

		return s("{name} passera parmi les anciens. Sa fiche est gardée, rien n'est supprimé.", ['name' => self::getName($ePerson)]);

	}

	protected function getGear(Person $ePerson): string {

		$gestures = $this->getGestures($ePerson, fn(string $label, string $attributes) => '<a '.$attributes.' class="dropdown-item">'.$label.'</a>');

		if($gestures === []) {
			return '';
		}

		if(isset($gestures['retire']) and count($gestures) > 1) {
			$gestures['retire'] = '<div class="dropdown-divider"></div>'.$gestures['retire'];
		}

		return \main\DesignUi::getGear(implode('', $gestures), encode(self::getName($ePerson)));

	}

	/**
	 * La tête de la fiche, sœur de `\structure\MemberUi::getUserTitle()` : retour vers l'annuaire, la marque de la
	 * personne, ses gestes en barre.
	 */
	public function getTitle(Person $ePerson, int $level = 1): string {

		if($ePerson['status'] === Person::INACTIVE) {
			$state = '<span class="badge badge-neutral">'.s("parmi les anciens").'</span>';
		} else if($ePerson['invited']) {
			$state = '<span class="badge badge-outline badge-info">'.s("Invitation envoyée").'</span>';
		} else {
			$state = '';
		}

		$gestures = $this->getGestures($ePerson, fn(string $label, string $attributes) => '<a '.$attributes.' class="btn btn-outline-secondary">'.$label.'</a>');

		return \main\DesignUi::getPageHeader(
			encode(self::getName($ePerson)),
			state: $state,
			back: self::urlList($ePerson['community'], $ePerson['status']),
			tools: implode(' ', $gestures),
			backLabel: s("Membres"),
			level: $level
		);

	}

	/**
	 * La rangée des fermes d'une fiche, avec son geste « Ajouter une ferme ». La fiche d'un membre la reprend
	 * (`\structure\MemberUi::getUser()`) : ses fermes sont celles de sa fiche de personne.
	 */
	public static function getProducersItem(Person $ePerson): string {

		$producers = '<div>';
			foreach($ePerson['cProducer'] as $eProducer) {
				$producers .= '<div>'.ProducerUi::getLink($eProducer, $ePerson['community']).'</div>';
			}
		$producers .= '</div>';

		$action = $ePerson->acceptWrite()
			? '<a href="/network/producerPerson:create?person='.$ePerson['id'].'" class="btn btn-sm btn-outline-primary">'.s("Ajouter une ferme").'</a>'
			: '';

		return \main\DesignUi::getRecordItem(
			($ePerson['cProducer']->count() > 1) ? s("Fermes") : s("Ferme"),
			$ePerson['cProducer']->empty() ? \util\TextUi::none() : $producers,
			$action
		);

	}

	/**
	 * La fiche en rangées, forme de la fiche d'un adhérent d'AMAP (`\amap\CustomerUi::getOne()`).
	 */
	public function getOne(Person $ePerson): string {

		$name = encode(self::getName($ePerson));

		$h = '';

		if($ePerson['status'] === Person::INACTIVE) {
			$h .= \main\DesignUi::getCallout('info', s("{name} n'apparait plus parmi les personnes du réseau. Sa fiche est gardée, et revient si vous ajoutez ou invitez de nouveau cette personne.", ['name' => $name]));
		} else if($ePerson['email'] === NULL) {
			$h .= \main\DesignUi::getCallout('todo', '<p>'.s("<b>Pas d'adresse e-mail.</b> Sans elle, {name} ne peut pas être invité à rejoindre le réseau.", ['name' => $name]).'</p>');
		}

		$items = '';

		if($ePerson['email'] !== NULL) {
			$items .= \main\DesignUi::getRecordItem(s("Adresse e-mail"), '<span class="text-break">'.encode($ePerson['email']).'</span>');
		}

		$items .= self::getProducersItem($ePerson);

		$created = \util\DateUi::numeric($ePerson['createdAt'], \util\DateUi::DATE);

		if($ePerson['createdBy']->notEmpty()) {
			$created .= '<div class="util-annotation">'.s("par {name}", ['name' => $ePerson['createdBy']->getName()]).'</div>';
		}

		$items .= \main\DesignUi::getRecordItem(s("Fiche créée le"), $created);

		$h .= \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', class: 'mb-2');

		return $h;

	}

	/**
	 * « Ajouter une personne sans l'inviter ». Aucun champ n'est requis : une fiche porte un nom ou une adresse
	 * (`Person::empty`). Le champ « Ferme » propose les fermes actives du réseau et finit par « Créer une ferme »,
	 * qui ouvre « Nouvelle ferme » sous le champ plutôt qu'un panneau sur celui-ci (`network.js`).
	 */
	public function create(Person $ePerson): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/network/person:doCreate', ['id' => 'network-person-create', 'autocomplete' => 'off']);

			$h .= $form->hidden('community', $ePerson['community']);

			$h .= $form->dynamicGroups($ePerson, ['firstName', 'lastName', 'email', 'producer']);
			$h .= $this->getProducerNewField($form);

			$h .= $form->group(
				content: $form->submit(s("Ajouter"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-network-person-create',
			title: s("Ajouter une personne"),
			body: $h
		);

	}

	// Désactivé tant que « Créer une ferme » n'est pas choisi dans le champ « Ferme » : un fieldset désactivé ne poste
	// rien (`network.js`). Le nom part dans `producerName`, que la ferme neuve reçoit (`Person::properties()`), et son
	// refus tombe sous le champ par le wrapper `name`, qu'aucune propriété de la fiche ne porte.
	protected function getProducerNewField(\util\FormUi $form): string {

		$h = $form->group(
			s("Nom de la ferme").\util\FormUi::asterisk(),
			$form->text('producerName'),
			['data-wrapper' => 'name']
		);

		return $form->rubricFieldset(s("Nouvelle ferme"), $h, attributes: ['class' => 'hide', 'data-ref' => 'network-producer-new', 'disabled' => 'disabled']);

	}

	public function update(Person $ePerson): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/network/person:doUpdate', ['id' => 'network-person-update', 'autocomplete' => 'off']);

			$h .= $form->hidden('id', $ePerson);

			$h .= $form->dynamicGroups($ePerson, ['firstName', 'lastName', 'email']);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-network-person-update',
			title: s("Modifier une personne"),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Person::model()->describer($property, [
			'firstName' => s("Prénom"),
			'lastName' => s("Nom"),
			'email' => s("Adresse e-mail"),
			'producer' => s("Ferme"),
		]);

		switch($property) {

			case 'producer' :
				new ProducerUi()->query($d);
				$d->autocompleteBody = fn(\util\FormUi $form, Person $e) => [
					'community' => $e['community']['id']
				];
				$d->attributes = [
					'data-autocomplete-id' => 'network-person-producer'
				];
				break;

		}

		return $d;

	}

}
?>
