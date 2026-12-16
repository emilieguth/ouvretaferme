<?php
namespace financialYear;

/**
 * La clôture d'un exercice au livre des recettes : ClosingLib::closeFinancialYear() et reclose() dans
 * leur branche du livre, les gardes de l'exercice et l'archive qu'elle produit.
 *
 * Au livre, seuls refusent l'ordre des exercices et ce qui empêcherait l'archive de caisse (RL3, RL3 bis
 * de la spécification) : le reste s'avertit. La clôture numérote, ferme, puis archive le livre journal,
 * sans plan comptable, table de TVA, écriture de clôture ni bilan.
 *
 * Sur F7, exercice 2026 : premier exercice, passé au livre dans la transaction du test.
 *
 * Lancement : dev/test package=financialYear file=ClosingCashReceipts
 */
class ClosingCashReceiptsTest extends \cash\RegisterFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F7;

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		// createdBy est un SPECIAL(user) : l'archive date son geste de l'utilisateur connecté
		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->setAdminOnline();

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	/**
	 * L'exercice 2026 au livre des recettes.
	 *
	 * Sans build() : le mode se verrouille dès qu'un exercice porte des écritures (`accountingMode.civilYearLocked`),
	 * et c'est justement un exercice déjà tenu que la clôture éprouve.
	 */
	private function cashReceipts(): FinancialYear {

		$eFinancialYear = $this->financialYearByYear('2026');

		FinancialYear::model()->update($eFinancialYear, ['accountingMode' => FinancialYear::CASH_RECEIPTS]);
		FinancialYearLib::deleteCache($this->eStructure);

		return FinancialYearLib::getById($eFinancialYear['id']);

	}

	private function getClosingArchives(FinancialYear $eFinancialYear): \Collection {

		return Archive::model()
			->select(['id', 'reason', 'cArchiveDocument' => ArchiveDocument::model()->select(['id', 'type'])->delegateCollection('archive')])
			->whereFinancialYear($eFinancialYear)
			->whereReason(Archive::CLOSING)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	public function testCloseWithoutRefusal(): void {

		$this->setClock('2027-02-01 10:00:00');

		$eFinancialYear = $this->cashReceipts();

		$this->assertEquals(0, $this->getClosingArchives($eFinancialYear)->count(), 'aucune archive de clôture avant le cas');
		$this->assertTrue($eFinancialYear->acceptClose(), 'la clôture est ouverte sur un exercice terminé, sans exercice antérieur');

		$fw = new \FailWatch();

		$this->assertTrue(ClosingLib::closeFinancialYear($this->eStructure, $eFinancialYear), 'la clôture passe');
		$this->assertTrue($fw->ok(), 'sans aucun refus journalisé');

		$eFinancialYearClosed = FinancialYearLib::getById($eFinancialYear['id']);

		$this->assertEquals(FinancialYear::CLOSE, $eFinancialYearClosed['status'], 'l\'exercice est clos');
		$this->assertDiffer(NULL, $eFinancialYearClosed['closeDate'], 'et daté');

		$cArchive = $this->getClosingArchives($eFinancialYear);

		$this->assertEquals(1, $cArchive->count(), 'une archive de clôture');
		$this->assertEquals(
			[ArchiveSetting::JOURNAL],
			$cArchive->first()['cArchiveDocument']->getColumn('type'),
			'qui ne porte que le livre journal, sans plan comptable, table de TVA, bilan ni FEC'
		);

		$this->assertFalse($eFinancialYearClosed->acceptClose(), 'un exercice clos ne se clôture plus');

	}

	public function testDraftRefusesTheClose(): void {

		$this->setClock('2027-02-01 10:00:00');

		$eFinancialYear = $this->cashReceipts();

		$eRegister = $this->createRegister('2026-01-01', 100.0);

		// Sans le Lib du brouillard : le cas éprouve une ligne restée en brouillard, quelle que soit la
		// saisie qui l'a laissée là.
		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => '2026-06-15',
			'type' => \cash\Cash::CREDIT,
			'source' => \cash\Cash::OTHER,
			'amountIncludingVat' => 12.5,
			'status' => \cash\Cash::DRAFT,
		]);

		\cash\Cash::model()->insert($eCash);

		$checks = ClosingLib::getCashReceiptsChecks($this->eStructure, $eFinancialYear);

		$this->assertEquals(['notClosedCashDraft'], array_values(array_intersect(
			ClosingLib::getCashReceiptsFailing($checks, ClosingLib::CLOSE_REFUSALS_CASH_RECEIPTS),
			['notClosedCashDraft']
		)), 'le brouillard de l\'exercice refuse la clôture');

		$this->assertFalse(
			in_array('notClosedCashRegister', ClosingLib::getCashReceiptsFailing($checks, ClosingLib::CLOSE_WARNINGS_CASH_RECEIPTS)),
			'et son cahier ne s\'avertit pas une seconde fois'
		);

		$fw = new \FailWatch();

		$this->assertFalse(ClosingLib::closeFinancialYear($this->eStructure, $eFinancialYear), 'la clôture est refusée');
		$this->assertTrue($fw->has('FinancialYear::notClosedCashDraft'), 'pour le brouillard');

		$this->assertEquals(FinancialYear::OPEN, FinancialYearLib::getById($eFinancialYear['id'])['status'], 'l\'exercice reste ouvert');
		$this->assertEquals(0, $this->getClosingArchives($eFinancialYear)->count(), 'sans archive');

	}

	public function testRecloseProducesNoBookWithoutAncillary(): void {

		$this->setClock('2027-02-01 10:00:00');

		$eFinancialYear = $this->cashReceipts();

		ClosingLib::closeFinancialYear($this->eStructure, $eFinancialYear);
		FinancialYearLib::reopen(FinancialYearLib::getById($eFinancialYear['id']));

		$eFinancialYearReopened = FinancialYearLib::getById($eFinancialYear['id']);

		$this->assertTrue($eFinancialYearReopened->acceptReClose(), 'un exercice rouvert au livre se referme');

		$fw = new \FailWatch();

		ClosingLib::reclose($eFinancialYearReopened);

		$this->assertTrue($fw->ok(), 'sans refus');
		$this->assertEquals(FinancialYear::CLOSE, FinancialYearLib::getById($eFinancialYear['id'])['status'], 'l\'exercice est de nouveau clos');

		// Sans activité annexe, aucun livre ne devient définitif : la refermeture n'a rien à archiver
		// de plus que la première clôture.
		$this->assertEquals([], ClosingLib::getBooksMadeFinal($eFinancialYear), 'aucun livre sans activité annexe');
		$this->assertEquals(1, $this->getClosingArchives($eFinancialYear)->count(), 'la seule archive reste celle de la clôture');

	}

	/** L'écran rend la caisse en un seul point : à vérifier pour un cahier ouvert sans brouillard, bloquant dès le brouillard. */
	public function testCloseChecksCarryTheirStatus(): void {

		$this->setClock('2027-02-01 10:00:00');

		$eFinancialYear = $this->cashReceipts();
		$eRegister = $this->createRegister('2026-01-01', 100.0);

		$getCash = fn() => array_values(array_filter(
			ClosingLib::getCashReceiptsCloseChecks($this->eStructure, $eFinancialYear, ClosingLib::getCashReceiptsChecks($this->eStructure, $eFinancialYear), array_merge(ClosingLib::CLOSE_REFUSALS_CASH_RECEIPTS, ClosingLib::CLOSE_WARNINGS_CASH_RECEIPTS)),
			fn(array $check) => $check['key'] === 'cash'
		));

		$cash = $getCash();

		$this->assertEquals(1, count($cash), 'le cahier ouvert donne un point de caisse');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $cash[0]['status'], 'à vérifier seulement, sans brouillard');

		// Sans build() ni le Lib du brouillard : build() aurait vérifié la saisie (date face à la clôture
		// du cahier, libellé, justificatif, TVA), alors que le point de caisse doit rendre bloquant un
		// brouillard déjà en base, quelle que soit la saisie qui l'a laissé.
		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => '2026-06-15',
			'type' => \cash\Cash::CREDIT,
			'source' => \cash\Cash::OTHER,
			'amountIncludingVat' => 12.5,
			'status' => \cash\Cash::DRAFT,
		]);

		\cash\Cash::model()->insert($eCash);

		$cash = $getCash();

		$this->assertEquals(1, count($cash), 'toujours un seul point');
		$this->assertEquals(ClosingLib::STATUS_BLOCKING, $cash[0]['status'], 'bloquant avec le brouillard');

	}

	/**
	 * Le bloc de la synthèse ne juge que les refus : un cahier sans brouillard n'y paraît pas, un exercice
	 * antérieur ouvert et un brouillard y donnent chacun un point bloquant, l'exercice le plus ancien d'abord.
	 */
	public function testRefusalsOnlyGiveBlockingChecks(): void {

		$this->setClock('2027-02-01 10:00:00');

		$eFinancialYear = $this->cashReceipts();
		$eRegister = $this->createRegister('2026-01-01', 100.0);

		$getBlocking = fn() => ClosingLib::getCashReceiptsCloseChecks($this->eStructure, $eFinancialYear, ClosingLib::getCashReceiptsRefusalChecks($eFinancialYear), ClosingLib::CLOSE_REFUSALS_CASH_RECEIPTS);

		$this->assertEquals([], $getBlocking(), 'un cahier ouvert sans brouillard ne bloque pas');

		// Sans build() : la règle d'ouverture refuserait un exercice posé avant un exercice déjà tenu,
		// et ce sont justement deux exercices antérieurs restés ouverts que le cas éprouve.
		$cFinancialYearPrevious = new \Collection();

		foreach(['2024', '2025'] as $year) {

			$eFinancialYearPrevious = new FinancialYear([
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'status' => FinancialYear::OPEN,
				'taxSystem' => $eFinancialYear['taxSystem'],
				'plan' => $eFinancialYear['plan'],
				'accountingMode' => FinancialYear::CASH_RECEIPTS,
				'accountingType' => $eFinancialYear['accountingType'],
				'legalCategory' => $eFinancialYear['legalCategory'],
			]);

			FinancialYear::model()->insert($eFinancialYearPrevious);
			$cFinancialYearPrevious[$year] = $eFinancialYearPrevious;

		}

		FinancialYearLib::deleteCache($this->eStructure);

		// Sans build() ni le Lib du brouillard, pour la même raison que testCloseChecksCarryTheirStatus()
		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => '2026-06-15',
			'type' => \cash\Cash::CREDIT,
			'source' => \cash\Cash::OTHER,
			'amountIncludingVat' => 12.5,
			'status' => \cash\Cash::DRAFT,
		]);

		\cash\Cash::model()->insert($eCash);

		$checks = $getBlocking();

		$this->assertEquals(['previousFinancialYear', 'cash'], array_column($checks, 'key'), 'deux points, l\'exercice antérieur puis la caisse');
		$this->assertEquals([ClosingLib::STATUS_BLOCKING, ClosingLib::STATUS_BLOCKING], array_column($checks, 'status'), 'tous deux bloquants');
		$this->assertEquals('2024-01-01', $checks[0]['cFinancialYear']->first()['startDate'], 'le point désigne l\'exercice le plus ancien');
		$this->assertEquals(\structure\StructureUi::urlFinancialYear($cFinancialYearPrevious['2024'], $this->eStructure).'/etats-financiers/', $checks[0]['url'], 'et son lien mène à la synthèse du plus ancien');

	}

	/** RL5 : rien de ce qui écrit une clôture au réel ne s'ouvre au livre. */
	public function testRealClosingGesturesAreClosed(): void {

		$this->setClock('2027-02-01 10:00:00');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$eFinancialYear = $this->financialYearByYear('2026');
			$eFinancialYear['accountingMode'] = $accountingMode;

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';
			$isCashReceipts = $eFinancialYear->isCashReceipts();

			if($isCashReceipts) {
				$this->assertFalse($eFinancialYear->acceptCheck(), $label.'aucun point à cocher');
				$this->assertFalse($eFinancialYear->acceptInventory(), $label.'aucun inventaire');
				$this->assertFalse($eFinancialYear->acceptAllocation(), $label.'aucune affectation');
				$this->assertFalse($eFinancialYear->acceptCloseView(), $label.'ni la revue ni le bilan de clôture');
			}

			$this->assertEquals($isCashReceipts, $eFinancialYear->acceptCloseCashReceipts(), $label.'l\'écran du livre suit le mode');
			$this->assertEquals(
				$isCashReceipts ? $eFinancialYear->acceptCloseCashReceipts() : $eFinancialYear->acceptCloseView(),
				$eFinancialYear->acceptCloseScreen(),
				$label.'l\'écran de clôture est celui du mode'
			);

			$this->assertFalse($eFinancialYear->acceptArchive(Document::getYearlyType(DocumentLib::INCOME_BOOK, 2026)), $label.'aucun livre annuel n\'entre dans une archive hors d\'une année définitive');

		});

	}

	/** Un livre annuel s'archive en CSV sous le type qui porte son année, chacun avec ses colonnes. */
	public function testYearlyBooksGenerate(): void {

		$this->setClock('2027-02-01 10:00:00');

		$eFinancialYear = $this->cashReceipts();
		$eArchive = new Archive(['financialYear' => $eFinancialYear, 'from' => $eFinancialYear['startDate'], 'to' => $eFinancialYear['endDate']]);

		foreach([DocumentLib::INCOME_BOOK, DocumentLib::PURCHASE_BOOK] as $kind) {

			$csv = ArchiveDocumentLib::generate(new ArchiveDocument(['archive' => $eArchive, 'type' => Document::getYearlyType($kind, 2026)]));
			$header = str_getcsv(strtok($csv, "\n"), separator: ';', escape: '');

			$this->assertEquals(new ArchiveDocumentUi()->getCsvHeader($kind), $header, $kind.' : l\'en-tête est celui du livre');

		}

		$this->assertEquals('Livre-journal des recettes 2026', new ArchiveDocumentUi()->getTypeName(Document::getYearlyType(DocumentLib::INCOME_BOOK, 2026)), 'le nom porte l\'année');

	}

	/** RL2 : le dernier jour doit être révolu, au livre comme au réel. */
	public function testCloseWaitsForTheEnd(): void {

		$this->setClock('2026-12-31 10:00:00');

		$this->assertFalse($this->cashReceipts()->acceptClose(), 'le dernier jour n\'est pas révolu');

	}

	/**
	 * Point 38 : l'exercice suivant tenu selon le plan comptable et encore vide s'avertit à la clôture du livre,
	 * sans la refuser. Un suivant au livre, ou déjà écrit, ne dit rien : sa tenue ne change plus ou ne change rien.
	 */
	public function testNextAccountingWarns(): void {

		$this->setClock('2027-02-01 10:00:00');

		$eFinancialYear = $this->cashReceipts();
		$eFinancialYearNext = $this->financialYearByYear('2027');

		if($this->assertDecorPresent(\journal\OperationLib::countByFinancialYear($eFinancialYearNext) === 0, 'l\'exercice 2027 de F7 sans écriture') === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear, $eFinancialYearNext) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			// Sans build() : le cas pose la tenue de l'exercice suivant telle qu'il veut la lire, sans les
			// propriétés de la création (dates, régime) qu'il ne change pas.
			FinancialYear::model()->update($eFinancialYearNext, ['accountingMode' => $accountingMode]);
			FinancialYearLib::deleteCache($this->eStructure);

			$checks = ClosingLib::getCashReceiptsChecks($this->eStructure, $eFinancialYear);
			$isAccounting = ($accountingMode === FinancialYear::ACCOUNTING);

			$this->assertEquals($isAccounting, in_array('notClosedNextAccounting', ClosingLib::getCashReceiptsFailing($checks, ClosingLib::CLOSE_WARNINGS_CASH_RECEIPTS)), $label.'l\'avertissement suit la tenue de 2027');
			$this->assertFalse(in_array('notClosedNextAccounting', ClosingLib::getCashReceiptsFailing($checks, ClosingLib::CLOSE_REFUSALS_CASH_RECEIPTS)), $label.'sans jamais refuser');

			$next = array_values(array_filter(
				ClosingLib::getCashReceiptsCloseChecks($this->eStructure, $eFinancialYear, $checks, ClosingLib::CLOSE_WARNINGS_CASH_RECEIPTS),
				fn(array $check) => $check['key'] === 'nextAccounting'
			));

			$this->assertEquals($isAccounting ? 1 : 0, count($next), $label.'un point à la clôture');

			if($isAccounting) {
				$this->assertEquals(ClosingLib::STATUS_WATCH, $next[0]['status'], $label.'à vérifier');
				$this->assertTrue($next[0]['eFinancialYearNext']->is($eFinancialYearNext), $label.'qui désigne 2027');
			}

		});

		// Sans build() ni le Lib des écritures : le cas veut seulement une ligne dans 2027, qui fige sa tenue.
		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYearNext,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'accountNumber' => '616',
			'accountLabel' => '61600000',
			'date' => '2027-03-15',
			'description' => 'Assurance',
			'document' => 'ASS-2027',
			'documentDate' => '2027-03-15',
			'amount' => 120.00,
			'type' => \journal\Operation::DEBIT,
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'createdBy' => \user\ConnectionLib::getOnline(),
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		// Sans build(), comme plus haut
		FinancialYear::model()->update($eFinancialYearNext, ['accountingMode' => FinancialYear::ACCOUNTING]);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->assertFalse(
			in_array('notClosedNextAccounting', ClosingLib::getCashReceiptsFailing(ClosingLib::getCashReceiptsChecks($this->eStructure, $eFinancialYear), ClosingLib::CLOSE_WARNINGS_CASH_RECEIPTS)),
			'un exercice 2027 déjà écrit ne s\'avertit plus'
		);

	}

}
?>
