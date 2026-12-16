<?php
namespace plant;

/**
 * Retirer une ligne du prévisionnel d'une saison (`hidden`) : elle seule quitte le tableau et ses totaux, l'autre unité
 * de son espèce reste, l'ouverture de l'écran ne la recrée pas alors qu'elle est cultivée, et « Remettre » la rend
 * telle qu'elle était. L'ajouter de nouveau la remet aussi. Seul qui gère la structure retire ou remet. La saison
 * suivante, ouverte vide, ne recopie que les lignes que la précédente garde au tableau.
 *
 * Les routes se jouent sur la structure du décor (F1), dans la transaction du test.
 *
 * Lancement : dev/test package=plant file=ForecastHide
 */
class ForecastHideTest extends \series\SeriesFixtureTest {

	private function createForecast(Plant $ePlant, string $unit, int $quantity, ?int $season = NULL): Forecast {

		$eForecast = new Forecast([
			'structure' => $this->eStructure,
			'season' => $season ?? $this->getSeason(),
			'plant' => $ePlant,
			'unit' => $unit,
			'quantity' => $quantity,
			'privatePrice' => 2.0,
			'privatePart' => 100,
			'proPrice' => NULL,
			'proPart' => 0,
		]);

		// Sans ForecastLib::create() ni build() : le décor pose une prévision valide, dont il veut exactement les valeurs
		Forecast::model()->insert($eForecast);

		return $eForecast;

	}

	private function getForecast(Forecast $eForecast): Forecast {

		return Forecast::model()
			->select(['id', 'unit', 'quantity', 'privatePrice', 'privatePart', 'proPrice', 'proPart', 'hidden'])
			->whereId($eForecast['id'])
			->get();

	}

	private function countForecasts(Plant $ePlant): int {

		return Forecast::model()
			->whereStructure($this->eStructure)
			->whereSeason($this->getSeason())
			->wherePlant($ePlant)
			->count();

	}

	/**
	 * Ce qu'un ajout construit par le panneau porte : la ligne, puis le volume, les prix et la répartition du formulaire.
	 */
	private function getCreated(Plant $ePlant, string $unit, ?int $quantity, ?float $privatePrice, int $privatePart = 100): Forecast {

		return new Forecast([
			'structure' => $this->eStructure,
			'season' => $this->getSeason(),
			'plant' => $ePlant,
			'unit' => $unit,
			'quantity' => $quantity,
			'privatePrice' => $privatePrice,
			'privatePart' => $privatePart,
			'proPrice' => NULL,
			'proPart' => 100 - $privatePart,
		]);

	}

	/**
	 * Retirer vaut pour la ligne seule, et pour cette saison : l'autre unité de l'espèce reste au tableau et aux totaux,
	 * la liste des lignes retirées nomme la ligne, puis « Remettre » rend le tableau d'avant.
	 */
	public function testHideAndShow(): void {

		// Les montants du cas sont ceux d'une structure qui n'est pas redevable de la TVA (`ForecastVatTest` pour l'autre)
		$this->setHasVat(FALSE);

		$ePlant = $this->createPlant();
		$eForecastKg = $this->createForecast($ePlant, Forecast::KG, 100);
		$eForecastUnit = $this->createForecast($ePlant, Forecast::UNIT, 50);

		$read = fn() => ForecastLib::getReadOnlyWithCultivations($this->eStructure, $this->getSeason());
		$totals = fn() => ForecastLib::getTotals($read());
		$before = $totals();

		$action = $this->run('doHide', $eForecastUnit, $this->getAdmin());

		$this->assertEquals(\ReloadAction::class, get_debug_type($action), 'retirer recharge l\'écran');
		$this->assertTrue($this->getForecast($eForecastUnit)['hidden'], 'la ligne à la pièce est retirée');
		$this->assertFalse($this->getForecast($eForecastKg)['hidden'], 'la ligne au kg de la même espèce ne l\'est pas');

		$cForecast = $read()[$ePlant['id']] ?? new \Collection();

		$this->assertEquals([Forecast::KG], array_keys($cForecast->getArrayCopy()), 'le tableau garde l\'espèce, dans sa seule unité au kg');

		$ccForecastHidden = ForecastLib::getHidden($this->eStructure, $this->getSeason());

		$this->assertEquals([Forecast::UNIT], array_keys(($ccForecastHidden[$ePlant['id']] ?? new \Collection())->getArrayCopy()), 'la liste des lignes retirées porte la ligne à la pièce, et elle seule');
		$this->assertEquals(round($before['salesForecast'] - 100.0, 2), round($totals()['salesForecast'], 2), 'les ventes visées de la ligne retirée quittent le total, pas celles de l\'autre');

		$action = $this->run('doHide', $eForecastUnit, $this->getAdmin());
		$this->assertFalse($action instanceof \ReloadAction, 'une ligne déjà retirée ne l\'est pas de nouveau');

		$action = $this->run('doShow', $eForecastUnit, $this->getAdmin());

		$this->assertEquals(\ReloadAction::class, get_debug_type($action), 'remettre recharge l\'écran');
		$this->assertFalse($this->getForecast($eForecastUnit)['hidden'], 'la ligne est remise');
		$this->assertEquals(round($before['salesForecast'], 2), round($totals()['salesForecast'], 2), 'le total revient à sa valeur');

	}

	/**
	 * La reprise des prix vendus (`ForecastPriceLib::getCandidates()`) ne propose que les lignes au tableau : la ligne
	 * retirée en sort, l'autre unité de l'espèce y reste, et « Remettre » la rend à la reprise.
	 */
	public function testHiddenLeavesPrices(): void {

		$ePlant = $this->createPlant();
		$eForecastKg = $this->createForecast($ePlant, Forecast::KG, 100);
		$eForecastUnit = $this->createForecast($ePlant, Forecast::UNIT, 50);

		$missing = fn() => array_values(array_intersect(
			[$eForecastKg['id'], $eForecastUnit['id']],
			ForecastPriceLib::getCandidates($this->eStructure, $this->getSeason())->getIds()
		));

		$this->assertEquals([$eForecastKg['id'], $eForecastUnit['id']], $missing(), 'les deux lignes sont proposées');

		$this->run('doHide', $eForecastUnit, $this->getAdmin());

		$this->assertEquals([$eForecastKg['id']], $missing(), 'la ligne retirée n\'est plus proposée, celle au kg le reste');

		$this->run('doShow', $eForecastUnit, $this->getAdmin());

		$this->assertEquals([$eForecastKg['id'], $eForecastUnit['id']], $missing(), 'remise, elle est de nouveau proposée');

	}

	/**
	 * Une ligne retirée et cultivée dans la saison : l'ouverture de l'écran ne la recrée pas, et la saison n'est pas
	 * prise pour vide, qui recopierait celle d'avant.
	 */
	public function testOpeningKeepsHidden(): void {

		$eCultivation = $this->getCultivation();
		$ePlant = $eCultivation['plant'];

		$cccCultivation = \series\CultivationLib::getForForecast($this->eStructure, $this->getSeason());
		$ccForecast = ForecastLib::getByStructure($this->eStructure, $this->getSeason(), $cccCultivation);

		$count = fn() => Forecast::model()->whereStructure($this->eStructure)->whereSeason($this->getSeason())->count();

		if($this->assertTrue($ccForecast->offsetExists($ePlant['id']), 'l\'ouverture sème la prévision de l\'espèce cultivée') === FALSE) {
			return;
		}

		$cForecast = $ccForecast[$ePlant['id']];

		foreach($cForecast as $eForecast) {
			ForecastLib::updateHidden($eForecast, TRUE);
		}

		$before = $count();

		$ccForecast = ForecastLib::getByStructure($this->eStructure, $this->getSeason(), $cccCultivation);

		$this->assertFalse($ccForecast->offsetExists($ePlant['id']), 'la ligne retirée n\'est pas au tableau');
		$this->assertEquals($before, $count(), 'et l\'ouverture ne crée aucune prévision');

	}

	/**
	 * Une saison neuve recopie la dernière saison sans ses lignes retirées : la ligne au kg revient, celle à la pièce non.
	 * Les saisons du cas sont loin devant celle du décor, pour que la dernière saison de la structure soit la leur.
	 */
	public function testNextSeasonCopiesActiveOnly(): void {

		$season = $this->getSeason() + 50;

		if($this->assertDecorPresent($this->countSeason($season) + $this->countSeason($season + 1) === 0, 'les saisons '.$season.' et '.($season + 1).' sans prévision') === FALSE) {
			return;
		}

		$ePlant = $this->createPlant();
		$this->createForecast($ePlant, Forecast::KG, 100, $season);
		$eForecastUnit = $this->createForecast($ePlant, Forecast::UNIT, 50, $season);

		ForecastLib::updateHidden($eForecastUnit, TRUE);

		$ccForecast = ForecastLib::getByStructure($this->eStructure, $season + 1, new \Collection());

		$this->assertEquals([Forecast::KG], array_keys(($ccForecast[$ePlant['id']] ?? new \Collection())->getArrayCopy()), 'la saison suivante reprend la ligne au kg, pas celle à la pièce retirée');
		$this->assertEquals(1, $this->countSeason($season + 1), 'une seule ligne est copiée');
		$this->assertEquals(0, ForecastLib::getHidden($this->eStructure, $season + 1)->count(), 'la ligne retirée n\'est pas copiée retirée non plus');

	}

	/**
	 * Une dernière saison dont toutes les lignes sont retirées ne laisse rien à recopier : la saison suivante s'ouvre vide,
	 * sans remonter à une saison plus ancienne.
	 */
	public function testNextSeasonAfterAllHidden(): void {

		$season = $this->getSeason() + 50;

		if($this->assertDecorPresent($this->countSeason($season - 1) + $this->countSeason($season) + $this->countSeason($season + 1) === 0, 'les saisons '.($season - 1).' à '.($season + 1).' sans prévision') === FALSE) {
			return;
		}

		$ePlant = $this->createPlant();
		$this->createForecast($ePlant, Forecast::KG, 100, $season - 1);
		$eForecastKg = $this->createForecast($ePlant, Forecast::KG, 100, $season);

		ForecastLib::updateHidden($eForecastKg, TRUE);

		$ccForecast = ForecastLib::getByStructure($this->eStructure, $season + 1, new \Collection());

		$this->assertTrue($ccForecast->empty(), 'la saison suivante s\'ouvre vide');
		$this->assertEquals(0, $this->countSeason($season + 1), 'sans aucune ligne copiée');

	}

	private function countSeason(int $season): int {

		return Forecast::model()
			->whereStructure($this->eStructure)
			->whereSeason($season)
			->count();

	}

	/**
	 * Ajouter une autre unité d'une espèce dont une ligne est retirée crée la ligne, sans toucher à la ligne retirée.
	 */
	public function testCreateOtherUnit(): void {

		$ePlant = $this->createPlant();
		$eForecastKg = $this->createForecast($ePlant, Forecast::KG, 100);

		ForecastLib::updateHidden($eForecastKg, TRUE);

		$fw = new \FailWatch();

		ForecastLib::create($this->getCreated($ePlant, Forecast::UNIT, 10, 1.0));

		$this->assertTrue($fw->ok(), 'l\'ajout de l\'autre unité est accepté');
		$this->assertEquals(2, $this->countForecasts($ePlant), 'la ligne à la pièce est créée');

		$eForecastKgAfter = $this->getForecast($eForecastKg);

		$this->assertTrue($eForecastKgAfter['hidden'], 'la ligne au kg reste retirée');
		$this->assertEquals(100, $eForecastKgAfter['quantity'], 'avec son objectif');

	}

	/**
	 * Ajouter une ligne retirée la remet, avec les valeurs du formulaire dès qu'il en porte une, telle qu'elle était
	 * quand il est laissé vide. Une ligne présente au tableau reste refusée en doublon.
	 */
	public function testCreateShowsHidden(): void {

		$ePlant = $this->createPlant();
		$eForecastKg = $this->createForecast($ePlant, Forecast::KG, 100);
		$eForecastUnit = $this->createForecast($ePlant, Forecast::UNIT, 50);

		ForecastLib::updateHidden($eForecastKg, TRUE);
		ForecastLib::updateHidden($eForecastUnit, TRUE);

		$fw = new \FailWatch();

		ForecastLib::create($this->getCreated($ePlant, Forecast::KG, 30, 4.5, 60));

		$eForecastKgAfter = $this->getForecast($eForecastKg);

		$this->assertTrue($fw->ok(), 'l\'ajout d\'une ligne retirée est accepté');
		$this->assertEquals(2, $this->countForecasts($ePlant), 'sans créer de ligne');
		$this->assertFalse($eForecastKgAfter['hidden'], 'la ligne au kg est remise');
		$this->assertEquals([30, 4.5, 60, 40], [$eForecastKgAfter['quantity'], $eForecastKgAfter['privatePrice'], $eForecastKgAfter['privatePart'], $eForecastKgAfter['proPart']], 'avec le volume, le prix et la répartition saisis');
		$this->assertTrue($this->getForecast($eForecastUnit)['hidden'], 'la ligne à la pièce reste retirée');

		ForecastLib::create($this->getCreated($ePlant, Forecast::UNIT, NULL, NULL));

		$eForecastUnitAfter = $this->getForecast($eForecastUnit);

		$this->assertFalse($eForecastUnitAfter['hidden'], 'un ajout sans valeur remet aussi la ligne');
		$this->assertEquals([50, 2.0, 100], [$eForecastUnitAfter['quantity'], $eForecastUnitAfter['privatePrice'], $eForecastUnitAfter['privatePart']], 'telle qu\'elle a été retirée');

		ForecastLib::create($this->getCreated($ePlant, Forecast::KG, 10, 1.0));

		$this->assertTrue($fw->has('Forecast::plant.duplicate'), 'une ligne présente au tableau reste refusée en doublon');
		$this->assertEquals(30, $this->getForecast($eForecastKg)['quantity'], 'et n\'est pas réécrite');

	}

	/**
	 * Le panneau et la barre de part ne s'ouvrent pas sur une ligne retirée, qui n'est écrite qu'une fois remise ; ceux
	 * de l'autre unité de l'espèce restent ouverts.
	 */
	public function testHiddenNotWritable(): void {

		$ePlant = $this->createPlant();
		$eForecastKg = $this->createForecast($ePlant, Forecast::KG, 100);
		$eForecastUnit = $this->createForecast($ePlant, Forecast::UNIT, 50);

		ForecastLib::updateHidden($eForecastKg, TRUE);

		$action = $this->run('doUpdatePart', $eForecastKg, $this->getAdmin(), ['id' => $eForecastKg['id'], 'privatePart' => '30']);
		$this->assertFalse($action instanceof \ViewAction, 'la barre tirée sur une ligne retirée n\'enregistre rien');

		$post = fn(Forecast $eForecast) => [
			'season' => (string)$this->getSeason(),
			'plant' => (string)$ePlant['id'],
			'unit' => $eForecast['unit'],
			'quantity' => [$eForecast['id'] => '7'],
			'privatePart' => [$eForecast['id'] => '30'],
			'privatePrice' => [$eForecast['id'] => '3'],
			'proPrice' => [$eForecast['id'] => '3'],
		];

		$action = $this->run('doUpdatePlant', $eForecastKg, $this->getAdmin(), $post($eForecastKg));
		$this->assertFalse($action instanceof \ViewAction, 'ni son panneau');

		$eForecastKgAfter = $this->getForecast($eForecastKg);
		$this->assertEquals([100, 100], [$eForecastKgAfter['quantity'], $eForecastKgAfter['privatePart']], 'la ligne retirée est inchangée');

		$action = $this->run('doUpdatePlant', $eForecastUnit, $this->getAdmin(), $post($eForecastUnit));
		$this->assertTrue($action instanceof \ViewAction, 'le panneau de l\'autre unité enregistre');
		$this->assertEquals(7, $this->getForecast($eForecastUnit)['quantity'], 'son objectif');

	}

	/**
	 * Une ligne se lit dans la structure et la saison postées : une unité que l'espèce n'y porte pas ne retire rien.
	 */
	public function testUnknownLine(): void {

		$ePlant = $this->createPlant();
		$eForecastKg = $this->createForecast($ePlant, Forecast::KG, 100);

		foreach([Forecast::UNIT, 'nimporte', ''] as $unit) {

			$action = $this->run('doHide', $eForecastKg, $this->getAdmin(), ['season' => (string)$this->getSeason(), 'plant' => (string)$ePlant['id'], 'unit' => $unit]);

			$this->assertFalse($action instanceof \ReloadAction, 'l\'unité « '.$unit.' » ne retire rien');

		}

		$action = $this->run('doHide', $eForecastKg, $this->getAdmin(), ['season' => (string)($this->getSeason() - 1), 'plant' => (string)$ePlant['id'], 'unit' => Forecast::KG]);

		$this->assertFalse($action instanceof \ReloadAction, 'une saison où la ligne n\'existe pas non plus');
		$this->assertFalse($this->getForecast($eForecastKg)['hidden'], 'la ligne reste au tableau');

	}

	/**
	 * Un membre qui ne gère pas la structure, ou le gérant d'une autre, ne retire ni ne remet.
	 */
	public function testRefused(): void {

		foreach(['decor.f1.observateur@example.org', 'decor.f2.admin@example.org'] as $email) {

			$eUser = \user\User::model()->select(\user\User::getSelection())->whereEmail($email)->get();

			if($this->assertDecorPresent($eUser->notEmpty(), $email) === FALSE) {
				continue;
			}

			$ePlant = $this->createPlant();
			$eForecast = $this->createForecast($ePlant, Forecast::KG, 100);

			$action = $this->run('doHide', $eForecast, $eUser);

			$this->assertFalse($action instanceof \ReloadAction, $email.' ne retire pas');
			$this->assertFalse($this->getForecast($eForecast)['hidden'], 'pour '.$email.', la ligne reste au tableau');

			ForecastLib::updateHidden($eForecast, TRUE);

			$action = $this->run('doShow', $eForecast, $eUser);

			$this->assertFalse($action instanceof \ReloadAction, $email.' ne remet pas');
			$this->assertTrue($this->getForecast($eForecast)['hidden'], 'pour '.$email.', la ligne reste retirée');

		}

	}

	private function run(string $page, Forecast $eForecast, \user\User $eUser, ?array $input = NULL): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];

		$_POST = $_REQUEST = ['structure' => (string)$this->eStructure['id']] + ($input ?? [
			'season' => (string)$this->getSeason(),
			'plant' => (string)$eForecast['plant']['id'],
			'unit' => $eForecast['unit'],
		]);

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
