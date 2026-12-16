<?php
namespace town;

/**
 * L'équipe attablée aux salaires du bourg, telle que la charge la porte avec un plan (`TownLib::getPlanTeam()`) : autant
 * de places que le planning compte de présents au plus fort de la saison, neuf au plus, avec les avatars pour qui voit
 * les autres au planning et autant de corps anonymes pour tout autre lecteur.
 *
 * Le décor est la structure F1 et ses quatre comptes. La parcelle, les périodes au planning et les avatars sont ceux que
 * chaque méthode pose dans sa transaction : la dev peut en porter d'autres, que `setUp()` retire d'abord. L'exercice est
 * l'exercice 2026, civil, et sa saison 2026.
 *
 * La règle des avatars se juge deux fois : par compte du décor sur la charge, avec la règle de la page recopiée par
 * `withAvatars()`, et jouée par la page (`testPageGivesAvatarsToThePlanningOnly()`), qui seule voit
 * une page qui s'en écarterait.
 *
 * Lancement : dev/test package=town file=Team
 */
class TeamTest extends \account\AccountingTest {

	const ADMIN = 'decor.f1.admin@example.org';
	const PLANNING = 'decor.f1.planning@example.org';
	const ACCOUNTANT = 'decor.f1.comptable@example.org';
	const OBSERVER = 'decor.f1.observateur@example.org';

	// Un compte du décor qui n'est pas membre de F1
	const OUTSIDER = 'decor.f2.admin@example.org';

	protected \user\User $eUserAdmin;
	protected \user\User $eUserPlanning;
	protected \user\User $eUserAccountant;
	protected \user\User $eUserObserver;
	protected \user\User $eUserOutsider;

	protected \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->setClock('2026-12-31 18:00:00');

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		$this->eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		[$this->eUserAdmin, $this->eUserPlanning, $this->eUserAccountant, $this->eUserObserver, $this->eUserOutsider] = [
			$this->getUser(self::ADMIN),
			$this->getUser(self::PLANNING),
			$this->getUser(self::ACCOUNTANT),
			$this->getUser(self::OBSERVER),
			$this->getUser(self::OUTSIDER)
		];

		// Aucun avatar dans l'équipe du décor : chaque méthode pose ceux dont elle a besoin. Une écriture directe et non
		// `UserAvatarLib::delete()`, qui rendrait leur photo de profil aux comptes et retirerait du disque un modèle
		// téléversé : la transaction annulée ne rendrait pas le disque
		\user\UserAvatar::model()
			->whereUser('IN', \structure\MemberLib::getByStructure($this->eStructure, index: NULL)->getColumnCollection('user', 'user'))
			->delete();

		foreach(\hr\Absence::model()->select('id')->whereStructure($this->eStructure)->getCollection() as $eAbsence) {
			\hr\AbsenceLib::delete($eAbsence);
		}

		foreach(\hr\Presence::model()->select('id')->whereStructure($this->eStructure)->getCollection() as $ePresence) {
			\hr\PresenceLib::deleteKeepingTeam($ePresence);
		}

		\structure\FeatureLib::updateFeature($this->eStructure, 'hasHr', TRUE);

	}

	public function tearDown(): void {

		parent::tearDown();

		\user\ConnectionLib::setOnline($this->eUserInitial);
		\structure\MemberLib::clearCache();

		// La transaction annulée rend `hasHr` et les saisons à la base, pas aux configurations que le processus garde pour F1
		\structure\FeatureLib::forget($this->eStructure);
		\map\ConfigurationLib::forget($this->eStructure);

	}

	/**
	 * La saison de l'équipe est celle qui porte le plus de mois de l'exercice, la plus récente à égalité.
	 */
	public function testTeamSeason(): void {

		$this->assertEquals(2026, TownLib::getTeamSeason(['2026-01', '2026-06', '2026-12']), 'un exercice civil, sa saison');
		$this->assertEquals(2026, TownLib::getTeamSeason(['2025-10', '2025-11', '2025-12', '2026-01', '2026-02', '2026-03', '2026-04']), 'quatre mois de 2026 contre trois de 2025');
		$this->assertEquals(2025, TownLib::getTeamSeason(['2025-03', '2025-04', '2025-05', '2025-06', '2026-01', '2026-02']), 'quatre mois de 2025 contre deux de 2026, la plus ancienne si elle en porte plus');
		$this->assertEquals(2026, TownLib::getTeamSeason(['2025-07', '2025-08', '2026-01', '2026-02']), 'à égalité, la plus récente');
		$this->assertEquals(2027, TownLib::getTeamSeason(['2025-07', '2025-12', '2026-01', '2026-12', '2027-01', '2027-06']), 'trois saisons à égalité, la plus récente');

	}

	/**
	 * Sans plan, aucune équipe : la clé manque à un lecteur sans le droit de la production comme à une structure sans
	 * parcelle tracée, même si le planning compte des présents.
	 */
	public function testNoTeamWithoutPlan(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->createPresence($this->eUserAdmin);

		$this->assertFalse(array_key_exists('team', $this->getPayload(TRUE)), 'sans parcelle tracée, aucune équipe');

		$this->createZone();

		$this->assertFalse(array_key_exists('team', TownLib::getPayload($this->eStructure, $this->financialYearByYear('2026'), withAvatars: TRUE)), 'sans le droit de la production, aucune équipe');
		$this->assertEquals(1, count($this->getPayload(TRUE)['team'] ?? []), 'avec le plan, l\'équipe');

	}

	/**
	 * Autant de places que de présents au plus fort de la saison, et non autant que de présents dans la saison : Claire,
	 * au planning de janvier à mars, et David, de juin à août, ne sont jamais là le même jour. Le plus fort se compte
	 * comme au plan 3D (`\map\SceneLib::getByStructure()`), sur les périodes et les absences, pas sur les jours du contrat.
	 */
	public function testPlacesFollowThePeak(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->createZone();

		$this->createPresence($this->eUserAdmin);
		$this->createPresence($this->eUserPlanning);
		$this->createPresence($this->eUserAccountant, '2026-01-01', '2026-03-31');
		$this->createPresence($this->eUserObserver, '2026-06-01', '2026-08-31');

		$this->assertEquals(3, count($this->getPayload(TRUE)['team']), 'trois présents au plus fort, quatre dans la saison');
		$this->assertEquals([NULL, NULL, NULL], $this->getPayload(FALSE)['team'], 'sans avatars, autant de corps anonymes');

	}

	/**
	 * La table a neuf places au plus, celles de l'équipe du plan 3D (`SceneCrew.MAX`), que le bourg lit sous node
	 * (`People.t.php`, `testTeamMaxIsTheCrewOne()`).
	 */
	public function testPlacesStopAtNine(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->createZone();

		foreach([$this->eUserAdmin, $this->eUserPlanning, $this->eUserAccountant, $this->eUserObserver] as $eUser) {
			$this->createPresence($eUser);
		}

		foreach(['Albane', 'Basile', 'Côme', 'Daphné', 'Elias', 'Flore', 'Gilles'] as $firstName) {
			$this->createMember($firstName);
		}

		$this->assertEquals(9, TownSetting::TEAM_MAX, 'neuf places');
		$this->assertEquals(TownSetting::TEAM_MAX, count($this->getPayload(TRUE)['team']), 'onze présents chaque jour ouvré, neuf à table');
		$this->assertEquals(TownSetting::TEAM_MAX, count($this->getPayload(FALSE)['team']), 'et neuf corps anonymes sans avatars');

	}

	/**
	 * Les avatars ne partent qu'à un membre qui voit les autres au planning : Alice, qui gère F1, et Bruno, au planning
	 * limité. Claire, comptable, David, observateur, et Émile, qui n'est pas membre, reçoivent la même table en corps
	 * anonymes.
	 */
	public function testAvatarsFollowThePlanningRight(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->createZone();

		foreach([$this->eUserAdmin, $this->eUserPlanning, $this->eUserAccountant] as $eUser) {
			$this->createPresence($eUser);
		}

		$this->createAvatar($this->eUserAccountant);
		$this->createAvatar($this->eUserPlanning);

		$expected = [
			self::ADMIN => TRUE,
			self::PLANNING => TRUE,
			self::ACCOUNTANT => FALSE,
			self::OBSERVER => FALSE,
			self::OUTSIDER => FALSE
		];

		foreach($expected as $email => $withAvatars) {

			$this->connect($this->getUser($email));

			$this->assertEquals($withAvatars, $this->withAvatars(), $email.($withAvatars ? ' voit' : ' ne voit pas').' les autres au planning');

			$team = $this->getPayload($this->withAvatars())['team'];

			$this->assertEquals(3, count($team), $email.' reçoit la table de trois');

			if($withAvatars) {
				$this->assertTrue($team[0] !== NULL and $team[1] !== NULL, $email.' reçoit les deux avatars, aux premières places');
				$this->assertEquals(NULL, $team[2], 'Alice, sans avatar, prend un corps anonyme');
			} else {
				$this->assertEquals([NULL, NULL, NULL], $team, $email.' ne reçoit aucun avatar');
			}

		}

	}

	/**
	 * La règle des avatars jouée par la page du bourg, et non recopiée : un membre qui analyse la
	 * comptabilité et observe la production reçoit la table en corps anonymes tant qu'il ne voit pas les autres au
	 * planning, et les avatars dès qu'il les voit. Le membre est posé dans le cache de `MemberLib`, comme dans `AssetsTest`.
	 * La règle se pose dans le constructeur de la page, commun à la route du bourg et à l'action `scene` : la jouer par la
	 * route la juge pour les deux, une seconde action du même fichier ne se jouant pas dans le processus du test.
	 */
	public function testPageGivesAvatarsToThePlanningOnly(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->createZone();
		$this->createPresence($this->eUserPlanning);
		$this->createAvatar($this->eUserPlanning);

		// La page ne prépare le bourg que pour un exercice qui a des écritures
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([['2154', \journal\Operation::DEBIT], ['512', \journal\Operation::CREDIT]] as [$accountNumber, $type]) {

			\journal\OperationLib::createFromValues([
				'financialYear' => $this->financialYearByYear('2026')['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'date' => '2026-03-15',
				'paymentDate' => NULL,
				'description' => 'Test de l\'équipe du bourg',
				'document' => 'Test de l\'équipe du bourg',
				'amount' => 100.00,
				'type' => $type,
				'vatRate' => 0,
			]);

		}

		// Le bourg ne s'ouvre que sur un exercice clos. La clôture se porte sur l'élément mémoïsé que la page reprend, sans
		// rien écrire en base : `ClosingLib::closeFinancialYear()` passerait par les contrôles de clôture et l'à-nouveau, que
		// ce test n'éprouve pas, et la page ne lit que ces deux colonnes
		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYear['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = '2026-12-31';

		foreach([\structure\Role::DENIED => FALSE, \structure\Role::LIMITED => TRUE] as $planning => $withAvatars) {

			$this->connectAs($planning);

			$this->assertEquals([$withAvatars], array_map(fn(?array $member) => $member !== NULL, $this->getPagePayload()['team']), 'au planning '.$planning.($withAvatars ? ', l\'avatar de Bruno' : ', un corps anonyme'));

		}

	}

	/**
	 * La charge ne dit de l'équipe que ses places : ni ce que fait chacun chaque jour, ni ses membres au-delà de ceux qui
	 * s'attablent, ni aucun identifiant de compte.
	 */
	public function testPayloadCarriesNoOneElse(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->createZone();

		$this->createPresence($this->eUserAdmin);
		$this->createPresence($this->eUserPlanning, '2026-01-01', '2026-03-31');
		$this->createPresence($this->eUserAccountant, '2026-06-01', '2026-08-31');

		$this->createAvatar($this->eUserAdmin);
		$this->createAvatar($this->eUserPlanning);
		$this->createAvatar($this->eUserAccountant);

		$payload = $this->getPayload(TRUE);

		$this->assertEquals(2, count($payload['team']), 'deux présents au plus fort');
		$this->assertEquals([['fiche', 'eUserAvatarUpload'], ['fiche', 'eUserAvatarUpload']], array_map(fn(?array $member) => array_keys($member ?? []), $payload['team']), 'une fiche et un modèle par place, rien d\'autre');

		foreach($payload['plan'] as $plan) {
			$this->assertEquals([[], []], [$plan['crew'], $plan['team']], 'les présences de chaque jour et les autres membres ne partent pas');
		}

		$encoded = json_encode($payload['team']);

		foreach([$this->eUserAdmin, $this->eUserPlanning, $this->eUserAccountant] as $eUser) {
			$this->assertFalse(str_contains($encoded, '"user":'.$eUser['id']) or str_contains($encoded, '"id":'.$eUser['id'].','), 'l\'équipe ne porte pas l\'identifiant de '.$eUser['email']);
		}

	}

	/**
	 * Personne au planning de la saison : la table reste vide, et la clé est là, une équipe vide.
	 */
	public function testNoPresenceLeavesTheTableEmpty(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->createZone();

		$this->createPresence($this->eUserAdmin, '2024-01-01', '2024-12-31');

		$this->assertEquals([], $this->getPayload(TRUE)['team'] ?? NULL, 'une présence close avant la saison n\'attable personne');
		$this->assertEquals([], $this->getPayload(FALSE)['team'] ?? NULL, 'ni avec ni sans avatars');

	}

	/**
	 * La règle que la page passe à `TownLib::getScene()` (`town.p.php`), celle du plan 3D (`\map\SceneLib::getForPlan()`).
	 */
	private function withAvatars(): bool {
		return ($this->eStructure->isMember() and $this->eStructure->canPlanningLimited());
	}

	private function getPayload(bool $withAvatars): array {
		return TownLib::getPayload($this->eStructure, $this->financialYearByYear('2026'), withPlan: TRUE, withAvatars: $withAvatars);
	}

	/**
	 * Un membre fictif qui analyse la comptabilité et observe la production, au planning `$planning`, posé dans le cache de
	 * `MemberLib` : les droits se lisent par la chaîne du produit sans rôle écrit en base. L'exercice regardé est 2026.
	 */
	private function connectAs(string $planning): void {

		$eUser = new \user\User(['id' => 910600]);
		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			// Venu aujourd'hui : la page jouée ne date pas sa visite sur un membre qui n'est pas en base
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => \structure\Role::DENIED,
				'accountingAnalyze' => TRUE,
				'selling' => FALSE,
				'planning' => $planning,
				'productionAnalyze' => FALSE,
				'productionObserve' => TRUE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$property->setValue(NULL, [$eUser['id'] => new \Collection([$this->eStructure['id'] => $eMember])] + $property->getValue());

		$this->eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		\structure\MemberLib::setViewCached('viewAccountingYear', $this->eStructure, $this->financialYearByYear('2026'));

	}

	/**
	 * La charge que la page du bourg prépare pour le membre connecté (forme de `AssetsTest::getPagePayload()`).
	 */
	private function getPagePayload(): array {

		// HttpRoute pose LIME_URL, pas le lanceur de tests
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		// StructureLib::load() lit REQUEST('structure')
		$request = ['structure' => (string)$this->eStructure['id']];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		$data = new \stdClass();
		// Ce que `main\PageLib::common()` pose en HTTP, à la main comme dans `EntryFixture.t.php` : sans la 3D, le cas ne lit pas
		// le bouton de l'éditeur d'avatar (`EntryTest::testAvatarButtonFollowsTheEditor()`)
		$data->eUserOnline = \user\ConnectionLib::getOnline();
		$data->hasAvatar = FALSE;

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, '@/analyses/comptabilite-3d'), $data);
		} catch(\ViewAction) {
			return $data->scene['payload'];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		throw new \Exception('La page du bourg n\'a pas rendu sa vue');

	}

	private function connect(\user\User $eUser): void {

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		$this->eStructure = \structure\StructureLib::getById($this->eStructure['id']);

	}

	private function assertDecor(): bool {

		return $this->assertDecorPresent(
			$this->eUserAdmin->notEmpty() and
			$this->eUserPlanning->notEmpty() and
			$this->eUserAccountant->notEmpty() and
			$this->eUserObserver->notEmpty() and
			$this->eUserOutsider->notEmpty(),
			'la structure F1, ses quatre comptes du décor et l\'administrateur de F2'
		);

	}

	private function getUser(string $email): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

	}

	/**
	 * La parcelle qui donne un centre au plan de la saison. Elle porte son auteur (SPECIAL(user)), qu'aucune session ne pose
	 * en ligne de commande.
	 */
	private function createZone(): void {

		$eUserOnline = \user\ConnectionLib::getOnline();

		\user\ConnectionLib::setOnline($this->eUserAdmin);

		try {
			// Sans build(), qui vérifierait que le polygone posté est fermé et sans croisement : ce carré fermé l'est, et le cas
			// ne lit que son existence
			\map\ZoneLib::create(new \map\Zone([
				'name' => 'Parcelle de la table',
				'structure' => $this->eStructure,
				'area' => 10000,
				'coordinates' => [[3.0994, 45.5996], [3.1006, 45.5996], [3.1006, 45.6004], [3.0994, 45.6004], [3.0994, 45.5996]],
				'seasonFirst' => NULL,
				'seasonLast' => NULL,
			]));
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	private function createAvatar(\user\User $eUser): void {

		// Hors build(), qui vérifierait que la composition porte chaque famille du catalogue avec une entrée connue : c'est
		// la composition par défaut du catalogue, `getDefault()`, qui la donne
		\user\UserAvatarLib::create(new \user\UserAvatar([
			'user' => $eUser,
			'source' => \user\UserAvatar::EDITOR,
			'composition' => \user\UserAvatarLib::getDefault(),
			'replacesPhoto' => FALSE
		]));

	}

	/**
	 * Une période au planning, ouverte depuis 2025 sauf bornes données, du lundi au vendredi. Hors
	 * `build()` : les périodes d'un même compte ne se chevauchent pas, ce que l'étape `to.present` vérifierait.
	 */
	private function createPresence(\user\User $eUser, string $from = '2025-01-01', ?string $to = NULL): void {

		\hr\PresenceLib::create(new \hr\Presence([
			'structure' => $this->eStructure,
			'user' => $eUser,
			'from' => $from,
			'to' => $to,
			'eContract' => new \hr\Contract([
				'type' => \hr\Contract::CDI,
				'weeklyHours' => 35.0,
				'annualHours' => NULL,
				'hoursPeriod' => \hr\Contract::WEEK,
				'days' => new \Set(\hr\Contract::MONDAY | \hr\Contract::TUESDAY | \hr\Contract::WEDNESDAY | \hr\Contract::THURSDAY | \hr\Contract::FRIDAY),
				'hasVariableDays' => FALSE
			])
		]));

	}

	/**
	 * Un membre fictif de plus, au planning du lundi au vendredi, avec le rôle de Bruno.
	 */
	private function createMember(string $firstName): void {

		$eUser = new \user\User([
			'firstName' => $firstName,
			'lastName' => 'Décor',
			'email' => 'town-team-'.uniqid().'@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		// Hors build() : le domaine réservé et uniqid() assurent ce que build() vérifierait de l'adresse
		\user\UserLib::create($eUser);

		$eMember = \structure\Member::model()
			->select('role')
			->whereStructure($this->eStructure)
			->whereUser($this->eUserPlanning)
			->get();

		// Hors build(), comme le pose InviteLib::accept()
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->eStructure,
			'role' => $eMember['role'],
			'status' => \structure\Member::IN
		]));

		$this->createPresence($eUser);

	}

}
?>
