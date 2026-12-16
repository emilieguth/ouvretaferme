<?php
namespace company;

class StructureObserverLib {

	public static function getDemoModulesExclude(): array {

		return [
			// Un registre de la base commune résume, pour l'équipe, des lignes des bases de structure : il nomme
			// les tiers, les SIREN et les pièces que l'anonymisation de ces bases réécrit, et aucun écran de la
			// démonstration ne le lit.
			'company\\ProofRegister',
			// Une adresse de dépôt vaut un accès : qui tient son code dépose des justificatifs dans la structure
			// d'origine. La démonstration tire la sienne à la première lecture.
			'company\\ProofAddress',
			// Un historique trace ce que des personnes ont fait ou envoyé, et aucun écran de la démonstration n'en
			// dépend. Celui des e-mails de dépôt écartés accepte une ligne sans structure, que la copie prendrait à
			// tout le parc.
			'company\\ProofEmailHistory',
			'vat\\DeclarationHistory',
			// La photo d'une déclaration des honoraires déposée nomme les bénéficiaires et leur adresse telles que
			// déposées, que l'anonymisation des tiers ne réécrit pas.
			'fees\\History',
		];

	}

	// Les taux de la BCE sont communs à toutes les structures
	public static function getDemoModulesWhole(): array {
		return ['company\\ExchangeRate'];
	}

}
?>
