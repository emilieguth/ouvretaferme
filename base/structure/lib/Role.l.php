<?php
namespace structure;

class RoleLib extends RoleCrud {

	use \ModuleDeferred;

	public static function getPropertiesCreate(?string $origin = NULL): \Closure|array {
		return self::getPropertiesUpdate($origin);
	}

	/**
	 * Les droits d'un rôle, rangés par secteur, dans l'ordre où les écrans les montrent. La case du
	 * dépôt de justificatifs n'existe que dans une structure qui tient sa comptabilité et à qui les
	 * justificatifs sont ouverts (`Structure::acceptRoleProof()`).
	 *
	 * Un réseau ne règle que les formations : ce qu'un de ses rôles voit des fermes est celui des
	 * adhérents, que `getCreateElement()` lui donne (décidé le 2026-11-16). Et seul le réseau de
	 * `Structure::acceptLearningRoles()` les règle : un autre réseau n'a aucun droit à montrer ni à
	 * écrire, ses rôles gardant celui de leur création (décidé le 2026-11-18).
	 *
	 * ⚠️ `sections` n'y figure pas, et n'a pas à y figurer : la portée d'un rôle de groupe se fixe à la
	 * création du groupe (`createForStructure()`) et ne se change pas (arbitrage rendu le 2026-09-06).
	 */
	public static function getRights(Structure $eStructure): array {

		if($eStructure->isNetwork()) {
			return $eStructure->acceptLearningRoles() ? ['learning' => ['learning']] : [];
		}

		return [
			'production' => ['planning', 'productionObserve', 'productionAnalyze'],
			'commercialisation' => ['selling', 'commercialisationAnalyze'],
			'management' => $eStructure->acceptRoleProof() ?
				['accounting', 'accountingProof', 'accountingAnalyze'] :
				['accounting', 'accountingAnalyze'],
		];

	}

	/**
	 * L'API ne prend pas la case du dépôt de justificatifs : toute propriété de la liste y devient
	 * obligatoire, et un client qui crée un rôle sans la connaître serait refusé.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): \Closure|array {

		return function(Role $e) use($origin) {

			$properties = array_merge(...array_values(RoleLib::getRights($e['structure'])));

			if($origin === 'api') {
				$properties = array_values(array_diff($properties, ['accountingProof']));
			}

			return ['name', ...$properties];

		};

	}

	/**
	 * Le rôle neuf de l'écran et de l'API. Un rôle de réseau voit les fermes comme un adhérent
	 * (`productionObserve`, que porte le rôle `member` de `createForStructure()`) : l'écran n'y règle
	 * que les formations, et sans ce droit le rôle verrait moins que les adhérents.
	 */
	public static function getCreateElement(Structure $eStructure): Role {

		return new Role([
			'structure' => $eStructure,
			'productionObserve' => $eStructure->isNetwork(),
		]);

	}

	public static function create(Role $e): void {

		try {
			parent::create($e);
		} catch(\DuplicateException) {
			Role::fail('name.duplicate');
			return;
		}

		self::deleteCache($e['structure']);

	}

	public static function update(Role $e, array $properties): void {

		try {
			parent::update($e, $properties);
		} catch(\DuplicateException) {
			Role::fail('name.duplicate');
			return;
		}

		self::deleteCache($e['structure']);

	}

	public static function delete(Role $e): void {

		Role::model()->beginTransaction();

			if(
				Member::model()
					->whereStructure($e['structure'])
					->whereRole($e)
					->exists()
			) {
				\Fail::log('structure\Role::deleteUsed');
				Role::model()->commit();
				return;
			}

			parent::delete($e);

			InviteLib::deleteByRole($e);

		Role::model()->commit();

		self::deleteCache($e['structure']);

	}

	/**
	 * Un groupe de formation n'a plus d'enseignants : ils deviennent administrateurs (décision de
	 * du 26/09/2026), puis le rôle disparaît.
	 *
	 * ⚠️ Tous les membres du rôle, sortis compris, et toutes ses invitations, acceptées comprises :
	 * `delete()` refuse un rôle que porte encore un membre quel que soit son statut, et efface les
	 * invitations du rôle, auxquelles `Member.inviteKey` renvoie.
	 */
	public static function mergeTeacherIntoAdmin(Structure $eStructure): array {

		$eRoleTeacher = Role::model()
			->select(Role::getSelection())
			->whereStructure($eStructure)
			->whereFqn('teacher')
			->get();

		if($eRoleTeacher->empty()) {
			return ['members' => 0, 'invites' => 0];
		}

		$eRoleAdmin = Role::model()
			->select(Role::getSelection())
			->whereStructure($eStructure)
			->whereFqn('admin')
			->get();

		if($eRoleAdmin->empty()) {
			throw new \Exception('Le groupe #'.$eStructure['id'].' n\'a pas de rôle administrateur');
		}

		$cMember = Member::model()
			->select(['id', 'role'])
			->whereStructure($eStructure)
			->whereRole($eRoleTeacher)
			->getCollection();

		$cInvite = Invite::model()
			->select(['id', 'memberRole'])
			->whereStructure($eStructure)
			->whereMemberRole($eRoleTeacher)
			->getCollection();

		Role::model()->beginTransaction();

			foreach($cMember as $eMember) {
				$eMember['role'] = $eRoleAdmin;
				MemberLib::update($eMember, ['role']);
			}

			foreach($cInvite as $eInvite) {
				$eInvite['memberRole'] = $eRoleAdmin;
				InviteLib::update($eInvite, ['memberRole']);
			}

			self::delete($eRoleTeacher);

		Role::model()->commit();

		return ['members' => $cMember->count(), 'invites' => $cInvite->count()];

	}

	/**
	 * L'administrateur d'un groupe de formation s'appelle « Formateur » (décision du
	 * 26/09/2026). Le nom est une donnée, lue telle quelle par les écrans des membres : les
	 * groupes créés avant la décision portent encore « Administrateur », que ceci renomme.
	 */
	public static function nameEducationAdmin(Structure $eStructure): bool {

		$eRole = Role::model()
			->select(['id', 'structure', 'name'])
			->whereStructure($eStructure)
			->whereFqn('admin')
			->get();

		$name = RoleUi::getEducationAdmin();

		if($eRole->empty() or $eRole['name'] === $name) {
			return FALSE;
		}

		$eRole['name'] = $name;

		self::update($eRole, ['name']);

		return TRUE;

	}

	/**
	 * Les rôles de la structure, gardés 24 h en cache. Un droit retiré y resterait ouvert tout ce temps si une lecture
	 * partie avant l'écriture y posait sa liste après : le cache ne se remplit que si aucune écriture n'a touché la clé
	 * témoin (`expireCache()`) depuis la lecture de la base, ce que Redis vérifie au moment d'écrire (`WATCH`).
	 *
	 * Une transaction ne remplit pas le cache : elle voit ses propres écritures, qu'elle peut encore annuler, et la base
	 * telle qu'elle était à sa première lecture, avant une écriture déjà validée par un autre.
	 */
	public static function deferred(\structure\Structure $eStructure): \Collection {

		$cache = \Cache::redis();
		$cRole = $cache->get(self::getCacheKey($eStructure));

		if($cRole !== FALSE) {
			return $cRole;
		}

		// Cache éteint : un `EmptyCache`, sans client
		if($cache instanceof \RedisCache === FALSE or Role::model()->inTransaction()) {
			return self::readByStructure($eStructure);
		}

		$client = $cache->getClient();
		$client->watch(self::getWrittenKey($eStructure));

		try {
			$cRole = self::readByStructure($eStructure);
		} catch(\Throwable $e) {

			$client->unwatch();

			throw $e;

		}

		try {

			$client->multi()
				->set(self::getCacheKey($eStructure), $cRole, ['ex' => 86400])
				->exec();

		} catch(\RedisException) {
			// Connexion coupée depuis le `WATCH`, ou Redis plein : rien n'est écrit, la liste lue est bonne, et la connexion se rouvre
			\RedisCache::closeClients();
		}

		return $cRole;

	}

	private static function readByStructure(Structure $eStructure): \Collection {

		return Role::model()
			->select(RoleElement::getSelection())
			->whereStructure($eStructure)
			->getCollection(index: 'id');

	}

	public static function getOne(Structure $eStructure, string $fqn): Role {

		return self::ask(fn(Role $e) => $e['fqn'] === $fqn, $eStructure);

	}

	public static function getByStructure(Structure $eStructure, bool $withAdmin = TRUE): \Collection {

		return self::askCollection(fn(Role $e) => (
			$e['visibility'] === Role::PUBLIC and
			(
				$withAdmin === TRUE or
				($withAdmin === FALSE and $e['admin'] === FALSE)
			)
		), $eStructure)->sort(['name' => SORT_ASC]);

	}

	public static function createForStructure(\structure\Structure $eStructure): void {

		$c = new \Collection();

		$c[] = new Role([
			'name' => $eStructure->isEducation() ? RoleUi::getEducationAdmin() : RoleUi::getFqn('admin'),
			'fqn' => 'admin',
			'admin' => TRUE,
		  	'productionObserve' => TRUE,
			'productionExport' => TRUE,
			'learning' => Role::FULL,
		]);

		switch($eStructure['type']) {

			case Structure::PRODUCER :

					$c[] = new Role([
						'name' => RoleUi::getDefaultTemporary(),
						'planning' => Role::LIMITED,
						'selling' => FALSE,
						'productionAnalyze' => FALSE,
						'productionObserve' => TRUE,
						'commercialisationAnalyze' => FALSE,
						'accounting' => Role::DENIED,
					]);
					$c[] = new Role([
						'name' => RoleUi::getDefaultPermanent(),
						'planning' => Role::FULL,
						'selling' => TRUE,
						'productionAnalyze' => FALSE,
						'productionObserve' => TRUE,
						'commercialisationAnalyze' => FALSE,
						'accounting' => Role::DENIED,
					]);
					// L'observateur regarde la production : il n'a pas de ticket d'achat à déposer.
					$c[] = new Role([
						'name' => RoleUi::getDefaultObserverProduction(),
						'planning' => Role::DENIED,
						'selling' => FALSE,
						'productionAnalyze' => TRUE,
						'productionObserve' => TRUE,
						'commercialisationAnalyze' => FALSE,
						'accounting' => Role::DENIED,
						'accountingProof' => FALSE,
					]);
					$c[] = new Role([
						'name' => RoleUi::getDefaultAccountant(),
						'accounting' => Role::FULL,
					]);
					$c[] = new Role([
						'name' => RoleUi::getFqn('ghost'),
						'fqn' => 'ghost',
						'visibility' => Role::PRIVATE,
						'planning' => Role::FULL
					]);

				break;

			case Structure::SHOP :
				break;

			case Structure::COMMUNITY :

				if(in_array($eStructure['communityType'], [Structure::NETWORK, Structure::ACCOUNTING])) {

					$c[] = new Role([
						'name' => RoleUi::getFqn('member'),
						'fqn' => 'member',
						'productionObserve' => TRUE,
					]);

				}

				// Le conseiller accompagne sans être un membre ordinaire : il voit ce qu'un membre
				// voit et peut copier un plan de culture vers une autre ferme, ce qui est le geste
				// de l'accompagnement. Propre au réseau : c'est le seul type qui porte ce métier.
				if(in_array($eStructure['communityType'], [Structure::NETWORK])) {

					$c[] = new Role([
						'name' => RoleUi::getFqn('advisor'),
						'fqn' => 'advisor',
						'productionObserve' => TRUE,
						'productionExport' => TRUE,
						'learning' => Role::FULL,
					]);

					$c[] = self::getSupervisor();

				}

				if(in_array($eStructure['communityType'], [Structure::EDUCATION])) {

					$c[] = new Role([
						'name' => RoleUi::getFqn('student'),
						'fqn' => 'student',
						'productionObserve' => TRUE,
						'sections' => Role::OWN,
					]);

				}
				break;

			case Structure::AMAP :

				$c[] = new Role([
					'name' => RoleUi::getFqn('producer'),
					'fqn' => 'producer',
				]);

				$c[] = new Role([
					'name' => RoleUi::getFqn('referent'),
					'fqn' => 'referent',
					'visibility' => Role::PRIVATE,
				]);
				break;

		}

		foreach($c as $e) {

			$e['structure'] = $eStructure;

			self::create($e);

		}

	}

	/**
	 * Le rôle fixe de qui encadre des formations sans administrer le réseau (décidé le 2026-12-05) : il
	 * encadre les formations où une fiche de son compte est encadrante (`learning` limité,
	 * `learning\Course::canRunDates()`) et voit les fermes comme un producteur (`productionObserve`, comme
	 * le rôle `member`). Ses droits sont ceux que se donnaient les réseaux par un rôle sur mesure.
	 *
	 * Il n'est pas de l'équipe du réseau (`StructureSetting::ROLE_FQNS`) : l'équipe lit tout le réseau,
	 * l'encadrant ses seules formations, et son accueil se choisit sur ce droit
	 * (`structure/page/community.p.php`).
	 */
	private static function getSupervisor(): Role {

		return new Role([
			'name' => RoleUi::getFqn('supervisor'),
			'fqn' => 'supervisor',
			'productionObserve' => TRUE,
			'learning' => Role::LIMITED,
		]);

	}

	/**
	 * Le rôle fixe Encadrant d'un réseau créé avant lui. Un rôle sur mesure du même nom l'empêche
	 * (`UNIQUE (structure, name)`) : la méthode lève alors, la reprise passe ce réseau
	 * (`migration/2026-12-05-reseau-role-encadrant.php`), et le choix de renommer l'un ou l'autre revient
	 * à l'équipe.
	 *
	 * @return bool TRUE quand le rôle vient d'être créé, FALSE quand le réseau l'avait déjà
	 */
	public static function createSupervisor(Structure $eStructure): bool {

		$eStructure->expects(['type', 'communityType']);

		if($eStructure->isNetwork() === FALSE) {
			throw new \Exception('Structure #'.$eStructure['id'].' is not a network');
		}

		if(Role::model()->whereStructure($eStructure)->whereFqn('supervisor')->exists()) {
			return FALSE;
		}

		$e = self::getSupervisor();
		$e['structure'] = $eStructure;

		if(Role::model()->whereStructure($eStructure)->whereName($e['name'])->exists()) {
			throw new \Exception('Structure #'.$eStructure['id'].' already has a role named '.$e['name']);
		}

		self::create($e);

		return TRUE;

	}

	/**
	 * Ce qui reste à faire pour qu'un réseau passe les membres de son rôle sur mesure « Formateur » au
	 * rôle fixe Encadrant (décidé le 2026-12-05). Ne lit que la base, sans verrou : elle sert aussi au
	 * contrôle de la reprise (`migration/2026-12-05-reseau-role-encadrant.md`), joué par un compte qui
	 * ne fait que lire.
	 *
	 * Un rôle qui a des membres ou des invitations ne passe que s'il a exactement les droits du rôle
	 * fixe : un réseau qui lui en a donné d'autres garde son rôle et ses membres, et le choix revient à
	 * l'équipe de Ouvretaferme. Un rôle sans membre ni invitation se supprime quels que soient ses
	 * droits, personne ne les perdant (décidé le 2026-12-05). Le nom est une donnée écrite par l'équipe
	 * du réseau, qui ne se traduit pas.
	 *
	 * ⚠️ Tous les membres du rôle, sortis compris, et toutes ses invitations, acceptées comprises,
	 * comme `mergeTeacherIntoAdmin()` et pour la même raison.
	 *
	 * @return array `status` vaut `none` (pas de rôle sur mesure), `supervisor` (pas de rôle fixe),
	 * `rights` (droits différents) ou `ready`, avec les rôles, les membres et les invitations lus
	 */
	public static function getTrainerMerge(Structure $eStructure): array {
		return self::readTrainerMerge($eStructure, []);
	}

	/**
	 * @param array $options les options de chaque lecture, le verrou pour la reprise
	 */
	private static function readTrainerMerge(Structure $eStructure, array $options): array {

		$eStructure->expects(['type', 'communityType']);

		if($eStructure->isNetwork() === FALSE) {
			throw new \Exception('Structure #'.$eStructure['id'].' is not a network');
		}

		$merge = [
			'status' => 'none',
			'trainer' => new Role(),
			'supervisor' => new Role(),
			'cMember' => new \Collection(),
			'cInvite' => new \Collection(),
		];

		$merge['trainer'] = Role::model()
			->select(Role::getSelection())
			->whereStructure($eStructure)
			->whereFqn(NULL)
			->whereName('Formateur')
			->options($options)
			->get();

		if($merge['trainer']->empty()) {
			return $merge;
		}

		$merge['cMember'] = Member::model()
			->select(['id', 'role'])
			->whereStructure($eStructure)
			->whereRole($merge['trainer'])
			->options($options)
			->getCollection();

		$merge['cInvite'] = Invite::model()
			->select(['id', 'memberRole'])
			->whereStructure($eStructure)
			->whereMemberRole($merge['trainer'])
			->options($options)
			->getCollection();

		if($merge['cMember']->empty() and $merge['cInvite']->empty()) {
			$merge['status'] = 'ready';
			return $merge;
		}

		$merge['supervisor'] = Role::model()
			->select(Role::getSelection())
			->whereStructure($eStructure)
			->whereFqn('supervisor')
			->options($options)
			->get();

		if($merge['supervisor']->empty()) {
			$merge['status'] = 'supervisor';
			return $merge;
		}

		foreach(['visibility', 'admin', 'planning', 'selling', 'productionAnalyze', 'productionObserve', 'productionExport', 'commercialisationAnalyze', 'accounting', 'learning', 'accountingProof', 'accountingAnalyze', 'sections'] as $property) {

			if($merge['trainer'][$property] !== $merge['supervisor'][$property]) {
				$merge['status'] = 'rights';
				return $merge;
			}

		}

		$merge['status'] = 'ready';

		return $merge;

	}

	/**
	 * Les membres et les invitations du rôle sur mesure « Formateur » passent au rôle fixe Encadrant, puis
	 * le rôle disparaît, quand `getTrainerMerge()` le permet. Rejouée, elle ne fait rien.
	 *
	 * Le rôle, ses membres et ses invitations se relisent sous verrou dans la transaction : `delete()`
	 * efface les invitations du rôle et refuse un rôle qu'un membre porte encore, et une invitation ou un
	 * membre posé entre une lecture simple et la suppression serait perdu ou ferait refuser celle-ci.
	 *
	 * @return array ce que rend `getTrainerMerge()`, `status` valant `merged` quand le passage vient d'être
	 * fait, et `refused` quand `delete()` a gardé le rôle après le passage des membres lus
	 */
	public static function mergeTrainerIntoSupervisor(Structure $eStructure): array {

		Role::model()->beginTransaction();

			$merge = self::readTrainerMerge($eStructure, ['for-update' => []]);

			if($merge['status'] !== 'ready') {
				Role::model()->commit();
				return $merge;
			}

			foreach($merge['cMember'] as $eMember) {
				$eMember['role'] = $merge['supervisor'];
				MemberLib::update($eMember, ['role']);
			}

			foreach($merge['cInvite'] as $eInvite) {
				$eInvite['memberRole'] = $merge['supervisor'];
				InviteLib::update($eInvite, ['memberRole']);
			}

			self::delete($merge['trainer']);

			$merge['status'] = Role::model()->whereId($merge['trainer']['id'])->exists() ? 'refused' : 'merged';

		Role::model()->commit();

		return $merge;

	}

	/**
	 * Dans une transaction, le cache s'efface deux fois : tout de suite, pour que l'écrivain relise ce qu'il vient
	 * d'écrire, et après la validation, les autres ayant pu le remplir entre-temps de ce qu'ils voyaient encore. Ce qu'ils
	 * y posent avant la validation est juste : la clé témoin ne se touche qu'après.
	 */
	public static function deleteCache(Structure $eStructure): void {

		if(Role::model()->inTransaction()) {
			\Cache::redis()->delete(self::getCacheKey($eStructure));
		}

		Role::model()->afterCommit('structure-roles-'.$eStructure['id'], fn() => self::expireCache($eStructure));

	}

	/**
	 * La clé témoin d'abord : une lecture en cours ne peut plus remplir le cache une fois qu'il est effacé. Un Redis
	 * plein refuse de la poser mais efface encore.
	 */
	private static function expireCache(Structure $eStructure): void {

		try {
			\Cache::redis()->set(self::getWrittenKey($eStructure), 1, 60);
		} finally {
			\Cache::redis()->delete(self::getCacheKey($eStructure));
		}

	}

	/**
	 * Touchée à chaque écriture d'un rôle et jamais lue : seule son écriture compte, pour le `WATCH` de `deferred()`.
	 */
	private static function getWrittenKey(Structure $eStructure): string {
		return 'roles-written-'.$eStructure['id'];
	}

	/**
	 * Le préfixe change avec les colonnes du rôle : un rôle mis en cache avant une colonne neuve ne la
	 * porte pas, et le code qui la lit lèverait jusqu'à l'expiration de la clé. `v2` : `accountingProof`,
	 * `v3` : `learning`.
	 */
	private static function getCacheKey(Structure $eStructure): string {
		return 'roles-v3-'.$eStructure['id'];
	}

	/**
	 * Ce que devient chaque colonne de `Role` sous un jeton de l'API (`restrictByScopes()`), décidé le 2026-11-30 :
	 * chaque droit n'est gardé que si un scope du jeton lui correspond, et l'administration de la structure est fermée.
	 * Aucun droit sans scope : `test/RoleScopeSentinel.t.php` exige une entrée par propriété du modèle.
	 *
	 * - `ROLE_COPIED` : ce qui nomme le rôle, sans droit, recopié ;
	 * - `ROLE_MANAGE` : `admin`, recopié. Qui gère la structure garde sous un jeton les gestes de gestion, chacun
	 *   derrière le scope de sa route, mais n'administre pas : l'équipe, les invitations, les rôles, les clés et les
	 *   réglages sont refusés à toute copie bornée (`Structure::canAdminister()`), et `Member::isRole()` ne lit pas
	 *   `admin` sur elle, les colonnes portant déjà ce qu'un administrateur garde ;
	 * - `['value' => …]` : la valeur posée sous tout jeton. `fqn` vide, parce qu'il tient `isStaff()` vrai et ouvre
	 *   l'équipe d'un réseau ; `sections` à `OWN`, la portée la plus étroite dans un groupe ;
	 * - `['usages' => […], 'read' => …]` : la colonne garde la valeur du rôle, celle d'un administrateur pour lui, si le
	 *   jeton porte l'un de ces usages en écriture (`ApiSetting::hasScope()`, qui l'ouvre aussi au scope du domaine).
	 *   S'il ne les porte qu'en lecture, `read` dit ce qui reste : `Role::LIMITED` ramène `FULL` au niveau limité, qui écrit
	 *   encore un peu (`canPlanningLimited()`, l'encadrement d'une formation) mais que seule une route d'écriture atteint,
	 *   et ses scopes la refusent ; TRUE garde un droit qui ne fait que lire, FALSE éteint un droit qui écrit. Sans aucun
	 *   des usages, la colonne est fermée.
	 *
	 * Les usages de la bibliothèque et des référentiels n'ouvrent aucun droit de production : leurs écritures sont
	 * réservées à qui gère (`ApiData::validateManage()`), et les usages de `general` n'en ouvrent aucun.
	 */
	const ROLE_COPIED = 'copied';
	const ROLE_MANAGE = 'manage';

	const ROLE_USAGES_PRODUCTION = ['production.parcel', 'production.equipment', 'production.crops', 'production.tasks', 'production.sequence'];
	const ROLE_USAGES_COMMERCIALISATION = ['commercialisation.products', 'commercialisation.customers', 'commercialisation.sales', 'commercialisation.market', 'commercialisation.shops'];
	const ROLE_USAGES_ACCOUNTING = ['accounting.entries', 'accounting.bank', 'accounting.cash', 'accounting.invoicing', 'accounting.asset', 'accounting.vat'];

	const ROLE_SCOPES = [
		'id' => self::ROLE_COPIED,
		'name' => self::ROLE_COPIED,
		'structure' => self::ROLE_COPIED,
		'visibility' => self::ROLE_COPIED,
		'locked' => self::ROLE_COPIED,
		'createdAt' => self::ROLE_COPIED,
		'admin' => self::ROLE_MANAGE,
		'fqn' => ['value' => NULL],
		'sections' => ['value' => Role::OWN],
		'planning' => ['usages' => self::ROLE_USAGES_PRODUCTION, 'read' => Role::LIMITED],
		'productionObserve' => ['usages' => self::ROLE_USAGES_PRODUCTION, 'read' => TRUE],
		'productionAnalyze' => ['usages' => self::ROLE_USAGES_PRODUCTION, 'read' => TRUE],
		'productionExport' => ['usages' => self::ROLE_USAGES_PRODUCTION, 'read' => FALSE],
		'selling' => ['usages' => self::ROLE_USAGES_COMMERCIALISATION, 'read' => FALSE],
		'commercialisationAnalyze' => ['usages' => self::ROLE_USAGES_COMMERCIALISATION, 'read' => TRUE],
		'accounting' => ['usages' => self::ROLE_USAGES_ACCOUNTING, 'read' => Role::LIMITED],
		'accountingAnalyze' => ['usages' => self::ROLE_USAGES_ACCOUNTING, 'read' => TRUE],
		'accountingProof' => ['usages' => ['accounting.proof'], 'read' => FALSE],
		'learning' => ['usages' => ['learning.course', 'learning.session'], 'read' => Role::LIMITED],
	];

	/**
	 * Copies déjà faites, par rôle source puis par scopes : chaque lecture d'un droit relit les adhésions
	 * (`MemberLib::getOnline()`), et la caisse lit ainsi plusieurs droits sur chacune des structures de la personne.
	 * La clé est l'objet du rôle lu dans le cache des adhésions, qu'une relecture remplace par un autre.
	 */
	private static ?\WeakMap $restrictedByRole = NULL;

	/**
	 * La copie d'un rôle ramenée aux scopes d'un jeton (`ROLE_SCOPES`), jamais le rôle lui-même : il vient du cache des
	 * rôles (`deferred()`), que lisent aussi les autres adhésions et les autres requêtes du processus.
	 *
	 * @param string[] $scopes
	 */
	public static function restrictByScopes(Role $eRole, array $scopes): Role {

		self::$restrictedByRole ??= new \WeakMap();

		$key = implode(' ', $scopes);

		if(isset(self::$restrictedByRole[$eRole][$key]) === FALSE) {
			self::$restrictedByRole[$eRole] = (self::$restrictedByRole[$eRole] ?? []) + [$key => self::buildRestricted($eRole, $scopes)];
		}

		return self::$restrictedByRole[$eRole][$key];

	}

	/** @param string[] $scopes */
	private static function buildRestricted(Role $eRole, array $scopes): Role {

		$eRoleRestricted = new Role([
			'scopes' => $scopes
		]);

		foreach(self::ROLE_SCOPES as $property => $rule) {

			if($rule === self::ROLE_COPIED or $rule === self::ROLE_MANAGE) {
				$eRoleRestricted[$property] = $eRole[$property];
				continue;
			}

			if(array_key_exists('value', $rule)) {
				$eRoleRestricted[$property] = $rule['value'];
				continue;
			}

			$value = $eRole['admin'] ? (is_bool($eRole[$property]) ? TRUE : Role::FULL) : $eRole[$property];

			if(array_any($rule['usages'], fn(string $usage) => \api\ApiSetting::hasScope($scopes, $usage.':write'))) {
				$eRoleRestricted[$property] = $value;
			} else if(array_any($rule['usages'], fn(string $usage) => \api\ApiSetting::hasScope($scopes, $usage.':read'))) {
				$eRoleRestricted[$property] = match($rule['read']) {
					TRUE => $value,
					FALSE => FALSE,
					Role::LIMITED => ($value === Role::FULL) ? Role::LIMITED : $value,
				};
			} else {
				$eRoleRestricted[$property] = is_bool($value) ? FALSE : Role::DENIED;
			}

		}

		return $eRoleRestricted;

	}

	/**
	 * Le rôle borné ouvre-t-il encore un droit ? Une adhésion dont le rôle n'en ouvre aucun ne compte pas sous un jeton.
	 * Celle d'un administrateur compte toujours : la gestion qu'il garde n'a pas de colonne, et des scopes comme ceux
	 * de la bibliothèque n'en ouvrent aucune.
	 */
	public static function opensAnyRight(Role $eRole): bool {

		if($eRole['admin']) {
			return TRUE;
		}

		foreach(self::ROLE_SCOPES as $property => $rule) {

			if(
				is_array($rule) and
				array_key_exists('usages', $rule) and
				$eRole[$property] !== FALSE and
				$eRole[$property] !== Role::DENIED
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

}
