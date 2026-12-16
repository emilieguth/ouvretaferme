<?php
namespace payment;

/**
 * L'entrée Clients du menu mène aux clients, même après un passage par les cagnottes.
 *
 * La page des cagnottes retenait sa vue comme celle des clients tant que la fonctionnalité était éteinte. La première
 * cagnotte ouverte l'allume (`WalletLib::enable()`) sans rien remettre, et l'entrée Clients menait depuis aux cagnottes.
 * Plus rien ne retient les cagnottes, et une adhésion qui porte encore la valeur écrite avant retombe sur les clients.
 *
 * Sur la structure F1 du décor, connecté en administrateur, dans une transaction annulée.
 *
 * Lancement : dev/test package=payment file=WalletCustomersView
 */
class WalletCustomersViewTest extends \dev\TransactionTest {

	private \user\User $eUserInitial;

	private \structure\Structure $eStructure;

	protected function getTransactionModel(): \ModuleModel {
		return \structure\Member::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

		$this->eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	public function testStoredWalletViewLeadsToCustomers(): void {

		$this->assertTrue($this->eStructure->getMember()->notEmpty(), 'l\'administrateur du décor est membre de F1');

		\structure\MemberLib::setView('viewSellingCustomers', $this->eStructure, \structure\Member::WALLET);

		$this->assertEquals(\structure\Member::WALLET, $this->eStructure->getView('viewSellingCustomers'), 'l\'adhésion porte la valeur écrite avant le correctif');
		$this->assertEquals(\structure\StructureUi::urlSellingCustomersAll($this->eStructure), \structure\StructureUi::urlSellingCustomers($this->eStructure), 'l\'entrée Clients mène aux clients');
		$this->assertEquals(\structure\StructureUi::urlSellingCustomersWallet($this->eStructure), \structure\StructureUi::urlSellingCustomers($this->eStructure, \structure\Member::WALLET), 'l\'onglet des cagnottes mène toujours aux cagnottes');

	}

	/**
	 * Les cagnottes s'ouvrent par les actions complémentaires de la liste : leur tête se rend sans lire la vue retenue,
	 * y compris pour une adhésion qui porte encore la valeur écrite avant, et ramène à la liste des clients.
	 */
	public function testWalletHeaderLeadsBackToCustomers(): void {

		\structure\MemberLib::setView('viewSellingCustomers', $this->eStructure, \structure\Member::WALLET);

		$header = \selling\HeaderUi::getCustomers($this->eStructure, \structure\Member::WALLET);

		$this->assertTrue(str_contains($header, \main\DesignUi::getPageBack(\structure\StructureUi::urlSellingCustomersAll($this->eStructure))), 'la tête des cagnottes porte la flèche de retour vers la liste des clients : '.$header);
		$this->assertEquals(\structure\Member::WALLET, $this->eStructure->getView('viewSellingCustomers'), 'rendre la tête ne touche pas à la vue retenue');

	}

	/**
	 * Les groupes s'ouvrent par les actions complémentaires de la liste, sans être retenus comme vue : une adhésion qui
	 * porterait encore cette valeur de l'enum mène aux clients, et la page des groupes garde son adresse.
	 */
	public function testStoredGroupViewLeadsToCustomers(): void {

		\structure\MemberLib::setView('viewSellingCustomers', $this->eStructure, \structure\Member::GROUP);

		$this->assertEquals(\structure\Member::GROUP, $this->eStructure->getView('viewSellingCustomers'), 'l\'adhésion porte la vue des groupes');
		$this->assertEquals(\structure\StructureUi::urlSellingCustomersAll($this->eStructure), \structure\StructureUi::urlSellingCustomers($this->eStructure), 'l\'entrée Clients mène aux clients');
		$this->assertEquals(\selling\CustomerGroupUi::url($this->eStructure), \structure\StructureUi::urlSellingCustomers($this->eStructure, \structure\Member::GROUP), 'la page des groupes garde son adresse');

	}

	/**
	 * Les pages d'un type ont cédé la place aux tuiles des catégories : une adhésion qui retient encore la vue des
	 * professionnels mène à la liste entière, sans passer par la redirection de l'ancienne adresse.
	 */
	public function testTypeViewsLeadToTheWholeList(): void {

		foreach([\structure\Member::CUSTOMER_PRO, \structure\Member::CUSTOMER_PRIVATE] as $view) {

			\structure\MemberLib::setView('viewSellingCustomers', $this->eStructure, $view);

			$this->assertEquals(\structure\StructureUi::urlSellingCustomersAll($this->eStructure), \structure\StructureUi::urlSellingCustomers($this->eStructure), 'la vue '.$view.' mène aux clients');

		}

	}

}
?>
