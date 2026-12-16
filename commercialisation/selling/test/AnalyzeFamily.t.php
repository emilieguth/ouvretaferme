<?php
namespace selling;

/**
 * Lot 3 · les statistiques de vente s'agrègent par famille, sur l'axe `Item.productVariantOf`.
 *
 * Ce que ce fichier garde, et que le code ne peut pas rappeler à qui l'enfreindra :
 *
 *  - la **transparence est structurelle**. `productVariantOf` vaut le produit lui-même quand il
 *    n'est pas une variante, donc grouper dessus rend, sur une structure sans aucune famille,
 *    exactement la table d'avant. C'est ce qui autorise le basculement sans drapeau d'affichage,
 *    et c'est la première chose qui casserait si quelqu'un rendait la colonne nullable en écriture.
 *  - **plusieurs entrées, un seul agrégat**. `AnalyzeLib::getProducts()` est privée et sert la
 *    structure, la boutique, le client, la vente et les sous-lignes d'une famille. Le défaut
 *    `$family = TRUE` ne vaut que pour la structure ; les autres passent `FALSE` explicitement, et
 *    une entrée ajoutée sans le dire basculerait un écran que personne n'a recensé. Le test dérive
 *    la liste du code et refuse une signature qui n'annonce pas son axe.
 *  - **le chiffre d'affaires s'additionne, les quantités s'empilent par unité et ne se convertissent
 *    jamais** (P1 de la planche, validé le 2026-09-01). Deux variantes au kilo font une ligne ; une
 *    au kilo et une à la pièce en font deux, sous la même famille.
 *
 * Le test pose ses propres produits et ses propres ventes, livrées dans l'année YEAR, et ne lit
 * dans la base que le décor : la structure 7 et son administrateur. Il choisissait d'abord deux
 * produits parmi les ventes réelles de la structure, qui changent à chaque reprise de la base de
 * développement.
 *
 * Le rattachement, lui, passe par le **geste réel** et non par une écriture à la main :
 * `VariantLib::enable()` puis un rattachement de variante, qui réécrivent l'historique par
 * `ItemLib::updateProductVariantOf()`. Un décor posé à la main ne prouve rien du geste qui le pose
 * en vrai — c'est le premier des cinq pièges du chantier, et il a déjà coûté trois défauts le
 * 2026-09-06.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=AnalyzeFamily
 */
class AnalyzeFamilyTest extends \catalog\CatalogFixtureTest {

	/**
	 * L'année des ventes posées par le test : antérieure à l'existence du produit, donc aucune vente
	 * ne peut l'atteindre autrement que par ici, et révolue, donc aucune horloge ne la périme.
	 */
	const YEAR = 2012;

	/**
	 * Les écritures directes sur le modèle `Item` hors `ItemLib` qui peuvent poser l'axe : insertions,
	 * et mises à jour qui nomment le produit. Par fichier (chemin depuis le package) et méthode, avec
	 * la façon dont chacune pose `productVariantOf`.
	 *
	 * `ItemLib` pose l'axe à la création (`prepareCreate()`) et le réécrit quand une famille bouge
	 * (`updateProductVariantOf()`). Une écriture qui le contourne doit le poser elle-même : oubliée,
	 * la ligne sort de toutes les statistiques par produit sans aucune erreur. Cas vu en production
	 * le 2026-09-05 : la copie des fermes école a écrit 7 868 lignes sans axe, et l'onglet « Par
	 * produit » des structures 2 et 3 affichait « Aucune vente ».
	 */
	const WRITES = [
		// Les ingrédients d'une composition sont bâtis par ItemLib::buildIngredients(), qui reprend
		// l'axe de la ligne copiée.
		'selling/lib/Sale.l.php::recalculateComposition' => 'axe posé par ItemLib::buildIngredients()',
		// La copie des fermes école agrège les ventes de la source en SQL, et lit l'axe dans la même
		// requête (COALESCE(p.variantOf, p.id), décalé comme le produit).
		'selling/lib/School.l.php::writeAggregated' => 'axe lu par aggregate()',
	];

	protected function getTransactionModel(): \ModuleModel {
		return new ItemModel();
	}


	/**
	 * L'inventaire des entrées de l'agrégat produit.
	 *
	 * Dérivé du code par réflexion, et non recopié : c'est un test-sentinelle, il vérifie un
	 * inventaire, pas un comportement. Une cinquième entrée ajoutée demain le fera échouer en la
	 * nommant, ce qu'aucune consigne écrite n'obtiendrait de quelqu'un qui travaille dans un autre
	 * paquet des mois plus tard.
	 *
	 * La déclaration porte la raison de chaque entrée, y compris quand la réponse est « ne bascule
	 * pas » : un trou déclaré se lit, un trou tu se découvre en production.
	 */
	const ENTRIES = [
		// L'écran de la planche. Ne prend PAS d'argument $family et ne doit jamais en prendre :
		// index.p.php l'appelle deux fois, pour N et pour N-1, et la colonne de comparaison
		// s'apparie par la clé de collection. Deux axes différents ne s'apparieraient sur rien.
		'getStructureProducts' => TRUE,
		// Q-B tranchée le 2026-09-07 : « Partout — une famille se lit comme une famille
		// sur tous les écrans ». L'analyse d'une boutique et celle d'un client suivent donc la
		// direction A, comme celle de la structure.
		'getShopProducts' => TRUE,
		'getCustomerProducts' => TRUE,
		// Le cumul d'une période que lit l'API (`saleItemStats`) : les chiffres des onglets Produits et Boutiques,
		// donc leur axe.
		'getProductsBetween' => TRUE,
		// Le marché garde une ligne par variante (planche, § Marché) : chaque variante est une
		// vraie ligne de stand. MarketLib::getItemStats() est de surcroît indexé par produit réel.
		'getSaleProducts' => FALSE,
		// Les sous-lignes d'une famille dépliée. C'est l'entrée qui doit rester sur l'axe brut par
		// nature : son objet est précisément de montrer ce que la tête agrège.
		'getStructureProductVariants' => FALSE,
		// Le bloc « Ventes par variante » de l'écran de statistiques d'un produit (section 9 de la
		// planche). Même raison : il montre le détail de ce que la fiche agrège au-dessus.
		'getProductVariants' => FALSE,
	];

	/**
	 * Même inventaire pour l'agrégat mensuel, qui porte le même axe et le même risque.
	 *
	 * Sa clé de collection est l'identifiant de l'axe : une tête lue avec l'index des variantes,
	 * ou l'inverse, rend douze cellules vides sans lever la moindre erreur.
	 */
	const ENTRIES_MONTHLY = [
		// L'écran de la planche, en vue mensuelle.
		'getMonthlyStructureProducts' => TRUE,
		// Q-B, comme son jumeau annuel : l'index mensuel doit porter le même axe que la table
		// qu'il remplit, sinon les douze cellules d'une famille restent vides sans erreur.
		'getMonthlyShopProducts' => TRUE,
		// Les douze cellules d'une sous-ligne, indexées par variante.
		'getMonthlyStructureProductVariants' => FALSE,
	];

	public function testProductAggregateEntriesAreAllDeclared(): void {

		$this->assertAggregateEntries('getProducts', self::ENTRIES);
		$this->assertAggregateEntries('getMonthlyProducts', self::ENTRIES_MONTHLY);

	}

	private function assertAggregateEntries(string $aggregate, array $entries): void {

		$this->assertFalse(new \ReflectionMethod(AnalyzeLib::class, $aggregate)->isPublic(), $aggregate.'() doit rester privée : c\'est ce qui borne ses entrées à ce fichier');

		$found = [];

		foreach(new \ReflectionClass(AnalyzeLib::class)->getMethods(\ReflectionMethod::IS_PUBLIC) as $mMethod) {

			$body = $this->getMethodBody($mMethod);

			if(preg_match('/self::'.$aggregate.'\(/', $body) === 1) {
				$found[$mMethod->getName()] = (preg_match('/family:\s*FALSE/', $body) === 0);
			}

		}

		$declared = array_keys($entries);
		$actual = array_keys($found);

		sort($declared);
		sort($actual);

		$this->assertEquals(
			$declared,
			$actual,
			'entrées de '.$aggregate.'() non déclarées : '.implode(', ', array_diff(array_keys($found), array_keys($entries))).
			' · déclarations devenues fausses : '.implode(', ', array_diff(array_keys($entries), array_keys($found)))
		);

		foreach($entries as $method => $family) {
			$this->assertEquals($family, $found[$method], $method.' a changé d\'axe d\'agrégation sans que la déclaration bouge');
		}

	}

	/**
	 * `getStructureProducts()` ne doit jamais exposer $family.
	 *
	 * Contrainte de code et non de maquette : `index.p.php` l'appelle pour N et pour N-1, et
	 * `AnalyzeUi::getBestProductsTable()` apparie les deux collections par leur clé, qui contient
	 * l'identifiant de l'axe. Exposer le drapeau rendrait possible une divergence qui viderait
	 * silencieusement toute la colonne de comparaison.
	 */
	public function testComparisonAxisCannotDiverge(): void {

		foreach(new \ReflectionMethod(AnalyzeLib::class, 'getStructureProducts')->getParameters() as $mParameter) {
			$this->assertDiffer('family', $mParameter->getName(), 'exposer $family ici rend la colonne N-1 cassable');
		}

	}

	/**
	 * Un produit sans variante garde exactement sa ligne d'avant.
	 *
	 * C'est la transparence, mesurée là où elle se joue : le total de la ligne famille d'un produit
	 * ordinaire est celui que rend l'agrégat par unité sur ce seul produit, sur l'axe brut. Les deux
	 * requêtes ne partagent ni leur groupe ni leur filtre d'entrée ; si l'axe déplaçait quoi que ce
	 * soit, elles divergeraient.
	 *
	 * Le contrôle sait trouver : `testFamilyLineSumsTurnoverOfItsVariants()` fait bel et bien
	 * diverger les deux dès qu'une famille existe.
	 */
	public function testFamilyAxisIsTransparentForAnOrdinaryProduct(): void {

		[$eProduct] = $this->createSoldProducts([$this->getUnitKg()]);

		$turnoverOwn = 0;

		foreach(AnalyzeLib::getProductUnits($eProduct, self::YEAR) as $eItemUnit) {
			$turnoverOwn += $eItemUnit['turnover'];
		}

		$this->assertTrue($turnoverOwn > 0, 'le contrôle sait trouver : le produit vend en '.self::YEAR);

		$turnovers = $this->getTurnoverByFamily();

		$this->assertTrue(array_key_exists($eProduct['id'], $turnovers), 'un produit sans variante doit tenir sa propre ligne');
		$this->assertEquals(round($turnoverOwn, 2), round($turnovers[$eProduct['id']], 2), 'l\'axe famille a déplacé le total d\'un produit ordinaire');

	}

	/**
	 * Le geste réel : activer les variantes, puis y rattacher un second produit qui vend déjà.
	 *
	 * Les deux produits vendent au **kilo** tous les deux : leurs quantités s'empilent
	 * donc sur une seule ligne, et c'est le cas que la planche dessine en tête.
	 */
	public function testFamilyLineSumsTurnoverOfItsVariants(): void {

		[$eProductFirst, $eProductSecond] = $this->createSoldProducts([$this->getUnitKg(), $this->getUnitKg()]);

		$before = $this->getTurnoverByFamily();

		$this->assertTrue(array_key_exists($eProductFirst['id'], $before), 'le contrôle sait trouver : le produit vend avant le geste');
		$this->assertTrue(array_key_exists($eProductSecond['id'], $before), 'le contrôle sait trouver : le second produit vend aussi');

		$eProductPrincipal = $this->enableVariants($eProductFirst);
		$this->attachVariant($eProductSecond, $eProductPrincipal);

		$after = $this->getTurnoverByFamily();

		$this->assertFalse(array_key_exists($eProductFirst['id'], $after), 'la variante ne tient plus sa propre ligne');
		$this->assertFalse(array_key_exists($eProductSecond['id'], $after), 'la seconde variante non plus');
		$this->assertTrue(array_key_exists($eProductPrincipal['id'], $after), 'la famille n\'a pas de ligne');

		$this->assertEquals(
			round($before[$eProductFirst['id']] + $before[$eProductSecond['id']], 2),
			round($after[$eProductPrincipal['id']], 2),
			'le chiffre d\'affaires de la famille n\'est pas la somme de ses variantes'
		);

	}

	/** Les sous-lignes d'une famille : le principal n'y figure pas, ses variantes si. */
	public function testVariantRowsAreTheMembersOfTheFamily(): void {

		[$eProductFirst, $eProductSecond] = $this->createSoldProducts([$this->getUnitKg(), $this->getUnitKg()]);

		$eProductPrincipal = $this->enableVariants($eProductFirst);
		$this->attachVariant($eProductSecond, $eProductPrincipal);

		$ccItemVariant = AnalyzeLib::getStructureProductVariants($this->eStructure, new \Collection([$eProductPrincipal]), self::YEAR);

		$cItemVariant = new \Collection();

		foreach($ccItemVariant as $cItemVariantByUnit) {
			foreach($cItemVariantByUnit as $key => $eItem) {
				$cItemVariant[$key] = $eItem;
			}
		}

		$products = [];

		foreach($cItemVariant as $eItem) {
			$products[$eItem['product']['id']] = TRUE;
		}

		$this->assertTrue(array_key_exists($eProductFirst['id'], $products), 'la première variante n\'a pas de sous-ligne');
		$this->assertTrue(array_key_exists($eProductSecond['id'], $products), 'la seconde variante n\'a pas de sous-ligne');
		$this->assertFalse(array_key_exists($eProductPrincipal['id'], $products), 'le contenant ne vend jamais, il n\'a pas de sous-ligne');

	}

	/**
	 * Deux unités différentes dans une même famille font deux lignes, jamais une conversion.
	 *
	 * P1 de la planche. `variantConversion` est une équivalence de **stock**, pas de vente : s'en
	 * servir ici ferait dire au chiffre d'affaires une quantité que personne n'a vendue.
	 */
	public function testTwoUnitsInAFamilyStayOnTwoLines(): void {

		[$eProductFirst, $eProductSecond] = $this->createSoldProducts([$this->getUnitKg(), $this->getUnitPiece()]);

		$eProductPrincipal = $this->enableVariants($eProductFirst);
		$this->attachVariant($eProductSecond, $eProductPrincipal);

		$lines = 0;
		$units = [];

		foreach(AnalyzeLib::getStructureProducts($this->eStructure, self::YEAR, NULL, NULL, AnalyzeLib::getSearch($this->eStructure)) as $eItem) {

			if($eItem['product']->is($eProductPrincipal)) {
				$lines++;
				$units[] = $eItem['unit']->empty() ? NULL : $eItem['unit']['id'];
			}

		}

		$this->assertEquals(2, $lines, 'la famille devrait tenir une ligne par unité');
		$this->assertEquals(count($units), count(array_unique($units)), 'deux lignes de la même unité : le groupe a perdu l\'unité');

	}

	/**
	 * `ItemLib` pose l'axe d'agrégation à la création et le réécrit quand la famille bouge.
	 *
	 * `ItemLib::getProductVariantOf()` en donne la définition : le principal quand la ligne est une
	 * variante, le produit lui-même sinon. **Le lot 3 a changé le coût de l'oubli** : avant lui, une
	 * ligne sans axe coûtait une ligne de tableau ; depuis qu'il groupe dessus, elle sort de l'écran.
	 *
	 * Les lignes écrites hors `ItemLib` ne se vérifient pas ici mais dans
	 * `testEveryDirectItemWriteIsDeclared()` : lire toute la base rendait le test dépendant de la
	 * sauvegarde importée, et il échouait sur des données de production alors que le code était juste.
	 */
	public function testItemLibCarriesTheAggregationAxis(): void {

		$eProductFirst = $this->createProductForFamily('Ai axe première', $this->getUnitKg());
		$eProductSecond = $this->createProductForFamily('Ai axe seconde', $this->getUnitKg());

		$this->sell([$eProductFirst, $eProductSecond]);

		$this->assertEquals([$eProductFirst['id']], $this->getAxes($eProductFirst), 'un produit ordinaire est son propre axe');

		$eProductPrincipal = $this->enableVariants($eProductFirst);
		$this->attachVariant($eProductSecond, $eProductPrincipal);

		$this->assertEquals([$eProductPrincipal['id']], $this->getAxes($eProductFirst), 'l\'activation des variantes réécrit l\'historique');
		$this->assertEquals([$eProductPrincipal['id']], $this->getAxes($eProductSecond), 'le rattachement réécrit l\'historique');

		$this->sell([$eProductSecond]);

		$this->assertEquals([$eProductPrincipal['id']], $this->getAxes($eProductSecond), 'une ligne vendue après le rattachement naît sur l\'axe du principal');

	}

	/**
	 * Test-sentinelle : toute écriture directe sur le modèle `Item` hors `ItemLib` est déclarée dans
	 * WRITES, avec la façon dont elle pose l'axe.
	 *
	 * Lu avec l'analyseur lexical de PHP : chaque `->insert(`, et chaque `->update(` dont l'instruction
	 * nomme `product` ou `productVariantOf`, dont la chaîne part de `Item::model()`, de
	 * `new ItemModel()` ou d'une variable affectée depuis l'un d'eux. Une mise à jour qui n'écrit pas le
	 * produit ne déplace pas l'axe. Ne sont pas lus : `ItemLib` et le modèle généré dont il hérite, les
	 * tests, et les scripts personnels (`perso/`, hors git).
	 */
	public function testEveryDirectItemWriteIsDeclared(): void {

		$found = [];

		foreach($this->getFiles() as $path => $file) {

			if(in_array($path, ['selling/lib/Item.l.php', 'selling/module/Item.m.php'], TRUE)) {
				continue;
			}

			foreach($this->scanItemWrites(file_get_contents($file)) as $function) {
				$found[$path.'::'.$function] = TRUE;
			}

		}

		$this->assertEquals(
			[],
			array_keys(array_diff_key($found, self::WRITES)),
			'écritures directes sur Item hors ItemLib non déclarées dans WRITES : posent-elles productVariantOf ?'
		);

		$this->assertEquals(
			[],
			array_keys(array_diff_key(self::WRITES, $found)),
			'déclarations de WRITES qui ne correspondent plus à aucune écriture'
		);

	}

	/**
	 * La clé PHP d'une ligne est celle que la requête a construite en SQL.
	 *
	 * Depuis que le dépliage est rangé par ligne et non par produit, tout tient sur l'égalité de
	 * deux expressions écrites à deux endroits : le `CONCAT()` de `getProducts()`, qui devient
	 * l'index de la collection et donc l'identifiant du `<tbody>`, et `getProductKey()`, qui
	 * remplit les paquets de sous-lignes et lit le paramètre d'URL.
	 *
	 * Les faire diverger — un séparateur, un `COALESCE`, un ordre — ferait atterrir les sous-lignes
	 * sous une clé que personne ne cherche : `<tbody>` vide, chevron bloqué sur « Afficher »,
	 * aucune erreur PHP et aucun test rouge. C'est exactement le genre d'invariant qu'une consigne
	 * écrite n'atteint pas et qu'un test attrape au bon moment.
	 */
	public function testTheRowKeyIsTheOneTheQueryBuilt(): void {

		[$eProductFirst, $eProductSecond] = $this->createSoldProducts([$this->getUnitKg(), $this->getUnitPiece()]);

		$eProductPrincipal = $this->enableVariants($eProductFirst);
		$this->attachVariant($eProductSecond, $eProductPrincipal);

		$rowsFamily = 0;
		$divergences = [];

		foreach(AnalyzeLib::getStructureProducts($this->eStructure, self::YEAR, NULL, NULL, AnalyzeLib::getSearch($this->eStructure)) as $key => $eItem) {

			$keyPhp = AnalyzeLib::getProductKey($eItem['product'], $eItem['unit']);

			if($keyPhp !== $key) {
				$divergences[] = $key.' ≠ '.$keyPhp;
			}

			if($eItem['product']->is($eProductPrincipal)) {
				$rowsFamily++;
			}

		}

		$this->assertEquals(2, $rowsFamily, 'le contrôle sait trouver : la famille posée tient une ligne par unité');

		$this->assertEquals(
			[],
			$divergences,
			'la clé PHP a divergé de celle que la requête construit, les sous-lignes n\'atterriraient nulle part : '.implode(' · ', array_slice($divergences, 0, 5))
		);

	}

	/**
	 * Chaque tête reçoit les seules sous-lignes de SON unité.
	 *
	 * La table tient une ligne par (famille, unité) : ranger les sous-lignes sous la seule famille
	 * les faisait apparaître sous chacune de ses unités, avec une somme qui n'était celle d'aucune
	 * des deux têtes, et faisait porter le même identifiant HTML à deux `<tbody>`. C'est le défaut
	 * que la relecture du 2026-09-07 a trouvé à l'écran et que le Lib seul ne montrait pas.
	 */
	public function testEachHeadOnlyGetsItsOwnUnitVariants(): void {

		[$eProductFirst, $eProductSecond] = $this->createSoldProducts([$this->getUnitKg(), $this->getUnitPiece()]);

		$eProductPrincipal = $this->enableVariants($eProductFirst);
		$this->attachVariant($eProductSecond, $eProductPrincipal);

		$ccItemVariant = AnalyzeLib::getStructureProductVariants($this->eStructure, new \Collection([$eProductPrincipal]), self::YEAR);

		$this->assertEquals(2, $ccItemVariant->count(), 'une famille à deux unités doit tenir deux paquets de sous-lignes');

		foreach($ccItemVariant as $keyFamily => $cItemVariant) {

			$this->assertTrue($cItemVariant->notEmpty(), 'un paquet de sous-lignes ne doit jamais être vide');

			foreach($cItemVariant as $eItem) {

				$this->assertEquals(
					$keyFamily,
					AnalyzeLib::getProductKey($eProductPrincipal, $eItem['unit']),
					'une sous-ligne est rangée sous une tête qui n\'est pas la sienne'
				);

			}

		}

	}

	/**
	 * La vue mensuelle retrouve les ventes d'un produit sans unité.
	 *
	 * L'ORM range un article sans unité sous la clé vide de la collection mensuelle
	 * (`Module::addToCollection()`). La table la cherchait sous NULL, ce que PHP 8.5 refuse comme
	 * clé : la page d'analyse levait pour tout produit vendu sans unité.
	 */
	public function testMonthlyTableFindsAProductWithoutUnit(): void {

		[$eProduct] = $this->createSoldProducts([new \product\Unit()]);

		$search = AnalyzeLib::getSearch($this->eStructure);

		$cItemProduct = AnalyzeLib::getStructureProducts($this->eStructure, self::YEAR, NULL, NULL, $search)
			->find(fn($eItem) => $eItem['product']->is($eProduct));

		$this->assertEquals(1, $cItemProduct->count(), 'le produit vendu sans unité tient une ligne');
		$this->assertTrue($cItemProduct->first()['unit']->empty(), 'la ligne n\'a pas d\'unité');

		$cItemProductMonthly = AnalyzeLib::getMonthlyStructureProducts($this->eStructure, self::YEAR, $search);

		$deprecations = [];

		set_error_handler(function(int $level, string $message) use(&$deprecations) {
			$deprecations[] = $message;
			return TRUE;
		}, E_DEPRECATED);

		try {
			$html = new AnalyzeUi()->getBestProductsTable($cItemProduct, self::YEAR, $cItemProductMonthly, 'quantity');
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $deprecations, 'la table ne lit aucune clé nulle');

		preg_match_all('/<td class="text-(?:end|center) analyze-month-value">(.*?)<\/td>/', $html, $cells);

		$this->assertEquals(12, count($cells[1]), 'une cellule par mois');
		$this->assertEquals('2', trim($cells[1][5]), 'les deux unités vendues en juin sont dans la cellule de juin');

	}

	/**
	 * La vue mensuelle des espèces retrouve aussi les ventes sans unité, rangées par l'ORM sous un
	 * numéro et non sous la clé vide, puisque l'unité est le dernier niveau de leur index.
	 */
	public function testMonthlyPlantTableFindsASaleWithoutUnit(): void {

		$ePlant = \plant\Plant::model()
			->select('id')
			->whereStructure($this->eStructure)
			->whereStatus(\plant\Plant::ACTIVE)
			->get();

		$this->assertTrue($ePlant->notEmpty(), 'le décor porte une espèce active');

		if($ePlant->empty()) {
			return;
		}

		$eProduct = $this->createProduct('Ai espèce sans unité '.uniqid(), [
			'unit' => new \product\Unit(),
			'plant' => $ePlant,
			'privatePrice' => 3.0,
			'proPrice' => 2.0,
		]);

		$this->sell([$eProduct]);

		$search = AnalyzeLib::getSearch($this->eStructure);

		$cPlant = AnalyzeLib::getStructurePlants($this->eStructure, self::YEAR, NULL, NULL, $search)
			->find(fn($ePlantSold) => $ePlantSold->is($ePlant));

		$this->assertEquals(1, $cPlant->count(), 'l\'espèce vendue tient une ligne');

		$cccItemPlantMonthly = AnalyzeLib::getMonthlyStructurePlants($this->eStructure, self::YEAR, $search);

		$deprecations = [];

		set_error_handler(function(int $level, string $message) use(&$deprecations) {
			$deprecations[] = $message;
			return TRUE;
		}, E_DEPRECATED);

		try {
			$html = (fn() => $this->getBestPlantsTable($cPlant, AnalyzeFamilyTest::YEAR, $cccItemPlantMonthly, 'quantity'))->call(new AnalyzeUi());
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([], $deprecations, 'la table ne lit aucune clé nulle');

		preg_match_all('/<td class="text-(?:end|center) analyze-month-value">(.*?)<\/td>/s', $html, $cells);

		$this->assertEquals(12, count($cells[1]), 'une cellule par mois');
		$this->assertEquals('2', trim(strip_tags($cells[1][5])), 'les deux unités vendues en juin sont dans la cellule de juin');

	}

	/**
	 * Une vente sans unité d'une espèce ne prend pas la place d'une autre unité du même mois.
	 *
	 * Indexée par l'unité, la vente sans unité prenait au dernier niveau la clé qui suit la plus
	 * grande de la liste, celle d'une unité créée juste après l'autre, et l'une des deux lignes
	 * effaçait l'autre selon l'ordre où la base les rendait.
	 */
	public function testMonthlyPlantKeepsEachUnitApart(): void {

		$ePlant = \plant\Plant::model()
			->select('id')
			->whereStructure($this->eStructure)
			->whereStatus(\plant\Plant::ACTIVE)
			->get();

		$this->assertTrue($ePlant->notEmpty(), 'le décor porte une espèce active');

		if($ePlant->empty()) {
			return;
		}

		$eUnitFirst = $this->createUnit('Ai un '.substr(uniqid(), -6));
		$eUnitNext = $this->createUnit('Ai deux '.substr(uniqid(), -6));

		$this->assertEquals($eUnitFirst['id'] + 1, $eUnitNext['id'], 'le contrôle sait trouver : la seconde unité prend la clé qui suit la première');

		$products = [];

		foreach([$eUnitFirst, new \product\Unit(), $eUnitNext] as $position => $eUnit) {
			$products[] = $this->createProduct('Ai espèce '.$position.' '.uniqid(), [
				'unit' => $eUnit,
				'plant' => $ePlant,
				'privatePrice' => 3.0,
				'proPrice' => 2.0,
			]);
		}

		$this->sell($products);

		$cccItemPlantMonthly = AnalyzeLib::getMonthlyStructurePlants($this->eStructure, self::YEAR, AnalyzeLib::getSearch($this->eStructure));

		$cItemMonth = $cccItemPlantMonthly[$ePlant['id']][6];

		$this->assertEquals(3, $cItemMonth->count(), 'trois unités vendues en juin, trois cellules');

		foreach($cItemMonth as $key => $eItem) {
			$this->assertEquals($eItem['unit']->empty() ? 0 : $eItem['unit']['id'], $key, 'chaque vente se range sous la clé de son unité');
		}

	}

	/**
	 * Le chiffre d'affaires de la table des produits, sommé sur les unités d'une même tête.
	 *
	 * Avant le geste, une tête est un produit ordinaire ; après, c'est un contenant. C'est
	 * exactement ce déplacement que les tests mesurent.
	 */
	private function getTurnoverByFamily(): array {

		$turnovers = [];

		foreach(AnalyzeLib::getStructureProducts($this->eStructure, self::YEAR, NULL, NULL, AnalyzeLib::getSearch($this->eStructure)) as $eItem) {

			$productId = $eItem['product']['id'];
			$turnovers[$productId] = ($turnovers[$productId] ?? 0) + $eItem['turnover'];

		}

		return $turnovers;

	}

	/** « Activer les variantes » : le produit devient sa première variante, un contenant naît. */
	private function enableVariants(\product\Product $eProduct): \product\Product {

		$fw = new \FailWatch();

		$eProductPrincipal = \product\VariantLib::enable(\product\ProductLib::getById($eProduct['id']));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($eProductPrincipal->notEmpty(), 'le principal n\'a pas été créé');

		return $eProductPrincipal;

	}

	/** Rattacher un produit existant à une famille, par la porte que l'écran emprunte. */
	private function attachVariant(\product\Product $eProduct, \product\Product $eProductPrincipal): void {

		$fw = new \FailWatch();

		$eProductVariant = \product\ProductLib::getById($eProduct['id']);
		$eProductVariant->build(['variantOf'], ['variantOf' => $eProductPrincipal['id']]);

		\product\ProductLib::update($eProductVariant, ['variantOf']);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

	}

	/**
	 * Des produits neufs, chacun vendu une fois dans l'année YEAR, dans l'ordre des unités données.
	 *
	 * @return \product\Product[]
	 */
	private function createSoldProducts(array $cUnit): array {

		$products = [];

		foreach($cUnit as $position => $eUnit) {
			$products[] = $this->createProductForFamily('Ai famille '.($position + 1).' '.uniqid(), $eUnit);
		}

		$this->sell($products);

		return $products;

	}

	/**
	 * Un produit vendable du test, hors espèce : le décor du catalogue en rattache une aux siens, et
	 * les agrégats par famille n'en ont pas besoin.
	 */
	private function createProductForFamily(string $name, \product\Unit $eUnit): \product\Product {

		return $this->createProduct($name, [
			'unit' => $eUnit,
			'plant' => new \plant\Plant(),
			'privatePrice' => 3.0,
			'proPrice' => 2.0,
		]);

	}

	/**
	 * Une vente livrée dans l'année YEAR, une ligne par produit, par le chemin de l'écran : lignes
	 * bâties depuis le formulaire, créées par ItemLib, puis vente passée en livrée. Les statistiques
	 * ne comptent que les lignes livrées.
	 */
	private function sell(array $products): void {

		$eCustomer = $this->getCustomerOther();

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::SALE,
			'customer' => $eCustomer,
			'type' => Customer::PRIVATE,
			'taxes' => Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => Sale::NORMAL,
			'preparationStatus' => Sale::DRAFT,
			'deliveredAt' => self::YEAR.'-06-15',
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		SaleLib::create($eSale);

		$eSale = SaleLib::getById($eSale['id']);

		$input = [];

		foreach(array_values($products) as $position => $eProduct) {

			$line = ['product' => $eProduct['id'], 'nature' => Item::GOOD, 'organic' => \product\Product::NO, 'qualities' => [], 'name' => '', 'packaging' => '', 'locked' => Item::PRICE, 'unit' => '', 'unitPrice' => 3.0, 'unitPriceDiscount' => '', 'number' => 2, 'price' => '', 'vatRate' => \product\ProductSetting::getVatRate($this->eStructure, $this->getVat())];

			foreach($line as $property => $value) {
				$input[$property][$position] = $value;
			}

		}

		$fw = new \FailWatch();

		$cItem = ItemLib::buildFromInput($eSale, $input, TRUE);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ItemLib::createCollection($eSale, $cItem);

		SaleLib::updatePreparationStatus(SaleLib::getById($eSale['id']), Sale::DELIVERED);

	}

	/** Les axes d'agrégation distincts des lignes vendues d'un produit. */
	private function getAxes(\product\Product $eProduct): array {

		$axes = Item::model()
			->whereProduct($eProduct)
			->getColumn(new \Sql('DISTINCT productVariantOf', 'int'));

		sort($axes);

		return $axes;

	}

	/** Les fichiers PHP lus par la sentinelle, indexés par leur chemin depuis le package. */
	private function getFiles(): array {

		$files = [];

		foreach(\Package::getList() as $package => $app) {

			$path = \Package::getPath($package);

			if(is_dir($path) === FALSE) {
				continue;
			}

			foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)) as $file) {

				if(
					str_ends_with($file->getFilename(), '.php') === FALSE or
					str_contains($file->getPathname(), '/nodejs/') or
					str_contains($file->getPathname(), '/perso/') or
					str_contains($file->getPathname(), '/test/')
				) {
					continue;
				}

				$files[$package.'/'.substr($file->getPathname(), strlen($path) + 1)] = $file->getPathname();

			}

		}

		ksort($files);

		return $files;

	}

	/**
	 * Les méthodes d'un code source qui écrivent sur le modèle `Item` par `->insert(` ou `->update(`.
	 *
	 * La chaîne est remontée depuis l'appel, en sautant les arguments et les appels intermédiaires,
	 * jusqu'à sa tête : `X::model()`, `new XModel()` ou une variable. Une variable compte si le même
	 * fichier l'affecte depuis l'une des deux premières formes.
	 *
	 * @return string[]
	 */
	private function scanItemWrites(string $code): array {

		$tokens = token_get_all($code);
		$namespace = '';
		$function = '';
		$writes = [];

		$isSpace = fn(int $index): bool => (is_array($tokens[$index]) and in_array($tokens[$index][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE));
		$is = fn(int $index, int|string $type): bool => ($index >= 0 and (is_array($tokens[$index]) ? $tokens[$index][0] === $type : $tokens[$index] === $type));

		$previous = function(int $index) use ($isSpace): int {
			do {
				$index--;
			} while($index >= 0 and $isSpace($index));
			return $index;
		};

		$next = function(int $index) use ($isSpace, $tokens): int {
			do {
				$index++;
			} while($index < count($tokens) and $isSpace($index));
			return $index;
		};

		$class = function(int $index) use ($tokens, &$namespace): ?string {

			if(is_array($tokens[$index]) === FALSE) {
				return NULL;
			}

			return match($tokens[$index][0]) {
				T_NAME_FULLY_QUALIFIED => substr($tokens[$index][1], 1),
				T_NAME_QUALIFIED => $tokens[$index][1],
				T_STRING => ($namespace === '' ? '' : $namespace.'\\').$tokens[$index][1],
				default => NULL,
			};

		};

		// La tête d'une chaîne qui se termine juste avant $index : 'item' si elle part du modèle Item,
		// le nom de la variable si elle part d'une variable, NULL sinon.
		$head = function(int $index) use ($tokens, $is, $previous, $class): ?string {

			while($index >= 0) {

				if($is($index, ')')) {

					for($depth = 0; $index >= 0; $index--) {
						$depth += match($tokens[$index]) { ')' => 1, '(' => -1, default => 0 };
						if($depth === 0) {
							break;
						}
					}

					$index = $previous($index);

					if($class($index) === NULL) {
						return NULL;
					}

					$method = $index;
					$index = $previous($index);

					if($is($index, T_OBJECT_OPERATOR) or $is($index, T_NULLSAFE_OBJECT_OPERATOR)) {
						$index = $previous($index);
						continue;
					}

					if($is($index, T_DOUBLE_COLON)) {
						return ($tokens[$method][1] === 'model' and $class($previous($index)) === 'selling\\Item') ? 'item' : NULL;
					}

					if($is($index, T_NEW)) {
						return ($class($method) === 'selling\\ItemModel') ? 'item' : NULL;
					}

					return NULL;

				}

				if($is($index, T_VARIABLE)) {
					return $tokens[$index][1];
				}

				return NULL;

			}

			return NULL;

		};

		// Une mise à jour ne déplace l'axe que si elle écrit le produit : l'instruction qui la porte
		// nomme alors la propriété, dans la sélection ou dans le tableau de valeurs.
		$writesProduct = function(int $index) use ($tokens, $is): bool {

			for($start = $index; $start > 0 and $is($start - 1, ';') === FALSE and $is($start - 1, '{') === FALSE and $is($start - 1, '}') === FALSE; $start--);
			for($end = $index; $end < count($tokens) and $is($end, ';') === FALSE; $end++);

			for($position = $start; $position < $end; $position++) {
				if($is($position, T_CONSTANT_ENCAPSED_STRING) and in_array(trim($tokens[$position][1], '\'"'), ['product', 'productVariantOf'], TRUE)) {
					return TRUE;
				}
			}

			return FALSE;

		};

		$candidates = [];
		$variables = [];

		for($index = 0; $index < count($tokens); $index++) {

			if($is($index, T_NAMESPACE)) {
				$namespace = is_array($tokens[$next($index)]) ? $tokens[$next($index)][1] : '';
			}

			if($is($index, T_FUNCTION) and $is($next($index), T_STRING)) {
				$function = $tokens[$next($index)][1];
			}

			if($is($index, T_VARIABLE) and $is($next($index), '=')) {

				$end = $next($next($index));

				while($end < count($tokens) and $is($end, ';') === FALSE) {
					$end++;
				}

				if($head($previous($end)) === 'item') {
					$variables[$tokens[$index][1]] = TRUE;
				}

			}

			if(
				$is($index, T_OBJECT_OPERATOR) and
				$is($next($index), T_STRING) and
				in_array($tokens[$next($index)][1], ['insert', 'update'], TRUE) and
				$is($next($next($index)), '(') and
				($tokens[$next($index)][1] === 'insert' or $writesProduct($index))
			) {
				$candidates[] = [$head($previous($index)), $function];
			}

		}

		foreach($candidates as [$receiver, $functionName]) {

			if($receiver === 'item' or ($receiver !== NULL and isset($variables[$receiver]))) {
				$writes[$functionName] = $functionName;
			}

		}

		return array_values($writes);

	}

	/** Le corps source d'une méthode, pour l'inventaire des entrées. */
	private function getMethodBody(\ReflectionMethod $mMethod): string {

		$lines = file($mMethod->getFileName());

		return implode('', array_slice($lines, $mMethod->getStartLine() - 1, $mMethod->getEndLine() - $mMethod->getStartLine() + 1));

	}

}
?>
