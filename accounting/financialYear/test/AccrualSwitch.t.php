<?php
namespace financialYear;

/**
 * La porte de la comptabilité à l'engagement : Structure::acceptAccrual() et
 * FinancialYear::isAccrualEnabled().
 *
 * La porte est ouverte à toute structure, sauf à celles de FinancialYearSetting::ACCRUAL_STRUCTURE_EXCLUDED.
 * L'exercice n'est en service qu'à deux conditions : son type dit ACCRUAL, et la structure connectée
 * passe la porte. Aucune des deux ne suffit seule.
 *
 * Le côté ouvert s'éprouve sur la structure des tests, le côté fermé sur la première structure
 * exclue, que la porte ne lit que par son identifiant. La liste vidée, comme la copie publique du
 * dépôt la reçoit (`#[\ClosedSource]`), la porte n'a plus de côté fermé, et ce témoin se retire avec
 * elle : les cas rendent la main après le côté ouvert. La structure connectée est remplacée le temps d'une
 * assertion, puis remise, pour que le reste du harnais ne s'en ressente pas.
 *
 * Lancement : dev/test package=financialYear file=AccrualSwitch
 */
class AccrualSwitchTest extends \account\AccountingTest {

	// NULL dans la copie publique du dépôt, qui vide la liste (`#[\ClosedSource]`)
	private const STRUCTURE_OUTSIDE = FinancialYearSetting::ACCRUAL_STRUCTURE_EXCLUDED[0] ?? NULL;

	/** La porte sur la structure : ouverte, sauf aux structures exclues. */
	public function testGateClosedOnlyToExcluded(): void {

		$eStructureOutside = new \structure\Structure(['id' => self::STRUCTURE_OUTSIDE]);

		$this->assertFalse(in_array($this->eStructure['id'], FinancialYearSetting::ACCRUAL_STRUCTURE_EXCLUDED), 'la structure des tests n\'est pas exclue : c\'est elle qui éprouve le côté ouvert');

		$this->assertTrue($this->eStructure->acceptAccrual(), 'une structure qui n\'est pas exclue passe la porte');

		if(self::STRUCTURE_OUTSIDE === NULL) {
			$this->assertTrue(new \structure\Structure(['id' => $this->eStructure['id'] + 1])->acceptAccrual(), 'sans structure exclue, toute structure passe la porte');
			return;
		}

		$this->assertFalse($eStructureOutside->acceptAccrual(), 'une structure exclue ne passe pas');

	}

	/** L'exercice en service : le type ET la porte. */
	public function testEnabledNeedsTypeAndGate(): void {

		$eFinancialYearAccrual = new FinancialYear(['id' => 1, 'accountingType' => FinancialYear::ACCRUAL]);
		$eFinancialYearCash = new FinancialYear(['id' => 2, 'accountingType' => FinancialYear::CASH]);

		$this->assertTrue($eFinancialYearAccrual->isAccrualAccounting(), 'le type dit engagement');
		$this->assertTrue($eFinancialYearAccrual->isAccrualEnabled(), 'sur la structure des tests, l\'engagement est en service');
		$this->assertFalse($eFinancialYearCash->isAccrualEnabled(), 'un exercice de trésorerie n\'est jamais en service, porte ouverte ou non');

		if(self::STRUCTURE_OUTSIDE === NULL) {
			$this->assertTrue(new \structure\Structure(['id' => $this->eStructure['id'] + 1])->acceptAccrual(), 'sans structure exclue, toute structure passe la porte');
			return;
		}

		$eStructureConnected = \structure\Structure::getConnected();

		\structure\Structure::setConnected(new \structure\Structure(['id' => self::STRUCTURE_OUTSIDE]));

		try {
			$this->assertTrue($eFinancialYearAccrual->isAccrualAccounting(), 'exclue, le type dit toujours engagement : les lecteurs d\'avant la porte ne changent pas');
			$this->assertFalse($eFinancialYearAccrual->isAccrualEnabled(), 'exclue, l\'engagement n\'est pas en service');
		} finally {
			\structure\Structure::setConnected($eStructureConnected);
		}

		$this->assertTrue($eFinancialYearAccrual->isAccrualEnabled(), 'la structure connectée est bien remise');

	}

}
?>
