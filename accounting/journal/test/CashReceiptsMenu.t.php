<?php
namespace journal;

/**
 * Le menu de comptabilité en livre des recettes.
 *
 * Le livre des recettes enregistre des encaissements et des décaissements sans contrepartie à
 * équilibrer : un grand livre et une balance n'y ont rien à montrer, et l'obligation comptable ne
 * les demande pas. Le menu les proposait quand même, et les deux écrans s'ouvraient.
 *
 * Lancement : dev/test package=journal file=CashReceiptsMenu
 */
class CashReceiptsMenuTest extends \account\AccountingTest {

	/**
	 * Depuis le 2026-09-06, le menu rend la seule synthèse à qui n'a pas de droit comptable
	 * (`canAccounting()`, ajouté par le droit d'analyse). En CLI il n'y a pas d'utilisateur connecté,
	 * donc pas de rôle : sans cette connexion, le test mesurerait un menu réduit à ['analyze'] et
	 * n'aurait plus rien à dire du livre des recettes.
	 */
	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getAdministrator());

	}

	/** Un administrateur en poste de la structure de référence : isRole() lui ouvre tous les rôles. */
	private function getAdministrator(): \user\User {

		$eMember = \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get();

		if($eMember->empty()) {
			throw new \Exception('Aucun administrateur en poste sur la structure de référence #'.static::STRUCTURE);
		}

		return $eMember['user'];

	}

	private function getCategories(string $accountingMode): array {

		// Sélection complète et non le getConnected() du harnais de test (chargé en ['id',
		// 'version'] par AccountingTest) : le menu lit les computeds de getSelection()
		// (moneyStepDone?, cFinancialYear?), c'est son contrat d'entrée.
		$eStructure = \structure\StructureLib::getById(\structure\Structure::getConnected()['id']);

		// La structure du test ne change pas de mode en base : le menu ne lit que l'exercice qu'elle
		// porte, et c'est sur cette copie qu'on pose le mode le temps de l'appel.
		$eFinancialYear = clone \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eFinancialYear['accountingMode'] = $accountingMode;

		$eStructure['eFinancialYear'] = $eFinancialYear;

		return new \structure\MenuUi()->getCategories($eStructure, 'accounting');

	}

	public function testCashReceiptsHidesBookAndBalance(): void {

		$categories = $this->getCategories(\financialYear\FinancialYear::CASH_RECEIPTS);

		$this->assertEquals(FALSE, in_array('book', $categories, TRUE), 'pas de grand livre au livre des recettes');
		$this->assertEquals(FALSE, in_array('balance', $categories, TRUE), 'pas de balance au livre des recettes');

	}

	/** Le reste du menu ne bouge pas : seules les deux entrées sortent. */
	public function testCashReceiptsKeepsTheOtherEntries(): void {

		$categories = $this->getCategories(\financialYear\FinancialYear::CASH_RECEIPTS);

		$this->assertEquals(TRUE, in_array('operations', $categories, TRUE), 'le livre journal reste');
		$this->assertEquals(TRUE, in_array('assets', $categories, TRUE), 'les immobilisations restent');
		$this->assertEquals(TRUE, in_array('analyze', $categories, TRUE), 'la synthèse reste');

	}

	/** Et la correction ne déborde pas : en plan comptable, les deux entrées sont toujours là. */
	public function testAccountingKeepsBookAndBalance(): void {

		$categories = $this->getCategories(\financialYear\FinancialYear::ACCOUNTING);

		$this->assertEquals(TRUE, in_array('book', $categories, TRUE), 'le grand livre reste en plan comptable');
		$this->assertEquals(TRUE, in_array('balance', $categories, TRUE), 'la balance reste en plan comptable');

	}

}
?>
