<?php
namespace plant;

/**
 * La vignette d'une espèce, déposée depuis l'écran (`media\PlantVignetteLib`), et son ménage.
 *
 * Une espèce se retrouve dans la base de sa structure : l'envoi poste la structure avec l'id
 * (`MediaUi::getCamera()` pose `data-structure`), le droit se juge sur elle avant d'ouvrir sa base, et
 * une espèce d'une autre structure n'est pas trouvée. Le ménage lit les vignettes structure par
 * structure : une vignette utilisée repasse ACTIVE, une orpheline reste SEARCHING.
 *
 * Décor : une espèce de F1 et une de F2, posées dans la transaction, et le compte administrateur de F1.
 *
 * Lancement : dev/test package=plant file=PlantVignette
 */
class PlantVignetteTest extends PlantFixtureTest {

	const EMAIL_ADMIN = 'decor.f1.admin@example.org';

	const HASH_USED = 'zztestplantvignetteu';
	const HASH_ORPHAN = 'zztestplantvignetteo';

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

	}

	public function tearDown(): void {

		$_POST = [];

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	private function connectAdmin(): bool {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_ADMIN)
			->get();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::EMAIL_ADMIN.' du décor') === FALSE) {
			return FALSE;
		}

		\user\ConnectionLib::setOnline($eUser);

		return TRUE;

	}

	private function createPlantIn(\structure\Structure $eStructure): Plant {

		$ePlant = new Plant([
			'name' => 'Espèce vignette '.uniqid(),
			'structure' => $eStructure,
			'cycle' => Plant::ANNUAL,
		]);

		PlantLib::create($ePlant);

		return $ePlant;

	}

	public function testOwnPlantIsFound(): void {

		if($this->connectAdmin() === FALSE) {
			return;
		}

		$ePlant = $this->createPlantIn($this->eStructure);

		$_POST = ['id' => $ePlant['id'], 'structure' => $this->eStructure['id']];

		$this->assertTrue(new \media\PlantVignetteLib()->buildElement()->is($ePlant), 'l\'espèce de la structure postée est trouvée');
		$this->assertTrue(\structure\Structure::isConnected($this->eStructure), 'la base de la structure postée est ouverte');

	}

	public function testPlantOfAnotherStructureIsNotFound(): void {

		if($this->connectAdmin() === FALSE) {
			return;
		}

		$ePlantOther = $this->createPlantIn(new \structure\Structure(['id' => \structure\FixtureLib::F2]));

		$_POST = ['id' => $ePlantOther['id'], 'structure' => $this->eStructure['id']];

		try {
			new \media\PlantVignetteLib()->buildElement();
			$this->assertFail('une espèce de F2 postée avec F1 est refusée');
		} catch(\NotExistsAction) {
			$this->assertPass();
		}

	}

	public function testStructureOfAnotherIsRefused(): void {

		if($this->connectAdmin() === FALSE) {
			return;
		}

		$ePlantOther = $this->createPlantIn(new \structure\Structure(['id' => \structure\FixtureLib::F2]));

		$_POST = ['id' => $ePlantOther['id'], 'structure' => \structure\FixtureLib::F2];

		try {
			new \media\PlantVignetteLib()->buildElement();
			$this->assertFail('une structure que le compte ne gère pas est refusée');
		} catch(\NotAllowedAction) {
			$this->assertPass();
		}

		$this->assertTrue(\structure\Structure::isConnected($this->eStructure), 'sa base n\'a pas été ouverte');

	}

	public function testMissingStructureIsRefused(): void {

		if($this->connectAdmin() === FALSE) {
			return;
		}

		$ePlant = $this->createPlantIn($this->eStructure);

		$_POST = ['id' => $ePlant['id']];

		try {
			new \media\PlantVignetteLib()->buildElement();
			$this->assertFail('un envoi sans structure est refusé');
		} catch(\NotExistsAction) {
			$this->assertPass();
		}

	}

	public function testCleanKeepsUsedVignette(): void {

		$ePlant = $this->createPlantIn($this->eStructure);

		// Ni build() ni le Lib : la vignette se pose par le dépôt d'une image, que le test remplace par
		// un hash qu'il connaît, sans fichier derrière.
		Plant::model()->update($ePlant, ['vignette' => self::HASH_USED]);

		foreach([self::HASH_USED, self::HASH_ORPHAN] as $hash) {
			// Une ligne de média sans fichier, dans l'état où le ménage la cherche : rien ne la produit autrement.
			$eMedia = new \media\Media([
				'type' => 'plant-vignette',
				'hash' => $hash,
				'status' => \media\Media::SEARCHING,
			]);

			\media\Media::model()->insert($eMedia);
		}

		$this->assertTrue(new \media\PlantVignetteLib()->clean(), 'le ménage va au bout');

		$statuses = \media\Media::model()
			->select(['hash', 'status'])
			->whereType('plant-vignette')
			->whereHash('IN', [self::HASH_USED, self::HASH_ORPHAN])
			->getCollection(index: 'hash');

		$this->assertEquals(\media\Media::ACTIVE, $statuses[self::HASH_USED]['status'], 'la vignette d\'une espèce repasse ACTIVE');
		$this->assertEquals(\media\Media::SEARCHING, $statuses[self::HASH_ORPHAN]['status'], 'l\'orpheline reste SEARCHING');
		$this->assertTrue(\structure\Structure::isConnected($this->eStructure), 'la structure du test reste connectée');

	}

}
?>
