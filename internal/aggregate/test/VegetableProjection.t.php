<?php
namespace aggregate;

/**
 * La projection du tableau de bord maraîchage rend, ferme par ferme, ce que les tables vives
 * disent.
 *
 * Chaque méthode de lecture est appelée sur les fermes du groupe semé par
 * `series\VegetableDashboardFixtureTest` et confrontée à une lecture indépendante des tables
 * vives, écrite sans le Lib. Les méthodes sont protégées et
 * s'éprouvent par réflexion, comme dans CultivationProjectionTest : `project()` et `projectAll()`
 * liraient tout le parc et réécriraient les trois tables de la base commune, que les autres
 * sessions lisent, en en tenant les verrous jusqu'au retour arrière.
 *
 * Les lectures indépendantes s'arrêtent à l'année en cours, comme la projection : une saison à
 * venir n'est jamais calculée (19/09/2026).
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=aggregate file=VegetableProjection
 */
class VegetableProjectionTest extends \series\VegetableDashboardFixtureTest {

	public function setUp(): void {
		VegetablePlan::model()->beginTransaction();
	}

	public function tearDown(): void {
		VegetablePlan::model()->rollBack();
	}

	private function invoke(string $method, mixed ...$arguments): mixed {
		return new \ReflectionMethod(VegetableProjectionLib::class, $method)->invoke(NULL, ...$arguments);
	}

	/** Les lignes que rend `$method`, lues hors ligne et sur toutes les saisons, chaque structure dans sa base comme `write()`. */
	private function readByStructures(string $method, \Collection $cStructure): \Collection {

		$c = new \Collection();

		foreach(\structure\StructureLib::runByStructures($cStructure, fn(\structure\Structure $eStructure) => $this->invoke($method, $eStructure, FALSE, NULL)) as $cStructureRead) {
			$c->mergeCollection($cStructureRead);
		}

		return $c;

	}

	/**
	 * Les lignes que `$read` rend pour chaque structure de `$cStructure`, lues dans sa base. Une table de
	 * `series` ne porte que les lignes de la structure dont la base est connectée : une lecture sur tout
	 * le groupe à la fois n'en verrait qu'une.
	 */
	private function readLiveByStructures(\Collection $cStructure, \Closure $read): \Collection {

		$c = new \Collection();

		foreach(\structure\StructureLib::runByStructures($cStructure, $read) as $cStructureRead) {
			$c->mergeCollection($cStructureRead);
		}

		return $c;

	}

	private function structures(): \Collection {

		return \structure\AffiliationLib::getStructuresByCommunity($this->eStructureCommunity, new \user\User(['id' => NULL]));

	}

	/** Les lignes d'une collection projetée, indexées par ferme et saison (ou année). */
	private function index(\Collection $c, string $period, string ...$properties): array {

		$lines = [];

		foreach($c as $e) {

			$key = $e['structure']['id'].'-'.$e[$period];

			foreach($properties as $property) {
				$lines[$key][$property] = $e[$property];
			}

		}

		ksort($lines);

		return $lines;

	}

	/**
	 * Séries, cultures, récoltes et surfaces de chaque ferme et saison, relues sans le Lib.
	 *
	 * ⚠️ Les emplacements se relisent eux aussi avec `series IS NOT NULL` : c'est la règle de
	 * l'écran avant la projection, et la retirer ici comme là-bas ferait passer le contrôle en
	 * doublant les deux côtés.
	 */
	public function testPlanMatchesLiveTables(): void {

		if($this->requireFixtures() === FALSE) {
			return;
		}

		$cStructure = $this->structures();

		$this->assertTrue($cStructure->count() >= \series\VegetableDashboardLib::FLOOR, 'le groupe du décor doit compter au moins '.\series\VegetableDashboardLib::FLOOR.' fermes, il en a '.$cStructure->count());

		$cVegetablePlan = $this->readByStructures('getPlan', $cStructure);

		$expected = [];

		$cSeries = $this->readLiveByStructures($cStructure, fn(\structure\Structure $eStructure) => \series\Series::model()
			->select([
				'structure' => new \Sql('m1.structure', 'int'),
				'season' => new \Sql('m1.season', 'int'),
				'series' => new \Sql('COUNT(*)', 'int')
			])
			->where('m1.structure', $eStructure)
			->where('m1.season', '<=', (int)date('Y'))
			->group([new \Sql('m1.structure'), new \Sql('m1.season')])
			->getCollection());

		foreach($cSeries as $eSeries) {
			$expected[$eSeries['structure'].'-'.$eSeries['season']] = ['series' => $eSeries['series'], 'cultivations' => 0, 'harvested' => 0, 'area' => 0.0];
		}

		foreach($this->readLiveByStructures($cStructure, fn(\structure\Structure $eStructure) => \series\Cultivation::model()->select(['structure', 'season', 'harvested'])->where('m1.structure', $eStructure)->where('m1.season', '<=', (int)date('Y'))->getCollection()) as $eCultivation) {

			$key = $eCultivation['structure']['id'].'-'.$eCultivation['season'];

			$expected[$key]['cultivations']++;

			if($eCultivation['harvested'] > 0) {
				$expected[$key]['harvested']++;
			}

		}

		foreach($this->readLiveByStructures($cStructure, fn(\structure\Structure $eStructure) => \series\Place::model()->select(['structure', 'season', 'area'])->where('m1.structure', $eStructure)->where('m1.season', '<=', (int)date('Y'))->where('m1.series IS NOT NULL')->where('m1.area > 0')->getCollection()) as $ePlace) {
			$expected[$ePlace['structure']['id'].'-'.$ePlace['season']]['area'] += $ePlace['area'];
		}

		ksort($expected);

		$lines = $this->index($cVegetablePlan, 'season', 'series', 'cultivations', 'harvested', 'area');

		$this->assertEquals(array_keys($expected), array_keys($lines), 'une ligne par ferme et par saison où elle a une série');

		// Les surfaces se comparent à un centième près et non arrondies : SQL et PHP ne somment pas
		// les flottants dans le même ordre, et un arrondi tombe d'un côté ou de l'autre d'une
		// demi-unité (30 735,3498 contre 30 735,35 sur une structure en 2025).
		$different = array_keys(array_filter($lines, fn(array $line, string $key) => (
			[$line['series'], $line['cultivations'], $line['harvested']] !== [$expected[$key]['series'], $expected[$key]['cultivations'], $expected[$key]['harvested']] or
			abs($line['area'] - $expected[$key]['area']) > 0.01
		), ARRAY_FILTER_USE_BOTH));

		$this->assertEquals([], $different, 'lignes qui diffèrent des tables vives : '.implode(', ', $different));

		echo "\n  ".$this->eStructureCommunity['id']." : ".count($lines)." saisons de fermes projetées\n";

	}

	/**
	 * `VegetablePlan.species` et les lignes de `VegetableSpecies` disent le même nombre par deux
	 * chemins : la projection les écrit tous deux, et un écart ferait se contredire deux cartes.
	 */
	public function testSpeciesCountMatchesSpeciesLines(): void {

		if($this->requireFixtures() === FALSE) {
			return;
		}

		$cStructure = $this->structures();

		$cVegetablePlan = $this->readByStructures('getPlan', $cStructure);
		$cVegetableSpecies = $this->readByStructures('getSpecies', $cStructure);

		$lines = [];

		foreach($cVegetableSpecies as $eVegetableSpecies) {

			$key = $eVegetableSpecies['structure']['id'].'-'.$eVegetableSpecies['season'];

			$lines[$key] ??= 0;
			$lines[$key]++;

		}

		$different = [];

		foreach($cVegetablePlan as $eVegetablePlan) {

			$key = $eVegetablePlan['structure']['id'].'-'.$eVegetablePlan['season'];

			if($eVegetablePlan['species'] !== ($lines[$key] ?? 0)) {
				$different[] = $key.' ('.$eVegetablePlan['species'].' contre '.($lines[$key] ?? 0).')';
			}

		}

		$this->assertTrue($cVegetableSpecies->notEmpty(), 'le groupe doit avoir des espèces, sinon le contrôle ne compare rien');
		$this->assertEquals([], $different, 'nombre d\'espèces qui diffère du nombre de lignes : '.implode(', ', $different));

	}

	/**
	 * Chaque ligne d'espèce porte les cultures et les mois de sa seule saison.
	 *
	 * ⚠️ Les mois de récolte prévus débordent sur l'année suivante. Le contrôle exige qu'un tel
	 * débordement existe dans le groupe : sans lui, il passerait sans avoir éprouvé la borne.
	 */
	public function testSpeciesMonthsStayInSeason(): void {

		if($this->requireFixtures() === FALSE) {
			return;
		}

		$cStructure = $this->structures();

		$cCultivation = $this->readLiveByStructures($cStructure, fn(\structure\Structure $eStructure) => \series\Cultivation::model()
			->select(['structure', 'season', 'plant', 'harvestMonthsExpected'])
			->whereStructure($eStructure)
			->whereSeason('<=', (int)date('Y'))
			->getCollection());

		// Une espèce se lit dans la base de sa structure
		$plantIdsByStructure = [];

		foreach($cCultivation as $eCultivation) {
			$plantIdsByStructure[$eCultivation['structure']['id']][] = $eCultivation['plant']['id'];
		}

		$cPlant = \plant\PlantLib::getByStructures($plantIdsByStructure, ['reference']);

		$expected = [];
		$overflow = 0;

		foreach($cCultivation as $eCultivation) {

			$ePlantReference = $cPlant[$eCultivation['structure']['id']][$eCultivation['plant']['id']]['reference'];

			if($ePlantReference->empty()) {
				continue;
			}

			$key = $eCultivation['structure']['id'].'-'.$eCultivation['season'].'-'.$ePlantReference['id'];

			$expected[$key] ??= ['cultivations' => 0, 'months' => []];
			$expected[$key]['cultivations']++;

			foreach($eCultivation['harvestMonthsExpected'] ?? [] as $month) {

				if((int)substr($month, 0, 4) === $eCultivation['season']) {
					$expected[$key]['months'][] = (int)substr($month, 5, 2);
				} else {
					$overflow++;
				}

			}

		}

		foreach($expected as $key => $line) {
			$months = array_values(array_unique($line['months']));
			sort($months);
			$expected[$key]['months'] = $months;
		}

		ksort($expected);

		$lines = [];

		foreach($this->readByStructures('getSpecies', $cStructure) as $eVegetableSpecies) {
			$lines[$eVegetableSpecies['structure']['id'].'-'.$eVegetableSpecies['season'].'-'.$eVegetableSpecies['plant']['id']] = [
				'cultivations' => $eVegetableSpecies['cultivations'],
				'months' => $eVegetableSpecies['months']
			];
		}

		ksort($lines);

		$this->assertTrue($overflow > 0, 'aucun mois de récolte hors de la saison de sa culture dans le groupe '.$this->eStructureCommunity['id'].' : la borne n\'est pas éprouvée');

		$this->assertEquals(array_keys($expected), array_keys($lines), 'une ligne par ferme, saison et espèce de référence');

		$different = array_keys(array_filter($lines, fn(array $line, string $key) => $line !== $expected[$key], ARRAY_FILTER_USE_BOTH));

		$this->assertEquals([], $different, 'lignes d\'espèce qui diffèrent des cultures : '.implode(', ', $different));

		echo "  ".$this->eStructureCommunity['id']." : ".count($lines)." lignes d'espèce, ".$overflow." mois laissés à la saison suivante\n";

	}

	/**
	 * Les heures de chaque ferme, année et `fqn`, relues sans le Lib.
	 *
	 * ⚠️ Relues avec la jointure sur la catégorie : le temps d'une intervention sans catégorie
	 * n'est pas projeté, parce que la carte des natures ne pourrait pas le montrer et que le
	 * chiffre de tête doit la totaliser exactement. Le contrôle exige aussi une ligne sans `fqn`,
	 * celle d'une catégorie qu'une ferme s'est créée, qui va dans le reste de l'écran.
	 */
	public function testHoursMatchLiveTables(): void {

		if($this->requireFixtures() === FALSE) {
			return;
		}

		$cStructure = $this->structures();

		$expected = [];

		$cTimesheet = $this->readLiveByStructures($cStructure, fn(\structure\Structure $eStructure) => \series\Timesheet::model()
			->join(\series\Task::model(), 'm1.task = m2.id')
			->select([
				'structure' => new \Sql('m1.structure', 'int'),
				'date' => new \Sql('m1.date'),
				'category' => new \Sql('m2.category', 'int'),
				'time' => new \Sql('m1.time', 'float')
			])
			->where('m1.structure', $eStructure)
			->where('m1.date', '<=', date('Y').'-12-31')
			->where('m1.time > 0')
			->getCollection());

		// Une catégorie se lit dans la base de sa structure
		$categoryIdsByStructure = [];

		foreach($cTimesheet as $eTimesheet) {
			$categoryIdsByStructure[$eTimesheet['structure']][] = $eTimesheet['category'];
		}

		$cCategory = \work\CategoryLib::getByStructures($categoryIdsByStructure, ['fqn']);

		foreach($cTimesheet as $eTimesheet) {

			$fqn = $cCategory[$eTimesheet['structure']][$eTimesheet['category']]['fqn'];

			$key = $eTimesheet['structure'].'-'.substr($eTimesheet['date'], 0, 4).'-'.($fqn ?? '');

			$expected[$key] ??= 0.0;
			$expected[$key] += $eTimesheet['time'];

		}

		$expected = array_map(fn(float $hours) => round($hours, 2), $expected);
		ksort($expected);

		$lines = [];
		$withoutFqn = 0;

		foreach($this->readByStructures('getHours', $cStructure) as $eVegetableHours) {

			if($eVegetableHours['fqn'] === NULL) {
				$withoutFqn++;
			}

			$lines[$eVegetableHours['structure']['id'].'-'.$eVegetableHours['year'].'-'.($eVegetableHours['fqn'] ?? '')] = round($eVegetableHours['hours'], 2);

		}

		ksort($lines);

		$this->assertTrue($withoutFqn > 0, 'aucune catégorie sans fqn dans le groupe '.$this->eStructureCommunity['id'].' : le reste de l\'écran n\'est pas éprouvé');

		$this->assertEquals(array_keys($expected), array_keys($lines), 'une ligne par ferme, année et fqn');

		$different = array_keys(array_filter($lines, fn(float $hours, string $key) => abs($hours - $expected[$key]) > 0.01, ARRAY_FILTER_USE_BOTH));

		$this->assertEquals([], $different, 'heures qui diffèrent des feuilles de temps : '.implode(', ', $different));

	}

	/**
	 * `projectStructures()` refait en ligne les fermes données, et elles seules.
	 *
	 * La recette et les tests s'en servent sur la base commune : une ferme hors de la liste dont
	 * les lignes bougeraient changerait l'écran d'un autre groupe.
	 */
	public function testProjectStructuresTouchesOnlyItsStructures(): void {

		if($this->requireFixtures() === FALSE) {
			return;
		}

		$cStructure = $this->structures()->slice(0, 2, TRUE);

		$before = VegetablePlan::model()
			->where('structure', 'NOT IN', $cStructure)
			->count();

		// Une ligne en préparation d'une de ces fermes, laissée par un passage interrompu : elle
		// doit partir avec les autres.
		VegetablePlanLib::createCollection(new \Collection([
			new VegetablePlan([
				'structure' => $cStructure->first(),
				'season' => 1999,
				'series' => 0,
				'cultivations' => 0,
				'harvested' => 0,
				'species' => 0,
				'area' => 0.0,
				'greenhouse' => 0.0,
				'online' => FALSE
			])
		]));

		$counts = VegetableProjectionLib::projectStructures($cStructure);

		$cVegetablePlan = VegetablePlan::model()
			->select(['structure', 'season', 'online'])
			->whereStructure('IN', $cStructure)
			->getCollection();

		$this->assertTrue($counts['plan'] > 0, 'les deux premières fermes du groupe doivent avoir des séries, sinon le contrôle ne projette rien');
		$this->assertEquals($counts['plan'], $cVegetablePlan->count(), 'les fermes données n\'ont que les lignes de ce passage');
		$this->assertEquals(0, $cVegetablePlan->find(fn(VegetablePlan $e) => $e['online'] === FALSE)->count(), 'toutes en ligne, la ligne en préparation est partie');
		$this->assertEquals($before, VegetablePlan::model()->where('structure', 'NOT IN', $cStructure)->count(), 'les autres fermes gardent leurs lignes');

	}

	/**
	 * La saison la plus récente se lit sur les lignes en ligne, ferme par ferme : une ligne en
	 * préparation n'avance pas la saison, et une ferme sans ligne n'a pas de clé.
	 */
	public function testLastSeasonsReadsOnlineLines(): void {

		if($this->requireFixtures() === FALSE) {
			return;
		}

		$cStructure = $this->structures()->slice(0, 2, TRUE);
		$eStructureFirst = $cStructure->first();

		VegetableProjectionLib::projectStructures($cStructure);

		$expected = [];

		foreach(VegetablePlanLib::getByStructures($cStructure) as $eVegetablePlan) {
			$structure = $eVegetablePlan['structure']['id'];
			$expected[$structure] = max($expected[$structure] ?? 0, $eVegetablePlan['season']);
		}

		$this->assertTrue($expected !== [], 'les fermes du groupe doivent avoir des saisons projetées');

		VegetablePlanLib::createCollection(new \Collection([
			new VegetablePlan([
				'structure' => $eStructureFirst,
				'season' => 2099,
				'series' => 1,
				'cultivations' => 1,
				'harvested' => 0,
				'species' => 1,
				'area' => 0.0,
				'greenhouse' => 0.0,
				'online' => FALSE
			])
		]));

		$seasons = VegetablePlanLib::getLastSeasons($cStructure);
		ksort($seasons);
		ksort($expected);

		$this->assertEquals($expected, $seasons, 'la saison la plus récente des lignes en ligne, la ligne en préparation écartée');
		$this->assertEquals([], VegetablePlanLib::getLastSeasons(new \Collection()));

	}

	/**
	 * Aucune saison ni année à venir n'est écrite (19/09/2026 : « années suivantes jamais
	 * calculées »), alors que le groupe en a déjà planifié.
	 */
	public function testNoFutureSeason(): void {

		if($this->requireFixtures() === FALSE) {
			return;
		}

		$cStructure = $this->structures();
		$year = (int)date('Y');

		$future = array_sum(\structure\StructureLib::runByStructures($cStructure, fn(\structure\Structure $eStructure) => \series\Series::model()
			->where('m1.structure', $eStructure)
			->where('m1.season', '>', $year)
			->count()));

		$this->assertTrue($future > 0, 'le groupe '.$this->eStructureCommunity['id'].' n\'a planifié aucune saison après '.$year.' : le contrôle ne prouve rien');

		// Du temps saisi l'an prochain, que la dev ne porte pas : une copie d'une feuille de temps
		// du groupe, dont l'intervention a une catégorie. Écriture directe, le temps d'une date à
		// venir n'étant pas un état que le test doit obtenir du produit, seulement de la table.
		$eTimesheet = $this->readLiveByStructures($cStructure, fn(\structure\Structure $eStructure) => \series\Timesheet::model()
			->select(['structure', 'user', 'task', 'time', 'createdBy'])
			->join(\series\Task::model(), 'm1.task = m2.id')
			->where('m1.structure', $eStructure)
			->where('m2.category IS NOT NULL')
			->where('m1.time > 0')
			->getCollection(0, 1))->first() ?? new \series\Timesheet();

		$this->assertTrue($eTimesheet->notEmpty(), 'aucune feuille de temps dans le groupe '.$this->eStructureCommunity['id']);

		$eTimesheet['date'] = ($year + 1).'-06-01';
		$eTimesheet['week'] = ($year + 1).'-W22';

		// Dans la base de la structure de la feuille copiée, que la projection lit
		\structure\StructureLib::runByStructures(new \Collection([$eTimesheet['structure']]), fn() => \series\Timesheet::model()->insert($eTimesheet));

		foreach(['getPlan' => 'season', 'getSpecies' => 'season', 'getHours' => 'year'] as $method => $period) {

			$periods = $this->readByStructures($method, $cStructure)->getColumn($period);

			$this->assertTrue($periods !== [], $method.' ne rend rien');
			$this->assertTrue(max($periods) <= $year, $method.' écrit '.max($periods).', après '.$year);

		}

	}

	/**
	 * La nuit refait l'année en cours, et le 1er janvier d'abord l'année écoulée : le calcul du 31/12
	 * passe à 4 h, et ce qui est saisi plus tard ce jour-là manquerait à l'année close (
	 * 19/09/2026, « Le 1er janvier refait l'année écoulée »).
	 */
	public function testNightRedoesClosedYearOnJanuaryFirst(): void {

		if($this->requireFixtures() === FALSE) {
			return;
		}

		$this->assertEquals([2026], \aggregate\VegetableProjectionLib::getYearsForNight('2026-12-31'));
		$this->assertEquals([2026, 2027], \aggregate\VegetableProjectionLib::getYearsForNight('2027-01-01'));
		$this->assertEquals([2027], \aggregate\VegetableProjectionLib::getYearsForNight('2027-01-02'));

	}

	/**
	 * Le passage de nuit remplace les lignes de son année, et celles-là seulement.
	 *
	 * ⚠️ `publish($year)` porte sur tout le parc : les lignes 2026 en ligne de toutes les fermes
	 * sont remplacées par celles des fermes du groupe, jusqu'au retour arrière. Une valeur témoin
	 * posée sur une saison passée, qu'aucune projection ne produit, doit sortir intacte.
	 */
	public function testYearPassKeepsPastSeasons(): void {

		if($this->requireFixtures() === FALSE) {
			return;
		}

		$cStructure = $this->structures();
		$year = (int)date('Y');

		// Écritures directes : un témoin est justement une valeur que la projection ne fabrique pas.
		// Un par table, chacune ayant son propre deleteOnline() à borner. La saison passée se sème sur une ferme du
		// groupe : la base de dev la tient de la reprise aggregate/configure/vegetable, la copie publique la reçoit vide.
		$this->seedPastSeason($cStructure->first(), $year - 1);

		VegetablePlan::model()
			->whereSeason($year - 1)
			->whereOnline(TRUE)
			->update(['series' => 99999]);

		VegetableHours::model()
			->whereYear($year - 1)
			->whereOnline(TRUE)
			->update(['hours' => 99999.0]);

		VegetableSpecies::model()
			->whereSeason($year - 1)
			->whereOnline(TRUE)
			->update(['cultivations' => 99999]);

		$past = VegetablePlan::model()->whereSeason($year - 1)->whereOnline(TRUE)->count();
		$pastHours = VegetableHours::model()->whereYear($year - 1)->whereOnline(TRUE)->count();
		$pastSpecies = VegetableSpecies::model()->whereSeason($year - 1)->whereOnline(TRUE)->count();

		$this->assertTrue($past > 0 and $pastHours > 0 and $pastSpecies > 0, 'aucune ligne en ligne pour '.($year - 1).' : jouer la reprise aggregate/configure/vegetable');

		$counts = $this->invoke('write', $cStructure, FALSE, $year);
		$this->invoke('publish', $year);

		$this->assertTrue($counts['plan'] > 0, 'le groupe n\'a aucune série en '.$year);

		$this->assertEquals($past, VegetablePlan::model()->whereSeason($year - 1)->whereOnline(TRUE)->whereSeries(99999)->count(), 'les lignes '.($year - 1).' sont intactes');
		$this->assertEquals($pastHours, VegetableHours::model()->whereYear($year - 1)->whereOnline(TRUE)->whereHours(99999.0)->count(), 'les heures '.($year - 1).' sont intactes');
		$this->assertEquals($pastSpecies, VegetableSpecies::model()->whereSeason($year - 1)->whereOnline(TRUE)->whereCultivations(99999)->count(), 'les espèces '.($year - 1).' sont intactes');

		$this->assertEquals($counts['plan'], VegetablePlan::model()->whereSeason($year)->whereOnline(TRUE)->count(), 'les lignes '.$year.' sont celles du passage');
		$this->assertEquals($counts['species'], VegetableSpecies::model()->whereSeason($year)->whereOnline(TRUE)->count(), 'les espèces '.$year.' sont celles du passage');
		$this->assertEquals($counts['hours'], VegetableHours::model()->whereYear($year)->whereOnline(TRUE)->count(), 'les heures '.$year.' sont celles du passage');

		$this->assertEquals(0, VegetablePlan::model()->whereOnline(FALSE)->count(), 'rien ne reste en préparation');

		$periods = VegetablePlan::model()->select('season')->whereOnline(TRUE)->whereStructure('IN', $cStructure)->whereSeason('!=', $year)->getColumn('season');
		$this->assertTrue($periods !== [], 'les autres saisons du groupe sont toujours en ligne');

	}

	/**
	 * Une ligne en ligne de chaque table pour la saison `$season` de `$eStructure`. Écrite par le modèle : une ligne
	 * de l'agrégat n'a pas de chemin d'écriture du produit hors de la projection, donc pas de build() qui l'aurait
	 * vérifiée.
	 */
	private function seedPastSeason(\structure\Structure $eStructure, int $season): void {

		$eVegetablePlan = new VegetablePlan([
			'structure' => $eStructure,
			'season' => $season,
			'series' => 1,
			'cultivations' => 1,
			'harvested' => 0,
			'species' => 1,
			'area' => 100.0,
			'greenhouse' => 0.0,
			'online' => TRUE,
		]);

		VegetablePlan::model()->insert($eVegetablePlan);

		$eVegetableHours = new VegetableHours([
			'structure' => $eStructure,
			'year' => $season,
			'fqn' => NULL,
			'hours' => 10.0,
			'online' => TRUE,
		]);

		VegetableHours::model()->insert($eVegetableHours);

		$eVegetableSpecies = new VegetableSpecies([
			'structure' => $eStructure,
			'season' => $season,
			'plant' => \plant\CommunityLib::getPlantByFqn('laitue'),
			'cultivations' => 1,
			'months' => [],
			'online' => TRUE,
		]);

		VegetableSpecies::model()->insert($eVegetableSpecies);

	}

	/**
	 * Une base qui ne se lit pas n'arrête pas le tableau : la structure manque, un avertissement la nomme, et la
	 * transaction du passage reste ouverte pour les écritures qui suivent. La structure qui lève porte des cultures
	 * sans base de structure : elle se pose dans la transaction, par le modèle et non par `StructureLib::create()`,
	 * qui ouvrirait sa base par un DDL validant la transaction.
	 */
	public function testAStructureWhoseDatabaseCannotBeReadIsSkipped(): void {

		$eStructureFailing = new \structure\Structure([
			'name' => 'zzTest maraîchage sans base',
			'legalEmail' => 'decor.maraichage@example.org',
			'type' => \structure\Structure::PRODUCER,
			'producerType' => \structure\Structure::REAL,
			'status' => \structure\Structure::ACTIVE,
			'consentData' => TRUE,
		]);

		// Sans build(), qui vérifierait la saisie de la création : la structure n'a que ce que la projection lit.
		\structure\Structure::model()->insert($eStructureFailing);

		$warnings = [];

		set_error_handler(function(int $code, string $message) use(&$warnings): bool {
			$warnings[] = $message;
			return TRUE;
		});

		try {
			$counts = $this->invoke('write', new \Collection([$eStructureFailing['id'] => $eStructureFailing]), FALSE, \Clock::year());
		} finally {
			restore_error_handler();
		}

		$this->assertEquals(['plan' => 0, 'species' => 0, 'hours' => 0], $counts, 'la structure dont la base ne se lit pas n\'apporte aucune ligne');
		$this->assertEquals(1, count($warnings), 'un avertissement par structure passée');
		$this->assertTrue(str_starts_with($warnings[0] ?? '', 'Tableau maraîchage non lu pour la structure #'.$eStructureFailing['id'].' : '), 'l\'avertissement nomme la structure passée');
		$this->assertTrue(VegetablePlan::model()->pdo()->inTransaction(), 'la transaction du passage reste ouverte');

	}

}
?>
