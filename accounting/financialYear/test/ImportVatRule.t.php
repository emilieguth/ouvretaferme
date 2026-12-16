<?php
namespace financialYear;

/**
 * Règle de TVA déduite du compte (\account\AccountLib::getVatRule()), partagée par les imports et la saisie.
 *
 * Sans `vatRule`, une écriture n'existe pas pour la déclaration : \vat\VatLib::getTurnoverOperations()
 * ne retient que VAT_STD et VAT_STD_COLLECTED, et getForCheck() filtre les lignes de TVA sur la même
 * colonne. Un compte de vente qui ressortirait sans règle ferait disparaître le chiffre d'affaires
 * importé de la CA3 / CA12 — c'est ce que faisait l'import FEC, qui ne posait pas la colonne.
 *
 * Lancement : dev/test package=financialYear file=ImportVatRule
 */
class ImportVatRuleTest extends \account\AccountingTest {

	private FinancialYear $eFinancialYear;

	public function init(): void {

		parent::init();

		$this->eFinancialYear = FinancialYearLib::getAll()->first();

	}

	private function getVatRule(string $class): ?string {

		$eAccount = \account\Account::model()
			->select(['id', 'class', 'vatClass'])
			->whereFinancialYear($this->eFinancialYear)
			->whereClass($class)
			->get();

		if($eAccount->empty()) {
			throw new \Exception('Compte '.$class.' absent du plan de la structure de référence');
		}

		return \account\AccountLib::getVatRule($this->eStructure, $eAccount, $this->eFinancialYear, $this->eFinancialYear['startDate']);

	}

	/** Le cas qui décide de l'entrée dans le chiffre d'affaires déclaré. */
	public function testProductAccountIsCollected(): void {

		$this->assertEquals(\journal\Operation::VAT_STD_COLLECTED, $this->getVatRule('701'));

	}

	public function testChargeAccountIsDeductible(): void {

		$this->assertEquals(\journal\Operation::VAT_STD_DEDUCTIBLE, $this->getVatRule('601'));

	}

	/**
	 * Les cotisations personnelles de l'exploitant sont hors champ, comme le sous-compte d'un associé, qui
	 * suit la racine 646 du plan agricole sans que le plan de la structure le porte.
	 */
	public function testPersonalSocialChargeIsOutOfScope(): void {

		$this->assertEquals(\journal\Operation::VAT_HC, $this->getVatRule(\account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS));

		$eAccountAssociate = new \account\Account(['class' => '64610000', 'vatClass' => NULL]);

		$this->assertEquals(\journal\Operation::VAT_HC, \account\AccountLib::getVatRule($this->eStructure, $eAccountAssociate, $this->eFinancialYear, $this->eFinancialYear['startDate']));

	}

	/**
	 * Salaires, rémunération de l'exploitant et charges de sécurité sociale, mutuelle à part, sont hors champ
	 * comme 646, là où la classe 6 les rangeait en TVA déductible. Le numéro d'une structure (64111000) suit
	 * sa racine.
	 */
	public function testPayrollChargeIsOutOfScope(): void {

		foreach([\account\AccountSetting::EMPLOYEE_SALARY_CLASS, '6411', \account\AccountSetting::EMPLOYEE_SOCIAL_CHARGE_CLASS, '6451'] as $class) {
			$this->assertEquals(\journal\Operation::VAT_HC, $this->getVatRule($class), $class);
		}

		foreach(['64111000', '64400000', '64500000'] as $class) {

			$eAccount = new \account\Account(['class' => $class, 'vatClass' => NULL]);

			$this->assertEquals(\journal\Operation::VAT_HC, \account\AccountLib::getVatRule($this->eStructure, $eAccount, $this->eFinancialYear, $this->eFinancialYear['startDate']), $class);

		}

	}

	/** Une cotisation de mutuelle paie une assurance : exonérée comme 616, et non hors champ comme le reste du 645. */
	public function testMutualChargeIsExempt(): void {

		$this->assertEquals(\journal\Operation::VAT_0, $this->getVatRule(\account\AccountSetting::EMPLOYEE_MUTUAL_CHARGE_CLASS));

		$eAccount = new \account\Account(['class' => '64520000', 'vatClass' => NULL]);

		$this->assertEquals(\journal\Operation::VAT_0, \account\AccountLib::getVatRule($this->eStructure, $eAccount, $this->eFinancialYear, $this->eFinancialYear['startDate']));

	}

	/**
	 * Écritures d'inventaire, impôts, reclassements et répartitions de résultat sont hors champ, sous-comptes
	 * compris. Les taxes spécifiques (634) et les autres charges sociales (6471) restent déductibles, comme
	 * un achat (60611) : l'exclusion du 634 précède sa racine 63 dans la table.
	 */
	public function testNoOperationAccountIsOutOfScope(): void {

		$classes = [
			'603' => \journal\Operation::VAT_HC, '6031' => \journal\Operation::VAT_HC,
			'71' => \journal\Operation::VAT_HC, '712' => \journal\Operation::VAT_HC, '71300000' => \journal\Operation::VAT_HC,
			'68' => \journal\Operation::VAT_HC, '68112000' => \journal\Operation::VAT_HC,
			'78' => \journal\Operation::VAT_HC, '781' => \journal\Operation::VAT_HC,
			'79' => \journal\Operation::VAT_HC, '791' => \journal\Operation::VAT_HC,
			'63' => \journal\Operation::VAT_HC, '6311' => \journal\Operation::VAT_HC, '6352' => \journal\Operation::VAT_HC,
			'69' => \journal\Operation::VAT_HC, '695' => \journal\Operation::VAT_HC,
			'649' => \journal\Operation::VAT_HC, '6472' => \journal\Operation::VAT_HC,
			'654' => \journal\Operation::VAT_HC, '655' => \journal\Operation::VAT_HC, '656' => \journal\Operation::VAT_HC,
			'657' => \journal\Operation::VAT_HC, '666' => \journal\Operation::VAT_HC,
			'764' => \journal\Operation::VAT_0, '76400000' => \journal\Operation::VAT_0,
			'634' => \journal\Operation::VAT_STD_DEDUCTIBLE, '6341' => \journal\Operation::VAT_STD_DEDUCTIBLE,
			'6471' => \journal\Operation::VAT_STD_DEDUCTIBLE, '60611' => \journal\Operation::VAT_STD_DEDUCTIBLE,
		];

		foreach($classes as $class => $rule) {

			$eAccount = new \account\Account(['class' => (string)$class, 'vatClass' => NULL]);

			$this->assertEquals($rule, \account\AccountLib::getVatRule($this->eStructure, $eAccount, $this->eFinancialYear, $this->eFinancialYear['startDate']), (string)$class);

		}

	}

	/** Les lignes de TVA elles-mêmes sont filtrées sur vatRule par VatLib::getForCheck(). */
	public function testVatCollectedAccount(): void {

		$this->assertEquals(\journal\Operation::VAT_STD_COLLECTED, $this->getVatRule('44571'));

	}

	public function testVatDeductibleAccount(): void {

		$this->assertEquals(\journal\Operation::VAT_STD_DEDUCTIBLE, $this->getVatRule('44566'));

	}

	/**
	 * Capitaux, stocks et trésorerie ne sont jamais des opérations taxables : aucune règle ne leur est
	 * posée, pas même « hors champ » — ils ne relèvent pas du champ de la TVA.
	 */
	public function testCapitalAccountHasNoRule(): void {

		$this->assertEquals(NULL, $this->getVatRule('10'));

	}

	public function testStockAccountHasNoRule(): void {

		$this->assertEquals(NULL, $this->getVatRule('31'));

	}

	public function testFinancialAccountHasNoRule(): void {

		$this->assertEquals(NULL, $this->getVatRule('512'));

	}

	/** La classe 2 reste dans le champ : une acquisition d'immo porte sa TVA déductible (44562). */
	public function testAssetVatAccountKeepsRule(): void {

		$this->assertEquals(\journal\Operation::VAT_STD_DEDUCTIBLE, $this->getVatRule('44562'));

	}

	/** Compte inconnu au moment de l'import : rien à déduire, plutôt que de déduire faux. */
	public function testUnknownAccountHasNoRule(): void {

		$this->assertEquals(
			NULL,
			\account\AccountLib::getVatRule($this->eStructure, new \account\Account(), $this->eFinancialYear, $this->eFinancialYear['startDate'])
		);

	}

}
?>
