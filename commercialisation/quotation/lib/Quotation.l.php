<?php
namespace quotation;

/**
 * Reconnaît la cotation qu'un produit de structure désigne.
 *
 * Le référentiel vit en base : les graphies reconnues sont dans
 * Quotation.aliases, pas dans ce fichier. Une correction faite par un producteur
 * ou par la revue prend effet sans redéploiement, et c'est tout l'intérêt — le
 * référentiel n'a pas besoin d'être bon dès le départ, il a besoin d'être
 * corrigible.
 *
 * Deux prises, de la plus sûre à la plus lâche :
 *
 *   1. la graphie exacte, normalisée — « Tomates cerises » et « tomate cerise »
 *      tombent sur la même clé ;
 *   2. l'espèce du produit, quand elle ne mène qu'à **une seule** cotation.
 *
 * La seconde s'abstient dès qu'il y a le choix. Une espèce qui porte des types
 * (la tomate en a quatre) ou qui existe aussi en pépinière ne se devine pas
 * depuis l'espèce seule, et rattacher au petit bonheur coûterait plus cher que
 * de laisser le producteur trancher une fois pour toutes.
 */
class QuotationLib extends QuotationCrud {

	/**
	 * Le panneau de modification d'une cotation de groupe. Son unité et sa filière restent celles
	 * de l'ajout. Le nom se construit après l'espèce, comme à l'ajout : son contrôle du doublon
	 * juge la cotation telle qu'elle sera écrite (`Quotation::properties()`).
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['plant', 'name', 'seasonMonths'];
	}

	/**
	 * Index des graphies et des espèces du **référentiel de base**.
	 *
	 * Un cache global est ici sans danger, et c'est `getIndex()` qui le garantit en
	 * ne lisant que les cotations sans communauté : le rattachement automatique ne
	 * touche jamais celles qu'un groupe ajoute, elles se rattachent à la main. Le
	 * jour où l'index les prendrait, il faudrait l'indexer par groupe — un cache
	 * global rendrait alors les cotations d'un groupe à la structure suivante dans
	 * le même processus.
	 */
	private static ?array $index = NULL;

	/**
	 * Ce qui trahit un plant de pépinière plutôt qu'un légume.
	 *
	 * Indispensable à la reconnaissance, et pas seulement à l'analyse : une
	 * douzaine d'espèces se vendent à la fois en légume et en plant, et « Tomate »
	 * tout court désigne les deux. Sans ce partage, la graphie devient ambiguë et
	 * l'espèce mène à deux cotations — on perdait ainsi les noms les plus courants
	 * du catalogue (« Aubergine » chez 445 structures, « Courgette » chez 427).
	 *
	 * « pot » est le seul marqueur qui désigne le contenant plutôt que le plant : un
	 * basilic en pot est un plant, un asiminier en pot 5 L aussi. Le contre-cas connu
	 * est le « pot au feu » — deux structures, une espèce que le référentiel ne cote
	 * pas.
	 */
	const NURSERY_WORDS = ['plant', 'plants', 'plantes', 'godet', 'godets', 'motte', 'mottes', 'semis', 'pot', 'pots'];
	const NURSERY_UNITS = ['godet', 'plant', 'plaque', 'motte', 'pot'];

	/**
	 * Les mots qui interdisent tout rattachement, quel que soit le reste du nom.
	 *
	 * Le second choix ne se cote pas : c'est un arbitrage du référentiel, et un
	 * prix de déclassé tiré vers le bas fausserait la médiane de l'espèce.
	 */
	const REJECT_WORDS = ['declasse', 'declassee', 'declasses', 'declassees', 'abime', 'abimee', 'abimes', 'abimees'];

	/**
	 * Les mots qu'une graphie **nue** a le droit de laisser derrière elle.
	 *
	 * Une graphie nue ne dit que l'espèce (« oignon », « courge ») : elle ne
	 * choisit aucun type. Dès qu'on cesse d'exiger l'égalité exacte, elle attrape
	 * tout ce qui porte le nom de l'espèce — et « Oignon doux des Cévennes » part
	 * sur la cotation de l'oignon jaune, qui est un autre marché.
	 *
	 * D'où la règle : une graphie nue ne vaut que si ce qu'elle laisse est du
	 * conditionnement, du calibre ou de l'origine. Un mot inconnu veut dire que le
	 * nom porte un type qu'on n'a pas su lire, et on s'abstient.
	 *
	 * La liste ne cherche pas l'exhaustivité : tout ce qui n'y est pas produit une
	 * abstention, jamais un rattachement de travers.
	 */
	const HARMLESS_WORDS = [
		'kg', 'gr', 'grammes', 'vrac', 'bio', 'ab', 'promo', 'lot', 'colis', 'filet', 'sachet',
		'barquette', 'portion', 'entier', 'entiere', 'piece', 'pieces', 'unite', 'gros', 'grosse',
		'moyen', 'moyenne', 'mini', 'maxi', 'extra', 'calibre', 'france',
		'local', 'direct', 'plein', 'champ', 'abris', 'serre', 'saison',
		'de', 'du', 'des', 'la', 'le', 'les', 'en', 'au', 'aux', 'et', 'par', 'pour', 'sous',
	];

	/**
	 * ⚠️ Aucun mot de cette liste ne doit distinguer une cotation d'une autre.
	 *
	 * Plusieurs y avaient été mis par inadvertance, et chacun aurait fait entrer un
	 * produit sur la cotation voisine : `nouveau` et `nouvelle` (Oignon nouveau,
	 * Pomme de terre primeur), `frais` et `fraiche` (Ail frais contre Ail sec),
	 * `petit` et ses flexions (Petits pois), `kilo` (Laitue au kilo). Un « Ail
	 * frais » vendu au kilo serait parti sur l'ail sec, qui est un autre marché.
	 *
	 * Le calibre y perd `petit` : c'est le prix à payer pour que « Petits pois » ne
	 * parte pas sur la cotation du pois. `gros`, `moyen` et `mini` restent, aucune
	 * cotation ne s'en sert.
	 *
	 * Le contrôle est dans `test/Recognition.t.php`, et il est facile à refaire à la
	 * main : croiser cette liste avec les mots des noms de cotations du référentiel.
	 * Les mots de liaison qui y figurent (`de`, `au`) ne comptent pas — ils ne
	 * distinguent rien, et le mot qui distingue vraiment reste, lui, hors liste.
	 */

	/**
	 * La cotation dont une graphie exacte correspond au nom donné.
	 */
	public static function getByName(string $name, bool $nursery = FALSE, ?string $unitFqn = NULL): ?Quotation {

		$index = self::getIndex();

		return self::resolve($index[self::getScope($nursery)]['aliases'][self::normalize($name)] ?? [], $unitFqn);

	}

	/**
	 * La cotation dont une graphie est **contenue** dans le nom du produit.
	 *
	 * L'égalité exacte laissait tomber tout ce qui porte un mot en trop :
	 * « Courge Potimarron (kg) », « Courgette AB », « COURGETTE VERTE COURTE (x1) ».
	 * Ici, une graphie correspond si **tous ses mots** figurent dans le nom, et la
	 * plus longue l'emporte — « tomate cerise » bat « tomate ». À égalité sur deux
	 * cotations, resolve() tranche par l'unité ou s'abstient.
	 *
	 * Trois garde-fous, et ils ne sont pas décoratifs : sans le premier, mesuré,
	 * « Pomme de terre Delikatess » contient le mot « pomme » et part sur la
	 * cotation Pomme — 437 rattachements faux de cette seule forme.
	 *
	 * 1. l'espèce vient du produit, pas de son nom : seules les graphies de son
	 *    espèce de référence sont candidates ;
	 * 2. un mot de REJECT_WORDS dans le nom interdit tout ;
	 * 3. une graphie nue — qui ne dit que l'espèce — ne vaut que si ce qu'elle
	 *    laisse est anodin.
	 */
	public static function getByWords(\product\Product $eProduct, int $plantReferenceId, bool $nursery, ?string $unitFqn, ?string $name = NULL): ?Quotation {

		$words = self::getWords($name ?? $eProduct['name']);

		if(array_intersect($words, self::REJECT_WORDS) !== []) {
			return NULL;
		}

		$candidates = self::getIndex()[self::getScope($nursery)]['words'][$plantReferenceId] ?? [];

		$best = 0;
		$found = [];
		$bare = TRUE;
		$rest = [];

		foreach($candidates as $candidate) {

			$length = count($candidate['words']);

			if($length < $best or array_diff($candidate['words'], $words) !== []) {
				continue;
			}

			if($length > $best) {
				$best = $length;
				$found = [];
				$bare = TRUE;
				$rest = array_diff($words, $candidate['words']);
			}

			// Nue seulement si **toutes** les graphies retenues le sont : dès que l'une
			// porte un type, le nom en dit assez.
			$bare = ($bare and $candidate['bare']);

			$found += $candidate['quotations'];

		}

		if($found === []) {
			return NULL;
		}

		if($bare and array_diff($rest, self::HARMLESS_WORDS) !== []) {
			return NULL;
		}

		return self::resolve($found, $unitFqn);

	}

	/**
	 * La cotation d'une espèce de référence, si elle n'en a qu'une.
	 *
	 * Rend NULL dès que l'espèce en porte plusieurs : c'est une abstention, pas
	 * un échec. La pépinière étant traitée à part, une espèce sans type n'a bien
	 * qu'une cotation de chaque côté.
	 */
	public static function getByPlantReference(int $plantReferenceId, bool $nursery = FALSE, ?string $unitFqn = NULL): ?Quotation {

		$index = self::getIndex();

		return self::resolve($index[self::getScope($nursery)]['plants'][$plantReferenceId] ?? [], $unitFqn);

	}

	/**
	 * Les cotations de récolte d'une espèce de référence, sans arbitrage.
	 *
	 * getByPlantReference() s'abstient dès qu'il y en a plusieurs ; celle-ci les
	 * rend toutes. Sert au contrôle qui mesure l'écart de reconnaissance : une
	 * espèce à plusieurs cotations est une espèce dont le type se lit dans le nom
	 * du produit, pas dans l'espèce.
	 */
	public static function getQuotationsForPlantReference(int $plantReferenceId, bool $nursery = FALSE): array {
		return self::getIndex()[self::getScope($nursery)]['plants'][$plantReferenceId] ?? [];
	}

	/**
	 * Tranche entre plusieurs cotations candidates par l'unité du produit.
	 *
	 * Une seule candidate : c'est elle. Plusieurs : celle dont l'unité est de la
	 * même famille que celle du produit — une laitue au kilo va à la cotation au
	 * kilo, une laitue à la pièce à celle à la pièce. Toujours plusieurs, ou
	 * aucune : on s'abstient.
	 *
	 * Sans cette règle, dédoubler une espèce par l'unité rendait ambiguës ses
	 * graphies les plus courantes et les faisait toutes tomber : « salade » (141
	 * structures) et « Laitue » (130) ne se reconnaissaient plus.
	 */
	private static function resolve(array $cQuotation, ?string $unitFqn): ?Quotation {

		if(count($cQuotation) === 1) {
			return reset($cQuotation);
		}

		if($cQuotation === [] or $unitFqn === NULL) {
			return NULL;
		}

		$family = SuggestionLib::UNITS[$unitFqn][0] ?? NULL;

		if($family === NULL) {
			return NULL;
		}

		$matches = array_filter(
			$cQuotation,
			fn(Quotation $eQuotation) => (SuggestionLib::UNITS[$eQuotation['unit']['fqn']][0] ?? NULL) === $family
		);

		return (count($matches) === 1) ? reset($matches) : NULL;

	}

	/**
	 * Le produit vend-il un plant plutôt qu'une récolte ?
	 */
	public static function isNursery(string $name, ?string $unitLabel): bool {

		if(array_intersect(self::getWords($name), self::NURSERY_WORDS) !== []) {
			return TRUE;
		}

		if($unitLabel === NULL) {
			return FALSE;
		}

		foreach(self::NURSERY_UNITS as $nurseryUnit) {

			if(str_contains(mb_strtolower($unitLabel), $nurseryUnit)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * L'espèce est-elle cotée, d'un côté ou de l'autre ?
	 *
	 * Sert à distinguer les deux populations sans cotation : un produit qu'on n'a
	 * pas su rattacher, et un produit dont l'espèce n'est tout simplement pas au
	 * référentiel. Seule la première est un manque de reconnaissance.
	 */
	public static function hasPlantReference(int $plantReferenceId): bool {

		$index = self::getIndex();

		return isset($index['plants'][$plantReferenceId]);

	}

	/**
	 * Les produits d'une structure qui pourraient alimenter une cotation.
	 *
	 * Deux conditions : l'espèce du produit se rattache à celle de la cotation, et
	 * son unité se ramène à celle de la cotation. Un produit vendu à la botte ne
	 * pèsera jamais sur une cotation au kilo — le proposer laisserait croire à un
	 * rattachement qui ne produirait rien.
	 *
	 * Chaque produit porte 'attached' (rattaché à **cette** cotation) et
	 * 'eQuotationOther' (la cotation qui le retient déjà, le cas échéant).
	 *
	 * S'y ajoutent les produits **déjà rattachés à cette cotation**, quelles que
	 * soient leur espèce et leur unité : ils peuvent avoir été choisis à la main dans
	 * l'autocomplétion, qui ne pose aucun de ces deux filtres. Les omettre les
	 * laisserait alimenter le prix sans qu'aucun écran ne le montre, ni ne permette
	 * de les retirer.
	 */
	public static function getProductsForQuotation(\structure\Structure $eStructure, Quotation $eQuotation): \Collection {

		$attached = self::getAttachedProducts($eStructure);

		$cProduct = \product\Product::model()
			->select(['id', 'name', 'variety', 'frozen', 'variants', 'vignette', 'profile', 'plant', 'variantOf' => ['name'], 'unit' => ['fqn', 'singular']])
			->whereStructure($eStructure)
			->whereStatus(\product\Product::ACTIVE)
			->whereProfile(\product\Product::PLANT)
			->wherePlant('!=', NULL)
			// Même condition que le lot et que le callback : on ne propose pas ce qu'on
			// refuserait à l'enregistrement.
			->whereDistribution(\product\Product::PRODUCTION)
			->whereVariants(0)
			->getCollection();

		// La famille d'unité de la cotation : c'est elle qui décide si un produit
		// peut y être converti.
		$family = SuggestionLib::UNITS[$eQuotation['unit']['fqn'] ?? ''][0] ?? NULL;

		if($cProduct->empty() or $family === NULL) {
			return self::getManualProducts($eStructure, $eQuotation, $attached, new \Collection());
		}

		$plants = self::getPlantReferences($eStructure, $cProduct);

		$select = Quotation::getSelection();
		$select['unit'] = ['id', 'singular'];

		$cQuotationAll = Quotation::model()
			->select($select)
			->getCollection(index: 'id');

		$cCandidate = new \Collection();

		foreach($cProduct as $eProduct) {

			if(($plants[$eProduct['plant']['id']] ?? NULL) !== $eQuotation['plant']['id']) {
				continue;
			}

			$unit = SuggestionLib::UNITS[SuggestionLib::getUnitFqn($eProduct['unit']) ?? ''] ?? NULL;

			if($unit === NULL or $unit[0] !== $family) {
				continue;
			}

			$eQuotationProduct = $attached[$eProduct['id']] ?? NULL;
			$attachedTo = $eQuotationProduct?->offsetGet('quotation');

			$eProduct['attached'] = ($attachedTo !== NULL and $attachedTo->notEmpty() and $attachedTo['id'] === $eQuotation['id']);
			$eProduct['eQuotationOther'] = new Quotation();

			if($eProduct['attached'] === FALSE and $attachedTo !== NULL and $attachedTo->notEmpty()) {
				$eProduct['eQuotationOther'] = $cQuotationAll[$attachedTo['id']] ?? new Quotation();
			}

			$cCandidate[$eProduct['id']] = $eProduct;

		}

		$cCandidate = self::getManualProducts($eStructure, $eQuotation, $attached, $cCandidate);

		return $cCandidate->sort(fn($a, $b) => SuggestionLib::compareNames($a['name'], $b['name']));

	}

	/**
	 * Les produits rattachés à cette cotation qui ne figurent pas parmi les candidats.
	 *
	 * C'est le pendant de l'autocomplétion du panneau : elle laisse rattacher
	 * n'importe quel produit de la structure, la liste doit donc pouvoir les
	 * remontrer, y compris ceux dont l'espèce ou l'unité écarterait le rattachement
	 * automatique.
	 */
	private static function getManualProducts(\structure\Structure $eStructure, Quotation $eQuotation, array $attached, \Collection $cCandidate): \Collection {

		$ids = [];

		foreach($attached as $productId => $eQuotationProduct) {

			$attachedTo = $eQuotationProduct['quotation'];

			if($attachedTo->notEmpty() and $attachedTo['id'] === $eQuotation['id'] and $cCandidate->offsetExists($productId) === FALSE) {
				$ids[] = $productId;
			}

		}

		if($ids === []) {
			return $cCandidate;
		}

		$cProduct = \product\Product::model()
			->select(['id', 'name', 'variety', 'frozen', 'variants', 'vignette', 'profile', 'variantOf' => ['name'], 'unit' => ['fqn', 'singular']])
			->whereStructure($eStructure)
			->whereId('IN', $ids)
			->getCollection();

		foreach($cProduct as $eProduct) {

			$eProduct['attached'] = TRUE;
			$eProduct['eQuotationOther'] = new Quotation();

			$cCandidate[$eProduct['id']] = $eProduct;

		}

		return $cCandidate;

	}

	public static function updateQuotationProducts(\structure\Structure $eStructure, Quotation $eQuotation, array $input): int {

		$cProduct = self::getProductsForQuotation($eStructure, $eQuotation);

		$fw = new \FailWatch();

		// Les identifiants cochés passent par build() plutôt que par un cast : c'est
		// lui qui vérifie que le produit appartient bien à la structure et qu'il est
		// encore actif. Le cast ne validait rien — il rendait juste un entier.
		$checked = [];
		$cChecked = new \Collection();

		foreach((array)($input['product'] ?? []) as $index => $productId) {

			$eChecked = new Product(['structure' => $eStructure]);
			$eChecked->buildIndex(['product'], $input, $index);

			// `offsetExists` et non `->empty()` : quand `product.check` refuse la valeur,
			// `build()` ne pose pas du tout la propriété, et la lire lève « Undefined
			// array key "product" ». Une notice suffit à casser le JSON de la réponse
			// ajax, donc à supprimer **tout** l'affichage des erreurs — le producteur
			// voyait « expected a valid JSON response » au lieu du motif du refus.
			//
			// Le chemin était rare tant que le callback ne refusait qu'un produit forgé
			// ou étranger. Il ne l'est plus depuis qu'il écarte aussi l'achat-revente,
			// que l'autocomplétion propose sans le savoir.
			if($eChecked->offsetExists('product') === FALSE or $eChecked['product']->empty()) {
				continue;
			}

			$checked[] = $eChecked['product']['id'];
			$cChecked[$eChecked['product']['id']] = $eChecked['product'];

		}

		// Un produit choisi dans l'autocomplétion n'est dans aucune liste de
		// candidats : c'est tout l'intérêt du champ. Il rejoint donc l'ensemble à
		// traiter, sa seule caution étant celle de build() — il appartient à la
		// structure et il est actif. Personne ne connaît sa gamme mieux que le
		// producteur, la liste proposée n'est qu'une aide.
		foreach($cChecked as $eChecked) {

			if($cProduct->offsetExists($eChecked['id'])) {
				continue;
			}

			$eChecked['attached'] = FALSE;

			$cProduct[$eChecked['id']] = $eChecked;

		}

		if($cProduct->empty()) {
			return 0;
		}

		$updated = 0;

		foreach($cProduct as $eProduct) {

			$wanted = in_array($eProduct['id'], $checked, TRUE);

			if($wanted === $eProduct['attached']) {
				continue;
			}

			// Décocher ne supprime rien : la ligne passe en REFUSED. C'est ce qui
			// empêche le rattachement automatique de reproposer le produit à la
			// prochaine visite — une ligne absente serait relue comme « jamais
			// examiné », et le producteur devrait décocher indéfiniment.
			self::setProductStatus(
				$eStructure,
				$eProduct,
				$eQuotation,
				$wanted ? Product::ACCEPTED : Product::REFUSED
			);

			// Un produit n'alimente qu'une cotation : le rattacher ici l'écarte de
			// celle qui le retenait, et cet écart est un refus — sans quoi il
			// reviendrait en suggestion sur l'ancienne dès le lendemain.
			if($wanted) {

				$cOther = Product::model()
					->select(['id', 'quotation'])
					->whereStructure($eStructure)
					->whereProduct($eProduct)
					->whereQuotation('!=', $eQuotation)
					->whereStatus(Product::ACCEPTED)
					->getCollection();

				foreach($cOther as $eOther) {
					self::setStatus($eOther, Product::REFUSED);
				}

			}

			$updated++;

		}

		$fw->validate();

		return $updated;

	}

	private static function getAttachedProducts(\structure\Structure $eStructure): array {

		// Seuls les rattachements acceptés : un refus est une ligne comme une autre,
		// et le lire comme un rattachement afficherait « déjà rattaché à Tomate » sur
		// un produit que le producteur vient d'en écarter.
		$cQuotationProduct = Product::model()
			->select(['product', 'quotation'])
			->whereStructure($eStructure)
			->whereStatus(Product::ACCEPTED)
			->getCollection();

		$attached = [];

		foreach($cQuotationProduct as $eQuotationProduct) {
			$attached[$eQuotationProduct['product']['id']] = $eQuotationProduct;
		}

		return $attached;

	}

	/**
	 * Rattache les produits des structures qui vendent sans avoir jamais saisi.
	 *
	 * Le lot nocturne du panel. Une structure qui dépasse ATTACH_TURNOVER sur les
	 * ATTACH_MONTHS derniers mois entre dans les relevés de prix par ses ventes, et
	 * y est complétée chaque nuit tant qu'elle n'a pas répondu elle-même. Le jour où
	 * elle saisit un prix, elle sort de ce lot et retrouve le régime commun : ses
	 * nouveaux produits lui sont proposés au lieu d'être acceptés d'office.
	 *
	 * La saisie d'un prix est le bon signal de sortie, et non l'existence d'une ligne
	 * de rattachement : celles-là, c'est le lot lui-même qui les a posées.
	 *
	 * Un produit déjà tranché reste hors de portée — l'anti-join de attachStructure()
	 * est en amont, donc un refus n'est jamais réécrit malgré `accept`.
	 *
	 * ⚠️ Seules les structures qui ont accepté le partage de données sont rattachées :
	 * la décision et sa date sont sur QuotationSetting::ATTACH_TURNOVER. Le lot ne
	 * retire rien — celles qui étaient déjà rattachées le restent et continuent de
	 * peser sur les prix ; il cesse seulement d'en ajouter.
	 */
	public static function attachByTurnover(): array {

		$from = \Clock::now()->modify('-'.QuotationSetting::ATTACH_MONTHS.' month')->format('Y-m-d');

		$turnovers = array_filter(
			self::getTurnovers($from),
			fn(float $turnover) => $turnover >= QuotationSetting::ATTACH_TURNOVER
		);

		$counts = ['structures' => 0, 'accepted' => 0, 'unmatched' => 0, 'skipped' => 0];

		if($turnovers === []) {
			return $counts;
		}

		// Anti-join sur les saisies plutôt qu'un NOT IN : la liste des structures qui
		// ont répondu ne fait que grossir. Le IN positif, lui, est borné par celles qui
		// vendent assez.
		//
		// `type` et `isLegal` sont dans la sélection parce que acceptQuotation() les lit.
		$cStructure = \structure\Structure::model()
			->select(['id', 'type', 'isLegal'])
			->join(Suggestion::model(), 'm1.id = m2.structure', 'LEFT')
			->where('m2.id IS NULL')
			->where('m1.status', \structure\Structure::ACTIVE)
			->where('m1.consentData', TRUE)
			->where('m1.id', 'IN', array_keys($turnovers))
			->group(['m1.id'])
			->getCollection();

		$productions = self::getProductions($cStructure);

		foreach($cStructure as $eStructure) {

			// La liste des productions cotées n'est pas recopiée ici : c'est
			// acceptQuotation() qui la porte, et elle bougera le jour où le référentiel
			// s'ouvrira à une production de plus. Les productions sont posées avant
			// l'appel, sans quoi la règle irait les chercher structure par structure.
			$eStructure['cProduction'] = $productions[$eStructure['id']] ?? new \Collection();

			if($eStructure->acceptQuotation() === FALSE) {

				$counts['skipped']++;

				continue;

			}

			$structureCounts = self::attachStructure($eStructure, accept: TRUE);

			$counts['accepted'] += $structureCounts['accepted'];
			$counts['unmatched'] += $structureCounts['unmatched'];

			if($structureCounts['accepted'] > 0) {
				$counts['structures']++;
			}

		}

		return $counts;

	}

	/**
	 * Les productions actives de chaque structure, indexées par identifiant.
	 *
	 * Une requête pour tout le lot. `Structure::productions()` sait les lire seule,
	 * mais une structure à la fois : sur quatre cents, c'est quatre cents requêtes.
	 */
	private static function getProductions(\Collection $cStructure): array {

		$cProduction = \structure\Production::model()
			->select(['id', 'fqn', 'structure'])
			->whereStructure('IN', $cStructure)
			->whereStatus(\structure\Production::ACTIVE)
			->getCollection();

		$productions = [];

		foreach($cProduction as $eProduction) {

			$structureId = $eProduction['structure']['id'];

			$productions[$structureId] ??= new \Collection();
			$productions[$structureId][] = $eProduction;

		}

		return $productions;

	}

	/**
	 * Le chiffre d'affaires de chaque structure depuis une date, indexé par identifiant.
	 *
	 * Sur la vente et non sur ses lignes : mêmes statuts, mêmes profils, TTC au
	 * particulier et HT au pro, mais une ligne agrégée par vente au lieu d'une par
	 * article. Mesuré sur trois mois de dev, 1,3 s contre 10,2 s.
	 *
	 * ⚠️ Ce n'est donc **pas** tout à fait la mesure de ReferenceLib::getSales(), qui
	 * somme les lignes : la vente porte en plus les remises et la livraison, d'où
	 * 4,6 % d'écart sur le total. Sans conséquence pour un seuil — deux structures
	 * de différence sur 573 au-dessus de 1 000 € — mais à savoir avant de comparer
	 * ce montant à un prix publié, qui ne se calcule pas ainsi.
	 *
	 * SALE_MARKET est exclu comme il l'est au niveau des lignes : la vente de marché
	 * a un parent, et compter les deux doublerait le montant.
	 */
	public static function getTurnovers(string $from): array {

		$cSale = \selling\Sale::model()
			->select([
				'structure',
				'net' => new \Sql('SUM(IF(type = "private", priceIncludingVat, priceExcludingVat))', 'float'),
			])
			->whereStructure('IN', \structure\StructureLib::getInstalledSql())
			->whereCreatedAt('>=', $from.' 00:00:00')
			->wherePreparationStatus('IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED])
			->whereProfile('IN', [\selling\Sale::SALE, \selling\Sale::MARKET])
			->group(['structure'])
			->getCollection();

		$turnovers = [];

		foreach($cSale as $eSale) {

			// SUM() rend NULL quand toutes les ventes de la fenêtre ont un montant nul.
			// Une structure sans montant mesurable n'a rien à dire d'un seuil : l'écarter
			// ici vaut mieux que de laisser un NULL se comparer à un nombre plus loin.
			if($eSale['net'] === NULL) {
				continue;
			}

			$turnovers[$eSale['structure']['id']] = $eSale['net'];

		}

		return $turnovers;

	}

	/**
	 * Rattache les produits d'une structure qui ne sont pas encore tranchés.
	 *
	 * Appelée à chaque arrivée sur l'écran de saisie, et non plus par un lot
	 * nocturne : un producteur qui vient de créer un produit doit le voir compter
	 * sans attendre la nuit, et c'est au moment où il regarde ses prix qu'il est
	 * disposé à trancher une proposition.
	 *
	 * **Le statut posé dépend de ce que la structure a déjà.** Aucune ligne : c'est
	 * une première visite, tout entre en ACCEPTED sans rien demander — faire valider
	 * trente rattachements à quelqu'un qui découvre l'écran le ferait fuir. Des
	 * lignes existent : la liste a déjà été curée, les nouveaux entrent donc en
	 * SUGGESTED et attendent une réponse.
	 *
	 * Un produit déjà tranché — accepté, suggéré ou refusé — n'est jamais revu :
	 * toute ligne vaut décision, et c'est ce qui empêche de reproposer indéfiniment
	 * ce qu'on vient d'écarter.
	 *
	 * `$accept` force ACCEPTED quelle que soit l'ancienneté de la structure. Réservé
	 * au lot nocturne : les lignes qu'il trouve, c'est lui qui les a posées les nuits
	 * précédentes, et les lire comme une liste curée ferait basculer en SUGGESTED des
	 * propositions que personne n'a jamais vues. Le geste qui prouve la curation est
	 * la saisie d'un prix, et c'est l'appelant qui la vérifie.
	 */
	public static function attachStructure(\structure\Structure $eStructure, bool $accept = FALSE): array {

		$counts = ['accepted' => 0, 'suggested' => 0, 'unmatched' => 0];

		// L'état d'avant décide du statut de tout le lot, et se lit **avant** la
		// première écriture : le mesurer au fil de la boucle ferait basculer les
		// produits suivants en SUGGESTED dès que le premier a été posé.
		$decided = Product::model()
			->whereStructure($eStructure)
			->exists();

		$status = ($decided and $accept === FALSE) ? Product::SUGGESTED : Product::ACCEPTED;

		// Anti-join plutôt qu'une liste d'identifiants filtrée en PHP : toute ligne,
		// quel que soit son statut, vaut « déjà tranché », et la liste grossit sans
		// borne au fil des refus. La condition sur la table de droite est dans le ON
		// et non dans le WHERE — dans le WHERE, elle éliminerait les produits sans
		// rattachement et annulerait l'anti-join.
		$cProduct = \product\Product::model()
			->select(['id', 'name', 'plant', 'variantOf' => ['name'], 'unit' => ['fqn', 'singular']])
			->join(
				Product::model(),
				'm1.id = m2.product AND m2.structure = '.$eStructure['id'],
				'LEFT'
			)
			->where('m2.id IS NULL')
			->where('m1.structure', $eStructure)
			->where('m1.status', \product\Product::ACTIVE)
			->where('m1.profile', \product\Product::PLANT)
			// La même condition que `product.check`, mot pour mot : ce lot appelle
			// `setProductStatus()`, donc `build()`, donc ce callback. Une requête plus
			// large que lui sélectionnerait des produits qu'il refuserait ensuite — et
			// `setProductStatus()` ne relit pas le FailWatch, il enchaîne sur
			// `ProductLib::create()` avec un élément dont `product` n'a jamais été posé.
			//
			// `distribution` est nullable : la production seule, donc, et pas
			// « tout sauf la revente ». Un produit dont on ignore s'il est produit ou
			// revendu n'a rien à faire dans un observatoire de prix de producteurs.
			->where('m1.distribution', \product\Product::PRODUCTION)
			// Même condition que `product.check`. Écrite en SQL et non par whereVariants() :
			// l'accesseur pose la colonne sans préfixe (`Module.php:1216`), et dans un join
			// toute colonne se qualifie.
			->where('m1.variants', 0)
			->getCollection();

		if($cProduct->empty()) {
			return $counts;
		}

		$plants = self::getPlantReferences($eStructure, $cProduct);

		foreach($cProduct as $eProduct) {

			$eQuotation = self::recognize($eProduct, $plants);

			if($eQuotation === NULL) {
				$counts['unmatched']++;
				continue;
			}

			self::setProductStatus($eStructure, $eProduct, $eQuotation, $status);

			$counts[($status === Product::ACCEPTED) ? 'accepted' : 'suggested']++;

		}

		return $counts;

	}

	/**
	 * La cotation qu'un produit désigne : la graphie d'abord, l'espèce ensuite.
	 *
	 * Une seule implémentation pour le lot et pour l'arrivée sur l'écran — deux
	 * copies de cette séquence finiraient par ne plus rattacher la même chose.
	 */
	public static function recognize(\product\Product $eProduct, array $plants): ?Quotation {

		$unitFqn = SuggestionLib::getUnitFqn($eProduct['unit']);

		// Une unité que la table des unités ne connaît pas ne mène à rien : le prix ne
		// se convertirait pas et le rattachement resterait décoratif. C'est le cas des
		// conditionnements au gramme depuis qu'ils en sont sortis.
		//
		// Le filtre est **ici** et pas dans resolve(), qui rend la cotation sans
		// regarder l'unité dès qu'elle est seule candidate — une graphie exacte
		// suffisait donc à rattacher un sachet de 250 g.
		if($unitFqn !== NULL and isset(SuggestionLib::UNITS[$unitFqn]) === FALSE) {
			return NULL;
		}

		// Le nom de la famille compte autant que celui de la variante (décidé le 2026-09-07).
		// Une variante ne porte souvent que son distinctif — « Grosse », « Petite », « Rouge » —
		// et deux décisions se prennent sur le nom seul : la pépinière, et le choix entre deux
		// cotations d'une même espèce. Le distinctif n'en dit rien, l'espèce ne les tranche pas.
		$nameFamily = self::getRecognitionName($eProduct);

		// La pépinière se décide sur le nom le plus complet, et ce verdict **déplace** : il choisit
		// le scope de l'index, pas un simple filtre. Une variante « Basilic » sous « Plant de
		// basilic » cessait donc d'être cherchée dans la récolte pour l'être dans la pépinière,
		// et c'est le but même de la décision — c'est le rattachement d'un plant à la cotation du
		// légume qu'on vient corriger, pas seulement une reconnaissance manquante.
		$nursery = self::isNursery($nameFamily, $eProduct['unit']->notEmpty() ? $eProduct['unit']['singular'] : NULL);

		$plantReferenceId = $eProduct['plant']->empty() ? NULL : ($plants[$eProduct['plant']['id']] ?? NULL);

		// Le nom nu d'abord, celui de la famille en second recours : à scope égal, l'ordre ne peut
		// qu'ajouter. Préfixer d'emblée retirerait son égalité à une variante dont le nom est déjà
		// la graphie exacte, et les mots du contenant feraient tomber le garde-fou de la graphie
		// nue de getByWords().
		$named = FALSE;

		foreach(($nameFamily === $eProduct['name']) ? [$eProduct['name']] : [$eProduct['name'], $nameFamily] as $name) {

			// Le second choix est écarté ici et non dans getByWords() seul : le repli sur
			// l'espèce ne regarde pas le nom du produit, et « Aubergine déclassée »
			// rejoignait la cotation Aubergine par ce chemin-là, alias ou pas. Un prix de
			// déclassé tire la médiane vers le bas sans rien dire du marché.
			if(array_intersect(self::getWords($name), self::REJECT_WORDS) !== []) {
				return NULL;
			}

			$eQuotation = self::getByName($name, $nursery, $unitFqn);

			if($eQuotation === NULL and $plantReferenceId !== NULL) {

				// Les mots du nom avant l'espèce seule : « Courge Potimarron (kg) » désigne
				// le potimarron, et se rabattre sur l'espèce l'enverrait en diversification
				// ou nulle part. L'ordre va donc du plus précis au moins précis.
				$eQuotation = self::getByWords($eProduct, $plantReferenceId, $nursery, $unitFqn, $name);

			}

			if($eQuotation === NULL) {
				continue;
			}

			if(Product::acceptPlant($plantReferenceId, $eQuotation) === FALSE) {
				return NULL;
			}

			$eQuotationConvertible = self::keepConvertible($eQuotation, $unitFqn);

			if($eQuotationConvertible !== NULL) {
				return $eQuotationConvertible;
			}

			// Le nom a désigné une cotation, mais pas dans l'unité du produit. Le nom suivant peut
			// en désigner une autre qui convient — « Courge Butternut Grosse » là où « Grosse »
			// seul n'atteignait que la cotation au kilo. L'espèce, elle, reste fermée : c'est ce
			// que garantit keepConvertible(), qui préfère ne rien rattacher à rattacher à côté.
			$named = TRUE;

		}

		if($plantReferenceId === NULL or $named) {
			return NULL;
		}

		return self::keepConvertible(self::getByPlantReference($plantReferenceId, $nursery, $unitFqn), $unitFqn);

	}

	/**
	 * Le nom sous lequel un produit se désigne dans les relevés de prix, sa famille comprise.
	 *
	 * Le nom **nu**, sans la variété, contrairement à `Product::getName()` : elle pèse sur 9 085
	 * des 28 935 produits du périmètre et 3 788 rattachements, et l'ajouter changerait la
	 * reconnaissance de tous, pas seulement des variantes. Le préfixe de famille, lui, est celui
	 * de la fiche — un producteur lit le même produit ici et sur sa ligne de vente.
	 */
	public static function getRecognitionName(\product\Product $eProduct): string {
		return $eProduct->getNameWithPrincipal($eProduct['name']);
	}

	/**
	 * La cotation reconnue ne vaut que si l'unité du produit s'y ramène.
	 *
	 * Le garde-fou du dessus n'écarte que les unités **inconnues** de la table ;
	 * celui-ci écarte les unités connues mais d'une autre famille. `resolve()` rend
	 * la cotation dès qu'elle est seule candidate, sans regarder l'unité : une
	 * courgette à la pièce se rattachait donc à la cotation au kilo, où elle ne
	 * pesait sur aucun prix. Mesuré avant la règle : 2 117 rattachements « kg ←
	 * pièce » et 1 214 « kg ← botte ».
	 *
	 * Ne rien rattacher plutôt que rattacher à côté : la cotation à la bonne unité
	 * existe souvent (Carotte au kilo **et** à la botte), et c'est l'espèce seule
	 * qui ne suffit pas à trancher.
	 */
	private static function keepConvertible(?Quotation $eQuotation, ?string $unitFqn): ?Quotation {

		if($eQuotation === NULL) {
			return NULL;
		}

		if($unitFqn === NULL) {
			return NULL;
		}

		return SuggestionLib::isConvertible($unitFqn, $eQuotation['unit']['fqn']) ? $eQuotation : NULL;

	}

	/**
	 * `[id d'espèce => id d'espèce de référence]` des produits de `$eStructure`, lue dans la base de la structure.
	 */
	private static function getPlantReferences(\structure\Structure $eStructure, \Collection $cProduct): array {

		$cPlant = \structure\StructureLib::runByStructures(new \Collection([$eStructure]), fn(\structure\Structure $eStructure) => \plant\Plant::model()
			->select(['id', 'reference'])
			->whereStructure($eStructure)
			->whereId('IN', $cProduct->getColumnCollection('plant')->getIds())
			->whereReference('!=', NULL)
			->getCollection())[$eStructure['id']];

		$plants = [];

		foreach($cPlant as $ePlant) {
			$plants[$ePlant['id']] = $ePlant['reference']['id'];
		}

		return $plants;

	}

	private static function getScope(bool $nursery): string {
		return $nursery ? 'nursery' : 'harvest';
	}

	private static function getIndex(): array {

		if(self::$index !== NULL) {
			return self::$index;
		}

		// Le référentiel de base seul : une cotation ajoutée par un groupe se rattache
		// toujours à la main. Ses graphies n'ont pas été arbitrées contre l'ensemble du
		// référentiel, et les faire entrer dans l'index les imposerait à tout le monde.
		$cQuotation = Quotation::model()
			->select(['id', 'plant' => ['id', 'name'], 'name', 'sector' => ['sector'], 'aliases', 'unit' => ['id', 'fqn']])
			->whereCommunity(NULL)
			->whereStatus(Quotation::ACTIVE)
			->getCollection();

		$index = [
			'nursery' => ['aliases' => [], 'words' => [], 'plants' => []],
			'harvest' => ['aliases' => [], 'words' => [], 'plants' => []],
			// Toutes les espèces cotées, ambiguïtés comprises : cet index-ci dit
			// si l'espèce est au référentiel, pas si elle se devine.
			'plants' => [],
		];

		foreach($cQuotation as $eQuotation) {

			$scope = self::getScope($eQuotation['sector']['sector'] === Sector::NURSERY);

			$plantWords = self::getWords($eQuotation['plant']['name'] ?? '');

			foreach($eQuotation['aliases'] as $alias) {

				$key = self::normalize($alias);

				// Une graphie peut être revendiquée par plusieurs cotations : on les
				// garde toutes et c'est l'unité du produit qui tranchera (cf. resolve).
				$index[$scope]['aliases'][$key][$eQuotation['id']] = $eQuotation;

				$words = self::getWords($alias);

				if($words === []) {
					continue;
				}

				// Le même contenu, rangé par espèce et découpé en mots : c'est ce que
				// lit getByWords(). Rangé par espèce parce que le nom du produit ne
				// choisit qu'un type — l'espèce, elle, vient de la donnée structurée.
				sort($words);

				$wordKey = implode(' ', $words);
				$reference = $eQuotation['plant']['id'];

				$index[$scope]['words'][$reference][$wordKey]['words'] = $words;
				$index[$scope]['words'][$reference][$wordKey]['bare'] = (array_diff($words, $plantWords) === []);
				$index[$scope]['words'][$reference][$wordKey]['quotations'][$eQuotation['id']] = $eQuotation;

			}

			$plantId = $eQuotation['plant']['id'];
			$index['plants'][$plantId] = TRUE;
			$index[$scope]['plants'][$plantId][$eQuotation['id']] = $eQuotation;

		}

		self::$index = $index;

		return $index;

	}

	/**
	 * Pose le statut d'un couple produit-cotation, en créant la ligne au besoin.
	 *
	 * Une seule porte pour les trois statuts : l'unicité porte sur (produit,
	 * cotation), donc chaque appel est un upsert et jamais un doublon. Les
	 * références passent par `build()` comme partout ailleurs — c'est le chemin que
	 * l'API empruntera le jour où elle exposera les relevés de prix.
	 */
	public static function setProductStatus(\structure\Structure $eStructure, \product\Product $eProduct, Quotation $eQuotation, string $status): void {

		// `structure` dans la sélection : build() en a besoin plus bas pour vérifier
		// que le produit appartient bien à la structure du rattachement.
		$eQuotationProduct = Product::model()
			->select(['id', 'status', 'structure'])
			->whereStructure($eStructure)
			->whereProduct($eProduct)
			->whereQuotation($eQuotation)
			->get();

		if($eQuotationProduct->exists()) {

			if($eQuotationProduct['status'] !== $status) {

				// Accepter une ligne existante repasse par build(). Sans ça, un produit
				// écarté puis recoché reprenait sa place sans repasser par la règle
				// d'unité : c'est le seul chemin d'acceptation qui ne crée pas la ligne,
				// donc le seul qui contournait la validation.
				if($status === Product::ACCEPTED) {

					$eQuotationProduct['status'] = $status;

					$fw = new \FailWatch();

					$eQuotationProduct->build(['product', 'quotation'], [
						'product' => $eProduct['id'],
						'quotation' => $eQuotation['id'],
					]);

					if($fw->ok() === FALSE) {
						return;
					}

				}

				self::setStatus($eQuotationProduct, $status);

			}

			if($status === Product::REFUSED) {
				self::stopTrackingWithoutProduct($eStructure, $eQuotation);
			}

			return;

		}

		$eQuotationProduct = new Product([
			'structure' => $eStructure,
			'status' => $status,
		]);

		$fw = new \FailWatch();

		$eQuotationProduct->build(['product', 'quotation'], [
			'product' => $eProduct['id'],
			'quotation' => $eQuotation['id'],
		]);

		if($fw->ok() === FALSE) {
			return;
		}

		// La lecture ci-dessus et cette écriture ne sont pas atomiques, et le
		// rattachement automatique se rejoue à **chaque** arrivée sur l'écran de
		// saisie : deux chargements concurrents de la même page — un double tap sur
		// mobile suffit — voient tous les deux le produit non rattaché et l'insèrent
		// tous les deux. Le second tombait alors sur la contrainte d'unicité
		// (product, quotation) et sortait en exception à l'écran, sur une page que le
		// producteur n'avait fait qu'ouvrir.
		//
		// Le doublon n'est pas une erreur ici : la ligne voulue existe, elle vient
		// d'être posée par l'autre requête. On la relit pour aligner son statut, ce
		// que la branche du dessus aurait fait si elle l'avait vue.
		try {
			ProductLib::create($eQuotationProduct);
		}
		catch(\DuplicateException) {
			self::alignConcurrentStatus($eProduct, $eQuotation, $status);
		}

	}

	/**
	 * La ligne qu'une requête concurrente vient de poser : on aligne son statut.
	 *
	 * Relue sur (product, quotation) **et rien d'autre** : c'est la clé d'unicité,
	 * donc la seule lecture qui trouve à coup sûr ce que l'INSERT a heurté.
	 * Rappeler setProductStatus() paraissait plus simple, mais sa lecture filtre
	 * aussi sur la structure — sur une ligne dont la colonne `structure` dirait
	 * autre chose, elle ne trouverait rien, tenterait un INSERT, prendrait le même
	 * doublon, et la récursion ne s'arrêterait jamais.
	 */
	private static function alignConcurrentStatus(\product\Product $eProduct, Quotation $eQuotation, string $status): void {

		$eQuotationProduct = Product::model()
			->select(['id', 'status'])
			->whereProduct($eProduct)
			->whereQuotation($eQuotation)
			->get();

		if($eQuotationProduct->exists() === FALSE) {
			return;
		}

		if($eQuotationProduct['status'] !== $status) {
			self::setStatus($eQuotationProduct, $status);
		}

	}

	/**
	 * Retirer le dernier produit coupe le suivi automatique.
	 *
	 * Un automatisme allumé sur une source vide ne s'exécuterait jamais : le prix
	 * cesserait de se mettre à jour sans que rien à l'écran ne le dise, et
	 * l'interrupteur continuerait d'affirmer le contraire.
	 */
	private static function stopTrackingWithoutProduct(\structure\Structure $eStructure, Quotation $eQuotation): void {

		// Compter les lignes ne suffit pas : un produit dont l'unité ne se ramène pas
		// à celle de la cotation ne pèse sur aucun prix, et l'automatisme tournerait
		// sur une source vide sans que rien ne le dise. C'est la même question que
		// se pose l'affichage, donc la même réponse — d'où l'appel partagé.
		$cQuotationProduct = Product::model()
			// `singular` en plus de `fqn` : getUnitFqn() reconnaît au libellé les unités
			// qu'une structure s'est créées, qui n'ont pas de fqn.
			->select(['id', 'product' => ['id', 'unit' => ['id', 'fqn', 'singular']]])
			->whereStructure($eStructure)
			->whereQuotation($eQuotation)
			->whereStatus(Product::ACCEPTED)
			->getCollection();

		foreach($cQuotationProduct as $eQuotationProduct) {

			if(SuggestionLib::isConvertible(SuggestionLib::getUnitFqn($eQuotationProduct['product']['unit']), $eQuotation['unit']['fqn'])) {
				return;
			}

		}

		TrackingLib::setTracked($eStructure, $eQuotation, FALSE);

	}

	/**
	 * Retire un produit des relevés de prix, quel que soit le statut de son rattachement.
	 *
	 * Appelée depuis \product\ProductLib::delete(), qui selon les cas supprime la
	 * ligne ou la passe en DELETED : les deux valent disparition du catalogue, donc
	 * disparition des relevés de prix. On supprime au lieu d'écrire REFUSED — REFUSED
	 * mémorise un choix de l'utilisateur sur un produit qui existe encore, et il n'y
	 * a plus rien à ne pas reproposer.
	 */
	public static function detachProduct(\product\Product $eProduct): int {

		$cQuotationProduct = Product::model()
			->select(['id', 'structure', 'quotation' => ['id', 'unit' => ['id', 'fqn']]])
			->whereProduct($eProduct)
			->getCollection();

		foreach($cQuotationProduct as $eQuotationProduct) {

			ProductLib::delete($eQuotationProduct);

			// Même règle que sur un détachement à la main : la cotation qui perd son
			// dernier produit perd son automatisme.
			self::stopTrackingWithoutProduct($eQuotationProduct['structure'], $eQuotationProduct['quotation']);

		}

		return $cQuotationProduct->count();

	}

	/**
	 * ⚠️ ProductCrud::update() attend des **noms** de propriétés et lit leurs valeurs
	 * sur l'élément — d'où l'affectation avant l'appel, et non un tableau de valeurs
	 * qui serait accepté sans rien écrire.
	 */
	private static function setStatus(Product $eQuotationProduct, string $status): void {

		$eQuotationProduct['status'] = $status;
		$eQuotationProduct['updatedAt'] = new \Sql('NOW()');

		ProductLib::update($eQuotationProduct, ['status', 'updatedAt']);

	}

	/**
	 * Vide l'index. À appeler après avoir écrit dans le référentiel.
	 *
	 * Sans appelant aujourd'hui, et ce n'est pas un oubli : l'écriture du
	 * référentiel et le rattachement vivent dans deux scripts distincts, donc dans
	 * deux processus, et l'index n'a jamais le temps de vieillir. Un script qui
	 * ferait les deux d'affilée devrait appeler ceci entre les deux — l'index est
	 * mémoïsé, et sans purge le rattachement se ferait contre l'état d'avant, sans
	 * une ligne d'erreur.
	 */

	public static function resetIndex(): void {
		self::$index = NULL;
	}

	/**
	 * La forme normalisée d'un libellé : c'est elle qui sert de clé.
	 *
	 * Doit rester identique à celle qui a produit les graphies stockées, sans
	 * quoi l'index ne reconnaît plus rien.
	 */
	public static function normalize(string $value): string {
		return implode(' ', self::getWords($value));
	}

	/**
	 * Les mots signifiants d'un libellé : minuscules, sans accent, sans
	 * ponctuation, sans les lettres isolées.
	 */
	public static function getWords(string $value): array {

		// toFqn() plutôt qu'une table de caractères écrite à la main : elle passe par
		// ICU, donc elle ne rate aucun alphabet. Une table couvrant le français seul
		// coupait « Jalapeño » en « jalape » et transformait « rāve » en « ve » — un
		// autre mot, qui pouvait aller se rattacher à une autre cotation.
		$words = array_filter(
			explode(' ', toFqn($value, ' ')),
			fn($word) => mb_strlen($word) > 1
		);

		return array_values(array_unique($words));

	}

	/**
	 * Les cotations où la structure `$eStructure` a posé un prix au particulier, par id de cotation,
	 * pour la cascade des prix des paniers (`toolbox\CompositionLib::getPrices()`) : l'espèce et
	 * l'unité de la cotation, les déclarations avec leur période (`suggestions`) et les prix du
	 * catalogue rattaché à la mercuriale (`catalog`), que le schéma donne pour le prix déclaré quand la
	 * structure n'a rien saisi.
	 *
	 * Les cotations sans espèce et celles des plants (`Sector::NURSERY`) sont écartées : « Plant de
	 * laitue » porte l'espèce Laitue et la pièce, au prix d'un plant et non d'une salade.
	 */
	public static function getPricedByStructure(\structure\Structure $eStructure): array {

		$quotationSelection = ['plant', 'unit', 'sector' => ['sector']];

		$cSuggestion = Suggestion::model()
			->select(['id', 'quotation' => $quotationSelection, 'startsAt', 'endsAt', 'price'])
			->whereStructure($eStructure)
			->whereType(Suggestion::PRIVATE)
			->getCollection();

		$cProduct = Product::model()
			->select(['quotation' => $quotationSelection, 'catalogPricePrivate'])
			->whereStructure($eStructure)
			->whereStatus(Product::ACCEPTED)
			->whereCatalogPricePrivate('!=', NULL)
			->getCollection();

		$quotations = [];

		$add = function(Quotation $eQuotation) use(&$quotations): bool {

			if(
				$eQuotation['plant']->empty() or
				$eQuotation['sector']['sector'] === Sector::NURSERY
			) {
				return FALSE;
			}

			$quotations[$eQuotation['id']] ??= [
				'plant' => $eQuotation['plant'],
				'unit' => $eQuotation['unit'],
				'suggestions' => [],
				'catalog' => [],
			];

			return TRUE;

		};

		foreach($cSuggestion as $eSuggestion) {

			if($add($eSuggestion['quotation'])) {
				$quotations[$eSuggestion['quotation']['id']]['suggestions'][] = [
					'id' => $eSuggestion['id'],
					'startsAt' => $eSuggestion['startsAt'],
					'endsAt' => $eSuggestion['endsAt'],
					'price' => (float)$eSuggestion['price'],
				];
			}

		}

		foreach($cProduct as $eProduct) {

			if($add($eProduct['quotation'])) {
				$quotations[$eProduct['quotation']['id']]['catalog'][] = (float)$eProduct['catalogPricePrivate'];
			}

		}

		return $quotations;

	}

	/**
	 * Les mois où une espèce est de saison, selon la mercuriale : `[id d'espèce => [mois]]`.
	 *
	 * Une espèce peut porter plusieurs cotations (une par unité, par exemple) : leurs saisons
	 * s'additionnent, puisqu'il suffit qu'une seule forme soit de saison pour que l'espèce le soit.
	 * Une saison vide vaut toute l'année, comme dans `ReferenceLib` : l'espèce sort alors du tableau,
	 * où l'absence veut dire « jamais hors saison ».
	 */
	public static function getSeasonMonthsByPlant(): array {

		$cQuotation = Quotation::model()
			->select(['plant', 'seasonMonths'])
			->wherePlant('!=', NULL)
			->getCollection();

		$seasons = [];
		$yearRound = [];

		foreach($cQuotation as $eQuotation) {

			$plantId = $eQuotation['plant']['id'];
			$months = (array)$eQuotation['seasonMonths'];

			if($months === []) {
				$yearRound[$plantId] = TRUE;
			} else {
				$seasons[$plantId] = array_merge($seasons[$plantId] ?? [], $months);
			}

		}

		return array_diff_key($seasons, $yearRound);

	}

}
?>
