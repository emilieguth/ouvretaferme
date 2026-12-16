<?php
namespace plant;

/**
 * La reprise, dans la Saisie du prévisionnel financier d'une saison, des prix moyens auxquels la structure a vendu
 * ses espèces l'année d'avant (`Forecast::getPriceYear()`). Chaque prix est proposé, vide ou déjà saisi, sauf celui
 * qui vaut déjà le prix moyen au centime, et le prix posté remplace celui de la prévision.
 *
 * Le prix moyen est celui de l'onglet Réalisé (`ForecastSoldLib::getAveragePrices()`), dans l'unité de vente de la
 * prévision, sans conversion : une espèce prévue au kg et vendue à la botte ne reçoit rien.
 */
class ForecastPriceLib {

	// Le prix d'un canal de vente (`selling\Sale::PRIVATE`, `selling\Sale::PRO`) dans une prévision
	const PROPERTIES = [
		\selling\Sale::PRIVATE => 'privatePrice',
		\selling\Sale::PRO => 'proPrice',
	];

	/**
	 * Les prévisions de la saison qui peuvent recevoir un prix, celles au tableau, par identifiant : une ligne masquée
	 * n'en reçoit pas.
	 */
	public static function getCandidates(\structure\Structure $eStructure, int $season): \Collection {

		return Forecast::model()
			->select(Forecast::getSelection())
			->whereStructure($eStructure)
			->whereSeason($season)
			->whereHidden(FALSE)
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Celles de `getCandidates()` dont un canal a un prix moyen vendu autre que son prix, rangées par espèce comme la
	 * Saisie. Chacune porte `pricesSold`, `[Sale::PRIVATE|Sale::PRO => ?float]` : le prix proposé, au centime, ou NULL
	 * quand rien n'a été vendu dans son unité ou que le prix saisi vaut déjà le prix moyen ; `replacesPrice` dit qu'un
	 * prix proposé remplace un prix saisi, la Saisie ne cochant d'office que les autres lignes. Les ventes sont lues
	 * jusqu'au jour même : une année en cours donne le prix moyen de ce qu'elle a déjà vendu.
	 */
	public static function getSold(\structure\Structure $eStructure, int $season): \Collection {

		$cForecast = self::getCandidates($eStructure, $season);

		$year = Forecast::getPriceYear($season);
		$startDate = $year.'-01-01';
		$endDate = min($year.'-12-31', \Clock::date());

		if($cForecast->empty() or $startDate > $endDate) {
			return new \Collection();
		}

		return self::getProposed($cForecast, ForecastSoldLib::getAveragePrices(
			\selling\AnalyzeLib::getStructurePlantsByMonthBetween($eStructure, $startDate, $endDate),
			privateIncludingVat: $eStructure->hasVat()
		));

	}

	/**
	 * Le rapprochement de `getSold()`, sans les ventes : `$prices` est ce que rend
	 * `ForecastSoldLib::getAveragePrices()`. Un prix moyen qui n'arrondit pas à un centime au moins n'est pas proposé,
	 * ni celui qui vaut déjà le prix de la prévision.
	 */
	public static function getProposed(\Collection $cForecast, array $prices): \Collection {

		$cForecastSold = new \Collection();

		foreach($cForecast as $eForecast) {

			$pricesPlant = $prices[$eForecast['plant']['id']][\product\UnitLib::getFqnByHarvestUnit($eForecast['unit'])] ?? [];
			$pricesSold = [];
			$replacesPrice = FALSE;

			foreach(self::PROPERTIES as $type => $property) {

				$price = isset($pricesPlant[$type]) ? round($pricesPlant[$type], 2) : NULL;
				$current = ($eForecast[$property] === NULL) ? NULL : round((float)$eForecast[$property], 2);

				$pricesSold[$type] = ($price > 0 and $price !== $current) ? $price : NULL;

				if($pricesSold[$type] !== NULL and $current !== NULL) {
					$replacesPrice = TRUE;
				}

			}

			if(array_filter($pricesSold) !== []) {
				$eForecast['pricesSold'] = $pricesSold;
				$eForecast['replacesPrice'] = $replacesPrice;
				$cForecastSold[$eForecast['id']] = $eForecast;
			}

		}

		$collator = \L::getCollator();

		$cForecastSold->uasort(fn(Forecast $e1, Forecast $e2) => $collator->compare($e1['plant']['name'], $e2['plant']['name']) ?: strcmp($e1['unit'], $e2['unit']));

		return $cForecastSold;

	}

	/**
	 * Les prix qu'une prévision de `getCandidates()` reçoit du formulaire de reprise : ceux dont le champ est posté non
	 * vide (`privatePrice[<id>]`, `proPrice[<id>]`), que le prix soit vide ou déjà saisi, avec le prix que le panneau
	 * affichait (`getPricesShown()`). Un champ vidé laisse le prix tel qu'il est, et un champ posté sans le prix
	 * affiché n'est pas écrit. Les ventes ne sont pas relues : un prix posté pour un canal sans champ s'écrit comme
	 * dans le panneau de l'espèce, que le même droit ouvre.
	 */
	public static function getPropertiesPosted(Forecast $eForecast, array $input): array {

		$shown = self::getPricesShown($eForecast, $input);

		return array_values(array_filter(
			self::PROPERTIES,
			fn(string $property) => (
				array_key_exists($property, $shown) and
				is_string($input[$property][$eForecast['id']] ?? NULL) and
				trim($input[$property][$eForecast['id']]) !== ''
			)
		));

	}

	/**
	 * Le prix que le panneau de reprise affichait pour chaque canal d'une prévision quand il s'est ouvert, posté avec
	 * le champ (`privatePriceShown[<id>]`, `proPriceShown[<id>]`, vide pour un prix vide) : `[propriété => ?float]`,
	 * sans le canal dont la valeur postée n'est ni vide ni un montant. L'écriture ne remplace que ce prix, et celui
	 * qu'un autre geste a changé depuis l'ouverture reste le sien (`ForecastLib::updatePrices()`).
	 */
	public static function getPricesShown(Forecast $eForecast, array $input): array {

		$shown = [];

		foreach(self::PROPERTIES as $property) {

			$value = $input[$property.'Shown'][$eForecast['id']] ?? NULL;

			if($value === '') {
				$shown[$property] = NULL;
			} else if(is_string($value) and is_numeric($value)) {
				$shown[$property] = round((float)$value, 2);
			}

		}

		return $shown;

	}

}
?>
