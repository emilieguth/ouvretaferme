<?php
namespace amap;

/**
 * Le minimum par échéance : sous l'échéancier, le producteur fixe un montant en dessous duquel une
 * échéance ne descend pas (`Contract::paymentMin`), et l'adhérent dont le contrat ne le permet pas
 * règle en moins de fois (planche amap-b25-minimum).
 *
 * Ce qui s'y prouve :
 * 1. la marche du règlement écrit le minimum, le vide, et refuse zéro, un nombre négatif, une
 *    chaîne et un tableau ;
 * 2. le minimum survit à un enregistrement sous un autre mode, et ne vaut que sous l'échéancier
 *    (`Contract::getPaymentMin()`) ;
 * 3. le partage tient le minimum : 690 € en 3 au minimum de 250 € font 345 et 345 €, 150 € une seule
 *    échéance, 920 € trois, et sans minimum rien ne change ; une souscription qui déroge à
 *    l'échéancier sous un contrat sur facture n'a pas de minimum ;
 * 4. l'échéancier annoncé avant la signature est celui que la signature écrit, et les cartes du
 *    nombre de règlements réunissent les nombres que le minimum mène au même échéancier ;
 * 5. un minimum posé ou retiré sur un contrat signé repartage les échéances à venir ; une échéance
 *    réglée ou passée garde son montant, et le minimum ne vaut que pour le reste ;
 * 6. chaque nœud que la réponse d'un geste remplace existe au premier rendu du formulaire ;
 * 7. la carte qui réunit le nombre choisi poste ce nombre, et un montant qui réduit puis rend les
 *    échéances retrouve le choix de l'adhérent.
 *
 * Décor : `SubscriptionFixtureTest`, huit jeudis et un contrat ouvert, réglé sous l'échéancier sur
 * trois dates, en 1 ou 3 fois ; à 86,25 € la distribution, la saison vaut 690 €.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentMinimum
 */
class SubscriptionPaymentMinimumTest extends SubscriptionFixtureTest {

	public function testTheStepWritesTheMinimumAndRefusesTheWrongOnes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContract = $this->minimumScene();

		$minimum = fn() => ContractLib::getById($eContract['id'], ['paymentMin'])['paymentMin'];

		$this->assertEquals([\RedirectAction::class, NULL], $this->postPayment($eContract, Contract::SCHEDULE, '250'), 'la marche refuse un minimum');
		$this->assertEquals(250, $minimum(), 'la marche n\'écrit pas le minimum');

		foreach([
			'zéro' => '0',
			'un nombre négatif' => '-5',
			'une chaîne' => 'abc'
		] as $case => $paymentMin) {

			$this->assertEquals([\FailAction::class, 'Contract::paymentMin.check'], $this->postPayment($eContract, Contract::SCHEDULE, $paymentMin), $case.' passe la marche');
			$this->assertEquals(250, $minimum(), $case.' a écrit le minimum');

		}

		$this->assertEquals([\FailAction::class, 'Contract::paymentMin.check'], $this->postPayment($eContract, Contract::SCHEDULE, ['250']), 'un tableau passe la marche');
		$this->assertEquals(250, $minimum(), 'un tableau a écrit le minimum');

		$this->assertEquals([\RedirectAction::class, NULL], $this->postPayment($eContract, Contract::SCHEDULE, ''), 'la marche refuse un minimum vide');
		$this->assertEquals(NULL, $minimum(), 'le champ vide ne retire pas le minimum');

	}

	public function testTheMinimumSurvivesAnotherModeAndCountsUnderTheScheduleOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eContract = $this->minimumScene();

		$read = fn() => ContractLib::getById($eContract['id'], ['paymentMode', 'paymentMin']);

		$this->assertEquals([\RedirectAction::class, NULL], $this->postPayment($eContract, Contract::SCHEDULE, '250'), 'la marche refuse un minimum');
		$this->assertEquals(250, $read()->getPaymentMin(), 'le minimum ne vaut pas sous l\'échéancier');

		foreach([Contract::WALLET, Contract::SALE, Contract::INVOICE] as $paymentMode) {

			// Le champ masqué reposte la valeur posée, comme l'onglet Paramètres le fait.
			$this->assertEquals([\RedirectAction::class, NULL], $this->postPayment($eContract, $paymentMode, '250'), $paymentMode.' : le champ masqué retient la marche');

			$eContractRead = $read();

			$this->assertEquals(250, $eContractRead['paymentMin'], $paymentMode.' : le minimum n\'a pas survécu');
			$this->assertEquals(NULL, $eContractRead->getPaymentMin(), $paymentMode.' : le minimum vaut hors de l\'échéancier');

		}

		$this->assertEquals([\RedirectAction::class, NULL], $this->postPayment($eContract, Contract::SCHEDULE, '250'), 'le retour à l\'échéancier est refusé');
		$this->assertEquals(250, $read()->getPaymentMin(), 'le retour à l\'échéancier ne retrouve pas le minimum');

	}

	public function testTheSplitHoldsTheMinimum(): void {

		foreach([
			'690 € au minimum de 250 €' => [690.0, 250, [345.0, 345.0, 0.0]],
			'150 € au minimum de 250 €' => [150.0, 250, [150.0, 0.0, 0.0]],
			'920 € au minimum de 250 €' => [920.0, 250, [306.0, 306.0, 308.0]],
			'690,50 € au minimum de 250 €' => [690.5, 250, [345.0, 345.5, 0.0]],
			'690 € sans minimum' => [690.0, NULL, [230.0, 230.0, 230.0]],
			// Écrit hors de `build()`, qui refuse 0 : le partage le ramène à 1 €, sans diviser par zéro.
			'690 € au minimum de 0 €' => [690.0, 0, [230.0, 230.0, 230.0]]
		] as $case => [$amount, $paymentMin, $expected]) {

			$cSubscriptionPayment = $this->upcoming(3);

			SubscriptionPaymentLib::fillAmounts($this->inMemory($amount, Contract::SCHEDULE, $paymentMin), $cSubscriptionPayment);

			$this->assertEquals($expected, array_values($cSubscriptionPayment->getColumn('amount')), $case.' : le partage ne tient pas le minimum');

		}

		// Le champ du minimum n'est montré que sous l'échéancier : sous un contrat sur facture, la fiche
		// d'une souscription qui déroge à l'échéancier n'en dit aucun, et le partage n'en applique aucun.
		$cSubscriptionPayment = $this->upcoming(3);

		SubscriptionPaymentLib::fillAmounts($this->inMemory(690.0, Contract::INVOICE, 250), $cSubscriptionPayment);

		$this->assertEquals([230.0, 230.0, 230.0], array_values($cSubscriptionPayment->getColumn('amount')), 'la dérogation à l\'échéancier sous un contrat sur facture reçoit un minimum');

	}

	public function testTheAnnouncedScheduleAndTheCardsFollowTheMinimum(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $dueDates] = $this->signedScene([1, 2, 3], 250);

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());

		$this->assertEquals([$dueDates[0] => 345.0, $dueDates[1] => 345.0], SubscriptionPaymentLib::getPlanned($eContractRead, 690.0), 'l\'annonce ne tient pas le minimum');
		$this->assertEquals([$dueDates[0] => 150.0], SubscriptionPaymentLib::getPlanned($eContractRead, 150.0), 'un montant sous le minimum ne s\'annonce pas en une échéance');

		$eSubscription = $this->engage($eStructureAmap, $eContractRead, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals([345.0, 345.0, 0.0], $this->amounts($eSubscription), 'la signature n\'écrit pas ce que l\'annonce partage');

		$this->assertEquals([
			1 => ['payments' => 1, 'counts' => [1], 'min' => 690.0, 'max' => 690.0, 'about' => FALSE],
			2 => ['payments' => 2, 'counts' => [2, 3], 'min' => 345.0, 'max' => 345.0, 'about' => FALSE]
		], SubscriptionPaymentLib::getPlannedByCount($eContractRead, 690.0), 'deux nombres qui mènent au même échéancier ne font pas une seule carte');

		$this->assertEquals([
			1 => ['payments' => 1, 'counts' => [1, 2, 3], 'min' => 150.0, 'max' => 150.0, 'about' => FALSE]
		], SubscriptionPaymentLib::getPlannedByCount($eContractRead, 150.0), 'un montant sous le minimum laisse plus d\'une carte');

		$this->assertEquals([
			1 => ['payments' => 1, 'counts' => [1], 'min' => NULL, 'max' => NULL, 'about' => FALSE],
			2 => ['payments' => 2, 'counts' => [2], 'min' => NULL, 'max' => NULL, 'about' => FALSE],
			3 => ['payments' => 3, 'counts' => [3], 'min' => NULL, 'max' => NULL, 'about' => FALSE]
		], SubscriptionPaymentLib::getPlannedByCount($eContractRead, NULL), 'sans montant, les cartes ne disent pas chacune leur nombre');

	}

	public function testAMinimumChangedOnASignedContractSplitsTheUpcomingPaymentsAgain(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->signedScene([1, 3], NULL);

		$eSubscription = $this->engage($eStructureAmap, ContractLib::getById($eContract['id'], Contract::getSelection()), $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals([230.0, 230.0, 230.0], $this->amounts($eSubscription), 'témoin : sans minimum, la souscription ne règle pas en trois fois 230 €');

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());

		$this->assertEquals([\RedirectAction::class, NULL], $this->postPayment($eContractRead, Contract::SCHEDULE, '250'), 'la marche refuse un minimum sur un contrat signé');
		$this->assertEquals([345.0, 345.0, 0.0], $this->amounts($eSubscription), 'le minimum posé ne repartage pas les échéances à venir');

		$this->assertEquals([\RedirectAction::class, NULL], $this->postPayment($eContractRead, Contract::SCHEDULE, ''), 'la marche refuse de retirer le minimum');
		$this->assertEquals([230.0, 230.0, 230.0], $this->amounts($eSubscription), 'le minimum retiré ne repartage pas les échéances à venir');

		// Les écrans postent le minimum avec le mode, qui repartage déjà : le minimum écrit seul doit
		// repartager de lui-même.
		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$eContractRead['paymentMin'] = 250;

		ContractLib::update($eContractRead, ['paymentMin']);

		$this->assertEquals([345.0, 345.0, 0.0], $this->amounts($eSubscription), 'le minimum écrit seul ne repartage pas les échéances à venir');

	}

	/**
	 * 690 € en trois fois 230 €, la première échéance réglée ou passée : au minimum de 250 €, les
	 * 460 € qui restent sur deux dates ne font qu'une échéance. Le minimum jugé sur les 690 € en
	 * laisserait deux, et un partage qui reprendrait la première ferait 345 et 345 €.
	 */
	public function testAPaidOrPastPaymentKeepsItsAmountAndTheMinimumSplitsTheRest(): void {

		foreach(['réglée' => fn(SubscriptionPayment $e) => $e['paidAt'] = \Clock::now(), 'passée' => fn(SubscriptionPayment $e) => $e['dueAt'] = new \DateTimeImmutable(\Clock::date())->modify('-1 day')->format('Y-m-d')] as $case => $settle) {

			$cSubscriptionPayment = $this->upcoming(3);
			$cSubscriptionPayment[1]['amount'] = 230.0;
			$cSubscriptionPayment[1]['amountCalled'] = 230.0;
			$settle($cSubscriptionPayment[1]);

			SubscriptionPaymentLib::fillAmounts($this->inMemory(690.0, Contract::SCHEDULE, 250), $cSubscriptionPayment);

			$this->assertEquals([230.0, 460.0, 0.0], array_values($cSubscriptionPayment->getColumn('amount')), 'la première échéance '.$case.' : le minimum ne vaut pas pour le seul reste');

		}

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $dueDates] = $this->signedScene([1, 3], NULL);

		$eSubscription = $this->engage($eStructureAmap, ContractLib::getById($eContract['id'], Contract::getSelection()), $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals([230.0, 230.0, 230.0], $this->amounts($eSubscription), 'témoin : sans minimum, la souscription ne règle pas en trois fois 230 €');

		$this->setClock(new \DateTimeImmutable($dueDates[0])->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$eContractRead['paymentMin'] = 250;

		ContractLib::update($eContractRead, ['paymentMin']);

		$this->assertEquals([230.0, 460.0, 0.0], $this->amounts($eSubscription), 'le minimum posé après la première échéance ne repartage pas le seul reste');

	}

	/**
	 * La réponse d'un geste remplace les cartes et la phrase du règlement par leur identifiant : sans
	 * eux au premier rendu, une carte que le minimum réunit ou sépare resterait telle qu'avant. La
	 * réponse se rend en entier, ce qui prouve aussi que la phrase trouve les moyens acceptés.
	 */
	public function testEachNodeTheGestureReplacesExistsAtFirstRender(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->signedScene([1, 2, 3], 250);

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$form = $this->subscribeForm($eStructureAmap, $eContractRead, FALSE);

		$this->connect($this->userEmployee);

		$replaced = array_column(array_filter(
			$this->renderPlanned(['paymentCount' => '3'] + $this->post($eContractRead, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds())),
			fn(array $instruction) => $instruction[1] === 'outerHtml'
		), 0);

		foreach([SubscriptionUi::getPaymentCountsId(NULL), SubscriptionUi::getRulePaymentId(NULL)] as $id) {
			$this->assertTrue(in_array('#'.$id, $replaced, TRUE), 'la réponse ne remplace pas #'.$id);
			$this->assertTrue(str_contains($form, 'id="'.$id.'"'), '#'.$id.' manque au premier rendu, la réponse n\'a rien à remplacer');
		}

		// Un seul nombre proposé ne fait qu'un champ caché, que la réponse remplace aussi : un minimum
		// changé entre deux gestes ne le change pas, mais le nœud doit exister pour le prochain.
		$this->connect(self::USER);
		$this->tune($eContract, ['paymentCounts' => [3]]);

		$form = $this->subscribeForm($eStructureAmap, ContractLib::getById($eContract['id'], Contract::getSelection()), FALSE);

		$this->assertTrue(str_contains($form, 'id="'.SubscriptionUi::getPaymentCountsId(NULL).'"'), 'le champ caché d\'un seul nombre proposé n\'a pas le nœud que la réponse remplace');

	}

	/**
	 * Le formulaire poste ce que portent les cartes : la carte qui réunit plusieurs nombres poste
	 * celui de la souscription quand elle le réunit, sans quoi un petit panier, puis le grand,
	 * ramènerait l'adhérent qui avait choisi 3 fois à 1 fois.
	 */
	public function testTheCardThatGathersTheChosenCountPostsIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract] = $this->signedScene([1, 2, 3], 250);

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());

		$posted = function(int $paymentCount, float $amount) use($eContractRead): array {

			$eSubscription = new Subscription([
				'paymentCount' => $paymentCount,
				'paymentsPlannedByCount' => SubscriptionPaymentLib::getPlannedByCount($eContractRead, $amount)
			]);

			$document = new \DOMDocument();
			$document->loadHTML('<?xml encoding="UTF-8"><body>'.new SubscriptionUi()->getPaymentCountChoices(new \util\FormUi(), $eContractRead, $eSubscription).'</body>', LIBXML_NOERROR);

			$values = [];
			$checked = NULL;

			foreach(new \DOMXPath($document)->query('//input[@name="paymentCount"]') as $input) {

				$values[] = $input->getAttribute('value');

				if($input->getAttribute('type') === 'hidden' or $input->hasAttribute('checked')) {
					$checked = $input->getAttribute('value');
				}

			}

			return [$values, $checked];

		};

		$this->assertEquals([['1', '3'], '3'], $posted(3, 690.0), 'la carte qui réunit 2 et 3 ne poste pas le 3 choisi');
		$this->assertEquals([['1', '2'], '1'], $posted(1, 690.0), 'les cartes qui ne réunissent pas le nombre choisi ne postent pas leur plus petit nombre');
		$this->assertEquals([['3'], '3'], $posted(3, 150.0), 'la seule carte restante ne poste pas le nombre choisi');
		$this->assertEquals([['1', '2', '3'], '3'], $posted(3, 920.0), 'le grand panier ne retrouve pas le 3 choisi');

	}

	/**
	 * Le contrat de la scène à 690 € la saison sous l'échéancier, à trois dates, en `$paymentCounts`
	 * fois, au minimum `$paymentMin`, l'heure posée la veille de la première date. Rend la scène et
	 * les dates.
	 */
	private function signedScene(array $paymentCounts, ?int $paymentMin): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(8, 86.25);

		$dueDates = array_map(fn(int $position) => $this->getDeliveryDate($this->nth($cDistribution, $position)), [0, 3, 6]);

		// Sans `build()`, dont le minimum s'éprouve par la marche du règlement plus haut : le décor veut
		// un contrat ouvert sous l'échéancier, à ces dates, à ce minimum.
		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => $dueDates, 'paymentCounts' => $paymentCounts, 'paymentMin' => $paymentMin]);

		$this->setClock(new \DateTimeImmutable($dueDates[0])->modify('-1 day')->format('Y-m-d').' 10:00:00');

		$this->connect($this->userProducer);

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $dueDates];

	}

	/** Une souscription montée en mémoire, au mode effectif `$paymentMode`, sous un contrat à ce mode et à ce minimum. */
	private function inMemory(float $amount, string $paymentMode, ?int $paymentMin): Subscription {

		return new Subscription([
			'amount' => $amount,
			'served' => [],
			'paymentMode' => Contract::SCHEDULE,
			'invoicing' => NULL,
			'contract' => new Contract(['paymentMode' => $paymentMode, 'invoicing' => ($paymentMode === Contract::INVOICE) ? Contract::MONTHLY : NULL, 'paymentMin' => $paymentMin])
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

	/** Le montant de chaque échéance de la souscription, dans l'ordre des dates. */
	private function amounts(Subscription $eSubscription): array {

		return array_values(SubscriptionPayment::model()
			->select(['amount'])
			->whereSubscription($eSubscription)
			->sort(['dueAt' => SORT_ASC, 'id' => SORT_ASC])
			->getColumn('amount'));

	}

	/** Le contrat du décor sous l'échéancier, sur trois dates, en 1 ou 3 fois, en brouillon, sous le compte du producteur. */
	private function minimumScene(): Contract {

		$this->connect(self::USER);

		[, $eContract, , , $cDistribution] = $this->scene();

		$this->tune($eContract, [
			'status' => Contract::DRAFT,
			'paymentMode' => Contract::SCHEDULE,
			'paymentDates' => [
				$this->getDeliveryDate($this->nth($cDistribution, 0)),
				$this->getDeliveryDate($this->nth($cDistribution, 3)),
				$this->getDeliveryDate($this->nth($cDistribution, 6))
			],
			'paymentCounts' => [1, 3],
			'paymentMin' => NULL
		]);

		$this->connect($this->userProducer);

		return ContractLib::getById($eContract['id'], Contract::getSelection());

	}

	/** La marche du règlement, sous le mode donné, avec ce qu'elle poste d'autre tel que le contrat le porte. */
	private function postPayment(Contract $eContract, string $paymentMode, mixed $paymentMin): array {

		return $this->executePage('amap/contract:doUpdatePayment', [
			'id' => $eContract['id'],
			'paymentMode' => $paymentMode,
			'paymentMethods' => [\payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::CASH)['id']],
			'invoicing' => Contract::MONTHLY,
			'paymentIban' => '',
			'paymentTransferLabel' => '',
			'paymentCheckOrder' => 'Pierre Maraicher',
			'paymentDates' => $eContract['paymentDates'],
			'paymentCounts' => array_map(strval(...), $eContract['paymentCounts']),
			'paymentMin' => $paymentMin
		]);

	}

}
