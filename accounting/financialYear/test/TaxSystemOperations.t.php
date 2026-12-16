<?php
namespace financialYear;

/**
 * Le régime fiscal d'un exercice se fige à sa première écriture (`taxSystem.operations`), sauf entre le réel
 * simplifié et le réel normal, qui évaluent les immobilisations et les stocks de la même façon (CGI, ann. III,
 * art. 38 sexdecies OE).
 *
 * `taxSystem` reste dans la liste que construit le formulaire de modification (`getPropertiesUpdate()`) : c'est
 * l'étape qui refuse, et le cas le vérifie en construisant cette liste. Les exercices sont modifiés en mémoire,
 * jamais écrits : le compte d'écritures est posé sur l'élément, comme la page et l'API le posent.
 * `TaxSystemOperationsApi` éprouve la même règle par `PUT financialYear/{id}`.
 *
 * Lancement : dev/test package=financialYear file=TaxSystemOperations
 */
class TaxSystemOperationsTest extends \account\AccountingTest {

	/**
	 * L'exercice ouvert de la structure de référence, tenu comme le cas le veut, et le formulaire de modification
	 * posté avec le seul régime changé.
	 */
	private function build(string $accountingMode, string $taxSystemFrom, string $taxSystemTo, int $nOperation, bool $closed = FALSE): \FailWatch {

		$eFinancialYear = clone FinancialYearLib::getCurrentOpenFinancialYear();

		$eFinancialYear['accountingMode'] = $accountingMode;
		$eFinancialYear['taxSystem'] = $taxSystemFrom;
		$eFinancialYear['legalCategory'] = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;
		$eFinancialYear['status'] = $closed ? FinancialYear::CLOSE : FinancialYear::OPEN;
		// isClosed() exige les deux : un statut seul ne ferme pas l'exercice
		$eFinancialYear['closeDate'] = $closed ? $eFinancialYear['endDate'] : NULL;
		$eFinancialYear['nOperation'] = $nOperation;
		$eFinancialYear['eOld'] = clone $eFinancialYear;

		$properties = (FinancialYearLib::getPropertiesUpdate())($eFinancialYear);

		$fw = new \FailWatch();

		$eFinancialYear->build($properties, [
			'taxSystem' => $taxSystemTo,
			'incomeTax' => in_array($taxSystemTo, [FinancialYear::MICRO_BA, FinancialYear::MICRO_ENTREPRISE], TRUE) ? NULL : FinancialYear::IR,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			'accountingMode' => $accountingMode,
			'accountingType' => FinancialYear::CASH,
			'plan' => FinancialYear::AGRICULTURAL,
		] + $eFinancialYear->extracts(['startDate', 'endDate', 'gaecFormat', 'associates']), new \PropertyList('update'));

		return $fw;

	}

	/** L'assujettissement du tour d'`eachRegime()`, et son libellé. */
	private function setVat(string $accountingMode, bool $hasVat): string {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		return $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

	}

	/**
	 * Avec une écriture, le micro-BA ne passe pas au réel en comptabilité, et ne passe pas à la micro-entreprise au
	 * livre des recettes, où le réel est refusé d'abord par la tenue (`taxSystem.cashReceipts`).
	 */
	public function testAnOperationFreezesTheTaxSystem(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $this->setVat($accountingMode, $hasVat);

			$changes = match($accountingMode) {
				FinancialYear::ACCOUNTING => [
					[FinancialYear::MICRO_BA, FinancialYear::BA_REEL_SIMPLIFIE],
					[FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::MICRO_BA],
					[FinancialYear::BA_REEL_NORMAL, FinancialYear::MICRO_BA],
					[FinancialYear::MICRO_BA, FinancialYear::MICRO_ENTREPRISE],
				],
				FinancialYear::CASH_RECEIPTS => [
					[FinancialYear::MICRO_BA, FinancialYear::MICRO_ENTREPRISE],
					[FinancialYear::MICRO_ENTREPRISE, FinancialYear::MICRO_BA],
				],
			};

			foreach($changes as [$taxSystemFrom, $taxSystemTo]) {

				$fw = $this->build($accountingMode, $taxSystemFrom, $taxSystemTo, 1);

				$this->assertTrue($fw->has('FinancialYear::taxSystem.operations'), $label.' : '.$taxSystemFrom.' vers '.$taxSystemTo.' refusé avec une écriture ('.$fw.')');

				$fw = $this->build($accountingMode, $taxSystemFrom, $taxSystemTo, 0);

				$this->assertFalse($fw->has('FinancialYear::taxSystem.operations'), $label.' : '.$taxSystemFrom.' vers '.$taxSystemTo.' admis sans écriture ('.$fw.')');

			}

		});

	}

	/** Entre les deux réels, le passage reste admis avec des écritures, dans les deux sens. */
	public function testBetweenRealsStaysOpen(): void {

		foreach([[FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL], [FinancialYear::BA_REEL_NORMAL, FinancialYear::BA_REEL_SIMPLIFIE]] as [$taxSystemFrom, $taxSystemTo]) {

			$fw = $this->build(FinancialYear::ACCOUNTING, $taxSystemFrom, $taxSystemTo, 12);

			$this->assertTrue($fw->ok(), $taxSystemFrom.' vers '.$taxSystemTo.' admis avec des écritures ('.$fw.')');

		}

	}

	/** Le même régime renvoyé tel quel n'est pas un changement : le formulaire le poste à chaque enregistrement. */
	public function testTheSameValueIsAccepted(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $this->setVat($accountingMode, $hasVat);

			$fw = $this->build($accountingMode, FinancialYear::MICRO_BA, FinancialYear::MICRO_BA, 12);

			$this->assertFalse($fw->has('FinancialYear::taxSystem.operations'), $label.' : le micro-BA renvoyé tel quel ('.$fw.')');

		});

	}

	/** Un exercice clos ne construit plus le régime : la garde n'a rien à refuser, la liste réduite le fait. */
	public function testAClosedExerciseDoesNotBuildIt(): void {

		$eFinancialYear = clone FinancialYearLib::getCurrentOpenFinancialYear();
		$eFinancialYear['status'] = FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = $eFinancialYear['endDate'];
		$eFinancialYear['nOperation'] = 0;

		$this->assertFalse($eFinancialYear->acceptUpdateTaxSystem(), 'un exercice clos ne change plus de régime');
		$this->assertFalse(in_array('taxSystem', (FinancialYearLib::getPropertiesUpdate())($eFinancialYear), TRUE), 'le régime ne se construit pas');

	}

	/**
	 * À la création, une proposition ne coche aucun régime (décidé le 2026-11-08) : un formulaire envoyé sans régime
	 * est refusé sous son nom, et non par le contrôle du schéma, dont le message parle du livre des recettes.
	 */
	public function testACreationRequiresATaxSystem(): void {

		$eFinancialYearCurrent = FinancialYearLib::getCurrentOpenFinancialYear();

		foreach(['' => TRUE, FinancialYear::MICRO_BA => FALSE] as $taxSystem => $refused) {

			$eFinancialYear = new FinancialYear();

			$fw = new \FailWatch();

			$eFinancialYear->build(FinancialYearLib::getPropertiesCreate(), [
				'taxSystem' => $taxSystem,
				'startDate' => date('Y-m-d', strtotime($eFinancialYearCurrent['endDate'].' +1 day')),
				'endDate' => date('Y-m-d', strtotime($eFinancialYearCurrent['endDate'].' +1 year')),
				'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
				'accountingMode' => FinancialYear::ACCOUNTING,
				'accountingType' => FinancialYear::CASH,
				'plan' => FinancialYear::AGRICULTURAL,
			], new \PropertyList('create'));

			$this->assertEquals($refused, $fw->has('FinancialYear::taxSystem.required'), '« '.$taxSystem.' » ('.$fw.')');
			$this->assertFalse($fw->has('FinancialYear::taxSystem.check'), '« '.$taxSystem.' » sans le message du livre des recettes ('.$fw.')');

		}

	}

	/** Le pendant de la règle pour l'écran, qui fige le champ. */
	public function testAcceptUpdateTaxSystem(): void {

		$eFinancialYear = clone FinancialYearLib::getCurrentOpenFinancialYear();
		$eFinancialYear['status'] = FinancialYear::OPEN;
		$eFinancialYear['closeDate'] = NULL;

		$eFinancialYear['nOperation'] = 0;
		$this->assertTrue($eFinancialYear->acceptUpdateTaxSystem(), 'sans écriture, le régime se change');

		$eFinancialYear['nOperation'] = 1;
		$this->assertFalse($eFinancialYear->acceptUpdateTaxSystem(), 'une écriture le fige');

	}

}
?>
