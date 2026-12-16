<?php
namespace quotation;

/**
 * Un arrêté de la mercuriale ne lit que les fermes installées (chantier fermes-reelles, lot L4).
 *
 * Une ferme de test, d'étudiant ou un projet d'installation fausse un prix publié au même titre
 * qu'une ferme réelle, sans que rien ne le montre. Le filtre est posé à la source, par
 * `StructureLib::getInstalledSql()`, sur chaque lecture qui fait entrer une structure dans un
 * arrêté ou dans le calcul qui le prépare ; ReferenceDaily, Reference et Respondent en dérivent
 * et ne le reposent pas. Un test par source :
 *
 * - `ReferenceLib::getDaily()` : les prix saisis par une ferme ;
 * - `ReferenceLib::getCatalogues()` : les prix catalogue des rattachements ;
 * - `ReferenceLib::getAttachments()` : les rattachements, dont `getSales()` tire les ventes ;
 * - `ReferenceLib::buildForecasts()` : les prévisionnels des structures consentantes ;
 * - `QuotationLib::getTurnovers()` : le chiffre d'affaires qui fait entrer une structure dans le
 *   lot de nuit `attachByTurnover()`, qui ne retient que les structures qu'il lui rend et n'est
 *   pas joué ici (il écrit des rattachements pour tout le parc) ;
 * - `ProductLib::getActiveStructures()` : les structures dont le prix catalogue se recalcule.
 *
 * Les trois premières sources sont posées par le test, pour une ferme de test et pour une ferme
 * installée, par les Lib et dans une transaction annulée à la fin de chaque méthode. Les trois
 * autres lisent des ventes et des prévisionnels, qu'aucun Lib ne pose sans connecter la base de la
 * structure : elles sont éprouvées sur la base telle qu'elle est, et chacune vérifie d'abord que la
 * base porte une structure non installée que la lecture sans filtre retiendrait.
 *
 * Aucune ligne ne vise la ferme 7.
 *
 * Lancement : dev/test package=quotation file=Installed
 */
class InstalledTest extends \Test {

	/**
	 * La ferme écartée : aucun témoin ne la prend.
	 */
	private const STRUCTURE_EXCLUDED = 7;

	private array $witnesses = [];

	public function setUp(): void {

		// Une seule connexion pour toute la base commune : la transaction couvre les
		// suggestions et les rattachements.
		new ProductModel()->beginTransaction();

	}

	public function tearDown(): void {

		new ProductModel()->rollBack();

	}

	private function call(string $class, string $method, array $arguments = []): mixed {

		$reflection = new \ReflectionMethod($class, $method);

		return $reflection->invokeArgs(NULL, $arguments);

	}

	/**
	 * Les identifiants, parmi ceux donnés, qui ne désignent pas une ferme installée.
	 *
	 * Lu sur les colonnes et non par le filtre éprouvé : un filtre faux ne peut pas se juger
	 * lui-même.
	 */
	private function getNotInstalled(array $structureIds): array {

		if($structureIds === []) {
			return [];
		}

		$cStructure = \structure\Structure::model()
			->select(['id', 'type', 'producerType'])
			->whereId('IN', array_values(array_unique($structureIds)))
			->getCollection();

		return $cStructure
			->find(fn(\structure\Structure $eStructure) => (
				$eStructure['type'] !== \structure\Structure::PRODUCER or
				$eStructure['producerType'] !== \structure\Structure::REAL
			))
			->getIds();

	}

	private function getStructureIds(array $keys): array {
		return array_map(fn($key) => (int)explode('|', (string)$key)[0], $keys);
	}

	/**
	 * Un produit au kilo d'une structure active de la catégorie donnée, jamais rattaché, et dont
	 * l'adresse ouvre une zone de la mercuriale : sans zone, la structure sortirait de l'arrêté
	 * pour une autre raison que sa catégorie.
	 */
	private function getWitness(string $producerType): \product\Product {

		return $this->witnesses[$producerType] ??= (function() use($producerType) {

			$cProduct = \product\Product::model()
				->select(['id', 'structure', 'unit' => ['id', 'fqn', 'singular']])
				->join(\product\Unit::model(), 'm1.unit = m2.id')
				->join(\structure\Structure::model(), 'm1.structure = m3.id')
				->join(Product::model(), 'm1.id = m4.product', 'LEFT')
				->where('m2.fqn', 'kg')
				->where('m3.type', \structure\Structure::PRODUCER)
				->where('m3.producerType', $producerType)
				->where('m3.status', \structure\Structure::ACTIVE)
				->where('m3.legalPostcode IS NOT NULL')
				->where('m3.id', '!=', self::STRUCTURE_EXCLUDED)
				->where('m4.id IS NULL')
				->sort(['m1.id' => SORT_ASC])
				->getCollection(0, 50);

			foreach($cProduct as $eProduct) {

				$eStructure = \structure\Structure::model()
					->select(['id', 'legalPostcode', 'legalCountry' => ['code']])
					->whereId($eProduct['structure'])
					->get();

				if(QuotationSetting::getAreas($eStructure['legalCountry']['code'] ?? NULL, $eStructure['legalPostcode']) !== []) {
					$eProduct['structure'] = $eStructure;
					return $eProduct;
				}

			}

			return new \product\Product();

		})();

	}

	private function getQuotation(): Quotation {

		return Quotation::model()
			->select(['id', 'unit' => ['id', 'fqn']])
			->join(\product\Unit::model(), 'm1.unit = m2.id')
			->where('m1.community IS NULL')
			->where('m1.status', Quotation::ACTIVE)
			->where('m2.fqn', 'kg')
			->sort(['m1.id' => SORT_ASC])
			->get();

	}

	/**
	 * Les deux témoins et la cotation, ou un échec qui dit ce qui manque.
	 */
	private function requireWitnesses(): bool {

		return (
			$this->assertTrue($this->getWitness(\structure\Structure::TEST)->notEmpty(), 'la base porte une ferme de test active, dans une zone couverte, avec un produit au kilo jamais rattaché') and
			$this->assertTrue($this->getWitness(\structure\Structure::REAL)->notEmpty(), 'la base porte une ferme installée active, dans une zone couverte, avec un produit au kilo jamais rattaché') and
			$this->assertTrue($this->getQuotation()->notEmpty(), 'le référentiel partagé porte une cotation active au kilo')
		);

	}

	private function seedPrices(): void {

		foreach([\structure\Structure::TEST, \structure\Structure::REAL] as $producerType) {

			$eSuggestion = new Suggestion([
				'structure' => $this->getWitness($producerType)['structure'],
				'quotation' => $this->getQuotation(),
				'type' => Suggestion::PRIVATE,
				'price' => 3.0,
				'startsAt' => date('Y-m-d'),
				'endsAt' => SuggestionLib::getValidUntil(),
			]);

			SuggestionLib::create($eSuggestion);

		}

	}

	private function seedAttachments(): void {

		foreach([\structure\Structure::TEST, \structure\Structure::REAL] as $producerType) {

			$eProduct = $this->getWitness($producerType);

			$eQuotationProduct = new Product([
				'structure' => $eProduct['structure'],
				'product' => $eProduct,
				'quotation' => $this->getQuotation(),
				'status' => Product::ACCEPTED,
				'catalogPricePrivate' => 3.0,
				'catalogPricePro' => NULL,
			]);

			ProductLib::create($eQuotationProduct);

		}

	}

	/**
	 * La clé d'une ligne d'arrêté, telle que les sources l'écrivent.
	 */
	private function key(string $producerType): string {
		return $this->getWitness($producerType)['structure']['id'].'|'.$this->getQuotation()['id'].'|'.Suggestion::PRIVATE;
	}

	public function testDailyLeavesNotInstalledOut(): void {

		if($this->requireWitnesses() === FALSE) {
			return;
		}

		$this->seedPrices();

		$rows = $this->call(ReferenceLib::class, 'getDaily', [date('Y-m-d')]);

		$this->assertTrue(array_key_exists($this->key(\structure\Structure::REAL), $rows), 'le prix saisi par la ferme installée '.$this->key(\structure\Structure::REAL).' entre dans l\'arrêté');
		$this->assertFalse(array_key_exists($this->key(\structure\Structure::TEST), $rows), 'le prix saisi par la ferme de test '.$this->key(\structure\Structure::TEST).' n\'y entre pas');

		$contributors = array_filter(array_map(fn(array $row) => $row['eStructure']->empty() ? NULL : $row['eStructure']['id'], $rows));
		$notInstalled = $this->getNotInstalled($contributors);

		$this->assertEquals([], $notInstalled, 'aucune source de l\'arrêté ne fait entrer une structure non installée : '.implode(', ', $notInstalled));

	}

	public function testCataloguesLeaveNotInstalledOut(): void {

		if($this->requireWitnesses() === FALSE) {
			return;
		}

		$this->seedAttachments();

		$catalogues = $this->call(ReferenceLib::class, 'getCatalogues');

		$this->assertTrue(array_key_exists($this->key(\structure\Structure::REAL), $catalogues), 'le prix catalogue de la ferme installée '.$this->key(\structure\Structure::REAL).' est lu');
		$this->assertFalse(array_key_exists($this->key(\structure\Structure::TEST), $catalogues), 'celui de la ferme de test '.$this->key(\structure\Structure::TEST).' ne l\'est pas');

	}

	public function testAttachmentsLeaveNotInstalledOut(): void {

		if($this->requireWitnesses() === FALSE) {
			return;
		}

		$this->seedAttachments();

		$attachments = $this->call(ReferenceLib::class, 'getAttachments');

		$eProductReal = $this->getWitness(\structure\Structure::REAL);
		$eProductTest = $this->getWitness(\structure\Structure::TEST);

		$this->assertTrue(array_key_exists($eProductReal['id'], $attachments), 'le produit rattaché '.$eProductReal['id'].' de la ferme installée est lu, ses ventes compteront');
		$this->assertFalse(array_key_exists($eProductTest['id'], $attachments), 'celui de la ferme de test '.$eProductTest['id'].' ne l\'est pas, ses ventes ne compteront pas');

	}

	public function testForecastsLeaveNotInstalledOut(): void {

		$season = (int)date('Y');

		// Les prévisionnels vivent dans la base de chaque structure : seules celles qui peuvent servir de
		// témoin, consentantes et non installées, s'ouvrent une à une.
		$cStructure = \structure\Structure::model()
			->select(['id'])
			->whereConsentData(TRUE)
			->whereId('!=', self::STRUCTURE_EXCLUDED)
			->whereId('IN', \structure\StructureLib::getNotInstalledSql())
			->getCollection();

		$cForecast = \plant\ForecastLib::getBySeasonAndStructures($season, $cStructure, ['structure']);

		$candidates = $this->getNotInstalled($cForecast->getColumnCollection('structure')->getIds());

		if($this->assertTrue($candidates !== [], 'la base porte une structure consentante non installée avec un prévisionnel de la saison '.$season) === FALSE) {
			return;
		}

		$forecasts = $this->call(ReferenceLib::class, 'buildForecasts', [date('Y-m-d')]);
		$structures = array_unique($this->getStructureIds(array_keys($forecasts)));
		$notInstalled = $this->getNotInstalled($structures);

		$this->assertTrue($structures !== [], 'des prévisionnels de structures installées sont lus');
		$this->assertEquals([], $notInstalled, 'aucun prévisionnel d\'une structure non installée n\'est lu : '.implode(', ', $notInstalled));

	}

	public function testTurnoversLeaveNotInstalledOut(): void {

		$from = new \DateTime()->modify('-'.QuotationSetting::ATTACH_MONTHS.' month')->format('Y-m-d');

		$cSale = \selling\Sale::model()
			->select([
				'structure',
				'net' => new \Sql('SUM(IF(type = "private", priceIncludingVat, priceExcludingVat))', 'float'),
			])
			->whereCreatedAt('>=', $from.' 00:00:00')
			->wherePreparationStatus('IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED])
			->whereProfile('IN', [\selling\Sale::SALE, \selling\Sale::MARKET])
			->group(['structure'])
			->getCollection();

		// Le montant est celui que `getTurnovers()` écarte quand il est nul : une structure sans
		// montant n'en sortirait pas par sa catégorie.
		$cSale = $cSale->find(fn(\selling\Sale $eSale) => $eSale['net'] !== NULL);
		$candidates = $this->getNotInstalled($cSale->getColumnCollection('structure')->getIds());

		if($this->assertTrue($candidates !== [], 'la base porte une structure non installée qui a un chiffre d\'affaires depuis le '.$from) === FALSE) {
			return;
		}

		$turnovers = QuotationLib::getTurnovers($from);
		$notInstalled = $this->getNotInstalled(array_keys($turnovers));

		$this->assertTrue($turnovers !== [], 'le chiffre d\'affaires des structures installées est lu');
		$this->assertEquals([], $notInstalled, 'aucune structure non installée n\'a de chiffre d\'affaires, le lot de nuit ne peut donc pas la rattacher : '.implode(', ', $notInstalled));

	}

	public function testActiveStructuresLeaveNotInstalledOut(): void {

		$from = new \DateTime()->modify('-'.ProductLib::STRUCTURE_DAYS.' day')->format('Y-m-d');

		$cItem = \selling\Item::model()
			->select([
				'structure',
				'net' => new \Sql('SUM(IF(type = "private", netPriceIncludingVat, netPriceExcludingVat))', 'float'),
			])
			->whereCreatedAt('>=', $from.' 00:00:00')
			->whereStatus('IN', [\selling\Sale::CONFIRMED, \selling\Sale::PREPARED, \selling\Sale::DELIVERED])
			->whereProfile('IN', [\selling\Item::SALE, \selling\Item::MARKET])
			->group(['structure'])
			->getCollection();

		// Le seuil est celui de `getActiveStructures()` : une structure qui a peu vendu n'en
		// sortirait pas par sa catégorie.
		$cItem = $cItem->find(fn(\selling\Item $eItem) => $eItem['net'] >= ProductLib::STRUCTURE_MINIMUM);
		$candidates = $this->getNotInstalled($cItem->getColumnCollection('structure')->getIds());

		if($this->assertTrue($candidates !== [], 'la base porte une structure non installée qui a vendu plus de '.ProductLib::STRUCTURE_MINIMUM.' € depuis le '.$from) === FALSE) {
			return;
		}

		$structures = $this->call(ProductLib::class, 'getActiveStructures', [date('Y-m-d')]);
		$notInstalled = $this->getNotInstalled(array_keys($structures));

		$this->assertTrue($structures !== [], 'des structures installées ont un prix catalogue à recalculer');
		$this->assertEquals([], $notInstalled, 'aucune structure non installée n\'a son prix catalogue recalculé : '.implode(', ', $notInstalled));

	}

}
?>
