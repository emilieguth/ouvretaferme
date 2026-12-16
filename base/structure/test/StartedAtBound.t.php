<?php
namespace structure;

/**
 * Une année de création hors des bornes de la colonne est refusée sous le champ, avec un message qui dit les deux
 * bornes, lues sur le modèle : l'année 1900 était refusée sans aucun texte (glaçon du 2026-11-23), le refus du
 * schéma n'ayant pas d'entrée dans `AlertUi`.
 *
 * Rien n'est lu ni écrit en base : seule la construction de la structure est jouée.
 *
 * Lancement : dev/test package=structure file=StartedAtBound
 */
class StartedAtBoundTest extends \Test {

	public function testOutOfBoundsYearIsRefusedWithBothBounds(): void {

		[$min, $max] = Structure::model()->getPropertyRange('startedAt');

		foreach([$min - 1, $max + 1] as $year) {

			$fw = new \FailWatch();

			$eStructure = new Structure(['type' => Structure::PRODUCER]);
			$eStructure->build(['startedAt'], ['startedAt' => $year], new \PropertyList('update'));

			$this->assertEquals(['Structure::startedAt.check'], array_column($fw->get(), 1), $year.' est refusée par le schéma');

		}

		$message = AlertUi::getError('Structure::startedAt.check', []);

		$this->assertTrue(is_string($message), 'le refus de l\'année de création a son message');
		$this->assertTrue(is_string($message) and str_contains($message, s("de {min} à {max}", ['min' => $min, 'max' => $max])), 'le message dit les deux bornes : « '.$message.' »');

	}

}
?>
