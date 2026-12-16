<?php
namespace entry;

class DurationComplementUi {

	/**
	 * Une durée en minutes, comme le champ la lit et comme la feuille de temps l'écrit : « 30 min », « 1 h »,
	 * « 1 h 30 ». Les minutes se comptent entières, sans troncature d'une durée en heures flottantes
	 * (1 h 20 ne devient pas 1 h 19).
	 */
	public static function getDuration(int $minutes): string {

		$hours = intdiv($minutes, 60);
		$rest = $minutes % 60;

		if($hours === 0) {
			return s("{value} min", $rest);
		} else if($rest === 0) {
			return s("{value} h", $hours);
		} else {
			return s("{hours} h {minutes}", ['hours' => $hours, 'minutes' => sprintf('%02d', $rest)]);
		}

	}

	/**
	 * Les puces qui ajoutent au temps déjà dit (`DurationComplementLib::getAdditions()`) : chacune dit ce qu'elle
	 * ajoute, « +30 min », et son jeton le temps qu'elle donne, « 1 h 30 », que la phrase relit.
	 */
	public static function getAdditionResults(string $group, array $additions): array {

		$results = [];

		foreach($additions as $added => $minutes) {
			$results[] = [
				'group' => $group,
				'label' => s("+{duration}", ['duration' => self::getDuration($added)]),
				'token' => self::getDuration($minutes),
				'value' => 'duration:'.$minutes,
			];
		}

		return $results;

	}

	/**
	 * La durée en puces, du pas en moins au pas en plus (`DurationComplementLib::getSteps()`) : « -1 h », « -15 min »,
	 * « +15 min », « +1 h », puis la durée dite, entourée. Elle vient après les pas pour qu'ils restent à la même
	 * place avant comme après elle, sous le pointeur qui les enchaîne. Chaque puce dit son pas et son jeton le temps
	 * qu'elle donne, que la phrase relit. La durée dite se choisit aussi, pour la poser en jeton quand elle est
	 * encore tapée.
	 */
	public static function getStepResults(string $group, ?int $minutes, array $steps): array {

		$results = [];

		foreach($steps as $step => $total) {

			$label = ($step < 0) ?
				s("-{duration}", ['duration' => self::getDuration(-$step)]) :
				s("+{duration}", ['duration' => self::getDuration($step)]);

			$results[] = self::getStepResult($group, $total, $label, FALSE);

		}

		if($minutes !== NULL) {
			$results[] = self::getStepResult($group, $minutes, self::getDuration($minutes), TRUE);
		}

		return $results;

	}

	/**
	 * Les durées d'un nombre tapé sans son mot (`DurationComplementLib::getChoices()`), « 2 min », « 2 h » :
	 * après les pas, à la place qu'y prend la durée dite, et chacune la pose en jeton comme elle.
	 */
	public static function getChoiceResults(string $group, array $choices): array {
		return array_map(fn(int $minutes) => self::getStepResult($group, $minutes, self::getDuration($minutes), FALSE), $choices);
	}

	private static function getStepResult(string $group, int $minutes, string $label, bool $selected): array {

		return [
			'group' => $group,
			'label' => $label,
			'token' => self::getDuration($minutes),
			'value' => 'duration:'.$minutes,
			'selected' => $selected,
		];

	}

	/**
	 * Le participe qui suit une durée s'accorde à son unité : une heure, une heure et quelques minutes ou
	 * une minute le veulent au singulier, moins d'une heure ou deux heures et plus au pluriel.
	 */
	public static function isSingular(int $minutes): bool {
		return ($minutes === 1 or ($minutes >= 60 and $minutes < 120));
	}

	public static function getRefusal(): string {
		return s("Indiquez une durée de plus de zéro minute et de 24 heures au plus.");
	}

	public static function getMinutesRefusal(): string {
		return s("Les minutes se comptent jusqu'à 59.");
	}

	public static function getUntrackedRefusal(): string {
		return s("Le temps de travail n'est pas suivi dans cette structure.");
	}

}
?>
