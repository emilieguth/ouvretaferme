<?php
namespace financialYear;

/**
 * Le CompteLib du FEC d'un exercice est lu dans le plan de cet exercice. Il était lu dans le plan du dernier
 * exercice ouvert : un exercice clos après l'ouverture du suivant levait « Undefined array key "description" »
 * sur chaque compte que le plan suivant ne porte plus, et sa clôture échouait (relevé en production le 18/11
 * sur trois à-nouveaux d'une structure).
 *
 * Un compte absent du plan de son exercice, qu'un report d'à-nouveaux a recopié de l'exercice précédent,
 * prend le libellé que la structure lui a donné dans un autre exercice, puis celui du plan générique, puis
 * celui de son compte parent le plus proche. Le collectif d'un numéro de tiers suit la même règle.
 *
 * Sur F1, dont 2026 et 2027 sont ouverts : 2027 est le dernier exercice ouvert.
 *
 * Lancement : dev/test package=financialYear file=FecAccountName
 */
class FecAccountNameTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	/** Un compte du plan de 2026 que le test retire du plan de 2027. */
	private const CLASS_REMOVED_LATER = '6068';

	/** Un compte qu'aucun plan ne porte, sous le 4551 du plan de l'exercice. */
	private const CLASS_OUTSIDE_PLAN = '4551099';

	/** Un compte que le test ajoute au plan de 2025 seulement. */
	private const CLASS_IN_ANOTHER_PLAN = '4551098';

	/** Un numéro de fournisseur sans tiers, dont le collectif n'est dans aucun plan, sous le 401. */
	private const ACCOUNT_LABEL_SUPPLIER = '40199999';
	private const CLASS_SUPPLIER_OUTSIDE_PLAN = '4019';

	public function testAccountNameIsReadInThePlanOfTheExportedFinancialYear(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYearLast = $this->financialYearByYear('2027');

		$this->assertTrue(FinancialYearLib::getLastOpen()->is($eFinancialYearLast), 'le dernier exercice ouvert est 2027');

		$this->assertTrue(\account\AccountLib::askByClass(self::CLASS_REMOVED_LATER, $eFinancialYear)->notEmpty(), 'le plan de 2026 porte le '.self::CLASS_REMOVED_LATER);

		// Sans build() : le décor isole un compte que le plan de 2027 n'a plus
		\account\Account::model()
			->whereFinancialYear($eFinancialYear)
			->whereClass(self::CLASS_REMOVED_LATER)
			->update(['description' => 'Libellé de 2026 FecAccountName']);

		\account\Account::model()
			->whereFinancialYear($eFinancialYearLast)
			->whereClass(self::CLASS_REMOVED_LATER)
			->delete();

		$this->createEntry($eFinancialYear, self::CLASS_REMOVED_LATER);

		$this->assertEquals(['Libellé de 2026 FecAccountName'], $this->getAccountNames($eFinancialYear, \account\AccountLabelLib::pad(self::CLASS_REMOVED_LATER)), 'le libellé du plan de 2026');

	}

	public function testAccountOutsideThePlanTakesItsNearestParent(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$descriptions = FecLib::getDescriptions($eFinancialYear, \account\AccountLib::getAll(new \Search(['financialYear' => $eFinancialYear])));

		foreach(['4551099', '455109', '45510'] as $class) {
			$this->assertFalse(isset($descriptions['plan'][$class]) or isset($descriptions['generic'][$class]), $class.' n\'est dans aucun plan');
		}

		$this->assertTrue(isset($descriptions['plan']['4551']), 'le plan de 2026 porte le 4551');

		$this->createEntry($eFinancialYear, self::CLASS_OUTSIDE_PLAN);

		$this->assertEquals([$descriptions['plan']['4551']], $this->getAccountNames($eFinancialYear, \account\AccountLabelLib::pad(self::CLASS_OUTSIDE_PLAN)), 'le libellé du 4551');

	}

	public function testAccountOutsideThePlanTakesTheNameGivenInAnotherFinancialYear(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Sans build() : un compte personnalisé que la structure a créé en 2025 et que le report n'a pas recopié au plan de 2026
		$eAccount = new \account\Account([
			'class' => self::CLASS_IN_ANOTHER_PLAN,
			'description' => 'Libellé de 2025 FecAccountName',
			'custom' => TRUE,
			'financialYear' => $this->financialYearByYear('2025'),
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		\account\Account::model()->insert($eAccount);

		$this->createEntry($eFinancialYear, self::CLASS_IN_ANOTHER_PLAN);

		$this->assertEquals(['Libellé de 2025 FecAccountName'], $this->getAccountNames($eFinancialYear, \account\AccountLabelLib::pad(self::CLASS_IN_ANOTHER_PLAN)), 'le libellé de 2025 et non celui du 4551');

	}

	public function testSupplierAccountWhoseControlAccountIsOutsideThePlanTakesItsNearestParent(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$descriptions = FecLib::getDescriptions($eFinancialYear, \account\AccountLib::getAll(new \Search(['financialYear' => $eFinancialYear])));

		foreach(['plan', 'other', 'generic'] as $source) {
			$this->assertFalse(isset($descriptions[$source][self::CLASS_SUPPLIER_OUTSIDE_PLAN]), self::CLASS_SUPPLIER_OUTSIDE_PLAN.' n\'est pas dans '.$source);
		}

		$this->createEntry($eFinancialYear, self::CLASS_SUPPLIER_OUTSIDE_PLAN, self::ACCOUNT_LABEL_SUPPLIER);

		$this->assertEquals($descriptions['plan']['401'], FecLib::getThirdPartyAccountNames($eFinancialYear, $descriptions)[self::ACCOUNT_LABEL_SUPPLIER] ?? NULL, 'le numéro prend le libellé du 401, au FEC comme au plan comptable archivé');
		$this->assertEquals([$descriptions['plan']['401']], $this->getAccountNames($eFinancialYear, self::ACCOUNT_LABEL_SUPPLIER), 'le libellé du 401');

	}

	/** Une écriture du compte contre le 471, qui porte sa ligne dans le FEC. */
	private function createEntry(FinancialYear $eFinancialYear, string $class, ?string $accountLabel = NULL): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$eJournalCode = \journal\JournalCodeLib::askByCode('OD');

		foreach([[$class, $accountLabel ?? \account\AccountLabelLib::pad($class), \journal\Operation::DEBIT], ['471', \account\AccountLabelLib::pad('471'), \journal\Operation::CREDIT]] as [$accountNumber, $label, $type]) {

			// Sans build() : le décor pose l'écriture telle qu'un report d'à-nouveaux l'écrit, sans passer par la saisie
			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'date' => '2026-03-05',
				'accountNumber' => $accountNumber,
				'accountLabel' => $label,
				'journalCode' => $eJournalCode,
				'hash' => $hash,
				'documentDate' => '2026-03-05',
				'description' => 'Écriture de FecAccountName',
				'type' => $type,
				'amount' => 10.0,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	/** @return string[] le CompteLib de chaque ligne du numéro */
	private function getAccountNames(FinancialYear $eFinancialYear, string $accountLabel): array {

		$operations = FecLib::generate($eFinancialYear);
		$header = array_shift($operations);

		$lines = array_filter($operations, fn(array $line) => $line[array_search('CompteNum', $header)] === $accountLabel);

		return array_values(array_unique(array_column($lines, array_search('CompteLib', $header))));

	}

}
