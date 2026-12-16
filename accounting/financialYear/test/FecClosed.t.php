<?php
namespace financialYear;

/**
 * Le FEC d'un exercice clos, tel que les deux générateurs le produisent, passe le vérificateur de
 * OTF (`preaccounting\FecCheckLib::check()`) sans erreur. LPF, art. A47 A-1, VII, 1° : les écritures
 * de l'exercice, « après opérations d'inventaire », chacune avec son numéro sur une séquence continue
 * et sa date de validation. Relevé par lecture le 13/10/2026 (inventaire de conformité, B5) : le
 * vérificateur n'était éprouvé que sur des fichiers écrits à la main.
 *
 * Deux générateurs : l'export de l'écran (`FecLib::generate()`) et l'archive de clôture
 * (`ArchiveDocumentLib::generate()`, type FEC). Le livre des recettes n'a ni l'un ni l'autre : sa
 * saisie admet un achat ou une vente sans contrepartie, le fichier ne s'équilibrerait pas, et l'écran
 * comme la clôture le refusent (`fec.p.php`, `ClosingLib::closeFinancialYear()`).
 *
 * Sur F1, exercice 2026 ouvert. L'exercice prend l'état que lui laisse la clôture, écritures
 * numérotées et validées par `OperationLib::setNumbers()`, sans le reste de la clôture (amortissements,
 * documents, archives) que le FEC ne lit pas.
 *
 * Exercice resté ouvert, l'export de l'écran garde les écritures non validées mais laisse leur ValidDate
 * vide : il y portait leur date d'écriture, et le fichier se lisait comme celui d'un exercice validé.
 *
 * Lancement : dev/test package=financialYear file=FecClosed
 */
class FecClosedTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	public function testClosedFinancialYearFecPassesTheCheck(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				return;
			}

			$label = $hasVat ? 'assujettie' : 'non assujettie';

			// Huit lignes, dont les deux lignes de TVA que la structure non assujettie n'a pas
			$lines = $hasVat ? 8 : 6;

			$eFinancialYear = $this->closeWithEntries($hasVat);

			$operations = FecLib::generate($eFinancialYear);
			$this->assertFec($eFinancialYear, FecLib::formatFecData($operations), $lines, $label.', export de l\'écran');

			$eArchiveDocument = new ArchiveDocument([
				'type' => ArchiveSetting::FEC,
				'archive' => new Archive([
					'financialYear' => $eFinancialYear,
					'from' => $eFinancialYear['startDate'],
					'to' => $eFinancialYear['endDate'],
				]),
			]);

			// L'archive se range en CSV, que l'administration ne reçoit pas : c'est l'export de l'écran qui lui est
			// transmis, et l'avertissement du vérificateur dit précisément cela
			$this->assertFec($eFinancialYear, ArchiveDocumentLib::generate($eArchiveDocument), $lines, $label.', archive de clôture', ['format.csv']);

		});

	}

	public function testOpenFinancialYearLeavesValidDateBlank(): void {

		$eFinancialYear = $this->prepareEntries(TRUE);

		$operations = FecLib::generate($eFinancialYear);
		$header = array_shift($operations);
		$column = array_search('ValidDate', $header);

		$this->assertEquals(8, count($operations), 'les écritures non validées restent dans l\'export');
		$this->assertEquals([''], array_values(array_unique(array_column($operations, $column))), 'sans date de validation');

	}

	/**
	 * Une écriture désigne une seule pièce. Sans numéro de pièce, ses trois lignes sortaient chacune avec
	 * leur propre identifiant (relevé sur des achats de papeterie, revue des justificatifs du 20/10) : elles
	 * portent celui de leur première ligne, puis celui de la suivante quand la première est retirée. Une
	 * ligne sans pièce dans un groupe qui en porte une prend la pièce du groupe.
	 */
	public function testEntryWithoutDocumentHasOnePieceRef(): void {

		$eFinancialYear = $this->prepareEntries(TRUE);

		$mOperation = new \journal\OperationModel()
			->whereFinancialYear($eFinancialYear)
			->whereDate('2026-03-05');

		$cOperation = (clone $mOperation)
			->select(['id', 'hash'])
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

		$ids = $cOperation->getIds();

		$this->assertEquals(3, count($ids), 'l\'achat a trois lignes');

		// Une seule ligne sans pièce, comme la laisse la modification rapide de sa pièce
		$eOperation = $cOperation[$ids[2]];
		$eOperation['document'] = NULL;

		\journal\OperationLib::update($eOperation, ['document']);

		$this->assertEquals(['FECAI-2026-03-05'], $this->getPieceRefs($eFinancialYear), 'la ligne sans pièce prend celle de son groupe');

		\journal\OperationLib::updateByHash($cOperation, ['document'], ['document' => '']);

		$this->assertEquals(['OTF-'.$ids[0]], $this->getPieceRefs($eFinancialYear), 'les trois lignes portent la même pièce, l\'identifiant de la première');

		// Sans OperationLib : une ligne se retire par la modification de l'écriture, qui demande le formulaire
		// entier, et le FEC n'en lit que le résultat, une ligne en moins dans le groupe
		\journal\Operation::model()
			->whereId($ids[0])
			->delete();

		$this->assertEquals(['OTF-'.$ids[1]], $this->getPieceRefs($eFinancialYear), 'sans sa première ligne, l\'écriture porte l\'identifiant de la suivante');

	}

	/**
	 * L'archive de clôture désigne la pièce de chaque écriture par la même règle que l'export de l'écran
	 * (`FecLib::getPieceRefs()`) : elle écrivait le numéro de pièce tel quel, et une écriture sans pièce y
	 * sortait une PieceRef vide, que le texte n'admet pas (LPF, art. A47 A-1, VII, 1°, LEGIARTI000027804775 :
	 * la référence de la pièce justificative n'est pas « à blanc si non utilisé »).
	 */
	public function testArchiveHasTheScreenPieceRef(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			// Le livre des recettes n'a pas de FEC (en-tête de la classe)
			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				return;
			}

			$label = $hasVat ? 'assujettie' : 'non assujettie';

			$eFinancialYear = $this->prepareEntries($hasVat);

			$cOperation = new \journal\OperationModel()
				->select(['id', 'hash'])
				->whereFinancialYear($eFinancialYear)
				->whereDate('2026-03-05')
				->sort(['id' => SORT_ASC])
				->getCollection(index: 'id');

			$ids = $cOperation->getIds();

			$eOperation = $cOperation->last();
			$eOperation['document'] = NULL;

			\journal\OperationLib::update($eOperation, ['document']);

			$this->assertEquals(['FECAI-2026-03-05'], $this->getArchivePieceRefs($eFinancialYear, '20260305'), $label.', la ligne sans pièce prend celle de son groupe dans l\'archive');
			$this->assertEquals($this->getPieceRefs($eFinancialYear), $this->getArchivePieceRefs($eFinancialYear, '20260305'), $label.', la même pièce que l\'écran');

			\journal\OperationLib::updateByHash($cOperation, ['document'], ['document' => '']);

			$this->assertEquals(['OTF-'.$ids[0]], $this->getArchivePieceRefs($eFinancialYear, '20260305'), $label.', sans pièce, les lignes portent l\'identifiant de la première dans l\'archive');
			$this->assertEquals($this->getPieceRefs($eFinancialYear), $this->getArchivePieceRefs($eFinancialYear, '20260305'), $label.', le même identifiant qu\'à l\'écran');

		});

	}

	/**
	 * Une écriture dont toutes les lignes sont à zéro ne sort pas à l'écran, mais l'archive la garde : elle y
	 * prend la PieceRef de sa première ligne. Le parc en porte, 13 lignes relevées en dev le 21/10/2026.
	 */
	public function testArchiveGivesAPieceRefToAnEntryOfZeroLines(): void {

		$eFinancialYear = $this->prepareEntries(TRUE);

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$ids = [];

		foreach([\journal\Operation::DEBIT, \journal\Operation::CREDIT] as $type) {

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'date' => '2026-03-12',
				'accountNumber' => '512',
				'accountLabel' => \account\AccountLabelLib::pad('512'),
				'journalCode' => \journal\JournalCodeLib::askByCode('OD'),
				'hash' => $hash,
				'document' => NULL,
				'documentDate' => '2026-03-12',
				'description' => 'Écriture à zéro de FecClosed',
				'type' => $type,
				'amount' => 0.0,
			]);

			// Sans OperationLib, comme createEntry() : le cas pose l'état que le parc porte, pas une saisie
			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

			$ids[] = $eOperation['id'];

		}

		$this->assertEquals(['OTF-'.min($ids)], $this->getArchivePieceRefs($eFinancialYear, '20260312'), 'les deux lignes à zéro portent l\'identifiant de la première');

	}

	/**
	 * La pièce d'un groupe ne dépend pas de l'ordre de lecture : une écriture qui porte deux pièces garde
	 * celle de sa plus petite ligne qui en porte une, que l'appelant la lise par identifiant ou non (l'écran
	 * et l'archive lisent par date, et une écriture peut porter des lignes à plusieurs dates).
	 */
	public function testPieceRefsDoNotDependOnTheReadingOrder(): void {

		$operations = [
			new \journal\Operation(['id' => 11, 'hash' => 'a', 'document' => NULL, 'amount' => 10.0]),
			new \journal\Operation(['id' => 12, 'hash' => 'a', 'document' => 'FACT-2', 'amount' => 10.0]),
			new \journal\Operation(['id' => 13, 'hash' => 'a', 'document' => 'FACT-3', 'amount' => 0.0]),
			new \journal\Operation(['id' => 14, 'hash' => 'a', 'document' => 'FACT-1', 'amount' => 20.0]),
			new \journal\Operation(['id' => 21, 'hash' => 'b', 'document' => '', 'amount' => 0.0]),
			new \journal\Operation(['id' => 20, 'hash' => 'b', 'document' => NULL, 'amount' => 0.0]),
		];

		$expected = ['a' => 'FACT-2', 'b' => 'OTF-20'];

		foreach(['lu dans un ordre' => $operations, 'lu dans l\'ordre inverse' => array_reverse($operations)] as $label => $read) {

			// L'ordre des écritures dans le tableau rendu suit la lecture, et le FEC ne le lit que par sa clé
			$pieces = FecLib::getPieceRefs(new \Collection($read));
			ksort($pieces);

			$this->assertEquals($expected, $pieces, $label);

		}

	}

	/**
	 * Les PieceRef distinctes des lignes de l'archive de clôture datées de $date (format Ymd).
	 */
	private function getArchivePieceRefs(FinancialYear $eFinancialYear, string $date): array {

		$eArchiveDocument = new ArchiveDocument([
			'type' => ArchiveSetting::FEC,
			'archive' => new Archive([
				'financialYear' => $eFinancialYear,
				'from' => $eFinancialYear['startDate'],
				'to' => $eFinancialYear['endDate'],
			]),
		]);

		$lines = array_map(fn(string $line) => str_getcsv($line, ';', escape: ''), explode("\n", ArchiveDocumentLib::generate($eArchiveDocument)));
		$header = array_shift($lines);

		$pieces = [];

		foreach($lines as $line) {

			if($line[array_search('EcritureDate', $header)] === $date) {
				$pieces[] = $line[array_search('PieceRef', $header)];
			}

		}

		return array_values(array_unique($pieces));

	}

	/**
	 * Les PieceRef distinctes de l'achat de `prepareEntries()` dans l'export de l'écran, seule écriture du 5 mars.
	 */
	private function getPieceRefs(FinancialYear $eFinancialYear): array {

		$operations = FecLib::generate($eFinancialYear);
		$header = array_shift($operations);

		$pieces = [];

		foreach($operations as $operation) {

			if($operation[array_search('EcritureDate', $header)] === '20260305') {
				$pieces[] = (string)$operation[array_search('PieceRef', $header)];
			}

		}

		return array_values(array_unique($pieces));

	}

	/**
	 * Les écritures de `prepareEntries()`, puis la numérotation de la clôture.
	 */
	private function closeWithEntries(bool $hasVat): FinancialYear {

		$eFinancialYear = $this->prepareEntries($hasVat);

		\journal\OperationLib::setNumbers($eFinancialYear);

		FinancialYear::model()->update($eFinancialYear, ['status' => FinancialYear::CLOSE]);
		FinancialYearLib::deleteCache($this->eStructure);

		return FinancialYearLib::getById($eFinancialYear['id']);

	}

	/**
	 * L'exercice ouvert en comptabilité d'engagement, avec une vente encaissée et un achat, ni numérotés
	 * ni validés. Les écritures d'un cas précédent sont retirées d'abord, pour que chaque cas lise ce qu'il
	 * a posé.
	 */
	private function prepareEntries(bool $hasVat): FinancialYear {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue ou le statut d'un exercice
		// qui porte des écritures, et la clôture complète régénère des documents que le FEC ne lit pas
		FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => FinancialYear::ACCOUNTING,
			'accountingType' => FinancialYear::ACCRUAL,
			'status' => FinancialYear::OPEN,
		]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		FinancialYearLib::deleteCache($this->eStructure);

		// Sans OperationLib : aucune Lib ne supprime une écriture numérotée, et le cas précédent les a numérotées
		\journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->delete();

		$vat = $hasVat ? 20.0 : 0.0;

		$this->createEntry($eFinancialYear, '2026-03-02', 'VEN', [
			['411', \journal\Operation::DEBIT, 100.0 + $vat],
			['706', \journal\Operation::CREDIT, 100.0],
			['44571', \journal\Operation::CREDIT, $vat],
		]);

		$this->createEntry($eFinancialYear, '2026-03-09', 'OD', [
			['512', \journal\Operation::DEBIT, 100.0 + $vat],
			['411', \journal\Operation::CREDIT, 100.0 + $vat],
		]);

		$this->createEntry($eFinancialYear, '2026-03-05', 'ACH', [
			['601', \journal\Operation::DEBIT, 50.0],
			['44566', \journal\Operation::DEBIT, $vat / 2],
			['401', \journal\Operation::CREDIT, 50.0 + $vat / 2],
		]);

		return FinancialYearLib::getById($eFinancialYear['id']);

	}

	/**
	 * Une écriture posée par le modèle, comme `journal\MicroBookFixtureTest::createOperation()` : le FEC ne
	 * lit que les écritures, et une saisie par l'écran demanderait des pièces que le cas n'éprouve pas.
	 * Une ligne de TVA à zéro n'est pas posée, la structure non assujettie n'en ayant pas.
	 */
	private function createEntry(FinancialYear $eFinancialYear, string $date, string $journalCode, array $lines): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$eJournalCode = \journal\JournalCodeLib::askByCode($journalCode);

		foreach($lines as [$class, $type, $amount]) {

			if($amount === 0.0) {
				continue;
			}

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'date' => $date,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'journalCode' => $eJournalCode,
				'hash' => $hash,
				'document' => 'FECAI-'.$date,
				'documentDate' => $date,
				'description' => 'Écriture de FecClosed',
				'type' => $type,
				'amount' => $amount,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	private function assertFec(FinancialYear $eFinancialYear, string $content, int $lines, string $label, array $codesAccepted = []): void {

		$siret = \structure\Structure::model()
			->select('siret')
			->whereId($this->eStructure)
			->getValue('siret');

		$siren = substr($siret, 0, 9);
		$filename = sys_get_temp_dir().'/'.$siren.'FEC'.str_replace('-', '', $eFinancialYear['endDate']).'.txt';

		file_put_contents($filename, $content);

		$result = \preaccounting\FecCheckLib::check($filename, blancsAdmis: \preaccounting\FecCheckLib::acceptBlankFields($eFinancialYear));

		unlink($filename);

		$this->assertFalse(isset($result['fatal']), $label.' : le fichier se lit ('.($result['fatal'] ?? '').')');

		if(isset($result['fatal'])) {
			return;
		}

		$this->assertEquals($lines, $result['nbLignes'], $label.' : une ligne par ligne d\'écriture');

		$anomalies = array_map(fn($anomaly) => $anomaly['severite'].' '.$anomaly['message'], array_diff_key($result['anomalies'], array_flip($codesAccepted)));

		$this->assertEquals([], $anomalies, $label.' : aucune anomalie');

	}

}
?>
