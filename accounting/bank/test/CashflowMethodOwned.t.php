<?php
namespace bank;

/**
 * Le moyen de paiement d'une opération bancaire, posé par modification rapide, est un moyen de la structure
 * (`Cashflow::properties()`, étape `owned`).
 *
 * L'opération vit dans la base de sa structure et le moyen dans la base commune : le contrôle du schéma, qui ne lit que
 * la forme de l'identifiant, acceptait celui d'une autre structure. Un rapprochement sans moyen posté reprend celui de
 * l'opération (`Reconciliation::properties()`, étape `known`), et le règlement créé le portait à son tour.
 *
 * Les routes sont exécutées pour de vrai (`\Page::execute`), comme dans `asset/test/QuickAcquisitionVat.t.php`.
 *
 * Lancement : dev/test package=bank file=CashflowMethodOwned
 */
class CashflowMethodOwnedTest extends ReconciliationFixtureTest {

	private function createMethodOwnedBy(\structure\Structure $eStructure, string $status = \payment\Method::ACTIVE): \payment\Method {

		$eMethod = new \payment\Method([
			'structure' => $eStructure,
			'fqn' => NULL,
			'name' => 'Moyen du test '.uniqid(),
			'online' => FALSE,
			'status' => $status,
		]);

		\payment\MethodLib::create($eMethod);

		return $eMethod;

	}

	private function createMethodOther(): \payment\Method {
		return $this->createMethodOwnedBy(new \structure\Structure(['id' => \structure\FixtureLib::F2]));
	}

	/** Une opération qui porte déjà le virement de la structure, pour qu'un refus se distingue d'une valeur restée vide. */
	private function createCashflowWithMethod(): Cashflow {

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement du test des moyens');

		// Par le modèle : le moyen vient de l'import du relevé, et `CashflowLib::update()` le marquerait choisi à la main
		Cashflow::model()
			->whereId($eCashflow)
			->update(['suggestedMethod' => $this->getMethod()]);

		return $eCashflow;

	}

	/** @return array{method: ?int, edited: bool} */
	private function getWritten(Cashflow $eCashflow): array {

		$eCashflowWritten = Cashflow::model()
			->select(['suggestedMethod', 'isSuggestedMethodEdited'])
			->whereId($eCashflow)
			->get();

		return [
			'method' => $eCashflowWritten['suggestedMethod']->empty() ? NULL : $eCashflowWritten['suggestedMethod']['id'],
			'edited' => $eCashflowWritten['isSuggestedMethodEdited'],
		];

	}

	public function testMethodOfAnotherStructureIsRefused(): void {

		$eCashflow = $this->createCashflowWithMethod();
		$written = $this->getWritten($eCashflow);

		$this->assertEquals(\FailAction::class, $this->postQuick($eCashflow, (string)$this->createMethodOther()['id']), 'le moyen d\'une autre structure est refusé');
		$this->assertEquals($written, $this->getWritten($eCashflow), 'et rien n\'est écrit');

	}

	public function testMethodOfTheStructureIsAccepted(): void {

		foreach([\payment\Method::ACTIVE, \payment\Method::INACTIVE] as $status) {

			$eCashflow = $this->createCashflowWithMethod();
			$eMethod = $this->createMethodOwnedBy($this->eStructure, $status);

			$this->assertEquals(\ReloadLayerAction::class, $this->postQuick($eCashflow, (string)$eMethod['id']), 'le moyen de la structure est accepté ('.$status.')');
			$this->assertEquals(['method' => $eMethod['id'], 'edited' => TRUE], $this->getWritten($eCashflow), 'et il est enregistré ('.$status.')');

		}

	}

	/** Un moyen sans structure est un modèle, que chaque structure reçoit en copie : c'est sa copie qu'elle choisit. */
	public function testCommonMethodIsRefused(): void {

		$eCashflow = $this->createCashflowWithMethod();
		$written = $this->getWritten($eCashflow);

		$eMethod = \payment\Method::model()
			->select('id')
			->whereStructure(NULL)
			->whereFqn(\payment\MethodLib::CHECK)
			->get();

		if($this->assertDecorPresent($eMethod->notEmpty(), 'le chèque commun à toutes les structures') === FALSE) {
			return;
		}

		$this->assertEquals(\FailAction::class, $this->postQuick($eCashflow, (string)$eMethod['id']), 'un moyen commun est refusé');
		$this->assertEquals($written, $this->getWritten($eCashflow), 'et rien n\'est écrit');

	}

	public function testUnknownMethodIsRefused(): void {

		$eCashflow = $this->createCashflowWithMethod();
		$written = $this->getWritten($eCashflow);

		// Créé puis supprimé : son identifiant ne désigne plus aucune ligne
		$eMethod = $this->createMethodOwnedBy($this->eStructure);
		\payment\Method::model()->delete($eMethod);

		$this->assertEquals(\FailAction::class, $this->postQuick($eCashflow, (string)$eMethod['id']), 'un identifiant inexistant est refusé');
		$this->assertEquals($written, $this->getWritten($eCashflow), 'et rien n\'est écrit');

	}

	public function testEmptyMethodIsAccepted(): void {

		$eCashflow = $this->createCashflowWithMethod();

		$this->assertEquals(\ReloadLayerAction::class, $this->postQuick($eCashflow, ''), 'le moyen se vide');
		$this->assertEquals(['method' => NULL, 'edited' => TRUE], $this->getWritten($eCashflow), 'et l\'opération n\'en porte plus');

	}

	/** Le rapprochement posté sans moyen reprend celui de l'opération : le règlement créé garde un moyen de la structure. */
	public function testPaymentKeepsAMethodOfTheStructure(): void {

		$eCashflow = $this->createCashflowWithMethod();
		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		$this->postQuick($eCashflow, (string)$this->createMethodOther()['id']);

		$fw = new \FailWatch();

		$eReconciliation = new Reconciliation(['source' => Reconciliation::SALE]);
		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::SALE,
			'cashflow' => $eCashflow['id'],
			'sale' => $eSale['id'],
			'paymentMethod' => '',
			'amount' => self::AMOUNT,
		]);

		$this->assertTrue($fw->ok(), 'le rapprochement sans moyen posté est accepté');

		ReconciliationLib::create($eReconciliation);

		$ePayment = \payment\Payment::model()
			->select(['method' => ['structure']])
			->whereStructure($this->eStructure)
			->whereSale($eSale)
			->get();

		$this->assertTrue($ePayment->notEmpty(), 'le règlement est créé');
		$this->assertEquals($this->eStructure['id'], $ePayment['method']['structure']['id'], 'avec un moyen de la structure');

	}

	private function postQuick(Cashflow $eCashflow, string $method): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		$_GET = [];
		$_POST = [
			'id' => (string)$eCashflow['id'],
			'property' => 'suggestedMethod',
			'suggestedMethod' => $method,
		];
		$_REQUEST = $_POST + ['structure' => (string)static::STRUCTURE];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, '@module/bank/Cashflow/doQuick'), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

}
?>
