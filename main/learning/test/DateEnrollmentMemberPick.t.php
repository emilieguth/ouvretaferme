<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'équipe choisit au panneau d'ajout un membre de son réseau plutôt que de retaper son identité
 * (`dateEnrollment:queryMember`, puis `dateEnrollment:doCreateByCommunity` avec `source=member`,
 * décidé le 2026-12-11). La recherche ne rend que le nom et la structure des membres présents, d'une
 * adhésion active et d'un compte actif, une ligne par structure apportée au réseau. L'ajout ne poste
 * que l'identifiant : le serveur relit le membre dans le réseau de la date, en tire l'identité, et
 * la ligne ne se relie pas au compte.
 *
 * Le réseau est G3, dont le compte `USER_ADMIN` est conseiller le temps du test ; les membres sont
 * des comptes fictifs en `example.org`. Tout s'écrit dans la transaction du test.
 *
 * Lancement : dev/test package=learning file=DateEnrollmentMemberPick
 */
class DateEnrollmentMemberPickTest extends LearningDateFixtureTest {

	const EMAIL_MEMBER = 'zztest.membre-choisi@example.org';

	/**
	 * La recherche par le nom : le membre qui apporte une ferme y est une fois par ferme, celui qui
	 * n'en apporte aucune à titre personnel. L'adresse du compte ne se cherche pas et ne sort pas.
	 */
	public function testSearch(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $eUserMember] = $this->seedMember();
		$eUserAlone = $this->createMember('zztest.membre-seul@example.org', 'Solitaire');

		$results = $this->search($eDate, 'zzMembre');

		$this->assertEquals([
			$eUserMember['id'].'-'.$this->eStructureFarm['id'] => [$this->eStructureFarm['name'], FALSE],
			$eUserAlone['id'].'-0' => [NULL, FALSE],
		], array_map(fn(DateEnrollment $e) => [$e['structureName'], $e['enrolled']], $results), 'une ligne par ferme apportée, une à titre personnel sans ferme');

		$this->assertEquals([], $this->search($eDate, 'membre-choisi'), 'l\'adresse ne se cherche pas');
		$this->assertEquals([], $this->search($eDate, ''), 'une saisie vide ne rend rien');

		$json = json_encode(array_map(fn(DateEnrollment $e) => DateEnrollmentUi::getMemberAutocomplete($e), array_values($results)));

		$this->assertFalse(str_contains($json, self::EMAIL_MEMBER), 'la réponse ne porte pas l\'adresse du compte');
		$this->assertFalse(str_contains($json, 'zztest.membre-seul'), 'ni celle du membre sans ferme');

	}

	/**
	 * Qui ne se cherche ni ne s'ajoute : un membre parti, un compte fermé, le membre d'un autre
	 * groupe. Les identifiants postés reçoivent le refus d'un identifiant inexistant, et aucune
	 * ligne ne s'écrit. Qui n'écrit pas la formation ne cherche ni n'ajoute.
	 */
	public function testRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $eUserMember] = $this->seedMember();

		$eUserLeft = $this->createMember('zztest.membre-parti@example.org', 'Parti');
		$this->leave($eUserLeft, $this->eStructureNetwork);

		$eUserClosed = $this->createMember('zztest.membre-ferme@example.org', 'Ferme');
		// Hors de `build()` : la fermeture d'un compte a son propre geste, que le cas n'éprouve pas.
		\user\User::model()->update($eUserClosed, ['status' => \user\User::CLOSED]);

		$eUserOther = $this->createUser('zztest.membre-ailleurs@example.org');
		$this->join($eUserOther, $this->getCommunity(self::COMMUNITY_EDUCATION), 'member');

		$this->assertEquals([$eUserMember['id'].'-'.$this->eStructureFarm['id']], array_keys($this->search($eDate, 'zzMembre')), 'seul le membre actif se trouve');

		foreach([
			'membre parti' => [$eUserLeft['id'].'-0', 'zztest.membre-parti@example.org'],
			'compte fermé' => [$eUserClosed['id'].'-0', 'zztest.membre-ferme@example.org'],
			'membre d\'un autre groupe' => [$eUserOther['id'].'-0', 'zztest.membre-ailleurs@example.org'],
			'ferme que le membre n\'apporte pas' => [$eUserMember['id'].'-0', self::EMAIL_MEMBER],
			'identifiant inexistant' => ['0-0', NULL],
		] as $case => [$member, $email]) {

			$this->assertEquals([\FailAction::class, 'DateEnrollment::member.check'], $this->add($eDate, $member), $case.' : refusé comme un identifiant inexistant');

			if($email !== NULL) {
				$this->assertTrue($this->getLineByEmail($eDate, $email)->empty(), $case.' : aucune ligne écrite');
			}

		}

		// Ni la recherche ni l'ajout ne s'ouvrent à qui n'écrit pas la formation (Course::canWrite()) :
		// le membre qui administre une autre structure du réseau, puis un rôle du réseau en encadrement.
		$eUserLimited = $this->createUser('zztest.membre-encadrant@example.org');
		$this->joinRole($eUserLimited, $this->createRole(\structure\Role::LIMITED));

		$eUserTeam = \user\ConnectionLib::getOnline();

		foreach([
			'membre d\'une autre structure du réseau' => $eUserMember,
			'rôle en encadrement' => $eUserLimited,
		] as $case => $eUser) {

			$this->actAs($this->getUser($eUser['id']));

			$this->assertEquals(\NotAllowedAction::class, $this->executeView('learning/dateEnrollment:queryMember', ['date' => (string)$eDate['id'], 'query' => 'zzMembre'], 'POST'), $case.' : la recherche se refuse');
			$this->assertEquals([\NotAllowedAction::class, NULL], $this->add($eDate, $eUserMember['id'].'-'.$this->eStructureFarm['id']), $case.' : l\'ajout se refuse');

		}

		$this->actAs($eUserTeam);

		$this->assertTrue($this->getLineByEmail($eDate, self::EMAIL_MEMBER)->empty(), 'aucune ligne écrite par un compte refusé');

	}

	/**
	 * L'ajout d'un membre : l'identité vient du compte et la structure de la ferme choisie, même
	 * quand l'envoi en porte d'autres. La ligne reste sans compte, et le membre reçoit l'e-mail de
	 * l'ajout, compté dans la borne du réseau. Ensuite, la recherche le dit inscrit.
	 */
	public function testAdd(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $eUserMember] = $this->seedMember();

		$member = $eUserMember['id'].'-'.$this->eStructureFarm['id'];

		$this->assertEquals([\ReloadAction::class, NULL], $this->add($eDate, $member, [
			'firstName' => 'Autre',
			'lastName' => 'Personne',
			'email' => 'zztest.forgee@example.org',
			'structureName' => 'zzTest ferme forgée',
		]), 'le membre s\'ajoute');

		$this->assertTrue($this->getLineByEmail($eDate, 'zztest.forgee@example.org')->empty(), 'l\'adresse postée ne compte pas');

		$e = $this->getLineByEmail($eDate, self::EMAIL_MEMBER);

		$this->assertEquals(['zzMembre', 'Choisi', $this->eStructureFarm['name']], [$e['firstName'], $e['lastName'], $e['structureName']], 'l\'identité du compte et la ferme choisie');
		$this->assertTrue($e['user']->empty(), 'la ligne ne se relie pas au compte');
		$this->assertEquals(DateEnrollment::CONFIRMED, $e['status'], 'une place confirmée');
		$this->assertEquals(1, \user\ThrottleLib::count('learning-community-mail', $this->eStructureNetwork['id']), 'l\'e-mail de l\'ajout part au membre');

		$this->assertEquals([$member => [$this->eStructureFarm['name'], TRUE]], array_map(fn(DateEnrollment $e) => [$e['structureName'], $e['enrolled']], $this->search($eDate, 'Choisi')), 'inscrit, le membre se lit sans se choisir');

		$this->assertEquals([\FailAction::class, 'DateEnrollment::email.enrolled'], $this->add($eDate, $member), 'le même membre deux fois se refuse');

	}

	/**
	 * Une place que le membre a prise par son compte ne porte pas d'adresse : il se lit inscrit et ne
	 * s'ajoute pas une seconde fois. Annulée, elle ne compte plus.
	 */
	public function testAccount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eDate, $eUserMember] = $this->seedMember();

		$this->enrollConfirmed($eDate, $eUserMember);

		$member = $eUserMember['id'].'-'.$this->eStructureFarm['id'];

		$this->assertEquals([$member => [$this->eStructureFarm['name'], TRUE]], array_map(fn(DateEnrollment $e) => [$e['structureName'], $e['enrolled']], $this->search($eDate, 'Choisi')), 'inscrit par son compte, le membre se lit inscrit');

		$this->assertEquals([\FailAction::class, 'DateEnrollment::email.enrolled'], $this->add($eDate, $member), 'son compte inscrit, le membre ne s\'ajoute pas une seconde fois');
		$this->assertEquals(1, DateEnrollment::model()->whereDate($eDate)->count(), 'la date garde une seule ligne');
		$this->assertEquals(0, \user\ThrottleLib::count('learning-community-mail', $this->eStructureNetwork['id']), 'aucun e-mail ne part');

		// Hors de `build()` : le cas veut la place annulée, quelle que soit la voie qui l'a annulée.
		DateEnrollment::model()->whereDate($eDate)->update(['status' => DateEnrollment::CANCELED]);

		$this->assertEquals([$member => [$this->eStructureFarm['name'], FALSE]], array_map(fn(DateEnrollment $e) => [$e['structureName'], $e['enrolled']], $this->search($eDate, 'Choisi')), 'sa place annulée, le membre se choisit de nouveau');

	}

	/**
	 * La date et le membre du décor : un compte fictif, membre du réseau, qui administre la ferme du
	 * décor et la rattache au réseau en son nom.
	 *
	 * @return array{0: Date, 1: \user\User}
	 */
	private function seedMember(): array {

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$eDate = $this->createDate($eCourse, 10);

		$eUserMember = $this->createMember(self::EMAIL_MEMBER, 'Choisi');

		$this->join($eUserMember, $this->eStructureFarm);

		$fw = new \FailWatch();

		\structure\AffiliationLib::create(new \structure\Affiliation([
			'user' => $eUserMember,
			'structureProducer' => $this->eStructureFarm,
			'structureCommunity' => $this->eStructureNetwork,
			'contributesQuotation' => FALSE
		]));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('rattachement refusé : '.json_encode($this->getFails($fw))));

		\structure\MemberLib::clearCache();

		return [$eDate, $eUserMember];

	}

	/**
	 * Un rôle de réseau sans `fqn`, au droit donné, comme l'écran des rôles le crée.
	 */
	private function createRole(string $learning): \structure\Role {

		$eRole = \structure\RoleLib::getCreateElement($this->eStructureNetwork);

		$fw = new \FailWatch();

		$eRole->build(\structure\RoleLib::getPropertiesCreate()($eRole), ['name' => 'zzTest '.$learning, 'learning' => $learning], new \PropertyList('create'));

		$fw->validate();

		\structure\RoleLib::create($eRole);

		// Hors build() : le formulaire des rôles ne pose le droit sur les formations que là où le réseau
		// l'ouvre, et le décor veut ce droit précis.
		$eRole['learning'] = $learning;
		\structure\RoleLib::update($eRole, ['learning']);

		return $eRole;

	}

	private function joinRole(\user\User $eUser, \structure\Role $eRole): void {

		// Hors build(), comme le pose InviteLib::accept() : un membre entre par une invitation, aucun
		// formulaire ne le construit.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->eStructureNetwork,
			'role' => $eRole,
			'status' => \structure\Member::IN
		]));

		\structure\MemberLib::clearCache();

	}

	private function createMember(string $email, string $lastName): \user\User {

		$eUser = $this->createUser($email);

		// Hors de `build()` : le nom vient du profil du compte, que le cas n'éprouve pas.
		\user\User::model()->update($eUser, ['firstName' => 'zzMembre', 'lastName' => $lastName]);

		$this->join($eUser, $this->eStructureNetwork, 'member');

		return $this->getUser($eUser['id']);

	}

	/**
	 * Les membres que rend la recherche, indexés par leur identifiant.
	 *
	 * @return array<string, DateEnrollment>
	 */
	private function search(Date $eDate, string $query): array {

		$data = $this->executeView('learning/dateEnrollment:queryMember', ['date' => (string)$eDate['id'], 'query' => $query], 'POST');

		if(is_string($data)) {
			$this->assertFail('la recherche lève '.$data);
			return [];
		}

		// getArrayCopy() rendrait des tableaux, la clé et l'élément se gardent tels quels.
		$results = [];

		foreach($data->cDateEnrollmentMember as $key => $eDateEnrollment) {
			$results[$key] = $eDateEnrollment;
		}

		return $results;

	}

	private function add(Date $eDate, string $member, array $input = []): array {

		\user\ThrottleLib::clear('learning-community-mail', $this->eStructureNetwork['id']);

		return $this->executePage('learning/dateEnrollment:doCreateByCommunity', [
			'date' => (string)$eDate['id'],
			'source' => 'member',
			'member' => $member,
			'trainee' => DateEnrollment::FARMER,
			'value' => [],
		] + $input + self::PERSONAL);

	}

	private function getLineByEmail(Date $eDate, string $email): DateEnrollment {

		return DateEnrollment::model()
			->select(DateEnrollment::getSelection())
			->whereDate($eDate)
			->whereEmail($email)
			->get();

	}

}
?>
