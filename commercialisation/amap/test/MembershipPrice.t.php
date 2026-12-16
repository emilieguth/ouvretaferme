<?php
namespace amap;

/**
 * Les tarifs de la cotisation, son moment et ses moyens de règlement, du réglage du bureau au
 * formulaire public, puis à la demande et à l'adhésion qui en naissent.
 *
 * Ce qui s'y prouve :
 *
 * 1. la page Cotisation écrit les tarifs ligne à ligne, dans l'ordre posté, en garde l'ordre à la
 *    réécriture, retire la ligne retirée, ignore une ligne laissée vide, et nomme sous sa ligne le
 *    refus d'un nom ou d'un montant ;
 * 2. deux tarifs ne portent pas le même nom : c'est le nom que la demande fige ;
 * 3. les moyens acceptés se choisissent parmi ceux que l'AMAP encaisse, et le virement exige l'IBAN
 *    et le libellé ;
 * 4. « Par adhérent » et « par ménage » s'enregistrent et donnent le même montant, celui du tarif ;
 * 5. le formulaire public poste le tarif, le premier coché quand il y en a plusieurs, et sa phrase
 *    suit le réglage « Se règle » ;
 * 6. la demande fige le nom du tarif, son montant et le moyen choisis, refuse un tarif ou un moyen
 *    qui n'est pas proposé, et l'adhésion les reprend à l'acceptation.
 *
 * Décor : `MembershipRequestFixtureTest`. Isolation : une transaction par méthode, annulée en
 * tearDown().
 *
 * Lancement : dev/test package=amap file=MembershipPrice
 */
class MembershipPriceTest extends MembershipRequestFixtureTest {

	public function setUp(): void {

		// ⚠️ `MethodLib` mémoïse les moyens par structure pour tout le processus, et un fichier joué
		// avant celui-ci a pu les lire dans une transaction annulée depuis : la page jugerait alors les
		// moyens postés contre un état qui n'est plus celui de la base.
		\payment\MethodLib::deleteCache($this->getStructure($this->amap));

		parent::setUp();

	}

	public function testThePricesAreWrittenLineByLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, features: ['membership', 'form']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'name' => [0 => 'Tarif normal', 1 => 'Tarif réduit', 2 => '', 3 => 'Tarif solidaire'],
			'amount' => [0 => '15', 1 => '8.50', 2 => '', 3 => '25']
		])), 'les tarifs s\'enregistrent');

		$cMembershipPrice = MembershipPriceLib::getByAmap($eStructure);

		$this->assertEquals(['Tarif normal', 'Tarif réduit', 'Tarif solidaire'], array_values($cMembershipPrice->getColumn('name')), 'dans l\'ordre posté, sans la ligne laissée vide');
		$this->assertEquals([15.0, 8.5, 25.0], array_values($cMembershipPrice->getColumn('amount')), 'avec leurs montants');

		$ids = $cMembershipPrice->getIds();

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'name' => [0 => 'Tarif normal', 3 => 'Tarif solidaire'],
			'amount' => [0 => '16', 3 => '25']
		])), 'une ligne retirée s\'enregistre');

		$cMembershipPrice = MembershipPriceLib::getByAmap($eStructure);

		$this->assertEquals(['Tarif normal', 'Tarif solidaire'], array_values($cMembershipPrice->getColumn('name')), 'la ligne retirée disparaît');
		$this->assertEquals([16.0, 25.0], array_values($cMembershipPrice->getColumn('amount')), 'et le montant changé est écrit');
		$this->assertEquals([$ids[0], $ids[1]], $cMembershipPrice->getIds(), 'les lignes gardées sont réécrites sur place, dans l\'ordre');

		$this->assertEquals([\FailAction::class, 'MembershipPrice::name.check'], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'name' => [0 => 'Tarif normal', 1 => ''],
			'amount' => [0 => '16', 1 => '8']
		])), 'un montant sans nom est refusé');
		$this->assertTrue(AlertUi::getError('MembershipPrice::name.check') !== NULL, 'et le refus a son message');

		$this->assertEquals([\FailAction::class, 'MembershipPrice::amount.check'], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'name' => [0 => 'Tarif normal'],
			'amount' => [0 => '-3']
		])), 'un montant négatif est refusé');
		$this->assertTrue(AlertUi::getError('MembershipPrice::amount.check') !== NULL, 'et le refus a son message');

		$this->assertEquals([\FailAction::class, 'MembershipPrice::amount.max'], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'name' => [0 => 'Tarif normal'],
			'amount' => [0 => (string)(MembershipPrice::model()->getPropertyRange('amount')[1] + 1)]
		])), 'un montant au delà de la colonne est refusé par son étape');
		$this->assertTrue(AlertUi::getError('MembershipPrice::amount.max') !== NULL, 'qui a son message');
		$this->assertTrue(AlertUi::getError('MembershipPrice::amount.check') !== AlertUi::getError('MembershipPrice::amount.max'), 'autre que celui d\'un montant négatif');

		$this->assertEquals([\FailAction::class, 'MembershipPrice::name.duplicate'], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'name' => [0 => 'Tarif normal', 1 => 'Tarif normal'],
			'amount' => [0 => '16', 1 => '8']
		])), 'deux tarifs du même nom sont refusés');
		$this->assertTrue(AlertUi::getError('MembershipPrice::name.duplicate') !== NULL, 'et le refus a son message');

		$this->assertEquals([16.0, 25.0], array_values(MembershipPriceLib::getByAmap($eStructure)->getColumn('amount')), 'aucun refus n\'écrit rien');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'name' => [0 => ''],
			'amount' => [0 => '']
		])), 'retirer tous les tarifs s\'enregistre');

		$this->assertEquals(0, MembershipPriceLib::getByAmap($eStructure)->count(), 'et l\'AMAP ne demande plus de cotisation');
		$this->assertFalse(ConfigurationLib::readByStructure($eStructure)->hasMembershipPrice(), 'ce que la configuration dit');

	}

	public function testTheMethodsAreThoseOfTheAmapAndTheTransferAsksItsDetails(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, features: ['membership', 'form']);

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);
		$eMethodTransfer = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::TRANSFER);
		$eMethodElsewhere = \payment\MethodLib::getByFqn($this->getStructure($this->producer), \payment\MethodLib::CHECK);

		$this->assertEquals([\FailAction::class, 'Configuration::membershipMethods.available'], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'membershipMethods' => [$eMethodCheck['id'], $eMethodElsewhere['id']]
		])), 'un moyen d\'une autre structure est refusé');
		$this->assertTrue(AlertUi::getError('Configuration::membershipMethods.available') !== NULL, 'et le refus a son message');

		$this->assertEquals([\FailAction::class, 'Configuration::membershipIban.required, Configuration::membershipTransferLabel.required'], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'membershipMethods' => [$eMethodCheck['id'], $eMethodTransfer['id']]
		])), 'le virement sans IBAN ni libellé est refusé sur les deux champs');
		$this->assertTrue(AlertUi::getError('Configuration::membershipIban.required') !== NULL, 'le refus de l\'IBAN a son message');
		$this->assertTrue(AlertUi::getError('Configuration::membershipTransferLabel.required') !== NULL, 'celui du libellé aussi');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'membershipMethods' => [(string)$eMethodCheck['id'], (string)$eMethodTransfer['id']],
			'membershipCheckOrder' => 'zzTest AMAP',
			'membershipIban' => 'fr76 3000 6000 0112 3456 7890 189',
			'membershipTransferLabel' => 'Cotisation',
			'membershipPer' => Configuration::HOUSEHOLD,
			'membershipPaidOn' => Configuration::ACCEPTED
		])), 'le virement avec ses coordonnées s\'enregistre');

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$this->assertEquals([$eMethodCheck['id'], $eMethodTransfer['id']], $eConfiguration['membershipMethods'], 'les moyens sont écrits en entiers');
		$this->assertEquals('FR7630006000011234567890189', $eConfiguration['membershipIban'], 'l\'IBAN est écrit sans espace, en capitales');
		$this->assertEquals('Cotisation', $eConfiguration['membershipTransferLabel']);
		$this->assertEquals('zzTest AMAP', $eConfiguration['membershipCheckOrder']);
		$this->assertEquals(Configuration::HOUSEHOLD, $eConfiguration['membershipPer'], 'la cotisation par ménage s\'enregistre');
		$this->assertEquals(Configuration::ACCEPTED, $eConfiguration['membershipPaidOn']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'membershipMethods' => [$eMethodCheck['id']]
		])), 'sans le virement, ni IBAN ni libellé ne sont exigés');

		$html = $this->renderView('ferme/'.$eStructure['id'].'/configuration/cotisation', 'amap/configuration', '/ferme/{id}/configuration/cotisation');

		$this->assertTrue(str_contains($html, 'name="membershipMethods[]"'), 'la page porte les cases des moyens');
		$this->assertTrue(str_contains($html, 'name="name[0]"'), 'et une ligne de tarif');
		$this->assertFalse(str_contains($html, 'name="membershipAmount"'), 'et plus le montant unique');

	}

	/**
	 * Sans tarif, ce que les réglages du règlement exigeraient ne s'exige pas. Le formulaire désigne
	 * au script la case du chèque, que son ordre suit. Le groupe « Tarifs » ne porte le nom d'aucun
	 * champ de ligne, sans quoi un refus s'y afficherait une seconde fois, et le nom d'un tarif porte
	 * la longueur que le schéma lui donne.
	 */
	public function testTheSettingsPageFoldsWhatHasNoPurpose(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure, features: ['membership', 'form']);

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);
		$eMethodCash = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);
		$eMethodTransfer = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::TRANSFER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'name' => [0 => ''],
			'amount' => [0 => ''],
			'membershipMethods' => [$eMethodCheck['id'], $eMethodTransfer['id']]
		])), 'sans tarif, le virement n\'exige pas l\'IBAN ni le libellé, repliés avec lui');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'membershipMethods' => [$eMethodCash['id']]
		])), 'un tarif et les espèces s\'enregistrent');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'membershipMethods' => [$eMethodCheck['id']]
		])), 'le chèque s\'enregistre');

		$html = $this->settings($eStructure);

		$this->assertTrue(str_contains($html, 'data-check="'.$eMethodCheck['id'].'"'), 'le formulaire désigne la case du chèque au script');

		$this->assertEquals(0, preg_match('#<div data-wrapper="(name|amount)\[#', $html), 'le groupe « Tarifs » ne porte le nom d\'aucun champ de ligne');
		$this->assertTrue(str_contains($html, 'maxlength="'.MembershipPrice::model()->getPropertyRange('name')[1].'"'), 'le nom d\'un tarif porte la longueur du schéma');

	}

	/**
	 * Un seul moyen accepté se dit, coché, à la place de la liste. Un tarif à 0 reste exactement 0.0 du
	 * formulaire à la demande, puis à l'adhésion, que l'acceptation crée valide et sans vente, et aucun
	 * montant à 0 ne se dit en euros.
	 */
	public function testTheFormSaysTheOnlyMethodAndAFreePrice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);

		$this->configure($eStructure, features: ['form', 'membership'], fields: []);
		$this->setPrices($eStructure, ['Tarif normal' => 15.0], [$eMethodCheck['id']], Configuration::DISTRIBUTION);

		$form = $this->form();

		$this->assertEquals(1, preg_match('#<input[^>]*checked="checked"[^>]*name="method" type="radio" value="'.$eMethodCheck['id'].'"#', $form), 'le seul moyen se montre, coché');

		$this->setPrices($eStructure, ['Tarif solidaire' => 0.0], [$eMethodCheck['id']], Configuration::DISTRIBUTION);

		$eConfiguration = $this->formData()->eConfiguration;

		$this->assertTrue(array_values($eConfiguration['cMembershipPrice']->getColumn('amount')) === [0.0], 'la page prépare un seul tarif, à 0');
		$this->assertFalse($eConfiguration->hasMembershipPricePaid(), 'et rien n\'est payant');
		$this->assertTrue($eConfiguration['membershipPriceTo'] === 0.0, 'son tarif le plus haut est 0, qui retire la cotisation de la phrase de l\'adhésion manquante');

		$this->setPrices($eStructure, ['Tarif normal' => 15.0, 'Tarif solidaire' => 0.0], [$eMethodCheck['id']], Configuration::DISTRIBUTION);

		$cMembershipPrice = $this->formData()->eConfiguration['cMembershipPrice'];

		$this->assertTrue(
			[array_values($cMembershipPrice->getColumn('name')), array_values($cMembershipPrice->getColumn('amount'))] === [['Tarif normal', 'Tarif solidaire'], [15.0, 0.0]],
			'parmi plusieurs tarifs aussi, le gratuit à 0'
		);

		$eMembershipPriceFree = MembershipPriceLib::getByAmap($eStructure)->find(fn(MembershipPrice $e) => $e['name'] === 'Tarif solidaire')->first();

		$eMembershipRequest = $this->receive($eStructure, ['price' => (string)$eMembershipPriceFree['id'], 'method' => $eMethodCheck['id']]);

		$cMembershipRequestScreen = $this->screenData()->cMembershipRequest->find(fn(MembershipRequest $e) => $e->is($eMembershipRequest));

		if($this->assertDecorPresent($cMembershipRequestScreen->count() === 1, 'la demande reçue est sur l\'écran du bureau') === FALSE) {
			return;
		}

		$eMembershipRequestScreen = $cMembershipRequestScreen->first();

		$this->assertTrue([$eMembershipRequestScreen['priceName'], $eMembershipRequestScreen['amount']] === ['Tarif solidaire', 0.0], 'à son tarif gratuit');

		// Le panneau d'acceptation ne dit rien à encaisser que si la demande n'est ni couverte par une
		// adhésion en cours ni sans tarif : ce sont ses deux branches précédentes.
		$this->assertFalse($eMembershipRequestScreen->isMembershipCovered(), 'aucune adhésion en cours ne la couvre');
		$this->assertFalse($eMembershipRequestScreen->isPriceChosenOnAccept(ConfigurationLib::readByStructure($eStructure)), 'et son tarif n\'est pas à choisir à l\'acceptation');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'le bureau accepte');

		$eMembership = MembershipLib::getById(MembershipRequestLib::getById($eMembershipRequest['id'])['membership']['id']);

		$this->assertTrue([$eMembership['status'], $eMembership['amount'], $eMembership['sale']->empty()] === [Membership::VALID, 0.0, TRUE], 'l\'adhésion est créée valide, à 0, sans vente à encaisser');

	}

	/**
	 * Là où l'adhérent lit sa cotisation hors du formulaire, la carte du site public se rend avec
	 * plusieurs tarifs, et la relance par e-mail dit un seul tarif par son montant.
	 */
	public function testTheRenewalAndTheWidgetNameEachPrice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);

		// La carte du site public ne parle de la cotisation que si l'AMAP gère les adhésions.
		$this->configure($eStructure, features: ['form', 'membership'], fields: []);
		$this->setPrices($eStructure, ['Tarif normal' => 15.0, 'Tarif solidaire' => 0.0], [$eMethodCheck['id']], Configuration::DISTRIBUTION);

		$this->assertTrue(new WidgetUi()->getMembership($eStructure, ConfigurationLib::readByStructure($eStructure), '2027-09-01', FALSE) !== '', 'la carte du site public ne se rend pas');

		$this->setPrices($eStructure, ['Tarif normal' => 15.0], [$eMethodCheck['id']], Configuration::DISTRIBUTION);

		$values = MembershipUi::getCustomizeValues(Membership::CUSTOMIZE_RENEW, MembershipLib::getRenewExample($eStructure));

		$this->assertEquals(\util\TextUi::money(15.0), $values['amount'], 'un seul tarif ne se dit pas par son montant');

	}

	/**
	 * Sans tarif payant, rien n'est à régler : le formulaire ne demande pas de moyen et ne dit pas
	 * quand payer, et la réception suit la même règle. Un tarif gratuit parmi des tarifs payants ne
	 * change rien, le moyen reste demandé quel que soit le tarif choisi.
	 */
	public function testAFreeCollectiveAsksNoMethod(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);

		$this->configure($eStructure, fields: []);

		foreach([Configuration::DISTRIBUTION, Configuration::ACCEPTED] as $paidOn) {

			$this->setPrices($eStructure, ['Tarif solidaire' => 0.0], [$eMethodCheck['id']], $paidOn);

			$form = $this->form();

			$this->assertFalse(str_contains($form, 'name="method"'), 'aucun moyen demandé quand tout est gratuit, réglée '.$paidOn);

		}

		$eMembershipPriceFree = MembershipPriceLib::getByAmap($eStructure)->first();

		$eMembershipRequest = $this->receive($eStructure, ['email' => 'zztest.gratuit@example.org', 'price' => (string)$eMembershipPriceFree['id']]);

		$this->assertTrue($eMembershipRequest['method']->empty(), 'la demande est reçue sans moyen');
		$this->assertEquals(0.0, $eMembershipRequest['amount'], 'et à son tarif gratuit');

		$this->assertEquals([\FailAction::class, 'MembershipRequest::method.accepted'], $this->executePage($this->pathCreate(), $this->input(['email' => 'zztest.gratuit-moyen@example.org', 'price' => (string)$eMembershipPriceFree['id'], 'method' => $eMethodCheck['id']])), 'un moyen posté alors que rien n\'est à régler est refusé, comme le formulaire ne le propose pas');

		$this->setPrices($eStructure, ['Tarif normal' => 15.0, 'Tarif solidaire' => 0.0], [$eMethodCheck['id']], Configuration::DISTRIBUTION);

		$form = $this->form();

		$this->assertTrue(str_contains($form, 'name="method"'), 'avec un tarif payant parmi d\'autres, le moyen reste demandé');

		$eMembershipPriceFree = MembershipPriceLib::getByAmap($eStructure)->find(fn(MembershipPrice $e) => $e['name'] === 'Tarif solidaire')->first();

		$this->assertEquals([\FailAction::class, 'MembershipRequest::method.accepted'], $this->executePage($this->pathCreate(), $this->input(['email' => 'zztest.solidaire@example.org', 'price' => (string)$eMembershipPriceFree['id']])), 'le tarif gratuit choisi parmi des payants demande toujours un moyen');

	}

	public function testHouseholdAndMemberGiveTheSameAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		foreach([Configuration::MEMBER, Configuration::HOUSEHOLD] as $per) {

			$eConfiguration = $this->configure($eStructure, fields: [MembershipRequest::FIELD_HOUSEHOLD], amount: 20.0);
			$eConfiguration['membershipPer'] = $per;
			ConfigurationLib::update($eConfiguration, ['membershipPer']);
			$this->forgetSeed();

			$eMembershipRequest = $this->receive($eStructure, ['email' => 'zztest.'.$per.'@example.org', 'fields' => ['household' => '4']]);

			$this->assertEquals(20.0, $eMembershipRequest['amount'], 'un ménage de quatre personnes doit le montant du tarif, cotisation par '.$per);

		}

	}

	public function testThePublicFormOffersThePricesAndTheMethods(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);
		$eMethodCash = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);

		$this->configure($eStructure, fields: [], amount: 15.0);

		$form = $this->form();

		$this->assertTrue(str_contains($form, 'name="price"'), 'un seul tarif se poste');

		// Le formulaire dit le moment du règlement une fois, sous le titre de la cotisation, d'après le
		// réglage de l'AMAP, et seulement quand un tarif est payant (`MembershipRequestUi::getMembership()`).
		$data = $this->formData();

		$this->assertEquals([Configuration::DISTRIBUTION, TRUE], [$data->eConfiguration['membershipPaidOn'], $data->eConfiguration->hasMembershipPricePaid()], 'par défaut, la cotisation payante se règle à la première distribution');
		$this->assertEquals(MembershipLib::getDefaultEndAt(ConfigurationLib::readByStructure($eStructure), \Clock::date()), $data->e['membershipEndAt'], 'le titre ne dit pas la fin de l\'adhésion que la demande créera');

		$this->setPrices($eStructure, ['Tarif normal' => 15.0, 'Tarif réduit' => 8.0, 'Tarif solidaire' => 25.0], [$eMethodCheck['id'], $eMethodCash['id']], Configuration::ACCEPTED);

		$form = $this->form();
		$cMembershipPrice = MembershipPriceLib::getByAmap($eStructure);

		$this->assertEquals(1, preg_match('#<input[^>]*checked="checked"[^>]*name="price" type="radio" value="'.$cMembershipPrice->first()['id'].'"#', $form), 'le premier est coché');

		$data = $this->formData();

		$this->assertEquals([Configuration::ACCEPTED, TRUE], [$data->eConfiguration['membershipPaidOn'], $data->eConfiguration->hasMembershipPricePaid()], 'le moment du règlement suit le réglage, pour toute la cotisation');
		$this->assertEquals(MembershipLib::getDefaultEndAt(ConfigurationLib::readByStructure($eStructure), \Clock::date()), $data->e['membershipEndAt'], 'la page prépare, pour le titre de la cotisation, la fin de l\'adhésion que la demande créera');

	}

	public function testTheRequestFreezesThePriceAndTheMethodAndTheMembershipKeepsThem(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);
		$eMethodCash = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);
		$eMethodTransfer = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::TRANSFER);

		$this->configure($eStructure, fields: []);
		$this->setPrices($eStructure, ['Tarif normal' => 15.0, 'Tarif réduit' => 8.0], [$eMethodCheck['id'], $eMethodCash['id']], Configuration::DISTRIBUTION);

		$cMembershipPrice = MembershipPriceLib::getByAmap($eStructure);
		$eMembershipPriceReduced = $cMembershipPrice->find(fn(MembershipPrice $e) => $e['name'] === 'Tarif réduit')->first();

		$eMembershipPriceElsewhere = new MembershipPrice(['id' => $eMembershipPriceReduced['id'] + 100000]);

		$this->assertEquals([\FailAction::class, 'MembershipRequest::priceName.offered'], $this->executePage($this->pathCreate(), $this->input(['price' => (string)$eMembershipPriceElsewhere['id'], 'method' => $eMethodCheck['id']])), 'un tarif qui n\'est pas proposé est refusé');
		$this->assertTrue(AlertUi::getError('MembershipRequest::priceName.offered') !== NULL, 'et le refus a son message');

		$this->assertEquals([\FailAction::class, 'MembershipRequest::method.accepted'], $this->executePage($this->pathCreate(), $this->input(['price' => (string)$eMembershipPriceReduced['id'], 'method' => $eMethodTransfer['id']])), 'un moyen que le bureau n\'accepte pas est refusé');
		$this->assertTrue(AlertUi::getError('MembershipRequest::method.accepted') !== NULL, 'et le refus a son message');

		$eMembershipRequest = $this->receive($eStructure, ['price' => (string)$eMembershipPriceReduced['id'], 'method' => $eMethodCash['id']]);

		$this->assertEquals('Tarif réduit', $eMembershipRequest['priceName'], 'la demande fige le nom du tarif choisi');
		$this->assertEquals(8.0, $eMembershipRequest['amount'], 'et son montant');
		$this->assertEquals($eMethodCash['id'], $eMembershipRequest['method']['id'], 'et le moyen choisi');

		$this->setPrices($eStructure, ['Tarif normal' => 18.0, 'Tarif réduit' => 10.0], [$eMethodCheck['id']], Configuration::DISTRIBUTION);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'le bureau accepte');

		$eMembership = MembershipLib::getById(MembershipRequestLib::getById($eMembershipRequest['id'])['membership']['id']);

		$this->assertEquals('Tarif réduit', $eMembership['priceName'], 'l\'adhésion reprend le tarif de la demande');
		$this->assertEquals(8.0, $eMembership['amount'], 'à son montant figé, pas à celui du jour');
		$this->assertEquals($eMethodCash['id'], $eMembership['method']['id'], 'et le moyen choisi');

	}

	/** Ce que la page Cotisation poste, complété par la méthode qui a besoin d'autre chose. */
	private function membershipInput(\structure\Structure $eStructure, array $input): array {

		return $input + [
			'amap' => $eStructure['id'],
			'name' => [0 => 'Cotisation'],
			'amount' => [0 => '15'],
			'membershipPer' => Configuration::MEMBER,
			'membershipRenewAt' => Configuration::ANNIVERSARY,
			'membershipRenewDate' => '',
			'membershipPaidOn' => Configuration::DISTRIBUTION,
			'membershipMethods' => [],
			'membershipCheckOrder' => '',
			'membershipIban' => '',
			'membershipTransferLabel' => '',
			'emailMembership' => '0',
			'emailMembershipDays' => '30'
		];

	}

	/**
	 * Les tarifs, les moyens et le moment du règlement, écrits par la page Cotisation : le décor passe
	 * par le chemin du produit, dont la forme est éprouvée plus haut.
	 */
	private function setPrices(\structure\Structure $eStructure, array $prices, array $methods, string $paidOn): void {

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdateMembership', $this->membershipInput($eStructure, [
			'name' => array_keys($prices),
			'amount' => array_map(fn(float $amount) => (string)$amount, array_values($prices)),
			'membershipMethods' => $methods,
			'membershipPaidOn' => $paidOn
		])), 'les réglages de la cotisation s\'enregistrent');

		$this->forgetSeed();

	}

	/** La page Cotisation, rendue comme sa vue la rend. */
	private function settings(\structure\Structure $eStructure): string {

		$this->forgetSeed();

		return $this->renderView('ferme/'.$eStructure['id'].'/configuration/cotisation', 'amap/configuration', '/ferme/{id}/configuration/cotisation');

	}

	/** Ce que la page du formulaire public prépare. */
	private function formData(): \stdClass {

		$action = $this->executePageAction('amap/'.$this->amap.'/adherer', [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Le formulaire public, rendu sur ce que sa page prépare. */
	private function form(): string {

		$data = $this->formData();

		return new MembershipRequestUi()->getForm($data->eStructure, $data->eConfiguration, $data->e);

	}

}
?>
