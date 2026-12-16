<?php
namespace work;

/**
 * Les actions principales mémorisées dans le processus (`ActionLib::getMainByStructure()`, `saveMain()`,
 * lues par les écrans dans `WorkSetting::getMainActions()`) sont rangées par structure.
 *
 * Cas vu : le mémo tenait une seule collection, celle de la première structure lue, et la rendait à toute
 * structure demandée ensuite dans le même processus. La pastille de semaine d'une culture prenait alors
 * la couleur du semis direct ou de la plantation d'une autre structure, et
 * `TaskLib::getMetadataForSequence()` écartait les interventions de l'autre.
 *
 * Décor : le semis direct de F1 repeint dans la transaction de la méthode, celui de F2 lu tel quel. Toute
 * structure reçoit le sien à sa création, de la couleur du référentiel. F2 se lit dans sa base, par
 * `StructureLib::runByStructures()`, comme toute lecture qui passe d'une structure à l'autre.
 *
 * Lancement : dev/test package=work file=ActionMainByStructure
 */
class ActionMainByStructureTest extends WorkFixtureTest {

	const COLOR = '#1a2b3c';

	private \structure\Structure $eStructureOther;

	public function setUp(): void {

		parent::setUp();

		$this->eStructureOther = new \structure\Structure(['id' => \structure\FixtureLib::F2]);

		WorkSetting::forgetMainActions();

	}

	public function tearDown(): void {

		WorkSetting::forgetMainActions();

		parent::tearDown();

	}

	/** Ce que `$read` rend, lu dans la base de F2. */
	private function runOther(\Closure $read): mixed {

		return \structure\StructureLib::runByStructures(new \Collection([$this->eStructureOther]), $read)[$this->eStructureOther['id']];

	}

	/** Repeint le semis direct de F1 et rend la couleur de celui de F2, `NULL` quand le décor manque. */
	private function paint(): ?string {

		$eAction = Action::model()
			->select(Action::getSelection())
			->whereStructure($this->eStructure)
			->whereFqn(ACTION_SEMIS_DIRECT)
			->get();

		$colorOther = $this->runOther(fn(\structure\Structure $eStructure) => Action::model()
			->whereStructure($eStructure)
			->whereFqn(ACTION_SEMIS_DIRECT)
			->getValue('color'));

		if(
			$this->assertDecorPresent($eAction->notEmpty(), 'un semis direct sur F1') === FALSE or
			$this->assertDecorPresent($colorOther !== NULL and $colorOther !== self::COLOR, 'un semis direct sur F2, d\'une autre couleur que '.self::COLOR) === FALSE
		) {
			return NULL;
		}

		$eAction['color'] = self::COLOR;

		ActionLib::update($eAction, ['color']);

		return $colorOther;

	}

	public function testEachStructureReadsItsOwn(): void {

		$colorOther = $this->paint();

		if($colorOther === NULL) {
			return;
		}

		$this->assertEquals(self::COLOR, ActionLib::getMainByStructure($this->eStructure)[ACTION_SEMIS_DIRECT]['color'], 'F1 lue en premier a sa couleur');
		$this->assertEquals($colorOther, $this->runOther(fn(\structure\Structure $eStructure) => ActionLib::getMainByStructure($eStructure))[ACTION_SEMIS_DIRECT]['color'], 'F2 lue ensuite, dans le même processus, a la sienne et non celle de F1');

		$this->assertEquals(self::COLOR, WorkSetting::getMainActions($this->eStructure)[ACTION_SEMIS_DIRECT]['color'], 'l\'écran de F1 lit la couleur de F1');
		$this->assertEquals($colorOther, WorkSetting::getMainActions($this->eStructureOther)[ACTION_SEMIS_DIRECT]['color'], 'l\'écran de F2 lit la couleur de F2');

	}

	public function testSaveMainIsKeptByStructure(): void {

		$colorOther = $this->paint();

		if($colorOther === NULL) {
			return;
		}

		// Comme la page du PDF du planning (`work/page/planning.p.php`) : toutes les actions, retenues ici
		ActionLib::saveMain($this->eStructure, ActionLib::getByStructure($this->eStructure, index: 'id'));

		$this->assertEquals(NULL, WorkSetting::getMainActions($this->eStructureOther), 'F2 n\'est pas lue tant qu\'on ne l\'a pas demandée');
		$this->assertEquals($colorOther, $this->runOther(fn(\structure\Structure $eStructure) => ActionLib::getMainByStructure($eStructure))[ACTION_SEMIS_DIRECT]['color'], 'F2 demandée après F1 a sa couleur');
		$this->assertEquals(self::COLOR, ActionLib::getMainByStructure($this->eStructure)[ACTION_SEMIS_DIRECT]['color'], 'F1 garde la sienne');

	}

	public function testSecondReadOfOneStructureIsMemoized(): void {

		$cAction = ActionLib::getMainByStructure($this->eStructure);

		$this->assertEquals(0, $this->countQueries(fn() => ActionLib::getMainByStructure($this->eStructure)), 'la même structure relue ne requête plus');
		$this->assertTrue($cAction === ActionLib::getMainByStructure($this->eStructure), 'et rend la même collection');

	}

}
?>
