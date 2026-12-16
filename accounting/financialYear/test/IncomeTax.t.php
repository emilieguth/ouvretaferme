<?php
namespace financialYear;

/**
 * L'impôt sur les bénéfices de l'exercice (chantier liasse fiscale, R24 à R30) : demandé au réel,
 * refusé au micro, et proposé selon la forme juridique sans jamais remplacer une valeur déjà là.
 *
 * Les exercices sont construits en mémoire, jamais écrits : le test ne lit ni ne modifie aucune
 * donnée de la structure de référence.
 *
 * Lancement : dev/test package=financialYear file=IncomeTax
 */
class IncomeTaxTest extends \account\AccountingTest {

	private function build(string $taxSystem, ?string $incomeTax): array {

		$eFinancialYear = new FinancialYear();

		$fw = new \FailWatch();

		$eFinancialYear->build(['taxSystem', 'incomeTax'], [
			'taxSystem' => $taxSystem,
			'incomeTax' => $incomeTax,
		]);

		return [$eFinancialYear, $fw];

	}

	/** Au réel, IR ou IS, et rien n'est refusé ; sans réponse, l'étape required refuse. */
	public function testRequiredAtReal(): void {

		foreach([FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL] as $taxSystem) {

			foreach([FinancialYear::IR, FinancialYear::IS] as $incomeTax) {

				[$eFinancialYear, $fw] = $this->build($taxSystem, $incomeTax);

				$this->assertTrue($fw->ok(), $taxSystem.', '.$incomeTax.' : accepté ('.$fw.')');
				$this->assertEquals($incomeTax, $eFinancialYear['incomeTax']);

			}

			[, $fw] = $this->build($taxSystem, NULL);

			$this->assertTrue($fw->has('FinancialYear::incomeTax.required'), $taxSystem.', rien de posté : refusé ('.$fw.')');

		}

	}

	/** Au micro, aucun impôt : une valeur est refusée, l'absence acceptée (R25, CL-51). */
	public function testRefusedAtMicro(): void {

		foreach([FinancialYear::MICRO_BA, FinancialYear::MICRO_ENTREPRISE] as $taxSystem) {

			[, $fw] = $this->build($taxSystem, FinancialYear::IS);

			$this->assertTrue($fw->has('FinancialYear::incomeTax.micro'), $taxSystem.', IS posté : refusé ('.$fw.')');

			[$eFinancialYear, $fw] = $this->build($taxSystem, NULL);

			$this->assertTrue($fw->ok(), $taxSystem.', rien de posté : accepté ('.$fw.')');
			$this->assertEquals(NULL, $eFinancialYear['incomeTax']);

		}

	}

	/** L'impôt de plein droit de chaque forme (R26), et aucun pour la SARL, la coopérative ou « autre ». */
	public function testProposedByLegalCategory(): void {

		$expected = [
			1000 => FinancialYear::IR,
			2200 => FinancialYear::IR,
			2300 => FinancialYear::IR,
			6533 => FinancialYear::IR,
			6597 => FinancialYear::IR,
			6598 => FinancialYear::IR,
			5500 => FinancialYear::IS,
			5710 => FinancialYear::IS,
			5410 => NULL,
			6317 => NULL,
			6318 => NULL,
			9999 => NULL,
		];

		foreach($expected as $legalCategory => $incomeTax) {
			$this->assertEquals($incomeTax, new FinancialYear(['legalCategory' => $legalCategory])->getIncomeTaxProposed(), 'forme '.$legalCategory);
		}

	}

	/** La proposition ne remplit qu'un exercice au réel sans valeur, et ne remplace jamais un choix (T2). */
	public function testProposeIncomeTax(): void {

		$eFinancialYear = new FinancialYear(['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE, 'legalCategory' => 5710, 'incomeTax' => NULL]);
		FinancialYearLib::proposeIncomeTax($eFinancialYear);

		$this->assertEquals(FinancialYear::IS, $eFinancialYear['incomeTax'], 'une SAS au réel sans valeur : IS proposé');
		$this->assertTrue($eFinancialYear['isIncomeTaxProposed']);

		$eFinancialYear = new FinancialYear(['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE, 'legalCategory' => 5710, 'incomeTax' => FinancialYear::IR]);
		FinancialYearLib::proposeIncomeTax($eFinancialYear);

		$this->assertEquals(FinancialYear::IR, $eFinancialYear['incomeTax'], 'un choix déjà fait reste');
		$this->assertFalse($eFinancialYear['isIncomeTaxProposed']);

		$eFinancialYear = new FinancialYear(['taxSystem' => FinancialYear::MICRO_BA, 'legalCategory' => 5710, 'incomeTax' => NULL]);
		FinancialYearLib::proposeIncomeTax($eFinancialYear);

		$this->assertEquals(NULL, $eFinancialYear['incomeTax'], 'au micro, rien n\'est proposé');

		$eFinancialYear = new FinancialYear();
		FinancialYearLib::proposeIncomeTax($eFinancialYear);

		$this->assertFalse($eFinancialYear['isIncomeTaxProposed'], 'un premier exercice sans régime : rien n\'est proposé');

	}

}
?>
