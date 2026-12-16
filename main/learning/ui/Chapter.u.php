<?php
namespace learning;

/**
 * Les modules d'une formation, dans son éditeur : leurs panneaux, qui portent la suppression à côté d'Enregistrer,
 * et celui du lien de partage d'un module.
 */
class ChapterUi {

	/**
	 * Le lien de partage, absolu : l'auteur le copie pour l'envoyer.
	 */
	public static function urlLink(Chapter $eChapter): string {

		$eChapter->expects(['token']);

		return \Lime::getUrl().'/formation/module/'.$eChapter['token'];

	}

	public static function urlUpdate(Chapter $eChapter): string {
		return '/learning/chapter:update?id='.$eChapter['id'];
	}

	public static function getLinkId(Chapter $eChapter): string {
		return 'learning-chapter-link-'.$eChapter['id'];
	}

	/**
	 * Le panneau du lien de partage, que la ligne du module ouvre dans l'éditeur d'une formation en
	 * ligne : ce que le lien ouvre, ce qui l'empêche encore de servir, puis le lien à copier et le
	 * geste qui le change, ou celui qui le crée. Créer et changer redessinent le panneau
	 * (`view/chapter.v.php`).
	 */
	public function link(Chapter $eChapter): \Panel {

		$eChapter->expects(['token', 'number', 'written', 'course' => ['status']]);

		$eCourse = $eChapter['course'];

		$h = '<p>'.s("Toute personne qui a le lien de ce module peut lire ses leçons, sans créer de compte. Les autres modules lui restent fermés.").'</p>';

		if($eCourse->isPaid() === TRUE) {
			$h .= $this->getLinkInfo(s("La formation est payante, mais ce lien ouvre ce module sans paiement."));
		}

		if($eCourse['status'] !== Course::PUBLISHED) {
			$h .= $this->getLinkInfo(s("Le lien ne fonctionnera qu'une fois la formation publiée."));
		}

		if($eChapter['written'] === FALSE) {
			$h .= $this->getLinkInfo(s("Ce module n'a encore aucune leçon écrite, le lien n'ouvre rien pour l'instant."));
		}

		if($eChapter['token'] === NULL) {

			$h .= '<a data-ajax="/learning/chapter:doOpenLink" post-id="'.$eChapter['id'].'" class="btn btn-primary" data-waiter>'.s("Créer le lien").'</a>';

		} else {

			$h .= DateEnrollmentUi::getCopyBox(self::getLinkId($eChapter), self::urlLink($eChapter), s("Lien copié"), FALSE, s("Copier le lien"));

			$h .= '<div class="mt-2">';
				$h .= '<a data-ajax="/learning/chapter:doRenewLink" post-id="'.$eChapter['id'].'" class="btn btn-outline-primary" data-confirm="'.s("Les personnes qui ont l'ancien lien n'auront plus accès au module. Changer le lien ?").'" data-waiter>'.s("Changer le lien").'</a>';
			$h .= '</div>';

		}

		return new \Panel(
			id: 'panel-learning-chapter-link',
			title: s("Lien de partage"),
			subTitle: CourseUi::getChapterName($eCourse, $eChapter),
			body: $h
		);

	}

	protected function getLinkInfo(string $text): string {

		$h = '<div class="util-block-info mb-2">';
			$h .= \Asset::icon('info-circle', ['class' => 'util-block-icon']);
			$h .= '<div class="util-block-info-text">';
				$h .= '<div class="util-block-info-help">'.$text.'</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La suppression du module, à côté du bouton qui enregistre son panneau, grisée quand quelque chose
	 * la retient (`acceptDelete()`). Sans droit d'écrire, le panneau ne s'ouvre pas. `$origin`, posé par
	 * la page entière seule, voyage par le geste.
	 */
	public function getDelete(Chapter $eChapter, string $origin = ''): string {

		if($eChapter->assertDelete()) {
			return '<a data-ajax="/learning/chapter:doDelete" post-id="'.$eChapter['id'].'"'.($origin === '' ? '' : ' post-origin="'.$origin.'"').' class="btn btn-outline-primary" data-confirm="'.s("Supprimer ce module et toutes ses leçons ?").'" data-waiter>'.s("Supprimer le module").'</a>';
		}

		if($this->getDeleteRefusal($eChapter) !== '') {
			return '<span class="btn btn-outline-primary disabled">'.s("Supprimer le module").'</span>';
		}

		return '';

	}

	/**
	 * Ce qui retient la suppression, dit sous les boutons du panneau, ou rien quand elle est ouverte.
	 */
	public function getDeleteRefusal(Chapter $eChapter): string {

		if($eChapter->assertDelete()) {
			return '';
		} else if($eChapter['holdsProgram']) {
			return s("Ce module porte les dernières leçons d'une formation en ligne publiée. Dépubliez-la d'abord.");
		} else if($eChapter['holdsCompleted']) {
			return s("Un inscrit a suivi toute la formation. Dépubliez-la d'abord.");
		} else {
			return '';
		}

	}

	/**
	 * Les boutons du panneau d'un module enregistré : enregistrer, supprimer, et sous eux ce qui retient la suppression.
	 */
	protected function getActions(string $submit, Chapter $eChapter, string $origin): string {

		$refusal = $this->getDeleteRefusal($eChapter);

		$h = \main\DesignUi::getActionBar($submit, $this->getDelete($eChapter, $origin));

		if($refusal !== '') {
			$h .= '<div class="util-annotation text-end mt-1">'.$refusal.'</div>';
		}

		return $h;

	}

	/**
	 * Ouvert depuis « Avant de publier », le module ajouté y ramène (`CourseUi::getOriginClose()`).
	 */
	public function create(Chapter $eChapter, string $origin = ''): \Panel {
		return $this->getPanel($eChapter, '/learning/chapter:doCreate', s("Ajouter un module"), s("Ajouter le module"), $origin);
	}

	public function update(Chapter $eChapter, string $origin = ''): \Panel {
		return $this->getPanel($eChapter, '/learning/chapter:doUpdate', s("Modifier le module"), s("Enregistrer"), $origin);
	}

	protected function getPanel(Chapter $eChapter, string $action, string $title, string $submit, string $origin = ''): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax($action);

			if($eChapter->exists()) {
				$h .= $form->hidden('id', $eChapter);
			} else {
				$h .= $form->hidden('course', $eChapter['course']);
			}

			if($origin !== '') {
				$h .= $form->hidden('origin', $origin);
			}

			$h .= $form->dynamicGroups($eChapter, ['name*', 'summary']);

			if($eChapter->exists()) {
				$h .= $form->group(content: $this->getActions($form->submit($submit), $eChapter, $origin));
			} else {
				$h .= $form->group(content: $form->submit($submit));
			}

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-chapter',
			title: $title,
			body: $h,
			// La modification reçoit ses propres origines (`page/chapter.p.php`), que le retour à « Avant
			// de publier » ne connaît pas : seule la création y revient.
			close: $eChapter->exists() ? 'passthrough' : CourseUi::getOriginClose($origin)
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Chapter::model()->describer($property, [
			'name' => s("Nom du module"),
			'summary' => s("Présentation"),
		]);

		switch($property) {

			// Le numéro est celui que l'écran écrit devant le nom partout ailleurs (« Module 2 · … ») :
			// le montrer dans le champ évite que l'auteur le tape une seconde fois. Il ne se stocke
			// pas, la page le pose sur l'élément d'après la place du module dans le programme.
			case 'name' :
				$d->prepend = fn(\util\FormUi $form, Chapter $e) => $form->addon(s("Module {value}&nbsp;·", $e['number']));
				break;

			case 'summary' :
				$d->field = 'textarea';
				break;

		}

		return $d;

	}

}
?>
