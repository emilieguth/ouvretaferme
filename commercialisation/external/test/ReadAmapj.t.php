<?php
namespace external;

/**
 * La feuille de distribution d'AmapJ, déposée en .xls (lot amapj) : reconnue à son en-tête, lue cellule
 * par cellule sans partir à la lecture, contrôlée sur ses totaux, puis importée en une vente pour la
 * feuille par le chemin d'une commande.
 *
 * La feuille est écrite par le test (`\util\XlsBookTest`), dans la forme de celle qu'AmapJ exporte : une
 * AMAP, deux produits, trois adhérents fictifs, dont un qui ne prend rien ce jour-là. Aucun fichier réel
 * n'entre dans le test.
 *
 * Lancement : dev/test package=external file=ReadAmapj
 */
class ReadAmapjTest extends ImportFixtureTest {

	const AMAP = 'AMAP des Tilleuls';
	const DELIVERY = '2026-10-15';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

	}

	/**
	 * Les lignes de la feuille, comptées depuis 0 comme `XlsLib::read()` les rend. `$members` remplace
	 * les adhérents, `$cumul` la ligne « Cumul » (montant, puis quantité par colonne de produit).
	 */
	private function getRows(?array $members = NULL, ?array $cumul = NULL, array $dates = [3 => '15/10/2026']): array {

		$rows = [
			0 => [0 => self::AMAP.' - Feuille de distribution producteur du 15 octobre 2026'],
			1 => [0 => 'Contrat légumes'],
			2 => [0 => 'Producteur'],
			3 => [0 => 'Extrait le 10/10/2026 02:47:43'],
			5 => [0 => 'Nom', 1 => 'Prénom', 2 => 'Montant total'] + $dates,
			6 => [3 => 'Panier à 20 €', 4 => 'Oeufs'],
			7 => [3 => 20.0, 4 => 3.5],
			8 => [3 => 'Panier de légumes modifiable', 4 => 'Boîte de six'],
		];

		[$amount, $baskets, $eggs] = $cumul ?? [63.5, 3.0, 1.0];

		$rows[9] = [0 => 'Cumul', 2 => $amount, 3 => $baskets, 4 => $eggs];

		foreach($members ?? [
			['Martin', 'Jeanne', 23.5, 1.0, 1.0],
			['Durand', 'Pierre', 40.0, 2.0, NULL],
			['Petit', 'Luc', 0.0, NULL, NULL],
		] as $position => [$lastName, $firstName, $memberAmount, $memberBaskets, $memberEggs]) {

			$rows[11 + $position] = array_filter(
				[0 => $lastName, 1 => $firstName, 2 => $memberAmount, 3 => $memberBaskets, 4 => $memberEggs],
				fn($value) => $value !== NULL
			);

		}

		return $rows;

	}

	public function testReadsTheSheet(): void {

		$sheet = ReadAmapjLib::getSheet(\util\XlsBookTest::getBook($this->getRows()));

		$this->assertEquals(self::AMAP, $sheet['amap'], 'le nom de l\'AMAP, avant le titre en A1');
		$this->assertEquals(self::DELIVERY, $sheet['date']);
		$this->assertEquals(63.5, $sheet['amount']);
		$this->assertEquals([
			3 => ['name' => 'Panier à 20 €', 'price' => 20.0, 'quantity' => 3.0],
			4 => ['name' => 'Oeufs', 'price' => 3.5, 'quantity' => 1.0],
		], $sheet['products'], 'chaque colonne de produit, à la quantité du Cumul');

		$this->assertEquals(3, count($sheet['members']), 'l\'adhérent qui ne prend rien reste un adhérent');
		$this->assertEquals(['lastName' => 'Durand', 'firstName' => 'Pierre', 'amount' => 40.0, 'quantities' => [3 => 2.0, 4 => 0.0]], $sheet['members'][1], 'une quantité vide vaut zéro');

	}

	public function testReadsAnOrderOfTheAmap(): void {

		$reading = ReadAmapjLib::read(\util\XlsBookTest::getBook($this->getRows()));

		$this->assertEquals('commande', $reading['type']);
		$this->assertEquals('AmapJ', $reading['logiciel']);
		$this->assertEquals(self::AMAP, $reading['client']['nom'], 'l\'AMAP est le client de la vente');
		$this->assertEquals(self::DELIVERY, $reading['date_livraison']);
		$this->assertEquals(63.5, $reading['total']);
		$this->assertEquals(array_keys(self::HEADER), array_keys(array_diff_key($reading, ['articles' => TRUE, 'adherents' => TRUE])), 'le relevé a la forme de celui de la lecture, et porte en plus ses adhérents');

		$this->assertEquals(
			[['Jeanne Martin', 23.5, [['Panier à 20 €', 1.0, 20.0], ['Oeufs', 1.0, 3.5]]], ['Pierre Durand', 40.0, [['Panier à 20 €', 2.0, 40.0]]]],
			array_map(fn(array $member) => [$member['nom'], $member['total'], array_map(fn(array $article) => [$article['libelle'], $article['quantite'], $article['montant']], $member['articles'])], $reading['adherents']),
			'chaque adhérent servi, sans celui qui ne prend rien'
		);

		$this->assertEquals(
			[['Panier à 20 €', 3.0, 60.0], ['Oeufs', 1.0, 3.5]],
			array_map(fn(array $article) => [$article['libelle'], $article['quantite'], $article['montant']], $reading['articles'])
		);

		$rows = $this->getRows([['Martin', 'Jeanne', 60.0, 3.0, NULL]], [60.0, 3.0, 0.0]);

		$this->assertEquals(['Panier à 20 €'], array_column(ReadAmapjLib::read(\util\XlsBookTest::getBook($rows))['articles'], 'libelle'), 'un produit que personne ne prend n\'est pas une ligne');

	}

	// Une feuille qui ne tombe plus juste, retouchée à la main, ne s'importe pas
	public function testRefusesASheetThatDoesNotAddUp(): void {

		$rows = $this->getRows([
			['Martin', 'Jeanne', 25.0, 1.0, 1.0],
			['Durand', 'Pierre', 38.5, 2.0, NULL],
		]);

		$this->assertEquals(Document::SHEET_GAP, ReadAmapjLib::read(\util\XlsBookTest::getBook($rows)), 'un montant qui n\'est pas la somme des quantités par leur prix');

		$this->assertEquals(Document::SHEET_GAP, ReadAmapjLib::read(\util\XlsBookTest::getBook($this->getRows(cumul: [63.5, 4.0, 1.0]))), 'une quantité du Cumul qui n\'est pas la somme des adhérents');
		$this->assertEquals(Document::SHEET_GAP, ReadAmapjLib::read(\util\XlsBookTest::getBook($this->getRows(cumul: [60.0, 3.0, 1.0]))), 'un montant du Cumul qui n\'est pas la somme des adhérents');

		$rows = $this->getRows();
		$rows[9][3] = 'trois';

		$this->assertEquals(Document::SHEET, ReadAmapjLib::read(\util\XlsBookTest::getBook($rows)), 'une quantité qui n\'est pas un nombre ne se dit pas fausse : la feuille n\'est pas lisible');

	}

	public function testRefusesTheDepositedSheetThatDoesNotAddUp(): void {

		$eDocument = $this->depositSheet($this->getRows(cumul: [60.0, 3.0, 1.0]));

		$this->assertEquals([Document::REFUSED, Document::SHEET_GAP], [$eDocument['status'], $eDocument['refusal']]);

		$eRegister = \selling\ExternalRegister::model()
			->select(['refusal'])
			->whereStructure($this->eStructure)
			->whereDocument($eDocument['id'])
			->get();

		$this->assertEquals(\selling\ExternalRegister::SHEET_GAP, $eRegister['refusal']);

	}

	public function testRefusesAnotherWorkbook(): void {

		$this->assertEquals(Document::SHEET, ReadAmapjLib::read(\util\XlsBookTest::getBook([0 => [0 => 'Ventes de la semaine', 1 => 12.0]])), 'un autre classeur');
		$this->assertEquals(Document::SHEET, ReadAmapjLib::read(self::PDF), 'un fichier qui n\'est pas un classeur');

		$rows = $this->getRows();
		$rows[5][1] = 'Adhérent';

		$this->assertEquals(Document::SHEET, ReadAmapjLib::read(\util\XlsBookTest::getBook($rows)), 'un en-tête de colonnes qui n\'est pas celui d\'AmapJ');

	}

	// Une feuille forgée ne déclare pas plus de produits qu'Excel 97 n'a de colonnes
	public function testRefusesTooManyProducts(): void {

		$rows = $this->getRows();

		foreach(range(5, 258) as $column) {
			$rows[6][$column] = 'Produit '.$column;
			$rows[7][$column] = 0.0;
		}

		$this->assertTrue(is_array(ReadAmapjLib::getSheet(\util\XlsBookTest::getBook($rows))), '256 produits se lisent');

		$rows[6][259] = 'Produit 259';
		$rows[7][259] = 0.0;

		$this->assertEquals(Document::SHEET, ReadAmapjLib::read(\util\XlsBookTest::getBook($rows)), '257 produits');

	}

	// Une feuille forgée de quelques Ko ne fait pas garder des millions de quantités
	public function testRefusesTooManyQuantities(): void {

		$rows = $this->getRows();

		foreach(range(5, 254) as $column) {
			$rows[6][$column] = 'Produit '.$column;
			$rows[7][$column] = 0.0;
		}

		$this->assertTrue(is_array(ReadAmapjLib::getSheet(\util\XlsBookTest::getBook($rows))), '252 produits pour trois adhérents se lisent');

		foreach(range(20, 820) as $row) {
			$rows[$row] = [0 => 'Nom '.$row, 1 => 'Prénom', 2 => 0.0];
		}

		$this->assertEquals(Document::SHEET, ReadAmapjLib::read(\util\XlsBookTest::getBook($rows)), '252 produits pour 804 adhérents');

	}

	// Chaque article d'un adhérent devient une ligne à la lecture puis une ligne de vente à l'import
	public function testRefusesTooManyArticlesOfMembers(): void {

		$rows = $this->getRows();

		foreach(range(5, 54) as $column) {
			$rows[6][$column] = 'Produit '.$column;
			$rows[7][$column] = 0.0;
			$rows[9][$column] = 29.0;
		}

		foreach(range(20, 48) as $row) {
			$rows[$row] = [0 => 'Nom '.$row, 1 => 'Prénom', 2 => 0.0] + array_fill(5, 50, 1.0);
		}

		$this->assertTrue(is_array(ReadAmapjLib::getSheet(\util\XlsBookTest::getBook($rows))), '1 453 articles d\'adhérents se lisent');

		$rows[49] = [0 => 'Nom 49', 1 => 'Prénom', 2 => 0.0] + array_fill(5, 50, 1.0);

		foreach(range(5, 54) as $column) {
			$rows[9][$column] = 30.0;
		}

		$this->assertEquals(Document::SHEET, ReadAmapjLib::read(\util\XlsBookTest::getBook($rows)), '1 503 articles d\'adhérents');

	}

	// Chaque adhérent est une vente créée dans la requête de l'import
	public function testRefusesTooManyMembers(): void {

		$rows = $this->getRows(array_map(fn(int $position) => ['Nom '.$position, 'Prénom', 20.0, 1.0, NULL], range(1, 300)), [6000.0, 300.0, 0.0]);

		$this->assertTrue(is_array(ReadAmapjLib::getSheet(\util\XlsBookTest::getBook($rows))), '300 adhérents se lisent');

		$rows = $this->getRows(array_map(fn(int $position) => ['Nom '.$position, 'Prénom', 20.0, 1.0, NULL], range(1, 301)), [6020.0, 301.0, 0.0]);

		$this->assertEquals(Document::SHEET, ReadAmapjLib::read(\util\XlsBookTest::getBook($rows)), '301 adhérents');

	}

	public function testRefusesSeveralDates(): void {

		$this->assertEquals(Document::SHEETS, ReadAmapjLib::read(\util\XlsBookTest::getBook($this->getRows(dates: [3 => '15/10/2026', 4 => '22/10/2026']))), 'deux dates en colonnes');

		$this->assertEquals(Document::SHEETS, ReadAmapjLib::read(\util\XlsBookTest::getBookSheets([
			'15 octobre' => $this->getRows(),
			'22 octobre' => $this->getRows(),
			'Récapitulatif' => [0 => [0 => 'Récapitulatif']],
		])), 'un onglet par date, plus le récapitulatif');

		$this->assertEquals(Document::SHEETS, ReadAmapjLib::read(\util\XlsBookTest::getBookSheets([
			'Récapitulatif' => [0 => [0 => 'Récapitulatif']],
			'15 octobre' => $this->getRows(),
			'22 octobre' => $this->getRows(),
		])), 'le récapitulatif en tête des onglets');

		$this->assertEquals(Document::SHEET, ReadAmapjLib::read(\util\XlsBookTest::getBookSheets([
			'Ventes' => [0 => [0 => 'Ventes de la semaine']],
			'Stocks' => [0 => [0 => 'Stocks']],
		])), 'plusieurs onglets dont aucun n\'est une feuille AmapJ');

	}

	// Déposée, la feuille se lit sans OCR ni modèle, en une commande de l'AMAP
	public function testReadsTheDepositedSheet(): void {

		$eDocument = $this->depositSheet($this->getRows());

		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertEquals(Document::ORDER, $eDocument['type']);
		$this->assertEquals(Document::DOCUMENT, $eDocument['pricing'], 'les montants souscrits par les adhérents');
		$this->assertEquals('AmapJ', $eDocument['software']);
		$this->assertEquals(self::AMAP, $eDocument['buyer']['name']);
		$this->assertEquals(self::DELIVERY, $eDocument['date']);

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals([['Panier à 20 €', 3.0, 60.0], ['Oeufs', 1.0, 3.5]], $cLine->makeArray(fn(Line $eLine) => [$eLine['label'], $eLine['quantity'], $eLine['amountIncludingVat']]));

		$eRegister = \selling\ExternalRegister::model()
			->select(['fileType', 'type', 'software'])
			->whereStructure($this->eStructure)
			->whereDocument($eDocument['id'])
			->get();

		$this->assertEquals([\selling\ExternalRegister::XLS, \selling\ExternalRegister::ORDER, 'AmapJ'], [$eRegister['fileType'], $eRegister['type'], $eRegister['software']], 'le registre garde le fichier Excel');

	}

	public function testRefusesTheDepositedSheet(): void {

		$eDocument = $this->depositSheet($this->getRows(dates: [3 => '15/10/2026', 4 => '22/10/2026']));

		$this->assertEquals([Document::REFUSED, Document::SHEETS], [$eDocument['status'], $eDocument['refusal']]);
		$this->assertEquals(0, LineLib::getByDocument($eDocument)->count());

		$eRegister = \selling\ExternalRegister::model()
			->select(['fileType', 'type', 'refusal'])
			->whereStructure($this->eStructure)
			->whereDocument($eDocument['id'])
			->get();

		$this->assertEquals([\selling\ExternalRegister::XLS, NULL, \selling\ExternalRegister::SHEETS], [$eRegister['fileType'], $eRegister['type'], $eRegister['refusal']]);

	}

	// Un conteneur OLE2 que libmagic ne rattache à aucune application est pris pour un XLS, que la lecture refuse
	public function testAcceptsAnUnknownOle2Container(): void {

		$content = \util\XlsBookTest::container('abc', 'Contenu');

		$this->assertEquals('application/x-ole-storage', new \finfo(FILEINFO_MIME_TYPE)->buffer($content), 'le type que rend libmagic');

		$fw = new \FailWatch();

		$eFile = FileLib::build($content, 0);

		$this->assertFalse($fw->has('File::type'), (string)$fw);
		$this->assertEquals(File::XLS, $eFile['type']);
		$this->assertEquals(Document::SHEET, ReadAmapjLib::read($content));

	}

	// Une feuille fait à elle seule le document, comme un PDF
	public function testRefusesASheetWithPhotos(): void {

		$fw = new \FailWatch();

		$eDocument = new Document(['customer' => new \selling\Customer()]);

		DocumentLib::create($eDocument, new \Collection([
			FileLib::build(\util\XlsBookTest::getBook($this->getRows()), 0),
			FileLib::build(base64_decode(self::PNG), 1),
		]));

		$this->assertTrue($fw->has('Document::files.pdf'), (string)$fw);
		$this->assertTrue($eDocument->offsetExists('id') === FALSE, 'aucun document n\'est créé');

	}

	public function testImportsOneSaleForTheSheet(): void {

		$eCustomer = $this->createCustomer(\selling\Customer::PRIVATE, \selling\Customer::COLLECTIVE);

		$eDocument = $this->depositSheet($this->getRows(), $eCustomer);

		$this->associate($eDocument, [
			'Panier à 20 €' => $this->createProduct('Panier', 'one', privatePrice: 18.0),
			'Oeufs' => $this->createProduct('Oeufs', 'one', privatePrice: 3.0),
		]);

		$eSale = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);

		$this->assertEquals($eCustomer['id'], $eSale['customer']['id']);
		$this->assertEquals(self::DELIVERY, $eSale['deliveredAt']);

		$cItem = \selling\Item::model()
			->select(['name', 'number', 'unitPrice'])
			->whereSale($eSale)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$this->assertEquals([['Panier', 3.0, 20.0], ['Oeufs', 1.0, 3.5]], $cItem->makeArray(fn(\selling\Item $eItem) => [$eItem['name'], $eItem['number'], $eItem['unitPrice']]), 'au prix de la feuille, pas à celui du catalogue');

		$this->assertEquals(0, \payment\Payment::model()->whereSale($eSale)->whereStatus(\payment\Payment::PAID)->count(), 'non payée, comme une commande : la feuille ne dit rien du règlement');
		$this->assertEquals(Document::IMPORTED, $this->getDocument($eDocument)['status']);

	}

	private function depositSheet(array $rows, \selling\Customer $eCustomer = new \selling\Customer()): Document {

		$eDocument = new Document(['customer' => $eCustomer->notEmpty() ? $eCustomer : $this->getCustomer()]);

		DocumentLib::create($eDocument, new \Collection([FileLib::build(\util\XlsBookTest::getBook($rows), 0)]));

		$this->read($eDocument, fn() => throw new \Exception('Une feuille AmapJ ne part pas à la lecture'));

		return $this->getDocument($eDocument);

	}

}
?>
