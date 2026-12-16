<?php
namespace series;

class SeriesSetting extends \Settings {

	const MISSING_WEEKS = 8;
	const DUPLICATE_LIMIT = 10;
	const TASK_CREATE_LIMIT = 50;
	// Les interventions qu'une écriture en lot de l'API touche au plus (`task/plannedIncrement`, `task/plannedUsers`), une
	// page de `taskList` : l'écran, qui coche ce qu'il montre, n'a pas de borne
	const TASK_BATCH_LIMIT = 100;
	// Le décalage d'une copie, en semaines : au-delà, on change plutôt de saison (décidé le 2026-12-03)
	const DUPLICATE_INTERVAL = ['min' => -40, 'max' => 40];
	// Plusieurs séries dupliquées ensemble : les copies de chaque série, autant pour toutes, leur nombre total quand
	// chacune en a plus d'une, et leur décalage, le même qu'une série seule tant qu'on ne l'a pas resserré.
	const DUPLICATE_MANY_COPIES = self::DUPLICATE_LIMIT;
	const DUPLICATE_MANY_TOTAL = 50;
	const DUPLICATE_MANY_INTERVAL = ['min' => -40, 'max' => 40];
	// Les mois que l'axe de la duplication montre à l'ouverture après le mois où finissent les séries (décidé le
	// 2026-12-06) ; une copie qui va plus loin l'étend
	const DUPLICATE_MONTHS_AFTER = 6;
	// Les densités que le menu « Reprendre une densité » propose depuis les séries de la structure.
	const DENSITIES_TOP = 3;

}

?>
