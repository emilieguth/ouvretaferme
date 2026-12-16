<?php
namespace proof;

/**
 * Le dépôt des justificatifs renvoie à l'import de ventes la vente faite ailleurs, quand le membre peut
 * créer une vente et un document de l'import (`ProofLib::hasSalesImport()`). Le panneau ne le dit qu'en
 * déposant avec les achats, jamais dans un dossier : la page le prépare (`proof/proof`, `create`). Sur la
 * page vide des justificatifs, la présentation le dit à la place de la zone de dépôt (`proof/index`).
 *
 * Le décor vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=SalesImportDeposit
 */
class SalesImportDepositTest extends ProofFixtureTest {

	public function testTheSalesImportIsOpen(): void {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		if($this->assertDecorPresent(\external\ExternalSetting::acceptStructure($eStructure), 'la structure des tests importe ses ventes') === FALSE) {
			return;
		}

		$this->connectAuthor();
		$this->assertTrue(ProofLib::hasSalesImport($eStructure), 'le dépôt renvoie à l\'import l\'auteur du décor, qui écrit les ventes');

		$this->connectAs(\structure\Role::FULL);
		$this->assertFalse(ProofLib::hasSalesImport($eStructure), 'mais pas un membre de la comptabilité qui n\'écrit pas les ventes');

	}

	public function testASaleCannotBeCreated(): void {

		$this->connectAuthor();

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		// Seulement en mémoire : `Sale::acceptCreate()` lit le statut légal sur l'élément qu'il reçoit
		$eStructure['isLegal'] = FALSE;

		$this->assertTrue(new \external\Document()->assertCreate(), 'l\'import reste ouvert');
		$this->assertFalse(ProofLib::hasSalesImport($eStructure), 'mais une structure sans statut légal ne crée pas de vente, et le dépôt ne renvoie pas à l\'import');

	}

	public function testThePanelSaysItWithThePurchasesOnly(): void {

		$this->connectAuthor();

		if($this->assertDecorPresent(ProofLib::hasSalesImport(\structure\StructureLib::getById($this->eStructure['id'])), 'l\'auteur du décor importe ses ventes') === FALSE) {
			return;
		}

		$this->assertTrue($this->openCreate([])->salesImport, 'le dépôt dans « Nouveaux » renvoie à l\'import');
		$this->assertTrue($this->openCreate(['purchase' => '1'])->salesImport, 'le dépôt dans « Achats » aussi');
		$this->assertFalse($this->openCreate(['folder' => Proof::INSURANCE])->salesImport, 'pas le dépôt dans un dossier');

	}

	public function testTheEmptyPageSaysItInThePresentation(): void {

		$this->connectAuthor();

		if($this->assertDecorPresent(Proof::model()->count() === 0, 'le décor ne porte aucun justificatif') === FALSE) {
			return;
		}

		$dataView = $this->openIndex();

		$this->assertTrue($dataView->hasStart, 'la page vide se présente');
		$this->assertTrue($dataView->startSalesImport, 'la présentation renvoie à l\'import');
		$this->assertFalse($dataView->salesImport, 'et le dépôt ne le redit pas');

	}

	public function testAPageWithProofsSaysItInTheDeposit(): void {

		$this->connectAuthor();

		$eFile = new File();
		$eFile->build(['content'], ['content' => self::getPdf()]);

		$eProof = new Proof();
		$eProof->build(['fileName', 'folder'], ['fileName' => 'assurance.pdf', 'folder' => Proof::INSURANCE]);

		// Déposé dans un dossier fixe, il n'est pas lu, et « Nouveaux » reste vide
		ProofLib::create($eProof, $eFile);

		$dataView = $this->openIndex();

		$this->assertTrue($dataView->isDepositInline, 'Nouveaux, vide, dépose en ligne');
		$this->assertFalse($dataView->hasStart, 'la structure a déposé : plus de présentation');
		$this->assertFalse($dataView->startSalesImport, 'ni de renvoi dans la présentation');
		$this->assertTrue($dataView->salesImport, 'la zone de dépôt le dit');

	}

	/** La page des justificatifs, exécutée par sa route, comme `SearchEmpty.t.php`. */
	private function openIndex(): \stdClass {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		$request = ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, '@/justificatifs'), new \stdClass());
		} catch(\ViewAction $action) {
			return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		throw new \Exception('la page des justificatifs ne s\'affiche pas');

	}

	private function openCreate(array $input): \stdClass {

		$action = $this->runPage('create', 'GET', $input, 'proof/proof');

		$this->assertTrue($action instanceof \ViewAction, 'le panneau de dépôt s\'ouvre');

		return \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

	}

}
?>
