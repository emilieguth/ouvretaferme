<?php
namespace external;

/**
 * Les gestes d'une ligne sur l'écran de vérification (bout 2b) : l'associer à un produit ou en faire un
 * article sans produit (F1, R-15), confirmer une suggestion ou toutes (R-14), la corriger (c2, R-33),
 * l'ajouter (R-08), et ce que l'écran dit d'une correspondance devenue incompatible (R-16).
 *
 * Lancement : dev/test package=external file=Line
 */
class LineTest extends ImportFixtureTest {

	public function testAssociate(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument(settled: FALSE);
		$eProduct = $this->createProduct('Aubergine du test '.uniqid());

		$eLine = $this->getLine($eDocument, 'Aubergine Violette');

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate('product'), ['product' => $eProduct['id']], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::associate($eLine, 'product');

		$eLine = $this->getLine($eDocument, 'Aubergine Violette');

		$this->assertEquals($eProduct['id'], $eLine['product']['id']);
		$this->assertFalse($eLine['free']);

		// « Sans produit » efface le produit
		$eLine->build(LineLib::getPropertiesUpdate('free'), ['free' => '1'], new \PropertyList('update'));

		LineLib::associate($eLine, 'free');

		$eLine = $this->getLine($eDocument, 'Aubergine Violette');

		$this->assertTrue($eLine['product']->empty());
		$this->assertTrue($eLine['free']);

		// Une ligne sans produit qu'on associe ensuite perd son « sans produit », et garde le produit choisi
		$eLine->build(LineLib::getPropertiesUpdate('product'), ['product' => $eProduct['id']], new \PropertyList('update'));

		LineLib::associate($eLine, 'product');

		$eLine = $this->getLine($eDocument, 'Aubergine Violette');

		$this->assertEquals($eProduct['id'], $eLine['product']['id']);
		$this->assertFalse($eLine['free']);

	}

	/**
	 * Une ligne au poids ne s'associe qu'à un produit vendu au kg (R-16).
	 */
	public function testAssociateUnit(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument(settled: FALSE);
		$eProduct = $this->createProduct('Oignon du test '.uniqid(), 'bunch');

		$eLine = $this->getLine($eDocument, 'Oignon Vrac');

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate('product'), ['product' => $eProduct['id']], new \PropertyList('update'));

		$this->assertTrue($fw->has('Line::product.unit'), (string)$fw);

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate('product'), ['product' => ''], new \PropertyList('update'));

		$this->assertTrue($fw->has('Line::product.check'), 'aucun produit : '.$fw);

	}

	/**
	 * c2 : la TVA d'une ligne n'en dépasse jamais le montant (R-20).
	 */
	public function testUpdate(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		$eLine = $this->getLine($eDocument, 'Fenouil');

		$this->assertFalse($eLine['vatDeduced'], 'une TVA imprimée sur la ligne n\'est pas déduite');

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate(), [
			'label' => 'Fenouil',
			'number' => '50',
			'quantity' => '6.25',
			'unit' => $this->getUnitId('kg'),
			'amountIncludingVat' => '28.14',
			'vatAmount' => '30',
		], new \PropertyList('update'));

		$this->assertTrue($fw->has('Line::vatAmount.amount'), (string)$fw);

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate(), [
			'label' => 'Fenouil',
			'number' => '50',
			'quantity' => '6.25',
			'unit' => $this->getUnitId('kg'),
			'amountIncludingVat' => '28.14',
			'vatAmount' => '1.47',
		], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

	}

	/**
	 * Une ligne que la lecture a vue en trop se supprime tant que le ticket est à importer, plus après.
	 */
	public function testDelete(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		$count = LineLib::getByDocument($eDocument)->count();

		$eLine = $this->getLine($eDocument, 'Fenouil');

		$this->assertTrue($eLine->acceptDelete());

		LineLib::delete($eLine);

		$this->assertEquals($count - 1, LineLib::getByDocument($eDocument)->count());

		$eLine['document']['status'] = Document::IMPORTED;

		$this->assertFalse($eLine->acceptDelete(), 'la ligne d\'un ticket importé ne se supprime plus');

	}

	/**
	 * La TVA que la lecture a déduite de la ventilation suit les lignes (retour d'une structure du
	 * 11/10/2026) : un article lu deux fois emporte sa part à la suppression, et la TVA du ticket ne
	 * tombait plus juste. Chaque écriture d'une ligne rejoue la répartition sur les lignes déduites ;
	 * une TVA saisie reste celle de sa ligne, une TVA reprise telle quelle laisse la ligne déduite.
	 */
	public function testShareVat(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument([
			'base' => 'ttc',
			'total' => 25.55,
			'tva' => 1.33,
			'tva_par_taux' => [
				['taux' => 5.5, 'base' => 24.22, 'tva' => 1.33],
			],
		], [
			$this->getArticle('Carotte', 20.00, NULL),
			$this->getArticle('Coriandre', 5.55, NULL),
			$this->getArticle('Coriandre', 5.55, NULL),
		]);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals([0.86, 0.24, 0.23], $cLine->getColumn('vatAmount'), 'la TVA imprimée répartie sur les trois lignes lues');
		$this->assertEquals([TRUE, TRUE, TRUE], $cLine->getColumn('vatDeduced'));

		LineLib::delete($cLine->last());

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals([1.04, 0.29], $cLine->getColumn('vatAmount'), 'la part de la ligne supprimée revient aux autres');
		$this->assertEquals(0.0, DocumentLib::getControl($eDocument, $cLine, $eStructure)['vatGap'], 'la TVA du ticket tombe juste');

		// Le montant corrigé, la TVA reprise telle quelle : la ligne reste déduite, et le taux n'étant plus
		// atteint, chaque ligne reprend la TVA de son taux
		$eLine = $this->getLine($eDocument, 'Carotte');
		$eLine['amountIncludingVat'] = 19.00;

		LineLib::update($eLine, LineLib::getPropertiesUpdate());

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals([0.99, 0.29], $cLine->getColumn('vatAmount'), 'la TVA suit le montant corrigé');
		$this->assertEquals([TRUE, TRUE], $cLine->getColumn('vatDeduced'));

		// La TVA saisie devient celle de la ligne
		$eLine = $this->getLine($eDocument, 'Coriandre');
		$eLine['vatAmount'] = 0.50;

		LineLib::update($eLine, LineLib::getPropertiesUpdate());

		$this->assertFalse($this->getLine($eDocument, 'Coriandre')['vatDeduced'], 'une TVA saisie n\'est plus déduite');
		$this->assertEquals(5.55, $this->getLine($eDocument, 'Coriandre')['amountIncludingVat'], 'un document TTC garde le TTC imprimé');

		// L'article ajouté atteint de nouveau le montant du taux : la TVA qui reste, une fois retirées les
		// TVA saisies, revient à la seule ligne déduite. Sans `build()`, qui n'aurait vérifié que la forme des
		// champs : c'est la répartition qui suit l'écriture qu'on éprouve ici, `testCreate()` éprouve le reste
		$eLineAdded = new Line([
			'document' => $eDocument,
			'label' => 'Persil',
			'quantity' => 1.0,
			'amountIncludingVat' => 1.00,
			'vatAmount' => 0.05,
		]);

		LineLib::create($eLineAdded);

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals([0.78, 0.50, 0.05], $cLine->getColumn('vatAmount'));
		$this->assertEquals([TRUE, FALSE, FALSE], $cLine->getColumn('vatDeduced'), 'un article ajouté naît non déduit');
		$this->assertEquals(0.0, DocumentLib::getControl($eDocument, $cLine, $eStructure)['vatGap'], 'la TVA du ticket tombe juste');

	}

	/**
	 * Un rapport de caisse qui n'imprime sa TVA qu'au total : la TVA de chaque ligne se calcule au taux
	 * de son produit, et la caisse, qui arrondit vente par vente, tombe quelques centimes plus haut. « Modifier la ligne » montre la TVA calculée et
	 * son taux ; reprise telle quelle, elle continue de suivre le produit et le montant, saisie, elle
	 * remplace le calcul, et le contrôle se refait avec elle.
	 */
	public function testUpdateVatProduct(): void {

		$this->setClock(self::NOW);

		// Le décor déclare la structure assujettie (`FixtureLib::DECOR`), ce que la dev peut ne plus être :
		// posé sur le mémo des réglages, sans écrire en base, et rendu en fin de méthode
		$hasVat = $this->eStructure->conf()['hasVat'];
		$this->eStructure->conf()['hasVat'] = TRUE;

		$this->createProduct('Carotte');
		$eProductCauliflower = $this->createProduct('Chou-fleur', vat: 4);

		$eDocument = $this->readDocument([
			'base' => 'ttc',
			'total' => 22.55,
			'tva' => 2.61,
		], [
			$this->getArticle('Carotte Conservation', 10.55, NULL),
			$this->getArticle('Chou Fleur', 12.00, NULL),
		]);

		$this->associate($eDocument, ['Chou Fleur' => $eProductCauliflower]);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		// La carotte au taux du produit suggéré, 5,5 %, le chou-fleur à celui du produit associé, 20 %
		$eLineCarrot = $this->getLine($eDocument, 'Carotte Conservation');
		$eLineControlled = LineLib::getControlled($eStructure, $eDocument, $eLineCarrot);

		$this->assertEquals(0.0, $eLineCarrot['vatAmount'], 'la TVA lue reste nulle en base');
		$this->assertEquals(0.55, $eLineControlled['vatAmount'], 'la TVA montrée est celle du contrôle');
		$this->assertEquals(5.5, $eLineControlled['rateProduct']);

		$control = DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $eStructure);

		$this->assertEquals(0.06, $control['vatGap'], '2,61 € imprimés, 0,55 € et 2,00 € calculés');
		$this->assertFalse($control['ready']);

		// Le formulaire reposte la TVA qu'il a montrée, avec un montant corrigé : rien ne se fige, la TVA
		// suit le montant au taux du produit
		$eLineCarrot['amountIncludingVat'] = 11.55;
		$eLineCarrot['vatAmount'] = 0.55;

		LineLib::update($eLineCarrot, LineLib::getPropertiesUpdate());

		$eLineCarrot = $this->getLine($eDocument, 'Carotte Conservation');

		$this->assertTrue($eLineCarrot['vatDeduced'], 'une TVA reprise telle quelle laisse la ligne déduite');
		$this->assertEquals(0.0, $eLineCarrot['vatAmount'], 'et ne s\'écrit pas');
		$this->assertEquals(0.60, LineLib::getControlled($eStructure, $eDocument, $eLineCarrot)['vatAmount'], 'la TVA suit le montant corrigé');

		$eLineCarrot['amountIncludingVat'] = 10.55;
		$eLineCarrot['vatAmount'] = 0.60;

		LineLib::update($eLineCarrot, LineLib::getPropertiesUpdate());

		$this->assertTrue($this->getLine($eDocument, 'Carotte Conservation')['vatDeduced']);

		// La TVA saisie remplace le calcul et ferme l'écart, et la ligne garde son taux
		$eLineCauliflower = $this->getLine($eDocument, 'Chou Fleur');
		$eLineCauliflower['vatAmount'] = 2.06;

		LineLib::update($eLineCauliflower, LineLib::getPropertiesUpdate());

		$eLineCauliflower = $this->getLine($eDocument, 'Chou Fleur');

		$this->assertFalse($eLineCauliflower['vatDeduced'], 'une TVA saisie n\'est plus déduite');
		$this->assertEquals(2.06, $eLineCauliflower['vatAmount']);
		$this->assertEquals(NULL, LineLib::getControlled($eStructure, $eDocument, $eLineCauliflower)['rateProduct'], 'la TVA saisie n\'est plus calculée');

		$cLine = LineLib::getByDocument($eDocument);
		$control = DocumentLib::getControl($eDocument, $cLine, $eStructure);

		$this->assertEquals(0.0, $control['vatGap'], 'le contrôle se refait avec la TVA saisie');
		$this->assertEquals(20.0, $control['rates'][$eLineCauliflower['position']], 'le taux apparent retombe sur celui du produit');
		$this->assertTrue($control['ready']);

		$this->eStructure->conf()['hasVat'] = $hasVat;

	}

	/**
	 * Sur une petite ligne, l'arrondi au centime éloigne la TVA de tout taux : 0,01 € sur 0,25 € TTC fait
	 * 4,2 %, à plus d'un point de chaque taux. La ligne prend le taux dont sa TVA est l'arrondi, et son
	 * produit départage 2,1 % et 5,5 %, qui donnent tous deux 0,01 €. Vidée, sa TVA revient au calcul.
	 */
	public function testUpdateVatSmallLine(): void {

		$this->setClock(self::NOW);

		// Même mémo des réglages que `testUpdateVatProduct()`, pour la même raison
		$hasVat = $this->eStructure->conf()['hasVat'];
		$this->eStructure->conf()['hasVat'] = TRUE;

		$eProductGarlic = $this->createProduct('Ail', vat: 2);

		$eDocument = $this->readDocument([
			'base' => 'ttc',
			'total' => 10.25,
			'tva' => 0.53,
		], [
			$this->getArticle('Carotte Conservation', 10.00, 5.5, 0.52),
			$this->getArticle('Motte oignon', 0.25, NULL, 0.01),
		]);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$eLine = $this->getLine($eDocument, 'Motte oignon');

		$this->assertFalse($eLine['vatDeduced'], 'une TVA imprimée sur la ligne n\'est pas déduite');
		$this->assertEquals(0.01, $eLine['vatAmount']);
		$this->assertEquals(NULL, DocumentLib::getVat($eStructure, $eLine), 'sans produit, 2,1 % et 5,5 % donnent tous deux 0,01 €');

		$this->associate($eDocument, ['Motte oignon' => $eProductGarlic]);

		$eLine = $this->getLine($eDocument, 'Motte oignon');

		$this->assertEquals(2, DocumentLib::getVat($eStructure, $eLine), 'le produit à 5,5 % départage');

		$control = DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), $eStructure);

		$this->assertEquals(5.5, $control['rates'][$eLine['position']]);
		$this->assertFalse(in_array($eLine['position'], $control['rateUnknown'], TRUE), 'la ligne n\'est plus à corriger');
		$this->assertEquals(0.0, $control['vatGap']);

		// Le champ vidé rend la ligne au calcul, au taux de son produit
		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate(), [
			'label' => 'Motte oignon',
			'quantity' => '1',
			'amountIncludingVat' => '0.25',
			'vatAmount' => '',
		], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);
		$this->assertEquals(NULL, $eLine['vatAmount']);

		LineLib::update($eLine, LineLib::getPropertiesUpdate());

		$eLine = $this->getLine($eDocument, 'Motte oignon');

		$this->assertTrue($eLine['vatDeduced'], 'une TVA vidée revient au calcul');
		$this->assertEquals(0.0, $eLine['vatAmount'], 'et la ligne garde la TVA nulle de la lecture');

		$eLineControlled = LineLib::getControlled($eStructure, $eDocument, $eLine);

		$this->assertEquals(0.01, $eLineControlled['vatAmount'], 'la TVA calculée au taux du produit');
		$this->assertEquals(5.5, $eLineControlled['rateProduct']);

		$this->eStructure->conf()['hasVat'] = $hasVat;

	}

	/**
	 * Sur un document hors taxes, le montant imprimé par ligne est le HT : la répartition le garde, et le
	 * TTC de la ligne suit la TVA répartie (R-45).
	 */
	public function testShareVatExcluding(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'numero' => 'F-2026-13',
			'base' => 'ht',
			'total' => 105.50,
			'tva' => NULL,
			'tva_par_taux' => [
				['taux' => 5.5, 'base' => 100.00, 'tva' => 5.50],
			],
		], [
			$this->getArticle('Carottes', 50.00, 5.5),
			$this->getArticle('Poireaux', 50.00, 5.5),
			$this->getArticle('Poireaux', 50.00, 5.5),
		], pdf: TRUE);

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals([1.83, 1.83, 1.84], $cLine->getColumn('vatAmount'));

		LineLib::delete($cLine->last());

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals([2.75, 2.75], $cLine->getColumn('vatAmount'), 'la part de la ligne supprimée revient aux autres');
		$this->assertEquals([52.75, 52.75], $cLine->getColumn('amountIncludingVat'), 'le HT imprimé reste, le TTC suit la TVA');

	}

	/**
	 * Sur un document hors taxes, la TVA vidée revient au calcul sans toucher au HT de la ligne, alors que
	 * le formulaire poste le TTC.
	 */
	public function testUpdateVatEmptyExcluding(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'numero' => 'F-2026-14',
			'base' => 'ht',
			'total' => 105.50,
			'tva' => NULL,
			'tva_par_taux' => [
				['taux' => 5.5, 'base' => 100.00, 'tva' => 5.50],
			],
		], [
			$this->getArticle('Carottes', 50.00, 5.5),
			$this->getArticle('Poireaux', 50.00, 5.5),
		], pdf: TRUE);

		// Une TVA saisie sur les carottes, que la répartition ne touche plus. Sans `build()`, qui n'aurait
		// vérifié que la forme de deux montants valides : c'est le décor, le champ vidé se construit plus bas
		$eLine = $this->getLine($eDocument, 'Carottes');
		$eLine['vatAmount'] = 3.00;
		$eLine['amountIncludingVat'] = 52.75;

		LineLib::update($eLine, LineLib::getPropertiesUpdate());

		$eLine = $this->getLine($eDocument, 'Carottes');

		$this->assertFalse($eLine['vatDeduced']);
		$this->assertEquals(50.0, round($eLine['amountIncludingVat'] - $eLine['vatAmount'], 2));

		// Vidée, avec le TTC que le formulaire montre
		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate(), [
			'label' => 'Carottes',
			'quantity' => '1',
			'amountIncludingVat' => '53.00',
			'vatAmount' => '',
		], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::update($eLine, LineLib::getPropertiesUpdate());

		$cLine = LineLib::getByDocument($eDocument);

		$this->assertEquals([TRUE, TRUE], $cLine->getColumn('vatDeduced'), 'la TVA vidée revient à la répartition');
		$this->assertEquals([2.75, 2.75], $cLine->getColumn('vatAmount'));
		$this->assertEquals([52.75, 52.75], $cLine->getColumn('amountIncludingVat'), 'le HT de la ligne reste 50,00 €');

	}

	/**
	 * Sur un document hors taxes, une TVA saisie garde le HT imprimé et fait monter le TTC, alors que le
	 * formulaire poste le TTC qu'il montrait avant la saisie.
	 */
	public function testUpdateVatExcluding(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'numero' => 'F-2026-15',
			'base' => 'ht',
			'total' => 105.50,
			'tva' => NULL,
			'tva_par_taux' => [
				['taux' => 5.5, 'base' => 100.00, 'tva' => 5.50],
			],
		], [
			$this->getArticle('Carottes', 50.00, 5.5),
			$this->getArticle('Poireaux', 50.00, 5.5),
		], pdf: TRUE);

		$eLine = $this->getLine($eDocument, 'Carottes');

		$this->assertEquals(52.75, $eLine['amountIncludingVat']);

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesUpdate(), [
			'label' => 'Carottes',
			'quantity' => '1',
			'amountIncludingVat' => '52.75',
			'vatAmount' => '3.00',
		], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::update($eLine, LineLib::getPropertiesUpdate());

		$eLine = $this->getLine($eDocument, 'Carottes');

		$this->assertFalse($eLine['vatDeduced']);
		$this->assertEquals(3.00, $eLine['vatAmount']);
		$this->assertEquals(53.00, $eLine['amountIncludingVat'], 'le TTC monte de la TVA saisie, le HT reste 50,00 €');

		// Saisie une seconde fois, la TVA d'une ligne qui n'est plus déduite garde aussi le HT
		$eLine->build(LineLib::getPropertiesUpdate(), [
			'label' => 'Carottes',
			'quantity' => '1',
			'amountIncludingVat' => '53.00',
			'vatAmount' => '3.50',
		], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::update($eLine, LineLib::getPropertiesUpdate());

		$eLine = $this->getLine($eDocument, 'Carottes');

		$this->assertEquals(53.50, $eLine['amountIncludingVat'], 'le HT reste 50,00 € à la seconde saisie');

		// Le TTC tapé avec la TVA est celui de l'utilisateur
		$eLine->build(LineLib::getPropertiesUpdate(), [
			'label' => 'Carottes',
			'quantity' => '1',
			'amountIncludingVat' => '60.00',
			'vatAmount' => '3.00',
		], new \PropertyList('update'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::update($eLine, LineLib::getPropertiesUpdate());

		$eLine = $this->getLine($eDocument, 'Carottes');

		$this->assertEquals([60.00, 3.00], [$eLine['amountIncludingVat'], $eLine['vatAmount']], 'le TTC tapé reste');

		$eLine = $this->getLine($eDocument, 'Poireaux');

		$this->assertEquals(50.00, round($eLine['amountIncludingVat'] - $eLine['vatAmount'], 2), 'le HT de la ligne déduite reste 50,00 €');

	}

	/**
	 * Sur un document hors taxes lu sans TVA, le total est la somme des montants lus : une TVA saisie,
	 * une fois puis une seconde, puis vidée, laisse le montant de la ligne au total, et le contrôle du
	 * montant, qui refuserait l'import (`Document::controlAmount`), ne trouve aucun écart.
	 */
	public function testUpdateVatExcludingWithoutVat(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->readDocument([
			'type' => 'facture',
			'numero' => 'F-2026-16',
			'base' => 'ht',
			'total' => 10.00,
			'tva' => NULL,
			'tva_par_taux' => [],
		], [
			$this->getArticle('Carottes', 10.00, NULL),
		], pdf: TRUE);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		// Vidée, la TVA revient au calcul et la ligne en porte 0,00 €
		foreach(['0.55', '0.60', ''] as $vat) {

			$step = ($vat === '') ? 'vidée' : 'saisie à '.$vat;

			$eLine = $this->getLine($eDocument, 'Carottes');

			$fw = new \FailWatch();

			$eLine->build(LineLib::getPropertiesUpdate(), [
				'label' => 'Carottes',
				'quantity' => '1',
				'amountIncludingVat' => '10.00',
				'vatAmount' => $vat,
			], new \PropertyList('update'));

			$this->assertTrue($fw->ok(), (string)$fw);

			LineLib::update($eLine, LineLib::getPropertiesUpdate());

			$cLine = LineLib::getByDocument($eDocument);

			$this->assertEquals([10.00, (float)$vat], [$cLine->first()['amountIncludingVat'], $cLine->first()['vatAmount']], 'le montant lu reste, TVA '.$step);
			$this->assertEquals(0.0, DocumentLib::getControl($this->getDocument($eDocument), $cLine, $eStructure)['amountGap'], 'le total tombe juste, TVA '.$step);

		}

	}

	/**
	 * « Ajouter un article » (R-08) range la ligne après celles du ticket, à associer comme elles.
	 */
	public function testCreate(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		$positionMax = max(LineLib::getByDocument($eDocument)->getColumn('position'));

		$eLine = new Line(['document' => $eDocument]);

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesCreate(), [
			'label' => 'Navet Botte',
			'number' => '66',
			'quantity' => '4',
			'unit' => $this->getUnitId('one'),
			'amountIncludingVat' => '8.00',
			'vatAmount' => '0.42',
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::create($eLine);

		$eLine = $this->getLine($eDocument, 'Navet Botte');

		$this->assertEquals($positionMax + 1, $eLine['position']);
		$this->assertTrue($eLine['product']->empty());
		$this->assertFalse($eLine['free']);

		// Une ligne ajoutée vide se refuse champ par champ, chacun avec son message
		$eLine = new Line(['document' => $eDocument]);

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesCreate(), [
			'label' => '',
			'number' => '',
			'quantity' => '',
			'unit' => $this->getUnitId('kg'),
			'amountIncludingVat' => '',
			'vatAmount' => '',
		], new \PropertyList('create'));

		$this->assertTrue($fw->has('Line::label.check'));
		$this->assertTrue($fw->has('Line::quantity.required'), 'quantité vide');
		$this->assertTrue($fw->has('Line::amountIncludingVat.required'));
		$this->assertTrue($fw->has('Line::vatAmount.required'));

		// Un montant refusé n'est pas construit : la TVA ne s'y compare pas, et seul le montant est refusé
		$eLine = new Line(['document' => $eDocument]);

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesCreate(), [
			'label' => 'Navet Botte',
			'number' => '66',
			'quantity' => '4',
			'unit' => $this->getUnitId('one'),
			'amountIncludingVat' => '',
			'vatAmount' => '0.42',
		], new \PropertyList('create'));

		$this->assertTrue($fw->has('Line::amountIncludingVat.required'), 'montant vide : '.$fw);
		$this->assertFalse($fw->has('Line::vatAmount.amount'), 'TVA comparée à un montant refusé');

	}

	/**
	 * « Ajouter un article de … » sous un manque : l'article reprend l'écart au total et à la TVA, et naît
	 * sans produit, comme un « Divers » de la lecture.
	 */
	public function testCreateRemainder(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		$eLineMissing = $this->getLine($eDocument, 'Fenouil');
		LineLib::delete($eLineMissing);

		$eLine = new Line(['document' => DocumentLib::getById($eDocument['id'])]);

		LineLib::fillRemainder($eLine);

		$this->assertEquals(1.0, $eLine['quantity']);
		$this->assertEquals($eLineMissing['amountIncludingVat'], $eLine['amountIncludingVat'], 'l\'écart au total');
		$this->assertEquals($eLineMissing['vatAmount'], $eLine['vatAmount'], 'l\'écart à la TVA');

		$fw = new \FailWatch();

		$eLine->build(LineLib::getPropertiesCreate(), [
			'label' => 'Divers',
			'quantity' => '1',
			'amountIncludingVat' => (string)$eLine['amountIncludingVat'],
			'vatAmount' => (string)$eLine['vatAmount'],
			'free' => '1',
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), (string)$fw);

		LineLib::create($eLine);

		$this->assertTrue($this->getLine($eDocument, 'Divers')['free'], 'sans produit');
		$this->assertEquals(0.0, DocumentLib::getControl($eDocument, LineLib::getByDocument($eDocument), \structure\StructureLib::getById($this->eStructure['id']))['amountGap'], 'le document tombe juste');

	}

	/**
	 * L'unité d'une ligne est une unité de la structure, ou aucune (R-55b) ; celle d'une autre structure
	 * se refuse comme une unité inconnue.
	 */
	public function testUnit(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument();

		$input = [
			'label' => 'Bouquet',
			'number' => '',
			'quantity' => '2',
			'amountIncludingVat' => '10.00',
			'vatAmount' => '0.52',
		];

		$eLine = new Line(['document' => $eDocument]);
		$fw = new \FailWatch();
		$eLine->build(LineLib::getPropertiesCreate(), $input + ['unit' => ''], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'sans unité : '.$fw);
		$this->assertTrue($eLine['unit']->empty());

		$eLine = new Line(['document' => $eDocument]);
		$fw = new \FailWatch();
		$eLine->build(LineLib::getPropertiesCreate(), $input + ['unit' => $this->getUnitId('bunch')], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'une unité de la structure : '.$fw);
		$this->assertEquals('bunch', $eLine['unit']['fqn'], 'l\'unité est relue avec son fqn');

		$eUnitOther = \product\Unit::model()
			->select('id')
			->whereStructure('!=', $this->eStructure)
			->whereFqn('kg')
			->get();

		if($this->assertDecorPresent($eUnitOther->notEmpty(), 'une unité kg d\'une autre structure') === FALSE) {
			return;
		}

		$eLine = new Line(['document' => $eDocument]);
		$fw = new \FailWatch();
		$eLine->build(LineLib::getPropertiesCreate(), $input + ['unit' => $eUnitOther['id']], new \PropertyList('create'));

		$this->assertTrue($fw->has('Line::unit.check'), 'l\'unité d\'une autre structure : '.$fw);

	}

	/**
	 * L'unité imprimée se reconnaît par ses écritures connues puis par les noms des unités de la
	 * structure ; une unité que rien ne reconnaît laisse la ligne sans unité (R-55b).
	 */
	public function testUnitRead(): void {

		$cUnit = \product\UnitLib::getByStructure($this->eStructure);

		$this->assertEquals('kg', ReadLib::getUnit('Kg.', $cUnit)['fqn']);
		$this->assertEquals('one', ReadLib::getUnit('pcs', $cUnit)['fqn']);
		$this->assertEquals('bunch', ReadLib::getUnit('Bottes', $cUnit)['fqn'], 'par le pluriel de la structure');
		$this->assertEquals('liter', ReadLib::getUnit('L', $cUnit)['fqn']);
		$this->assertTrue(ReadLib::getUnit('zz', $cUnit)->empty(), 'une unité inconnue');
		$this->assertTrue(ReadLib::getUnit(NULL, $cUnit)->empty(), 'aucune unité imprimée');

		$cLine = ReadLib::getLines([
			['numero' => '', 'libelle' => 'Confiture', 'quantite' => 3, 'unite' => 'zz', 'pieces' => NULL, 'passages' => NULL, 'montant' => 12, 'montant_ht' => NULL, 'tva' => 0.63, 'taux' => NULL, 'conditionnement' => NULL, 'contenu' => NULL, 'photo' => 1],
		], $cUnit);

		$this->assertTrue($cLine->first()['unit']->empty());
		$this->assertEquals('zz', $cLine->first()['unitPrinted'], 'le texte imprimé reste sur la ligne');

	}

	/**
	 * La compatibilité d'une ligne et d'un produit par leurs unités (R-16, R-55b).
	 */
	public function testCompatible(): void {

		$eProductBunch = new \product\Product(['unit' => \product\UnitLib::getOneByStructure($this->eStructure, 'bunch')]);
		$eProductKg = new \product\Product(['unit' => \product\UnitLib::getOneByStructure($this->eStructure, 'kg')]);
		$eProductNone = new \product\Product(['unit' => new \product\Unit()]);
		$eProductPack = new \product\Product(['unit' => \product\UnitLib::getOneByStructure($this->eStructure, 'gram-250')]);

		$eUnitNone = new \product\Unit();
		$eUnitPiece = \product\UnitLib::getOneByStructure($this->eStructure, 'one');
		$eUnitKg = \product\UnitLib::getOneByStructure($this->eStructure, 'kg');
		$eUnitGram = \product\UnitLib::getOneByStructure($this->eStructure, 'gram');

		$this->assertTrue(MappingLib::isCompatible($eUnitNone, $eProductKg), 'une ligne sans unité va avec tout produit');
		$this->assertTrue(MappingLib::isCompatible($eUnitNone, $eProductBunch));
		$this->assertTrue(MappingLib::isCompatible($eUnitPiece, $eProductBunch), 'une pièce va avec une botte');
		$this->assertTrue(MappingLib::isCompatible($eUnitPiece, $eProductNone), 'une pièce va avec un produit sans unité');
		$this->assertTrue(MappingLib::isCompatible($eUnitPiece, $eProductPack), '« 10 pcs » de tomates cerises va avec la barquette de 250 g');
		$this->assertFalse(MappingLib::isCompatible($eUnitPiece, $eProductKg));
		$this->assertFalse(MappingLib::isCompatible($eUnitKg, $eProductPack), 'un poids ne se convertit pas en barquettes');
		$this->assertTrue(MappingLib::isCompatible($eUnitKg, $eProductKg));
		$this->assertFalse(MappingLib::isCompatible($eUnitKg, $eProductBunch));
		$this->assertFalse(MappingLib::isCompatible($eUnitKg, $eProductNone));
		$this->assertFalse(MappingLib::isCompatible($eUnitGram, $eProductKg), 'le gramme ne se convertit pas en kilo');

	}

	/**
	 * Un mot long se retrouve à une lettre près, un mot court jamais, et à nombre de mots égal le nom lu
	 * tel quel l'emporte sur celui qui ne l'est qu'à une lettre près.
	 */
	public function testClosest(): void {

		$eUnitKg = \product\UnitLib::getOneByStructure($this->eStructure, 'kg');

		$product = fn(int $id, string $name) => new \product\Product(['id' => $id, 'name' => $name, 'variety' => NULL, 'frozen' => FALSE, 'variants' => 0, 'unit' => $eUnitKg]);
		$closest = fn(string $label, \Collection $cProduct) => MappingLib::getClosest(new Line(['document' => new Document(['type' => Document::BALANCE]), 'label' => $label, 'unit' => $eUnitKg]), $cProduct)['id'] ?? NULL;

		$eProductCoriander = $product(1, 'Coriandre');
		$eProductRave = $product(2, 'Chou rave');
		$eProductCarrot = $product(3, 'Carotte');
		$eProductCarrotConservation = $product(4, 'Carotte conservation');

		$cProduct = new \Collection([1 => $eProductCoriander, 2 => $eProductRave]);

		$this->assertEquals(1, $closest('Corandre', $cProduct), 'une lettre manquante');
		$this->assertEquals(1, $closest('Cornandre', $cProduct), 'une lettre lue pour une autre');
		$this->assertEquals(NULL, $closest('Cornadre', $cProduct), 'deux lettres de trop');
		$this->assertEquals(NULL, $closest('Chou rame', $cProduct), 'un mot court se lit tel quel');
		$this->assertEquals(NULL, $closest('Poirée', new \Collection([5 => $product(5, 'Poire')])), 'un mot qui en prolonge un autre est un autre mot');
		$this->assertEquals(NULL, $closest('Laitue pommée', new \Collection([5 => $product(5, 'Pomme')])), 'un mot qui en prolonge un autre est un autre mot');

		$this->assertEquals(3, $closest('Carotte Botte', new \Collection([3 => $eProductCarrot, 4 => $eProductCarrotConservation])));
		$this->assertEquals(4, $closest('Carotte Conservaton', new \Collection([3 => $eProductCarrot, 4 => $eProductCarrotConservation])), 'plus de mots retrouvés, même à une lettre près');
		$this->assertEquals(4, $closest('Carote Conservation', new \Collection([4 => $eProductCarrotConservation, 5 => $product(5, 'Carotte conservatio')])), 'à nombre de mots égal, le nom lu tel quel');

	}

	/**
	 * Une correspondance retenue vers un produit qui ne se vend plus dans l'unité de la ligne laisse la
	 * ligne à associer, et l'écran nomme ce produit (R-16).
	 */
	public function testIncompatible(): void {

		$this->setClock(self::NOW);

		$eProduct = $this->createProduct('Oignon botte '.uniqid(), 'bunch');

		$eDocumentFirst = $this->createDocument();

		// La correspondance d'un import précédent, écrite comme l'import l'écrit
		MappingLib::saveByLines($this->associate($eDocumentFirst, ['Oignon Vrac' => $eProduct]));

		$eDocument = $this->createDocument(settled: FALSE);

		$eLine = $this->getLine($eDocument, 'Oignon Vrac');

		$this->assertTrue($eLine['product']->empty(), 'la correspondance incompatible n\'est pas appliquée');
		$this->assertEquals($eProduct['id'], $eLine['eProductIncompatible']['id']);

	}

	/**
	 * Une ligne imprimée sans libellé se retient sur son numéro. Sans numéro non plus, elle ne désigne aucun
	 * article : la retenir donnerait son produit à tout article anonyme des tickets suivants.
	 */
	public function testWithoutLabel(): void {

		$this->setClock(self::NOW);

		$eProduct = $this->createProduct('Mesclun du test '.uniqid());

		$articles = [
			['0', '', 16.175, 'kg', 32.76, 1.71, [1]],
			['', '', 0.615, 'kg', 4.98, 0.26, [1]],
		];

		$labelEmpty = new LineUi()->getLabelEmpty();

		$eDocumentFirst = $this->createDocument($articles, settled: FALSE);

		// Le « Divers » qui complète jusqu'au total du décor n'est pas lu sur le ticket
		$cLine = LineLib::getByDocument($eDocumentFirst)->find(fn(Line $eLine) => $eLine['free'] === FALSE);

		$this->assertEquals([$labelEmpty, $labelEmpty], $cLine->getColumn('label'));

		foreach($cLine as $eLine) {
			$eLine['product'] = $eProduct;
			LineLib::update($eLine, ['product']);
		}

		MappingLib::saveByLines($cLine);

		$eDocument = $this->createDocument($articles, settled: FALSE);

		$cLine = LineLib::getByDocument($eDocument);
		$eLineNumbered = $cLine->find(fn(Line $eLine) => $eLine['number'] === '0')->first();
		$eLineAnonymous = $cLine->find(fn(Line $eLine) => $eLine['number'] === NULL)->first();

		$this->assertEquals($eProduct['id'], $eLineNumbered['product']['id'], 'l\'article 0 retrouve son produit');
		$this->assertTrue($eLineAnonymous['product']->empty(), 'l\'article sans numéro ni libellé reste à associer');

	}

	/**
	 * Le produit créé depuis une ligne (c1, R-17) part pré-rempli : le nom de la ligne, son unité, qui
	 * est une unité de la structure, et le prix au kg du ticket.
	 */
	public function testPrepareProduct(): void {

		$this->setClock(self::NOW);

		$eDocument = $this->createDocument(settled: FALSE);
		$eLine = $this->getLine($eDocument, 'Aubergine Violette');

		$eProduct = new \product\Product([
			'structure' => $this->eStructure,
			'vat' => $this->eStructure->conf(\selling\Configuration::class)['defaultVat'],
		]);

		LineLib::prepareProduct($eLine, $eProduct);

		$this->assertEquals('Aubergine Violette', $eProduct['name']);
		$this->assertEquals(\product\UnitLib::getOneByStructure($this->eStructure, 'kg')['id'], $eProduct['unit']['id']);
		$this->assertEquals(round($eLine['amountIncludingVat'] / $eLine['quantity'], 2), $eProduct['privatePrice']);

	}

	private function getLine(Document $eDocument, string $label): Line {

		$eLine = LineLib::getByDocument($eDocument)->find(fn(Line $eLine) => $eLine['label'] === $label)->first();
		$eLine['document'] = $this->getDocument($eDocument);

		return $eLine;

	}

	private function getUnitId(string $fqn): int {

		return \product\UnitLib::getOneByStructure($this->eStructure, $fqn)['id'];

	}

}
?>
