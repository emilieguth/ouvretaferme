<?php
namespace external;

/**
 * Le produit créé depuis une ligne (c1, R-17) part pré-rempli d'un nom, d'une unité et d'un prix, sur
 * une commande comme sur un ticket (décidé le 2026-11-13) : l'état de dépôt-vente d'un magasin imprime
 * ses libellés en capitales, avec la mention bio et le producteur, rarement l'unité.
 *
 * Les libellés reprennent la forme de l'état du glaçon du 11/11 ; le producteur, les articles et les
 * montants sont inventés.
 *
 * Lancement : dev/test package=external file=LinePrepareProduct
 */
class LinePrepareProductTest extends ImportFixtureTest {

	const HEADER_CONSIGNMENT = [
		'type' => 'commande',
		'depot_vente' => TRUE,
		'releve_ventes' => FALSE,
		'nature' => 'vente',
		'tva' => NULL,
		'especes' => NULL,
		'hors_especes' => NULL,
		'tickets' => NULL,
		'commission' => 12.40,
	];

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::NOW);

	}

	public function testConsignmentName(): void {

		$eDocument = $this->readConsignment();

		foreach([
			'AUBERGINE BIO VALLON' => 'Aubergine',
			'BLETTE BOTTE BIO VALLON' => 'Blette botte',
			'CHOU VERT BIO pièce' => 'Chou vert',
			'CELERI RAVE BIO au kg' => 'Celeri rave',
			'BUTTERNUT au kg BIO' => 'Butternut',
			'MESCLUN BIO' => 'Mesclun',
			'NAVET BIO BOULE' => 'Navet boule',
			'PERSIL bouquet BIO VALLON' => 'Persil bouquet',
			'RADIS BIO pièces' => 'Radis',
		] as $label => $name) {

			$eProduct = $this->prepare($eDocument, $label);

			$this->assertEquals($name, $eProduct['name'], $label);
			$this->assertEquals(\product\Product::YES, $eProduct['organic'], 'la mention bio de « '.$label.' » coche le label');

		}

	}

	public function testConsignmentUnitAndPrice(): void {

		$eDocument = $this->readConsignment();

		foreach([
			'AUBERGINE BIO VALLON' => ['kg', 6.60],
			'BLETTE BOTTE BIO VALLON' => ['bunch', 3.20],
			'CHOU VERT BIO pièce' => ['one', 3.20],
			'CELERI RAVE BIO au kg' => ['kg', 4.00],
			'BUTTERNUT au kg BIO' => ['kg', 4.30],
			'MESCLUN BIO' => ['kg', 15.99],
			'NAVET BIO BOULE' => ['one', 2.50],
			'PERSIL bouquet BIO VALLON' => ['one', 1.80],
			'RADIS BIO pièces' => ['one', 1.50],
		] as $label => [$fqn, $price]) {

			$eProduct = $this->prepare($eDocument, $label);

			$this->assertEquals($this->getUnitId($fqn), $eProduct['unit']['id'], 'l\'unité de « '.$label.' »');
			$this->assertEquals($price, $eProduct['privatePrice'], 'le prix de « '.$label.' »');

		}

		$cLineCompote = LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === 'COMPOTE POMME BIO 580G');

		$this->assertEquals(2, $cLineCompote->count(), 'la vente et le retour de la compote');

		foreach($cLineCompote as $eLine) {

			$eLine['document'] = $eDocument;

			$eProduct = $this->getProductEmpty();
			LineLib::prepareProduct($eLine, $eProduct);

			$this->assertEquals('Compote pomme 580g', $eProduct['name']);
			$this->assertEquals($this->getUnitId('one'), $eProduct['unit']['id'], 'les pots se comptent, leur contenu en kg ne fait pas l\'unité');

			if($eLine['amountIncludingVat'] > 0) {
				$this->assertEquals(4.90, $eProduct['privatePrice'], 'le prix d\'un pot');
			} else {
				$this->assertFalse($eProduct->offsetExists('privatePrice'), 'une ligne de retour ne donne pas de prix');
			}

		}

	}

	/**
	 * Un bon de commande n'imprime pas de montant : le prix reste à saisir, l'unité se lit encore dans la
	 * quantité.
	 */
	public function testPurchaseOrderWithoutAmount(): void {

		$eDocument = $this->readDocument(self::HEADER_CONSIGNMENT + ['total' => NULL], [
			$this->getArticleOrder('POIREAU BIO', 3, NULL),
			$this->getArticleOrder('Pommes de terre', 12.5, NULL),
		]);

		$eProduct = $this->prepare($eDocument, 'POIREAU BIO');

		$this->assertEquals('Poireau', $eProduct['name']);
		$this->assertEquals($this->getUnitId('one'), $eProduct['unit']['id']);
		$this->assertFalse($eProduct->offsetExists('privatePrice'), 'aucun montant, aucun prix');

		$eProduct = $this->prepare($eDocument, 'Pommes de terre');

		$this->assertEquals('Pommes de terre', $eProduct['name'], 'un libellé en casse mixte reste tel quel');
		$this->assertEquals(\product\Product::NO, $eProduct['organic'], 'sans mention bio, le label reste celui de départ');
		$this->assertEquals($this->getUnitId('kg'), $eProduct['unit']['id']);

	}

	/**
	 * Un ticket de balance garde l'unité qu'il imprime, ou son absence : la déduction ne vaut que pour une
	 * commande. Son nom se nettoie comme celui d'une commande.
	 */
	public function testBalanceKeepsItsUnit(): void {

		$eDocument = $this->createDocument([
			['14', 'CAROTTE BIO', 2.500, 'kg', 10.55, 0.55, [1]],
			['15', 'RADIS BIO', 4, NULL, 6.00, 0.31, [1]],
		], settled: FALSE);

		$eProduct = $this->prepare($eDocument, 'CAROTTE BIO');

		$this->assertEquals('Carotte', $eProduct['name']);
		$this->assertEquals(\product\Product::YES, $eProduct['organic']);
		$this->assertEquals($this->getUnitId('kg'), $eProduct['unit']['id']);
		$this->assertEquals(4.22, $eProduct['privatePrice']);

		$eProduct = $this->prepare($eDocument, 'RADIS BIO');

		$this->assertTrue($eProduct['unit']->empty(), 'un ticket sans unité imprimée ne la devine pas');

	}

	/**
	 * Une ligne de commande sans quantité, dont le libellé ne nomme aucune unité, ne laisse rien deviner : le produit
	 * prend l'unité de son type, celle de la page de création, et aucune sans type.
	 */
	public function testOrderWithoutQuantityTakesTheUnitOfItsProfile(): void {

		$eDocument = $this->readDocument(self::HEADER_CONSIGNMENT + ['total' => NULL], [
			array_merge($this->getArticleOrder('CONFITURE ABRICOT', 1, NULL), ['quantite' => NULL]),
		]);

		$this->assertTrue($this->prepare($eDocument, 'CONFITURE ABRICOT')['unit']->empty(), 'sans type, aucune unité');
		$this->assertEquals($this->getUnitId('unit'), $this->prepare($eDocument, 'CONFITURE ABRICOT', \product\Product::FOOD)['unit']['id'], 'un produit transformé, à l\'unité');
		$this->assertEquals($this->getUnitId('kg'), $this->prepare($eDocument, 'CONFITURE ABRICOT', \product\Product::PLANT)['unit']['id'], 'un produit végétal, au kilo');

	}

	private function readConsignment(): Document {

		$articles = [
			$this->getArticleOrder('AUBERGINE BIO VALLON', 1.882, 12.42),
			$this->getArticleOrder('BLETTE BOTTE BIO VALLON', 18, 57.60),
			$this->getArticleOrder('CAROTTE BIO VALLON', 3.268, 13.73),
			$this->getArticleOrder('CHOU VERT BIO pièce', 8, 25.60),
			$this->getArticleOrder('CELERI RAVE BIO au kg', 6.608, 26.43),
			$this->getArticleOrder('BUTTERNUT au kg BIO', 32.276, 138.79),
			$this->getArticleOrder('MESCLUN BIO', 0.252, 4.03),
			$this->getArticleOrder('NAVET BIO BOULE', 2, 5.00),
			$this->getArticleOrder('PERSIL bouquet BIO VALLON', 7, 12.60),
			$this->getArticleOrder('RADIS BIO pièces', 4, 6.00),
			$this->getArticleOrder('COMPOTE POMME BIO 580G', 9, 44.10, ['quantite' => 580, 'unite' => 'g']),
			$this->getArticleOrder('COMPOTE POMME BIO 580G', 1, -4.90, ['quantite' => 580, 'unite' => 'g']),
		];

		$eDocument = $this->readDocument(self::HEADER_CONSIGNMENT + ['total' => round(array_sum(array_column($articles, 'montant')), 2)], $articles, pdf: TRUE);

		$this->assertEquals(Document::ORDER, $eDocument['type']);
		$this->assertEquals(Document::READ, $eDocument['status'], 'l\'état se lit en une commande');

		return $eDocument;

	}

	private function getArticleOrder(string $label, float $quantity, ?float $amount, ?array $content = NULL): array {

		return [
			'numero' => '',
			'libelle' => $label,
			'quantite' => $quantity,
			'unite' => NULL,
			'pieces' => NULL,
			'passages' => NULL,
			'montant' => $amount,
			'montant_ht' => NULL,
			'tva' => NULL,
			'taux' => ($amount === NULL) ? NULL : 5.5,
			'conditionnement' => ($content === NULL) ? NULL : 'Pot '.$content['quantite'].' '.$content['unite'],
			'contenu' => $content,
			'photo' => 1,
		];

	}

	private function prepare(Document $eDocument, string $label, ?string $profile = NULL): \product\Product {

		$cLine = LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === $label);

		$this->assertEquals(1, $cLine->count(), 'une seule ligne « '.$label.' »');

		$eLine = $cLine->first();
		$eLine['document'] = $this->getDocument($eDocument);

		$eProduct = $this->getProductEmpty();

		if($profile !== NULL) {
			$eProduct['profile'] = $profile;
		}

		LineLib::prepareProduct($eLine, $eProduct);

		return $eProduct;

	}

	private function getProductEmpty(): \product\Product {

		return new \product\Product([
			'structure' => $this->eStructure,
			'organic' => \product\Product::NO,
			'vat' => $this->eStructure->conf(\selling\Configuration::class)['defaultVat'],
			'profile' => NULL,
		]);

	}

	private function getUnitId(string $fqn): int {

		return \product\UnitLib::getOneByStructure($this->eStructure, $fqn)['id'];

	}

}
?>
