<?php
namespace external;

/**
 * Les correspondances entre un article de balance (numéro et libellé) et un produit de la structure
 * (R-13 à R-19, R-37). Une correspondance retenue s'applique d'elle-même à la lecture d'un ticket ; une
 * ligne sans correspondance reçoit une suggestion, jamais une association silencieuse (R-14).
 */
class MappingLib extends MappingCrud {

	/**
	 * Les profils qu'aucune ligne de ticket ne reçoit : une balance pèse ou compte une marchandise,
	 * jamais une composition, un service ni des frais de livraison. Une facture, un bon de commande et une
	 * feuille AmapJ reçoivent les produits composés, la facture aussi les frais de livraison
	 * (`Document::getProfilesExcluded()`). La création depuis une ligne (c1) ne les propose sur aucun
	 * document.
	 */
	const PROFILES_EXCLUDED = [\product\Product::COMPOSITION, \product\Product::BASKET, \product\Product::SERVICE, \product\Product::SHIPPING];

	/**
	 * Applique aux lignes lues les correspondances retenues par la structure. Une correspondance dont
	 * l'unité ne va plus avec celle de la ligne ne s'applique pas : la ligne redevient à associer. Une
	 * correspondance vers un produit désactivé s'applique, et c'est la lecture des lignes qui la tient
	 * pour à associer tant que le produit le reste (`LineLib::getByDocument()`, R-13) : la ligne garde
	 * ainsi le produit à nommer, et le retrouve s'il est réactivé avant l'import. Une correspondance
	 * retenue sur une facture vers un profil que le document refuse (`Line::acceptProfile()`), des frais
	 * de livraison relus sur un ticket de balance au même libellé, ne s'applique pas, sans rien en dire.
	 */
	public static function apply(\Collection $cLine): void {

		$cMapping = self::getForLines($cLine);

		foreach($cLine as $eLine) {

			$key = self::getKey($eLine['number'], $eLine['label']);

			if(
				self::isMemorable($eLine) === FALSE or
				$cMapping->offsetExists($key) === FALSE
			) {
				continue;
			}

			$eMapping = $cMapping[$key];

			if($eMapping['product']->empty()) {
				$eLine['free'] = TRUE;
			} else if(
				$eLine->acceptProfile($eMapping['product']) and
				$eLine->acceptProduct($eMapping['product'])
			) {
				$eLine['product'] = $eMapping['product'];
			}

		}

	}

	/**
	 * Pose `eProductIncompatible` sur chaque ligne à associer dont la correspondance retenue vise un
	 * produit qui ne se vend plus dans son unité (R-16), pour que l'écran le nomme comme il nomme un
	 * produit désactivé (`eProductDisabled`). `apply()` l'a écartée sans rien écrire sur la ligne : seule
	 * la correspondance garde ce produit.
	 */
	public static function fillIncompatible(\Collection $cLine): void {

		$cMapping = self::getForLines($cLine);

		foreach($cLine as $eLine) {

			$eLine['eProductIncompatible'] = new \product\Product();

			$key = self::getKey($eLine['number'], $eLine['label']);

			if(
				self::isMemorable($eLine) and
				$eLine['product']->empty() and
				$eLine['free'] === FALSE and
				$eLine['eProductDisabled']->empty() and
				$cMapping->offsetExists($key) and
				$cMapping[$key]['product']->notEmpty() and
				$eLine->acceptProfile($cMapping[$key]['product']) and
				$eLine->acceptProduct($cMapping[$key]['product']) === FALSE
			) {
				$eLine['eProductIncompatible'] = $cMapping[$key]['product'];
			}

		}

	}

	/**
	 * Le nombre de lignes associées comme au ticket précédent : celles qui portent encore le choix de
	 * leur correspondance, produit ou « sans produit ». La correspondance ne s'écrit qu'à l'import
	 * (`saveByLines()`), donc une ligne associée sur ce ticket-ci, ou dont le choix a changé, ne s'y
	 * retrouve pas. `LineLib::fillStates()` a déjà rangé les lignes.
	 */
	public static function countKept(\Collection $cLine): int {

		$cMapping = self::getForLines($cLine);

		$kept = 0;

		foreach($cLine as $eLine) {

			$key = self::getKey($eLine['number'], $eLine['label']);

			if(
				self::isMemorable($eLine) and
				$eLine['state'] === 'done' and
				$cMapping->offsetExists($key) and
				(
					($eLine['free'] and $cMapping[$key]['product']->empty()) or
					($eLine['product']->notEmpty() and $cMapping[$key]['product']->is($eLine['product']))
				)
			) {
				$kept++;
			}

		}

		return $kept;

	}

	/**
	 * Une suggestion de produit pour chaque ligne à associer, indexée par la position de la ligne
	 * (R-14). Calculée à l'affichage, jamais enregistrée : la ligne ne porte un produit qu'une fois la
	 * suggestion confirmée. Un numéro connu sous un autre libellé (la touche a été reprogrammée)
	 * propose d'abord le produit de son ancienne correspondance (R-13), puis celui que la lecture
	 * d'un document OTHER a choisi (`productSuggested`), puis le produit actif dont le
	 * nom se retrouve le mieux dans le libellé, accents et casse ignorés (`getClosest()`). Un produit d'unité incompatible n'est
	 * jamais proposé (R-16).
	 *
	 * @return \product\Product[]
	 */
	public static function getSuggestions(\structure\Structure $eStructure, \Collection $cLine): array {

		$cLineOpen = $cLine->find(fn(Line $eLine) => $eLine['product']->empty() and $eLine['free'] === FALSE);

		if($cLineOpen->empty()) {
			return [];
		}

		// Les lignes d'un appel sont celles d'un même document
		$cProduct = self::getProducts($eStructure, $cLineOpen->first()['document']);

		$numbers = array_values(array_filter(array_unique($cLineOpen->getColumn('number')), fn(?string $number) => $number !== NULL));

		$cMappingNumber = ($numbers === []) ?
			new \Collection() :
			Mapping::model()
				->select(['number', 'product'])
				->whereNumber('IN', $numbers)
				->whereProduct('!=', NULL)
				->sort(['updatedAt' => SORT_DESC])
				->getCollection();

		$productsByNumber = [];

		foreach($cMappingNumber as $eMapping) {
			$productsByNumber[$eMapping['number']] ??= $eMapping['product']['id'];
		}

		$suggestions = [];

		foreach($cLineOpen as $eLine) {

			$productId = ($eLine['number'] === NULL) ? NULL : ($productsByNumber[$eLine['number']] ?? NULL);

			if(
				$productId !== NULL and
				$cProduct->offsetExists($productId) and
				$eLine->acceptProduct($cProduct[$productId])
			) {
				$eProductSuggested = $cProduct[$productId];
			} else if(
				$eLine['productSuggested']->notEmpty() and
				$cProduct->offsetExists($eLine['productSuggested']['id']) and
				$eLine->acceptProduct($cProduct[$eLine['productSuggested']['id']])
			) {
				$eProductSuggested = $cProduct[$eLine['productSuggested']['id']];
			} else {
				$eProductSuggested = self::getClosest($eLine, $cProduct);
			}

			if($eProductSuggested->notEmpty()) {
				$suggestions[$eLine['position']] = $eProductSuggested;
			}

		}

		return $suggestions;

	}

	/**
	 * Le produit compatible dont le nom se retrouve le mieux dans le libellé : chaque mot du nom doit
	 * figurer parmi ceux du libellé, au pluriel près, et le nom qui en partage le plus l'emporte.
	 * « Carotte » va à « Carotte Conservation », « Chou-fleur » à « Chou Fleur » mais pas à « Chou Rave ».
	 * Une ressemblance de caractères (`similar_text()`) se trompait sur l'exemple : « Chou Rave »
	 * rencontre « Chou-fleur » à 63 %, « Carotte Conservation » ne rencontre « Carotte » qu'à 52 %.
	 * Un mot long se retrouve aussi à une lettre près (`isWordRead()`), et à nombre de mots égal le nom
	 * retrouvé tel quel l'emporte sur celui qui ne l'est qu'à une lettre près.
	 */
	public static function getClosest(Line $eLine, \Collection $cProduct): \product\Product {

		$wordsLabel = self::getWords($eLine['label']);

		$eProductClosest = new \product\Product();
		$best = [0, 0];

		foreach($cProduct as $eProduct) {

			if($eLine->acceptProduct($eProduct) === FALSE) {
				continue;
			}

			$wordsProduct = self::getWords($eProduct->getName());

			if($wordsProduct === []) {
				continue;
			}

			$exact = count(array_intersect($wordsProduct, $wordsLabel));

			foreach(array_diff($wordsProduct, $wordsLabel) as $wordProduct) {
				if(array_filter($wordsLabel, fn(string $wordLabel) => self::isWordRead($wordProduct, $wordLabel)) === []) {
					continue 2;
				}
			}

			$score = [count($wordsProduct), $exact];

			if($score > $best) {
				$best = $score;
				$eProductClosest = $eProduct;
			}

		}

		return $eProductClosest;

	}

	/**
	 * Un mot de cinq lettres ou plus lu à une lettre près : « cornandre » ou « corandre » pour
	 * « coriandre », sur un ticket reçu le 10/10/2026. Un mot court se lit tel
	 * quel : à une lettre près, « rave » rencontrerait « rame » et « chou » « chau ». Un mot qui en
	 * prolonge un autre est un autre mot, pas une lecture manquée : « poirée » n'est pas « poire », ni
	 * « pommée » « pomme ».
	 */
	private static function isWordRead(string $wordProduct, string $wordLabel): bool {

		return (
			mb_strlen($wordProduct) >= 5 and
			mb_strlen($wordLabel) >= 5 and
			str_starts_with($wordProduct, $wordLabel) === FALSE and
			str_starts_with($wordLabel, $wordProduct) === FALSE and
			levenshtein($wordProduct, $wordLabel) <= 1
		);

	}

	/**
	 * Les mots d'un libellé normalisé, sans la marque du pluriel : « Courgettes » rencontre « Courgette ».
	 *
	 * @return string[]
	 */
	private static function getWords(string $label): array {

		$words = array_filter(explode(' ', self::normalize($label)), fn(string $word) => $word !== '');

		return array_values(array_unique(array_map(fn(string $word) => (mb_strlen($word) > 3) ? preg_replace('/[sx]$/u', '', $word) : $word, $words)));

	}

	/**
	 * Le produit d'une ligne se vend dans l'unité qu'elle imprime (R-16) :
	 * - une ligne sans unité reconnue va avec tout produit, et l'article prend l'unité du produit (R-55b) ;
	 * - une ligne à la pièce va avec tout produit qui se compte, pièce, botte, barquette, « x 250 g »,
	 *   ou sans unité : une balance imprime « pcs » pour une botte comme pour une barquette de 250 g, et
	 *   la quantité compte les barquettes dans les deux unités ;
	 * - une ligne au poids ou au volume ne va qu'avec un produit de la même unité, comparée par son fqn,
	 *   un produit au kilo pouvant porter l'unité commune `kg` ou celle de la structure. Le gramme n'est
	 *   pas proposé pour une ligne en kilos : il faudrait convertir la quantité, ce que ce lot ne fait pas ;
	 * - une unité propre à la structure (une heure, un « x 125 g » sans fqn de conversion) ne va
	 *   qu'avec elle-même.
	 */
	public static function isCompatible(\product\Unit $eUnit, \product\Product $eProduct): bool {

		if($eUnit->empty()) {
			return TRUE;
		}

		$eUnitProduct = $eProduct['unit'];

		if(Line::isPiece($eUnit)) {
			return ($eUnitProduct->empty() or $eUnitProduct['type'] === \product\Unit::INTEGER);
		}

		if($eUnitProduct->empty()) {
			return FALSE;
		}

		if($eUnit['fqn'] !== NULL) {
			return ($eUnitProduct['fqn'] === $eUnit['fqn']);
		}

		return ($eUnitProduct->is($eUnit));

	}

	/**
	 * Les produits qu'une ligne du document peut recevoir : vendables eux-mêmes (pas un produit à
	 * variantes, dont on vend les variantes), d'un profil que le document reçoit
	 * (`Document::getProfilesExcluded()`), et actifs. Le produit des frais de livraison fait exception à
	 * la dernière règle : il porte le statut spécial que la structure ne change pas
	 * (`ProductLib::createForStructure()`), et c'est lui que la vente reçoit.
	 */
	public static function applyProducts(\product\ProductModel $mProduct, \structure\Structure $eStructure, Document $eDocument): \product\ProductModel {

		$withShipping = $eDocument->acceptProfile(\product\Product::SHIPPING);

		return $mProduct
			->whereStructure($eStructure)
			->whereStatus(\product\Product::ACTIVE, if: $withShipping === FALSE)
			->or(
				fn() => $this->whereStatus(\product\Product::ACTIVE),
				fn() => $this->whereProfile(\product\Product::SHIPPING),
				if: $withShipping
			)
			->whereProfile('NOT IN', $eDocument->getProfilesExcluded())
			->whereVariants(0);

	}

	/**
	 * `$ids` borne la lecture à ces produits, pour vérifier un produit choisi sans relire toute la gamme.
	 */
	public static function getProducts(\structure\Structure $eStructure, Document $eDocument, ?array $ids = NULL): \Collection {

		return self::applyProducts(\product\Product::model(), $eStructure, $eDocument)
			->select([
				'id', 'name', 'variety', 'frozen', 'variants', 'status', 'profile', 'vignette', 'vat', 'organic', 'qualities',
				'privatePrice', 'privatePriceInitial', 'privatePriceSteps',
				'unit' => ['fqn', 'type', 'singular', 'short'],
			])
			->whereId('IN', $ids, if: $ids !== NULL)
			->getCollection(index: 'id');

	}

	/**
	 * La recherche de produit du panneau d'association (F1) : la recherche de toute la gamme
	 * (`ProductLib::getFromQuery()`), bornée aux produits qu'une ligne peut recevoir
	 * (`getProducts()`) et à ceux qui se vendent dans son unité (R-16, `isCompatible()`). L'unité ne
	 * se pose pas en `unitIds` : un produit au kilo porte l'unité commune `kg` ou une unité de la
	 * structure, et une ligne en pièces admet un produit sans unité, qu'aucune liste d'unités ne
	 * désigne. La recherche de la gamme n'a pas de limite, l'unité s'écarte donc après coup sans
	 * rien perdre.
	 *
	 * La recherche de la gamme ne lit que des produits actifs : le produit des frais de livraison, au
	 * statut spécial, s'ajoute à la fin quand le document le reçoit et que son nom contient la saisie,
	 * accents et casse ignorés (`normalize()`).
	 */
	public static function getFromQuery(\structure\Structure $eStructure, Line $eLine, string $query): \Collection {

		$eDocument = $eLine['document'];

		$cProduct = \product\ProductLib::getFromQuery($query, $eStructure, withComposition: $eDocument->acceptProfile(\product\Product::COMPOSITION));

		$cProductAllowed = $cProduct->empty() ? new \Collection() : self::getProducts($eStructure, $eDocument, $cProduct->getIds());

		$cProductFound = $cProduct->find(fn(\product\Product $eProduct) => (
			$cProductAllowed->offsetExists($eProduct['id']) and
			$eLine->acceptProduct($cProductAllowed[$eProduct['id']])
		));

		if($eDocument->acceptProfile(\product\Product::SHIPPING)) {

			$eProductShipping = self::applyProducts(\product\Product::model(), $eStructure, $eDocument)
				->select(\product\Product::getSelection())
				->whereProfile(\product\Product::SHIPPING)
				->get();

			if(
				$eProductShipping->notEmpty() and
				str_contains(self::normalize($eProductShipping->getName()), self::normalize($query)) and
				$eLine->acceptProduct($eProductShipping)
			) {
				$cProductFound[] = $eProductShipping;
			}

		}

		return $cProductFound;

	}

	/**
	 * Enregistre les associations des lignes importées, pour qu'elles s'appliquent aux imports suivants
	 * (R-13). Une ligne encore à associer n'enregistre rien. Ne réécrit jamais une vente déjà
	 * importée (R-18) : la correspondance ne sert qu'à la lecture suivante.
	 */
	public static function saveByLines(\Collection $cLine): void {

		$cMapping = self::getForLines($cLine);

		Mapping::model()->beginTransaction();

			foreach($cLine as $eLine) {

				if(
					self::isMemorable($eLine) === FALSE or
					($eLine['product']->empty() and $eLine['free'] === FALSE)
				) {
					continue;
				}

				$key = self::getKey($eLine['number'], $eLine['label']);

				if($cMapping->offsetExists($key)) {

					$eMapping = $cMapping[$key];

					if($eMapping['product']->is($eLine['product'])) {
						continue;
					}

					$eMapping['product'] = $eLine['product'];
					$eMapping['updatedAt'] = new \Sql('NOW()');

					self::update($eMapping, ['product', 'updatedAt']);

				} else {

					$eMapping = new Mapping([
						'number' => $eLine['number'] ?? '',
						'label' => $eLine['label'],
						'product' => $eLine['product'],
					]);

					self::create($eMapping);

					// Deux lignes du même ticket peuvent porter le même article : la seconde retrouve la première
					$cMapping[$key] = $eMapping;

				}

			}

		Mapping::model()->commit();

	}

	/**
	 * Les correspondances retenues pour les libellés des lignes, indexées par la clé de
	 * `getKey()`. Le libellé est comparé sous la collation `general`, comme l'unicité de la table, qui
	 * ignore la casse et les accents : la clé en PHP les ignore donc aussi.
	 */
	private static function getForLines(\Collection $cLine): \Collection {

		$labels = array_values(array_unique($cLine->getColumn('label')));

		if($labels === []) {
			return new \Collection();
		}

		$cMapping = Mapping::model()
			->select([
				'id', 'number', 'label', 'updatedAt',
				'product' => ['name', 'variety', 'frozen', 'variants', 'status', 'profile', 'vat', 'unit' => ['fqn', 'type', 'singular', 'short']],
			])
			->whereLabel('IN', $labels)
			->getCollection();

		$cMappingIndexed = new \Collection();

		foreach($cMapping as $eMapping) {
			$cMappingIndexed[self::getKey($eMapping['number'], $eMapping['label'])] = $eMapping;
		}

		return $cMappingIndexed;

	}

	/**
	 * Une ligne qui n'imprime ni numéro ni libellé ne désigne aucun article : la retenir rendrait son
	 * produit à tout article anonyme des tickets suivants. Numérotée, elle se reconnaît à son numéro.
	 */
	private static function isMemorable(Line $eLine): bool {

		return (
			$eLine['number'] !== NULL or
			$eLine['label'] !== new LineUi()->getLabelEmpty()
		);

	}

	private static function getKey(?string $number, string $label): string {

		return ($number ?? '').'|'.self::normalize($label);

	}

	/**
	 * Un libellé sans accents, en minuscules, aux espaces resserrés : « Chicoree  Frisee » et
	 * « Chicorée frisée » se rencontrent (R-14).
	 */
	public static function normalize(string $label): string {

		$label = \Normalizer::normalize($label, \Normalizer::FORM_D);
		$label = preg_replace('/\p{Mn}+/u', '', $label);
		$label = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $label);

		return trim(mb_strtolower($label));

	}

}
?>
