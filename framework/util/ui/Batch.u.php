<?php
namespace util;

class BatchUi {

	/**
	 * La barre d'une seule ligne cochée, posée contre sa case. `$dock` la pose en bas de l'écran quand la fenêtre est
	 * sous 768 px au moment de la sélection (batch.js, batch.css), pour un écran où elle ne tient pas à côté de la
	 * case au téléphone.
	 */
	public static function one(string $id, string $menu, bool $dock = FALSE) {

		\Asset::css('util', 'batch.css');
		\Asset::js('util', 'batch.js');

		$form = new \util\FormUi();

		$h = '<div id="'.$id.'" class="batch-one-wrapper'.($dock ? ' batch-one-dock' : '').' hide">';

			$h .= $form->open($id.'-form');

				$h .= '<div class="batch-ids hide"></div>';
				$h .= '<div class="batch-one-menu">';
					$h .= $menu;
				$h .= '</div>';

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	public static function group(string $id, string $menu, ?string $danger = NULL, ?string $title = NULL, ?string $hide = NULL, bool $preview = FALSE) {

		\Asset::css('util', 'batch.css');
		\Asset::js('util', 'batch.js');

		$form = new \util\FormUi();

		$hide ??= 'Batch.hideSelection("#'.$id.'")';
		$title ??= s("Pour la sélection");

		$h = '<div id="'.$id.'" class="batch-group-wrapper '.($preview ? 'batch-group-preview' : 'hide').'">';

			$h .= $form->open($id.'-form');

			$h .= '<div class="batch-ids hide"></div>';

			$h .= '<div class="batch-title">';
				$h .= '<h4>'.$title.' <span class="batch-group-count util-counter"></span></h4>';
				$h .= '<a '.attr('onclick', $hide).' class="batch-hide">'.\Asset::icon('x-lg').'</a>';
			$h .= '</div>';

			$h .= '<div class="batch-menu">';
				$h .= '<div class="batch-main">';
					$h .= $menu;
				$h .= '</div>';
				if($danger !== NULL) {
					$h .= '<div class="batch-danger">';
						$h .= $danger;
					$h .= '</div>';
				}
			$h .= '</div>';

			$h .= $form->close();

		$h .= '</div>';

		return $h;

	}

	/**
	 * La même barre pour un mode en cours plutôt qu'une sélection : la pilule nomme le mode, la barre
	 * porte le geste qui le ferme. Rien n'est coché, d'où ni compteur, ni croix, ni formulaire, et la
	 * barre est là dès le rendu, le mode étant celui de l'écran.
	 */
	public static function mode(string $title, string $menu, bool $preview = FALSE): string {

		\Asset::css('util', 'batch.css');

		$h = '<div class="batch-group-wrapper batch-group-mode'.($preview ? ' batch-group-preview' : '').'">';
			$h .= '<div class="batch-group">';

				$h .= '<div class="batch-title">';
					$h .= '<h4>'.$title.'</h4>';
				$h .= '</div>';

				$h .= '<div class="batch-menu">';
					$h .= '<div class="batch-main">'.$menu.'</div>';
				$h .= '</div>';

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

}
?>
