<?php
namespace bank;

/**
 * Un relevé refusé à la création d'un compte ramène sur la page des opérations, l'erreur dans l'URL.
 * L'URL ne porte que le nom de l'erreur : un message qui attend le nom du fichier levait alors
 * « Too few arguments » à l'affichage de la page, au lieu de dire le refus.
 *
 * Lancement : dev/test package=bank file=BankAccountImportError
 */
class BankAccountImportErrorTest extends \account\AccountingTest {

	public function testARefusalNamingTheFileIsShownWithoutIt(): void {

		$fw = new \FailWatch();

		\Fail::log('Import::pdfFormat', ['releve.pdf'], 'ofx');

		$error = BankAccountLib::getImportError($fw);

		$this->assertFalse(str_contains($error, 'releve.pdf'), 'le nom du fichier ne passe pas dans l\'URL');
		$this->assertDiffer('', \util\TextUi::error($error), 'le message de la page d\'arrivée s\'affiche sans lever');

	}

	public function testARefusalWithoutArgumentKeepsItsMessage(): void {

		$fw = new \FailWatch();

		\Fail::log('Import::ofxFormat', wrapper: 'ofx');

		$this->assertEquals('bank\\Import::ofxFormat', BankAccountLib::getImportError($fw), 'un refus sans argument garde son propre message');

	}

}
?>
