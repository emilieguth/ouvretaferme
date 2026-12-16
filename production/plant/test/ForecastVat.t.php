<?php
namespace plant;

/**
 * La TVA du prévisionnel : chez une structure redevable, le prix aux particuliers est lu toutes taxes comprises et
 * ramené hors taxes au taux réduit dans chaque montant de ventes (tableau, totaux, tête, panneau, export), et l'écran
 * dit la base de chaque prix et de chaque montant. Une structure qui n'est pas redevable garde ses montants et ne lit
 * aucune base.
 *
 * Lancement : dev/test package=plant file=ForecastVat
 */
class ForecastVatTest extends \series\SeriesFixtureTest {

	private function createForecast(): Forecast {

		$eForecast = new Forecast([
			'structure' => $this->eStructure,
			'season' => $this->getSeason(),
			'plant' => $this->createPlant(),
			'unit' => Forecast::KG,
			'quantity' => 100,
			'privatePrice' => 4.22,
			'privatePart' => 50,
			'proPrice' => 2.0,
			'proPart' => 50,
		]);

		// Sans ForecastLib::create() ni build() : le décor pose une prévision valide, dont il veut exactement les valeurs
		Forecast::model()->insert($eForecast);

		return $eForecast;

	}

	private function read(Forecast $eForecast): array {

		[$ccForecast, $month, $monthTotals] = ForecastLib::getRefresh($this->eStructure, $this->getSeason());

		return [$ccForecast, $ccForecast[$eForecast['plant']['id']], $month, $monthTotals];

	}

	/**
	 * 50 kg à 2 € aux professionnels et 50 kg à 4,22 € aux particuliers : 311 € prix tels quels, 300 € une fois les
	 * 4,22 € ramenés à 4 € hors taxes.
	 */
	public function testSales(): void {

		$eForecast = $this->createForecast();

		$this->setHasVat(TRUE);

		[$ccForecast, $cForecast, , $monthTotals] = $this->read($eForecast);
		$eForecastRead = $cForecast->first();

		$this->assertEquals(5.5, $eForecastRead['privateVatRate'], 'une structure redevable lit ses prix aux particuliers au taux réduit');
		$this->assertEquals(300.0, round($eForecastRead['salesForecast'], 2), 'les ventes de l\'objectif sont hors taxes');
		$this->assertEquals(round(ForecastLib::getTotals($ccForecast)['salesForecast'], 2), round($monthTotals['forecastTotal'], 2), 'et la tête compte la somme des lignes');

		$line = first(array_filter(CsvLib::getExportForecast($ccForecast), fn(array $line) => $line[0] === $eForecastRead['plant']['name']));

		$this->assertEquals(['4,22', '2', '100', '300'], array_slice($line, 2, 4), 'l\'export garde les prix saisis et rend les ventes hors taxes');

		$this->setHasVat(FALSE);

		[$ccForecast, $cForecast, , $monthTotals] = $this->read($eForecast);
		$eForecastRead = $cForecast->first();

		$this->assertEquals(0.0, $eForecastRead['privateVatRate'], 'une structure qui n\'est pas redevable n\'a rien à retirer');
		$this->assertEquals(311.0, round($eForecastRead['salesForecast'], 2), 'ses ventes prennent le prix tel quel');
		$this->assertEquals(round(ForecastLib::getTotals($ccForecast)['salesForecast'], 2), round($monthTotals['forecastTotal'], 2), 'et la tête compte la somme des lignes');

		$eForecastRead = Forecast::model()
			->select(['privatePrice', 'proPrice'])
			->whereId($eForecast['id'])
			->get();

		$this->assertEquals([4.22, 2.0], [$eForecastRead['privatePrice'], $eForecastRead['proPrice']], 'aucune lecture ne touche aux prix enregistrés');

	}

	/**
	 * La base de chaque prix et de chaque montant, à l'écran, dans le panneau, le PDF et le tableur.
	 */
	public function testTaxes(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eForecast = $this->createForecast();
		$season = $this->getSeason();

		$render = function() use($eForecast, $season): array {

			[$ccForecast, $cForecast, $month, $monthTotals] = $this->read($eForecast);

			// L'espèce du panneau, lue comme sa route la lit (plant/forecast, `$loadPlant`)
			$ePlant = PlantLib::getById($eForecast['plant']['id']);
			$ePlant['structure'] = $this->eStructure;
			$ePlant['storageDefault'] = PlantLib::getStorageDefault($ePlant);

			return [
				'panel' => new ForecastUi()->getPlant($this->eStructure, $season, $ePlant, $cForecast->first())->body,
				'pdf' => new PdfUi()->getForecast($this->eStructure, $season, $ccForecast, ForecastLib::getTotals($ccForecast), new ForecastMonthUi()->getPdfFigures($ccForecast->count(), $month, $monthTotals)),
				'xlsx' => first(new CsvUi()->getForecastXlsx($this->eStructure, $season, $ccForecast, ForecastLib::getTotals($ccForecast)))['rows'][0],
			];

		};

		$including = '<span class="util-annotation">'.\product\ProductUi::getTaxes('private').'</span>';
		$excluding = '<span class="util-annotation">'.\product\ProductUi::getTaxes('pro').'</span>';

		$this->setHasVat(TRUE);

		$with = $render();

		$this->assertTrue(str_contains($with['panel'], 'data-vat-rate="5.5"') and str_contains($with['panel'], 'data-taxes="'.\product\ProductUi::getTaxes('pro').'"'), 'le panneau donne à forecast.js le taux et la base de ses ventes');
		// 50 kg à 4 € hors taxes aux particuliers, 50 kg à 2 € aux professionnels
		$this->assertTrue(str_contains($with['panel'], \util\TextUi::money(200.0, precision: 0)) and str_contains($with['panel'], \util\TextUi::money(100.0, precision: 0)) and str_contains($with['panel'], \util\TextUi::money(300.0, precision: 0)), 'les ventes du panneau sont hors taxes, comme leur somme');
		$this->assertTrue(str_contains($with['pdf'], s("Particuliers").' '.$including) and str_contains($with['pdf'], s("Ventes").' '.$excluding), 'le PDF aussi');
		$this->assertTrue(str_contains($with['pdf'], '<div class="pdf-figure-label">'.encode(s("Objectifs de vente")).'</div>'), 'sa tuile ne dit pas sa base, que les colonnes portent');
		$this->assertEquals([s("Prix particulier (€ TTC)"), s("Prix pro (€ HT)"), s("Objectif, ventes (€ HT)"), s("Plan de culture, ventes (€ HT)")], [$with['xlsx'][2], $with['xlsx'][3], $with['xlsx'][5], $with['xlsx'][8]], 'et le tableur');

		$this->setHasVat(FALSE);

		$without = $render();

		$this->assertFalse(str_contains($without['pdf'], $including) or str_contains($without['pdf'], $excluding), 'le PDF ne dit aucune base à une structure qui n\'est pas redevable');

		$this->assertTrue(str_contains($without['panel'], 'data-vat-rate="0"') and str_contains($without['panel'], 'data-taxes=""'), 'le panneau ne retire rien');
		$this->assertTrue(str_contains($without['panel'], \util\TextUi::money(211.0, precision: 0)), '50 kg à 4,22 € aux particuliers, prix tel quel');
		$this->assertEquals([s("Prix particulier (€)"), s("Prix pro (€)")], [$without['xlsx'][2], $without['xlsx'][3]], 'le tableur aussi');

	}

}
?>
