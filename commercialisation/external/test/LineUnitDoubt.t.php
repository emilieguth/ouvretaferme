<?php
namespace external;

/**
 * Une quantité qui ne se compte pas dans l'unité du produit suggéré ou associé (lot unite-suggestion,
 * décidé le 2026-11-13) : « 8,484 » de mesclun au kg, sur un état de dépôt-vente qui n'imprime pas son
 * unité, vers un Mesclun à la pièce, ou une ligne imprimée en kilos vers un produit à la pièce. La
 * quantité passe en doute (`LineLib::fillStates()`, `figures`), sans retenir l'import.
 *
 * L'état reprend la forme de celui du glaçon du 11/11 : des lignes sans unité, des quantités pesées
 * à trois décimales, un pot au contenu imprimé. Les articles et les montants sont inventés.
 *
 * Lancement : dev/test package=external file=LineUnitDoubt
 */
class LineUnitDoubtTest extends ImportFixtureTest {

	const HEADER_CONSIGNMENT = [
		'type' => 'commande',
		'depot_vente' => TRUE,
		'releve_ventes' => FALSE,
		'nature' => 'vente',
		'rapport' => NULL,
		'balance' => NULL,
		'total' => 251.86,
		'tva' => NULL,
		'especes' => NULL,
		'hors_especes' => NULL,
		'tickets' => NULL,
		'commission' => NULL,
		'emetteur' => ['nom' => 'Magasin du Vallon', 'siren' => NULL, 'tva' => NULL, 'adresse' => NULL, 'email' => NULL],
	];

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

	}

	public function testAWeighedQuantityTowardsAPieceIsDoubted(): void {

		[$eDocument, $products] = $this->createConsignment();
		$cLine = $this->fillStates($eDocument);

		$eLineMesclun = $this->getLine($cLine, 'MESCLUN BIO');

		$this->assertEquals('suggested', $eLineMesclun['state'], 'la suggestion reste posée, le produit est le bon');
		$this->assertTrue($eLineMesclun['eProductSuggested']->is($products['mesclun']));
		$this->assertUnitDoubt($eLineMesclun, $products['mesclun'], 8.484);

		$this->assertEquals([], $this->getLine($cLine, 'SALADE BIO')['figures'], '89 salades se comptent en pièces');
		$this->assertEquals([], $this->getLine($cLine, 'AUBERGINE BIO')['figures'], '1,882 d\'une aubergine au kg');
		$this->assertEquals([], $this->getLine($cLine, 'COMPOTE POMME')['figures'], 'neuf pots de 580 g se comptent en pots');

		$this->assertUnitDoubt($this->getLine($cLine, 'POIREAU BIO'), $products['poireau'], NULL);

	}

	public function testTheDoubtStaysOnceAssociated(): void {

		[$eDocument, $products] = $this->createConsignment();
		$this->associate($eDocument, ['MESCLUN BIO' => $products['mesclun']]);

		$eLineMesclun = $this->getLine($this->fillStates($eDocument), 'MESCLUN BIO');

		$this->assertEquals('done', $eLineMesclun['state']);
		$this->assertUnitDoubt($eLineMesclun, $products['mesclun'], 8.484);

	}

	public function testAQuantitySoldInPiecesLiftsTheDoubt(): void {

		[$eDocument, $products] = $this->createConsignment();
		$this->associate($eDocument, ['MESCLUN BIO' => $products['mesclun'], 'POIREAU BIO' => $products['poireau']]);

		$this->updateQuantitySale($eDocument, 'MESCLUN BIO', 30.0);
		$this->updateQuantitySale($eDocument, 'POIREAU BIO', 6.0);

		$cLine = $this->fillStates($eDocument);

		$this->assertEquals([], $this->getLine($cLine, 'MESCLUN BIO')['figures'], 'trente barquettes saisies dans « Vente »');
		$this->assertEquals([], $this->getLine($cLine, 'POIREAU BIO')['figures'], 'six bottes saisies sur une ligne en kilos');

		$this->updateQuantitySale($eDocument, 'MESCLUN BIO', 8.5);

		$this->assertUnitDoubt($this->getLine($this->fillStates($eDocument), 'MESCLUN BIO'), $products['mesclun'], 8.5);

	}

	public function testTheDoubtDoesNotHoldTheImport(): void {

		[$eDocument, $products] = $this->createConsignment();
		$this->associate($eDocument, [
			'MESCLUN BIO' => $products['mesclun'],
			'SALADE BIO' => $products['salade'],
			'AUBERGINE BIO' => $products['aubergine'],
			'POIREAU BIO' => $products['poireau'],
			'COMPOTE POMME' => $products['compote'],
		]);

		$eSale = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => '2026-10-04']);

		$items = array_filter($this->getSaleItems($eSale), fn(\selling\Item $eItem) => $eItem['product']->is($products['mesclun']));

		$this->assertEquals([8.484], array_values(array_map(fn(\selling\Item $eItem) => $eItem['number'], $items)), 'l\'import garde la quantité lue, le doute l\'a dite');

	}

	/**
	 * Une quantité saisie sur une ligne en doute d'unité porte le montant lu, dont se déduit le prix
	 * unitaire ; sans doute, elle garde le prix unitaire lu et change le montant.
	 */
	public function testAQuantitySoldOnADoubtKeepsTheAmountRead(): void {

		[$eDocument, $products] = $this->createConsignment();
		$this->associate($eDocument, [
			'MESCLUN BIO' => $products['mesclun'],
			'SALADE BIO' => $products['salade'],
			'AUBERGINE BIO' => $products['aubergine'],
			'POIREAU BIO' => $products['poireau'],
			'COMPOTE POMME' => $products['compote'],
		]);
		$this->updateQuantitySale($eDocument, 'MESCLUN BIO', 30.0);
		$this->updateQuantitySale($eDocument, 'POIREAU BIO', 6.0);
		$this->updateQuantitySale($eDocument, 'AUBERGINE BIO', 2.0);
		$this->updateUnitPrice($eDocument, 'POIREAU BIO', 4.10);

		$eSale = ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => '2026-10-04']);

		$items = [];

		foreach($this->getSaleItems($eSale) as $eItem) {
			foreach($products as $name => $eProduct) {
				if($eItem['product']->is($eProduct)) {
					$items[$name] = [$eItem['number'], $eItem['unitPrice'], $eItem['price']];
				}
			}
		}

		$this->assertEquals([30.0, 1.058, 31.74], $items['mesclun'], 'trente pièces saisies gardent les 31,74 € lus');
		$this->assertEquals([6.0, 2.05, 12.3], $items['poireau'], 'six bottes saisies sur des kilos gardent les 12,30 € lus, et non le prix au kilo imprimé');
		$this->assertEquals([2.0, 6.6, 13.2], $items['aubergine'], 'deux kilos saisis sans doute gardent le prix au kilo lu');

	}

	public function testATicketWithoutUnitIsDoubtedToo(): void {

		$eProductBouquet = $this->createProduct('bouquet', 'one');

		$eDocument = $this->readDocument(['total' => 10.00, 'tva' => NULL, 'especes' => 10.00, 'tickets' => NULL] + self::HEADER, [
			$this->getArticleRead('BOUQUET', 1.5, NULL, 6.00),
			$this->getArticleRead('BOUQUET', 1, NULL, 4.00),
		]);

		$cLine = $this->fillStates($eDocument);

		$this->assertUnitDoubt($cLine->find(fn(Line $eLine) => $eLine['quantity'] === 1.5)->first(), $eProductBouquet, 1.5);
		$this->assertEquals([], $cLine->find(fn(Line $eLine) => $eLine['quantity'] === 1.0)->first()['figures']);

	}

	private function assertUnitDoubt(Line $eLine, \product\Product $eProduct, ?float $number): void {

		$this->assertEquals(['quantity'], array_keys($eLine['figures']), $eLine['label']);
		$this->assertEquals('unit', $eLine['figures']['quantity']['doubt'], $eLine['label']);
		$this->assertTrue($eLine['figures']['quantity']['product']->is($eProduct), $eLine['label']);
		$this->assertEquals($number, $eLine['figures']['quantity']['number'], $eLine['label']);

	}

	/** L'état et les produits que ses lignes se voient suggérer, par leur nom. */
	private function createConsignment(): array {

		$products = [
			'mesclun' => $this->createProduct('mesclun', 'one'),
			'salade' => $this->createProduct('salade', 'one'),
			'aubergine' => $this->createProduct('aubergine', 'kg'),
			'poireau' => $this->createProduct('poireau', 'bunch'),
			'compote' => $this->createProduct('compote pomme', 'one'),
		];

		$eDocument = $this->readDocument(self::HEADER_CONSIGNMENT, [
			$this->getArticleRead('MESCLUN BIO', 8.484, NULL, 31.74),
			$this->getArticleRead('SALADE BIO', 89, NULL, 151.30),
			$this->getArticleRead('AUBERGINE BIO', 1.882, NULL, 12.42),
			$this->getArticleRead('POIREAU BIO', 3, 'kg', 12.30),
			['conditionnement' => 'Pot 580 g', 'contenu' => ['quantite' => 580, 'unite' => 'g']] + $this->getArticleRead('COMPOTE POMME', 9, NULL, 44.10),
		], pdf: TRUE);

		return [$eDocument, $products];

	}

	private function getArticleRead(string $label, float $quantity, ?string $unit, float $amount): array {

		return [
			'numero' => '',
			'libelle' => $label,
			'quantite' => $quantity,
			'unite' => $unit,
			'pieces' => NULL,
			'passages' => NULL,
			'montant' => $amount,
			'montant_ht' => NULL,
			'tva' => NULL,
			'taux' => 5.5,
			'conditionnement' => NULL,
			'contenu' => NULL,
			'photo' => 1,
		];

	}

	/**
	 * La quantité saisie dans « Vente ». Sans build() : il jugerait la saisie de l'écran, que le test fixe
	 * à une valeur valide ; le test éprouve ce que le doute fait de la quantité, pas sa saisie.
	 */
	private function updateQuantitySale(Document $eDocument, string $label, float $quantity): void {

		$eLine = $this->getLine(LineLib::getByDocument($eDocument), $label);
		$eLine['quantitySale'] = $quantity;

		LineLib::update($eLine, ['quantitySale']);

	}

	/**
	 * Le prix unitaire imprimé, qu'un état de dépôt-vente ne lit pas. Sans build() : la ligne le reçoit de la
	 * lecture, aucun formulaire ne le saisit.
	 */
	private function updateUnitPrice(Document $eDocument, string $label, float $unitPrice): void {

		$eLine = $this->getLine(LineLib::getByDocument($eDocument), $label);
		$eLine['unitPrice'] = $unitPrice;

		LineLib::update($eLine, ['unitPrice']);

	}

	private function fillStates(Document $eDocument): \Collection {

		$cLine = LineLib::getByDocument($eDocument);
		$control = DocumentLib::getControl($eDocument, $cLine, $this->eStructure);

		LineLib::fillStates($cLine, $control, $control['suggestions']);

		return $cLine;

	}

	private function getLine(\Collection $cLine, string $label): Line {

		return $cLine->find(fn(Line $eLine) => $eLine['label'] === $label)->first();

	}

}
?>
