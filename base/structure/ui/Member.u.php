<?php
namespace structure;

class MemberUi {

	public function __construct() {
		\Asset::css('structure', 'structure.css');
	}

	public function getNoStructures(\user\User $eUser, Structure $eStructureCreate): string {

		$h = '';

		if($eUser->isProducer()) {
			$h .= new StructureUi()->getCreate($eStructureCreate);
		}

		// Sans réseau à créer, le conseiller n'a rien ici : un titre ne s'affiche pas sans rien dessous.
		if(
			$eUser->isConsultant() and
			$eStructureCreate['canCreateNetwork']
		) {

			$h .= '<h2>'.s("Mon réseau d'accompagnement").'</h2>';
			$h .= \main\DesignUi::getCallout('info', '<p>'.s("Vous accompagnez des producteurs et vous venez de vous inscrire sur {siteName}.").'</p>');
			$h .= '<p><a href="/demarrer/reseau" class="btn btn-primary">'.s("Créer un réseau d'accompagnement").'</a></p>';

		}

		if($eUser->isTeacher()) {

			$h .= '<h2>'.s("Mon organisme de formation").'</h2>';
			$h .= \main\DesignUi::getCallout('info', '<p>'.s("Vous formez des étudiants en cultures spécialisées et vous venez de vous inscrire sur {siteName}.<br/>Vous pouvez désormais créer un groupe pour inclure {siteName} dans votre matériel pédagogique !").'</p>');
			$h .= '<p><a href="/demarrer/education" class="btn btn-primary">'.s("Créer un groupe de formation").'</a></p>';

		}

		// Une fois, quel que soit le rôle, rejoindre une structure ne dépendant pas de ce qu'on y fait :
		// chez un producteur, le parcours de création le propose déjà.
		if($eUser->isProducer() === FALSE) {
			$h .= '<h2>'.s("Vous avez un code d'invitation ?").'</h2>';
			$h .= new InviteUi()->join();
		}

		return $h;

	}

	public function updatePrivate(\structure\Structure $eStructure, \user\User $eUser): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/structure/member:doUpdatePrivate');

			$h .= $form->hidden('structure', $eStructure['id']);
			$h .= $form->hidden('user', $eUser['id']);

			$h .= $form->dynamicGroups($eUser, ['firstName', 'lastName'], [
				'firstName' => function($d) use($form) {
					$d->after =  \util\FormUi::info(s("Facultatif"));
				}
			]);

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-member-update',
			title: \Asset::icon('snapchat').'  '.s("Modifier une personne sans compte"),
			body: $h,
			close: 'reload'
		);

	}

	/**
	 * Ce qu'une ligne de membre propose, dans la même roue crantée que la table des invitations
	 * juste au-dessus.
	 *
	 * ⚠️ Le geste existait déjà, il n'avait pas d'affordance : il fallait avoir découvert que le
	 * nom ouvre une fiche. Deux tables empilées sur le même écran, dont l'une offre ses actions et
	 * l'autre non, se lisent comme « ici on peut, là on ne peut pas ».
	 *
	 * ⚠️ **Pas de retrait sur sa propre ligne** : `MemberLib::delete()` refuse
	 * (`Member::deleteItself`), et un écran qui propose ce que l'action refuse fait faire le geste
	 * pour rien. C'est aussi ce qui protège la dernière personne qui administre sans avoir à la
	 * compter : seul un administrateur membre peut retirer quelqu'un (`canWrite()` →
	 * `canManage()`), et il ne peut pas se retirer lui-même.
	 *
	 * ⚠️ Cette table ne sert plus que les structures qui ne sont pas des groupes : ceux-ci ont la
	 * leur sur `/groupe/{id}/membres`, avec leurs sous-groupes et leurs gestes à eux.
	 */
	protected function getManageActions(Structure $eStructure, \structure\Member $eMember): string {

		// ⚠️ Une entrée refusée **garde sa place** et dit pourquoi, au lieu de disparaître : un
		// menu amputé se lit comme une panne, et le lecteur ouvre les lignes voisines pour
		// comprendre ce qui lui manque. C'est la forme de la page design system,
		// `dropdown-item disabled` avec `util-item-label` et `util-item-more`.
		$disabled = fn(string $label, string $reason) => '<a class="dropdown-item disabled"><div class="util-item-label">'.$label.'</div><div class="util-item-more">'.$reason.'</div></a>';

		$isSelf = $eMember->canSelf();

		$items = '<a href="/structure/member:show?id='.$eMember['id'].'" class="dropdown-item">'.s("Voir la fiche").'</a>';

		if($eMember->acceptUpdateRole()) {

			if($eMember->canUpdateRole()) {
				$items .= '<a href="/structure/member:update?id='.$eMember['id'].'" class="dropdown-item">'.s("Changer le rôle").'</a>';
			} else if($isSelf === FALSE) {
				$items .= $disabled(s("Changer le rôle"), s("Ce rôle ne peut pas être changé ici"));
			} else if($eStructure['admins'] <= 1) {
				$items .= $disabled(s("Changer le rôle"), s("Vous êtes le seul administrateur : invitez-en un autre, lui pourra changer votre rôle"));
			} else {
				$items .= $disabled(s("Changer le rôle"), s("Un autre administrateur peut le changer"));
			}

		}

		$items .= '<div class="dropdown-divider"></div>';

		$leave = self::getLeaveText($eStructure);

		if($eMember['status'] !== Member::IN) {
			$items .= $disabled($leave, s("Cette personne est déjà sortie de l'équipe"));
		} else if($isSelf) {
			$items .= $disabled($leave, $eStructure->isAmap() ? s("On ne se sort pas soi-même du bureau") : s("On ne se sort pas soi-même de l'équipe"));
		} else {
			$items .= '<a data-ajax="/structure/member:doDelete" post-id="'.$eMember['id'].'" class="dropdown-item" data-confirm="'.self::getLeaveConfirm($eStructure, $eMember).'">'.$leave.'</a>';
		}

		return \main\DesignUi::getGear($items, $eMember['user']->getName());

	}

	/**
	 * Une structure de production sépare son équipe de ses rôles : on y retire tout rôle, et la personne garde sa
	 * place dans l'équipe.
	 */
	protected static function getLeaveText(Structure $eStructure): string {

		if($eStructure->isAmap()) {
			return s("Sortir du bureau");
		} else if($eStructure->acceptProduction()) {
			return s("Retirer tout rôle");
		} else {
			return s("Sortir de l'équipe");
		}

	}

	/**
	 * Une structure de production propose ce retrait dans le panneau du rôle, que la personne soit dans l'équipe ou
	 * non : `isTeammate` dit laquelle des deux phrases est vraie.
	 */
	protected static function getLeaveConfirm(Structure $eStructure, Member $eMember): string {

		if($eStructure->isAmap()) {
			return s("Souhaitez-vous réellement retirer cette personne du bureau ?");
		} else if($eStructure->acceptProduction() and $eMember['isTeammate']) {
			return s("Souhaitez-vous réellement retirer tout rôle à cette personne ? Elle reste dans l'équipe.");
		} else if($eStructure->acceptProduction()) {
			return s("Souhaitez-vous réellement retirer tout rôle à cette personne ?");
		} else {
			return s("Souhaitez-vous réellement retirer cet utilisateur de la ferme ?");
		}

	}

	/** `$producers` pose la colonne des producteurs d'une AMAP, que la page ne demande que si un administrateur en tient un. */
	public function getManage(Structure $eStructure, \Collection $ccMember, \Collection $cInvite, \Collection $cInviteFinished = new \Collection(), bool $producers = FALSE): string {

		$h = '';

		if($ccMember->notEmpty()) {

			if($cInvite->notEmpty()) {
				$h = '<h3>'.s("Les invitations en cours").'</h3>';
				$h .= new InviteUi()->getManage($cInvite);
			}

			// Les membres se titrent dès qu'une liste d'invitations partage l'écran avec eux, en cours
			// au-dessus ou terminées en dessous : sans titre, leur table se lirait comme une suite de
			// la liste voisine.
			if($cInvite->notEmpty() or $cInviteFinished->notEmpty()) {
				$h .= '<h3>'.s("Les membres {ofStructure}", ['ofStructure' => StructureUi::getText($eStructure, 'of')]).'</h3>';
			}

			$h .= '<div class="util-overflow-md">';
				$h .= '<table class="tr-even">';

					$h .= '<thead>';
						$h .= '<tr>';
							// Le bureau d'une AMAP ne liste que ses administrateurs, ceux qu'invite « Inviter un administrateur ».
							$h .= '<th colspan="2">'.($eStructure->isAmap() ? s("Administrateur") : s("Membre")).'</th>';
							$h .= '<th>'.s("Ajouté").'</th>';
							// La structure au nom de laquelle l'administrateur livre l'AMAP, celle dont il a accepté
							// l'invitation : ce n'est pas une désignation de référent, que le bloc « Référents » compte en dessous.
							if($producers) {
								$h .= '<th>'.s("Producteur").'</th>';
							}
							$h .= '<th></th>';
						$h .= '</tr>';
					$h .= '</thead>';

						foreach($ccMember as $cMember) {

							// Le rôle se dit une fois en tête de son groupe, et non sur chacune des
							// lignes qu'il coiffe : c'est ce qui range le tableau, et le répéter sous
							// chaque nom disait la même chose autant de fois qu'il y a de membres.
							if($eStructure->isAmap() === FALSE) {

								$eRole = $cMember->first()['role'];

								$h .= '<tbody class="tbody-group-head">';
									$h .= '<tr class="tr-title">';
										$h .= '<td colspan="10">'.encode($eRole['name']).'</td>';
									$h .= '</tr>';
								$h .= '</tbody>';

							}

							$h .= '<tbody>';

								foreach($cMember as $eMember) {

									$h .= '<tr>';

										$h .= '<td class="td-min-content">';
											$h .= \user\UserUi::getVignette($eMember['user'], '2rem');
										$h .= '</td>';

										$h .= '<td>';

											$h .= '<a href="/structure/member:show?id='.$eMember['id'].'" class="util-button">'.$eMember['user']->getName().'</a>';

										$h .= '</td>';

										$h .= '<td>';
											$h .= '<span class="util-annotation">'.\util\DateUi::numeric($eMember['createdAt'], \util\DateUi::DATE).'</span>';
										$h .= '</td>';

										if($producers) {

											$entries = \amap\ProducerUi::getMemberProducers($eMember);

											if($entries) {
												$h .= '<td>'.\main\DesignUi::getVignette('div', '', implode('', $entries)).'</td>';
											} else {
												$h .= '<td></td>';
											}

										}

										$h .= '<td class="text-end">';
											$h .= $this->getManageActions($eStructure, $eMember);
										$h .= '</td>';

									$h .= '</tr>';

								}

							$h .= '</tbody>';

						}

				$h .= '</table>';
			$h .= '</div>';

		}

		if($cInviteFinished->notEmpty()) {
			$h .= '<h3 class="mt-2">'.s("Les invitations terminées").'</h3>';
			$h .= new InviteUi()->getManage($cInviteFinished);
		}

		return $h;

	}

	/**
	 * La tête de la fiche. Un groupe y pose les gestes qu'un producteur garde à côté de ses rangées
	 * (`getUserRecord()`) et une AMAP sous l'identité (`getUser()`) : la tête d'un écran de groupe les range en
	 * barre à côté du nom. Dans un réseau, le nom porte le logo, comme dans l'annuaire, où le membre côtoie les
	 * personnes qui ne sont pas sur Ouvretaferme (`\network\PersonUi::getDirectory()`).
	 */
	public function getUserTitle(\structure\Member $eMember, \structure\Structure $eStructure, int $level = 1): string {

		$tools = ($eStructure->isCommunity() and $eStructure->canManage() and self::hasUserGestures($eMember))
			? $this->getUserGesturesRendered($this->getUserGestures($eStructure, $eMember), 'btn-outline-secondary')
			: '';

		return \main\DesignUi::getPageHeader(
			$eStructure->isNetwork() ? \main\DesignUi::getOtfName($eMember['user']->getName()) : $eMember['user']->getName(),
			back: StructureUi::urlMembers($eStructure),
			logo: \user\UserUi::getVignette($eMember['user'], '6rem'),
			tools: $tools,
			backLabel: ($eStructure->isCommunity() or $eStructure->isAmap()) ? HeaderUi::getTeamCategories($eStructure)[Member::TEAM] : '',
			level: $level
		);

	}

	/**
	 * Supprimer une personne sans compte, hors de l'équipe seulement : `MemberLib::deleteGhostUser()` refuse un
	 * coéquipier. Le geste est irréversible, `getUserRecordGestures()` le pose en dernier.
	 */
	protected function getUserDelete(Structure $eStructure, \structure\Member $eMember): array {

		if(
			self::hasUserGestures($eMember) === FALSE or
			$eMember['role']->isGhost() === FALSE or
			$eStructure->acceptGhost() === FALSE or
			$eStructure->canManage() === FALSE or
			$eMember['isTeammate']
		) {
			return [];
		}

		return [
			[
				'label' => s("Supprimer la personne sans compte"),
				'icon' => 'trash',
				'attributes' => [
					'data-ajax' => '/structure/member:doDeletePrivate',
					'post-structure' => $eStructure['id'],
					'post-user' => $eMember['user']['id'],
					'data-confirm' => s("Cette action est irréversible, voulez-vous réellement supprimer cette personne sans compte ?"),
				],
			]
		];

	}

	/**
	 * Les gestes de la fiche d'un groupe et la suppression d'une personne sans compte ne valent que pour une personne
	 * qui a encore un rôle. Un groupe n'est jamais producteur, et sa fiche passe par `getUser()` : la condition est le
	 * complément de ses deux premières branches, le compte fermé et la sortie sans invitation possible, et l'une ne
	 * change pas sans l'autre.
	 */
	private static function hasUserGestures(\structure\Member $eMember): bool {

		return (
			$eMember['user']['status'] !== \user\User::CLOSED and
			(
				$eMember['status'] !== Member::OUT or
				$eMember->acceptInvite()
			)
		);

	}

	/**
	 * Sortir du planning termine la période en cours et efface les périodes à venir (`hr\TeammateLib::leave()`).
	 * Pour une personne qui n'est pas encore arrivée, le même geste ne fait qu'effacer : il se nomme d'après ce
	 * qu'il fait, « Annuler l'arrivée ».
	 */
	protected function getLeavePlanning(\structure\Member $eMember): array {

		$eTeammate = $eMember['eTeammate'];

		if(
			$eTeammate->empty() or
			$eTeammate->assertLeave() === FALSE
		) {
			return [];
		}

		// Pas `getName()`, qui encode pour une page : `attrs()` encode à son tour, et la confirmation lirait `&#039;` dans un nom.
		$eUser = $eMember['user'];
		$name = ($eUser['firstName'] === NULL) ? $eUser['lastName'] : $eUser['firstName'].' '.$eUser['lastName'];

		// La période montrée est la plus ancienne des périodes ouvertes (`TeammateLib::group()`) : elle n'est à venir
		// que si aucune n'est en cours.
		if($eTeammate['ePresenceShown']->isComing()) {
			$label = s("Annuler l'arrivée");
			$icon = 'x-lg';
			$confirm = s("{value} n'arrivera pas au planning. Ses périodes et ses absences à venir seront effacées.", $name);
		} else {
			$label = s("Sortir du planning");
			$icon = 'box-arrow-right';
			$confirm = s("{value} ne sera plus au planning à partir d'aujourd'hui. Une période en cours s'arrête la veille et une période à venir est effacée. Ses absences sont raccourcies ou effacées à partir d'aujourd'hui.", $name);
		}

		return [
			[
				'label' => $label,
				'icon' => $icon,
				'attributes' => ['data-ajax' => '/hr/teammate:doLeave', 'post-structure' => $eTeammate['structure']['id'], 'post-id' => $eTeammate['id'], 'data-confirm' => $confirm],
			]
		];

	}

	/**
	 * Les gestes de la fiche, que `getUserGesturesRendered()` pose en boutons et `getUserGesturesDiscs()` en disques légendés.
	 * Chacun est un lien, `label` et `attributes`, avec `icon` s'il peut paraître en disque, ou une marque déjà
	 * rendue, celle d'une invitation déjà envoyée.
	 *
	 * Les gestes que les roues de l'onglet Personnes portaient se font sur la fiche, depuis que le nom
	 * de chaque ligne y mène (décidé le 20/10). Un producteur les pose à côté de ses rangées (`getUserRecord()`), un
	 * groupe dans la tête de la fiche (`getUserTitle()`), que la tête de l'écran range en barre.
	 */
	protected function getUserGestures(Structure $eStructure, \structure\Member $eMember): array {

		$gestures = [];

		if($eMember->assertUpdateRole()) {
			$gestures[] = ['label' => StructureCommunityUi::getUpdateRoleLabel($eStructure, $eMember['hasSections']), 'icon' => 'person-gear', 'attributes' => ['href' => '/structure/member:update?id='.$eMember['id']]];
		}

		$gestures = array_merge($gestures, $this->getLeavePlanning($eMember));

		if($eMember->acceptInvite()) {

			if($eMember['eInvite']->notEmpty()) {
				$gestures[] = InviteUi::getSentToMember($eMember['eInvite']);
			} else {
				$gestures[] = ['label' => s("Inviter à créer un compte"), 'icon' => 'envelope-plus', 'attributes' => ['href' => '/structure/invite:createMember?structure='.$eMember['structure']['id'].'&member='.$eMember['id']]];
			}

		}

		// Le rôle d'une personne sans compte ne se retire pas : on la renomme, et hors de l'équipe on la supprime
		// (`getUserDelete()`).
		if(
			$eMember['role']->isGhost() and
			$eStructure->acceptGhost() and
			$eStructure->canManage()
		) {

			$gestures[] = ['label' => s("Modifier la personne sans compte"), 'icon' => 'pencil', 'attributes' => ['href' => '/structure/member:updatePrivate?structure='.$eStructure['id'].'&user='.$eMember['user']['id']]];

		}

		// ⚠️ Jamais sur sa propre fiche : `MemberLib::delete()` refuse le retrait de
		// soi-même (`Member::deleteItself`), et le bouton menait donc à un message
		// d'erreur. Se retirer d'un groupe a son propre chemin, `MemberLib::leave()`,
		// qui refuse au dernier administrateur au lieu de le laisser partir.
		if(
			$eMember->canSelf() === FALSE and
			$eMember['role']->isGhost() === FALSE
		) {

			if($eStructure->isCommunity()) {

				// Sortir d'un groupe détache des fermes et vide des sous-groupes : le panneau
				// les chiffre. Sortir d'une équipe de ferme ne détache rien, la confirmation
				// du navigateur y suffit.
				$gestures[] = ['label' => s("Retirer du groupe"), 'attributes' => ['href' => '/structure/community:breakMember?id='.$eStructure['id'].'&member='.$eMember['id']]];

			} else if($eStructure->acceptProduction() === FALSE) {

				// Une structure de production retire tout rôle depuis le panneau qu'ouvre « Changer le rôle »,
				// à côté de son enregistrement (décidé le 20/10).
				$gestures[] = ['label' => self::getLeaveText($eStructure), 'attributes' => ['data-ajax' => '/structure/member:doDelete', 'post-id' => $eMember['id'], 'data-confirm' => self::getLeaveConfirm($eStructure, $eMember)]];

			}

		}

		return $gestures;

	}

	/**
	 * Les gestes d'une personne sortie, sans compte à inviter : une invitation lui rend son accès, et elle sort
	 * du planning d'ici.
	 */
	protected function getRevokedGestures(Structure $eStructure, \structure\Member $eMember): array {

		if($eMember['eInvite']->notEmpty()) {
			$gestures = [InviteUi::getSentToMember($eMember['eInvite'])];
		} else {
			$gestures = [['label' => s("Redonner un accès"), 'icon' => 'envelope-plus', 'attributes' => ['href' => '/structure/invite:createMember?structure='.$eStructure['id'].'&revoked='.$eMember['id']]]];
		}

		return array_merge($gestures, $this->getLeavePlanning($eMember));

	}

	/**
	 * Les gestes de `getUserGestures()` en boutons de la classe `$button`.
	 */
	protected function getUserGesturesRendered(array $gestures, string $button): string {

		$h = '';

		foreach($gestures as $gesture) {

			if(is_string($gesture)) {
				$h .= $gesture.' ';
			} else {
				$h .= '<a '.attrs($gesture['attributes'] + ['class' => 'btn '.$button]).'>'.$gesture['label'].'</a> ';
			}

		}

		return $h;

	}

	/**
	 * Les gestes de `getUserRecordGestures()` en disques légendés. Un disque n'a pas de forme sans son icône : un geste
	 * sans `icon` échoue ici plutôt que de rendre un disque vide.
	 */
	protected function getUserGesturesDiscs(array $gestures): string {

		$h = '';

		foreach($gestures as $gesture) {

			if(is_string($gesture)) {
				// Une marque d'état n'est pas un geste : l'enveloppe laisse le badge à sa largeur, étiré il se lirait comme un bouton.
				$h .= '<div>'.$gesture.'</div>';
			} else {
				$h .= \main\DesignUi::getDiscLink($gesture['label'], $gesture['icon'], $gesture['attributes']);
			}

		}

		return $h;

	}

	/**
	 * La fiche d'une personne d'une structure sans production : ni planning, ni absences. Un groupe la range en
	 * rangées, l'adresse et la méthode d'invitation pour qui gère ses accès seul, et un réseau y ajoute les fermes de
	 * la fiche de personne du membre (`\network\PersonUi::getProducersItem()`).
	 */
	public function getUser(Structure $eStructure, \structure\Member $eMember): string {

		$hasEmail = (
			$eMember['user']['status'] !== \user\User::CLOSED and
			$eMember->acceptInvite() === FALSE
		);
		$email = ($eMember['user']['visibility'] === \user\User::PUBLIC) ? '<span class="text-break">'.encode($eMember['user']['email']).'</span>' : '<i>'.s("Non communiquée").'</i>';
		$role = $eMember['role']->empty() ? s("Aucun") : encode($eMember['role']['name']);
		$since = \util\DateUi::numeric($eMember['createdAt'], \util\DateUi::DATE);

		if($eStructure->isCommunity()) {

			$items = '';

			if($hasEmail and $eStructure->canManage()) {
				$items .= \main\DesignUi::getRecordItem(s("Adresse e-mail"), $email);
			}

			$items .= \main\DesignUi::getRecordItem(s("Rôle"), $role);

			if($eMember['ePerson']->notEmpty()) {
				$items .= \network\PersonUi::getProducersItem($eMember['ePerson']);
			}

			$items .= \main\DesignUi::getRecordItem(s("Depuis le"), $since);

			if($eMember['inviteKey'] !== NULL and $eStructure->canManage()) {
				$items .= \main\DesignUi::getRecordItem(s("Méthode d'invitation"), encode($eMember['inviteKey']));
			}

			$h = \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', class: 'mb-2');

		} else {

			$h = '<div class="util-block">';
			$h .= '<dl class="util-presentation util-presentation-2">';

				// Un compte fermé n'a plus d'adresse, une personne sans compte n'en a jamais eu.
				if($hasEmail) {
					$h .= '<dt>'.s("Adresse e-mail").'</dt>';
					$h .= '<dd>'.$email.'</dd>';
				}
				$h .= '<dt>'.s("Depuis le").'</dt>';
				$h .= '<dd>'.$since.'</dd>';

				$h .= '<dt>'.s("Rôle").'</dt>';
				$h .= '<dd>'.$role.'</dd>';

				if($eMember['inviteKey'] !== NULL) {
					$h .= '<dt>'.s("Méthode d'invitation").'</dt>';
					$h .= '<dd>'.encode($eMember['inviteKey']).'</dd>';
				}

			$h .= '</dl>';
			$h .= '</div>';

		}

		if($eMember['user']['status'] === \user\User::CLOSED) {
			$h .= \main\DesignUi::getCallout('info', s("Ce compte est fermé."));
		} else if($eMember['status'] === Member::OUT and $eMember->acceptInvite() === FALSE) {
			$h .= \main\DesignUi::getCallout('info', s("Cet utilisateur a été sorti de l'équipe de la structure et ne peut donc plus y accéder."));
		// Un groupe les pose dans la tête de la fiche (`getUserTitle()`).
		} else if($eStructure->isCommunity() === FALSE) {
			$h .= '<div>'.$this->getUserGesturesRendered($this->getUserGestures($eStructure, $eMember), 'btn-outline-primary').'</div>';
		}

		return $h;

	}

	/**
	 * La fiche d'une personne d'une structure de production, la même à toutes les largeurs : ses rangées, la frise de
	 * son année au planning en pied de carte, ses gestes à côté, puis ses périodes et ses absences en rangs. Elle ne
	 * redit pas le nom, que porte la tête (`getUserTitle()`).
	 */
	public function getUserRecord(Structure $eStructure, \structure\Member $eMember, \Collection $cPresence, \Collection $cAbsence, int $year, array $yearScale): string {

		$closed = ($eMember['user']['status'] === \user\User::CLOSED);

		$h = '';

		if($closed) {
			$h .= \main\DesignUi::getCallout('info', s("Ce compte est fermé."));
		}

		$h .= '<div class="util-record-side">';

			$record = '<ul class="util-record-list">';

				$record .= $this->getUserPlanning($eMember);

				if(
					$eStructure->acceptHr() and
					$eMember['isTeammate']
				) {
					$eContract = $eMember['eTeammate']['ePresenceShown']->empty() ? new \hr\Contract() : $eMember['eTeammate']['ePresenceShown']['eContract'];
					$record .= \main\DesignUi::getRecordItem(s("Contrat"), $eContract->empty() ? '<span class="util-empty">'.s("Non renseigné").'</span>' : \hr\ContractUi::getText($eContract));
				}

				$role = $eMember['role']->empty() ? '<span class="util-empty">'.s("Aucun").'</span>' : encode($eMember['role']['name']);
				$date = \util\DateUi::numeric($eMember['createdAt'], \util\DateUi::DATE);

				// Une personne sans compte n'a jamais eu d'accès : sa date est celle de son ajout. Un accès retiré n'a
				// plus de date à dire, celle de son ouverture parlerait d'un accès qui n'existe plus.
				if($eMember->isRevoked()) {
					$since = '';
				} else if($eMember->acceptInvite()) {
					$since = '<div class="util-annotation">'.s("ajout le {value}", $date).'</div>';
				} else {
					$since = '<div class="util-annotation">'.s("accès ouvert le {value}", $date).'</div>';
				}

				$record .= \main\DesignUi::getRecordItem(s("Rôle"), $role.$since);

				if(
					$closed === FALSE and
					$eMember->acceptInvite() === FALSE
				) {

					// Le bouton vit dans la cellule de l'adresse : dans la colonne des gestes, il se poserait après la
					// valeur la plus longue de la carte, loin de l'adresse.
					if($eMember['user']['visibility'] === \user\User::PUBLIC) {
						$email = '<span>'.encode($eMember['user']['email']).'</span><a href="mailto:'.encode($eMember['user']['email']).'" class="btn btn-only-icon btn-outline-primary">'.\Asset::icon('envelope').'</a>';
					} else {
						$email = '<span class="util-empty">'.s("Non communiquée").'</span>';
					}

					$record .= \main\DesignUi::getRecordItem(s("E-mail"), $email);

				}

				if($eMember['inviteKey'] !== NULL) {
					$record .= \main\DesignUi::getRecordItem(s("Méthode d'invitation"), encode($eMember['inviteKey']));
				}

			$record .= '</ul>';

			$record .= $this->getUserPresence($eStructure, $eMember, $year, $yearScale);

			$h .= \main\DesignUi::getRecord($record);

			$gestures = $this->getUserRecordGestures($eStructure, $eMember);

			if($gestures !== []) {
				$h .= '<div class="util-record-actions util-discs">'.$this->getUserGesturesDiscs($gestures).'</div>';
			}

		$h .= '</div>';

		// Une section vide porte son geste d'ajout dans le bloc qui le dit, et une section remplie au bout de son titre
		// (décidé le 2026-11-15).
		$h .= \main\DesignUi::getTitle('h3', s("Au planning"), ($eStructure->assertProduction() and $cPresence->notEmpty()) ? \hr\PresenceUi::getCreate($eMember, 'btn btn-outline-primary') : '', 'mt-2');
		$h .= new \hr\PresenceUi()->getLines($cPresence, $eStructure->acceptHr(), $eStructure->assertProduction() ? \hr\PresenceUi::getCreate($eMember, 'btn btn-primary') : '');

		if($eStructure->acceptHr()) {
			// Hors de cette population, le formulaire refuserait à l'envoi. Ce qui l'y fait entrer est le geste des
			// périodes, juste au-dessus.
			$h .= \main\DesignUi::getTitle('h3', s("Absences"), ($eMember['acceptAbsence'] and $cAbsence->notEmpty()) ? \hr\AbsenceUi::getCreate($eMember, 'btn btn-outline-primary') : '', 'mt-2');

			$h .= new \hr\AbsenceUi()->getLines($cAbsence, $eMember['acceptAbsence'] ? \hr\AbsenceUi::getCreate($eMember, 'btn btn-primary') : '');

		}

		return $h;

	}

	/**
	 * La rangée du planning, en tête de la fiche : la date qu'on y cherche est en avant. Pour une personne partie,
	 * c'est son départ, et son arrivée passe dessous.
	 */
	protected function getUserPlanning(\structure\Member $eMember): string {

		$ePresence = $eMember['isTeammate'] ? $eMember['eTeammate']['ePresenceShown'] : new \hr\Presence();

		if($ePresence->empty()) {
			return \main\DesignUi::getRecordItem(s("Au planning"), '<span class="util-empty">'.s("Aucune période").'</span>');
		}

		$from = \util\DateUi::numeric($ePresence['from']);

		if($ePresence->isOpenOn(\Clock::date()) === FALSE) {
			return \main\DesignUi::getRecordItem(s("Départ"), '<span class="util-record-lead">'.\util\DateUi::numeric($ePresence['to']).'</span><div class="util-annotation">'.s("au planning depuis le {value}", $from).'</div>');
		}

		$lead = '<span class="util-record-lead">'.$from.'</span>';

		if($ePresence['to'] !== NULL) {
			$value = s("du {from} au {to}", ['from' => $lead, 'to' => \util\DateUi::numeric($ePresence['to'])]);
		} else if($ePresence->isComing()) {
			$value = s("à partir du {value}", $lead);
		} else {
			$value = s("depuis le {value}", $lead);
		}

		return \main\DesignUi::getRecordItem(s("Au planning"), $value);

	}

	/**
	 * La présence de l'année en pied de la fiche : la frise, et ce qui s'y lit en mots, l'arrivée d'une personne
	 * qui n'est pas encore là ou les absences validées de l'année (`AbsenceLib::fillUsers()`).
	 */
	protected function getUserPresence(Structure $eStructure, \structure\Member $eMember, int $year, array $yearScale): string {

		if(
			$eMember['isTeammate'] === FALSE or
			$eMember['eTeammate']['ePresenceShown']->empty()
		) {
			return '';
		}

		$eTeammate = $eMember['eTeammate'];
		$ePresence = $eTeammate['ePresenceShown'];
		$cAbsence = $eTeammate['user']['cAbsence'];

		if($ePresence->isComing()) {
			// L'année du pied est celle de la frise : une arrivée d'une autre année la dit.
			$format = ((int)substr($ePresence['from'], 0, 4) === $year) ? \util\DateUi::DAY_MONTH : \util\DateUi::DATE;
			$detail = s("arrivée le {value}", \util\DateUi::numeric($ePresence['from'], $format));
		} else if($eStructure->acceptHr() === FALSE) {
			$detail = '';
		} else if($cAbsence->empty()) {
			$detail = s("aucune absence");
		} else if($cAbsence->count() > 2) {
			$detail = s("{value} absences", $cAbsence->count());
		} else {

			// Deux absences au plus se disent par leurs jours, dans l'ordre de l'année : au-delà, la phrase ne tient
			// plus sur la ligne, et la frise les montre.
			$dates = [];

			foreach($cAbsence->reverse() as $eAbsence) {
				$dates[] = \hr\AbsenceUi::getDates($eAbsence);
			}

			$detail = match(count($dates)) {
				1 => s("1 absence, {value}", $dates[0]),
				2 => s("2 absences, {first} et {second}", ['first' => $dates[0], 'second' => $dates[1]])
			};

		}

		$h = '<div class="util-record-foot">';
			$h .= '<span class="util-record-label">'.s("Présence en {value}", $year).'</span>';
			if($detail !== '') {
				$h .= '<span class="util-annotation">'.$detail.'</span>';
			}
			$h .= new \hr\TeammateUi()->getRail($eStructure, $eTeammate['ranges'], $eTeammate['segments'], $yearScale['days'], $yearScale['today'], rangesPresence: $eTeammate['rangesPresence'], segmentsAbsence: $eTeammate['segmentsAbsence']);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les gestes de la fiche, à côté de ses rangées. Un compte fermé n'a plus d'accès à donner ni à retirer : il ne
	 * reste qu'à sortir la personne du planning. Une personne sortie sans compte à inviter a les siens
	 * (`getRevokedGestures()`) : retirer tout rôle la laisse au planning (`getLeaveConfirm()`), c'est d'ici qu'elle
	 * en sort, et d'ici qu'elle retrouve un accès.
	 */
	protected function getUserRecordGestures(Structure $eStructure, \structure\Member $eMember): array {

		if($eMember['user']['status'] === \user\User::CLOSED) {
			return $this->getLeavePlanning($eMember);
		} else if(
			$eMember['status'] === Member::OUT and
			$eMember->acceptInvite() === FALSE
		) {
			return $this->getRevokedGestures($eStructure, $eMember);
		} else {
			return array_merge($this->getUserGestures($eStructure, $eMember), $this->getUserDelete($eStructure, $eMember));
		}

	}

	/**
	 * Le rôle et le rangement d'une personne, dans le même formulaire.
	 *
	 * ⚠️ Les deux étaient deux panneaux et deux routes, ouverts par deux entrées voisines du même
	 * menu. Ils règlent pourtant la même chose au même moment — ce que cette personne est dans ce
	 * groupe — et changer l'un sans l'autre demandait de rouvrir la roue crantée. Un formulaire,
	 * un enregistrement.
	 *
	 * ⚠️ Le rangement ne se rend que là où il existe : une ferme n'a pas de sous-groupes, et un
	 * groupe qui a éteint la fonctionnalité n'en a plus. `$cSection` arrive alors vide et le champ
	 * disparaît, sans que ce panneau ait à connaître ni le type de la structure ni ses
	 * fonctionnalités.
	 */
	public function update(\structure\Member $eMember, \structure\Structure $eStructure = new \structure\Structure(), \Collection $cSection = new \Collection()): \Panel {

		\Asset::js('structure', 'member.js');

		$form = new \util\FormUi();

		$h = $form->openAjax('/structure/member:doUpdate');

			$h .= $form->hidden('id', $eMember['id']);

			$h .= $form->dynamicGroup($eMember, 'role');

			$h .= self::getSectionsGroup($form, $eStructure, $eMember, $cSection);

			// Seule une structure de production retire tout rôle ici, les autres le font par la roue de leur liste.
			// Le panneau ne s'ouvre ni sur soi ni sur une personne sans compte (`canUpdateRole()`), deux retraits que
			// `MemberLib::delete()` refuse, et c'est ce qui épargne le dernier administrateur.
			if(
				$eStructure->acceptProduction() and
				$eMember['status'] === Member::IN
			) {

				$h .= $form->group(
					content: \main\DesignUi::getActionBar($form->submit(s("Enregistrer")), '<a data-ajax="/structure/member:doDelete" post-id="'.$eMember['id'].'" class="btn btn-outline-primary" data-confirm="'.self::getLeaveConfirm($eStructure, $eMember).'">'.self::getLeaveText($eStructure).'</a>')
				);

			} else {

				$h .= $form->group(
					content: $form->submit(s("Enregistrer"))
				);

			}

		$h .= $form->close();

		return new \Panel(
			id: 'panel-member-update',
			title: $eMember['user']->getName(),
			subTitle: $cSection->empty() ? s("Son rôle") : s("Son rôle et son rangement"),
			body: $h,
			close: 'reload'
		);

	}

	/**
	 * Les sous-groupes où ranger cette personne, en cases à cocher.
	 *
	 * ⚠️ Plusieurs à la fois : `Section.users` porte des listes d'ids, et `getByUser()` comme
	 * `dissociateUser()` supposent tous deux qu'une personne peut être rangée dans plusieurs. Un
	 * choix unique aurait fermé cette porte sans que le modèle la referme.
	 *
	 * ⚠️ `FormUi::checkboxes()` et non des `<label><input type="checkbox">` montés à la main :
	 * le cadriciel rend le groupe avec son cadre, ses colonnes et son « tout cocher », et le
	 * balisage reste celui du dépôt le jour où il change.
	 */
	protected static function getSectionsGroup(\util\FormUi $form, \structure\Structure $eStructure, \structure\Member $eMember, \Collection $cSection): string {

		if($cSection->empty()) {
			return '';
		}

		$values = [];

		foreach($cSection as $eSection) {

			// Un sous-groupe clos le dit : sans mention il se lit comme courant, et on y range
			// alors quelqu'un dans un ensemble qui ne sert plus.
			$values[$eSection['id']] = encode($eSection['name'])
				.($eSection->isClosed() ? ' '.StructureCommunityUi::getSectionClosed() : '');

		}

		// ⚠️ La structure vient en argument et ne se lit pas sur l'adhésion : celle que `Member`
		// délègue arrive en sélection partielle, sans `type`, et `getClass()` y lève. Le même piège
		// que `producerType` sur une structure déléguée.
		return $form->group(
			\structure\StructureUi::getClass($eStructure)::getText($eStructure, 'section', 2),
			$form->checkboxes('sections[]', $values, ($eMember['cSection'] ?? new \Collection())->getIds()),
			['data-wrapper' => 'sections', 'onrender' => 'StructureMember.watchSections(this)']
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Member::model()->describer($property, [
			'email' => s("Adresse e-mail"),
			'user' => s("Utilisateur"),
			'role' => s("Rôle"),
		]);

		switch($property) {

			case 'email' :
				$d->field = 'email';
				break;

			case 'viewCommunity' :
				$d->label = s("Vue");
				$d->field = 'radio';
				$d->attributes = ['required' => TRUE];
				$d->values = [
					Member::SIMPLE => s("Vue simplifiée"),
					Member::EXPERT => s("Vue experte"),
				];
				break;

			case 'viewCommunityClimate' :
				$d->label = s("Climat");
				$d->field = 'select';
				$d->placeholder = s("Tous les climats");
				$d->values = function(Member $e) {

					$values = [
						Member::OCEANIC => s("Océanique"),
						Member::CONTINENTAL => s("Continental"),
						Member::MEDITERRANEAN => s("Méditerranéen"),
						Member::MOUNTAIN => s("Montagne"),
					];

					// Une copie, et non un lien vers le climat de la ferme : la préférence ne suit pas s'il change.
					if($e['climateStructure'] !== NULL) {
						$values[$e['climateStructure']] = s("{climate} (ma ferme)", ['climate' => $values[$e['climateStructure']]]);
					}

					return $values;

				};
				break;

			case 'viewPlanningWeek' :
				$d->values = [
					Member::CARDS => s("Cartes par intervention"),
					Member::COLUMNS => s("Colonnes fait et à faire"),
					Member::GRID => s("Tableau complet"),
				];
				break;

			case 'viewPlanningHarvestEntry' :
				$d->values = [
					Member::PLANT => s("Par espèce"),
					Member::SERIES => s("Par série"),
				];
				break;

			case 'viewPlanningDensity' :
				$d->values = [
					Member::DENSE => s("Plus dense"),
					Member::NORMAL => s("Normal"),
					Member::SPACIOUS => s("Moins dense"),
				];
				break;

			case 'viewWeatherModel' :
				$d->values = [
					Member::ICON => s("ICON (DWD)"),
					Member::METEOFRANCE => s("Météo-France"),
					Member::UKMO => s("UKMO (Met Office)"),
					Member::ECMWF => s("ECMWF"),
				];
				break;

			case 'role' :
				$d->labelAfter = fn(Member $eMember) => $eMember['structure']->acceptRoles()
					? \util\FormUi::info(s("Les rôles proposés sur cette page peuvent être personnalisés pour votre organisation.")).'<a href="'.StructureUi::urlRole($eMember['structure']).'" target="_blank" style="margin: 0.5rem 0" class="btn btn-sm btn-outline-primary">'.s("En savoir plus sur les rôles").'</a>'
					: '';
				$d->field = 'radio';
				$d->required = TRUE;
				$d->attributes = fn(\util\FormUi $form, Member $e) => [
					'callbackRadioAttributes' => fn($option, $key) => ['data-staff' => (int)$e['cRole'][$key]->isStaff()]
				];
				$d->values = fn(Member $e) => $e['cRole']->makeArray(function(Role $eRole, &$key) use($e) {

					$key = $eRole['id'];
					$label = '<h4 class="mb-0">'.encode($eRole['name']).'</h4>';

					// Un réseau sans droit réglable (`RoleLib::getRights()`) n'a rien à annoncer sous le rôle.
					if(
						$eRole['admin'] === FALSE and
						$e['roleRights'] !== []
					) {

						$label .= '<div class="color-muted mt-1"><i>'.s("Accès autorisé à :").'</i></div>';
						$label .= '<ul class="color-muted">';

							foreach(new RoleUi()->getProperties($e['roleRights']) as [$title, $properties]) {

								$list = [];

								foreach($properties as $property) {

									switch($property) {

										case 'planning' :
											if($eRole['planning'] === Role::LIMITED) {
												$list[] = s("Planning avec restrictions");
											}
											if($eRole['planning'] === Role::FULL) {
												$list[] = s("Planning intégral");
											}
											break;

										case 'accounting' :
											if($eRole['accounting'] === Role::LIMITED) {
												$list[] = s("Comptabilité avec restrictions");
											}
											if($eRole['accounting'] === Role::FULL) {
												$list[] = s("Comptabilité intégrale");
											}
											break;

										// Sous sa section, la valeur seule ne dirait pas de quel droit il s'agit, quand la carte
										// du rôle la pose à côté de son nom.
										case 'learning' :
											if($eRole['learning'] === Role::FULL) {
												$list[] = s("Gestion des formations");
											}
											if($eRole['learning'] === Role::LIMITED) {
												$list[] = s("Encadrement des formations");
											}
											break;

										default :
											if($eRole[$property]) {
												$list[] = RoleUi::p($property)->label;
											}
											break;


									}

								}

								if($list) {
									$label .= '<li>';
										$label .= $title.' '.\Asset::icon('arrow-right-short').' '.implode(', ', $list);
									$label .= '</li>';
								}

							}

						$label .= '</ul>';

					}

					return $label;

				}) ?? $e->expects(['cRole']);
				break;

		}

		return $d;

	}

}
