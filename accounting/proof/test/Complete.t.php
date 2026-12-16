<?php
namespace proof;

/**
 * G2-1 : « Compléter » réunit les valeurs d'un justificatif en un seul formulaire. Le bouton paraît
 * tant que manque le tiers, la date ou le montant TTC, et un champ vide à l'ouverture et laissé vide ne
 * s'écrit pas, pour qu'une valeur lue pendant la saisie ne soit pas effacée.
 *
 * Lancement : dev/test package=proof file=Complete
 */
class CompleteTest extends ProofFixtureTest {

	public function testEmptyFieldsAreNotBuilt(): void {

		$eProof = $this->reload($this->depositOk());

		$this->assertEquals(['direction', 'date', 'number'], ProofLib::getPropertiesComplete($eProof, [
			'direction' => Proof::IN,
			'thirdParty' => '',
			'date' => '2026-10-01',
			'amount' => '',
			'currency' => 'EUR',
			'vatByRate' => [['rate' => '20', 'amount' => '']],
			'number' => 'F-12',
		], FALSE), 'ni le tiers, ni le montant et sa devise, ni la TVA sans montant');

		$this->assertEquals(['direction', 'amount', 'vatByRate', 'currency'], ProofLib::getPropertiesComplete($eProof, [
			'direction' => Proof::IN,
			'amount' => '12.00',
			'currency' => 'EUR',
			'vatByRate' => [['rate' => '20', 'amount' => '2.00']],
		], FALSE), 'le montant emporte sa devise, la TVA compte dès qu\'un taux a son montant');

		$this->assertEquals(['direction', 'date'], ProofLib::getPropertiesComplete($eProof, [
			'direction' => Proof::IN,
			'date' => '',
			'filled' => ['date'],
		], FALSE), 'un champ prérempli à l\'ouverture puis vidé se construit, pour être vidé (G4-5)');

	}

	/**
	 * G4-5 : « Corriger » passe par `acceptModify()` sur un justificatif qui a ses valeurs. Libre, il
	 * change tout, y compris en vidant ; rattaché, il ne reste que la référence quand elle manque.
	 */
	public function testModify(): void {

		$this->connectAs(\structure\Role::FULL);

		$date = $this->getFinancialYear()['startDate'];
		$eThirdParty = $this->createThirdPartyByName('Quincaillerie du décor modifié '.uniqid());

		$eProof = $this->depositOk();

		$this->assertTrue($this->complete($eProof, ['direction' => Proof::IN, 'thirdParty' => $eThirdParty['id'], 'date' => $date, 'amount' => '96.00', 'currency' => 'EUR', 'vatByRate' => [['rate' => '20', 'amount' => '16.00']]])->ok(), 'les valeurs se posent');

		$eProof = $this->reload($eProof);

		$this->assertEquals([FALSE, TRUE], [$eProof->acceptComplete(), $eProof->acceptModify()], 'complet et libre, il se modifie');
		$this->assertEquals(['direction', 'nature', 'thirdParty', 'siren', 'date', 'amount', 'vatByRate', 'number', 'paymentMethod'], ProofLib::getPropertiesEditable($eProof, FALSE), 'tous ses champs');
		$this->assertEquals(['direction', 'thirdParty', 'date', 'amount', 'vatByRate'], ProofLib::getPropertiesFilled($eProof, ProofLib::getPropertiesEditable($eProof, FALSE)), 'remplis à l\'ouverture, sauf la référence');

		$this->assertTrue($this->complete($eProof, ['date' => '', 'filled' => ['date']])->ok(), 'une date préremplie se vide');
		$this->assertEquals(NULL, $this->reload($eProof)['date'], 'et part de la base');

		$this->assertTrue($this->complete($eProof, ['date' => $date])->ok(), 'elle se repose');

		// Le formulaire entier repart avec le montant et la TVA préremplis : corriger le type depuis le panneau les retourne
		$input = ['direction' => Proof::IN, 'amount' => '96.00', 'currency' => 'EUR', 'vatByRate' => [['rate' => '20', 'amount' => '16.00']], 'filled' => ['amount', 'vatByRate']];

		$this->assertTrue($this->complete($eProof, $input + ['nature' => Proof::CREDIT_NOTE])->ok(), 'le type se corrige depuis le panneau');
		$eProof = $this->reload($eProof);
		$this->assertEquals([-96.0, -16.0], [$eProof['amount'], $eProof['vatByRate'][0]['amount']], 'un avoir, le montant et la TVA suivent');

		$this->assertTrue($this->complete($eProof, ['direction' => Proof::IN, 'amount' => '-96.00', 'currency' => 'EUR', 'vatByRate' => [['rate' => '20', 'amount' => '-16.00']], 'filled' => ['amount', 'vatByRate'], 'nature' => Proof::INVOICE])->ok(), 'il redevient une facture');
		$this->assertEquals(96.0, $this->reload($eProof)['amount'], 'et son montant redevient positif');

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -96.0, 'Achat de quincaillerie', $date);
		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'rattaché à une opération');

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof->acceptModify(), 'rattaché sans référence, il se modifie encore');
		$this->assertEquals(['nature', 'siren', 'number'], ProofLib::getPropertiesEditable($eProof, FALSE), 'le type, qui retourne le signe sans changer ce que la pièce couvre, le SIREN et la référence, vides, sans le mode, qui ne sert plus à proposer une opération');
		$this->assertEquals([], ProofLib::getPropertiesFilled($eProof, ['number']), 'la référence vide ne repart pas en filled[]');

		$this->assertTrue($this->complete($eProof, [])->ok(), 'enregistré sans rien remplir, rien ne s\'écrit');
		$this->assertTrue($this->complete($eProof, ['number' => 'QE-0042'])->ok(), 'la référence se pose');

		$this->assertFalse($this->reload($eProof)->acceptModify(), 'rattaché sans valeur vide, plus rien à modifier');

	}

	public function testCompleteWritesWhatIsFilled(): void {

		$eProof = $this->depositOk();

		$this->assertTrue($this->reload($eProof)->acceptComplete(), 'un justificatif déposé sans valeur se complète');

		$fw = $this->complete($eProof, [
			'direction' => Proof::IN,
			'thirdParty' => '',
			'date' => '2026-10-01',
			'amount' => '24.00',
			'currency' => 'EUR',
			'vatByRate' => [['rate' => '20', 'amount' => '4.00']],
			'number' => '',
		]);

		$this->assertTrue($fw->ok(), 'le formulaire est accepté');

		$eProof = $this->reload($eProof);

		$this->assertEquals('2026-10-01', $eProof['date']);
		$this->assertEquals(24.0, $eProof['amount']);
		$this->assertEquals(4.0, $eProof['vatByRate'][0]['amount']);
		$this->assertTrue($eProof['edited']->value(Proof::DATE), 'la date saisie est une valeur corrigée');
		$this->assertTrue($eProof['edited']->value(Proof::AMOUNT), 'le montant saisi aussi');
		$this->assertFalse($eProof['edited']->value(Proof::NUMBER), 'la référence laissée vide ne l\'est pas');
		$this->assertTrue($eProof->acceptComplete(), 'le tiers manque encore');

		$eThirdParty = $this->createThirdPartyByName('Emballages Ravel du décor');

		$this->assertTrue($this->complete($eProof, ['direction' => Proof::IN, 'thirdParty' => $eThirdParty['id']])->ok(), 'le tiers seul est accepté');

		$eProof = $this->reload($eProof);

		$this->assertEquals('2026-10-01', $eProof['date'], 'la date reste');
		$this->assertFalse($eProof->acceptComplete(), 'tiers, date et montant posés : plus rien à compléter');

	}

	public function testEmptyFieldKeepsReadValue(): void {

		$eProof = $this->reload($this->depositOk());

		// La lecture pose le montant sans passer par build() ni marquer la valeur corrigée : le décor
		// reproduit ce qu'elle laisse, une valeur arrivée pendant que le formulaire était ouvert.
		$eProof['amount'] = 42.0;
		ProofLib::update($eProof, ['amount']);

		$this->assertTrue($this->complete($eProof, ['direction' => Proof::IN, 'date' => '2026-10-02', 'amount' => ''])->ok());

		$eProof = $this->reload($eProof);

		$this->assertEquals(42.0, $eProof['amount'], 'le montant lu n\'est pas effacé par le champ resté vide');
		$this->assertFalse($eProof['edited']->value(Proof::AMOUNT), 'ni marqué corrigé');

	}

	public function testAttachedCompletesOnlyEmptyValues(): void {

		$this->connectAs(\structure\Role::FULL);

		$date = $this->getFinancialYear()['startDate'];
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -14.0, 'Achat de piquets', $date);

		$eProof = $this->depositOk();
		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'rattaché à une opération');

		$this->assertTrue($this->reload($eProof)->acceptComplete(), 'rattaché sans valeur, il se complète');

		$this->assertTrue($this->complete($eProof, ['date' => $date, 'amount' => '14.00', 'currency' => 'EUR'])->ok(), 'les valeurs vides se posent');

		$fw = $this->complete($eProof, ['date' => date('Y-m-d', strtotime($date.' +1 day'))]);

		$this->assertTrue($fw->has('Proof::date.filled'), 'une date déjà posée ne change plus');
		$this->assertEquals($date, $this->reload($eProof)['date'], 'et reste en base');

		$this->assertTrue($this->complete($eProof, ['number' => 'F-14'])->ok(), 'la référence vide se pose encore');

		$eProof = $this->reload($eProof);
		$eProof['cProofCashflow']->first()['eFinancialYear']['closeDate'] = $date;
		$eProof['cProofCashflow']->first()['eFinancialYear']['status'] = \financialYear\FinancialYear::CLOSE;

		$this->assertFalse($eProof->acceptCorrect(), 'l\'exercice du rattachement clos, plus rien ne se complète');
		$this->assertFalse($eProof->acceptCorrectProperty('dueDate'), 'pas même une valeur vide');

	}

	public function testVatIsMissingOnlyWhenTheStructureHasVat(): void {

		$eProof = $this->reload($this->depositOk());

		$eProof['thirdPartyName'] = 'Emballages Ravel';
		$eProof['date'] = '2026-10-01';
		$eProof['amount'] = 24.0;

		$eProof['isVatRequired'] = FALSE;
		$this->assertFalse($eProof->acceptComplete(), 'sans TVA à déclarer, tiers, date et TTC suffisent');

		$eProof['isVatRequired'] = TRUE;
		$this->assertTrue($eProof->acceptComplete(), 'redevable, la TVA manque');

		$eProof['vatByRate'] = [['rate' => 20.0, 'base' => NULL, 'amount' => 4.0]];
		$this->assertFalse($eProof->acceptComplete(), 'la TVA posée, plus rien ne manque');

	}

	public function testVatRates(): void {

		$eProof = $this->depositOk();

		$fw = $this->complete($eProof, ['amount' => '24.00', 'currency' => 'EUR', 'vatByRate' => [['rate' => '20', 'amount' => '2.00'], ['rate' => '20', 'amount' => '1.00']]]);
		$this->assertTrue($fw->has('Proof::vatByRate.duplicateRate'), 'un taux donné deux fois est refusé');

		$fw = $this->complete($eProof, ['amount' => '24.00', 'currency' => 'EUR', 'vatByRate' => [['rate' => '20', 'amount' => '30.00']]]);
		$this->assertTrue($fw->has('Proof::vatByRate.vatOverAmount'), 'une TVA au-delà du TTC est refusée');

		$fw = $this->complete($eProof, ['amount' => '-24.00', 'currency' => 'EUR', 'vatByRate' => [['rate' => '20', 'amount' => '-4.00'], ['rate' => '5.5', 'amount' => '-0.50']]]);
		$this->assertTrue($fw->ok(), 'un avoir à deux taux est accepté : '.$fw);

		$this->assertEquals([20.0, 5.5], array_column($this->reload($eProof)['vatByRate'], 'rate'), 'chaque taux a sa ligne');

	}

	/** L'écran comme la page `complete` le prépare, pour que chaque champ du describer soit rendu au moins une fois. */
	public function testScreenShowsEveryField(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->reload($this->depositOk());
		ProofLib::fillFiles(new \Collection([$eProof]));
		$eProof['isAccrual'] = TRUE;

		$properties = ProofLib::getPropertiesEditable($eProof, TRUE);
		$h = new ProofUi()->complete($eProof, $properties, ProofLib::getPropertiesFilled($eProof, $properties), 'list')->body;

		// Le groupe porte le nom de la propriété, sans quoi ses refus tombent dans le bandeau global
		foreach(['direction', 'nature', 'thirdParty', 'date', 'amount currency', 'vatByRate', 'number', 'dueDate'] as $wrapper) {
			$this->assertTrue(str_contains($h, 'data-wrapper="'.$wrapper.'"'), 'le groupe '.$wrapper.' est rendu');
		}

		$this->assertTrue(str_contains($h, 'proof-complete-ht'), 'le montant HT est rendu');

	}

	public function testDueDateOnlyWithAccrual(): void {

		$eProof = $this->reload($this->depositOk());
		$input = ['dueDate' => '2026-11-30'];

		$this->assertEquals([], ProofLib::getPropertiesComplete($eProof, $input, FALSE), 'en trésorerie, l\'échéance ne se pose pas');
		$this->assertEquals(['dueDate'], ProofLib::getPropertiesComplete($eProof, $input, TRUE), 'à l\'engagement, elle se pose');

	}

	/**
	 * R-49 : une structure qui n'a encore ouvert aucun exercice corrige ses justificatifs en trésorerie.
	 * L'an 1995, qu'aucun exercice du décor ne couvre, tient lieu de structure sans exercice : ni la date
	 * lue ni le jour ne trouvent d'exercice, et l'exercice affiché est vide.
	 */
	public function testWithoutFinancialYearCorrectsInCash(): void {

		$eProof = $this->reload($this->depositOk());
		$eProof['date'] = '1995-03-15';

		$this->setClock('1995-03-15 10:00:00');

		$eFinancialYear = WritingLib::getFinancialYearForJournal($eProof, new \financialYear\FinancialYear());

		$this->assertTrue($eFinancialYear->empty(), 'aucun exercice ne s\'ouvre');
		$this->assertFalse($eFinancialYear->isAccrualEnabled(), 'la correction s\'ouvre en trésorerie');
		$this->assertFalse(in_array('dueDate', ProofLib::getPropertiesEditable($eProof, $eFinancialYear->isAccrualEnabled()), TRUE), 'sans échéance');

	}

	/**
	 * La liste se range par date de dépôt (recette du 16/10) : un justificatif complété garde sa ligne
	 * et son mois, quelle que soit la date qu'on lui donne. Décembre de dans deux ans, qu'aucun dépôt
	 * ne porte.
	 */
	public function testCompletedRowKeepsItsPlace(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProofFirst = $this->depositOk();
		$this->depositOk(self::getImage('png'), 'ticket.png');

		$ids = ProofLib::getByTab('todo', 0, ProofLib::getSearch(''))->getIds();
		$month = $this->reload($eProofFirst)->getDepositMonth();

		$this->assertTrue($this->complete($eProofFirst, ['date' => (\Clock::year() + 2).'-12-05'])->ok(), 'le premier justificatif prend une date de dans deux ans');

		$this->assertEquals($ids, ProofLib::getByTab('todo', 0, ProofLib::getSearch(''))->getIds(), 'aucune ligne ne change de place');
		$this->assertEquals($month, $this->reload($eProofFirst)->getDepositMonth(), 'il reste sous le mois de son dépôt');

	}

	/**
	 * Le SIREN se corrige depuis le panneau, comme la lecture le vérifie : un numéro à clé fausse ne
	 * s'enregistre pas, et celui dont la lecture doute ne se préremplit pas.
	 */
	public function testSiren(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->reload($this->depositOk());

		$this->assertTrue(in_array('siren', ProofLib::getPropertiesEditable($eProof, FALSE), TRUE), 'libre, le SIREN se corrige');
		$this->assertFalse(in_array('siren', ProofLib::getPropertiesFilled($eProof, ProofLib::getPropertiesEditable($eProof, FALSE)), TRUE), 'sans SIREN, il n\'est pas prérempli');

		$fw = $this->complete($eProof, ['siren' => '000000050']);
		$this->assertTrue($fw->has('Proof::siren.key'), 'un numéro qui ne passe pas sa clé est refusé');
		$this->assertEquals(NULL, $this->reload($eProof)['siren'], 'et ne s\'écrit pas');

		$fw = $this->complete($eProof, ['siren' => '00000005']);
		$this->assertTrue($fw->has('Proof::siren.check'), 'un numéro de 8 chiffres est refusé');

		$this->assertTrue($this->complete($eProof, ['siren' => '000 000 059'])->ok(), 'un SIREN imprimé avec ses espaces s\'enregistre');

		$eProof = $this->reload($eProof);

		$this->assertEquals('000000059', $eProof['siren'], 'sans ses espaces');
		$this->assertTrue($eProof['edited']->value(Proof::THIRD_PARTY), 'comme une correction du tiers, que la relecture ne réécrit pas (`ReadLib::EDITED`)');
		$this->assertTrue(in_array('siren', ProofLib::getPropertiesFilled($eProof, ProofLib::getPropertiesEditable($eProof, FALSE)), TRUE), 'il est désormais prérempli');

		// Le doute que la lecture pose sur le SIREN qu'elle n'écrit pas (`ReaderLib::secure()`) : aucun formulaire ne le pose
		Proof::model()->update($eProof, ['siren' => NULL, 'vatNumber' => NULL, 'edited' => new \Set(), 'doubted' => new \Set([Proof::SIREN])]);

		$eProof = $this->reload($eProof);

		$this->assertTrue($eProof->isSirenDoubted(), 'un SIREN lu sans être écrit est douteux');
		$this->assertFalse(in_array('siren', ProofLib::getPropertiesFilled($eProof, ProofLib::getPropertiesEditable($eProof, FALSE)), TRUE), 'douteux, il arrive vide');

		// Une colonne écrite à clé fausse par une lecture ancienne : la validation du formulaire l'aurait refusée
		Proof::model()->update($eProof, ['siren' => '000000050', 'doubted' => new \Set()]);

		$eProof = $this->reload($eProof);

		$this->assertEquals([NULL, TRUE], [$eProof->getSiren(), $eProof->isSirenDoubted()], 'à clé fausse, il vaut non lu et se montre douteux');
		$this->assertFalse(in_array('siren', ProofLib::getPropertiesFilled($eProof, ProofLib::getPropertiesEditable($eProof, FALSE)), TRUE), 'et arrive vide');

	}

	/**
	 * Un ticket lu avec sa TVA, son mode de règlement et son échéance se corrige en retrait ou en remise
	 * d'espèces par « Corriger », le formulaire renvoyant tous ses champs préremplis : ce qu'un mouvement
	 * d'espèces n'a pas reste en base sans se construire, et revient quand la nature est rendue.
	 */
	public function testATicketBecomesACashMovement(): void {

		$this->connectAs(\structure\Role::FULL);

		$date = $this->getFinancialYear()['startDate'];

		foreach([FALSE, TRUE] as $isAccrual) {

			foreach([Proof::CASH_WITHDRAWAL, Proof::CASH_DEPOSIT] as $nature) {

				$eProof = $this->depositOk();

				$values = [
					'direction' => Proof::IN,
					'nature' => Proof::RECEIPT,
					'date' => $date,
					'amount' => '24.00',
					'currency' => 'EUR',
					'vatByRate' => [['rate' => '20', 'amount' => '4.00']],
					'paymentMethod' => Proof::CARD,
					'dueDate' => $date,
				];

				$this->assertTrue($this->complete($eProof, $values, TRUE)->ok(), 'le ticket a ses valeurs');

				$eProof = $this->reload($eProof);

				// Le formulaire renvoie tous ses champs, préremplis, et ne change que le type
				$input = array_merge($values, ['nature' => $nature]);
				$input['filled'] = ProofLib::getPropertiesFilled($eProof, ProofLib::getPropertiesEditable($eProof, $isAccrual));

				$fw = $this->complete($eProof, $input, $isAccrual);

				$label = $nature.($isAccrual ? ', engagement' : ', trésorerie');

				$this->assertTrue($fw->ok(), $label.' : la correction passe ('.json_encode($fw->get()).')');

				$eProof = $this->reload($eProof);

				$this->assertEquals($nature, $eProof['nature'], $label.' : la nature change');
				$this->assertEquals([Proof::CARD, $date, 4.0], [$eProof['paymentMethod'], $eProof['dueDate'], (float)$eProof['vatByRate'][0]['amount']], $label.' : le mode, l\'échéance et la TVA restent en base');

				$this->assertTrue($this->complete($eProof, ['nature' => Proof::RECEIPT, 'filled' => ['nature']], $isAccrual)->ok(), $label.' : la nature se rend');
				$this->assertTrue($this->reload($eProof)->acceptCorrectProperty('vatByRate'), $label.' : la TVA redevient modifiable');

			}

		}

	}

	/**
	 * Un ticket d'achat lu avec sa TVA, son mode de règlement et son échéance se corrige en avis de versement
	 * par « Corriger », le formulaire renvoyant tous ses champs préremplis, sens d'achat compris : l'avis
	 * devient une recette, garde son tiers, et ce qu'il n'a pas reste en base sans se construire. Il n'a pas de
	 * TVA à compléter.
	 */
	public function testATicketBecomesAPaymentNotice(): void {

		$this->connectAs(\structure\Role::FULL);

		$date = $this->getFinancialYear()['startDate'];

		foreach([FALSE, TRUE] as $isAccrual) {

			$label = $isAccrual ? 'engagement' : 'trésorerie';

			$eProof = $this->depositOk();

			$values = [
				'direction' => Proof::IN,
				'nature' => Proof::RECEIPT,
				'date' => $date,
				'amount' => '24.00',
				'currency' => 'EUR',
				'vatByRate' => [['rate' => '20', 'amount' => '4.00']],
				'paymentMethod' => Proof::CARD,
				'dueDate' => $date,
			];

			$this->assertTrue($this->complete($eProof, $values, TRUE)->ok(), $label.' : le ticket a ses valeurs');

			$eProof = $this->reload($eProof);

			$input = array_merge($values, ['nature' => Proof::PAYMENT_NOTICE]);
			$input['filled'] = ProofLib::getPropertiesFilled($eProof, ProofLib::getPropertiesEditable($eProof, $isAccrual));

			$fw = $this->complete($eProof, $input, $isAccrual);

			$this->assertTrue($fw->ok(), $label.' : la correction passe ('.json_encode($fw->get()).')');

			$eProof = $this->reload($eProof);

			$this->assertEquals([Proof::PAYMENT_NOTICE, Proof::OUT], [$eProof['nature'], $eProof['direction']], $label.' : un avis de versement, en recette');
			$this->assertEquals([Proof::CARD, $date, 4.0], [$eProof['paymentMethod'], $eProof['dueDate'], (float)$eProof['vatByRate'][0]['amount']], $label.' : le mode, l\'échéance et la TVA restent en base');
			$this->assertFalse($eProof->acceptCorrectProperty('vatByRate'), $label.' : la TVA ne se corrige plus');
			$this->assertTrue($eProof->acceptCorrectProperty('thirdParty'), $label.' : le tiers, si');

			$eProof['isVatRequired'] = TRUE;
			$eProof['thirdPartyName'] = 'Agence des aides du décor';
			$eProof['vatByRate'] = NULL;
			$this->assertFalse($eProof->acceptComplete(), $label.' : aucune TVA à compléter, même pour une structure qui la doit');

		}

	}

	/** Le formulaire comme `doComplete` le mène : les champs remplis, `build()` puis `update()`. */
	private function complete(Proof $eProof, array $input, bool $isAccrual = FALSE): \FailWatch {

		$fw = new \FailWatch();

		$eProof = $this->reload($eProof);

		$l = new \PropertyList('update');
		$eProof->build(ProofLib::getPropertiesComplete($eProof, $input, $isAccrual), $input, $l);

		if($fw->ok()) {
			ProofLib::update($eProof, $l->getBuilt());
		}

		return $fw;

	}

}
?>
