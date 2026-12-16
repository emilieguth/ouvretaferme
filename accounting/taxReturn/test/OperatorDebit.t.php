<?php
namespace taxReturn;

/**
 * La quote-part des frais financiers que le compte de l'exploitant débiteur rend non déductible
 * (BOI-BIC-CHG-50-40-20120912, lu mot pour mot le 10/10/2026).
 *
 * Le calcul pur se juge sur les deux exemples du texte (§ 40 et § 50), posés sur leurs périodes en
 * mois. La lecture des écritures se juge sur des cas posés dans la transaction, sur F1, qui ne porte
 * aucune écriture sur le 101, le 108, les emprunts, la banque ni le 661 : les valeurs attendues se
 * calculent à la main sur les jours.
 *
 * Le régime n'entre pas dans le calcul : la liasse ne le demande qu'à une entreprise individuelle en
 * comptabilité complète, et un livre des recettes n'a ni 101 ni 108.
 *
 * Lancement : dev/test package=taxReturn file=OperatorDebit
 */
class OperatorDebitTest extends \account\AccountingTest {

	/**
	 * Exemple 1 (§ 40) : intérêts de 3 000 € et agios de 1 800 €, emprunt de 25 000 € sur l'année et
	 * découvert de 14 000 € à partir du 1er mai, ce qui coupe la deuxième période en avril. Le solde
	 * moyen, débiteur malgré deux périodes créditrices, est retenu parce qu'il est sous les prélèvements.
	 */
	public function testExample1(): void {

		$this->assertEquals(
			['charges' => 4800.0, 'balance' => -4317.0, 'withdrawals' => 49917.0, 'base' => 4317.0, 'loans' => 34333.0, 'amount' => 604, 'isCapped' => FALSE],
			OperatorDebitLib::compute([
				['weight' => 3, 'balance' => 45600.0, 'withdrawals' => 0.0, 'loans' => 25000.0],
				['weight' => 1, 'balance' => -15400.0, 'withdrawals' => 61000.0, 'loans' => 25000.0],
				['weight' => 3, 'balance' => -15400.0, 'withdrawals' => 61000.0, 'loans' => 39000.0],
				['weight' => 2, 'balance' => 16600.0, 'withdrawals' => 29000.0, 'loans' => 39000.0],
				['weight' => 3, 'balance' => -53400.0, 'withdrawals' => 99000.0, 'loans' => 39000.0],
			], 4800.0),
			'exemple 1 du § 40 : 604 €'
		);

	}

	/**
	 * Exemple 2 (§ 50) : le solde d'ouverture ne vient que de pertes, il n'entre pas dans les
	 * prélèvements, qui sont retenus parce qu'ils sont sous le solde. Le texte imprime « – 4 500 » sur la
	 * ligne de total pour un apport : seul + 4 500 rend le solde de −35 100 qu'il annonce.
	 */
	public function testExample2(): void {

		$this->assertEquals(
			['charges' => 4800.0, 'balance' => -21425.0, 'withdrawals' => 4625.0, 'base' => 4625.0, 'loans' => 34333.0, 'amount' => 647, 'isCapped' => FALSE],
			OperatorDebitLib::compute([
				['weight' => 3, 'balance' => -16800.0, 'withdrawals' => 0.0, 'loans' => 25000.0],
				['weight' => 1, 'balance' => -22800.0, 'withdrawals' => 6000.0, 'loans' => 25000.0],
				['weight' => 3, 'balance' => -22800.0, 'withdrawals' => 6000.0, 'loans' => 39000.0],
				['weight' => 2, 'balance' => -25800.0, 'withdrawals' => 9000.0, 'loans' => 39000.0],
				['weight' => 3, 'balance' => -21300.0, 'withdrawals' => 4500.0, 'loans' => 39000.0],
			], 4800.0),
			'exemple 2 du § 50 : 647 €'
		);

	}

	public function testCreditBalance(): void {

		$result = OperatorDebitLib::compute([
			['weight' => 6, 'balance' => 10000.0, 'withdrawals' => 0.0, 'loans' => 20000.0],
			['weight' => 6, 'balance' => -2000.0, 'withdrawals' => 12000.0, 'loans' => 20000.0],
		], 1000.0);

		$this->assertEquals([4000.0, 0], [$result['balance'], $result['amount']], 'solde moyen créditeur, rien à réintégrer malgré six mois débiteurs');

	}

	public function testCreditCharges(): void {

		$result = OperatorDebitLib::compute([
			['weight' => 12, 'balance' => -50000.0, 'withdrawals' => 50000.0, 'loans' => 10000.0],
		], -100.0);

		$this->assertEquals([0, FALSE], [$result['amount'], $result['isCapped']], 'des intérêts remboursés plus qu\'il n\'en est payé ne rendent rien non déductible');

	}

	public function testCappedAtCharges(): void {

		$result = OperatorDebitLib::compute([
			['weight' => 12, 'balance' => -50000.0, 'withdrawals' => 50000.0, 'loans' => 10000.0],
		], 1000.0);

		$this->assertEquals([1000, TRUE], [$result['amount'], $result['isCapped']], 'jamais plus que les charges, même quand le débit dépasse les prêts');

	}

	/**
	 * Une EI sans rien à réintégrer laisse FP vide, sauf quand l'ouverture inconnue demande de corriger
	 * la ligne (notice 2139, FP).
	 */
	public function testLineAmount(): void {

		$this->assertEquals(
			[NULL, 0, 668],
			[
				OperatorDebitLib::getLineAmount(['amount' => 0, 'isOpeningUnknown' => FALSE]),
				OperatorDebitLib::getLineAmount(['amount' => 0, 'isOpeningUnknown' => TRUE]),
				OperatorDebitLib::getLineAmount(['amount' => 668, 'isOpeningUnknown' => FALSE]),
			],
			'rien à réintégrer, pas de ligne ; une ouverture inconnue la garde à 0'
		);

	}

	/**
	 * Un emprunt de 36 500 € repris à l'ouverture, sur la banque, puis un prélèvement de 73 000 € le
	 * 02/07 qui met la banque à découvert de 36 500 €, et 1 000 € d'intérêts payés le 31/12.
	 * Sur 365 jours, le 02/07 laisse 183 jours :
	 * - solde et prélèvements moyens = 73 000 × 183 / 365 = 36 600 ;
	 * - découvert moyen = (36 500 × 182 + 37 500 × 1) / 365 = 18 302,74, du 02/07 au 30/12 puis le
	 *   jour des intérêts, et prêts moyens 36 500 + 18 302,74, soit 54 803 ;
	 * - quote-part = 1 000 × 36 600 / 54 803 = 667,85, soit 668.
	 */
	public function testByFinancialYear(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->write($eFinancialYear, '2026-01-01', ['512' => -36500.0, '1641' => 36500.0], opening: TRUE);
		$this->write($eFinancialYear, '2026-07-02', ['108' => -73000.0, '512' => 73000.0]);
		$this->write($eFinancialYear, '2026-12-31', ['6611' => -1000.0, '512' => 1000.0]);

		$result = OperatorDebitLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(
			['charges' => 1000.0, 'balance' => -36600.0, 'withdrawals' => 36600.0, 'loans' => 54803.0, 'amount' => 668],
			array_intersect_key($result, array_flip(['charges', 'balance', 'withdrawals', 'loans', 'amount'])),
			'calcul au jour le jour sur les écritures'
		);

		$this->assertEquals(
			[
				['2026-01-01', '2026-07-01', 182],
				['2026-07-02', '2026-12-30', 182],
				['2026-12-31', '2026-12-31', 1],
			],
			array_map(fn(array $period) => [$period['from'], $period['to'], $period['weight']], $result['periods']),
			'une période par date de mouvement, bornée au jour qui précède le suivant'
		);

	}

	/**
	 * Une reprise de FEC ouvre l'exercice par des écritures `isOpening` sans la lettre des à-nouveaux
	 * (OperationLib::applyOpening()) : leur débit du 108 est un solde d'ouverture, pas un prélèvement du
	 * premier jour. 2025 n'a rien prélevé, donc aucune part de ce débit ne vient des prélèvements.
	 */
	public function testOpeningFromFec(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->write($eFinancialYear, '2026-01-01', ['108' => -10000.0, '512' => 10000.0]);

		// Posé hors build() : createFromValues() ne construit pas isOpening, que seule une reprise de FEC
		// écrit, et c'est cet état que le cas éprouve
		\journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereDocument('IN', ['TEST-108', 'TEST-512'])
			->update(['isOpening' => TRUE]);

		$result = OperatorDebitLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(
			[-10000.0, 0.0, 0.0, FALSE],
			[$result['balance'], $result['withdrawals'], $result['openingWithdrawals'], $result['isOpeningUnknown']],
			'le débit d\'ouverture fait le solde, sans compter comme prélèvement'
		);

	}

	/**
	 * Une période se borne au jour qui précède le mouvement suivant, y compris quand elle traverse le
	 * passage à l'heure d'été, le 29/03/2026.
	 */
	public function testPeriodAcrossSummerTime(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->write($eFinancialYear, '2026-03-30', ['108' => -1000.0, '512' => 1000.0]);

		$result = OperatorDebitLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(
			[['2026-01-01', '2026-03-29', 88], ['2026-03-30', '2026-12-31', 277]],
			array_map(fn(array $period) => [$period['from'], $period['to'], $period['weight']], $result['periods']),
			'le 29/03 clôt la première période'
		);

	}

	/**
	 * 6612 est un intérêt d'emprunt au plan agricole, la fiducie au plan général ; 6616 porte des
	 * participations au plan agricole, des agios au plan général ; 6617 n'est un prêt dans aucun des deux.
	 */
	public function testChargesByPlan(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->write($eFinancialYear, '2026-03-01', ['6612' => -300.0, '6616' => -50.0, '6617' => -200.0, '6618' => -100.0, '512' => 650.0]);

		$result = OperatorDebitLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(400.0, $result['charges'], 'plan agricole : 6612 et 6618, ni 6616 ni 6617');
		$this->assertEquals(
			[\account\AccountLabelLib::pad('6612') => ['amount' => 300.0, 'hasDiscount' => FALSE], \account\AccountLabelLib::pad('6618') => ['amount' => 100.0, 'hasDiscount' => FALSE]],
			$result['accounts'],
			'plan agricole : le détail compte par compte'
		);

		$eFinancialYear['plan'] = \financialYear\FinancialYear::GENERAL;

		$result = OperatorDebitLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(150.0, $result['charges'], 'plan général : 6616 et 6618, ni la fiducie ni les obligations cautionnées');
		$this->assertEquals(
			[\account\AccountLabelLib::pad('6616') => TRUE, \account\AccountLabelLib::pad('6618') => FALSE],
			array_map(fn(array $account) => $account['hasDiscount'], $result['accounts']),
			'plan général : seul 6616 mêle l\'escompte aux agios'
		);

	}

	/**
	 * Une charge d'intérêts passée au 661 sans subdivision entre dans les charges dans les deux plans (§ 10).
	 * Son numéro écrit, 66100000, est celui que la racine 6610 retient.
	 */
	public function testChargesOnBare661(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->write($eFinancialYear, '2026-03-01', ['661' => -300.0, '512' => 300.0]);

		$this->assertEquals(300.0, OperatorDebitLib::getByFinancialYear($eFinancialYear)['charges'], 'plan agricole : le 661 nu');

		$eFinancialYear['plan'] = \financialYear\FinancialYear::GENERAL;

		$this->assertEquals(300.0, OperatorDebitLib::getByFinancialYear($eFinancialYear)['charges'], 'plan général : le 661 nu');

	}

	/**
	 * La part d'ouverture due aux prélèvements se reprend d'un exercice sur l'autre (remarque du § 50).
	 * 2024 est le premier exercice de F1 : il n'a pas d'historique, et son débit d'ouverture de 2 000 €
	 * compte pour 0. 2025 prélève 5 000 € et apporte
	 * 1 000 €, soit 4 000 € nets ; 2026 s'ouvre sur un 108 débiteur de 10 000 €, dont 4 000 € seulement
	 * viennent des prélèvements.
	 */
	public function testOpeningWithdrawalsChain(): void {

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$this->write($eFinancialYear2024, '2024-01-01', ['108' => -2000.0, '512' => 2000.0], opening: TRUE);
		$this->write($eFinancialYear2025, '2025-04-01', ['108' => -5000.0, '512' => 5000.0]);
		$this->write($eFinancialYear2025, '2025-09-01', ['108' => 1000.0, '512' => -1000.0]);
		$this->write($eFinancialYear2026, '2026-01-01', ['108' => -10000.0, '512' => 10000.0], opening: TRUE);

		$result2024 = OperatorDebitLib::getByFinancialYear($eFinancialYear2024);
		$result2026 = OperatorDebitLib::getByFinancialYear($eFinancialYear2026);

		$this->assertEquals(
			[TRUE, 0.0, TRUE, FALSE, 4000.0],
			[$result2024['isOpeningUnknown'], $result2024['openingWithdrawals'], $result2024['eFinancialYearFirst']->empty(), $result2026['isOpeningUnknown'], $result2026['openingWithdrawals']],
			'2024 sans historique, son débit d\'ouverture compté à 0, 2026 reprend les 4 000 € nets de 2025 et non les 10 000 € du solde'
		);

	}

	/**
	 * La part inconnue du premier exercice suit les suivants tant qu'elle peut changer le montant.
	 * 2024 s'ouvre sur 2 000 € de débit inconnu et prélève 500 € ; 2025 s'ouvre sur 2 500 €, dont
	 * 500 € seulement sont connus : les 2 000 € restants peuvent venir de prélèvements anciens.
	 * 2025 prélève 3 000 € ; 2026 s'ouvre sur 3 000 €, que les 3 500 € connus couvrent : la part
	 * inconnue n'y change plus rien.
	 */
	public function testOpeningUnknownChain(): void {

		$eFinancialYear2024 = $this->financialYearByYear('2024');
		$eFinancialYear2025 = $this->financialYearByYear('2025');
		$eFinancialYear2026 = $this->financialYearByYear('2026');

		$this->write($eFinancialYear2024, '2024-01-01', ['108' => -2000.0, '512' => 2000.0], opening: TRUE);
		$this->write($eFinancialYear2024, '2024-03-01', ['108' => -500.0, '512' => 500.0]);
		$this->write($eFinancialYear2025, '2025-01-01', ['108' => -2500.0, '512' => 2500.0], opening: TRUE);
		$this->write($eFinancialYear2025, '2025-06-01', ['108' => -3000.0, '512' => 3000.0]);
		$this->write($eFinancialYear2026, '2026-01-01', ['108' => -3000.0, '512' => 3000.0], opening: TRUE);

		$result2025 = OperatorDebitLib::getByFinancialYear($eFinancialYear2025);
		$result2026 = OperatorDebitLib::getByFinancialYear($eFinancialYear2026);

		$this->assertEquals(
			[TRUE, 500.0, $eFinancialYear2024['id'], FALSE, 3000.0, TRUE],
			[$result2025['isOpeningUnknown'], $result2025['openingWithdrawals'], $result2025['eFinancialYearFirst']['id'], $result2026['isOpeningUnknown'], $result2026['openingWithdrawals'], $result2026['eFinancialYearFirst']->empty()],
			'2025 garde l\'avertissement de 2024, 2 000 € de son débit restant inexpliqués, 2026 le perd, son débit étant couvert'
		);

	}

	/**
	 * Des lignes d'une même pièce, montant signé, crédit positif. Un à-nouveau se reconnaît à la lettre
	 * finale de son hash, que le calcul lit comme le reste du produit.
	 */
	private function write(\financialYear\FinancialYear $eFinancialYear, string $date, array $lines, bool $opening = FALSE): void {

		$hash = \journal\OperationLib::generateHash($opening ? \journal\JournalSetting::HASH_LETTER_RETAINED : \journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as $class => $amount) {

			$class = (string)$class;

			$values = [
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => $date,
				'paymentDate' => NULL,
				'description' => 'TEST '.$class,
				'document' => 'TEST-'.$class,
				'amount' => abs($amount),
				'type' => ($amount > 0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
			];

			if($eFinancialYear->isClosed()) {
				// Écrit hors build() : il refuse un exercice clos, et le cas a besoin des mouvements d'un
				// exercice précédent, que le produit a écrits avant la clôture
				$eOperation = new \journal\Operation(['financialYear' => $eFinancialYear, 'journalCode' => new \journal\JournalCode(['id' => $values['journalCode']])] + $values);
				$eOperation['occurredAt'] ??= $eOperation['date'];
				\journal\Operation::model()->insert($eOperation);
			} else {
				\journal\OperationLib::createFromValues($values);
			}

		}

	}

}
?>
