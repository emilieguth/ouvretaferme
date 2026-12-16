<?php
namespace cash;

/**
 * La page d'une opération supprimée ramène au mois de son cahier, sans message, au lieu de lever.
 *
 * Vu en production le 09/12/2026 : la même adresse d'une opération supprimée ouverte douze fois en quatre minutes,
 * chaque fois sur la page d'erreur. Les deux gestes qui la suppriment depuis sa page ramènent déjà au mois
 * (`cash:doDelete`, `transaction:doCancelReconciliation`) ; l'adresse se rouvre ensuite par l'historique du
 * navigateur ou un onglet resté ouvert.
 *
 * Une opération d'un cahier supprimé reste introuvable : `RegisterLib::delete()` efface le cahier et garde ses
 * opérations supprimées avec leur id de cahier, que la table a pu rendre à un cahier créé depuis
 * (`RegisterIdReused`).
 *
 * Le geste qui supprime l'opération depuis sa page remplace la page dans l'historique, au lieu d'y ajouter le mois : un
 * retour arrière ne redemande pas l'adresse de l'opération supprimée.
 *
 * Les routes s'exécutent comme le navigateur les appelle, sous un administrateur de la structure.
 *
 * Lancement : dev/test package=cash file=OperationDeleted
 */
class OperationDeletedTest extends RegisterFixtureTest {

	private \user\User $eUserInitial;

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->setAdminOnline();

	}

	/** L'utilisateur en ligne est une propriété de processus, que le rollback n'annule pas. */
	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	public function testADeletedOperationLeadsBackToItsMonth(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createCash($eRegister);

		$this->assertEquals(\ViewAction::class, get_class($this->executeOperation($eCash)), 'décor : l\'opération en brouillon a sa page');

		CashLib::delete(CashLib::getById($eCash['id']));

		$action = $this->executeOperation($eCash);

		$this->assertEquals(\RedirectAction::class, get_class($action), 'l\'opération supprimée ramène au cahier');

		if($action instanceof \RedirectAction) {
			$this->assertEquals(CashUi::getMonthUrl($eRegister, $eCash['date']), new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), 'sur le mois de l\'opération, sans message');
		}

	}

	public function testTheDeletionFromItsPageReplacesThePage(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createCash($eRegister);

		$action = $this->executeAction('cash/cash:doDelete', ['id' => $eCash['id'], 'origin' => 'operation'], 'POST');

		$this->assertEquals(\RedirectAction::class, get_class($action), 'la suppression depuis la page de l\'opération ramène au cahier');
		$this->assertEquals(Cash::DELETED, CashLib::getById($eCash['id'])['status'], 'et supprime l\'opération');

		if($action instanceof \RedirectAction) {
			$this->assertEquals(CashUi::getMonthUrl($eRegister, $eCash['date']).'&success=cash\\Cash::deleted', new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), 'sur le mois de l\'opération');
			$this->assertEquals('replace', new \ReflectionProperty(\RedirectAction::class, 'mode')->getValue($action), 'à la place de la page de l\'opération dans l\'historique');
		}

	}

	public function testTheMessageSaysWhatTheGestureDid(): void {

		$eRegister = $this->createRegisterOpen(100.0);

		foreach([
			'Cash::deletedSale' => [Cash::SELL_SALE, 20.0],
			'Cash::deletedCreditNote' => [Cash::SELL_SALE, -20.0],
			'Cash::deletedInvoice' => [Cash::SELL_INVOICE, 20.0],
			'Cash::deleted' => [Cash::SELL_MANUAL, 20.0],
		] as $success => [$source, $amount]) {

			$eSale = $this->createSale(abs($amount), \Clock::date(), withPayment: FALSE);

			if($amount < 0) {
				$eSale['priceExcludingVat'] = -1 * abs($eSale['priceExcludingVat']);
				\selling\SaleLib::update($eSale, ['priceExcludingVat']);
			}

			$eCash = new Cash([
				'register' => $eRegister,
				'date' => CashUi::getFirstDate(),
				'type' => Cash::CREDIT,
				'source' => $source,
				'amountIncludingVat' => abs($amount),
				'amountExcludingVat' => NULL,
				'hasVat' => FALSE,
				'vat' => NULL,
				'vatRate' => NULL,
			]);

			if($source === Cash::SELL_SALE) {
				$eCash['sale'] = $eSale;
			} else if($source === Cash::SELL_INVOICE) {

				$eInvoice = \selling\InvoiceLib::getNew($this->getStructureFull(), \selling\Invoice::FINAL);
				$eInvoice->merge([
					'customer' => $eSale['customer'],
					'status' => \selling\Invoice::CONFIRMED,
					'cSale' => new \Collection([$eSale]),
					'sales' => [$eSale['id']],
				]);
				\selling\InvoiceLib::create($eInvoice);

				$eCash['invoice'] = \selling\InvoiceLib::getById($eInvoice['id']);

			}

			CashLib::create($eCash);

			$action = $this->executeAction('cash/cash:doDelete', ['id' => $eCash['id'], 'origin' => 'operation'], 'POST');

			$this->assertEquals(\RedirectAction::class, get_class($action), $success.' : retour au cahier');

			if($action instanceof \RedirectAction) {
				$this->assertEquals(CashUi::getMonthUrl($eRegister, $eCash['date']).'&success=cash\\'.$success, new \ReflectionProperty(\RedirectAction::class, 'url')->getValue($action), $success.' : le message dit le geste fait');
			}

		}

	}

	public function testAnOperationOfADeletedRegisterStaysNotFound(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eCash = $this->createCash($eRegister);

		RegisterLib::delete($eRegister);

		$this->assertEquals(Cash::DELETED, CashLib::getById($eCash['id'])['status'], 'décor : le cahier supprimé garde son opération, supprimée');
		$this->assertEquals(\NotExistsAction::class, get_class($this->executeOperation($eCash)), 'l\'opération d\'un cahier supprimé reste introuvable');

	}

	public function testAnOperationOfARegisterWhoseIdWasReusedStaysNotFound(): void {

		$eRegisterDeleted = $this->createRegisterOpen(100.0);
		$eCash = $this->createCash($eRegisterDeleted);

		RegisterLib::delete($eRegisterDeleted);

		// Le cahier qui reprend l'id, comme le décor de `RegisterIdReused`, faute de pouvoir rejouer dans la
		// transaction du test le `rebuild()` qui rend l'id
		$eRegister = new Register([
			'id' => $eRegisterDeleted['id'],
			'paymentMethod' => $this->createMethod(),
		]);

		RegisterLib::create($eRegister);

		// Né après l'opération, ce que la même seconde ne dirait pas : écrit sans build(), qui ne construit pas createdAt
		Register::model()
			->whereId($eRegister['id'])
			->update(['createdAt' => date('Y-m-d H:i:s', strtotime(CashLib::getById($eCash['id'])['createdAt'].' + 1 DAY'))]);

		$this->assertTrue(RegisterLib::getById($eRegisterDeleted['id'])->notEmpty(), 'décor : un cahier porte de nouveau l\'id');

		$this->assertEquals(\NotExistsAction::class, get_class($this->executeOperation($eCash)), 'l\'opération d\'un cahier supprimé ne ramène pas au cahier qui a repris son id');

	}

	private function createCash(Register $eRegister): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => \Clock::date(),
			'type' => Cash::CREDIT,
			'source' => Cash::SELL_MANUAL,
			'amountIncludingVat' => 50.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]);

		CashLib::create($eCash); // Sans build() : il vérifierait le type selon la source et les montants, ici cohérents, et le test ne veut qu'une ligne en brouillon.

		return $eCash;

	}

	private function executeOperation(Cash $eCash): \Action {
		return $this->executeAction('@/cahier-de-caisse/operation/'.$eCash['id'], ['id' => $eCash['id']]);
	}

	/** Exécute la route comme le ferait le navigateur, et rend l'action qu'elle lève. */
	private function executeAction(string $path, array $input, string $method = 'GET'): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		// StructureLib::load() lit REQUEST('structure'), et la page lit GET() ou POST()
		$request = array_map(strval(...), $input) + ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = ($method === 'POST') ? [[], $request, $request] : [$request, [], $request];

		ob_start();

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			throw new \Exception('aucune action');
		} catch(\Action $action) {
			return $action;
		} finally {
			ob_end_clean();
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
