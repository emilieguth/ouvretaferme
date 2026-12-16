<?php
namespace main;

/**
 * util-share-range-track : une piste de deux parts qu'un curseur partage, la première à gauche du curseur, la seconde
 * à droite. Le curseur est un range de 0 à 100, la part de gauche en pour cent ; shareRange.js redessine les deux
 * parts à chaque déplacement, et l'écran lit la valeur sur l'événement input, qui remonte comme celui de tout champ.
 * Avec les encres des deux parts, la piste porte dessous le pour cent de chacune, à son bord (util-share-range-percents),
 * que shareRange.js tient à jour pendant le glissé.
 */
class ShareRangeUi {

	/**
	 * @param string $name Le nom du range, posté avec le formulaire qui le contient
	 * @param int $value La part de gauche, de 0 à 100
	 * @param string $startColor La classe bg-* de la part de gauche
	 * @param string $endColor La classe bg-* de la part de droite
	 * @param array $attributes Les attributs du range
	 * @param bool $compact La piste à la taille d'une cellule de tableau (util-share-range-compact)
	 * @param array|null $percents Les classes color-* des pour cent de gauche et de droite, à écrire sous la piste
	 */
	public static function get(string $name, int $value, string $startColor, string $endColor, array $attributes = [], bool $compact = FALSE, ?array $percents = NULL): string {

		\Asset::js('main', 'shareRange.js');

		$h = '<div class="util-share-range-track'.($compact ? ' util-share-range-compact' : '').'">';
			$h .= '<div class="util-progress">';
				$h .= '<div class="util-progress-part '.$startColor.'" style="width: '.$value.'%"></div>';
				$h .= '<div class="util-progress-part '.$endColor.'" style="width: '.(100 - $value).'%"></div>';
			$h .= '</div>';
			$h .= new \util\FormUi()->range($name, 0, 100, 1, $value, $attributes);
		$h .= '</div>';

		if($percents !== NULL) {
			$h .= '<div class="util-share-range-percents">';
				$h .= '<span class="'.$percents[0].'">'.s("{value} %", $value).'</span>';
				$h .= '<span class="'.$percents[1].'">'.s("{value} %", 100 - $value).'</span>';
			$h .= '</div>';
		}

		return $h;

	}

}
?>
