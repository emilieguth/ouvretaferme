<?php
namespace financialYear;

/**
 * Le mode de tenue de la comptabilité se fige à la première écriture.
 *
 * Basculer un exercice du plan comptable au livre des recettes, ou l'inverse, change la nature de
 * ce qui s'y saisit. Rien ne reprend les écritures déjà enregistrées : elles resteraient telles
 * quelles sous un mode qui ne les décrit plus. Le champ était pourtant modifiable tant que
 * l'exercice n'était pas clos.
 *
 * La garde tient dans getPropertiesUpdate() : ce qui n'y est pas n'est jamais construit, POST forgé
 * compris. L'écran grise le champ de son côté, mais c'est cette liste qui fait foi.
 *
 * Lancement : dev/test package=financialYear file=AccountingModeLock
 */
class AccountingModeLockTest extends \account\AccountingTest {

	private function getProperties(int $nOperation, bool $closed = FALSE): array {

		$eFinancialYear = clone FinancialYearLib::getCurrentOpenFinancialYear();

		// isClosed() exige les deux : un statut seul ne ferme pas l'exercice.
		$eFinancialYear['status'] = $closed ? FinancialYear::CLOSE : FinancialYear::OPEN;
		$eFinancialYear['closeDate'] = $closed ? date('Y-m-d') : NULL;
		$eFinancialYear['nOperation'] = $nOperation;

		return (FinancialYearLib::getPropertiesUpdate())($eFinancialYear);

	}

	public function testWithoutOperationTheModeStaysEditable(): void {

		$properties = $this->getProperties(0);

		$this->assertEquals(TRUE, in_array('accountingMode', $properties, TRUE), 'sans écriture, le mode se change encore');
		$this->assertEquals(TRUE, in_array('accountingType', $properties, TRUE), 'et le type aussi');

	}

	public function testOneOperationLocksTheMode(): void {

		$properties = $this->getProperties(1);

		$this->assertEquals(FALSE, in_array('accountingMode', $properties, TRUE), 'une seule écriture fige le mode');
		$this->assertEquals(FALSE, in_array('accountingType', $properties, TRUE), 'le type suit le mode et se fige avec lui');

	}

	/** Le reste du formulaire continue de vivre : seules ces deux propriétés se ferment. */
	public function testTheOtherPropertiesStayEditable(): void {

		$properties = $this->getProperties(12);

		foreach(['taxSystem', 'legalCategory', 'gaecFormat', 'associates'] as $property) {
			$this->assertEquals(TRUE, in_array($property, $properties, TRUE), $property.' reste modifiable');
		}

	}

	/** Un exercice clos garde sa liste réduite, la garde ne s'y substitue pas. */
	public function testClosedFinancialYearIsUnchanged(): void {

		$properties = $this->getProperties(0, closed: TRUE);

		$this->assertEquals(['incomeTax', 'gaecFormat', 'associates'], $properties, 'un exercice clos ne rouvre que l\'impôt, qui ne touche aucune écriture');

	}

	/**
	 * Sans nOperation posé sur l'élément, la liste ne s'ouvre pas à l'aveugle : elle compte
	 * elle-même. L'API et la page le posent, un appelant tiers ne le fait pas forcément.
	 */
	public function testMissingCountIsQueried(): void {

		$eFinancialYear = clone FinancialYearLib::getCurrentOpenFinancialYear();
		$eFinancialYear['status'] = FinancialYear::OPEN;
		$eFinancialYear['closeDate'] = NULL;

		$expected = (\journal\OperationLib::countByFinancialYear($eFinancialYear) === 0);
		$properties = (FinancialYearLib::getPropertiesUpdate())($eFinancialYear);

		$this->assertEquals($expected, in_array('accountingMode', $properties, TRUE), 'le compte est interrogé faute d\'être fourni');

	}

}
?>
