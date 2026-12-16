<?php
namespace hr;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Test bout-en-bout de l'API publique hr\Presence (base/hr/api/Presence_0_1beta.a.php).
 *
 * Lancement : dev/test package=hr file=PresenceApi
 */
class PresenceApiTest extends \dev\ApiTest {

	use \structure\StructureConnectionFixture;

	protected function getTransactionModel(): \ModuleModel {
		return new PresenceModel();
	}

	/** L'adresse est en `example.org`, domaine réservé où aucun envoi n'est délivré. */
	protected function createUser(string $name): \user\User {

		$eUser = new \user\User([
			'firstName' => 'Présence',
			'lastName' => $name,
			'email' => 'api-sl6-presence-'.uniqid().'@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		// Hors build() : le compte n'est que le porteur d'une présence. build() aurait vérifié le format
		// et l'unicité de l'adresse, qu'assurent ici le domaine réservé et uniqid().
		\user\UserLib::create($eUser);

		return $eUser;

	}

	/**
	 * Un membre neuf de l'équipe, sans présence : l'administrateur du décor en a une ouverte, sur
	 * laquelle aucune période ne serait libre. Il a un accès et il est dans l'équipe, les deux n'allant
	 * plus ensemble.
	 */
	protected function getUserMember(): \user\User {

		$eUser = $this->createUser('Membre');

		$eRole = \structure\RoleLib::getByStructure($this->eStructure, withAdmin: FALSE)->first();

		$this->assertTrue($eRole !== NULL, 'la structure porte un rôle non administrateur');

		// Hors build(), comme le pose InviteLib::accept() : un membre entre par une invitation, aucun
		// formulaire ne le construit.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->eStructure,
			'role' => $eRole,
			'status' => \structure\Member::IN
		]));

		// Hors build() : l'étape `member` de `Teammate::user` est éprouvée par Teammate, ce test ne veut que
		// quelqu'un de l'équipe.
		TeammateLib::create(new Teammate([
			'structure' => $this->eStructure,
			'user' => $eUser
		]));

		return $eUser;

	}

	/** Un utilisateur qui existe mais n'appartient pas à l'équipe. */
	protected function getUserOutsider(): \user\User {

		$eUser = $this->createUser('Hors équipe');

		$this->assertFalse(\structure\MemberLib::isMember($eUser, $this->eStructure, NULL), 'le compte n\'est pas de l\'équipe');

		return $eUser;

	}

	/** Une période libre : to.present refuse tout chevauchement avec une présence existante. */
	protected function getFreeDates(\user\User $eUser): array {

		$from = Presence::model()
			->select(['from' => new \Sql('MAX(m1.from)')])
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->get()['from'];

		$start = $from === NULL ? '2000-01-01' : date('Y-m-d', strtotime($from.' +1 year'));

		return [$start, date('Y-m-d', strtotime($start.' +30 day'))];

	}

	protected function createPresence(array $body = []): array {

		$eUser = $this->getUserMember();
		[$from, $to] = $this->getFreeDates($eUser);

		return $this->callApi('POST', 'presence', body: $body + [
			'user' => $eUser['id'],
			'from' => $from,
			'to' => $to
		]);

	}

	public function testList(): void {

		$create = $this->createPresence();

		$this->assertEquals(201, $create['status']);

		$response = $this->callApi('GET', 'presenceList', get: ['start' => 1, 'limit' => 100]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue($response['body']['count'] > 0);
		$this->assertTrue(in_array($create['body']['id'], array_column($response['body']['list'], 'id')), 'la liste rend la présence créée');

	}

	public function testListFilteredByUser(): void {

		// On crée d'abord la présence : le membre est neuf, et un filtre qui ne rend rien ne prouverait
		// pas qu'il filtre.
		$create = $this->createPresence();

		$this->assertEquals(201, $create['status']);

		$response = $this->callApi('GET', 'presenceList', get: ['user' => $create['body']['user'], 'limit' => 500]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals(TRUE, in_array($create['body']['id'], array_column($response['body']['list'], 'id')));
		$this->assertEquals([$create['body']['user']], array_unique(array_column($response['body']['list'], 'user')));

	}

	public function testCreateReadUpdateDelete(): void {

		$create = $this->createPresence();

		$this->assertEquals(201, $create['status']);

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'presence/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals($create['body']['from'], $read['body']['from']);

		$update = $this->callApi('PUT', 'presence/{id}', body: [
			'properties' => ['to'],
			'to' => NULL
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals(NULL, $update['body']['to']);

		// La dernière période ne s'efface pas par l'API (`testDeleteLastIsRefused()`) : on en pose une autre, sur la période
		// rebornée, une période sans fin n'en laissant aucune de libre.
		$this->callApi('PUT', 'presence/{id}', body: [
			'properties' => ['to'],
			'to' => $create['body']['to']
		], get: ['id' => $id]);

		$this->createPresenceFor($create['body']['user']);

		$delete = $this->callApi('DELETE', 'presence/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);
		$this->assertEquals(404, $this->callApi('GET', 'presence/{id}', get: ['id' => $id])['status']);

	}

	/**
	 * Quel que soit son accès, la personne ne sort pas de l'équipe par une clé : le refus n'écrit rien, et une fois la
	 * seconde période posée, la première s'efface et la seconde, devenue la dernière, est refusée à son tour.
	 */
	public function testDeleteLastIsRefused(): void {

		foreach([
			'avec un accès' => $this->getUserMember(),
			'sans compte' => $this->getUserGhost(),
			'sans plus d\'accès' => $this->getUserRevoked()
		] as $name => $eUser) {

			$first = $this->createPresenceFor($eUser['id'])['id'];

			$this->assertDeleteRefused($first, $eUser, $name);

			$second = $this->createPresenceFor($eUser['id'])['id'];

			$this->assertEquals(200, $this->callApi('DELETE', 'presence/{id}', get: ['id' => $first])['status'], $name.' : il en reste une autre');
			$this->assertEquals(404, $this->callApi('GET', 'presence/{id}', get: ['id' => $first])['status'], $name.' : la période est effacée');

			$this->assertDeleteRefused($second, $eUser, $name);

		}

	}

	/**
	 * La route ne passe pas par le `delete()` de `ModuleApi` : son scope et son cadrage s'éprouvent ici, l'effacement
	 * refusé d'une période qui en a pourtant une seconde.
	 */
	public function testDeleteScopeAndStructure(): void {

		$eUser = $this->getUserMember();

		$first = $this->createPresenceFor($eUser['id'])['id'];
		$this->createPresenceFor($eUser['id']);

		$devScopes = \api\ApiSetting::$devScopes;
		\api\ApiSetting::$devScopes = ['general:read'];

		$this->assertEquals(200, $this->callApi('GET', 'presence/{id}', get: ['id' => $first])['status'], 'cette clé lit la période');
		$delete = $this->callApi('DELETE', 'presence/{id}', get: ['id' => $first]);

		\api\ApiSetting::$devScopes = $devScopes;

		$this->assertEquals(403, $delete['status'], 'et ne l\'efface pas');
		$this->assertEquals(2, Presence::model()->whereStructure($this->eStructure)->whereUser($eUser)->count(), 'les deux périodes restent');

		// Hors build() : une ligne d'une autre structure que le formulaire de celle-ci ne saurait poser.
		$eStructureOther = new \structure\Structure(['id' => (int)$this->eStructure['id'] + 1]);
		$ePresenceOther = new Presence(['structure' => $eStructureOther, 'user' => $eUser, 'from' => '2020-01-06', 'to' => '2020-01-31']);
		Presence::model()->insert($ePresenceOther);

		$this->assertEquals(404, $this->callApi('DELETE', 'presence/{id}', get: ['id' => $ePresenceOther['id']])['status'], 'une période d\'une autre structure n\'existe pas pour cette clé');
		$this->assertEquals(1, Presence::model()->whereId($ePresenceOther['id'])->count(), 'et reste en base');

	}

	/**
	 * Une absence que la période effacée raccourcit, et que `build()` refuse alors, laisse tout en place : la réponse le
	 * dit, et la période et l'absence restent.
	 */
	public function testDeleteRefusedByAbsence(): void {

		$eUser = $this->getUserMember();

		foreach([['2000-01-01', '2004-12-31'], ['2005-01-01', '2005-01-31']] as [$from, $to]) {
			$this->assertEquals(201, $this->callApi('POST', 'presence', body: ['user' => $eUser['id'], 'from' => $from, 'to' => $to])['status']);
		}

		$second = Presence::model()
			->select('id')
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->whereFrom('2005-01-01')
			->get();

		$eAbsence = $this->createAbsence($eUser, '2000-01-03', '2005-01-05');

		$delete = $this->callApi('DELETE', 'presence/{id}', get: ['id' => $second['id']]);

		$this->assertEquals(400, $delete['status'], 'l\'absence ramenée au 31 décembre 2004 dépasse trois ans');
		$this->assertTrue(Presence::model()->whereId($second)->exists(), 'la période reste');
		$this->assertEquals('2005-01-05 '.AbsenceLib::DAY_END, Absence::model()->select('to')->whereId($eAbsence)->get()['to'], 'et l\'absence aussi, entière');

	}

	private function assertDeleteRefused(int $id, \user\User $eUser, string $name): void {

		$delete = $this->callApi('DELETE', 'presence/{id}', get: ['id' => $id]);

		$this->assertEquals(412, $delete['status'], $name);
		$this->assertEquals('last_presence_not_deletable', $delete['body'][0]['code'] ?? NULL, $name);
		$this->assertEquals(1, Presence::model()->whereStructure($this->eStructure)->whereUser($eUser)->count(), $name.' : la période reste');
		$this->assertTrue(TeammateLib::isTeammate($this->eStructure, $eUser), $name.' : la personne reste dans l\'équipe');

	}

	private function createPresenceFor(int $user): array {

		$eUser = new \user\User(['id' => $user]);
		[$from, $to] = $this->getFreeDates($eUser);

		$create = $this->callApi('POST', 'presence', body: [
			'user' => $user,
			'from' => $from,
			'to' => $to
		]);

		$this->assertEquals(201, $create['status']);

		return $create['body'];

	}

	private function getUserRevoked(): \user\User {

		$eUser = $this->getUserMember();

		\structure\MemberLib::deleteInternal(\structure\Member::model()
			->select(\structure\Member::getSelection())
			->whereStructure($this->eStructure)
			->whereUser($eUser)
			->get());

		return $eUser;

	}

	private function getUserGhost(): \user\User {

		$eUser = \structure\MemberLib::getNewGhostUser()->merge([
			'firstName' => 'Équipe',
			'lastName' => 'Sans compte '.uniqid()
		]);

		// Hors build() : un nom que rien ne refuse, comme le pose le panneau de création.
		\structure\MemberLib::createGhostUser($this->eStructure, $eUser);

		// Hors build() : l'API ne pose une période que sur quelqu'un de l'équipe, et ce test ne juge pas son entrée.
		TeammateLib::create(new Teammate([
			'structure' => $this->eStructure,
			'user' => $eUser
		]));

		return $eUser;

	}

	public function testCreateExposesNothingElse(): void {

		$create = $this->createPresence();

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(['id', 'user', 'from', 'to'], array_keys($create['body']));

	}

	/** Une présence n'a de sens que pour quelqu'un de l'équipe. */
	public function testOutsiderIsRejected(): void {

		$response = $this->createPresence(['user' => $this->getUserOutsider()['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Presence::user.teammate', $response['body'][0]['code'] ?? NULL);

	}

	/** Un accès ne fait pas entrer dans l'équipe : la présence de quelqu'un qui n'y est pas est refusée. */
	public function testMemberOutsideTeamIsRejected(): void {

		$eUser = $this->createUser('Accès seul');

		// Hors build(), comme le pose InviteLib::accept().
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->eStructure,
			'role' => \structure\RoleLib::getByStructure($this->eStructure, withAdmin: FALSE)->first(),
			'status' => \structure\Member::IN
		]));

		$response = $this->createPresence(['user' => $eUser['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Presence::user.teammate', $response['body'][0]['code'] ?? NULL);

	}

	/** Deux périodes qui se chevauchent rendraient la présence ambiguë. */
	public function testOverlapIsRejected(): void {

		$create = $this->createPresence();

		$this->assertEquals(201, $create['status']);

		$response = $this->callApi('POST', 'presence', body: [
			'user' => $create['body']['user'],
			'from' => $create['body']['from'],
			'to' => $create['body']['to']
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Presence::to.present', $response['body'][0]['code'] ?? NULL);

	}

	public function testEndBeforeStartIsRejected(): void {

		$eUser = $this->getUserMember();
		[$from] = $this->getFreeDates($eUser);

		$response = $this->callApi('POST', 'presence', body: [
			'user' => $eUser['id'],
			'from' => $from,
			'to' => date('Y-m-d', strtotime($from.' -1 day'))
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Presence::to.consistency', $response['body'][0]['code'] ?? NULL);

	}

	/** Le jour de départ seul se contrôle contre l'arrivée enregistrée. */
	public function testUpdateEndOverlapIsRejected(): void {

		$create = $this->createPresence();
		$createNext = $this->createPresence([
			'user' => $create['body']['user'],
			'from' => date('Y-m-d', strtotime($create['body']['to'].' +30 day')),
			'to' => NULL
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(201, $createNext['status']);

		$response = $this->callApi('PUT', 'presence/{id}', body: [
			'properties' => ['to'],
			'to' => date('Y-m-d', strtotime($createNext['body']['from'].' +1 day'))
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Presence::to.present', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Un jour de départ avancé par l'API suit la règle du panneau (`PresenceLib::update()`, décidé le 06/11) : l'absence
	 * qui le dépasse y finit, celle qui commence après s'efface.
	 */
	public function testUpdateEndShortensAbsences(): void {

		$create = $this->createPresence();

		$this->assertEquals(201, $create['status']);

		$eUser = new \user\User(['id' => $create['body']['user']]);
		$from = $create['body']['from'];

		$eAbsenceAcross = $this->createAbsence($eUser, date('Y-m-d', strtotime($from.' +10 day')), date('Y-m-d', strtotime($from.' +20 day')));
		$eAbsenceAfter = $this->createAbsence($eUser, date('Y-m-d', strtotime($from.' +25 day')), date('Y-m-d', strtotime($from.' +26 day')));

		$to = date('Y-m-d', strtotime($from.' +14 day'));

		$response = $this->callApi('PUT', 'presence/{id}', body: [
			'properties' => ['to'],
			'to' => $to
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($to, $response['body']['to']);

		$eAbsenceAcrossSaved = Absence::model()
			->select(['to'])
			->whereId($eAbsenceAcross['id'])
			->get();

		$this->assertTrue($eAbsenceAcrossSaved->notEmpty(), 'l\'absence qui dépasse reste');
		$this->assertEquals($to.' '.AbsenceLib::DAY_END, $eAbsenceAcrossSaved['to'], 'et finit au départ');
		$this->assertFalse(Absence::model()->whereId($eAbsenceAfter['id'])->exists(), 'celle qui commence après s\'efface');

	}

	protected function createAbsence(\user\User $eUser, string $from, string $to): Absence {

		$eAbsence = new Absence([
			'structure' => $this->eStructure,
			'user' => $eUser,
			'type' => Absence::VACATION,
			'from' => $from.' '.AbsenceLib::DAY_START,
			'to' => $to.' '.AbsenceLib::DAY_END,
			'duration' => 1.0
		]);

		// Hors build() : le décor veut une absence validée dans la période, que `to.outOfPresence` accepterait, et une
		// durée d'un jour que toute période de plus d'une semaine contient, mais aussi une absence de plus de trois ans,
		// que `to.tooLong` refuserait : c'est le refus qu'éprouve l'effacement.
		AbsenceLib::create($eAbsence);

		return $eAbsence;

	}

	public function testUpdateEndBeforeStartIsRejected(): void {

		$create = $this->createPresence();

		$this->assertEquals(201, $create['status']);

		$response = $this->callApi('PUT', 'presence/{id}', body: [
			'properties' => ['to'],
			'to' => date('Y-m-d', strtotime($create['body']['from'].' -1 day'))
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Presence::to.consistency', $response['body'][0]['code'] ?? NULL);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'presence/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);

	}

}
?>
