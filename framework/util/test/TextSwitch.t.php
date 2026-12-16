<?php
namespace util;

class TextSwitchTest extends \Test {

	/**
	 * La balise de l'interrupteur dit s'il s'atteint au clavier, ce que l'œil ne voit pas : sans adresse,
	 * un bouton, que Tab atteint et qu'Entrée et Espace basculent ; avec une adresse, un lien ; verrouillé,
	 * un bouton désactivé, sans aucun attribut d'action.
	 */
	public function testTagFollowsTheKeyboard() {

		$action = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.TextUi::switch(['data-ajax' => '/x:doUpdate', 'post-on' => 1], on: FALSE).'</body>', LIBXML_NOERROR);
		$node = $action->querySelector('.field-switch');

		$this->assertEquals('BUTTON', $node?->tagName, 'sans adresse, l\'interrupteur n\'est pas un bouton');
		$this->assertEquals('button', $node?->getAttribute('type'), 'le bouton enverrait le formulaire qui l\'entoure');
		$this->assertEquals('/x:doUpdate', $node?->getAttribute('data-ajax'), 'le geste du bouton est perdu');
		$this->assertEquals(0, $node?->querySelectorAll('div')->length, 'un bouton n\'admet pas de div');

		$link = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.TextUi::switch(['href' => '/x?mode=1'], on: TRUE).'</body>', LIBXML_NOERROR);
		$node = $link->querySelector('.field-switch');

		$this->assertEquals('A', $node?->tagName, 'avec une adresse, l\'interrupteur n\'est plus un lien');
		$this->assertEquals('/x?mode=1', $node?->getAttribute('href'), 'le lien perd son adresse');

		$null = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.TextUi::switch(['href' => NULL, 'data-ajax' => '/x:doUpdate'], on: FALSE).'</body>', LIBXML_NOERROR);
		$node = $null->querySelector('.field-switch');

		$this->assertEquals('BUTTON', $node?->tagName, 'une adresse à NULL rend un lien sans adresse, que le clavier n\'atteint pas');

		$locked = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.TextUi::switch(['href' => '/x', 'data-ajax' => '/x:doUpdate', 'data-confirm' => 'Sûr ?', 'disabled' => TRUE], on: TRUE).'</body>', LIBXML_NOERROR);
		$node = $locked->querySelector('.field-switch');

		$this->assertEquals('BUTTON', $node?->tagName, 'verrouillé, l\'interrupteur n\'est pas un bouton');
		$this->assertTrue($node?->hasAttribute('disabled'), 'verrouillé, le bouton s\'atteint encore au clavier');
		$this->assertFalse($node?->hasAttribute('href') or $node?->hasAttribute('data-ajax') or $node?->hasAttribute('data-confirm'), 'verrouillé, l\'interrupteur garde un attribut d\'action');

	}

}
?>
