<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Le compte d'une fiche de formateur (lot L6 des inscriptions) : la fiche désigne le compte
 * Ouvretaferme vérifié et actif qui a son adresse, qu'il existe à la saisie de la fiche, qu'il
 * vienne ensuite et se connecte, ou que l'adresse change. Un compte non vérifié n'est jamais
 * désigné, et un compte fermé ne l'est plus. Seul un administrateur de Ouvretaferme apprend par la
 * liste qu'une fiche n'a pas de compte.
 *
 * Tout s'écrit par les routes et les Lib, dans la transaction, avec des comptes fictifs en
 * `example.org`.
 *
 * Lancement : dev/test package=learning file=SupervisorAccount
 */
class SupervisorAccountTest extends LearningDateFixtureTest {

	/**
	 * Une fiche saisie à l'adresse d'un compte vérifié le désigne ; à celle d'un compte non vérifié,
	 * non ; sans adresse, non. L'adresse changée, la fiche suit.
	 */
	public function testCreate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eUserVerified = $this->createUser('zztest.formateur-verifie-l6@example.org');
		$eUserUnverified = $this->createUnverified('zztest.formateur-non-verifie-l6@example.org');

		$this->actAs($this->eUserAdmin);

		$eSupervisorAda = $this->createSupervisor('zzTest Ada Martin', 'zztest.formateur-verifie-l6@example.org');
		$eSupervisorBob = $this->createSupervisor('zzTest Bob Roy', 'zztest.formateur-non-verifie-l6@example.org');
		$eSupervisorCarla = $this->createSupervisor('zzTest Carla Petit', '');

		$this->assertEquals($eUserVerified['id'], $this->getUserId($eSupervisorAda), 'la fiche d\'Ada désigne le compte vérifié à son adresse');
		$this->assertEquals(NULL, $this->getUserId($eSupervisorBob), 'celle de Bob ne désigne pas le compte non vérifié à son adresse');
		$this->assertEquals(NULL, $this->getUserId($eSupervisorCarla), 'celle de Carla, sans adresse, aucun compte');

		// Sans `build()` : un compte qui change d'adresse repart non vérifié (`SignUpLib::updateEmail()`),
		// et le décor n'a besoin que de cet état, pas d'une adresse neuve à faire confirmer.
		\user\User::model()->update($eUserVerified, ['verified' => FALSE]);

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateEmail($eSupervisorAda, 'zztest.formateur-verifie-l6@example.org'), 'la fiche d\'Ada, enregistrée sans changer d\'adresse');
		$this->assertEquals($eUserVerified['id'], $this->getUserId($eSupervisorAda), 'garde le compte qu\'elle désigne');

		// Sans `build()` non plus : le décor rend au compte l'état du début du test.
		\user\User::model()->update($eUserVerified, ['verified' => TRUE]);

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateEmail($eSupervisorBob, 'zztest.formateur-verifie-l6@example.org'), 'Bob prend l\'adresse du compte vérifié');
		$this->assertEquals($eUserVerified['id'], $this->getUserId($eSupervisorBob), 'et sa fiche le désigne');

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateEmail($eSupervisorBob, 'zztest.formateur-sans-compte-l6@example.org'), 'Bob prend une adresse sans compte');
		$this->assertEquals(NULL, $this->getUserId($eSupervisorBob), 'et sa fiche ne désigne plus de compte');

		$this->assertEquals([\ReloadAction::class, NULL], $this->updateEmail($eSupervisorBob, 'zztest.formateur-non-verifie-l6@example.org'), 'Bob reprend l\'adresse du compte non vérifié');
		$this->assertEquals(NULL, $this->getUserId($eSupervisorBob), 'que sa fiche ne désigne toujours pas');

		// Le compte non vérifié qui se connecte ne prend pas la fiche non plus.
		UserObserverLib::logIn($this->getUser($eUserUnverified['id']));
		$this->assertEquals(NULL, $this->getUserId($eSupervisorBob), 'même à sa connexion');

	}

	/**
	 * Une fiche saisie avant le compte le prend à la première connexion de la personne, et le perd
	 * à la fermeture du compte ; la fiche reste au réseau.
	 */
	public function testLogInAndClose(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->actAs($this->eUserAdmin);

		$eSupervisorAda = $this->createSupervisor('zzTest Ada Martin', 'zztest.formateur-plus-tard-l6@example.org');
		$this->assertEquals(NULL, $this->getUserId($eSupervisorAda), 'saisie avant le compte, la fiche n\'en désigne aucun');

		$eUser = $this->createUser('zztest.formateur-plus-tard-l6@example.org');
		$this->assertEquals(NULL, $this->getUserId($eSupervisorAda), 'la création du compte ne la relie pas encore');

		UserObserverLib::logIn($this->getUser($eUser['id']));
		$this->assertEquals($eUser['id'], $this->getUserId($eSupervisorAda), 'la connexion de la personne la relie');

		UserObserverLib::dropClose($this->getUser($eUser['id']));
		$this->assertEquals(NULL, $this->getUserId($eSupervisorAda), 'la fermeture du compte la détache');
		$this->assertTrue(Supervisor::model()->whereId($eSupervisorAda['id'])->exists(), 'et la fiche reste au réseau');

	}

	/**
	 * L'équipe d'un réseau n'apprend pas par sa liste si une adresse tapée a un compte ; un
	 * administrateur de Ouvretaferme, si.
	 */
	public function testListWithAccount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$id = (string)$this->eStructureNetwork['id'];

		$eUserTeam = $this->createUser('zztest.equipe-reseau-l6@example.org');
		$this->join($eUserTeam, $this->eStructureNetwork);

		$this->actAs($eUserTeam);

		$data = $this->executeView('groupe/'.$id.'/formations/encadrants', []);

		if($this->assertTrue($data instanceof \stdClass, 'l\'équipe du réseau ouvre sa liste') === FALSE) {
			return;
		}

		$this->assertFalse($data->withAccount, 'sans le compte des fiches');

		$this->actAs($this->eUserAdmin);

		if($this->assertTrue($this->eUserAdmin->isSuperAccount(), 'le décor a un administrateur de Ouvretaferme') === FALSE) {
			return;
		}

		$data = $this->executeView('groupe/'.$id.'/formations/encadrants', []);
		$this->assertTrue($data->withAccount, 'il lit le compte des fiches');

	}

	/**
	 * Un compte dont l'adresse n'est pas encore vérifiée, comme le crée une inscription qui attend
	 * la confirmation de son e-mail.
	 */
	private function createUnverified(string $email): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Formateur',
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser, verifiedByDefault: FALSE);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création du compte refusée : '.json_encode($fw->get())));

		return $this->getUser($eUser['id']);

	}

	private function createSupervisor(string $name, string $email): Supervisor {

		$result = $this->executePage('learning/supervisor:doCreate', [
			'community' => (string)$this->eStructureNetwork['id'],
			'name' => $name,
			'role' => 'formatrice',
			'description' => '',
			'email' => $email,
			'handicap' => '0',
			'contact' => '0'
		]);

		$this->assertEquals([\ReloadAction::class, NULL], $result, $name.' ajoutée au réseau');

		return Supervisor::model()
			->select(Supervisor::getSelection())
			->whereCommunity($this->eStructureNetwork)
			->whereName($name)
			->get();

	}

	private function updateEmail(Supervisor $eSupervisor, string $email): array {

		return $this->executePage('learning/supervisor:doUpdate', [
			'id' => (string)$eSupervisor['id'],
			'name' => $eSupervisor['name'],
			'role' => (string)$eSupervisor['role'],
			'description' => (string)$eSupervisor['description'],
			'email' => $email,
			'handicap' => $eSupervisor['handicap'] ? '1' : '0'
		]);

	}

	private function getUserId(Supervisor $eSupervisor): ?int {

		$eSupervisorRead = Supervisor::model()
			->select('user')
			->whereId($eSupervisor['id'])
			->get();

		return $eSupervisorRead['user']->empty() ? NULL : $eSupervisorRead['user']['id'];

	}

}
?>
