<?php
namespace structure;

/**
 * Une invitation ouverte par un compte déjà membre de la structure qu'elle fait rejoindre.
 *
 * L'acceptation la refuse (`InviteLib::validateJoin()`, « déjà membre »). Le lien d'invitation ne
 * doit donc rien proposer qu'elle refuserait : aucune ferme à partager, et le refus à la place du
 * formulaire. Vu sur un groupe de la dev le 2026-11-11, où un membre cochait une ferme puis se
 * voyait refuser au clic.
 *
 * Décor : le lecteur principal, administrateur du groupe silencieux G5, administre des fermes
 * qu'il n'y a pas partagées ; il n'est pas membre de G3, le témoin.
 * Isolation : une transaction par méthode, annulée en tearDown() (`CommunityRouteTest`).
 *
 * Lancement : dev/test package=structure file=InviteJoined
 */
class InviteJoinedTest extends CommunityRouteTest {

	public function testMemberIsOfferedNoFarm(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline(\user\UserLib::getById($this->user, \user\User::getSelection()));

		$eInviteJoined = $this->getInvite($this->getStructure($this->communitySilent));
		$eInviteNew = $this->getInvite($this->getStructure(FixtureLib::G3));

		if($this->assertDecorPresent($eInviteNew['cStructureShareable']->notEmpty(), 'le lecteur principal a des fermes à partager avec un groupe dont il n\'est pas membre') === FALSE) {
			\user\ConnectionLib::setOnline(new \user\User());
			return;
		}

		$this->assertTrue(StructureLib::getShareableByUser(\user\ConnectionLib::getOnline(), $eInviteJoined['structure'])->notEmpty(), 'le cas : il a aussi des fermes non partagées avec le groupe dont il est membre');

		$this->assertTrue($eInviteJoined->isJoined(), 'le membre est reconnu comme tel');
		$this->assertTrue($eInviteJoined['cStructureShareable']->empty(), 'et aucune ferme ne lui est proposée');
		$this->assertFalse($eInviteNew->isJoined(), 'le non-membre n\'est pas pris pour un membre');

		$fw = new \FailWatch();

		InviteLib::validateJoin($eInviteJoined);

		$this->assertTrue($fw->has('Invite::alreadyJoined'), 'l\'acceptation refuse le membre pour la même raison');

		\user\ConnectionLib::setOnline(new \user\User());

	}

	/**
	 * Une invitation par lien, comme celle que la page des membres crée, préparée comme la page
	 * `/invitation` la prépare. Montée en mémoire : la page ne la relit que par sa clé.
	 */
	private function getInvite(Structure $eStructure): Invite {

		$eInvite = new Invite([
			'id' => 1,
			'key' => 'zztestinvitejoined',
			'structure' => $eStructure,
			'type' => Invite::MEMBER,
			'memberRole' => RoleLib::getOne($eStructure, 'member'),
			'memberSection' => new Section(),
			'email' => NULL,
			'status' => Invite::PENDING,
			'expiresAt' => NULL,
			'limit' => NULL,
			'used' => 0,
		]);

		InviteLib::prepareShare($eInvite);

		return $eInvite;

	}

}
?>
