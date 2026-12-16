<?php
namespace network;

/**
 * Les personnes qu'un réseau suit, avec ou sans compte sur Ouvretaferme. Une fiche n'est jamais supprimée : elle
 * passe à INACTIVE quand la personne quitte le réseau.
 *
 * Une fiche suit l'adhésion de son compte au réseau (`synchronizeMember()`), et son compte à la connexion et à la
 * fermeture (`attachByUser()`, `detachByUser()`). Le changement d'adresse d'un compte ne l'écrit pas : seul le
 * réseau écrit l'adresse d'une fiche.
 */
class PersonLib extends PersonCrud {

	/**
	 * Aligne la fiche d'un compte sur son adhésion à un réseau, après l'écriture de l'adhésion et dans sa transaction.
	 *
	 * À l'entrée, la fiche du compte revient ; à défaut, la personne que le réseau suivait sans compte, à l'adresse de
	 * l'invitation acceptée puis à l'adresse vérifiée du compte, le prend, son nom et son adresse tels que le réseau
	 * les a saisis ; à défaut, une fiche naît au nom du compte, sans adresse, celle du compte n'étant lue que par qui
	 * administre le réseau (`\structure\Structure::canManage()`). À la sortie, la fiche reste au compte et garde son
	 * nom, que l'écran ne lira plus sur le compte.
	 */
	public static function synchronizeMember(\structure\Member $eMember): void {

		$eMember->expects(['user', 'structure']);

		$eStructure = \structure\StructureLib::getById($eMember['structure'], ['id', 'type', 'communityType']);

		if($eStructure->isNetwork() === FALSE) {
			return;
		}

		// L'adhésion relue : celle de l'appelant ne porte pas toujours la clé de l'invitation, et la sortie l'a effacée.
		$eMemberWritten = \structure\Member::model()
			->select(['structure', 'status', 'inviteKey'])
			->whereUser($eMember['user'])
			->whereStructure($eStructure)
			->get();

		$eUser = \user\UserLib::getById($eMember['user'], ['id', 'firstName', 'lastName', 'email', 'verified']);

		$ePerson = self::getByUser($eStructure, $eUser);

		if(
			$eMemberWritten->empty() or
			$eMemberWritten['status'] !== \structure\Member::IN
		) {

			if($ePerson->notEmpty()) {

				$ePerson['status'] = Person::INACTIVE;
				$ePerson['firstName'] = $eUser['firstName'];
				$ePerson['lastName'] = $eUser['lastName'];

				self::update($ePerson, ['status', 'firstName', 'lastName']);

			}

			return;

		}

		if($ePerson->empty()) {
			$ePerson = self::getWithoutUser($eStructure, $eMemberWritten, $eUser);
		}

		if($ePerson->notEmpty()) {

			$ePerson['user'] = $eUser;
			$ePerson['status'] = Person::ACTIVE;

			self::update($ePerson, ['user', 'status']);

		} else {

			self::create(new Person([
				'community' => $eStructure,
				'firstName' => $eUser['firstName'],
				'lastName' => $eUser['lastName'],
				'email' => NULL,
				'user' => $eUser,
				'status' => Person::ACTIVE
			]));

		}

	}

	/**
	 * La fiche sans compte qu'une adhésion rattache : à l'adresse de l'invitation acceptée, qu'un lien ne porte pas,
	 * puis à celle du compte, si elle est vérifiée. Celui qui crée un compte à l'adresse d'une personne sans la
	 * vérifier ne devient pas cette personne.
	 */
	private static function getWithoutUser(\structure\Structure $eStructure, \structure\Member $eMember, \user\User $eUser): Person {

		$emails = [];

		$eInvite = \structure\InviteLib::getByMember($eMember);

		if(
			$eInvite->notEmpty() and
			$eInvite['email'] !== NULL
		) {
			$emails[] = $eInvite['email'];
		}

		if(
			$eUser['email'] !== NULL and
			$eUser['verified']
		) {
			$emails[] = $eUser['email'];
		}

		foreach($emails as $email) {

			$ePerson = Person::model()
				->select(['id'])
				->whereCommunity($eStructure)
				->whereEmail($email)
				->whereUser(NULL)
				->get();

			if($ePerson->notEmpty()) {
				return $ePerson;
			}

		}

		return new Person();

	}

	/**
	 * À la connexion d'un compte vérifié, les fiches sans compte à son adresse le prennent, dans chaque réseau où il
	 * n'en a pas déjà une : une personne que le réseau a saisie retrouve sa fiche dès qu'elle a un compte. Écriture de
	 * masse, donc un tableau ; la table ne se relit pas dans son propre `UPDATE`, d'où deux requêtes.
	 */
	public static function attachByUser(\user\User $eUser): void {

		$eUser->expects(['email', 'verified']);

		if(
			$eUser['email'] === NULL or
			$eUser['verified'] === FALSE
		) {
			return;
		}

		// Les fiches du compte, de tous ses réseaux, lues à la connexion sans structure ouverte
		$communities = Person::model()
			->whereUser($eUser)
			->getColumn('community')
			->getIds();

		// Une fiche rattachée dans le même temps par une autre voie ne doit pas empêcher la connexion : elle se
		// rattachera à la suivante.
		try {

			Person::model()
				->whereEmail($eUser['email'])
				->whereUser(NULL)
				->whereCommunity('NOT IN', $communities, if: $communities !== [])
				->update(['user' => $eUser]);

		} catch(\DuplicateException) {
		}

	}

	/**
	 * À la fermeture d'un compte, avant que son adresse ne s'efface (`\user\DropLib::closeNow()`). Dans un réseau où le
	 * compte est encore membre, la fiche garde le compte, qui porte l'adhésion, et perd l'adresse, que le compte ne
	 * porte plus. Ailleurs, ancien membre compris, la fiche reste au réseau avec son nom et son adresse, sans compte.
	 * Écritures de masse, donc des tableaux.
	 */
	public static function detachByUser(\user\User $eUser): void {

		$communities = \structure\Member::model()
			->whereUser($eUser)
			->whereStatus(\structure\Member::IN)
			->getColumn('structure')
			->getIds();

		Person::model()->beginTransaction();

			if($communities !== []) {

				Person::model()
					->whereUser($eUser)
					->whereCommunity('IN', $communities)
					->update(['email' => NULL]);

			}

			Person::model()
				->whereUser($eUser)
				->whereCommunity('NOT IN', $communities, if: $communities !== [])
				->update(['user' => NULL]);

		Person::model()->commit();

	}

	/**
	 * Une adresse corrigée sur la fiche d'une personne qui n'est pas membre du réseau désigne quelqu'un d'autre que le
	 * compte rattaché : la fiche le perd et reprend le nom saisi. La fiche d'un membre garde son compte, qui porte
	 * l'adhésion.
	 */
	public static function update(Person $e, array $properties): void {

		if(
			in_array('email', $properties) and
			$e['email'] !== NULL
		) {
			$e['email'] = mb_strtolower($e['email']);
		}

		Person::model()->beginTransaction();

			if(in_array('email', $properties)) {

				$ePersonWritten = Person::model()
					->select(['community', 'email', 'user'])
					->whereId($e)
					->option('for-update')
					->get();

				if(
					$ePersonWritten['user']->notEmpty() and
					self::isSameEmail($ePersonWritten['email'], $e['email']) === FALSE and
					\structure\MemberLib::isMember($ePersonWritten['user'], $ePersonWritten['community']) === FALSE
				) {

					$e['user'] = new \user\User();
					$properties[] = 'user';

				}

			}

			parent::update($e, $properties);

		Person::model()->commit();

	}

	// La colonne compare les adresses sans la casse : une casse corrigée désigne la même personne.
	private static function isSameEmail(?string $email, ?string $emailOther): bool {

		if(
			$email === NULL or
			$emailOther === NULL
		) {
			return ($email === $emailOther);
		}

		return (mb_strtolower($email) === mb_strtolower($emailOther));

	}

	/**
	 * La fiche se saisit par son nom et son adresse ; à la création, le champ « Ferme » la lie à une ferme du réseau,
	 * ou à une ferme neuve qui ne porte que son nom (`Person::properties()`).
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['firstName', 'lastName', 'email', 'producer'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['firstName', 'lastName', 'email'];
	}

	/**
	 * La fiche d'un compte dans un réseau, vide sans elle. Celle d'un membre suit son adhésion (`synchronizeMember()`).
	 */
	public static function getByUser(\structure\Structure $eStructure, \user\User $eUser): Person {

		return Person::model()
			->select(Person::getSelection())
			->whereCommunity($eStructure)
			->whereUser($eUser)
			->get();

	}

	/**
	 * Une fiche relue dans le réseau de l'adresse : un identifiant d'un autre réseau rend une fiche vide.
	 */
	public static function getByIdForCommunity(\structure\Structure $eStructure, ?int $id): Person {

		if($id === NULL) {
			return new Person();
		}

		return Person::model()
			->select(Person::getSelection() + [
				'createdBy' => ['firstName', 'lastName']
			])
			->whereId($id)
			->whereCommunity($eStructure)
			->get();

	}

	/**
	 * Les fiches d'un réseau dans un état, par nom puis prénom, chacune avec ses fermes et l'adhésion de qui est
	 * membre (`member`). L'annuaire lit les fermes d'un membre sur sa fiche, comme la page de son adhésion.
	 */
	public static function getByCommunity(\structure\Structure $eStructure, string $status): \Collection {

		// Les colonnes seules : le réseau est celui de l'appelant.
		$cPerson = Person::model()
			->select(Person::model()->getProperties())
			->whereCommunity($eStructure)
			->whereStatus($status)
			->sort([
				new \Sql('lastName IS NULL, lastName, firstName, email, id')
			])
			->getCollection(index: 'id');

		self::fillProducers($eStructure, $cPerson);
		self::fillMember($eStructure, $cPerson);

		// Le réseau, relu une fois par l'appelant, porte le droit et l'état de chaque fiche.
		foreach($cPerson as $ePerson) {
			$ePerson['community'] = $eStructure;
		}

		return $cPerson;

	}

	/**
	 * Le nombre de fiches de chaque état : les membres comptent parmi les actives.
	 */
	public static function countByCommunity(\structure\Structure $eStructure): array {

		$cPerson = Person::model()
			->select([
				'status',
				'count' => new \Sql('COUNT(*)', 'int')
			])
			->whereCommunity($eStructure)
			->group('status')
			->getCollection(index: 'status');

		return [
			Person::ACTIVE => $cPerson[Person::ACTIVE]['count'] ?? 0,
			Person::INACTIVE => $cPerson[Person::INACTIVE]['count'] ?? 0
		];

	}

	/**
	 * Les fermes de chaque fiche (`cProducer`), dans le réseau, par nom, avec leur rattachement (`ProducerLib::fillLinked()`).
	 */
	public static function fillProducers(\structure\Structure $eStructure, \Collection $cPerson): void {

		if($cPerson->empty()) {
			return;
		}

		$cProducerPerson = ProducerPerson::model()
			->select([
				'person',
				'producer' => ['name', 'postcode', 'status', 'structureProducer']
			])
			->wherePerson('IN', $cPerson)
			->getCollection();

		$cProducer = new \Collection();

		foreach($cProducerPerson as $eProducerPerson) {
			$cProducer[$eProducerPerson['producer']['id']] = $eProducerPerson['producer'];
		}

		ProducerLib::fillLinked($eStructure, $cProducer);

		foreach($cPerson as $ePerson) {
			$ePerson['cProducer'] = new \Collection();
		}

		foreach($cProducerPerson as $eProducerPerson) {
			$cPerson[$eProducerPerson['person']['id']]['cProducer'][$eProducerPerson['producer']['id']] = $cProducer[$eProducerPerson['producer']['id']];
		}

		foreach($cPerson as $ePerson) {
			$ePerson['cProducer']->sort(['name' => SORT_ASC]);
		}

	}

	/**
	 * La fiche de chaque membre (`ePerson`), relue parmi celles du réseau, vide pour qui n'en a pas.
	 */
	public static function fillMemberPersons(\Collection $ccMember, \Collection $cPerson): void {

		$cPersonByUser = new \Collection();

		foreach($cPerson as $ePerson) {
			if($ePerson['member']->notEmpty()) {
				$cPersonByUser[$ePerson['user']['id']] = $ePerson;
			}
		}

		foreach($ccMember as $cMember) {
			foreach($cMember as $eMember) {
				$eMember['ePerson'] = $cPersonByUser[$eMember['user']['id']] ?? new Person();
			}
		}

	}

	/**
	 * L'adhésion encore valide de chaque fiche liée à un compte (`member`), vide sinon : le nom d'un membre se lit sur
	 * son compte, et sa fiche se lit sur son adhésion.
	 */
	public static function fillMember(\structure\Structure $eStructure, \Collection $cPerson): void {

		$users = [];

		foreach($cPerson as $ePerson) {

			$ePerson['member'] = new \structure\Member();

			if($ePerson['user']->notEmpty()) {
				$users[] = $ePerson['user']['id'];
			}

		}

		if($users === []) {
			return;
		}

		$cMember = \structure\Member::model()
			->select([
				'id',
				'user' => ['firstName', 'lastName']
			])
			->whereStructure($eStructure)
			->whereUser('IN', $users)
			->whereStatus(\structure\Member::IN)
			->getCollection(index: 'user');

		foreach($cPerson as $ePerson) {

			if($ePerson['user']->notEmpty() and $cMember->offsetExists($ePerson['user']['id'])) {
				$ePerson['member'] = $cMember[$ePerson['user']['id']];
			}

		}

	}

	/**
	 * Une fiche à l'adresse d'une invitation à rejoindre le réseau qui attend encore est marquée « Invitation envoyée »
	 * (`invited`), même échue : une seconde invitation à la même adresse serait refusée (`Invite::email.duplicate`), et
	 * l'échue se relance depuis le bloc des invitations. Les adresses se comparent sans la casse : celle d'une
	 * invitation est écrite en minuscules, celle d'une fiche ancienne peut ne pas l'être.
	 */
	public static function fillInvited(\Collection $cPerson, \Collection $cInvite): void {

		$emails = [];

		foreach($cInvite as $eInvite) {

			if($eInvite['email'] !== NULL) {
				$emails[] = mb_strtolower($eInvite['email']);
			}

		}

		foreach($cPerson as $ePerson) {
			$ePerson['invited'] = (
				$ePerson['email'] !== NULL and
				in_array(mb_strtolower($ePerson['email']), $emails, TRUE)
			);
		}

	}

	/**
	 * Une fiche saisie par l'équipe du réseau. À l'adresse d'une personne qui a quitté le réseau, la création ne
	 * refuse rien : la fiche de cette personne revient, avec son nom, sa date et ses fermes, que la saisie ne
	 * réécrit pas, et `restored` le dit à l'écran. La ferme du champ « Ferme » est liée à la fiche dans la même
	 * transaction, créée d'abord quand elle est neuve.
	 */
	public static function create(Person $e): void {

		$e->expects(['community', 'firstName', 'lastName', 'email']);

		// Le champ « Ferme » n'existe qu'au formulaire (`Person::properties()`) : l'adhésion crée une fiche sans ferme.
		$e->add([
			'eProducerNew' => new Producer(),
			'eProducerLinked' => new Producer()
		]);

		// L'adresse s'écrit en minuscules, comme celle d'une invitation (`\structure\InviteLib::create()`).
		if($e['email'] !== NULL) {
			$e['email'] = mb_strtolower($e['email']);
		}

		if(
			$e['firstName'] === NULL and
			$e['lastName'] === NULL and
			$e['email'] === NULL
		) {
			Person::fail('empty');
			return;
		}

		$e['restored'] = FALSE;

		Person::model()->beginTransaction();

			$ePersonOld = ($e['email'] === NULL) ? new Person() : Person::model()
				->select(['id', 'status', 'firstName', 'lastName'])
				->whereCommunity($e['community'])
				->whereEmail($e['email'])
				->whereStatus(Person::INACTIVE)
				->option('for-update')
				->get();

			if($ePersonOld->notEmpty()) {

				$ePersonOld['status'] = Person::ACTIVE;

				parent::update($ePersonOld, ['status']);

				// La fiche revenue garde son nom, que l'écran qui l'annonce lit sur l'élément créé.
				$e['id'] = $ePersonOld['id'];
				$e['firstName'] = $ePersonOld['firstName'];
				$e['lastName'] = $ePersonOld['lastName'];
				$e['restored'] = TRUE;

			} else {

				$e['status'] = Person::ACTIVE;

				try {
					parent::create($e);
				} catch(\DuplicateException) {
					// L'écriture refusée n'a rien écrit, et rollBack() viderait toute la pile, transaction de l'appelant comprise
					Person::model()->commit();
					Person::fail('email.duplicate');
					return;
				}

			}

			$eProducer = $e['eProducerNew'];

			if($eProducer->notEmpty()) {
				ProducerLib::create($eProducer);
			} else {
				$eProducer = $e['eProducerLinked'];
			}

			if($eProducer->notEmpty()) {

				try {

					ProducerPersonLib::create(new ProducerPerson([
						'person' => $e,
						'producer' => $eProducer
					]));

				} catch(\DuplicateException) {
					// Le lien existe déjà, celui d'une fiche qui revient : c'est le résultat voulu
				}

			}

		Person::model()->commit();

	}

	/**
	 * Une invitation à rejoindre un réseau fait revenir la personne partie qu'elle désigne par son adresse : sa fiche
	 * reparait parmi les personnes du réseau, marquée « Invitation envoyée ». Appelée après l'écriture de
	 * l'invitation et dans sa transaction (`\structure\InviteLib::create()`). Une fiche ancienne sans adresse ne
	 * revient qu'à l'acceptation (`synchronizeMember()`).
	 */
	public static function restoreByInvite(\structure\Invite $eInvite): void {

		$eInvite->expects(['type', 'structure', 'email']);

		if(
			$eInvite['type'] !== \structure\Invite::MEMBER or
			$eInvite['email'] === NULL
		) {
			return;
		}

		$eStructure = \structure\StructureLib::getById($eInvite['structure'], ['id', 'type', 'communityType']);

		if($eStructure->isNetwork() === FALSE) {
			return;
		}

		// Une fiche au plus par réseau et adresse (UNIQUE community, email), et aucun crochet de `update()` à jouer
		Person::model()
			->whereCommunity($eStructure)
			->whereEmail($eInvite['email'])
			->whereStatus(Person::INACTIVE)
			->update(['status' => Person::ACTIVE]);

	}

	public static function delete(Person $e): void {

		throw new \UnsupportedException();

	}

}
?>
