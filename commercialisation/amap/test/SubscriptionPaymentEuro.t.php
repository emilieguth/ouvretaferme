<?php
namespace amap;

/**
 * Sous l'échéancier, les échéances à venir se partagent à l'euro (`SubscriptionPaymentLib::fillAmounts()`),
 * et la reprise (`commercialisation/amap/migration/2026-11-25-amap-echeances-arrondies.php`) repartage
 * celles des souscriptions signées.
 *
 * Ce qui s'y prouve :
 * 1. le partage est stable : rejoué date après date, chaque échéance passée gardant son montant
 *    d'appel ou réglée gardant le sien, il rend les mêmes montants aux échéances qui restent, 0 €
 *    compris ;
 * 2. l'échéancier annoncé avant la signature (`getPlanned()`) est celui que la signature écrit, et
 *    tait les dates à 0 € en gardant la première, qui porte tout ;
 * 3. la reprise repartage à l'euro les échéances à venir d'une souscription signée au centime, sans
 *    poser, retirer ni déplacer d'échéance, et dit chaque montant changé ; rejouée, elle n'a plus rien
 *    à changer, et le temps qui passe n'y change rien ;
 * 4. une échéance passée garde son montant d'appel, une échéance réglée son montant : la reprise ne
 *    repartage que ce qui reste ;
 * 5. la garde d'arrivée lève sur une échéance posée, retirée, déplacée, ou sur une échéance réglée ou
 *    passée dont un montant change, et laisse passer le repartage d'une échéance à venir ;
 * 6. la reprise jouée ne se rejoue plus : un échéancier à centimes laisse son contrôle à TRUE.
 *
 * La reprise se joue sur la souscription du cas seul (`recover()`), dans la transaction de la méthode :
 * la dev porte d'autres échéanciers, qu'elle reprendrait.
 *
 * Décor : `SubscriptionFixtureTest`, huit jeudis à 12,50 € la distribution, soit 100 € la saison, sous
 * l'échéancier sur trois dates, les montants au centime d'avant écrits à la main.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentEuro
 */
class SubscriptionPaymentEuroTest extends SubscriptionFixtureTest {

	const SCRIPT = LIME_DIRECTORY.'/commercialisation/amap/migration/2026-11-25-amap-echeances-arrondies.php';

	public function testTheSplitIsStableDateAfterDate(): void {

		foreach([[186.0, 4], [186.0, 12], [76.0, 12], [437.85, 6], [100.0, 3], [10.0, 12], [2.5, 3]] as [$amount, $payments]) {

			$eSubscription = $this->inMemory($amount);
			$cSubscriptionPayment = $this->upcoming($payments);

			SubscriptionPaymentLib::fillAmounts($eSubscription, $cSubscriptionPayment);

			$amounts = array_values($cSubscriptionPayment->getColumn('amount'));

			foreach(range(1, $payments - 1) as $passed) {

				// La première échéance d'hier réglée, les suivantes passées à leur montant d'appel.
				$this->setClock(new \DateTimeImmutable($cSubscriptionPayment[$passed]['dueAt'])->modify('+1 day')->format('Y-m-d').' 10:00:00');

				if($passed === 1) {
					$cSubscriptionPayment[1]['paidAt'] = \Clock::datetime();
				}

				SubscriptionPaymentLib::fillAmounts($eSubscription, $cSubscriptionPayment);

				$this->assertEquals($amounts, array_values($cSubscriptionPayment->getColumn('amount')), $amount.' € en '.$payments.' échéances bouge une fois '.$passed.' échéances passées');

			}

		}

	}

	public function testTheAnnouncedScheduleIsTheWrittenOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $dueDates] = $this->euroScene();

		$this->assertEquals(array_combine($dueDates, [33.0, 33.0, 34.0]), SubscriptionPaymentLib::getPlanned($eContract, 100.0), 'l\'annonce ne partage pas à l\'euro');
		$this->assertEquals([33.0, 33.0, 34.0], $this->amounts($eSubscription), 'la signature n\'écrit pas ce que l\'annonce partage');

		$this->assertEquals([$dueDates[0] => 1.0, $dueDates[1] => 1.5], SubscriptionPaymentLib::getPlanned($eContract, 2.5), 'l\'annonce dit une date à 0 €');
		$this->assertEquals([$dueDates[0] => 0.0], SubscriptionPaymentLib::getPlanned($eContract, 0.0), 'l\'annonce d\'un montant nul ne garde pas une date');
		$this->assertEquals(array_fill_keys($dueDates, NULL), SubscriptionPaymentLib::getPlanned($eContract, NULL), 'sans formule, l\'annonce ne dit plus les dates');

	}

	/**
	 * Un échéancier signé sous l'ancienne répartition, 47, 47, 46 et 46 € pour 186 €, n'est réécrit par
	 * aucune lecture : la fiche de l'adhérent, celle du producteur, l'accueil de l'adhérent, les
	 * méthodes de lecture des échéances et le contrôle de la reprise. Le premier recalcul, par lequel
	 * passe chaque geste (`recalculateBySubscriptions()`), le repartage à la règle d'aujourd'hui.
	 */
	public function testAnOldScheduleIsWrittenByNoReading(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->euroScene(8, 23.25, [0, 2, 4, 6], $this->getUser($this->userEmployee));

		$this->assertEquals([46.0, 46.0, 46.0, 48.0], $this->amounts($eSubscription), 'la signature de 186 € en 4 n\'écrit pas 46, 46, 46 et 48 €');

		$this->writeCents($eSubscription, [47.0, 47.0, 46.0, 46.0]);

		$written = [$this->amounts($eSubscription), $this->amounts($eSubscription, 'amountCalled'), $this->amounts($eSubscription, 'paidAt')];

		$this->connect($this->userEmployee);

		$this->viewData('amap/'.$this->amap.'/souscriptions/'.$eSubscription['id']);
		$this->viewData('amap/'.$this->amap);

		$this->connect($this->userProducer);

		$this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id']);

		$cSubscriptionRead = new \Collection([$eSubscription['id'] => SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection())]);

		SubscriptionPaymentLib::getDueBySubscriptions($cSubscriptionRead);
		$this->assertEquals(3, SubscriptionPaymentLib::getChangedBySubscriptions($cSubscriptionRead)->count(), 'témoin : le partage d\'aujourd\'hui ne changerait pas l\'ancien échéancier');
		(require self::SCRIPT)->check();

		$this->assertEquals($written, [$this->amounts($eSubscription), $this->amounts($eSubscription, 'amountCalled'), $this->amounts($eSubscription, 'paidAt')], 'une lecture réécrit l\'ancien échéancier');

		SubscriptionPaymentLib::recalculateBySubscriptions($cSubscriptionRead);

		$this->assertEquals([46.0, 46.0, 46.0, 48.0], $this->amounts($eSubscription), 'le premier recalcul ne repartage pas l\'ancien échéancier');

	}

	/**
	 * La reprise jouée ne se rejoue plus : un échéancier à centimes, que le produit admet depuis le
	 * lot echeances-egales et qu'un geste peut recréer, laisse le contrôle à TRUE, et `data/upgrade` ne
	 * repartage pas les anciens échéanciers au déploiement suivant.
	 */
	public function testThePlayedRecoveryIsNeverPlayedAgain(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->euroScene();

		$this->writeCents($eSubscription, [33.33, 33.33, 33.34]);

		$this->assertTrue((require self::SCRIPT)->check(), 'un échéancier à centimes redit la reprise à jouer');

	}

	public function testTheRecoverySplitsTheUpcomingPaymentsInEuros(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$script = require self::SCRIPT;

		[, $eSubscription, $dueDates] = $this->euroScene();

		$this->writeCents($eSubscription, [33.33, 33.33, 33.34]);

		$cSubscription = $this->only($eSubscription);

		$before = $this->dates($eSubscription);

		$report = $script->recover($cSubscription);

		$this->assertEquals([33.0, 33.0, 34.0], $this->amounts($eSubscription), 'la reprise ne partage pas à l\'euro');
		$this->assertEquals([33.0, 33.0, 34.0], $this->amounts($eSubscription, 'amountCalled'), 'le montant d\'appel ne suit pas le repartage');
		$this->assertEquals($before, $this->dates($eSubscription), 'la reprise pose, retire ou déplace une échéance');
		$this->assertEquals([1, ['33,33 → 33,00', '33,33 → 33,00', '33,34 → 34,00']], [$report['subscriptions'], $report['changed']], 'la reprise ne dit pas ce qu\'elle a fait');

		$this->assertTrue(SubscriptionPaymentLib::getChangedBySubscriptions($cSubscription)->empty(), 'reprise, la souscription a encore des montants à changer');
		$this->assertEquals([], $script->recover($cSubscription)['changed'], 'rejouée, la reprise change encore un montant');

		foreach([0, 1] as $position) {

			$this->setClock(new \DateTimeImmutable($dueDates[$position])->modify('+1 day')->format('Y-m-d').' 10:00:00');

			$this->assertTrue(SubscriptionPaymentLib::getChangedBySubscriptions($cSubscription)->empty(), 'une fois passée l\'échéance '.($position + 1).', la reprise a de nouveau à changer');

		}

	}

	public function testAPastPaymentKeepsItsCalledAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$script = require self::SCRIPT;

		[, $eSubscription, $dueDates] = $this->euroScene();

		$this->writeCents($eSubscription, [33.33, 33.33, 33.34]);

		$this->setClock(new \DateTimeImmutable($dueDates[0])->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$report = $script->recover($this->only($eSubscription));

		// 100 € moins les 33,33 € appelés : 66,67 € sur deux dates.
		$this->assertEquals([33.33, 33.0, 33.67], $this->amounts($eSubscription), 'la reprise touche l\'échéance passée, ou ne repartage pas le reste à l\'euro');
		$this->assertEquals(['33,33 → 33,00', '33,34 → 33,67'], $report['changed'], 'la reprise ne dit pas les montants changés');

	}

	/**
	 * Une échéance du jour est encore à venir : la reprise la repartage, et la garde d'arrivée ne la
	 * compte pas parmi les échéances passées.
	 */
	public function testThePaymentOfTheDayIsSplitAgain(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$script = require self::SCRIPT;

		[, $eSubscription, $dueDates] = $this->euroScene();

		$this->writeCents($eSubscription, [33.33, 33.33, 33.34]);

		$this->setClock($dueDates[0].' 10:00:00');

		$this->assertEquals(NULL, $this->raised(fn() => $script->recover($this->only($eSubscription))), 'la garde d\'arrivée compte l\'échéance du jour parmi les échéances passées');
		$this->assertEquals([33.0, 33.0, 34.0], $this->amounts($eSubscription), 'la reprise ne repartage pas l\'échéance du jour');

	}

	public function testAPaidPaymentKeepsItsAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$script = require self::SCRIPT;

		[, $eSubscription] = $this->euroScene();

		$this->writeCents($eSubscription, [33.33, 33.33, 33.34]);

		// Écrit en direct : le décor veut une échéance à venir déjà réglée, et la reprise ne lit ni le
		// moyen ni la ligne de cagnotte que la note poserait.
		SubscriptionPayment::model()->update($this->payments($eSubscription)->first(), ['paidAt' => \Clock::datetime()]);

		$script->recover($this->only($eSubscription));

		$this->assertEquals([33.33, 33.0, 33.67], $this->amounts($eSubscription), 'la reprise touche l\'échéance réglée, ou ne repartage pas le reste à l\'euro');

	}

	public function testTheArrivalGuardRaises(): void {

		$script = require self::SCRIPT;

		$upcoming = ['subscription' => 1, 'dueAt' => '2027-01-10', 'paidAt' => NULL, 'fixed' => FALSE, 'amount' => NULL, 'amountCalled' => NULL];
		$past = ['subscription' => 1, 'dueAt' => '2026-01-10', 'paidAt' => NULL, 'fixed' => TRUE, 'amount' => 33.33, 'amountCalled' => 33.33];

		$before = [1 => $past, 2 => $upcoming];

		$this->assertEquals(NULL, $this->raised(fn() => $script->assertArrival($before, $before)), 'la garde lève sans rien de changé');

		foreach([
			'une échéance posée' => [$before + [3 => $upcoming], 'the recovery created, deleted or moved 1 installments and changed 0 paid or past installments, nothing is written'],
			'une échéance retirée' => [[1 => $past], 'the recovery created, deleted or moved 1 installments and changed 0 paid or past installments, nothing is written'],
			'une échéance déplacée' => [[1 => $past, 2 => ['dueAt' => '2027-01-17'] + $upcoming], 'the recovery created, deleted or moved 1 installments and changed 0 paid or past installments, nothing is written'],
			'une échéance passée ramenée' => [[1 => ['amount' => 33.0] + $past, 2 => $upcoming], 'the recovery created, deleted or moved 0 installments and changed 1 paid or past installments, nothing is written'],
			'une échéance réglée' => [[1 => $past, 2 => ['paidAt' => '2027-01-01 10:00:00'] + $upcoming], 'the recovery created, deleted or moved 0 installments and changed 1 paid or past installments, nothing is written']
		] as $case => [$after, $message]) {

			$this->assertEquals($message, $this->raised(fn() => $script->assertArrival($before, $after)), 'la garde ne lève pas sur '.$case);

		}

	}

	/**
	 * Le contrat de la scène sous l'échéancier, `$weeks` jeudis à `$price` € la distribution, une
	 * échéance aux distributions de rang `$positions`, et la souscription signée d'Agathe sur toutes
	 * ses distributions, reliée au compte `$eUser`, l'heure posée la veille de la première date. Rend
	 * le contrat relu, la souscription et les dates.
	 */
	private function euroScene(int $weeks = 8, float $price = 12.5, array $positions = [0, 3, 6], \user\User $eUser = new \user\User()): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene($weeks, $price);

		$dueDates = array_map(fn(int $position) => $this->getDeliveryDate($this->nth($cDistribution, $position)), $positions);

		// Sans `build()`, dont les réglages d'échéancier s'éprouvent dans `ContractPaymentCountTest` : le
		// décor veut un contrat sous l'échéancier à ces dates.
		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => $dueDates]);

		$this->setClock(new \DateTimeImmutable($dueDates[0])->modify('-1 day')->format('Y-m-d').' 10:00:00');

		$this->connect($this->userProducer);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe', $eUser), $eProduct, $ePoint, $cDistribution);

		return [ContractLib::getById($eContract['id'], Contract::getSelection()), $eSubscription, $dueDates];

	}

	/**
	 * Les montants au centime d'avant le partage à l'euro, écrits en direct : le code ne les pose plus,
	 * et `update()` les écrirait par le Lib sans rien vérifier de plus.
	 */
	private function writeCents(Subscription $eSubscription, array $amounts): void {

		$position = 0;

		foreach($this->payments($eSubscription) as $eSubscriptionPayment) {
			SubscriptionPayment::model()->update($eSubscriptionPayment, ['amount' => $amounts[$position], 'amountCalled' => $amounts[$position]]);
			$position++;
		}

		$this->assertEquals($amounts, $this->amounts($eSubscription), 'témoin : les montants au centime ne sont pas écrits');

	}

	private function inMemory(float $amount): Subscription {

		return new Subscription([
			'amount' => $amount,
			'served' => [],
			'paymentMode' => Contract::SCHEDULE,
			'invoicing' => NULL,
			'contract' => new Contract(['paymentMode' => Contract::SCHEDULE, 'invoicing' => NULL, 'paymentMin' => NULL])
		]);

	}

	/** `$payments` échéances à venir, une par mois à partir du mois prochain, sous des identifiants de 1 à `$payments`. */
	private function upcoming(int $payments): \Collection {

		$cSubscriptionPayment = new \Collection();

		foreach(range(1, $payments) as $position) {

			$cSubscriptionPayment[$position] = new SubscriptionPayment([
				'id' => $position,
				'dueAt' => new \DateTimeImmutable(\Clock::date())->modify('+'.$position.' month')->format('Y-m-d'),
				'postponedFrom' => NULL,
				'checkReceivedAt' => NULL,
				'amount' => NULL,
				'amountCalled' => NULL,
				'paidAt' => NULL
			]);

		}

		return $cSubscriptionPayment;

	}

	/**
	 * La souscription telle que `getSubscriptions()` la rend à `run()`, son contrat compris : `lock()`
	 * verrouille par le contrat, et la garde d'arrivée relit les échéances derrière ces verrous.
	 */
	private function only(Subscription $eSubscription): \Collection {

		$cSubscription = (require self::SCRIPT)->getSubscriptions()->find(fn(Subscription $eSubscriptionRead) => $eSubscriptionRead->is($eSubscription));

		$this->assertEquals(1, $cSubscription->count(), 'témoin : la reprise ne prend pas la souscription du décor');

		return $cSubscription;

	}

	private function payments(Subscription $eSubscription): \Collection {

		return SubscriptionPayment::model()
			->select(['id', 'dueAt', 'amount', 'amountCalled', 'paidAt'])
			->whereSubscription($eSubscription)
			->sort(['dueAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/** `$property` de chaque échéance, dans l'ordre des dates. */
	private function amounts(Subscription $eSubscription, string $property = 'amount'): array {
		return array_values($this->payments($eSubscription)->getColumn($property));
	}

	/** Les échéances, leur date par identifiant. */
	private function dates(Subscription $eSubscription): array {
		return $this->payments($eSubscription)->getColumn('dueAt', 'id');
	}

	/** Le message de l'exception que `$run` lève, NULL sans exception. */
	private function raised(\Closure $run): ?string {

		try {
			$run();
		} catch(\Exception $e) {
			return $e->getMessage();
		}

		return NULL;

	}

}
?>
