<?php
namespace financialYear;

/**
 * L'assujettissement à la TVA posé par la reprise (`importFec step=vat hasVat=1`, `RepriseLib::vat()`) :
 * sur un exercice que l'historique laisse sans réponse, la structure est posée redevable sur les dates de
 * l'exercice, par l'écriture de la porte de l'écran (`ConfigurationLib::updateHasVatForPeriod()`), puis le
 * régime et la fréquence sont passés comme avant. Un exercice qui porte déjà une réponse, oui ou non, n'est
 * jamais réécrit, et rien ne s'écrit sans `hasVat=1` ni sans `write`.
 *
 * L'exercice est posé en 2097, année que le décor F1 ne porte pas, et `AccountingTest::setUp()` a vidé
 * l'historique de la structure : seule la réponse que le test pose entre en jeu.
 *
 * Lancement : dev/test package=financialYear file=RepriseVat
 */
class RepriseVatTest extends \account\AccountingTest {

	private const YEAR = '2097';

	/**
	 * Écriture par le modèle et non par FinancialYearLib::create(), comme RepriseVintageTest : build()
	 * refuserait un exercice ouvert qui ne suit pas le précédent.
	 */
	private function createYear(string $accountingMode): FinancialYear {

		$eFinancialYear = new FinancialYear([
			'startDate' => self::YEAR.'-01-01',
			'endDate' => self::YEAR.'-12-31',
			'status' => FinancialYear::OPEN,
			'accountingType' => FinancialYear::CASH,
			'accountingMode' => $accountingMode,
			'taxSystem' => FinancialYear::MICRO_BA,
			'legalCategory' => 1000,
			'associates' => 1,
		]);

		FinancialYear::model()->insert($eFinancialYear);

		return $eFinancialYear;

	}

	private function reset(): void {

		// Effacement par le modèle : le décor se remet à zéro entre deux régimes, la transaction du test retire le reste.
		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->delete();
		FinancialYear::model()->whereStartDate(self::YEAR.'-01-01')->delete();

	}

	private function answer(bool $hasVat, string $effectiveAt): void {

		$eConfigurationHistory = new \structure\ConfigurationHistory([
			'structure' => $this->eStructure,
			'field' => 'hasVat',
			'value' => ['hasVat' => $hasVat],
			'effectiveAt' => $effectiveAt,
		]);

		// Écriture par le modèle, comme HasVatGateTest : la réponse est posée telle quelle à la date voulue.
		\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

	}

	/**
	 * Un exercice sans réponse, comme celui que la structure a créé avant de répondre : l'historique commence
	 * après lui (HasVatGateTest, testMissingBeforeTheFirstAnswer). Un historique vide retomberait sur la réponse du
	 * jour de la structure.
	 */
	private function answerLater(): void {
		$this->answer(TRUE, (self::YEAR + 2).'-01-01');
	}

	private function hasVatOn(string $date): ?bool {
		return \structure\ConfigurationLib::getConfigurationForDate($this->eStructure, 'hasVat', $date);
	}

	private function getAdmin(): int {

		$eMember = \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get();

		$this->assertTrue($eMember->notEmpty(), 'un administrateur en poste signe la reprise');

		return $eMember['user']['id'];

	}

	/** @return string[] les lignes rendues, ou le message de l'exception en dernière ligne */
	private function vat(array $arguments, bool $write): array {

		$lines = [];
		$out = function(string $line) use(&$lines) {
			$lines[] = $line;
		};

		try {
			RepriseLib::vat($this->eStructure, $arguments + [
				'years' => self::YEAR,
				'vatSystem' => FinancialYear::SIMPLIFIE_AGRICOLE,
				'vatFrequency' => FinancialYear::ANNUALLY,
				'user' => $this->getAdmin(),
			], $write, $out);
		} catch(\Exception $e) {
			$lines[] = 'refusé : '.$e->getMessage();
		}

		return $lines;

	}

	public function testMissingAnswerIsPosedThenTheRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($hasVat === FALSE) {
				return;
			}

			$this->reset();
			$this->answerLater();
			$eFinancialYear = $this->createYear($accountingMode);

			$this->assertTrue(FinancialYearLib::isHasVatMissing($this->eStructure, $eFinancialYear), $accountingMode.' : l\'exercice part sans réponse');

			$lines = $this->vat(['hasVat' => '1'], FALSE);
			$this->assertTrue(FinancialYearLib::isHasVatMissing($this->eStructure, $eFinancialYear), $accountingMode.' : la simulation n\'écrit rien, rendu : '.implode(' | ', $lines));
			$this->assertTrue(str_contains(implode(' | ', $lines), 'redevable de la TVA à poser du '.self::YEAR.'-01-01 au '.self::YEAR.'-12-31'), $accountingMode.' : la simulation dit ce qu\'elle poserait, rendu : '.implode(' | ', $lines));

			$lines = $this->vat(['hasVat' => '1'], TRUE);
			$this->assertEquals(TRUE, $this->hasVatOn(self::YEAR.'-01-01'), $accountingMode.' : redevable au premier jour, rendu : '.implode(' | ', $lines));
			$this->assertEquals(TRUE, $this->hasVatOn(self::YEAR.'-12-31'), $accountingMode.' : redevable au dernier jour');
			$this->assertEquals(NULL, $this->hasVatOn((self::YEAR + 1).'-01-01'), $accountingMode.' : rien n\'est dit au-delà de l\'exercice');

			$eFinancialYear = FinancialYear::model()->select(['vatSystem', 'vatFrequency'])->whereId($eFinancialYear['id'])->get();
			$this->assertEquals(FinancialYear::SIMPLIFIE_AGRICOLE, $eFinancialYear['vatSystem'], $accountingMode.' : le régime suit, rendu : '.implode(' | ', $lines));
			$this->assertEquals(FinancialYear::ANNUALLY, $eFinancialYear['vatFrequency'], $accountingMode.' : la fréquence suit');

			$again = $this->vat(['hasVat' => '1'], TRUE);
			$this->assertTrue(str_contains(implode(' | ', $again), 'déjà en '), $accountingMode.' : relancé, rien ne bouge, rendu : '.implode(' | ', $again));

		});

	}

	public function testAnExistingAnswerIsNeverRewritten(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->reset();
			$this->createYear($accountingMode);
			$this->answer($hasVat, self::YEAR.'-01-01');

			$lines = $this->vat(['hasVat' => '1'], TRUE);

			$this->assertEquals($hasVat, $this->hasVatOn(self::YEAR.'-06-30'), $accountingMode.' : la réponse '.($hasVat ? 'oui' : 'non').' reste, rendu : '.implode(' | ', $lines));
			$this->assertFalse(str_contains(implode(' | ', $lines), 'redevable de la TVA du'), $accountingMode.' : rien n\'est posé, rendu : '.implode(' | ', $lines));

			if($hasVat === FALSE) {
				$this->assertTrue(str_contains(end($lines), 'ne se modifie pas'), $accountingMode.' : un exercice non assujetti refuse le régime, rendu : '.implode(' | ', $lines));
			}

		});

	}

	public function testNothingWithoutTheOption(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			if($hasVat === FALSE) {
				return;
			}

			$this->reset();
			$this->answerLater();
			$eFinancialYear = $this->createYear($accountingMode);

			$lines = $this->vat([], TRUE);

			$this->assertTrue(FinancialYearLib::isHasVatMissing($this->eStructure, $eFinancialYear), $accountingMode.' : sans hasVat=1, l\'exercice reste sans réponse, rendu : '.implode(' | ', $lines));

		});

	}

}
?>
