<?php
namespace cash;

/**
 * Le mois vers lequel mène le bouton « Aller au prochain mois à valider » de la carte « Tout est
 * validé » (`CashLib::getMonthNext()`) : le premier mois après la date validée qui a quelque chose à valider, un
 * brouillon ou une opération à importer, s'il est dans la vie du cahier et n'est pas le mois affiché. Un mois fini et
 * vide n'est à valider que quand la clôture d'un exercice attend le cahier (décidé le 2026-12-07).
 *
 * Les mois sont écrits à la main, à la forme que rend `CashLib::getMonthsByRegister()` (indexée par mois
 * `AAAA-MM`) : aucune base.
 *
 * Lancement : dev/test package=cash file=CashMonthNext
 */
class CashMonthNextTest extends \Test {

	/**
	 * Chaque mois est fini et garde un brouillon, sauf ceux de $empty, sans opération, et ceux de
	 * $running, pas encore finis. Ceux de $import ont une opération à importer.
	 */
	private function getMonths(array $months, array $empty = [], array $running = [], array $import = []): array {

		$monthsData = [];

		foreach($months as $month) {
			$monthsData[$month] = [
				'month' => $month,
				'draft' => in_array($month, $empty, TRUE) ? 0 : 1,
				'import' => in_array($month, $import, TRUE) ? 1 : 0,
				'isClosable' => in_array($month, $running, TRUE) === FALSE,
			];
		}

		return $monthsData;

	}

	private function getRegister(?string $closedAt): Register {
		return new Register(['closedAt' => $closedAt]);
	}

	public function testAMonthEndLeadsToTheNextMonth(): void {

		$monthsData = $this->getMonths(['2026-09', '2026-10', '2026-11']);

		$this->assertEquals('2026-11', CashLib::getMonthNext($this->getRegister('2026-10-31'), $monthsData, '2026-10', FALSE, NULL), 'octobre validé mène à novembre');

	}

	public function testDecemberLeadsToJanuary(): void {

		$monthsData = $this->getMonths(['2026-11', '2026-12', '2027-01']);

		$this->assertEquals('2027-01', CashLib::getMonthNext($this->getRegister('2026-12-31'), $monthsData, '2026-12', FALSE, NULL), 'décembre validé mène à janvier de l\'année suivante');

	}

	public function testADateWithinTheMonthStaysInIt(): void {

		$monthsData = $this->getMonths(['2026-10', '2026-11']);

		$this->assertEquals('2026-11', CashLib::getMonthNext($this->getRegister('2026-11-12'), $monthsData, '2026-10', FALSE, NULL), 'une validation en cours de mois mène à ce mois');

	}

	public function testTheDisplayedMonthHasNoButton(): void {

		$monthsData = $this->getMonths(['2026-10', '2026-11']);

		$this->assertEquals(NULL, CashLib::getMonthNext($this->getRegister('2026-11-12'), $monthsData, '2026-11', FALSE, NULL), 'le mois à valider, déjà affiché, n\'a pas de bouton');

	}

	public function testALaterMonthLeadsBackToIt(): void {

		$monthsData = $this->getMonths(['2026-09', '2026-10', '2026-11']);

		$this->assertEquals('2026-10', CashLib::getMonthNext($this->getRegister('2026-09-30'), $monthsData, '2026-11', FALSE, NULL), 'novembre mène à octobre, resté à valider');
		$this->assertEquals('2026-10', CashLib::getMonthNext($this->getRegister('2026-10-12'), $monthsData, '2026-11', FALSE, NULL), 'comme après une validation en cours d\'octobre');

	}

	public function testAFinishedEmptyMonthIsSkipped(): void {

		$monthsData = $this->getMonths(['2026-09', '2026-10', '2026-11'], empty: ['2026-10']);

		$this->assertEquals('2026-11', CashLib::getMonthNext($this->getRegister('2026-09-30'), $monthsData, '2026-09', FALSE, NULL), 'un octobre fini sans opération n\'a rien à valider : le bouton mène à novembre');
		$this->assertEquals(NULL, CashLib::getMonthNext($this->getRegister('2026-09-30'), $monthsData, '2026-11', FALSE, NULL), 'vu de novembre, le mois à valider est déjà affiché');

	}

	public function testAFinishedEmptyMonthIsToValidateWhenTheRegisterAwaits(): void {

		$monthsData = $this->getMonths(['2026-09', '2026-10', '2026-11'], empty: ['2026-10']);

		$this->assertEquals('2026-10', CashLib::getMonthNext($this->getRegister('2026-09-30'), $monthsData, '2026-11', TRUE, NULL), 'quand un exercice attend le cahier, octobre fini et vide reste à valider');

	}

	public function testAnEmptyMonthWithAnImportIsToValidate(): void {

		$monthsData = $this->getMonths(['2026-09', '2026-10', '2026-11'], empty: ['2026-10'], import: ['2026-10']);

		$this->assertEquals('2026-10', CashLib::getMonthNext($this->getRegister('2026-09-30'), $monthsData, '2026-11', FALSE, NULL), 'un octobre sans brouillon mais avec une opération à importer reste à valider');

	}

	/**
	 * Une transaction à traiter, une vente sans transaction ou un versement à rattacher retient la validation de son mois
	 * et des suivants : leur tuile « À valider » le dit, et le bouton y mène.
	 */
	public function testAnEmptyMonthWithATodoIsToValidate(): void {

		$monthsData = $this->getMonths(['2026-09', '2026-10', '2026-11', '2026-12'], empty: ['2026-10', '2026-11', '2026-12'], running: ['2026-12']);

		$this->assertEquals('2026-10', CashLib::getMonthNext($this->getRegister('2026-09-30'), $monthsData, '2026-12', FALSE, '2026-10-10'), 'octobre, sans brouillon, avec une ligne à traiter du 10, reste à valider');
		$this->assertEquals('2026-11', CashLib::getMonthNext($this->getRegister('2026-09-30'), $monthsData, '2026-09', FALSE, '2026-11-10'), 'une ligne à traiter de novembre laisse octobre vide de côté et mène à novembre');
		$this->assertEquals('2026-10', CashLib::getMonthNext($this->getRegister('2026-09-30'), $monthsData, '2026-12', FALSE, '2026-08-20'), 'une ligne à traiter d\'avant la date validée retient le premier mois ouvert');
		$this->assertEquals(NULL, CashLib::getMonthNext($this->getRegister('2026-11-30'), $monthsData, '2026-09', FALSE, '2026-12-03'), 'une ligne à traiter du mois en cours, sans brouillon, ne propose encore rien');

	}

	/**
	 * Une vente d'octobre proposée en face d'une transaction de novembre quitte la file (`TodoLib::getByRegister()`) : la
	 * file commence à la transaction, et seul novembre est retenu.
	 */
	public function testASaleProposedToATransactionDoesNotHoldItsMonth(): void {

		$monthsData = $this->getMonths(['2026-09', '2026-10', '2026-11', '2026-12'], empty: ['2026-10', '2026-11', '2026-12'], running: ['2026-12']);

		$this->assertEquals('2026-11', CashLib::getMonthNext($this->getRegister('2026-09-30'), $monthsData, '2026-12', FALSE, '2026-11-02'), 'octobre, dont la seule vente est proposée à la transaction du 2 novembre, n\'est pas retenu');

	}

	public function testARunningMonthWithAnImportHasNothingToValidate(): void {

		$monthsData = $this->getMonths(['2026-10', '2026-11'], empty: ['2026-11'], running: ['2026-11'], import: ['2026-11']);

		$this->assertEquals(NULL, CashLib::getMonthNext($this->getRegister('2026-10-31'), $monthsData, '2026-10', FALSE, NULL), 'un mois en cours sans brouillon n\'a pas encore de validation proposée');

	}

	public function testNothingAfterEmptyMonths(): void {

		$monthsData = $this->getMonths(['2026-09', '2026-10', '2026-11'], empty: ['2026-10', '2026-11']);

		$this->assertEquals(NULL, CashLib::getMonthNext($this->getRegister('2026-09-30'), $monthsData, '2026-09', FALSE, NULL), 'des mois finis et vides n\'ont rien à valider');

	}

	public function testARunningEmptyMonthHasNothingToValidate(): void {

		$monthsData = $this->getMonths(['2026-09', '2026-10', '2026-11'], empty: ['2026-11'], running: ['2026-11']);

		$this->assertEquals(NULL, CashLib::getMonthNext($this->getRegister('2026-10-31'), $monthsData, '2026-09', FALSE, NULL), 'un novembre en cours sans opération n\'a rien à valider');

	}

	/** Seul un mois fini se valide (décidé le 2026-12-08) : un brouillon du mois en cours attend la fin du mois. */
	public function testARunningMonthWithADraftIsNotToValidate(): void {

		$monthsData = $this->getMonths(['2026-09', '2026-10', '2026-11'], running: ['2026-11']);

		$this->assertEquals(NULL, CashLib::getMonthNext($this->getRegister('2026-10-31'), $monthsData, '2026-09', FALSE, NULL), 'un novembre en cours avec un brouillon n\'est pas encore à valider');

	}

	public function testAMonthOutsideTheTimelineHasNoButton(): void {

		$monthsData = $this->getMonths(['2026-09', '2026-10']);

		$this->assertEquals(NULL, CashLib::getMonthNext($this->getRegister('2026-10-31'), $monthsData, '2026-10', FALSE, NULL), 'un mois que le cahier n\'atteint pas encore n\'a pas de bouton');

	}

	public function testANeverValidatedRegisterHasNoButton(): void {

		$this->assertEquals(NULL, CashLib::getMonthNext($this->getRegister(NULL), $this->getMonths(['2026-10', '2026-11']), '2026-10', FALSE, NULL), 'un cahier jamais validé n\'a pas de bouton');

	}

}
?>
