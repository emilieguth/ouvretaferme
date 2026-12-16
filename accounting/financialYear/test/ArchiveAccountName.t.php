<?php
namespace financialYear;

/**
 * Le journal, la balance et le bilan au modèle de l'archive d'un exercice lisent le libellé de chaque
 * compte dans le plan de cet exercice, comme le FEC (`FecAccountNameTest`). Le journal le lisait dans le
 * plan du dernier exercice ouvert, la balance dans le dernier compte lu parmi tous les plans, le bilan dans
 * le plan du dernier exercice par date de fin : l'archive d'un exercice clos, recalculée après qu'un plan
 * plus récent a changé un libellé, ne retrouvait plus ce que sa clôture avait stocké (rejeu du 24/11,
 * contrôle archive).
 *
 * Un compte absent du plan de l'exercice garde ce que les documents rendaient avant (décidé le
 * 2026-11-24) : le journal prend le libellé du dernier exercice ouvert, la balance le compte exact d'un
 * autre plan, le bilan le libellé du dernier exercice. Sans compte exact dans aucun plan, la cellule du
 * journal reste vide et la balance remonte au compte parent le plus proche dans le plan de l'exercice.
 *
 * Sur F1, dont 2026 et 2027 sont ouverts : 2027 est le dernier exercice ouvert. Le décor ne pose aucune
 * archive, les documents sont produits par `ArchiveDocumentLib::generate()`, qui n'écrit rien.
 *
 * Lancement : dev/test package=financialYear file=ArchiveAccountName
 */
class ArchiveAccountNameTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	/** Le compte que porte l'écriture, et sa racine, seule lue par la balance archivée (précision 3). */
	private const CLASS_RENAMED = '6068';
	private const CLASS_RENAMED_ROOT = '606';

	/** Un compte que le test ajoute au plan de 2027 seulement, un autre qu'aucun plan ne porte, sous le 4551 des deux plans. */
	private const CLASS_IN_LATER_PLAN = '4551098';
	private const CLASS_OUTSIDE_PLANS = '4551099';
	private const CLASS_PARENT = '4551';

	/**
	 * Un compte d'immobilisation, sa ligne au bilan au modèle (les immobilisations s'y lisent à trois
	 * chiffres) et le compte à deux chiffres où le bilan cherche un libellé que son plan n'a pas.
	 */
	private const CLASS_SHEET = '2154';
	private const CLASS_SHEET_ROOT = '215';
	private const CLASS_SHEET_PARENT = '21';

	/** Les colonnes de l'actif du bilan archivé au modèle (`ArchiveDocumentLib::generateBalanceSheetModel()`). */
	private const SHEET_CLASS = 1;
	private const SHEET_ACCOUNT_NAME = 2;

	/** Les colonnes du journal archivé (`ArchiveDocumentLib::generateJournal()`). */
	private const JOURNAL_ACCOUNT_LABEL = 3;
	private const JOURNAL_ACCOUNT_NAME = 4;
	private const JOURNAL_DESCRIPTION = 6;

	private const DESCRIPTION = 'Écriture de ArchiveAccountName';

	public function testJournalReadsThePlanOfTheArchivedFinancialYear(): void {

		[$eFinancialYear, $eFinancialYearLast] = $this->renameInBothPlans();

		$this->createEntry($eFinancialYear, self::CLASS_RENAMED);
		$this->createEntry($eFinancialYearLast, self::CLASS_RENAMED);

		$accountLabel = \account\AccountLabelLib::pad(self::CLASS_RENAMED);

		$this->assertEquals(['Libellé de 2026 '.self::CLASS_RENAMED], $this->getJournalNames($eFinancialYear, $accountLabel), 'le journal de 2026 lit le plan de 2026');
		$this->assertEquals(['Libellé de 2027 '.self::CLASS_RENAMED], $this->getJournalNames($eFinancialYearLast, $accountLabel), 'le journal de 2027 lit le plan de 2027');

	}

	public function testBalanceReadsThePlanOfTheArchivedFinancialYear(): void {

		[$eFinancialYear, $eFinancialYearLast] = $this->renameInBothPlans();

		$this->createEntry($eFinancialYear, self::CLASS_RENAMED);
		$this->createEntry($eFinancialYearLast, self::CLASS_RENAMED);

		$this->assertEquals('Libellé de 2026 '.self::CLASS_RENAMED_ROOT, $this->getBalanceName($eFinancialYear, self::CLASS_RENAMED_ROOT), 'la balance archivée de 2026 lit le plan de 2026');
		$this->assertEquals('Libellé de 2027 '.self::CLASS_RENAMED_ROOT, $this->getBalanceName($eFinancialYearLast, self::CLASS_RENAMED_ROOT), 'la balance archivée de 2027 lit le plan de 2027');

		$trialBalance = \journal\TrialBalanceLib::extractByAccounts(new \Search(['precision' => 8]), $eFinancialYear);
		$this->assertEquals('Libellé de 2026 '.self::CLASS_RENAMED, $trialBalance[\account\AccountLabelLib::pad(self::CLASS_RENAMED)]['accountLabel'] ?? NULL, 'la balance détaillée de 2026 lit le plan de 2026');

	}

	public function testBalanceSheetReadsThePlanOfTheArchivedFinancialYear(): void {

		[$eFinancialYear, $eFinancialYearLast] = $this->renameInBothPlans();

		$this->assertTrue(\overview\BalanceSheetModelLib::getModel($eFinancialYear) !== NULL, 'le bilan de 2026 se lit au modèle');
		$this->assertTrue(FinancialYearLib::getLastFinancialYear()->is($eFinancialYearLast), 'le dernier exercice par date de fin est 2027');

		$this->createEntry($eFinancialYear, self::CLASS_SHEET);
		$this->createEntry($eFinancialYearLast, self::CLASS_SHEET);

		foreach([ArchiveSetting::BALANCE_SHEET, ArchiveSetting::CLOSING] as $type) {
			$this->assertEquals('Libellé de 2026 '.self::CLASS_SHEET_ROOT, $this->getSheetName($eFinancialYear, $type, self::CLASS_SHEET_ROOT), 'le document '.$type.' de 2026 lit le plan de 2026');
			$this->assertEquals('Libellé de 2027 '.self::CLASS_SHEET_ROOT, $this->getSheetName($eFinancialYearLast, $type, self::CLASS_SHEET_ROOT), 'le document '.$type.' de 2027 lit le plan de 2027');
		}

	}

	public function testBalanceSheetAccountMissingFromThePlanOfTheFinancialYear(): void {

		[$eFinancialYear] = $this->renameInBothPlans();

		// Sans passer par AccountLib : le décor veut un plan d'exercice auquel manque un compte que le plan
		// suivant porte, ce que laisse un exercice repris ou ancien
		\account\Account::model()
			->whereFinancialYear($eFinancialYear)
			->whereClass(self::CLASS_SHEET_ROOT)
			->delete();

		$this->forgetPlans();

		$this->assertTrue(\account\AccountLib::deferred($this->eStructure, $eFinancialYear)->offsetExists(self::CLASS_SHEET_ROOT) === FALSE, 'le plan de 2026 n\'a plus le '.self::CLASS_SHEET_ROOT);
		$this->assertTrue(\account\AccountLib::deferred($this->eStructure, $eFinancialYear)->offsetExists(self::CLASS_SHEET_PARENT), 'le plan de 2026 porte le '.self::CLASS_SHEET_PARENT);

		$this->createEntry($eFinancialYear, self::CLASS_SHEET);

		foreach([ArchiveSetting::BALANCE_SHEET, ArchiveSetting::CLOSING] as $type) {
			$this->assertEquals('Libellé de 2027 '.self::CLASS_SHEET_ROOT, $this->getSheetName($eFinancialYear, $type, self::CLASS_SHEET_ROOT), 'le document '.$type.' de 2026 prend le libellé du dernier exercice, et non le '.self::CLASS_SHEET_PARENT.' du plan de 2026');
		}

	}

	public function testAccountOnlyInALaterPlan(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYearLast = $this->financialYearByYear('2027');

		$this->addToPlan($eFinancialYearLast, self::CLASS_IN_LATER_PLAN);

		$this->assertTrue(\account\AccountLib::deferred($this->eStructure, $eFinancialYear)->offsetExists(self::CLASS_IN_LATER_PLAN) === FALSE, 'le plan de 2026 n\'a pas le '.self::CLASS_IN_LATER_PLAN);

		$this->createEntry($eFinancialYear, self::CLASS_IN_LATER_PLAN);

		$accountLabel = \account\AccountLabelLib::pad(self::CLASS_IN_LATER_PLAN);

		$this->assertEquals(['Libellé de 2027 '.self::CLASS_IN_LATER_PLAN], $this->getJournalNames($eFinancialYear, $accountLabel), 'le journal de 2026 prend le libellé du dernier exercice ouvert');

		$this->assertEquals(
			['account' => self::CLASS_IN_LATER_PLAN, 'accountDetail' => $accountLabel, 'accountLabel' => 'Libellé de 2027 '.self::CLASS_IN_LATER_PLAN],
			$this->getDetailedLine($eFinancialYear, $accountLabel),
			'la balance de 2026 garde le compte exact du plan de 2027'
		);

	}

	public function testAccountInNoPlanTakesTheParentOfThePlanOfTheFinancialYear(): void {

		[$eFinancialYear] = $this->renameInBothPlans();

		$this->assertTrue(\account\Account::model()->whereClass(self::CLASS_OUTSIDE_PLANS)->count() === 0, 'aucun plan n\'a le '.self::CLASS_OUTSIDE_PLANS);
		$this->assertTrue(\account\AccountLib::deferred($this->eStructure, $eFinancialYear)->offsetExists(self::CLASS_PARENT), 'le plan de 2026 porte le '.self::CLASS_PARENT);

		$this->createEntry($eFinancialYear, self::CLASS_OUTSIDE_PLANS);

		$accountLabel = \account\AccountLabelLib::pad(self::CLASS_OUTSIDE_PLANS);

		$this->assertEquals([''], $this->getJournalNames($eFinancialYear, $accountLabel), 'le journal de 2026 laisse la cellule vide');

		$this->assertEquals(
			['account' => self::CLASS_PARENT, 'accountDetail' => $accountLabel, 'accountLabel' => 'Libellé de 2026 '.self::CLASS_PARENT],
			$this->getDetailedLine($eFinancialYear, $accountLabel),
			'la balance de 2026 rattache le compte au '.self::CLASS_PARENT.' du plan de 2026'
		);

	}

	public function testAmountsDoNotDependOnThePlan(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->addToPlan($this->financialYearByYear('2027'), self::CLASS_IN_LATER_PLAN);

		$this->createEntry($eFinancialYear, self::CLASS_RENAMED);
		$this->createEntry($eFinancialYear, self::CLASS_IN_LATER_PLAN);

		$before = $this->getAmounts($eFinancialYear);

		$this->renameInBothPlans();

		// Deux écritures de 10 posées par le décor, chacune contre le 471 : F1 n'en a aucune autre
		$this->assertEquals([
			\account\AccountLabelLib::pad(self::CLASS_IN_LATER_PLAN) => ['debit' => 10.0, 'credit' => 0.0, 'count' => 1],
			\account\AccountLabelLib::pad('471') => ['debit' => 0.0, 'credit' => 20.0, 'count' => 2],
			\account\AccountLabelLib::pad(self::CLASS_RENAMED) => ['debit' => 10.0, 'credit' => 0.0, 'count' => 1],
		], $before, 'les montants de la balance de 2026');

		$this->assertEquals($before, $this->getAmounts($eFinancialYear), 'les montants ne changent pas avec les libellés du plan');

	}

	/**
	 * Le même numéro reçoit un libellé par plan, pour le compte, pour sa racine et pour le parent des comptes
	 * hors plan.
	 *
	 * @return FinancialYear[] 2026, puis 2027
	 */
	private function renameInBothPlans(): array {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYearLast = $this->financialYearByYear('2027');

		$this->assertTrue(FinancialYearLib::getLastOpen()->is($eFinancialYearLast), 'le dernier exercice ouvert est 2027');

		foreach([self::CLASS_RENAMED, self::CLASS_RENAMED_ROOT, self::CLASS_PARENT, self::CLASS_SHEET_ROOT, self::CLASS_SHEET_PARENT] as $class) {

			$ids = [];

			foreach([$eFinancialYear, $eFinancialYearLast] as $eFinancialYearPlan) {

				$eAccount = \account\Account::model()
					->select(['id'])
					->whereFinancialYear($eFinancialYearPlan)
					->whereClass($class)
					->get();

				$this->assertTrue($eAccount->notEmpty(), 'le plan de '.substr($eFinancialYearPlan['startDate'], 0, 4).' porte le '.$class);

				$ids[] = $eAccount['id'];

				// Sans build() : le décor veut deux libellés au même numéro, que la saisie accepterait aussi
				\account\Account::model()
					->whereId($eAccount['id'])
					->update(['description' => 'Libellé de '.substr($eFinancialYearPlan['startDate'], 0, 4).' '.$class]);

			}

			// Une lecture de tous les plans indexée par numéro garde le dernier compte lu : celui de 2027
			$this->assertTrue($ids[0] < $ids[1], 'le compte '.$class.' de 2027 est lu après celui de 2026');

		}

		$this->forgetPlans();

		return [$eFinancialYear, $eFinancialYearLast];

	}

	private function addToPlan(FinancialYear $eFinancialYear, string $class): void {

		// Sans build() : un compte personnalisé que la structure aurait créé dans ce seul exercice
		$eAccount = new \account\Account([
			'class' => $class,
			'description' => 'Libellé de '.substr($eFinancialYear['startDate'], 0, 4).' '.$class,
			'custom' => TRUE,
			'financialYear' => $eFinancialYear,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		\account\Account::model()->insert($eAccount);

		$this->forgetPlans();

	}

	/** Le décor écrit le plan sous `AccountLib::deferred()`, que seule `emptyCache()` invalide. */
	private function forgetPlans(): void {

		foreach(FinancialYearLib::getAll() as $eFinancialYear) {
			\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);
		}

	}

	/** Une écriture du compte contre le 471, datée dans l'exercice. */
	private function createEntry(FinancialYear $eFinancialYear, string $class): void {

		$date = substr($eFinancialYear['startDate'], 0, 4).'-03-05';
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		$eJournalCode = \journal\JournalCodeLib::askByCode('OD');

		foreach([[$class, \journal\Operation::DEBIT], ['471', \journal\Operation::CREDIT]] as [$accountNumber, $type]) {

			// Sans build() : le décor pose l'écriture sans passer par la saisie, qui demanderait un tiers et une pièce
			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'date' => $date,
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'journalCode' => $eJournalCode,
				'hash' => $hash,
				'documentDate' => $date,
				'description' => self::DESCRIPTION,
				'type' => $type,
				'amount' => 10.0,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	private function generate(FinancialYear $eFinancialYear, string $type): array {

		$eArchiveDocument = new ArchiveDocument([
			'type' => $type,
			'archive' => new Archive([
				'reason' => Archive::CLOSING,
				'financialYear' => $eFinancialYear,
				'from' => $eFinancialYear['startDate'],
				'to' => $eFinancialYear['endDate'],
			]),
		]);

		$lines = array_map(fn(string $line) => str_getcsv($line, ';', '"', ''), explode("\n", ArchiveDocumentLib::generate($eArchiveDocument)));
		array_shift($lines);

		return $lines;

	}

	/** @return string[] le libellé de compte de chaque ligne du décor sur ce numéro */
	private function getJournalNames(FinancialYear $eFinancialYear, string $accountLabel): array {

		$lines = array_filter(
			$this->generate($eFinancialYear, ArchiveSetting::JOURNAL),
			fn(array $line) => ($line[self::JOURNAL_ACCOUNT_LABEL] === $accountLabel and $line[self::JOURNAL_DESCRIPTION] === self::DESCRIPTION)
		);

		return array_values(array_unique(array_column($lines, self::JOURNAL_ACCOUNT_NAME)));

	}

	private function getBalanceName(FinancialYear $eFinancialYear, string $account): ?string {

		foreach($this->generate($eFinancialYear, ArchiveSetting::BALANCE) as $line) {
			if($line[0] === $account) {
				return $line[1];
			}
		}

		return NULL;

	}

	/** Le libellé de la ligne d'actif du bilan au modèle qui porte ce numéro, écrit sur huit chiffres ou non. */
	private function getSheetName(FinancialYear $eFinancialYear, string $type, string $class): ?string {

		foreach($this->generate($eFinancialYear, $type) as $line) {
			if(rtrim($line[self::SHEET_CLASS] ?? '', '0') === $class) {
				return $line[self::SHEET_ACCOUNT_NAME];
			}
		}

		return NULL;

	}

	/** Le rattachement et le libellé de la ligne du numéro dans la balance détaillée. */
	private function getDetailedLine(FinancialYear $eFinancialYear, string $accountLabel): array {

		$trialBalance = \journal\TrialBalanceLib::extractByAccounts(new \Search(['precision' => 8]), $eFinancialYear);

		return array_intersect_key($trialBalance[$accountLabel] ?? [], array_flip(['account', 'accountDetail', 'accountLabel']));

	}

	/** @return array[] débit, crédit et nombre d'écritures de chaque ligne de la balance détaillée */
	private function getAmounts(FinancialYear $eFinancialYear): array {

		return array_map(
			fn(array $line) => ['debit' => $line['debit'], 'credit' => $line['credit'], 'count' => $line['count']],
			\journal\TrialBalanceLib::extractByAccounts(new \Search(['precision' => 8]), $eFinancialYear)
		);

	}

}
?>
