<?php
namespace website;

class NewsUi {

	public function __construct() {

	}

	public function getAll(\Collection $cNews, float $pages, int $page): string {

		$h = '';

		foreach($cNews as $eNews) {

			$h .= '<div class="website-news">';
				$h .= '<div class="website-news-anchor" id="news-'.$eNews['id'].'"></div>';
				$h .= '<h2 class="website-news-title">'.encode($eNews['title'] ).'</h2>';
				$h .= '<div class="website-news-date">'.\util\DateUi::textual($eNews['publishedAt'], \util\DateUi::DATE).'</div>';
				$h .= new \editor\EditorUi()->value($eNews['content']);
			$h .= '</div>';

		}

		$h .= \util\TextUi::pagination($page, $pages);

		return $h;

	}

	public function getForMenu(Website $eWebsite, Webpage $eWebpageCurrent, Webpage $eWebpageNews, \Collection $cNews, int $limit): string {

		if($cNews->empty()) {
			return '';
		}

		$h = '<div class="website-menu-news-wrapper">';

			$h .= '<h4>';
				$class = ($eWebpageCurrent->notEmpty() and $eWebpageCurrent->is($eWebpageNews)) ? 'selected' : '';
				$h .= '<a href="'.encode(WebsiteUi::url($eWebsite['eWebsiteDomain'], '/'.$eWebpageNews['url'])).'" class="website-menu-item '.$class.'">';
					$h .= s("Actualités");
				$h .= '</a>';
			$h .= '</h4>';

			$position = 0;

			foreach($cNews as $eNews) {

				$h .= '<a href="'.encode(WebsiteUi::path($eWebsite['eWebsiteDomain'], '/'.$eWebpageNews['url'])).'#news-'.$eNews['id'].'" class="website-menu-news">';
					$h .= encode($eNews['title']);
					$h .= ' <small>'.\util\DateUi::textual($eNews['publishedAt'], \util\DateUi::DATE).'</small>';
				$h .= '</a>';

				if(++$position === $limit) {
					break;
				}

			}

		$h .= '</div>';

		return $h;

	}

	public function createTitle(News $eNews, int $level = 1): string {

		return \main\DesignUi::getPageHeader(
			s("Ajouter une actualité"),
			back: '/website/manage?id='.$eNews['structure']['id'],
			level: $level
		);

	}

	public function create(News $eNews): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/website/news:doCreate', ['class' => 'panel-dialog']);

			$h .= $form->hidden('structure', $eNews['structure']);
			$h .= $form->dynamicGroups($eNews, ['title', 'publishedAt', 'content'], [
				'content' => function(\PropertyDescriber $d) use($eNews) {
					$d->options = ['draftIn' => $eNews['website']] + ($d->options ?? []);
				}
			]);
			$h .= $form->group(content: $form->submit(s("Ajouter l'actualité")));

		$h .= $form->close();

		return $h;

	}

	public function updateTitle(News $eNews, int $level = 1): string {

		return \main\DesignUi::getPageHeader(
			s("Modifier une actualité"),
			back: '/website/manage?id='.$eNews['structure']['id'],
			level: $level
		);

	}

	public function update(News $eNews): string {

		$form = new \util\FormUi();

		// Au téléphone, la roue de la liste part et le rang ouvre ce formulaire, qui porte alors ses gestes. Au bureau,
		// la roue les garde : ils ne se rendent qu'au téléphone.
		$h = $form->openAjax('/website/news:doUpdate', ['class' => 'panel-dialog']);
			$h .= '<div class="hide-md-up mb-2">'.\util\TextUi::switch([
				'data-ajax' => '/website/news:doUpdateStatus',
				'post-structure' => $eNews['structure']['id'],
				'post-id' => $eNews['id'],
				'post-status' => match($eNews['status']) {
					News::READY => News::DRAFT,
					News::DRAFT => News::READY,
				},
				'data-confirm' => match($eNews['status']) {
					News::READY => s("L'actualité deviendra inaccessible au public, voulez-vous continuer ?"),
					News::DRAFT => NULL,
				}
			], $eNews['status'] === News::READY, s("Prête"), s("Brouillon")).'</div>';
			$h .= $form->hidden('structure', $eNews['structure']);
			$h .= $form->hidden('id', $eNews['id']);
			$h .= $form->dynamicGroups($eNews, ['title', 'publishedAt', 'content']);
			$h .= $form->group(
				content: \main\DesignUi::getActionBar($form->submit(s("Modifier l'actualité")), '<a data-ajax="/website/news:doDelete" post-structure="'.$eNews['structure']['id'].'" post-id="'.$eNews['id'].'" class="btn btn-outline-primary hide-md-up" data-confirm="'.s("L'actualité sera supprimée, êtes-vous sûr de vouloir continuer ?").'">'.s("Supprimer").'</a>')
			);
		$h .= $form->close();

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = News::model()->describer($property, [
			'title' => s("Titre de l'actualité"),
			'content' => s("Contenu"),
			'publishedAt' => s("Date de publication"),
		]);


		switch($property) {

			case 'content' :
				$d->options = [
					'acceptFigure' => TRUE
				];
				break;

		}

		return $d;

	}

}
?>
