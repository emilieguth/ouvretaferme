<?php
namespace external;

/**
 * La commande lue sur la capture d'une conversation (lot commande par message, brief du
 * 2026-10-18) : un bon de commande d'une autre source. La date se rapporte au jour du dépôt et reste à
 * confirmer, une portion écrite par le client arrive sans quantité et bloque l'import jusqu'à ce qu'elle soit
 * remplie ou retirée.
 *
 * La conversation reprend la capture de l'exemple (mâche pour 4 personnes, 3 poireaux, 500 g de carottes, un
 * colis de viande cité), déposée le lundi de `NOW`. La lecture est celle du décor.
 *
 * Lancement : dev/test package=external file=ImportMessage
 */
class ImportMessageTest extends ImportFixtureTest {

	const DEPOSITED = '2026-10-05';
	const DELIVERY = '2026-10-09';

	const HEADER_MESSAGE = [
		'type' => 'commande',
		'conversation' => TRUE,
		'nature' => 'vente',
		'date_livraison' => self::DELIVERY,
		'date_phrase' => 'si possible vendredi',
		'total' => NULL,
		'tva' => NULL,
		'especes' => NULL,
		'hors_especes' => NULL,
	];

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

	}

	public function testReadsAConversationAsAnOrder(): void {

		$eDocument = $this->readMessage();

		$this->assertEquals(Document::ORDER, $eDocument['type']);
		$this->assertEquals(Document::READ, $eDocument['status']);
		$this->assertEquals(self::DELIVERY, $eDocument['date'], 'le vendredi demandé, rapporté au jour du dépôt');
		$this->assertTrue($eDocument['dateDeduced'], 'une date tirée d\'une conversation se confirme toujours');
		$this->assertEquals('si possible vendredi', $eDocument['datePhrase']);

		$eLine = $this->getLine($eDocument, 'mâche');

		$this->assertEquals(NULL, $eLine['quantity'], 'une portion ne se convertit jamais');
		$this->assertEquals('pour 4 personnes', $eLine['unitPrinted'], 'les mots du client restent à côté de la quantité');

		$eLine = $this->getLine($eDocument, 'carottes');

		$this->assertEquals(500.0, $eLine['quantity']);
		$this->assertEquals('gram', $eLine['unit']['fqn']);
		$this->assertEquals(NULL, $eLine['unitPrinted'], 'les mots « 500 g » se lisent dans la quantité et son unité, ils ne se répètent pas à côté');
		$this->assertEquals(0.5, LineLib::getNumberOrder($eLine, $this->createProduct('carotte', 'kg')), '500 g valent 0,5 kg sur un produit au kilo');

		$eLine = $this->getLine($eDocument, 'poireaux');

		$this->assertEquals(NULL, $eLine['unitPrinted'], 'le « 3 » du client est la quantité');
		$this->assertEquals(3.0, LineLib::getNumberOrder($eLine, $this->createProduct('poireau', 'one')), 'trois poireaux à la pièce');
		$this->assertEquals(NULL, LineLib::getNumberOrder($eLine, $this->createProduct('poireau au kilo', 'kg')), 'trois poireaux sur un produit au kilo attendent un poids (CL-119)');

		$this->assertTrue($this->getLine($eDocument, 'colis de viande')->notEmpty(), 'un produit cité sans être demandé est une ligne proposée (M-6)');

	}

	public function testKeepsThePrintedOrderDateUndeduced(): void {

		$eDocument = $this->readMessage(['conversation' => FALSE, 'date_phrase' => 'vendredi'] + self::HEADER_MESSAGE);

		$this->assertFalse($eDocument['dateDeduced'], 'un bon de commande imprimé porte sa date');
		$this->assertEquals(NULL, $eDocument['datePhrase'], 'la phrase ne se garde que sur une conversation');

	}

	public function testFallsBackOnTheDepositDate(): void {

		$eDocument = $this->readMessage(['date_livraison' => NULL, 'date_phrase' => NULL] + self::HEADER_MESSAGE);

		$this->assertEquals(self::DEPOSITED, $eDocument['date'], 'sans jour écrit, le jour du dépôt');
		$this->assertTrue($eDocument['dateDeduced'], 'toujours à confirmer');
		$this->assertEquals(NULL, $eDocument['datePhrase']);

	}

	public function testCutsALongPhrase(): void {

		$eDocument = $this->readMessage(['date_phrase' => str_repeat('si possible vendredi, ', 10)] + self::HEADER_MESSAGE);

		$this->assertEquals(Document::READ, $eDocument['status'], 'une phrase trop longue ne fait pas échouer la lecture');
		$this->assertEquals(rtrim(mb_substr(str_repeat('si possible vendredi, ', 10), 0, 100)), $eDocument['datePhrase']);

	}

	public function testBringsTheDateBackToTheWrittenDay(): void {

		$eDocument = $this->readMessage(['date_livraison' => '2026-10-10'] + self::HEADER_MESSAGE);

		$this->assertEquals(self::DELIVERY, $eDocument['date'], 'un samedi lu pour « si possible vendredi » revient au vendredi le plus proche');

		$eDocument = $this->readMessage(['date_livraison' => '2026-10-12', 'date_phrase' => 'lundi ou mardi'] + self::HEADER_MESSAGE);

		$this->assertEquals('2026-10-12', $eDocument['date'], 'deux jours écrits laissent la date lue');

	}

	public function testRefusesNothingOnAConversationThatOrdersNothing(): void {

		$eDocument = $this->readDocument(['type' => 'balance', 'nature' => 'plusieurs', 'date_livraison' => NULL, 'date_phrase' => NULL] + self::HEADER_MESSAGE, []);

		$this->assertEquals(Document::UNREADABLE, $eDocument['status'], 'une conversation sans article ne commande rien, quoi que la lecture dise de son type et de sa nature');
		$this->assertEquals(NULL, $eDocument['refusal']);

	}

	public function testGivesNoPackagingToAWeightWrittenByTheCustomer(): void {

		$eDocument = $this->readDocument(self::HEADER_MESSAGE, [
			$this->getArticleMessage('tomates', 1, 'kg', '1 kg', ['quantite' => 1, 'unite' => 'kg']),
		]);

		$eLine = $this->getLine($eDocument, 'tomates');

		$this->assertEquals(1.0, $eLine['quantity']);
		$this->assertEquals('kg', $eLine['unit']['fqn']);
		$this->assertEquals(NULL, $eLine['packaging'], 'un kilo écrit par le client est la quantité, pas un conditionnement');

	}

	public function testWaitsForTheMissingQuantity(): void {

		$eDocument = $this->readMessage();
		$this->associate($eDocument, $this->createProducts());

		$fw = $this->import($eDocument);

		$this->assertTrue($fw->has('Document::quantityMissing'), 'la mâche attend sa quantité : '.$fw);
		$this->assertTrue(in_array(['Document::quantityMissing', 'Indiquez la quantité de mâche, ou supprimez la ligne.', NULL], $fw->format(), TRUE), 'le refus nomme l\'article de la commande');

		$eDocument = $this->getDocument($eDocument);
		DocumentLib::fillState($eDocument, $this->eStructure, LineLib::getByDocument($eDocument));

		$eLine = $this->getLine($eDocument, 'mâche');

		$this->assertEquals([$eLine['position']], $eDocument['control']['quantityMissing']);
		$this->assertFalse($eDocument['control']['ready']);

		$eLine['document'] = DocumentLib::getById($eLine['document']);

		$fw = new \FailWatch();
		$eLine->build(['quantitySale'], ['quantitySale' => ''], new \PropertyList('update'));

		$this->assertTrue($fw->has('Line::quantitySale.required'), 'seule la lecture laisse une quantité à compléter');

		$fw = new \FailWatch();
		$eLine->build(['quantitySale'], ['quantitySale' => '0.4'], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::updateSale($eLine, new \product\Product());

		$this->assertFalse($this->import($eDocument)->has('Document::quantityMissing'), 'la quantité saisie lève le blocage');

	}

	public function testWaitsForTheWeightOfPiecesSoldByTheKilo(): void {

		$eDocument = $this->readMessage();
		$this->associate($eDocument, ['poireaux' => $this->createProduct('poireau au kilo', 'kg')] + $this->createProducts());

		LineLib::delete($this->getLine($eDocument, 'mâche'));

		$eDocument = $this->getDocument($eDocument);
		DocumentLib::fillState($eDocument, $this->eStructure, LineLib::getByDocument($eDocument));

		$eLine = $this->getLine($eDocument, 'poireaux');

		$this->assertEquals([$eLine['position']], $eDocument['control']['quantityMissing'], 'trois poireaux sur un produit au kilo attendent leur poids, qui ne se devine pas');

		$eLine['quantitySale'] = 1.2;

		LineLib::updateSale($eLine, new \product\Product());

		$this->assertFalse($this->import($eDocument)->has('Document::quantityMissing'), 'le poids saisi lève le blocage');

	}

	public function testEnteringASaleAssociatesTheSuggestedProduct(): void {

		$eDocument = $this->readMessage();
		$eProduct = $this->createProduct('mâche', 'kg');

		foreach(['quantitySale' => 0.4, 'unitPrice' => 18.0] as $property => $value) {

			$eLine = $this->getLine($eDocument, 'mâche');

			$this->assertTrue($eLine['product']->empty(), $property.' : la ligne n\'a qu\'une suggestion');

			$eLine[$property] = $value;

			LineLib::updateSale($eLine, $eProduct);

			$eLine = $this->getLine($eDocument, 'mâche');

			$this->assertEquals($eProduct['id'], $eLine['product']['id'], $property.' : saisir sur la ligne vaut accepter la suggestion');
			$this->assertEquals($value, $eLine[$property], $property.' : la saisie survit à l\'association, qui efface les valeurs du produit d\'avant');

			$eLine['product'] = new \product\Product();

			LineLib::associate($eLine, 'product');

		}

	}

	public function testEnteringASaleKeepsThePriceAlreadyEntered(): void {

		$eDocument = $this->readMessage();
		$eProduct = $this->createProduct('mâche', 'kg');

		// Une ligne d'avant ce lot : le prix se saisissait sur une suggestion sans l'associer
		$eLine = $this->getLine($eDocument, 'mâche');
		$eLine['unitPrice'] = 18.0;
		LineLib::update($eLine, ['unitPrice']);

		$eLine = $this->getLine($eDocument, 'mâche');
		$eLine['quantitySale'] = 0.4;

		LineLib::updateSale($eLine, $eProduct);

		$eLine = $this->getLine($eDocument, 'mâche');

		$this->assertEquals($eProduct['id'], $eLine['product']['id'], 'la quantité saisie associe la suggestion');
		$this->assertEquals(18.0, $eLine['unitPrice'], 'le prix déjà saisi pour ce produit survit à l\'association');
		$this->assertEquals(0.4, $eLine['quantitySale'], 'la quantité saisie est écrite');

	}

	public function testEnteringASaleKeepsTheChosenProduct(): void {

		$eDocument = $this->readMessage();
		$products = $this->createProducts();
		$this->associate($eDocument, $products);

		$eLine = $this->getLine($eDocument, 'mâche');
		$eLine['quantitySale'] = 0.4;

		LineLib::updateSale($eLine, $this->createProduct('mâche en botte', 'bunch'));

		$this->assertEquals($products['mâche']['id'], $this->getLine($eDocument, 'mâche')['product']['id'], 'une suggestion ne remplace pas le produit choisi');

	}

	public function testRemovingTheLineLiftsTheWait(): void {

		$eDocument = $this->readMessage();
		$this->associate($eDocument, $this->createProducts());

		LineLib::delete($this->getLine($eDocument, 'mâche'));

		$this->assertFalse($this->import($eDocument)->has('Document::quantityMissing'), 'la ligne retirée ne bloque plus');

	}

	public function testChangingTheDateConfirmsIt(): void {

		$eDocument = $this->readMessage();
		$eDocument['date'] = '2026-10-10';

		DocumentLib::update($eDocument, ['date']);

		$eDocument = $this->getDocument($eDocument);

		$this->assertFalse($eDocument['dateDeduced'], 'une date choisie n\'est plus déduite');
		$this->assertEquals('si possible vendredi', $eDocument['datePhrase'], 'la phrase du client reste affichée');

	}

	public function testWaitsForTheConfirmedDate(): void {

		$eDocument = $this->readMessage();
		$this->associate($eDocument, $this->createProducts());

		LineLib::delete($this->getLine($eDocument, 'mâche'));

		$this->assertTrue($this->import($eDocument)->has('Document::dateDeduced'), 'une date déduite se confirme avant l\'import');

		$eDocument = $this->getDocument($eDocument);
		DocumentLib::confirmDate($eDocument);

		$eDocument = $this->getDocument($eDocument);

		$this->assertFalse($eDocument['dateDeduced']);
		$this->assertEquals(self::DELIVERY, $eDocument['date'], 'confirmer ne change pas la date');
		$this->assertFalse($eDocument->acceptConfirmDate(), 'une date confirmée ne se confirme plus');
		$this->assertFalse($this->import($eDocument)->has('Document::dateDeduced'));

	}

	public function testCorrectingTheDateLiftsTheWait(): void {

		$eDocument = $this->readMessage();
		$eDocument['date'] = '2026-10-10';

		DocumentLib::update($eDocument, ['date']);

		$this->assertFalse($this->import($eDocument)->has('Document::dateDeduced'), 'corriger la date vaut confirmation');

	}

	public function testThePrintedOrderNeedsNoConfirmation(): void {

		$eDocument = $this->readMessage(['conversation' => FALSE] + self::HEADER_MESSAGE);

		$this->assertFalse($eDocument->acceptConfirmDate());
		$this->assertFalse($this->import($eDocument)->has('Document::dateDeduced'), 'un bon de commande imprimé porte sa date');

	}

	private function readMessage(array $header = self::HEADER_MESSAGE): Document {
		return $this->readDocument($header, $this->getArticles());
	}

	private function getArticles(): array {

		return [
			$this->getArticleMessage('mâche', NULL, NULL, 'pour 4 personnes'),
			$this->getArticleMessage('poireaux', 3, NULL, '3'),
			$this->getArticleMessage('carottes', 500, 'g', '500 g'),
			$this->getArticleMessage('colis de viande', 1, NULL, NULL),
		];

	}

	private function getArticleMessage(string $label, ?float $quantity, ?string $unit, ?string $words, ?array $content = NULL): array {

		return [
			'numero' => '',
			'libelle' => $label,
			'quantite' => $quantity,
			'unite' => $unit,
			'pieces' => NULL,
			'passages' => NULL,
			'montant' => NULL,
			'montant_ht' => NULL,
			'tva' => NULL,
			'taux' => NULL,
			'conditionnement' => $words,
			'contenu' => $content,
			'photo' => 1,
		];

	}

	private function createProducts(): array {

		return [
			'mâche' => $this->createProduct('mâche', 'kg'),
			'poireaux' => $this->createProduct('poireau', 'one'),
			'carottes' => $this->createProduct('carotte', 'kg'),
			'colis de viande' => $this->createProduct('colis de viande', 'one'),
		];

	}

	private function getLine(Document $eDocument, string $label): Line {
		return LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === $label, limit: 1);
	}

	private function import(Document $eDocument): \FailWatch {

		$fw = new \FailWatch();

		try {
			ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => self::DELIVERY]);
		} catch(\FailAction) {
		}

		return $fw;

	}

}
