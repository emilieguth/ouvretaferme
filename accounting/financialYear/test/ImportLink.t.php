<?php
namespace financialYear;

/**
 * Le lien de chaque écriture importée à son import FEC (`journal\Operation.import`, chantier
 * import-fec-libre-service, lot L1-1), que le retrait d'un import lira pour ne prendre que ses lignes.
 *
 * L'import FEC ne s'ouvre pas au livre des recettes (`page/fec.p.php`), mais `ImportLib::treatImport()`
 * ne lit pas cette porte, et ses branches suivent le régime de l'exercice et l'assujettissement (lettrage
 * à l'engagement, règle de TVA de chaque ligne) : le lien se vérifie donc dans les quatre régimes.
 *
 * Le fichier est traité pour de bon dans l'exercice 2026 de la structure de référence, dans la
 * transaction du test. Ses libellés portent le préfixe `zzLinkAi`.
 *
 * Lancement : dev/test package=financialYear file=ImportLink
 */
class ImportLinkTest extends \account\AccountingTest {

	const HEADER = "JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit";

	public function testEveryLineCarriesItsImport(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eImport = $this->createImport($eFinancialYear, [
				'ACH|Achats||20260310|6010000|Achats|||F1|20260310|zzLinkAi achat charge|100,00|0,00',
				'ACH|Achats||20260310|4456600|TVA déductible|||F1|20260310|zzLinkAi achat tva|20,00|0,00',
				'ACH|Achats||20260310|4010000|Fournisseurs|||F1|20260310|zzLinkAi achat tiers|0,00|120,00',
				'VEN|Ventes||20260415|4110000|Clients|||V1|20260415|zzLinkAi vente tiers|50,00|0,00',
				'VEN|Ventes||20260415|7010000|Ventes|||V1|20260415|zzLinkAi vente produit|0,00|50,00',
			]);

			$this->assertTrue(ImportLib::treatImport(\structure\StructureLib::getById(self::STRUCTURE), ImportLib::getById($eImport['id'])), $label.' : le fichier est écrit');

			$mOperation = fn() => \journal\Operation::model()
				->whereFinancialYear($eFinancialYear)
				->whereDescription('LIKE', 'zzLinkAi%');

			$this->assertEquals(5, $mOperation()->whereImport($eImport)->count(), $label.' : les cinq lignes du fichier portent leur import');
			$this->assertEquals(0, $mOperation()->whereImport(NULL)->count(), $label.' : aucune ligne importée n\'en est privée');
			$this->assertEquals(5, \journal\Operation::model()->whereImport($eImport)->count(), $label.' : aucune autre ligne ne porte cet import');

		});

	}

	/**
	 * Contrôle du contrôle : une ligne saisie dans le même exercice ne porte aucun import.
	 */
	public function testManualLineCarriesNoImport(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eOperation = \journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => '616',
			'accountLabel' => '61600000',
			'date' => '2026-03-10',
			'paymentDate' => NULL,
			'description' => 'zzLinkAi saisie',
			'document' => 'zzLinkAi',
			'amount' => 10.00,
			'type' => \journal\Operation::DEBIT,
			'vatRate' => 0,
		]);

		$this->assertTrue(\journal\OperationLib::getById($eOperation['id'])['import']->empty(), 'une saisie n\'a pas d\'import');

	}

	/** @param array<string> $lines lignes du fichier, sans l'en-tête */
	private function createImport(FinancialYear $eFinancialYear, array $lines): Import {

		// Pas de build() : le décor pose l'import tel que le dépôt l'écrit, avant sa lecture par la file.
		$eImport = new Import([
			'financialYear' => $eFinancialYear,
			'filename' => 'zzLinkAi.txt',
			'status' => Import::CREATED,
			'financialYearStatus' => NULL,
			'content' => self::HEADER."\n".implode("\n", $lines),
			'rules' => [],
			'warningOpening' => FALSE,
			'warningResume' => FALSE,
			'createdBy' => new \user\User(['id' => 1]),
		]);

		Import::model()->insert($eImport);

		return $eImport;

	}

	private function setRegime(FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): void {

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				FinancialYear::ACCOUNTING => FinancialYear::ACCRUAL,
				FinancialYear::CASH_RECEIPTS => FinancialYear::CASH,
			},
		]);

		// Sans build(), qui demanderait le reste des réglages de TVA : seul compte ici l'assujettissement
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

		FinancialYearLib::deleteCache($this->eStructure);

	}

}
?>
