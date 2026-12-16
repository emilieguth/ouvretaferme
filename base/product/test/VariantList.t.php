<?php
namespace product;

/**
 * Le lot L1b phase 2 du chantier variantes-de-produits : la liste des produits qui regroupe
 * les familles (E5) et le rattachement d'un produit existant à une famille (E7).
 *
 * Ce que ce fichier couvre, et qui ne relève pas de build() (donc pas de ProductVariant) :
 * les requêtes d'écran (`countByStructure`, `getByStructure`, `getVariantsByPrincipal`,
 * `applySearch`), la cascade de l'interrupteur, et les deux gestes du rattachement.
 *
 * Les pages ne se jouent pas en CLI : chaque cas refait ce que la page fait, dans le même
 * ordre (build() + Lib::create()/update()), et relit la base pour asserter.
 *
 * Isolation : \dev\ApiTest ouvre une transaction par méthode et l'annule en tearDown(). L'unité,
 * la TVA et l'administrateur en ligne viennent du décor `CatalogFixtureTest`.
 *
 * Lancement : dev/test package=product file=VariantList
 */
class VariantListTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	private function getCreateElement(string $profile = Product::PLANT): Product {

		return new Product([
			'structure' => $this->eStructure,
			'status' => Product::ACTIVE,
			'profile' => $profile,
			'organic' => $this->eStructure['organic'],
			'qualities' => $this->eStructure['qualities'],
			'vat' => ProductLib::getDefaultVat($this->eStructure),
			'private' => TRUE,
			'pro' => TRUE,
			'unit' => new Unit(),
			'duplicateOf' => new Product()
		]);

	}

	private function getCreateInput(array $override = []): array {

		return array_merge([
			'unit' => $this->getUnitKg()['id'], 'name' => 'Test liste variantes', 'category' => '', 'profile' => Product::PLANT,
			'reference' => '', 'compositionVisibility' => '', 'plant' => '', 'variety' => '', 'packaging' => '',
			'ingredients' => '', 'frozen' => '', 'allergens' => '', 'distribution' => Product::PRODUCTION, 'origin' => '',
			'additional' => '', 'description' => '', 'organic' => Product::NO, 'qualities' => [], 'duplicateOf' => '',
			'pro' => 1, 'private' => 1, 'proOrPrivate' => '',
			'proPrice' => 15.0, 'proPriceDiscount' => '', 'proPackaging' => '', 'privatePrice' => 20.0,
			'privatePriceDiscount' => '', 'vat' => $this->getVat(), 'proOrPrivatePrice' => '',
			'proAccountNumber' => '', 'privateAccountNumber' => '', 'discountable' => 1
		], $override);

	}

	private function create(array $override = []): Product {

		$eProduct = $this->getCreateElement();

		$fw = new \FailWatch();

		$eProduct->build(ProductLib::getPropertiesCreate()($eProduct), $this->getCreateInput($override), new \PropertyList('create'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ProductLib::create($eProduct);

		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		return $this->reload($eProduct);

	}

	private function update(Product $eProduct, array $input, array $properties): \FailWatch {

		$fw = new \FailWatch();

		$l = new \PropertyList('update');
		$eProduct->build($properties, $input, $l);

		if($fw->ok()) {
			ProductLib::update($eProduct, $l->getBuilt());
		}

		return $fw;

	}

	private function reload(Product $eProduct): Product {
		return ProductLib::getById($eProduct['id']);
	}

	/** ProductLib::getById() écarte les produits supprimés : le statut se relit au modèle. */
	private function getRawStatus(Product $eProduct): ?string {

		return Product::model()
			->select('status')
			->whereId($eProduct['id'])
			->get()['status'];

	}

	/**
	 * Une famille par le geste réel : le produit créé devient sa première variante, un
	 * contenant naît autour de lui, puis on lui ajoute des sœurs par le formulaire de
	 * création d'une variante.
	 *
	 * @return array{0: Product, 1: \Collection} le contenant et ses variantes, rechargés
	 */
	private function createFamily(int $variants = 2, string $priceMode = Product::VARIANT, array $names = []): array {

		$eProductFirst = $this->create(['name' => $names[0] ?? 'Test famille']);

		$eProductPrincipal = VariantLib::enable($this->reload($eProductFirst), $priceMode);

		$this->assertTrue($eProductPrincipal->notEmpty(), 'activation des variantes refusée');

		for($index = 1; $index < $variants; $index++) {

			$eProductVariant = $this->getCreateElement();

			$fw = new \FailWatch();

			$input = [
				'variantOf' => $eProductPrincipal['id'],
				'profile' => $eProductPrincipal['profile'],
				'name' => $names[$index] ?? ('Test famille '.$index),
				'reference' => '', 'unit' => $this->getUnitKg()['id'],
				'compositionVisibility' => '', 'variety' => '', 'packaging' => '',
				'ingredients' => '', 'frozen' => '', 'allergens' => '',
				'additional' => '', 'description' => '', 'duplicateOf' => ''
			];

			if($priceMode !== Product::SHARED) {
				$input += [
					'pro' => 1, 'private' => 1, 'proOrPrivate' => '',
					'proPrice' => 15.0, 'proPriceDiscount' => '', 'proPackaging' => '', 'privatePrice' => 20.0,
					'privatePriceDiscount' => '', 'proOrPrivatePrice' => ''
				];
			}

			$eProductVariant->build(ProductLib::getPropertiesCreate()($eProductVariant), $input, new \PropertyList('create'));

			$this->assertTrue($fw->ok(), json_encode($fw->get()));

			ProductLib::create($eProductVariant);

			$this->assertTrue($fw->ok(), json_encode($fw->get()));

		}

		$eProductPrincipal = $this->reload($eProductPrincipal);

		return [$eProductPrincipal, VariantLib::getByVariantOf($eProductPrincipal)];

	}

	private function getListIds(\Search $search = new \Search()): array {

		return ProductLib::getByStructure($this->eStructure, search: $search)->getIds();

	}

	/* ---------- E5 · ce que la liste rend ---------- */

	/**
	 * La liste ne rend que les entrées : le contenant y est, ses variantes n'y sont pas, et
	 * un produit sans variante y reste.
	 */
	public function testListReturnsPrincipalsAndPlainProductsOnly(): void {

		$eProductPlain = $this->create(['name' => 'Test liste simple']);

		[$eProductPrincipal, $cProductVariant] = $this->createFamily(3);

		$ids = $this->getListIds();

		$this->assertTrue(in_array($eProductPlain['id'], $ids), 'le produit sans variante a disparu de la liste');
		$this->assertTrue(in_array($eProductPrincipal['id'], $ids), 'le contenant n\'est pas dans la liste');

		foreach($cProductVariant as $eProductVariant) {
			$this->assertFalse(in_array($eProductVariant['id'], $ids), 'la variante #'.$eProductVariant['id'].' est rendue en ligne plate');
		}

	}

	/**
	 * Le compteur compte ce que la liste affiche : activer les variantes ne le fait pas
	 * bouger (le produit devient variante, le contenant prend sa place), en ajouter une
	 * non plus. Le compte brut, lui, monte : c'est ce qui prouve que le filtre agit.
	 */
	public function testCountByStructureCountsListEntries(): void {

		$countBefore = array_sum(ProductLib::countByStructure($this->eStructure));
		$rawBefore = Product::model()->whereStructure($this->eStructure)->whereStatus('IN', Product::getManipulable())->count();

		[$eProductPrincipal, $cProductVariant] = $this->createFamily(3);

		$countAfter = array_sum(ProductLib::countByStructure($this->eStructure));
		$rawAfter = Product::model()->whereStructure($this->eStructure)->whereStatus('IN', Product::getManipulable())->count();

		$this->assertEquals(3, $cProductVariant->count());
		$this->assertEquals($countBefore + 1, $countAfter, 'une famille pèse une entrée de liste');
		$this->assertEquals($rawBefore + 4, $rawAfter, 'quatre lignes en base : le contenant et ses trois variantes');

	}

	/** Le compteur et la liste comptent la même chose, catégorie par catégorie. */
	public function testCountByStructureAgreesWithTheList(): void {

		$this->createFamily(2);

		$products = ProductLib::countByStructure($this->eStructure);

		$this->assertEquals(array_sum($products), count($this->getListIds()));

	}

	/** Les sous-lignes d'une famille, dans l'ordre des positions. */
	public function testGetVariantsByPrincipalReturnsTheFamilyInOrder(): void {

		[$eProductPrincipal, $cProductVariant] = $this->createFamily(3);
		[$eProductOther] = $this->createFamily(2, names: ['Test autre famille']);

		$cProductVariantRead = ProductLib::getVariantsByPrincipal($this->eStructure, new \Collection([$eProductPrincipal]));

		$this->assertEquals($cProductVariant->getIds(), $cProductVariantRead->getIds());
		$this->assertEquals([0, 1, 2], $cProductVariantRead->getColumn('variantPosition'));

		$cProductVariantBoth = ProductLib::getVariantsByPrincipal($this->eStructure, new \Collection([$eProductPrincipal, $eProductOther]));

		$this->assertEquals(5, $cProductVariantBoth->count(), 'les deux familles sortent en une requête');

	}

	/** Une variante supprimée ne descend plus sous sa famille. */
	public function testGetVariantsByPrincipalSkipsDeletedVariants(): void {

		[$eProductPrincipal, $cProductVariant] = $this->createFamily(3);

		ProductLib::delete($this->reload($cProductVariant->first()));

		$cProductVariantRead = ProductLib::getVariantsByPrincipal($this->eStructure, new \Collection([$eProductPrincipal]));

		$this->assertEquals(2, $cProductVariantRead->count());
		$this->assertFalse(in_array($cProductVariant->first()['id'], $cProductVariantRead->getIds()));

	}

	/* ---------- E5 · la recherche remonte le principal ---------- */

	/**
	 * Chercher le nom d'une variante rend son contenant, une fois. Sans la remontée la
	 * recherche serait muette : la variante est filtrée hors de la liste et le contenant ne
	 * porte pas son nom.
	 */
	public function testSearchByNameOfAVariantRaisesItsPrincipal(): void {

		[$eProductPrincipal, $cProductVariant] = $this->createFamily(2, names: ['Test tomate', 'Zzz cornue de test']);

		$ids = $this->getListIds(new \Search(['name' => 'Zzz cornue de test']));

		$this->assertEquals([$eProductPrincipal['id']], $ids);

	}

	/** Le même geste sur la référence, que enable() laisse toujours sur une variante. */
	public function testSearchByReferenceOfAVariantRaisesItsPrincipal(): void {

		[$eProductPrincipal, $cProductVariant] = $this->createFamily(2);

		$fw = $this->update($this->reload($cProductVariant->first()), ['reference' => 'ZZREFVARIANTE'], ['reference']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertEquals(NULL, $this->reload($eProductPrincipal)['reference'], 'le contenant ne porte pas la référence');

		$ids = $this->getListIds(new \Search(['reference' => 'ZZREFVARIANTE']));

		$this->assertEquals([$eProductPrincipal['id']], $ids);

	}

	/**
	 * Le contrôle sait ne pas trouver : un nom que personne ne porte ne remonte aucune
	 * famille, et le compteur dit la même chose que la liste.
	 */
	public function testSearchDoesNotRaiseAnUnrelatedPrincipal(): void {

		$this->createFamily(2, names: ['Test tomate', 'Zzz cornue de test']);

		$search = new \Search(['name' => 'Zzz introuvable de test']);

		$this->assertEquals([], $this->getListIds($search));
		$this->assertEquals(0, array_sum(ProductLib::countByStructure($this->eStructure, new \Search(['name' => 'Zzz introuvable de test']))));

	}

	/* ---------- D10 · la cascade de l'interrupteur ---------- */

	/** Basculer la ligne de tête bascule ses variantes, dans les deux sens. */
	public function testStatusCascadesFromThePrincipalToItsVariants(): void {

		[$eProductPrincipal, $cProductVariant] = $this->createFamily(3);

		$fw = $this->update($this->reload($eProductPrincipal), ['status' => Product::INACTIVE], ['status']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		foreach($cProductVariant as $eProductVariant) {
			$this->assertEquals(Product::INACTIVE, $this->reload($eProductVariant)['status'], 'la variante #'.$eProductVariant['id'].' est restée allumée');
		}

		$fw = $this->update($this->reload($eProductPrincipal), ['status' => Product::ACTIVE], ['status']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		foreach($cProductVariant as $eProductVariant) {
			$this->assertEquals(Product::ACTIVE, $this->reload($eProductVariant)['status']);
		}

	}

	/**
	 * La cascade ne ressuscite pas une variante supprimée. ProductLib::delete() est une
	 * suppression douce qui conserve `variantOf` : sans le filtre de statut sur l'écriture
	 * de masse, éteindre puis rallumer la famille la remettrait au catalogue.
	 */
	public function testStatusCascadeSkipsDeletedVariants(): void {

		[$eProductPrincipal, $cProductVariant] = $this->createFamily(3);

		$eProductDeleted = $cProductVariant->first();

		// L'état exact que ProductLib::delete() écrit sur une variante que des articles
		// désignent (Product.l.php, branche « suppression douce ») : status DELETED, variantOf
		// conservé, compteur du contenant décrémenté. Posé au modèle parce que le fabriquer par
		// delete() demanderait une vente réelle — une variante sans vente, elle, part vraiment
		// de la table. C'est cet état-là, et lui seul, que la cascade doit laisser tranquille.
		Product::model()->whereId($eProductDeleted)->update(['status' => Product::DELETED]);
		Product::model()->whereId($eProductPrincipal)->update(['variants' => new \Sql('variants - 1')]);

		$this->assertEquals(Product::DELETED, $this->getRawStatus($eProductDeleted));

		$fw = $this->update($this->reload($eProductPrincipal), ['status' => Product::INACTIVE], ['status']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$fw = $this->update($this->reload($eProductPrincipal), ['status' => Product::ACTIVE], ['status']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertEquals(Product::DELETED, $this->getRawStatus($eProductDeleted), 'la cascade a ressuscité une variante supprimée');

	}

	/** Une variante garde le droit d'être éteinte seule : le statut n'est pas un inféodé. */
	public function testAVariantKeepsItsOwnStatus(): void {

		[$eProductPrincipal, $cProductVariant] = $this->createFamily(2);

		$eProductVariant = $this->reload($cProductVariant->first());

		$fw = $this->update($eProductVariant, ['status' => Product::INACTIVE], ['status']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertEquals(Product::INACTIVE, $this->reload($eProductVariant)['status']);
		$this->assertEquals(Product::ACTIVE, $this->reload($eProductPrincipal)['status'], 'éteindre une variante a éteint sa famille');
		$this->assertEquals(Product::ACTIVE, $this->reload($cProductVariant->last())['status'], 'éteindre une variante a éteint sa sœur');

	}

	/* ---------- E7 · le rattachement ---------- */

	/** L'état qui ouvre le geste : une famille, et rien d'autre. */
	public function testAcceptAttachVariant(): void {

		$eProductPlain = $this->create(['name' => 'Test rattachable']);

		[$eProductPrincipal, $cProductVariant] = $this->createFamily(2);

		$this->assertTrue($this->reload($eProductPrincipal)->acceptAttachVariant(), 'une famille accepte un rattachement');
		$this->assertFalse($this->reload($eProductPlain)->acceptAttachVariant(), 'un produit sans variante n\'est pas une famille');
		$this->assertFalse($this->reload($cProductVariant->first())->acceptAttachVariant(), 'une variante n\'est pas une famille');

	}

	/**
	 * Le geste réel du panneau : `variantOf` construit seul, sur la ligne choisie. La ligne
	 * garde son id, sa référence et son nom, abandonne son numéro de compte, et la famille
	 * compte une variante de plus.
	 */
	public function testAttachAnExistingProductToAFamily(): void {

		[$eProductPrincipal, $cProductVariant] = $this->createFamily(2);

		$eProductToAttach = $this->create([
			'name' => 'Test produit rattaché',
			'reference' => 'ZZREFRATTACHE',
			'privateAccountNumber' => '',
		]);

		Product::model()->whereId($eProductToAttach)->update(['privateAccountNumber' => '70112']);

		$fw = $this->update($this->reload($eProductToAttach), ['variantOf' => $eProductPrincipal['id']], ['variantOf']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eProductAttached = $this->reload($eProductToAttach);

		$this->assertEquals($eProductPrincipal['id'], $eProductAttached['variantOf']['id']);
		$this->assertEquals('Test produit rattaché', $eProductAttached['name'], 'le rattachement a renommé la ligne');
		$this->assertEquals('ZZREFRATTACHE', $eProductAttached['reference'], 'le rattachement a effacé la référence');
		$this->assertEquals(NULL, $eProductAttached['privateAccountNumber'], 'une variante ne porte pas de numéro de compte');
		$this->assertEquals(2, $eProductAttached['variantPosition'], 'la ligne rattachée prend la position suivante');
		$this->assertEquals(3, $this->reload($eProductPrincipal)['variants']);

		$this->assertFalse(in_array($eProductAttached['id'], $this->getListIds()), 'la ligne rattachée reste une entrée de liste');

	}

	/**
	 * Rattacher à une famille en prix commun impose le prix de la famille. Sans cette
	 * recopie la ligne garderait ses prix propres : invisibles à l'écran (la famille
	 * montre le prix commun), gelés par ProductLib::update(), et pourtant lus à la vente.
	 */
	public function testAttachToASharedPriceFamilyCopiesItsPrices(): void {

		[$eProductPrincipal] = $this->createFamily(2, Product::SHARED);

		$fw = $this->update($this->reload($eProductPrincipal), ['privatePrice' => 2.99, 'proPrice' => 1.90], ['privatePrice', 'proPrice']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eProductToAttach = $this->create(['name' => 'Test prix propre', 'privatePrice' => 4.50, 'proPrice' => 3.50]);

		$this->assertEquals(4.5, $this->reload($eProductToAttach)['privatePrice']);

		$fw = $this->update($this->reload($eProductToAttach), ['variantOf' => $eProductPrincipal['id']], ['variantOf']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eProductAttached = $this->reload($eProductToAttach);

		$this->assertEquals(2.99, $eProductAttached['privatePrice'], 'la ligne rattachée a gardé son prix particulier');
		$this->assertEquals(1.9, $eProductAttached['proPrice'], 'la ligne rattachée a gardé son prix pro');

	}

	/** En prix par variante, chaque ligne garde le sien : la recopie ne déborde pas. */
	public function testAttachToAVariantPriceFamilyKeepsItsPrices(): void {

		[$eProductPrincipal] = $this->createFamily(2, Product::VARIANT);

		$eProductToAttach = $this->create(['name' => 'Test prix conservé', 'privatePrice' => 4.50, 'proPrice' => 3.50]);

		$fw = $this->update($this->reload($eProductToAttach), ['variantOf' => $eProductPrincipal['id']], ['variantOf']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$eProductAttached = $this->reload($eProductToAttach);

		$this->assertEquals(4.5, $eProductAttached['privatePrice']);
		$this->assertEquals(3.5, $eProductAttached['proPrice']);

	}

	/** Rattacher une famille à une autre est refusé : la profondeur du rattachement est de un. */
	public function testAttachAFamilyIsRefused(): void {

		[$eProductPrincipal] = $this->createFamily(2);
		[$eProductOther] = $this->createFamily(2, names: ['Test autre famille']);

		$fw = $this->update($this->reload($eProductOther), ['variantOf' => $eProductPrincipal['id']], ['variantOf']);

		$this->assertTrue($fw->has('Product::variantOf.check'), json_encode($fw->get()));

	}

	/**
	 * Ce que le panneau propose : les produits de la structure et du profil, ni la famille
	 * elle-même ni ses variantes ; un contenant reste dans la liste, l'UI le rend non
	 * sélectionnable.
	 */
	public function testGetAttachableExcludesVariantsAndTheFamilyItself(): void {

		[$eProductPrincipal, $cProductVariant] = $this->createFamily(2, names: ['Zzz attache', 'Zzz attache variante']);
		[$eProductOther] = $this->createFamily(2, names: ['Zzz attache autre famille']);

		$eProductPlain = $this->create(['name' => 'Zzz attache simple']);

		$ids = VariantLib::getAttachableFromQuery($this->reload($eProductPrincipal), 'Zzz attache')->getIds();

		$this->assertTrue(in_array($eProductPlain['id'], $ids), 'le produit sans variante n\'est pas proposé');
		$this->assertTrue(in_array($eProductOther['id'], $ids), 'le contenant voisin doit rester dans la liste, grisé');
		$this->assertFalse(in_array($eProductPrincipal['id'], $ids), 'la famille se propose elle-même');

		foreach($cProductVariant as $eProductVariant) {
			$this->assertFalse(in_array($eProductVariant['id'], $ids), 'une variante est proposée au rattachement');
		}

	}

	/** La recherche du panneau borne bien : un nom qui ne correspond à rien ne rend rien. */
	public function testGetAttachableFindsNothingOnAnUnknownName(): void {

		[$eProductPrincipal] = $this->createFamily(2, names: ['Zzz attache']);

		$this->create(['name' => 'Zzz attache simple']);

		$this->assertEquals(1, VariantLib::getAttachableFromQuery($this->reload($eProductPrincipal), 'Zzz attache simple')->count());
		$this->assertEquals(0, VariantLib::getAttachableFromQuery($this->reload($eProductPrincipal), 'Zzz introuvable de test')->count());

	}

}
?>
