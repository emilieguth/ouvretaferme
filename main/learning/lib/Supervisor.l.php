<?php
namespace learning;

/**
 * Les encadrants d'un réseau, d'un groupe de formation ou de l'équipe Ouvretaferme (`community`
 * vide), saisis une fois et rattachés à leurs formations par `Staff.supervisor`.
 */
class SupervisorLib extends SupervisorCrud {

	/**
	 * `email` précède `contact`, dont l'étape `noEmail` lit l'adresse construite juste avant. Le
	 * contact du réseau ne se désigne pas depuis une formation (`course`) : le panneau d'une
	 * formation ne règle que le contact de cette formation, que porte la liaison.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {

		if($origin === 'course') {
			return ['name', 'role', 'description', 'email', 'handicap'];
		}

		// La fiche d'un membre du réseau prend son nom et son adresse de son compte
		// (`getMembersForCourse()`), et son rôle de l'envoi.
		if($origin === 'member') {
			return ['name', 'role', 'email'];
		}

		return ['name', 'role', 'description', 'email', 'handicap', 'contact'];

	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['name', 'role', 'description', 'email', 'handicap', 'contact'];
	}

	/**
	 * Un encadrant nait chez celui qui le saisit : l'équipe quand aucun groupe n'est donné, le groupe
	 * sinon. `coursesContact` est posé ici parce que l'étape `Supervisor::email.contact` le lit
	 * pendant `build()`, y compris à la création, où la personne n'encadre encore aucune formation.
	 */
	public static function getCreateElement(\structure\Structure $eStructure = new \structure\Structure()): Supervisor {

		return new Supervisor([
			'community' => $eStructure,
			'status' => Supervisor::ACTIVE,
			'coursesContact' => 0
		]);

	}

	/**
	 * Les encadrants d'un groupe, ou de l'équipe pour un groupe vide, par nom, chacun avec ce que
	 * ses formations disent de lui (`fillCourses()`).
	 */
	public static function getByCommunity(\structure\Structure $eStructure): \Collection {

		$cSupervisor = Supervisor::model()
			->select(Supervisor::getSelection())
			->whereCommunity($eStructure->empty() ? NULL : $eStructure)
			->sort(['name' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		self::fillCourses($cSupervisor);
		self::fillStates($eStructure, $cSupervisor);

		return $cSupervisor;

	}

	/**
	 * Pose sur chaque encadrant le nombre de formations qu'il encadre (`courses`) et, parmi elles,
	 * de celles dont il est le contact (`coursesContact`), par un seul compte groupé sur les
	 * liaisons : le premier ferme la suppression à l'écran, le second est lu par l'étape
	 * `Supervisor::email.contact`. Le compte groupé ne rend aucune ligne pour un encadrant sans
	 * formation : son zéro se pose ici, il ne se lit pas dans la requête.
	 */
	public static function fillCourses(\Collection $cSupervisor): void {

		if($cSupervisor->empty()) {
			return;
		}

		$cStaffCount = Staff::model()
			->select([
				'supervisor',
				'courses' => new \Sql('COUNT(*)', 'int'),
				'coursesContact' => new \Sql('SUM(contact)', 'int')
			])
			->whereSupervisor('IN', $cSupervisor)
			->group('supervisor')
			->getCollection(index: 'supervisor');

		foreach($cSupervisor as $eSupervisor) {

			if($cStaffCount->offsetExists($eSupervisor['id'])) {
				$eSupervisor['courses'] = $cStaffCount[$eSupervisor['id']]['courses'];
				$eSupervisor['coursesContact'] = $cStaffCount[$eSupervisor['id']]['coursesContact'];
			} else {
				$eSupervisor['courses'] = 0;
				$eSupervisor['coursesContact'] = 0;
			}

		}

	}

	/**
	 * Les personnes actives du réseau d'une formation qui ne l'encadrent pas encore, par nom et
	 * indexées par leur identifiant : celles qu'on peut lui ajouter (`Staff::supervisor.owned`). C'est
	 * la seule lecture que le statut filtre : une personne désactivée n'est plus proposée, et reste sur
	 * les formations qu'elle encadre, leur fiche, leur feuille d'émargement et leurs e-mails. Deux
	 * requêtes et non un anti-join, dont la sélection porterait `community` des deux côtés ; la liste
	 * écartée est bornée par les encadrants d'une seule formation.
	 */
	public static function getForCourse(Course $eCourse): \Collection {

		$eCourse->expects(['community']);

		$taken = Staff::model()
			->whereCourse($eCourse)
			->getColumn('supervisor')
			->getIds();

		return Supervisor::model()
			->select(Supervisor::getSelection())
			->whereCommunity($eCourse['community']->empty() ? NULL : $eCourse['community'])
			->whereStatus(Supervisor::ACTIVE)
			->whereId('NOT IN', $taken, if: $taken !== [])
			->sort(['name' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Les membres du réseau d'une formation qui peuvent en devenir encadrants sans fiche saisie à la
	 * main (décidé le 2026-11-26) : présents, d'une adhésion active, dont le rôle porte Formations en
	 * « Encadrement » ou en « Complet », et qui n'ont encore aucune fiche dans le réseau, ni liée à
	 * leur compte ni à leur adresse, pour ne jamais en créer une seconde. Chacun est la fiche qu'il
	 * recevra, à créer, indexée par son compte et rangée par nom : son nom et son adresse sont ceux du
	 * compte, auquel elle se relie si l'adresse est vérifiée, son rôle habituel le nom de son rôle dans le réseau, que le panneau propose comme rôle
	 * dans la formation. Seul un réseau a des membres qui encadrent ses formations.
	 */
	public static function getMembersForCourse(Course $eCourse): \Collection {

		$eCourse->expects(['community']);

		if($eCourse->isNetwork() === FALSE) {
			return new \Collection();
		}

		$eStructure = $eCourse['community'];

		$cRole = \structure\Role::model()
			->select(['id', 'name'])
			->whereStructure($eStructure)
			->whereLearning('IN', [\structure\Role::LIMITED, \structure\Role::FULL])
			->getCollection(index: 'id');

		if($cRole->empty()) {
			return new \Collection();
		}

		$cMember = \structure\Member::model()
			->select([
				'role',
				'user' => ['firstName', 'lastName', 'email', 'status']
			])
			->whereStructure($eStructure)
			->whereStatus(\structure\Member::IN)
			->whereStructureStatus(\structure\Member::ACTIVE)
			->whereRole('IN', $cRole)
			->getCollection();

		$cSupervisorTaken = Supervisor::model()
			->select(['user', 'email'])
			->whereCommunity($eStructure)
			->getCollection();

		$usersTaken = [];
		$emailsTaken = [];

		foreach($cSupervisorTaken as $eSupervisorTaken) {

			if($eSupervisorTaken['user']->notEmpty()) {
				$usersTaken[] = $eSupervisorTaken['user']['id'];
			}

			if($eSupervisorTaken['email'] !== NULL) {
				$emailsTaken[] = mb_strtolower($eSupervisorTaken['email']);
			}

		}

		$cSupervisor = new \Collection();

		foreach($cMember as $eMember) {

			$eUser = $eMember['user'];

			if(
				$eUser['status'] !== \user\User::ACTIVE or
				in_array($eUser['id'], $usersTaken, TRUE) or
				($eUser['email'] !== NULL and in_array(mb_strtolower($eUser['email']), $emailsTaken, TRUE))
			) {
				continue;
			}

			// Le compte se relie à la création, par l'adresse vérifiée (`prepareUser()`) : un membre
			// dont l'adresse n'est pas vérifiée reçoit une fiche sans compte, comme une fiche saisie.
			$eSupervisor = self::getCreateElement($eStructure);
			$eSupervisor['user'] = $eUser;
			$eSupervisor['name'] = ($eUser['firstName'] === NULL) ? $eUser['lastName'] : $eUser['firstName'].' '.$eUser['lastName'];
			$eSupervisor['email'] = $eUser['email'];
			$eSupervisor['role'] = $cRole[$eMember['role']['id']]['name'];

			$cSupervisor[$eUser['id']] = $eSupervisor;

		}

		return $cSupervisor->sort(['name' => SORT_ASC]);

	}

	/**
	 * Le membre que le panneau d'ajout a choisi (`user-<compte>`), relu dans la liste que le serveur
	 * calcule et jamais pris de l'envoi : un compte posté qui n'y est pas ne désigne personne.
	 */
	public static function getMemberPosted(Course $eCourse, ?string $posted): Supervisor {

		if(
			$posted === NULL or
			preg_match('/^user-([0-9]+)$/', $posted, $match) !== 1
		) {
			return new Supervisor();
		}

		$cSupervisor = self::getMembersForCourse($eCourse);

		return $cSupervisor->offsetExists((int)$match[1]) ? $cSupervisor[(int)$match[1]] : new Supervisor();

	}

	/**
	 * La personne à qui s'adresser pour une formation, que l'onglet de ses encadrants et les e-mails
	 * aux stagiaires d'une date nomment (`DateEnrollmentLib::getMails()`) : celle de la ligne contact, sinon le
	 * contact de son réseau, sinon un élément vide. Une personne désactivée reste le contact qu'elle
	 * était : le statut ne se lit pas ici.
	 */
	public static function getContactByCourse(Course $eCourse): Supervisor {

		$eCourse->expects(['community']);

		$eStaff = Staff::model()
			->select([
				'supervisor' => ['name', 'email']
			])
			->whereCourse($eCourse)
			->whereContact(TRUE)
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->get();

		if($eStaff->empty()) {
			return self::getContactByCommunity($eCourse['community']);
		}

		return $eStaff['supervisor'];

	}

	/**
	 * Le contact d'un réseau, ou de l'équipe pour un groupe vide : la personne qui en porte la marque,
	 * qu'elle encadre ou non la formation qui la lit. Un élément vide quand le réseau n'en a pas.
	 */
	public static function getContactByCommunity(\structure\Structure $eStructure): Supervisor {

		return Supervisor::model()
			->select(['id', 'name', 'email'])
			->whereCommunity($eStructure->empty() ? NULL : $eStructure)
			->whereContact(TRUE)
			->sort(['id' => SORT_ASC])
			->get();

	}

	/**
	 * Un réseau a au plus un contact : l'encadrant qui le devient le retire à celui qui l'était, dans
	 * la même transaction, pour que deux enregistrements simultanés ne laissent jamais deux contacts.
	 * `contact` s'écrit au modèle avec `FALSE` par défaut : un encadrant construit sans lui, comme
	 * celui que crée le panneau d'une formation, n'est pas contact.
	 */
	public static function create(Supervisor $e): void {

		$e->expects(['community']);
		$e->add(['contact' => FALSE]);

		self::prepareUser($e);

		Supervisor::model()->beginTransaction();

			parent::create($e);

			if($e['contact']) {
				self::removeOtherContact($e);
			}

		Supervisor::model()->commit();

	}

	/**
	 * Une adresse changée ou une fiche désactivée annulent l'invitation au réseau partie à l'adresse
	 * d'avant (`cancelInvite()`) : la personne qu'elle désignait n'est plus celle de la fiche, ou le
	 * réseau ne la propose plus.
	 */
	public static function update(Supervisor $e, array $properties): void {

		Supervisor::model()->beginTransaction();

			// Le compte ne se recalcule que sur une adresse changée, parce que le formulaire de la fiche
			// renvoie toujours l'adresse : la personne qui change celle de son compte serait sinon déliée
			// au premier enregistrement de sa fiche. L'adresse comparée se lit sous verrou, pour que deux
			// enregistrements simultanés ne recalculent pas le compte sur la même adresse ancienne.
			$eSupervisorBefore = Supervisor::model()
				->select(['id', 'email', 'status', 'community'])
				->whereId($e['id'])
				->getForUpdate();

			if(
				in_array('email', $properties, TRUE) and
				$eSupervisorBefore['email'] !== $e['email']
			) {
				self::prepareUser($e);
				$properties[] = 'user';
				self::cancelInvite($eSupervisorBefore);
			} else if(
				in_array('status', $properties, TRUE) and
				$e['status'] === Supervisor::INACTIVE
			) {
				self::cancelInvite($eSupervisorBefore);
			}

			parent::update($e, $properties);

			if(
				in_array('contact', $properties, TRUE) and
				$e['contact']
			) {
				$e->expects(['community']);
				self::removeOtherContact($e);
			}

		Supervisor::model()->commit();

	}

	/**
	 * Un encadrant rattaché à une formation ne se supprime pas : ses liaisons désigneraient une
	 * personne disparue, sur des fiches publiées. Il se retire d'abord de chacune de ses formations.
	 *
	 * Aucune clé étrangère ne relie `learningStaff.supervisor` à la personne : ce sont deux verrous qui
	 * tiennent le contrôle et la suppression ensemble. Celui de la personne fait attendre ce qui la
	 * rattache en parallèle (`StaffLib::create()`, qui la relit sous verrou), et la lecture de ses
	 * liaisons est verrouillante parce qu'une lecture simple rendrait l'instantané de la transaction
	 * (REPEATABLE READ), pris avant l'attente : une liaison validée entre-temps n'y serait pas.
	 */
	public static function delete(Supervisor $e): void {

		Supervisor::model()->beginTransaction();

			Supervisor::model()
				->whereId($e)
				->getForUpdate();

			$eStaff = Staff::model()
				->whereSupervisor($e)
				->getForUpdate();

			// Une date passée garde la personne qui l'a animée, même retirée depuis de la formation.
			$eDate = Date::model()
				->whereSupervisor($e)
				->getForUpdate();

			// Pas de `return` avant le `commit()` : il laisserait le compteur de transactions à 1 et le
			// COMMIT ne partirait jamais.
			if($eStaff->notEmpty()) {
				Supervisor::fail('deleteLinked');
			} else if($eDate->notEmpty()) {
				Supervisor::fail('deleteAnimates');
			} else {
				self::cancelInvite($e);
				parent::delete($e);
			}

		Supervisor::model()->commit();

	}

	/**
	 * Le compte Ouvretaferme qui a l'adresse de la fiche au moment où elle est posée, ou aucun. Un compte dont l'adresse
	 * n'est pas vérifiée ne se relie pas : celui qui crée un compte à l'adresse d'un formateur
	 * deviendrait sinon ce formateur, sans jamais avoir reçu un e-mail à cette adresse.
	 */
	private static function prepareUser(Supervisor $e): void {

		$e->expects(['email']);

		$e['user'] = ($e['email'] === NULL)
			? new \user\User()
			: \user\User::model()
				->select('id')
				->whereEmail($e['email'])
				->whereVerified(TRUE)
				->whereStatus(\user\User::ACTIVE)
				->get();

	}

	/**
	 * À la connexion d'un compte vérifié, les fiches qui ont son adresse et ne désignent encore aucun
	 * compte le prennent, dans tous les réseaux : la personne est formatrice là où on l'a saisie. Un
	 * compte non vérifié n'en prend aucune (`prepareUser()`). « Rejoindre les encadrants » borne le
	 * geste au réseau de la page (`$eStructure`) : il ne fait que ce qu'il dit. Écriture de masse, donc
	 * un tableau.
	 */
	public static function attachByUser(\user\User $eUser, \structure\Structure $eStructure = new \structure\Structure()): void {

		$eUser->expects(['email', 'verified']);

		if(
			$eUser['email'] === NULL or
			$eUser['verified'] === FALSE
		) {
			return;
		}

		Supervisor::model()
			->whereEmail($eUser['email'])
			->whereUser(NULL)
			->whereCommunity($eStructure, if: $eStructure->notEmpty())
			->update(['user' => $eUser]);

	}

	/**
	 * Le compte connecté, vérifié et membre du réseau au rôle d'encadrement, a une fiche active du
	 * réseau à son adresse, encore sans compte, placée sur une formation au moins : « Rejoindre les
	 * encadrants » la lui relie (`attachByUser()`). Le geste ne parait qu'à ce compte.
	 */
	public static function hasJoinable(\structure\Structure $eStructure, \user\User $eUser): bool {

		$eUser->expects(['email', 'verified']);

		if(
			$eUser['email'] === NULL or
			$eUser['verified'] === FALSE or
			$eStructure->getMember()->isRole('learning', \structure\Role::LIMITED) === FALSE
		) {
			return FALSE;
		}

		return self::applyJoinable(Supervisor::model(), $eStructure, $eUser['email'])->exists();

	}

	/**
	 * Le compte connecté, non vérifié, a une fiche que la vérification de son adresse lui ferait
	 * rejoindre : la page lui dit de vérifier son adresse plutôt que de lui offrir le geste.
	 */
	public static function hasJoinableUnverified(\structure\Structure $eStructure, \user\User $eUser): bool {

		$eUser->expects(['email', 'verified']);

		if(
			$eUser['email'] === NULL or
			$eUser['verified'] or
			$eStructure->getMember()->isRole('learning', \structure\Role::LIMITED) === FALSE
		) {
			return FALSE;
		}

		return self::applyJoinable(Supervisor::model(), $eStructure, $eUser['email'])->exists();

	}

	private static function applyJoinable(SupervisorModel $mSupervisor, \structure\Structure $eStructure, string $email): SupervisorModel {

		return $mSupervisor
			->whereCommunity($eStructure)
			->whereEmail($email)
			->whereUser(NULL)
			->whereStatus(Supervisor::ACTIVE)
			->where(new StaffModel()
				->whereSupervisor(new \Sql('m1.id'))
				->existsSql());

	}

	/**
	 * L'état de chaque fiche d'un réseau dans ce réseau (`state`), un seul, du plus fort au plus faible
	 * : désactivée, invitée sans être encore membre (`eInvite` posé), hors du réseau, membre sans le
	 * rôle qui ouvre les inscrits (`eMember` posé, que l'administrateur change), membre dont la fiche
	 * n'a pas encore de compte. `NULL` quand rien n'attend. La lecture part des adhésions présentes du
	 * réseau vers leurs comptes, jamais d'une adresse vers un compte : l'équipe n'apprend rien d'un
	 * compte qui n'est pas de son réseau, ni s'il a vérifié son adresse. Hors d'un réseau, aucun état.
	 */
	public static function fillStates(\structure\Structure $eStructure, \Collection $cSupervisor): void {

		if(
			$eStructure->empty() or
			$eStructure->isNetwork() === FALSE
		) {
			$cSupervisor->setColumn('state', NULL);
			return;
		}

		$cMember = \structure\Member::model()
			->select(\structure\Member::getSelection())
			->whereStructure($eStructure)
			->whereStatus(\structure\Member::IN)
			->whereStructureStatus(\structure\Member::ACTIVE)
			->whereUser('!=', NULL)
			->getCollection();

		$membersByUser = [];
		$membersByEmail = [];

		foreach($cMember as $eMember) {

			$membersByUser[$eMember['user']['id']] = $eMember;

			if($eMember['user']['email'] !== NULL) {
				$membersByEmail[mb_strtolower($eMember['user']['email'])] = $eMember;
			}

		}

		$invitesByEmail = [];

		// Seule l'invitation au rôle Encadrant est celle de la fiche, que « Renvoyer l'invitation » renvoie
		// (`getInvite()`) : celle qu'un administrateur a posée à un autre rôle ne se touche pas.
		$eRole = \structure\RoleLib::getOne($eStructure, 'supervisor');

		foreach(\structure\InviteLib::getWaitingAddressedByStructure($eStructure) as $eInvite) {

			if($eInvite['memberRole']->is($eRole)) {
				$invitesByEmail[mb_strtolower($eInvite['email'])] = $eInvite;
			}

		}

		foreach($cSupervisor as $eSupervisor) {

			$email = ($eSupervisor['email'] === NULL) ? NULL : mb_strtolower($eSupervisor['email']);

			if($eSupervisor['user']->notEmpty()) {
				$eMember = $membersByUser[$eSupervisor['user']['id']] ?? new \structure\Member();
			} else if($email !== NULL) {
				$eMember = $membersByEmail[$email] ?? new \structure\Member();
			} else {
				$eMember = new \structure\Member();
			}

			$eSupervisor['eInvite'] = ($email === NULL) ? new \structure\Invite() : ($invitesByEmail[$email] ?? new \structure\Invite());
			$eSupervisor['eMember'] = $eMember;

			if($eSupervisor['status'] === Supervisor::INACTIVE) {
				$eSupervisor['state'] = Supervisor::STATE_INACTIVE;
			} else if($eMember->empty() and $eSupervisor['eInvite']->notEmpty()) {
				$eSupervisor['state'] = Supervisor::STATE_INVITED;
			} else if($eMember->empty()) {
				$eSupervisor['state'] = Supervisor::STATE_OUTSIDE;
			} else if($eMember->isRole('learning', \structure\Role::LIMITED) === FALSE and $eMember->isRole('learning', \structure\Role::FULL) === FALSE) {
				$eSupervisor['state'] = Supervisor::STATE_NO_ACCESS;
			} else if($eSupervisor['user']->empty()) {
				$eSupervisor['state'] = Supervisor::STATE_NOT_JOINED;
			} else {
				$eSupervisor['state'] = NULL;
			}

		}

	}

	/**
	 * L'invitation au réseau d'une fiche, au seul rôle Encadrant du réseau, à la seule adresse de la
	 * fiche, et qui expire (décidé le 2026-12-10) : rien de tout cela ne se lit dans l'envoi. Une
	 * fiche sans adresse ne s'invite pas, une invitation sans adresse vaudrait pour qui ouvre le lien.
	 * Le rôle est seul dans `cRole`, où `Invite::memberRole.check` le cherche.
	 */
	public static function getInviteElement(Supervisor $eSupervisor): \structure\Invite {

		$eSupervisor->expects(['community']);

		$eRole = \structure\RoleLib::getOne($eSupervisor['community'], 'supervisor');

		return new \structure\Invite([
			'structure' => $eSupervisor['community'],
			'type' => \structure\Invite::MEMBER,
			'memberRole' => $eRole,
			'cRole' => $eRole->empty() ? new \Collection() : new \Collection([$eRole['id'] => $eRole]),
			'member' => new \structure\Member()
		]);

	}

	/**
	 * Une personne qui a fait partie du réseau, partie ou retirée, ne revient que par son
	 * administrateur (décidé le 2026-12-10) : la base garde la même trace des deux départs. Sa fiche du
	 * réseau se cherche par l'adresse, et par le compte à cette adresse, une fiche née d'une adhésion
	 * n'ayant pas d'adresse.
	 */
	public static function isFormer(\structure\Structure $eStructure, string $email): bool {

		$eUser = \user\UserLib::getByEmail($email, ['id']);

		$mPerson = \network\Person::model()
			->whereCommunity($eStructure)
			->whereStatus(\network\Person::INACTIVE);

		if($eUser->empty()) {
			return $mPerson->whereEmail($email)->exists();
		}

		return $mPerson
			->or(
				fn() => $this->whereEmail($email),
				fn() => $this->whereUser($eUser)
			)
			->exists();

	}

	/**
	 * L'invitation en attente au rôle Encadrant à l'adresse de la fiche, que « Renvoyer l'invitation »
	 * renvoie et que `cancelInvite()` annule. Une invitation à un autre rôle, qu'un administrateur a
	 * posée à la même adresse, ne se touche pas.
	 */
	public static function getInvite(Supervisor $eSupervisor): \structure\Invite {

		$eSupervisor->expects(['email', 'community']);

		if(
			$eSupervisor['email'] === NULL or
			$eSupervisor['community']->empty()
		) {
			return new \structure\Invite();
		}

		$eInvite = \structure\InviteLib::getPendingByEmail($eSupervisor['community'], $eSupervisor['email']);
		$eRole = \structure\RoleLib::getOne($eSupervisor['community'], 'supervisor');

		if(
			$eInvite->empty() or
			$eRole->empty() or
			$eInvite['memberRole']->is($eRole) === FALSE
		) {
			return new \structure\Invite();
		}

		return $eInvite;

	}

	/**
	 * La fiche ne désigne plus la personne invitée : adresse changée, fiche désactivée ou supprimée,
	 * personne retirée de sa dernière formation. L'invitation en attente au rôle Encadrant à
	 * l'adresse d'avant s'annule, elle seule, sauf quand une autre fiche active du réseau, placée sur
	 * une formation, porte la même adresse : rien n'interdit deux fiches à une adresse, et
	 * l'invitation vaut alors pour l'autre.
	 */
	public static function cancelInvite(Supervisor $eSupervisor): void {

		$eInvite = self::getInvite($eSupervisor);

		if(
			$eInvite->empty() or
			self::hasOtherInvited($eSupervisor)
		) {
			return;
		}

		\structure\InviteLib::delete($eInvite);

	}

	private static function hasOtherInvited(Supervisor $eSupervisor): bool {

		return Supervisor::model()
			->whereCommunity($eSupervisor['community'])
			->whereEmail($eSupervisor['email'])
			->whereId('!=', $eSupervisor['id'])
			->whereStatus(Supervisor::ACTIVE)
			->where(new StaffModel()
				->whereSupervisor(new \Sql('m1.id'))
				->existsSql())
			->exists();

	}

	/**
	 * L'invitation au réseau d'une fiche, au rôle Encadrant, que portent « Inviter au réseau »,
	 * « Renvoyer l'invitation » et « Ajouter et inviter au réseau ». Le réseau est celui de la fiche,
	 * le rôle, l'adresse et l'expiration sont écrits ici, jamais postés. Rend l'invitation à envoyer,
	 * neuve, ou celle qui attend déjà à cette adresse, à renvoyer, et rien après un refus :
	 * - une fiche désactivée ou sans adresse ne s'invite pas, ni un réseau sans rôle Encadrant ;
	 * - une personne qui a fait partie du réseau ne revient que par son administrateur
	 *   (`isFormer()`), avant toute écriture : `InviteLib::create()` rend sa fiche du réseau active
	 *   (`\network\PersonLib::restoreByInvite()`), et avec elle tout ce qu'elle encadrait.
	 */
	public static function prepareInvite(Supervisor $e): \structure\Invite {

		$e->expects(['community', 'email', 'status']);

		if(
			$e['community']->empty() or
			$e['community']->isNetwork() === FALSE
		) {
			throw new \NotExpectedAction('Not a network');
		}

		if($e['status'] !== Supervisor::ACTIVE) {
			Supervisor::fail('invite.inactive');
			return new \structure\Invite();
		}

		if($e['email'] === NULL) {
			Supervisor::fail('invite.noEmail');
			return new \structure\Invite();
		}

		$eInvite = self::getInviteElement($e);

		if($eInvite['memberRole']->empty()) {
			Supervisor::fail('invite.noRole');
			return new \structure\Invite();
		}

		if(
			$e['community']->canManage() === FALSE and
			self::isFormer($e['community'], $e['email'])
		) {
			Supervisor::fail('invite.former');
			return new \structure\Invite();
		}

		// Déjà membre, la personne n'a rien à accepter : « Ajouter et inviter » ajoute seulement.
		$eUser = \user\UserLib::getByEmail($e['email'], ['id']);

		if(
			$eUser->notEmpty() and
			\structure\Member::model()
				->whereUser($eUser)
				->whereStructure($e['community'])
				->whereStatus(\structure\Member::IN)
				->exists()
		) {
			return new \structure\Invite();
		}

		$eInvitePending = self::getInvite($e);

		if($eInvitePending->notEmpty()) {
			return $eInvitePending;
		}

		// Une invitation expirée compte encore pour l'étape `duplicate` de `build()` jusqu'à son
		// nettoyage, sept jours plus tard (`InviteLib::clean()`) : celle du rôle Encadrant à cette
		// adresse se retire, la nouvelle la remplace.
		$cInviteExpired = \structure\Invite::model()
			->select(\structure\Invite::getSelection())
			->whereType(\structure\Invite::MEMBER)
			->whereStructure($e['community'])
			->whereEmail($e['email'])
			->whereMemberRole($eInvite['memberRole'])
			->whereStatus(\structure\Invite::PENDING)
			->whereExpiresAt('<', \Clock::date())
			->getCollection();

		foreach($cInviteExpired as $eInviteExpired) {
			\structure\InviteLib::delete($eInviteExpired);
		}

		$eInvite->build(['memberRole', 'email', 'limit', 'expiresAt'], [
			'memberRole' => $eInvite['memberRole']['id'],
			'email' => $e['email'],
			'expiresAt' => date('Y-m-d', \Clock::shift('+'.LearningSetting::SUPERVISOR_INVITE_DAYS.' days'))
		], new \PropertyList('create'));

		return $eInvite;

	}

	/**
	 * Envoie l'invitation que `prepareInvite()` a rendue : la renvoie quand elle attend déjà, la crée
	 * sinon.
	 */
	public static function invite(\structure\Invite $eInvite): void {

		// Une personne déjà membre n'a pas d'invitation.
		if($eInvite->empty()) {
			return;
		}

		// L'invitation lue en base existe, la neuve pas encore.
		if($eInvite->exists()) {

			if($eInvite->acceptResend() === FALSE) {
				Supervisor::fail('invite.expired');
				return;
			}

			\structure\InviteLib::resend($eInvite);
			return;

		}

		\structure\InviteLib::create($eInvite);

	}

	/**
	 * À la fermeture d'un compte, ses fiches ne le désignent plus et restent au réseau. Écriture de
	 * masse, donc un tableau.
	 */
	public static function detachByUser(\user\User $eUser): void {

		Supervisor::model()
			->whereUser($eUser)
			->update(['user' => NULL]);

	}

	/**
	 * Écriture de masse, donc un tableau et non l'élément : `update()` borne à l'`id` de l'élément
	 * qu'on lui passe (`Module::getUpdateCondition()`). L'équipe Ouvretaferme compte pour un réseau,
	 * celui dont `community` est vide.
	 */
	private static function removeOtherContact(Supervisor $e): void {

		Supervisor::model()
			->whereCommunity($e['community']->empty() ? NULL : $e['community'])
			->whereId('!=', $e['id'])
			->whereContact(TRUE)
			->update(['contact' => FALSE]);

	}

}
?>
