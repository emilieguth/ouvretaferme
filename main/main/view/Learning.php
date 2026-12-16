<?php
/**
 * Le gabarit de la fiche d'une formation.
 *
 * Menu à gauche, contenu à droite : le menu est celui de la formation lue, il arrive tout rendu de
 * l'UI par `$menu`, et le gabarit ne fait que le placer.
 *
 * Il ne rend pas l'en-tête de l'aide (`h1` et sous-titre) : la fiche porte le sien, avec le visuel
 * de la thématique à côté du titre, et le pose dans le flux.
 */
class LearningTemplate extends BaseTemplate {

	public string $template = 'doc base ';
	public ?string $header = '';
	public ?string $footer = '';

	public bool $mainContainer = FALSE;

	public string $menu = '';

	protected function getMain(string $stream): string {

		Asset::css('main', 'template-doc.css');
		Asset::js('main', 'doc.js');

		$h = '<div class="container">';
			$h .= '<div id="doc-menu-open">';
				$h .= '<a class="btn btn-outline-primary" onclick="Doc.toggleMenu()">'.Asset::icon('list').' '.s("Menu").'</a>';
			$h .= '</div>';
			$h .= '<div class="doc-wrapper">';
				$h .= '<div class="doc-menu">';
					$h .= '<div id="doc-menu-list">';
						$h .= $this->menu;
					$h .= '</div>';
				$h .= '</div>';
				$h .= '<div class="doc-main">';
					$h .= '<div class="doc-content">';
						$h .= parent::getMain($stream);
					$h .= '</div>';
				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

}
?>
