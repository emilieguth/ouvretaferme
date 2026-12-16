<?php
namespace planning;

/**
 * Ce qui est dû hors cultures, sous une semaine du planning. Chaque source rend sa zone par son
 * observateur `<package>/ui/Planning.o.php` (`PlanningObserverUi::getDue()`), qui porte ses mots et
 * ses gestes.
 */
class DueUi {

	/**
	 * `$dues` sort de `DueLib::getForWeek()` : une collection par source, aucune vide. Une zone par source
	 * (retour 15 du 04/10), sous les blocs de la Semaine ou les colonnes du Jour, de la forme d'« En retard »
	 * et « Non planifié » (`TaskWeekUi::getZone()`), dont la source pose les cartes (`DueLib::ORIGIN_ZONE`).
	 * Les zones se tiennent dans `#planning-due`, que le geste fait depuis l'une d'elles remplace seul
	 * (`getTarget()`) : la semaine voyage avec le geste pour que la zone rendue soit celle qu'on regarde.
	 * La Semaine garde son repli (`$folded`, `PlanningTaskZone.fold()`) ; un geste de la zone la redessine
	 * ouverte, puisqu'il part d'elle ouverte.
	 */
	public function getZones(\structure\Structure $eStructure, string $week, array $dues, array $folded = []): string {

		if($dues === []) {
			return '';
		}

		$h = '<div id="planning-due">';

			foreach($dues as $source => $cDue) {

				$observer = self::getObserver($source);

				$open = (in_array($source, $folded, TRUE) === FALSE);

				// En gras, comme le titre des zones de la Semaine ; la tête reste en ligne, sans util-title, pour garder l'écart sous un pli fermé.
				// Le geste est celui de planning.js : la tête n'a pas d'onclick.
				$head = '<h3>'.\main\DesignUi::getFoldHead('<span><b>'.$observer::getDueTitle().' </b>'.\main\DesignUi::getCounter($cDue->count()).'</span>', '').'</h3>';

				$h .= \main\DesignUi::getFold($head, $observer::getDue($eStructure, $week, $cDue, DueLib::ORIGIN_ZONE), $open, 'mt-2', ['id' => 'planning-due-'.$source]);

			}

		$h .= '</div>';

		return $h;

	}

	/** @return class-string<\toolbox\PlanningObserverUi> */
	protected static function getObserver(string $source): string {
		return '\\'.$source.'\\PlanningObserverUi';
	}

	/**
	 * Ce que remplace la réponse d'un geste fait au planning, et l'adresse que ce geste transmet à son
	 * panneau : l'origine (`DueLib::isOrigin()`), que le formulaire réémet, et la semaine affichée.
	 */
	public static function getTarget(): string {
		return '#planning-due';
	}

	public static function getOrigin(string $week, string $origin): string {
		return 'origin='.$origin.'&week='.$week;
	}

	/**
	 * La croix d'une carte, qui passe ce qui est dû sans rien enregistrer (demande du
	 * 03/10). Elle poste la semaine affichée comme le formulaire d'un panneau réémet `getOrigin()`, et
	 * l'action répond par `planning/due:skip`. La carte nomme déjà ce qu'elle passe, sa porte dit « Passer ».
	 */
	public static function getSkip(\structure\Structure $eStructure, string $url, int $id, string $week): string {
		return self::getGesture($eStructure, $url, $id, $week, s("Passer"), 'x-lg', FALSE);
	}

	/**
	 * Le décalage d'une carte à la semaine suivante (retour 15 du 04/10), posté comme la
	 * croix : la date se calcule à l'action, depuis la ligne du planning (`DueLib::getPostponedDate()`), et
	 * la semaine postée ne sert qu'à redessiner la semaine affichée.
	 */
	public static function getPostpone(\structure\Structure $eStructure, string $url, int $id, string $week): string {
		return self::getGesture($eStructure, $url, $id, $week, s("Plus tard"), 'arrow-right');
	}

	/** Le bouton d'un geste, en porte d'une carte : tous de la même teinte claire. */
	public static function getGestureClass(): string {
		return 'btn btn-sm btn-light';
	}

	/**
	 * L'icône seule sous 576 px (`$hide`), comme les têtes de page. Au-dessus, le libellé dit ce que l'icône
	 * ne dit pas (une flèche, une croix). La
	 * croix d'une carte garde son libellé court à toute largeur : seule dans une porte claire, elle se lirait
	 * « fermer la carte ».
	 */
	protected static function getGesture(\structure\Structure $eStructure, string $url, int $id, string $week, string $label, string $icon, bool $hide = TRUE): string {

		$h = '<a data-ajax="'.$url.'" post-structure="'.$eStructure['id'].'" post-id="'.$id.'" post-week="'.$week.'" class="'.self::getGestureClass().'">';
			$h .= $hide ? \main\DesignUi::getGestureLabel($icon, $label) : \Asset::icon($icon).' '.$label;
		$h .= '</a>';

		return $h;

	}

}
?>
