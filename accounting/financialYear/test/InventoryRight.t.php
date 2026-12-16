<?php
namespace financialYear;

/**
 * Qui peut écrire une ligne d'inventaire. Supprimer une ligne efface ses écritures de stock
 * (`InventoryLib::delete()`), donc le droit est celui d'écrire en comptabilité, et non celui de la
 * consulter. Le refus se lit par le droit (`canDelete()`), sans dépendre de l'état de l'exercice
 * (`acceptInventory()`), dont la règle peut changer sans que personne ne pense au rôle.
 *
 * Le rôle se pose sur le membre que `MemberLib` a mémoïsé, comme `ReviewTest` : rien n'est écrit dans
 * les rôles. La ligne supprimée par la page se pose dans la transaction du test.
 *
 * Lancement : dev/test package=financialYear file=InventoryRight
 */
class InventoryRightTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F8;

	private \user\User $eUserInitial;
	private \structure\Structure $eStructureInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->eStructureInitial = \structure\Structure::getConnected();

		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail('decor.c.admin@example.org')->get());
		\structure\Structure::setConnected(\structure\StructureLib::getById(static::STRUCTURE));

		// L'inventaire se saisit sur un exercice terminé et encore ouvert (`acceptInventory()`) : celui de 2026 sur F8.
		$this->setClock('2027-02-15 12:00:00');

	}

	public function tearDown(): void {

		\structure\MemberLib::clearCache();
		\structure\Structure::setConnected($this->eStructureInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);
		FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		parent::tearDown();

	}

	private function connectAs(string $accounting): void {

		\structure\MemberLib::clearCache();
		\structure\MemberLib::getOnline()[static::STRUCTURE]['role'] = new \structure\Role([
			'admin' => FALSE,
			'accounting' => $accounting,
			'accountingAnalyze' => FALSE,
			'selling' => FALSE,
			'planning' => \structure\Role::DENIED,
			'productionAnalyze' => FALSE,
			'productionObserve' => FALSE,
			'commercialisationAnalyze' => FALSE,
		]);

	}

	private function getFinancialYear(): FinancialYear {

		$eFinancialYear = FinancialYearLib::getOpenFinancialYears()->find(fn($e) => $e->acceptInventory(), limit: 1, default: new FinancialYear());

		if($this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice ouvert à l\'inventaire au 15/02/2027 sur la structure de décor F8') === FALSE) {
			return new FinancialYear();
		}

		return $eFinancialYear;

	}

	/** Une ligne d'inventaire enregistrée par le Lib, avec ses écritures, sur le premier compte de stock qu'on peut ajouter. */
	private function createInventory(FinancialYear $eFinancialYear): Inventory {

		$eStructure = \structure\Structure::getConnected();

		$accountLabel = array_key_first(InventoryLib::getAddableAccounts($eStructure, $eFinancialYear, InventoryLib::getLines($eStructure, $eFinancialYear)));

		$cInventory = new \Collection();
		$cInventory[$accountLabel] = new Inventory([
			'financialYear' => $eFinancialYear,
			'accountLabel' => $accountLabel,
			'value' => 750.0,
		]);

		InventoryLib::record($eStructure, $eFinancialYear, $cInventory);

		return InventoryLib::getByFinancialYear($eFinancialYear)[$accountLabel];

	}

	private function executePage(string $page, string $action, array $input): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		$input = array_map(strval(...), $input);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input + ['structure' => (string)static::STRUCTURE]];

		ob_start();

		try {
			\Page::execute([['financialYear/'.$page, $action, [], NULL]], new \stdClass());
			return \ViewAction::class;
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

	public function testOnlyFullAccountingWrites(): void {

		$eFinancialYear = $this->getFinancialYear();

		if($eFinancialYear->empty()) {
			return;
		}

		$eInventory = new Inventory(['financialYear' => $eFinancialYear]);

		$this->connectAs(\structure\Role::FULL);
		$this->assertTrue($eInventory->canRead(), 'le comptable lit l\'inventaire');
		$this->assertTrue($eInventory->canDelete(), 'en retire une ligne');
		$this->assertTrue($eInventory->canUpdate(), 'la modifie');
		$this->assertTrue($eInventory->canCreate(), 'et en crée');

		$this->connectAs(\structure\Role::LIMITED);
		$this->assertTrue($eInventory->canRead(), 'le comptable en lecture lit l\'inventaire');
		$this->assertFalse($eInventory->canDelete(), 'sans en retirer une ligne');
		$this->assertFalse($eInventory->canUpdate(), 'ni la modifier');
		$this->assertFalse($eInventory->canCreate(), 'ni en créer');
		$this->assertFalse($eFinancialYear->canWrite(), 'ni écrire sur l\'exercice, qui garde l\'enregistrement et le fichier joint');

		$this->connectAs(\structure\Role::DENIED);
		$this->assertFalse($eInventory->canRead(), 'un membre sans la comptabilité ne lit pas');
		$this->assertFalse($eInventory->canDelete(), 'ni ne retire');

	}

	/** La route du signalement : la suppression d'une ligne enregistrée, postée comme l'écran la poste. */
	public function testDeleteByThePage(): void {

		$eFinancialYear = $this->getFinancialYear();

		if($eFinancialYear->empty()) {
			return;
		}

		$eInventory = $this->createInventory($eFinancialYear);
		$hash = $eInventory['hash'];

		$this->assertTrue(\journal\Operation::model()->whereHash($hash)->count() > 0, 'la ligne porte ses écritures');

		$this->connectAs(\structure\Role::LIMITED);
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('inventory', 'doDelete', ['id' => $eInventory['id']]), 'un comptable en lecture ne supprime pas, refusé par le droit');
		$this->assertTrue(InventoryLib::getById($eInventory['id'])->notEmpty(), 'la ligne reste');
		$this->assertTrue(\journal\Operation::model()->whereHash($hash)->count() > 0, 'avec ses écritures');

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('inventory', 'doDeleteFile', ['id' => $eFinancialYear['id']]), 'ni le fichier joint');
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('inventory', 'doUpdateCollection', ['id' => $eFinancialYear['id']]), 'ni n\'enregistre l\'inventaire');

		$this->connectAs(\structure\Role::FULL);
		$this->assertEquals(\ReloadAction::class, $this->executePage('inventory', 'doDelete', ['id' => $eInventory['id']]), 'le comptable supprime');
		$this->assertTrue(InventoryLib::getById($eInventory['id'])->empty(), 'la ligne a disparu');
		$this->assertEquals(0, \journal\Operation::model()->whereHash($hash)->count(), 'ses écritures aussi');

	}

}
?>
