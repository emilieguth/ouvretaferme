<?php
namespace account;

/**
 * Au livre des recettes, le champ de compte ne propose qu'une liste fermée (`AccountLib::applySearch()`). Un
 * apport ou un retrait de l'exploitant s'y écrit au compte que porte la forme de la structure, comme dans le
 * cahier de caisse (`Cash::getPrivateAccount()`) : le 108 pour une entreprise individuelle, un compte courant
 * d'associé pour une société. Une EI à qui la liste proposait le 4551 et jamais le 108 passait son fonds de
 * caisse en recette (cas relevé le 05/11/2026).
 *
 * Sur F1, exercice 2026 passé au livre des recettes.
 *
 * Lancement : dev/test package=account file=CashReceiptsOwnerAccount
 */
class CashReceiptsOwnerAccountTest extends AccountingTest {

	public function testIndividualIsOfferedOwnerAccount(): void {

		$classes = $this->getProposedClasses(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

		$this->assertTrue(in_array((string)AccountSetting::OWNER_S_ACCOUNT_CLASS, $classes, TRUE), 'le 108 est proposé à une entreprise individuelle');
		$this->assertEquals([], $this->getAssociateClasses($classes), 'aucun compte courant d\'associé ne l\'est');
		$this->assertTrue(in_array((string)AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS, $classes, TRUE), 'les comptes du livre restent proposés');

	}

	public function testCompanyIsOfferedAssociateAccounts(): void {

		// 5499 : société à responsabilité limitée, une forme qui n'est pas l'entreprise individuelle
		$classes = $this->getProposedClasses(5499);

		$this->assertFalse(in_array((string)AccountSetting::OWNER_S_ACCOUNT_CLASS, $classes, TRUE), 'le 108 n\'est pas proposé à une société');
		$this->assertTrue(count($this->getAssociateClasses($classes)) > 0, 'les comptes courants d\'associés le sont');
		$this->assertTrue(in_array((string)AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS, $classes, TRUE), 'les comptes du livre restent proposés');

	}

	private function getProposedClasses(int $legalCategory): array {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Sans build() : l'écran de l'exercice ne change ni sa tenue ni sa forme une fois qu'il porte des écritures,
		// et c'est ce décor que le test éprouve
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS,
			'accountingType' => \financialYear\FinancialYear::CASH,
			'legalCategory' => $legalCategory,
		]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$search = new \Search([
			'forReceiptAccounting' => TRUE,
			'vatOnDebits' => FALSE,
			'financialYear' => \financialYear\FinancialYearLib::getById($eFinancialYear['id']),
			'visible' => TRUE,
			'status' => Account::ACTIVE,
		]);

		return array_values(AccountLib::getAll($search, '')->getColumn('class'));

	}

	private function getAssociateClasses(array $classes): array {
		return array_values(array_filter($classes, fn(string $class) => str_starts_with($class, AccountSetting::ASSOCIATE_ACCOUNT_CLASS)));
	}

}
?>
