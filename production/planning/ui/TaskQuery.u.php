<?php
namespace planning;

/**
 * La liste de « Espèce ou série » sur ses trois écrans, dessinée depuis ce que `TaskQueryLib::get()` a retenu
 * (M-HorsSerie-3), et ce que le champ en dit avant toute recherche : son libellé, son texte d'attente et la rangée
 * des saisons.
 */
class TaskQueryUi {

	/**
	 * Les résultats, dans l'ordre de la liste : la rangée des saisons, les séries, les espèces. Les sections de
	 * « Nouvelle intervention » sont toujours rendues, pour que la rangée garde sa place d'une frappe à l'autre :
	 * une section vide le dit sur sa propre ligne, une section coupée finit par « Voir les N autres », qui l'ouvre
	 * (retour 382). Les séries de « Nouvelle récolte » viennent sous les intertitres de leur rangement
	 * (`harvestSuggestion`), où celles de « Nouvelle intervention » n'en ont qu'un.
	 */
	public static function getResults(array $query): array {

		$results = [];

		if($query['head']) {
			$results[] = ['type' => 'head'];
		}

		if($query['cCultivation'] !== NULL) {
			$results = array_merge($results, self::getCultivations($query['screen'], $query['cCultivation'], $query['cultivationOthers'], $query['suggested']));
		}

		if($query['cPlant'] !== NULL) {
			$results = array_merge($results, self::getPlants($query['screen'], $query['cPlant'], $query['plantOthers'], $query['cultivations']));
		}

		if($query['suggested']) {
			$results[] = self::getNone(s("Tapez pour chercher parmi toutes les séries"));
		}

		return $results;

	}

	private static function getCultivations(string $screen, \Collection $cCultivation, int $cultivationOthers, bool $suggested): array {

		$results = [];

		if($screen === TaskQueryLib::TASK) {
			$results[] = self::getTitle(s("Dans les séries"));
		}

		// La liste à champ vide de « Nouvelle récolte » se clôt déjà sur une ligne qui invite à taper.
		if($cCultivation->empty() and $suggested === FALSE) {
			$results[] = self::getNone(s("Aucune série"));
		}

		$suggestion = NULL;

		foreach($cCultivation as $eCultivation) {

			if($screen !== TaskQueryLib::TASK and $eCultivation['harvestSuggestion'] !== $suggestion) {

				$suggestion = $eCultivation['harvestSuggestion'];

				$results[] = self::getTitle(match($suggestion) {
					'week' => s("En récolte cette semaine"),
					'near' => s("Récolte proche"),
					'other' => s("Autres séries"),
				});

			}

			$results[] = self::getCultivation($eCultivation);

		}

		if($cultivationOthers > 0) {
			$results[] = self::getMore('cultivation', $cultivationOthers);
		}

		return $results;

	}

	/**
	 * Les espèces, sous un titre quand des séries les précèdent ou peuvent les précéder : « Espèces » en saisie par
	 * espèce, qui répartit la récolte entre les séries de l'espèce (retour 86), « Hors série » ailleurs. Une structure
	 * sans série n'a qu'elles, et un titre n'y départagerait rien.
	 */
	private static function getPlants(string $screen, \Collection $cPlant, int $plantOthers, bool $titled): array {

		$results = [];

		if($titled) {
			$results[] = self::getTitle(($screen === TaskQueryLib::PLANT) ? s("Espèces") : s("Hors série"));
		}

		if($cPlant->empty()) {
			$results[] = self::getNone(s("Aucune espèce"));
		}

		foreach($cPlant as $ePlant) {
			$results[] = self::getPlant($ePlant);
		}

		if($plantOthers > 0) {
			$results[] = self::getMore('plant', $plantOthers);
		}

		return $results;

	}

	/**
	 * Une série, écrite de la même façon sur les trois écrans (M-HorsSerie-4) : la vignette, la série, puis
	 * l'assolement en retrait sous le nom, petit et atténué, comme une ligne des Récoltes (retour 93,
	 * `HarvestWeekUi::getPlaces()`), avec ce que `HarvestWeekLib::prepareNames()` a retenu pour la départager des
	 * autres. Le champ, lui, ne tient que du texte, la série et son assolement : le chevron entre la parcelle et ses
	 * planches y devient le caractère `›`, sans quoi « 492 n8 » s'y lirait d'un bloc.
	 */
	public static function getCultivation(\series\Cultivation $eCultivation): array {

		$name = new HarvestWeekUi()->getName($eCultivation, places: FALSE);
		$places = new TaskCardUi()->getPlaces($eCultivation['series']['use'], $eCultivation['series']['cccPlace']);

		$area = $eCultivation['series']->getAreaOrTarget();

		$item = \plant\PlantUi::getVignette($eCultivation['plant'], '2.5rem');
		// La surface de la série donne celle d'un traitement partiel (`SeriesTreatmentSurface`, task.js).
		$item .= '<div'.($area === NULL ? '' : ' data-series="'.$eCultivation['series']['id'].'" data-series-area="'.$area.'"').'>';
			$item .= '<div>'.$name.'</div>';
			if($places !== '') {
				$item .= '<div class="util-annotation">'.$places.'</div>';
			}
		$item .= '</div>';

		$text = $name.($places !== '' ? ' · '.str_replace(\Asset::icon('chevron-right'), '›', $places) : '');

		return [
			'value' => $eCultivation['id'],
			'itemHtml' => $item,
			'itemText' => preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($text)))
		];

	}

	/**
	 * Une espèce, pour une intervention hors série. Sa valeur porte sa nature (`plant:<id>`), le champ n'ayant
	 * qu'un nom pour les cultures et les espèces (`TaskCreateLib::readChoice()`).
	 */
	public static function getPlant(\plant\Plant $ePlant): array {

		$item = \plant\PlantUi::getVignette($ePlant, '2.5rem');
		$item .= '<div>'.encode($ePlant['name']).'</div>';

		return [
			'value' => 'plant:'.$ePlant['id'],
			'itemHtml' => $item,
			'itemText' => $ePlant['name']
		];

	}

	/**
	 * Le geste qui ouvre une section coupée, au libellé de « Voir les N autres » de la Semaine
	 * (`TaskWeekUi`). Un bouton et non un lien, sur une ligne qui ne se choisit pas : le socle donne à un lien
	 * d'une ligne toute sa largeur (form.css), et une ligne choisissable remplirait le champ. Il relance la
	 * recherche sans coupe pour sa section (`PlanningTaskQuery.more()`).
	 */
	private static function getMore(string $section, int $others): array {

		$text = p("Voir l'autre", "Voir les {value} autres", $others);

		return [
			'type' => 'disabled',
			'itemHtml' => '<button type="button" class="btn btn-sm btn-outline-primary" data-planning-task-more="'.$section.'">'.$text.'</button>',
			'itemText' => $text
		];

	}

	/**
	 * Même forme que le compte d'une section coupée de la Boîte à outils (`\work\ToolUi::getAutocompleteOthers()`) :
	 * une ligne grise qui ne se choisit pas.
	 */
	private static function getNone(string $text): array {

		return [
			'type' => 'disabled',
			'itemHtml' => '<div>'.$text.'</div>',
			'itemText' => $text
		];

	}

	private static function getTitle(string $title): array {

		return [
			'type' => 'title',
			'itemHtml' => '<div>'.$title.'</div>',
			'itemText' => $title
		];

	}

	/**
	 * La rangée qui ouvre la liste de « Nouvelle intervention » (J-193, 07/11) : les trois saisons autour de la
	 * semaine, celle de la semaine choisie, puis « Hors série » (M-HorsSerie), qui ne fait chercher que les espèces.
	 * Seul un champ qui la montre la demande (`TaskQueryLib::getField()`, `head`).
	 */
	public static function getHead(array $field): array {

		$season = week_year($field['week']);

		$values = [];

		foreach([$season - 1, $season, $season + 1] as $value) {
			$values[$value] = (string)$value;
		}

		$values[PlanningSetting::TASK_QUERY_OUTSIDE] = s("Hors série");

		return [
			'name' => 'season',
			'label' => s("Série"),
			'values' => $values,
			'selected' => $field['outside'] ? PlanningSetting::TASK_QUERY_OUTSIDE : $season,
		];

	}

	/**
	 * Le libellé du champ : la fiche d'une série du plan d'assolement n'écrit que sur une série, une structure sans
	 * série ne cherche que les espèces.
	 */
	public static function getLabel(array $field): string {

		if($field['screen'] === TaskQueryLib::SERIES) {
			return s("Série");
		} else if($field['cultivations']) {
			return s("Espèce ou série");
		} else {
			return s("Espèce");
		}

	}

	public static function getPlaceholder(array $field): string {

		if($field['screen'] === TaskQueryLib::SERIES) {
			return s("Tapez un nom de série");
		} else if($field['cultivations']) {
			return s("Tapez un nom de série ou d'espèce");
		} else {
			return s("Tapez un nom d'espèce");
		}

	}

}
?>
