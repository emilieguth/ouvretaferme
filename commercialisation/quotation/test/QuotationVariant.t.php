<?php
namespace quotation;

/**
 * L1b · un produit principal à variantes n'entre pas dans les relevés de prix.
 *
 * Le principal naît copie de la ligne qu'on active (`VariantLib::enable()`) : il en
 * garde le nom, le profil PLANT, l'espèce et la distribution PRODUCTION, qui sont
 * précisément les quatre critères de la mercuriale. Sans filtre, il entre donc dans
 * la liste de rattachement comme une ligne fantôme, à côté de ses propres variantes,
 * et le lot nocturne lui pose une proposition. Or il ne se vend jamais
 * (`Product::acceptSell()`), donc il n'a aucun prix à relever.
 *
 * Quatre portes, et elles ne se ferment pas d'un seul geste :
 *  - la liste d'un écran de cotation (`QuotationLib::getProductsForQuotation()`) ;
 *  - le lot nocturne de rattachement (`QuotationLib::attachStructure()`, un anti-join) ;
 *  - l'analyse des graphies non reconnues (`QuotationAliasLib::getProposals()`) ;
 *  - **l'écriture** (`quotation\Product::build()`, callback `product.check`), qui est la
 *    seule que la page et l'API traversent toutes les deux : `ModuleApi` n'appelle que
 *    `build()`, une règle rangée dans les seules lectures y serait invisible.
 *
 * Chaque cas montre d'abord que le contrôle sait trouver — la variante, elle, passe.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=quotation file=QuotationVariant
 */
class QuotationVariantTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	/**
	 * Le geste « Activer les variantes » : le produit devient la première variante de la famille,
	 * et la méthode rend le principal né autour de lui. Sans argument, le geste porte sur le produit
	 * du décor, rattaché à « Courgette verte ».
	 */
	private function enableVariants(\product\Product $eProduct = new \product\Product()): \product\Product {

		if($eProduct->empty()) {
			$this->getQuotationProduct();
			$eProduct = $this->getProduct();
		}

		$fw = new \FailWatch();

		$eProductPrincipal = \product\VariantLib::enable($eProduct);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertTrue($eProductPrincipal->notEmpty(), 'le principal n\'a pas été créé');

		// Ce qui rend le cas possible : le principal est bien un candidat au regard des
		// quatre critères de la mercuriale, seul `variants` le distingue de sa variante
		$eProductPrincipalSaved = \product\ProductLib::getById($eProductPrincipal['id']);

		$this->assertEquals(\product\Product::PLANT, $eProductPrincipalSaved['profile']);
		$this->assertEquals(\product\Product::PRODUCTION, $eProductPrincipalSaved['distribution']);
		$this->assertEquals(\product\Product::ACTIVE, $eProductPrincipalSaved['status']);
		$this->assertFalse($eProductPrincipalSaved['plant']->empty(), 'l\'espèce est propagée à la famille');

		return $eProductPrincipal;

	}

	/** La liste de rattachement d'une cotation propose la variante, pas son principal. */
	public function testQuotationListNeverOffersAPrincipal(): void {

		if($this->requireQuotation() === FALSE) {
			return;
		}

		$eQuotation = $this->getQuotation();

		$eProductPrincipal = $this->enableVariants();

		$cProduct = QuotationLib::getProductsForQuotation($this->eStructure, $eQuotation);

		$this->assertTrue($cProduct->offsetExists($this->getProduct()['id']), 'le contrôle sait trouver : la variante est proposée');
		$this->assertFalse($cProduct->offsetExists($eProductPrincipal['id']), 'son principal ne l\'est pas');

	}

	/**
	 * Le lot nocturne : l'anti-join ne retient que ce qui n'a jamais été tranché, et un
	 * principal n'a par construction aucune ligne — c'est donc exactement le cas qu'il
	 * attraperait sans filtre.
	 *
	 * Le cas se lit sur les compteurs autant que sur les lignes. `attachStructure()`
	 * incrémente `suggested` dès que `recognize()` a rendu une cotation, sans relire ce
	 * que `setProductStatus()` a fait : un principal écarté par le seul `product.check`
	 * ferait donc annoncer au lot un rattachement qu'il n'a pas écrit. Ce que le lot
	 * compte doit être ce qu'il a posé, et c'est l'anti-join qui le tient.
	 */
	public function testNightlyAttachSkipsAPrincipal(): void {

		$eProductControl = $this->createProductSellable('Courgette');

		$eProductPrincipal = $this->enableVariants();

		$rowsBefore = Product::model()->whereStructure($this->eStructure)->count();

		$counts = QuotationLib::attachStructure($this->eStructure);

		$rowsAfter = Product::model()->whereStructure($this->eStructure)->count();

		$this->assertEquals(
			1,
			Product::model()->whereStructure($this->eStructure)->whereProduct($eProductControl)->count(),
			'le contrôle sait trouver : un produit neuf de la même forme est rattaché'
		);
		$this->assertEquals(
			0,
			Product::model()->whereStructure($this->eStructure)->whereProduct($eProductPrincipal)->count(),
			'le principal ne l\'est pas'
		);

		$this->assertEquals(
			$counts['accepted'] + $counts['suggested'],
			$rowsAfter - $rowsBefore,
			'le lot ne compte que les rattachements qu\'il a écrits'
		);

	}

	/**
	 * L'analyse des graphies non reconnues balaie les produits de toutes les structures.
	 * Le compteur suffit à trancher : activer les variantes ajoute un produit qui coche
	 * les quatre critères, et l'effectif ne doit pas bouger.
	 */
	public function testAliasProposalsSkipAPrincipal(): void {

		// Le produit rattaché existe avant le premier compte : seul ce que le test ajoute ensuite
		// doit le faire bouger.
		$this->getQuotationProduct();

		$before = QuotationAliasLib::getProposals()['stats']['produits'];

		$eProductControl = $this->createProductSellable('Courgette témoin analyse');

		$this->assertEquals(
			$before + 1,
			QuotationAliasLib::getProposals()['stats']['produits'],
			'le contrôle sait compter : un produit vendable entre dans l\'analyse'
		);

		$this->enableVariants();

		$this->assertEquals(
			$before + 1,
			QuotationAliasLib::getProposals()['stats']['produits'],
			'le principal né de l\'activation n\'y entre pas'
		);

	}

	/**
	 * La porte d'écriture, celle que l'API emprunterait telle quelle. Le refus se lit sur
	 * `product.check` et non sur un contrôle de page : c'est `build()` qui le porte.
	 */
	public function testAttachingAPrincipalIsRefusedAtBuild(): void {

		$eProductPrincipal = $this->enableVariants();

		$fw = new \FailWatch();
		$this->build($eProductPrincipal['id']);
		$this->assertTrue($fw->has('Product::product.sellable'), json_encode($fw->get()));

		// Le contrôle sait trouver : la variante passe par le même chemin
		$fw = new \FailWatch();
		$this->build($this->getProduct()['id']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		// Un fail sans entrée dans AlertUi remonte NULL et ne s'affiche pas
		$this->assertDiffer(NULL, AlertUi::getError('Product::product.sellable'));

	}

	/**
	 * Le pendant du cas précédent sur la porte réelle : `setProductStatus()` relit le
	 * FailWatch et n'écrit rien, plutôt que de poser une ligne sur un principal.
	 */
	public function testSetProductStatusWritesNothingForAPrincipal(): void {

		if($this->requireQuotation() === FALSE) {
			return;
		}

		$eProductPrincipal = $this->enableVariants();
		$eQuotation = $this->getQuotation();

		$fw = new \FailWatch();

		QuotationLib::setProductStatus(
			$this->eStructure,
			\product\ProductLib::getById($eProductPrincipal['id']),
			$eQuotation,
			Product::ACCEPTED
		);

		$this->assertTrue($fw->has('Product::product.sellable'), json_encode($fw->get()));
		$this->assertEquals(0, Product::model()->whereStructure($this->eStructure)->whereProduct($eProductPrincipal)->count());

	}

	/**
	 * Le nom que la reconnaissance lit : celui de la famille quand la variante ne le porte pas.
	 *
	 * Mesuré le 2026-09-07 : **74 variantes sur 106** ont un nom qui ne contient pas celui de leur
	 * famille — « Grosse », « Petite », « Moyenne » sous « Courge Butternut ». Lu seul, ce nom ne
	 * dit ni l'espèce ni la pépinière (décidé le 2026-09-07 : « Avec le nom de famille »).
	 *
	 * La **variété** en est absente, contrairement à `Product::getName()` : elle pèse sur 9 085 des
	 * 28 935 produits du périmètre et l'ajouter changerait la reconnaissance de tous.
	 */
	public function testRecognitionNameCarriesTheFamily(): void {

		$eProductPrincipal = new \product\Product(['id' => 90101, 'name' => 'Courge Butternut']);

		$eProductEcartee = new \product\Product(['id' => 90102, 'name' => 'Grosse', 'variantOf' => $eProductPrincipal]);
		$eProductPortante = new \product\Product(['id' => 90103, 'name' => 'Courge Butternut petite', 'variantOf' => $eProductPrincipal]);
		$eProductSimple = new \product\Product(['id' => 90104, 'name' => 'Courgette', 'variantOf' => new \product\Product()]);

		$this->assertEquals('Courge Butternut - Grosse', QuotationLib::getRecognitionName($eProductEcartee), 'la variante qui ne porte pas le nom de sa famille le reçoit');
		$this->assertEquals('Courge Butternut petite', QuotationLib::getRecognitionName($eProductPortante), 'celle qui le porte déjà ne le reçoit pas deux fois');
		$this->assertEquals('Courgette', QuotationLib::getRecognitionName($eProductSimple), 'un produit sans famille garde son nom');

		// La borne au mot : « Chou » ne doit pas se reconnaître dans « Choucroute ».
		$eProductChou = new \product\Product(['id' => 90105, 'name' => 'Choucroute', 'variantOf' => new \product\Product(['id' => 90106, 'name' => 'Chou'])]);
		$this->assertEquals('Chou - Choucroute', QuotationLib::getRecognitionName($eProductChou), 'la comparaison se borne au mot entier');

	}

	/**
	 * Le producteur lit le même produit dans les relevés et sur sa ligne de vente.
	 *
	 * Les deux lectures partagent désormais la même règle de préfixe (`getNameWithPrincipal()`,
	 * extraite le 2026-09-07), mais elles ne composent pas le même libellé : la fiche ajoute la
	 * **variété**, les relevés ne l'ajoutent pas — elle pèse sur 9 085 des 28 935 produits
	 * cotables et changerait la reconnaissance de tous, variantes ou non.
	 *
	 * Ce test tient donc la frontière : **sans variété, les deux libellés sont identiques**,
	 * séparateur compris ; **avec variété, ils divergent, et c'est voulu**. Une divergence qui
	 * apparaîtrait dans le premier cas serait un producteur qui voit deux noms pour un produit.
	 */
	public function testTheSameProductReadsTheSameOnBothScreens(): void {

		$eProductPrincipal = new \product\Product(['id' => 90401, 'name' => 'Courge Butternut']);

		$variant = fn(string $name, ?string $variety) => new \product\Product([
			'id' => 90402, 'name' => $name, 'variety' => $variety, 'frozen' => FALSE, 'variants' => 0,
			'variantOf' => $eProductPrincipal
		]);

		foreach(['Grosse', 'Courge Butternut petite', 'Choucroute'] as $name) {

			$eProductVariant = $variant($name, NULL);

			$this->assertEquals(
				$eProductVariant->getName('text', withPrincipal: TRUE),
				QuotationLib::getRecognitionName($eProductVariant),
				'sans variété, les deux écrans doivent lire la même graphie — divergence sur « '.$name.' »'
			);

		}

		// L'écart assumé, déclaré ici pour qu'il ne se découvre pas ailleurs.
		$eProductVariety = $variant('Grosse', 'Waltham');

		$this->assertEquals('Courge Butternut - Grosse / Waltham', $eProductVariety->getName('text', withPrincipal: TRUE));
		$this->assertEquals('Courge Butternut - Grosse', QuotationLib::getRecognitionName($eProductVariety), 'les relevés ne lisent jamais la variété');

	}

	/**
	 * Le nom de la famille **déplace** un rattachement quand il fait basculer la pépinière.
	 *
	 * C'est le cœur de la décision, et ce n'est pas un simple ajout : `isNursery()`
	 * choisit le **scope** de l'index des graphies, pas un filtre. Une variante « Basilic » sous
	 * « Plant de basilic » était cherchée dans la récolte et y trouvait « Basilic » ; elle est
	 * désormais cherchée dans la pépinière, ne l'y trouve pas, et atterrit sur « Plant de basilic »
	 * au second recours. C'est exactement le rattachement fautif qu'on venait corriger.
	 *
	 * Le test le prouve sur les cotations « Basilic » et « Plant de basilic » du référentiel, posées dans
	 * la transaction quand la base ne les porte pas : les deux graphies existent chacune dans un seul
	 * scope, et c'est ce qui rend le déplacement observable.
	 */
	public function testTheFamilyNameMovesANurseryVariant(): void {

		$this->getQuotationBase('Basilic');
		$this->getQuotationBase('Plant de basilic');

		$eProductPrincipal = new \product\Product(['id' => 90301, 'name' => 'Plant de basilic']);
		$eProductVariant = new \product\Product(['id' => 90302, 'name' => 'Basilic', 'variantOf' => $eProductPrincipal]);

		$nameFamily = QuotationLib::getRecognitionName($eProductVariant);

		$this->assertEquals('Plant de basilic - Basilic', $nameFamily);

		$nurseryBare = QuotationLib::isNursery($eProductVariant['name'], NULL);
		$nurseryFamily = QuotationLib::isNursery($nameFamily, NULL);

		$this->assertFalse($nurseryBare, 'le contrôle sait trouver : le nom nu ne dit pas la pépinière');
		$this->assertTrue($nurseryFamily, 'le nom de la famille la dit, et c\'est lui qui décide du scope');

		// Le même nom nu, lu dans deux scopes : c'est le scope qui déplace, pas le second recours.
		$eQuotationHarvest = QuotationLib::getByName($eProductVariant['name'], FALSE, NULL);
		$eQuotationNursery = QuotationLib::getByName($eProductVariant['name'], TRUE, NULL);

		$this->assertTrue($eQuotationHarvest !== NULL, 'le contrôle sait trouver : « Basilic » est une graphie de récolte');
		$this->assertTrue($eQuotationNursery === NULL, '« Basilic » n\'est pas une graphie de pépinière, le nom nu ne trouve donc plus rien');

		// Et le second recours rattrape, sur la cotation de pépinière cette fois.
		$this->assertTrue(QuotationLib::getByName($nameFamily, TRUE, NULL) !== NULL, 'le nom de famille trouve la cotation de pépinière');

	}

	/**
	 * À scope égal, l'ordre des deux noms ne peut qu'ajouter.
	 *
	 * Le nom nu est essayé le premier : une variante dont le nom est déjà la graphie exacte garde
	 * son égalité, et les mots du contenant ne font pas tomber le garde-fou de la graphie nue de
	 * `getByWords()`. C'est ce qui protège l'existant partout où la pépinière ne bascule pas.
	 */
	public function testTheBareNameIsTriedBeforeTheFamilyName(): void {

		// Un nom que la reconnaissance connait déjà, ce que « Courgette du décor » n'est pas : une graphie
		// de « Courgette verte », posée avec elle quand la base ne la porte pas
		$this->getQuotation();

		$eProduct = $this->createProductSellable('Courgette');

		$this->enableVariants($eProduct);

		$eProductVariant = \product\ProductLib::getById($eProduct['id']);

		// Le produit est devenu la première variante et porte le nom de sa famille :
		// la lecture ne change donc rien pour lui, et c'est ce qui protège l'existant.
		$this->assertEquals(
			$eProductVariant['name'],
			QuotationLib::getRecognitionName($eProductVariant),
			'la première variante porte le nom de sa famille, son nom lu ne bouge pas'
		);

		$plants = [];

		foreach(\plant\Plant::model()->select(['id', 'reference'])->whereId($eProductVariant['plant'])->getCollection() as $ePlant) {
			$plants[$ePlant['id']] = $ePlant['reference']->empty() ? NULL : $ePlant['reference']['id'];
		}

		$eQuotation = QuotationLib::recognize($eProductVariant, $plants);

		$this->assertTrue($eQuotation !== NULL, 'la variante reste reconnue après le geste');

	}

	/**
	 * Une variante dont le nom seul n'aurait jamais dit la pépinière.
	 *
	 * C'est le cas qui a motivé la décision : une variante nommée « Rouge » sous « Plant de tomate »
	 * partait sur la cotation du légume, parce que `isNursery()` ne lisait que le nom nu. Le verdict
	 * se prend désormais sur le nom le plus complet, et préfixer ne peut qu'ajouter un mot de
	 * pépinière, jamais en retirer : le verdict ne se renverse donc dans aucun sens.
	 *
	 * ⚠️ Une variante nommée « godet 9 » n'aurait rien prouvé : « godet » est lui-même dans
	 * `NURSERY_WORDS`, le nom nu suffisait. Le distinctif doit être muet sur la pépinière.
	 */
	public function testNurseryIsDecidedOnTheFamilyName(): void {

		$eProductPrincipal = new \product\Product(['id' => 90201, 'name' => 'Plant de tomate']);
		$eProductVariant = new \product\Product(['id' => 90202, 'name' => 'Rouge', 'variantOf' => $eProductPrincipal]);

		$this->assertFalse(QuotationLib::isNursery($eProductVariant['name'], NULL), 'le contrôle sait trouver : le nom nu ne dit pas la pépinière');
		$this->assertTrue(QuotationLib::isNursery(QuotationLib::getRecognitionName($eProductVariant), NULL), 'le nom de la famille la dit');

	}

	/**
	 * Le prix catalogue d'une variante ne se replie plus sur les offres de son contenant.
	 *
	 * Le repli avait été écrit quand un contenant n'avait pas d'offre ; le lot 4 lui en donne une par
	 * catalogue, et cette tête ne porte aucun prix quand le régime laisse le prix à chaque variante
	 * (décidé le 2026-09-07). S'y replier ne pouvait donc plus ramener qu'un prix mort, et le repli est
	 * supprimé (décidé le 2026-09-08). Aucun cas en base au 2026-09-08 : le témoin le fabrique.
	 */
	public function testTheCatalogPriceNeverFallsBackOnTheContainer(): void {

		$eProductPrincipal = $this->enableVariants();

		$eQuotationProduct = Product::model()
			->select(Product::getSelection() + [
				'quotation' => ['unit' => ['fqn']],
				// Recopie de la sélection de ProductLib::updateCatalogPrices() : le calcul doit
				// recevoir ici l'élément que la production lui donne, pas un autre.
				'product' => ['privatePrice', 'proPrice', 'unit' => ['fqn', 'singular']],
			])
			->whereStructure($this->eStructure)
			->whereProduct($this->getProduct())
			->whereStatus(Product::ACCEPTED)
			->get();

		$this->assertTrue($eQuotationProduct->notEmpty(), 'le produit du décor n\'est plus rattaché');

		$call = fn(string $method, array $arguments) => new \ReflectionMethod(ProductLib::class, $method)->invokeArgs(NULL, $arguments);

		// L'activité de la structure et la vente du produit sont données, non lues : le décor est
		// écarté des structures installées (`StructureSetting::FIXTURE_STRUCTURES`), que
		// `getActiveStructures()` ne parcourt jamais. Le cas ne porte que sur les offres.
		$structures = [$this->eStructure['id'] => ProductLib::STRUCTURE_MINIMUM];
		$products = [$this->getProduct()['id'] => 0];

		// Le contrôle sait trouver : les mêmes offres posées sur la variante elle-même donnent bien
		// un prix, et c'est la seule différence entre les deux appels.
		$offersOnVariant = [$this->getProduct()['id'] => [Suggestion::PRIVATE => [4.44], Suggestion::PRO => [4.44]]];
		$offersOnContainer = [$eProductPrincipal['id'] => [Suggestion::PRIVATE => [4.44], Suggestion::PRO => [4.44]]];

		$pricesOnVariant = $call('getCatalogPrices', [$eQuotationProduct, $structures, $products, $offersOnVariant]);
		$pricesOnContainer = $call('getCatalogPrices', [$eQuotationProduct, $structures, $products, $offersOnContainer]);

		$this->assertTrue($pricesOnVariant['private'] !== NULL, 'le contrôle sait trouver : les offres de la variante donnent un prix');

		$this->assertTrue(
			$pricesOnVariant['private'] !== $pricesOnContainer['private'],
			'les offres du contenant ne pèsent plus sur le prix de sa variante'
		);

	}

	/** Le rattachement tel que la page et l'API le construisent : deux propriétés, rien d'autre. */
	private function build(int $productId): Product {

		$eQuotationProduct = new Product([
			'structure' => $this->eStructure,
			'status' => Product::ACCEPTED
		]);

		$eQuotationProduct->build(['product', 'quotation'], [
			'product' => $productId,
			'quotation' => $this->getQuotation()['id']
		]);

		return $eQuotationProduct;

	}

	/** Un produit vendable de la même forme que celui du décor, qui est rattaché. */
	private function createProductSellable(string $name): \product\Product {

		$fw = new \FailWatch();
		$eProduct = $this->createProduct($name);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		return $eProduct;

	}

}
?>
