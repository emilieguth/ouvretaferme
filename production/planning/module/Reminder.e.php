<?php
namespace planning;

/**
 * Un rappel du pense-bête de la semaine, partagé par toute l'équipe de la structure : une ligne de
 * texte rattachée à une semaine, avec un jour en option, qu'on coche une fois faite.
 *
 * Il remplace les interventions « 📌 » qu'une équipe créait pour ne rien oublier : il se lit donc
 * comme le planning (`canPlanningLimited()`), et s'écrit et se coche avec le droit d'écrire une
 * intervention (`canPlanning()`, comme `series\Task::canWrite()`).
 *
 * `status`, `doneAt` et `doneBy` ne se postent jamais : `ReminderLib::check()` et `uncheck()` les
 * posent ensemble, pour qu'un rappel coché dise toujours qui l'a coché et quand.
 */
class Reminder extends ReminderElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'createdBy' => ['firstName', 'lastName', 'vignette', 'visibility'],
			'doneBy' => ['firstName', 'lastName', 'vignette', 'visibility'],
		];

	}

	public function canRead(): bool {

		$this->expects(['structure']);
		return $this['structure']->canPlanningLimited();

	}

	public function canWrite(): bool {

		$this->expects(['structure']);
		return $this['structure']->canPlanning();

	}

	public function acceptCheck(): bool {

		$this->expects(['status']);
		return $this['status'] === Reminder::TODO;

	}

	public function acceptUncheck(): bool {

		$this->expects(['status']);
		return $this['status'] === Reminder::DONE;

	}

	public function acceptUpdate(): bool {
		return $this->isShownFromNow();
	}

	public function acceptDelete(): bool {
		return $this->isShownFromNow();
	}

	/**
	 * Un rappel se corrige et s'efface tant qu'une semaine en cours ou à venir le montre : à faire, il est
	 * reporté dans toutes les semaines qui suivent la sienne ; coché, il ne vit plus que dans la plus
	 * tardive de sa semaine et de celle de sa coche (`ReminderLib::fillDone()`), et une semaine passée ne
	 * s'écrit pas. La règle ne monte pas dans `acceptWrite()` : `acceptCreate()` en hérite, et un rappel
	 * neuf n'a pas d'état.
	 */
	private function isShownFromNow(): bool {

		$this->expects(['status', 'week', 'doneAt']);

		return (
			$this['status'] === Reminder::TODO or
			max($this['week'], toWeek($this['doneAt'])) >= \Clock::week()
		);

	}

	public function assertCheck(): bool {
		return $this->acceptCheck() and $this->canWrite();
	}

	public function assertUncheck(): bool {
		return $this->acceptUncheck() and $this->canWrite();
	}

	public static function properties(\PropertyList $l): void {

		$l->property('week')
			->addAfterCheck('notPast', fn(string $week, \PropertyList $l): bool => $this->acceptWeekNotPast($week, $l))
			->addAfterCheck('done', fn(string $week, \PropertyList $l): bool => $this->acceptWeekDone($week, $l));

		// Le jour, quand il est donné, tombe dans la semaine du rappel : c'est elle qui range le rappel
		// à l'écran, et un jour d'une autre semaine le ferait lire au mauvais endroit.
		//
		// Sous une clé d'API, un jour envoyé sans sa semaine emporte la sienne (décidé le 2026-12-06) : un
		// appelant qui sait le jour n'a pas à calculer la semaine ISO qui le porte. Cette semaine passe les
		// mêmes règles qu'une semaine choisie (`weekPast`, `weekDone`). L'écran choisit toujours la semaine
		// d'abord, et ne déduit rien.
		//
		// La semaine est construite avant le jour (`ReminderLib::getPropertiesCreate()`, `getPropertiesUpdate()`).
		// Refusée, elle porte déjà son propre message, que celui-ci doublerait. Un jour choisi dans la grille
		// ne la poste pas, et elle se lit sur l'élément.
		$l->property('date')
			->addAfterCheck('noWeek', function(?string $date, \PropertyList $l): bool {
				return ($date !== NULL or $l->for !== 'create' or $l->hasProperty('week'));
			})
			->addAfterCheck('weekPast', function(?string $date, \PropertyList $l): bool {
				return ($this->isWeekFromDate($date, $l) === FALSE or $this->acceptWeekNotPast(toWeek($date), $l));
			})
			->addAfterCheck('weekDone', function(?string $date, \PropertyList $l): bool {
				return ($this->isWeekFromDate($date, $l) === FALSE or $this->acceptWeekDone(toWeek($date), $l));
			})
			->addAfterCheck('dateInWeek', function(?string $date, \PropertyList $l): bool {

				if($date === NULL) {
					return TRUE;
				}

				// Une semaine envoyée à côté du jour reste jugée contre lui, même quand la modification ne
				// l'écrit pas : celle d'un élément relu puis renvoyé avec un autre jour le contredit, et une
				// valeur qui n'est pas une semaine ne passe pas plus ici qu'à la création.
				if($this->isWeekFromDate($date, $l)) {
					return (array_key_exists('week', $l->input) === FALSE or $l->input['week'] === toWeek($date));
				}

				if($l->hasProperty('week') and $l->isBuilt('week') === FALSE) {
					return TRUE;
				}

				$this->expects(['week']);

				return (
					$date >= week_date_starts($this['week']) and
					$date <= week_date_ends($this['week'])
				);

			})
			->replaceSet(function(?string $date, \PropertyList $l): void {

				if($this->isWeekFromDate($date, $l)) {
					$this['week'] = toWeek($date);
				}

				$this['date'] = $date;

			});

	}

	/**
	 * La semaine se lit sur le jour quand l'API ne la construit pas : à la création sans `week`
	 * (`ReminderLib::getPropertiesCreate('api')` et la closure de `create()` de la route), et à chaque
	 * modification.
	 */
	private function isWeekFromDate(?string $date, \PropertyList $l): bool {

		return (
			$date !== NULL and
			$l->origin === 'api' and
			$l->hasProperty('week') === FALSE
		);

	}

	/**
	 * Une semaine passée ne prend plus de rappel : il y serait aussitôt reporté dans la semaine en cours.
	 * Un rappel resté garde la sienne quand on corrige son texte ou son jour : il ne quitte sa semaine que
	 * pour celle qu'on lui choisit.
	 */
	private function acceptWeekNotPast(string $week, \PropertyList $l): bool {

		if($week >= \Clock::week()) {
			return TRUE;
		}

		if($l->for !== 'update') {
			return FALSE;
		}

		$this->expects(['week']);

		return ($week === $this['week']);

	}

	/**
	 * Un rappel coché ne change que de jour dans sa semaine (décidé le 25/10) : déplacé, il sortirait de la
	 * semaine qui le montre barré, et sa coche se lirait ailleurs que là où elle a été faite.
	 */
	private function acceptWeekDone(string $week, \PropertyList $l): bool {

		if($l->for !== 'update') {
			return TRUE;
		}

		$this->expects(['status', 'week']);

		return ($this['status'] === Reminder::TODO or $week === $this['week']);

	}

}
?>
