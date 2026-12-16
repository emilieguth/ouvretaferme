<?php
namespace dashboard;

/**
 * Les raccourcis du membre (L113) : le jeu qu'un rôle trouve sans rien régler, la pièce qu'une
 * boutique devient, la ligne de préférence qui l'éteint ou la range, et le nom qu'elle refuse.
 *
 * Même décor et mêmes utilisateurs fictifs que `Preference.t.php`, pour la même raison : la table n'a
 * aucune clé étrangère, et aucun membre réel ne voit son accueil changer parce qu'un test a tourné.
 *
 * Aucune structure de décor ne porte de boutique (mesuré le 2026-10-27 sur les onze de
 * `FixtureLib`) : les boutiques sont donc substituées dans la déclaration de `shop-shortcut`, par
 * son `each`, et le reste de la déclaration est celui du package. Ce qui s'éprouve ici est ce que le
 * moteur fait de `each`, pas la liste des boutiques, qui est `ShopLib::getList()`.
 *
 * Lancement : dev/test package=dashboard file=Shortcut
 */
class ShortcutTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;

	const USER = 4000000001;
	const USER_OTHER = 4000000002;

	/** Quatre boutiques, une de plus que le plafond des raccourcis allumés d'office. */
	const SHOPS = [
		4000000011 => ['id' => 4000000011, 'name' => 'Marché du samedi'],
		4000000012 => ['id' => 4000000012, 'name' => 'Paniers'],
		4000000013 => ['id' => 4000000013, 'name' => 'Restaurants'],
		4000000014 => ['id' => 4000000014, 'name' => 'Épicerie']
	];

	/**
	 * Les rôles du brief, chacun par ce qui le distingue. `admin` ouvre tout, et le seul `planning`
	 * limité est celui du saisonnier.
	 */
	const ROLES = [
		'admin' => ['admin' => TRUE],
		'employee' => ['planning' => \structure\Role::FULL, 'selling' => TRUE, 'productionAnalyze' => TRUE],
		'seasonal' => ['planning' => \structure\Role::LIMITED],
		'observer' => ['productionObserve' => TRUE, 'productionAnalyze' => TRUE],
		'accountant' => ['accounting' => \structure\Role::FULL, 'accountingAnalyze' => TRUE],
		// Le rôle fantôme lit ici la comptabilité, pour que seul le fantôme écarte les justificatifs (`canDepositProof()`).
		'ghost' => ['fqn' => 'ghost', 'accounting' => \structure\Role::FULL, 'accountingAnalyze' => TRUE],
		'none' => []
	];

	protected \structure\Structure $eStructure;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;
	private \Closure $enabledInitial;

	/** Ce que répond la porte des ventes, substituée dans la déclaration. */
	private bool $selling = TRUE;

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.self::STRUCTURE.' introuvable : monte le décor par dev/test package=structure file=Fixture');
		}

		// Les réglages vivent dans la base de la structure, migrée ici une fois, hors de toute transaction :
		// la recopie qui y pose leur table est du DDL.
		\structure\FixtureLib::connect($this->eStructure, migrate: TRUE);

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();
		$this->enabledInitial = DashboardSetting::$enabled;

		DashboardSetting::$enabled = fn(\structure\Structure $eStructure): bool => TRUE;

		// La déclaration du package, à ses boutiques près, et à la porte des ventes près (L128), que le
		// test tient par `$selling` : le décor n'a aucune vente.
		$contributions = DashboardLib::getContributions();
		$contributions['shop-shortcut']['each'] = fn(\structure\Structure $eStructure): array => self::SHOPS;

		foreach(['selling-shortcut-preparing', 'selling-shortcut-sales'] as $name) {
			$contributions[$name]['accept'] = [fn(\structure\Structure $eStructure): bool => $this->selling];
		}

		self::getContributionCache()->setValue(NULL, $contributions);

	}

	/**
	 * La structure vend et planifie, quel que soit le jour où la base de dev a été copiée : la porte de
	 * saison (L128) lit les séries datées, que le décor ne date pas. Chaque test qui éprouve une porte la
	 * referme lui-même.
	 */
	public function setUp(): void {

		$this->selling = TRUE;
		self::getSeasonCache()->setValue(NULL, [self::STRUCTURE => TRUE]);

		$this->connectAs(self::USER, 'admin');
		$this->forget(self::USER);
		$this->forget(self::USER_OTHER);

	}

	public function finalize(): void {

		$this->forget(self::USER);
		$this->forget(self::USER_OTHER);

		self::getContributionCache()->setValue(NULL, NULL);
		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		self::getSeasonCache()->setValue(NULL, []);

		DashboardSetting::$enabled = $this->enabledInitial;

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	/**
	 * Le jeu de chaque rôle tant qu'il n'a rien réglé, dans l'ordre des déclarations : le tableau de la
	 * planche, arbitré le 2026-10-27, sans « À préparer aujourd'hui » et avec la banque en dernier depuis
	 * le 2026-10-31, les justificatifs juste avant elle depuis le 2026-12-12, sauf pour le membre fantôme, qui ne dépose pas. Un
	 * membre sans aucun droit n'a pas de rangée.
	 */
	public function testEachRoleFindsItsDefaultSet(): void {

		$expected = [
			'admin' => ['planning-shortcut', 'series-shortcut-series', 'series-shortcut-soil', 'selling-shortcut-sales', 'proof-shortcut', 'structure-shortcut-bank'],
			'employee' => ['planning-shortcut', 'series-shortcut-series', 'selling-shortcut-sales'],
			'seasonal' => ['planning-shortcut', 'series-shortcut-series'],
			'observer' => ['series-shortcut-series', 'series-shortcut-soil'],
			'accountant' => ['proof-shortcut', 'structure-shortcut-bank'],
			'ghost' => ['structure-shortcut-bank'],
			'none' => []
		];

		foreach($expected as $role => $names) {

			$this->connectAs(self::USER, $role);

			$this->assertEquals($names, array_keys(DashboardLib::loadShortcuts($this->eStructure, [])), "le jeu par défaut du rôle ".$role);

		}

		$this->connectAs(self::USER, 'none');

		$this->assertEquals(FALSE, array_key_exists(DashboardSetting::SHORTCUT, DashboardLib::loadContributions($this->eStructure, slots: [DashboardSetting::SHORTCUT])), "sans raccourci, l'emplacement est absent, et la tête n'a pas de rangée");

	}

	/**
	 * Une structure sans série depuis l'an passé perd les raccourcis de la production, une structure sans
	 * vente depuis douze mois celui des ventes (L128) : la porte des blocs de leur univers.
	 */
	public function testShortcutsPassTheGateOfTheirUniverse(): void {

		$this->connectAs(self::USER, 'admin');

		self::getSeasonCache()->setValue(NULL, [self::STRUCTURE => FALSE]);

		$this->assertEquals(['selling-shortcut-sales', 'proof-shortcut', 'structure-shortcut-bank'], array_keys(DashboardLib::loadShortcuts($this->eStructure, [])), 'sans série, ni planning ni plans');

		$this->selling = FALSE;

		$this->assertEquals(['proof-shortcut', 'structure-shortcut-bank'], array_keys(DashboardLib::loadShortcuts($this->eStructure, [])), 'sans vente non plus, les justificatifs et la banque seuls');

	}

	/**
	 * Une ferme qui livre une AMAP trouve le raccourci vers son écran AMAP après celui des ventes, sous la
	 * même règle que l'entrée « AMAP » du menu de la vente ; une ferme qui n'en livre aucune ne le voit
	 * pas. Le décor ne livre aucune AMAP : la colonne qu'écrit `amap\ProducerLib` est posée sur la
	 * configuration partagée, et rendue en fin de cas.
	 */
	public function testAmapProducerHasItsShortcut(): void {

		$this->connectAs(self::USER, 'admin');

		$eFeature = $this->eStructure->conf(\structure\Feature::class);
		$hasAmapInitial = $eFeature['hasAmap'];

		try {

			$eFeature['hasAmap'] = FALSE;

			$this->assertEquals(FALSE, array_key_exists('amap-shortcut', DashboardLib::loadShortcuts($this->eStructure, [])), "une ferme qui ne livre aucune AMAP n'a pas le raccourci");

			$eFeature['hasAmap'] = TRUE;

			$shortcuts = DashboardLib::loadShortcuts($this->eStructure, []);
			$names = array_keys($shortcuts);

			$this->assertEquals(TRUE, in_array('amap-shortcut', $names, TRUE), "une ferme qui livre une AMAP a le raccourci");
			$this->assertEquals(array_search('selling-shortcut-sales', $names, TRUE) + 1, array_search('amap-shortcut', $names, TRUE), "rangé juste après les ventes");
			$this->assertEquals('/ferme/'.self::STRUCTURE.'/amap', $shortcuts['amap-shortcut']['url'], "il mène à l'écran AMAP de la ferme");

			$this->connectAs(self::USER, 'seasonal');

			$this->assertEquals(FALSE, array_key_exists('amap-shortcut', DashboardLib::loadShortcuts($this->eStructure, [])), "un membre sans droit sur la vente ne le voit pas");

		} finally {
			$eFeature['hasAmap'] = $hasAmapInitial;
		}

	}

	/**
	 * Une boutique devient une pièce à son nom, qui mène à sa page, et le réglage les offre toutes,
	 * éteintes. Le package reçoit le nom déclaré, et la donnée de sa boutique.
	 */
	public function testEachShopIsAPieceOfItsOwn(): void {

		$shortcuts = DashboardLib::loadShortcuts($this->eStructure, [], setting: TRUE);

		$shops = array_filter($shortcuts, fn(array $entry) => $entry['contribution'] === 'shop-shortcut');

		$this->assertEquals(['shop-shortcut-4000000011', 'shop-shortcut-4000000012', 'shop-shortcut-4000000013', 'shop-shortcut-4000000014'], array_keys($shops), "une pièce par boutique, au nom de son identifiant");
		$this->assertEquals([FALSE, FALSE, FALSE, FALSE], array_column($shops, 'chosen'), "toutes offertes éteintes");
		$this->assertEquals('/ferme/'.self::STRUCTURE.'/boutique/4000000012', $shops['shop-shortcut-4000000012']['url'], "chacune mène à sa boutique");
		$this->assertEquals(self::SHOPS[4000000014], $shops['shop-shortcut-4000000014']['data'], "et porte sa donnée");

	}

	/**
	 * Un outil de la Boîte devient une pièce à son nom (L154), rangée après le plan d'assolement, avec
	 * l'icône de sa carte et le lien de sa page. Le réglage les offre tous, et seuls les favoris du membre
	 * s'allument d'eux-mêmes. Les favoris sont posés sur la ligne du membre fictif de `connectAs()`, que
	 * la Boite lit pour la personne connectée : rien ne s'écrit en base.
	 */
	public function testEachToolIsAPieceOfItsOwn(): void {

		$this->eStructure->getMember()['viewToolboxFavorites'] = [\toolbox\ToolboxSetting::TOOL_WATER];

		$shortcuts = DashboardLib::loadShortcuts($this->eStructure, [], setting: TRUE);

		$tools = array_filter($shortcuts, fn(array $entry) => $entry['contribution'] === 'toolbox-shortcut');
		$names = array_keys($shortcuts);

		$this->assertEquals(
			// L'outil des aides suit son package, que la copie publique n'emporte pas
			array_map(fn(string $tool) => 'toolbox-shortcut-'.$tool, array_values(array_filter(\toolbox\ToolboxSetting::TOOLS, fn(string $tool) => $tool !== \toolbox\ToolboxSetting::TOOL_AID or \structure\StructureSetting::hasAidPackage()))),
			array_keys($tools),
			"une pièce par outil, paniers compris pour qui gère une structure productrice"
		);
		$this->assertEquals(array_search('series-shortcut-soil', $names) + 1, array_search('toolbox-shortcut-'.\toolbox\ToolboxSetting::TOOL_RAIN, $names), "les outils suivent le plan d'assolement");
		$this->assertEquals('cloud-rain', $tools['toolbox-shortcut-'.\toolbox\ToolboxSetting::TOOL_RAIN]['icon'], "chacun porte l'icône de sa carte");
		$this->assertEquals('calendar-week', $shortcuts['planning-shortcut']['icon'], "un raccourci seul garde l'icône de sa déclaration");
		$this->assertEquals(\toolbox\ToolUi::urlTool($this->eStructure, \toolbox\ToolboxSetting::TOOL_DENSITY), $tools['toolbox-shortcut-'.\toolbox\ToolboxSetting::TOOL_DENSITY]['url'], "et mène à sa page");
		$this->assertEquals(['toolbox-shortcut-'.\toolbox\ToolboxSetting::TOOL_WATER], array_keys(array_filter($tools, fn(array $entry) => $entry['chosen'])), "seul le favori s'allume");

		$this->connectAs(self::USER, 'employee');

		$this->assertEquals(FALSE, array_key_exists('toolbox-shortcut-'.\toolbox\ToolboxSetting::TOOL_BASKET, DashboardLib::loadShortcuts($this->eStructure, [], setting: TRUE)), "les paniers restent à qui gère, comme leur carte");

		$this->connectAs(self::USER, 'none');

		$this->assertEquals([], array_filter(DashboardLib::loadShortcuts($this->eStructure, [], setting: TRUE), fn(array $entry) => $entry['contribution'] === 'toolbox-shortcut'), "sans droit sur la production, aucun outil");

	}

	/**
	 * Une ligne éteint un raccourci ou en allume un, et l'accueil suit. Un raccourci éteint reste offert
	 * au réglage, à sa place, pour qu'on le rallume.
	 */
	public function testAShortcutIsHiddenOrShown(): void {

		PreferenceLib::updateHidden($this->eStructure, 'planning-shortcut', TRUE);
		PreferenceLib::updateHidden($this->eStructure, 'shop-shortcut-4000000014', FALSE);

		$preferences = PreferenceLib::getByMember($this->eStructure);

		$this->assertEquals(FALSE, array_key_exists('planning-shortcut', DashboardLib::loadShortcuts($this->eStructure, $preferences)), "un raccourci éteint quitte la rangée");
		$this->assertEquals(TRUE, array_key_exists('shop-shortcut-4000000014', DashboardLib::loadShortcuts($this->eStructure, $preferences)), "une boutique choisie s'allume");
		$this->assertEquals(FALSE, DashboardLib::loadShortcuts($this->eStructure, $preferences, setting: TRUE)['planning-shortcut']['chosen'], "le réglage le garde, éteint");

	}

	/**
	 * Le réglage range tous les raccourcis, éteints compris, et chacun garde son état en prenant son
	 * rang : une ligne née d'un rang vaut sinon allumée, et une boutique, éteinte par son défaut,
	 * s'allumait (vu dans Chrome le 2026-10-27).
	 */
	public function testARankedShortcutKeepsItsState(): void {

		$shortcuts = DashboardLib::loadShortcuts($this->eStructure, [], setting: TRUE);
		$chosen = array_map(fn(array $entry) => $entry['chosen'], $shortcuts);
		$ranked = array_reverse(array_keys($shortcuts));

		PreferenceLib::updateShortcutPositions($this->eStructure, $ranked);

		$shortcutsRanked = DashboardLib::loadShortcuts($this->eStructure, PreferenceLib::getByMember($this->eStructure), setting: TRUE);
		$chosenRanked = array_map(fn(array $entry) => $entry['chosen'], $shortcutsRanked);

		$this->assertEquals($ranked, array_keys($shortcutsRanked), "le rang posté est celui du réglage");
		$this->assertEquals(FALSE, $chosenRanked['shop-shortcut-4000000014'], "la boutique éteinte par défaut le reste");

		ksort($chosen);
		ksort($chosenRanked);

		$this->assertEquals($chosen, $chosenRanked, "aucun raccourci ne change d'état");

	}

	/**
	 * Le nom d'une boutique qui n'est pas de la structure est refusé par `build()`, comme un nom
	 * qu'aucun package ne déclare : sans quoi un membre poserait des lignes au nom de n'importe quelle
	 * boutique du parc. Le nom de la contribution seule, que le moteur ne montre jamais, l'est aussi.
	 */
	public function testAShopOfAnotherStructureIsRefused(): void {

		foreach(['shop-shortcut-4000000099', 'shop-shortcut'] as $name) {

			$fw = new \FailWatch();

			$leve = FALSE;

			// `writeAll()` conclut son propre `FailWatch` par `validate()`, qui lève une `FailAction`.
			try {
				PreferenceLib::updateHidden($this->eStructure, $name, TRUE);
			} catch(\FailAction) {
				$leve = TRUE;
			}

			$this->assertEquals(TRUE, $leve, $name." est refusé");
			$this->assertEquals(TRUE, $fw->has('Preference::name.check'), "le refus de ".$name." porte le nom que Alert.u.php traduit");

		}

		$this->assertEquals([], PreferenceLib::getByMember($this->eStructure), "et rien n'est écrit");

	}

	/**
	 * Une boutique de la structure est refusée au rôle qui ne vend pas : le réglage ne la lui offre
	 * pas, et `build()` juge le nom sur ce que le réglage offre au membre, non sur la structure.
	 */
	public function testAShopIsRefusedToARoleWithoutSelling(): void {

		$this->connectAs(self::USER, 'seasonal');

		$fw = new \FailWatch();

		$leve = FALSE;

		try {
			PreferenceLib::updateHidden($this->eStructure, 'shop-shortcut-4000000011', FALSE);
		} catch(\FailAction) {
			$leve = TRUE;
		}

		$this->assertEquals(TRUE, $leve, "la boutique est refusée au saisonnier");
		$this->assertEquals(TRUE, $fw->has('Preference::name.check'), "sous le nom que Alert.u.php traduit");
		$this->assertEquals([], PreferenceLib::getByMember($this->eStructure), "et rien n'est écrit");

		// Un raccourci sans `each` passe le `build()` sous tout rôle : c'est cette liste que
		// `doUpdateHidden` consulte avant d'écrire, et elle ne l'offre pas à l'observateur.
		$this->connectAs(self::USER, 'observer');

		$this->assertEquals(FALSE, array_key_exists('planning-shortcut', DashboardLib::loadShortcuts($this->eStructure, [], setting: TRUE)), "le planning n'est pas offert à l'observateur");

	}

	/**
	 * Un raccourci se règle membre par membre : l'interrupteur et le rang de l'un ne changent rien
	 * chez l'autre, ni dans ce qu'il lit, ni dans ses lignes.
	 */
	public function testAShortcutBelongsToItsMember(): void {

		$this->connectAs(self::USER_OTHER, 'admin');

		PreferenceLib::updateHidden($this->eStructure, 'series-shortcut-soil', TRUE);

		$preferencesOther = PreferenceLib::getByMember($this->eStructure);

		$this->connectAs(self::USER, 'admin');

		PreferenceLib::updateHidden($this->eStructure, 'planning-shortcut', TRUE);

		PreferenceLib::updateShortcutPositions($this->eStructure, array_reverse(array_keys(DashboardLib::loadShortcuts($this->eStructure, PreferenceLib::getByMember($this->eStructure), setting: TRUE))));

		$this->connectAs(self::USER_OTHER, 'admin');

		$this->assertEquals($preferencesOther, PreferenceLib::getByMember($this->eStructure), "les lignes de l'autre membre sont intactes");
		$this->assertEquals(TRUE, array_key_exists('planning-shortcut', DashboardLib::loadShortcuts($this->eStructure, PreferenceLib::getByMember($this->eStructure))), "l'autre membre garde son raccourci");

	}

	/**
	 * Le membre connecté sous le rôle voulu, injecté dans le cache des appartenances comme le fait
	 * `Preference.t.php` : le rôle change d'une méthode à l'autre pour le même utilisateur.
	 */
	private function connectAs(int $userId, string $role): void {

		$eUser = new \user\User(['id' => $userId]);

		\user\ConnectionLib::setOnline($eUser);

		$views = [];

		foreach(\structure\Member::model()->getProperties() as $property) {
			if(str_starts_with($property, 'view')) {
				$views[$property] = \structure\Member::model()->getDefaultValue($property);
			}
		}

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'viewSellingSales' => \structure\Member::SALE,
			'role' => new \structure\Role(self::ROLES[$role] + [
				'fqn' => NULL,
				'admin' => FALSE,
				'accounting' => \structure\Role::DENIED,
				'accountingAnalyze' => FALSE,
				'selling' => FALSE,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		] + $views);

		$property = self::getMemberCache();
		$cMember = $property->getValue();
		$cMember[$eUser['id']] = new \Collection([$this->eStructure['id'] => $eMember]);
		$property->setValue(NULL, $cMember);

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	private static function getContributionCache(): \ReflectionProperty {
		return new \ReflectionProperty(DashboardLib::class, 'contributions');
	}

	private static function getSeasonCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\Structure::class, 'seasonPlanned');
	}

	private function forget(int $userId): void {

		$cPreference = Preference::model()
			->select('id')
			->whereUser($userId)
			->whereStructure($this->eStructure)
			->getCollection();

		foreach($cPreference as $ePreference) {
			PreferenceLib::delete($ePreference);
		}

	}

}
?>
