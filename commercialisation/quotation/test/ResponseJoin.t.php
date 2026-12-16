<?php
namespace quotation;

/**
 * Rejoindre un réseau avant de répondre à ses relevés (agribiovar, Q1 B).
 *
 * Sur le lien d'une collecte ouverte, un compte connecté qui administre une ferme non rattachée voit
 * une carte d'adhésion à la place de la grille. « Rejoindre et répondre » poste sur
 * `releves-de-prix:doJoin`, qui crée le lien d'invitation du réseau s'il manque, puis renvoie vers
 * l'écran d'adhésion, d'où la ferme repart vers sa page de relevés.
 *
 * Ce que le test tient : la carte n'est montrée qu'à qui peut rejoindre, l'action qui crée le lien
 * sans droit de gestion refuse tout ce que la carte n'aurait pas proposé, deux clics ne créent
 * qu'un lien, sa clé ne paraît jamais dans la page, et une ferme qui rejoint compte parmi les
 * membres que la collecte attend. Hors d'une collecte ouverte, il n'y a rien à quoi répondre, donc
 * ni carte ni action (lot saisie-collecte du 13/10/2026).
 *
 * Le décor est celui de `structure\FixtureLib` : le réseau G3, dont F1 et F2 sont membres, et la
 * ferme F4, que son administrateur n'a rattachée à aucun groupe. Les relevés de G3, leur collecte
 * et le jeu des routes viennent de `ResponseRouteTest`.
 *
 * Lancement : dev/test package=quotation file=ResponseJoin
 */
class ResponseJoinTest extends ResponseRouteTest {

	const ADMIN = 'decor.f4.admin@example.org';

	/** Membre de F4 sans l'administrer : aucune ferme à rattacher. */
	const PLANNER = 'decor.f4.membre@example.org';

	/** Administrateur de F1, déjà membre de G3. */
	const MEMBER = 'decor.f1.admin@example.org';

	private function getFarm(): \structure\Structure {
		return new \structure\Structure(['id' => \structure\FixtureLib::F4]);
	}

	private function countLinks(): int {

		return \structure\Invite::model()
			->whereStructure($this->getNetwork())
			->whereType(\structure\Invite::MEMBER)
			->whereStatus(\structure\Invite::PENDING)
			->whereEmail(NULL)
			->whereLimit(NULL)
			->whereMemberSection(NULL)
			->count();

	}

	public function tearDown(): void {

		parent::tearDown();

		\structure\ProductionLib::deleteCache($this->getFarm());

		$this->forgetMemoization();

	}

	public function testCardIsShownToWhoCanJoin(): void {

		[$action, $data] = $this->callRoute('GET', $this->getPath(), $this->getUser(self::ADMIN));

		if($this->assertEquals(\ViewAction::class, $action, 'la page s\'affiche') === FALSE) {
			return;
		}

		$this->assertTrue($data->showJoin, 'l\'administrateur d\'une ferme non rattachée voit la carte');
		$this->assertEquals([\structure\FixtureLib::F4], $data->cStructureJoin->getIds(), 'avec sa ferme');
		$this->assertEquals(0, $this->countLinks(), 'l\'affichage ne crée aucun lien');

		[, $data] = $this->callRoute('GET', $this->getPath(), $this->getUser(self::ADMIN), ['rejoindre' => 'non']);

		$this->assertFalse($data->showJoin, '« Répondre sans rejoindre » rend la grille');

		[, $data] = $this->callRoute('GET', $this->getPath(), new \user\User());

		$this->assertFalse($data->showJoin, 'pas de carte sans compte');

		[, $data] = $this->callRoute('GET', $this->getPath(), $this->getUser(self::MEMBER));

		$this->assertFalse($data->showJoin, 'ni pour un membre du réseau');

		[, $data] = $this->callRoute('GET', $this->getPath(), $this->getUser(self::PLANNER));

		$this->assertFalse($data->showJoin, 'ni pour qui n\'administre aucune ferme à rattacher');

	}

	/**
	 * Des prix en attente viennent de la grille : la carte ne s'y substitue pas, elle laisserait la
	 * saisie sans réponse à qui la rattacher.
	 */
	public function testCardWaitsForPendingPrices(): void {

		$eStructureCommunity = $this->getNetwork();
		$key = ResponseLib::class;

		$pending = new \ReflectionMethod($key, 'getSessionKey')->invoke(NULL, $eStructureCommunity);

		\session\SessionLib::set($pending, ['1_private' => '2.50']);

		try {
			[, $data] = $this->callRoute('GET', $this->getPath(), $this->getUser(self::ADMIN));
		} finally {
			ResponseLib::clearPending($eStructureCommunity);
		}

		$this->assertEquals(1, $data->pending, 'un prix attend');
		$this->assertFalse($data->showJoin, 'la carte ne s\'affiche pas');

	}

	public function testCardNeverCarriesTheKey(): void {

		$eInvite = \structure\InviteLib::createLinkByStructure($this->getNetwork());

		[, $data] = $this->callRoute('GET', $this->getPath(), $this->getUser(self::ADMIN));

		$this->assertTrue($data->showJoin, 'le lien existant ne change rien à la carte');

		$html = new ResponseUi($data->eStructureCommunity, $data->token, $data->eResponse, $data->eCommunity, $data->eResponseForm, $data->isLogged, eCollect: $data->eCollect)->getJoin($data->cStructureJoin);

		$this->assertTrue(str_contains($html, 'releves-de-prix:doJoin'), 'le geste poste sur l\'action');
		$this->assertTrue(str_contains($html, 'post-collect="'.$this->eCollect['hash'].'"'), 'avec la collecte de la page');
		$this->assertFalse(str_contains($html, $eInvite['key']), 'la clé du lien n\'est pas dans la page');
		$this->assertTrue($data->cStructureJoin->offsetExists(\structure\FixtureLib::F4), 'la carte nomme la ferme');

	}

	public function testJoinCreatesOneLink(): void {

		[$action, $url] = $this->callRoute('POST', $this->getPath(':doJoin'), $this->getUser(self::ADMIN), [], $this->getCollectPost());

		if($this->assertEquals(\RedirectAction::class, $action, 'l\'action redirige') === FALSE) {
			return;
		}

		$eInvite = \structure\InviteLib::getLinkByStructure($this->getNetwork());

		$this->assertEquals($eInvite->getLink().'&origin=quotation', $url, 'vers l\'écran d\'adhésion du lien créé');
		$this->assertEquals(1, $this->countLinks(), 'un lien créé');

		[, $urlAgain] = $this->callRoute('POST', $this->getPath(':doJoin'), $this->getUser(self::ADMIN), [], $this->getCollectPost());

		$this->assertEquals(1, $this->countLinks(), 'un second clic n\'en crée pas d\'autre');
		$this->assertEquals($url, $urlAgain, 'et mène au même');

		$eRole = \structure\Role::model()
			->select(['fqn'])
			->whereId(\structure\Invite::model()->select(['memberRole'])->whereId($eInvite)->get()['memberRole'])
			->get();

		$this->assertEquals('member', $eRole['fqn'], 'le lien fait entrer un membre ordinaire');

	}

	public function testForgedJoinCreatesNothing(): void {

		foreach([
			'un membre du réseau' => $this->getUser(self::MEMBER),
			'un visiteur sans compte' => new \user\User(),
			'qui n\'administre aucune ferme' => $this->getUser(self::PLANNER),
		] as $who => $eUser) {

			[$action] = $this->callRoute('POST', $this->getPath(':doJoin'), $eUser, [], $this->getCollectPost());

			$this->assertEquals(\NotExpectedAction::class, $action, $who.' est refusé');

		}

		[$action] = $this->callRoute('POST', $this->getPath(':doJoin'), $this->getUser(self::ADMIN));

		$this->assertEquals(\NotExpectedAction::class, $action, 'un envoi qui ne nomme aucune collecte est refusé, même quand une collecte est ouverte');

		[$action] = $this->callRoute('POST', $this->getPath(':doJoin'), $this->getUser(self::ADMIN), ['invitation' => 'zz-inconnue'], $this->getCollectPost());

		$this->assertEquals(\ViewAction::class, $action, 'une invitation inconnue rend la 404');

		CollectLib::close($this->eCollect);

		[$action] = $this->callRoute('POST', $this->getPath(':doJoin'), $this->getUser(self::ADMIN), [], $this->getCollectPost());

		$this->assertEquals(\NotExpectedAction::class, $action, 'une collecte terminée ne fait rejoindre personne');

		[$action] = $this->callRoute('POST', $this->getPath(':doJoin'), $this->getUser(self::ADMIN));

		$this->assertEquals(\NotExpectedAction::class, $action, 'ni l\'adresse du réseau, qui n\'a plus de collecte ouverte où conduire');

		$this->assertEquals(0, $this->countLinks(), 'aucun lien créé');

	}

	/**
	 * Un groupe sans public ordinaire n'a pas de lien : un organisme de formation n'invite que ses
	 * formateurs par le parcours.
	 */
	public function testLinkNeedsTheMemberAudience(): void {

		$eStructureEducation = \structure\StructureLib::getById(\structure\FixtureLib::G2);

		try {
			\structure\InviteLib::createLinkByStructure($eStructureEducation);
			$this->assertTrue(FALSE, 'un groupe de formation refuse le lien');
		} catch(\NotExpectedAction) {
			$this->assertTrue(TRUE, 'un groupe de formation refuse le lien');
		}

		$this->assertTrue(\structure\InviteLib::getLinkByStructure($eStructureEducation)->empty(), 'et n\'en a pas');

	}

	/**
	 * L'adhésion venue des relevés mène à la page de relevés de la ferme quand elle y a accès, et à
	 * l'accueil habituel sinon. La ferme rejointe compte ensuite parmi les membres dont les prix
	 * nourrissent la collecte, et sa confirmation la dit répondue.
	 */
	public function testJoinLeadsToTheFarmQuotation(): void {

		$eUser = $this->getUser(self::ADMIN);

		$this->callRoute('POST', $this->getPath(':doJoin'), $eUser, [], $this->getCollectPost());

		$eInvite = \structure\InviteLib::getLinkByStructure($this->getNetwork());

		$fw = new \FailWatch();

		$eProduction = new \structure\Production(['structure' => $this->getFarm()]);
		$eProduction->build(\structure\ProductionLib::getPropertiesCreate(), ['fqn' => 'maraichage', 'organic' => \structure\Production::NO], new \PropertyList('create'));

		if($this->assertTrue($fw->ok(), 'l\'atelier de maraîchage se construit') === FALSE) {
			return;
		}

		\structure\ProductionLib::create($eProduction);

		$this->forgetMemoization();

		[$action, $url] = $this->callRoute('POST', 'structure/invite:doJoin', $eUser, [], [
			'key' => $eInvite['key'],
			'do' => 1,
			'origin' => 'quotation',
			'structureProducer' => \structure\FixtureLib::F4,
			'tos' => 1,
			'charter' => 1,
		]);

		$this->assertEquals([\RedirectAction::class, QuotationUi::url(\structure\StructureLib::getById(\structure\FixtureLib::F4))], [$action, $url], 'la ferme repart vers sa page de relevés');

		$this->assertTrue(CommunityLib::getMembers($this->getNetwork())->offsetExists(\structure\FixtureLib::F4), 'elle compte parmi les membres dont la collecte lit les prix');

		$cCollect = new \Collection([$this->eCollect['id'] => CollectLib::getByIdForCommunity($this->getNetwork(), $this->eCollect['id'])]);

		\user\ConnectionLib::setOnline($eUser);
		SubmissionLib::confirm($this->getFarm(), new \Collection());
		\user\ConnectionLib::setOnline(new \user\User());

		CollectLib::fillAnswersUser($cCollect, CollectLib::getStructuresUser($this->getNetwork(), $eUser));

		$this->assertEquals([\structure\FixtureLib::F4], $cCollect->first()['cStructureConcerned']->getIds(), 'la collecte l\'attend');
		$this->assertEquals(1, $cCollect->first()['userAnswers']['answered'], 'et sa confirmation la dit répondue');

	}

	public function testJoinWithoutQuotationAccessKeepsTheWelcome(): void {

		$eUser = $this->getUser(self::ADMIN);

		$this->callRoute('POST', $this->getPath(':doJoin'), $eUser, [], $this->getCollectPost());

		$eInvite = \structure\InviteLib::getLinkByStructure($this->getNetwork());

		[$action, $url] = $this->callRoute('POST', 'structure/invite:doJoin', $eUser, [], [
			'key' => $eInvite['key'],
			'do' => 1,
			'origin' => 'quotation',
			'structureProducer' => \structure\FixtureLib::F4,
			'tos' => 1,
			'charter' => 1,
		]);

		$this->assertEquals([\RedirectAction::class, '/structure/invite:welcome?key='.$eInvite['key']], [$action, $url], 'sans production cotée, l\'accueil habituel');

	}

}
?>
