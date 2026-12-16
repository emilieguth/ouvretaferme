<?php
namespace plant;

/**
 * La reprise, dans la Saisie du prévisionnel financier d'une saison, du plan de paniers de la Boîte à outils
 * (`toolbox\CompositionPlan`) quand il compose les paniers de cette même saison : le volume de chaque espèce est ce
 * que contiennent ses paniers sur l'année, sans marge ni perte (`toolbox\CompositionLib::getQuantities()`), et son
 * prix aux particuliers le prix moyen de ses lignes, pondéré par leurs quantités. Chaque valeur proposée remplace celle
 * de la prévision, et une espèce absente du prévisionnel y entre.
 */
class ForecastCompositionLib {

	// Les valeurs qu'une prévision reçoit du plan, dans l'ordre de leurs colonnes
	const PROPERTIES = ['quantity', 'privatePrice'];

	/**
	 * Le plan de paniers de la structure quand il compose la saison `$season`, vide sinon : un plan d'une autre saison
	 * ne dit rien de celle-ci.
	 */
	public static function getPlan(\structure\Structure $eStructure, int $season): \toolbox\CompositionPlan {

		$eCompositionPlan = \toolbox\CompositionPlanLib::getByStructure($eStructure);

		if($eCompositionPlan->empty() or $eCompositionPlan['season'] !== $season) {
			return new \toolbox\CompositionPlan();
		}

		return $eCompositionPlan;

	}

	/**
	 * Ce que le plan `$eCompositionPlan` sert sur l'année, par espèce de la structure et par unité de vente du
	 * prévisionnel : `[clé => ['ePlant' => Plant, 'ePlantReference' => reference\Plant, 'unit' => string, 'quantity' => int,
	 * 'privatePrice' => ?float]]`. La clé est celle des champs du dialogue (`getKey()`).
	 *
	 * Une unité de panier entre dans l'unité du prévisionnel que lui donne `product\UnitLib::getHarvestUnitByFqn()`, et
	 * une autre n'est pas proposée. Les variantes d'une espèce (`CompositionSpecies.name`) s'additionnent sur elle. Le
	 * volume s'arrondit à l'entier, comme la colonne qui le reçoit. Le prix est la moyenne des prix figés des lignes (`CompositionLine.unitPrice`), pondérée par ce qu'elles
	 * servent, sans les lignes qui n'en ont pas, au centime ; NULL quand aucune ligne n'en a.
	 *
	 * Une espèce du référentiel se lit sur sa copie chez la structure, la plus ancienne quand elle en a plusieurs
	 * (`toolbox\CompositionLib::getPlantsStructure()`). Sans copie, `ePlant` est vide et `ePlantReference` dit l'espèce
	 * que l'écriture recopiera (`PlantLib::duplicateReference()`).
	 */
	public static function getServed(\structure\Structure $eStructure, \toolbox\CompositionPlan $eCompositionPlan): array {

		$cCompositionSpecies = \toolbox\CompositionSpeciesLib::getByPlan($eCompositionPlan);

		$cCompositionFormula = \toolbox\CompositionFormulaLib::getByPlan($eCompositionPlan);

		foreach($cCompositionFormula as $eCompositionFormula) {
			$eCompositionFormula['cCompositionWeek'] = \toolbox\CompositionWeekLib::getByFormulaWithLines($eCompositionFormula, $cCompositionSpecies);
		}

		$eCompositionPlan['cCompositionFormula'] = $cCompositionFormula;

		// Le prix de chaque rang de `getQuantities()`, par espèce du plan et unité de panier : la somme des valeurs des
		// lignes qui ont un prix, et celle des quantités qui le portent
		$prices = [];

		foreach($cCompositionFormula as $eCompositionFormula) {

			foreach($eCompositionFormula['cCompositionWeek'] as $eCompositionWeek) {

				foreach($eCompositionWeek['cCompositionLine'] as $eCompositionLine) {

					if($eCompositionLine['unitPrice'] === NULL) {
						continue;
					}

					$key = $eCompositionLine['species']['id'].'-'.$eCompositionLine['unit']['id'];
					$quantity = $eCompositionLine['quantity'] * $eCompositionFormula['baskets'];

					$prices[$key] ??= ['value' => 0.0, 'quantity' => 0.0];
					$prices[$key]['value'] += $quantity * $eCompositionLine['unitPrice'];
					$prices[$key]['quantity'] += $quantity;

				}

			}

		}

		$rows = [];

		foreach(\toolbox\CompositionLib::getQuantities($eCompositionPlan, new \Collection())['groups'] as $group) {

			foreach($group['rows'] as $row) {

				$unit = \product\UnitLib::getHarvestUnitByFqn($row['unit']['fqn']);

				if($unit !== NULL) {
					$rows[] = ['unit' => $unit, 'price' => $prices[$row['species']['id'].'-'.$row['unit']['id']] ?? ['value' => 0.0, 'quantity' => 0.0]] + $row;
				}

			}

		}

		$plants = self::getPlants($eStructure, $cCompositionSpecies);

		$served = [];

		foreach($rows as $row) {

			$ePlant = $plants[$row['species']['id']];
			$ePlantReference = $ePlant->empty() ? $row['species']['plantReference'] : new \reference\Plant();

			$key = self::getKey($ePlant, $ePlantReference, $row['unit']);

			$served[$key] ??= ['ePlant' => $ePlant, 'ePlantReference' => $ePlantReference, 'unit' => $row['unit'], 'total' => 0.0, 'value' => 0.0, 'priced' => 0.0];
			$served[$key]['total'] += $row['total'];
			$served[$key]['value'] += $row['price']['value'];
			$served[$key]['priced'] += $row['price']['quantity'];

		}

		foreach($served as $key => $row) {

			$served[$key] = [
				'ePlant' => $row['ePlant'],
				'ePlantReference' => $row['ePlantReference'],
				'unit' => $row['unit'],
				'quantity' => (int)round($row['total']),
				'privatePrice' => ($row['priced'] > 0) ? round($row['value'] / $row['priced'], 2) : NULL,
			];

		}

		return $served;

	}

	/**
	 * L'espèce de la structure que sert chaque espèce du plan, par id d'espèce du plan, vide pour une espèce du
	 * référentiel que la structure n'a pas recopiée. Une espèce propre à la structure se lit sur elle-même.
	 */
	private static function getPlants(\structure\Structure $eStructure, \Collection $cCompositionSpecies): array {

		$cPlant = \toolbox\CompositionLib::getPlantsStructure($eStructure, array_values(array_unique(\toolbox\CompositionSpeciesLib::getPlantIds($cCompositionSpecies))));

		// Le nom et la vignette des espèces, que la Saisie affiche
		$cPlantNamed = $cPlant->empty() ? new \Collection() : Plant::model()
			->select(['id', 'name', 'fqn', 'vignette', 'reference'])
			->whereStructure($eStructure)
			->whereId('IN', $cPlant->getIds())
			->getCollection(NULL, NULL, 'id');

		$plants = [];

		foreach($cCompositionSpecies as $eCompositionSpecies) {

			// Une espèce du référentiel et une espèce de la structure peuvent porter le même numéro : chacune se cherche
			// dans la colonne qui la désigne
			$cPlantFound = $cPlant->find(fn(Plant $ePlant) => $eCompositionSpecies['plantReference']->notEmpty() ?
				$ePlant['reference']->is($eCompositionSpecies['plantReference']) :
				$ePlant->is($eCompositionSpecies['plant'])
			);

			$plants[$eCompositionSpecies['id']] = $cPlantFound->empty() ? new Plant() : $cPlantNamed[$cPlantFound->first()['id']];

		}

		return $plants;

	}

	/**
	 * La clé d'une ligne du dialogue, dans le nom de ses champs : l'espèce de la structure, ou l'espèce du référentiel
	 * qu'elle n'a pas encore recopiée, puis l'unité de vente.
	 */
	public static function getKey(Plant $ePlant, \reference\Plant $ePlantReference, string $unit): string {

		return ($ePlant->notEmpty() ? $ePlant['id'] : 'reference'.$ePlantReference['id']).'-'.$unit;

	}

	/**
	 * Les lignes que le dialogue propose, par clé, dans l'ordre alphabétique des espèces comme la Saisie : une
	 * prévision de la saison dont le plan change le volume ou le prix, ou une ligne à créer, chacune portant
	 * `composition`, `[propriété => valeur proposée]` sans les valeurs que la prévision porte déjà, `replacesValue`,
	 * qui dit qu'une valeur proposée remplace une valeur saisie, et `ePlantReference` (`getServed()`). Une ligne à
	 * créer n'a pas d'id, et son espèce est vide tant qu'elle n'est pas recopiée du référentiel.
	 *
	 * Une ligne retirée (`hidden`) n'est pas proposée : l'ajout la remettrait au prévisionnel (`ForecastLib::create()`).
	 * Une espèce que le plan ne sert dans aucun panier non plus, ni un volume qui arrondit à zéro.
	 */
	public static function getProposed(\structure\Structure $eStructure, int $season, array $served): \Collection {

		$ccForecast = ForecastLib::getReadOnlyByStructure($eStructure, $season, withHidden: TRUE);

		$cForecastProposed = new \Collection();

		foreach($served as $key => $row) {

			// Une espèce que les paniers ne servent qu'à l'état de trace n'a pas d'objectif de vente à reprendre
			if($row['quantity'] === 0) {
				continue;
			}

			$ePlant = $row['ePlant'];

			if($ePlant->notEmpty() and $ccForecast->offsetExists($ePlant['id']) and $ccForecast[$ePlant['id']]->offsetExists($row['unit'])) {
				$eForecast = $ccForecast[$ePlant['id']][$row['unit']];
			} else {
				$eForecast = new Forecast([
					'id' => NULL,
					'structure' => $eStructure,
					'season' => $season,
					'plant' => $ePlant,
					'unit' => $row['unit'],
					'quantity' => NULL,
					'privatePrice' => NULL,
					'privatePart' => 100,
					'proPrice' => NULL,
					'hidden' => FALSE,
				]);
			}

			if($eForecast['hidden']) {
				continue;
			}

			$composition = [];
			$replacesValue = FALSE;

			foreach(self::PROPERTIES as $property) {

				$value = $row[$property];
				$current = ($eForecast[$property] === NULL) ? NULL : (($property === 'quantity') ? (int)$eForecast[$property] : round((float)$eForecast[$property], 2));

				if($value !== NULL and $value !== $current) {

					$composition[$property] = $value;

					if($current !== NULL) {
						$replacesValue = TRUE;
					}

				}

			}

			if($composition !== []) {
				$eForecast['structure'] = $eStructure;
				$eForecast['ePlantReference'] = $row['ePlantReference'];
				$eForecast['composition'] = $composition;
				$eForecast['replacesValue'] = $replacesValue;
				$cForecastProposed[$key] = $eForecast;
			}

		}

		$collator = \L::getCollator();
		$name = fn(Forecast $eForecast) => $eForecast['plant']->notEmpty() ? $eForecast['plant']['name'] : $eForecast['ePlantReference']['name'];

		$cForecastProposed->uasort(fn(Forecast $e1, Forecast $e2) => $collator->compare($name($e1), $name($e2)) ?: strcmp($e1['unit'], $e2['unit']));

		return $cForecastProposed;

	}

	/**
	 * Les valeurs qu'une ligne du dialogue reçoit du formulaire : celles dont le champ est posté non vide
	 * (`quantity[<clé>]`, `privatePrice[<clé>]`), avec la valeur que le dialogue affichait (`getValuesShown()`). Un champ
	 * vidé laisse la valeur telle qu'elle est, et un champ posté sans la valeur affichée n'est pas écrit.
	 */
	public static function getPropertiesPosted(string $key, array $input): array {

		$shown = self::getValuesShown($key, $input);

		return array_values(array_filter(
			self::PROPERTIES,
			fn(string $property) => (
				array_key_exists($property, $shown) and
				is_string($input[$property][$key] ?? NULL) and
				trim($input[$property][$key]) !== ''
			)
		));

	}

	/**
	 * La valeur que le dialogue affichait pour chaque champ d'une ligne quand il s'est ouvert, postée avec le champ
	 * (`quantityShown[<clé>]`, `privatePriceShown[<clé>]`, vide pour une valeur vide ou une ligne à créer) :
	 * `[propriété => int|float|null]`, sans le champ dont la valeur postée n'est ni vide ni un nombre. L'écriture ne
	 * remplace que cette valeur, et celle qu'un autre geste a changée depuis l'ouverture reste la sienne
	 * (`ForecastLib::updateFromComposition()`).
	 */
	public static function getValuesShown(string $key, array $input): array {

		$shown = [];

		foreach(self::PROPERTIES as $property) {

			$value = $input[$property.'Shown'][$key] ?? NULL;

			if($value === '') {
				$shown[$property] = NULL;
			} else if(is_string($value) and is_numeric($value)) {
				$shown[$property] = ($property === 'quantity') ? (int)$value : round((float)$value, 2);
			}

		}

		return $shown;

	}

}
?>
