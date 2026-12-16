<?php
namespace main;

/**
 * Le bandeau et les blocs alternés texte et capture des pages publiques, celles dont le gabarit porte
 * `presentation` : le site de présentation et les relevés de prix les partagent. Les captures d'un bloc
 * passent en fondu de l'une à l'autre quand il en a plusieurs.
 */
class PublicUi {

	public function __construct() {
		\Asset::css('main', 'public.css');
		\Asset::js('main', 'public.js');
	}

	/**
	 * `$friend` choisit la mascotte de l'en-tête, pour une page qui en a déjà une à elle ; sans lui,
	 * l'abeille ou l'oiseau sont tirés au sort.
	 */
	public function getHeader(string $title, ?string $friend = NULL, string $back = ''): string {

		$h = '<div class="container-fluid part-wrapper">';

			$h .= '<div class="container">';

				$h .= '<div class="feature-header">';

					$h .= '<div class="feature-header-icon">';
						$friend ??= match(mt_rand(0, 1)) {
							0 => 'abeille',
							1 => 'oiseau'
						};
						$h .= \Asset::svg('main', 'friends/'.$friend.'.svg');
					$h .= '</div>';

					$h .= $back;
					$h .= '<h1>'.$title.'</h1>';

				$h .= '</div>';

			$h .= '</div>';

		$h .= '</div>';

		return $h;
	}

	/**
	 * `$after` se place sous la liste et entre tel quel : l'appelant échappe ce qui ne vient pas de lui.
	 */
	public function getBlock(string $title, ?string $text, string|array $screenshotImg, array $items, int $position, bool $buttons = TRUE, string $after = '', bool $portrait = FALSE): string {

		if(($position % 2) === 1) {
			$align = 'left';
		} else {
			$align = 'right';
		}
		$background = mt_rand(1, 5);

		$screenshots = is_array($screenshotImg) ? array_values($screenshotImg) : [$screenshotImg];

		$h = '<div class="feature-block">';

			$h .= '<div class="feature-block-text">';
				$h .= '<h2>'.$title.'</h2>';
				if($text !== NULL) {
					$h .= '<p class="feature-block-subtitle">'.$text.'</p>';
				}
				$h .= '<div class="feature-block-details">';
					$h .= \main\DesignUi::getCheckList($items);
				$h .= '</div>';
				if($buttons) {
					$h .= '<div class="feature-block-buttons">';
						$h .= '<a href="/user:signUp" class="btn btn-terracota">'.s("Inscription").'</a>  ';
						$h .= '<a href="'.OTF_DEMO_URL.'" class="btn btn-outline-terracota">'.s("Essayer la démo").'</a>';
					$h .= '</div>';
				}
				$h .= $after;
			$h .= '</div>';

			$h .= '<div class="feature-block-screenshots"'.(count($screenshots) > 1 ? ' onrender="MainPublic.start(this)"' : '').'>';

				$h .= '<div class="'.($portrait ? 'feature-hook-portrait ' : '').'feature-block-screenshot feature-block-screenshot-'.$align.' feature-block-screenshot-'.$align.'-'.$background.'">';

					foreach($screenshots as $index => $screenshot) {
						$h .= \Asset::image('main', 'screenshot/'.$screenshot, ['class' => 'feature-block-img'.($index === 0 ? ' selected' : '')]);
					}

				$h .= '</div>';

				if(count($screenshots) > 1) {

					$h .= '<div class="util-carousel-dots feature-block-screenshot-nav">';

						foreach(array_keys($screenshots) as $index) {
							$h .= '<button type="button"'.($index === 0 ? ' class="selected"' : '').' data-screenshot="'.$index.'" onclick="MainPublic.choose(this)"></button>';
						}

					$h .= '</div>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

}
?>
