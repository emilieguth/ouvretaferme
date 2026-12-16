<?php
namespace planning;

/**
 * Ce qui est dû hors cultures, pour le planning et la cloche (contrat « Alertes du planning »,
 * validé le 03/10/2026). Les packages l'alimentent par un observateur
 * `<package>/lib/Planning.o.php`, dont la classe `PlanningObserverLib` répond à trois événements :
 *
 * - `getDue(Structure)` rend les éléments `Due` de la structure, sans `structure` ni `source`, que
 *   `refresh()` pose ;
 * - `getDueStructures()` rend les structures que la passe hebdomadaire recalcule ;
 * - `describeDue(Structure, Collection)` accroche aux éléments ce que leur rendu demande, et les rend
 *   dans l'ordre de l'écran.
 *
 * Les mots, l'icône et les gestes sont dans `<package>/ui/Planning.o.php` (`PlanningObserverUi`).
 *
 * L'état est stocké : une ligne par chose due, datée de son début, que seul un geste qui change ce qui
 * est dû recalcule. Le temps qui passe ne demande rien, la lecture compare la date à l'horloge.
 */
class DueLib extends DueCrud {

	const ORIGIN_ZONE = 'planning-zone';

	/**
	 * Les packages qui alimentent le planning, lus dans le registre des observateurs engendré par le
	 * cadriciel (`main/package.c.php`) : c'est l'inventaire que vérifie `SourceSentinel`.
	 */
	public static function getSources(): array {
		return \Package::getObservers()['lib']['planning']['getDue'] ?? [];
	}

	/**
	 * Aligne les lignes d'une source pour une structure sur ce que la source dit dû maintenant. Une
	 * source ne ferme jamais une ligne elle-même : ce qu'elle ne rend plus disparaît ici.
	 *
	 * Seules les lignes qui changent s'écrivent, une ligne valant par son type, sa référence et sa
	 * date. Un geste du carnet en enchaîne plusieurs qui recalculent chacune (un entretien fait écrit
	 * un relevé, puis fait repartir l'échéance) : les recalculs suivants le premier ne relisent que.
	 * Le cadriciel n'a pas de crochet après commit qui permettrait de n'en jouer qu'un.
	 */
	public static function refresh(\structure\Structure $eStructure, string $source): void {

		$cDue = self::getObserver($source)::getDue($eStructure);

		$cDueExisting = Due::model()
			->select(['id', 'type', 'reference', 'dueDate'])
			->whereStructure($eStructure)
			->whereSource($source)
			->getCollection();

		$dues = [];

		foreach($cDueExisting as $eDue) {
			$dues[self::getKey($eDue)] = $eDue;
		}

		Due::model()->beginTransaction();

		// Un échec rend la transaction avant de remonter : la passe hebdomadaire poursuit sur les structures
		// suivantes, qui valideraient sinon dans une transaction restée ouverte.
		try {

			foreach($cDue as $eDue) {

				$key = self::getKey($eDue);

				if(array_key_exists($key, $dues)) {
					unset($dues[$key]);
					continue;
				}

				$eDue['structure'] = $eStructure;
				$eDue['source'] = $source;

				self::create($eDue);

			}

			foreach($dues as $eDue) {
				self::delete($eDue);
			}

			Due::model()->commit();

		} catch(\Throwable $e) {

			Due::model()->rollBack();

			throw $e;

		}

	}

	protected static function getKey(Due $eDue): string {
		return $eDue['type'].'|'.$eDue['reference'].'|'.$eDue['dueDate'];
	}

	/**
	 * La passe hebdomadaire, filet des gestes qui n'auraient pas recalculé : chaque source sur les
	 * structures qu'elle désigne. Une structure qui sort de la liste d'une source est vidée par le
	 * geste qui l'en sort. Une base qui ne se lit pas n'arrête pas les autres, et ne compte pas.
	 */
	public static function refreshAll(): int {

		$refreshed = 0;

		foreach(self::getSources() as $source) {

			$cStructure = self::getObserver($source)::getDueStructures();

			// Une source lit ce que la base de chaque structure porte (le nom d'un matériel)
			$results = \structure\StructureLib::runByStructures($cStructure, function(\structure\Structure $eStructure) use($source) {

				try {

					self::refresh($eStructure, $source);

					return TRUE;

				} catch(\Throwable $e) {

					trigger_error('Échéances '.$source.' non recalculées pour la structure #'.$eStructure['id'].' : '.$e->getMessage(), E_USER_WARNING);

					return FALSE;

				}

			});

			$refreshed += count(array_filter($results));

		}

		return $refreshed;

	}

	/**
	 * Ce qui est dû dans la semaine, par source, chaque collection décrite par sa source et rangée
	 * dans l'ordre de l'écran. Semaine en cours : tout ce qui a commencé, et ce qui commence dans la
	 * semaine. Semaine à venir : ce qui commence dans la semaine. Semaine passée : rien, ce qui y était
	 * dû l'est encore aujourd'hui et se lit sur la semaine en cours.
	 */
	public static function getForWeek(\structure\Structure $eStructure, string $week): array {

		$weekCurrent = \Clock::week();

		if(strcmp($week, $weekCurrent) < 0) {
			return [];
		}

		$dates = week_dates($week);

		Due::model()
			->select(Due::getSelection())
			->whereStructure($eStructure)
			->sort(['dueDate' => SORT_ASC, 'id' => SORT_ASC]);

		if($week === $weekCurrent) {
			Due::model()->where('dueDate IS NULL OR dueDate <= '.Due::model()->format(last($dates)));
		} else {
			Due::model()->whereDueDate('BETWEEN', new \Sql(Due::model()->format(first($dates)).' AND '.Due::model()->format(last($dates))));
		}

		$cDue = Due::model()->getCollection();

		$dues = [];

		foreach(self::getSources() as $source) {

			$cDueSource = $cDue->find(fn(Due $eDue) => $eDue['source'] === $source);

			if($cDueSource->notEmpty()) {
				$dues[$source] = self::getObserver($source)::describeDue($eStructure, $cDueSource);
			}

		}

		return $dues;

	}

	/**
	 * Le lundi où reparaît ce qu'un geste décale à la semaine suivante (retour 15 du 04/10) :
	 * celui qui suit la semaine où le planning le montre. Ce qui est en retard ou n'a pas de date se
	 * montre dans la semaine en cours, le reste dans la semaine de son échéance. La semaine affichée
	 * n'entre pas dans le calcul : postée, elle décalerait jusqu'à n'importe quelle année.
	 */
	public static function getPostponedDate(\structure\Structure $eStructure, string $type, int $reference): string {

		$dueDate = Due::model()
			->whereStructure($eStructure)
			->whereType($type)
			->whereReference($reference)
			->getValue('dueDate');

		$week = \Clock::week();

		if($dueDate !== NULL) {
			$week = max($week, toWeek($dueDate));
		}

		return week_date_starts(toWeek(strtotime($week.' + 1 WEEK')));

	}

	/**
	 * Un panneau ouvert depuis la zone du planning (`ORIGIN_ZONE`) y répond par la zone redessinée
	 * (`planning/due`), et non par le rechargement du carnet.
	 */
	public static function isOrigin(?string $origin): bool {
		return ($origin === self::ORIGIN_ZONE);
	}

	/**
	 * La classe de l'observateur d'une source, refusée si la source n'est pas au registre : une faute
	 * de frappe dans un appel à `refresh()` lève au lieu de vider les lignes d'une source inconnue.
	 */
	protected static function getObserver(string $source): string {

		if(in_array($source, self::getSources(), TRUE) === FALSE) {
			throw new \Exception('Source '.$source.' does not observe planning\getDue');
		}

		return '\\'.$source.'\\PlanningObserverLib';

	}

}
?>
