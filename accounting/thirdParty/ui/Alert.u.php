<?php
namespace thirdParty;

class AlertUi {

	public static function getError(string $fqn): mixed {

		return match($fqn) {

			'Address::format.incorrect' => s("L'adresse de facturation électronique ne correspond pas au SIREN du tiers. Veuillez vérifier votre saisie."),
			'Address::unknown' => s("L'adresse n'a pas été retrouvée dans l'annuaire des adresses de facturation électronique, veuillez vérifier votre saisie."),
			'Address::alreadyInUse' => s("L'adresse est référencée dans une facture, un client, ou une facture électronique. Il n'est plus possible de la supprimer."),
			'csvEmpty' => s("Le fichier ne contient aucun tiers."),
			'csvName' => s("La colonne <b>name</b> manque dans votre fichier, elle porte le nom de chaque tiers. Les colonnes attendues sont décrites dans la <link>documentation</link>.", ['link' => \learning\HelpUi::getLinkOpening(\learning\HelpUi::url('ie-tiers'))]),
			'ThirdParty::deletePatternUsed' => s("Ce tiers est rattaché à une trame de saisie, retirez-le de la trame avant de le supprimer."),
			'ThirdParty::siret.duplicate' => s("Un tiers existe déjà avec ce siret"),
			'ThirdParty::legalName.duplicate' => s("Un tiers existe déjà avec cette raison sociale"),
			'ThirdParty::type.check', 'ThirdParty::type.empty' => s("Choisissez si ce tiers est une personne physique ou une personne morale."),
			'ThirdParty::lastName.natural', 'ThirdParty::firstNames.natural' => s("Choisissez d'abord la nature « Personne physique » pour ce tiers."),
			'ThirdParty::name.fec' => s("Le libellé ne peut pas contenir de barre verticale |, de tabulation ni de retour à la ligne, qui couperaient les zones du fichier des écritures comptables."),
			'ThirdParty::name.duplicate' => s("Un tiers existe déjà avec ce nom"),
			'ThirdParty::user.member' => s("Cette personne ne fait pas partie de l'équipe de la structure."),
			'ThirdParty::user.duplicate' => s("Cette personne est déjà reliée à un autre tiers."),
			'ThirdParty::hasSupplierVatOnPayment.marked' => s("Retirez la TVA sur les encaissements depuis la liste des fournisseurs ou la fiche du tiers."),
			'ThirdParty::name.check' => s("Donnez un nom au tiers."),
			'ThirdParty::legalName.check' => s("La raison sociale est trop longue."),
			'ThirdParty::lastName.check' => s("Le nom de famille est trop long."),
			'ThirdParty::firstNames.check' => s("Les prénoms sont trop longs."),
			'ThirdParty::vatNumber.check' => s("Le numéro de TVA est trop long."),
			'ThirdParty::legalStreet1.check', 'ThirdParty::legalStreet2.check' => s("L'adresse est trop longue."),
			'ThirdParty::legalPostcode.check' => s("Le code postal est trop long."),
			'ThirdParty::legalCity.check' => s("La ville est trop longue."),
			'ThirdParty::contactName.check' => s("Le nom du contact est trop long."),
			'ThirdParty::contactEmail.check' => s("L'adresse électronique du contact est trop longue."),
			'ThirdParty::contactPhone.check' => s("Le téléphone du contact est trop long."),
			'ThirdParty::supplierAccountNumber.tooShort', 'ThirdParty::customerAccountNumber.tooShort' => s("Le numéro de compte doit contenir au moins {value} caractères après son préfixe.", ThirdParty::getAccountNumberSuffixRange(self::getAccountNumberProperty($fqn))[0]),
			'ThirdParty::supplierAccountNumber.tooLong', 'ThirdParty::customerAccountNumber.tooLong' => s("Le numéro de compte doit contenir au plus {value} caractères après son préfixe.", ThirdParty::getAccountNumberSuffixRange(self::getAccountNumberProperty($fqn))[1]),
			'ThirdParty::supplierAccountNumber.check', 'ThirdParty::supplierAccountNumber.format', 'ThirdParty::customerAccountNumber.check', 'ThirdParty::customerAccountNumber.format' => s("Le numéro de compte se compose de {min} à {max} chiffres ou lettres après son préfixe.", array_combine(['min', 'max'], ThirdParty::getAccountNumberSuffixRange(self::getAccountNumberProperty($fqn)))),
			'ThirdParty::supplierAccountNumber.taken', 'ThirdParty::customerAccountNumber.taken' => s("Ce numéro de compte est déjà attribué."),
			'ThirdParty::supplierAccountNumber.extends', 'ThirdParty::customerAccountNumber.extends' => s("Ce numéro commence par celui d'un autre compte, ou en est le début, et les deux se confondraient dans la balance."),

			default => null

		};

	}

	// ThirdParty::customerAccountNumber.tooShort porte customerAccountNumber
	private static function getAccountNumberProperty(string $fqn): string {
		return explode('.', explode('::', $fqn)[1])[0];
	}

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'ThirdParty::created' => s("Le tiers a bien été créé."),
			'ThirdParty::updated' => s("Le tiers a bien été mis à jour."),
			'ThirdParty::deleted' => s("Le tiers a bien été supprimé."),
			'ThirdParty::supplierVatOnPaymentMarked' => s("La TVA des factures de biens de ce fournisseur sera déduite à leur règlement."),

			'Address::added' => s("L'adresse de facturation électronique a été ajoutée"),
			'Address::deleted' => s("L'adresse de facturation électronique a été supprimée"),

			default => null

		};


	}

}
?>
