<?php
namespace shop;

require_once __DIR__.'/ShareFixture.php';

/**
 * R-59 (chantier AMAP, I2 morceau 2) : sur la boutique d'une AMAP, un producteur ne lit que ses propres
 * ventes. `DateLib::calculateStructureSelected()` est le seul endroit qui choisit la structure dont la
 * date montre les ventes (`page/index.p.php`) ; `?structure=` y désignait n'importe quel producteur du
 * partage, et un producteur de l'AMAP lisait ainsi les ventes de son voisin, adhérents compris.
 *
 * Ce qui s'y prouve :
 * - sur la boutique d'une AMAP, le producteur retombe sur sa structure quel que soit `?structure=` :
 *   le voisin, « tous les producteurs » (`structure=0`), ou rien ;
 * - le collectif qui porte la boutique garde le choix, il lit toutes les ventes ;
 * - les totaux de ventes d'une date (onglet « Ventes », ligne de la date, carte de la liste des
 *   boutiques) ne comptent, pour ce producteur, que ses ventes : le nombre et le chiffre du voisin s'y
 *   déduisaient par différence. Le collectif garde le total de la date ;
 * - sur une boutique collective ordinaire, seul l'animateur choisit par `?structure=` le producteur
 *   demandé, ou tous par `structure=0` ; un partenaire retombe sur ses ventes (décidé le
 *   16/10). Ses totaux sont bornés à sa part comme sur une AMAP, sa liste ne montrant que ses ventes
 *   (décidé le 21/10). L'animateur garde le total de la boutique.
 *
 * La boutique est lue comme la page la lit (`ShopLib::getList()` du point de vue de la structure qui
 * ouvre l'écran, puis `ShareLib::getByShop()`), pour que le type de la structure porteuse que
 * `Shop::isStructureBound()` attend soit bien celui que la page charge.
 *
 * Décor : `\amap\SubscriptionFixtureTest`. Le producteur de la scène est `structureFirst` ; son voisin
 * `structureSecond` rejoint la boutique de l'AMAP dans la transaction. La boutique ordinaire est créée
 * dans la transaction, au nom de la structure `producer` du décor.
 *
 * Lancement : dev/test package=shop file=DateStructureBound
 */
class DateStructureBoundTest extends \amap\SubscriptionFixtureTest {

	use ShareFixture;

	public function testAnAmapProducerOnlyReadsItsOwnSales(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap] = $this->scene();

		$eStructureFirst = $this->getStructure($this->structureFirst);
		$eStructureSecond = $this->getStructure($this->structureSecond);

		$eShopAmap = ShopLib::getByAmap($eStructureAmap);

		$this->joinAsProducer($eShopAmap, $eStructureSecond);

		$eShop = $this->read($eStructureFirst, $eShopAmap);

		// Témoin : le voisin est bien dans le partage, donc avant R-59 `?structure=` le désignait.
		$this->assertTrue($eShop['cShare']->offsetExists($eStructureSecond['id']), 'le voisin n\'est pas dans le partage de la boutique de l\'AMAP');
		$this->assertTrue($eShop['structure']->isAmap(), 'la boutique lue comme la page la lit ne dit pas qu\'elle est celle d\'une AMAP');

		$this->assertSelected($eStructureFirst, $eShop, $eStructureFirst, TRUE, $eStructureSecond['id'], 'le producteur de l\'AMAP lit les ventes de son voisin par ?structure=');
		$this->assertSelected($eStructureFirst, $eShop, $eStructureFirst, TRUE, 0, 'le producteur de l\'AMAP lit les ventes de tous les producteurs par ?structure=0');
		$this->assertSelected($eStructureFirst, $eShop, $eStructureFirst, FALSE, 0, 'le producteur de l\'AMAP ne retombe pas sur ses ventes sans ?structure=');

		// Le collectif garde le choix.
		$eShopFromAmap = $this->read($eStructureAmap, $eShopAmap);

		$this->assertSelected($eStructureSecond, $eShopFromAmap, $eStructureAmap, TRUE, $eStructureSecond['id'], 'le collectif ne peut plus choisir un producteur');
		$this->assertTrue($this->select($eShopFromAmap, $eStructureAmap, TRUE, 0)->empty(), 'le collectif ne lit plus toutes les ventes par ?structure=0');

		ShareLib::clearCache($eShopAmap);

	}

	/**
	 * Le producteur de la scène sert la date, le voisin n'y a rien vendu : le total de la date vaut une
	 * vente, et le voisin doit lire zéro partout où la page et la liste des boutiques lisent ce total.
	 */
	public function testAnAmapProducerOnlyCountsItsOwnSales(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eStructureSecond = $this->getStructure($this->structureSecond);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		\amap\SaleLib::createByDistribution($eProducer, $eDistribution);

		$eShopAmap = ShopLib::getByAmap($eStructureAmap);

		$this->joinAsProducer($eShopAmap, $eStructureSecond);

		$dateId = $eDistribution['shopDate']['id'];

		// Le collectif lit le total de la date : c'est aussi le témoin qu'il y a bien une vente à cacher.
		$eShopFromAmap = $this->read($eStructureAmap, $eShopAmap);

		$this->assertTrue($eShopFromAmap->getStructureBound($eStructureAmap)->empty(), 'le collectif est borné sur sa propre boutique');
		$this->assertEquals(1, DateLib::getByIdAndShop($dateId, $eShopFromAmap, $eShopFromAmap->getStructureBound($eStructureAmap))['sales']['count'], 'le collectif ne lit pas la vente du producteur de la scène');

		// Le voisin, depuis sa propre structure.
		$eShop = $this->read($eStructureSecond, $eShopAmap);
		$eStructureBound = $eShop->getStructureBound($eStructureSecond);

		$this->assertEquals($eStructureSecond['id'], $eStructureBound->empty() ? NULL : $eStructureBound['id'], 'le voisin n\'est pas borné à sa structure');

		$this->assertEquals(0, DateLib::getByIdAndShop($dateId, $eShop, $eStructureBound)['sales']['count'], 'la date dépliée compte les ventes du producteur voisin');

		[$cDateUpcoming] = DateLib::getRecentByShop($eShop, 3, $eStructureBound);

		$this->assertTrue($cDateUpcoming->offsetExists($dateId), 'témoin : la liste des dates ne rend pas la date du décor');
		$this->assertEquals(0, $cDateUpcoming[$dateId]['sales']['count'], 'la ligne de la date compte les ventes du producteur voisin');

		$eDate = DateLib::getByIdAndShop($dateId, $eShop, $eStructureBound);
		DateLib::applySales($eDate, $eStructureBound);

		$this->assertEquals(0, $eDate['sales']['count'], 'l\'onglet Ventes compte les ventes du producteur voisin');
		$this->assertEquals(0.0, $eDate['sales']['amountIncludingVat'], 'l\'onglet Ventes porte le chiffre du producteur voisin');

		$eShopListed = ShopLib::getList($eStructureSecond, withDate: TRUE)['selling'][$eShopAmap['id']] ?? new Shop();

		$this->assertTrue($eShopListed->notEmpty(), 'témoin : la liste des boutiques du voisin ne porte pas celle de l\'AMAP');
		$this->assertEquals(0, $eShopListed['date']['sales']['count'], 'la carte de la liste des boutiques compte les ventes du producteur voisin');

		ShareLib::clearCache($eShopAmap);

	}

	public function testAnOrdinaryCollectiveShopOnlyLetsItsOwnerSelect(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureOwner = $this->getStructure($this->producer);
		$eStructureFirst = $this->getStructure($this->structureFirst);
		$eStructureSecond = $this->getStructure($this->structureSecond);

		// Sans build() : il jugerait une adresse et un nom postés par un formulaire, le test ne veut
		// qu'une boutique collective qui n'est pas celle d'une AMAP.
		$eShopCollective = new Shop([
			'name' => 'Boutique collective R-59 '.uniqid(),
			'fqn' => 'test-r59-'.uniqid(),
			'structure' => $eStructureOwner,
			'type' => Shop::PRIVATE,
			'shared' => TRUE,
			'hasPoint' => FALSE
		]);

		// La boutique est une ligne de la structure qui la tient, qui l'écrit
		$this->inStructure($eStructureOwner, fn() => ShopLib::create($eShopCollective));

		$this->joinAsProducer($eShopCollective, $eStructureFirst);
		$this->joinAsProducer($eShopCollective, $eStructureSecond);

		$eShop = $this->read($eStructureFirst, $eShopCollective);

		$this->assertFalse($eShop['structure']->isAmap(), 'témoin : la boutique collective est lue comme celle d\'une AMAP');
		$this->assertTrue($eShop->getStructureBound($eStructureFirst)->is($eStructureFirst), 'la boutique collective ne borne pas les totaux du producteur à sa part');

		$this->assertSelected($eStructureFirst, $eShop, $eStructureFirst, TRUE, $eStructureSecond['id'], 'un partenaire de la boutique collective lit les ventes d\'un autre partenaire par ?structure=');
		$this->assertSelected($eStructureFirst, $eShop, $eStructureFirst, TRUE, 0, 'un partenaire de la boutique collective lit les ventes de tous les producteurs par ?structure=0');
		$this->assertSelected($eStructureFirst, $eShop, $eStructureFirst, FALSE, 0, 'la boutique collective ne retombe plus sur le producteur connecté sans ?structure=');

		// L'animateur garde le choix.
		$eShopFromOwner = $this->read($eStructureOwner, $eShopCollective);

		$this->assertSelected($eStructureSecond, $eShopFromOwner, $eStructureOwner, TRUE, $eStructureSecond['id'], 'l\'animateur de la boutique collective ne choisit plus le producteur demandé');
		$this->assertTrue($this->select($eShopFromOwner, $eStructureOwner, TRUE, 0)->empty(), 'l\'animateur de la boutique collective ne montre plus tous les producteurs par ?structure=0');

		ShareLib::clearCache($eShopCollective);

	}

	/** La boutique telle que `page/index.p.php` la prépare pour la structure qui ouvre l'écran. */
	private function read(\structure\Structure $eStructure, Shop $eShopSeed): Shop {

		$ccShop = ShopLib::getList($eStructure, withDeleted: TRUE);

		$eShop = $ccShop['selling'][$eShopSeed['id']] ?? $ccShop['admin'][$eShopSeed['id']] ?? new Shop();

		$this->assertTrue($eShop->notEmpty(), 'la boutique #'.$eShopSeed['id'].' n\'est pas dans la liste de la structure #'.$eStructure['id']);

		$eShop['cShare'] = ShareLib::getByShop($eShop);

		return $eShop;

	}

	private function select(Shop $eShop, \structure\Structure $eStructure, bool $hasRequest, int $structureRequested): \structure\Structure {
		return DateLib::calculateStructureSelected($eShop, $eStructure, $hasRequest, $structureRequested);
	}

	private function assertSelected(\structure\Structure $eStructureExpected, Shop $eShop, \structure\Structure $eStructure, bool $hasRequest, int $structureRequested, string $message): void {

		$eStructureSelected = $this->select($eShop, $eStructure, $hasRequest, $structureRequested);

		$this->assertEquals($eStructureExpected['id'], $eStructureSelected->empty() ? NULL : $eStructureSelected['id'], $message);

	}

}
?>
