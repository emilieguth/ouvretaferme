<?php
namespace financialYear;

class StructureObserverLib {

	/**
	 * La liasse fiscale et la comptabilité d'engagement. Les drapeaux de lancement sont des paramètres
	 * pour qu'un test lise chaque fonctionnalité lancée, qu'aucune base ne lance encore. La bêta de
	 * l'engagement est la porte qui l'ouvre à la création d'un exercice (`Structure::acceptAccrual()`) :
	 * une leçon ne doit pas annoncer à une structure ce que cette porte lui refuse, ni l'inverse.
	 */
	public static function getFeatures(bool $taxReturn = FinancialYearSetting::IS_TAX_RETURN_ACTIVE, bool $accrual = FEATURE_ACCOUNTING_ACCRUAL): array {

		return [
			'financialYear-taxReturn' => [
				'launched' => $taxReturn,
				'accepts' => fn(\structure\Structure $eStructure): bool => in_array($eStructure['id'], FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA),
			],
			'financialYear-accrual' => [
				'launched' => $accrual,
				'accepts' => fn(\structure\Structure $eStructure): bool => $eStructure->acceptAccrual(),
			],
		];

	}

	/**
	 * L'identité figée d'un exercice clos est celle de la structure copiée. Toute la colonne part vide,
	 * le pays compris : un exercice sans siret lit la structure de la démonstration, anonymisée en bloc.
	 */
	public static function getDemoPropertiesExclude(): array {

		return [
			'financialYear\\FinancialYear' => FinancialYearLib::IDENTITY,
		];

	}

}
?>
