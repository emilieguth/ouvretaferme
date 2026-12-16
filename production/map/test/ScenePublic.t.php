<?php
namespace map;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * La page publique de la scène 3D : son ouverture et sa fermeture (`ConfigurationLib::openScene()`, `closeScene()`, les actions
 * `doOpenScene` et `doCloseScene`), ce qu'elle montre au visiteur (`SceneLib::getForPublic()`) et ses deux routes sans compte
 * (`page/public.p.php`).
 *
 * Ce qui s'y prouve :
 * 1. ouvrir tire un jeton, rouvrir garde celui qui est en base, fermer l'efface, et la page rouverte prend un jeton neuf sous
 *    lequel l'ancien ne retrouve rien ;
 * 2. seul qui gère la structure ouvre et ferme sa page, et seulement la sienne, drapeau ouvert ;
 * 3. le visiteur ne reçoit ni l'équipe, ni les noms saisis, ni les quantités récoltées : chaque récolte devient sa part de la
 *    série, et les parts d'une série font 1 ;
 * 4. un jeton inconnu, mal formé ou refermé, une structure close et un plan sans parcelle tracée rendent le même écran ;
 * 5. le modèle importé se sert sous le jeton pour un envoi de la structure seulement, et plus du tout la page refermée ;
 * 6. la scène s'ouvre à la semaine du jour pour l'année en cours, et au début de toute autre saison : le 1er janvier quand sa
 *    semaine 1 le porte, sinon le lundi de cette semaine (`SceneLib::getWeekOpen()`, `getDayOpen()`), règle que la page publique
 *    partage avec /plan-3d et /series-3d.
 *
 * Le décor est celui de `series\SeriesFixtureTest` sur la structure `FixtureLib::F1`, monté dans la transaction de chaque
 * méthode. Le code HTTP 404 de l'écran fermé ne se lit pas en ligne de commande, où `header()` n'écrit rien : il s'éprouve par
 * curl sans cookie.
 *
 * Lancement : dev/test package=map file=ScenePublic
 */
class ScenePublicTest extends \series\SeriesFixtureTest {

	use \structure\StructureConnectionFixture;

	const ADMIN = 'decor.f1.admin@example.org';
	const PLANNING = 'decor.f1.planning@example.org';

	private \user\User $eUserInitial;
	private \Closure $scenePublicInitial;

	/** Les fichiers de modèle écrits par une méthode, que la transaction annulée ne retire pas. */
	private array $files = [];

	/**
	 * La base `structure_<id>` de la structure du décor, qui porte ses séries, s'ouvre sans être migrée, ce que ferait
	 * l'`init()` hérité.
	 */
	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.static::STRUCTURE.' introuvable : sème le décor par structure/configure/fixtureAi write=1');
		}

		\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);

	}

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->scenePublicInitial = MapSetting::$scenePublicEnabled;
		$this->files = [];

		MapSetting::$scenePublicEnabled = fn(\structure\Structure $eStructure): bool => TRUE;

		\user\ConnectionLib::setOnline($this->getUser(self::ADMIN));

		$this->setClock(\Clock::year().'-06-15 10:00:00');

	}

	public function tearDown(): void {

		parent::tearDown();

		MapSetting::$scenePublicEnabled = $this->scenePublicInitial;
		\user\ConnectionLib::setOnline($this->eUserInitial);

		foreach($this->files as $file) {
			if(is_file($file)) {
				unlink($file);
			}
		}

	}

	public function testOpenAndClose(): void {

		$eConfiguration = $this->getConfiguration();

		$this->assertEquals(NULL, $eConfiguration['sceneToken'], 'la page de la structure du décor est fermée au départ');

		ConfigurationLib::openScene($eConfiguration);

		$token = $eConfiguration['sceneToken'];

		$this->assertEquals(30, strlen($token), 'un jeton de 30 caractères');
		$this->assertTrue(ctype_xdigit($token), 'un jeton hexadécimal');
		$this->assertEquals($token, $this->getConfiguration()['sceneToken'], 'le jeton écrit en base');
		$this->assertEquals($eConfiguration['id'], ConfigurationLib::getBySceneToken($this->eStructure, $token)['id'], 'le jeton retrouve sa configuration');

		// Deux ouvertures croisées : la seconde lit sous verrou le jeton que la première a écrit, et le garde
		$eConfigurationStale = $this->getConfiguration();
		$eConfigurationStale['sceneToken'] = NULL;

		ConfigurationLib::openScene($eConfigurationStale);

		$this->assertEquals($token, $eConfigurationStale['sceneToken'], 'une seconde ouverture reprend le jeton en base');
		$this->assertEquals($token, $this->getConfiguration()['sceneToken'], 'et ne le remplace pas');

		ConfigurationLib::closeScene($eConfiguration);

		$this->assertEquals(NULL, $this->getConfiguration()['sceneToken'], 'fermer efface le jeton');
		$this->assertTrue(ConfigurationLib::getBySceneToken($this->eStructure, $token)->empty(), 'le jeton effacé ne retrouve rien');

		ConfigurationLib::openScene($eConfiguration);

		$this->assertDiffer($token, $eConfiguration['sceneToken'], 'rouverte, la page prend un jeton neuf');
		$this->assertTrue(ConfigurationLib::getBySceneToken($this->eStructure, $token)->empty(), 'sous lequel l\'ancien ne retrouve toujours rien');

		foreach(['', 'abc', str_repeat('g', 30), strtoupper($eConfiguration['sceneToken']).'0'] as $tokenMalformed) {
			$this->assertTrue(ConfigurationLib::getBySceneToken($this->eStructure, $tokenMalformed)->empty(), 'un jeton mal formé ne va pas jusqu\'à la base : '.$tokenMalformed);
		}

	}

	public function testActions(): void {

		$eConfiguration = $this->getConfiguration();

		$this->assertDiffer(':share', $this->describe($this->post($this->getUser(self::PLANNING), 'doOpenScene', $eConfiguration)), 'un membre qui ne gère pas la structure n\'ouvre pas sa page');
		$this->assertEquals(NULL, $this->getConfiguration()['sceneToken'], 'et rien ne s\'écrit');

		$this->assertEquals(':share', $this->describe($this->post($this->getUser(self::ADMIN), 'doOpenScene', $eConfiguration)), 'qui gère la structure ouvre sa page');
		$this->assertTrue($this->getConfiguration()['sceneToken'] !== NULL, 'le jeton est écrit');

		$this->assertDiffer(':share', $this->describe($this->post($this->getUser(self::ADMIN), 'doOpenScene', $eConfiguration)), 'une page ouverte ne s\'ouvre pas une seconde fois');
		$this->assertDiffer(':share', $this->describe($this->post($this->getUser(self::PLANNING), 'doCloseScene', $eConfiguration)), 'un membre qui ne gère pas la structure ne ferme pas sa page');
		$this->assertTrue($this->getConfiguration()['sceneToken'] !== NULL, 'qui reste ouverte');

		$this->assertEquals(':share', $this->describe($this->post($this->getUser(self::ADMIN), 'doCloseScene', $eConfiguration)), 'qui gère la structure ferme sa page');
		$this->assertEquals(NULL, $this->getConfiguration()['sceneToken'], 'le jeton est effacé');
		$this->assertDiffer(':share', $this->describe($this->post($this->getUser(self::ADMIN), 'doCloseScene', $eConfiguration)), 'une page fermée ne se ferme pas une seconde fois');

		MapSetting::$scenePublicEnabled = fn(\structure\Structure $eStructure): bool => FALSE;

		$this->assertDiffer(':share', $this->describe($this->post($this->getUser(self::ADMIN), 'doOpenScene', $eConfiguration)), 'drapeau fermé, la page ne s\'ouvre pas');
		$this->assertEquals(NULL, $this->getConfiguration()['sceneToken'], 'et rien ne s\'écrit');
		$this->assertFalse($this->getConfiguration()->assertShareScene(), 'drapeau fermé, le bouton Partager ne s\'affiche pas');

		MapSetting::$scenePublicEnabled = fn(\structure\Structure $eStructure): bool => TRUE;
		$this->post($this->getUser(self::ADMIN), 'doOpenScene', $eConfiguration);
		MapSetting::$scenePublicEnabled = fn(\structure\Structure $eStructure): bool => FALSE;

		// L'adresse que poste l'interrupteur est le contrat éprouvé ici et plus bas : c'est elle qui fermerait ou ouvrirait la page
		$this->assertTrue(str_contains(new ScenePublicUi()->getShare($this->getConfiguration()), 'configuration:doCloseScene'), 'drapeau fermé, la carte propose encore de fermer une page ouverte');

		$this->assertEquals(':share', $this->describe($this->post($this->getUser(self::ADMIN), 'doCloseScene', $eConfiguration)), 'drapeau fermé, une page ouverte avant se ferme encore');
		$this->assertEquals(NULL, $this->getConfiguration()['sceneToken'], 'et son jeton est effacé');

		$this->assertFalse(str_contains(new ScenePublicUi()->getShare($this->getConfiguration()), 'configuration:doOpenScene'), 'drapeau fermé, la carte ne propose plus d\'ouvrir la page');

		MapSetting::$scenePublicEnabled = fn(\structure\Structure $eStructure): bool => TRUE;

		$this->assertTrue(str_contains(new ScenePublicUi()->getShare($this->getConfiguration()), 'configuration:doOpenScene'), 'drapeau ouvert, elle le propose');

	}

	public function testActionsOnAnotherStructure(): void {

		// La configuration d'une autre structure vit dans la base de celle-ci
		$cStructureForeign = new \Collection([\structure\StructureLib::getById(\structure\FixtureLib::F2)]);

		$eConfigurationForeign = \structure\StructureLib::runByStructures($cStructureForeign, fn() => Configuration::model()
			->select(Configuration::getSelection())
			->whereSceneToken(NULL)
			->sort(['id' => SORT_ASC])
			->get())[\structure\FixtureLib::F2];

		if($this->assertDecorPresent($eConfigurationForeign->notEmpty(), 'la configuration fermée d\'une autre structure que la '.static::STRUCTURE) === FALSE) {
			return;
		}

		$this->assertDiffer(':share', $this->describe($this->post($this->getUser(self::ADMIN), 'doOpenScene', $eConfigurationForeign)), 'qui gère une structure n\'ouvre pas la page d\'une autre');

		$sceneToken = \structure\StructureLib::runByStructures($cStructureForeign, fn() => Configuration::model()
			->whereId($eConfigurationForeign)
			->getValue('sceneToken'))[\structure\FixtureLib::F2];

		$this->assertEquals(NULL, $sceneToken, 'et rien ne s\'écrit chez elle');

	}

	public function testContent(): void {

		if($this->requirePlan() === FALSE) {
			return;
		}

		$eSeries = $this->createSeriesPlaced('Série du jardin de Anatole');
		$eSeriesOther = $this->createSeriesPlaced('Série du voisin');

		$ePlant = $this->createPlant();
		$eCultivation = $this->createCultivation($eSeries, $ePlant);
		$this->createSlice($eCultivation, $this->createVariety($ePlant));

		$eCultivationOther = $this->createCultivation($eSeriesOther, $this->createPlant());

		$date = \Clock::year().'-06-10';

		$this->createHarvest($this->createTaskHarvest($eCultivation, toWeek($date), $date), 30.0, $date);
		$this->createHarvest($this->createTaskHarvest($eCultivation, toWeek($date), $date), 10.0, $date);
		$this->createHarvest($this->createTaskHarvest($eCultivationOther, toWeek($date), $date), 4.0, $date);

		$eDecorUpload = $this->createUpload($this->eStructure);
		$eDecorUploadLoose = $this->createUpload($this->eStructure, posed: FALSE);

		$eConfiguration = $this->getConfiguration();
		ConfigurationLib::openScene($eConfiguration);

		$sceneMember = SceneLib::getByStructure($this->eStructure, \Clock::year());
		$scene = SceneLib::getForPublic($this->getConfiguration(), \Clock::year());

		$this->assertTrue(in_array('Série du jardin de Anatole', array_column($sceneMember['series'], 'name'), TRUE), 'le membre lit le nom de la série');
		$this->assertTrue(count(array_merge(...array_map(fn(array $series) => array_merge(...array_column($series['cultivations'], 'varieties')), $sceneMember['series']))) > 0, 'et ses variétés');

		$this->assertEquals([], $scene['crew'], 'aucune présence de l\'équipe');
		$this->assertEquals([], $scene['team'], 'aucun avatar de l\'équipe');
		$this->assertEquals($this->eStructure['name'], $scene['name'], 'le nom de la structure reste, c\'est le titre de la page');
		$this->assertEquals($sceneMember['center'], $scene['center'], 'la position reste');

		foreach(['zones', 'plots', 'beds', 'series', 'layers', 'buildings', 'objects'] as $key) {

			$this->assertEquals(count($sceneMember[$key]), count($scene[$key]), 'autant de lignes dans '.$key);
			$this->assertEquals([], array_values(array_filter(array_column($scene[$key], 'name'), fn($name) => $name !== NULL)), 'aucun nom saisi dans '.$key);

		}

		$this->assertTrue(count($scene['series']) >= 2, 'les deux séries du cas sont dans la scène');

		foreach($scene['series'] as $series) {
			$this->assertEquals([], array_values(array_filter(array_column($series['cultivations'], 'harvested'), fn($harvested) => $harvested !== NULL)), 'aucune quantité récoltée sur une culture');
			$this->assertEquals([], array_merge(...array_column($series['cultivations'], 'varieties')), 'aucune variété sur une culture');
		}

		$plants = fn(array $scene) => array_merge(...array_map(fn(array $series) => array_column($series['cultivations'], 'plant'), $scene['series']));

		$this->assertEquals($plants($sceneMember), $plants($scene), 'l\'espèce reste, la scène l\'écrit sur la planche');

		$this->assertTrue(count($scene['actions']) > 0, 'les interventions des récoltes sont dans la scène');
		$this->assertEquals([NULL], array_values(array_unique(array_column($scene['actions'], 'name'), SORT_REGULAR)), 'aucun nom d\'intervention');
		$this->assertEquals(array_column($sceneMember['actions'], 'fqn'), array_column($scene['actions'], 'fqn'), 'la clé de l\'intervention reste, la scène la lit');

		$objects = array_column($scene['objects'], 'upload', 'id');

		$this->assertEquals(ScenePublicUi::urlModel($eConfiguration['sceneToken'], $eDecorUpload), $objects[$eDecorUpload['object']['id']]['url'], 'le modèle posé se sert par la route du jeton');
		$this->assertEquals(NULL, $objects[$eDecorUploadLoose['object']['id']], 'le modèle jamais posé n\'a pas d\'adresse');

		$tasks = array_map(fn(array $task) => array_combine($scene['columns']['tasks'], $task), $scene['tasks']);

		$this->assertTrue(count($tasks) >= 3, 'les trois récoltes du cas sont dans les tâches');
		$this->assertEquals([NULL], array_values(array_unique(array_column($tasks, 'harvest'), SORT_REGULAR)), 'aucune quantité sur une tâche');
		$this->assertEquals([NULL], array_values(array_unique(array_column($tasks, 'harvestUnit'), SORT_REGULAR)), 'aucune unité sur une tâche');

		$harvests = array_map(fn(array $harvest) => array_combine($scene['columns']['harvests'], $harvest), $scene['harvests']);

		$this->assertEquals([NULL], array_values(array_unique(array_column($harvests, 'unit'), SORT_REGULAR)), 'aucune unité de récolte');

		$shares = [];

		foreach($harvests as $harvest) {
			$shares[$harvest['series']][] = $harvest['quantity'];
		}

		$this->assertEquals([0.25, 0.75], $this->sorted($shares[$eSeries['id']]), 'chaque récolte devient sa part de la série');
		$this->assertEquals([1.0], $shares[$eSeriesOther['id']], 'la seule récolte d\'une série en est le tout');

		foreach($shares as $series => $values) {
			$this->assertEquals(1.0, round(array_sum($values), 6), 'les parts de la série '.$series.' font 1');
		}

	}

	public function testPage(): void {

		if($this->requirePlan() === FALSE) {
			return;
		}

		$eConfiguration = $this->getConfiguration();

		// Une méthode précédente a pu connecter la structure : c'est la page qui doit le faire ici
		\structure\Structure::resetConnected();

		$this->assertEquals(':closed', $this->describe($this->visit(str_repeat('a', 30))), 'un jeton inconnu rend l\'écran fermé');
		$this->assertEquals(':closed', $this->describe($this->visit('abc')), 'un jeton mal formé aussi');

		// Ouverte sous sa structure, comme l'écran du plan l'ouvre, puis la page visitée sans structure ouverte
		$this->asConnected($this->eStructure, fn() => ConfigurationLib::openScene($eConfiguration));

		$token = $eConfiguration['sceneToken'];

		MapSetting::$scenePublicEnabled = fn(\structure\Structure $eStructure): bool => FALSE;
		$this->visit($token);
		MapSetting::$scenePublicEnabled = fn(\structure\Structure $eStructure): bool => TRUE;

		$this->assertFalse(\structure\Structure::isConnected($this->eStructure), 'une page refusée ne connecte pas la base de la structure');

		$action = $this->visit($token);

		$this->assertEquals('scene', $this->describe($action), 'la page ouverte rend la scène au visiteur');
		$this->assertTrue(\structure\Structure::isConnected($this->eStructure), 'la page ouverte lit sous la connexion de la structure de la scène');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals([], $data->scene['team'], 'sans l\'équipe');
		$this->assertEquals($this->eStructure['id'], $data->eStructure['id'], 'de la structure du jeton');

		MapSetting::$scenePublicEnabled = fn(\structure\Structure $eStructure): bool => FALSE;
		$this->assertEquals(':closed', $this->describe($this->visit($token)), 'drapeau fermé, l\'écran fermé');
		MapSetting::$scenePublicEnabled = fn(\structure\Structure $eStructure): bool => TRUE;

		// La structure close se lit telle que la page la relit, sans passer par la fermeture d'une structure et ce qu'elle entraîne
		\structure\Structure::model()->update($this->eStructure, ['status' => \structure\Structure::CLOSED]);
		$this->assertEquals(':closed', $this->describe($this->visit($token)), 'une structure close rend l\'écran fermé');
		\structure\Structure::model()->update($this->eStructure, ['status' => \structure\Structure::ACTIVE]);

		$this->assertEquals('scene', $this->describe($this->visit($token)), 'la structure rouverte rend de nouveau la scène');

		ConfigurationLib::closeScene($eConfiguration);

		$this->assertEquals(':closed', $this->describe($this->visit($token)), 'la page refermée rend l\'écran fermé');

	}

	public function testOpen(): void {

		// [horloge, saison, semaine, jour du lundi (0) au dimanche (6), ce que le cas éprouve]
		$cases = [
			['2026-10-25 10:00:00', 2026, 43, 0, 'l\'année en cours s\'ouvre au lundi de la semaine du jour'],
			['2026-10-25 10:00:00', 2025, 1, 2, 'une saison passée s\'ouvre au 1er janvier, un mercredi de sa semaine 1'],
			['2027-03-10 10:00:00', 2026, 1, 3, 'une saison passée s\'ouvre au 1er janvier, un jeudi de sa semaine 1'],
			['2026-10-25 10:00:00', 2024, 1, 0, 'un 1er janvier qui est un lundi ouvre le lundi de la semaine 1'],
			['2026-10-25 10:00:00', 2027, 1, 0, 'un 1er janvier un vendredi est dans la semaine 53 d\'avant : la saison à venir s\'ouvre au lundi 4 janvier'],
			['2026-10-25 10:00:00', 2028, 1, 0, 'un 1er janvier un samedi, de même au lundi 3 janvier'],
			['2026-12-31 10:00:00', 2026, 53, 0, 'le 31 décembre d\'une année à 53 semaines ouvre l\'année en cours à sa dernière semaine'],
			['2027-01-02 10:00:00', 2027, 1, 0, 'le 2 janvier, dans la dernière semaine de l\'année d\'avant, ouvre l\'année en cours à son bord'],
		];

		foreach($cases as [$clock, $season, $week, $day, $message]) {

			$this->setClock($clock);

			$this->assertEquals([$week, $day], [SceneLib::getWeekOpen($season), SceneLib::getDayOpen($season)], $message);

		}

		$this->setClock(\Clock::year().'-06-15 10:00:00');

		if($this->requirePlan() === FALSE) {
			return;
		}

		$eConfiguration = $this->getConfiguration();
		ConfigurationLib::openScene($eConfiguration);

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->visit($eConfiguration['sceneToken']));

		$this->assertEquals([(int)\Clock::format('W'), 0], [$data->week, $data->day], 'la page publique s\'ouvre par la même règle');

	}

	public function testPageWithoutPlan(): void {

		if($this->requirePlanEmpty() === FALSE) {
			return;
		}

		// Une parcelle sans tracé ne donne pas de centre à la scène
		$this->createZone();

		$eConfiguration = $this->getConfiguration();
		ConfigurationLib::openScene($eConfiguration);

		$this->assertEquals(':closed', $this->describe($this->visit($eConfiguration['sceneToken'])), 'un plan sans parcelle tracée rend l\'écran fermé');

	}

	public function testModel(): void {

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		$eConfiguration = $this->getConfiguration();
		ConfigurationLib::openScene($eConfiguration);

		$token = $eConfiguration['sceneToken'];

		$eDecorUpload = $this->createUpload($this->eStructure);
		$eDecorUploadLoose = $this->createUpload($this->eStructure, posed: FALSE);
		// La ligne d'une autre structure dans la base du test, que le produit ne pose jamais
		$eDecorUploadForeign = $this->createUpload($this->getStructureForeign());

		$this->assertEquals(\DataAction::class, $this->describe($this->visit($token, $eDecorUpload)), 'le modèle posé d\'un envoi de la structure se sert sous le jeton');
		$this->assertEquals(':closed', $this->describe($this->visit($token, $eDecorUploadLoose)), 'pas un modèle que le décor ne pose nulle part');
		$this->assertEquals(':closed', $this->describe($this->visit($token, $eDecorUploadForeign)), 'ni celui d\'une autre structure');

		$this->assertEquals(\DataAction::class, $this->describe($this->visit($token, $this->createUpload($this->eStructure, building: TRUE))), 'le modèle d\'un bâtiment posé se sert aussi');
		$this->assertEquals(':closed', $this->describe($this->visit($token, $this->createUpload($this->eStructure, posed: FALSE, building: TRUE))), 'pas celui d\'un bâtiment jamais posé');

		// Sans DecorUploadLib, dont le retrait efface le fichier : le cas ne juge que le statut, puis le rend
		DecorUpload::model()->update($eDecorUpload, ['status' => DecorUpload::WITHDRAWN]);
		$this->assertEquals(':closed', $this->describe($this->visit($token, $eDecorUpload)), 'ni un envoi retiré');
		DecorUpload::model()->update($eDecorUpload, ['status' => DecorUpload::KEPT]);

		ConfigurationLib::closeScene($eConfiguration);

		$this->assertEquals(':closed', $this->describe($this->visit($token, $eDecorUpload)), 'la page refermée ne sert plus le modèle');

	}

	private function getUser(string $email): \user\User {
		return \user\UserLib::getByEmail($email);
	}

	private function getConfiguration(): Configuration {

		return Configuration::model()
			->select(Configuration::getSelection())
			->whereStructure($this->eStructure)
			->get();

	}

	private function requirePlanEmpty(): bool {

		return $this->assertDecorPresent(
			(
				Zone::model()->whereStructure($this->eStructure)->count() === 0 and
				\series\Series::model()->whereStructure($this->eStructure)->count() === 0
			),
			'la structure '.static::STRUCTURE.' sans parcelle ni série à elle, pour compter celles du cas'
		);

	}

	/** Un plan dont la scène a un centre : une parcelle tracée, sans quoi la page rend l'écran fermé. */
	private function requirePlan(): bool {

		if($this->requirePlanEmpty() === FALSE or $this->requireAction(ACTION_RECOLTE) === FALSE or $this->requireMember() === FALSE) {
			return FALSE;
		}

		$eZone = new Zone([
			'name' => 'Parcelle de Anatole '.uniqid(),
			'structure' => $this->eStructure,
			'area' => 10000,
			'coordinates' => [[3.0, 45.0], [3.2, 45.0], [3.2, 45.2], [3.0, 45.0]],
			'seasonFirst' => NULL,
			'seasonLast' => NULL,
		]);

		// Sans build(), qui vérifierait que le polygone posté est fermé et sans croisement : ce triangle fermé l'est, et le cas ne
		// lit que le centre qu'il donne à la scène
		ZoneLib::create($eZone);

		return TRUE;

	}

	private function createSeriesPlaced(string $name): \series\Series {

		$eSeries = $this->createSeriesBed($name);

		$this->createPlace($eSeries, $this->createBed(), 10);

		return $eSeries;

	}

	/**
	 * Un envoi montrable et son fichier, montré par un élément de la rangée Matériel ou par un bâtiment, et posé ou non dans le
	 * décor. La route ne lit que la ligne, sa pose et le fichier sous son hash.
	 *
	 * Tout s'écrit ici sans build() ni Lib : `DecorUploadLib` convertirait un binaire et l'enverrait au stockage, et le décor d'une
	 * autre structure que la connectée, témoin du cas, serait refusé par `DecorObjectLib`, `DecorBuildingLib` et `DecorLib`.
	 */
	private function createUpload(\structure\Structure $eStructure, bool $posed = TRUE, bool $building = FALSE): DecorUpload {

		$eDecorBuilding = new DecorBuilding();
		$eDecorObject = new DecorObject();

		if($building) {

			$kit = 'batiment';

			$eDecorBuilding = new DecorBuilding([
				'structure' => $eStructure,
				'type' => DecorBuilding::BUILDING,
				'name' => 'Hangar importé',
				'length' => 6.0,
				'width' => 4.0,
				'height' => 3.0,
				'settings' => [],
				'upload' => new DecorUpload()
			]);

			DecorBuilding::model()->insert($eDecorBuilding);

		} else {

			$kit = 'objet-materiel';

			$eDecorObject = new DecorObject([
				'structure' => $eStructure,
				'family' => DecorObject::OTHER,
				'name' => 'Cuve importée',
				'upload' => new DecorUpload()
			]);

			DecorObject::model()->insert($eDecorObject);

		}

		// Des deux, celui qui reste vide s'écrit NULL, comme le Lib laisse vide la colonne qui ne montre pas l'envoi
		$eDecorUpload = new DecorUpload([
			'structure' => $eStructure,
			'building' => $eDecorBuilding,
			'object' => $eDecorObject,
			// Le dernier caractère d'un hash de média en dit l'extension : `b`, le binaire converti
			'hash' => substr(md5(uniqid('', TRUE)), 0, 19).'b',
			'bakedIndex' => ['models' => []],
			'rules' => \scene\UploadLib::getRules(DecorUploadLib::PROFILE)['version'],
			'status' => DecorUpload::NEW
		]);

		DecorUpload::model()->insert($eDecorUpload);

		if($building) {
			$eDecorBuilding['upload'] = $eDecorUpload;
			DecorBuilding::model()->update($eDecorBuilding, $eDecorBuilding->extracts(['upload']));
		} else {
			$eDecorObject['upload'] = $eDecorUpload;
			DecorObject::model()->update($eDecorObject, $eDecorObject->extracts(['upload']));
		}

		if($posed) {

			$eDecor = new Decor([
				'structure' => $eStructure,
				'kit' => $kit,
				'building' => $eDecorBuilding,
				'object' => $eDecorObject,
				'coordinates' => [2.35, 48.85]
			]);

			Decor::model()->insert($eDecor);

		}

		$file = \storage\DriverLib::directory().'/'.new \media\MapDecorUploadUi()->getBasenameByHash($eDecorUpload['hash']);

		$this->files[] = $file;
		if(is_dir(dirname($file)) === FALSE) {
			mkdir(dirname($file), 0777, TRUE);
		}

		file_put_contents($file, 'glb');

		return $eDecorUpload;

	}

	private function sorted(array $values): array {

		sort($values);

		return $values;

	}

	private function post(\user\User $eUser, string $page, Configuration $eConfiguration): ?\Action {
		return $this->execute($eUser, 'POST', 'map/configuration:'.$page, ['structure' => (string)$eConfiguration['structure']['id'], 'id' => (string)$eConfiguration['id']]);
	}

	/** La page publique ou le modèle, vus par un visiteur sans compte. */
	private function visit(string $token, DecorUpload $eDecorUpload = new DecorUpload()): ?\Action {

		$request = 'ferme/'.$this->eStructure['id'].'/3d/'.$token.($eDecorUpload->empty() ? '' : '/modele/'.$eDecorUpload['id']);

		return $this->execute(new \user\User(), 'GET', $request, []);

	}

	/**
	 * Le nom de la vue qu'une page rend, ou la classe de l'action quand elle n'en rend pas.
	 */
	private function describe(?\Action $action): string {

		// La vue nommée se lit sur le chemin que la page passe à l'action, la vue par défaut n'en a pas
		if($action instanceof \ViewAction) {
			return new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action) ?? 'scene';
		}

		return ($action === NULL) ? 'aucune action' : get_class($action);

	}

	/**
	 * La page réelle, sur une requête reconstruite. Même mécanique que `DecorUploadModeration.t.php`.
	 */
	private function execute(\user\User $eUser, string $method, string $request, array $input): ?\Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = ($method === 'GET') ? [$input, [], $input] : [[], $input, $input];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $request), new \stdClass());
			return NULL;
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($this->getUser(self::ADMIN));
			\structure\MemberLib::clearCache();
		}

	}

}
?>
