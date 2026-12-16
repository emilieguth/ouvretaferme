<?php
namespace pass;

/**
 * Ce qu'une création ou une modification refuse avant d'écrire : un champ absent ou faux se refuse par la chaîne
 * d'erreur, sous la clé de son contrôle, sans lever d'exception, et la création se juge avant que la base de la
 * structure soit ouverte, ouvrir cette base la migrant.
 *
 * Isolation : la transaction de la méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=pass file=RequiredField
 */
class RequiredFieldTest extends PassFixtureTest {

	/**
	 * La fonctionnalité Abonnements sur la structure du décor, que `acceptCreate()` exige. Écrite sans build() :
	 * l'interrupteur refuse une structure hors de `PassSetting::STRUCTURES` (`Feature::hasContracts.open`), refus qui
	 * n'est pas le sujet ; la transaction de la méthode la défait.
	 */
	public function setUp(): void {

		parent::setUp();

		$eFeature = \structure\FeatureLib::readByStructure($this->eStructure);
		$eFeature['hasContracts'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasContracts']);

		$this->setAdminOnline();

	}

	// La forme de l'offre décide de ce que les champs suivants veulent dire : absente ou fausse, elle se refuse seule
	public function testOfferShapeRefused(): void {

		$cases = [
			'sans forme' => [['type' => NULL], 'Offer::type.check'],
			'sans nombre de livraisons' => [['deliveries' => NULL], 'Offer::deliveries.check'],
			'forme inconnue' => [['type' => 'zz'], 'Offer::type.check'],
			'rythme inconnu' => [['frequency' => 'zz'], 'Offer::frequency.check'],
		];

		foreach($cases as $case => [$change, $fail]) {

			$offers = Offer::model()->whereStructure($this->eStructure)->count();

			$action = $this->runOpen(fn() => $this->runPage('pass/offer', 'doCreate', 'POST', $this->change($this->getOfferInput(), $change)));

			$this->assertTrue($action instanceof \FailAction, $case.' : '.get_class($action));
			$this->assertTrue($action->getFailWatch()->has($fail), $case.' : refusé sous '.$fail);
			$this->assertEquals($offers, Offer::model()->whereStructure($this->eStructure)->count(), $case.' : aucune offre écrite');

		}

	}

	// « Continuer » s'arrête sur un nom vide par l'attribut `required` de son champ (`PassOfferTunnel.next()`)
	public function testOfferNameRequiredBeforeNext(): void {

		[, $html] = $this->renderView('pass/offer', 'create', ['structure' => (string)$this->eStructure['id']]);

		$this->assertEquals(1, preg_match('/<input[^>]*name="name"[^>]*>/', $html, $match), 'décor : le champ du nom');
		$this->assertEquals(1, preg_match('/\srequired\b/', $match[0]), 'le champ du nom est requis : '.$match[0]);

	}

	/**
	 * Chaque champ retiré, puis faussé, tour à tour, sur chaque route qui construit une offre ou un abonnement : la
	 * route rend une action, jamais une exception.
	 */
	public function testEveryFieldMissingOrWrong(): void {

		$eOffer = $this->createOffer();
		$eOfferFree = $this->createOffer(['name' => 'Panier sans abonné']);
		$starts = OfferLib::getStarts($eOffer);

		$routes = [
			'pass/offer:doCreate' => $this->getOfferInput(),
			'pass/offer:doUpdate' => ['id' => (string)$eOfferFree['id']] + $this->getOfferInput(),
			'pass/pass:doCreate' => [
				'offer' => (string)$eOffer['id'],
				'customer' => (string)$this->getCustomer()['id'],
				'startAt' => $starts[0],
				'payments' => '1',
				'method' => (string)\payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first()['id'],
				'paidAt' => \Clock::date(),
			],
			'pass/pass:doCreateCollection' => [
				'offer' => (string)$eOffer['id'],
				'customers' => [(string)$this->getCustomer()['id']],
				'startAt' => $starts[0],
				'payments' => '1',
			],
		];

		foreach($routes as $route => $input) {

			[$page, $name] = explode(':', $route);

			foreach(array_keys($input) as $key) {

				foreach(['sans' => NULL, 'faussé' => 'zz'] as $case => $value) {

					try {
						$action = $this->runOpen(fn() => $this->runPage($page, $name, 'POST', $this->change($input, [$key => $value])));
						$this->assertTrue($action instanceof \Action, $route.' '.$key.' '.$case);
					} catch(\Throwable $e) {
						$this->assertTrue(FALSE, $route.' '.$key.' '.$case.' lève '.get_class($e).' : '.$e->getMessage());
					}

				}

			}

		}

	}

	// Un membre qui ne gère pas la structure est refusé avant que sa base soit ouverte
	public function testOfferCreateGuardBeforeDatabase(): void {

		[$action, $connected] = $this->runDisconnected('pass/offer', 'doCreate', $this->getOfferInput());

		$this->assertTrue($action instanceof \NotAllowedAction, get_class($action));
		$this->assertFalse($connected, 'la base de la structure reste fermée');

	}

	public function testPassCreateGuardBeforeDatabase(): void {

		$eOffer = $this->createOffer();

		[$action, $connected] = $this->runDisconnected('pass/pass', 'doCreate', [
			'offer' => (string)$eOffer['id'],
			'customer' => (string)$this->getCustomer()['id'],
			'startAt' => OfferLib::getStarts($eOffer)[0],
		]);

		$this->assertTrue($action instanceof \NotAllowedAction, get_class($action));
		$this->assertFalse($connected, 'la base de la structure reste fermée');

	}

	// La route jouée par le membre au planning de F1, sans base de structure ouverte, qui est rouverte ensuite
	private function runDisconnected(string $page, string $name, array $input): array {

		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail('decor.f1.planning@example.org'));

		$this->assertTrue($this->eStructure->canRead(), 'prémisse : le membre au planning lit la structure');
		$this->assertFalse($this->eStructure->canManage(), 'prémisse : le membre au planning ne la gère pas');

		\structure\Structure::resetConnected();

		try {
			$action = $this->runOpen(fn() => $this->runPage($page, $name, 'POST', $input));
			return [$action, \structure\Structure::isConnected($this->eStructure)];
		} finally {
			\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);
		}

	}

	// L'offre à rythme du décor, telle que le tunnel la poste
	private function getOfferInput(): array {

		$productId = (string)$this->getProduct()['id'];

		return [
			'structure' => (string)$this->eStructure['id'],
			'name' => 'Panier posté',
			'type' => Offer::DATES,
			'deliveries' => '6',
			'frequency' => Offer::W1,
			'weekday' => '2',
			'startsStartAt' => '',
			'startsEndAt' => '',
			'startsDelay' => '',
			'price' => '30',
			'paymentMode' => Offer::SUBSCRIPTION,
			'products' => [$productId],
			'number' => [$productId => '1'],
		];

	}

	// Une valeur NULL retire le champ de l'envoi
	private function change(array $input, array $change): array {

		foreach($change as $key => $value) {

			if($value === NULL) {
				unset($input[$key]);
			} else {
				$input[$key] = $value;
			}

		}

		return $input;

	}

}
?>
