<?php
namespace projection;

/**
 * Le total planifié des séries que le prévisionnel financier propose pour les ventes : la récolte
 * que les cultures de la saison gardent au plan, aux prix et aux parts du prévisionnel des ventes, comme le
 * « Plan de culture » de l'écran de production. Le décor est celui du paquet series, monté dans la
 * transaction de la méthode.
 *
 * Lancement : dev/test package=projection file=SeriesSource
 */
class SeriesSourceTest extends \series\SeriesFixtureTest {

	/**
	 * Une saison lointaine, que la structure hôte ne cultive pas : un total nul se constate alors sur le
	 * décor seul, sans dépendre de ce que la structure prévoit pour l'année en cours. `build()` refuserait
	 * cette saison (`checkSeason`, production/map/module/Configuration.e.php:78) : le décor écrit sans lui, ce
	 * que chaque écriture dit sur place.
	 */
	protected function getSeason(): int {
		return \Clock::year() + 40;
	}

	private function getAmount(float $privateVatRate = 0.0): float {
		return SourceLib::getSeries($this->eStructure, $this->getSeason(), $privateVatRate)['amount'] ?? 0.0;
	}

	/**
	 * Des cultures dont aucune espèce n'a de prix au prévisionnel des ventes ne font pas une source à 0 € :
	 * la ligne des ventes passe aux ventes livrées, et une source non nulle garde sa place devant elles.
	 */
	public function testAZeroTotalIsNoSource(): void {

		$this->assertEquals(NULL, SourceLib::getSeries($this->eStructure, $this->getSeason(), 0.0), 'la saison lointaine part vide');

		$eCultivation = $this->createCultivation();

		// Sans build() : le rendement se saisit à l'écran de la culture, le cas ne veut que 2 kg/m² sur les 100 m² de la série
		$eCultivation['yieldExpected'] = 2.0;
		\series\CultivationLib::update($eCultivation, ['yieldExpected']);

		// Sans build() : le prévisionnel des ventes se saisit case par case, le cas veut une espèce prévue que rien ne cultive
		\plant\ForecastLib::create(new \plant\Forecast([
			'structure' => $this->eStructure,
			'season' => $this->getSeason(),
			'plant' => $this->createPlant(),
			'unit' => \plant\Forecast::KG,
			'quantity' => NULL,
			'proPart' => 100,
			'proPrice' => 2.0,
			'privatePart' => 0,
			'privatePrice' => NULL,
		]));

		$sources = $this->getSalesSources(SourceLib::getSeries($this->eStructure, $this->getSeason(), 0.0));

		$this->assertEquals([SourceLib::SALES], array_keys($sources), 'un prévisionnel et des cultures sans rien en commun ne rapportent rien, et les ventes livrées prennent la ligne');

		// Sans build() : comme plus haut, le prix de l'espèce cultivée d'un coup
		\plant\ForecastLib::create(new \plant\Forecast([
			'structure' => $this->eStructure,
			'season' => $this->getSeason(),
			'plant' => $eCultivation['plant'],
			'unit' => \plant\Forecast::KG,
			'quantity' => NULL,
			'proPart' => 100,
			'proPrice' => 2.0,
			'privatePart' => 0,
			'privatePrice' => NULL,
		]));

		$sources = $this->getSalesSources(SourceLib::getSeries($this->eStructure, $this->getSeason(), 0.0));

		$this->assertEquals([SourceLib::SERIES, SourceLib::SALES], array_keys($sources), 'les séries qui rapportent restent devant les ventes livrées');
		$this->assertEquals(400.0, $sources[SourceLib::SERIES]['amount'], '200 kg planifiés à 2 €');

	}

	/** Les sources de la ligne des ventes, dans leur ordre, quand seules les séries et les ventes livrées en proposent. */
	private function getSalesSources(?array $seriesSource): array {

		$eProjection = new Projection([
			'lines' => [ProjectionLine::SALES],
			'forecastSource' => NULL,
			'seriesSource' => $seriesSource,
			'salesSource' => ['source' => SourceLib::SALES, 'amount' => 98916.0, 'months' => ProjectionSetting::MONTHS],
			'referenceTotals' => NULL,
			'reference' => [],
			'amortizationSource' => NULL,
			'dedicatedFundsSource' => NULL,
			'loansSource' => NULL,
			'openingBalanceSource' => NULL,
			'openingProjectionSource' => NULL,
			'ownerBankSource' => NULL,
			'vatPreviousSource' => NULL,
			'vatPreviousComputedSource' => NULL,
			'vatPreviousProjectionSource' => NULL,
		]);

		return SourceLib::getByLines($eProjection)[ProjectionLine::SALES];

	}

	/**
	 * Une série clôturée à mi-récolte ne compte que pour sa récolte déjà faite : la projection reprend le plan de
	 * culture de la tête du prévisionnel financier, et non la récolte entière (décidé le 2026-12-01).
	 */
	public function testClosedSeriesKeepsHarvestDone(): void {

		$season = $this->getSeason();

		$before = $this->getAmount();

		$eCultivation = $this->createCultivation();

		// Sans build() : le rendement et les semaines se saisissent à l'écran de la culture, le cas veut 2 kg/m² sur les
		// 100 m² de la série, récoltés pour moitié sur une semaine déjà passée ; la saison lointaine ne se fige pas
		// (MySQL refuse d'y régler son horloge), d'où une semaine de l'an dernier pour la moitié faite
		$eCultivation['yieldExpected'] = 2.0;
		$eCultivation['harvestWeeksExpected'] = [(\Clock::year() - 1).'-W20', $season.'-W30'];
		\series\CultivationLib::update($eCultivation, ['yieldExpected', 'harvestWeeksExpected']);

		// Sans build() : le prévisionnel des ventes se saisit case par case, le cas veut d'un coup le prix et les parts
		\plant\ForecastLib::create(new \plant\Forecast([
			'structure' => $this->eStructure,
			'season' => $season,
			'plant' => $eCultivation['plant'],
			'unit' => \plant\Forecast::KG,
			'quantity' => NULL,
			'proPart' => 0,
			'proPrice' => NULL,
			'privatePart' => 100,
			'privatePrice' => 2.0,
		]));

		$this->assertEquals(round($before + 400.0, 2), $this->getAmount(), 'série ouverte, 200 kg à 2 €');

		$this->closeSeries($eCultivation['series']);

		// Au même taux que `getAmount()` : sans lui, la tête du prévisionnel retire la TVA du prix aux particuliers
		$planned = \plant\ForecastMonthLib::getTotals(\plant\ForecastMonthLib::getBySeason($this->eStructure, $season, privateVatRate: 0.0))['plannedTotal'];

		$this->assertEquals(round($before + 200.0, 2), $this->getAmount(), 'série clôturée, 100 kg déjà récoltés à 2 €');
		$this->assertEquals(round($planned, 2), $this->getAmount(), 'la projection égale le plan de culture de la tête du prévisionnel');

	}

	public function testTheSeriesTotal(): void {

		$before = $this->getAmount();
		$beforeExclusive = $this->getAmount(20.0);

		$eCultivation = $this->createCultivation();

		// Sans build() : le rendement se saisit à l'écran de la culture, le cas ne veut que 2 kg/m² sur les 100 m² de la série
		$eCultivation['yieldExpected'] = 2.0;
		\series\CultivationLib::update($eCultivation, ['yieldExpected']);

		$this->assertEquals($before, $this->getAmount(), 'des cultures sans aucun prévisionnel des ventes ne font pas de source');

		// Sans build() : le prévisionnel des ventes se saisit case par case, le cas veut d'un coup le prix et les parts
		$eForecast = new \plant\Forecast([
			'structure' => $this->eStructure,
			'season' => $this->getSeason(),
			'plant' => $eCultivation['plant'],
			'unit' => \plant\Forecast::KG,
			'quantity' => NULL,
			'proPart' => 50,
			'proPrice' => 2.0,
			'privatePart' => 50,
			'privatePrice' => 3.0,
		]);

		\plant\ForecastLib::create($eForecast);

		$this->assertEquals(round($before + 500.0, 2), $this->getAmount(), '200 kg planifiés, moitié à 2 €, moitié à 3 €, sans quantité au prévisionnel');
		$this->assertEquals(round($beforeExclusive + 200.0 + 250.0, 2), $this->getAmount(20.0), 'la part aux particuliers se ramène hors taxes, à 300 € TTC pour 250 € HT');

	}

}
?>
