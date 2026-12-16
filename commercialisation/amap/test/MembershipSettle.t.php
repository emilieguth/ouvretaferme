<?php
namespace amap;

/**
 * Régler sa cotisation (G10-06), de la demande acceptée au pointage du bureau.
 *
 * Ce qui s'y prouve :
 *
 * 1. l'adhérent qui a annoncé le virement lit sur l'accueil de son AMAP l'IBAN et le libellé suivi
 *    de son nom, au montant de son tarif, et pas l'ordre du chèque ;
 * 2. celui qui a annoncé le chèque lit l'ordre, et pas l'IBAN ;
 * 3. la vente de la cotisation porte le moyen annoncé, encore à recevoir : le pointage du bureau
 *    part de ce moyen ;
 * 4. « Enregistrer une adhésion » propose les tarifs, fige celui que le bureau choisit, refuse un
 *    tarif qui n'est pas proposé, et l'adhérent ainsi enregistré lit son tarif et chaque moyen
 *    accepté ;
 * 5. l'adhérent sans adhésion lit les tarifs par leur nom, jamais une fourchette.
 *
 * Décor : `MembershipRequestFixtureTest`. Isolation : une transaction par méthode, annulée en
 * tearDown().
 *
 * Lancement : dev/test package=amap file=MembershipSettle
 */
class MembershipSettleTest extends MembershipRequestFixtureTest {

	const ORDER = 'zzTest AMAP des Tilleuls';
	const IBAN = 'FR7630006000011234567890189';
	const LABEL = 'COTISATION TILLEULS';

	public function setUp(): void {

		// ⚠️ `MethodLib` mémoïse les moyens par structure pour tout le processus, et un fichier joué
		// avant celui-ci a pu les lire dans une transaction annulée depuis.
		\payment\MethodLib::deleteCache($this->getStructure($this->amap));

		parent::setUp();

	}

	public function testTheTransferGivesTheIbanAndTheLabelWithTheName(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle();
		$eMethodTransfer = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::TRANSFER);

		$eMembership = $this->accept($eStructure, 'Ménage', $eMethodTransfer);
		$data = $this->home($eStructure, $eMembership['customer']);

		$this->assertEquals(25.0, $data->eMembershipDue['remaining'], 'l\'accueil ne dit pas le montant du tarif');
		$this->assertEquals('Ménage', $data->eMembershipDue['priceName'], 'ni le tarif');
		$this->assertEquals([$eMethodTransfer['id']], $data->eMembershipDue['cMethodSettle']->getIds(), 'l\'accueil explique un autre moyen que le virement annoncé');
		$this->assertEquals('FR76 3000 6000 0112 3456 7890 189', MembershipUi::getIban(self::IBAN), 'l\'IBAN ne se lit pas par groupes de quatre');
		$this->assertEquals(self::LABEL.' ZZTEST D3 Camille', MembershipUi::getTransferLabel(self::LABEL, $data->eMembershipDue['customer']), 'le libellé n\'est pas suivi du nom de l\'adhérent');

		$cPayment = $eMembership['sale']['cPayment'];

		$this->assertEquals(1, $cPayment->count(), 'la vente de la cotisation ne porte pas le moyen annoncé');
		$this->assertEquals($eMethodTransfer['id'], $cPayment->first()['method']['id'], 'le pointage ne part pas du virement annoncé');
		$this->assertEquals(\payment\Payment::NOT_PAID, $cPayment->first()['status'], 'le règlement annoncé passe pour reçu');
		$this->assertTrue($eMembership['due'], 'la cotisation annoncée n\'est plus due');

	}

	public function testTheCheckGivesItsOrder(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle();
		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);

		$eMembership = $this->accept($eStructure, 'Petit budget', $eMethodCheck);
		$data = $this->home($eStructure, $eMembership['customer']);

		$this->assertEquals(10.0, $data->eMembershipDue['remaining'], 'l\'accueil ne dit pas le montant du tarif');
		$this->assertEquals('Petit budget', $data->eMembershipDue['priceName'], 'ni le tarif');
		$this->assertEquals([$eMethodCheck['id']], $data->eMembershipDue['cMethodSettle']->getIds(), 'l\'accueil explique un autre moyen que le chèque annoncé');

		$this->assertEquals($eMethodCheck['id'], $eMembership['sale']['cPayment']->first()['method']['id'], 'le pointage ne part pas du chèque annoncé');

	}

	public function testTheOfficeChoosesAPrice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle();
		$eCustomer = $this->createCustomer($eStructure, 'Gisèle', 'zztest.gisele@example.org');

		$cMembershipPrice = MembershipPriceLib::getByAmap($eStructure);
		$eMembershipPriceSmall = $cMembershipPrice->find(fn(MembershipPrice $e) => $e['name'] === 'Petit budget')->first();

		$action = $this->executePageAction('amap/membership:create', ['amap' => $eStructure['id'], 'customer' => $eCustomer['id']], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		$panel = new MembershipUi()->create($data->e, $data->cMethod)->body;

		$this->assertEquals(2, substr_count($panel, 'name="price" type="radio"'), 'le panneau ne propose pas les deux tarifs');
		$this->assertEquals(1, preg_match('#<input[^>]*checked="checked"[^>]*name="price" type="radio" value="'.$cMembershipPrice->first()['id'].'"#', $panel), 'le premier tarif n\'est pas coché');
		$this->assertTrue(str_contains($panel, 'data-wrapper="priceName"'), 'le refus du tarif ne trouve pas son champ et tombe dans le bandeau');

		$input = [
			'amap' => $eStructure['id'],
			'customer' => $eCustomer['id'],
			'amount' => '10',
			'startAt' => \Clock::date(),
			'endAt' => date('Y-m-d', strtotime(\Clock::date().' + 1 year - 1 day')),
			'method' => ''
		];

		$this->assertEquals([\FailAction::class, 'Membership::priceName.offered'], $this->executePage('amap/membership:doCreate', ['price' => (string)($eMembershipPriceSmall['id'] + 100000)] + $input), 'un tarif qui n\'est pas proposé est accepté');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membership:doCreate', ['price' => (string)$eMembershipPriceSmall['id']] + $input), 'l\'adhésion au tarif choisi est refusée');

		$eMembership = $this->getMembership($eStructure, $eCustomer);

		$this->assertEquals('Petit budget', $eMembership['priceName'], 'l\'adhésion ne fige pas le tarif choisi par le bureau');
		$this->assertEquals(10.0, $eMembership['amount'], 'ni son montant');

		$data = $this->home($eStructure, $eCustomer);

		$this->assertEquals('Petit budget', $data->eMembershipDue['priceName'], 'l\'adhérente ne lit pas son tarif');
		$this->assertEquals(10.0, $data->eMembershipDue['remaining'], 'ni son montant');
		$this->assertEquals(
			[\payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK)['id'], \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::TRANSFER)['id']],
			$data->eMembershipDue['cMethodSettle']->getIds(),
			'sans moyen annoncé, l\'accueil n\'explique pas le chèque et le virement'
		);

	}

	/**
	 * Une AMAP qui retire ses tarifs peut vider l'IBAN en gardant le virement. L'adhérent qui l'avait
	 * annoncé lit alors les autres moyens, comme le rappel les donne.
	 */
	public function testATransferWithoutIbanIsNotExplained(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle();
		$eMethodTransfer = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::TRANSFER);

		$eMembership = $this->accept($eStructure, 'Ménage', $eMethodTransfer);

		$eStructure = $this->settle([], NULL);
		$data = $this->home($eStructure, $eMembership['customer']);

		$this->assertTrue($data->eMembershipDue->notEmpty(), 'la cotisation due disparaît de l\'accueil');
		$this->assertEquals([\payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK)['id']], $data->eMembershipDue['cMethodSettle']->getIds(), 'l\'accueil explique un virement sans IBAN, ou plus le chèque que l\'AMAP accepte encore');
		$this->assertFalse(RemindLib::isMembershipTransfer(ConfigurationLib::readByStructure($eStructure), $eMembership), 'le rappel et l\'accueil divergent');

	}

	public function testASinglePriceIsNotAChoice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle(['Ménage' => 25.0]);
		$eCustomer = $this->createCustomer($eStructure, 'Omar', 'zztest.omar@example.org');

		$action = $this->executePageAction('amap/membership:create', ['amap' => $eStructure['id'], 'customer' => $eCustomer['id']], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		$panel = new MembershipUi()->create($data->e, $data->cMethod)->body;

		$this->assertFalse(str_contains($panel, 'name="price" type="radio"'), 'un seul tarif se propose en choix');
		$this->assertEquals(1, preg_match('#<input(?=[^>]*type="hidden")(?=[^>]*name="price")(?=[^>]*value="'.MembershipPriceLib::getByAmap($eStructure)->first()['id'].'")#', $panel), 'le tarif unique ne se poste pas');

	}

	public function testTheMissingMembershipNamesThePrices(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->settle();

		$phrase = SubscriptionUi::getMembershipPayment(ConfigurationLib::readByStructure($eStructure));

		$this->assertTrue(str_contains($phrase, 'Ménage') and str_contains($phrase, 'Petit budget'), 'la phrase ne nomme pas les tarifs : '.$phrase);
		$this->assertTrue(str_contains($phrase, \util\TextUi::money(25.0)) and str_contains($phrase, \util\TextUi::money(10.0)), 'ni leur montant');

	}

	/**
	 * L'AMAP du décor réglée comme la 7314 du glaçon : deux tarifs, le chèque et le virement, par la
	 * page Cotisation du bureau. Sans tarif, l'IBAN n'est plus exigé et peut se vider.
	 */
	private function settle(array $prices = ['Ménage' => 25.0, 'Petit budget' => 10.0], ?string $iban = self::IBAN): \structure\Structure {

		$eStructure = $this->getStructure($this->amap);

		// La vente de la cotisation ne se crée que pour une structure légale, ce que le décor commun
		// d'AMAP ne pose pas. Écrit en direct : `build()` vérifierait le formulaire de l'identité légale,
		// que ce test n'éprouve pas, et la transaction de la méthode défait l'écriture.
		\structure\Structure::model()->update($eStructure, ['isLegal' => TRUE]);

		$this->configure($eStructure, features: ['membership', 'form'], fields: []);

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		if($eConfiguration['membershipProduct']->empty()) {

			$eConfiguration['membershipProduct'] = ConfigurationLib::createMembershipProduct($eStructure, $eStructure->conf(\selling\Configuration::class)['defaultVat']);

			// Le produit de cotisation n'est posé qu'à la création de l'AMAP (`createForStructure()`),
			// que le décor commun a précédée. Écrit en direct : aucun formulaire ne poste ce produit,
			// `build()` n'a rien à vérifier qui s'applique, et la transaction de la méthode défait l'écriture.
			Configuration::model()
				->select(['membershipProduct'])
				->update($eConfiguration);

		}

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);
		$eMethodTransfer = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::TRANSFER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdateMembership', [
			'amap' => $eStructure['id'],
			'name' => array_keys($prices),
			'amount' => array_map(fn(float $amount) => (string)$amount, array_values($prices)),
			'membershipPer' => Configuration::HOUSEHOLD,
			'membershipRenewAt' => Configuration::ANNIVERSARY,
			'membershipRenewDate' => '',
			'membershipPaidOn' => Configuration::ACCEPTED,
			'membershipMethods' => [(string)$eMethodCheck['id'], (string)$eMethodTransfer['id']],
			'membershipCheckOrder' => self::ORDER,
			'membershipIban' => $iban ?? '',
			'membershipTransferLabel' => self::LABEL,
			'emailMembership' => '0',
			'emailMembershipDays' => '30'
		]), 'les réglages de la cotisation s\'enregistrent');

		$this->cMembershipPrice = MembershipPriceLib::getByAmap($eStructure);

		$this->forgetSeed();

		return $this->getStructure($this->amap);

	}

	/** Une demande au tarif et au moyen choisis, acceptée par le bureau, et l'adhésion qui en naît. */
	private function accept(\structure\Structure $eStructure, string $priceName, \payment\Method $eMethod): Membership {

		$eMembershipPrice = $this->cMembershipPrice->find(fn(MembershipPrice $e) => $e['name'] === $priceName)->first();

		$eMembershipRequest = $this->receive($eStructure, ['price' => (string)$eMembershipPrice['id'], 'method' => $eMethod['id']]);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/membershipRequest:doAccept', ['id' => $eMembershipRequest['id']]), 'le bureau accepte');

		$eCustomer = MembershipRequestLib::getById($eMembershipRequest['id'])['customer'];

		return $this->getMembership($eStructure, \selling\CustomerLib::getById($eCustomer['id']));

	}

	/** L'adhésion telle que la fiche de l'adhérent la lit, avec les règlements de sa vente. */
	private function getMembership(\structure\Structure $eStructure, \selling\Customer $eCustomer): Membership {

		$eMembership = MembershipLib::getByCustomer($eCustomer)->first() ?? new Membership();

		return $eMembership;

	}

	/** L'onglet Adhésion de Mon espace, préparé par sa route pour l'adhérent relié au compte salarié du décor. */
	private function home(\structure\Structure $eStructure, \selling\Customer $eCustomer): \stdClass {

		// La fiche entière : celle de l'adhésion ne porte que les colonnes de l'écran du bureau, et
		// `CustomerLib::update()` en lit d'autres.
		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);

		$eCustomer['user'] = $this->getUser($this->userEmployee);
		\selling\CustomerLib::update($eCustomer, ['user']);

		\user\ConnectionLib::setOnline($this->getUser($this->userEmployee));

		$this->forgetSeed();

		// Les moyens de règlement se lisent dans l'onglet Adhésion, qui les propose ; le tableau de bord n'y lit que le
		// reste à régler.
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction(ltrim(HomeUi::urlSpace($eStructure, 'membership'), '/'), [], 'GET'));

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		return $data;

	}

}
?>
