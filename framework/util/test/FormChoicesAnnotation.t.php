<?php
namespace util;

/**
 * L'annotation d'une option de FormUi::choices() est un enfant direct du libellé, après le span du nom :
 * `component.css` atténue chaque enfant d'une option désactivée sauf `> .util-annotation`, donc une annotation
 * rendue dans le span du nom se lirait au tiers de son contraste.
 */
class FormChoicesAnnotationTest extends \Test {

	public function testAnnotationAfterName() {

		$html = new FormUi()->choices('hat', [
			'bob' => ['label' => 'Bob', 'image' => '<img src="bob.png"/>'],
			'bonnet' => ['label' => 'Bonnet', 'image' => '<img src="bonnet.png"/>', 'attributes' => ['disabled' => 'disabled'], 'annotation' => 'Plus en stock'],
		], 'bob');

		$this->assertTrue(str_contains($html, '<img src="bonnet.png"/><span>Bonnet</span><span class="util-annotation">Plus en stock</span></label>'), 'l\'annotation suit le span du nom, dans le libellé : '.$html);
		$this->assertEquals(1, substr_count($html, 'util-annotation'), 'seule l\'option annotée porte une annotation : '.$html);

	}

	public function testAnnotationMultiple() {

		$html = new FormUi()->choices('hat', [
			'bonnet' => ['label' => 'Bonnet', 'image' => '<img src="bonnet.png"/>', 'attributes' => ['disabled' => 'disabled'], 'annotation' => 'Plus en stock'],
		], [], ['multiple' => TRUE]);

		$this->assertTrue(str_contains($html, '<span>Bonnet</span><span class="util-annotation">Plus en stock</span></label>'), 'l\'annotation suit le nom avec l\'option multiple : '.$html);

	}

	public function testWithoutAnnotation() {

		$html = new FormUi()->choices('hat', [
			'' => ['label' => 'Aucun', 'image' => NULL],
			'bob' => ['label' => 'Bob', 'image' => '<img src="bob.png"/>', 'content' => '<input type="hidden" name="x" value="1"/>'],
		], 'bob');

		$this->assertTrue(str_contains($html, '<input type="hidden" name="x" value="1"/><img src="bob.png"/><span>Bob</span></label>'), 'sans annotation, le libellé finit sur le span du nom comme avant : '.$html);
		$this->assertFalse(str_contains($html, 'util-annotation'), 'sans annotation, rien n\'est ajouté : '.$html);

	}

}
?>
