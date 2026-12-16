<?php
namespace dashboard;

/**
 * La tête H2 de l'accueil (chantier dashboard, L10) : la date en titre, puis la file que la colonne de
 * gauche a reprise (L45), et le bilan de l'année, un bloc de « Bilan » depuis L161.
 * L'écart du bilan se prouve dans `Variation.t.php`, sur la donnée (`DashboardLib::getVariation()`).
 *
 * Ce qui s'y prouve :
 *
 * 1. la file n'existe qu'avec une ligne, et hors de la tête ;
 * 2. une ligne en retard ne se rend pas comme une ligne à l'heure ;
 * 3. le bilan est un bloc de « Bilan », rendu par `getBlock()` comme les autres ;
 * 4. le bilan rapporte son écart à l'an dernier, et met son graphique à l'échelle de son maximum.
 *
 * Aucune base ouverte : les contributions sont fabriquées à la main, la structure F1 ne sert qu'à
 * nommer les adresses.
 *
 * Lancement : dev/test package=dashboard file=Head
 */
class HeadTest extends \Test {

	public function testTheQueueExistsOnlyWithALine(): void {

		$eStructure = $this->getStructure();
		$today = ['date' => '2026-10-05', 'week' => '2026-W41', 'weekFrom' => '2026-10-05', 'weekTo' => '2026-10-11'];

		$html = new DashboardUi()->getBoard($eStructure, [], [], ['column' => DashboardSetting::TODO, 'chosen' => TRUE], $today);

		$this->assertFalse(str_contains($html, 'dashboard-queue"'), 'sans ligne, pas de file');

		$queue = [DashboardSetting::QUEUE => ['selling-preparing' => ['declaration' => ['section' => 'commercialisation'], 'data' => ['sales' => 2, 'turnover' => 300, 'day' => '2026-10-05', 'today' => '2026-10-05', 'tomorrow' => '2026-10-06', 'waitingDays' => 0], 'url' => '/ventes']]];

		$html = new DashboardUi()->getBoard($eStructure, [], $queue, ['column' => DashboardSetting::TODO, 'chosen' => TRUE], $today);

		$this->assertTrue(str_contains($html, 'dashboard-queue"'), 'avec une ligne, la file');
		$this->assertTrue(strpos($html, 'dashboard-queue"') > strpos($html, 'dashboard-columns'), 'la file est dans les colonnes, hors de la tête');
		$this->assertTrue(str_contains($html, 'id="dashboard-block-selling-preparing"'), 'la ligne');
		$this->assertTrue(str_contains($html, 'href="/ventes"'), 'le geste de la ligne');

	}

	public function testALateLineStandsOut(): void {

		$ui = new DashboardUi();

		$onTime = $ui->getQueueLine(3, 'factures', 'pourquoi', 0);

		$this->assertTrue($onTime !== $ui->getQueueLine(3, 'factures', 'pourquoi', 2), 'en retard');
		$this->assertEquals($onTime, $ui->getQueueLine(3, 'factures', 'pourquoi', NULL), 'sans échéance comme à l\'heure');

	}

	/** Le bilan est un bloc de « Bilan » : il paraît seul, sans file ni autre bloc, et rien ne paraît sans lui. */
	public function testTheBilanIsABlockOfTheBilanColumn(): void {

		$eStructure = $this->getStructure();

		// Les mots du pied lisent le droit d'analyse sur la structure que la page connecte.
		\structure\Structure::setConnected($eStructure);
		$today = ['date' => '2026-09-21', 'week' => '2026-W39', 'weekFrom' => '2026-09-21', 'weekTo' => '2026-09-27'];

		// La déclaration du package, complétée des défauts que le socle lui pose (`DashboardLib::getBlocks()`) :
		// `+` garde ce que le package déclare, la colonne comprise.
		$declaration = \selling\DashboardLib::getBlocks()['selling-bilan'] + ['column' => DashboardSetting::FOLLOW, 'shape' => DashboardSetting::TILE, 'choose' => FALSE, 'position' => 0, 'views' => [], 'until' => NULL];

		$this->assertEquals(DashboardSetting::REVIEW, $declaration['column'], 'le bilan se range dans « Bilan »');

		$blocks = ['selling-bilan' => ['column' => DashboardSetting::REVIEW, 'declaration' => $declaration, 'data' => self::getBilan(), 'url' => '/ventes', 'chosen' => TRUE, 'frame' => FALSE]];

		$html = new DashboardUi()->getBoard($eStructure, $blocks, [], ['column' => DashboardSetting::TODO, 'chosen' => TRUE], $today);

		$this->assertTrue(str_contains($html, 'id="dashboard-block-selling-bilan"'), 'seul, le bilan paraît');
		$this->assertTrue(str_contains($html, 'href="/ventes"'), 'le geste de pied de la tuile');

		$this->assertFalse(str_contains(new DashboardUi()->getBoard($eStructure, [], [], ['column' => DashboardSetting::TODO, 'chosen' => TRUE], $today), 'dashboard-board'), 'sans bloc ni file, la tête seule');

		\structure\Structure::resetConnected();

	}

	/**
	 * Un bloc qui déclare ses `views` les propose sur son titre, chacune rappelant le bloc sur elle, et
	 * pas en réglage, où le titre replie le bloc.
	 */
	public function testViewsOpenFromTheTitle(): void {

		$eStructure = $this->getStructure();
		$today = ['date' => '2026-09-21', 'week' => '2026-W39', 'weekFrom' => '2026-09-21', 'weekTo' => '2026-09-27'];

		\structure\Structure::setConnected($eStructure);

		$views = \selling\DashboardLib::getBlocks()['selling-top']['views'];

		$this->assertEquals([\selling\SellingSetting::DASHBOARD_TOP_PRODUCT, \selling\SellingSetting::DASHBOARD_TOP_PLANT], $views, 'le palmarès se montre par produit ou par espèce');

		$entry = ['column' => DashboardSetting::REVIEW, 'declaration' => ['section' => 'commercialisation', 'column' => DashboardSetting::REVIEW, 'shape' => DashboardSetting::TILE, 'choose' => FALSE, 'position' => 0, 'views' => $views, 'until' => NULL], 'data' => NULL, 'url' => '/', 'chosen' => TRUE, 'frame' => TRUE];

		$this->assertFalse(str_contains(new DashboardUi()->getBlock($eStructure, 'selling-top', $entry, 'commercialisation', DashboardSetting::REVIEW), PreferenceUi::ACTION_VIEW), 'pas en réglage');

		$entry['data'] = ['view' => \selling\SellingSetting::DASHBOARD_TOP_PLANT, 'month' => 9, 'periods' => ['year' => ['products' => [], 'others' => 0], 'month' => ['products' => [], 'others' => 0]]];
		$entry['frame'] = FALSE;

		$html = new DashboardUi()->getBoard($eStructure, ['selling-top' => $entry], [], ['column' => DashboardSetting::TODO, 'chosen' => TRUE], $today);

		foreach($views as $view) {
			$this->assertTrue(str_contains($html, 'data-ajax="'.PreferenceUi::ACTION_VIEW.'" post-id="'.$eStructure['id'].'" post-name="selling-top" post-view="'.$view.'"'), 'le titre écrit la vue '.$view);
		}

		\structure\Structure::resetConnected();

	}

	/** « Choisir » se pose sur un bloc qui déclare `choose`, et sur aucun autre. */
	public function testOnlyAChooseBlockCarriesChoose(): void {

		$eStructure = $this->getStructure();
		$today = ['date' => '2026-09-21', 'week' => '2026-W39', 'weekFrom' => '2026-09-21', 'weekTo' => '2026-09-27'];

		$blocks = [
			'series-week' => ['column' => DashboardSetting::TODO, 'declaration' => ['section' => 'production', 'column' => DashboardSetting::TODO, 'shape' => DashboardSetting::WIDE, 'choose' => TRUE, 'position' => 0, 'views' => [], 'until' => NULL], 'data' => ['actions' => []], 'url' => '/'],
			'selling-deliveries' => ['column' => DashboardSetting::TODO, 'declaration' => ['section' => 'commercialisation', 'column' => DashboardSetting::TODO, 'shape' => DashboardSetting::WIDE, 'choose' => FALSE, 'position' => 0, 'views' => [], 'until' => NULL], 'data' => NULL, 'url' => '/']
		];

		$html = new DashboardUi()->getBoard($eStructure, $blocks, [], ['column' => DashboardSetting::TODO, 'chosen' => TRUE], $today);

		$this->assertTrue(str_contains($html, 'href="'.DashboardUi::urlChoice($eStructure, 'series-week').'"'), 'sur le bloc qui se choisit');
		$this->assertFalse(str_contains($html, DashboardUi::urlChoice($eStructure, 'selling-deliveries')), 'pas sur les autres');

	}

	public function testTheBilanComparesWithLastYearAndScalesItsChart(): void {

		$html = new \selling\DashboardUi()->render('selling-bilan', $this->getStructure(), self::getBilan());

		$this->assertTrue(str_contains($html, s("sur la même période de {year}", ['year' => 2025])), 'l\'année, rapportée à l\'an dernier');
		$this->assertTrue(str_contains($html, s("{value} HT", \util\TextUi::money(200, precision: 0))), 'l\'échelle sur le maximum, dans l\'unité du package');

	}

	private static function getBilan(): array {

		return [
			'year' => 2026,
			'months' => range(1, 10),
			'turnover' => ['now' => 650, 'variation' => 100, 'bars' => [10, 20, 30, 40, 50, 60, 70, 80, 90, 200]]
		];

	}

	private function getStructure(): \structure\Structure {

		return \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

}
?>
