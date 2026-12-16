<?php
namespace financialYear;

/**
 * La requalification du type de comptabilité hors écran : AccountingTypeLib::requalify().
 *
 * L'écran fige le type dès la première écriture et sur un exercice clos ; la requalification passe
 * outre, mais par build(), et les règles du schéma restent : le réel normal reste à l'engagement, le
 * livre des recettes reste en trésorerie, et dans ces deux cas rien n'est écrit.
 *
 * Décor posé à des années lointaines, comme CashReceiptsOrphanYear : la structure de référence
 * occupe les années courantes, et la transaction du harnais est annulée après chaque test.
 *
 * Lancement : dev/test package=financialYear file=AccountingTypeRequalify
 */
class AccountingTypeRequalifyTest extends \account\AccountingTest {

	const LEGAL_CATEGORY_GAEC = \structure\StructureSetting::CATEGORIE_GAEC;

	private \user\User $eUser;

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		$this->eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		\user\ConnectionLib::setOnline($this->eUser);

	}

	/** Un exercice du régime, de la tenue et du type demandés, avec deux écritures et le statut voulu. */
	private function stage(int $year, string $taxSystem, string $accountingMode, string $accountingType, string $status): FinancialYear {

		$eFinancialYear = FinancialYearLib::initializeFirst($this->eStructure, [
			'startDate' => $year.'-01-01',
			'endDate' => $year.'-12-31',
			'taxSystem' => $taxSystem,
			'accountingMode' => $accountingMode,
			'accountingType' => $accountingType,
			'plan' => FinancialYear::AGRICULTURAL,
			'legalCategory' => self::LEGAL_CATEGORY_GAEC,
		], origin: 'onboarding');

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([['616', '61600000', \journal\Operation::DEBIT], ['512', '51200000', \journal\Operation::CREDIT]] as [$accountNumber, $accountLabel, $type]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => $eJournalCode,
				'accountNumber' => $accountNumber,
				'accountLabel' => $accountLabel,
				'date' => $year.'-03-15',
				'description' => 'Assurance',
				'document' => 'ASS-'.$year,
				'documentDate' => $year.'-03-15',
				'amount' => 120.00,
				'type' => $type,
				'hash' => $hash,
				'createdBy' => $this->eUser,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		if($status !== $eFinancialYear['status']) {
			FinancialYear::model()->update($eFinancialYear, ['status' => $status]);
			FinancialYearLib::deleteCache($this->eStructure);
		}

		return FinancialYearLib::getById($eFinancialYear['id']);

	}

	private function assertUntouched(FinancialYear $eFinancialYear, string $status, string $label): void {

		$eFinancialYearAfter = FinancialYearLib::getById($eFinancialYear['id']);

		$this->assertEquals($status, $eFinancialYearAfter['status'], $label.' : le statut ne bouge pas');
		$this->assertEquals($eFinancialYear['taxSystem'], $eFinancialYearAfter['taxSystem'], $label.' : le régime ne bouge pas');
		$this->assertEquals($eFinancialYear['accountingMode'], $eFinancialYearAfter['accountingMode'], $label.' : la tenue ne bouge pas');
		$this->assertEquals(2, \journal\OperationLib::countByFinancialYear($eFinancialYear), $label.' : les écritures sont toujours là');

	}

	/**
	 * Le cas du script : un réel simplifié étiqueté à l'engagement, avec des écritures, ouvert ou
	 * clos, passe en trésorerie. L'écran l'aurait refusé dans les deux cas.
	 */
	public function testRequalifiesDespiteOperationsAndClosing(): void {

		$year = 1930;

		foreach([FinancialYear::OPEN, FinancialYear::CLOSE] as $status) {

			$eFinancialYear = $this->stage($year, FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::ACCOUNTING, FinancialYear::ACCRUAL, $status);

			$this->assertFalse(in_array('accountingType', FinancialYearLib::getPropertiesUpdate()($eFinancialYear), TRUE), $status.' : l\'écran ne construit plus le type, le décor est bien celui que le script rencontre');

			$this->assertTrue(AccountingTypeLib::requalify($eFinancialYear, FinancialYear::CASH), $status.' : la requalification écrit');
			$this->assertEquals(FinancialYear::CASH, FinancialYearLib::getById($eFinancialYear['id'])['accountingType'], $status.' : l\'exercice est en trésorerie');
			$this->assertUntouched($eFinancialYear, $status, $status);

			$this->assertFalse(AccountingTypeLib::requalify(FinancialYearLib::getById($eFinancialYear['id']), FinancialYear::CASH), $status.' : rejouée, elle n\'écrit rien');

			$year += 4;

		}

	}

	/** Le réel normal reste à l'engagement : build() ramène le type, rien n'est écrit. */
	public function testReelNormalKeepsAccrual(): void {

		$eFinancialYear = $this->stage(1950, FinancialYear::BA_REEL_NORMAL, FinancialYear::ACCOUNTING, FinancialYear::ACCRUAL, FinancialYear::OPEN);

		$this->assertFalse(AccountingTypeLib::requalify($eFinancialYear, FinancialYear::CASH), 'réel normal : rien n\'est écrit');
		$this->assertEquals(FinancialYear::ACCRUAL, FinancialYearLib::getById($eFinancialYear['id'])['accountingType'], 'réel normal : toujours à l\'engagement');

	}

	/**
	 * La matrice des tenues, en sens inverse : passer un exercice à l'engagement. La tenue complète
	 * l'accepte, le livre des recettes le refuse par build(), quel que soit l'assujettissement.
	 */
	public function testCashReceiptsKeepsCash(): void {

		$year = 1960;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			$label = $accountingMode.', hasVat '.(int)$hasVat;

			$eFinancialYear = $this->stage($year, FinancialYear::MICRO_BA, $accountingMode, FinancialYear::CASH, FinancialYear::OPEN);

			$expected = ($accountingMode === FinancialYear::ACCOUNTING);

			$this->assertEquals($expected, AccountingTypeLib::requalify($eFinancialYear, FinancialYear::ACCRUAL), $label.' : écrit seulement en tenue complète');
			$this->assertEquals($expected ? FinancialYear::ACCRUAL : FinancialYear::CASH, FinancialYearLib::getById($eFinancialYear['id'])['accountingType'], $label.' : le type qui en résulte');

			$year += 4;

		});

	}

}
?>
