<?php
namespace amap;

/**
 * L'écran des distributions et ses portes : ce que le calendrier du collectif montre, et ce que ses
 * actions refusent à qui n'a pas le droit ou vise une ligne qui n'est pas la sienne.
 *
 * Ce qui s'y prouve :
 * 1. l'écran plein ouvre le panneau de chaque distribution ;
 * 2. le mode sélection pose des cases à cocher `batch[]` rattachées à la barre de sélection, que le
 *    mode lecture ne porte pas : le geste groupé a son appui dans le markup ;
 * 3. le panneau écrit une date décalée et un créneau propre ;
 * 4. le contrat qu'aucun producteur n'a ouvert n'empêche pas la saison, tandis que les deux manques
 *    qui la rendent impossible, le point de retrait et le jour, bloquent en amont : l'écran mène
 *    alors à celui qui manque sans ouvrir le panneau, et la route du panneau ramène à cet écran ceux
 *    qui l'atteignent autrement ;
 * 5. les portes : une structure qui n'est pas une AMAP, un connecté qui n'administre pas, un id
 *    inconnu, un jour déjà occupé ;
 * 6. annuler puis rétablir passe par les deux actions groupées et laisse la date de boutique en place ;
 * 7. le panneau d'une date à venir l'annule par le même choix que son disque, confirmation ou panneau
 *    d'annulation.
 * 8. une date annulée qui suit la fiche reste parmi les deux dates qui la suivent, et garde son
 *    jour sur le calendrier, qui porte chaque date à venir et garde la page d'un mois sans date ;
 *    une annulée qui la précède n'en fait pas partie.
 * 9. les annulées à venir sont préparées à part, dans l'ordre des dates, sans les dates qui se
 *    tiennent ni l'annulée d'un mois écoulé, et la sélection n'en reçoit aucune.
 * 10. l'écran de la boutique, celui d'une ferme, conduit l'AMAP à ses distributions.
 * 11. la liste des boutiques et les paramètres de la boutique, écrans d'une ferme eux aussi, conduisent
 *    l'AMAP à ses distributions et à ses paramètres.
 *
 * Décor : `DistributionFixtureTest`, partagé avec `DistributionTest`.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=amap file=DistributionPage
 */
class DistributionPageTest extends DistributionFixtureTest {

	public function testScreenShowsTheSeason(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$cDistribution = $this->season($eStructure);

		$html = $this->screen($eStructure);

		// La saison n'a pas de producteur : chaque date à venir mène aussi à « Choisir des producteurs ».
		$this->assertEquals($cDistribution->getIds(), $this->opened($html, $cDistribution, holders: TRUE), 'une distribution n\'ouvre ni sa feuille ni « Choisir des producteurs »');

		$data = $this->screenData($eStructure);

		$this->assertEquals($data->cDistributionUpcoming->first()['id'], $data->eDistributionUnfolded['id'], 'la distribution mise en avant n\'est pas la prochaine');

	}

	public function testSelectModeCarriesTheBatch(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$cDistribution = $this->season($eStructure);

		$htmlRead = $this->screen($eStructure);
		$htmlSelect = $this->screen($eStructure, TRUE);

		$this->assertFalse(str_contains($htmlRead, 'name="batch[]"'), 'en lecture, aucune case à cocher');

		$this->assertTrue(str_contains($htmlSelect, 'data-batch="#batch-distribution"'), 'en sélection, la pile est rattachée à la barre');
		$this->assertEquals($cDistribution->count(), substr_count($htmlSelect, 'name="batch[]"'), 'une case à cocher par distribution');
		$this->assertTrue(str_contains($htmlSelect, 'distribution:cancelCollection'), 'la barre ouvre le panneau d\'annulation');
		$this->assertTrue($this->screenData($eStructure, TRUE)->eDistributionUnfolded->empty(), 'en sélection, une distribution reste dépliée à la place de sa case');

	}

	public function testMarksWriteWhatEscapesTheRule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$cDistribution = $this->season($eStructure);

		$eDistribution = $cDistribution->first();
		$dateAfter = new \DateTimeImmutable($eDistribution['shopDate']['deliveryDate'])->modify('+1 day')->format('Y-m-d');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doUpdate', [
			'id' => $eDistribution['id'],
			'deliveryDate' => $dateAfter,
			'slotStart' => '17:00',
			'slotEnd' => '18:30'
		]), 'le panneau écrit le décalage et le créneau');

		$eDistributionUpdated = DistributionLib::getById($eDistribution['id']);

		$this->assertEquals(
			[$dateAfter, '17:00:00', '18:30:00'],
			[\shop\DateLib::getById($eDistributionUpdated['shopDate']['id'])['deliveryDate'], $eDistributionUpdated['slotStart'], $eDistributionUpdated['slotEnd']],
			'la distribution porte le jour décalé et son créneau'
		);

	}

	public function testPastCaseOffersNothingItWouldRefuse(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$cDistribution = $this->season($eStructure);

		$eDistribution = $cDistribution->first();

		$this->assertTrue(str_contains($this->screen($eStructure), 'href="'.DistributionUi::urlUpdate($eDistribution).'"'), 'une distribution à venir ouvre son panneau');

		$this->backdate($eDistribution, 7);

		// Une semaine plus tôt tombe le mois précédent les sept premiers jours du mois, que l'écran ne
		// montre qu'avec « Mois passés ».
		$html = $this->screen($eStructure, past: TRUE);

		$this->assertFalse(str_contains($html, 'href="'.DistributionUi::urlUpdate($eDistribution).'"'), 'une distribution passée ne l\'ouvre plus');
		$this->assertTrue(str_contains($html, 'href="'.SheetUi::url($eDistribution).'"'), 'une distribution passée n\'ouvre plus sa feuille, où l\'on rattrape un émargement');

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdate'], $this->executePage('amap/distribution:update', [
			'id' => $eDistribution['id']
		], 'GET'), 'ce que la case ne propose plus, l\'action le refuse');

	}

	public function testDoorsRefuseWhatTheyMust(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$cDistribution = $this->season($eStructure);

		$cDistribution->rewind();
		$eDistributionFirst = $cDistribution->current();
		$cDistribution->next();
		$eDistributionSecond = $cDistribution->current();

		$this->assertEquals([\FailAction::class, 'Distribution::deliveryDate.free'], $this->executePage('amap/distribution:doUpdate', [
			'id' => $eDistributionFirst['id'],
			'deliveryDate' => $eDistributionSecond['shopDate']['deliveryDate'],
			'slotStart' => '',
			'slotEnd' => ''
		]), 'un jour déjà occupé est refusé, et nommé pour le champ Jour');

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/distribution:doCancelCollection', [
			'ids' => [0]
		])[0], 'un id inconnu ne trouve aucune distribution');

		$this->connect($this->userProducer);

		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/distribution:doUpdate', [
			'id' => $eDistributionFirst['id'],
			'deliveryDate' => $eDistributionFirst['shopDate']['deliveryDate']
		])[0], 'qui n\'administre pas l\'AMAP n\'écrit pas ses distributions');

		$this->assertEquals([\NotAllowedAction::class, 'canManage'], $this->executePage('ferme/'.$eStructure['id'].'/distributions', [], 'GET'), 'ni ne lit son calendrier');

		$eStructureProducer = $this->getStructure($this->structureFirst);

		$this->assertEquals([\NotExpectedAction::class, 'isAmap'], $this->executePage('ferme/'.$eStructureProducer['id'].'/distributions', [], 'GET'), 'une structure productrice n\'a pas de calendrier de collectif, même pour qui l\'administre');

	}

	public function testCancelAndRestoreKeepTheDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$cDistribution = $this->season($eStructure);

		$eDistribution = $cDistribution->first();
		$shopDate = $eDistribution['shopDate']['id'];

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doCancelCollection', [
			'ids' => [$eDistribution['id']]
		]), 'l\'annulation passe');

		$this->assertEquals(Distribution::CANCELED, DistributionLib::getById($eDistribution['id'])['status'], 'la distribution sort de la saison');
		$this->assertTrue(\shop\DateLib::getById($shopDate)->notEmpty(), 'sa date de boutique reste');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doRestoreCollection', [
			'ids' => [$eDistribution['id']]
		]), 'le rétablissement aussi');

		$this->assertEquals(Distribution::ACTIVE, DistributionLib::getById($eDistribution['id'])['status'], 'et elle y revient');

	}

	/**
	 * Le calendrier se pose avant que les producteurs arrivent : une AMAP dont aucun n'a ouvert de
	 * contrat crée ses distributions quand même, et les contrats s'y adossent ensuite.
	 *
	 * Le point de retrait, lui, fait partie du décor : c'est l'autre fait sans lequel le panneau ne
	 * propose ni période ni dates, et ce n'est pas ce que cette méthode pèse.
	 */
	public function testSeasonIsPosedWithoutAnyContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$eShop = $this->shop($eStructure);
		$this->solePoint($eStructure);
		$this->uncatalog($eShop);

		$html = $this->screen($eStructure);
		$panel = $this->seasonPanel($eStructure);

		$this->assertTrue(str_contains($html, DistributionUi::urlCreateCollection($eStructure)), 'la roue ouvre le panneau');
		$this->assertTrue(str_contains($panel, 'name="dates[]"'), 'qui propose les dates à cocher');

		// Le contrôle sait distinguer : une AMAP sans jour réglé n'obtient pas ce panneau du tout, la route
		// la renvoyant à l'écran qui dit ce qui manque.
		$this->unconfigure($eStructure);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/distribution:createCollection', ['amap' => $eStructure['id']], 'GET'), 'sans jour réglé, le panneau ne s\'ouvre pas');

	}

	/**
	 * Le lieu manque avant le jour. Une AMAP qui vient de naître n'a ni l'un ni l'autre, et l'écran vide
	 * ne lui propose alors pas le panneau, qui s'ouvrirait sur un calendrier sans date et sans geste
	 * (décidé le 24/09). L'ordre des deux manques, le lieu puis le jour, est celui de
	 * `DistributionLib::getCollectionMissing()`, éprouvé par `DistributionTest`.
	 *
	 * Le bloc d'appel n'est pas le seul chemin à fermer : la roue crantée est rendue avec l'écran, et
	 * proposait le panneau dans tous les cas. Ce que l'écran ne propose pas, aucune de ses roues ne le
	 * propose non plus, d'où l'assertion sur l'adresse du panneau dans l'écran entier.
	 */
	public function testEmptyScreenBlocksTheSeasonWithoutAPlace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->unconfigure($eStructure);
		$this->unpoint($eStructure);

		$this->assertTrue(DistributionLib::getCollectionPoints($eStructure)->empty(), 'le décor part d\'une AMAP sans point de retrait');

		$urlCreatePoint = '/shop/point:create?structure='.$eStructure['id'].'&type='.\shop\Point::PLACE;

		$html = $this->screen($eStructure);

		$this->assertTrue(str_contains($html, $urlCreatePoint), 'ni lieu ni jour : l\'écran mène à celui qui pose le lieu');
		$this->assertFalse(str_contains($html, DistributionUi::urlCreateCollection($eStructure)), 'aucun chemin de l\'écran n\'ouvre le panneau, pas même la roue crantée');

		$this->configure($eStructure);

		$html = $this->screen($eStructure);

		$this->assertFalse(str_contains($html, DistributionUi::urlCreateCollection($eStructure)), 'le jour réglé sans le lieu, le panneau reste fermé, roue comprise');

		$this->solePoint($eStructure);

		$html = $this->screen($eStructure);

		$this->assertFalse(str_contains($html, $urlCreatePoint), 'le lieu posé, l\'écran ne renvoie plus aux points de retrait');
		$this->assertTrue(str_contains($html, DistributionUi::urlCreateCollection($eStructure)), 'et ouvre le panneau');

	}

	/**
	 * L'écran vide mène à ce qui manque vraiment. Sans jour réglé, poser la saison ne proposerait aucune
	 * date : il envoie donc au calendrier, et non au panneau qui renverrait au même endroit.
	 *
	 * Le lieu est posé d'entrée, le manque qui passe devant le jour étant éprouvé par
	 * `testEmptyScreenBlocksTheSeasonWithoutAPlace()`.
	 */
	public function testEmptyScreenLeadsToWhatIsMissing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->solePoint($eStructure);
		$this->configure($eStructure);

		$html = $this->screen($eStructure);

		$this->assertTrue(str_contains($html, DistributionUi::urlCreateCollection($eStructure)), 'le jour réglé, l\'écran vide ouvre le panneau');

		$this->unconfigure($eStructure);

		$html = $this->screen($eStructure);

		$this->assertTrue(str_contains($html, \amap\ConfigurationUi::urlUpdate($eStructure)), 'sans jour réglé, l\'écran vide mène au calendrier');
		$this->assertFalse(str_contains($html, DistributionUi::urlCreateCollection($eStructure)), 'et ni lui ni la roue crantée n\'ouvrent le panneau');

	}

	/**
	 * Le panneau ne s'ouvre que sur une AMAP qui a son lieu et son jour : la route renvoie les autres à
	 * l'écran des distributions (`testSeasonPanelRouteLeadsBackToWhatIsMissing()`). Ouvert, il propose
	 * les dates, et relit la fermeture des commandes au jour qui précède la distribution.
	 */
	public function testSeasonPanelNamesWhatItTakes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$eShop = $this->shop($eStructure);
		$this->catalog($eStructure, $eShop);

		$this->solePoint($eStructure);

		$this->assertTrue($this->seasonPanelData($eStructure)->calendar !== [], 'les dates ne sont pas proposées');
		$this->assertFalse($this->seasonPanelData($eStructure)->eConfiguration->acceptUpdateWindow(), 'sans boutique en ligne, la fermeture des commandes est dite');

		$this->enableShop($eStructure);

		$this->assertTrue($this->seasonPanelData($eStructure)->eConfiguration->acceptUpdateWindow(), 'avec la boutique en ligne, le panneau ne relit pas la fermeture des commandes');

	}

	/**
	 * Une date dont les commandes sont déjà fermées ne se crée pas : le compte annoncé au-dessus des
	 * cases est celui du bouton.
	 */
	public function testSeasonPanelCountsWhatItCreates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$eShop = $this->shop($eStructure);
		$this->catalog($eStructure, $eShop);
		$this->solePoint($eStructure);

		// Un jeudi après la fermeture de la veille à midi : le jour même ouvre la période, et ses
		// commandes sont closes.
		$this->setClock('2026-10-15 10:00:00');

		$panel = $this->seasonPanel($eStructure);

		$heading = preg_match('/(\d+) dates? de livraison/', $panel, $match) ? (int)$match[1] : NULL;
		$button = preg_match('/Créer (\d+) distributions?/', $panel, $match) ? (int)$match[1] : NULL;

		$this->assertTrue($button !== NULL, 'témoin : le bouton ne dit plus son compte');
		$this->assertEquals($button, $heading, 'le compte des dates n\'est pas celui du bouton');

	}

	/** Le panneau rouvert sur une AMAP qui a déjà des dates porte encore les champs de la période. */
	public function testSeasonPanelDoesNotExplainItsDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$eShop = $this->shop($eStructure);
		$this->catalog($eStructure, $eShop);
		$this->solePoint($eStructure);

		$this->season($eStructure);

		$panel = $this->seasonPanel($eStructure);

		$this->assertTrue(str_contains($panel, 'name="periodStart"'), 'le panneau rouvert sur une AMAP qui a déjà des dates ne porte plus la période');

	}

	/**
	 * La route du panneau porte la garde que l'écran porte déjà : une action dont la précondition manque
	 * ne s'ouvre pas (décidé le 24/09). Elle ne refuse pas sèchement, elle renvoie à l'écran des
	 * distributions, qui nomme le fait qui manque et mène à celui qui le pose.
	 *
	 * Ce renvoi tient les chemins qui ne viennent pas de cet écran et que le lot ne réécrit pas :
	 * l'adresse tapée ou rangée en favori, et l'appel des permanences (`DutyUi::getScreen()`, « Aucune
	 * distribution à venir · Poser les dates »), qui mène ainsi à ce qui manque au lieu d'une impasse.
	 */
	public function testSeasonPanelRouteLeadsBackToWhatIsMissing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->unconfigure($eStructure);
		$this->unpoint($eStructure);

		$eShop = $this->shop($eStructure);
		$this->catalog($eStructure, $eShop);

		$input = ['amap' => $eStructure['id']];

		// Le renvoi est temporaire : le lieu se pose une minute après, et un 301 gardé par le navigateur
		// fermerait le panneau pour de bon.
		$this->assertEquals(
			[\RedirectAction::class, \structure\StructureUi::urlAmapDistributions($eStructure), 'HTTP/1.1 302 Found'],
			$this->redirect($this->executePageAction('amap/distribution:createCollection', $input, 'GET')),
			'ni lieu ni jour : la route n\'ouvre pas le panneau, elle ramène à l\'écran qui nomme ce qui manque, et sans se garder'
		);

		$this->configure($eStructure);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/distribution:createCollection', $input, 'GET'), 'le jour sans le lieu : elle renvoie de même');

		$this->solePoint($eStructure);
		$this->unconfigure($eStructure);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/distribution:createCollection', $input, 'GET'), 'le lieu sans le jour aussi');

		// Le contrôle sait distinguer : les deux faits posés, la même route rend le panneau.
		$this->configure($eStructure);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/distribution:createCollection', $input, 'GET'), 'les deux posés, elle rend le panneau');

	}

	/**
	 * La route qui rafraîchit le calendrier sert le même panneau que celle qui l'ouvre, et porte donc la
	 * même règle. Aucun chemin du produit ne l'atteint dans un état incomplet : `refreshCollectionCalendar()`
	 * lit les champs de période, que le panneau ne pose que lorsqu'il propose des dates. Une URL tapée,
	 * elle, l'atteint, et deux routes d'un même écran dont une seule est gardée s'écartent au premier
	 * chemin qu'on leur ajoute.
	 */
	public function testCalendarRouteCarriesTheSameRule(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->unpoint($eStructure);

		$eShop = $this->shop($eStructure);
		$this->catalog($eStructure, $eShop);

		[$periodStart, $periodEnd] = $this->period();

		$input = [
			'amap' => $eStructure['id'],
			'periodStart' => $periodStart,
			'periodEnd' => $periodEnd
		];

		[$action, $reason] = $this->executePage('amap/distribution:getCollectionCalendar', $input, 'GET');

		$this->assertEquals(\NotExpectedAction::class, $action, 'le jour sans le point : la route ne rend aucune date');
		$this->assertTrue(str_contains($reason, 'seasonMissing'), 'et le refus nomme la règle qui l\'a posé');

		$this->solePoint($eStructure);
		$this->unconfigure($eStructure);

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('amap/distribution:getCollectionCalendar', $input, 'GET')[0], 'le point sans le jour : elle refuse de même');

		// Le contrôle sait distinguer : les deux faits posés, la même route rend son calendrier.
		$this->configure($eStructure);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/distribution:getCollectionCalendar', $input, 'GET'), 'les deux posés, elle rend le calendrier');

	}

	/**
	 * La tête compte les dates à venir jusqu'à la dernière, même sur des dates qui enjambent le
	 * 31 décembre (décidé le 2026-11-21).
	 */
	public function testTitleCountsTheUpcomingDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		// Des dates qui enjambent le 31 décembre, où une saison se serait nommée par ses deux années : le
		// 1er novembre, les huit semaines du décor partent un mois plus tard et finissent en janvier.
		$this->setClock('2026-11-01 10:00:00');

		$cDistribution = $this->season($eStructure);

		$dates = [];

		foreach($cDistribution as $eDistribution) {
			$dates[] = $eDistribution['shopDate']['deliveryDate'];
		}

		$year = (int)substr(min($dates), 0, 4);

		$this->assertDiffer($year, (int)substr(max($dates), 0, 4), 'témoin : les dates du décor ne débordent pas sur l\'année suivante');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('ferme/'.$eStructure['id'].'/distributions', [], 'GET'));

		$this->assertEquals([count($dates), max($dates)], [$data->summary['upcomingAll'], $data->summary['lastUpcoming']], 'la tête ne compte pas les dates à venir jusqu\'à la dernière');

		$months = array_values(array_unique(array_map(fn(string $date) => substr($date, 0, 7), $dates)));
		sort($months);

		// La tête rendue avec les mois que la page prépare, ce que `screen()` ne passe pas.
		$head = new DistributionUi()->getTitle($data->eStructure, $data->summary, $data->seasonMissing, $data->hasDistribution, $data->hasUpcoming, $data->seasonCreate, $data->select, $data->months);

		preg_match_all('/\/amap\/csv:exportDeliveries\?id='.$eStructure['id'].'&month=([0-9]{4}-[0-9]{2})"/', $head, $matches);

		$this->assertEquals($months, $matches[1], 'la roue exporte les livraisons de chaque mois montré, sans passer par les paramètres');

		// Qui n'administre pas l'AMAP : la route d'export le refuse, la roue ne lui offre donc pas le lien.
		$this->connect($this->userProducer);

		$headForeign = new DistributionUi()->getTitle($this->getStructure($eStructure['id']), $data->summary, $data->seasonMissing, $data->hasDistribution, $data->hasUpcoming, $data->seasonCreate, $data->select, $data->months);

		$this->connect(self::USER);

		$this->assertFalse(str_contains($headForeign, '/amap/csv:'), 'sans droit sur les données personnelles, la roue se rend sans aucun export');

	}

	/**
	 * L'écran de la boutique conduit l'AMAP à ses distributions, avec ou sans la date demandée, au lieu de lever sous le
	 * gabarit d'une ferme : l'e-mail de fin des commandes y mène par `ShopUi::adminDateUrl()`, la notification de la
	 * date par `/ferme/{id}/date/{date}`, qui y redirige. Le producteur qui livre l'AMAP ouvre toujours l'écran de la
	 * même boutique sous son propre id, et une boutique qui n'est pas celle de l'AMAP reste introuvable.
	 */
	public function testShopScreenLeadsToDistributions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$eShop = $this->shop($eStructure);
		$eDate = $this->season($eStructure)->first()['shopDate'];
		$eDate['shop'] = $eShop;

		$distributions = \structure\StructureUi::urlAmapDistributions($eStructure);

		$this->assertEquals($distributions, $this->redirection('ferme/'.$eStructure['id'].'/boutique/'.$eShop['id'], [], 'GET'), 'l\'écran de la boutique conduit l\'AMAP à ses distributions');
		$this->assertEquals($distributions, $this->redirection('ferme/'.$eStructure['id'].'/boutique/'.$eShop['id'], ['date' => $eDate['id']], 'GET'), 'la date demandée par l\'e-mail de fin des commandes aussi');

		$this->assertEquals(\shop\ShopUi::adminDateUrl($eStructure, $eDate), $this->redirection('ferme/'.$eStructure['id'].'/date/'.$eDate['id'], [], 'GET'), 'la notification de la date passe par l\'écran de la boutique');

		$eStructureProducer = $this->getStructure($this->structureFirst);
		$this->catalog($eStructure, $eShop, $eStructureProducer);
		$this->joinAmap($eStructure, $eStructureProducer);

		// Le vendeur du producteur n'est pas membre de l'AMAP : l'écran qu'il ouvre est bien celui du producteur.
		$this->addSeller();
		$this->connect($this->userEmployee);

		$this->assertEquals(\ViewAction::class, $this->executePage('ferme/'.$eStructureProducer['id'].'/boutique/'.$eShop['id'], [], 'GET')[0], 'le producteur ouvre la boutique de l\'AMAP sous son propre id');

		// Sous l'id de l'AMAP, dont il n'est pas membre, l'écran lui est refusé : l'e-mail de fin des commandes qui lui est
		// écrit mène donc à la boutique sous son propre id (`amap/SaleDue`).
		[$class] = $this->executePage('ferme/'.$eStructure['id'].'/boutique/'.$eShop['id'], ['date' => $eDate['id']], 'GET');

		$this->assertTrue(is_subclass_of($class, \NotAction::class), 'le producteur ouvre l\'écran de la boutique sous l\'id de l\'AMAP, rendu '.$class);

		$this->connect(self::USER);

		// Non partagée, elle ne peut pas paraître chez l'AMAP.
		$eShopOther = $this->createShopPrivate($eStructureProducer);

		$this->assertEquals(\NotExistsAction::class, $this->executePage('ferme/'.$eStructure['id'].'/boutique/'.$eShopOther['id'], [], 'GET')[0], 'une boutique qui n\'est pas la sienne reste introuvable');

	}

	/**
	 * La liste des boutiques et les paramètres de la boutique sont des écrans d'une ferme : l'AMAP y arrive par le bloc
	 * des boutiques de son accueil, et par la roue de sa boutique ouverte depuis une structure productrice dont son
	 * bureau est membre. Elle en est conduite à ses distributions et à ses paramètres. La structure productrice garde
	 * ses deux écrans, et qui n'administre pas l'AMAP reste refusé sur sa boutique au lieu d'être redirigé.
	 */
	public function testShopListAndSettingsLeadToAmapScreens(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eShop = $this->shop($eStructure);

		$this->assertEquals(\structure\StructureUi::urlAmapDistributions($eStructure), $this->redirection('ferme/'.$eStructure['id'].'/boutiques', [], 'GET'), 'la liste des boutiques conduit l\'AMAP à ses distributions');
		$this->assertEquals(\structure\StructureUi::urlSettingsCommercialisation($eStructure).'#'.ConfigurationUi::getFeatureId('shop'), $this->redirection('shop/configuration:update', ['id' => $eShop['id']], 'GET'), 'les paramètres de la boutique conduisent l\'AMAP à la carte de sa boutique dans ses paramètres');

		$eStructureProducer = $this->getStructure($this->structureFirst);
		$this->joinAmap($eStructure, $eStructureProducer);

		$this->connect($this->userProducer);

		// Une boutique propre au producteur, à côté de celle de l'AMAP, pour que sa liste et ses paramètres aient un écran à rendre.
		$eShopProducer = $this->createShopPrivate($eStructureProducer);

		$this->assertEquals(\ViewAction::class, $this->executePage('ferme/'.$eStructureProducer['id'].'/boutiques', [], 'GET')[0], 'la structure productrice garde sa liste des boutiques');
		$this->assertEquals(\ViewAction::class, $this->executePage('shop/configuration:update', ['id' => $eShopProducer['id']], 'GET')[0], 'la structure productrice garde les paramètres de sa boutique');

		[$class] = $this->executePage('shop/configuration:update', ['id' => $eShop['id']], 'GET');

		$this->assertTrue(is_subclass_of($class, \NotAction::class), 'qui n\'administre pas l\'AMAP reste refusé sur les paramètres de sa boutique, rendu '.$class);

	}

	/**
	 * La route refuse la saison avec **un seul** message, sur chacun des deux manques. La composition que
	 * fait la route est ce qui se prouve ici : `prepareCollection()` seule était déjà verte, et c'est
	 * `prepareCollection()`, appelée sur son refus, qui posait un second refus faux sur la période.
	 */
	public function testRouteRefusesTheSeasonWithOneMessage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->unpoint($eStructure);

		$eShop = $this->shop($eStructure);
		$this->catalog($eStructure, $eShop);

		[$periodStart, $periodEnd, $thursdays] = $this->period();

		$input = [
			'amap' => $eStructure['id'],
			'periodStart' => $periodStart,
			'periodEnd' => $periodEnd,
			'dates' => $thursdays
		];

		// Le panneau ne laisse plus poser une saison sans point de retrait, mais la route reste ouverte à
		// un POST forgé. Le refus est celui du package et non plus celui du socle (`Date::points.owned`),
		// pour la même raison que celui du jour : une clé `shop\Date::…` ne s'explique pas sur l'écran
		// d'une AMAP. Le jour est réglé ici, donc le refus ne peut venir que du point qui manque, et il
		// reste seul.
		$this->assertEquals([\FailAction::class, 'Distribution::seasonPoint'], $this->executePage('amap/distribution:doCreateCollection', $input), 'sans point de retrait, l\'AMAP refuse la saison sous son propre nom');

		$this->solePoint($eStructure);

		$this->unconfigure($eStructure);

		$this->assertEquals([\FailAction::class, 'Distribution::seasonDay'], $this->executePage('amap/distribution:doCreateCollection', $input), 'un seul refus, celui du jour manquant, sur une période pourtant remplie');

		// Le contrôle sait distinguer : la même route, les deux termes tenus, pose les dates.
		$this->configure($eStructure);

		$action = $this->executePageAction('amap/distribution:doCreateCollection', $input);

		$this->assertEquals(
			[\RedirectAction::class, DistributionUi::urlList($eStructure, updated: ['added' => count($thursdays)]), 'HTTP/1.1 302 Found'],
			$this->redirect($action),
			'la même route passe une fois les deux termes tenus, et revient sur l\'écran des distributions avec leur nombre'
		);

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/distributions', ['added' => count($thursdays)], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(count($thursdays), $data->added, 'l\'écran ne lit pas le nombre de dates posées');

	}

	/**
	 * La première date à venir annulée : la fiche passe à la suivante, et les deux dates qui suivent la
	 * fiche sont celles d'après, pas l'annulée qui la précède.
	 */
	public function testACanceledDateBeforeTheRecordDoesNotFollowIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$cDistribution = $this->season($eStructure);
		$distributions = array_values($cDistribution->makeArray(fn(Distribution $eDistribution) => $eDistribution));

		if($this->assertDecorPresent(count($distributions) >= 4, 'quatre dates à venir') === FALSE) {
			return;
		}

		$this->cancelAll(new \Collection([$distributions[0]]));

		$data = $this->screenData($eStructure);

		$this->assertEquals($distributions[1]['id'], $data->eDistributionUnfolded['id'], 'la fiche n\'est pas la date qui suit l\'annulée');
		$this->assertEquals([$distributions[2]['id'], $distributions[3]['id']], $data->cDistributionComing->getIds(), 'l\'annulée qui précède la fiche passe pour une date qui la suit, ou une date d\'après manque');

	}

	/**
	 * La distribution qui suit la fiche, annulée sans report : elle garde sa place sous la fiche, que sa
	 * ligne barre, et le calendrier la garde sur son jour, à côté des dates qui se tiennent.
	 */
	public function testTheCanceledDateKeepsItsPlaceAndItsDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$cDistribution = $this->season($eStructure);
		$eDistributionCanceled = $cDistribution->slice(1, 1, preserveKeys: TRUE)->first();

		$this->cancelAll(new \Collection([$eDistributionCanceled]));

		$data = $this->screenData($eStructure);

		$this->assertEquals($cDistribution->first()['id'], $data->eDistributionUnfolded['id'], 'témoin : la fiche n\'est pas la première date');
		$this->assertEquals([$eDistributionCanceled['id'], $cDistribution->slice(2, 1)->first()['id']], $data->cDistributionComing->getIds(), 'la date annulée qui suit la fiche n\'est pas sous elle, ou la date d\'après manque');
		$this->assertEquals(Distribution::CANCELED, $data->cDistributionComing[$eDistributionCanceled['id']]['status'], 'la date sous la fiche ne se sait pas annulée');

		$days = [];

		foreach($data->calendar as $sheet) {
			foreach($sheet['days'] as $day => $eDistribution) {
				if($eDistribution->notEmpty()) {
					$days[$eDistribution['id']] = $sheet['month'].'-'.sprintf('%02d', $day);
				}
			}
		}

		$this->assertEquals($data->cDistributionUpcoming->count(), $data->upcoming, 'le titre du calendrier ne compte pas les dates qu\'il montre');
		$this->assertEquals($eDistributionCanceled['shopDate']['deliveryDate'], $days[$eDistributionCanceled['id']], 'la date annulée n\'est pas sur son jour du calendrier');
		$this->assertEquals($data->cDistributionUpcoming->getIds(), array_keys($days), 'le calendrier ne porte pas chaque date à venir, une fois');

	}

	/**
	 * Les annulées à venir, que l'écran nomme sous le calendrier : elles seules, dans l'ordre des dates
	 * quel que soit celui des annulations. La sélection montre déjà chaque date dans sa liste, et n'en
	 * reçoit aucune.
	 */
	public function testTheCanceledUpcomingDatesAreSetApart(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$cDistribution = $this->season($eStructure);
		$ids = $cDistribution->getIds();

		$this->assertEquals([], $this->screenData($eStructure)->cDistributionCanceled->getIds(), 'sans date annulée, des distributions sont données pour annulées');

		// La plus tardive d'abord : l'ordre rendu est celui des dates, pas celui des gestes.
		$this->cancelAll($cDistribution->find(fn(Distribution $eDistribution) => ($eDistribution['id'] === $ids[6]), clone: FALSE));
		$this->cancelAll($cDistribution->find(fn(Distribution $eDistribution) => ($eDistribution['id'] === $ids[2]), clone: FALSE));

		$data = $this->screenData($eStructure);

		$this->assertEquals(count($ids), $data->cDistributionUpcoming->count(), 'témoin : une date de la saison n\'est plus à venir, le cas ne se pose pas');
		$this->assertEquals([$ids[2], $ids[6]], $data->cDistributionCanceled->getIds(), 'les annulées à venir ne sont pas les deux dates annulées, dans l\'ordre des dates');
		$this->assertFalse($data->cDistributionCanceled->offsetExists($ids[3]), 'une date qui se tient est donnée pour annulée');

		$dataSelect = $this->screenData($eStructure, TRUE);

		$this->assertEquals(2, DistributionLib::countCanceled($dataSelect->cDistributionUpcoming), 'témoin : la sélection ne lit plus les deux dates annulées, le cas ne se pose pas');
		$this->assertTrue($dataSelect->cDistributionCanceled->empty(), 'la sélection reçoit les annulées à venir, que sa liste montre déjà');

	}

	/**
	 * Une annulée dont le jour est passé reste au calendrier, barrée sur son jour avec « Mois passés »
	 * quand son mois est écoulé : elle n'est plus parmi les annulées à venir.
	 */
	public function testThePastCanceledDateStaysInItsMonth(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$cDistribution = $this->season($eStructure);
		$eDistributionPast = $cDistribution->first();
		$eDistributionUpcoming = $cDistribution->last();

		$this->cancelAll(new \Collection([$eDistributionPast, $eDistributionUpcoming]));
		$this->backdate($eDistributionPast, 40);

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/distributions', ['past' => 1], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertTrue($data->cDistributionShown->offsetExists($eDistributionPast['id']), 'l\'annulée passée n\'est pas au calendrier des mois passés');
		$this->assertEquals([$eDistributionUpcoming['id']], $data->cDistributionCanceled->getIds(), 'les annulées à venir ne sont pas la seule annulée qui reste à venir');

	}

	/**
	 * Le calendrier en pages de mois : du mois de la première date à celui de la dernière, un mois sans
	 * date gardant sa page, le 1er décalé sur une semaine qui commence le lundi.
	 */
	public function testCalendarKeepsAnEmptyMonth(): void {

		$cDistribution = new \Collection();

		foreach(['2026-10-21', '2026-12-02'] as $position => $date) {
			$cDistribution[$position + 1] = new Distribution(['id' => $position + 1, 'shopDate' => new \shop\Date(['deliveryDate' => $date])]);
		}

		$calendar = DistributionLib::getCalendar($cDistribution);

		$this->assertEquals(['2026-10', '2026-11', '2026-12'], array_column($calendar, 'month'), 'le mois sans date perd sa page');
		$this->assertEquals([3, 6, 1], array_column($calendar, 'offset'), 'le 1er n\'est pas sur son jour de la semaine');
		$this->assertEquals([31, 30, 31], array_map(fn(array $sheet) => count($sheet['days']), $calendar), 'un mois n\'a pas tous ses jours');
		$this->assertEquals([1, 2], [$calendar[0]['days'][21]['id'], $calendar[2]['days'][2]['id']], 'une date n\'est pas sur son jour');
		$this->assertTrue($calendar[1]['days'][15]->empty(), 'un jour sans date porte une distribution');
		$this->assertEquals([], DistributionLib::getCalendar(new \Collection()), 'sans date, le calendrier a une page');

	}

	/**
	 * Toutes les distributions annulées : l'écran est le seul endroit d'où l'on rétablit, il ne peut donc
	 * ni tomber ni se rendre en lecture seule, sinon l'AMAP n'a plus aucun moyen de revenir en arrière.
	 */
	public function testScreenSurvivesEveryDistributionCanceled(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$cDistribution = $this->season($eStructure);

		$this->cancelAll($cDistribution);

		$html = $this->screen($eStructure);

		$this->assertEquals($cDistribution->getIds(), $this->opened($html, $cDistribution), 'une distribution annulée n\'ouvre plus sa feuille');
		$data = $this->screenData($eStructure);

		$this->assertTrue($data->eDistributionUnfolded->empty(), 'une distribution annulée est mise en avant comme la prochaine');
		$this->assertTrue($data->cDistributionComing->empty(), 'sans fiche, des dates la suivent');

		$select = $this->screen($eStructure, TRUE);

		$this->assertTrue(str_contains($select, 'batch-distribution'), 'la sélection porte la barre de lot, sans laquelle rien ne se rétablit');
		$this->assertEquals($cDistribution->count(), substr_count($select, 'name="batch[]"'), 'et une case à cocher par distribution annulée');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doRestoreCollection', [
			'ids' => $cDistribution->getIds()
		]), 'le rétablissement groupé passe depuis cet état');

	}


	/** Le message dit la distribution annulée ou rétablie, ou le nombre de celles qui changent. */
	public function testTheToastCountsTheDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		[$first, $second, $third] = array_slice($this->season($eStructure)->getIds(), 0, 3);

		$this->assertEquals(['Distribution::canceledCollection', ['count' => 1, 'sent' => 0]], $this->success($this->executePageAction('amap/distribution:doCancelCollection', ['ids' => [$first]])), 'une seule date annulée ne se compte pas');
		$this->assertEquals(['Distribution::canceledCollection', ['count' => 2, 'sent' => 0]], $this->success($this->executePageAction('amap/distribution:doCancelCollection', ['ids' => [$second, $third]])), 'deux dates annulées ne se comptent pas');
		$this->assertEquals(['Distribution::restoredCollection', ['count' => 1]], $this->success($this->executePageAction('amap/distribution:doRestoreCollection', ['ids' => [$first]])), 'une seule date rétablie ne se compte pas');
		$this->assertEquals(['Distribution::restoredCollection', ['count' => 2]], $this->success($this->executePageAction('amap/distribution:doRestoreCollection', ['ids' => [$second, $third]])), 'deux dates rétablies ne se comptent pas');

	}

	/**
	 * Le panneau d'une date annulée, ouvert par « Régler le créneau », offre de la rétablir. Celui d'une
	 * date active ne l'offre pas.
	 */
	public function testTheCanceledPanelOffersToRestore(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		[$first, $second] = array_slice($this->season($eStructure)->getIds(), 0, 2);

		$restore = 'data-ajax="/amap/distribution:doRestoreCollection" post-ids="'.$first.'"';

		$this->assertFalse(str_contains($this->renderDistributionPanel('update', $first)->body, 'doRestoreCollection'), 'témoin : le panneau d\'une date active offre de la rétablir');

		$this->executePage('amap/distribution:doCancelCollection', ['ids' => [$first]]);

		$body = $this->renderDistributionPanel('update', $first)->body;

		$this->assertTrue(str_contains($body, $restore), 'le panneau d\'une date annulée n\'offre pas de la rétablir');
		$this->assertFalse(str_contains($this->renderDistributionPanel('update', $second)->body, 'doRestoreCollection'), 'une autre date active offre de se rétablir');

	}

	/**
	 * La feuille d'une date l'annule par le geste de son disque sur la page des distributions, à la
	 * confirmation près, puis, annulée, la rétablit depuis son bloc, sans le panneau de la date. Chaque
	 * geste recharge l'écran qui le porte, la feuille, et non la liste.
	 */
	public function testTheSheetCancelsAndRestoresLikeTheList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->season($eStructure);

		// La date dépliée de la liste, la seule qui y porte la roue.
		$list = $this->renderView('ferme/'.$eStructure['id'].'/distributions', 'amap/distribution', '/ferme/{id}/distributions');

		if($this->assertDecorPresent(preg_match('/data-ajax="\/amap\/distribution:doCancelCollection" post-ids="([0-9]+)" data-confirm="[^"]*"/', $list, $match) === 1, 'une date dépliée que la liste offre d\'annuler') === FALSE) {
			return;
		}

		[$cancel, $id] = $match;

		$path = 'ferme/'.$eStructure['id'].'/distributions/'.$id.'/feuille';

		$this->assertTrue(str_contains($this->renderView($path, 'amap/sheet', 'get'), $cancel), 'la roue de la feuille n\'annule pas la date par le geste de la liste');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doCancelCollection', ['ids' => [$id]]), 'l\'annulation ne recharge pas la feuille');
		$this->assertEquals(Distribution::CANCELED, Distribution::model()->select(['status'])->whereId($id)->get()['status'], 'la date n\'est pas annulée');

		$sheet = $this->renderView($path, 'amap/sheet', 'get');

		$this->assertFalse(str_contains($sheet, 'doCancelCollection'), 'la roue d\'une date annulée offre encore de l\'annuler');
		$this->assertTrue(str_contains($sheet, 'data-ajax="/amap/distribution:doRestoreCollection" post-ids="'.$id.'"'), 'la feuille d\'une date annulée ne la rétablit pas');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doRestoreCollection', ['ids' => [$id]]), 'le rétablissement ne recharge pas la feuille');
		$this->assertEquals(Distribution::ACTIVE, Distribution::model()->select(['status'])->whereId($id)->get()['status'], 'la date n\'est pas rétablie');

		$this->assertFalse(str_contains($this->renderView($path, 'amap/sheet', 'get'), 'doRestoreCollection'), 'la feuille d\'une date rétablie offre encore de la rétablir');

	}

	/** Le panneau d'« Annuler » d'une date sans souscription signée ne dit pas qu'une souscription perd son panier. */
	public function testTheCancelPanelSaysNoSubscriptionLoses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$panel = $this->renderDistributionPanel('cancel', $this->season($eStructure)->first()['id']);

		$this->assertEquals(NULL, $panel->subTitle, 'le panneau d\'une date sans contrat engagé a un sous-titre, qui compte zéro');

	}

	/**
	 * Le panneau d'une date à venir porte « Annuler », par le même choix que le disque de la date
	 * dépliée : la confirmation sans souscription engagée, le panneau d'annulation dès qu'une
	 * souscription engagée a un panier ce jour-là. Le panneau d'une date annulée ne l'offre plus.
	 */
	public function testTheDatePanelOffersToCancel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$id = $this->season($eStructure)->first()['id'];

		$action = $this->executePageAction('amap/distribution:update', ['id' => $id], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(0, $data->e['subscriptionsEngaged'], 'le panneau ne compte pas les souscriptions engagées du jour');
		$this->assertEquals(['duties', 'places', 'taken', 'notified'], array_keys($data->e['dutiesWithdrawn']), 'le panneau ne prépare pas les permanenciers que l\'annulation prévient');

		$footer = $this->renderDistributionPanel('update', $id)->footer;

		$this->assertTrue(str_contains($footer, 'data-ajax="/amap/distribution:doCancelCollection" post-ids="'.$id.'"'), 'sans souscription engagée, le panneau n\'annule pas la date par la confirmation');

		$footer = $this->renderDistributionPanel('update', $id, function(\stdClass $data) {
			$data->e['subscriptionsEngaged'] = 1;
		})->footer;

		$this->assertTrue(str_contains($footer, 'href="/amap/distribution:cancel?id='.$id.'"'), 'une souscription engagée, le panneau ne mène pas au panneau d\'annulation');

		$this->executePage('amap/distribution:doCancelCollection', ['ids' => [$id]]);

		$this->assertEquals(NULL, $this->renderDistributionPanel('update', $id)->footer, 'le panneau d\'une date annulée offre encore de l\'annuler');

	}

	/**
	 * @return array<int> Les distributions dont l'écran ouvre la feuille, ou « Choisir des producteurs »
	 * avec `$holders`, au moins une fois, dans l'ordre de la collection.
	 */
	private function opened(string $html, \Collection $cDistribution, bool $holders = FALSE): array {

		$ids = [];

		foreach($cDistribution as $eDistribution) {
			if(
				str_contains($html, 'href="'.SheetUi::url($eDistribution).'"') or
				($holders and str_contains($html, 'href="'.DistributionUi::urlUpdateHolders($eDistribution).'"'))
			) {
				$ids[] = $eDistribution['id'];
			}
		}

		return $ids;

	}

	/** Ce que la page des distributions prépare, en lecture ou en sélection. */
	private function screenData(\structure\Structure $eStructure, bool $select = FALSE): \stdClass {

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/distributions', $select ? ['select' => 1] : [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function success(?\Action $action): array|string|null {

		if(($action instanceof \ReloadAction) === FALSE) {
			return $action === NULL ? NULL : get_class($action);
		}

		return [
			new \ReflectionProperty(\ReloadAction::class, 'fqn')->getValue($action),
			new \ReflectionProperty(\ReloadAction::class, 'options')->getValue($action)
		];

	}

	/** Ce que le panneau « Poser les dates » prépare, avant que l'UI ne le rende. */
	private function seasonPanelData(\structure\Structure $eStructure): \stdClass {
		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/distribution:createCollection', ['amap' => $eStructure['id']], 'GET'));
	}

	/**
	 * Un panneau de la distribution, tel que sa page le prépare et que sa vue le rend. `$prepare`
	 * retouche ce que la page a préparé, pour un état que le décor ne sait pas faire naître.
	 */
	private function renderDistributionPanel(string $name, int $id, ?\Closure $prepare = NULL): \Panel {

		$action = $this->executePageAction('amap/distribution:'.$name, ['id' => $id], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		if($prepare !== NULL) {
			$prepare($data);
		}

		$view = $this->getView('amap/distribution', $name);
		$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);
		$template->setData($data);

		return new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

	}

	/**
	 * La structure productrice rattachée à l'AMAP, ce qui la fait entrer sur sa boutique (`ProducerLib::joinShop()`),
	 * quand elle ne l'est pas déjà : le décor ne la rattache pas, et seule une participation laissée par un lancement
	 * ancien la faisait paraître sur la boutique dans la base de dev.
	 */
	private function joinAmap(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer): void {

		$eProducer = Producer::model()
			->select('id')
			->whereAmap($eStructureAmap)
			->whereProducer($eStructureProducer)
			->get();

		if($eProducer->notEmpty()) {
			return;
		}

		$this->seedLegal($eStructureProducer);

		$this->createProducer(new Producer([
			'amap' => $eStructureAmap,
			'producer' => $eStructureProducer,
			'user' => $this->getUser($this->userProducer)
		]), $this->getUser($this->userProducer));

	}

	/** Une boutique propre à la structure, écrite sans build() qui jugerait un formulaire de création. */
	private function createShopPrivate(\structure\Structure $eStructure): \shop\Shop {

		$eShop = new \shop\Shop([
			'name' => 'zzTest Boutique '.uniqid(),
			'fqn' => 'zztest-boutique-'.uniqid(),
			'structure' => $eStructure,
			'type' => \shop\Shop::PRIVATE,
			'shared' => FALSE
		]);

		$this->inStructure($eStructure, fn() => \shop\ShopLib::create($eShop));

		return $eShop;

	}

}
?>
