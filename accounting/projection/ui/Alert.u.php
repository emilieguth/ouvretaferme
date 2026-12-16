<?php
namespace projection;

Class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		return match($fqn) {

			'ProjectionLine::amount.check' => s("Indiquez un montant en euros"),
			'ProjectionLine::amount.required' => s("Indiquez un montant"),
			'ProjectionLine::variationPercent.check' => s("Indiquez une évolution en pourcentage"),
			'ProjectionLine::variationPercent.amountOrPercent' => s("Indiquez un montant ou une évolution"),
			'ProjectionLine::variationPercent.percentReference' => s("Une évolution se calcule sur un exercice clos de douze mois, que cette ligne n'a pas. Indiquez plutôt un montant."),
			'ProjectionLine::source.check' => s("Cette source n'existe pas"),
			'ProjectionLine::comment.check' => s("Votre note est trop longue"),
			'ProjectionLine::source.unknown' => s("Cette source n'est pas disponible pour cette ligne"),
			'Projection::vatSystem.check' => s("Ce régime n'existe pas"),
			'Projection::vatFrequency.check' => s("Cette fréquence n'existe pas"),
			'Projection::vatFrequency.frequency' => s("Ce régime ne se déclare pas à cette fréquence. Le réel normal se déclare chaque mois ou chaque trimestre, le réel simplifié chaque année, jusqu'à l'exercice qui comprend le 31 décembre 2026."),
			'Projection::vatCredit.check' => s("Ce choix n'existe pas"),
			'Projection::vatDeposit.check' => s("Indiquez un montant en euros, zéro ou plus"),
			'ProjectionLine::vatRate.check' => s("Indiquez un taux entre 0 et 100 %"),
			'ProjectionLine::isSplitEqual.splitReference' => s("Cette ligne ne se répartit pas d'après une référence, il n'y a pas de découpage à choisir"),
			'ProjectionInvestment::name.check' => s("Indiquez ce que vous achetez, en 50 caractères au plus"),
			'ProjectionInvestment::amount.check' => s("Indiquez un montant en euros"),
			'ProjectionInvestment::month.check' => s("Choisissez un mois de la période"),
			'ProjectionInvestment::vatRate.check' => s("Choisissez un taux de TVA"),
			'ProjectionInvestment::vatRate.rate' => s("Ce taux n'existe pas dans votre zone de TVA"),

			default => null,

		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'ProjectionInvestment::created' => s("L'investissement a bien été ajouté"),
			'ProjectionInvestment::updated' => s("L'investissement a bien été modifié"),
			'ProjectionInvestment::deleted' => s("L'investissement a bien été supprimé"),

			default => null,

		};

	}

}
?>
