<?php
namespace amap;

/**
 * Les bascules de la tuile Mes e-mails (chantier mon-espace-onglets, L4) : l'adhérent arrête ou reprend lui-même,
 * depuis son espace, les e-mails qu'il règle aujourd'hui par le pied de chacun.
 *
 * Ce qui s'y prouve :
 * 1. l'e-mail de la distribution s'arrête et reprend pour la fiche (`RemindStop`), le rappel de ce qui reste à régler
 *    pour la souscription (`Subscription.remindPayment`), les messages du bureau sur le contact de l'adresse de la
 *    fiche, refus compris quand ce contact n'existait pas encore ; chaque réponse rend la tuile, sur la donnée relue ;
 * 2. la souscription postée se refuse quand elle est celle d'un autre adhérent, d'une autre AMAP, ou un brouillon,
 *    et rien ne s'écrit ;
 * 3. le retiré n'écrit rien par cette porte, et un compte sans fiche dans l'AMAP postée non plus.
 *
 * Décor : `SubscriptionFixtureTest`, une souscription signée au nom d'une adhérente reliée au compte salarié du décor.
 *
 * Lancement : dev/test package=amap file=SpaceEmails
 */
class SpaceEmailsTest extends SubscriptionFixtureTest {

	const EMAIL = 'zzines-emails@example.org';

	public function testTheThreeSwitchesWriteAndAnswerTheTile(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eCustomer, $eSubscription] = $this->memberScene();

		$this->connect($this->userEmployee);

		// L'e-mail de la distribution, réglé pour la fiche.
		$data = $this->toggle('doUpdateRemindDistribution', $eStructureAmap, ['remind' => 0]);

		$this->assertTrue(RemindStopLib::getByCustomer($eCustomer)->notEmpty(), 'l\'e-mail de la distribution ne s\'arrête pas');
		$this->assertTrue($data->stopped, 'la tuile rendue dit encore l\'e-mail de la distribution reçu');

		// La réponse remplace le nœud qu'elle rend, et chaque ligne poste vers sa bascule.
		$tile = new RemindUi()->getSpace($data->eStructure, $data->eConfiguration, $data->stopped, $data->cSubscriptionRemind, $data->optIn);

		$this->assertTrue(str_contains($tile, 'id="'.RemindUi::getSpaceId().'"'), 'la tuile n\'a pas le nœud que la réponse remplace');

		foreach(['doUpdateRemindDistribution', 'doUpdateRemindPayment', 'doUpdateOptIn'] as $route) {
			$this->assertTrue(str_contains($tile, 'data-ajax="/amap/home:'.$route.'"'), $route.' : aucune ligne de la tuile n\'y poste');
		}

		$data = $this->toggle('doUpdateRemindDistribution', $eStructureAmap, ['remind' => 1]);

		$this->assertTrue(RemindStopLib::getByCustomer($eCustomer)->empty(), 'l\'e-mail de la distribution ne reprend pas');
		$this->assertFalse($data->stopped, 'la tuile rendue dit encore l\'e-mail de la distribution arrêté');

		// Ce qui reste à régler, réglé par souscription.
		$data = $this->toggle('doUpdateRemindPayment', $eStructureAmap, ['subscription' => $eSubscription['id'], 'remind' => 0]);

		$this->assertFalse($this->remindPayment($eSubscription), 'le rappel de ce qui reste à régler ne s\'éteint pas');
		$this->assertTrue($data->cSubscriptionRemind->offsetExists($eSubscription['id']), 'la tuile rendue ne porte pas la souscription');
		$this->assertFalse($data->cSubscriptionRemind[$eSubscription['id']]['remindPayment'], 'la tuile rendue dit encore le rappel allumé');

		$this->toggle('doUpdateRemindPayment', $eStructureAmap, ['subscription' => $eSubscription['id'], 'remind' => 1]);

		$this->assertTrue($this->remindPayment($eSubscription), 'le rappel de ce qui reste à régler ne se rallume pas');

		// Les messages du bureau. La fiche crée le contact de son adresse, sans réponse : le bureau peut l'avoir retiré
		// depuis sa liste de contacts (`mail/contact:doDelete`), et le refus doit s'écrire quand même.
		$eContact = \mail\ContactLib::get($eStructureAmap, self::EMAIL);

		$this->assertEquals([TRUE, NULL], [$eContact->notEmpty(), $eContact['optIn'] ?? NULL], 'témoin : la fiche n\'a pas de contact sans réponse');

		\mail\ContactLib::delete($eContact);

		$data = $this->toggle('doUpdateOptIn', $eStructureAmap, ['optIn' => 0]);

		$this->assertEquals(FALSE, \mail\ContactLib::get($eStructureAmap, self::EMAIL)['optIn'], 'le refus des messages du bureau ne s\'écrit pas sur une adresse sans contact');
		$this->assertEquals(FALSE, $data->optIn, 'la tuile rendue dit encore les messages du bureau reçus');

		$data = $this->toggle('doUpdateOptIn', $eStructureAmap, ['optIn' => 1]);

		$this->assertEquals(TRUE, \mail\ContactLib::get($eStructureAmap, self::EMAIL)['optIn'], 'l\'accord des messages du bureau ne s\'écrit pas');
		$this->assertEquals(TRUE, $data->optIn, 'la tuile rendue dit encore les messages du bureau refusés');

	}

	/**
	 * Le second adhérent d'un partage règle depuis son espace le rappel de la souscription qu'il partage, pour les
	 * deux foyers comme le lien de pied, et les autres e-mails pour sa propre fiche.
	 */
	public function testTheSecondMemberOfAShareSwitchesToo(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 6);

		$this->features($eStructureAmap);

		// Léa tient la souscription, Inès, reliée au compte salarié, la partage.
		$eCustomerHolder = $this->customer($eStructureAmap, 'Léa');
		$eCustomer = $this->customer($eStructureAmap, 'Inès', $this->getUser($this->userEmployee), self::EMAIL);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomerHolder, $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomer['id'], 'secondPickup' => Subscription::ALTERNATE]), 'témoin : le producteur ne désigne pas Inès comme second adhérent');

		$this->connect($this->userEmployee);

		$data = $this->toggle('doUpdateRemindPayment', $eStructureAmap, ['subscription' => $eSubscription['id'], 'remind' => 0]);

		$this->assertFalse($this->remindPayment($eSubscription), 'le second adhérent n\'éteint pas le rappel de la souscription partagée');
		$this->assertTrue($data->cSubscriptionRemind->offsetExists($eSubscription['id']), 'la tuile du second adhérent ne porte pas la souscription partagée');

		$this->toggle('doUpdateRemindPayment', $eStructureAmap, ['subscription' => $eSubscription['id'], 'remind' => 1]);

		$this->assertTrue($this->remindPayment($eSubscription), 'le second adhérent ne rallume pas le rappel de la souscription partagée');

		$this->toggle('doUpdateRemindDistribution', $eStructureAmap, ['remind' => 0]);

		$this->assertEquals([TRUE, TRUE], [RemindStopLib::getByCustomer(\selling\CustomerLib::getById($eCustomer['id']))->notEmpty(), RemindStopLib::getByCustomer($eCustomerHolder)->empty()], 'l\'e-mail de la distribution ne s\'arrête pas pour la seule fiche du second adhérent');

		$this->toggle('doUpdateOptIn', $eStructureAmap, ['optIn' => 0]);

		$this->assertEquals(FALSE, \mail\ContactLib::get($eStructureAmap, self::EMAIL)['optIn'], 'le second adhérent ne refuse pas les messages du bureau sur son adresse');

	}

	public function testASubscriptionOutsideTheHouseholdIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , $eSubscription, $eContract, $eProduct, $ePoint, $cDistribution] = $this->memberScene();

		// Une autre adhérente de la même AMAP, sur le même contrat.
		$eCustomerOther = $this->customer($eStructureAmap, 'Léa');
		$eSubscriptionOther = $this->engage($eStructureAmap, $eContract, $eCustomerOther, $eProduct, $ePoint, $cDistribution);

		// Un brouillon de l'adhérente, sur un second contrat.
		$eCustomer = \selling\CustomerLib::getById($eSubscription['customer']['id']);
		$eContractOther = $this->contractOther($eStructureAmap, $eContract, $cDistribution, $eProduct);
		$eSubscriptionDraft = $this->subscribe($eStructureAmap, $eContractOther, $this->post($eContractOther, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertEquals(Subscription::DRAFT, Subscription::model()->select('status')->whereId($eSubscriptionDraft)->get()['status'], 'témoin : la souscription du second contrat n\'est pas un brouillon');

		$this->connect($this->userEmployee);

		foreach([
			'la souscription d\'une autre adhérente' => $eSubscriptionOther,
			'un brouillon' => $eSubscriptionDraft,
		] as $case => $eSubscriptionPosted) {

			$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/home:doUpdateRemindPayment', ['id' => $eStructureAmap['id'], 'subscription' => $eSubscriptionPosted['id'], 'remind' => 0])[0], $case.' : la bascule passe');
			$this->assertTrue($this->remindPayment($eSubscriptionPosted), $case.' : le rappel s\'éteint quand même');

		}

		// Une autre AMAP : la souscription de l'adhérente lue sous une autre structure.
		$this->assertTrue(RemindLib::getForCustomer($eStructureAmap, $eCustomer, $eSubscription['id'])->notEmpty(), 'témoin : la souscription de l\'adhérente ne se lit pas sous son AMAP');
		$this->assertTrue(RemindLib::getForCustomer($this->getStructure($this->structureFirst), $eCustomer, $eSubscription['id'])->empty(), 'la souscription se lit sous une autre structure que son AMAP');

		// Un compte sans fiche dans l'AMAP postée s'arrête à la porte de l'espace.
		$this->connect($this->userProducer);

		$action = $this->executePageAction('amap/home:doUpdateRemindPayment', ['id' => $eStructureAmap['id'], 'subscription' => $eSubscription['id'], 'remind' => 0]);

		$this->assertTrue($action instanceof \ViewAction === FALSE, 'un compte sans fiche dans l\'AMAP règle le rappel d\'une adhérente');
		$this->assertTrue($this->remindPayment($eSubscription), 'un compte sans fiche dans l\'AMAP éteint le rappel d\'une adhérente');

	}

	public function testTheRetiredMemberWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eCustomer, $eSubscription] = $this->memberScene();

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0, 'leave' => [$eSubscription['id'] => CustomerLib::LEAVE_CANCEL]]);

		$this->assertEquals(\ReloadAction::class, $action === NULL ? NULL : get_class($action), 'témoin : le bureau ne retire pas l\'adhérente');

		$this->connect($this->userEmployee);

		foreach([
			'doUpdateRemindDistribution' => ['remind' => 0],
			'doUpdateRemindPayment' => ['subscription' => $eSubscription['id'], 'remind' => 0],
			'doUpdateOptIn' => ['optIn' => 0],
		] as $route => $input) {

			$action = $this->executePageAction('amap/home:'.$route, ['id' => $eStructureAmap['id']] + $input);

			$this->assertTrue($action instanceof \ViewAction === FALSE, $route.' : le retiré passe la porte');

		}

		$this->assertTrue(RemindStopLib::getByCustomer($eCustomer)->empty(), 'le retiré arrête l\'e-mail de la distribution');
		$this->assertTrue($this->remindPayment($eSubscription), 'le retiré éteint le rappel de ce qui reste à régler');
		$this->assertEquals(NULL, \mail\ContactLib::get($eStructureAmap, self::EMAIL)['optIn'], 'le retiré écrit le contact de son adresse');

	}

	/** Une adhérente reliée au compte salarié du décor, avec une adresse, qui tient une souscription signée. */
	private function memberScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 6);

		$this->features($eStructureAmap);

		$eCustomer = $this->customer($eStructureAmap, 'Inès', $this->getUser($this->userEmployee), self::EMAIL);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		return [$eStructureAmap, \selling\CustomerLib::getById($eCustomer['id']), $eSubscription, $eContract, $eProduct, $ePoint, $cDistribution];

	}

	/** Les rappels allumés, chacun avec son délai : la tuile n'a de ligne que pour un e-mail qui part. */
	private function features(\structure\Structure $eStructureAmap): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);

		$eConfiguration['features'] = array_values(array_unique([...$eConfiguration['features'], 'remind']));
		$eConfiguration['remindDistributionDays'] = 2;
		$eConfiguration['remindPaymentDays'] = 2;

		ConfigurationLib::update($eConfiguration, ['features', 'remindDistributionDays', 'remindPaymentDays']);

		$this->forgetSeed();

	}

	/** La bascule jouée par l'adhérente, qui doit rendre la tuile, et ce que la page a préparé pour elle. */
	private function toggle(string $route, \structure\Structure $eStructureAmap, array $input): \stdClass {

		$action = $this->executePageAction('amap/home:'.$route, ['id' => $eStructureAmap['id']] + $input);

		$this->assertEquals([\ViewAction::class, ':emails'], [$action === NULL ? NULL : get_class($action), $action instanceof \ViewAction ? new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action) : NULL], $route.' : la bascule ne rend pas la tuile');

		return $action instanceof \ViewAction ? new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action) : new \stdClass();

	}

	private function remindPayment(Subscription $eSubscription): bool {
		return Subscription::model()->select('remindPayment')->whereId($eSubscription)->get()['remindPayment'];
	}

}
?>
