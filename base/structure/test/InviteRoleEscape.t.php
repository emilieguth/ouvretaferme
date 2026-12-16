<?php
namespace structure;

/**
 * Le nom d'un rôle s'affiche en texte dans le panneau d'invitation d'un groupe.
 *
 * Le nom d'un rôle est saisi par l'administrateur du groupe, et le champ `memberRole` le rend en
 * bouton radio : `FormUi::radios()` pose le libellé d'une option tel quel, seul `select()`
 * l'échappe. Un rôle nommé `<svg onload=…>` exécutait son script chez chaque personne qui ouvrait
 * le panneau d'invitation.
 *
 * Décor : le groupe partageant G4 et son rôle `member`, dont le test renomme une copie en mémoire.
 * Rien n'est écrit en base.
 *
 * Lancement : dev/test package=structure file=InviteRoleEscape
 */
class InviteRoleEscapeTest extends CommunityFixtureTest {

	const NAMES = [
		'<b>zz</b>Encadrement',
		'<svg onload=zzXss=1>',
	];

	public function testRoleNameIsEscaped(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->communitySharing);
		$eRoleMember = RoleLib::getOne($eStructure, 'member');

		if($this->assertDecorPresent($eRoleMember->notEmpty(), 'un rôle member sur le groupe « '.self::NAME_COMMUNITY_SHARING.' »') === FALSE) {
			return;
		}

		foreach(self::NAMES as $name) {

			$eRole = clone $eRoleMember;
			$eRole['name'] = $name;

			$eInvite = new Invite([
				'structure' => $eStructure,
				'member' => new Member(),
				'eMemberRevoked' => new Member(),
				'type' => Invite::MEMBER,
				'cRole' => new \Collection([$eRole['id'] => $eRole]),
				'memberRole' => $eRole,
				'cSection' => new \Collection(),
				'memberSection' => new Section()
			]);

			$html = new InviteUi()->createMember($eInvite)->body;

			$this->assertTrue(str_contains($html, encode($name)), 'le rôle « '.$name.' » s\'affiche en texte');
			$this->assertFalse(str_contains($html, $name), 'le rôle « '.$name.' » ne passe jamais en balise');

		}

	}

}
?>
