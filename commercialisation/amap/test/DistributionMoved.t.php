<?php
namespace amap;

/**
 * Ce qu'une date déplacée ou annulée laisse lire à ceux qu'elle touche (G10-12, piste A : l'état sur
 * la ligne, à la place de la date).
 *
 * Ce qui s'y prouve :
 * 1. une distribution déplacée garde le jour qu'elle a quitté quand des paniers engagés y étaient
 *    servis, le garde sur un second déplacement, et le perd quand elle y revient ; une date que
 *    personne ne retient n'en garde aucun ;
 * 2. le panneau qui déplace propose de prévenir, oui par défaut, dans un groupe que le jour saisi
 *    découvre, et ne le propose pas pour une date sans panier ;
 * 3. le déplacement prévenu écrit à l'adhérent qui a une adresse et au producteur, et rien ne part
 *    quand le jour ne change pas ; le titre de l'e-mail nomme le jour quitté et le nouveau ;
 * 4. la page passe le oui jusqu'aux e-mails et répond leur nombre, et sans le oui ne prévient pas ;
 * 5. la fiche de l'adhérent barre la date annulée, la nomme par sa cause et dit ce qu'elle retire,
 *    écrit le jour quitté sous la date déplacée, barre le montant d'avant sur la tuile, qui compte
 *    les paniers déduits, et sur l'échéance qui a baissé ; une fiche que rien n'a touché ne barre rien, et un brouillon n'a rien
 *    perdu ;
 * 6. l'accueil garde la date annulée en tête jusqu'à son jour, sans créneau ni porte d'absence,
 *    avec ce qu'elle retire, puis passe à la suivante sans y revenir ;
 * 7. l'onglet Distributions du producteur garde la rangée de la date annulée avec ses paniers
 *    déduits, sans y compter une absence ni un brouillon, et dit d'où vient la date déplacée ; le
 *    collectif lit le tableau d'avant ;
 * 8. une date annulée ne se déplace pas : son panneau n'a pas de jour, et un jour posté pour elle
 *    n'écrit rien et ne prévient personne ;
 * 9. une commande par date garde sa date annulée à son rang dans sa grille, barrée, avec ce qu'elle
 *    retire ; l'onglet du producteur y compte une commande retirée, et la carte d'accueil la dit au
 *    nom du contrat ;
 * 10. sur un prix au millième réglé par l'échéancier, la tuile, son barré et ce que chaque ligne
 *     retire se lisent au centime : la tuile vaut la somme des échéances dues, le barré celle des
 *     échéances barrées, et les retraits des lignes leur différence, au premier retrait comme au
 *     deuxième ; sur facture, où la saison s'arrondit d'un bloc, deux dates annulées retirent tour à
 *     tour 3,34 € et 3,33 €, et la carte d'accueil dit de chacune ce que la fiche en dit ;
 * 11. après un premier déplacement dont personne n'a été prévenu, les deux e-mails du second nomment
 *     le jour annoncé aux adhérents ;
 * 12. une date que le producteur puis le collectif annulent prend la cause du collectif, l'état de la
 *     distribution, des deux côtés ;
 * 13. une souscription résiliée ne barre rien, ni sa tuile ni son échéancier, et une date annulée
 *     avant ou après la période du contrat n'entre pas dans le montant d'avant ;
 * 14. une absence que le régime de report facture retire son panier quand sa date est annulée ;
 * 15. l'accueil ne met pas en tête la livraison qu'un producteur annule ;
 * 16. le Lib refuse lui-même le jour d'une date annulée ;
 * 17. la fiche d'une souscription née d'un changement de formule renvoie à la formule précédente la date
 *     annulée qui a fait baisser ses échéances, et les barre ; une date perdue avant le changement
 *     n'y paraît pas, ni une date que l'ancienne formule sert encore ;
 * 18. le déplacement et l'annulation s'écrivent avec leur instant, que le retour au jour annoncé et
 *     le rétablissement vident, et un second déplacement porte l'instant du dernier ;
 * 19. la fiche d'une souscription signée après le déplacement lit le nouveau jour sans jour quitté,
 *     celle signée avant le rappelle ; signée après l'annulation, elle nomme la date annulée sans la
 *     barrer ni rien retirer, et sa carte d'accueil ne l'annonce pas ; un geste que rien ne date
 *     garde sa marque sur les deux ;
 * 20. une date de la formule précédente annulée avant la signature de la nouvelle n'y barre rien ;
 * 21. le montant barré est celui que la signature avait calculé, et non celui d'aujourd'hui remonté
 *     par additions ;
 * 22. la carte d'accueil dit, au centime, le même retrait que la fiche ;
 * 23. un geste fait à l'instant même de la signature compte, une seconde avant il ne compte pas ;
 * 24. le retour au jour prévu au départ écrit à l'adhérent et au producteur, nomme ce jour et lui seul,
 *     jamais le jour intermédiaire, et ne laisse aucune marque
 *     sur la fiche ;
 * 25. la livraison qu'un producteur annule s'écrit avec son instant : la fiche signée avant barre la
 *     date et le montant, celle signée après nomme la date sans rien barrer, et une annulation que
 *     rien ne date garde sa marque sur les deux ;
 * 26. en commande par date, la tuile, son barré et le « de moins » valent au centime les échéances
 *     et leur baisse, sur un témoin et sur 45 grilles de prix au millième, dont les échéances sont
 *     lues en base avant et après l'annulation ;
 * 27. une date que le producteur puis le bureau annulent garde l'instant de la livraison annulée :
 *     signée entre les deux, la fiche ne barre rien ;
 * 28. un panier déduit garde l'instant de sa déduction quand sa date d'accueil est rétablie : le brouillon signé ensuite ne barre
 *     rien, la fiche signée avant barre son panier, et une déduction que rien ne date, ou faite à
 *     l'instant de la signature, garde sa marque ;
 * 29. un déplacement lu avant une annulation et écrit après elle est refusé sous le verrou de la
 *     date, sans rien écrire, ni le jour ni le créneau posté avec lui ; lu avant que la date ne soit
 *     retirée, il est refusé par la chaîne d'erreur ;
 * 30. le sujet de l'e-mail au producteur porte le nom du collectif sans entité, et son titre
 *     l'affiche encodé ;
 * 31. l'e-mail du retour dit au producteur que ses ventes reviennent à la date, celui d'un autre
 *     déplacement qu'elles suivent la nouvelle ;
 * 32. la recopie d'un panier déduit sur la formule qui en remplace une autre garde l'instant de sa
 *     déduction, et la nouvelle signée ensuite ne barre rien.
 *
 * `SendLib::send()` n'écrit aucune ligne pour une adresse hors de `MailSetting::$devSendOnly`, vidé
 * le temps de chaque méthode : ce qui s'observe est le nombre d'e-mails remis.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de huit jeudis à 12,50 € le panier, en déduction.
 * L'horloge est figée au 1er juin 2026 : la saison part du jeudi 2 juillet et finit le 20 août.
 *
 * Lancement : dev/test package=amap file=DistributionMoved
 */
class DistributionMovedTest extends SubscriptionFixtureTest {

	const CLOCK_SEASON = '2026-06-01 10:00:00';

	private array $devSendOnly = [];

	private \structure\Structure $sceneAmap;
	private Contract $sceneContract;
	private \product\Product $sceneProduct;
	private \shop\Point $scenePoint;

	public function setUp(): void {

		parent::setUp();

		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testAMovedDateRemembersTheDayItLeft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// La sixième date reste hors de la souscription : personne ne la lit comme la sienne.
		[, , $cDistribution] = $this->movedScene('Camille', released: [5]);

		$eDistribution = $this->nth($cDistribution, 3);

		$this->assertEquals(NULL, DistributionLib::getById($eDistribution['id'])['movedFrom'], 'une date qui n\'a pas bougé porte un jour quitté');

		$this->move($eDistribution, '2026-07-25');
		$this->assertEquals('2026-07-23', DistributionLib::getById($eDistribution['id'])['movedFrom'], 'la date déplacée ne garde pas le jour qu\'elle a quitté');

		$this->move($eDistribution, '2026-07-26');
		$this->assertEquals('2026-07-23', DistributionLib::getById($eDistribution['id'])['movedFrom'], 'un second déplacement rappelle l\'étape, et non le jour annoncé aux adhérents');

		$this->move($eDistribution, '2026-07-23');
		$this->assertEquals(NULL, DistributionLib::getById($eDistribution['id'])['movedFrom'], 'revenue à son jour, la date se dit encore déplacée');

		$eDistributionFree = $this->nth($cDistribution, 5);

		$this->move($eDistributionFree, '2026-08-08');
		$this->assertEquals(NULL, DistributionLib::getById($eDistributionFree['id'])['movedFrom'], 'une date sans panier engagé garde un jour que personne n\'a lu');

	}

	public function testThePanelOffersToNotify(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->movedScene('Lea', released: [5]);

		$body = $this->panel($this->nth($cDistribution, 3));

		$this->assertEquals(1, preg_match('/<input(?=[^>]*name="notify")(?=[^>]*value="1")(?=[^>]*checked="checked")[^>]*>/', $body), 'prévenir n\'est pas le choix par défaut');
		$this->assertTrue(str_contains($body, 'data-moved=""'), 'le groupe ne porte pas la marque que le script montre au changement de jour');
		$this->assertEquals(1, preg_match('/<input(?=[^>]*name="deliveryDate")(?=[^>]*data-day="2026-07-23")(?=[^>]*oninput="AmapDistribution.changeDay\(this\)")[^>]*>/', $body), 'le jour ne porte pas la bascule du groupe');

		$body = $this->panel($this->nth($cDistribution, 5));

		$this->assertFalse(str_contains($body, 'name="notify"') or str_contains($body, 'data-day='), 'une date sans panier engagé propose de prévenir');

	}

	public function testTheMoveNotifiesWhenTheBureauSaysSo(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution, $eCustomer] = $this->movedScene('Agathe');

		// Un second adhérent sans adresse : il est servi, donc le producteur est prévenu, pas lui.
		$this->engage($this->sceneAmap, $this->sceneContract, $this->customer($this->sceneAmap, 'Anatole', email: ''), $this->sceneProduct, $this->scenePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 3);

		$this->assertEquals(0, $this->move($eDistribution, '2026-07-23', TRUE), 'un e-mail part alors que le jour n\'a pas changé');
		$this->assertEquals(2, $this->move($eDistribution, '2026-07-25', TRUE), 'le déplacement prévenu n\'écrit pas à l\'adhérent qui a une adresse et au producteur');

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);
		DistributionLib::fillWithYear(new \Collection([$eDistributionRead]));

		[$title] = MailUi::getDistributionMovedMail($this->sceneAmap, $eDistributionRead, '2026-07-23', $eCustomer, FALSE);

		$this->assertTrue(str_contains($title, 'jeudi 23 juillet') and str_contains($title, 'samedi 25 juillet'), 'le titre de l\'e-mail ne nomme pas les deux jours : '.$title);

	}

	public function testThePageNotifies(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->movedScene('Ines');

		$this->connect(self::USER);

		$post = fn(Distribution $eDistribution, string $deliveryDate, array $more) => $this->executePageAction('amap/distribution:doUpdate', [
			'id' => $eDistribution['id'],
			'deliveryDate' => $deliveryDate,
			'slotStart' => '17:00',
			'slotEnd' => '18:30'
		] + $more);

		$action = $post($this->nth($cDistribution, 3), '2026-07-25', ['notify' => '1']);

		$this->assertTrue($action instanceof \ReloadAction, 'le déplacement prévenu est refusé');

		$eDistributionRead = DistributionLib::getById($this->nth($cDistribution, 3)['id']);

		$this->assertEquals(['2026-07-25', '17:00', '18:30'], [$eDistributionRead['shopDate']['deliveryDate'], substr((string)$eDistributionRead['slotStart'], 0, 5), substr((string)$eDistributionRead['slotEnd'], 0, 5)], 'le créneau posté avec le jour ne s\'écrit pas avec lui');
		$this->assertEquals(['Distribution::movedNotified', ['count' => 2]], [
			new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action),
			new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action)
		], 'la page ne répond pas les e-mails partis');

		$action = $post($this->nth($cDistribution, 4), '2026-08-01', ['notify' => '0']);

		$this->assertEquals('Distribution::updated', new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action), 'sans le oui, la page annonce des e-mails');

		$action = $post($this->nth($cDistribution, 5), '2026-08-06', ['notify' => '1']);

		$this->assertEquals('Distribution::updated', new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action), 'le seul créneau enregistré annonce des e-mails');

	}

	public function testTheMemberRecordSaysWhatChanged(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $cDistribution] = $this->movedScene('Olive');

		$this->cancel($this->nth($cDistribution, 1));
		$this->move($this->nth($cDistribution, 3), '2026-07-25');

		// Déplacée puis annulée : la ligne dit l'annulation, pas le déplacement d'une date qui n'a plus lieu.
		$this->move($this->nth($cDistribution, 5), '2026-08-08');
		$this->cancel($this->nth($cDistribution, 5));

		$lines = $this->lines($eSubscription);

		$this->assertEquals([TRUE, FALSE, 12.5], $lines['2026-07-09'], 'la date annulée n\'est pas perdue à sa place, ou ne dit pas ce qu\'elle retire');
		$this->assertEquals([TRUE, FALSE], array_slice($lines['2026-08-08'], 0, 2), 'la date déplacée puis annulée dit encore le jour qu\'elle a quitté');
		$this->assertEquals(['2026-07-09', '2026-08-08'], array_keys(array_filter($lines, fn(array $line) => $line[0])), 'une autre date que les deux annulées est perdue');
		$this->assertEquals(['2026-07-25'], array_keys(array_filter($lines, fn(array $line) => $line[1])), 'la date déplacée, et elle seule, ne rappelle pas le jour qu\'elle a quitté');

		// Huit paniers signés, six après les deux annulations, sur deux échéances à parts égales et à
		// l'euro : 100 € en 50 et 50 €, puis 75 € en 37 et 38 €.
		$this->assertEquals([100.0, 75.0, [12.5, 12.5], [50.0, 50.0], [37.0, 38.0]], $this->amounts($eSubscription), 'la fiche ne lit pas le montant d\'avant, les deux paniers déduits ou les échéances d\'avant');
		$this->assertEquals(2, $this->distributionsWithdrawn($eSubscription), 'le montant de la saison ne compte pas les deux paniers déduits');

	}

	public function testAnUntouchedRecordStrikesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->movedScene('Nora');

		[$amountBefore, $amountShown, $withdrawn, $paymentsBefore, $payments] = $this->amounts($eSubscription);

		$this->assertTrue($payments !== [], 'témoin : la fiche n\'a pas d\'échéances');
		$this->assertEquals([$amountShown, [], $payments], [$amountBefore, $withdrawn, $paymentsBefore], 'une souscription que rien n\'a touché barre un montant');
		$this->assertEquals([], array_filter($this->lines($eSubscription), fn(array $line) => $line[0] or $line[1]), 'une souscription que rien n\'a touché annonce une date perdue ou déplacée');

	}

	public function testADraftHasLostNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->movedScene('Ursule');

		// Un brouillon, que la date annulée ensuite laisse à sept paniers comme la signée.
		$eSubscriptionDraft = $this->subscribe($this->sceneAmap, $this->sceneContract, $this->post($this->sceneContract, $this->customer($this->sceneAmap, 'Victor'), $this->sceneProduct, $this->scenePoint, $cDistribution->getIds()));

		$this->cancel($this->nth($cDistribution, 1));

		$eSubscriptionDraft = SubscriptionLib::getById($eSubscriptionDraft['id'], Subscription::getSelection());
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionDraft);

		SubscriptionDistributionLib::fillInContract($eSubscriptionDraft, $cSubscriptionDistribution);
		SubscriptionLib::fillAmounts($eSubscriptionDraft, $eSubscriptionDraft['keptInContract'], $eSubscriptionDraft['absentInContract']);
		SubscriptionDistributionLib::fillWithdrawn($eSubscriptionDraft, $cSubscriptionDistribution);

		$this->assertEquals([87.5, 87.5, 0], [$eSubscriptionDraft['amount'], $eSubscriptionDraft['amountBefore'], $eSubscriptionDraft['distributionsWithdrawn']], 'un brouillon dit avoir perdu un montant qu\'il n\'a jamais engagé');

	}

	public function testTheHomeKeepsTheCanceledDateUntilItsDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution, $eCustomer] = $this->movedScene('Rose');

		$this->tune($this->sceneContract, ['absenceDelay' => 0, 'absencesMax' => $cDistribution->count() - 1]);

		// Un second foyer, absent ce jour-là : la date annulée ne lui retire rien, sa carte l'ignore.
		$eCustomerAbsent = $this->customer($this->sceneAmap, 'Zoé');
		$eSubscriptionAbsent = $this->engage($this->sceneAmap, $this->sceneContract, $eCustomerAbsent, $this->sceneProduct, $this->scenePoint, $cDistribution);

		SubscriptionDistributionLib::absent(
			SubscriptionDistribution::model()
				->select(SubscriptionDistribution::getSelection())
				->whereSubscription($eSubscriptionAbsent)
				->whereDistribution($this->nth($cDistribution, 0))
				->get(),
			['postponedTo' => '']
		);

		// Le créneau par la page, sans changer le jour.
		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doUpdate', [
			'id' => $this->nth($cDistribution, 0)['id'],
			'deliveryDate' => '2026-07-02',
			'slotStart' => '17:00',
			'slotEnd' => '18:30'
		]), 'témoin : le créneau de la date ne s\'écrit pas');

		$this->cancel($this->nth($cDistribution, 0));

		$this->assertEquals('2026-07-09', SubscriptionDistributionLib::getHome(SubscriptionLib::getRunningByAmapAndCustomer($this->sceneAmap, $eCustomerAbsent), NULL)['shopDate']['deliveryDate'], 'l\'accueil montre la date annulée à un foyer qui y était absent');

		$home = fn() => SubscriptionDistributionLib::getHome(SubscriptionLib::getRunningByAmapAndCustomer($this->sceneAmap, $eCustomer), NULL);

		$eDistributionHome = $home();

		$this->assertEquals(['2026-07-02', Distribution::CANCELED], [$eDistributionHome['shopDate']['deliveryDate'], $eDistributionHome['status']], 'l\'accueil ne garde pas en tête la date annulée à venir');
		$this->assertEquals([TRUE, 12.5, FALSE], [
			$eDistributionHome['cSubscriptionDistribution']->first()['withdrawn'],
			$eDistributionHome['cSubscriptionDistribution']->first()['amountWithdrawn'],
			$eDistributionHome['cSubscriptionDistribution']->first()['absentDoor']
		], 'la ligne de la date annulée ne dit pas ce qu\'elle retire, ou ouvre une absence');

		$html = new HomeUi()->getDistribution($this->sceneAmap, $eDistributionHome, new \Collection());

		$slot = DistributionUi::getPointSlotValue($eDistributionHome, $eDistributionHome['cPointHome']->first());

		$this->assertTrue($slot !== NULL, 'témoin : la date annulée n\'a pas de créneau à taire');
		$this->assertFalse(str_contains($html, $slot), 'une date annulée garde son créneau');

		$this->setClock('2026-07-02 08:00:00');

		$this->assertEquals('2026-07-02', $home()['shopDate']['deliveryDate'], 'le jour même, l\'accueil a déjà quitté la date annulée');

		$this->setClock('2026-07-03 08:00:00');

		$eDistributionHome = $home();

		$this->assertEquals('2026-07-09', $eDistributionHome['shopDate']['deliveryDate'], 'passé son jour, l\'accueil ne montre pas la date suivante');
		$this->assertTrue($eDistributionHome['eDistributionPrevious']->empty(), 'passé son jour, la date annulée reste une voisine de la carte');
		$this->assertEquals(Distribution::ACTIVE, $eDistributionHome['status'], 'témoin : une date tenue se dit annulée');

	}

	public function testTheProducerReadsTheLostAndTheMovedDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->movedScene('Sam');

		$this->engage($this->sceneAmap, $this->sceneContract, $this->customer($this->sceneAmap, 'Tom'), $this->sceneProduct, $this->scenePoint, $cDistribution);

		// Un troisième foyer engagé, absent le 9 juillet, et un brouillon : la date annulée ne leur
		// déduit aucun panier, le compte du producteur reste à deux.
		$eSubscriptionAbsent = $this->engage($this->sceneAmap, $this->sceneContract, $this->customer($this->sceneAmap, 'Uma'), $this->sceneProduct, $this->scenePoint, $cDistribution);

		SubscriptionDistributionLib::absent(
			SubscriptionDistribution::model()
				->select(SubscriptionDistribution::getSelection())
				->whereSubscription($eSubscriptionAbsent)
				->whereDistribution($this->nth($cDistribution, 1))
				->get(),
			['postponedTo' => '']
		);

		$this->subscribe($this->sceneAmap, $this->sceneContract, $this->post($this->sceneContract, $this->customer($this->sceneAmap, 'Vera'), $this->sceneProduct, $this->scenePoint, $cDistribution->getIds()));

		// Une date annulée en juillet, une en août : le mois ne reprend que la sienne.
		$this->cancel($this->nth($cDistribution, 1));
		$this->cancel($this->nth($cDistribution, 6));
		$this->move($this->nth($cDistribution, 3), '2026-07-25');

		$this->connect($this->userProducer);

		$cDistributionSeason = $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/distributions')->eContract['cDistributionSeason'];

		$this->assertEquals(['2026-07-02', '2026-07-09', '2026-07-16', '2026-07-25', '2026-07-30'], $this->days($this->july($cDistributionSeason)), 'juillet n\'a pas ses quatre dates et celle qu\'il a perdue, dans l\'ordre des jours');
		$this->assertEquals([TRUE, 2.0], [$cDistributionSeason[$this->nth($cDistribution, 1)['id']]['withdrawn'], $cDistributionSeason[$this->nth($cDistribution, 1)['id']]['basketsWithdrawn']], 'la date annulée n\'a pas sa place et ses paniers déduits');
		$this->assertEquals('2026-07-23', $cDistributionSeason[$this->nth($cDistribution, 3)['id']]['movedFrom'], 'la date déplacée ne dit pas d\'où elle vient');

		$this->connect(self::USER);

		$cDistributionSeason = $this->viewData('ferme/'.$this->amap.'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/distributions')->eContract['cDistributionSeason'];

		$this->assertEquals(['2026-07-02', '2026-07-16', '2026-07-25', '2026-07-30'], $this->days($this->july($cDistributionSeason)), 'le collectif lit la date perdue');

	}

	public function testACanceledDateIsNotMoved(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->movedScene('Bruno');

		$eDistribution = $this->nth($cDistribution, 1);

		$this->assertTrue(str_contains($this->panel($eDistribution), 'name="deliveryDate"'), 'témoin : le panneau d\'une date tenue n\'a pas son jour');

		$this->cancel($eDistribution);

		$body = $this->panel($eDistribution);

		$this->assertFalse(str_contains($body, 'name="deliveryDate"') or str_contains($body, 'name="notify"'), 'le panneau d\'une date annulée offre de la déplacer ou de prévenir');
		$this->assertTrue(str_contains($body, 'name="slotStart"'), 'le panneau d\'une date annulée ne corrige plus son créneau');

		// Le scénario du relecteur : annulée sans report, le jour changé, « Prévenir » à oui.
		$this->connect(self::USER);

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('amap/distribution:doUpdate', [
			'id' => $eDistribution['id'],
			'deliveryDate' => '2026-07-11',
			'slotStart' => '17:00',
			'slotEnd' => '18:30',
			'notify' => '1'
		])[0], 'un jour posté pour une date annulée n\'est pas refusé');

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);

		$this->assertEquals(['2026-07-09', NULL, NULL], [$eDistributionRead['shopDate']['deliveryDate'], $eDistributionRead['movedFrom'], $eDistributionRead['slotStart']], 'le refus a écrit le jour, le jour quitté ou le créneau');

		// Le créneau seul, comme le panneau le poste, s'écrit encore et ne prévient personne.
		$action = $this->executePageAction('amap/distribution:doUpdate', [
			'id' => $eDistribution['id'],
			'slotStart' => '17:00',
			'slotEnd' => '18:30',
			'notify' => '1'
		]);

		$this->assertTrue($action instanceof \ReloadAction, 'le créneau d\'une date annulée ne s\'écrit plus');
		$this->assertEquals('Distribution::updated', new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action), 'le créneau d\'une date annulée annonce des e-mails');

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);

		$this->assertEquals(['2026-07-09', NULL, '17:00'], [$eDistributionRead['shopDate']['deliveryDate'], $eDistributionRead['movedFrom'], substr((string)$eDistributionRead['slotStart'], 0, 5)], 'le créneau ne s\'est pas écrit seul');

		// Sans la page : le Lib refuse lui-même le jour.
		$fw = new \FailWatch();

		DistributionLib::updateDay($eDistributionRead, ConfigurationLib::readByStructure($this->sceneAmap), '2026-07-11');

		$this->assertEquals(['Distribution::deliveryDate.canceled'], array_column($fw->get(), 1), 'le Lib déplace une date annulée, ou la refuse sous un autre nom');
		$this->assertEquals(['2026-07-09', NULL], [$eDistributionRead['shopDate']['deliveryDate'], $eDistributionRead['deliveryDateBefore']], 'le refus du Lib a posé le jour sur la date');

	}

	public function testAnOrderByDateRecordKeepsItsCanceledDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 4, privatePrice: 12.5);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$this->sceneAmap = $eStructureAmap;

		// Le 2 juillet, 1 × 12,50 € et 2 × 5 € ; le 9 juillet, 1 × 12,50 €.
		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '1',
			$this->nth($cDistribution, 0)['id'].'_'.$eProductSecond['id'] => '2',
			$this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'] => '1'
		]);

		$this->assertEquals([[], []], [$this->amounts($eSubscription)[2], array_filter($this->lines($eSubscription), fn(array $line) => $line[0])], 'témoin : une commande que rien n\'a touché barre quelque chose');

		$this->connect(self::USER);
		$this->cancel($this->nth($cDistribution, 1));

		$this->assertEquals([35.0, 22.5, [12.5]], array_slice($this->amounts($eSubscription), 0, 3), 'la tuile ne barre pas le montant d\'avant');
		$this->assertEquals([TRUE, FALSE, 12.5], $this->lines($eSubscription)['2026-07-09'], 'la date annulée n\'a plus sa rangée dans la grille, ou ne dit pas ce qu\'elle retire');

		// L'onglet Distributions du producteur compte la commande que la date a retirée.
		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());

		$this->connect($this->userProducer);

		$eDistributionWithdrawn = $this->viewData('ferme/'.$this->structureFirst.'/amap/'.$eContractRead['producer']['id'].'/contrats/'.$eContractRead['id'].'/distributions')->eContract['cDistributionSeason'][$this->nth($cDistribution, 1)['id']];

		$this->assertEquals([TRUE, 1.0], [$eDistributionWithdrawn['withdrawn'], $eDistributionWithdrawn['basketsWithdrawn']], 'le producteur ne lit pas la commande que la date annulée a retirée');

		// La carte d'accueil de l'adhérent, le 3 juillet : la date annulée en tête, au nom du contrat.
		$this->setClock('2026-07-03 08:00:00');

		$eDistributionHome = SubscriptionDistributionLib::getHome(SubscriptionLib::getRunningByAmapAndCustomer($eStructureAmap, $eCustomer), NULL);

		$this->assertEquals(['2026-07-09', Distribution::CANCELED], [$eDistributionHome['shopDate']['deliveryDate'], $eDistributionHome['status']], 'l\'accueil ne garde pas en tête la date annulée d\'une commande par date');

		$eSubscriptionDistributionHome = $eDistributionHome['cSubscriptionDistribution']->first();

		$this->assertEquals([$eContractRead['id'], 12.5], [$eSubscriptionDistributionHome['subscription']['contract']['id'], $eSubscriptionDistributionHome['amountWithdrawn']], 'la carte ne lit pas le contrat de la commande retirée, ou ce qu\'elle retire');

	}

	public function testAnOrderSignedAfterTheCancellationStrikesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 4, privatePrice: 12.5);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$this->sceneAmap = $eStructureAmap;

		// Un brouillon posé avant l'annulation du 9 juillet et signé le lendemain : sa ligne du 9
		// existe, et sa signature n'engage que le 2 juillet.
		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, [
			$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '1',
			$this->nth($cDistribution, 1)['id'].'_'.$eProduct['id'] => '1'
		]));

		$this->assertEquals([], $fails, 'témoin : la commande par date est refusée');

		$this->cancel($this->nth($cDistribution, 1));

		$this->setClock('2026-06-02 10:00:00');

		SubscriptionLib::sign($eSubscription, $this->consent());

		[$amountBefore, $amountShown, $withdrawn] = $this->amounts($eSubscription);

		$this->assertEquals(12.5, $amountShown, 'témoin : la commande signée après l\'annulation ne vaut pas sa seule date servie');
		$this->assertEquals([12.5, [], []], [$amountBefore, $withdrawn, array_filter($this->lines($eSubscription), fn(array $line) => $line[0])], 'la commande signée après l\'annulation barre une date ou un montant qu\'elle n\'a jamais engagés');

	}

	public function testTheAmountsReadAtTheCent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// 11 paniers à 3,335 € en trois échéances sous l'échéancier : chaque date se paie 3,34 €
		// (G11-03b), la saison 11 × 3,34 € = 36,74 €, et chaque date annulée en retire 3,34 €.
		[, $eSubscription, $cDistribution, $eCustomer] = $this->movedScene('Denis', weeks: 11, privatePrice: 3.335, paymentDates: ['2026-07-10', '2026-08-10', '2026-09-10'], paymentMode: Contract::SCHEDULE);

		$read = fn() => $this->amounts($eSubscription);

		// La tuile vaut la somme des échéances dues, le barré celle des échéances barrées, et les
		// retraits des lignes leur différence.
		$adds = function(array $amounts, string $step): void {

			[$amountBefore, $amountShown, $withdrawn, $duesBefore, $dues] = $amounts;

			$this->assertEquals($amountShown, round(array_sum($dues), 2), $step.', la tuile ne vaut pas la somme des échéances dues');
			$this->assertEquals($amountBefore, round(array_sum($duesBefore), 2), $step.', le montant barré ne vaut pas la somme des échéances barrées');
			$this->assertEquals(round($amountBefore - $amountShown, 2), round(array_sum($withdrawn), 2), $step.', les retraits des lignes ne valent pas le barré moins l\'affiché');

		};

		$amounts = $read();

		$this->assertEquals([36.74, 36.74, [], [12.0, 12.0, 12.74], [12.0, 12.0, 12.74]], $amounts, 'sans retrait, le montant d\'avant s\'écarte du montant, ou l\'un des deux n\'est pas au centime');
		$adds($amounts, 'sans retrait');

		$this->cancel($this->nth($cDistribution, 1));

		$amounts = $read();

		$this->assertEquals([36.74, 33.4, [3.34], [12.0, 12.0, 12.74], [11.0, 11.0, 11.4]], $amounts, 'au premier retrait, un montant n\'est pas au centime');
		$adds($amounts, 'au premier retrait');

		$this->cancel($this->nth($cDistribution, 2));

		$amounts = $read();

		$this->assertEquals([36.74, 30.06, [3.34, 3.34], [12.0, 12.0, 12.74], [10.0, 10.0, 10.06]], $amounts, 'au deuxième retrait, le montant barré a changé ou un montant n\'est pas au centime');
		$this->assertEquals(2, $this->distributionsWithdrawn($eSubscription), 'le compte des paniers déduits ne vaut pas les deux retraits, pour trois échéances barrées');
		$adds($amounts, 'au deuxième retrait');

		// La carte d'accueil dit de chaque date annulée ce que la fiche en dit : 3,34 € pour chacune.
		$this->assertEquals(['2026-07-09', 3.34], $this->homeWithdrawn($eCustomer, '2026-07-03 08:00:00'), 'la carte d\'accueil ne dit pas le retrait de la première date annulée comme la fiche');
		$this->assertEquals(['2026-07-16', 3.34], $this->homeWithdrawn($eCustomer, '2026-07-10 08:00:00'), 'la carte d\'accueil ne dit pas le retrait de la seconde date annulée comme la fiche');

	}

	public function testTheAmountsPaidAtTheDistributionLoseADateEach(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Les 11 paniers à 3,335 € de `testTheAmountsReadAtTheCent`, réglés à la distribution : chaque
		// date vaut 3,34 € comme sous l'échéancier, mais les trois dates gardées en base ne sont pas
		// des échéances : l'échéance unique porte la saison.
		[, $eSubscription, $cDistribution, $eCustomer] = $this->movedScene('Denis', weeks: 11, privatePrice: 3.335, paymentDates: ['2026-07-10', '2026-08-10', '2026-09-10'], paymentMode: Contract::SALE);

		$this->assertEquals([36.74, 36.74, [], [36.74], [36.74]], $this->amounts($eSubscription), 'sans retrait, la saison n\'est pas la somme de ses onze dates à 3,34 €');

		$this->cancel($this->nth($cDistribution, 1));

		$this->assertEquals([36.74, 33.4, [3.34], [36.74], [33.4]], $this->amounts($eSubscription), 'au premier retrait, la date annulée ne retire pas ses 3,34 €');

		$this->cancel($this->nth($cDistribution, 2));

		$this->assertEquals([36.74, 30.06, [3.34, 3.34], [36.74], [30.06]], $this->amounts($eSubscription), 'au deuxième retrait, la date annulée ne retire pas ses 3,34 €');

		$this->assertEquals(['2026-07-09', 3.34], $this->homeWithdrawn($eCustomer, '2026-07-03 08:00:00'), 'la carte d\'accueil ne dit pas les 3,34 € de la première date annulée');
		$this->assertEquals(['2026-07-16', 3.34], $this->homeWithdrawn($eCustomer, '2026-07-10 08:00:00'), 'la carte d\'accueil ne dit pas les 3,34 € de la seconde date annulée');

	}

	public function testTheAmountsOnInvoiceAlternateAtTheCent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Les 11 paniers à 3,335 € de `testTheAmountsReadAtTheCent`, sur facture : la saison vaut
		// 36,685 €, arrondis d'un bloc à 36,69 €. Chaque date annulée retire l'écart de deux saisons
		// arrondies, 36,69 € moins 33,35 €, puis 33,35 € moins 30,02 €, et non deux fois 3,34 €.
		[, $eSubscription, $cDistribution, $eCustomer] = $this->movedScene('Denis', weeks: 11, privatePrice: 3.335, paymentMode: Contract::INVOICE);

		// Les trois premiers montants seuls : une facture ne pose aucune échéance à comparer.
		$this->assertEquals([36.69, 36.69, []], array_slice($this->amounts($eSubscription), 0, 3), 'témoin : sur facture, la saison n\'est pas arrondie d\'un bloc à 36,69 €');

		$this->cancel($this->nth($cDistribution, 1));

		$this->assertEquals([36.69, 33.35, [3.34]], array_slice($this->amounts($eSubscription), 0, 3), 'au premier retrait, la date annulée ne retire pas 3,34 €');

		$this->cancel($this->nth($cDistribution, 2));

		$this->assertEquals([36.69, 30.02, [3.34, 3.33]], array_slice($this->amounts($eSubscription), 0, 3), 'au deuxième retrait, la date annulée ne retire pas 3,33 €');

		$this->assertEquals(['2026-07-09', 3.34], $this->homeWithdrawn($eCustomer, '2026-07-03 08:00:00'), 'la carte d\'accueil ne dit pas le retrait de la première date annulée comme la fiche');
		$this->assertEquals(['2026-07-16', 3.33], $this->homeWithdrawn($eCustomer, '2026-07-10 08:00:00'), 'la carte d\'accueil ne dit pas le retrait de la seconde date annulée comme la fiche, mais le poids arrondi d\'un panier');

	}

	public function testTheStruckAmountIsTheOneSigned(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// 12 paniers à 2,675 € sur facture, où la saison s'arrondit d'un bloc : 32,10 € signés. Un
		// panier retiré en laisse 11, soit 29,425 € arrondis à 29,43 €, et 29,43 € plus 2,675 € en
		// donneraient 32,11.
		[, $eSubscription, $cDistribution] = $this->movedScene('Edith', weeks: 12, privatePrice: 2.675, paymentMode: Contract::INVOICE);

		// Les trois premiers montants seuls : une facture ne pose aucune échéance à comparer.
		$this->assertEquals([32.1, 32.1, []], array_slice($this->amounts($eSubscription), 0, 3), 'témoin : la fiche signée n\'annonce pas 32,10 €');

		$this->cancel($this->nth($cDistribution, 1));

		$this->assertEquals([32.1, 29.43, [2.67]], array_slice($this->amounts($eSubscription), 0, 3), 'le montant barré n\'est pas celui que la fiche affichait avant le retrait');

	}

	public function testAMoveIsSaidOnlyToWhoSignedBeforeIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $cDistribution] = $this->movedScene('Aline');

		$eDistribution = $this->nth($cDistribution, 3);

		$movedAt = fn() => DistributionLib::getById($eDistribution['id'])['movedAt'];

		$moved = fn(Subscription $eSubscriptionRead, string $day) => $this->lines($eSubscriptionRead)[$day][1];

		$this->assertEquals(NULL, $movedAt(), 'témoin : une date qui n\'a pas bougé porte l\'instant d\'un déplacement');

		$this->setClock('2026-06-02 10:00:00');
		$this->move($eDistribution, '2026-07-25');

		$this->assertEquals('2026-06-02 10:00:00', $movedAt(), 'le déplacement ne s\'écrit pas avec son instant');

		// Une seconde souscription, signée le lendemain du déplacement : elle a engagé le samedi 25.
		$this->setClock('2026-06-03 10:00:00');

		$eSubscriptionAfter = $this->engage($this->sceneAmap, $this->sceneContract, $this->customer($this->sceneAmap, 'Basile'), $this->sceneProduct, $this->scenePoint, $cDistribution);

		$this->assertTrue($moved($eSubscription, '2026-07-25'), 'la fiche signée avant le déplacement ne rappelle pas le jour quitté');
		$this->assertFalse($moved($eSubscriptionAfter, '2026-07-25'), 'la fiche signée après le déplacement rappelle un jour qu\'elle n\'a jamais lu');

		// Sans `build()` ni le Lib, qui ne savent écrire que l'instant du geste : c'est une date
		// déplacée avant que la colonne n'existe que le décor veut.
		Distribution::model()->update($eDistribution, ['movedAt' => NULL]);

		$this->assertTrue($moved($eSubscriptionAfter, '2026-07-25'), 'un déplacement que rien ne date perd sa marque');

		Distribution::model()->update($eDistribution, ['movedAt' => '2026-06-02 10:00:00']); // Sans le Lib : le décor rend à la date l'instant que la ligne précédente lui a retiré.

		// Un second déplacement porte son propre instant : il change le jour de celle qui a signé le 3.
		$this->setClock('2026-06-04 10:00:00');
		$this->move($eDistribution, '2026-07-26');

		$this->assertEquals('2026-06-04 10:00:00', $movedAt(), 'le second déplacement garde l\'instant du premier');
		$this->assertTrue($moved($eSubscriptionAfter, '2026-07-26'), 'la fiche signée avant le second déplacement ne dit pas que sa date a bougé');

		$this->move($eDistribution, '2026-07-23');

		$this->assertEquals(NULL, $movedAt(), 'revenue à son jour, la date garde l\'instant d\'un déplacement');

	}

	public function testACancellationStrikesOnlyWhatWasSigned(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $cDistribution, $eCustomer] = $this->movedScene('Carla');

		$eDistribution = $this->nth($cDistribution, 0);

		$read = fn() => DistributionLib::getById($eDistribution['id'])->extracts(['status', 'canceledAt']);

		// Un brouillon posé avant l'annulation et signé après : sa ligne du 2 juillet existe, et sa
		// signature n'engage que les sept jeudis qui restent.
		$eCustomerAfter = $this->customer($this->sceneAmap, 'Dany');
		$eSubscriptionAfter = $this->subscribe($this->sceneAmap, $this->sceneContract, $this->post($this->sceneContract, $eCustomerAfter, $this->sceneProduct, $this->scenePoint, $cDistribution->getIds()));

		$this->setClock('2026-06-02 10:00:00');
		$this->cancel($eDistribution);

		$this->assertEquals(['status' => Distribution::CANCELED, 'canceledAt' => '2026-06-02 10:00:00'], $read(), 'l\'annulation ne s\'écrit pas avec son instant');

		$this->setClock('2026-06-03 10:00:00');

		SubscriptionLib::sign($eSubscriptionAfter, $this->consent());

		$said = fn(Subscription $eSubscriptionRead) => [
			$this->lines($eSubscriptionRead)['2026-07-02'][0],
			$this->amounts($eSubscriptionRead)
		];

		$this->assertEquals([TRUE, [100.0, 87.5, [12.5], [50.0, 50.0], [43.0, 44.5]]], $said($eSubscription), 'la fiche signée avant l\'annulation ne barre pas la date, la tuile et les deux échéances');
		$this->assertEquals([FALSE, [87.5, 87.5, [], [43.0, 44.5], [43.0, 44.5]]], $said($eSubscriptionAfter), 'la fiche signée après l\'annulation barre une date ou un montant qu\'elle n\'a jamais engagés');

		// La carte d'accueil : celle qui a perdu le 2 juillet le garde en tête, l'autre ne l'a jamais eu.
		$home = fn(\selling\Customer $eCustomerHome) => SubscriptionDistributionLib::getHome(SubscriptionLib::getRunningByAmapAndCustomer($this->sceneAmap, $eCustomerHome), NULL)['shopDate']['deliveryDate'];

		$this->assertEquals(['2026-07-02', '2026-07-09'], [$home($eCustomer), $home($eCustomerAfter)], 'la carte d\'accueil annonce la date annulée à qui a signé après, ou la tait à qui l\'a perdue');

		// Sans `build()` ni le Lib, qui ne savent écrire que l'instant du geste : c'est une date
		// annulée avant que la colonne n'existe que le décor veut.
		Distribution::model()->update($eDistribution, ['canceledAt' => NULL]);

		$this->assertEquals([TRUE, [100.0, 87.5, [12.5], [50.0, 50.0], [43.0, 44.5]]], $said($eSubscriptionAfter), 'une annulation que rien ne date perd sa marque');
		$this->assertEquals('2026-07-02', $home($eCustomerAfter), 'la carte d\'accueil tait une annulation que rien ne date');

		// Annulée de nouveau puis rétablie : l'instant suit l'état.
		Distribution::model()->update($eDistribution, ['canceledAt' => '2026-06-02 10:00:00']); // Sans le Lib : le décor rend à la date l'instant que la ligne précédente lui a retiré.

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);

		DistributionLib::restoreCollection(new \Collection([$eDistributionRead['id'] => $eDistributionRead]));

		$this->assertEquals(['status' => Distribution::ACTIVE, 'canceledAt' => NULL], $read(), 'le rétablissement garde l\'instant de l\'annulation');

	}

	public function testASecondMoveNamesTheAnnouncedDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->movedScene('Elsa');

		$eDistribution = $this->nth($cDistribution, 3);

		// Du 23 au 25 sans prévenir, puis du 25 au 26 en prévenant.
		$this->move($eDistribution, '2026-07-25');

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);

		DistributionLib::updateDay($eDistributionRead, ConfigurationLib::readByStructure($this->sceneAmap), '2026-07-26');

		$this->assertEquals(['2026-07-25', '2026-07-23'], [$eDistributionRead['deliveryDateBefore'], DistributionLib::getDeliveryDateAnnounced($eDistributionRead)], 'l\'e-mail du second déplacement nomme l\'étape, que les adhérents n\'ont jamais lue');

		DistributionLib::updateShopDate($eDistributionRead);

		// Jusqu'aux deux e-mails que `notifyMoved()` remet : celui de l'adhérent et celui du producteur.
		$mails = DistributionLib::getMovedMails(\structure\StructureLib::getById($this->sceneAmap['id']), $eDistributionRead);

		$this->assertEquals(2, count($mails), 'témoin : le second déplacement n\'écrit pas à l\'adhérent et au producteur');

		foreach($mails as [$to, , $content]) {

			$mail = implode(' ', array_filter($content, is_string(...)));

			$this->assertTrue(str_contains($mail, 'jeudi 23 juillet') and str_contains($mail, 'dimanche 26 juillet'), 'l\'e-mail à '.$to.' ne nomme pas le jour annoncé et le nouveau : '.$mail);
			$this->assertFalse(str_contains($mail, 'samedi 25 juillet'), 'l\'e-mail à '.$to.' nomme l\'étape, que personne n\'a lue : '.$mail);

		}

		// Revenue au jour annoncé, la date n'en rappelle plus : il ne reste que l'étape à nommer.
		$eDistributionRead = DistributionLib::getById($eDistribution['id']);

		DistributionLib::updateDay($eDistributionRead, ConfigurationLib::readByStructure($this->sceneAmap), '2026-07-23');

		$this->assertEquals('2026-07-26', DistributionLib::getDeliveryDateAnnounced($eDistributionRead), 'le retour au jour annoncé ne nomme pas le jour quitté');

	}

	public function testADateCanceledTwiceIsCanceledByTheAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->movedScene('Fanny');

		$eDistribution = $this->nth($cDistribution, 1);

		// Le producteur annule sa livraison, sans report.
		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/index:doCancelDelivery', [
			'id' => $eContract['producer']['producer']['id'],
			'producer' => $eContract['producer']['id'],
			'distribution' => $eDistribution['id'],
			'message' => ''
		]), 'témoin : le producteur n\'annule pas sa livraison');

		// Le badge des deux côtés nomme la cause d'après l'état de la distribution
		// (`DistributionUi::getWithdrawnBy()`) : celui de la livraison du producteur, puis celui de la date.
		$cause = fn(): array => [
			DistributionLib::getById($eDistribution['id'])['status'],
			DistributionHolder::model()
				->whereDistribution($eDistribution)
				->whereProducer($eContract['producer'])
				->getValue('status')
		];

		$this->assertEquals([Distribution::ACTIVE, DistributionHolder::CANCELED], $cause(), 'témoin : la livraison annulée ne se lit pas comme celle du producteur');

		// Puis le collectif annule la distribution : sa cause l'emporte, la même des deux côtés.
		$this->connect(self::USER);
		$this->cancel($eDistribution);

		$this->assertEquals([Distribution::CANCELED, DistributionHolder::CANCELED], $cause(), 'l\'annulation du collectif ne l\'emporte pas sur celle du producteur');

	}

	public function testAResignedOrShortenedSubscriptionStrikesNoAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->movedScene('Gaby');

		// La période du contrat s'arrête à la septième date, puis la huitième est annulée : son
		// panier n'était plus au montant, il n'entre pas dans le montant d'avant.
		$eContract['endAt'] = $this->getDeliveryDate($this->nth($cDistribution, 6));
		ContractLib::update($eContract, ['endAt']);

		$this->cancel($this->nth($cDistribution, 7));

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);

		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, $cSubscriptionDistribution);
		SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);
		SubscriptionDistributionLib::fillWithdrawn($eSubscriptionRead, $cSubscriptionDistribution);

		$this->assertEquals([87.5, 87.5, 0], [$eSubscriptionRead['amount'], $eSubscriptionRead['amountBefore'], $eSubscriptionRead['distributionsWithdrawn']], 'une date annulée hors de la période entre dans le montant d\'avant');

		// Une date de la période annulée, puis la souscription résiliée après la troisième : la tuile
		// dit ce qui reste dû, sans montant barré.
		$this->cancel($this->nth($cDistribution, 1));

		$this->assertEquals([87.5, 75.0], array_slice($this->amounts($eSubscription), 0, 2), 'témoin : la souscription en cours ne barre pas son montant d\'avant');

		$fw = new \FailWatch();

		SubscriptionLib::cancel(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()), ['endAt' => $this->getDeliveryDate($this->nth($cDistribution, 2)), 'canceledReason' => 'zztest']);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('résiliation refusée : '.json_encode($fw->get())));

		[$amountBefore, $amountShown, , $paymentsBefore, $payments] = $this->amounts($eSubscription);

		$this->assertEquals(Subscription::CANCELED, SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection())['status'], 'témoin : la souscription n\'est pas résiliée');
		$this->assertTrue($payments !== [], 'témoin : la souscription résiliée n\'a pas d\'échéance');
		$this->assertTrue($amountBefore <= $amountShown, 'une souscription résiliée barre un montant qu\'elle n\'a jamais dû');
		$this->assertEquals($payments, $paymentsBefore, 'l\'échéancier d\'une souscription résiliée montre un avant');

	}

	public function testADateBeforeThePeriodLosesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->movedScene('Hugo');

		// La période du contrat part de la deuxième date, puis la première est annulée : son panier
		// n'était plus au montant.
		$eContract['startAt'] = $this->getDeliveryDate($this->nth($cDistribution, 1));
		ContractLib::update($eContract, ['startAt']);

		$this->cancel($this->nth($cDistribution, 0));

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);

		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, $cSubscriptionDistribution);
		SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);
		SubscriptionDistributionLib::fillWithdrawn($eSubscriptionRead, $cSubscriptionDistribution);

		$this->assertEquals([87.5, 87.5, 0], [$eSubscriptionRead['amountShown'], $eSubscriptionRead['amountBefore'], $eSubscriptionRead['distributionsWithdrawn']], 'une date annulée avant la période entre dans le montant d\'avant');

	}

	public function testABilledAbsenceIsWithdrawnWithItsDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->movedScene('Iris');

		// En report, une absence reste facturée : la date annulée retire son panier comme un autre.
		$this->tune($eContract, ['absence' => Contract::POSTPONE]);

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(['id'])
			->whereSubscription($eSubscription)
			->whereDistribution($this->nth($cDistribution, 1))
			->get();

		// Sans `absent()` ni `build()`, qui exigeraient une date de report : le décor veut l'absence
		// facturée que le régime laisse sans date d'accueil.
		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['status']);

		$read = function() use($eSubscription): array {

			$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
			$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);

			SubscriptionDistributionLib::fillInContract($eSubscriptionRead, $cSubscriptionDistribution);
			SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);
			SubscriptionDistributionLib::fillWithdrawn($eSubscriptionRead, $cSubscriptionDistribution);

			return [$eSubscriptionRead['amountBefore'], $eSubscriptionRead['amountShown'], array_sum($cSubscriptionDistribution->getColumn('amountWithdrawn'))];

		};

		$this->assertEquals([100.0, 100.0, 0.0], $read(), 'témoin : l\'absence en report n\'est pas facturée');

		$this->cancel($this->nth($cDistribution, 1));

		$this->assertEquals([100.0, 87.5, 12.5], $read(), 'la date annulée ne retire pas le panier d\'une absence que le régime facturait');

	}

	public function testTheHomeSkipsADeliveryTheProducerCancels(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution, $eCustomer] = $this->movedScene('Jade');

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/index:doCancelDelivery', [
			'id' => $eContract['producer']['producer']['id'],
			'producer' => $eContract['producer']['id'],
			'distribution' => $this->nth($cDistribution, 0)['id'],
			'message' => ''
		]), 'témoin : le producteur n\'annule pas sa livraison');

		// La date a toujours lieu pour les autres contrats : l'accueil n'annonce pas un jour où ce foyer
		// n'a rien à retirer, il passe à la suivante.
		$eDistributionHome = SubscriptionDistributionLib::getHome(SubscriptionLib::getRunningByAmapAndCustomer($this->sceneAmap, $eCustomer), NULL);

		$this->assertEquals(['2026-07-09', FALSE], [$eDistributionHome['shopDate']['deliveryDate'], $eDistributionHome['cSubscriptionDistribution']->first()['withdrawn']], 'l\'accueil met en tête la livraison que le producteur annule');

	}

	public function testAReplacedFormulaSaysItsCanceledDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eSubscription, $eSubscriptionNew, $cDistribution] = $this->replacedScene();

		$dues = fn() => array_values(SubscriptionPaymentLib::getBySubscription($eSubscriptionNew)->getColumn('amount'));

		// Dix-sept paniers à 10 € sur la nouvelle formule, et les trois de l'ancienne à 12,50 €.
		$this->assertEquals([103.0, 104.5], $dues(), 'témoin : la nouvelle formule ne règle pas ses paniers et ceux de l\'ancienne');
		$this->assertEquals([170.0, 170.0, [], [103.0, 104.5], [103.0, 104.5]], $this->amounts($eSubscriptionNew), 'témoin : une formule que rien n\'a touché barre quelque chose');

		// Le 16 juillet est encore à venir et l'ancienne formule le sert : il n'a rien perdu, et ne
		// se range pas parmi les dates de la nouvelle.
		$lines = $this->lines($eSubscriptionNew);

		$this->assertEquals([FALSE, TRUE], [array_key_exists('2026-07-16', $lines), array_key_exists('2026-07-23', $lines)], 'la fiche de la nouvelle formule range une date que l\'ancienne sert encore');

		// Le 16 juillet, encore à venir, que l'ancienne formule sert.
		$this->connect(self::USER);
		$this->cancel($this->nth($cDistribution, 2));

		$this->assertEquals([97.0, 98.0], $dues(), 'la date annulée de l\'ancienne formule ne fait pas baisser les échéances de la nouvelle');

		[$amountBefore, $amountShown, , $paymentsBefore, $payments] = $this->amounts($eSubscriptionNew);

		$this->assertTrue($amountBefore <= $amountShown, 'la tuile barre un montant que la nouvelle formule n\'a pas perdu');
		$this->assertEquals([[103.0, 104.5], [97.0, 98.0]], [$paymentsBefore, $payments], 'les échéances de la nouvelle formule baissent sans rien barrer');
		// La tuile ne barre rien, mais l'échéancier barre : le panier de la formule précédente se compte quand même.
		$this->assertEquals(1, $this->distributionsWithdrawn($eSubscriptionNew), 'le panier de la formule précédente ne se compte pas sous le montant de la saison');

		$lines = $this->lines($eSubscriptionNew);

		$this->assertEquals([TRUE, FALSE, 12.5], $lines['2026-07-16'], 'la fiche ne barre pas la date annulée de la formule précédente, ou ne dit pas ce qu\'elle retire');
		$this->assertTrue($this->replaced($eSubscriptionNew, '2026-07-16'), 'la fiche ne renvoie pas la date annulée à la formule précédente');
		$this->assertTrue(array_search('2026-07-16', array_keys($lines)) < array_search('2026-07-23', array_keys($lines)), 'la date de la formule précédente n\'est pas à son rang, avant les dates de la nouvelle');

		// L'ancienne, elle, retire la date annulée de son propre montant, sans la renvoyer à une formule
		// précédente, et sur la ligne d'une date annulée, pas sur celle d'un panier reporté puis déduit.
		$eSubscriptionOld = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$cSubscriptionDistributionOld = SubscriptionDistributionLib::getBySubscription($eSubscriptionOld);

		SubscriptionDistributionLib::fillInContract($eSubscriptionOld, $cSubscriptionDistributionOld);
		SubscriptionLib::fillAmounts($eSubscriptionOld, $eSubscriptionOld['keptInContract'], $eSubscriptionOld['absentInContract']);
		SubscriptionDistributionLib::fillWithdrawn($eSubscriptionOld, $cSubscriptionDistributionOld);
		SubscriptionDistributionLib::fillWithdrawnReplaced($eSubscriptionOld);

		$eSubscriptionDistributionOld = SubscriptionDistributionLib::getForMember($eSubscriptionOld, $cSubscriptionDistributionOld)->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'] === '2026-07-16')->first();

		$this->assertEquals(
			[Distribution::CANCELED, SubscriptionDistribution::KEPT, 12.5, FALSE],
			[$eSubscriptionDistributionOld['distribution']['status'], $eSubscriptionDistributionOld['status'], $eSubscriptionDistributionOld['amountWithdrawn'], $eSubscriptionDistributionOld['replaced']],
			'l\'ancienne formule ne retire pas la date annulée sur sa ligne, ou la prête à une formule précédente'
		);

	}

	public function testADateLostBeforeTheChangeIsNotSaidOnTheNewFormula(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Le 2 juillet est annulé le 1er juin, avant la demande : passé quand la nouvelle formule est
		// signée, il n'a pas pu être annulé depuis, et ses échéances sont nées sans lui.
		[, $eSubscriptionNew, $cDistribution] = $this->replacedScene(canceled: 0);

		$this->assertEquals([97.0, 98.0], array_values(SubscriptionPaymentLib::getBySubscription($eSubscriptionNew)->getColumn('amount')), 'témoin : la nouvelle formule ne naît pas avec les deux paniers restants de l\'ancienne');

		$this->assertEquals([[], []], [$this->amounts($eSubscriptionNew)[2], array_filter($this->lines($eSubscriptionNew), fn(array $line) => $line[0])], 'la nouvelle formule barre une échéance qu\'elle n\'a jamais annoncée');

		// Sans `build()` ni le Lib, qui ne savent écrire que l'instant du geste : c'est une date
		// annulée avant que la colonne n'existe que le décor veut. Passée à la signature, elle n'a pas
		// pu être annulée depuis.
		Distribution::model()->update($this->nth($cDistribution, 0), ['canceledAt' => NULL]);

		$this->assertEquals([[], []], [$this->amounts($eSubscriptionNew)[2], array_filter($this->lines($eSubscriptionNew), fn(array $line) => $line[0])], 'la nouvelle formule barre une date passée à sa signature, que rien ne date');

	}

	public function testAReplacedFormulaStrikesNothingItNeverAnnounced(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Le 16 juillet est annulé le 1er juin, avant la demande, et encore à venir quand la nouvelle
		// formule est signée : ses échéances sont nées sans lui, sur 195 € et non 207,50 €.
		[, $eSubscriptionNew, $cDistribution] = $this->replacedScene(canceled: 2);

		$this->assertEquals([97.0, 98.0], array_values(SubscriptionPaymentLib::getBySubscription($eSubscriptionNew)->getColumn('amount')), 'témoin : la nouvelle formule ne naît pas avec les deux paniers restants de l\'ancienne');

		$this->assertEquals([[97.0, 98.0], []], [$this->amounts($eSubscriptionNew)[3], array_filter($this->lines($eSubscriptionNew), fn(array $line) => $line[0])], 'la nouvelle formule barre les échéances de 207,50 €, qu\'elle n\'a jamais annoncées');

		// Sans `build()` ni le Lib, qui ne savent écrire que l'instant du geste : c'est une date
		// annulée avant que la colonne n'existe que le décor veut. Elle se juge alors à son jour,
		// encore à venir à la signature.
		Distribution::model()->update($this->nth($cDistribution, 2), ['canceledAt' => NULL]);

		$this->assertEquals([[103.0, 104.5], [97.0, 98.0]], array_slice($this->amounts($eSubscriptionNew), 3), 'une annulation que rien ne date perd sa marque sur la nouvelle formule');

	}

	public function testAGestureAtTheInstantOfTheSignatureCounts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// L'horloge ne bouge pas : la signature, l'annulation et le déplacement portent le même instant.
		[, $eSubscription, $cDistribution] = $this->movedScene('Iris');

		$this->cancel($this->nth($cDistribution, 0));
		$this->move($this->nth($cDistribution, 3), '2026-07-25');

		$signedAt = SubscriptionLib::getById($eSubscription['id'], ['signedAt'])['signedAt'];

		$this->assertEquals(
			[self::CLOCK_SEASON, self::CLOCK_SEASON, self::CLOCK_SEASON],
			[$signedAt, DistributionLib::getById($this->nth($cDistribution, 0)['id'])['canceledAt'], DistributionLib::getById($this->nth($cDistribution, 3)['id'])['movedAt']],
			'témoin : la signature et les deux gestes ne portent pas le même instant'
		);

		$said = function() use($eSubscription): array {

			$lines = $this->lines($eSubscription);
			[$amountBefore, $amountShown] = $this->amounts($eSubscription);

			return [
				$lines['2026-07-02'][0],
				($amountBefore > $amountShown),
				$lines['2026-07-25'][1]
			];

		};

		$this->assertEquals([TRUE, TRUE, TRUE], $said(), 'un geste fait à l\'instant de la signature ne compte pas : l\'égalité doit valoir après');

		// Sans `build()` ni le Lib, qui ne savent écrire que l'instant du geste : le décor veut les
		// deux gestes une seconde avant la signature, de l'autre côté de l'égalité.
		Distribution::model()->update($this->nth($cDistribution, 0), ['canceledAt' => '2026-06-01 09:59:59']);
		Distribution::model()->update($this->nth($cDistribution, 3), ['movedAt' => '2026-06-01 09:59:59']);

		$this->assertEquals([FALSE, FALSE, FALSE], $said(), 'un geste fait une seconde avant la signature marque la fiche');

	}

	public function testAReturnToTheAnnouncedDayNotifiesAndLeavesNoMark(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription, $cDistribution] = $this->movedScene('Jade');

		$eDistribution = $this->nth($cDistribution, 3);

		// Du 23 au 25 après la signature, en prévenant : l'adhérent et le producteur.
		$this->setClock('2026-06-02 10:00:00');

		$this->assertEquals(2, $this->move($eDistribution, '2026-07-25', TRUE), 'témoin : le déplacement prévenu n\'écrit pas à l\'adhérent et au producteur');
		$this->assertTrue($this->lines($eSubscription)['2026-07-25'][1], 'témoin : la fiche ne rappelle pas le jour quitté');

		// Retour au jeudi 23 le lendemain, en prévenant : l'e-mail ne nomme que ce jeudi.
		$this->setClock('2026-06-03 10:00:00');

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);

		DistributionLib::updateDay($eDistributionRead, ConfigurationLib::readByStructure($this->sceneAmap), '2026-07-23');
		DistributionLib::updateShopDate($eDistributionRead);

		$mails = DistributionLib::getMovedMails(\structure\StructureLib::getById($this->sceneAmap['id']), $eDistributionRead);

		$this->assertEquals(2, count($mails), 'le retour au jour annoncé n\'écrit pas à l\'adhérent et au producteur');

		foreach($mails as [$to, , $content]) {

			$mail = implode(' ', array_filter($content, is_string(...)));

			$this->assertTrue(str_contains($mail, 'jeudi 23 juillet'), 'l\'e-mail du retour à '.$to.' ne nomme pas le jour prévu au départ : '.$mail);
			$this->assertFalse(str_contains($mail, 'samedi 25 juillet'), 'l\'e-mail du retour à '.$to.' nomme le jour intermédiaire : '.$mail);

		}

		$this->assertEquals(2, DistributionLib::notifyMoved($eDistributionRead), 'le retour au jour annoncé ne remet pas ses deux e-mails');

		// La fiche ne marque rien : la date est au jour que l'adhérent a signé. Sans jour quitté, les
		// e-mails disent le retour au jour prévu au départ (`DistributionLib::getMovedMails()`).
		$this->assertEquals(['movedFrom' => NULL, 'movedAt' => NULL], DistributionLib::getById($eDistribution['id'])->extracts(['movedFrom', 'movedAt']), 'revenue au jour annoncé, la date garde un jour quitté ou un instant');
		$this->assertEquals([], array_filter($this->lines($eSubscription), fn(array $line) => $line[1]), 'la fiche marque une date revenue au jour signé');

	}

	public function testADeliveryCanceledByTheProducerStrikesOnlyWhatWasSigned(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->movedScene('Katia');

		$eDistribution = $this->nth($cDistribution, 1);

		$holder = fn() => DistributionHolder::model()
			->select(['id', 'status', 'canceledAt'])
			->whereProducer($eContract['producer'])
			->whereDistribution($eDistribution)
			->get();

		// Un brouillon posé avant l'annulation et signé après : sa ligne du 9 juillet existe, et sa
		// signature n'engage que les sept jeudis que le producteur livre encore.
		$eSubscriptionAfter = $this->subscribe($this->sceneAmap, $this->sceneContract, $this->post($this->sceneContract, $this->customer($this->sceneAmap, 'Léon'), $this->sceneProduct, $this->scenePoint, $cDistribution->getIds()));

		$this->assertEquals(NULL, $holder()['canceledAt'], 'témoin : une livraison tenue porte l\'instant d\'une annulation');

		$this->setClock('2026-06-02 10:00:00');
		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/index:doCancelDelivery', [
			'id' => $eContract['producer']['producer']['id'],
			'producer' => $eContract['producer']['id'],
			'distribution' => $eDistribution['id'],
			'message' => ''
		]), 'témoin : le producteur n\'annule pas sa livraison');

		$this->assertEquals(['status' => DistributionHolder::CANCELED, 'canceledAt' => '2026-06-02 10:00:00'], $holder()->extracts(['status', 'canceledAt']), 'l\'annulation de la livraison ne s\'écrit pas avec son instant');

		$this->setClock('2026-06-03 10:00:00');
		$this->connect(self::USER);

		SubscriptionLib::sign($eSubscriptionAfter, $this->consent());

		$said = fn(Subscription $eSubscriptionRead): array => [
			$this->lines($eSubscriptionRead)['2026-07-09'][0],
			$this->amounts($eSubscriptionRead)
		];

		$struck = [TRUE, [100.0, 87.5, [12.5], [50.0, 50.0], [43.0, 44.5]]];

		$this->assertEquals($struck, $said($eSubscription), 'la fiche signée avant l\'annulation de la livraison ne barre pas la date, la tuile et les deux échéances');
		$this->assertEquals([FALSE, [87.5, 87.5, [], [43.0, 44.5], [43.0, 44.5]]], $said($eSubscriptionAfter), 'la fiche signée après l\'annulation de la livraison barre une date ou un montant qu\'elle n\'a jamais engagés');

		// Sans `build()` ni le Lib, qui ne savent écrire que l'instant du geste : c'est une livraison
		// annulée avant que la colonne n'existe que le décor veut.
		DistributionHolder::model()->update($holder(), ['canceledAt' => NULL]);

		$this->assertEquals($struck, $said($eSubscriptionAfter), 'une annulation de livraison que rien ne date perd sa marque');

		// Sans le Lib : le décor pose l'annulation à l'instant même de la signature, et l'égalité vaut après.
		DistributionHolder::model()->update($holder(), ['canceledAt' => '2026-06-03 10:00:00']);

		$this->assertEquals($struck, $said($eSubscriptionAfter), 'une livraison annulée à l\'instant de la signature ne compte pas');

	}

	public function testADateCanceledAfterItsDeliveryKeepsTheInstantOfTheDelivery(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->movedScene('Maya');

		$eDistribution = $this->nth($cDistribution, 1);

		// Un brouillon posé avant les deux annulations, signé entre elles.
		$eSubscriptionBetween = $this->subscribe($this->sceneAmap, $this->sceneContract, $this->post($this->sceneContract, $this->customer($this->sceneAmap, 'Noé'), $this->sceneProduct, $this->scenePoint, $cDistribution->getIds()));

		// Le producteur annule sa livraison du 9 juillet, sans report.
		$this->setClock('2026-06-02 10:00:00');
		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/index:doCancelDelivery', [
			'id' => $eContract['producer']['producer']['id'],
			'producer' => $eContract['producer']['id'],
			'distribution' => $eDistribution['id'],
			'message' => ''
		]), 'témoin : le producteur n\'annule pas sa livraison');

		// Signé le lendemain : sept jeudis, le panier du 9 juillet n'a jamais été engagé.
		$this->setClock('2026-06-03 10:00:00');
		$this->connect(self::USER);

		SubscriptionLib::sign($eSubscriptionBetween, $this->consent());

		$this->assertEquals([87.5, 87.5, [], [43.0, 44.5], [43.0, 44.5]], $this->amounts($eSubscriptionBetween), 'témoin : le brouillon signé après l\'annulation de la livraison ne doit pas ses sept paniers');

		// Le bureau annule la date à son tour, après la signature : c'est la livraison qui avait
		// retiré le panier, et son instant qui se compare à la signature.
		$this->setClock('2026-06-04 10:00:00');
		$this->cancel($eDistribution);

		$this->assertEquals(['status' => Distribution::CANCELED, 'canceledAt' => '2026-06-04 10:00:00'], DistributionLib::getById($eDistribution['id'])->extracts(['status', 'canceledAt']), 'témoin : la date n\'est pas annulée après la signature');

		$this->assertEquals([87.5, 87.5, [], [43.0, 44.5], [43.0, 44.5]], $this->amounts($eSubscriptionBetween), 'la date annulée après la signature barre un panier que l\'annulation de la livraison avait retiré avant elle');

		$this->assertEquals([], array_filter($this->lines($eSubscriptionBetween), fn(array $line) => $line[0]), 'la fiche signée entre les deux annulations barre une date');

		// Signée avant les deux, la première fiche a perdu le panier à l'annulation de la livraison.
		$this->assertEquals([100.0, 87.5, [12.5], [50.0, 50.0], [43.0, 44.5]], $this->amounts($eSubscription), 'la fiche signée avant les deux annulations ne barre pas son panier perdu');

	}

	public function testABasketDeductedCopiedOnTheNewFormulaKeepsTheInstantOfItsDeduction(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Cinq jeudis, pour que le panier reporté au dernier n'ait pas de suite et soit déduit (G11-05).
		[$eContract, $eSubscription, $cDistribution] = $this->movedScene('Prudence', weeks: 5);

		$eSubscriptionDraft = $this->subscribe($this->sceneAmap, $this->sceneContract, $this->post($this->sceneContract, $this->customer($this->sceneAmap, 'Quentin'), $this->sceneProduct, $this->scenePoint, $cDistribution->getIds()));

		$eDistributionOrigin = $this->nth($cDistribution, 3);
		$eDistributionHost = $this->nth($cDistribution, 4);

		$line = fn() => SubscriptionDistribution::model()
			->select(['id', 'status', 'deductedAt', 'postponedTo'])
			->whereSubscription($eSubscriptionDraft)
			->whereDistribution($eDistributionOrigin)
			->get();

		// Le 2 juin, l'absence de l'adhérent reporte son panier du 23 juillet au 30. Le 3, le bureau
		// annule le 30 : le panier reporté est déduit.
		$this->setClock('2026-06-02 10:00:00');
		$this->absent($eContract, $eSubscription, $eDistributionOrigin, $eDistributionHost);

		$this->setClock('2026-06-03 10:00:00');
		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doCancelCollection', ['ids' => [$eDistributionHost['id']]]), 'témoin : la déduction est refusée');

		// Le brouillon tient lieu de la formule neuve : sa ligne est retenue, sans report ni déduction,
		// comme `createBySubscription()` la pose avant que `synchronizeAbsent()` ne lui recopie celle de
		// l'ancienne.
		$this->assertEquals([SubscriptionDistribution::KEPT, NULL], [$line()['status'], $line()['deductedAt']], 'témoin : la ligne du brouillon n\'est pas retenue');

		// Le 4 juin, l'alignement et la signature au même instant, comme `SubscriptionRequestLib::sign()`.
		$this->setClock('2026-06-04 10:00:00');

		SubscriptionDistributionLib::synchronizeAbsent($eSubscriptionDraft, SubscriptionDistributionLib::getBySubscription($eSubscription));

		$this->assertEquals(
			[SubscriptionDistribution::DEDUCTED, '2026-06-03 10:00:00', $eDistributionHost['id']],
			[$line()['status'], $line()['deductedAt'], $line()['postponedTo']['id']],
			'la recopie du panier déduit ne garde pas l\'instant de sa déduction'
		);

		SubscriptionLib::sign($eSubscriptionDraft, $this->consent());

		[$amountBefore, $amountShown, $withdrawn] = $this->amounts($eSubscriptionDraft);

		$this->assertEquals([$amountShown, []], [$amountBefore, $withdrawn], 'la nouvelle formule signée après la déduction recopiée barre un panier qu\'elle n\'a jamais engagé');

	}

	public function testACanceledHostDateIsNamedOnceAndItsBasketApart(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->movedScene('Rosalie', weeks: 5);

		$eDistributionOrigin = $this->nth($cDistribution, 3);
		$eDistributionHost = $this->nth($cDistribution, 4);

		// Le 2 juin, l'absence de l'adhérent reporte son panier du 23 juillet au 30. Le 3, le bureau
		// annule le 30 : la date d'accueil perd son propre panier, et le panier reporté est déduit.
		$this->setClock('2026-06-02 10:00:00');
		$this->absent($eContract, $eSubscription, $eDistributionOrigin, $eDistributionHost);

		$this->setClock('2026-06-03 10:00:00');
		$this->connect(self::USER);
		$this->cancel($eDistributionHost);

		$eSubscriptionRecord = $this->record($eSubscription);

		$this->assertEquals([1, 1], [$eSubscriptionRecord['distributionsCanceled'], $eSubscriptionRecord['distributionsDeducted']], 'témoin : la carte de l\'accueil ne compte pas une date annulée et une livraison déduite');
		$this->assertEquals([62.5, 37.5], [$eSubscriptionRecord['amountBefore'], $eSubscriptionRecord['amountShown']], 'le montant ne retire pas les deux paniers');

		$this->assertEquals(
			[TRUE, 1, 0, 1],
			[$eSubscriptionRecord['withdrawnNamed'], $eSubscriptionRecord['distributionsNamed'], $eSubscriptionRecord['distributionsNamedUnserved'], $eSubscriptionRecord['distributionsNamedDeducted']],
			'la tuile ne nomme pas une date annulée et une livraison déduite, comme la carte de l\'accueil'
		);
		$this->assertEquals(
			[0, 0, 0],
			[$eSubscriptionRecord['distributionsUpcomingCanceled'], $eSubscriptionRecord['distributionsUpcomingUnserved'], $eSubscriptionRecord['distributionsUpcomingDeducted']],
			'« à venir » nomme encore ce que la tuile du montant nomme'
		);
		$this->assertEquals([1, 1], [$eSubscriptionRecord['distributionsWithdrawn'], $eSubscriptionRecord['distributionsWithdrawnDeducted']], 'le panier déduit ne se compte pas à part de la date annulée qui l\'emporte');

		// Résiliée, la souscription ne barre plus rien : « à venir » garde la date annulée et la
		// livraison déduite. Écrit par le modèle, aller et retour : seul l'état compte ici, la
		// résiliation et ses suites ont leurs tests.
		$status = $eSubscriptionRecord['status'];

		Subscription::model()
			->whereId($eSubscription)
			->update(['status' => Subscription::CANCELED]);

		$eSubscriptionRecord = $this->record($eSubscription);

		$this->assertEquals(
			[FALSE, 0, 0, 1, 1],
			[$eSubscriptionRecord['withdrawnNamed'], $eSubscriptionRecord['distributionsNamed'], $eSubscriptionRecord['distributionsNamedDeducted'], $eSubscriptionRecord['distributionsUpcomingCanceled'], $eSubscriptionRecord['distributionsUpcomingDeducted']],
			'une souscription résiliée perd sa date annulée ou sa livraison déduite sous « à venir »'
		);

		Subscription::model()
			->whereId($eSubscription)
			->update(['status' => $status]);

		// Le 4, le bureau annule aussi le 23 : le panier reporté est perdu deux fois, et se compte
		// désormais avec les dates annulées, sans rien retirer de plus.
		$this->setClock('2026-06-04 10:00:00');
		$this->cancel($eDistributionOrigin);

		$eSubscriptionRecord = $this->record($eSubscription);

		$this->assertEquals([2, 0], [$eSubscriptionRecord['distributionsCanceled'], $eSubscriptionRecord['distributionsDeducted']], 'témoin : la carte de l\'accueil ne compte pas deux dates annulées');
		$this->assertEquals([62.5, 37.5], [$eSubscriptionRecord['amountBefore'], $eSubscriptionRecord['amountShown']], 'la seconde annulation retire un panier déjà déduit');
		$this->assertEquals(
			[2, 0, 2, 0],
			[$eSubscriptionRecord['distributionsWithdrawn'], $eSubscriptionRecord['distributionsWithdrawnDeducted'], $eSubscriptionRecord['distributionsNamed'], $eSubscriptionRecord['distributionsNamedDeducted']],
			'le panier déduit dont la date est annulée ne se compte pas avec les dates annulées'
		);

	}

	public function testABasketDeductedKeepsItsInstantWhenItsHostIsRestored(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Cinq jeudis, pour que le panier reporté au dernier n'ait pas de suite et soit déduit (G11-05).
		[$eContract, $eSubscription, $cDistribution] = $this->movedScene('Sidonie', weeks: 5);

		$eSubscriptionDraft = $this->subscribe($this->sceneAmap, $this->sceneContract, $this->post($this->sceneContract, $this->customer($this->sceneAmap, 'Tom'), $this->sceneProduct, $this->scenePoint, $cDistribution->getIds()));

		$eDistributionOrigin = $this->nth($cDistribution, 3);
		$eDistributionHost = $this->nth($cDistribution, 4);

		// Le 2 juin, l'absence de l'adhérent reporte son panier du 23 juillet au 30. Le 3, le bureau
		// annule le 30 : le panier reporté est déduit. Le 4, il rétablit le 30.
		$this->setClock('2026-06-02 10:00:00');
		$this->absent($eContract, $eSubscription, $eDistributionOrigin, $eDistributionHost);

		$this->setClock('2026-06-03 10:00:00');
		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doCancelCollection', ['ids' => [$eDistributionHost['id']]]), 'témoin : la déduction est refusée');

		$this->setClock('2026-06-04 10:00:00');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doRestoreCollection', ['ids' => [$eDistributionHost['id']]]), 'témoin : la date d\'accueil ne se rétablit pas');

		$this->assertEquals(['status' => Distribution::ACTIVE, 'canceledAt' => NULL], DistributionLib::getById($eDistributionHost['id'])->extracts(['status', 'canceledAt']), 'témoin : la date d\'accueil rétablie garde l\'instant de son annulation');

		// Le 5 juin, le brouillon reçoit le panier déduit, comme une formule qui en remplace une autre,
		// et se signe au même instant : quatre jeudis, le panier du 23 juillet n'a jamais été engagé.
		$this->setClock('2026-06-05 10:00:00');

		SubscriptionDistributionLib::synchronizeAbsent($eSubscriptionDraft, SubscriptionDistributionLib::getBySubscription($eSubscription));
		SubscriptionLib::sign($eSubscriptionDraft, $this->consent());

		$this->assertEquals([50.0, 50.0, [], [25.0, 25.0], [25.0, 25.0]], $this->amounts($eSubscriptionDraft), 'le brouillon signé après la déduction et le rétablissement barre un panier qu\'il n\'a jamais engagé');

		$this->assertEquals([], array_filter($this->lines($eSubscriptionDraft), fn(array $line) => $line[0] or $line[2] > 0), 'la fiche signée après le rétablissement barre une date ou chiffre un retrait');

		// Signée avant tout cela, la première fiche a perdu son panier depuis sa signature.
		$this->assertEquals([62.5, 50.0, [12.5], [31.0, 31.5], [25.0, 25.0]], $this->amounts($eSubscription), 'la fiche signée avant l\'absence ne barre pas son panier déduit');

		// La date d'accueil rétablie n'est plus annulée : le montant barré ne nomme que la livraison déduite.
		$eSubscriptionRecord = $this->record($eSubscription);

		$this->assertEquals(
			[TRUE, 0, 1, 0],
			[$eSubscriptionRecord['withdrawnNamed'], $eSubscriptionRecord['distributionsNamed'], $eSubscriptionRecord['distributionsNamedDeducted'], $eSubscriptionRecord['distributionsUpcomingDeducted']],
			'la tuile barre le montant sans nommer la livraison déduite, ou la laisse sous « à venir »'
		);

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(['id', 'status', 'deductedAt'])
			->whereSubscription($eSubscriptionDraft)
			->whereDistribution($eDistributionOrigin)
			->get();

		$this->assertEquals([SubscriptionDistribution::DEDUCTED, '2026-06-03 10:00:00'], [$eSubscriptionDistribution['status'], $eSubscriptionDistribution['deductedAt']], 'témoin : la ligne n\'est pas déduite à l\'instant du geste');

		// Sans `build()` ni le Lib, qui ne savent écrire que l'instant du geste : c'est un panier
		// déduit avant que la colonne n'existe que le décor veut.
		SubscriptionDistribution::model()->update($eSubscriptionDistribution, ['deductedAt' => NULL]);

		$this->assertEquals([62.5, 50.0, [12.5], [31.0, 31.5], [25.0, 25.0]], $this->amounts($eSubscriptionDraft), 'une déduction que rien ne date perd sa marque');

		// Sans le Lib : le décor pose la déduction à l'instant même de la signature, et l'égalité vaut après.
		SubscriptionDistribution::model()->update($eSubscriptionDistribution, ['deductedAt' => '2026-06-05 10:00:00']);

		$this->assertEquals([62.5, 50.0, [12.5], [31.0, 31.5], [25.0, 25.0]], $this->amounts($eSubscriptionDraft), 'une déduction faite à l\'instant de la signature ne compte pas');

	}

	public function testAMoveCrossedByACancellationIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->movedScene('Ursule');

		$eDistribution = $this->nth($cDistribution, 3);

		// Un premier membre du bureau ouvre le déplacement : la date qu'il lit est tenue.
		$eDistributionStale = DistributionLib::getById($eDistribution['id']);

		$fw = new \FailWatch();

		DistributionLib::updateDay($eDistributionStale, ConfigurationLib::readByStructure($this->sceneAmap), '2026-07-25');

		$this->assertEquals([[], '2026-07-23'], [$fw->get(), $eDistributionStale['movedFrom']], 'témoin : le déplacement d\'une date tenue est refusé avant son écriture');

		// Le créneau posté avec le jour, tel que `build()` le pose dans la page.
		$slots = $eDistributionStale->extracts(['slotStart', 'slotEnd']);

		$eDistributionStale->build(DistributionLib::getPropertiesUpdate(), ['slotStart' => '19:00', 'slotEnd' => '20:00']);

		$this->assertEquals([[], '19:00'], [$fw->get(), $eDistributionStale['slotStart']], 'témoin : le créneau posté est refusé ou mal lu');

		// Un second l'annule sans report, et sa transaction se valide avant l'écriture du premier.
		$this->cancel($eDistribution);

		$fail = NULL;
		$sent = NULL;

		try {
			DistributionLib::updateShopDate($eDistributionStale);
			$sent = DistributionLib::notifyMoved($eDistributionStale);
		} catch(\FailAction $e) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($e);
		}

		$this->assertEquals(['amap\\Distribution::deliveryDate.canceled', NULL], [$fail, $sent], 'le déplacement lu avant l\'annulation s\'écrit après elle, ou prévient');

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);

		$this->assertEquals(
			[Distribution::CANCELED, '2026-07-23', NULL, NULL],
			[$eDistributionRead['status'], $eDistributionRead['shopDate']['deliveryDate'], $eDistributionRead['movedFrom'], $eDistributionRead['movedAt']],
			'le refus a écrit le jour, le jour quitté ou son instant sur la date annulée'
		);

		$this->assertEquals($slots, $eDistributionRead->extracts(['slotStart', 'slotEnd']), 'le refus a écrit le créneau posté avec le jour');

	}

	public function testAMoveCrossedByARemovalIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $cDistribution] = $this->movedScene('Ulysse');

		$eDistribution = $this->nth($cDistribution, 3);

		$eDistributionStale = DistributionLib::getById($eDistribution['id']);

		$fw = new \FailWatch();

		DistributionLib::updateDay($eDistributionStale, ConfigurationLib::readByStructure($this->sceneAmap), '2026-07-25');

		$this->assertEquals([], $fw->get(), 'témoin : le déplacement d\'une date tenue est refusé avant son écriture');

		// Le produit retire une distribution avec sa saison : le décor retire la seule ligne, par la
		// porte du Lib, entre la lecture du premier geste et son écriture.
		DistributionLib::delete($eDistribution);

		$fail = NULL;

		try {
			DistributionLib::updateShopDate($eDistributionStale);
		} catch(\FailAction $e) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($e);
		}

		$this->assertEquals('amap\\Distribution::move.deleted', $fail, 'le déplacement d\'une date retirée depuis sa lecture n\'est pas refusé par la chaîne d\'erreur');
		$this->assertTrue(AlertUi::getError('Distribution::move.deleted') !== NULL, 'et le refus a son message');
		$this->assertEquals('2026-07-23', \shop\DateLib::getById($eDistribution['shopDate']['id'])['deliveryDate'], 'le refus a écrit le jour sur la date de boutique');

	}

	public function testTheProducerMailSubjectCarriesNoEntity(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->movedScene('Victoire');

		$eDistribution = DistributionLib::getById($this->nth($cDistribution, 3)['id']);
		DistributionLib::fillWithYear(new \Collection([$eDistribution]));

		// Le nom n'est posé que sur l'élément lu, rien ne s'écrit : une apostrophe, que `encode()`
		// rend en entité, et une balise, que le HTML ne doit jamais recevoir telle quelle.
		$eStructureAmap = \structure\StructureLib::getById($this->sceneAmap['id']);
		$eStructureAmap['name'] = 'L\'AMAP <i>du Pré</i>';

		foreach([FALSE, TRUE] as $returned) {

			[$title, $text, $html] = MailUi::getDistributionMovedProducerMail($eStructureAmap, $this->producer($eContract), $eDistribution, '2026-07-25', $returned);

			$this->assertTrue(str_contains($title, 'L\'AMAP <i>du Pré</i>') and str_contains($title, '&') === FALSE, 'le sujet de l\'e-mail au producteur porte une entité HTML : '.$title);
			$this->assertTrue(str_contains($html, encode($title)) and str_contains($html, '<i>du Pré</i>') === FALSE, 'le titre de l\'e-mail au producteur n\'est pas encodé dans le HTML');
			$this->assertTrue(str_contains($text, 'L\'AMAP <i>du Pré</i>'), 'le texte brut de l\'e-mail au producteur ne nomme pas le collectif tel quel : '.$text);

		}

	}

	public function testTheLessOfAnOrderByDateIsTheFallOfItsPayments(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 4, privatePrice: 2.675);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$products = [$eProduct, $this->formula($eContract, 1.025), $this->formula($eContract, 3.335)];

		// Sans `build()`, qui ne vérifierait ici que la forme des deux dates : le décor veut un
		// échéancier posé, pas le formulaire des réglages.
		$eContract['paymentDates'] = ['2026-07-10', '2026-08-10'];
		ContractLib::update($eContract, ['paymentDates']);

		$this->sceneAmap = $eStructureAmap;

		$cell = fn(int $date, \product\Product $eProductOrdered) => $this->nth($cDistribution, $date)['id'].'_'.$eProductOrdered['id'];

		// Le témoin de la relecture : 3 × 2,675 € le 2 juillet, 11 × 2,675 € le 9, soit 8,025 € et
		// 29,425 €. Les échéances valent 37,45 € puis 29,43 €, et la fiche disait 29,42 € et 8,03 €.
		$eSubscriptionWitness = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [$cell(0, $eProduct) => '3', $cell(1, $eProduct) => '11']);

		// Le balayage : une date perdue et une date gardée, deux prix mêlés sur la date gardée.
		$subscriptions = [];

		foreach($products as $position => $eProductOrdered) {

			foreach(['1', '3', '0.5', '2.25', '11'] as $lost) {

				foreach(['1', '7', '0.75'] as $kept) {

					$cells = [
						$cell(0, $eProductOrdered) => $lost,
						$cell(1, $eProductOrdered) => $kept,
						$cell(1, $products[($position + 1) % 3]) => '3'
					];

					$subscriptions[json_encode(array_values($cells)).' au prix n° '.$position] = $this->engageGrid($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Grille '.count($subscriptions)), $ePoint, $cells);

				}

			}

		}

		$this->assertEquals(45, count($subscriptions), 'le balayage ne couvre pas ses 45 grilles');

		// Ce que chaque grille doit avant l'annulation, lu en base : le montant que la fiche barrera
		// s'y compare, et non à celui que l'échéancier recalcule d'après elle.
		$dueBefore = array_map($this->due(...), $subscriptions);

		$this->assertEquals(37.45, $this->due($eSubscriptionWitness), 'témoin : les échéances du témoin ne valent pas 37,45 € avant l\'annulation');

		$this->setClock('2026-06-02 10:00:00');
		$this->connect(self::USER);
		$this->cancel($this->nth($cDistribution, 0));

		$this->assertEquals([37.45, 29.43, [8.02], 37.45, 29.43], $this->amountsSummed($eSubscriptionWitness), 'la fiche du témoin ne dit pas le montant, le barré et le « de moins » de ses échéances');

		$gaps = [];

		foreach($subscriptions as $label => $eSubscription) {

			[$amountBefore, $amountShown, $withdrawn, $paymentsBefore] = $this->amountsSummed($eSubscription);

			$due = $this->due($eSubscription);

			if([$amountBefore, $paymentsBefore, $amountShown, $withdrawn] !== [$dueBefore[$label], $dueBefore[$label], $due, [round($dueBefore[$label] - $due, 2)]]) {
				$gaps[] = $label.' : '.json_encode([$amountBefore, $amountShown, $withdrawn]).' sur la fiche, '.$paymentsBefore.' barré sur l\'échéancier, échéances en base de '.$dueBefore[$label].' à '.$due;
			}

		}

		$this->assertEquals([], $gaps, 'la tuile, son barré ou le « de moins » d\'une commande par date s\'écartent de ses échéances');

	}

	/** Ce qu'une souscription doit à cet instant : la somme de ses échéances, lues en base. */
	private function due(Subscription $eSubscription): float {

		return round(array_sum(SubscriptionPaymentLib::getBySubscription(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection()))->getColumn('amount')), 2);

	}

	/** `amounts()`, les échéances d'avant et d'aujourd'hui ramenées à leur somme au centime. */
	/**
	 * Ce que la carte d'accueil de l'adhérent met en tête à l'instant `$now` : le jour de la
	 * distribution et ce que sa ligne retire.
	 */
	private function homeWithdrawn(\selling\Customer $eCustomer, string $now): array {

		$this->setClock($now);

		$eDistributionHome = SubscriptionDistributionLib::getHome(SubscriptionLib::getRunningByAmapAndCustomer($this->sceneAmap, $eCustomer), NULL);

		return [
			$eDistributionHome['shopDate']['deliveryDate'],
			$eDistributionHome['cSubscriptionDistribution']->first()['amountWithdrawn']
		];

	}

	private function amountsSummed(Subscription $eSubscription): array {

		[$amountBefore, $amountShown, $withdrawn, $paymentsBefore, $payments] = $this->amounts($eSubscription);

		return [$amountBefore, $amountShown, $withdrawn, round(array_sum($paymentsBefore), 2), round(array_sum($payments), 2)];

	}

	/**
	 * Ce que la fiche d'une souscription lit de ses montants : le montant d'avant, celui d'aujourd'hui,
	 * ce que chaque ligne retire, et les échéances d'avant et d'aujourd'hui.
	 */
	private function amounts(Subscription $eSubscription): array {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);

		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, $cSubscriptionDistribution);
		SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);
		SubscriptionDistributionLib::fillWithdrawn($eSubscriptionRead, $cSubscriptionDistribution);
		SubscriptionDistributionLib::fillWithdrawnReplaced($eSubscriptionRead);

		$cSubscriptionPayment = SubscriptionPaymentLib::getBySubscription($eSubscriptionRead);
		SubscriptionPaymentLib::fillAmountsBefore($eSubscriptionRead, $cSubscriptionPayment);

		$withdrawn = [];

		foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
			if($eSubscriptionDistribution['amountWithdrawn'] > 0) {
				$withdrawn[] = $eSubscriptionDistribution['amountWithdrawn'];
			}
		}

		return [
			$eSubscriptionRead['amountBefore'],
			$eSubscriptionRead['amountShown'],
			$withdrawn,
			array_values($cSubscriptionPayment->getColumn('amountBefore')),
			array_values($cSubscriptionPayment->getColumn('amount'))
		];

	}

	/**
	 * Ce que la fiche d'une souscription lit de chacune de ses lignes, dates d'accueil comprises, par
	 * jour de distribution : la date perdue depuis la signature, que la fiche barre, la date déplacée dont elle rappelle le jour
	 * quitté, et ce que la ligne retire du montant.
	 */
	private function lines(Subscription $eSubscription): array {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);

		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, $cSubscriptionDistribution);
		SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);
		SubscriptionDistributionLib::fillWithdrawn($eSubscriptionRead, $cSubscriptionDistribution);
		SubscriptionDistributionLib::fillWithdrawnReplaced($eSubscriptionRead);

		$lines = [];

		foreach(SubscriptionDistributionLib::getForMember($eSubscriptionRead, $cSubscriptionDistribution) as $eSubscriptionDistribution) {
			$lines[$eSubscriptionDistribution['distribution']['shopDate']['deliveryDate']] = [$eSubscriptionDistribution['lost'], $eSubscriptionDistribution['moved'], $eSubscriptionDistribution['amountWithdrawn']];
		}

		return $lines;

	}

	/** La ligne de la fiche à cette date appartient à la formule précédente (`replaced`). */
	private function replaced(Subscription $eSubscription, string $date): bool {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);

		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, $cSubscriptionDistribution);
		SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);
		SubscriptionDistributionLib::fillWithdrawn($eSubscriptionRead, $cSubscriptionDistribution);
		SubscriptionDistributionLib::fillWithdrawnReplaced($eSubscriptionRead);

		$eSubscriptionDistribution = SubscriptionDistributionLib::getForMember($eSubscriptionRead, $cSubscriptionDistribution)->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['distribution']['shopDate']['deliveryDate'] === $date)->first();

		return ($eSubscriptionDistribution !== NULL and $eSubscriptionDistribution['replaced']);

	}

	/** Le nombre de paniers déduits ou de dates annulées que la fiche écrit sous le montant de la saison. */
	private function distributionsWithdrawn(Subscription $eSubscription): int {

		return $this->record($eSubscription)['distributionsWithdrawn'];

	}

	/** La souscription comme la page de la fiche la prépare, jusqu'à ce qu'elle nomme sous le montant de la saison. */
	private function record(Subscription $eSubscription): Subscription {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);

		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, $cSubscriptionDistribution);
		SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);
		SubscriptionDistributionLib::fillWithdrawn($eSubscriptionRead, $cSubscriptionDistribution);
		SubscriptionDistributionLib::fillWithdrawnReplaced($eSubscriptionRead);
		SubscriptionDistributionLib::fillWithdrawnNamed($eSubscriptionRead);

		return $eSubscriptionRead;

	}

	/** Les jours des rangées d'un mois de l'onglet Distributions, dans leur ordre. */
	/** Les dates de juillet d'une saison, que le décor y pose. */
	private function july(\Collection $cDistribution): \Collection {
		return $cDistribution->find(fn(Distribution $eDistribution) => substr($eDistribution['shopDate']['deliveryDate'], 0, 7) === '2026-07');
	}

	private function days(\Collection $cDistribution): array {
		return array_values($cDistribution->makeArray(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate']));
	}

	/**
	 * Un changement de formule signé sur une saison de vingt jeudis à 12,50 €, en déduction et en deux
	 * échéances : la demande de l'adhérent pour la formule à 10 €, l'accord du producteur, puis la
	 * signature juste après la naissance de la vente du troisième jeudi. L'ancienne souscription garde
	 * les trois premiers jeudis, la nouvelle part du quatrième. `$canceled` : le rang d'une date
	 * annulée avant la demande.
	 *
	 * Le chemin est celui de `SubscriptionRequestTest`, dont les aides sont privées.
	 */
	private function replacedScene(?int $canceled = NULL): array {

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 20, privatePrice: 12.5);

		// Sans `build()`, pour la raison écrite sur `movedScene()`. Les deux échéances tombent après
		// la bascule : la nouvelle souscription les pose toutes les deux.
		$eContract['paymentDates'] = ['2026-08-10', '2026-09-10'];
		ContractLib::update($eContract, ['paymentDates']);

		$this->tune($eContract, ['absence' => Contract::DEDUCT, 'paymentMode' => Contract::SCHEDULE]);

		$eProductOther = $this->formula($eContract, 10.0);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe', $this->getUser($this->userEmployee));

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->sceneAmap = $eStructureAmap;

		if($canceled !== NULL) {
			$this->cancel($this->nth($cDistribution, $canceled));
		}

		$this->connect($this->userEmployee);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/subscriptionRequest:doCreate', ['subscription' => $eSubscription['id'], 'product' => $eProductOther['id']]), 'témoin : la demande de l\'adhérent est refusée');

		$eSubscriptionRequest = SubscriptionRequestLib::getWaitingBySubscription($eSubscription);

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doAccept', ['id' => $eSubscriptionRequest['id']]), 'témoin : l\'accord du producteur est refusé');

		$eSubscriptionNew = SubscriptionRequestLib::getById($eSubscriptionRequest['id'], SubscriptionRequest::getSelection())['subscriptionNew'];

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$eShopDate = $this->nth($cDistribution, 2)['shopDate'];
		$dueAt = SaleLib::getDueAt($eShopDate, ['saleDelay' => $eContractRead['saleDelay'], 'deadline' => $eContractRead->getDeadline($this->slotted($this->nth($cDistribution, 2)))]);

		$this->setClock(new \DateTimeImmutable($dueAt)->modify('+1 minute')->format('Y-m-d H:i:s'));

		$this->connect($this->userEmployee);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionNew['id']] + $this->consent()), 'témoin : la signature du brouillon de l\'accord est refusée');

		return [$eSubscription, $eSubscriptionNew, $cDistribution];

	}

	/**
	 * Une saison de huit jeudis à 12,50 € en déduction, deux échéances réglées par
	 * l'échéancier, et un adhérent engagé qui a une adresse. `$released` : les rangs des dates que sa souscription ne retient pas. `$paymentMode` :
	 * sous l'échéancier comme à la distribution, la saison somme des dates au centime (G11-03b) ; sur
	 * facture, elle s'arrondit d'un bloc.
	 */
	private function movedScene(string $firstName, array $released = [], int $weeks = 8, float $privatePrice = 12.5, array $paymentDates = ['2026-07-10', '2026-08-10'], string $paymentMode = Contract::SCHEDULE): array {

		$this->connect(self::USER);

		$this->setClock(self::CLOCK_SEASON);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: $weeks, privatePrice: $privatePrice);

		// Sans `build()`, qui ne vérifierait ici que la forme des deux dates : le décor veut un
		// échéancier posé, pas le formulaire des réglages, comme `DistributionCancelNotifyTest`.
		$eContract['paymentDates'] = $paymentDates;
		ContractLib::update($eContract, ['paymentDates']);

		$this->tune($eContract, ['absence' => Contract::DEDUCT, 'paymentMode' => $paymentMode]);

		$eCustomer = $this->customer($eStructureAmap, $firstName, email: 'zztest.'.strtolower($firstName).'@example.org');

		$kept = [];
		$position = 0;

		foreach($cDistribution as $eDistribution) {

			if(in_array($position, $released, TRUE) === FALSE) {
				$kept[] = $eDistribution['id'];
			}

			$position++;

		}

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution, $kept);

		$this->sceneAmap = $eStructureAmap;
		$this->sceneContract = ContractLib::getById($eContract['id'], Contract::getSelection());
		$this->sceneProduct = $eProduct;
		$this->scenePoint = $ePoint;

		return [$this->sceneContract, $eSubscription, $cDistribution, \selling\CustomerLib::getById($eCustomer['id'])];

	}

	/**
	 * Le geste de `doUpdate`, par le Lib et dans l'ordre de la page : rend le nombre d'e-mails remis,
	 * zéro quand le bureau ne prévient pas.
	 */
	private function move(Distribution $eDistribution, string $deliveryDate, bool $notify = FALSE): int {

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);

		$fw = new \FailWatch();

		DistributionLib::updateDay($eDistributionRead, ConfigurationLib::readByStructure($this->sceneAmap), $deliveryDate);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('déplacement refusé : '.json_encode($fw->get())));

		DistributionLib::updateShopDate($eDistributionRead);

		return $notify ? DistributionLib::notifyMoved($eDistributionRead) : 0;

	}

	/**
	 * L'absence de l'adhérent reportée sur une autre date qu'il retient, seule façon de reporter un panier
	 * depuis que le report de livraison est retiré (décidé le 2026-11-22).
	 */
	private function absent(Contract $eContract, Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$this->tune($eContract, ['absence' => Contract::POSTPONE]);
		$this->connect($this->userProducer);

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => (string)$eDistributionHost['id']]);

	}

	/** L'annulation du bureau, qui déduit les paniers, par le Lib et dans l'ordre de la page. */
	private function cancel(Distribution $eDistribution): void {

		$eDistributionRead = DistributionLib::getById($eDistribution['id']);
		$c = new \Collection([$eDistributionRead['id'] => $eDistributionRead]);

		DistributionLib::prepareCancelCollection($c);
		DistributionLib::cancelCollection($c);

	}

	/** Le panneau qui déplace une date, rendu sur ce que sa page prépare. */
	private function panel(Distribution $eDistribution): string {

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/distribution:update', ['id' => $eDistribution['id']], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le panneau ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new DistributionUi()->update(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->e)->body;

	}

}
?>
