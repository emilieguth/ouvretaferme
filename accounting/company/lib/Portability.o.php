<?php
namespace company;

/**
 * Le rang des modules du package dans une copie, pour base/portability qui ne nomme aucun module
 * d'un package fermé (`\portability\ExportLib`).
 */
class PortabilityObserverLib {

	/** Les modules communs du package qu'une copie emporte, bornés par leur colonne `structure`. */
	public static function getExportModulesCommon(): array {

		return [
			'company\\NatureAccount' => 'comptes que la structure associe aux natures de ses articles',
		];

	}

	/** Les référentiels communs du package : aucune ligne ne part, leurs identifiants restent dans la copie. */
	public static function getExportModulesReference(): array {

		return [
			'company\\AmortizationDuration' => 'référentiel des durées d\'amortissement',
			'company\\ExchangeRate' => 'cours des devises publiés',
			'company\\GenericAccount' => 'plan comptable de référence',
			'company\\JournalCode' => 'journaux de référence',
			'company\\Plan' => 'plans comptables en circulation',
		];

	}

	/** Ce qu'une copie n'emporte pas. */
	public static function getExportModulesOut(): array {

		return [
			'company\\AccountingHelp' => 'demandes d\'aide adressées à l\'équipe',
			'company\\DictionaryItem' => 'dictionnaire des articles reçus par tout le parc, SIREN et vendeurs compris',
			'company\\DictionaryItemHistory' => 'historique des choix sur le dictionnaire du parc, que la copie n\'emporte pas',
			'company\\DictionaryItemStructure' => 'choix de la structure sur le dictionnaire du parc, que la copie n\'emporte pas',
			'company\\ProofAddress' => 'adresse de dépôt des justificatifs par e-mail, propre à l\'installation',
			'company\\ProofEmailHistory' => 'journal des e-mails reçus sur les adresses de dépôt',
			'company\\ProofRegister' => 'registre commun des justificatifs, tenu pour les tâches du parc',
		];

	}

}
?>
