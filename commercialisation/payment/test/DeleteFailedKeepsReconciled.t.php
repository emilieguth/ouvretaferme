<?php
namespace payment;

/**
 * Un règlement en échec rapproché d'une opération bancaire ou passé en comptabilité n'est pas effacé
 * quand un autre règlement arrive.
 *
 * `PaymentTransactionLib::recalculate()` efface les règlements en échec d'une vente ou d'une facture
 * dès qu'elle en porte un payé ou à payer (`PaymentLib::deleteFailed()`). L'effacement ne regardait ni
 * le rapprochement ni la comptabilité : un virement rapproché resté en échec disparaissait avec son
 * rapprochement quand on ajoutait un règlement par « Changer le règlement » (constaté en dev le 30/11
 * sur la facture 35297, dont la copie portait le virement en échec).
 *
 * Lancement : dev/test package=payment file=DeleteFailedKeepsReconciled
 */
class DeleteFailedKeepsReconciledTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new PaymentModel();
	}

	public function init(): void {

		parent::init();

		\user\ConnectionLib::setOnline($this->getAdmin());

	}

	public function tearDown(): void {

		parent::tearDown();

		MethodLib::deleteCache($this->eStructure);

	}

	public function testPlainFailedIsDeleted(): void {

		$eSale = $this->createSale();

		$ePaymentFailed = $this->createPayment($eSale, Payment::FAILED);
		$this->createPayment($eSale, Payment::PAID);

		$this->assertFalse($this->exists($ePaymentFailed), 'un règlement en échec sans trace reste à côté d\'un règlement payé');

	}

	public function testAccountedFailedIsKept(): void {

		$eSale = $this->createSale();

		$ePaymentFailed = $this->createPayment($eSale, Payment::FAILED);

		// Hors Lib : l'empreinte comptable n'est posée que par l'intégration en comptabilité, qu'aucun
		// formulaire ne construit, et c'est l'état qu'il faut décrire tel quel.
		Payment::model()->update($ePaymentFailed, ['accountingHash' => str_repeat('a', 20)]);

		$this->createPayment($eSale, Payment::PAID);

		$this->assertTrue($this->exists($ePaymentFailed), 'un règlement en échec passé en comptabilité est effacé par l\'arrivée d\'un règlement payé');

	}

	public function testReconciledFailedIsKept(): void {

		$eSale = $this->createSale();

		$ePaymentFailed = $this->createPayment($eSale, Payment::FAILED);

		// Hors Lib : le rapprochement vit dans la base de la structure, et seule la colonne qui le cite
		// compte ici ; `build()` n'a pas de formulaire qui la pose.
		Payment::model()->update($ePaymentFailed, ['cashflow' => new \bank\Cashflow(['id' => 1])]);

		$this->createPayment($eSale, Payment::NOT_PAID);

		$this->assertTrue($this->exists($ePaymentFailed), 'un règlement en échec rapproché est effacé par l\'arrivée d\'un règlement à payer');

	}

	private function createSale(): \selling\Sale {

		$eCustomer = new \selling\Customer([
			'structure' => \structure\StructureLib::getById($this->eStructure['id']),
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'name' => 'Client du décor des échecs '.uniqid(),
			'firstName' => 'Décor',
			'lastName' => 'Échecs',
			'email' => 'delete-failed-ai-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		\selling\CustomerLib::create($eCustomer);

		$eSale = new \selling\Sale([
			'structure' => $this->eStructure,
			'profile' => \selling\Sale::SALE,
			'customer' => \selling\CustomerLib::getById($eCustomer['id']),
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => \selling\Sale::NORMAL,
			'preparationStatus' => \selling\Sale::DRAFT,
			'deliveredAt' => \Clock::date(),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		\selling\SaleLib::create($eSale);

		return \selling\SaleLib::getById($eSale['id']);

	}

	private function createPayment(\selling\Sale $eSale, string $status): Payment {

		$ePayment = new Payment([
			'method' => MethodLib::getByFqn($this->eStructure, MethodLib::CASH),
			'status' => $status,
			'amountIncludingVat' => 10.0,
			'paidAt' => ($status === Payment::PAID) ? \Clock::date() : NULL,
		]);

		PaymentTransactionLib::createForTransaction(\selling\SaleLib::getById($eSale['id']), $ePayment);

		return $ePayment;

	}

	private function exists(Payment $ePayment): bool {

		return Payment::model()
			->whereId($ePayment['id'])
			->exists();

	}

}
?>
