<?php
namespace proof;

/**
 * Le SIREN se corrige depuis sa rangée de la fiche, par la saisie rapide, avec les mêmes étapes que le
 * panneau « Corriger le justificatif » : la clé, les espaces du numéro imprimé, et la marque de
 * correction que la relecture respecte (`Proof::properties()`).
 *
 * Lancement : dev/test package=proof file=SirenQuick
 */
class SirenQuickTest extends ProofFixtureTest {

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testDoubtedSirenFromTheRow(): void {

		$eProof = $this->reload($this->depositOk());

		// Le doute que la lecture pose sur un SIREN qu'elle n'écrit pas (`ReaderLib::secure()`) : aucun formulaire ne
		// le pose, `build()` n'a donc rien à vérifier sur ces colonnes
		Proof::model()->update($eProof, ['siren' => NULL, 'vatNumber' => NULL, 'edited' => new \Set(), 'doubted' => new \Set([Proof::SIREN])]);

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof->isSirenDoubted(), 'contrôle du décor : le SIREN est douteux');
		$this->assertTrue($eProof->assertCorrectProperty('siren'), 'douteux, le SIREN se corrige depuis sa rangée');

		$this->assertFalse($this->sirenQuick($eProof, '000000050') instanceof \ReloadLayerAction, 'un numéro qui ne passe pas sa clé est refusé');
		$this->assertEquals(NULL, $this->reload($eProof)['siren'], 'et ne s\'écrit pas');

		$this->assertTrue($this->sirenQuick($eProof, '000 000 059') instanceof \ReloadLayerAction, 'un SIREN imprimé avec ses espaces s\'enregistre, et la fiche se recharge');

		$eProof = $this->reload($eProof);

		$this->assertEquals('000000059', $eProof['siren'], 'sans ses espaces');
		$this->assertFalse($eProof->isSirenDoubted(), 'le doute tombe');
		$this->assertTrue($eProof['edited']->value(Proof::THIRD_PARTY), 'comme une correction du tiers, que la relecture ne réécrit pas');

	}

	private function sirenQuick(Proof $eProof, string $siren): \Action {

		return $this->runPage('/@module/proof/Proof/doQuick', 'POST', [
			'id' => (string)$eProof['id'],
			'property' => 'siren',
			'siren' => $siren,
		], 'proof/proof');

	}

}
