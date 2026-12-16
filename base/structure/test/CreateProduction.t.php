<?php
namespace structure;

/**
 * Une ferme créée reçoit ses interventions et ses espèces après la création de la base de la
 * structure, hors de la transaction de `StructureLib::create()` : elles se liront et s'écriront dans
 * cette base.
 *
 * `create()` crée une base `structure_<id>`, ce qu'aucune transaction n'annule : la ferme est
 * semée une fois dans `init()`, puis retrouvée par son nom, sur le modèle de `CreateOwner.t.php`.
 * Le lancement qui sème vérifie aussi que la ferme neuve est connectée, packages de structure
 * compris, au sortir de `create()` : c'est l'état dans lequel `createProduction()` écrit, et celui
 * dans lequel `DuplicateLib::duplicate()` appelle `placeDefaults()` après un `create()` sans défauts.
 * Une seconde ferme rejoue ce chemin de duplication.
 *
 * Tant que les espèces vivent dans la base commune, l'ancien ordre les posait aussi : le test ne
 * départage les deux qu'une fois les espèces dans la base de la structure.
 *
 * Lancement : dev/test package=structure file=CreateProduction
 */
class CreateProductionTest extends \Test {

	const NAME = 'zzTest espèces après la base';

	const NAME_DUPLICATION = 'zzTest duplication après la base';

	const NAME_OWNED_IDS = 'zzTest numéros au-dessus du référentiel';

	/** Un domaine réservé, où rien n'est jamais délivré. */
	const EMAIL_OWNER = 'zztest.especes-base@example.org';

	/** La raison du refus, quand le semis n'a pas pu aller au bout */
	private ?string $seedFailure = NULL;

	/** Par nom de ferme, ce que valait la connexion au sortir de `create()`, au lancement qui l'a semée */
	private array $connectedAfterCreate = [];

	private Structure $eStructure;

	private Structure $eStructureDuplication;

	private Structure $eStructureOwnedIds;

	private \user\User $eUserInitial;

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// Une exception qui sort de init() interrompt le fichier sans bilan : elle se garde, et le
		// contrôle qui dépend du semis la rend en échec nommé.
		try {
			$this->eStructure = StructureLib::keepConnection(fn() => $this->seed(self::NAME, TRUE));
			$this->eStructureDuplication = StructureLib::keepConnection(fn() => $this->seed(self::NAME_DUPLICATION, FALSE));
			$this->eStructureOwnedIds = StructureLib::keepConnection(fn() => $this->seed(self::NAME_OWNED_IDS, TRUE));
		} catch(\Throwable $e) {
			$this->seedFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function finalize(): void {
		\user\ConnectionLib::setOnline($this->eUserInitial);
	}

	public function testDefaultsAreCopied(): void {

		if($this->seedFailure !== NULL) {
			$this->assertFail('semis de la ferme refusé : '.$this->seedFailure);
			return;
		}

		// Les espèces, les interventions et leurs catégories vivent dans la base de la ferme
		StructureLib::connectDatabase($this->eStructure, migrate: FALSE);

		$this->assertEquals(
			\reference\Plant::model()->count(),
			\plant\Plant::model()->whereStructure($this->eStructure)->whereReference('!=', NULL)->count(),
			'une espèce par espèce de référence'
		);

		$this->assertEquals(
			\reference\WorkActionLib::getAll()->count(),
			\work\Action::model()->whereStructure($this->eStructure)->count(),
			'une intervention par intervention de référence'
		);

		$this->assertTrue(\work\Category::model()->whereStructure($this->eStructure)->count() > 0, 'et leurs catégories');

		$this->assertConnectedAfterCreate(self::NAME);

	}

	public function testDuplicationDefaultsAreCopied(): void {

		if($this->seedFailure !== NULL) {
			$this->assertFail('semis de la ferme refusé : '.$this->seedFailure);
			return;
		}

		// Les interventions vivent dans la base de la ferme
		StructureLib::connectDatabase($this->eStructureDuplication, migrate: FALSE);

		$this->assertEquals(
			\reference\WorkActionLib::getAll()->count(),
			\work\Action::model()->whereStructure($this->eStructureDuplication)->count(),
			'placeDefaults() pose une intervention par intervention de référence'
		);

		$this->assertConnectedAfterCreate(self::NAME_DUPLICATION);

	}

	/**
	 * Un lecteur qui prend un même numéro dans le référentiel ou dans la base de la structure ne doit
	 * jamais pouvoir confondre les deux. Les variétés réservées gardent leur numéro, le même partout.
	 */
	public function testNewBaseNumbersAboveReference(): void {

		if($this->seedFailure !== NULL) {
			$this->assertFail('semis de la ferme refusé : '.$this->seedFailure);
			return;
		}

		StructureLib::connectDatabase($this->eStructureOwnedIds, migrate: FALSE);

		$this->assertTrue(\plant\Plant::model()->whereStructure($this->eStructureOwnedIds)->count() > 0, 'la ferme a ses espèces');
		$this->assertEquals(0, \plant\Plant::model()->whereId('<', \reference\PlantLib::ID_FLOOR_OWNED)->count(), 'aucune espèce sous le plancher');

		$this->assertEquals(
			0,
			\plant\Variety::model()
				->whereId('<', \reference\PlantLib::ID_FLOOR_OWNED)
				->whereId('NOT IN', [\plant\PlantSetting::VARIETY_MIX, \plant\PlantSetting::VARIETY_UNKNOWN])
				->count(),
			'aucune variété sous le plancher'
		);

		// Sans `build()` : seul le numéro attribué par la base est éprouvé, sur une ligne que rien d'autre ne lit.
		$eVariety = new \plant\Variety([
			'name' => 'Variété de contrôle '.uniqid(),
			'plant' => \plant\Plant::model()->select('id')->whereStructure($this->eStructureOwnedIds)->get(),
			'structure' => $this->eStructureOwnedIds,
			'createdBy' => $this->eUserInitial,
		]);

		\plant\Variety::model()->insert($eVariety);

		$this->assertTrue($eVariety['id'] >= \reference\PlantLib::ID_FLOOR_OWNED, 'une variété créée prend son numéro au-dessus du référentiel');

		\plant\Variety::model()->delete($eVariety);

	}

	private function assertConnectedAfterCreate(string $name): void {

		if(array_key_exists($name, $this->connectedAfterCreate) === FALSE) {
			return;
		}

		[$connected, $databases] = $this->connectedAfterCreate[$name];

		$this->assertTrue($connected, $name.' : la ferme neuve est la structure connectée au sortir de create()');
		$this->assertEquals([], $databases, $name.' : chaque package de structure écrit dans sa base');

	}

	/**
	 * Rejoue `ModulePage::doCreate()` : `getPropertiesCreate()`, `build()`, `validate()`, `create()`.
	 * La ferme se retrouve ensuite par son nom.
	 */
	private function seed(string $name, bool $withDefaults): Structure {

		$eUser = $this->seedOwner();

		$eStructure = Structure::model()
			->select(['id', 'type', 'version'])
			->whereName($name)
			->get();

		if($eStructure->notEmpty()) {
			return $eStructure;
		}

		\user\ConnectionLib::setOnline($eUser);

		$eStructure = new Structure([
			'type' => Structure::PRODUCER,
			'owner' => $eUser,
		]);

		$fw = new \FailWatch();

		$eStructure->build(StructureLib::getPropertiesCreate()($eStructure), [
			'name' => $name,
			'isLegal' => 0,
			'legalEmail' => self::EMAIL_OWNER,
			'legalCountry' => \user\UserSetting::FR,
			'startedAt' => \Clock::year(),
			'organic' => Structure::NO,
			'qualities' => [],
			'producerType' => Structure::REAL
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('construction refusée : '.json_encode($fw->get())));

		StructureLib::create($eStructure, withDefaults: $withDefaults);

		$base = StructureSetting::getDatabaseName($eStructure);

		$this->connectedAfterCreate[$name] = [
			Structure::isConnected($eStructure),
			array_keys(array_filter(
				array_intersect_key(\Database::getPackages(), array_flip(StructureSetting::getPackages())),
				fn(string $packageBase) => $packageBase !== $base
			))
		];

		// Le chemin de DuplicateLib::duplicate(), sans la copie : les interventions par défaut d'une
		// ferme dont la production ne se copie pas.
		if($withDefaults === FALSE) {
			DuplicateLib::placeDefaults($eStructure, FALSE, TRUE);
		}

		return StructureLib::getById($eStructure['id'], ['id', 'type', 'version']);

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
			'lastName' => 'Espèces',
			'email' => self::EMAIL_OWNER,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		// Sans `build()`, qui vérifierait ce qu'un formulaire d'inscription poste : aucun ne le poste ici, le
		// test fabrique un compte fictif dont il veut exactement les valeurs.
		\user\UserLib::create($eUser);

		return \user\UserLib::getById($eUser['id'], \user\User::getSelection());

	}

}
?>
