<?php
namespace series;

class Timesheet extends TimesheetElement {

	public function canRead(): bool {
		return $this->canWrite();
	}

	public function canWrite(): bool {

		$this->expects(['structure', 'user']);

		return (
			$this['structure']->canManage() or
			(
				$this['structure']->canPlanningLimited() and
				$this['user']->isOnline()
			)
		);

	}

	// Une structure qui ne suit pas le temps de travail n'en a aucun écran, et un temps saisi avant ne s'y retire pas
	public function acceptDelete(): bool {

		$this->expects(['structure']);

		return $this['structure']->hasTime();

	}

	public static function properties(\PropertyList $l): void {

		$l->property('date')
			->addAfterCheck('future', function(string $date) {
				return \util\DateLib::compare($date, \Clock::date()) <= 0;
			});

		// Une saisie par jour (`new \PropertyList('day')`) écrit la durée envoyée telle quelle : absente, elle
		// passerait le schéma à zéro et effacerait le jour.
		$l->property('time')
			->addBeforeCast('missing', function($value, \PropertyList $l): bool {
				return ($l->for !== 'day' or $value !== NULL);
			})
			// Une structure qui ne suit pas le temps de travail n'en a aucun écran, et un temps qu'on lui poste
			// quand même ne s'écrit pas.
			->addAfterCheck('untracked', function(): bool {
				return $this['structure']->hasTime();
			})
			// L'API écrit une ligne de temps à la fois, qu'une durée nulle laisserait vide : retirer un temps passe par
			// sa suppression. À l'écran, une durée nulle est un champ laissé vide (`TimeTeamLib::prepare()`) ou vide
			// la journée (`day`).
			->addAfterCheck('zero', function(float $time, \PropertyList $l): bool {
				return ($l->origin !== 'api' or $time !== 0.0);
			})
			// Une ligne de l'API s'ajoute entière à la journée, ou la remplace pour son seul écart. Les gestes de l'écran
			// bornent l'écart qu'ils écrivent, chacun à son point d'écriture (`writeTimeForDay()`, `writeByTasks()`,
			// `TimeTeamLib::prepare()`, `TaskBatchLib::writeTimes()`), où la date est connue.
			->addAfterCheck('tooLong', function(float $time, \PropertyList $l): bool {

				if(
					$l->origin !== 'api' or
					$l->isInvalid('date') or
					$l->isInvalid('user')
				) {
					return TRUE;
				}

				return (TimesheetLib::exceedsDayWith($this, $time) === FALSE);

			});

	}

}
?>