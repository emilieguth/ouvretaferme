<?php
namespace bank;

class StructureObserverLib {

	// Le code de la banque et le BIC désignent l'établissement et l'agence de la structure copiée,
	// l'identifiant d'une opération dans son relevé désigne un mouvement réel
	public static function getDemoPropertiesExclude(): array {

		return [
			'bank\\BankAccount' => ['bic'],
			'bank\\Cashflow' => ['fitid'],
			'bank\\Import' => ['bankId'],
		];

	}

}
?>
