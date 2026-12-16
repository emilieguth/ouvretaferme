<?php
namespace amap;

/**
 * L'invitation de producteurs épuisée, sur la page des producteurs de l'AMAP.
 *
 * Ce qui s'y prouve :
 * 1. la page range l'invitation épuisée à part des invitations en cours ;
 * 2. elle n'offre plus de la supprimer ;
 * 3. ses deux actions qui écrivent, la notification et la suppression, sont refusées côté serveur,
 *    et restent ouvertes sur une invitation qui sert encore ;
 * 4. la bascule des notifications recharge le panneau de l'invitation quand elle y est faite, la page
 *    depuis la roue de la liste ;
 * 5. les invitations ont leur vue, `?invites=1`, qui range à part celles en cours et les terminées et
 *    ramène à la liste quand il n'en reste aucune ;
 * 6. une invitation de producteur envoyée depuis la page des producteurs mène à cette vue, et les deux
 *    autres origines restent où elles menaient, chacune avec son message de succès ;
 * 7. le compteur de l'option ne compte que les invitations qui attendent encore quelqu'un, comme le
 *    tableau de bord et la mise en route : un lien sans limite qui a servi n'est compté nulle part.
 *
 * Isolation : une transaction par méthode, annulée en tearDown() (`DistributionFixtureTest`).
 * Lancement : dev/test package=amap file=ProducerInviteFinished
 */
class ProducerInviteFinishedTest extends DistributionFixtureTest {

	public function testAFinishedInvitationGoesApartWithoutActions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eInviteOpen = $this->createInvite(3);
		$eInviteFinished = $this->createInvite(10);

		$action = $this->executePageAction('ferme/'.$this->amap.'/producteurs', ['id' => $this->amap], 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			$this->assertFail('la page des producteurs ne se rend pas : '.($action === NULL ? 'aucune action' : get_class($action)));
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals([$eInviteOpen['id']], array_values($data->cInvite->getIds()), 'l\'invitation qui sert encore n\'est pas seule en cours');
		$this->assertEquals([$eInviteFinished['id']], array_values($data->cInviteFinished->getIds()), 'l\'invitation épuisée n\'est pas rangée à part');

		$h = new ProducerUi()->getInvites($data->cInvite, $data->cInviteFinished);

		$this->assertFalse(str_contains($this->row($h, $eInviteFinished), 'data-ajax="/structure/invite:doDelete"'), 'l\'invitation épuisée offre encore de la supprimer');
		$this->assertTrue(str_contains($this->row($h, $eInviteOpen), 'data-ajax="/structure/invite:doDelete"'), 'l\'invitation qui sert encore n\'offre plus de la supprimer');

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdate'], $this->executePage('structure/invite:doUpdateNotifyEmail', ['id' => $eInviteFinished['id'], 'notifyEmail' => 1]), 'la notification d\'une invitation épuisée se change encore');
		$this->assertEquals([\NotExpectedAction::class, 'acceptDelete'], $this->executePage('structure/invite:doDelete', ['id' => $eInviteFinished['id']]), 'une invitation épuisée se supprime encore');
		$this->assertTrue(\structure\Invite::model()->whereId($eInviteFinished['id'])->exists(), 'la suppression refusée a supprimé l\'invitation');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('structure/invite:doDelete', ['id' => $eInviteOpen['id']]), 'l\'invitation qui sert encore ne se supprime plus');

	}

	public function testNotifyToggleReloadsWhereItWasMade(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eInvite = $this->createInvite(3);

		$this->assertEquals([\ReloadLayerAction::class, NULL], $this->executePage('structure/invite:doUpdateNotifyEmail', ['id' => $eInvite['id'], 'notifyEmail' => 1, 'origin' => 'panel']), 'la bascule faite dans le panneau ne le recharge pas');
		$this->assertTrue(\structure\Invite::model()->whereId($eInvite['id'])->whereNotifyEmail(TRUE)->exists(), 'la bascule faite dans le panneau n\'écrit pas la notification');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('structure/invite:doUpdateNotifyEmail', ['id' => $eInvite['id'], 'notifyEmail' => 0, 'origin' => 'list']), 'la bascule faite depuis la roue ne recharge pas la page');
		$this->assertTrue(\structure\Invite::model()->whereId($eInvite['id'])->whereNotifyEmail(FALSE)->exists(), 'la bascule faite depuis la roue n\'écrit pas la notification');

	}

	public function testTheInvitesHaveTheirOwnView(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		if($this->assertDecorPresent(\structure\InviteLib::getMembersByStructure($eStructureAmap)->empty(), 'une AMAP sans invitation') === FALSE) {
			return;
		}

		$this->assertEquals(\structure\StructureUi::urlAmapProducers($eStructureAmap), $this->redirection('ferme/'.$this->amap.'/producteurs', ['id' => $this->amap, 'invites' => '1'], 'GET'), 'sans invitation, la vue des invitations ne ramène plus à la liste');

		$this->createInvite(10);

		$data = $this->readList(['invites' => '1']);

		$this->assertTrue($data->invites, 'la vue des invitations ne s\'ouvre plus');
		$this->assertEquals([0, 1], [$data->cInvite->count(), $data->cInviteFinished->count()], 'une invitation terminée seule ne laisse pas la vue ouverte sans invitation en cours');

		$this->createInvite(3);

		$data = $this->readList(['invites' => '1']);

		$this->assertEquals([1, 1], [$data->cInvite->count(), $data->cInviteFinished->count()], 'les invitations en cours et terminées ne se comptent plus à part');

		$this->assertFalse($this->readList([])->invites, 'la liste des producteurs s\'ouvre sur les invitations');

		$counts = [Producer::ACTIVE => 1, Producer::ARCHIVED => 0];
		$link = 'href="'.ProducerUi::urlInvites($eStructureAmap).'"';

		$this->assertEquals('', new ProducerUi()->getFilters($eStructureAmap, $counts, Producer::ACTIVE), 'sans ancien producteur ni invitation, un filtre paraît');
		$this->assertTrue(str_contains(new ProducerUi()->getFilters($eStructureAmap, $counts, Producer::ACTIVE, new \Collection(), $data->cInviteFinished), $link), 'des invitations terminées seules ne mènent plus à leur vue');

	}

	/**
	 * Un lien sans limite qui a déjà servi reste à copier parmi les invitations en cours, mais n'attend
	 * plus personne : le compteur du filtre, le tableau de bord et la mise en route n'en comptent aucune.
	 * Le lien jamais utilisé qui suit compte une fois dans chacun, pour que le zéro dise quelque chose.
	 */
	public function testAUsedLinkWithoutLimitCountsNowhere(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		if($this->assertDecorPresent(\structure\InviteLib::getMembersByStructure($eStructureAmap)->empty(), 'une AMAP sans invitation') === FALSE) {
			return;
		}

		$waiting = function() use($eStructureAmap): array {

			$this->forgetSeed();
			$data = $this->readList([]);

			return [
				'filtre' => $data->invitesWaiting,
				'tableau de bord' => (DashboardLib::load('amap-invites', $eStructureAmap) ?? ['producers' => 0])['producers'],
				'mise en route' => count(StartLib::getCounts($eStructureAmap, ConfigurationLib::readByStructure($eStructureAmap))['invitesProducer']),
				'en cours' => $data->cInvite->count()
			];

		};

		$this->seedInviteLink($eStructureAmap, 'producer', NULL, 1);

		$this->assertEquals(['filtre' => 0, 'tableau de bord' => 0, 'mise en route' => 0, 'en cours' => 1], $waiting(), 'un lien sans limite qui a servi est compté comme une invitation qui attend');

		$this->seedInviteLink($eStructureAmap, 'producer');

		$this->assertEquals(['filtre' => 1, 'tableau de bord' => 1, 'mise en route' => 1, 'en cours' => 2], $waiting(), 'le lien jamais utilisé n\'est pas compté une fois par chacun');

	}

	public function testAnInviteSentLeadsToItsOrigin(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);
		$eRole = \structure\RoleLib::getOne($eStructureAmap, 'producer');

		$expected = [
			'producer' => \structure\StructureUi::urlAmapProducers($eStructureAmap).'?invites=1',
			'referent' => \structure\StructureUi::urlAmapReferents($eStructureAmap),
			'' => \structure\StructureUi::urlMembers($eStructureAmap)
		];

		foreach($expected as $origin => $url) {

			$redirection = $this->redirection('structure/invite:doCreateMember', [
				'structure' => (string)$eStructureAmap['id'],
				'memberRole' => (string)$eRole['id'],
				'memberSection' => '',
				'member' => '',
				'email' => 'zztest.pif.'.($origin === '' ? 'equipe' : $origin).'@example.org',
				'limit' => '',
				'expiresAt' => '',
				'origin' => $origin
			]);

			if(is_string($redirection) === FALSE) {
				$this->assertFail('l\'invitation depuis « '.$origin.' » ne part plus : '.json_encode($redirection));
				continue;
			}

			parse_str((string)parse_url($redirection, PHP_URL_QUERY), $query);

			$this->assertEquals($url, preg_replace('/[?&]success=[^&]*$/', '', $redirection), 'l\'invitation envoyée depuis « '.$origin.' » ne mène plus où elle menait');
			$this->assertEquals('structure\\Invite::created', $query['success'] ?? NULL, 'l\'invitation envoyée depuis « '.$origin.' » perd son message de succès');

		}

	}

	/** Ce que la page des producteurs du bureau prépare, sous les paramètres `$get`. */
	private function readList(array $get): \stdClass {

		$action = $this->executePageAction('ferme/'.$this->amap.'/producteurs', ['id' => $this->amap] + $get, 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			$this->assertFail('la page des producteurs ne se rend pas : '.($action === NULL ? 'aucune action' : get_class($action)));
			return (object)['invites' => NULL, 'invitesWaiting' => NULL, 'cInvite' => new \Collection(), 'cInviteFinished' => new \Collection()];
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/**
	 * Une invitation de producteurs par lien, utilisable dix fois, déjà utilisée `$used` fois. Écrite
	 * sans `build()` : `used` n'est pas une propriété de formulaire, seul `InviteLib::accept()` la fait
	 * avancer, et le formulaire d'invitation enverrait un courriel.
	 */
	private function createInvite(int $used): \structure\Invite {

		$eStructureAmap = $this->getStructure($this->amap);

		$eInvite = new \structure\Invite([
			'structure' => $eStructureAmap,
			'type' => \structure\Invite::MEMBER,
			'memberRole' => \structure\RoleLib::getOne($eStructureAmap, 'producer'),
			'email' => NULL,
			'limit' => 10,
			'notifyEmail' => FALSE
		]);

		\structure\InviteLib::create($eInvite);

		$eInvite['used'] = $used;
		\structure\InviteLib::update($eInvite, ['used']);

		return $eInvite;

	}

	/** La ligne du tableau qui porte cette invitation. */
	private function row(string $h, \structure\Invite $eInvite): string {

		$this->assertTrue((bool)preg_match('/<tr>(?:(?!<tr>).)*?id="invite-code-'.$eInvite['id'].'".*?<\/tr>/s', $h, $match), 'l\'invitation '.$eInvite['id'].' n\'a pas de ligne');

		return $match[0] ?? '';

	}

}
?>
