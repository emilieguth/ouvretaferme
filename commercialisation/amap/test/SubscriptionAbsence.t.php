<?php
namespace amap;

/**
 * Le geste d'absence (lot G3, morceau 1) : la poser sur une date retenue, et l'annuler.
 *
 * Ce qui s'y prouve :
 * 1. le point « déduit, non vérifié » du cadrage, avant tout le reste : une date d'accueil déjà
 *    servie ne reçoit jamais le report par la tâche de nuit, dont l'anti-join écarte la souscription.
 *    C'est ce qui oblige le geste à écrire l'ajout lui-même (règle 3, option A) ;
 * 2. règle 1, option A (R4) : le compte des absences part du total signé, dates annulées
 *    comprises, en report comme en déduction. Un contrat qui permet une seule absence en laisse
 *    donc une à poser après l'annulation d'une date par le collectif, et pas deux ;
 * 3. § 7 du cadrage : en déduction, une absence fait baisser la somme des échéances du prix d'un
 *    panier, et en report elle ne la change pas, sans rien écrire sur les échéances ;
 * 4. règle 2, option A : qui pose avant le délai, et qui après (producteur, référent, adhérent,
 *    bureau), sur la page elle-même pour l'adhérent et le bureau ;
 * 5. R-26 et R-27 : un report désigne sa date d'accueil, une déduction n'en désigne pas, et la date
 *    d'accueil n'est ni la date quittée, ni une date annulée, ni une date hors de son délai, mais
 *    peut être antérieure (§ 9 du cadrage) ;
 * 6. règle 3, option A, et R-29 : la ligne de vente de la date quittée sort, sa vente vide est
 *    annulée, et la quantité s'ajoute à la ligne de la date d'accueil quand elle existe déjà ;
 * 7. CL-55 : l'annulation remet tout en place, la tâche de nuit resservant la date retrouvée ;
 *    CL-56 : elle est refusée quand la vente de la date d'accueil est livrée ;
 * 8. § 9 du cadrage : une date écartée à la signature s'annule comme une absence, et en déduction le
 *    montant et l'échéancier remontent ;
 * 9. les deux panneaux, rendus sur ce que leur page prépare ;
 * 10. le bouton « Poser une absence » de la fiche (piste B de R1) : pour qui peut poser,
 *    les jetons gardant leur lien, un panneau qui demande
 *    d'abord la date manquée et refuse par `build()`, et qui dit pourquoi quand aucune date ne passe ;
 * 11. D1 et D2 de la contre-recette (décision du 03/10) : une date où l'adhérent est absent n'accueille
 *    jamais un report, et une date qui accueille un report refuse l'absence tant que celle d'origine
 *    tient.
 * 12. G10-09 : une souscription sans place au compte des absences, que le contrat n'en permette
 *    aucune ou qu'elle ait posé toutes celles qu'il permet, n'ouvre aucune pose, ni sur
 *    « Mes distributions » ni sur les jetons du producteur ; le panneau ouvert par son adresse dit
 *    toujours pourquoi, et l'annulation d'une absence posée rend la place.
 * 13. deux gestes postés ensemble sur la même date, que la page a laissés passer sur la même ligne
 *    lue avant eux : le second est refusé sous le verrou de la souscription, la vente ne bouge
 *    qu'une fois, le compte des absences ne monte que d'un, et le refus referme la transaction
 *    qu'il a ouverte. Même chose pour l'annulation.
 * 14. L8 : les deux panneaux de pose lisent les permanences des fiches de la souscription aux dates de
 *    l'absence, bornées par `Volunteer::canRead()`, avec le délai et le mode d'inscription.
 * 15. le régime d'absence reste figé quand la souscription qui porte l'absence est résiliée, par le
 *    producteur dans les deux régimes ou sur un arrêt accepté, et après un changement de formule signé.
 * 16. sur une saison, le refus du compte dit le maximum d'absences du contrat, quoi qu'il reste à poser
 *    (`SubscriptionDistributionUi::getExhausted()`) ; sur une commande par date, ce qu'il reste.
 *
 * Décor : `SubscriptionFixtureTest`. La saison part à trente jours, donc toutes ses dates sont à
 * venir, et le délai de prévenance se pèse en déplaçant l'horloge, jamais les dates.
 *
 * Lancement : dev/test package=amap file=SubscriptionAbsence
 */
class SubscriptionAbsenceTest extends SubscriptionFixtureTest {

	private array $devSendOnly = [];

	public function setUp(): void {

		parent::setUp();

		// Aucun courriel réel : l'arrêt demandé, son accord et le changement de formule passent par
		// `SendLib`, et une adresse du décor peut figurer dans la liste du poste.
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	/**
	 * Une saison à 3 absences au plus dit le même refus, que l'adhérent ait laissé des dates à la
	 * souscription ou non : les dates laissées sont déjà comptées dans les 3. Une commande par date dit
	 * le nombre qu'on lui passe.
	 */
	public function testTheExhaustedRefusalOfASeasonCountsTheContractMaximum(): void {

		$eContractSeason = new Contract(['profile' => Contract::SEASON_BASKET, 'absencesMax' => 3]);

		$this->assertEquals(SubscriptionDistributionUi::getExhausted($eContractSeason, 3), SubscriptionDistributionUi::getExhausted($eContractSeason, 1), 'le refus d\'une saison dépend des absences qu\'il reste à poser');
		$this->assertTrue(SubscriptionDistributionUi::getExhausted($eContractSeason, 3) !== SubscriptionDistributionUi::getExhausted(new Contract(['profile' => Contract::SEASON_BASKET, 'absencesMax' => 1]), 3), 'le refus d\'une saison ne suit pas son maximum d\'absences');

		$eContractOrder = new Contract(['profile' => Contract::ORDER_BY_DATE, 'absencesMax' => 3]);

		$this->assertTrue(SubscriptionDistributionUi::getExhausted($eContractOrder, 3) !== SubscriptionDistributionUi::getExhausted($eContractOrder, 1), 'le refus d\'une commande par date ne suit pas les absences qu\'on lui passe');

	}

	public function testANightTaskNeverAddsAPostponementToAServedHost(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistributionOrigin = $this->nth($cDistribution, 1);
		$eDistributionHost = $this->nth($cDistribution, 2);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Inès'), $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistributionHost);

		// Le report écrit sur la seule ligne d'engagement, sans le geste : c'est l'état que laisserait
		// un report qui confierait la vente à la tâche de nuit. `build()` n'a rien à juger ici, la date
		// d'accueil étant une date du contrat que le décor vient de poser.
		$eSubscriptionDistribution = $this->subscriptionLine($eSubscription, $eDistributionOrigin);
		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
		$eSubscriptionDistribution['postponedTo'] = $eDistributionHost;

		SubscriptionDistribution::model()->select(['status', 'postponedTo'])->update($eSubscriptionDistribution);

		$this->assertEquals(
			0,
			$this->missing($eProducer, $eDistributionHost)->count(),
			'la tâche de nuit voit le report sur une date d\'accueil déjà servie, le geste n\'aurait pas à écrire l\'ajout'
		);

		$this->assertEquals([1.0], $this->numbers($eSubscription, $eDistributionHost), 'la date d\'accueil servie a changé de quantité sans le geste');

		// Le témoin : sans vente sur la date d'accueil, la même lecture voit bien le report.
		$eDistributionHostEmpty = $this->nth($cDistribution, 3);

		$eSubscriptionDistribution['postponedTo'] = $eDistributionHostEmpty;
		SubscriptionDistribution::model()->select(['postponedTo'])->update($eSubscriptionDistribution);

		$this->assertTrue(
			$this->missing($eProducer, $eDistributionHostEmpty)->offsetExists($eSubscriptionDistribution['id']),
			'la lecture ne voit aucun report, le zéro ci-dessus ne prouvait rien'
		);

	}

	public function testAbsencesCountTheCanceledDatesWhenPostponing(): void {
		$this->assertAbsencesCountTheCanceledDates(Contract::POSTPONE);
	}

	public function testAbsencesCountTheCanceledDatesWhenDeducting(): void {
		$this->assertAbsencesCountTheCanceledDates(Contract::DEDUCT);
	}

	/**
	 * Le contrat permet une seule absence, le « 3 sur 4 » de R4 à la taille de la saison du décor.
	 * Le collectif annule une date déjà signée : l'adhérent garde son absence, et une seule.
	 * Sous l'option B, qui compte les dates encore dans le contrat, il n'en aurait plus aucune.
	 */
	protected function assertAbsencesCountTheCanceledDates(string $absence): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Rémi'), $eProduct, $ePoint, $cDistribution);

		$this->tune($eContract, ['absence' => $absence, 'absencesMax' => 1]);

		$eDistributionCanceled = $this->nth($cDistribution, 0);

		$this->connect(self::USER);
		$this->cancelAll(new \Collection([$eDistributionCanceled['id'] => $eDistributionCanceled]));
		$this->connect($this->userProducer);

		$this->assertEquals(
			NULL,
			$this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1)), $this->host($absence, $cDistribution, 2))),
			'la première absence est refusée : le compte a perdu la date annulée'
		);

		$this->assertEquals(
			'SubscriptionDistribution::absent.exhausted',
			$this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 3)), $this->host($absence, $cDistribution, 4))),
			'la seconde absence passe : le compte a gardé la date annulée en plus du total'
		);

	}

	public function testDeductingLowersThePaymentsByOneBasket(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(privatePrice: 3.5);

		$this->tune($eContract, ['absence' => Contract::DEDUCT, 'paymentDates' => [$this->day(10), $this->day(20)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Lison'), $eProduct, $ePoint, $cDistribution);

		[$amountBefore, $paymentsBefore] = $this->figures($eSubscription);

		$this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1)), new Distribution());

		[$amountAfter, $paymentsAfter] = $this->figures($eSubscription);

		$this->assertEquals(3.5, round($amountBefore - $amountAfter, 2), 'en déduction, le montant de la saison n\'a pas baissé du prix d\'un panier');
		$this->assertEquals(3.5, round(array_sum($paymentsBefore) - array_sum($paymentsAfter), 2), 'en déduction, la somme des échéances n\'a pas baissé du prix d\'un panier');
		$this->assertEquals(round($amountAfter, 2), round(array_sum($paymentsAfter), 2), 'la somme des échéances ne suit plus le montant de la saison');

	}

	public function testPostponingKeepsThePayments(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(privatePrice: 3.5);

		$this->tune($eContract, ['absence' => Contract::POSTPONE, 'paymentDates' => [$this->day(10), $this->day(20)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Lison'), $eProduct, $ePoint, $cDistribution);

		[$amountBefore, $paymentsBefore] = $this->figures($eSubscription);

		$this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1)), $this->nth($cDistribution, 2));

		[$amountAfter, $paymentsAfter] = $this->figures($eSubscription);

		$this->assertEquals(round($amountBefore, 2), round($amountAfter, 2), 'en report, le montant de la saison a bougé');
		$this->assertEquals($paymentsBefore, $paymentsAfter, 'en report, les échéances ont bougé');

	}

	/**
	 * Le régime d'absence se fige dès qu'une souscription signée porte une absence (G9-19 T3) :
	 * passer de la déduction au report facturerait après coup un panier que l'adhérent a laissé
	 * déduit. Il se rouvre quand l'absence s'annule.
	 */
	public function testTheRegimeLocksOnceASignedSubscriptionCarriesAnAbsence(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Maëlle'), $eProduct, $ePoint, $cDistribution);

		$this->assertFalse($this->regimeRefused($eContract, Contract::POSTPONE), 'le régime d\'un contrat signé sans absence ne se change plus');
		$this->assertEquals([Contract::POSTPONE, Contract::DEDUCT], $this->regimeOffered($eContract), 'l\'onglet Réglages ne propose pas les deux régimes d\'un contrat sans absence');

		$eSubscriptionDistribution = $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1));

		$this->absent($eSubscriptionDistribution, new Distribution());

		$this->assertTrue($this->regimeRefused($eContract, Contract::POSTPONE), 'le régime passe au report alors qu\'une souscription signée porte une absence déduite');
		$this->assertFalse($this->regimeRefused($eContract, Contract::DEDUCT), 'le régime reposté tel quel est refusé');

		// L'onglet ne propose plus ce que l'étape refuserait, et reposte le régime enregistré.
		$settings = $this->settings($eContract);

		$this->assertEquals([], $this->regimeOffered($eContract), 'l\'onglet Réglages propose encore un régime que l\'envoi refuserait');
		$this->assertEquals(1, preg_match('/<input(?=[^>]*type="hidden")(?=[^>]*name="absence")(?=[^>]*value="'.Contract::DEDUCT.'")[^>]*>/', $settings), 'le régime figé ne part pas en champ caché : l\'enregistrement des réglages le viderait');

		$this->keep($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1)));

		$this->assertFalse($this->regimeRefused($eContract, Contract::POSTPONE), 'le régime reste figé après l\'annulation de la seule absence');
		$this->assertEquals([Contract::POSTPONE, Contract::DEDUCT], $this->regimeOffered($eContract), 'l\'onglet Réglages ne repropose pas les deux régimes après l\'annulation de la seule absence');

	}

	/** L'onglet Réglages du contrat, rendu sur ce que sa page prépare. */
	protected function settings(Contract $eContract): string {

		return $this->renderView(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/reglages',
			'amap/contract',
			'/ferme/{id}/amap/{amap}/contrats/{contract@int}/reglages'
		);

	}

	/** Les régimes que l'onglet Réglages propose, dans l'ordre de leurs boutons radio. */
	protected function regimeOffered(Contract $eContract): array {

		preg_match_all('/<input(?=[^>]*type="radio")(?=[^>]*name="absence")[^>]*value="([^"]*)"/', $this->settings($eContract), $matches);

		return array_values(array_filter($matches[1], fn(string $value) => $value !== ''));

	}

	/** Le refus de `Contract::absence.locked` à la construction du régime, sur le contrat relu. */
	protected function regimeRefused(Contract $eContract, string $absence): bool {

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());

		$fw = new \FailWatch();

		$eContractRead->build(['absence'], ['absence' => $absence]);

		return $fw->has('Contract::absence.locked');

	}

	/**
	 * Une souscription résiliée qui porte une absence fige le régime comme une signée : un contrat n'a
	 * qu'un régime, que suit le montant de chacune de ses souscriptions, closes comprises
	 * (`SubscriptionPaymentLib::recalculateByContract()`), et une souscription close ne choisit plus
	 * ses dates, son absence ne s'annule donc plus.
	 */
	public function testTheRegimeStaysLockedByACanceledSubscriptionWhenPostponing(): void {
		$this->assertTheRegimeStaysLockedByACanceledSubscription(Contract::POSTPONE);
	}

	public function testTheRegimeStaysLockedByACanceledSubscriptionWhenDeducting(): void {
		$this->assertTheRegimeStaysLockedByACanceledSubscription(Contract::DEDUCT);
	}

	protected function assertTheRegimeStaysLockedByACanceledSubscription(string $absence): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absence' => $absence]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Maëlle'), $eProduct, $ePoint, $cDistribution);

		$this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 0)), $this->host($absence, $cDistribution, 1));

		$this->assertTheRegimeIsLocked($eContract, $absence, $absence.', témoin : ');

		$this->connect($this->userProducer);

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), [
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, 2)),
			'canceledReason' => 'zzTest déménagement'
		]);

		$this->assertEquals(Subscription::CANCELED, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], $absence.', témoin : la souscription n\'est pas résiliée');
		$this->assertEquals(SubscriptionDistribution::ABSENT, $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 0))['status'], $absence.', témoin : la résiliation retire l\'absence d\'avant sa borne');

		$this->assertTheRegimeIsLocked($eContract, $absence, $absence.' : ');

	}

	/**
	 * Le changement de formule signé, en garde : l'ancienne souscription, commencée, reste signée avec
	 * l'absence d'avant la bascule, et la nouvelle règle les paniers d'avant le changement. Le régime
	 * reste figé. Décor de `SubscriptionRequestTest::testAPostponedAbsenceKeepsTheOldPrice()`.
	 */
	public function testTheRegimeStaysLockedAfterAFormulaChange(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 20, privatePrice: 12.5);

		$this->tune($eContract, ['paymentMode' => Contract::WALLET, 'absence' => Contract::POSTPONE]);

		$eProductOther = $this->formula($eContract, 10.0);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee)), $eProduct, $ePoint, $cDistribution);

		$this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1)), $this->nth($cDistribution, 6));

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'product' => $eProductOther['id']]), 'témoin : la demande de changement de l\'adhérent est refusée');

		$eSubscriptionRequest = SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'témoin : l\'accord du changement est refusé');

		$eSubscriptionNew = SubscriptionLib::getById(SubscriptionRequestLib::getById($eSubscriptionRequest['id'], SubscriptionRequest::getSelection())['subscriptionNew']['id'], Subscription::getSelection());

		// L'horloge juste après la naissance de la vente du troisième rang : la nouvelle formule part du
		// quatrième, et l'ancienne souscription est commencée.
		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$eDistribution = $this->nth($cDistribution, 2);
		$dueAt = SaleLib::getDueAt($eDistribution['shopDate'], ['saleDelay' => $eContractRead['saleDelay'], 'deadline' => $eContractRead->getDeadline($this->slotted($eDistribution))]);

		$this->setClock(new \DateTimeImmutable($dueAt)->modify('+1 minute')->format('Y-m-d H:i:s'));

		$this->connect($this->userEmployee);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionNew['id']] + $this->consent()), 'témoin : la signature du changement est refusée');

		$this->assertEquals(Subscription::SIGNED, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'témoin : l\'ancienne souscription, commencée, n\'est plus signée');
		$this->assertEquals(SubscriptionDistribution::ABSENT, $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1))['status'], 'témoin : l\'ancienne souscription perd l\'absence d\'avant la bascule');

		$this->assertTheRegimeIsLocked($eContract, Contract::POSTPONE, 'changement de formule : ');

	}

	/**
	 * La résiliation sur demande ne passe pas par `SubscriptionLib::cancel()` : l'arrêt demandé par le
	 * titulaire et accepté par le producteur résilie par `SubscriptionRequestLib::cancelSubscription()`.
	 * La souscription est commencée, et son absence tombe avant la borne. Décor de `SubscriptionStopTest`.
	 */
	public function testTheRegimeStaysLockedAfterAnAcceptedStop(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 20, privatePrice: 12.5);

		$this->tune($eContract, ['paymentMode' => Contract::WALLET, 'absence' => Contract::POSTPONE]);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee), 'zzagathe-regime@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 0)), $this->nth($cDistribution, 1));

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 08:00:00');

		$this->connect($this->userEmployee);

		$eDistributionStop = $this->nth(SubscriptionRequestLib::getNewStop(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), NULL)['cDistributionOpen'], 4);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', [
			'subscription' => $eSubscription['id'],
			'type' => SubscriptionRequest::STOP,
			'distribution' => $eDistributionStop['id']
		]), 'témoin : l\'arrêt du titulaire est refusé');

		$eSubscriptionRequest = SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

		$this->assertTheRegimeIsLocked($eContract, Contract::POSTPONE, 'arrêt, témoin : ');

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'témoin : l\'accord du producteur est refusé');

		$this->assertEquals(Subscription::CANCELED, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'témoin : l\'arrêt accepté ne résilie pas la souscription');
		$this->assertEquals(SubscriptionDistribution::ABSENT, $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 0))['status'], 'témoin : l\'arrêt retire l\'absence d\'avant sa borne');

		$this->assertTheRegimeIsLocked($eContract, Contract::POSTPONE, 'arrêt : ');

	}

	/** Le régime figé, à l'envoi par `Contract::absence.locked` et sur ce que l'onglet Paramètres prépare. */
	protected function assertTheRegimeIsLocked(Contract $eContract, string $absence, string $prefix): void {

		$absenceOther = match($absence) {
			Contract::POSTPONE => Contract::DEDUCT,
			Contract::DEDUCT => Contract::POSTPONE
		};

		$this->assertTrue($this->regimeRefused($eContract, $absenceOther), $prefix.'le régime change alors qu\'une souscription engagée porte une absence');
		// La page Paramètres reposte le régime figé tel quel par son champ caché, et cet envoi doit rester
		// accepté sous verrou, sans quoi aucun autre réglage du contrat ne s'enregistre plus.
		$this->assertFalse($this->regimeRefused($eContract, $absence), $prefix.'le régime reposté tel quel est refusé');

		$this->connect($this->userProducer);

		$data = $this->viewData(
			'ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/reglages',
			['id' => $this->structureFirst, 'amap' => $eContract['producer']['id'], 'contract' => $eContract['id']]
		);

		$this->assertTrue($data->absenceLocked, $prefix.'l\'onglet Paramètres propose encore de changer le régime');

	}

	/**
	 * R26, piste B : une date décochée à la souscription n'est pas prise. Elle n'a pas de ligne, elle
	 * reste hors du montant dans les deux régimes, et elle n'accueille pas de report. Remplace le § 9,
	 * point 2, du cadrage G3, où elle était une absence qu'on pouvait annuler après la signature.
	 */
	public function testADateLeftOutAtSignatureIsNotTakenWhenPostponing(): void {
		$this->assertADateLeftOutAtSignatureIsNotTaken(Contract::POSTPONE);
	}

	public function testADateLeftOutAtSignatureIsNotTakenWhenDeducting(): void {
		$this->assertADateLeftOutAtSignatureIsNotTaken(Contract::DEDUCT);
	}

	protected function assertADateLeftOutAtSignatureIsNotTaken(string $absence): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(privatePrice: 3.5);

		$this->tune($eContract, ['absence' => $absence, 'absenceDelay' => 0, 'paymentDates' => [$this->day(10), $this->day(20)]]);

		$eDistributionLeftOut = $this->nth($cDistribution, 2);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Clotilde'), $eProduct, $ePoint, $cDistribution, $cDistribution->find(fn(Distribution $eDistribution) => $eDistribution->is($eDistributionLeftOut) === FALSE)->getIds());

		$this->assertTrue($this->subscriptionLine($eSubscription, $eDistributionLeftOut)->empty(), $absence.' : la date décochée porte une ligne');

		[$amount, $payments] = $this->figures($eSubscription);

		$this->assertEquals(round(3.5 * ($cDistribution->count() - 1), 2), round($amount, 2), $absence.' : le montant compte la date décochée');
		$this->assertEquals(round($amount, 2), round(array_sum($payments), 2), $absence.' : les échéances ne font pas le montant');

		if($absence === Contract::POSTPONE) {

			$this->assertEquals(
				'SubscriptionDistribution::postponedTo.host',
				$this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1)), $eDistributionLeftOut)),
				'le geste reporte un panier sur une date que la souscription n\'a pas prise'
			);

		}

	}

	/**
	 * Une date que le producteur tient après la signature n'a pas de ligne : seule la création en
	 * sème. Elle n'accueille donc pas de report, comme une date décochée.
	 */
	public function testADateAddedAfterSignatureNeverHostsAPostponement(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absence' => Contract::POSTPONE, 'absenceDelay' => 0]);

		$eDistributionAdded = $this->nth($cDistribution, 3);

		$distributions = [];
		$distributionsHeld = [];
		$kept = [];

		foreach($cDistribution as $eDistribution) {

			$distributions[] = $eDistribution;

			if($eDistribution->is($eDistributionAdded) === FALSE) {
				$distributionsHeld[] = $eDistribution;
				$kept[] = $eDistribution['id'];
			}

		}

		$eProducer = $this->producer($eContract);

		$this->hold($eProducer, $cDistribution, ...$distributionsHeld);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Anselme'), $eProduct, $ePoint, $cDistribution, $kept);

		$this->hold($eProducer, $cDistribution, ...$distributions);

		$this->assertTrue($this->subscriptionLine($eSubscription, $eDistributionAdded)->empty(), 'la date tenue après la signature porte une ligne, le test ne prouverait rien');

		$this->assertEquals(
			'SubscriptionDistribution::postponedTo.host',
			$this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1)), $eDistributionAdded)),
			'le geste reporte un panier sur une date ajoutée après la signature'
		);

	}

	/**
	 * Règle 2, option A, sur un délai de trois jours : cinq jours avant la date l'absence est
	 * ouverte, deux jours avant elle est fermée.
	 */
	public function testWhoPostsBeforeAndAfterTheDelay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absenceDelay' => 3]);

		$eDistribution = $this->nth($cDistribution, 1);
		$deliveryDate = $this->getDeliveryDate($eDistribution);

		$eUserMember = $this->getUser($this->userEmployee);

		// L'adhérent au compte relié, et un adhérent sans compte que suit le référent : le même compte
		// ne peut pas être les deux, le référent passant par sa propre fiche d'adhérent.
		$eSubscriptionMember = $this->member($eStructureAmap, $eContract, 'Maëlle', $eUserMember, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionOther = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Gaspard'), $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);

		$cases = [
			// acteur, ligne, absenceBy, [ouvert, fermé]
			['producteur', $this->userProducer, $eSubscriptionOther, [Producer::CUSTOMER], [TRUE, TRUE]],
			['producteur sans aucune case', $this->userProducer, $eSubscriptionOther, [], [TRUE, TRUE]],
			['adhérent', $this->userEmployee, $eSubscriptionMember, [Producer::CUSTOMER], [TRUE, FALSE]],
			['adhérent sans sa case', $this->userEmployee, $eSubscriptionMember, [Producer::REFERENT], [FALSE, FALSE]],
			['adhérent sans aucune case', $this->userEmployee, $eSubscriptionMember, [], [FALSE, FALSE]],
			['bureau', self::USER, $eSubscriptionOther, [Producer::CUSTOMER, Producer::REFERENT], [FALSE, FALSE]]
		];

		foreach($cases as [$actor, $user, $eSubscription, $absenceBy, $expected]) {
			$this->assertEquals($expected, $this->rights($eProducer, $absenceBy, $user, $eSubscription, $eDistribution, $deliveryDate), $actor.' : droit avant et après le délai');
		}

		// Le référent est désigné par le bureau, parmi les adhérents au compte relié.
		$this->connect(self::USER);
		$this->designate($eProducer, $eUserMember);

		$this->assertEquals([FALSE, TRUE], $this->rights($eProducer, [Producer::CUSTOMER], $this->userEmployee, $eSubscriptionOther, $eDistribution, $deliveryDate), 'référent sans sa case : droit avant et après le délai');
		$this->assertEquals([TRUE, TRUE], $this->rights($eProducer, [Producer::CUSTOMER, Producer::REFERENT], $this->userEmployee, $eSubscriptionOther, $eDistribution, $deliveryDate), 'référent avec sa case : droit avant et après le délai');

	}

	/**
	 * Les portes de la page, que les deux droits ci-dessus ne voient pas : l'action refuse le bureau
	 * sur `canAbsent`, et laisse l'adhérent poser puis annuler.
	 */
	public function testThePageLetsTheMemberInAndKeepsTheBureauOut(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->member($eStructureAmap, $eContract, 'Maëlle', $this->getUser($this->userEmployee), $eProduct, $ePoint, $cDistribution);

		$eSubscriptionDistribution = $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1));
		$input = ['id' => $eSubscriptionDistribution['id'], 'postponedTo' => $this->nth($cDistribution, 2)['id']];

		$this->connect(self::USER);

		$this->assertEquals([\NotAllowedAction::class, 'canAbsent'], $this->executePage('amap/subscriptionDistribution:doAbsent', $input), 'le bureau pose une absence');

		$this->connect($this->userEmployee);

		$action = $this->executePageAction('amap/subscriptionDistribution:doAbsent', $input);

		$this->assertTrue($action instanceof \ReloadAction, 'l\'adhérent ne pose pas son absence : '.($action === NULL ? 'aucune action' : get_class($action)));
		$this->assertEquals(SubscriptionDistribution::ABSENT, $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1))['status'], 'l\'absence n\'est pas écrite');

		// La page ne juge que le droit : la date déjà quittée est refusée sous le verrou, par une alerte,
		// et le refus referme sa transaction.
		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'SubscriptionDistribution::absent.refused'], $this->executePage('amap/subscriptionDistribution:doAbsent', $input), 'une absence se pose deux fois sur la même date');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus d\'une seconde absence laisse une transaction ouverte');
		$this->assertEquals([SubscriptionDistribution::ABSENT, $this->nth($cDistribution, 2)['id']], [$this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1))['status'], $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1))['postponedTo']['id']], 'le refus d\'une seconde absence a changé la ligne');

		$action = $this->executePageAction('amap/subscriptionDistribution:doKeep', ['id' => $eSubscriptionDistribution['id']]);

		$this->assertTrue($action instanceof \ReloadAction, 'l\'adhérent n\'annule pas son absence : '.($action === NULL ? 'aucune action' : get_class($action)));
		$this->assertEquals(SubscriptionDistribution::KEPT, $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1))['status'], 'l\'annulation n\'est pas écrite');

		// Le panneau resté ouvert sur l'absence que l'adhérent vient d'annuler.
		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'SubscriptionDistribution::keep.refused'], $this->executePage('amap/subscriptionDistribution:doKeep', ['id' => $eSubscriptionDistribution['id']]), 'une absence s\'annule deux fois');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus d\'une seconde annulation laisse une transaction ouverte');
		$this->assertEquals(SubscriptionDistribution::KEPT, $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1))['status'], 'le refus d\'une seconde annulation a changé la ligne');

	}

	/**
	 * Un panneau de l'absence ouvert par son adresse, dans un nouvel onglet ou rechargé, est la page elle-même : le
	 * rechargement qui suit la pose relit cette adresse, que la pose vient de fermer, et l'adhérent lisait une page
	 * d'erreur sur une absence enregistrée. Une date que l'état ferme mène donc à la fiche d'où le panneau a été ouvert,
	 * que son adresse porte (`&origin=`) : celle du producteur, celle du collectif, et sans côté celle de l'adhérent. Un
	 * référent qui est aussi adhérent du contrat ouvre le même panneau depuis l'une ou l'autre de ses fiches, et revient
	 * à celle qu'il a quittée. Une date ouverte rend le panneau.
	 */
	public function testAClosedPanelLandsOnTheSheet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscriptionMember = $this->member($eStructureAmap, $eContract, 'Maëlle', $this->getUser($this->userEmployee), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionOther = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Gaspard'), $eProduct, $ePoint, $cDistribution);

		$eProducer = $this->producer($eContract);

		$eSubscriptionDistributionMember = $this->subscriptionLine($eSubscriptionMember, $this->nth($cDistribution, 1));
		$eSubscriptionDistributionOther = $this->subscriptionLine($eSubscriptionOther, $this->nth($cDistribution, 1));

		$open = function(int $user, string $panel, array $input): string|array {
			$this->connect($user);
			return $this->redirection('amap/subscriptionDistribution:'.$panel, $input, 'GET');
		};

		$urlMember = SubscriptionUi::urlSubscription($eStructureAmap, $eSubscriptionMember);
		$urlProducer = '/ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/souscriptions/'.$eSubscriptionOther['id'];
		$urlReferent = ProducerUi::urlSheet($eProducer).'/souscriptions/'.$eSubscriptionOther['id'];
		$urlReferentMember = ProducerUi::urlSheet($eProducer).'/souscriptions/'.$eSubscriptionMember['id'];

		$inputMember = ['id' => $eSubscriptionDistributionMember['id']];
		$inputOther = ['id' => $eSubscriptionDistributionOther['id']];

		$this->assertEquals([\ViewAction::class, NULL], $open($this->userEmployee, 'absent', $inputMember), 'une date retenue ouvre la pose');
		$this->assertEquals([\ViewAction::class, NULL], $open($this->userEmployee, 'absentNew', ['id' => $eSubscriptionMember['id']]), 'une souscription signée ouvre le bouton');
		$this->assertEquals($urlMember, $open($this->userEmployee, 'keep', $inputMember), 'une date retenue mène l\'annulation à la fiche de l\'adhérent');

		// La pose, puis la lecture que le rechargement refait sur l'adresse du panneau.
		$this->connect($this->userEmployee);
		$action = $this->executePageAction('amap/subscriptionDistribution:doAbsent', $inputMember + ['postponedTo' => $this->nth($cDistribution, 2)['id']]);
		$this->assertTrue($action instanceof \ReloadAction, 'la pose répond par un rechargement');

		$this->assertEquals($urlMember, $open($this->userEmployee, 'absent', $inputMember), 'la pose relue après le geste mène à la fiche de l\'adhérent');
		$this->assertEquals([\ViewAction::class, NULL], $open($this->userEmployee, 'keep', $inputMember), 'une date absente ouvre l\'annulation');

		$this->connect($this->userEmployee);
		$action = $this->executePageAction('amap/subscriptionDistribution:doKeep', $inputMember);
		$this->assertTrue($action instanceof \ReloadAction, 'l\'annulation répond par un rechargement');

		$this->assertEquals($urlMember, $open($this->userEmployee, 'keep', $inputMember), 'l\'annulation relue après le geste mène à la fiche de l\'adhérent');

		// Le producteur, puis le référent, sur la date de Gaspard que le producteur vient de fermer.
		$this->connect($this->userProducer);
		$this->absent($eSubscriptionDistributionOther, $this->nth($cDistribution, 2));

		$this->assertEquals($urlProducer, $open($this->userProducer, 'absent', $inputOther + ['origin' => Subscription::PRODUCER]), 'le producteur mène à sa fiche');

		$this->connect($this->userProducer);
		$this->assertTrue(str_contains($this->renderRoute($urlProducer), 'href="'.SubscriptionDistributionUi::urlKeep($eSubscriptionDistributionOther, Subscription::PRODUCER).'"'), 'la grille du producteur n\'emporte pas son côté dans le panneau');

		// Maëlle devient référente, et le producteur ouvre la pose aux référents avant le délai : sur la
		// souscription de Gaspard, elle n'est que référente. Le réglage s'écrit sur sa ligne, comme
		// `rights()` : le test pèse ce qu'il ouvre, pas le formulaire du producteur qui le pose.
		$this->connect(self::USER);
		$this->designate($eProducer, $this->getUser($this->userEmployee));

		$eProducer['absenceBy'] = new \Set([Producer::CUSTOMER, Producer::REFERENT]);
		Producer::model()->select(['absenceBy'])->update($eProducer);

		$this->assertEquals($urlReferent, $open($this->userEmployee, 'absent', $inputOther + ['origin' => Subscription::AMAP]), 'le référent mène à la fiche du collectif');

		// Sur sa propre souscription, Maëlle est adhérente et référente : la date qu'elle vient de garder
		// ferme l'annulation, et chacune de ses deux fiches la ramène à elle-même.
		$this->assertEquals($urlMember, $open($this->userEmployee, 'keep', $inputMember), 'Maëlle, depuis sa fiche d\'adhérente, n\'y revient pas');
		$this->assertEquals($urlReferentMember, $open($this->userEmployee, 'keep', $inputMember + ['origin' => Subscription::AMAP]), 'Maëlle, depuis la fiche du collectif, n\'y revient pas');

		$this->connect($this->userEmployee);
		$this->assertTrue(str_contains($this->renderRoute($urlMember), 'href="'.SubscriptionDistributionUi::urlAbsent($eSubscriptionDistributionMember).'"'), 'la grille de l\'adhérente emporte un côté dans le panneau');
		$this->assertTrue(str_contains($this->renderRoute($urlReferentMember), 'href="'.SubscriptionDistributionUi::urlAbsent($eSubscriptionDistributionMember, Subscription::AMAP).'"'), 'la grille du collectif n\'emporte pas son côté dans le panneau');
		$this->assertTrue(str_contains($this->renderRoute($urlReferentMember), 'href="'.SubscriptionDistributionUi::urlAbsentNew($eSubscriptionMember, Subscription::AMAP).'"'), 'le bouton du collectif n\'emporte pas son côté dans le panneau');

	}

	public function testTheHostFollowsTheRegime(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Oscar'), $eProduct, $ePoint, $cDistribution);

		$eDistributionOrigin = $this->nth($cDistribution, 1);

		$this->tune($eContract, ['absence' => Contract::POSTPONE]);

		$this->assertEquals('SubscriptionDistribution::postponedTo.missing', $this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $eDistributionOrigin), new Distribution())), 'R-26 : un report part sans date d\'accueil');
		$this->assertEquals('SubscriptionDistribution::postponedTo.host', $this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $eDistributionOrigin), $eDistributionOrigin)), 'le panier se reporte sur la date qu\'il quitte');

		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$this->assertEquals('SubscriptionDistribution::postponedTo.deducted', $this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $eDistributionOrigin), $this->nth($cDistribution, 2))), 'R-27 : une déduction désigne une date d\'accueil');

		// § 9 du cadrage, point 3 : la date d'accueil est encore dans son délai, antérieure ou non, et
		// jamais annulée.
		$this->tune($eContract, ['absence' => Contract::POSTPONE, 'absenceDelay' => 3]);

		$eDistributionOrigin = $this->nth($cDistribution, 2);
		$eDistributionEarlier = $this->nth($cDistribution, 1);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistributionEarlier))->modify('-2 days')->format('Y-m-d').' 10:00:00');

		$this->assertEquals('SubscriptionDistribution::postponedTo.host', $this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $eDistributionOrigin), $eDistributionEarlier)), 'le panier se reporte sur une date dont le délai est passé');

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistributionEarlier))->modify('-4 days')->format('Y-m-d').' 10:00:00');

		$eDistributionCanceled = $this->nth($cDistribution, 3);

		$this->connect(self::USER);
		$this->cancelAll(new \Collection([$eDistributionCanceled['id'] => $eDistributionCanceled]));
		$this->connect($this->userProducer);

		$this->assertEquals('SubscriptionDistribution::postponedTo.selectable', $this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $eDistributionOrigin), $eDistributionCanceled)), 'le panier se reporte sur une date annulée');

		$this->assertEquals(SubscriptionDistribution::KEPT, $this->subscriptionLine($eSubscription, $eDistributionOrigin)['status'], 'un refus a écrit l\'absence');
		$this->assertEquals(SubscriptionDistribution::KEPT, $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1))['status'], 'un refus a écrit l\'absence');

		$this->assertEquals(NULL, $this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $eDistributionOrigin), $eDistributionEarlier)), 'le panier ne se reporte pas sur une date antérieure encore dans son délai');

	}

	/**
	 * Règle 3 et R-29, puis CL-55 : la ligne quittée sort et sa vente vide s'annule, la ligne
	 * d'accueil passe à deux paniers ; l'annulation rend le panier à la date d'accueil, et la date
	 * retrouvée revient à la tâche de nuit.
	 */
	public function testThePostponementMovesTheSaleLineAndComesBack(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistributionOrigin = $this->nth($cDistribution, 1);
		$eDistributionHost = $this->nth($cDistribution, 2);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Ulysse'), $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistributionOrigin);
		SaleLib::createByDistribution($eProducer, $eDistributionHost);

		$eSaleOrigin = $this->sale($eSubscription, $eDistributionOrigin);

		$this->absent($this->subscriptionLine($eSubscription, $eDistributionOrigin), $eDistributionHost);

		$this->assertEquals([], $this->numbers($eSubscription, $eDistributionOrigin), 'la ligne de la date quittée est restée dans sa vente');
		$this->assertEquals(\selling\Sale::CANCELED, $this->preparationStatus($eSaleOrigin), 'la vente vidée de la date quittée n\'est pas annulée');
		$this->assertEquals([2.0], $this->numbers($eSubscription, $eDistributionHost), 'R-29 : le report ne s\'est pas ajouté à la ligne de la date d\'accueil');

		$this->assertEquals(0, $this->missing($eProducer, $eDistributionOrigin)->count(), 'la tâche de nuit resservirait la date quittée');

		$this->keep($this->subscriptionLine($eSubscription, $eDistributionOrigin));

		$eSubscriptionDistribution = $this->subscriptionLine($eSubscription, $eDistributionOrigin);

		$this->assertEquals(SubscriptionDistribution::KEPT, $eSubscriptionDistribution['status'], 'CL-55 : la date n\'est pas de nouveau retenue');
		$this->assertTrue($eSubscriptionDistribution['postponedTo']->empty(), 'CL-55 : la date d\'accueil est restée désignée');
		$this->assertEquals([1.0], $this->numbers($eSubscription, $eDistributionHost), 'CL-55 : la date d\'accueil a gardé le panier reporté');
		$this->assertEquals(1, $this->missing($eProducer, $eDistributionOrigin)->count(), 'la tâche de nuit ne resservira pas la date retrouvée');

	}

	public function testAKeepIsRefusedOnceTheHostIsDelivered(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistributionOrigin = $this->nth($cDistribution, 2);
		$eDistributionHost = $this->nth($cDistribution, 1);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Victor'), $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistributionHost);

		$this->absent($this->subscriptionLine($eSubscription, $eDistributionOrigin), $eDistributionHost);

		$this->updatePreparationStatus($this->sale($eSubscription, $eDistributionHost), \selling\Sale::DELIVERED);

		$this->assertEquals('SubscriptionDistribution::keep.sales', $this->refusal(fn() => $this->keep($this->subscriptionLine($eSubscription, $eDistributionOrigin))), 'CL-56 : le panier reporté déjà remis se reprend');
		$this->assertEquals([2.0], $this->numbers($eSubscription, $eDistributionHost), 'le refus a touché la vente livrée');

		// Le même refus vaut pour poser : une date dont la vente est livrée ne se quitte plus. Une autre
		// date que celle d'accueil, qui refuse l'absence pour une autre raison (`absent.hosted`).
		$eDistributionDelivered = $this->nth($cDistribution, 3);

		SaleLib::createByDistribution($eProducer, $eDistributionDelivered);
		$this->updatePreparationStatus($this->sale($eSubscription, $eDistributionDelivered), \selling\Sale::DELIVERED);

		$this->assertEquals('SubscriptionDistribution::absent.sales', $this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $eDistributionDelivered), $this->nth($cDistribution, 4))), 'une date livrée se quitte');

	}

	public function testThePanelsSayWhatHappens(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absencesMax' => 2]);

		$eSubscription = $this->member($eStructureAmap, $eContract, 'Yasmine', $this->getUser($this->userEmployee), $eProduct, $ePoint, $cDistribution);

		$eSubscriptionDistribution = $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1));

		$this->connect($this->userEmployee);

		$panel = $this->panel('absent', $eSubscriptionDistribution);

		$this->assertTrue(str_contains($panel->body, 'name="postponedTo"'), 'le report ne propose aucune date d\'accueil');
		$this->assertFalse(str_contains($panel->body, 'value="'.$this->nth($cDistribution, 1)['id'].'"'), 'la date quittée est proposée pour l\'accueil');

		$this->absent($eSubscriptionDistribution, $this->nth($cDistribution, 2));
		$this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 3)), $this->nth($cDistribution, 4));

		$panel = $this->panel('absent', $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 5)));

		$this->assertFalse(str_contains($panel->body, '<form'), 'le panneau propose une absence que le compte refusera');

		// La fiche ouvre les panneaux depuis ses jetons, et seulement là où le geste passe : les deux
		// absences posées, plus aucune date n'ouvre la pose (G10-09), et chacune s'annule.
		$html = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE);

		$this->assertFalse(str_contains($html, SubscriptionDistributionUi::urlAbsent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 5)))), 'la fiche ouvre la pose d\'une absence que le compte refusera');
		$this->assertTrue(str_contains($html, SubscriptionDistributionUi::urlKeep($eSubscriptionDistribution)), 'la fiche n\'ouvre pas l\'annulation d\'une absence');

	}

	/**
	 * Point 14 : les deux panneaux de pose disent la permanence tenue aux dates de l'absence, que la pose ne
	 * retire pas. Ils lisent les inscriptions des deux fiches de la souscription sur ces dates, et rien que
	 * ce que `Volunteer::canRead()` ouvre au lecteur : l'adhérent lit la sienne, ni celle de l'autre fiche
	 * ni celle d'un voisin, le producteur aucune, le référent celles des deux fiches. Le délai et
	 * le mode d'inscription arrivent au panneau, qui en tire sa phrase.
	 */
	public function testThePanelsReadTheDutiesOfTheDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$this->dutyFeature($eStructureAmap, ['duties']);

		$eSubscription = $this->member($eStructureAmap, $eContract, 'Nadia', $this->getUser($this->userEmployee), $eProduct, $ePoint, $cDistribution);

		$eCustomerSecond = $this->customer($eStructureAmap, 'Odile');
		$eSubscription['customerSecond'] = $eCustomerSecond;
		SubscriptionLib::update($eSubscription, ['customerSecond']);

		$eCustomerOther = $this->customer($eStructureAmap, 'Anatole');

		$eDutyFirst = $this->dutyOn($this->nth($cDistribution, 1));
		$eDutySecond = $this->dutyOn($this->nth($cDistribution, 2));
		$eDutyLater = $this->dutyOn($this->nth($cDistribution, 5));

		$eVolunteerFirst = $this->volunteer($eDutyFirst, $eSubscription['customer']);
		$eVolunteerSecond = $this->volunteer($eDutySecond, $eSubscription['customer']);
		$eVolunteerOdile = $this->volunteer($eDutyFirst, $eCustomerSecond);
		$this->volunteer($eDutyFirst, $eCustomerOther);

		$eSubscriptionDistribution = $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1));

		$this->connect($this->userEmployee);

		$data = $this->panelData('absent', $eSubscriptionDistribution['id']);

		$this->assertEquals([$eSubscription['customer']['id']], $data->e['ccVolunteer']->getKeys(), 'l\'adhérent lit une autre permanence que la sienne');
		$this->assertEquals([$eVolunteerFirst['id']], $data->e['ccVolunteer'][$eSubscription['customer']['id']]->getKeys(), 'le panneau d\'une date lit la permanence d\'une autre date');
		$this->assertTrue($data->e['ccVolunteer'][$eSubscription['customer']['id']]->first()['mine'], 'la permanence de l\'adhérent ne lui est pas adressée');
		$this->assertTrue($data->e['ccVolunteer'][$eSubscription['customer']['id']]->first()['signupOpen'], 'le terme est donné passé sans délai réglé');
		$this->assertEquals(Configuration::FREE, $data->dutyMode, 'le mode d\'inscription n\'arrive pas au panneau');

		$data = $this->panelData('absentNew', $eSubscription['id']);

		$this->assertEquals([$eVolunteerFirst['id'], $eVolunteerSecond['id']], $data->eSubscriptionDistribution['ccVolunteer'][$eSubscription['customer']['id']]->getKeys(), 'le panneau du bouton ne lit pas les permanences des dates qu\'il propose');

		// Le poste de la cinquième date sort dès qu'elle n'est plus proposée : l'absence posée la retire.
		$this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 5)), $this->nth($cDistribution, 6));
		$this->volunteer($eDutyLater, $eSubscription['customer']);

		$data = $this->panelData('absentNew', $eSubscription['id']);

		$this->assertEquals([$eVolunteerFirst['id'], $eVolunteerSecond['id']], $data->eSubscriptionDistribution['ccVolunteer'][$eSubscription['customer']['id']]->getKeys(), 'le panneau du bouton lit la permanence d\'une date qu\'il ne propose pas');

		// Le terme passé et le bureau qui tient la liste arrivent tels quels à la phrase.
		$this->connect(self::USER);
		$this->dutySignup($eStructureAmap, Configuration::OFFICE, 60);
		$this->connect($this->userEmployee);

		$data = $this->panelData('absent', $eSubscriptionDistribution['id']);

		$this->assertFalse($data->e['ccVolunteer'][$eSubscription['customer']['id']]->first()['signupOpen'], 'le terme passé est donné ouvert');
		$this->assertEquals(Configuration::OFFICE, $data->dutyMode, 'le bureau qui tient la liste n\'arrive pas au panneau');

		$this->connect($this->userProducer);

		$this->assertEquals(0, $this->panelData('absent', $eSubscriptionDistribution['id'])->e['ccVolunteer']->count(), 'le producteur lit les permanences des adhérents');

		// L'adhérent devenu référent de son producteur lit toute la souscription : la sienne d'abord, à lui
		// adressée, puis celle de la seconde fiche, jamais celle du voisin.
		$this->connect(self::USER);
		$this->designate($eContract['producer'], $this->getUser($this->userEmployee));
		$this->connect($this->userEmployee);

		$ccVolunteer = $this->panelData('absent', $eSubscriptionDistribution['id'])->e['ccVolunteer'];

		$this->assertEquals([$eSubscription['customer']['id'], $eCustomerSecond['id']], $ccVolunteer->getKeys(), 'le référent ne lit pas les permanences des deux fiches de la souscription dans l\'ordre, ou lit celle d\'un voisin');
		$this->assertEquals([$eVolunteerOdile['id']], $ccVolunteer[$eCustomerSecond['id']]->getKeys(), 'le référent ne lit pas la permanence de la seconde fiche');
		$this->assertTrue($ccVolunteer[$eSubscription['customer']['id']]->first()['mine'], 'la permanence du référent ne lui est plus adressée');
		$this->assertFalse($ccVolunteer[$eCustomerSecond['id']]->first()['mine'], 'la permanence de la seconde fiche est adressée au référent');

		$this->connect(self::USER);
		$this->dutyFeature($eStructureAmap, []);
		$this->connect($this->userEmployee);

		$this->assertEquals(0, $this->panelData('absent', $eSubscriptionDistribution['id'])->e['ccVolunteer']->count(), 'une AMAP qui a éteint les permanences les dit encore');

	}

	/** Les fonctionnalités de l'AMAP, posées hors interrupteur, que `FeatureTest` éprouve. */
	private function dutyFeature(\structure\Structure $eStructureAmap, array $features): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		// `ConfigurationLib::getByStructure()` mémoïse par structure : sans purge, la page lirait la liste d'avant.
		$this->forgetSeed();

	}

	/** Les deux réglages d'inscription, posés hors formulaire, que `VolunteerTest` éprouve. */
	private function dutySignup(\structure\Structure $eStructureAmap, string $dutyMode, ?int $dutySignupDays): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['dutyMode'] = $dutyMode;
		$eConfiguration['dutySignupDays'] = $dutySignupDays;

		ConfigurationLib::update($eConfiguration, ['dutyMode', 'dutySignupDays']);

		$this->forgetSeed();

	}

	private function dutyOn(Distribution $eDistribution): Duty {

		$eDuty = new Duty([
			'distribution' => $eDistribution,
			'name' => 'zzTest Accueil',
			'places' => 3
		]);

		DutyLib::create($eDuty);

		return DutyLib::getById($eDuty['id']);

	}

	/** L'inscription posée par le Lib : `VolunteerTest` éprouve le geste qui l'écrit. */
	private function volunteer(Duty $eDuty, \selling\Customer $eCustomer): Volunteer {

		$eVolunteer = VolunteerLib::getNew($eDuty);
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

		return $eVolunteer;

	}

	/**
	 * Point 1 : le bouton est sur la fiche du producteur, et sur chaque date à venir de « Mes distributions » chez l'adhérent, qui n'a plus de bouton de titre. Ni le bureau ni
	 * l'adhérent que le producteur n'a pas coché ne le voient. La page refuse le bureau à la même porte.
	 */
	public function testTheButtonSitsBesideTheGridForWhoMayPost(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eSubscription = $this->member($eStructureAmap, $eContract, 'Maëlle', $this->getUser($this->userEmployee), $eProduct, $ePoint, $cDistribution);
		$eProducer = $this->producer($eContract);

		$button = fn(bool $forProducer) => match($forProducer) {
			TRUE => 'href="'.SubscriptionDistributionUi::urlAbsentNew($eSubscription, Subscription::PRODUCER).'"',
			FALSE => 'href="'.SubscriptionDistributionUi::urlAbsent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1))).'"'
		};

		$cases = [
			// acteur, compte, absenceBy, fiche du producteur, bouton attendu
			['adhérent', $this->userEmployee, [Producer::CUSTOMER], FALSE, TRUE],
			['producteur', $this->userProducer, [Producer::CUSTOMER], TRUE, TRUE],
			['producteur sans aucune case', $this->userProducer, [], TRUE, TRUE],
			['adhérent sans aucune case', $this->userEmployee, [], FALSE, FALSE],
			['bureau', self::USER, [Producer::CUSTOMER, Producer::REFERENT], TRUE, FALSE]
		];

		foreach($cases as [$actor, $user, $absenceBy, $forProducer, $expected]) {

			// Le réglage écrit sur sa ligne, comme `rights()` : ce test pèse ce qu'il ouvre.
			$eProducer['absenceBy'] = new \Set($absenceBy);
			Producer::model()->select(['absenceBy'])->update($eProducer);

			$this->connect($user);

			$html = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), $forProducer);

			$this->assertEquals($expected, str_contains($html, $button($forProducer)), $actor.' : bouton de la pose d\'une absence');
			$this->assertEquals($expected and $forProducer, str_contains($html, SubscriptionDistributionUi::urlAbsentNew($eSubscription)), $actor.' : bouton du titre');

		}

		$this->connect(self::USER);

		$this->assertEquals([\NotAllowedAction::class, 'canAbsent'], $this->executePage('amap/subscriptionDistribution:absentNew', ['id' => $eSubscription['id']], 'GET'), 'le bureau ouvre le panneau du bouton');

	}

	/**
	 * Point 2 : chez l'adhérent, chaque date à venir ouvre la pose d'une absence, celle qui accueille
	 * le report comprise, et l'absence posée s'annule ; une date livrée, une absence verrouillée, une
	 * date que le réglage ferme à l'adhérent et le brouillon, qui ne livre rien, n'ouvrent aucun
	 * geste. Chez le producteur, les jetons mènent aux mêmes gestes.
	 */
	public function testTheExpectedDatesAreFilled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absence' => Contract::POSTPONE, 'absenceDelay' => 0]);

		$eSubscription = $this->member($eStructureAmap, $eContract, 'Lison', $this->getUser($this->userEmployee), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionDraft = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Brune'), $eProduct, $ePoint, $cDistribution->getIds()));

		$this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 2)), $this->nth($cDistribution, 3));

		$this->connect($this->userEmployee);

		// La fiche du producteur passe son côté aux gestes, celle de l'adhérent aucun.
		$urlAbsent = fn(int $position, ?string $side = NULL) => 'href="'.SubscriptionDistributionUi::urlAbsent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, $position)), $side).'"';
		$urlKeep = fn(int $position, ?string $side = NULL) => 'href="'.SubscriptionDistributionUi::urlKeep($this->subscriptionLine($eSubscription, $this->nth($cDistribution, $position)), $side).'"';

		// Les gestes de l'adhérent : la date à venir, celle qui accueille le report et l'absence qu'on
		// peut annuler.
		$html = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE);

		$this->assertTrue(str_contains($html, $urlAbsent(1)), 'la date à venir n\'ouvre pas la pose d\'une absence');
		$this->assertTrue(str_contains($html, $urlAbsent(3)), 'la date qui accueille le report n\'ouvre pas la pose d\'une absence');
		$this->assertTrue(str_contains($html, $urlKeep(2)), 'l\'absence qu\'on peut annuler ne s\'annule pas');

		// Les jetons du producteur.
		$this->connect($this->userProducer);

		$html = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE);

		$this->assertTrue(str_contains($html, $urlAbsent(1, Subscription::PRODUCER)), 'le jeton de la date à venir n\'ouvre pas la pose d\'une absence');
		$this->assertTrue(str_contains($html, $urlAbsent(3, Subscription::PRODUCER)), 'le jeton de la date qui accueille le report n\'ouvre pas la pose d\'une absence');
		$this->assertTrue(str_contains($html, $urlKeep(2, Subscription::PRODUCER)), 'le jeton de l\'absence qu\'on peut annuler ne s\'annule pas');

		$this->connect($this->userEmployee);

		// Les lignes sans geste : la date à venir, la livrée, l'absente. L'horloge passe la première
		// date, et le réglage retire à l'adhérent le droit de poser.
		$eProducer = $this->producer($eContract);
		$eProducer['absenceBy'] = new \Set();
		Producer::model()->select(['absenceBy'])->update($eProducer);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($this->nth($cDistribution, 1)))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$html = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE);

		$this->assertFalse(str_contains($html, $urlAbsent(1)), 'la date passée ouvre encore un geste');
		$this->assertFalse(str_contains($html, $urlKeep(2)), 'l\'absence verrouillée s\'annule encore');
		$this->assertFalse(str_contains($html, $urlAbsent(4)), 'la date à venir verrouillée ouvre encore un geste');

		$htmlDraft = $this->subscriptionRecord(SubscriptionLib::getById($eSubscriptionDraft['id']), FALSE);

		$this->assertFalse(str_contains($htmlDraft, '/amap/subscriptionDistribution:absent?') or str_contains($htmlDraft, '/amap/subscriptionDistribution:keep?'), 'le brouillon ouvre un geste');

	}

	public function testTheRecordWritesTheYearOnTheDatesOfTheNextYear(): void {
		$this->assertRecordYear('2026-10-20 10:00:00', [FALSE, TRUE]);
	}

	public function testTheRecordWritesTheYearOnEveryDateOfTheNextYear(): void {
		$this->assertRecordYear('2026-12-10 10:00:00', [TRUE, TRUE]);
	}

	/**
	 * L'année sur « Mes distributions », de chaque côté du 1er janvier : une
	 * date qui ne tombe pas l'année en cours la porte, les autres non. Le décor pose ses dates à trente
	 * jours du jour du test, l'horloge est donc figée pour que ses dates tombent d'un côté puis de
	 * l'autre. `$bounds` dit si la première et la dernière date de la fiche portent leur année.
	 */
	private function assertRecordYear(string $now, array $bounds): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock($now);

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->assertTrue($this->isWithYear($this->getDeliveryDate($cDistribution->last())), 'la dernière date du décor tombe l\'année en cours, le contrôle ne mesure rien');

		$this->tune($eContract, ['absence' => Contract::POSTPONE, 'absenceDelay' => 0]);

		$eSubscription = $this->member($eStructureAmap, $eContract, 'Maud', $this->getUser($this->userEmployee), $eProduct, $ePoint, $cDistribution);

		$this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1)), $this->nth($cDistribution, 2));

		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/souscriptions/'.$eSubscription['id']);

		$withYear = [];

		foreach($data->cSubscriptionDistribution as $eSubscriptionDistribution) {

			foreach([$eSubscriptionDistribution['distribution'], $eSubscriptionDistribution['postponedTo']] as $eDistribution) {

				if($eDistribution->notEmpty()) {
					$withYear[$eDistribution['shopDate']['deliveryDate']] = $eDistribution['withYear'];
				}

			}

		}

		ksort($withYear);

		$this->assertEquals($bounds, [reset($withYear), end($withYear)], 'la première et la dernière date de la fiche ne portent pas leur année comme leur année le demande');

		foreach($withYear as $date => $value) {
			$this->assertEquals($this->isWithYear($date), $value, 'la date du '.$date.' ne suit pas la règle de l\'année en cours');
		}

	}

	/**
	 * Point 12 : un contrat qui ne permet aucune absence n'en laisse aucune à poser, et la pose
	 * se refuserait quel que soit qui la tente. La page de l'adhérent ne pose donc aucun geste
	 * d'absence, sa liste n'a plus de « Je ne viendrai pas », les jetons du producteur ne mènent plus
	 * au panneau, et ce panneau, ouvert par son adresse, n'ouvre aucun formulaire. Une absence laissée rend le
	 * bouton ; posée, elle le retire des autres dates, sa ligne gardant « Annuler l'absence ». Le
	 * bouton de la fiche posté malgré tout répond par le compte (`absent.exhausted`).
	 */
	public function testNoAbsenceLeftOpensNoGesture(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absence' => Contract::DEDUCT, 'absenceDelay' => 0, 'absencesMax' => 0]);

		$eSubscription = $this->member($eStructureAmap, $eContract, 'Nadège', $this->getUser($this->userEmployee), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionDistribution = $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1));

		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/souscriptions/'.$eSubscription['id']);

		$this->assertEquals(0, $data->absencesAllowed, 'décor : le contrat laisse une absence');
		$this->assertTrue($data->eSubscription['cSubscriptionDistributionMember']->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['gesture'] !== NULL)->empty(), 'la page de l\'adhérent pose un geste sur une souscription sans absence possible');

		$html = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE);

		$this->assertFalse(str_contains($html, '/amap/subscriptionDistribution:absent?'), 'la liste propose une absence que le compte refusera');
		$this->assertFalse(str_contains($html, SubscriptionDistributionUi::urlAbsent($eSubscriptionDistribution)), 'la liste mène au panneau d\'absence');

		$panel = $this->panel('absent', $eSubscriptionDistribution);

		$this->assertFalse(str_contains($panel->body, '<form'), 'le panneau ouvert par son adresse propose une absence');

		// Le bouton de la fiche, posté quand même (onglet resté ouvert, POST forgé) : le refus est celui
		// du compte, pas celui de la date.
		$postNew = fn() => $this->executePage('amap/subscriptionDistribution:doAbsentNew', [
			'id' => $eSubscription['id'],
			'distribution' => (string)$this->nth($cDistribution, 3)['id'],
			'postponedTo' => ''
		]);

		$this->assertEquals([\FailAction::class, 'SubscriptionDistribution::absent.exhausted'], $postNew(), 'le bouton posté sur une souscription sans absence possible ne dit pas que le compte la refuse');

		$this->connect($this->userProducer);

		$this->assertFalse(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE), SubscriptionDistributionUi::urlAbsent($eSubscriptionDistribution)), 'les jetons du producteur mènent au panneau d\'absence');

		// Le témoin : une absence laissée rouvre le bouton sur la même ligne.
		$this->tune($eContract, ['absencesMax' => 1]);

		$this->connect($this->userEmployee);

		$this->assertTrue(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE), SubscriptionDistributionUi::urlAbsent($eSubscriptionDistribution)), 'témoin : une absence laissée n\'ouvre plus le bouton');

		// La seule absence permise, posée : les autres dates n'ouvrent plus la pose, sa ligne s'annule.
		$eSubscriptionDistributionAbsent = $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 2));
		$this->absent($eSubscriptionDistributionAbsent, new Distribution());

		$html = $this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE);

		$this->assertFalse(str_contains($html, '/amap/subscriptionDistribution:absent?'), 'la liste propose une absence au-delà de celles que permet le contrat');
		$this->assertTrue(str_contains($html, SubscriptionDistributionUi::urlKeep($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 2)))), 'l\'absence posée ne s\'annule plus');

		$this->assertEquals([\FailAction::class, 'SubscriptionDistribution::absent.exhausted'], $postNew(), 'le bouton posté au-delà du compte ne dit pas que l\'absence permise est posée');
		$this->assertEquals(SubscriptionDistribution::KEPT, $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 3))['status'], 'le bouton posté au-delà du compte pose l\'absence');

		$this->connect($this->userProducer);

		$this->assertFalse(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), TRUE), SubscriptionDistributionUi::urlAbsent($eSubscriptionDistribution)), 'les jetons du producteur proposent une absence au-delà du compte');

		// L'annuler rend la place.
		$this->keep($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 2)));

		$this->connect($this->userEmployee);

		$this->assertTrue(str_contains($this->subscriptionRecord(SubscriptionLib::getById($eSubscription['id']), FALSE), SubscriptionDistributionUi::urlAbsent($eSubscriptionDistribution)), 'l\'absence annulée ne rend pas le bouton');

	}

	/**
	 * Point 3 : le panneau du bouton demande d'abord la date manquée, sans en choisir une, et refuse
	 * par `build()`, chaque refus avec son message. Le panneau d'un jeton, lui, a déjà sa date.
	 */
	public function testTheButtonPanelAsksForTheMissedDateFirst(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absence' => Contract::POSTPONE, 'absenceDelay' => 0]);

		$eSubscription = $this->member($eStructureAmap, $eContract, 'Anouk', $this->getUser($this->userEmployee), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userEmployee);

		$panel = $this->panelNew($eSubscription);

		$this->assertTrue(str_contains($panel->body, 'name="distribution"'), 'le panneau ne demande pas la date manquée');
		$this->assertEquals(0, preg_match('/<option value="[0-9]+"[^>]*selected/', $panel->body), 'une date est choisie d\'office');
		$this->assertTrue(str_contains($panel->body, 'value="'.$this->nth($cDistribution, 1)['id'].'"'), 'une date retenue à venir n\'est pas proposée');

		$this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1)), $this->nth($cDistribution, 2));

		$input = fn(string $distribution, Distribution $eDistributionHost) => [
			'id' => $eSubscription['id'],
			'distribution' => $distribution,
			'postponedTo' => (string)$eDistributionHost['id']
		];

		$this->assertEquals([\FailAction::class, 'SubscriptionDistribution::distribution.check'], $this->executePage('amap/subscriptionDistribution:doAbsentNew', $input('', $this->nth($cDistribution, 4))), 'le panneau part sans date manquée');
		$this->assertEquals([\FailAction::class, 'SubscriptionDistribution::distribution.absentable'], $this->executePage('amap/subscriptionDistribution:doAbsentNew', $input((string)$this->nth($cDistribution, 1)['id'], $this->nth($cDistribution, 4))), 'une date déjà absente reçoit une seconde absence');

		foreach(['SubscriptionDistribution::distribution.check', 'SubscriptionDistribution::distribution.absentable'] as $fail) {
			$this->assertDiffer(NULL, AlertUi::getError($fail), $fail.' n\'a pas de message, le refus partirait sans un mot');
		}

		$action = $this->executePageAction('amap/subscriptionDistribution:doAbsentNew', $input((string)$this->nth($cDistribution, 3)['id'], $this->nth($cDistribution, 4)));

		$this->assertTrue($action instanceof \ReloadAction, 'l\'adhérent ne pose pas son absence depuis le bouton : '.($action === NULL ? 'aucune action' : get_class($action)));

		$eSubscriptionDistribution = $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 3));

		$this->assertEquals(SubscriptionDistribution::ABSENT, $eSubscriptionDistribution['status'], 'l\'absence choisie n\'est pas écrite');
		$this->assertEquals($this->nth($cDistribution, 4)['id'], $eSubscriptionDistribution['postponedTo']['id'], 'le report n\'est pas écrit');

		// Le jeton ouvre le panneau de sa date, qu'il ne redemande pas.
		$eSubscriptionDistribution = $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 5));

		$panel = $this->panel('absent', $eSubscriptionDistribution);

		$this->assertFalse(str_contains($panel->body, 'name="distribution"'), 'le panneau d\'un jeton redemande sa date');

	}

	/**
	 * Le panneau du bouton resté ouvert : la page ne juge que le droit, et ce qui a changé depuis
	 * l'ouverture revient en alerte, sans transaction laissée ouverte. Le refus de l'état de la ligne,
	 * jugé sous le verrou d'`absent()`, et celui de la souscription, jugé par `absentNew()` avant tout
	 * verrou.
	 */
	public function testAStaleButtonPanelSaysWhatChanged(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absence' => Contract::DEDUCT, 'absenceDelay' => 0]);

		$eSubscription = $this->member($eStructureAmap, $eContract, 'Ysée', $this->getUser($this->userEmployee), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userEmployee);

		$input = fn(Distribution $eDistribution, Distribution $eDistributionHost) => [
			'id' => $eSubscription['id'],
			'distribution' => (string)$eDistribution['id'],
			'postponedTo' => (string)$eDistributionHost['id']
		];

		// Le contrat est passé à la déduction depuis l'ouverture du panneau : la date d'accueil choisie
		// est refusée dans `absent()`, qui referme sa transaction.
		$states = \ModuleModel::getTransactionStates();

		$this->assertEquals([\FailAction::class, 'SubscriptionDistribution::postponedTo.deducted'], $this->executePage('amap/subscriptionDistribution:doAbsentNew', $input($this->nth($cDistribution, 1), $this->nth($cDistribution, 2))), 'le bouton reporte sur un contrat qui déduit');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus d\'absent() par le bouton laisse une transaction ouverte');
		$this->assertEquals(SubscriptionDistribution::KEPT, $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1))['status'], 'le refus a écrit l\'absence');

		$this->tune($eContract, ['absence' => Contract::POSTPONE]);

		$action = $this->executePageAction('amap/subscriptionDistribution:doAbsentNew', $input($this->nth($cDistribution, 1), $this->nth($cDistribution, 2)));

		$this->assertTrue($action instanceof \ReloadAction, 'l\'adhérent ne pose pas son absence depuis le bouton : '.($action === NULL ? 'aucune action' : get_class($action)));
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'l\'absence posée par le bouton laisse une transaction ouverte');
		$this->assertEquals(SubscriptionDistribution::ABSENT, $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1))['status'], 'l\'absence choisie n\'est pas écrite');

		// La souscription annulée depuis l'ouverture du panneau.
		Subscription::model()->update($eSubscription, ['status' => Subscription::CANCELED]);

		$this->assertEquals([\FailAction::class, 'SubscriptionDistribution::absent.refused'], $this->executePage('amap/subscriptionDistribution:doAbsentNew', $input($this->nth($cDistribution, 3), $this->nth($cDistribution, 4))), 'le bouton pose une absence sur une souscription annulée');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'le refus du bouton sur une souscription annulée laisse une transaction ouverte');
		$this->assertEquals(SubscriptionDistribution::KEPT, $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 3))['status'], 'le refus a écrit l\'absence sur une souscription annulée');

	}

	/**
	 * Point 4 : quand aucune date n'accepte d'absence, le bouton ouvre un panneau sans formulaire voué
	 * au refus. Le refus est celui de l'acteur : le délai qui ferme tout à l'adhérent laisse le
	 * formulaire au producteur.
	 */
	public function testTheButtonPanelSaysWhyNothingPasses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// En déduction d'abord : un report demande en plus une date d'accueil dans son propre délai,
		// qui fermerait aussi le panneau du producteur et masquerait ce que le délai change.
		$this->tune($eContract, ['absence' => Contract::DEDUCT, 'absenceDelay' => 0, 'absencesMax' => 1]);

		$eSubscription = $this->member($eStructureAmap, $eContract, 'Côme', $this->getUser($this->userEmployee), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userEmployee);

		$this->assertTrue(str_contains($this->panelNew($eSubscription)->body, '<form'), 'le panneau ne propose rien alors qu\'une absence reste à poser');

		// Le plus long délai de prévenance que le schéma accepte, qui couvre la saison du décor : tout
		// est fermé à l'adhérent, rien au producteur.
		$absenceDelay = Contract::model()->getPropertyRange('absenceDelay')[1];
		$deliveryDateLast = $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1));

		$this->assertTrue(
			new \DateTimeImmutable($deliveryDateLast)->modify('-'.$absenceDelay.' days')->format('Y-m-d') < \Clock::date(),
			'la saison dépasse le plus long délai de prévenance, le refus suivant ne prouverait rien'
		);

		$this->tune($eContract, ['absenceDelay' => $absenceDelay]);

		$panel = $this->panelNew($eSubscription);

		$this->assertFalse(str_contains($panel->body, '<form'), 'le panneau propose à l\'adhérent une date dans le délai');

		$this->connect($this->userProducer);

		$this->assertTrue(str_contains($this->panelNew($eSubscription)->body, '<form'), 'le délai ferme le panneau au producteur');

		// La seule absence permise, posée.
		$this->tune($eContract, ['absenceDelay' => 0]);
		$this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 1)), new Distribution());

		$this->connect($this->userEmployee);

		$panel = $this->panelNew($eSubscription);

		$this->assertFalse(str_contains($panel->body, '<form'), 'le panneau propose une absence que le compte refusera');

		// En report, le jour de la dernière date, qu'aucune autre ne peut plus accueillir, puis le
		// lendemain.
		$this->tune($eContract, ['absence' => Contract::POSTPONE, 'absencesMax' => NULL]);
		$this->connect($this->userProducer);

		$this->setClock($deliveryDateLast.' 10:00:00');

		$panel = $this->panelNew($eSubscription);

		$this->assertFalse(str_contains($panel->body, '<form'), 'le panneau propose un report sans date pour l\'accueillir');

		$this->setClock(new \DateTimeImmutable($deliveryDateLast)->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$panel = $this->panelNew($eSubscription);

		$this->assertFalse(str_contains($panel->body, '<form'), 'le panneau propose une date passée');

	}

	/** D1 : une date où l'adhérent est absent n'accueille jamais un report, ni dans les listes ni au geste. */
	public function testAnAbsentDateNeverHostsAPostponement(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absence' => Contract::POSTPONE, 'absenceDelay' => 0]);

		$eSubscription = $this->member($eStructureAmap, $eContract, 'Ysé', $this->getUser($this->userEmployee), $eProduct, $ePoint, $cDistribution);

		$eDistributionAbsent = $this->nth($cDistribution, 1);

		$this->absent($this->subscriptionLine($eSubscription, $eDistributionAbsent), $this->nth($cDistribution, 2));

		$this->connect($this->userEmployee);

		$option = 'value="'.$eDistributionAbsent['id'].'"';

		$this->assertFalse(str_contains($this->panel('absent', $this->subscriptionLine($eSubscription, $this->nth($cDistribution, 3)))->body, $option), 'le panneau d\'un jeton propose une date absente pour l\'accueil');

		$panel = $this->panelNew($eSubscription);

		$this->assertTrue(str_contains($panel->body, 'name="postponedTo"'), 'le panneau du bouton ne propose aucun accueil, l\'assertion suivante ne prouverait rien');

		$hosts = substr($panel->body, strpos($panel->body, 'name="postponedTo"'));

		$this->assertFalse(str_contains($hosts, $option), 'le panneau du bouton propose une date absente pour l\'accueil');

		$this->assertEquals(
			'SubscriptionDistribution::postponedTo.host',
			$this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $this->nth($cDistribution, 3)), $eDistributionAbsent)),
			'le geste reporte un panier sur une date où l\'adhérent est absent'
		);

	}

	/**
	 * D2 : une date qui accueille un report refuse l'absence tant que celle d'origine tient. Son jeton
	 * le dit, son panneau n'ouvre aucun formulaire, le bouton ne la propose pas, et le geste
	 * la refuse avec son message ; l'origine annulée, l'absence passe.
	 */
	public function testAHostDateRefusesAnAbsenceUntilTheOriginIsKept(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		// `period()` part du jour. Figée en juin, la saison tient dans une année, et ses dates s'écrivent
		// sans l'année que le jour d'origine cherché plus bas ne porte pas.
		$this->setClock('2026-06-01 10:00:00');

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absence' => Contract::POSTPONE, 'absenceDelay' => 0]);

		$eSubscription = $this->member($eStructureAmap, $eContract, 'Jade', $this->getUser($this->userEmployee), $eProduct, $ePoint, $cDistribution);

		$eDistributionOrigin = $this->nth($cDistribution, 1);
		$eDistributionHost = $this->nth($cDistribution, 2);

		$this->absent($this->subscriptionLine($eSubscription, $eDistributionOrigin), $eDistributionHost);

		$this->connect($this->userEmployee);

		$this->assertEquals($eDistributionHost['id'], $this->subscriptionLine($eSubscription, $eDistributionOrigin)['postponedTo']['id'], 'la date d\'accueil ne dit pas d\'où vient le panier');

		$panel = $this->panel('absent', $this->subscriptionLine($eSubscription, $eDistributionHost));

		$this->assertFalse(str_contains($panel->body, '<form'), 'le panneau de la date d\'accueil propose une absence');

		$panel = $this->panelNew($eSubscription);

		$this->assertTrue(str_contains($panel->body, 'name="distribution"'), 'le panneau du bouton ne propose aucune date, l\'assertion suivante ne prouverait rien');

		$missed = substr($panel->body, 0, strpos($panel->body, 'name="postponedTo"'));

		$this->assertFalse(str_contains($missed, 'value="'.$eDistributionHost['id'].'"'), 'le bouton propose la date d\'accueil comme distribution manquée');

		$this->assertEquals(
			'SubscriptionDistribution::absent.hosted',
			$this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $eDistributionHost), $this->nth($cDistribution, 4))),
			'le geste pose une absence sur une date qui accueille un panier reporté'
		);

		// L'année et le sens du report sont posés par `SubscriptionDistributionLib::absent()` avant le
		// refus (`prepareHosting()`), que le test court-circuite ici. Le panier va du deuxième au
		// troisième jeudi : il est reporté.
		$eSubscriptionDistributionOrigin = $this->subscriptionLine($eSubscription, $eDistributionOrigin);
		SubscriptionDistributionLib::fillWithYear(new \Collection([$eSubscriptionDistributionOrigin]));
		$eSubscriptionDistributionOrigin['advanced'] = FALSE;

		$this->assertDiffer(NULL, AlertUi::getError('SubscriptionDistribution::absent.hosted', [$eSubscriptionDistributionOrigin]), 'le refus part sans un mot');

		$this->keep($this->subscriptionLine($eSubscription, $eDistributionOrigin));

		$this->assertEquals(NULL, $this->refusal(fn() => $this->absent($this->subscriptionLine($eSubscription, $eDistributionHost), $this->nth($cDistribution, 4))), 'l\'origine annulée, la date d\'accueil refuse encore l\'absence');
		$this->assertEquals(SubscriptionDistribution::ABSENT, $this->subscriptionLine($eSubscription, $eDistributionHost)['status'], 'l\'absence n\'est pas écrite');

	}

	/**
	 * Les deux lectures de la même ligne tiennent lieu des deux requêtes : chacune a passé
	 * `acceptAbsent()` à la porte de la page, sur la ligne retenue, avant que l'autre n'écrive.
	 */
	public function testASecondAbsenceOnTheSameDateIsRefusedUnderTheLock(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistributionOrigin = $this->nth($cDistribution, 1);
		$eDistributionHost = $this->nth($cDistribution, 2);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Wanda'), $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistributionOrigin);
		SaleLib::createByDistribution($eProducer, $eDistributionHost);

		$eSubscriptionDistributionFirst = $this->subscriptionLine($eSubscription, $eDistributionOrigin);
		$eSubscriptionDistributionSecond = $this->subscriptionLine($eSubscription, $eDistributionOrigin);

		if($this->assertDecorPresent($eSubscriptionDistributionSecond->acceptAbsent(), 'une date retenue qui accepte l\'absence, sans quoi le refus ne prouverait rien') === FALSE) {
			return;
		}

		$depth = $this->getTransactionDepth();

		$this->assertEquals(NULL, $this->refusal(fn() => $this->absent($eSubscriptionDistributionFirst, $eDistributionHost)), 'la première absence est refusée');
		$this->assertEquals('SubscriptionDistribution::absent.refused', $this->refusal(fn() => $this->absent($eSubscriptionDistributionSecond, $eDistributionHost)), 'la seconde absence passe sur une date déjà quittée');
		$this->assertEquals($depth, $this->getTransactionDepth(), 'le refus laisse sa transaction ouverte');

		$this->assertEquals([], $this->numbers($eSubscription, $eDistributionOrigin), 'la ligne de la date quittée est restée dans sa vente');
		$this->assertEquals([2.0], $this->numbers($eSubscription, $eDistributionHost), 'le report s\'est ajouté deux fois à la date d\'accueil');
		$this->assertEquals(1, SubscriptionDistributionLib::countBySubscription($eSubscription)[SubscriptionDistribution::ABSENT], 'le compte des absences a monté deux fois');

		// L'annulation, sur les deux mêmes lectures de la ligne absente.
		$eSubscriptionDistributionFirst = $this->subscriptionLine($eSubscription, $eDistributionOrigin);
		$eSubscriptionDistributionSecond = $this->subscriptionLine($eSubscription, $eDistributionOrigin);

		$this->assertEquals(NULL, $this->refusal(fn() => $this->keep($eSubscriptionDistributionFirst)), 'la première annulation est refusée');
		$this->assertEquals('SubscriptionDistribution::keep.refused', $this->refusal(fn() => $this->keep($eSubscriptionDistributionSecond)), 'la seconde annulation passe sur une date déjà retenue');
		$this->assertEquals($depth, $this->getTransactionDepth(), 'le refus de l\'annulation laisse sa transaction ouverte');

		$this->assertEquals([1.0], $this->numbers($eSubscription, $eDistributionHost), 'le report est sorti deux fois de la date d\'accueil');
		$this->assertEquals(0, SubscriptionDistributionLib::countBySubscription($eSubscription)[SubscriptionDistribution::ABSENT], 'le compte des absences est descendu deux fois');

		$this->assertDiffer(NULL, AlertUi::getError('SubscriptionDistribution::absent.refused'), 'le refus de la pose part sans un mot');
		$this->assertDiffer(NULL, AlertUi::getError('SubscriptionDistribution::keep.refused'), 'le refus de l\'annulation part sans un mot');

	}

	/* ------------------------------------------------------------------ outils */

	/**
	 * Profondeur de la pile de transactions du cadriciel, tous serveurs confondus
	 * (`ModuleModel::$dbTransactionStack`, privée : la lecture par réflexion est le seul moyen de
	 * constater qu'un refus a refermé ce qu'il a ouvert). Même lecture que `ProductVariantTest`.
	 */
	private function getTransactionDepth(): int {
		return array_sum(new \ReflectionProperty(\ModuleModel::class, 'dbTransactionStack')->getValue());
	}

	protected function subscriptionLine(Subscription $eSubscription, Distribution $eDistribution): SubscriptionDistribution {

		return SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

	}

	/**
	 * La souscription d'un adhérent au compte relié. Le compte se relie après la signature :
	 * `SubscriptionLib::prepareCustomerProducer()` créerait sinon la fiche chez le producteur depuis
	 * le compte, et les comptes fictifs du décor ne portent pas l'adresse qu'elle exige.
	 */
	protected function member(\structure\Structure $eStructureAmap, Contract $eContract, string $firstName, \user\User $eUser, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution): Subscription {

		$eCustomer = $this->customer($eStructureAmap, $firstName);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$eCustomer['user'] = $eUser;
		\selling\CustomerLib::update($eCustomer, ['user']);

		return $eSubscription;

	}

	/** La date d'accueil qu'un régime désigne : la date de ce rang en report, aucune en déduction. */
	protected function host(string $absence, \Collection $cDistribution, int $position): Distribution {

		return match($absence) {
			Contract::POSTPONE => $this->nth($cDistribution, $position),
			Contract::DEDUCT => new Distribution()
		};

	}

	protected function absent(SubscriptionDistribution $eSubscriptionDistribution, Distribution $eDistributionHost): void {

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, [
			'postponedTo' => $eDistributionHost->empty() ? '' : (string)$eDistributionHost['id']
		]);

	}

	protected function keep(SubscriptionDistribution $eSubscriptionDistribution): void {
		SubscriptionDistributionLib::keep($eSubscriptionDistribution);
	}

	/** Le nom de ce qu'un geste refuse, ou NULL s'il passe. */
	protected function refusal(\Closure $callback): ?string {

		try {
			$callback();
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return is_string($fail) ? $fail : implode(', ', array_column($fail->format(), 0));
		}

		return NULL;

	}

	/** Les deux droits de cet acteur sur cette date, cinq jours puis deux jours avant elle. */
	protected function rights(Producer $eProducer, array $absenceBy, int $user, Subscription $eSubscription, Distribution $eDistribution, string $deliveryDate): array {

		// Le réglage écrit sur sa ligne : ce test pèse le droit qu'il ouvre, et le formulaire qui le
		// pose a ses propres refus dans `Producer.t.php`.
		$eProducer['absenceBy'] = new \Set($absenceBy);
		Producer::model()->select(['absenceBy'])->update($eProducer);

		$this->connect($user);

		$rights = [];

		foreach([-5, -2] as $days) {

			$this->setClock(new \DateTimeImmutable($deliveryDate)->modify($days.' days')->format('Y-m-d').' 10:00:00');

			$rights[] = $this->subscriptionLine($eSubscription, $eDistribution)->canAbsent();

		}

		return $rights;

	}

	/** La désignation par le panneau du bureau, `build()` compris, comme `ContractAmapSide.t.php`. */
	protected function designate(Producer $eProducer, \user\User $eUser): void {

		$eReferent = new Referent(['producer' => $eProducer]);

		ReferentLib::prepareCreate($eReferent);

		$fw = new \FailWatch();

		$eReferent->build(ReferentLib::getPropertiesCreate(), ['user' => $eUser['id']], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('désignation de '.$eUser['email'].' refusée : '.json_encode($fw->get())));

		ReferentLib::create($eReferent);

	}

	/** Ce que la page d'un panneau prépare, `id` étant la ligne de la date ou, pour le bouton, la souscription. */
	protected function panelData(string $name, int $id): \stdClass {

		$action = $this->executePageAction('amap/subscriptionDistribution:'.$name, ['id' => $id], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le panneau '.$name.' ne s\'ouvre pas : '.($action === NULL ? 'aucune action' : get_class($action)));
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Le panneau rendu sur ce que sa page a préparé. */
	protected function panel(string $name, SubscriptionDistribution $eSubscriptionDistribution): \Panel {

		$data = $this->panelData($name, $eSubscriptionDistribution['id']);

		return match($name) {
			'absent' => new SubscriptionDistributionUi()->absent($data->e, $data->absencesAllowed, $data->absencesLeft, $data->amountDeducted, $data->forOther, $data->dutyMode),
			'keep' => new SubscriptionDistributionUi()->keep($data->e)
		};

	}

	/** Le panneau du bouton de la fiche, rendu sur ce que sa page a préparé. */
	protected function panelNew(Subscription $eSubscription): \Panel {

		$data = $this->panelData('absentNew', $eSubscription['id']);

		return new SubscriptionDistributionUi()->absentNew($data->eSubscriptionDistribution, $data->refusal, $data->absencesAllowed, $data->absencesLeft, $data->forOther, $data->dutyMode);

	}

	/** Les quantités des lignes de cette souscription sur cette date, ventes annulées exclues. */
	protected function numbers(Subscription $eSubscription, Distribution $eDistribution): array {

		$cItem = \selling\Item::model()
			->select(['number'])
			->whereSubscription($eSubscription)
			->whereShopDate($eDistribution['shopDate'])
			->whereStatus('!=', \selling\Sale::CANCELED)
			->getCollection();

		$numbers = [];

		foreach($cItem as $eItem) {
			$numbers[] = (float)$eItem['number'];
		}

		return $numbers;

	}

	protected function sale(Subscription $eSubscription, Distribution $eDistribution): \selling\Sale {

		return \selling\Item::model()
			->select(['sale'])
			->whereSubscription($eSubscription)
			->whereShopDate($eDistribution['shopDate'])
			->get()['sale'];

	}

	protected function preparationStatus(\selling\Sale $eSale): string {

		return \selling\Sale::model()
			->select('preparationStatus')
			->whereId($eSale)
			->get()['preparationStatus'];

	}

	/**
	 * Le montant de la souscription et ses échéances indexées par date, lus comme la fiche les lit,
	 * sur la forme de `SubscriptionPayment.t.php`.
	 */
	protected function figures(Subscription $eSubscription): array {

		$eSubscription = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionDistributionLib::fillInContract($eSubscription, SubscriptionDistributionLib::getBySubscription($eSubscription));
		SubscriptionLib::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);
		SubscriptionDistributionLib::fillServedBySubscriptions(new \Collection([$eSubscription]));

		$cSubscriptionPayment = SubscriptionPaymentLib::getBySubscription($eSubscription);

		SubscriptionPaymentLib::fillAmounts($eSubscription, $cSubscriptionPayment);

		$payments = [];

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			$payments[$eSubscriptionPayment['dueAt']] = $eSubscriptionPayment['amount'];
		}

		return [$eSubscription['amount'], $payments];

	}

}
?>
