<?php
namespace amap;

class MembershipRequestLib extends MembershipRequestCrud {

	/**
	 * Le nombre d'avis qu'un collectif reçoit au plus dans une journée.
	 *
	 * Une constante et non un réglage : c'est une borne du produit contre l'envoi massif, pas une
	 * préférence du bureau. Le chiffre est pris sur le parc, dont le plus gros collectif compte
	 * 129 foyers : aucune journée honnête n'approche 50 demandes.
	 */
	const EMAIL_LIMIT_PER_DAY = 50;

	/**
	 * Le tarif et le moyen ne se construisent que si la cotisation est demandée : une file pleine ne les montre pas.
	 *
	 * La demande d'un invité à partager un contrat (`invitation`) ne construit que ce que sa carte montre :
	 * l'adresse est celle de l'invitation, l'identité celle de son compte hormis ce qui y manque
	 * (`SubscriptionInvitationLib::getNewMembershipRequest()`), et il ne demande aucun contrat, entrant
	 * dans une souscription qui a déjà sa place.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		return function(MembershipRequest $e) use ($origin) {

			$e->expects(['membershipAsked']);

			if($origin === 'invitation') {
				$properties = [...$e['propertiesAsked'], 'fields'];
			} else {
				$properties = ['firstName', 'lastName', 'email', 'phone', 'fields', 'contracts'];
			}

			if($e['membershipAsked']) {
				$properties[] = 'priceName';
				$properties[] = 'method';
			}

			return $properties;

		};

	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['refusedReason'];
	}

	/**
	 * Ce que le panneau d'acceptation poste : le tarif, seulement quand c'est au bureau de le choisir,
	 * et jamais pour une demande dont l'acceptation reprend l'adhésion en cours (`isMembershipCovered()`).
	 */
	public static function getPropertiesAccept(MembershipRequest $e): array {

		$e->expects(['eConfiguration']);

		return $e->isPriceChosenOnAccept($e['eConfiguration']) ? ['priceName'] : [];

	}

	/**
	 * Le formulaire d'adhésion s'ouvre-t-il ? La question de la création d'une demande
	 * (`MembershipRequest::acceptCreate()`), que les écrans posent sans l'élément.
	 */
	public static function isOpen(\structure\Structure $eStructure, Configuration $eConfiguration): bool {

		return new MembershipRequest([
			'amap' => $eStructure,
			'eConfiguration' => $eConfiguration
		])->acceptCreate();

	}

	/**
	 * Le formulaire d'adhésion vu d'une structure qui livre l'AMAP : `NULL` quand elle n'a plus à y
	 * inviter personne (rattachement absent ou retiré, AMAP fermée), sinon s'il s'ouvre. Le producteur
	 * envoie alors l'adresse à ses clients, qui demandent eux-mêmes leur adhésion au bureau.
	 */
	public static function isOpenForProducer(Producer $eProducer): ?bool {

		if(
			$eProducer->empty() or
			$eProducer['status'] !== Producer::ACTIVE or
			$eProducer['amap']->active() === FALSE
		) {
			return NULL;
		}

		return self::isOpen($eProducer['amap'], $eProducer['amap']->conf(Configuration::class));

	}

	/**
	 * Ce que le panneau d'acceptation, sa construction et la file des demandes en attente lisent pour
	 * savoir si l'acceptation écrira une adhésion : l'adhésion valide et non échue de la fiche, et les
	 * invitations qui attendent la décision. Sans verrou : `accept()` relit l'adhésion sous verrou
	 * avant d'écrire.
	 *
	 * Une demande déjà tranchée ne s'y lit pas : l'adhésion d'aujourd'hui ne dit rien de ce que son
	 * acceptation a écrit, que `fillMembershipReused()` retrouve.
	 */
	public static function fillMembershipCovered(\structure\Structure $eStructure, \Collection $cMembershipRequest): void {

		$cCustomer = new \Collection();

		foreach($cMembershipRequest as $eMembershipRequest) {
			if($eMembershipRequest['customer']->notEmpty()) {
				$cCustomer[$eMembershipRequest['customer']['id']] = $eMembershipRequest['customer'];
			}
		}

		$cMembershipCurrent = MembershipLib::getCoveringByCustomers($eStructure, $cCustomer, \Clock::date());

		foreach($cMembershipRequest as $eMembershipRequest) {

			$eCustomer = $eMembershipRequest['customer'];

			$eMembershipRequest['eMembershipCurrent'] = ($eCustomer->notEmpty() and $cMembershipCurrent->offsetExists($eCustomer['id'])) ?
				$cMembershipCurrent[$eCustomer['id']] :
				new Membership();

		}

		SubscriptionInvitationLib::fillByMembershipRequests($cMembershipRequest);

	}

	/**
	 * La configuration est reçue et non relue : l'appelant la tient déjà, la page publique l'ayant lue
	 * pour décider si le formulaire existe.
	 *
	 * Le formulaire et sa réception décident ici, une fois, si la cotisation est demandée, et la
	 * réception retient ce que le formulaire a montré.
	 *
	 * Le compte connecté qui envoie la demande, vide pour un visiteur : la réception le confronte à
	 * l'adresse postée (`MembershipRequest::isEmailProvedBy()`). Il ne se poste pas, aucune propriété
	 * du schéma ne le portant.
	 */
	public static function getNew(\structure\Structure $eStructure, Configuration $eConfiguration, \user\User $eUser = new \user\User()): MembershipRequest {

		$households = \selling\CustomerLib::getCountsByStructure($eStructure)[\selling\Customer::ACTIVE];

		$eConfiguration['cMethodAccepted'] = ConfigurationLib::getMembershipMethods($eConfiguration);

		return new MembershipRequest([
			'amap' => $eStructure,
			'eConfiguration' => $eConfiguration,
			'membershipAsked' => self::isMembershipAsked($eConfiguration, $households),
			'collectiveFull' => $eConfiguration->isCollectiveFull($households),
			'cContractFull' => ContractWaitingLib::getFullByAmap($eStructure),
			// Le formulaire relit ce qu'il a reçu pour le réafficher après un refus : sans ce défaut, il
			// lèverait sur une demande neuve, que rien n'a encore remplie.
			'fields' => [],
			'contracts' => NULL,
			'status' => MembershipRequest::WAITING,
			'eUser' => $eUser,
			// La page qui suit l'envoi lit la confirmation, que seule une adresse prouvée pose dès la réception.
			'confirmedAt' => NULL
		]);

	}

	/**
	 * L'identité du compte connecté, que le formulaire public lui présente déjà remplie : le foyer
	 * qui a un compte n'a pas à ressaisir ce qu'il porte, et garde la main pour le corriger.
	 */
	public static function fillIdentity(MembershipRequest $e, \user\User $eUser): void {

		$properties = ['firstName', 'lastName', 'email', 'phone'];

		$eUser->expects($properties);

		foreach($properties as $property) {
			$e[$property] = $eUser[$property];
		}

	}

	/**
	 * La demande telle que le formulaire public la dépose.
	 *
	 * Quatre choses se décident ici et pas dans `build()`, qui ne juge que ce qui est posté : le sort
	 * d'une adresse déjà en attente, la cotisation annoncée au foyer, la reconnaissance du foyer déjà
	 * connu, et le lien qui confirme l'adresse. Le bureau n'est prévenu qu'à la confirmation
	 * (`confirm()`) : une demande que personne ne confirme ne lui arrive jamais.
	 *
	 * Le compte vérifié qui poste sa propre adresse l'a déjà confirmée : sa demande arrive au bureau
	 * sans lien (`createProved()`). Un compte non vérifié ne prouve rien, son adresse s'écrivant sans
	 * vérification, et passe par le lien comme un visiteur.
	 *
	 * ⚠️ Ce que la transaction garantit, c'est que la demande et le montant qu'on lui annonce
	 * sont écrits ensemble ou pas du tout. Elle ne borne pas le comptage, qu'aucun verrou ne tient :
	 * deux envois simultanés sur la dernière place lisent le même nombre et s'annoncent tous deux
	 * une cotisation. Dette connue, que le bureau rattrape en tranchant la file.
	 *
	 * ⚠️ Aucun `return` dans la transaction ouverte : le compteur resterait à 1 et le COMMIT ne
	 * partirait jamais.
	 */
	public static function create(MembershipRequest $e): void {

		$e->expects(['amap', 'firstName', 'lastName', 'email', 'phone', 'membershipAsked', 'eUser', 'eConfiguration' => ['cMembershipPrice', 'emailForm']]);

		// L'heure du formulaire, que le renvoi lit avant toute demande : quel que soit le sort de
		// l'adresse ci-dessous, il refuse de la même façon dans la minute qui suit.
		\session\SessionLib::set(self::getSessionKeySubmittedAt($e['amap']), \Clock::timestamp());

		if($e->isEmailProvedBy($e['eUser'])) {
			self::createProved($e);
			return;
		}

		// Une adresse déjà en attente sur ce collectif n'écrit pas de seconde demande, et la vue rend la
		// même page qu'à la première. Rien ne remonte au foyer par confort : le formulaire est anonyme,
		// et une réponse qui changerait dirait « cette adresse est connue ici » à qui en essaierait une
		// liste. La session prend la demande de l'adresse, pour que « Renvoyer l'e-mail » ne vise jamais
		// que l'adresse que la page affiche.
		$eMembershipRequestWaiting = self::getWaitingByEmail($e['amap'], $e['eConfiguration'], $e['email']);

		if($eMembershipRequestWaiting->notEmpty()) {

			// Une demande confirmée est chez le bureau, et un lien encore valable se renvoie tel quel : le
			// foyer dont le premier e-mail s'est perdu le reçoit de nouveau, sous la même borne que le
			// bouton de renvoi.
			if($eMembershipRequestWaiting['confirmedAt'] !== NULL or $eMembershipRequestWaiting->acceptConfirm()) {

				\session\SessionLib::set(self::getSessionKey($e['amap']), $eMembershipRequestWaiting['id']);

				if($eMembershipRequestWaiting->acceptResend() and $eMembershipRequestWaiting->isResendTooSoon() === FALSE) {
					self::resend($eMembershipRequestWaiting);
				}

				return;

			}

			// Le lien a expiré : la demande que la purge effacera de toute façon laisse la place à une
			// neuve, qui porte un lien neuf.
			self::delete($eMembershipRequestWaiting);

		}

		MembershipRequest::model()->beginTransaction();

			self::prepareReceived($e);

			$e['token'] = $e->getNewToken();
			$e['sentAt'] = \Clock::datetime();
			$e['confirmedAt'] = NULL;

			parent::create($e);

		MembershipRequest::model()->commit();

		\session\SessionLib::set(self::getSessionKey($e['amap']), $e['id']);

		self::sendConfirm($e);

	}

	/**
	 * La demande d'un compte vérifié à sa propre adresse, qui naît confirmée comme après `confirm()`.
	 *
	 * Une demande confirmée qui attend déjà à cette adresse est celle que le bureau tranchera : elle
	 * reste seule, sans second avis au bureau, et la page qui suit l'envoi lit sa confirmation. Une
	 * demande non confirmée s'efface au profit de la neuve : le compte prouve la boite, et son lien ne
	 * servirait plus. C'est l'ordre de `SubscriptionInvitationLib::ask()` : la demande en attente relue
	 * sous verrou, l'écriture, puis l'avis une fois la transaction validée.
	 *
	 * La session prend la demande confirmée, créée ou gardée, pour que « Renvoyer l'e-mail » ne vise
	 * jamais une demande antérieure de la session sous une autre adresse.
	 *
	 * ⚠️ Aucun `return` dans la transaction ouverte : le compteur resterait à 1 et le COMMIT ne
	 * partirait jamais.
	 */
	private static function createProved(MembershipRequest $e): void {

		MembershipRequest::model()->beginTransaction();

			$eMembershipRequestWaiting = self::lockWaitingByEmail($e['amap'], $e['eConfiguration'], $e['email']);

			$kept = ($eMembershipRequestWaiting->notEmpty() and $eMembershipRequestWaiting['confirmedAt'] !== NULL);

			if($kept) {
				$e['confirmedAt'] = $eMembershipRequestWaiting['confirmedAt'];
			} else {

				if($eMembershipRequestWaiting->notEmpty()) {
					self::delete($eMembershipRequestWaiting);
				}

				self::createConfirmed($e);

			}

		MembershipRequest::model()->commit();

		\session\SessionLib::set(self::getSessionKey($e['amap']), $kept ? $eMembershipRequestWaiting['id'] : $e['id']);

		if($kept === FALSE) {
			self::notifyReceived($e);
		}

	}

	/**
	 * La demande dont l'adresse est déjà prouvée, qui naît donc confirmée, sans lien ni e-mail de
	 * confirmation, et arrive au bureau comme après `confirm()`. Deux appelants, deux preuves : le jeton
	 * de l'invitation à partager un contrat, reçu à cette adresse et à usage unique
	 * (`SubscriptionInvitationLib::ask()`), et le compte vérifié qui poste sa propre adresse
	 * (`createProved()`). Un compte non vérifié ne prouve rien, une adresse s'y écrivant sans
	 * vérification : sans l'une de ces preuves, la demande passe par le lien de `create()`.
	 *
	 * Écrite dans la transaction de l'appelant : l'avis au bureau se rend par `notifyReceived()`, une
	 * fois la transaction validée.
	 */
	public static function createConfirmed(MembershipRequest $e): void {

		$e->expects(['amap', 'firstName', 'lastName', 'email', 'phone', 'membershipAsked', 'eConfiguration' => ['cMembershipPrice']]);

		MembershipRequest::model()->beginTransaction();

			self::prepareReceived($e);

			$e['token'] = NULL;
			$e['sentAt'] = NULL;
			$e['confirmedAt'] = \Clock::datetime();

			parent::create($e);

		MembershipRequest::model()->commit();

	}

	/** Le bureau apprend qu'une demande confirmée l'attend, dans la limite du jour. */
	public static function notifyReceived(MembershipRequest $e): void {

		$e->expects(['amap', 'eConfiguration' => ['emailForm']]);

		if($e['eConfiguration']['emailForm'] and self::isEmailLimitReached($e['amap']) === FALSE) {
			self::sendReceived($e);
		}

	}

	/**
	 * Ce que la réception fige, quel que soit le chemin de la demande : la cotisation annoncée, et le
	 * foyer que le collectif connaît déjà sous cette adresse, rattaché dès la réception pour que
	 * l'acceptation prolonge son adhésion au lieu d'en faire un second adhérent.
	 */
	private static function prepareReceived(MembershipRequest $e): void {

		// Le montant est celui du tarif choisi.
		if($e['membershipAsked']) {
			$e['amount'] = $e['eConfiguration']['cMembershipPrice']->find(fn(MembershipPrice $eMembershipPrice) => $eMembershipPrice['name'] === $e['priceName'])->first()['amount'];
		} else {
			$e['amount'] = NULL;
			$e['priceName'] = NULL;
			$e['method'] = new \payment\Method();
		}

		$e['customer'] = \selling\CustomerLib::getByEmailAndStructureKept($e['email'], $e['amap']);

	}

	/**
	 * La session qui a envoyé la demande, seule à pouvoir en redemander le lien : la page ne porte ni
	 * le jeton ni l'identifiant, et un renvoi qui les lirait dans la requête enverrait des e-mails à
	 * qui on voudrait. La clé porte l'AMAP, une personne pouvant écrire à deux collectifs.
	 */
	public static function getSessionKey(\structure\Structure $eStructure): string {
		return 'amapMembershipRequest'.$eStructure['id'];
	}

	public static function getSessionKeySubmittedAt(\structure\Structure $eStructure): string {
		return 'amapMembershipRequestSubmittedAt'.$eStructure['id'];
	}

	/**
	 * La minute qui suit le formulaire, tenue par la session et non par `sentAt` : une redemande qui ne
	 * renvoie rien, sur une demande déjà confirmée, laisse `sentAt` à l'heure du dernier envoi réel, et
	 * le renvoi doit pourtant répondre comme après une demande neuve.
	 */
	public static function checkResendAfterSubmit(\structure\Structure $eStructure): void {

		$key = self::getSessionKeySubmittedAt($eStructure);

		if(
			\session\SessionLib::exists($key) and
			(int)\session\SessionLib::get($key) + MembershipRequest::RESEND_DELAY > \Clock::timestamp()
		) {
			MembershipRequest::fail('resendTooSoon');
		}

	}

	/** La demande que cette session a envoyée à ce collectif, vide si elle n'en a envoyé aucune. */
	public static function getBySession(\structure\Structure $eStructure, Configuration $eConfiguration): MembershipRequest {

		$key = self::getSessionKey($eStructure);

		if(\session\SessionLib::exists($key) === FALSE) {
			return new MembershipRequest();
		}

		$e = MembershipRequest::model()
			->select(MembershipRequest::getSelection())
			->whereId((int)\session\SessionLib::get($key))
			->whereAmap($eStructure)
			->get();

		if($e->notEmpty()) {
			$e['eConfiguration'] = $eConfiguration;
		}

		return $e;

	}

	/** La demande que le lien désigne, bornée au collectif de l'adresse : un jeton ne se suit que chez lui. */
	public static function getByToken(\structure\Structure $eStructure, Configuration $eConfiguration, string $token): MembershipRequest {

		$e = MembershipRequest::model()
			->select(MembershipRequest::getSelection())
			->whereToken($token)
			->whereAmap($eStructure)
			->get();

		if($e->notEmpty()) {
			$e['eConfiguration'] = $eConfiguration;
		}

		return $e;

	}

	/**
	 * Le lien se renvoie tel quel : le premier e-mail reste bon, et seul `sentAt` avance. Un renvoi trop
	 * proche du précédent est refusé, la page grisant déjà le bouton pendant ce temps.
	 */
	public static function resend(MembershipRequest $e): void {

		if($e->isResendTooSoon()) {
			MembershipRequest::fail('resendTooSoon');
			return;
		}

		$e['sentAt'] = \Clock::datetime();

		self::update($e, ['sentAt']);

		self::sendConfirm($e);

	}

	/**
	 * L'adresse est confirmée, et la demande arrive au bureau. Un lien suivi deux fois ne confirme
	 * qu'une fois : l'écriture ne touche que la ligne encore sans confirmation, et l'avis ne part
	 * qu'avec elle.
	 */
	public static function confirm(MembershipRequest $e): void {

		$e->expects(['amap', 'confirmedAt', 'eConfiguration' => ['emailForm']]);

		if($e['confirmedAt'] !== NULL) {
			return;
		}

		$e['confirmedAt'] = \Clock::datetime();

		// Écriture conditionnelle, donc un tableau de valeurs : la condition sur `confirmedAt` garde de
		// deux clics simultanés, que l'élément ne peut pas porter.
		$affected = MembershipRequest::model()
			->whereId($e['id'])
			->whereConfirmedAt(NULL)
			->update(['confirmedAt' => $e['confirmedAt']]);

		if($affected > 0) {
			self::notifyReceived($e);
		}

	}

	/**
	 * Les demandes jamais confirmées dont le lien a expiré s'effacent : personne ne les verra, et elles
	 * portent une adresse que rien n'atteste. Le délai est celui de chaque collectif, compté depuis la
	 * demande comme le lien lui-même (`MembershipRequest::acceptConfirm()`).
	 */
	public static function purgeUnconfirmed(): void {

		$cMembershipRequest = MembershipRequest::model()
			->select(['id', 'amap', 'status', 'createdAt'])
			->whereConfirmedAt(NULL)
			->whereStatus(MembershipRequest::WAITING)
			->getCollection();

		if($cMembershipRequest->empty()) {
			return;
		}

		$cConfiguration = Configuration::model()
			->select(['amap', 'formConfirmDays'])
			->whereAmap('IN', $cMembershipRequest->getColumnCollection('amap')->getIds())
			->getCollection(index: 'amap');

		foreach($cMembershipRequest as $eMembershipRequest) {

			$eMembershipRequest['eConfiguration'] = $cConfiguration[$eMembershipRequest['amap']['id']];

			if($eMembershipRequest->acceptConfirm() === FALSE) {
				self::delete($eMembershipRequest);
			}

		}

	}

	/**
	 * Les demandes faites à l'adresse de ce compte, que son accueil montre : celles qui attendent le
	 * bureau, puis celles qu'il a acceptées tant que le compte n'est pas rattaché à la fiche du foyer.
	 * Une demande non confirmée n'en fait pas partie, faute de preuve que l'adresse est celle du compte.
	 *
	 * Indexée par AMAP, la plus récente d'un collectif remplace les précédentes.
	 */
	public static function getByUser(\user\User $eUser): \Collection {

		$eUser->expects(['email']);

		$cMembershipRequest = MembershipRequest::model()
			->select([
				'id', 'status', 'createdAt',
				'amap' => \structure\StructureElement::getSelection(),
				'customer' => ['user']
			])
			->whereEmail($eUser['email'])
			->whereConfirmedAt('!=', NULL)
			->whereStatus('IN', [MembershipRequest::WAITING, MembershipRequest::ACCEPTED])
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'amap');

		return $cMembershipRequest->find(fn(MembershipRequest $e) => (
			$e['status'] === MembershipRequest::WAITING or
			$e['customer']['user']->empty()
		));

	}

	/**
	 * Le compte entre dans l'AMAP qui a accepté sa demande : la fiche du foyer lui est rattachée, par
	 * l'invitation quand elle attend encore, directement sinon. Rien ne se passe pour un compte dont
	 * l'adresse n'est pas celle d'une demande acceptée de ce collectif.
	 */
	public static function enter(\structure\Structure $eStructure, \user\User $eUser): void {

		$eUser->expects(['email']);

		// Lue avant qu'aucune structure ne soit ouverte, bornée par `whereEmail()` à
		// l'adresse du compte ; l'AMAP de la demande s'ouvre ensuite, sans migrer, pour l'entrée qui s'y écrit.
		$eMembershipRequest = MembershipRequest::model()
			->select([
				'id',
				'customer' => ['structure', 'user']
			])
			->whereAmap($eStructure)
			->whereEmail($eUser['email'])
			->whereStatus(MembershipRequest::ACCEPTED)
			->whereConfirmedAt('!=', NULL)
			->sort(['id' => SORT_DESC])
			->get();

		if(
			$eMembershipRequest->empty() or
			$eMembershipRequest['customer']->empty() or
			$eMembershipRequest['customer']['user']->notEmpty()
		) {
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$eCustomer = $eMembershipRequest['customer'];
		$eInvite = \selling\CustomerInviteLib::getByCustomer($eCustomer);

		if($eInvite->notEmpty()) {
			\structure\InviteLib::accept($eInvite, $eUser);
		} else {
			\selling\CustomerLib::associateUser($eCustomer, $eUser);
		}

	}

	/**
	 * La demande qui attend encore à cette adresse sur ce collectif, vide s'il n'y en a pas.
	 *
	 * Publique parce que c'est la règle elle-même, et qu'un test qui la lirait par ses effets ne
	 * saurait pas séparer « la demande n'a pas été écrite » de « la demande a été écrite ailleurs ».
	 *
	 * Sans index propre : `["amap", "status", "createdAt"]` borne déjà la lecture aux demandes en
	 * attente du collectif, une file que sa capacité tient à quelques dizaines de lignes.
	 */
	public static function getWaitingByEmail(\structure\Structure $eStructure, Configuration $eConfiguration, string $email): MembershipRequest {

		$e = self::whereWaitingByEmail($eStructure, $email)->get();

		if($e->notEmpty()) {
			$e['eConfiguration'] = $eConfiguration;
		}

		return $e;

	}

	/**
	 * La même, verrouillée : celle qu'une invitation s'apprête à lier (`SubscriptionInvitationLib::ask()`),
	 * que le bureau ne doit pas trancher entre la lecture et le lien. Le verrou porte sur ce que l'index
	 * parcourt, donc sur toute la file en attente du collectif : quelques dizaines de lignes, le temps
	 * d'une réponse.
	 */
	public static function lockWaitingByEmail(\structure\Structure $eStructure, Configuration $eConfiguration, string $email): MembershipRequest {

		$e = self::whereWaitingByEmail($eStructure, $email)->getForUpdate();

		if($e->notEmpty()) {
			$e['eConfiguration'] = $eConfiguration;
		}

		return $e;

	}

	private static function whereWaitingByEmail(\structure\Structure $eStructure, string $email): MembershipRequestModel {

		return MembershipRequest::model()
			->select(MembershipRequest::getSelection())
			->whereAmap($eStructure)
			->whereEmail($email)
			->whereStatus(MembershipRequest::WAITING)
			->sort(['id' => SORT_DESC]);

	}

	/**
	 * Le statut des demandes relu sous verrou et posé sur chacune, pour que la réponse soit jugée sur
	 * lui et non sur celui que la page a lu à son ouverture : le bureau ne tranche une demande qu'une
	 * fois, et une invitation ne s'y lie que tant qu'il ne l'a pas fait (`lockWaitingByEmail()`). Dans
	 * l'ordre des identifiants, pour que deux réponses en lot ne se croisent pas.
	 */
	private static function lockForAnswer(\Collection $cMembershipRequest): void {

		// Une copie : le tri ne touche pas l'ordre d'arrivée, celui où le lot s'écrit.
		$cMembershipRequestSorted = clone $cMembershipRequest;
		$cMembershipRequestSorted->sort(['id']);

		foreach($cMembershipRequestSorted as $eMembershipRequest) {

			$eMembershipRequest['status'] = MembershipRequest::model()
				->select(['status'])
				->whereId($eMembershipRequest)
				->getForUpdate()['status'];

		}

	}

	/**
	 * Le refus d'une réponse que la demande relue sous verrou n'admet plus, une fois la transaction
	 * close. Tranchée depuis l'ouverture de la page, elle rend l'alerte qui la nomme. Toujours en
	 * attente, elle est refusée par l'état qu'aucun autre membre du bureau ne change en répondant
	 * (adresse non confirmée, AMAP fermée, formulaire éteint), comme la route le faisait.
	 */
	private static function failAnswer(MembershipRequest $e, string $accept): void {

		if($e['status'] !== MembershipRequest::WAITING) {

			$fw = new \FailWatch();

			MembershipRequest::fail('status.answered', ['eMembershipRequest' => $e]);

			$fw->validate();

		}

		$e->validate($accept);

	}

	/**
	 * Le collectif a-t-il reçu aujourd'hui tous les avis qu'il recevra.
	 *
	 * Le formulaire est la première écriture anonyme du produit et rien ne borne le débit côté web :
	 * ce que cette borne protège est la boîte du bureau, jamais la porte du formulaire. Au delà du
	 * plafond, la demande s'écrit toujours et se lit dans le tableau, alors qu'un formulaire qui se
	 * fermerait refuserait un foyer de bonne foi sans laisser au collectif de quoi le rouvrir. Rien
	 * n'est donc visible du foyer, et aucun refus n'est levé.
	 */
	public static function isEmailLimitReached(\structure\Structure $eStructure): bool {

		return (self::countTodayByAmap($eStructure) > self::EMAIL_LIMIT_PER_DAY);

	}

	/**
	 * Les demandes que le collectif a reçues depuis minuit, celle qui vient d'être confirmée comprise.
	 * Comptées à la confirmation et non à l'envoi : c'est elle qui prévient le bureau.
	 */
	public static function countTodayByAmap(\structure\Structure $eStructure): int {

		$eStructure->expects(['id']);

		return MembershipRequest::model()
			->whereAmap($eStructure)
			->whereConfirmedAt('>=', \Clock::date())
			->count();

	}

	/**
	 * La cotisation est-elle demandée au foyer, que la réception retiendra.
	 *
	 * Non dans deux cas que l'écran du bureau sépare ensuite par la configuration : le collectif n'a
	 * aucun tarif, ou la file est pleine. Une place qu'on n'a pas ne se fait pas payer, et le foyer
	 * entre quand même dans la file : il n'est jamais refusé au formulaire.
	 */
	public static function isMembershipAsked(Configuration $eConfiguration, int $households): bool {

		$eConfiguration->expects(['cMembershipPrice', 'formCapacity']);

		return (
			$eConfiguration->hasMembershipPrice() and
			$eConfiguration->isCollectiveFull($households) === FALSE
		);

	}

	/**
	 * Le bureau fait entrer le foyer : le client, son adhésion, les trois références posées sur la
	 * demande, sa place sur la liste d'attente des contrats complets qu'il a demandés, et le partage
	 * du contrat auquel il a été invité.
	 *
	 * Une demande qui accompagne une invitation, pour une fiche dont l'adhésion court, reprend cette
	 * adhésion sans en écrire de seconde (`MembershipRequest::isMembershipCovered()`).
	 *
	 * Le tarif retenu est celui de la demande quand il est posé, le premier de la configuration sinon :
	 * un foyer à qui le formulaire a annoncé 25 € n'est pas facturé 30 € parce que le bureau a changé
	 * le réglage pendant que sa demande attendait.
	 */
	public static function accept(MembershipRequest $e): void {

		$e->expects(['amap', 'firstName', 'lastName', 'email', 'phone', 'customer', 'contracts', 'amount', 'priceName', 'method', 'eConfiguration']);

		$fw = new \FailWatch();

		$e['hasAccount'] = \user\UserLib::getByEmail($e['email'], ['id'])->notEmpty();

		MembershipRequest::model()->beginTransaction();

			// Le verrou des contrats demandés, en première instruction : InnoDB fige l'instantané à la
			// première lecture, et la liste d'attente relue plus bas ne verrait pas une inscription
			// directe validée pendant l'attente du verrou (`ContractWaitingLib::create()`). Dans l'ordre
			// des identifiants, pour que deux acceptations ne se croisent pas.
			$contracts = ($e['contracts'] === NULL) ? [] : array_map(intval(...), $e['contracts']);
			sort($contracts);

			foreach($contracts as $contract) {
				Contract::model()
					->whereId($contract)
					->getForUpdate();
			}

			// La demande ensuite, puis les souscriptions qu'elle fait partager : l'ordre de `ask()`, qui la
			// verrouille avant la souscription.
			// Rien n'est encore écrit : la transaction se clôt sans rien défaire, comme dans `ask()`.
			self::lockForAnswer(new \Collection([$e]));

			if($e->acceptAccept() === FALSE) {
				MembershipRequest::model()->commit();
				self::failAnswer($e, 'acceptAccept');
			}

			// L'adhésion relue sous verrou, que le bureau peut avoir saisie ou annulée depuis l'ouverture du
			// panneau. Les invitations se relisent sans verrou : `acceptByMembershipRequest()` rejuge
			// chacune sous celui de sa souscription, et aucune des deux issues n'écrit de seconde adhésion.
			$e['eMembershipCurrent'] = $e['customer']->notEmpty()
				? MembershipLib::getCoveringForUpdate($e['amap'], $e['customer'], \Clock::date())
				: new Membership();

			SubscriptionInvitationLib::fillByMembershipRequests(new \Collection([$e]));

			// Couverte quand le panneau s'est construit, plus maintenant : le tarif que le bureau n'a pas
			// eu à choisir manque. Rien n'est encore écrit, comme pour la demande déjà tranchée.
			if(
				$e->isPriceChosenOnAccept($e['eConfiguration']) and
				$e['priceName'] === NULL
			) {
				MembershipRequest::model()->commit();
				MembershipRequest::fail('priceName.check');
				$fw->validate();
			}

			$eCustomer = $e['customer']->notEmpty() ? $e['customer'] : self::createCustomer($e);

			if($e->isMembershipCovered()) {
				$eMembership = $e['eMembershipCurrent'];
			} else {
				$eMembership = self::prepareMembership($e, $eCustomer);
				MembershipLib::create($eMembership);
			}

			$e['status'] = MembershipRequest::ACCEPTED;
			$e['customer'] = $eCustomer;
			$e['membership'] = $eMembership;

			MembershipRequest::model()
				->select(['status', 'customer', 'membership'])
				->update($e);

			ContractWaitingLib::createByMembershipRequest($e, $eCustomer);

			SubscriptionInvitationLib::acceptByMembershipRequest($e, $eCustomer);

		// ⚠️ Le cadriciel n'a pas de savepoint : `rollBack()` vide la pile entière, donc ce qu'il
		// défait est tout l'appel, fiche client et adhésion comprises.
		$fw->validate(
			onOk: fn() => MembershipRequest::model()->commit(),
			onKo: fn() => MembershipRequest::model()->rollBack()
		);

		self::sendAccepted($e, $eCustomer);

	}

	/**
	 * Le foyer de la demande, créé chez le collectif avec son invitation à ouvrir un compte.
	 *
	 * Un adhérent est un particulier, dont le pays est celui de l'AMAP : la demande ne pose ni l'un
	 * ni l'autre, et le client ne se construit pas sans eux. C'est le chemin de `page/customer.p.php`,
	 * à ceci près que les valeurs viennent de la demande et non d'un formulaire du bureau.
	 */
	private static function createCustomer(MembershipRequest $e): \selling\Customer {

		$e->expects(['hasAccount']);

		$eCustomer = new \selling\Customer([
			'structure' => $e['amap'],
			'user' => new \user\User()
		]);

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'phone', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $e['firstName'],
			'lastName' => $e['lastName'],
			'email' => $e['email'],
			'phone' => $e['phone'],
			'deliveryCountry' => $e['amap']['legalCountry']['id'],
			'invoiceCountry' => $e['amap']['legalCountry']['id']
		], new \PropertyList('create'));

		// Une adresse qui a déjà un compte entre par l'accueil de ce compte (`enter()`) : l'invitation
		// à en créer un lui ferait un second e-mail et une seconde porte vers la même fiche.
		\selling\CustomerLib::createForAmap($eCustomer, invite: ($e['hasAccount'] === FALSE));

		return $eCustomer;

	}

	/**
	 * L'adhésion que l'acceptation crée, valide et venue du formulaire.
	 *
	 * Valide dès l'acceptation, comme celle que le bureau saisit (`MembershipLib::getNew()`) : la
	 * souscription n'admet qu'une adhésion valide (`SubscriptionLib`, `cCustomerMembershipValid`), et
	 * rien ne fait passer une adhésion attendue à valide. Le règlement de la cotisation se suit sur
	 * sa vente, pas sur l'adhésion.
	 *
	 * Les deux dates viennent de `MembershipLib`, qui sait déjà prolonger : un foyer reconnu dont
	 * l'adhésion court encore repart au lendemain de son échéance, et c'est ce qui fait de CL-74 un
	 * renouvellement plutôt qu'un doublon.
	 */
	private static function prepareMembership(MembershipRequest $e, \selling\Customer $eCustomer): Membership {

		$startAt = MembershipLib::getDefaultStartAt($eCustomer);

		// Une demande reçue sans cotisation prend le tarif que le bureau a choisi en l'acceptant
		// (`getPropertiesAccept()`), dont `build()` a figé le nom. Le nom suffit à retrouver le montant :
		// deux tarifs d'une AMAP ne portent jamais le même (`MembershipPrice::name.duplicate`).
		if($e['amount'] === NULL and $e['priceName'] !== NULL) {
			$amount = $e['eConfiguration']['cMembershipPrice']->find(fn(MembershipPrice $eMembershipPrice) => $eMembershipPrice['name'] === $e['priceName'])->first()['amount'];
		} else {
			$amount = $e['amount'];
		}

		return new Membership([
			'amap' => $e['amap'],
			'customer' => $eCustomer,
			'eConfiguration' => $e['eConfiguration'],
			'amount' => $amount,
			'priceName' => $e['priceName'],
			'method' => $e['method'],
			'startAt' => $startAt,
			'endAt' => MembershipLib::getDefaultEndAt($e['eConfiguration'], $startAt),
			'status' => Membership::VALID,
			'source' => Membership::FORM
		]);

	}

	/**
	 * Le refus, et avec lui celui du partage que la demande portait : l'invitation qui l'a fait naître
	 * se clôt dans la même transaction, pour que le titulaire ne lise jamais une invitation qui attend
	 * un bureau qui a déjà répondu.
	 *
	 * Le message reste nul quand le bureau n'en écrit pas, et le foyer reçoit alors le refus sans
	 * explication : c'est ce que l'écran annonce sous le champ.
	 */
	public static function refuse(MembershipRequest $e): void {

		$e->expects(['amap', 'firstName', 'email', 'refusedReason']);

		MembershipRequest::model()->beginTransaction();

			// Rien n'est encore écrit : la transaction se clôt sans rien défaire, comme dans `ask()`.
			self::lockForAnswer(new \Collection([$e]));

			if($e->acceptRefuse() === FALSE) {
				MembershipRequest::model()->commit();
				self::failAnswer($e, 'acceptRefuse');
			}

			$e['status'] = MembershipRequest::REFUSED;
			$e['refusedAt'] = new \Sql('NOW()');

			MembershipRequest::model()
				->select(['status', 'refusedAt', 'refusedReason'])
				->update($e);

			SubscriptionInvitationLib::declineByMembershipRequest($e);

		MembershipRequest::model()->commit();

		self::sendRefused($e);

	}

	/**
	 * Les demandes d'un lot se tranchent dans une seule AMAP : le panneau pèse sa capacité, ses tarifs
	 * et ses demandes en attente, qu'une sélection de deux AMAP mêlerait. Sans plafond (Q3) : le lot
	 * ne prend que les demandes en attente de l'AMAP, chacune une fois.
	 */
	public static function validateCollection(\Collection $cMembershipRequest): \structure\Structure {

		if($cMembershipRequest->getColumnCollection('amap', 'amap')->count() > 1) {
			throw new \NotExpectedAction('Membership requests of more than one AMAP');
		}

		return $cMembershipRequest->first()['amap'];

	}

	/**
	 * Les contrats encore complets que chaque demande a demandés, comme
	 * `ContractWaitingLib::getFullByMembershipRequest()` pour une seule, sur une lecture des contrats
	 * de l'AMAP faite une fois pour le lot.
	 */
	public static function fillContractFull(\structure\Structure $eStructure, \Collection $cMembershipRequest): void {

		$cContractFull = ContractWaitingLib::getFullByAmap($eStructure);

		foreach($cMembershipRequest as $eMembershipRequest) {

			$contracts = $eMembershipRequest['contracts'] ?? [];

			$eMembershipRequest['cContractFull'] = $cContractFull->find(fn(Contract $eContract) => in_array($eContract['id'], $contracts, TRUE));

		}

	}

	/**
	 * Ce que le panneau et l'écriture d'un lot lisent sur chaque demande : la configuration de l'AMAP,
	 * lue une fois, l'adhésion qui court et les invitations (`fillMembershipCovered()`), et l'ordre
	 * d'arrivée de la file (`getByAmap()`), celui où le lot s'écrit.
	 */
	public static function prepareCollection(\Collection $cMembershipRequest, Configuration $eConfiguration): void {

		foreach($cMembershipRequest as $eMembershipRequest) {
			$eMembershipRequest['eConfiguration'] = $eConfiguration;
		}

		$cMembershipRequest->sort(['createdAt', 'id']);

		self::fillMembershipCovered($cMembershipRequest->first()['amap'], $cMembershipRequest);

	}

	/**
	 * Chaque demande du lot, dans l'ordre d'arrivée, par `accept()` : sa transaction, son verrou et ses
	 * courriels. Une demande tranchée par un autre membre du bureau depuis l'ouverture du panneau lève
	 * `status.answered`, qui la nomme, avant que le lot écrive. Tranchée pendant la boucle, elle l'arrête
	 * de même, et les demandes déjà passées restent acceptées, comme les dates déjà annulées d'une
	 * annulation en lot (arbitrage du 23/11).
	 *
	 * @return int Le nombre de demandes acceptées.
	 */
	public static function acceptCollection(\Collection $cMembershipRequest): int {

		// Une lecture verrouillée lit la dernière réponse validée, là où une lecture simple, dans la
		// transaction d'un appelant, lirait l'instantané qu'elle a figé. Rien n'est encore écrit : la
		// transaction se clôt sans rien défaire, comme dans `ask()`, et chaque `accept()` reprend son verrou.
		MembershipRequest::model()->beginTransaction();

			self::lockForAnswer($cMembershipRequest);

		MembershipRequest::model()->commit();

		foreach($cMembershipRequest as $eMembershipRequest) {

			if($eMembershipRequest->acceptAccept() === FALSE) {
				self::failAnswer($eMembershipRequest, 'acceptAccept');
			}

		}

		foreach($cMembershipRequest as $eMembershipRequest) {
			self::accept($eMembershipRequest);
		}

		return $cMembershipRequest->count();

	}

	/**
	 * Comme `acceptCollection()`, par `refuse()` : chaque demande reçoit le même message du bureau.
	 *
	 * @return int Le nombre de demandes refusées.
	 */
	public static function refuseCollection(\Collection $cMembershipRequest): int {

		// Comme `acceptCollection()`.
		MembershipRequest::model()->beginTransaction();

			self::lockForAnswer($cMembershipRequest);

		MembershipRequest::model()->commit();

		foreach($cMembershipRequest as $eMembershipRequest) {

			if($eMembershipRequest->acceptRefuse() === FALSE) {
				self::failAnswer($eMembershipRequest, 'acceptRefuse');
			}

		}

		foreach($cMembershipRequest as $eMembershipRequest) {
			self::refuse($eMembershipRequest);
		}

		return $cMembershipRequest->count();

	}

	/** La file, la plus ancienne en tête : `createdAt` porte l'ordre d'arrivée et lui seul. Le bureau ne voit que les adresses confirmées. */
	public static function getByAmap(\structure\Structure $eStructure, string $status): \Collection {

		$eStructure->expects(['id']);

		return MembershipRequest::model()
			->select(MembershipRequest::getSelection())
			->whereAmap($eStructure)
			->whereStatus($status)
			->whereConfirmedAt('!=', NULL)
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Pose `membershipReused` sur chaque demande : vrai quand l'acceptation a repris une adhésion qui
	 * courait au lieu d'en écrire une (`accept()`), et qu'aucune cotisation n'a donc été demandée.
	 *
	 * Seule l'acceptation écrit une adhésion `FORM` (`prepareMembership()`) : une adhésion saisie par
	 * le bureau n'est donc jamais celle d'une demande, et une adhésion `FORM` n'est celle que de la
	 * première demande acceptée qui la porte, les suivantes l'ayant reprise.
	 */
	public static function fillMembershipReused(\Collection $cMembershipRequest): void {

		$memberships = [];

		foreach($cMembershipRequest as $eMembershipRequest) {
			if($eMembershipRequest['membership']->notEmpty()) {
				$memberships[] = $eMembershipRequest['membership']['id'];
			}
		}

		$cMembershipRequestFirst = ($memberships === []) ? new \Collection() : MembershipRequest::model()
			->select([
				'membership',
				'first' => new \Sql('MIN(id)', 'int')
			])
			->whereMembership('IN', array_unique($memberships))
			->whereStatus(MembershipRequest::ACCEPTED)
			->group('membership')
			->getCollection(NULL, NULL, 'membership');

		foreach($cMembershipRequest as $eMembershipRequest) {

			$eMembership = $eMembershipRequest['membership'];

			$eMembershipRequest['membershipReused'] = (
				$eMembership->notEmpty() and (
					$eMembership['source'] === Membership::OFFICE or
					$cMembershipRequestFirst[$eMembership['id']]['first'] !== $eMembershipRequest['id']
				)
			);

		}

	}

	/**
	 * Les contrats dont chaque demande a demandé la liste d'attente, posés en `cContract`, en une
	 * requête pour toute la file. Un contrat supprimé depuis disparaît de la liste sans rien dire.
	 */
	public static function fillContracts(\Collection $cMembershipRequest): void {

		$contracts = array_merge([], ...array_filter($cMembershipRequest->getColumn('contracts'), is_array(...)));

		$cContract = ($contracts === []) ? new \Collection() : Contract::model()
			->select(['id', 'name'])
			->whereId('IN', array_unique($contracts))
			->getCollection(NULL, NULL, 'id');

		foreach($cMembershipRequest as $eMembershipRequest) {
			$eMembershipRequest['cContract'] = ($eMembershipRequest['contracts'] === NULL) ? new \Collection() : $cContract->find(fn(Contract $eContract) => in_array($eContract['id'], $eMembershipRequest['contracts'], TRUE));
		}

	}

	/**
	 * Les autres demandes du même foyer probable, posées sur chaque demande : `cMembershipRequestHousehold`
	 * pour même nom et même adresse, `cMembershipRequestSameName` et `cMembershipRequestSameAddress`
	 * quand une seule des deux se retrouve. La cotisation se paie par foyer quand l'AMAP le règle ainsi,
	 * et le bureau qui accepte la seconde doit savoir que la première existe.
	 *
	 * Les demandes comparées sont celles que le bureau voit, en attente ou acceptées : une demande
	 * refusée ne fait entrer personne. Le nom se compare sans la casse, l'adresse aussi sans la
	 * ponctuation, que chacun écrit à sa façon ; une adresse vide ne rapproche rien.
	 */
	public static function fillHouseholds(\structure\Structure $eStructure, \Collection $cMembershipRequest): void {

		$cMembershipRequestCompared = MembershipRequest::model()
			->select(['id', 'firstName', 'lastName', 'fields', 'status', 'customer' => ['status']])
			->whereAmap($eStructure)
			->whereStatus('IN', [MembershipRequest::WAITING, MembershipRequest::ACCEPTED])
			->whereConfirmedAt('!=', NULL)
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		$keys = [];

		foreach($cMembershipRequestCompared as $eMembershipRequestCompared) {
			$keys[$eMembershipRequestCompared['id']] = self::getHouseholdKeys($eMembershipRequestCompared);
		}

		foreach($cMembershipRequest as $eMembershipRequest) {

			[$name, $address] = self::getHouseholdKeys($eMembershipRequest);

			$eMembershipRequest['cMembershipRequestHousehold'] = new \Collection();
			$eMembershipRequest['cMembershipRequestSameName'] = new \Collection();
			$eMembershipRequest['cMembershipRequestSameAddress'] = new \Collection();

			foreach($cMembershipRequestCompared as $id => $eMembershipRequestCompared) {

				if($id === $eMembershipRequest['id']) {
					continue;
				}

				[$nameCompared, $addressCompared] = $keys[$id];

				$sameName = ($name === $nameCompared);
				$sameAddress = ($address !== NULL and $address === $addressCompared);

				if($sameName and $sameAddress) {
					$eMembershipRequest['cMembershipRequestHousehold'][$id] = $eMembershipRequestCompared;
				} else if($sameName) {
					$eMembershipRequest['cMembershipRequestSameName'][$id] = $eMembershipRequestCompared;
				} else if($sameAddress) {
					$eMembershipRequest['cMembershipRequestSameAddress'][$id] = $eMembershipRequestCompared;
				}

			}

		}

	}

	/** @return array{0: string, 1: ?string} */
	private static function getHouseholdKeys(MembershipRequest $e): array {

		$address = $e->getField(MembershipRequest::FIELD_ADDRESS);

		if(is_string($address)) {
			$address = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($address)));
		}

		return [
			mb_strtolower($e['lastName']),
			($address === NULL or $address === '') ? NULL : $address
		];

	}

	/**
	 * La dernière demande acceptée de chaque adhérent, posée en `eMembershipRequest` : c'est elle qui
	 * porte ce que le foyer a répondu au formulaire, les réponses n'étant jamais recopiées sur sa fiche.
	 * Un adhérent inscrit par le bureau n'en a aucune et reçoit une demande vide.
	 *
	 * Indexée par client, une ligne remplace la précédente (`ModuleModel::addToCollection()`) : le tri
	 * croissant laisse donc à chacun sa dernière demande, comme `MembershipLib::fillForCustomers()`.
	 */
	public static function fillForCustomers(\structure\Structure $eStructure, \Collection $cCustomer): void {

		$cMembershipRequest = MembershipRequest::model()
			->select(['id', 'customer', 'fields'])
			->whereAmap($eStructure)
			->whereStatus(MembershipRequest::ACCEPTED)
			->whereCustomer('IN', $cCustomer)
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'customer');

		foreach($cCustomer as $eCustomer) {
			$eCustomer['eMembershipRequest'] = $cMembershipRequest->offsetExists($eCustomer['id']) ? $cMembershipRequest[$eCustomer['id']] : new MembershipRequest();
		}

	}

	/** Les trois compteurs de l'en-tête, en une requête, sur les seules adresses confirmées. Un état sans ligne rend zéro et non rien. */
	public static function getCounts(\structure\Structure $eStructure): array {

		$counts = [
			MembershipRequest::WAITING => 0,
			MembershipRequest::ACCEPTED => 0,
			MembershipRequest::REFUSED => 0
		];

		$cMembershipRequest = MembershipRequest::model()
			->select(['status', 'total' => new \Sql('COUNT(*)', 'int')])
			->whereAmap($eStructure)
			->whereConfirmedAt('!=', NULL)
			->group('status')
			->getCollection(NULL, NULL, 'status');

		foreach($cMembershipRequest as $status => $eMembershipRequest) {
			$counts[$status] = $eMembershipRequest['total'];
		}

		return $counts;

	}

	/**
	 * La fusion de deux fiches clientes : les demandes suivent la fiche conservée.
	 *
	 * Écriture de masse, donc un tableau de valeurs : un élément porteur d'un id réduirait la portée
	 * de l'`UPDATE` à sa seule ligne (`Module::getUpdateCondition()`). Aucune suppression, aucune clé
	 * unique ne s'y heurte, les demandes des deux fiches formant un seul historique.
	 */
	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		MembershipRequest::model()
			->whereCustomer($eCustomerFrom)
			->whereAmap($eCustomerFrom['structure'])
			->update(['customer' => $eCustomerTo]);

	}

	/** À la personne qui a fait la demande, le lien qui confirme son adresse. */
	private static function sendConfirm(MembershipRequest $e): void {

		new \mail\SendLib()
			->setStructure($e['amap'])
			->setFromName($e['amap']['name'])
			->setTo($e['email'])
			->setReplyTo($e['amap']['legalEmail'])
			->setContent(...MembershipRequestUi::getConfirmMail($e))
			->send();

	}

	/** R-73, au bureau : l'adresse légale du collectif, un envoi par demande confirmée. */
	private static function sendReceived(MembershipRequest $e): void {

		$eStructure = $e['amap'];

		new \mail\SendLib()
			->setStructure($eStructure)
			->setFromName($eStructure['name'])
			->setTo($eStructure['legalEmail'])
			->setContent(...MembershipRequestUi::getReceivedMail($e))
			->send();

	}

	private static function sendAccepted(MembershipRequest $e, \selling\Customer $eCustomer): void {

		new \mail\SendLib()
			->setStructure($e['amap'])
			->setCustomer($eCustomer)
			->setFromName($e['amap']['name'])
			->setTo($e['email'])
			->setReplyTo($e['amap']['legalEmail'])
			->setContent(...MembershipRequestUi::getAcceptedMail($e))
			->send();

	}

	private static function sendRefused(MembershipRequest $e): void {

		new \mail\SendLib()
			->setStructure($e['amap'])
			->setFromName($e['amap']['name'])
			->setTo($e['email'])
			->setReplyTo($e['amap']['legalEmail'])
			->setContent(...MembershipRequestUi::getRefusedMail($e))
			->send();

	}

}
?>
