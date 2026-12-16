<?php
namespace structure;

/**
 * Une structure créée porte son dessin dès `StructureLib::create()`. Seul un groupe le montre : un
 * producteur naît sans production, donc avec le défaut de la colonne.
 *
 * `create()` crée une base `structure_<id>`, ce qu'aucune transaction n'annule : la boutique est
 * semée une fois dans `init()`, puis retrouvée par son nom, sur le modèle de `CreateOwner.t.php`.
 * Le nom change avec le code qu'il prouve. Le dessin se juge au lancement qui sème, sur l'élément
 * que `create()` rend et sur la ligne écrite ; les lancements suivants ne relisent que la ligne.
 *
 * Lancement : dev/test package=structure file=StructureDefaultLogoCreate
 */
class StructureDefaultLogoCreateTest extends \Test {

	const NAME = 'zzTest dessin posé à la création';

	/** Un domaine réservé, où rien n'est jamais délivré. */
	const EMAIL_OWNER = 'zztest.dessin-creation@example.org';

	/** La raison du refus, quand le semis n'a pas pu aller au bout */
	private ?string $seedFailure = NULL;

	private Structure $eStructure;

	/** Le dessin posé sur l'élément au sortir de `create()`, au lancement qui a semé */
	private ?string $defaultLogoAfterCreate = NULL;

	private \user\User $eUserInitial;

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// Une exception qui sort de init() interrompt le fichier sans bilan : elle se garde, et le
		// contrôle qui dépend du semis la rend en échec nommé.
		try {
			$this->eStructure = StructureLib::keepConnection(fn() => $this->seed());
		} catch(\Throwable $e) {
			$this->seedFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function finalize(): void {
		\user\ConnectionLib::setOnline($this->eUserInitial);
	}

	public function testCreatedShopIsDrawnAsShop(): void {

		if($this->seedFailure !== NULL) {
			$this->assertFail('semis de la boutique refusé : '.$this->seedFailure);
			return;
		}

		$this->assertEquals(Structure::SHOP, $this->eStructure['defaultLogo'], 'la boutique créée porte le dessin de son type');

		if($this->defaultLogoAfterCreate !== NULL) {
			$this->assertEquals(Structure::SHOP, $this->defaultLogoAfterCreate, 'et l\'élément créé le porte aussi');
		}

	}

	/**
	 * Rejoue `ModulePage::doCreate()` : `getPropertiesCreate()`, `build()`, `validate()`, `create()`.
	 * La boutique se retrouve ensuite par son nom.
	 */
	private function seed(): Structure {

		$eUser = $this->seedOwner();

		$eStructure = Structure::model()
			->select(['id', 'type', 'defaultLogo'])
			->whereName(self::NAME)
			->get();

		if($eStructure->notEmpty()) {
			return $eStructure;
		}

		\user\ConnectionLib::setOnline($eUser);

		$eStructure = new Structure([
			'type' => Structure::SHOP,
			'owner' => $eUser,
		]);

		$fw = new \FailWatch();

		$eStructure->build(StructureLib::getPropertiesCreate()($eStructure), [
			'name' => self::NAME,
			'isLegal' => 0,
			'legalEmail' => self::EMAIL_OWNER,
			'legalCountry' => \user\UserSetting::FR
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('construction refusée : '.json_encode($fw->get())));

		StructureLib::create($eStructure);

		$this->defaultLogoAfterCreate = $eStructure['defaultLogo'];

		return StructureLib::getById($eStructure['id'], ['id', 'type', 'defaultLogo']);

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
			'lastName' => 'Dessin',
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
