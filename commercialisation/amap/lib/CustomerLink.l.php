<?php
namespace amap;

/**
 * Les adhérents que le bureau d'une AMAP ajoute depuis les clients d'une structure productrice qu'il
 * administre aussi et qui livre l'AMAP, et le lien de chacun à sa fiche d'origine chez cette structure.
 *
 * Le lien sert la souscription : un adhérent sans compte ni adresse e-mail retrouve sa fiche chez le
 * producteur au lieu d'en recevoir une seconde (`SubscriptionLib::getCustomerProducer()`). Il n'est
 * posé que par l'ajout, entre la fiche créée dans l'AMAP et la fiche cochée chez le producteur :
 * deux fiches qui ne partagent qu'un prénom et un nom ne sont jamais reliées, un homonyme se
 * verrait sinon porter la cagnotte de l'autre.
 */
class CustomerLinkLib extends CustomerLinkCrud {

	/** Ce qui écarte une fiche du producteur, dans l'ordre où la raison se juge. */
	const PRO = 'pro';
	const COLLECTIVE = 'collective';
	const NAME = 'name';
	const PHONE = 'phone';
	const EMAIL = 'email';
	const NAME_FORMAT = 'name-format';
	const MEMBER = 'member';
	const RETIRED = 'retired';
	const DUPLICATE = 'duplicate';
	const NAME_DUPLICATE = 'name-duplicate';

	/**
	 * Le lien « Ajouter depuis mes clients » se montre-t-il au bureau de cette AMAP : une des structures
	 * de `getStructures()` porte au moins un particulier actif. Une existence seulement : le tableau de
	 * bord, la liste des adhérents vide et le panneau « Ajouter un adhérent » la lisent à chaque
	 * affichage, et les candidats ne se comptent qu'à l'ouverture du panneau.
	 */
	public static function fillAddable(\structure\Structure $eStructureAmap, \user\User $eUser): void {

		$eStructureAmap['addFromProducer'] = FALSE;

		if(
			$eUser->empty() or
			$eStructureAmap->canManage() === FALSE or
			new \selling\Customer(['structure' => $eStructureAmap])->acceptAmapCreate() === FALSE
		) {
			return;
		}

		$cStructure = self::getStructures($eStructureAmap, $eUser);

		if($cStructure->empty()) {
			return;
		}

		$eStructureAmap['addFromProducer'] = self::getSourceModel(new \selling\CustomerModel())
			->whereStructure('IN', $cStructure)
			->exists();

	}

	/**
	 * Les structures dont le bureau peut ajouter les clients à cette AMAP, par nom : celles qu'il
	 * administre, filtrées par `canPersonalData()` avant toute autre lecture, puis celles qui livrent
	 * l'AMAP. Aucune donnée d'une structure n'est lue sans ce droit, et une structure qui ne livre pas
	 * l'AMAP n'est ni proposée ni acceptée au POST.
	 */
	public static function getStructures(\structure\Structure $eStructureAmap, \user\User $eUser): \Collection {

		$cStructure = ProducerLib::getStructuresAdministered($eUser)->find(fn(\structure\Structure $eStructure) => $eStructure->canPersonalData());

		if($cStructure->empty()) {
			return $cStructure;
		}

		$delivering = Producer::model()
			->whereAmap($eStructureAmap)
			->whereProducer('IN', $cStructure)
			->whereStatus(Producer::ACTIVE)
			->getColumn('producer')
			->getIds();

		return $cStructure->find(fn(\structure\Structure $eStructure) => in_array($eStructure['id'], $delivering));

	}

	/** Pour le choix de la structure : `addable`, le nombre de clients de chacune qui peuvent devenir adhérents. */
	public static function countAddable(\Collection $cStructure, \Collection $cCustomerMember): void {

		foreach($cStructure as $eStructure) {
			$eStructure['addable'] = self::getCandidates($eStructure, $cCustomerMember)->find(fn(\selling\Customer $eCustomer) => $eCustomer['reason'] === NULL)->count();
		}

	}

	/**
	 * Les adhérents de l'AMAP, actifs et retirés, qui écartent une fiche du producteur. Une fiche absorbée
	 * par une fusion n'en est plus un, comme pour `Customer::hasAmapEmail()`.
	 */
	public static function getMembers(\structure\Structure $eStructureAmap): \Collection {

		return \selling\Customer::model()
			->select(['id', 'email', 'user', 'firstName', 'lastName', 'status'])
			->whereStructure($eStructureAmap)
			->whereMergedTo(NULL)
			->getCollection();

	}

	/**
	 * Les fiches actives de la structure, chacune avec `reason`, NULL quand elle peut devenir adhérente,
	 * sinon ce qui l'écarte. Triées par nom.
	 *
	 * Une adresse se compare sans la casse, comme la colonne la compare dans `hasAmapEmail()`. Un prénom
	 * et un nom se comparent par `toFqn()`, sans la casse ni les accents, comme les compare la collation
	 * des colonnes. Une fiche que `build()` refuserait à la création de l'adhérent est écartée ici avec
	 * sa raison : sinon une seule fiche cochée annulerait tout l'ajout.
	 *
	 * Une fiche qui porte l'adresse d'une fiche retenue plus haut, ou sans adresse son nom
	 * (`getNameKeyWithoutEmail()`), deviendrait le même adhérent une seconde fois : elle est écartée,
	 * comme l'import écarte la seconde ligne du tableur.
	 */
	public static function getCandidates(\structure\Structure $eStructureProducer, \Collection $cCustomerMember): \Collection {

		$members = [
			\selling\Customer::ACTIVE => ['email' => [], 'user' => [], 'name' => []],
			\selling\Customer::INACTIVE => ['email' => [], 'user' => [], 'name' => []]
		];

		foreach($cCustomerMember as $eCustomerMember) {

			$status = $eCustomerMember['status'];

			if($eCustomerMember['email'] !== NULL) {
				$members[$status]['email'][mb_strtolower($eCustomerMember['email'])] = TRUE;
			}

			if($eCustomerMember['user']->notEmpty()) {
				$members[$status]['user'][$eCustomerMember['user']['id']] = TRUE;
			}

			$members[$status]['name'][self::getNameKey($eCustomerMember)] = TRUE;

		}

		$cCustomer = \selling\Customer::model()
			->select(['id', 'type', 'destination', 'firstName', 'lastName', 'name', 'email', 'phone', 'user', 'groups'])
			->whereStructure($eStructureProducer)
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL)
			->sort(['lastName' => SORT_ASC, 'firstName' => SORT_ASC, 'name' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		$emailsAddable = [];
		$namesAddable = [];

		foreach($cCustomer as $eCustomer) {

			$eCustomer['reason'] = self::getReason($eCustomer, $members, $emailsAddable, $namesAddable);

			if($eCustomer['reason'] !== NULL) {
				continue;
			}

			if($eCustomer['email'] !== NULL) {
				$emailsAddable[mb_strtolower($eCustomer['email'])] = TRUE;
			}

			$name = self::getNameKeyWithoutEmail($eCustomer);

			if($name !== NULL) {
				$namesAddable[$name] = TRUE;
			}

		}

		return $cCustomer;

	}

	private static function getReason(\selling\Customer $eCustomer, array $members, array $emailsAddable, array $namesAddable): ?string {

		if($eCustomer['type'] === \selling\Customer::PRO) {
			return self::PRO;
		}

		if($eCustomer->isCollective()) {
			return self::COLLECTIVE;
		}

		if($eCustomer['firstName'] === NULL and $eCustomer['lastName'] === NULL) {
			return self::NAME;
		}

		// L'étape `phone.format` de `Customer::properties()`, qui refuserait la fiche à la création de
		// l'adhérent : le panneau n'a pas de champ pour corriger le numéro.
		if(
			$eCustomer['phone'] !== NULL and
			preg_match('/^[0-9 \+]+$/si', $eCustomer['phone']) === 0
		) {
			return self::PHONE;
		}

		// Le schéma de la fiche, que `build()` vérifierait à la création de l'adhérent : une fiche ancienne
		// peut porter une adresse ou un nom qu'il refuse aujourd'hui, et ce refus annulerait tout l'ajout
		// sans dire quelle fiche le cause.
		if(
			$eCustomer['email'] !== NULL and
			\selling\Customer::model()->check('email', $eCustomer['email']) === FALSE
		) {
			return self::EMAIL;
		}

		if(
			($eCustomer['firstName'] !== NULL and \selling\Customer::model()->check('firstName', $eCustomer['firstName']) === FALSE) or
			($eCustomer['lastName'] !== NULL and \selling\Customer::model()->check('lastName', $eCustomer['lastName']) === FALSE)
		) {
			return self::NAME_FORMAT;
		}

		$email = ($eCustomer['email'] === NULL) ? NULL : mb_strtolower($eCustomer['email']);
		$name = self::getNameKeyWithoutEmail($eCustomer);

		foreach([\selling\Customer::ACTIVE => self::MEMBER, \selling\Customer::INACTIVE => self::RETIRED] as $status => $reason) {

			if(
				($email !== NULL and isset($members[$status]['email'][$email])) or
				($eCustomer['user']->notEmpty() and isset($members[$status]['user'][$eCustomer['user']['id']])) or
				($name !== NULL and isset($members[$status]['name'][$name]))
			) {
				return $reason;
			}

		}

		if($email !== NULL and isset($emailsAddable[$email])) {
			return self::DUPLICATE;
		}

		if($name !== NULL and isset($namesAddable[$name])) {
			return self::NAME_DUPLICATE;
		}

		return NULL;

	}

	/**
	 * Le prénom et le nom par `toFqn()`, qui ignore la casse et les accents comme la collation des colonnes :
	 * l'import des adhérents rapproche une ligne sans adresse d'un adhérent par la même clé.
	 */
	public static function getNameKey(\selling\Customer $eCustomer): string {
		return toFqn(($eCustomer['firstName'] ?? '').' '.($eCustomer['lastName'] ?? ''));
	}

	/**
	 * La clé par laquelle une fiche sans adresse e-mail se rapproche d'une autre au même nom, dans l'import
	 * des adhérents comme dans l'ajout depuis les clients d'un producteur. Aucune quand la fiche a une
	 * adresse, qui la distingue, ou n'a ni prénom ni nom : deux fiches sans nom ne sont pas la même personne.
	 */
	public static function getNameKeyWithoutEmail(\selling\Customer $eCustomer): ?string {

		if($eCustomer['email'] !== NULL) {
			return NULL;
		}

		$name = self::getNameKey($eCustomer);

		return ($name === '') ? NULL : $name;

	}

	/**
	 * Les particuliers actifs d'une structure, ce que le bouton cherche et ce que le panneau liste.
	 * Un point de vente se range dans les particuliers avec une destination collective.
	 */
	private static function getSourceModel(\selling\CustomerModel $mCustomer): \selling\CustomerModel {

		return $mCustomer
			->whereType(\selling\Customer::PRIVATE)
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL)
			->whereDestination('!=', \selling\Customer::COLLECTIVE);

	}

	/**
	 * Les groupes de particuliers de la structure qui rangent au moins une fiche ajoutable, triés par nom :
	 * les jetons du panneau.
	 */
	public static function getGroups(\structure\Structure $eStructureProducer, \Collection $cCustomerAddable): \Collection {

		$groups = [];

		foreach($cCustomerAddable as $eCustomer) {
			foreach($eCustomer['groups'] as $group) {
				$groups[(int)$group] = TRUE;
			}
		}

		return \selling\CustomerGroupLib::getByStructure($eStructureProducer)->find(fn(\selling\CustomerGroup $eCustomerGroup) => (
			$eCustomerGroup['type'] === \selling\Customer::PRIVATE and
			isset($groups[$eCustomerGroup['id']])
		));

	}

	/**
	 * Les fiches cochées, prises parmi les ajoutables : un identifiant posté qui n'y est pas refuse tout
	 * l'ajout, l'écran ayant été dressé sur une autre liste.
	 */
	public static function getSelected(\Collection $cCustomerAddable, array $ids): \Collection {

		$cCustomerSelected = new \Collection();

		foreach(array_unique(array_map(intval(...), $ids)) as $id) {

			if($cCustomerAddable->offsetExists($id) === FALSE) {
				CustomerLink::fail('customers.check');
				return new \Collection();
			}

			$cCustomerSelected[$id] = $cCustomerAddable[$id];

		}

		return $cCustomerSelected;

	}

	/**
	 * Ajoute à l'AMAP un adhérent par fiche cochée, et le relie à elle. Rien n'est envoyé : l'adhérent
	 * s'invite ensuite depuis la liste, comme un adhérent ajouté à la main.
	 *
	 * Le verrou de l'AMAP se prend avant de relire les fiches ajoutables (`DistributionLib::lockAmap()`) :
	 * un second envoi du même panneau, un double clic par exemple, attend le premier et trouve ses
	 * clients devenus adhérents (`customers.check`). L'unicité de (customer, producer) ne l'arrêterait pas,
	 * chaque envoi créant ses propres adhérents. La relecture se fait sans `for-update` : le verrou est la
	 * première lecture de la transaction, et l'instantané de REPEATABLE READ n'est pris qu'à la lecture
	 * suivante, donc après la validation du premier envoi. Une lecture placée avant le verrou dans la même
	 * transaction ferait perdre cette garde.
	 */
	public static function createCollection(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer, array $ids): int {

		$eStructureAmap->expects(['legalCountry']);

		$fw = new \FailWatch();

		if($ids === []) {
			CustomerLink::fail('customers.empty');
			$fw->validate();
		}

		CustomerLink::model()->beginTransaction();

			DistributionLib::lockAmap($eStructureAmap);

			$cCustomerAddable = self::getCandidates($eStructureProducer, self::getMembers($eStructureAmap))->find(fn(\selling\Customer $eCustomer) => $eCustomer['reason'] === NULL);
			$cCustomerSelected = self::getSelected($cCustomerAddable, $ids);

			$created = [];

			foreach($cCustomerSelected as $eCustomerProducer) {

				$eCustomer = new \selling\Customer([
					'structure' => $eStructureAmap,
					'user' => new \user\User()
				]);

				// Les champs de « Ajouter un adhérent » (`CustomerPage`, `doCreate`), pris de la fiche cochée :
				// un adhérent est un particulier, dont le pays est celui de l'AMAP.
				$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'phone', 'deliveryCountry', 'invoiceCountry'], [
					'category' => \selling\Customer::PRIVATE,
					'firstName' => $eCustomerProducer['firstName'],
					'lastName' => $eCustomerProducer['lastName'],
					'email' => $eCustomerProducer['email'],
					'phone' => $eCustomerProducer['phone'],
					'deliveryCountry' => $eStructureAmap['legalCountry']['id'],
					'invoiceCountry' => $eStructureAmap['legalCountry']['id']
				], new \PropertyList('create'));

				$created[] = [$eCustomer, $eCustomerProducer];

			}

			// Rien n'est encore écrit : la transaction se referme avant le refus, comme dans
			// `MembershipLib::lockOverlapping()`.
			if($fw->ok() === FALSE) {
				CustomerLink::model()->commit();
				$fw->validate();
			}

			foreach($created as [$eCustomer, $eCustomerProducer]) {

				\selling\CustomerLib::createForAmap($eCustomer, FALSE);

				self::create(new CustomerLink([
					'customer' => $eCustomer,
					'producer' => $eStructureProducer,
					'customerProducer' => $eCustomerProducer
				]));

			}

		$fw->validate(
			onOk: fn() => CustomerLink::model()->commit(),
			onKo: fn() => CustomerLink::model()->rollBack()
		);

		return count($created);

	}

	/**
	 * La fiche d'origine de cet adhérent chez ce producteur, ou une fiche vide. Lue par sous-requête et
	 * bornée par la structure : une fiche supprimée chez le producteur (`selling\CustomerLib::delete()`
	 * ne touche à aucune table de l'AMAP), fusionnée ou retirée laisse un lien sans fiche, et la
	 * souscription retombe alors sur ses autres voies.
	 */
	public static function getByCustomerAndProducer(\selling\Customer $eCustomer, \structure\Structure $eStructureProducer): \selling\Customer {

		return \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->whereStructure($eStructureProducer)
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL)
			->whereId('IN', CustomerLink::model()
				->select('customerProducer')
				->whereCustomer($eCustomer)
				->whereProducer($eStructureProducer)
				->getSql())
			// Une fiche d'origine qui porte un autre compte que celui de l'adhérent n'est plus la sienne : son
			// compte y verrait la cagnotte et les commandes d'un autre. Sans compte, rien à comparer, comme
			// la voie par l'adresse.
			->or(
				fn() => $this->whereUser(NULL),
				fn() => $this->whereUser($eCustomer['user']),
				if: $eCustomer['user']->notEmpty()
			)
			->get();

	}

	/**
	 * La fusion de deux fiches. Côté adhérent, le lien de la fiche absorbée passe à la fiche conservée,
	 * sauf vers un producteur où elle en a déjà un : ⚠️ supprime avant de déplacer, `UNIQUE (customer,
	 * producer)` refusant la seconde ligne. Côté producteur, les deux fiches sont de la même structure,
	 * et chaque lien vers la fiche absorbée vise désormais la fiche conservée.
	 */
	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		$cCustomerLinkFrom = CustomerLink::model()
			->select(['id', 'producer'])
			->whereCustomer($eCustomerFrom)
			->getCollection();

		if($cCustomerLinkFrom->notEmpty()) {

			$producers = CustomerLink::model()
				->whereCustomer($eCustomerTo)
				->getColumn('producer')
				->getIds();

			foreach($cCustomerLinkFrom as $eCustomerLinkFrom) {

				if(in_array($eCustomerLinkFrom['producer']['id'], $producers)) {
					self::delete($eCustomerLinkFrom);
				} else {
					$eCustomerLinkFrom['customer'] = $eCustomerTo;
					self::update($eCustomerLinkFrom, ['customer']);
				}

			}

		}

		// Une écriture de masse, comme `SubscriptionLib::updateCustomer()` : aucune clé unique ne porte
		// sur cette colonne.
		CustomerLink::model()
			->whereCustomerProducer($eCustomerFrom)
			->update(['customerProducer' => $eCustomerTo]);

	}

}
?>
