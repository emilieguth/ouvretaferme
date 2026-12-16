<?php
namespace main;

/**
 * Une liste qu'on range à la poignée et qui enregistre son ordre à chaque dépôt (sort.js).
 *
 * L'écran pose getAttributes() sur la liste, un `div`, un `table` ou un `tbody` selon le cas, puis
 * `data-sort-id` sur chaque rang et `\main\DesignUi::getDragHandle()` dans le rang. Les attributs
 * `post-*` de la liste partent avec l'ordre, `data-sort-handle` nomme une autre poignée que
 * `.util-drag-handle`, et `data-sort-number` marque un numéro que le dépôt réécrit, avec pour valeur
 * sa sorte quand une liste en numérote deux, des modules et leurs leçons par exemple ; la liste qui
 * porte `data-sort-numbering` renumérote alors aussi celles qu'elle contient.
 *
 * L'action reçoit `positions`, la liste des identifiants dans l'ordre, et répond par une
 * `FailAction` quand elle refuse : l'écran reprend alors l'ordre enregistré.
 */
class SortUi {

	/**
	 * Le seul endroit du socle qui nomme la version de Sortable.
	 */
	public static function load(): void {

		\Asset::lib('util', 'Sortable-1.11.0.js');
		\Asset::js('main', 'sort.js');

	}

	/**
	 * @param string $url L'action qui enregistre l'ordre, `/learning/question:doUpdatePositions` par exemple
	 */
	public static function getAttributes(string $url): string {

		self::load();

		return attr('onrender', 'MainSort.init(this)').' data-sort-url="'.$url.'"';

	}

}
?>
