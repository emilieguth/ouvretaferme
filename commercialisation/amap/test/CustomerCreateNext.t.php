<?php
namespace amap;

/**
 * « Ajouter et saisir le suivant », dans le panneau « Ajouter un adhérent » du bureau d'une AMAP
 * (`customer:doCreate` qui reçoit `next`).
 *
 * Ce qui s'y prouve :
 * 1. avec `next`, l'adhérent est écrit une fois, la réponse remplace le panneau ouvert par un panneau
 *    vidé qui compte l'adhérent ajouté parmi les foyers, nomme l'adhérent dans le succès, échappé, et
 *    recharge la page sous le panneau sans le fermer ;
 * 2. sans `next`, ou `next` à 0, l'ajout recharge la page comme avant, sous `Customer::created` ;
 * 3. un ajout refusé avec `next` (téléphone mal écrit) n'écrit rien et ne rend pas de panneau ;
 * 4. `next` n'ouvre rien : un membre qui n'administre pas l'AMAP reste refusé.
 *
 * Les routes se jouent entières, gardes comprises, comme `Customer.t.php`. La réponse se lit sur les
 * instructions de la vue, jamais sur son balisage.
 *
 * Décor : l'AMAP semée par `AmapFixtureTest`, dont le compte `self::USER` est l'administrateur. Les
 * adhérents sont écrits dans la transaction de chaque méthode, en `example.org`.
 *
 * Lancement : dev/test package=amap file=CustomerCreateNext
 */
class CustomerCreateNextTest extends AmapFixtureTest {

	public function setUp(): void {

		$this->forgetSeed();

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	protected function getTransactionModel(): \ModuleModel {
		return \selling\Customer::model();
	}

	public function testNextKeepsPanelOpen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$householdsBefore = \selling\CustomerLib::getCountsByStructure($eStructureAmap)[\selling\Customer::ACTIVE];

		$data = new \stdClass();

		$action = $this->executePageAction('amap/customer:doCreate', $this->getInput('zztest.d.suivant@example.org') + ['next' => 1], data: $data);

		$this->assertTrue($action instanceof \ViewAction, 'avec next, l\'ajout rend la vue du panneau suivant ('.$this->describe($action).')');

		$cCustomer = $this->getCustomersByEmail('zztest.d.suivant@example.org');

		$this->assertEquals(1, $cCustomer->count(), 'l\'adhérent est écrit une fois');
		$this->assertTrue($data->eCustomerCreated->is($cCustomer->first()), 'la vue nomme l\'adhérent écrit');
		$this->assertTrue($data->e->offsetExists('id') === FALSE, 'le panneau suivant part d\'un adhérent neuf');
		$this->assertTrue($data->e['structure']->is($eStructureAmap), 'de la même AMAP');
		$this->assertEquals($householdsBefore + 1, $data->households, 'le panneau suivant compte l\'adhérent ajouté parmi les foyers');

		$response = $this->readResponse($action);

		$this->assertEquals(
			['panel' => TRUE, 'redirect' => [['ajaxReload', NULL, FALSE, FALSE, '']]],
			['panel' => $response['panel'], 'redirect' => $response['redirect']],
			'la réponse remplace le panneau ouvert et recharge la page sans fermer le panneau'
		);

		// Le message part en HTML (`Lime.Alert.showStaticSuccess()`) : le nom y entre échappé.
		$name = $cCustomer->first()->getName();

		$this->assertEquals(
			[TRUE, FALSE],
			[str_contains((string)$response['success'], encode($name)), str_contains((string)$response['success'], $name)],
			'le succès nomme l\'adhérent, échappé'
		);

	}

	public function testWithoutNextReloads(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		foreach([
			'sans next' => ['zztest.d.sans@example.org', []],
			'next à 0' => ['zztest.d.zero@example.org', ['next' => 0]]
		] as $case => [$email, $next]) {

			$action = $this->executePageAction('amap/customer:doCreate', $this->getInput($email) + $next);

			$this->assertTrue($action instanceof \ReloadAction, $case.', l\'ajout recharge la page ('.$this->describe($action).')');
			$this->assertEquals('Customer::created', (string)new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action), $case.', sous le message d\'un ajout');
			$this->assertEquals(1, $this->getCustomersByEmail($email)->count(), $case.', l\'adhérent est écrit');

		}

	}

	public function testRefusedWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$fw = new \FailWatch();

		$action = $this->executePageAction('amap/customer:doCreate', ['phone' => 'pas un numéro'] + $this->getInput('zztest.d.refus@example.org') + ['next' => 1]);

		$this->assertTrue($fw->has('Customer::phone.format'), 'un téléphone mal écrit est refusé ('.$this->describe($action).')');
		$this->assertTrue($action instanceof \ViewAction === FALSE, 'et ne rend pas le panneau suivant');
		$this->assertEquals(0, $this->getCustomersByEmail('zztest.d.refus@example.org')->count(), 'rien n\'est écrit');

	}

	public function testNextOpensNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $this->getStructure($this->amap),
			'role' => \structure\RoleLib::getOne($this->getStructure($this->amap), 'producer'),
			'status' => \structure\Member::IN
		]));

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser($this->userEmployee));

		$action = $this->executePageAction('amap/customer:doCreate', $this->getInput('zztest.d.membre@example.org') + ['next' => 1]);

		$this->assertTrue($action instanceof \NotAllowedAction, 'un membre qui n\'administre pas l\'AMAP est refusé, next compris ('.$this->describe($action).')');
		$this->assertEquals(0, $this->getCustomersByEmail('zztest.d.membre@example.org')->count(), 'et rien n\'est écrit');

	}

	private function getInput(string $email): array {

		return [
			'structure' => $this->amap,
			'firstName' => 'Lou & Lise',
			'lastName' => 'Zzsuivante',
			'email' => $email,
			'invite' => 0
		];

	}

	private function getCustomersByEmail(string $email): \Collection {

		return \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->whereStructure($this->amap)
			->whereEmail($email)
			->getCollection();

	}

	/**
	 * Ce que la réponse fait, lu sur les instructions de la vue : le panneau ouvert remplacé, le message
	 * de succès, et ce que la page fait ensuite.
	 *
	 * @return array{panel: bool, success: ?string, redirect: ?array}
	 */
	private function readResponse(\ViewAction $action): array {

		$view = $this->getView('amap/customer', 'doCreate');

		$template = new \AjaxTemplate();
		$template->setData(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action));

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $template->getData(), $template);

		$panel = FALSE;
		$success = NULL;

		foreach($template->formatInstructions() as $instruction) {

			$calls = ($instruction[0] === 'js') ? $instruction[1] : $instruction[2];

			// Une instruction sans argument (`focus()`) n'a que son nom.
			foreach($calls as $call) {

				if($call[0] === 'replacePanel' and $instruction[1] === '#panel-amap-customer-create') {
					$panel = TRUE;
				}

				if($call[0] === 'success') {
					$success = $call[1][0];
				}

			}

		}

		return [
			'panel' => $panel,
			'success' => $success,
			'redirect' => $template->getOutput()['__redirect'] ?? NULL
		];

	}

	private function describe(?\Action $action): string {

		if($action instanceof \NotAction) {
			preg_match('/can not validate [a-zA-Z]+/', (string)new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action), $match);
			return get_class($action).($match ? ' ('.$match[0].')' : '');
		}

		return ($action === NULL) ? 'aucune action' : get_class($action);

	}

}
?>
