<?php
namespace financialYear;

/**
 * Le type de comptabilité selon le régime fiscal et la tenue, tel que build() le pose :
 * l'engagement est imposé au réel normal (CGI art. 72 à 73 E), la trésorerie est imposée au livre
 * des recettes, et partout ailleurs la valeur postée est gardée, y compris au réel simplifié, où la
 * comptabilité super-simplifiée de l'art. 74 du CGI est une comptabilité de trésorerie.
 *
 * Les exercices sont des fixtures construites en mémoire, jamais écrites : le test ne lit ni ne
 * modifie aucune donnée de la structure de référence.
 *
 * Lancement : dev/test package=financialYear file=AccountingTypeChoice
 */
class AccountingTypeChoiceTest extends \account\AccountingTest {

	const TAX_SYSTEMS = [
		FinancialYear::MICRO_BA,
		FinancialYear::MICRO_ENTREPRISE,
		FinancialYear::BA_REEL_SIMPLIFIE,
		FinancialYear::BA_REEL_NORMAL,
	];

	private function build(string $taxSystem, string $accountingMode, ?string $accountingType): array {

		$eFinancialYear = new FinancialYear();

		$fw = new \FailWatch();

		$eFinancialYear->build(['taxSystem', 'accountingMode', 'accountingType'], [
			'taxSystem' => $taxSystem,
			'accountingMode' => $accountingMode,
			'accountingType' => $accountingType,
		]);

		return [$eFinancialYear, $fw];

	}

	/** Le type que build() doit rendre pour un régime, une tenue et une valeur postée. */
	private function expected(string $taxSystem, string $accountingMode, ?string $accountingType): ?string {

		if($taxSystem === FinancialYear::BA_REEL_NORMAL) {
			return FinancialYear::ACCRUAL;
		}

		// Hors micro, accountingMode.micro ramène la tenue à la comptabilité complète avant que le
		// type soit construit : le livre des recettes n'impose la trésorerie qu'au micro.
		if($accountingMode === FinancialYear::CASH_RECEIPTS and in_array($taxSystem, [FinancialYear::MICRO_BA, FinancialYear::MICRO_ENTREPRISE], TRUE)) {
			return FinancialYear::CASH;
		}

		return $accountingType;

	}

	public function testReelNormalImposesAccrual(): void {

		$this->eachRegime(function(string $accountingMode) {

			foreach([FinancialYear::CASH, FinancialYear::ACCRUAL, NULL] as $accountingType) {

				[$eFinancialYear, $fw] = $this->build(FinancialYear::BA_REEL_NORMAL, $accountingMode, $accountingType);

				$this->assertTrue($fw->ok(), 'réel normal, '.$accountingMode.', posté '.($accountingType ?? 'rien').' : accepté ('.$fw.')');
				$this->assertEquals(FinancialYear::ACCRUAL, $eFinancialYear['accountingType'], 'réel normal, '.$accountingMode.', posté '.($accountingType ?? 'rien').' : engagement imposé');

			}

		});

	}

	public function testCashReceiptsImposesCash(): void {

		foreach([FinancialYear::MICRO_BA, FinancialYear::MICRO_ENTREPRISE] as $taxSystem) {

			foreach([FinancialYear::CASH, FinancialYear::ACCRUAL, NULL] as $accountingType) {

				[$eFinancialYear, $fw] = $this->build($taxSystem, FinancialYear::CASH_RECEIPTS, $accountingType);

				$this->assertTrue($fw->ok(), $taxSystem.', livre des recettes, posté '.($accountingType ?? 'rien').' : accepté ('.$fw.')');
				$this->assertEquals(FinancialYear::CASH, $eFinancialYear['accountingType'], $taxSystem.', livre des recettes, posté '.($accountingType ?? 'rien').' : trésorerie imposée');

			}

		}

	}

	/** Micro-BA, micro-entreprise et réel simplifié en comptabilité complète gardent le choix. */
	public function testOtherRegimesKeepTheChoice(): void {

		foreach([FinancialYear::MICRO_BA, FinancialYear::MICRO_ENTREPRISE, FinancialYear::BA_REEL_SIMPLIFIE] as $taxSystem) {

			foreach([FinancialYear::CASH, FinancialYear::ACCRUAL] as $accountingType) {

				[$eFinancialYear, $fw] = $this->build($taxSystem, FinancialYear::ACCOUNTING, $accountingType);

				$this->assertTrue($fw->ok(), $taxSystem.', comptabilité complète, posté '.$accountingType.' : accepté ('.$fw.')');
				$this->assertEquals($accountingType, $eFinancialYear['accountingType'], $taxSystem.', comptabilité complète, posté '.$accountingType.' : gardé');

			}

			[, $fw] = $this->build($taxSystem, FinancialYear::ACCOUNTING, NULL);

			$this->assertTrue($fw->has('FinancialYear::accountingType.check'), $taxSystem.', comptabilité complète, rien de posté : refusé par le schéma ('.$fw.')');

		}

	}

	/**
	 * La matrice entière, dans les deux tenues et pour chaque assujettissement : le type ne dépend
	 * pas de la TVA, et le test le parcourt pour que personne n'ait à le supposer.
	 */
	public function testWholeMatrix(): void {

		$cases = 0;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$cases) {

			foreach(self::TAX_SYSTEMS as $taxSystem) {

				foreach([FinancialYear::CASH, FinancialYear::ACCRUAL] as $accountingType) {

					[$eFinancialYear] = $this->build($taxSystem, $accountingMode, $accountingType);

					$this->assertEquals(
						$this->expected($taxSystem, $accountingMode, $accountingType),
						$eFinancialYear['accountingType'],
						$taxSystem.', '.$accountingMode.', hasVat '.(int)$hasVat.', posté '.$accountingType
					);

					$cases++;

				}

			}

		});

		$this->assertEquals(32, $cases, '4 régimes × 2 tenues × 2 assujettissements × 2 valeurs');

	}

}
