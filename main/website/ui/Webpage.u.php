<?php
namespace website;

class WebpageUi {

	public function __construct() {

	}

	public static function getBanner(Webpage $eWebpage, string $width): string {

		$eWebpage->expects(['id', 'banner']);

		$ui = new \media\WebpageBannerUi();

		$class = 'media-banner-view'.' ';
		$style = '';

		if($eWebpage['banner'] !== NULL) {
			$style .= 'background-image: url('.$ui->getUrlByElement($eWebpage, 's').');';
		}

		return '<div class="'.$class.'" style="width: '.$width.'; max-width: 100%; height: auto; aspect-ratio: 3; '.$style.'"></div>';

	}

	public function create(Website $eWebsite): \Panel {

		$form = new \util\FormUi();

		$eWebpage = new Webpage([
			'website' => $eWebsite
		]);

		$h = '';

		$h .= $form->openAjax('/website/webpage:doCreate', ['id' => 'webpage-create']);

			$h .= $form->hidden('structure', $eWebsite['structure']);

			$h .= $this->getUrlField($form, $eWebpage, TRUE);
			$h .= $form->dynamicGroups($eWebpage, ['title', 'description']);

			$h .= $form->group(
				content: $form->submit(s("Créer la page"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-webpage-create',
			title: s("Créer une nouvelle page"),
			body: $h,
			close: 'reload'
		);

	}

	public function updateTitle(Webpage $eWebpage, int $level = 1): string {

		return \main\DesignUi::getPageHeader(
			s("Éditer le contenu d'une page"),
			back: '/website/manage?id='.$eWebpage['structure']['id'],
			level: $level
		);

	}

	public function update(Webpage $eWebpage): \Panel {

		$eWebpage->expects([
			'template' => ['fqn'],
			'website' => ['eWebsiteDomain']
		]);

		$form = new \util\FormUi();

		// Au téléphone, la roue de la liste part et le rang ouvre ce panneau, qui porte alors ses gestes. Au bureau,
		// la roue les garde, et la colonne Contenu porte la rédaction : ils ne se rendent qu'au téléphone.
		$h = '<div class="hide-md-up mb-2">';
			if($eWebpage->acceptUpdateStatus()) {
				$h .= '<div class="mb-1">'.\util\TextUi::switch([
					'data-ajax' => '/website/webpage:doUpdateStatus',
					'post-structure' => $eWebpage['structure']['id'],
					'post-id' => $eWebpage['id'],
					'post-status' => match($eWebpage['status']) {
						Webpage::ACTIVE => Webpage::INACTIVE,
						Webpage::INACTIVE => Webpage::ACTIVE,
					},
					'data-confirm' => match($eWebpage['status']) {
						Webpage::ACTIVE => s("La page deviendra inaccessible au public, voulez-vous continuer ?"),
						Webpage::INACTIVE => NULL,
					}
				], $eWebpage['status'] === Webpage::ACTIVE, s("En ligne"), s("Hors ligne")).'</div>';
			}
			$h .= '<div>';
				$h .= '<a href="/website/webpage:updateContent?structure='.$eWebpage['structure']['id'].'&id='.$eWebpage['id'].'" class="btn btn-outline-primary">'.\Asset::icon('pencil-fill').' '.s("Rédiger le contenu").'</a>';
				$h .= '<a href="'.WebsiteUi::url($eWebpage['website']['eWebsiteDomain'], '/'.$eWebpage['url']).'" class="btn btn-outline-primary ml-1" target="_blank">'.\Asset::icon('box-arrow-up-right').' '.s("Consulter la page").'</a>';
			$h .= '</div>';
		$h .= '</div>';

		$h .= $form->openAjax('/website/webpage:doUpdate');

			$h .= $form->hidden('structure', $eWebpage['structure']);
			$h .= $form->hidden('id', $eWebpage['id']);

			if($eWebpage['template']['fqn'] !== 'homepage') {
				$h .= $this->getUrlField($form, $eWebpage, FALSE);
			}

			$h .= $form->dynamicGroups($eWebpage, ['title', 'description']);

			if($eWebpage['template']['fqn'] !== 'homepage') {
				$h .= $form->dynamicGroup($eWebpage, 'public');
			}

			$submit = $form->submit(s("Modifier la page"));
			// La suppression de la roue du bureau, rendue ici pour le seul téléphone, où la roue part.
			if($eWebpage->assertDelete()) {
				$submit = \main\DesignUi::getActionBar($submit, '<a data-ajax="/website/webpage:doDelete" post-structure="'.$eWebpage['structure']['id'].'" post-id="'.$eWebpage['id'].'" class="btn btn-outline-primary hide-md-up" data-confirm="'.s("La page ainsi que toutes les données qui s'y trouvent seront supprimées, êtes-vous sûr de vouloir continuer ?").'">'.s("Supprimer").'</a>');
			}

			$h .= $form->group(
				content: $submit
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-webpage-update',
			title: s("Paramétrer la page"),
			body: $h,
			close: 'reload'
		);

	}

	protected function getUrlField(\util\FormUi $form, Webpage $eWebpage, bool $displayAuto): string {

		\Asset::css('website', 'manage.css');
		\Asset::js('website', 'manage.js');

		$auto = $displayAuto ? '<label>'.$form->inputCheckbox('urlAuto', 1, [
			'checked' => TRUE,
			'onclick' => 'WebsiteManage.changeUrlAuto(this)',
		]).'&nbsp;'.s("Automatique ?").'</label>' : '';

		return $form->group(
			self::p('url')->label,
			'<div class="webpage-write-url">'.
				$form->inputGroup(
					$form->addon(WebsiteUi::url($eWebpage['website']['eWebsiteDomain'])).
					$form->dynamicField($eWebpage, 'url', function($d) use($auto) {
						if($auto) {
							$d->attributes['class'] = 'disabled';
						}
					})
				).
				$auto.
			'</div>'.
			$form->info(s("Uniquement des chiffres, des lettres ou des tirets"))
		);

	}

	public function updateContent(Webpage $eWebpage): string {

		\Asset::css('website', 'manage.css');

		$eWebpage->expects([
			'website' => [
				'customWidth'
			]
		]);

		$form = new \util\FormUi();

		// Le titre et la zone de rédaction se montrent comme le site les montrera ; les boutons de l'écran
		// restent ceux du produit, dont un site clair rendrait la couleur illisible.
		$h = \website\DesignUi::getStyles($eWebpage['website'], '#webpage-update-content .website-update-content-title, #webpage-editor');
		$h .= $form->openAjax('/website/webpage:doUpdateContent', ['id' => 'webpage-update-content']);

			$h .= \main\DesignUi::getTitle(NULL, '<div class="website-update-content-title">'.encode($eWebpage['title']).'</div>', '<a href="'.WebsiteUi::url($eWebpage['website']['eWebsiteDomain'], '/'.$eWebpage['url']).'" class="btn btn-outline-primary" target="_blank">'.s("Consulter la page").'</a>', 'mb-2');

			if($eWebpage['content'] === NULL) {
				$h .= \main\DesignUi::getCallout('info', s("L'éditeur de texte vous permet de rédiger le contenu de cette page en ajoutant des textes et des photos."));
			}

			$h .= $form->hidden('structure', $eWebpage['structure']);
			$h .= $form->hidden('id', $eWebpage['id']);

			$h .= '<style>';
				$h .= '#webpage-editor .editor {';
					$h .= 'font-family: var(--customFont);';
					$h .= 'font-size-adjust: var(--customFontAdjust, none);';
					$h .= 'color: var(--textColor);';
					$h .= 'background-color: var(--background);';
				$h .= '}';
				$h .= '#webpage-editor .editor a {';
					$h .= 'color: var(--linkColor);';
				$h .= '}';
			$h .= '</style>';

			$h .= '<div id="webpage-editor" style="max-width: '.$eWebpage['website']['customWidth'].'px">';
				$h .= $form->dynamicField($eWebpage, 'content');
			$h .= '</div>';

			$h .= '<br/>';

			$h .= $form->submit(s("Enregistrer le contenu"));

		$h .= $form->close();

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Webpage::model()->describer($property, [
			'url' => s("Adresse de la page"),
			'title' => s("Titre de la page"),
			'description' => s("Description de la page"),
			'public' => s("Autoriser les moteurs de recherche à référencer cette page"),
		]);

		switch($property) {

			case 'url' :
				$d->attributes = ['style' => 'min-width: 15rem'];
				break;

			case 'description' :
				$d->field = 'textarea';
				$d->attributes = ['data-limit' => Webpage::model()->getPropertyRange('description')[1]];
				$d->label .= \util\FormUi::info(s("Utilisée pour les moteurs de recherche. Si vous laissez ce champ vide, alors la description du site sera utilisée."));
				break;

			case 'content' :
				$d->options = [
					'acceptFigure' => TRUE
				];
				break;

			case 'public' :
				$d->field = 'yesNo';
				$d->labelAfter = \util\FormUi::info(s("Cela ne garantit pas que les moteurs de recherche référenceront réellement cette page."));
				break;

		}

		return $d;

	}

}
?>
