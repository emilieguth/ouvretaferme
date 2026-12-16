<?php
namespace amap;

/**
 * G10-15 : ce qu'un contrat ouvert dit avant « Je m'engage », de sa carte au formulaire.
 *
 * Ce qui s'y prouve :
 * 1. la section d'un contrat ouvert, dans le formulaire de plusieurs contrats, porte l'engagement,
 *    compté sur les distributions qui restent, et le règlement et ses échéances à venir ;
 * 2. l'échéancier annoncé (`SubscriptionPaymentLib::getPlanned()`) est celui que la signature écrit,
 *    date par date et au centime ;
 * 3. sous un minimum, l'adhérent lit le montant dans le compteur, seule ligne sous sa grille, sans
 *    annonce au-dessus, que celui qui inscrit garde ; sans minimum, il garde l'annonce et la ligne du
 *    montant ;
 * 4. « Mon règlement » annonce les échéances, leur montant et l'ordre du chèque avant la signature ;
 * 5. la carte d'une souscription dont le contrat a perdu toutes les dates ne dit plus « 0 sur 0 » ;
 * 6. chaque geste du formulaire redemande l'échéancier et le montant au serveur, qui n'écrit rien :
 *    aucun montant ne se partage ni ne s'arrondit dans le navigateur ;
 * 7. la carte compte ses distributions par la lecture du formulaire ;
 * 8. l'aperçu d'un geste et la signature passent par le même calcul : l'égalité se balaie au centime,
 *    échéance par échéance, sur une saison (144 couples) et sur une commande par date (144) ;
 * 9. une saisie en cours ne se refuse pas et ne chiffre rien, une saisie refusée garde son message
 *    et rend des tirets ;
 * 10. la marche « La signature » de celui qui inscrit vient de la même réponse, par la porte de son
 *     envoi ;
 * 11. l'aperçu garde les portes de l'écran qui rend le formulaire ;
 * 12. l'en-tête de la grille d'une commande par date dit l'unité de son prix.
 *
 * Lancement : dev/test package=amap file=SubscriptionAnnounce
 */
class SubscriptionAnnounceTest extends SubscriptionFixtureTest {

	const WEEKS = 8;
	const PRICE = 12.5;

	// Les requêtes d'un geste du formulaire (cliquet) : 4 pour le contrat, 3 pour la fiche de
	// l'adhérent, 1 pour les points, 6 pour les formules et leur prix, 3 pour les dates et celles que
	// le contrat écarte (`ContractExclusionLib::getByContract()`). Le formulaire entier en payait 26. La
	// mesure est prise à chaud, après un premier appel dans le même processus : une frappe réelle est
	// toujours un premier appel, et paie en plus ce que le processus mémoïse et le préambule de sa
	// page. Le cliquet tient ce que le geste relit, pas le coût d'une requête HTTP. La commande par
	// date en paie une de plus, les points de ses dates, dont le créneau borne ce qui se commande
	// encore (`Contract::getDeadline()`).
	//
	// L'ouverture de l'AMAP avant la lecture en ajoute 7 : le rattachement du contrat, lu avant
	// d'ouvrir l'AMAP (`ProducerLib::getSidesById()`, 2), ses deux structures (2), et la fiche que la
	// porte de l'adhérent juge avant d'ouvrir, avec sa structure et l'adresse du compte (3).
	const QUERIES_SEASON = 24;
	const QUERIES_ORDER_BY_DATE = 25;

	// Le geste de l'adhérent qui renouvelle son adhésion en s'engageant, sur un collectif à deux tarifs
	// et un tarif posté : les 17 d'un geste, et 6 pour l'adhésion à renouveler, que la relecture et la
	// somme de « Mon engagement » lisent (l'adhésion qui court, la structure, la configuration et ses
	// tarifs, les moyens, la dernière adhésion, `SubscriptionLib::getMembershipRenewal()`). La somme
	// lit la cotisation parmi ces tarifs, sans relire la configuration (`getEngagementShare()`). Les 7 de
	// l'ouverture de l'AMAP s'y ajoutent, comme à un geste.
	const QUERIES_SEASON_MEMBERSHIP = 30;

	/** L'AMAP sans adhérent porte le tarif d'un autre collectif (`priceForeign()`). */
	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	public function testTheOpenCardSaysEngagementAndPayment(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene(self::WEEKS, self::PRICE);

		$card = $this->openCard($eContract);

		$this->assertEquals(self::WEEKS, $eContract['distributionsUpcoming'], 'le décor ne laisse pas toutes ses distributions à prendre');
		$this->assertTrue(str_contains($card, self::figure('à chaque distribution')), 'la carte ne dit pas le règlement à chaque distribution');

		$this->tune($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY]);
		$this->assertTrue(str_contains($this->openCard($eContract), self::figure('sur facture, chaque mois')), 'une facture sans échéance ne dit pas son rythme');

		// Une facture ne pose aucune échéance : la carte ne compte pas les dates gardées en base.
		$this->tune($eContract, ['paymentDates' => [$this->day(-2), $this->day(40), $this->day(50)]]);
		$this->assertTrue(str_contains($this->openCard($eContract), self::figure('sur facture, chaque mois')), 'une facture compte des échéances qu\'elle ne pose pas');

		// `getDueDates()` ne pose pas une échéance passée, la carte ne la compte donc pas.
		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE]);
		$this->assertTrue(str_contains($this->openCard($eContract), self::figure('avec un échéancier, en 2 échéances')), 'la carte ne compte pas les échéances à venir');

		$this->tune($eContract, ['paymentDates' => [$eContract['endAt']]]);
		$this->assertTrue(str_contains($this->openCard($eContract), self::figure('avec un échéancier, en 1 échéance')), 'une seule échéance ne s\'accorde pas');

		$this->tune($eContract, ['paymentMode' => Contract::WALLET]);
		$this->assertTrue(str_contains($this->openCard($eContract), self::figure('par cagnotte')), 'la cagnotte annonce des échéances qu\'elle n\'a pas');

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => NULL]);
		$this->assertTrue(str_contains($this->openCard($eContract), self::figure('avec un échéancier')), 'la carte ne dit pas l\'échéancier');

	}

	public function testThePlannedDuesAreTheOnesTheSignatureWrites(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		// Un prix au millième : le partage est celui qui laisse des centimes à la dernière échéance.
		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(7, 3.335);

		// Sous l'échéancier, les échéances tombent le jour des 2e, 4e et 7e distributions et le
		// partage est fait à l'euro ; `getDueDates()` ne pose pas l'échéance passée. Chaque date s'y
		// paie au centime, 3,34 € (G11-03b) : la saison vaut 7 × 3,34 € = 23,38 €.
		$dueDates = [$this->deliveryDate($cDistribution, 1), $this->deliveryDate($cDistribution, 3), $this->deliveryDate($cDistribution, 6)];

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(-2), ...$dueDates]]);

		$served = $this->served($cDistribution);

		$planned = SubscriptionPaymentLib::getPlanned($eContract, 7 * 3.34, $served);

		$this->assertEquals($dueDates, array_keys($planned), 'l\'échéancier annoncé pose une date passée ou en oublie une');

		// 40 € en trois échéances : 13 € chacune, et l'euro qui reste sur la dernière.
		$this->assertEquals([$dueDates[0] => 13.0, $dueDates[1] => 13.0, $dueDates[2] => 14.0], SubscriptionPaymentLib::getPlanned($eContract, 40.0, $served), 'les échéances ne se partagent pas le montant à l\'euro');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Maud'), $eProduct, $ePoint, $cDistribution);

		$written = $this->written($eSubscription);

		$this->assertEquals($written, $planned, 'la signature n\'écrit pas l\'échéancier que le formulaire annonçait');
		$this->assertEquals(round(7 * 3.34, 2), round(array_sum($written), 2), 'les échéances ne valent pas le montant de la saison');

		$this->assertEquals([NULL, NULL, NULL], array_values(SubscriptionPaymentLib::getPlanned($eContract, NULL)), 'sans formule choisie, l\'échéancier annonce un montant');

		// La cagnotte libre n'a aucune échéance, les dates gardées en base comprises.
		$this->tune($eContract, ['paymentMode' => Contract::WALLET]);
		$this->assertEquals([], SubscriptionPaymentLib::getPlanned($eContract, 20.0), 'la cagnotte annonce des échéances');

		// Sur facture non plus, les dates gardées en base comprises.
		$this->tune($eContract, ['paymentMode' => Contract::INVOICE]);
		$this->assertEquals([], SubscriptionPaymentLib::getPlanned($eContract, 20.0), 'la facture annonce des échéances');

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => NULL]);
		$this->assertEquals([], SubscriptionPaymentLib::getPlanned($eContract, 20.0), 'un contrat sans dates annonce un échéancier');

	}

	public function testTheMemberReadsTheAmountInTheCounter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene(self::WEEKS, self::PRICE);

		$amount = '<span id="subscription-counter-amount">'.\util\TextUi::money(self::WEEKS * self::PRICE).'</span>';

		$without = $this->subscribeFormAsPage($eStructureAmap, $eContract, FALSE);

		$this->assertFalse(str_contains($without, 'id="subscription-counter"'), 'un contrat sans minimum rend un compteur');
		$this->assertTrue(str_contains($without, 'id="subscription-kept"') and str_contains($without, '<span class="amap-subscription-kept-amount">'.\util\TextUi::money(self::WEEKS * self::PRICE).'</span>'), 'sans compteur, l\'adhérent ne lit plus son montant sous ses dates');
		$this->assertFalse(str_contains($without, 'data-price'), 'le formulaire porte un prix que le navigateur multiplierait');
		$this->assertTrue(str_contains($without, $this->announcement($eContract, NULL, FALSE)), 'sans minimum, l\'annonce du contrat a disparu avec celle du minimum');

		// Au plus 2 absences, donc au moins 6 dates retenues sur 8.
		$this->tune($eContract, ['absencesMax' => 2]);

		$mine = $this->subscribeFormAsPage($eStructureAmap, $eContract, FALSE);
		$his = $this->subscribeFormAsPage($eStructureAmap, $eContract, TRUE);

		$this->assertTrue(str_contains($mine, $amount), 'le compteur de l\'adhérent ne porte pas le montant de la saison');
		$this->assertFalse(str_contains($mine, 'data-price'), 'le compteur porte un prix que le navigateur multiplierait');
		$this->assertFalse(str_contains($mine, 'id="subscription-kept"'), 'le montant se lit deux fois sous la grille, dans le compteur et sur sa ligne');
		$this->assertFalse(str_contains($mine, $this->announcement($eContract, 6, FALSE)), 'l\'annonce redit au-dessus de la grille ce que le compteur dit dessous');

		$this->assertFalse(str_contains($his, 'subscription-counter-amount'), 'le compteur de celui qui inscrit redit le montant de sa marche « La signature »');
		$this->assertFalse(str_contains($his, 'data-price'), 'le compteur de celui qui inscrit porte un prix que sa marche « La signature » porte déjà');
		$this->assertTrue(str_contains($his, $this->announcement($eContract, 6, TRUE)), 'celui qui inscrit ne lit plus la règle du contrat');

	}

	public function testMyPaymentAnnouncesTheDuesBeforeSigning(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene(self::WEEKS, self::PRICE);

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		// Sous l'échéancier, une échéance le jour de la 4e distribution et une le jour de la 8e :
		// chacune règle la moitié des 100 € de la saison.
		$dueDates = [$this->deliveryDate($cDistribution, 3), $this->deliveryDate($cDistribution, 7)];

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => $dueDates, 'paymentCheckOrder' => 'zzOrdre du verger']);

		$this->connect($this->userEmployee);

		// La page et non la fixture : c'est elle qui pose l'échéancier et les moyens sur ce que le
		// formulaire lit.
		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire');

		$this->assertEquals([$dueDates[0] => 50.0, $dueDates[1] => 50.0], $data->eSubscription['paymentsPlanned'], 'la page ne partage pas le montant du premier rendu sur les échéances');

		$form = new SubscriptionUi()->getSubscribeForm($data->eContract, $data->eSubscription, $data->cDistributionRemaining, $data->cDistributionKept, $data->cDistributionWithdrawn, $data->minimum, $data->minimumKept, $data->maximum, $data->distributionsTotal, $data->distributionsPast, $data->forOther);

		$this->assertTrue(str_contains($form, 'id="subscription-rule-dates"'), '« Mon règlement » n\'annonce pas l\'échéancier');

		$this->assertTrue(str_contains($form, 'zzOrdre du verger'), 'l\'ordre du chèque ne se lit qu\'après la signature');

		$this->connect(self::USER);
		$this->tune($eContract, ['paymentDates' => NULL]);
		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire');
		$form = new SubscriptionUi()->getSubscribeForm($data->eContract, $data->eSubscription, $data->cDistributionRemaining, $data->cDistributionKept, $data->cDistributionWithdrawn, $data->minimum, $data->minimumKept, $data->maximum, $data->distributionsTotal, $data->distributionsPast, $data->forOther);

		$this->assertFalse(str_contains($form, 'id="subscription-rule-dates"'), 'un contrat sans dates annonce un échéancier');
		$this->assertTrue(str_contains($form, ContractUi::getRulePayment($data->eContract)), 'la phrase du règlement a quitté « Mon règlement »');

	}

	public function testACardWithoutAnyDateLeftDoesNotSayZeroOutOfZero(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, self::PRICE);

		$eCustomer = $this->customer($eStructureAmap, 'Maud');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->assertTrue(str_contains($this->contractCards($eStructureAmap, $eCustomer), self::figure('4 sur 4')), 'la sonde ne trouve pas le compte d\'une souscription entière : elle vise à côté');

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($this->nth($cDistribution, 0))
			->get();

		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
		$eSubscriptionDistribution['postponedTo'] = NULL;

		// Sans `build()`, qui exigerait une date d'accueil sur un contrat qui reporte : la carte compte
		// une absence de la même façon, reportée ou non.
		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['status', 'postponedTo']);

		$this->assertTrue(str_contains($this->contractCards($eStructureAmap, $eCustomer), self::figure('3 sur 4')), 'une absence sort la date du total auquel la carte rapporte les dates retenues');

		// La période quitte toutes les dates retenues : la souscription n'en a plus une dans le contrat.
		$last = $this->getDeliveryDate($this->nth($cDistribution, 3));

		$this->movePeriod($eContract, new \DateTimeImmutable($last)->modify('+1 day')->format('Y-m-d'), new \DateTimeImmutable($last)->modify('+30 days')->format('Y-m-d'));

		$cards = $this->contractCards($eStructureAmap, $eCustomer);

		$this->assertFalse(str_contains($cards, '0 sur 0'), 'la carte d\'une souscription sans date dans le contrat dit « 0 sur 0 »');
		$this->assertTrue(str_contains($cards, self::figure('aucune')), 'la carte ne dit pas qu\'aucune distribution n\'est retenue');

	}

	/**
	 * Le reproche du relecteur : le navigateur partageait lui-même le montant, et n'arrondit pas un
	 * demi-centime comme `round()`. Chaque geste redemande donc l'échéancier au serveur, qui rend
	 * celui que la signature écrira.
	 */
	public function testEachGestureAsksTheServerForTheDues(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(7, 2.45);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		// Sous l'échéancier, les échéances se partagent à parts égales, et les dates d'avant la
		// saison restent dues à qui la commence : c'est le partage que ce test pèse à l'euro.
		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(20)]]);

		$this->connect($this->userEmployee);

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		$eSubscription = $this->planned($input);

		$this->assertEquals(17.15, $eSubscription['amountShown'], 'le geste ne rend pas le montant de sept dates');
		$this->assertEquals([$this->day(10) => 8.0, $this->day(20) => 9.15], $eSubscription['paymentsPlanned'], '17,15 € en deux échéances ne se partagent pas à l\'euro, les centimes sur la dernière');

		$this->assertEquals([
			['#subscription-rule-dates', 'innerHtml', SubscriptionUi::getSubscribeRuleDates([$this->day(10) => 8.0, $this->day(20) => 9.15])],
			['#subscription-counter-amount, .amap-subscription-kept-amount', 'innerHtml', \util\TextUi::money(17.15)]
		], $this->renderFigures($input), 'la réponse renvoie autre chose que l\'échéancier et le montant');

		// Deux dates décochées.
		$eSubscription = $this->planned(['kept' => array_slice($cDistribution->getIds(), 0, 5)] + $input);

		$this->assertEquals(12.25, $eSubscription['amountShown'], 'le montant ne suit pas les dates cochées');
		$this->assertEquals([$this->day(10) => 6.0, $this->day(20) => 6.25], $eSubscription['paymentsPlanned'], 'l\'échéancier ne suit pas les dates cochées');

		// La quantité effacée pour en saisir une autre : rien à refuser, rien à chiffrer.
		$eSubscription = $this->planned(['number' => ''] + $input);

		$this->assertEquals(NULL, $eSubscription['amountShown'], 'une quantité vide chiffre un montant');
		$this->assertEquals([$this->day(10) => NULL, $this->day(20) => NULL], $eSubscription['paymentsPlanned'], 'une quantité vide chiffre ses échéances');
		$this->assertEquals(SubscriptionUi::getAmountPlanned(NULL), $this->renderFigures(['number' => ''] + $input)[1][2], 'une quantité vide ne rend pas le tiret sous les dates');

		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'le geste écrit une souscription');

		// L'échéancier annoncé est celui de la signature.
		$this->connect($this->userProducer);

		$eSubscriptionSigned = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals([$this->day(10) => 8.0, $this->day(20) => 9.15], $this->written($eSubscriptionSigned), 'la signature n\'écrit pas l\'échéancier que le geste annonçait');

	}

	public function testAThousandthPriceIsAnnouncedAtTheCent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3, 1.025);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		// Sous l'échéancier, une échéance le jour de chaque distribution, partagées à l'euro.
		$dueDates = [$this->deliveryDate($cDistribution, 0), $this->deliveryDate($cDistribution, 1), $this->deliveryDate($cDistribution, 2)];

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => $dueDates]);

		$this->connect($this->userEmployee);

		$eSubscription = $this->planned($this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		// Sous l'échéancier, chaque date à 1,025 € se paie 1,03 € (G11-03b) : la saison vaut 3,09 €,
		// sur l'écran comme dans les échéances.
		$this->assertEquals(3.09, $eSubscription['amountShown'], 'trois dates à 1,025 € ne s\'annoncent pas au centime');
		$this->assertEquals([$dueDates[0] => 1.0, $dueDates[1] => 1.0, $dueDates[2] => 1.09], $eSubscription['paymentsPlanned'], 'les centimes qui restent ne vont pas à la dernière échéance');
		$this->assertEquals($eSubscription['amountShown'], round(array_sum($eSubscription['paymentsPlanned']), 2), 'les échéances annoncées ne valent pas le montant annoncé');

		$this->connect($this->userProducer);

		$eSubscriptionSigned = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals($eSubscription['paymentsPlanned'], $this->written($eSubscriptionSigned), 'la signature n\'écrit pas l\'échéancier annoncé');

	}

	/** Le premier rendu, sans geste : la ligne du montant puis le compteur lisent le même centime. */
	public function testTheFormOpensAtTheCent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene(7, 3.335);

		// Réglée sur facture, la saison se chiffre d'un bloc au prix exact ; réglée date par date, elle
		// sommerait des dates arrondies (G11-03b, `SubscriptionSeasonByDate`).
		$this->tune($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY]);

		$this->assertTrue(str_contains($this->subscribeFormAsPage($eStructureAmap, $eContract, FALSE), '<span class="amap-subscription-kept-amount">'.\util\TextUi::money(23.35).'</span>'), 'la ligne du montant s\'ouvre au millième');

		// Aucune absence : les 7 dates sont retenues, et le compteur sort.
		$this->tune($eContract, ['absencesMax' => 0]);

		$form = $this->subscribeFormAsPage($eStructureAmap, $eContract, FALSE);

		$this->assertTrue(str_contains($form, '<span id="subscription-counter-amount">'.\util\TextUi::money(23.35).'</span>'), 'le compteur s\'ouvre au millième');
		$this->assertFalse(str_contains($form, '23,345'), 'le formulaire de l\'adhérent montre un millième que ses échéances ne se partagent pas');

	}

	/**
	 * La carte de « Mes contrats » lit le montant que les échéances se partagent. Sept dates à
	 * 3,335 € se paient chacune 3,34 € sous l'échéancier : les trois échéances valent 23,38 €, et le
	 * produit au millième, 23,345 €, ne se lit nulle part.
	 */
	public function testTheSignedCardReadsTheCentItsDuesShare(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(7, 3.335);

		// Sous l'échéancier, les échéances se partagent à parts égales, et les dates d'avant la
		// saison restent dues à qui la commence : c'est le partage que ce test pèse à l'euro.
		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(20), $this->day(30)]]);

		$eCustomer = $this->customer($eStructureAmap, 'Maud');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$written = $this->written($eSubscription);

		$this->assertEquals(3.335, SubscriptionLib::getById($eSubscription['id'], ['unitPrice'])['unitPrice'], 'témoin : le prix figé n\'est plus au millième, ce test ne prouve donc rien');
		$this->assertEquals([7.0, 7.0, 9.38], array_values($written), 'témoin : les échéances ne se partagent pas 23,38 €');

		$cards = $this->contractCards($eStructureAmap, $eCustomer);

		$this->assertTrue(
			str_contains($cards, self::figure(\util\TextUi::money(round(array_sum($written), 2)))),
			'la carte d\'une souscription signée n\'affiche pas la somme de ses échéances'
		);
		$this->assertFalse(str_contains($cards, '23,345'), 'la carte d\'une souscription signée montre un millième que ses échéances ne se partagent pas');

	}

	public function testOnlyAMemberAsksForASubscribableContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, self::PRICE);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		// Le producteur n'a pas de fiche d'adhérent dans le collectif.
		$this->connect($this->userProducer);
		$this->assertTrue($this->executePageAction('amap/subscription:planned', $input) instanceof \NotAction, 'qui n\'est pas adhérent du collectif lit le montant d\'un contrat');

		$this->connect($this->userEmployee);
		$this->assertTrue($this->executePageAction('amap/subscription:planned', $input) instanceof \ViewAction, 'la sonde ne passe pas la porte avec un adhérent : elle vise à côté');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscription:planned', ['contract' => 0] + $input)[0], 'un contrat qui n\'existe pas se chiffre');

		$this->connect(self::USER);
		$this->tune($eContract, ['status' => Contract::ARCHIVED]);

		$this->connect($this->userEmployee);
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscription:planned', $input)[0], 'un contrat qui ne se souscrit plus se chiffre encore');

	}

	public function testAnOrderByDateStartsAtZeroAndFollowsItsBoxes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, 3.5);
		[$eProductSecond] = $this->orderByDate($eStructureAmap, $eContract);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		// Sous l'échéancier, une échéance le jour de la première distribution, une le jour de la
		// dernière : le partage à l'euro répartit la commande sur les deux, quelle que soit la date de
		// ses cases.
		$dueDates = [$this->deliveryDate($cDistribution, 0), $this->deliveryDate($cDistribution, 3)];

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => $dueDates]);

		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire');

		// Partagé à l'euro, un montant nul ne laisse rien aux échéances d'après la première, que
		// l'annonce cache comme la fiche (`SubscriptionPaymentLib::getPlanned()`).
		$this->assertEquals([$dueDates[0] => 0.0], $data->eSubscription['paymentsPlanned'], 'une commande vide n\'annonce pas sa première échéance à zéro, seule');

		$eDistribution = $this->nth($cDistribution, 0);

		$input = $this->postGrid($eContract, $eCustomer, $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '2',
			$eDistribution['id'].'_'.$eProductSecond['id'] => '1'
		]);

		$this->assertEquals([$dueDates[0] => 6.0, $dueDates[1] => 6.0], $this->planned($input)['paymentsPlanned'], 'l\'échéancier ne suit pas les cases de la commande');

		// Le montant de chaque date et la rangée « Total » viennent de la même réponse : le navigateur ne
		// somme pas les cases. L'adhérent n'a pas de tuiles.
		$amounts = array_fill_keys($cDistribution->getIds(), 0.0);
		$amounts[$eDistribution['id']] = 12.0;

		$this->assertEquals([
			['#subscription-rule-dates', 'innerHtml', SubscriptionUi::getSubscribeRuleDates([$dueDates[0] => 6.0, $dueDates[1] => 6.0])],
			...$this->orderFigures($input, $amounts, [$eProduct['id'] => 2.0, $eProductSecond['id'] => 1.0], 12.0)
		], $this->renderPlanned($input), 'la réponse d\'une commande par date ne renvoie pas l\'échéancier et les chiffres de la grille');

	}

	/**
	 * La carte et le formulaire comptent par la même lecture (`SubscriptionLib::getDistributionsNew()`) :
	 * une date dont les commandes sont fermées reste au contrat et ne compte plus dans ce qu'il exige.
	 */
	public function testTheCardCountsWhatTheFormRequires(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene(self::WEEKS, self::PRICE);
		$this->orderByDate($eStructureAmap, $eContract);

		$this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		// Une commande par date ne porte que son minimum, quoi que son réglage ait gardé d'une saison.
		$this->tune($eContract, ['distributionsMin' => 6, 'absencesMin' => 2, 'absencesMax' => 2]);

		$this->connect($this->userEmployee);

		$this->assertTrue(str_contains($this->openCard($eContract), self::figure('au moins 6 distributions sur '.self::WEEKS)), 'la carte d\'une commande par date annonce un nombre exact que son formulaire n\'exige pas');

		$this->connect(self::USER);
		$this->tune($eContract, ['distributionsMin' => self::WEEKS]);
		$this->connect($this->userEmployee);

		$orderEndAt = \shop\Date::model()
			->select('orderEndAt')
			->whereId($this->nth($cDistribution, 0)['shopDate'])
			->get()['orderEndAt'];

		$this->setClock(new \DateTimeImmutable($orderEndAt)->modify('+1 minute')->format('Y-m-d H:i:s'));

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire');

		$this->assertEquals([self::WEEKS, self::WEEKS - 1], [$data->cDistributionRemaining->count(), $data->minimum], 'le décor ne ferme pas les commandes de la première date');
		$this->assertTrue(str_contains($this->openCard($eContract), self::figure('au moins '.(self::WEEKS - 1).' distributions sur '.self::WEEKS)), 'la carte annonce un minimum que le formulaire n\'exige pas');

	}

	public function testAnUnknownAmountReadsAsADashAndTheWalletListsItsRechargeMethods(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene(self::WEEKS, self::PRICE);

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10)], 'paymentCheckOrder' => 'zzOrdre du verger', 'paymentMethods' => [\payment\MethodLib::getByFqn($eContract['producer']['producer'], \payment\MethodLib::CHECK)['id']]]);

		// `subscribeForm()` rend le formulaire sans formule choisie, sous un minimum.
		$form = $this->subscribeForm($eStructureAmap, $eContract, FALSE);

		$this->assertEquals([$this->day(10) => NULL], SubscriptionPaymentLib::getPlanned($eContract, NULL), 'une échéance sans formule porte un montant');
		$this->assertEquals(\util\TextUi::none(), SubscriptionUi::getAmountPlanned(NULL), 'une échéance sans montant ne se lit pas par un tiret');
		$this->assertTrue(str_contains($form, '<span id="subscription-counter-amount">'.\util\TextUi::none().'</span>'), 'le compteur sans formule ne se lit pas par un tiret');
		$this->assertTrue($eContract['cMethodAccepted']->notEmpty() and str_contains($form, ContractUi::getRulePayment($eContract)), 'le décor n\'accepte aucun moyen : la sonde de la cagnotte vise à côté');

		// Sous la cagnotte, les moyens sont ceux de la recharge, que « Mon règlement » nomme à la suite
		// du mode, aux mots de la fiche du contrat.
		$this->tune($eContract, ['paymentMode' => Contract::WALLET]);

		$form = $this->subscribeForm($eStructureAmap, $eContract, FALSE);

		$this->assertTrue(str_contains($form, ContractUi::getRulePayment($eContract)), 'la cagnotte ne liste pas ses moyens de recharge');
		$this->assertTrue(str_contains($form, 'zzOrdre du verger'), 'la cagnotte perd l\'ordre du chèque');

	}

	/**
	 * Le balayage du relecteur, tenu ici : l'aperçu et la signature ne partagent pas un résultat mais
	 * un calcul, et l'égalité se prouve donc sur ce qui les avait séparés, une quantité de formule qui
	 * s'arrondit, des parts fractionnaires, un prix au millième.
	 */
	public function testThePreviewEqualsTheSignatureOverASeason(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution] = $this->scene(11, 2.45);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$formulas = [];

		foreach([2.45, 3.335, 7.115, 1.025] as $price) {
			foreach([1.0, 1.5, 3.0] as $number) {

				$eProduct = $this->formulaOf($eContract, $price, $number);

				// Les parts décimales de la boucle, que seule une formule au poids admet.
				$this->weigh($eProduct);

				$formulas[] = [$price, $number, $eProduct];

			}
		}

		$couples = 0;
		$gaps = [];

		foreach($formulas as [$price, $number, $eProduct]) {

			foreach([1, 3, 0.33, 1.5] as $parts) {

				foreach([1, 3, 11] as $dates) {

					// De une à quatre échéances à venir, une échéance passée devant une fois sur deux.
					$this->tunePaymentDates($eContract, 1 + $couples % 4, $couples % 2 === 1);

					$case = $price.' € × '.$number.', '.$parts.' part(s), '.$dates.' date(s), '.count($eContract['paymentDates']).' échéance(s) posée(s)';

					$input = ['number' => (string)$parts] + $this->post($eContract, $eCustomer, $eProduct, $ePoint, array_slice($cDistribution->getIds(), 0, $dates));

					$this->connect($this->userEmployee);

					$eSubscription = $this->planned($input);

					$this->connect($this->userProducer);

					$written = $this->writtenDue($this->subscribeSigned($eStructureAmap, $eContract, ['customer' => $this->customer($eStructureAmap, 'Couple '.$couples)['id']] + $input));

					if($eSubscription['paymentsPlanned'] !== $written or $eSubscription['amountShown'] !== round(array_sum($written), 2)) {
						$gaps[] = $case.' : '.json_encode($eSubscription['paymentsPlanned']).' annoncé, '.json_encode($written).' signé';
					}

					$couples++;

				}

			}

		}

		$this->assertEquals(144, $couples, 'le balayage ne couvre pas ses 144 couples');
		$this->assertEquals([], $gaps, 'l\'aperçu annonce un échéancier que la signature n\'écrit pas');

	}

	/** Les deux écarts que le relecteur a mesurés sur une saison, en nombres du décor. */
	public function testTheWitnessesOfASeasonAreSigned(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution] = $this->scene(11, 2.45);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		// Les deux écarts sont ceux du montant ; les échéances se partagent à parts égales et à l'euro,
		// sous l'échéancier, sans dépendre du jour où tombent les distributions.
		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(-2), $this->day(10), $this->day(20)]]);

		// Une formule de 1,5 unité à 7,115 €, 0,33 part, 11 dates : la quantité de produit s'arrondit à
		// 0,5 à la signature, et l'aperçu l'arrondit comme elle : 0,5 × 7,115 € se paient 3,56 € la
		// date, 39,16 € les onze.
		$eProductRounded = $this->formulaOf($eContract, 7.115, 1.5);
		$this->weigh($eProductRounded);
		// Une formule de 3 unités à 3,335 €, 3 parts, 1 date : 30,015 € que l'ordre des
		// multiplications en flottants arrondissait à 30,01 € d'un côté et 30,02 € de l'autre.
		$eProductOrdered = $this->formulaOf($eContract, 3.335, 3.0);

		$this->connect($this->userEmployee);

		$eSubscriptionRounded = $this->planned(['number' => '0.33'] + $this->post($eContract, $eCustomer, $eProductRounded, $ePoint, $cDistribution->getIds()));
		$eSubscriptionOrdered = $this->planned(['number' => '3'] + $this->post($eContract, $eCustomer, $eProductOrdered, $ePoint, [$this->nth($cDistribution, 0)['id']]));

		$this->assertEquals([39.16, [$this->day(10) => 19.0, $this->day(20) => 20.16]], [$eSubscriptionRounded['amountShown'], $eSubscriptionRounded['paymentsPlanned']], 'l\'aperçu n\'arrondit pas la quantité de produit comme la signature');
		$this->assertEquals([30.02, [$this->day(10) => 15.0, $this->day(20) => 15.02]], [$eSubscriptionOrdered['amountShown'], $eSubscriptionOrdered['paymentsPlanned']], 'l\'aperçu ne multiplie pas dans l\'ordre de la signature');

		$this->connect($this->userProducer);

		$this->assertEquals($eSubscriptionRounded['paymentsPlanned'], $this->written($this->subscribeSigned($eStructureAmap, $eContract, ['number' => '0.33'] + $this->post($eContract, $this->customer($eStructureAmap, 'Maud'), $eProductRounded, $ePoint, $cDistribution->getIds()))), 'la signature n\'écrit pas les 39,16 € annoncés');
		$this->assertEquals($eSubscriptionOrdered['paymentsPlanned'], $this->written($this->subscribeSigned($eStructureAmap, $eContract, ['number' => '3'] + $this->post($eContract, $this->customer($eStructureAmap, 'Rose'), $eProductOrdered, $ePoint, [$this->nth($cDistribution, 0)['id']]))), 'la signature n\'écrit pas les 30,02 € annoncés');

	}

	/**
	 * Une commande par date somme ses cases : la base le fait en décimal une fois les cases écrites,
	 * l'aperçu en entiers avant qu'elles le soient. Sous l'échéancier, trois fois 1,025 € valent
	 * 3,07 €, comme leur ligne de vente, des deux côtés.
	 */
	public function testThePreviewEqualsTheSignatureOverAnOrderByDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, 1.025);
		$this->orderByDate($eStructureAmap, $eContract);

		$products = [$eProduct, $this->formula($eContract, 3.335), $this->formula($eContract, 7.115)];

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		// Le témoin pèse la somme des cases et les centimes de la dernière échéance, sous l'échéancier, à
		// l'euro, sur trois échéances fixes ; le balayage fait varier leur nombre (`tunePaymentDates()`).
		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(20), $this->day(30)]]);

		$this->connect($this->userEmployee);

		$input = $this->postGrid($eContract, $eCustomer, $ePoint, [$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '3']);
		$eSubscription = $this->planned($input);

		// Sous l'échéancier, la case vaut ce que sa ligne de vente calcule : 3 × 1,025 € y valent 3,07 €,
		// et non la somme exacte, 3,075 €, arrondie à 3,08 €.
		$this->assertEquals([3.07, [$this->day(10) => 1.0, $this->day(20) => 1.0, $this->day(30) => 1.07]], [$eSubscription['amountShown'], $eSubscription['paymentsPlanned']], 'trois fois 1,025 € ne s\'annoncent pas comme leur ligne de vente les compte');

		// Une quantité au millième s'annonce comme la colonne l'arrondira : 1,01 × 1,025 € et non
		// 1,00 × 1,025 €.
		$eSubscription = $this->planned($this->postGrid($eContract, $eCustomer, $ePoint, [$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '1.005']));

		$this->assertEquals(1.04, $eSubscription['amountShown'], 'une quantité au millième ne s\'annonce pas à l\'échelle de sa colonne');

		$couples = 0;
		$gaps = [];

		foreach($products as $position => $eProductOrdered) {

			foreach(['1', '1.5', '3', '1.005', '2.675', '0.335'] as $number) {

				foreach([1, 3] as $dates) {

					foreach([1, 2, 3, 4] as $payments) {

						$this->connect(self::USER);
						$this->tunePaymentDates($eContract, $payments, $couples % 2 === 1);

						$cells = [];

						for($date = 0; $date < $dates; $date++) {
							$cells[$this->nth($cDistribution, $date)['id'].'_'.$eProductOrdered['id']] = $number;
						}

						// Une case d'un autre produit sur la dernière date : la somme mêle deux prix.
						$cells[$this->nth($cDistribution, 3)['id'].'_'.$products[($position + 1) % 3]['id']] = '2';

						$this->connect($this->userEmployee);

						$eSubscription = $this->planned($this->postGrid($eContract, $eCustomer, $ePoint, $cells));

						$this->connect($this->userProducer);

						$written = $this->writtenDue($this->engageGrid($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Couple '.$couples), $ePoint, $cells));

						if($eSubscription['paymentsPlanned'] !== $written or $eSubscription['amountShown'] !== round(array_sum($written), 2)) {
							$gaps[] = json_encode($cells).', '.$payments.' échéance(s) : '.json_encode($eSubscription['paymentsPlanned']).' annoncé, '.json_encode($written).' signé';
						}

						$couples++;

					}

				}

			}

		}

		$this->assertEquals(144, $couples, 'le balayage ne couvre pas ses 144 couples');
		$this->assertEquals([], $gaps, 'l\'aperçu d\'une commande par date annonce un échéancier que la signature n\'écrit pas');

	}

	/**
	 * Une formule pas encore cochée et une quantité à zéro sont des saisies en cours : rien ne se
	 * chiffre, rien ne se refuse. Une quantité que l'envoi refuserait garde son message sous le
	 * champ, et les chiffres de la saisie d'avant ne restent pas à l'écran.
	 */
	public function testATypedEntryIsNotRefusedAndARefusedOneReadsAsDashes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, self::PRICE);
		$this->formula($eContract, 20.0);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		// Les tirets se lisent sur des échéances qui ne dépendent pas des dates cochées : sous
		// l'échéancier, celles d'avant la saison restent dues.
		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(20)]]);

		$this->connect($this->userEmployee);

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		$dashes = [
			['#subscription-rule-dates', 'innerHtml', SubscriptionUi::getSubscribeRuleDates([$this->day(10) => NULL, $this->day(20) => NULL])],
			['#subscription-counter-amount, .amap-subscription-kept-amount', 'innerHtml', \util\TextUi::none()]
		];

		foreach([
			'aucune formule cochée' => ['product' => ''],
			'une quantité à zéro' => ['number' => '0'],
			'une quantité « 0, » en cours de frappe' => ['number' => '0.0'],
			'une quantité vide' => ['number' => '']
		] as $case => $typed) {

			$data = $this->plannedData($typed + $input);

			$this->assertEquals(NULL, $data->fw, $case.' : la saisie en cours est refusée');
			$this->assertEquals($dashes, $this->renderFigures($typed + $input), $case.' : la saisie en cours chiffre un montant');

		}

		foreach([
			'une quantité négative' => ['number' => '-1'],
			'une quantité qui n\'est pas un nombre' => ['number' => 'abc'],
			'une quantité hors du schéma' => ['number' => '99999999'],
			'une formule d\'un autre contrat' => ['product' => (string)$this->product(4.0)['id']]
		] as $case => $refused) {

			$data = $this->plannedData($refused + $input);

			$this->assertTrue($data->fw instanceof \FailWatch, $case.' : la saisie passe sans message');
			$this->assertEquals([array_key_first($refused)], array_values(array_unique(array_map(fn(array $fail) => explode('.', explode('::', $fail[0])[1])[0], $data->fw->format()))), $case.' : le refus ne se pose pas sous son champ');
			$this->assertEquals($dashes, $this->renderFigures($refused + $input), $case.' : le montant de la saisie d\'avant reste à l\'écran');
			$this->assertTrue(in_array('errors', array_column($this->renderClient($refused + $input), 0), TRUE), $case.' : la réponse ne porte pas le message');

		}

		$this->assertEquals([], $this->renderClient($input), 'une saisie valide rend un message');

		// Le premier rendu : l'adhérent part de la formule la moins chère, celui qui inscrit d'aucune.
		$eProductCheapest = $this->formulaOfAs(self::USER, $eContract, 5.0);

		$this->connect($this->userEmployee);

		$eSubscription = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire')->eSubscription;

		$this->assertEquals([$eProductCheapest['id'], 20.0], [$eSubscription['product']['id'], $eSubscription['amountShown']], 'le formulaire de l\'adhérent ne s\'ouvre pas sur la formule la moins chère');

		$eSubscriptionOther = SubscriptionLib::getNew($eContract);
		SubscriptionLib::preparePlanned($eSubscriptionOther);
		SubscriptionLib::prepareAmountsNew($eSubscriptionOther, $cDistribution, TRUE);

		$this->assertEquals([TRUE, NULL], [$eSubscriptionOther['product']->empty(), $eSubscriptionOther['amountShown']], 'le formulaire de celui qui inscrit s\'ouvre sur une formule qu\'il n\'a pas choisie');

		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'un geste écrit une souscription');

	}

	/**
	 * Un geste se paie à chaque frappe : il ne relit ni les adhérents du collectif, ni l'adhésion, ni
	 * les places, ni la charte, que l'envoi relira. Le plafond est un cliquet : il ne se relève que d'une
	 * lecture que le geste doit faire, ou qu'une sélection partagée lui impose, dite avec sa raison sur
	 * la constante.
	 */
	public function testAGestureDoesNotPayForTheWholeScreen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(self::WEEKS, self::PRICE);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(20)]]);

		$this->connect($this->userEmployee);

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		// Un premier appel paie ce que le processus mémoïse ensuite.
		$this->planned($input);

		$season = $this->countQueries(fn() => $this->planned($input));

		$this->connect(self::USER);
		$this->orderByDate($eStructureAmap, $eContract);
		$this->connect($this->userEmployee);

		$inputGrid = $this->postGrid($eContract, $eCustomer, $ePoint, [$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '2']);

		$this->planned($inputGrid);

		$orderByDate = $this->countQueries(fn() => $this->planned($inputGrid));

		$this->assertTrue($season <= self::QUERIES_SEASON, 'un geste sur une saison coûte '.$season.' requêtes, plus que les '.self::QUERIES_SEASON.' du cliquet');
		$this->assertTrue($orderByDate <= self::QUERIES_ORDER_BY_DATE, 'un geste sur une commande par date coûte '.$orderByDate.' requêtes, plus que les '.self::QUERIES_ORDER_BY_DATE.' du cliquet');

	}

	/**
	 * La marche « Mon engagement » de l'adhérent relit l'adhésion qu'il renouvelle en s'engageant : le
	 * tarif qu'il a coché, « Par défaut » quand c'est celui que le formulaire coche d'office, et la
	 * cotisation dans la somme. Le tarif posté ne vaut que s'il est l'un de ceux du collectif, et rien
	 * ne se relit sans adhésion à renouveler. Le premier rendu et chaque geste disent la même chose.
	 */
	public function testMyCommitmentRereadsWhatIChose(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(self::WEEKS, self::PRICE);

		$cMembershipPrice = $this->priceMembership($eStructureAmap, [15.0, 40.0]);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->runMembership($eStructureAmap, $eCustomer, $this->day(10));

		$this->assertTrue($this->day(10) < $this->getDeliveryDate($this->nth($cDistribution, 0)), 'témoin : l\'adhésion ne couvre pas la première distribution');

		$this->connect($this->userEmployee);
		$this->forgetSeed();

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire');
		$eMembershipRenewal = $data->eSubscription['eMembershipRenewal'];

		if($this->assertDecorPresent($eMembershipRenewal->notEmpty(), 'une adhésion à renouveler en s\'engageant') === FALSE) {
			return;
		}

		$eMembershipPriceChecked = $eMembershipRenewal['eMembershipPriceChecked'];
		$eMembershipPriceOther = $cMembershipPrice->find(fn(MembershipPrice $e) => $e->is($eMembershipPriceChecked) === FALSE)->first();
		$amount = $data->eSubscription['amountShown'];

		$this->assertEquals(self::WEEKS * self::PRICE, $amount, 'le décor ne chiffre pas le contrat au premier rendu');

		$this->assertTrue($data->eSubscription['eMembershipPrice']->is($eMembershipPriceChecked), 'le premier rendu ne relit pas le tarif coché d\'office');
		$this->assertTrue($data->eSubscription['membershipDefault'], 'le premier rendu ne dit pas « Par défaut » du tarif coché d\'office');
		$this->assertEquals(['contract' => $amount, 'membership' => $eMembershipPriceChecked['amount'], 'total' => round($amount + $eMembershipPriceChecked['amount'], 2)], $data->eSubscription['share'], 'le premier rendu ne somme pas la cotisation du tarif coché d\'office');

		$this->assertEquals(1, \amap\SubscriptionUi::getSubscribeSteps($data->eContract, $data->eSubscription)['membership'], 'deux tarifs ne font pas de « Mon adhésion » la première marche');

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		$eSubscription = $this->planned(['price' => (string)$eMembershipPriceChecked['id']] + $input);

		$this->assertTrue($eSubscription['eMembershipPrice']->is($eMembershipPriceChecked) and $eSubscription['membershipDefault'], 'un geste qui garde le tarif coché d\'office ne relit pas « Par défaut »');
		$this->assertEquals($data->eSubscription['share'], $eSubscription['share'], 'un geste qui garde le tarif coché d\'office ne relit pas la somme du premier rendu');

		$eSubscription = $this->planned(['price' => (string)$eMembershipPriceOther['id']] + $input);

		$this->assertTrue($eSubscription['eMembershipPrice']->is($eMembershipPriceOther), 'un geste ne relit pas le tarif coché');
		$this->assertFalse($eSubscription['membershipDefault'], 'un autre tarif que celui coché d\'office se relit « Par défaut »');
		$this->assertEquals(['contract' => $amount, 'membership' => $eMembershipPriceOther['amount'], 'total' => round($amount + $eMembershipPriceOther['amount'], 2)], $eSubscription['share'], 'la somme ne porte pas la cotisation du tarif coché');

		// Le tarif d'un autre collectif ne nomme rien, et un geste sans tarif n'en relit aucun.
		$eMembershipPriceForeign = $this->priceForeign();

		foreach([
			'le tarif d\'un autre collectif' => ['price' => (string)$eMembershipPriceForeign['id']],
			'un geste sans tarif' => []
		] as $case => $posted) {

			$eSubscription = $this->planned($posted + $input);

			$this->assertTrue($eSubscription['eMembershipPrice']->empty() and $eSubscription['membershipDefault'] === FALSE, $case.' : la relecture nomme un tarif');
			$this->assertEquals(['contract' => $amount, 'membership' => NULL, 'total' => $amount], $eSubscription['share'], $case.' : la somme porte une cotisation');

		}

		// Le cliquet du geste qui relit l'adhésion à renouveler.
		$queries = $this->countQueries(fn() => $this->planned(['price' => (string)$eMembershipPriceOther['id']] + $input));

		$this->assertTrue($queries <= self::QUERIES_SEASON_MEMBERSHIP, 'un geste qui renouvelle l\'adhésion coûte '.$queries.' requêtes, plus que les '.self::QUERIES_SEASON_MEMBERSHIP.' du cliquet');

		// L'adhésion couvre le contrat : plus rien à renouveler, un tarif posté ne se somme pas.
		$this->connect(self::USER);
		$this->runMembership($eStructureAmap, $eCustomer, $this->getDeliveryDate($this->nth($cDistribution, self::WEEKS - 1)));
		$this->connect($this->userEmployee);
		$this->forgetSeed();

		$eSubscription = $this->planned(['price' => (string)$eMembershipPriceOther['id']] + $input);

		$this->assertTrue($eSubscription['eMembershipRenewal']->empty(), 'une adhésion qui couvre le contrat se renouvelle');
		$this->assertEquals(['contract' => $amount, 'membership' => NULL, 'total' => $amount], $eSubscription['share'], 'sans adhésion à renouveler, la somme porte une cotisation');

	}

	/**
	 * Le formulaire de plusieurs contrats : la réponse d'une section réécrit ses échéances sous
	 * l'identifiant de son contrat, et la somme de l'envoi porte la cotisation du tarif posté, borné
	 * aux tarifs du collectif du contrat. Rien ne s'écrit.
	 */
	public function testASectionOfTheSelectionSumsTheMembershipOfThePostedPrice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(7, 2.45);

		$cMembershipPrice = $this->priceMembership($eStructureAmap, [15.0, 40.0]);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(20)]]);

		$this->connect($this->userEmployee);
		$this->forgetSeed();

		$contract = $eContract['id'];

		// L'autre section de l'envoi vaut 100,50 €, tel que sa dernière réponse l'a écrit.
		$input = array_map(fn(mixed $value) => [$contract => $value], $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds())) + [
			'section' => $contract,
			'amounts' => [$contract => '', $contract + 1 => '100.5']
		];

		$eMembershipPrice = $cMembershipPrice->find(fn(MembershipPrice $e) => $e['amount'] === 40.0)->first();

		$response = $this->renderPlanned(['price' => (string)$eMembershipPrice['id']] + $input, 'plannedSelection');

		$this->assertTrue(in_array([
			'#'.SubscriptionUi::getSelectionId($contract, 'dates'),
			'innerHtml',
			SubscriptionUi::getSubscribeRuleDates([$this->day(10) => 8.0, $this->day(20) => 9.15])
		], $response, TRUE), 'la section ne réécrit pas ses échéances sous l\'identifiant de son contrat');
		$this->assertFalse(in_array('#subscription-rule-dates', array_column($response, 0), TRUE), 'la section réécrit les échéances du formulaire d\'un seul contrat');
		$this->assertTrue(in_array('#subscription-selection-share', array_column($response, 0), TRUE), 'la section ne réécrit pas la somme de l\'envoi');

		$data = $this->plannedData(['price' => (string)$eMembershipPrice['id']] + $input, 'plannedSelection');

		$this->assertEquals(['contract' => 117.65, 'membership' => 40.0, 'total' => 157.65], $data->share, 'la somme de l\'envoi ne porte pas la cotisation du tarif posté');

		// Le tarif d'un autre collectif ne compte pas, et un geste sans tarif n'en somme aucun.
		$eMembershipPriceForeign = $this->priceForeign();

		foreach([
			'le tarif d\'un autre collectif' => ['price' => (string)$eMembershipPriceForeign['id']],
			'un geste sans tarif' => []
		] as $case => $posted) {
			$this->assertEquals(['contract' => 117.65, 'membership' => NULL, 'total' => 117.65], $this->plannedData($posted + $input, 'plannedSelection')->share, $case.' : la somme porte une cotisation');
		}

		// Une saisie refusée ne chiffre ni le contrat, ni le total, et garde la cotisation.
		$this->assertEquals(['contract' => NULL, 'membership' => 40.0, 'total' => NULL], $this->plannedData(['price' => (string)$eMembershipPrice['id'], 'number' => [$contract => '-1']] + $input, 'plannedSelection')->share, 'une saisie refusée chiffre la somme');

		$this->assertEquals(0, Subscription::model()->whereContract($eContract)->count(), 'le geste écrit une souscription');

		// Le calcul seul : le tarif connu, inconnu, et un montant inconnu.
		$this->assertEquals(['contract' => 10.0, 'membership' => 40.0, 'total' => 50.0], SubscriptionLib::getShareByPrice(10.0, $cMembershipPrice, $eMembershipPrice['id']), 'un tarif connu ne se somme pas');
		$this->assertEquals(['contract' => 10.0, 'membership' => NULL, 'total' => 10.0], SubscriptionLib::getShareByPrice(10.0, $cMembershipPrice, $eMembershipPriceForeign['id']), 'un tarif inconnu se somme');
		$this->assertEquals(['contract' => NULL, 'membership' => 40.0, 'total' => NULL], SubscriptionLib::getShareByPrice(NULL, $cMembershipPrice, $eMembershipPrice['id']), 'un montant inconnu donne un total');

	}

	/**
	 * Un collectif qui exige l'adhésion sans aucun tarif : la cotisation se règle hors du logiciel.
	 * Rien ne se choisit, aucune marche « Mon adhésion », ni tenue ni d'office, et la relecture dit
	 * la période sans tarif, la même au premier rendu et après un geste.
	 */
	public function testACollectiveWithoutPriceRereadsThePeriodOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(self::WEEKS, self::PRICE);

		$this->priceMembership($eStructureAmap, []);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->runMembership($eStructureAmap, $eCustomer, $this->day(10));

		$this->connect($this->userEmployee);
		$this->forgetSeed();

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/contrats/'.$eContract['id'].'/souscrire');

		if($this->assertDecorPresent($data->eSubscription['eMembershipRenewal']->notEmpty(), 'une adhésion à renouveler en s\'engageant') === FALSE) {
			return;
		}

		$steps = \amap\SubscriptionUi::getSubscribeSteps($data->eContract, $data->eSubscription);

		$this->assertEquals([NULL, []], [$steps['membership'], $steps['fixed']], 'un collectif sans tarif fait une marche d\'adhésion');

		$eSubscription = $this->planned($this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds()));

		foreach(['le premier rendu' => $data->eSubscription, 'un geste' => $eSubscription] as $case => $e) {
			$this->assertTrue($e['eMembershipRenewal']->notEmpty(), $case.' : l\'adhésion à renouveler disparait');
			$this->assertTrue($e['eMembershipPrice']->empty() and $e['membershipDefault'] === FALSE, $case.' : la relecture nomme un tarif');
			$this->assertEquals(NULL, $e['share']['membership'], $case.' : la somme porte une cotisation');
		}

	}

	/**
	 * Le tarif d'un autre collectif, posé sur l'AMAP sans adhérent du décor dans la transaction de la méthode.
	 */
	private function priceForeign(): MembershipPrice {

		$eStructureBlank = $this->getStructure($this->amapBlank);

		return $this->inStructure($eStructureBlank, fn() => $this->setMembershipPrice($eStructureBlank, 15.0))->first();

	}

	/**
	 * L'adhésion exigée et les tarifs du collectif, sans toucher aux autres réglages du décor. Sans
	 * `build()` ni `buildIndex()` : le décor veut un état des réglages, pas le formulaire du bureau.
	 *
	 * @param float[] $amounts un tarif par montant, aucun pour une liste vide
	 */
	private function priceMembership(\structure\Structure $eStructureAmap, array $amounts): \Collection {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['membership'];

		ConfigurationLib::update($eConfiguration, ['features']);

		$cMembershipPrice = new \Collection();

		foreach($amounts as $position => $amount) {
			$cMembershipPrice->append(new MembershipPrice([
				'amap' => $eStructureAmap,
				'name' => 'zzTarif '.($position + 1),
				'amount' => $amount
			]));
		}

		MembershipPriceLib::synchronize($eStructureAmap, $cMembershipPrice);

		// `ConfigurationLib::getByStructure()` mémoïse la ligne par structure pour tout le processus.
		$this->forgetSeed();

		return MembershipPriceLib::getByAmap($eStructureAmap);

	}

	/**
	 * Une adhésion valide d'aujourd'hui à `$endAt`, sans cotisation. Sans `build()`, qui vérifierait
	 * la période et le montant d'un formulaire du bureau : le décor veut exactement cette fin.
	 */
	private function runMembership(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer, string $endAt): void {

		$eMembership = MembershipLib::getNew($eStructureAmap, $eCustomer);
		$eMembership['amount'] = NULL;
		$eMembership['startAt'] = \Clock::date();
		$eMembership['endAt'] = $endAt;

		MembershipLib::create($eMembership);

	}

	/**
	 * La marche « La signature » de celui qui inscrit vient de la même réponse, par la porte de son
	 * envoi : la relecture, les échéances, la somme et le nom de la tuile de « Qui signe ? » sont les
	 * nœuds que la réponse réécrit, et les montants sont ceux que la signature écrira.
	 */
	public function testTheOneWhoEnrollsReadsHisFiguresFromTheServer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , $ePoint, $cDistribution] = $this->scene(4, self::PRICE);

		$eProduct = $this->formulaOf($eContract, 3.335, 1.5);
		$eProductCent = $this->formulaOf($eContract, 1.1, 1.0);
		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(20)]]);

		$input = ['number' => '3'] + $this->post($eContract, $eCustomer, $eProduct, $ePoint, array_slice($cDistribution->getIds(), 0, 3));

		$this->connect($this->userProducer);

		// 3 parts de 1,5 unité à 3,335 € : 4,5 unités, 15,0075 € la distribution. Sous l'échéancier,
		// chaque date se paie 15,01 € (G11-03b), et « 3 × 15,01 € » vaut les 45,03 € de la somme : le
		// calcul reste. Sur facture, où il quitterait la somme, `SubscriptionCentTest` l'éprouve.
		$this->assertEquals(
			['#subscription-review', '#subscription-share', '#subscription-sign-title', '#subscription-rule-dates'],
			array_column($this->renderPlanned($input, 'plannedEnroll'), 0),
			'la réponse ne réécrit pas les nœuds de la marche « La signature », ou elle renvoie un échéancier que son formulaire ne rend pas'
		);

		$data = $this->plannedData($input, 'plannedEnroll');

		$this->assertEquals([15.01, 45.03, TRUE, 45.03], [$data->eSubscription['amountDistributionShown'], $data->eSubscription['amountShown'], $data->eSubscription['calculationShown'], $data->eSubscription['share']['contract']], 'la somme de celui qui inscrit ne suit pas son geste, le prix de la distribution dépasse le centime, ou le calcul qui retombe sur le montant ne reste pas');
		$this->assertTrue($data->eSubscription['customer']->is($eCustomer), 'la relecture ne nomme pas l\'adhérent posté');

		// Une part à 1,10 € : 3,30 € les trois. Le calcul tombe juste et reste après le geste qui change
		// de formule. Le témoin est choisi inexact en binaire : `1.1 * 3` vaut 3.3000000000000003,
		// que seule une comparaison au centime reconnaît pour 3,30 €.
		$data = $this->plannedData(['number' => '1', 'product' => $eProductCent['id']] + $input, 'plannedEnroll');

		$this->assertEquals([1.1, 3.3, TRUE], [$data->eSubscription['amountDistributionShown'], $data->eSubscription['amountShown'], $data->eSubscription['calculationShown']], 'un calcul qui tombe juste au centime ne reste pas dans la somme');

		$data = $this->plannedData(['product' => ''] + $input, 'plannedEnroll');

		$this->assertEquals([NULL, NULL], [$data->eSubscription['amountShown'], $data->eSubscription['share']['contract']], 'sans formule cochée, la somme garde un montant');

		// Des parts en cours de saisie laissent le produit coché : la relecture garde son nom, suivi de ce
		// qui reste à indiquer, et « Aucun produit choisi » n'y est dit que sans produit coché.
		$review = fn(array $input) => $this->renderPlanned($input, 'plannedEnroll')[0][2];

		$html = $review(['number' => '0'] + $input);

		$this->assertTrue(
			str_contains($html, encode($eProduct['name'])) and str_contains($html, 'nombre de parts à indiquer') and str_contains($html, 'Aucun produit choisi') === FALSE,
			'la relecture tait le produit coché dont les parts manquent, ou ne demande pas de les compléter'
		);

		$html = $review(['product' => ''] + $input);

		$this->assertTrue(str_contains($html, 'Aucun produit choisi') and str_contains($html, 'nombre de parts à indiquer') === FALSE, 'la relecture sans produit coché ne dit pas « Aucun produit choisi »');

		// Sur un contrat qui mêle les deux, le mot suit la formule cochée : des parts pour celle qui porte
		// sa quantité, une quantité pour celle qui la laisse à l'adhérent.
		$this->connect(self::USER);
		$eProductFree = $this->formulaOf($eContract, 2.0, NULL);
		$this->connect($this->userProducer);

		$html = $review(['number' => ''] + $input);

		$this->assertTrue(str_contains($html, 'nombre de parts à indiquer') and str_contains($html, 'quantité à indiquer') === FALSE, 'la relecture d\'une formule en parts parle de quantité sur un contrat mixte');

		$html = $review(['number' => '', 'product' => $eProductFree['id']] + $input);

		$this->assertTrue(str_contains($html, 'quantité à indiquer') and str_contains($html, 'nombre de parts') === FALSE, 'la relecture d\'une formule en quantité libre parle de parts');

		$this->connect($this->userEmployee);

		$this->assertEquals([\NotAllowedAction::class, 'canEnroll'], $this->executePage('amap/subscription:plannedEnroll', $input), 'un adhérent lit la marche « La signature » de celui qui inscrit');

		$this->connect($this->userProducer);

		$eSubscription = $this->subscribeSigned($eStructureAmap, $eContract, $input);

		$this->assertEquals(45.03, round(array_sum($this->written($eSubscription)), 2), 'la signature n\'écrit pas le montant de la somme');

		// La souscription signée a pris la seule place : un contrat complet n'inscrit plus personne,
		// et sa marche « La signature » ne répond plus à qui garde pourtant le droit d'inscrire.
		$this->connect(self::USER);
		$this->tune($eContract, ['places' => 1]);

		$this->connect($this->userProducer);

		$this->assertEquals([\NotExpectedAction::class, 'acceptEnroll'], $this->executePage('amap/subscription:plannedEnroll', $input), 'la marche « La signature » répond sur un contrat complet');

		// Un contrat archivé non plus, même sans plafond de places.
		$this->connect(self::USER);
		$this->tune($eContract, ['places' => NULL, 'status' => Contract::ARCHIVED]);

		$this->connect($this->userProducer);

		$this->assertEquals([\NotExpectedAction::class, 'acceptEnroll'], $this->executePage('amap/subscription:plannedEnroll', $input), 'la marche « La signature » répond sur un contrat qui n\'inscrit plus');

	}

	/**
	 * Le premier rendu suit la règle de la réponse à un geste : une seule formule à 5,0025 €, quatre
	 * dates, 20,01 € dus, et un prix de 5,00 € dont « 4 × 5,00 € » ne ferait que 20,00 €.
	 */
	public function testTheFirstFiguresOfTheOneWhoEnrollsAreToTheCent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene(4, 5.0025);

		// Réglée sur facture, la saison se chiffre d'un bloc au prix exact ; réglée date par date, elle
		// sommerait des dates arrondies (G11-03b, `SubscriptionSeasonByDate`).
		$this->tune($eContract, ['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY]);

		$this->connect($this->userProducer);

		$eSubscription = $this->subscribeFigures($eStructureAmap, $eContract, TRUE);

		$this->assertEquals(5.00, $eSubscription['amountDistributionShown'], 'au premier rendu, le prix de la distribution dépasse le centime');
		$this->assertEquals(20.01, $eSubscription['share']['contract'], 'au premier rendu, le montant du contrat se recalcule depuis le prix arrondi');
		$this->assertFalse($eSubscription['calculationShown'], 'au premier rendu, le calcul reste sous le montant alors qu\'il ne retombe pas sur lui');

	}

	/** La porte de l'aperçu est celle de l'écran qui rend le formulaire, état de la fiche compris. */
	public function testThePreviewKeepsTheDoorsOfItsForm(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, self::PRICE);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());

		$this->connect($this->userEmployee);
		$this->assertEquals(\ViewAction::class, $this->executePage('amap/subscription:planned', $input)[0], 'la sonde ne passe pas la porte avec un adhérent actif : elle vise à côté');

		// La fiche retirée du collectif : `canPublic()` la reconnaît encore, son état la refuse.
		$this->connect(self::USER);
		$eCustomer['status'] = \selling\Customer::INACTIVE;
		// Sans `build()` : le décor pose l'état qu'un retrait par le bureau laisse, sans ses effets.
		\selling\Customer::model()->select('status')->update($eCustomer);

		$this->connect($this->userEmployee);
		$this->assertEquals([\NotExpectedAction::class, 'acceptAmapHome'], $this->executePage('amap/subscription:planned', $input), 'une fiche retirée du collectif lit encore le montant d\'un contrat');

		$this->connect(self::USER);
		$eCustomer['status'] = \selling\Customer::ACTIVE;
		// Sans `build()` : le décor rend à la fiche l'état qu'il lui a retiré.
		\selling\Customer::model()->select('status')->update($eCustomer);

		foreach([
			'un brouillon' => ['status' => Contract::DRAFT],
			'un contrat archivé' => ['status' => Contract::ARCHIVED],
			// Une clôture des souscriptions restée après la fin : elle seule ne ferme pas le contrat.
			'un contrat dont la saison est finie' => ['status' => Contract::OPEN, 'endAt' => $this->day(-1), 'subscriptionEndAt' => $this->day(30)]
		] as $case => $values) {

			$this->connect(self::USER);
			$this->tune($eContract, $values);

			$this->connect($this->userEmployee);
			$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/subscription:planned', $input)[0], $case.' se chiffre');

		}

		$this->connect(self::USER);
		$this->tune($eContract, ['endAt' => $this->day(60), 'subscriptionEndAt' => NULL]);

		\user\ConnectionLib::setOnline(new \user\User());
		$this->forgetSeed();

		$this->assertTrue($this->executePageAction('amap/subscription:planned', $input) instanceof \ViewAction === FALSE, 'un visiteur sans compte lit le montant d\'un contrat');

	}

	/**
	 * Une case qu'une commande par date refuse garde son message. Sa date, la quantité de son produit,
	 * le montant et l'échéancier disent un tiret, les autres dates gardent leur montant.
	 */
	public function testARefusedBoxOfAnOrderByDateReadsAsDashes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(4, 3.5);
		$this->orderByDate($eStructureAmap, $eContract);

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));

		// Les tirets se lisent sur des échéances qui ne dépendent pas des cases : sous
		// l'échéancier, celles d'avant la saison restent dues.
		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(20)]]);

		$this->connect($this->userEmployee);

		$eDistribution = $this->nth($cDistribution, 0);

		// Une case valide à une autre date : elle garde son montant, sans se lire pour celui de la saisie.
		$amounts = [$eDistribution['id'] => NULL, $this->nth($cDistribution, 1)['id'] => 7.0] + array_fill_keys($cDistribution->getIds(), 0.0);

		foreach([
			'une quantité négative' => [[$eDistribution['id'].'_'.$eProduct['id'] => '-2'], [$eProduct['id'] => NULL]],
			'un produit hors du contrat' => [[$eDistribution['id'].'_'.$this->product(4.0)['id'] => '1'], [$eProduct['id'] => 2.0]]
		] as $case => [$cells, $numbers]) {

			$input = $this->postGrid($eContract, $eCustomer, $ePoint, $cells + [$this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'] => '2']);

			$dashes = [
				['#subscription-rule-dates', 'innerHtml', SubscriptionUi::getSubscribeRuleDates([$this->day(10) => NULL, $this->day(20) => NULL])],
				...$this->orderFigures($input, $amounts, $numbers, NULL)
			];

			$this->assertTrue($this->plannedData($input)->fw instanceof \FailWatch, $case.' : la case passe sans message');
			$this->assertEquals($dashes, $this->renderPlanned($input), $case.' : le montant des autres cases se lit pour celui de la saisie');
			$this->assertTrue(in_array('errors', array_column($this->renderClient($input), 0), TRUE), $case.' : la réponse ne porte pas le message');

		}

		// Une case vidée ou à zéro n'est pas un refus : rien à cette date.
		$input = $this->postGrid($eContract, $eCustomer, $ePoint, [$eDistribution['id'].'_'.$eProduct['id'] => '0', $this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'] => '2']);

		$this->assertEquals(NULL, $this->plannedData($input)->fw, 'une case à zéro est refusée');
		$this->assertEquals(7.0, $this->planned($input)['amountShown'], 'une case à zéro efface le montant des autres');

	}

	/** L'en-tête de la grille dit à quoi se rapporte le prix : « 3,80 € » seul ne dit pas si c'est le kilo. */
	public function testTheGridNamesTheUnitOfItsPrice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct] = $this->scene(4, 3.8);
		[$eProductSecond] = $this->orderByDate($eStructureAmap, $eContract);

		$eStructureFirst = $this->getStructure($this->structureFirst);
		$eProduct['unit'] = $this->inStructure($eStructureFirst, fn() => \product\UnitLib::getOneByStructure($eStructureFirst, 'kg'));
		// Sans `build()` : le décor pose une unité du producteur sur un produit qu'il a construit à la main.
		$this->inStructure($eProduct['structure'], fn() => \product\Product::model()->select('unit')->update($eProduct));

		$form = $this->subscribeFormAsPage($eStructureAmap, $eContract, FALSE);

		$this->assertTrue(str_contains($form, \util\TextUi::money(3.8).\product\UnitUi::getBy($eProduct['unit'])), 'le prix d\'un produit au kilo ne dit pas son unité');
		$this->assertTrue(str_contains(\product\UnitUi::getBy($eProduct['unit']), 'kg'), 'la sonde ne lit pas le kilo : elle vise à côté');
		$this->assertTrue(str_contains($form, \util\TextUi::money(5.0).'<'), 'le prix d\'un produit sans unité en invente une');

	}

	/** La souscription que la route d'un geste chiffre pour ce que le formulaire poste, sans l'écrire. */
	/**
	 * Les chiffres que la réponse d'un geste de l'adhérent réécrit, `[cible, méthode, html]`, sans la
	 * relecture ni la somme de « Mon engagement », que `testMyCommitmentRereadsWhatIChose()` juge sur
	 * leurs données.
	 */
	private function renderFigures(array $input): array {
		return array_values(array_filter($this->renderPlanned($input), fn(array $instruction) => in_array($instruction[0], ['#subscription-review', '#subscription-share'], TRUE) === FALSE));
	}

	private function planned(array $input, string $route = 'planned'): Subscription {
		return $this->plannedData($input, $route)->eSubscription;
	}

	/**
	 * Ce que la réponse d'une commande par date réécrit dans sa grille, `[cible, méthode, html]` : le
	 * montant de chaque date, puis la rangée « Total », sur les produits que le formulaire propose.
	 */
	private function orderFigures(array $input, array $amounts, array $numbers, ?float $amount): array {

		$instructions = [];

		foreach($amounts as $distribution => $amountDistribution) {
			$instructions[] = ['#subscription-order-amount-'.$distribution, 'innerHtml', SubscriptionUi::getOrderAmount($amountDistribution)];
		}

		$instructions[] = ['#subscription-order-total', 'outerHtml', new SubscriptionUi()->getOrderTotal($this->plannedData($input)->eSubscription['cContractProductOffered'], $numbers, $amount)];

		return $instructions;

	}

	/** Les instructions que le client exécute lui-même, `[méthode, arguments]` : le message d'un refus en est une. */
	private function renderClient(array $input, string $route = 'planned'): array {

		$view = $this->getView('amap/subscription', $route);
		$template = new \AjaxTemplate();
		$template->setData($this->plannedData($input, $route));

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $template->getData(), $template);

		$instructions = array_filter($template->formatInstructions(), fn(array $instruction) => $instruction[0] === 'js');

		return array_values(array_map(fn(array $instruction) => [$instruction[1][0][0] ?? NULL, $instruction[1][0][1] ?? NULL], $instructions));

	}

	/** La souscription signée de ce que le formulaire poste, quantité comprise. */
	private function subscribeSigned(\structure\Structure $eStructureAmap, Contract $eContract, array $input): Subscription {

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);

		SubscriptionLib::sign($eSubscription, $this->consent());

		return $eSubscription;

	}

	/** La phrase qui annonce le contrat de la scène au-dessus de sa grille, toutes ses dates restantes. */
	private function announcement(Contract $eContract, ?int $minimum, bool $forOther): string {
		return new \ReflectionMethod(SubscriptionUi::class, 'getDatesAnnouncement')->invoke(new SubscriptionUi(), $eContract, self::WEEKS, $minimum, NULL, self::WEEKS, $forOther);
	}

	/**
	 * De une à quatre échéances à venir sur le contrat, sous l'échéancier, une échéance passée
	 * devant quand `$past`. Elles tombent tous les six jours dans la saison, qui commence dans trente
	 * jours et dure au moins quatre semaines.
	 */
	private function tunePaymentDates(Contract $eContract, int $payments, bool $past): void {

		$paymentDates = $past ? [$this->day(-2)] : [];

		for($payment = 1; $payment <= $payments; $payment++) {
			$paymentDates[] = $this->day(30 + 6 * $payment);
		}

		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => $paymentDates]);

	}

	/** Une formule de plus sur le contrat, posée au nom de `$user`, le décor se montant sous un compte qui en a le droit. */
	private function formulaOfAs(int $user, Contract $eContract, float $price): \product\Product {

		$this->connect($user);

		return $this->formula($eContract, $price);

	}

	/** Une formule de ce contrat, au prix et à la quantité donnés, dans le catalogue que le décor emploie. */
	private function formulaOf(Contract $eContract, float $price, ?float $number): \product\Product {

		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];

		$eProduct = $this->product($price);

		$this->offer($eCatalog, $eProduct);
		$this->line($eContract, $eProduct, $eCatalog, $number);

		return $eProduct;

	}

	/** Les échéances écrites d'une souscription, le montant de chacune par date. */
	/** La date de livraison de la distribution de ce rang, rangées par date. */
	private function deliveryDate(\Collection $cDistribution, int $rank): string {
		return $this->getDeliveryDate($this->nth($cDistribution, $rank));
	}

	/**
	 * Les dates servies d'une souscription qui prend toutes les distributions d'une saison de paniers,
	 * comme `SubscriptionLib::prepareServed()` les pose : une par date, chacune pesant un.
	 */
	private function served(\Collection $cDistribution): array {

		$served = [];

		foreach($cDistribution as $eDistribution) {
			$served[$this->getDeliveryDate($eDistribution)] = 1;
		}

		ksort($served);

		return $served;

	}

	private function written(Subscription $eSubscription): array {

		$written = [];

		foreach(SubscriptionPaymentLib::getBySubscription($eSubscription) as $eSubscriptionPayment) {
			$written[$eSubscriptionPayment['dueAt']] = $eSubscriptionPayment['amount'];
		}

		return $written;

	}

	/**
	 * Les échéances que la fiche montre (`SubscriptionPaymentLib::findDue()`), le montant de chacune
	 * par date. Partagé à l'euro, un petit montant laisse les dernières échéances à 0 €, que la
	 * signature écrit et que la fiche et l'annonce cachent (`SubscriptionPaymentLib::getPlanned()`).
	 */
	private function writtenDue(Subscription $eSubscription): array {

		$written = [];

		foreach(SubscriptionPaymentLib::findDue(SubscriptionPaymentLib::getBySubscription($eSubscription)) as $eSubscriptionPayment) {
			$written[$eSubscriptionPayment['dueAt']] = $eSubscriptionPayment['amount'];
		}

		return $written;

	}

	/** Les conditions d'un contrat ouvert, telles que chaque section du formulaire de plusieurs contrats les pose. */
	private function openCard(Contract $eContract): string {

		$cContract = new \Collection([$eContract['id'] => $eContract]);

		SubscriptionLib::fillEngagement($cContract);

		return SubscriptionUi::getContractOpenFigures($cContract[$eContract['id']]);

	}

	/** La valeur d'une figure de carte, bornée par ses balises pour ne pas se lire au milieu d'une autre. */
	private static function figure(string $value): string {
		return '>'.$value.'<';
	}

}
