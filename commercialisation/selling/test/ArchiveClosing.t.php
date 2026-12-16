<?php
namespace selling;

/**
 * La clôture d'un exercice produit l'archive de ventes de l'exercice entier (`ArchiveLib::createForFinancialYear()`),
 * signée comme une archive produite depuis l'écran. La périodicité d'archivage est au plus annuelle ou par exercice
 * (BOI-TVA-DECLA-30-10-30, § 220) : l'archive d'un exercice de dix-huit mois n'est pas refusée sur sa durée, alors
 * qu'une archive demandée depuis l'écran sur la même période l'est. Une période sans vente sécurisée n'a pas d'archive.
 *
 * Lancement : dev/test package=selling file=ArchiveClosing
 */
class ArchiveClosingTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ArchiveModel();
	}

	public function testLongFinancialYearIsArchived(): void {

		$this->setClock('2027-02-01 10:00:00');

		$eSale = $this->createSaleSecured('2025-08-10 09:00:00');

		$eFinancialYear = new \financialYear\FinancialYear([
			'startDate' => '2025-07-01',
			'endDate' => '2026-12-31',
		]);

		$this->assertEquals(TRUE, $this->build('2025-07-01', '2026-12-31')->has('Archive::to.interval'), 'depuis l\'écran, une période de dix-huit mois est refusée');

		$cArchiveBefore = $this->getArchives();

		ArchiveLib::createForFinancialYear($this->eStructure, $eFinancialYear);

		$cArchive = $this->getArchives()->find(fn($eArchive) => $cArchiveBefore->offsetExists($eArchive['id']) === FALSE);

		$this->assertEquals(1, $cArchive->count(), 'la clôture produit une archive');

		$eArchive = $cArchive->first();

		$this->assertEquals(['2025-07-01', '2026-12-31'], [$eArchive['from'], $eArchive['to']], 'sur l\'exercice entier');
		$this->assertEquals(TRUE, in_array(ArchiveUi::getSaleReference($eSale), array_column(ArchiveLib::getCsv($eArchive), 0), TRUE), 'qui porte la vente sécurisée de l\'exercice');
		$this->assertEquals(\securing\Signature::INTACT, ArchiveLib::getIntegrity($eArchive), 'et correspond à sa signature');

	}

	public function testFinancialYearWithoutSaleHasNoArchive(): void {

		$this->setClock('2027-02-01 10:00:00');

		$eFinancialYear = new \financialYear\FinancialYear([
			'startDate' => '1990-01-01',
			'endDate' => '1990-12-31',
		]);

		$count = $this->getArchives()->count();

		ArchiveLib::createForFinancialYear($this->eStructure, $eFinancialYear);

		$this->assertEquals($count, $this->getArchives()->count(), 'un exercice sans vente sécurisée n\'a pas d\'archive');

	}

	private function createSaleSecured(string $securedAt): Sale {

		$eSale = $this->createSale();

		// Écrit en direct : la date de sécurisation est posée par le cadriciel à l'instant du geste, et le cas la veut
		// dans l'exercice archivé
		Sale::model()->update($eSale, [
			'secured' => TRUE,
			'createdAt' => $securedAt,
			'securedAt' => $securedAt,
		]);

		return $eSale;

	}

	/** Les archives comme les lit la page qui les restitue, structure entière comprise. */
	private function getArchives(): \Collection {

		$select = Archive::getSelection();
		$select['structure'] = \structure\StructureElement::getSelection();

		return Archive::model()
			->select($select)
			->whereStructure($this->eStructure)
			->getCollection(index: 'id');

	}

	private function build(string $from, string $to): \FailWatch {

		$fw = new \FailWatch();

		new Archive()->build(ArchiveLib::getPropertiesCreate(), [
			'from' => $from,
			'to' => $to,
		]);

		return $fw;

	}

}
?>
