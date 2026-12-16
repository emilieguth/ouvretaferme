<?php
namespace structure;

/**
 * L'e-mail d'une invitation Producteur d'AMAP n'annonce le rôle de l'invitation qu'à une adresse qui
 * n'est pas déjà celle d'une personne de l'équipe de l'AMAP. Celle qui en est garde son rôle à
 * l'acceptation (`InviteLib::acceptMember()`), et `InviteLib::fillAmapMember()` le reconnaît par le
 * même `MemberLib::isMember()`.
 *
 * Trois adresses sur l'AMAP A1 du décor : le référent de son équipe, un compte du décor qui n'en est
 * pas, et une adresse sans compte. Les invitations sont construites en mémoire et jamais écrites.
 * Le rôle est lu sur le texte de l'e-mail : c'est un document remis à son destinataire.
 *
 * Lancement : dev/test package=structure file=InviteAmapProducerMail
 */
class InviteAmapProducerMailTest extends \Test {

	const EMAIL_REFERENT = 'decor.a1.referent@example.org';
	const EMAIL_OUTSIDE = 'decor.f1.admin@example.org';
	const EMAIL_UNKNOWN = 'zztest.invite.amap.producer@example.org';

	const ROLE = 'vous y serez <b>producteur</b>';

	public function testTheTeamIsNotToldTheRole(): void {

		$eStructureAmap = Structure::model()
			->select(Structure::getSelection())
			->whereId(FixtureLib::A1)
			->get();

		$eRole = RoleLib::getOne($eStructureAmap, 'producer');

		if($this->assertDecorPresent(
			$eStructureAmap->isAmap() and
			$eRole->notEmpty() and
			MemberLib::isMember(\user\UserLib::getByEmail(self::EMAIL_REFERENT, ['id']), $eStructureAmap) and
			\user\UserLib::getByEmail(self::EMAIL_OUTSIDE, ['id'])->notEmpty() and
			\user\UserLib::getByEmail(self::EMAIL_UNKNOWN, ['id'])->empty(),
			'l\'AMAP A1, son rôle Producteur, son référent, un compte qui n\'en est pas et une adresse sans compte'
		) === FALSE) {
			return;
		}

		$cases = [
			self::EMAIL_REFERENT => FALSE,
			self::EMAIL_OUTSIDE => TRUE,
			self::EMAIL_UNKNOWN => TRUE,
		];

		foreach($cases as $email => $toldRole) {

			$eInvite = new Invite([
				'id' => 1,
				'key' => 'zztestinviteamapproducermail',
				'structure' => $eStructureAmap,
				'type' => Invite::MEMBER,
				'email' => $email,
				'memberRole' => $eRole,
				'expiresAt' => NULL,
			]);

			InviteLib::fillAmapMember($eInvite);

			[, $text, $html] = InviteUi::getInviteMail($eInvite);

			$this->assertEquals($toldRole, str_contains($html, self::ROLE), $email.' : le rôle de l\'invitation');
			$this->assertTrue(str_contains($html, 'vous proposerez vos contrats à ses adhérents depuis votre structure'), $email.' : ce que l\'invitation ouvre se dit toujours');
			$this->assertEquals($toldRole, str_contains($text, 'vous y serez producteur'), $email.' : dans le texte brut aussi');

		}

	}

}
?>
