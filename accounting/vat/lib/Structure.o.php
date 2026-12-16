<?php
namespace vat;

class StructureObserverLib {

	// Le BIC d'une demande de remboursement désigne l'établissement et l'agence de la structure copiée
	public static function getDemoPropertiesExclude(): array {

		return [
			'vat\\Declaration' => ['refundBic'],
		];

	}

}
?>
