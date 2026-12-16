<?php
namespace plant;

/**
 * Le Calendrier d'une espèce en vue simplifiée a la forme de la fiche d'une variété : une frise de l'année, un mois choisi
 * à la fois, et sous elle les variétés les plus cultivées du mois. Le calendrier se calcule sur des cultures construites à
 * la main, comme dans `CultivationVarietySheet`, et aucune n'est écrite. Le survol et le choix d'un mois sont du JS, et se
 * jugent dans Chrome. En vue experte, les courbes de l'année et une ligne par créneau, qui y désigne sa cohorte.
 *
 * Lancement : dev/test package=plant file=CommunityCalendar
 */
class CommunityCalendarTest extends \Test {

	private const FILTERS = [
		'view' => PlantSetting::COMMUNITY_VIEW_SIMPLE,
		'action' => \series\Cultivation::SOWING,
		'actionRequested' => NULL,
		'mode' => NULL,
		'altitude' => NULL,
		'climate' => NULL,
		'climateRequested' => NULL,
		'climateFallback' => FALSE,
		'bedWidth' => NULL,
		'month' => NULL,
		'harvest' => NULL,
		'seedlingCreate' => NULL,
	];

	private int $id = 0;

	private function getCultivations(int $number, int $firstStructureId, int $month, int $startWeek): array {

		$cultivations = [];

		for($structureId = $firstStructureId; $structureId < $firstStructureId + $number; $structureId++) {

			$this->id++;

			$cultivations[$this->id] = new \aggregate\Cultivation([
				'id' => $this->id,
				'seriesCultivation' => $this->id,
				'structure' => new \structure\Structure(['id' => $structureId]),
				'startAction' => \series\Cultivation::SOWING,
				'mode' => \series\Series::OPEN_FIELD,
				'startWeek' => $startWeek,
				'month' => $month,
				'use' => \series\Series::BED,
				'bedWidth' => 80,
				'alleyWidth' => 20,
				'rows' => 4,
				'plantSpacing' => 10.0,
				'density' => 40.0,
				'seedlingIndex' => NULL,
				'harvestPeriod' => \series\Cultivation::WEEK,
				'harvestFrom' => $startWeek + 10,
				'harvestTo' => $startWeek + 12,
				'harvestDoneFrom' => NULL,
				'harvestCount' => 3,
				'harvestWeeks' => [$startWeek + 10, $startWeek + 11, $startWeek + 12],
				'yieldExpected' => NULL,
				'mainUnit' => \aggregate\Cultivation::KG,
				'altitude' => 100,
				'structureSeries' => 50,
				'season' => 2025,
			]);

		}

		return $cultivations;

	}

	/**
	 * Avril tenu par vingt fermes qui sèment Napoli, mai par douze qui sèment Nantaise.
	 */
	private function getCropPlan(): array {

		$april = $this->getCultivations(20, 1, 4, 14);
		$may = $this->getCultivations(12, 21, 5, 20);

		$parts = [];

		foreach([[$april, 1, 'Napoli'], [$may, 2, 'Nantaise']] as [$cultivations, $varietyId, $name]) {
			foreach($cultivations as $eCultivation) {
				$parts[] = new \aggregate\CultivationVariety([
					'cultivation' => new \aggregate\Cultivation(['id' => $eCultivation['id']]),
					'structure' => $eCultivation['structure'],
					'variety' => new \reference\PlantVariety(['id' => $varietyId]),
					'name' => $name,
				]);
			}
		}

		$cropPlan = new \ReflectionMethod(\aggregate\CultivationCropPlanLib::class, 'getCropPlanOn')->invoke(NULL, new \Collection($april + $may), new \Collection($parts), ['altitude' => NULL, 'climate' => NULL, 'mode' => NULL, 'action' => \series\Cultivation::SOWING, 'dominant' => ['action' => \series\Cultivation::SOWING]], 80);

		$cropPlan['hasCurves'] = TRUE;

		// Ce que `CommunityLib::prepareSlotsCreate()` pose pour une structure qui cultive l'espèce.
		$cropPlan['ePlantCreate'] = new Plant(['id' => 3]);

		foreach($cropPlan['slots'] as $key => $slot) {
			$cropPlan['slots'][$key]['season'] = 2026;
		}

		$cropPlan['calendar']['slots'] = new \ReflectionMethod(CommunityLib::class, 'prepareSheetSlotsCreate')->invoke(NULL, new \structure\Structure(['id' => \structure\FixtureLib::F1]), $cropPlan['calendar']['slots'], 2026);
		$cropPlan['calendar']['weeks'] = new \ReflectionMethod(CommunityLib::class, 'prepareSheetSlotsCreate')->invoke(NULL, new \structure\Structure(['id' => \structure\FixtureLib::F1]), $cropPlan['calendar']['weeks'], 2026);

		$cropPlan['arrival'] = NULL;

		return $cropPlan;

	}

	private function getSlots(array $cropPlan, array $filters = []): string {
		return new \ReflectionMethod(CommunityUi::class, 'getSlots')->invoke(new CommunityUi(), new \structure\Structure(['id' => \structure\FixtureLib::F1]), $cropPlan, $filters + self::FILTERS);
	}

	/**
	 * Le calendrier qu'ouvre un mois de l'accueil, avec le mois que la page retient pour lui
	 * (`CommunityLib::getArrival()`).
	 */
	private function getSlotsArrival(array $cropPlan, array $filters): string {

		$cropPlan['arrival'] = new \ReflectionMethod(CommunityLib::class, 'getArrival')->invoke(NULL, $cropPlan, $filters + self::FILTERS);

		return $this->getSlots($cropPlan, $filters);

	}

	/**
	 * Les onglets d'une espèce montent dans la tête de l'écran (`getPageTabs()`) : leur `.tabs` est la page elle-même,
	 * `community-crop`, premier contenu de l'écran, et les filtres, qui valent pour les trois onglets, se posent dans leur tête.
	 * `Lime.Tab` retrouve les panneaux dans le même `.tabs` : une rangée qui changerait de forme lui ferait perdre
	 * l'onglet ouvert sans erreur. La forme verrouillée prend la même tête, le formulaire de consentement sous la rangée.
	 */
	public function testPageOpensOnItsTabs(): void {

		$cropPlan = $this->getCropPlan() + [
			'tabDefault' => 'slots',
			'varietyRatings' => [],
			'varietySearch' => CommunityLib::getVarietySearch(NULL),
			'seedlingShown' => FALSE,
			'climateFallback' => FALSE,
		];

		$filters = self::FILTERS + ['tab' => NULL, 'seasonCreate' => NULL];
		$eStructure = new \structure\Structure(['id' => \structure\FixtureLib::F1, 'consentData' => FALSE]);

		$read = function(string $html): array {

			$dom = new \DOMDocument();
			$dom->loadHTML('<?xml encoding="utf-8"?><main>'.$html.'</main>', LIBXML_NOERROR);
			$xpath = new \DOMXPath($dom);

			$root = $xpath->query('/html/body/main/*')->item(0);
			$classes = explode(' ', $root->getAttribute('class'));

			return [
				'id' => $root->getAttribute('id'),
				'page' => (in_array('tabs-page', $classes, TRUE) and in_array('community-crop', $classes, TRUE)),
				'children' => $xpath->query('/html/body/main/*')->length,
				'head' => $xpath->query('./*[1][contains(@class, "tabs-page-head")]/*[contains(@class, "tabs-item")]/a[@data-tab]', $root)->length,
				'filters' => $xpath->query('./*[1][contains(@class, "tabs-page-head")]/*[contains(concat(" ", @class, " "), " util-gestures-bar ")]', $root)->length,
				'panels' => $xpath->query('./*[contains(concat(" ", @class, " "), " tab-panel ")]/@data-tab', $root)->length,
				'form' => $xpath->query('.//form', $root)->length > 0,
			];

		};

		$page = $read(new CommunityUi()->getCropPlan($eStructure, new \reference\Plant(['id' => 1, 'fqn' => 'courgette', 'name' => 'Courgette']), $cropPlan, $filters));

		$this->assertEquals(['id' => 'community-tabs', 'page' => TRUE, 'children' => 1, 'head' => 3, 'filters' => 1, 'panels' => 3, 'form' => FALSE], $page, 'la page est un seul bloc d\'onglets de tête, ses trois onglets et la ligne des filtres en tête, les trois panneaux dessous');

		$locked = $read(new CommunityUi()->getCropPlanLocked($eStructure, $filters));

		$this->assertEquals(['id' => 'community-tabs-locked', 'page' => TRUE, 'children' => 1, 'head' => 3, 'filters' => 0, 'panels' => 0, 'form' => TRUE], $locked, 'la forme verrouillée prend la même tête, le formulaire dessous et aucun panneau');

	}

	/**
	 * « Créer une série » de l'espèce ouvre le formulaire au mois de chaque créneau du calendrier, et à la semaine de
	 * chaque créneau de semaine, sans variété, à la saison de ce créneau : la création relit le même créneau
	 * (`CommunityLib::prepareCreateFromCropPlan()`), et non celui des courbes de la vue experte.
	 */
	public function testCreationCarriesNoVariety(): void {

		$cropPlan = $this->getCropPlan();

		if($this->assertDecorPresent(array_column($cropPlan['calendar']['slots'], 'month') === [4, 5] and array_column($cropPlan['calendar']['weeks'], 'week') === [14, 20], 'un créneau en avril et un en mai, en semaines 14 et 20') === FALSE) {
			return;
		}

		$cropPlan['calendar']['slots'][0]['season'] = 2027;

		foreach($cropPlan['slots'] as $key => $slot) {
			$cropPlan['slots'][$key]['season'] = 2030;
		}

		preg_match_all('/series:createFromPlant\?([^"]+)"/', $this->getSlots($cropPlan), $creates);

		$seasons = [];

		foreach($creates[1] as $query) {

			parse_str(html_entity_decode($query), $parameters);

			$this->assertFalse(array_key_exists('varietyReference', $parameters), 'la création de l\'espèce ne porte aucune variété');
			$this->assertFalse(array_key_exists('varietySheet', $parameters), 'ni la fiche d\'une variété');

			$seasons[$parameters['month'].'-'.($parameters['week'] ?? '')] = (int)$parameters['season'];

		}

		$this->assertEquals(['4-' => 2027, '5-' => 2026, '4-14' => 2026, '5-20' => 2026], $seasons, 'une création par créneau du calendrier, à son mois, à sa semaine et à sa saison');

	}

	/**
	 * Une semaine ne rend de ses parts de mode que le mode que la série recevra : ni anneau, ni part sous abri, ni
	 * attribut. Le mois moins ses semaines rendrait sinon le mode des cultures d'une semaine tue. Les frises que le
	 * script lit par semaine ne désignent que des créneaux rendus, une semaine sans le sien celui de son mois.
	 */
	public function testWeekShowsOnlyItsMode(): void {

		$cropPlan = $this->getCropPlan();

		if($this->assertDecorPresent(array_column($cropPlan['calendar']['weeks'], 'week') === [14, 20], 'les semaines 14 et 20') === FALSE) {
			return;
		}

		$cropPlan['calendar']['weeks'][0]['modes'] = [\series\Series::GREENHOUSE => 37, \series\Series::OPEN_FIELD => 63];
		$cropPlan['calendar']['weeks'] = new \ReflectionMethod(CommunityLib::class, 'prepareSheetSlotsCreate')->invoke(NULL, new \structure\Structure(['id' => \structure\FixtureLib::F1]), $cropPlan['calendar']['weeks'], 2026);

		$dom = new \DOMDocument();
		$dom->loadHTML('<?xml encoding="utf-8"?><div>'.$this->getSlots($cropPlan).'</div>', LIBXML_NOERROR);
		$xpath = new \DOMXPath($dom);

		$elements = $xpath->query('//*[@data-variety-frise="w14"]');

		$this->assertTrue($elements->length > 0, 'la semaine 14 a sa frise');

		foreach($elements as $element) {

			$this->assertEquals(0, $xpath->query('.//*[contains(@class, "util-ring")]', $element)->length, 'aucun anneau sur une semaine');
			$this->assertEquals(0, preg_match('/\b(37|63)\s?%/u', $element->textContent), 'aucune part de mode écrite : '.$element->textContent);

			// Les repères des semaines (data-marks) portent des positions et des instants, sans part de mode
			foreach($xpath->query('.//@*[name() != "style" and name() != "href" and name() != "data-marks"]', $element) as $attribute) {
				$this->assertFalse(str_contains($attribute->value, '37') or str_contains($attribute->value, '63'), 'aucune part de mode en attribut : '.$attribute->name);
			}

		}

		$grid = $xpath->query('//*[@data-variety-weeks]')->item(0);
		$shown = array_map(fn(\DOMAttr $attribute) => $attribute->value, iterator_to_array($xpath->query('//@data-variety-frise')));

		$this->assertEquals([], array_diff(json_decode($grid->getAttribute('data-variety-weeks'), TRUE), $shown), 'chaque semaine désigne une frise rendue');
		$this->assertEquals(['w14', 'w20'], array_values(array_filter(array_unique(json_decode($grid->getAttribute('data-variety-weeks'), TRUE)), fn(string $key) => str_starts_with($key, 'w'))), 'seules les semaines qui ont leur créneau ont leur frise');

	}

	/**
	 * La carte d'un mois mène au Calendrier par l'ancre de ce mois (`CommunityMonthUi`) : chaque mois tenu la porte, et le
	 * mois demandé est celui que la page montre.
	 */
	public function testArrivalAnchorsTheMonth(): void {

		$html = $this->getSlotsArrival($this->getCropPlan(), ['month' => 5]);

		preg_match_all('/<a [^>]*id="community-slot-(\d+)"[^>]*>/', $html, $anchors);

		$this->assertEquals(['4', '5'], $anchors[1], 'une ancre par mois tenu');

		foreach($anchors[0] as $key => $anchor) {
			$this->assertEquals($anchors[1][$key] === '5', str_contains($anchor, ' selected"'), 'le mois demandé est choisi : '.$anchors[1][$key]);
		}

	}

	/**
	 * Un mois de récolte de l'accueil ouvre le calendrier sur le créneau qui récolte le plus dans ses semaines : avril,
	 * semé en semaine 14, récolte en semaines 24 à 26, en juin ; mai, semé en semaine 20, en semaines 30 à 32, en
	 * juillet et en août. Un mois où aucun créneau ne récolte laisse la page choisir le mois le plus suivi, comme un mois
	 * d'implantation sans créneau.
	 */
	public function testHarvestMonthChoosesTheSlotThatHarvests(): void {

		$cropPlan = $this->getCropPlan();

		if($this->assertDecorPresent(array_column($cropPlan['calendar']['slots'], 'month') === [4, 5], 'un créneau en avril et un en mai') === FALSE) {
			return;
		}

		$arrival = fn(?int $month, ?int $harvest) => new \ReflectionMethod(CommunityLib::class, 'getArrival')->invoke(NULL, $cropPlan, ['month' => $month, 'harvest' => $harvest] + self::FILTERS);

		$this->assertEquals(4, $arrival(6, 1), 'juin récolte les semis d\'avril');
		$this->assertEquals(5, $arrival(7, 1), 'juillet récolte les semis de mai');
		$this->assertEquals(NULL, $arrival(1, 1), 'janvier ne récolte rien');
		$this->assertEquals(5, $arrival(5, NULL), 'un mois d\'implantation qui a son créneau se choisit');
		$this->assertEquals(NULL, $arrival(6, NULL), 'un mois d\'implantation sans créneau ne choisit rien');
		$this->assertEquals(NULL, $arrival(NULL, 1), 'sans mois, rien');

		preg_match_all('/<a [^>]*id="community-slot-(\d+)"[^>]*>/', $this->getSlotsArrival($cropPlan, ['month' => 7, 'harvest' => 1]), $anchors);

		$this->assertEquals(['5'], array_values(array_map(fn(string $anchor) => $anchors[1][array_search($anchor, $anchors[0], TRUE)], array_filter($anchors[0], fn(string $anchor) => str_contains($anchor, ' selected"')))), 'juillet de récolte choisit mai sur la frise');

	}

	/**
	 * Un mois tenu dont aucune variété n'atteint le seuil garde son groupe sous la frise (`data-variety-slot`), que
	 * community.js montre quand on choisit ce mois : la page y dit qu'elle n'a aucune variété à montrer, au lieu de ne
	 * rien montrer. Mai perd ici ses variétés.
	 */
	public function testMonthWithoutPopularVarietyKeepsItsGroup(): void {

		$cropPlan = $this->getCropPlan();

		if($this->assertDecorPresent(array_column($cropPlan['calendar']['slots'], 'month') === [4, 5] and $cropPlan['calendar']['slots'][1]['varieties'] !== [], 'un créneau en avril et un en mai, mai avec ses variétés') === FALSE) {
			return;
		}

		$cropPlan['calendar']['slots'][1]['varieties'] = [];

		$dom = new \DOMDocument();
		$dom->loadHTML('<?xml encoding="utf-8"?><div>'.$this->getSlots($cropPlan).'</div>', LIBXML_NOERROR);
		$xpath = new \DOMXPath($dom);

		$groups = [];

		foreach($xpath->query('//*[@data-variety-slot]') as $group) {
			$groups[$group->getAttribute('data-variety-slot')] = [
				'hidden' => (in_array('is-shown', explode(' ', $group->getAttribute('class')), TRUE) === FALSE),
				'varieties' => $xpath->query('.//*[contains(@class, "community-varieties")]', $group)->length > 0,
			];
		}

		$this->assertEquals([
			'0' => ['hidden' => FALSE, 'varieties' => TRUE],
			'1' => ['hidden' => TRUE, 'varieties' => FALSE],
		], $groups, 'avril choisi avec ses variétés, mai caché sans table de variétés, mais présent pour le choix de son mois');

	}

	/**
	 * Au-dessus des mois, une barre par mois tenu, à la hauteur de son nombre de fermes rapporté au mois le plus suivi, et
	 * pleine sur le mois choisi : `data-variety-bar` est l'index que community.js relie au mois choisi.
	 */
	public function testMonthsCarryTheirBars(): void {

		preg_match_all('/<span[^>]* data-variety-bar="(\d+)" style="--bar: ([0-9.]+)">/', $this->getSlots($this->getCropPlan()), $bars, PREG_SET_ORDER);

		$this->assertEquals([
			['index' => '0', 'bar' => '1', 'selected' => TRUE],
			['index' => '1', 'bar' => '0.6', 'selected' => FALSE],
		], array_map(fn(array $bar) => ['index' => $bar[1], 'bar' => $bar[2], 'selected' => str_contains($bar[0], 'util-bars-selected')], $bars), 'vingt fermes en avril, choisi, douze en mai');

	}

	/**
	 * Sous la frise, le bloc de « Créer une série » dit ce que le formulaire recevra de la préparation sur le même créneau
	 * (`CommunityLib::prepareCreateFromCropPlan()`) : le mode, le plant, le semis et la récolte. Joué en semis direct, puis
	 * en plantation de plant autoproduit sous abri, puis de plant acheté. Sans copie de l'espèce chez la structure, ni bloc
	 * ni création.
	 */
	public function testCreateBlockSaysWhatTheFormReceives(): void {

		$cropPlan = $this->getCropPlan();

		if($this->assertDecorPresent($cropPlan['calendar']['slots'][0]['month'] === 4, 'le créneau d\'avril') === FALSE) {
			return;
		}

		$this->assertBlockIsThePreparation($cropPlan, self::FILTERS, 'semis direct');

		$cropPlan['action'] = \series\Cultivation::PLANTING;
		$cropPlan['calendar']['slots'][0]['medianSeedling'] = 10;
		$cropPlan['calendar']['slots'][0]['modes'] = [\series\Series::GREENHOUSE => 70, \series\Series::OPEN_FIELD => 30];
		$cropPlan['calendar']['slots'] = new \ReflectionMethod(CommunityLib::class, 'prepareSheetSlotsCreate')->invoke(NULL, new \structure\Structure(['id' => \structure\FixtureLib::F1]), $cropPlan['calendar']['slots'], 2026);

		foreach([\series\Cultivation::YOUNG_PLANT, \series\Cultivation::YOUNG_PLANT_BOUGHT] as $seedling) {
			$this->assertBlockIsThePreparation($cropPlan, ['action' => \series\Cultivation::PLANTING, 'seedlingCreate' => $seedling] + self::FILTERS, $seedling);
		}

		$cropPlan['ePlantCreate'] = new Plant();

		$this->assertFalse(str_contains($this->getSlots($cropPlan), 'series:createFromPlant'), 'sans copie de l\'espèce, aucune création');

	}

	/**
	 * Le bloc d'avril face à la préparation du même créneau : chaque valeur du bloc, à son libellé, est celle que la
	 * série et la culture reçoivent, et le bloc ne dit rien qu'elles ne reçoivent pas.
	 */
	private function assertBlockIsThePreparation(array $cropPlan, array $filters, string $case): void {

		$eSeries = new \series\Series(['season' => 2026]);
		$eCultivation = new \series\Cultivation(['season' => 2026, 'cSlice' => new \Collection()]);

		$slot = new \ReflectionMethod(CommunityLib::class, 'getSlotOfSheet')->invoke(NULL, $cropPlan['calendar']['slots'][0]);

		\series\CultivationLib::prepareFromSlot($eSeries, $eCultivation, $slot, $cropPlan['action'], $filters['seedlingCreate'], new Variety());
		\series\CultivationLib::prepareFromSheetWeeks($eSeries, $eCultivation, $slot);

		$week = fn(string $week) => s("s{value}", (int)substr($week, -2));

		$expected = [
			s("Saison") => (string)$eSeries['season'],
			\series\SeriesUi::p('mode')->label => \series\SeriesUi::p('mode')->values[$eSeries['mode']],
			\series\CultivationUi::p('seedling')->label => \series\CultivationUi::p('seedling')->values[$eCultivation['seedling']],
		];

		foreach([ACTION_SEMIS_DIRECT => s("Semis"), ACTION_SEMIS_PEPINIERE => s("Semis"), ACTION_PLANTATION => s("Plantation")] as $action => $label) {
			if(isset($eCultivation['actions'][$action])) {
				$expected[$label] = $week($eCultivation['actions'][$action]);
			}
		}

		$harvest = $eCultivation['harvestWeeksExpected'];
		$expected[s("Récolte")] = s("s{from} à s{to}", ['from' => (int)substr($harvest[0], -2), 'to' => (int)substr($harvest[count($harvest) - 1], -2)]);

		// Un bloc par créneau, dans l'ordre des créneaux : celui d'avril est le premier
		$html = $this->getSlots($cropPlan, $filters);
		preg_match_all('/<dl[^>]*>(.*?)<\/dl>/s', $html, $blocks);

		$this->assertEquals(substr_count($html, 'series:createFromPlant'), count($blocks[1]), $case.' : un bloc par création');

		preg_match_all('/<dt>(.*?)<\/dt><dd>(.*?)<\/dd>/', $blocks[1][0] ?? '', $items);

		$this->assertEquals($expected, array_combine($items[1], $items[2]), $case);

	}

	/**
	 * La vue experte : une ligne par créneau, qui porte l'ancre de la carte d'un mois, et dans chaque bande des courbes la
	 * cohorte de chaque créneau avec son nombre de cultures. Aucune frise de créneau de l'ancienne vue experte.
	 */
	public function testExpertViewDrawsOneLinePerSlot(): void {

		$cropPlan = $this->getCropPlan();

		if($this->assertDecorPresent(array_column($cropPlan['slots'], 'month') === [4, 5], 'un créneau en avril et un en mai') === FALSE) {
			return;
		}

		// Ce que la page pose depuis le réglage de l'utilisateur (`community.p.php`).
		$cropPlan['seedlingShown'] = TRUE;

		$html = $this->getSlots($cropPlan, ['view' => PlantSetting::COMMUNITY_VIEW_EXPERT]);

		preg_match_all('/<div id="community-slot-(\d+)" class="community-line[ "]/', $html, $lines);
		$this->assertEquals(['4', '5'], $lines[1], 'une ligne par créneau, à l\'ancre de son mois');

		preg_match_all('/class="community-line-cohort" data-month="(\d+)"/', $html, $cohorts);
		$this->assertEquals(['4', '5', '4', '5'], $cohorts[1], 'la cohorte de chaque créneau, dans les implantations puis dans les récoltes');

		$this->assertTrue(str_contains($html, 'data-month="4">'.s("{month}, {value} cultures", ['month' => 'Avril', 'value' => 20]).'</div>'), 'le nombre de cultures d\'avril');
		$this->assertTrue(str_contains($html, 'data-month="5">'.s("{month}, {value} cultures", ['month' => 'Mai', 'value' => 12]).'</div>'), 'celui de mai');

		$this->assertFalse(str_contains($html, 'community-slot-timeline'), 'aucune frise de l\'ancienne vue experte');
		$this->assertFalse(str_contains($html, 'community-variety-slots'), 'ni la fiche de la vue simplifiée');

	}

	/**
	 * Les semaines sous l'axe d'un créneau qui passe le 1er janvier (capture 53 de la recette) : un semis d'août récolté
	 * jusqu'à la semaine 52, puis jusqu'à la semaine 1 de l'année suivante, une plantation d'octobre récoltée en mai, et
	 * une pépinière de décembre, et un semis de décembre six semaines avant sa plantation de janvier. Chaque étape garde son repère, et l'écart entre deux repères compte les semaines de l'axe.
	 */
	public function testMarksOfASlotAcrossTheYear(): void {

		$marks = fn(?int $seedling, int $start, int $from, int $to) => new \ReflectionMethod(CommunityUi::class, 'getVarietyMarks')->invoke(new CommunityUi(), [
			'medianSeedling' => $seedling,
			'medianStart' => $start,
			'medianHarvestFrom' => $from,
			'medianHarvestTo' => $to,
		]);

		$weeks = fn(string $from, string $to) => (int)round((strtotime($to) - strtotime($from)) / 604800);

		// La récolte qui finit en semaine 52 pose son bout au bord droit, et non au bord gauche
		$august = $marks(NULL, 33, 47, 52);
		$this->assertEquals([62.5, 88.462, 100.0], array_column($august, 0), 'semis s33, récolte s47 à s52, dans l\'ordre de l\'axe');
		$this->assertTrue(str_ends_with($august[2][1], '-W52') and ($august[2][2] ?? FALSE), 'le bout de la récolte, en semaine 52');

		// La récolte qui finit en semaine 1 de l'année suivante repart du bord gauche
		$late = $marks(NULL, 35, 49, 53);
		$this->assertEquals(3, count($late), 'semis, début et bout de la récolte, aucun repère perdu');
		$this->assertEquals(1.923, $late[2][0], 'le bout de la semaine 1, à gauche');
		$this->assertEquals((int)substr($late[0][1], 0, 4) + 1, (int)substr($late[2][1], 0, 4), 'la semaine 1 de l\'année suivante');
		$this->assertEquals(4, $weeks($late[1][1], $late[2][1]), 'de s49 à la semaine 1 de l\'année suivante, 4 semaines');

		// Une plantation d'octobre récoltée en mai : la récolte entière tombe l'année suivante
		$garlic = $marks(NULL, 42, 70, 77);
		$this->assertEquals([79.808, 32.692, 48.077], array_column($garlic, 0), 'la plantation à droite, la récolte à gauche');
		$this->assertEquals(28, $weeks($garlic[0][1], $garlic[1][1]), 'de s42 à s18, 28 semaines, même à travers une année de 53 semaines');

		// Une pépinière de décembre pour une plantation de janvier
		$winter = $marks(0, 3, 20, 24);
		$this->assertEquals(99.038, $winter[0][0], 'la pépinière à droite, en semaine 52');
		$this->assertTrue(str_ends_with($winter[0][1], '-W52') and (int)substr($winter[0][1], 0, 4) + 1 === (int)substr($winter[1][1], 0, 4), 'la semaine 52 de l\'année précédente');
		$this->assertEquals(3, $weeks($winter[0][1], $winter[1][1]), 'de la semaine 52 à la semaine 3, 3 semaines');

		// Un semis en pépinière de décembre pour une plantation de fin janvier (capture 62 de la recette, une laitue) :
		// l'écart de six semaines passe le 1er janvier, de la semaine 50 au bord droit, puis du bord gauche à la semaine 4
		$lettuce = $marks(-2, 4, 10, 14);
		$this->assertEquals([95.192, 6.731], array_slice(array_column($lettuce, 0), 0, 2), 'le semis à droite, la plantation à gauche');
		$this->assertTrue(str_ends_with($lettuce[0][1], '-W50') and str_ends_with($lettuce[1][1], '-W04'), 'le semis en semaine 50, la plantation en semaine 4');
		$this->assertEquals(6, $weeks($lettuce[0][1], $lettuce[1][1]), 'de la semaine 50 à la semaine 4 de l\'année suivante, 6 semaines');

	}

}
?>
