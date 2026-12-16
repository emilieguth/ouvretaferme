<?php
namespace selling;

/**
 * La fiche d'une facture dit le même déjà réglé et le même net à payer que son PDF et son Factur-X (BT-113, BT-115,
 * `\invoicing\UblBuilderLib::getPaymentAmounts()`), lus sur l'état de paiement du moment. La route `/facture/{id}` les
 * pose sur la facture avant la vue, qui ne les recalcule pas : FA049 (finale de 71,04 € après un acompte de 20 €,
 * réglée ensuite de 10 €) disait 51,04 € à la fiche et 41,04 € au PDF. Le test juge la donnée que la page prépare, et
 * rend la fiche pour prouver qu'elle passe ; l'écran se juge dans Chrome.
 *
 * Ce qui est éprouvé, sur une facture de 71,04 € : rien reçu, réglée en partie, un acompte seul, réglée en partie après
 * un acompte, payée.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=InvoiceNetToPay
 */
class InvoiceNetToPayTest extends \catalog\CatalogFixtureTest {

	const TOTAL = 71.04;

	protected function getTransactionModel(): \ModuleModel {
		return new InvoiceModel();
	}

	public function testRecordReadsPaymentAmounts(): void {

		foreach([
			'rien reçu' => [Invoice::NOT_PAID, NULL, NULL, [NULL, self::TOTAL]],
			'réglée en partie' => [Invoice::PARTIAL_PAID, 10.0, NULL, [10.0, 61.04]],
			'acompte seul' => [Invoice::NOT_PAID, NULL, 20.0, [20.0, 51.04]],
			'réglée en partie après un acompte' => [Invoice::PARTIAL_PAID, 10.0, 20.0, [30.0, 41.04]],
			'payée' => [Invoice::PAID, self::TOTAL, NULL, [self::TOTAL, 0.0]],
		] as $case => [$status, $paid, $deposit, $expected]) {

			$eInvoice = $this->createInvoice($status, $paid, $deposit);

			[$action, $data] = $this->callPage('/facture/{id}', ['id' => (string)$eInvoice['id']]);

			if($this->assertDecorPresent($action === \ViewAction::class, $case.' : la fiche de la facture s\'ouvre') === FALSE) {
				continue;
			}

			$this->assertEquals($expected, $data->e['paymentAmounts'], $case.' : le déjà réglé et le net à payer de la fiche');
			$this->assertEquals(\invoicing\UblBuilderLib::getPaymentAmounts($data->e), $data->e['paymentAmounts'], $case.' : ceux du Factur-X');
			$this->assertTrue(str_starts_with(new InvoiceUi()->getRecord($data->e), '<'), $case.' : la fiche se rend');

		}

	}

	/**
	 * Une facture générée de 71,04 € dans l'état de paiement du cas. `InvoiceLib::generate()` fabrique le PDF et valide
	 * sa propre transaction, ce qui romprait l'isolation : la facture s'arrête à `create()`, puis l'état généré et le
	 * paiement s'écrivent en direct, sans `build()`, qui ne connaît aucun formulaire pour ces colonnes calculées par les
	 * règlements (`PaymentTransactionLib::recalculate()`). L'acompte n'est que son montant : la fiche lit sa liste à part.
	 */
	private function createInvoice(string $status, ?float $paid, ?float $deposit): Invoice {

		$eSale = $this->createSale();
		$this->createItem($eSale, number: 1.0, unitPrice: self::TOTAL);
		$eSale = SaleLib::getById($eSale['id']);

		$eInvoice = InvoiceLib::getNew($this->eStructure, Invoice::FINAL);

		$eInvoice->merge([
			'customer' => $eSale['customer'],
			'status' => Invoice::CONFIRMED,
			'cSale' => new \Collection([$eSale]),
			'sales' => [$eSale['id']],
			'date' => $eSale['deliveredAt'],
		]);

		InvoiceLib::create($eInvoice);

		$eInvoice = InvoiceLib::getById($eInvoice['id']);

		$this->assertEquals(self::TOTAL, $eInvoice['priceIncludingVat'], 'prémisse : la facture vaut 71,04 € TTC');

		Invoice::model()->update($eInvoice, [
			'status' => Invoice::GENERATED,
			'paymentStatus' => $status,
			'paymentAmount' => $paid,
			'paymentDepositAmount' => $deposit,
			'netPriceIncludingVat' => round(self::TOTAL - ($deposit ?? 0.0), 2),
		]);

		return InvoiceLib::getById($eInvoice['id']);

	}

	/**
	 * Joue la page `$page` de `selling/invoice` en GET au nom de l'administrateur du décor, comme
	 * `InvoiceCreateSaleTest::callPage()`. Rend la classe de l'action levée, et les données de la vue.
	 *
	 * @return array{0: string, 1: mixed}
	 */
	private function callPage(string $page, array $get): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$get, [], $get];

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		$level = ob_get_level();
		ob_start();

		try {
			\Page::execute([['selling/invoice', $page, [], NULL]], $data);
			return ['aucune action', NULL];
		} catch(\ViewAction $action) {
			return [\ViewAction::class, new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)];
		} catch(\Action $action) {
			return [get_class($action), NULL];
		} finally {

			while(ob_get_level() > $level) {
				ob_end_clean();
			}

			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);

		}

	}

}
?>
