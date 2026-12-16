<?php
namespace vat;

/**
 * Les pièces listées sous la ligne des livraisons à soi-même (`RawLib::getWithdrawals()`), et la forme qui choisit
 * leur texte (`RawLib::getWithdrawalsForCerfa()`).
 *
 * Les pièces sont posées à la main, sur le modèle de celles relevées en dev le 2026-11-17 (cadrage du lot) : un
 * associé débité contre une vente et sa TVA, un exploitant débité contre une valeur d'autoconsommation sans TVA.
 * Les pièces écartées sont celles où le 108 ou le 455 n'est qu'un moyen de règlement parmi d'autres (un second
 * débit, ou un crédit de banque), et celle que l'outil d'autoconsommation a écrite, que la ligne compte déjà.
 *
 * Le régime compte dans `getWithdrawalsForCerfa()`, qui ne liste rien au livre des recettes (axe écarté, docblock de
 * `getWithdrawals()`) : le cas de la forme parcourt les régimes. La requête elle-même ne lit ni le mode de tenue ni
 * l'assujettissement.
 *
 * Lancement : dev/test package=vat file=RawWithdrawal
 */
class RawWithdrawalTest extends \account\AccountingTest {

	const DATE = '2026-08-19'; // fenêtre isolée : le décor ne pose aucune écriture sur F1

	private function search(): \Search {
		return new \Search([
			'minDate' => self::DATE,
			'maxDate' => self::DATE,
			'financialYear' => new \financialYear\FinancialYear(),
		]);
	}

	/**
	 * Une pièce, ligne par ligne : [compte, type, montant].
	 */
	private function insertPiece(array $lines): string {

		$hash = \journal\OperationLib::generateHash();

		foreach($lines as [$account, $type, $amount]) {

			// Hors build() : le cas pose les comptes et les sens exacts d'une pièce passée à la main ou reprise d'un FEC,
			// sans la saisie qui les construirait ; la transaction de la méthode emporte les lignes.
			$eOperation = new \journal\Operation([
				'financialYear' => $this->financialYearByYear('2026'),
				'accountNumber' => $account,
				'accountLabel' => \account\AccountLabelLib::pad($account),
				'date' => self::DATE,
				'description' => 'Prélèvement',
				'amount' => $amount,
				'type' => $type,
				'vatRate' => 0.00,
				'vatRule' => NULL,
				'hash' => $hash,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		return $hash;

	}

	public function testPiecesKeptAndDiscarded(): void {

		$debit = \journal\Operation::DEBIT;
		$credit = \journal\Operation::CREDIT;

		$this->assertEquals([], RawLib::getWithdrawals($this->search()), 'aucune pièce ce jour-là avant le cas');

		// Associé débité contre une vente et sa TVA : 831,00 + 45,71 = 876,71
		$this->insertPiece([['4551', $debit, 876.71], ['7012', $credit, 831.00], ['44571', $credit, 45.71]]);

		// Exploitant débité contre une valeur d'autoconsommation, sans TVA
		$this->insertPiece([['108', $debit, 500.00], ['73', $credit, 500.00]]);

		// Règlement : la vente est encaissée en partie en banque, le 108 n'en paie qu'une part
		$this->insertPiece([['512', $debit, 100.00], ['108', $debit, 200.00], ['7011', $credit, 285.71], ['44571', $credit, 14.29]]);

		// Règlement : un crédit de banque dans la pièce
		$this->insertPiece([['108', $debit, 1400.00], ['512', $credit, 1284.10], ['7011', $credit, 109.86], ['44571', $credit, 6.04]]);

		// L'outil d'autoconsommation, reconnu à son hash : la ligne la compte déjà
		$hashSelfConsumption = $this->insertPiece([['108', $debit, 300.00], ['73', $credit, 300.00]]);

		// Hors build() : la valeur d'autoconsommation est posée telle que `SelfConsumptionLib::write()` la laisse après
		// passage, avec son hash, sans le formulaire de clôture ni le client de la base commune qu'il exigerait.
		$eSelfConsumption = new \financialYear\SelfConsumption([
			'financialYear' => $this->financialYearByYear('2026'),
			'customer' => new \selling\Customer(['id' => 1]),
			'vatRate' => 0.0,
			'periodEnd' => self::DATE,
			'value' => 300.00,
			'hash' => $hashSelfConsumption,
		]);

		\financialYear\SelfConsumption::model()->insert($eSelfConsumption);

		$withdrawals = RawLib::getWithdrawals($this->search());

		$this->assertEquals(2, count($withdrawals), 'les deux prélèvements possibles, ni les règlements ni l\'outil');

		$byAmount = array_column($withdrawals, NULL, 'amount');

		$this->assertEquals(
			['date' => self::DATE, 'debit' => [\account\AccountLabelLib::pad('4551')], 'credit' => [\account\AccountLabelLib::pad('44571'), \account\AccountLabelLib::pad('7012')], 'amount' => 831.00, 'vat' => 45.71],
			$byAmount['831'] ?? [],
			'la vente de l\'associé, montant hors taxe et TVA séparés'
		);

		$this->assertEquals(
			['date' => self::DATE, 'debit' => [\account\AccountLabelLib::pad('108')], 'credit' => [\account\AccountLabelLib::pad('73')], 'amount' => 500.00, 'vat' => 0.0],
			$byAmount['500'] ?? [],
			'l\'autoconsommation passée à la main, sans TVA'
		);

	}

	/**
	 * La forme choisit le texte : l'entreprise individuelle (catégorie 1000) a sa dispense, la société non, et le GAEC
	 * a le sien, qui donne les deux lectures (code rural et de la pêche maritime, art. L. 323-13). La CA3
	 * n'a pas de ligne dédiée, et le livre des recettes n'est pas relu pour ce cas : rien à lister.
	 */
	public function testFormAndCerfa(): void {

		$this->insertPiece([['4551', \journal\Operation::DEBIT, 120.00], ['7012', \journal\Operation::CREDIT, 120.00]]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$expected = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING) ? 1 : 0;

			// L'exercice réel, dont `isCashReceipts()` exige l'existence, avec la forme et le régime du cas posés sur une copie
			$eFinancialYearIndividual = clone $this->financialYearByYear('2026');
			$eFinancialYearIndividual['accountingMode'] = $accountingMode;
			$eFinancialYearIndividual['legalCategory'] = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

			$eFinancialYearCompany = clone $this->financialYearByYear('2026');
			$eFinancialYearCompany['accountingMode'] = $accountingMode;
			$eFinancialYearCompany['legalCategory'] = \structure\StructureSetting::CATEGORIE_EARL;

			$eFinancialYearGaec = clone $this->financialYearByYear('2026');
			$eFinancialYearGaec['accountingMode'] = $accountingMode;
			$eFinancialYearGaec['legalCategory'] = \structure\StructureSetting::CATEGORIE_GAEC;

			$individual = RawLib::getWithdrawalsForCerfa(Declaration::CA12A, $eFinancialYearIndividual, $this->search());
			$this->assertEquals([TRUE, FALSE], [$individual['isIndividual'], $individual['isGaec']], $label.' : entreprise individuelle');
			$this->assertEquals($expected, count($individual['pieces']), $label.' : 3517-AGR');

			$company = RawLib::getWithdrawalsForCerfa(Declaration::CA12, $eFinancialYearCompany, $this->search());
			$this->assertEquals([FALSE, FALSE], [$company['isIndividual'], $company['isGaec']], $label.' : société');
			$this->assertEquals($expected, count($company['pieces']), $label.' : 3517-S');

			foreach([Declaration::CA12A, Declaration::CA12] as $cerfa) {
				$gaec = RawLib::getWithdrawalsForCerfa($cerfa, $eFinancialYearGaec, $this->search());
				$this->assertEquals([FALSE, TRUE], [$gaec['isIndividual'], $gaec['isGaec']], $label.' : GAEC, '.$cerfa);
				$this->assertEquals($expected, count($gaec['pieces']), $label.' : GAEC, pièces, '.$cerfa);
			}

			$this->assertEquals([], RawLib::getWithdrawalsForCerfa(Declaration::CA3, $eFinancialYearCompany, $this->search())['pieces'], $label.' : CA3');

		});

	}

}
