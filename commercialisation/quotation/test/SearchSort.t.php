<?php
namespace quotation;

/**
 * La recherche et les tris des relevés de prix : normalisation des libellés
 * (`QuotationLib`), filtre du champ de recherche et ordre des colonnes
 * (`ResultLib`), rangement du référentiel (`SuggestionLib`).
 *
 * Test purement unitaire : aucune base, les cotations sont construites à la main.
 *
 * Lancement : dev/test package=quotation file=SearchSort
 */
class SearchSortTest extends \Test {

	private function quotation(string $name, ?float $price = NULL, ?int $structures = NULL, ?float $own = NULL, ?string $plant = NULL): Quotation {

		return new Quotation([
			'name' => $name,
			'plant' => ($plant === NULL) ? new \plant\Plant() : new \plant\Plant(['id' => crc32($plant), 'name' => $plant]),
			'ownPrivate' => $own,
			'resultPrivate' => ($price === NULL) ? NULL : ['price' => $price, 'median' => $price, 'n' => $structures ?? 10],
		]);

	}

	private function names(\Collection $cQuotation): array {
		return array_values($cQuotation->getColumn('name'));
	}

	/**
	 * La normalisation retire accents, casse et ponctuation, et écarte les lettres
	 * isolées : c'est elle qui fait qu'on retrouve « Céleri-rave » en tapant
	 * « celeri rave ».
	 */
	public function testNormalizeStripsAccentsAndPunctuation(): void {

		$this->assertEquals('celeri rave', QuotationLib::normalize('Céleri-rave'));
		$this->assertEquals('pomme de terre', QuotationLib::normalize('Pomme de terre'));
		$this->assertEquals('ail sec', QuotationLib::normalize('AIL  SEC'));

	}

	/**
	 * Les lettres isolées disparaissent, et les mots ne sont pas répétés : « L'ail
	 * de l'ail » ne pèse pas plus lourd qu'« ail ».
	 */
	public function testWordsDropSingleLettersAndDuplicates(): void {

		$this->assertEquals(['ail'], QuotationLib::getWords('L\'ail'));
		$this->assertEquals(['ail', 'sec'], QuotationLib::getWords('Ail sec, ail sec !'));
		$this->assertEquals([], QuotationLib::getWords('à'), 'une lettre seule ne fait pas un mot');

	}

	/**
	 * ⚠️ La normalisation passe par ICU et non par une table écrite à la main : une
	 * table couvrant le seul français coupait « Jalapeño » en « jalape » et
	 * transformait « rāve » en « ve » — un autre mot, qui pouvait aller se rattacher
	 * à une autre cotation.
	 */
	public function testNormalizeHandlesNonFrenchAlphabets(): void {

		$this->assertEquals('jalapeno', QuotationLib::normalize('Jalapeño'));
		$this->assertEquals('rave', QuotationLib::normalize('rāve'));

	}

	private function collection(): \Collection {

		$cQuotation = new \Collection();

		$cQuotation[] = $this->quotation('Céleri-rave', 4.20, 40, 5.00, 'Céleri');
		$cQuotation[] = $this->quotation('Ail sec', 14.47, 151, NULL, 'Ail');
		$cQuotation[] = $this->quotation('Tomate cerise', 8.00, 90, 7.00, 'Tomate');
		$cQuotation[] = $this->quotation('Poireau', NULL, NULL, NULL, 'Poireau');

		ResultLib::addDeviations($cQuotation, ['type' => Reference::PRIVATE]);

		return $cQuotation;

	}

	/**
	 * La recherche porte sur le nom **et** sur l'espèce : on tape « céleri » pour
	 * trouver « Céleri-rave », mais aussi pour trouver une déclinaison dont le nom
	 * ne reprendrait pas l'espèce.
	 */
	public function testSearchMatchesNameAndPlant(): void {

		$cQuotation = $this->collection();

		$this->assertEquals(['Céleri-rave'], $this->names(ResultLib::searchQuotations($cQuotation, 'celeri', FALSE, Reference::PRIVATE)), 'sans accent');
		$this->assertEquals(['Céleri-rave'], $this->names(ResultLib::searchQuotations($cQuotation, 'CÉLERI RAVE', FALSE, Reference::PRIVATE)), 'casse et accent');
		$this->assertEquals(['Ail sec'], $this->names(ResultLib::searchQuotations($cQuotation, 'ail', FALSE, Reference::PRIVATE)));

	}

	/**
	 * Une recherche vide ne filtre rien, et la collection d'origine est rendue telle
	 * quelle. `find()` et non `filter()` : la collection d'appel ne doit pas être
	 * vidée au passage, elle sert encore aux compteurs de la page.
	 */
	public function testEmptySearchKeepsEverythingAndDoesNotMutate(): void {

		$cQuotation = $this->collection();
		$cFound = ResultLib::searchQuotations($cQuotation, 'ail', FALSE, Reference::PRIVATE);

		$this->assertEquals(1, $cFound->count());
		$this->assertEquals(4, $cQuotation->count(), 'la collection d\'origine est intacte');

		$this->assertEquals(4, ResultLib::searchQuotations($cQuotation, '', FALSE, Reference::PRIVATE)->count());

	}

	/**
	 * « Mes cotations » ne garde que celles où la structure a déclaré un prix, et se
	 * combine avec la recherche.
	 */
	public function testMineKeepsOnlyDeclaredQuotations(): void {

		$cQuotation = $this->collection();

		$this->assertEquals(
			['Céleri-rave', 'Tomate cerise'],
			$this->names(ResultLib::searchQuotations($cQuotation, '', TRUE, Reference::PRIVATE)),
			'les deux cotations déclarées'
		);

		$this->assertEquals(
			[],
			$this->names(ResultLib::searchQuotations($cQuotation, 'ail', TRUE, Reference::PRIVATE)),
			'l\'ail n\'est pas déclaré : la combinaison ne rend rien'
		);

	}

	/**
	 * Le filtre « mes cotations » lit le canal demandé : une structure qui déclare
	 * en vente directe et pas en magasin ne doit pas retrouver ses cotations sous le
	 * circuit professionnel.
	 */
	public function testMineReadsTheRequestedChannel(): void {

		$cQuotation = $this->collection();

		$this->assertEquals(
			[],
			$this->names(ResultLib::searchQuotations($cQuotation, '', TRUE, Reference::PRO)),
			'aucun prix déclaré en vente en magasin'
		);

	}

	private function search(string $sort): \Search {
		return new \Search()->sort($sort);
	}

	/**
	 * Le prix ne se trie plus : l'écran affiche deux colonnes de prix — celle du pays
	 * et celle de la région — et les classer l'une ou l'autre casserait le rangement
	 * par espèce qui fait tout l'intérêt de l'ordre du référentiel.
	 *
	 * Le paramètre reste tapable dans l'URL : ce qu'on vérifie ici, c'est qu'il ne
	 * réordonne rien plutôt qu'il ne provoque une erreur.
	 */
	public function testPriceIsNoLongerSortable(): void {

		$reference = $this->names($this->collection());

		$this->assertEquals($reference, $this->names(ResultLib::sortQuotations($this->collection(), $this->search('price+'), Reference::PRIVATE)), 'ordre du référentiel');
		$this->assertEquals($reference, $this->names(ResultLib::sortQuotations($this->collection(), $this->search('price-'), Reference::PRIVATE)), 'dans les deux sens');

	}

	/**
	 * Les cotations non publiées restent en fin de liste quel que soit le sens du
	 * tri : elles n'ont rien à trier, et les faire remonter peuplerait le haut du
	 * tableau de vides.
	 */
	public function testUnpublishedQuotationsStayLastWhicheverDirection(): void {

		$ascending = $this->names(ResultLib::sortQuotations($this->collection(), $this->search('structures+'), Reference::PRIVATE));
		$descending = $this->names(ResultLib::sortQuotations($this->collection(), $this->search('structures-'), Reference::PRIVATE));

		$this->assertEquals('Poireau', end($ascending), 'la non publiée ferme la liste');
		$this->assertEquals('Poireau', end($descending), 'dans les deux sens');

	}

	/**
	 * Le tri par écart passe par la même règle que la colonne : une cotation sans
	 * prix déclaré n'a pas d'écart, elle rejoint donc les non publiées en fin de
	 * liste plutôt que de se ranger à zéro.
	 */
	public function testSortingByDeviationSendsUndeclaredToTheEnd(): void {

		$sorted = $this->names(ResultLib::sortQuotations($this->collection(), $this->search('deviation-'), Reference::PRIVATE));

		// Céleri-rave : 5,00 pour 4,20 → +19 %. Tomate : 7,00 pour 8,00 → −12,5 %.
		$this->assertEquals('Céleri-rave', $sorted[0], 'le plus au-dessus de la médiane d\'abord');
		$this->assertEquals('Tomate cerise', $sorted[1]);

		$this->assertEquals(2, count(array_slice($sorted, 2)), 'les deux sans écart ferment la liste');

	}

	/**
	 * Un tri demandé sur une colonne que la page ne rend pas est refusé : une URL
	 * forgée trierait sinon sur un critère invisible, et l'ordre paraîtrait
	 * aléatoire.
	 */
	public function testUnknownSortFallsBackToTheReferenceOrder(): void {

		$sorted = $this->names(ResultLib::sortQuotations($this->collection(), $this->search('confidence-'), Reference::PRIVATE));

		$this->assertEquals(['Céleri-rave', 'Ail sec', 'Tomate cerise', 'Poireau'], $sorted, 'l\'ordre d\'entrée est conservé');

	}

	/**
	 * Le rangement du référentiel ignore les accents : sans ça « Échalote » se range
	 * après « Tomate », l'accent pesant plus lourd qu'une lettre dans l'ordre des
	 * octets.
	 */
	public function testNameComparisonIgnoresAccentsAndCase(): void {

		$this->assertTrue(SuggestionLib::compareNames('Échalote', 'Tomate') < 0, 'Échalote avant Tomate');
		$this->assertTrue(SuggestionLib::compareNames('Ail', 'ail') === 0, 'la casse ne départage pas');
		$this->assertTrue(SuggestionLib::compareNames('Céleri', 'Chou') < 0, 'Céleri avant Chou');

		$this->assertEquals('oeuf', SuggestionLib::getSortKey('Œuf'), 'la ligature est développée');
		$this->assertEquals('mache', SuggestionLib::getSortKey('Mâche'));

	}

}
?>
