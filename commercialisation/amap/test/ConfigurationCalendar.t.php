<?php
namespace amap;

/**
 * Les réglages du calendrier d'une AMAP : le jour de distribution et la fenêtre de commande par
 * défaut (lot E1).
 *
 * Ce qui s'y prouve :
 * 1. le bureau écrit les cinq réglages par `ConfigurationLib::update()`, et ils se relisent tels
 *    quels ; le jour vide passe aussi, pas la fenêtre ;
 * 2. qui n'administre pas l'AMAP ne peut pas les modifier : un producteur qui n'en est pas membre,
 *    un compte sans structure ;
 * 3. chaque borne de la fenêtre laissée vide est refusée sous son nom (`.required`), une fermeture
 *    qui ne suit pas l'ouverture aussi (`orderEndTime.consistency`), en jours puis, à jours égaux,
 *    en heures ;
 * 4. une borne refusée, par le schéma ou vide, ne rend qu'un refus, le sien, sans faux « incohérent » ;
 * 5. chaque refus a son message dans `amap/ui/Alert.u.php` ;
 * 6. le jour de la semaine d'une borne (« 7 jours avant, le jeudi à »), qui franchit le début de semaine ;
 * 7. le panneau (planche E1, `e1-reglages`) : un groupe par borne, nommé pour ses deux champs, des
 *    heures sans secondes, et jamais un jour vide ; une structure qui n'est pas une AMAP n'a pas de
 *    ligne à ouvrir ;
 * 8. l'entrée durable des Paramètres › Commercialisation : l'AMAP y trouve ses points de retrait et
 *    ses réglages du calendrier, qui ne dépendent donc plus de la page de mise en route ; une ferme y
 *    garde « Les modes de livraison », sans réglages du calendrier ;
 * 9. une ouverture raccourcie sous le délai d'un contrat en commande par date, ouvert ou en brouillon,
 *    est refusée en nommant les contrats qu'elle fermerait (`orderStartDays.contractClosed`), et
 *    seulement ceux-là ;
 * 10. la fenêtre ne s'ouvre et ne s'écrit (`updateWindow`, `doUpdateWindow`) que boutique allumée ou
 *    sous un contrat en commande par date de l'AMAP, ouvert ou en brouillon, qui prend encore des
 *    commandes (`Configuration::acceptUpdateWindow()`) : ni un contrat archivé, ni un contrat ouvert
 *    à période finie ou à commande figée, ni un panier de saison, ni la commande par date d'une autre
 *    AMAP ne l'ouvrent ;
 * 11. boutique éteinte, le panneau n'écrit que la fin, que l'ouverture ne retient plus : l'ouverture
 *    recule derrière une fin qui la rejoint, et la fenêtre reste entière et juste au rallumage.
 *
 * Décor : l'AMAP semée par AmapFixtureTest, dont le compte `self::USER` est l'administrateur, et
 * l'AMAP sans adhérent (`seedAmapBlank()`) pour un contrat qui n'est pas celui de l'AMAP.
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=amap file=ConfigurationCalendar
 */
class ConfigurationCalendarTest extends AmapFixtureTest {

	const WINDOW = [
		'day' => Configuration::THURSDAY,
		'orderStartDays' => '7',
		'orderStartTime' => '08:00',
		'orderEndDays' => '1',
		'orderEndTime' => '12:00',
	];

	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	public function setUp(): void {

		$this->connect(self::USER);

		parent::setUp();

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->connect(self::USER);

	}

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	public function testBureauWritesCalendar(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eConfiguration = $this->getConfiguration();

		$this->assertTrue($eConfiguration->canUpdate(), 'l\'administrateur de l\'AMAP modifie ses réglages');

		$failures = $this->build($eConfiguration, self::WINDOW);

		$this->assertEquals([], $failures);

		ConfigurationLib::update($eConfiguration, $this->getProperties());

		$eConfiguration = $this->getConfiguration();

		$this->assertEquals(Configuration::THURSDAY, $eConfiguration['day']);
		$this->assertEquals(7, $eConfiguration['orderStartDays']);
		$this->assertEquals('08:00', substr($eConfiguration['orderStartTime'], 0, 5));
		$this->assertEquals(1, $eConfiguration['orderEndDays']);
		$this->assertEquals('12:00', substr($eConfiguration['orderEndTime'], 0, 5));

	}

	/**
	 * Une AMAP née avant que sa création lui demande son jour n'en a pas : Paramètres l'enregistre sans
	 * lui. La fenêtre, elle, ne se vide plus, chaque borne nommant son refus.
	 */
	public function testEmptyWindowIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertEquals([], $this->build($this->getConfiguration(), ['day' => ''] + self::WINDOW), 'sans jour, le calendrier s\'enregistre');

		$failures = $this->build($this->getConfiguration(), [
			'orderStartDays' => '',
			'orderStartTime' => '',
			'orderEndDays' => '',
			'orderEndTime' => '',
		] + self::WINDOW);

		$this->assertEquals([
			'Configuration::orderStartDays.required',
			'Configuration::orderStartTime.required',
			'Configuration::orderEndDays.required',
			'Configuration::orderEndTime.required',
		], array_column($failures, 0), 'les quatre bornes vides sont refusées, chacune sous son nom');

		foreach($failures as [$failName, $message]) {
			$this->assertTrue($message !== NULL, $failName.' a son message');
		}

	}

	public function testOthersCanNotUpdate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		foreach([$this->userProducer => 'un producteur qui n\'est pas membre de l\'AMAP', $this->userEmployee => 'un compte sans structure'] as $user => $who) {

			$this->connect($user);

			$this->assertFalse($this->getConfiguration()->canUpdate(), $who.' ne modifie pas les réglages');

		}

	}

	/**
	 * Une borne vide saute la cohérence : sans elle, `consistency` lirait une borne que `build()` n'a pas
	 * construite et ajouterait son refus à celui du champ vide.
	 */
	public function testHalfWindowIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		foreach(['orderStartDays', 'orderStartTime', 'orderEndDays', 'orderEndTime'] as $property) {

			$failures = $this->build($this->getConfiguration(), [$property => ''] + self::WINDOW);

			$this->assertEquals(['Configuration::'.$property.'.required'], array_column($failures, 0), 'une fenêtre sans '.$property.' est refusée sous ce seul nom');
			$this->assertTrue(($failures[0][1] ?? NULL) !== NULL, 'le refus a son message');

		}

	}

	public function testEndMustFollowStart(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$refused = [
			'fermeture plus loin de la date que l\'ouverture' => ['orderStartDays' => '1', 'orderEndDays' => '3'],
			'à jours égaux, fermeture avant l\'ouverture' => ['orderStartDays' => '2', 'orderStartTime' => '18:00', 'orderEndDays' => '2', 'orderEndTime' => '08:00'],
			'à jours égaux, même heure' => ['orderStartDays' => '2', 'orderStartTime' => '12:00', 'orderEndDays' => '2', 'orderEndTime' => '12:00:00'],
		];

		foreach($refused as $case => $input) {

			$failures = $this->build($this->getConfiguration(), $input + self::WINDOW);

			$this->assertEquals(['Configuration::orderEndTime.consistency'], array_column($failures, 0), $case.' : refusé');
			$this->assertTrue(($failures[0][1] ?? NULL) !== NULL, 'le refus a son message');

		}

		$failures = $this->build($this->getConfiguration(), ['orderStartDays' => '2', 'orderStartTime' => '08:00', 'orderEndDays' => '2', 'orderEndTime' => '18:00'] + self::WINDOW);

		$this->assertEquals([], $failures, 'à jours égaux, une ouverture le matin et une fermeture le soir passent');

	}

	public function testInvalidBoundRendsOneFailure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$cases = [
			'Configuration::orderStartDays.check' => ['orderStartDays' => '-1'],
			'Configuration::orderStartTime.check' => ['orderStartTime' => '25:00'],
			'Configuration::orderEndDays.check' => ['orderEndDays' => '-3'],
			'Configuration::day.check' => ['day' => 'zz-hors-enum'],
		];

		foreach($cases as $failName => $input) {

			$failures = $this->build($this->getConfiguration(), $input + self::WINDOW);

			$this->assertEquals([$failName], array_column($failures, 0), 'une borne invalide ne rend que son refus : '.$failName);
			$this->assertTrue(($failures[0][1] ?? NULL) !== NULL, 'le refus a son message');

		}

	}

	public function testOrderWeekday(): void {

		$cases = [
			[Configuration::THURSDAY, 7, 4, 'une semaine avant un jeudi : jeudi'],
			[Configuration::THURSDAY, 1, 3, 'la veille d\'un jeudi : mercredi'],
			[Configuration::MONDAY, 1, 7, 'la veille d\'un lundi : dimanche'],
			[Configuration::TUESDAY, 9, 7, 'neuf jours avant un mardi : dimanche'],
			[Configuration::SUNDAY, 0, 7, 'le jour même'],
			[NULL, 3, NULL, 'sans jour de distribution'],
			[Configuration::FRIDAY, NULL, NULL, 'sans nombre de jours'],
		];

		foreach($cases as [$day, $daysBefore, $expected, $case]) {

			$eConfiguration = new Configuration(['day' => $day, 'orderStartDays' => $daysBefore, 'orderEndDays' => $daysBefore]);

			$this->assertEquals($expected, $eConfiguration->getOrderWeekday('orderStart'), $case.' (ouverture)');
			$this->assertEquals($expected, $eConfiguration->getOrderWeekday('orderEnd'), $case.' (fermeture)');

		}

	}

	public function testPanel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Le panneau entier, ouverture comprise, est celui de la boutique allumée.
		$this->enableShop($this->getStructure($this->amap));

		$eConfiguration = $this->getConfiguration();
		$eConfiguration['day'] = Configuration::THURSDAY;
		$eConfiguration['orderStartDays'] = 7;
		$eConfiguration['orderStartTime'] = '08:00:00';
		$eConfiguration['orderEndDays'] = 1;
		$eConfiguration['orderEndTime'] = '12:00:00';
		$eConfiguration['orderStartWeekday'] = $eConfiguration->getOrderWeekday('orderStart');
		$eConfiguration['orderEndWeekday'] = $eConfiguration->getOrderWeekday('orderEnd');

		$body = new ConfigurationUi()->updateWindow($eConfiguration)->body;

		$this->assertTrue(str_contains($body, 'data-wrapper="orderStartDays orderStartTime"'), 'le groupe d\'ouverture porte ses deux champs');
		$this->assertTrue(str_contains($body, 'data-wrapper="orderEndDays orderEndTime"'), 'le groupe de fermeture porte ses deux champs');
		$this->assertTrue(str_contains($body, 'name="orderStartTime" type="time" value="08:00"'), 'l\'heure d\'ouverture en heures et minutes, alors que la colonne rend « 08:00:00 »');
		$this->assertTrue(str_contains($body, 'name="orderEndTime" type="time" value="12:00"'), 'l\'heure de fermeture en heures et minutes');
		$this->assertEquals(0, preg_match('/type="time" value="\d{2}:\d{2}:\d{2}"/', $body), 'aucune heure du panneau ne porte de secondes');

		$this->assertTrue(ConfigurationLib::readByStructure($this->getStructure($this->structureFirst))->empty(), 'une ferme n\'a pas de réglages à ouvrir');

		$eConfigurationEmpty = new Configuration(['amap' => $eConfiguration['amap'], 'features' => ['shop'], 'day' => NULL, 'orderStartDays' => NULL, 'orderStartTime' => NULL, 'orderEndDays' => NULL, 'orderEndTime' => NULL]);
		$eConfigurationEmpty['orderStartWeekday'] = $eConfigurationEmpty->getOrderWeekday('orderStart');
		$eConfigurationEmpty['orderEndWeekday'] = $eConfigurationEmpty->getOrderWeekday('orderEnd');

		$bodyEmpty = new ConfigurationUi()->updateWindow($eConfigurationEmpty)->body;

		$this->assertFalse(str_contains($bodyEmpty, 'le <b></b>'), 'jamais « le  à »');
		$this->assertTrue(str_contains($bodyEmpty, 'name="orderStartTime" type="time"/>'), 'sans fenêtre, l\'heure d\'ouverture reste vide');
		$this->assertTrue(str_contains($bodyEmpty, 'name="orderEndTime" type="time"/>'), 'sans fenêtre, l\'heure de fermeture reste vide');

	}

	public function testSettingsEntry(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->assertTrue($eStructureAmap->canManage(), 'l\'administrateur de l\'AMAP voit les réglages de commercialisation');

		$settingsAmap = $this->renderView('ferme/'.$eStructureAmap['id'].'/configuration/fonctionnalites', 'amap/configuration', '/ferme/{id}/configuration/fonctionnalites', title: FALSE);

		$this->assertTrue(str_contains($settingsAmap, 'href="'.ConfigurationUi::urlUpdate($eStructureAmap).'"'), 'l\'AMAP ouvre ses réglages du calendrier depuis les paramètres');
		$this->assertTrue(str_contains($settingsAmap, 'href="/shop/point:manage?structure='.$this->amap.'"'), 'l\'AMAP ouvre ses points de retrait depuis les paramètres');
		$this->assertFalse(str_contains($settingsAmap, '>Les modes de livraison<'), 'une AMAP ne parle pas de modes de livraison');

		$this->connect($this->userProducer);

		$eStructureFirst = $this->getStructure($this->structureFirst);

		$this->assertTrue($eStructureFirst->canManage(), 'le producteur administre sa ferme');

		// Posé par la page (`/configuration/commercialisation`) : la carte du paiement par carte le lit.

		$settingsFirst = new \structure\StructureUi()->getSettingsCommercialisation($eStructureFirst);

		$this->assertTrue(str_contains($settingsFirst, '>Les modes de livraison<'), 'une ferme garde ses modes de livraison');
		$this->assertFalse(str_contains($settingsFirst, '/amap/configuration:'), 'une ferme n\'a pas de réglages du calendrier');

	}

	/**
	 * L'AMAP ouvre ses commandes 7 jours avant la distribution. Seuls les contrats en commande par date,
	 * ouverts ou en brouillon, pas finis, dont le délai tombe entre la nouvelle ouverture et l'ancienne,
	 * empêchent de la raccourcir : un contrat déjà fermé avant l'ouverture enregistrée reste tel quel
	 * (il bute à son propre enregistrement), et l'ouverture gardée ou allongée n'est pas jugée. Une
	 * ouverture enregistrée vide n'a pas de borne haute. L'ouverture ne ferme un contrat que boutique
	 * en ligne allumée (`Configuration::getOrderStartDaysBound()`) : éteinte, rien n'est refusé.
	 */
	public function testShorterOpeningClosingAContractIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eConfiguration = $this->getConfiguration();
		$this->assertEquals([], $this->build($eConfiguration, self::WINDOW), 'la fenêtre du décor est refusée');
		ConfigurationLib::update($eConfiguration, $this->getProperties());

		// Les deux AMAP allument leur boutique en ligne, sans laquelle l'ouverture ne ferme aucun
		// contrat : le contrat de l'autre AMAP reste un contrat que seule l'ouverture de son AMAP juge.
		$this->enableShop($this->getStructure($this->amap));
		$this->enableShop($this->getStructure($this->amapBlank));

		$eProducer = $this->link($this->amap, $this->structureFirst);

		// Le brouillon naît avant le contrat ouvert : l'ordre du refus n'est pas celui des créations.
		$eContractDraft = $this->contract($eProducer, Contract::ORDER_BY_DATE, Contract::DRAFT, 3);
		$eContractOpen = $this->contract($eProducer, Contract::ORDER_BY_DATE, Contract::OPEN, 5);
		$eContractClosedBefore = $this->contract($eProducer, Contract::ORDER_BY_DATE, Contract::OPEN, 8);

		$this->contract($eProducer, Contract::ORDER_BY_DATE, Contract::ARCHIVED, 5);
		$this->contract($eProducer, Contract::ORDER_BY_DATE, Contract::OPEN, 5, finished: TRUE);
		$this->contract($eProducer, Contract::SEASON_BASKET, Contract::OPEN, 5);
		$this->contract($eProducer, Contract::ORDER_BY_DATE, Contract::OPEN, NULL);
		$this->contract($this->link($this->amapBlank, $this->structureSecond), Contract::ORDER_BY_DATE, Contract::OPEN, 5);

		$closed = function(int $orderStartDays): array {

			$eConfiguration = $this->getConfiguration();
			$failures = $this->build($eConfiguration, ['orderStartDays' => (string)$orderStartDays, 'orderEndDays' => '0'] + self::WINDOW);

			return [
				array_column($failures, 0),
				$eConfiguration->offsetExists('cContractClosed') ? $eConfiguration['cContractClosed']->getIds() : [],
				$failures[0][1] ?? NULL
			];

		};

		$this->assertEquals([[], [], NULL], $closed(6), 'une ouverture qui ne ferme aucun contrat est refusée');
		$this->assertEquals([[], [], NULL], $closed(7), 'une ouverture gardée est jugée');
		$this->assertEquals([[], [], NULL], $closed(10), 'une ouverture allongée est jugée');

		[$failNames, $contracts, $message] = $closed(4);

		$this->assertEquals(['Configuration::orderStartDays.contractClosed'], $failNames, 'une ouverture sous le délai d\'un contrat ouvert passe');
		$this->assertEquals([$eContractOpen['id']], $contracts, 'le refus ne nomme pas le seul contrat que l\'ouverture ferme');
		$this->assertTrue(str_contains($message, encode($eContractOpen['name'])) and str_contains($message, encode(self::NAME_STRUCTURE_FIRST)), 'le refus ne nomme pas le contrat et son producteur');

		[$failNames, $contracts] = $closed(3);

		$this->assertEquals([$eContractOpen['id'], $eContractDraft['id']], $contracts, 'le refus ne nomme pas le brouillon, ou pas du plus long délai au plus court');

		// La page du bureau rend le même refus et n'écrit rien.
		$this->assertEquals(
			[\FailAction::class, 'Configuration::orderStartDays.contractClosed'],
			$this->executePage('amap/configuration:doUpdateWindow', ['amap' => $this->amap, 'orderStartDays' => '3', 'orderEndDays' => '0'] + self::WINDOW),
			'la page du bureau laisse raccourcir l\'ouverture sous un contrat'
		);
		$this->assertEquals(7, $this->getConfiguration()['orderStartDays'], 'l\'ouverture refusée est écrite');

		// Une ouverture enregistrée vide ouvre dès que la date existe : aucun délai ne la dépassait, et le
		// contrat déjà fermé sous l'ancienne ouverture devient un contrat que la nouvelle fermerait. Sans
		// `build()` : la fenêtre ne se vide plus par le formulaire (`orderStartDays.required`), ce cas
		// éprouve une ligne née avant.
		$eConfiguration = $this->getConfiguration();
		$eConfiguration['orderStartDays'] = NULL;
		Configuration::model()->select(['orderStartDays'])->update($eConfiguration);

		[, $contracts] = $closed(4);

		$this->assertEquals([$eContractClosedBefore['id'], $eContractOpen['id']], $contracts, 'sans ouverture enregistrée, le refus a une borne haute');

		// Sans `build()` : l'interrupteur de la boutique a ses cas (`AmapShopOptionTest`).
		$eConfiguration = $this->getConfiguration();
		$eConfiguration['features'] = array_values(array_diff($eConfiguration['features'], ['shop']));
		ConfigurationLib::update($eConfiguration, ['features']);
		$this->forgetSeed();

		$this->assertEquals([[], [], NULL], $closed(3), 'sans boutique en ligne, l\'ouverture refuse encore de fermer des contrats');

	}

	public function testWindowGate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$window = fn() => [
			$this->executePage('amap/configuration:updateWindow', ['amap' => $this->amap], 'GET')[0],
			$this->executePage('amap/configuration:doUpdateWindow', ['amap' => $this->amap, 'orderEndDays' => '2'] + self::WINDOW)[0]
		];
		$refused = [\NotExpectedAction::class, \NotExpectedAction::class];

		$this->assertEquals($refused, $window(), 'sans boutique ni commande par date, la fenêtre s\'ouvre ou s\'écrit');

		$eProducer = $this->link($this->amap, $this->structureFirst);

		$this->contract($eProducer, Contract::ORDER_BY_DATE, Contract::ARCHIVED, 5);
		$this->contract($eProducer, Contract::SEASON_BASKET, Contract::OPEN, 5);
		$this->contract($this->link($this->amapBlank, $this->structureSecond), Contract::ORDER_BY_DATE, Contract::OPEN, 5);
		$this->forgetSeed();

		$this->assertEquals($refused, $window(), 'un contrat archivé, un panier de saison ou la commande par date d\'une autre AMAP ouvrent la fenêtre');

		// Un contrat ouvert ne s'archive que par un geste du producteur : sa période finie ou sa
		// commande figée, il reste ouvert sans plus rien prendre.
		$this->contract($eProducer, Contract::ORDER_BY_DATE, Contract::OPEN, 5, finished: TRUE);
		$this->forgetSeed();

		$this->assertEquals($refused, $window(), 'un contrat ouvert à période finie ouvre la fenêtre');

		$this->freeze($this->contract($eProducer, Contract::ORDER_BY_DATE, Contract::OPEN, 5));
		$this->forgetSeed();

		$this->assertEquals($refused, $window(), 'un contrat ouvert à commande figée ouvre la fenêtre');

		$this->contract($eProducer, Contract::ORDER_BY_DATE, Contract::DRAFT, 3);
		$this->forgetSeed();

		$this->assertEquals([\ViewAction::class, \ReloadAction::class], $window(), 'une commande par date en brouillon, boutique éteinte, n\'ouvre pas la fenêtre');
		$this->assertEquals(2, $this->getConfiguration()['orderEndDays'], 'la fenêtre n\'est pas écrite');

	}

	/**
	 * Boutique éteinte, sous une commande par date : la fin s'écrit seule, sans que l'ouverture, qui ne
	 * se montre pas, la retienne. L'ouverture recule d'un jour derrière une fin qui la rejoint, à son
	 * heure, et se garde sinon ; postée, elle est ignorée. Rallumée, la boutique retrouve une fenêtre
	 * que ses quatre bornes acceptent.
	 */
	public function testWindowEndWithoutShop(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eConfiguration = $this->getConfiguration();
		$this->assertEquals([], $this->build($eConfiguration, ['orderStartDays' => '3', 'orderStartTime' => '08:00', 'orderEndDays' => '1', 'orderEndTime' => '12:00'] + self::WINDOW), 'la fenêtre de départ est refusée');
		ConfigurationLib::update($eConfiguration, $this->getProperties());

		$this->contract($this->link($this->amap, $this->structureFirst), Contract::ORDER_BY_DATE, Contract::OPEN, 2);
		$this->forgetSeed();

		$this->assertFalse($this->getConfiguration()->hasFeature('shop'), 'la boutique de l\'AMAP du décor est allumée');
		$this->assertEquals(['orderEndDays', 'orderEndTime'], ConfigurationLib::getPropertiesWindowPanel($this->getConfiguration()), 'boutique éteinte, le panneau règle l\'ouverture');

		$window = fn(array $input) => $this->executePage('amap/configuration:doUpdateWindow', ['amap' => $this->amap] + $input);
		$bounds = fn() => array_values(array_map(fn($value) => is_string($value) ? substr($value, 0, 5) : $value, $this->getConfiguration()->extracts(ConfigurationLib::getPropertiesWindow())));

		$this->assertEquals([\ReloadAction::class, NULL], $window(['orderStartDays' => '10', 'orderEndDays' => '5', 'orderEndTime' => '18:00']), 'une fin à 5 jours pour une ouverture à 3 est refusée');
		$this->assertEquals([6, '08:00', 5, '18:00'], $bounds(), 'l\'ouverture ne recule pas d\'un jour derrière la fin, à son heure, ou l\'ouverture postée est lue');

		$this->assertEquals([\ReloadAction::class, NULL], $window(['orderEndDays' => '2', 'orderEndTime' => '12:00']), 'une fin rapprochée est refusée');
		$this->assertEquals([6, '08:00', 2, '12:00'], $bounds(), 'une ouverture qui précède déjà la fin bouge');

		$this->assertEquals([\ReloadAction::class, NULL], $window(['orderEndDays' => '6', 'orderEndTime' => '18:00']), 'une fin le jour de l\'ouverture, après son heure, est refusée');
		$this->assertEquals([6, '08:00', 6, '18:00'], $bounds(), 'à jours égaux, une ouverture plus matinale que la fin bouge');

		$this->assertEquals([\ReloadAction::class, NULL], $window(['orderEndDays' => '6', 'orderEndTime' => '08:00']), 'une fin le jour et à l\'heure de l\'ouverture est refusée');
		$this->assertEquals([7, '08:00', 6, '08:00'], $bounds(), 'à jours égaux et même heure, l\'ouverture ne recule pas d\'un jour');

		$max = Configuration::model()->getPropertyRange('orderStartDays')[1];

		$this->assertEquals([\FailAction::class, 'Configuration::orderEndDays.opening'], $window(['orderEndDays' => (string)$max, 'orderEndTime' => '12:00']), 'une fin au dernier jour du schéma, sans jour pour l\'ouverture, passe');
		$this->assertEquals([7, '08:00', 6, '08:00'], $bounds(), 'la fin refusée est écrite');

		$this->enableShop($this->getStructure($this->amap));

		$eConfiguration = $this->getConfiguration();
		$stored = array_combine(ConfigurationLib::getPropertiesWindow(), array_map(strval(...), $bounds()));

		$this->assertEquals([], $this->build($eConfiguration, $stored + self::WINDOW), 'boutique rallumée, la fenêtre laissée boutique éteinte est refusée');
		$this->assertEquals(ConfigurationLib::getPropertiesWindow(), ConfigurationLib::getPropertiesWindowPanel($eConfiguration), 'boutique rallumée, le panneau ne règle pas les quatre bornes');
		$this->assertEquals([\FailAction::class, 'Configuration::orderEndTime.consistency'], $window(['orderStartDays' => '7', 'orderStartTime' => '08:00', 'orderEndDays' => '8', 'orderEndTime' => '12:00']), 'boutique allumée, l\'ouverture ne retient plus la fin');

	}

	/** Un rattachement actif de la structure passée sur l'AMAP passée. */
	private function link(int $amap, int $structure): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

	/** Un contrat du rattachement, avec le profil, l'état et le délai que le cas éprouve. */
	private function contract(Producer $eProducer, string $profile, string $status, ?int $orderDelay, bool $finished = FALSE): Contract {

		// Le compte des dates tenues, que la page pose avant de construire (`Contract::startAt.heldDates`),
		// est posé tel quel : ce test ne lit aucune date, et les dates tenues ont leurs propres cas.
		$eProducer = clone $eProducer;
		$eProducer['holds'] = 1;

		$eContract = ContractLib::getNew($eProducer);

		$fw = new \FailWatch();

		$eContract->build(ContractLib::getPropertiesCreate(), [
			'name' => 'zzTest contrat & fermeture '.uniqid(),
			'profile' => $profile,
			'startAt' => new \DateTimeImmutable(\Clock::date())->modify('+30 days')->format('Y-m-d'),
			'endAt' => new \DateTimeImmutable(\Clock::date())->modify('+120 days')->format('Y-m-d'),
			'subscriptionEndAt' => '',
			'places' => ''
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('contrat refusé : '.json_encode($fw->get())));

		ContractLib::create($eContract);

		// L'état, le délai et la fin sont écrits sans `build()` : le décor pose exactement la ligne que
		// le cas éprouve, un contrat déjà fermé sous l'ouverture compris, que `beforeStart` refuserait.
		$eContract['status'] = $status;
		$eContract['orderDelay'] = $orderDelay;
		$eContract['endAt'] = $finished ? new \DateTimeImmutable(\Clock::date())->modify('-1 day')->format('Y-m-d') : $eContract['endAt'];

		Contract::model()->select(['status', 'orderDelay', 'endAt'])->update($eContract);

		return $eContract;

	}

	/**
	 * La commande du contrat figée : elle se fige à la clôture des souscriptions, passée d'un jour.
	 * Écrit sans `build()`, qui refuserait une clôture passée : le cas pose l'état qu'un contrat atteint
	 * en laissant passer sa clôture.
	 */
	private function freeze(Contract $eContract): void {

		$eContract['subscriptionEndClosesOrder'] = TRUE;
		$eContract['subscriptionEndAt'] = new \DateTimeImmutable(\Clock::date())->modify('-1 day')->format('Y-m-d');

		Contract::model()->select(['subscriptionEndClosesOrder', 'subscriptionEndAt'])->update($eContract);

	}

	/** Le jour, que « Le jour de distribution » construit, puis la fenêtre, que « La prise des commandes » construit. */
	private function getProperties(): array {
		return [...ConfigurationLib::getPropertiesUpdate(), ...ConfigurationLib::getPropertiesWindow()];
	}

	private function getConfiguration(): Configuration {
		return ConfigurationLib::readByStructure($this->getStructure($this->amap));
	}

	/**
	 * @return array chaque refus [nom, message, wrapper] dans l'ordre, doublons compris
	 */
	private function build(Configuration $eConfiguration, array $input): array {

		$fw = new \FailWatch();

		$eConfiguration->build($this->getProperties(), $input, new \PropertyList('update'));

		return $fw->format();

	}

	/** Les adhésions du connecté sont mémoïsées par processus : elles se relisent à chaque changement. */
	private function connect(int $user): void {

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser($user));

	}

}
?>
