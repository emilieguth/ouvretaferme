<?php
namespace structure;

/**
 * L'écriture tout ou rien de `InviteLib::createCollection()` : une invitation que `create()` refuse
 * fait annuler les autres par `rollBack()`, qui remet la pile du serveur à 0 quel que soit l'étage
 * (`Module::rollBack()`). La transaction du test et son décor sont défaits avec elle : le cas lève en
 * dernier, et ne lit plus ensuite que ce qui aurait dû ne pas survivre. D'où `CLOSED_BY_TEST`, et la
 * classe à part, sur le précédent de `accounting/asset/test/SaleRollBack.t.php`.
 *
 * Décor : `InviteCollectionFixtureTest`.
 *
 * Lancement : dev/test package=structure file=InviteCollectionRollBack
 */
class InviteCollectionRollBackTest extends InviteCollectionFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	public function testAllOrNothing(): void {

		$eStructure = $this->getAmap();

		if($eStructure->empty()) {
			return;
		}

		$fw = new \FailWatch();

		$cInvite = InviteLib::prepareCollection($eStructure, RoleLib::getOne($eStructure, 'admin'), "zztest.ic.premiere@example.org\nzztest.ic.seconde@example.org");

		$this->assertTrue($fw->ok() and $cInvite->count() === 2, 'témoin : les deux invitations ne se préparent pas');

		// Le même code sur les deux : la seconde bute sur l'unicité de `key`, comme un code tiré deux fois.
		foreach($cInvite as $eInvite) {
			$eInvite['key'] = 'zztestic1';
		}

		try {
			InviteLib::createCollection($cInvite);
		} catch(\FailAction) {
		}

		$this->assertEquals(['Invite::duplicateKey'], array_column($fw->format(), 0), 'témoin : la seconde invitation n\'est pas refusée');
		$this->assertEquals([], $this->getInvites($eStructure), 'la première invitation reste écrite');

	}

}
?>