<?php
namespace financialYear;

/**
 * Le nom d'un numéro de tiers dans le FEC et le plan comptable archivé (décidé le 2026-11-08). Le FEC
 * porte le numéro du tiers en CompteNum et son nom en CompteLib, CompAuxNum et CompAuxLib vides : un
 * libellé propre à une subdivision ne se remplace pas par le libellé générique du collectif
 * (BOI-CF-IOR-60-40-20, § 150). Le nom est celui de la fiche qui porte le numéro, sinon celui du tiers
 * quand les lignes du numéro n'en portent qu'un, sinon le libellé du collectif. Le plan comptable
 * archivé liste les numéros mouvementés dans l'exercice, avec ce même nom.
 *
 * Les trois sorties, l'export de l'écran, le FEC archivé et le plan archivé, se lisent sur le même
 * décor. Au livre des recettes, l'exercice n'a ni FEC ni plan archivé (`ArchiveSetting::CASH_RECEIPTS_TYPES`).
 *
 * Lancement : dev/test package=financialYear file=ThirdPartyAccountName
 */
class ThirdPartyAccountNameTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	public function testThirdPartyAccountsCarryTheThirdPartyName(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$eFinancialYear = $this->prepareFinancialYear($accountingMode, $hasVat);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {

				$this->assertEquals(
					[FALSE, FALSE],
					[$eFinancialYear->acceptArchive(ArchiveSetting::FEC), $eFinancialYear->acceptArchive(ArchiveSetting::ACCOUNTING_PLAN)],
					$label.' : ni FEC ni plan archivés au livre des recettes'
				);

				return;

			}

			$decor = $this->prepareDecor($eFinancialYear);

			$receivable = $this->getAccountDescription($eFinancialYear, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);
			$supplier = $this->getAccountDescription($eFinancialYear, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS);

			$expected = [
				$decor['accountFiche'] => $decor['nameFiche'],
				$decor['accountOne'] => $decor['nameOther'],
				$decor['accountTwo'] => $receivable,
				$decor['accountNone'] => $supplier,
				\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS) => $receivable,
			];

			$this->assertEquals($expected, $this->getScreenNames($eFinancialYear, array_keys($expected)), $label.' : l\'export de l\'écran');
			$this->assertEquals($expected, $this->getArchiveNames($eFinancialYear, array_keys($expected)), $label.' : le FEC archivé');

			$this->assertEquals(
				[
					$decor['accountNone'] => $supplier,
					$decor['accountTwo'] => $receivable,
					$decor['accountFiche'] => $decor['nameFiche'],
					$decor['accountOne'] => $decor['nameOther'],
				],
				$this->getPlanThirdPartyLines($eFinancialYear),
				$label.' : le plan archivé liste les numéros mouvementés, triés, avec leur nom, et pas le numéro de fiche que rien ne mouvemente'
			);

		});

	}

	/**
	 * Une archive manuelle couvre la période que son formulaire demande (`ArchiveUi`, « Début des données à
	 * archiver ») : son FEC, passé par le générateur de l'export, garde ces bornes.
	 */
	public function testManualArchiveFecKeepsItsPeriod(): void {

		$eFinancialYear = $this->prepareFinancialYear(FinancialYear::ACCOUNTING, TRUE);

		$this->createEntry($eFinancialYear, 'OD', [
			['601', \account\AccountLabelLib::pad('601'), \journal\Operation::DEBIT, 15.0, new \thirdParty\ThirdParty()],
			['512', \account\AccountLabelLib::pad('512'), \journal\Operation::CREDIT, 15.0, new \thirdParty\ThirdParty()],
		], '2026-05-04');

		$this->createEntry($eFinancialYear, 'OD', [
			['601', \account\AccountLabelLib::pad('601'), \journal\Operation::DEBIT, 10.0, new \thirdParty\ThirdParty()],
			['512', \account\AccountLabelLib::pad('512'), \journal\Operation::CREDIT, 10.0, new \thirdParty\ThirdParty()],
		]);

		$lines = $this->generateArchive($eFinancialYear, ArchiveSetting::FEC, '2026-03-01', '2026-03-31');
		$header = array_shift($lines);

		$this->assertEquals(['20260302'], array_values(array_unique(array_column($lines, array_search('EcritureDate', $header)))), 'seule l\'écriture de mars entre dans l\'archive de mars');
		$this->assertEquals(2, count($this->generateArchive($eFinancialYear, ArchiveSetting::FEC)) - 1 - count($lines), 'celle de mai entre dans l\'archive de l\'exercice');

	}

	/**
	 * L'exercice 2026 dans le régime demandé, vidé de ses écritures, dans la transaction du test.
	 */
	private function prepareFinancialYear(string $accountingMode, bool $hasVat): FinancialYear {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => FinancialYear::ACCRUAL,
		]);

		// Sans build() : `eachRegime()` fait passer le même exercice par chaque assujettissement, et ce que le cas
		// lit, le nom des numéros de tiers, ne dépend pas de la valeur que le réglage de TVA vérifierait
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		FinancialYearLib::deleteCache($this->eStructure);

		// Sans OperationLib : aucune Lib ne supprime une écriture numérotée, et le décor veut lire ce qu'il pose seul
		\journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->delete();

		return FinancialYearLib::getById($eFinancialYear['id']);

	}

	/**
	 * Trois tiers et cinq numéros mouvementés : un numéro de fiche, dont les lignes portent pourtant un
	 * autre tiers ; un numéro sans fiche à un seul tiers ; un à deux tiers ; un au 401 sans tiers ; et le
	 * collectif lui-même. Un second numéro de fiche n'est mouvementé par rien.
	 */
	private function prepareDecor(FinancialYear $eFinancialYear): array {

		$suffix = strtoupper(substr(uniqid(), -5));

		$eThirdPartyFiche = $this->createThirdParty('Fiche '.$suffix, customerAccountNumber: 'F'.substr($suffix, 1), supplierAccountNumber: 'M'.substr($suffix, 1));
		$eThirdPartyOther = $this->createThirdParty('Autre '.$suffix);
		$eThirdPartyThird = $this->createThirdParty('Troisième '.$suffix);

		$receivable = \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS;
		$supplier = \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS;

		$decor = [
			'nameFiche' => $eThirdPartyFiche['name'],
			'nameOther' => $eThirdPartyOther['name'],
			'accountFiche' => $eThirdPartyFiche['customerAccountNumber'],
			'accountOne' => $receivable.'U'.substr($suffix, 1),
			'accountTwo' => $receivable.'D'.substr($suffix, 1),
			'accountNone' => $supplier.'S'.substr($suffix, 1),
		];

		$collective = \account\AccountLabelLib::pad($receivable);

		$this->createEntry($eFinancialYear, 'VEN', [
			[$receivable, $decor['accountFiche'], \journal\Operation::DEBIT, 100.0, $eThirdPartyOther],
			[$receivable, $decor['accountOne'], \journal\Operation::DEBIT, 50.0, $eThirdPartyOther],
			[$receivable, $decor['accountTwo'], \journal\Operation::DEBIT, 30.0, $eThirdPartyOther],
			[$receivable, $decor['accountTwo'], \journal\Operation::DEBIT, 20.0, $eThirdPartyThird],
			[$receivable, $collective, \journal\Operation::DEBIT, 10.0, new \thirdParty\ThirdParty()],
			['706', \account\AccountLabelLib::pad('706'), \journal\Operation::CREDIT, 210.0, new \thirdParty\ThirdParty()],
		]);

		$this->createEntry($eFinancialYear, 'ACH', [
			['601', \account\AccountLabelLib::pad('601'), \journal\Operation::DEBIT, 40.0, new \thirdParty\ThirdParty()],
			[$supplier, $decor['accountNone'], \journal\Operation::CREDIT, 40.0, new \thirdParty\ThirdParty()],
		]);

		return $decor;

	}

	/** Un tiers posé par build(), comme le formulaire de la fiche, ses numéros en suffixe du collectif. */
	private function createThirdParty(string $name, ?string $customerAccountNumber = NULL, ?string $supplierAccountNumber = NULL): \thirdParty\ThirdParty {

		$properties = ['name'];
		$input = ['name' => $name];

		if($customerAccountNumber !== NULL) {
			$properties[] = 'customerAccountNumber';
			$input['customerAccountNumber'] = $customerAccountNumber;
		}

		if($supplierAccountNumber !== NULL) {
			$properties[] = 'supplierAccountNumber';
			$input['supplierAccountNumber'] = $supplierAccountNumber;
		}

		$fw = new \FailWatch();

		$eThirdParty = new \thirdParty\ThirdParty();
		$eThirdParty->build($properties, $input, new \PropertyList('create'));

		$this->assertEquals(TRUE, $fw->ok(), 'le tiers '.$name.' passe build()');

		\thirdParty\ThirdPartyLib::create($eThirdParty, match: FALSE);

		return $eThirdParty;

	}

	/**
	 * Une écriture passée par la saisie (`OperationLib::prepareOperations()`, comme `journal/page/operation.p.php`),
	 * qui admet sans fiche un numéro de tiers de huit caractères (`Operation::accountLabel.pad`).
	 */
	private function createEntry(FinancialYear $eFinancialYear, string $journalCode, array $lines, string $date = '2026-03-02'): void {

		$eJournalCode = \journal\JournalCodeLib::askByCode($journalCode);

		$input = [
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => $eJournalCode['id'],
		];

		foreach($lines as $index => [$class, $accountLabel, $type, $amount, $eThirdParty]) {
			$input['date'][$index] = $date;
			$input['accountNumber'][$index] = $class;
			$input['accountLabel'][$index] = $accountLabel;
			$input['description'][$index] = 'Écriture de ThirdPartyAccountName';
			$input['document'][$index] = 'TPAN-'.$journalCode;
			$input['thirdParty'][$index] = $eThirdParty->empty() ? NULL : $eThirdParty['id'];
			$input['type'][$index] = $type;
			$input['amount'][$index] = $amount;
			$input['vatRate'][$index] = 0;
			$input['vatValue'][$index] = 0;
			$input['vatRule'][$index] = NULL;
		}

		$fw = new \FailWatch();

		\journal\OperationLib::prepareOperations($this->eStructure, $input, 'create');

		$this->assertEquals(TRUE, $fw->ok(), 'l\'écriture '.$journalCode.' du '.$date.' passe la saisie : '.json_encode($fw->get()));

	}

	private function getAccountDescription(FinancialYear $eFinancialYear, string $class): string {

		return \account\Account::model()
			->select('description')
			->whereFinancialYear($eFinancialYear)
			->whereClass($class)
			->getValue('description');

	}

	/** CompteLib par CompteNum, dans l'export de l'écran, pour ces numéros. */
	private function getScreenNames(FinancialYear $eFinancialYear, array $accountLabels): array {

		$operations = FecLib::generate($eFinancialYear);
		$header = array_shift($operations);

		return $this->extractNames($header, $operations, $accountLabels);

	}

	/** CompteLib par CompteNum, dans le FEC archivé, pour ces numéros. */
	private function getArchiveNames(FinancialYear $eFinancialYear, array $accountLabels): array {

		$lines = $this->generateArchive($eFinancialYear, ArchiveSetting::FEC);
		$header = array_shift($lines);

		$this->assertEquals('', implode('', array_merge(array_column($lines, array_search('CompAuxNum', $header)), array_column($lines, array_search('CompAuxLib', $header)))), 'le FEC archivé laisse CompAuxNum et CompAuxLib vides');

		return $this->extractNames($header, $lines, $accountLabels);

	}

	private function extractNames(array $header, array $lines, array $accountLabels): array {

		$names = array_fill_keys($accountLabels, NULL);

		foreach($lines as $line) {

			$accountLabel = (string)$line[array_search('CompteNum', $header)];

			if(array_key_exists($accountLabel, $names)) {
				$names[$accountLabel] = $line[array_search('CompteLib', $header)];
			}

		}

		return $names;

	}

	/** Les lignes du plan archivé qui ne sont pas des comptes du plan : numéro et libellé, dans leur ordre. */
	private function getPlanThirdPartyLines(FinancialYear $eFinancialYear): array {

		$lines = $this->generateArchive($eFinancialYear, ArchiveSetting::ACCOUNTING_PLAN);
		array_shift($lines);

		$classes = \account\Account::model()
			->whereFinancialYear($eFinancialYear)
			->getColumn('class');

		$names = [];

		foreach($lines as $line) {

			if(in_array($line[0], $classes, TRUE) === FALSE) {
				$names[$line[0]] = $line[1];
			}

		}

		return $names;

	}

	private function generateArchive(FinancialYear $eFinancialYear, string $type, ?string $from = NULL, ?string $to = NULL): array {

		$eArchiveDocument = new ArchiveDocument([
			'type' => $type,
			'archive' => new Archive([
				'financialYear' => $eFinancialYear,
				'from' => $from ?? $eFinancialYear['startDate'],
				'to' => $to ?? $eFinancialYear['endDate'],
			]),
		]);

		// Lu par fgetcsv() et non ligne à ligne : un libellé du plan peut porter un retour à la ligne entre guillemets
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, ArchiveDocumentLib::generate($eArchiveDocument));
		rewind($stream);

		$lines = [];

		while(($line = fgetcsv($stream, separator: ';', escape: '')) !== FALSE) {
			$lines[] = $line;
		}

		fclose($stream);

		return $lines;

	}

}
?>
