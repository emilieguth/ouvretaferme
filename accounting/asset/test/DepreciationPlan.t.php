<?php
namespace asset;

/**
 * La dépréciation et le segment de plan qu'elle ouvre.
 *
 * Une dépréciation constate une perte de valeur ponctuelle et réversible, distincte de
 * l'amortissement : elle vit au 29x, pas au 28x. Elle se constate à l'inventaire, à la clôture, mais
 * le plan révisé ne s'applique qu'à partir de l'exercice suivant — l'exercice en cours garde la
 * dotation que son plan prévoyait (PCG art. 214-14, révision prospective).
 *
 * Conséquence sur le moteur : le segment ouvert par une dépréciation part de la valeur nette
 * diminuée, sur la durée qui restait à courir, et la colonne de cumul d'amortissement ne doit PAS
 * l'absorber — sans quoi l'écriture de clôture, qui s'en sert, doterait la perte de valeur en
 * amortissement.
 *
 * Lancement : dev/test package=asset file=DepreciationPlan
 */
class DepreciationPlanTest extends \account\AccountingTest {

	private function eAsset(string $mode, float $value, int $duration, string $startDate, \Collection $cRevision = new \Collection()): Asset {

		return new Asset([
			'accountLabel' => '21540000', 'accountNumber' => '215',
			'value' => $value, 'residualValue' => 0.0,
			'economicMode' => $mode, 'economicDuration' => $duration, 'economicDurationScale' => 'month',
			'fiscalMode' => $mode, 'fiscalDuration' => $duration, 'fiscalDurationScale' => 'month',
			'acquisitionDate' => $startDate, 'startDate' => $startDate,
			'resumeDate' => NULL, 'endedDate' => NULL, 'isExcess' => FALSE,
			'cAmortization' => new \Collection(), 'cRevision' => $cRevision,
		]);

	}

	private function eRevision(string $type, string $date, float $amortizableBase, ?int $durationOld = NULL, ?int $durationNew = NULL): Revision {

		return new Revision([
			'type' => $type,
			'depreciation' => new Depreciation(),
			'date' => $date,
			'amortizableBase' => $amortizableBase,
			'durationOld' => $durationOld,
			'durationNew' => $durationNew,
		]);

	}

	/**
	 * Le cas de référence, calculé à la main. 10 000 € sur 60 mois depuis le 01/01/2024, soit
	 * 2 000 €/an. Une dépréciation de 1 500 € constatée au 31/12/2025 : les exercices 2024 et 2025
	 * gardent leurs 2 000 €, et le plan repart au 01/01/2026 de 6 000 − 1 500 = 4 500 € sur les
	 * 36 mois restants, soit 1 500 €/an.
	 */
	public function testDepreciationOpensSegmentOnLinear(): void {

		$cRevision = new \Collection([
			$this->eRevision(Revision::DEPRECIATION, '2026-01-01', 4500.0),
		]);

		$table = AmortizationLib::computeTable($this->eAsset(Asset::LINEAR, 10000.0, 60, '2024-01-01', $cRevision));

		$byYear = [];
		foreach($table as $period) {
			$byYear[mb_substr($period['financialYear']['startDate'], 0, 4)] = $period;
		}

		$this->assertEquals(2000.0, $byYear['2024']['amortizationValue'], 'l\'exercice d\'avant la décision est intact');
		$this->assertEquals(2000.0, $byYear['2025']['amortizationValue'], 'celui de la décision aussi : la dépréciation ne s\'y applique pas');

		$this->assertEquals(4500.0, $byYear['2026']['base'], 'le segment part de la valeur nette diminuée');
		$this->assertEquals(1500.0, $byYear['2026']['amortizationValue'], 'étalée sur les 36 mois restants');
		$this->assertEquals(1500.0, $byYear['2027']['amortizationValue'], '');
		$this->assertEquals(1500.0, $byYear['2028']['amortizationValue'], '');

		$this->assertEquals(0.0, round($byYear['2028']['endValue'], 2), 'le plan se solde');

		// Le cumul d'amortissement ne doit pas absorber la dépréciation : 10 000 − 1 500 = 8 500.
		$this->assertEquals(8500.0, $byYear['2028']['amortizationValueCumulated'], 'la dépréciation reste hors du cumul d\'amortissement');

	}

	/**
	 * Sur un dégressif, la dépréciation abaisse la valeur nette sur laquelle porte l'annuité, sans
	 * toucher au taux : c'est la valeur qui change, pas la durée. Le cumul d'amortissement en reste
	 * lui aussi indépendant.
	 */
	public function testDepreciationLowersNetValueOnDegressive(): void {

		// En dégressif la valeur nette descend plus vite : 3 500 en 2024 puis 2 275 en 2025 laissent
		// 4 225 € au 01/01/2026, dont 1 500 € de dépréciation retranchés donnent 2 725 €.
		$cRevision = new \Collection([
			$this->eRevision(Revision::DEPRECIATION, '2026-01-01', 2725.0),
		]);

		$table = AmortizationLib::computeTable($this->eAsset(Asset::DEGRESSIVE, 10000.0, 60, '2024-01-01', $cRevision));

		$byYear = [];
		foreach($table as $period) {
			$byYear[mb_substr($period['financialYear']['startDate'], 0, 4)] = $period;
		}

		$this->assertEquals(3500.0, $byYear['2024']['amortizationValue'], 'les exercices d\'avant sont intacts');
		$this->assertEquals(2725.0, $byYear['2026']['base'], 'l\'annuité porte sur la valeur nette diminuée');

		$cumulated = 0.0;
		foreach($table as $period) {
			$cumulated = round($cumulated + $period['amortizationValue'], 2);
		}

		$this->assertEquals(8500.0, $cumulated, 'le plan amortit la base moins la dépréciation');

	}

	/**
	 * Deux décisions le même jour sur la même fiche : une dépréciation et un changement de durée.
	 * Rien n'impose qu'un exercice n'en porte qu'une, et le moteur doit appliquer les deux — la base
	 * vient de la dépréciation, la durée du changement de durée.
	 *
	 * 10 000 € sur 60 mois, 4 000 € amortis fin 2025. Dépréciation de 1 500 € (base 4 500 €) et durée
	 * portée à 84 mois : il reste 60 mois, soit 900 €/an.
	 */
	public function testDepreciationAndDurationOnSameExercise(): void {

		// L'ordre place le changement de durée EN PREMIER : sans cela, retenir bêtement la première
		// révision de l'exercice donnerait la dépréciation par accident, et le test ne prouverait
		// rien du choix de la base.
		$cRevision = new \Collection([
			$this->eRevision(Revision::DURATION, '2026-01-01', 6000.0, 60, 84),
			$this->eRevision(Revision::DEPRECIATION, '2026-01-01', 4500.0),
		]);

		$table = AmortizationLib::computeTable($this->eAsset(Asset::LINEAR, 10000.0, 84, '2024-01-01', $cRevision));

		$byYear = [];
		foreach($table as $period) {
			$byYear[mb_substr($period['financialYear']['startDate'], 0, 4)] = $period;
		}

		$this->assertEquals(2000.0, $byYear['2024']['amortizationValue'], 'la durée d\'origine sert au premier segment');
		$this->assertEquals(4500.0, $byYear['2026']['base'], 'la base vient de la dépréciation, pas du changement de durée');
		$this->assertEquals(900.0, $byYear['2026']['amortizationValue'], 'la durée vient du changement de durée : 4 500 sur 60 mois');

	}

	/**
	 * Le symétrique du précédent : la dépréciation saisie en premier. Ni la base ni la durée ne
	 * doivent dépendre de l'ordre d'enregistrement — c'est le type qui décide, pas la position.
	 */
	public function testDurationTakenFromDurationRevisionWhateverTheOrder(): void {

		$cRevision = new \Collection([
			$this->eRevision(Revision::DEPRECIATION, '2026-01-01', 4500.0),
			$this->eRevision(Revision::DURATION, '2026-01-01', 6000.0, 60, 84),
		]);

		$table = AmortizationLib::computeTable($this->eAsset(Asset::LINEAR, 10000.0, 84, '2024-01-01', $cRevision));

		$byYear = [];
		foreach($table as $period) {
			$byYear[mb_substr($period['financialYear']['startDate'], 0, 4)] = $period;
		}

		$this->assertEquals(4500.0, $byYear['2026']['base'], 'la base reste celle de la dépréciation');
		$this->assertEquals(900.0, $byYear['2026']['amortizationValue'], 'la durée reste celle du changement de durée');

	}

	/**
	 * Une dépréciation n'emporte pas de durée : elle emprunte celle en vigueur à sa date d'effet.
	 * Quand un changement de durée l'a précédée, c'est la nouvelle durée qui s'applique — figer celle
	 * du jour de la saisie ferait repartir le segment sur une durée que la fiche ne porte plus.
	 *
	 * L'ordre compte pour que le test prouve quelque chose : la dépréciation vient AVANT le changement
	 * de durée, si bien que la durée portée par la fiche (84 mois) n'est PAS celle en vigueur à sa
	 * date d'effet (60 mois). Lire la fiche donnerait 1 166,67 € au lieu de 1 750 €.
	 *
	 * 10 000 € sur 60 mois depuis le 01/01/2024, soit 2 000 €/an. Dépréciation de 1 000 € au
	 * 01/01/2025 : base 8 000 − 1 000 = 7 000 € sur les 48 mois restants, soit 1 750 €/an. Puis durée
	 * portée à 84 mois au 01/01/2026 : 5 250 € sur les 60 mois restants, soit 1 050 €/an.
	 */
	public function testDepreciationBorrowsDurationInForceAtItsDate(): void {

		$cRevision = new \Collection([
			$this->eRevision(Revision::DEPRECIATION, '2025-01-01', 7000.0),
			$this->eRevision(Revision::DURATION, '2026-01-01', 5250.0, 60, 84),
		]);

		$table = AmortizationLib::computeTable($this->eAsset(Asset::LINEAR, 10000.0, 84, '2024-01-01', $cRevision));

		$byYear = [];
		foreach($table as $period) {
			$byYear[mb_substr($period['financialYear']['startDate'], 0, 4)] = $period;
		}

		$this->assertEquals(2000.0, $byYear['2024']['amortizationValue'], 'la durée d\'origine se lit sur le premier changement de durée');
		$this->assertEquals(7000.0, $byYear['2025']['base'], 'le segment part de la base dépréciée');
		$this->assertEquals(1750.0, $byYear['2025']['amortizationValue'], '7 000 sur les 48 mois qui restaient alors, pas sur les 72 de la durée actuelle');
		$this->assertEquals(1050.0, $byYear['2026']['amortizationValue'], 'le changement de durée reprend ensuite la main');

	}

}
?>
