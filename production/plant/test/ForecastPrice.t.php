<?php
namespace plant;

/**
 * La reprise des prix moyens vendus dans la Saisie du prévisionnel (`ForecastPriceLib`) : les prix d'une saison sont
 * proposés, vides ou saisis, dans l'unité de la prévision et dans la base de la Saisie (particuliers toutes taxes
 * comprises chez une structure redevable de la TVA, professionnels hors taxes), sauf celui qui vaut déjà le prix
 * moyen, et le prix posté est écrit par qui gère la structure. Un prix changé depuis l'ouverture du panneau reste
 * celui de l'autre geste.
 *
 * Les routes se jouent sur la structure du décor (F1), dans la transaction du test. Les ventes sont des tableaux
 * écrits à la main, dans la forme de `selling\AnalyzeLib::getStructurePlantsByMonthBetween()`.
 *
 * Lancement : dev/test package=plant file=ForecastPrice
 */
class ForecastPriceTest extends \series\SeriesFixtureTest {

	private function createForecast(Plant $ePlant, string $unit = Forecast::KG, ?float $privatePrice = NULL, ?float $proPrice = NULL, ?int $season = NULL, bool $hidden = FALSE): Forecast {

		$eForecast = new Forecast([
			'structure' => $this->eStructure,
			'season' => $season ?? $this->getSeason(),
			'plant' => $ePlant,
			'unit' => $unit,
			'quantity' => 100,
			'privatePrice' => $privatePrice,
			'privatePart' => 50,
			'proPrice' => $proPrice,
			'proPart' => 50,
			'hidden' => $hidden,
		]);

		// Sans ForecastLib::create() ni build() : le décor pose une prévision valide, dont il veut exactement les valeurs
		Forecast::model()->insert($eForecast);

		return $eForecast;

	}

	private function getPrices(Forecast $eForecast): array {

		$eForecast = Forecast::model()->select(['privatePrice', 'proPrice'])->whereId($eForecast['id'])->get();

		return [$eForecast['privatePrice'], $eForecast['proPrice']];

	}

	private function sale(int $plant, string $type, ?string $unit, float $amount, float $amountIncludingVat, float $volume): array {

		return [
			'plant' => $plant,
			'type' => $type,
			'unit' => ($unit === NULL) ? new \product\Unit() : new \product\Unit(['id' => crc32($unit), 'fqn' => $unit]),
			'month' => '2026-05',
			'amount' => $amount,
			'amountIncludingVat' => $amountIncludingVat,
			'volume' => $volume,
		];

	}

	/**
	 * Le prix moyen est le montant rapporté au volume, par espèce, par unité et par canal, tous mois confondus. Les
	 * particuliers d'une structure redevable sont lus sur le montant toutes taxes comprises, les professionnels toujours
	 * hors taxes. Un volume nul ou négatif (avoirs), une vente sans unité et une vente dans une unité propre à la structure,
	 * sans fqn, ne donnent pas de prix.
	 */
	public function testAveragePrices(): void {

		$sales = [
			$this->sale(1, \selling\Sale::PRIVATE, 'kg', 100.0, 105.5, 40.0),
			$this->sale(1, \selling\Sale::PRIVATE, 'kg', 100.0, 105.5, 10.0),
			$this->sale(1, \selling\Sale::PRO, 'kg', 60.0, 63.3, 30.0),
			$this->sale(1, \selling\Sale::PRO, 'bunch', 30.0, 31.65, 20.0),
			$this->sale(2, \selling\Sale::PRIVATE, 'kg', -10.0, -10.55, -5.0),
			$this->sale(3, \selling\Sale::PRO, NULL, 50.0, 52.75, 10.0),
			['unit' => new \product\Unit(['id' => 99, 'fqn' => NULL])] + $this->sale(4, \selling\Sale::PRO, NULL, 50.0, 52.75, 10.0),
		];

		$this->assertEquals([
			1 => [
				'kg' => [\selling\Sale::PRIVATE => 4.22, \selling\Sale::PRO => 2.0],
				'bunch' => [\selling\Sale::PRO => 1.5],
			],
		], ForecastSoldLib::getAveragePrices($sales, privateIncludingVat: TRUE), 'structure redevable : particuliers TTC, professionnels HT');

		$this->assertEquals(4.0, ForecastSoldLib::getAveragePrices($sales, privateIncludingVat: FALSE)[1]['kg'][\selling\Sale::PRIVATE], 'structure non redevable : particuliers sur le montant hors taxes');

	}

	/**
	 * La liste proposée : les prévisions de la saison dont l'espèce a un prix moyen dans leur unité, autre que leur
	 * prix. Un prix saisi différent est proposé, sur une ligne décochée dès qu'elle remplacerait un prix saisi, même
	 * avec un prix vide à remplir ; un prix égal au prix moyen ne l'est pas, ni une espèce masquée, ni une autre
	 * saison, ni une autre unité.
	 */
	public function testProposed(): void {

		$ePlantEmpty = $this->createPlant();
		$ePlantHalf = $this->createPlant();
		$ePlantFull = $this->createPlant();
		$ePlantEqual = $this->createPlant();
		$ePlantOneEqual = $this->createPlant();
		$ePlantHidden = $this->createPlant();
		$ePlantUnit = $this->createPlant();
		$ePlantSeason = $this->createPlant();

		$eForecastEmpty = $this->createForecast($ePlantEmpty);
		$eForecastHalf = $this->createForecast($ePlantHalf, privatePrice: 9.0);
		$eForecastFull = $this->createForecast($ePlantFull, privatePrice: 9.0, proPrice: 8.0);
		$this->createForecast($ePlantEqual, privatePrice: 4.22, proPrice: 2.0);
		$eForecastOneEqual = $this->createForecast($ePlantOneEqual, privatePrice: 4.22, proPrice: 8.0);
		$this->createForecast($ePlantHidden, hidden: TRUE);
		$this->createForecast($ePlantUnit, unit: Forecast::BUNCH);
		$this->createForecast($ePlantSeason, season: $this->getSeason() - 1);

		$both = [\selling\Sale::PRIVATE => 4.224, \selling\Sale::PRO => 2.0];

		$prices = [];
		foreach([$ePlantEmpty, $ePlantHalf, $ePlantFull, $ePlantEqual, $ePlantOneEqual, $ePlantHidden, $ePlantUnit, $ePlantSeason] as $ePlant) {
			$prices[$ePlant['id']]['kg'] = $both;
		}

		$cForecast = ForecastPriceLib::getProposed(ForecastPriceLib::getCandidates($this->eStructure, $this->getSeason()), $prices);

		$ids = $cForecast->getIds();
		sort($ids);

		$this->assertEquals([$eForecastEmpty['id'], $eForecastHalf['id'], $eForecastFull['id'], $eForecastOneEqual['id']], $ids, 'les prévisions dont un prix diffère du prix moyen dans leur unité sont proposées, celle aux deux prix égaux non');
		$this->assertEquals([\selling\Sale::PRIVATE => 4.22, \selling\Sale::PRO => 2.0], $cForecast[$eForecastEmpty['id']]['pricesSold'], 'les deux prix vides sont proposés, au centime');
		$this->assertFalse($cForecast[$eForecastEmpty['id']]['replacesPrice'], 'la ligne aux prix vides est cochée');
		$this->assertEquals([\selling\Sale::PRIVATE => 4.22, \selling\Sale::PRO => 2.0], $cForecast[$eForecastHalf['id']]['pricesSold'], 'le prix déjà saisi est proposé avec le prix vide');
		$this->assertTrue($cForecast[$eForecastHalf['id']]['replacesPrice'], 'la ligne qui remplit un prix vide et remplace un prix saisi est décochée');
		$this->assertEquals([\selling\Sale::PRIVATE => 4.22, \selling\Sale::PRO => 2.0], $cForecast[$eForecastFull['id']]['pricesSold'], 'les prix saisis différents sont proposés');
		$this->assertTrue($cForecast[$eForecastFull['id']]['replacesPrice'], 'la ligne qui ne remplace que des prix saisis est décochée');
		$this->assertEquals([\selling\Sale::PRIVATE => NULL, \selling\Sale::PRO => 2.0], $cForecast[$eForecastOneEqual['id']]['pricesSold'], 'le prix égal au prix moyen n\'est pas proposé, l\'autre l\'est');
		$this->assertTrue($cForecast[$eForecastOneEqual['id']]['replacesPrice'], 'et la ligne est décochée');

		$this->assertEquals(0, ForecastPriceLib::getProposed(ForecastPriceLib::getCandidates($this->eStructure, $this->getSeason()), [$ePlantEmpty['id'] => ['kg' => [\selling\Sale::PRIVATE => 0.004]]])->count(), 'un prix moyen sous le centime n\'est pas proposé');

	}

	/**
	 * La route écrit les prix postés des lignes cochées, et eux seuls, en remplaçant un prix déjà saisi : la ligne
	 * décochée, le champ vidé, le champ posté sans le prix affiché, la ligne masquée et la prévision d'une autre saison
	 * restent ce qu'ils étaient.
	 */
	public function testUpdate(): void {

		$eForecastChecked = $this->createForecast($this->createPlant());
		$eForecastUnchecked = $this->createForecast($this->createPlant());
		$eForecastHalf = $this->createForecast($this->createPlant(), privatePrice: 9.0);
		$eForecastFull = $this->createForecast($this->createPlant(), privatePrice: 9.0, proPrice: 8.0);
		$eForecastHidden = $this->createForecast($this->createPlant(), privatePrice: 9.0, hidden: TRUE);
		$eForecastSeason = $this->createForecast($this->createPlant(), season: $this->getSeason() - 1);
		$eForecastUnshown = $this->createForecast($this->createPlant(), privatePrice: 9.0);

		$action = $this->run($this->getAdmin(), [
			'forecasts' => [(string)$eForecastChecked['id'], (string)$eForecastHalf['id'], (string)$eForecastFull['id'], (string)$eForecastHidden['id'], (string)$eForecastSeason['id'], (string)$eForecastUnshown['id']],
			'privatePrice' => [$eForecastChecked['id'] => '4,22', $eForecastUnchecked['id'] => '5', $eForecastHalf['id'] => '1', $eForecastFull['id'] => '5,30', $eForecastHidden['id'] => '1', $eForecastSeason['id'] => '1', $eForecastUnshown['id'] => '1'],
			'proPrice' => [$eForecastChecked['id'] => '', $eForecastUnchecked['id'] => '5', $eForecastHalf['id'] => '2.5', $eForecastFull['id'] => '', $eForecastSeason['id'] => '1'],
		] + $this->getShown([$eForecastChecked, $eForecastUnchecked, $eForecastHalf, $eForecastFull, $eForecastHidden, $eForecastSeason]));

		$this->assertEquals(\ReloadAction::class, get_debug_type($action), 'la reprise recharge l\'écran');
		$this->assertEquals([4.22, NULL], $this->getPrices($eForecastChecked), 'le prix posté est écrit, le champ vidé reste à saisir');
		$this->assertEquals([NULL, NULL], $this->getPrices($eForecastUnchecked), 'la ligne décochée n\'est pas écrite');
		$this->assertEquals([1.0, 2.5], $this->getPrices($eForecastHalf), 'le prix déjà saisi est remplacé, le prix vide est écrit');
		$this->assertEquals([5.3, 8.0], $this->getPrices($eForecastFull), 'le prix saisi posté est remplacé, celui dont le champ est vidé reste le sien');
		$this->assertEquals([9.0, NULL], $this->getPrices($eForecastHidden), 'la ligne masquée n\'est pas écrite');
		$this->assertEquals([NULL, NULL], $this->getPrices($eForecastSeason), 'la prévision d\'une autre saison n\'est pas écrite');
		$this->assertEquals([9.0, NULL], $this->getPrices($eForecastUnshown), 'un champ posté sans le prix affiché n\'est pas écrit');

	}

	/**
	 * Un prix qu'un autre geste a changé depuis l'ouverture du panneau reste le sien, qu'il ait été vide ou saisi à
	 * l'ouverture : la route ne remplace que le prix que le panneau affichait, posté avec le champ.
	 */
	public function testUpdateKeepsPriceWrittenMeanwhile(): void {

		$eForecast = $this->createForecast($this->createPlant(), proPrice: 7.0);
		$eForecastControl = $this->createForecast($this->createPlant(), proPrice: 7.0);

		// Le panneau s'ouvre sur les prix de la base
		$shown = $this->getShown([$eForecast, $eForecastControl]);

		Forecast::model()->whereId($eForecast['id'])->update(['privatePrice' => 9.0, 'proPrice' => 6.0]);

		$action = $this->run($this->getAdmin(), [
			'forecasts' => [(string)$eForecast['id'], (string)$eForecastControl['id']],
			'privatePrice' => [$eForecast['id'] => '3', $eForecastControl['id'] => '3'],
			'proPrice' => [$eForecast['id'] => '2', $eForecastControl['id'] => '2'],
		] + $shown);

		$this->assertEquals(\ReloadAction::class, get_debug_type($action), 'la reprise passe');
		$this->assertEquals([9.0, 6.0], $this->getPrices($eForecast), 'le prix vide saisi entre-temps et le prix saisi changé entre-temps sont gardés');
		$this->assertEquals([3.0, 2.0], $this->getPrices($eForecastControl), 'la ligne que rien n\'a changée est écrite');

	}

	/**
	 * Les prix que le panneau affiche à son ouverture, postés avec les champs : vide pour un prix vide.
	 */
	private function getShown(array $forecasts): array {

		$shown = ['privatePriceShown' => [], 'proPriceShown' => []];

		foreach($forecasts as $eForecast) {

			[$privatePrice, $proPrice] = $this->getPrices($eForecast);

			$shown['privatePriceShown'][$eForecast['id']] = ($privatePrice === NULL) ? '' : number_format($privatePrice, 2, '.', '');
			$shown['proPriceShown'][$eForecast['id']] = ($proPrice === NULL) ? '' : number_format($proPrice, 2, '.', '');

		}

		return $shown;

	}

	/**
	 * Un prix qui n'est pas un montant est refusé par le build() de la prévision, et rien n'est écrit ; une reprise
	 * sans aucun prix à écrire est refusée aussi.
	 */
	public function testUpdateInvalid(): void {

		$eForecastValid = $this->createForecast($this->createPlant());
		$eForecastInvalid = $this->createForecast($this->createPlant());

		$fw = new \FailWatch();

		$action = $this->run($this->getAdmin(), [
			'forecasts' => [(string)$eForecastValid['id'], (string)$eForecastInvalid['id']],
			'privatePrice' => [$eForecastValid['id'] => '3', $eForecastInvalid['id'] => 'cher'],
		] + $this->getShown([$eForecastValid, $eForecastInvalid]));

		$this->assertFalse($action instanceof \ReloadAction, 'un prix illisible arrête la reprise');
		$this->assertTrue($fw->has('Forecast::privatePrice.check'), 'par l\'erreur du prix');
		$this->assertEquals([NULL, NULL], $this->getPrices($eForecastValid), 'et aucune ligne n\'est écrite, la valide comprise');

		$fw = new \FailWatch();

		$action = $this->run($this->getAdmin(), ['forecasts' => [(string)$eForecastValid['id']], 'privatePrice' => [$eForecastValid['id'] => ' ']] + $this->getShown([$eForecastValid]));

		$this->assertFalse($action instanceof \ReloadAction, 'une reprise sans prix n\'écrit rien');
		$this->assertTrue($fw->has('Forecast::pricesEmpty'), 'et le dit');

	}

	/**
	 * Un membre qui ne gère pas la structure, ou le gérant d'une autre, n'ouvre pas le panneau et ne reprend aucun prix.
	 */
	public function testRefused(): void {

		foreach(['decor.f1.observateur@example.org', 'decor.f2.admin@example.org'] as $email) {

			$eUser = \user\User::model()->select(\user\User::getSelection())->whereEmail($email)->get();

			if($this->assertDecorPresent($eUser->notEmpty(), $email) === FALSE) {
				continue;
			}

			$eForecast = $this->createForecast($this->createPlant());

			$action = $this->run($eUser, ['forecasts' => [(string)$eForecast['id']], 'privatePrice' => [$eForecast['id'] => '3']] + $this->getShown([$eForecast]));

			$this->assertFalse($action instanceof \ReloadAction, $email.' ne reprend pas de prix');
			$this->assertEquals([NULL, NULL], $this->getPrices($eForecast), 'pour '.$email.', le prix reste vide');

			$action = $this->run($eUser, [], 'prices');

			$this->assertFalse($action instanceof \ViewAction, $email.' n\'ouvre pas le panneau');

		}

		$action = $this->run($this->getAdmin(), [], 'prices');

		$this->assertTrue($action instanceof \ViewAction, 'qui gère la structure ouvre le panneau');

	}

	private function run(\user\User $eUser, array $input, string $page = 'doUpdatePrices'): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		$method = ($page === 'prices') ? 'GET' : 'POST';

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
