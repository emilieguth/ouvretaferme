<?php
namespace amap;

/**
 * Les échéances d'une souscription : leur pose, leur montant, et la règle qui juge les dates que le
 * producteur donne au contrat.
 *
 * Ce qui s'y prouve :
 * 1. la création pose les dates du contrat à partir d'aujourd'hui (RB4). La somme vaut le montant,
 *    partagé à l'euro, et les centimes vont sur la dernière ;
 * 2. un contrat sans date donne une échéance unique au jour même (RB6) ;
 * 3. un contrat dont toutes les dates sont passées aussi (RB4) ;
 * 4. la signature repose les échéances : une date passée entre le brouillon et la signature n'est
 *    plus due à sa date ;
 * 5. la résiliation retire les échéances après sa borne, et s'il n'en reste aucune, une échéance au
 *    jour même règle ce qui a été pris (RB3) ;
 * 6. un brouillon supprimé emporte ses échéances ;
 * 7. des dates de contrat changées reposent les souscriptions en cours, pas la résiliée, et des dates
 *    renvoyées telles quelles ne reposent rien ;
 * 8. le montant d'une échéance suit celui de la souscription sans qu'aucune échéance s'écrive (RB2) ;
 * 9. l'étape de `build()` sur `paymentDates` (RB5) : une date mal formée, un élément imbriqué, une
 *    date après la fin, un doublon et une date de trop se refusent chacun sous sa clé, avec un
 *    message ; une date avant le début passe ; le désordre est rangé ; une liste vide vaut `NULL`.
 * 10. une absence déduite repartage ce qui reste dû entre les échéances (RB2), sur l'exemple de la
 *     décision : 587,50 € en quatre, puis une absence qui ramène le total à 575 € ;
 * 11. les centimes que le partage à l'euro laisse vont sur la dernière échéance ;
 * 12. une date passée du contrat ne pèse sur aucune échéance (RB4) ;
 * 13. la fiche lit les montants recalculés ;
 * 14. un adhérent arrivé en cours de contrat ne règle rien avant son premier panier, celui qui
 *     commence avec le contrat garde les dates d'avant la saison ;
 * 15. sur facture, chaque mois comme à chaque livraison, la signature ne pose aucune échéance,
 *     même sur un contrat qui garde des dates, ni le recalcul après un report ;
 * 16. sous l'échéancier, les échéances se partagent à parts égales, à l'euro ;
 * 17. sur facture, une résiliation ne pose pas d'échéance au jour même pour ce qui a été pris.
 *
 * Les tests 11 et 12 ne pèsent que le partage : ils le posent sur des éléments construits, sans
 * base, là où les autres passent par la souscription et l'absence du produit.
 *
 * Les dates du contrat se posent par `tune()`, une écriture directe, là où le test ne pèse que la
 * pose : la règle de `build()` a son propre test (9), et la passer ici obligerait chaque scène à
 * respecter des bornes qui ne sont pas son sujet. Le test 7 passe, lui, par `build()` et
 * `ContractLib::update()`, le chemin de l'écran.
 *
 * Décor : `SubscriptionFixtureTest`, dont la saison commence dans trente jours, et un contrat réglé
 * sous l'échéancier dès qu'il pose des dates : à chaque distribution, elles ne sont pas des
 * échéances (`Contract::hasPaymentSchedule()`). Les tests 15 et 17 posent les leurs sur facture, où
 * elles n'en sont pas davantage.
 *
 * Lancement : dev/test package=amap file=SubscriptionPayment
 */
class SubscriptionPaymentTest extends SubscriptionFixtureTest {

	public function testCreatePosesTheDatesToCome(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		// Le montant du décor vaut 3,50 € par distribution, et leur nombre dépend du jour où le test
		// tourne. Le nombre de parts se choisit pour que le partage laisse un reste, sans lequel la
		// répartition à l'euro ne serait pas éprouvée : 350 × N ne se divise pas par 3 quand N n'est pas
		// multiple de 3, ni par 4 quand N est impair, et la saison compte 8 ou 9 dates.
		//
		// Une part par échéance à venir : la date passée n'en prend pas (RB4, test 12).
		$parts = ($cDistribution->count() % 3 !== 0) ? 3 : 4;

		$dueDates = array_slice([$this->day(10), $this->day(20), $this->day(40), $this->day(50)], 0, $parts);

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(-1), ...$dueDates]]);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution->getIds()));

		[$amount, $payments] = $this->figures($eSubscription);

		$this->assertEquals($dueDates, array_keys($payments), 'la pose ne garde pas exactement les dates à venir du contrat');
		$this->assertTrue(round(round($amount / $parts, 2) * $parts, 2) !== round($amount, 2), 'le montant du décor se partage sans reste, donc la règle des centimes ne s\'éprouve pas');

		// Sous l'échéancier, à l'euro : 28 € en trois font 9, 9 et 10 €, 31,50 € en quatre font trois
		// fois 7 € puis 10,50 €, la dernière portant l'écart.
		$expected = match($parts) {
			3 => [9.0, 9.0, 10.0],
			4 => [7.0, 7.0, 7.0, 10.5]
		};

		$this->assertEquals(28.0 + ($parts - 3) * 3.5, round($amount, 2), 'témoin : le montant n\'est pas celui des 8 ou 9 dates du décor');
		$this->assertEquals(array_combine($dueDates, $expected), $payments, 'les échéances ne se partagent pas le montant à l\'euro, la dernière avec les centimes');
		$this->assertEquals(round($amount, 2), round(array_sum($payments), 2), 'la somme des échéances ne vaut pas le montant de la souscription');

	}

	public function testContractWithoutDatesGivesOnePaymentToday(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['paymentDates' => NULL]);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution->getIds()));

		[$amount, $payments] = $this->figures($eSubscription);

		$this->assertEquals([\Clock::date() => round($amount, 2)], $payments, 'RB6 : un contrat sans date ne donne pas une échéance unique au jour même, du montant entier');

	}

	public function testContractWithOnlyPastDatesGivesOnePaymentToday(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(-10), $this->day(-5)]]);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Chloé'), $eProduct, $ePoint, $cDistribution->getIds()));

		[$amount, $payments] = $this->figures($eSubscription);

		$this->assertEquals([\Clock::date() => round($amount, 2)], $payments, 'RB4 : un contrat dont toutes les dates sont passées ne donne pas une échéance unique au jour même');

	}

	public function testSignPosesTheDatesAgain(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$dueEarly = $this->day(5);
		$dueLate = $this->day(10);
		$signedAt = $this->day(7);

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$dueEarly, $dueLate]]);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Denis'), $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertEquals([$dueEarly, $dueLate], $this->dueDates($eSubscription), 'le brouillon ne porte pas les deux dates du contrat');

		// Le brouillon a attendu une semaine : la première date est passée quand il se signe.
		$this->setClock($signedAt.' 10:00:00');

		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->assertEquals([$dueLate], $this->dueDates($eSubscription), 'RB4 : la signature n\'a pas reposé les échéances, une date passée reste due à sa date');

		[$amount, $payments] = $this->figures($eSubscription);

		$this->assertEquals([$dueLate => round($amount, 2)], $payments, 'l\'échéance restante ne porte pas la part de la date passée');

	}

	public function testCancelDropsThePaymentsAfterItsBound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		if($cDistribution->count() < 7) {
			$this->assertFail('la saison n\'a pas assez de distributions pour placer les échéances de part et d\'autre de la résiliation');
			return;
		}

		$endAt = $this->getDeliveryDate($this->nth($cDistribution, 2));
		$dueBefore = $this->getDeliveryDate($this->nth($cDistribution, 1));
		$dueAfter = $this->getDeliveryDate($this->nth($cDistribution, 4));
		$dueLast = $this->getDeliveryDate($this->nth($cDistribution, 6));

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$dueBefore, $dueAfter, $dueLast]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Élise'), $eProduct, $ePoint, $cDistribution);

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), ['endAt' => $endAt, 'canceledReason' => 'zzTest échéances']);

		$this->assertEquals([$dueBefore], $this->dueDates($eSubscription), 'RB3 : la résiliation n\'a pas retiré exactement les échéances après sa borne');

		// Toutes les échéances après la borne : il n'en reste aucune, et ce qui a été pris se règle
		// au jour même.
		$this->tune($eContract, ['paymentDates' => [$dueAfter, $dueLast]]);

		$eSubscriptionAll = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Fabien'), $eProduct, $ePoint, $cDistribution);

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscriptionAll['id'], Subscription::getSelection()), ['endAt' => $endAt, 'canceledReason' => 'zzTest échéances']);

		$this->assertEquals([\Clock::date()], $this->dueDates($eSubscriptionAll), 'RB3 : une résiliation qui retire toutes les échéances ne laisse pas une échéance au jour même');

	}

	/**
	 * Sur facture, la résiliation ne pose pas d'échéance au jour même pour ce qui a été pris : les
	 * paniers livrés entrent dans la facture de leur mois ou de leur livraison
	 * (`Contract::createsPayments()`).
	 */
	public function testCancelOnInvoicePosesNoPayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$endAt = $this->getDeliveryDate($this->nth($cDistribution, 2));

		foreach([Contract::MONTHLY, Contract::BY_DELIVERY] as $invoicing) {

			$this->tune($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => $invoicing, 'paymentDates' => [$this->getDeliveryDate($this->nth($cDistribution, 4))]]);

			$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Karim '.$invoicing), $eProduct, $ePoint, $cDistribution);

			SubscriptionLib::cancel(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), ['endAt' => $endAt, 'canceledReason' => 'zzTest échéances']);

			$this->assertEquals([], $this->dueDates($eSubscription), 'facturée '.$invoicing.', la résiliation pose une échéance pour ce qui a été pris');

		}

	}

	public function testDeleteTakesThePaymentsAway(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(20)]]);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Gaëlle'), $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertEquals(2, SubscriptionPayment::model()->whereSubscription($eSubscription)->count(), 'le brouillon ne porte pas ses deux échéances, la suppression n\'aurait rien à prouver');

		SubscriptionLib::delete($eSubscription);

		$this->assertEquals(0, SubscriptionPayment::model()->whereSubscription($eSubscription)->count(), 'la suppression d\'un brouillon laisse ses échéances');

	}

	public function testContractDatesChangedPoseTheSubscriptionsAgain(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$endAt = $this->getDeliveryDate($this->nth($cDistribution, 2));

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(20)]]);

		$eSubscriptionSigned = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Hugo'), $eProduct, $ePoint, $cDistribution);
		$eSubscriptionDraft = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Inès'), $eProduct, $ePoint, $cDistribution->getIds()));
		$eSubscriptionCanceled = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Jules'), $eProduct, $ePoint, $cDistribution);

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscriptionCanceled['id'], Subscription::getSelection()), ['endAt' => $endAt, 'canceledReason' => 'zzTest échéances']);

		$canceledBefore = $this->dueDates($eSubscriptionCanceled);
		$idsBefore = SubscriptionPaymentLib::getBySubscription($eSubscriptionSigned)->getIds();

		// Les mêmes dates, dans un autre ordre : le tri les rend égales à celles de la base, et rien
		// ne se repose.
		$this->updateDates($eContract, [$this->day(20), $this->day(10)]);

		$this->assertEquals($idsBefore, SubscriptionPaymentLib::getBySubscription($eSubscriptionSigned)->getIds(), 'des dates renvoyées telles quelles ont reposé les échéances');

		$this->updateDates($eContract, [$this->day(15), $this->day(25), $this->day(35)]);

		$this->assertEquals([$this->day(15), $this->day(25), $this->day(35)], $this->dueDates($eSubscriptionSigned), 'RB1 : la souscription signée n\'a pas suivi les nouvelles dates du contrat');
		$this->assertEquals([$this->day(15), $this->day(25), $this->day(35)], $this->dueDates($eSubscriptionDraft), 'RB1 : le brouillon n\'a pas suivi les nouvelles dates du contrat');
		$this->assertEquals($canceledBefore, $this->dueDates($eSubscriptionCanceled), 'la souscription résiliée a été reposée, alors que sa résiliation a déjà décidé de ce qu\'elle règle');

	}

	public function testPaymentAmountsFollowTheSubscription(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(20)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Karim'), $eProduct, $ePoint, $cDistribution);

		[$amountBefore, $paymentsBefore] = $this->figures($eSubscription);

		$idsBefore = SubscriptionPaymentLib::getBySubscription($eSubscription)->getIds();

		// Une autre formule à un autre prix, par le Lib que la route appelle.
		$eProductOther = $this->formula($eContract, 7.2);

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		// Ce que la route pose avant l'action (`cContractProduct`, les places), que `update()` lit.
		SubscriptionLib::prepareUpdate($eSubscriptionRead);
		$eSubscriptionRead['product'] = $eProductOther;

		SubscriptionLib::update($eSubscriptionRead, ['product']);

		[$amountAfter, $paymentsAfter] = $this->figures($eSubscription);

		$this->assertTrue(round($amountBefore, 2) !== round($amountAfter, 2), 'le changement de formule n\'a pas changé le montant, la suite ne prouverait rien');
		$this->assertEquals(round($amountAfter, 2), round(array_sum($paymentsAfter), 2), 'RB2 : la somme des échéances n\'a pas suivi le montant de la souscription');
		$this->assertEquals(array_keys($paymentsBefore), array_keys($paymentsAfter), 'le changement de formule a déplacé une date d\'échéance');
		$this->assertEquals($idsBefore, SubscriptionPaymentLib::getBySubscription($eSubscription)->getIds(), 'le changement de formule a réécrit les échéances, alors que leur montant se calcule');

	}

	public function testAnAbsenceSpreadsWhatRemains(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $cDistribution] = $this->deductedScene('Agathe');

		[$amountBefore, $paymentsBefore] = $this->figures($eSubscription);

		$this->assertEquals(587.5, round($amountBefore, 2), 'le décor ne vaut pas 47 distributions à 12,50 €, l\'exemple de la décision ne s\'y joue pas');
		$this->assertEquals([146.0, 146.0, 146.0, 149.5], array_values($paymentsBefore), 'le partage en quatre de 587,50 € n\'est pas à l\'euro');

		$this->absent($eSubscription, $cDistribution);

		[$amountAfter, $paymentsAfter] = $this->figures($eSubscription);

		$this->assertEquals(575.0, round($amountAfter, 2), 'l\'absence déduite n\'a pas ramené le montant à 575 €');
		$this->assertEquals([143.0, 143.0, 143.0, 146.0], array_values($paymentsAfter), 'RB2 : les échéances ne se partagent pas les 575 € qui restent dus');
		$this->assertEquals(575.0, round(array_sum($paymentsAfter), 2), 'la somme des échéances ne vaut plus le montant');

	}

	public function testCentsGoToTheLastPayment(): void {

		$dueDates = [$this->day(10), $this->day(40), $this->day(70)];

		$payments = $this->split(100.5, $dueDates, $dueDates);

		$this->assertEquals([33.0, 33.0, 34.5], array_values($payments), 'les centimes ne vont pas sur la dernière échéance');

	}

	public function testAPastPaymentDateWeighsOnNoPayment(): void {

		$dueDates = [$this->day(10), $this->day(40), $this->day(70)];

		$payments = $this->split(100.0, [$this->day(-5), ...$dueDates], $dueDates);

		// Les échéances partagent le montant de la souscription, qui ne compte que les distributions
		// qu'elle retient : une date d'échéance passée ne lui fait rien devoir de plus, et la première
		// échéance n'en prend pas la part, ce qui donnerait 50, 25 et 25.
		$this->assertEquals([33.0, 33.0, 34.0], array_values($payments), 'RB4 : une date passée du contrat pèse encore sur la première échéance');

	}

	/**
	 * Un adhérent arrivé après le début du contrat ne règle rien avant son premier panier (glaçon C :
	 * une arrivée au 07/04 recevait douze échéances dès le 05/11). Celui qui commence avec le contrat
	 * garde les dates que le producteur pose avant la saison : c'est un règlement d'avance.
	 */
	public function testALateArrivalPaysFromItsFirstBasket(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$dueFirst = $this->getDeliveryDate($this->nth($cDistribution, 3));
		$dueLast = $this->getDeliveryDate($this->nth($cDistribution, 6));

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(20), $dueFirst, $dueLast]]);

		$eSubscriptionOnTime = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals([$this->day(10), $this->day(20), $dueFirst, $dueLast], $this->dueDates($eSubscriptionOnTime), 'les dates d\'avant la saison ne restent pas dues à qui la commence');

		// Le contrat a commencé il y a dix jours et accepte les arrivées au prorata : la souscription
		// commence aujourd'hui, et son premier panier est la première distribution, dans trente jours.
		$this->tune($eContract, ['startAt' => $this->day(-10), 'subscriptionLate' => Contract::PRORATA]);

		$eSubscriptionLate = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution);

		$this->assertTrue(SubscriptionLib::getById($eSubscriptionLate['id'], ['startAt'])['startAt'] > $eContract['startAt'], 'témoin : la souscription commence avec le contrat, ce test ne prouve donc rien');
		$this->assertEquals([$dueFirst, $dueLast], $this->dueDates($eSubscriptionLate), 'un adhérent arrivé en cours de contrat règle avant son premier panier');

		[$amount, $payments] = $this->figures($eSubscriptionLate);

		$this->assertEquals([$dueFirst => round($amount / 2, 2), $dueLast => round($amount - round($amount / 2, 2), 2)], $payments, 'le montant ne se partage pas à parts égales sur les échéances qui restent');

	}

	/**
	 * Sur facture, la signature ne pose aucune échéance, même sur un contrat qui garde des dates d'un
	 * mode précédent, chaque mois comme à chaque livraison : les factures portent les distributions
	 * livrées (`Contract::createsPayments()`, `Contract::hasPaymentSchedule()`). Une absence reportée
	 * n'en pose pas davantage.
	 */
	public function testAnInvoicePosesNoPayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$dueDates = [$this->getDeliveryDate($this->nth($cDistribution, 2)), $this->getDeliveryDate($this->nth($cDistribution, 5))];

		foreach([Contract::MONTHLY, Contract::BY_DELIVERY] as $invoicing) {

			$this->tune($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => $invoicing, 'absence' => Contract::POSTPONE, 'paymentDates' => [$this->day(10), ...$dueDates]]);

			$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Céline '.$invoicing), $eProduct, $ePoint, $cDistribution);

			$this->assertEquals([], $this->dueDates($eSubscription), 'facturée '.$invoicing.', la signature pose des échéances');

			// Le panier de la 2e distribution reporté à la 7e : le recalcul ne pose rien non plus.
			$this->absentOn($eSubscription, $this->nth($cDistribution, 1), $this->nth($cDistribution, 6));

			$this->assertEquals([], $this->dueDates($eSubscription), 'facturée '.$invoicing.', un report pose des échéances');

		}

	}

	/** Sous l'échéancier, les échéances se partagent le montant à parts égales, quelles que soient les dates servies. */
	public function testTheScheduleSharesEqually(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$dueDates = [$this->getDeliveryDate($this->nth($cDistribution, 2)), $this->getDeliveryDate($this->nth($cDistribution, 5)), $this->getDeliveryDate($this->nth($cDistribution, 7))];

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => $dueDates]);

		$cDistributionEight = $cDistribution->find(fn(Distribution $eDistribution) => $this->getDeliveryDate($eDistribution) <= $dueDates[2]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Émile'), $eProduct, $ePoint, $cDistributionEight);

		[, $payments] = $this->figures($eSubscription);

		$this->assertEquals(array_combine($dueDates, [9.0, 9.0, 10.0]), $payments, 'sous l\'échéancier, les échéances ne se partagent pas 28 € à parts égales, à l\'euro');

	}

	public function testTheRecordShowsTheNewAmounts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $cDistribution] = $this->deductedScene('Denis');

		$this->absent($eSubscription, $cDistribution);

		[, $payments] = $this->figures($eSubscription);

		$this->assertEquals([143.0, 143.0, 143.0, 146.0], array_values($payments), 'la fiche ne lit pas le partage recalculé après l\'absence');

	}

	public function testContractDatesAreJudgedByBuild(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, , , $cDistribution] = $this->scene();

		$eContract = ContractLib::getById($eContract['id'], Contract::getSelection());

		ContractLib::prepareSettings($eContract);

		$build = function(mixed $paymentDates) use ($eContract): \FailWatch {

			$fw = new \FailWatch();

			$eContract->build(['paymentDates'], ['paymentDates' => $paymentDates], new \PropertyList('update'));

			return $fw;

		};

		$afterEnd = new \DateTimeImmutable($eContract['endAt'])->modify('+1 day')->format('Y-m-d');

		$tooMany = [];

		for($days = 1; $days <= $cDistribution->count() + 1; $days++) {
			$tooMany[] = $this->day($days);
		}

		foreach([
			['check', ['pas-une-date']],
			['afterEnd', [$this->day(10), $afterEnd]],
			['duplicate', [$this->day(10), $this->day(10)]],
			['tooMany', $tooMany]
		] as [$step, $paymentDates]) {

			$fw = $build($paymentDates);

			$this->assertTrue($fw->has('Contract::paymentDates.'.$step), 'RB5 : '.json_encode($paymentDates).' n\'est pas refusé sous paymentDates.'.$step);
			$this->assertTrue(AlertUi::getError('Contract::paymentDates.'.$step) !== NULL, 'paymentDates.'.$step.' n\'a pas de message dans ui/Alert.u.php, donc un refus qui ne s\'affiche pas');

		}

		// Un élément imbriqué, que la boucle `array` de `Contract::properties()` ne garde pas sur une
		// propriété en tableau : le contrôle doit le refuser, et non le laisser lever plus loin.
		$fw = $build([[$this->day(10)]]);

		$this->assertTrue($fw->has('Contract::paymentDates.check'), 'RB5 : un élément imbriqué n\'est pas refusé');

		// Les deux dates se lisent sur le début du contrat et non sur aujourd'hui : la saison du décor ne
		// part pas toujours au même nombre de jours, et une date fixe finirait par tomber sur l'autre.
		$beforeStart = new \DateTimeImmutable($eContract['startAt'])->modify('-3 days')->format('Y-m-d');
		$longBeforeStart = new \DateTimeImmutable($eContract['startAt'])->modify('-10 days')->format('Y-m-d');

		$fw = $build([$beforeStart, '', $longBeforeStart]);

		$this->assertFalse($fw->ko(), 'RB5 : une date avant le début du contrat est refusée, alors que le chèque se remet à la signature : '.json_encode($fw->get()));
		$this->assertEquals([$longBeforeStart, $beforeStart], $eContract['paymentDates'], 'RB5 : les dates ne sont pas rangées, ou la ligne vide est restée');

		foreach([[], ['']] as $paymentDates) {

			$fw = $build($paymentDates);

			$this->assertFalse($fw->ko(), 'une liste vide est refusée');
			$this->assertEquals(NULL, $eContract['paymentDates'], 'une liste vide ne vaut pas NULL : '.json_encode($paymentDates));

		}

	}

	/**
	 * La fiche reçoit les échéances et leur montant, la même liste chez l'adhérent comme chez le
	 * producteur (Q3) : `isScheduled()` la fait lister, `findDue()` lui passe chaque échéance due.
	 */
	public function testRecordShowsThePayments(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(40)]]);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution->getIds()));

		[, $payments] = $this->figures($eSubscription);

		$eSubscription = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$this->assertTrue(SubscriptionPaymentLib::isScheduled($eSubscription), 'la fiche ne liste pas les échéances d\'un contrat qui en pose');

		$cSubscriptionPaymentDue = SubscriptionPaymentLib::findDue(SubscriptionPaymentLib::getBySubscription($eSubscription));
		$due = [];

		foreach($cSubscriptionPaymentDue as $eSubscriptionPayment) {
			$due[$eSubscriptionPayment['dueAt']] = $eSubscriptionPayment['amount'];
		}

		$this->assertEquals([$this->day(10), $this->day(40)], array_keys($due), 'la fiche ne reçoit pas les deux échéances du contrat');
		$this->assertEquals($payments, $due, 'une échéance n\'arrive pas sur la fiche avec son montant');

	}

	/**
	 * Les dates d'un contrat par le chemin de l'écran des réglages : la liste que l'étape `tooMany`
	 * lit, `build()`, puis le Lib qui repose.
	 */
	private function updateDates(Contract $eContract, array $paymentDates): void {

		$eContract = ContractLib::getById($eContract['id'], Contract::getSelection());

		ContractLib::prepareSettings($eContract);

		$fw = new \FailWatch();

		$eContract->build(['paymentDates'], ['paymentDates' => $paymentDates], new \PropertyList('update'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('dates refusées : '.json_encode($fw->get())));

		ContractLib::update($eContract, ['paymentDates']);

	}

	/**
	 * Le décor de l'exemple de la décision RB2 : un contrat réglé à la distribution, en absences
	 * déduites, à 12,50 € la distribution, quatre dates d'échéance à venir, et une souscription signée
	 * sur 47 distributions, soit 587,50 €. La saison compte 47 ou 48 jeudis selon le jour où le test
	 * tourne : la souscription en garde 47, et en déduction le montant ne compte que celles-là.
	 */
	private function deductedScene(string $firstName): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 47, privatePrice: 12.5);

		$this->tune($eContract, ['absence' => Contract::DEDUCT, 'paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(40), $this->day(70), $this->day(100)]]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution, array_slice($cDistribution->getIds(), 0, 47));

		return [$eSubscription, $cDistribution];

	}

	/** L'absence de la souscription sur cette date, reportée sur `$eDistributionHost`, ou sans accueil quand elle est vide. */
	private function absentOn(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		// `absent()` lève à son premier refus : le message dit lequel, que la levée seule tairait.
		$fw = new \FailWatch();

		try {
			SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => $eDistributionHost->empty() ? '' : $eDistributionHost['id']]);
		} catch(\FailAction) {
			throw new \Exception('absence refusée : '.json_encode($fw->get()));
		}

	}

	/** Une absence déduite sur la deuxième distribution. */
	private function absent(Subscription $eSubscription, \Collection $cDistribution): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($this->nth($cDistribution, 1))
			->get();

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => '']);

	}

	/**
	 * Le partage seul, sur des éléments construits : un montant, les dates du contrat, et les dates
	 * des échéances. Rend les montants posés, par date.
	 *
	 * Chaque échéance pèse autant : aucune date servie n'y entre.
	 */
	private function split(float $amount, array $paymentDates, array $dueDates): array {

		$eSubscription = new Subscription([
			'amount' => $amount,
			'paymentMode' => NULL,
			'invoicing' => NULL,
			'contract' => new Contract(['paymentDates' => $paymentDates, 'paymentMode' => Contract::SCHEDULE, 'invoicing' => NULL, 'paymentMin' => NULL])
		]);

		$cSubscriptionPayment = new \Collection();

		foreach($dueDates as $position => $dueAt) {

			$cSubscriptionPayment[$position + 1] = new SubscriptionPayment([
				'id' => $position + 1,
				'dueAt' => $dueAt,
				'postponedFrom' => NULL,
				'checkReceivedAt' => NULL,
				'amountCalled' => NULL,
				'paidAt' => NULL
			]);

		}

		SubscriptionPaymentLib::fillAmounts($eSubscription, $cSubscriptionPayment);

		$payments = [];

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			$payments[$eSubscriptionPayment['dueAt']] = $eSubscriptionPayment['amount'];
		}

		return $payments;

	}

	private function dueDates(Subscription $eSubscription): array {
		return array_values(SubscriptionPaymentLib::getBySubscription($eSubscription)->getColumn('dueAt'));
	}

	/**
	 * Le montant de la souscription et ses échéances indexées par date, lues comme la fiche les lit :
	 * le montant écrit de chaque échéance.
	 *
	 * Chaque lecture compare aussi ce montant écrit au partage que `SubscriptionPaymentLib::fillAmounts()`
	 * calcule sur des copies depuis les dates encore dans le contrat : un geste qui fait bouger le
	 * montant de la souscription sans refaire ses échéances échoue ici, quel que soit le test.
	 */
	private function figures(Subscription $eSubscription): array {

		$eSubscription = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		SubscriptionDistributionLib::fillInContract($eSubscription, SubscriptionDistributionLib::getBySubscription($eSubscription));
		SubscriptionLib::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);

		$cSubscriptionPayment = SubscriptionPaymentLib::getBySubscription($eSubscription);
		$cSubscriptionPaymentShared = $cSubscriptionPayment->find();

		SubscriptionPaymentLib::fillAmounts($eSubscription, $cSubscriptionPaymentShared);

		$this->assertEquals(
			array_map(fn(float $amount) => round($amount, 2), $cSubscriptionPaymentShared->getColumn('amount', 'id')),
			$cSubscriptionPayment->getColumn('amount', 'id'),
			'le montant écrit des échéances ne vaut pas le partage du reste dû'
		);

		$payments = [];

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			$payments[$eSubscriptionPayment['dueAt']] = $eSubscriptionPayment['amount'];
		}

		return [$eSubscription['amount'], $payments];

	}

}
?>
