<?php
namespace bank;

/**
 * Cascade de déduction du moyen de paiement d'un mouvement bancaire
 * (`bank\MethodLib::suggestMethodCollection()`) : code opération de la banque, puis empreinte du
 * libellé déjà comptabilisée ou rapprochée par la structure, puis motifs de libellé.
 *
 * La cascade se prouve sur un mouvement comptabilisé dont l'écriture porte un moyen validé : c'est
 * justement ce qu'elle est censée retrouver. Le décor bancaire le pose (`createAllocatedCashflow()`),
 * dans la transaction annulée en fin de test ; les mouvements soumis à la cascade, eux, ne sont jamais
 * insérés.
 *
 * Le moyen du décor est ici le chèque et non le virement : les motifs de libellé classent « VIR SEPA
 * RECU » en virement, et `testFingerprintBeatsPatterns` ne départagerait rien si l'apprentissage
 * rendait le même moyen que le motif.
 *
 * Lancement : dev/test package=bank file=MethodSuggestion
 */
class MethodSuggestionTest extends BankFixtureTest {

	/** Libellé qu'aucun motif ne reconnaît, pour qu'un résultat ne puisse venir que de l'apprentissage. */
	private const SILENT_LABEL = 'Zorglub 4412 quotient';

	/** Libellé que les motifs classent en virement, pour vérifier qui l'emporte. */
	private const TRANSFER_LABEL = 'VIR SEPA RECU';

	/** Le chèque, qu'aucun des libellés de ce fichier ne désigne : ce qui est rendu vient de l'apprentissage. */
	protected function getMethod(): \payment\Method {

		return $this->once('method', function() {

			$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CHECK);

			if($eMethod->empty()) {

				$eMethod = new \payment\Method([
					'structure' => $this->eStructure,
					'fqn' => \payment\MethodLib::CHECK,
					'name' => 'Chèque',
					'online' => FALSE,
					'status' => \payment\Method::ACTIVE,
				]);

				\payment\MethodLib::create($eMethod);

			}

			return $eMethod;

		});

	}

	/**
	 * Les moyens de la structure, lus après la pose de celui du décor : la cascade ne rend qu'un moyen
	 * présent dans la collection qu'on lui passe.
	 */
	private function getMethodCollection(): \Collection {

		return $this->once('methodCollection', function() {

			$this->getMethod();

			return \payment\MethodLib::deferred($this->eStructure);

		});

	}

	/** Un mouvement comptabilisé du décor, avec le moyen que porte son écriture. */
	private function getReferenceCashflow(): array {

		return $this->once('referenceCashflow', fn() => [
			$this->createAllocatedCashflow(-42.00),
			$this->getMethod(),
		]);

	}

	private function suggest(Cashflow $eCashflow): \payment\Method {

		$cCashflow = new \Collection([$eCashflow]);

		MethodLib::suggestMethodCollection($cCashflow, $this->getMethodCollection());

		return $cCashflow[0]['suggestedMethod'];

	}

	public function testLearnsFromTransactionCode(): void {

		[$eCashflowReference, $eMethodExpected] = $this->getReferenceCashflow();

		$eCashflowReference['transactionCode'] = 'ZZ99';
		Cashflow::model()->update($eCashflowReference, $eCashflowReference->extracts(['transactionCode']));

		$eMethod = $this->suggest(new Cashflow([
			'account' => $eCashflowReference['account'],
			'transactionCode' => 'ZZ99',
			'fingerprint' => NULL,
			'memo' => self::SILENT_LABEL,
			'name' => '',
		]));

		$this->assertEquals($eMethodExpected['id'], $eMethod['id'], 'le code opération rend le moyen déjà comptabilisé');

	}

	/** Un code n'a de sens que dans sa banque : le même code sur un autre compte n'apprend rien. */
	public function testTransactionCodeIsScopedToAccount(): void {

		[$eCashflowReference] = $this->getReferenceCashflow();

		$eCashflowReference['transactionCode'] = 'ZZ98';
		Cashflow::model()->update($eCashflowReference, $eCashflowReference->extracts(['transactionCode']));

		$eMethod = $this->suggest(new Cashflow([
			'account' => new BankAccount(['id' => $eCashflowReference['account']['id'] + 10000]),
			'transactionCode' => 'ZZ98',
			'fingerprint' => NULL,
			'memo' => self::SILENT_LABEL,
			'name' => '',
		]));

		$this->assertTrue($eMethod->empty(), 'aucun moyen : ni ce compte, ni les motifs ne disent quoi que ce soit');

	}

	public function testLearnsFromFingerprint(): void {

		[$eCashflowReference, $eMethodExpected] = $this->getReferenceCashflow();

		$fingerprint = \thirdParty\ThirdPartyLib::fingerprint(self::SILENT_LABEL);

		$eCashflowReference['fingerprint'] = $fingerprint;
		Cashflow::model()->update($eCashflowReference, $eCashflowReference->extracts(['fingerprint']));

		$eMethod = $this->suggest(new Cashflow([
			'account' => $eCashflowReference['account'],
			'transactionCode' => NULL,
			'fingerprint' => $fingerprint,
			'memo' => self::SILENT_LABEL,
			'name' => '',
		]));

		$this->assertEquals($eMethodExpected['id'], $eMethod['id'], 'l\'empreinte rend le moyen déjà comptabilisé sur ce libellé');

	}

	/**
	 * L'empreinte passe avant les motifs : c'est ce qui permet à chaque structure de garder sa
	 * convention sur un libellé que les motifs classeraient autrement.
	 */
	public function testFingerprintBeatsPatterns(): void {

		[$eCashflowReference, $eMethodExpected] = $this->getReferenceCashflow();

		if($eMethodExpected['fqn'] === \payment\MethodLib::TRANSFER) {
			$this->assertTrue(TRUE, 'moyen de référence déjà « virement » : rien à départager');
			return;
		}

		$fingerprint = \thirdParty\ThirdPartyLib::fingerprint(self::TRANSFER_LABEL);

		$eCashflowReference['fingerprint'] = $fingerprint;
		Cashflow::model()->update($eCashflowReference, $eCashflowReference->extracts(['fingerprint']));

		$eMethod = $this->suggest(new Cashflow([
			'account' => $eCashflowReference['account'],
			'transactionCode' => NULL,
			'fingerprint' => $fingerprint,
			'memo' => self::TRANSFER_LABEL,
			'name' => '',
		]));

		$this->assertEquals($eMethodExpected['id'], $eMethod['id'], 'l\'apprentissage l\'emporte sur le motif « vir »');

	}

	/** Sans rien d'appris, les motifs restent le filet. */
	public function testFallsBackToPatterns(): void {

		$eMethod = $this->suggest(new Cashflow([
			'account' => new BankAccount(),
			'transactionCode' => NULL,
			'fingerprint' => \thirdParty\ThirdPartyLib::fingerprint('Prelevement Zorglub jamais vu 8841'),
			'memo' => 'Prelevement Zorglub jamais vu 8841',
			'name' => '',
		]));

		$this->assertEquals(\payment\MethodLib::DIRECT_DEBIT, $eMethod['fqn'], 'le motif « prélèvement » répond');

	}

	/**
	 * Le branchement lui-même : `CashflowLib::insertMultiple()` est le point de passage des deux
	 * parseurs, c'est donc là que l'empreinte et la suggestion doivent être posées — les parseurs
	 * ne les calculent plus.
	 */
	public function testInsertMultipleFillsFingerprintAndSuggestion(): void {

		[$eCashflowReference] = $this->getReferenceCashflow();

		$eImport = $this->getImport();

		$label = 'Prelevement Zorglub jamais vu 8841';

		$eCashflow = new Cashflow([
			'date' => date('Y-m-d'),
			'bookingDate' => date('Y-m-d'),
			'type' => Cashflow::DEBIT,
			'amount' => -12.34,
			'fitid' => 'TEST-'.uniqid(),
			'name' => '',
			'memo' => $label,
			'account' => $eCashflowReference['account'],
			'import' => $eImport,
			'apiOrder' => 0,
		]);

		CashflowLib::insertMultiple(new \Collection([$eCashflow]));

		$eCashflowInserted = Cashflow::model()
			->select(['id', 'fingerprint', 'suggestedMethod' => ['id', 'fqn']])
			->whereFitid($eCashflow['fitid'])
			->get();

		$this->assertTrue($eCashflowInserted->notEmpty(), 'le mouvement est inséré');
		$this->assertEquals(\thirdParty\ThirdPartyLib::fingerprint($label), $eCashflowInserted['fingerprint'], 'l\'empreinte est posée à l\'insertion');
		$this->assertEquals(\payment\MethodLib::DIRECT_DEBIT, $eCashflowInserted['suggestedMethod']['fqn'], 'la suggestion est posée à l\'insertion');

	}

	/**
	 * Le rappel après comptabilisation : un mouvement encore à rapprocher, de même empreinte,
	 * récupère le moyen que l'utilisateur vient de valider sur un autre.
	 */
	public function testRefreshPropagatesToWaitingCashflows(): void {

		[$eCashflowReference, $eMethodExpected] = $this->getReferenceCashflow();

		$fingerprint = \thirdParty\ThirdPartyLib::fingerprint(self::SILENT_LABEL);

		$eCashflowReference['fingerprint'] = $fingerprint;
		Cashflow::model()->update($eCashflowReference, $eCashflowReference->extracts(['fingerprint']));

		$eCashflowWaiting = $this->createWaitingCashflow($eCashflowReference['account'], $fingerprint);

		CashflowLib::refreshSuggestedMethod($eCashflowReference);

		$this->assertEquals(
			$eMethodExpected['id'],
			$this->reloadSuggestedMethod($eCashflowWaiting)['id'],
			'le mouvement en attente hérite du moyen validé sur le même libellé'
		);

	}

	/**
	 * Le marqueur repose sur ce que `doQuick()` du framework transmet à `CashflowLib::update()` :
	 * les propriétés que `build()` a effectivement construites. Si `suggestedMethod` n'en faisait
	 * pas partie, le marqueur ne serait jamais posé et un choix manuel se ferait écraser au premier
	 * rappel.
	 *
	 * Le champ n'est aujourd'hui rendu par aucun écran — seule la route existe — mais l'endpoint,
	 * lui, est atteignable.
	 */
	public function testQuickUpdateCarriesSuggestedMethod(): void {

		[$eCashflowReference, $eMethodExpected] = $this->getReferenceCashflow();

		$eCashflow = CashflowLib::getById($eCashflowReference['id']);

		$properties = new \PropertyList('update');
		$eCashflow->build(['suggestedMethod'], ['suggestedMethod' => $eMethodExpected['id']], $properties);

		$this->assertEquals(['suggestedMethod'], $properties->getBuilt(), 'build() construit bien la propriété que doQuick transmettra');

		CashflowLib::update($eCashflow, $properties->getBuilt());

		$eCashflowReloaded = Cashflow::model()
			->select(['id', 'isSuggestedMethodEdited'])
			->whereId($eCashflow['id'])
			->get();

		$this->assertTrue($eCashflowReloaded['isSuggestedMethodEdited'], 'le marqueur est posé, et il est bien enregistré');

	}

	/** Un moyen choisi à la main n'est jamais remplacé par le rappel. */
	public function testRefreshLeavesEditedSuggestionAlone(): void {

		[$eCashflowReference, $eMethodExpected] = $this->getReferenceCashflow();

		$fingerprint = \thirdParty\ThirdPartyLib::fingerprint(self::SILENT_LABEL);

		$eCashflowReference['fingerprint'] = $fingerprint;
		Cashflow::model()->update($eCashflowReference, $eCashflowReference->extracts(['fingerprint']));

		$eCashflowWaiting = $this->createWaitingCashflow($eCashflowReference['account'], $fingerprint);

		// Un moyen différent de celui qui sera appris, posé comme le fait l'édition rapide
		$eMethodChosen = $this->getMethodCollection()->find(fn($eMethod) => $eMethod->is($eMethodExpected) === FALSE)->first();

		$eCashflowWaiting['suggestedMethod'] = $eMethodChosen;
		CashflowLib::update($eCashflowWaiting, ['suggestedMethod']);

		CashflowLib::refreshSuggestedMethod($eCashflowReference);

		$this->assertEquals(
			$eMethodChosen['id'],
			$this->reloadSuggestedMethod($eCashflowWaiting)['id'],
			'le choix de l\'utilisateur survit au rappel'
		);

	}

	/** Un mouvement déjà comptabilisé n'est pas touché : sa suggestion ne pilote plus rien. */
	public function testRefreshIgnoresAllocatedCashflows(): void {

		[$eCashflowReference, $eMethodExpected] = $this->getReferenceCashflow();

		$fingerprint = \thirdParty\ThirdPartyLib::fingerprint(self::SILENT_LABEL);

		$eCashflowReference['fingerprint'] = $fingerprint;
		Cashflow::model()->update($eCashflowReference, $eCashflowReference->extracts(['fingerprint']));

		$eCashflowAllocated = $this->createWaitingCashflow($eCashflowReference['account'], $fingerprint);

		Cashflow::model()
			->whereId($eCashflowAllocated['id'])
			->update(['status' => Cashflow::ALLOCATED]);

		CashflowLib::refreshSuggestedMethod($eCashflowReference);

		$this->assertTrue(
			$this->reloadSuggestedMethod($eCashflowAllocated)->empty(),
			'un mouvement alloué garde sa suggestion telle quelle'
		);

	}

	/**
	 * `attach()` passe à `refreshSuggestedMethod()` le mouvement tel que la page l'a chargé. Si la
	 * sélection cessait de porter l'empreinte ou le code, le rappel ne trouverait plus rien à
	 * propager — sans erreur, sans trace, et aucun autre test ne le verrait.
	 */
	public function testSelectionCarriesTheDeductionColumns(): void {

		[$eCashflowReference] = $this->getReferenceCashflow();

		$eCashflow = CashflowLib::getById($eCashflowReference['id']);

		$this->assertTrue($eCashflow->offsetExists('fingerprint'), 'la sélection porte fingerprint');
		$this->assertTrue($eCashflow->offsetExists('transactionCode'), 'la sélection porte transactionCode');
		$this->assertTrue($eCashflow->offsetExists('isSuggestedMethodEdited'), 'la sélection porte isSuggestedMethodEdited');
		$this->assertTrue($eCashflow['account']->notEmpty(), 'la sélection porte le compte bancaire');

	}

	private function createWaitingCashflow(BankAccount $eBankAccount, string $fingerprint): Cashflow {

		$eImport = $this->getImport();

		$eCashflow = new Cashflow([
			'date' => date('Y-m-d'),
			'bookingDate' => date('Y-m-d'),
			'type' => Cashflow::DEBIT,
			'amount' => -42.00,
			'fitid' => 'TEST-'.uniqid(),
			'name' => '',
			'memo' => self::SILENT_LABEL,
			'account' => $eBankAccount,
			'import' => $eImport,
			'fingerprint' => $fingerprint,
			'status' => Cashflow::WAITING,
			'apiOrder' => 0,
		]);

		Cashflow::model()->insert($eCashflow);

		return $eCashflow;

	}

	private function reloadSuggestedMethod(Cashflow $eCashflow): \payment\Method {

		return Cashflow::model()
			->select(['id', 'suggestedMethod' => ['id', 'fqn']])
			->whereId($eCashflow['id'])
			->get()['suggestedMethod'];

	}

	/**
	 * Un mouvement rapproché sans être comptabilisé apprend son moyen comme une écriture : c'est le
	 * seul endroit où une structure qui rapproche ses factures reçues le choisit.
	 */
	public function testLearnsFromReconciliation(): void {

		$eMethodExpected = $this->getMethod();
		$fingerprint = \thirdParty\ThirdPartyLib::fingerprint(self::SILENT_LABEL);

		$eCashflowReconciliated = $this->createWaitingCashflow($this->getBankAccount(), $fingerprint);
		$this->createReconciliation($eCashflowReconciliated, $eMethodExpected);

		$eMethod = $this->suggest(new Cashflow([
			'account' => $this->getBankAccount(),
			'transactionCode' => NULL,
			'fingerprint' => $fingerprint,
			'memo' => self::SILENT_LABEL,
			'name' => '',
		]));

		$this->assertEquals($eMethodExpected['id'], $eMethod['id'], 'l\'empreinte rend le moyen choisi au rapprochement');

	}

	/**
	 * Le rappel reporte le moyen appris sur les suggestions de rapprochement en attente, que l'écran
	 * des opérations à rapprocher affiche : sans lui, le mouvement saurait le moyen et l'écran
	 * proposerait encore « Choisir ». Une suggestion dont le moyen a été changé à l'écran le garde.
	 */
	public function testRefreshPropagatesToWaitingSuggestions(): void {

		$eMethodExpected = $this->getMethod();
		$eMethodChosen = $this->getMethodCollection()->find(fn($eMethod) => $eMethod->is($eMethodExpected) === FALSE)->first();
		$fingerprint = \thirdParty\ThirdPartyLib::fingerprint(self::SILENT_LABEL);

		$eCashflowReconciliated = $this->createWaitingCashflow($this->getBankAccount(), $fingerprint);
		$this->createReconciliation($eCashflowReconciliated, $eMethodExpected);

		$eCashflowWaiting = $this->createWaitingCashflow($this->getBankAccount(), $fingerprint);

		$eSuggestionSilent = $this->createSuggestion($eCashflowWaiting, new \payment\Method());
		$eSuggestionChosen = $this->createSuggestion($eCashflowWaiting, $eMethodChosen);

		CashflowLib::refreshSuggestedMethod(CashflowLib::getById($eCashflowReconciliated['id']));

		$this->assertEquals($eMethodExpected['id'], $this->reloadSuggestedMethod($eCashflowWaiting)['id'], 'le mouvement en attente reçoit le moyen rapproché');
		$this->assertEquals($eMethodExpected['id'], $this->reloadSuggestionMethod($eSuggestionSilent)['id'], 'la suggestion sans moyen le reçoit aussi');
		$this->assertEquals($eMethodChosen['id'], $this->reloadSuggestionMethod($eSuggestionChosen)['id'], 'la suggestion changée à l\'écran garde son choix');

	}

	/**
	 * Insertion directe : `ReconciliationLib::create()` vérifierait que le mouvement accepte le
	 * rapprochement et écrirait le règlement de son document, et ce test n'éprouve que la lecture de
	 * la ligne par l'apprentissage.
	 */
	private function createReconciliation(Cashflow $eCashflow, \payment\Method $eMethod): void {

		$eReconciliation = new Reconciliation([
			'cashflow' => $eCashflow,
			'source' => Reconciliation::INVOICING,
			'paymentMethod' => $eMethod,
			'amount' => $eCashflow['amount'],
			'paidAt' => $eCashflow['date'],
		]);

		Reconciliation::model()->insert($eReconciliation);

	}

	/**
	 * Insertion directe : `SuggestionLib::createSuggestion()` écarterait une suggestion sans montant,
	 * tiers ni référence concordants, et ce test ne rapproche aucun document.
	 */
	private function createSuggestion(Cashflow $eCashflow, \payment\Method $eMethod): \preaccounting\Suggestion {

		$eSuggestion = new \preaccounting\Suggestion([
			'cashflow' => $eCashflow,
			'paymentMethod' => $eMethod,
			'reason' => \preaccounting\Suggestion::AMOUNT,
			'weight' => 100,
			'confidence' => 3,
			'source' => \preaccounting\Suggestion::INVOICING,
		]);

		\preaccounting\Suggestion::model()->insert($eSuggestion);

		return $eSuggestion;

	}

	private function reloadSuggestionMethod(\preaccounting\Suggestion $eSuggestion): \payment\Method {

		return \preaccounting\Suggestion::model()
			->select(['id', 'paymentMethod'])
			->whereId($eSuggestion['id'])
			->get()['paymentMethod'];

	}

	/** Un libellé que rien ne reconnaît ne doit pas produire de suggestion arbitraire. */
	public function testStaysSilentWhenNothingMatches(): void {

		$eMethod = $this->suggest(new Cashflow([
			'account' => new BankAccount(),
			'transactionCode' => NULL,
			'fingerprint' => \thirdParty\ThirdPartyLib::fingerprint(self::SILENT_LABEL),
			'memo' => self::SILENT_LABEL,
			'name' => '',
		]));

		$this->assertTrue($eMethod->empty(), 'aucune suggestion sur un libellé muet');

	}

}
?>
