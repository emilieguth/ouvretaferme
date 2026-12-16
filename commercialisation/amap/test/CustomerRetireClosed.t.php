<?php
namespace amap;

/**
 * Où mène la sortie d'un adhérent de l'AMAP quand l'adresse qui l'a ouverte se ferme : la page
 * entière et l'adhérent déjà sorti.
 *
 * Ce qui s'y prouve :
 * 1. la page entière poste l'origine de l'écran qui a ouvert la sortie, la liste des adhérents ou sa
 *    fiche, et `doRetire` y mène avec le succès, en 302 ; une origine inconnue mène à la fiche ; le
 *    panneau se recharge comme avant ;
 * 2. la lecture `retire` d'un adhérent sorti mène à l'écran d'origine, sans message, et ne pose
 *    l'origine qu'en page entière ;
 * 3. une fiche absorbée par une fusion garde son refus, la sortie n'écrivant que la sortie.
 *
 * Les adresses attendues s'écrivent à la main : un test qui reprend la fonction qu'il juge reste vert
 * quand elle change.
 *
 * Décor : `SubscriptionFixtureTest`, des adhérents sans souscription, sortis au nom du propriétaire de
 * l'AMAP, sans courriel réel.
 *
 * Lancement : dev/test package=amap file=CustomerRetireClosed
 */
class CustomerRetireClosedTest extends SubscriptionFixtureTest {

	const FOUND = 'HTTP/1.1 302 Found';

	private array $devSendOnly = [];

	public function setUp(): void {

		parent::setUp();

		// Aucun courriel réel : l'annonce à l'adhérent passe par `SendLib`, et une adresse du décor peut
		// figurer dans la liste du poste.
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testTheRetireLandsOnTheScreenItsOriginNames(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->retireScene();

		$success = '?success='.urlencode('amap\Customer::retired');

		$eCustomer = $this->customer($eStructureAmap, 'Inès');

		$this->assertEquals(
			[\RedirectAction::class, '/ferme/'.$this->amap.'/adherents'.$success, self::FOUND],
			$this->actionOutcome('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0, 'origin' => 'list']),
			'la sortie en page entière depuis la liste ne mène pas à la liste avec le succès'
		);

		$this->assertEquals(\selling\Customer::INACTIVE, $this->status($eCustomer), 'la sortie en page entière n\'est pas écrite');

		$eCustomer = $this->customer($eStructureAmap, 'Jules');

		$this->assertEquals(
			[\RedirectAction::class, '/adherent/'.$eCustomer['id'].$success, self::FOUND],
			$this->actionOutcome('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0, 'origin' => 'customer']),
			'la sortie en page entière depuis la fiche ne mène pas à la fiche avec le succès'
		);

		$eCustomer = $this->customer($eStructureAmap, 'Karim');

		$this->assertEquals(
			[\RedirectAction::class, '/adherent/'.$eCustomer['id'].$success, self::FOUND],
			$this->actionOutcome('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0, 'origin' => 'zz']),
			'une origine inconnue ne mène pas à la fiche'
		);

		$eCustomer = $this->customer($eStructureAmap, 'Lise');

		$this->assertEquals(
			[\ReloadAction::class, 'Customer::retired', NULL],
			$this->actionOutcome('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0]),
			'la sortie en panneau ne se recharge plus avec son succès'
		);

		$this->assertEquals(\selling\Customer::INACTIVE, $this->status($eCustomer), 'la sortie en panneau n\'est pas écrite');

	}

	public function testTheReopenedRetireLandsOnTheScreenItsOriginNames(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->retireScene();

		$eCustomer = $this->customer($eStructureAmap, 'Maël');

		$this->assertEquals('customer', $this->origin($eCustomer, [], 'http'), 'la page entière ne nomme pas la fiche par défaut');
		$this->assertEquals('list', $this->origin($eCustomer, ['origin' => 'list'], 'http'), 'la page entière ne garde pas l\'origine de son lien');
		$this->assertEquals('customer', $this->origin($eCustomer, ['origin' => 'zz'], 'http'), 'la page entière garde une origine inconnue');
		$this->assertEquals(NULL, $this->origin($eCustomer, ['origin' => 'list'], 'ajax'), 'le panneau poste une origine');

		$this->executePage('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0]);

		$this->assertEquals(
			[\RedirectAction::class, '/adherent/'.$eCustomer['id'], self::FOUND],
			$this->actionOutcome('amap/customer:retire', ['id' => $eCustomer['id']], 'GET'),
			'la lecture d\'un adhérent sorti ne mène pas à sa fiche'
		);

		$this->assertEquals(
			[\RedirectAction::class, '/ferme/'.$this->amap.'/adherents', self::FOUND],
			$this->actionOutcome('amap/customer:retire', ['id' => $eCustomer['id'], 'origin' => 'list'], 'GET'),
			'la lecture d\'un adhérent sorti depuis la liste n\'y mène pas'
		);

	}

	public function testAMergedRecordKeepsItsRefusal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->retireScene();

		$eCustomerMerged = $this->customer($eStructureAmap, 'Noé');

		$this->executePage('amap/customer:doRetire', ['id' => $eCustomerMerged['id'], 'notify' => 0]);

		// Sans `build()`, que la fusion n'emprunte pas non plus : le décor veut la fiche absorbée telle
		// que la fusion la laisse, comme `CustomerTest`.
		$eCustomerMerged['mergedTo'] = $this->customer($eStructureAmap, 'Olga');
		\selling\CustomerLib::update($eCustomerMerged, ['mergedTo']);

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptUpdate', NULL],
			$this->actionOutcome('amap/customer:retire', ['id' => $eCustomerMerged['id'], 'origin' => 'list'], 'GET'),
			'la lecture d\'une fiche fusionnée ne refuse plus la sortie'
		);

	}

	/** L'AMAP du décor, jouée au nom de son propriétaire. */
	private function retireScene(): \structure\Structure {

		$this->connect(self::USER);

		[$eStructureAmap] = $this->scene();

		// La scène se joue au nom du producteur : la sortie est un geste du bureau.
		$this->connect(self::USER);

		return $eStructureAmap;

	}

	private function origin(\selling\Customer $eCustomer, array $get, string $requestedWith): ?string {
		return $this->readOrigin('amap/customer:retire', ['id' => $eCustomer['id']] + $get, $requestedWith, fn(\stdClass $data) => $data->e->offsetExists('origin') ? $data->e['origin'] : 'aucune propriété');
	}

	private function status(\selling\Customer $eCustomer): string {
		return \selling\Customer::model()->whereId($eCustomer['id'])->getValue('status');
	}

}
?>
