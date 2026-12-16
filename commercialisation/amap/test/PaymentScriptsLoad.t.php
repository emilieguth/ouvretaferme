<?php
namespace amap;

/**
 * Les scripts de `commercialisation/amap/migration/` qui lisent le règlement se chargent encore sous
 * le modèle du moment : `data/upgrade` les recharge à chaque passage et appelle leur `check()`, et
 * un script qui ne se charge plus arrête la mise à jour de toutes les bases (`UpgradeLib::getStates()`
 * le dit illisible).
 *
 * Ce qui s'y prouve :
 * 1. chacun se charge, et son `check()` rend sans lever, l'échéancier d'une souscription signée
 *    compris (`Contract::isScheduleMode()`, que lit `2026-11-25-amap-echeances-arrondies`) ;
 * 2. les deux scripts qui reprenaient le règlement en dehors de Ouvretaferme refusent d'écrire quand
 *    le modèle ne déclare plus `outside`, avant toute lecture verrouillée : la reprise par
 *    `recover()`, l'effacement des notes par `run()`.
 *
 * Décor : `SubscriptionFixtureTest`, la saison de huit jeudis, le contrat à l'échéancier en deux
 * échéances et la souscription signée d'Agathe.
 *
 * Lancement : dev/test package=amap file=PaymentScriptsLoad
 */
class PaymentScriptsLoadTest extends SubscriptionFixtureTest {

	const DIRECTORY = LIME_DIRECTORY.'/commercialisation/amap/migration/';

	const SCRIPTS = [
		'2026-11-23-amap-echeancier-valeurs',
		'2026-11-25-amap-echeancier-notes-dev',
		'2026-11-25-amap-echeancier-reprise',
		'2026-11-25-amap-echeances-arrondies',
		'2026-11-26-amap-facture-reprise'
	];

	const REFUSAL = 'Payment mode outside is no longer declared by the model, the script must be played from a commit before refonte-L3 (1345442bcf), nothing is written';

	public function testEachScriptLoadsAndChecks(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eSubscription = $this->scheduleScene();

		$this->assertTrue($this->load('2026-11-25-amap-echeances-arrondies')->getSubscriptions()->offsetExists($eSubscription['id']), 'témoin : la souscription de l\'échéancier n\'est pas lue par echeances-arrondies, le test ne prouve rien');

		foreach(self::SCRIPTS as $name) {

			$script = $this->load($name);

			$this->assertEquals(NULL, $this->raised(fn() => $script->check()), 'le check() de '.$name.' lève sous le modèle du moment');

		}

	}

	public function testTheOutsideScriptsRefuseToWrite(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertFalse(in_array('outside', Contract::model()->getPropertyEnum('paymentMode'), TRUE), 'témoin : le modèle déclare encore outside, le test ne prouve rien');

		// Un contrat qui n'existe pas : le refus tombe avant toute lecture, et rien ne peut s'écrire.
		$cContract = new \Collection([0 => new Contract(['id' => 0])]);

		$this->assertEquals(self::REFUSAL, $this->raised(fn() => $this->load('2026-11-25-amap-echeancier-reprise')->recover($cContract)), 'la reprise vers l\'échéancier ne refuse pas d\'écrire');
		$this->assertEquals(self::REFUSAL, $this->raised(fn() => $this->load('2026-11-25-amap-echeancier-notes-dev')->run()), 'l\'effacement des notes ne refuse pas d\'écrire');

	}

	private function load(string $name): \data\UpgradeLib {
		return require self::DIRECTORY.$name.'.php';
	}

	/**
	 * Un contrat à l'échéancier, en deux échéances, et la souscription signée d'Agathe, sur toutes les
	 * distributions. Rend la souscription.
	 */
	private function scheduleScene(): Subscription {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Sans `build()` : le décor veut un état du contrat, que `ContractPaymentScheduleTest` éprouve
		// par la marche du règlement.
		$this->tune($eContract, [
			'paymentMode' => Contract::SCHEDULE,
			'paymentDates' => [$this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, 4))]
		]);

		$this->connect($this->userProducer);

		return $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

	}

	/** Le message de ce que `$run` lève, NULL sans exception ni erreur. */
	private function raised(\Closure $run): ?string {

		try {
			$run();
		} catch(\Throwable $e) {
			return $e->getMessage();
		}

		return NULL;

	}

}
?>
