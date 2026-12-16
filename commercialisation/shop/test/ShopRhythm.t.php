<?php
namespace shop;

/**
 * La page d'une boutique déplie une livraison dans sa ligne (lot 14 du chantier commercialisation, arbitrage
 * du 2026-09-15, 1c-1 et 2c-2) : celle que nomme `?date=`, sinon la première livraison datée à venir, quel que
 * soit son statut (arbitrage 1 du 15/09, planche.md), sinon la ligne En continu active, sinon rien
 * (retour 5 B du lot 7). Ce fichier prouve ce
 * qui se déplie, les chiffres et les états vides de la ligne En continu, et les gestes de la livraison dépliée.
 * L'ordre des decks, les mois, les marques, la sélection et les onglets sont dans `ShopDeckList`.
 *
 * La boutique collective suit la même règle. Ce qui change tient à qui regarde : l'administratrice voit
 * toutes les ventes et le filtre Producteur, un producteur voit d'office ses ventes et ses chiffres.
 *
 * Les deux structures productrices de la collective et leurs utilisateurs sont semés par
 * `ShopSharedFixture`.
 *
 * Lancement : dev/test package=shop file=ShopRhythm
 */
class ShopRhythmTest extends ShopSharedFixtureTest {

	// ---- Ce qui se déplie

	public function testContinuousOnly(): void {

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, NULL);
		$this->createOffer($eDate);

		$eShopPage = $this->runShopPage($eShop);

		$this->assertTrue($eShopPage['isContinuousOnly'], 'une ligne En continu seule ne vend pas qu\'en continu');
		$this->assertEquals($eDate['id'], $eShopPage['eDateUnfolded']['id'], 'la ligne En continu n\'est pas dépliée');

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		$this->assertFalse(str_contains($this->getBlock($h, 'shop-dates'), '/shop/date:program?shop='.$eShop['id']), 'une boutique en continu seul propose une nouvelle livraison');

		// Un historique de livraisons datées sort la boutique du continu seul (arbitrage 3 du 15/09, planche.md) : nouvelle livraison, la ligne En continu garde la main
		$this->createDate($eShop, -7, Date::CLOSED);

		$eShopPage = $this->runShopPage($eShop);

		$this->assertFalse($eShopPage['isContinuousOnly'], 'une ligne En continu avec des passées datées vend en continu seul');
		$this->assertEquals($eDate['id'], $eShopPage['eDateUnfolded']['id'], 'une passée datée prend la main sur la ligne En continu');

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		$this->assertTrue(str_contains($this->getBlock($h, 'shop-dates'), '/shop/date:program?shop='.$eShop['id']), 'une boutique en continu avec un historique daté ne propose pas de nouvelle livraison');
		$this->assertTrue($eShopPage['cDateUpcoming']->notEmpty(), 'la ligne En continu à venir laisse l\'encadré sans livraison à venir');

		// Une livraison datée hors ligne à venir prend la place du moment (arbitrage 1 du 15/09, planche.md), avant la ligne En continu
		$eDateOffline = $this->createDate($eShop, 10, Date::INACTIVE);

		$eShopPage = $this->runShopPage($eShop);
		$this->assertFalse($eShopPage['isContinuousOnly'], 'une livraison hors ligne à venir n\'a pas de deck à venir');
		$this->assertEquals($eDateOffline['id'], $eShopPage['eDatePresent']['id'], 'une livraison hors ligne à venir perd la place du moment');
		$this->assertEquals($eDateOffline['id'], $eShopPage['eDateUnfolded']['id'], 'la ligne En continu passe avant une livraison hors ligne à venir');

		// Une livraison datée en ligne passe avant la ligne (précision 5)
		$eDateOpen = $this->createDate($eShop, 4);

		$eShopPage = $this->runShopPage($eShop);
		$this->assertFalse($eShopPage['isContinuousOnly'], 'une ligne En continu et une livraison à venir ne vendent qu\'en continu');
		$this->assertEquals($eDateOpen['id'], $eShopPage['eDateUnfolded']['id'], 'une boutique mixte ne déplie pas sa livraison à venir');

		// Une livraison datée close à venir compte : elle passe avant la ligne En continu close, qui n'est pas active
		$eShopClosed = $this->createShop();
		$this->createDate($eShopClosed, NULL, Date::CLOSED);
		$eDateClosed = $this->createDate($eShopClosed, 6, Date::CLOSED);

		$eShopPage = $this->runShopPage($eShopClosed);
		$this->assertFalse($eShopPage['isContinuousOnly'], 'une livraison datée close à venir laisse la boutique en continu seul');
		$this->assertEquals($eDateClosed['id'], $eShopPage['eDateUnfolded']['id'], 'une livraison datée close à venir ne se déplie pas');
		$this->assertFalse($eShopPage['datesSelectable'], 'une boutique sans livraison datée active propose la sélection');
		$this->assertFalse($this->runShopPage($eShopClosed, ['select' => 1])['datesSelect'], 'une boutique sans livraison datée active passe en sélection');

		// Une ligne hors ligne ne se déplie pas : la dernière passée se déplie à sa place
		$eShopOffline = $this->createShop();
		$this->createDate($eShopOffline, NULL, Date::INACTIVE);
		$eDateOfflinePast = $this->createDate($eShopOffline, -7, Date::CLOSED);

		$this->assertEquals($eDateOfflinePast['id'], $this->runShopPage($eShopOffline)['eDateUnfolded']['id'], 'une ligne En continu hors ligne se déplie, ou la dernière passée ne se déplie pas');

		// Rien du tout
		$eShopEmpty = $this->createShop();
		$eShopPage = $this->runShopPage($eShopEmpty);

		$this->assertFalse($eShopPage['isContinuousOnly'], 'une boutique sans livraison vend en continu');
		$this->assertTrue($eShopPage['eDateUnfolded']->empty());

	}

	/** Précision 5 : `DateLib::calculateUnfolded()` sur ses quatre issues, et ce que la page charge pour la livraison dépliée. */
	public function testUnfoldedDelivery(): void {

		$eShop = $this->createShop();
		$this->createDate($eShop, -7, Date::CLOSED);
		$eDateNext = $this->createDate($eShop, 3);
		$this->createSale($eShop, $eDateNext);
		$this->createDate($eShop, 10);

		foreach([
			'commandes ouvertes' => [-1, 2],
			'commandes fermées' => [-3, -1],
			'commandes pas encore ouvertes' => [1, 2]
		] as $case => [$startDays, $endDays]) {

			$this->updateOrder($eDateNext, $startDays, $endDays);

			$eShopPage = $this->runShopPage($eShop, ['sales' => Date::SALES_TO_DELIVER]);
			$eDatePage = $eShopPage['eDateUnfolded'];

			$this->assertEquals($eDateNext['id'], $eDatePage['id'], 'la première livraison à venir n\'est pas dépliée, '.$case);
			$this->assertEquals(NULL, $eDatePage['salesFilter'], 'le filtre des decks En continu s\'applique à une livraison datée, '.$case);

			// Chaque compte est une requête : seule la ligne En continu lit les chiffres de ses filtres
			$propertiesComputed = array_values(array_filter(['salesAll', 'salesWeek', 'salesToDeliver'], fn($property) => $eDatePage->offsetExists($property)));
			$this->assertEquals([], $propertiesComputed, 'la page calcule pour une livraison datée des chiffres qu\'elle ne lit pas, '.$case.' : '.implode(', ', $propertiesComputed));

			$h = $this->getBlock(new ShopManageUi()->getDates($this->eStructure, $eShopPage), 'date-'.$eDateNext['id']);

			$this->assertTrue(str_contains($h, 'util-deck-open'), 'la livraison dépliée ne rend pas sa gestion, '.$case);
			$this->assertEquals($eDatePage->acceptOrder() === FALSE, str_contains($h, '?prepare='), 'la préparation ne suit pas la prise des commandes, '.$case);

		}

		// La livraison datée à venir passe avant la ligne En continu, même si ses commandes ne sont pas ouvertes
		$eDateContinuous = $this->createDate($eShop, NULL);

		$this->assertEquals($eDateNext['id'], $this->runShopPage($eShop)['eDateUnfolded']['id'], 'la ligne En continu passe avant la livraison à venir');

		// Sans livraison datée à venir, la ligne En continu passe avant la dernière livraison
		$eShopContinuous = $this->createShop();
		$this->createDate($eShopContinuous, -7, Date::CLOSED);
		$eDateContinuousOnly = $this->createDate($eShopContinuous, NULL);

		$this->assertEquals($eDateContinuousOnly['id'], $this->runShopPage($eShopContinuous)['eDateUnfolded']['id'], 'la dernière livraison passe avant la ligne En continu');

		// Sans livraison à venir, la dernière livraison réalisée se déplie, et son mois s'ouvre avec elle (retour du 18/09, qui revient sur le 5 B du lot 7)
		$eShopPast = $this->createShop();
		$this->createDate($eShopPast, -10, Date::CLOSED);
		$eDatePastOnly = $this->createDate($eShopPast, -3, Date::CLOSED);
		$this->createSale($eShopPast, $eDatePastOnly, \selling\Sale::DELIVERED);

		$eShopPage = $this->runShopPage($eShopPast);

		$this->assertEquals($eDatePastOnly['id'], $eShopPage['eDateUnfolded']['id'], 'la dernière livraison réalisée n\'est pas dépliée sans livraison à venir');
		$this->assertTrue(in_array(substr($eDatePastOnly['deliveryDate'], 0, 7), $eShopPage['monthsOpen'], TRUE), 'le mois de la livraison dépliée reste fermé');

		// Le mois en cours s'ouvre toujours, même quand une livraison à venir est dépliée
		// Le 1er du mois, aucune livraison du mois n'est encore passée : le mois n'a alors pas de ligne à ouvrir
		$eShopMonth = $this->createShop();
		$this->createDate($eShopMonth, 1 - (int)date('j'), Date::CLOSED);
		$eDateUpcoming = $this->createDate($eShopMonth, 5);

		$eShopPage = $this->runShopPage($eShopMonth);

		$this->assertEquals($eDateUpcoming['id'], $eShopPage['eDateUnfolded']['id'], 'la livraison à venir n\'est plus dépliée');
		$this->assertEquals((int)date('j') > 1 ? [substr(\Clock::date(), 0, 7)] : [], $eShopPage['monthsOpen'], 'le mois en cours ne s\'ouvre pas');

	}

	// ---- Tri enregistré par la page de la boutique

	public function testSortIsSavedByShopPage(): void {

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, NULL);
		$this->createSale($eShop, $eDate);

		// La préférence de départ est celle de la dev : chaque sens part donc d'une valeur que le test a posée
		foreach([\structure\Member::CUSTOMER, \structure\Member::POINT] as $sort) {
			$this->runShopPage($eShop, ['sort' => $sort]);
			$this->assertEquals($sort, $this->readSort(), 'la page de la boutique n\'écrit pas le tri demandé : '.$sort);
		}

		// Le défaut du cadriciel est « par client » : finir sur « par mode de livraison » est ce qui laisse voir une écriture non demandée
		$this->runShopPage($eShop);
		$this->assertEquals(\structure\Member::POINT, $this->readSort(), 'la page de la boutique écrit un tri sans qu\'on le demande');

	}

	// ---- Chiffres d'une ligne En continu

	public function testContinuousFigures(): void {

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, NULL);

		$this->createSale($eShop, $eDate);
		$this->createSale($eShop, $eDate, \selling\Sale::PREPARED);
		$this->createSale($eShop, $eDate, \selling\Sale::DELIVERED);
		$eSaleOld = $this->createSale($eShop, $eDate, \selling\Sale::DELIVERED);
		$this->moveCreatedAt($eSaleOld, '-8 days');
		$this->createSale($eShop, $eDate, \selling\Sale::DRAFT);
		$this->createSale($eShop, $eDate, \selling\Sale::CANCELED);

		$eShopPage = $this->runShopPage($eShop);
		$eDatePage = $eShopPage['eDateUnfolded'];

		$this->assertEquals(Date::SALES_TO_DELIVER, $eDatePage['salesFilter'], 'À livrer n\'est pas retenu par défaut alors qu\'il y a des ventes à livrer (décidé le 19/09)');
		$this->assertEquals(4, $eDatePage['salesAll']['countValid']);
		$this->assertEquals(3, $eDatePage['salesWeek']['countValid'], 'la vente de huit jours compte dans les sept derniers jours');
		$this->assertEquals(2, $eDatePage['salesToDeliver']['countValid'], 'à livrer : confirmée et préparée (décidé le 15/09)');
		$this->assertEquals($eDatePage['sales']['countValid'], $eDatePage['salesAll']['countValid'], 'sur une boutique personnelle, les chiffres dépliés et ceux de la ligne diffèrent');

		// Sans vente à livrer, le défaut retombe sur toutes les ventes
		$eShopDelivered = $this->createShop();
		$eDateDelivered = $this->createDate($eShopDelivered, NULL);
		$this->createSale($eShopDelivered, $eDateDelivered, \selling\Sale::DELIVERED);

		$this->assertEquals(Date::SALES_ALL, $this->runShopPage($eShopDelivered)['eDateUnfolded']['salesFilter'], 'sans vente à livrer, le défaut n\'est pas Toutes les ventes');

		// 08 A : la liste montre ce que compte le deck retenu, brouillon et annulée écartés
		foreach([
			Date::SALES_ALL => 4,
			Date::SALES_WEEK => 3,
			Date::SALES_TO_DELIVER => 2,
		] as $sales => $expected) {

			$eDateFiltered = $this->runShopPage($eShop, ['sales' => $sales])['eDateUnfolded'];

			$this->assertEquals($sales, $eDateFiltered['salesFilter']);
			$this->assertEquals($expected, $eDateFiltered['cxSale']->countByDepth(), 'la liste du deck '.$sales.' ne suit pas son compteur');
			$this->assertEquals($expected, $eDateFiltered['sales'.ucfirst($sales)]['countValid'], 'le compteur du deck '.$sales.' change avec le deck retenu');

		}

		$this->assertEquals(Date::SALES_TO_DELIVER, $this->runShopPage($eShop, ['sales' => 'canceled'])['eDateUnfolded']['salesFilter'], 'un filtre inconnu n\'est pas ramené au filtre par défaut');

		$h = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop, ['sales' => Date::SALES_WEEK]));

		$decks = strpos($h, 'class="util-cards util-cards-3');

		if($decks === FALSE) {
			$this->assertFail('decks absents de la ligne En continu');
			return;
		}

		$grid = substr($h, $decks, strpos($h, '</a></div>', $decks) - $decks);

		$this->assertEquals(3, preg_match_all('#<a href="([^"]*[?&]sales=(all|week|toDeliver))" data-ajax="\1" data-ajax-method="get" data-ajax-class="DateManage\.Open" class="util-deck#', $grid), 'la ligne En continu ne porte pas trois decks qui filtrent sans quitter l\'écran');
		$this->assertEquals(2, substr_count($grid, '€'), 'le montant est dit sur Toutes les ventes et 7 derniers jours seulement');
		$this->assertFalse(str_contains($h, '/shop/date:downloadPdf?id='), 'une ligne En continu propose un export');
		$this->assertTrue(str_contains($h, '/selling/sale:createCollection?'));
		$this->assertTrue(str_contains($this->getHead($this->getBlock($h, 'date-'.$eDate['id'])), 'data-dropdown'), 'la ligne En continu perd sa roue');
		$this->assertFalse(str_contains($h, 'class="sale-item-delivery-source'), 'la liste répète le nom de la boutique');

	}

	// ---- 09 : une boutique qui ne vend qu'en continu

	public function testContinuousOnlyHeader(): void {

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, NULL);
		$this->createSale($eShop, $eDate);

		$h = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop));

		$this->assertFalse(str_contains($this->getBlock($h, 'shop-dates'), '/shop/date:program?shop='.$eShop['id']), 'une boutique qui ne vend qu\'en continu propose une nouvelle livraison');
		$this->assertTrue(str_contains($this->getBlock($h, 'date-'.$eDate['id']), 'href="/shop/date:program?shop='.$eShop['id'].'"'), 'la roue ne propose pas d\'ajouter une livraison datée');

		// Datée et en continu : Nouvelle livraison reste
		$this->createDate($eShop, 5);

		$h = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop));

		$this->assertTrue(str_contains($this->getBlock($h, 'shop-dates'), '/shop/date:program?shop='.$eShop['id']), 'une boutique datée et en continu perd sa nouvelle livraison');

	}

	// ---- 05 : Programmer des livraisons

	public function testProgramMenu(): void {

		$eShop = $this->createShop();
		$eDatePast = $this->createDate($eShop, -7, Date::CLOSED);
		$this->createDate($eShop, 5);

		$h = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop));

		$menu = $this->getBlock($h, 'shop-dates');

		$this->assertTrue(str_contains($menu, 'href="/shop/date:program?shop='.$eShop['id'].'"'), 'le menu ne propose pas Programmer des livraisons');
		$this->assertEquals(0, preg_match('#date:create\?shop=\d+&continuous=[01]"#', $menu), 'le menu garde une entrée de création directe');
		$this->assertEquals(0, substr_count($menu, 'date:createCollection'), 'le menu garde Programmer des dates de livraison');
		$this->assertTrue(str_contains($h, 'date:create?shop='.$eShop['id'].'&continuous=0&date='.$eDatePast['id'].'"'), 'la reprise d\'une livraison précédente a disparu du menu');

		// Le panneau : trois decks liens, sans Toujours ouverte quand la boutique vend déjà en continu
		$eShop['hasContinuous'] = FALSE;
		$panel = new DateUi()->program($eShop);

		$this->assertEquals(3, preg_match_all('#<a href="/shop/date:(create\?shop=\d+&continuous=[01]|createCollection\?shop=\d+)"#', $panel->body), 'le panneau ne porte pas trois choix');

		$eShop['hasContinuous'] = TRUE;
		$panel = new DateUi()->program($eShop);

		$this->assertEquals(2, preg_match_all('#<a href="/shop/date:(create\?shop=\d+&continuous=[01]|createCollection\?shop=\d+)"#', $panel->body), 'Toujours ouverte est proposée à une boutique qui vend déjà en continu');
		$this->assertFalse(str_contains($panel->body, 'continuous=1'));

	}

	public function testContinuousFilterWithoutSale(): void {

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, NULL);
		$eSale = $this->createSale($eShop, $eDate, \selling\Sale::DELIVERED);
		$this->moveCreatedAt($eSale, '-8 days');

		$h = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop, ['sales' => Date::SALES_TO_DELIVER]));

		$this->assertTrue(str_contains($h, 'sales='.Date::SALES_ALL.'" data-ajax='), 'les decks disparaissent quand le filtre retenu est vide');

	}

	public function testContinuousWithoutSale(): void {

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, NULL);
		$this->createOffer($eDate);

		$h = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop));

		$this->assertFalse(str_contains($h, 'sales='.Date::SALES_WEEK), 'les decks des filtres sont affichés sans vente');
		$this->assertFalse(str_contains($h, 'sort='.\structure\Member::POINT), 'le tri est affiché sans vente');
		$this->assertEquals(1, substr_count($h, '/selling/sale:createCollection?'), '« Saisir une vente » manque ou est proposé deux fois sur une liste vide');

		// Une ligne close ne prend plus de vente
		Date::model()->update($eDate, ['status' => Date::CLOSED]);

		$eShopPage = $this->runShopPage($eShop, ['date' => $eDate['id']]);
		$this->assertTrue($eShopPage['eDateUnfolded']->is($eDate), 'la ligne close n\'est pas dépliée : le cas ne prouve rien');

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		$this->assertTrue(str_contains($h, '/selling/sale:createCollection?') === ($eDate->acceptCreateSale()), 'la saisie d\'une vente ne suit pas acceptCreateSale()');

	}

	public function testContinuousWithoutProduct(): void {

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, NULL);

		// L'accueil ne se pose qu'au retour de la création de la boutique
		$this->assertEquals(NULL, $this->runShopPage($eShop)['welcome'], 'l\'accueil revient à chaque visite de la boutique');

		// Tant que l'accueil de la boutique demande des produits, la ligne ne le redit pas
		$eShopPage = $this->runShopPage($eShop, ['welcome' => 1]);
		$this->assertEquals(Shop::WELCOME_PRODUCTS, $eShopPage['welcome'], 'une boutique qui n\'a jamais proposé de produit : le cas ne prouve rien');

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);
		$this->assertFalse(str_contains($h, '<a onclick="DateManage.selectPanel(this)" data-panel="'.Date::PANEL_PRODUCTS.'"'), 'la ligne redit l\'accueil de la boutique');

		// Une boutique qui a déjà proposé des produits n'a plus d'accueil : c'est la ligne vide qui le demande
		$this->createOffer($this->createDate($eShop, -7, Date::CLOSED));

		$eShopPage = $this->runShopPage($eShop, ['welcome' => 1]);
		$this->assertTrue($eShopPage['eDateUnfolded']->is($eDate), 'la ligne En continu n\'est pas dépliée : le cas ne prouve rien');

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		$this->assertTrue(str_contains($h, '<a onclick="DateManage.selectPanel(this)" data-panel="'.Date::PANEL_PRODUCTS.'"'), 'une ligne sans produit ne propose pas d\'en ajouter');
		$this->assertEquals(1, substr_count($h, '/selling/sale:createCollection?'), 'la saisie d\'une vente disparaît d\'une ligne sans produit');

		// Un filtre posé dit ce qu'il retient, même sans produit
		$h = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop, ['sales' => Date::SALES_TO_DELIVER]));

		$this->assertFalse(str_contains($h, '<a onclick="DateManage.selectPanel(this)" data-panel="'.Date::PANEL_PRODUCTS.'"'), 'le filtre posé est remplacé par l\'invitation aux produits');

	}

	public function testWelcomeWithoutUpcomingDelivery(): void {

		$eShop = $this->createShop();
		$this->createDate($eShop, NULL, Date::CLOSED);

		// L'adresse de création revisitée quand la seule vente, en continu, est close : aucune date ne reçoit les produits
		$eShopPage = $this->runShopPage($eShop, ['welcome' => 1]);
		$this->assertEquals(NULL, $eShopPage['welcome'], 'l\'accueil propose des produits sans date qui les reçoive');

		// Rendu nu : le lanceur compte les warnings, ceux de la date vide en production
		new ShopManageUi()->getInlineContent($this->eStructure, $eShopPage);

		// Parmi les passées, la plus récente, et d'un même jour la dernière créée
		$this->createDate($eShop, -14);
		$this->createDate($eShop, -7);
		$eDatePast = $this->createDate($eShop, -7);
		$this->assertTrue(DateLib::getForWelcome($eShop)->is($eDatePast), 'l\'accueil ne retient pas la dernière livraison passée');

		// La vente en continu passe avant les passées
		$eDateContinuous = $this->createDate($eShop, NULL, Date::INACTIVE);
		$this->assertTrue(DateLib::getForWelcome($eShop)->is($eDateContinuous), 'une livraison passée passe avant la vente en continu');

		// La plus proche des livraisons à venir, même pas encore ouverte, avant tout le reste ; une close ne compte pas
		$this->createDate($eShop, 14);
		$eDateInactive = $this->createDate($eShop, 7, Date::INACTIVE);
		$this->createDate($eShop, 3, Date::CLOSED);

		$eShopPage = $this->runShopPage($eShop, ['welcome' => 1]);
		$this->assertEquals(Shop::WELCOME_PRODUCTS, $eShopPage['welcome'], 'l\'accueil disparaît devant une livraison à venir sans produit');
		$this->assertTrue($eShopPage['eDateWelcome']->is($eDateInactive), 'l\'accueil ajoute les produits ailleurs qu\'à la prochaine livraison qui n\'est pas close');

	}

	public function testContinuousOrderMostRecentFirst(): void {

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, NULL);

		$eSaleOld = $this->createSale($eShop, $eDate);
		$this->moveCreatedAt($eSaleOld, '-3 days');
		$eSaleNew = $this->createSale($eShop, $eDate);

		$eDate['structure'] = $this->eStructure;
		$cxSale = \selling\SaleLib::getByDate($eShop, $eDate, new \structure\Structure(), \structure\Member::CUSTOMER, 0, 200);

		$this->assertEquals([\Clock::date(), date('Y-m-d', strtotime('-3 days'))], array_keys($cxSale->getArrayCopy()), 'les jours d\'une ligne En continu ne vont pas du plus récent au plus ancien');

		$cxSaleFirst = \selling\SaleLib::getByDate($eShop, $eDate, new \structure\Structure(), \structure\Member::CUSTOMER, 0, 1);
		$this->assertEquals([$eSaleNew['id']], $cxSaleFirst->find(fn() => TRUE, depth: $cxSaleFirst->getDepth())->getIds(), 'la première page ne porte pas la vente la plus récente');

	}

	public function testUnfoldedPagination(): void {

		$eShop = $this->createShop();
		$eDate = $this->createDate($eShop, NULL);
		$this->createSale($eShop, $eDate);
		// Un mois antérieur, que la page laisse replié : le mois en cours s'ouvre toujours
		$this->createDate($eShop, -40, Date::CLOSED);

		$eShopPage = $this->runShopPage($eShop);

		// 401 ventes ne se montent pas dans une transaction en un temps raisonnable : le compte est posé en mémoire
		$eShopPage['eDateUnfolded']['nSale'] = 401;

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		$this->assertTrue(str_contains($h, 'data-page="2"'), 'la pagination ne porte pas la troisième page de 401 ventes');
		$this->assertFalse(str_contains($h, 'data-page="3"'));

		// Changer de livraison ou de filtre repart de la première page. Le mois ne compte plus parmi ces liens : il se déplie par une réponse sur son seul bloc, dont l'adresse ne porte que la boutique et le mois.
		preg_match_all('#<a (?:id="date-row-\d+" )?href="([^"]*)"(?: data-ajax="\1" data-ajax-method="get" data-ajax-class="DateManage\.Open")? class="util-deck(-row|-head)?[ "]#', $h, $matches);

		if(count($matches[1]) < 3) {
			$this->assertFail('les decks des filtres ne sont pas rendus : le cas ne prouve rien');
			return;
		}

		foreach($matches[1] as $url) {
			$this->assertFalse(str_contains($url, 'page='), 'un lien de la liste garde le numéro de page : '.$url);
		}

		preg_match_all('#DateManage\.openMonth\(this, \d+, \d+, &\#039;[0-9-]+&\#039;\)#', $h, $months);

		$this->assertTrue($months[0] !== [], 'aucun mois replié : le geste du mois n\'est pas couvert');

	}

	// ---- Une date à la fois, rien à venir

	public function testSingleWithoutUpcoming(): void {

		$eShop = $this->createShop();
		$eDatePast = $this->createDate($eShop, -3, Date::CLOSED);
		$this->createSale($eShop, $eDatePast, \selling\Sale::DELIVERED);

		$eShopPage = $this->runShopPage($eShop);
		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		$copy = $eDatePast->getCopyDates()['deliveryDate'];

		$this->assertTrue(str_contains($h, \util\DateUi::textual($copy, \util\DateUi::DAY_MONTH)), 'la copie à une semaine manque');

		// Copie qui tomberait dans le passé
		$eShopOld = $this->createShop();
		$eDateOld = $this->createDate($eShopOld, -10, Date::CLOSED);

		$h = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShopOld));

		$this->assertFalse(str_contains($h, \util\DateUi::textual($eDateOld->getCopyDates()['deliveryDate'], \util\DateUi::DAY_MONTH)), 'la copie propose une livraison passée');

	}

	public function testCopyDates(): void {

		$eDate = new Date([
			'orderStartAt' => '2026-09-01 08:00:00',
			'orderEndAt' => '2026-09-03 20:00:00',
			'deliveryDate' => '2026-09-04'
		]);

		$this->assertEquals([
			'orderStartAt' => '2026-09-08 08:00:00',
			'orderEndAt' => '2026-09-10 20:00:00',
			'deliveryDate' => '2026-09-11'
		], $eDate->getCopyDates());

	}

	public function testNextDeliveryGestures(): void {

		$eShop = $this->createShop();
		$eDateNext = $this->createDate($eShop, 3);
		$this->updateOrder($eDateNext, -3, -1);
		$this->createSale($eShop, $eDateNext);
		$eDateLater = $this->createDate($eShop, 10);
		$this->createSale($eShop, $eDateLater);

		$eShopPage = $this->runShopPage($eShop);
		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		// Les gestes de la livraison dépliée sont dans son pli, les autres livraisons sont des lignes sans geste
		$present = $this->getBlock($h, 'date-'.$eDateNext['id']);
		$next = $this->getBlock($h, 'dates-next');

		$this->assertTrue(str_contains($present, '?prepare='), 'la livraison close à préparer ne propose pas la préparation');
		$this->assertTrue(str_contains($present, '/shop/date:downloadPdf?id='.$eDateNext['id']), 'la livraison dépliée ne propose pas l\'export');
		$this->assertTrue(str_contains($this->getHead($present), 'data-dropdown'), 'la livraison dépliée perd sa roue');

		$this->assertTrue(str_contains($next, '<a id="date-row-'.$eDateLater['id'].'" href="'.ShopUi::adminDateUrl($this->eStructure, $eDateLater).'" data-ajax="'.ShopUi::adminDateUrl($this->eStructure, $eDateLater).'" data-ajax-method="get" data-ajax-class="DateManage.Open" class="util-deck-row">'), 'la livraison suivante n\'est pas une ligne qui la déplie');
		$this->assertFalse(str_contains($next, 'data-dropdown'), 'une ligne porte un geste');
		$this->assertEquals(1, $eShopPage['cDateNext'][$eDateLater['id']]['sales']['countValid'], 'une ligne vendue ne dit pas ses ventes');

	}

	// ---- Collective

	public function testSharedAdministrator(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[$eShop, $eDate] = $this->createShared();

		$eShopPage = $this->runShopPage($eShop, ['sales' => Date::SALES_ALL]);
		$eDatePage = $eShopPage['eDateUnfolded'];

		$this->assertTrue($eShopPage['isContinuousOnly'], 'une collective ne suit pas la règle de la boutique personnelle');
		$this->assertTrue($eDatePage['eStructureSelected']->empty(), 'l\'administratrice ne voit pas toutes les ventes d\'office');
		$this->assertEquals(3, $eDatePage['salesAll']['countValid'], 'l\'administratrice ne compte pas les ventes de tous les producteurs, ou compte une vente partagée');
		$this->assertEquals(3, $eDatePage['cxSale']->countByDepth());

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		$this->assertTrue(str_contains($h, 'structure=0'), 'le filtre Producteur manque à l\'administratrice');
		$this->assertFalse(str_contains($h, '/selling/sale:createCollection?'), 'l\'administratrice peut saisir une vente');
		$this->assertTrue(str_contains($this->getHead($this->getBlock($h, 'date-'.$eDate['id'])), 'data-dropdown'), 'l\'administratrice perd la roue de la ligne');

		// Un producteur choisi, puis tous
		$eShopPage = $this->runShopPage($eShop, ['structure' => $this->eStructureA['id']]);
		$this->assertTrue($eShopPage['eDateUnfolded']['eStructureSelected']->is($this->eStructureA));
		$this->assertEquals(2, $eShopPage['eDateUnfolded']['salesAll']['countValid'], 'les chiffres ne suivent pas le producteur choisi');

		$eShopPage = $this->runShopPage($eShop, ['structure' => '']);
		$this->assertTrue($eShopPage['eDateUnfolded']['eStructureSelected']->empty(), '« Tous les producteurs » ne revient pas à toutes les ventes');

	}

	public function testSharedProducer(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[$eShop, $eDate] = $this->createShared();

		$eShopPage = $this->runShopPage($eShop, ['sales' => Date::SALES_ALL], $this->eUserA, $this->eStructureA);
		$eDatePage = $eShopPage['eDateUnfolded'];

		$this->assertTrue($eDatePage['eStructureSelected']->is($this->eStructureA), 'le producteur ne voit pas ses ventes d\'office');
		$this->assertEquals(2, $eDatePage['salesAll']['countValid'], 'le bandeau du producteur ne compte pas ses seules ventes');
		$this->assertEquals(2, $eDatePage['cxSale']->countByDepth());

		$h = new ShopManageUi()->getDates($this->eStructureA, $eShopPage);

		$this->assertTrue(str_contains($h, '/selling/sale:createCollection?'), 'le producteur ne peut pas saisir de vente');
		$head = $this->getHead($this->getBlock($h, 'date-'.$eDate['id']));

		$this->assertTrue($head !== '', 'la tête de la ligne du producteur est introuvable : le cas ne prouve rien');
		$this->assertFalse(str_contains($head, 'data-ajax'), 'le producteur règle la ligne de l\'administratrice');
		// Le lien a quitté la roue : le producteur n'a plus aucun geste sur la ligne de l'administratrice, et la roue ne s'affiche donc pas
		$this->assertFalse(str_contains($head, 'data-dropdown'), 'la tête du producteur porte une roue');

		// Il ne lit que ses ventes, quel que soit le producteur que l'adresse demande : sinon il lirait le client, l'état et le montant des ventes d'un autre
		foreach([
			'un autre producteur' => $this->eStructureB['id'],
			'« Tous les producteurs »' => 0,
			'un filtre vide' => ''
		] as $name => $structure) {

			$eShopPage = $this->runShopPage($eShop, ['structure' => $structure, 'sales' => Date::SALES_ALL], $this->eUserA, $this->eStructureA);

			$this->assertTrue($eShopPage['eDateUnfolded']['eStructureSelected']->is($this->eStructureA), 'le producteur quitte sa part en demandant '.$name);
			$this->assertEquals(2, $eShopPage['eDateUnfolded']['salesAll']['countValid'], 'le producteur compte d\'autres ventes que les siennes en demandant '.$name);
			$this->assertEquals(2, $eShopPage['eDateUnfolded']['cxSale']->countByDepth(), 'le producteur lit d\'autres ventes que les siennes en demandant '.$name);

		}

		// Sans vente, il reste sur sa part
		$eShopEmpty = $this->createSharedShop();
		$this->createDate($eShopEmpty, NULL);

		$this->assertTrue($this->runShopPage($eShopEmpty, [], $this->eUserA, $this->eStructureA)['eDateUnfolded']['eStructureSelected']->is($this->eStructureA), 'le producteur quitte sa part sur une liste vide');

	}

	public function testSharedNextDelivery(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eShop = $this->createSharedShop();
		$eDate = $this->createDate($eShop, 3);
		$this->updateOrder($eDate, -3, -1);
		$this->createSale($eShop, $eDate, \selling\Sale::CONFIRMED, $this->eStructureA);
		$this->createSale($eShop, $eDate, \selling\Sale::CONFIRMED, $this->eStructureB);

		// L'administratrice et le producteur : la livraison dépliée ; seule l'administratrice choisit le producteur, seul le producteur prépare ses commandes, comme sur la page de la livraison avant le lot 14
		foreach([
			'l\'administratrice' => [$this->eStructure, new \user\User(), new \structure\Structure(), TRUE, FALSE],
			'le producteur' => [$this->eStructureA, $this->eUserA, $this->eStructureA, FALSE, TRUE]
		] as $who => [$eStructureView, $eUser, $eStructurePage, $select, $prepare]) {

			$eShopPage = $this->runShopPage($eShop, [], $eUser, $eStructurePage);

			if($eShopPage->empty()) {
				$this->assertFail('la page de la collective ne s\'ouvre pas pour '.$who.' : le cas ne prouve rien');
				continue;
			}

			$this->assertEquals($eDate['id'], $eShopPage['eDateUnfolded']['id'], 'la livraison de la collective n\'est pas dépliée pour '.$who);

			$h = $this->getBlock(new ShopManageUi()->getDates($eStructureView, $eShopPage), 'date-'.$eDate['id']);

			$this->assertEquals($select, str_contains($h, 'structure=0'), 'le sélecteur de producteur de la collective ne suit pas qui regarde, pour '.$who);
			$this->assertEquals($prepare, str_contains($h, '?prepare='), 'la préparation de la collective ne suit pas qui regarde, pour '.$who);
			$this->assertTrue(str_contains($h, 'id="date-'.$eDate['id'].'-tab-'.Date::PANEL_STRUCTURES.'" onclick='), 'le pli de la collective n\'a pas sa ligne Producteurs pour '.$who);

		}

		// La sélection se refuse à qui ne gère pas la boutique : le producteur n'a ni le bouton ni le mode
		$eShopPage = $this->runShopPage($eShop, ['select' => 1], $this->eUserA, $this->eStructureA);

		$this->assertFalse($eShopPage['datesSelect'], 'le producteur passe en sélection par l\'adresse');
		$this->assertFalse(str_contains(new ShopManageUi()->getDates($this->eStructureA, $eShopPage), 'select=1'), 'le producteur peut sélectionner les livraisons de l\'administratrice');

		$eShopPage = $this->runShopPage($eShop, ['select' => 1]);

		$this->assertTrue($eShopPage['datesSelect'], 'l\'administratrice de la collective ne passe pas en sélection : le refus du producteur ne prouve rien');

		// L'administratrice garde l'export dans le pli
		$h = $this->getBlock(new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop)), 'date-'.$eDate['id']);

		$this->assertTrue(str_contains($h, '/shop/date:downloadPdf?id='.$eDate['id']), 'l\'administratrice perd l\'export dans le pli de la livraison');

	}

	public function testSharedMembers(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		[$eShop, $eDate] = $this->createShared();
		$this->createDate($eShop, -7, Date::CLOSED);

		// Les dates d'office, sous deux onglets de page : Livraisons et Producteurs
		$eShopPage = $this->runShopPage($eShop);
		$this->assertEquals('dates', $eShopPage['sharedTab']);
		$this->assertFalse($eShopPage['eDateUnfolded']->empty(), 'la date n\'est plus dépliée sur la page d\'une collective');

		$h = new ShopManageUi()->getSharedTabs($this->eStructure, $eShopPage).new ShopUi()->getDetails($this->eStructure, $eShopPage).new ShopManageUi()->getSharedContent($this->eStructure, $eShopPage);

		$this->assertFalse(str_contains($h, 'Lime.Tab'), 'la page d\'une collective pilote encore des onglets en JS');
		if(str_contains($h, 'id="shop-dates-decks"') === FALSE) {
			$this->assertFail('les livraisons de la collective ne sont pas rendues : le cas ne prouve rien');
			return;
		}

		$url = ShopUi::adminUrl($this->eStructure, $eShop);
		$this->assertTrue(str_contains($h, 'href="'.$url.'?tab=dates"') and str_contains($h, 'href="'.$url.'?tab=members"'), 'les onglets Livraisons et Producteurs ne sont pas rendus');
		$this->assertEquals(2, $eShopPage['cShare']->count(), 'l\'onglet Producteurs ne compte pas ses 2 producteurs');

		// La liste, vue par l'administratrice
		$eShopPage = $this->runShopPage($eShop, ['tab' => 'members']);
		$this->assertEquals('members', $eShopPage['sharedTab']);
		$this->assertTrue($eShopPage['eDateUnfolded']->empty(), 'la liste des producteurs charge les ventes d\'une date');

		$h = new ShopManageUi()->getSharedTabs($this->eStructure, $eShopPage).new ShopUi()->getDetails($this->eStructure, $eShopPage).new ShopManageUi()->getSharedContent($this->eStructure, $eShopPage);

		$this->assertEquals(1, substr_count($h, '/shop/shopInvite:create?shop='.$eShop['id']), 'la liste ne propose pas une fois d\'inviter un producteur');
		$this->assertFalse(str_contains($h, 'id="shop-dates-decks"'), 'la liste des producteurs affiche aussi les dates');

		// Un tab inconnu retombe sur les dates
		$this->assertEquals('dates', $this->runShopPage($eShop, ['tab' => 'departments'])['sharedTab']);

		// Les dates, puis la liste, vues par un producteur sans catalogue
		$h = new ShopManageUi()->getSharedContent($this->eStructureA, $this->runShopPage($eShop, [], $this->eUserA, $this->eStructureA));
		$this->assertTrue(str_contains($h, 'href="/shop/range:create?structure='.$this->eStructureA['id'].'&shop='.$eShop['id'].'" class="btn btn-primary">'), 'l\'accueil du producteur sans catalogue ne propose plus d\'associer un catalogue sur les dates');

		$eShopPage = $this->runShopPage($eShop, ['tab' => 'members'], $this->eUserA, $this->eStructureA);
		$h = new ShopManageUi()->getSharedTabs($this->eStructureA, $eShopPage).new ShopManageUi()->getSharedContent($this->eStructureA, $eShopPage);

		$this->assertTrue(str_contains($h, '?tab=dates"'), 'le producteur n\'a pas l\'onglet des livraisons');
		$this->assertFalse(str_contains($h, '/shop/shopInvite:create'), 'le producteur peut inviter des producteurs');
		$this->assertFalse(str_contains($h, 'href="/shop/range:create?structure='.$this->eStructureA['id'].'&shop='.$eShop['id'].'" class="btn btn-primary">'), 'l\'accueil du producteur propose d\'associer un catalogue sur la liste');

		// Sans producteur, le geste reste dans l'encadré et quitte le titre
		$eShopEmpty = $this->createShop(TRUE);
		$eShopPage = $this->runShopPage($eShopEmpty, ['tab' => 'members']);
		$h = new ShopManageUi()->getSharedTabs($this->eStructure, $eShopPage).new ShopManageUi()->getSharedContent($this->eStructure, $eShopPage);

		// Le même lien qu'ailleurs : c'est le nombre de fois qu'il est rendu qui dit si le titre le double
		$this->assertEquals(1, substr_count($h, '/shop/shopInvite:create?shop='.$eShopEmpty['id']), 'une collective sans producteur double l\'invitation dans le titre');
		$this->assertTrue(str_contains($h, '?tab=dates"'), 'la liste vide perd l\'onglet des livraisons');

		// L'administrateur seul n'a encore invité personne : l'encadré reste, et le titre ne double pas son geste
		$eShopAlone = $this->createShop(TRUE);
		ShopLib::joinShared($eShopAlone, $this->eStructure);
		$h = new ShopManageUi()->getSharedContent($this->eStructure, $this->runShopPage($eShopAlone, ['tab' => 'members']));

		$this->assertEquals(1, substr_count($h, '/shop/shopInvite:create?shop='.$eShopAlone['id']), 'l\'administrateur seul n\'est pas invité à accueillir des producteurs, ou voit l\'invitation en double');

		// Sur une boutique personnelle, la liste n'existe pas
		$eShopPersonal = $this->createShop();
		$this->createDate($eShopPersonal, NULL);
		$this->assertEquals('dates', $this->runShopPage($eShopPersonal, ['tab' => 'members'])['sharedTab'], 'une boutique personnelle ouvre une liste de producteurs');

	}

	// ---- Décor

	/** Une ligne En continu : deux ventes du producteur A, une du B, une vente partagée qui ne compte pas. */
	private function createShared(): array {

		$eShop = $this->createSharedShop();
		$eDate = $this->createDate($eShop, NULL);

		$this->createSale($eShop, $eDate, \selling\Sale::CONFIRMED, $this->eStructureA);
		$this->createSale($eShop, $eDate, \selling\Sale::DELIVERED, $this->eStructureA);
		$this->createSale($eShop, $eDate, \selling\Sale::CONFIRMED, $this->eStructureB);
		$eSaleShared = $this->createSale($eShop, $eDate, \selling\Sale::CONFIRMED, $this->eStructureB);

		// Une vente partagée ne se crée que par la commande d'un client sur la boutique : le profil se pose ici
		\selling\Sale::model()->update($eSaleShared, ['profile' => \selling\Sale::SHARED]);

		return [$eShop, $eDate];

	}

	/** Une vente vieille de plusieurs jours ne se fabrique pas autrement : `createdAt` est posé par la base. */
	private function moveCreatedAt(\selling\Sale $eSale, string $shift): void {
		\selling\Sale::model()->update($eSale, ['createdAt' => date('Y-m-d H:i:s', strtotime($shift))]);
	}

	private function readSort(): string {

		return \structure\Member::model()
			->select('viewShopSort')
			->whereUser($this->getAdmin())
			->whereStructure($this->eStructure)
			->getValue('viewShopSort');

	}

}
?>
