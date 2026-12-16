<?php
namespace aggregate;

/**
 * Ce qu'une conduite doit réunir pour s'afficher, et ce que le groupe en dit.
 *
 * Deux de ces règles protègent l'anonymat du parc et non la justesse d'un chiffre : une conduite
 * s'affiche à partir de cinq structures, un objectif de rendement à partir de vingt cultures et
 * cinq structures qui l'annoncent. Les
 * baisser ou les contourner ne casse rien de visible — l'écran reste plausible, simplement il
 * désigne une ferme derrière une pratique rare. C'est la raison d'éprouver les deux sens : le cas
 * au seuil doit passer, celui juste en dessous doit disparaître.
 *
 * La largeur ouverte se résout ici et non dans la page : la plus proche de la liste pour une
 * largeur donnée, la plus pratiquée sinon. Et ce qui sort pour les moyennes de chaque mode ne se
 * rattache à aucune culture ni à aucune structure.
 *
 * Aucune base : CultivationConductLib ne lit ni n'écrit rien, il travaille sur la collection que
 * CultivationCropPlanLib lui passe. Les cultures sont donc construites à la main, ce qui permet
 * de poser exactement le cas à un de part et d'autre de chaque seuil.
 *
 * Lancement : dev/test package=aggregate file=CultivationConduct
 */
class CultivationConductTest extends \Test {

	/**
	 * Une culture en planche, réduite à ce qui fait une conduite.
	 */
	private function getCultivation(int $structureId, array $values = []): Cultivation {

		return new Cultivation($values + [
			'structure' => new \structure\Structure(['id' => $structureId]),
			'use' => Cultivation::BED,
			'mode' => Cultivation::OPEN_FIELD,
			'bedWidth' => 80,
			'alleyWidth' => 20,
			'rows' => 2,
			'plantSpacing' => 40.0,
			'density' => 5.0,
			'yieldExpected' => NULL,
			'mainUnit' => Cultivation::KG,
		]);

	}

	/**
	 * Autant de cultures identiques que de structures, une par structure.
	 */
	private function getCollection(int $structures, array $values = []): \Collection {

		$cCultivation = new \Collection();

		for($structureId = 1; $structureId <= $structures; $structureId++) {
			$cCultivation[] = $this->getCultivation($structureId, $values);
		}

		return $cCultivation;

	}

	/**
	 * Toutes les conduites de la largeur ouverte, celles que la vue experte montre.
	 */
	private function getAll(array $conducts): array {
		return $conducts['map']['conducts'];
	}

	/**
	 * Des cultures de plusieurs conduites, une structure chacune, les structures d'une conduite
	 * ne recoupant jamais celles d'une autre. `$conducts` associe à chaque jeu de valeurs son
	 * nombre de structures.
	 */
	private function getConductsCollection(array $conducts): \Collection {

		$cCultivation = new \Collection();
		$structureId = 0;

		foreach($conducts as [$structures, $values]) {

			for($index = 0; $index < $structures; $index++) {
				$cCultivation[] = $this->getCultivation(++$structureId, $values);
			}

		}

		return $cCultivation;

	}

	public function testConductBelowStructureFloorIsLeftOut(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$atFloor = CultivationConductLib::getConducts($this->getCollection($floor), 80);
		$belowFloor = CultivationConductLib::getConducts($this->getCollection($floor - 1), 80);

		$this->assertEquals(1, count($this->getAll($atFloor)), 'la conduite au seuil doit s\'afficher');
		$this->assertEquals($floor, $this->getAll($atFloor)[0]['structures']);

		$this->assertEquals([], $this->getAll($belowFloor), 'une structure de moins, et la conduite disparaît');
		$this->assertEquals([], $belowFloor['modes']);
		$this->assertEquals(0, $belowFloor['widths'][75]['structures']);

	}

	/**
	 * Une structure qui pratique deux conduites de la même largeur ne compte qu'une fois pour
	 * cette largeur. Additionner les effectifs des conduites rendrait un nombre plus grand que le parc.
	 */
	public function testStructuresOfAGroupAreCountedOnce(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$cCultivation = new \Collection();

		for($structureId = 1; $structureId <= $floor; $structureId++) {
			$cCultivation[] = $this->getCultivation($structureId, ['rows' => 2]);
			$cCultivation[] = $this->getCultivation($structureId, ['rows' => 3, 'density' => 7.5]);
		}

		$conducts = CultivationConductLib::getConducts($cCultivation, 80);

		$this->assertEquals(2, count($this->getAll($conducts)), 'les deux conduites passent le seuil');
		$this->assertEquals($floor * 2, array_sum(array_column($this->getAll($conducts), 'structures')));
		$this->assertEquals($floor, $conducts['widths'][75]['structures'], 'la largeur ne compte chaque structure qu\'une fois');

	}

	public function testYieldBelowCultivationFloorIsSilent(): void {

		$structures = CultivationSetting::CONDUCT_STRUCTURES_MIN;
		$floor = CultivationSetting::CONDUCT_YIELD_CULTIVATIONS_MIN;

		// Les cultures se répartissent sur le nombre de structures qu'il faut pour que la
		// conduite existe et que ses objectifs viennent d'assez de structures : seul le
		// seuil en cultures sépare les deux cas.
		$getCollection = function(int $yields) use($structures, $floor): \Collection {

			$cCultivation = new \Collection();

			for($index = 0; $index < $floor + 1; $index++) {
				$cCultivation[] = $this->getCultivation($index % $structures + 1, [
					'yieldExpected' => ($index < $yields) ? 6.0 : NULL,
				]);
			}

			return $cCultivation;

		};

		$belowFloor = CultivationConductLib::getConducts($getCollection($floor - 1), 80);

		$this->assertEquals(NULL, $this->getAll($belowFloor)[0]['yieldExpected'], 'sous le seuil, l\'objectif se tait');

		$atFloor = CultivationConductLib::getConducts($getCollection($floor), 80);

		$this->assertEquals(6.0, $this->getAll($atFloor)[0]['yieldExpected']);

	}

	/**
	 * La carte d'une conduite tait son objectif sous CONDUCT_STRUCTURES_MIN structures qui
	 * l'annoncent, comme les moyennes du mode : la conduite réunit assez de structures, mais
	 * ses vingt objectifs pourraient n'être que ceux de quatre d'entre elles.
	 */
	public function testYieldBelowStructureFloorIsSilent(): void {

		$getConduct = function(int $yieldStructures): array {

			// Les structures sans objectif font passer la conduite le seuil, quel que soit le cas.
			$cCultivation = $this->getCollection(CultivationSetting::CONDUCT_STRUCTURES_MIN);

			for($index = 0; $index < CultivationSetting::CONDUCT_YIELD_CULTIVATIONS_MIN; $index++) {
				$cCultivation[] = $this->getCultivation($index % $yieldStructures + 1, ['yieldExpected' => 6.0]);
			}

			return CultivationConductLib::getConducts($cCultivation, 80);

		};

		$belowFloor = $getConduct(CultivationSetting::CONDUCT_STRUCTURES_MIN - 1);

		$this->assertEquals(1, count($this->getAll($belowFloor)), 'la conduite s\'affiche');
		$this->assertEquals(NULL, $this->getAll($belowFloor)[0]['yieldExpected'], 'une structure sous le seuil, la carte tait l\'objectif');
		$this->assertEquals(NULL, $belowFloor['summary'][Cultivation::OPEN_FIELD]['yieldExpected'], 'et le mode aussi');

		$atFloor = $getConduct(CultivationSetting::CONDUCT_STRUCTURES_MIN);

		$this->assertEquals(6.0, $this->getAll($atFloor)[0]['yieldExpected'], 'au seuil, la carte montre l\'objectif');
		$this->assertEquals(6.0, $atFloor['summary'][Cultivation::OPEN_FIELD]['yieldExpected']['average']);

	}

	/**
	 * L'objectif est écarté sous le 10e et au-dessus du 90e centile avant la médiane, au rang
	 * `floor(part × n)` de la mercuriale. Vingt et un objectifs : les rangs bornes sont le 3e et
	 * le 19e, la faute de frappe à 100 kg/m² sort, et la médiane passe de 5 (vingt et une
	 * valeurs) à 3 (vingt valeurs). Le compte rendu se fait après l'écartement, le seuil avant.
	 */
	public function testYieldOutsideDecilesIsLeftOut(): void {

		$yields = array_merge(array_fill(0, 10, 1.0), array_fill(0, 10, 5.0), [100.0]);

		$cCultivation = new \Collection();

		foreach($yields as $index => $yield) {
			$cCultivation[] = $this->getCultivation($index + 1, ['yieldExpected' => $yield]);
		}

		$conduct = $this->getAll(CultivationConductLib::getConducts($cCultivation, 80))[0];

		$this->assertEquals(3.0, $conduct['yieldExpected'], 'la valeur au-dessus du 90e centile ne doit pas compter');
		$this->assertEquals(20, $conduct['yieldCultivations'], 'le compte se fait après l\'écartement');

	}

	/**
	 * La même part s'écarte des deux côtés : à dix objectifs, un en bas et un en haut. Un rang
	 * `floor(0,9 × n)` pris pour borne haute retombait sur le dernier et n'écartait rien.
	 */
	public function testYieldIsTrimmedOnBothSides(): void {

		$yields = [0.5, 6.0, 6.0, 6.0, 6.0, 6.0, 6.0, 6.0, 6.0, 60.0];

		$cCultivation = new \Collection();

		foreach($yields as $index => $yield) {
			$cCultivation[] = $this->getCultivation($index + 1, ['yieldExpected' => $yield]);
		}

		$conduct = $this->getAll(CultivationConductLib::getConducts($cCultivation, 80))[0];

		$this->assertEquals(8, $conduct['yieldCultivations'], 'le plus bas et le plus haut sont écartés');

		$cCultivation = new \Collection();

		foreach(array_slice($yields, 0, 9) as $index => $yield) {
			$cCultivation[] = $this->getCultivation($index + 1, ['yieldExpected' => $yield]);
		}

		$conduct = $this->getAll(CultivationConductLib::getConducts($cCultivation, 80))[0];

		$this->assertEquals(9, $conduct['yieldCultivations'], 'sous dix objectifs, rien n\'est écarté');

	}

	/**
	 * L'espèce garde l'unité où elle annonce le plus d'objectifs, et les autres n'entrent pas
	 * dans la médiane : mêler des bottes et des kilos rendrait un nombre qui n'est celui de
	 * personne. Les objectifs en kilos sont posés sur une autre largeur, pour vérifier que le
	 * compte se fait toutes largeurs confondues.
	 */
	public function testYieldKeepsTheMostAnnouncedUnit(): void {

		$floor = CultivationSetting::CONDUCT_YIELD_CULTIVATIONS_MIN;

		$cCultivation = new \Collection();

		for($index = 1; $index <= $floor; $index++) {
			$cCultivation[] = $this->getCultivation($index, ['yieldExpected' => 12.0, 'mainUnit' => Cultivation::UNIT]);
			$cCultivation[] = $this->getCultivation($index, ['yieldExpected' => 40.0, 'mainUnit' => Cultivation::KG]);
		}

		$cCultivation[] = $this->getCultivation($floor + 1, ['bedWidth' => 100, 'yieldExpected' => 40.0, 'mainUnit' => Cultivation::UNIT]);

		$conducts = CultivationConductLib::getConducts($cCultivation, 80);

		$this->assertEquals(Cultivation::UNIT, $conducts['yieldUnit']);
		$this->assertEquals(12.0, $this->getAll($conducts)[0]['yieldExpected'], 'les objectifs en kilos ne doivent pas entrer dans la médiane');
		$this->assertEquals($floor, $this->getAll($conducts)[0]['yieldCultivations']);

		$cCultivation[] = $this->getCultivation($floor + 1, ['bedWidth' => 100, 'yieldExpected' => 40.0, 'mainUnit' => Cultivation::KG]);
		$cCultivation[] = $this->getCultivation($floor + 2, ['bedWidth' => 100, 'yieldExpected' => 40.0, 'mainUnit' => Cultivation::KG]);

		$this->assertEquals(Cultivation::KG, CultivationConductLib::getConducts($cCultivation, 80)['yieldUnit'], 'l\'autre largeur doit faire pencher le compte');

	}

	/**
	 * À égalité, et sans aucun objectif, l'unité est la première de l'enum.
	 */
	public function testYieldUnitTieFallsOnTheFirst(): void {

		$this->assertEquals(Cultivation::KG, CultivationConductLib::getConducts($this->getCollection(CultivationSetting::CONDUCT_STRUCTURES_MIN), 80)['yieldUnit']);

		$cCultivation = new \Collection([
			$this->getCultivation(1, ['yieldExpected' => 6.0, 'mainUnit' => Cultivation::BUNCH]),
			$this->getCultivation(2, ['yieldExpected' => 6.0, 'mainUnit' => Cultivation::UNIT]),
		]);

		$this->assertEquals(Cultivation::UNIT, CultivationConductLib::getConducts($cCultivation, 80)['yieldUnit']);

	}

	/**
	 * Les identifiants et les valeurs qui ont servi à compter ne sortent pas du Lib, par aucune
	 * des trois entrées qui rendent des conduites ou en dérivent : les rendre offrirait à
	 * n'importe quel écran de quoi défaire l'anonymat du seuil en recoupant deux espèces.
	 */
	public function testStructureIdentifiersDoNotLeave(): void {

		$conducts = CultivationConductLib::getConducts(
			$this->getCollection(CultivationSetting::CONDUCT_STRUCTURES_MIN, ['yieldExpected' => 6.0]),
			80
		);

		$forbidden = ['structureIds', 'densityValues', 'yieldValues', 'yieldExpectedValues', 'yieldStructureIds'];

		$found = array_merge(
			array_intersect($forbidden, array_keys($this->getAll($conducts)[0])),
			array_intersect($forbidden, array_keys($conducts['modes'][Cultivation::OPEN_FIELD]['top'][0]))
		);

		$this->assertEquals([], $found, 'clés rendues qui ne devraient pas l\'être : '.implode(', ', $found));
		$this->assertEquals(['density', 'yieldExpected'], array_keys($conducts['summary'][Cultivation::OPEN_FIELD]), 'les moyennes ne rendent que des chiffres');

	}

	/**
	 * Toutes les largeurs réunissent les cartes de chacune dans la densité moyenne, et dans les
	 * moyennes seulement : les cartes comparent des rangs et des écartements, qui ne se
	 * transposent pas d'une largeur à l'autre. Sans aucune conduite, rien ne s'ouvre.
	 */
	public function testAllWidthsFeedOnlyTheSummary(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$cCultivation = $this->getConductsCollection([
			[$floor, ['bedWidth' => 80]],
			[$floor + 1, ['bedWidth' => 100, 'rows' => 3, 'density' => 8.0]],
		]);

		$conducts = CultivationConductLib::getConducts($cCultivation, CultivationSetting::BED_WIDTH_ALL);

		$this->assertEquals(CultivationSetting::BED_WIDTH_ALL, $conducts['bedWidth']);
		$this->assertEquals([], $conducts['modes'], 'toutes les largeurs ne doivent pas porter de cartes');
		$this->assertEquals(($floor * 5.0 + ($floor + 1) * 6.25) / (2 * $floor + 1), $conducts['summary'][Cultivation::OPEN_FIELD]['density']['average'], 'les cartes des deux largeurs entrent dans la moyenne, 3 rangs à 40 cm sur 100 cm et 20 cm de passe-pied valant 6,25 et non les 8 saisis');

		$this->assertEquals(NULL, CultivationConductLib::getConducts($this->getCollection($floor - 1), CultivationSetting::BED_WIDTH_ALL)['bedWidth']);

	}

	/**
	 * Sous toutes les largeurs, la densité est celle des cartes que chaque largeur montrerait :
	 * la quatrième conduite de 75-80 cm n'y entre pas, la seule de 100 cm y entre, alors que trois
	 * cartes prises sur toutes les largeurs réunies l'écarteraient.
	 */
	public function testAllWidthsTakeTheCardsOfEachWidth(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$conducts = CultivationConductLib::getConducts($this->getConductsCollection([
			[$floor + 3, ['rows' => 1]],
			[$floor + 2, ['rows' => 2]],
			[$floor + 1, ['rows' => 3]],
			[$floor, ['rows' => 4, 'plantSpacing' => 20.0]],
			[$floor, ['bedWidth' => 100, 'rows' => 3]],
		]), CultivationSetting::BED_WIDTH_ALL);

		$this->assertEquals(
			round((($floor + 3) * 2.5 + ($floor + 2) * 5.0 + ($floor + 1) * 7.5 + $floor * 6.25) / (4 * $floor + 6), 6),
			round($conducts['summary'][Cultivation::OPEN_FIELD]['density']['average'], 6),
			'les trois cartes de 75-80 cm et celle de 100 cm, pondérées par leurs fermes, sans les 20 de la quatrième conduite de 75-80 cm'
		);

	}

	/**
	 * Les largeurs d'un groupe se mettent en commun : une conduite pratiquée par des fermes à
	 * 75 et d'autres à 80 n'en fait qu'une, qui passe le seuil à leur somme. Sa planche se
	 * dessine sur la plus large du groupe, que la majorité de ses cultures soit à 75 ou à 80.
	 */
	public function testWidthsOfAGroupArePooled(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$conducts = CultivationConductLib::getConducts($this->getConductsCollection([
			[$floor - 2, ['bedWidth' => 75]],
			[2, ['bedWidth' => 80, 'density' => 6.0]],
		]), 80);

		$this->assertEquals(75, $conducts['bedWidth']);
		$this->assertEquals([75, 80], $conducts['widths'][75]['bedWidths']);
		$this->assertEquals(1, count($this->getAll($conducts)), 'les deux largeurs ne doivent faire qu\'une conduite');
		$this->assertEquals($floor, $this->getAll($conducts)[0]['structures']);
		$this->assertEquals(80, $this->getAll($conducts)[0]['bedWidth'], 'la planche se dessine sur la plus large du groupe, même quand la majorité est à 75');

	}

	/**
	 * Les plans d'un groupe se dessinent tous sur la même planche, la plus large du groupe :
	 * une conduite à 75 cm et une autre à 80 cm ne changent pas la référence des cotes d'une
	 * carte à l'autre (Discord, 2026-09-25, cartes à 40 cm puis 38 cm entre les bords).
	 */
	public function testGroupDrawsEveryConductOnItsWidestBed(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$conducts = CultivationConductLib::getConducts($this->getConductsCollection([
			[$floor, ['bedWidth' => 75]],
			[$floor, ['bedWidth' => 80, 'rows' => 3]],
		]), 75);

		$this->assertEquals([80, 80], array_column($this->getAll($conducts), 'bedWidth'), 'une conduite pratiquée à 75 cm se dessine aussi sur 80 cm');

		$all = CultivationConductLib::getConducts($this->getConductsCollection([
			[$floor, ['bedWidth' => 75]],
		]), CultivationSetting::BED_WIDTH_ALL);

		$this->assertEquals([], $all['modes'], 'aucune carte sur l\'onglet Toutes');

	}

	/**
	 * Une largeur donnée ouvre le groupe de la largeur de la liste la plus proche, la plus
	 * étroite à égale distance, qu'il porte des conduites ou non (2026-09-21).
	 */
	public function testWidthIsResolvedToTheNearestListed(): void {

		$cCultivation = $this->getCollection(CultivationSetting::CONDUCT_STRUCTURES_MIN);

		foreach([80 => 75, 85 => 75, 90 => 75, 110 => 100, 200 => 120, 1 => 75, 100 => 100] as $requested => $expected) {
			$conducts = CultivationConductLib::getConducts($cCultivation, $requested);
			$this->assertEquals($expected, $conducts['bedWidth'], $requested.' cm doit ouvrir '.$expected.' cm');
		}

	}

	/**
	 * Une largeur de la liste qui ne porte rien reste ouverte : basculer seul sur une autre ferait
	 * lire ses densités sous le titre de celle qu'on a demandée.
	 */
	public function testEmptyListedWidthIsHeld(): void {

		$conducts = CultivationConductLib::getConducts($this->getCollection(CultivationSetting::CONDUCT_STRUCTURES_MIN), 120);

		$this->assertEquals(120, $conducts['bedWidth']);
		$this->assertEquals([], $conducts['modes']);
		$this->assertEquals([], $this->getAll($conducts));
		$this->assertEquals(1, $conducts['widths'][75]['conducts'], 'la largeur qui porte la conduite reste proposée');

	}

	/**
	 * Une espèce sans aucune conduite n'ouvre aucune largeur, même celle que la structure a réglée :
	 * l'écran dit alors que rien n'atteint le seuil quelle que soit la largeur, et non sur la sienne seule.
	 */
	public function testNoConductOpensNoWidth(): void {

		$cCultivation = $this->getCollection(CultivationSetting::CONDUCT_STRUCTURES_MIN - 1);

		foreach([75, 80, 100, 120, NULL, CultivationSetting::BED_WIDTH_ALL] as $requested) {
			$this->assertEquals(NULL, CultivationConductLib::getConducts($cCultivation, $requested)['bedWidth'], var_export($requested, TRUE).' ne doit ouvrir aucune largeur');
		}

	}

	/**
	 * Sans largeur demandée ni réglée, la plus pratiquée en structures, la plus étroite à
	 * égalité ; aucune quand l'espèce n'a pas de conduite.
	 */
	public function testWithoutWidthTheMostPractisedOpens(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$wider = CultivationConductLib::getConducts($this->getConductsCollection([
			[$floor, ['bedWidth' => 80]],
			[$floor + 1, ['bedWidth' => 100]],
		]), NULL);

		$this->assertEquals(100, $wider['bedWidth'], 'la largeur la plus pratiquée doit s\'ouvrir');

		$tie = CultivationConductLib::getConducts($this->getConductsCollection([
			[$floor, ['bedWidth' => 100]],
			[$floor, ['bedWidth' => 80]],
		]), NULL);

		$this->assertEquals(75, $tie['bedWidth'], 'à égalité, la plus étroite');

		$none = CultivationConductLib::getConducts($this->getCollection($floor - 1), NULL);

		$this->assertEquals(NULL, $none['bedWidth'], 'sans conduite, aucune largeur ne s\'ouvre');

	}

	/**
	 * Les cultures d'une largeur hors liste ne se rangent sous aucune : une densité ne se
	 * transpose pas d'une largeur à l'autre.
	 */
	public function testCultivationOutsideTheListIsRangedNowhere(): void {

		$conducts = CultivationConductLib::getConducts(
			$this->getCollection(CultivationSetting::CONDUCT_STRUCTURES_MIN, ['bedWidth' => 85]),
			85
		);

		$this->assertEquals(array_keys(CultivationSetting::BED_WIDTHS), array_keys($conducts['widths']));
		$this->assertEquals([], $this->getAll($conducts), 'le groupe 75 - 80 ouvert ne doit pas ramasser les cultures de 85');

		foreach($conducts['widths'] as $bedWidth => $width) {
			$this->assertEquals(0, $width['conducts'], 'la largeur '.$bedWidth.' ne doit porter aucune conduite');
		}

	}

	/**
	 * Trois cartes par mode, les plus pratiquées, plein champ d'abord même quand le sous abri
	 * est plus pratiqué ; le total dit sur combien.
	 */
	public function testTopThreeOfEachMode(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$conducts = CultivationConductLib::getConducts($this->getConductsCollection([
			[$floor, ['rows' => 1]],
			[$floor + 3, ['rows' => 2]],
			[$floor + 1, ['rows' => 3]],
			[$floor + 2, ['rows' => 4]],
			[$floor + 9, ['rows' => 2, 'mode' => Cultivation::GREENHOUSE]],
		]), 80);

		$this->assertEquals([Cultivation::OPEN_FIELD, Cultivation::GREENHOUSE], array_keys($conducts['modes']));

		$openField = $conducts['modes'][Cultivation::OPEN_FIELD];

		$this->assertEquals(CultivationSetting::CONDUCT_TOP, count($openField['top']));
		$this->assertEquals([2, 4, 3], array_column($openField['top'], 'rows'), 'les plus pratiquées, dans l\'ordre');
		$this->assertEquals(4, $openField['total']);

		$this->assertEquals(1, $conducts['modes'][Cultivation::GREENHOUSE]['total']);
		$this->assertEquals($floor + 9, $conducts['peak'], 'le plus grand effectif, tous modes confondus');

	}

	/**
	 * L'écran ne dit que plein champ et sous abri, chacun dans sa couleur : une culture en mode
	 * mixte n'entre dans aucune conduite.
	 */
	public function testMixedModeIsLeftOut(): void {

		$conducts = CultivationConductLib::getConducts(
			$this->getCollection(CultivationSetting::CONDUCT_STRUCTURES_MIN, ['mode' => Cultivation::MIX]),
			80
		);

		$this->assertEquals([], $this->getAll($conducts));
		$this->assertEquals(0, $conducts['widths'][75]['structures']);

	}

	/**
	 * Une rangée par mode qui a des conduites. La densité moyenne est celle des cartes, pondérée
	 * par leurs fermes : une moyenne simple des cartes donnerait à une conduite de cinq fermes le
	 * poids d'une de quinze. Les densités saisies n'y entrent pas.
	 */
	public function testSummaryFollowsTheModes(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$conducts = CultivationConductLib::getConducts($this->getConductsCollection([
			[$floor, ['rows' => 2, 'density' => 6.0]],
			[$floor * 3, ['rows' => 3, 'density' => 9.0]],
			[$floor, ['rows' => 4, 'mode' => Cultivation::GREENHOUSE, 'density' => 20.0]],
		]), 80);

		$summary = $conducts['summary'];

		$this->assertEquals([Cultivation::OPEN_FIELD, Cultivation::GREENHOUSE], array_keys($summary), 'dans l\'ordre des modes');
		$this->assertEquals(($floor * 5.0 + $floor * 3 * 7.5) / ($floor * 4), $summary[Cultivation::OPEN_FIELD]['density']['average'], 'les cartes de 5 et 7,5 pondérées par leurs fermes');
		$this->assertEquals(['average' => 10.0, 'low' => 10.0, 'high' => 10.0], $summary[Cultivation::GREENHOUSE]['density'], 'la carte de 4 rangs à 40 cm sur 80 cm et 20 cm de passe-pied, et non les 20 saisis');

		$onlyOpenField = CultivationConductLib::getConducts($this->getCollection($floor), 80);

		$this->assertEquals([Cultivation::OPEN_FIELD], array_keys($onlyOpenField['summary']), 'un mode sans conduite n\'a pas de rangée');

	}

	/**
	 * Le 20e et le 80e centile s'interpolent entre les deux rangs qui les encadrent, sur la
	 * liste triée, quel que soit l'ordre où les cultures arrivent.
	 */
	public function testPercentileInterpolatesBetweenRanks(): void {

		$getPercentile = new \ReflectionMethod(CultivationConductLib::class, 'getPercentile');

		foreach([
			[[60.0, 10.0, 30.0, 20.0, 50.0, 40.0], 0.2, 20.0],
			[[60.0, 10.0, 30.0, 20.0, 50.0, 40.0], 0.8, 50.0],
			[[4.0, 1.0, 3.0, 2.0], 0.2, 1.6],
			[[4.0, 1.0, 3.0, 2.0], 0.8, 3.4],
			[[7.0], 0.2, 7.0],
			[[7.0], 0.8, 7.0],
		] as [$values, $share, $expected]) {
			$this->assertEquals($expected, round($getPercentile->invoke(NULL, $values, $share), 6), implode(', ', $values).' au centile '.$share);
		}

	}

	/**
	 * L'intervalle de la densité se prend ferme par ferme sur les cartes, et non carte par carte :
	 * entre une carte de cinq fermes à 2,5 et une de cinq à 7,5, une carte de dix fermes à 5 ne
	 * fait pas tomber les deux bornes sur 3,5 et 6,5.
	 */
	public function testSummaryDensitySpreadsFarmByFarm(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$conducts = CultivationConductLib::getConducts($this->getConductsCollection([
			[$floor, ['rows' => 1]],
			[$floor + 5, ['rows' => 2]],
			[$floor, ['rows' => 3]],
		]), 80);

		$this->assertEquals(['average' => 5.0, 'low' => 2.5, 'high' => 7.5], array_map(fn(float $value) => round($value, 6), $conducts['summary'][Cultivation::OPEN_FIELD]['density']));

	}

	/**
	 * La densité du résumé est celle des cartes affichées : une conduite passée le seuil mais hors
	 * des CONDUCT_TOP plus pratiquées n'y entre pas.
	 */
	public function testSummaryDensityIsTheCards(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$conducts = CultivationConductLib::getConducts($this->getConductsCollection([
			[$floor + 3, ['rows' => 1]],
			[$floor + 2, ['rows' => 2]],
			[$floor + 1, ['rows' => 3]],
			[$floor, ['rows' => 4, 'plantSpacing' => 20.0]],
		]), 80);

		$this->assertEquals([1, 2, 3], array_column($conducts['modes'][Cultivation::OPEN_FIELD]['top'], 'rows'), 'la conduite de 4 rangs n\'a pas de carte');
		$this->assertEquals(
			round((($floor + 3) * 2.5 + ($floor + 2) * 5.0 + ($floor + 1) * 7.5) / (3 * $floor + 6), 6),
			round($conducts['summary'][Cultivation::OPEN_FIELD]['density']['average'], 6),
			'la moyenne pondérée des trois cartes, sans les 20 de la quatrième conduite'
		);
	}

	/**
	 * Une densité extrême hors de toute conduite retenue ne déplace pas la moyenne : seule la
	 * pratique partagée par le seuil de structures y entre.
	 */
	public function testSummaryIgnoresADensityOutsideTheConducts(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$reference = CultivationConductLib::getConducts($this->getCollection($floor), 80);

		$outOfConduct = $this->getCollection($floor);
		$outOfConduct[] = $this->getCultivation($floor + 1, ['rows' => 5, 'density' => 500.0]);

		$this->assertEquals($reference['summary'], CultivationConductLib::getConducts($outOfConduct, 80)['summary']);

	}

	/**
	 * L'objectif de rendement d'un mode se tait sous CONDUCT_YIELD_CULTIVATIONS_MIN objectifs
	 * et sous CONDUCT_STRUCTURES_MIN structures qui les annoncent : vingt objectifs d'une
	 * seule structure dans une conduite partagée donneraient sinon sa moyenne à lire.
	 */
	public function testSummaryYieldNeedsCultivationsAndStructures(): void {

		$structures = CultivationSetting::CONDUCT_STRUCTURES_MIN;
		$cultivations = CultivationSetting::CONDUCT_YIELD_CULTIVATIONS_MIN;

		$getYield = function(int $yieldStructures, int $yields): ?array {

			$structures = CultivationSetting::CONDUCT_STRUCTURES_MIN;

			// La conduite passe toujours le seuil : les structures sans objectif la complètent.
			$cCultivation = $this->getCollection($structures);

			for($index = 0; $index < $yields; $index++) {
				$cCultivation[] = $this->getCultivation($index % $yieldStructures + 1, ['yieldExpected' => 6.0]);
			}

			return CultivationConductLib::getConducts($cCultivation, 80)['summary'][Cultivation::OPEN_FIELD]['yieldExpected'];

		};

		$this->assertEquals(['average' => 6.0, 'low' => 6.0, 'high' => 6.0], $getYield($structures, $cultivations), 'aux deux seuils');
		$this->assertEquals(NULL, $getYield($structures, $cultivations - 1), 'un objectif sous le seuil de cultures');
		$this->assertEquals(NULL, $getYield($structures - 1, $cultivations), 'une structure sous le seuil');

	}

	/**
	 * La moyenne de l'objectif se prend après l'écartement des déciles, les centiles sur tous
	 * les objectifs : deux fautes de frappe à 60 pour 6 ne la déplacent pas.
	 */
	public function testSummaryYieldAverageIsTrimmed(): void {

		$cCultivation = new \Collection();

		foreach(array_merge(array_fill(0, 18, 6.0), [60.0, 60.0]) as $index => $yield) {
			$cCultivation[] = $this->getCultivation($index % CultivationSetting::CONDUCT_STRUCTURES_MIN + 1, ['yieldExpected' => $yield]);
		}

		$yield = CultivationConductLib::getConducts($cCultivation, 80)['summary'][Cultivation::OPEN_FIELD]['yieldExpected'];

		$this->assertEquals(6.0, $yield['average']);
		$this->assertEquals(6.0, $yield['low']);
		$this->assertEquals(6.0, $yield['high'], 'deux valeurs sur vingt n\'atteignent pas le 80e centile');

	}

	/**
	 * La grille de la vue experte range ses lignes et ses colonnes par valeur croissante, sans
	 * doublon, quel que soit l'ordre de pratique.
	 */
	public function testMapAxesAreSorted(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$conducts = CultivationConductLib::getConducts($this->getConductsCollection([
			[$floor + 2, ['rows' => 4, 'plantSpacing' => 30.0]],
			[$floor + 1, ['rows' => 2, 'plantSpacing' => 40.0]],
			[$floor, ['rows' => 4, 'plantSpacing' => 40.0, 'mode' => Cultivation::GREENHOUSE]],
		]), 80);

		$this->assertEquals([2, 4], $conducts['map']['rows']);
		$this->assertEquals([30.0, 40.0], $conducts['map']['spacings']);
		$this->assertEquals(3, count($conducts['map']['conducts']));

	}

	/**
	 * La légende de la grille ne nomme que les modes qu'elle montre, dans l'ordre des bandes.
	 */
	public function testMapNamesOnlyItsModes(): void {

		$floor = CultivationSetting::CONDUCT_STRUCTURES_MIN;

		$conducts = CultivationConductLib::getConducts($this->getCollection($floor), 80);

		$this->assertEquals([Cultivation::OPEN_FIELD], $conducts['map']['modes']);

		$conducts = CultivationConductLib::getConducts($this->getConductsCollection([
			[$floor + 1, ['mode' => Cultivation::GREENHOUSE]],
			[$floor, ['rows' => 3]],
		]), 80);

		$this->assertEquals([Cultivation::OPEN_FIELD, Cultivation::GREENHOUSE], $conducts['map']['modes']);

	}

	public function testCultivationInABlockHasNoConduct(): void {

		$conducts = CultivationConductLib::getConducts(
			$this->getCollection(CultivationSetting::CONDUCT_STRUCTURES_MIN, ['use' => Cultivation::BLOCK]),
			80
		);

		$this->assertEquals([], $this->getAll($conducts));

	}

	/**
	 * Une conduite se dessine, donc elle demande ses mesures : le plan ne se devine pas à
	 * deux sur trois, et une culture incomplète sort avant même d'être comptée dans un seuil.
	 */
	public function testConductWithAMissingMeasureIsLeftOut(): void {

		foreach(['rows', 'plantSpacing', 'density'] as $property) {

			$conducts = CultivationConductLib::getConducts(
				$this->getCollection(CultivationSetting::CONDUCT_STRUCTURES_MIN, [$property => NULL]),
				80
			);

			$this->assertEquals([], $this->getAll($conducts), 'sans '.$property.', la conduite ne doit pas s\'afficher');
			$this->assertEquals(0, $conducts['widths'][75]['structures'], 'sans '.$property.', le groupe 75 - 80 ne doit compter personne');

		}

	}


	/**
	 * La densité d'une carte est celle de ses rangs et de son écartement sur la planche la plus
	 * pratiquée de la conduite, et non la médiane des densités saisies, qui mêle des planches
	 * différentes. Le cas est celui de la pomme de terre en 2 rangs à 30 cm sur les planches de
	 * 75-80 cm (glaçon du 2026-11-06) : la médiane saisie donnait 6,06, alors qu'une série de
	 * 80 cm à 40 cm de passe-pied y entre à 5,56, ce que le menu « Reprendre une densité » disait.
	 * Un passe-pied de 1 cm, qui se saisit pour dire qu'il n'y en a pas, ne désigne pas la planche,
	 * même porté par plus de fermes.
	 */
	public function testDensityIsTheConductOnItsBed(): void {

		$conduct = ['rows' => 2, 'plantSpacing' => 30.0];

		$conducts = CultivationConductLib::getConducts($this->getConductsCollection([
			[1, ['bedWidth' => 75, 'alleyWidth' => 35, 'density' => 6.06] + $conduct],
			[1, ['bedWidth' => 80, 'alleyWidth' => 30, 'density' => 6.06] + $conduct],
			[2, ['bedWidth' => 80, 'alleyWidth' => NULL, 'density' => 8.33] + $conduct],
			[3, ['bedWidth' => 80, 'alleyWidth' => 40, 'density' => 5.56] + $conduct],
			[4, ['bedWidth' => 80, 'alleyWidth' => 1, 'density' => 8.23] + $conduct],
		]), 80);

		$card = $conducts['modes'][Cultivation::OPEN_FIELD]['top'][0];

		$this->assertEquals(11, $card['structures']);
		$this->assertEquals(5.56, round($card['density'], 2), 'la densité de 2 rangs à 30 cm sur 80 cm et 40 cm de passe-pied, la planche de trois fermes, et non la médiane saisie de 6,06');
		$this->assertEquals(CultivationConductLib::getDensityOn($conduct, 80, 40), $card['density'], 'le calcul du menu « Reprendre une densité » sur la même planche');

	}


}
?>
