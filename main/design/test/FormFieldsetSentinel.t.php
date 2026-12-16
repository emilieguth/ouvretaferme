<?php
namespace design;

/**
 * Test-sentinelle : aucun groupe de champs neuf encadré par la classe `form-fieldset`.
 *
 * Décidé le 2026-12-02, sur la recette du lot formulaire-regles : on range des champs qui forment une
 * notion sous un titre suivi d'un filet, `FormUi::rubric()` dans `layout()` ou
 * `$form->rubricFieldset()` sur des champs déjà rendus, et les écrans encadrés passent au filet.
 * Le cadre reste défini par `form.css` tant que l'existant le porte.
 *
 * Elle relève, dans les fichiers de présentation, la classe posée sur un élément : dans un attribut
 * `class="…"`, ou dans une chaîne qui n'est qu'une liste de classes (`'form-fieldset hide'`, la
 * valeur d'un `'class' =>`, entre guillemets simples ou doubles, suivie ou non d'une espace qu'une
 * concaténation complète). Une phrase qui nomme la classe n'est pas comptée, ni `form-fieldsets`.
 *
 * L'existant est déclaré par fichier, en nombre, et ne peut que baisser : 3 fichiers sur l'arbre du
 * lot formulaire-suite, le 2026-12-02.
 * Le cadre à légende posée sur la bordure (`form-fieldset-notched`) a deux emplois voulus, décidés le
 * 2026-12-02. La saisie d'une écriture le garde parce qu'il chapeaute la suite du formulaire et porte
 * ses états (lignes communes, paiement replié). Les dates de boutique d'une vente prennent un cadre par
 * boutique, la légende à son nom, un nom propre dont `form-fieldset-name` garde la casse. La page du
 * design system présente le cadre tant qu'il existe, dans ses fiches et son index.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - une classe composée dans une variable avant d'être posée (`$class = 'form-'.$kind`) ;
 * - une classe posée en JavaScript.
 *
 * Lancement : dev/test package=design file=FormFieldsetSentinel
 */
class FormFieldsetSentinelTest extends \dev\SentinelTest {

	const RULE = 'formFieldset';

	const DECLARED = [
		// Cadre de la saisie d'une écriture, gardé le 2026-12-02 : il chapeaute la suite du formulaire et porte ses états
		'accounting/journal/ui/OperationWrite.u.php' => 1,
		'main/design/ui/Design.u.php' => 4,
		// Dates de boutique, un cadre par boutique à son nom, décidé le 2026-12-02
		'commercialisation/selling/ui/Sale.u.php' => 1,
	];

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(self::isPresentation($file) === FALSE) {
				continue;
			}

			$this->addFound(self::RULE, $file, self::findFieldset(explode("\n", file_get_contents($path))));

		}

	}

	/**
	 * @param string[] $lines
	 * @return int[]
	 */
	public static function findFieldset(array $lines): array {

		$found = [];

		foreach($lines as $position => $line) {

			$count = preg_match_all('/class="[^"]*(?<![\w-])form-fieldset(?![\w-])|([\'"])(?:[a-z][a-z0-9-]* )*form-fieldset(?: [a-z][a-z0-9-]*)* ?\1/', $line);

			for($i = 0; $i < $count; $i++) {
				$found[] = $position + 1;
			}

		}

		return $found;

	}

	public function testDetectors(): void {

		$this->assertEquals([1, 2, 3, 4, 5, 6], self::findFieldset([
			'$h .= $form->fieldset(s("Abri"), $fields, [\'class\' => \'form-fieldset\']);',
			'[\'class\' => \'form-fieldset hide\', \'data-ref\' => \'product-new\']',
			'$attributes = [\'class\' => \'form-fieldset\'.($exists ? \'\' : \' hide\')];',
			'$h .= \'<fieldset class="form-fieldset form-fieldset-notched operation-general">\';',
			'$attributes = [\'class\' => \'form-fieldset \'.$extra];',
			'$attributes = ["class" => "form-fieldset"];',
		]));

		$this->assertEquals([], self::findFieldset([
			'$h = \'<div class="form-fieldsets">\';',
			'$h .= \'<p>\'.s("Des champs qui forment une notion vont dans form-fieldset").\'</p>\';',
			'[s("Un cadre"), \'FormUi::fieldset() + form-fieldset\', \'fieldsets\'],',
			'$h .= $form->rubricFieldset(s("Abri"), $fields);',
			'[\'class\' => \'form-fieldset-notched\']',
		]));

	}

	public function testFormFieldset(): void {

		$this->assertRatchet(self::RULE, self::DECLARED, 'groupe de champs encadré par form-fieldset (le code fait foi : ranger les champs sous FormUi::rubric() dans layout(), ou $form->rubricFieldset() sur des champs déjà rendus ; on ne déclare pas un fichier neuf, et un fichier déjà déclaré ne monte pas)');

	}

}
?>
