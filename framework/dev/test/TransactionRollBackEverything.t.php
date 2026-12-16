<?php
namespace dev;

/**
 * `ModuleModel::rollBackEverything()`, que les gestionnaires d'erreur appellent (`Route.php`, `ApiRoute::run()`,
 * `data/upgrade`), remet chaque pile à zéro comme `rollBack()`. Une pile restée haute ferait passer la transaction
 * suivante pour une transaction imbriquée : elle n'atteindrait jamais MySQL, et ses écritures se valideraient une à
 * une.
 *
 * Lancement : dev/test package=dev file=TransactionRollBackEverything
 */
class TransactionRollBackEverythingTest extends \Test {

	public function tearDown(): void {

		\user\User::model()->rollBack();

	}

	public function testStackIsResetAndTheNextTransactionReachesMysql(): void {

		\user\User::model()->beginTransaction();
		\user\User::model()->beginTransaction();

		\ModuleModel::rollBackEverything();

		$this->assertEquals([], array_keys(array_filter(\ModuleModel::getTransactionStates(), fn(array $state) => $state['stack'] > 0 or $state['connection'])), 'une pile ou une connexion reste ouverte');

		\user\User::model()->beginTransaction();

		$this->assertTrue(array_filter(\ModuleModel::getTransactionStates(), fn(array $state) => $state['stack'] === 1 and $state['connection']) !== [], 'la transaction suivante n\'atteint pas MySQL');

	}

}
?>
