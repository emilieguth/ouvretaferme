<?php
namespace planning;

/**
 * Les ventes à venir et le stock de chaque espèce (R-Ventes), que lisent le tableau de bord et l'écran
 * Récoltes pour qui les y allume (V47) : ce que `HarvestWeekLib::prepareSales()` compte, sur quelle fenêtre
 * et dans quelle unité, et ce que l'interrupteur « Ventes et stock » écrit.
 *
 * Le décor est monté dans la transaction de la méthode, sur la structure du décor `series` : une espèce,
 * sa culture prévue cette semaine, des produits de l'espèce et des ventes d'un client, posés par
 * `HarvestFixtureTest` (`createProduct()`, `createSaleWith()`). Aucune ligne de la base de dev n'est lue
 * pour ce qu'elle porte.
 *
 * Lancement : dev/test package=planning file=HarvestSales
 */
class HarvestSalesTest extends HarvestFixtureTest {

	/**
	 * La fenêtre est bornée des deux côtés, et part d'aujourd'hui inclus (R-Retours-0510, W) : « Aujourd'hui »
	 * (0) ne garde que la vente du jour, une vente livrée dans X jours compte encore, une vente livrée le
	 * lendemain n'y entre plus. Une vente annulée ne compte pas, quelle que soit sa date.
	 */
	public function testWindow(): void {

		$eCultivation = $this->createCultivationThisWeek();
		$eProduct = $this->createProduct('Produit au kilo', $this->getUnit('kg'));

		$this->createSaleWith($eProduct, 1.0, 0);
		$this->createSaleWith($eProduct, 2.0, 2);
		$this->createSaleWith($eProduct, 4.0, 3);
		$this->createSaleWith($eProduct, 8.0, 14);
		$this->createSaleWith($eProduct, 16.0, 15);
		$this->createSaleWith($eProduct, 32.0, 1, \selling\Sale::CANCELED);

		$this->assertEquals([1.0], $this->getSold($eCultivation, 0), 'aujourd\'hui, la fenêtre ne garde pas la seule vente du jour');
		$this->assertEquals([3.0], $this->getSold($eCultivation, 2), 'à 2 jours, la fenêtre ne garde pas les ventes du jour et du surlendemain');
		$this->assertEquals([7.0], $this->getSold($eCultivation, 3), 'à 3 jours, la fenêtre ne garde pas les ventes du jour, du surlendemain et du jour suivant');
		$this->assertEquals([15.0], $this->getSold($eCultivation, 14), 'à 14 jours, la fenêtre ne s\'arrête pas au quatorzième jour');

	}

	/**
	 * Ce qui est déjà livré ne compte plus (L192) : une vente livrée du jour, ni un marché clôturé le jour
	 * même, dont les lignes restent au profil du marché. Un marché ouvert en caisse ne compte pas davantage :
	 * il est déjà sur l'étal, plus à livrer ni à récolter. Seules restent la vente confirmée et la vente préparée.
	 */
	public function testDeliveredIsGone(): void {

		$eCultivation = $this->createCultivationThisWeek();
		$eProduct = $this->createProduct('Produit au kilo', $this->getUnit('kg'));

		$this->createSaleWith($eProduct, 1.0, 0);
		$this->createSaleWith($eProduct, 2.0, 0, \selling\Sale::PREPARED);
		$this->createSaleWith($eProduct, 4.0, 0, \selling\Sale::DELIVERED);
		$this->createSaleWith($eProduct, 8.0, 0, \selling\Sale::DELIVERED, \selling\Sale::MARKET);
		$this->createSaleWith($eProduct, 16.0, 0, \selling\Sale::SELLING, \selling\Sale::MARKET);

		$this->assertEquals([3.0], $this->getSold($eCultivation, 0), 'le livré du jour et le marché clôturé ne comptent plus, le marché ouvert pas davantage');

	}

	/**
	 * Option éteinte, aucune culture ne porte de chiffre, même quand l'espèce a des ventes et du stock.
	 */
	public function testOff(): void {

		$eCultivation = $this->createCultivationThisWeek();
		$eProduct = $this->createProduct('Produit au kilo', $this->getUnit('kg'), stock: 5.0);

		$this->createSaleWith($eProduct, 3.0, 1);

		$eCultivationListed = $this->getListed($eCultivation, NULL);

		if($this->assertDecorPresent($eCultivationListed->notEmpty(), 'la culture du décor est prévue cette semaine') === FALSE) {
			return;
		}

		$this->assertEquals(['sold' => [], 'stock' => []], $eCultivationListed['sales'], 'l\'option éteinte pose des chiffres sur la culture');

	}

	/**
	 * Deux unités ne s'additionnent jamais : le kilo et la botte restent deux valeurs, chacune avec la sienne.
	 * Deux produits de même unité se cumulent. Le stock ne compte que les produits au suivi actif et à la
	 * quantité saisie, et le contenant d'une famille, qui n'a ni stock ni vente propre, est écarté.
	 */
	public function testUnitsAndStock(): void {

		$eCultivation = $this->createCultivationThisWeek();

		$eUnitKg = $this->getUnit('kg');
		$eUnitBunch = $this->getUnit('bunch');

		if($this->assertDecorPresent($eUnitKg->notEmpty() and $eUnitBunch->notEmpty(), 'la structure '.static::STRUCTURE.' porte les unités « kg » et « bunch »') === FALSE) {
			return;
		}

		$eProductKg = $this->createProduct('Au kilo', $eUnitKg, stock: 10.0);
		$eProductKgOther = $this->createProduct('Au kilo, autre', $eUnitKg, stock: 2.5);
		$eProductBunch = $this->createProduct('En botte', $eUnitBunch);
		$eProductInactive = $this->createProduct('Suivi arrêté', $eUnitKg, stock: 100.0, stockStatus: \product\Product::INACTIVE);
		$this->createProduct('Suivi sans quantité', $eUnitKg, stockStatus: \product\Product::ACTIVE);
		$eProductFamily = $this->createProduct('Contenant de famille', $eUnitKg, stock: 1000.0);

		$this->createSaleWith($eProductKg, 3.0, 1);
		$this->createSaleWith($eProductKgOther, 1.5, 2);
		$this->createSaleWith($eProductBunch, 4.0, 1);
		$this->createSaleWith($eProductInactive, 50.0, 1);

		// Une vente portée par le produit avant qu'il ne devienne contenant, que la vente refuse ensuite
		// (`Item::product.sellable`) : la ligne existe en base quand une famille naît d'un produit déjà vendu.
		$this->createSaleWith($eProductFamily, 500.0, 1);

		// Sans `ProductLib` : une famille réelle demande des variantes construites par le formulaire, dont rien
		// ici ne dépend. Seul compte le compteur `variants`, que `getByPlants()` lit pour écarter le contenant.
		\product\Product::model()->update($eProductFamily, ['variants' => 2]);

		$eCultivationListed = $this->getListed($eCultivation, 7);

		if($this->assertDecorPresent($eCultivationListed->notEmpty(), 'la culture du décor est prévue cette semaine') === FALSE) {
			return;
		}

		$sales = $eCultivationListed['sales'];

		$this->assertEquals([$eUnitKg['id'] => 54.5, $eUnitBunch['id'] => 4.0], array_map(fn($entry) => $entry['value'], $sales['sold']), 'les ventes à venir ne se cumulent pas par unité, ou comptent le contenant');
		$this->assertEquals([$eUnitKg['id'] => 12.5], array_map(fn($entry) => $entry['value'], $sales['stock']), 'le stock compte un produit sans suivi, sans quantité, ou le contenant de famille');
		$this->assertTrue($sales['sold'][$eUnitBunch['id']]['unit']->is($eUnitBunch), 'la botte n\'est pas portée avec sa quantité');

	}

	/**
	 * Un produit suivi en stock à zéro compte un stock de zéro, zéro disant la rupture ; un produit dont le
	 * suivi est arrêté ne compte aucun stock, quelle que soit sa dernière quantité (décidé le 2026-10-05).
	 */
	public function testStockZero(): void {

		$eCultivation = $this->createCultivationThisWeek();
		$eUnitKg = $this->getUnit('kg');

		if($this->assertDecorPresent($eUnitKg->notEmpty(), 'la structure '.static::STRUCTURE.' porte l\'unité « kg »') === FALSE) {
			return;
		}

		$this->createProduct('Suivi à zéro', $eUnitKg, stock: 0.0, stockStatus: \product\Product::ACTIVE);
		$this->createProduct('Suivi arrêté', $eUnitKg, stock: 40.0, stockStatus: \product\Product::INACTIVE);

		$eCultivationListed = $this->getListed($eCultivation, 7);

		if($this->assertDecorPresent($eCultivationListed->notEmpty(), 'la culture du décor est prévue cette semaine') === FALSE) {
			return;
		}

		$this->assertEquals([$eUnitKg['id'] => 0.0], array_map(fn($entry) => $entry['value'], $eCultivationListed['sales']['stock']), 'un stock suivi à zéro est tu, ou un stock au suivi arrêté est compté');

	}

	/**
	 * L'interrupteur « Ventes » écrit la préférence du membre connecté, éteinte par défaut, que l'écran
	 * rechargé relit : allumée, la page compte les ventes sur la fenêtre de la roue et date la fin de cette
	 * fenêtre. Un membre n'écrit pas celle d'un autre.
	 */
	public function testSwitch(): void {

		$eCultivation = $this->createCultivationThisWeek();
		$eProduct = $this->createProduct('Produit au kilo', $this->getUnit('kg'), stock: 5.0);

		$this->createSaleWith($eProduct, 3.0, 1);

		[$document, $data] = $this->render();

		if($this->assertDecorPresent($data->canSales, 'le membre du décor vend sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$switch = $document->querySelector('.field-switch[data-ajax="/structure/member:doUpdatePlanningSales"]');

		if($this->assertTrue($switch !== NULL, 'l\'écran ne porte pas l\'interrupteur des ventes et du stock') === FALSE) {
			return;
		}

		$this->assertEquals('/structure/member:doUpdatePlanningSales', $switch->getAttribute('data-ajax'), 'l\'interrupteur n\'écrit pas la préférence');
		$this->assertEquals('1', $switch->getAttribute('post-view-planning-sales'), 'l\'interrupteur éteint ne propose pas de s\'allumer');
		$this->assertFalse($data->sales, 'les ventes et le stock ne sont pas éteints par défaut');
		$this->assertEquals(NULL, $data->salesDays, 'éteinte, la page compte encore les ventes');
		$this->assertEquals(['sold' => [], 'stock' => []], $data->cCultivation[$eCultivation['id']]['sales'], 'éteinte, la culture porte des chiffres');

		$eMember = \structure\StructureLib::getById($this->eStructure['id'])->getMember();

		$action = $this->executePage('structure/member:doUpdatePlanningSales', ['id' => $eMember['id'], 'viewPlanningSales' => '1'], 'POST');
		$this->assertTrue($action instanceof \ReloadAction, 'le membre n\'écrit pas sa préférence : '.implode(', ', $this->getFails($action)));
		$this->assertTrue($this->getSalesStored($eMember), 'les ventes allumées ne s\'écrivent pas sur le membre');

		\structure\MemberLib::clearCache();

		$action = $this->executePage('ferme/'.$this->eStructure['id'].'/planning/recoltes/'.\Clock::week(), [], 'GET');
		[$data, , $html] = $this->runView('harvestWeek', $action);

		$this->assertTrue($data->sales, 'l\'écran rechargé ne relit pas la préférence');
		$this->assertEquals(7, $data->salesDays, 'la page ne compte pas sur la fenêtre de la roue');
		$this->assertEquals(date('Y-m-d', \Clock::shift('+7 days')), $data->eMember['salesDate'], 'la fin de la fenêtre n\'est pas datée');
		$this->assertEquals(date('Y-m-d', \Clock::shift('+3 days')), $data->eMember['salesDates'][3], 'le menu ne date pas la fin de chaque fenêtre');

		$this->assertTrue(str_contains($html, 'dropdown-toggle planning-harvest-sales-window'), 'l\'en-tête des ventes n\'ouvre pas le menu des fenêtres');
		$this->assertTrue(str_contains($html, s("Ventes jusqu'à")), 'le bouton ne dit pas la fin de la fenêtre');
		$this->assertTrue(str_contains($html, '('.mb_strtolower(\util\DateUi::getDayName((int)date('N', \Clock::shift('+3 days')))).' '.\util\DateUi::numeric(date('Y-m-d', \Clock::shift('+3 days')), \util\DateUi::DAY_MONTH).')'), 'le menu ne dit pas le dernier jour de la fenêtre de 3 jours');
		$this->assertEquals(['sold' => [3.0], 'stock' => [5.0]], array_map(fn($byUnit) => array_values(array_map(fn($entry) => $entry['value'], $byUnit)), $data->cCultivation[$eCultivation['id']]['sales']), 'allumée, la culture ne porte pas les ventes et le stock de son espèce');

		$eMemberOther = \structure\MemberLib::getByStructure($this->eStructure, index: NULL)->find(fn($eMemberStructure) => $eMemberStructure['user']->is($this->getMember()) === FALSE)->first();

		if($this->assertDecorPresent($eMemberOther !== NULL, 'la structure '.static::STRUCTURE.' a un second membre') === FALSE) {
			return;
		}

		$salesOther = $this->getSalesStored($eMemberOther);

		$action = $this->executePage('structure/member:doUpdatePlanningSales', ['id' => $eMemberOther['id'], 'viewPlanningSales' => $salesOther ? '0' : '1'], 'POST');

		$this->assertTrue(($action instanceof \ReloadAction) === FALSE, 'un membre écrit la préférence d\'un autre');
		$this->assertEquals($salesOther, $this->getSalesStored($eMemberOther), 'la préférence d\'un autre membre a changé en base');

		$stockOther = (bool)\structure\Member::model()->select('viewPlanningStock')->whereId($eMemberOther['id'])->getValue('viewPlanningStock');

		$action = $this->executePage('structure/member:doUpdatePlanningStock', ['id' => $eMemberOther['id'], 'viewPlanningStock' => $stockOther ? '0' : '1'], 'POST');

		$this->assertTrue(($action instanceof \ReloadAction) === FALSE, 'un membre écrit la préférence du stock d\'un autre');
		$this->assertEquals($stockOther, (bool)\structure\Member::model()->select('viewPlanningStock')->whereId($eMemberOther['id'])->getValue('viewPlanningStock'), 'la préférence du stock d\'un autre membre a changé en base');

	}

	/**
	 * Les ventes et le stock s'allument chacun à part (décidé le 2026-12-08) : le stock seul garde sa colonne sans les
	 * ventes ni leur fenêtre, les ventes seules sans le stock, et la grille le dit par sa classe.
	 */
	public function testStockApart(): void {

		$this->createCultivationThisWeek();
		$eProduct = $this->createProduct('Produit au kilo', $this->getUnit('kg'), stock: 5.0);

		$this->createSaleWith($eProduct, 3.0, 1);

		[$document, $data] = $this->render();

		if($this->assertDecorPresent($data->canSales, 'le membre du décor vend sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$switch = $document->querySelector('.field-switch[data-ajax="/structure/member:doUpdatePlanningStock"]');

		if($this->assertTrue($switch !== NULL, 'l\'écran ne porte pas l\'interrupteur du stock') === FALSE) {
			return;
		}

		$eMember = \structure\StructureLib::getById($this->eStructure['id'])->getMember();

		$action = $this->executePage('structure/member:doUpdatePlanningStock', ['id' => $eMember['id'], 'viewPlanningStock' => '1'], 'POST');
		$this->assertTrue($action instanceof \ReloadAction, 'le membre n\'écrit pas sa préférence du stock : '.implode(', ', $this->getFails($action)));

		$this->assertTrue((bool)\structure\Member::model()->select('viewPlanningStock')->whereId($eMember['id'])->getValue('viewPlanningStock'), 'le stock allumé ne s\'écrit pas sur le membre');
		$this->assertFalse($this->getSalesStored($eMember), 'allumer le stock allume les ventes');

		\structure\MemberLib::clearCache();

		$action = $this->executePage('ferme/'.$this->eStructure['id'].'/planning/recoltes/'.\Clock::week(), [], 'GET');
		[$data, , $html] = $this->runView('harvestWeek', $action);

		$this->assertTrue($data->sales, 'le stock seul n\'ouvre pas le bloc des ventes et du stock');

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);
		$grid = $document->querySelector('.planning-harvest-grid');

		if($this->assertTrue($grid !== NULL, 'l\'écran n\'a pas de grille') === FALSE) {
			return;
		}

		$this->assertTrue($grid->classList->contains('planning-harvest-grid-no-sold'), 'le stock seul n\'éteint pas la colonne des ventes');
		$this->assertFalse($grid->classList->contains('planning-harvest-grid-no-stock'), 'le stock seul éteint sa colonne');

		\structure\MemberLib::setView('viewPlanningSales', \structure\StructureLib::getById($this->eStructure['id']), TRUE);
		\structure\MemberLib::setView('viewPlanningStock', \structure\StructureLib::getById($this->eStructure['id']), FALSE);

		[$document] = $this->renderKeep();

		$grid = $document->querySelector('.planning-harvest-grid');

		$this->assertTrue($grid !== NULL and $grid->classList->contains('planning-harvest-grid-no-stock') and $grid->classList->contains('planning-harvest-grid-no-sold') === FALSE, 'les ventes seules ne gardent pas leur colonne sans le stock');

	}

	/**
	 * La page rendue sans toucher aux préférences du membre, que `render()` réécrit.
	 */
	private function renderKeep(): array {

		\structure\MemberLib::clearCache();

		$action = $this->executePage('ferme/'.$this->eStructure['id'].'/planning/recoltes/'.\Clock::week(), [], 'GET');
		[$data, , $html] = $this->runView('harvestWeek', $action);

		return [\Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR), $data];

	}

	/**
	 * Allumés, l'intertitre rendu seul comme la réponse d'une saisie le rend est le même que dans la page, ses
	 * chiffres compris (les lignes, `FingerprintTest::testRowAlone()`), et la réponse d'une saisie ne vise que
	 * la liste allumée.
	 */
	public function testRowsAligned(): void {

		$eCultivation = $this->createCultivationThisWeek();
		$eProduct = $this->createProduct('Produit au kilo', $this->getUnit('kg'), stock: 5.0);

		$this->createSaleWith($eProduct, 3.0, 1);

		[$document, $data] = $this->render(sales: TRUE);

		if($this->assertDecorPresent($data->canSales, 'le membre du décor vend sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$this->assertEquals('1', $document->querySelector('#planning-harvest-list')?->getAttribute('data-sales'), 'la liste ne dit pas sa forme à ses requêtes');

		$uiHarvestWeek = new HarvestWeekUi();
		$eCultivationListed = $data->cCultivation[$eCultivation['id']];

		$alone = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$uiHarvestWeek->getSection($eCultivationListed['plant'], $data->days, $data->canCreate, $data->sales, $eCultivationListed['sales']).'</body></html>', LIBXML_NOERROR);

		$id = 'planning-harvest-plant-'.$eCultivationListed['plant']['id'];
		$this->assertEquals($document->saveHtml($document->getElementById($id)), $alone->saveHtml($alone->getElementById($id)), 'l\'intertitre rendu seul diffère de la page');

		[, $instructions] = $this->call('doHarvest', ['cultivation' => $eCultivation['id'], 'date' => \Clock::date(), 'mode' => 'add', 'harvestMore' => '1'], 'POST');

		$list = '#planning-harvest-list[data-week="'.\Clock::week().'"][data-quick="1"][data-entry="series"][data-sales="1"][data-time="'.($this->eStructure->hasTime() ? 1 : 0).'"]';
		$selectors = array_column(array_filter($instructions, fn($instruction) => $instruction[0] !== 'js'), 1);

		$this->assertTrue($selectors !== [], 'la saisie ne redessine rien');
		$this->assertEquals([], array_values(array_filter($selectors, fn($selector) => str_starts_with($selector, $list) === FALSE)), 'la saisie vise une liste éteinte');

	}

	/**
	 * La fenêtre choisie dans l'en-tête de la colonne (V51) s'écrit sur le membre, et la réponse ne redessine
	 * que l'en-tête et la case des ventes de l'intertitre, chacun tel que la page rechargée le rend : la vente
	 * du troisième jour sort d'une fenêtre de deux jours, et « Aujourd'hui » vide la case de l'espèce, qui n'a
	 * rien à livrer ce jour. Le stock n'est pas redessiné. Une fenêtre hors de `PlanningSetting::SALES_DAYS` est
	 * refusée. Ventes éteintes, le choix s'écrit et la réponse ne redessine rien : elle laisse
	 * `PlanningHarvest.align()` recharger la liste restée allumée.
	 */
	public function testSalesDays(): void {

		$eCultivation = $this->createCultivationThisWeek();
		$eProduct = $this->createProduct('Produit au kilo', $this->getUnit('kg'), stock: 5.0);

		$this->createSaleWith($eProduct, 2.0, 1);
		$this->createSaleWith($eProduct, 4.0, 3);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		\structure\MemberLib::setView('viewPlanningSalesDays', $eStructure, 7);

		[, $data] = $this->render(sales: TRUE);

		if($this->assertDecorPresent($data->canSales, 'le membre du décor vend sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eMember = $data->eMember;
		$section = '#planning-harvest-plant-'.$data->cCultivation[$eCultivation['id']]['plant']['id'];

		foreach([2 => [2.0], 0 => []] as $salesDays => $sold) {

			$data = $this->checkSalesDaysAnswered($salesDays, $section, $eMember);

			if($data === NULL) {
				return;
			}

			$this->assertEquals($sold, array_values(array_map(fn($entry) => $entry['value'], $data->cCultivation[$eCultivation['id']]['sales']['sold'])), 'à '.$salesDays.' jours, la case de l\'espèce ne porte pas les ventes de la fenêtre');

		}

		[, , $action] = $this->call('doSalesDays', ['viewPlanningSalesDays' => '6'], 'POST');

		$this->assertTrue($action instanceof \FailAction, 'une fenêtre hors de la liste est acceptée');
		$this->assertEquals(0, $this->getSalesDaysStored($eMember), 'une fenêtre refusée est écrite');

		\structure\MemberLib::setView('viewPlanningSales', $eStructure, FALSE);
		\structure\MemberLib::setView('viewPlanningStock', $eStructure, FALSE);

		[, $instructions, $action] = $this->call('doSalesDays', ['viewPlanningSalesDays' => '14'], 'POST');

		$this->assertTrue($action instanceof \ViewAction, 'ventes éteintes, le choix est refusé : '.implode(', ', $this->getFails($action)));
		$this->assertEquals(14, $this->getSalesDaysStored($eMember), 'ventes éteintes, le choix n\'est pas écrit');
		// Le bloc du bas suit la fenêtre même colonnes éteintes (retour 19) : il est seul redessiné
		$this->assertEquals(['#planning-harvest-sold'], array_map(fn($selector) => substr($selector, strrpos($selector, ' ') + 1), array_column(array_filter($instructions, fn($instruction) => $instruction[0] === 'qs'), 1)), 'ventes éteintes, le choix redessine autre chose que le bloc du bas');
		$this->assertTrue(str_contains(json_encode($instructions), 'PlanningHarvest.align('), 'ventes éteintes, la liste restée allumée ne se recharge pas');

	}

	/**
	 * Le choix d'une fenêtre, et sa réponse comparée à la page rechargée, en-tête et case des ventes de
	 * l'espèce. Rend les données de la page rechargée, ou `NULL` quand le choix est refusé.
	 */
	private function checkSalesDaysAnswered(int $salesDays, string $section, \structure\Member $eMember): ?\stdClass {

		[, $instructions, $action] = $this->call('doSalesDays', ['viewPlanningSalesDays' => (string)$salesDays], 'POST');

		if($this->assertTrue($action instanceof \ViewAction, 'le choix de la fenêtre est refusé : '.implode(', ', $this->getFails($action))) === FALSE) {
			return NULL;
		}

		$this->assertEquals($salesDays, $this->getSalesDaysStored($eMember), 'la fenêtre choisie n\'est pas écrite sur le membre');
		$this->assertTrue(str_contains(json_encode($instructions), 'PlanningHarvest.align('), 'la réponse ne recharge pas une liste restée dans une autre forme');

		$list = '#planning-harvest-list[data-week="'.\Clock::week().'"][data-quick="1"][data-entry="series"][data-sales="1"][data-time="'.($this->eStructure->hasTime() ? 1 : 0).'"]';
		$head = $list.' .util-table-head > .planning-harvest-sales';
		$cell = $list.' '.$section.' > .planning-harvest-sales';

		$outer = [];

		foreach($instructions as $instruction) {
			foreach(($instruction[0] === 'qs') ? $instruction[2] : [] as [$method, $arguments]) {
				$this->assertEquals('outerHtml', $method, 'la réponse fait autre chose que redessiner '.$instruction[1]);
				$outer[$instruction[1]] = $arguments[0];
			}
		}

		$this->assertTrue(array_key_exists($head, $outer) and array_key_exists($cell, $outer), 'à '.$salesDays.' jours, la réponse ne redessine pas l\'en-tête et la case des ventes de l\'espèce');
		$this->assertEquals([], array_values(array_filter(array_keys($outer), fn($selector) => str_contains($selector, 'stock'))), 'la réponse redessine le stock, qui ne dépend pas de la fenêtre');

		[$document, $data] = $this->render(sales: TRUE);

		foreach([$head, $cell] as $selector) {

			$reloaded = $document->querySelector(substr($selector, strlen($list) + 1));
			$answered = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.($outer[$selector] ?? '').'</body></html>', LIBXML_NOERROR)->body->firstElementChild;

			$this->assertEquals(
				($reloaded === NULL) ? '' : $document->saveHtml($reloaded),
				($answered === NULL) ? '' : $answered->ownerDocument->saveHtml($answered),
				'à '.$salesDays.' jours, la réponse rend '.$selector.' autrement que la page rechargée'
			);

		}

		return $data;

	}

	private function getSalesDaysStored(\structure\Member $eMember): int {

		return (int)\structure\Member::model()
			->select('viewPlanningSalesDays')
			->whereId($eMember['id'])
			->getValue('viewPlanningSalesDays');

	}

	private function getSalesStored(\structure\Member $eMember): bool {

		return (bool)\structure\Member::model()
			->select('viewPlanningSales')
			->whereId($eMember['id'])
			->getValue('viewPlanningSales');

	}

	/**
	 * Une culture de la série du décor, sur l'espèce des ventes posée ici, prévue cette semaine.
	 */
	private function createCultivationThisWeek(): \series\Cultivation {

		$eCultivation = $this->createCultivation(ePlant: $this->getPlantSales());

		$eCultivation['harvestPeriodExpected'] = \series\Cultivation::WEEK;
		$eCultivation->build(['harvestWeeksExpected'], ['harvestWeeksExpected' => [\Clock::week()]]);

		\series\CultivationLib::update($eCultivation, ['harvestPeriodExpected', 'harvestWeeksExpected']);

		return $eCultivation;

	}

	/**
	 * La culture telle que la liste de la semaine la porte, l'option allumée sur `$days` jours ou éteinte.
	 */
	private function getListed(\series\Cultivation $eCultivation, ?int $days): \series\Cultivation {

		$cCultivation = HarvestWeekLib::get($this->eStructure, \Clock::week(), $days);

		return $cCultivation->offsetExists($eCultivation['id']) ? $cCultivation[$eCultivation['id']] : new \series\Cultivation();

	}

	/**
	 * Les ventes à venir de la culture, par unité, sur `$days` jours.
	 */
	private function getSold(\series\Cultivation $eCultivation, int $days): array {

		$eCultivationListed = $this->getListed($eCultivation, $days);

		if($eCultivationListed->empty()) {
			$this->assertFail('la culture du décor n\'est pas prévue cette semaine');
			return [];
		}

		return array_values(array_map(fn($entry) => $entry['value'], $eCultivationListed['sales']['sold']));

	}

}
?>
