<?php
namespace proof;

/**
 * Planche 14, G1-3 : un justificatif a ses valeurs quand il est lu, ou quand son montant TTC a été
 * saisi. La même règle ouvre « Créer l'écriture » (`getFill()`), la proposition de rattachement
 * (`isCandidate()`) et le point des dettes. Saisir le montant fige la devise. Un seul taux sans base
 * lue prend le TTC moins la TVA, calculé par `getRates()` et jamais écrit : une base lue reste.
 * À plusieurs taux (G3-13), chaque base vaut sa TVA divisée par son taux, l'arrondi allant sur la plus
 * grosse, et un taux à 0 % reçoit le reste du HT.
 *
 * Lancement : dev/test package=proof file=ProofValues
 */
class ProofValuesTest extends ProofFixtureTest {

	public function testDepositHasNoValues(): void {

		$eProof = $this->reload($this->depositOk());

		$this->assertFalse($eProof->hasValues(), 'un justificatif déposé et non lu n\'a pas ses valeurs');
		$this->assertEquals(NULL, WritingLib::getFill($eProof, 180.0, \journal\Operation::DEBIT), 'il ne propose aucune écriture');

	}

	public function testTypedAmountGivesValues(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->correct($this->reload($this->depositOk()), ['date', 'amount', 'currency'], ['date' => '2026-03-15', 'amount' => '180', 'currency' => 'EUR']);

		$this->assertTrue($eProof['reading'] !== Proof::READ, 'contrôle du décor : le justificatif n\'est pas lu');
		$this->assertTrue($eProof->hasValues(), 'le montant saisi vaut une valeur lue');
		$this->assertTrue($eProof['edited']->value(Proof::CURRENCY), 'saisir le montant fige la devise, qu\'une lecture arrivée après ne change pas');
		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($eProof, 180.0, \journal\Operation::DEBIT), '« Créer l\'écriture » s\'offre');

		$eProofCandidate = Proof::model()
			->select(['id', 'createdAt', 'folder', 'attached' => ProofLib::getAttachedSql(), ...SuggestionLib::PROPERTIES])
			->whereId($eProof)
			->get();

		$this->assertTrue(SuggestionLib::isCandidate($eProofCandidate), 'il se propose au rattachement');

	}

	/**
	 * G3-3 : « Lecture en cours » et « n'a pas pu être lu » tombent dès que le justificatif a ses
	 * valeurs, saisies avant ou après l'issue de la lecture.
	 */
	public function testReadingStateFallsWithValues(): void {

		$this->connectAs(\structure\Role::FULL);

		foreach([Proof::READING => 'isReading', Proof::UNREADABLE => 'isUnreadable'] as $reading => $method) {

			$eProof = $this->depositOk();
			$eProof['reading'] = $reading;
			ProofLib::update($eProof, ['reading']); // L'état que la file pose, sans la file : la lecture n'est pas l'objet de ce cas
			$eProof = $this->reload($eProof);

			$this->assertTrue($eProof->$method(), $reading.' : la mention s\'affiche sans valeurs');

			$eProof = $this->correct($eProof, ['date', 'amount', 'currency'], ['date' => '2026-03-15', 'amount' => '180', 'currency' => 'EUR']);

			$this->assertEquals([$reading, FALSE], [$eProof['reading'], $eProof->$method()], $reading.' : elle tombe avec le montant saisi');

		}

	}

	public function testTypedDateAloneGivesNoValues(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->correct($this->reload($this->depositOk()), ['date'], ['date' => '2026-03-15']);

		$this->assertFalse($eProof->hasValues(), 'une date seule ne suffit pas');

	}

	public function testTypedVatSetsBase(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->correct($this->reload($this->depositOk()), ['amount', 'currency'], ['amount' => '120', 'currency' => 'EUR']);
		$eProof = $this->correct($eProof, ['vatByRate'], ['vatByRate' => [['rate' => '20', 'amount' => '20']]]);

		$this->assertEquals(100.0, WritingLib::getRates($eProof)[0]['base'], 'la base est le TTC moins la TVA');
		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($eProof, 120.0, \journal\Operation::DEBIT), 'sans faux écart de TVA');

	}

	public function testTypedAmountAfterVatSetsBase(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->correct($this->reload($this->depositOk()), ['vatByRate'], ['vatByRate' => [['rate' => '20', 'amount' => '20']]]);
		$eProof = $this->correct($eProof, ['amount', 'currency'], ['amount' => '120', 'currency' => 'EUR']);

		$this->assertEquals(100.0, WritingLib::getRates($eProof)[0]['base'], 'la TVA saisie avant le TTC prend sa base quand le TTC arrive');
		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($eProof, 120.0, \journal\Operation::DEBIT), 'sans faux écart de TVA, quel que soit l\'ordre');

	}

	public function testCorrectionRecomputesBase(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->correct($this->reload($this->depositOk()), ['amount', 'currency'], ['amount' => '120', 'currency' => 'EUR']);
		$eProof = $this->correct($eProof, ['vatByRate'], ['vatByRate' => [['rate' => '20', 'amount' => '20']]]);

		$eProof = $this->correct($eProof, ['amount', 'currency'], ['amount' => '150', 'currency' => 'EUR']);
		$this->assertEquals(130.0, WritingLib::getRates($eProof)[0]['base'], 'corriger le TTC recalcule la base');

		$eProof = $this->correct($eProof, ['vatByRate'], ['vatByRate' => [['rate' => '20', 'amount' => '25']]]);
		$this->assertEquals(125.0, WritingLib::getRates($eProof)[0]['base'], 'corriger la TVA recalcule la base');
		$this->assertEquals(NULL, $eProof['vatByRate'][0]['base'], 'la base calculée ne s\'écrit pas');
		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($eProof, 150.0, \journal\Operation::DEBIT), 'le faux écart ne revient pas au deuxième passage');

	}

	public function testSeveralRatesKeepTheirBases(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->correct($this->reload($this->depositOk()), ['vatByRate'], ['vatByRate' => [['rate' => '20', 'amount' => '20'], ['rate' => '5.5', 'amount' => '1.1']]]);
		$eProof = $this->correct($eProof, ['amount', 'currency'], ['amount' => '141.1', 'currency' => 'EUR']);

		$this->assertEquals([NULL, NULL], array_column($eProof['vatByRate'], 'base'), 'avec plusieurs taux, aucune base ne se déduit');

	}

	/** L'exemple de la recette : 165,50 TTC, 5,50 de TVA à 5,5 % et 10,00 à 20 %. */
	public function testSeveralRatesComputeTheirBases(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->correct($this->reload($this->depositOk()), ['amount', 'currency'], ['amount' => '165.5', 'currency' => 'EUR']);
		$eProof = $this->correct($eProof, ['vatByRate'], ['vatByRate' => [['rate' => '5.5', 'amount' => '5.5'], ['rate' => '20', 'amount' => '10']]]);

		$this->assertEquals([100.0, 50.0], array_column(WritingLib::getRates($eProof), 'base'), 'chaque base vaut sa TVA divisée par son taux');
		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($eProof, 165.5, \journal\Operation::DEBIT), 'les montants sont repris');

	}

	public function testSeveralRatesRoundingGoesToTheLargestBase(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->correct($this->reload($this->depositOk()), ['amount', 'currency'], ['amount' => '39.17', 'currency' => 'EUR']);
		$eProof = $this->correct($eProof, ['vatByRate'], ['vatByRate' => [['rate' => '5.5', 'amount' => '1'], ['rate' => '20', 'amount' => '3.33']]]);

		$rates = WritingLib::getRates($eProof);

		$this->assertEquals([18.19, 16.65], array_column($rates, 'base'), '18,18 et 16,65 au centime, et le centime d\'écart va sur la plus grosse base');
		$this->assertEquals(39.17, round(array_sum(array_column($rates, 'base')) + array_sum(array_column($rates, 'amount')), 2), 'le HT et la TVA font le TTC');

	}

	public function testZeroRateTakesTheRest(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->correct($this->reload($this->depositOk()), ['amount', 'currency'], ['amount' => '150', 'currency' => 'EUR']);
		$eProof = $this->correct($eProof, ['vatByRate'], ['vatByRate' => [['rate' => '0', 'amount' => '0'], ['rate' => '20', 'amount' => '20']]]);

		$this->assertEquals([30.0, 100.0], array_column(WritingLib::getRates($eProof), 'base'), 'le taux à 0 % reçoit le HT restant');

	}

	public function testSeveralRatesComputeNothingWhenTheyCannot(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->read($this->depositOk(), 150.0, [['rate' => 0.0, 'base' => NULL, 'amount' => 0.0], ['rate' => 0.0, 'base' => NULL, 'amount' => 0.0], ['rate' => 20.0, 'base' => NULL, 'amount' => 20.0]]);

		$this->assertEquals([0.0, 0.0, 0.0], array_column(WritingLib::getRates($eProof), 'base'), 'deux taux à 0 % lus ne disent pas comment partager le reste');

		$eProof = $this->correct($eProof, ['vatByRate'], ['vatByRate' => [['rate' => '5.5', 'amount' => '5.5'], ['rate' => '20', 'amount' => '10']]]);
		$eProof = $this->correct($eProof, ['amount', 'currency'], ['amount' => '20', 'currency' => 'EUR']);

		$this->assertEquals([0.0, 0.0], array_column(WritingLib::getRates($eProof), 'base'), 'une base qui deviendrait négative ne se calcule pas');
		$this->assertTrue(WritingLib::getFill($eProof, 20.0, \journal\Operation::DEBIT) !== WritingLib::FULL, 'et les montants ne sont pas repris');

	}

	public function testReadWithoutBaseIsComputed(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->read($this->depositOk(), 120.0, [['rate' => 20.0, 'base' => NULL, 'amount' => 20.0]]);

		$eProof = $this->correct($eProof, ['vatByRate'], ['vatByRate' => [['rate' => '20', 'amount' => '20']]]);
		$this->assertEquals(100.0, WritingLib::getRates($eProof)[0]['base'], 'une lecture sans base se calcule comme une saisie');

		$eProof = $this->correct($eProof, ['amount', 'currency'], ['amount' => '150', 'currency' => 'EUR']);
		$this->assertEquals(130.0, WritingLib::getRates($eProof)[0]['base'], 'et la base calculée suit la correction du TTC');

	}

	public function testReadWithoutBaseFollowsAmount(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->read($this->depositOk(), 120.0, [['rate' => 20.0, 'base' => NULL, 'amount' => 20.0]]);

		$eProof = $this->correct($eProof, ['amount', 'currency'], ['amount' => '150', 'currency' => 'EUR']);
		$this->assertEquals(130.0, WritingLib::getRates($eProof)[0]['base'], 'une lecture sans base se calcule dès la correction du TTC');

	}

	public function testReadAfterTypedAmount(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->correct($this->reload($this->depositOk()), ['amount', 'currency'], ['amount' => '120', 'currency' => 'EUR']);
		$eProof = $this->read($eProof, 120.0, [['rate' => 20.0, 'base' => NULL, 'amount' => 20.0]]);

		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($eProof, 120.0, \journal\Operation::DEBIT), 'une lecture sans base arrivée après le TTC saisi ne fait pas de faux écart');

	}

	public function testReadBaseIsKept(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->read($this->depositOk(), 16.88, [['rate' => 5.5, 'base' => 16.0, 'amount' => 0.88]]);

		$eProof = $this->correct($eProof, ['amount', 'currency'], ['amount' => '20', 'currency' => 'EUR']);
		$this->assertEquals(16.0, WritingLib::getRates($eProof)[0]['base'], 'corriger le TTC ne réécrit pas une base lue');

		$eProof = $this->correct($eProof, ['vatByRate'], ['vatByRate' => [['rate' => '5.5', 'amount' => '1.10']]]);
		$this->assertEquals(16.0, WritingLib::getRates($eProof)[0]['base'], 'corriger la TVA non plus');
		$this->assertEquals(16.0, $eProof['vatByRate'][0]['base'], 'et la base lue reste écrite telle quelle');
		$this->assertEquals(WritingLib::VAT_MISMATCH, WritingLib::getFill($eProof, 20.0, \journal\Operation::DEBIT), 'l\'écart reste le signal');

	}

	public function testTicketRoundingIsAbsorbed(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->read($this->depositOk(), 82.07, [['rate' => 20.0, 'base' => 68.40, 'amount' => 13.68]]);

		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($eProof, 82.07, \journal\Operation::DEBIT), 'un centime de trop sur un taux est l\'arrondi du ticket, les montants sont repris');
		$this->assertEquals([['base' => 68.39, 'rate' => 20.0, 'amount' => 13.68]], WritingLib::getRates($eProof), 'le TTC et la TVA lus se gardent, le HT est leur différence');
		$this->assertEquals(68.40, $eProof['vatByRate'][0]['base'], 'la base lue reste écrite telle quelle');

		$eProof = $this->read($eProof, 15.72, [['rate' => 20.0, 'base' => 13.09, 'amount' => 2.62]]);

		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($eProof, 15.72, \journal\Operation::DEBIT), 'un centime de moins aussi');
		$this->assertEquals(13.10, WritingLib::getRates($eProof)[0]['base'], 'le HT prend le centime');

		$eProof = $this->read($eProof, 54.57, [['rate' => 20.0, 'base' => 20.0, 'amount' => 4.0], ['rate' => 5.5, 'base' => 30.0, 'amount' => 0.55]]);

		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($eProof, 54.57, \journal\Operation::DEBIT), 'deux taux lus tolèrent deux centimes');
		$this->assertEquals([20.02, 30.0], array_column(WritingLib::getRates($eProof), 'base'), 'l\'écart va au taux le plus fort, même sur la plus petite base');

	}

	public function testGapBeyondRoundingStays(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->read($this->depositOk(), 82.06, [['rate' => 20.0, 'base' => 68.40, 'amount' => 13.68]]);

		$this->assertEquals(WritingLib::VAT_MISMATCH, WritingLib::getFill($eProof, 82.06, \journal\Operation::DEBIT), 'deux centimes sur un seul taux restent un écart (CL-18)');
		$this->assertEquals(68.40, WritingLib::getRates($eProof)[0]['base'], 'et la base lue reste citée');

		$eProof = $this->read($eProof, 54.58, [['rate' => 20.0, 'base' => 20.0, 'amount' => 4.0], ['rate' => 5.5, 'base' => 30.0, 'amount' => 0.55]]);

		$this->assertEquals(WritingLib::VAT_MISMATCH, WritingLib::getFill($eProof, 54.58, \journal\Operation::DEBIT), 'trois centimes sur deux taux restent un écart');

	}

	public function testVatOverAmountKeepsTheGap(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->read($this->reload($this->depositOk()), 10.0, [['rate' => 20.0, 'base' => NULL, 'amount' => 20.0]]);

		$this->assertEquals(WritingLib::VAT_MISMATCH, WritingLib::getFill($eProof, 10.0, \journal\Operation::DEBIT), 'une TVA lue plus grande que le TTC ne donne pas de base négative, l\'écart reste');

		$this->assertTrue($this->refused($eProof, ['vatByRate'], ['vatByRate' => [['rate' => '20', 'amount' => '20']]], 'Proof::vatByRate.vatOverAmount'), 'saisie, elle est refusée');

	}

	public function testVatEqualToAmountKeepsTheGap(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->correct($this->reload($this->depositOk()), ['amount', 'currency'], ['amount' => '20', 'currency' => 'EUR']);
		$eProof = $this->correct($eProof, ['vatByRate'], ['vatByRate' => [['rate' => '20', 'amount' => '20']]]);

		$this->assertEquals(WritingLib::VAT_MISMATCH, WritingLib::getFill($eProof, 20.0, \journal\Operation::DEBIT), 'une TVA égale au TTC ne propose rien à 0 € HT, l\'écart reste');

	}

	public function testVatWithoutAmountKeepsNoBase(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->correct($this->reload($this->depositOk()), ['vatByRate'], ['vatByRate' => [['rate' => '20', 'amount' => '20']]]);

		$this->assertEquals(NULL, $eProof['vatByRate'][0]['base'], 'sans TTC, la base ne se déduit pas');

	}

	private function read(Proof $eProof, float $amount, array $vatByRate): Proof {

		// Sans build() : la lecture n'est pas une saisie, ReadLib pose ses valeurs puis les écrit par ProofLib::update(), comme ici.
		$eProof['reading'] = Proof::READ;
		$eProof['amount'] = $amount;
		$eProof['currency'] = 'EUR';
		$eProof['vatByRate'] = $vatByRate;

		ProofLib::update($eProof, ['reading', 'amount', 'currency', 'vatByRate']);

		return $this->reload($eProof);

	}

	/** La correction telle que la fiche la fait : `build()` puis `update()` sur ce qui a été construit. */
	private function refused(Proof $eProof, array $properties, array $input, string $fail): bool {

		$fw = new \FailWatch();

		$eProof->build($properties, $input, new \PropertyList());

		return $fw->has($fail);

	}

	private function correct(Proof $eProof, array $properties, array $input): Proof {

		$fw = new \FailWatch();

		$l = new \PropertyList();
		$eProof->build($properties, $input, $l);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('correction refusée : '.json_encode($fw->get())));

		ProofLib::update($eProof, $l->getBuilt());

		return $this->reload($eProof);

	}

}
?>
