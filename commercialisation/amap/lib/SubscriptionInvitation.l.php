<?php
namespace amap;

class SubscriptionInvitationLib extends SubscriptionInvitationCrud {

	/**
	 * Le titulaire choisit l'adresse, le retrait et, avec la cotisation par ménage, le ménage. Le
	 * règlement ne se poste pas : seul le titulaire règle, la moitié chacun demandant au second adhérent
	 * ses propres chèques chez le producteur, ce qu'aucune fiche ne lui ouvre.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['email', 'pickup', 'household'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return [];
	}

	/** L'invitation qu'un titulaire prépare, garnie de ce que la porte et les étapes lisent. */
	public static function getNew(Subscription $eSubscription): SubscriptionInvitation {

		$eSubscription->expects(['customer' => ['user', 'email'], 'contract' => ['producer' => ['amap']]]);

		$eCustomer = $eSubscription['customer'];

		// Le titulaire se reconnaît à l'adresse de sa fiche comme à celle de son compte, qui ne
		// coïncident pas toujours : la fiche a pu être saisie par le bureau.
		$emailsHolder = array_filter([
			$eCustomer['email'],
			$eCustomer['user']->empty() ? NULL : \user\UserLib::getById($eCustomer['user'], ['email'])['email']
		]);

		// L'invitation qui court porte la souscription chargée ici, et non son seul identifiant : la fiche
		// du titulaire lit par elle ce qui empêche l'invité de répondre (`SubscriptionInvitation::getShareRefusal()`).
		$eSubscriptionInvitationRunning = self::getRunningBySubscription($eSubscription);

		if($eSubscriptionInvitationRunning->notEmpty()) {
			$eSubscriptionInvitationRunning['subscription'] = $eSubscription;
			$eSubscriptionInvitationRunning['shareRefusal'] = $eSubscriptionInvitationRunning->getShareRefusal();
		}

		return new SubscriptionInvitation([
			'subscription' => $eSubscription,
			'emailsHolder' => array_map(mb_strtolower(...), $emailsHolder),
			'pickup' => SubscriptionInvitation::ALTERNATE,
			'payment' => SubscriptionInvitation::HOLDER,
			'household' => FALSE,
			'eConfiguration' => $eSubscription['contract']['producer']['amap']->conf(Configuration::class),
			'eSubscriptionInvitationRunning' => $eSubscriptionInvitationRunning
		]);

	}

	/**
	 * Ce que la fiche du titulaire lit d'une invitation : le nom de la demande d'adhésion, qui nomme
	 * l'invité dès qu'il a accepté, l'adresse ne le nommant que tant qu'il n'a pas répondu.
	 */
	private static function getSelectionHolder(): array {

		$properties = SubscriptionInvitation::getSelection();
		$properties['membershipRequest'] = ['firstName', 'lastName'];

		return $properties;

	}

	/** L'invitation qui attend encore une réponse, vide s'il n'y en a pas. */
	public static function getRunningBySubscription(Subscription $eSubscription): SubscriptionInvitation {

		return SubscriptionInvitation::whereRunning(SubscriptionInvitation::model())
			->select(self::getSelectionHolder())
			->whereSubscription($eSubscription)
			->get();

	}

	/**
	 * La dernière invitation de la souscription, quel que soit son état : la fiche du titulaire y lit
	 * celle qui attend, ou la réponse de la précédente, et celle du bureau le ménage déclaré.
	 */
	public static function getLastBySubscription(Subscription $eSubscription): SubscriptionInvitation {

		return SubscriptionInvitation::model()
			->select(self::getSelectionHolder())
			->whereSubscription($eSubscription)
			->sort(['id' => SORT_DESC])
			->get();

	}

	/**
	 * Le second adhérent est entré par une invitation qui le déclarait du même ménage, et le collectif
	 * cotise toujours par ménage : le bureau le lit sur la fiche, la déclaration du titulaire valant
	 * dispense d'adhérer. Un second désigné par le producteur ne l'est jamais.
	 */
	public static function isHousehold(Subscription $eSubscription): bool {

		$eSubscription->expects(['customerSecond', 'contract' => ['producer' => ['amap']]]);

		if(
			$eSubscription['customerSecond']->empty() or
			$eSubscription['contract']['producer']['amap']->conf(Configuration::class)['membershipPer'] !== Configuration::HOUSEHOLD
		) {
			return FALSE;
		}

		return SubscriptionInvitation::model()
			->whereSubscription($eSubscription)
			->whereStatus(SubscriptionInvitation::ACCEPTED)
			->whereCustomer($eSubscription['customerSecond'])
			->whereHousehold(TRUE)
			->exists();

	}

	/**
	 * Les invitations qui attendent la réponse de ce compte, pour son accueil : celles envoyées à son
	 * adresse, dans un collectif encore ouvert, que la page de réponse exige (`/amap/{id}/partager`).
	 * Une colonne `email` se compare sans la casse (collation `general`), comme
	 * `SubscriptionInvitation::canAnswer()` compare l'adresse du compte qui répond.
	 *
	 * Un compte dont l'adresse n'est pas vérifiée n'en voit aucune : n'importe qui ouvre un compte à
	 * n'importe quelle adresse, et la carte porte le jeton. Hors de l'accueil, le lien ne part qu'à
	 * l'adresse invitée, par l'e-mail.
	 */
	public static function getSentByUser(\user\User $eUser): \Collection {

		$eUser->expects(['email', 'verified']);

		if($eUser->isVerified() === FALSE) {
			return new \Collection();
		}

		$cSubscriptionInvitation = SubscriptionInvitation::whereSent(SubscriptionInvitation::model())
			->select([
				'token', 'expiresAt',
				'subscription' => [
					'customer' => ['name'],
					'contract' => [
						'name',
						'producer' => [
							'producer' => ['name'],
							'amap' => ['name', 'logo', 'defaultLogo', 'status']
						]
					]
				]
			])
			->whereEmail($eUser['email'])
			->sort(['id' => SORT_ASC])
			->getCollection();

		return $cSubscriptionInvitation->find(fn(SubscriptionInvitation $e) => $e['subscription']['contract']['producer']['amap']->active());

	}

	/** L'invitation que le lien désigne, bornée au collectif de l'adresse : un jeton ne se suit que chez lui. */
	public static function getByToken(\structure\Structure $eStructure, string $token): SubscriptionInvitation {

		if($token === '') {
			return new SubscriptionInvitation();
		}

		$e = SubscriptionInvitation::model()
			->select(SubscriptionInvitation::getSelection())
			->whereToken($token)
			->get();

		if($e->empty() or $e['subscription']['contract']['producer']['amap']->is($eStructure) === FALSE) {
			return new SubscriptionInvitation();
		}

		$e['eConfiguration'] = $eStructure->conf(Configuration::class);

		return $e;

	}

	/**
	 * L'invitation, refusée quand la souscription a trouvé son second adhérent ou une autre invitation
	 * en cours depuis que le panneau s'est ouvert.
	 *
	 * ⚠️ Le verrou de la souscription est la première lecture de la transaction : InnoDB fige
	 * l'instantané à la première lecture, et la relecture qui suit ne verrait pas une invitation que
	 * l'autre envoi vient de valider. Aucun `UNIQUE` ne peut trancher à sa place, la table gardant les
	 * invitations passées.
	 */
	public static function create(SubscriptionInvitation $e): void {

		$e->expects(['subscription', 'eConfiguration']);

		SubscriptionInvitation::model()->beginTransaction();

			$eSubscriptionLocked = Subscription::model()
				->select(['customerSecond'])
				->whereId($e['subscription'])
				->getForUpdate();

			if($eSubscriptionLocked['customerSecond']->notEmpty()) {
				SubscriptionInvitation::model()->commit();
				SubscriptionInvitation::fail('subscription.second');
				return;
			}

			if(self::getRunningBySubscription($e['subscription'])->notEmpty()) {
				SubscriptionInvitation::model()->commit();
				SubscriptionInvitation::fail('subscription.running');
				return;
			}

			$e['token'] = $e->getNewToken();
			$e['expiresAt'] = date('Y-m-d', \Clock::shift('+'.$e['eConfiguration']['formConfirmDays'].' days'));
			$e['status'] = SubscriptionInvitation::SENT;

			parent::create($e);

		SubscriptionInvitation::model()->commit();

		self::sendInvitation($e);

	}

	/**
	 * Ce que la réponse de ce compte demande : la fiche qu'il a déjà dans le collectif, et s'il doit
	 * d'abord adhérer. Le ménage déclaré ne dispense d'adhérer que tant que le collectif garde la
	 * cotisation par ménage, et un collectif qui n'exige pas l'adhésion n'en demande à personne.
	 *
	 * La fiche est celle du compte, ou à défaut celle que le bureau a saisie à l'adresse invitée, que
	 * le bureau retrouve de la même façon quand il reçoit une demande (`MembershipRequestLib`). Une
	 * fiche sans compte qui revient ici est donc toujours une fiche trouvée par l'adresse, que
	 * `accept()` rattache au compte.
	 */
	public static function prepareAnswer(SubscriptionInvitation $e, \user\User $eUser): void {

		$e->expects(['email', 'household', 'eConfiguration', 'subscription' => ['contract' => ['producer' => ['amap']]]]);

		$eStructureAmap = $e['subscription']['contract']['producer']['amap'];
		$eConfiguration = $e['eConfiguration'];

		$eCustomer = \selling\CustomerLib::getByUserAndStructure($eUser, $eStructureAmap);
		$customerOwned = $eCustomer->notEmpty();

		if($eCustomer->empty()) {
			$eCustomer = self::getCustomerByInvitedEmail($e, $eUser, $eStructureAmap);
		}

		if($eCustomer->notEmpty() and $eCustomer->acceptAmapHome() === FALSE) {
			$eCustomer = new \selling\Customer();
		}

		$e['eCustomerInvited'] = $eCustomer;
		$e['householdCovered'] = ($e['household'] and $eConfiguration['membershipPer'] === Configuration::HOUSEHOLD);

		if($e['householdCovered'] or $eConfiguration->hasFeature('membership') === FALSE) {
			$e['membershipNeeded'] = FALSE;
		} else {
			$e['membershipNeeded'] = ($eCustomer->empty() or SubscriptionLib::isMembershipMissing($eStructureAmap, $eCustomer));
		}

		// La demande d'adhésion se lit sur l'écran des demandes, que le formulaire d'adhésion ouvre : un
		// collectif qui ne l'a pas allumé n'y verrait jamais celle de l'invité.
		$e['membershipAskable'] = ($e['membershipNeeded'] and $eConfiguration->hasFeature('form'));

		// Un compte non vérifié ne reçoit jamais la fiche saisie à l'adresse (`getCustomerByInvitedEmail()`) :
		// l'invitation lui dit qu'une adresse confirmée la retrouverait, qu'une telle fiche existe ou non,
		// pour ne rien en révéler. Un compte qui a déjà la sienne, même retirée, n'en retrouverait pas
		// d'autre : la fiche d'un compte passe avant celle de l'adresse.
		$e['emailVerificationAsked'] = ($e['membershipNeeded'] and $customerOwned === FALSE and $eUser->isVerified() === FALSE);

	}

	/**
	 * La fiche que le collectif tient à l'adresse invitée, quand elle n'a pas encore de compte.
	 *
	 * Le compte doit avoir prouvé qu'il tient la boite de cette adresse : le jeton n'en est pas la
	 * preuve, un e-mail se transférant, et la fiche rattachée ouvre au compte ce que le bureau y a
	 * saisi. Une fiche qui a déjà un compte est celle de ce compte, l'adresse d'un compte étant
	 * unique : elle ne se prend pas.
	 */
	private static function getCustomerByInvitedEmail(SubscriptionInvitation $e, \user\User $eUser, \structure\Structure $eStructureAmap): \selling\Customer {

		if($eUser->isVerified() === FALSE) {
			return new \selling\Customer();
		}

		$eCustomer = \selling\CustomerLib::getByEmailAndStructureKept($e['email'], $eStructureAmap);

		return ($eCustomer->notEmpty() and $eCustomer['user']->empty()) ? $eCustomer : new \selling\Customer();

	}

	/**
	 * La demande d'adhésion que l'invité envoie en acceptant : son identité vient de son compte, son
	 * adresse de l'invitation, dont le jeton prouve qu'il la reçoit. Elle ne demande aucune liste
	 * d'attente, l'invité entrant dans une souscription qui a déjà sa place.
	 */
	public static function getNewMembershipRequest(SubscriptionInvitation $e, \user\User $eUser, \structure\Structure $eStructureAmap): MembershipRequest {

		$eUserIdentity = \user\UserLib::getById($eUser['id'], ['firstName', 'lastName', 'phone']);

		$eMembershipRequest = MembershipRequestLib::getNew($eStructureAmap, $e['eConfiguration']);
		$eMembershipRequest['email'] = $e['email'];
		$eMembershipRequest['firstName'] = $eUserIdentity['firstName'];
		$eMembershipRequest['lastName'] = $eUserIdentity['lastName'];
		$eMembershipRequest['phone'] = $eUserIdentity['phone'];
		$eMembershipRequest['membershipEndAt'] = MembershipLib::getDefaultEndAt($e['eConfiguration'], \Clock::date());

		// La carte ne demande de l'identité que ce que le compte ne porte pas.
		$eMembershipRequest['propertiesAsked'] = array_values(array_filter(['firstName', 'lastName', 'phone'], fn(string $property) => $eMembershipRequest[$property] === NULL));

		return $eMembershipRequest;

	}

	/**
	 * L'invité qui doit adhérer accepte et demande son adhésion dans le même geste. La demande naît
	 * confirmée (`MembershipRequestLib::createConfirmed()`), ou c'est celle qu'il a déjà confirmée à son
	 * adresse, que le bureau tranchera une seule fois. L'invitation attend alors le bureau, sans lien :
	 * il ne sert qu'une fois.
	 *
	 * Une demande non confirmée à la même adresse s'efface au lieu de servir : rien ne dit que l'invité
	 * l'a écrite, le formulaire public étant ouvert à qui connaît l'adresse, et la confirmer ferait
	 * partir au bureau une identité, des listes d'attente et un tarif qu'il n'a pas vus.
	 *
	 * ⚠️ Les verrous en premières instructions, puis la relecture de l'état : la demande, puis la
	 * souscription, puis l'invitation. La demande avant la souscription, comme dans
	 * `MembershipRequestLib::accept()`, pour que le bureau ne la tranche pas entre la lecture et le lien.
	 */
	public static function ask(SubscriptionInvitation $e, MembershipRequest $eMembershipRequest, \user\User $eUser): void {

		$e->expects(['subscription' => ['customer', 'contract' => ['producer' => ['amap', 'producer' => ['name']]]], 'eConfiguration']);

		SubscriptionInvitation::model()->beginTransaction();

			$eMembershipRequestWaiting = MembershipRequestLib::lockWaitingByEmail($eMembershipRequest['amap'], $e['eConfiguration'], $e['email']);

			$eSubscriptionLocked = Subscription::model()
				->select(['customerSecond', 'status', 'endAt'])
				->whereId($e['subscription'])
				->getForUpdate();

			$eSubscriptionInvitationLocked = self::getForAnswer($e);

			self::prepareAnswer($e, $eUser);

			$fail = self::getAskRefusal($e, $eUser, $eSubscriptionInvitationLocked, $eSubscriptionLocked);

			if($fail !== NULL) {
				SubscriptionInvitation::model()->commit();
				SubscriptionInvitation::fail($fail, ['producer' => $e['subscription']['contract']['producer']['producer']['name']]);
				return;
			}

			$e['membershipRequestKept'] = ($eMembershipRequestWaiting->notEmpty() and $eMembershipRequestWaiting['confirmedAt'] !== NULL);

			if($e['membershipRequestKept']) {
				$eMembershipRequest = $eMembershipRequestWaiting;
			} else {

				if($eMembershipRequestWaiting->notEmpty()) {
					MembershipRequestLib::delete($eMembershipRequestWaiting);
				}

				MembershipRequestLib::createConfirmed($eMembershipRequest);

			}

			$e['status'] = SubscriptionInvitation::ASKED;
			$e['membershipRequest'] = $eMembershipRequest;
			$e['token'] = NULL;
			$e['answeredAt'] = \Clock::datetime();

			self::update($e, ['status', 'membershipRequest', 'token', 'answeredAt']);

		SubscriptionInvitation::model()->commit();

		// Une demande déjà confirmée a eu son avis au bureau : seule celle qui naît ici l'apprend maintenant.
		if($e['membershipRequestKept'] === FALSE) {
			MembershipRequestLib::notifyReceived($eMembershipRequest);
		}

	}

	/**
	 * Le nom du refus de la demande, lu sous les deux verrous, ou `NULL` quand elle passe.
	 *
	 * La souscription y repose les termes d'état de `SubscriptionInvitation::getShareRefusal()`, un
	 * arrêt pouvant être accepté pendant que l'invité répond. Le statut du producteur ne s'y relit pas :
	 * un producteur retiré livre jusqu'à leur fin les souscriptions qu'il garde, et une réponse passée
	 * juste avant son retrait suit un ordre légitime.
	 */
	private static function getAskRefusal(SubscriptionInvitation $e, \user\User $eUser, SubscriptionInvitation $eSubscriptionInvitationLocked, Subscription $eSubscriptionLocked): ?string {

		if($eSubscriptionInvitationLocked->isSent() === FALSE) {
			return 'status.answered';
		} else if($eSubscriptionLocked['status'] !== Subscription::SIGNED) {
			return 'subscription.stopped';
		} else if(SubscriptionLib::isRunning($eSubscriptionLocked) === FALSE) {
			return 'subscription.ended';
		} else if($e->canAnswer($eUser) === FALSE) {
			return 'email.account';
		} else if($eSubscriptionLocked['customerSecond']->notEmpty()) {
			return 'subscription.second';
		} else if($e['membershipNeeded'] === FALSE) {
			return 'customer.member';
		} else if($e['membershipAskable'] === FALSE) {
			return 'customer.form';
		} else if($e['eCustomerInvited']->is($e['subscription']['customer'])) {
			return 'customer.holder';
		} else {
			return NULL;
		}

	}

	/** L'invitation d'une demande d'adhésion que le bureau n'a pas encore tranchée, vide s'il n'y en a pas. */
	public static function fillByMembershipRequests(\Collection $cMembershipRequest): void {

		$cSubscriptionInvitation = $cMembershipRequest->empty() ? new \Collection() : SubscriptionInvitation::model()
			->select([
				'status', 'membershipRequest',
				'subscription' => ['customer' => ['firstName', 'lastName', 'name', 'type'], 'contract' => ['name']]
			])
			->whereMembershipRequest('IN', $cMembershipRequest)
			->whereStatus(SubscriptionInvitation::ASKED)
			->sort(['id' => SORT_ASC])
			->getCollection();

		foreach($cMembershipRequest as $eMembershipRequest) {
			$eMembershipRequest['cSubscriptionInvitation'] = $cSubscriptionInvitation->find(fn(SubscriptionInvitation $eSubscriptionInvitation) => $eSubscriptionInvitation['membershipRequest']->is($eMembershipRequest));
		}

	}

	/**
	 * Le bureau a accepté la demande : chaque invitation qui l'attendait fait entrer l'invité dans le
	 * partage, avec la fiche née de la demande. Une souscription qui a trouvé un second adhérent, ou qui
	 * ne court plus, clôt l'invitation sans partage : l'adhésion, elle, est acceptée.
	 *
	 * Dans la transaction de `MembershipRequestLib::accept()`. Chaque souscription se verrouille avant de
	 * relire son invitation, dans l'ordre de `accept()` : un retrait du titulaire pendant la décision du
	 * bureau passe avant ou après, jamais entre les deux.
	 */
	public static function acceptByMembershipRequest(MembershipRequest $eMembershipRequest, \selling\Customer $eCustomer): void {

		$cSubscriptionInvitation = SubscriptionInvitation::model()
			->select(SubscriptionInvitation::getSelection())
			->whereMembershipRequest($eMembershipRequest)
			->whereStatus(SubscriptionInvitation::ASKED)
			->getCollection();

		foreach($cSubscriptionInvitation as $eSubscriptionInvitation) {

			$eSubscriptionLocked = Subscription::model()
				->select(['customer', 'customerSecond', 'status', 'endAt'])
				->whereId($eSubscriptionInvitation['subscription'])
				->getForUpdate();

			if(self::getForAnswer($eSubscriptionInvitation)['status'] !== SubscriptionInvitation::ASKED) {
				continue;
			}

			// Signée, comme à l'envoi de l'invitation (`SubscriptionInvitation::acceptCreate()`) : une
			// résiliée court encore sur ses dates gardées, et ne se partage pas pour autant.
			$shared = (
				$eSubscriptionLocked['status'] === Subscription::SIGNED and
				SubscriptionLib::isRunning($eSubscriptionLocked) and
				$eSubscriptionLocked['customerSecond']->empty() and
				$eSubscriptionLocked['customer']->is($eCustomer) === FALSE
			);

			$eSubscriptionInvitation['status'] = $shared ? SubscriptionInvitation::ACCEPTED : SubscriptionInvitation::CANCELED;
			$eSubscriptionInvitation['customer'] = $shared ? $eCustomer : new \selling\Customer();
			$eSubscriptionInvitation['answeredAt'] = \Clock::datetime();

			self::update($eSubscriptionInvitation, ['status', 'customer', 'answeredAt']);

			if($shared) {

				// Le règlement et le premier jour partagé se posent avec le second adhérent, comme dans `accept()`.
				$eSubscription = $eSubscriptionInvitation['subscription'];
				$eSubscription['customerSecond'] = $eCustomer;
				$eSubscription['secondPickup'] = $eSubscriptionInvitation['pickup'];

				SubscriptionLib::update($eSubscription, ['customerSecond', 'secondPickup']);

			}

		}

	}

	/**
	 * Le bureau a refusé la demande : les invitations qui l'attendaient se closent, et le titulaire lit
	 * que le contrat n'est pas partagé. Une écriture de masse, d'où le tableau de valeurs : la condition
	 * sur l'état écarte une invitation retirée par le titulaire pendant la décision.
	 */
	public static function declineByMembershipRequest(MembershipRequest $eMembershipRequest): void {

		SubscriptionInvitation::model()
			->whereMembershipRequest($eMembershipRequest)
			->whereStatus(SubscriptionInvitation::ASKED)
			->update([
				'status' => SubscriptionInvitation::DECLINED,
				'answeredAt' => \Clock::datetime()
			]);

	}

	/**
	 * L'invité entre dans le partage : sa fiche du collectif devient le second adhérent, avec le
	 * retrait et le règlement que le titulaire a choisis, et le lien ne sert plus.
	 *
	 * `$eStructureAmap` est le collectif entier, celui de l'adresse que `getByToken()` a borné : la fiche
	 * de l'invité qui n'en a pas encore y naît (`createFromUser()`), et celle que le bureau a saisie à
	 * son adresse reçoit son compte (`prepareAnswer()`).
	 *
	 * ⚠️ La souscription, puis l'invitation, sont verrouillées en premières lectures de la
	 * transaction, pour la raison écrite sur `create()` : deux réponses simultanées, ou une réponse et
	 * un retrait, ne passent qu'une fois.
	 */
	public static function accept(SubscriptionInvitation $e, \user\User $eUser, \structure\Structure $eStructureAmap): void {

		$e->expects(['subscription' => ['customer', 'contract' => ['producer' => ['amap', 'producer' => ['name']]]], 'eConfiguration']);

		SubscriptionInvitation::model()->beginTransaction();

			$eSubscriptionLocked = Subscription::model()
				->select(['customerSecond', 'status', 'endAt'])
				->whereId($e['subscription'])
				->getForUpdate();

			$eSubscriptionInvitationLocked = self::getForAnswer($e);

			self::prepareAnswer($e, $eUser);

			$fail = self::getAcceptRefusal($e, $eUser, $eSubscriptionInvitationLocked, $eSubscriptionLocked);

			if($fail !== NULL) {
				SubscriptionInvitation::model()->commit();
				SubscriptionInvitation::fail($fail, ['producer' => $e['subscription']['contract']['producer']['producer']['name']]);
				return;
			}

			$eCustomer = $e['eCustomerInvited'];
			$attachByEmail = ($eCustomer->notEmpty() and $eCustomer['user']->empty());

			if($attachByEmail) {

				// Relue sous son verrou : le bureau et l'entrée dans l'AMAP (`MembershipRequestLib::enter()`)
				// rattachent eux aussi un compte à la fiche, et le dernier remplacerait l'autre.
				$eCustomerLocked = \selling\Customer::model()
					->select(['user'])
					->whereId($eCustomer)
					->getForUpdate();

				if($eCustomerLocked['user']->notEmpty()) {
					SubscriptionInvitation::model()->commit();
					SubscriptionInvitation::fail('customer.attached');
					return;
				}

				\selling\CustomerLib::associateUser($eCustomer, $eUser);

			} else if($eCustomer->empty()) {
				$eCustomer = \selling\CustomerLib::createFromUser($eUser, $eStructureAmap);
			}

			$e['status'] = SubscriptionInvitation::ACCEPTED;
			$e['customer'] = $eCustomer;
			$e['token'] = NULL;
			$e['answeredAt'] = \Clock::datetime();

			self::update($e, ['status', 'customer', 'token', 'answeredAt']);

			// Le règlement et le premier jour partagé se posent avec le second adhérent
			// (`SubscriptionLib::update()`), seul le retrait vient de l'invitation.
			$eSubscription = $e['subscription'];
			$eSubscription['customerSecond'] = $eCustomer;
			$eSubscription['secondPickup'] = $e['pickup'];

			SubscriptionLib::update($eSubscription, ['customerSecond', 'secondPickup']);

		SubscriptionInvitation::model()->commit();

		// L'invitation à ouvrir un compte que le bureau a envoyée avec la fiche ne sert plus : elle se
		// clôt comme à l'entrée dans l'AMAP, hors de la transaction parce qu'elle ouvre la sienne.
		if($attachByEmail) {

			$eInvite = \selling\CustomerInviteLib::getByCustomer($eCustomer);

			if($eInvite->notEmpty()) {
				\structure\InviteLib::accept($eInvite, $eUser);
			}

		}

	}

	/** Le nom du refus de l'acceptation, lu sous les deux verrous comme celui de la demande (`getAskRefusal()`), ou `NULL` quand elle passe. */
	private static function getAcceptRefusal(SubscriptionInvitation $e, \user\User $eUser, SubscriptionInvitation $eSubscriptionInvitationLocked, Subscription $eSubscriptionLocked): ?string {

		if($eSubscriptionInvitationLocked->isSent() === FALSE) {
			return 'status.answered';
		} else if($eSubscriptionLocked['status'] !== Subscription::SIGNED) {
			return 'subscription.stopped';
		} else if(SubscriptionLib::isRunning($eSubscriptionLocked) === FALSE) {
			return 'subscription.ended';
		} else if($e->canAnswer($eUser) === FALSE) {
			return 'email.account';
		} else if($eSubscriptionLocked['customerSecond']->notEmpty()) {
			return 'subscription.second';
		} else if($e['membershipNeeded']) {
			return 'customer.membership';
		} else if($e['eCustomerInvited']->is($e['subscription']['customer'])) {
			return 'customer.holder';
		} else {
			return NULL;
		}

	}

	/**
	 * L'invité ne partage pas : l'invitation se clôt, et le titulaire peut en envoyer une autre. Le
	 * compte qui refuse porte l'adresse invitée, pour la raison écrite sur `canAnswer()`.
	 */
	public static function decline(SubscriptionInvitation $e, \user\User $eUser): void {

		if($e->canAnswer($eUser) === FALSE) {
			SubscriptionInvitation::fail('email.account');
			return;
		}

		self::close($e, SubscriptionInvitation::DECLINED, fn(SubscriptionInvitation $eSubscriptionInvitationLocked) => $eSubscriptionInvitationLocked->acceptDecline());

	}

	/** Le titulaire retire l'invitation qui attend l'invité ou le bureau, pour corriger l'adresse ou renoncer. */
	public static function cancel(SubscriptionInvitation $e): void {
		self::close($e, SubscriptionInvitation::CANCELED, fn(SubscriptionInvitation $eSubscriptionInvitationLocked) => $eSubscriptionInvitationLocked->isRunning());
	}

	/** `$open` dit, sur l'état relu sous verrou, si celui qui clôt peut encore le faire. */
	private static function close(SubscriptionInvitation $e, string $status, \Closure $open): void {

		SubscriptionInvitation::model()->beginTransaction();

			if($open(self::getForAnswer($e)) === FALSE) {
				SubscriptionInvitation::model()->commit();
				SubscriptionInvitation::fail('status.answered');
				return;
			}

			$e['status'] = $status;
			$e['token'] = NULL;
			$e['answeredAt'] = \Clock::datetime();

			self::update($e, ['status', 'token', 'answeredAt']);

		SubscriptionInvitation::model()->commit();

	}

	/** L'état de l'invitation relu sous son verrou, dans la transaction de l'appelant. */
	private static function getForAnswer(SubscriptionInvitation $e): SubscriptionInvitation {

		return SubscriptionInvitation::model()
			->select(['status', 'expiresAt'])
			->whereId($e)
			->getForUpdate();

	}

	/**
	 * La fusion de deux fiches du même foyer : les invitations acceptées par la fiche absorbée passent
	 * sur celle qu'on garde, qui devient le second adhérent des mêmes souscriptions
	 * (`SubscriptionLib::updateCustomer()`). Une écriture de masse, d'où le tableau de valeurs : aucune
	 * clé unique ne porte sur la personne, les invitations des deux fiches forment un seul historique.
	 */
	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		SubscriptionInvitation::model()
			->whereCustomer($eCustomerFrom)
			->update(['customer' => $eCustomerTo]);

	}

	private static function sendInvitation(SubscriptionInvitation $e): void {

		$e->expects(['subscription' => ['customer' => ['email'], 'contract' => ['producer' => ['amap']]]]);

		$eStructure = $e['subscription']['contract']['producer']['amap'];
		$emailHolder = $e['subscription']['customer']['email'];

		new \mail\SendLib()
			->setStructure($eStructure)
			->setFromName($eStructure['name'])
			->setTo($e['email'])
			->setReplyTo(($emailHolder === NULL) ? $eStructure['legalEmail'] : $emailHolder)
			->setContent(...SubscriptionInvitationUi::getInvitationMail($e))
			->send();

	}

}
?>
