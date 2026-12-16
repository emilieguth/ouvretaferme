<?php
namespace company;

/**
 * Le registre des justificatifs du parc (`ProofRegisterLib`) : ce que la lecture y recopie, ce que la
 * passe y tient à jour, ce que la fiche de l'administration en lit, et les nombres de l'écran.
 *
 * Ce que la lecture y recopie s'éprouve avec elle, dans ses cas fermés : aucun cas d'ici ne
 * lit une pièce. Le registre vit en base commune, sur la connexion de la transaction du test, qui l'annule
 * avec le reste.
 *
 * Lancement : dev/test package=company file=ProofRegister
 */
class ProofRegisterTest extends \proof\ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);

	}

	public function testAProofGoneFromItsBaseIsDeleted(): void {

		$eProof = $this->depositOk();

		ProofRegisterLib::synchronizeStructure($this->eStructure, $eProof['id']);

		$this->assertEquals(ProofRegister::ACTIVE, $this->getRegister($eProof)['status'], 'la ligne est active');

		// La purge d'un justificatif passe par sa corbeille et dure un an : le test retire la ligne de la
		// base sans elle, ce qui est l'état que la passe constate après la purge
		\proof\File::model()->whereProof($eProof)->delete();
		\proof\Proof::model()->delete($eProof);

		ProofRegisterLib::synchronizeStructure($this->eStructure);

		$eProofRegister = $this->getRegister($eProof);

		$this->assertEquals(ProofRegister::DELETED, $eProofRegister['status'], 'la ligne passe supprimée');
		$this->assertEquals(ProofRegister::DELETED, $eProofRegister['outcome'], 'et c\'est ce qui en est fait');
		$this->assertEquals(self::DATE, $eProofRegister['deletedAt'], 'datée de la passe');

	}

	public function testABaseThatCannotBeReadIsNotOpened(): void {

		$bases = \structure\StructureLib::getDatabasesWithTable('proof');

		$this->assertTrue(ProofRegisterLib::connect($this->eStructure, $bases), 'la base du décor se lit');

		$eStructureMissing = new \structure\Structure([
			'id' => $this->eStructure['id'],
			'version' => $this->eStructure['version'],
		]);

		$this->assertFalse(ProofRegisterLib::connect($eStructureMissing, []), 'une base absente ne s\'ouvre pas');

		$eStructureLate = new \structure\Structure([
			'id' => $this->eStructure['id'],
			'version' => ProofRegisterLib::MIGRATION * 10 - 1,
		]);

		$this->assertFalse(ProofRegisterLib::connect($eStructureLate, $bases), 'une base en retard sur ce que lit le registre ne se migre pas pour être lue');

		// La structure du décor elle-même : l'ouverture la pose comme connectée pour la suite du test
		$eStructureLateElsewhere = clone $this->eStructure;
		$eStructureLateElsewhere['version'] = ProofRegisterLib::MIGRATION * 10;

		$this->assertTrue(ProofRegisterLib::connect($eStructureLateElsewhere, $bases), 'une base en retard sur une autre table se lit');

	}

	public function testTheFirstPassDatesADeletionByItsDate(): void {

		$this->setClock('2026-10-14 09:00:00');

		$eProof = $this->depositOk();

		\proof\ProofLib::delete($eProof);

		$this->setClock('2026-10-15 11:00:00');

		ProofRegisterLib::synchronizeStructure($this->eStructure, $eProof['id']);

		$eProofRegister = $this->getRegister($eProof);

		$this->assertEquals(ProofRegister::DELETED, $eProofRegister['outcome'], 'mis à la corbeille avant la première passe');
		$this->assertEquals('2026-10-14 09:00:00', $eProofRegister['outcomeAt'], 'daté par sa mise à la corbeille, pas par la passe');
		$this->assertEquals(NULL, $eProofRegister['attachedAt'], 'jamais rattaché');

	}

	public function testAnOutcomeChangedBetweenTwoPassesIsDated(): void {

		$eProof = $this->depositOk();

		ProofRegisterLib::synchronizeStructure($this->eStructure, $eProof['id']);

		$this->setClock('2026-10-15 11:00:00');

		\proof\ProofLib::delete($eProof);

		ProofRegisterLib::synchronizeStructure($this->eStructure, $eProof['id']);

		$eProofRegister = $this->getRegister($eProof);

		$this->assertEquals(ProofRegister::DELETED, $eProofRegister['outcome'], 'mis à la corbeille entre deux passes');
		$this->assertEquals('2026-10-15 11:00:00', $eProofRegister['outcomeAt'], 'daté par la passe qui le voit');

	}

	public function testTheAttachmentIsDatedByItsLink(): void {

		$eProof = $this->depositOk();

		$this->setClock('2026-10-15 10:30:00');

		$hash = $this->createOperationGroup(16.88, 'Graines');
		$this->attachOperation($eProof, $hash)->validate();

		$this->setClock('2026-10-15 12:00:00');

		ProofRegisterLib::synchronizeStructure($this->eStructure, $eProof['id']);

		$eProofRegister = $this->getRegister($eProof);

		$this->assertEquals(ProofRegister::OPERATION, $eProofRegister['outcome'], 'rattaché à une écriture');
		$this->assertEquals('2026-10-15 10:30:00', $eProofRegister['attachedAt'], 'à la date du lien, pas à celle de la passe');
		$this->assertEquals('2026-10-15 10:30:00', $eProofRegister['outcomeAt'], 'le sort à la même date');

	}

	public function testNoLaterMigrationChangesWhatTheRegisterReads(): void {

		$modules = [
			\proof\Proof::class, \proof\File::class, \proof\Cashflow::class, \proof\Cash::class, \proof\Operation::class, \proof\Suggestion::class, \proof\Asset::class,
			\bank\Cashflow::class, \cash\Cash::class, \journal\Operation::class, \thirdParty\ThirdParty::class,
		];

		$checked = 0;

		foreach(new \ReflectionClass(\data\MigrateLib::class)->getMethods() as $method) {

			if(
				preg_match('/^do([0-9]+)$/', $method->getName(), $match) === 0 or
				(int)$match[1] <= ProofRegisterLib::MIGRATION
			) {
				continue;
			}

			$lines = file($method->getFileName());
			$source = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

			foreach($modules as $module) {

				$table = $module::model()->getTable();

				$changes = (
					str_contains($source, "ModuleAdministration('".$module."')") or
					(str_contains($source, "'".$table."'") and str_contains($source, 'ALTER TABLE'))
				);

				$this->assertFalse($changes, $method->getName().' change `'.$table.'` : monter ProofRegisterLib::MIGRATION jusqu\'à lui');

			}

			$checked++;

		}

		// Les doNN jusqu'au plancher ont quitté MigrateLib, une garde plus basse ne lit que ceux qui restent
		$this->assertEquals(\data\MigrateLib::VERSION - max(ProofRegisterLib::MIGRATION, \data\MigrateLib::FLOOR), $checked, 'chaque doNN au-dessus de la garde est lu');

	}

	public function testATestStructureIsExcluded(): void {

		foreach([
			\structure\Structure::TEST => TRUE,
			\structure\Structure::TRAINING => TRUE,
			\structure\Structure::SCHOOL => TRUE,
			\structure\Structure::LEARNER => TRUE,
			\structure\Structure::REAL => FALSE,
			\structure\Structure::INSTALLATION => FALSE,
		] as $producerType => $excluded) {

			// Une structure qui n'est ni du décor ni des captures : seul son type décide
			$eStructure = new \structure\Structure(['id' => 1, 'producerType' => $producerType]);

			$this->assertEquals($excluded, CompanyLib::isExcludedFromRegister($eStructure), $producerType);

		}

	}

	public function testADeletedLineIsPurgedAfterTwelveMonths(): void {

		$eProofRegisterOld = $this->getRegisterDeleted('2025-10-14 10:00:00');
		$eProofRegisterRecent = $this->getRegisterDeleted('2025-10-16 10:00:00');

		new \ReflectionMethod(ProofRegisterLib::class, 'purge')->invoke(NULL);

		$this->assertFalse(ProofRegister::model()->whereId($eProofRegisterOld['id'])->exists(), 'supprimé depuis douze mois et un jour, il s\'en va');
		$this->assertTrue(ProofRegister::model()->whereId($eProofRegisterRecent['id'])->exists(), 'depuis douze mois moins un jour, il reste');

	}

	public function testAStructureOutOfThePopulationLosesItsLines(): void {

		$eProof = $this->depositOk();

		ProofRegisterLib::synchronizeStructure($this->eStructure, $eProof['id']);

		$method = new \ReflectionMethod(ProofRegisterLib::class, 'deleteOutside');

		$method->invoke(NULL, []);

		$this->assertTrue($this->getRegister($eProof)->notEmpty(), 'une population vide ne supprime rien');

		// Toutes les structures du registre sauf celle du décor, pour que la suppression ne porte que sur elle,
		// et une autre structure en plus : sur une base où le registre ne porte que le décor, la population
		// serait vide, et une population vide ne supprime rien
		$structureIds = ProofRegister::model()
			->whereStructure('!=', $this->eStructure)
			->getColumn('structure')
			->getIds();

		$structureIds[] = $this->eStructure['id'] + 1;

		$method->invoke(NULL, $structureIds);

		$this->assertTrue($this->getRegister($eProof)->empty(), 'une structure sortie de la population perd ses lignes');

	}

	/**
	 * Une ligne supprimée à la date dite. L'écriture directe pose un état que seule une passe des mois plus
	 * tôt aurait laissé : `ProofRegisterLib::write()` date toujours de maintenant.
	 */
	private function getRegisterDeleted(string $deletedAt): ProofRegister {

		$eProof = $this->depositOk();

		ProofRegisterLib::synchronizeStructure($this->eStructure, $eProof['id']);

		$eProofRegister = $this->getRegister($eProof);

		ProofRegister::model()->update($eProofRegister, [
			'status' => ProofRegister::DELETED,
			'deletedAt' => $deletedAt,
		]);

		return $eProofRegister;

	}

	private function getRegister(\proof\Proof $eProof): ProofRegister {

		return ProofRegister::model()
			->select(ProofRegister::getSelection())
			->whereStructure($this->eStructure)
			->whereProof($eProof['id'])
			->get();

	}

}
?>
