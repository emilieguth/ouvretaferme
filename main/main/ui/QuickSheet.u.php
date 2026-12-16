<?php
namespace main;

/**
 * La feuille de modification rapide : la valeur qu'on touche s'ouvre dans la feuille du pavé, en bas au téléphone et au
 * centre dès 576 px (`util-sheet-modal-sm-up`), quelle que soit sa sorte (`MainQuickSheet`, quickSheet.js). La tête
 * nomme ce qu'on modifie, le libellé du champ se pose au-dessus de lui, hors de sa case, et OK envoie le formulaire.
 * Une tête qui nomme déjà le champ (`$d->quickTitleIsLabel`) en devient le libellé, et rien ne le répète au-dessus.
 *
 * Un nombre se saisit dans la case du pavé (`util-keypad-field-plain`) et ses touches, que `KeypadUi::getKeys()`
 * borne à ce que la propriété admet. Une autre sorte garde son champ de formulaire, une liste déroulante son `select`,
 * des valeurs fixes ou un oui/non leurs rangs, suivis du seul OK (`util-keypad-submit`).
 */
class QuickSheetUi {

	/**
	 * `MainQuickSheet` prolonge `MainKeypad` : son script vient après celui du pavé.
	 */
	public function __construct() {

		new KeypadUi();
		\Asset::js('main', 'quickSheet.js');

	}

	/**
	 * La feuille, fermée : elle s'ouvre à son rendu (`onrender`), une fois posée dans la page, et se retire à sa
	 * fermeture. `$handler` est la classe qui l'ouvre et reçoit les gestes, `MainQuickSheet` ou une classe qui la
	 * prolonge.
	 *
	 * @param string $url L'action qui reçoit le champ, `property` et `$hidden`
	 * @param array $hidden Ce que l'action reçoit en plus du champ et de la propriété
	 * @param string $property La propriété, à laquelle le serveur rattache son refus
	 * @param string $title Ce qu'on modifie, dans la tête, en texte
	 * @param string|null $label Le libellé du champ, au-dessus de lui ; NULL quand le titre nomme déjà le champ, et en
	 * devient le libellé
	 * @param string $field Le champ et ce qui le suit ; pour un nombre, le groupe que `KeypadUi::applyInput()` pose
	 * @param \PropertyDescriber|null $d Le describer d'un nombre, que le pavé saisit ; sans lui, le champ garde sa forme
	 * @param string|null $confirm La question posée avant l'envoi, la `quickConfirm` du describer
	 * @param array $group Les attributs que le describer pose sur le groupe du champ (`$d->group`), dont la feuille tient
	 * lieu
	 * @param string $labelAfter Ce que le describer pose après le libellé (`$d->labelAfter`), une aide, que
	 * `FormUi::dynamicGroup()` rend dans le libellé : ici dans celui du champ, ou en tête du groupe quand le titre de la
	 * feuille tient lieu de libellé
	 * @param string $after Ce qui suit la case du pavé, sous elle : la consigne d'un nombre
	 * @param bool $sheetLabel FALSE quand le champ rend lui-même son libellé (`$d->quickSheetLabel = FALSE`) : la
	 * feuille n'en pose pas au-dessus de lui, et la tête garde le titre
	 */
	public function get(string $url, array $hidden, string $property, string $title, ?string $label, string $field, ?\PropertyDescriber $d = NULL, ?string $confirm = NULL, string $handler = 'MainQuickSheet', array $group = [], string $labelAfter = '', string $after = '', bool $sheetLabel = TRUE): string {

		$form = new \util\FormUi(['columns' => 1]);

		$wrapper = [
			'class' => 'form-group util-keypad-field-wide'.(isset($group['class']) ? ' '.$group['class'] : ''),
			'data-wrapper' => $property,
		] + $group;

		$content = ($d === NULL) ? $field : '<div class="util-keypad-field util-keypad-field-wide util-keypad-field-plain">'.$field.'</div>';

		// `data-quick-own` : la réponse d'une modification rapide se pose dans la page, sans la liste déroulante de `Lime.Quick`
		$h = '<div class="util-sheet util-sheet-modal-sm-up" data-quick-own onrender="'.$handler.'.open(this)" hidden>';
			$h .= '<div class="util-sheet-scrim" onclick="'.$handler.'.close()"></div>';
			$h .= '<div class="util-sheet-panel" tabindex="-1">';
				$h .= '<div class="util-sheet-grab"></div>';
				$h .= '<div class="util-sheet-head">';
					$h .= '<h3 class="text-break">'.($label === NULL ? $this->getTitleLabel($title, $field) : encode($title)).'</h3>';
					$h .= '<a class="util-sheet-close" onclick="'.$handler.'.close()">'.\Asset::icon('x-lg').'</a>';
				$h .= '</div>';
				$h .= '<div class="util-sheet-body util-sheet-body-inset">';

					$h .= $form->openAjax($url, ['class' => 'util-keypad'] + ($confirm === NULL ? [] : ['data-quick-sheet-confirm' => $confirm]));

						$h .= $form->hidden('property', $property);

						foreach($hidden as $name => $value) {
							$h .= $form->hidden($name, $value);
						}

						$h .= '<div class="util-keypad-fields">';
							$h .= '<div '.attrs($wrapper).'>';
								if($label !== NULL and $sheetLabel) {
									$h .= $this->getLabel($label.$labelAfter, $field);
								} else {
									$h .= $labelAfter;
								}
								$h .= '<div>'.$content.$after.'</div>';
							$h .= '</div>';
						$h .= '</div>';

						if($d === NULL) {
							$h .= $form->submit(s("OK"), ['class' => 'btn btn-lg btn-secondary util-keypad-ok util-keypad-submit']);
						} else {
							$h .= new KeypadUi()->getKeys($handler, d: $d);
						}

					$h .= $form->close();

				$h .= '</div>';
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le libellé vise le premier champ visible du rendu. Des rangs à choix, radios ou cases, n'ont pas de champ unique
	 * à viser : ils gardent un libellé de groupe, comme `FormUi::group()` le leur donne.
	 */
	protected function getLabel(string $label, string $field): string {

		$id = $this->getFieldId($field);

		if($id !== NULL) {
			return '<label for="'.$id.'" class="form-control-label">'.$label.'</label>';
		} else {
			return '<label class="form-control-label">'.$label.'</label>';
		}

	}

	/**
	 * Le titre de la tête, quand il nomme le champ, en est le libellé.
	 */
	protected function getTitleLabel(string $title, string $field): string {

		$id = $this->getFieldId($field);

		if($id !== NULL) {
			return '<label for="'.$id.'">'.encode($title).'</label>';
		} else {
			return encode($title);
		}

	}

	protected function isFieldDisabled(string $field): bool {

		return (
			preg_match('/<(?:input(?![^>]*\stype="(?:hidden|radio|checkbox)")|select|textarea)\b[^>]*>/', $field, $match) === 1 and
			preg_match('/\sdisabled="/', $match[0]) === 1
		);

	}

	protected function getFieldId(string $field): ?string {

		if(preg_match('/<(?:input(?![^>]*\stype="(?:hidden|radio|checkbox)")|select|textarea)\b[^>]*\sid="([^"]+)"/', $field, $match) === 1) {
			return $match[1];
		} else {
			return NULL;
		}

	}

	/**
	 * La modification rapide d'une propriété dans la feuille, que `FormUi::quick()` demande à l'application
	 * (`UtilSetting::setQuickFieldResolver()`, posé par main/Lime.s.php), ou NULL pour garder la bulle du cadriciel.
	 * Toute propriété s'ouvre dans la feuille, sauf celle que son describer exclut par `$d->quickSheet = FALSE`, la raison
	 * en commentaire à côté. La bulle reste aussi le repli d'un éditeur, d'une propriété sans libellé ni tête, d'un nombre
	 * désactivé et d'un champ désactivé que son describer construit (plus bas).
	 *
	 * La tête nomme ce qu'on modifie par `$d->quickTitle`, une chaîne ou une closure sur l'élément qui rend NULL pour
	 * retomber sur le libellé. Comme `quickConfirm`, elle ne lit que ce que le callback de la page (`ModulePage::quick()`) a préparé.
	 * Quand cette tête nomme déjà le champ, « Date du justificatif » au-dessus de « Date », le describer pose aussi
	 * `$d->quickTitleIsLabel` : la tête devient le libellé du champ, comme sans `quickTitle`, et le libellé ne se répète
	 * pas au-dessus. Un nombre se saisit au pavé.
	 *
	 * Un champ qui rend lui-même son libellé, pour le masquer avec ce qu'il coiffe, le dit par `$d->quickSheetLabel =
	 * FALSE` : la feuille n'en pose pas au-dessus de lui, et la tête nomme ce qu'on modifie par `quickTitle`. C'est le
	 * « dont TVA » de la feuille de la seule TVA d'un justificatif, que l'interrupteur « TVA autoliquidée » masque avec
	 * les taux (`ProofUi::getVatQuickField()`).
	 *
	 * La feuille tient lieu du groupe du champ (`FormUi::dynamicGroup()`), et en porte les attributs : le describer y
	 * règle ce qui dépend de l'élément, comme le libellé et l'unité d'un nombre de graines, par plant ou par trou (crop.css).
	 * Elle en porte aussi l'aide qui suit le libellé (`$d->labelAfter`), que la bulle ne montrait pas : celle de la
	 * recherche d'un SIREN ou d'un SIRET, le SIREN illisible d'un justificatif.
	 */
	public static function resolve(\Element $e, string $property, ?\PropertyDescriber $d, string $url, array $hidden): ?string {

		if(
			$d === NULL or
			$d->quickSheet === FALSE or
			($d->type !== NULL and str_starts_with($d->type, 'editor'))
		) {
			return NULL;
		}

		$label = is_closure($d->label) ? ($d->label)($e) : $d->label;
		$title = is_closure($d->quickTitle) ? ($d->quickTitle)($e) : $d->quickTitle;
		$confirm = is_closure($d->quickConfirm) ? ($d->quickConfirm)($e) : $d->quickConfirm;
		$group = is_closure($d->group) ? ($d->group)($e) : $d->group;
		$labelAfter = is_closure($d->labelAfter) ? ($d->labelAfter)($e) : $d->labelAfter;

		if($label === NULL and $title === NULL) {
			return NULL;
		}

		$isNumber = self::isNumber($d);

		// L'unité prend sa place dans la case du pavé, que `KeypadUi::applyInput()` laisse à l'appelant. Le cadriciel ne pose
		// le groupe du champ, où le pavé range la valeur, qu'autour d'un champ qui a un ajout, d'où l'ajout vide sans unité.
		// Une consigne du describer, un texte qui ne se lit pas sur l'élément, passe sous la case, là où `FormUi::group()`
		// la pose sous le champ : dans la case, elle se lirait comme la valeur. Ce qui se lit sur l'élément, le prix hors
		// taxes d'un prix saisi toutes taxes comprises, reste sous la valeur, dans la case (keypad.css).
		$after = '';

		$field = new \util\FormUi()->dynamicField($e, $property, $isNumber ? function(\PropertyDescriber $d) use(&$after) {

			KeypadUi::applyInput($d);

			if(is_string($d->after)) {
				$after = $d->after;
				$d->after = NULL;
			}

			$unit = $d->unit;
			$d->unit = NULL;

			if($d->append === NULL) {
				$append = [];
			} else if(is_array($d->append)) {
				$append = $d->append;
			} else {
				$append = [$d->append];
			}

			if($unit !== NULL) {
				array_unshift($append, fn(\util\FormUi $form, \Element $e, string $property, mixed $field, array $attributes) => '<span class="util-keypad-unit">'.(is_closure($unit) ? $unit($form, $e, $property, $field, $attributes) : $unit).'</span>');
			}

			$d->append = $append;

		} : NULL);

		$sheet = new self();

		// Un nombre désactivé ne se tape pas au pavé : le multiple de vente d'un produit qui ne se vend pas à cette
		// clientèle, que la fiche du produit n'ouvre pas (`ProductUi::getRecordPrice()`). Un champ du module désactivé,
		// le prix de cette clientèle, que la liste des variantes ouvre pourtant, ne s'envoie pas non plus. Les deux
		// gardent la bulle.
		if(($isNumber or is_closure($d->field)) and $sheet->isFieldDisabled($field)) {
			return NULL;
		}

		// Des rangs à choix n'ont pas de champ que la tête puisse viser : leur libellé de groupe, non lié, se perdrait
		if($title !== NULL and $d->quickTitleIsLabel === TRUE) {

			if($sheet->getFieldId($field) === NULL) {
				throw new \Exception('quickTitleIsLabel needs a single field to label, not choice rows');
			}

			$label = NULL;

		}

		// Sans quickTitle, le libellé passerait dans la tête, au-dessus du champ qui le rend déjà
		if($d->quickSheetLabel === FALSE and $title === NULL) {
			throw new \Exception('quickSheetLabel needs a quickTitle, the head would repeat the label the field renders');
		}

		// La feuille poste elle-même la propriété
		unset($hidden['property']);

		return $sheet->get($url, $hidden, $property, $title ?? $label, ($title === NULL) ? NULL : $label, $field, $isNumber ? $d : NULL, $confirm, group: $group, labelAfter: $labelAfter ?? '', after: $after, sheetLabel: $d->quickSheetLabel !== FALSE);

	}

	/**
	 * Un nombre que le describer laisse au champ du cadriciel, sans liste de valeurs ni champ à lui, se saisit au pavé,
	 * dont les touches suivent le type.
	 */
	public static function isNumber(\PropertyDescriber $d): bool {

		return (
			$d->field === 'default' and
			$d->values === [] and
			$d->type !== NULL and
			(str_starts_with($d->type, 'int') or str_starts_with($d->type, 'float') or $d->type === 'decimal')
		);

	}

}
?>
