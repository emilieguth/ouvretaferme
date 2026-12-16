<?php
namespace cash;

/**
 * Une écriture isolée de l'import (`TransactionLib::runIsolated()`) ne défait pas la transaction de son appelant.
 *
 * Le cadriciel n'a pas de point de sauvegarde : un `rollBack()` vide toute la pile. Avalé sous la transaction
 * d'un appelant, il emportait ce que l'appelant avait écrit et laissait ses écritures suivantes partir hors
 * transaction. Le 31/10/2026, un refus pendant un import de `SumupPayoutTest` a ainsi validé dans la base du
 * décor trois versements et le dernier régime posé par le test.
 *
 * Aucune table n'est lue ni écrite : seule la pile des transactions est éprouvée, et `tearDown()` vérifie
 * qu'elle revient à l'étage du test.
 *
 * Lancement : dev/test package=cash file=TransactionIsolated
 */
class TransactionIsolatedTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return Transaction::model();
	}

	public function testRefusalUnderCallerTransactionReachesTheCaller(): void {

		$runIsolated = new \ReflectionMethod(TransactionLib::class, 'runIsolated');

		try {

			$runIsolated->invoke(NULL, 'cash\TransactionIsolatedTest', [], fn() => throw new \NotExpectedAction());
			$this->assertTrue(FALSE, 'le refus remonte à l\'appelant');

		} catch(\NotExpectedAction) {
			// Seul le refus levé par l'écriture est attendu : une méthode renommée lèverait une \ReflectionException
		}

		$this->assertTrue(Transaction::model()->inTransaction(), 'et la transaction de l\'appelant reste ouverte');

	}

}
