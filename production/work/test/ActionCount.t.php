<?php
namespace work;

/**
 * Les compteurs des onglets d'actions (`ActionLib::countByStructure()`) : un entier par statut, 0 compris. Un SUM()
 * sur aucune ligne vaut NULL, que la garde `=== 0` de `work/action:manage` laissait passer : sur une structure sans
 * action, `?status=inactive` ouvrait la liste des actions désactivées au lieu de renvoyer vers la liste active.
 *
 * La route s'exécute pour de vrai (`\Page::execute`), sous l'administrateur du décor de F1.
 *
 * Décor : les actions de F1 retirées, puis une action active et une désactivée posées, dans la transaction de la
 * méthode, que le `tearDown()` rend.
 *
 * Lancement : dev/test package=work file=ActionCount
 */
class ActionCountTest extends WorkFixtureTest {

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

	}

	/** L'utilisateur connecté est une propriété de processus, que le rollback n'annule pas. */
	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	private function deleteActions(): void {

		// Effacement de masse dans la transaction de la méthode : ActionLib::delete() refuse une action protégée, ou
		// employée par une intervention ou un itinéraire, et le décor veut F1 sans aucune action
		Action::model()
			->whereStructure($this->eStructure)
			->delete();

	}

	public function testWithoutAction(): void {

		$this->deleteActions();

		$this->assertEquals([Action::ACTIVE => 0, Action::INACTIVE => 0], ActionLib::countByStructure($this->eStructure), 'une structure sans action compte 0 à chaque statut, en entier');

		$this->assertEquals('/work/action:manage?structure='.$this->eStructure['id'], $this->executeManage(), 'la liste des actions désactivées d\'une structure sans action renvoie vers la liste active');

	}

	public function testWithActions(): void {

		$this->deleteActions();

		$this->createAction();
		$eActionInactive = $this->createAction();

		// Le statut seul, sans build() : le décor veut exactement une action désactivée, que doUpdateStatus poserait
		// après les gardes de droit, hors du sujet du test
		Action::model()->update($eActionInactive, ['status' => Action::INACTIVE]);

		$this->assertEquals([Action::ACTIVE => 1, Action::INACTIVE => 1], ActionLib::countByStructure($this->eStructure), 'une action active et une désactivée comptent 1 chacune, en entier');

		$this->assertEquals(\ViewAction::class, $this->executeManage(), 'la liste des actions désactivées s\'ouvre quand la structure en a une');

	}

	/**
	 * Exécute `work/action:manage?status=inactive` comme le navigateur l'appelle, et rend l'adresse d'une redirection,
	 * ou la classe de ce que la route lève d'autre.
	 */
	private function executeManage(): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		// StructureLib::load() lit REQUEST('structure'), la page lit GET('status')
		$request = ['structure' => (string)$this->eStructure['id'], 'status' => Action::INACTIVE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'work/action:manage'), new \stdClass());
			return 'aucune action';
		} catch(\RedirectAction $action) {
			return new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action);
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			ob_end_clean();
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
