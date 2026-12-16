<?php
namespace account;

/**
 * Au livre des recettes, le champ de compte se cherche par un mot ou par un numéro, dans les seuls comptes du livre
 * (`\journal\CashReceiptsBookLib::getClasses()`). Un mot trouve aussi les comptes des catégories d'achat qui le portent
 * (`\company\NatureLib::getAccountsByWord()`), placés après ceux que leur nom trouve, avec leur catégorie : une
 * structure qui cherche « lubrifiant » ne connaît pas le nom du compte des carburants.
 *
 * Sur F1, exercice 2026 passé au livre des recettes, dans la transaction du test.
 *
 * Lancement : dev/test package=account file=CashReceiptsAccountSearch
 */
class CashReceiptsAccountSearchTest extends AccountingTest {

	public function testEachRegimeAWordFindsTheAccountsOfItsCategory(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eFinancialYear = $this->setRegime($accountingMode, $hasVat);

			if($eFinancialYear->isCashReceipts() === FALSE) {
				$classes = $this->search($eFinancialYear, '401', FALSE)['classes'];
				$this->assertTrue(count(array_filter($classes, fn(string $class) => str_starts_with($class, '401'))) > 0, $regime.' : à l\'engagement, la liste n\'est pas bornée au livre');
				return;
			}

			$natures = \company\NatureLib::getAccountsByWord('lubrifiant', $eFinancialYear['plan'], $eFinancialYear['legalCategory']);
			$this->assertTrue($natures !== [], $regime.' : le mot appartient à une catégorie d\'achat');

			$result = $this->search($eFinancialYear, 'lubrifiant', FALSE, array_keys($natures));

			[$cAccountName, $cAccountNature, $naturesKept] = AccountLib::extractByNature($result['cAccount'], 'lubrifiant', $natures);

			$this->assertTrue($cAccountNature->notEmpty(), $regime.' : des comptes sont trouvés par leur catégorie');
			$this->assertEquals($cAccountNature->count(), count($naturesKept), $regime.' : chacun porte sa catégorie');

			foreach($cAccountNature as $eAccount) {
				$this->assertTrue(\journal\CashReceiptsBookLib::acceptAccount($eAccount['class'], FALSE, FALSE, $eFinancialYear->isIndividual()), $regime.' : '.$eAccount['class'].' est un compte du livre');
			}

			foreach($cAccountName as $eAccount) {
				$this->assertTrue(str_contains(toFqn($eAccount['class'].' '.$eAccount['description'], ' '), 'lubrifiant'), $regime.' : '.$eAccount['class'].' est trouvé par son nom');
			}

		});

	}

	public function testEachRegimeTheBookListsItsAccountsOnly(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($accountingMode !== \financialYear\FinancialYear::CASH_RECEIPTS) {
				return;
			}

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eFinancialYear = $this->setRegime($accountingMode, $hasVat);

			$this->assertTrue(in_array(AccountSetting::BANK_LOANS_CLASS, $this->search($eFinancialYear, '164', FALSE)['classes'], TRUE), $regime.' : un emprunt se trouve par son numéro');

			$classes = $this->search($eFinancialYear, '', FALSE)['classes'];

			foreach($classes as $class) {
				$this->assertTrue(\journal\CashReceiptsBookLib::acceptAccount($class, FALSE, FALSE, $eFinancialYear->isIndividual()), $regime.' : '.$class.' est un compte du livre');
			}

			foreach(['401', '580', '681', '603'] as $prefix) {
				$this->assertEquals([], array_values(array_filter($classes, fn(string $class) => str_starts_with($class, $prefix))), $regime.' : aucun '.$prefix.' n\'est proposé');
			}

			$this->assertEquals([], array_values(array_filter($classes, fn(string $class) => str_starts_with($class, AccountSetting::CASH_SUB_ACCOUNT_CLASS) and $class !== AccountSetting::CASH_SUB_ACCOUNT_CLASS)), $regime.' : aucun cahier de caisse n\'est proposé');

			$classesBank = $this->search($eFinancialYear, '58', TRUE)['classes'];
			$this->assertTrue(count(array_filter($classesBank, fn(string $class) => str_starts_with($class, (string)AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS))) > 0, $regime.' : depuis la banque, le virement interne est proposé');

		});

	}

	/**
	 * Un apport ou un retrait de l'exploitant se propose au compte que porte sa forme, la même définition que
	 * la saisie refuse ensuite (`CashReceiptsBookLib::getClasses()`). La forme se pose sur l'exercice que
	 * reçoit la recherche, qui ne lit qu'elle.
	 */
	public function testEachRegimeTheBookFollowsTheLegalForm(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($accountingMode !== \financialYear\FinancialYear::CASH_RECEIPTS) {
				return;
			}

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eFinancialYear = $this->setRegime($accountingMode, $hasVat);
			$startsWith = fn(array $classes, string $prefix) => array_values(array_filter($classes, fn(string $class) => str_starts_with($class, $prefix)));

			$eFinancialYear['legalCategory'] = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;
			$classes = $this->search($eFinancialYear, '', FALSE)['classes'];

			$this->assertTrue($startsWith($classes, (string)AccountSetting::OWNER_S_ACCOUNT_CLASS) !== [], $regime.' : une entreprise individuelle se voit proposer le compte de l\'exploitant');
			$this->assertEquals([], $startsWith($classes, (string)AccountSetting::CAPITAL_CLASS), $regime.' : mais pas le capital');
			$this->assertEquals([], $startsWith($classes, AccountSetting::ASSOCIATE_ACCOUNT_CLASS), $regime.' : ni un compte courant d\'associé');

			// Société à responsabilité limitée, au répertoire des entreprises
			$eFinancialYear['legalCategory'] = 5499;
			$classes = $this->search($eFinancialYear, '', FALSE)['classes'];

			$this->assertEquals([], $startsWith($classes, (string)AccountSetting::OWNER_S_ACCOUNT_CLASS), $regime.' : une société ne se voit pas proposer le compte de l\'exploitant');
			$this->assertTrue($startsWith($classes, (string)AccountSetting::CAPITAL_CLASS) !== [], $regime.' : mais le capital');

		});

	}

	/** @return array{cAccount: \Collection, classes: string[]} */
	private function search(\financialYear\FinancialYear $eFinancialYear, string $query, bool $fromBank, array $natureAccounts = []): array {

		$search = new \Search([
			'forReceiptAccounting' => $eFinancialYear->isCashReceipts(),
			'vatOnDebits' => FALSE,
			'fromBank' => $fromBank,
			'natureAccounts' => $natureAccounts,
			'financialYear' => $eFinancialYear,
			'visible' => TRUE,
			'status' => Account::ACTIVE,
		]);

		$cAccount = AccountLib::getAll($search, $query);

		return ['cAccount' => $cAccount, 'classes' => array_values($cAccount->getColumn('class'))];

	}

	private function setRegime(string $accountingMode, bool $hasVat): \financialYear\FinancialYear {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Sans build() : l'écran de l'exercice ne change pas la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		]);

		// Sans build() : l'assujettissement se choisit dans la configuration, le cas ne lit que la recherche
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		return \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

	}

}
?>
