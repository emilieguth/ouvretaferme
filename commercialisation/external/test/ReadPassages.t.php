<?php
namespace external;

/**
 * Le rapport Z reçu d'une structure le 28/10/2026 : sa balance n'imprime pas de colonne de pièces, et sous
 * un article vendu à la pièce, rien dans la colonne du poids, seulement son nombre de passages (OPER). La
 * lecture rendait ces articles à quantité 0, sans aucun doute à l'écran : le nombre de passages fait
 * désormais la quantité, marquée « à vérifier », un passage pouvant compter plusieurs pièces. Un article
 * pesé garde son poids, et une balance qui imprime une colonne de pièces ou une colonne QUTE garde sa
 * lecture.
 *
 * Lancement : dev/test package=external file=ReadPassages
 */
class ReadPassagesTest extends ImportFixtureTest {

	public function testThePassagesMakeTheQuantityOfAnArticleSoldByThePiece(): void {

		$eDocument = $this->readDocument($this->getHeader(65.08), [
			$this->getScaleArticle('1', 'LAITUE', 0, NULL, NULL, 7, 9.10),
			$this->getScaleArticle('5', 'TOMATE ANCIENNE', 8.996, 'kg', NULL, 1, 44.98),
			$this->getScaleArticle('21', 'CHICOREE', 0, NULL, NULL, 4, 8.00),
			$this->getScaleArticle('32', 'TARTINADES', 0, NULL, NULL, 0, 3.00),
		]);

		$cLine = $this->fillStates($eDocument);

		$eLineLettuce = $this->getLine($cLine, 'LAITUE');
		$this->assertEquals(7.0, $eLineLettuce['quantity']);
		$this->assertTrue($eLineLettuce['unit']->empty(), 'l\'unité vient du produit associé');
		$this->assertTrue($eLineLettuce['quantityPassages']);

		$this->assertEquals(4.0, $this->getLine($cLine, 'CHICOREE')['quantity']);

		$eLineTomato = $this->getLine($cLine, 'TOMATE ANCIENNE');
		$this->assertEquals(8.996, $eLineTomato['quantity'], 'un article pesé garde son poids');
		$this->assertFalse($eLineTomato['quantityPassages']);
		$this->assertEquals([], $eLineTomato['figures']);

		$eLineSpread = $this->getLine($cLine, 'TARTINADES');
		$this->assertEquals(0.0, $eLineSpread['quantity'], 'aucun passage imprimé (CL-1)');
		$this->assertTrue($eLineSpread['quantityPassages']);
		$this->assertEquals(['quantity' => ['doubt' => 'passages']], $eLineSpread['figures']);

		$control = DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure);

		$this->assertEquals([], $control['doubts'], 'le doute sur les passages ne retient pas l\'import');
		$this->assertEquals([$eLineSpread['position']], $control['quantityMissing'], 'seule la ligne sans passage attend sa quantité');

	}

	/**
	 * CL-1 : une ligne à passages lue sans aucun passage porte un montant, et l'import n'en devine pas le
	 * nombre de pièces. Elle le retient jusqu'à ce que sa quantité soit saisie.
	 */
	public function testAnArticleWithoutPassagesWaitsForItsQuantity(): void {

		$eDocument = $this->readDocument($this->getHeader(12.10), [
			$this->getScaleArticle('1', 'LAITUE', 0, NULL, NULL, 7, 9.10),
			$this->getScaleArticle('32', 'TARTINADES', 0, NULL, NULL, 0, 3.00),
		]);

		$this->associate($eDocument, [
			'LAITUE' => $this->createProduct('laitue', 'one'),
			'TARTINADES' => $this->createProduct('tartinades', 'one'),
		]);

		$cLine = $this->fillStates($eDocument);
		$eLineSpread = $this->getLine($cLine, 'TARTINADES');

		$this->assertTrue($eLineSpread['quantityMissing']);
		$this->assertFalse($this->getLine($cLine, 'LAITUE')['quantityMissing']);

		$control = DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure);

		$this->assertEquals([$eLineSpread['position']], $control['quantityMissing']);
		$this->assertFalse($control['ready'], 'l\'import attend la quantité');

		$fw = new \FailWatch();

		try {
			ImportLib::import($this->getDocument($eDocument), ['deliveredAt' => '2026-10-28'] + $this->getPaymentsInput([\payment\MethodLib::CASH => 12.10]));
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Document::quantityMissing'), (string)$fw);
		$this->assertEquals('Indiquez la quantité de TARTINADES, ou supprimez la ligne.', $fw->format()[0][1], 'le refus nomme l\'article');

		$this->correct($eDocument, 'TARTINADES', '2');

		$control = DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure);

		$this->assertEquals([], $control['quantityMissing']);
		$this->assertTrue($control['ready'], 'la quantité saisie débloque l\'import');

	}

	/**
	 * Le doute sur les passages se lève quand le prix particulier du produit redonne le montant au
	 * centime (décidé le 2026-11-04) : 9 laitues à 1,30 € font 11,70 €.
	 */
	public function testPassagesMatchingTheProductPriceRaiseNoDoubt(): void {

		$eDocument = $this->readDocument($this->getHeader(11.70), [
			$this->getScaleArticle('1', 'LAITUE', 0, NULL, NULL, 9, 11.70),
		]);

		$this->associate($eDocument, ['LAITUE' => $this->createProduct('laitue', 'one', privatePrice: 1.30)]);

		$eLineLettuce = $this->getLine($this->fillStates($eDocument), 'LAITUE');

		$this->assertTrue($eLineLettuce['quantityPassages']);
		$this->assertEquals([], $eLineLettuce['figures']);

	}

	public function testPassagesNotMatchingTheProductPriceKeepTheirDoubt(): void {

		$eDocument = $this->readDocument($this->getHeader(14.30), [
			$this->getScaleArticle('1', 'LAITUE', 0, NULL, NULL, 9, 14.30),
		]);

		$eProduct = $this->createProduct('laitue', 'one', privatePrice: 1.30);
		$this->associate($eDocument, ['LAITUE' => $eProduct]);

		$figures = $this->getLine($this->fillStates($eDocument), 'LAITUE')['figures'];

		$this->assertEquals(['doubt' => 'passages'], $figures['quantity']);

	}

	public function testPassagesOfAProductWithoutPriceKeepTheirDoubt(): void {

		$eDocument = $this->readDocument($this->getHeader(11.70), [
			$this->getScaleArticle('1', 'LAITUE', 0, NULL, NULL, 9, 11.70),
		]);

		$this->associate($eDocument, ['LAITUE' => $this->createProduct('laitue', 'one', privatePrice: NULL)]);

		$figures = $this->getLine($this->fillStates($eDocument), 'LAITUE')['figures'];

		$this->assertEquals(['doubt' => 'passages'], $figures['quantity'], 'aucun prix à comparer');

	}

	/**
	 * Un libellé qu'aucun produit de la structure ne rappelle reste sans suggestion, donc sans prix.
	 */
	public function testPassagesWithoutProductKeepTheirDoubt(): void {

		$eDocument = $this->readDocument($this->getHeader(11.70), [
			$this->getScaleArticle('987', 'XQZW', 0, NULL, NULL, 9, 11.70),
		]);

		$eLine = $this->getLine($this->fillStates($eDocument), 'XQZW');

		if($this->assertDecorPresent($eLine['product']->empty() and $eLine['eProductSuggested']->empty(), 'une ligne XQZW sans produit associé ni suggéré') === FALSE) {
			return;
		}

		$this->assertEquals(['doubt' => 'passages'], $eLine['figures']['quantity']);

	}

	/**
	 * Le produit suggéré tient lieu de produit associé, au premier import d'un article.
	 */
	public function testPassagesMatchingTheSuggestedProductPriceRaiseNoDoubt(): void {

		$this->createProduct('rutabaga zebre', 'one', privatePrice: 2.15);

		$eDocument = $this->readDocument($this->getHeader(6.45), [
			$this->getScaleArticle('986', 'RUTABAGA ZEBRE', 0, NULL, NULL, 3, 6.45),
		]);

		$eLine = $this->getLine($this->fillStates($eDocument), 'RUTABAGA ZEBRE');

		if($this->assertDecorPresent($eLine['eProductSuggested']->notEmpty() and $eLine['eProductSuggested']['name'] === 'rutabaga zebre', 'le rutabaga zebre suggéré à la ligne') === FALSE) {
			return;
		}

		$this->assertEquals([], $eLine['figures']);

	}

	/**
	 * Un palier donne le prix de la quantité, comme dans une vente : 9 laitues au palier de 5 à 1,30 €.
	 */
	public function testPassagesMatchingAPriceStepRaiseNoDoubt(): void {

		$eDocument = $this->readDocument($this->getHeader(11.70), [
			$this->getScaleArticle('1', 'LAITUE', 0, NULL, NULL, 9, 11.70),
		]);

		$this->associate($eDocument, ['LAITUE' => $this->createProduct('laitue', 'one', privatePrice: 1.50, privatePriceSteps: [['from' => 5.0, 'price' => 1.30]])]);

		$this->assertEquals([], $this->getLine($this->fillStates($eDocument), 'LAITUE')['figures']);

	}

	/**
	 * Une ligne de retour imprime sa quantité positive et son montant négatif : le prix se compare au
	 * montant sans son signe.
	 */
	public function testAReturnMatchingTheProductPriceRaisesNoDoubt(): void {

		$eDocument = $this->readDocument($this->getHeader(-11.70), [
			$this->getScaleArticle('1', 'LAITUE', 0, NULL, NULL, 9, -11.70),
		]);

		$this->associate($eDocument, ['LAITUE' => $this->createProduct('laitue', 'one', privatePrice: 1.30)]);

		$eLineLettuce = $this->getLine($this->fillStates($eDocument), 'LAITUE');

		if($this->assertDecorPresent($eLineLettuce['quantity'] === 9.0 and $eLineLettuce['amountIncludingVat'] === -11.70, 'une ligne de retour de 9 passages à -11,70 €') === FALSE) {
			return;
		}

		$this->assertEquals([], $eLineLettuce['figures']);

	}

	/**
	 * Un produit pesé sur une ligne à passages sans montant n'est pas le doute du poids
	 * (`DocumentLib::isWeightless()`) : la ligne garde le doute des passages.
	 */
	public function testAWeighedProductWithoutAmountKeepsThePassagesDoubt(): void {

		$eDocument = $this->readDocument($this->getHeader(0.0), [
			$this->getScaleArticle('5', 'TOMATE ANCIENNE', 0, NULL, NULL, 3, 0.0),
		]);

		$this->associate($eDocument, ['TOMATE ANCIENNE' => $this->createProduct('tomate ancienne')]);

		$figures = $this->getLine($this->fillStates($eDocument), 'TOMATE ANCIENNE')['figures'];

		$this->assertEquals(['doubt' => 'passages'], $figures['quantity']);

	}

	/**
	 * Un montant nul se redonne au prix nul pour toute quantité : il ne dit pas que les passages sont
	 * des pièces, et la ligne garde son doute.
	 */
	public function testPassagesOfAFreeProductKeepTheirDoubt(): void {

		$eDocument = $this->readDocument($this->getHeader(0.0), [
			$this->getScaleArticle('1', 'LAITUE', 0, NULL, NULL, 3, 0.0),
		]);

		$this->associate($eDocument, ['LAITUE' => $this->createProduct('laitue', 'one', privatePrice: 0.0)]);

		$figures = $this->getLine($this->fillStates($eDocument), 'LAITUE')['figures'];

		$this->assertEquals(['doubt' => 'passages'], $figures['quantity']);

	}

	/**
	 * Les passages d'un produit pesé ne comptent jamais ses kilos, même quand son prix au kilo redonne
	 * le montant : la ligne garde le doute du poids (`DocumentLib::isWeightless()`).
	 */
	public function testAWeighedProductMatchingItsPriceKeepsTheWeightDoubt(): void {

		$eDocument = $this->readDocument($this->getHeader(9.0), [
			$this->getScaleArticle('5', 'TOMATE ANCIENNE', 0, NULL, NULL, 3, 9.0),
		]);

		$this->associate($eDocument, ['TOMATE ANCIENNE' => $this->createProduct('tomate ancienne', 'kg', privatePrice: 3.0)]);

		$figures = $this->getLine($this->fillStates($eDocument), 'TOMATE ANCIENNE')['figures'];

		$this->assertEquals(['doubt' => 'weight'], $figures['quantity']);

	}

	public function testAPiecesOrQuteColumnKeepsItsQuantity(): void {

		$eDocument = $this->readDocument($this->getHeader(57.60), [
			$this->getScaleArticle('2', 'komatsuna', 22, NULL, NULL, 21, 52.80),
			$this->getScaleArticle('3', 'Aromatique', 0, 'kg', 4, NULL, 4.80),
		]);

		$cLine = $this->fillStates($eDocument);

		$eLineKomatsuna = $this->getLine($cLine, 'komatsuna');
		$this->assertEquals(22.0, $eLineKomatsuna['quantity'], 'la colonne QUTE, pas celle qui compte les ventes');
		$this->assertFalse($eLineKomatsuna['quantityPassages']);
		$this->assertEquals([], $eLineKomatsuna['figures']);

		$eLineHerbs = $this->getLine($cLine, 'Aromatique');
		$this->assertEquals(4.0, $eLineHerbs['quantity'], 'la colonne des pièces');
		$this->assertFalse($eLineHerbs['quantityPassages']);

	}

	/**
	 * La balance imprime aussi le nombre de passages sous un article pesé : un poids que la lecture n'a pas
	 * lu ne s'importe pas pour un kilo par passage, la ligne associée à un produit pesé attend son poids.
	 */
	public function testAWeighedProductSoldOnPassagesWaitsForItsWeight(): void {

		$eDocument = $this->readDocument($this->getHeader(54.08), [
			$this->getScaleArticle('1', 'LAITUE', 0, NULL, NULL, 7, 9.10),
			$this->getScaleArticle('5', 'TOMATE ANCIENNE', 0, NULL, NULL, 1, 44.98),
		]);

		$this->associate($eDocument, [
			'LAITUE' => $this->createProduct('laitue', 'one'),
			'TOMATE ANCIENNE' => $this->createProduct('tomate ancienne'),
		]);

		$cLine = $this->fillStates($eDocument);

		$this->assertEquals(['quantity' => ['doubt' => 'weight']], $this->getLine($cLine, 'TOMATE ANCIENNE')['figures']);
		$this->assertEquals('passages', $this->getLine($cLine, 'LAITUE')['figures']['quantity']['doubt'], '7 passages à 3,00 € ne font pas 9,10 €');
		$this->assertEquals(['TOMATE ANCIENNE'], DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure)['doubts']['weight'], 'le poids manquant retient l\'import, et l\'article se nomme');

	}

	/**
	 * Au premier import, la ligne n'est associée à rien : l'import vendrait le produit suggéré, pesé, pour un
	 * kilo par passage.
	 */
	public function testASuggestedWeighedProductWaitsForItsWeightToo(): void {

		$this->createProduct('tomate ancienne');

		$eDocument = $this->readDocument($this->getHeader(44.98), [
			$this->getScaleArticle('5', 'TOMATE ANCIENNE', 0, NULL, NULL, 1, 44.98),
		]);

		$cLine = $this->fillStates($eDocument);
		$eLineTomato = $this->getLine($cLine, 'TOMATE ANCIENNE');

		if($this->assertDecorPresent($eLineTomato['eProductSuggested']->notEmpty(), 'la tomate ancienne pesée suggérée à la ligne') === FALSE) {
			return;
		}

		$this->assertEquals(['quantity' => ['doubt' => 'weight']], $eLineTomato['figures']);

		$control = DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure);

		$this->assertEquals(['TOMATE ANCIENNE'], $control['doubts']['weight']);
		$this->assertFalse($control['ready'], 'l\'import attend le poids');

	}

	/**
	 * Le poids saisi sur la ligne lève l'attente ; la ligne reprise telle quelle, ou associée, la garde.
	 */
	public function testACorrectedQuantityIsNoMorePassages(): void {

		$eDocument = $this->readDocument($this->getHeader(44.98), [
			$this->getScaleArticle('5', 'TOMATE ANCIENNE', 0, NULL, NULL, 1, 44.98),
		]);

		$this->associate($eDocument, ['TOMATE ANCIENNE' => $this->createProduct('tomate ancienne')]);

		$this->correct($eDocument, 'TOMATE ANCIENNE', '1');

		$this->assertTrue($this->getLine(LineLib::getByDocument($eDocument), 'TOMATE ANCIENNE')['quantityPassages'], 'la quantité reprise telle quelle');
		$this->assertEquals(['TOMATE ANCIENNE'], DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure)['doubts']['weight']);

		$this->correct($eDocument, 'TOMATE ANCIENNE', '8.996');

		$cLine = $this->fillStates($eDocument);
		$eLineTomato = $this->getLine($cLine, 'TOMATE ANCIENNE');

		$this->assertEquals(8.996, $eLineTomato['quantity']);
		$this->assertFalse($eLineTomato['quantityPassages']);
		$this->assertEquals([], $eLineTomato['figures']);

		$control = DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $this->eStructure);

		$this->assertEquals([], $control['doubts']);
		$this->assertTrue($control['ready'], 'le poids saisi débloque l\'import');

	}

	public function testAQuantityReadWinsOverThePassagesWhateverThePhotoOrder(): void {

		$articlePassages = $this->getScaleArticle('5', 'TOMATE ANCIENNE', 0, NULL, NULL, 1, 44.98);
		$articleWeight = $this->getScaleArticle('5', 'TOMATE ANCIENNE', 8.996, 'kg', NULL, 1, 44.98);
		$articleWeight['photo'] = 2;

		foreach([[$articlePassages, $articleWeight], [$articleWeight, $articlePassages]] as $articles) {

			$cLine = ReadLib::getLines($articles, \product\UnitLib::getByStructure($this->eStructure));

			$this->assertEquals([8.996], $cLine->getColumn('quantity'));
			$this->assertEquals([FALSE], $cLine->getColumn('quantityPassages'));

		}

	}

	public function testTheArticlesNamedAreEscaped(): void {

		$this->assertEquals('LAITUE', DocumentUi::getLabels(['LAITUE', 'LAITUE']));
		$this->assertEquals('&lt;b&gt;LAITUE &amp; co&lt;/b&gt;, CHICOREE et TOMATE', DocumentUi::getLabels(['<b>LAITUE & co</b>', 'CHICOREE', 'TOMATE']), 'un libellé lu se pose dans un message en HTML');

	}

	private function getHeader(float $total): array {

		return [
			'total' => $total,
			'tva' => NULL,
			'especes' => NULL,
			'hors_especes' => NULL,
		] + self::HEADER;

	}

	private function getScaleArticle(string $number, string $label, float $quantity, ?string $unit, ?int $pieces, ?int $passages, float $amount): array {

		return [
			'numero' => $number,
			'libelle' => $label,
			'quantite' => $quantity,
			'unite' => $unit,
			'pieces' => $pieces,
			'passages' => $passages,
			'montant' => $amount,
			'montant_ht' => NULL,
			'tva' => NULL,
			'taux' => NULL,
			'conditionnement' => NULL,
			'contenu' => NULL,
			'photo' => 1,
		];

	}

	// La ligne enregistrée depuis son formulaire, avec la quantité saisie et le reste tel que lu
	private function correct(Document $eDocument, string $label, string $quantity): void {

		$eLine = $this->getLine(LineLib::getByDocument($eDocument), $label);
		$eLine->build(LineLib::getPropertiesUpdate(), [
			'label' => $eLine['label'],
			'number' => $eLine['number'],
			'quantity' => $quantity,
			'unit' => $eLine['unit']->empty() ? '' : $eLine['unit']['id'],
			'amountIncludingVat' => (string)$eLine['amountIncludingVat'],
			'vatAmount' => ($eLine['vatAmount'] === NULL) ? '' : (string)$eLine['vatAmount'],
		], new \PropertyList('update'));

		LineLib::update($eLine, LineLib::getPropertiesUpdate());

	}

	private function fillStates(Document $eDocument): \Collection {

		$cLine = LineLib::getByDocument($eDocument);
		$control = DocumentLib::getControl($eDocument, $cLine, $this->eStructure);

		LineLib::fillStates($cLine, $control, $control['suggestions'], LineLib::getPricesUsualByDocument($eDocument, $cLine));

		return $cLine;

	}

	private function getLine(\Collection $cLine, string $label): Line {

		return $cLine->find(fn(Line $eLine) => $eLine['label'] === $label)->first();

	}

}
