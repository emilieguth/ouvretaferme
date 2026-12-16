<?php
namespace design;

/**
 * Une note ou un message d'une ligne s'écrit par `\main\DesignUi::getCallout()` : la fonction pose la classe de
 * la teinte, celles du package et les attributs, rend toujours un div, et refuse une teinte qu'elle ne connaît pas.
 *
 * Aucune écriture en base : tout se lit dans le balisage rendu.
 *
 * Lancement : dev/test package=design file=Callout
 */
class CalloutTest extends \Test {

	public function testTones(): void {

		foreach(['info', 'success', 'todo', 'warning', 'danger'] as $tone) {
			$this->assertEquals('<div class="util-'.$tone.'">Texte</div>', \main\DesignUi::getCallout($tone, 'Texte'), 'teinte '.$tone);
		}

	}

	public function testClassAndAttributes(): void {

		$this->assertEquals(
			'<div class="util-warning mt-1 hide" data-private-warning id="note">Texte</div>',
			\main\DesignUi::getCallout('warning', 'Texte', 'mt-1 hide', ['data-private-warning', 'id' => 'note'])
		);

	}

	public function testUnknownToneIsRefused(): void {

		try {
			\main\DesignUi::getCallout('success-light', 'Texte');
			$this->assertTrue(FALSE, 'une teinte inconnue doit lever');
		} catch(\UnhandledMatchError) {
			$this->assertTrue(TRUE);
		}

	}

	public function testClassGoesThroughItsOwnArgument(): void {

		try {
			\main\DesignUi::getCallout('info', 'Texte', attributes: ['class' => 'mt-1']);
			$this->assertTrue(FALSE, 'class dans $attributes doit lever');
		} catch(\Exception) {
			$this->assertTrue(TRUE);
		}

	}

}
?>
