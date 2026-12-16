<?php
namespace financialYear;

/**
 * Contrôles de caisse posés en préalable à la clôture d'un exercice (ClosingLib) : les journaux
 * doivent être clôturés jusqu'à la fin de l'exercice, et leurs opérations validées importées en
 * comptabilité. Sans ces deux étapes, le brouillard et les opérations non importées resteraient
 * hors du bilan, sans plus aucun moyen de les rattraper une fois l'exercice clos.
 *
 * Sur F7, exercice 2026 : premier exercice, sans écriture au journal ni journal de caisse. Chaque cas
 * pose dans sa transaction les journaux qui le distinguent, par les gestes du produit.
 *
 * Lancement : dev/test package=financialYear file=ClosingCash
 */
class ClosingCashTest extends \cash\RegisterFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F7;

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	/**
	 * Un journal est réclamé s'il est actif, initialisé, et clôturé avant le dernier jour de l'exercice.
	 * Valider une opération clôture le journal à la veille de sa date (`CashLib::validateInternal()`) :
	 * un journal initialisé n'a donc jamais `closedAt` vide, et c'est la date de clôture qui décide.
	 */
	public function testRegistersToClose(): void {

		$eFinancialYear = $this->getFinancialYear();

		$eRegisterOpen = $this->createRegister('2026-01-01', 100.0);
		$this->createOperation($eRegisterOpen, '2026-03-01', validate: TRUE);

		$eRegisterBefore = $this->createRegister('2026-01-01', 100.0);
		\cash\RegisterLib::close($eRegisterBefore, '2026-12-30');

		$eRegisterAtEnd = $this->createRegister('2026-01-01', 100.0);
		\cash\RegisterLib::close($eRegisterAtEnd, '2026-12-31');

		$eRegisterNew = $this->createRegister();

		$eRegisterInactive = $this->createRegister('2026-01-01', 100.0);
		$eRegisterInactive['status'] = \cash\Register::INACTIVE;
		\cash\RegisterLib::update($eRegisterInactive, ['status']);

		$eRegisterAfter = $this->createRegister('2026-01-01', 100.0);
		$this->createOperation($eRegisterAfter, '2027-01-15', validate: TRUE);

		$this->assertEquals(
			[$eRegisterOpen['id'], $eRegisterBefore['id']],
			ClosingLib::getRegistersToClose($eFinancialYear)->getIds(),
			'réclamés : le journal validé en cours d\'année et celui clôturé au 30/12 ; ni celui clôturé au 31/12, ni le journal neuf, ni le désactivé, ni celui validé en 2027'
		);

	}

	/**
	 * Le décompte par journal ne retient que des opérations validées, datées de l'exercice et non
	 * importées : ni le solde initial, ni le brouillard, ni ce qui est déjà importé ou hors exercice.
	 */
	public function testCashToImport(): void {

		$eFinancialYear = $this->getFinancialYear();

		$eRegister = $this->createRegister('2026-01-01', 100.0, hasAccounts: TRUE);

		$eCashImported = $this->createOperation($eRegister, '2026-02-01');
		$this->createOperation($eRegister, '2026-03-01');
		$this->createOperation($eRegister, '2026-04-01');
		\cash\CashLib::validateUntilDate($eRegister, '2026-04-01');
		$this->createOperation($eRegister, '2026-05-01');

		\cash\CashLib::setImported($eCashImported, 'zzClosingCashAi00001');

		$eRegisterInitial = $this->createRegister('2026-01-01', 100.0);

		$eRegisterAfter = $this->createRegister('2026-01-01', 100.0, hasAccounts: TRUE);
		$this->createOperation($eRegisterAfter, '2027-01-15', validate: TRUE);

		$cCash = ClosingLib::getCashToImport($eFinancialYear);

		$this->assertEquals(
			[$eRegister['id']],
			$cCash->getColumnCollection('register')->getIds(),
			'seul le journal qui a des opérations validées et non importées de 2026 est compté ; ni le journal qui n\'a que son solde initial ('.$eRegisterInitial['id'].'), ni celui dont l\'opération est de 2027 ('.$eRegisterAfter['id'].')'
		);

		$eCash = $cCash->first();

		$this->assertEquals(2, $eCash['operations'], 'deux opérations à importer : ni l\'importée, ni le brouillard, ni le solde initial');
		$this->assertEquals('2026-03-01', $eCash['firstDate'], 'la première à importer suit l\'opération déjà importée');

	}

	public function testCloseRefusedOnRegisterNotClosed(): void {

		$eFinancialYear = $this->getFinancialYear();

		$eRegister = $this->createRegister('2026-01-01', 100.0);
		\cash\RegisterLib::close($eRegister, '2026-12-30');

		$this->assertRefusals($eFinancialYear, ['notClosedCashRegister']);

	}

	public function testCloseRefusedOnCashNotImported(): void {

		$eFinancialYear = $this->getFinancialYear();

		$eRegister = $this->createRegister('2026-01-01', 100.0, hasAccounts: TRUE);
		$this->createOperation($eRegister, '2026-06-01');
		\cash\RegisterLib::close($eRegister, '2026-12-31');

		$this->assertRefusals($eFinancialYear, ['notClosedCashImport']);

	}

	/**
	 * La clôture qui ne refuse pas va au bout, et régénère des documents hors de la base, que le
	 * rollback ne défait pas : elle n'est appelée qu'une fois la caisse établie en retard.
	 */
	private function assertRefusals(FinancialYear $eFinancialYear, array $refusals): void {

		$isLate = (
			ClosingLib::getRegistersToClose($eFinancialYear)->notEmpty() or
			ClosingLib::getCashToImport($eFinancialYear)->notEmpty()
		);

		$this->assertTrue($isLate, 'la caisse est en retard sur l\'exercice avant de demander la clôture');

		if($isLate === FALSE) {
			return;
		}

		$fw = new \FailWatch();

		$this->assertFalse(ClosingLib::closeFinancialYear($this->eStructure, $eFinancialYear), 'clôture refusée');

		$this->assertEquals(
			array_map(fn(string $refusal) => 'FinancialYear::'.$refusal, $refusals),
			array_column($fw->get(), 1),
			'refusée pour la seule raison de caisse que le cas pose'
		);

	}

	private function getFinancialYear(): FinancialYear {

		$this->assertEquals(0, \cash\Register::model()->count(), 'aucun journal de caisse sur la structure '.static::STRUCTURE.' avant le cas');

		return $this->financialYearByYear('2026');

	}

	private function createOperation(\cash\Register $eRegister, string $date, bool $validate = FALSE): \cash\Cash {

		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => \cash\Cash::CREDIT,
			'source' => \cash\Cash::SELL_MANUAL,
			'amountIncludingVat' => 12.5,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]);

		\cash\CashLib::create($eCash);

		if($validate) {
			\cash\CashLib::validateUntilDate($eRegister, $date);
		}

		return $eCash;

	}

}
?>
