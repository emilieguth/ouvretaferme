<?php
namespace company;

class DataObserverLib {

	/**
	 * La colonne qui fait foi pour la règle `REFERENCE` : un libellé de compte qui figure au plan
	 * comptable de référence reste en clair.
	 */
	public static function getAnonymizeReference(): array {
		return [GenericAccount::class, 'description'];
	}

	public static function getAnonymizeTruncate(): array {

		return [
			'company\\ProofEmailHistory' => [\data\AnonymizeSetting::TRUNCATE_ALL, 'journal des e-mails reçus sur les adresses de dépôt, qui porte l\'adresse d\'expéditeurs tiers'],
		];

	}

	public static function getAnonymizeRules(): array {

		return [
			'company\\AccountingHelp' => [
				'softwareOther' => [\data\AnonymizeSetting::KEEP, 'nom d\'un logiciel comptable'],
			],
			'company\\AmortizationDuration' => [
				'class' => [\data\AnonymizeSetting::KEEP, 'numéro de compte du référentiel'],
			],
			'company\\DictionaryItem' => [
				'siren' => [\data\AnonymizeSetting::CLEAR, 'SIREN d\'un fournisseur, qui désigne une personne en entreprise individuelle'],
				'itemKey' => [\data\AnonymizeSetting::FAKE_SLUG, 'clé dérivée du libellé de ligne, qui en garde les noms et les numéros', 'article'],
				'itemName' => [\data\AnonymizeSetting::FAKE, 'libellé de ligne de facture reçue, qui peut nommer une personne ou porter un numéro', 'Article'],
				'sellerName' => [\data\AnonymizeSetting::FAKE, 'nom d\'un fournisseur', 'Fournisseur'],
				'ranking' => [\data\AnonymizeSetting::KEEP, 'codes de fournisseur, de nature et de confiance, pris dans des listes fermées'],
				'natureShared' => [\data\AnonymizeSetting::KEEP, 'code de nature, pris dans la liste de NatureLib'],
				'natureDecided' => [\data\AnonymizeSetting::KEEP, 'code de nature, pris dans la liste de NatureLib'],
				'natureRemoved' => [\data\AnonymizeSetting::KEEP, 'code de nature, pris dans la liste de NatureLib'],
			],
			'company\\DictionaryItemHistory' => [
				'natureBefore' => [\data\AnonymizeSetting::KEEP, 'code de nature, pris dans la liste de NatureLib'],
				'natureAfter' => [\data\AnonymizeSetting::KEEP, 'code de nature, pris dans la liste de NatureLib'],
				'accountNumberProposed' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
				'accountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
			],
			'company\\DictionaryItemStructure' => [
				'nature' => [\data\AnonymizeSetting::KEEP, 'code de nature, pris dans la liste de NatureLib'],
			],
			'company\\ExchangeRate' => [
				'currency' => [\data\AnonymizeSetting::KEEP, 'code ISO 4217 d\'une devise publiée par la BCE'],
			],
			'company\\GenericAccount' => [
				'class' => [\data\AnonymizeSetting::KEEP, 'plan comptable de référence'],
				'description' => [\data\AnonymizeSetting::KEEP, 'plan comptable de référence'],
				'vatClass' => [\data\AnonymizeSetting::KEEP, 'plan comptable de référence'],
			],
			'company\\JournalCode' => [
				'name' => [\data\AnonymizeSetting::KEEP, 'journal de référence'],
				'code' => [\data\AnonymizeSetting::KEEP, 'journal de référence'],
			],
			'company\\NatureAccount' => [
				'nature' => [\data\AnonymizeSetting::KEEP, 'code de nature, pris dans la liste de NatureLib'],
				'accountNumber' => [\data\AnonymizeSetting::ACCOUNT, 'numéro de compte, que la structure peut former sur le nom d\'un tiers'],
			],
			'company\\ProofAddress' => [
				'name' => [\data\AnonymizeSetting::CLEAR, 'partie lisible de l\'adresse de dépôt, formée sur le nom de la structure'],
				'code' => [\data\AnonymizeSetting::SECRET, 'code de l\'adresse de dépôt des justificatifs : qui le connaît dépose dans la structure'],
			],
			'company\\ProofRegister' => [
				'readCurrency' => [\data\AnonymizeSetting::KEEP, 'code de devise'],
				'readNumber' => [\data\AnonymizeSetting::KEEP, 'numéro de facture, fait de chiffres qui passent pour un SIRET', [\data\AnonymizeSetting::RESIDUE_SIRET]],
				'readSiren' => [\data\AnonymizeSetting::CLEAR, 'SIREN lu, qui désigne une personne en entreprise individuelle'],
				'currency' => [\data\AnonymizeSetting::KEEP, 'code de devise'],
				'number' => [\data\AnonymizeSetting::KEEP, 'numéro de facture, fait de chiffres qui passent pour un SIRET', [\data\AnonymizeSetting::RESIDUE_SIRET]],
				'siren' => [\data\AnonymizeSetting::CLEAR, 'SIREN lu, qui désigne une personne en entreprise individuelle'],
				'thirdPartyName' => [\data\AnonymizeSetting::CLEAR, 'nom d\'un tiers lu sur la pièce'],
			],
		];

	}

}
?>
