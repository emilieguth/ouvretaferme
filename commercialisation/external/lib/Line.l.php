<?php
namespace external;

class LineLib extends LineCrud {

	/**
	 * Ce qu'une ligne lit de son unité : le type et le fqn pour la compatibilité avec un produit
	 * (`MappingLib::isCompatible()`), les noms pour l'afficher.
	 */
	const UNIT_SELECTION = ['fqn', 'type', 'singular', 'plural', 'short'];

	/**
	 * Un prix unitaire lu plus de trois fois au-dessus ou en dessous de son prix habituel désigne une
	 * quantité mal lue (0,76 € le kg d'échalote pour 6 €), quand un prix de saison reste dans ces bornes.
	 */
	const PRICE_GAP_MAX = 3;

	/**
	 * Les rapports importés dont le prix habituel se tire, les plus récents.
	 */
	const PRICES_DOCUMENTS = 10;

	/**
	 * Les propriétés d'une ligne que l'écran de vérification construit : sa correction (c2) et son ajout
	 * (« Ajouter un article », R-08) par défaut, son produit (`product`) ou son passage en article sans
	 * produit (`free`) pour l'association (F1), ou sa seule TVA (`vat`, `updateVat()`).
	 */
	// `free` à la création seulement : l'article qui comble l'écart naît sans produit, comme ceux de la lecture
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['label', 'number', 'quantity', 'unit', 'amountIncludingVat', 'vatAmount', 'free'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {

		return match($origin) {
			NULL => ['label', 'number', 'quantity', 'unit', 'amountIncludingVat', 'vatAmount'],
			'product' => ['product'],
			'free' => ['free'],
			'vat' => ['vatAmount'],
		};

	}

	public static function getByDocument(Document $eDocument): \Collection {
		return self::getByDocuments(new \Collection([$eDocument['id'] => $eDocument]))[$eDocument['id']];
	}

	/**
	 * La ligne telle que le contrôle du document la compte (`DocumentLib::getControl()`), relue comme
	 * l'écran la lit : sa TVA calculée au taux de son produit, ou du produit suggéré, quand elle ne
	 * l'imprime pas (`DocumentLib::getLinesVatProduct()`), et ce taux dans `rateProduct`. C'est la TVA
	 * que « Modifier la ligne » montre, et celle à laquelle `update()` compare la TVA postée.
	 */
	public static function getControlled(\structure\Structure $eStructure, Document $eDocument, Line $e): Line {

		$cLine = self::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine->is($e));

		$suggestions = MappingLib::getSuggestions($eStructure, $cLine);

		return DocumentLib::getLinesVatProduct($eStructure, $eDocument, $cLine, $suggestions)->first();

	}

	/**
	 * Les lignes de chaque document, indexées par leur position, en une requête quel que soit le nombre
	 * de documents. Une ligne associée à un produit désactivé ou
	 * supprimé depuis se lit à associer (R-13, CL-34) : `product` vide, et le produit dans
	 * `eProductDisabled` pour que l'écran le nomme. Le produit reste en base sur la ligne, qui le
	 * retrouve s'il est réactivé avant l'import ; importée sans lui, la ligne ne touche pas à la
	 * correspondance (`MappingLib::saveByLines()`).
	 */
	public static function getByDocuments(\Collection $cDocument): \Collection {

		$cLine = Line::model()
			->select(Line::getSelection() + [
				'unit' => self::UNIT_SELECTION,
				'product' => ['name', 'variety', 'frozen', 'variants', 'status', 'profile', 'vignette', 'vat', 'organic', 'qualities', 'privatePrice', 'privatePriceInitial', 'privatePriceSteps', 'unit' => ['fqn', 'type', 'singular', 'short']],
			])
			->whereDocument('IN', $cDocument)
			->sort(['position' => SORT_ASC])
			->getCollection();

		$documents = [];
		$cLineByDocument = new \Collection();

		foreach($cDocument as $eDocument) {
			$documents[$eDocument['id']] = $eDocument;
			$cLineByDocument[$eDocument['id']] = new \Collection();
		}

		foreach($cLine as $eLine) {

			$eDocument = $documents[$eLine['document']['id']];

			$eLine['document'] = $eDocument;

			// Le produit des frais de livraison porte un statut spécial et non désactivé
			// (`MappingLib::applyProducts()`)
			if(
				$eLine['product']->notEmpty() and
				$eLine['product']['status'] !== \product\Product::ACTIVE and (
					$eLine->isShipping() === FALSE or
					$eLine->acceptProfile($eLine['product']) === FALSE
				)
			) {
				$eLine['eProductDisabled'] = $eLine['product'];
				$eLine['product'] = new \product\Product();
			} else {
				$eLine['eProductDisabled'] = new \product\Product();
			}

			$cLineByDocument[$eDocument['id']][$eLine['position']] = $eLine;

		}

		MappingLib::fillIncompatible($cLine);

		return $cLineByDocument;

	}

	public static function getNumberOrder(Line $eLine, \product\Product $eProduct): ?float {

		if($eLine['quantitySale'] !== NULL) {
			return $eLine['quantitySale'];
		}

		return self::getNumberRead($eLine, $eProduct);

	}

	public static function getNumberRead(Line $eLine, \product\Product $eProduct): ?float {

		if($eLine['quantity'] === NULL) {
			return NULL;
		}

		$eUnitProduct = $eProduct['unit'];

		if(
			$eLine['unit']->notEmpty() and
			$eUnitProduct->notEmpty()
		) {

			$conversion = \product\UnitLib::getConversion($eLine['unit'], $eUnitProduct);

			if($conversion !== NULL) {
				return round($eLine['quantity'] * ($eLine['packaging'] ?? 1.0) * $conversion, 3);
			}

		}

		// Une ligne dont le montant lu fait le prix de l'article (`Line::isAmountPricing()`), celle d'un état de
		// dépôt-vente ou d'un relevé de ventes : sans unité imprimée, sa quantité se lit dans celle du produit
		// (décidé le 2026-11-11), quand celle d'un bon de commande au prix du catalogue ne dit pas seule ce qui
		// est commandé
		if(
			$eUnitProduct->empty() or
			Line::isPiece($eUnitProduct) or
			($eLine['unit']->empty() and $eLine->isAmountPricing())
		) {
			return $eLine['quantity'];
		}

		return NULL;

	}

	/**
	 * La ligne qu'ouvre « Ajouter un article » (R-08). Le formulaire propose le numéro d'article sur une
	 * ligne qui en porte un ou sur un ticket de balance, donc la ligne neuve dit qu'elle n'en a pas.
	 */
	public static function getCreateElement(Document $eDocument): Line {

		return new Line([
			'document' => $eDocument,
			'number' => NULL,
			'unit' => new \product\Unit()
		]);

	}

	/**
	 * L'article qui comble le manque du document à son total, proposé sous l'écart quand la lecture n'a
	 * pas pu le compléter seule (`ReadLib::getLinesRemainder()`). Sa TVA reprend celle qui manque quand
	 * le document en imprime une, et reste à saisir sinon : la deviner la fausserait.
	 */
	public static function fillRemainder(Line $eLine): void {

		$eDocument = $eLine['document'];

		if($eDocument['amountIncludingVat'] === NULL) {
			return;
		}

		$cLine = self::getByDocument($eDocument);

		// L'adresse s'ouvre aussi à la main sur un document en excédent, et la TVA des lignes, calculée ligne à
		// ligne, peut dépasser de quelques centimes celle qui est imprimée : un reste négatif s'y propose à 0
		$eLine['quantity'] = 1.0;
		$eLine['amountIncludingVat'] = max(0.0, round($eDocument['amountIncludingVat'] - $cLine->sum('amountIncludingVat'), 2));
		$eLine['vatAmount'] = ($eDocument['vat'] === NULL) ? NULL : max(0.0, round($eDocument['vat'] - $cLine->sum('vatAmount'), 2));

	}

	/**
	 * Range chaque ligne dans le groupe de l'écran de vérification qui dit ce qui lui reste à faire
	 * (Q), posé dans `state` :
	 * - `error` : la TVA lue ne désigne aucun taux (R-22), ou le produit associé ne se vend plus dans
	 *   l'unité de la ligne (R-16) ; la ligne se corrige ou s'associe ailleurs avant l'import ;
	 * - `todo` : ni produit ni « sans produit », et rien à suggérer ;
	 * - `suggested` : à associer, avec une suggestion dans `eProductSuggested` (R-14) ;
	 * - `done` : associée à un produit, ou article sans produit ;
	 * - `deducted` : une ligne de rapport Z que les tickets déjà importés retirent à zéro, et qui
	 *   n'entre pas dans la vente (`DocumentLib::getControl()`, `positionsDeducted`).
	 * `rateUnknown` dit d'une ligne que sa TVA ne désigne aucun taux, `rateApparent` porte le taux imprimé
	 * d'une ligne en erreur de TVA, que sa raison cite, et
	 * `vatUnprinted` dit d'une ligne en erreur qu'elle n'imprime pas sa TVA et n'a pas de produit qui la
	 * donne. La TVA de chaque ligne est celle du contrôle, qui calcule celle que la ligne n'imprime pas
	 * (`DocumentLib::getLinesVatProduct()`).
	 * `rate` et les montants de `fillExcludingVat()` montrent la ligne d'un document imprimé hors taxes
	 * comme il l'imprime (R-45).
	 * `figures` porte les chiffres de la ligne dont la lecture fait douter, que l'écran marque pour que
	 * l'utilisateur les corrige s'il le faut (décidé le 2026-10-13) : `quantity` pour un article pesé lu
	 * sans quantité (`weight`), dont la quantité est le nombre de passages imprimé par la balance
	 * (`passages`, levé quand le prix du produit redonne le montant, décidé le 2026-11-04) ou dont le
	 * prix unitaire s'écarte de son prix habituel (`price`, avec les deux prix),
	 * `quantity` aussi pour une quantité qui ne se compte pas dans l'unité du produit (`unit`,
	 * `getFigureUnit()`), `number` pour le numéro qui recule (`numbers`, avec le numéro qui le précède), `amount`
	 * pour le « Divers » que la lecture a ajouté (`remainder`). Rend le nombre de lignes de chaque groupe,
	 * que l'écran compte dans ses titres et dans son cadenas.
	 *
	 * @param \product\Product[] $suggestions celles de `MappingLib::getSuggestions()`
	 * @param float[] $pricesUsual ceux de `getPricesUsualByDocument()`
	 * @return int[]
	 */
	public static function fillStates(\Collection $cLine, array $control, array $suggestions, array $pricesUsual = []): array {

		$states = ['error' => 0, 'todo' => 0, 'suggested' => 0, 'done' => 0, 'deducted' => 0];

		foreach($cLine as $eLine) {
			$eLine['vatAmount'] = $control['cLine'][$eLine['position']]['vatAmount'];
		}

		self::fillExcludingVat($cLine);

		foreach($cLine as $eLine) {

			$position = $eLine['position'];

			$eLine['eProductSuggested'] = $suggestions[$position] ?? new \product\Product();
			$eLine['unitIncompatible'] = (
				$eLine['product']->notEmpty() and
				$eLine->acceptProduct($eLine['product']) === FALSE
			);
			$eLine['rateUnknown'] = in_array($position, $control['rateUnknown'], TRUE);
			$eLine['vatUnprinted'] = ($eLine['rateUnknown'] and DocumentLib::isVatUnprinted($eLine));
			$eLine['rateApparent'] = ($eLine['rateUnknown'] and $eLine['vatUnprinted'] === FALSE) ? DocumentLib::getRateApparent($eLine) : NULL;
			$eLine['rate'] = $control['rates'][$position];
			$eLine['figures'] = self::getFigures($eLine, $control['doubts'], $pricesUsual);

			if($eLine['rateUnknown'] or $eLine['unitIncompatible']) {
				$eLine['state'] = 'error';
			} else if($eLine['product']->notEmpty() or $eLine['free']) {
				$eLine['state'] = 'done';
			} else if(in_array($position, $control['positionsDeducted'], TRUE)) {
				$eLine['state'] = 'deducted';
			} else if($eLine['eProductSuggested']->notEmpty()) {
				$eLine['state'] = 'suggested';
			} else {
				$eLine['state'] = 'todo';
			}

			$eLine['quantityMissing'] = ($eLine['state'] !== 'todo' and in_array($position, $control['quantityMissing'], TRUE));

			$states[$eLine['state']]++;

		}

		return $states;

	}

	private static function getFigures(Line $eLine, array $doubts, array $pricesUsual): array {

		$figures = [];
		$figureUnit = self::getFigureUnit($eLine);

		if(array_key_exists('weight', $doubts) and DocumentLib::isWeightless($eLine, $eLine['eProductSuggested'])) {
			$figures['quantity'] = ['doubt' => 'weight'];
		} else if($figureUnit !== NULL) {
			$figures['quantity'] = $figureUnit;
		} else if(
			$eLine['quantityPassages'] and
			self::isPassagesPriced($eLine) === FALSE
		) {
			$figures['quantity'] = ['doubt' => 'passages'];
		} else {

			$priceRead = self::getPrice($eLine);
			$priceUsual = $pricesUsual[self::getPriceKey($eLine)] ?? NULL;

			if(
				$priceRead !== NULL and
				$priceUsual !== NULL and
				($priceRead > $priceUsual * self::PRICE_GAP_MAX or $priceRead < $priceUsual / self::PRICE_GAP_MAX)
			) {
				$figures['quantity'] = ['doubt' => 'price'];
			}

		}

		if(array_key_exists('numbers', $doubts) and $doubts['numbers']['position'] === $eLine['position']) {
			$figures['number'] = ['doubt' => 'numbers', 'previous' => $doubts['numbers']['from']];
		}

		if(array_key_exists('remainder', $doubts) and DocumentLib::isRemainder($eLine)) {
			$figures['amount'] = ['doubt' => 'remainder'];
		}

		return $figures;

	}

	/**
	 * Le doute d'une quantité qui ne se compte pas dans l'unité du produit, associé ou à défaut suggéré,
	 * quand celui-ci se vend en nombre entier (pièce, botte, barquette) : « 8,484 » de mesclun au kg sur
	 * un état de dépôt-vente qui n'imprime pas son unité, vers un Mesclun à la pièce. La vente
	 * porterait sinon 8,484 pièces sans rien en dire (décidé le 2026-11-13, sans retenir l'import). Une
	 * ligne de commande qui imprime une unité de poids ou de volume, que rien ne convertit en pièces, en
	 * doute aussi, même à un nombre entier de kilos, tant que la quantité vendue n'est pas saisie ; pas
	 * « 9 × 580 g », dont l'unité est celle du contenu et la quantité un nombre de pots. `number` est la
	 * quantité que la vente prendrait, NULL quand le doute vient de l'unité imprimée. Rend NULL quand la
	 * quantité ne fait pas douter.
	 */
	private static function getFigureUnit(Line $eLine): ?array {

		$eProduct = $eLine['product']->notEmpty() ? $eLine['product'] : $eLine['eProductSuggested'];

		if(self::isCounted($eLine, $eProduct) === FALSE) {
			return NULL;
		}

		$number = $eLine->isOrder() ? self::getNumberOrder($eLine, $eProduct) : $eLine['quantity'];

		if($number !== NULL and $number !== round($number)) {
			return ['doubt' => 'unit', 'product' => $eProduct, 'number' => $number];
		}

		if(
			$eLine['quantitySale'] === NULL and
			self::isUnitUnconverted($eLine, $eProduct)
		) {
			return ['doubt' => 'unit', 'product' => $eProduct, 'number' => NULL];
		}

		return NULL;

	}

	/**
	 * Dit d'une ligne de commande que sa quantité lue ne se compte pas dans l'unité du produit, que la
	 * quantité vendue soit saisie ou non : le doute de `getFigureUnit()` avant la saisie. Le montant lu
	 * est alors celui de la quantité saisie, et non le produit d'un prix unitaire lu dans une autre unité
	 * (décidé le 2026-11-13).
	 */
	public static function isReadUncounted(Line $eLine, \product\Product $eProduct): bool {

		if(self::isCounted($eLine, $eProduct) === FALSE) {
			return FALSE;
		}

		$numberRead = self::getNumberRead($eLine, $eProduct);

		return (
			($numberRead !== NULL and $numberRead !== round($numberRead)) or
			self::isUnitUnconverted($eLine, $eProduct)
		);

	}

	/**
	 * Un produit qui se vend en nombre entier, pour une ligne qui n'est pas sans produit.
	 */
	private static function isCounted(Line $eLine, \product\Product $eProduct): bool {

		if(
			$eLine['free'] or
			$eProduct->empty() or
			$eProduct['unit']->empty() or
			$eProduct['unit']['type'] !== \product\Unit::INTEGER
		) {
			return FALSE;
		}

		// Un produit qui ne va pas avec l'unité de la ligne met déjà la ligne en erreur, qui le dit (R-16)
		return $eLine->acceptProduct($eProduct);

	}

	/**
	 * Une ligne de commande qui imprime une unité que rien ne convertit dans celle du produit, hors
	 * contenu imprimé (« 9 × 580 g »).
	 */
	private static function isUnitUnconverted(Line $eLine, \product\Product $eProduct): bool {

		return (
			$eLine->isOrder() and
			$eLine['packaging'] === NULL and
			$eLine['unit']->notEmpty() and
			Line::isPiece($eLine['unit']) === FALSE and
			\product\UnitLib::getConversion($eLine['unit'], $eProduct['unit']) === NULL
		);

	}

	/**
	 * Le produit dont le prix dit si les passages d'une ligne sont ses pièces : l'associé, à défaut le
	 * suggéré, vide quand il n'a pas de prix particulier.
	 */
	private static function getProductPriced(Line $eLine): \product\Product {

		$eProduct = $eLine['product']->notEmpty() ? $eLine['product'] : $eLine['eProductSuggested'];

		if(
			$eProduct->empty() or
			$eProduct['privatePrice'] === NULL
		) {
			return new \product\Product();
		}

		return $eProduct;

	}

	/**
	 * Les passages sont les pièces vendues quand ils redonnent au centime le montant lu au prix
	 * particulier du produit, palier compris, comme le prendrait l'article d'une vente
	 * (`\selling\Item::getPriceStepsUnitPrice()`). Ce prix et le montant lu sont tous deux TTC (R-20).
	 * Le montant se compare sans son signe : la quantité d'une ligne de retour est lue positive et son
	 * montant négatif. Sans produit à prix particulier, rien ne dit que les passages sont des pièces, et
	 * un montant nul ne le dit pas non plus : un prix nul le redonne pour toute quantité.
	 */
	private static function isPassagesPriced(Line $eLine): bool {

		$eProduct = self::getProductPriced($eLine);

		if($eProduct->empty()) {
			return FALSE;
		}

		$eItem = new \selling\Item([
			'priceSteps' => $eProduct['privatePriceSteps'],
			'unitPrice' => $eProduct['privatePrice'],
			'unitPriceInitial' => $eProduct['privatePriceInitial'],
		]);

		return (
			$eLine['amountIncludingVat'] !== NULL and
			$eLine['amountIncludingVat'] !== 0.0 and
			round($eLine['quantity'] * $eItem->getPriceStepsUnitPrice($eLine['quantity']), 2) === abs($eLine['amountIncludingVat'])
		);

	}

	/**
	 * Le prix unitaire habituel de chaque article d'un rapport de balance : la médiane de son prix TTC sur
	 * les dix derniers rapports importés de la même balance, par numéro d'article et par unité. Un numéro
	 * n'a de sens que sur sa balance, et un rapport lu mais pas importé n'a été vérifié par personne. Les
	 * rapports se lisent avant leurs lignes, MySQL refusant un `LIMIT` dans un `IN (sous-requête)`.
	 *
	 * @return float[] indexés par `getPriceKey()`
	 */
	public static function getPricesUsualByDocument(Document $eDocument, \Collection $cLine): array {

		$numbers = array_values(array_unique(array_filter($cLine->getColumn('number'), fn(?string $number) => $number !== NULL)));

		if(
			$eDocument['type'] !== Document::BALANCE or
			$eDocument['scale'] === NULL or
			$numbers === []
		) {
			return [];
		}

		$cDocument = Document::model()
			->select('id')
			->whereType(Document::BALANCE)
			->whereStatus(Document::IMPORTED)
			->whereScale($eDocument['scale'])
			->whereId('!=', $eDocument['id'])
			->sort(['documentDate' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(0, self::PRICES_DOCUMENTS);

		if($cDocument->empty()) {
			return [];
		}

		$cLineUsual = Line::model()
			->select(['number', 'unit', 'quantity', 'amountIncludingVat'])
			->whereDocument('IN', $cDocument)
			->whereNumber('IN', $numbers)
			->getCollection();

		$prices = [];

		foreach($cLineUsual as $eLineUsual) {

			$price = self::getPrice($eLineUsual);

			if($price !== NULL) {
				$prices[self::getPriceKey($eLineUsual)][] = $price;
			}

		}

		return array_map(fn(array $values) => self::getMedian($values), $prices);

	}

	private static function getPrice(Line $eLine): ?float {

		if($eLine['amountIncludingVat'] === NULL or $eLine['quantity'] <= 0.0) {
			return NULL;
		}

		return $eLine['amountIncludingVat'] / $eLine['quantity'];

	}

	private static function getPriceKey(Line $eLine): string {
		return $eLine['number'].' '.($eLine['unit']->empty() ? '' : $eLine['unit']['id']);
	}

	private static function getMedian(array $values): float {

		sort($values);
		$middle = intdiv(count($values), 2);

		return (count($values) % 2 === 1) ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;

	}

	/**
	 * Pose `amountExcludingVat` et `unitPriceExcludingVat`, qui montrent la ligne d'un document imprimé
	 * hors taxes comme il l'imprime (R-45), avant comme après l'import. Le montant TTC reste celui qui
	 * fait foi (R-20) ; une ligne de commande qui n'imprime que son HT (`amountExcludingVatPrinted`) n'a
	 * pas d'autre montant.
	 */
	public static function fillExcludingVat(\Collection $cLine): void {

		foreach($cLine as $eLine) {

			if($eLine['amountIncludingVat'] === NULL and $eLine['amountExcludingVatPrinted'] !== NULL) {
				$eLine['amountExcludingVat'] = $eLine['amountExcludingVatPrinted'];
				$eLine['unitPriceExcludingVat'] = ($eLine['quantity'] > 0.0) ? round($eLine['amountExcludingVat'] / $eLine['quantity'], 2) : NULL;
				continue;
			}

			if($eLine['amountIncludingVat'] === NULL or $eLine['vatAmount'] === NULL) {
				$eLine['amountExcludingVat'] = NULL;
				$eLine['unitPriceExcludingVat'] = NULL;
				continue;
			}

			$eLine['amountExcludingVat'] = round($eLine['amountIncludingVat'] - $eLine['vatAmount'], 2);
			$eLine['unitPriceExcludingVat'] = ($eLine['quantity'] > 0.0) ? round($eLine['amountExcludingVat'] / $eLine['quantity'], 2) : NULL;

		}

	}

	/**
	 * Le prix unitaire d'une ligne de commande ou de feuille, que son tableau montre avant le produit : le prix
	 * TTC lu tant que la ligne n'a pas de produit, puis le même prix ramené HT au taux du produit, celui que
	 * l'import donne à l'article (un prix saisi sur la ligne ou celui du catalogue restent dans le tableau de la
	 * vente). Sans montant lu, la ligne n'a pas de prix, et sa roue ne propose pas d'en faire un
	 * article sans produit (`Line::acceptFree()`) ; un produit sans taux connu n'en donne pas non plus.
	 * `unitPriceTaxes` reste NULL pour une structure sans TVA, comme `Sale::getTaxes()`.
	 */
	public static function fillUnitPrice(\structure\Structure $eStructure, \Collection $cLine): void {

		foreach($cLine as $eLine) {

			$eLine['unitPriceShown'] = NULL;
			$eLine['unitPriceTaxes'] = NULL;

			if($eLine['amountIncludingVat'] === NULL or $eLine['quantity'] === NULL or $eLine['quantity'] <= 0.0) {
				continue;
			}

			$unitPrice = $eLine['amountIncludingVat'] / $eLine['quantity'];

			if($eLine['product']->empty()) {
				$eLine['unitPriceShown'] = round($unitPrice, 2);
				$eLine['unitPriceTaxes'] = $eStructure->hasVat() ? \selling\Sale::INCLUDING : NULL;
				continue;
			}

			$vat = ($eLine['product']['profile'] === \product\Product::SHIPPING) ?
				$eStructure->conf(\selling\Configuration::class)['defaultVatShipping'] :
				$eLine['product']['vat'];

			$rate = ($vat === NULL) ? NULL : \product\ProductSetting::getVatRate($eStructure, $vat);

			if($rate === NULL) {
				continue;
			}

			$eLine['unitPriceShown'] = round($unitPrice / (1 + $rate / 100), 2);
			$eLine['unitPriceTaxes'] = $eStructure->hasVat() ? \selling\Sale::EXCLUDING : NULL;

		}

	}

	/**
	 * Une ligne ajoutée à la main (R-08) se range après les lignes lues, et reste à associer comme
	 * elles. Les lignes lues gardent la position de la lecture (`createCollection()`).
	 */
	public static function create(Line $e): void {

		$e->expects(['document']);

		// Deux « Ajouter un article » lancés ensemble prendraient la même position, et `getByDocument()`, qui
		// indexe les lignes par position, en perdrait une. Le ticket verrouillé les fait passer l'un après
		// l'autre ; le verrou est la première lecture de la transaction, donc le maximum se lit après lui
		// et voit la ligne du premier
		Line::model()->beginTransaction();

			$eDocument = self::lockDocument($e);

			$e['position'] = Line::model()
				->whereDocument($e['document'])
				->getValue(new \Sql('IFNULL(MAX(position) + 1, 0)', 'int'));

			parent::create($e);

			self::shareVat($eDocument);

		Line::model()->commit();

		self::synchronizeRegister($e);

	}

	/**
	 * Une correction qui porte un montant ou la TVA rejoue la répartition de la TVA déduite
	 * (`shareVat()`) ; l'association à un produit n'en porte aucun et s'écrit seule. Le formulaire
	 * reposte toujours la TVA qu'il a montrée, celle du contrôle (`getControlled()`) : reprise telle
	 * quelle, elle laisse la ligne déduite et ne s'écrit pas, pour que la TVA calculée au taux du
	 * produit continue de suivre le produit et le montant. Différente, elle devient celle de la ligne,
	 * que ni la répartition ni le calcul ne touchent plus, et sur un document hors taxes qui porte une
	 * TVA, elle garde le HT imprimé et fait monter le TTC, sauf si le TTC a été tapé avec elle. Vidée,
	 * elle revient au calcul : la ligne redevient déduite, et la répartition ou le taux du produit lui
	 * rendent sa TVA. Associer un produit ne la rend pas au calcul (décidé le 2026-11-10).
	 */
	public static function update(Line $e, array $properties): void {

		if(array_intersect($properties, ['amountIncludingVat', 'vatAmount']) === []) {

			$properties = self::prepareQuantity($e, $properties);

			parent::update($e, $properties);

			if(array_intersect($properties, \selling\ExternalRegisterLib::FINGERPRINT) !== []) {
				self::synchronizeRegister($e);
			}

			return;

		}

		Line::model()->beginTransaction();

			$eDocument = self::lockDocument($e);

			$properties = self::prepareQuantity($e, $properties);

			if(in_array('vatAmount', $properties) and $e['vatAmount'] === NULL and $eDocument->isOrder() === FALSE) {

				// Le formulaire montre le TTC, et `shareVat()` relit le HT d'un document hors taxes par la TVA
				// en base : sans la TVA montrée retirée ici, le HT de la ligne prendrait l'ancienne TVA. Sans TVA
				// au document, le montant posté est celui que le contrôle rapproche du total lu, comme plus bas
				if(
					$eDocument['taxes'] === Document::EXCLUDING and
					$eDocument['vat'] !== NULL
				) {
					$e['amountIncludingVat'] = round($e['amountIncludingVat'] - self::getControlled(\structure\Structure::getConnected(), $eDocument, $e)['vatAmount'], 2);
					$properties = array_values(array_unique([...$properties, 'amountIncludingVat']));
				}

				$e['vatAmount'] = 0.0;
				$e['vatDeduced'] = TRUE;
				$properties[] = 'vatDeduced';

			} else if(in_array('vatAmount', $properties)) {

				$eLineControlled = self::getControlled(\structure\Structure::getConnected(), $eDocument, $e);

				if($eLineControlled['vatDeduced']) {

					if($eLineControlled['vatAmount'] === $e['vatAmount']) {
						$properties = array_values(array_diff($properties, ['vatAmount']));
					} else {
						$e['vatDeduced'] = FALSE;
						$properties[] = 'vatDeduced';
					}

				}

				// Un document hors taxes imprime le HT de la ligne, et le formulaire reposte le TTC qu'il montrait
				// avec l'ancienne TVA : une TVA saisie garde ce HT et fait monter le TTC. Le contrôle rapproche la
				// somme des TTC du total lu (`DocumentLib::getControl()`), qui ne compte la TVA que si le document
				// en porte une : sans elle, faire monter le TTC bloquerait l'import, et le montant posté reste tel
				// quel. Un TTC tapé avec la TVA est celui de l'utilisateur, et reste aussi
				if(
					$eDocument['taxes'] === Document::EXCLUDING and
					$eDocument['vat'] !== NULL and
					$eLineControlled['vatAmount'] !== $e['vatAmount'] and
					$eLineControlled['amountIncludingVat'] === $e['amountIncludingVat']
				) {
					$e['amountIncludingVat'] = round($e['amountIncludingVat'] - $eLineControlled['vatAmount'] + $e['vatAmount'], 2);
					$properties = array_values(array_unique([...$properties, 'amountIncludingVat']));
				}

			}

			parent::update($e, $properties);

			self::shareVat($eDocument);

		Line::model()->commit();

		if(array_intersect($properties, \selling\ExternalRegisterLib::FINGERPRINT) !== []) {
			self::synchronizeRegister($e);
		}

	}

	/**
	 * La TVA saisie sur une ligne sans produit d'une feuille importée par adhérent, dont le montant ne bouge
	 * pas. Vidée, elle redevient celle que la feuille n'imprime pas, et 0 est un taux nul : `update()`, qui
	 * lit l'un et l'autre autrement sur une commande, donnerait 0 % à toutes les ventes de la feuille.
	 */
	public static function updateVat(Line $e): void {

		$e['vatDeduced'] = ($e['vatAmount'] === NULL);
		$e['vatAmount'] ??= 0.0;

		parent::update($e, ['vatAmount', 'vatDeduced']);

	}

	/**
	 * La ligne d'un adhérent reçoit le produit de la ligne de la feuille, ou l'absence de produit avec le taux
	 * de TVA que cette ligne désigne (`$rate`, NULL pour une ligne associée, qui prend le taux du produit) :
	 * le montant de TVA de la feuille est celui de tous ses adhérents. Écrite sans `update()`, qui verrouille
	 * le document et relit ses suggestions à chaque ligne, jusqu'à `ReadAmapjLib::MEMBERS_ARTICLES_MAX` fois par import.
	 */
	public static function writeMember(Line $e, Line $eLineSheet, ?float $rate): void {

		$e['product'] = $eLineSheet['product'];
		$e['free'] = $eLineSheet['free'];

		$properties = ['product', 'free'];

		if($rate !== NULL) {
			$e['vatRate'] = $rate;
			$e['vatAmount'] = ReadLib::getVatFromRate($e['amountIncludingVat'], $rate, Document::INCLUDING);
			$properties = [...$properties, 'vatRate', 'vatAmount'];
		}

		parent::update($e, $properties);

	}

	/**
	 * Une quantité corrigée n'est plus le nombre de passages imprimé par la balance : la ligne perd son
	 * doute (`quantityPassages`), et avec lui l'attente du poids d'un produit pesé. Le formulaire reposte
	 * toujours la quantité, et une quantité reprise telle quelle garde le doute.
	 */
	private static function prepareQuantity(Line $e, array $properties): array {

		if(in_array('quantity', $properties) === FALSE) {
			return $properties;
		}

		$eLineSaved = Line::model()
			->select(['quantity', 'quantityPassages'])
			->whereId($e['id'])
			->get();

		if($eLineSaved['quantityPassages'] and $eLineSaved['quantity'] !== $e['quantity']) {
			$e['quantityPassages'] = FALSE;
			$properties[] = 'quantityPassages';
		}

		return $properties;

	}

	public static function delete(Line $e): void {

		$e->expects(['document']);

		Line::model()->beginTransaction();

			$eDocument = self::lockDocument($e);

			parent::delete($e);

			self::shareVat($eDocument);

		Line::model()->commit();

		self::synchronizeRegister($e);

	}

	/**
	 * Une ligne ajoutée, retirée ou corrigée dans ce que le registre en garde change la comparaison avec
	 * la lecture (`ExternalRegisterLib::getFingerprints()`). L'association à un produit n'y entre pas.
	 */
	private static function synchronizeRegister(Line $e): void {

		$e->expects(['document']);

		\selling\ExternalRegisterLib::synchronizeDocument(\structure\Structure::getConnected(), $e['document']['id']);

	}

	/**
	 * Le document de la ligne, verrouillé avec ce que la répartition et `getControlled()` lisent. C'est
	 * la première lecture de la transaction de chaque écriture d'une ligne, comme dans l'import
	 * (`ImportLib::import()`) : deux
	 * transactions qui verrouillent le document avant ses lignes ne s'attendent jamais en croix.
	 */
	private static function lockDocument(Line $e): Document {

		return Document::model()
			->select(['id', 'type', 'taxes', 'vat', 'vatRates'])
			->whereId($e['document'])
			->getForUpdate();

	}

	/**
	 * Rejoue sur les lignes en base la TVA que la lecture a déduite (`ReadLib::shareVat()`), pour que la
	 * somme des lignes retombe sur la ventilation imprimée après une ligne supprimée, ajoutée ou corrigée.
	 * Le montant qui ne bouge pas est celui que le document imprime par ligne : le TTC d'un document TTC,
	 * le HT d'un document hors taxes, dont le TTC suit alors la TVA répartie (R-45). Seules les lignes dont
	 * la TVA change s'écrivent, et par le CRUD du module : `update()` rejouerait la répartition.
	 */
	private static function shareVat(Document $eDocument): void {

		$cLine = Line::model()
			->select(['id', 'amountIncludingVat', 'vatAmount', 'vatRate', 'vatDeduced'])
			->whereDocument($eDocument)
			->sort(['position' => SORT_ASC])
			->getCollection(index: 'id');

		if($cLine->find(fn(Line $eLine) => $eLine['vatDeduced'])->empty()) {
			return;
		}

		$excluding = ($eDocument['taxes'] === Document::EXCLUDING);

		$lines = [];

		foreach($cLine as $eLine) {
			$lines[$eLine['id']] = [
				'amount' => $excluding ? round($eLine['amountIncludingVat'] - $eLine['vatAmount'], 2) : $eLine['amountIncludingVat'],
				'vat' => $eLine['vatDeduced'] ? NULL : $eLine['vatAmount'],
				'rate' => $eLine['vatRate'],
			];
		}

		$lines = ReadLib::shareVat($lines, $eDocument['taxes'], $eDocument['vatRates'] ?? []);

		foreach($cLine as $eLine) {

			$line = $lines[$eLine['id']];

			if($eLine['vatDeduced'] === FALSE or $line['vat'] === $eLine['vatAmount']) {
				continue;
			}

			$eLine['vatAmount'] = $line['vat'];

			if($excluding) {
				$eLine['amountIncludingVat'] = round($line['amount'] + $line['vat'], 2);
				parent::update($eLine, ['vatAmount', 'amountIncludingVat']);
			} else {
				parent::update($eLine, ['vatAmount']);
			}

		}

	}

	/**
	 * Associe la ligne à son produit, ou en fait un article sans produit : l'un efface l'autre (R-15).
	 * `$origin` est le geste, celui de `getPropertiesUpdate()` dont `$e` porte la propriété construite :
	 * l'autre propriété est celle que la ligne avait, et c'est elle qu'il faut effacer, quelle qu'elle
	 * soit (une ligne sans produit qu'on associe garde `free` vrai jusqu'ici). Le prix saisi sur une ligne
	 * de commande l'était pour le produit d'avant, la ligne repart du prix du client, et la quantité vendue,
	 * saisie dans l'unité de ce produit, repart de la quantité lue.
	 */
	public static function associate(Line $e, string $origin): void {

		match($origin) {
			'product' => $e['free'] = FALSE,
			'free' => $e['product'] = new \product\Product(),
		};

		$e['unitPrice'] = NULL;
		$e['quantitySale'] = NULL;

		self::update($e, ['product', 'free', 'unitPrice', 'quantitySale']);

	}

	public static function updateSale(Line $e, \product\Product $eProductSuggested): void {

		$values = $e->extracts(['unitPrice', 'quantitySale']);

		Line::model()->beginTransaction();

			if($e['product']->empty() and $eProductSuggested->notEmpty()) {
				$e['product'] = $eProductSuggested;
				self::associate($e, 'product');
			}

			$e->merge($values);

			self::update($e, ['unitPrice', 'quantitySale']);

		Line::model()->commit();

	}

	/**
	 * Crée le produit depuis la ligne et l'y associe aussitôt (R-17), dans une seule transaction : un
	 * produit créé sans être associé laisserait la ligne à associer et un produit de plus à retrouver.
	 *
	 * `ProductLib::create()` refuse sans lever (une référence déjà prise) : la ligne ne s'écrit qu'après
	 * avoir vérifié qu'il a créé. Le produit créé passe ensuite par le même contrôle qu'un produit choisi
	 * (`Line::properties()`, profil et unité), qu'il ne peut contrôler qu'une fois en base ; refusé, la
	 * transaction défait le produit avec la ligne.
	 */
	public static function createProduct(Line $e, \product\Product $eProduct): void {

		$fw = new \FailWatch();

		\product\Product::model()->beginTransaction();

			\product\ProductLib::create($eProduct);

			$fw->validate(onKo: fn() => \product\Product::model()->rollBack());

			$e->build(self::getPropertiesUpdate('product'), ['product' => $eProduct['id']], new \PropertyList('update'));

			$fw->validate(onKo: fn() => \product\Product::model()->rollBack());

			self::associate($e, 'product');

		\product\Product::model()->commit();

	}

	/**
	 * Pré-remplit le produit à créer depuis la ligne (R-17) : son libellé nettoyé de ce qui n'est pas le
	 * produit (`prepareProductName()`), l'unité de la ligne ou celle qu'une commande laisse déduire
	 * (`getProductUnit()`), le prix particulier qu'elle a payé à l'unité, et le taux de TVA qu'elle a
	 * encaissé, quand il désigne un taux de la structure. Le reste suit le profil choisi, comme toute
	 * création. Une ligne de retour, à montant négatif, ne donne pas de prix.
	 */
	public static function prepareProduct(Line $e, \product\Product $eProduct): void {

		self::prepareProductName($e, $eProduct);

		$eProduct['unit'] = $e->isOrder() ? self::getProductUnit($e, $eProduct) : $e['unit'];

		if($e['amountIncludingVat'] > 0 and $e['quantity'] > 0) {
			$eProduct['privatePrice'] = round($e['amountIncludingVat'] / $e['quantity'], 2);
		}

		$vat = DocumentLib::getVat($eProduct['structure'], $e);

		if($vat !== NULL) {
			$eProduct['vat'] = $vat;
		}

	}

	/**
	 * Le nom du produit à créer, tiré du libellé imprimé :
	 * - la mention « bio » en sort et coche le label du produit ;
	 * - ce qui la suit en fin de libellé en sort aussi quand il la suit sur au moins trois libellés du
	 *   document : un magasin qui imprime « AUBERGINE BIO <producteur> » y nomme le producteur, pas le
	 *   produit. Un dernier mot seulement répété ne suffit pas : « Vrac », « Rave » ou « 20g » finissent
	 *   plusieurs libellés d'un même ticket et nomment bien le produit ;
	 * - sur une commande, l'unité qui finit le libellé (« au kg », « pièce ») en sort, `getProductUnit()`
	 *   la lisant ;
	 * - un libellé imprimé en capitales passe en minuscules, sauf sa première lettre, même quand un mot y est
	 *   en minuscules (« PERSIL bouquet ») ; un mot qui mêle les deux (« Pommes de terre ») dit un libellé déjà
	 *   écrit, laissé tel quel.
	 */
	private static function prepareProductName(Line $e, \product\Product $eProduct): void {

		$name = $e['label'];

		$organicTail = '/(?:^|\s)bio\s+(.+)$/iu';

		if(preg_match('/(?:^|\s)bio(?:\s|$)/iu', $name) === 1) {

			$eProduct['organic'] = \product\Product::YES;

			if(preg_match($organicTail, $name, $match) === 1) {

				$tail = MappingLib::normalize($match[1]);

				$labels = array_unique(Line::model()
					->select('label')
					->whereDocument($e['document'])
					->getColumn('label'));

				$labelsWithTail = array_filter($labels, fn(string $label) => (
					preg_match($organicTail, $label, $matchLabel) === 1 and
					MappingLib::normalize($matchLabel[1]) === $tail
				));

				if(count($labelsWithTail) >= 3) {
					$name = mb_substr($name, 0, mb_strlen($name) - mb_strlen($match[1]));
				}

			}

			$name = preg_replace('/(?:^|\s)bio(?=\s|$)/iu', ' ', $name);

		}

		if($e->isOrder()) {
			$name = preg_replace('/\s(?:au\s+)?(?:kg|pièces?)\s*$/iu', ' ', $name);
		}

		$name = trim(preg_replace('/\s+/u', ' ', $name));

		$words = explode(' ', $name);
		$wordsMixed = array_filter($words, fn(string $word) => preg_match('/\p{Lu}/u', $word) === 1 and preg_match('/\p{Ll}/u', $word) === 1);
		$wordsUpper = array_filter($words, fn(string $word) => preg_match('/\p{Lu}/u', $word) === 1);

		if($wordsMixed === [] and $wordsUpper !== []) {
			$name = mb_ucfirst(mb_strtolower($name));
		}

		$eProduct['name'] = $name;

	}

	/**
	 * L'unité du produit à créer depuis une ligne de commande, qui n'imprime souvent pas la sienne : un
	 * état de dépôt-vente donne la quantité et le montant, rarement l'unité.
	 * - une ligne au conditionnement (« 9 pots de 580 g ») compte des pièces, quelle que soit l'unité de
	 *   son contenu ;
	 * - une ligne qui porte son unité la garde ;
	 * - sinon le libellé la nomme (« au kg », « pièce », « botte », « barquette »), ou la quantité la
	 *   laisse déduire : une quantité non entière est pesée, une quantité entière comptée ;
	 * - sans quantité, le produit prend l'unité de son type, celle de la page de création
	 *   (`ProductLib::getDefaultUnit()`).
	 */
	private static function getProductUnit(Line $e, \product\Product $eProduct): \product\Unit {

		if($e['packaging'] !== NULL) {
			$fqn = 'one';
		} else if($e['unit']->notEmpty()) {
			return $e['unit'];
		} else if(preg_match('/(?:^|\s)kg(?:\s|$)/iu', $e['label']) === 1) {
			$fqn = 'kg';
		} else if(preg_match('/(?:^|\s)pièces?(?:\s|$)/iu', $e['label']) === 1) {
			$fqn = 'one';
		} else if(preg_match('/(?:^|\s)bottes?(?:\s|$)/iu', $e['label']) === 1) {
			$fqn = 'bunch';
		} else if(preg_match('/(?:^|\s)barquettes?(?:\s|$)/iu', $e['label']) === 1) {
			$fqn = 'tray';
		} else if($e['quantity'] === NULL) {
			return \product\ProductLib::getDefaultUnit($eProduct['structure'], $eProduct['profile']);
		} else {
			$fqn = (round($e['quantity']) === $e['quantity']) ? 'one' : 'kg';
		}

		return \product\UnitLib::getOneByStructure($eProduct['structure'], $fqn);

	}

	public static function createCollection(Document $eDocument, \Collection $cLine): void {

		Line::model()->beginTransaction();

			foreach($cLine as $eLine) {

				$eLine['document'] = $eDocument;

				parent::create($eLine);

			}

		Line::model()->commit();

	}

	// Les lignes des adhérents d'une feuille AmapJ, effacées ensemble : aucune TVA n'y est à répartir
	public static function deleteByDocuments(\Collection $cDocument): void {

		Line::model()
			->whereDocument('IN', $cDocument)
			->delete();

	}

	public static function deleteByDocument(Document $eDocument): void {

		$cLine = Line::model()
			->select('id')
			->whereDocument($eDocument)
			->getCollection();

		Line::model()->beginTransaction();

			// Le document se vide : aucune ligne ne reste pour recevoir une TVA répartie
			foreach($cLine as $eLine) {
				parent::delete($eLine);
			}

		Line::model()->commit();

	}

}
?>
