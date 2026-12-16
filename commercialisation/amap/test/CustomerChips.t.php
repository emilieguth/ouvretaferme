<?php
namespace amap;

/**
 * Les jetons de la liste des adhérents : « Sans contrat en cours », « Compte non rattaché » et « Sans
 * adresse e-mail », chacun avec le nombre d'adhérents actifs qu'il garde.
 *
 * Ce qui s'y prouve :
 * 1. « Sans contrat en cours » garde exactement les adhérents que la colonne Contrats dit sans contrat
 *    (`SubscriptionLib::whereRunning()`, lu par la colonne comme par le jeton) : une souscription
 *    signée ou résiliée qui garde une date court, pour son porteur comme pour son second adhérent ;
 *    un brouillon, une résiliée sans date et une souscription finie ne courent pas ;
 * 2. les trois nombres comptent les adhérents actifs de cette AMAP seule, sans les retirés, sans ceux
 *    d'une autre AMAP, et la recherche par nom ne les change pas ; chaque jeton choisi rend la liste de
 *    ses adhérents ;
 * 3. les jetons se cumulent : la liste garde les adhérents de tous les jetons choisis, chaque jeton
 *    garde le nombre de son seul filtre, et aucun jeton ne se choisit sur l'onglet des retirés, dont la
 *    page ne compte pas les jetons ;
 * 4. sous un jeton, nom cherché compris, la tête compte les lignes que la liste montre, comme sous un
 *    nom cherché seul. La phrase de la liste vide, libellé d'écran, se juge dans Chrome.
 *
 * Décor : `SubscriptionFixtureTest`, la saison de huit semaines et son contrat ouvert, dans la
 * transaction de chaque méthode. Les adhérents sont posés par `customer()`, sous le nom `zzTest G2`
 * qui sert aussi à chercher. L'AMAP semée garde d'un lancement à l'autre des adhérents que la méthode
 * ne pose pas : les nombres se comparent donc à ceux d'avant la scène.
 *
 * Lancement : dev/test package=amap file=CustomerChips
 */
class CustomerChipsTest extends SubscriptionFixtureTest {

	/** Les jetons d'une AMAP qui ne tient pas les adhésions, celle du décor ; ceux des adhésions sont dans `CustomerPayment`. */
	const CHIPS = ['withoutContract', 'withoutAccount', 'withoutEmail'];

	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	public function testTheContractChipKeepsWhatTheColumnShowsWithoutContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $cCustomer, $running] = $this->contractScene();

		$this->assertEquals($running, $this->getContracts($eStructureAmap, $cCustomer), 'témoin : la colonne Contrats ne dit pas qui court');

		$this->assertEquals(
			array_keys(array_filter($running, fn(bool $isRunning) => $isRunning === FALSE)),
			$this->getListed($eStructureAmap, $cCustomer, 'withoutContract'),
			'le jeton « Sans contrat en cours » ne garde pas ceux que la colonne Contrats dit sans contrat'
		);

	}

	public function testTheContractChipCountsWhatTheColumnShowsWithoutContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$before = CustomerLib::countWithout($this->getStructure($this->amap));

		[$eStructureAmap, , $running] = $this->contractScene();

		$after = CustomerLib::countWithout($eStructureAmap);

		$this->assertEquals(count(array_filter($running, fn(bool $isRunning) => $isRunning === FALSE)), $after['withoutContract'] - $before['withoutContract'], 'le nombre de « Sans contrat en cours » ne compte pas les adhérents que la colonne dit sans contrat');

	}

	public function testASubscriptionOverRunsNoMore(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $cCustomer, , $cDistribution] = $this->contractScene();

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1)))->modify('+1 day')->format('Y-m-d').' 08:00:00');

		$this->assertEquals($cCustomer->getIds(), $this->getListed($eStructureAmap, $cCustomer, 'withoutContract'), 'une souscription finie garde son adhérent hors du jeton « Sans contrat en cours »');

	}

	public function testTheChipsCountTheActiveMembersOfThisAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eStructureBlank = $this->getStructure($this->amapBlank);

		$before = CustomerLib::countWithout($eStructureAmap, FALSE);
		$beforeBlank = CustomerLib::countWithout($eStructureBlank, FALSE);

		$eCustomerBare = $this->customer($eStructureAmap, 'Nu');
		$eCustomerFull = $this->customer($eStructureAmap, 'Relié', $this->getUser($this->userEmployee), 'zztest.chips.relie@example.org');
		$eCustomerEmail = $this->customer($eStructureAmap, 'Écrit', email: 'zztest.chips.ecrit@example.org');
		$eCustomerRetired = $this->customer($eStructureAmap, 'Parti');

		$eCustomerRetired['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomerRetired, ['status']);

		$this->customer($eStructureBlank, 'Ailleurs');

		$after = CustomerLib::countWithout($eStructureAmap, FALSE);

		$this->assertEquals(
			['withoutContract' => 3, 'withoutAccount' => 2, 'withoutEmail' => 1],
			array_map(fn(string $filter) => $after[$filter] - $before[$filter], array_combine(self::CHIPS, self::CHIPS)),
			'les jetons ne comptent pas les trois adhérents actifs posés, sans le retiré ni celui d\'une autre AMAP'
		);

		$this->assertEquals(
			['withoutContract' => 1, 'withoutAccount' => 1, 'withoutEmail' => 1],
			array_map(fn(string $filter) => CustomerLib::countWithout($eStructureBlank, FALSE)[$filter] - $beforeBlank[$filter], array_combine(self::CHIPS, self::CHIPS)),
			'témoin : l\'adhérent de l\'autre AMAP n\'y est pas compté'
		);

		$cCustomer = new \Collection([
			$eCustomerBare['id'] => $eCustomerBare,
			$eCustomerFull['id'] => $eCustomerFull,
			$eCustomerEmail['id'] => $eCustomerEmail
		]);

		$this->assertEquals([$eCustomerBare['id'], $eCustomerEmail['id']], $this->getListed($eStructureAmap, $cCustomer, 'withoutAccount'), '« Compte non rattaché » ne garde pas les adhérents sans compte');
		$this->assertEquals([$eCustomerBare['id']], $this->getListed($eStructureAmap, $cCustomer, 'withoutEmail'), '« Sans adresse e-mail » ne garde pas les adhérents sans adresse');

		$data = $this->viewData('ferme/'.$this->amap.'/adherents', ['name' => 'zzTest G2']);

		$this->assertEquals($after, $data->without, 'la recherche par nom change le nombre des jetons, qui comptent toute l\'AMAP');

	}

	public function testChipsCumulate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomerBare = $this->customer($eStructureAmap, 'Nu');
		$eCustomerEmail = $this->customer($eStructureAmap, 'Écrit', email: 'zztest.chips.ecrit@example.org');

		$data = $this->viewData('ferme/'.$this->amap.'/adherents', ['withoutEmail' => '1', 'withoutAccount' => '1', 'name' => 'zzTest G2']);

		$this->assertEquals(
			['withoutContract' => FALSE, 'withoutAccount' => TRUE, 'withoutEmail' => TRUE],
			array_map(fn(string $filter) => $data->search->get($filter), array_combine(self::CHIPS, self::CHIPS)),
			'une adresse qui porte deux jetons ne les garde pas tous les deux'
		);

		$this->assertEquals([$eCustomerBare['id']], $this->getIdsAmong($data->cCustomer, [$eCustomerBare['id'], $eCustomerEmail['id']]), 'la liste ne garde pas les seuls adhérents des deux jetons');
		$this->assertEquals(CustomerLib::countWithout($eStructureAmap, FALSE), $data->without, 'un jeton choisi change le nombre d\'un autre, qui compte son seul filtre');

		$eCustomerBare['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomerBare, ['status']);

		$data = $this->viewData('ferme/'.$this->amap.'/adherents', ['status' => \selling\Customer::INACTIVE, 'withoutEmail' => '1']);

		$this->assertEquals([], $data->search->getFiltered(['status']), 'un jeton se choisit sur l\'onglet des retirés');
		$this->assertEquals([], $data->without, 'l\'onglet des retirés compte les jetons');
		$this->assertEquals([$eCustomerBare['id']], $this->getIdsAmong($data->cCustomer, [$eCustomerBare['id'], $eCustomerEmail['id']]), 'témoin : l\'onglet des retirés ne montre pas le retiré');

	}

	public function testUnderAChipTheHeadCountsTheRowsShown(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->customer($this->getStructure($this->amap), 'Nu');

		// Un retiré : sans lui, l'onglet « Dans l'AMAP » serait le seul et la tête compterait toujours.
		$eCustomerRetired = $this->customer($this->getStructure($this->amap), 'Parti');
		$eCustomerRetired['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomerRetired, ['status']);

		$data = $this->viewData('ferme/'.$this->amap.'/adherents', ['withoutEmail' => '1']);
		$this->assertEquals($data->cCustomer->getFound(), $data->customersFound, 'sous un jeton, la tête ne compte pas les lignes de la liste');

		$data = $this->viewData('ferme/'.$this->amap.'/adherents', ['withoutEmail' => '1', 'withoutAccount' => '1', 'name' => 'zzTest G2']);
		$this->assertEquals($data->cCustomer->getFound(), $data->customersFound, 'sous deux jetons et un nom, la tête ne compte pas les lignes de la liste');

		$this->assertTrue(is_int($this->viewData('ferme/'.$this->amap.'/adherents', ['name' => 'zzTest G2'])->customersFound), 'un nom cherché seul retire le compte de la tête');
		$this->assertEquals(NULL, $this->viewData('ferme/'.$this->amap.'/adherents')->customersFound, 'sans critère, la tête répète le nombre que l\'onglet « Dans l\'AMAP » dit déjà');

	}

	/**
	 * Six adhérents sur le contrat de la scène, `$running` disant pour chacun si la colonne Contrats
	 * doit lui compter un contrat : le porteur d'une signée et son second adhérent, le porteur d'une
	 * résiliée qui garde des dates, celui d'une résiliée qui n'en garde aucune, celui d'un brouillon, et
	 * un adhérent sans souscription.
	 */
	private function contractScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomerSigned = $this->customer($eStructureAmap, 'Signé');
		$eCustomerSecond = $this->customer($eStructureAmap, 'Second');
		$eCustomerCanceled = $this->customer($eStructureAmap, 'Résilié');
		$eCustomerCanceledEmpty = $this->customer($eStructureAmap, 'Résilié sans date');
		$eCustomerDraft = $this->customer($eStructureAmap, 'Brouillon');
		$eCustomerNone = $this->customer($eStructureAmap, 'Aucun');

		$eSubscriptionSigned = $this->engage($eStructureAmap, $eContract, $eCustomerSigned, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionSigned['customerSecond'] = $eCustomerSecond;
		SubscriptionLib::update($eSubscriptionSigned, ['customerSecond']);

		$this->cancel($this->engage($eStructureAmap, $eContract, $eCustomerCanceled, $eProduct, $ePoint, $cDistribution), $this->getDeliveryDate($this->nth($cDistribution, 2)));

		$eSubscriptionEmpty = $this->engage($eStructureAmap, $eContract, $eCustomerCanceledEmpty, $eProduct, $ePoint, $cDistribution, array_values(array_diff($cDistribution->getIds(), [$this->nth($cDistribution, 0)['id']])));
		$this->cancel($eSubscriptionEmpty, NULL);

		$this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $eCustomerDraft, $eProduct, $ePoint, $cDistribution->getIds()));

		$this->connect(self::USER);

		$cCustomer = new \Collection();

		foreach([$eCustomerSigned, $eCustomerSecond, $eCustomerCanceled, $eCustomerCanceledEmpty, $eCustomerDraft, $eCustomerNone] as $eCustomer) {
			$cCustomer[$eCustomer['id']] = $eCustomer;
		}

		$running = [
			$eCustomerSigned['id'] => TRUE,
			$eCustomerSecond['id'] => TRUE,
			$eCustomerCanceled['id'] => TRUE,
			$eCustomerCanceledEmpty['id'] => FALSE,
			$eCustomerDraft['id'] => FALSE,
			$eCustomerNone['id'] => FALSE
		];

		return [$eStructureAmap, $cCustomer, $running, $cDistribution];

	}

	/** La résiliation à `$endAt`, ou sur son début quand elle ne garde aucune date, comme la page la fait. */
	private function cancel(Subscription $eSubscription, ?string $endAt): void {

		// La résiliation part d'une souscription relue : l'étape `endAt.within` pèse la date contre la
		// période du contrat, que seule la sélection fait descendre.
		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionLib::cancel($eSubscriptionRead, [
			'endAt' => $endAt ?? $eSubscriptionRead['startAt'],
			'canceledReason' => 'zzTest jetons'
		]);

	}

	/** Ce que la colonne Contrats dit de chaque adhérent, lu comme la page le lit. */
	private function getContracts(\structure\Structure $eStructureAmap, \Collection $cCustomer): array {

		$cCustomerRead = \selling\CustomerLib::getByIds($cCustomer->getIds(), index: 'id');

		CustomerLib::fillForList($eStructureAmap, $cCustomerRead);

		$contracts = [];

		foreach($cCustomer as $eCustomer) {
			$contracts[$eCustomer['id']] = ($cCustomerRead[$eCustomer['id']]['contracts'] > 0);
		}

		return $contracts;

	}

	/** Parmi `$cCustomer`, les adhérents que la liste garde sous ce jeton, dans l'ordre de `$cCustomer`. */
	private function getListed(\structure\Structure $eStructureAmap, \Collection $cCustomer, string $filter): array {

		$cCustomerListed = CustomerLib::getForList($eStructureAmap, 0, new \Search([
			'name' => 'zzTest G2',
			'status' => \selling\Customer::ACTIVE,
			$filter => TRUE
		], 'lastName'));

		return $this->getIdsAmong($cCustomerListed, $cCustomer->getIds());

	}

	/** Parmi `$ids`, ceux que la liste porte, dans l'ordre de `$ids`. */
	private function getIdsAmong(\Collection $cCustomerListed, array $ids): array {

		return array_values(array_intersect($ids, $cCustomerListed->getIds()));

	}

}
?>
