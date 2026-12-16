<?php
namespace help;

class DataObserverLib {

	public static function getAnonymizeTruncate(): array {

		return [
			'help\\File' => [\data\AnonymizeSetting::TRUNCATE_ALL, 'pièces jointes aux demandes d\'aide comptable, dont des FEC complets'],
			'help\\Message' => [\data\AnonymizeSetting::TRUNCATE_ALL, 'échanges entre une structure et l\'équipe, qui citent associés, comptes et montants'],
		];

	}

}
?>
