<?php
namespace taxReturn;

class DataObserverLib {

	public static function getAnonymizeTruncate(): array {

		return [
			'taxReturn\\Deposit' => [\data\AnonymizeSetting::TRUNCATE_EXCEPT_7, 'liasses déposées, dont la photo en json porte les associés en entier et ne se réécrit pas valeur par valeur ; sans dépôt, la liasse redevient un brouillon'],
		];

	}

	public static function getAnonymizeRules(): array {

		return [
			'taxReturn\\Associate' => [
				'lastName' => [\data\AnonymizeSetting::FAKE, 'nom d\'un associé', 'Nom'],
				'usageName' => [\data\AnonymizeSetting::CLEAR, 'nom d\'usage d\'un associé'],
				'firstNames' => [\data\AnonymizeSetting::FAKE, 'prénoms d\'un associé', 'Prénom'],
				'birthDate' => [\data\AnonymizeSetting::CLEAR, 'date de naissance d\'un associé'],
				'birthCity' => [\data\AnonymizeSetting::CLEAR, 'lieu de naissance'],
				'birthDepartment' => [\data\AnonymizeSetting::CLEAR, 'lieu de naissance'],
				'legalName' => [\data\AnonymizeSetting::CLEAR, 'raison sociale d\'un associé'],
				'siren' => [\data\AnonymizeSetting::CLEAR, 'SIREN d\'un associé'],
				'street1' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un associé'],
				'street2' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un associé'],
				'postcode' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un associé'],
				'city' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'un associé'],
			],
			'taxReturn\\Entry' => [
				'code' => [\data\AnonymizeSetting::KEEP, 'code de case de la liasse'],
				'key' => [\data\AnonymizeSetting::KEEP, 'clé de ligne pré-calculée'],
				'label' => [\data\AnonymizeSetting::KEEP, 'libellé de ligne'],
				'text' => [\data\AnonymizeSetting::CLEAR, 'valeur texte d\'une case, qui peut nommer une personne'],
				'computedText' => [\data\AnonymizeSetting::CLEAR, 'valeur texte d\'une case, qui peut nommer une personne'],
			],
			'taxReturn\\Subsidiary' => [
				'legalName' => [\data\AnonymizeSetting::FAKE, 'raison sociale d\'une filiale', 'Filiale'],
				'siren' => [\data\AnonymizeSetting::CLEAR, 'SIREN d\'une filiale'],
				'street1' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'une filiale'],
				'street2' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'une filiale'],
				'postcode' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'une filiale'],
				'city' => [\data\AnonymizeSetting::CLEAR, 'adresse d\'une filiale'],
			],
		];

	}

}
?>
