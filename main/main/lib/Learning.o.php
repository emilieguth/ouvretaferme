<?php
namespace main;

/**
 * La balise des listes de colonnes CSV (`learning\PlaceholderLib`), déclarée une fois par `main`, qui
 * possède le tableau de ces listes (`CsvUi::getDataList()`), et non par chacun des packages qui les
 * tiennent : le moteur refuse un nom déclaré deux fois. Les clés viennent de ces packages
 * (`CsvLib::getDataLists()`).
 */
class LearningObserverLib {

	/**
	 * `colonnes` ne vaut que dans la formation d'aide (`Course::isHelp()`), seule à présenter ces
	 * listes (décidé le 2026-11-07, réponse à la Q7 du chantier groupe, lot G63). Un autre
	 * tutoriel la refuse comme un nom hors de sa borne, et un réseau garde le texte tel qu'écrit.
	 * `isTeam()` passe avant `isHelp()` : le semis des formations de l'équipe juge ses textes sur une
	 * formation construite sans colonne `help` (`training\PlaceholderLib`), qui n'en a pas, puisque
	 * l'aide est un tutoriel de réseau et qu'une formation de l'équipe ne l'est jamais.
	 */
	public static function getPlaceholders(): array {

		return [
			'colonnes' => [
				'accepts' => fn(\learning\Course $eCourse): bool => (
					$eCourse->isTeam() === FALSE and
					$eCourse->isHelp()
				),
				'check' => CsvLib::checkPlaceholder(...),
				'arguments' => fn(): array => array_keys(CsvLib::getDataLists()),
			],
		];

	}

}
?>
