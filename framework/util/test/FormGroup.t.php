<?php
namespace util;

class FormGroupTest extends \Test {

	public function testClassWrittenOnce() {

		$html = new FormUi()->group('Étape', '<input name="step"/>', ['data-wrapper' => 'step', 'class' => 'hide']);

		$this->assertTrue(preg_match('/^<div [^>]*>/', $html, $match) === 1);
		$this->assertEquals(1, substr_count($match[0], 'class='), 'la classe passe par l\'attribut : '.$match[0]);
		$this->assertEquals(1, substr_count($match[0], 'hide'), 'la classe ne paraît qu\'une fois dans la balise : '.$match[0]);
		$this->assertEquals(1, substr_count($match[0], 'form-group'), 'form-group ne paraît qu\'une fois dans la balise : '.$match[0]);

	}

	public function testForStaysOnLabel() {

		$html = new FormUi()->group('Période', '<input name="opensAt"/>', ['data-wrapper' => 'opensAt', 'for' => FALSE]);

		$this->assertTrue(preg_match('/^<div [^>]*>/', $html, $match) === 1);
		$this->assertFalse(str_contains($match[0], 'for='), 'for gouverne le label et ne s\'écrit pas sur la div : '.$match[0]);
		$this->assertFalse(str_contains($html, 'for='), 'le label reste sans for : '.$html);

	}

	public function testForTargetsOwnField() {

		$form = new FormUi();
		$field = $form->text('title');
		$id = $form->getLastFieldId();

		$this->assertTrue(str_contains($form->group('Titre', $field), '<label for="'.$id.'"'), 'le libellé vise le champ que son groupe enveloppe');

	}

	public function testForSkipsPreviousField() {

		$form = new FormUi();
		$form->group('Titre', $form->text('title'));

		$html = $form->group('Étiquettes', '<div class="omnibox"><input name="tags"/></div>');

		$this->assertFalse(str_contains($html, 'for='), 'un groupe sans champ rendu par FormUi ne vise pas le champ du groupe précédent : '.$html);

	}

	public function testNoEmptyFor() {

		$html = new FormUi()->group('Étape', '<input name="step"/>');

		$this->assertFalse(str_contains($html, 'for='), 'aucun champ rendu, aucun for vide : '.$html);

	}

	public function testNested() {

		$html = new FormUi()->group('Étape', '<input name="step"/>', ['data-wrapper' => 'step'], nested: TRUE);

		$this->assertTrue(preg_match('/^<div [^>]*>/', $html, $match) === 1);
		$this->assertEquals(1, substr_count($match[0], 'class='), 'la classe ne paraît qu\'une fois dans la balise : '.$match[0]);
		$this->assertTrue($html !== new FormUi()->group('Étape', '<input name="step"/>', ['data-wrapper' => 'step']), 'un groupe imbriqué se distingue d\'un groupe simple');

	}

	/**
	 * form-group-plain écarte un groupe du précédent (form.css) : seul un groupe sans libellé d'un formulaire en une colonne
	 * la prend, ni un groupe imbriqué, ni une rangée de FormUi::row(), ni un groupe du formulaire en deux colonnes.
	 */
	public function testPlain() {

		$oneColumn = fn() => new FormUi(['columns' => 1]);

		$this->assertPlain(TRUE, $oneColumn()->group(content: '<button>Envoyer</button>'), 'sans libellé, en une colonne');
		$this->assertPlain(FALSE, $oneColumn()->group('Titre', '<input name="title"/>'), 'avec libellé');
		$this->assertPlain(FALSE, $oneColumn()->group(content: '<p>Note</p>', nested: TRUE), 'imbriqué');
		$this->assertPlain(FALSE, $oneColumn()->group(NULL, '<div class="util-fields"></div>', ['class' => 'form-group-row']), 'rangée de FormUi::row()');
		$this->assertPlain(FALSE, new FormUi()->group(content: '<button>Envoyer</button>'), 'en deux colonnes');

	}

	private function assertPlain(bool $expected, string $html, string $case): void {

		$this->assertTrue(preg_match('/^<div [^>]*>/', $html, $match) === 1);
		$this->assertEquals($expected, str_contains($match[0], 'form-group-plain'), $case.' : '.$match[0]);

	}

}
?>
