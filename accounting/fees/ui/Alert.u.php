<?php
namespace fees;

Class AlertUi {

	public static function getError(string $fqn): mixed {

		return match($fqn) {

			'Assignment::operation.check', 'Assignment::operation.unknown' => s("Cette écriture n'est plus parmi les écritures sans bénéficiaire de l'année."),
			'Assignment::operation.updatable' => s("Cette écriture peut encore être modifiée. Rattachez-la à son bénéficiaire."),
			'Assignment::thirdParty.check', 'Assignment::thirdParty.unknown' => s("Choisissez un bénéficiaire."),
			'Amount::amountDeclared.negative' => s("Le montant déclaré ne peut pas être négatif."),
			'Amount::nature.missing' => s("Choisissez la nature de ces sommes avant de déclarer un autre montant."),
			'Declaration::nature.missing' => s("Choisissez la nature des sommes de chaque bénéficiaire avant de déclarer."),
			'Declaration::status.declared' => s("Cette déclaration est déjà déclarée. Rouvrez-la pour la modifier."),
			'Declaration::status.draft' => s("Cette déclaration n'a pas encore été déclarée."),

			default => NULL

		};

	}

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'Assignment::created' => s("L'écriture est comptée pour ce bénéficiaire."),
			'Assignment::deleted' => s("L'écriture n'est plus comptée pour un bénéficiaire."),
			'Declaration::declared' => s("La déclaration des honoraires est enregistrée comme déclarée."),
			'Declaration::reopened' => s("La déclaration des honoraires est rouverte."),
			'Declaration::directoryCompleted' => ($options['count'] > 0)
				? p("{value} fiche complétée depuis l'annuaire.", "{value} fiches complétées depuis l'annuaire.", $options['count'])
				: s("L'annuaire n'a complété aucune fiche."),

			default => NULL

		};

	}

}
?>
