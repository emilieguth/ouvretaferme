<?php
namespace financialYear;

/**
 * `PUT financialYear` ne laisse pas un exercice dans une combinaison que la création refuse (glaçon G1,
 * gestion#C4) : changer le régime sans renvoyer l'impôt, la tenue sans le type, ou demander le livre des
 * recettes sur un réel se refuse par son nom. Le passage entre les deux réels garde son impôt, même vide, comme
 * le fait l'écran (`doUpdateReelSimplifie`).
 *
 * L'exercice joué est 2027 de F1, ouvert et sans écriture, où le régime et la tenue restent modifiables
 * (`FinancialYearLib::getPropertiesUpdate()`). Lancement : dev/test package=financialYear file=RegimeCoherenceApi
 */
class RegimeCoherenceApiTest extends \account\AccountingApiTest {

	/** L'exercice dans l'état de départ du cas. Sans `build()` : c'est l'état que la route doit ensuite faire évoluer. */
	private function setFinancialYear(array $values): FinancialYear {

		$eFinancialYear = $this->financialYearByYear('2027');

		FinancialYear::model()->update($eFinancialYear, $values);

		FinancialYearLib::deleteCache($this->eStructure);

		return $eFinancialYear;

	}

	private function put(FinancialYear $eFinancialYear, array $values): array {

		return $this->callApi('PUT', 'financialYear/{id}', ['properties' => array_keys($values)] + $values, ['id' => $eFinancialYear['id']]);

	}

	private function read(FinancialYear $eFinancialYear): array {

		return FinancialYear::model()
			->select(['taxSystem', 'accountingMode', 'accountingType', 'incomeTax'])
			->whereId($eFinancialYear)
			->get()
			->getArrayCopy();

	}

	public function testRegimeChangesStayCoherent(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = self::getRegimeLabel($accountingMode, $hasVat);

			$this->setRegime($accountingMode, $hasVat);

			if($this->assertDecorPresent(\journal\OperationLib::countByFinancialYear($this->financialYearByYear('2027')) === 0, 'l\'exercice 2027 sans écriture') === FALSE) {
				return;
			}

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {

				// Du micro au livre des recettes vers le réel en comptabilité complète : l'impôt manque
				$eFinancialYear = $this->setFinancialYear(['taxSystem' => FinancialYear::MICRO_BA, 'accountingMode' => FinancialYear::CASH_RECEIPTS, 'accountingType' => FinancialYear::CASH, 'incomeTax' => NULL]);
				$before = $this->read($eFinancialYear);

				$response = $this->put($eFinancialYear, ['accountingMode' => FinancialYear::ACCOUNTING, 'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE]);
				$this->assertEquals(400, $response['status'], $label.'réel sans impôt');
				$this->assertEquals('FinancialYear::incomeTax.required', $response['body'][0]['code'] ?? NULL, $label.'refusé par son nom');
				$this->assertEquals($before, $this->read($eFinancialYear), $label.'exercice inchangé');

				$response = $this->put($eFinancialYear, ['accountingMode' => FinancialYear::ACCOUNTING, 'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE, 'incomeTax' => FinancialYear::IR]);
				$this->assertEquals(200, $response['status'], $label.'réel avec son impôt');
				$this->assertEquals([
					'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
					'accountingMode' => FinancialYear::ACCOUNTING,
					'accountingType' => FinancialYear::CASH,
					'incomeTax' => FinancialYear::IR,
				], $this->read($eFinancialYear), $label.'réel simplifié en trésorerie, admis par l\'article 74 du CGI');

				return;

			}

			// Du réel vers le micro au livre des recettes : l'impôt du réel resterait, puis le type de l'engagement
			$eFinancialYear = $this->setFinancialYear(['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE, 'accountingMode' => FinancialYear::ACCOUNTING, 'accountingType' => FinancialYear::ACCRUAL, 'incomeTax' => FinancialYear::IR]);
			$before = $this->read($eFinancialYear);

			$response = $this->put($eFinancialYear, ['accountingMode' => FinancialYear::CASH_RECEIPTS, 'taxSystem' => FinancialYear::MICRO_BA]);
			$this->assertEquals(400, $response['status'], $label.'micro avec l\'impôt du réel');
			$this->assertEquals('FinancialYear::incomeTax.micro', $response['body'][0]['code'] ?? NULL, $label.'refusé par son nom');

			$response = $this->put($eFinancialYear, ['accountingMode' => FinancialYear::CASH_RECEIPTS, 'taxSystem' => FinancialYear::MICRO_BA, 'incomeTax' => NULL]);
			$this->assertEquals(400, $response['status'], $label.'livre des recettes à l\'engagement');
			$this->assertEquals('FinancialYear::accountingMode.accountingType', $response['body'][0]['code'] ?? NULL, $label.'refusé par son nom');
			$this->assertEquals($before, $this->read($eFinancialYear), $label.'exercice inchangé');

			// Le livre des recettes demandé sur un réel, sans le régime dans l'envoi
			$response = $this->put($eFinancialYear, ['accountingMode' => FinancialYear::CASH_RECEIPTS]);
			$this->assertEquals(400, $response['status'], $label.'livre des recettes sur un réel');
			$this->assertEquals('FinancialYear::accountingMode.micro', $response['body'][0]['code'] ?? NULL, $label.'refusé par son nom');

			// Le réel normal sur une comptabilité de trésorerie, sans le type dans l'envoi
			$eFinancialYear = $this->setFinancialYear(['accountingType' => FinancialYear::CASH]);

			$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::BA_REEL_NORMAL]);
			$this->assertEquals(400, $response['status'], $label.'réel normal en trésorerie');
			$this->assertEquals('FinancialYear::taxSystem.accrual', $response['body'][0]['code'] ?? NULL, $label.'refusé par son nom');

			$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::BA_REEL_NORMAL, 'accountingType' => FinancialYear::CASH]);
			$this->assertEquals(200, $response['status'], $label.'réel normal avec le type dans l\'envoi');
			$this->assertEquals(FinancialYear::ACCRUAL, $this->read($eFinancialYear)['accountingType'], $label.'le type suit le réel normal (`accountingType.reelNormal`)');

			// Le passage entre les deux réels garde son impôt, même vide, comme l'écran le fait
			$eFinancialYear = $this->setFinancialYear(['taxSystem' => FinancialYear::BA_REEL_NORMAL, 'accountingType' => FinancialYear::ACCRUAL, 'incomeTax' => NULL]);

			$response = $this->put($eFinancialYear, ['taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE]);
			$this->assertEquals(200, $response['status'], $label.'du réel normal au réel simplifié');

		});

	}

}
?>
