<?php
namespace user;

/**
 * La suppression d'un compte se demande sur le code envoyé par e-mail, et retire le compte du planning de chaque
 * structure où il l'est encore (décidé le 03/12) : la période en cours finit la veille, les périodes à venir
 * s'effacent, le passé reste. L'annulation ne demande pas de code et ne remet rien au planning. Un compte remis au
 * planning pendant le délai en sort à la clôture.
 *
 * Tout se joue dans la transaction de `TransactionTest`, les comptes semés en `example.org`, où aucun envoi n'est
 * délivré : le test lit le code en clair sur l'élément que `sendCloseCode()` rend.
 *
 * Lancement : dev/test package=user file=DropClose
 */
class DropCloseTest extends \dev\TransactionTest {

	protected \structure\Structure $eStructure;

	protected \structure\Structure $eStructureOther;

	protected function getTransactionModel(): \ModuleModel {
		return User::model();
	}

	public function init(): void {

		$this->eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$this->eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		// L'équipe vit dans la base de chaque structure, migrée ici une fois, hors de toute transaction : la
		// recopie qui y pose ses tables est du DDL.
		\structure\FixtureLib::connect($this->eStructureOther, migrate: TRUE);
		\structure\FixtureLib::connect($this->eStructure, migrate: TRUE);

	}

	public function setUp(): void {

		parent::setUp();

		\session\SessionLib::clean();

	}

	public function tearDown(): void {

		\session\SessionLib::clean();

		parent::tearDown();

	}

	/**
	 * Un compte membre de la structure et de son équipe, avec une période par paire `[from, to]` de `$presences`.
	 */
	protected function createUser(string $name, array $presences): User {

		$eUser = new User([
			'firstName' => 'zzTest',
			'lastName' => $name,
			'email' => 'zztest.dropclose.'.uniqid().'@example.org',
			'visibility' => User::PUBLIC,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		// Hors build() : le domaine réservé et uniqid() assurent ce que build() vérifierait de l'adresse.
		UserLib::create($eUser);

		// Hors build(), comme le pose InviteLib::accept().
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->eStructure,
			'role' => \structure\RoleLib::getByStructure($this->eStructure, withAdmin: FALSE)->first(),
			'status' => \structure\Member::IN
		]));

		// Hors build() : la ligne d'équipe que toute période suppose (`Presence::user.teammate`), sans période ici.
		\hr\TeammateLib::create(new \hr\Teammate([
			'structure' => $this->eStructure,
			'user' => $eUser,
			'ePresence' => new \hr\Presence()
		]));

		// Hors build() : le décor veut ces dates exactes, passées comprises, que `to.present` refuserait.
		foreach($presences as [$from, $to]) {

			\hr\PresenceLib::create(new \hr\Presence([
				'structure' => $this->eStructure,
				'user' => $eUser,
				'from' => $from,
				'to' => $to
			]));

		}

		return $this->getUser($eUser);

	}

	/**
	 * Le compte entre aussi dans l'autre structure, avec une période ouverte, et sans ligne d'équipe si `$teammate`
	 * est faux : la base porte alors une période que rien ne peut sortir, ce qui fait refuser la sortie.
	 */
	protected function joinOther(User $eUser, bool $teammate): void {

		// Hors build(), comme le pose InviteLib::accept().
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->eStructureOther,
			'role' => \structure\RoleLib::getByStructure($this->eStructureOther, withAdmin: FALSE)->first(),
			'status' => \structure\Member::IN
		]));

		\structure\StructureLib::runInStructure($this->eStructureOther, TRUE, function() use($eUser, $teammate) {

			if($teammate) {

				// Hors build() : la ligne d'équipe que toute période suppose.
				\hr\TeammateLib::create(new \hr\Teammate([
					'structure' => $this->eStructureOther,
					'user' => $eUser,
					'ePresence' => new \hr\Presence()
				]));

			}

			// Hors build() : une période passée commencée, que `from` refuserait.
			\hr\PresenceLib::create(new \hr\Presence([
				'structure' => $this->eStructureOther,
				'user' => $eUser,
				'from' => '2020-01-01',
				'to' => NULL
			]));

		});

	}

	protected function getPresencesOther(User $eUser): \Collection {

		return \structure\StructureLib::runInStructure($this->eStructureOther, TRUE, fn() => \hr\Presence::model()
			->select(['from', 'to'])
			->whereStructure($this->eStructureOther)
			->whereUser($eUser)
			->getCollection());

	}

	protected function getUser(User $eUser): User {

		return User::model()
			->select(['id', 'email', 'visibility', 'status', 'deletedAt'])
			->whereId($eUser)
			->get();

	}

	protected function getPresences(User $eUser): \Collection {

		return \hr\Presence::model()
			->select(['from', 'to'])
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->sort('from')
			->getCollection();

	}

	protected function isTeammate(User $eUser): bool {
		return \hr\TeammateLib::isTeammate($this->eStructure, $eUser);
	}

	protected function day(int $shift): string {
		return date('Y-m-d', \Clock::shift($shift.' DAY'));
	}

	/**
	 * Le code juste demande la suppression, et sort le compte du planning : la période en cours finit la veille, la
	 * période à venir s'efface, le compte reste dans l'équipe.
	 */
	public function testCodeRequestsAndLeavesPlanning(): void {

		$eUser = $this->createUser('Au planning', [['2020-01-01', $this->day(10)], [$this->day(20), NULL]]);

		$eMailCode = DropLib::sendCloseCode($eUser);

		$this->assertTrue($eMailCode->notEmpty(), 'le code part');
		$this->assertTrue(DropLib::getCloseCode($eUser)->is($eMailCode), 'la session l\'attend');

		$fw = new \FailWatch();

		$this->assertTrue(DropLib::requestClose($eUser, $eMailCode['clearCode']), 'le code juste demande la suppression');
		$this->assertTrue($fw->ok());
		$this->assertTrue($this->getUser($eUser)['deletedAt'] !== NULL, 'la suppression est demandée');

		$cPresence = $this->getPresences($eUser);

		$this->assertEquals(1, $cPresence->count(), 'la période à venir s\'efface');
		$this->assertEquals(['2020-01-01', $this->day(-1)], [$cPresence->first()['from'], $cPresence->first()['to']], 'la période en cours finit la veille');
		$this->assertTrue($this->isTeammate($eUser), 'avec un passé, le compte reste dans l\'équipe');
		$this->assertTrue(\hr\PresenceLib::getStructuresOpenByUser($eUser)->empty(), 'plus aucun planning ne le porte');

	}

	public function testWrongCodeWritesNothing(): void {

		$eUser = $this->createUser('Code faux', [['2020-01-01', NULL]]);

		$eMailCode = DropLib::sendCloseCode($eUser);

		$wrong = str_pad((string)(((int)$eMailCode['clearCode'] + 1) % 1000000), 6, '0', STR_PAD_LEFT);

		$fw = new \FailWatch();

		$this->assertFalse(DropLib::requestClose($eUser, $wrong), 'le code faux refuse');
		$this->assertTrue($fw->has('MailCode::code.invalid'));
		$this->assertEquals(NULL, $this->getUser($eUser)['deletedAt'], 'aucune suppression n\'est posée');
		$this->assertEquals(NULL, $this->getPresences($eUser)->first()['to'], 'le planning garde le compte');

	}

	public function testNoCodeRefused(): void {

		$eUser = $this->createUser('Sans code', []);

		$fw = new \FailWatch();

		$this->assertFalse(DropLib::requestClose($eUser, '000000'), 'sans code reçu, la demande refuse');
		$this->assertTrue($fw->has('MailCode::expired'));
		$this->assertEquals(NULL, $this->getUser($eUser)['deletedAt']);

	}

	/**
	 * Un code ouvert dans un autre onglet sur un compte dont la suppression est déjà demandée : elle ne se repousse
	 * pas, et ne s'annule pas.
	 */
	public function testSecondRequestRefused(): void {

		$eUser = $this->createUser('Déjà demandé', []);

		// Hors Lib : une demande en cours, qu'un code consommé aurait posée.
		User::model()->update($eUser, ['deletedAt' => '2030-01-01 00:00:00']);

		$eMailCode = DropLib::sendCloseCode($eUser);

		$fw = new \FailWatch();

		$this->assertFalse(DropLib::requestClose($this->getUser($eUser), $eMailCode['clearCode']), 'la seconde demande refuse');
		$this->assertTrue($fw->has('User::closeRequested'));
		$this->assertEquals('2030-01-01 00:00:00', $this->getUser($eUser)['deletedAt'], 'la demande en cours reste telle quelle');

	}

	public function testCancelWithoutRequestWritesNothing(): void {

		$eUser = $this->createUser('Rien à annuler', []);

		$fw = new \FailWatch();

		$this->assertFalse(DropLib::cancelClose($eUser), 'l\'annulation sans demande refuse');
		$this->assertTrue($fw->has('User::closeNotRequested'));
		$this->assertEquals(NULL, $this->getUser($eUser)['deletedAt'], 'et ne demande rien');

	}

	public function testCancelKeepsPlanningLeft(): void {

		$eUser = $this->createUser('Annule', [['2020-01-01', NULL]]);

		$eMailCode = DropLib::sendCloseCode($eUser);
		DropLib::requestClose($eUser, $eMailCode['clearCode']);

		$fw = new \FailWatch();

		$this->assertTrue(DropLib::cancelClose($this->getUser($eUser)), 'l\'annulation passe sans code');
		$this->assertTrue($fw->ok());
		$this->assertEquals(NULL, $this->getUser($eUser)['deletedAt'], 'la suppression est annulée');
		$this->assertEquals($this->day(-1), $this->getPresences($eUser)->first()['to'], 'le planning ne reprend pas le compte');

	}

	public function testTwoStructuresLeft(): void {

		$eUser = $this->createUser('Deux structures', [['2020-01-01', NULL]]);
		$this->joinOther($eUser, teammate: TRUE);

		$this->assertEquals(2, \hr\PresenceLib::getStructuresOpenByUser($eUser)->count(), 'témoin : le compte est au planning des deux structures');

		$eMailCode = DropLib::sendCloseCode($eUser);

		$this->assertTrue(DropLib::requestClose($eUser, $eMailCode['clearCode']));
		$this->assertEquals($this->day(-1), $this->getPresences($eUser)->first()['to'], 'la première structure le sort');
		$this->assertEquals($this->day(-1), $this->getPresencesOther($eUser)->first()['to'], 'la seconde aussi');

	}

	/**
	 * Une structure qui ne peut pas sortir le compte : la demande ne s'écrit pas, la structure est nommée, et l'autre
	 * structure garde la sortie déjà jouée.
	 */
	public function testRefusedStructureWritesNoRequest(): void {

		$eUser = $this->createUser('Refusé', [['2020-01-01', NULL]]);
		$this->joinOther($eUser, teammate: FALSE);

		$eMailCode = DropLib::sendCloseCode($eUser);

		$fw = new \FailWatch();

		$this->assertFalse(DropLib::requestClose($eUser, $eMailCode['clearCode']), 'la demande refuse');
		$this->assertTrue($fw->has('User::closePlanning'));
		$this->assertEquals(NULL, $this->getUser($eUser)['deletedAt'], 'aucune suppression n\'est posée');
		$this->assertEquals(NULL, $this->getPresencesOther($eUser)->first()['to'], 'la structure qui refuse garde le compte au planning');
		$this->assertEquals($this->day(-1), $this->getPresences($eUser)->first()['to'], 'l\'autre a joué sa sortie');

	}

	/**
	 * Une sortie que la fiche refuse : la période en cours ne peut finir la veille sans chevaucher une période plus
	 * ancienne, posée hors build(). Rien ne s'écrit, ni la fin, ni la demande.
	 */
	public function testLeaveRefusedWritesNothing(): void {

		$eUser = $this->createUser('Chevauchement', [['2019-01-01', $this->day(-30)], ['2020-01-01', NULL]]);

		$eMailCode = DropLib::sendCloseCode($eUser);

		$fw = new \FailWatch();

		$this->assertFalse(DropLib::requestClose($eUser, $eMailCode['clearCode']), 'la demande refuse');
		$this->assertTrue($fw->has('User::closePlanning'));
		$this->assertTrue($fw->has('Presence::to.present'), 'le refus de la fiche s\'affiche aussi, faute de méthode de FailWatch pour l\'écarter');
		$this->assertEquals(NULL, $this->getUser($eUser)['deletedAt'], 'aucune suppression n\'est posée');
		$this->assertEquals(NULL, $this->getPresences($eUser)->last()['to'], 'la période en cours reste ouverte');

	}

	/** Sans période commencée, le compte sort aussi de l'équipe, comme par « Annuler l'arrivée ». */
	public function testComingLeavesTeam(): void {

		$eUser = $this->createUser('Pas arrivé', [[$this->day(5), NULL]]);

		$eMailCode = DropLib::sendCloseCode($eUser);

		$this->assertTrue(DropLib::requestClose($eUser, $eMailCode['clearCode']));
		$this->assertTrue($this->getPresences($eUser)->empty(), 'la période à venir s\'efface');
		$this->assertFalse($this->isTeammate($eUser), 'sans passé, le compte sort de l\'équipe');

	}

	/** Remis au planning pendant le délai : la clôture l'en sort, puis ferme le compte. */
	public function testExpiredLeavesThenCloses(): void {

		$eUser = $this->createUser('Repris', [['2020-01-01', NULL]]);

		// Hors Lib : une demande dont l'échéance est passée, que seul le délai de `requestClose()` pose autrement.
		User::model()->update($eUser, ['deletedAt' => '2020-01-01 00:00:00']);

		DropLib::closeExpired();

		$this->assertEquals($this->day(-1), $this->getPresences($eUser)->first()['to'], 'la période en cours finit la veille');
		$this->assertEquals(User::CLOSED, $this->getUser($eUser)['status'], 'puis le compte est clôturé');

	}

	public function testClosedWithoutPresence(): void {

		$eUser = $this->createUser('Parti', [['2020-01-01', '2020-12-31']]);

		// Hors Lib : une demande dont l'échéance est passée, que seul le délai de `requestClose()` pose autrement.
		User::model()->update($eUser, ['deletedAt' => '2020-01-01 00:00:00']);

		DropLib::closeExpired();

		$this->assertEquals(User::CLOSED, $this->getUser($eUser)['status'], 'le compte sans période ouverte est clôturé');

	}

}
?>
