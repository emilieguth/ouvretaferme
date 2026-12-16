<?php
namespace cash;

/**
 * Un cahier sans solde initial n'accepte aucun import.
 *
 * `CashLib::create()` refuse toute écriture tant que le solde initial n'est pas posé, mais rien
 * ne posait la question avant lui : l'écran des règlements sans trace proposait « Importer dans
 * <cahier> » pour n'importe quel cahier actif (`RegisterLib::getActive()`), et le clic ressortait
 * en exception, pas en refus. `Register::acceptImport()` porte désormais la règle, et
 * `suggestion:doImport` la valide avant d'écrire.
 *
 * `operations` compte les lignes validées, solde initial compris : à zéro, le cahier est vierge.
 * Les deux cahiers sont posés par le décor, l'un ouvert par son solde initial, l'autre jamais ouvert.
 *
 * Lancement : dev/test package=cash file=ImportRequiresInitial
 */
class ImportRequiresInitialTest extends RegisterFixtureTest {

	private Register $eRegister;

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function setUp(): void {

		parent::setUp();

		$this->eRegister = $this->createRegisterOpen(100.0);

	}

	public function testInitializedRegisterAcceptsImport(): void {

		$this->assertTrue($this->eRegister->isInitialized(), 'le cahier ouvert porte son solde initial');
		$this->assertTrue($this->eRegister->acceptImport(), 'et il accepte donc un import');

	}

	public function testEmptyRegisterRefusesImport(): void {

		$eRegister = $this->createRegister();

		$this->assertEquals(FALSE, $eRegister->isInitialized(), 'aucune ligne : le solde initial manque');
		$this->assertEquals(FALSE, $eRegister->acceptImport(), 'et l\'import est refusé avant d\'écrire');

	}

	/** L'import reste soumis à ce que `acceptCash()` demandait déjà. */
	public function testInactiveRegisterRefusesImport(): void {

		$eRegister = clone $this->eRegister;
		$eRegister['status'] = Register::INACTIVE;

		$this->assertEquals(FALSE, $eRegister->acceptImport(), 'un cahier désactivé n\'importe plus');

	}

}
?>
