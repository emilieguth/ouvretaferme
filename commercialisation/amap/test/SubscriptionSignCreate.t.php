<?php
namespace amap;

/**
 * « Inscrire et signer » : celui qui inscrit un adhérent signe pour lui dans le même envoi, son
 * contrat signé sur papier en main (`subscription:doSignCreate`).
 *
 * Ce qui s'y prouve :
 * 1. la souscription naît signée et prend sa place : un contrat complet refuse la suivante sous le
 *    champ de l'adhérent, comme le brouillon, et un adhérent refusé garde son refus quand un second
 *    est posté à côté de lui ;
 * 2. les deux cases de l'engagement se demandent quand leur texte existe, et elles seules ;
 * 3. aucune adhésion ne se renouvelle en signant pour un autre : l'adhérent dont l'adhésion ne couvre
 *    pas le contrat est refusé, même quand un drapeau posté le demanderait ;
 * 4. la route s'ouvre au producteur, au bureau et au référent que ce producteur a désigné, des deux
 *    côtés, et reste fermée à un adhérent et au référent d'un autre producteur.
 *
 * Décor : `SubscriptionFixtureTest`.
 *
 * Lancement : dev/test package=amap file=SubscriptionSignCreate
 */
class SubscriptionSignCreateTest extends SubscriptionFixtureTest {

	public function testTheSubscriptionIsBornSignedAndTakesItsPlace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['places' => 1]);

		$eCustomer = $this->customer($eStructureAmap, 'Nathan');

		$this->connect($this->userProducer);

		$this->setClock('2026-11-24 10:00:00');

		$action = $this->executePageAction('amap/subscription:doSignCreate', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent() + ['origin' => 'contract']);

		$this->assertEquals(\RedirectAction::class, ($action === NULL) ? 'aucune action' : $action::class, 'le producteur n\'inscrit pas l\'adhérent en signant pour lui');

		// Une fiche d'une autre structure, refusée, et un second adhérent posté à côté : le refus reste
		// celui du premier, sans que l'étape du second le compare à une fiche que `build()` n'a pas posée.
		$this->assertEquals(
			[\FailAction::class, 'Subscription::customer.owned'],
			$this->executePage('amap/subscription:doSignCreate', ['customer' => $this->customer($this->getStructure($this->structureSecond), 'Hugo')['id'], 'customerSecond' => $this->customer($eStructureAmap, 'Hélène')['id']] + $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent() + ['origin' => 'contract']),
			'un second adhérent posté à côté d\'un premier refusé fait tomber l\'envoi au lieu du refus'
		);

		$eSubscription = Subscription::model()
			->select(['id', 'status', 'signedAt'])
			->whereContract($eContract)
			->whereCustomer($eCustomer)
			->get();

		$this->assertEquals([Subscription::SIGNED, '2026-11-24 10:00:00'], [$eSubscription['status'], $eSubscription['signedAt']], 'la souscription ne naît pas signée à l\'instant de l\'envoi');

		$this->assertTrue(str_contains(new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), urlencode('amap\Subscription::signCreated')), 'le retour ne dit pas que l\'adhérent est inscrit et signé');

		$action = $this->executePageAction('amap/subscription:doSignCreate', $this->post($eContract, $this->customer($eStructureAmap, 'Paule'), $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent() + ['origin' => 'contract']);

		$this->assertEquals(\FailAction::class, ($action === NULL) ? 'aucune action' : $action::class, 'la souscription signée n\'a pas pris la seule place du contrat');

		$this->assertEquals(
			[['Subscription::contract.full', AlertUi::getError('Subscription::contract.full'), 'customer']],
			new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->format(),
			'le refus d\'un contrat complet ne se rattache pas au champ de l\'adhérent'
		);

	}

	public function testTheEngagementBoxesAreAskedWhenTheirTextExists(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Sans charte : seule la case des conditions se juge ici. Écrite sans le Lib ni `build()`, qui
		// jugeraient le formulaire de la charte : le décor veut seulement qu'elle n'existe pas.
		Configuration::model()
			->whereAmap($eStructureAmap)
			->update(['charter' => NULL, 'charterFile' => NULL]);

		$this->tune($eContract, ['conditions' => '<main><p>Paniers retirés avant 19h30</p></main>']);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::acceptConditions.check'],
			$this->executePage('amap/subscription:doSignCreate', $this->post($eContract, $this->customer($eStructureAmap, 'Inès'), $eProduct, $ePoint, $cDistribution->getIds()) + ['origin' => 'contract']),
			'« Inscrire et signer » passe sans que l\'adhérent ait accepté les conditions du contrat'
		);

		$eCustomer = $this->customer($eStructureAmap, 'Odile');

		$this->assertEquals(
			\RedirectAction::class,
			$this->executePage('amap/subscription:doSignCreate', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + ['acceptConditions' => '1', 'origin' => 'contract'])[0],
			'« Inscrire et signer » refuse des conditions acceptées'
		);

		$this->assertTrue((bool)Subscription::model()->select('acceptConditions')->whereContract($eContract)->whereCustomer($eCustomer)->get()['acceptConditions'], 'la souscription n\'écrit pas l\'acceptation des conditions');

		$this->connect(self::USER);
		$this->tune($eContract, ['conditions' => NULL]);
		$this->connect($this->userProducer);

		$eCustomerWithout = $this->customer($eStructureAmap, 'Lison');

		$this->assertEquals(
			\RedirectAction::class,
			$this->executePage('amap/subscription:doSignCreate', $this->post($eContract, $eCustomerWithout, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent() + ['origin' => 'contract'])[0],
			'« Inscrire et signer » demande des conditions que le contrat ne porte pas'
		);

		$this->assertFalse((bool)Subscription::model()->select('acceptConditions')->whereContract($eContract)->whereCustomer($eCustomerWithout)->get()['acceptConditions'], 'la souscription affirme l\'acceptation de conditions que le contrat ne porte pas');

	}

	public function testNoMembershipIsRenewedBySigningForSomeoneElse(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['membership'];
		// Sans `build()` : il ne vérifierait que la bascule d'une fonctionnalité à la fois, et le décor
		// veut exactement cette liste.
		ConfigurationLib::update($eConfiguration, ['features']);

		$this->setMembershipPrice($eStructureAmap, 25.0);

		$eCustomer = $this->customer($eStructureAmap, 'Gaëlle');

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\FailAction::class, 'Subscription::customer.membership'],
			$this->executePage('amap/subscription:doSignCreate', $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent() + ['origin' => 'contract', 'membershipRenewable' => '1']),
			'celui qui inscrit signe pour un adhérent dont l\'adhésion ne couvre pas le contrat'
		);

		$this->assertFalse(Subscription::model()->whereContract($eContract)->whereCustomer($eCustomer)->exists(), 'un refus laisse une souscription');
		$this->assertFalse(Membership::model()->whereCustomer($eCustomer)->exists(), 'signer pour un autre lui fait une adhésion');

	}

	public function testTheRouteOpensToTheOneWhoEnrollsAndToHimOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$input = fn(string $firstName, string $origin) => $this->post($eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution->getIds()) + $this->consent() + ['origin' => $origin];

		$this->connect(self::USER);

		$this->assertEquals(\RedirectAction::class, $this->executePage('amap/subscription:doSignCreate', $input('Anatole', 'collective'))[0], 'le bureau n\'inscrit pas en signant pour l\'adhérent');

		// Adhérent sans rôle de référent : il souscrit pour lui-même, et ne signe pour personne.
		$this->connect($this->userEmployee);

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscription:doSignCreate', $input('Aurore', 'collective'))[0], 'un adhérent signe pour un autre');

		$this->designate($this->link($this->structureSecond));

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('amap/subscription:doSignCreate', $input('Bastien', 'collective'))[0], 'le référent d\'un autre producteur signe pour un adhérent de ce contrat');

		$this->designate($eContract['producer']);

		$this->assertEquals(\RedirectAction::class, $this->executePage('amap/subscription:doSignCreate', $input('Céleste', 'collective'))[0], 'le référent désigné par ce producteur n\'inscrit pas en signant');

	}

	private function designate(Producer $eProducer): void {

		$eUser = $this->getUser($this->userEmployee);

		// Un seul rattachement à la fois : celui de la méthode, et aucun qu'une autre aurait laissé.
		foreach(Referent::model()->select(Referent::getSelection())->whereUser($eUser)->getCollection() as $eReferent) {
			ReferentLib::delete($eReferent);
		}

		ReferentLib::create(new Referent([
			'producer' => $eProducer,
			'user' => $eUser
		]));

		$this->connect($this->userEmployee);

	}

}
