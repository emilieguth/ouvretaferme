<?php
namespace quotation;

/**
 * Les prix d'un réseau, département par département.
 *
 * Le repère est le prix du réseau et non la France : un département du réseau
 * se lit face à son réseau, qui est le périmètre de ses fermes. Aucune des règles
 * de RegionLib::getComparison() n'est reprise, et chacune pour sa raison :
 *
 * — l'intersection au national retirerait exactement les cotations que le réseau
 *   ajoute, qui ne sortent jamais au national ;
 * — REGIONS_MINIMUM n'est atteint par aucun département : une case n'existe que
 *   si le seuil du réseau l'a publiée, et un second seuil ferait doublon ;
 * — getRegions() ne contient aucun département ;
 * — le socle commun vaut zéro sur huit départements. Le tableau prend donc la
 *   règle symétrique : les lignes sont les cotations qu'au moins un département
 *   publie, les colonnes les départements qui publient au moins une ligne.
 */
class CommunityDepartmentLib {

	/**
	 * Les départements face au réseau, sur les prix figés d'une collecte terminée (`grid`).
	 *
	 * `departments` porte les départements où la collecte publie au moins un prix, sur le circuit
	 * et le mode choisis, rangés par code. Un département sans aucun prix publié n'a pas de ligne
	 * dans le gel, il n'a donc pas d'entrée dans `departments`. Les `columns` sont ceux qui
	 * publient au moins une ligne du tableau sous la filière choisie.
	 *
	 * Les exclusions du réseau sont déjà dans les prix de la collecte, appliquées à leur calcul.
	 *
	 * ⚠️ Un code de département numérique devient une clé entière (`'26'` → `26`),
	 * quand `'01'` et `'2A'` restent des chaînes. Chaque entrée porte donc aussi son
	 * `code` en valeur, et toute comparaison se fait sur lui.
	 */
	public static function getComparison(Collect $eCollect, array $filters, \Collection $cSector): array {

		$communityId = $eCollect['community']['id'];

		$community = [
			'prices' => RegionLib::getCollectPrices($eCollect, (string)$communityId, $filters['organic'], $filters['type']),
			'ranges' => RegionLib::getCollectRanges($eCollect, (string)$communityId, $filters['organic'], $filters['type']),
		];

		$departments = [];
		$cQuotationAll = new \Collection();

		foreach($eCollect['grid'] as $area => $cQuotationByOrganic) {

			// Les régions du gel ne sont pas des départements, et le motif de `splitCommunityArea()`
			// les prendrait.
			if(QuotationSetting::splitCommunityRegionArea((string)$area) !== NULL) {
				continue;
			}

			$split = QuotationSetting::splitCommunityArea((string)$area);

			if($split === NULL) {
				continue;
			}

			$code = $split[1];
			$prices = [];

			foreach(RegionLib::getCollectPrices($eCollect, (string)$area, $filters['organic'], $filters['type']) as $quotationId => $price) {

				// Une case sans prix du réseau n'aurait pas de repère. Le cas ne se produit
				// pas tant que le réseau porte au moins les fermes de chacun de ses
				// départements, mais un écrêtage aux bornes peut l'y conduire.
				if(array_key_exists($quotationId, $community['prices']) === FALSE) {
					continue;
				}

				$eQuotation = $cQuotationByOrganic[$filters['organic']][$quotationId];

				if($cSector->offsetExists($eQuotation['sector']['id']) === FALSE) {
					continue;
				}

				$prices[$quotationId] = $price;
				$cQuotationAll[$quotationId] = $eQuotation;

			}

			if($prices === []) {
				continue;
			}

			$departments[$code] = [
				'code' => $code,
				'prices' => $prices,
				'ranges' => RegionLib::getCollectRanges($eCollect, (string)$area, $filters['organic'], $filters['type']),
				'gap' => NULL,
			];

		}

		uksort($departments, fn($first, $second) => strcmp((string)$first, (string)$second));

		$cQuotationAll->sort(fn(Quotation $first, Quotation $second) => RegionLib::compareNames($first, $second));

		// Compté avant la filière courante : le menu annonce ce que chaque filière
		// donnerait, et choisir l'une ne doit pas faire disparaître les autres.
		$sectors = [];

		foreach($cQuotationAll as $eQuotation) {
			$sectors[$eQuotation['sector']['id']] = ($sectors[$eQuotation['sector']['id']] ?? 0) + 1;
		}

		// find() et non filter() : filter() mute la collection en place.
		$cQuotation = ($filters['sector'] === NULL) ?
			$cQuotationAll :
			$cQuotationAll->find(fn(Quotation $eQuotation) => $eQuotation['sector']['id'] === $filters['sector']);

		$columns = [];

		foreach($departments as $key => $department) {

			$prices = array_intersect_key($department['prices'], $cQuotation->getArrayCopy());

			$departments[$key]['prices'] = $prices;
			$departments[$key]['ranges'] = array_intersect_key($department['ranges'], $prices);
			$departments[$key]['gap'] = self::getGap($prices, $community['prices']);

			if($prices !== []) {
				$columns[] = $department['code'];
			}

		}

		return [
			'departments' => $departments,
			'columns' => $columns,
			'cQuotation' => $cQuotation,
			'sectors' => $sectors,
			'community' => $community,
			'organics' => RegionLib::getCommunityOrganics($eCollect, $filters['type']),
		];

	}

	/**
	 * Si les prix de la collecte portent ses départements. Une collecte que la nuit n'a pas encore
	 * figée n'a encore rien perdu. Une collecte figée ne les
	 * porte que si son gel les a écrits (`pricesByZone`) : celle d'un gel plus ancien ne garde que le
	 * réseau tous modes confondus, et le détail qui les reconstituerait est purgé
	 * (`ReferenceLib::DAILY_RETENTION`).
	 *
	 * La forme de la grille ne suffit pas à le dire : un gel récent où aucun département ni aucun mode
	 * n'atteint le seuil du réseau rend exactement la même grille qu'un gel ancien.
	 */
	public static function hasDetail(Collect $eCollect): bool {

		return (
			$eCollect['answered'] === NULL or
			$eCollect['pricesByZone']
		);

	}

	/**
	 * L'écart médian d'un département au prix du réseau.
	 *
	 * NULL sous MAP_COMPARISON_PRICES prix : la médiane de deux ou trois écarts
	 * peindrait la carte plus fort que celle de trente, alors qu'elle en sait moins.
	 * Mesuré sur le 6388 : la Savoie et son unique prix sortaient à 75 % de teinte,
	 * l'Isère et ses 28 prix à 10 %.
	 */
	private static function getGap(array $prices, array $references): ?float {

		if(count($prices) < QuotationSetting::MAP_COMPARISON_PRICES) {
			return NULL;
		}

		$gaps = [];

		foreach($prices as $quotationId => $price) {
			$gaps[] = ($price - $references[$quotationId]) / $references[$quotationId];
		}

		return RegionLib::median($gaps);

	}

}
?>
