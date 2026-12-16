<?php
namespace shop;

/**
 * La liste des livraisons dans la page de la boutique (lot 14 du chantier commercialisation, arbitrage v3 du
 * 15/09 et précisions du maquetteur) :
 *
 * - l'ordre 1c-1 : les lignes En continu, le groupe « N livraisons à venir », la livraison du moment en deck,
 *   puis un groupe par mois passé, du plus récent au plus ancien ;
 * - une seule livraison dépliée, choisie par `DateLib::calculateUnfolded()` : `?date` s'il désigne une
 *   livraison de la boutique, sinon la première datée à venir quel que soit son statut, sinon la ligne En
 *   continu active, sinon rien. Dépliée dans un groupe, elle y remplace sa ligne par son deck ;
 * - les mois passés ne chargent leurs lignes que s'ils sont ouverts, par `?month=AAAA-MM` ou parce que la
 *   dépliée y tombe : le poids de la page ne suit pas le nombre de passées, et le total d'un mois est la
 *   somme de ses lignes ;
 * - l'ancienne adresse `/ferme/{id}/date/{date}` renvoie sur la boutique avec `?date=` ;
 * - la sélection (3 bis) replie tout, ne charge ni ne rend les mois passés (arbitrage 2 du 15/09, planche.md)
 *   et n'ouvre le groupe à venir que s'il a une case ;
 * - la marque d'une ligne (4 bis) et les onglets d'une livraison (lot 16, livraison dépliée) : l'onglet ouvert selon l'étape ou `?panel`, les plis, la barre des repliées.
 *
 * Les largeurs, l'ouverture côté client et la case de groupe se vérifient dans Chrome : ce fichier fixe ce
 * que la page charge et le balisage qu'elle pose.
 *
 * Lancement : dev/test package=shop file=ShopDeckList
 */
class ShopDeckListTest extends ShopPageFixtureTest {

	// ---- L'ordre de la liste

	public function testOrder(): void {

		$eShop = $this->createShop();
		$eDateContinuous = $this->createDate($eShop, NULL);
		$eDatePresent = $this->createDate($eShop, 3);
		$eDateNext = $this->createDate($eShop, 10);
		$eDateLater = $this->createDate($eShop, 17);
		$eDateRecent = $this->createDate($eShop, $this->daysTo(date('Y-m-02', strtotime('first day of -2 month'))), Date::CLOSED);
		$eDateOld = $this->createDate($eShop, $this->daysTo(date('Y-m-02', strtotime('first day of -3 month'))), Date::CLOSED);

		$eShopPage = $this->runShopPage($eShop);

		$monthRecent = substr($eDateRecent['deliveryDate'], 0, 7);
		$monthOld = substr($eDateOld['deliveryDate'], 0, 7);

		$this->assertEquals([$eDateContinuous['id']], $eShopPage['cDateContinuous']->getIds(), 'les lignes En continu');
		$this->assertEquals($eDatePresent['id'], $eShopPage['eDatePresent']['id'], 'la livraison du moment est la première à venir');
		$this->assertEquals([$eDateNext['id'], $eDateLater['id']], $eShopPage['cDateNext']->getIds(), 'le groupe à venir porte la livraison du moment');
		$this->assertEquals([$monthRecent, $monthOld], array_keys($eShopPage['months']), 'les mois passés ne vont pas du plus récent au plus ancien');
		$this->assertEquals([], $eShopPage['monthsOpen'], 'un mois passé s\'ouvre sans être demandé');
		$this->assertTrue($eShopPage['ccDatePast']->empty(), 'la page charge les lignes d\'un mois fermé');

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		$positions = array_map(fn(string $id) => strpos($h, '<div id="'.$id.'"'), ['date-'.$eDateContinuous['id'], 'dates-next', 'date-'.$eDatePresent['id'], 'dates-'.$monthRecent, 'dates-'.$monthOld]);

		$this->assertFalse(in_array(FALSE, $positions, TRUE), 'un bloc de la liste manque : '.implode(', ', array_map(fn($position) => var_export($position, TRUE), $positions)));

		// Le groupe à venir : fermé, il s'ouvre sur place
		$next = $this->getBlock($h, 'dates-next');

		$this->assertEquals(0, preg_match('#^<div id="dates-next" class="[^"]*util-deck-open#', $next), 'le groupe à venir n\'est pas fermé');
		$this->assertTrue(str_contains($this->getHead($next), \main\DesignUi::getDeckToggle()), 'le groupe à venir ne s\'ouvre pas sur place');

		// La livraison du moment : dépliée, tête à deux ouvreurs
		$present = $this->getBlock($h, 'date-'.$eDatePresent['id']);

		$this->assertEquals(1, preg_match('#^<div id="date-'.$eDatePresent['id'].'" class="[^"]*util-deck-open#', $present), 'la livraison du moment n\'est pas dépliée');
		$this->assertEquals(2, substr_count($this->getHead($present), \main\DesignUi::getDeckToggle()), 'la tête dépliée n\'a pas deux ouvreurs sur place');
		$this->assertTrue(str_contains($present, 'util-deck-fold'), 'la livraison du moment n\'a pas de pli');

		// Un mois fermé : un geste qui répond sur le seul bloc du mois, et non une navigation
		$month = $this->getBlock($h, 'dates-'.$monthRecent);

		$this->assertTrue(str_contains($month, attr('onclick', 'DateManage.openMonth(this, '.$this->eStructure['id'].', '.$eShop['id'].', \''.$monthRecent.'\')')), 'le mois fermé ne se déplie pas par une réponse ciblée');
		$this->assertFalse(str_contains($month, '<a href='), 'le mois fermé navigue au lieu de se déplier sur place');

		// Le garde-fou de « une action ne renvoie que ce qui change » : la réponse ciblée rend le bloc que rend l'écran entier, à l'octet près
		$hOpen = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop, ['date' => $eDatePresent['id'], 'month' => $monthRecent]));

		$eShopMonth = $this->runShopPage($eShop, ['date' => $eDatePresent['id']]);
		$eShopMonth['months'] = DateLib::getPastMonthsByShop($eShopMonth, $this->eStructure->hasVat());
		$eShopMonth['eDateUnfolded'] = new Date();
		$eShopMonth['datesSelect'] = FALSE;

		$this->assertEquals(
			$this->getBlock($hOpen, 'dates-'.$monthRecent),
			new DateUi()->getMonth($this->eStructure, $eShopMonth, $monthRecent, DateLib::getPastByMonths($eShopMonth, [$monthRecent])[$monthRecent]),
			'la réponse ciblée du mois ne rend pas le même bloc que l\'écran entier'
		);
		$this->assertEquals([1, 0], [$eShopPage['months'][$monthRecent]['dates'], $eShopPage['months'][$monthRecent]['countValid']], 'le mois ne compte pas sa livraison, ou compte des ventes qu\'il n\'a pas');
		$this->assertFalse(str_contains($month, 'util-deck-open') or str_contains($month, 'util-deck-fold'), 'le mois fermé rend ses lignes');

	}

	public function testUnfoldedPrecedence(): void {

		$eShop = $this->createShop();
		$eDateContinuous = $this->createDate($eShop, NULL, Date::INACTIVE);
		$eDatePastOld = $this->createDate($eShop, -60, Date::CLOSED);
		$eDatePast = $this->createDate($eShop, -3, Date::CLOSED);

		// Le mois en cours s'ouvre toujours, en tête, quand il a des livraisons passées
		$monthCurrent = substr(\Clock::date(), 0, 7);
		$monthsOpen = fn(Shop $eShopPage, string $month) => array_values(array_unique(array_merge(array_key_exists($monthCurrent, $eShopPage['months']) ? [$monthCurrent] : [], [$month])));

		// Sans rien à venir qui se déplie, la dernière passée se déplie dans son mois (retour du 18/09, qui revient sur le 5 B du 15/09)
		$eShopPage = $this->runShopPage($eShop);
		$monthPast = substr($eDatePast['deliveryDate'], 0, 7);

		$this->assertEquals($eDatePast['id'], $eShopPage['eDateUnfolded']['id'], 'la dernière passée n\'est pas dépliée, ou la ligne hors ligne l\'est');
		$this->assertTrue($eShopPage['eDatePresent']->empty(), 'une passée devient la livraison du moment');
		$this->assertEquals($monthsOpen($eShopPage, $monthPast), $eShopPage['monthsOpen'], 'le mois de la dernière passée ne s\'ouvre pas');

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		$this->assertTrue(str_contains($this->getBlock($h, 'dates-'.$monthPast), 'data-unfolded="'.$eDatePast['id'].'"'), 'la dernière passée ne se déplie pas dans son mois');

		// Sans aucune livraison à venir, l'encadré prend la place du deck à venir
		$eShopPast = $this->createShop();
		$eDatePastOnly = $this->createDate($eShopPast, -3, Date::CLOSED);

		$h = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShopPast));

		// Le bloc « Aucune livraison à venir » lui-même, tel que le helper l'ouvre et le titre, car la livraison passée dépliée porte ses propres blocs vides
		$empty = str_replace('</div>', '', \main\DesignUi::getBlockEmpty(s("Aucune livraison à venir")));
		$this->assertTrue(str_contains($h, $empty), 'l\'encadré ne remplace pas le deck à venir');
		$this->assertTrue(str_contains($h, 'data-unfolded="'.$eDatePastOnly['id'].'"'), 'la seule livraison, passée, ne se déplie pas');

		// ?date d'une passée : elle, dans son mois ouvert
		$eShopPage = $this->runShopPage($eShop, ['date' => $eDatePast['id']]);

		$this->assertEquals($eDatePast['id'], $eShopPage['eDateUnfolded']['id'], '?date ne déplie pas la passée demandée');
		$this->assertEquals($monthsOpen($eShopPage, $monthPast), $eShopPage['monthsOpen'], 'le mois de la dépliée ne s\'ouvre pas, ou pas avec le seul mois en cours');

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);
		$month = $this->getBlock($h, 'dates-'.$monthPast);

		$this->assertTrue(str_contains($month, 'util-deck-open'), 'le mois de la dépliée est fermé');
		$this->assertEquals(1, preg_match('#<div id="date-row-'.$eDatePast['id'].'" class="[^"]*util-deck-open" data-unfolded="'.$eDatePast['id'].'">#', $month), 'la dépliée ne remplace pas sa ligne par son créneau');

		// Le créneau se replie en redevenant une ligne : ses deux ouvreurs demandent au serveur de ne rien déplier
		$slot = $this->getHead($this->getBlock($month, 'date-row-'.$eDatePast['id']));

		$this->assertEquals(2, substr_count($slot, $this->getTargeted(ShopUi::adminUrl($this->eStructure, $eShop).'?date=0')), 'le créneau ne se replie pas en ligne par ses deux ouvreurs');
		$this->assertFalse(str_contains($slot, 'classList.toggle'), 'le créneau se replie sur place et garde sa tête');
		$this->assertFalse(str_contains($month, 'href="'.ShopUi::adminDateUrl($this->eStructure, $eDatePast).'#'), 'la dépliée garde aussi sa ligne');

		// ?date d'une passée d'un autre mois : elle, et seulement son mois
		$monthPastOld = substr($eDatePastOld['deliveryDate'], 0, 7);
		$eShopPage = $this->runShopPage($eShop, ['date' => $eDatePastOld['id']]);

		$this->assertEquals($eDatePastOld['id'], $eShopPage['eDateUnfolded']['id'], '?date ne déplie pas la livraison demandée');
		$this->assertEquals($monthsOpen($eShopPage, $monthPastOld), $eShopPage['monthsOpen'], '?date n\'ouvre pas le mois de la livraison demandée, ou pas avec le seul mois en cours');
		$this->assertEquals($monthsOpen($eShopPage, $monthPastOld), array_keys($eShopPage['ccDatePast']->getArrayCopy()), 'la page charge les lignes d\'un autre mois');

		// La ligne En continu active passe avant la passée
		Date::model()->update($eDateContinuous, ['status' => Date::ACTIVE]);

		$this->assertEquals($eDateContinuous['id'], $this->runShopPage($eShop)['eDateUnfolded']['id'], 'la passée passe avant la ligne En continu active');

		// La première livraison à venir prend la place du moment, hors ligne comprise (arbitrage 1 du 15/09, planche.md)
		$eDateOffline = $this->createDate($eShop, 2, Date::INACTIVE);
		$this->createDate($eShop, 5, Date::CLOSED);
		$eDateActive = $this->createDate($eShop, 8);

		$eShopPage = $this->runShopPage($eShop);

		$this->assertEquals($eDateOffline['id'], $eShopPage['eDateUnfolded']['id'], 'la première livraison à venir, hors ligne, n\'est pas dépliée');
		$this->assertEquals($eDateOffline['id'], $eShopPage['eDatePresent']['id'], 'la première livraison à venir, hors ligne, n\'est pas la livraison du moment');

		// ?date d'une livraison à venir du groupe : elle se déplie dans le groupe ouvert, la livraison du moment reste
		$h = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop, ['date' => $eDateActive['id']]));
		$next = $this->getBlock($h, 'dates-next');

		$this->assertEquals(1, preg_match('#^<div id="dates-next" class="[^"]*util-deck-open#', $next), 'le groupe de la dépliée est fermé');
		$this->assertEquals(1, preg_match('#<div id="date-row-'.$eDateActive['id'].'" class="[^"]*util-deck-open" data-unfolded="'.$eDateActive['id'].'">#', $next), 'la dépliée ne prend pas un créneau dans le groupe à venir');
		$this->assertEquals(1, preg_match('#<div id="date-'.$eDateOffline['id'].'" class="(?![^"]*util-deck-open)[^"]*"#', $h), 'la livraison du moment se déplie avec une autre');
		$this->assertEquals(1, substr_count($h, 'data-unfolded='), 'plus d\'une livraison est dépliée');

		// ?date d'une autre boutique ou mal formé : ignoré, sans erreur
		$eShopOther = $this->createShop();
		$eDateOther = $this->createDate($eShopOther, 4);

		foreach([
			'd\'une autre boutique' => $eDateOther['id'],
			'mal formé' => 'abc'
		] as $case => $date) {

			$eShopPage = $this->runShopPage($eShop, ['date' => $date]);

			$this->assertEquals($eDateOffline['id'], $eShopPage['eDateUnfolded']['id'], '?date '.$case.' change la dépliée');
			$this->assertTrue($eShopPage['eDateRequested']->empty(), '?date '.$case.' est retenu');

		}

		// ?date=0 est le repli d'un créneau : rien n'est déplié, pas même la ligne En continu
		$eShopPage = $this->runShopPage($eShop, ['date' => 0]);

		$this->assertTrue($eShopPage['eDateUnfolded']->empty(), '?date=0 déplie une livraison');

		// Rien du tout
		$this->assertTrue($this->runShopPage($this->createShop())['eDateUnfolded']->empty(), 'une boutique sans livraison déplie quelque chose');

	}

	// ---- Les mois passés

	public function testMonths(): void {

		$hasVat = $this->eStructure->conf()['hasVat'];

		$eShop = $this->createShop();
		$this->createDate($eShop, 3);

		$first = date('Y-m-01', strtotime('first day of -2 month'));
		$month = substr($first, 0, 7);

		$eDateFirst = $this->createDate($eShop, $this->daysTo($first));
		$eDateSecond = $this->createDate($eShop, $this->daysTo(date('Y-m-02', strtotime($first))), Date::CLOSED);

		$this->createSale($eShop, $eDateFirst, \selling\Sale::DELIVERED);
		$this->createSale($eShop, $eDateFirst, \selling\Sale::PREPARED);
		$this->createSale($eShop, $eDateFirst, \selling\Sale::DRAFT);
		$this->createSale($eShop, $eDateSecond, \selling\Sale::CONFIRMED);
		$this->createSale($eShop, $eDateSecond, \selling\Sale::CANCELED);
		$eSaleShared = $this->createSale($eShop, $eDateSecond, \selling\Sale::DELIVERED);
		\selling\Sale::model()->update($eSaleShared, ['profile' => \selling\Sale::SHARED]);

		$eShopPage = $this->runShopPage($eShop, ['month' => $month]);

		$this->assertEquals([$month], $eShopPage['monthsOpen'], '?month n\'ouvre pas le mois');

		if($eShopPage['ccDatePast']->offsetExists($month) === FALSE) {
			$this->assertFail('les lignes du mois demandé ne sont pas chargées');
			return;
		}

		$cDate = $eShopPage['ccDatePast'][$month];
		$figures = $eShopPage['months'][$month];

		$this->assertEquals([$eDateSecond['id'], $eDateFirst['id']], $cDate->getIds(), 'les lignes du mois ne vont pas de la plus récente à la plus ancienne');
		$this->assertEquals(['dates' => 2, 'type' => Date::PRIVATE, 'countValid' => 3, 'amountValid' => $hasVat ? 36.0 : 30.0], $figures, 'le total du mois ne compte pas les seules ventes validées, hors vente partagée');
		$countValid = 0;
		$amountValid = 0.0;

		foreach($cDate as $eDate) {
			$countValid += $eDate['sales']['countValid'];
			$amountValid += $eDate->getAmountValid($hasVat);
		}

		$this->assertEquals($countValid, $figures['countValid'], 'le nombre de ventes du mois n\'est pas la somme de ses lignes');
		$this->assertEquals($amountValid, $figures['amountValid'], 'le montant du mois n\'est pas la somme de ses lignes');

		$h = $this->getBlock(new ShopManageUi()->getDates($this->eStructure, $eShopPage), 'dates-'.$month);

		$this->assertTrue(preg_match('#^<div id="dates-'.$month.'" class="[^"]*util-deck-open#', $h) === 1 and str_contains($this->getHead($h), \main\DesignUi::getDeckToggle()), 'le mois ouvert ne se referme pas sur place');
		$this->assertEquals($hasVat, str_contains($this->getHead($h), ' TTC'), 'le résumé du mois ne dit pas la base de taxes de son montant');
		$this->assertTrue(str_contains($h, '<a id="date-row-'.$eDateFirst['id'].'" '.$this->getOpener($eDateFirst)), 'une ligne du mois ne mène pas à sa livraison dépliée');

		// Des types mêlés : le montant ne dit pas sa base de taxes
		if($hasVat) {

			Date::model()->update($eDateSecond, ['type' => Date::PRO]);

			$eShopPage = $this->runShopPage($eShop, ['month' => $month]);

			$this->assertEquals(NULL, $eShopPage['months'][$month]['type']);
			$this->assertEquals(24.0 + 10.0, $eShopPage['months'][$month]['amountValid'], 'le montant d\'une livraison professionnelle n\'est pas hors taxes');
			$this->assertFalse(str_contains($this->getHead($this->getBlock(new ShopManageUi()->getDates($this->eStructure, $eShopPage), 'dates-'.$month)), ' TTC'), 'un mois aux types mêlés dit une base de taxes');

		} else {
			$this->assertFail('la structure du test n\'a pas la TVA : la base de taxes du mois n\'est pas éprouvée');
		}

		// ?month sans livraison ou mal formé : sans effet
		foreach([
			'sans livraison' => date('Y-m', strtotime('first day of -5 month')),
			'à venir' => date('Y-m'),
			'mois 13' => date('Y').'-13',
			'sans zéro' => date('Y').'-9',
			'texte' => 'abc',
			'tableau' => [$month]
		] as $case => $value) {

			$eShopPage = $this->runShopPage($eShop, ['month' => $value]);

			$this->assertEquals([], $eShopPage['monthsOpen'], '?month '.$case.' ouvre un mois');
			$this->assertTrue($eShopPage['ccDatePast']->empty(), '?month '.$case.' charge des lignes');

		}

	}

	// ---- Ouvrir une livraison sans quitter l'écran

	/**
	 * Ouvrir une livraison ne rend que les deux emplacements qui changent, celui qui se replie et celui qui se
	 * déplie (arbitrage « jamais c'est jamais » du 16/09). La page prépare l'écran entier dans les deux cas :
	 * chaque emplacement de la réponse ciblée doit donc être, à l'octet près, celui de l'écran rechargé.
	 */
	public function testTargetedOpening(): void {

		$eShop = $this->createShop();
		$eDatePresent = $this->createDate($eShop, 2);
		$eDateNext = $this->createDate($eShop, 9);
		$eDatePast = $this->createDate($eShop, -3, Date::CLOSED);
		$this->createSale($eShop, $eDatePast, \selling\Sale::DELIVERED);

		$month = substr($eDatePast['deliveryDate'], 0, 7);

		// Le rang du groupe à venir, au-dessus de la livraison du moment dépliée par défaut
		$this->assertTargetedOpening($eShop, ['date' => $eDateNext['id']], $eDatePresent, 'date-'.$eDatePresent['id'], 'date-row-'.$eDateNext['id']);

		// Le rang d'un mois, sous la livraison à venir qui se replie
		$this->assertTargetedOpening($eShop, ['date' => $eDatePast['id'], 'month' => $month], $eDateNext, 'date-row-'.$eDateNext['id'], 'date-row-'.$eDatePast['id']);

		// La tête de la livraison du moment, au-dessus de la passée qui se replie dans son mois resté ouvert
		$this->assertTargetedOpening($eShop, ['date' => $eDatePresent['id'], 'month' => $month], $eDatePast, 'date-row-'.$eDatePast['id'], 'date-'.$eDatePresent['id']);

		// Rien n'était déplié : seul l'emplacement qui s'ouvre est rendu
		[$data] = $this->executePage('ferme/'.$this->eStructure['id'].'/boutique/'.$eShop['id'], ['date' => $eDateNext['id'], 'folded' => ''], new \user\User());

		$this->assertTrue($data->eDateFolded->empty(), 'une livraison se replie alors que rien n\'était déplié');

		// Une livraison d'une autre boutique ne se replie pas ici
		$eDateOther = $this->createDate($this->createShop(), 4);

		[$data] = $this->executePage('ferme/'.$this->eStructure['id'].'/boutique/'.$eShop['id'], ['date' => $eDateNext['id'], 'folded' => $eDateOther['id']], new \user\User());

		$this->assertTrue($data->eDateFolded->empty(), 'une livraison d\'une autre boutique se replie sur cet écran');

		// Sans « folded », l'écran reste l'écran entier
		[, $action] = $this->executePage('ferme/'.$this->eStructure['id'].'/boutique/'.$eShop['id'], ['date' => $eDateNext['id']], new \user\User());

		$this->assertEquals(NULL, new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action), 'l\'écran entier répond par la vue ciblée');

	}

	public function testFoldPagination(): void {

		$screenUrl = new \ReflectionMethod(DateUi::class, 'getScreenUrl');

		// LIME_REQUEST d'une réponse ciblée est l'adresse de sa requête, folded compris
		$request = '/ferme/'.$this->eStructure['id'].'/boutique/1?date=3&folded=4&page=1';

		$this->assertEquals('/ferme/'.$this->eStructure['id'].'/boutique/1?date=3&page=1', $screenUrl->invoke(NULL, $request), 'folded reste dans l\'adresse de l\'écran');
		$this->assertEquals('/ferme/'.$this->eStructure['id'].'/boutique/1?date=3', $screenUrl->invoke(NULL, '/ferme/'.$this->eStructure['id'].'/boutique/1?folded=4&date=3'), 'folded en tête d\'adresse n\'est pas retiré');

		$eShop = $this->createShop();
		$eShop['structure'] = $this->eStructure;

		$eDate = new Date([
			'id' => 1,
			'deliveryDate' => NULL,
			'points' => [],
			'nSale' => 450,
			'number' => 200,
			'groupBy' => [],
			'shop' => $eShop,
		]);

		$h = new \selling\SaleUi()->getShopList($eShop, $eDate, new \Collection(), new \Collection(), \structure\Member::CUSTOMER, 1, $screenUrl->invoke(NULL, $request));

		preg_match_all('#href="([^"]*)" data-ajax="([^"]*)" data-ajax-method="get" data-ajax-class="DateManage\.Open" data-page="(\d)"#', $h, $pages, PREG_SET_ORDER);

		$this->assertTrue(str_contains($h, 'data-batch="#batch-sale"'), 'le tableau des ventes n\'est pas rattaché à sa barre');
		$this->assertEquals(5, count($pages), 'la pagination du pli ne porte pas cinq liens ciblés');
		$this->assertEquals(5, substr_count($h, 'data-page="'), 'un lien de la pagination du pli navigue encore');

		foreach($pages as [, $href, $ajax, $page]) {
			$this->assertEquals($href, $ajax, 'le lien de la page '.$page.' ne charge pas son adresse');
			$this->assertEquals('/ferme/'.$this->eStructure['id'].'/boutique/1?date=3&page='.$page, $href, 'la page '.$page.' n\'a pas l\'adresse de l\'écran');
		}

		$this->assertTrue(str_contains($h, encode("Lime.Pagination.form('/ferme/".$this->eStructure['id']."/boutique/1?date=3&page={page}', this, 'DateManage.Open');")), '« Aller à » ne charge pas la page sur place');
		$this->assertFalse(str_contains($h, 'folded'), 'folded se recopie dans l\'adresse des pages');

		$source = file_get_contents(__DIR__.'/../ui/Date.u.php');

		$this->assertEquals(1, substr_count($source, 'string $request = LIME_REQUEST'), 'getScreenUrl() ne part plus de LIME_REQUEST');
		$this->assertEquals(2, substr_count($source, 'LIME_REQUEST'), 'une adresse de l\'écran des livraisons part de LIME_REQUEST sans passer par getScreenUrl()');

	}

	private function assertTargetedOpening(Shop $eShop, array $get, Date $eDateFolded, string $slotFolded, string $slotUnfolded): void {

		$label = 'ouvrir #'.$get['date'].' en repliant #'.$eDateFolded['id'];

		[$data, $action] = $this->executePage('ferme/'.$this->eStructure['id'].'/boutique/'.$eShop['id'], $get + ['folded' => $eDateFolded['id']], new \user\User());

		$this->assertEquals(':unfold', new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action), $label.' : la page ne répond pas par la vue ciblée');
		$this->assertEquals($eDateFolded['id'], $data->eDateFolded['id'], $label.' : la page ne prépare pas la livraison qui se replie');

		$ui = new DateUi();
		$eShopTargeted = $data->eShop;

		$this->assertEquals($slotFolded, $ui->getSlotId($eShopTargeted, $data->eDateFolded), $label.' : l\'emplacement qui se replie n\'est pas le bon');
		$this->assertEquals($slotUnfolded, $ui->getSlotId($eShopTargeted, $eShopTargeted['eDateUnfolded']), $label.' : l\'emplacement qui se déplie n\'est pas le bon');

		$h = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop, $get));

		$this->assertEquals(
			$this->getSlot($h, $slotFolded),
			$ui->getSlot($this->eStructure, $eShopTargeted, $data->eDateFolded),
			$label.' : l\'emplacement replié diffère de l\'écran rechargé'
		);

		$this->assertEquals(
			$this->getSlot($h, $slotUnfolded),
			$ui->getSlot($this->eStructure, $eShopTargeted, $eShopTargeted['eDateUnfolded']),
			$label.' : l\'emplacement déplié diffère de l\'écran rechargé'
		);

	}

	/** Un emplacement de livraison dans l'écran : un deck ou le rang qui l'enveloppe, une div, ou un rang replié, un lien. */
	private function getSlot(string $h, string $id): string {

		$block = $this->getBlock($h, $id);

		if($block !== '') {
			return $block;
		}

		$start = strpos($h, '<a id="'.$id.'" ');

		if($start === FALSE) {
			$this->assertFail('l\'emplacement '.$id.' n\'est pas dans l\'écran');
			return '';
		}

		return substr($h, $start, strpos($h, '</a>', $start) + 4 - $start);

	}

	public function testWeightIgnoresPastCount(): void {

		$sizes = [];

		foreach([1, 12] as $count) {

			$eShop = $this->createShop();
			$this->createDate($eShop, 3);

			foreach(['first day of -2 month', 'first day of -3 month'] as $shift) {

				$first = date('Y-m-01', strtotime($shift));

				foreach(range(1, $count) as $day) {
					$this->createDate($eShop, $this->daysTo(date('Y-m-d', strtotime($first.' +'.($day - 1).' day'))), Date::CLOSED);
				}

			}

			$eShopPage = $this->runShopPage($eShop);

			$this->assertTrue($eShopPage['ccDatePast']->empty(), $count.' passées par mois : la page charge des lignes de mois fermés');

			$sizes[$count] = strlen(new ShopManageUi()->getDates($this->eStructure, $eShopPage));

		}

		// « 12 livraisons » et les couches du groupe ajoutent quelques octets par mois, jamais une ligne
		$this->assertTrue(abs($sizes[12] - $sizes[1]) < 100, 'le poids de la liste suit le nombre de passées : '.$sizes[1].' → '.$sizes[12].' octets');

	}

	// ---- L'ancienne adresse

	public function testOldAddressRedirects(): void {

		$eShop = $this->createShop();

		foreach([3, -3, NULL] as $days) {

			$eDate = $this->createDate($eShop, $days, ($days !== NULL and $days < 0) ? Date::CLOSED : Date::ACTIVE);

			[, $action] = $this->executePage('ferme/'.$this->eStructure['id'].'/date/'.$eDate['id'], [], $this->getAdmin());

			if($action instanceof \RedirectAction === FALSE) {
				$this->assertFail('l\'ancienne adresse de la livraison #'.$eDate['id'].' ne redirige pas : '.($action === NULL ? 'aucune action' : get_class($action)));
				continue;
			}

			$this->assertEquals(ShopUi::adminDateUrl($this->eStructure, $eDate), new \ReflectionProperty($action, 'url')->getValue($action), 'l\'ancienne adresse ne renvoie pas sur la boutique avec ?date=');

		}

	}

	/**
	 * La ligne En continu ouvre sa propre gestion, et non la boutique d'où l'on vient.
	 *
	 * Venu de ShopFqn, où il gardait le lien de la carte En continu vers `/ferme/<id>/date/<id>` : la gestion
	 * se déplie désormais dans la page de la boutique, que l'adresse de la livraison nomme par `?date=`.
	 */
	public function testContinuousOpensItsManagement(): void {

		$eShop = $this->createShop();
		$this->createDate($eShop, 3);
		$eDateContinuous = $this->createDate($eShop, NULL);

		$this->assertEquals(ShopUi::adminUrl($this->eStructure, $eShop).'?date='.$eDateContinuous['id'], ShopUi::adminDateUrl($this->eStructure, $eDateContinuous), 'la ligne En continu renvoie ailleurs que sur sa gestion');

		$eShopPage = $this->runShopPage($eShop, ['date' => $eDateContinuous['id']]);

		$this->assertEquals($eDateContinuous['id'], $eShopPage['eDateUnfolded']['id'] ?? NULL, 'l\'adresse de la ligne En continu ne la déplie pas');

		$h = $this->getBlock(new ShopManageUi()->getDates($this->eStructure, $eShopPage), 'date-'.$eDateContinuous['id']);

		$this->assertTrue(str_contains($h, 'util-deck-fold'), 'la ligne En continu dépliée ne rend pas sa gestion');

		// Sur une livraison sans catalogue, le menu propose d'ajouter des produits
		$eDate = $eShopPage['eDateUnfolded'];
		$eDate['catalogs'] = NULL;

		$h = new DateUi()->getMenu($this->eStructure, $eShopPage, $eDate, 0, FALSE);
		$this->assertTrue(str_contains($h, 'href="/shop/date:update?id='.$eDate['id'].'"'), 'le menu de la ligne En continu ne propose pas de paramétrer la livraison');
		$this->assertTrue(str_contains($h, 'href="/catalog/offer:createCollection?date='.$eDate['id'].'"'), 'le menu de la ligne En continu n\'ajoute pas de produits');

		$eDate['deliveryDate'] = date('Y-m-d', strtotime('+7 days'));

		$h = new DateUi()->getMenu($this->eStructure, $eShopPage, $eDate, 0, FALSE);
		$this->assertTrue(str_contains($h, 'href="/shop/date:update?id='.$eDate['id'].'"'), 'le menu d\'une date ne propose pas de paramétrer la livraison');
		$this->assertTrue(str_contains($h, 'href="/catalog/offer:createCollection?date='.$eDate['id'].'"'), 'le menu d\'une date n\'ajoute pas des produits à la livraison');
		$this->assertFalse(str_contains($h, 'data-copy-selector'), 'le menu propose encore de copier un lien, que la boutique donne déjà au-dessus');

		// La mise en ligne a quitté le commutateur de la tête pour la roue : un seul geste, au même endroit que les autres
		$this->assertTrue(str_contains($h, 'data-ajax="/shop/date:doUpdateStatus" post-id="'.$eDate['id'].'" post-status="'.Date::INACTIVE.'"'), 'le menu d\'une livraison en ligne ne propose pas de la mettre hors ligne');

		$eDate['status'] = Date::INACTIVE;

		$h = new DateUi()->getMenu($this->eStructure, $eShopPage, $eDate, 0, FALSE);
		$this->assertTrue(str_contains($h, 'data-ajax="/shop/date:doUpdateStatus" post-id="'.$eDate['id'].'" post-status="'.Date::ACTIVE.'"'), 'le menu d\'une livraison hors ligne ne la remet pas en ligne');

	}

	// ---- Les lignes

	public function testRowMarks(): void {

		$hasVat = $this->eStructure->conf()['hasVat'];

		$eShop = $this->createShop();
		$this->createDate($eShop, 1);

		$eDateOpen = $this->createDate($eShop, 3);
		$eDateSoon = $this->createDate($eShop, 10);
		$eDateEnded = $this->createDate($eShop, 12);
		$this->updateOrder($eDateEnded, -3, -1);
		$eDateClosed = $this->createDate($eShop, 14, Date::CLOSED);
		$eDateOffline = $this->createDate($eShop, 16, Date::INACTIVE);
		$eDateNoEnd = $this->createDate($eShop, 18);
		$this->updateOrder($eDateNoEnd, -2, 0);
		$eDateNoEnd['orderEndAt'] = NULL;
		Date::model()->update($eDateNoEnd, $eDateNoEnd->extracts(['orderEndAt']));
		$eDatePast = $this->createDate($eShop, -3);
		$this->createSale($eShop, $eDateOpen);

		$eShopPage = $this->runShopPage($eShop, ['month' => substr($eDatePast['deliveryDate'], 0, 7)]);
		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		$textual = fn(string $datetime) => \util\DateUi::textual(substr($datetime, 0, 10), \util\DateUi::DAY_MONTH);
		$marks = [];

		foreach([
			// La fenêtre a quitté le sous-titre : chaque marque dit la date qui la borne
			'ouverte' => [$eDateOpen, $eDateOpen['orderEndAt']],
			'pas encore ouverte' => [$eDateSoon, $eDateSoon['orderStartAt']],
			// Une fenêtre arrivée à terme dit quand la fermeture a eu lieu, un créneau clos par un geste
			// ne le dit pas : shopDate n'enregistre aucune date de changement d'état
			'aux commandes fermées' => [$eDateEnded, $eDateEnded['orderEndAt']],
			'close' => [$eDateClosed, NULL],
			'hors ligne' => [$eDateOffline, NULL],
			// Une vente ouverte que rien ne borne n'a pas de date à dire
			'sans fin de commandes' => [$eDateNoEnd, NULL],
			'passée' => [$eDatePast, NULL]
		] as $case => [$eDate, $bound]) {

			$row = $this->getRow($h, $eDate);
			$name = \util\DateUi::getDayName((int)date('N', strtotime($eDate['deliveryDate']))).' '.\util\DateUi::textual($eDate['deliveryDate'], \util\DateUi::DAY_MONTH);

			$marks[$case] = (preg_match('#<span class="util-deck-row-name">'.preg_quote($name, '#').' (.*?)</span></span>#', $row, $match) === 1) ? $match[1] : '';

			if($bound === NULL) {
				$this->assertTrue($marks[$case] !== '', 'la ligne '.$case.' ne porte pas de marque');
			} else {
				$this->assertTrue(str_contains($marks[$case], $textual($bound)), 'la marque de la ligne '.$case.' ne dit pas la date qui la borne');
			}

		}

		$this->assertEquals(count($marks), count(array_unique($marks)), 'deux états de livraison portent la même marque');

		// La pastille se rend aux deux emplacements, la ligne repliée et le titre de la livraison dépliée
		$hPast = $this->getBlock(new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop, ['date' => $eDatePast['id']])), 'date-row-'.$eDatePast['id']);

		$this->assertEquals(1, preg_match('#<div class="util-deck-title">.*?'.preg_quote($marks['passée'], '#').'#', $hPast), 'le titre de la livraison passée dépliée ne porte pas sa pastille');

		// Une boutique fermée laisse « Livré », qui reste vrai
		$eShop['status'] = Shop::CLOSED;
		ShopLib::update($eShop, ['status']);

		$hClosed = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop, ['month' => substr($eDatePast['deliveryDate'], 0, 7)]));

		$this->assertTrue(str_contains($this->getRow($hClosed, $eDatePast), $marks['passée']), 'la livraison passée perd sa pastille sur une boutique fermée');

		$eShop['status'] = Shop::OPEN;
		ShopLib::update($eShop, ['status']);

		$eDateOpenPage = $eShopPage['cDateNext'][$eDateOpen['id']];

		$this->assertEquals([1, $hasVat ? 12.0 : 10.0], [$eDateOpenPage['sales']['countValid'], $eDateOpenPage->getAmountValid($hasVat)], 'une livraison vendue ne compte pas ses ventes et son montant');
		$this->assertFalse(str_contains($this->getRow($h, $eDateOpen), '<span></span>'), 'une ligne vendue ne dit pas ses ventes');
		$this->assertTrue(str_contains($this->getRow($h, $eDateSoon), '<span></span>'), 'une ligne sans vente dit « 0 vente »');

	}

	// ---- La sélection

	public function testSelectHeader(): void {

		$eShop = $this->createShop();
		$eDatePresent = $this->createDate($eShop, 3);
		$eDateNext = $this->createDate($eShop, 10);
		$adminUrl = ShopUi::adminUrl($this->eStructure, $eShop);

		$eShopPage = $this->runShopPage($eShop);

		$this->assertTrue($eShopPage['datesSelectable']);
		$this->assertFalse($eShopPage['datesSelect']);

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		$this->assertTrue(str_contains($h, 'href="'.$adminUrl.'?date='.$eDatePresent['id'].'&select=1"'), '« Sélectionner » ne garde pas la dépliée');

		// L'entrée en sélection replie tout, la sortie rend la livraison demandée
		$eShopPage = $this->runShopPage($eShop, ['date' => $eDateNext['id'], 'select' => 1]);

		$this->assertTrue($eShopPage['datesSelect']);
		$this->assertTrue($eShopPage['eDateUnfolded']->empty(), 'la sélection garde une livraison dépliée');

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		$this->assertTrue(str_contains($h, 'href="'.$adminUrl.'?date='.$eDateNext['id'].'"'), '« Terminé » ne rend pas la livraison demandée');
		$this->assertFalse(str_contains($h, '/shop/date:program?') or str_contains($h, 'select=1'), 'la sélection garde les gestes de la liste');
		$this->assertFalse(preg_match('#util-deck-top[^"]* util-deck-open#', $h) === 1 or str_contains($h, 'util-deck-tabs'), 'la sélection déplie une livraison ou garde ses onglets');

		$this->assertTrue(str_contains(new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShop, ['select' => 1])), 'href="'.$adminUrl.'"'), '« Terminé » sans ?date garde une livraison');

		// Rien à sélectionner : ni bouton, ni mode
		foreach([
			'une ligne En continu seule' => [NULL, Date::ACTIVE],
			'une livraison close' => [3, Date::CLOSED],
			'une livraison hors ligne' => [3, Date::INACTIVE]
		] as $case => [$days, $status]) {

			$eShopCase = $this->createShop();
			$this->createDate($eShopCase, $days, $status);

			$eShopPage = $this->runShopPage($eShopCase, ['select' => 1]);

			$this->assertFalse($eShopPage['datesSelectable'], $case.' propose la sélection');
			$this->assertFalse($eShopPage['datesSelect'], $case.' passe en sélection');
			$this->assertFalse(str_contains(new ShopManageUi()->getDates($this->eStructure, $eShopPage), 'select=1'), $case.' rend le bouton');

		}

	}

	public function testSelectDecks(): void {

		$eShop = $this->createShop();
		$eDateContinuous = $this->createDate($eShop, NULL);
		$eDateFree = $this->createDate($eShop, 3);
		$eDateClosed = $this->createDate($eShop, 5, Date::CLOSED);
		$eDateSold = $this->createDate($eShop, 7);
		$this->createSale($eShop, $eDateSold);
		$eDateDraft = $this->createDate($eShop, 9);
		$this->createSale($eShop, $eDateDraft, \selling\Sale::DRAFT);
		$eDateShared = $this->createDate($eShop, 11);
		$eSaleShared = $this->createSale($eShop, $eDateShared);
		\selling\Sale::model()->update($eSaleShared, ['profile' => \selling\Sale::SHARED]);
		$eDatePast = $this->createDate($eShop, $this->daysTo(date('Y-m-02', strtotime('first day of -2 month'))));
		$eDatePastClosed = $this->createDate($eShop, $this->daysTo(date('Y-m-02', strtotime('first day of -4 month'))), Date::CLOSED);

		$eShopOther = $this->createShop();
		$eDateOther = $this->createDate($eShopOther, 3);

		$eShopPage = $this->runShopPage($eShop, ['select' => 1]);

		$this->assertTrue($eShopPage['ccDatePast']->empty(), 'la sélection charge les lignes des mois passés');

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);

		foreach([$eDatePast, $eDatePastClosed] as $eDate) {
			$this->assertFalse(str_contains($h, 'id="dates-'.substr($eDate['deliveryDate'], 0, 7).'"') or str_contains($h, 'value="'.$eDate['id'].'"'), 'la sélection rend un mois passé');
		}

		$this->assertTrue(str_contains($h, '<div id="shop-dates-decks" data-batch="#batch-date">'), 'les cases ne sont pas rattachées à la barre');
		$this->assertFalse(str_contains($h, 'value="'.$eDateOther['id'].'"'), 'la livraison d\'une autre boutique entre dans la sélection');
		$this->assertFalse(str_contains($h, 'href="'.ShopUi::adminDateUrl($this->eStructure, $eDateSold)), 'une ligne reste un lien en sélection');

		foreach([
			'du moment' => [$eDateFree, 'accept-order accept-catalogs accept-delete'],
			'vendue' => [$eDateSold, 'accept-order accept-catalogs'],
			'au seul brouillon' => [$eDateDraft, 'accept-order accept-catalogs'],
			'à la seule vente partagée' => [$eDateShared, 'accept-order accept-catalogs']
		] as $case => [$eDate, $batch]) {
			$this->assertEquals(1, preg_match('#<input oninput="DateManage\.changeSelection\(\)" data-batch="'.$batch.'" id="field-[a-z0-9]+" name="batch\[\]" type="checkbox" value="'.$eDate['id'].'"/>#', $h), 'la case de la livraison '.$case.' ne dit pas ce que les routes accepteront : '.$batch);
		}

		// La livraison du moment porte sa case dans la tête, que la sélection lit
		$this->assertEquals(1, preg_match('#class="util-deck-aside">.*?name="batch\[\]"#s', $this->getHead($this->getBlock($h, 'date-'.$eDateFree['id']))), 'la case de la livraison du moment n\'est pas dans sa tête');

		// Sans action acceptée, pas de case : la ligne close, la ligne En continu
		$this->assertFalse(str_contains($h, 'value="'.$eDateClosed['id'].'"') or str_contains($h, 'value="'.$eDateContinuous['id'].'"'), 'la livraison close ou la ligne En continu porte une case');
		$this->assertFalse(str_contains($this->getBlock($h, 'date-'.$eDateContinuous['id']), 'util-deck-aside'), 'la ligne En continu garde ses gestes en sélection');

		// Le groupe à venir qui a une case s'ouvre et porte la case de groupe
		$block = $this->getBlock($h, 'dates-next');
		$head = $this->getHead($block);

		$this->assertTrue(str_contains($head, 'util-deck-open'), 'le groupe à venir qui a des cases ne s\'ouvre pas');
		$this->assertTrue(str_contains($head, 'class="batch-all batch-all-group" onclick="DateManage.toggleGroupSelection(this)"'), 'le groupe à venir ne porte pas sa case de groupe');
		$this->assertTrue(str_contains($block, 'util-deck-fold'), 'le groupe à venir ne rend pas ses lignes en sélection');

		// La barre
		$bar = substr($h, (int)strpos($h, '<div id="batch-date"'));

		$this->assertTrue(str_contains($bar, '<div id="batch-date" class="batch-group-wrapper hide">'), 'la barre manque ou s\'affiche avant toute sélection');
		$this->assertTrue(str_contains($bar, 'onclick="DateManage.hideSelection()"'), 'l\'annulation de la barre ne remet pas les cases à jour');
		$this->assertTrue(str_contains($bar, 'data-ajax="/shop/date:updateOrderCollection"') and str_contains($bar, 'data-ajax="/shop/date:updateCatalogsCollection"') and str_contains($bar, 'data-ajax="/shop/date:doDeleteCollection"'), 'la barre perd un geste groupé');

		// Une collective n'accepte pas les catalogues groupés
		$eShopShared = $this->createShop(TRUE);
		$eDate = $this->createDate($eShopShared, 3);

		$h = new ShopManageUi()->getDates($this->eStructure, $this->runShopPage($eShopShared, ['select' => 1]));

		$this->assertEquals(1, preg_match('#data-batch="accept-order accept-delete" id="field-[a-z0-9]+" name="batch\[\]" type="checkbox" value="'.$eDate['id'].'"#', $h), 'une livraison de collective accepte les catalogues groupés');
		$this->assertFalse(str_contains($h, 'date:updateCatalogsCollection'), 'la barre d\'une collective propose les catalogues');

	}

	// ---- Les onglets d'une livraison

	public function testTabsAndPanels(): void {

		$hasVat = $this->eStructure->conf()['hasVat'];

		$eShop = $this->createShop();
		$eDateProducts = $this->createDate($eShop, 10);
		$eDateOrders = $this->createDate($eShop, 3);
		$eDateDelivery = $this->createDate($eShop, 5);
		$this->updateOrder($eDateDelivery, -3, -1);
		$this->createSale($eShop, $eDateDelivery);
		$eDateSummary = $this->createDate($eShop, -3, Date::CLOSED);
		$this->createSale($eShop, $eDateSummary, \selling\Sale::DELIVERED);
		$eDateEmpty = $this->createDate($eShop, -5, Date::CLOSED);

		// L'onglet par défaut suit l'étape, et le Bilan ne s'ouvre qu'une fois livré avec des ventes
		foreach([
			'produits' => [$eDateProducts, Date::PANEL_PRODUCTS, FALSE],
			'commandes' => [$eDateOrders, Date::PANEL_SALES, FALSE],
			'livraison' => [$eDateDelivery, Date::PANEL_SALES, FALSE],
			'bilan' => [$eDateSummary, Date::PANEL_SUMMARY, TRUE],
			'bilan sans vente' => [$eDateEmpty, Date::PANEL_SALES, FALSE]
		] as $case => [$eDate, $selected, $summary]) {

			$h = $this->getUnfolded($this->runShopPage($eShop, ['date' => $eDate['id']]), $eDate);
			$panels = $summary ? [Date::PANEL_PRODUCTS, Date::PANEL_SALES, Date::PANEL_POINTS, Date::PANEL_SUMMARY] : [Date::PANEL_PRODUCTS, Date::PANEL_SALES, Date::PANEL_POINTS];

			[$tabs, $tabsSelected, $tabsAvailable] = $this->getTabs($h, $eDate);

			$this->assertEquals([Date::PANEL_PRODUCTS, Date::PANEL_SALES, Date::PANEL_POINTS, Date::PANEL_SUMMARY], $tabs, 'la livraison '.$case.' ne porte pas ses quatre onglets');
			$this->assertEquals($panels, $tabsAvailable, 'la livraison '.$case.' n\'ouvre pas les bons onglets');
			$this->assertEquals([$selected], $tabsSelected, 'la livraison '.$case.' ne s\'ouvre pas sur « '.$selected.' »');

			preg_match_all('#<div id="date-'.$eDate['id'].'-([a-z]+)" data-panel="\1" class="util-deck-fold( is-selected)?">#', $h, $folds);

			$this->assertEquals($panels, $folds[1], 'la livraison '.$case.' ne rend pas un pli par onglet ouvert');
			$this->assertEquals([$selected], array_values(array_intersect_key($folds[1], array_filter($folds[2]))), 'le pli choisi de la livraison '.$case.' n\'est pas celui de son onglet');
			// Le bloc d'une livraison sans produit porte aussi un bouton vers l'onglet Produits : seuls les onglets se comptent
			$this->assertEquals(count($panels), preg_match_all('#<a id="date-'.$eDate['id'].'-tab-[a-z]+" onclick="DateManage\.selectPanel\(this\)"#', $h), 'un onglet ouvert de la livraison '.$case.' ne change pas de pli sur place');

		}

		// L'onglet inaccessible reste à sa place, sans rien dire
		$eShopPage = $this->runShopPage($eShop, ['date' => $eDateProducts['id']]);
		$h = $this->getUnfolded($eShopPage, $eDateProducts);

		$this->assertTrue(str_contains($h, '<span id="date-'.$eDateProducts['id'].'-tab-summary" class="util-deck-tab"></span>'), 'le Bilan d\'une livraison à venir n\'est pas un onglet fermé sans texte');
		$this->assertEquals(0, $eShopPage['eDateUnfolded']['sales']['countValid'], 'l\'onglet des commandes compte des ventes que la livraison n\'a pas');
		$this->assertEquals(1, preg_match('#id="date-'.$eDateProducts['id'].'-tab-points"(?:(?!</a>).)*<small>#s', $h), 'l\'onglet Modes de livraison d\'une boutique sans choix du mode ne le dit pas');
		$this->assertEquals(1, preg_match('#id="date-'.$eDateProducts['id'].'-points" .*?<a data-ajax="/shop/:doUpdatePoint" post-id="'.$eShop['id'].'" post-has-point="1"#s', $h), 'le pli Modes de livraison d\'une boutique sans choix du mode ne propose pas de le réactiver');

		$h = $this->getUnfolded($this->runShopPage($eShop, ['date' => $eDateSummary['id']]), $eDateSummary);
		$this->assertEquals(0, preg_match('#id="date-'.$eDateSummary['id'].'-tab-summary"(?:(?!</a>).)*<small>#s', $h), 'l\'onglet Bilan porte encore un détail sous son nom');

		$h = $this->getUnfolded($this->runShopPage($eShop, ['date' => $eDateEmpty['id']]), $eDateEmpty);

		$this->assertTrue(str_contains($h, '<span id="date-'.$eDateEmpty['id'].'-tab-summary" class="util-deck-tab"></span>'), 'le Bilan d\'une livraison passée sans vente n\'est pas un onglet fermé sans texte');

		// ?panel choisit l'onglet s'il est ouvert, et sinon rend celui de l'étape
		foreach([
			'ouvert' => [Date::PANEL_POINTS, Date::PANEL_POINTS],
			'fermé' => [Date::PANEL_SUMMARY, Date::PANEL_PRODUCTS],
			'd\'une boutique collective' => [Date::PANEL_STRUCTURES, Date::PANEL_PRODUCTS],
			'inconnu' => ['abc', Date::PANEL_PRODUCTS]
		] as $case => [$requested, $selected]) {

			$eShopPage = $this->runShopPage($eShop, ['date' => $eDateProducts['id'], 'panel' => $requested]);

			$this->assertEquals($selected, $eShopPage['eDateUnfolded']['panel'], '?panel '.$case.' n\'ouvre pas « '.$selected.' »');
			$this->assertEquals([$selected], $this->getTabs($this->getUnfolded($eShopPage, $eDateProducts), $eDateProducts)[1], 'l\'onglet choisi par ?panel '.$case.' n\'est pas marqué');

		}

		// Sans catalogue, les produits s'intitulent Produits, sauf s'il n'y en a aucun : le bloc vide le dit seul
		$eShopPage = $this->runShopPage($eShop, ['date' => $eDateProducts['id'], 'panel' => Date::PANEL_PRODUCTS]);
		$this->assertFalse(str_contains($this->getUnfolded($eShopPage, $eDateProducts), '<h3>Produits</h3>'), 'une livraison sans produit porte le titre Produits');

		$eOffer = new \catalog\Offer([
			'structure' => $this->eStructure,
			'type' => \catalog\Offer::PRIVATE,
			'shop' => $eShop,
			'date' => $eDateProducts,
			'catalog' => new \catalog\Catalog(),
			'product' => $this->createProduct(),
			'price' => 1.0,
			'priceInitial' => NULL
		]);

		\catalog\OfferLib::create($eOffer);

		$eShopPage = $this->runShopPage($eShop, ['date' => $eDateProducts['id'], 'panel' => Date::PANEL_PRODUCTS]);
		$this->assertTrue(str_contains($this->getUnfolded($eShopPage, $eDateProducts), '<h3>Produits</h3>'), 'les produits d\'une livraison sans catalogue n\'ont pas de titre');

		\catalog\OfferLib::delete($eOffer);

		// Une livraison repliée ne garde que sa tête : ni barre, ni pli
		$eShopPage = $this->runShopPage($eShop, ['date' => $eDateProducts['id']]);
		$hDates = new ShopManageUi()->getDates($this->eStructure, $eShopPage);
		$eDatePresent = $eShopPage['eDatePresent'];
		$folded = $this->getBlock($hDates, 'date-'.$eDatePresent['id']);

		$this->assertTrue($eDatePresent->is($eDateOrders) and str_contains($folded, 'util-deck-open') === FALSE, 'la livraison du moment n\'est pas repliée : le cas ne se monte pas');
		$this->assertFalse(str_contains($folded, 'util-deck-tabs') or str_contains($folded, 'util-deck-fold'), 'une livraison repliée garde sa barre d\'onglets ou un pli');

		// Le repli se trouve sur toute la tête dépliée, et son chevron porte le cadre des autres gestes
		$unfolded = $this->getUnfolded($eShopPage, $eDateProducts);

		$this->assertTrue(str_contains($unfolded, 'date-fold-head'), 'la tête d\'une livraison dépliée ne se replie pas en entier');
		$this->assertEquals(1, preg_match('#<a class="util-deck-chevron" [^>]+>#', $unfolded), 'le chevron d\'une livraison dépliée n\'a pas le style des autres');
		$this->assertFalse(str_contains($folded, 'date-fold-head'), 'la tête d\'une livraison repliée se replie');

		// Une ancre est le seul déplacement de défilement que la navigation ajax fasse d'elle-même : l'écran n'en porte aucune
		preg_match_all('#<a[^>]+href="[^"]*\#([^"]*)"#', $hDates, $anchors);

		$this->assertEquals([], $anchors[1], 'un lien de l\'écran des livraisons porte une ancre, qui déplacera le défilement à l\'arrivée : '.implode(', ', $anchors[1]));

		// La ligne En continu garde l'onglet Livraison, et son Bilan attend la fin des commandes
		$eDateContinuous = $this->createDate($eShop, NULL);
		$eShopPage = $this->runShopPage($eShop, ['date' => $eDateContinuous['id']]);
		$h = $this->getUnfolded($eShopPage, $eDateContinuous);
		$tabSales = '#<a id="date-'.$eDateContinuous['id'].'-tab-sales" (?:(?!</a>).)*·#su';

		$this->assertEquals([Date::PANEL_PRODUCTS, Date::PANEL_SALES, Date::PANEL_POINTS], $this->getTabs($h, $eDateContinuous)[2], 'la ligne En continu n\'ouvre pas ses onglets');
		$this->assertEquals([Date::PANEL_SALES], $this->getTabs($h, $eDateContinuous)[1], 'la ligne En continu ne s\'ouvre pas sur ses commandes');
		$this->assertEquals(0, $eShopPage['eDateUnfolded']['sales']['countValid'], 'l\'onglet des commandes En continu compte des ventes qu\'elle n\'a pas');
		$this->assertEquals(0, preg_match($tabSales, $h), 'l\'onglet des commandes En continu porte un montant sans aucune vente');
		$this->assertFalse(str_contains($h, '<h3 class="mb-0">Ventes</h3>'), 'le pli des commandes porte un titre sans aucune commande');

		$this->createSale($eShop, $eDateContinuous);
		$eShopPage = $this->runShopPage($eShop, ['date' => $eDateContinuous['id']]);
		$h = $this->getUnfolded($eShopPage, $eDateContinuous);

		$this->assertTrue(str_contains($h, '<h3 class="mb-0">Ventes</h3>'), 'le pli des commandes n\'a pas de titre');
		$this->assertEquals([1, $hasVat ? 12.0 : 10.0], [$eShopPage['eDateUnfolded']['sales']['countValid'], $eShopPage['eDateUnfolded']->getAmountValid($hasVat)], 'l\'onglet des ventes ne compte pas leur nombre et leur montant');
		$this->assertEquals(1, preg_match($tabSales, $h), 'l\'onglet des ventes ne porte pas leur montant à côté de leur nombre');
		$this->assertFalse(in_array(Date::PANEL_SUMMARY, $this->getTabs($h, $eDateContinuous)[0], TRUE), 'la ligne En continu porte un onglet Bilan');

		// Le choix du mode activé : l'onglet compte les modes actifs de la date, le pli range ceux de la boutique
		$ePointActive = $this->createPoint('Marché');
		$ePointDeleted = $this->createPoint('Ferme');

		$eDateOrders['points'] = [$ePointActive['id'], $ePointDeleted['id']];
		Date::model()->update($eDateOrders, $eDateOrders->extracts(['points']));
		PointLib::delete($ePointDeleted);

		$eShop['hasPoint'] = TRUE;
		ShopLib::update($eShop, ['hasPoint']);

		$eShopPage = $this->runShopPage($eShop, ['date' => $eDateOrders['id'], 'panel' => Date::PANEL_POINTS]);
		$h = $this->getUnfolded($eShopPage, $eDateOrders);

		$this->assertEquals(1, $eShopPage['eDateUnfolded']['nPoint'], 'le mode supprimé compte encore');
		$this->assertFalse(str_contains($h, 'post-has-point="0"'), 'le pli Livraison propose encore de désactiver le choix');
		$this->assertTrue(str_contains($h, 'href="/shop/point:manage?structure='.$this->eStructure['id'].'"'), 'le pli Livraison ne mène pas aux modes de la boutique');

		$points = $this->getBlock($h, 'date-'.$eDateOrders['id'].'-points');

		$this->assertTrue(str_contains($points, $ePointActive['name']), 'le pli ne range pas le mode proposé');
		$this->assertFalse(str_contains($points, $ePointDeleted['name']), 'le pli range un mode supprimé');

		// Une boutique collective ajoute l'onglet de ses producteurs
		$eShopShared = $this->createShop(TRUE);
		$eDateShared = $this->createDate($eShopShared, 3);
		$h = $this->getUnfolded($this->runShopPage($eShopShared, ['date' => $eDateShared['id'], 'panel' => Date::PANEL_STRUCTURES]), $eDateShared);

		$this->assertEquals([Date::PANEL_PRODUCTS, Date::PANEL_STRUCTURES, Date::PANEL_SALES, Date::PANEL_POINTS, Date::PANEL_SUMMARY], $this->getTabs($h, $eDateShared)[0], 'la collective ne porte pas l\'onglet Producteurs en deuxième');
		$this->assertEquals([Date::PANEL_STRUCTURES], $this->getTabs($h, $eDateShared)[1], '?panel n\'ouvre pas les producteurs d\'une collective');

		// La tête d'une livraison laisse ses ventes et son montant à ses onglets
		$h = $this->getUnfolded($this->runShopPage($eShop, ['date' => $eDateProducts['id']]), $eDateProducts);

		$this->assertFalse(str_contains($this->getHead($h), 'util-deck-figures'), 'la tête dépliée répète les ventes et le montant de ses onglets');

		$hProducts = $this->getBlock($h, 'date-'.$eDateProducts['id'].'-products');

		$this->assertEquals(1, substr_count($hProducts, 'href="/catalog/offer:createCollection?date='.$eDateProducts['id'].'"'), 'le panneau des produits vide ne porte pas son geste, ou le propose deux fois');
		// Le lien de la vente a quitté la roue : la boutique en donne déjà un, juste au-dessus de la liste
		$hHead = $this->getHead($h);
		$this->assertTrue(str_contains($hHead, 'data-dropdown='), 'la tête d\'une livraison n\'a plus sa roue');
		$this->assertFalse(str_contains($hHead, 'data-copy-selector'), 'la roue propose encore de copier un lien');
		$this->assertFalse(str_contains($hHead, '<span id="date-'.$eDateProducts['id'].'-url"'), 'la tête porte encore une adresse que personne ne copie');

		// La tête porte une pastille dans les deux états (« Ouverte » ou « Fermée ») : c'est le libellé qui les sépare.
		$closed = '>'.s("Fermée").'</span>';

		$data = $this->runPage('ferme/'.$this->eStructure['id'].'/boutique/'.$eShop['id'], [], new \user\User());
		$this->assertFalse(str_contains(HeaderUi::getShop($this->eStructure, $data->eShop, $data->ccShop), $closed), 'une boutique ouverte porte la marque Fermée');

		// Une boutique fermée le dit dans son titre et sur ses livraisons, et garde leurs onglets (retour 6 A du 15/09)
		$eShop['status'] = Shop::CLOSED;
		ShopLib::update($eShop, ['status']);

		$data = $this->runPage('ferme/'.$this->eStructure['id'].'/boutique/'.$eShop['id'], [], new \user\User());
		$h = new ShopManageUi()->getDates($this->eStructure, $data->eShop);

		$this->assertTrue(str_contains(HeaderUi::getShop($this->eStructure, $data->eShop, $data->ccShop), $closed), 'le titre d\'une boutique fermée ne porte pas la marque Fermée');
		$this->assertTrue(str_contains($h, 'util-deck-band-state'), 'une livraison de boutique fermée ne le dit pas');
		$this->assertTrue(str_contains($h, 'util-deck-tabs'), 'une livraison de boutique fermée perd ses onglets');

	}

	/**
	 * `ShopLib::share()` ne réécrit que les livraisons à venir : une livraison passée sans catalogue le reste
	 * dans la boutique devenue collective. Vu en production le 03/10 sur la boutique 1861, dont l'onglet
	 * Producteurs levait sur `in_array()` en lisant ses catalogues.
	 */
	public function testSharedShopKeepsPastDirectDate(): void {

		$eShop = $this->createShop();
		$eDatePast = $this->createDate($eShop, -10);
		$eDateNext = $this->createDate($eShop, 5);

		$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();

		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), [
			'name' => 'Catalogue de la bascule '.uniqid(),
			'type' => \catalog\Catalog::PRIVATE,
			'availability' => \catalog\Catalog::CUSTOM
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\catalog\CatalogLib::create($eCatalog);

		// Décor écrit sans `build()` : une livraison sans catalogue, que `DateLib::create()` ne pose
		// qu'avec ses offres (`source` date-direct), et une livraison à venir sur ce catalogue, dont la
		// bascule fait la participation de la propriétaire. Ce test n'éprouve que leurs catalogues.
		$eDatePast['catalogs'] = NULL;
		Date::model()->select(['catalogs'])->update($eDatePast);

		$eDateNext['catalogs'] = [$eCatalog['id']];
		Date::model()->select(['catalogs'])->update($eDateNext);

		ShopLib::share($eShop);

		$this->assertEquals(NULL, Date::model()->select(['catalogs'])->whereId($eDatePast['id'])->get()['catalogs'], 'la bascule a réécrit une livraison passée');

		$eShopPage = $this->runShopPage(ShopLib::getById($eShop['id']), ['date' => $eDatePast['id'], 'panel' => Date::PANEL_STRUCTURES]);
		$h = $this->getUnfolded($eShopPage, $eDatePast);

		$this->assertFalse(in_array(Date::PANEL_STRUCTURES, $eShopPage['eDateUnfolded']['panels'], TRUE), 'une livraison sans catalogue ouvre l\'onglet Producteurs');
		$this->assertTrue($eShopPage['eDateUnfolded']['panel'] !== Date::PANEL_STRUCTURES, '?panel ouvre les producteurs d\'une livraison sans catalogue');
		$this->assertTrue(str_contains($h, '<span id="date-'.$eDatePast['id'].'-tab-structures" class="util-deck-tab"></span>'), 'l\'onglet Producteurs ne reste pas à sa place, fermé');

	}

	// ---- Outils

	/** Le bloc de la livraison dépliée : son créneau dans un groupe, ou son deck. */
	// ---- Le Bilan d'une livraison

	public function testSummary(): void {

		$amount = $this->eStructure->conf()['hasVat'] ? 12.0 : 10.0;

		$eShop = $this->createShop();
		$eDateFirst = $this->createDate($eShop, -14, Date::CLOSED);
		$eSaleFirst = $this->createSale($eShop, $eDateFirst, \selling\Sale::DELIVERED);
		$eDateSummary = $this->createDate($eShop, -7, Date::CLOSED);
		$this->createSale($eShop, $eDateSummary, \selling\Sale::DELIVERED);
		$this->createSale($eShop, $eDateSummary, \selling\Sale::DELIVERED);
		$this->createSale($eShop, $eDateSummary, \selling\Sale::CANCELED);
		$this->createDate($eShop, 7);

		// Le client de la première livraison revient : sa première vente précède la seconde
		\selling\Sale::model()->update($eSaleFirst, ['createdAt' => date('Y-m-d H:i:s', strtotime('-15 day'))]);

		$eSaleBack = new \selling\Sale([
			'structure' => $this->eStructure,
			'profile' => \selling\Sale::SALE,
			'customer' => \selling\Sale::model()->select('customer')->whereId($eSaleFirst['id'])->get()['customer'],
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => \selling\Sale::NORMAL,
			'preparationStatus' => \selling\Sale::DELIVERED,
			'deliveredAt' => $eDateSummary['deliveryDate'],
			'shop' => $eShop,
			'shopDate' => $eDateSummary,
			'shopShared' => FALSE,
			'priceIncludingVat' => 12.0,
			'priceExcludingVat' => 10.0
		]);
		\selling\SaleLib::create($eSaleBack);

		$eShopPage = $this->runShopPage($eShop, ['date' => $eDateSummary['id']]);
		$eDate = $eShopPage['eDateUnfolded'];

		$this->assertTrue($eDate['eDatePrevious']->is($eDateFirst), 'la livraison précédente n\'est pas celle d\'avant');
		$this->assertEquals([$eDateFirst['id'], $eDateSummary['id']], $eDate['cDateHistory']->getIds(), 'l\'historique ne s\'arrête pas à la livraison, dans l\'ordre des jours');
		$this->assertEquals(['sales' => 2, 'amount' => 200.0, 'basket' => 0.0], $eDate['variations'], 'les variations depuis la livraison précédente sont fausses');
		$this->assertEquals([3, 1, 2], [$eDate['customers'], $eDate['customersReturning'], $eDate['customersNew']], 'les clients déjà venus sont mal comptés');

		$h = $this->getUnfolded($eShopPage, $eDateSummary);

		$this->assertEquals(1, preg_match('#<a href="[^"]+\?date='.$eDateSummary['id'].'&amp;panel=sales" #', $h), 'la tuile des ventes n\'ouvre pas les ventes');
		$this->assertTrue(str_contains($h, 'class="util-variation'), 'la tuile des ventes ne dit pas l\'écart');
		$this->assertEquals(1, preg_match('#UtilChart\.createBarLine\(this, &quot;.*?&quot;, '.preg_quote(json_encode([$amount, 3 * $amount])).', &quot;.*?&quot;, \[1,3\]#', $h), 'l\'historique ne trace pas les deux livraisons');
		$this->assertFalse(str_contains($h, 'analyze-chart-table'), 'une livraison sans article affiche un tableau des produits');


		// La première livraison n'a rien à quoi se comparer
		$eShopPage = $this->runShopPage($eShop, ['date' => $eDateFirst['id']]);
		$h = $this->getUnfolded($eShopPage, $eDateFirst);

		$this->assertEquals(NULL, $eShopPage['eDateUnfolded']['variations'], 'la première livraison se compare à une autre');
		$this->assertFalse(str_contains($h, 'class="util-variation'), 'la première livraison affiche un écart');
		$this->assertFalse(str_contains($h, 'createBarLine'), 'la première livraison trace un historique d\'un seul point');

	}

	private function getUnfolded(Shop $eShopPage, Date $eDate): string {

		$h = new ShopManageUi()->getDates($this->eStructure, $eShopPage);
		$block = $this->getBlock($h, 'date-row-'.$eDate['id']);

		if($block === '') {
			$block = $this->getBlock($h, 'date-'.$eDate['id']);
		}

		$this->assertTrue(str_contains($block, 'data-unfolded="'.$eDate['id'].'"'), 'la livraison #'.$eDate['id'].' n\'est pas dépliée');

		return $block;

	}

	/** Les onglets d'une livraison : tous, ceux qui sont marqués, ceux qui s'ouvrent. */
	private function getTabs(string $h, Date $eDate): array {

		preg_match_all('#<(a|span) id="date-'.$eDate['id'].'-tab-([a-z]+)"[^>]*class="util-deck-tab( is-selected)?">#', $h, $tabs);

		return [
			$tabs[2],
			array_values(array_intersect_key($tabs[2], array_filter($tabs[3]))),
			array_values(array_intersect_key($tabs[2], array_filter($tabs[1], fn(string $tag) => $tag === 'a')))
		];

	}

	/** Un point de retrait neuf de la structure de référence, écrit par le Lib. */
	private function createPoint(string $name): Point {

		$ePoint = new Point([
			'name' => $name.' '.uniqid(),
			'structure' => $this->eStructure,
			'type' => Point::PLACE,
			'place' => $name
		]);

		PointLib::create($ePoint);

		return $ePoint;

	}

	/** Le nombre de jours d'aujourd'hui à une date, négatif dans le passé. */
	private function daysTo(string $date): int {
		return (int)round((strtotime($date) - strtotime(\Clock::date())) / 86400);
	}

	/** Ce que porte un lien qui ouvre une livraison : son adresse pour un nouvel onglet, la réponse ciblée pour un clic. */
	private function getOpener(Date $eDate): string {
		return $this->getTargeted(ShopUi::adminDateUrl($this->eStructure, $eDate));
	}

	private function getTargeted(string $url): string {
		return 'href="'.$url.'" data-ajax="'.$url.'" data-ajax-method="get" data-ajax-class="DateManage.Open"';
	}

	/** La ligne d'une livraison dans son groupe, jusqu'à sa fermeture. */
	private function getRow(string $h, Date $eDate): string {

		$start = strpos($h, '<a id="date-row-'.$eDate['id'].'" '.$this->getOpener($eDate).' class="util-deck-row">');

		if($start === FALSE) {
			$this->assertFail('la ligne de la livraison #'.$eDate['id'].' est introuvable');
			return '';
		}

		return substr($h, $start, strpos($h, '</a>', $start) + 4 - $start);

	}

}
?>
