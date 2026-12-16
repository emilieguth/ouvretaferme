<?php
namespace amap;

/**
 * Ce qu'un adhérent tient dans l'AMAP, vu du bureau (R5) : ses contrats, ses permanences et ses
 * absences, dans la liste des adhérents et sur sa fiche.
 *
 * Ce qui s'y prouve :
 * 1. la liste lit tout par lot, sans une requête par adhérent : les producteurs dont il tient un contrat,
 *    une fois chacune, le nombre de contrats, sa prochaine permanence et ses dates d'absence à venir,
 *    une seule fois même quand il s'absente de deux contrats le même jour ; un second adhérent tient
 *    la souscription autant que son porteur ;
 * 2. la liste lit le compte et l'invitation de chaque adhérent, sur lesquels se décide la pastille
 *    de celui qui n'a pas de compte ; sans permanences dans l'AMAP, rien ne se lit ;
 * 3. la fiche a des onglets qui se replient en menu, lit les permanences à venir avant les passées et
 *    ce que devient le panier d'une absence ; sans permanences dans l'AMAP, rien ne se lit ;
 * 4. la fiche joue autant de requêtes pour un contrat que pour trois ;
 * 5. la fiche dit la cagnotte de l'adhérent chez chaque producteur dont il règle un contrat par la
 *    cagnotte, son solde, ce qui manque, et le geste « Créditer » du bureau ; un contrat réglé à la
 *    distribution n'en montre aucune, ni la fiche du second adhérent, la cagnotte étant celle du
 *    titulaire (CAG-04) ;
 * 6. un brouillon ne compte ni dans la colonne Contrats de la liste ni dans la tuile de la fiche ;
 * 7. le nombre de la tête de la liste est celui de la recherche.
 *
 * Décor : `SubscriptionFixtureTest`. La saison part à trente jours, donc toutes ses dates sont à
 * venir ; une permanence passée se pose en reculant sa distribution.
 *
 * Lancement : dev/test package=amap file=CustomerSheet
 */
class CustomerSheetTest extends SubscriptionFixtureTest {

	public function testListReadsContractsDutiesAndAbsences(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Ninon');
		$eCustomerSecond = $this->customer($eStructureAmap, 'Octave');
		$eCustomerAlone = $this->customer($eStructureAmap, 'Pia');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$this->second($eSubscription, $eCustomerSecond);

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$eSubscriptionOther = $this->engage($eStructureAmap, $eContractOther, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eDistributionAbsent = $this->nth($cDistribution, 2);

		$this->connect(self::USER);
		$this->features($eStructureAmap, ['duties']);

		$this->absent($eSubscription, $eDistributionAbsent, $this->nth($cDistribution, 5));
		$this->absent($eSubscriptionOther, $eDistributionAbsent, $this->nth($cDistribution, 6));

		$this->signup($this->duty($this->nth($cDistribution, 3), 'Accueil'), $eCustomer);
		$this->signup($this->duty($this->nth($cDistribution, 1), 'Mise en place'), $eCustomer);

		$data = $this->listData(['name' => 'zzTest G2']);

		$eCustomerRow = $this->row($data->cCustomer, $eCustomer);

		$this->assertEquals(2, $eCustomerRow['contracts'], 'deux contrats');
		$this->assertEquals(1, $eCustomerRow['cProducer']->count(), 'tenus par un seul producteur, nommé une fois');
		$this->assertEquals($this->nth($cDistribution, 1)['id'], $eCustomerRow['eVolunteerNext']['duty']['distribution']['id'], 'la prochaine permanence est la plus proche');
		$this->assertEquals([$eDistributionAbsent['id']], $eCustomerRow['cDistributionAbsent']->getIds(), 'la date d\'absence se dit une fois pour deux contrats');

		$eCustomerSecondRow = $this->row($data->cCustomer, $eCustomerSecond);

		$this->assertEquals([1, [$eDistributionAbsent['id']]], [$eCustomerSecondRow['contracts'], $eCustomerSecondRow['cDistributionAbsent']->getIds()], 'le second adhérent tient la souscription et son absence');

		$eCustomerAloneRow = $this->row($data->cCustomer, $eCustomerAlone);

		$this->assertEquals([0, TRUE, TRUE], [$eCustomerAloneRow['contracts'], $eCustomerAloneRow['eVolunteerNext']->empty(), $eCustomerAloneRow['cDistributionAbsent']->empty()], 'un adhérent sans rien n\'a rien');

		$this->assertTrue($this->listHtml($data) !== '', 'la liste des adhérents ne se rend pas');

	}

	/**
	 * Un contrat fini n'est plus en cours : l'adhérent qui reconduit ne compte pas double, sa
	 * souscription d'hier restant `SIGNED`, l'arrivée au terme se lisant sur `endAt`.
	 */
	public function testListLeavesEndedSubscription(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Ulysse');

		$eSubscriptionEnded = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$this->engage($eStructureAmap, $eContractOther, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);

		// `build()` refuserait une fin de souscription dans le passé : c'est le cas que le test éprouve,
		// une saison écoulée dont la souscription est restée signée.
		$eSubscriptionEnded['endAt'] = $this->day(-1);
		Subscription::model()->select(['endAt'])->update($eSubscriptionEnded);

		$eCustomerRow = $this->row($this->listData(['name' => 'zzTest G2'])->cCustomer, $eCustomer);

		$this->assertEquals(1, $eCustomerRow['contracts'], 'la souscription terminée hier ne compte plus');

	}

	/**
	 * Un brouillon n'engage personne : la colonne Contrats de la liste, ses logos et la tuile de la
	 * fiche ne le comptent pas (F6, point 3).
	 */
	public function testListAndSheetLeaveADraft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Wanda');

		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eContractDraft = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$eSubscriptionDraft = $this->subscribe($eStructureAmap, $eContractDraft, $this->post($eContractDraft, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		$this->connect(self::USER);

		if($this->assertDecorPresent(SubscriptionLib::getById($eSubscriptionDraft['id'])['status'] === Subscription::DRAFT, 'un brouillon à côté d\'une souscription signée') === FALSE) {
			return;
		}

		$eCustomerRow = $this->row($this->listData(['name' => 'Wanda'])->cCustomer, $eCustomer);

		$this->assertEquals(1, $eCustomerRow['contracts'], 'la colonne Contrats compte le brouillon');

		$this->assertEquals(1, $this->sheetData($eCustomer)->e['running'], 'la tuile de la fiche compte le brouillon');

	}

	/**
	 * Le nombre de la tête dit les adhérents que la liste montre : ceux de la recherche, et non tous
	 * ceux de l'AMAP (F6, point 9).
	 */
	public function testTitleCountsTheSearch(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap] = $this->scene();

		$this->customer($eStructureAmap, 'Xavière');
		$this->customer($eStructureAmap, 'Yanis');

		$this->connect(self::USER);

		$data = $this->listData(['name' => 'Xavière']);

		if($this->assertDecorPresent($data->counts[\selling\Customer::ACTIVE] > 1, 'une AMAP de plus d\'un adhérent') === FALSE) {
			return;
		}

		$this->assertEquals(1, $data->customersFound, 'la tête ne compte pas les adhérents de la recherche');

	}

	/** La pastille de la liste se décide sur le compte et l'invitation de chaque ligne. */
	public function testListReadsTheAccount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomerWithout = $this->customer($eStructureAmap, 'Quentin Pastille', email: 'zztest.pastille.quentin@example.org');
		$eCustomerWith = $this->customer($eStructureAmap, 'Rose Pastille', $this->getUser($this->userEmployee));

		$data = $this->listData(['name' => 'Pastille']);
		$cCustomer = $data->cCustomer;

		$eCustomerRow = $this->row($cCustomer, $eCustomerWithout);

		$this->assertTrue($eCustomerRow['user']->empty(), 'l\'adhérent sans compte en porte un');
		$this->assertTrue($eCustomerRow['invite']->empty(), 'l\'adhérent jamais invité porte une invitation');
		$this->assertTrue($this->row($cCustomer, $eCustomerWith)['user']->is($this->getUser($this->userEmployee)), 'le compte rattaché ne se lit pas');

		// Sans compte, la liste offre une seule porte vers l'invitation : la roue de la liste n'en ajoute
		// pas une seconde. Le test ne dit pas où la porte est posée, la marque qui suit l'adresse se voit
		// dans Chrome.
		$html = $this->listHtml($data);

		$this->assertEquals(
			[1, 0],
			[
				substr_count($html, 'href="'.CustomerUi::urlInvite($eCustomerWithout).'"'),
				substr_count($html, 'href="'.CustomerUi::urlInvite($eCustomerWith).'"')
			],
			'la liste n\'offre pas l\'invitation une fois, et une seule, à qui n\'a pas de compte, ou l\'offre à qui en a un'
		);

	}

	public function testListWithoutDuties(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->features($eStructureAmap, []);

		$eCustomer = $this->customer($eStructureAmap, 'Sacha');

		$data = $this->listData(['name' => 'zzTest G2']);

		$this->assertFalse(in_array('duties', $data->columns, TRUE), 'les permanences ne sont pas tenues');
		$this->assertFalse($this->row($data->cCustomer, $eCustomer)->offsetExists('eVolunteerNext'), 'et ne se lisent pas');

	}

	public function testSheetTabs(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Tess');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);
		$this->features($eStructureAmap, ['duties']);

		$this->absent($eSubscription, $this->nth($cDistribution, 2), $this->nth($cDistribution, 5));

		$this->signup($this->duty($this->nth($cDistribution, 3), 'Accueil'), $eCustomer);
		$this->signup($this->duty($this->nth($cDistribution, 4), 'Rangement'), $eCustomer);

		$eDistributionPast = $this->nth($cDistribution, 7);
		$this->signup($this->duty($eDistributionPast, 'Mise en place'), $eCustomer);
		$this->backdate($eDistributionPast, 7);

		$data = $this->sheetData($eCustomer);

		$this->assertEquals(
			['Accueil', 'Rangement', 'Mise en place'],
			array_values($data->e['cVolunteer']->makeArray(fn(Volunteer $eVolunteer) => $eVolunteer['duty']['name'])),
			'les permanences à venir dans l\'ordre, puis la passée'
		);

		$html = new CustomerUi()->getOneTabs($data->e, $data->duties);

		$this->assertTrue(str_contains($html, 'tabs-h-fold'), 'les onglets se replient en menu quand ils débordent');
		$this->assertTrue(str_contains($html, SubscriptionUi::urlCollective($data->e['cSubscription']->first())), 'le contrat mène à la souscription');
		$this->assertEquals($this->nth($cDistribution, 5)['id'], $data->e['cSubscriptionDistribution']->first()['postponedTo']['id'], 'l\'absence ne dit pas où va le panier');

		$this->features($eStructureAmap, []);

		$data = $this->sheetData($eCustomer);

		$this->assertTrue($data->e['cVolunteer']->empty(), 'ni de lecture');

	}

	/**
	 * G9-24 : la fiche compte en tête les contrats en cours et les permanences, et ce que chaque
	 * contrat a livré.
	 */
	public function testSheetReunitesFigures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 14);

		$eCustomer = $this->customer($eStructureAmap, 'Ugo');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionOther = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Vera'), $eProduct, $ePoint, $cDistribution);

		$eContractEnded = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$eSubscriptionEnded = $this->engage($eStructureAmap, $eContractEnded, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);

		// `build()` refuserait une fin dans le passé : c'est le cas éprouvé, une saison écoulée restée signée.
		$eSubscriptionEnded['endAt'] = $this->day(-1);
		Subscription::model()->select(['endAt'])->update($eSubscriptionEnded);

		$this->features($eStructureAmap, ['duties']);

		$this->signup($this->duty($this->nth($cDistribution, 0), 'Accueil'), $eCustomer);
		$this->signup($this->duty($this->nth($cDistribution, 3), 'Accueil'), $eCustomer);
		$this->signup($this->duty($this->nth($cDistribution, 4), 'Rangement'), $eCustomer);

		// Le lendemain de la première distribution : elle est livrée, et la permanence de ce jour-là passée.
		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 0)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		// Sans `SubscriptionDistributionLib::collect()` : l'émargement n'est pas ce que le cas éprouve,
		// seulement la feuille tenue qu'il laisse, sur laquelle le panier de Ugo reste non retiré.
		$eSubscriptionDistributionOther = SubscriptionDistribution::model()
			->select(['id'])
			->whereSubscription($eSubscriptionOther)
			->whereDistribution($this->nth($cDistribution, 0))
			->get();
		$eSubscriptionDistributionOther['collectedAt'] = \Clock::datetime();
		SubscriptionDistribution::model()->select(['collectedAt'])->update($eSubscriptionDistributionOther);

		$data = $this->sheetData($eCustomer);

		$this->assertEquals(1, $data->e['running'], 'la souscription finie hier n\'est plus en cours');
		$this->assertEquals([1, 2], [$data->e['dutiesPast'], $data->e['dutiesUpcoming']], 'une permanence passée, deux à venir');

		$eSubscriptionRead = $data->e['cSubscription'][$eSubscription['id']];

		$this->assertEquals(1, $eSubscriptionRead['delivered'], 'un panier livré');
		$this->assertEquals(round($eSubscriptionRead['amountDistribution'], 2), $eSubscriptionRead['deliveredAmount'], 'le montant livré est celui d\'un panier');
		$this->assertEquals(1, $eSubscriptionRead['notCollected'], 'le panier que Ugo n\'a pas retiré, sur une feuille tenue, n\'est pas dit');

		$this->assertTrue(new CustomerUi()->getOne($data->e, $data->duties) !== '', 'la fiche ne se rend pas avec ses contrats en cours et ses permanences');

	}

	public function testSheetQueriesDoNotGrowWithSubscriptions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Ugo');
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);

		// Chaque mesure suit une lecture pour rien : `connect()` vide les mémoires de la requête, le
		// calendrier, les tarifs d'adhésion, le membre, et la mesure qui les remplirait compterait ce
		// que la fiche ne paie qu'une fois, quel que soit le nombre de souscriptions.
		$this->sheetData($eCustomer);

		$queriesOne = $this->countQueries(fn() => $this->sheetData($eCustomer));

		$this->connect($this->userProducer);

		foreach([1, 2] as $contract) {
			$this->engage($eStructureAmap, $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct), $eCustomer, $eProduct, $ePoint, $cDistribution);
		}

		$this->connect(self::USER);
		$this->sheetData($eCustomer);

		$data = new \stdClass();

		$queriesThree = $this->countQueries(function() use($eCustomer, &$data) {
			$data = $this->sheetData($eCustomer);
		});

		$this->assertEquals(3, $data->e['cSubscription']->count(), 'l\'adhérent ne tient pas trois souscriptions');
		$this->assertEquals($queriesOne, $queriesThree, 'la fiche joue une requête de plus par souscription');

	}

	public function testSheetShowsTheWallets(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomer = $this->customer($eStructureAmap, 'Ugo');
		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);

		$this->assertTrue($this->sheetData($eCustomer)->e['cCustomerWallet']->empty(), 'la fiche montre une cagnotte pour un contrat réglé à la distribution');

		$eContract['paymentMode'] = Contract::WALLET;

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : le décor
		// veut un contrat réglé par la cagnotte, que `PaymentModeTest` éprouve par sa route.
		ContractLib::update($eContract, ['paymentMode']);

		$data = $this->sheetData($eCustomer);

		$customerProducer = Subscription::model()
			->select(['customerProducer'])
			->whereId($eSubscription)
			->get()['customerProducer']['id'];

		$this->assertEquals([$customerProducer], $data->e['cCustomerWallet']->getIds(), 'la fiche ne lit pas la cagnotte de l\'adhérent chez le producteur');

		$eCustomerWallet = $data->e['cCustomerWallet'][$customerProducer];

		$this->assertEquals($eContract['producer']['id'], $eCustomerWallet['eProducer']['id'], 'la cagnotte ne porte pas son rattachement');
		$this->assertEquals([0.0, TRUE], [$eCustomerWallet['balance'], $eCustomerWallet['due']], 'la cagnotte vide n\'est pas à recharger');

		$html = new WalletUi()->getByMember($data->e['cCustomerWallet']);

		$this->assertTrue(str_contains($html, WalletUi::urlCredit($eCustomerWallet['eProducer'], $eCustomerWallet)), 'le bureau ne peut pas créditer la cagnotte depuis la fiche');

		// La cagnotte est celle du titulaire : le second adhérent tient la souscription sans elle.
		$eCustomerSecond = $this->customer($eStructureAmap, 'Ulysse');
		$this->second($eSubscription, $eCustomerSecond);

		$data = $this->sheetData($eCustomerSecond);

		$this->assertEquals([$eSubscription['id']], $data->e['cSubscription']->getIds(), 'témoin : la fiche du second adhérent ne lit pas la souscription');
		$this->assertTrue($data->e['cCustomerWallet']->empty(), 'la fiche du second adhérent montre la cagnotte du titulaire');

	}

	/** La fiche lit l'adhésion de l'adhérent, et rien sans adhésions dans l'AMAP. */
	public function testSheetTitleSaysMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomer = $this->customer($eStructureAmap, 'Vera');

		$eMembership = MembershipLib::getNew($eStructureAmap, $eCustomer);
		$eMembership['amount'] = NULL;
		$eMembership['startAt'] = $this->day(-10);
		$eMembership['endAt'] = $this->day(300);
		MembershipLib::create($eMembership);

		$this->features($eStructureAmap, ['membership']);

		$data = $this->sheetData($eCustomer);

		$this->assertEquals($eMembership['id'], $data->e['eMembership']['id'], 'l\'adhésion de l\'adhérent n\'est pas lue');
		$this->assertEquals(Membership::VALID, $data->e['eMembership']['status'], 'l\'adhésion qui court ne se lit pas valide');
		$this->assertFalse($data->e['eMembership']['due'], 'l\'adhésion sans montant se lit à régler');

		$eMembershipRow = $this->row($this->listData(['name' => 'Vera'])->cCustomer, $eCustomer)['eMembership'];

		$this->assertEquals(
			[$eMembershipRow['id'], $eMembershipRow['status'], $eMembershipRow['due']],
			[$data->e['eMembership']['id'], $data->e['eMembership']['status'], $data->e['eMembership']['due']],
			'la tête ne lit pas l\'adhésion de la liste des adhérents'
		);

		$this->features($eStructureAmap, []);

		$data = $this->sheetData($eCustomer);

		$this->assertFalse($data->e->offsetExists('eMembership'), 'sans adhésions dans l\'AMAP, rien ne se lit');

	}

	/* ------------------------------------------------------------------ outils */

	/** Les fonctionnalités de l'AMAP, posées sans repasser par l'interrupteur, que `FeatureTest` éprouve. */
	protected function features(\structure\Structure $eStructure, array $features): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		// `ConfigurationLib::getByStructure()` mémoïse par structure : sans purge, la page lirait la liste d'avant.
		$this->forgetSeed();

	}

	/** Le second adhérent d'une souscription, écrit par le Lib comme le panneau qui le désigne. */
	protected function second(Subscription $eSubscription, \selling\Customer $eCustomer): void {

		$eSubscription['customerSecond'] = $eCustomer;

		SubscriptionLib::update($eSubscription, ['customerSecond']);

	}

	protected function absent(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => (string)$eDistributionHost['id']]);

	}

	protected function duty(Distribution $eDistribution, string $name): Duty {

		$eDuty = new Duty([
			'distribution' => $eDistribution,
			'name' => $name,
			'places' => 2
		]);

		DutyLib::create($eDuty);

		return DutyLib::getById($eDuty['id']);

	}

	protected function signup(Duty $eDuty, \selling\Customer $eCustomer): void {

		$eVolunteer = VolunteerLib::getNew($eDuty);
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

	}

	protected function listData(array $input): \stdClass {

		$action = $this->executePageAction('ferme/'.$this->amap.'/adherents', $input, 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('la liste des adhérents ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	protected function listHtml(\stdClass $data): string {
		return new CustomerUi()->getList($data->eStructure, $data->cCustomer, $data->counts, $data->status, $data->page, $data->columns, $data->membershipCreate);
	}

	protected function sheetData(\selling\Customer $eCustomer): \stdClass {

		$action = $this->executePageAction('adherent/'.$eCustomer['id'], [], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('la fiche de l\'adhérent ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** La ligne de cet adhérent : la collection de la page n'est pas indexée par identifiant. */
	protected function row(\Collection $cCustomer, \selling\Customer $eCustomer): \selling\Customer {
		return $cCustomer->find(fn(\selling\Customer $e) => $e->is($eCustomer))->first();
	}

}
?>
