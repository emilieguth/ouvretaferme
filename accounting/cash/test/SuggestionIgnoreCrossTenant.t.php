<?php
namespace cash;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Le cahier peut-il écarter de ses suggestions le règlement d'une autre structure ?
 *
 * `SuggestionLib::ignore()` pose `cashStatus = IGNORED` sur la ligne que désigne l'identifiant posté.
 * Quatre de ses cinq sources lisent `payment\Payment`, qui vit dans la base commune : l'écriture ne
 * portait aucune borne de structure, quand les lectures de `getWaiting()` en portent une depuis toujours.
 * Un POST forgé sortait donc des suggestions d'un autre parc le règlement de son choix, définitivement et
 * sans trace chez lui, puisque la journalisation s'écrit dans la base de celui qui pose le geste.
 *
 * La cinquième source, `bank\Cashflow`, vit dans la base de la structure connectée et ne porte pas de
 * colonne `structure` : la borne ne s'y pose pas, et le troisième cas le tient, sans quoi la correction
 * fermerait le cahier à ses propres mouvements bancaires.
 *
 * `SuggestionLib::cancelIgnore()` défait le geste et porte la même borne : les trois derniers cas la
 * tiennent dans ce sens-là.
 *
 * Le témoin étranger s'écrit par le modèle, la seule écriture que ce fichier se permet hors d'un Lib :
 * `SaleLib::create()` connecte la structure du document et migre sa base si elle ne l'est pas, ce qui
 * validerait la transaction de la méthode. `Sale` et `Payment` vivent dans la base commune, où la
 * structure est une colonne, donc le rollback l'emporte.
 *
 * Lancement : dev/test package=cash file=SuggestionIgnoreCrossTenant
 */
class SuggestionIgnoreCrossTenantTest extends RegisterFixtureTest {

	use \structure\StructureConnectionFixture;

	const AMOUNT = 63.40;

	/**
	 * Aucun cas ne lit de cahier : `ignore()` n'en demande pas. Le mode neuf du décor suffit donc, et
	 * dispense des décors de partenaire, dont la connexion se déplace le temps de la transaction.
	 */
	protected function getMethod(): \payment\Method {

		return $this->once('method', fn() => $this->createMethod());

	}

	/**
	 * N'importe quelle autre structure convient, seule son identité compte : la clé étrangère du règlement
	 * demande qu'elle existe, et rien ne s'y écrit.
	 */
	private function getStructureForeign(): \structure\Structure {

		return $this->once('structureForeign', fn() => \structure\Structure::model()
			->select(['id'])
			->whereId('!=', static::STRUCTURE)
			->sort(['id' => SORT_ASC])
			->get());

	}

	private function requireStructureForeign(): bool {

		return $this->assertTrue($this->getStructureForeign()->notEmpty(), 'la base porte une autre structure que la '.static::STRUCTURE.', pour y poser le témoin');

	}

	/** Le règlement de la vente du décor, celui que le cahier propose. */
	private function createPaymentOwn(): \payment\Payment {

		$eSale = $this->createSale(self::AMOUNT, \Clock::date());

		return \payment\Payment::model()
			->select('id')
			->whereSale($eSale)
			->sort(['id' => SORT_ASC])
			->get();

	}

	/**
	 * Le jumeau du précédent chez une autre structure : même source, même mode, payé du jour, en attente
	 * de caisse. La structure est la seule chose qui doive l'écarter, et c'est elle qui manquait.
	 */
	private function createPaymentForeign(): \payment\Payment {

		$eStructureForeign = $this->getStructureForeign();

		$eSale = new \selling\Sale([
			'structure' => $eStructureForeign,
			'profile' => \selling\Sale::SALE,
			'taxes' => \selling\Sale::INCLUDING,
			'type' => \selling\Customer::PRIVATE,
			'hasVat' => TRUE,
			'priceExcludingVat' => round(self::AMOUNT / 1.055, 2),
			'priceIncludingVat' => self::AMOUNT,
			'preparationStatus' => \selling\Sale::DELIVERED,
			'deliveredAt' => \Clock::date(),
		]);

		$eMethod = $this->getMethod();

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::SALE,
			'sale' => $eSale,
			'structure' => $eStructureForeign,
			'amountIncludingVat' => self::AMOUNT,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'status' => \payment\Payment::PAID,
			'cashStatus' => \payment\Payment::WAITING,
			'paidAt' => \Clock::date(),
		]);

		// Sous sa structure, comme ses écrans l'écrivent : la vente et le règlement vivent dans la base commune
		$this->asConnected($eStructureForeign, function() use($eSale, $ePayment) {
			\selling\Sale::model()->insert($eSale);
			\payment\Payment::model()->insert($ePayment);
		});

		return $ePayment;

	}

	private function getPaymentCashStatus(int $paymentId): string {

		return \payment\Payment::model()
			->select('cashStatus')
			->whereId($paymentId)
			->get()['cashStatus'];

	}

	public function testOwnPaymentIsIgnored(): void {

		$this->setAdminOnline();

		$ePayment = $this->createPaymentOwn();

		$this->assertEquals(\payment\Payment::WAITING, $this->getPaymentCashStatus($ePayment['id']), 'le règlement de la vente est en attente de caisse');

		SuggestionLib::ignore(Cash::SELL_SALE, $ePayment['id']);

		$this->assertEquals(\payment\Payment::IGNORED, $this->getPaymentCashStatus($ePayment['id']), 'le règlement de la structure s\'écarte');

	}

	public function testForeignPaymentIsNotIgnored(): void {

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		$this->setAdminOnline();

		$ePayment = $this->createPaymentForeign();

		SuggestionLib::ignore(Cash::SELL_SALE, $ePayment['id']);

		$this->assertEquals(\payment\Payment::WAITING, $this->getPaymentCashStatus($ePayment['id']), 'le règlement d\'une autre structure reste en attente de caisse');

	}

	/**
	 * Contrôle de la correction elle-même : la borne s'arrête à la base commune. Un mouvement bancaire
	 * vit dans la base de la structure connectée, et lui demander une colonne `structure` qu'il ne porte
	 * pas lèverait, ce qu'aucune assertion sur un refus ne dirait.
	 */
	public function testOwnBankCashflowIsIgnored(): void {

		$this->setAdminOnline();

		$eCashflow = $this->createCashflow(\bank\Cashflow::DEBIT, self::AMOUNT, 'Mouvement du cas inter-structures');

		SuggestionLib::ignore(Cash::BANK_CASHFLOW, $eCashflow['id']);

		$eCashflowRead = \bank\Cashflow::model()
			->select('cashStatus')
			->whereId($eCashflow['id'])
			->get();

		$this->assertEquals(\bank\Cashflow::IGNORED, $eCashflowRead['cashStatus'], 'le mouvement bancaire de la structure s\'écarte toujours');

	}

	public function testOwnPaymentIgnoreIsCancelled(): void {

		$this->setAdminOnline();

		$ePayment = $this->createPaymentOwn();

		SuggestionLib::ignore(Cash::SELL_SALE, $ePayment['id']);
		SuggestionLib::cancelIgnore(Cash::SELL_SALE, $ePayment['id']);

		$this->assertEquals(\payment\Payment::WAITING, $this->getPaymentCashStatus($ePayment['id']), 'le règlement écarté de la structure revient en attente de caisse');

	}

	public function testForeignPaymentIgnoreIsNotCancelled(): void {

		if($this->requireStructureForeign() === FALSE) {
			return;
		}

		$this->setAdminOnline();

		$ePayment = $this->createPaymentForeign();

		// Le témoin est écarté chez lui : ignore() refuse de le faire depuis la structure du décor, ce
		// que testForeignPaymentIsNotIgnored() prouve
		$this->asConnected($this->getStructureForeign(), fn() => \payment\Payment::model()->update($ePayment, ['cashStatus' => \payment\Payment::IGNORED]));

		SuggestionLib::cancelIgnore(Cash::SELL_SALE, $ePayment['id']);

		$this->assertEquals(\payment\Payment::IGNORED, $this->getPaymentCashStatus($ePayment['id']), 'le règlement écarté d\'une autre structure reste écarté');

	}

	public function testOwnBankCashflowIgnoreIsCancelled(): void {

		$this->setAdminOnline();

		$eCashflow = $this->createCashflow(\bank\Cashflow::DEBIT, self::AMOUNT, 'Mouvement du cas inter-structures');

		SuggestionLib::ignore(Cash::BANK_CASHFLOW, $eCashflow['id']);
		SuggestionLib::cancelIgnore(Cash::BANK_CASHFLOW, $eCashflow['id']);

		$eCashflowRead = \bank\Cashflow::model()
			->select('cashStatus')
			->whereId($eCashflow['id'])
			->get();

		$this->assertEquals(\bank\Cashflow::WAITING, $eCashflowRead['cashStatus'], 'le mouvement bancaire écarté de la structure revient en attente de caisse');

	}

}
?>
