<?php
namespace sequence;

class AlertUi {

	public static function getError(string $fqn): mixed {

		return match($fqn) {

			'Sequence::name.check' => s("Donnez un nom à l'itinéraire technique."),
			'Sequence::perennialLifetime.check' => s("La durée de vie d'une culture ne peut pas excéder 100 ans !"),
			'Sequence::plantsList.check' => s("Veuillez sélectionner au moins une espèce !"),
			'Sequence::plantsList.type' => s("Les espèces sont désignées par leur référence."),
			'Sequence::seriesYear' => fn(int $year) => s("Cette série a une intervention en {value}. Un itinéraire technique ne couvre que l'année précédente, la saison et l'année suivante. Corrigez la date de cette intervention pour créer l'itinéraire.", $year),

			'Crop::plant.check' => s("Vous n'avez pas choisi d'espèce !"),
			'Crop::plant.duplicate' => s("Cette espèce est déjà utilisée dans l'itinéraire technique !"),
			'Crop::deleteOnly' => s("Vous ne pouvez pas supprimer la seule production de l'itinéraire technique !"),
			'Crop::sequence.listed' => s("Une production du formulaire n'est plus sur l'itinéraire technique. Rechargez la page puis recommencez."),
			'Crop::seedling.check' => s("Choisissez l'implantation de la production."),
			'Crop::actions.check' => s("Une semaine d'implantation sort des années que couvre l'itinéraire technique."),
			'Crop::actions.start' => s("Indiquez la semaine de semis direct ou de plantation de chaque production."),
			'Crop::harvestWeeksExpected.check' => s("Une semaine de récolte sort des années que couvre l'itinéraire technique."),
			'Crop::plant.swap' => s("Des productions ne peuvent pas échanger leurs espèces en un seul enregistrement."),
			'Crop::plant.removed' => s("Une production retirée ne cède pas son espèce à une autre dans le même enregistrement. Gardez la production de cette espèce, ses interventions et ses séries la suivent."),

			'Crop::varieties.check' => s("Vous devez choisir au moins une variété."),
			'Crop::varieties.type' => s("Indiquez chaque variété de la répartition par sa référence, et sa part par un nombre."),
			'Crop::variety.createEmpty' => s("Vous devez indiquer un nom pour une variété que vous souhaitez ajouter."),
			'Crop::variety.createName' => s("Le nom de cette variété est trop long."),
			'Crop::variety.notExists' => s("La variété n'existe pas."),
			'Crop::variety.partZero' => s("Vous n'avez pas indiqué de répartition pour au moins une des variétés."),
			'Crop::variety.duplicate' => s("Vous avez indiqué des variétés en doublon pour une culture."),
			'Crop::variety.concurrent' => s("Cette variété vient d'être créée par ailleurs, merci de recharger la page avant de recommencer."),

			'Flow::methods.type' => s("Les méthodes de travail sont désignées par leur référence."),
			'Flow::tools.type' => s("Le matériel est désigné par sa référence."),
			'Flow::products.type' => s("Les produits sont désignés par leur référence ou par leur numéro d'AMM."),
			'Flow::fertilizer.type' => s("Les apports en azote, phosphore, potassium et magnésie sont des nombres."),
			'Flow::positions.check' => s("Nous n'avons pas pu enregistrer le nouvel ordre des interventions. Rechargez la page puis déplacez de nouveau l'intervention."),
			'Flow::seasonOnly.empty' => s("Merci de donner une saison !"),
			'Flow::seasonStart.empty' => s("Merci de donner une saison de début !"),
			'Flow::seasonStop.consistency' => s("L'action ne peut pas se finir avant ou en même temps qu'elle ait débuté..."),
			'Flow::weekOnly.empty' => s("Merci d'indiquer une semaine de début !"),
			'Flow::weekStart.empty' => s("Merci d'indiquer une semaine de fin !"),
			'Flow::weekStop.empty' => s("Merci d'indiquer une semaine !"),
			'Flow::yearOnly.empty' => s("Merci d'indiquer une année de début !"),
			'Flow::yearStart.empty' => s("Merci d'indiquer une année de fin !"),
			'Flow::yearStop.empty' => s("Merci d'indiquer une année !"),
			'Flow::weekStop.consistency' => s("L'action ne peut pas se finir avant ou en même temps qu'elle ait débuté..."),
			'Flow::weekOnly.consistency0' => s("Une action en année N - 1 doit avoir lieu après la semaine 40..."),
			'Flow::weekStart.consistency0' => s("Une action en année N - 1 doit avoir lieu après la semaine 40..."),
			'Flow::weekStop.consistency0' => s("Une action en année N - 1 doit avoir lieu après la semaine 40..."),
			'Flow::weekOnly.consistency2' => s("Une action en année N + 1 doit avoir lieu avant la semaine 12..."),
			'Flow::weekStart.consistency2' => s("Une action en année N + 1 doit avoir lieu avant la semaine 12..."),
			'Flow::weekStop.consistency2' => s("Une action en année N + 1 doit avoir lieu avant la semaine 12..."),
			'Flow::weekTooSoonPerennial' => s("Vous ne pouvez pas avancer davantage cette intervention !"),
			'Flow::weekTooLatePerennial' => s("Vous ne pouvez pas décaler davantage cette intervention !"),
			'Flow::weekTooSoonAnnual' => s("Une intervention ne peut pas démarrer plus tôt que la semaine {value} de l'année N - 1 !", SequenceSetting::MIN_WEEK_MINUS_1),
			'Flow::weekTooSoonAnnualNeutral' => fn($season) => s("Une série pour la saison {season} ne peut pas démarrer plus tôt que la semaine {week} de l'année précédente !", ['season' => $season, 'week' => SequenceSetting::MIN_WEEK_MINUS_1]),
			'Flow::weekTooLateAnnual' => s("Une intervention ne peut pas finir plus tard que la semaine {value} de l'année N + 1 !", SequenceSetting::MIN_WEEK_PLUS_1),
			'Flow::increment.check' => s("Vous ne pouvez pas décaler une intervention de plus de {value} semaines d'un coup", SequenceSetting::SHIFT_MAX),

			'Sequence::copyShift.check' => fn(Flow $eFlow, int $shift) => AlertUi::getCopyShift($eFlow, $shift),

			'Flow::flows.check' => s("Merci de sélectionner au moins une intervention"),

			default => NULL


		};


	}

	// L'intervention qu'un décalage de `$shift` semaines sort de sa saison, ou des années d'un itinéraire annuel, à sa
	// semaine dans l'original : la fin d'une période retardée, le début d'une période avancée. Publique, FailWatch
	// exécutant les messages de getError() dans sa propre portée (FailWatch::getMessage()).
	public static function getCopyShift(Flow $eFlow, int $shift): string {

		$bound = ($eFlow['weekOnly'] !== NULL) ? 'Only' : (($shift > 0) ? 'Stop' : 'Start');

		$values = [
			'action' => encode($eFlow['action']['name']),
			'week' => $eFlow['week'.$bound],
		];

		// Seule une pérenne a des saisons ; répétée, l'intervention se situe à la première des siennes
		$season = $eFlow['seasonOnly'] ?? $eFlow['seasonStart'];

		if($season !== NULL) {
			return s("Avec ce décalage, l'intervention {action} de la semaine {week} en saison {season} ne tient plus dans sa saison.", $values + ['season' => $season]);
		}

		$values['year'] = match($eFlow['year'.$bound]) {
			-1 => s("n-1"),
			0 => s("n"),
			1 => s("n+1"),
		};

		return ($shift > 0) ?
			s("Avec ce décalage, l'intervention {action} de la semaine {week} en année {year} finirait après la semaine {limit} de l'année n+1.", $values + ['limit' => SequenceSetting::MIN_WEEK_PLUS_1]) :
			s("Avec ce décalage, l'intervention {action} de la semaine {week} en année {year} démarrerait avant la semaine {limit} de l'année n-1.", $values + ['limit' => SequenceSetting::MIN_WEEK_MINUS_1]);

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Sequence::created' => s("L'itinéraire technique a bien été créé."),
			'Sequence::createdFromSeries' => s("L'itinéraire technique a bien été créé à partir de la série."),
			'Sequence::updated' => s("L'itinéraire technique a bien été mis à jour."),
			'Sequence::duplicated' => s("L'itinéraire technique a bien été dupliqué ici !"),
			'Sequence::duplicatedCollection' => s("Vos copies de l'itinéraire technique figurent dans la liste."),
			'Sequence::deleted' => s("L'itinéraire technique a bien été supprimé."),
			'Crop::updated' => s("La plante a bien été mise à jour."),
			default => NULL

		};

	}

}
?>
