<?php
namespace selling;

/**
 * La « Nouvelle vente » (`sale:doCreateCollection`) choisit son mode de règlement et porte un commentaire interne.
 *
 * Le mode choisi devient un règlement non payé de chaque vente créée, à la place du mode de la fiche du client
 * (`SaleLib::create()`). Un mode que la structure n'accepte pas pour le client est refusé : un effet de commerce,
 * réservé aux professionnels, pour un particulier.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=selling file=SaleCreateOptions
 */
class SaleCreateOptionsTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	/** L'action que lève la route, ou `aucune action`. */
	private function post(array $input): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		$level = ob_get_level();
		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'selling/sale:doCreateCollection'), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			while(ob_get_level() > $level) {
				ob_end_clean();
			}
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

	private function getInput(\payment\Method $eMethod = new \payment\Method()): array {

		return [
			'structure' => $this->eStructure['id'],
			'customers' => [$this->getCustomer()['id']],
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => Sale::CONFIRMED,
			'paymentMethod' => $eMethod->empty() ? '' : $eMethod['id'],
			'comment' => 'Livrer au portail',
		];

	}

	private function getLastSale(): Sale {

		return Sale::model()
			->select(Sale::getSelection())
			->whereStructure($this->eStructure)
			->sort(['id' => SORT_DESC])
			->get();

	}

	public function testMethodChosen(): void {

		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CHECK);
		$this->assertTrue($eMethod->notEmpty(), 'prémisse : la structure a un mode Chèque');

		$this->assertEquals(\RedirectAction::class, $this->post($this->getInput($eMethod)), 'la vente est créée');

		$eSale = $this->getLastSale();
		$cPayment = \payment\PaymentTransactionLib::getAll($eSale);

		$this->assertEquals('Livrer au portail', $eSale['comment'], 'le commentaire interne est écrit');
		$this->assertEquals(1, $cPayment->count(), 'un seul règlement');
		$this->assertTrue($cPayment->first()['method']->is($eMethod), 'le règlement porte le mode choisi');
		$this->assertEquals(\payment\Payment::NOT_PAID, $cPayment->first()['status'], 'le règlement reste à payer');

	}

	public function testMethodFromCustomer(): void {

		$this->assertTrue($this->getCustomer()['defaultPaymentMethod']->empty(), 'prémisse : la fiche du client ne porte pas de mode');

		$this->assertEquals(\RedirectAction::class, $this->post($this->getInput()), 'la vente est créée');

		$this->assertEquals(0, \payment\PaymentTransactionLib::getAll($this->getLastSale())->count(), 'sans choix, la vente garde le mode de la fiche du client, ici aucun');

	}

	public function testMethodRefusedForCustomer(): void {

		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::BILL_EXCHANGE);
		$this->assertTrue($eMethod->notEmpty(), 'prémisse : la structure a un mode Effet de commerce');
		$this->assertFalse($eMethod->acceptCustomerType($this->getCustomer()), 'prémisse : il est réservé aux professionnels');

		$count = Sale::model()->whereStructure($this->eStructure)->count();

		$this->assertEquals(\NotExpectedAction::class, $this->post($this->getInput($eMethod)), 'le mode est refusé pour un particulier');
		$this->assertEquals($count, Sale::model()->whereStructure($this->eStructure)->count(), 'aucune vente n\'est écrite');

	}

}
