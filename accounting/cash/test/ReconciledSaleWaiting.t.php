<?php
namespace cash;

/**
 * Un règlement de vente déjà rapproché en banque n'a plus rien à faire au cahier de caisse.
 *
 * Correctif M3 du chantier des virements de marché (architecte du 23/09/2026, 07:42) : la branche `SELL_SALE`
 * de `SuggestionLib::getWaiting()` ne filtrait que `cashStatus = WAITING`, et un règlement porteur d'un
 * `cashflow` restait proposé au cahier, 723 ventes et 5 marchés sur la copie de production du 23/09. Le trou
 * se ferme par `NOT PaymentMarketLib::getTakenCondition('m1')`, la lecture de « pris » que le dépôt nomme
 * déjà pour l'éclatement des marchés, et non par un `cashflow IS NULL` de plus écrit à la main.
 *
 * Depuis le 27/10, `SuggestionLib::getModule()` écarte aussi de cette branche tout règlement porteur d'un
 * `cashflow` : les deux lectures se recouvrent, et le fichier tient ce que le cahier propose, pas l'une d'elles.
 * Un rouge ici ne désigne donc pas `getTakenCondition()` seule.
 *
 * Le rapprochement se pose par le panneau, `build()` puis `ReconciliationLib::create()`, et se défait par
 * `ReconciliationLib::delete()` : le cahier lit l'état qu'écrivent ces gestes, et non une colonne posée à la main.
 *
 * Lancement : dev/test package=cash file=ReconciledSaleWaiting
 */
class ReconciledSaleWaitingTest extends RegisterFixtureTest {

	/**
	 * Un mode tenu à la main, posé par le décor : ce que le fichier tient vaut pour tout mode que lit un
	 * cahier, et le mode d'un partenaire porterait les règlements réels de la structure.
	 */
	protected function getMethod(): \payment\Method {

		return $this->once('method', fn() => $this->createMethod());

	}

	/** Ce que le cahier propose parmi les ventes du décor, lu comme la pile du cahier le lit. */
	private function getWaitingIds(Register $eRegister, array $sales): array {

		$probe = new class extends SuggestionLib {
			public static function ids(Register $eRegister, array $sales): array {
				return self::getWaiting(Cash::SELL_SALE, NULL, eRegister: $eRegister)
					->where('m1.sale', 'IN', $sales)
					->getCollection()
					->getColumn('reference');
			}
		};

		$ids = $probe::ids($eRegister, $sales);
		sort($ids);

		return $ids;

	}

	/** Les règlements des ventes du décor sur un mode, dans l'ordre de leur création. */
	private function getPaymentIds(array $sales, \payment\Method $eMethod): array {

		return \payment\Payment::model()
			->select('id')
			->whereSale('IN', $sales)
			->whereMethod($eMethod)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->getIds();

	}

	/** Le règlement tel que le rapprochement le prend. */
	private function getPayment(int $id): \payment\Payment {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereId($id)
			->get();

	}

	/**
	 * La vente rapprochée sort, sa jumelle reste, et la vente rapprochée revient une fois le rapprochement
	 * défait : sans ce dernier tour, une lecture qui ne rendrait rien serait verte pour la mauvaise raison.
	 */
	public function testReconciledSaleLeavesTheRegister(): void {

		$eRegister = $this->createRegisterOpen();

		$eSaleReconciled = $this->createSale(12.50, \Clock::date());
		$eSaleWaiting = $this->createSale(23.40, \Clock::date());

		$sales = [$eSaleReconciled['id'], $eSaleWaiting['id']];
		[$paymentReconciled, $paymentWaiting] = $this->getPaymentIds($sales, $this->getMethod());

		$this->assertEquals([$paymentReconciled, $paymentWaiting], $this->getWaitingIds($eRegister, $sales), 'les deux ventes du décor sont proposées au cahier avant tout rapprochement');

		$eReconciliation = $this->reconciliateSalePayment($this->getPayment($paymentReconciled), 'la vente à 12,50 €');

		if($eReconciliation->empty()) {
			return;
		}

		$ids = $this->getWaitingIds($eRegister, $sales);

		$this->assertFalse(in_array($paymentReconciled, $ids), 'règlement '.$paymentReconciled.' rapproché en banque et encore proposé au cahier');
		$this->assertTrue(in_array($paymentWaiting, $ids), 'sa jumelle sans rapprochement reste proposée');

		\bank\ReconciliationLib::delete($eReconciliation);

		$this->assertEquals([$paymentReconciled, $paymentWaiting], $this->getWaitingIds($eRegister, $sales), 'rapprochement défait : la vente est de nouveau proposée');

	}

	/**
	 * Un marché entier se tient au cahier par son groupé, jamais par ses ventes de caisse. Une fois le groupé
	 * rapproché en banque, il est pris, et le cahier ne propose plus rien du marché : ni ses ventes de caisse,
	 * le marché restant entier (`PaymentMarketLib::getSplitCondition()`), ni le groupé lui-même, qui porte
	 * désormais un `cashflow`.
	 *
	 * Le marché se tient sur le mode du décor : un cahier ne tient jamais un mode de `MethodLib::BANK`
	 * (`MethodLib::getForCash()`), et le panneau ne rapproche le groupé que d'un marché clos et entier.
	 */
	public function testReconciledGroupHoldsItsMarket(): void {

		$eRegister = $this->createRegisterOpen();

		$eSaleMarket = $this->createMarket([8.90, 45.00], \Clock::date());

		$sales = \selling\SaleLib::getByParent($eSaleMarket, FALSE)->getIds();
		$sales[] = $eSaleMarket['id'];

		$ePaymentGroup = $this->getMarketPaymentGroup($eSaleMarket);

		$this->assertEquals(2, count($this->getMarketSalePayments($eSaleMarket)), 'le décor pose deux règlements de vente de caisse');
		$this->assertEquals([$ePaymentGroup['id']], $this->getWaitingIds($eRegister, $sales), 'marché entier : son groupé est proposé au cahier, jamais ses ventes de caisse');

		if($this->reconciliateSalePayment($ePaymentGroup, 'le groupé du marché')->empty()) {
			return;
		}

		$this->assertEquals([], $this->getWaitingIds($eRegister, $sales), 'groupé rapproché en banque : ni lui ni ses ventes de caisse ne sont proposés, trouvé '.implode(', ', $this->getWaitingIds($eRegister, $sales)));

	}

}
?>
