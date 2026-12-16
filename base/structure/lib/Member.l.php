<?php
namespace structure;

class MemberLib extends MemberCrud {

	use \Notifiable;

	/**
	 * L'élément que le membre regardait la dernière fois dans une liste (catégorie, catalogue, compte
	 * bancaire, exercice). Il vit en redis sans échéance, et sa perte au redémarrage est acceptée : le
	 * prochain clic le repose. Seul son identifiant est gardé, chaque lecteur le cherche dans ce qu'il
	 * a chargé, puisque rien ne garantit qu'il désigne encore une ligne qui existe.
	 */
	const VIEWS_CACHED = ['viewSellingCategoryCurrent', 'viewShopCatalogCurrent', 'viewAccountingBankAccount', 'viewAccountingYear'];

	private static array $cMemberOnline = [];
	private static array $eMemberVisitor = [];
	private static array $viewsCached = [];


	public static function getPropertiesUpdate(?string $origin = NULL): \Closure|array {

		// L'API agit pour la structure et non pour un membre connecté : canUpdateRole(), qui interdit
		// de modifier son propre rôle, y renverrait toujours FALSE.
		if($origin === 'api') {
			return ['role'];
		}

		return function(Member $e) {

			if($e->assertUpdateRole() === FALSE) {
				return [];
			} else {
				return ['role'];
			}

		};

	}

	public static function getOnline(): \Collection {
		return self::restrictScopes(self::restrictSession(self::restrictHost(self::getActiveByUser(\user\ConnectionLib::getOnline()))));
	}

	// Une session ouverte par le formulaire signé d'une autre instance ne sert que les structures qu'il nomme
	// (`\user\RemoteLoginLib::restrictStructures()`), et un appel de l'API que celle de son jeton
	// (`\user\ConnectionLib::restrictToken()`), restreintes après le cache pour la raison de `restrictHost()`.
	private static function restrictSession(\Collection $cMember): \Collection {

		$structures = \user\ConnectionLib::getRestrictedStructures();

		if($structures === NULL) {
			return $cMember;
		}

		return $cMember->find(fn(Member $eMember) => in_array($eMember['structure']['id'], $structures, TRUE));

	}

	/**
	 * Sous un jeton de l'API, chaque adhésion porte une copie de son rôle ramenée aux scopes du jeton
	 * (`RoleLib::restrictByScopes()`), et celle dont le rôle n'ouvre plus aucun droit ne compte pas : `isMember()` et
	 * `canWrite()` disent « est membre », et un jeton qui ne porte rien du rôle ne fait pas de sa personne un membre,
	 * sauf d'un administrateur, qui garde la gestion sous tout scope (`RoleLib::opensAnyRight()`).
	 * Une copie de l'adhésion, jamais l'élément du cache, que lit le web dans le même processus.
	 */
	private static function restrictScopes(\Collection $cMember): \Collection {

		$scopes = \user\ConnectionLib::getRestrictedScopes();

		if($scopes === NULL) {
			return $cMember;
		}

		$cMemberRestricted = new \Collection();

		foreach($cMember as $key => $eMember) {

			if($eMember['role']->empty()) {
				continue;
			}

			$eRole = RoleLib::restrictByScopes($eMember['role'], $scopes);

			if(RoleLib::opensAnyRight($eRole) === FALSE) {
				continue;
			}

			$eMemberRestricted = clone $eMember;
			$eMemberRestricted['role'] = $eRole;

			$cMemberRestricted[$key] = $eMemberRestricted;

		}

		return $cMemberRestricted;

	}

	// Un hôte qui ne sert qu'un type de structure restreint les adhésions après le cache, jamais dedans : un même
	// processus peut rendre une page de www puis une page de cet hôte, et lirait sinon les adhésions de l'autre.
	// Une installation qui n'en sert aucun n'a pas d'observateur, et garde toutes les adhésions.
	private static function restrictHost(\Collection $cMember): \Collection {

		if(StructureSetting::hasCommercialisationApp()) {
			return self::notify('restrictOnline', $cMember)[0] ?? $cMember;
		} else {
			return $cMember;
		}

	}

	/**
	 * La personne en ligne ouvre tout réseau et tout groupe de formation actif (`getVisitor()`). Un compte qui les ouvre
	 * passe le défi de connexion des administrateurs du site, et le bac à sable, qui n'en a aucun
	 * (`UserSetting::acceptAdmin()`), n'ouvre rien.
	 */
	public static function isVisitorOnline(): bool {

		$eUser = \user\ConnectionLib::getOnline();

		return (
			$eUser->notEmpty() and
			in_array($eUser['id'], StructureSetting::$visitorUsers, TRUE) and
			\user\ConnectionLib::isSuper()
		);

	}

	/**
	 * L'adhésion qu'un compte de `StructureSetting::$visitorUsers` tient d'un réseau ou d'un groupe de formation actif,
	 * que `Structure::getMember()` rend à la place de `$eMember`, son adhésion réelle : le rôle d'administrateur du
	 * groupe, qu'il en soit membre ou non (`Member::isVisitor()`). Sans adhésion, elle n'a pas de ligne en base ; avec
	 * une adhésion d'un rôle moindre, c'est une copie de sa ligne qui porte ce rôle, l'élément de `getOnline()` gardant
	 * le rôle réel pour les autres lecteurs. Les listes de membres, les compteurs et les destinataires des notifications
	 * se lisent en SQL, sur le rôle réel, et ni le rôle prêté ni une adhésion sans ligne ne s'écrivent (`checkWritten()`).
	 *
	 * Elle ne vaut que pour la personne en ligne : une clé d'API pose en ligne le compte d'API, un jeton obtenu par
	 * OAuth sa personne (`ApiData::getUserActing()`), et l'une comme l'autre ne sert que si `authorized()` a d'abord lu
	 * en SQL l'adhésion réelle de cette personne. Un hôte qui restreint les adhésions la restreint comme les autres, et
	 * chaque requête qui la lit s'inscrit au journal de l'administration. Une adhésion réelle déjà administratrice est
	 * rendue telle quelle.
	 */
	public static function getVisitor(Structure $eStructure, Member $eMember): Member {

		if(
			self::isVisitorOnline() === FALSE or
			$eMember->isAdmin()
		) {
			return $eMember;
		}

		$eUser = \user\ConnectionLib::getOnline();

		// Indexée par compte puis par structure : un même processus en lit plusieurs (tests, scripts). `visit()` et
		// `setView()` écrivent sur l'élément rendu, puis le relisent par `getMember()` dans la même requête.
		$eMemberVisitor = self::$eMemberVisitor[$eUser['id']][$eStructure['id']] ??= self::buildVisitor($eUser, $eStructure, $eMember);

		if($eMemberVisitor->empty()) {
			return $eMember;
		}

		$eMemberVisitor = self::restrictHost(new \Collection([$eStructure['id'] => $eMemberVisitor]))[$eStructure['id']] ?? new Member();

		if($eMemberVisitor->isVisitor()) {
			\user\AdminLogLib::recordVisit($eUser);
		}

		return $eMemberVisitor;

	}

	/**
	 * `getMember()` s'appelle sur toute sélection de la structure, l'identifiant seul compris : le type et le statut se
	 * relisent quand l'élément ne les porte pas, comme `Structure::producerType()`.
	 */
	private static function buildVisitor(\user\User $eUser, Structure $eStructure, Member $eMember): Member {

		$properties = ['id', 'type', 'communityType', 'status'];

		$eStructureVisited = array_all($properties, fn(string $property) => $eStructure->offsetExists($property))
			? new Structure($eStructure->extracts($properties))
			: StructureLib::getById($eStructure['id'], $properties);

		if(
			$eStructureVisited->empty() or
			$eStructureVisited['status'] !== Structure::ACTIVE or
			($eStructureVisited->isNetwork() or $eStructureVisited->isEducation()) === FALSE
		) {
			return new Member();
		}

		// Une copie, jamais l'élément de `getOnline()` : le sélecteur de structures, les favoris et la cloche le lisent
		// aussi, et y verraient le rôle prêté.
		if($eMember->notEmpty()) {

			$eMemberElevated = clone $eMember;
			$eMemberElevated['role'] = RoleLib::getOne($eStructureVisited, 'admin');
			$eMemberElevated['isElevated'] = TRUE;

			return $eMemberElevated;

		}

		// Chaque propriété à sa valeur par défaut, comme un membre arrivé du jour : les écrans lisent les préférences
		// d'affichage sur l'adhésion (`Structure::getView()`).
		$values = [];

		foreach(Member::model()->getProperties() as $property) {
			$values[$property] = Member::model()->getDefaultValue($property);
		}

		return new Member([
			'id' => NULL,
			'user' => $eUser,
			'structure' => $eStructureVisited,
			'role' => RoleLib::getOne($eStructureVisited, 'admin'),
			'createdAt' => NULL,
		] + $values);

	}

	/**
	 * Une adhésion sans `id` ne s'écrit pas : `update()` ne borne l'écriture à une ligne que par l'`id` de l'élément,
	 * toute la table sans lui, et l'adhésion d'un visiteur n'en a pas (`getVisitor()`). Celle d'un membre que la liste
	 * élève a sa ligne, mais son rôle est prêté : il ne s'écrit pas, et rien ne se décide sur lui.
	 */
	private static function checkWritten(Member $e, array $properties): void {

		if($e->exists() === FALSE) {
			throw new \NotExpectedAction('Membership without a row in the database');
		}

		if(
			$e->isVisitor() and
			in_array('role', $properties, TRUE)
		) {
			throw new \NotExpectedAction('Membership role lent by the visitor list');
		}

	}

	/**
	 * Les adhésions actives d'une personne, lues une fois par requête : celles de la personne en ligne, ou sous l'API
	 * celles de la personne du jeton de la caisse mobile (`Structure::getMemberBy()`). Indexé par personne : un même
	 * processus en lit plusieurs (API, tests, scripts CLI), et un cache à une seule entrée rendrait à chacune les
	 * adhésions de la première.
	 */
	public static function getActiveByUser(\user\User $eUser): \Collection {

		$user = $eUser->empty() ? 0 : $eUser['id'];

		// Les adhésions du compte, bornées par `getByUser()`, et le rôle de chacune, que `Member::getSelection()` lit sur
		// la structure de l'adhésion
		return self::$cMemberOnline[$user] ??= self::getByUser($eUser);

	}

	/**
	 * Les identifiants des structures où la personne a une adhésion active (`getActiveByUser()`).
	 *
	 * @return int[]
	 */
	public static function getStructureIdsByUser(\user\User $eUser): array {
		return array_map(intval(...), self::getActiveByUser($eUser)->getKeys());
	}

	/**
	 * Les favorites en tête du sélecteur de structure, dans l'ordre de l'accueil : par type
	 * (`StructureLib::sortTypes()`), puis dans l'ordre de la collection.
	 *
	 * La courante reste visible et compte dans `$number` (arbitrage du 2026-11-15) : non favorite, elle garde
	 * une place pour ouvrir les récentes ; favorite au-delà de la limite, elle reste à sa place et la dernière
	 * autre favorite sort.
	 */
	public static function getFavorite(Structure $eStructureCurrent, \Collection $ccStructure, int $number): \Collection {

		$cMember = self::getOnline();

		$hasCurrent = (
			$ccStructure->offsetExists($eStructureCurrent['type']) and
			$ccStructure[$eStructureCurrent['type']]->offsetExists($eStructureCurrent['id'])
		);

		// Une courante absente de la liste n'y prend aucune place, favorite ou non.
		$isCurrentFavorite = ($hasCurrent and self::isFavorite($cMember, $eStructureCurrent));

		$limit = ($isCurrentFavorite or $hasCurrent === FALSE) ? $number : $number - 1;

		$cStructureFavorite = new \Collection();

		foreach(StructureLib::sortTypes($ccStructure) as $type) {

			foreach($ccStructure[$type] as $eStructure) {

				if(self::isFavorite($cMember, $eStructure) === FALSE) {
					continue;
				}

				// Tant que la courante favorite n'est pas venue, sa place reste prise.
				$reserved = ($isCurrentFavorite and $cStructureFavorite->offsetExists($eStructureCurrent['id']) === FALSE) ? 1 : 0;

				if(
					$eStructure->is($eStructureCurrent) or
					$cStructureFavorite->count() < $limit - $reserved
				) {
					$cStructureFavorite[$eStructure['id']] = $eStructure;
				}

			}

		}

		return $cStructureFavorite;

	}

	/**
	 * Les récentes qui suivent les favorites dans le sélecteur de structure : la courante si elle n'est pas
	 * favorite, puis les visitées de la plus récente à la plus ancienne, sans aucune favorite, même celles que
	 * la limite de `getFavorite()` a laissées dans les replis.
	 */
	public static function getRecent(Structure $eStructureCurrent, \Collection $ccStructure, int $number): \Collection {

		$cMember = self::getOnline();

		$cStructureRecent = new \Collection();
		$cStructureVisited = new \Collection();

		foreach($ccStructure as $cStructure) {

			foreach($cStructure as $eStructure) {

				if(self::isFavorite($cMember, $eStructure)) {
					continue;
				}

				if($eStructure->is($eStructureCurrent)) {
					$cStructureRecent[$eStructure['id']] = $eStructure;
				} else if(
					$cMember->offsetExists($eStructure['id']) and
					$cMember[$eStructure['id']]['visitedAt'] !== NULL
				) {
					$cStructureVisited[$eStructure['id']] = $eStructure;
				}

			}

		}

		$cStructureVisited->sort(fn(Structure $e1, Structure $e2) => strcmp($cMember[$e2['id']]['visitedAt'], $cMember[$e1['id']]['visitedAt']));

		foreach($cStructureVisited as $eStructure) {

			if($cStructureRecent->count() === $number) {
				break;
			}

			$cStructureRecent[$eStructure['id']] = $eStructure;

		}

		return $cStructureRecent;

	}

	/**
	 * La favorite se reconnaît comme sur l'accueil (`HomeLib::load()`) : une structure que le favori peut
	 * présenter, et l'adhésion qui le porte. L'adhésion se cherche avant d'être lue, un hôte qui ne sert qu'un
	 * type de structure restreignant celles de `getOnline()`.
	 */
	private static function isFavorite(\Collection $cMember, Structure $eStructure): bool {

		return (
			$eStructure->acceptFavorite() and
			$cMember->offsetExists($eStructure['id']) and
			$cMember[$eStructure['id']]['favorite']
		);

	}

	public static function clearCache(): void {
		self::$cMemberOnline = [];
		self::$eMemberVisitor = [];
		self::$viewsCached = [];
	}

	public static function visit(Structure $eStructure): void {

		// Une session d'administration ouvre la structure sans être le membre : sa visite écraserait
		// celle du membre, qui n'est pas venu.
		if(\user\ConnectionLib::isLoggedExternal()) {
			return;
		}

		$eMember = $eStructure->getMember();

		// La visite d'un compte de l'équipe n'a pas de ligne où se dater.
		if($eMember->exists() === FALSE) {
			return;
		}

		if(
			$eMember['visitedAt'] !== NULL and
			substr($eMember['visitedAt'], 0, 10) === \Clock::date()
		) {
			return;
		}

		$eMember['visitedAt'] = \Clock::datetime();

		// Pas de clearCache() ici : `getMember()` rend l'élément mémoïsé, qui porte donc déjà la date. Pour un membre
		// que la liste élève, c'est sa copie : `getRecent()` lit l'ancienne date le temps de cette requête.
		Member::model()
			->select(['visitedAt'])
			->update($eMember);

	}

	/**
	 * Le dernier passage d'un membre, quel qu'il soit, sur chacune des structures, indexé par leur
	 * id : `visit()` le date une fois par jour. Une structure où personne n'est jamais venu n'y
	 * figure pas.
	 *
	 * @return array<int, string>
	 */
	public static function getVisitedAtByStructures(\Collection $cStructure): array {

		if($cStructure->empty()) {
			return [];
		}

		$cMember = Member::model()
			->select([
				'structure',
				'visitedAt' => new \Sql('MAX(visitedAt)')
			])
			->whereStructure('IN', $cStructure)
			->whereVisitedAt('!=', NULL)
			->group('structure')
			->getCollection();

		$visitedAt = [];

		foreach($cMember as $eMember) {
			$visitedAt[$eMember['structure']['id']] = $eMember['visitedAt'];
		}

		return $visitedAt;

	}

	public static function getUnseenByStructure(): array {

		$unseen = [];

		foreach(self::getOnline() as $eMember) {
			$unseen[$eMember['structure']['id']] = $eMember['notificationsUnseen'];
		}

		return $unseen;

	}

	/**
	 * Les réglages de notification de ce membre dans cette structure. Ils vivent sur l'adhésion, que
	 * la barre et l'émission lisent déjà : les régler ne coûte aucune requête de plus.
	 */
	public static function updateNotifications(Member $e): void {

		self::checkWritten($e, ['notifications']);

		Member::model()
			->select(['notifications'])
			->update($e);

	}

	public static function addNotificationsUnseen(\Collection $cMember): void {

		// Écriture de masse, donc un tableau de valeurs : `update($e)` sur un élément porteur d'un id
		// ajouterait `AND id = <id>` et réduirait l'écriture à une seule ligne.
		Member::model()
			->whereId('IN', $cMember)
			->update([
				'notificationsUnseen' => new \Sql('notificationsUnseen + 1')
			]);

	}

	public static function synchronizeNotificationsUnseen(Structure $eStructure, array $unseen): void {

		// Un tableau de valeurs : `UNIQUE (user, structure)` borne l'écriture à une ligne.
		foreach($unseen as $user => $number) {

			Member::model()
				->whereStructure($eStructure)
				->whereUser($user)
				->update([
					'notificationsUnseen' => $number
				]);

		}

	}

	public static function create(Member $e): void {

		$e->expects(['user', 'structure', 'role', 'status']);

		self::prepareFavorite($e);

		$e['viewSeriesColumns'] = Member::SERIES_COLUMNS_CREATE;

		Member::model()->beginTransaction();

			try {

				Member::model()->insert($e);

			} catch(\DuplicateException) {

				// rollBack() vide toute la pile, transaction de l'appelant comprise : ce qu'il a écrit avant une
				// adhésion refusée part avec elle (`InviteLib::acceptMember()` s'arrête sur ce refus).
				Member::model()->rollBack();
				Member::fail('duplicate');
				return;

			}

			\network\PersonLib::synchronizeMember($e);

		Member::model()->commit();

	}

	/**
	 * La première structure de producteur d'un compte est favorite d'office : son accueil la présente en
	 * grand sans qu'il ait rien réglé (décidé le 2026-11-13). Les suivantes, et les AMAP et les groupes
	 * qui peuvent aussi l'être, attendent son geste (décidé le 2026-11-14).
	 */
	private static function prepareFavorite(Member $e): void {

		$e['favorite'] = FALSE;

		if($e['status'] !== Member::IN) {
			return;
		}

		$eStructure = StructureLib::getById($e['structure']['id'], ['id', 'type', 'status']);

		if(
			$eStructure['status'] !== Structure::ACTIVE or
			$eStructure->isProducer() === FALSE
		) {
			return;
		}

		$e['favorite'] = new StructureModel()
			->whereId('IN', new MemberModel()
				->select('structure')
				->whereUser($e['user'])
				->whereStatus(Member::IN)
				->getSql())
			->whereStatus(Structure::ACTIVE)
			->whereType(Structure::PRODUCER)
			->exists() === FALSE;

	}

	public static function update(Member $e, array $properties): void {

		self::checkWritten($e, $properties);

		parent::update($e, $properties);

		// Une clé d'API s'obtient sur le droit d'administrer la structure : qui le perd, en changeant
		// de rôle ou en passant hors du collectif, ne doit pas garder de clé vivante. Le droit se relit
		// en base après l'écriture, la propriété écrite ne portant que l'identifiant du nouveau rôle.
		if(array_intersect($properties, ['role', 'status']) !== []) {
			self::revokeApiKeys($e);
		}

		// Les adhésions du compte en ligne sont gardées pour la requête : celle qui redessine l'accueil
		// après avoir écrit un favori les relit, sinon elle rendrait l'accueil d'avant l'écriture.
		if(in_array('favorite', $properties)) {
			self::clearCache();
		}

	}

	/**
	 * Les clés d'API du membre, quand il n'administre plus la structure.
	 *
	 * Le membre se relit : ses appelants le chargent avec des sélections différentes, et l'une d'elles
	 * ne porte que ce qu'elle écrit.
	 */
	private static function revokeApiKeys(Member $e): void {

		$e->expects(['id']);

		$eMember = Member::model()
			->select(['user', 'structure'])
			->whereId($e['id'])
			->get();

		if($eMember->empty()) {
			return;
		}

		if(self::isAdmin($eMember['user'], $eMember['structure']) === FALSE) {
			\api\AccessTokenLib::revokeByUserAndReference($eMember['user'], $eMember['structure']['id']);
		}

	}

	public static function countByStructure(Structure $eStructure): int {

		return Member::model()
			->whereStructure($eStructure)
			->whereStatus(Member::IN)
			->whereStructureStatus(Member::ACTIVE)
			->count();

	}

	/**
	 * Les membres de cette structure qui tiennent ce rôle, par son nom de code.
	 *
	 * ⚠️ La jointure porte sur `fqn` et non sur le nom : celui-ci se renomme depuis l'écran des
	 * rôles, le code non — c'est déjà ce que fait `isAdmin()` juste en dessous.
	 */
	public static function countByRoleFqn(Structure $eStructure, string $fqn): int {

		return Member::model()
			->join(Role::model(), 'm1.role = m2.id')
			->where('m1.structure', $eStructure)
			->where('m1.status', Member::IN)
			->where('m2.fqn', $fqn)
			->count();

	}

	public static function countByRole(Role $eRole): int {

		$eRole->expects(['structure']);

		return Member::model()
			->whereStructure($eRole['structure'])
			->whereRole($eRole)
			->whereStatus(Member::IN)
			->count();

	}

	/**
	 * Ce que la page des rôles montre de chaque rôle : combien de membres le portent (`members`), et
	 * lesquels (`cMember`).
	 */
	public static function fillByRoles(Structure $eStructure, \Collection $cRole): void {

		$members = self::countByRoles($eStructure, $cRole);
		$ccMember = self::getByStructure($eStructure);

		foreach($cRole as $eRole) {
			$eRole['members'] = $members[$eRole['id']];
			$eRole['cMember'] = $ccMember->offsetExists($eRole['id']) ? $ccMember[$eRole['id']] : new \Collection();
		}

	}

	/**
	 * Le compte de `countByRole()` pour chaque rôle de la liste, en une requête : un rôle que personne
	 * n'a vaut 0. `whereStructure()` borne la requête à l'index de la table, `structure`.
	 */
	public static function countByRoles(Structure $eStructure, \Collection $cRole): array {

		$counts = array_fill_keys($cRole->getIds(), 0);

		if($cRole->empty()) {
			return $counts;
		}

		$cMember = Member::model()
			->select([
				'role',
				'count' => new \Sql('COUNT(*)', 'int'),
			])
			->whereStructure($eStructure)
			->whereRole('IN', $cRole)
			->whereStatus(Member::IN)
			->group('role')
			->getCollection();

		foreach($cMember as $eMember) {
			$counts[$eMember['role']['id']] = $eMember['count'];
		}

		return $counts;

	}

	/**
	 * La règle de `Structure::canManage()` pour une personne qui n'est pas en ligne, en une requête : pour une question
	 * isolée (le jeton de l'API, l'expéditeur d'un e-mail). Les droits d'une même personne sur plusieurs structures se
	 * lisent par `Structure::canManageBy()`, qui charge ses adhésions une fois par requête.
	 */
	public static function isAdmin(\user\User $eUser, Structure $eStructure): bool {

		return Member::model()
			->join(Role::model(), 'm1.role = m2.id')
			->where('m1.user', $eUser)
			->where('m1.structure', $eStructure)
			->where('m1.status', Member::IN)
			->where('m1.structureStatus', Member::ACTIVE)
			->where('m2.admin', TRUE)
			->exists();

	}

	/**
	 * La règle de `Structure::canObserveAccounting()` pour un utilisateur qui n'est pas en ligne : un
	 * administrateur, ou un rôle qui consulte ou tient la comptabilité. La réponse à un e-mail reçu à
	 * l'adresse de dépôt des justificatifs ne part qu'à lui.
	 */
	public static function isAccountingObserver(\user\User $eUser, Structure $eStructure): bool {

		return Member::model()
			->join(Role::model(), 'm1.role = m2.id')
			->where('m1.user', $eUser)
			->where('m1.structure', $eStructure)
			->where('m1.status', Member::IN)
			->where('m1.structureStatus', Member::ACTIVE)
			->or(
				fn() => $this->where('m2.admin', TRUE),
				fn() => $this->where('m2.accounting', 'IN', [Role::LIMITED, Role::FULL])
			)
			->exists();

	}

	/**
	 * La règle de `Structure::canWriteSelling()` pour une personne qui n'est pas en ligne, en une requête : un
	 * administrateur, ou un rôle qui gère les ventes. Les droits d'une même personne sur plusieurs structures se
	 * lisent par `Structure::canWriteSellingBy()`. La caisse mobile la relit à chaque appel, l'écran Fonctionnalités
	 * y prend les personnes dont il montre les téléphones, et la liste des structures de la caisse les siennes. Les
	 * colonnes se citent par les alias de la jointure, `m1` pour l'adhésion et `m2` pour le rôle.
	 */
	public static function getSellingModel(): MemberModel {

		return new MemberModel()
			->join(Role::model(), 'm1.role = m2.id')
			->where('m1.status', Member::IN)
			->where('m1.structureStatus', Member::ACTIVE)
			->or(
				fn() => $this->where('m2.admin', TRUE),
				fn() => $this->where('m2.selling', TRUE)
			);

	}

	public static function isSelling(\user\User $eUser, Structure $eStructure): bool {

		return self::getSellingModel()
			->where('m1.user', $eUser)
			->where('m1.structure', $eStructure)
			->exists();

	}

	/**
	 * Les personnes de l'équipe qui gèrent les ventes de la structure, administrateurs compris.
	 */
	public static function getSellingUsers(Structure $eStructure): \Collection {

		return self::getSellingModel()
			->where('m1.structure', $eStructure)
			->getColumn('user');

	}

	/**
	 * La règle de `Structure::canDepositProof()` pour un e-mail reçu à l'adresse de dépôt, qui n'a pas de
	 * session : la personne de l'équipe qui porte cette adresse, hors rôle fantôme, si son rôle dépose ou
	 * voit la comptabilité. Le justificatif lui est attribué, et la réponse lui donne ce qu'elle
	 * déposerait par l'écran. Les deux `or()` se combinent en ET.
	 */
	public static function getDepositor(string $email, Structure $eStructure): \user\User {

		return \user\User::model()
			->select('id')
			->join(Member::model(), 'm1.id = m2.user')
			->join(Role::model(), 'm2.role = m3.id')
			->where('m1.email', $email)
			->where('m2.structure', $eStructure)
			->where('m2.status', Member::IN)
			->where('m2.structureStatus', Member::ACTIVE)
			->or(
				fn() => $this->where('m3.fqn', NULL),
				fn() => $this->where('m3.fqn', '!=', 'ghost')
			)
			->or(
				fn() => $this->where('m3.accountingProof', TRUE),
				fn() => $this->where('m3.admin', TRUE),
				fn() => $this->where('m3.accounting', 'IN', [Role::LIMITED, Role::FULL])
			)
			->get();

	}

	/**
	 * Les personnes de l'équipe qui ont un compte, par la population de `getDepositor()` sans la condition de
	 * droit : membres présents d'une adhésion active, hors rôle fantôme. Rangées par identifiant et par nom.
	 */
	public static function getUsersActiveByStructure(Structure $eStructure): \Collection {

		return \user\User::model()
			->select(['id', 'firstName', 'lastName', 'email'])
			->join(Member::model(), 'm1.id = m2.user')
			->join(Role::model(), 'm2.role = m3.id')
			->where('m1.status', \user\User::ACTIVE)
			->where('m2.structure', $eStructure)
			->where('m2.status', Member::IN)
			->where('m2.structureStatus', Member::ACTIVE)
			->or(
				fn() => $this->where('m3.fqn', NULL),
				fn() => $this->where('m3.fqn', '!=', 'ghost')
			)
			->sort(['m1.firstName' => SORT_ASC, 'm1.lastName' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Les structures qui partagent avec celle-ci au moins une adhésion active, quel que soit le rôle, celle-ci comprise
	 * dès qu'elle a un membre : une personne qui entre dans l'une écrit ou lit dans l'autre, et un agrégat qui exclut la
	 * structure lue exclut avec elle celles que la même personne peut faire bouger.
	 *
	 * @return int[]
	 */
	public static function getStructureIdsSharingMembers(Structure $eStructure): array {

		$structureIds = Member::model()
			->whereStatus(Member::IN)
			->whereUser('IN', new MemberModel()
				->select(['user'])
				->whereStructure($eStructure)
				->whereStatus(Member::IN)
				->getSql())
			->getColumn('structure')
			->getIds();

		return array_values(array_unique(array_map(intval(...), $structureIds)));

	}

	/**
	 * Les structures de la liste regroupées par adhésions actives communes, de proche en proche : `[id de structure =>
	 * id du groupe]`, le groupe portant le plus petit id de ses structures. Deux structures qu'une même personne fait
	 * bouger ne comptent que pour une dans un agrégat qui demande un nombre de structures.
	 *
	 * @return array<int, int>
	 */
	public static function getGroupsSharingMembers(array $structureIds): array {

		if($structureIds === []) {
			return [];
		}

		$cMember = Member::model()
			->select(['user', 'structure'])
			->whereStatus(Member::IN)
			->whereStructure('IN', $structureIds)
			->getCollection();

		$structuresByUser = [];

		foreach($cMember as $eMember) {
			$structuresByUser[$eMember['user']['id']][] = (int)$eMember['structure']['id'];
		}

		return self::groupByUser($structureIds, $structuresByUser);

	}

	/**
	 * Le regroupement de `getGroupsSharingMembers()`, sur des adhésions déjà lues `[id de personne => ids de
	 * structures]`, chaque structure citée figurant dans `$structureIds` : l'ordre de lecture des adhésions ne change
	 * pas le résultat, et un test l'éprouve sans base.
	 *
	 * @return array<int, int>
	 */
	public static function groupByUser(array $structureIds, array $structuresByUser): array {

		$groups = array_combine($structureIds, $structureIds);

		$find = function(int $structureId) use(&$groups): int {
			while($groups[$structureId] !== $structureId) {
				$structureId = $groups[$structureId];
			}
			return $structureId;
		};

		foreach($structuresByUser as $structures) {

			foreach($structures as $structure) {

				$rootFirst = $find($structures[0]);
				$root = $find($structure);

				// La racine la plus haute passe sous la plus basse : un groupe garde le plus petit id de ses structures.
				$groups[max($rootFirst, $root)] = min($rootFirst, $root);

			}

		}

		return array_map($find, $groups);

	}

	public static function isMember(\user\User $eUser, Structure $eStructure, ?string $status = Member::IN): bool {

		if($status !== NULL) {
			Member::model()->whereStatus($status);
		}

		return Member::model()
			->whereUser($eUser)
			->whereStructure($eStructure)
			->whereStructureStatus(Member::ACTIVE)
			->exists();

	}

	/**
	 * Porte le statut de la structure sur chacun de ses membres, qui ouvre ou ferme l'accès de toute
	 * l'équipe d'un coup. Une écriture de masse, et non `update()` membre par membre : c'est une seule
	 * colonne recopiée de la structure, sans règle de module à jouer.
	 */
	public static function synchronizeStructureStatus(Structure $eStructure): void {

		$eStructure->expects(['status']);

		Member::model()
			->whereStructure($eStructure)
			->update([
				'structureStatus' => $eStructure['status']
			]);

	}

	public static function getByUserAndStructure(\user\User $eUser, Structure $eStructure): Member {

		return Member::model()
			->select(Member::getSelection())
			->whereUser($eUser)
			->whereStructure($eStructure)
			->get();

	}

	public static function getByUser(\user\User $eUser): \Collection {

		if($eUser->exists() === FALSE) {
			return new \Collection();
		}

		return Member::model()
			->select(Member::getSelection())
			->whereUser($eUser)
			->whereStructureStatus(Member::ACTIVE)
			->whereStatus(Member::IN)
			->getCollection(NULL, NULL, 'structure');

	}

	/**
	 * Les adhésions de ces personnes à la structure, tout statut, rangées par personne.
	 */
	public static function getByUsers(Structure $eStructure, \Collection $cUser): \Collection {

		return Member::model()
			->select(Member::getSelection())
			->whereStructure($eStructure)
			->whereUser('IN', $cUser)
			->getCollection(index: 'user');

	}

	public static function getGhostByStructure(Structure $eStructure): \Collection {

		$eRole = RoleLib::getOne($eStructure, 'ghost');

		return Member::model()
			->select(Member::getSelection())
			->whereRole($eRole)
			->whereStructure($eStructure)
			->getCollection()
			->sort([
				'user' => ['lastName' => SORT_ASC]
			]);

	}

	/**
	 * Les adhésions que la page Équipe montre, par la règle que l'API emprunte (`applyTeam()`), rangées par nom.
	 * Une liste groupée (`['role', NULL]`) se range dans chacun de ses groupes.
	 */
	public static function getTeamByStructure(Structure $eStructure, array|string $index): \Collection {

		return self::applyTeam(
				Member::model()
					->select(Member::getSelection())
					->whereStructure($eStructure),
				$eStructure
			)
			->getCollection(index: $index)
			->sort([
				'user' => ['lastName' => SORT_ASC]
			], depth: count((array)$index));

	}

	public static function getByStructure(Structure $eStructure, ?array $index = ['role', NULL], Role $eRole = new Role()): \Collection {

		return Member::model()
			->select(Member::getSelection())
			->join(\user\User::model(), 'm1.user = m2.id')
			->whereStructure($eStructure)
			->where('m1.status', Member::IN)
			->where('m1.role', $eRole, if: $eRole->notEmpty())
			->getCollection(index: $index)
			->sort([
				'role',
				'user' => ['lastName' => SORT_ASC]
			], depth: count((array)$index));

	}

	public static function getUsersByStructure(Structure $eStructure): \Collection {

		return self::getByStructure($eStructure, index: NULL)
			->getColumnCollection('user', 'user')
			->sort([
				'firstName' => SORT_ASC,
				'lastName' => SORT_ASC
			]);

	}

	public static function getUsersByStructureForPeriod(Structure $eStructure, string $start, string $stop, bool $withPresenceAbsence = FALSE): \Collection {

		StructureLib::connectDatabase($eStructure);

		$cUser = \hr\TeammateLib::getForPeriod($eStructure, $start, $stop)
			->sort([
				'firstName' => SORT_ASC,
				'lastName' => SORT_ASC
			]);

		if($withPresenceAbsence) {
			\hr\PresenceLib::fillUsers($eStructure, $cUser);
			\hr\AbsenceLib::fillUsers($eStructure, $cUser, $start, $stop);
		}

		return $cUser;

	}

	/**
	 * Une personne sans compte, avant que `build()` ne lui donne son nom : ni adresse ni mot de passe, elle ne
	 * se connecte jamais.
	 */
	public static function getNewGhostUser(): \user\User {

		return \user\UserLib::getNew()->merge([
			'invoiceCountry' => new \user\Country(),
			'email' => NULL,
			'type' => \user\User::PRIVATE,
			'visibility' => \user\User::PRIVATE,
			'roleProducer' => TRUE
		]);

	}

	public static function createGhostUser(Structure $eStructure, \user\User $eUser) {

		Member::model()->beginTransaction();

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		if($fw->ok()) {

			$eMember = new Member([
				'id' =>  NULL,
				'structure' => $eStructure,
				'role' => RoleLib::getOne($eStructure, 'ghost'),
				'user' => $eUser,
				'status' => Member::OUT
			]);

			self::create($eMember);

		}

		Member::model()->commit();

	}

	public static function deleteGhostUser(Structure $eStructure, \user\User $eUser) {

		// L'équipe et les absences vivent dans la base de la structure, ouverte avant la transaction, où la
		// migration qui peut y jouer ne joue pas, un DDL la validant.
		StructureLib::connectDatabase(StructureLib::getById($eStructure, ['id', 'type', 'version']));

		if(\hr\TeammateLib::isTeammate($eStructure, $eUser)) {
			Member::fail('deleteGhostTeammate');
			return;
		}

		Member::model()->beginTransaction();

		$eRole = RoleLib::getOne($eStructure, 'ghost');

		$eMember = Member::model()
			->select('id')
			->whereRole($eRole)
			->whereStructure($eStructure)
			->whereUser($eUser)
			->get();

		$affected = Member::model()
			->whereRole($eRole)
			->whereStructure($eStructure)
			->whereUser($eUser)
			->delete();

		if($affected > 0) {

			// Une invitation qui la désignait ne rattacherait plus rien : elle sort de la liste d'Équipe.
			InviteLib::invalidateByMember($eMember);

			AffiliationLib::deleteByMember($eUser, $eStructure);

			\hr\Absence::model()
				->whereStructure($eStructure)
				->whereUser($eUser)
				->delete();

			\user\DropLib::closeNow($eUser);

		}

		Member::model()->commit();

	}

	/**
	 * La personne sans compte de cette structure que désigne cet identifiant, ou une adhésion vide : un
	 * identifiant posté ne nomme jamais une personne d'une autre structure, ni un compte.
	 */
	public static function getGhostById(Structure $eStructure, ?int $id): Member {

		if($id === NULL) {
			return new Member();
		}

		return Member::model()
			->select(Member::getSelection())
			->whereId($id)
			->whereStructure($eStructure)
			->whereRole(RoleLib::getOne($eStructure, 'ghost'))
			->get();

	}

	/**
	 * Le passé d'une personne sans compte passe au compte `$eUser`, membre de la même structure, puis la
	 * personne sans compte disparait : l'équipe ne compte plus deux fois la même personne. Appelé à
	 * l'acceptation d'une invitation qui la désigne.
	 *
	 * Les auteurs (`createdBy` des interventions et des temps) restent à la personne sans compte : ce sont
	 * des traces de qui a saisi, et le compte fermé garde son nom.
	 *
	 * FALSE quand le transfert est refusé, par un `Member::fail()` qui en dit la raison.
	 */
	public static function transferGhost(Member $eMemberGhost, \user\User $eUser): bool {

		$eMemberGhost->expects(['id', 'structure']);

		$eStructure = $eMemberGhost['structure'];

		Member::model()->beginTransaction();

		// Relue sous verrou : une autre acceptation, ou une suppression, peut l'avoir fait disparaitre
		// depuis la lecture qui a ouvert l'écran.
		$eMemberGhost = Member::model()
			->select(Member::getSelection())
			->whereId($eMemberGhost)
			->whereStructure($eStructure)
			->whereRole(RoleLib::getOne($eStructure, 'ghost'))
			->option('for-update')
			->get();

		if($eMemberGhost->empty()) {
			Member::model()->commit();
			Member::fail('ghostGone');
			return FALSE;
		}

		// L'équipe ne porte qu'une fiche, et le temps de travail qu'une journée, par personne : un compte
		// qui en a déjà dans la structure ne peut pas recevoir ceux d'une autre.
		if(\hr\TeammateLib::hasHistory($eStructure, $eUser)) {
			Member::model()->commit();
			Member::fail('ghostConflict');
			return FALSE;
		}

		$eUserGhost = $eMemberGhost['user'];

		\hr\TeammateLib::transferUser($eStructure, $eUserGhost, $eUser);
		\hr\PresenceLib::transferUser($eStructure, $eUserGhost, $eUser);
		\hr\AbsenceLib::transferUser($eStructure, $eUserGhost, $eUser);
		\hr\WorkingTimeLib::transferUser($eStructure, $eUserGhost, $eUser);

		\series\TimesheetLib::transferUser($eStructure, $eUserGhost, $eUser);
		\series\HistoryLib::transferUser($eStructure, $eUserGhost, $eUser);
		\series\TaskLib::transferUser($eStructure, $eUserGhost, $eUser);

		self::deleteGhostUser($eStructure, $eUserGhost);

		Member::model()->commit();

		return TRUE;

	}

	/**
	 * Combien d'administrateurs porte cette structure.
	 *
	 * ⚠️ La même lecture que celle de `leave()` juste en dessous, et c'est voulu : l'écran qui
	 * annonce le refus et l'action qui refuse doivent compter pareil, sinon l'un promet ce que
	 * l'autre interdit.
	 */
	public static function countAdminsByStructure(Structure $eStructure): int {

		return Member::model()
			->join(Role::model(), 'm1.role = m2.id')
			->where('m1.structure', $eStructure)
			->where('m1.status', Member::IN)
			->where('m2.admin', TRUE)
			->count();

	}

	/**
	 * Les membres qui administrent la structure aujourd'hui, avec leur utilisateur, lu par `$userSelection`.
	 */
	public static function getAdminsByStructure(Structure $eStructure, array $userSelection = ['email', 'firstName', 'lastName', 'vignette']): \Collection {

		return Member::model()
			->join(Role::model(), 'm1.role = m2.id')
			->select(['id', 'user' => $userSelection])
			->where('m1.structure', $eStructure)
			->where('m1.status', Member::IN)
			->where('m1.structureStatus', Member::ACTIVE)
			->where('m2.admin', TRUE)
			->sort(['m1.id' => SORT_ASC])
			->getCollection();

	}

	public static function getAccountingManagersByStructure(Structure $eStructure): \Collection {

		return Member::model()
			->join(Role::model(), 'm1.role = m2.id')
			->join(\user\User::model(), 'm1.user = m3.id')
			->select(['id', 'user' => ['firstName', 'lastName', 'email']])
			->where('m1.structure', $eStructure)
			->where('m1.status', Member::IN)
			->where('m1.structureStatus', Member::ACTIVE)
			->or(
				fn() => $this->where('m2.admin', TRUE),
				fn() => $this->where('m2.accounting', Role::FULL)
			)
			->where('m3.email IS NOT NULL')
			->sort(['m1.id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les membres qui tiennent la comptabilité sans administrer la structure : un administrateur la lit par l'adresse de
	 * la structure, à laquelle les e-mails comptables partent déjà.
	 */
	public static function getAccountingFullByStructure(Structure $eStructure): \Collection {

		return Member::model()
			->join(Role::model(), 'm1.role = m2.id')
			->join(\user\User::model(), 'm1.user = m3.id')
			->select(['id', 'user' => ['email']])
			->where('m1.structure', $eStructure)
			->where('m1.status', Member::IN)
			->where('m1.structureStatus', Member::ACTIVE)
			->where('m2.admin', FALSE)
			->where('m2.accounting', Role::FULL)
			->where('m3.email IS NOT NULL')
			->sort(['m1.id' => SORT_ASC])
			->getCollection();

	}

	public static function leave(Member $e): void {

		// Le départ se juge sur le rôle, le dernier administrateur ne partant pas.
		self::checkWritten($e, ['role']);

		$e->expects(['user', 'structure', 'role']);

		$eStructure = StructureLib::getById($e['structure']);

		if($eStructure['type'] !== Structure::COMMUNITY) {
			Member::fail('leaveNotCommunity');
			return;
		}

		if(
			$e['role']['admin'] and
			self::countAdminsByStructure($eStructure) <= 1
		) {
			Member::fail('leaveLastAdmin');
			return;
		}

		Member::model()->beginTransaction();

			AffiliationLib::deleteByMember($e['user'], $e['structure']);

			\api\AccessTokenLib::revokeByUserAndReference($e['user'], $e['structure']['id']);

			parent::delete($e);

			\network\PersonLib::synchronizeMember($e);

		Member::model()->commit();

		NotificationLib::memberLeft($e);

	}

	public static function delete(Member $e): void {

		$e->expects(['role']);

		if($e['role']->isGhost()) {
			Member::fail('deleteGhost');
			return;
		}

		if(
			$e['user']->notEmpty() and
			$e['user']['id'] === \user\ConnectionLib::getOnline()['id']
		) {
			Member::fail('deleteItself');
			return;
		}

		self::deleteInternal($e);

	}

	/**
	 * Retirer tout rôle. Une personne de l'équipe d'une structure de production garde son adhésion, sortie et
	 * sans rôle, tant qu'elle est dans l'équipe : son nom mène à sa fiche, et l'accès se redonne par une
	 * invitation qui rend cette même ligne (décidé le 22/10). Ses périodes et ses absences ne
	 * dépendent pas de son accès, elles ne bougent pas : c'est la sortie du planning qui les borne
	 * (`hr\TeammateLib::leave()`). Tous les retraits passent ici, l'invariant ne dépend donc pas de l'appelant.
	 */
	public static function deleteInternal(Member $e): void {

		// Le retrait efface le rôle, avec la ligne ou sur elle.
		self::checkWritten($e, ['role']);

		$e->expects(['user', 'structure']);

		$eStructure = StructureLib::getById($e['structure'], ['id', 'type', 'version']);

		// Les réglages d'accueil du membre vivent dans la base de la structure, ouverte avant la transaction,
		// où la migration qui peut y jouer ne joue pas, un DDL la validant.
		StructureLib::connectDatabase($eStructure);

		Member::model()->beginTransaction();

			// La ligne d'équipe se relit sous verrou : une sortie du planning peut la retirer dans le même temps,
			// et l'adhésion gardée n'aurait plus d'équipe pour la montrer.
			$revoked = (
				$eStructure->acceptProduction() and
				\hr\TeammateLib::isTeammate($eStructure, $e['user'], lock: TRUE)
			);

			if($revoked) {

				$e['status'] = Member::OUT;
				$e['role'] = new Role();

				self::update($e, ['status', 'role']);

			} else {

				parent::delete($e);

				// Ce qu'un membre a réglé de son accueil ne vaut que pour lui : un membre réinvité repart des
				// défauts, comme un nouveau. Une adhésion gardée garde ses réglages avec elle, comme ses vues.
				\dashboard\PreferenceLib::deleteByUserAndStructure($e['user'], $e['structure']);

			}

			// Quitter un groupe ou quitter une ferme rend les affiliations caduques
			// dans les deux sens.
			AffiliationLib::deleteByMember($e['user'], $e['structure']);

			\api\AccessTokenLib::revokeByUserAndReference($e['user'], $e['structure']['id']);

			// Un id rangé dans une colonne json n'est pas une clé étrangère : rien dans le modèle
			// ne le retirera des sous-groupes qui le portent.
			SectionLib::dissociateUser($e['user'], $e['structure']);

			\network\PersonLib::synchronizeMember($e);

		Member::model()->commit();

	}

	/**
	 * L'adhésion gardée d'une personne qui sort de l'équipe (`hr\TeammateLib::delete()`) : sans équipe, plus
	 * aucun écran ne la montrerait. Une personne sans compte garde la sienne, qui porte son rôle.
	 */
	public static function deleteRevoked(Structure $eStructure, \user\User $eUser): void {

		$eMember = self::getRevokedForUpdate($eStructure, $eUser);

		if($eMember->notEmpty()) {
			parent::delete($eMember);
		}

	}

	/**
	 * L'adhésion gardée de ce compte dans cette structure, relue sous verrou par l'invitation qui la rend
	 * (`InviteLib::acceptMember()`) ou la sortie de l'équipe qui l'efface.
	 */
	public static function getRevokedForUpdate(Structure $eStructure, \user\User $eUser): Member {

		return Member::model()
			->select(Member::getSelection())
			->whereStructure($eStructure)
			->whereUser($eUser)
			->whereStatus(Member::OUT)
			->whereRole(NULL)
			->option('for-update')
			->get();

	}

	/**
	 * L'adhésion gardée que désigne cet identifiant, ou une adhésion vide : un identifiant reçu ne nomme jamais
	 * une adhésion d'une autre structure, ni une adhésion qui a un rôle.
	 */
	public static function getRevokedById(Structure $eStructure, ?int $id): Member {

		if($id === NULL) {
			return new Member();
		}

		return Member::model()
			->select(Member::getSelection())
			->whereId($id)
			->whereStructure($eStructure)
			->whereStatus(Member::OUT)
			->whereRole(NULL)
			->get();

	}

	/**
	 * Get season from $season or from Member::$viewSeason
	 */
	public static function getDynamicSeason(Structure $eStructure, int $season): int {

		$eStructure->expects(['id']);

		if($season) {

			if($eStructure->conf(\map\Configuration::class)->checkSeason($season) === FALSE) {
				$season = $eStructure->conf(\map\Configuration::class)['seasonLast'];
			}

			self::setView('viewSeason', $eStructure, $season);

			return $season;

		} else {
			return $eStructure->getView('viewSeason') ?? $eStructure->conf(\map\Configuration::class)['seasonLast'];
		}

	}

	public static function getSoilView(Structure $eStructure, mixed $view): string {

		if(in_array($view, [Member::PLAN, Member::GARDEN], TRUE)) {
			return $view;
		}

		return ($eStructure->getView('viewSoil') === Member::GARDEN) ? Member::GARDEN : Member::PLAN;

	}

	public static function hasHelper(Structure $eStructure, string $helper): bool {

		return in_array($helper, $eStructure->getView('helpers'), TRUE);

	}

	public static function addHelper(Structure $eStructure, string $helper): void {

		$helpers = $eStructure->getView('helpers');

		if(in_array($helper, $helpers, TRUE)) {
			return;
		}

		$helpers[] = $helper;

		self::setView('helpers', $eStructure, $helpers);

	}

	public static function setView(string $field, Structure $eStructure, mixed $newView): mixed {

		$eMember = $eStructure->getMember();

		// La préférence d'un compte qui visite le groupe vaut pour la requête : son adhésion n'a pas de ligne.
		if($eMember->exists() === FALSE) {
			return $newView;
		}

		if(
			$eMember[$field] instanceof \Element and
			$newView instanceof \Element
		) {

			if($newView->is($eMember[$field])) {
				return $eMember[$field];
			}

		} else {

			if($newView === $eMember[$field]) {
				return $eMember[$field];
			}

		}

		if(Member::model()->check($field, $newView)) {

			$eMember[$field] = $newView;

			Member::model()
				->select($field)
				->update($eMember);

		}

		return $eMember[$field];

	}

	/**
	 * La liste filtrée avant `setView()`, que le schéma d'un json ne borne pas : seules les colonnes connues sont gardées,
	 * et c'est elle que l'écran montre, même à un lecteur sans adhésion.
	 */
	public static function setSeriesColumns(Structure $eStructure, array $columns): array {

		return Member::filterSeriesColumns(self::setView('viewSeriesColumns', $eStructure, Member::filterSeriesColumns($columns)));

	}

	/**
	 * Les réglages de Récoltes ou de Temps de travail. Le détail des séries va à `viewSeriesColumns`, commun aux trois
	 * écrans, à côté des autres réglages de Séries ; les colonnes de chiffres se gardent par tableau dans
	 * `viewSeriesTables`, à côté de celles de l'autre. Rend ceux qui valent pour la requête : un lecteur sans adhésion ne
	 * retient rien.
	 */
	public static function setSeriesTable(Structure $eStructure, string $display, array $columns): array {

		$seriesColumns = array_merge(array_diff($eStructure->getSeriesColumns(), Member::SERIES_LINES), array_intersect(Member::SERIES_LINES, $columns));
		$seriesColumns = self::setSeriesColumns($eStructure, $seriesColumns);

		$tables = $eStructure->getView('viewSeriesTables') ?? [];
		$tables[$display] = $columns;

		foreach(Member::filterSeriesHidden(array_keys($tables)) as $table) {
			$tables[$table] = Member::filterSeriesTable($table, $tables);
		}

		$tables = array_intersect_key($tables, array_flip(Member::filterSeriesHidden(array_keys($tables))));

		return Member::getSeriesTable($display, $seriesColumns, self::setView('viewSeriesTables', $eStructure, $tables));

	}

	public static function getViewCached(Structure $eStructure, string $name): ?int {

		self::checkViewCached($name);

		$eMember = $eStructure->getMember();

		if($eMember->exists() === FALSE) {
			return NULL;
		}

		return self::readViewsCached($eStructure['id'], \user\ConnectionLib::getOnline()['id'])[$name] ?? NULL;

	}

	public static function setViewCached(string $name, Structure $eStructure, \Element $eElement): void {

		self::checkViewCached($name);

		$eMember = $eStructure->getMember();

		// Comme `setView()` : un compte qui visite le groupe n'y garde rien d'une requête à l'autre.
		if($eMember->exists() === FALSE) {
			return;
		}

		$views = self::readViewsCached($eStructure['id'], \user\ConnectionLib::getOnline()['id']);

		if($eElement->empty()) {
			unset($views[$name]);
		} else {
			$views[$name] = $eElement['id'];
		}

		self::writeViewsCached($eStructure['id'], \user\ConnectionLib::getOnline()['id'], $views);

	}

	/**
	 * Pour tous les membres de la structure : l'élément regardé a disparu, ou son identifiant va
	 * désigner une autre ligne.
	 */
	public static function deleteViewCached(Structure $eStructure, string $name): void {

		self::checkViewCached($name);

		$users = Member::model()
			->select('user')
			->whereStructure($eStructure)
			->whereUser('!=', NULL)
			->getColumn('user')
			->getIds();

		foreach($users as $user) {

			$views = self::readViewsCached($eStructure['id'], $user);

			if(array_key_exists($name, $views)) {
				unset($views[$name]);
				self::writeViewsCached($eStructure['id'], $user, $views);
			}

		}

	}

	private static function checkViewCached(string $name): void {

		if(in_array($name, self::VIEWS_CACHED, TRUE) === FALSE) {
			throw new \Exception('View \''.$name.'\' is not cached');
		}

	}

	private static function getViewsCachedKey(int $structure, int $user): string {
		return 'structure-member-view-'.$structure.'-'.$user;
	}

	private static function readViewsCached(int $structure, int $user): array {

		$key = self::getViewsCachedKey($structure, $user);

		if(array_key_exists($key, self::$viewsCached) === FALSE) {
			// FALSE quand la clé manque, jamais vide sinon : writeViewsCached() efface plutôt que d'écrire un tableau vide.
			self::$viewsCached[$key] = \Cache::redis()->get($key) ?: [];
		}

		return self::$viewsCached[$key];

	}

	private static function writeViewsCached(int $structure, int $user, array $views): void {

		$key = self::getViewsCachedKey($structure, $user);

		if($views === []) {
			\Cache::redis()->delete($key);
		} else {
			\Cache::redis()->set($key, $views);
		}

		self::$viewsCached[$key] = $views;

	}

	/**
	 * Les adhésions que la page Équipe montre à qui gère la structure, en condition sur une requête : la page
	 * la lit par `getTeamByStructure()`, l'API par `Member_0_1beta::getNewModel()`.
	 *
	 * - Une structure de production montre son équipe, adhésion de tout statut comprise, puis ceux qui ont un
	 *   accès ou sont sans compte hors de l'équipe. L'équipe se lit d'abord, puis se pose en `IN` : elle est
	 *   lue dans la base de la structure, et une requête ne joint ni ne cite jamais la base commune et celle
	 *   d'une structure.
	 * - Une AMAP ne montre que ses administrateurs : producteurs et référents relèvent de l'AMAP, pas de son
	 *   équipe.
	 * - Une autre structure, groupe compris, montre ceux qui ont un accès.
	 */
	public static function applyTeam(MemberModel $mMember, Structure $eStructure): MemberModel {

		if($eStructure->acceptProduction()) {

			$eRoleGhost = RoleLib::getOne($eStructure, 'ghost');

			$cUser = \hr\TeammateLib::getUsersByStructure($eStructure);

			return $mMember->or(
				fn() => $this->whereStatus(Member::IN),
				fn() => $this->whereRole($eRoleGhost),
				fn() => $this->whereUser('IN', $cUser)
			);

		}

		$mMember->whereStatus(Member::IN);

		if($eStructure->isAmap()) {
			$mMember->whereRole(RoleLib::getOne($eStructure, 'admin'));
		}

		return $mMember;

	}

}
