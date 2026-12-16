<?php
namespace featureFixture;

/**
 * Deux fonctionnalités déclarées et nommées par un package qui n'est pas le moteur, comme un package le fait pour
 * `\structure\FeatureLib` : l'une lancée, l'autre en bêta pour la seule structure F1 du décor. Le package
 * `featureFixture` n'existe pas, et n'entre donc ni dans `\Package::getList()` ni dans la production.
 * Ce fichier est chargé par `require_once` depuis `Feature.t.php`, le lanceur ne prenant que les `.t.php`,
 * et l'observateur n'est inscrit que le temps d'un cas.
 */
class StructureObserverLib {

	const LAUNCHED = 'featureFixture-launched';
	const BETA = 'featureFixture-beta';

	public static function getFeatures(): array {

		return [
			self::LAUNCHED => [
				'launched' => TRUE,
				'accepts' => fn(\structure\Structure $eStructure): bool => FALSE,
			],
			self::BETA => [
				'launched' => FALSE,
				'accepts' => fn(\structure\Structure $eStructure): bool => ($eStructure['id'] === \structure\FixtureLib::F1),
			],
		];

	}

}

class StructureObserverUi {

	public static function getFeatureLabels(): array {

		return [
			StructureObserverLib::LAUNCHED => 'Fonctionnalité lancée',
			StructureObserverLib::BETA => 'Fonctionnalité en bêta',
		];

	}

}
?>
