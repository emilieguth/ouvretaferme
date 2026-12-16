<?php
namespace projection;

/**
 * Après l'écriture d'une ligne, de ses mois ou d'un investissement, la page ne refait que ce que l'écriture change
 * (`ProjectionLib::prepareFrom()`) : le prévisionnel qu'elle rend doit être celui qu'un `prepare()` complet relirait
 * aussitôt, sur F1 du décor (`ProjectionFixtureTest`). La comparaison porte sur tout ce que l'élément porte, montants
 * et découpage de chaque ligne, totaux, trésorerie et son réalisé, postes, parts et cascade.
 *
 * Lancement : dev/test package=projection file=Calculation
 */
class CalculationTest extends ProjectionFixtureTest {

	/**
	 * Ce que les essais en dev ont pu saisir sur la période de F1 s'efface dans la transaction : le premier geste fait
	 * naître le prévisionnel, et c'est la rangée née de l'écriture qui porte la réponse.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->today();
		$this->setHasVat(TRUE);
		$this->setFinancialYears(['vatSystem' => \financialYear\FinancialYear::REEL_NORMAL, 'vatFrequency' => \financialYear\FinancialYear::QUARTERLY]);

		// Une référence aux achats, sur laquelle une évolution, un découpage et un choix de source se posent
		$this->write($this->financialYear2025(), '6061', \journal\Operation::DEBIT, 1200.0, '2025-06-15');

		$eProjection = ProjectionLib::getByStartDate(self::START);

		if($eProjection->exists()) {

			foreach(ProjectionLine::model()->select(ProjectionLine::getSelection())->whereProjection($eProjection)->getCollection() as $eProjectionLine) {
				ProjectionLineLib::delete($eProjectionLine);
			}

			foreach(ProjectionInvestmentLib::getByProjection($eProjection) as $eProjectionInvestment) {
				ProjectionInvestmentLib::delete($eProjectionInvestment);
			}

			ProjectionLib::delete($eProjection);

		}

	}

	/**
	 * Chaque forme de `doUpdateLine` et `doResetLine` : un montant qui fait naître le prévisionnel, une évolution, un
	 * choix de source, de découpage et de taux, une note seule, les mois, une ligne de trésorerie, et leurs retours au
	 * calcul.
	 */
	public function testTheLineActions(): void {

		$start = ['start' => substr(self::START, 0, 7)];

		$this->assertFalse(ProjectionLib::getByStartDate(self::START)->exists(), 'le décor part sans prévisionnel');

		$this->assertSameAsPrepare('projection/projection:doUpdateLine', $start + ['line' => ProjectionLine::PURCHASES, 'amount' => '1234', 'variationPercent' => '', 'comment' => ''], 'un montant qui fait naître le prévisionnel');
		$this->assertTrue(ProjectionLib::getByStartDate(self::START)->exists(), 'le prévisionnel est né de la saisie');

		$this->assertSameAsPrepare('projection/projection:doUpdateLine', $start + ['line' => ProjectionLine::PURCHASES, 'amount' => '', 'variationPercent' => '5', 'comment' => ''], 'une évolution');
		$this->assertSameAsPrepare('projection/projection:doUpdateLine', $start + ['line' => ProjectionLine::PURCHASES, 'isSplitEqual' => '1'], 'un choix de découpage');
		$this->assertSameAsPrepare('projection/projection:doUpdateLine', $start + ['line' => ProjectionLine::PURCHASES, 'source' => SourceLib::ACCOUNTING], 'un choix de source');
		$this->assertSameAsPrepare('projection/projection:doUpdateLine', $start + ['line' => ProjectionLine::PURCHASES, 'vatRate' => '10'], 'un choix de taux');
		$this->assertSameAsPrepare('projection/projection:doUpdateLine', $start + ['line' => ProjectionLine::EXTERNAL_SERVICES, 'amount' => '', 'variationPercent' => '', 'comment' => 'Hausse des tarifs'], 'une note seule');
		$this->assertSameAsPrepare('projection/projection:doUpdateLine', $start + ['line' => ProjectionLine::EXTERNAL_SERVICES, 'mode' => 'months', 'amount' => array_fill(1, ProjectionSetting::MONTHS, '250'), 'comment' => ''], 'les mois');
		$this->assertSameAsPrepare('projection/projection:doUpdateLine', $start + ['line' => ProjectionLine::OPENING_BALANCE, 'amount' => '12000', 'variationPercent' => '', 'comment' => ''], 'une ligne de trésorerie');

		$this->assertSameAsPrepare('projection/projection:doResetLine', $start + ['line' => ProjectionLine::EXTERNAL_SERVICES], 'le retour au calcul des mois');
		$this->assertSameAsPrepare('projection/projection:doResetLine', $start + ['line' => ProjectionLine::PURCHASES], 'le retour au calcul d\'un montant');
		$this->assertSameAsPrepare('projection/projection:doResetLine', $start + ['line' => ProjectionLine::OPENING_BALANCE], 'le retour au calcul d\'une ligne de trésorerie');

	}

	/** Le premier investissement, qui fait naître le prévisionnel, un second, une modification et les suppressions. */
	public function testTheInvestmentActions(): void {

		$start = ['start' => substr(self::START, 0, 7)];

		$this->assertSameAsPrepare('projection/investment:doCreate', $start + ['name' => 'Tracteur', 'amount' => '20000', 'month' => '3', 'vatRate' => '20'], 'un premier investissement, qui fait naître le prévisionnel');
		$this->assertSameAsPrepare('projection/investment:doCreate', $start + ['name' => 'Serre', 'amount' => '8000', 'month' => '6', 'vatRate' => '20'], 'un second investissement');

		$cProjectionInvestment = ProjectionInvestmentLib::getByProjection(ProjectionLib::getByStartDate(self::START));
		$this->assertEquals(2, $cProjectionInvestment->count(), 'les deux investissements sont enregistrés');

		[$idFirst, $idSecond] = $cProjectionInvestment->getIds();

		$this->assertSameAsPrepare('projection/investment:doUpdate', ['id' => $idFirst, 'name' => 'Tracteur', 'amount' => '22000', 'month' => '4', 'vatRate' => '10'], 'une modification');
		$this->assertSameAsPrepare('projection/investment:doDelete', ['id' => $idSecond], 'une suppression');
		$this->assertSameAsPrepare('projection/investment:doDelete', ['id' => $idFirst], 'la suppression du dernier');

	}

	/**
	 * L'acompte du simplifié agricole annuel, saisi puis revenu au calcul, sur la période en cours et sur la suivante, qui
	 * prépare aussi la précédente : la page reprend les réglages et les sources lus pour comparer la saisie au calcul
	 * (`ProjectionLib::prepareAfterDeposit()`), et la TVA de l'exercice clos ne se relit pas.
	 */
	public function testTheDepositActions(): void {

		$this->setFinancialYears(['vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, 'vatFrequency' => \financialYear\FinancialYear::ANNUALLY]);

		foreach([self::START, '2027-01-01'] as $startDate) {

			$start = ['start' => substr($startDate, 0, 7)];

			$this->assertEquals(\vat\Declaration::CA12A, $this->prepare($startDate)['vat']['cerfa'], $startDate.' : une CA12A, qui a des acomptes');

			$this->assertSameAsPrepare('projection/projection:doUpdateVat', $start + ['panel' => 'deposit', 'vatDeposit' => '250'], $startDate.' : un acompte saisi', $startDate);
			$this->assertEquals(250.0, $this->prepare($startDate)['vat']['deposit'], $startDate.' : la saisie vaut');

			$this->assertSameAsPrepare('projection/projection:doUpdateVat', $start + ['panel' => 'deposit', 'vatDeposit' => '0'], $startDate.' : des acomptes suspendus', $startDate);
			$this->assertSameAsPrepare('projection/projection:doResetVat', $start + ['panel' => 'deposit'], $startDate.' : le retour au calcul', $startDate);

		}

	}

	/** Le prévisionnel que la page rend après le geste, puis celui qu'un `prepare()` complet relit aussitôt. */
	private function assertSameAsPrepare(string $path, array $input, string $message, string $startDate = self::START): void {

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('POST', $path, $input, $dataView), $message.' : le geste part');

		$short = $this->export($dataView->eProjection);

		// La page pose ces trois-là après le calcul, d'après la requête : `prepare()` ne les connaît pas
		unset($short['canUpdate'], $short['selectedGroup'], $short['monthly']);

		$this->assertEquals(NULL, $this->findDifference($this->export($this->prepare($startDate)), $short), $message.' : la réponse est le prévisionnel relu');

	}

	/**
	 * L'élément en tableaux imbriqués. Une ligne et un investissement pointent vers leur prévisionnel, qui ne se
	 * suit pas, pour ne pas tourner en rond, et le prévisionnel précédent n'est qu'une borne : on n'en garde que
	 * ce qui l'identifie, l'id d'une rangée enregistrée ou la date de début d'une période qui ne l'est pas.
	 */
	private function export(mixed $value, bool $isRoot = TRUE): mixed {

		if($value instanceof Projection and $isRoot === FALSE) {
			return array_intersect_key($value->getArrayCopy(), ['id' => TRUE, 'startDate' => TRUE]);
		} else if($value instanceof \Element or $value instanceof \Collection) {
			return array_map(fn($item) => $this->export($item, FALSE), $value->getArrayCopy());
		} else if(is_array($value)) {
			return array_map(fn($item) => $this->export($item, FALSE), $value);
		} else if(is_object($value)) {
			return get_class($value).' '.json_encode($value);
		} else {
			return $value;
		}

	}

	/** Le chemin de la première valeur qui diffère, NULL quand les deux tableaux sont identiques. */
	private function findDifference(mixed $expected, mixed $actual, string $path = ''): ?string {

		if(is_array($expected) and is_array($actual)) {

			foreach(array_unique(array_merge(array_keys($expected), array_keys($actual))) as $key) {

				if(array_key_exists($key, $expected) === FALSE) {
					return $path.'.'.$key.' en trop';
				} else if(array_key_exists($key, $actual) === FALSE) {
					return $path.'.'.$key.' manquant';
				}

				$difference = $this->findDifference($expected[$key], $actual[$key], $path.'.'.$key);

				if($difference !== NULL) {
					return $difference;
				}

			}

			return NULL;

		}

		return ($expected === $actual) ? NULL : $path.' : '.var_export($expected, TRUE).' attendu, '.var_export($actual, TRUE).' rendu';

	}

}
?>
