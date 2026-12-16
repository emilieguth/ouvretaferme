<?php
namespace main;

/**
 * Le balisage d'une procédure que lisent la feuille du socle et les scripts des écrans qui la posent (`block.js`,
 * `learning.js`) : la liste, ses étapes, leur titre et leurs sous-étapes.
 */
class DesignProcedureTest extends \Test {

	public function testList() {

		$this->assertEquals('<ol class="util-procedure"><li class="util-procedure-step">A</li></ol>', DesignUi::getProcedure(DesignUi::getProcedureStep('A')));
		$this->assertEquals('<ol class="util-procedure util-procedure-dots mb-0"></ol>', DesignUi::getProcedure('', 'dots', class: 'mb-0'));
		$this->assertEquals('<ol class="util-procedure util-procedure-check util-block" data-block-variant-target=""></ol>', DesignUi::getProcedure('', 'check', class: 'util-block', attributes: ['data-block-variant-target' => '']));
		$this->assertEquals('<ol class="util-procedure util-procedure-tint" style="--marker-size: 2.75rem; --marker-counter: decimal-leading-zero; --marker-start: 4"></ol>', DesignUi::getProcedure('', 'tint', start: 4));

	}

	public function testListRefusals() {

		$this->assertRefused(fn() => DesignUi::getProcedure('', 'rows'), 'une variante qui n\'existe pas est acceptée');
		$this->assertRefused(fn() => DesignUi::getProcedure('', 'dots', start: 3), 'un premier numéro sur une liste sans numéros est accepté');
		$this->assertRefused(fn() => DesignUi::getProcedure('', attributes: ['class' => 'x']), 'la classe passée par les attributs est acceptée');

	}

	public function testStep() {

		$this->assertEquals('<li class="util-procedure-step"><h4 class="util-procedure-title">Titre</h4><p>Texte</p></li>', DesignUi::getProcedureStep('<p>Texte</p>', 'Titre'));
		$this->assertEquals('<li class="util-procedure-step" style="--marker-background: var(--accounting)"><div>Reçu</div></li>', DesignUi::getProcedureStep('<div>Reçu</div>', tint: 'var(--accounting)'));
		$this->assertEquals('<li class="util-procedure-step util-procedure-step-open">A</li>', DesignUi::getProcedureStep('A', open: TRUE));
		$this->assertEquals('<li class="util-procedure-step build" id="obligation-3" data-x="">A</li>', DesignUi::getProcedureStep('A', attributes: ['class' => 'build', 'id' => 'obligation-3', 'data-x' => '']));
		$this->assertEquals('<li class="util-procedure-step" id="section-a&amp;b">A</li>', DesignUi::getProcedureStep('A', attributes: ['id' => 'section-a&b']));
		$this->assertEquals('<li class="util-procedure-step">A</li>', DesignUi::getProcedureStep('A', attributes: ['id' => NULL]));

	}

	/**
	 * Avec une icône, le titre et le contenu se rangent ensemble dans la seconde colonne, l'icône restant en premier enfant.
	 */
	public function testIconStep() {

		$this->assertEquals('<li class="util-procedure-step"><i/><div><h4 class="util-procedure-title">Titre</h4><p>Texte</p></div></li>', DesignUi::getProcedureStep('<p>Texte</p>', 'Titre', icon: '<i/>'));
		$this->assertEquals('<li class="util-procedure-step"><i/><div class="util-deck"></div></li>', DesignUi::getProcedureStep('<div class="util-deck"></div>', icon: '<i/>'));

	}

	public function testSubsteps() {

		$this->assertEquals('<ol class="util-procedure-sub"><li class="util-procedure-substep">a</li></ol>', DesignUi::getProcedureSub(DesignUi::getProcedureSubstep('a')));
		$this->assertEquals('<li class="util-procedure-substep" id="block-new">a</li>', DesignUi::getProcedureSubstep('a', ['id' => 'block-new']));
		$this->assertRefused(fn() => DesignUi::getProcedureSubstep('a', ['class' => 'x']), 'la classe d\'une sous-étape passée par les attributs est acceptée');

	}

	private function assertRefused(\Closure $call, string $message): void {

		try {
			$call();
			$this->assertFail($message);
		} catch(\Exception) {
			$this->assertPass();
		}

	}

}
