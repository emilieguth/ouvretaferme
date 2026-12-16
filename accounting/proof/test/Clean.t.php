<?php
namespace proof;

/**
 * La passe de nuit des justificatifs (`proof/cron/clean`) : une structure en échec n'arrête pas les
 * suivantes, son erreur est enregistrée, et la transaction qu'elle laisse ouverte est refermée avant de
 * passer à la suivante.
 *
 * L'erreur se lit sur ce que `ErrorPhpLib` écrit en ligne de commande, son enregistrement en base étant
 * coupé le temps du cas.
 *
 * Hors de toute transaction de test : le `rollBack()` du cron remet la pile à zéro et annulerait la
 * transaction du test avec lui. Rien n'est écrit, la structure en échec ne fait qu'ouvrir une
 * transaction et lever. Deux structures comptables du décor servent de parc, seule leur connexion
 * est éprouvée.
 *
 * Lancement : dev/test package=proof file=Clean
 */
class CleanTest extends \Test {

	public function testFailureDoesNotStop(): void {

		$cStructure = \structure\Structure::model()
			->select(['id', 'version', 'type', 'producerType', 'membership'])
			->whereId('IN', [\structure\FixtureLib::F1, \structure\FixtureLib::F2])
			->sort(['id' => SORT_ASC])
			->getCollection();

		$this->assertEquals(2, $cStructure->count(), 'les structures du décor existent');

		$visited = [];

		$saveError = \dev\ErrorPhpLib::$saveError;
		\dev\ErrorPhpLib::saveError(FALSE);

		ob_start();

		try {

			$failed = ProofLib::cleanStructures($cStructure, function(\structure\Structure $eStructure) use(&$visited) {

				if($eStructure['id'] === \structure\FixtureLib::F1) {
					Proof::model()->beginTransaction();
					throw new \Exception('Panne simulée de la passe des justificatifs');
				}

				$visited[] = $eStructure['id'];

				$this->assertFalse(Proof::model()->inTransaction(), 'la structure suivante part sans la transaction laissée ouverte');

			});

		} finally {
			$output = ob_get_clean();
			\dev\ErrorPhpLib::saveError($saveError);
		}

		$this->assertEquals(1, $failed, 'une structure en échec');
		$this->assertEquals([\structure\FixtureLib::F2], $visited, 'la structure suivante est passée');
		$this->assertEquals(1, substr_count($output, 'Panne simulée de la passe des justificatifs'), 'l\'erreur est remise à la chaîne d\'erreur, qui l\'écrit en ligne de commande');

	}

}
?>
