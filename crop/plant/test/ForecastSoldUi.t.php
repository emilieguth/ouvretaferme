<?php
namespace plant;

/**
 * L'onglet Réalisé du prévisionnel financier : les onglets ne s'affichent qu'à qui peut aussi analyser les ventes
 * (`HeaderUi::getForecastViews()`), et le tableau range chaque espèce dans son groupe, son nom échappé.
 *
 * Les droits sont lus sur F1 sous deux comptes du décor qui analysent la production : Alice, qui analyse aussi les
 * ventes, et David, qui ne les analyse pas.
 *
 * Lancement : dev/test package=plant file=ForecastSoldUi
 */
class ForecastSoldUiTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;

	private \user\User $eUserInitial;

	public function init(): void {
		$this->eUserInitial = \user\ConnectionLib::getOnline();
	}

	public function tearDown(): void {
		\user\ConnectionLib::setOnline($this->eUserInitial);
	}

	/** Sans le droit d'analyser les ventes, la page n'a pas d'onglet ; avec lui, Saisie et Réalisé. */
	public function testViews(): void {

		$eStructure = $this->connect('decor.f1.observateur@example.org');

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure->canAnalyzeProduction(), 'David Décor analyse la production de F1') === FALSE) {
			return;
		}

		$this->assertFalse($eStructure->canAnalyzeCommercialisation(), 'David Décor n\'analyse pas les ventes de F1');
		$this->assertEquals('', \series\HeaderUi::getForecastViews($eStructure, 2026, 'input'));

		$eStructure = $this->connect('decor.f1.admin@example.org');

		$this->assertTrue($eStructure->canAnalyzeCommercialisation(), 'Alice Décor analyse les ventes de F1');

		$views = \series\HeaderUi::getForecastViews($eStructure, 2026, 'sold');

		$this->assertTrue(str_contains($views, 'href="'.\structure\StructureUi::urlCultivationForecast($eStructure, 2026).'"'));
		$this->assertTrue(str_contains($views, 'href="'.\structure\StructureUi::urlCultivationForecastSold($eStructure, 2026).'" class="tab-item selected"'));

	}

	/**
	 * Rien à montrer : l'état vide, sans tableau. Il propose de saisir une vente à qui peut en créer une, Alice, et
	 * pas à David, qui n'écrit pas les ventes de F1.
	 */
	public function testEmpty(): void {

		$create = '/selling/sale:createCollection?structure='.self::STRUCTURE.'"';

		$eStructure = $this->connect('decor.f1.admin@example.org');

		if($this->assertDecorPresent($eStructure->notEmpty() and new \selling\Sale(['structure' => $eStructure])->assertCreate(), 'Alice Décor crée les ventes de F1') === FALSE) {
			return;
		}

		$h = new ForecastSoldUi()->get($eStructure, 2026, $this->getSold([]), ForecastSoldLib::getSearch(NULL));

		$this->assertFalse(str_contains($h, '<table'));
		$this->assertEquals(1, substr_count($h, $create), 'la saisie d\'une vente manque à qui peut en créer une');

		$eStructure = $this->connect('decor.f1.observateur@example.org');

		$this->assertFalse($eStructure->canWriteSelling(), 'David Décor n\'écrit pas les ventes de F1');

		$h = new ForecastSoldUi()->get($eStructure, 2026, $this->getSold([]), ForecastSoldLib::getSearch(NULL));

		$this->assertFalse(str_contains($h, $create), 'la saisie d\'une vente est proposée à qui ne peut pas en créer');

	}

	/**
	 * Un groupe sans espèce n'a pas de titre, chaque espèce a son rang, et son nom passe par encode().
	 */
	public function testGroups(): void {

		$eStructure = new \structure\Structure(['id' => self::STRUCTURE]);

		$cPlant = new \Collection([
			1 => new Plant(['id' => 1, 'fqn' => NULL, 'vignette' => NULL, 'name' => 'Tomate <b>']),
			2 => new Plant(['id' => 2, 'fqn' => NULL, 'vignette' => NULL, 'name' => 'Courge']),
		]);

		$sold = $this->getSold([
			ForecastSoldLib::GOAL => ['sold' => 120.0, 'plants' => [1 => [
				'forecast' => 300.0, 'planned' => 400.0, 'plannedToDate' => 100.0, 'sold' => 120.0,
				'soldCumulated' => ['2026-05' => 50.0, '2026-06' => 120.0, '2026-07' => NULL],
				'prices' => [
					\selling\Sale::PRIVATE => [
						['unit' => new \product\Unit(), 'price' => 3.36, 'forecast' => 3.0],
						['unit' => new \product\Unit(), 'price' => 2.3, 'forecast' => 2.5],
						['unit' => new \product\Unit(), 'price' => 4.01, 'forecast' => 4.0],
						['unit' => new \product\Unit(), 'price' => 7.0, 'forecast' => NULL],
						['unit' => new \product\Unit(), 'price' => 5.0, 'forecast' => 0.0],
					],
					\selling\Sale::PRO => [],
				],
			]]],
			ForecastSoldLib::WITHOUT => ['sold' => 80.0, 'plants' => [2 => [
				'forecast' => NULL, 'planned' => NULL, 'plannedToDate' => NULL, 'sold' => 80.0,
				'soldCumulated' => ['2026-05' => 80.0, '2026-06' => 80.0, '2026-07' => NULL],
				'prices' => [\selling\Sale::PRIVATE => [], \selling\Sale::PRO => []],
			]]],
		]);
		$sold['cPlant'] = $cPlant;

		$h = new ForecastSoldUi()->get($eStructure, 2026, $sold, ForecastSoldLib::getSearch(NULL));

		$this->assertTrue(str_contains($h, s("Avec un objectif")));
		$this->assertTrue(str_contains($h, s("Sans objectif")));
		$this->assertEquals(2, substr_count($h, '<tr class="tr-sub'));
		$this->assertTrue(str_contains($h, 'Tomate &lt;b&gt;'));
		$this->assertFalse(str_contains($h, 'Tomate <b>'));

		// Le graphique de la saison porte sur la seule espèce qui a un objectif, en deux vues
		$this->assertEquals(2, substr_count($h, 'UtilChart.createSeasonReferences('));

		// Le plan de culture, nul sur toute la saison, n'a pas de repère, et aucune des deux vues ne trace l'objectif
		$this->assertFalse(str_contains($h, encode(json_encode(s("Plan de culture")))));
		$this->assertFalse(str_contains($h, encode(json_encode(s("Objectif de vente")))), 'le graphique trace l\'objectif');

		// Une courbe par espèce vendue, vers son objectif en tirets
		$this->assertEquals(2, substr_count($h, 'class="util-curve"'));
		$this->assertEquals(1, substr_count($h, 'util-curve-limit-dashed'));
		// Chaque repère porte l'icône de sa colonne, que le survol montre : la plante sur le plan de culture, la cible sur
		// l'objectif, la seconde après la première
		$this->assertEquals(2, substr_count($h, '<span class="util-curve-limit-icon"'));
		$this->assertTrue(strpos($h, ForecastUi::getCultivatedIcon().'</span>') < strpos($h, ForecastUi::getGoalIcon().'</span>'));
		// La courbe de la courge, sans repère, a aussi son cadre, pour partir du même bord que celle de la tomate
		$this->assertEquals(2, substr_count($h, '<span class="util-curve-frame">'));

		// L'écart au prix prévu, au bureau puis dans la carte : un caret vert au-dessus, rouge en dessous, aucun à
		// écart nul. La bulle du prix donne le prix prévu et l'écart arrondi à l'unité, en pastille : +12 %, -8 %, et « = »
		// sur le châssis nu.
		// Sans prix prévu, ou devant un prix prévu nul, ni caret ni bulle
		$this->assertEquals(2, substr_count($h, '<span class="color-success">'.\Asset::icon('caret-up-fill')));
		$this->assertEquals(2, substr_count($h, '<span class="color-danger">'.\Asset::icon('caret-down-fill')));
		$this->assertEquals(7, substr_count($h, 'data-dropdown-hover="true"'));
		$this->assertEquals(2, substr_count($h, 'util-variation-up">+12 %<'));
		$this->assertEquals(2, substr_count($h, 'util-variation-down">-8 %<'));
		$this->assertEquals(2, substr_count($h, '<span class="util-variation">=</span>'));
		$this->assertFalse(str_contains($h, 'util-variation-neutral'), 'un écart nul garde un ton');

		// L'écart des ventes au plan de culture à date, à côté du montant : 120 pour 100 prévus à ce mois, et non pour
		// les 400 de la saison ; rien sans plan de culture à date
		$this->assertEquals(1, substr_count($h, 'util-variation-up">+20 %<'));
		$this->assertEquals(7, substr_count($h, 'class="util-variation'));
		$this->assertFalse(str_contains($h, '<span></span></div>'), 'une piste sans pastille garde un nœud vide');

	}

	/**
	 * Chez une structure redevable de la TVA, les deux colonnes de prix et les deux noms de la carte disent leur base ;
	 * sans TVA, rien.
	 */
	public function testTaxes(): void {

		$eStructure = new \structure\Structure(['id' => self::STRUCTURE]);

		$groups = [
			ForecastSoldLib::GOAL => ['sold' => 120.0, 'plants' => [1 => [
				'forecast' => 300.0, 'planned' => NULL, 'plannedToDate' => NULL, 'sold' => 120.0,
				'soldCumulated' => ['2026-05' => 50.0, '2026-06' => 120.0, '2026-07' => NULL],
				'prices' => [\selling\Sale::PRIVATE => [['unit' => new \product\Unit(), 'price' => 7.0, 'forecast' => NULL]], \selling\Sale::PRO => []],
			]]],
		];
		$cPlant = new \Collection([1 => new Plant(['id' => 1, 'fqn' => NULL, 'vignette' => NULL, 'name' => 'Tomate'])]);

		$h = new ForecastSoldUi()->getList($eStructure, 2026, $groups, $cPlant, ForecastSoldLib::getSearch(NULL), TRUE);

		$this->assertEquals(2, substr_count($h, \product\ProductUi::getTaxes('private')));
		$this->assertEquals(2, substr_count($h, \product\ProductUi::getTaxes('pro')));

		$h = new ForecastSoldUi()->getList($eStructure, 2026, $groups, $cPlant, ForecastSoldLib::getSearch(NULL));

		$this->assertFalse(str_contains($h, \product\ProductUi::getTaxes('private')));
		$this->assertFalse(str_contains($h, \product\ProductUi::getTaxes('pro')));

	}

	/**
	 * Sans vente, l'écart au plan de culture à date n'existe pas : le tiret du montant ouvre le menu, sans pastille,
	 * qui donne seul le plan à date de l'espèce. Un réalisé nul garde sa pastille, « -100 % » devant son plan à date.
	 * L'annotation du groupe suit les ventes : des avoirs qui les effacent écrivent « 0 € réalisés », sans aucune vente
	 * elle n'écrit rien.
	 */
	public function testWithoutSales(): void {

		$eStructure = new \structure\Structure(['id' => self::STRUCTURE]);

		$cPlant = new \Collection([1 => new Plant(['id' => 1, 'fqn' => NULL, 'vignette' => NULL, 'name' => 'Tomate'])]);

		$group = fn(?float $sold, ?float $plannedToDate, float $groupSold) => [ForecastSoldLib::GOAL => ['sold' => $groupSold, 'plants' => [1 => [
			'forecast' => 300.0, 'planned' => 400.0, 'plannedToDate' => $plannedToDate, 'sold' => $sold,
			'soldCumulated' => ['2026-05' => 0.0, '2026-06' => 0.0, '2026-07' => NULL],
			'prices' => [\selling\Sale::PRIVATE => [], \selling\Sale::PRO => []],
		]]]];

		$list = fn(array $groups) => new ForecastSoldUi()->getList($eStructure, 2026, $groups, $cPlant, ForecastSoldLib::getSearch(NULL));

		$none = '<span data-dropdown="bottom" data-dropdown-hover="true">'.ForecastUi::getNone().'</span>';
		$menu = '<div class="dropdown-text dropdown-info">'.s("Plan de culture à date").' <b>'.\util\TextUi::money(100.0, precision: 0).'</b></div>';
		$annotation = fn(float $value) => '<span class="util-annotation">'.s("{value} réalisés", \util\TextUi::money($value, precision: 0)).'</span>';

		// Sans vente : le tiret du montant ouvre le menu du plan à date, il n'y a ni pastille, ni second tiret, ni annotation
		$h = $list($group(NULL, 100.0, 0.0));

		$this->assertEquals(1, substr_count($h, $none), 'le tiret du montant ouvre le menu');
		$this->assertEquals(1, substr_count($h, $menu), 'qui donne le plan à date');
		$this->assertTrue(str_contains($h, $none.'<div class="dropdown-list">'), 'rien entre le tiret et le menu : la place de la pastille reste vide');
		$this->assertFalse(str_contains($h, 'util-quick'), 'sans util-quick');
		$this->assertFalse(str_contains($h, 'class="util-variation'), 'aucun écart sans vente');
		$this->assertFalse(str_contains($h, trim(s("{value} réalisés", ''))), 'aucune annotation sans vente');

		// Un réalisé nul, des avoirs qui effacent les ventes : l'écart s'écrit, l'annotation aussi
		$h = $list($group(0.0, 100.0, 0.0));

		$this->assertEquals(0, substr_count($h, $none), 'un réalisé nul garde sa pastille');
		$this->assertEquals(1, substr_count($h, 'util-variation-down">-100 %<'));
		$this->assertEquals(1, substr_count($h, $annotation(0.0)), 'le groupe écrit 0 € réalisés');

		// Un réalisé négatif
		$h = $list($group(-20.0, 100.0, -20.0));

		$this->assertEquals(1, substr_count($h, 'util-variation-down">-120 %<'));
		$this->assertEquals(1, substr_count($h, $annotation(-20.0)), 'le groupe écrit son réalisé négatif');

		// Sans plan à date, ni pastille ni menu, avec ou sans vente
		foreach([NULL, 50.0] as $sold) {
			$h = $list($group($sold, NULL, $sold ?? 0.0));
			$this->assertFalse(str_contains($h, 'util-quick'), 'sans plan à date, rien ne s\'ouvre');
			$this->assertFalse(str_contains($h, 'data-dropdown-hover'), 'ni menu');
		}

	}

	/** Sans espèce qui ait un objectif, la saison n'a pas de graphique. */
	public function testSeasonWithoutGoal(): void {

		$eStructure = new \structure\Structure(['id' => self::STRUCTURE]);

		$sold = $this->getSold([
			ForecastSoldLib::WITHOUT => ['sold' => 80.0, 'plants' => [2 => [
				'forecast' => NULL, 'planned' => NULL, 'plannedToDate' => NULL, 'sold' => 0.0,
				'soldCumulated' => ['2026-05' => 0.0, '2026-06' => 0.0, '2026-07' => NULL],
				'prices' => [\selling\Sale::PRIVATE => [], \selling\Sale::PRO => []],
			]]],
		]);
		$sold['cPlant'] = new \Collection([2 => new Plant(['id' => 2, 'fqn' => NULL, 'vignette' => NULL, 'name' => 'Courge'])]);

		$h = new ForecastSoldUi()->get($eStructure, 2026, $sold, ForecastSoldLib::getSearch(NULL));

		$this->assertFalse(str_contains($h, 'UtilChart.createSeasonReferences('));
		$this->assertFalse(str_contains($h, 'class="util-curve"'));
		$this->assertFalse(str_contains($h, 'util-table-stack-block'));

	}

	private function connect(string $email): \structure\Structure {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

		\user\ConnectionLib::setOnline($eUser);

		return \structure\StructureLib::getById(self::STRUCTURE);

	}

	private function getSold(array $groups): array {

		$empty = ['sold' => 0.0, 'plants' => []];

		return [
			'months' => ['2026-05', '2026-06', '2026-07'],
			'groups' => [
				ForecastSoldLib::GOAL => $groups[ForecastSoldLib::GOAL] ?? $empty,
				ForecastSoldLib::WITHOUT => $groups[ForecastSoldLib::WITHOUT] ?? $empty,
			],
			'season' => [
				'monthly' => ['sold' => [50.0, 70.0, NULL], 'planned' => [0.0, 0.0, 0.0]],
				'cumulated' => ['sold' => [50.0, 120.0, NULL], 'planned' => [0.0, 0.0, 0.0]],
			],
			'totals' => [
				'forecast' => 300.0, 'plannedToDate' => 0.0, 'sold' => 200.0,
			],
			'cPlant' => new \Collection(),
		];

	}

}
?>
