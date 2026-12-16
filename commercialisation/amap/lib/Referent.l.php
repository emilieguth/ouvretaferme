<?php
namespace amap;

/**
 * Les référents d'un producteur : qui, dans le collectif, suit cette ferme.
 *
 * Une ligne `amapReferent` n'a ni `structure` ni `status` : elle ne porte que le couple
 * (producteur, personne). **La borne multi-tenant passe donc toujours par `amapProducer.amap`**,
 * jamais par la ligne elle-même — c'est la seule règle de lecture de ce Lib, et toutes les requêtes
 * qui partent de `user` joignent le producteur pour l'appliquer.
 */
class ReferentLib extends ReferentCrud {

	/**
	 * ⚠️ Mémoïsé par **couple** (AMAP, lecteur) et non par AMAP seule : une requête peut connecter
	 * successivement deux comptes, les tests le font, et poser la question sur la même AMAP.
	 *
	 * La mémoire range la liste d'identifiants et non un booléen : `amap\Producer::canRead()` la relit
	 * pour borner chaque fiche, et un booléen l'aurait obligée à reposer la même requête, une fois par
	 * ligne partout où la question se pose en boucle.
	 */
	private static array $producerIdsByAmapAndUser = [];

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['user'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return [];
	}

	/**
	 * Le bloc « Les référents » de la fiche d'un producteur, avec la fiche d'adhérent de chacun.
	 *
	 * ⚠️ `propertyParent: 'user'` : sans lui, `delegateElement()` corrèle sur la colonne
	 * `id` de la ligne parente (`Module.php:2354`), donc `sellingCustomer.user = amapReferent.id`.
	 * Deux identifiants d'espaces différents se comparent sans que rien ne lève, et la corrélation
	 * rend une fiche crédible qui appartient à quelqu'un d'autre.
	 *
	 * ⚠️ `producer` et `eCustomer.structure` ne sont pas décoratifs : l'écran interroge chaque ligne
	 * avant de la rendre (`assertDelete()` pour le retrait, `assertRead()` pour le lien vers la
	 * fiche), et ces règles descendent dans `Referent::acceptWrite()` et `Customer::canManage()`,
	 * qui les exigent.
	 */
	public static function getByProducer(Producer $eProducer): \Collection {

		$eProducer->expects(['id', 'amap']);

		$eStructureAmap = $eProducer['amap'];

		return Referent::model()
			->select([
				'id',
				'producer' => ['amap', 'producer', 'status'],
				'user' => ['firstName', 'lastName', 'email', 'vignette'],
				'createdAt',
				'eCustomer' => \selling\Customer::model()
					->select(['id', 'firstName', 'lastName', 'status', 'structure' => ['type']])
					->whereStructure($eStructureAmap)
					->whereMergedTo(NULL)
					->delegateElement('user', propertyParent: 'user')
			])
			->whereProducer($eProducer)
			->getCollection()
			->sort(['user' => ['lastName']], natural: TRUE);

	}

	/**
	 * Pose sur chaque producteur de la liste ses référents (`cReferent`), en une lecture pour toute la
	 * liste. La jointure borne la lecture à l'AMAP même si la collection venait d'ailleurs.
	 *
	 * L'accueil d'un adhérent lit aussi ces noms : la sélection ne porte jamais l'adresse du compte,
	 * identifiant de connexion qu'aucun adhérent n'a à lire.
	 *
	 * La fiche d'adhérent de chaque référent vient de la même lecture, par une jointure sur
	 * `UNIQUE (structure, user)` : une ligne au plus. Elle porte l'AMAP en `structure`, ce que les
	 * droits de la fiche (`ReferentUi::getName()`) interrogent.
	 */
	public static function fillProducers(\structure\Structure $eStructureAmap, \Collection $cProducer): void {

		if($cProducer->empty()) {
			return;
		}

		$ccReferent = Referent::model()
			->select([
				'id',
				'producer',
				'user' => ['firstName', 'lastName', 'vignette'],
				'customer' => new \Sql('m3.id', '?int'),
				'createdAt'
			])
			->join(Producer::model(), 'm1.producer = m2.id AND m2.amap = '.$eStructureAmap['id'])
			->join(\selling\Customer::model(), 'm1.user = m3.user AND m3.structure = '.$eStructureAmap['id'].' AND m3.mergedTo IS NULL', 'LEFT')
			->where('m1.producer', 'IN', $cProducer)
			->getCollection(index: ['producer', 'id']);

		foreach($ccReferent as $cReferent) {
			foreach($cReferent as $eReferent) {
				$eReferent['eCustomer'] = ($eReferent['customer'] === NULL)
					? new \selling\Customer()
					: new \selling\Customer(['id' => $eReferent['customer'], 'structure' => $eStructureAmap]);
			}
		}

		foreach($cProducer as $eProducer) {

			$eProducer['cReferent'] = $ccReferent->offsetExists($eProducer['id'])
				? $ccReferent[$eProducer['id']]->sort(['user' => ['lastName']], natural: TRUE)
				: new \Collection();

		}

	}

	/**
	 * La liste « Mes producteurs » d'un référent : les référents de chaque producteur, lus par
	 * `fillProducers()`, moins le lecteur, que sa liste n'a pas à nommer sur chaque ligne. Sa propre
	 * désignation passe en `eReferent`, dont la date dit depuis quand il suit le producteur.
	 */
	public static function fillFollowed(\structure\Structure $eStructureAmap, \Collection $cProducer, \user\User $eUser): void {

		self::fillProducers($eStructureAmap, $cProducer);

		foreach($cProducer as $eProducer) {

			$eProducer['eReferent'] = $eProducer['cReferent']->find(fn(Referent $eReferent) => $eReferent['user']->is($eUser), limit: 1, default: new Referent());
			$eProducer['cReferent'] = $eProducer['cReferent']->find(fn(Referent $eReferent) => $eReferent['user']->is($eUser) === FALSE, clone: FALSE);

		}

	}

	/**
	 * Les référents de la page du bureau, une personne par ligne, à partir des producteurs passés par
	 * `fillProducers()` : aucune lecture de plus.
	 *
	 * Chaque personne porte sa fiche d'adhérent (`eCustomer`) et ses désignations (`cReferent`), dans
	 * l'ordre de `$cProducer`. Sur chaque désignation, `producer` devient le producteur de la liste :
	 * la page nomme le producteur, et le retrait (`Referent::canWrite()`, `acceptWrite()`) interroge
	 * son AMAP et son état.
	 */
	public static function groupByUser(\Collection $cProducer): \Collection {

		$cUser = new \Collection();

		foreach($cProducer as $eProducer) {

			foreach($eProducer['cReferent'] as $eReferent) {

				$eReferent['producer'] = $eProducer;

				$userId = $eReferent['user']['id'];

				if($cUser->offsetExists($userId) === FALSE) {

					$eUser = $eReferent['user'];
					$eUser['eCustomer'] = $eReferent['eCustomer'];
					$eUser['cReferent'] = new \Collection();

					$cUser[$userId] = $eUser;

				}

				$cUser[$userId]['cReferent'][$eReferent['id']] = $eReferent;

			}

		}

		return $cUser->sort(['lastName', 'firstName'], natural: TRUE);

	}

	/** Les producteurs **actifs** de cette AMAP que le compte connecté suit, par identifiant. */
	public static function getMemorizedProducerIdsByAmap(\structure\Structure $eStructureAmap): array {

		$eStructureAmap->expects(['id']);

		$eUser = \user\ConnectionLib::getOnline();

		if($eUser->empty()) {
			return [];
		}

		$key = $eStructureAmap['id']."\0".$eUser['id'];

		self::$producerIdsByAmapAndUser[$key] ??= self::getProducerIdsByAmapAndUser($eStructureAmap, $eUser);

		return self::$producerIdsByAmapAndUser[$key];

	}

	public static function isReferent(\structure\Structure $eStructureAmap): bool {

		return (self::getMemorizedProducerIdsByAmap($eStructureAmap) !== []);

	}

	/**
	 * Les producteurs **actifs** de cette AMAP que cette personne suit, par identifiant.
	 *
	 * C'est la lecture que porte le droit : `getMemorizedProducerIdsByAmap()` la mémoïse par
	 * (structure, utilisateur) et la relit, `amap\Producer::canRead()` compris.
	 */
	public static function getProducerIdsByAmapAndUser(\structure\Structure $eStructureAmap, \user\User $eUser): array {

		$eStructureAmap->expects(['id']);

		if($eUser->empty()) {
			return [];
		}

		return Referent::model()
			->select(['producer'])
			->join(Producer::model(), 'm1.producer = m2.id AND m2.amap = '.$eStructureAmap['id'].' AND m2.status = '.Producer::model()->format(Producer::ACTIVE))
			->where('m1.user', $eUser)
			->getCollection()
			->getColumnCollection('producer')
			->getIds();

	}

	/**
	 * Parmi ces comptes, ceux qui suivent un producteur **actif** de cette AMAP, par identifiant : la
	 * sortie de plusieurs adhérents les nomme en une lecture pour toute la sélection
	 * (`CustomerUi::retireCollection()`), là où celle d'un seul compte ses producteurs.
	 */
	public static function getUserIdsByAmapAndUsers(\structure\Structure $eStructureAmap, array $users): array {

		$eStructureAmap->expects(['id']);

		if($users === []) {
			return [];
		}

		$users = Referent::model()
			->select(['user'])
			->join(Producer::model(), 'm1.producer = m2.id AND m2.amap = '.$eStructureAmap['id'].' AND m2.status = '.Producer::model()->format(Producer::ACTIVE))
			->where('m1.user', 'IN', $users)
			->getCollection()
			->getColumnCollection('user')
			->getIds();

		return array_values(array_unique($users));

	}

	/**
	 * La liste « Mes producteurs » d'un référent, dans la sélection de celle du bureau.
	 *
	 * Les identifiants sont passés par l'appelant et non relus ici : la page les tient déjà de
	 * `getMemorizedProducerIdsByAmap()`, que le droit d'entrer a payée.
	 */
	public static function getProducersByAmapAndIds(\structure\Structure $eStructureAmap, array $producers): \Collection {

		$eStructureAmap->expects(['id']);

		if($producers === []) {
			return new \Collection();
		}

		return Producer::model()
			->select(Producer::getSelection())
			->whereAmap($eStructureAmap)
			->whereStatus(Producer::ACTIVE)
			->whereId('IN', $producers)
			->getCollection()
			->sort(['producer' => ['name']], natural: TRUE);

	}

	/**
	 * Les comptes de « Le bureau », sur les producteurs actifs comme la page « Référents » : les personnes qui en
	 * suivent un, les producteurs suivis et ceux qui n'ont aucun référent. Vide sans producteur actif.
	 *
	 * Les deux nombres des référents sont lus sur `amapReferent` et non sur `amapProducer`, parce que la garde de
	 * lignes de l'ORM juge chaque ligne de producteur sur son AMAP, et qu'une ligne d'agrégats n'en porte aucune.
	 */
	public static function countByAmap(\structure\Structure $eStructureAmap): array {

		$eStructureAmap->expects(['id']);

		$producers = Producer::model()
			->whereAmap($eStructureAmap)
			->whereStatus(Producer::ACTIVE)
			->count();

		if($producers === 0) {
			return [];
		}

		$eReferent = Referent::model()
			->select([
				'referents' => new \Sql('COUNT(DISTINCT m1.user)', 'int'),
				'followed' => new \Sql('COUNT(DISTINCT m1.producer)', 'int')
			])
			->join(Producer::model(), 'm1.producer = m2.id AND m2.amap = '.$eStructureAmap['id'].' AND m2.status = '.Producer::model()->format(Producer::ACTIVE))
			->get();

		return [
			'referents' => $eReferent['referents'],
			'followed' => $eReferent['followed'],
			'orphans' => $producers - $eReferent['followed']
		];

	}

	/**
	 * « Référent de » sur la fiche d'un adhérent : les producteurs qu'il suit dans cette AMAP.
	 */
	public static function getByUserAndAmap(\user\User $eUser, \structure\Structure $eStructureAmap): \Collection {

		if($eUser->empty()) {
			return new \Collection();
		}

		return Referent::model()
			->select([
				'id',
				'producer' => ['amap', 'producer' => ['name']]
			])
			->join(Producer::model(), 'm1.producer = m2.id AND m2.amap = '.$eStructureAmap['id'].' AND m2.status = '.Producer::model()->format(Producer::ACTIVE))
			->where('m1.user', $eUser)
			->getCollection()
			->sort(['producer' => ['producer' => ['name']]], natural: TRUE);

	}

	/**
	 * Les AMAP, parmi celles passées, où cette personne est référente d'au moins un producteur actif.
	 *
	 * Une requête pour toutes les cartes de l'accueil : la seconde porte de la carte « Mon AMAP » ne
	 * peut pas coûter une lecture par carte.
	 */
	public static function getAmapIdsByUser(\user\User $eUser, \Collection $cStructureAmap): array {

		if(
			$eUser->empty() or
			$cStructureAmap->empty()
		) {
			return [];
		}

		$cProducer = Producer::model()
			->select(['amap'])
			->join(Referent::model(), 'm1.id = m2.producer AND m2.user = '.$eUser['id'])
			->where('m1.amap', 'IN', $cStructureAmap)
			->where('m1.status', Producer::ACTIVE)
			->getCollection();

		$amaps = [];

		foreach($cProducer as $eProducer) {
			$amaps[$eProducer['amap']['id']] = TRUE;
		}

		return array_keys($amaps);

	}

	/**
	 * Combien de référents de ce producteur n'en suivront plus aucun s'il quitte l'AMAP, ce que les
	 * panneaux de retrait et de départ pèsent avant le geste.
	 */
	public static function countLastByProducer(Producer $eProducer): int {
		return self::getLastByProducer($eProducer)->count();
	}

	/**
	 * Les référents de ce producteur qui n'en suivront plus aucun s'il quitte l'AMAP, en `user\User`
	 * triés par nom, que l'e-mail de départ nomme au bureau (`ProducerLib::leave()`).
	 *
	 * Deux lectures plutôt qu'une sous-requête corrélée : elles se lisent, se mesurent séparément, et
	 * la liste du `IN` est bornée aux référents d'un seul producteur, donc elle ne grossit pas avec
	 * l'historique.
	 *
	 * Un producteur archivé ne compte pas comme producteur restant : la désignation est gardée, mais
	 * elle est sans objet le temps de l'archive.
	 */
	public static function getLastByProducer(Producer $eProducer): \Collection {

		$eProducer->expects(['id', 'amap']);

		$cReferent = Referent::model()
			->select(['user' => ['firstName', 'lastName']])
			->whereProducer($eProducer)
			->getCollection(index: 'user');

		if($cReferent->empty()) {
			return new \Collection();
		}

		$cReferentOther = Referent::model()
			->select(['user'])
			->join(Producer::model(), 'm1.producer = m2.id AND m2.amap = '.$eProducer['amap']['id'].' AND m2.status = '.Producer::model()->format(Producer::ACTIVE).' AND m2.id != '.$eProducer['id'])
			->where('m1.user', 'IN', $cReferent->getColumnCollection('user'))
			->getCollection();

		foreach($cReferentOther as $eReferentOther) {
			$cReferent->offsetUnset($eReferentOther['user']['id']);
		}

		return $cReferent->getColumnCollection('user')->sort(['lastName', 'firstName'], natural: TRUE);

	}

	/**
	 * Qui peut être désigné référent de ce producteur : les adhérents de l'AMAP qui ont un compte, moins
	 * ceux qui le suivent déjà. Un membre du bureau ne l'est qu'à ce titre (décision du 16/09).
	 *
	 * Pose une collection de `user\User` indexée par identifiant, que l'étape `designable` de
	 * `Referent::properties()` interroge, et les identifiants déjà désignés, que l'étape `duplicate`
	 * interroge avant elle pour qu'un doublon soit nommé comme tel. Le POST est contournable.
	 */
	public static function prepareCreate(Referent $e): void {

		$e->expects(['producer' => ['amap']]);

		$cUserDesignable = self::getUsersDesignable($e['producer']['amap']);

		$e['designated'] = self::getUserIdsByProducer($e['producer']);

		foreach($e['designated'] as $user) {
			$cUserDesignable->offsetUnset($user);
		}

		$e['cUserDesignable'] = $cUserDesignable;

	}

	/**
	 * Le panneau qui désigne une personne chez plusieurs producteurs : ce que `prepareCreate()` pose sur une
	 * désignation, lu une fois pour toutes, les adhérents désignables pour l'AMAP et les désignés de tous les
	 * producteurs en une requête.
	 *
	 * Rend les désignations qui restent à créer, sans celles des producteurs que la personne suit déjà : le
	 * panneau les laisse cocher et son bouton ne les compte pas. L'étape `duplicate` ne peut donc plus refuser
	 * le lot, sauf un envoi concurrent, que `createCollection()` rattrape.
	 *
	 * @param int $user La personne choisie, lue avant `build()` pour écarter ses producteurs. Elle ne borne
	 *  rien : les désignations viennent de producteurs déjà bornés à l'AMAP par l'appelant.
	 */
	public static function prepareCreateCollection(\structure\Structure $eStructureAmap, \Collection $cReferent, int $user): \Collection {

		if($cReferent->empty()) {
			return new \Collection();
		}

		$cUserDesignable = self::getUsersDesignable($eStructureAmap);

		$ccReferentDesignated = Referent::model()
			->select(['producer', 'user'])
			->where('producer', 'IN', $cReferent->getColumnCollection('producer'))
			->getCollection(index: ['producer', 'user']);

		$cReferentCreate = new \Collection();

		foreach($cReferent as $key => $eReferent) {

			$producer = $eReferent['producer']['id'];

			$eReferent['designated'] = $ccReferentDesignated->offsetExists($producer) ? $ccReferentDesignated[$producer]->getColumnCollection('user')->getIds() : [];
			$eReferent['cUserDesignable'] = $cUserDesignable;

			if(in_array($user, $eReferent['designated'], TRUE) === FALSE) {
				$cReferentCreate[$key] = $eReferent;
			}

		}

		return $cReferentCreate;

	}

	/** Les adhérents de l'AMAP qui ont un compte, en `user\User` indexés par identifiant. */
	protected static function getUsersDesignable(\structure\Structure $eStructureAmap): \Collection {

		$cUserDesignable = new \Collection();

		$cCustomer = \selling\Customer::model()
			->select(['user' => ['firstName', 'lastName']])
			->whereStructure($eStructureAmap)
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL)
			->where('user IS NOT NULL')
			->getCollection();

		foreach($cCustomer as $eCustomer) {
			$cUserDesignable[$eCustomer['user']['id']] = $eCustomer['user'];
		}

		return $cUserDesignable;

	}

	public static function getUserIdsByProducer(Producer $eProducer): array {

		return Referent::model()
			->select(['user'])
			->whereProducer($eProducer)
			->getCollection()
			->getColumnCollection('user')
			->getIds();

	}

	/**
	 * Les adhérents que la complétion du panneau d'un producteur propose, choisissables ou non : ceux de
	 * l'AMAP, moins les personnes qui suivent déjà ce producteur.
	 */
	public static function getDesignablesByProducer(Producer $eProducer, string $query): \Collection {

		$eProducer->expects(['id', 'amap']);

		$designated = self::getUserIdsByProducer($eProducer);

		return self::getDesignablesByAmap($eProducer['amap'], $query)->find(fn(\selling\Customer $eCustomer) => (
			$eCustomer['user']->empty() or
			in_array($eCustomer['user']['id'], $designated, TRUE) === FALSE
		));

	}

	/**
	 * Les adhérents que propose la complétion du panneau à plusieurs producteurs : tous, puisque la
	 * personne qui suit déjà un producteur peut en recevoir d'autres. Le panneau marque ceux qu'elle suit.
	 *
	 * ⚠️ La lecture des adhérents n'emprunte pas `selling\CustomerLib::getByStructure()` : cet
	 * accesseur pagine par cent (`Customer.l.php`, `$number = 100`), et le plus grand collectif du
	 * parc porte 129 adhérents — la complétion en perdrait une partie sans que rien ne le dise. La
	 * sous-sélection `invite` est en revanche reprise mot pour mot de cet accesseur, pour que
	 * « Invitation envoyée » dise ici ce qu'elle dit sur la liste des adhérents.
	 */
	public static function getDesignablesByAmap(\structure\Structure $eStructureAmap, string $query): \Collection {

		$eStructureAmap->expects(['id']);

		$cCustomer = \selling\Customer::model()
			->select([
				'id', 'firstName', 'lastName', 'name', 'email', 'status',
				'structure' => ['type'],
				'user' => ['firstName', 'lastName', 'email']
			])
			->whereStructure($eStructureAmap)
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL)
			->whereName('LIKE', '%'.$query.'%')
			->sort(['lastName' => SORT_ASC, 'firstName' => SORT_ASC])
			->getCollection();

		\selling\CustomerInviteLib::fillValidByCustomers($cCustomer);

		return $cCustomer;

	}

	public static function create(Referent $e): void {

		$e->expects(['producer', 'user']);

		try {
			parent::create($e);
		} catch(\DuplicateException) {
			Referent::fail('user.duplicate');
		}

	}

	/**
	 * La même personne chez chaque producteur, toutes les lignes ou aucune : un doublon, que seul un envoi
	 * concurrent peut poser après `prepareCreateCollection()`, annule le lot entier au lieu d'en garder une
	 * partie que l'écran ne dirait pas. La personne est celle que `build()` a validée sur la première ligne,
	 * les autres ayant la même AMAP, donc les mêmes désignables.
	 */
	public static function createCollection(\Collection $cReferent): void {

		$eUser = $cReferent->first()['user'];

		$fw = new \FailWatch();

		Referent::model()->beginTransaction();

			foreach($cReferent as $eReferent) {
				$eReferent['user'] = $eUser;
				self::create($eReferent);
			}

			$fw->validate(onKo: fn(\FailWatch $fw) => Referent::model()->rollBack());

		Referent::model()->commit();

	}

	/**
	 * L'e-mail à la personne désignée, un seul pour les désignations d'un même envoi, qui portent la même
	 * personne et la même AMAP. Il part après `create()` ou `createCollection()`, hors de leur transaction :
	 * un lot annulé n'annonce rien. Au nom de l'AMAP, à l'adresse de la fiche d'adhérent de la personne dans
	 * cette AMAP et à l'adresse de réponse du bureau, comme l'e-mail de l'adhérent retiré : rien ne part
	 * quand la fiche n'a pas d'adresse. Ni le producteur ni, au retrait, la personne retirée ne reçoivent
	 * rien (arbitrage du 23/11).
	 *
	 * Rend ce qui est remis à `SendLib`, une liste de triplets adresse, contenu et adresse de réponse, de la
	 * forme du `mailsNotified` de `ProducerLib::notifyLeave()` : en dev, `SendLib` n'écrit aucune ligne pour
	 * une adresse hors de `MailSetting::$devSendOnly`, et la page le pose pour que les tests le lisent.
	 */
	public static function notifyCreated(\Collection $cReferent): array {

		$cReferentMail = Referent::model()
			->select([
				'user',
				'producer' => ['amap', 'producer' => ['name']]
			])
			->whereId('IN', $cReferent)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$eReferentFirst = $cReferentMail->first();

		$eStructureAmap = \structure\StructureLib::getById($eReferentFirst['producer']['amap']);

		// La personne est désignable, donc adhérente de cette AMAP : sa fiche existe.
		$eCustomer = \selling\CustomerLib::getByUserAndStructure($eReferentFirst['user'], $eStructureAmap);

		if($eCustomer['email'] === NULL) {
			return [];
		}

		$producers = $cReferentMail->makeArray(fn(Referent $eReferent) => $eReferent['producer']['producer']['name']);

		$content = MailUi::getReferentCreatedMail($eStructureAmap, $producers);

		new \mail\SendLib()
			->setStructure($eStructureAmap)
			->setCustomer($eCustomer)
			->setFromName($eStructureAmap['name'])
			->setTo($eCustomer['email'])
			->setReplyTo($eStructureAmap['legalEmail'])
			->setContent(...$content)
			->send();

		return [[$eCustomer['email'], $content, $eStructureAmap['legalEmail']]];

	}

	/**
	 * Une désignation ne survit pas au lien qui la porte : les deux suppressions ci-dessous sont
	 * appelées d'où part le geste, l'ORM ne posant aucune contrainte étrangère et la ligne n'ayant ni
	 * `structure` ni `status` pour être retrouvée ensuite.
	 *
	 * L'archivage d'un producteur, lui, ne supprime rien : la désignation revient à la réactivation.
	 */
	public static function deleteByProducer(Producer $eProducer): void {

		foreach(
			Referent::model()
				->select(['id'])
				->whereProducer($eProducer)
				->getCollection()
			as $eReferent
		) {
			self::delete($eReferent);
		}

	}

	/**
	 * Les désignations que « Tous ses producteurs » retire : celles d'une seule personne, dans une
	 * seule AMAP. Un POST forgé qui mêlerait deux personnes ou deux AMAP s'arrête là, chaque ligne
	 * ayant déjà passé les droits du retrait à l'unité.
	 */
	public static function validateCollection(\Collection $cReferent): void {

		if(
			$cReferent->getColumnCollection('user', 'user')->count() > 1 or
			$cReferent->getColumnCollection('producer')->getColumnCollection('amap', 'amap')->count() > 1
		) {
			throw new \NotExpectedAction('Referents of more than one user or AMAP');
		}

	}

	/** Toutes les lignes ou aucune. */
	public static function deleteCollection(\Collection $cReferent): void {

		Referent::model()->beginTransaction();

			foreach($cReferent as $eReferent) {
				self::delete($eReferent);
			}

		Referent::model()->commit();

	}

	public static function deleteByUserAndAmap(\user\User $eUser, \structure\Structure $eStructureAmap): void {

		foreach(self::getByUserAndStructure($eUser, $eStructureAmap) as $eReferent) {
			self::delete($eReferent);
		}

	}

	protected static function getByUserAndStructure(\user\User $eUser, \structure\Structure $eStructureAmap): \Collection {

		if($eUser->empty()) {
			return new \Collection();
		}

		return Referent::model()
			->select(['id'])
			->join(Producer::model(), 'm1.producer = m2.id AND m2.amap = '.$eStructureAmap['id'])
			->where('m1.user', $eUser)
			->getCollection();

	}

}
?>
