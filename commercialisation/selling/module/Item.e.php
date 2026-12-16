<?php
namespace selling;

class Item extends ItemElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'sale' => SaleElement::getSelection(),
			'customer' => ['name', 'type'],
			// Le pays et le code postal choisissent la grille de TVA que la vente recalculée relit (`ItemLib::update()`)
			'structure' => ['name', 'legalCountry', 'legalPostcode', 'version'],
			'unit' => \product\Unit::getSelection(),
			'product' => \product\ProductElement::getSelection() + [
				'unit' => \product\Unit::getSelection(),
				'variantOf' => ['name', 'priceMode', 'vignette', 'proAccountNumber', 'privateAccountNumber'],
			],
			'catalog' => fn($e) => \catalog\CatalogLib::ask($e['catalog'], $e['structure']),
			'accountNumber', 'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber'),
		];

	}

	public static function containsApproximate(\Collection $cItem) {
		return $cItem->contains(fn($eItem) => (
			$eItem['unit']->notEmpty() and
			$eItem['unit']['approximate']
		));
	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canSelling();

	}

	// Épinglé et non hérité : `canRead()` s'ouvre à tout compte connecté sur une ferme école
	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canWriteSelling();

	}

	public function calcPrice(): float {

		$this->expects(['unitPrice', 'number', 'packaging']);

		$price = $this['unitPrice'] * $this['number'];

		if($this['packaging']) {
			$price *= $this['packaging'];
		}

		return round($price, 2);

	}

	/**
	 * Le prix unitaire d'une ligne d'une vente professionnelle calculée hors taxes, quand la structure saisit
	 * ses prix pro toutes taxes comprises. Une vente calculée toutes taxes comprises se saisit déjà ainsi.
	 */
	public function isUnitPriceIncluding(): bool {

		$this->expects([
			'structure',
			'sale' => ['type', 'taxes', 'hasVat']
		]);

		return (
			$this['sale']['type'] === Sale::PRO and
			$this['sale']['taxes'] === Sale::EXCLUDING and
			$this['sale']['hasVat'] and
			$this['structure']->conf(\product\Configuration::class)->isProPriceIncluding()
		);

	}

	/**
	 * La valeur postée de `unitPriceInput` décide, le réglage ne fait que l'admettre, comme
	 * `product\Product::isProPriceInputIncluding()`. Un taux refusé ne permet aucune conversion.
	 */
	public function isUnitPriceInputIncluding(\PropertyList $l): bool {

		if(
			$l->isBuilt('unitPriceInput') === FALSE or
			$this['unitPriceInput'] !== \product\Configuration::INCLUDING or
			$this->isUnitPriceIncluding() === FALSE
		) {
			return FALSE;
		}

		$l->skipIfInvalid('vatRate');

		return TRUE;

	}

	/**
	 * Un prix unitaire hors taxes rendu toutes taxes comprises au taux de la ligne, accroché au centime saisi.
	 */
	public function calcUnitPriceIncludingVat(?float $unitPrice): ?float {

		$this->expects(['vatRate']);

		if($unitPrice === NULL) {
			return NULL;
		}

		return including_from_excluding_price($unitPrice, $this['vatRate']);

	}

	/**
	 * Un prix unitaire toutes taxes comprises rendu hors taxes au taux de la ligne, à la précision des prix enregistrés.
	 */
	public function calcUnitPriceExcludingVat(?float $unitPrice): ?float {

		$this->expects(['vatRate']);

		if($unitPrice === NULL) {
			return NULL;
		}

		return excluding_from_including($unitPrice, $this['vatRate'], precision: 4);

	}

	public function getUnitPriceIncludingVat(int $precision = 2): float {

		$this->expects(['netPriceIncludingVat', 'number', 'packaging', 'unitPrice', 'vatRate', 'sale' => ['taxes']]);

		$quantity = $this['number'] * ($this['packaging'] ?? 1.0);

		if($quantity === 0.0) {
			return match($this['sale']['taxes']) {
				Sale::EXCLUDING => round($this['unitPrice'] * (1 + $this['vatRate'] / 100), $precision),
				Sale::INCLUDING => round($this['unitPrice'], $precision),
			};
		}

		return round($this['netPriceIncludingVat'] / $quantity, $precision);

	}

	public function getUnitPriceExcludingVat(int $precision = 2): float {

		$this->expects(['netPriceExcludingVat', 'number', 'packaging', 'unitPrice', 'vatRate', 'sale' => ['taxes']]);

		$quantity = $this['number'] * ($this['packaging'] ?? 1.0);

		if($quantity === 0.0) {
			return match($this['sale']['taxes']) {
				Sale::EXCLUDING => round($this['unitPrice'], $precision),
				Sale::INCLUDING => round($this['unitPrice'] / (1 + $this['vatRate'] / 100), $precision),
			};
		}

		return round($this['netPriceExcludingVat'] / $quantity, $precision);

	}

	/**
	 * Le prix net d'une ligne de facture électronique (BT-146). Une vente calculée hors taxes écrit le prix
	 * enregistré, celui du PDF, à 4 décimales quand il a été saisi toutes taxes comprises, pourvu qu'il redonne
	 * au centime le montant de la ligne. Une remise sur la vente ou un montant tenu à la main l'en écartent, et
	 * le prix se déduit alors du montant, comme dans une vente calculée toutes taxes comprises. Un prix barré
	 * l'en écarte aussi : la remise de la ligne (BT-147) s'écrit au centime, et le prix net doit valoir le prix
	 * brut moins cette remise.
	 */
	public function getInvoiceUnitPriceExcludingVat(): float {

		$this->expects(['netPriceExcludingVat', 'number', 'packaging', 'unitPrice', 'unitPriceInitial', 'vatRate', 'sale' => ['taxes']]);

		$quantity = $this['number'] * ($this['packaging'] ?? 1.0);

		if(
			$this['sale']['taxes'] === Sale::EXCLUDING and
			$this['unitPriceInitial'] === NULL and
			round($this['unitPrice'] * $quantity, 2) === round($this['netPriceExcludingVat'], 2)
		) {
			return $this['unitPrice'];
		}

		return $this->getUnitPriceExcludingVat();

	}

	public function getUnitInitialPriceIncludingVat(int $precision = 2): float {

		$this->expects(['unitPriceInitial', 'vatRate', 'sale' => ['taxes']]);

		return match($this['sale']['taxes']) {
			Sale::EXCLUDING => round($this['unitPriceInitial'] * (1 + $this['vatRate'] / 100), $precision),
			Sale::INCLUDING => $this['unitPriceInitial'],
		};

	}

	/**
	 * Le prix barré d'une ligne de facture électronique (BT-148), arrondi comme le prix net (BT-146) qu'il
	 * accompagne : la remise (BT-147) s'en déduit au centime, et le prix brut moins la remise doit redonner le prix
	 * net (PEPPOL-EN16931-R046), ce qu'un prix barré à 4 décimales ne fait pas.
	 */
	public function getUnitInitialPriceExcludingVat(int $precision = 2): float {

		$this->expects(['unitPriceInitial', 'vatRate', 'sale' => ['taxes']]);

		return match($this['sale']['taxes']) {
			Sale::EXCLUDING => round($this['unitPriceInitial'], $precision),
			Sale::INCLUDING => round($this['unitPriceInitial'] / (1 + $this['vatRate'] / 100), $precision),
		};

	}

	public function acceptWrite(): bool {

		// Le contenu d'une livraison d'abonnement est celui de la souscription, qui en a fixé le prix
		if($this['sale']->isPass()) {
			return FALSE;
		}

		return $this->acceptWriteSale();

	}

	/**
	 * Ce que la vente permet d'écrire sur ses lignes, hors contenu fixé par un abonnement : la coche de préparation
	 * (`acceptUpdatePrepared()`) n'en change ni le contenu ni le prix.
	 */
	private function acceptWriteSale(): bool {

		$this->expects([
			'structure',
			'sale' => ['preparationStatus', 'invoice', 'overpaidAllocation']
		]);

		if($this['structure']->acceptWrite() === FALSE) {
			return FALSE;
		}

		if($this['sale']['invoice']->notEmpty()) {
			return FALSE;
		}

		// Le prix ne bouge plus sous un trop-perçu dont le choix est en comptabilité
		if($this['sale']->isOverpaidAllocationFrozen()) {
			return FALSE;
		}

		if($this->isShipping()) {
			return FALSE;
		}

		if($this['sale']->isComposition()) {
			return $this['sale']->acceptUpdateComposition();
		} else {
			return (
				in_array($this['sale']['preparationStatus'], [Sale::DRAFT, Sale::CONFIRMED, Sale::PREPARED])
			);
		}

	}

	public function acceptUpdate(): bool {

		if($this['sale']->isMarketSale()) {
			return FALSE;
		}

		return $this->acceptWrite();

	}

	/**
	 * Le produit qu'un panier personnalisé reçoit : un de ceux que la vente propose (`SaleLib::getForSale()`), sauf un
	 * produit composé.
	 */
	public function acceptIngredient(\product\Product $eProduct): bool {

		$this->expects(['structure', 'sale' => ['type']]);
		$eProduct->expects(['structure', 'status', 'variants', 'profile', 'private', 'pro']);

		return (
			$eProduct['structure']->is($this['structure']) and
			$eProduct['status'] === \product\Product::ACTIVE and
			$eProduct['variants'] === 0 and
			$eProduct[$this['sale']['type']] and
			$eProduct->isComposed() === FALSE
		);

	}

	/**
	 * Le contenu d'un panier se personnalise dans une vente ordinaire (`ItemLib::deleteIngredient()`), jamais en caisse,
	 * où l'on ne personnalise rien, ni dans une livraison d'abonnement, dont la souscription fixe le contenu.
	 */
	public function acceptCustomize(): bool {

		$this->expects(['composition', 'ingredientOf', 'number', 'sale' => ['profile']]);

		// Un panier rendu, à quantité négative, ne se compose pas
		return (
			$this['composition']->notEmpty() and
			$this['ingredientOf']->empty() and
			$this['number'] > 0 and
			$this['sale']->isSale() and
			$this->acceptUpdate()
		);

	}

	// Une livraison d'abonnement se prépare comme toute vente, son contenu reste verrouillé par `acceptWrite()`
	public function acceptUpdatePrepared(): bool {

		if($this['sale']->isMarketSale()) {
			return FALSE;
		}

		return $this->acceptWriteSale();

	}

	/**
	 * ⚠️ `SALE_MARKET` est admis depuis que le FEC d'un marché se calcule sur les ventes filles
	 * (`FecCashLib::generateMarketLines()`) : ce sont leurs articles qui portent le compte que
	 * l'import réclame, et les refuser ici ne laissait aucun moyen de le poser.
	 */
	// Au livre des recettes, toute vente va au compte de ventes : un compte propre à l'article n'y serait lu par personne.
	public function acceptUpdateAccounting(): bool {

		$this->expects(['structure', 'deliveredAt']);

		return $this['structure']->isCashReceipts($this['deliveredAt']) === FALSE;

	}

	public function acceptWriteAccounting(): bool {

		$this->expects([
			'sale' => ['profile']
		]);

		return in_array($this['sale']['profile'], [Sale::SALE, Sale::MARKET, Sale::SALE_MARKET]);

	}

	public function acceptDelete(): bool {

		$this->expects([
			'ingredientOf',
			'sale' => ['profile', 'preparationStatus']
		]);

		// Un ingrédient n'existe que sous sa ligne, qui le supprime avec elle (`ItemLib::deleteIngredients()`)
		if($this['ingredientOf']->notEmpty()) {
			return FALSE;
		}

		if(
			$this['sale']->isMarketSale() and
			$this['sale']['preparationStatus'] !== Sale::DRAFT
		) {
			return FALSE;
		}

		return $this->acceptWrite();

	}

	/**
	 * Le produit dont l'article tient ses comptes : la tête de famille quand il vend une variante,
	 * qui n'en porte jamais (`Product::VARIANT_FORBIDDEN`).
	 */
	public function getAccountProduct(): \product\Product {
		return self::getProductOfAccounts($this['product']);
	}

	private static function getProductOfAccounts(\product\Product $eProduct): \product\Product {

		$eProduct->expects(['variantOf']);

		$eProductAccount = $eProduct['variantOf']->notEmpty() ? $eProduct['variantOf'] : $eProduct;
		$eProductAccount->expects(['proAccountNumber', 'privateAccountNumber']);

		return $eProductAccount;

	}

	/**
	 * Le compte de l'article à l'export : le sien, celui de son produit, puis celui que la configuration de
	 * la structure donne au profil du produit. Le repli du pro sur le compte particulier vaut aux deux
	 * niveaux, le produit d'abord. Faute de tout cela, celui que l'exercice de la livraison donne d'office.
	 */
	public function getAccountNumber(): ?string {

		$this->expects(['accountNumber', 'type', 'structure', 'product']);

		if($this['accountNumber']) {
			return $this['accountNumber'];
		}

		if($this['product']->empty()) {
			return $this->getFinancialYearAccountNumber();
		}

		return $this->getProductAccountNumber($this['product']) ?? $this->getFinancialYearAccountNumber();

	}

	/**
	 * Le compte que `$eProduct` donne à l'article : celui de son produit de comptes (`getProductOfAccounts()`), puis
	 * celui que la configuration de la structure donne à son profil, le pro se repliant sur le compte particulier aux
	 * deux niveaux, le produit d'abord. `NULL` quand ni le produit ni son profil n'en ont.
	 */
	private function getProductAccountNumber(\product\Product $eProduct): ?string {

		$eProduct->expects(['profile']);

		$profileAccountNumber = $this['structure']->conf(\account\Configuration::class)['profileAccountNumber'][\product\Product::getAccountingProfile($eProduct['profile'])] ?? [];

		if($eProduct['profile'] === \product\Product::SHIPPING) {
			return $profileAccountNumber['privateAccountNumber'] ?? (string)\account\AccountSetting::PRODUCT_SHIPPING_ACCOUNT_CLASS;
		}

		$eProductAccount = self::getProductOfAccounts($eProduct);

		if($eProductAccount[$this['type'].'AccountNumber']) {
			return $eProductAccount[$this['type'].'AccountNumber'];
		}

		if($profileAccountNumber[$this['type'].'AccountNumber'] ?? NULL) {
			return $profileAccountNumber[$this['type'].'AccountNumber'];
		}

		return match($this['type']) {
			Item::PRO => $eProductAccount['privateAccountNumber'] ?: ($profileAccountNumber['privateAccountNumber'] ?? NULL),
			Item::PRIVATE => NULL,
		};

	}

	/**
	 * Ce que l'export écrit de l'article, `$amount`, réparti entre ses comptes : une liste de couples compte et montant,
	 * que `RatioTransactionLib` regroupe par compte. `$amount` est ce que l'appelant écrit, hors taxes ou toutes taxes
	 * comprises, et il donne le signe.
	 *
	 * L'article d'une souscription d'abonnement ou de l'un de ses avoirs porte, sous son taux, plusieurs produits du
	 * contenu (`\pass\PassLib::getAccountProducts()`) : chacun reçoit une part de `$amount` au prorata du hors taxes que
	 * la pièce lui donne, à quatre décimales, à son compte (`getProductAccountNumber()`) ou, faute de compte, à celui de
	 * l'article (`getAccountNumber()`). Les parts sont des poids, que `RatioTransactionLib` redresse au hors taxes du taux
	 * et arrondit au centime. Un produit à zéro n'ouvre pas de compte. Tout autre article, et celui d'un abonnement dont
	 * aucun produit n'a de montant sous ce taux, s'écrit en entier au compte de `getAccountNumber()`.
	 *
	 * @return list<array{0: ?string, 1: float}>
	 */
	public function getAccountShares(float $amount): array {

		$products = $this->isPass() ? \pass\PassLib::getAccountProducts($this) : [];
		$total = round(array_sum(array_column($products, 1)), 2);

		if($total === 0.0) {
			return [[$this->getAccountNumber(), $amount]];
		}

		$shares = [];

		foreach($products as [$eProduct, $productAmount]) {

			if((float)$productAmount === 0.0) {
				continue;
			}

			$shares[] = [$this->getContentAccountNumber($eProduct), round($amount * $productAmount / $total, 4)];

		}

		return $shares;

	}

	/**
	 * La part de `$amount` qu'une ligne de facture électronique désigne par le rang d'un produit du contenu d'abonnement
	 * (`\invoicing\Line::getItemRank()`) : la ligne entière au compte de ce produit. Un rang qu'aucun produit du taux de
	 * l'article ne porte, ou un article qui n'est pas d'abonnement, rendent les parts de l'article.
	 *
	 * @return list<array{0: ?string, 1: float}>
	 */
	public function getAccountSharesOfRank(int $rank, float $amount): array {

		$products = $this->isPass() ? \pass\PassLib::getAccountProducts($this) : [];

		if(array_key_exists($rank - 1, $products) === FALSE) {
			return $this->getAccountShares($amount);
		}

		return [[$this->getContentAccountNumber($products[$rank - 1][0]), $amount]];

	}

	/**
	 * Chaque part de l'article a-t-elle un compte (`getAccountShares()`) : ce que demandent les listes des articles sans
	 * compte et `Sale::hasAllAccounts()`.
	 */
	public function hasAccountNumber(): bool {
		return array_all($this->getAccountShares(1.0), fn(array $share) => $share[0] !== NULL);
	}

	/**
	 * L'article porte-t-il les produits d'un abonnement, qu'il ne vend pas lui-même : le produit de l'offre, de profil
	 * `PASS`, sur la souscription et ses avoirs. La branche se décide sur le profil et non sur l'ouverture du package
	 * (`\pass\PassSetting::isActive()`) : une structure qui en sort garde les comptes de ses abonnements.
	 */
	private function isPass(): bool {

		return (
			$this['product']->notEmpty() and
			$this['product']['profile'] === \product\Product::PASS
		);

	}

	/** Le compte d'un produit du contenu d'abonnement, ou celui de l'article quand ni le produit ni son profil n'en ont. */
	private function getContentAccountNumber(\product\Product $eProduct): ?string {

		if($eProduct->empty()) {
			return $this->getAccountNumber();
		}

		return $this->getProductAccountNumber($eProduct) ?? $this->getAccountNumber();

	}

	/**
	 * Le livre des recettes range toutes les ventes au même compte (`RatioTransactionLib::getAccountFromItem()`),
	 * qui n'a donc rien à paramétrer. En comptabilité, seul un abonnement reçoit un compte d'office, selon le plan
	 * (`AccountSetting::PRODUCT_PASS_CLASSES`). Le repli ne vaut que si l'on connaît l'exercice de la livraison : les
	 * exercices se lisent dans la base de la structure, que seule la structure connectée ouvre.
	 */
	private function getFinancialYearAccountNumber(): ?string {

		$this->expects(['deliveredAt']);

		if(
			\structure\Structure::isConnected($this['structure']) === FALSE or
			\structure\Structure::getConnected()->hasAccounting() === FALSE
		) {
			return NULL;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($this['deliveredAt'], new \Collection());

		if($eFinancialYear->empty()) {
			return NULL;
		}

		if($eFinancialYear->isCashReceipts()) {
			return (string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS;
		}

		if($this['product']->notEmpty() and $this['product']['profile'] === \product\Product::PASS) {
			return \account\AccountSetting::PRODUCT_PASS_CLASSES[$eFinancialYear['plan']];
		}

		return NULL;

	}

	/**
	 * Le prix appliqué à cette ligne vient-il d'un palier de remise sur volume, ou d'une remise saisie ?
	 *
	 * Même test que les deux moteurs javascript qui décident d'écrire ou non
	 * (`item.js:recalculateSteps()`, `merchant.js:applyPriceSteps()`) : le prix appliqué est-il
	 * celui du dernier palier que la quantité franchit.
	 */
	public function isPriceStepApplied(): bool {

		$this->expects(['priceSteps', 'unitPrice', 'unitPriceInitial', 'number']);

		if(
			$this['priceSteps'] === [] or
			$this['unitPriceInitial'] === NULL or
			$this['number'] === NULL
		) {
			return FALSE;
		}

		$price = NULL;

		foreach($this['priceSteps'] as $step) {

			if($this['number'] >= $step['from']) {
				$price = $step['price'];
			}

		}

		return (
			$price !== NULL and
			(float)$this['unitPrice'] === (float)$price
		);

	}

	/**
	 * La ligne de `$cItemSale` (lignes d'une vente de caisse, indexées par produit) que cet article du marché a vendue,
	 * vide s'il n'a rien vendu : celle de son produit, ou celle de son nom pour un article sans produit. La tuile de la
	 * caisse et son « +1 » lisent la même.
	 */
	public function getSoldIn(\Collection $cItemSale): Item {

		$this->expects(['product', 'name']);

		if($this['product']->notEmpty()) {
			return $cItemSale[$this['product']['id']] ?? new Item();
		} else {
			return $cItemSale->find(fn(Item $eItemTry) => $eItemTry['name'] === $this['name'], limit: 1, default: new Item());
		}

	}

	/**
	 * Le prix unitaire que cette ligne doit porter pour une quantité donnée, barème compris.
	 *
	 * Même règle que les deux moteurs javascript (`item.js:recalculateSteps()`,
	 * `merchant.js:applyPriceSteps()`) : le producteur l'emporte, et un prix qui n'est ni le prix de
	 * base ni l'un des paliers a été négocié à la main, donc il ne bouge pas.
	 */
	public function getPriceStepsUnitPrice(float $number): float {

		$this->expects(['priceSteps', 'unitPrice', 'unitPriceInitial']);

		$base = $this['unitPriceInitial'] ?? $this['unitPrice'];

		if($this['priceSteps'] === []) {
			return $this['unitPrice'];
		}

		$known = array_map(floatval(...), array_merge([$base], array_column($this['priceSteps'], 'price')));

		if(in_array((float)$this['unitPrice'], $known) === FALSE) {
			return $this['unitPrice'];
		}

		$price = $base;

		foreach($this['priceSteps'] as $step) {

			if($number >= $step['from']) {
				$price = $step['price'];
			}

		}

		return $price;

	}

	public function isShipping(): bool {
		return (
			$this['product']->notEmpty() and
			$this['product']['profile'] === \product\Product::SHIPPING
		);
	}

	/**
	 * La ligne reçoit la remise de sa vente : remisable, et vendue à un prix unitaire positif. Une consigne, rendue au
	 * client à un prix unitaire négatif, n'en reçoit jamais : la remise ferait payer plus au client ou lui rendrait
	 * moins. Le signe se lit sur le prix unitaire et non sur le montant, pour que la ligne d'un avoir, en quantité
	 * négative, reçoive la remise de la ligne qu'elle annule, et que l'avoir rende ce que la vente a coûté.
	 * Jumelle : `SellingMarketCalculation.isInDiscountBase()`.
	 */
	public function isInDiscountBase(): bool {

		$this->expects(['discountable']);

		if($this['discountable'] === FALSE) {
			return FALSE;
		}

		$this->expects(['unitPrice']);

		return ($this['unitPrice'] > 0);

	}

	public function fillFromSale(): self {

		$this->expects(['sale']);

		$eSale = $this['sale'];

		return $this->merge([
			'shop' => $eSale['shop'],
			'shopDate' => $eSale['shopDate'],
			'structure' => $eSale['structure'],
			'customer' => $eSale['customer']
		]);

	}

	/**
	 * Le compte suit l'article : celui du marché pour une vente qui le reprend (`ItemLib::prepareCreate()`),
	 * le sien pour une ligne de la vente recréée par `ItemLib::updateSaleCollection()`.
	 */
	public function fillFromItem(Item $eItem): self {

		return $this->merge([
			'product' => $eItem['product'],
			'accountNumber' => $eItem['accountNumber'],
			'name' => $eItem['name'],
			'nature' => $eItem['nature'],
			'distribution' => $eItem['distribution'],
			'reference' => $eItem['reference'],
			'origin' => $eItem['origin'],
			'additional' => $eItem['additional'],
			'organic' => $eItem['organic'],
			'qualities' => $eItem['qualities'],
			'unit' => $eItem['unit'],
			'vatRate' => $eItem['vatRate'],
			'discountable' => $eItem['discountable'],
		]);

	}

	public function fillFromProduct(): self {

		$this->expects(['product', 'profile']);

		$eProduct = $this['product'];

		return $this->merge([
			'name' => match($this['profile']) {
				// La livraison d'un abonnement porte le nom du contenu figé à la souscription (`\pass\DeliveryLib::buildSale()`) :
				// un produit renommé depuis ne renomme pas ce que l'abonné a souscrit
				Item::PASS => $this['name'],
				default => $eProduct->getName(withPrincipal: TRUE)
			},
			'nature' => match($eProduct['profile']) {
				\product\Product::SERVICE => Item::SERVICE,
				\product\Product::SHIPPING => Item::SILENT,
				// La souscription d'un abonnement est un acompte sur des biens livrés plus tard, dont la taxe est exigible
				// à l'encaissement (CGI, art. 269, 2, a), et le contenu d'une offre n'est fait que de biens (`\pass\OfferLib::filterProducts()`)
				\product\Product::PASS => Item::GOOD,
				default => Item::GOOD
			},
			'distribution' => $eProduct['distribution'],
			'reference' => $eProduct['reference'],
			'origin' => $eProduct['origin'],
			'additional' => $eProduct['additional'],
			'organic' => $eProduct['organic'],
			'qualities' => $eProduct['qualities'],
			'discountable' => $eProduct['discountable'],
			'unit' => $eProduct['unit'],
		]);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('product')
			->addAfterCheck('loaded', function(\product\Product $eProduct): bool {

				if($eProduct->notEmpty()) {

					$exists = \product\Product::model()
						->select(\product\ProductElement::getSelection() + ['variantOf' => ['name']])
						->whereStructure($this['structure'])
						->whereStatus('IN', [...\product\Product::getManipulable(), \product\Product::DELETED])
						->get($eProduct);

					// Une composition qu'on modifie garde un produit supprimé depuis qu'elle le porte
					if(
						$exists and
						$eProduct['status'] === \product\Product::DELETED
					) {
						$exists = (
							$this['sale']->exists() and
							$this['sale']->isComposition() and
							new ItemModel()
								->whereSale($this['sale'])
								->whereProduct($eProduct)
								->exists()
						);
					}

					if(
						$exists and
						$this['shopDate']->notEmpty()
					) {

						if($this['shopDate']['catalogs']) {
							$this['catalog'] = \catalog\OfferLib::getCatalogByProduct($this['shopDate']['catalogs'], $eProduct);
						} else {
							$this['catalog'] = new \catalog\Catalog();
						}

						if($this['catalog']->empty()) {
							$this['offer'] = \catalog\OfferLib::getOfferByProduct($this['shopDate'], $eProduct);
						} else {
							$this['offer'] = new \catalog\Catalog();
						}

					} else {
						$this['catalog'] = new \catalog\Catalog();
						$this['offer'] = new \catalog\Offer();
					}

					return $exists;

				} else {
					return TRUE;
				}

			})
			->addAfterCheck('sellable', function(\product\Product $eProduct, \PropertyList $l): bool {

				if(
					$l->isInvalid('product') or
					$eProduct->empty()
				) {
					return TRUE;
				}

				// Un produit dont les variantes sont activées ne se vend pas lui-même : la
				// vente porte sur une de ses variantes. Posé ici pour fermer d'un coup toutes
				// les portes, formulaire, API et POST forgé.
				return $eProduct->acceptSell();

			})
			->addAfterCheck('composition', function(\product\Product $eProduct, \PropertyList $l): bool {

				if(
					$l->isInvalid('product') or
					$eProduct->empty() or
					$this['sale']->isComposition() === FALSE
				) {
					return TRUE;
				}

				return ($eProduct->isComposed() === FALSE);

			});

		$l->property('parent')
			->replaceCheck(function(Item $eItem): bool {

				$this->expects([
					'sale' => ['marketParent']
				]);

				if($this['sale']['marketParent']->empty()) {
					throw new \UnsupportedException();
				}

				return (
					$eItem->notEmpty() and
					Item::model()
						->whereSale($this['sale']['marketParent'])
						->exists($eItem)
				);

			});

		$l->property('nature')
			->replaceCheck(function(?string $nature, \PropertyList $l): bool {

				if($l->isInvalid('product')) {
					return TRUE;
				}

				if($this['product']->notEmpty()) {
					return TRUE;
				} else {
					return in_array($nature, [Item::GOOD, Item::SERVICE]);
				}

			});

		$l->property('vatRate')
			->addAfterCast('vat', function(?float &$vatRate): bool {

				if($this['sale']['hasVat'] === FALSE) {
					$vatRate = 0.0;
					return TRUE;
				} else {
					return ($vatRate !== NULL);
				}

			})
			// Un taux est l'un de ceux de la grille de la structure, là où le texte a été lu (`getVatRatesControlled()`). En
			// métropole, 20 % (CGI, art. 278), 10 % (CGI, art. 278 bis ; CGI, art. 279), 5,5 % (CGI, art. 278-0 bis) et
			// 2,1 % (CGI, art. 281 sexies) ; en Guadeloupe, Martinique et Réunion, 8,5 % et 2,1 % (CGI, art. 296), 1,75 % et
			// 1,05 % (CGI, art. 296 bis). Ailleurs, dont la Guyane et Mayotte (CGI, art. 294) et la Corse, rien n'est opposé.
			// Une ligne enregistrée à un autre taux le garde tant qu'il ne change pas
			->addAfterCheck('legal', function(?float $vatRate, \PropertyList $l): bool {

				// 0 est dans chaque grille
				if(
					$l->isInvalid('vatRate') or
					$vatRate === NULL or
					round($vatRate, 2) === 0.0
				) {
					return TRUE;
				}

				if($this->exists()) {

					$this->expects(['vatRate']);

					if(round((float)$this['vatRate'], 2) === round($vatRate, 2)) {
						return TRUE;
					}

				}

				$this->expects(['structure']);

				// Une ligne s'écrit depuis une vente, une composition, un marché ou une boutique, et chacun pose la structure
				// avec sa propre sélection : le pays et le code postal se relisent par la clé
				$eStructure = \structure\StructureLib::getById($this['structure'], ['legalCountry', 'legalPostcode']);

				$vatRates = \product\ProductSetting::getVatRatesControlled($eStructure);

				if($vatRates === NULL) {
					return TRUE;
				}

				foreach($vatRates as $vatRateLegal) {
					if(round((float)$vatRateLegal, 2) === round($vatRate, 2)) {
						return TRUE;
					}
				}

				return FALSE;

			});

		$l->property('organic')
			->addAfterCast('service', function(?string &$organic, \PropertyList $l): bool {

				if($l->isInvalid('nature')) {
					return TRUE;
				}

				if($this['nature'] === Item::SERVICE) {
					$organic = \product\Product::NO;
				}

				return TRUE;

			});

		$l->property('qualities')
			->addAfterCast('service', function(?\Set &$qualities, \PropertyList $l): bool {

				if($l->isInvalid('nature')) {
					return TRUE;
				}

				if(
					$qualities === NULL or
					$this['nature'] === Item::SERVICE
				) {
					$qualities = new \Set();
				}

				return TRUE;

			});

		$l->property('name')
			->addAfterCast('product', function(?string &$name, \PropertyList $l): bool {

				if($l->for === 'create') {

					if(
						$l->isBuilt('product') and
						$this['product']->notEmpty()
					) {

						$name = $this['product']->getName(withPrincipal: TRUE);

					}

				}

				return TRUE;

			});

		$l->property('packaging')
			->addAfterCast('service', function(?float &$packaging, \PropertyList $l): bool {

				if($l->isInvalid('nature')) {
					return TRUE;
				}

				if($this['nature'] === Item::SERVICE) {
					$packaging = NULL;
				}

				return TRUE;

			});

		$l->property('number')
			->addAfterCheck('empty', function(?float $number, \PropertyList $l): bool {

				$this->expects([
					'sale' => ['profile'],
				]);

				if(($l->isBuilt('locked') and $this['locked'] === Item::NUMBER) or $this['sale']->isMarket()) {
					return TRUE;
				} else {
					return ($number !== NULL);
				}

			})
			->addAfterCheck('division', function(?float $number, \PropertyList $l): bool {

				return (
					($l->isBuilt('locked') and $this['locked'] !== Item::UNIT_PRICE) or
					$number !== 0.0
				);

			})
			// Une composition dit ce qu'un panier contient : une quantité négative n'y a pas de sens et s'imprimerait sur
			// l'ardoise (glaçon toxique du 2026-12-05)
			->addAfterCheck('composition', fn(?float $number): bool => (
				$number === NULL or
				$number >= 0.0 or
				$this['sale']->isComposition() === FALSE
			));

		$l->property('unit')
			->addAfterCast('service', function(\product\Unit &$eUnit, \PropertyList $l): bool {

				if($l->isInvalid('nature')) {
					return TRUE;
				}

				if($this['nature'] === Item::SERVICE) {
					$eUnit = new \product\Unit();
				}

				return TRUE;

			})
			->replaceCheck(function(\product\Unit $eUnit): bool {

				$this->expects(['structure']);

				// Une unité du référentiel commun n'a pas de structure, toute autre est celle de la ligne : la lecture
				// s'y borne, une unité d'une autre structure n'étant pas trouvée
				return (
					$eUnit->empty() or
					\product\Unit::model()
						->select('structure')
						->where('structure IS NULL OR structure = '.\product\Unit::model()->format($this['structure']['id']))
						->get($eUnit)
				);

			});

		\product\Configuration::propertyPriceInput($l, 'unitPriceInput');

		// Un prix unitaire saisi toutes taxes comprises fait calculer le montant : saisi aussi, il dirait un
		// second prix que le hors taxes enregistré ne retrouverait pas au centime. Un quick du prix unitaire ne
		// poste pas le cadenas, qui reste alors celui de la ligne.
		$l->property('locked')
			->addBeforeCast('including', function(mixed &$locked, \PropertyList $l): bool {

				// L'API construit le cadenas dans toutes ses listes : un cadenas vide y reste refusé
				if($this->isUnitPriceInputIncluding($l)) {
					$locked = Item::PRICE;
				} else if(
					$locked === NULL and
					$l->origin !== 'api'
				) {
					throw new \PropertySkip();
				}

				return TRUE;

			});

		$l->property('unitPrice')
			->addAfterCast('including', function(?float &$unitPrice, \PropertyList $l): bool {

				if(
					$unitPrice !== NULL and
					$this->isUnitPriceInputIncluding($l)
				) {
					$unitPrice = $this->calcUnitPriceExcludingVat($unitPrice);
				}

				return TRUE;

			})
			->addAfterCheck('division', function(?float $unitPrice, \PropertyList $l): bool {

				return (
					($l->isBuilt('locked') and $this['locked'] !== Item::NUMBER) or
					$unitPrice !== 0.0
				);

			})
			// Un panier rendu passe par sa quantité (`SaleLib::creditNote()`), jamais par son prix : à prix négatif, sa
			// vente deviendrait un avoir que personne n'a demandé (glaçon toxique du 2026-12-05). Les autres lignes gardent
			// le prix libre qu'elles avaient avant le type Panier
			->addAfterCheck('basket', function(?float $unitPrice, \PropertyList $l): bool {

				if(
					$unitPrice === NULL or
					$unitPrice >= 0.0 or
					$l->isInvalid('product') or
					$this['product']->empty()
				) {
					return TRUE;
				}

				return ($this['product']->isBasket() === FALSE);

			});

		$l->property('unitPriceDiscount')
			->replaceCheck(function(?string &$unitPriceDiscount, \PropertyList $l): bool {

				if($l->isBuilt('unitPrice') === FALSE) {
					$unitPriceDiscount = NULL;
					return TRUE;
				}

				// "0" est un prix remisé valide (article offert), le champ
				// vidé (chaîne vide, cf. PriceInitial.hide) est la seule façon de retirer la remise
				if($unitPriceDiscount === NULL or $unitPriceDiscount === '') {
					$unitPriceDiscount = NULL;
				} else {
					$unitPriceDiscount = (float)$unitPriceDiscount;
				}

				return TRUE;

			})
			// Après la conversion en nombre, que ce contrôle porte, et avant les comparaisons au prix enregistré
			->addAfterCheck('including', function(?float &$unitPriceDiscount, \PropertyList $l): bool {

				if(
					$unitPriceDiscount !== NULL and
					$this->isUnitPriceInputIncluding($l)
				) {
					$unitPriceDiscount = $this->calcUnitPriceExcludingVat($unitPriceDiscount);
				}

				return TRUE;

			})
			// À la caisse, une remise baisse le prix d'un article vendu, elle ne le fait pas rembourser : seule une consigne
			// s'y vend à un prix négatif, et son prix l'est déjà. Une vente ordinaire garde le prix remisé négatif, qu'elle
			// emploie pour un retour ou un article offert
			->addAfterCheck('negative', function(?float $unitPriceDiscount, \PropertyList $l): bool {

				return (
					$this['sale']->isMarketSale() === FALSE or
					$l->isBuilt('unitPrice') === FALSE or
					$unitPriceDiscount === NULL or
					$this['unitPrice'] < 0 or
					$unitPriceDiscount >= 0.0
				);

			})
			// Le prix remisé devient le prix unitaire : un panier le refuse négatif, comme son prix (étape `basket` du prix unitaire)
			->addAfterCheck('basket', function(?float $unitPriceDiscount, \PropertyList $l): bool {

				if(
					$unitPriceDiscount === NULL or
					$unitPriceDiscount >= 0.0 or
					$l->isInvalid('product') or
					$this['product']->empty()
				) {
					return TRUE;
				}

				return ($this['product']->isBasket() === FALSE);

			})
			->addAfterCheck('value', function(?float &$unitPriceDiscount, \PropertyList $l): bool {

				if($l->isBuilt('unitPrice') === FALSE or $unitPriceDiscount === NULL) {
					return TRUE;
				}

				return (
					$this['unitPrice'] < 0 or
					$this['unitPrice'] > $unitPriceDiscount
				);

			})
			->addAfterCheck('division', function(?float $unitPriceDiscount, \PropertyList $l): bool {

				// Le prix remisé devient le prix unitaire : même contrainte que unitPrice.division
				return (
					$unitPriceDiscount === NULL or
					($l->isBuilt('locked') and $this['locked'] !== Item::NUMBER) or
					$unitPriceDiscount !== 0.0
				);

			})
			->addAfterCheck('setValue', function(?float $unitPriceDiscount, \PropertyList $l): bool {

				if($l->isBuilt('unitPrice') === FALSE) {
					return TRUE;
				}

				if($unitPriceDiscount === NULL) {
					$this['unitPriceInitial'] = NULL;
					$l->addBuilt('unitPriceInitial');
					return TRUE;
				}

				$this['unitPriceInitial'] = $this['unitPrice'];
				$this['unitPrice'] = $unitPriceDiscount;
				$l->addBuilt('unitPriceInitial');

				return TRUE;

			});

		$l->property('unitPriceInitial')
			// Le web construit unitPriceDiscount et pose unitPriceInitial lui-même ; l'API construit
			// unitPriceInitial directement et retrouve ici la garantie de unitPriceDiscount.value.
			// La division par zéro reste couverte par unitPrice.division, qui porte le prix appliqué.
			->addAfterCheck('value', function(?float $unitPriceInitial, \PropertyList $l): bool {

				if($unitPriceInitial === NULL or $l->isBuilt('unitPrice') === FALSE) {
					return TRUE;
				}

				return (
					$this['unitPrice'] < 0 or
					$unitPriceInitial > $this['unitPrice']
				);

			})
			// La garantie de unitPriceDiscount.negative, pour l'API qui pose le prix remisé dans unitPrice
			->addAfterCheck('negative', function(?float $unitPriceInitial, \PropertyList $l): bool {

				return (
					$this['sale']->isMarketSale() === FALSE or
					$unitPriceInitial === NULL or
					$l->isBuilt('unitPrice') === FALSE or
					$unitPriceInitial < 0 or
					$this['unitPrice'] >= 0.0
				);

			});

		$l->property('price')
			->addAfterCheck('locked', function(?float $price, \PropertyList $l): bool {

				return (
					$price !== NULL or
					($l->isBuilt('locked') and $this['locked'] === Item::PRICE)
				);

			});

		$l->property('accountNumber')
			// Le compte déjà posé repart tel quel, pour qu'un passage en comptabilité le retrouve : seul un changement se refuse.
			->addAfterCheck('cashReceipts', fn(?string $accountNumber): bool => (
				$this->acceptUpdateAccounting() or
				$accountNumber === $this['accountNumber']
			))
			->addAfterCheck('class', function(?string $accountNumber): bool {

				if($accountNumber === NULL) {
					return TRUE;
				}

				return (
					\account\AccountLabelLib::isFromClass($accountNumber, \account\AccountSetting::PRODUCT_ACCOUNT_CLASS) or
					\account\AccountLabelLib::isFromClass($accountNumber, \account\AccountSetting::CHARGE_ACCOUNT_CLASS) or
					\account\AccountLabelLib::isFromClass($accountNumber, \account\AccountSetting::ASSET_GENERAL_CLASS) or
					\account\AccountLabelLib::isFromClass($accountNumber, \account\AccountSetting::THIRD_PARTY_GENERAL_CLASS)
				);

			})
			->addAfterCheck('checkVatThirdParty', function(?string $accountNumber): bool {

				if(
					$accountNumber === NULL or
					\account\AccountLabelLib::isFromClass($accountNumber, \account\AccountSetting::THIRD_PARTY_GENERAL_CLASS) === FALSE or
					$this['sale']['hasVat'] === FALSE
				) {
					return TRUE;
				}

				return ((float)$this['vatRate'] === 0.0);

			})
			->addAfterCheck('breakdown', fn(?string $accountNumber): bool => \account\SaleBreakdownLib::isRefusedForStructure($this['structure'], $accountNumber) === FALSE);

		$l->property('vatCode')
			->addAfterCast('vat', function(?string &$vatCode): bool {

				if($this['sale']['hasVat'] === FALSE) {
					$vatCode = Item::E;
					return TRUE;
				}

				return $vatCode !== NULL;

			})
			->addAfterCheck('zero', function(?string $vatCode, \PropertyList $l): bool {

				if($this['sale']['hasVat'] === FALSE or $l->isBuilt('vatRate') === FALSE) {
					return TRUE;
				}

				if((float)$this['vatRate'] === 0.0 and in_array($vatCode, [Item::Z, Item::E, Item::O]) === FALSE) {
					return FALSE;
				}

				return TRUE;

			})
			->addAfterCheck('notZero', function(?string $vatCode, \PropertyList $l): bool {

				if($this['sale']['hasVat'] === FALSE or $l->isBuilt('vatRate') === FALSE) {
					return TRUE;
				}

				if((float)$this['vatRate'] !== 0.0 and in_array($vatCode, [Item::Z, Item::E, Item::O])) {
					return FALSE;
				}

				return TRUE;

			})
			// EN 16931 refuse « Non soumis à la TVA » sur une facture qui porte le numéro de TVA du vendeur (BR-O-2)
			->addAfterCheck('outOfScope', fn(?string $vatCode): bool => ($this['sale']['hasVat'] and $vatCode === Item::O) === FALSE);

	}

	public function build(array $properties, array $input, \PropertyList $l = new \PropertyList()): void {

		$this->expects([
			'structure',
			'sale' => ['taxes']
		]);

		parent::build($properties, $input, $l);

	}

}
?>
