<?php
namespace aggregate;

/**
 * Les conduites d'une espèce : comment les structures montent leurs planches.
 *
 * Une **conduite** est un quadruplet — largeur de planche, nombre de rangs, écartement
 * sur le rang, mode — que plusieurs structures pratiquent à l'identique. Ce n'est pas
 * une moyenne : c'est un cas réel, et le nombre de structures qui le pratiquent dit
 * tout ce qu'il y a à en dire.
 *
 * Rien ici n'écrit ni ne requête. Tout se joue sur les colonnes que la projection a
 * déposées (`CultivationProjectionLib`), sur la collection **déjà filtrée** par
 * `CultivationCropPlanLib::findByFilters()` : les conduites se comptent donc sur
 * exactement le même échantillon que les chiffres affichés au-dessus d'elles, et le
 * bandeau de filtres agit sur les deux. Les seuils viennent de `CultivationSetting`
 * et se déplacent sans rien reconstruire.
 */
class CultivationConductLib {

	/**
	 * Les modes que l'écran sait dire, dans l'ordre où il les montre (le
	 * 2026-09-21 : « le top 3 PC et le top 3 sous abri »). Chacun a sa couleur dans
	 * le socle, `--open-field` et `--greenhouse`.
	 */
	const MODES = [Cultivation::OPEN_FIELD, Cultivation::GREENHOUSE];

	/**
	 * Les conduites d'une largeur de planche, et de quoi en choisir une autre.
	 *
	 * `$bedWidth` est la largeur demandée par l'adresse ou, à défaut, celle que la
	 * structure connectée a réglée. Elle se ramène toujours à une largeur de
	 * `CultivationSetting::BED_WIDTHS` (`resolveBedWidth()`), et c'est la largeur
	 * résolue qui revient à l'appelant : la page la repose dans ses filtres, pour que
	 * ses liens la portent telle quelle.
	 *
	 * `CultivationSetting::BED_WIDTH_ALL` réunit les conduites de toutes les largeurs de
	 * la liste. Elles ne servent alors qu'aux moyennes : `modes` reste vide.
	 *
	 * Rendu :
	 * - `bedWidth` : la largeur ouverte, `BED_WIDTH_ALL` pour toutes, `NULL` si l'espèce n'a aucune conduite, quelle que soit la largeur demandée ;
	 * - `widths` : pour chaque largeur de la liste, ses conduites et ses structures ;
	 * - `modes` : par mode, les plus pratiquées (`top`) et leur nombre total ;
	 * - `summary` : par mode, la densité des cartes et l'objectif de rendement des conduites retenues (`getSummary()`) ;
	 * - `map` : les rangs et écartements rencontrés, et toutes les conduites ;
	 * - `peak` : l'effectif de la conduite la plus pratiquée, qui fixe les tailles ;
	 * - `yieldUnit` : l'unité des objectifs de rendement (`getYieldUnit()`).
	 */
	public static function getConducts(\Collection $cCultivation, ?int $bedWidth): array {

		$cultivations = self::getOnBed($cCultivation);
		$yieldUnit = self::getYieldUnit($cultivations);

		$groups = [];
		$widths = [];

		foreach(CultivationSetting::BED_WIDTHS as $width => $bedWidths) {

			$groups[$width] = self::getByBedWidth($cultivations, $bedWidths, $yieldUnit);

			// Les largeurs de la liste fermée sont toujours proposées, y compris celles
			// qui ne portent aucune conduite : le choix ne change pas d'une espèce à
			// l'autre, et une largeur vide dit quelque chose de l'espèce.
			$widths[$width] = [
				'bedWidths' => $bedWidths,
				'conducts' => count($groups[$width]),
				'structures' => self::countStructures($groups[$width]),
			];

		}

		// Sans aucune conduite, toutes largeurs confondues, aucune largeur ne s'ouvre, même demandée ou réglée par la
		// structure : l'écran dirait « aucune sur 75 - 80 cm » d'une espèce qu'aucune autre largeur ne montre davantage.
		$bedWidth = (array_sum(array_column($widths, 'structures')) > 0) ? self::resolveBedWidth($bedWidth, $widths) : NULL;

		if($bedWidth === NULL) {
			$conducts = [];
		} else if($bedWidth === CultivationSetting::BED_WIDTH_ALL) {
			$conducts = array_merge(...array_values($groups));
		} else {
			$conducts = $groups[$bedWidth];
		}

		if($bedWidth === CultivationSetting::BED_WIDTH_ALL) {
			$modes = [];
			// Toutes les largeurs n'ont pas de cartes : leur densité est celle des cartes de chaque largeur.
			$cards = array_merge(...array_map(fn(array $group) => self::getCards(self::getModes($group)), array_values($groups)));
		} else {
			$modes = self::getModes($conducts);
			$cards = self::getCards($modes);
		}

		return [
			'bedWidth' => $bedWidth,
			'widths' => $widths,
			'modes' => $modes,
			'summary' => self::getSummary($conducts, $cards),
			'map' => self::getMap($conducts),
			'peak' => ($conducts === []) ? 0 : max(array_column($conducts, 'structures')),
			'yieldUnit' => $yieldUnit,
		];

	}

	/**
	 * La conduite d'une variété à la largeur de planche demandée, ou NULL sous
	 * CONDUCT_STRUCTURES_MIN structures à cette largeur.
	 *
	 * Les largeurs se comptent sur les cultures et non sur les conduites comme dans getConducts() :
	 * une variété réunit rarement cinq structures sur la même conduite, et les rangs et la densité
	 * rendus ici sont des médianes de toute la largeur. `isStructureBedWidth` dit si cette largeur
	 * est celle de la structure, `isNearestBedWidth` si elle est le groupe le plus proche d'un réglage
	 * hors de la liste, et `isMostPracticed` si, faute de largeur demandée, c'est la plus pratiquée.
	 */
	public static function getVarietyConduct(\Collection $cCultivation, ?int $bedWidth, ?int $bedWidthStructure): ?array {

		$cultivations = self::getOnBed($cCultivation);

		$widths = [];

		foreach(CultivationSetting::BED_WIDTHS as $width => $bedWidths) {

			$onWidth = array_filter($cultivations, fn($cultivation) => in_array($cultivation['bedWidth'], $bedWidths, TRUE));

			$widths[$width] = [
				'bedWidths' => $bedWidths,
				'structures' => count(array_unique(array_column($onWidth, 'structure'))),
			];

		}

		$width = self::resolveBedWidth($bedWidth, $widths);

		if($width === NULL or $widths[$width]['structures'] < CultivationSetting::CONDUCT_STRUCTURES_MIN) {
			return NULL;
		}

		$bedWidths = $widths[$width]['bedWidths'];

		$onWidth = array_filter($cultivations, fn($cultivation) => in_array($cultivation['bedWidth'], $bedWidths, TRUE));

		return [
			'bedWidths' => $bedWidths,
			'isStructureBedWidth' => in_array($bedWidthStructure, $bedWidths, TRUE),
			// Les liens de la page portent le groupe résolu et non le réglage : seul ce dernier situe la planche de la structure.
			'isNearestBedWidth' => ($bedWidthStructure !== NULL and in_array($bedWidthStructure, $bedWidths, TRUE) === FALSE and self::resolveBedWidth($bedWidthStructure, $widths) === $width),
			'isMostPracticed' => ($bedWidth === NULL),
			'structures' => $widths[$width]['structures'],
			// Un rang ne se coupe pas : une médiane entre deux nombres de rangs s'arrondit.
			'rows' => (int)round(self::getMedian(array_column($onWidth, 'rows'))),
			'density' => self::getMedian(array_column($onWidth, 'density')),
		];

	}

	/**
	 * Le groupe de largeurs où tombe une largeur demandée, quelle que soit la pratique de la variété.
	 */
	public static function getBedWidthGroup(?int $bedWidth): ?array {

		if($bedWidth === NULL) {
			return NULL;
		}

		$widths = array_map(fn($bedWidths) => ['bedWidths' => $bedWidths, 'structures' => 0], CultivationSetting::BED_WIDTHS);

		return CultivationSetting::BED_WIDTHS[self::resolveBedWidth($bedWidth, $widths)];

	}

	/**
	 * L'unité dans laquelle l'espèce annonce le plus ses objectifs de rendement, comptée en
	 * cultures qui en portent un, toutes largeurs confondues, la première de l'enum à égalité.
	 *
	 * Une médiane ne mêle pas deux unités, et l'espèce entière n'en garde qu'une pour que
	 * ses cartes se comparent d'une largeur à l'autre. Le kilo seul ne convient pas : mesuré
	 * le 2026-09-21, la laitue porte 3 999 objectifs en pièces contre 264 en kg, le radis
	 * botte 2 080 en bottes contre 108 en kg (« a priori on parle plutôt de pièces
	 * non ? »).
	 */
	protected static function getYieldUnit(array $cultivations): string {

		$counts = array_fill_keys([Cultivation::KG, Cultivation::UNIT, Cultivation::BUNCH], 0);

		foreach($cultivations as $cultivation) {

			if($cultivation['yieldExpected'] !== NULL) {
				$counts[$cultivation['mainUnit']]++;
			}

		}

		return array_search(max($counts), $counts, TRUE);

	}

	/**
	 * La largeur ouverte.
	 *
	 * Une largeur donnée ouvre le groupe qui porte la largeur de la liste la plus proche,
	 * la plus étroite à égale distance (90 ouvre 75 - 80, 110 ouvre 100) : une structure réglée hors liste
	 * voit ainsi la planche qui ressemble le plus à la sienne (2026-09-21).
	 * Une largeur de la liste qui ne porte rien reste ouverte, et l'écran le dit :
	 * basculer seul sur une autre ferait croire que c'est celle qu'on a demandée.
	 *
	 * Sans largeur, la plus pratiquée en structures, la plus étroite à égalité, et
	 * `NULL` quand aucune ne porte de conduite. Toutes les largeurs restent ouvertes
	 * tant qu'une seule porte une conduite, sans quoi l'écran dirait « aucune sur
	 * cette largeur » d'une largeur qui n'existe pas.
	 */
	protected static function resolveBedWidth(?int $bedWidth, array $widths): ?int {

		if($bedWidth === CultivationSetting::BED_WIDTH_ALL) {
			return (array_sum(array_column($widths, 'structures')) > 0) ? $bedWidth : NULL;
		}

		if($bedWidth !== NULL) {

			$nearest = NULL;
			$nearestGroup = NULL;

			foreach($widths as $width => $group) {

				foreach($group['bedWidths'] as $member) {

					if($nearest === NULL or abs($member - $bedWidth) < abs($nearest - $bedWidth)) {
						$nearest = $member;
						$nearestGroup = $width;
					}

				}

			}

			return $nearestGroup;

		}

		$best = NULL;

		foreach($widths as $width => $group) {

			if($group['structures'] > 0 and ($best === NULL or $group['structures'] > $widths[$best]['structures'])) {
				$best = $width;
			}

		}

		return $best;

	}

	/**
	 * Les plus pratiquées de chaque mode, la liste étant déjà triée par
	 * `getByBedWidth()`. Un mode sans conduite n'a pas d'entrée : le filtre de mode de
	 * la page, qui vide l'autre en amont, n'en laisse ainsi qu'un.
	 */
	protected static function getModes(array $conducts): array {

		$modes = [];

		foreach(self::MODES as $mode) {

			$conductsMode = self::forget(self::findByMode($conducts, $mode));

			if($conductsMode === []) {
				continue;
			}

			$modes[$mode] = [
				'top' => array_slice($conductsMode, 0, CultivationSetting::CONDUCT_TOP),
				'total' => count($conductsMode),
			];

		}

		return $modes;

	}

	/**
	 * Les cartes de conduite d'une largeur, tous modes réunis.
	 */
	protected static function getCards(array $modes): array {

		return array_merge(...array_column($modes, 'top'));

	}

	/**
	 * Ce que pratiquent les conduites retenues, mode par mode : la densité moyenne et
	 * l'objectif de rendement moyen, chacun avec l'intervalle où se tient le gros des
	 * fermes ou des cultures, entre les centiles `CONDUCT_SPREAD_LOW` et `CONDUCT_SPREAD_HIGH`
	 * (le 2026-11-05 : « le plus souvent entre X et Y », écrit ensuite « X à Y »).
	 *
	 * La densité est celle des cartes (`$cards`), chacune comptée autant de fois qu'elle a de
	 * fermes : la moyenne est celle des cartes pondérée par leurs fermes, et les centiles se
	 * prennent ferme par ferme (arbitré le 2026-11-06). Une conduite n'a ainsi qu'un chiffre sur
	 * la page, celui que sa carte calcule sur sa planche (getDensityOn()) : les densités saisies
	 * se rapportent chacune à sa planche et à son passe-pied, et leur moyenne disait 6,63 pour la
	 * pomme de terre en 75-80 cm quand sa carte la plus pratiquée disait 5,56.
	 *
	 * L'objectif de rendement se prend sur les objectifs saisis de toutes les conduites passées
	 * le seuil, et demande en plus les seuils de `isYieldShown()`. Sa moyenne se
	 * prend après l'écartement de `trimYields()`, une faute de frappe d'un ordre de
	 * grandeur suffisant à la déplacer ; ses centiles, qui n'y sont pas sensibles, sur
	 * tous les objectifs.
	 */
	protected static function getSummary(array $conducts, array $cards): array {

		$summary = [];

		foreach(self::MODES as $mode) {

			$conductsMode = self::findByMode($conducts, $mode);

			if($conductsMode === []) {
				continue;
			}

			$densities = array_merge(...array_map(fn(array $card) => array_fill(0, $card['structures'], $card['density']), self::findByMode($cards, $mode)));
			$yields = array_merge(...array_column($conductsMode, 'yieldExpectedValues'));
			$yieldStructures = array_unique(array_merge(...array_column($conductsMode, 'yieldStructureIds')));

			$summary[$mode] = [
				'density' => [
					'average' => self::getAverage($densities),
					'low' => self::getPercentile($densities, CultivationSetting::CONDUCT_SPREAD_LOW),
					'high' => self::getPercentile($densities, CultivationSetting::CONDUCT_SPREAD_HIGH),
				],
				'yieldExpected' => self::isYieldShown(count($yields), count($yieldStructures)) ? [
					'average' => self::getAverage(self::trimYields($yields)),
					'low' => self::getPercentile($yields, CultivationSetting::CONDUCT_SPREAD_LOW),
					'high' => self::getPercentile($yields, CultivationSetting::CONDUCT_SPREAD_HIGH),
				] : NULL,
			];

		}

		return $summary;

	}

	/**
	 * La planche la plus pratiquée d'une conduite, `[largeur, passe-pied]`, comptée en structures.
	 * L'égalité se tranche vers la planche la plus large puis le passe-pied le plus étroit, pour que
	 * la carte ne change pas d'une lecture à l'autre. Sans aucune culture qui désigne sa planche
	 * (CultivationSetting::ALLEY_WIDTH_MIN), c'est la planche dessinée, sans passe-pied.
	 */
	protected static function getMostPracticedBed(array $beds, int $bedWidthDrawn): array {

		if($beds === []) {
			return [$bedWidthDrawn, NULL];
		}

		$candidates = [];

		foreach($beds as $bed => $structures) {
			[$bedWidth, $alleyWidth] = array_map(intval(...), explode('/', $bed));
			$candidates[] = [count($structures), $bedWidth, $alleyWidth];
		}

		usort($candidates, fn(array $first, array $second) => [$second[0], $second[1], $first[2]] <=> [$first[0], $first[1], $second[2]]);

		return [$candidates[0][1], $candidates[0][2]];

	}

	/**
	 * La densité d'une conduite (`rows`, `plantSpacing`) sur une planche, par la formule qui donne
	 * la sienne à une série (CropLib::calculateDensity()). C'est le seul calcul de la densité d'une
	 * conduite : sa carte et le menu « Reprendre une densité » l'appellent l'un et l'autre, la
	 * carte sur sa planche, le menu sur celle de la série. Un passe-pied absent compte pour zéro,
	 * comme dans DensityPlanLib::get().
	 */
	public static function getDensityOn(array $conduct, int $bedWidth, ?int $alleyWidth): float {

		return \sequence\CropLib::calculateDensity(
			new \series\Cultivation(['rows' => $conduct['rows'], 'plantSpacing' => $conduct['plantSpacing']]),
			new \series\Series(['use' => \series\Series::BED, 'bedWidth' => $bedWidth, 'alleyWidth' => $alleyWidth ?? 0])
		);

	}

	/**
	 * La moyenne d'une liste de valeurs qui n'est jamais vide.
	 */
	protected static function getAverage(array $values): float {

		return array_sum($values) / count($values);

	}

	/**
	 * Le centile `$share` (entre 0 et 1) d'une liste de valeurs qui n'est jamais vide,
	 * interpolé entre les deux rangs qui l'encadrent (rang `$share × (n − 1)` de la
	 * liste triée). Il tombe donc rarement sur la valeur d'une seule culture.
	 */
	protected static function getPercentile(array $values, float $share): float {

		sort($values);

		$rank = $share * (count($values) - 1);
		$below = (int)floor($rank);
		$above = min($below + 1, count($values) - 1);

		return $values[$below] + ($rank - $below) * ($values[$above] - $values[$below]);

	}

	/**
	 * La grille de la vue experte : les nombres de rangs et les écartements que portent
	 * les conduites, croissants, et les conduites elles-mêmes, chacune placée par ses
	 * deux valeurs.
	 */
	protected static function getMap(array $conducts): array {

		$rows = array_values(array_unique(array_column($conducts, 'rows')));
		$spacings = array_values(array_unique(array_column($conducts, 'plantSpacing')));

		sort($rows);
		sort($spacings);

		return [
			'modes' => array_values(array_intersect(self::MODES, array_column($conducts, 'mode'))),
			'rows' => $rows,
			'spacings' => $spacings,
			'conducts' => self::forget($conducts),
		];

	}

	protected static function findByMode(array $conducts, string $mode): array {
		return array_values(array_filter($conducts, fn(array $conduct) => $conduct['mode'] === $mode));
	}

	/**
	 * Ce qui a servi à compter ne sort pas de ce Lib.
	 *
	 * Les identifiants de structure ne servent qu'à compter sans doublon
	 * (`countStructures()`, `getSummary()`), et les valeurs de chaque culture qu'à prendre
	 * les médianes et les moyennes : les rendre à l'appelant offrirait à n'importe quel écran de quoi défaire
	 * l'anonymat que le seuil pose, en recoupant deux espèces ou en lisant une série de
	 * valeurs dont plusieurs n'appartiennent qu'à une structure.
	 */
	protected static function forget(array $conducts): array {

		foreach($conducts as &$conduct) {
			unset($conduct['structureIds'], $conduct['yieldValues'], $conduct['yieldExpectedValues'], $conduct['yieldStructureIds']);
		}

		// La référence survit à la boucle : une écriture ultérieure sur $conduct
		// écraserait la dernière conduite du tableau.
		unset($conduct);

		return $conducts;

	}

	/**
	 * Les cultures qui décrivent une planche, réduites à ce qui fait une conduite.
	 *
	 * Une culture en bloc n'a pas de planche, et une culture dont l'un des quatre
	 * termes manque ne peut se ranger nulle part : le remplissage mesuré le 2026-09-20
	 * va de 91 % (`rows`) à 98 % (`bedWidth`) des lignes en ligne. La densité est
	 * exigée en plus des quatre, parce que c'est elle qui place la conduite sur la
	 * courbe.
	 *
	 * Une culture en mode mixte est écartée : l'écran ne parle que de plein champ et
	 * de sous abri, chacun dans sa couleur, et mesuré le 2026-09-21 sur les cultures
	 * en ligne en planche, le mixte en porte 554 sur 45 241.
	 */
	protected static function getOnBed(\Collection $cCultivation): array {

		$cultivations = [];

		foreach($cCultivation as $eCultivation) {

			if($eCultivation['use'] !== Cultivation::BED) {
				continue;
			}

			if(in_array($eCultivation['mode'], self::MODES, TRUE) === FALSE) {
				continue;
			}

			if(
				$eCultivation['bedWidth'] === NULL or
				$eCultivation['rows'] === NULL or
				$eCultivation['plantSpacing'] === NULL or
				$eCultivation['density'] === NULL
			) {
				continue;
			}

			$cultivations[] = [
				'bedWidth' => (int)$eCultivation['bedWidth'],
				'alleyWidth' => $eCultivation['alleyWidth'],
				'rows' => (int)$eCultivation['rows'],
				'plantSpacing' => (float)$eCultivation['plantSpacing'],
				'mode' => $eCultivation['mode'],
				'density' => (float)$eCultivation['density'],
				'structure' => $eCultivation['structure']['id'],
				'yieldExpected' => $eCultivation['yieldExpected'],
				'mainUnit' => $eCultivation['mainUnit'],
			];

		}

		return $cultivations;

	}

	/**
	 * Les conduites d'un groupe de largeurs de planche, la plus pratiquée en tête. Une
	 * conduite réunit les cultures de toutes les largeurs du groupe. Seuls les objectifs
	 * dans `$yieldUnit` entrent dans la médiane.
	 *
	 * Toutes les conduites d'un groupe se dessinent sur la plus large de ses planches
	 * (2026-09-25, « afficher les distances entre rangs sur la base 80cm ») :
	 * une largeur tirée de la majorité de chaque conduite faisait passer la référence de
	 * 75 à 80 cm d'une carte à la suivante, et les cotes entre rangs ne se comparaient
	 * plus.
	 *
	 * La densité se calcule sur la planche la plus pratiquée de la conduite, largeur et passe-pied
	 * (getMostPracticedBed()), par getDensityOn(), que le menu « Reprendre une densité » appelle
	 * aussi : une série sur cette planche y entre à la densité que sa carte annonce. La médiane des
	 * densités saisies mêlait des planches différentes, puisque la densité d'une culture se rapporte
	 * à sa largeur et à son passe-pied, et pouvait n'être celle d'aucune planche du groupe
	 * (2026-11-06, pomme de terre en 2 rangs à 30 cm : 6,06 sur la carte, 5,56 au menu).
	 */
	protected static function getByBedWidth(array $cultivations, array $bedWidths, string $yieldUnit): array {

		$bedWidthDrawn = max($bedWidths);

		$buckets = [];

		foreach($cultivations as $cultivation) {

			if(in_array($cultivation['bedWidth'], $bedWidths, TRUE) === FALSE) {
				continue;
			}

			$key = $cultivation['rows'].'/'.$cultivation['plantSpacing'].'/'.$cultivation['mode'];

			$buckets[$key] ??= [
				'rows' => $cultivation['rows'],
				'plantSpacing' => $cultivation['plantSpacing'],
				'mode' => $cultivation['mode'],
				'structures' => [],
				'densities' => [],
				'beds' => [],
				'yields' => [],
				'yieldStructures' => [],
			];

			$buckets[$key]['structures'][$cultivation['structure']] = TRUE;
			$buckets[$key]['densities'][] = $cultivation['density'];

			// Une culture sans passe-pied saisi, ou à moins de ALLEY_WIDTH_MIN, ne dit pas sur quelle planche elle est.
			if($cultivation['alleyWidth'] !== NULL and $cultivation['alleyWidth'] >= CultivationSetting::ALLEY_WIDTH_MIN) {
				$buckets[$key]['beds'][$cultivation['bedWidth'].'/'.$cultivation['alleyWidth']][$cultivation['structure']] = TRUE;
			}

			if($cultivation['yieldExpected'] !== NULL and $cultivation['mainUnit'] === $yieldUnit) {
				$buckets[$key]['yields'][] = (float)$cultivation['yieldExpected'];
				$buckets[$key]['yieldStructures'][$cultivation['structure']] = TRUE;
			}

		}

		$conducts = [];

		foreach($buckets as $bucket) {

			if(count($bucket['structures']) < CultivationSetting::CONDUCT_STRUCTURES_MIN) {
				continue;
			}

			[$densityBedWidth, $densityAlleyWidth] = self::getMostPracticedBed($bucket['beds'], $bedWidthDrawn);

			$yields = self::trimYields($bucket['yields']);

			// Sous les seuils, l'objectif se tait plutôt que de s'afficher comme les
			// autres. Ils se comptent sur les cultures qui annoncent un objectif,
			// avant l'écartement des déciles : c'est ce nombre que l'écran énonce.
			$yieldExpected = self::isYieldShown(count($bucket['yields']), count($bucket['yieldStructures'])) ?
				self::getMedian($yields) :
				NULL;

			$conducts[] = [
				'bedWidth' => $bedWidthDrawn,
				'rows' => $bucket['rows'],
				'plantSpacing' => $bucket['plantSpacing'],
				'mode' => $bucket['mode'],
				'structures' => count($bucket['structures']),
				'structureIds' => array_keys($bucket['structures']),
				'cultivations' => count($bucket['densities']),
				'density' => self::getDensityOn($bucket, $densityBedWidth, $densityAlleyWidth),
				'yieldExpected' => $yieldExpected,
				'yieldValues' => $yields,
				'yieldExpectedValues' => $bucket['yields'],
				'yieldStructureIds' => array_keys($bucket['yieldStructures']),
				'yieldCultivations' => count($yields),
			];

		}

		usort($conducts, function(array $first, array $second) {
			return [$second['structures'], $second['cultivations'], $first['rows']]
				<=> [$first['structures'], $first['cultivations'], $second['rows']];
		});

		return $conducts;

	}

	/**
	 * Un objectif de rendement s'affiche à partir de `CONDUCT_YIELD_CULTIVATIONS_MIN`
	 * cultures qui l'annoncent et de `CONDUCT_STRUCTURES_MIN` structures parmi elles,
	 * sur une carte comme dans les moyennes d'un mode (décidé le 2026-11-05) : une
	 * conduite réunit cinq structures, mais une seule peut y annoncer tous les
	 * objectifs, et sa médiane serait alors la sienne.
	 */
	protected static function isYieldShown(int $yieldCultivations, int $yieldStructures): bool {

		return (
			$yieldCultivations >= CultivationSetting::CONDUCT_YIELD_CULTIVATIONS_MIN and
			$yieldStructures >= CultivationSetting::CONDUCT_STRUCTURES_MIN
		);

	}

	/**
	 * Les objectifs de rendement, la même part écartée en bas et en haut. Les bornes
	 * sont des valeurs et non des rangs : une valeur égale à la borne reste, sans quoi
	 * deux cultures au même objectif seraient traitées différemment selon leur place
	 * dans le tri.
	 */
	protected static function trimYields(array $yields): array {

		if($yields === []) {
			return [];
		}

		sort($yields);

		$trim = (int)(CultivationSetting::CONDUCT_YIELD_TRIM * count($yields));

		$low = $yields[$trim];
		$high = $yields[count($yields) - 1 - $trim];

		return array_values(array_filter($yields, fn(float $yield) => $yield >= $low and $yield <= $high));

	}

	/**
	 * Le nombre de structures d'un ensemble de conduites.
	 *
	 * Additionner les effectifs des conduites donnerait un nombre plus grand que le
	 * parc : une structure qui pratique deux conduites de la même largeur compte dans
	 * les deux. Mesuré le 2026-09-21 sur la tomate plantée, groupe de 75 : ses quatre
	 * conduites additionnent 26 structures, le groupe n'en compte que 20.
	 */
	protected static function countStructures(array $conducts): int {

		$structures = [];

		foreach($conducts as $conduct) {

			foreach($conduct['structureIds'] as $structureId) {
				$structures[$structureId] = TRUE;
			}

		}

		return count($structures);

	}

	/**
	 * La médiane d'une liste de valeurs, vide si la liste l'est.
	 */
	protected static function getMedian(array $values): ?float {

		if($values === []) {
			return NULL;
		}

		sort($values);

		$count = count($values);
		$middle = intdiv($count, 2);

		return ($count % 2 === 1) ?
			$values[$middle] :
			($values[$middle - 1] + $values[$middle]) / 2;

	}

}
?>
