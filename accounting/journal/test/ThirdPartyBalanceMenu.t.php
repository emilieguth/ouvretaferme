<?php
namespace journal;

/**
 * Le chemin vers les comptes de tiers (bout 21 de l'étude de la comptabilité à l'engagement).
 *
 * L'écran n'a pas d'entrée de menu à lui : à l'engagement, l'entrée « Balance » devient « Balances »
 * et le titre des deux écrans ouvre la liste qui mène de l'un à l'autre. En trésorerie rien ne
 * change, ni le libellé, ni le titre de la balance. Le grand livre des tiers (lot C) se range sous
 * le grand livre, dont le titre ouvre, à l'engagement seulement, les grands livres des deux côtés.
 *
 * Lancement : dev/test package=journal file=ThirdPartyBalanceMenu
 */
class ThirdPartyBalanceMenuTest extends \account\AccountingTest {

	/** Le menu ne rend que la synthèse à qui n'a pas de droit comptable, et il n'y a personne de connecté en CLI. */
	public function setUp(): void {

		parent::setUp();

		$eMember = \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get();

		if($eMember->empty()) {
			throw new \Exception('Aucun administrateur en poste sur la structure #'.static::STRUCTURE);
		}

		\user\ConnectionLib::setOnline($eMember['user']);

	}

	/** La structure telle que le menu l'attend, avec une copie de son exercice ouvert à la tenue demandée. */
	private function getStructure(string $accountingType): \structure\Structure {

		$eStructure = \structure\StructureLib::getById(\structure\Structure::getConnected()['id']);

		$eFinancialYear = clone \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eFinancialYear['accountingMode'] = \financialYear\FinancialYear::ACCOUNTING;
		$eFinancialYear['accountingType'] = $accountingType;

		$eStructure['eFinancialYear'] = $eFinancialYear;

		return $eStructure;

	}

	public function testAccrualTurnsBalanceIntoBalances(): void {

		$eStructure = $this->getStructure(\financialYear\FinancialYear::ACCRUAL);

		if($this->assertTrue($eStructure['eFinancialYear']->isAccrualEnabled(), 'la porte de l\'engagement est ouverte sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$menu = new \structure\MenuUi()->getBreadcrumbs($eStructure, 'accounting', 'balance');
		$menuCash = new \structure\MenuUi()->getBreadcrumbs($this->getStructure(\financialYear\FinancialYear::CASH), 'accounting', 'balance');

		$this->assertDiffer($menuCash, $menu, 'à l\'engagement, l\'entrée du menu change de nom');
		$this->assertFalse(str_contains($menu, 'comptes-de-tiers'), 'et les comptes de tiers n\'ont pas d\'entrée à eux');

		$title = new BalanceUi()->getTitle($eStructure, new \financialYear\Document(), \financialYear\DocumentLib::BALANCE, 3);

		$this->assertTrue(str_contains($title, 'href="'.ThirdPartyBalanceUi::url($eStructure).'"'), 'le titre de la balance mène aux comptes de tiers');

		$titleBook = new BookUi()->getBookTitle($eStructure, new \financialYear\Document(), []);

		$this->assertTrue(str_contains($titleBook, 'comptes-de-tiers'), 'le grand livre mène au grand livre de chaque côté');

	}

	public function testCashAccountingKeepsBalanceAsItWas(): void {

		$eStructure = $this->getStructure(\financialYear\FinancialYear::CASH);

		$title = new BalanceUi()->getTitle($eStructure, new \financialYear\Document(), \financialYear\DocumentLib::BALANCE, 3);

		$this->assertFalse(str_contains($title, 'comptes-de-tiers'), 'le titre de la balance ne mène pas aux comptes de tiers');

		$titleBook = new BookUi()->getBookTitle($eStructure, new \financialYear\Document(), []);

		$this->assertFalse(str_contains($titleBook, 'comptes-de-tiers'), 'le grand livre ne mène pas aux grands livres des tiers');

	}

}
?>
