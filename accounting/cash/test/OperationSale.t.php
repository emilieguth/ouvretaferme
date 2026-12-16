<?php
namespace cash;

/**
 * La vente ou la facture que règle une opération, sur la page de cette opération (`CashLib::fillOperation()`) : chacune
 * suit le droit de lecture de sa propre page. Une vente va au rôle de vente (`\selling\Sale::canRead()`), une facture
 * aussi à qui lit la comptabilité (`\selling\Invoice::canRead()`).
 *
 * Lancement : dev/test package=cash file=OperationSale
 */
class OperationSaleTest extends RegisterFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** Un identifiant d'utilisateur fictif, hors de ceux de la base. */
	const USER = 910600;

	private \user\User $eUserInitial;
	private ?array $cMemberOnlineInitial;

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	/**
	 * Les caches sont des propriétés de processus, que le rollback n'annule pas : un utilisateur fictif
	 * laissé connecté suivrait les méthodes et les fichiers suivants.
	 */
	public function tearDown(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	public function testTheSellingRoleReadsTheSale(): void {

		$eCash = $this->createCash(Cash::SELL_SALE);

		$this->connectAs(selling: TRUE);

		CashLib::fillOperation($eCash);

		$this->assertTrue($eCash['documentReadable'], 'avec le rôle de vente, la ligne « Opération » mène à la vente que l\'opération règle');

	}

	public function testWithoutTheSellingRoleNothingOfTheSaleIsRead(): void {

		$eCash = $this->createCash(Cash::SELL_SALE);

		$this->connectAs(selling: FALSE);

		CashLib::fillOperation($eCash);

		$this->assertFalse($eCash['documentReadable'], 'sans le rôle de vente, la ligne « Opération » nomme la vente sans lien');
		$this->assertTrue($eCash['sale']->notEmpty(), 'l\'opération garde sa vente, que l\'historique nomme par son lien');

	}

	public function testTheAccountantReadsTheInvoiceWithoutTheSellingRole(): void {

		$eCash = $this->createCash(Cash::SELL_INVOICE);

		$this->connectAs(selling: FALSE);

		CashLib::fillOperation($eCash);

		$this->assertTrue($eCash['documentReadable'], 'qui lit la comptabilité sans le rôle de vente a le lien de la facture, comme `/facture/{id}`');

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

	/** Un membre qui observe la comptabilité, posé dans le cache de `MemberLib` : les droits se lisent par la chaîne du produit. */
	private function connectAs(bool $selling): void {

		\user\ConnectionLib::setOnline(new \user\User(['id' => self::USER]));

		$eMember = new \structure\Member([
			'structure' => $this->eStructure['id'],
			'visitedAt' => \Clock::datetime(),
			'role' => new \structure\Role([
				'admin' => FALSE,
				'accounting' => \structure\Role::LIMITED,
				'accountingAnalyze' => FALSE,
				'selling' => $selling,
				'planning' => \structure\Role::DENIED,
				'productionAnalyze' => FALSE,
				'productionObserve' => FALSE,
				'commercialisationAnalyze' => FALSE,
			]),
		]);

		$property = self::getMemberCache();
		$property->setValue(NULL, [self::USER => new \Collection([$this->eStructure['id'] => $eMember])] + ($property->getValue() ?? []));

	}

	/** Une opération qui règle une vente du décor, directement (`SELL_SALE`) ou par sa facture (`SELL_INVOICE`). */
	private function createCash(string $source): Cash {

		$eRegister = $this->createRegisterOpen(100.0);
		$eSale = $this->createSale(20.0, \Clock::date(), withPayment: FALSE);

		$this->assertDecorPresent(\selling\ItemLib::getBySales(new \Collection([$eSale['id'] => $eSale]))->notEmpty(), 'la vente du décor porte un article');

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => CashUi::getFirstDate(),
			'type' => Cash::CREDIT,
			'source' => $source,
			'amountIncludingVat' => 20.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]);

		if($source === Cash::SELL_SALE) {
			$eCash['sale'] = $eSale;
		} else {
			$eCash['invoice'] = $this->createInvoice($eSale);
		}

		CashLib::create($eCash);

		return CashLib::getById($eCash['id']);

	}

	private function createInvoice(\selling\Sale $eSale): \selling\Invoice {

		$eInvoice = \selling\InvoiceLib::getNew($this->getStructureFull(), \selling\Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => \selling\Invoice::CONFIRMED,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
		]);

		\selling\InvoiceLib::create($eInvoice);

		return \selling\InvoiceLib::getById($eInvoice['id']);

	}

}
?>
