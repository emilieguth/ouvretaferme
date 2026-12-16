<?php
namespace amap;

/**
 * Ce que lit l'adhérent que le bureau a retiré, quand il ouvre encore une adresse de l'espace AMAP
 * (glaçon AMAP n° 2, G10-08).
 *
 * Ce qui s'y prouve :
 * 1. l'accueil de l'AMAP lui dit qu'il n'en fait plus partie, avec la souscription qui court encore
 *    et l'annulation demandée au producteur, puis sa cotisation et ce qu'il en reste à régler ;
 * 2. la page de sa souscription et « Mes contrats » le ramènent à cet accueil, au lieu d'une page
 *    introuvable, comme l'onglet Distributions, qui n'a rien à lui montrer ;
 * 3. le lendemain, une souscription résiliée qui garde des dates et la cotisation de l'adhésion que
 *    le retrait a terminée y restent ;
 * 4. une fiche absorbée par une fusion ne lit pas cet accueil, et qui n'a jamais adhéré non plus.
 *
 * Décor : `SubscriptionFixtureTest`, une souscription signée au nom d'un adhérent relié au compte
 * salarié du décor, une cotisation de 10 € née sans règlement. Le retrait se joue au nom du
 * propriétaire de l'AMAP, par le geste du bureau, sans prévenir l'adhérent.
 *
 * Lancement : dev/test package=amap file=HomeRetired
 */
class HomeRetiredTest extends SubscriptionFixtureTest {

	public function testTheRetiredMemberReadsWhatHeStillOwes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , $eSubscription] = $this->retiredScene();

		$this->connect($this->userEmployee);

		$action = $this->executePageAction('amap/'.$eStructureAmap['id'], [], 'GET');

		$this->assertEquals(\AmapAction::class, $action === NULL ? NULL : get_class($action), 'l\'accueil de l\'AMAP ne s\'ouvre pas au retiré');

		$data = $this->viewData('amap/'.$eStructureAmap['id']);

		$this->assertTrue($data->retired, 'l\'accueil ne dit pas au retiré qu\'il ne fait plus partie de l\'AMAP');
		$this->assertEquals([$eSubscription['id']], $data->cSubscriptionRunning->getIds(), 'l\'accueil ne porte pas la souscription qui court encore');
		$this->assertTrue($data->cSubscriptionRunning[$eSubscription['id']]['eSubscriptionRequestCancelWaiting']->notEmpty(), 'l\'accueil ne dit pas l\'annulation demandée au producteur');
		$this->assertEquals(10.0, $data->eMembershipDue['remaining'], 'l\'accueil ne dit pas ce qu\'il reste à régler de la cotisation');

		$html = $this->renderView('amap/'.$eStructureAmap['id'], 'amap/home', '/amap/{id@int}');

		$this->assertFalse(str_contains($html, SubscriptionUi::urlSubscription($eStructureAmap, $eSubscription)), 'la carte mène à une page que le retiré n\'ouvre plus');

		foreach([
			'amap/'.$eStructureAmap['id'].'/souscriptions/'.$eSubscription['id'],
			'amap/'.$eStructureAmap['id'].'/contrats'
		] as $path) {

			$action = $this->executePageAction($path, [], 'GET');

			$this->assertEquals(
				[\RedirectAction::class, HomeUi::url($eStructureAmap)],
				[$action === NULL ? NULL : get_class($action), $action instanceof \RedirectAction ? new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action) : NULL],
				$path.' ne ramène pas le retiré à l\'accueil de l\'AMAP'
			);

		}

		$this->assertEquals(HomeUi::url($eStructureAmap), $this->redirection('amap/'.$eStructureAmap['id'].'/distribution', [], 'GET'), 'l\'onglet Distributions s\'ouvre au retiré');

	}

	public function testTheRetiredMemberStillReadsWhatTheDayAfterLeaves(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , $eSubscription] = $this->retiredScene();

		$eSubscriptionCanceled = SubscriptionLib::getById($eSubscription['id']);
		$eSubscriptionCanceled['status'] = Subscription::CANCELED;
		$eSubscriptionCanceled['canceledAt'] = \Clock::datetime();

		// Sans `build()` ni l'accord du producteur : le décor veut une résiliée qui garde ses dates,
		// celles qu'une distribution déjà fermée laisse à l'adhérent, pas ce que l'accord retire autour.
		SubscriptionLib::update($eSubscriptionCanceled, ['status', 'canceledAt']);

		$this->setClock($this->day(1).' 10:00:00');

		MembershipLib::expire();

		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructureAmap['id']);

		$this->assertEquals([$eSubscription['id']], $data->cSubscriptionRunning->getIds(), 'l\'accueil cache au retiré une souscription résiliée qui garde des dates');
		$this->assertEquals(10.0, $data->eMembershipDue['remaining'], 'l\'accueil ne dit plus la cotisation due d\'une adhésion terminée par le retrait');

	}

	public function testOnlyTheRetiredMemberReadsIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , , $eCustomer] = $this->retiredScene();

		$this->connect($this->userProducer);

		$this->assertEquals(\RedirectAction::class, get_class($this->executePageAction('amap/'.$eStructureAmap['id'], [], 'GET')), 'qui n\'a jamais adhéré lit l\'accueil d\'un retiré, au lieu d\'être renvoyé à l\'entrée');

		$this->connect(self::USER);

		$eCustomerOther = $this->customer($eStructureAmap, 'Absorbante');

		$eCustomer['mergedTo'] = $eCustomerOther;
		\selling\CustomerLib::update($eCustomer, ['mergedTo']);

		$this->connect($this->userEmployee);

		$this->assertEquals([\NotExpectedAction::class, 'acceptAmapHome'], $this->executePage('amap/'.$eStructureAmap['id'], [], 'GET'), 'une fiche absorbée par une fusion lit l\'accueil d\'un retiré');

	}

	/**
	 * L'adhérent souscrit, cotise sans régler, puis le bureau le retire en demandant l'annulation de
	 * sa souscription au producteur.
	 */
	private function retiredScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 6);

		$eCustomer = $this->customer($eStructureAmap, 'Théo', $this->getUser($this->userEmployee), 'zztheo-retire@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		// Sans `build()` : le décor veut une cotisation due telle quelle, que le formulaire du bureau
		// poserait par `build()` sans que ce soit ce que le test éprouve.
		$eMembership = MembershipLib::getNew($eStructureAmap, $eCustomer);
		$eMembership['amount'] = 10.0;
		$eMembership['startAt'] = $this->day(-10);
		$eMembership['endAt'] = $this->day(300);
		MembershipLib::create($eMembership);

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0, 'leave' => [$eSubscription['id'] => CustomerLib::LEAVE_CANCEL]]);

		$this->assertEquals(\ReloadAction::class, $action === NULL ? NULL : get_class($action), 'témoin : le bureau ne retire pas l\'adhérent');

		return [$eStructureAmap, ContractLib::getById($eContract['id']), $eSubscription, \selling\CustomerLib::getById($eCustomer['id'])];

	}

}
?>
