<?php
namespace dashboard;

/**
 * Les trois colonnes de l'accueil (chantier dashboard, L45, lot b, et L69) : « À faire », « À suivre »
 * et « Bilan », chaque bloc rangé dans celle que sa déclaration nomme.
 *
 * Ce qui s'y prouve :
 *
 * 1. un bloc qui ne déclare rien se range dans « À suivre », et la répartition lue dans les
 *    déclarations est celle retenue le 2026-10-14 ;
 * 2. l'écran répartit sans retrier : chaque colonne garde l'ordre où le moteur a rendu ses blocs, et la
 *    cellule porte la teinte de son univers ;
 * 3. la file ouvre « À faire », « Bilan » se range comme les deux autres depuis que le bilan de
 *    l'année est un bloc (L161), et les nouvelles ne sont nulle part ;
 * 4. une colonne sans cellule n'est pas rendue, ni son titre, et un accueil sans rien ne rend aucune
 *    colonne ;
 * 5. le réglage range les mêmes blocs dans les mêmes colonnes et le même ordre que l'accueil, sous la
 *    rangée des univers, et un univers éteint y garde ses cellules (L45, lot e) ;
 * 6. un bloc à découvert suit les trois colonnes, dans la racine que le réglage compte et remplace
 *    (L69).
 *
 * Le refus d'une colonne inconnue, ou de « Bilan », ne se prouve pas ici : `getBlocks()` balaie les
 * packages réels, et aucun test ne peut y glisser une déclaration fautive. La sentinelle lit la valeur
 * de chaque déclaration (`DashboardBlockSentinel.t.php`).
 *
 * Aucune base ouverte au-delà de la structure F1, qui ne sert qu'à nommer les adresses. Les blocs sont
 * des blocs lourds (`data` à `NULL`) : le socle pose leur emplacement sans appeler le `render()` du
 * package, et l'emplacement porte l'identifiant que les contrôles d'ordre lisent.
 *
 * Lancement : dev/test package=dashboard file=Column
 */
class ColumnTest extends \Test {

	const array TODAY = ['date' => '2026-10-05', 'week' => '2026-W41', 'weekFrom' => '2026-10-05', 'weekTo' => '2026-10-11'];

	public function testABlockFollowsUnlessItDeclaresOtherwise(): void {

		$this->assertEquals(DashboardSetting::TODO, DashboardLib::getBlocks()['planning-reminder']['column'], 'un bloc qui demande un geste le déclare et se range dans « À faire »');
		$this->assertEquals(DashboardSetting::FOLLOW, DashboardLib::getBlocks()['selling-unpaid']['column'], 'un bloc qui ne déclare pas de colonne se range dans « À suivre »');

	}

	public function testBlocksAreSplitWithoutBeingSortedAgain(): void {

		$html = $this->getBoard([
			'planning-harvest' => ['production', DashboardSetting::FOLLOW],
			'planning-reminder' => ['production', DashboardSetting::TODO],
			'selling-deliveries' => ['commercialisation', DashboardSetting::TODO],
			'selling-unpaid' => ['commercialisation', DashboardSetting::FOLLOW],
			'bank-reconciliation' => ['accounting', DashboardSetting::TODO]
		]);

		$this->assertEquals(2, preg_match_all('/<div class="dashboard-column[ "]/', $html), 'deux colonnes, « Bilan » n\'ayant rien à montrer');
		$this->assertFalse(str_contains($html, 'dashboard-univers'), 'plus aucune bande sur l\'accueil');

		// Sous 992px, les colonnes passent en onglets (L129) : un par colonne remplie, « À faire » ouvert.
		preg_match_all('/<a class="tab-item( selected)?" data-tab="([a-z]+)"/', $html, $tabs, PREG_SET_ORDER);
		$this->assertEquals([[' selected', DashboardSetting::TODO], ['', DashboardSetting::FOLLOW]], array_map(fn(array $tab) => [$tab[1], $tab[2]], $tabs), 'un onglet par colonne remplie, « À faire » ouvert');

		$this->assertEquals(
			['todo', 'planning-reminder', 'selling-deliveries', 'bank-reconciliation', 'follow', 'planning-harvest', 'selling-unpaid'],
			$this->getOrder($html, ['planning-harvest', 'planning-reminder', 'selling-deliveries', 'selling-unpaid', 'bank-reconciliation']),
			'« À faire » puis « À suivre », chaque colonne dans l\'ordre du moteur'
		);

	}

	/**
	 * Les nouvelles n'ont pas de place dans les colonnes (L46) : posées dans les pièces, elles ne sont
	 * pas rendues, le groupe Bureau les ouvrant en panneau.
	 */
	public function testTheQueueOpensTodo(): void {

		$contributions = [
			DashboardSetting::QUEUE => ['selling-preparing' => ['declaration' => ['section' => 'commercialisation'], 'data' => ['sales' => 2, 'turnover' => 300, 'day' => '2026-10-05', 'today' => '2026-10-05', 'tomorrow' => '2026-10-06', 'waitingDays' => 0], 'url' => '/ventes']],
			DashboardSetting::NEWS => ['website-news' => ['declaration' => ['section' => NULL, 'choose' => FALSE, 'position' => 0, 'views' => [], 'until' => NULL], 'data' => NULL, 'url' => '/']]
		];

		$html = $this->getBoard([
			'selling-unpaid' => ['commercialisation', DashboardSetting::FOLLOW],
			'selling-deliveries' => ['commercialisation', DashboardSetting::TODO],
			'selling-bilan' => ['commercialisation', DashboardSetting::REVIEW]
		], $contributions);

		$this->assertEquals(
			['todo', 'selling-preparing', 'selling-deliveries', 'follow', 'selling-unpaid', 'review', 'selling-bilan'],
			$this->getOrder($html, ['selling-preparing', 'selling-deliveries', 'selling-unpaid', 'selling-bilan']),
			'la file avant les blocs à faire'
		);

		$this->assertFalse(str_contains($html, 'id="'.DashboardUi::getBlockId('website-news').'"'), 'les nouvelles ne sont dans aucune colonne');

	}

	/**
	 * « Bilan » se range comme les deux autres colonnes depuis que le bilan de l'année est un bloc
	 * (L161) : sans réglage, les univers dans l'ordre de `SECTIONS` et chaque bloc à sa `position`, la
	 * semaine des récoltes au-dessus de leur année et les produits les plus vendus sous les ventes de
	 * l'année. Un bilan que le membre a déplacé quitte « Bilan », qui garde l'ordre du reste.
	 */
	public function testTheBilanColumnRanksLikeTheOthers(): void {

		$method = new \ReflectionMethod(DashboardLib::class, 'sortBySection');

		$review = array_keys(array_filter($method->invoke(NULL, DashboardLib::getBlocks(), []), fn(array $declaration) => $declaration['column'] === DashboardSetting::REVIEW));

		$this->assertEquals(['planning-harvest', 'planning-bilan', 'selling-bilan', 'selling-top'], $review, "l'ordre par défaut de « Bilan »");

		$html = $this->getBoard([
			'planning-harvest' => ['production', DashboardSetting::REVIEW],
			'planning-bilan' => ['production', DashboardSetting::TODO],
			'selling-bilan' => ['commercialisation', DashboardSetting::REVIEW],
			'selling-top' => ['commercialisation', DashboardSetting::REVIEW]
		]);

		$this->assertEquals(
			['todo', 'planning-bilan', 'review', 'planning-harvest', 'selling-bilan', 'selling-top'],
			$this->getOrder($html, ['planning-harvest', 'planning-bilan', 'selling-bilan', 'selling-top']),
			'le bilan déplacé dans « À faire », les autres à leur rang'
		);

	}

	public function testAnEmptyColumnIsNotRendered(): void {

		$html = $this->getBoard(['selling-unpaid' => ['commercialisation', DashboardSetting::FOLLOW]]);

		$this->assertEquals(1, substr_count($html, '<div class="dashboard-column" '), 'une seule colonne, sans onglet à choisir');
		$this->assertEquals([FALSE, TRUE], [str_contains($html, s("À faire")), str_contains($html, s("À suivre"))], 'pas de titre au-dessus de rien');

		$html = $this->getBoard(['selling-deliveries' => ['commercialisation', DashboardSetting::TODO]]);

		$this->assertEquals([TRUE, FALSE], [str_contains($html, s("À faire")), str_contains($html, s("À suivre"))], 'et dans l\'autre sens');

		$this->assertEquals('', new DashboardUi()->getColumns($this->getStructure(), [], [], ['column' => DashboardSetting::TODO, 'chosen' => TRUE]), 'sans rien à ranger, la tête seule');

	}

	public function testTheSettingRanksLikeTheHome(): void {

		$blocks = [
			'planning-harvest' => ['production', DashboardSetting::FOLLOW],
			'planning-reminder' => ['production', DashboardSetting::TODO],
			'selling-deliveries' => ['commercialisation', DashboardSetting::TODO],
			'selling-unpaid' => ['commercialisation', DashboardSetting::FOLLOW],
			'bank-reconciliation' => ['accounting', DashboardSetting::TODO]
		];

		$home = $this->getBoard($blocks);
		$setting = $this->getBoard($blocks, setting: TRUE);

		$this->assertEquals([...$this->getOrder($home, array_keys($blocks)), DashboardSetting::REVIEW], $this->getOrder($setting, array_keys($blocks)), 'les mêmes colonnes, dans le même ordre, et « Bilan » vide où déposer un bloc');
		$this->assertFalse(str_contains($setting, 'dashboard-univers'), 'plus de bande en réglage');

		$this->assertEquals(3, substr_count($setting, 'onrender="DashboardPreference.initColumn(this)"'), 'chaque colonne se range, « Bilan » compris');
		$this->assertTrue(str_contains($setting, '<div id="dashboard-block-planning-reminder" class="dashboard-block-pending" data-section="production" data-sort-id="planning-reminder"'), 'un emplacement porte son univers et son rang, que le glisser poste');

	}

	public function testAnOpenBlockFollowsTheColumns(): void {

		$html = $this->getBoard([
			'selling-unpaid' => ['commercialisation', DashboardSetting::FOLLOW],
			'selling-deliveries' => ['commercialisation', DashboardSetting::TODO]
		], open: ['selling-unpaid']);

		$this->assertEquals(1, substr_count($html, '<div class="dashboard-column" '), '« À suivre » n\'a plus de cellule, elle n\'est pas rendue');

		// Le réglage compte les blocs sous `.dashboard-columns` et la remplace entière : le bloc à
		// découvert doit en être un enfant, après la grille, pas un voisin.
		$document = new \DOMDocument();
		@$document->loadHTML('<?xml encoding="utf-8"?>'.$html);

		// La première classe seule : une grille réduite à une colonne porte aussi sa variante (L112).
		$children = array_map(
			fn(\DOMElement $element) => $element->getAttribute('id') ?: strtok($element->getAttribute('class'), ' '),
			iterator_to_array(new \DOMXPath($document)->query('//*[contains(concat(" ", @class, " "), " dashboard-columns ")]/*'))
		);

		$this->assertEquals(['dashboard-columns-grid', DashboardUi::getBlockId('selling-unpaid')], $children, 'la grille puis le bloc à découvert, dans la racine que le réglage remplace');

		$alone = $this->getBoard(['selling-unpaid' => ['commercialisation', DashboardSetting::FOLLOW]], open: ['selling-unpaid']);

		$this->assertEquals([FALSE, TRUE], [str_contains($alone, 'dashboard-columns-grid'), str_contains($alone, 'id="'.DashboardUi::getBlockId('selling-unpaid').'"')], 'sans colonne, le bloc à découvert reste, sans grille vide au-dessus');

	}

	public function testAHiddenSectionKeepsItsCells(): void {

		$blocks = [
			'planning-reminder' => ['production', DashboardSetting::TODO],
			'selling-deliveries' => ['commercialisation', DashboardSetting::TODO],
			'selling-unpaid' => ['commercialisation', DashboardSetting::FOLLOW]
		];

		$setting = $this->getBoard($blocks, setting: TRUE, hidden: ['selling-deliveries', 'selling-unpaid']);

		$this->assertEquals(
			['todo', 'planning-reminder', 'selling-deliveries', 'follow', 'selling-unpaid', 'review'],
			$this->getOrder($setting, array_keys($blocks)),
			'les blocs de l\'univers éteint restent à leur place'
		);

		$this->assertEquals(1, preg_match('#id="dashboard-block-selling-deliveries"[^>]* data-section="commercialisation">#', $setting), 'éteint, sans rang à prendre, mais toujours de son univers');

	}

	/**
	 * L'accueil rendu sur des blocs lourds : `$blocks` porte le nom du bloc, son univers et sa colonne,
	 * dans l'ordre où le moteur les aurait rangés. En réglage, un bloc de `$hidden` arrive éteint, donc en
	 * cadre, comme `DashboardLib::load()` le rend.
	 */
	private function getBoard(array $blocks, array $contributions = [], bool $setting = FALSE, array $hidden = [], array $open = []): string {

		$entries = [];

		foreach($blocks as $block => [$section, $column]) {

			$chosen = (in_array($block, $hidden, TRUE) === FALSE);

			$entries[$block] = ['column' => $column, 'declaration' => ['section' => $section, 'column' => $column, 'shape' => in_array($block, $open, TRUE) ? DashboardSetting::OPEN : DashboardSetting::TILE, 'choose' => FALSE, 'position' => 0, 'views' => [], 'until' => NULL], 'url' => '/', 'data' => NULL, 'chosen' => $chosen, 'frame' => ($chosen === FALSE)];

		}

		return new DashboardUi()->getBoard($this->getStructure(), $entries, $contributions, ['column' => DashboardSetting::TODO, 'chosen' => TRUE], self::TODAY, $setting);

	}

	/**
	 * Les colonnes et les pièces dans l'ordre où le balisage les pose : une colonne est repérée par son
	 * titre, une pièce par son identifiant.
	 */
	private function getOrder(string $html, array $names): array {

		$ui = new DashboardUi();

		$positions = [];

		// Une colonne sans cellule n'est pas rendue hors du réglage, et n'a donc pas de place.
		foreach(DashboardSetting::COLUMNS as $column) {

			$position = strpos($html, 'id="'.DashboardUi::getColumnId($column).'"');

			if($position !== FALSE) {
				$positions[$column] = $position;
			}

		}

		foreach($names as $name) {
			$positions[$name] = strpos($html, 'id="'.DashboardUi::getBlockId($name).'"');
		}

		asort($positions);

		return array_keys($positions);

	}

	private function getStructure(): \structure\Structure {

		return \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

}
?>
