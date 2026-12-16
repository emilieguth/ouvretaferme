<?php
namespace preaccounting;

/**
 * Génération FEC des cagnottes (`FecWalletLib`), par le chemin de l'écran : `ResumeLib::getWallets()`.
 *
 * Le périmètre importable est celui de la page cagnottes : les mouvements manuels et les bons cadeaux,
 * et les règlements par cagnotte une fois rapprochés d'un mouvement bancaire. Invariants par cagnotte :
 * équilibre débit = crédit, et chaque côté égal à la valeur absolue du montant.
 *
 * Le cas tournait sur une autre structure, parce que la 7 n'a aucune cagnotte, et empruntait son client
 * 2577. Deux dépendances pour rien : il créait déjà lui-même les trois cagnottes qu'il éprouve, et
 * seul le client restait à emprunter. Il pose désormais les siennes sur le client du décor, dans la
 * structure de référence, et n'affirme plus sur le nombre de cagnottes que la période contient — un
 * `count() >= 3` que la production suffisait à rendre vrai sans que les trois posées y soient.
 *
 * Les quatre sources sont là ensemble parce qu'elles ne se ventilent pas pareil : un bon cadeau n'est
 * pas un versement, une sortie inverse le sens de l'écriture, et une cagnotte alimentée par règlement
 * passe par un mouvement bancaire, qui est la condition même de son import. Cette dernière était la
 * seule que le fichier tenait de la production et non de lui-même.
 *
 * Lancement : dev/test package=preaccounting file=FecWallet
 */
class FecWalletTest extends FecFixtureTest {

	/** Les sources que l'écran importe sans mouvement bancaire, et le montant posé sur chacune. */
	private const SOURCES_MANUAL = [
		\payment\Wallet::IN_MANUAL => 30.0,
		\payment\Wallet::IN_GIFT_VOUCHER => 50.0,
		\payment\Wallet::OUT_MANUAL => 20.0,
	];

	/** Le versement du client sur sa cagnotte, celui que l'écran n'importe qu'une fois rapproché. */
	private const AMOUNT_PAYMENT = 75.0;

	public function testWalletsAreBalancedAndTotalMatchesAmount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$ids = [];

		foreach(self::SOURCES_MANUAL as $source => $amount) {
			$ids[$source] = $this->createWallet($source, $amount)['id'];
		}

		$ids[\payment\Wallet::IN_PAYMENT] = $this->createWalletPayment(self::AMOUNT_PAYMENT)['id'];

		$eFinancialYear = $this->getFinancialYear();

		$cWallet = ResumeLib::getWallets($this->getStructureAccounting(), $eFinancialYear['startDate'], $eFinancialYear['endDate'])
			->find(fn($eWallet) => in_array((int)$eWallet['id'], $ids));

		$this->assertEquals(count($ids), $cWallet->count(), 'les quatre cagnottes posées sont importables');

		foreach($cWallet as $eWallet) {

			$label = 'cagnotte '.$eWallet['source'];
			$amount = round(abs($eWallet['amount']), 2);
			$totals = $this->totals($eWallet['operations']);

			$this->assertTrue(count($eWallet['operations']) > 0, $label.' génère des lignes');
			$this->assertTrue(abs($totals['debit'] - $totals['credit']) <= 0.005, $label.' équilibrée (D='.$totals['debit'].' C='.$totals['credit'].')');
			$this->assertEquals($amount, $totals['debit'], $label.' total débit = |montant|');
			$this->assertEquals($amount, $totals['credit'], $label.' total crédit = |montant|');

		}

	}

	/**
	 * Une cagnotte du client du décor. Le montant se donne positif quelle que soit la source :
	 * `WalletLib::create()` inverse lui-même celui d'une sortie, et le poser négatif le rendrait positif.
	 */
	private function createWallet(string $source, float $amount): \payment\Wallet {

		$eWallet = new \payment\Wallet([
			'customer' => $this->getCustomer(),
			'structure' => $this->getStructureFull(),
			'source' => $source,
			'amount' => $amount,
		]);

		\payment\WalletLib::create($eWallet);

		return $eWallet;

	}

	/**
	 * Une cagnotte alimentée par un versement du client, rapprochée d'un crédit bancaire.
	 *
	 * Le mouvement bancaire n'est pas décoratif : `ResumeLib::getWallets()` n'importe un IN_PAYMENT que
	 * s'il en porte un, là où les sources manuelles entrent sans condition. `WalletLib::create()` écrit
	 * lui-même le règlement à partir du mode et de la date donnés, et l'associe au mouvement.
	 */
	private function createWalletPayment(float $amount): \payment\Wallet {

		$eWallet = new \payment\Wallet([
			'customer' => $this->getCustomer(),
			'structure' => $this->getStructureFull(),
			'source' => \payment\Wallet::IN_PAYMENT,
			'amount' => $amount,
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $amount, 'Alimentation de cagnotte du décor'),
			'payment' => new \payment\Payment([
				'method' => $this->getMethodTransfer(),
				'paidAt' => \Clock::date(),
			]),
		]);

		\payment\WalletLib::create($eWallet);

		return $eWallet;

	}

}
?>
