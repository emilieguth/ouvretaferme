<?php
namespace journal;

/**
 * La date de la pièce justificative d'une écriture modifiée (`OperationLib::prepareOperations()`, `'update'`).
 *
 * La date de la pièce est celle qui figure sur la pièce, et à défaut la date d'enregistrement en comptabilité
 * (BOI-CF-IOR-60-40-20, § 190). Modifier une écriture la remplaçait par la date de l'écriture, même quand la pièce
 * ne changeait pas : la date de pièce d'une reprise de cabinet se perdait à la première correction, et une écriture
 * sans référence de pièce perdait la sienne. La date de l'écriture ne reste que le « à défaut » : une référence
 * nouvelle, ou une date jamais connue.
 *
 * Chaque cas joue une saisie du produit (lettre `w`) et une reprise de FEC (lettre `e`), dans les quatre régimes.
 *
 * Lancement : dev/test package=journal file=DocumentDateUpdate
 */
class DocumentDateUpdateTest extends \account\AccountingTest {

	private const CLASS_PURCHASE = '60611';

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas
		\user\ConnectionLib::setOnline(new \user\User(['id' => 1]));

		$_POST['journalCode'] = JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'];

	}

	/** La pièce ne change pas : sa date reste, même quand la date de l'écriture change. */
	public function testUnchangedDocumentKeepsItsDate(): void {

		$this->eachFinancialYearRegime(function(string $label, \financialYear\FinancialYear $eFinancialYear, bool $hasVat) {

			[$date, $dateLater, $documentDate] = $this->getDates($eFinancialYear);

			$eOperation = $this->createByEntry($eFinancialYear, 'TEST-PIECE', $date, $hasVat);

			$this->assertEquals([$date], $this->getDocumentDates($eOperation['hash']), $label.' : à la saisie, la pièce prend la date de l\'écriture');

			$cOperation = $this->update($eOperation, 'TEST-PIECE', $dateLater, $hasVat);

			$this->assertEquals([$date], $this->getDocumentDates($cOperation->first()['hash']), $label.' : saisie modifiée, la pièce garde sa date sur toutes les lignes du groupe');

			if($hasVat) {
				$this->assertTrue(Operation::model()->whereHash($cOperation->first()['hash'])->whereOperation('!=', NULL)->count() > 0, $label.' : la ligne de TVA, dérivée, est du groupe');
			}

			$eOperation = $this->createByImport($eFinancialYear, 'FA-CAB-007', $documentDate, $date);

			$cOperation = $this->update($eOperation, 'FA-CAB-007', $date, $hasVat);

			$this->assertEquals([$documentDate], $this->getDocumentDates($cOperation->first()['hash']), $label.' : reprise modifiée, la pièce garde la date du cabinet');

		});

	}

	/** Une référence nouvelle n'a pas de date connue : elle prend celle de l'écriture. */
	public function testNewDocumentTakesTheEntryDate(): void {

		$this->eachFinancialYearRegime(function(string $label, \financialYear\FinancialYear $eFinancialYear, bool $hasVat) {

			[$date, $dateLater, $documentDate] = $this->getDates($eFinancialYear);

			$eOperation = $this->createByEntry($eFinancialYear, 'TEST-PIECE', $date, $hasVat);

			$cOperation = $this->update($eOperation, 'TEST-AUTRE', $dateLater, $hasVat);

			$this->assertEquals([$dateLater], $this->getDocumentDates($cOperation->first()['hash']), $label.' : saisie, nouvelle référence');

			$eOperation = $this->createByImport($eFinancialYear, 'FA-CAB-007', $documentDate, $date);

			$cOperation = $this->update($eOperation, 'FA-CAB-008', $date, $hasVat);

			$this->assertEquals([$date], $this->getDocumentDates($cOperation->first()['hash']), $label.' : reprise, nouvelle référence');

		});

	}

	/** Une pièce dont la date n'a jamais été connue la reçoit à défaut, la date de l'écriture. */
	public function testUnknownDocumentDateTakesTheEntryDate(): void {

		$this->eachFinancialYearRegime(function(string $label, \financialYear\FinancialYear $eFinancialYear, bool $hasVat) {

			[$date] = $this->getDates($eFinancialYear);

			$eOperation = $this->createByImport($eFinancialYear, 'FA-CAB-009', NULL, $date);

			$cOperation = $this->update($eOperation, 'FA-CAB-009', $date, $hasVat);

			$this->assertEquals([$date], $this->getDocumentDates($cOperation->first()['hash']), $label);

		});

	}

	/** Une écriture sans référence de pièce garde la date de pièce qu'elle portait. */
	public function testNoDocumentKeepsItsDate(): void {

		$this->eachFinancialYearRegime(function(string $label, \financialYear\FinancialYear $eFinancialYear, bool $hasVat) {

			[$date, , $documentDate] = $this->getDates($eFinancialYear);

			$eOperation = $this->createByImport($eFinancialYear, NULL, $documentDate, $date);

			$cOperation = $this->update($eOperation, '', $date, $hasVat);

			$this->assertEquals([$documentDate], $this->getDocumentDates($cOperation->first()['hash']), $label);

		});

	}

	/** Retirer la référence de pièce ne retire pas la date de la pièce. */
	public function testRemovedDocumentKeepsItsDate(): void {

		$this->eachFinancialYearRegime(function(string $label, \financialYear\FinancialYear $eFinancialYear, bool $hasVat) {

			[$date, $dateLater, $documentDate] = $this->getDates($eFinancialYear);

			$eOperation = $this->createByEntry($eFinancialYear, 'TEST-PIECE', $date, $hasVat);

			$cOperation = $this->update($eOperation, '', $dateLater, $hasVat);

			$this->assertEquals([$date], $this->getDocumentDates($cOperation->first()['hash']), $label.' : saisie');

			$eOperation = $this->createByImport($eFinancialYear, 'FA-CAB-007', $documentDate, $date);

			$cOperation = $this->update($eOperation, '', $date, $hasVat);

			$this->assertEquals([$documentDate], $this->getDocumentDates($cOperation->first()['hash']), $label.' : reprise');

		});

	}

	/**
	 * Le groupe recréé, quand la modification ne peut pas réécrire ses lignes (`acceptUpdateInPlace()`, ici faute
	 * d'identifiant posté) : la pièce garde sa date, lue sur le groupe d'avant sa suppression.
	 */
	public function testRebuiltGroupKeepsTheDateOfItsDocument(): void {

		$this->eachFinancialYearRegime(function(string $label, \financialYear\FinancialYear $eFinancialYear, bool $hasVat) {

			[$date, , $documentDate] = $this->getDates($eFinancialYear);

			$eOperation = $this->createByImport($eFinancialYear, 'FA-CAB-007', $documentDate, $date);

			$input = $this->buildInput($eOperation, 'FA-CAB-007', $date, $hasVat);
			unset($input['id']);

			$cOperation = OperationLib::prepareOperations($this->eStructure, $input, 'update');

			$this->assertTrue($eOperation['hash'] !== $cOperation->first()['hash'], $label.' : le groupe est bien recréé');
			$this->assertEquals([$documentDate], $this->getDocumentDates($cOperation->first()['hash']), $label);

		});

	}

	/** Une ligne ajoutée sous la pièce du groupe prend la date de cette pièce : une pièce n'a qu'une date. */
	public function testAddedLineTakesTheDateOfItsDocument(): void {

		$this->eachFinancialYearRegime(function(string $label, \financialYear\FinancialYear $eFinancialYear, bool $hasVat) {

			[$date, , $documentDate] = $this->getDates($eFinancialYear);

			$eOperation = $this->createByImport($eFinancialYear, 'FA-CAB-007', $documentDate, $date);

			$input = $this->buildInput($eOperation, 'FA-CAB-007', $date, $hasVat);

			foreach(['date', 'accountNumber', 'accountLabel', 'description', 'document', 'thirdParty', 'type', 'amount', 'vatRate', 'vatValue'] as $property) {
				$input[$property][1] = $input[$property][0];
			}

			$cOperation = OperationLib::prepareOperations($this->eStructure, $input, 'update');

			$this->assertEquals([$documentDate], $this->getDocumentDates($cOperation->first()['hash']), $label);

		});

	}

	/** La création ne change pas : la pièce prend la date de l'écriture, et une écriture sans pièce n'a pas de date de pièce. */
	public function testCreationIsUnchanged(): void {

		$this->eachFinancialYearRegime(function(string $label, \financialYear\FinancialYear $eFinancialYear, bool $hasVat) {

			[$date] = $this->getDates($eFinancialYear);

			$eOperation = $this->createByEntry($eFinancialYear, 'TEST-PIECE', $date, $hasVat);
			$this->assertEquals([$date], $this->getDocumentDates($eOperation['hash']), $label.' : avec une pièce');

			$eOperation = $this->createByEntry($eFinancialYear, '', $date, $hasVat);
			$this->assertEquals([NULL], $this->getDocumentDates($eOperation['hash']), $label.' : sans pièce');

		});

	}

	/**
	 * Le régime se pose sur l'exercice 2026 de la structure de référence par une écriture directe : le cas éprouve la
	 * modification, pas les contrôles croisés du changement de régime que `FinancialYearLib::update()` ferait tourner.
	 */
	private function eachFinancialYearRegime(\Closure $scenario): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->assertTrue($eFinancialYear->acceptAdd(), 'décor : 2026 est ouvert');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear, $scenario) {

			\financialYear\FinancialYear::model()
				->whereId($eFinancialYear['id'])
				->update([
					'accountingMode' => $accountingMode,
					'accountingType' => match($accountingMode) {
						\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
						\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
					},
				]);

			// Sans build() : le cas pose l'assujettissement, que le formulaire de la configuration n'a pas à valider ici
			\structure\Configuration::model()
				->whereStructure($this->eStructure)
				->update(['hasVat' => $hasVat]);

			\financialYear\FinancialYearLib::deleteCache($this->eStructure);

			$scenario($accountingMode.($hasVat ? ', assujettie' : ', non assujettie'), \financialYear\FinancialYearLib::getById($eFinancialYear['id']), $hasVat);

		});

	}

	/** La date de l'écriture, une date plus tardive dans le même exercice, et une date de pièce antérieure aux deux. */
	private function getDates(\financialYear\FinancialYear $eFinancialYear): array {

		$start = strtotime($eFinancialYear['startDate']);

		return [
			date('Y-m-d', strtotime('+ 14 days', $start)),
			date('Y-m-d', strtotime('+ 20 days', $start)),
			date('Y-m-d', strtotime('+ 11 days', $start)),
		];

	}

	/** Une saisie par le chemin du formulaire, qui dérive la TVA quand la structure est assujettie. */
	private function createByEntry(\financialYear\FinancialYear $eFinancialYear, string $document, string $date, bool $hasVat): Operation {

		$cOperation = OperationLib::prepareOperations($this->eStructure, [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $date],
			'accountNumber' => [0 => self::CLASS_PURCHASE],
			'accountLabel' => [0 => \account\AccountLabelLib::pad(self::CLASS_PURCHASE)],
			'description' => [0 => 'TEST date de pièce'],
			'document' => [0 => $document],
			'thirdParty' => [0 => ''],
			'type' => [0 => Operation::DEBIT],
			'amount' => [0 => 100.00],
			'vatRate' => [0 => $hasVat ? 20.0 : 0.0],
			'vatValue' => [0 => $hasVat ? 20.0 : 0.0],
		]);

		if($cOperation->empty()) {
			throw new \Exception('La saisie de référence a échoué');
		}

		return OperationLib::getById($cOperation->first()['id']);

	}

	/**
	 * Une ligne reprise d'un FEC, telle que l'import l'écrit (`accounting/financialYear/lib/Import.l.php`) : lettre `e`,
	 * sans numéro, PieceDate distincte de la date d'écriture.
	 */
	private function createByImport(\financialYear\FinancialYear $eFinancialYear, ?string $document, ?string $documentDate, string $date): Operation {

		// Sans build() : l'import écrit lui aussi ses lignes sans formulaire, et le cas veut une date de pièce que la saisie ne pose pas
		$eOperation = new Operation([
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_FEC_IMPORT),
			'financialYear' => $eFinancialYear,
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD),
			'accountNumber' => self::CLASS_PURCHASE,
			'accountLabel' => \account\AccountLabelLib::pad(self::CLASS_PURCHASE),
			'date' => $date,
			'description' => 'TEST reprise',
			'document' => $document,
			'documentDate' => $documentDate,
			'amount' => 100.00,
			'type' => Operation::DEBIT,
		]);

		OperationLib::create($eOperation);

		return OperationLib::getById($eOperation['id']);

	}

	/** Le POST du formulaire de modification : il ne poste jamais la date de pièce. */
	private function buildInput(Operation $eOperation, string $document, string $date, bool $hasVat): array {

		return [
			'hash' => $eOperation['hash'],
			'financialYear' => $eOperation['financialYear']['id'],
			'id' => [0 => $eOperation['id']],
			'date' => [0 => $date],
			'accountNumber' => [0 => $eOperation['accountNumber']],
			'accountLabel' => [0 => $eOperation['accountLabel']],
			'description' => [0 => $eOperation['description']],
			'document' => [0 => $document],
			'thirdParty' => [0 => ''],
			'type' => [0 => $eOperation['type']],
			'amount' => [0 => (float)$eOperation['amount']],
			'vatRate' => [0 => $hasVat ? 20.0 : 0.0],
			'vatValue' => [0 => $hasVat ? 20.0 : 0.0],
		];

	}

	private function update(Operation $eOperation, string $document, string $date, bool $hasVat): \Collection {

		$cOperation = OperationLib::prepareOperations($this->eStructure, $this->buildInput($eOperation, $document, $date, $hasVat), 'update');

		if($cOperation->empty()) {
			throw new \Exception('La modification a échoué');
		}

		return $cOperation;

	}

	/** Les dates de pièce distinctes des lignes du groupe, dérivées comprises. */
	private function getDocumentDates(string $hash): array {

		$dates = [];

		foreach(Operation::model()->select(['documentDate'])->whereHash($hash)->getCollection() as $eOperation) {
			$dates[] = $eOperation['documentDate'];
		}

		return array_values(array_unique($dates, SORT_REGULAR));

	}

}
?>
