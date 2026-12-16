<?php
namespace structure;

/**
 * Les invitations à plusieurs adresses de la mise en route d'une AMAP (`structure/invite:doCreateCollection`),
 * et la même préparation sous les invitations de la mise en route d'un groupe
 * (`InviteLib::prepareCollection()`).
 *
 * Ce qui s'y prouve :
 * 1. le bureau et les producteurs sont invités au rôle de leur public, une invitation par adresse,
 *    deux graphies d'une adresse n'en faisant qu'une, chacune acceptable une fois ; la date
 *    d'expiration n'est lue que pour le bureau ;
 * 2. un public forgé, une liste vide, une adresse refusée, une adresse déjà invitée, une liste trop
 *    longue, une AMAP fermée et un membre qui n'administre pas sont refusés, sans rien écrire ;
 * 3. un groupe reçoit des invitations acceptables une fois, comme l'AMAP.
 *
 * L'écriture tout ou rien est dans `InviteCollectionRollBackTest`. Décor : `InviteCollectionFixtureTest`.
 *
 * Lancement : dev/test package=structure file=InviteCollection
 */
class InviteCollectionTest extends InviteCollectionFixtureTest {

	public function testAdminsAndProducersAreInvited(): void {

		$eStructure = $this->getAmap();

		if($eStructure->empty()) {
			return;
		}

		$this->setClock('2026-11-23 10:00:00');

		$this->assertEquals([\ReloadAction::class, NULL], $this->post([
			'structure' => $eStructure['id'],
			'audience' => 'admin',
			'emails' => "zztest.ic.bureau1@example.org\nZZtest.IC.Bureau1@example.org, zztest.ic.bureau2@example.org",
			'expiresAt' => self::EXPIRES_AT
		]), 'le bureau n\'est pas invité');

		$this->assertEquals([
			'zztest.ic.bureau1@example.org' => [RoleLib::getOne($eStructure, 'admin')['id'], 1, self::EXPIRES_AT],
			'zztest.ic.bureau2@example.org' => [RoleLib::getOne($eStructure, 'admin')['id'], 1, self::EXPIRES_AT],
		], $this->getInvites($eStructure), 'une invitation d\'administrateur par adresse, deux graphies n\'en faisant qu\'une, chacune acceptable une fois et jusqu\'à la date choisie');
		$this->assertEquals(2, Invite::model()->whereStructure($eStructure)->whereEmail('LIKE', 'zztest.ic.%')->count(), 'deux graphies d\'une adresse font deux invitations');

		$this->assertEquals([\ReloadAction::class, NULL], $this->post([
			'structure' => $eStructure['id'],
			'audience' => 'producer',
			'emails' => 'zztest.ic.producteur@example.org',
			'expiresAt' => self::EXPIRES_AT
		]), 'le producteur n\'est pas invité');

		$this->assertEquals([RoleLib::getOne($eStructure, 'producer')['id'], 1, NULL], $this->getInvites($eStructure)['zztest.ic.producteur@example.org'] ?? NULL, 'le producteur est invité au rôle de producteur, une fois, sans la date que seul le bureau choisit');

	}

	public function testRefusalsWriteNothing(): void {

		$eStructure = $this->getAmap();

		if($eStructure->empty()) {
			return;
		}

		$input = ['structure' => $eStructure['id'], 'audience' => 'admin'];

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->post(['audience' => 'member', 'emails' => 'zztest.ic.forge@example.org'] + $input), 'un public forgé passe');
		$this->assertEquals([\FailAction::class, ['Invite::emails.empty']], $this->post(['emails' => " \n , "] + $input), 'une liste vide passe');
		$this->assertEquals([\FailAction::class, ['Invite::email.check']], $this->post(['emails' => "zztest.ic.bonne@example.org\npas-une-adresse"] + $input), 'une adresse refusée laisse partir les autres');

		$emails = implode("\n", array_map(fn(int $index) => 'zztest.ic.'.$index.'@example.org', range(1, StructureSetting::INVITE_START_LIMIT + 1)));

		$this->assertEquals([\FailAction::class, ['Invite::emails.limit']], $this->post(['emails' => $emails] + $input), 'une liste trop longue passe');
		$this->assertEquals([], $this->getInvites($eStructure), 'un refus écrit une invitation');

		$this->post(['emails' => 'zztest.ic.deja@example.org'] + $input);

		$this->assertEquals([\FailAction::class, ['Invite::email.duplicate']], $this->post(['emails' => "zztest.ic.neuve@example.org\nzztest.ic.deja@example.org"] + $input), 'une adresse déjà invitée passe');
		$this->assertEquals(['zztest.ic.deja@example.org'], array_keys($this->getInvites($eStructure)), 'le renvoi refusé laisse partir la nouvelle adresse');

		$eUserReferent = $this->getUser(self::EMAIL_REFERENT);

		if($this->assertDecorPresent($eUserReferent->notEmpty() and $eStructure->getMemberBy($eUserReferent)->notEmpty(), 'le compte '.self::EMAIL_REFERENT.', membre de l\'AMAP A1') === FALSE) {
			return;
		}

		$this->assertEquals([\NotAllowedAction::class, NULL], $this->post(['emails' => 'zztest.ic.referent@example.org'] + $input, $eUserReferent), 'un membre qui n\'administre pas invite');

		// Une AMAP fermée, posée sur l'élément seul : la fermer en base passerait par le cache des structures.
		$eStructureClosed = (clone $eStructure)->merge(['status' => Structure::CLOSED]);

		$fw = new \FailWatch();

		InviteLib::prepareCollection($eStructureClosed, RoleLib::getOne($eStructure, 'producer'), 'zztest.ic.fermee@example.org');

		$this->assertEquals(['Invite::closed'], array_column($fw->format(), 0), 'une AMAP fermée invite encore');

	}

	/** Un groupe : la même préparation, et des invitations acceptables une fois. */
	public function testCommunityInvitesOnce(): void {

		$eStructure = $this->getStructure(FixtureLib::G4);

		if($this->assertDecorPresent($eStructure->isCommunity(), 'le groupe G4') === FALSE) {
			return;
		}

		$fqn = $eStructure->getAudienceRoles()[array_key_first($eStructure->getAudienceRoles())];
		$eRole = RoleLib::getByStructure($eStructure)->find(fn(Role $eRole) => $eRole['fqn'] === $fqn)->first();

		$fw = new \FailWatch();

		$cInvite = InviteLib::prepareCollection($eStructure, $eRole, 'zztest.ic.groupe@example.org');

		$this->assertTrue($fw->ok(), 'l\'invitation du groupe est refusée');
		$this->assertEquals([1], $cInvite->getColumn('limit'), 'l\'invitation d\'un groupe à une adresse s\'accepte plusieurs fois');

	}

}
?>