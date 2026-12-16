<?php
namespace preaccounting;

/**
 * Un relevé bancaire traité met en file l'annonce de ses paiements à rapprocher, une fois : le calcul
 * suivant ne reprend que les relevés en attente, et un relevé déjà traité n'est plus rien pour lui.
 *
 * L'émission ne compte rien, c'est le traitement qui se tait quand il n'y a rien à rapprocher
 * (`NotificationLib::describe()`, éprouvé dans `base/notification/test/NotificationDescribe.t.php`).
 * La file vit dans la base commune, que la transaction d'`AccountingTest` couvre aussi : la tâche
 * disparaît avec le reste du décor.
 *
 * Lancement : dev/test package=preaccounting file=SuggestionNotification
 */
class SuggestionNotificationTest extends \bank\BankFixtureTest {

	private \Closure $enabledInitial;

	public function init(): void {

		parent::init();

		// Les suggestions lisent la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	public function setUp(): void {

		parent::setUp();

		$this->enabledInitial = \notification\NotificationSetting::$enabled;

		\notification\NotificationSetting::$enabled = fn(\structure\Structure $eStructure): bool => TRUE;

	}

	public function tearDown(): void {

		\notification\NotificationSetting::$enabled = $this->enabledInitial;

		parent::tearDown();

	}

	public function testATreatedImportIsAnnouncedOnce(): void {

		$eImport = $this->getImport();

		$this->assertEquals(0, $this->countTasks($eImport), 'un relevé encore en attente n\'est pas annoncé');

		SuggestionLib::calculateSuggestionsByStructure($this->eStructure, $eImport['id']);

		$this->assertEquals(1, $this->countTasks($eImport), 'le relevé traité est mis en file, sous sa structure');

		SuggestionLib::calculateSuggestionsByStructure($this->eStructure);

		$this->assertEquals(1, $this->countTasks($eImport), 'le calcul suivant ne reprend pas un relevé déjà traité');

	}

	private function countTasks(\bank\Import $eImport): int {

		return \queue\Task::model()
			->whereReference($this->eStructure['id'])
			->whereAction(\notification\NotificationLib::getAction(NotificationLib::SUGGESTION))
			->whereElement($eImport['id'])
			->count();

	}

}
?>
