<?php
namespace amap;

/**
 * Qui prépare un contrat, et qui ne fait que le préparer.
 *
 * Ce qui s'y prouve, sur cinq personnes : le producteur qui gère la ferme, le bureau du collectif,
 * le référent que ce producteur a désigné, le référent d'un autre producteur du même collectif, et
 * un adhérent sans rôle.
 * 1. les quatre gestes de préparation (créer, régler, dupliquer, supprimer) s'ouvrent aux trois
 *    premiers et se ferment aux deux autres sur `canPrepare()` ou ses épingles ;
 * 2. le côté qui prépare se fige sur le contrat : `PRODUCER` pour la ferme, `AMAP` pour le
 *    collectif, à la création par la page comme à la duplication, où la copie est celle de qui
 *    duplique et non celle de l'original ; l'auteur est posé par le schéma ;
 * 3. le collectif supprime un brouillon qu'il a préparé et jamais celui de la ferme, que le
 *    producteur supprime toujours ;
 * 4. sur un brouillon que le producteur a préparé, publier, archiver et ajouter un produit restent
 *    à lui seul tant qu'il n'a pas autorisé l'AMAP à gérer ses contrats (`ContractCompose.t.php`) :
 *    les quatre autres sont refusés sur le droit de chaque route, et le producteur passe
 *    ce droit pour buter, le cas échéant, sur l'état du brouillon. Ce que le collectif publie de ce
 *    qu'il a préparé se prouve dans `ContractPublish.t.php`.
 *
 * Décor : celui de `DistributionFixtureTest`, dont l'AMAP a pour propriétaire `USER`, qui fait le
 * bureau, et dont `structureFirst` a pour propriétaire `userProducer`. Ce fichier sème les trois
 * autres comptes, leurs fiches d'adhérent et les deux désignations, dans la transaction de la
 * méthode.
 *
 * Lancement : dev/test package=amap file=ContractPrepare
 */
class ContractPrepareTest extends DistributionFixtureTest {

	const PRODUCER = 'producteur';
	const BUREAU = 'bureau';
	const REFERENT = 'référent désigné';
	const REFERENT_OTHER = 'référent d\'un autre producteur';
	const ADHERENT = 'adhérent';

	/** Ceux à qui la préparation s'ouvre, et le côté que porte ce qu'ils préparent. */
	const PREPARERS = [
		self::PRODUCER => Contract::PRODUCER,
		self::BUREAU => Contract::AMAP,
		self::REFERENT => Contract::AMAP,
	];

	public function testCreateIsOpenToWhoPreparesAndRecordsTheSide(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $actors] = $this->scene();

		foreach($actors as $actor => $user) {

			$this->connect($user);

			$result = $this->executePage('amap/contract:doCreate', [
				'producer' => $eProducer['id'],
				'name' => 'zzTest G5 '.$actor,
				'profile' => Contract::SEASON_BASKET,
				'startAt' => \Clock::date(),
				'endAt' => date('Y-m-d', strtotime(\Clock::date().' + 3 months')),
				'subscriptionEndAt' => '',
				'places' => ''
			]);

			if(isset(self::PREPARERS[$actor]) === FALSE) {
				$this->assertEquals([\NotAllowedAction::class, 'canCreate'], $result, 'le '.$actor.' ne crée pas de contrat');
				continue;
			}

			$this->assertEquals([\RedirectAction::class, NULL], $result, 'le '.$actor.' crée un contrat');

			$eContract = Contract::model()
				->select(['name', 'source', 'createdBy'])
				->whereProducer($eProducer)
				->sort(['id' => SORT_DESC])
				->get();

			$this->assertEquals('zzTest G5 '.$actor, $eContract['name'], 'le contrat relu est celui que le '.$actor.' vient de créer');
			$this->assertEquals(self::PREPARERS[$actor], $eContract['source'], 'le côté du contrat créé par le '.$actor);
			$this->assertEquals($user, $eContract['createdBy']['id'], 'l\'auteur du contrat créé par le '.$actor);

		}

	}

	public function testSettingsAreOpenToWhoPrepares(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $actors] = $this->scene();

		$eContract = $this->draft($eProducer, $actors[self::PRODUCER]);

		foreach($actors as $actor => $user) {

			$this->connect($user);

			$this->assertEquals(
				isset(self::PREPARERS[$actor]) ? [\ReloadAction::class, NULL] : [\NotAllowedAction::class, 'canPrepare'],
				$this->executePage('amap/contract:doUpdateSettings', $this->settingsPosted($eContract)),
				'les réglages, pour le '.$actor
			);

		}

	}

	public function testDuplicateIsOpenToWhoPreparesAndTheCopyTakesItsSide(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $actors] = $this->scene();

		$eContract = $this->draft($eProducer, $actors[self::PRODUCER]);

		foreach($actors as $actor => $user) {

			$this->connect($user);

			$result = $this->executePage('amap/contract:doDuplicate', ['id' => $eContract['id'], 'name' => $eContract['name'], 'startAt' => $eContract['startAt'], 'endAt' => $eContract['endAt']]);

			if(isset(self::PREPARERS[$actor]) === FALSE) {
				$this->assertEquals([\NotAllowedAction::class, 'canPrepare'], $result, 'le '.$actor.' ne duplique pas');
				continue;
			}

			$this->assertEquals([\RedirectAction::class, NULL], $result, 'le '.$actor.' duplique');

			$eContractCopy = Contract::model()
				->select(['id', 'source', 'createdBy'])
				->whereProducer($eProducer)
				->sort(['id' => SORT_DESC])
				->get();

			$this->assertTrue($eContractCopy->is($eContract) === FALSE, 'la copie du '.$actor.' est une autre ligne');
			$this->assertEquals(self::PREPARERS[$actor], $eContractCopy['source'], 'la copie du '.$actor.' porte son côté et non celui de l\'original');
			$this->assertEquals($user, $eContractCopy['createdBy']['id'], 'l\'auteur de la copie est le '.$actor);

		}

	}

	public function testTheCollectiveDeletesOnlyWhatItPrepared(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $actors] = $this->scene();

		foreach($actors as $actor => $user) {

			$eContractProducer = $this->draft($eProducer, $actors[self::PRODUCER]);
			$eContractAmap = $this->draft($eProducer, $actors[self::BUREAU]);

			$this->assertEquals(Contract::PRODUCER, $eContractProducer['source'], 'témoin : le brouillon de la ferme');
			$this->assertEquals(Contract::AMAP, $eContractAmap['source'], 'témoin : le brouillon du collectif');

			$this->connect($user);

			$this->assertEquals(
				$actor === self::PRODUCER ? [\RedirectAction::class, NULL] : [\NotAllowedAction::class, 'canDelete'],
				$this->executePage('amap/contract:doDelete', ['id' => $eContractProducer['id']]),
				'le brouillon de la ferme, pour le '.$actor
			);

			$this->assertEquals(
				isset(self::PREPARERS[$actor]) ? [\RedirectAction::class, NULL] : [\NotAllowedAction::class, 'canDelete'],
				$this->executePage('amap/contract:doDelete', ['id' => $eContractAmap['id']]),
				'le brouillon du collectif, pour le '.$actor
			);

		}

	}

	public function testProducerGesturesStayClosedToTheCollective(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eProducer, $actors] = $this->scene();

		$eContract = $this->draft($eProducer, $actors[self::PRODUCER]);

		$routes = [
			'doPublish' => 'canPublish',
			'doArchive' => 'canArchive',
			'doCreateProduct' => 'canCompose'
		];

		foreach($routes as $route => $right) {

			foreach($actors as $actor => $user) {

				$this->connect($user);

				$result = $this->executePage('amap/contract:'.$route, ['id' => $eContract['id']]);

				if($actor === self::PRODUCER) {
					$this->assertTrue($result !== [\NotAllowedAction::class, $right], $route.' passe le droit du producteur, rendu '.json_encode($result));
				} else {
					$this->assertEquals([\NotAllowedAction::class, $right], $result, $route.' est refusé au '.$actor);
				}

			}

		}

	}

	/**
	 * Le producteur rattaché, et les cinq personnes du décor par leur identifiant.
	 *
	 * @return array{0: Producer, 1: array<string, int>}
	 */
	private function scene(): array {

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);
		$eProducerOther = $this->link($this->structureSecond);

		$eUserReferent = $this->createUser('zztest.prepare.referent@example.org', 'Référent');
		$eUserReferentOther = $this->createUser('zztest.prepare.voisin@example.org', 'Voisin');
		$eUserAdherent = $this->createUser('zztest.prepare.adherent@example.org', 'Adhérent');

		$this->createCustomer('zzReferent', $eUserReferent);
		$this->createCustomer('zzVoisin', $eUserReferentOther);
		$this->createCustomer('zzAdherent', $eUserAdherent);

		$this->designate($eProducer, $eUserReferent);
		$this->designate($eProducerOther, $eUserReferentOther);

		// Les gestes créent des contrats : le producteur tient une date.
		$this->holdDate($eProducer);

		return [$eProducer, [
			self::PRODUCER => $this->userProducer,
			self::BUREAU => self::USER,
			self::REFERENT => $eUserReferent['id'],
			self::REFERENT_OTHER => $eUserReferentOther['id'],
			self::ADHERENT => $eUserAdherent['id'],
		]];

	}

	/** Un brouillon préparé par la personne passée, par le chemin du Lib, relu avec sa sélection. */
	private function draft(Producer $eProducer, int $user): Contract {

		$this->connect($user);

		// Un contrat ne s'ouvre que chez qui tient une date : le producteur qui n'en tient encore aucune
		// en reçoit une, loin de la période passée (`holdDate()`).
		if(DistributionHolderLib::countUpcomingByProducer($eProducer) === 0) {
			$this->holdDate($eProducer);
		}

		// Le compte que la page pose avant de construire (`Contract::startAt.heldDates`), sur une copie :
		// le rattachement de l'appelant ne garde pas un compte que ses dates peuvent démentir ensuite.
		$eProducer = clone $eProducer;
		$eProducer['holds'] = DistributionHolderLib::countUpcomingByProducer($eProducer);

		$eContract = ContractLib::getNew($eProducer);

		$fw = new \FailWatch();

		$eContract->build(ContractLib::getPropertiesCreate(), [
			'name' => 'zzTest G5 brouillon '.uniqid(),
			'profile' => Contract::SEASON_BASKET,
			'startAt' => \Clock::date(),
			'endAt' => date('Y-m-d', strtotime(\Clock::date().' + 3 months')),
			'subscriptionEndAt' => '',
			'places' => ''
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('brouillon refusé : '.json_encode($fw->get())));

		ContractLib::create($eContract);

		return ContractLib::getByProducerAndId($eProducer, $eContract['id']);

	}

	/** Les réglages tels que l'écran les poste, sur les valeurs du contrat. */
	private function settingsPosted(Contract $eContract): array {

		return [
			'id' => $eContract['id'],
			'places' => '',
			'subscriptionEndAt' => '',
			'subscriptionDelay' => '',
			'subscriptionLate' => $eContract['subscriptionLate'],
			'absencesMin' => '',
			'absencesMax' => '',
			'absence' => $eContract['absence'],
			'absenceDelay' => $eContract['absenceDelay'],
			'saleDelay' => $eContract['saleDelay'],
			'paymentMode' => Contract::SALE,
			// Un moyen au moins, qu'un règlement à chaque distribution exige (étape `empty`), et les
			// espèces, qui n'ouvrent aucun autre réglage.
			'paymentMethods' => [\payment\MethodLib::getByFqn($eContract['producer']['producer'], \payment\MethodLib::CASH)['id']],
			'invoicing' => Contract::MONTHLY,
			'paymentIban' => '',
			'paymentTransferLabel' => '',
			'paymentCheckOrder' => '',
			'conditions' => ''
		];

	}

	/** Un rattachement actif de la structure passée, sur l'AMAP du décor. */
	private function link(int $structure): Producer {

		// Construit à la main comme dans `ContractTest::link()` : l'étape `joinable` de `build()` lit
		// la liste des structures que l'écran de rattachement propose, et ce décor n'éprouve pas le
		// rattachement, seulement ce qui se passe une fois qu'il existe.
		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

	private function createUser(string $email, string $lastName): \user\User {

		// Construit à la main comme dans `ReferentTest::createUser()` : l'inscription construit le
		// compte avec son mot de passe et sa confirmation, que ces comptes de décor n'ont pas, et
		// aucun ne se connecte autrement que par `connect()`.
		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => $lastName,
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$this->assertTrue($fw->ok(), 'création du compte '.$email.' : '.json_encode($fw->get()));

		return $this->getUser($eUser['id']);

	}

	/** La fiche d'adhérent du compte dans l'AMAP, sans quoi il n'est pas désignable. */
	private function createCustomer(string $firstName, \user\User $eUser): void {

		$eStructure = $this->getStructure($this->amap);

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => $eUser
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $firstName,
			'lastName' => $eUser['lastName'],
			'email' => $eUser['email'],
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'fiche de l\'adhérent '.$firstName.' : '.json_encode($fw->get()));

		\selling\CustomerLib::create($eCustomer);

	}

	/** La désignation par le panneau du bureau, `build()` compris. */
	private function designate(Producer $eProducer, \user\User $eUser): void {

		$eReferent = new Referent(['producer' => $eProducer]);

		ReferentLib::prepareCreate($eReferent);

		$fw = new \FailWatch();

		$eReferent->build(ReferentLib::getPropertiesCreate(), ['user' => $eUser['id']], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('désignation de '.$eUser['email'].' refusée : '.json_encode($fw->get())));

		ReferentLib::create($eReferent);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('désignation de '.$eUser['email'].' refusée à l\'écriture : '.json_encode($fw->get())));

	}

}
?>
