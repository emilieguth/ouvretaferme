<?php
namespace main;

/**
 * L'écran qui nomme un autre site avant d'y aller, juste après une connexion (`OutsideLib::check()`).
 */
class OutsideUi {

	public function get(string $url): string {

		$h = '<div class="text-center text-break mt-2 mb-2">';
			$h .= DesignUi::getErrorTitle(encode(self::getTitle($url)));
			$h .= '<h2>'.s("La page demandée est sur un autre site, où votre compte ne vous suit pas.").'</h2>';
			$h .= '<div class="flex-buttons flex-justify-center mt-2 mb-1">';
				$h .= '<a href="'.encode($url).'" class="btn btn-primary" data-ajax-navigation="never">'.s("Continuer").'</a>';
				$h .= '<a href="'.\Lime::getHostUrl().'/" class="btn btn-outline-primary">'.s("Aller à l'accueil").'</a>';
			$h .= '</div>';
			$h .= '<div class="util-signature-mascot">'.\Asset::svg('main', 'friends/oiseau.svg').'</div>';
		$h .= '</div>';

		return $h;

	}

	/** En texte brut, que le titre de l'onglet et celui de l'écran échappent chacun. */
	public static function getTitle(string $url): string {
		return s("Continuer sur {host}", ['host' => self::getHost($url)]);
	}

	/**
	 * L'hôte tel que le navigateur le lira. Une adresse où un autre nom peut passer pour l'hôte se montre entière.
	 */
	private static function getHost(string $url): string {
		return (preg_match('/^https?:\/\/([^\/?#@\\\\]+)(?=[\/?#]|$)/i', $url, $match) === 1) ? $match[1] : $url;
	}

}
?>
