<?php
namespace selling;

/**
 * Le décor de l'étal (`StallUi`) : le panneau d'ajout d'articles d'une vente, rendu comme `item.p.php` le prépare, lu
 * par XPath, et les champs d'une carte postés comme le navigateur les posterait.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 */
abstract class StallFixtureTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}

	/** Une vente brouillon au client donné, sans remise sur la vente. */
	protected function createSaleDraft(Customer $eCustomer): Sale {

		return $this->createSale($eCustomer, [
			'preparationStatus' => Sale::DRAFT,
			'taxes' => ($eCustomer['type'] === Customer::PRO) ? Sale::EXCLUDING : Sale::INCLUDING,
		]);

	}

	/** Un produit à la pièce. */
	protected function createProductPiece(string $name, float $price, array $properties = []): \product\Product {

		return $this->createProduct($name, $properties + [
			'unit' => $this->getUnitPiece(),
			'privatePrice' => $price,
			'proPrice' => $price,
		]);

	}

	/** Les données que `item.p.php` prépare pour `createCollection`. */
	protected function prepareCreateCollection(Sale $eSale): Sale {

		$eSale['cCategory'] = \product\CategoryLib::getByStructure($eSale['structure'], index: 'id');
		$eSale['cProduct'] = SaleLib::getForSale($eSale, excludeComposition: $eSale->isComposition());
		$eSale['cCatalogSearch'] = \catalog\CatalogLib::getByStructure($eSale['structure'], $eSale['type']);

		ItemLib::generateItemsByCustomer($eSale['cProduct'], $eSale['customer'], $eSale);
		ItemLib::fillSold($eSale);

		return $eSale;

	}

	/** Le panneau d'ajout d'articles d'une vente, lu par XPath. */
	protected function renderCreateCollection(Sale $eSale): \DOMXPath {

		$this->prepareCreateCollection($eSale);

		$panel = new ItemUi()->createCollectionBySale($eSale['structure'], $eSale);

		return $this->parse($panel->body, (string)$panel->footer);

	}

	/** Le panneau de création d'une vente à un client, préparé comme `sale.p.php` le prépare, lu par XPath. */
	protected function renderCreate(Customer $eCustomer, string $profile = Sale::SALE): \DOMXPath {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => $profile,
			'shop' => new \shop\Shop(),
			'shopDate' => SaleLib::getShopDateForCreate($this->eStructure, NULL),
			'customer' => $eCustomer,
		]);

		SaleLib::fillForCreate($eSale);
		ItemLib::fillSold($eSale);
		SaleLib::fillVat($eSale);

		$eSale['taxes'] = $eSale->getTaxesFromType();
		$eSale['cCategory'] = \product\CategoryLib::getByStructure($eSale['structure'], index: 'id');
		$eSale['nGrid'] = ItemLib::generateItemsByCustomer($eSale['cProduct'], $eCustomer, $eSale);

		$panel = new SaleUi()->create($eSale);

		return $this->parse($panel->body, (string)$panel->footer);

	}

	/** Une espèce propre à la structure, posée comme celle de `Composition.t.php`. */
	protected function createPlant(string $name): \plant\Plant {

		$ePlant = new \plant\Plant([
			'structure' => $this->eStructure,
			'name' => $name.' '.uniqid(),
			'reference' => new \plant\Plant(),
			'cycle' => \plant\Plant::ANNUAL,
			'family' => new \reference\PlantFamily(),
			'color' => '#373737',
		]);

		\plant\PlantLib::create($ePlant);

		return $ePlant;

	}

	/** Un panier aux particuliers, sans espèce ni unité, comme le décor de `Composition.t.php`. */
	protected function createComposition(string $name, float $price): \product\Product {

		return $this->createProduct($name, [
			'profile' => \product\Product::BASKET,
			'compositionVisibility' => \product\Product::PRIVATE,
			'plant' => NULL,
			'unit' => NULL,
			'privatePrice' => $price,
			'pro' => FALSE,
			'proPrice' => NULL,
		]);

	}

	/** Une composition neuve de ce panier, préparée comme `sale.p.php` le fait pour `create`, ouverte ou non depuis un catalogue. */
	protected function prepareCompositionCreate(\product\Product $eProduct, ?int $catalog = NULL): Sale {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::COMPOSITION,
			'shop' => new \shop\Shop(),
			'shopDate' => SaleLib::getShopDateForCreate($this->eStructure, NULL),
			'compositionOf' => \product\ProductLib::getCompositionById($eProduct['id']),
			'offers' => FALSE,
			'customer' => new Customer(),
			'discountPercentCalculated' => 0,
			'discountPercent' => 0,
			'discountValue' => 0,
		]);

		$eSale['type'] = $eSale['compositionOf']['private'] ? Sale::PRIVATE : Sale::PRO;
		$eSale['cProduct'] = SaleLib::getForSale($eSale, excludeComposition: TRUE);
		$eSale['cCatalogSearch'] = \catalog\CatalogLib::getByStructure($eSale['structure'], $eSale['type']);
		$eSale['eCatalog'] = CompositionLib::getSearchCatalog($eSale, $catalog);
		$eSale['catalogChoice'] = FALSE;

		ItemLib::fillSold($eSale);
		SaleLib::fillVat($eSale);

		$eSale['taxes'] = $eSale->getTaxesFromType();
		$eSale['cCategory'] = \product\CategoryLib::getByStructure($eSale['structure'], index: 'id');
		$eSale['nGrid'] = ItemLib::generateItemsByCustomer($eSale['cProduct'], $eSale['customer'], $eSale);

		CompositionLib::fillWithRestart($eSale, 'empty');

		$eSale['compositionReturns'] ??= CompositionLib::getReturns($eSale);

		return $eSale;

	}

	/** Une composition enregistrée, préparée comme `sale.p.php` le fait pour `update`. */
	protected function prepareCompositionUpdate(Sale $eSale): Sale {

		$eSale = SaleLib::getById($eSale['id']);

		$eSale['cPoint'] = new \Collection();
		$eSale['compositionOf'] = \product\ProductLib::getCompositionById($eSale['compositionOf']);
		$eSale['cProduct'] = SaleLib::getForSale($eSale, excludeComposition: TRUE);
		$eSale['cCategory'] = \product\CategoryLib::getByStructure($eSale['structure'], index: 'id');
		$eSale['cCatalogSearch'] = \catalog\CatalogLib::getByStructure($eSale['structure'], $eSale['type']);

		ItemLib::generateItemsByCustomer($eSale['cProduct'], $eSale['customer'], $eSale);
		CompositionLib::fillForUpdate($eSale);
		ItemLib::fillSold($eSale);

		$eSale['compositionReturns'] = CompositionLib::getReturns($eSale);

		return $eSale;

	}

	/** Une date de livraison qu'aucune composition de la structure ne prend encore. */
	protected function getCompositionDay(): string {

		$last = Sale::model()
			->select(['last' => new \Sql('MAX(deliveredAt)')])
			->whereStructure($this->eStructure)
			->whereProfile(Sale::COMPOSITION)
			->get()['last'];

		return date('Y-m-d', strtotime(max($last, date('Y-m-d')).' + 7 days'));

	}

	/** sale.p.php doCreate pour une composition, sur les champs postés ; la vente créée, ou vide si refusée. */
	protected function createCompositionFromInput(Sale $eSale, array $input): Sale {

		$fw = new \FailWatch();

		$eSale->build(SaleLib::getPropertiesCreate()($eSale), $input, new \PropertyList('create'));

		if($fw->ko()) {
			$this->assertFail('composition refusée : '.json_encode($fw->get()));
			return new Sale();
		}

		SaleLib::create($eSale);

		return $eSale;

	}

	/** sale.p.php doUpdate pour une composition, sur les champs postés. */
	protected function updateCompositionFromInput(Sale $eSale, array $input): \FailWatch {

		$eSale = SaleLib::getById($eSale['id']);

		$fw = new \FailWatch();

		$properties = SaleLib::getPropertiesUpdate()($eSale);
		$eSale->build($properties, $input + ['deliveredAt' => $eSale['deliveredAt'], 'comment' => $eSale['comment']], new \PropertyList('update'));

		if($fw->ok()) {
			SaleLib::update($eSale, $properties);
		}

		return $fw;

	}

	/** Le panneau d'une composition, neuve ou enregistrée, lu par XPath. */
	protected function renderComposition(Sale $eSale): \DOMXPath {

		// Les unités de la structure ne se relisent que pour un de ses membres, comme sur le web
		$this->setAdminOnline();

		$panel = $eSale->exists() ? new SaleUi()->update($eSale) : new SaleUi()->create($eSale);

		return $this->parse($panel->body, (string)$panel->footer);

	}

	/**
	 * Les champs que poste le bon d'un panneau à l'ouverture, hors des gabarits des cartes : ceux des lignes déjà au bon.
	 *
	 * @return array<string, string>
	 */
	protected function getTicketFields(\DOMXPath $xpath): array {
		return $this->readFields($xpath, '//div[@id="stall-rows"]//*[self::input or self::select or self::textarea][@name]');
	}

	/** Le corps et le pied d'un panneau, lus par XPath dans #panel-body et #panel-footer. */
	protected function parse(string $body, string $footer): \DOMXPath {

		$body = $this->buildRows($body);

		// libxml ne connaît pas les balises HTML5 (svg, use, template) et le signale sans que cela touche la lecture : il lit
		// le contenu d'un <template> comme des enfants ordinaires, d'où l'axe ancestor dans les requêtes
		$document = new \DOMDocument();
		$errors = libxml_use_internal_errors(TRUE);
		$document->loadHTML('<?xml encoding="utf-8"?><div id="panel-body">'.$body.'</div><div id="panel-footer">'.$footer.'</div>');
		libxml_clear_errors();
		libxml_use_internal_errors($errors);

		return new \DOMXPath($document);

	}

	/**
	 * Chaque carte reprend sa ligne du bon dans un gabarit, refaite comme `SellingStall.build()` la refait au toucher : le
	 * gabarit de sa forme, son produit aux attributs que le gabarit désigne, puis sa retouche. Les requêtes lisent ainsi
	 * les champs qu'une carte touchée posterait.
	 */
	protected function buildRows(string $body): string {

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$body.'</body>', LIBXML_NOERROR);

		foreach($document->querySelectorAll('[data-row]') as $card) {

			// Le DOM de PHP ne donne pas le contenu d'un gabarit : il se relit dans un document à lui
			$template = $document->querySelector('template[data-row-shape="'.$card->getAttribute('data-row-shape').'"]');
			$rowDocument = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$template->innerHTML.'</body>', LIBXML_NOERROR);
			$row = $rowDocument->body->firstElementChild;
			$nodes = [$row, ...$row->querySelectorAll('*')];

			foreach(json_decode($template->getAttribute('data-row-ids'), TRUE) as $position => $names) {
				foreach($names as $name) {
					$nodes[$position]->setAttribute($name, str_replace('{id}', $card->getAttribute('data-product'), $nodes[$position]->getAttribute($name)));
				}
			}

			foreach(json_decode($card->getAttribute('data-row'), TRUE) as [$position, $name, $value]) {
				if(str_starts_with($name, '#')) {
					$nodes[$position]->childNodes->item((int)substr($name, 1))->textContent = $value;
				} else {
					$nodes[$position]->setAttribute($name, $value);
				}
			}

			$copy = $document->createElement('template');
			$copy->innerHTML = $rowDocument->saveHtml($row);
			$card->append($copy);

		}

		return $document->body->innerHTML;

	}

	protected function getCard(\DOMXPath $xpath, \product\Product $eProduct): ?\DOMElement {
		return $xpath->query('//*[@id="stall-card-'.$eProduct['id'].'"]')->item(0);
	}

	/**
	 * Les champs que poste la ligne d'une carte une fois touchée : ceux de son gabarit, que `SellingStall.add()` recopie
	 * dans le bon. Rendus par nom, tels que le navigateur les enverrait.
	 *
	 * @return array<string, string>
	 */
	protected function getCardFields(\DOMXPath $xpath, \product\Product $eProduct): array {
		return $this->readFields($xpath, '//*[@id="stall-card-'.$eProduct['id'].'"]//template//*[self::input or self::select or self::textarea][@name]');
	}

	/** Les champs qu'une requête XPath désigne, par nom, avec la valeur que le navigateur enverrait. */
	private function readFields(\DOMXPath $xpath, string $query): array {

		$fields = [];

		foreach($xpath->query($query) as $node) {

			if(
				$node->nodeName === 'input' and
				in_array($node->getAttribute('type'), ['checkbox', 'radio'], TRUE) and
				$node->hasAttribute('checked') === FALSE
			) {
				continue;
			}

			$value = match($node->nodeName) {
				'select' => $this->getSelectValue($xpath, $node),
				'textarea' => $node->textContent,
				'input' => $node->getAttribute('value'),
			};

			$fields[$node->getAttribute('name')] = $value;

		}

		return $fields;

	}

	private function getSelectValue(\DOMXPath $xpath, \DOMElement $select): string {

		$option = $xpath->query('.//option[@selected]', $select)->item(0) ?? $xpath->query('.//option', $select)->item(0);

		return $option?->getAttribute('value') ?? '';

	}

	/**
	 * Le POST du navigateur pour ces champs. PHP lit le nom `number[12]*` comme `number[12]`, ce qui suit le crochet
	 * fermant étant ignoré : parse_str() applique la même lecture.
	 *
	 * @param array<int, array<string, string>> $cards Les champs de chaque carte touchée, après saisie
	 */
	protected function getInput(array $cards): array {

		$pairs = [];

		foreach($cards as $fields) {
			foreach($fields as $name => $value) {
				$pairs[] = rawurlencode($name).'='.rawurlencode($value);
			}
		}

		parse_str(implode('&', $pairs), $input);

		return $input;

	}

	/**
	 * Les champs d'une carte, après saisie : chaque clé de `$values` est une propriété (`number`, `unitPrice`, `price`,
	 * `locked`, `packaging`, `unitPriceDiscount`), écrite dans le champ dont le nom la porte pour ce produit.
	 */
	protected function typeCard(\DOMXPath $xpath, \product\Product $eProduct, array $values): array {

		$fields = $this->getCardFields($xpath, $eProduct);

		foreach($values as $property => $value) {

			$names = array_filter(array_keys($fields), fn(string $name) => str_starts_with($name, $property.'['.$eProduct['id'].']'));

			if($names === []) {
				$this->assertFail('Aucun champ '.$property.' sur la carte de '.$eProduct['name'].' : '.implode(', ', array_keys($fields)));
				continue;
			}

			foreach($names as $name) {
				$fields[$name] = (string)$value;
			}

		}

		return $fields;

	}

	protected function getItems(Sale $eSale): \Collection {

		return Item::model()
			->select(Item::getSelection())
			->whereSale($eSale)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'product');

	}

}
