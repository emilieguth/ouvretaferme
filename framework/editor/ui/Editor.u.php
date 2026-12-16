<?php
namespace editor;

/**
 * Use editor
 *
 */
class EditorUi {

	/**
	 * Editor features initialized?
	 *
	 * @var bool
	 */
	private static bool $isInitialized = FALSE;

	/**
	 * Last ID used to build an editor field
	 *
	 * @var string
	 */
	private static ?string $lastId = NULL;

	public function __construct() {

		\Asset::js('editor', 'gallery.js');
		\Asset::css('editor', 'editor.css');

		\Asset::js('media', 'conf.js');

	}

	/**
	 * Display a value created with the editor
	 *
	 * @param string $id
	 * @param string $value
	 * @return array
	 */
	public function value(?string $value, array $options = [], array $attributes = []): string {

		\Asset::js('editor', 'reador.js');
		\Asset::js('editor', 'readitor.js');
		\Asset::js('editor', 'zoom.js');
		\Asset::css('editor', 'zoom.css');

		$options += [
			'domain' => \Lime::getDomain()
		];

		if(isset($attributes['id']) === FALSE) {
			$attributes['id'] = 'reador-'.uniqid();
		}

		$attributes['class'] = 'readitor reador util-rich-text '.($attributes['class'] ?? '');

		$h = '<div '.attrs($attributes).'>';
			if($value !== NULL) {
				$h .= new \editor\ReadorFormatterUi()->getFromXml($value, $options);
			}
		$h .= '</div>';

		$h .= '<script type="text/javascript">';
			foreach(\editor\ReadorFormatterUi::getCut() as $figure => list($number, $value)) {
				$h .= 'Reador.saveCut("#'.$figure.'", '.json_encode([$this->getCutLink('#'.$figure, $number), $value], JSON_HEX_TAG).');';
			}
			$h .= 'Reador.reorganizeInstance("#'.$attributes['id'].'");';
		$h .= '</script>';

		return $h;

	}

	protected function getCutLink($figureId, $number) {

		$h = '<div class="reador-cut-link">';
			$h .= '<a data-action="figure-extend" data-figure="'.$figureId.'" class="reador-cut-link-action">';
				$h .= p("{number} photo", "{number} photos", $number, ['number' => '<span class="reador-cut-link-number">+'.$number.'</span>']);
			$h .= '</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Display a text area to use editor
	 *
	 * @param string $name Field name
	 * @param array $options
	 * 	acceptFigures = Enable/disable figures?
	 * 	figureOnlyImage = Only one image per figure, no placement nor caption
	 * 	figureCaption = Keep the caption of a figure despite figureOnlyImage
	 * 	figureMosaic = Keep several images in a figure despite figureOnlyImage : a photo is added to a figure, moved or
	 * 		removed on its own, without crop nor settings under figureOnlyImage, still without placement
	 * 	figureAdd = Button « Photo » in the intro, next to the « ? », which adds a photo without a cursor in the text.
	 * 		Needs both intro and acceptFigure.
	 * 	placeholder	= Placeholder if empty
	 * 	inline = Edit on the rendered text, without the frame, padding and minimum height of a field?
	 * 	help = URL of the « ? » of the intro, the documentation of the main site in a new tab by default, NULL for no button.
	 * 		A relative URL given by the screen opens like any of its links, in a panel for instance, an absolute one in a new tab.
	 * 	draft = Stable key of the draft kept in the browser, NULL for no draft.
	 * 	draftFields = Names of the fields of the form kept with the text of the draft. They are given back to the screen
	 * 		when the draft is restored (event `editorDraftRestore`), which decides whether they still stand.
	 * @param string $defaultValue Default value
	 *
	 */
	public function field(string $name, array $options, string $defaultValue = '', array $attributes = []): string {

		\Asset::lib('util', 'Sortable-1.11.0.js');

		$options += [
			'intro' => TRUE,
			'inline' => FALSE,
			'acceptFigure' => FALSE,
			'figurePlaceholders' => FALSE,
			'figureOnlyImage' => FALSE,
			'figureCaption' => FALSE,
			'figureMosaic' => FALSE,
			'figureAdd' => FALSE,
			'speed' => 'fast',
			'draft' => NULL,
			'draftFields' => [],
		];

		// La documentation n'est servie que par le site principal, or l'éditeur se rend aussi sous d'autres hôtes. Elle est
		// publique : le lien n'a pas à emporter la session.
		$helpDefault = \Lime::getUrl().'/doc/editor';

		$options += [
			'help' => $helpDefault,
		];

		\Asset::js('editor', 'editor.js');
		\Asset::js('editor', 'readitor.js');
		\Asset::js('media', 'upload.js');

		$h = $this->init($options['acceptFigure']);

		if(isset($attributes['placeholder'])) {
			$placeholderEmpty = $attributes['placeholder'];
		} else {

			if($options['acceptFigure'] and $options['figurePlaceholders']) {
				$placeholderEmpty = s("Tapez du texte ou utilisez le {plus} pour ajouter photos ou vidéos ici !", ['plus' => \Asset::icon('plus-circle')]);
			} else {
				$placeholderEmpty = s("Commencez à écrire...");
			}

		}

		// Un identifiant stable permet de retrouver le brouillon d'un rechargement à l'autre.
		// À défaut, on retombe sur un identifiant unique par rendu, et l'éditeur n'a pas de brouillon
		if($options['draft'] !== NULL) {
			$id = 'editor-'.$options['draft'];
		} else {
			$id = $attributes['id'] ?? 'editor-'.$name.'-'.str_replace('.', '', (string)microtime(TRUE));
		}

		// L'id est posé explicitement sur la balise : le laisser ici le dupliquerait
		unset($attributes['id']);

		if(isset($attributes['class'])) {
			$class = $attributes['class'];
			unset($attributes['class']);
		} else {
			$class = '';
		}

		$data = 'data-admin="'.((int)\user\ConnectionLib::isSuper()).'"';
		$data .= ' data-speed="'.$options['speed'].'"';

		if($options['draft'] !== NULL) {

			$data .= ' data-draft="'.encode($options['draft']).'"';

			// Le compte qui écrit le brouillon : un autre compte dans le même onglet ne le retrouve pas (`EditorDraft.own()`)
			$data .= ' data-draft-owner="'.(int)(\user\ConnectionLib::getOnline()['id'] ?? 0).'"';

			if($options['draftFields'] !== []) {
				$data .= ' data-draft-fields="'.encode(implode(' ', $options['draftFields'])).'"';
			}

		}

		if($options['acceptFigure']) {

			$caption = ($options['figureOnlyImage'] === FALSE or $options['figureCaption'] === TRUE);
			$mosaic = ($options['figureOnlyImage'] === FALSE or $options['figureMosaic'] === TRUE);

			$data .= ' data-figure="1" data-figure-only-image="'.($options['figureOnlyImage'] ? 1 : 0).'" data-figure-caption="'.($caption ? 1 : 0).'" data-figure-mosaic="'.($mosaic ? 1 : 0).'"';

			if($options['figurePlaceholders']) {
				$data .= ' data-placeholder-focus="'.encode($placeholderEmpty).'"';
			} else {
				$data .= ' data-placeholder-focus=""';
			}

			if($defaultValue === '') {
				$defaultValue = '<p><br/></p>';
			}

		} else {

			$data .= ' data-figure="0"';

			if($options['inline'] === FALSE) {
				$class .= ' editor-bordered';
			}

		}

		$h .= '<div class="editor-wrapper">';

			if($options['intro']) {

				$figureAdd = ($options['figureAdd'] and $options['acceptFigure']);

				$h .= '<div class="editor-intro">';
					$h .= '<span>'.s("Éditeur de texte").'</span>';
					if($figureAdd or $options['help'] !== NULL) {
						$h .= '<div class="editor-intro-help'.($figureAdd ? ' flex-buttons' : '').'">';
							if($figureAdd) {
								$h .= '<button type="button" class="btn btn-outline-primary btn-sm" data-action-run="1" data-action="line-image" data-instance="#'.$id.'">'.\Asset::icon('plus-circle').' '.s("Photo").'</button>';
							}
							if($options['help'] !== NULL) {
								// Une adresse absolue s'ouvre dans un nouvel onglet : la navigation ajax ne suit pas un autre site, et le
								// navigateur quitterait le texte en cours d'écriture. La tabulation passe du champ précédent au texte sans
								// s'arrêter sur le « ? », qu'on n'ouvre pas en écrivant.
								$h .= '<a href="'.encode($options['help']).'" class="btn btn-only-icon btn-color-primary btn-xs" tabindex="-1"'.((str_starts_with($options['help'], '/') and str_starts_with($options['help'], '//') === FALSE) ? '' : ' target="_blank"').'>'.\Asset::icon('question-circle-fill').'</a> ';
							}
						$h .= '</div>';
					}
				$h .= '</div>';

			}

			$h .= '<div contenteditable="true" id="'.$id.'" '.$data.' data-editor="true" data-started="0" data-name="'.$name.'" data-progress="'.s("Veuillez patienter le temps que toutes les images soient téléchargées...").'" data-placeholder-empty="'.encode($placeholderEmpty).'" class="readitor editor util-rich-text '.($options['inline'] === FALSE ? 'form-control' : 'editor-inline').' '.$class.'" '.attrs($attributes).'>'.$defaultValue.'</div>';

		$h .= '</div>';

		$js = '<script type="text/javascript">';
			$js .= 'Editor.startInstance("#'.$id.'");';

			if($defaultValue) {
				$js .= 'EditorFigure.reorganizeInstance("#'.$id.'");';
			}
		$js .= '</script>';

		self::$lastId = $id;

		return $h.$js;

	}

	/**
	 * Returns last ID
	 *
	 * @return string
	 */
	public static function getLastId() {
		return self::$lastId;
	}

	/**
	 * Initializes JS variables with translation
	 * Should be called only once
	 *
	 * Initializes the panels
	 *
	 */
	public function init(bool $acceptFigure): string {

		if(self::$isInitialized) {
			return '';
		}

		self::$isInitialized = TRUE;

		$h = '<script type="text/javascript">';
			$h .= 'Editor.labels = '.json_encode($this->labels()).';';
			$h .= 'Editor.conf = {';
				$h .= 'captionLimit: '.EditorSetting::CAPTION_LIMIT.',';
				$h .= 'listDepthLimit: '.EditorSetting::LIST_DEPTH_LIMIT.',';
				$h .= 'video: '.json_encode(EditorSetting::VIDEO);
			$h .= '};';
		$h .= '</script>';

		return $h;

	}

	/**
	 * Returns useful labels
	 *
	 */
	public function labels(): array {

		return [
			'placeholderLink' => s("Votre lien"),
			'sizeSmall' => s("Petit"),
			'sizeNormal' => s("Normal"),
			'sizeLarge' => s("Grand"),
			'headerH2' => s("Titre 1"),
			'headerH3' => s("Titre 2"),
			'headerH4' => s("Titre 3"),
			'headerP' => s("Texte"),
			'button' => s("Transformer en bouton"),
			'confirmRemoveLinks' => s("Si vous continuez, les liens que vous avez sélectionnés seront supprimés. Voulez-vous continuer ?"),
			'confirmRemoveLink' => s("Souhaitez-vous supprimer ce lien ?"),
			'imageLabel' => s("PHOTO"),
			'videoLabel' => s("VIDEO"),
			'linkFilledSubmit' => s("Modifier"),
			'linkFilledClose' => s("Supprimer"),
			'linkEmptySubmit' => s("Insérer"),
			'linkEmptyClose' => s("Annuler"),
			'quoteIcons' => FormatterUi::getQuoteIcons(),
			'confirmRemoveFigure' => s("Voulez-vous supprimer cette mosaïque et tout ce qu'elle contient ?"),
			'confirmRemoveMedia' => s("Voulez-vous supprimer cet élément ?"),
			'captionFigure' => s("Tapez une légende (facultatif)"),
			'resizeLabel' => s("DISPOSITION"),
			'resizeLeft' => s("À gauche"),
			'resizeRight' => s("À droite"),
			'resizeCompress' => s("Ajusté au texte"),
			'figureNewLine' => s("Ajouter une ligne vide ici"),
			'draftRestored' => s("Des modifications non enregistrées ont été récupérées."),
			'draftCancel' => s("Revenir à la version initiale"),
		];

	}

	public function getVideoConfigure(): \Panel {

		return new \Panel(
			id: 'panel-editor-video',
			title: s("Insérer une vidéo"),
			body: '<p>'.s("Vous pouvez insérer une vidéo provenant de {value}.", $this->getVideoNames()).'</p>'.
			'<form id="editor-video-form">'.
				'<div class="input-group">'.
					'<input type="text" class="form-control" id="editor-video-value" placeholder="http://"/>'.
					'<span class="input-group-btn">'.
						' <button type="submit" class="btn btn-primary">'.s("Insérer").'</button>'.
					'</span>'.
				'</div>'.
			'</form>',
			layer: FALSE
		);

	}

	/**
	 * Les hébergeurs dont une vidéo s'insère, tels qu'une phrase les cite. Ils viennent de la liste qui
	 * juge l'adresse (`EditorSetting::VIDEO`), pour que le panneau ne promette jamais un hébergeur que
	 * l'enregistrement refuse.
	 */
	public function getVideoNames(): string {

		$names = array_column(EditorSetting::VIDEO, 'name');
		$last = array_pop($names);

		return ($names === []) ? $last : s("{list} ou {last}", ['list' => implode(', ', $names), 'last' => $last]);

	}

	public function getGridConfigure(): \Panel {

		$form = new \util\FormUi();

		return new \Panel(
			id: 'panel-editor-grid',
			title: s("Insérer une grille"),
			body: '<p>'.s("Choisissez le nombre de colonnes et de lignes pour votre grille. Veuillez noter que sur les petits écrans comme les téléphones, le nombre de colonnes se réduira automatiquement pour conserver une bonne qualité d'affichage.").'</p>'.
			$form->open('editor-grid-form').
				$form->group(
					s("Nombre de colonnes"),
					$form->number('columns', 2, ['min' => 1, 'max' => 4])
				).
				$form->group(
					s("Nombre de lignes"),
					$form->number('rows', 1, ['min' => 1, 'max' => 5])
				).
				$form->group(
					NULL,
					$form->submit(s("Insérer"))
				).
			$form->close(),
			layer: FALSE
		);

	}

	public function getMediaConfigure(string $instanceId, string $url, ?string $xyz, string $title, string $link, int $figureSize): \Panel {

		$form = new \util\FormUi();

		$h = $form->open('editor-media-configure');

			$h .= $form->hidden('url', $url);
			$h .= $form->group(
				s("Titre :"),
				$form->text('title', $title, ['placeholder' => s("Donnez un titre à cette photo"), 'maxlength' => EditorSetting::MEDIA_TITLE_LIMIT, 'data-limit' => EditorSetting::MEDIA_TITLE_LIMIT])
			);
			$h .= $form->group(
				s("Lien :"),
				$form->url('link', $link, ['placeholder' => s("http://www.votrelien.org/...")])
			);
			$h .= $form->group(
				content: $form->submit(s("Enregistrer")).
				'<a onclick="Lime.Panel.closeLast()" class="btn">'.s("Annuler").'</a>'
			);

		$h .= $form->close();

		$actions = [];

		// Les adresses se dérivent du hash, que la page a borné : l'adresse postée ne sert qu'à retrouver le média
		if($xyz) {

			$version = \Clock::machine();
			$extension = substr($xyz, -1);

			if($extension !== 'g') { // Can not rotate GIF

				$preview = new \media\EditorUi()->getUrlByHash($xyz, 's', $version);

				$rotate = '';
				$rotate .= '<a data-action="media-rotate-show">'.s("Faire pivoter la photo").'</a>';
				$rotate .= '<div id="media-rotate-list">';
					$rotate .= '<p class="editor-rotate-help color-muted">'.s("Choisissez la nouvelle orientation").'</p>';
					foreach([90, 180, 270] as $angle) {
						$rotate .= '<a class="editor-rotate-angle" data-action="media-rotate" data-xyz="'.encode($xyz).'" data-angle="'.$angle.'" data-confirm="'.s("Souhaitez-vous faire pivoter votre photo de {value} degrés ?", $angle).'">';
							$rotate .= '<img src="'.encode($preview).'" class="editor-rotate-image angle-'.$angle.'"/>';
						$rotate .= '</a>';
					}
				$rotate .= '</div>';

				$actions[] = $rotate;

			}

			$actions[] = '<a data-action="media-download" data-url="'.encode(new \media\EditorUi()->getUrlByHash($xyz, NULL, $version)).'">'.s("Télécharger la photo originale").'</a>';

		}

		if($figureSize > 1) {
			$actions[] = '<a data-action="media-separate" data-instance="'.encode($instanceId).'" data-confirm="'.s("Voulez-vous sortir cet élément de sa mosaïque actuelle pour qu'il soit sur une ligne entière ?").'">'.s("Créer une nouvelle mosaïque à partir de cette photo").'</a>';
		}

		if($actions) {
			$h .= '<br/>';
			$h .= '<div>';
				$h .= '<h4>'.s("Autres actions").'</h4>';
				$h .= '<hr/>';
				$h .= '<ul>';
					foreach($actions as $action) {
						$h .= '<li>'.$action.'</li>';
					}
				$h .= '</ul>';
			$h .= '</div>';
		}

		return new \Panel(
			id: 'panel-editor-media-configure',
			title: s("Paramétrer une photo"),
			body: $h,
			layer: FALSE
		);


	}

}
?>
