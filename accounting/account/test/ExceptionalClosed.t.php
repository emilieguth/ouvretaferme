<?php
namespace account;

/**
 * Les comptes 671 et 675, exceptionnels, et le 79 des transferts de charges naissent inactifs dans un
 * exercice au plan agricole ouvert à compter du 1er janvier 2025 (règlement ANC 2022-06, qui les retire
 * du plan et laisse le choix avant), quelle que soit la voie qui crée le compte : plan générique,
 * exercice précédent ou ajout après coup.
 *
 * Lancement : dev/test package=account file=ExceptionalClosed
 */
class ExceptionalClosedTest extends \account\AccountingTest {

	public function testAgriculturalPlanFrom2025(): void {

		$this->assertEquals(
			[Account::INACTIVE, Account::INACTIVE, Account::INACTIVE, Account::ACTIVE, Account::ACTIVE, Account::ACTIVE],
			$this->prepare(\financialYear\FinancialYear::AGRICULTURAL, '2025-01-01', ['671', '675', '79', '6712', '7911', '657']),
			'671, 675 et 79 inactifs, les sous-comptes de la structure et le 657 des cessions restent actifs'
		);

	}

	public function testBefore2025(): void {

		$this->assertEquals(
			[Account::ACTIVE, Account::ACTIVE, Account::ACTIVE],
			$this->prepare(\financialYear\FinancialYear::AGRICULTURAL, '2024-12-31', ['671', '675', '79']),
			'un exercice ouvert avant 2025 garde ses comptes exceptionnels et son 79'
		);

	}

	public function testGeneralPlan(): void {

		$this->assertEquals(
			[Account::ACTIVE, Account::ACTIVE, Account::ACTIVE],
			$this->prepare(\financialYear\FinancialYear::GENERAL, '2025-01-01', ['671', '675', '79']),
			'le plan général ne porte déjà plus ces comptes, le helper n\'y touche pas'
		);

	}

	/**
	 * La recopie d'un exercice à l'autre, par où passent toutes les structures après leur premier
	 * exercice : un 671 ou un 79 laissé actif en 2025 parce qu'il y est mouvementé naît inactif en 2026.
	 */
	public function testDuplicateFromPreviousFinancialYear(): void {

		$eFinancialYear2026 = $this->financialYearByYear('2026');
		$eFinancialYear2027 = $this->financialYearByYear('2027');

		// Écrit hors du Lib : le décor veut un 671, un 675 et un 79 actifs en 2026, l'état d'un compte que la
		// migration laisse actif parce qu'il est mouvementé, et qu'aucun écran ne pose sur un exercice vide
		Account::model()
			->whereFinancialYear($eFinancialYear2026)
			->whereClass('IN', [...AccountSetting::EXCEPTIONAL_CLASSES_CLOSED, ...AccountSetting::CHARGE_TRANSFER_CLASSES_CLOSED])
			->update(['status' => Account::ACTIVE]);

		Account::model()
			->whereFinancialYear($eFinancialYear2027)
			->delete();

		AccountLib::duplicateForFinancialYear($eFinancialYear2027);

		$cAccount = Account::model()
			->select(['class', 'status'])
			->whereFinancialYear($eFinancialYear2027)
			->whereClass('IN', ['671', '675', '79', '657'])
			->sort(['class' => SORT_ASC])
			->getCollection(index: 'class');

		$this->assertEquals(
			[Account::ACTIVE, Account::INACTIVE, Account::INACTIVE, Account::INACTIVE],
			$cAccount->getColumn('status'),
			'dans l\'ordre 657, 671, 675 et 79, la recopie fait naître les trois derniers inactifs et laisse le 657 actif'
		);

	}

	private function prepare(string $plan, string $startDate, array $classes): array {

		$eFinancialYear = new \financialYear\FinancialYear(['plan' => $plan, 'startDate' => $startDate]);

		return array_map(function(string $class) use($eFinancialYear) {

			$eAccount = new Account(['class' => $class, 'status' => Account::ACTIVE]);
			AccountLib::prepareExceptionalClosed($eAccount, $eFinancialYear);

			return $eAccount['status'];

		}, $classes);

	}

}
?>
