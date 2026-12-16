<?php
namespace structure;

/**
 * Le propriétaire d'une ferme créée entre dans son équipe, après la création de la base de la
 * structure et hors de la transaction de `StructureLib::create()` : l'équipe se lit et s'écrit
 * dans cette base.
 *
 * `create()` crée une base `structure_<id>`, ce qu'aucune transaction n'annule : la ferme est
 * semée une fois dans `init()`, puis retrouvée par son nom, sur le modèle de
 * `ProducerType.t.php`. Le nom change avec le code qu'il prouve. Son propriétaire est fictif, en
 * example.org, pour qu'aucun compte réel ne reçoive une ferme de test.
 *
 * Tant que l'équipe vit dans la base commune, l'ancien ordre la posait aussi : le test ne départage
 * les deux qu'une fois l'équipe dans la base de la structure.
 *
 * Lancement : dev/test package=structure file=CreateOwner
 */
class CreateOwnerTest extends \Test {

	const NAME = 'zzTest propriétaire après la base';

	/** Un domaine réservé, où rien n'est jamais délivré. */
	const EMAIL_OWNER = 'zztest.proprietaire-base@example.org';

	/** La raison du refus, quand le semis n'a pas pu aller au bout */
	private ?string $seedFailure = NULL;

	private Structure $eStructure;

	private \user\User $eUserOwner;

	private \user\User $eUserInitial;

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// Une exception qui sort de init() interrompt le fichier sans bilan : elle se garde, et le
		// contrôle qui dépend du semis la rend en échec nommé.
		try {
			[$this->eStructure, $this->eUserOwner] = $this->seed();
			// L'équipe se lit dans la base de la ferme semée, ouverte ici hors de toute transaction.
			StructureLib::connectDatabase($this->eStructure);
		} catch(\Throwable $e) {
			$this->seedFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function finalize(): void {
		\user\ConnectionLib::setOnline($this->eUserInitial);
	}

	public function testOwnerIsTeammate(): void {

		if($this->seedFailure !== NULL) {
			$this->assertFail('semis de la ferme refusé : '.$this->seedFailure);
			return;
		}

		$this->assertTrue(\hr\TeammateLib::isTeammate($this->eStructure, $this->eUserOwner), 'le propriétaire est dans l\'équipe');

		$cPresence = \hr\PresenceLib::getByUser($this->eStructure, $this->eUserOwner);

		$this->assertEquals(1, $cPresence->count(), 'une période');
		$this->assertEquals(NULL, $cPresence->first()['to'], 'sans fin');

		$this->assertTrue(MemberLib::getTeamByStructure($this->eStructure, 'user')->offsetExists($this->eUserOwner['id']), 'et la page Équipe le montre');

	}

	/**
	 * Rejoue `ModulePage::doCreate()` : `getPropertiesCreate()`, `build()`, `validate()`, `create()`.
	 * La ferme se retrouve ensuite par son nom.
	 */
	private function seed(): array {

		$eUser = $this->seedOwner();

		$eStructure = Structure::model()
			->select(['id', 'type', 'version', 'producerType', 'status'])
			->whereName(self::NAME)
			->get();

		if($eStructure->notEmpty()) {
			return [$eStructure, $eUser];
		}

		\user\ConnectionLib::setOnline($eUser);

		$eStructure = new Structure([
			'type' => Structure::PRODUCER,
			'owner' => $eUser,
		]);

		$fw = new \FailWatch();

		$eStructure->build(StructureLib::getPropertiesCreate()($eStructure), [
			'name' => self::NAME,
			'isLegal' => 0,
			'legalEmail' => self::EMAIL_OWNER,
			'legalCountry' => \user\UserSetting::FR,
			'startedAt' => \Clock::year(),
			'organic' => Structure::NO,
			'qualities' => [],
			'producerType' => Structure::REAL
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('construction refusée : '.json_encode($fw->get())));

		StructureLib::create($eStructure);

		return [StructureLib::getById($eStructure['id'], ['id', 'type', 'version', 'producerType', 'status']), $eUser];

	}

	private function seedOwner(): \user\User {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_OWNER)
			->get();

		if($eUser->notEmpty()) {
			return $eUser;
		}

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Propriétaire',
			'email' => self::EMAIL_OWNER,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		// Sans `build()`, qui vérifierait ce qu'un formulaire d'inscription poste : aucun ne le poste ici, le
		// test fabrique un compte fictif dont il veut exactement les valeurs.
		\user\UserLib::create($eUser);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création du propriétaire fictif refusée : '.json_encode($fw->get())));

		return \user\UserLib::getById($eUser['id'], \user\User::getSelection());

	}

}
?>
