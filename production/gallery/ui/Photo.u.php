<?php
namespace gallery;

class PhotoUi {

	public function __construct() {

		\Asset::css('gallery', 'photo.css');

	}

	/**
	 * Une vignette ouvre la photo en grand (`EditorZoom`, zoom.js), avec les autres photos de la liste pour voisines,
	 * et Modifier et Supprimer pour qui peut les faire. Son adresse est celle de l'original, que Ctrl ou le bouton du
	 * milieu ouvrent dans un autre onglet.
	 */
	public function getList(\Collection $cPhoto, ?int $lines = NULL, int $maxDensity = 5): string {

		\Asset::js('editor', 'gallery.js');
		\Asset::js('editor', 'zoom.js');
		\Asset::css('editor', 'zoom.css');

		$id = uniqid('galleryPhotos');

		$h = '<div id="'.$id.'" class="gallery-photos" data-density="strong" data-zoom-neighbours>';

		foreach($cPhoto as $ePhoto) {

			if($ePhoto['title'] === NULL) {
				$caption = '';
			} else if(mb_strlen($ePhoto['title']) < 100) {
				$caption = encode($ePhoto['title']);
			} else {
				$caption = encode(mb_substr($ePhoto['title'], 0, 80).'...');
			}

			$url = encode(new \media\GalleryUi()->getUrlByHash($ePhoto['hash']));

			$h .= '<figure data-w="'.$ePhoto['width'].'" data-h="'.$ePhoto['height'].'" data-id="'.$ePhoto['id'].'" class="gallery-photo">';
				$h .= '<a href="'.$url.'" target="_blank" data-zoom="'.$url.'"';
					$h .= ' data-zoom-label="'.$this->getZoomLabel($ePhoto).'"';
					if($ePhoto['title'] !== NULL) {
						$h .= ' data-zoom-caption="'.encode($ePhoto['title']).'"';
					}
				$h .= '>';
					$h .= \Asset::image(new \media\GalleryUi()->getUrlByHash($ePhoto['hash'], 'm'));
					$h .= $this->getZoomActions($ePhoto);
				$h .= '</a>';
				if($caption) {
					$h .= '<figcaption>'.$caption.'</figcaption>';
				}
			$h .= '</figure>';

		}

		$h .= '</div>';

		$h .= '<script>';
		$h .= 'function '.$id.'() {
				if(window.matchMedia(\'(max-width: 575px)\').matches) {
					return 2;
				} else if(window.matchMedia(\'(max-width: 767px)\').matches) {
					return '.min($maxDensity, 3).';
				} else if(window.matchMedia(\'(max-width: 991px)\').matches) {
					return '.min($maxDensity, 4).';
				} else {
					return '.min($maxDensity, 5).';
				}
			};';
		$h .= 'new GalleryEditor(qs(\'#'.$id.'\'), {
				container: \'figure\',
				lineSize: function(n) {
					return Math.min(n, '.$id.'());
				},
				maxHeight: function() {
					return '.(250 + (5 - $maxDensity) * 50).';
				}';

		if($lines !== NULL) {

			$h .= ',
				maxItems: function() {
					if(window.matchMedia(\'(max-width: 767px)\').matches) {
						return Math.min('.$id.'() * '.($lines + 1).', Math.max(1, Math.floor('.$cPhoto->count().' / '.$id.'())) * '.$id.'());
					} else {
						return Math.min('.$id.'() * '.$lines.', Math.max(1, Math.floor('.$cPhoto->count().' / '.$id.'())) * '.$id.'());
					}
				}';

		}

		$h .= '}).listenResize().listenMutation();';
		$h .= '</script>';

		return $h;

	}

	/**
	 * L'auteur, puis le mois où la photo a été prise, et à défaut le jour où elle a été téléversée. Le rendu se pose
	 * tel quel dans un attribut : `getName()` échappe le nom, et la date n'est faite que de chiffres et de mois.
	 */
	protected function getZoomLabel(Photo $ePhoto): string {

		if($ePhoto['takenAt'] !== NULL) {
			$date = s("Photo prise en {value}", \util\DateUi::textual($ePhoto['takenAt'], \util\DateUi::MONTH_YEAR));
		} else {
			$date = s("Téléversé le {value}", \util\DateUi::numeric($ePhoto['createdAt'], \util\DateUi::DATE));
		}

		return $ePhoto['author']->getName().' · '.$date;

	}

	/**
	 * Les gestes que l'agrandi recopie à droite de la légende, pour qui peut les faire. Supprimer laisse l'agrandi
	 * ouvert : la réponse retire la vignette, et l'agrandi passe à la photo suivante.
	 */
	protected function getZoomActions(Photo $ePhoto): string {

		$h = '';

		if($ePhoto->assertUpdate()) {
			$h .= '<a href="/gallery/photo:update?structure='.$ePhoto['structure']['id'].'&id='.$ePhoto['id'].'" class="btn btn-outline-primary">'.s("Modifier").'</a>';
		}

		if($ePhoto->assertDelete()) {
			$h .= '<a data-ajax="/gallery/photo:doDelete" post-structure="'.$ePhoto['structure']['id'].'" post-id="'.$ePhoto['id'].'" class="btn btn-outline-primary" data-confirm="'.s("Voulez-vous vraiment supprimer cette photo ?").'">'.s("Supprimer").'</a>';
		}

		if($h === '') {
			return '';
		}

		return '<template data-zoom-actions>'.$h.'</template>';

	}

	public function update(Photo $ePhoto): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax('/gallery/photo:doUpdate');

			$h .= $form->hidden('structure', $ePhoto['structure']);
			$h .= $form->hidden('id', $ePhoto['id']);

			$h .= $form->dynamicGroup($ePhoto, 'title');
			$h .= $form->dynamicGroup($ePhoto, 'takenAt');

			$h .= $form->group(
				content: $form->submit(s("Enregistrer"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-photo-update',
			title: s("Modifier une photo"),
			body: $h,
			close: 'reload'
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Photo::model()->describer($property, [
			'sequence' => s("Itinéraire technique"),
			'structure' => s("Ferme de la prise de vue"),
			'series' => s("Série"),
			'task' => s("Intervention"),
			'title' => s("Légende de la photo"),
			'takenAt' => s("Date de la prise de vue"),
			'status' => s("Statut"),
		]);

		switch($property) {

			case 'title' :
				$d->placeholder = s("Ajoutez une légende pour décrire précisément cette photo.");
				break;

			case 'takenAt' :
				$d->default = function(Photo $e) {
					return $e->empty() ? \Clock::date() : $e['takenAt'];
				};
				break;

		}

		return $d;

	}

}
?>
