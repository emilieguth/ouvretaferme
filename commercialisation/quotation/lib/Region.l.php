<?php
namespace quotation;

/**
 * La comparaison des relevés de prix entre régions.
 *
 * Trois vues d'un même jeu : le classement des régions, la matrice cotation par
 * région, et le duel entre deux zones. Elles partagent le même tableau de prix,
 * qui n'est donc lu et croisé qu'une fois.
 *
 * La référence est toujours la France : une région ne se compare pas à sa voisine
 * mais au national, sans quoi il faudrait choisir laquelle des deux fait autorité.
 */
class RegionLib {

	/**
	 * Le jeu complet, croisé une fois pour les trois vues.
	 *
	 * Deux décisions de l'utilisateur commandent tout ce qui suit :
	 *
	 * — **seules les régions d'au moins REGIONS_MINIMUM répondants sont comparées.** Les
	 *   autres restent affichées avec leur effectif et ce qui leur manque : les
	 *   masquer laisserait croire qu'elles n'existent pas, leur donner un écart le
	 *   ferait passer pour une mesure.
	 * — **la comparaison ne porte que sur les cotations que toutes ces régions
	 *   publient.** Sans ce socle, chaque région se comparerait sur un panier
	 *   différent et le classement rangerait des régions qui ne parlent pas des mêmes
	 *   produits.
	 *
	 * Lu depuis une collecte, le jeu porte en plus le réseau dans un panier à part, sous
	 * `community`, NULL sinon. Voir getCommunity() : le réseau se lit sur le socle sans jamais
	 * le définir. La collecte change aussi le prix lu en France et dans les régions : le
	 * déclaré (`productPrice`) et non le prix mêlé (`price`), parce que ses prix figés ne
	 * portent que du déclaré, et que l'écart mesurerait sinon en partie la différence de
	 * méthode. Le socle se borne alors aux filières de son périmètre.
	 */
	public static function getComparison(
		string $date,
		string $type,
		string $organic = Reference::ALL,
		?int $sector = NULL,
		Collect $eCollect = new Collect(),
		?string $region = NULL
	): array {

		$cReference = ReferenceLib::getByLevel($date, Reference::REGION, $type, $organic);

		$property = $eCollect->empty() ? 'price' : 'productPrice';
		$sectorsCollect = $eCollect->empty() ? [] : $eCollect['cSector']->getIds();

		$prices = [];
		$country = [];
		// La confiance suit le prix : le tableau la rend en marque à côté du montant,
		// comme « Les prix du moment ». Elle est déjà dans la sélection de getByLevel().
		$confidences = [];
		$cQuotationAll = new \Collection();

		foreach($cReference as $eReference) {

			$quotationId = $eReference['quotation']['id'];

			// Une cotation publiée sur ses ventes observées seules n'a pas de prix déclaré.
			if(
				$eReference[$property] === NULL or
				($sectorsCollect !== [] and in_array($eReference['quotation']['sector']['id'], $sectorsCollect, TRUE) === FALSE)
			) {
				continue;
			}

			if($eReference['level'] === Reference::COUNTRY) {

				$country[$quotationId] = (float)$eReference[$property];
				$confidences[QuotationSetting::COUNTRY_SPLIT][$quotationId] = (int)$eReference['confidence'];
				$cQuotationAll[$quotationId] = $eReference['quotation'];

				continue;

			}

			$prices[$eReference['area']][$quotationId] = (float)$eReference[$property];
			$confidences[$eReference['area']][$quotationId] = (int)$eReference['confidence'];

		}

		// Une cotation publiée en région mais pas au national n'a pas de référence à
		// laquelle se comparer. Le cas existe : le seuil local est à 10 quand le
		// national est à 20.
		foreach($prices as $area => $areaPrices) {
			$prices[$area] = array_intersect_key($areaPrices, $country);
		}

		$respondents = self::getRespondents($date, $type, $organic);
		$served = QuotationSetting::getRegions();

		// Les zones fermées à la lecture ne reparaissent pas ici : getRegions() les
		// retire partout ailleurs.
		$compared = array_keys(array_filter(
			$respondents,
			fn(int $count, string $area) => $count >= QuotationSetting::REGIONS_MINIMUM and array_key_exists($area, $served),
			ARRAY_FILTER_USE_BOTH
		));

		// Le socle : ce que toutes les régions comparées publient, et le national
		// aussi. Il se construit par intersections successives, en partant du
		// national qui est la référence de chaque écart.
		$shared = $country;

		foreach($compared as $area) {
			$shared = array_intersect_key($shared, $prices[$area]);
		}

		$cQuotation = new \Collection();

		foreach($cQuotationAll as $eQuotation) {

			if(array_key_exists($eQuotation['id'], $shared)) {
				$cQuotation[$eQuotation['id']] = $eQuotation;
			}

		}

		$cQuotation->sort(fn(Quotation $first, Quotation $second) => self::compareNames($first, $second));

		$total = $cQuotation->count();

		// Ce que chaque filière pèse dans le socle, compté avant de le réduire : c'est
		// ce que la liste de recherche annonce à côté de chaque filière.
		$sectors = [];

		foreach($cQuotation as $eQuotation) {
			$sectors[$eQuotation['sector']['id']] = ($sectors[$eQuotation['sector']['id']] ?? 0) + 1;
		}

		// ⚠️ find() et non filter() : filter() mute la collection en place, et le socle
		// entier sert ensuite à compter ce que la filière retranche.
		if($sector !== NULL) {

			$cQuotation = $cQuotation->find(fn(Quotation $eQuotation) => $eQuotation['sector']['id'] === $sector);

			// Le socle est réduit avec elle, et pas seulement la liste affichée : sans
			// cela le classement rangerait les régions sur les 49 cotations pendant que
			// la matrice n'en montre que 3, et le même écran donnerait deux réponses.
			$kept = [];

			foreach($cQuotation as $eQuotation) {
				$kept[$eQuotation['id']] = TRUE;
			}

			$shared = array_intersect_key($shared, $kept);

		}

		$areas = [];
		$others = [];

		foreach($served as $area => $name) {

			$count = $respondents[$area] ?? 0;

			if(in_array($area, $compared, TRUE) === FALSE) {

				$others[$area] = [
					'area' => $area,
					'name' => $name,
					'short' => QuotationSetting::getAreaShortName($area),
					'respondents' => $count,
					'missing' => QuotationSetting::REGIONS_MINIMUM - $count,
				];

				continue;

			}

			$gaps = [];

			foreach($shared as $quotationId => $reference) {

				if($reference > 0) {
					$gaps[] = ($prices[$area][$quotationId] - $reference) / $reference;
				}

			}

			$areas[$area] = [
				'area' => $area,
				'name' => $name,
				'short' => QuotationSetting::getAreaShortName($area),
				'quotations' => count($gaps),
				'respondents' => $count,
				'gap' => ($gaps === []) ? 0.0 : self::median($gaps),
				'above' => count(array_filter($gaps, fn(float $gap) => $gap > 0)),
				'below' => count(array_filter($gaps, fn(float $gap) => $gap < 0)),
			];

		}

		// Du plus cher au moins cher : l'ordre que la direction A demande, et celui
		// dans lequel la question se pose.
		uasort($areas, fn(array $first, array $second) => $second['gap'] <=> $first['gap']);

		// Les régions sous le seuil se rangent par effectif décroissant : c'est celle
		// qui est le plus près d'entrer qui intéresse.
		uasort($others, fn(array $first, array $second) => $second['respondents'] <=> $first['respondents']);

		$comparison = [
			'areas' => $areas,
			'others' => $others,
			'cQuotation' => $cQuotation,
			'sectors' => $sectors,
			'prices' => $prices,
			'country' => $country,
			'confidences' => $confidences,
			'organics' => [Reference::ALL, Reference::YES, Reference::NO],
			'community' => NULL,
			'communityArea' => NULL,
		];

		if($eCollect->notEmpty()) {
			$comparison['community'] = self::getCommunity($eCollect, $region, $type, $organic, $country, $shared, $areas);
			$comparison['communityArea'] = $comparison['community']['area'];
			$comparison['organics'] = self::getCommunityOrganics($eCollect, $type);
		}

		return $comparison;

	}

	/**
	 * Le réseau, dans un panier à part, sur les prix figés d'une collecte terminée (`grid`, préparé
	 * par la page).
	 *
	 * ⚠️ **Rien du réseau n'entre dans `prices`, `confidences`, `areas`, `$compared`
	 * ni `$shared`.** Le socle s'intersecte sur les zones comparées : y ajouter le
	 * réseau le rétrécirait pour tous les lecteurs de l'écran des régions, ceux des
	 * fermes compris, sans que rien ne le dise. Le réseau se lit donc **sur** le socle,
	 * avec un trou là où il ne publie pas la cotation, et son écart porte sur les
	 * seules cotations du socle qu'il publie.
	 *
	 * ⚠️ `area` est l'id **en valeur**, jamais en clé : posé en clé de tableau, un id
	 * numérique devient un entier, et une comparaison stricte avec un code de zone
	 * reçu en chaîne le rate (le menu du duel le proposait face à lui-même).
	 *
	 * Ses prix suivent la règle nationale (une cotation sans prix France n'a rien à
	 * quoi se comparer, donc une cotation propre au réseau n'y figure pas). Les exclusions
	 * du réseau sont déjà dans les prix de la collecte, appliquées à leur calcul.
	 *
	 * L'effectif est celui de la tête de la collecte (`respondents`, préparé par la page) : les
	 * prix figés comptent leurs fermes cotation par cotation, jamais pour le réseau entier.
	 *
	 * `region` est la région que le réseau a choisie (`Community.quotationRegion`),
	 * si elle est comparée à cet arrêté, sinon la France : c'est la zone sur laquelle
	 * s'ouvre son duel. Sa présence ne se vérifie que parmi les comparées : le réglage
	 * a déjà été validé à l'écriture, seule sa place dans l'arrêté du jour change.
	 */
	private static function getCommunity(Collect $eCollect, ?string $region, string $type, string $organic, array $country, array $shared, array $areas): array {

		$prices = [];

		foreach(self::getCollectPrices($eCollect, (string)$eCollect['community']['id'], $organic, $type) as $quotationId => $price) {

			if(array_key_exists($quotationId, $country)) {
				$prices[$quotationId] = $price;
			}

		}

		$gaps = [];

		foreach($shared as $quotationId => $reference) {

			if($reference > 0 and array_key_exists($quotationId, $prices)) {
				$gaps[] = ($prices[$quotationId] - $reference) / $reference;
			}

		}

		return [
			'area' => (string)$eCollect['community']['id'],
			'name' => $eCollect['community']['name'],
			'region' => ($region !== NULL and array_key_exists($region, $areas)) ? $region : QuotationSetting::COUNTRY_SPLIT,
			'respondents' => $eCollect['respondents'],
			'prices' => $prices,
			'confidences' => [],
			'quotations' => count($gaps),
			'gap' => ($gaps === []) ? NULL : self::median($gaps),
			'above' => count(array_filter($gaps, fn(float $gap) => $gap > 0)),
			'below' => count(array_filter($gaps, fn(float $gap) => $gap < 0)),
		];

	}

	/**
	 * Les prix d'une zone de la collecte sur un mode et un circuit, par cotation.
	 */
	public static function getCollectPrices(Collect $eCollect, string $area, string $organic, string $type): array {

		$property = match($type) {
			Reference::PRIVATE => 'resultPrivate',
			Reference::PRO => 'resultPro',
		};

		$prices = [];

		foreach($eCollect['grid'][$area][$organic] ?? [] as $eQuotation) {

			if($eQuotation[$property] !== NULL) {
				$prices[$eQuotation['id']] = $eQuotation[$property]['price'];
			}

		}

		return $prices;

	}

	/**
	 * La fourchette de chaque prix de la collecte sur une zone, `[quotation => [min, max]]`.
	 *
	 * Seules les cotations aux deux bornes posées et différentes au centime y entrent, par la règle
	 * des relevés et de l'écran (`CollectUi::hasPriceRange()`) : c'est ici que se décide si elle
	 * s'affiche, l'écran ne faisant que la trouver ou non.
	 */
	public static function getCollectRanges(Collect $eCollect, string $area, string $organic, string $type): array {

		$property = match($type) {
			Reference::PRIVATE => 'resultPrivate',
			Reference::PRO => 'resultPro',
		};

		$ranges = [];

		foreach($eCollect['grid'][$area][$organic] ?? [] as $eQuotation) {

			$result = $eQuotation[$property];

			if($result === NULL or CollectUi::hasPriceRange($result) === FALSE) {
				continue;
			}

			$ranges[$eQuotation['id']] = [$result['min'], $result['max']];

		}

		return $ranges;

	}

	/**
	 * Les modes de production où la collecte publie au moins un prix du réseau, sur un circuit.
	 *
	 * Le menu n'en propose pas d'autre : un mode sans prix mènerait à un écran vide.
	 */
	public static function getCommunityOrganics(Collect $eCollect, string $type): array {

		$area = (string)$eCollect['community']['id'];

		return array_values(array_filter(
			[Reference::ALL, Reference::YES, Reference::NO],
			fn(string $organic) => self::getCollectPrices($eCollect, $area, $organic, $type) !== []
		));

	}

	/**
	 * L'ordre alphabétique, insensible aux accents.
	 *
	 * `sort()` rangerait « Épinard » après « Тomate » : la comparaison binaire place
	 * les caractères accentués au-delà de z.
	 */
	public static function compareNames(Quotation $first, Quotation $second): int {

		return \Collator::create('fr_FR')?->compare($first['name'], $second['name'])
			?? strcmp($first['name'], $second['name']);

	}

	/**
	 * Le duel de deux zones, sur le socle commun et lui seul.
	 *
	 * Le même panier que le classement et la matrice : comparer deux régions sur ce
	 * qu'elles seules partagent donnerait une troisième liste de produits et un
	 * troisième écart médian, sans que rien à l'écran ne dise pourquoi ils diffèrent.
	 *
	 * Rangé par nom et non par écart : c'est une liste qu'on parcourt pour y chercher
	 * un produit, pas un palmarès.
	 */
	public static function getDuel(array $comparison, string $first, string $second): array {

		$firstPrices = self::getPrices($comparison, $first);
		$secondPrices = self::getPrices($comparison, $second);

		$lines = [];
		$gaps = [];

		foreach($comparison['cQuotation'] as $eQuotation) {

			$quotationId = $eQuotation['id'];

			if(
				array_key_exists($quotationId, $firstPrices) === FALSE or
				array_key_exists($quotationId, $secondPrices) === FALSE or
				$secondPrices[$quotationId] <= 0
			) {
				continue;
			}

			$gap = ($firstPrices[$quotationId] - $secondPrices[$quotationId]) / $secondPrices[$quotationId];
			$gaps[] = $gap;

			$lines[$quotationId] = [
				'eQuotation' => $eQuotation,
				'first' => $firstPrices[$quotationId],
				'second' => $secondPrices[$quotationId],
				'firstConfidence' => self::getConfidences($comparison, $first)[$quotationId] ?? 0,
				'secondConfidence' => self::getConfidences($comparison, $second)[$quotationId] ?? 0,
				'gap' => $gap,
			];

		}

		return [
			'lines' => $lines,
			'quotations' => count($lines),
			'gap' => ($gaps === []) ? NULL : self::median($gaps),
			'above' => count(array_filter($gaps, fn(float $gap) => $gap > 0)),
			'below' => count(array_filter($gaps, fn(float $gap) => $gap < 0)),
		];

	}

	private static function getPrices(array $comparison, string $area): array {

		if($area === QuotationSetting::COUNTRY_SPLIT) {
			return $comparison['country'];
		}

		if($comparison['communityArea'] === $area) {
			return $comparison['community']['prices'];
		}

		return $comparison['prices'][$area] ?? [];

	}

	private static function getConfidences(array $comparison, string $area): array {

		if($comparison['communityArea'] === $area) {
			return $comparison['community']['confidences'];
		}

		return $comparison['confidences'][$area] ?? [];

	}

	/**
	 * Le nombre de structures qui alimentent chaque région, en une requête.
	 *
	 * ResultLib::getRespondents() ne sait compter qu'une zone à la fois : quatorze
	 * appels feraient quatorze requêtes. Le décompte est donc groupé, avec exactement
	 * les mêmes conditions que lui : le circuit, et le mode de production quand il en
	 * restreint un.
	 */
	private static function getRespondents(string $date, string $type, string $organic): array {

		$mRespondent = Respondent::model()
			->select([
				'area',
				'structures' => new \Sql('COUNT(DISTINCT structure)', 'int'),
			])
			->whereDate($date)
			->whereLevel(Respondent::REGION)
			// Les deux mêmes filtres que ResultLib::getRespondents(), sans quoi la
			// colonne compte des structures qui ne pèsent pas sur les écarts affichés
			// à côté d'elle, et ne bouge pas quand on change de circuit.
			->whereType($type);

		if($organic !== Reference::ALL) {
			$mRespondent->whereOrganic($organic);
		}

		$cRespondent = $mRespondent
			->group('area')
			->getCollection();

		$respondents = [];

		foreach($cRespondent as $eRespondent) {
			$respondents[$eRespondent['area']] = $eRespondent['structures'];
		}

		return $respondents;

	}

	/**
	 * La médiane, y compris pour un effectif pair.
	 *
	 * ⚠️ Prendre l'élément du milieu rend la bonne valeur pour un effectif impair et
	 * une valeur fausse pour un effectif pair, où la médiane est la moyenne des deux
	 * du milieu. Le raccourci ne lève aucune erreur et se voit d'autant moins que les
	 * deux valeurs centrales sont proches.
	 */
	public static function median(array $values): float {

		sort($values);

		$count = count($values);
		$middle = intdiv($count, 2);

		if($count % 2 === 1) {
			return $values[$middle];
		}

		return ($values[$middle - 1] + $values[$middle]) / 2;

	}

}
?>
