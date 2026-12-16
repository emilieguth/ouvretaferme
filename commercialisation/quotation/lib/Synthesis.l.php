<?php
namespace quotation;

/**
 * La synthèse des cotations auxquelles une structure a répondu.
 *
 * Deux requêtes seulement, le compte des hors-saison et le rang parmi les
 * déclarants : tout le reste se lit sur la collection que la page a déjà garnie
 * (`addOwnPrices`, `addRegionPrices`, `addDeviations`).
 *
 * La base de comparaison ne se choisit pas ici : elle arrive dans `$filters`,
 * décidée par la page, et gouverne les trois blocs ensemble. Un bloc qui
 * choisirait la sienne afficherait un écart national sous un titre régional.
 */
class SynthesisLib {

	/**
	 * En dessous de dix déclarants, un rang ne veut rien dire : la cotation sort du
	 * bloc de position. Le seuil se compte par tête, sans pondération, comme le
	 * rang lui-même.
	 */
	const POSITION_THRESHOLD = 10;

	/**
	 * La largeur d'une tranche de la distribution des écarts, et le nombre de
	 * tranches de chaque côté de la référence : quatre à 10 % couvrent jusqu'à 30 %,
	 * la dernière de chaque côté est ouverte et recueille le reste.
	 */
	const DISTRIBUTION_STEP = 0.10;
	const DISTRIBUTION_STEPS = 4;

	/**
	 * Ce que le producteur a déclaré, face à la base affichée.
	 *
	 * `comparables` n'est pas le nombre de cotations déclarées mais le nombre de
	 * celles qui ont un écart : sur la base régionale, une cotation que la région
	 * ne publie pas n'en a pas, et la compter annoncerait un effectif que l'écart
	 * ne mesure pas.
	 *
	 * `bins` distribue ces mêmes écarts par tranche de DISTRIBUTION_STEP, de la
	 * plus basse à la plus haute, sur la population exacte de `comparables` : le
	 * titre de la distribution et le dénominateur de la part au-dessus disent le
	 * même nombre. Un écart nul n'est pas au-dessus, il se range dans la première
	 * tranche du dessous, comme le compte `above` le fait déjà.
	 */
	public static function getResponseSummary(\Collection $cQuotation): array {

		$deviations = [];
		$above = 0;
		$bins = array_fill(0, self::DISTRIBUTION_STEPS * 2, 0);

		foreach($cQuotation as $eQuotation) {

			$deviation = $eQuotation['deviation'] ?? NULL;

			if($deviation === NULL) {
				continue;
			}

			$deviations[] = $deviation;

			if($deviation > 0) {
				$above++;
			}

			$bins[self::getBin($deviation)]++;

		}

		$comparables = count($deviations);

		return [
			'comparables' => $comparables,
			// La médiane et non la moyenne : une erreur d'unité dans une saisie — un prix
			// au colis entré au kilo — déplace une moyenne de tout son poids. Mesuré sur
			// une structure au 23/08/2026, un chou brocoli à 24 €/kg contre 4,56 €
			// portait à lui seul 11,5 des 15,8 % d'écart affichés, sur 37 cotations. La
			// médiane rend aussi la carte cohérente avec son propre verdict, qui se lit
			// déjà sur une médiane de rangs.
			// NULL et non zéro : « pas d'écart calculable » et « au prix de la
			// référence » se ressemblent à l'affichage et ne disent pas la même chose.
			'average' => ($comparables === 0) ? NULL : self::getMedian($deviations),
			'above' => $above,
			'below' => $comparables - $above,
			'bins' => $bins,
		];

	}

	/**
	 * La tranche d'un écart, de 0 pour la plus basse à 2 × DISTRIBUTION_STEPS - 1
	 * pour la plus haute.
	 *
	 * Arrondi au centième de pour cent avant de trancher : un écart calculé sur
	 * deux prix au centime vaut 0,0999… là où la pastille affiche « +10 % », et
	 * `ceil()` l'aurait rangé dans la tranche du dessus.
	 */
	public static function getBin(float $deviation): int {

		$steps = (int)ceil(round(abs($deviation), 4) / self::DISTRIBUTION_STEP);
		$steps = max(1, min($steps, self::DISTRIBUTION_STEPS));

		return ($deviation > 0) ? self::DISTRIBUTION_STEPS - 1 + $steps : self::DISTRIBUTION_STEPS - $steps;

	}

	/**
	 * Les produits que la saison écarte de la liste.
	 *
	 * `ReferenceLib::getByDate()` ne retient hors saison que ce qui est publié au
	 * national : le reste ne parvient jamais à l'écran, et compter les hors-saison
	 * de la collection rendait donc toujours zéro. Le chiffre utile est celui des
	 * absents, qui explique pourquoi la liste est plus courte que le référentiel.
	 */
	public static function countOffSeason(int $listed): int {

		$active = Quotation::model()
			->whereStatus(Quotation::ACTIVE)
			->whereCommunity(NULL)
			->count();

		return max(0, $active - $listed);

	}

	/**
	 * Les deux compteurs du commutateur de périmètre.
	 *
	 * Gratuits : la collection porte déjà les prix propres et les références, il n'y
	 * a rien à demander à la base. Comptés **avant** la recherche — ce sont deux
	 * périmètres, pas deux résultats de recherche —, et sur le seul circuit affiché,
	 * puisque le tableau n'en montre qu'un.
	 *
	 * Les deux comptent **les lignes que le tableau rendra**, publiées ou non :
	 * c'est un sélecteur de périmètre, pas un indicateur de publication. Compter
	 * les seules publiées annonçait 85 au-dessus d'un tableau de 107 lignes, et
	 * « 0 » en conventionnel, où rien ne se publie mais où le tableau montre tout.
	 * Le nombre de publiées reste dit par la carte « produits publiés ».
	 */
	public static function getPerimeterCounts(\Collection $cQuotation, array $filters): array {

		$channel = ((($filters['type'] ?? NULL) === Reference::PRO)) ? 'Pro' : 'Private';

		$mine = 0;

		foreach($cQuotation as $eQuotation) {

			if(ResultLib::isOwnPublished($eQuotation, $channel)) {
				$mine++;
			}

		}

		return ['all' => $cQuotation->count(), 'mine' => $mine];

	}

	/**
	 * Les trois cotations où le producteur est le plus cher, les trois où il l'est
	 * le moins.
	 *
	 * Les deux listes sortent du même tri, lu par les deux bouts : elles ne
	 * partagent une ligne que si le producteur a moins de six cotations
	 * comparables, auquel cas la même cotation peut légitimement être dans les
	 * deux — elle est alors à la fois sa plus chère et sa moins chère.
	 */
	public static function getPodiums(\Collection $cQuotation, int $size = 3): array {

		$cComparable = $cQuotation->find(fn(Quotation $eQuotation) => ($eQuotation['deviation'] ?? NULL) !== NULL);

		$cSorted = $cComparable->sort(fn(Quotation $a, Quotation $b) => $b['deviation'] <=> $a['deviation']);

		$cQuotationExpensive = new \Collection();
		$cQuotationCheap = new \Collection();

		$rank = 0;
		$total = $cSorted->count();

		foreach($cSorted as $eQuotation) {

			if($rank < $size) {
				$cQuotationExpensive[] = $eQuotation;
			}

			if($rank >= $total - $size) {
				$cQuotationCheap[] = $eQuotation;
			}

			$rank++;

		}

		return [
			'expensive' => $cQuotationExpensive,
			// Le moins cher en tête : les deux podiums se lisent du plus remarquable
			// au moins remarquable, et le plus remarquable n'est pas du même côté.
			'cheap' => $cQuotationCheap->sort(fn(Quotation $a, Quotation $b) => $a['deviation'] <=> $b['deviation']),
		];

	}

	/**
	 * Le rang médian du producteur parmi les déclarants, sur ses cotations.
	 *
	 * ⚠️ **Il ne compte pas la même population que l'écart.** Il part de
	 * `ReferenceDaily`, le détail par structure de l'arrêté, et ne retient que les
	 * cotations à POSITION_THRESHOLD déclarants ; l'écart part des saisies face au
	 * prix publié. C'est pourquoi il ne porte plus de distribution : deux
	 * histogrammes sur deux populations se lisaient comme une contradiction, et le
	 * rang ne vit plus que dans la phrase, en complément de l'écart. Un rang et un
	 * écart peuvent diverger sans erreur : 12 % sous une référence tirée vers le
	 * haut par quelques fermes chères laisse encore un tiers des fermes moins
	 * chères.
	 *
	 * Le rang est `dessous / (n - 1)`, comparaison stricte, le producteur **hors**
	 * du dénominateur : c'est `PERCENT_RANK()` par définition, et c'est la seule
	 * forme qui reproduit la distribution du contrat. `dessous / n` en donne une
	 * autre, plausible et fausse.
	 *
	 * Le rang se compte **par tête**, sans la pondération d'activité de
	 * `ReferenceLib::getDistribution()` : la phrase qu'il alimente parle des
	 * « fermes les moins chères », un énoncé sur des fermes. Pondéré, il porterait
	 * sur des voix, et deviendrait faux pour qui recompte.
	 */
	public static function getPositions(\structure\Structure $eStructure, string $date, array $filters, array $quotations = []): ?array {

		// Le détail par structure n'est gardé que quelques jours. Au-delà, l'arrêté
		// ne porte plus que ses agrégats : il n'y a pas de rang à calculer, et le
		// bloc ne s'affiche pas plutôt que d'en inventer un.
		if(ReferenceLib::isWithinRetention($date) === FALSE) {
			return NULL;
		}

		$level = ((($filters['level'] ?? NULL) === \structure\Member::REGION)) ? ReferenceDaily::REGION : ReferenceDaily::COUNTRY;
		$area = ($level === ReferenceDaily::REGION) ? ($filters['region'] ?? NULL) : ($filters['area'] ?? NULL);

		// Une région qui ne publie rien n'a pas de zone : le repli sur le pays est
		// décidé par la page, pas rattrapé ici.
		if($area === NULL) {
			return NULL;
		}

		// m2 est la ligne du producteur, l'ancre de la jointure. Ses conditions
		// vivent dans le ON et non dans le WHERE : dans le WHERE, elles
		// transformeraient la jointure en filtre et videraient le bloc.
		// ⚠️ `new ReferenceDailyModel()` et non `ReferenceDaily::model()` : le second
		// est un singleton, donc le même objet des deux côtés, et `join()` se termine
		// par un `resetSelection()` qui viderait la sélection de gauche.
		$condition = implode(' AND ', [
			'm2.quotation = m1.quotation',
			'm2.type = m1.type',
			'm2.date = m1.date',
			'm2.level = m1.level',
			'm2.area = m1.area',
			'm2.structure = '.(int)$eStructure['id'],
			'm2.productPrice IS NOT NULL',
		]);

		// Restreint aux produits que l'écran publie, faute de quoi le bloc compte une
		// population plus large que les cartes et que le tableau : mesuré le 24/08 sur
		// la structure 7, 88 contre 66, l'écart étant fait de produits hors saison qui
		// réunissent leurs dix répondants sans qu'aucun prix ne se publie. Les élargir
		// dans l'autre sens est impossible — sept des vingt-six seulement ont un prix
		// publié antérieur, il n'y a donc rien à quoi les comparer.
		if($quotations === []) {
			return NULL;
		}

		$mReferenceDaily = new ReferenceDailyModel()
			->select([
				'quotation' => new \Sql('m1.quotation', 'int'),
				'declarants' => new \Sql('COUNT(*)', 'int'),
				'below' => new \Sql('SUM(m1.productPrice < m2.productPrice)', 'int'),
			])
			->join(new ReferenceDailyModel(), $condition)
			->where('m1.date', $date)
			->where('m1.level', $level)
			->where('m1.area', $area)
			->where('m1.productPrice IS NOT NULL')
			->where('m1.quotation', 'IN', $quotations)
			->group(new \Sql('m1.quotation'))
			->having(new \Sql('COUNT(*) >= '.self::POSITION_THRESHOLD));

		if(($filters['type'] ?? NULL) !== NULL) {
			$mReferenceDaily->where('m1.type', $filters['type']);
		}

		// L'absence de filtre **est** le mode « tous », comme partout ailleurs sur cet
		// écran. Porté sur m1 seulement : m1 est la population comparée, m2 est le
		// producteur, et l'exclure de sa propre comparaison viderait le bloc.
		if(($filters['organic'] ?? Reference::ALL) !== Reference::ALL) {
			$mReferenceDaily->where('m1.organic', ($filters['organic'] === Reference::YES) ? ReferenceDaily::YES : ReferenceDaily::NO);
		}

		$cReferenceDaily = $mReferenceDaily->getCollection();

		if($cReferenceDaily->empty()) {
			return NULL;
		}

		$ranks = [];

		foreach($cReferenceDaily as $eReferenceDaily) {

			$declarants = $eReferenceDaily['declarants'];

			// Le seuil garantit dix déclarants, donc jamais de division par zéro ; la
			// garde reste parce que le seuil est une constante et pourrait descendre.
			if($declarants < 2) {
				continue;
			}

			// La division se fait ici et non en SQL : MySQL tronque à quatre décimales
			// (`div_precision_increment`), ce qui déplacerait silencieusement une
			// cotation de tranche le jour où le calcul migrerait dans la requête.
			$rank = $eReferenceDaily['below'] / ($declarants - 1);

			$ranks[] = $rank;

		}

		if($ranks === []) {
			return NULL;
		}

		return [
			'quotations' => count($ranks),
			'median' => self::getMedian($ranks),
		];

	}

	/**
	 * La médiane d'une série, sur la moyenne des deux valeurs centrales quand
	 * l'effectif est pair.
	 */
	private static function getMedian(array $values): float {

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
