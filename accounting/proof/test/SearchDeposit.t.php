<?php
namespace proof;

/**
 * Le mois de dépôt, critère de la recherche des justificatifs (décidé le 2026-12-12) : la recherche
 * propose les mois où la structure a déposé quelque chose, et le mois choisi ne laisse dans chaque onglet
 * que les justificatifs déposés ce mois-là, avec le texte et la nature. Les dépôts du décor sont datés
 * après tous ceux de la dev et portent un mot qu'aucun autre justificatif ne porte.
 *
 * Lancement : dev/test package=proof file=SearchDeposit
 */
class SearchDepositTest extends ProofFixtureTest {

	const WORD = 'Bourriquette';

	public function testTheProposedMonthsAreThoseWithADeposit(): void {

		$this->readAs(['createdAt' => '2031-01-12 10:00:00']);
		$this->readAs(['createdAt' => '2031-03-02 10:00:00']);
		$this->readAs(['createdAt' => '2031-03-28 10:00:00']);
		$this->readAs(['createdAt' => '2031-05-07 10:00:00', 'status' => Proof::DELETED]);

		$this->assertEquals(['2031-05', '2031-03', '2031-01'], array_slice(ProofLib::getDepositMonths(), 0, 3), 'un mois par dépôt, corbeille comprise, les plus récents d\'abord, aucun mois sans dépôt');

	}

	public function testTheMonthKeepsOnlyItsDeposits(): void {

		$eProofMarch = $this->readAs(['createdAt' => '2031-03-02 10:00:00', 'nature' => Proof::INVOICE]);
		$eProofMarchReceipt = $this->readAs(['createdAt' => '2031-03-28 10:00:00', 'nature' => Proof::RECEIPT]);
		$eProofApril = $this->readAs(['createdAt' => '2031-04-01 00:00:00', 'nature' => Proof::INVOICE]);
		$eProofTrash = $this->readAs(['createdAt' => '2031-03-15 10:00:00', 'status' => Proof::DELETED]);

		$this->assertEquals([$eProofMarchReceipt['id'], $eProofMarch['id']], $this->getIds('todo', self::WORD, NULL, '2031-03'), 'les dépôts de mars, sans celui du 1er avril ni celui de la corbeille');
		$this->assertEquals([$eProofMarch['id']], $this->getIds('todo', self::WORD, Proof::INVOICE, '2031-03'), 'avec la nature, la seule facture de mars');
		$this->assertEquals([$eProofApril['id']], $this->getIds('todo', self::WORD, NULL, '2031-04'), 'avril ne garde que le sien');
		$this->assertEquals([$eProofTrash['id']], $this->getIds('trash', self::WORD, NULL, '2031-03'), 'dans la corbeille, le dépôt de mars qui y est');
		$this->assertEquals([], $this->getIds('todo', self::WORD, NULL, '2031-02'), 'un mois sans dépôt ne laisse rien');

		$cProof = ProofLib::getByTab('todo', 0, ProofLib::getSearch('', NULL, NULL, 'todo', '2031-03'));
		$this->assertEquals([], $cProof->find(fn(Proof $eProof) => str_starts_with($eProof['createdAt'], '2031-03') === FALSE)->getIds(), 'sans texte, le mois seul filtre la liste');
		$this->assertTrue($cProof->offsetExists($eProofMarch['id']), 'et la garde');

		$this->assertEquals(2, ProofLib::countByTab(ProofLib::getSearch(self::WORD, NULL, NULL, 'todo', '2031-03'))['todo'], 'le compteur de l\'onglet suit le mois');

	}

	/** La date du justificatif, celle que porte la pièce, filtre comme le dépôt, indépendamment de lui (demande du 2026-12-13). */
	public function testTheDocumentMonthKeepsOnlyItsDates(): void {

		$eProofMarch = $this->readAs(['createdAt' => '2031-05-02 10:00:00', 'date' => '2031-03-14']);
		$eProofApril = $this->readAs(['createdAt' => '2031-05-03 10:00:00', 'date' => '2031-04-01']);
		$this->readAs(['createdAt' => '2031-05-04 10:00:00', 'date' => NULL]);

		$this->assertEquals(['2031-04', '2031-03'], array_slice(ProofLib::getDocumentMonths(), 0, 2), 'les mois des dates lues, les plus récents d\'abord, sans les justificatifs sans date');

		$ids = fn(?string $deposit, ?string $document) => array_values(ProofLib::getByTab('todo', 0, ProofLib::getSearch(self::WORD, NULL, 'createdAt-', 'todo', $deposit, $document))->getIds());

		$this->assertEquals([$eProofMarch['id']], $ids(NULL, '2031-03'), 'mars ne garde que la pièce datée de mars, déposée en mai');
		$this->assertEquals([$eProofApril['id']], $ids('2031-05', '2031-04'), 'avec le mois de dépôt, les deux se cumulent');
		$this->assertEquals([], $ids('2031-03', '2031-03'), 'datée de mars mais déposée en mai, elle sort d\'un dépôt de mars');
		$this->assertEquals(NULL, ProofLib::getSearch('', NULL, NULL, 'todo', NULL, '2031-13')->get('document'), 'un mois qui n\'existe pas ne filtre pas');

		parse_str((string)parse_url(new ProofOmniboxUi()->getSearchUrl('todo', ProofLib::getSearch('', NULL, NULL, 'todo', NULL, '2031-03')), PHP_URL_QUERY), $query);
		$this->assertEquals(['tab' => 'todo', 'document' => '2031-03'], $query, 'le mois du document se garde dans l\'adresse');

		$suggestions = new ProofOmniboxUi()->getSuggestions('todo', ProofLib::getSearch(''), '', new \Collection(), new \Collection(), FALSE, [], ['2031-04', '2031-03']);
		$this->assertEquals(['document:2031-04', 'document:2031-03'], array_values(array_filter(array_column($suggestions, 'value'), fn(string $value) => str_starts_with($value, 'document:'))), 'sans frappe, la rangée des mois des documents');

	}

	public function testAMonthThatDoesNotExistDoesNotFilter(): void {

		foreach(['2031-13', '2031-3', 'mars', '', '2031-03; DROP'] as $deposit) {
			$this->assertEquals(NULL, ProofLib::getSearch('', NULL, NULL, 'todo', $deposit)->get('deposit'), 'l\'adresse porte « '.$deposit.' »');
		}

		$this->assertTrue(ProofLib::getSearch('', NULL, NULL, 'todo', '2031-03')->notEmpty(), 'un mois posé est une recherche');

	}

	/** La frappe nomme un mois, la recherche propose ce mois pour chaque année où la structure y a déposé, sauf celui qui est déjà posé. */
	public function testTheTypedMonthIsProposed(): void {

		$months = ['2031-05', '2031-03', '2030-12', '2030-03'];
		$omnibox = new ProofOmniboxUi();

		$this->assertEquals(['deposit:2031-03', 'deposit:2030-03'], $this->getDepositValues($omnibox, ProofLib::getSearch(''), 'mars', $months), 'mars de chaque année, le plus récent d\'abord');
		$this->assertEquals(['deposit:2030-12'], $this->getDepositValues($omnibox, ProofLib::getSearch(''), 'dec', $months), 'sans accent, décembre');
		$this->assertEquals(['deposit:2031-05', 'deposit:2031-03'], $this->getDepositValues($omnibox, ProofLib::getSearch(''), '2031', $months), 'une année propose ses mois de dépôt');
		$this->assertEquals(['deposit:2030-12'], $this->getDepositValues($omnibox, ProofLib::getSearch(''), 'déposé en déc', $months), 'la frappe qui reprend le jeton, mot à mot');
		$this->assertEquals($months, array_map(fn(string $value) => substr($value, 8), $this->getDepositValues($omnibox, ProofLib::getSearch(''), 'dépôt', $months)), 'la famille propose tous les mois');
		$this->assertEquals([], $this->getDepositValues($omnibox, ProofLib::getSearch(''), 'juin', $months), 'un mois sans dépôt ne se propose pas');
		$this->assertEquals([], $this->getDepositValues($omnibox, ProofLib::getSearch(''), 'mars 2029', $months), 'chaque mot tapé doit se trouver');
		$this->assertEquals(['deposit:2031-05', 'deposit:2031-03', 'deposit:2030-12', 'deposit:2030-03'], $this->getDepositValues($omnibox, ProofLib::getSearch(''), '', $months), 'sans frappe, la rangée des mois les plus récents');
		$this->assertEquals(['deposit:2031-05', 'deposit:2031-03', 'deposit:2030-12', 'deposit:2030-03', 'deposit:2029-11', 'deposit:2029-01'], $this->getDepositValues($omnibox, ProofLib::getSearch('', NULL, NULL, 'todo', '2029-01'), '', [...$months, '2029-11', '2029-10', '2029-01']), 'cinq mois, puis le mois retenu');
		$this->assertTrue(in_array('months', array_column($omnibox->getSuggestions('todo', ProofLib::getSearch(''), '', new \Collection(), new \Collection(), FALSE, [...$months, '2029-11', '2029-10'], []), 'value'), TRUE), 'Autre mois ouvre les mois restants');
		$this->assertFalse(in_array('months', array_column($omnibox->getSuggestions('todo', ProofLib::getSearch(''), '', new \Collection(), new \Collection(), FALSE, $months, []), 'value'), TRUE), 'pas d\'Autre mois quand tout tient sur la rangée');
		$this->assertEquals(['deposit:2030-03'], $this->getDepositValues($omnibox, ProofLib::getSearch('', NULL, NULL, 'todo', '2031-03'), 'mars', $months), 'le mois déjà posé ne se propose pas');

	}

	/** Le mois choisi se garde dans l'adresse, d'un onglet à l'autre, avec le texte et la nature. */
	public function testTheMonthStaysInTheAddress(): void {

		$search = ProofLib::getSearch(self::WORD, Proof::INVOICE, NULL, 'attached', '2031-03');

		parse_str((string)parse_url(new ProofOmniboxUi()->getSearchUrl('todo', $search, tabFrom: 'attached'), PHP_URL_QUERY), $query);

		$this->assertEquals(['tab' => 'todo', 'search' => self::WORD, 'nature' => Proof::INVOICE, 'deposit' => '2031-03'], $query, 'l\'onglet, le texte, la nature et le mois');

	}

	/** Le nombre que montre la recherche compte une fois le justificatif qu'on retrouve dans deux onglets. */
	public function testTheFoundCountsEachProofOnce(): void {

		$eProof = $this->readAs(['createdAt' => '2031-06-02 10:00:00', 'folder' => Proof::INSURANCE]);
		$this->attachAsset($eProof, $this->createAsset());
		$this->readAs(['createdAt' => '2031-06-03 10:00:00']);

		$search = ProofLib::getSearch(self::WORD, NULL, NULL, 'todo', '2031-06');
		$counts = ProofLib::countByTab($search);

		$this->assertEquals([1, 1, 1], [$counts['attached'], $counts['insurance'], $counts['todo']], 'le justificatif rangé et rattaché est dans deux onglets');
		$this->assertEquals(2, ProofLib::countFound($search), 'la recherche en trouve deux');

	}

	private function getDepositValues(ProofOmniboxUi $omnibox, \Search $search, string $query, array $months): array {

		$suggestions = $omnibox->getSuggestions('todo', $search, $query, new \Collection(), new \Collection(), FALSE, $months, []);

		return array_values(array_filter(array_column($suggestions, 'value'), fn(string $value) => str_starts_with($value, 'deposit:')));

	}

	private function getIds(string $tab, string $text, ?string $nature, string $deposit): array {

		return array_values(ProofLib::getByTab($tab, 0, ProofLib::getSearch($text, $nature, 'createdAt-', $tab, $deposit))->getIds());

	}

	private function readAs(array $values): Proof {

		$eProof = $this->depositOk(NULL, self::WORD.'.pdf');

		$values += ['fileName' => self::WORD.'.pdf'];

		foreach($values as $property => $value) {
			$eProof[$property] = $value;
		}

		// Posé sans `build()`, comme `ReadLib::write()` qui écrit ce que la lecture a relevé : le décor
		// fixe aussi la date de dépôt et l'état, que rien ne laisse écrire
		ProofLib::update($eProof, array_keys($values));

		return ProofLib::getById($eProof['id'], Proof::getSelection());

	}

}
?>
