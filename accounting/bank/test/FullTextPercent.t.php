<?php
namespace bank;

/**
 * Un mot fait du seul signe « % », comme celui d'un libellé bancaire « REMISE 10 % », ne fait plus lever
 * les recherches plein texte. Le mode booléen d'InnoDB refuse en erreur de syntaxe le terme `*%*`, que
 * chaque recherche bâtissait autour du mot : le panneau « Rapprocher » d'une opération levait ainsi en
 * production, et les champs de recherche des opérations, des écritures, des justificatifs, des comptes et
 * des produits levaient de même.
 *
 * Chaque recherche reçoit un mot de « % » seul, en fin puis en tête, la recherche de comptes ne lisant que
 * le premier mot, puis un « % » collé à un opérateur qu'elle retire déjà, puis trois « % », la recherche
 * de justificatifs écartant les mots de moins de trois signes. Les deux premières formes sont celles qui
 * levaient sur les 8 836 paires de caractères ASCII imprimables passées en dev. Le test juge que la requête part sans erreur : ce qu'elle trouve dépend du décor de la structure hôte,
 * une recherche de comptes lisant aussi le mot par LIKE.
 *
 * Lancement : dev/test package=bank file=FullTextPercent
 */
class FullTextPercentTest extends BankFixtureTest {

	const MEMOS = ['REMISE 10 %', 'TAUX (%)', '% REMISE', 'TAUX %%%'];

	private function assertSearches(\Closure $search): void {

		foreach(self::MEMOS as $memo) {

			$error = NULL;

			try {
				$search($memo);
			} catch(\PDOException $e) {
				$error = $e->getMessage();
			}

			$this->assertEquals(NULL, $error, $memo);

		}

	}

	public function testReconciliationByMemo(): void {

		$this->assertSearches(fn(string $memo) => ReconciliationLib::findProbableCustomerByMemo($this->eStructure, $memo, NULL));
		$this->assertSearches(fn(string $memo) => ReconciliationLib::findProbableThirdPartyByMemo($memo));

	}

	public function testCashflowAttachQuery(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->assertSearches(fn(string $memo) => CashflowLib::getForAttachQuery($memo, $this->getFinancialYear()));

	}

	public function testAccountSearch(): void {

		$this->assertSearches(fn(string $memo) => \account\AccountLib::getAll(new \Search(), $memo));
		$this->assertSearches(fn(string $memo) => \company\GenericAccountLib::getAll(new \Search(), $memo));

	}

	public function testOperationSearch(): void {

		$this->assertSearches(fn(string $memo) => \journal\Operation::model()->select(['id'])->where(\journal\OperationLib::getTextMatch($memo))->getCollection(0, 1));

	}

	public function testProofSearch(): void {

		$this->assertSearches(fn(string $memo) => \proof\ProofLib::applySearch(\proof\Proof::model()->select(['id']), new \Search(['text' => $memo]))->getCollection(0, 1));

	}

	public function testProductSearch(): void {

		$this->assertSearches(fn(string $memo) => \product\ProductLib::getFromQuery($memo, $this->eStructure));

	}

}
?>
