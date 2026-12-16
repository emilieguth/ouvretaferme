<?php
namespace dashboard;

/**
 * Ce qu'un membre règle de son accueil : l'interrupteur d'une pièce, celui d'un univers entier, le
 * rang d'un bloc et celui d'un univers, et l'effacement quand il quitte la structure.
 *
 * Ce test écrit en base, contrairement à `Contribution.t.php` qui n'éprouve que des tris sur des
 * déclarations fabriquées. Il le fait sous **deux utilisateurs fictifs** très hors des identifiants
 * réels : la table n'a aucune clé étrangère (mesuré le 2026-10-01 sur `SHOW CREATE TABLE`), donc un
 * identifiant qui ne désigne personne y écrit sans rien casser, et aucun membre réel ne voit son
 * accueil changer parce qu'un test a tourné. `finalize()` efface les deux jeux de lignes.
 *
 * Le second utilisateur n'est pas un supplément : l'isolement d'un membre à l'autre est la propriété
 * centrale de la table, et un test qui ne poserait qu'un seul utilisateur la croirait vraie même si
 * `getByMember()` oubliait son `whereUser()`.
 *
 * Les noms de pièces sont **réels** et non inventés : `Preference::properties()` refuse par
 * `replaceCheck` un nom qu'aucun package ne déclare, et c'est exactement ce qu'on veut qu'il fasse.
 *
 * Lancement : dev/test package=dashboard file=Preference
 */
class PreferenceTest extends \dev\TransactionTest {

	/**
	 * Le décor, et non la structure 7 : `structure/test/RealStructureSentinel.t.php` refuse qu'un test
	 * neuf se monte sur une structure réelle, et la raison vaut ici mot pour mot. Ce fichier éprouve ce
	 * que la préférence intercale dans des listes de pièces, donc il a besoin d'une structure qui porte
	 * boutique, ventes et cultures : F1 les porte toutes (`FixtureLib::STRUCTURES`, `features`), et
	 * elle ne bouge pas quand quelqu'un travaille sur les données de la 7.
	 */
	const STRUCTURE = \structure\FixtureLib::F1;

	/**
	 * Deux utilisateurs qui ne désignent personne. Très au-delà des identifiants réels, pour qu'une
	 * base qui grandit ne les rejoigne pas : `Days.t.php` prend la même précaution sur une structure.
	 */
	const USER = 4000000001;
	const USER_OTHER = 4000000002;

	protected \structure\Structure $eStructure;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;
	private \Closure $enabledInitial;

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

		// L'accueil ouvert pour cette structure, quel que soit le drapeau de l'environnement :
		// `acceptWrite()` le lit, et un drapeau fermé ferait échouer chaque écriture de ce fichier.
		DashboardSetting::$enabled = fn(\structure\Structure $eStructure): bool => TRUE;

	}

	/**
	 * Les ventes que `withSales()` pose vivent dans la base de F1, que la transaction annule avec le reste.
	 */
	protected function getTransactionModel(): \ModuleModel {
		return new \selling\SaleModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->setClock('2026-11-12 10:00:00');

		$this->connectAs(self::USER);
		$this->forget(self::USER);
		$this->forget(self::USER_OTHER);

	}

	public function finalize(): void {

		$this->forget(self::USER);
		$this->forget(self::USER_OTHER);

		foreach(['selling-bilan', 'website-news'] as $name) {
			\Cache::redis()->delete(DashboardLib::getCacheKey($name, $this->eStructure, new \user\User(['id' => self::USER])));
		}

		$this->forgetSales();

		\Cache::redis()->delete(DashboardLib::getCacheKey('website-news', $this->eStructure, new \user\User(['id' => self::USER_OTHER])));

		// Les caches sont des propriétés de processus, que rien n'annule à la fin d'une méthode.
		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		new \ReflectionProperty(DashboardLib::class, 'contributions')->setValue(NULL, NULL);
		new \ReflectionProperty(DashboardLib::class, 'blocks')->setValue(NULL, NULL);

		DashboardSetting::$enabled = $this->enabledInitial;

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	/**
	 * Un membre qui n'a rien réglé n'a aucune ligne, et voit ce que les déclarations promettent. C'est le
	 * cas de toute structure avant le lot : la migration ne reprend aucune donnée précisément parce que
	 * le défaut se calcule à la lecture.
	 */
	public function testNothingSetMeansNoRow(): void {

		$this->assertEquals([], PreferenceLib::getByMember($this->eStructure), "aucun réglage, aucune ligne");

		$choices = DashboardLib::loadChoices($this->eStructure);

		$this->assertEquals(TRUE, $choices['sections']['commercialisation']['selling-unpaid']['chosen'], "un bloc dont la déclaration vaut TRUE est allumé sans ligne");

	}

	/** L'interrupteur d'une pièce : la ligne naît au premier geste, et le second la met à jour. */
	public function testHiddenWritesOneRowThenUpdatesIt(): void {

		PreferenceLib::updateHidden($this->eStructure, 'selling-unpaid', TRUE);

		$preferences = PreferenceLib::getByMember($this->eStructure);

		$this->assertEquals(1, count($preferences), "un geste, une ligne");
		$this->assertEquals(TRUE, $preferences['selling-unpaid']['hidden'], "la pièce est éteinte");

		PreferenceLib::updateHidden($this->eStructure, 'selling-unpaid', FALSE);

		$preferences = PreferenceLib::getByMember($this->eStructure);

		$this->assertEquals(1, count($preferences), "le second geste met la ligne à jour au lieu d'en ajouter une");
		$this->assertEquals(FALSE, $preferences['selling-unpaid']['hidden'], "la pièce est rallumée");

	}

	/**
	 * `updatedAt` suit chaque écriture, et pas seulement la création.
	 *
	 * Le `SPECIAL(now)` du schéma ne pose la valeur qu'à l'insertion : sans la ligne que `writeAll()`
	 * ajoute, une préférence basculée dix fois gardait l'heure de sa création. L'horloge est figée par
	 * `setClock()`, qui règle d'un même geste `\Clock` et le `NOW()` de la connexion MySQL, donc les deux
	 * instants sont ceux que ce test choisit et non ceux du jour où il tourne.
	 */
	public function testUpdatedAtFollowsEachWrite(): void {

		$this->setClock('2026-06-15 10:00:00');

		PreferenceLib::updateHidden($this->eStructure, 'selling-unpaid', TRUE);

		$created = PreferenceLib::getByName($this->eStructure, 'selling-unpaid')['updatedAt'];

		$this->assertEquals('2026-06-15 10:00:00', $created, "la création pose l'heure");

		$this->setClock('2026-06-15 11:30:00');

		PreferenceLib::updateHidden($this->eStructure, 'selling-unpaid', FALSE);

		$updated = PreferenceLib::getByName($this->eStructure, 'selling-unpaid')['updatedAt'];

		$this->assertEquals('2026-06-15 11:30:00', $updated, "la mise à jour la rafraîchit, et non ".$created);

	}

	/**
	 * Un nom qu'aucun package ne déclare est refusé par `build()`, donc par la même porte que l'API.
	 * C'est `replaceCheck` sur `name` qui le tient, et non une garde dans le Lib.
	 */
	public function testUnknownNameIsRefused(): void {

		$fw = new \FailWatch();

		$leve = FALSE;

		// `writeAll()` conclut son propre `FailWatch` par `validate()`, qui lève une `FailAction` : c'est
		// l'entrée dans la chaîne d'erreur du cadriciel, et non une sortie. L'attraper ici est ce qui
		// permet d'éprouver le refus sans la couche ajax, qui est seule à savoir la rendre à l'écran.
		try {
			PreferenceLib::updateHidden($this->eStructure, 'piece-inventee', TRUE);
		} catch(\FailAction) {
			$leve = TRUE;
		}

		$this->assertEquals(TRUE, $leve, "un nom qu'aucun package ne déclare est refusé");
		$this->assertEquals(TRUE, $fw->has('Preference::name.check'), "le refus porte le nom que Alert.u.php traduit, ".json_encode($fw->get()));
		$this->assertEquals([], PreferenceLib::getByMember($this->eStructure), "et rien n'est écrit");

	}

	/**
	 * Le bilan de l'année est un bloc depuis L161 : il s'éteint comme les autres, quitte l'accueil, reste
	 * en cadre dans le réglage pour qu'on le rallume, et revient quand on le rallume. Le bilan se lit au
	 * cache, où `speakBilan()` pose sa donnée.
	 */
	public function testTheBilanTurnsOffAndOn(): void {

		$this->speakBilan();

		if($this->assertDecorPresent(array_key_exists('selling-bilan', DashboardLib::load($this->eStructure)), 'le bilan de la structure #'.self::STRUCTURE.' parle') === FALSE) {
			return;
		}

		PreferenceLib::updateHidden($this->eStructure, 'selling-bilan', TRUE);

		$this->assertFalse(array_key_exists('selling-bilan', DashboardLib::load($this->eStructure)), "éteint, le bilan quitte l'accueil");
		$this->assertEquals(FALSE, DashboardLib::load($this->eStructure, setting: TRUE)['selling-bilan']['chosen'], "et reste au réglage, sur « Non »");

		PreferenceLib::updateHidden($this->eStructure, 'selling-bilan', FALSE);

		$this->assertTrue(array_key_exists('selling-bilan', DashboardLib::load($this->eStructure)), "rallumé, il revient");

	}

	/**
	 * La file s'éteint et change de colonne comme un bloc, sous le nom de son emplacement (L161b). Éteinte,
	 * aucune de ses lignes n'est lue ; déplacée, elle ouvre sa nouvelle colonne, et rendue à « À faire »
	 * elle n'en garde aucune.
	 */
	public function testTheQueueTurnsOffAndMoves(): void {

		$this->assertEquals(['column' => DashboardSetting::TODO, 'chosen' => TRUE], DashboardLib::getQueue($this->eStructure, PreferenceLib::getByMember($this->eStructure)), "sans réglage, la file ouvre « À faire »");

		PreferenceLib::updateHidden($this->eStructure, DashboardSetting::QUEUE, TRUE);

		$preferences = PreferenceLib::getByMember($this->eStructure);

		$this->assertFalse(DashboardLib::getQueue($this->eStructure, $preferences)['chosen'], "éteinte");

		// Le décor n'a pas de ligne de file : c'est le compte des requêtes qui juge, allumée puis éteinte.
		// Le premier passage remplit ce que le processus garde (déclarations, droits), que le compte ignore.
		DashboardLib::loadContributions($this->eStructure, slots: [DashboardSetting::QUEUE], preferences: []);

		$this->assertTrue($this->countQueries(fn() => DashboardLib::loadContributions($this->eStructure, slots: [DashboardSetting::QUEUE], preferences: [])) > 0, "allumée, ses lignes se lisent");
		$this->assertEquals(0, $this->countQueries(fn() => DashboardLib::loadContributions($this->eStructure, slots: [DashboardSetting::QUEUE], preferences: $preferences)), "éteinte, aucune ligne n'est lue");

		if($this->assertDecorPresent(DashboardLib::hasQueue($this->eStructure), 'la structure #'.self::STRUCTURE.' offre une ligne de la file')) {

			$action = $this->runPage('dashboard/preference:doUpdatePositions', ['id' => self::STRUCTURE, 'scope' => DashboardSetting::QUEUE, 'names' => json_encode([DashboardSetting::QUEUE]), 'moved' => DashboardSetting::QUEUE, 'column' => DashboardSetting::REVIEW]);

			$this->assertTrue($action instanceof \NotExpectedAction, "éteinte, elle n'a pas de poignée et ne se déplace pas : ".get_class($action));

		}

		PreferenceLib::updateHidden($this->eStructure, DashboardSetting::QUEUE, FALSE);

		$this->assertTrue(DashboardLib::getQueue($this->eStructure, PreferenceLib::getByMember($this->eStructure))['chosen'], "rallumée");

		if($this->assertDecorPresent(DashboardLib::hasQueue($this->eStructure), 'la structure #'.self::STRUCTURE.' offre une ligne de la file') === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data');

		$action = $this->runPage('dashboard/preference:doUpdatePositions', ['id' => self::STRUCTURE, 'scope' => DashboardSetting::QUEUE, 'names' => json_encode([DashboardSetting::QUEUE]), 'moved' => DashboardSetting::QUEUE, 'column' => DashboardSetting::REVIEW]);

		$this->assertTrue($action instanceof \ViewAction, "le geste aboutit : ".get_class($action));
		$this->assertEquals([DashboardSetting::TODO, DashboardSetting::REVIEW], $data->getValue($action)->columns, "la colonne quittée et la colonne rejointe");
		$this->assertEquals(2, count(json_decode($this->renderInstructions('doUpdatePositions', $action), TRUE)), "une instruction par colonne");
		$this->assertEquals(DashboardSetting::REVIEW, DashboardLib::getQueue($this->eStructure, PreferenceLib::getByMember($this->eStructure))['column'], "la file se lit dans sa nouvelle colonne");

		$action = $this->runPage('dashboard/preference:doUpdatePositions', ['id' => self::STRUCTURE, 'scope' => DashboardSetting::QUEUE, 'names' => json_encode([DashboardSetting::QUEUE]), 'moved' => 'selling-unpaid', 'column' => DashboardSetting::FOLLOW]);

		$this->assertTrue($action instanceof \NotExpectedAction, "sous la file, un bloc est refusé : ".get_class($action));

		$this->runPage('dashboard/preference:doUpdatePositions', ['id' => self::STRUCTURE, 'scope' => DashboardSetting::QUEUE, 'names' => json_encode([DashboardSetting::QUEUE]), 'moved' => DashboardSetting::QUEUE, 'column' => DashboardSetting::TODO]);

		$this->assertEquals(NULL, PreferenceLib::getByMember($this->eStructure)[DashboardSetting::QUEUE]['column'], "rendue à « À faire », elle n'en garde aucune");

		$this->assertRefused('Preference::column.check', fn() => PreferenceLib::updateQueueColumn($this->eStructure, 'nowhere'));

		$this->runPage('dashboard/preference:doUpdatePositions', ['id' => self::STRUCTURE, 'scope' => DashboardSetting::QUEUE, 'names' => json_encode([DashboardSetting::QUEUE]), 'moved' => DashboardSetting::QUEUE, 'column' => DashboardSetting::FOLLOW]);

		$action = $this->runPage('dashboard/preference:doUpdatePositions', ['id' => self::STRUCTURE, 'scope' => DashboardSetting::QUEUE, 'names' => json_encode([DashboardSetting::QUEUE]), 'moved' => DashboardSetting::QUEUE, 'column' => '']);

		$this->assertTrue($action instanceof \ViewAction, "une colonne vide vaut « À faire » : ".get_class($action));
		$this->assertEquals([DashboardSetting::FOLLOW, DashboardSetting::TODO], $data->getValue($action)->columns, "la réponse nomme la colonne écrite, pas la valeur postée");
		$this->assertEquals(2, count(json_decode($this->renderInstructions('doUpdatePositions', $action), TRUE)), "et la vue la rend");

		$action = $this->runPage('dashboard/preference:doUpdateHidden', ['id' => self::STRUCTURE, 'scope' => DashboardSetting::QUEUE, 'name' => DashboardSetting::QUEUE, 'hidden' => 1]);

		$this->assertTrue($action instanceof \ViewAction, "l'interrupteur aboutit : ".get_class($action));
		$this->assertEquals(1, count(json_decode($this->renderInstructions('doUpdateQueueHidden', $action), TRUE)), "une seule instruction, sur la file");

		$action = $this->runPage('dashboard/preference:doUpdateHidden', ['id' => self::STRUCTURE, 'scope' => DashboardSetting::QUEUE, 'name' => 'selling-unpaid', 'hidden' => 1]);

		$this->assertTrue($action instanceof \NotExpectedAction, "sous la file, un bloc est refusé : ".get_class($action));

	}

	/**
	 * « À essayer » paraît tant que l'accueil montre moins de trois autres blocs, et ne se règle pas : ni
	 * interrupteur, ni ligne à son nom qui le cache (retours du 01/11/2026).
	 */
	public function testAnUntilBlockFollowsTheOthers(): void {
		$this->withSales(fn() => $this->playAnUntilBlockFollowsTheOthers());
	}

	private function playAnUntilBlockFollowsTheOthers(): void {

		$blocks = DashboardLib::load($this->eStructure, preferences: []);
		$visible = array_keys(array_filter($blocks, fn(array $entry) => ($entry['data'] !== NULL and $entry['declaration']['until'] === NULL)));

		if($this->assertDecorPresent((count($visible) >= 3 and \structure\DashboardLib::load('structure-start', $this->eStructure) !== NULL), 'la structure #'.self::STRUCTURE.' montre trois blocs et a encore une fonctionnalité à essayer') === FALSE) {
			return;
		}

		$this->assertFalse(array_key_exists('structure-start', $blocks), "trois blocs montrés : « À essayer » se retire");

		$hidden = array_fill_keys(array_slice($visible, 2), ['hidden' => TRUE, 'position' => NULL, 'column' => NULL, 'view' => NULL]);

		$this->assertTrue(array_key_exists('structure-start', DashboardLib::load($this->eStructure, preferences: $hidden)), "deux blocs montrés : il revient");

		$hidden['structure-start'] = ['hidden' => TRUE, 'position' => NULL, 'column' => NULL, 'view' => NULL];

		$this->assertTrue(array_key_exists('structure-start', DashboardLib::load($this->eStructure, preferences: $hidden)), "une ligne à son nom ne le cache pas");

		$leve = FALSE;

		// Même raison que dans `testUnknownNameIsRefused()` : `validate()` lève une `FailAction`.
		try {
			PreferenceLib::updateHidden($this->eStructure, 'structure-start', TRUE);
		} catch(\FailAction) {
			$leve = TRUE;
		}

		$this->assertEquals([TRUE, []], [$leve, PreferenceLib::getByMember($this->eStructure)], "l'éteindre est refusé, sans rien écrire");

	}

	/** Le rang d'un bloc, et le refus d'une liste qui ne dit plus ce que le membre voit. */
	public function testPositionsAreWrittenAndAStaleListIsRefused(): void {

		$choices = DashboardLib::loadChoices($this->eStructure);
		$blocks = array_keys($choices['sections']['commercialisation']);

		$reversed = array_reverse($blocks);

		PreferenceLib::updatePositions($this->eStructure, $blocks, $reversed);

		$preferences = PreferenceLib::getByMember($this->eStructure);

		foreach($reversed as $rank => $block) {
			$this->assertEquals($rank, $preferences[$block]['position'], "le rang de ".$block);
		}

		$sorted = array_keys(DashboardLib::loadChoices($this->eStructure)['sections']['commercialisation']);

		$this->assertEquals($reversed, $sorted, "l'univers se relit dans le rang que le membre a posé");

		$fw = new \FailWatch();

		PreferenceLib::updatePositions($this->eStructure, $blocks, array_slice($reversed, 1));

		$this->assertEquals(TRUE, $fw->ko(), "une liste incomplète est refusée");
		$this->assertEquals(TRUE, $fw->has('Preference::positionsIncomplete'), "le refus porte le nom que Alert.u.php traduit, ".json_encode($fw->get()));

	}

	/**
	 * Sans rang posé par le membre, la position déclarée range la section avant l'ordre des packages :
	 * `planning` passe avant `series` dans `\Package::getList()`, et ses ventes précéderaient sinon les
	 * interventions de la semaine, que les récoltes de la semaine, du même package, précèdent.
	 */
	public function testDeclaredPositionOrdersASectionNeverRanked(): void {

		$expected = ['planning-harvest', 'series-week', 'planning-sales'];

		// Le décor n'a aucune série, et la production de l'accueil ne s'ouvre qu'à une structure qui a
		// planifié la saison (`Structure::acceptSeasonPlanned()`). Sa réponse, gardée par structure, se
		// pose ici plutôt qu'une série dans le décor, qu'aucune transaction ne retirerait après le test.
		$seasonPlanned = new \ReflectionProperty(\structure\Structure::class, 'seasonPlanned');
		$seasonPlannedInitial = $seasonPlanned->getValue();
		$seasonPlanned->setValue(NULL, [self::STRUCTURE => TRUE] + $seasonPlannedInitial);

		$blocks = array_keys(DashboardLib::loadChoices($this->eStructure)['sections']['production'] ?? []);

		$seasonPlanned->setValue(NULL, $seasonPlannedInitial);

		if($this->assertDecorPresent(array_diff($expected, $blocks) === [], 'la structure #'.self::STRUCTURE.' montre au membre du test les trois blocs de la production') === FALSE) {
			return;
		}

		$this->assertEquals($expected, array_values(array_intersect($blocks, $expected)), "la position déclarée ne range pas la section");

	}

	/**
	 * Un membre qui n'a rangé aucun univers les voit dans l'ordre des onglets : c'est l'accueil d'avant
	 * L39, à l'identique.
	 */
	public function testSectionsFollowTheTabsWhenNothingIsSet(): void {

		$sections = array_keys(DashboardLib::loadChoices($this->eStructure)['sections']);

		$this->assertEquals(array_values(array_intersect(DashboardSetting::SECTIONS, $sections)), $sections, "les univers dans l'ordre de DashboardSetting::SECTIONS");

	}

	/**
	 * Une ligne écrite au nom d'un univers quand le réglage les rangeait ne range plus rien : le panneau
	 * et l'accueil gardent l'ordre des onglets (retours du 01/11/2026).
	 */
	public function testAnOldSectionRankIsNoLongerRead(): void {

		$sections = array_keys(DashboardLib::loadChoices($this->eStructure)['sections']);

		if($this->assertDecorPresent(count($sections) >= 2, 'la structure #'.self::STRUCTURE.' montre au moins deux univers au membre du test') === FALSE) {
			return;
		}

		// Écrite sans `PreferenceLib`, qui la refuse désormais par `Preference::name.check` : c'est la
		// ligne qu'un membre a pu écrire quand les univers se rangeaient, et que le test veut telle quelle.
		$ePreference = new Preference([
			'user' => new \user\User(['id' => self::USER]),
			'structure' => $this->eStructure,
			'name' => end($sections),
			'hidden' => FALSE,
			'position' => 0
		]);

		Preference::model()->insert($ePreference);

		$this->assertEquals($sections, array_keys(DashboardLib::loadChoices($this->eStructure)['sections']), "le panneau garde l'ordre des onglets");

		$sectionsLoaded = [];

		foreach(DashboardLib::load($this->eStructure) as $entry) {
			$sectionsLoaded[$entry['declaration']['section']] = TRUE;
		}

		$this->assertEquals(array_values(array_intersect(DashboardSetting::SECTIONS, array_keys($sectionsLoaded))), array_keys($sectionsLoaded), "l'accueil aussi");

	}

	/** Un nom d'univers n'est plus une préférence : le contrôle du nom le refuse et rien n'est écrit. */
	public function testASectionIsNeverWritten(): void {

		$fw = new \FailWatch();

		// Même forme que `testUnknownNameIsRefused()`, pour la même raison : `writeAll()` lève une `FailAction`.
		try {
			PreferenceLib::updateHidden($this->eStructure, 'commercialisation', TRUE);
		} catch(\FailAction) {
		}

		$this->assertEquals(TRUE, $fw->has('Preference::name.check'), "un univers n'a pas de ligne, ".json_encode($fw->get()));
		$this->assertEquals([], PreferenceLib::getByMember($this->eStructure), "rien n'est écrit");

	}

	/**
	 * Le geste du rangement, par la vraie page : un étage sans univers, celui que rangeait la rangée des
	 * univers, est refusé, et un rang de bloc ne rend rien, le bloc étant déjà à sa place sous le doigt.
	 */
	public function testThePositionsActionRanksOnlyBlocks(): void {

		$sections = DashboardLib::loadChoices($this->eStructure)['sections'];

		if($this->assertDecorPresent($sections !== [], 'la structure #'.self::STRUCTURE.' montre un univers au membre du test') === FALSE) {
			return;
		}

		$action = $this->runPage('dashboard/preference:doUpdatePositions', ['id' => self::STRUCTURE, 'scope' => '', 'names' => json_encode(array_keys($sections))]);

		$this->assertTrue($action instanceof \NotExpectedAction, "un étage d'univers est refusé : ".get_class($action));
		$this->assertEquals([], PreferenceLib::getByMember($this->eStructure), "et n'écrit rien");

		$section = 'commercialisation';
		$names = array_keys(array_filter($sections[$section], fn(array $choice) => $choice['chosen']));

		$action = $this->runPage('dashboard/preference:doUpdatePositions', ['id' => self::STRUCTURE, 'scope' => $section, 'names' => json_encode(array_reverse($names)), 'moved' => 'selling-unpaid', 'column' => DashboardSetting::FOLLOW]);

		$this->assertTrue($action instanceof \VoidAction, "un rang de bloc dans sa colonne ne rend rien : ".get_class($action));

	}

	/**
	 * Les colonnes de l'enum de `Preference.column` sont celles de l'accueil : une colonne ajoutée à l'une
	 * sans l'autre serait un bloc qu'on ne peut pas déposer, ou une valeur que l'écran ne sait pas rendre.
	 */
	public function testTheColumnEnumMatchesTheColumns(): void {

		$this->assertEquals(DashboardSetting::COLUMNS, [Preference::TODO, Preference::FOLLOW, Preference::REVIEW]);
		$this->assertEquals(DashboardSetting::COLUMNS, [PreferenceColumn::TODO, PreferenceColumn::FOLLOW, PreferenceColumn::REVIEW]);

	}

	/**
	 * Un bloc déposé dans une autre colonne y reste pour ce membre, et la réponse ne rend que les deux
	 * colonnes touchées. Rendu à sa colonne, sa ligne n'en garde aucune : la déclaration décide de
	 * nouveau.
	 */
	public function testABlockMovesToAnotherColumn(): void {

		$sections = DashboardLib::loadChoices($this->eStructure)['sections'];

		if($this->assertDecorPresent(array_key_exists('selling-unpaid', $sections['commercialisation'] ?? []), 'la structure #'.self::STRUCTURE.' offre les factures impayées') === FALSE) {
			return;
		}

		$names = array_keys(array_filter($sections['commercialisation'], fn(array $choice) => $choice['chosen']));

		$data = new \ReflectionProperty(\ViewAction::class, 'data');

		$action = $this->runPage('dashboard/preference:doUpdatePositions', ['id' => self::STRUCTURE, 'scope' => 'commercialisation', 'names' => json_encode($names), 'moved' => 'selling-unpaid', 'column' => DashboardSetting::TODO]);

		$this->assertTrue($action instanceof \ViewAction, "le geste aboutit : ".get_class($action));
		$this->assertEquals([DashboardSetting::FOLLOW, DashboardSetting::TODO], $data->getValue($action)->columns, "la colonne quittée et la colonne rejointe");
		$this->assertEquals(2, count(json_decode($this->renderInstructions('doUpdatePositions', $action), TRUE)), "une instruction par colonne");
		$this->assertEquals(DashboardSetting::TODO, PreferenceLib::getByMember($this->eStructure)['selling-unpaid']['column']);
		$this->assertEquals(DashboardSetting::TODO, DashboardLib::loadBlock($this->eStructure, 'selling-unpaid', setting: TRUE)['column'], "le bloc se lit dans sa nouvelle colonne");

		$this->runPage('dashboard/preference:doUpdatePositions', ['id' => self::STRUCTURE, 'scope' => 'commercialisation', 'names' => json_encode($names), 'moved' => 'selling-unpaid', 'column' => DashboardSetting::FOLLOW]);

		$this->assertEquals(NULL, PreferenceLib::getByMember($this->eStructure)['selling-unpaid']['column'], "rendu à sa colonne, il n'en garde aucune");

	}

	/**
	 * Seul un bloc change de colonne, et seulement vers une colonne de l'accueil : le refus vient du
	 * `build()`, avant toute écriture.
	 */
	public function testAColumnIsRefusedOutsideABlock(): void {

		$this->assertRefused('Preference::column.check', fn() => PreferenceLib::updatePositions($this->eStructure, ['selling-unpaid'], ['selling-unpaid'], columns: ['selling-unpaid' => 'nowhere']));

		$open = array_key_first(array_filter(DashboardLib::getBlocks(), fn(array $declaration) => $declaration['shape'] === DashboardSetting::OPEN));

		if($open !== NULL) {
			$this->assertRefused('Preference::column.block', fn() => PreferenceLib::updatePositions($this->eStructure, [$open], [$open], columns: [$open => DashboardSetting::TODO]));
		}

		$ePreference = new Preference([
			'user' => \user\ConnectionLib::getOnline(),
			'structure' => $this->eStructure
		]);

		$contribution = array_values(array_diff(Preference::getNames(), array_keys(DashboardLib::getBlocks()), [DashboardSetting::QUEUE]))[0];

		$this->assertRefused('Preference::column.block', function() use($ePreference, $contribution) {

			$fw = new \FailWatch();

			$ePreference->build(['name', 'column'], ['name' => $contribution, 'column' => DashboardSetting::TODO]);

			$fw->validate();

		});

		$this->assertEquals([], PreferenceLib::getByMember($this->eStructure), "rien n'est écrit");

	}

	/**
	 * Le nom d'une colonne se pose, se change, et s'efface : effacé, la ligne part et l'accueil rend le
	 * sien. Il est celui du membre, un autre ne le voit pas.
	 */
	public function testAColumnIsRenamedThenCleared(): void {

		PreferenceColumnLib::updateTitle($this->eStructure, DashboardSetting::TODO, 'Ma semaine');
		PreferenceColumnLib::updateTitle($this->eStructure, DashboardSetting::TODO, 'Cette semaine');

		$this->assertEquals([DashboardSetting::TODO => 'Cette semaine'], PreferenceColumnLib::getByMember($this->eStructure));
		$this->assertEquals('Cette semaine', new DashboardUi()->getColumnName(DashboardSetting::TODO, PreferenceColumnLib::getByMember($this->eStructure)));

		$this->connectAs(self::USER_OTHER);
		$this->assertEquals([], PreferenceColumnLib::getByMember($this->eStructure), "un autre membre garde les noms de l'accueil");
		$this->connectAs(self::USER);

		$this->assertRefused('PreferenceColumn::column.check', fn() => PreferenceColumnLib::updateTitle($this->eStructure, 'nowhere', 'Ailleurs'));

		PreferenceColumnLib::updateTitle($this->eStructure, DashboardSetting::TODO, '');

		$this->assertEquals([], PreferenceColumnLib::getByMember($this->eStructure), "effacé, le nom part");

	}

	/**
	 * Fait parler le bilan, posé au cache que `DashboardLib::loadData()` lit, sous la clé de
	 * l'utilisateur fictif, que personne d'autre ne lit : le décor n'a aucune vente. `finalize()` retire
	 * la clé. La porte des ventes (L128) s'ouvre de même, pour la même raison, en retirant de la
	 * déclaration ce qu'elle demande.
	 */
	private function speakBilan(): void {

		$blocks = DashboardLib::getBlocks();
		$blocks['selling-bilan']['accept'] = [];

		new \ReflectionProperty(DashboardLib::class, 'blocks')->setValue(NULL, $blocks);

		\Cache::redis()->set(DashboardLib::getCacheKey('selling-bilan', $this->eStructure, \user\ConnectionLib::getOnline()), ['data' => ['year' => 2026, 'months' => range(1, 10), 'turnover' => ['now' => 200, 'variation' => 100, 'bars' => array_fill(0, 10, 20)]]], 300);
	}

	/**
	 * Joue `$play` sur des ventes de F1, que la transaction de la méthode annule ensuite : une vente livrée ce mois, qui
	 * remplit « Ventes de l'année » et « Produits les plus vendus », et un brouillon à livrer, qui remplit « Ventes
	 * en brouillon ». Le décor n'a pas de vente, et ces trois blocs lisent les ventes elles-mêmes, que le cache ne
	 * suffit pas à simuler : « Produits les plus vendus » se relit sur la vue que le membre garde.
	 *
	 * Les deux blocs cachés le sont sous la clé de l'utilisateur fictif : elles s'effacent avant, pour qu'une donnée
	 * d'un lancement précédent ne réponde pas à la place des ventes posées, et après, pour que ces ventes ne
	 * survivent pas à la transaction dans le cache.
	 */
	private function withSales(\Closure $play): void {

		try {

			$this->forgetSales();
			$this->seedSales();

			$play();

		} finally {
			$this->forgetSales();
		}

	}

	/**
	 * Sans build() : une vente livrée s'obtient dans le produit par la préparation puis la livraison d'une commande,
	 * dont les formulaires jugent des saisies sans rapport avec ce que les blocs comptent. Le test veut exactement
	 * le statut, le profil, la date de livraison, le volume et le prix des ventes qu'il pose.
	 */
	private function seedSales(): void {

		$eUnit = \product\UnitLib::getOneByStructure($this->eStructure, 'kg');

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'name' => 'Décor accueil',
			'firstName' => 'Décor',
			'lastName' => 'Accueil',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR')
		]);

		\selling\Customer::model()->insert($eCustomer);

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::OTHER,
			'name' => 'Produit de l\'accueil',
			'unit' => $eUnit,
			'duplicateOf' => new \product\Product(),
			'vat' => (int)array_search(5.5, \product\ProductSetting::getVatRates($this->eStructure)),
			'organic' => \product\Product::NO,
			'qualities' => new \Set([]),
			'private' => TRUE,
			'privatePrice' => 3.0,
			'pro' => FALSE,
		]);

		\product\ProductLib::create($eProduct);

		foreach([[\selling\Sale::DELIVERED, '2026-11-05'], [\selling\Sale::DRAFT, '2026-11-14']] as [$status, $deliveredAt]) {

			$eSale = new \selling\Sale([
				'structure' => $this->eStructure,
				'customer' => $eCustomer,
				'profile' => \selling\Sale::SALE,
				'type' => \selling\Sale::PRIVATE,
				'taxes' => \selling\Sale::EXCLUDING,
				'hasVat' => FALSE,
				'items' => 1,
				'preparationStatus' => $status,
				'priceExcludingVat' => 12.0,
				'priceIncludingVat' => 12.0,
				'deliveredAt' => $deliveredAt,
			]);

			\selling\Sale::model()->insert($eSale);

			$eItem = new \selling\Item([
				'sale' => $eSale,
				'customer' => $eCustomer,
				'structure' => $this->eStructure,
				'product' => $eProduct,
				'productVariantOf' => $eProduct,
				'type' => \selling\Sale::PRIVATE,
				'profile' => \selling\Sale::SALE,
				'name' => 'Produit de l\'accueil',
				'unit' => $eUnit,
				'number' => 4.0,
				'unitPrice' => 3.0,
				'price' => 12.0,
				'netPriceExcludingVat' => 12.0,
				'netPriceIncludingVat' => 12.66,
				'organic' => \selling\Item::NO,
				'qualities' => new \Set(),
				'status' => $status,
				'deliveredAt' => $deliveredAt,
			]);

			\selling\Item::model()->insert($eItem);

		}

	}

	/**
	 * Les clés des blocs cachés que les ventes posées remplissent, sur chaque vue de « Produits les plus vendus »,
	 * et la réponse de `isSelling()`, gardée par structure pour le processus.
	 */
	private function forgetSales(): void {

		$eUser = new \user\User(['id' => self::USER]);

		\Cache::redis()->delete(DashboardLib::getCacheKey('selling-bilan', $this->eStructure, $eUser));

		foreach([NULL, ...DashboardLib::getBlocks()['selling-top']['views']] as $focus) {
			\Cache::redis()->delete(DashboardLib::getCacheKey('selling-top', $this->eStructure, $eUser, $focus));
		}

		new \ReflectionProperty(\selling\DashboardLib::class, 'selling')->setValue(NULL, []);

	}

	/**
	 * Fait paraître une nouvelle du blog, posée au cache que `DashboardLib::loadData()` lit, comme
	 * `speakBilan()` : le blog réel change chaque semaine. `finalize()` retire la clé.
	 */
	private function announce(): void {
		\Cache::redis()->set(DashboardLib::getCacheKey('website-news', $this->eStructure, \user\ConnectionLib::getOnline()), ['data' => ['url' => \website\WebsiteSetting::BLOG_URL, 'news' => [['id' => 1, 'title' => 'Une nouvelle', 'url' => \website\WebsiteSetting::BLOG_URL.'#news-1', 'external' => TRUE, 'publishedAt' => '2026-10-11 10:00:00', 'xyz' => NULL, 'xyzVersion' => NULL, 'intro' => NULL]]]], 300);
	}

	/** Les instructions d'une réponse de `view/preference.v.php`, rendues sur les données de l'action. */
	private function renderInstructions(string $name, \ViewAction $action): string {

		$view = $this->getView('dashboard/preference', $name);
		$template = new \AjaxTemplate();
		$template->setData(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action));

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $template->getData(), $template);

		return json_encode($template->formatInstructions(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	}

	/**
	 * Les nouvelles du blog ne se règlent plus (L46) : le réglage ne les offre pas, le geste d'un bloc
	 * les refuse sous le nom de leur emplacement comme sous un univers, et une ligne `hidden` écrite
	 * quand elles se réglaient ne les cache plus.
	 */
	public function testTheNewsAreNotSet(): void {

		$this->assertEquals(['sections'], array_keys(DashboardLib::loadChoices($this->eStructure)), "le réglage ne les offre pas");

		foreach([[DashboardSetting::NEWS, 'website-news'], ['commercialisation', 'website-news']] as [$scope, $name]) {

			$action = $this->runPage('dashboard/preference:doUpdateHidden', ['id' => self::STRUCTURE, 'scope' => $scope, 'name' => $name, 'hidden' => 1]);

			$this->assertTrue($action instanceof \NotExpectedAction, $name.' sous '.$scope.' est refusé : '.get_class($action));

		}

		$this->assertEquals([], PreferenceLib::getByMember($this->eStructure), "rien n'est écrit");

		$this->announce();

		// La ligne qu'un membre a pu écrire avant L46, posée sans `build()` : `Preference::properties()`
		// refuse désormais ce nom, l'emplacement ne se réglant plus, et c'est précisément cette ligne
		// d'avant que le cas éprouve.
		$ePreference = new Preference([
			'user' => \user\ConnectionLib::getOnline(),
			'structure' => $this->eStructure,
			'name' => 'website-news',
			'hidden' => TRUE
		]);

		Preference::model()->insert($ePreference);

		$this->assertEquals(['website-news'], array_keys(DashboardLib::loadNews($this->eStructure)), "la ligne n'est plus lue, les nouvelles restent");
		$this->assertTrue(DashboardLib::hasNews($this->eStructure), "l'entrée « Les nouveautés » reste");

	}

	/** Un membre sans aucun droit de gestion voit les nouvelles du blog : elles ne disent rien de la structure. */
	public function testAMemberWithoutRightsSeesTheNews(): void {

		$this->connectAs(self::USER_OTHER, manager: FALSE);

		$this->announce();

		$this->assertEquals(['website-news'], array_keys(DashboardLib::loadNews($this->eStructure)), "le panneau les lui montre");

	}

	/**
	 * Le réglage d'un membre ne se voit pas chez un autre, dans la même structure. C'est la propriété
	 * que `whereUser()` tient sur chaque requête du Lib, et le seul endroit où son absence se verrait.
	 */
	public function testOneMemberDoesNotSeeAnother(): void {

		PreferenceLib::updateHidden($this->eStructure, 'selling-unpaid', TRUE);

		$this->connectAs(self::USER_OTHER);

		$this->assertEquals([], PreferenceLib::getByMember($this->eStructure), "le second membre ne voit rien du premier");
		$this->assertEquals(TRUE, DashboardLib::loadChoices($this->eStructure)['sections']['commercialisation']['selling-unpaid']['chosen'], "et son accueil garde le bloc que le premier a éteint");

		$this->connectAs(self::USER);

		$this->assertEquals(TRUE, PreferenceLib::getByMember($this->eStructure)['selling-unpaid']['hidden'], "le premier retrouve son réglage");

	}

	/**
	 * Un membre qui quitte la structure n'y laisse aucun réglage. L'assertion éprouve
	 * `PreferenceLib::deleteByUserAndStructure()`, que `MemberLib::deleteInternal()` appelle.
	 */
	public function testLeavingTheStructureErasesTheSettings(): void {

		PreferenceLib::updateHidden($this->eStructure, 'selling-unpaid', TRUE);
		PreferenceLib::updateHidden($this->eStructure, 'selling-drafts', TRUE);

		$this->assertEquals(2, count(PreferenceLib::getByMember($this->eStructure)), "deux réglages posés");

		PreferenceLib::deleteByUserAndStructure(new \user\User(['id' => self::USER]), $this->eStructure);

		$this->assertEquals([], PreferenceLib::getByMember($this->eStructure), "le départ du membre efface ses réglages");

		PreferenceColumnLib::updateTitle($this->eStructure, DashboardSetting::REVIEW, 'Ma semaine');
		PreferenceLib::deleteByUserAndStructure(new \user\User(['id' => self::USER]), $this->eStructure);

		$this->assertEquals([], PreferenceColumnLib::getByMember($this->eStructure), "et les noms de ses colonnes");

	}

	/**
	 * Écrire son réglage demande d'être le propriétaire de la ligne **et** de pouvoir ouvrir la
	 * structure : les deux questions de `canWrite()`, que les quatre routes du panneau font poser par
	 * `ModulePage`. Sans la seconde, l'identifiant de structure venant du formulaire suffirait à régler
	 * son accueil dans n'importe quelle structure.
	 */
	public function testWriteNeedsBothTheRowAndTheStructure(): void {

		$ePreference = new Preference([
			'user' => \user\ConnectionLib::getOnline(),
			'structure' => $this->eStructure
		]);

		$this->assertEquals(TRUE, $ePreference->canWrite(), "le membre connecté écrit son réglage sur une structure qu'il lit");

		$ePreferenceOther = new Preference([
			'user' => new \user\User(['id' => self::USER_OTHER]),
			'structure' => $this->eStructure
		]);

		$this->assertEquals(FALSE, $ePreferenceOther->canWrite(), "il n'écrit pas le réglage d'un autre membre");

	}

	/**
	 * En réglage, un bloc éteint garde sa place, réduit à son cadre (L43) : l'accueil ne le montre plus,
	 * le réglage le montre sans sa donnée et sans pied.
	 */
	public function testTheSettingKeepsAnOffBlockAsAFrame(): void {

		if($this->assertDecorPresent(array_key_exists('selling-unpaid', DashboardLib::load($this->eStructure, setting: TRUE)), 'le réglage offre les factures impayées') === FALSE) {
			return;
		}

		PreferenceLib::updateHidden($this->eStructure, 'selling-unpaid', TRUE);

		$this->assertFalse(array_key_exists('selling-unpaid', DashboardLib::load($this->eStructure)), "l'accueil ne le montre plus");

		$entry = DashboardLib::load($this->eStructure, setting: TRUE)['selling-unpaid'];

		$this->assertEquals([FALSE, TRUE, NULL, NULL], [$entry['chosen'], $entry['frame'], $entry['data'], $entry['url']], "le réglage le rend en cadre éteint");

		$block = new DashboardUi()->getBlock($this->eStructure, 'selling-unpaid', $entry, 'commercialisation', $entry['column']);

		$this->assertTrue(str_contains($block, 'dashboard-block-off'), "le cadre s'estompe");
		$this->assertFalse(str_contains($block, 'href=""'), "le cadre n'a pas de pied, faute d'adresse");
		$this->assertFalse(str_contains($block, 'data-sort-id'), "un bloc éteint ne prend pas de rang");

	}

	/** Un bloc éteint ne paie que la lecture des préférences : le réglage ne lit pas ce qu'on a choisi de ne pas voir. */
	public function testAnOffBlockReadsNoData(): void {

		PreferenceLib::updateHidden($this->eStructure, 'selling-unpaid', TRUE);

		// Le droit du bloc lit `structureFeature` une fois par structure et par processus
		// (`ConfLib::getByStructure()`) : lue d'abord, elle ne pèse plus sur le compte, qui ne mesure que
		// ce que le cadre ajoute aux préférences.
		$this->eStructure->conf(\structure\Feature::class);

		$this->assertEquals(
			$this->countQueries(fn() => PreferenceLib::getByMember($this->eStructure)),
			$this->countQueries(fn() => DashboardLib::loadSetting($this->eStructure, 'selling-unpaid')),
			"le cadre d'un bloc éteint ne lit que les préférences"
		);

	}

	/**
	 * L'accueil lit les réglages du membre une fois et les donne aux blocs comme aux pièces du poste
	 * (`dashboard.p.php`) : ni l'un ni l'autre ne les relit, et chacun rend ce qu'il rendait en les lisant.
	 */
	public function testTheBoardReadsThePreferencesOnce(): void {

		PreferenceLib::updateHidden($this->eStructure, 'selling-unpaid', TRUE);

		$slots = [DashboardSetting::WEATHER, DashboardSetting::QUEUE];

		// Le premier passage remplit ce que le processus garde (déclarations, droits, caches des blocs), que la mesure ne
		// compte pas
		$blocks = DashboardLib::load($this->eStructure);
		$contributions = DashboardLib::loadContributions($this->eStructure, slots: $slots);

		$preferences = PreferenceLib::getByMember($this->eStructure);

		$queriesRead = $this->countQueries(function() use($slots) {
			DashboardLib::load($this->eStructure);
			DashboardLib::loadContributions($this->eStructure, slots: $slots);
		});

		$queriesGiven = $this->countQueries(function() use($slots, $preferences) {
			DashboardLib::load($this->eStructure, preferences: $preferences);
			DashboardLib::loadContributions($this->eStructure, slots: $slots, preferences: $preferences);
		});

		$this->assertEquals($queriesRead - 2, $queriesGiven, "les réglages donnés ne se relisent ni pour les blocs ni pour le poste");
		$this->assertEquals(array_keys($blocks), array_keys(DashboardLib::load($this->eStructure, preferences: $preferences)), "les mêmes blocs, dans le même ordre");
		$this->assertFalse(array_key_exists('selling-unpaid', DashboardLib::load($this->eStructure, preferences: $preferences)), "le bloc éteint reste éteint");
		$this->assertEquals($contributions, DashboardLib::loadContributions($this->eStructure, slots: $slots, preferences: $preferences), "les mêmes pièces du poste");

	}

	/**
	 * La réponse à une écriture de l'accueil (`HomeLib::getChange()`) recharge un bloc après l'autre : chacun reçoit les
	 * réglages lus une fois au lieu de les relire.
	 */
	public function testABlockReadsThePreferencesGiven(): void {

		$block = array_key_first(DashboardLib::load($this->eStructure));

		// Le premier passage remplit ce que le processus garde, que la mesure ne compte pas
		$entry = DashboardLib::loadBlock($this->eStructure, $block);

		$preferences = PreferenceLib::getByMember($this->eStructure);

		$queriesRead = $this->countQueries(fn() => DashboardLib::loadBlock($this->eStructure, $block));
		$queriesGiven = $this->countQueries(fn() => DashboardLib::loadBlock($this->eStructure, $block, preferences: $preferences));

		$this->assertEquals($queriesRead - 1, $queriesGiven, "les réglages donnés ne se relisent pas");
		$this->assertEquals($entry, DashboardLib::loadBlock($this->eStructure, $block, preferences: $preferences), "le même bloc");

	}

	/**
	 * L'accueil ordinaire ne porte aucun contrôle du réglage, et le réglage les porte tous : poignées,
	 * étages rangeables, interrupteurs, barre.
	 */
	public function testOnlyTheSettingCarriesTheControls(): void {

		$dashboardUi = new DashboardUi();
		$today = DashboardLib::getToday();

		$board = $dashboardUi->getBoard($this->eStructure, DashboardLib::load($this->eStructure), DashboardLib::loadContributions($this->eStructure), DashboardLib::getQueue($this->eStructure, []), $today);

		foreach(['data-sort-url', 'util-drag-handle', PreferenceUi::ACTION_HIDDEN, 'batch-group-mode'] as $control) {
			$this->assertFalse(str_contains($board, $control), "l'accueil ne porte pas ".$control);
		}

		$blocks = DashboardLib::load($this->eStructure, setting: TRUE);
		$contributions = DashboardLib::loadContributions($this->eStructure, slots: [DashboardSetting::QUEUE]);
		$setting = $dashboardUi->getBoard($this->eStructure, $blocks, $contributions, DashboardLib::getQueue($this->eStructure, [], setting: TRUE), $today, TRUE);

		foreach(['data-sort-url', 'util-drag-handle', PreferenceUi::ACTION_HIDDEN, 'batch-group-mode'] as $control) {
			$this->assertTrue(str_contains($setting, $control), "le réglage porte ".$control);
		}

	}

	/**
	 * La route d'un bloc lourd, appelée depuis le réglage, rend son cadre au lieu de le retirer : sans
	 * lui, un bloc lourd éteint disparaîtrait du réglage et ne se rallumerait plus.
	 */
	public function testTheHeavyRouteKeepsTheFrameInSetting(): void {

		$heavy = NULL;

		foreach(DashboardLib::load($this->eStructure, setting: TRUE) as $name => $entry) {
			if($entry['declaration']['cost'] === DashboardSetting::HEAVY) {
				$heavy = $name;
				break;
			}
		}

		if($this->assertDecorPresent($heavy !== NULL, 'la structure #'.self::STRUCTURE.' offre un bloc lourd') === FALSE) {
			return;
		}

		PreferenceLib::updateHidden($this->eStructure, $heavy, TRUE);

		$this->assertEquals(NULL, DashboardLib::loadBlock($this->eStructure, $heavy), "hors réglage, la route retire le bloc éteint");
		$this->assertTrue(DashboardLib::loadBlock($this->eStructure, $heavy, setting: TRUE)['frame'], "en réglage, elle rend son cadre");

	}

	/**
	 * Le cadre du réglage ne passe pas le droit : un bloc lourd que la structure ne s'offre pas reste
	 * retiré, sinon `?setting=1` montrerait son titre à qui ne le voit pas. Le décor offre tout : la
	 * fonctionnalité que le bloc suppose s'éteint le temps du test.
	 */
	public function testTheHeavyRouteRefusesAnUnofferedBlockInSetting(): void {

		$unoffered = NULL;

		foreach(DashboardLib::getBlocks() as $name => $declaration) {
			if($declaration['cost'] === DashboardSetting::HEAVY and $declaration['feature'] !== NULL) {
				$unoffered = $name;
				break;
			}
		}

		if($this->assertDecorPresent($unoffered !== NULL, 'un bloc lourd qui suppose une fonctionnalité') === FALSE) {
			return;
		}

		$this->eStructure->conf(\structure\Feature::class)[DashboardLib::getBlocks()[$unoffered]['feature']] = FALSE;

		$this->assertEquals(NULL, DashboardLib::loadBlock($this->eStructure, $unoffered, setting: TRUE), "en réglage, un bloc non offert reste retiré");

		\structure\FeatureLib::forget($this->eStructure);

	}

	/**
	 * Le geste d'un bloc répond par le bloc seul : éteint, il revient en cadre, rallumé, en bloc. Les autres
	 * blocs de son univers éteints ne changent rien à la réponse.
	 */
	public function testTheHiddenActionAnswersWithTheBlock(): void {

		$section = 'commercialisation';
		$sections = DashboardLib::loadChoices($this->eStructure)['sections'];

		if($this->assertDecorPresent(array_key_exists($section, $sections) and array_key_exists('selling-unpaid', $sections[$section]), 'la structure #'.self::STRUCTURE.' offre les factures impayées') === FALSE) {
			return;
		}

		$blocks = array_keys($sections[$section]);

		foreach(array_diff($blocks, ['selling-unpaid']) as $block) {
			PreferenceLib::updateHidden($this->eStructure, $block, TRUE);
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data');

		$action = $this->runPage('dashboard/preference:doUpdateHidden', ['id' => self::STRUCTURE, 'scope' => $section, 'name' => 'selling-unpaid', 'hidden' => 1]);

		$this->assertTrue($action instanceof \ViewAction, "le geste aboutit : ".get_class($action));
		$this->assertEquals([FALSE, TRUE], [$data->getValue($action)->entry['chosen'], $data->getValue($action)->entry['frame']], "le dernier bloc éteint revient en cadre");
		$this->assertEquals(1, count(json_decode($this->renderInstructions('doUpdateHidden', $action), TRUE)), "une seule instruction, sur le bloc");

		$action = $this->runPage('dashboard/preference:doUpdateHidden', ['id' => self::STRUCTURE, 'scope' => $section, 'name' => 'selling-unpaid', 'hidden' => 0]);

		$this->assertEquals(TRUE, $data->getValue($action)->entry['chosen'], "le rallumer le rallume");

	}

	/**
	 * La vue choisie dans le menu du titre se garde pour ce membre (L151) : le bloc relu sans centrage
	 * se centre sur elle, un centrage demandé passe devant. Seule une vue que le bloc déclare s'écrit.
	 */
	public function testTheChosenViewIsKept(): void {
		$this->withSales(fn() => $this->playTheChosenViewIsKept());
	}

	private function playTheChosenViewIsKept(): void {

		$views = DashboardLib::getBlocks()['selling-top']['views'];

		$this->assertRefused('Preference::view.check', fn() => PreferenceLib::updateView($this->eStructure, 'selling-top', 'nowhere'));
		$this->assertRefused('Preference::view.check', fn() => PreferenceLib::updateView($this->eStructure, 'selling-unpaid', $views[1]));
		$this->assertEquals([], PreferenceLib::getByMember($this->eStructure), "rien n'est écrit");

		// Le geste ne vaut que pour un bloc que le membre voit, et ce bloc ne se voit qu'après des ventes.
		if($this->assertDecorPresent(DashboardLib::loadBlock($this->eStructure, 'selling-top') !== NULL, 'la structure #'.self::STRUCTURE.' a vendu cette année') === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data');

		$action = $this->runPage('dashboard/preference:doUpdateView', ['id' => self::STRUCTURE, 'name' => 'selling-top', 'view' => $views[1]]);

		$this->assertTrue($action instanceof \ViewAction, "le geste aboutit : ".get_class($action));
		$this->assertEquals($views[1], PreferenceLib::getByMember($this->eStructure)['selling-top']['view']);
		$this->assertEquals(1, count(json_decode($this->renderInstructions('doUpdateView', $action), TRUE)), "une seule instruction, sur le bloc");

		$this->assertEquals($views[1], DashboardLib::loadBlock($this->eStructure, 'selling-top')['data']['view'], "relu sans centrage, le bloc se centre sur la vue gardée");
		$this->assertEquals($views[0], DashboardLib::loadBlock($this->eStructure, 'selling-top', $views[0])['data']['view'], "un centrage demandé passe devant");
		$this->assertEquals($views[1], $data->getValue($action)->entry['data']['view'], "l'action rend le bloc lu sur la vue choisie");

	}

	/**
	 * Un geste refusé par le fail qu'`Alert.u.php` traduit. Le `FailWatch` du geste se conclut par
	 * `validate()`, qui lève une `FailAction` (`testUnknownNameIsRefused`).
	 */
	private function assertRefused(string $fail, \Closure $write): void {

		$fw = new \FailWatch();

		$raised = FALSE;

		try {
			$write();
		} catch(\FailAction) {
			$raised = TRUE;
		}

		$this->assertEquals(TRUE, $raised, $fail.' lève');
		$this->assertEquals(TRUE, $fw->has($fail), "le refus porte ".$fail.", ".json_encode($fw->get()));

	}

	/** Exécute la vraie page et rend ce qu'elle lève. */
	private function runPage(string $page, array $post): \Throwable {

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_POST = $post;
		$_REQUEST = $_POST;

		try {
			\Page::execute($getPages->invoke(NULL, $page), new \stdClass());
		} catch(\Throwable $e) {
			return $e;
		} finally {
			$_POST = [];
			$_REQUEST = [];
			$method->setValue(NULL, $methodBefore);
		}

		return new \LogicException('l\'action '.$page.' n\'a rien levé');

	}

	/**
	 * L'utilisateur connecté du processus, et son appartenance à la structure de référence.
	 *
	 * Un utilisateur fictif n'est membre de rien, donc tous les `can*()` répondraient comme pour un
	 * visiteur et `loadChoices()` ne rendrait aucun univers : c'est le piège que `.claude/recette/lecteur.php`
	 * décrit, une sonde qui répond avec aplomb à une autre question. L'appartenance s'injecte donc dans
	 * le cache de `MemberLib`, sur la forme de `structure/test/AccessSection.t.php`, avec un rôle
	 * complet : ce fichier éprouve la préférence et non le filtrage par les droits, qui est à
	 * `AccessSection` et à `DashboardLib::isAllowed()`.
	 *
	 * `$manager` à faux donne le rôle le plus pauvre qu'un membre puisse porter, sans aucun droit de
	 * gestion : ce que voit tout membre se prouve sous lui.
	 */
	private function connectAs(int $userId, bool $manager = TRUE): void {

		$eUser = new \user\User(['id' => $userId]);

		\user\ConnectionLib::setOnline($eUser);

		// Les vues d'un membre neuf, celles du schéma : le rendu d'un bloc en lit (l'adresse de son pied
		// suit la vue des clients, par exemple), et une vue absente lèverait au rendu de l'accueil.
		$views = [];

		foreach(\structure\Member::model()->getProperties() as $property) {
			if(str_starts_with($property, 'view')) {
				$views[$property] = \structure\Member::model()->getDefaultValue($property);
			}
		}

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'viewSellingSales' => \structure\Member::SALE,
			'role' => new \structure\Role([
				'admin' => $manager,
				'accounting' => $manager ? \structure\Role::FULL : \structure\Role::DENIED,
				'accountingAnalyze' => $manager,
				'selling' => $manager,
				'planning' => $manager ? \structure\Role::FULL : \structure\Role::DENIED,
				'productionAnalyze' => $manager,
				'productionObserve' => $manager,
				'commercialisationAnalyze' => $manager,
			]),
		] + $views);

		// L'appartenance remplace celle que l'utilisateur portait : le même utilisateur change de rôle d'une
		// méthode à l'autre, et un `+` garderait le premier rôle injecté.
		$property = self::getMemberCache();
		$cMember = $property->getValue();
		$cMember[$eUser['id']] = new \Collection([$this->eStructure['id'] => $eMember]);
		$property->setValue(NULL, $cMember);

	}

	private static function getMemberCache(): \ReflectionProperty {

		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');

	}

	/**
	 * Les lignes d'un utilisateur fictif, effacées sans passer par le Lib : `deleteByUserAndStructure()`
	 * lit l'utilisateur connecté pour ses bornes, et le ménage doit pouvoir tourner quel qu'il soit.
	 * C'est un fichier de test, donc hors du chemin d'écriture du produit (.claude/rules/code.md, « Validation »).
	 */
	private function forget(int $userId): void {

		$cPreference = Preference::model()
			->select('id')
			->whereUser($userId)
			->whereStructure($this->eStructure)
			->getCollection();

		foreach($cPreference as $ePreference) {
			PreferenceLib::delete($ePreference);
		}

		PreferenceColumnLib::deleteByUserAndStructure(new \user\User(['id' => $userId]), $this->eStructure);

	}

}
?>
