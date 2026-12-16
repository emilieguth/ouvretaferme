<?php
namespace learning;

/**
 * Les mots et les rendus du sommaire et de la vidéo à venir (`BlockTypeLib`).
 *
 * Le sommaire se lit dans une bande à bords droits, au fond de la tête de la leçon, qui sort de la
 * colonne de lecture jusqu'au bord de la fenêtre (`learning.css`) : son chapô en tête quand il en a un,
 * puis la liste des sections à gauche, la colonne de ses blocs à droite, au-dessus au téléphone. Quand il
 * cache sa liste, le chapô se tient à gauche de la colonne (`renderSummary()`). À la lecture, la liste
 * est celle que la page a calculée (`LessonLib::fillReader()`) ; dans l'éditeur, où un geste ne renvoie
 * que le bloc qu'il touche, sans la leçon, le script la recopie des têtes de section qui suivent le
 * sommaire (`LearningSummary.fill()`).
 */
class BlockTypeUi {

	public function __construct(
		protected \block\BlockUi $blockUi = new \block\BlockUi()
	) {
	}

	public function getName(string $type, ?string $parentType = NULL, ?string $variant = NULL): string {

		return match($type) {
			BlockTypeLib::SUMMARY => s("Sommaire"),
			BlockTypeLib::VIDEO_SOON => s("Vidéo à venir"),
		};

	}

	public function getDescription(string $type, ?string $variant = NULL): string {

		return match($type) {
			BlockTypeLib::SUMMARY => s("Les sections de la leçon et une colonne de blocs"),
			BlockTypeLib::VIDEO_SOON => s("La place d'une vidéo pas encore tournée"),
		};

	}

	public function getIcon(string $type): string {

		return match($type) {
			BlockTypeLib::SUMMARY => 'list-ol',
			BlockTypeLib::VIDEO_SOON => 'camera-video',
		};

	}

	/**
	 * La lecture. Le sommaire porte `cBlockSection`, les sections qu'il liste, que seule la page de
	 * lecture prépare : l'éditeur le rend par `renderHead()`.
	 */
	public function render(\block\Block $eBlock, array $attributes = [], ?\Closure $wrap = NULL, bool $insert = FALSE): string {

		return match($eBlock['type']) {
			BlockTypeLib::SUMMARY => $this->renderSummary($eBlock, $this->getSummaryList($eBlock), $this->blockUi->render($eBlock['cBlock']), $this->getSummaryLead($eBlock), FALSE),
			BlockTypeLib::VIDEO_SOON => $this->getVideoSoon($eBlock, new \block\Block()),
		};

	}

	/**
	 * Le sommaire dans l'éditeur, avec le corps de sa colonne, où se posent ses blocs. Sa liste attend le
	 * script.
	 */
	public function renderHead(\block\Block $eBlock, string $body = ''): string {

		return match($eBlock['type']) {
			BlockTypeLib::SUMMARY => $this->renderSummary($eBlock, $this->getSummaryListEditor(), $body, $this->getSummaryLead($eBlock), TRUE),
		};

	}

	/**
	 * La bande prend sa forme de ce que le sommaire porte. Avec sa liste : le chapô en tête, la liste à
	 * gauche et la colonne à droite. Sans sa liste (`settings.sections`), le chapô prend la place de la
	 * liste, à gauche de la colonne, et passe au-dessus d'elle au téléphone : la bande ne garde pas de case
	 * vide. Sans chapô, la colonne reste seule ; sans rien dans la colonne, le chapô (`learning.css`).
	 *
	 * Lu, le sommaire prend le fond et l'encre de la tête de la leçon dans la portée de la page
	 * (`DatePublicUi::getPublic()`). L'éditeur n'est pas dans cette portée : le sommaire y porte la sienne
	 * (`util-brand-scope`, que `learning.css` règle sur la marque), pour que l'auteur voie la bande lue.
	 */
	protected function renderSummary(\block\Block $eBlock, string $list, string $aside, string $lead, bool $editor): string {

		\Asset::css('learning', 'learning.css');

		$class = $editor ? ' util-brand-scope' : '';

		if($eBlock['settings']['sections']) {

			$h = '<div class="learning-summary'.$class.'">';
				$h .= $lead;
				$h .= '<div class="learning-summary-grid">';
					$h .= '<nav class="learning-summary-nav">'.$list.'</nav>';
					$h .= '<div class="learning-summary-aside">'.$aside.'</div>';
				$h .= '</div>';
			$h .= '</div>';

		} else {

			$h = '<div class="learning-summary learning-summary-without-list'.$class.'">';
				$h .= '<div class="learning-summary-grid">';
					if($lead !== '') {
						$h .= '<div class="learning-summary-main">'.$lead.'</div>';
					}
					$h .= '<div class="learning-summary-aside">'.$aside.'</div>';
				$h .= '</div>';
			$h .= '</div>';

		}

		return $h;

	}

	protected function getSummaryListEditor(): string {
		return '<ol class="learning-summary-list" '.attr('onrender', 'LearningSummary.fill(this)').'></ol>';
	}

	/**
	 * Le chapô, en tête de la bande, au-dessus de la liste et de la colonne : le chapô d'une bande
	 * (`util-band-lead`), à l'encre de la tête de la leçon.
	 */
	protected function getSummaryLead(\block\Block $eBlock): string {

		if($eBlock['settings']['lead'] === NULL) {
			return '';
		}

		return '<div class="learning-summary-head"><p class="util-band-lead">'.encode($eBlock['settings']['lead']).'</p></div>';

	}

	/**
	 * Une ligne par section, son numéro posé par la feuille, son titre et la flèche du lien. Chaque section
	 * listée porte une ancre, la sienne ou celle que la lecture lui donne (`LessonLib::fillReader()`). Le
	 * lien nomme la page de la leçon, l'objet du sommaire : la page pose une base (`<base>`) sur laquelle
	 * une ancre seule mènerait à l'accueil. La navigation ajax le suit et défile jusqu'à l'ancre
	 * (`ajax.js`), qui s'arrête sous la barre du haut (`reboot.css`, `:where(main [id])`).
	 */
	protected function getSummaryList(\block\Block $eBlock): string {

		$url = LessonUi::url(new Lesson(['id' => $eBlock['reference']]));

		$h = '<ol class="learning-summary-list">';

			foreach($eBlock['cBlockSection'] as $eBlockSection) {
				$h .= '<li class="learning-summary-item"><a href="'.$url.'#section-'.encode($eBlockSection['anchor']).'" class="learning-summary-link">'.encode($eBlockSection['title']).\Asset::icon('arrow-right', ['class' => 'learning-summary-arrow']).'</a></li>';
			}

		$h .= '</ol>';

		return $h;

	}

	/**
	 * La vignette d'une vidéo à venir, comme celle d'une vidéo, en 16/9 : la capture de la leçon en fond,
	 * grisée, quand la page en donne une (`$eBlockCapture`, `LessonUi::getReader()`), le disque de
	 * lecture, la pastille qui dit la vidéo en tournage, et en bas son numéro et sa durée.
	 */
	public function getVideoSoon(\block\Block $eBlock, \block\Block $eBlockCapture): string {

		\Asset::css('learning', 'learning.css');

		$h = '<div class="learning-video-soon">';

			if($eBlockCapture->notEmpty()) {
				$h .= '<img src="'.encode(new \media\BlockItemUi()->getUrlByElement($eBlockCapture, 'm')).'" alt="" loading="lazy" class="learning-video-soon-image"/>';
			}

			$h .= '<span class="learning-video-soon-play">'.\Asset::icon('play-fill').'</span>';
			$h .= '<span class="badge badge-dot badge-warning learning-video-soon-badge">'.s("Vidéo en cours de tournage").'</span>';

			$h .= '<p class="learning-video-soon-kicker">';
				$h .= encode($eBlock['title']);
				if($eBlock['settings']['minutes'] !== NULL) {
					$h .= '<span class="learning-video-soon-duration">'.\Asset::icon('clock').' '.s("{minutes} min", ['minutes' => $eBlock['settings']['minutes']]).'</span>';
				}
			$h .= '</p>';

		$h .= '</div>';

		return $h;

	}

	public function getEditable(\block\Block $eBlock, \util\FormUi $form, ?string $draft): string {

		return match($eBlock['type']) {
			BlockTypeLib::SUMMARY => $this->getSummaryEditable($eBlock, $form),
			BlockTypeLib::VIDEO_SOON => $this->getVideoSoonEditable($eBlock, $form),
		};

	}

	/**
	 * Le chapô s'écrit à sa place, en tête de la bande ; la liste reste celle que le script recopie.
	 */
	protected function getSummaryEditable(\block\Block $eBlock, \util\FormUi $form): string {

		// Le champ prend la police du chapô qui l'entoure, comme tout champ en place.
		$lead = '<div class="learning-summary-head" data-wrapper="settings">';
			$lead .= '<div class="util-band-lead">'.$form->textarea('settings[lead]', $eBlock['settings']['lead'], [
				'class' => 'util-inplace-field',
				'rows' => 2,
				'maxlength' => BlockTypeLib::SUMMARY_LEAD_LIMIT,
				'placeholder' => s("Chapô de la partie (facultatif)"),
			]).'</div>';
			// Une case décochée ne poste rien : le champ caché qui la précède dit alors non.
			$lead .= $form->hidden('settings[sections]', 0);
			$lead .= $form->checkbox('settings[sections]', 1, ['checked' => $eBlock['settings']['sections'], 'callbackLabel' => fn($input) => $input.' '.s("Afficher la liste des sections")]);
		$lead .= '</div>';

		return $this->renderSummary($eBlock, $this->getSummaryListEditor(), '', $lead, TRUE);

	}

	/**
	 * Le numéro et la durée s'écrivent sous la vignette, qui reste celle de la lecture.
	 */
	protected function getVideoSoonEditable(\block\Block $eBlock, \util\FormUi $form): string {

		$h = $this->getVideoSoon($eBlock, new \block\Block());

		$h .= '<div class="learning-video-soon-fields">';
			$h .= '<div data-wrapper="title">'.$form->dynamicField($eBlock, 'title', function(\PropertyDescriber $d) {
				$d->placeholder = s("Numéro de la vidéo, par exemple Vidéo 3.1");
				$d->attributes = ['class' => 'util-inplace-field'];
			}).'</div>';
			$h .= '<div data-wrapper="settings">'.$form->number('settings[minutes]', $eBlock['settings']['minutes'], ['class' => 'util-inplace-field', 'min' => 1, 'max' => BlockTypeLib::VIDEO_SOON_MINUTES_MAX, 'placeholder' => s("Durée prévue, en minutes")]).'</div>';
		$h .= '</div>';

		return $h;

	}

}
?>
