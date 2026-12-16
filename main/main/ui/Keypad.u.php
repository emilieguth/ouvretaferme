<?php
namespace main;

/**
 * util-keypad : un pavé de saisie numérique, des cases où le libellé se lit au-dessus de la valeur, et des touches qui
 * écrivent dans la case qui a le focus (`MainKeypad`, keypad.js ; keypad.css). Au doigt, ses touches remplacent le
 * clavier du système ; à la souris, le clavier écrit les chiffres, et il ne reste sous les cases que OK et la touche de
 * la quatrième colonne.
 *
 * Le socle porte la case, la frappe et les touches. Le package qui emploie le pavé range ses cases sur la grille, choisit
 * sa touche de la quatrième colonne et dit ce qu'elle fait en prolongeant `MainKeypad` (`pressSide()`), comme
 * `selling\KeypadUi` et `SellingKeypad` pour un article.
 */
class KeypadUi {

	public function __construct() {

		\Asset::css('main', 'keypad.css');
		\Asset::js('main', 'keypad.js');

	}

	/**
	 * Une case du pavé : son libellé, puis `$content`, le groupe du champ (`applyInput()`) et ce qui le suit.
	 * `util-keypad-field-wide` dans `$class` lui donne le rang entier. Comme `applyInput()`, elle ne charge rien : la page
	 * qui pose des cases instancie la classe, qui charge la feuille et le script.
	 */
	public static function getField(string $label, string $content, string $class = '', array $attributes = []): string {

		$attributes['class'] = 'util-keypad-field'.($class === '' ? '' : ' '.$class);

		$h = '<div '.attrs($attributes).'>';
			$h .= '<span class="util-keypad-label">'.$label.'</span>';
			$h .= $content;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un champ d'un describer dans sa case du pavé : `$prepend`, le cadenas d'une valeur que le calcul peut écrire, et
	 * l'unité, que l'appelant pose en `append`, prennent leur place dans la case, le champ de saisie celle de la valeur.
	 */
	public static function applyInput(\PropertyDescriber $d, ?\Closure $prepend = NULL): void {

		$d->inputGroup = ['class' => 'util-keypad-group'];

		if($prepend !== NULL) {
			$d->prepend = $prepend;
		}

		$attributes = $d->attributes;
		$d->attributes = function(\util\FormUi $form, \Element $e) use($attributes) {
			if($attributes === NULL) {
				$values = [];
			} else if(is_closure($attributes)) {
				$values = $attributes($form, $e);
			} else {
				$values = $attributes;
			}
			$values['class'] = 'util-keypad-input '.($values['class'] ?? '');
			// Le pavé sélectionne lui-même la valeur au focus, et le clic suivant y place le curseur (`MainKeypad.selectField()`) :
			// le `this.select()` que le formulaire pose à chaque clic resélectionnerait une valeur en cours de frappe
			unset($values['onclick']);
			return $values;
		};

	}

	/**
	 * Les touches du pavé, sur quatre rangs, où OK tient deux rangs (keypad.css). Elles écrivent dans le champ qui a le
	 * focus, et le gardent : `MainKeypad.press()`. `$side` est la touche de la quatrième colonne, sa clé et son libellé
	 * (`['discount' => s("Remise")]`), que `pressSide()` reçoit du package ; sans elle, OK tient les trois rangs du bas.
	 * `$handler` est la classe qui reçoit les gestes.
	 *
	 * `$d`, le describer de la propriété où les touches écrivent, ne garde que les touches qu'elle admet : la virgule
	 * pour un nombre décimal, le signe pour une plage qui descend sous zéro. Le zéro prend la place de celles qui
	 * manquent. Sans describer, comme pour un pavé de plusieurs cases, toutes les touches restent.
	 *
	 * `$ok`, le libellé des deux touches OK, dit ce qu'elles font quand OK ne suffit pas (« Ajouter », « Remplacer ») ;
	 * le package le réécrit sur `[data-key="ok"]` quand le pavé change de geste.
	 */
	public function getKeys(string $handler, array $side = [], ?string $id = NULL, ?\PropertyDescriber $d = NULL, ?string $ok = NULL): string {

		$sideKey = array_key_first($side);
		$ok ??= s("OK");

		$keys = [
			'7' => '7', '8' => '8', '9' => '9', 'back' => \Asset::icon('backspace'),
			'4' => '4', '5' => '5', '6' => '6', ...$side,
			'1' => '1', '2' => '2', '3' => '3', 'ok' => $ok,
			'0' => '0',
		];

		if($d === NULL or str_starts_with($d->type, 'float') or $d->type === 'decimal') {
			$keys['comma'] = ',';
		}

		if($d === NULL or $d->range[0] < 0) {
			$keys['sign'] = '±';
		}

		// Un clic sur une touche, ou entre elles, garde le focus au champ où elles écrivent
		$h = '<div class="util-keypad-keys'.($side === [] ? ' util-keypad-keys-without-side' : '').'"'.($id === NULL ? '' : ' id="'.$id.'"').' onmousedown="event.preventDefault()">';

			// Sans écran tactile, le clavier écrit les chiffres : il ne reste sous les cases que OK et la touche de la
			// quatrième colonne (keypad.css)
			$h .= '<button type="button" class="btn btn-lg btn-secondary util-keypad-ok util-keypad-fold" data-key="ok" onclick="'.$handler.'.press(this)">'.$ok.'</button>';

			if($side !== []) {
				$h .= '<button type="button" class="btn btn-lg btn-neutral-secondary util-keypad-fold" data-key="'.$sideKey.'" data-side onclick="'.$handler.'.press(this)">'.$side[$sideKey].'</button>';
			}

			foreach($keys as $key => $label) {
				$h .= '<button type="button" class="btn btn-lg '.($key === 'ok' ? 'btn-secondary util-keypad-ok' : 'btn-neutral-secondary').' util-keypad-key" data-key="'.$key.'"'.($key === $sideKey ? ' data-side' : '').' onclick="'.$handler.'.press(this)">'.$label.'</button>';
			}

		$h .= '</div>';

		return $h;

	}

}
?>
