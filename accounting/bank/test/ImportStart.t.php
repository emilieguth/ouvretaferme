<?php
namespace bank;

/**
 * Un compte sans relevé ouvre sur la bande, qui porte l'import : l'en-tête le retire tant qu'elle est
 * affichée. La bande suit le droit de la route d'import, y compris pour une structure reliée à sa
 * banque, à qui l'en-tête ne propose pas de relevé (chantier ds-compta, lot 4).
 *
 * Lancement : dev/test package=bank file=ImportStart
 */
class ImportStartTest extends \account\AccountingTest {

	public function testHeaderLeavesGestureToStart(): void {

		$eStructure = \structure\Structure::getConnected();
		$eBankAccount = new BankAccount(['id' => 1, 'description' => 'Compte courant', 'enableBankingSessionId' => NULL]);

		// Le lien se cherche dans le rendu décodé, pour que l'encodage d'un attribut, qui ne change pas
		// le geste, ne décide pas du verdict : chaque assertFalse cherche alors la chaîne qu'un assertTrue
		// voisin trouve.
		$deposit = 'href="'.new ImportUi()->getDepositUrl($eStructure, $eBankAccount, 'imports').'"';

		$this->assertFalse(str_contains(html_entity_decode(new ImportUi()->getHeader($eStructure, $eBankAccount, TRUE, TRUE)), $deposit), 'avec la bande, l\'en-tête n\'importe pas');
		$this->assertTrue(str_contains(html_entity_decode(new ImportUi()->getHeader($eStructure, $eBankAccount, TRUE, FALSE)), $deposit), 'sans la bande, l\'en-tête importe');
		$this->assertFalse(str_contains(html_entity_decode(new ImportUi()->getHeader($eStructure, $eBankAccount, FALSE, FALSE)), $deposit), 'sans le droit, l\'en-tête n\'importe pas');

		$h = new ImportUi()->getStart($eStructure, $eBankAccount, TRUE, 'imports');

		$this->assertTrue(str_contains(html_entity_decode($h), $deposit), 'la bande porte l\'import');

		$h = new ImportUi()->getStart($eStructure, $eBankAccount, FALSE, 'imports');

		$this->assertFalse(str_contains(html_entity_decode($h), $deposit), 'sans le droit, la bande n\'offre pas l\'import');

	}

	public function testConnectedStructureImportsFromStart(): void {

		$eStructure = \structure\Structure::getConnected();
		// Ce que StructureLib::load() pose pour une page : la liste lit la tenue de l'année.
		$eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		$eBankAccount = new BankAccount(['id' => 1, 'status' => BankAccount::ACTIVE, 'description' => 'Compte courant', 'enableBankingSessionId' => NULL, 'enableBankingBalance' => NULL, 'enableBankingBalanceLastUpdate' => NULL]);

		$deposit = 'href="'.new ImportUi()->getDepositUrl($eStructure, $eBankAccount, 'operations').'"';

		// Les deux droits tels que cashflow.p.php les pose pour une structure reliée à sa banque : la bande
		// garde l'import de la route, l'en-tête le retire.
		$h = new CashflowUi()->list($eStructure, new \Collection(), $eBankAccount, new Import(), new \Search(), TRUE, TRUE, new \Collection());

		$this->assertTrue(str_contains(html_entity_decode($h), $deposit), 'structure reliée, compte sans opération : la bande porte l\'import');
		$this->assertEquals(new ImportUi()->getStart($eStructure, $eBankAccount, TRUE, 'operations'), $h, 'la page des opérations rend la bande des imports, ramenée aux opérations');

		// Le compte a ici déjà des opérations : sans bande, seul le droit de l'en-tête décide. La liste
		// des comptes le porte, sans quoi l'en-tête s'arrête à « Comptes bancaires » avant tout geste.
		$cBankAccount = new \Collection([$eBankAccount['id'] => $eBankAccount]);

		$this->assertTrue(str_contains(html_entity_decode(new \account\HeaderUi()->getHeader($eBankAccount, $cBankAccount, TRUE, FALSE)), $deposit), 'avec le droit, l\'en-tête importe');
		$this->assertFalse(str_contains(html_entity_decode(new \account\HeaderUi()->getHeader($eBankAccount, $cBankAccount, FALSE, FALSE)), $deposit), 'structure reliée, compte avec opérations : l\'en-tête n\'importe pas');

	}

}
?>
