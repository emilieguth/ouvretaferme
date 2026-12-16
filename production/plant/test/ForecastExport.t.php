<?php
namespace plant;

/**
 * L'export du prévisionnel d'une saison : le CSV et le tableur lisent le tableau sans rien y semer, une ligne par espèce
 * et par unité de vente, et ne s'ouvrent qu'à qui administre la structure. Le tableur ajoute les totaux de la saison.
 *
 * Les routes se jouent sur la structure du décor (F1), dans la transaction du test.
 *
 * Lancement : dev/test package=plant file=ForecastExport
 */
class ForecastExportTest extends \series\SeriesFixtureTest {

	private function createForecast(Plant $ePlant, int $season, ?int $quantity, float $privatePrice, ?float $proPrice): Forecast {

		$eForecast = new Forecast([
			'structure' => $this->eStructure,
			'season' => $season,
			'plant' => $ePlant,
			'unit' => Forecast::KG,
			'quantity' => $quantity,
			'privatePrice' => $privatePrice,
			'privatePart' => ($proPrice === NULL) ? 100 : 50,
			'proPrice' => $proPrice,
			'proPart' => ($proPrice === NULL) ? 0 : 50,
		]);

		// Sans ForecastLib::create() ni build() : le décor pose une prévision valide (parts complémentaires, saison de la
		// structure), dont il veut exactement les valeurs
		Forecast::model()->insert($eForecast);

		return $eForecast;

	}

	/**
	 * Le CSV porte une ligne par prévision de la saison, avec les valeurs de l'écran, et la lecture n'en crée aucune.
	 */
	public function testCsv(): void {

		// Les montants du cas sont ceux d'une structure qui n'est pas redevable de la TVA (`ForecastVatTest` pour l'autre)
		$this->setHasVat(FALSE);

		$ePlant = $this->createPlant();
		$this->createForecast($ePlant, $this->getSeason(), 120, 3.5, 2.5);

		$count = fn() => Forecast::model()->whereStructure($this->eStructure)->count();
		$before = $count();

		$action = $this->run('exportForecast', ['season' => $this->getSeason()], $this->getAdmin());

		$this->assertEquals(\CsvAction::class, get_debug_type($action), 'l\'export rend un fichier');
		$this->assertEquals($before, $count(), 'et ne crée aucune prévision');

		$lines = new \ReflectionProperty(\CsvAction::class, 'lines')->getValue($action);

		$this->assertEquals(new CsvUi()->getExportForecastHeader(), $lines[0], 'la première ligne nomme les colonnes');

		$line = first(array_filter($lines, fn(array $line) => $line[0] === $ePlant['name']));

		$this->assertTrue($line !== NULL, 'l\'espèce de la saison a sa ligne');
		$this->assertEquals([Forecast::KG, '3,5', '2,5', '120', '360'], array_slice($line, 1, 5), 'prix, volume et ventes visées de l\'espèce');

	}

	/**
	 * Le tableur finit par les totaux de la saison, égaux à la somme des lignes, et une valeur que l'écran laisse vide
	 * reste une cellule vide.
	 */
	public function testXlsx(): void {

		$this->setHasVat(FALSE);

		$ePlant = $this->createPlant();
		$this->createForecast($ePlant, $this->getSeason(), 100, 2.0, NULL);

		$ePlantEmpty = $this->createPlant();
		$this->createForecast($ePlantEmpty, $this->getSeason(), NULL, 4.0, NULL);

		$ccForecast = ForecastLib::getReadOnlyWithCultivations($this->eStructure, $this->getSeason());
		$totals = ForecastLib::getTotals($ccForecast);

		$sheets = new CsvUi()->getForecastXlsx($this->eStructure, $this->getSeason(), $ccForecast, $totals);
		$rows = first($sheets)['rows'];

		$sum = 0.0;

		foreach(array_slice($rows, 1, -1) as $row) {
			$sum += $row[5] ?? 0.0;
		}

		$this->assertEquals(round($sum, 2), last($rows)[5], 'le total des ventes visées est la somme des lignes');
		$this->assertEquals(round($totals['salesForecast'], 2), last($rows)[5], 'et celui de ForecastLib::getTotals()');

		$row = first(array_filter($rows, fn(array $row) => $row[0] === $ePlant['name']));
		$this->assertEquals(200.0, $row[5], 'les ventes visées d\'une espèce valent prix fois volume');
		$this->assertEquals(NULL, $row[3], 'un prix pro absent reste vide');

		$row = first(array_filter($rows, fn(array $row) => $row[0] === $ePlantEmpty['name']));
		$this->assertEquals([NULL, NULL], [$row[4], $row[5]], 'une espèce sans volume visé n\'a ni volume ni vente');

	}

	/**
	 * Le CSV et le tableur sont des fichiers de données : un membre qui n'administre pas la structure est refusé, et une
	 * saison hors des bornes de la structure n'existe pas.
	 */
	public function testRights(): void {

		$eUser = \user\UserLib::getByEmail('decor.f1.planning@example.org');

		if($this->assertDecorPresent($eUser->notEmpty(), 'le saisonnier du décor F1') === FALSE) {
			return;
		}

		foreach(['exportForecast', 'exportForecastXlsx'] as $page) {

			$action = $this->run($page, ['season' => $this->getSeason()], $eUser);
			$this->assertEquals(\NotAllowedAction::class, get_debug_type($action), $page.' refuse un membre qui n\'administre pas la structure');

			$action = $this->run($page, ['season' => 1900], $this->getAdmin());
			$this->assertEquals(\NotExistsAction::class, get_debug_type($action), $page.' refuse une saison hors des bornes');

		}

	}

	private function run(string $page, array $input, \user\User $eUser): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];

		$_GET = $_REQUEST = ['structure' => (string)$this->eStructure['id']] + $input;

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		try {
			\Page::execute([['plant/csv', $page, [], NULL]], $data);
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$requestMethod->setValue(NULL, $requestMethodBefore);
			\user\ConnectionLib::setOnline($this->getMember());
			\structure\MemberLib::clearCache();
			\dev\ErrorPhpLib::resetHiddenParameters();
		}

		throw new \Exception('plant/csv:'.$page.' n\'a levé aucune action');

	}

}
?>
