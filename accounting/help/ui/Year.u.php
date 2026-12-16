<?php
namespace help;

class YearUi {

	public static function p(string $property): \PropertyDescriber {

		$d = Year::model()->describer($property, [
			'endDate' => s("Fin de l'exercice"),
			'taxSystem' => s("Régime fiscal"),
			'accountingMode' => s("Tenue des comptes"),
			'accountingType' => s("Type de comptabilité"),
			'gaecFormat' => s("GAEC"),
			'associates' => s("Associé·e·s"),
		]);

		switch($property) {

			case 'taxSystem' :
				// Les réels hors bénéfice agricole ne se proposent qu'aux structures de leur liste : le formulaire de la
				// demande les retire ailleurs (`AccountingHelpUi::getYearRow()`), leurs libellés restent pour la relire
				$d->values = [
					Year::MICRO_BA => s("Micro-BA"),
					Year::MICRO_ENTREPRISE => s("Micro-entreprise"),
					Year::BA_REEL_SIMPLIFIE => s("Réel simplifié"),
					Year::BA_REEL_NORMAL => s("Réel normal"),
					Year::REEL_SIMPLIFIE_GENERAL => s("Réel simplifié hors bénéfice agricole"),
					Year::REEL_NORMAL_GENERAL => s("Réel normal hors bénéfice agricole"),
				];
				$d->field = 'select';
				break;

			case 'accountingMode' :
				$d->values = [
					Year::ACCOUNTING => s("Plan comptable"),
					Year::CASH_RECEIPTS => s("Livre des recettes"),
				];
				$d->field = 'select';
				$d->required = TRUE;
				break;

			case 'accountingType' :
				$d->values = [
					Year::CASH => s("Trésorerie"),
					Year::ACCRUAL => s("Engagement"),
				];
				// Sans `required`, le select s'ouvre sur « < Choisir > » (`FormUi::select()`) : rien n'est
				// choisi à la place de la personne, et le vide est refusé par `Year::accountingType.chosen`.
				$d->field = 'select';
				break;

			case 'gaecFormat' :
				$d->values = [
					Year::TOTAL => s("GAEC total"),
					Year::PARTIAL => s("GAEC partiel"),
				];
				$d->field = 'select';
				break;

		}

		return $d;

	}

}
?>
