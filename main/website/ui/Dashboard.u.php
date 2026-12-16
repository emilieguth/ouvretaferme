<?php
namespace website;

/**
 * Ce que les nouvelles du blog, ou les annonces du salon des nouveautés de la communauté
 * (`DashboardLib::loadNews()`), montrent sur la page « Les nouveautés » du groupe Bureau : la dernière
 * à la une, puis les précédentes en cartes (L210). La page, son titre et le geste de l'en-tête sont au
 * socle (`base/dashboard/ui/Dashboard.u.php`, `getNews()`).
 */
class DashboardUi {

	public function getTitle(string $name, ?array $values = NULL): string {

		return match($name) {
			'website-news' => s("Du nouveau sur {siteName}")
		};

	}

	public function getUrlLabel(string $name): string {

		return match($name) {
			'website-news' => s("Toutes les actualités")
		};

	}

	public function render(string $name, \structure\Structure $eStructure, array $values): string {

		return match($name) {
			'website-news' => $this->getNews($values)
		};

	}

	/**
	 * La dernière nouvelle à la une, sur le vert de la marque, puis les autres en cartes : image, date en
	 * repère au-dessus du titre, titre et chapeau (L210, piste m3 retenue le 2026-11-19).
	 */
	private function getNews(array $values): string {

		$news = $values['news'];

		$h = $this->getLead(array_shift($news));

		if($news !== []) {

			$h .= '<div class="util-cards util-cards-wide mt-2">';

				foreach($news as $item) {
					$h .= $this->getCard($item);
				}

			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * Le titre de la une est un `h2` : il ouvre la page, sous son `h1`, et les cartes qui suivent n'en
	 * portent pas. Ses enfants restent des enfants directs de la carte, que la grille place, pour que le
	 * lien du titre s'étende sur la carte entière (`util-card-link`).
	 */
	private function getLead(array $item): string {

		$cover = $this->getCover($item, 'dashboard-news-lead-cover', 'l', lazy: FALSE);

		// Sans couverture, la une passe sur une colonne : la grille réserve sinon la moitié droite à l'image.
		$h = '<div class="util-card util-card-link dashboard-news-lead'.($cover === '' ? ' dashboard-news-lead-bare' : '').'">';
			$h .= $cover;
			$h .= '<div class="util-label">'.\util\DateUi::textual($item['publishedAt'], \util\DateUi::DATE).'</div>';
			$h .= '<h2 class="util-card-title">'.$this->getLink($item).'</h2>';
			$h .= $this->getIntro($item);
		$h .= '</div>';

		return $h;

	}

	private function getCard(array $item): string {

		$h = '<div class="util-card util-card-link">';
			$h .= $this->getCover($item, 'util-card-bleed dashboard-news-cover', 'm');
			$h .= '<div class="util-label mb-1">'.\util\DateUi::textual($item['publishedAt'], \util\DateUi::DATE).'</div>';
			$h .= '<div class="util-card-title">'.$this->getLink($item).'</div>';
			$h .= $this->getIntro($item);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une nouvelle du blog sans image prend l'aplat de la marque, son pictogramme au centre, à la place et à
	 * la taille de l'image : les cartes d'un rang gardent leur ligne, et la une n'a pas de moitié vide. Le
	 * choix inverse, une carte réduite au texte parce qu'un visuel répété ne dit rien de l'article, a été
	 * renversé le 2026-11-19 (L210) : sur douze cartes, celles sans image cassaient le rang. Une annonce de
	 * la communauté sans image n'a pas de couverture (`placeholder`, décidé le 2026-12-09) : ses annonces
	 * portent presque toutes la leur, et l'aplat répété y redisait seulement le titre de la page. L'image de
	 * la une, au-dessus de la ligne de flottaison, ne se charge pas en différé, et prend le plus grand format
	 * : en `m`, 750 px, elle s'étirait sur la moitié gauche de la carte (L211).
	 */
	private function getCover(array $item, string $class, string $format, bool $lazy = TRUE): string {

		if($item['image'] !== NULL) {
			$image = \media\MediaUi::getInstance($item['image']['type'])->getUrlByHash($item['image']['hash'], $format, $item['image']['version']);
		} else if($item['xyz'] !== NULL) {
			$image = new \media\EditorUi()->getUrlByHash($item['xyz'], $format, $item['xyzVersion']);
		} else if($item['placeholder']) {
			$image = NULL;
		} else {
			return '';
		}

		$h = '<a href="'.encode($item['url']).'"'.self::getTarget($item).' class="'.$class.'" tabindex="-1">';

			if($image !== NULL) {
				$h .= '<img class="dashboard-news-cover-image" src="'.encode($image).'" alt=""'.($lazy ? ' loading="lazy"' : '').'/>';
			} else {
				$h .= '<span class="dashboard-news-placeholder"><span class="dashboard-news-placeholder-icon">'.\Asset::svg('main', 'svg/logo-otf.svg').'</span></span>';
			}

		$h .= '</a>';

		return $h;

	}

	private function getIntro(array $item): string {

		if($item['intro'] === NULL) {
			return '';
		}

		return '<p class="util-text-clamp mb-0">'.encode($item['intro']).'</p>';

	}

	private function getLink(array $item): string {
		return '<a href="'.encode($item['url']).'"'.self::getTarget($item).'>'.encode($item['title']).'</a>';
	}

	// Le blog est hors du produit, un nouvel onglet ; une annonce de la communauté s'ouvre dans l'onglet.
	private static function getTarget(array $item): string {
		return $item['external'] ? ' target="_blank"' : '';
	}

}
?>
