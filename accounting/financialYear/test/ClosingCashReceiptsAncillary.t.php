<?php
namespace financialYear;

/**
 * La refermeture d'un exercice au livre des recettes, quand l'activité annexe tient un livre-journal et un
 * registre des achats : chaque clôture archive les livres des années qu'elle rend définitives, et l'archive
 * d'une clôture précédente ne se réécrit jamais. Le cas contraire, sans activité annexe, est éprouvé par
 * `ClosingCashReceipts::testRecloseProducesNoBookWithoutAncillary()`.
 *
 * Le décor est celui des éditions du micro (`journal\MicroBookFixtureTest`) : F1 est la seule structure du
 * décor ouverte à l'activité annexe en dev (`AccountSetting::ANCILLARY_STRUCTURE_BETA`). Son exercice 2026
 * passe au livre des recettes, entreprise individuelle au micro-BA, dans la transaction de la méthode.
 *
 * Lancement : dev/test package=financialYear file=ClosingCashReceiptsAncillary
 */
class ClosingCashReceiptsAncillaryTest extends \journal\MicroBookFixtureTest {

	const CLASS_PURCHASE = '62691';

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		// createdBy est un SPECIAL(user) : l'archive date son geste de l'utilisateur connecté, que le décor
		// prend comme pour ses comptes
		$this->eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	private function getClosingArchives(FinancialYear $eFinancialYear): \Collection {

		return Archive::model()
			->select(['id', 'cArchiveDocument' => ArchiveDocument::model()->select(['id', 'type', 'sha256'])->delegateCollection('archive')])
			->whereFinancialYear($eFinancialYear)
			->whereReason(Archive::CLOSING)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	public function testRecloseArchivesTheBooksMadeFinalAgain(): void {

		$this->setClock('2027-02-01 10:00:00');

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->updateFinancialYear($eFinancialYear, [
			'accountingMode' => FinancialYear::CASH_RECEIPTS,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			'taxSystem' => FinancialYear::MICRO_BA,
		]);

		$this->setAncillaryActivity(TRUE);
		$this->createAccount(self::CLASS_PURCHASE, $eFinancialYear, \account\Account::COMMERCIAL_SALES);

		$books = [
			Document::getYearlyType(DocumentLib::INCOME_BOOK, 2026),
			Document::getYearlyType(DocumentLib::PURCHASE_BOOK, 2026),
		];

		$this->assertTrue(ClosingLib::closeFinancialYear($this->eStructure, FinancialYearLib::getById($eFinancialYear['id'])), 'la clôture passe');
		$this->assertEquals($books, ClosingLib::getBooksMadeFinal($eFinancialYear), 'l\'année 2026 n\'a plus d\'exercice ouvert : ses deux livres sont définitifs');

		$cArchive = $this->getClosingArchives($eFinancialYear);

		$this->assertEquals(1, $cArchive->count(), 'une archive de clôture');
		$this->assertEquals(array_merge([ArchiveSetting::JOURNAL], $books), $cArchive->first()['cArchiveDocument']->getColumn('type'), 'qui porte les deux livres après le livre journal');

		$fingerprints = $cArchive->first()['cArchiveDocument']->getColumn('sha256');

		FinancialYearLib::reopen(FinancialYearLib::getById($eFinancialYear['id']));
		$this->assertTrue(FinancialYearLib::getById($eFinancialYear['id'])->acceptReClose(), 'l\'exercice rouvert se referme');

		$fw = new \FailWatch();

		ClosingLib::reclose(FinancialYearLib::getById($eFinancialYear['id']));

		$this->assertTrue($fw->ok(), 'sans refus');
		$this->assertEquals(FinancialYear::CLOSE, FinancialYearLib::getById($eFinancialYear['id'])['status'], 'l\'exercice est de nouveau clos');

		$cArchive = $this->getClosingArchives($eFinancialYear);

		$this->assertEquals(2, $cArchive->count(), 'la refermeture produit une seconde archive de clôture');

		$eArchiveFirst = $cArchive->first();
		$eArchiveReclose = $cArchive->find(fn(Archive $eArchive) => $eArchive->is($eArchiveFirst) === FALSE, limit: 1);

		$this->assertEquals($books, $eArchiveReclose['cArchiveDocument']->getColumn('type'), 'qui porte le livre-journal et le registre des achats de l\'année redevenue définitive, et rien d\'autre');
		$this->assertEquals($fingerprints, $eArchiveFirst['cArchiveDocument']->getColumn('sha256'), 'l\'archive de la première clôture garde ses empreintes');

	}

}
?>
