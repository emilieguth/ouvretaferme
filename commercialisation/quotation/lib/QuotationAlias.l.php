<?php
namespace quotation;

/**
 * Les règles d'admission d'une graphie dans le référentiel, et le calcul des
 * propositions.
 *
 * Le vocabulaire est ici et non dans les scripts : la revue et la création de
 * cotation posent la même question — « cette graphie a-t-elle sa place ? » — et
 * deux copies finiraient par répondre différemment.
 *
 * Les règles d'écriture des alias sont ci-dessous, numérotées. Seules les
 * mécaniques (3 à 7) sont dans le code : ce qui demande un jugement reste au
 * jugement, et le script se contente de le présenter.
 *
 *
 * CE QU'UN ALIAS PEUT ÊTRE
 * ────────────────────────
 *
 * Un alias est la graphie **entière** d'un produit, normalisée : `getWords()`
 * minusculise, retire les accents et la ponctuation, jette les mots d'une lettre
 * et dédoublonne. « Haricot à rame » s'écrit donc `haricot rame`, mais « Échalote
 * de semis » s'écrit `echalote de semis` : « de » fait deux lettres et reste.
 * Un alias qui ne correspond à aucun produit ne se signale jamais tout seul, et
 * plus rien ne les compte : la revue part des produits, pas du référentiel. Une
 * graphie morte y reste donc sans bruit, elle ne coûte qu'une ligne.
 *
 * 1. LE NOM NU VA AU TYPE DOMINANT. Une espèce à plusieurs cotations laisse le
 *    repli par espèce s'abstenir, et le nom nu ne rattache rien. On le pose donc
 *    sur le type le plus vendu : `betterave` → Betterave rouge, `courgette` →
 *    Courgette verte, `haricot` → Haricot vert, `oignon` → Oignon jaune.
 *
 * 2. LE MOT D'UNITÉ DOIT S'ACCORDER AVEC LA COTATION. `navet botte` n'a rien à
 *    faire sur Navet/kg : une botte se vend à la botte. Le vocabulaire à
 *    surveiller, `botte`, `bouquet`, `kg`, `kilo`, `pièce`, `unité`, dit une
 *    unité, et il doit être celle de la cotation. `vrac` dit l'inverse d'une
 *    botte : il n'a jamais sa place sur une cotation en botte. Si la cotation en
 *    unité correspondante n'existe pas, l'alias part et les fermes sortent des
 *    relevés de prix : mieux vaut rien qu'un prix de botte compté au kilo.
 *
 * 2 bis. UNE GRAPHIE SANS MOT D'UNITÉ PEUT VIVRE SUR DEUX COTATIONS. `radis rose`
 *    est posé sur Radis botte ET sur Radis rave : resolve() lira l'unité du
 *    produit et tranchera. C'est le même mécanisme que `ail sec`, présent sur la
 *    cotation au kilo et sur celle à la pièce. Poser la graphie des deux côtés
 *    vaut mieux que l'attribuer au hasard à l'une des deux.
 *
 * 3. PAS DE PLANT DANS UNE COTATION DE RÉCOLTE. Un arbre (`abricotier`,
 *    `framboisier`), un plant (`plant de …`) ou un contenant (`… en pot`) désigne
 *    la vente de végétal, pas la denrée. Une `graine` non plus. Vers la cotation
 *    de pépinière de l'espèce si elle existe, sinon dehors.
 *
 * 4. UNE COTATION DE PÉPINIÈRE NE RECONNAÎT QUE `plant` OU `pot`. Le nom nu de
 *    l'espèce n'y a pas sa place : chaque espèce n'a qu'une seule cotation de
 *    plants, donc le repli par espèce retrouve un « Tomate » vendu en godet sans
 *    aucun alias. Les mots qui aiguillent vers cet index sont dans
 *    QuotationLib::NURSERY_WORDS et NURSERY_UNITS : un marqueur absent de ces
 *    listes produit un alias mort.
 *
 * 5. PAS DE PRODUIT TRANSFORMÉ. Hydrolat, pesto, tisane, confiture, sirop, coulis,
 *    compote, conserve, séché, ketchup, ratatouille, et `bouteille`, qui trahit
 *    un liquide : un distillat au flacon n'est pas une botte. Sauf quand la
 *    cotation **est** ce produit : `coulis de tomates` sur Tomate à coulis,
 *    `jus de pomme` sur Jus de pomme.
 *
 * 6. PAS DE FLEUR COMESTIBLE. `fleurs de coriandre` n'est pas de la coriandre.
 *    Même exception que ci-dessus : Fleur de courgette garde les siennes, et Chou
 *    fleur garde `chou fleur`, le mot appartient au nom du légume.
 *
 * 7. PAS DE DÉCLASSÉ. Un lot vendu au rabais ne dit pas le prix du marché.
 *
 * La règle d'exception est la même partout : **si le mot proscrit appartient au
 * nom de la cotation, au singulier ou au pluriel, il est chez lui.** C'est ce
 * test qui distingue « chou fleur » de « fleurs de sauge » sans lister les cas
 * un par un.
 */
class QuotationAliasLib {

	/**
	 * Règle 5 : un produit transformé porte le nom de sa matière première sans en
	 * avoir le prix. La liste reste courte — l'exception (le mot appartient au nom
	 * de la cotation) fait le reste du travail.
	 */
	const TRANSFORMED = [
		'hydrolat', 'pesto', 'tisane', 'infusion', 'confiture', 'sirop', 'coulis', 'compote',
		'conserve', 'conserves', 'seche', 'sechee', 'seches', 'sechees', 'ketchup', 'ratatouille',
		'jus', 'soupe', 'veloute', 'bouteille', 'bocal', 'bocaux', 'sauce', 'huile', 'vinaigre',
		'gelee', 'chutney', 'pickles', 'lactofermente', 'lactofermentee', 'surgele', 'congele',
	];

	/** Règle 6 : la fleur comestible n'est pas la plante. */
	const FLOWER = ['fleur', 'fleurs'];

	/** Règle 3 : l'arbre et la graine sont du végétal, pas de la denrée. */
	const LIVING = ['graine', 'graines', 'semence', 'semences', 'bouture', 'boutures', 'arbre', 'arbuste'];

	/**
	 * Le motif d'exclusion d'une graphie, ou NULL si elle est à arbitrer.
	 *
	 * L'exception est la même partout : **si le mot proscrit appartient au nom de la
	 * cotation visée, au singulier ou au pluriel, il est chez lui.** C'est ce test qui
	 * laisse passer « coulis de tomates » sur Tomate à coulis et « choux fleurs » sur
	 * Chou fleur, sans lister les cas un par un.
	 */
	public static function getExclusion(array $words, array $nameWords, bool $nursery): ?string {

		if(array_intersect($words, QuotationLib::REJECT_WORDS) !== []) {
			return 'déclassé (règle 7)';
		}

		// Le pluriel en s d'un mot du nom est chez lui aussi : « fleurs de courgette » désigne
		// Fleur de courgette, et « choux fleurs » Chou fleur.
		$home = array_merge(
			$nameWords,
			array_map(fn(string $word) => $word.'s', $nameWords)
		);

		$free = fn(array $list) => array_diff(array_intersect($words, $list), $home);

		if($free(self::TRANSFORMED) !== []) {
			return 'transformé (règle 5) : '.implode(' ', $free(self::TRANSFORMED));
		}

		if($free(self::FLOWER) !== []) {
			return 'fleur (règle 6)';
		}

		if($free(self::LIVING) !== []) {
			return 'végétal (règle 3) : '.implode(' ', $free(self::LIVING));
		}

		if($nursery === FALSE and $free(QuotationLib::NURSERY_WORDS) !== []) {
			return 'plant sur une cotation de récolte (règle 3)';
		}

		// Règle 4 : une cotation de pépinière ne reconnaît que `plant` ou `pot`, le
		// repli par espèce retrouvant seul un « Tomate » vendu en godet.
		if($nursery and array_intersect($words, QuotationLib::NURSERY_WORDS) === []) {
			return 'graphie sans marqueur de plant sur une cotation de pépinière (règle 4)';
		}

		return NULL;

	}

	/**
	 * Les graphies de produits qu'aucune cotation ne reconnaît, par espèce.
	 *
	 * Rend deux listes : celles à arbitrer et celles que les règles écartent, la
	 * seconde pour vérifier qu'elles n'écartent pas de travers. Chaque entrée porte
	 * le nombre de **structures** qui l'emploient — c'est lui qui décide, une
	 * graphie écrite par une seule ferme étant son vocabulaire, pas celui du marché.
	 *
	 * Ne lit rien du journal : le tri de ce qui est déjà tranché appartient à
	 * l'appelant, qui seul sait ce qu'il cherche.
	 */
	public static function getProposals(): array {

		$cQuotation = Quotation::model()
			->select(['id', 'name', 'plant' => ['id', 'name', 'fqn'], 'sector' => ['sector'], 'aliases', 'unit' => ['id', 'fqn']])
			->whereCommunity(NULL)
			->whereStatus(Quotation::ACTIVE)
			->getCollection();

		$known = [];
		$byReference = [];

		foreach($cQuotation as $eQuotation) {

			foreach($eQuotation['aliases'] as $alias) {
				$known[QuotationLib::normalize($alias)] = TRUE;
			}

			if($eQuotation['plant']->notEmpty()) {
				$byReference[$eQuotation['plant']['id']][] = $eQuotation;
			}

		}

		$cProduct = \product\Product::model()
			->select(['id', 'name', 'structure', 'plant', 'variantOf' => ['name'], 'unit' => ['fqn', 'singular']])
			->whereStatus(\product\Product::ACTIVE)
			->whereProfile(\product\Product::PLANT)
			->wherePlant('!=', NULL)
			->whereDistribution(\product\Product::PRODUCTION)
			// Même condition que `product.check` : une proposition d'alias qui ne pourrait
			// jamais être rattachée n'a rien à faire dans la liste
			->whereVariants(0)
			->getCollection();

		$plantIdsByStructure = [];

		foreach($cProduct as $eProduct) {
			$plantIdsByStructure[$eProduct['structure']['id']][$eProduct['plant']['id']] = $eProduct['plant']['id'];
		}

		// Les produits de tout le parc : les espèces de chaque structure se lisent dans sa base
		$cPlantByStructure = \plant\PlantLib::getByStructures(array_map(array_values(...), $plantIdsByStructure), ['reference' => ['name', 'fqn']]);

		$plants = [];
		$references = [];

		foreach($cPlantByStructure as $structureId => $cPlant) {

			$plants[$structureId] = [];

			foreach($cPlant as $ePlant) {

				if($ePlant['reference']->notEmpty()) {
					$plants[$structureId][$ePlant['id']] = $ePlant['reference']['id'];
					$references[$structureId][$ePlant['id']] = $ePlant['reference'];
				}

			}

		}

		$proposals = [];
		$excluded = [];
		$stats = ['produits' => $cProduct->count(), 'reconnus' => 0, 'sansReference' => 0, 'especeNonCotee' => 0, 'dejaConnue' => 0, 'sansCible' => 0];

		foreach($cProduct as $eProduct) {

			if(QuotationLib::recognize($eProduct, $plants[$eProduct['structure']['id']]) !== NULL) {
				$stats['reconnus']++;
				continue;
			}

			$eReference = $references[$eProduct['structure']['id']][$eProduct['plant']['id']] ?? NULL;

			if($eReference === NULL) {
				$stats['sansReference']++;
				continue;
			}

			$candidates = $byReference[$eReference['id']] ?? [];

			if($candidates === []) {
				$stats['especeNonCotee']++;
				continue;
			}

			$graphie = QuotationLib::normalize($eProduct['name']);

			if($graphie === '') {
				continue;
			}

			if(isset($known[$graphie])) {
				$stats['dejaConnue']++;
				continue;
			}

			$nursery = QuotationLib::isNursery($eProduct['name'], $eProduct['unit']['singular'] ?? NULL);
			$family = SuggestionLib::UNITS[SuggestionLib::getUnitFqn($eProduct['unit']) ?? ''][0] ?? NULL;

			// Les cotations du bon rayon et de la bonne unité : c'est parmi elles que la
			// graphie irait, et s'il n'y en a aucune il n'y a rien à proposer.
			$targets = array_values(array_filter(
				$candidates,
				fn(Quotation $e) => (
					(($e['sector']['sector'] === Sector::NURSERY) === $nursery)
					and (SuggestionLib::UNITS[$e['unit']['fqn']][0] ?? NULL) === $family
				)
			));

			if($targets === []) {
				$stats['sansCible']++;
				continue;
			}

			$targetWords = [];

			foreach($targets as $eTarget) {
				$targetWords = array_merge($targetWords, QuotationLib::getWords($eTarget['name']));
			}

			$reason = self::getExclusion(QuotationLib::getWords($eProduct['name']), $targetWords, $nursery);

			$key = $eReference['fqn'].'|'.$graphie;

			if($reason === NULL) {
				$entry = &$proposals[$key];
			} else {
				$entry = &$excluded[$key];
			}

			$entry['graphie'] = $graphie;
			$entry['plantFqn'] = $eReference['fqn'];
			$entry['plantName'] = $eReference['name'];
			$entry['unit'] = $eProduct['unit']['singular'] ?? '?';
			$entry['reason'] = $reason;
			$entry['sample'] = $entry['sample'] ?? $eProduct['name'];
			$entry['targets'] = $targets;
			$entry['structures'][$eProduct['structure']['id']] = TRUE;

			unset($entry);

		}

		$sort = function(array &$list) {
			uasort($list, fn($a, $b) => count($b['structures']) <=> count($a['structures']));
		};

		$sort($proposals);
		$sort($excluded);

		return ['proposals' => $proposals, 'excluded' => $excluded, 'stats' => $stats];

	}

}
?>
