<?php
namespace plant;

/**
 * La reprise du plan de paniers dans la Saisie du prévisionnel (`ForecastCompositionLib`) : le volume de chaque espèce
 * est ce que ses paniers contiennent sur l'année, son prix aux particuliers le prix moyen de ses lignes pondéré par ce
 * qu'elles servent, et seul un plan de la saison du prévisionnel est repris. La route remplace la valeur affichée des
 * lignes cochées, crée celles que le prévisionnel n'a pas et laisse les lignes retirées.
 *
 * Le plan se pose sur la structure du décor (F1), dans la transaction du test, par les modèles : deux tailles de
 * panier, de 10 et 5 paniers par semaine, sur deux semaines. Le navet du référentiel y perd sa copie, pour le cas
 * d'une espèce que la structure n'a pas.
 *
 * Lancement : dev/test package=plant file=ForecastComposition
 */
class ForecastCompositionTest extends \series\SeriesFixtureTest {

	/**
	 * Le plan de la saison : l'espèce A au kilo, servie par sa fiche et par une variante, au prix figé ou sans prix ;
	 * l'espèce B à la botte sans aucun prix ; l'espèce C au gramme, unité sans correspondance ; le navet du
	 * référentiel à la pièce, sans copie chez la structure ; l'espèce D, que le prévisionnel a retirée ; l'espèce E,
	 * qui arrondit à zéro.
	 */
	private function createPlan(?int $season = NULL): array {

		// Sans build() ni Lib : le décor pose un plan déjà composé, dont il veut exactement les lignes, sans la règle qui
		// les proposerait
		\toolbox\CompositionPlan::model()->whereStructure($this->eStructure)->delete();

		$eCompositionPlan = new \toolbox\CompositionPlan([
			'structure' => $this->eStructure,
			'season' => $season ?? $this->getSeason(),
			'reference' => \toolbox\CompositionPlan::COMMUNITY,
			'climate' => NULL,
			'weeks' => [20, 21],
		]);

		\toolbox\CompositionPlan::model()->insert($eCompositionPlan);

		$ePlantReference = $this->getPlantShared('navet');

		// La structure du décor perd sa copie du navet, dans la transaction
		Plant::model()->whereStructure($this->eStructure)->whereReference($ePlantReference)->delete();

		$plants = [
			'A' => $this->createPlant(),
			'B' => $this->createPlant(),
			'C' => $this->createPlant(),
			'D' => $this->createPlant(),
			'E' => $this->createPlant(),
		];

		$species = [];

		foreach($plants as $name => $ePlant) {
			$species[$name] = $this->createSpecies($eCompositionPlan, $ePlant, new \reference\Plant());
		}

		$species['A variante'] = $this->createSpecies($eCompositionPlan, $plants['A'], new \reference\Plant(), 'variante');
		$species['navet'] = $this->createSpecies($eCompositionPlan, new Plant(), $ePlantReference);

		$formulaSmall = $this->createFormula($eCompositionPlan, 'Petit', 10, 0);
		$formulaLarge = $this->createFormula($eCompositionPlan, 'Grand', 5, 1);

		$weeks = [
			'small20' => $this->createWeek($formulaSmall, 20),
			'small21' => $this->createWeek($formulaSmall, 21),
			'large20' => $this->createWeek($formulaLarge, 20),
		];

		// A : 0,5 × 10 à 4 €, 0,3 × 10 sans prix, 1 × 5 à 3 €, et la variante 0,2 × 10 à 5 € : 15 kg, (20 + 15 + 10) / 12
		$this->createLine($weeks['small20'], $species['A'], 'kg', 0.5, 4.0);
		$this->createLine($weeks['small21'], $species['A'], 'kg', 0.3, NULL);
		$this->createLine($weeks['large20'], $species['A'], 'kg', 1.0, 3.0);
		$this->createLine($weeks['small21'], $species['A variante'], 'kg', 0.2, 5.0);

		$this->createLine($weeks['small20'], $species['B'], 'bunch', 1.0, NULL);
		$this->createLine($weeks['small20'], $species['C'], 'gram', 100.0, 0.02);
		$this->createLine($weeks['large20'], $species['navet'], 'one', 2.0, 1.5);
		$this->createLine($weeks['small20'], $species['D'], 'kg', 1.0, 2.0);
		$this->createLine($weeks['large20'], $species['E'], 'kg', 0.01, 2.0);

		return [$eCompositionPlan, $plants, $ePlantReference];

	}

	private function createSpecies(\toolbox\CompositionPlan $eCompositionPlan, Plant $ePlant, \reference\Plant $ePlantReference, ?string $name = NULL): \toolbox\CompositionSpecies {

		$eCompositionSpecies = new \toolbox\CompositionSpecies([
			'structure' => $this->eStructure,
			'plan' => $eCompositionPlan,
			'plant' => $ePlant,
			'plantReference' => $ePlantReference,
			'name' => $name,
			// Une saison écrite : la lecture n'a pas à calculer celle d'un plan d'avant le lot r27
			'status' => \toolbox\CompositionSpecies::CUSTOM,
			'windowWeeks' => [[1, 52]],
		]);

		\toolbox\CompositionSpecies::model()->insert($eCompositionSpecies);

		return $eCompositionSpecies;

	}

	private function createFormula(\toolbox\CompositionPlan $eCompositionPlan, string $name, int $baskets, int $position): \toolbox\CompositionFormula {

		$eCompositionFormula = new \toolbox\CompositionFormula([
			'plan' => $eCompositionPlan,
			'base' => new \toolbox\CompositionFormula(),
			'name' => $name,
			'price' => 20.0,
			'baskets' => $baskets,
			'position' => $position,
		]);

		\toolbox\CompositionFormula::model()->insert($eCompositionFormula);

		return $eCompositionFormula;

	}

	private function createWeek(\toolbox\CompositionFormula $eCompositionFormula, int $week): \toolbox\CompositionWeek {

		$eCompositionWeek = new \toolbox\CompositionWeek([
			'formula' => $eCompositionFormula,
			'week' => $week,
		]);

		\toolbox\CompositionWeek::model()->insert($eCompositionWeek);

		return $eCompositionWeek;

	}

	private function createLine(\toolbox\CompositionWeek $eCompositionWeek, \toolbox\CompositionSpecies $eCompositionSpecies, string $unit, float $quantity, ?float $unitPrice): void {

		$eUnit = \product\Unit::model()
			->select('id')
			->whereStructure(NULL)
			->whereFqn($unit)
			->get();

		$eCompositionLine = new \toolbox\CompositionLine([
			'week' => $eCompositionWeek,
			'species' => $eCompositionSpecies,
			'unit' => $eUnit,
			'quantity' => $quantity,
			'quantityProposed' => NULL,
			'unitPrice' => $unitPrice,
			'origin' => \toolbox\CompositionLine::USER,
		]);

		\toolbox\CompositionLine::model()->insert($eCompositionLine);

	}

	private function createForecast(Plant $ePlant, string $unit, ?int $quantity, ?float $privatePrice, bool $hidden = FALSE): Forecast {

		$eForecast = new Forecast([
			'structure' => $this->eStructure,
			'season' => $this->getSeason(),
			'plant' => $ePlant,
			'unit' => $unit,
			'quantity' => $quantity,
			'privatePrice' => $privatePrice,
			'privatePart' => 40,
			'proPrice' => NULL,
			'proPart' => 60,
			'hidden' => $hidden,
		]);

		// Sans ForecastLib::create() ni build() : le décor pose une prévision valide, dont il veut exactement les valeurs
		Forecast::model()->insert($eForecast);

		return $eForecast;

	}

	private function getForecast(Plant $ePlant, string $unit): Forecast {

		return Forecast::model()
			->select(['id', 'quantity', 'privatePrice', 'privatePart', 'proPart', 'hidden'])
			->whereStructure($this->eStructure)
			->whereSeason($this->getSeason())
			->wherePlant($ePlant)
			->whereUnit($unit)
			->get();

	}

	/**
	 * Le volume additionne ce que chaque ligne sert sur l'année, variantes comprises, et le prix pondère les lignes qui
	 * en ont un ; une espèce sans prix garde son volume, une unité sans correspondance n'est pas reprise, et l'espèce du
	 * référentiel sans copie se désigne par le référentiel.
	 */
	public function testServed(): void {

		if($this->assertDecorPresent($this->requirePlantShared('navet'), 'le navet du référentiel') === FALSE) {
			return;
		}

		[$eCompositionPlan, $plants, $ePlantReference] = $this->createPlan();

		$served = ForecastCompositionLib::getServed($this->eStructure, ForecastCompositionLib::getPlan($this->eStructure, $this->getSeason()));

		$keyA = ForecastCompositionLib::getKey($plants['A'], new \reference\Plant(), Forecast::KG);
		$keyB = ForecastCompositionLib::getKey($plants['B'], new \reference\Plant(), Forecast::BUNCH);
		$keyNavet = ForecastCompositionLib::getKey(new Plant(), $ePlantReference, Forecast::UNIT);

		$this->assertEquals(15, $served[$keyA]['quantity'], 'le volume additionne quantité × paniers sur les semaines, les tailles et la variante');
		$this->assertEquals(3.75, $served[$keyA]['privatePrice'], 'le prix pondère les lignes à prix, sans celle qui n\'en a pas');
		$this->assertEquals(10, $served[$keyB]['quantity'], 'la botte garde son volume');
		$this->assertEquals(NULL, $served[$keyB]['privatePrice'], 'sans aucun prix, la ligne n\'en reçoit pas');
		$this->assertEquals(10, $served[$keyNavet]['quantity'], 'l\'espèce du référentiel sans copie est reprise, à la pièce');
		$this->assertEquals(1.5, $served[$keyNavet]['privatePrice'], 'avec son prix');
		$this->assertTrue($served[$keyNavet]['ePlant']->empty(), 'sans espèce de la structure');
		$this->assertFalse(array_key_exists(ForecastCompositionLib::getKey($plants['C'], new \reference\Plant(), Forecast::KG), $served) or array_key_exists(ForecastCompositionLib::getKey($plants['C'], new \reference\Plant(), Forecast::UNIT), $served), 'le gramme n\'a pas d\'unité de vente au prévisionnel');
		$this->assertEquals(0, count(array_filter($served, fn(array $row) => $row['ePlant']->notEmpty() and $row['ePlant']['id'] === $plants['C']['id'])), 'l\'espèce au gramme n\'est pas reprise du tout');

	}

	/**
	 * Un plan d'une autre saison ne se reprend pas : il n'est pas lu, et le dialogue ne s'ouvre pas.
	 */
	public function testSeasonOther(): void {

		$this->createPlan($this->getSeason() + 1);

		$this->assertTrue(ForecastCompositionLib::getPlan($this->eStructure, $this->getSeason())->empty(), 'le plan d\'une autre saison n\'est pas celui du prévisionnel');
		$this->assertTrue(ForecastCompositionLib::getPlan($this->eStructure, $this->getSeason() + 1)->notEmpty(), 'il l\'est pour la sienne');

		$action = $this->run($this->getAdmin(), [], 'composition');

		$this->assertTrue($action instanceof \NotExistsAction, 'le dialogue ne s\'ouvre pas sur une autre saison');

	}

	/**
	 * Les lignes proposées : une valeur égale n'est pas proposée, une ligne qui ne remplit que des valeurs vides est
	 * cochée et celle qui remplace une valeur saisie ne l'est pas, une ligne retirée et un volume qui arrondit à zéro
	 * ne le sont pas, une espèce absente du prévisionnel l'est comme une ligne à créer.
	 */
	public function testProposed(): void {

		if($this->assertDecorPresent($this->requirePlantShared('navet'), 'le navet du référentiel') === FALSE) {
			return;
		}

		[$eCompositionPlan, $plants, $ePlantReference] = $this->createPlan();

		$this->createForecast($plants['A'], Forecast::KG, 15, NULL);
		$this->createForecast($plants['B'], Forecast::BUNCH, 7, 2.0);
		$this->createForecast($plants['D'], Forecast::KG, NULL, NULL, hidden: TRUE);

		$cForecast = ForecastCompositionLib::getProposed($this->eStructure, $this->getSeason(), ForecastCompositionLib::getServed($this->eStructure, $eCompositionPlan));

		$keyA = ForecastCompositionLib::getKey($plants['A'], new \reference\Plant(), Forecast::KG);
		$keyB = ForecastCompositionLib::getKey($plants['B'], new \reference\Plant(), Forecast::BUNCH);
		$keyNavet = ForecastCompositionLib::getKey(new Plant(), $ePlantReference, Forecast::UNIT);

		$this->assertEquals(['privatePrice' => 3.75], $cForecast[$keyA]['composition'], 'le volume égal n\'est pas proposé, le prix vide l\'est');
		$this->assertFalse($cForecast[$keyA]['replacesValue'], 'la ligne qui ne remplit qu\'un vide est cochée');
		$this->assertEquals(['quantity' => 10], $cForecast[$keyB]['composition'], 'sans prix au plan, seul le volume est proposé');
		$this->assertTrue($cForecast[$keyB]['replacesValue'], 'la ligne qui remplace un volume saisi est décochée');
		$this->assertEquals(NULL, $cForecast[$keyNavet]['id'], 'l\'espèce absente du prévisionnel est une ligne à créer');
		$this->assertEquals(['quantity' => 10, 'privatePrice' => 1.5], $cForecast[$keyNavet]['composition'], 'avec son volume et son prix');
		$this->assertFalse($cForecast[$keyNavet]['replacesValue'], 'et cochée');
		$this->assertFalse($cForecast->offsetExists(ForecastCompositionLib::getKey($plants['D'], new \reference\Plant(), Forecast::KG)), 'la ligne retirée n\'est pas proposée');
		$this->assertFalse($cForecast->offsetExists(ForecastCompositionLib::getKey($plants['E'], new \reference\Plant(), Forecast::KG)), 'un volume qui arrondit à zéro n\'est pas proposé');

	}

	/**
	 * La route écrit les valeurs postées des lignes cochées : une valeur saisie est remplacée, la ligne décochée reste
	 * telle quelle, la ligne retirée n'est ni écrite ni remise, et l'espèce absente entre au prévisionnel, après la
	 * copie de son espèce du référentiel, toutes ses ventes aux particuliers.
	 */
	public function testUpdate(): void {

		if($this->assertDecorPresent($this->requirePlantShared('navet'), 'le navet du référentiel') === FALSE) {
			return;
		}

		[$eCompositionPlan, $plants, $ePlantReference] = $this->createPlan();

		$this->createForecast($plants['A'], Forecast::KG, 15, 9.0);
		$this->createForecast($plants['B'], Forecast::BUNCH, 7, 2.0);
		$this->createForecast($plants['D'], Forecast::KG, 3, NULL, hidden: TRUE);

		$keyA = ForecastCompositionLib::getKey($plants['A'], new \reference\Plant(), Forecast::KG);
		$keyB = ForecastCompositionLib::getKey($plants['B'], new \reference\Plant(), Forecast::BUNCH);
		$keyD = ForecastCompositionLib::getKey($plants['D'], new \reference\Plant(), Forecast::KG);
		$keyNavet = ForecastCompositionLib::getKey(new Plant(), $ePlantReference, Forecast::UNIT);

		$action = $this->run($this->getAdmin(), [
			'forecasts' => [$keyA, $keyD, $keyNavet],
			'quantity' => [$keyB => '10', $keyD => '12', $keyNavet => '11'],
			'privatePrice' => [$keyA => '3,80', $keyD => '2', $keyNavet => '1,5'],
			'quantityShown' => [$keyB => '7', $keyD => '3', $keyNavet => ''],
			'privatePriceShown' => [$keyA => '9.00', $keyD => '', $keyNavet => ''],
		]);

		$this->assertEquals(\ReloadAction::class, get_debug_type($action), 'la reprise recharge l\'écran');

		$eForecastA = $this->getForecast($plants['A'], Forecast::KG);
		$this->assertEquals([15, 3.8], [$eForecastA['quantity'], $eForecastA['privatePrice']], 'le prix saisi est remplacé par le prix posté, le volume égal reste');
		$this->assertEquals(40, $eForecastA['privatePart'], 'la ligne existante garde sa répartition');

		$eForecastB = $this->getForecast($plants['B'], Forecast::BUNCH);
		$this->assertEquals([7, 2.0], [$eForecastB['quantity'], $eForecastB['privatePrice']], 'la ligne décochée n\'est pas écrite');

		$eForecastD = $this->getForecast($plants['D'], Forecast::KG);
		$this->assertEquals([3, NULL, TRUE], [$eForecastD['quantity'], $eForecastD['privatePrice'], $eForecastD['hidden']], 'la ligne retirée n\'est ni écrite ni remise');

		$ePlantCopy = Plant::model()->select('id')->whereStructure($this->eStructure)->whereReference($ePlantReference)->get();
		$this->assertTrue($ePlantCopy->notEmpty(), 'l\'espèce du référentiel est recopiée chez la structure');

		$eForecastNavet = $this->getForecast($ePlantCopy, Forecast::UNIT);
		$this->assertEquals([11, 1.5, 100, 0], [$eForecastNavet['quantity'], $eForecastNavet['privatePrice'], $eForecastNavet['privatePart'], $eForecastNavet['proPart']], 'la ligne créée porte les valeurs postées, toutes ses ventes aux particuliers');

	}

	/**
	 * Une valeur qu'un autre geste a changée depuis l'ouverture du dialogue reste la sienne : la route ne remplace que
	 * la valeur affichée, postée avec le champ, et un champ posté sans elle n'est pas écrit.
	 */
	public function testUpdateKeepsValueWrittenMeanwhile(): void {

		[$eCompositionPlan, $plants] = $this->createPlan();

		$eForecastA = $this->createForecast($plants['A'], Forecast::KG, 20, 9.0);
		$this->createForecast($plants['B'], Forecast::BUNCH, 7, 2.0);

		$keyA = ForecastCompositionLib::getKey($plants['A'], new \reference\Plant(), Forecast::KG);
		$keyB = ForecastCompositionLib::getKey($plants['B'], new \reference\Plant(), Forecast::BUNCH);

		// Le dialogue s'est ouvert sur 20 kg à 9 €, puis un autre geste écrit 25 kg
		Forecast::model()->whereId($eForecastA['id'])->update(['quantity' => 25]);

		$action = $this->run($this->getAdmin(), [
			'forecasts' => [$keyA, $keyB],
			'quantity' => [$keyA => '15', $keyB => '10'],
			'privatePrice' => [$keyA => '3,75'],
			'quantityShown' => [$keyA => '20'],
			'privatePriceShown' => [$keyA => '9.00'],
		]);

		$this->assertEquals(\ReloadAction::class, get_debug_type($action), 'la reprise passe');

		$eForecastA = $this->getForecast($plants['A'], Forecast::KG);
		$this->assertEquals([25, 3.75], [$eForecastA['quantity'], $eForecastA['privatePrice']], 'le volume changé entre-temps est gardé, le prix que rien n\'a changé est écrit');

		$eForecastB = $this->getForecast($plants['B'], Forecast::BUNCH);
		$this->assertEquals(7, $eForecastB['quantity'], 'un volume posté sans la valeur affichée n\'est pas écrit');

	}

	/**
	 * Un volume qui n'est pas un entier est refusé par le build() de la prévision, et rien n'est écrit ; une reprise
	 * sans aucune valeur postée est refusée aussi.
	 */
	public function testUpdateInvalid(): void {

		[$eCompositionPlan, $plants] = $this->createPlan();

		$keyA = ForecastCompositionLib::getKey($plants['A'], new \reference\Plant(), Forecast::KG);
		$keyB = ForecastCompositionLib::getKey($plants['B'], new \reference\Plant(), Forecast::BUNCH);

		$fw = new \FailWatch();

		$action = $this->run($this->getAdmin(), [
			'forecasts' => [$keyA, $keyB],
			'quantity' => [$keyA => '15', $keyB => 'beaucoup'],
			'quantityShown' => [$keyA => '', $keyB => ''],
		]);

		$this->assertFalse($action instanceof \ReloadAction, 'un volume illisible arrête la reprise');
		$this->assertTrue($fw->has('Forecast::quantity.check'), 'par l\'erreur du volume');
		$this->assertTrue($this->getForecast($plants['A'], Forecast::KG)->empty(), 'et aucune ligne n\'est créée, la valide comprise');

		$fw = new \FailWatch();

		$action = $this->run($this->getAdmin(), ['forecasts' => [$keyA], 'quantity' => [$keyA => ' '], 'quantityShown' => [$keyA => '']]);

		$this->assertFalse($action instanceof \ReloadAction, 'une reprise sans valeur n\'écrit rien');
		$this->assertTrue($fw->has('Forecast::compositionEmpty'), 'et le dit');

	}

	/**
	 * Une espèce de la structure qui porte le nom de l'espèce du référentiel sans y être liée empêche sa copie : la
	 * reprise est refusée en le disant, et rien n'est écrit, pas même les autres lignes cochées.
	 */
	public function testUpdatePlantNameTaken(): void {

		if($this->assertDecorPresent($this->requirePlantShared('navet'), 'le navet du référentiel') === FALSE) {
			return;
		}

		[$eCompositionPlan, $plants, $ePlantReference] = $this->createPlan();

		// Le décor pose une espèce propre au nom du navet, comme une structure qui l'a créée elle-même
		$ePlantOwn = new Plant([
			'name' => $ePlantReference['name'],
			'structure' => $this->eStructure,
			'cycle' => Plant::ANNUAL,
		]);

		PlantLib::create($ePlantOwn);

		$keyA = ForecastCompositionLib::getKey($plants['A'], new \reference\Plant(), Forecast::KG);
		$keyNavet = ForecastCompositionLib::getKey(new Plant(), $ePlantReference, Forecast::UNIT);

		$fw = new \FailWatch();

		$action = $this->run($this->getAdmin(), [
			'forecasts' => [$keyA, $keyNavet],
			'quantity' => [$keyA => '15', $keyNavet => '10'],
			'quantityShown' => [$keyA => '', $keyNavet => ''],
		]);

		$this->assertFalse($action instanceof \ReloadAction, 'la reprise est refusée');
		$this->assertTrue($fw->has('Forecast::compositionPlant'), 'par le nom déjà pris');
		$this->assertTrue($this->getForecast($plants['A'], Forecast::KG)->empty(), 'les autres lignes ne sont pas créées');
		$this->assertTrue(Forecast::model()->select('id')->whereStructure($this->eStructure)->wherePlant($ePlantOwn)->get()->empty(), 'l\'espèce propre ne reçoit rien');

	}

	/**
	 * Un membre qui ne gère pas la structure, ou le gérant d'une autre, n'ouvre pas le dialogue et ne reprend rien.
	 */
	public function testRefused(): void {

		[$eCompositionPlan, $plants] = $this->createPlan();

		$keyA = ForecastCompositionLib::getKey($plants['A'], new \reference\Plant(), Forecast::KG);

		foreach(['decor.f1.observateur@example.org', 'decor.f2.admin@example.org'] as $email) {

			$eUser = \user\User::model()->select(\user\User::getSelection())->whereEmail($email)->get();

			if($this->assertDecorPresent($eUser->notEmpty(), $email) === FALSE) {
				continue;
			}

			$action = $this->run($eUser, ['forecasts' => [$keyA], 'quantity' => [$keyA => '15'], 'quantityShown' => [$keyA => '']]);

			$this->assertFalse($action instanceof \ReloadAction, $email.' ne reprend rien');
			$this->assertTrue($this->getForecast($plants['A'], Forecast::KG)->empty(), 'pour '.$email.', aucune ligne n\'est créée');

			$action = $this->run($eUser, [], 'composition');

			$this->assertFalse($action instanceof \ViewAction, $email.' n\'ouvre pas le dialogue');

		}

		$action = $this->run($this->getAdmin(), [], 'composition');

		$this->assertTrue($action instanceof \ViewAction, 'qui gère la structure ouvre le dialogue');

	}

	private function run(\user\User $eUser, array $input, string $page = 'doUpdateComposition'): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		$method = ($page === 'composition') ? 'GET' : 'POST';

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];

		$values = ['structure' => (string)$this->eStructure['id'], 'season' => (string)$this->getSeason()] + $input;

		$_GET = ($method === 'GET') ? $values : [];
		$_POST = ($method === 'POST') ? $values : [];
		$_REQUEST = $values;

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		try {
			\Page::execute([['plant/forecast', $page, [], NULL]], $data);
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$requestMethod->setValue(NULL, $requestMethodBefore);
			\user\ConnectionLib::setOnline($this->getMember());
			\structure\MemberLib::clearCache();
			\dev\ErrorPhpLib::resetHiddenParameters();
		}

		throw new \Exception('plant/forecast:'.$page.' n\'a levé aucune action');

	}

}
?>
