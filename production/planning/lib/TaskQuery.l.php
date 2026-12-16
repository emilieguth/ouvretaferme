<?php
namespace planning;

/**
 * La recherche « Espèce ou série », commune à ses écrans (M-HorsSerie-3) : « Nouvelle intervention »
 * (`TASK`), « Nouvelle récolte » (`HARVEST`), la fiche d'une série du plan d'assolement, qui n'écrit que sur
 * une série (`SERIES`), et « Nouvelle récolte » de l'écran Récoltes, qui suit la saisie choisie : les séries puis
 * les espèces hors série en saisie par série (`HARVEST`), les séries puis les espèces en saisie par espèce (`PLANT`,
 * retour 86). Le champ se décide une fois (`getField()`), et la recherche part de lui (`get()`) :
 * `TaskQueryUi` dessine l'un et l'autre sans rien redécider.
 *
 * Une structure sans série (`Feature::hasCultivations`) ne cherche que les espèces, sans rangée ni titre : elles
 * sont alors toute la liste.
 */
class TaskQueryLib {

	const string TASK = 'task';
	const string HARVEST = 'harvest';
	const string SERIES = 'series';
	const string PLANT = 'plant';

	/**
	 * Le champ, tel que la page l'ouvre ou le relit : son écran, sa semaine, s'il cherche des séries, et pour
	 * « Nouvelle intervention » la rangée des saisons et ce qui y est choisi (`season`, une saison ou
	 * `PlanningSetting::TASK_QUERY_OUTSIDE`). Une valeur de la rangée qui n'est ni l'une ni l'autre laisse la
	 * fenêtre autour de la semaine.
	 *
	 * @return array
	 *   - `cultivations` : la structure a des séries, le champ en cherche ;
	 *   - `head` : la rangée des saisons ouvre la liste ;
	 *   - `outside` : « Hors série » y est pressé ;
	 *   - `season` : la saison pressée, ou NULL.
	 */
	public static function getField(\structure\Structure $eStructure, string $screen, string $week, ?string $season = NULL): array {

		$cultivations = $eStructure->conf(\structure\Feature::class)['hasCultivations'];
		$head = ($screen === self::TASK and $cultivations);

		return [
			'screen' => $screen,
			'week' => $week,
			'cultivations' => $cultivations,
			'head' => $head,
			'outside' => ($head and $season === PlanningSetting::TASK_QUERY_OUTSIDE),
			'season' => ($head and $season !== NULL and ctype_digit($season)) ? (int)$season : NULL,
		];

	}

	/**
	 * Ce que la liste montre pour ce qui est tapé, section par section, chacune à NULL quand le champ ne la
	 * montre pas. Ce que le champ a déjà choisi (`exclude`) n'y revient pas, et les sections que « Voir les N
	 * autres » a ouvertes (`more`) n'y sont pas coupées : les deux arrivent tels que le JS les poste.
	 *
	 * @return array Le champ (`getField()`), et :
	 *   - `suggested` : la liste à champ vide de « Nouvelle récolte », close par une ligne qui dit qu'elle n'est
	 *     pas tout ;
	 *   - `cCultivation` et `cultivationOthers` : les séries, et ce que leur coupe laisse de côté ;
	 *   - `cPlant` et `plantOthers` : les espèces, et ce que leur coupe laisse de côté.
	 */
	public static function get(\structure\Structure $eStructure, array $field, string $query, array $exclude = [], array $more = []): array {

		// Une année tapée ne sort du nom que là où la rangée choisit la saison.
		$name = $field['head'] ? self::readName($query) : $query;
		$excluded = self::readExcluded($exclude);
		$more = self::readMore($more);

		$suggested = ($field['screen'] !== self::TASK and $field['screen'] !== self::PLANT and $field['cultivations'] and $name === '');

		if($field['cultivations'] === FALSE or $field['outside']) {
			[$cCultivation, $cultivationOthers] = [NULL, 0];
		} else if($field['screen'] === self::TASK) {
			[$cCultivation, $cultivationOthers] = HarvestWeekLib::getForTaskQuery($eStructure, $field['week'], $name, $field['season'], $excluded['cultivation'], $more['cultivation']);
		} else if($suggested) {
			// La suggestion n'a pas de coupe à lever : elle ne laisse rien de côté.
			[$cCultivation, $cultivationOthers] = [HarvestWeekLib::getSuggested($eStructure, $field['week']), 0];
		} else {
			[$cCultivation, $cultivationOthers] = HarvestWeekLib::getForQuery($eStructure, $field['week'], $name, $more['cultivation']);
		}

		// Une récolte de la fiche d'une série n'écrit que sur une série, et la liste à champ vide de « Nouvelle
		// récolte » ne propose que celles de la semaine (écart h).
		if($field['screen'] === self::SERIES or $suggested) {
			[$cPlant, $plantOthers] = [NULL, 0];
		} else {
			[$cPlant, $plantOthers] = TaskCreateLib::getPlantsForQuery($eStructure, $name, $excluded['plant'], $more['plant']);
		}

		return $field + [
			'suggested' => $suggested,
			'cCultivation' => $cCultivation,
			'cultivationOthers' => $cultivationOthers,
			'cPlant' => $cPlant,
			'plantOthers' => $plantOthers,
		];

	}

	/**
	 * Le nom cherché dans ce qu'on a tapé dans « Espèce ou série ». La saison se choisit dans la rangée en tête de
	 * la liste (J-193) : une année de quatre chiffres tapée n'est pas un nom, et sort de la recherche.
	 */
	public static function readName(string $query): string {

		$name = preg_replace('/(?<=^|\s)[0-9]{4}(?=\s|$)/u', '', $query);

		return preg_replace('/\s+/u', ' ', trim($name));

	}

	/**
	 * Ce que « Espèce ou série » a déjà choisi (`exclude`, posté par `PlanningTaskAction.exclude()`), sous les deux
	 * formes de `TaskCreateLib::readChoice()`. Une valeur qui ne désigne rien n'écarte rien.
	 *
	 * @return array ['cultivation' => int[], 'plant' => int[]]
	 */
	public static function readExcluded(array $values): array {

		$excluded = ['cultivation' => [], 'plant' => []];

		foreach($values as $value) {

			$plant = TaskCreateLib::readPlant($value);

			if($plant !== NULL) {
				$excluded['plant'][] = $plant;
			} else if(is_string($value) and ctype_digit($value)) {
				$excluded['cultivation'][] = (int)$value;
			}

		}

		return $excluded;

	}

	/**
	 * Les sections de « Espèce ou série » dont « Voir les N autres » a levé la coupe (`more`, posté par
	 * `PlanningTaskQuery.more()`, retour 382). Une valeur qui ne nomme pas une section ne lève rien.
	 *
	 * @return array ['cultivation' => bool, 'plant' => bool]
	 */
	public static function readMore(array $values): array {

		return [
			'cultivation' => in_array('cultivation', $values, TRUE),
			'plant' => in_array('plant', $values, TRUE),
		];

	}

}
?>
