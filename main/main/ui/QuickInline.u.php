<?php
namespace main;

/**
 * util-quick-inline : une valeur qui devient champ sur place, dans sa cellule, au clic sur la valeur
 * ou sur ce qui la nomme (quickInline.js).
 *
 * À préférer à util-quick quand la saisie doit laisser voir ce qui l'entoure : util-quick ouvre un
 * formulaire en plein écran qui floute la page. Le champ est un formulaire ajax du cadriciel, fourni
 * par l'appelant : Entrée l'envoie, et la réponse remplace ce qui a changé.
 */
class QuickInlineUi {

	/**
	 * @param string $id L'identifiant de la boîte, que nomment open() et linked()
	 * @param string $view Ce qu'on voit au repos ; ce qu'il porte d'open() ouvre la boîte
	 * @param string $url L'action qui reçoit le champ
	 * @param array $hidden Ce que l'action doit recevoir en plus du champ
	 * @param string $field Le champ, avec son nom
	 * @param bool $binary Le champ est un fichier
	 * @param bool $submitOnBlur La sortie du champ enregistre au lieu de refermer, comme Entrée, quand la
	 * valeur a changé : pour une saisie qu'on corrige en passant, une ligne de liste par exemple, où
	 * perdre ce qu'on vient de taper en cliquant ailleurs surprendrait
	 * @param string $class Un modificateur de la boîte, util-quick-inline-wrap par exemple
	 * @param bool $local La boîte vit dans un formulaire qui s'enregistre en une fois, celui d'une création par exemple :
	 * elle n'a pas de <form> propre, que le navigateur refuserait dans un autre, et son champ part avec le formulaire
	 * parent ($url et $hidden restent vides). Entrée et le bouton valident sans envoyer ce formulaire : la boîte se
	 * referme et lève quickInlineValidate, sur laquelle l'écran redessine la valeur. La sortie du champ valide de même
	 * quand la valeur a changé. Échap referme sans valider, rend au champ la valeur qu'il avait à l'ouverture et lève
	 * quickInlineReset. La boîte porte util-quick-inline-local.
	 */
	public static function get(string $id, string $view, string $url, array $hidden, string $field, bool $binary = FALSE, bool $submitOnBlur = FALSE, string $class = '', bool $local = FALSE): string {

		\Asset::js('main', 'quickInline.js');

		if($local) {

			$h = '<div class="util-quick-inline util-quick-inline-local'.($class === '' ? '' : ' '.$class).'" id="'.$id.'" data-quick-inline-local>';
				$h .= '<span>'.$view.'</span>';
				$h .= '<div class="util-quick-inline-field">';
					$h .= $field;
					$h .= '<button type="button" class="btn btn-only-icon btn-primary" data-quick-inline-validate>'.\Asset::icon('check-lg').'</button>';
				$h .= '</div>';
			$h .= '</div>';

			return $h;

		}

		$form = new \util\FormUi();

		$h = '<div class="util-quick-inline'.($class === '' ? '' : ' '.$class).'" id="'.$id.'"'.($submitOnBlur ? ' data-quick-inline-submit-on-blur' : '').'>';
			$h .= '<span>'.$view.'</span>';
			$h .= $form->openAjax($url, ['class' => 'util-quick-inline-field'] + ($binary ? ['binary' => TRUE] : []));
				foreach($hidden as $name => $value) {
					$h .= $form->hidden($name, $value);
				}
				$h .= $field;
				$h .= $form->submit(\Asset::icon('check-lg'), ['class' => 'btn btn-only-icon btn-primary']);
			$h .= $form->close();
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le lien qui ouvre une boîte : sans identifiant, celle qui le contient.
	 */
	public static function open(string $html, string $id = ''): string {
		return '<a class="util-quick" data-quick-inline-open="'.$id.'">'.$html.'</a>';
	}

	/**
	 * Un geste qui ouvre la boîte, posé à côté de la valeur (« Remplacer ») : il a la couleur d'un
	 * lien, là où open() fait de la valeur elle-même ce qu'on clique, dans la couleur du texte.
	 */
	public static function action(string $html, string $id = ''): string {
		return '<a data-quick-inline-open="'.$id.'">'.$html.'</a>';
	}

	/**
	 * Ce qui ne se montre que pendant la saisie de la boîte, ailleurs dans la page.
	 */
	public static function linked(string $id, string $html, string $tag = 'div', string $class = ''): string {
		return '<'.$tag.' class="hide '.$class.'" data-quick-inline-for="'.$id.'">'.$html.'</'.$tag.'>';
	}

}
?>
