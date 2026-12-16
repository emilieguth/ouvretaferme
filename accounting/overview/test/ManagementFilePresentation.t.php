<?php
namespace overview;

/**
 * La présentation de l'exercice du dossier, en tête de « L'année » et de « Les recettes » (R61 à R63, R130) : les
 * colonnes de l'exercice, son assujettissement à la clôture, et les changements de régime fiscal ou de forme
 * juridique que l'historique porte.
 *
 * Le décor est celui de `ManagementFileTest` : 2024 et 2025 clos en comptabilité avant l'exercice du jour, tous trois
 * au réel simplifié, en EARL, sans régime de TVA saisi. Les exercices se changent sans `build()` : ni le régime ni la
 * forme d'un exercice clos ne se changent par un formulaire, et le rollback défait le décor.
 *
 * Lancement : dev/test package=overview file=ManagementFilePresentation
 */
class ManagementFilePresentationTest extends \preaccounting\FecFixtureTest {

	/**
	 * Les valeurs de l'exercice du dossier, dans les deux tenues (R61, R130), et son assujettissement, lu dans
	 * l'historique qui prime sur la configuration du jour.
	 */
	public function testValues(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($accountingMode);
			$this->setVatHistory(['2024-01-01' => $hasVat]);
			$this->update($this->getFinancialYear(), ['vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => \financialYear\FinancialYear::ANNUALLY]);

			$presentation = $this->getPresentation();

			$this->assertEquals(\structure\StructureSetting::CATEGORIE_EARL, $presentation['legalCategory'], $label.' : la forme juridique');
			$this->assertEquals(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, $presentation['taxSystem'], $label.' : le régime fiscal, gardé au livre des recettes');
			$this->assertEquals(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, $presentation['vatSystem'], $label.' : le régime de TVA');
			$this->assertEquals(\financialYear\FinancialYear::ANNUALLY, $presentation['vatFrequency'], $label.' : la fréquence des déclarations');
			$this->assertEquals($hasVat, $presentation['hasVat'], $label.' : l\'assujettissement');
			$this->assertEquals(NULL, $presentation['vatChangeDate'], $label.' : aucun changement dans l\'exercice');
			$this->assertEquals(['2026-01-01', '2026-12-31', 12], [$presentation['startDate'], $presentation['endDate'], $presentation['months']], $label.' : l\'ouverture, la clôture et la durée');

		});

	}

	/**
	 * Un champ vide de l'exercice reste vide, pour que sa case disparaisse (R62) : le décor n'a pas de régime de TVA.
	 */
	public function testEmptyFields(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$presentation = $this->getPresentation();

		$this->assertEquals(NULL, $presentation['vatSystem'], 'aucun régime de TVA');
		$this->assertEquals(NULL, $presentation['vatFrequency'], 'aucune fréquence');

	}

	/**
	 * Une forme juridique hors de la liste de OTF se lit comme une autre forme (CL-118) : la grille de la synthèse
	 * n'a pas de libellé pour elle.
	 */
	public function testUnknownLegalCategory(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->update($this->getFinancialYear(), ['legalCategory' => 5499]);

		$this->assertEquals(\structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE, $this->getPresentation()['legalCategory'], '5499 se lit 9999');

	}

	/**
	 * Un exercice assujetti en partie dit le jour où l'assujettissement commence ou finit (R61, question 1 ter) : une
	 * entrée au 01/06/2026 donne le 01/06/2026, une sortie au même jour le lendemain du dernier jour assujetti.
	 */
	public function testPartialVat(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		foreach([
			'entrée au 01/06/2026' => [['2024-01-01' => FALSE, '2026-06-01' => TRUE], TRUE],
			'sortie au 01/06/2026' => [['2024-01-01' => TRUE, '2026-06-01' => FALSE], FALSE],
		] as $case => [$history, $vatChangeIn]) {

			$this->setVatHistory($history);

			$presentation = $this->getPresentation();

			$this->assertEquals(NULL, $presentation['hasVat'], $case.' : assujettie en partie');
			$this->assertEquals('2026-06-01', $presentation['vatChangeDate'], $case.' : le jour du changement');
			$this->assertEquals($vatChangeIn, $presentation['vatChangeIn'], $case.' : le sens');

		}

	}

	/**
	 * Une phrase par valeur de l'historique autre que celle du dossier, le régime fiscal d'abord, avec le libellé de
	 * colonne du dernier exercice qui la porte, la plus récente d'abord (R63, CL-121).
	 */
	public function testChanges(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->assertEquals([], $this->getPresentation()['changes'], 'un historique identique ne change rien');

		$this->update($this->financialYearByYear('2024'), ['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL]);

		$this->assertEquals(
			[['field' => 'legalCategory', 'value' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, 'label' => '2024']],
			$this->getPresentation()['changes'],
			'entreprise individuelle jusqu\'en 2024, puis EARL'
		);

		$this->update($this->financialYearByYear('2024'), ['legalCategory' => \structure\StructureSetting::CATEGORIE_EARL, 'taxSystem' => \financialYear\FinancialYear::MICRO_BA]);
		$this->update($this->getFinancialYear(), ['taxSystem' => \financialYear\FinancialYear::BA_REEL_NORMAL]);

		$this->assertEquals(
			[
				['field' => 'taxSystem', 'value' => \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, 'label' => '2025'],
				['field' => 'taxSystem', 'value' => \financialYear\FinancialYear::MICRO_BA, 'label' => '2024'],
			],
			$this->getPresentation()['changes'],
			'micro-BA, réel simplifié puis réel normal : deux changements, le plus récent d\'abord'
		);

	}

	/**
	 * Au livre des recettes, l'exercice est seul : son historique ne remonte pas les exercices en comptabilité (R8),
	 * et la présentation porte son régime fiscal (R130).
	 */
	public function testCashReceipts(): void {

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

		$presentation = $this->getPresentation();

		$this->assertEquals(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, $presentation['taxSystem'], 'le régime fiscal');
		$this->assertEquals([], $presentation['changes'], 'aucun changement à dire');

	}

	// La présentation que porte la première page du dossier de l'exercice du jour
	private function getPresentation(): array {

		$eFinancialYear = $this->getFinancialYear();
		$page = ManagementFileLib::getPages($eFinancialYear)[0];

		return ManagementFileLib::computePages($this->eStructure, $eFinancialYear, [$page])[$page]['presentation'];

	}

	private function update(\financialYear\FinancialYear $eFinancialYear, array $values): void {

		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update($values);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * L'historique de l'assujettissement, écrit hors build() comme `ManagementFileTest::setVatHistory()` : le cas a
	 * besoin de dates d'effet passées, que le formulaire vérifierait contre le jour.
	 */
	private function setVatHistory(array $history): void {

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();

		foreach($history as $effectiveAt => $hasVat) {

			$eConfigurationHistory = new \structure\ConfigurationHistory([
				'structure' => $this->eStructure,
				'field' => 'hasVat',
				'value' => ['hasVat' => $hasVat],
				'effectiveAt' => $effectiveAt,
			]);

			\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

		}

	}
}
?>
