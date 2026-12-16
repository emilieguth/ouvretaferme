<?php
namespace shop;

require_once __DIR__.'/ShareFixture.php';

/**
 * Le producteur d'une boutique partagée exporte ses ventes d'une date (point 26, tranché le
 * 2026-09-14 : « Il exporte ses ventes »).
 *
 * `date:downloadPdf` et `date:downloadCsv` refusaient l'administrateur du producteur sur
 * `validate('canRead')`, qui pèse la boutique (`Shop::canRead()`, membre `selling` de la structure de la
 * boutique) et non le producteur, alors que la page de la boutique lui propose le menu Exporter. Les deux
 * routes s'en remettent désormais à `Date::canDownload()`, qui admet déjà le producteur par
 * `Shop::canShareRead()`, et `SaleLib::getForLabelsByDate()` borne l'export par `m1.structure`.
 *
 * Ce qui en résulte, et que ce test fixe route par route :
 * - CSV : l'administrateur du producteur le télécharge, borné à ses ventes ; un membre du producteur
 *   non administrateur ne l'a pas (`canDownloadCsv()`) ;
 * - PDF : tout membre du producteur passe les droits, `canShareRead()` lisant `Structure::canWrite()`,
 *   qui veut dire « est membre ». Le rendu du PDF lance Chrome headless (`PdfLib::build()`) : le cas
 *   prend un producteur sans vente sur une date de la boutique, dont la route s'arrête sur « No sale »
 *   après les droits ;
 * - une structure hors du partage est refusée sur les deux routes.
 *
 * Le décor se monte dans la transaction de chaque méthode : une boutique partagée de F1, où F2 et F3 entrent comme
 * producteurs (`ShareFixture`), une date passée où chacun des deux a vendu, une autre où personne n'a vendu, et F4,
 * hors du partage. Le membre connecté est injecté dans le cache de `MemberLib` par réflexion, comme
 * `shop/DateDownloadCsv`.
 *
 * Lancement : dev/test package=shop file=DateExport
 */
class DateExportTest extends ShopPageFixtureTest {

	use ShareFixture;

	private Date $eDate;
	private \structure\Structure $eStructureProducer;
	private Date $eDateEmpty;
	private \structure\Structure $eStructureProducerEmpty;
	private \structure\Structure $eStructureOutside;

	/** Un identifiant d'utilisateur par cas : le cache de MemberLib est indexé par utilisateur. */
	private int $userId = 900200;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;

	public function init(): void {

		parent::init();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	public function setUp(): void {

		parent::setUp();

		$eShop = $this->createShop(TRUE);

		$this->eStructureProducer = \structure\StructureLib::getById(\structure\FixtureLib::F2);
		$this->eStructureProducerEmpty = \structure\StructureLib::getById(\structure\FixtureLib::F3);
		$this->eStructureOutside = \structure\StructureLib::getById(\structure\FixtureLib::F4);

		$this->joinAsProducer($eShop, $this->eStructureProducer);
		$this->joinAsProducer($eShop, $this->eStructureProducerEmpty);

		$this->eDate = $this->createDate($eShop, -2);
		$this->eDateEmpty = $this->createDate($eShop, -9);

		$this->createItem($this->createSale($eShop, $this->eDate, \selling\Sale::DELIVERED, $this->eStructureProducer));
		$this->createItem($this->createSale($eShop, $this->eDate, \selling\Sale::CONFIRMED, $this->eStructureProducerEmpty));

		$this->eDate['shop'] = ShopLib::getById($eShop['id']);
		$this->eDateEmpty['shop'] = $this->eDate['shop'];

		$this->forgetConnection();

	}

	/**
	 * Un article hors catalogue sur la vente, construit comme le formulaire le poste (`ItemLib::buildFromInput()`) :
	 * l'export saute une vente sans article (`CsvLib::getExportItemsBySales()`).
	 */
	private function createItem(\selling\Sale $eSale): void {

		$this->inStructure($eSale['structure'], function() use($eSale) {

			$eSale = \selling\SaleLib::getById($eSale['id']);

			$properties = [
				'product' => '',
				'nature' => \selling\Item::GOOD,
				'organic' => \product\Product::NO,
				'qualities' => [],
				'name' => 'Article du décor',
				'packaging' => '',
				'locked' => \selling\Item::PRICE,
				'unit' => '',
				'unitPrice' => 4.0,
				'unitPriceDiscount' => '',
				'number' => 3.0,
				'price' => '',
				'vatRate' => 5.5,
			];

			$input = array_map(fn($value) => [0 => $value], $properties);

			$fw = new \FailWatch();

			$cItem = \selling\ItemLib::buildFromInput($eSale, $input, TRUE);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Article du décor refusé : '.json_encode($fw->get())));

			\selling\ItemLib::createCollection($eSale, $cItem);

		});

	}

	public function finalize(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function testProducerAdminDownloadsOwnSalesCsv(): void {

		$this->connectAs([$this->eStructureProducer['id'] => TRUE]);

		$action = $this->runRoute('downloadCsv', $this->eStructureProducer);

		if(($action instanceof \CsvAction) === FALSE) {
			$this->assertFail('administrateur du producteur #'.$this->eStructureProducer['id'].' sur la date #'.$this->eDate['id'].' : CSV attendu, '.get_class($action).' rendu');
			return;
		}

		$cSaleOwn = \selling\SaleLib::getForLabelsByDate($this->eStructureProducer, $this->eDate, selectItems: TRUE, selectPoint: TRUE);
		$cSaleAll = \selling\SaleLib::getForLabelsByDate(new \structure\Structure(), $this->eDate, selectItems: TRUE, selectPoint: TRUE);

		$lines = $this->getLines($action);

		$this->assertEquals(count(\selling\CsvLib::getExportItemsBySales($cSaleOwn, TRUE, TRUE)) + 1, count($lines), 'le CSV porte les lignes des ventes du producteur, plus l\'en-tête');
		$this->assertTrue(count($lines) > 1, 'le CSV porte au moins l\'article semé sur la vente du producteur');
		$this->assertTrue($cSaleOwn->count() < $cSaleAll->count(), 'la date porte aussi les ventes d\'un autre producteur, que le CSV n\'a pas');

	}

	public function testProducerMemberHasNoCsv(): void {

		$this->connectAs([$this->eStructureProducer['id'] => FALSE]);

		$this->assertTrue($this->runRoute('downloadCsv', $this->eStructureProducer) instanceof \NotAllowedAction, 'membre non administrateur du producteur : pas de CSV');

	}

	public function testProducerMemberPassesPdfRights(): void {

		$this->connectAs([$this->eStructureProducerEmpty['id'] => FALSE]);

		$action = $this->runRoute('downloadPdf', $this->eStructureProducerEmpty, $this->eDateEmpty);

		$this->assertTrue($action instanceof \NotExpectedAction, 'membre du producteur sans vente : la route passe les droits et s\'arrête faute de vente ('.get_class($action).')');

	}

	public function testOutsideStructureIsRefused(): void {

		$this->connectAs([$this->eStructureOutside['id'] => TRUE]);

		$this->assertTrue($this->runRoute('downloadCsv', $this->eStructureOutside) instanceof \NotAllowedAction, 'structure hors du partage : pas de CSV');
		$this->assertTrue($this->runRoute('downloadPdf', $this->eStructureOutside) instanceof \NotAllowedAction, 'structure hors du partage : pas de PDF');

	}

	private function runRoute(string $page, \structure\Structure $eStructure, Date $eDate = new Date()): \Action {

		if($eDate->empty()) {
			$eDate = $this->eDate;
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'GET');

		// shop/date:<page> suit la convention package/page:action, absente des routes déclarées :
		// getCompatiblePages() ne la trouve pas, getPages() la résout
		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$getBefore = $_GET;
		$requestBefore = $_REQUEST;
		$_GET = [
			'id' => (string)$eDate['id'],
			'structure' => (string)$eStructure['id'],
			'template' => ''
		];
		$_REQUEST = $_GET;

		try {
			\Page::execute($getPages->invoke(NULL, 'shop/date:'.$page), new \stdClass());
		} catch(\Action $action) {
			return $action;
		} finally {
			$_GET = $getBefore;
			$_REQUEST = $requestBefore;
			$method->setValue(NULL, $methodBefore);
		}

		throw new \Exception('shop/date:'.$page.' n\'a levé aucune action');

	}

	private function getLines(\CsvAction $action): array {

		$property = new \ReflectionProperty(\CsvAction::class, 'lines');
		return $property->getValue($action);

	}

	private function connectAs(array $memberships): void {

		$eUser = new \user\User(['id' => $this->userId++]);
		\user\ConnectionLib::setOnline($eUser);

		$cMember = new \Collection();

		foreach($memberships as $structure => $admin) {
			$cMember[$structure] = new \structure\Member([
				'structure' => $structure,
				'role' => new \structure\Role([
					'admin' => $admin,
					'selling' => TRUE,
				]),
			]);
		}

		$property = self::getMemberCache();
		$property->setValue(NULL, $property->getValue() + [$eUser['id'] => $cMember]);

	}

	private static function getMemberCache(): \ReflectionProperty {

		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');

	}

}
?>
