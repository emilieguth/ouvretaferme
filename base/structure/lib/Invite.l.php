<?php
namespace structure;

class InviteLib extends InviteCrud {

	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		// Le sous-groupe n'est pas exposé à l'API : c'est une notion du produit INRAE, derrière un
		// drapeau, et l'endpoint des invitations garde une surface étroite — il n'y donne pas
		// davantage les droits d'administrateur. L'écarter ici plutôt que de rendre facultatif le
		// contrôle qui le borne : memberSection.check a besoin de la liste des sous-groupes
		// ouverts, que seul l'écran prépare.
		$properties = ($origin === 'api')
			? ['memberRole', 'email', 'limit', 'expiresAt']
			// `member` avant `email`, dont l'étape `required` le lit. Une personne sans compte se désigne
			// depuis sa ligne d'équipe seule, comme le sous-groupe : l'API ne la propose pas.
			: ['memberRole', 'memberSection', 'member', 'email', 'limit', 'expiresAt'];

		return function(Invite $eInvite) use ($properties) {

			return match($eInvite['type']) {
				Invite::MEMBER => $properties,
				Invite::CUSTOMER => ['email', 'limit'],
				Invite::PRODUCER => ['email', 'limit', 'expiresAt']
			};

		};

	}

	/**
	 * Le lien d'invitation d'un groupe entier : une invitation sans adresse, sans limite et sans
	 * sous-groupe, qui vaut pour qui l'ouvre et autant de fois qu'on veut.
	 */
	public static function getLinkByStructure(Structure $eStructure): Invite {

		return Invite::model()
			->select(['id', 'key'])
			->whereStructure($eStructure)
			->whereType(Invite::MEMBER)
			->whereStatus(Invite::PENDING)
			->whereEmail(NULL)
			->whereLimit(NULL)
			->whereMemberSection(NULL)
			->get();

	}

	public static function createLinkByStructure(Structure $eStructure): Invite {

		$roles = $eStructure->getAudienceRoles();

		if(array_key_exists('member', $roles) === FALSE) {
			throw new \NotExpectedAction('Ce type de groupe ne propose pas de lien');
		}

		$cRole = RoleLib::getByStructure($eStructure);
		$eRole = $cRole->find(fn(Role $eRole) => $eRole['fqn'] === $roles['member'])->first() ?? new Role();

		if($eRole->empty()) {
			throw new \NotExpectedAction('Rôle '.$roles['member'].' absent de ce groupe');
		}

		Invite::model()->beginTransaction();

		Structure::model()
			->whereId($eStructure)
			->getForUpdate();

		$eInvite = self::getLinkByStructure($eStructure);

		if($eInvite->empty()) {

			$fw = new \FailWatch();

			$eInvite = new Invite([
				'structure' => $eStructure,
				'type' => Invite::MEMBER,
				'cRole' => $cRole,
				'cSection' => SectionLib::getByStructure($eStructure, onlyOpen: TRUE)
			]);

			$eInvite->build(['memberRole', 'memberSection', 'email'], [
				'memberRole' => $eRole['id'],
				'memberSection' => '',
				'email' => ''
			]);

			if($fw->ok()) {
				self::create($eInvite);
			}

		}

		Invite::model()->commit();

		return $eInvite;

	}

	/**
	 * Les invitations qui attendent encore quelqu'un à ce rôle (`applyWaiting()`) : un lien qui a servi n'y compte plus.
	 */
	public static function countMembersByRoleFqn(Structure $eStructure, string $fqn): int {

		return self::applyWaiting(Invite::model())
			->join(Role::model(), 'm1.memberRole = m2.id')
			->where('m1.structure', $eStructure)
			->where('m2.fqn', $fqn)
			->count();

	}

	public static function getWaitingByRoleFqn(Structure $eStructure, string $fqn): \Collection {

		return self::applyWaiting(Invite::model())
			->join(Role::model(), 'm1.memberRole = m2.id')
			->select(['email', 'createdAt'])
			->where('m1.structure', $eStructure)
			->where('m2.fqn', $fqn)
			->sort(['m1.createdAt' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Une invitation attend tant que personne ne s'en est servi : en cours, jamais utilisée, ni épuisée
	 * ni expirée. Un lien reste en cours après chaque arrivée (`accept()`), et sans limite il ne
	 * s'épuise jamais : compté tant qu'il est en cours, il attendrait pour toujours. Une invitation
	 * expirée sort dès le lendemain de sa date, sans attendre son nettoyage (`clean()`).
	 *
	 * Les conditions portent l'alias `m1.`, les lectures joignant le rôle.
	 */
	private static function applyWaiting(InviteModel $mInvite): InviteModel {

		return $mInvite
			->where('m1.type', Invite::MEMBER)
			->where('m1.status', Invite::PENDING)
			->where('m1.used', 0)
			->or(
				fn() => $this->where('m1.limit', NULL),
				fn() => $this->where('m1.limit', '>', new \Sql('m1.used')),
			)
			->or(
				fn() => $this->where('m1.expiresAt', NULL),
				fn() => $this->where('m1.expiresAt', '>=', \Clock::date()),
			);

	}

	/**
	 * Les invitations encore valables qui attendent ce compte. Une invitation par adresse se retrouve
	 * par celle du compte ; une invitation par lien n'en porte aucune, et seule sa clé, que la personne
	 * a eue en main, la retrouve.
	 */
	public static function getValidByUser(\user\User $eUser, ?string $key = NULL): \Collection {

		$cInvite = Invite::model()
			->select(Invite::getSelection())
			->whereEmail($eUser['email'], if: $key === NULL)
			->or(
				fn() => $this->whereEmail($eUser['email']),
				fn() => $this->whereKey($key)->whereEmail(NULL),
				if: $key !== NULL
			)
			->whereStatus(Invite::PENDING)
			->or(
				fn() => $this->whereExpiresAt(NULL),
				fn() => $this->whereExpiresAt('>=', new \Sql('CURDATE()')),
			)
			->or(
				fn() => $this->whereLimit(NULL),
				fn() => $this->whereLimit('>', new \Sql(Invite::model()->field('used'))),
			)
			->getCollection();

		self::fillShop($cInvite);

		return $cInvite;

	}

	public static function getMembersByStructure(Structure $eStructure): \Collection {

		return Invite::model()
			->select(Invite::getSelection())
			->whereType(Invite::MEMBER)
			->whereStatus(Invite::PENDING)
			->whereStructure($eStructure)
			->sort([
				'createdAt' => SORT_ASC
			])
			->getCollection();

	}

	/**
	 * Les invitations de membre envoyées à une adresse qui attendent encore leur réponse
	 * (`applyWaiting()`), les plus anciennes d'abord. Un lien à partager n'y entre pas : personne ne
	 * l'a reçu, il n'attend la réponse de personne, et il reste en cours après chaque arrivée.
	 */
	public static function getWaitingAddressedByStructure(Structure $eStructure): \Collection {

		return self::applyWaiting(Invite::model())
			->select(Invite::getSelection())
			->where('m1.structure', $eStructure)
			->where('m1.email', '!=', NULL)
			->sort(['m1.createdAt' => SORT_ASC, 'm1.id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * L'invitation en cours à l'adresse du compte d'une personne à qui l'on a retiré tout rôle : elle ne désigne
	 * pas son adhésion gardée, que l'acceptation retrouve seule (`acceptMember()`).
	 */
	public static function getPendingByEmail(Structure $eStructure, string $email): Invite {

		return Invite::model()
			->select(Invite::getSelection())
			->whereType(Invite::MEMBER)
			->whereStructure($eStructure)
			->whereEmail($email)
			->whereStatus(Invite::PENDING)
			->or(
				fn() => $this->whereExpiresAt(NULL),
				fn() => $this->whereExpiresAt('>=', \Clock::date())
			)
			->get();

	}

	/**
	 * Les invitations en cours, puis les terminées. Une invitation épuisée ou expirée reste lisible
	 * jusqu'à son nettoyage (`clean()`), sous son propre intitulé : sous « Les invitations en cours »,
	 * elle ferait mentir le titre, et le compteur des invitations en attente (`applyWaiting()`) l'a
	 * déjà écartée.
	 */
	public static function splitFinished(\Collection $cInvite): array {

		$isOpen = fn(Invite $eInvite) => ($eInvite->acceptLimit() and $eInvite->acceptExpired());

		return [
			$cInvite->find($isOpen),
			$cInvite->find(fn(Invite $eInvite) => $isOpen($eInvite) === FALSE)
		];

	}

	/**
	 * Les invitations à administrer qui attendent encore quelqu'un (`applyWaiting()`) : un lien qui a servi n'y compte plus.
	 */
	public static function countAdminsByStructure(Structure $eStructure): int {

		return self::applyWaiting(Invite::model())
			->join(Role::model(), 'm1.memberRole = m2.id')
			->where('m1.structure', $eStructure)
			->where('m2.admin', TRUE)
			->count();

	}

	/**
	 * L'invitation que porte une clé. La clé vaut preuve à elle seule : un poste qui en essaie trop
	 * d'inconnues ne lit plus rien, même une clé juste, le temps de la fenêtre. Une clé vide n'est pas
	 * un essai, la page s'ouvre aussi sans elle.
	 */
	public static function getByKey(string $key, bool $onlyPending = TRUE): Invite {

		if(\user\ThrottleLib::acceptInvite() === FALSE) {
			return new Invite();
		}

		// L'invitation est une ligne de la structure qui invite, lue sous une autre ou sous aucune, par sa clé, secrète,
		// avec le rôle qu'elle donne, joint par la sélection, et la boutique se lit chez cette structure
		$eInvite = Invite::model()
			->select(Invite::getSelection())
			->whereKey($key)
			->whereStatus(Invite::PENDING, if: $onlyPending)
			->get();

		if($eInvite->empty() and $key !== '') {
			\user\ThrottleLib::failInvite();
		}

		self::fillShop(new \Collection([$eInvite]));

		return $eInvite;

	}

	/**
	 * L'invitation qu'une adhésion a acceptée, par la clé qu'elle garde (`acceptMember()`), dans la structure de
	 * l'adhésion et quel que soit son état. Sans le frein de `getByKey()` : la clé vient de la base, pas d'un poste.
	 */
	public static function getByMember(Member $eMember): Invite {

		$eMember->expects(['structure', 'inviteKey']);

		if($eMember['inviteKey'] === NULL) {
			return new Invite();
		}

		return Invite::model()
			->select(['email'])
			->whereKey($eMember['inviteKey'])
			->whereStructure($eMember['structure'])
			->get();

	}

	/**
	 * La boutique où une invitation de producteur fait entrer, que ses écrans et ses e-mails nomment :
	 * elle vit dans la commercialisation (`eShop`).
	 */
	public static function fillShop(\Collection $cInvite): void {

		if(
			StructureSetting::hasCommercialisationApp() and
			$cInvite->contains(fn(Invite $eInvite) => $eInvite->notEmpty() and $eInvite['type'] === Invite::PRODUCER)
		) {
			\shop\ShopInviteLib::fillShopByInvites($cInvite);
		}

	}

	/**
	 * L'adresse d'une invitation Producteur d'AMAP est-elle déjà celle d'une personne de l'équipe de
	 * l'AMAP : `acceptMember()` lui laisse alors son rôle, et l'e-mail ne lui annonce pas celui de
	 * l'invitation.
	 */
	public static function fillAmapMember(Invite $eInvite): void {

		if($eInvite->isAmapProducer() === FALSE) {
			return;
		}

		$eUser = \user\UserLib::getByEmail($eInvite['email'], ['id']);

		$eInvite['isMember'] = (
			$eUser->notEmpty() and
			MemberLib::isMember($eUser, $eInvite['structure'])
		);

	}

	/**
	 * La structure que l'adresse de l'accueil désigne participe-t-elle à la boutique de l'invitation.
	 */
	public static function matchProducer(Invite $eInvite, Structure $eStructureProducer): bool {

		if(StructureSetting::hasCommercialisationApp() === FALSE) {
			return FALSE;
		}

		return \shop\ShareLib::match($eInvite['eShop'], $eStructureProducer);

	}

	/**
	 * L'invitation dont la clé a été collée telle qu'elle a été reçue : le lien entier, qui la porte
	 * dans `?key=`, ou la clé seule.
	 */
	public static function getByKeyPasted(string $pasted): Invite {

		$key = (preg_match('/[?&]key=([^&#]+)/', $pasted, $match) === 1) ? urldecode($match[1]) : $pasted;

		return self::getByKey($key);

	}

	public static function create(Invite $e): void {

		$e->expects([
			'type',
			'structure' => ['name', 'type']
		]);

		$e->add([
			'sendMail' => TRUE
		]);

		Invite::model()->beginTransaction();

		// La fiche d'un client invité vit dans la commercialisation : c'est elle qui dit si la fiche
		// s'invite encore, et qui efface les invitations qu'elle avait
		if(
			$e['type'] === Invite::CUSTOMER and
			(
				StructureSetting::hasCommercialisationApp() === FALSE or
				\selling\CustomerInviteLib::prepareInvite($e) === FALSE
			)
		) {
			Invite::model()->commit();
			return;
		}

		// Une AMAP pleine n'invite plus de producteur. Le rôle bâti ne porte que son id, d'où la comparaison
		// au rôle Producteur de l'AMAP plutôt que `Invite::isAmapProducer()`, qui lit son `fqn`.
		// L'acceptation refuse encore, sous verrou (`\amap\ProducerLib::create()`) : une invitation envoyée
		// avant que l'AMAP soit pleine, ou par un lien, peut y arriver après
		if(
			$e['type'] === Invite::MEMBER and
			$e['structure']->isAmap() and
			StructureSetting::hasCommercialisationApp() and
			$e['memberRole']->notEmpty() and
			RoleLib::getOne($e['structure'], 'producer')->is($e['memberRole']) and
			\amap\ProducerLib::isFull($e['structure'])
		) {
			\amap\Producer::fail('full');
			Invite::model()->commit();
			return;
		}

		try {

			// Une fiche client, un import ou une relance posent l'adresse sans passer par build() :
			// l'adresse d'une invitation s'écrit en minuscules sur toutes les voies, comme celle d'un compte
			if($e['email'] !== NULL) {
				$e['email'] = mb_strtolower($e['email']);
			}

			Invite::model()->insert($e);

			match($e['type']) {
				Invite::CUSTOMER => \selling\CustomerInviteLib::createByInvite($e),
				Invite::PRODUCER => \shop\ShopInviteLib::createByInvite($e),
				Invite::MEMBER => \network\PersonLib::restoreByInvite($e)
			};

			if(
				$e['email'] !== NULL and
				$e['sendMail']
			) {
				self::send($e);
			}

		}
		catch(\DuplicateException) {

			Invite::fail('duplicateKey');

		}

		Invite::model()->commit();

	}

	/**
	 * Une invitation par adresse d'une liste, au même rôle, que `createCollection()` écrit ensuite. Une
	 * adresse écrite deux fois n'en fait qu'une : l'étape `duplicate` de `build()` ne voit que les
	 * invitations déjà en base, pas sa voisine dans la même liste. Chaque refus d'adresse se range sous
	 * la zone de texte, seul champ d'adresse du formulaire.
	 *
	 * La date d'expiration ne se demande qu'au bureau (`$input`) : elle se lit une fois pour toute la
	 * liste, une date passée ne disant son refus qu'une fois.
	 */
	public static function prepareCollection(Structure $eStructure, Role $eRole, string $emailsPosted, array $input = []): \Collection {

		$emails = [];

		foreach(preg_split('/[\s,;]+/', $emailsPosted) as $email) {

			if($email !== '') {
				$emails[mb_strtolower($email)] = $email;
			}

		}

		// Avant tout `build()`, dont l'étape `duplicate` lit la base une fois par adresse.
		if(count($emails) > StructureSetting::INVITE_START_LIMIT) {
			Invite::fail('emails.limit');
			return new \Collection();
		}

		$cRole = RoleLib::getByStructure($eStructure);
		$cSection = SectionLib::getByStructure($eStructure, onlyOpen: TRUE);

		$eInviteExpires = new Invite([
			'expiresAt' => NULL
		]);

		if($eRole['admin']) {
			$eInviteExpires->build(['expiresAt'], $input);
		}

		$cInvite = new \Collection();

		foreach($emails as $email) {

			$eInvite = new Invite([
				'structure' => $eStructure,
				'type' => Invite::MEMBER,
				'cRole' => $cRole,
				'cSection' => $cSection,
				'expiresAt' => $eInviteExpires['expiresAt']
			]);

			$eInvite->build(['memberRole', 'memberSection', 'email', 'limit'], [
				'memberRole' => $eRole['id'],
				'memberSection' => '',
				'email' => $email
			], new \PropertyList()->setWrapper(fn(string $property): string => ($property === 'email') ? 'emails' : $property));

			$cInvite[] = $eInvite;

		}

		// L'état de la structure vaut pour toute la liste : un refus suffit.
		if($cInvite->notEmpty() and $cInvite->first()->acceptCreate() === FALSE) {
			Invite::fail('closed');
		}

		return $cInvite;

	}

	/**
	 * Tout ou rien : une invitation que `create()` refuse (une AMAP qui n'accueille plus de producteur,
	 * un code tiré deux fois) défait les autres, et les e-mails ne partent qu'une fois toutes écrites.
	 */
	public static function createCollection(\Collection $cInvite): void {

		$fw = new \FailWatch();

		Invite::model()->beginTransaction();

			foreach($cInvite as $eInvite) {
				$eInvite['sendMail'] = FALSE;
				self::create($eInvite);
			}

			$fw->validate(onKo: fn(\FailWatch $fw) => Invite::model()->rollBack());

		Invite::model()->commit();

		foreach($cInvite as $eInvite) {
			self::send($eInvite);
		}

	}

	public static function validateJoin(Invite $eInvite, ?string $wrapper = NULL): void {

		if(
			$eInvite->empty() or
			$eInvite['status'] !== Invite::PENDING
		) {
			Invite::fail('invalidKey', wrapper: $wrapper);
			return;
		}

		if($eInvite->acceptExpired() === FALSE) {
			Invite::fail('invalidExpired', wrapper: $wrapper);
			return;
		}

		if($eInvite->acceptAmapActive() === FALSE) {
			Invite::fail('amapClosed', wrapper: $wrapper);
			return;
		}

		if(
			$eInvite->acceptLimit() === FALSE
		) {
			Invite::fail('invalidLimit', wrapper: $wrapper);
		}

		$eUserOnline = \user\ConnectionLib::getOnline();

		if($eInvite->acceptEmail($eUserOnline['email']) === FALSE) {
			Invite::fail('invalidEmail', wrapper: $wrapper);
		}

		if($eInvite->isJoined()) {
			Invite::fail('alreadyJoined', [$eInvite['structure']], $wrapper);
		}
		
	}

	public static function resend(Invite $e): void {

		$e['createdAt'] = new \Sql('NOW()');

		Invite::model()
			->select(['createdAt'])
			->update($e);

		self::send($e);

	}

	public static function send(Invite $e): void {

		// Relue en base : `build()` ne pose d'une propriété déléguée que l'identifiant posté, et le
		// message d'un producteur d'AMAP se choisit sur le rôle entier.
		$eInvite = Invite::model()
			->select(Invite::getSelection())
			->whereId($e['id'])
			->get();

		self::fillShop(new \Collection([$eInvite]));
		self::fillAmapMember($eInvite);

		$content = InviteUi::getInviteMail($eInvite);

		\main\MailLib::getInstance()
			->setStructure($eInvite['structure'])
			->setTo($eInvite['email'])
			->setContent(...$content)
			->send();

	}

	/**
	 * Quelles fermes à partager n'ont pas de lieu, et le système sur lequel le formulaire d'entrée le
	 * demande : l'écran et `preparePlace()` lisent la même réponse.
	 */
	public static function fillPlaced(Invite $eInvite): void {

		$eInvite['eSystemPlace'] = new System();

		foreach($eInvite['cStructureShareable'] as $eStructureShareable) {

			$eStructureShareable['isPlaced'] = ($eStructureShareable['eSystem']['placeLngLat'] !== NULL);

			if($eStructureShareable['isPlaced'] === FALSE and $eInvite['eSystemPlace']->empty()) {
				$eInvite['eSystemPlace'] = $eStructureShareable['eSystem'];
			}

		}

	}

	public static function preparePlace(Structure $eStructureProducer, array $input): System {

		// ⚠️ Le champ du lieu est posté même masqué, quand la ferme cochée est déjà située :
		// c'est le lieu en base qui décide, jamais la présence du champ.
		if(
			$eStructureProducer['isPlaced'] or
			($input['place'] ?? '') === ''
		) {
			return new System();
		}

		$eSystem = $eStructureProducer['eSystem'];
		$eSystem->build(['place', 'placeLngLat'], $input);

		return $eSystem;

	}

	/**
	 * La structure qu'un producteur invité dans une AMAP rattache, lue dans le formulaire d'entrée
	 * par l'AMAP, qui refuse le formulaire s'il est invalide.
	 */
	public static function buildInviteAmapProducer(Invite $eInvite, array $input): Structure {
		return \amap\ProducerLib::buildByInvite($eInvite, $input);
	}

	/**
	 * Un compte qui a déjà sa fiche client dans la structure n'en reçoit pas une seconde par invitation.
	 */
	public static function existsCustomerUser(Structure $eStructure, \user\User $eUser): bool {

		if(StructureSetting::hasCommercialisationApp() === FALSE) {
			return FALSE;
		}

		return \selling\CustomerLib::getByUserAndStructure($eUser, $eStructure)->notEmpty();

	}

	/**
	 * L'inscription par une invitation de client prend le type de la fiche qu'elle rattache.
	 */
	public static function prepareSignUp(Invite $eInvite, \user\User $eUser): void {

		if(
			StructureSetting::hasCommercialisationApp() and
			$eInvite['type'] === Invite::CUSTOMER
		) {
			$eUser['type'] = \selling\CustomerInviteLib::getCustomerByInvite($eInvite)['type'];
		}

	}

	/**
	 * Ce que l'accueil qui suit l'acceptation montre de l'invitation : `$eStructureProducer` vient de
	 * l'adresse, et seul ce qui le relie à l'invitation est retenu.
	 */
	public static function prepareWelcome(Invite $eInvite, Structure $eStructureProducer, \user\User $eUser): void {

		if(StructureSetting::hasCommercialisationApp()) {
			$eInvite['eProducer'] = $eStructureProducer->empty()
				? new \amap\Producer()
				: \amap\ProducerLib::getByAmapAndProducer($eInvite['structure'], $eStructureProducer, $eUser);
		}

	}

	public static function prepareTos(Invite $eInvite, \user\User $eUser): void {

		if($eInvite->empty()) {
			return;
		}

		$eInvite['tosRequired'] = (
			\user\UserSetting::TOS_URL !== NULL and
			$eInvite['type'] === Invite::MEMBER and
			$eUser->notEmpty() and
			\user\TosLib::hasAccepted($eUser) === FALSE
		);

	}

	public static function prepareShare(Invite $eInvite): void {

		if($eInvite->empty()) {
			return;
		}

		$eInvite['cStructureShareable'] = new \Collection();
		$eInvite['eCommunity'] = new Community();
		$eInvite['members'] = 0;
		$eInvite['hasProducer'] = FALSE;
		$eInvite['eSystemPlace'] = new System();
		$eInvite['eUser'] = new \user\User();
		$eInvite['cStructureJoinable'] = new \Collection();
		$eInvite['audienceBringing'] = Community::MEMBER;

		// Le rattachement d'un producteur invité dans une AMAP se prépare chez elle
		if(StructureSetting::hasCommercialisationApp()) {
			\amap\ProducerLib::prepareByInvite($eInvite);
		}

		if($eInvite['type'] === Invite::PRODUCER) {

			$eUser = \user\ConnectionLib::getOnline();
			$eInvite['eUser'] = $eUser;

			if($eUser->empty()) {
				return;
			}

			$eInvite['cStructureJoinable'] = \shop\ShareLib::getJoinableByUser($eInvite['eShop'], $eUser);
			$eInvite['hasProducer'] = StructureLib::hasProducerByUser($eUser);

			return;

		}

		if($eInvite['type'] !== Invite::MEMBER) {
			return;
		}

		$eStructure = $eInvite['structure'];

		$eUser = \user\ConnectionLib::getOnline();

		if($eUser->empty()) {
			return;
		}

		if($eInvite->isAmapProducer()) {
			return;
		}

		// L'acceptation refuserait la ferme choisie, et un membre la partage depuis le groupe.
		if($eInvite->isJoined()) {
			return;
		}

		if($eStructure->acceptGroupStructure() === FALSE) {
			return;
		}

		$eInvite['cStructureShareable'] = StructureLib::getShareableByUser($eUser, $eStructure);

		$cSystem = SystemLib::getByStructures($eInvite['cStructureShareable']);

		foreach($eInvite['cStructureShareable'] as $eStructureShareable) {
			$eStructureShareable['eSystem'] = $cSystem[$eStructureShareable['id']];
		}

		self::fillPlaced($eInvite);

		$eInvite['hasProducer'] = StructureLib::hasProducerByUser($eUser);
		$eInvite['eCommunity'] = CommunityLib::getByStructure($eStructure);

		if($eInvite['memberRole']->notEmpty()) {
			$eInvite['audienceBringing'] = CommunityRightLib::getAudience(RoleLib::getById($eInvite['memberRole']['id'], ['fqn']));
		}

		$eInvite['members'] = MemberLib::countByStructure($eStructure);

	}

	public static function getNotifyEmails(Invite $e, \user\User $eUserJoining): array {

		$emails = [];

		foreach(MemberLib::getAdminsByStructure($e['structure']) as $eMember) {

			if(
				$eMember['user']->is($eUserJoining) === FALSE and
				$eMember['user']['email'] !== NULL
			) {
				$emails[] = $eMember['user']['email'];
			}

		}

		return $emails;

	}

	public static function accept(Invite $e, \user\User $eUser, Structure $eStructureProducer = new Structure(), ?array $rights = NULL): bool {

		$e->expects([
			'type', 'status', 'member',
			'structure' => ['name', 'type']
		]);

		if($eUser->empty()) {
			return FALSE;
		}

		$eUser->expects(['email']);

		// Refusé avant d'ouvrir, rien n'étant écrit : rollBack() viderait toute la pile, transaction de l'appelant comprise
		if($eStructureProducer->empty()) {

			if($e['type'] === Invite::PRODUCER) {
				Invite::fail('structureProducer.check');
				return FALSE;
			}

			if(
				$e['type'] === Invite::MEMBER and
				$e->isAmapProducer()
			) {
				\amap\Producer::fail('producer.check');
				return FALSE;
			}

		}

		// Ici et non dans les seules pages : l'inscription accepte l'invitation sans passer par `validateJoin()`
		if($e->acceptAmapActive() === FALSE) {
			Invite::fail('amapClosed');
			return FALSE;
		}

		// Le passé de la personne sans compte que l'invitation désigne passe au compte, dans la base de la
		// structure : elle s'ouvre avant la transaction, où la migration qui peut y jouer ne joue pas, un DDL
		// la validant.
		if($e['member']->notEmpty()) {
			StructureLib::connectDatabase(StructureLib::getById($e['structure'], ['id', 'type', 'version']));
		} else if(
			$e['type'] === Invite::CUSTOMER or
			($e['type'] === Invite::MEMBER and $e->isAmapProducer())
		) {
			// La fiche du client que l'invitation rattache au compte, ou le rattachement du producteur à l'AMAP, sont des
			// lignes de la structure de l'invitation : elle s'ouvre sans migrer, la preuve étant celle de chaque appelant
			// (la clé de l'invitation, ou l'adresse du compte), jamais un droit sur la structure.
			StructureLib::connectDatabase(StructureLib::getById($e['structure'], ['id', 'type', 'version']), migrate: FALSE);
		}

		Invite::model()->beginTransaction();

		$affected = Invite::model()
			->whereId($e['id'])
			->whereStatus(Invite::PENDING)
			->or(
				fn() => $this->whereEmail(NULL),
				fn() => $this->whereEmail($eUser['email']),
			)
			->or(
				fn() => $this->whereExpiresAt(NULL),
				fn() => $this->whereExpiresAt('>=', new \Sql('CURDATE()')),
			)
			->or(
				fn() => $this->whereLimit(NULL),
				fn() => $this->whereLimit('>', new \Sql(Invite::model()->field('used'))),
			)
			->update([
				'used' => new \Sql(Invite::model()->field('used').' + 1'),
				'lastUsedAt' => new \Sql('CURRENT_DATE')
			]);

		if($affected) {

			$fw = new \FailWatch();

			// Une invitation Producteur fait entrer une structure sur une boutique, pas une personne dans la
			// structure de la propriétaire : elle ne crée donc aucun `Member`, et l'invité garde ses droits
			// chez lui. `joinShared()` avale un doublon sans rien dire, ce qui laisse passer deux personnes
			// de la même structure qui acceptent la même invitation
			match($e['type']) {
				Invite::CUSTOMER => \selling\CustomerLib::associateUser(\selling\CustomerInviteLib::getCustomerByInvite($e), $eUser),
				Invite::MEMBER => self::acceptMember($e, $eUser, $eStructureProducer, $rights),
				// La structure qui entre sur la boutique est une des structures du compte, et sa participation s'écrit sous
				// celle de l'invitation
				Invite::PRODUCER => \shop\ShopLib::joinShared($e['eShop'], $eStructureProducer)
			};

			if($fw->ok()) {

				switch($e['type']) {

					case Invite::CUSTOMER :
						$content = InviteUi::getAcceptCustomerMail($e, $eUser);

						\main\MailLib::getInstance()
							->setTo($e['email'])
							->setContent(...$content)
							->send();
						break;

					// L'arrivée dans un groupe ne s'annonce pas par e-mail (décidé le 2026-11-30)
					case Invite::MEMBER :
						if(
							$e['notifyEmail'] and
							$e['structure']->isCommunity() === FALSE
						) {

							$content = InviteUi::getNewMemberMail($e, $eUser);

							foreach(self::getNotifyEmails($e, $eUser) as $email) {

								\main\MailLib::getInstance()
									->setTo($email)
									->setContent(...$content)
									->send();

							}

						}
						break;

					case Invite::PRODUCER :
						if($e['notifyEmail']) {

							$content = InviteUi::getNewProducerMail($e, $eStructureProducer);

							foreach(self::getNotifyEmails($e, $eUser) as $email) {

								\main\MailLib::getInstance()
									->setStructure($e['structure'])
									->setTo($email)
									->setContent(...$content)
									->send();

							}

						}
						break;

				}

				if($e['email'] !== NULL) {

					$e['status'] = Invite::INVALID;
					self::update($e, ['status']);
				}

			} else {
				Invite::model()->rollBack();
				return FALSE;
			}

		}

		Invite::model()->commit();

		return ($affected > 0);

	}

	/**
	 * ⚠️ `$rights` traverse jusqu'ici et n'a pas de défaut implicite : ce que la ferme a **décoché**
	 * sur l'écran d'entrée est une décision, et `NULL` n'en est pas une — `getSharesForCouple()`
	 * l'entend comme « prends tout ce que le groupe demande ». La variable manquait à cette
	 * signature tout en étant employée dans le corps : le POST était lu, puis jeté, et chaque ferme
	 * entrait avec le périmètre entier du groupe. Warning en dev, silence en production.
	 */
	protected static function acceptMember(Invite $e, \user\User $eUser, Structure $eStructureProducer = new Structure(), ?array $rights = NULL): void {

		// Une seconde structure ne vaut pas une seconde adhésion : le rattachement s'écrit seul.
		if(
			$e->isAmapProducer() and
			MemberLib::isMember($eUser, $e['structure'])
		) {

			$e['memberCreated'] = FALSE;

			\amap\ProducerLib::create($e['eProducer']);
			return;

		}

		// Une personne de l'équipe à qui l'on avait retiré tout rôle a gardé son adhésion
		// (`MemberLib::deleteInternal()`) : l'invitation la fait entrer de nouveau, au lieu d'en insérer une
		// seconde que `UNIQUE (user, structure)` refuserait. Elle vaut une adhésion créée, et ce qui suit
		// s'applique à elle comme à une nouvelle.
		$eMember = MemberLib::getRevokedForUpdate($e['structure'], $eUser);

		if($eMember->notEmpty()) {

			$eMember['role'] = $e['memberRole'];
			$eMember['status'] = Member::IN;
			$eMember['inviteKey'] = $e['key'];

			MemberLib::update($eMember, ['role', 'status', 'inviteKey']);

		} else {

			$eMember = new Member([
				'user' => $eUser,
				'structure' => $e['structure'],
				'role' => $e['memberRole'],
				'status' => Member::IN,
				'inviteKey' => $e['key']
			]);

			MemberLib::create($eMember);

			// ⚠️ **Rien ne suit une adhésion qui n'a pas eu lieu.** Sur un double envoi, l'insertion
			// lève `DuplicateException` et `MemberLib::create()` répond par un `rollBack()` — qui remet
			// la pile de transactions à zéro (`Module.php:1910`) et défait donc **celle que `accept()`
			// vient d'ouvrir**. Sans ce retour, tout ce qui suit s'exécuterait en autocommit, hors de
			// la transaction que le `rollBack()` final ne peut plus reprendre : le rattachement de la
			// ferme et le rangement en sous-groupe s'écriraient au nom de quelqu'un qui n'est pas
			// entré, et resteraient.
			if($eMember->exists() === FALSE) {
				return;
			}

		}

		$e['memberCreated'] = TRUE;

		// La personne sans compte que l'invitation désigne devient ce compte : son passé le suit, et elle
		// quitte l'équipe. Un refus passe par `Member::fail()`, que le `$fw` d'`accept()` voit et défait.
		if(
			$e['member']->notEmpty() and
			MemberLib::transferGhost(new Member([
				'id' => $e['member']['id'],
				'structure' => $e['structure']
			]), $eUser) === FALSE
		) {
			return;
		}

		\user\TosLib::acceptOnStructure($eUser);

		NotificationLib::memberJoined($eMember);

		// Le sous-groupe se pose à l'invitation et s'applique ici, une personne étant ce qu'un
		// sous-groupe range. Il peut avoir été clos entre-temps : l'invitation reste valable, et
		// clore n'a jamais retiré personne.
		if($e['memberSection']->notEmpty()) {
			SectionLib::associateUser($e['memberSection'], $eUser);
		}

		if($eStructureProducer->notEmpty()) {

			if($e->isAmapProducer()) {
				\amap\ProducerLib::create($e['eProducer']);
				return;
			}

			AffiliationLib::create(new Affiliation([
				'user' => $eUser,
				'structureProducer' => $eStructureProducer,
				'structureCommunity' => $e['structure'],
			]), $rights);

		}

	}

	/**
	 * L'invitation qui peut encore rattacher la personne sans compte. Une invitation expirée reste en
	 * attente jusqu'à son nettoyage (`clean()`), mais ne s'accepte plus : elle n'empêche pas d'en
	 * envoyer une autre.
	 */
	public static function getPendingByMember(Member $eMember): Invite {

		return Invite::model()
			->select(Invite::getSelection())
			->whereStructure($eMember['structure'])
			->whereMember($eMember)
			->whereStatus(Invite::PENDING)
			->or(
				fn() => $this->whereExpiresAt(NULL),
				fn() => $this->whereExpiresAt('>=', \Clock::date())
			)
			->get();

	}

	/**
	 * Les invitations qui désignent une personne sans compte ne servent plus quand elle disparait :
	 * acceptées, elles ne rattacheraient plus rien.
	 */
	public static function invalidateByMember(Member $eMember): void {

		// Écriture de masse : une seule invitation attend en principe, mais toutes changent d'état.
		Invite::model()
			->whereMember($eMember)
			->whereStatus(Invite::PENDING)
			->update([
				'status' => Invite::INVALID
			]);

	}

	public static function deleteByRole(Role $eRole): void {

		$eRole->expects(['id', 'structure']);

		Invite::model()
			->whereStructure($eRole['structure'])
			->whereMemberRole($eRole)
			->delete();

	}

	public static function delete(Invite $e): void {

		Invite::model()->beginTransaction();

			if(StructureSetting::hasCommercialisationApp()) {
				\selling\CustomerInviteLib::deleteByInvite($e);
				\shop\ShopInviteLib::deleteByInvite($e);
			}

			parent::delete($e);

		Invite::model()->commit();

	}

	public static function clean() {

		Invite::model()
			->whereExpiresAt('<', new \Sql('NOW() - INTERVAL 7 DAY'))
			->update([
				'status' => Invite::INVALID
			]);

		Invite::model()
			->where(Invite::model()->field('used').' = '.Invite::model()->field('limit'))
			->whereLastUsedAt('<', new \Sql('NOW() - INTERVAL 7 DAY'))
			->update([
				'status' => Invite::INVALID
			]);

	}

}
?>
