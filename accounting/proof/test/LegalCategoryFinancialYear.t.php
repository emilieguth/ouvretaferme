<?php
namespace proof;

/**
 * Le 108 de l'exploitant individuel (PCG, art. 1211-10) ou le compte courant d'un associé (PCG, art. 1214-45) se
 * proposent selon la forme juridique de l'exercice où la dépense s'écrit, et non selon celle de la structure
 * aujourd'hui : « Hors des charges » d'une dépense sans justificatif, « Payé par » d'un justificatif, seul ou par lot,
 * et le refus de « Un associé » posté à une entreprise individuelle, à la saisie puis sous verrou.
 *
 * Les deux sens, dans les quatre régimes, la comptabilité complète à l'engagement comme en trésorerie : un exercice en
 * entreprise individuelle sous une structure devenue société, puis un exercice en société sous une structure devenue
 * entreprise individuelle.
 *
 * Lancement : dev/test package=proof file=LegalCategoryFinancialYear
 */
class LegalCategoryFinancialYearTest extends ProofFixtureTest {

	// Une société de la liste des formes juridiques (`\cash\CashSetting::SOCIETY_LEGAL_CATEGORIES`)
	const LEGAL_CATEGORY_COMPANY = \structure\StructureSetting::CATEGORIE_JURIDIQUE_SARL;

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	/** « Hors des charges » d'une dépense sans justificatif, et « Payé par » du panneau de lot. */
	public function testWithoutProofFollowsTheFinancialYearForm(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachForm(function(string $label, bool $isIndividual) {

			$eFinancialYear = $this->getFinancialYearFresh();
			$owner = (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS;

			$withoutProof = WithoutProofLib::prepare(\structure\Structure::getConnected(), $eFinancialYear, 10.0);

			$this->assertEquals($isIndividual ? WithoutProofLib::INDIVIDUAL : WithoutProofLib::COMPANY, $withoutProof['kind'], $label.' : la forme de l\'exercice');
			$this->assertEquals($isIndividual, $withoutProof['cAccount']->offsetExists($owner), $label.' : le 108 proposé hors des charges pour une entreprise individuelle seulement');

			$eStructure = clone \structure\Structure::getConnected();
			$eStructure['eFinancialYear'] = $eFinancialYear;

			$payers = WritingBatchLib::getPayers($eStructure);

			$this->assertEquals($isIndividual === FALSE, $payers['withAssociate'], $label.' : « Un associé » au panneau de lot pour une société seulement');
			$this->assertEquals($isIndividual, $payers['cAccountPayer']->offsetExists($owner), $label.' : le 108 au panneau de lot pour une entreprise individuelle seulement');

		});

	}

	/** « Payé par » d'un justificatif, et le refus de « Un associé » sous verrou, sur l'exercice où la pièce s'écrit. */
	public function testPaidByFollowsTheFinancialYearForm(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachForm(function(string $label, bool $isIndividual) {

			$eFinancialYear = $this->getFinancialYearFresh();
			$eProof = WritingLib::getProof($this->createReadProof()['id']);

			$eFinancialYearJournal = WritingLib::getFinancialYearForJournal($eProof, $eFinancialYear);

			if($this->assertDecorPresent($eFinancialYearJournal->is($eFinancialYear), $label.' : la pièce s\'écrit dans l\'exercice du décor') === FALSE) {
				return;
			}

			$proofWriting = WritingLib::prepareJournal($eProof, $eFinancialYearJournal);

			$this->assertEquals($isIndividual ? WithoutProofLib::INDIVIDUAL : WithoutProofLib::COMPANY, $proofWriting['kind'], $label.' : la forme de l\'exercice de la pièce');
			$this->assertEquals($isIndividual === FALSE, $proofWriting['withAssociate'], $label.' : « Un associé » proposé pour une société seulement');

			$eStructure = clone \structure\Structure::getConnected();
			$eStructure['eFinancialYear'] = $eFinancialYear;

			$fw = new \FailWatch();
			$refused = FALSE;

			try {
				WritingLib::checkJournal($eStructure, $eProof['id'], WritingLib::ASSOCIATE, []);
			} catch(\NotExpectedAction) {
				$refused = TRUE;
			}

			// Au livre des recettes, la pièce ne s'écrit pas depuis la fiche : le refus vient avant le payeur
			if(WritingLib::isWritable($eStructure, $eProof, $eFinancialYearJournal)) {
				$this->assertEquals($isIndividual, $refused, $label.' : « Un associé » posté est refusé à une entreprise individuelle seulement, lu : '.json_encode($fw->get()));
			} else {
				$this->assertTrue($refused === FALSE and $fw->has('Operation::proof.notWritable'), $label.' : la pièce ne s\'écrit pas, quel que soit le payeur, lu : '.json_encode($fw->get()));
			}

			unset($fw);

			// La saisie refuse « Un associé » avant d'ouvrir sa transaction ; une société passe au tiers, qui manque ici
			$refusedEarly = FALSE;

			try {
				\journal\OperationCreateLib::create($eStructure, ['proof' => (string)$eProof['id'], 'paidBy' => WritingLib::ASSOCIATE]);
			} catch(\NotExpectedAction) {
				$refusedEarly = TRUE;
			} catch(\FailAction) {
			}

			$this->assertEquals($isIndividual, $refusedEarly, $label.' : la saisie refuse « Un associé » d\'emblée à une entreprise individuelle seulement');

		});

	}

	/**
	 * Chaque régime, puis chaque sens d'un changement de forme : la forme de l'exercice s'écrit en base, dans la
	 * transaction, celle d'aujourd'hui se pose sur une copie de la structure connectée, que le `finally` rend.
	 */
	private function eachForm(\Closure $scenario): void {

		$eStructureConnected = \structure\Structure::getConnected();
		$hasVatBefore = $eStructureConnected->conf()['hasVat'];

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eStructureConnected, $scenario) {

				// La comptabilité complète se tient à l'engagement ou en trésorerie, le livre des recettes en trésorerie seulement
				$accountingTypes = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS)
					? [\financialYear\FinancialYear::CASH]
					: [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH];

				foreach($accountingTypes as $accountingType) {

					\structure\Structure::setConnected($eStructureConnected);

					$this->setRegime($accountingMode, $accountingType);
					$this->setHasVat($hasVat);

					foreach([
						[\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, self::LEGAL_CATEGORY_COMPANY],
						[self::LEGAL_CATEGORY_COMPANY, \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL],
					] as [$legalCategoryFinancialYear, $legalCategoryToday]) {

						\financialYear\FinancialYear::model()->update($this->getFinancialYear(), ['legalCategory' => $legalCategoryFinancialYear]);
						\financialYear\FinancialYearLib::deleteCache($this->eStructure);

						$eStructureToday = clone $eStructureConnected;
						$eStructureToday['legalCategory'] = $legalCategoryToday;

						\structure\Structure::setConnected($eStructureToday);

						$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA').', exercice en '.$legalCategoryFinancialYear.', structure en '.$legalCategoryToday;

						$scenario($label, $legalCategoryFinancialYear === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL);

					}

				}

			});

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
			$this->setHasVat($hasVatBefore);
		}

	}

	/** L'exercice du décor relu en base : celui de `getFinancialYear()` garde la forme et le régime d'avant. */
	private function getFinancialYearFresh(): \financialYear\FinancialYear {
		return \financialYear\FinancialYearLib::getById($this->getFinancialYear()['id']);
	}

	private function setRegime(string $accountingMode, string $accountingType): void {

		\financialYear\FinancialYear::model()->update($this->getFinancialYear(), [
			'accountingMode' => $accountingMode,
			'accountingType' => $accountingType,
		]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	/** Un ticket de 144,66 € TTC à 20 % tel que la lecture le laisse, comme dans `WritingJournal`. */
	private function createReadProof(): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['date'] = $this->getFinancialYear()['startDate'];
		$eProof['amount'] = 144.66;
		$eProof['vatByRate'] = [['rate' => 20, 'base' => 120.55, 'amount' => 24.11]];
		$eProof['currency'] = 'EUR';

		ProofLib::update($eProof, ['reading', 'date', 'amount', 'vatByRate', 'currency']);

		return $eProof;

	}

}
?>
