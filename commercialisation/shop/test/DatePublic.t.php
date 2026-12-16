<?php
namespace shop;

/**
 * Les dates sur la boutique publique (lot 8 du chantier commercialisation, planche direction B).
 *
 * Contrat :
 *
 * 1. `DateLib::getMostRelevantByShop()` rend toutes les dates datées actives à venir dans l'ordre des
 *    dates, sans coupe, puis la ligne En continu ; le mode `one` (cartes de la liste des boutiques,
 *    widget) rend toujours la première datée ouverte, sinon la première ;
 * 2. la date choisie d'office est la première ouverte, une date demandée par son adresse l'emporte si
 *    elle est dans la collection, et rien d'ouvert rend la première ;
 * 3. `DateLib::findVisible()` rend les tuiles : les datées ouvertes, la prochaine à ouvrir (ouverture
 *    la plus proche) sous `NEXT`, toutes celles à ouvrir sous `ALL`, aucune sous `HIDE`, la date
 *    choisie toujours, et la ligne En continu si elle est ouverte ou va l'être ;
 * 4. la bande paraît dès deux tuiles ou une datée cachée, et le calendrier porte toutes les datées ;
 * 5. `datesNotOpen` se règle par `build()` depuis le formulaire de la boutique et par l'API.
 *
 * Le décor est monté dans la transaction de chaque méthode, sur des boutiques neuves de la structure de
 * référence, avec des fenêtres de commande relatives à l'heure du lancement. La page publique est
 * exécutée par sa vraie route pour lire ce qu'elle prépare.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=shop file=DatePublic
 */
class DatePublicTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	private function createShop(string $datesNotOpen = Shop::NEXT): Shop {

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique publique '.uniqid(),
			'fqn' => 'test-publique-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => Shop::PRIVATE,
			'shared' => FALSE,
			'hasPoint' => FALSE
		]);

		ShopLib::create($eShop);

		if($datesNotOpen !== Shop::NEXT) {
			$eShop['datesNotOpen'] = $datesNotOpen;
			ShopLib::update($eShop, ['datesNotOpen']);
		}

		return ShopLib::getById($eShop['id']);

	}

	/**
	 * `$days` NULL pose une ligne En continu, sinon une date livrée dans `$days` jours. La fenêtre de
	 * commande s'exprime en heures par rapport au lancement : `$startHours` et `$endHours`, NULL pour
	 * une borne ouverte.
	 */
	private function createDate(Shop $eShop, ?int $days, ?int $startHours, ?int $endHours, string $status = Date::ACTIVE): Date {

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => $status,
			'orderStartAt' => ($startHours === NULL) ? NULL : date('Y-m-d H:i:s', strtotime($startHours.' hour')),
			'orderEndAt' => ($endHours === NULL) ? NULL : date('Y-m-d H:i:s', strtotime($endHours.' hour')),
			'deliveryDate' => ($days === NULL) ? NULL : date('Y-m-d', strtotime($days.' day')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		DateLib::create($eDate);

		return $eDate;

	}

	private function createOpen(Shop $eShop, int $days): Date {
		return $this->createDate($eShop, $days, -24, ($days - 1) * 24);
	}

	private function createClosed(Shop $eShop, int $days): Date {
		return $this->createDate($eShop, $days, -72, -1);
	}

	private function createSoon(Shop $eShop, int $days, int $startHours): Date {
		return $this->createDate($eShop, $days, $startHours, ($days - 1) * 24);
	}

	/** Exécute la vraie route de la boutique publique et rend ce que la page prépare. */
	private function runPublicPage(Shop $eShop, Date $eDate = new Date()): \stdClass {

		$result = $this->runRoute('shop/public/'.$eShop['fqn'].($eDate->empty() ? '' : '/'.$eDate['id']), $eShop, $eDate, $this->getAdmin());

		if($result instanceof \Action) {
			$this->assertFail('la page publique a rendu '.get_class($result));
			return new \stdClass();
		}

		return $result;

	}

	/** La liste de « Toutes les dates », demandée en ajax à l'ouverture de la feuille. */
	private function runDatesRoute(Shop $eShop, Date $eDate, \user\User $eUser, array $get = []): \stdClass|\Action {
		return $this->runRoute('shop/public/'.$eShop['fqn'].':dates', $eShop, $eDate, $eUser, $get);
	}

	private function runRoute(string $path, Shop $eShop, Date $eDate, \user\User $eUser, array $get = []): \stdClass|\Action {

		\user\ConnectionLib::setOnline($eUser);

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'GET');

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$getBefore = $_GET;
		$_GET = ['fqn' => $eShop['fqn']] + ($eDate->empty() ? [] : ['date' => (string)$eDate['id']]) + $get;
		$data = new \stdClass();

		try {
			\Page::execute(\Route::getCompatiblePages($path), $data);
			$this->assertFail($path.' n\'a levé aucune action');
		} catch(\ViewAction) {
			return $data;
		} catch(\Action $action) {
			return $action;
		} finally {
			$_GET = $getBefore;
			$method->setValue(NULL, $methodBefore);
		}

		return $data;

	}

	private function renderPeriods(\stdClass $data): string {
		return new DateUi()->getDeliveryPeriods($data->eShop, $data->cDateVisible, $data->cDateDelivery, $data->eDateSelected, $data->nDateHidden);
	}

	private function hasPeriods(\stdClass $data): bool {
		return ($data->cDateVisible->count() > 1 or $data->nDateHidden > 0);
	}

	public function testAllDatesInDateOrderThenContinuous(): void {

		$eShop = $this->createShop();

		$eDateContinuous = $this->createDate($eShop, NULL, NULL, NULL);
		$ids = [];

		// Une fermée avant les ouvertes : l'ancien tri faisait passer toutes les ouvertes devant
		$ids[] = $this->createClosed($eShop, 1)['id'];

		for($days = 2; $days <= 10; $days++) {
			$ids[] = $this->createOpen($eShop, $days)['id'];
		}

		$cDate = DateLib::getMostRelevantByShop($eShop);

		$this->assertEquals(array_merge($ids, [$eDateContinuous['id']]), $cDate->getIds(), 'dix datées dans l\'ordre des dates, sans coupe à 8, puis la ligne En continu');

	}

	public function testOneKeepsTheFirstOpenDate(): void {

		$eShop = $this->createShop();

		$this->createClosed($eShop, 1);
		$eDateOpen = $this->createOpen($eShop, 4);
		$this->createDate($eShop, NULL, NULL, NULL);

		$this->assertEquals($eDateOpen['id'], DateLib::getMostRelevantByShop($eShop, one: TRUE)['id'], 'la datée ouverte, pas la fermée livrée plus tôt');

		$eShopClosed = $this->createShop();

		$eDateClosedOnly = $this->createClosed($eShopClosed, 1);
		$this->createDate($eShopClosed, NULL, NULL, NULL);

		$this->assertEquals($eDateClosedOnly['id'], DateLib::getMostRelevantByShop($eShopClosed, one: TRUE)['id'], 'sans datée ouverte, la datée passe devant la ligne En continu ouverte, comme avant le lot');

	}

	public function testSelectedDate(): void {

		$eShop = $this->createShop();

		$this->createClosed($eShop, 1);
		$eDateOpen = $this->createOpen($eShop, 3);
		$cDateCreated = new \Collection();

		for($days = 4; $days <= 12; $days++) {
			$cDateCreated[] = $this->createSoon($eShop, $days, $days * 12);
		}

		$eDateLast = $cDateCreated->last();

		$cDate = DateLib::getMostRelevantByShop($eShop);

		$this->assertEquals(11, $cDate->count());
		$this->assertEquals($eDateOpen['id'], DateLib::getSelected($cDate, NULL)['id'], 'd\'office, la première ouverte et non la première livrée');
		$this->assertEquals($eDateOpen['id'], DateLib::getSelected($cDate, 999999999)['id'], 'un identifiant étranger retombe sur la première ouverte');
		$this->assertEquals($eDateLast['id'], DateLib::getSelected($cDate, $eDateLast['id'])['id'], 'la onzième date est atteinte par son adresse');
		$this->assertTrue(DateLib::getSelected(new \Collection(), NULL)->empty());

		$data = $this->runPublicPage($eShop, $eDateLast);

		$this->assertEquals($eDateLast['id'], $data->eDateSelected['id'], 'la page choisit la date de l\'adresse, au-delà de la huitième');
		$this->assertTrue($data->cDateVisible->offsetExists($eDateLast['id']), 'la date atteinte par son adresse est une tuile');

		$eShopClosed = $this->createShop();
		$eDateClosedFirst = $this->createClosed($eShopClosed, 1);
		$this->createClosed($eShopClosed, 2);

		$this->assertEquals($eDateClosedFirst['id'], DateLib::getSelected(DateLib::getMostRelevantByShop($eShopClosed), NULL)['id'], 'rien d\'ouvert : la première date');

	}

	public function testVisibleDatesByMode(): void {

		$expected = function(string $mode) {

			$eShop = $this->createShop($mode);

			$eDateClosed = $this->createClosed($eShop, 1);
			$eDateOpen = $this->createOpen($eShop, 3);
			// Livrée avant la suivante, mais ouverte après elle : la prochaine à ouvrir est la suivante
			$eDateSoonLate = $this->createSoon($eShop, 5, 96);
			$eDateSoonNext = $this->createSoon($eShop, 6, 24);
			$eDateSoonFar = $this->createSoon($eShop, 9, 150);
			$eDateContinuous = $this->createDate($eShop, NULL, 12, NULL);

			$data = $this->runPublicPage($eShop);

			$this->assertEquals($eDateOpen['id'], $data->eDateSelected['id']);

			return [
				$data,
				match($mode) {
					Shop::NEXT => [$eDateOpen['id'], $eDateSoonNext['id'], $eDateContinuous['id']],
					Shop::ALL => [$eDateOpen['id'], $eDateSoonLate['id'], $eDateSoonNext['id'], $eDateSoonFar['id'], $eDateContinuous['id']],
					Shop::HIDE => [$eDateOpen['id'], $eDateContinuous['id']]
				},
				match($mode) {
					Shop::NEXT => 3,
					Shop::ALL => 1,
					Shop::HIDE => 4
				},
				$eDateClosed
			];

		};

		foreach([Shop::NEXT, Shop::ALL, Shop::HIDE] as $mode) {

			[$data, $ids, $hidden, $eDateClosed] = $expected($mode);

			$this->assertEquals($ids, $data->cDateVisible->getIds(), $mode.' : tuiles dans l\'ordre des dates, En continu en dernier');
			$this->assertEquals($hidden, $data->nDateHidden, $mode.' : datées cachées');
			$this->assertEquals(5, $data->cDateDelivery->count(), $mode.' : le calendrier porte toutes les datées');
			$this->assertFalse($data->cDateVisible->offsetExists($eDateClosed['id']), $mode.' : la fermée non choisie reste au calendrier');
			$this->assertTrue($this->hasPeriods($data));

		}

		// La ligne En continu fermée n'est pas une tuile, sauf quand c'est elle qu'on regarde
		$eShop = $this->createShop();
		$this->createOpen($eShop, 3);
		$eDateContinuousClosed = $this->createDate($eShop, NULL, -48, -24);

		$cDate = DateLib::getMostRelevantByShop($eShop);

		$this->assertFalse(DateLib::findVisible($eShop, $cDate, DateLib::getSelected($cDate, NULL))->offsetExists($eDateContinuousClosed['id']), 'une ligne En continu fermée n\'est pas une tuile');
		$this->assertTrue(DateLib::findVisible($eShop, $cDate, $cDate[$eDateContinuousClosed['id']])->offsetExists($eDateContinuousClosed['id']), 'sauf si elle est la date choisie');

	}

	public function testClosedBeforeSoonIsSelectedAndShown(): void {

		$eShop = $this->createShop();

		$eDateClosed = $this->createClosed($eShop, 1);
		$eDateSoon = $this->createSoon($eShop, 5, 48);
		$this->createSoon($eShop, 8, 120);

		$data = $this->runPublicPage($eShop);

		$this->assertEquals($eDateClosed['id'], $data->eDateSelected['id'], 'rien d\'ouvert : la fermée, première livrée, est choisie');
		$this->assertEquals([$eDateClosed['id'], $eDateSoon['id']], $data->cDateVisible->getIds(), 'la fermée choisie est une tuile, suivie de la prochaine à ouvrir');
		$this->assertEquals(1, $data->nDateHidden);
		$this->assertTrue($this->hasPeriods($data));

		$h = $this->renderPeriods($data);

		$startSoon = strtotime($eDateSoon['orderStartAt']);
		$this->assertTrue(str_contains($h, lcfirst(\util\DateUi::getDayName(date('N', $startSoon))).' '.(date('j', $startSoon) === '1' ? s("1er") : date('j', $startSoon))), 'la ligne dit le jour d\'ouverture');

		// Le premier du mois s'écrit « 1er », comme le quantième de la tuile au-dessus
		$startFirst = new \DateTimeImmutable('first day of +2 month 10:00');
		$eDateFirst = $this->createDate($eShop, (int)new \DateTimeImmutable('today')->diff($startFirst->modify('+3 day'))->days, (int)round(($startFirst->getTimestamp() - time()) / 3600), (int)round(($startFirst->getTimestamp() - time()) / 3600) + 48);
		$hFirst = $this->renderPeriods($this->runPublicPage($eShop, DateLib::getById($eDateFirst['id'])));

		$this->assertTrue(str_contains($hFirst, lcfirst(\util\DateUi::getDayName((int)$startFirst->format('N'))).' '.s("1er")), 'dès … 1er');

	}

	public function testPastFallbackShowsNoPeriods(): void {

		$eShop = $this->createShop();

		$this->createDate($eShop, -10, -300, -250);
		$eDateLast = $this->createDate($eShop, -3, -120, -96);

		$data = $this->runPublicPage($eShop);

		$this->assertEquals([$eDateLast['id']], $data->cDate->getIds(), 'sans date à venir, la dernière date passée');
		$this->assertEquals($eDateLast['id'], $data->eDateSelected['id']);
		$this->assertEquals([$eDateLast['id']], $data->cDateVisible->getIds());
		$this->assertEquals(0, $data->nDateHidden, 'la dernière passée est une tuile choisie, jamais une date cachée');
		$this->assertFalse($this->hasPeriods($data), 'ni bande ni calendrier');

	}

	public function testPeriodsRendering(): void {

		$eShop = $this->createShop();

		$eDateClosed = $this->createClosed($eShop, 1);
		$eDateOpen = $this->createOpen($eShop, 3);
		$eDateOpenOther = $this->createOpen($eShop, 4);
		$eDateSoon = $this->createSoon($eShop, 6, 24);
		$this->createSoon($eShop, 9, 150);
		$eDateContinuous = $this->createDate($eShop, NULL, NULL, NULL);

		$data = $this->runPublicPage($eShop);
		$h = $this->renderPeriods($data);

		$this->assertEquals([$eDateOpen['id'], $eDateOpenOther['id'], $eDateSoon['id'], $eDateContinuous['id']], $data->cDateVisible->getIds(), 'deux ouvertes dans l\'ordre des dates, la prochaine à ouvrir, En continu');
		$this->assertFalse(str_contains($h, '1970'), 'aucune tuile datée sur une ligne sans date');
		$this->assertEquals(1, preg_match('#href="'.preg_quote(ShopUi::dateUrl($eShop, $eDateContinuous), '#').'"[^>]* data-keep>#', $h), 'la tuile En continu n\'est jamais cachée par la largeur');
		$this->assertEquals(2, substr_count($h, ' data-keep>'), 'la choisie et En continu ne sont jamais cachées par la largeur');
		$this->assertEquals(1, substr_count($h, 'onclick="Shop.openDates(this)"'), 'le bouton du calendrier');
		$this->assertFalse(str_contains($h, 'data-fit="1"'), 'des datées cachées par le serveur : le bouton est toujours là');
		$this->assertEquals(5, $data->cDateDelivery->count(), 'le compteur dit toutes les datées');
		$this->assertTrue(str_contains($h, '<div class="util-sheet-body"></div>'), 'la page ne rend que la coquille du calendrier');

		$eDateSelected = $data->eDateSelected;
		$dataDates = $this->runDatesRoute($eShop, $eDateSelected, $this->getAdmin());

		if($dataDates instanceof \Action) {
			$this->assertFail('la liste des dates a rendu '.get_class($dataDates));
			return;
		}

		$this->assertEquals(5, $dataDates->ccDateDelivery->reduce(fn(\Collection $cDate, int $count) => $count + $cDate->count(), 0), 'une ligne de calendrier par datée, autant que le compteur');
		$this->assertEquals($eDateSelected['id'], $dataDates->eDateSelected['id'], 'la choisie de la page est la choisie du calendrier');
		$this->assertTrue($dataDates->ccDateDelivery['closed']->offsetExists($eDateClosed['id']), 'la fermée est au calendrier');

		// Sans date cachée par le serveur : bouton et calendrier rendus, masqués jusqu'à ce que la largeur cache une tuile
		$eShopFew = $this->createShop();
		$this->createOpen($eShopFew, 2);
		$this->createOpen($eShopFew, 3);

		$dataFew = $this->runPublicPage($eShopFew);
		$hFew = $this->renderPeriods($dataFew);

		$this->assertEquals(0, $dataFew->nDateHidden);
		$this->assertTrue($this->hasPeriods($dataFew));
		$this->assertTrue(str_contains($hFew, 'data-fit="1"'), 'bouton masqué, révélé par la mesure');
		$this->assertTrue(str_contains($hFew, 'id="shop-date-sheet"'));
		$this->assertEquals(2, $dataFew->cDateVisible->count());

	}

	public function testSheetForms(): void {

		$eShop = $this->createShop();

		$this->createOpen($eShop, 2);
		$this->createClosed($eShop, 1);

		// Ouverture dans 40 jours pour une livraison dans 80 : plus d'un mois les sépare, la ligne dit le mois
		$eDateFar = $this->createSoon($eShop, 80, 40 * 24);
		// Ouverture dans 3 jours pour une livraison dans 6 : le quantième seul suffit
		$eDateNear = $this->createSoon($eShop, 6, 3 * 24);

		$data = $this->runPublicPage($eShop);
		$h = $this->renderPeriods($data);

		$startFar = strtotime($eDateFar['orderStartAt']);
		$startNear = strtotime($eDateNear['orderStartAt']);
		$dayNear = (date('j', $startNear) === '1') ? s("1er") : date('j', $startNear);

		$hFar = $this->renderPeriods($this->runPublicPage($eShop, DateLib::getById($eDateFar['id'])));

		$this->assertTrue(str_contains($hFar, lcfirst(\util\DateUi::getDayName(date('N', $startFar))).' '.\util\DateUi::textual($eDateFar['orderStartAt'], \util\DateUi::DAY_MONTH)), 'plus d\'un mois avant la livraison : le mois est écrit');

		$dataNear = $this->runPublicPage($eShop, DateLib::getById($eDateNear['id']));
		$hNear = $this->renderPeriods($dataNear);

		$this->assertTrue(str_contains($hNear, lcfirst(\util\DateUi::getDayName(date('N', $startNear))).' '.$dayNear.'<'), 'moins d\'un mois : le quantième seul');

		// Les mois du calendrier portent toujours leur année
		$dataDates = $this->runDatesRoute($eShop, $data->eDateSelected, $this->getAdmin());

		if($dataDates instanceof \Action) {
			$this->assertFail('la liste des dates a rendu '.get_class($dataDates));
			return;
		}

		$hSheet = new DateUi()->getDeliverySheetBody($dataDates->eShop, $dataDates->ccDateDelivery, $dataDates->eDateSelected);

		foreach(array_unique($data->cDateDelivery->getColumn('deliveryDate')) as $date) {
			$this->assertTrue(str_contains($hSheet, \util\DateUi::textual(substr($date, 0, 7).'-01', \util\DateUi::MONTH_YEAR)), 'mois et année de '.$date);
		}

		// Hors intégration la feuille est fixe ; intégrée, elle se rend dans la page
		$this->assertTrue(str_contains($h, 'class="util-sheet shop-date-sheet" id="shop-date-sheet"'));

		$getBefore = $_GET;
		$_GET['embed'] = '';

		try {
			$hEmbed = $this->renderPeriods($data);
			$hSheetEmbed = new DateUi()->getDeliverySheetBody($dataDates->eShop, $dataDates->ccDateDelivery, $dataDates->eDateSelected);
		} finally {
			$_GET = $getBefore;
		}

		$this->assertTrue(str_contains($hEmbed, 'class="util-sheet shop-date-sheet util-sheet-inline" id="shop-date-sheet"'), 'boutique intégrée : util-sheet-inline');
		$this->assertTrue(str_contains($hEmbed, ':dates?date='.$data->eDateSelected['id'].'&amp;embed"'), 'la liste demandée garde embed');
		$this->assertTrue(str_contains($hSheetEmbed, ShopUi::dateUrl($eShop, $eDateFar).'?embed"'), 'les liens du calendrier gardent ?embed');

	}

	/**
	 * La feuille range les datées en trois groupes, Ouvertes, Pas encore ouvertes, Fermées, dans cet ordre
	 * et chacun dans l'ordre des livraisons. Le rangement vient de `DateLib::findDeliveryByState()`,
	 * appelé par la route `:dates` : un groupe vide n'a pas de titre, et une ligne ne dit que la limite de
	 * commande (« Jusqu'au », « Ouvre le »), rien pour une ouverte sans limite ni pour une fermée.
	 */
	public function testSheetGroups(): void {

		$eShop = $this->createShop(Shop::ALL);

		// La pas encore ouverte et la fermée sont livrées le même jour que la dernière ouverte : chaque groupe
		// commence donc dans le mois où le précédent finit, et seul le mois remis à chaque groupe l'écrit
		$eDateClosed = $this->createClosed($eShop, 4);
		$eDateOpen = $this->createOpen($eShop, 4);
		$eDateOpenEndless = $this->createDate($eShop, 3, -24, NULL);
		$eDateSoon = $this->createSoon($eShop, 4, 24);
		$this->createDate($eShop, NULL, NULL, NULL);

		$data = $this->runDatesRoute($eShop, $eDateOpen, $this->getAdmin());

		if($data instanceof \Action) {
			$this->assertFail('la liste des dates a rendu '.get_class($data));
			return;
		}

		$this->assertEquals(['orderable', 'soon', 'closed'], array_keys($data->ccDateDelivery->getArrayCopy()), 'trois groupes, dans cet ordre');
		$this->assertEquals([$eDateOpenEndless['id'], $eDateOpen['id']], $data->ccDateDelivery['orderable']->getIds(), 'ouvertes, dans l\'ordre des livraisons');
		$this->assertEquals([$eDateSoon['id']], $data->ccDateDelivery['soon']->getIds());
		$this->assertEquals([$eDateClosed['id']], $data->ccDateDelivery['closed']->getIds(), 'la ligne En continu n\'est dans aucun groupe');

		$h = new DateUi()->getDeliverySheetBody($data->eShop, $data->ccDateDelivery, $data->eDateSelected);

		$format = fn(string $datetime) => lcfirst(\util\DateUi::getDayName(date('N', strtotime($datetime)))).' '.\util\DateUi::textual($datetime, \util\DateUi::DAY_MONTH | \util\DateUi::TIME_HOUR_MINUTE);

		$this->assertTrue(str_contains($h, $format($eDateOpen['orderEndAt'])), 'ouverte : Jusqu\'au … à …');
		$this->assertTrue(str_contains($h, $format($eDateSoon['orderStartAt'])), 'pas encore ouverte : Ouvre le … à …');
		$this->assertEquals(2, substr_count($h, 'shop-date-sheet-item-status'), 'ni l\'ouverte sans limite ni la fermée n\'ont de seconde ligne');

		// Le mois repart à chaque groupe : les dates à J+3 et J+4 changent de mois certains jours de l'année, le compte vient donc des dates
		$months = 0;

		foreach($data->ccDateDelivery as $cDate) {
			$months += count(array_unique(array_map(fn(string $deliveryDate) => substr($deliveryDate, 0, 7), $cDate->getColumn('deliveryDate'))));
		}

		$this->assertEquals($months, substr_count($h, 'shop-date-sheet-month'), 'le mois ne repart pas à chaque groupe');

		// Un groupe vide n'a pas de titre
		$eShopOpen = $this->createShop(Shop::ALL);
		$eDateOnly = $this->createOpen($eShopOpen, 2);

		$dataOpen = $this->runDatesRoute($eShopOpen, $eDateOnly, $this->getAdmin());

		if($dataOpen instanceof \Action) {
			$this->assertFail('la liste des dates a rendu '.get_class($dataOpen));
			return;
		}

		$hOpen = new DateUi()->getDeliverySheetBody($dataOpen->eShop, $dataOpen->ccDateDelivery, $dataOpen->eDateSelected);

		$this->assertEquals(1, substr_count($hOpen, 'shop-date-sheet-group'), 'seul le groupe Ouvertes a un titre');

	}

	/** Sans date à venir, la boutique montre sa dernière date passée : la feuille la range dans Fermées. */
	public function testSheetPastFallbackIsClosed(): void {

		$eShop = $this->createShop();

		$this->createDate($eShop, -10, -300, -250);
		$eDateLast = $this->createDate($eShop, -3, -120, -96);

		$data = $this->runDatesRoute($eShop, $eDateLast, $this->getAdmin());

		if($data instanceof \Action) {
			$this->assertFail('la liste des dates a rendu '.get_class($data));
			return;
		}

		$this->assertEquals([$eDateLast['id']], $data->ccDateDelivery['closed']->getIds(), 'la dernière passée est fermée');
		$this->assertTrue($data->ccDateDelivery['orderable']->empty() and $data->ccDateDelivery['soon']->empty());

		$h = new DateUi()->getDeliverySheetBody($data->eShop, $data->ccDateDelivery, $data->eDateSelected);

		$this->assertEquals(1, substr_count($h, 'shop-date-sheet-group'));
		$this->assertFalse(str_contains($h, 'shop-date-sheet-item-status'), 'pas de seconde ligne');

	}

	public function testDatesRouteGuard(): void {

		$eShop = $this->createShop();
		$eDate = $this->createOpen($eShop, 2);
		$this->createOpen($eShop, 3);

		$eUserVisitor = new \user\User();

		$this->assertFalse($this->runDatesRoute($eShop, $eDate, $eUserVisitor) instanceof \Action, 'un visiteur lit les dates d\'une boutique ouverte sans restriction');

		$eShop['status'] = Shop::CLOSED;
		ShopLib::update($eShop, ['status']);

		$this->assertTrue($this->runDatesRoute($eShop, $eDate, $eUserVisitor) instanceof \NotAllowedAction, 'un visiteur lit les dates d\'une boutique fermée');
		$this->assertFalse($this->runDatesRoute($eShop, $eDate, $this->getAdmin()) instanceof \Action, 'la structure ne lit plus les dates de sa boutique fermée');

		$eShop['status'] = Shop::OPEN;
		$eShop['limitCustomers'] = [PHP_INT_MAX];
		ShopLib::update($eShop, ['status', 'limitCustomers']);

		$this->assertTrue($this->runDatesRoute($eShop, $eDate, $eUserVisitor) instanceof \NotAllowedAction, 'un visiteur lit les dates d\'une boutique réservée à d\'autres clients');

		$eShop['limitCustomers'] = [];
		$eShop['embedOnly'] = TRUE;
		$eShop['embedUrl'] = 'https://example.org/boutique';
		ShopLib::update($eShop, ['limitCustomers', 'embedOnly', 'embedUrl']);

		$this->assertTrue($this->runDatesRoute($eShop, $eDate, $eUserVisitor) instanceof \RedirectAction, 'un visiteur lit hors intégration les dates d\'une boutique réservée à l\'intégration');
		$this->assertTrue($this->runRoute('shop/public/'.$eShop['fqn'], $eShop, $eDate, $eUserVisitor) instanceof \RedirectAction, 'la page et la liste des dates ne refusent pas le même visiteur');
		$this->assertFalse($this->runDatesRoute($eShop, $eDate, $eUserVisitor, ['embed' => '']) instanceof \Action, 'un visiteur ne lit pas les dates dans l\'intégration');
		$this->assertFalse($this->runDatesRoute($eShop, $eDate, $this->getAdmin()) instanceof \Action, 'la structure ne lit plus les dates de sa boutique hors intégration, dont la prévisualisation a besoin');

	}

	public function testDatesNotOpenBuild(): void {

		$eShop = $this->createShop();

		$this->assertEquals(Shop::NEXT, $eShop['datesNotOpen'], 'défaut');
		$this->assertTrue(in_array('datesNotOpen', ShopLib::getPropertiesUpdate()($eShop)));

		foreach([Shop::NEXT, Shop::ALL, Shop::HIDE] as $value) {

			$fw = new \FailWatch();
			$eShop->build(['datesNotOpen'], ['datesNotOpen' => $value]);
			$this->assertTrue($fw->ok(), $value);
			$this->assertEquals($value, $eShop['datesNotOpen']);

		}

		$fw = new \FailWatch();
		$eShop->build(['datesNotOpen'], ['datesNotOpen' => 'foo']);
		$this->assertTrue($fw->has('Shop::datesNotOpen.check'), 'valeur hors de l\'enum refusée');

		$eShop = ShopLib::getById($eShop['id']);
		$eShop['structure'] = $this->eStructure;
		$eShop['cCustomerLimit'] = new \Collection();
		$eShop['cGroupLimit'] = new \Collection();

		$form = new \ReflectionMethod(ShopUi::class, 'updateGeneral');
		$h = $form->invoke(new ShopUi(), $eShop, $this->eStructure);

		$this->assertTrue(str_contains($h, 'data-wrapper="datesNotOpen"'), 'le champ est dans le formulaire de la boutique');
		$this->assertEquals(3, substr_count($h, 'name="datesNotOpen"'));

	}

	public function testDatesNotOpenApi(): void {

		$eShop = $this->createShop();

		$response = $this->callApi('GET', 'shop/{id}', get: ['id' => $eShop['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(Shop::NEXT, $response['body']['datesNotOpen']);

		$response = $this->callApi('PUT', 'shop/{id}', [
			'properties' => ['datesNotOpen'],
			'datesNotOpen' => Shop::HIDE
		], get: ['id' => $eShop['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(Shop::HIDE, $response['body']['datesNotOpen']);
		$this->assertEquals(Shop::HIDE, ShopLib::getById($eShop['id'])['datesNotOpen']);

	}

}
?>
