<?php
namespace series;
/**
 * Créer une série est ouvert au rôle de planification entier (`Series::canCreate()`), sans que ce rôle reçoive le
 * reste de l'écriture d'une série (`Series::canWrite()`), et le panneau « Ajouter une série » sert sa recherche à ce
 * même droit.
 *
 * Aucune route éprouvée n'écrit : le membre connecté est injecté dans le cache de `MemberLib` par réflexion, comme
 * `toolbox\RightsTest`, et la structure est F1 du décor.
 *
 * Lancement : dev/test package=series file=SeriesCreateRight
 */
class SeriesCreateRightTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;

	private \structure\Structure $eStructure;

	/** Un identifiant par membre injecté : `MemberLib::$cMemberOnline` est indexé par utilisateur. */
	private int $userId = 940000;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;

	public function init(): void {

		$this->eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($this->eStructure->empty()) {
			throw new \Exception('Structure du décor #'.self::STRUCTURE.' introuvable : jouer structure/configure/fixtureAi');
		}

		\structure\StructureLib::connectDatabase($this->eStructure, migrate: TRUE);

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	/** Les caches sont des propriétés de processus. */
	public function finalize(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function testPlanningCreatesWithoutWriting(): void {

		$this->connectAs(planning: \structure\Role::FULL);

		$eSeries = new Series(['structure' => $this->eStructure]);

		$this->assertTrue($eSeries->canCreate(), 'le planning complet crée une série');
		$this->assertFalse($eSeries->canWrite(), 'sans recevoir le reste de l\'écriture d\'une série');

		$this->connectAs(planning: \structure\Role::FULL, admin: TRUE);

		$this->assertTrue($eSeries->canCreate());
		$this->assertTrue($eSeries->canWrite());

		$this->connectAs(planning: \structure\Role::LIMITED);

		$this->assertFalse($eSeries->canCreate(), 'le planning limité ne crée pas');

		$this->connectAs(observe: TRUE);

		$this->assertFalse($eSeries->canCreate(), 'l\'observateur ne crée pas');

	}

	public function testPanelRoutesFollowTheRight(): void {

		$routes = [
			['GET', 'series/series:createFrom', ['season' => \Clock::year()]],
			['POST', 'series/series:queryCreate', ['season' => \Clock::year(), 'query' => 'car']],
		];

		foreach($routes as [$method, $path, $input]) {

			$this->connectAs(planning: \structure\Role::FULL);
			$this->assertEquals(\ViewAction::class, $this->callRoute($method, $path, $input), 'le planning ouvre '.$path);

			$this->connectAs(planning: \structure\Role::FULL, admin: TRUE);
			$this->assertEquals(\ViewAction::class, $this->callRoute($method, $path, $input), 'qui gère la structure ouvre '.$path);

			$this->connectAs(observe: TRUE);
			$this->assertEquals(\NotAllowedAction::class, $this->callRoute($method, $path, $input), 'l\'observateur est refusé sur '.$path);

		}

	}

	/**
	 * Les routes qui posent une espèce et créent la série lisent leur structure dans le corps de la requête. Sur une
	 * espèce qui n'existe pas, le planning passe la garde et bute sur l'espèce, l'observateur est arrêté avant.
	 */
	public function testWritingRoutesFollowTheRight(): void {

		$input = ['season' => \Clock::year(), 'plant' => 0];

		$this->connectAs(planning: \structure\Role::FULL);
		$this->assertEquals(\NotExistsAction::class, $this->callRoute('POST', 'series/series:addPlant', $input), 'le planning atteint la lecture de l\'espèce');

		$this->connectAs(observe: TRUE);
		$this->assertEquals(\NotAllowedAction::class, $this->callRoute('POST', 'series/series:addPlant', $input), 'l\'observateur est refusé avant');
		$this->assertEquals(\NotAllowedAction::class, $this->callRoute('POST', 'series/series:doCreate', $input));

	}

	/** Une structure dont le compte n'est pas membre ne sert ni le panneau ni sa recherche. */
	public function testOtherStructureIsRefused(): void {

		$this->connectAs(planning: \structure\Role::FULL, structure: \structure\FixtureLib::F2);

		$this->assertEquals(\NotAllowedAction::class, $this->callRoute('GET', 'series/series:createFrom', ['season' => \Clock::year()]));
		$this->assertEquals(\NotAllowedAction::class, $this->callRoute('POST', 'series/series:queryCreate', ['season' => \Clock::year(), 'query' => 'car']));

	}

	/**
	 * Chaque résultat porte l'adresse du formulaire qu'il ouvre, que le script suit : c'est le contrat entre la
	 * recherche et le panneau. Un itinéraire rangé sous deux espèces ne se propose qu'une fois.
	 */
	public function testResultsCarryTheFormTheyOpen(): void {

		$ePlant = new \plant\Plant(['id' => 12, 'name' => 'Carotte', 'fqn' => 'carotte', 'vignette' => NULL, 'structure' => $this->eStructure]);
		$eSequence = new \sequence\Sequence(['id' => 34, 'name' => 'Carotte primeur', 'mode' => \sequence\Sequence::OPEN_FIELD, 'cycle' => \sequence\Sequence::ANNUAL]);

		$eCrop = new \sequence\Crop(['id' => 56, 'plant' => $ePlant, 'sequence' => $eSequence, 'cCrop' => new \Collection()]);

		$results = SeriesUi::getAutocompleteCreate(
			$this->eStructure,
			2027,
			new \Collection([$ePlant]),
			new \Collection([new \Collection([$eCrop]), new \Collection([$eCrop])]),
			new \Collection()
		);

		$urls = array_column($results, 'url');

		$this->assertEquals([
			'/series/series:createFromPlant?structure='.self::STRUCTURE.'&season=2027&plant=12',
			'/series/series:createFromSequence?structure='.self::STRUCTURE.'&season=2027&sequence=34',
		], $urls);

		$this->assertEquals(2, count(array_filter($results, fn($result) => ($result['type'] ?? NULL) === 'title')), 'un titre par groupe');

		$this->assertEquals([], SeriesUi::getAutocompleteCreate($this->eStructure, 2027, new \Collection(), new \Collection(), new \Collection()));

	}

	private function callRoute(string $method, string $path, array $input = []): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		$input += ['structure' => $this->eStructure['id']];

		if($method === 'GET') {
			[$_GET, $_POST, $_REQUEST] = [$input, [], $input];
		} else {
			[$_GET, $_POST, $_REQUEST] = [[], $input, $input];
		}

		// Une requête qui arrive n'a aucune base de structure ouverte : la route ouvre elle-même la sienne
		$packages = \Database::getPackages();
		\structure\StructureLib::disconnectDatabase(array_diff_key($packages, array_flip(\structure\StructureSetting::getPackages())));

		try {
			$pages = \Route::getCompatiblePages($path);
			$pages[201] = new \ReflectionMethod(\Page::class, 'getIndexPages')->invoke(NULL, $path);
			ksort($pages);

			\Page::execute($pages, new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\structure\StructureLib::disconnectDatabase($packages);
		}

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	private function connectAs(string $planning = \structure\Role::DENIED, bool $observe = FALSE, bool $admin = FALSE, int $structure = self::STRUCTURE): void {

		$eUser = new \user\User(['id' => $this->userId++]);
		\user\ConnectionLib::setOnline($eUser);

		// Les propriétés que le chargement d'une structure lit sur son membre, que le produit pose toujours en base
		$eMember = new \structure\Member([
			'structure' => $structure,
			'viewSellingSales' => \structure\Member::SALE,
			'viewToolboxFavorites' => NULL,
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => $admin,
				'accounting' => \structure\Role::DENIED,
				'accountingAnalyze' => FALSE,
				'selling' => FALSE,
				'planning' => $planning,
				'productionAnalyze' => FALSE,
				'productionObserve' => $observe,
				'commercialisation' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, $property->getValue() + [
			$eUser['id'] => new \Collection([$structure => $eMember]),
		]);

	}

}
?>
