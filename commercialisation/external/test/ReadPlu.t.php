<?php
namespace external;

/**
 * Le rapport PLU du Pota'Djé du 12/10/2026 (CL-115) : chaque article s'y imprime sur trois lignes, ses
 * nombres (PLU, COMPT, QUTE), son total, puis son libellé en dessous. Une lecture de production l'a rendu
 * en 44 lignes au lieu de 22, les nombres d'un côté, COMPT pris pour la quantité et QUTE pour le montant,
 * le libellé de l'autre avec le total. Rien ne recolle ces lignes, les colonnes étant déjà mal attribuées :
 * c'est le doute sur le total qui doit bloquer l'import, et la lecture qui doit l'éviter.
 *
 * Lancement : dev/test package=external file=ReadPlu
 */
class ReadPluTest extends ImportFixtureTest {

	/** Les six premiers articles du rapport : numéro, COMPT, QUTE, total, libellé. */
	const PLU = [
		['1', 11, 12, 18.00, 'salade'],
		['3', 2, 2.166, 4.33, 'pdt'],
		['7', 5, 1.986, 11.93, 'epinard'],
		['8', 5, 2.480, 8.18, 'navet'],
		['11', 2, 0.760, 5.32, 'echalotte'],
		['14', 4, 2.036, 6.51, 'choux'],
	];

	const TOTAL = 54.27;

	const HEADER_PLU = [
		'total' => self::TOTAL,
		'tva' => NULL,
		'especes' => NULL,
		'hors_especes' => NULL,
	] + self::HEADER;

	public function testAnArticleReadOnceIsReady(): void {

		$articles = array_map(fn(array $plu) => $this->getPlu($plu[0], $plu[4], $plu[2], $plu[3]), self::PLU);

		$eDocument = $this->readDocument(self::HEADER_PLU, $articles);
		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals(array_column(self::PLU, 4), $cLine->getColumn('label'));
		$this->assertEquals(array_map(floatval(...), array_column(self::PLU, 2)), array_map(floatval(...), $cLine->getColumn('quantity')), 'la quantité est QUTE, pas COMPT');
		$this->assertEquals(array_column(self::PLU, 3), $cLine->getColumn('amountIncludingVat'));
		$this->assertEquals([], DocumentLib::getControl($eDocument, $cLine, $this->eStructure)['doubts']);

	}

	public function testAnArticleCutInTwoIsADoubt(): void {

		$articles = [];

		foreach(self::PLU as [$number, $count, $quantity, $amount, $label]) {
			$articles[] = $this->getPlu($number, '', $count, $quantity);
			$articles[] = $this->getPlu('', $label, 0, $amount);
		}

		$eDocument = $this->readDocument(self::HEADER_PLU, $articles);
		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals(2 * count(self::PLU), $cLine->count());

		$control = DocumentLib::getControl($eDocument, $cLine, $this->eStructure);

		$this->assertTrue(array_key_exists('amount', $control['doubts']), 'les quantités lues comme montants dépassent le total');
		$this->assertFalse($control['ready'], 'un doute bloque l\'import');

	}

	/**
	 * Le rapport n'imprime aucune unité : ses lignes n'en portent pas, et le choix d'un produit levait
	 * « Property unit[fqn, type] » sur `line:doAssociate` (Pota'Djé, 12/10/2026).
	 */
	public function testAnArticleWithoutUnitTakesAProduct(): void {

		$eDocument = $this->readDocument(self::HEADER_PLU, [$this->getPlu('1', 'salade', 12, 18.00)]);
		$eProduct = $this->createProduct('Salade du test '.uniqid(), 'one');

		$eLine = LineLib::getByDocument($eDocument)->first();
		$eLine['document'] = $eDocument;

		$this->assertTrue($eLine['unit']->empty());

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate('product'), ['product' => $eProduct['id']], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::associate($eLine, 'product');

		$this->assertEquals($eProduct['id'], LineLib::getByDocument($eDocument)->first()['product']['id']);

	}

	private function getPlu(string $number, string $label, float $quantity, float $amount): array {

		return [
			'numero' => $number,
			'libelle' => $label,
			'quantite' => $quantity,
			'unite' => NULL,
			'pieces' => NULL,
			'passages' => NULL,
			'montant' => $amount,
			'montant_ht' => NULL,
			'tva' => NULL,
			'taux' => NULL,
			'conditionnement' => NULL,
			'contenu' => NULL,
			'photo' => 1,
		];

	}

}
