<?php
namespace catalog;

/**
 * Le lot L1 du chantier 0.2 : une offre peut être réservée à certaines boutiques, ou interdite sur
 * certaines. `productOffer.limitShops` et `.excludeShops`, sur le modèle des deux listes de clients.
 *
 * Ce qui est éprouvé ici, et qu'aucun autre test ne voit : le filtre de `OfferLib::getByDate()`, la
 * reprise des identifiants à la suppression d'une boutique, et le fait que la liste postée est
 * filtrée avant d'être écrite.
 *
 * Décor : deux boutiques de la structure, un catalogue et une offre, tous créés dans la transaction
 * par `CatalogFixtureTest`. Isolation par transaction, annulée en tearDown().
 *
 * Lancement : dev/test package=product file=OfferShop
 */
class OfferShopTest extends CatalogFixtureTest {

	/** Deux boutiques de particuliers, ouvertes, la seconde créée après la première */
	private \shop\Shop $eShop;
	private \shop\Shop $eShopOther;

	protected function getTransactionModel(): \ModuleModel {
		return new \shop\DateModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->eShop = $this->getShop();
		$this->eShopOther = $this->getShopOther();

	}

	private function createCatalog(): Catalog {

		$eCatalog = new Catalog(['structure' => $this->eStructure]);

		$fw = new \FailWatch();
		$eCatalog->build(CatalogLib::getPropertiesCreate(), ['name' => 'Boutiques test '.uniqid(), 'type' => Catalog::PRIVATE, 'availability' => Catalog::CUSTOM], new \PropertyList('create'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		CatalogLib::create($eCatalog);

		// Offer::getSelection() résout le catalogue par un cache par structure.
		new \ReflectionProperty(CatalogCrud::class, 'cache')->setValue(NULL, []);

		return $eCatalog;

	}

	private function createOffer(Catalog $eCatalog, array $more = []): Offer {

		$eOffer = new Offer($more + [
			'structure' => $this->eStructure,
			'type' => Offer::PRIVATE,
			'catalog' => $eCatalog,
			'product' => $this->getProduct(),
			'price' => 3.0,
			'priceInitial' => NULL
		]);

		OfferLib::create($eOffer);

		return $eOffer;

	}

	private function createDate(\shop\Shop $eShop, Catalog $eCatalog): \shop\Date {

		$eDate = new \shop\Date([
			'shop' => $eShop,
			'type' => \shop\Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => \shop\Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime('-1 hour')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime('+2 day')),
			'deliveryDate' => date('Y-m-d', strtotime('+3 day')),
			'points' => [],
			'catalogs' => [$eCatalog['id']],
			'source' => 'date-catalog'
		]);

		\shop\DateLib::create($eDate);

		$eDate = \shop\DateLib::getById($eDate['id']);
		$eDate['shop'] = $eShop;
		$eDate['structure'] = $this->eStructure;
		$eDate['ccPoint'] = new \Collection();

		return $eDate;

	}

	private function hasOffer(\shop\Date $eDate, Offer $eOffer, bool $public = TRUE): bool {
		return in_array($eOffer['id'], OfferLib::getByDate($eDate, public: $public)->getIds());
	}

	/** Deux listes vides : le produit va sur toutes les boutiques qui prennent le catalogue. */
	public function testEmptyListsGoEverywhere(): void {

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);

		$this->assertTrue($this->hasOffer($this->createDate($this->eShop, $eCatalog), $eOffer), 'la première boutique le montre');
		$this->assertTrue($this->hasOffer($this->createDate($this->eShopOther, $eCatalog), $eOffer), 'la seconde aussi');

	}

	/** Deux catalogues d'une vente proposent le même produit : une seule offre, celle du premier catalogue de la vente. */
	public function testSameProductInTwoCatalogsIsOfferedOnce(): void {

		$eCatalogFirst = $this->createCatalog();
		$eCatalogSecond = $this->createCatalog();

		$eOfferFirst = $this->createOffer($eCatalogFirst);
		$eOfferSecond = $this->createOffer($eCatalogSecond);
		$this->assertTrue($eOfferFirst['product']->is($eOfferSecond['product']), 'deux produits différents : le cas ne prouve rien');

		// Le second catalogue créé vient en tête de la vente : c'est l'ordre de la vente qui départage, pas l'identifiant
		$eDate = $this->createDate($this->eShop, $eCatalogSecond);
		$eDate['catalogs'] = [$eCatalogSecond['id'], $eCatalogFirst['id']];
		\shop\DateLib::update($eDate, ['catalogs']);

		foreach([TRUE, FALSE] as $public) {

			$cOffer = OfferLib::getByDate($eDate, public: $public);

			$this->assertEquals([$eOfferSecond['id']], $cOffer->getIds(), 'le produit ne se propose pas une fois, par l\'offre du premier catalogue de la vente ('.($public ? 'boutique' : 'gestion').')');

		}

		// L'offre inactive du premier catalogue ne cache pas l'offre active du second, en gestion comme en boutique
		$eOfferSecond['status'] = Offer::INACTIVE;
		OfferLib::update($eOfferSecond, ['status']);

		foreach([TRUE, FALSE] as $public) {
			$this->assertEquals([$eOfferFirst['id']], OfferLib::getByDate($eDate, public: $public)->getIds(), 'une offre inactive cache l\'offre active du même produit ('.($public ? 'boutique' : 'gestion').')');
		}

	}

	/** Une offre posée sur la vente l'emporte sur celle d'un catalogue de la vente. */
	public function testOfferOfDateWinsOverCatalog(): void {

		$eCatalog = $this->createCatalog();
		$this->createOffer($eCatalog);

		$eDate = $this->createDate($this->eShop, $eCatalog);

		$eOfferDate = $this->createOffer(new Catalog(), ['date' => $eDate, 'shop' => $this->eShop]);

		$this->assertEquals([$eOfferDate['id']], OfferLib::getByDate($eDate, public: TRUE)->getIds(), 'l\'offre du catalogue cache celle de la vente');

	}

	/** Une autorisation nomme une boutique : les autres ne le montrent plus. */
	public function testLimitShopsKeepsOnlyNamedShop(): void {

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog, ['limitShops' => [$this->eShop['id']]]);

		$this->assertTrue($this->hasOffer($this->createDate($this->eShop, $eCatalog), $eOffer), 'la boutique autorisée le montre');
		$this->assertFalse($this->hasOffer($this->createDate($this->eShopOther, $eCatalog), $eOffer), 'les autres ne le montrent plus');

	}

	/** Une interdiction nomme une boutique : elle seule ne le montre plus. */
	public function testExcludeShopsRemovesNamedShop(): void {

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog, ['excludeShops' => [$this->eShopOther['id']]]);

		$this->assertTrue($this->hasOffer($this->createDate($this->eShop, $eCatalog), $eOffer), 'les autres le montrent toujours');
		$this->assertFalse($this->hasOffer($this->createDate($this->eShopOther, $eCatalog), $eOffer), 'la boutique interdite ne le montre plus');

	}

	/**
	 * Nommée des deux côtés, la boutique reste interdite.
	 *
	 * Le panneau ne laisse pas produire cet état, `excludeShops.consistency` le refuse. La donnée
	 * peut venir d'ailleurs, et c'est l'exclusion qui l'emporte (règle du 2026-09-06).
	 */
	public function testExcludeWinsOverLimit(): void {

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog, [
			'limitShops' => [$this->eShop['id']],
			'excludeShops' => [$this->eShop['id']]
		]);

		$this->assertFalse($this->hasOffer($this->createDate($this->eShop, $eCatalog), $eOffer), 'l\'exclusion l\'emporte');

	}

	/**
	 * Le filtre ne dépend pas de qui regarde.
	 *
	 * Décision du 2026-09-06 : hors du `if($public)`, contrairement aux listes de clients. Une gamme
	 * qui changerait selon le lecteur n'en serait plus une, et le producteur pourrait mettre dans une
	 * vente de cette boutique un produit qu'il y a interdit.
	 */
	public function testFilterAppliesOutsidePublic(): void {

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog, ['excludeShops' => [$this->eShop['id']]]);

		$eDate = $this->createDate($this->eShop, $eCatalog);

		$this->assertFalse($this->hasOffer($eDate, $eOffer, public: TRUE), 'sur la boutique publique');
		$this->assertFalse($this->hasOffer($eDate, $eOffer, public: FALSE), 'et dans les écrans du producteur');

	}

	/** Une boutique supprimée ne doit plus être nommée nulle part. */
	public function testDeletedShopLeavesNoIdentifier(): void {

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog, [
			'limitShops' => [$this->eShop['id'], $this->eShopOther['id']]
		]);

		OfferLib::dissociateShop($this->eShopOther);

		$eOfferAfter = Offer::model()
			->select(['id', 'limitShops', 'excludeShops'])
			->whereId($eOffer)
			->get();

		$this->assertEquals([$this->eShop['id']], $eOfferAfter['limitShops'], 'la boutique supprimée est retirée, l\'autre reste');

	}

	/**
	 * La recherche ne propose que les boutiques qui servent ce catalogue.
	 *
	 * Défaut relevé en recette le 2026-09-06 : la première version rendait toutes les boutiques de la
	 * structure, parce qu'elle inversait `CatalogLib::getForShop()`, qui répond à une autre question,
	 * celle des catalogues *proposables* quand on crée une date. Le rattachement réel passe par les
	 * dates.
	 */
	public function testGetByCatalogOnlyServingShops(): void {

		$eCatalogOne = $this->createCatalog();
		$eCatalogBoth = $this->createCatalog();

		$this->createDate($this->eShop, $eCatalogOne);
		$this->createDate($this->eShop, $eCatalogBoth);
		$this->createDate($this->eShopOther, $eCatalogBoth);

		$this->assertEquals(
			[$this->eShop['id']],
			\shop\ShopLib::getByCatalog($eCatalogOne)->getIds(),
			'une seule boutique porte une date sur ce catalogue'
		);

		$this->assertEquals(
			[$this->eShop['id'], $this->eShopOther['id']],
			\shop\ShopLib::getByCatalog($eCatalogBoth)->getIds(),
			'les deux boutiques portent une date sur celui-là'
		);

		$this->assertEquals(
			[],
			\shop\ShopLib::getByCatalog($this->createCatalog())->getIds(),
			'un catalogue qu\'aucune date ne porte n\'est servi par personne'
		);

	}

	/** Ce qui est posté est filtré : une boutique qui ne prend pas ce catalogue ne s'écrit pas. */
	public function testBuildCollectionDropsForeignShop(): void {

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);

		// Une boutique ne sert un catalogue que si une date le porte : sans elle, aucune n'est
		// proposable et le filtrage n'aurait rien à écarter.
		$this->createDate($this->eShop, $eCatalog);

		$eOffer['catalog'] = $eCatalog;

		$fw = new \FailWatch();
		$eOffer->build(['limitShops'], ['limitShops' => [$this->eShop['id'], 999999999]], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), json_encode($fw->get()));
		$this->assertEquals([$this->eShop['id']], $eOffer['limitShops'], 'l\'identifiant qui ne désigne aucune boutique du catalogue est écarté');

	}

	/** On autorise ou on interdit, jamais les deux, comme pour les clients. */
	public function testConsistencyRefusesBothLists(): void {

		$eCatalog = $this->createCatalog();
		$eOffer = $this->createOffer($eCatalog);

		$this->createDate($this->eShop, $eCatalog);
		$this->createDate($this->eShopOther, $eCatalog);

		$eOffer['catalog'] = $eCatalog;

		$fw = new \FailWatch();
		$eOffer->build(['limitShops', 'excludeShops'], [
			'limitShops' => [$this->eShop['id']],
			'excludeShops' => [$this->eShopOther['id']]
		], new \PropertyList('update'));

		$this->assertTrue($fw->has('Offer::excludeShops.consistency'), json_encode($fw->get()));

	}

}
?>
