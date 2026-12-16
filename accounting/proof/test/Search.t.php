<?php
namespace proof;

/**
 * L2d, bout 5 : retrouver un justificatif par ce qu'il contient (planche 6, RA et RB).
 *
 * `ProofLib::applySearch()` sert à la fois le panneau ouvert depuis une ligne (`getAttachable()`) et
 * les onglets de la page Justificatifs (`getByTab()`, `countByTab()`). Les justificatifs se posent
 * par `ProofLib::update()`, le chemin de `ReadLib::write()`, sans modèle.
 *
 * La recherche dans le texte lu n'est pas éprouvée ici : elle passe par un `MATCH … AGAINST`, que
 * l'index FULLTEXT ne voit pas pour les lignes posées dans la transaction du test (même limite que
 * `journal/test/OperationAttachPrefix.t.php`). Elle se vérifie dans Chrome. L'extrait, lui, se
 * calcule sur le texte chargé et s'éprouve entièrement.
 *
 * Lancement : dev/test package=proof file=Search
 */
class SearchTest extends ProofFixtureTest {

	/** Un mot qu'aucun justificatif de la dev ne porte, pour que chaque recherche ne trouve que le décor. */
	const WORD = 'Quenouillerie';

	public function testANameIsFound(): void {

		$eProof = $this->readAs(['fileName' => 'facture-'.self::WORD.'.pdf']);

		$this->assertFound($eProof, self::WORD, 'le nom du fichier');
		$this->assertFound($eProof, mb_strtolower(self::WORD), 'sans tenir compte de la casse');

	}

	public function testAReadThirdPartyIsFound(): void {

		$eProof = $this->readAs(['thirdPartyName' => self::WORD.' du Lembron']);

		$this->assertFound($eProof, self::WORD, 'le tiers lu');

	}

	public function testARetainedThirdPartyIsFound(): void {

		$eThirdParty = $this->createThirdPartyByName(self::WORD.' Services');

		$eProof = $this->readAs(['thirdParty' => $eThirdParty]);

		$this->assertFound($eProof, self::WORD, 'le tiers retenu, sous son nom à lui');

	}

	public function testANumberIsFound(): void {

		$eProof = $this->readAs(['number' => 'FA-'.self::WORD.'-12']);

		$this->assertFound($eProof, self::WORD, 'le numéro lu');
		$this->assertFound($eProof, 'fa-'.mb_strtolower(self::WORD), 'le numéro lu, sans tenir compte de la casse');

	}

	/**
	 * La liste ne montre que la date de dépôt (recette du 16/10) : une date tapée trouve un justificatif
	 * par la date de son document comme par celle de son dépôt. 2031, qu'aucun justificatif de la dev ne
	 * porte.
	 */
	public function testATypedDateFindsTheDocumentOrTheDeposit(): void {

		$eProofDated = $this->readAs(['date' => '2031-03-07', 'createdAt' => '2031-04-02 10:00:00']);
		$eProofDeposited = $this->readAs(['date' => '2031-05-11', 'createdAt' => '2031-03-07 10:00:00']);

		$this->assertFound($eProofDated, '07/03/2031', 'la date du document, déposé un autre jour,');
		$this->assertFound($eProofDeposited, '07/03/2031', 'la date du dépôt, d\'un document daté d\'un autre jour,');
		$this->assertFound($eProofDeposited, '7/3', 'la date du dépôt sans année');

		$this->assertFalse($this->find('11/05/2031')->offsetExists($eProofDated['id']), 'une date qui n\'est ni celle du document ni celle du dépôt ne le trouve pas');

	}

	public function testAnAmountIsFoundWithoutItsSign(): void {

		$amount = 9871.23;

		$eProof = $this->readAs(['amount' => -$amount]);

		$this->assertFound($eProof, '9871,23', 'un avoir se trouve par son montant sans le moins');
		$this->assertFound($eProof, '-9871.23', 'et par son montant signé');

	}

	public function testAnotherProofIsNotFound(): void {

		$eProof = $this->readAs(['fileName' => 'ticket-ordinaire.pdf']);

		$this->assertFalse($this->find(self::WORD)->offsetExists($eProof['id']), 'un justificatif qui ne porte pas le mot n\'est pas trouvé');
		$this->assertTrue($this->find('')->offsetExists($eProof['id']), 'sans recherche, tout est proposé');

	}

	public function testAnAssetNameFindsItsProofs(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset('Clio '.self::WORD);

		$eProofDocument = $this->depositOk(name: 'carte-grise.pdf');
		$this->attachAsset($eProofDocument, $eAsset);

		$hash = $this->createOperationGroup(12000.0, 'Achat véhicule');
		$eProofInvoice = $this->depositOk(name: 'facture-garage.pdf');
		$this->attachOperation($eProofInvoice, $hash)->validate();

		$eOperation = \journal\Operation::model()
			->select(['id'])
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->get();

		$eOperationAsset = new \journal\OperationAsset([
			'operation' => $eOperation,
			'asset' => $eAsset,
			'amount' => 12000.0,
			'mode' => \journal\OperationAsset::ADD,
		]);

		\journal\OperationAsset::model()->insert($eOperationAsset); // Sans OperationAssetLib : le lien augmente la valeur de la fiche, que ce cas n'éprouve pas ; seul compte l'écriture qu'il désigne.

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -12000.0, 'Virement garage');
		$this->linkCashflow($eCashflow, $hash);
		$eProofTransfer = $this->depositOk(name: 'avis-virement.pdf');
		$this->attachCashflow($eProofTransfer, $eCashflow)->validate();

		$eCash = $this->createCashForProof($this->createRegisterOpen(1000.0), \cash\Cash::BUY_MANUAL, 12.0, 'Plaque garage');
		$this->linkCash($eCash, $hash);
		$eProofReceipt = $this->depositOk(name: 'ticket-plaque.pdf');
		$this->attachCash($eProofReceipt, $eCash)->validate();

		$eCashflowReconciled = $this->createBankCashflow(\bank\Cashflow::DEBIT, -12.0, 'Dépôt caisse garage');

		// Par le modèle : seul compte le lien du rapprochement vers le groupe, que le versement de la caisse
		// en comptabilité pose, et non le parcours du rapprochement.
		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => $eCashflowReconciled,
			'source' => \bank\Reconciliation::CASH,
			'amount' => -12.0,
			'paidAt' => $eCashflowReconciled['date'],
			'accountingHash' => $hash,
		]);

		\bank\Reconciliation::model()->insert($eReconciliation);

		$eProofDeposit = $this->depositOk(name: 'bordereau-depot.pdf');
		$this->attachCashflow($eProofDeposit, $eCashflowReconciled)->validate();

		$cProof = ProofLib::getByTab('attached', 0, ProofLib::getSearch('Clio'));

		$this->assertTrue($cProof->offsetExists($eProofDocument['id']), 'le nom du bien trouve son document');
		$this->assertTrue($cProof->offsetExists($eProofInvoice['id']), 'le nom du bien trouve le justificatif de son écriture d\'acquisition');
		$this->assertTrue($cProof->offsetExists($eProofTransfer['id']), 'et celui de l\'opération bancaire dont l\'écriture est issue, comme son étiquette');
		$this->assertTrue($cProof->offsetExists($eProofReceipt['id']), 'et celui de sa ligne de caisse');
		$this->assertTrue($cProof->offsetExists($eProofDeposit['id']), 'et celui de l\'opération bancaire qui a reçu sa ligne de caisse rapprochée');

		$cProof = ProofLib::getByTab('attached', 0, ProofLib::getSearch('Tracteur '.self::WORD.'s'));

		$this->assertFalse($cProof->offsetExists($eProofDocument['id']), 'un texte sans rapport ne trouve pas le document du bien');
		$this->assertFalse($cProof->offsetExists($eProofInvoice['id']), 'ni le justificatif de son écriture');
		$this->assertFalse($cProof->offsetExists($eProofTransfer['id']), 'ni celui de son opération bancaire');
		$this->assertFalse($cProof->offsetExists($eProofReceipt['id']), 'ni celui de sa ligne de caisse');
		$this->assertFalse($cProof->offsetExists($eProofDeposit['id']), 'ni celui de l\'opération bancaire du rapprochement');

	}

	public function testTabsCountWhatTheyFind(): void {

		$eProofTodo = $this->readAs(['fileName' => self::WORD.'-1.pdf']);
		$eProofDeleted = $this->readAs(['fileName' => self::WORD.'-3.pdf']);
		$this->readAs(['fileName' => 'autre.pdf']);

		ProofLib::delete($eProofDeleted);

		$search = ProofLib::getSearch(self::WORD);

		$this->assertEquals(['todo' => 1, 'attached' => 0, 'statements' => 0, Proof::INSURANCE => 0, Proof::PAYROLL => 0, Proof::LOAN => 0, Proof::LEASE => 0, 'trash' => 1], ProofLib::countByTab($search), 'chaque onglet compte ce que la recherche y trouve');
		$this->assertEquals([$eProofTodo['id']], ProofLib::getByTab('todo', 0, $search)->getIds(), 'l\'onglet ne liste que ce qu\'il trouve');

	}

	/**
	 * Les rattachés et la corbeille ne s'affichent que s'ils ont quelque chose (L3-41, L-3) ; les nouveaux
	 * toujours, c'est l'onglet d'arrivée.
	 */
	public function testEmptyTabsAreHidden(): void {

		$this->assertEquals([], ProofLib::getTabsShown(['todo' => 0, 'attached' => 0, 'trash' => 0]), 'tous vides, aucun onglet ne reste');
		$this->assertEquals(['todo' => 0, 'attached' => 1], ProofLib::getTabsShown(['todo' => 0, 'attached' => 1, 'trash' => 0]), 'vides, la corbeille disparaît et « Nouveaux » reste');
		$this->assertEquals(['todo' => 2, 'trash' => 1], ProofLib::getTabsShown(['todo' => 2, 'attached' => 0, 'trash' => 1]), 'la corbeille revient dès qu\'elle porte un justificatif');
		$this->assertEquals(['todo' => 0, 'attached' => 3], ProofLib::getTabsShown(['todo' => 0, 'attached' => 3, 'trash' => 0]), 'les rattachés reviennent dès qu\'ils portent un justificatif');
		$this->assertEquals(['todo' => 2], ProofLib::getTabsShown(['todo' => 2, 'statements' => 0, 'trash' => 0]), 'vide, l\'onglet des relevés partis disparaît');
		$this->assertEquals(['todo' => 0, 'statements' => 1], ProofLib::getTabsShown(['todo' => 0, 'statements' => 1, 'trash' => 0]), 'il revient dès qu\'un relevé est parti');
		$this->assertEquals(['todo' => 2, 'trash' => 0], ProofLib::getTabsShown(['todo' => 2, 'attached' => 0, 'trash' => 0], 'trash'), 'la corbeille qu\'on vient de vider reste ouverte');

	}

	/**
	 * Les quatre dossiers se comptent ensemble sous « Dossiers », à la place du premier, et l'onglet reste
	 * même vide : ses cartes portent le dépôt dans chacun (planche 20).
	 */
	public function testFoldersShareOneTab(): void {

		$counts = ['todo' => 1, 'attached' => 0, Proof::INSURANCE => 2, Proof::PAYROLL => 0, Proof::LOAN => 1, Proof::LEASE => 0, 'trash' => 0];

		$this->assertEquals(['todo' => 1, 'folders' => 3], ProofLib::getTabsShown($counts), 'les dossiers se somment sous un seul onglet');
		$this->assertEquals(['todo' => 1, 'folders' => 0], ProofLib::getTabsShown(array_merge($counts, [Proof::INSURANCE => 0, Proof::LOAN => 0])), 'vides, l\'onglet des dossiers reste');

		$this->assertEquals('folders', ProofLib::getTabShown(Proof::LEASE), 'un dossier ouvert reste sous « Dossiers »');
		$this->assertEquals('attached', ProofLib::getTabShown('attached'), 'un onglet se porte lui-même');

	}

	/**
	 * Une carte montre les derniers dépôts de son dossier, autant que `FOLDER_PREVIEW`, et seulement ce
	 * que la recherche y trouve ; son total vient de `countByTab()`.
	 */
	public function testAFolderCardShowsItsLatestDeposits(): void {

		$ids = [];

		foreach(range(1, ProofSetting::FOLDER_PREVIEW + 1) as $position) {
			$ids[] = $this->readAs(['fileName' => self::WORD.'-assurance-'.$position.'.pdf', 'folder' => Proof::INSURANCE])['id'];
		}

		$eProofPayroll = $this->readAs(['fileName' => self::WORD.'-paie.pdf', 'folder' => Proof::PAYROLL]);
		$this->readAs(['fileName' => 'autre-assurance.pdf', 'folder' => Proof::INSURANCE]);
		$this->readAs(['fileName' => self::WORD.'-nouveau.pdf']);

		$search = ProofLib::getSearch(self::WORD);
		$ccProof = ProofLib::getByFolders($search);

		$this->assertEquals(array_slice(array_reverse($ids), 0, ProofSetting::FOLDER_PREVIEW), $ccProof[Proof::INSURANCE]->getIds(), 'la carte montre les derniers dépôts du dossier, les plus récents en tête');
		$this->assertEquals([$eProofPayroll['id']], $ccProof[Proof::PAYROLL]->getIds(), 'chaque carte ne montre que son dossier');
		$this->assertTrue($ccProof[Proof::LOAN]->empty(), 'un dossier sans rien de trouvé a sa carte vide');
		$this->assertEquals(ProofSetting::FOLDER_PREVIEW + 1, ProofLib::countByTab($search)[Proof::INSURANCE], 'le total de la carte compte tout le dossier');

	}

	/**
	 * La section des rapprochements de la fiche porte aussi le rapprochement manuel, elle existe donc dès
	 * que le justificatif peut se rattacher (décidé le 2026-10-31), et ensuite tant qu'il a un rattachement
	 * à montrer. Le cas d'une proposition est dans `Suggestion.t.php`, qui sait en faire écrire.
	 */
	public function testReadLinks(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->readLinks($this->depositOk());

		$this->assertTrue(ProofLib::hasReadLinks($eProof), 'rien à montrer, la fiche porte ses rapprochements pour le rapprochement manuel');

		$this->assertTrue($this->attachCashflow($eProof, $this->createBankCashflow(\bank\Cashflow::DEBIT, -12.0, 'Rapprochements de la fiche'))->ok(), 'rattaché');

		$this->assertTrue(ProofLib::hasReadLinks($this->readLinks($eProof)), 'rattaché, la fiche montre ses rapprochements');

	}

	/** Le justificatif tel que la fiche le lit avant de dire si elle porte ses rapprochements (`$prepareRead` de `proof.p.php`). */
	private function readLinks(Proof $eProof): Proof {

		$eProof = $this->reload($eProof);

		ProofLib::fillLinks(new \Collection([$eProof]));
		SuggestionLib::fillProofs(new \Collection([$eProof]));

		return $eProof;

	}

	public function testTheExcerptMarksTheWords(): void {

		$excerpt = $this->getExcerpt('Forfait TAILLE de haies le long du chemin', 'taille haies');

		$this->assertEquals([
			['text' => 'Forfait ', 'mark' => FALSE],
			['text' => 'TAILLE', 'mark' => TRUE],
			['text' => ' de ', 'mark' => FALSE],
			['text' => 'haies', 'mark' => TRUE],
			['text' => ' le long du chemin', 'mark' => FALSE],
		], $excerpt['segments'], 'chaque mot cherché est marqué, sans tenir compte de la casse, « de » ne l\'est pas');
		$this->assertFalse($excerpt['before'], 'le texte entier tient : rien n\'est coupé avant');
		$this->assertFalse($excerpt['after'], 'ni après');

	}

	public function testTheExcerptMarksWordStartsOnly(): void {

		$excerpt = $this->getExcerpt('Travaux détaillés : taille de haies', 'taille');

		$this->assertEquals([
			['text' => 'Travaux détaillés : ', 'mark' => FALSE],
			['text' => 'taille', 'mark' => TRUE],
			['text' => ' de haies', 'mark' => FALSE],
		], $excerpt['segments'], 'comme le MATCH, le marquage ne trouve un mot qu\'à son début, jamais au milieu de « détaillés »');

	}

	public function testTheExcerptIgnoresAccents(): void {

		$excerpt = $this->getExcerpt('Élagage des haies', 'elagage');

		$this->assertEquals(['text' => 'Élagage', 'mark' => TRUE], $excerpt['segments'][0], 'le texte d\'origine est marqué tel qu\'il est écrit');

		$excerpt = $this->getExcerpt('Elagage des haies', 'élagage');

		$this->assertEquals(['text' => 'Elagage', 'mark' => TRUE], $excerpt['segments'][0], 'et une recherche accentuée trouve le mot sans accent');

	}

	public function testTheExcerptIsCutBetweenWords(): void {

		$before = str_repeat('avant ', 20);
		$after = str_repeat(' ensuite', 20);

		$excerpt = $this->getExcerpt($before."broyage\n\ndes  branches".$after, 'broyage');

		$text = implode('', array_column($excerpt['segments'], 'text'));

		$this->assertTrue($excerpt['before'], 'un long texte est coupé avant le mot trouvé');
		$this->assertTrue($excerpt['after'], 'et après');
		$this->assertTrue(str_starts_with($text, 'avant '), 'la coupe avant tombe entre deux mots');
		$this->assertTrue(str_ends_with($text, 'ensuite'), 'la coupe après aussi');
		$this->assertTrue(str_contains($text, 'broyage des branches'), 'les blancs du texte lu sont ramenés à un espace');

	}

	public function testTheExcerptReadsWithoutMarkdown(): void {

		$excerpt = $this->getExcerpt("## FACTURE FA-0412\n\n| Désignation | Montant |\n|---|---:|\n| Graines de carotte | 84,00 EUR |\n\n**Total TTC**", 'graines');

		$this->assertEquals('FACTURE FA-0412 Désignation Montant Graines de carotte 84,00 EUR Total TTC', implode('', array_column($excerpt['segments'], 'text')), 'ni titre, ni gras, ni tableau ne montrent leur balisage');

	}

	public function testNoExcerptWithoutTheWord(): void {

		$this->assertEquals(NULL, $this->getExcerpt('Forfait taille de haies', 'broyage'), 'un texte qui ne porte pas le mot n\'a pas d\'extrait');
		$this->assertEquals(NULL, $this->getExcerpt(NULL, 'broyage'), 'ni un justificatif sans texte lu');
		$this->assertEquals(NULL, $this->getExcerpt('Forfait taille de haies', 'de'), 'ni une recherche dont aucun mot ne compte trois lettres');

	}

	public function testTheExcerptIsEncoded(): void {

		$method = new \ReflectionMethod(ProofUi::class, 'getExcerpt');

		$html = $method->invoke(new ProofUi(), $this->getExcerpt('<b>Quincaillerie</b> & clous', 'clous'));

		$this->assertTrue(str_contains($html, '&lt;b&gt;Quincaillerie&lt;/b&gt; &amp; '), 'le texte lu n\'est jamais interprété en HTML');

	}

	private function getExcerpt(?string $text, string $search): ?array {

		$eProof = new Proof(['text' => $text]);

		ProofLib::fillExcerpts(new \Collection([$eProof]), ProofLib::getSearch($search));

		return $eProof['excerpt'];

	}

	/**
	 * R-08c, S1 : la nature posée par l'omnibox filtre en plus du texte, et un justificatif sans nature
	 * n'entre dans aucun de ses filtres (planche 21, r1 à r4).
	 */
	public function testANatureFiltersTheList(): void {

		$eProofInvoice = $this->readAs(['fileName' => self::WORD.'-facture.pdf', 'nature' => Proof::INVOICE]);
		$eProofCreditNote = $this->readAs(['fileName' => self::WORD.'-avoir.pdf', 'nature' => Proof::CREDIT_NOTE, 'amount' => -12.5]);
		$eProofWithout = $this->readAs(['fileName' => self::WORD.'-inconnu.pdf']);
		$eProofOther = $this->readAs(['fileName' => 'autre-avoir.pdf', 'nature' => Proof::CREDIT_NOTE, 'amount' => -3.0]);

		$cProof = ProofLib::getByTab('todo', 0, ProofLib::getSearch('', Proof::CREDIT_NOTE));

		$this->assertTrue($cProof->offsetExists($eProofCreditNote['id']), 'les avoirs sont listés');
		$this->assertTrue($cProof->offsetExists($eProofOther['id']), 'tous les avoirs, sans texte');
		$this->assertFalse($cProof->offsetExists($eProofInvoice['id']), 'pas les factures');
		$this->assertFalse($cProof->offsetExists($eProofWithout['id']), 'ni un justificatif sans nature');

		$cProof = ProofLib::getByTab('todo', 0, ProofLib::getSearch(self::WORD, Proof::CREDIT_NOTE));

		$this->assertEquals([$eProofCreditNote['id']], $cProof->getIds(), 'la nature se cumule avec le texte');
		$this->assertEquals(1, ProofLib::countByTab(ProofLib::getSearch(self::WORD, Proof::CREDIT_NOTE))['todo'], 'et l\'onglet compte ce que le cumul trouve');

		$this->assertTrue(ProofLib::getSearch('', Proof::RECEIPT)->notEmpty(), 'une nature seule est une recherche posée');
		$this->assertTrue(ProofLib::getSearch('')->empty(), 'sans texte ni nature, la recherche est vide');

	}

	private function find(string $search): \Collection {
		return ProofLib::getByTab('todo', 0, ProofLib::getSearch($search));
	}

	private function assertFound(Proof $eProof, string $search, string $what): void {

		$this->assertTrue($this->find($search)->offsetExists($eProof['id']), $what.' trouve le justificatif sur la page Justificatifs');

		$cProof = ProofLib::getAttachable(new \Sql('FALSE', 'bool'), ProofLib::getSearch($search));

		$this->assertTrue($cProof->offsetExists($eProof['id']), $what.' le trouve aussi dans le panneau ouvert depuis une ligne');

	}

	private function readAs(array $values): Proof {

		$eProof = $this->depositOk();

		foreach($values as $property => $value) {
			$eProof[$property] = $value;
		}

		// Posé sans `build()`, comme `ReadLib::write()` qui écrit ce que la lecture a relevé
		ProofLib::update($eProof, array_keys($values));

		return ProofLib::getById($eProof['id'], Proof::getSelection());

	}

}
?>
