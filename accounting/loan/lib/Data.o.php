<?php
namespace loan;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'loan\\Loan' => [
				'name' => [\data\AnonymizeSetting::CLEAR, 'libellé libre d\'un emprunt, qui peut nommer un lieu ou une personne'],
				'accountLabel' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
			],
			'loan\\Reading' => [
				'filename' => [\data\AnonymizeSetting::CLEAR, 'nom du fichier déposé, qui peut nommer la structure'],
				'hash' => [\data\AnonymizeSetting::FAKE_HASH, 'hash d\'un fichier privé du stockage, remplacé par la même empreinte salée que sa ligne de media\\Media, pour que les deux se rejoignent encore', 'loan-document'],
				'values' => [\data\AnonymizeSetting::CLEAR, 'ce qui a été lu sur le document de la banque, nom de la banque et IBAN compris'],
			],
		];

	}

}
?>
