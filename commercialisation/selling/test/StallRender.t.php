<?php
namespace selling;

/**
 * Ce que l'étal prépare pour le formulaire du panneau d'ajout d'articles (`StallUi`), lu dans son rendu : une carte par
 * produit proposé, ses champs dans son gabarit tant qu'elle n'est pas touchée, sous les noms de la liste qu'il remplace,
 * le prix du client, et les attributs dont dépend le geste au toucher. L'apparence se juge dans Chrome.
 *
 * Lancement : dev/test package=selling file=StallRender
 */
class StallRenderTest extends StallFixtureTest {

	/** Le pied d'une composition ne dit que son nombre d'articles, une vente garde son titre (retour du 2026-12-06). */
	public function testTicketOpenerTitle(): void {

		$composition = StallUi::getTicketOpener(new Sale(['profile' => Sale::COMPOSITION]), FALSE);

		$this->assertFalse(str_contains($composition, s("La composition")), 'pas de titre au pied d\'une composition');
		$this->assertTrue(str_contains($composition, p("{value} article", "{value} articles", 0)), 'le nombre d\'articles');
		$this->assertTrue(str_contains(StallUi::getTicketOpener(new Sale(['profile' => Sale::SALE]), FALSE), s("Panier").' · '), 'une vente garde son titre');

	}

	/**
	 * La ligne d'un produit (`StallUi::getLine()`) : une cellule par colonne du tableau de sa catégorie, les marques de
	 * qualité après le nom, et dans une vente aux professionnels la colonne du colisage, que la vente au particulier n'a
	 * pas.
	 */
	public function testLine(): void {

		$eProduct = $this->createProduct('Poireau bio du décor', ['unit' => $this->getUnitGram500(), 'privatePrice' => 2.0, 'proPrice' => 2.0, 'organic' => \product\Product::YES]);
		$class = fn(string $name) => 'contains(concat(" ", @class, " "), " '.$name.' ")';

		foreach([[$this->getCustomerOther(), FALSE], [$this->getCustomerPro(), TRUE]] as [$eCustomer, $packaging]) {

			$xpath = $this->renderCreateCollection($this->createSaleDraft($eCustomer));
			$line = '//*[@id="stall-card-'.$eProduct['id'].'"]';
			$table = $xpath->query($line.'/parent::*['.$class('stall-lines').']')->item(0);

			$this->assertTrue($table !== NULL, 'la ligne est dans le tableau de sa catégorie');
			$this->assertEquals(1, $xpath->query($line.'['.$class('util-table-row').']')->length, 'une ligne du tableau');
			$this->assertEquals($xpath->query('*['.$class('util-table-head').']/*', $table)->length, $xpath->query($line.'/*[not(self::template)]')->length, 'une cellule par colonne');
			$this->assertEquals($packaging, str_contains(' '.$table?->getAttribute('class').' ', ' stall-lines-packaging '), 'la colonne du colisage '.($packaging ? 'dans' : 'hors de').' la vente aux professionnels');

			$this->assertEquals(1, $xpath->query($line.'//*['.$class('stall-card-name').']/*['.$class('stall-card-marks').']')->length, 'les marques suivent le nom');
			$this->assertEquals(0, $xpath->query($line.'/*['.$class('stall-card-media').']//*['.$class('stall-card-marks').']')->length, 'aucune marque sur la vignette');

		}

		$this->assertEquals(0, $xpath->query('//*['.$class('util-cards').']')->length, 'aucune grille de cartes');

	}

	/**
	 * Les cartes ne portent plus chacune leur ligne du bon : une forme de ligne part une fois en gabarit, et chaque carte
	 * ne garde que sa retouche (retour du 2026-12-08). Un nom de produit en balisage reste un texte, dans la retouche comme
	 * dans la ligne refaite.
	 */
	public function testRowTemplatesShared(): void {

		$name = '"><img src=x onerror=alert(1)> Radis';

		$eProduct = $this->createProductPiece($name, 1.5);
		$this->createProductPiece('Navet du décor', 1.5);

		$eSale = $this->prepareCreateCollection($this->createSaleDraft($this->getCustomerOther()));
		$panel = new ItemUi()->createCollectionBySale($eSale['structure'], $eSale);

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$panel->body.'</body>', LIBXML_NOERROR);

		$cards = $document->querySelectorAll('.stall-card')->length;
		$shapes = $document->querySelectorAll('template[data-row-shape]')->length;

		$this->assertEquals($eSale['cProduct']->count(), $cards, 'une carte par produit');
		$this->assertEquals(0, $document->querySelectorAll('.stall-card > template')->length, 'aucune carte ne porte sa ligne');
		$this->assertTrue($shapes > 0 and $shapes < $cards, 'les cartes partagent les gabarits de leurs formes');
		$this->assertEquals(0, $document->querySelectorAll('img[onerror]')->length, 'le nom ne devient pas une balise');

		$xpath = $this->parse($panel->body, (string)$panel->footer);
		$card = '//*[@id="stall-card-'.$eProduct['id'].'"]';

		$this->assertEquals($name, $xpath->query($card.'//template//*[@id="stall-row-'.$eProduct['id'].'"]//b')->item(0)?->textContent, 'la ligne refaite dit le nom en texte');
		$this->assertEquals($name, $this->getCardFields($xpath, $eProduct)['name['.$eProduct['id'].']'] ?? NULL, 'le champ du nom le poste tel quel');
		$this->assertEquals(0, $xpath->query('//img[@onerror]')->length, 'ni balise dans la ligne refaite');

	}

	/** Une vente au particulier : une carte par produit proposé, et aucun champ d'article hors des gabarits. */
	public function testPrivateSale(): void {

		$eProductKg = $this->getProduct();
		$eProductPiece = $this->createProductPiece('Salade du décor', 1.2);
		$eProductStock = $this->createProduct('Chou du décor - Gros volume', ['unit' => $this->getUnitGram500(), 'privatePrice' => 2.0, 'proPrice' => 2.0, 'stockStatus' => \product\Product::ACTIVE, 'stock' => 1234.5]);

		$eSale = $this->createSaleDraft($this->getCustomerOther());
		$xpath = $this->renderCreateCollection($eSale);

		$this->assertEquals(1, $xpath->query('//*[@id="stall"]')->length, 'la vente prend l\'étal');
		$this->assertEquals($eSale['cProduct']->count(), $xpath->query('//*[contains(concat(" ", @class, " "), " stall-card ")]')->length, 'une carte par produit proposé');

		// Rien ne part d'une carte qu'on n'a pas touchée : ses champs restent dans son gabarit, hors du formulaire
		$this->assertEquals(0, $xpath->query('//*[@id="stall-rows"]/*')->length, 'le bon s\'ouvre vide sur une vente existante');
		$this->assertEquals(0, $xpath->query('//input[starts-with(@name, "number[") or starts-with(@name, "product[")][not(ancestor::template)]')->length, 'aucun champ d\'article hors des gabarits');

		// La recherche filtre sans rien poster : ni son champ ni ses jetons n'ont de nom
		$this->assertEquals(0, $xpath->query('//*[@id="stall-search"]//input[@name]')->length, 'le champ de recherche ne poste rien');
		$this->assertFalse($xpath->query('//*[@id="stall-search"]')->item(0)->hasAttribute('data-name'), 'les jetons ne postent rien');
		$this->assertEquals(0, $xpath->query('//*[@id="stall"]//*[self::input or self::select][@name][not(ancestor::template)][not(@type="hidden")]')->length, 'aucun champ hors des gabarits et du bon');

		// Les noms de la liste d'aujourd'hui, que `ItemLib::buildFromInput()` lit
		$fields = $this->getCardFields($xpath, $eProductPiece);
		$id = $eProductPiece['id'];

		foreach(['product', 'name', 'unit', 'organic', 'locked', 'packaging', 'vatRate', 'number', 'unitPrice', 'price'] as $property) {
			$this->assertTrue($this->hasField($fields, $property, $id), 'le gabarit porte '.$property.'['.$id.'] : '.implode(', ', array_keys($fields)));
		}

		$this->assertEquals('', $fields['packaging['.$id.']'], 'aucun colisage au particulier');
		$this->assertEquals(Item::PRICE, $fields['locked['.$id.']'], 'le montant est calculé par défaut');
		$this->assertEquals(1.2, (float)$this->getField($fields, 'unitPrice', $id), 'le prix au particulier');

		// Une carte au poids sans colisage ouvre le pavé, une carte à la pièce ajoute une unité
		$this->assertEquals('1', $this->getCard($xpath, $eProductKg)->getAttribute('data-approximate'));
		$this->assertEquals('0', $this->getCard($xpath, $eProductPiece)->getAttribute('data-approximate'));

		// − et + encadrent la pastille, en boutons qui ne postent rien. Une carte au poids n'a pas de « +1 », et ses − et +
		// vont du multiple de vente du produit, que `SellingStall.step()` lit sur la carte
		$step = '//*[contains(concat(" ", @class, " "), " stall-card-steps ")]/button';
		$this->assertEquals(0, $xpath->query($step.'[not(@type="button")]')->length, 'aucun bouton du pied ne poste le formulaire');
		$this->assertEquals(2, $xpath->query('//*[@id="stall-card-'.$eProductKg['id'].'"]'.$step)->length, '− et + sans « +1 » sur une carte au poids');
		$this->assertEquals(\catalog\OfferUi::getStep(Sale::PRIVATE, $eProductKg), (float)$this->getCard($xpath, $eProductKg)->getAttribute('data-step'), 'la carte au poids porte le multiple de vente du produit');
		$this->assertFalse($this->getCard($xpath, $eProductPiece)->hasAttribute('data-step'), 'une carte à la pièce va d\'une unité');
		$this->assertTrue($xpath->query('//*[@id="stall-card-'.$eProductPiece['id'].'"]'.$step)->length > 0, '− et + sur une carte à la pièce');

		// La pastille du stock porte la quantité que `SellingStall.writeCard()` compare au bon pour passer à l'alerte. Enfant de
		// la ligne, elle en est une cellule, que `SellingStall.writeKeypadStock()` lit sous le pavé
		$stock = $xpath->query('//*[@id="stall-card-'.$eProductStock['id'].'"]/*[contains(concat(" ", @class, " "), " stall-card-stock ")]');
		$this->assertEquals(1, $stock->length, 'un stock suivi a sa pastille, enfant de la ligne');

		// Une espace insécable, que l'œil ne distingue pas, retient le tiret de la précision sur la ligne du nom
		$name = $xpath->query('//*[@id="stall-card-'.$eProductStock['id'].'"]//*[contains(concat(" ", @class, " "), " stall-card-name ")]')->item(0)?->textContent;
		$this->assertTrue(str_contains((string)$name, "décor\u{A0}- Gros"), 'le tiret de la précision ne commence pas une ligne : '.$name);
		$this->assertEquals(1234.5, (float)$stock->item(0)?->getAttribute('data-stock'), 'la pastille porte le stock');

		// `SellingStall.writeCard()` écrit la quantité au bon dans la pastille du pied de chaque carte, au poids comprise
		$number = '//*[contains(concat(" ", @class, " "), " stall-card-steps ")]/*[contains(concat(" ", @class, " "), " stall-card-number ")]';
		$this->assertEquals(1, $xpath->query('//*[@id="stall-card-'.$eProductKg['id'].'"]'.$number)->length, 'la quantité au pied d\'une carte au poids');
		$this->assertEquals(1, $xpath->query('//*[@id="stall-card-'.$eProductPiece['id'].'"]'.$number)->length, 'la quantité entre − et + d\'une carte à la pièce');

		// Le bon est un seul nœud, et le pied porte le bouton qui poste
		$this->assertEquals(1, $xpath->query('//*[@id="stall-ticket"]')->length);
		$this->assertEquals(1, $xpath->query('//*[@id="panel-footer"]//*[@type="submit"]')->length);

	}

	/** Une vente au professionnel : le colisage du produit, et une carte au poids à colisage qui ajoute un colis. */
	public function testProSale(): void {

		$eProduct = $this->getProduct();

		$eSale = $this->createSaleDraft($this->getCustomerPro());
		$xpath = $this->renderCreateCollection($eSale);

		$fields = $this->getCardFields($xpath, $eProduct);
		$id = $eProduct['id'];

		$this->assertEquals(10.0, (float)$this->getField($fields, 'packaging', $id), 'le colisage du produit');
		$this->assertEquals(1.9, (float)$this->getField($fields, 'unitPrice', $id), 'le prix au professionnel');
		$this->assertEquals('0', $this->getCard($xpath, $eProduct)->getAttribute('data-approximate'), 'un colis se compte même au poids');
		$this->assertFalse($this->getCard($xpath, $eProduct)->hasAttribute('data-step'), '− et + d\'une carte au colis vont d\'un colis, pas du multiple de vente');
		$this->assertEquals('10', $xpath->query('//*[@id="stall-row-'.$id.'"]')->item(0)?->getAttribute('data-packaging'));
		$this->assertEquals(1, $xpath->query('//*[@id="stall-row-'.$id.'"]//a[contains(concat(" ", @class, " "), " stall-row-edit ")][@tabindex="0"]')->length, 'le crayon de la ligne s\'atteint au clavier');

	}

	/**
	 * Le pavé d'une vente au particulier, par ce que ses scripts lisent : `item-write`, où `Item` retrouve les champs, le
	 * produit resté dans la ligne, le bouton et la case du prix remisé que `PriceInitial` bascule, la croix qui relit le
	 * montant, et la feuille vide où `SellingStall.open()` déplace le pavé.
	 */
	public function testKeypad(): void {

		$eProduct = $this->createProductPiece('Radis du décor', 1.5);

		$eSale = $this->createSaleDraft($this->getCustomerOther());
		$xpath = $this->renderCreateCollection($eSale);

		$id = $eProduct['id'];
		$class = fn(string $name) => 'contains(concat(" ", @class, " "), " '.$name.' ")';
		$keypad = '//*[@id="stall-row-'.$id.'"]/div['.$class('util-keypad').']';

		$this->assertEquals(1, $xpath->query($keypad.'['.$class('item-write').']')->length, 'le pavé porte item-write, où `Item` retrouve les champs');
		$this->assertEquals(1, $xpath->query('//*[@id="stall-row-'.$id.'"]/input[@name="product['.$id.']"][preceding-sibling::div['.$class('util-keypad').']]')->length, 'le produit reste dans la ligne, après le pavé');

		$this->assertEquals(0, $xpath->query($keypad.'//*[@data-wrapper="packaging['.$id.']"] | '.$keypad.'//*['.$class('item-write-packaging-link').']')->length, 'aucun colisage au particulier');

		$link = $xpath->query($keypad.'//a[@data-price-discount="link"]')->item(0);
		$this->assertEquals('0', $link?->getAttribute('data-visible'), 'sans remise, le bouton de la remise est replié');
		$this->assertEquals(1, $xpath->query('self::a['.$class('hide').']', $link)->length, 'le bouton de la remise ne se montre pas, la touche Remise passe par lui');

		$discount = $xpath->query($keypad.'//*[@data-wrapper="unitPriceDiscount['.$id.']"]')->item(0);
		$this->assertEquals('field', $discount?->getAttribute('data-price-discount'), 'la case est celle que `PriceInitial` montre et cache');
		$this->assertTrue(str_contains(' '.$discount?->getAttribute('class').' ', ' hide '), 'sans remise, la case est cachée');
		$this->assertEquals(1, $xpath->query('a[@data-price-discount="trash"]['.$class('util-keypad-toggle').'][@tabindex="0"]', $discount)->length, 'la croix de la case retire la remise, et Entrée l\'atteint');
		$this->assertTrue(str_contains($xpath->query('a[@data-price-discount="trash"]', $discount)->item(0)?->getAttribute('onclick') ?? '', 'Item.recalculateDiscount(this)'), 'la croix relit le montant');

		$sheet = '//*[@id="stall"]/div[@id="stall-keypad-sheet"][@hidden]';
		$this->assertEquals(1, $xpath->query($sheet)->length, 'la feuille du pavé, cachée');
		$this->assertEquals(0, $xpath->query($sheet.'//input')->length, 'la feuille vide ne porte aucun champ');

	}

	/**
	 * Le pavé d'une vente professionnelle : `Item.addPackaging()` et `Item.removePackaging()` échangent un nœud de chaque
	 * classe, la croix du colisage demande confirmation, et le pavé écrit dans son champ.
	 */
	public function testKeypadPro(): void {

		$eProduct = $this->getProduct();

		$eSale = $this->createSaleDraft($this->getCustomerPro());
		$xpath = $this->renderCreateCollection($eSale);

		$id = $eProduct['id'];
		$class = fn(string $name) => 'contains(concat(" ", @class, " "), " '.$name.' ")';
		$keypad = '//*[@id="stall-row-'.$id.'"]/div['.$class('util-keypad').']';

		foreach(['item-write-packaging-label' => FALSE, 'item-write-unit-label' => TRUE, 'item-write-packaging-link' => TRUE, 'item-write-packaging-field' => FALSE] as $name => $hidden) {
			$nodes = $xpath->query($keypad.'//*['.$class($name).']');
			$this->assertEquals(1, $nodes->length, 'un seul nœud '.$name.' dans le pavé');
			$this->assertEquals($hidden, str_contains(' '.$nodes->item(0)?->getAttribute('class').' ', ' hide '), $name.' '.($hidden ? 'en vue' : 'caché').' avec un colisage');
		}

		$field = $xpath->query($keypad.'//*[@data-wrapper="packaging['.$id.']"]')->item(0);
		$this->assertTrue(str_contains(' '.$field?->getAttribute('class').' ', ' util-keypad-field '), 'une case où `focusField()` retrouve le colisage');
		$this->assertEquals(1, $xpath->query('.//input[@name="packaging['.$id.']"]['.$class('util-keypad-input').']', $field)->length, 'où le pavé écrit');
		$this->assertTrue($xpath->query('a['.$class('util-keypad-erase').']', $field)->item(0)?->hasAttribute('data-confirm') ?? FALSE, 'la croix du colisage demande confirmation');

	}

	/** Le prix de la grille du client, que la carte marque pour qu'aucun catalogue ne le réécrive. */
	public function testCustomerGrid(): void {

		$eProduct = $this->getProduct();
		$eCustomer = $this->getCustomerOther();

		$fw = new \FailWatch();
		GridLib::create(new Grid(['structure' => $this->eStructure, 'customer' => $eCustomer, 'product' => $eProduct, 'price' => 2.2]));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$xpath = $this->renderCreateCollection($this->createSaleDraft($eCustomer));

		$this->assertEquals(2.2, (float)$this->getField($this->getCardFields($xpath, $eProduct), 'unitPrice', $eProduct['id']));
		$this->assertEquals('1', $this->getCard($xpath, $eProduct)->getAttribute('data-unit-price-grid'));
		$this->assertEquals('2.2', $this->getCard($xpath, $eProduct)->getAttribute('data-unit-price'));

	}

	/** Une consigne : le prix négatif du produit arrive tel quel dans son champ. */
	public function testNegativePrice(): void {

		$eProduct = $this->createProductPiece('Consigne de bocal du décor', -0.5);

		$xpath = $this->renderCreateCollection($this->createSaleDraft($this->getCustomerOther()));

		$this->assertEquals(-0.5, (float)$this->getField($this->getCardFields($xpath, $eProduct), 'unitPrice', $eProduct['id']));
		$this->assertEquals('-0.5', $this->getCard($xpath, $eProduct)->getAttribute('data-unit-price'));

	}

	/** La caisse compose sa gamme à l'étal ; une vente de la caisse se saisit dans la caisse et ne le prend pas. */
	public function testMarketTakesRange(): void {

		$eSaleMarket = $this->createMarket();

		$this->assertTrue(StallUi::accept($eSaleMarket));
		$this->assertFalse(StallUi::accept(new Sale(['id' => $eSaleMarket['id'], 'profile' => Sale::SALE_MARKET])));
		$this->assertTrue(StallUi::accept($this->createSaleDraft($this->getCustomerOther())));

	}

	/**
	 * À la création d'une caisse, l'étal compose une gamme : chaque carte a le bouton de son pavé, le pavé n'a ni montant
	 * ni quantité obligatoire, et le bouton du bon compte des produits sans total.
	 */
	public function testMarketRangeRender(): void {

		$eProduct = $this->createProductPiece('Radis de la gamme', 1.5);

		$xpath = $this->renderCreate($this->getCustomerOther(), Sale::MARKET);
		$card = '//*[@id="stall-card-'.$eProduct['id'].'"]';

		$this->assertEquals('1', $xpath->query('//*[@id="stall"]')->item(0)?->getAttribute('data-range'), 'l\'étal en gamme');
		$this->assertEquals(1, $xpath->query($card.'//button[contains(@class, "stall-card-keypad")]')->length, 'le bouton du pavé');
		$this->assertEquals(1, $xpath->query($card.'//template//input[@type="hidden"][@disabled][@name="price['.$eProduct['id'].']"]')->length, 'le montant, caché et non posté');
		// Le nom suivi d'une étoile est le champ obligatoire, comme dans la liste à cases que l'étal remplace
		$this->assertEquals(1, $xpath->query($card.'//template//input[@name="number['.$eProduct['id'].']"]')->length, 'la quantité, facultative');
		$this->assertEquals(1, $xpath->query($card.'//template//input[@name="unitPrice['.$eProduct['id'].']*"]')->length, 'le prix, obligatoire');
		$this->assertEquals(0, $xpath->query('//*[contains(@class, "stall-submit-ticket")]//*[contains(@class, "stall-amount")]')->length, 'pas de total au pied');

		$xpathSale = $this->renderCreate($this->getCustomerOther());

		$this->assertFalse($xpathSale->query('//*[@id="stall"]')->item(0)->hasAttribute('data-range'), 'une vente n\'est pas une gamme');
		$this->assertEquals(0, $xpathSale->query('//button[contains(@class, "stall-card-keypad")]')->length, 'ni bouton du pavé sur une vente');

	}

	/** La création d'une vente prend l'étal, et son pied attend la création comme la liste d'aujourd'hui. */
	public function testCreateSale(): void {

		$eProduct = $this->createProductPiece('Salade de la création', 1.2);

		$xpath = $this->renderCreate($this->getCustomerOther());

		$this->assertEquals(1, $xpath->query('//*[@id="stall"]')->length, 'la création prend l\'étal');
		$this->assertTrue($this->getCard($xpath, $eProduct) !== NULL);
		$this->assertEquals(0, $xpath->query('//input[starts-with(@name, "number[")][not(ancestor::template)]')->length, 'aucun champ d\'article hors des gabarits');

		$submit = $xpath->query('//*[@id="panel-footer"]//*[@type="submit"]');
		$this->assertEquals(1, $submit->length);
		$this->assertTrue($submit->item(0)->getAttribute('data-waiter') !== '', 'le bouton attend la création');
		$this->assertEquals(1, $xpath->query('//*[@id="panel-footer"]//*[contains(concat(" ", @class, " "), " stall-submit ")]')->length, 'le pied de l\'étal');

	}

	/** Une composition neuve prend l'étal, un bon vide et le pied de sa jauge, avec le geste qui ouvre le bon. */
	public function testCompositionCreate(): void {

		$eComposition = $this->createComposition('Panier du rendu', 12.0);
		$eProduct = $this->createProductPiece('Salade du panier', 1.2);

		$xpath = $this->renderComposition($this->prepareCompositionCreate($eComposition));

		$this->assertTrue($this->getCard($xpath, $eProduct) !== NULL);
		$this->assertTrue($this->getCard($xpath, $eComposition) === NULL, 'un panier ne compose pas un panier');
		$this->assertEquals(0, $xpath->query('//div[@id="stall-rows"]/*')->length, 'le bon est vide');
		$this->assertEquals([], $this->getSuggestionValues($xpath, 'composed'), 'un panier jamais composé n\'a pas le filtre des dernières compositions');

		$footer = '//*[@id="panel-footer"]/*[contains(concat(" ", @class, " "), " items-submit-composition ")]';
		$this->assertEquals('SellingStall.refresh()', $xpath->query($footer)->item(0)?->getAttribute('onrender'), 'le pied lit le total du bon');
		$this->assertEquals(1, $xpath->query($footer.'//*[@id="items-submit-price"]')->length);

	}

	/**
	 * Un panier déjà composé a le jeton des produits dont l'espèce entre dans ses dernières compositions, sans qu'il soit
	 * choisi d'office : l'étal s'ouvre sur tout le catalogue.
	 */
	public function testCompositionLastCompositions(): void {

		$eComposition = $this->createComposition('Panier des dernières', 12.0);
		$eProductIn = $this->createProductPiece('Carotte des dernières', 1.2, ['plant' => $this->createPlant('Carotte')]);
		$eProductOut = $this->createProductPiece('Fenouil jamais composé', 1.5, ['plant' => $this->createPlant('Fenouil')]);
		$eProductWithoutPlant = $this->createProductPiece('Miel sans espèce', 4.0, ['plant' => NULL]);

		$eSale = $this->prepareCompositionCreate($eComposition);
		$xpath = $this->renderComposition($eSale);

		$eSalePast = $this->createCompositionFromInput($eSale, ['deliveredAt' => date('Y-m-d', strtotime(\Clock::date().' -1 day'))] + $this->getInput([
			$this->typeCard($xpath, $eProductIn, ['number' => 1, 'unitPrice' => 1.2, 'price' => 1.2]),
			$this->typeCard($xpath, $eProductWithoutPlant, ['number' => 1, 'unitPrice' => 4.0, 'price' => 4.0]),
		]));

		$this->assertTrue($eSalePast->notEmpty(), 'la composition passée est créée');

		$xpath = $this->renderComposition($this->prepareCompositionCreate($eComposition));

		$composed = array_values(array_filter($this->getSuggestions($xpath), fn(array $suggestion) => $suggestion['value'] === 'composed'));
		$this->assertEquals(1, count($composed), 'le filtre des dernières compositions');
		$this->assertEquals('Vendus récemment', $composed[0]['group'] ?? NULL, 'en tête de la famille des ventes, qu\'il exclut');
		$this->assertEquals(0, $xpath->query('//*[@id="stall-search"]//*[contains(concat(" ", @class, " "), " util-omnibox-token ")][not(ancestor::template)]')->length, 'aucun filtre posé, l\'étal s\'ouvre sur tout le catalogue');

		$this->assertEquals('1', $this->getCard($xpath, $eProductIn)->getAttribute('data-composed'), 'son espèce était dans la dernière composition');
		$this->assertFalse($this->getCard($xpath, $eProductOut)->hasAttribute('data-composed'), 'son espèce n\'y était pas');
		$this->assertEquals('1', $this->getCard($xpath, $eProductWithoutPlant)->getAttribute('data-composed'), 'sans espèce, le produit lui-même était dans la dernière composition');

	}

	/**
	 * Chaque carte du jeton dit dans combien des dernières compositions son espèce entre, de quoi les ranger de la plus
	 * à la moins composée (`SellingStall.arrange()`).
	 */
	public function testCompositionReturnsRank(): void {

		$eComposition = $this->createComposition('Panier du rang', 12.0);
		$eProductTwice = $this->createProductPiece('Carotte du rang', 1.2, ['plant' => $this->createPlant('Carotte')]);
		$eProductOnce = $this->createProductPiece('Poireau du rang', 1.5, ['plant' => $this->createPlant('Poireau')]);

		foreach([[-2, [$eProductTwice, $eProductOnce]], [-1, [$eProductTwice]]] as [$days, $products]) {

			$eSale = $this->prepareCompositionCreate($eComposition);
			$xpath = $this->renderComposition($eSale);

			$eSalePast = $this->createCompositionFromInput($eSale, ['deliveredAt' => date('Y-m-d', strtotime(\Clock::date().' '.$days.' days'))] + $this->getInput(
				array_map(fn(\product\Product $eProduct) => $this->typeCard($xpath, $eProduct, ['number' => 1, 'unitPrice' => 1.0, 'price' => 1.0]), $products)
			));

			$this->assertTrue($eSalePast->notEmpty(), 'la composition passée est créée');

		}

		$xpath = $this->renderComposition($this->prepareCompositionCreate($eComposition));

		$this->assertEquals('2', $this->getCard($xpath, $eProductTwice)->getAttribute('data-composed'), 'dans les deux compositions');
		$this->assertEquals('1', $this->getCard($xpath, $eProductOnce)->getAttribute('data-composed'), 'dans une seule');
		$this->assertEquals(1, $xpath->query('//*[@id="stall-composed"]')->length, 'le tableau où le jeton range ses lignes');

	}

	/** Une composition enregistrée ouvre son bon préchargé de ses articles, aux valeurs enregistrées. */
	public function testCompositionUpdate(): void {

		$eComposition = $this->createComposition('Panier du rendu', 12.0);
		$eProduct = $this->createProductPiece('Salade du panier', 1.2);
		$eProductOther = $this->createProductPiece('Radis hors du panier', 1.5);

		$eSale = $this->prepareCompositionCreate($eComposition);
		$xpath = $this->renderComposition($eSale);

		$eSale = $this->createCompositionFromInput($eSale, ['deliveredAt' => $this->getCompositionDay()] + $this->getInput([
			$this->typeCard($xpath, $eProduct, ['number' => 2, 'unitPrice' => 1.4, 'price' => 2.8]),
		]));

		if($eSale->empty()) {
			return;
		}

		$xpath = $this->renderComposition($this->prepareCompositionUpdate($eSale));

		$this->assertEquals(1, $xpath->query('//div[@id="stall-rows"]/div[@id="stall-row-'.$eProduct['id'].'"]')->length, 'la ligne du produit au bon');
		$this->assertEquals(0, $xpath->query('//div[@id="stall-rows"]/div[@id="stall-row-'.$eProductOther['id'].'"]')->length);

		$fields = $this->getTicketFields($xpath);
		$this->assertEquals(['2', '1.4', '2.8'], [$this->getField($fields, 'number', $eProduct['id']), $this->getField($fields, 'unitPrice', $eProduct['id']), $this->getField($fields, 'price', $eProduct['id'])], 'les valeurs enregistrées');
		$this->assertFalse($this->hasField($fields, 'number', $eProductOther['id']), 'un produit hors du panier ne poste rien');

	}

	/**
	 * La recherche de l'étal : une omnibox en mode local, dont la liste porte les filtres par famille, chaque valeur sous
	 * son genre (`SellingStall.getFilters()`). Aucun n'est posé d'office, et le bout du champ dit le nombre de produits.
	 */
	public function testTools(): void {

		$eCategory = new \product\Category([
			'structure' => $this->eStructure,
			'name' => 'Légumes du décor '.uniqid(),
			'icon' => NULL
		]);

		\product\CategoryLib::create($eCategory);

		$eProductInCategory = $this->createProductPiece('Courge de la barre', 2.0, ['category' => $eCategory]);
		$this->createProductPiece('Radis de la barre', 1.0, ['category' => $eCategory]);

		$eSale = $this->prepareCreateCollection($this->createSaleDraft($this->getCustomerOther()));

		// Deux catalogues, sans passer par leur création
		$eSale['cCatalogSearch'] = new \Collection([
			901 => new \catalog\Catalog(['id' => 901, 'name' => 'Magasins']),
			902 => new \catalog\Catalog(['id' => 902, 'name' => 'Restaurants']),
		]);

		$panel = new ItemUi()->createCollectionBySale($eSale['structure'], $eSale);
		$xpath = $this->parse($panel->body, (string)$panel->footer);

		$box = $xpath->query('//*[@id="stall"]//*[@id="stall-search"]')->item(0);
		$this->assertTrue($box !== NULL, 'le champ de recherche');
		$this->assertTrue(str_contains(' '.$box->getAttribute('class').' ', ' util-omnibox-md '), 'au rayon des jetons');
		$this->assertTrue($box->hasAttribute('data-inline'), 'il reste à sa place au doigt');
		$this->assertTrue($box->hasAttribute('data-single-by-group'), 'un filtre par famille, le nouveau remplace l\'ancien');
		$this->assertTrue($box->hasAttribute('data-family-aside'), 'les titres de famille à gauche de leurs filtres, comme la recherche des factures');
		$this->assertEquals(['Vendus récemment'], json_decode($box->getAttribute('data-chips'), TRUE), 'les périodes de vente en puces');

		$this->assertEquals(0, $xpath->query('//*[@data-bought]')->length);
		$this->assertEquals(0, $xpath->query('.//*[contains(concat(" ", @class, " "), " util-omnibox-token ")][not(ancestor::template)]', $box)->length, 'aucun filtre posé, l\'étal s\'ouvre sur tout le catalogue');
		$this->assertEquals(p("{value} produit", "{value} produits", $eSale['cProduct']->count()), $xpath->query('.//*[contains(concat(" ", @class, " "), " util-omnibox-count ")]', $box)->item(0)?->textContent, 'le nombre de produits au repos');

		$suggestions = $this->getSuggestions($xpath);

		// Les catégories, chacune avec son nombre de produits, que le script recompte sous les autres filtres
		$category = array_values(array_filter($suggestions, fn(array $suggestion) => $suggestion['value'] === 'category:'.$eCategory['id']));
		$this->assertEquals(1, count($category), 'la catégorie dans la liste');
		$this->assertEquals('Catégorie', $category[0]['group']);
		$this->assertEquals($eCategory['name'], $category[0]['label']);
		$this->assertEquals('2', $category[0]['detail'], 'les produits de la catégorie');
		$this->assertEquals((string)$eCategory['id'], $this->getCard($xpath, $eProductInCategory)->getAttribute('data-category'), 'la carte porte la valeur de sa catégorie');

		if($eSale['cProduct']->match(fn($eProduct) => $eProduct['category']->empty())) {
			$this->assertEquals(['Non catégorisé'], array_column(array_filter($suggestions, fn(array $suggestion) => $suggestion['value'] === 'category:empty'), 'label'), 'les produits sans catégorie, sous leur clé');
		}

		// Les catalogues, dont le jeton dit qu'il en est un
		$catalogs = array_values(array_filter($suggestions, fn(array $suggestion) => str_starts_with($suggestion['value'], 'catalog:')));
		$this->assertEquals(['catalog:901', 'catalog:902'], array_column($catalogs, 'value'));
		$this->assertEquals(['Magasins', 'Restaurants'], array_column($catalogs, 'label'));
		$this->assertEquals(['Catalogue Magasins', 'Catalogue Restaurants'], array_column($catalogs, 'token'));
		$this->assertEquals(['Catalogue'], array_values(array_unique(array_column($catalogs, 'group'))));

		// Chaque valeur dit son genre, que le script lit sur le jeton
		foreach($suggestions as $suggestion) {
			$this->assertEquals(1, preg_match('/^(composed|sold:\d+|category:(\d+|empty)|catalog:\d+)$/', $suggestion['value']), 'la valeur '.$suggestion['value'].' dit son genre');
		}

	}

	/** Une seule catégorie ne filtrerait rien, et une vente sans catalogue n'a pas leur famille. */
	public function testToolsWithoutFamilies(): void {

		$eSale = $this->prepareCreateCollection($this->createSaleDraft($this->getCustomerOther()));

		$eSale['cProduct'] = $eSale['cProduct']->find(fn($eProduct) => $eProduct['category']->empty());
		$eSale['cCatalogSearch'] = new \Collection();

		if($this->assertDecorPresent($eSale['cProduct']->notEmpty(), 'des produits sans catégorie') === FALSE) {
			return;
		}

		$panel = new ItemUi()->createCollectionBySale($eSale['structure'], $eSale);
		$values = array_column($this->getSuggestions($this->parse($panel->body, (string)$panel->footer)), 'value');

		$this->assertEquals([], array_filter($values, fn(string $value) => str_starts_with($value, 'category:') or str_starts_with($value, 'catalog:')), 'ni catégorie ni catalogue');

	}

	/** Un achat prend l'étal, au même prix que la liste d'aujourd'hui. */
	public function testPurchase(): void {

		$eProduct = $this->createProductPiece('Plant acheté', 0.8, ['proPrice' => 0.8]);

		$eSale = $this->createSale($this->getCustomerPro(), [
			'profile' => Sale::PURCHASE,
			'preparationStatus' => Sale::DRAFT,
			'taxes' => Sale::EXCLUDING,
		]);

		$this->assertTrue(StallUi::accept($eSale));

		$xpath = $this->renderCreateCollection($eSale);

		$fields = $this->getCardFields($xpath, $eProduct);

		$form = new \util\FormUi();
		$list = $this->parse(new ItemUi()->getCreateByCategoryField($form, $eSale, $eSale['cProduct']), '');

		$listPrice = NULL;
		foreach($list->query('//input[starts-with(@name, "unitPrice['.$eProduct['id'].']")]') as $node) {
			$listPrice = $node->getAttribute('value');
		}

		$this->assertTrue($listPrice !== NULL, 'la liste porte le prix unitaire');
		$this->assertEquals($listPrice, $this->getField($fields, 'unitPrice', $eProduct['id']), 'le même prix que la liste');

	}

	/**
	 * Les filtres que la recherche propose, tels que le rendu les donne au script.
	 */
	private function getSuggestions(\DOMXPath $xpath): array {
		return json_decode($xpath->query('//*[@id="stall-search"]')->item(0)?->getAttribute('data-suggestions') ?? '[]', TRUE);
	}

	private function getSuggestionValues(\DOMXPath $xpath, string $value): array {
		return array_values(array_filter(array_column($this->getSuggestions($xpath), 'value'), fn(string $one) => $one === $value));
	}

	private function hasField(array $fields, string $property, int $id): bool {
		return $this->getField($fields, $property, $id) !== NULL;
	}

	private function getField(array $fields, string $property, int $id): ?string {

		foreach($fields as $name => $value) {
			if(str_starts_with($name, $property.'['.$id.']')) {
				return $value;
			}
		}

		return NULL;

	}

}
