<?php
namespace financialYear;

/**
 * L'affectation du résultat : ce qu'elle écrit, et ce qu'elle refuse de toucher.
 *
 * Trois défauts sont surveillés ici, et ce sont ceux qui ne se verraient pas autrement.
 *
 * **Le sens de l'écriture.** Un bénéfice est arrivé au crédit du 120 : il faut débiter le 120 pour
 * l'en sortir et créditer les destinations. Inverser laisse la balance parfaitement équilibrée tout
 * en doublant le résultat au lieu de le solder — aucun contrôle d'équilibre ne le signalerait, et
 * le bilan afficherait le double.
 *
 * **La date.** L'écriture se date du procès-verbal d'assemblée, pas du premier jour de l'exercice.
 * C'est toute la raison d'être de cet écran : la doctrine est unanime, l'affectation se comptabilise
 * à la date de la décision, et l'assemblée se tient dans les six mois de la clôture.
 *
 * **Le garde de la suppression.** Le groupe d'écritures se termine par la lettre des à-nouveaux,
 * donc deleteByHash() refuse de le supprimer — acceptWrite() protège les bilans d'ouverture. Le
 * chemin dédié saute cette validation, et la seule chose qui l'empêche de détruire un vrai
 * à-nouveau est la vérification du marqueur. Si elle saute, plus rien ne protège l'ouverture.
 *
 * Lancement : dev/test package=financialYear file=ResultAllocation
 */
class ResultAllocationTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	private function eFinancialYear(): FinancialYear {

		$eFinancialYear = FinancialYearLib::getCurrentOpenFinancialYear();

		if($eFinancialYear->empty()) {
			throw new \Exception('Aucun exercice ouvert courant sur la structure du décor #'.static::STRUCTURE);
		}

		return $eFinancialYear;

	}

	private function allocation(string $accountLabel, float $amount): ResultAllocation {

		return new ResultAllocation([
			'accountLabel' => \account\AccountLabelLib::pad($accountLabel),
			'amount' => $amount,
		]);

	}

	/**
	 * Porte le résultat de l'exercice précédent au compte 12, comme le ferait un bilan d'ouverture.
	 *
	 * Sur un compte de résultat vide, les deux mesures qui séparent « rien à affecter » de « déjà
	 * affecté » répondraient toutes deux « rien », sans qu'on puisse dire laquelle a raison. Deux
	 * écritures suffisent, le groupe s'équilibre, et le test part de l'état qu'il prétend éprouver.
	 *
	 * Rien n'est posé si le compte porte déjà un solde : le décor ouvre l'exercice sur le résultat
	 * du précédent, qu'il n'affecte pas, et une seconde ouverture doublerait le résultat à affecter,
	 * que l'affectation ne solderait plus qu'à moitié.
	 */
	private function openingResult(FinancialYear $eFinancialYear, float $result): void {

		if(\journal\OperationLib::getUnallocatedResultValues($eFinancialYear) !== []) {
			return;
		}

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED);
		$total = round(abs($result), 2);

		$resultClass = ($result >= 0)
			? \account\AccountSetting::PROFIT_RESULT_CLASS
			: \account\AccountSetting::LOSS_RESULT_CLASS;

		// Le compte de résultat reçoit le résultat, le compte de l'exploitant fait la contrepartie :
		// le sens est celui d'une ouverture, l'inverse de celui d'une affectation. C'est très
		// exactement ce que la mesure doit savoir distinguer.
		$this->write($eFinancialYear, $hash, \journal\JournalSetting::JOURNAL_CODE_OD_BILAN, $resultClass, $total, ($result >= 0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT);
		$this->write($eFinancialYear, $hash, \journal\JournalSetting::JOURNAL_CODE_OD_BILAN, \account\AccountSetting::OWNER_S_ACCOUNT_CLASS, $total, ($result >= 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT);

	}

	/** Une écriture brute au premier jour de l'exercice, telle qu'un import la poserait. */
	private function write(FinancialYear $eFinancialYear, string $hash, string $journalCode, string|int $class, float $amount, string $type): void {

		$cAccount = \account\AccountLib::deferred(\structure\Structure::getConnected(), $eFinancialYear);

		$accountLabel = \account\AccountLabelLib::pad((string)$class);
		$eAccount = \account\AccountLib::findByAccountNumber($cAccount, $accountLabel);

		\journal\OperationLib::create(new \journal\Operation([
			'accountNumber' => $eAccount['class'],
			'accountLabel' => $accountLabel,
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'Bilan d\'ouverture',
			'document' => 'BO',
			'documentDate' => $eFinancialYear['startDate'],
			'amount' => $amount,
			'type' => $type,
			'financialYear' => $eFinancialYear,
			'hash' => $hash,
			'journalCode' => \journal\JournalCodeLib::askByCode($journalCode),
		]));

	}

	/** Le solde d'une collection d'écritures, en crédit moins débit. */
	private function balance(\Collection $cOperation): float {

		$balance = 0.0;

		foreach($cOperation as $eOperation) {

			$balance += ($eOperation['type'] === \journal\Operation::CREDIT)
				? $eOperation['amount']
				: -$eOperation['amount'];

		}

		return round($balance, 2);

	}

	private function operations(float $result, \Collection $cResultAllocation, ?string $allocationDate = NULL): \Collection {

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYear['allocationDate'] = $allocationDate;

		return ResultAllocationLib::getOperations(
			$eFinancialYear,
			FinancialYearLib::getPreviousFinancialYear($eFinancialYear),
			$result,
			$cResultAllocation,
			'111111111111111111rn'
		);

	}

	/**
	 * Chaque écriture porte la classe du compte, pas seulement son numéro à huit chiffres.
	 *
	 * Le défaut qui a motivé ce test : askByClass() indexe le plan par classe, et un « 11900000 »
	 * n'y est pas une clé — il rendait un compte vide, dont la lecture de ['class'] produisait un
	 * warning et un accountNumber nul. Rien ne s'en apercevait, les autres assertions ne portant que
	 * sur le libellé et le sens. C'est findByAccountNumber() qui remonte du compte vers sa classe.
	 */
	public function testEveryOperationCarriesItsAccountClass(): void {

		$cOperation = $this->operations(9000.0, new \Collection([
			$this->allocation(\account\AccountSetting::PROFIT_RETAINED_CLASS, 6000.0),
			$this->allocation(\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS, 3000.0),
		]));

		foreach($cOperation as $eOperation) {

			$this->assertTrue(
				($eOperation['accountNumber'] ?? NULL) !== NULL and (string)$eOperation['accountNumber'] !== '',
				'le compte '.$eOperation['accountLabel'].' a bien résolu sa classe'
			);

			$this->assertTrue(
				str_starts_with(trim($eOperation['accountLabel'], '0'), trim((string)$eOperation['accountNumber'], '0')),
				'et la classe est bien celle de ce compte'
			);

		}

	}

	/**
	 * Un bénéfice sort du 120 par le débit, et les destinations sont créditées.
	 */
	public function testProfitLeavesTheResultAccountByDebit(): void {

		$cOperation = $this->operations(4000.0, new \Collection([
			$this->allocation(\account\AccountSetting::PROFIT_RETAINED_CLASS, 4000.0),
		]));

		$this->assertEquals(2, $cOperation->count(), 'une jambe de résultat, une destination');

		$eResult = $cOperation->first();
		$eDestination = $cOperation->last();

		$this->assertEquals(\account\AccountLabelLib::pad(\account\AccountSetting::PROFIT_RESULT_CLASS), $eResult['accountLabel'], 'le bénéfice sort du 120');
		$this->assertEquals(\journal\Operation::DEBIT, $eResult['type'], 'au débit');

		$this->assertEquals(\account\AccountLabelLib::pad(\account\AccountSetting::PROFIT_RETAINED_CLASS), $eDestination['accountLabel'], 'et va au report à nouveau créditeur');
		$this->assertEquals(\journal\Operation::CREDIT, $eDestination['type'], 'au crédit');

		$this->assertEquals(0.0, $this->balance($cOperation), 'le groupe est équilibré');

	}

	/**
	 * Une perte fait l'inverse, sur le 129. C'est la moitié du test qui attrape une inversion de
	 * sens : appliquer la règle du bénéfice à une perte donne un groupe tout aussi équilibré.
	 */
	public function testLossLeavesTheResultAccountByCredit(): void {

		$cOperation = $this->operations(-18113.11, new \Collection([
			$this->allocation(\account\AccountSetting::LOSS_RETAINED_CLASS, 18113.11),
		]));

		$eResult = $cOperation->first();
		$eDestination = $cOperation->last();

		$this->assertEquals(\account\AccountLabelLib::pad(\account\AccountSetting::LOSS_RESULT_CLASS), $eResult['accountLabel'], 'la perte sort du 129');
		$this->assertEquals(\journal\Operation::CREDIT, $eResult['type'], 'au crédit');

		$this->assertEquals(\journal\Operation::DEBIT, $eDestination['type'], 'et la destination est débitée');

		$this->assertEquals(0.0, $this->balance($cOperation), 'le groupe est équilibré');

	}

	/**
	 * Plusieurs destinations : une jambe chacune, et une seule jambe de résultat qui porte leur
	 * somme. C'est le cas d'un GAEC qui répartit sur les comptes courants de ses associés.
	 */
	public function testSeveralDestinationsShareOneResultLeg(): void {

		$cOperation = $this->operations(9000.0, new \Collection([
			$this->allocation(\account\AccountSetting::PROFIT_RETAINED_CLASS, 5000.0),
			$this->allocation(\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS, 3000.0),
			$this->allocation(\account\AccountSetting::CAPITAL_AND_RESERVES_CLASS.'6', 1000.0),
		]));

		$this->assertEquals(4, $cOperation->count(), 'trois destinations plus la jambe de résultat');
		$this->assertEquals(9000.0, $cOperation->first()['amount'], 'la jambe de résultat porte la somme des parts');
		$this->assertEquals(0.0, $this->balance($cOperation), 'le groupe est équilibré');

	}

	/**
	 * La date du procès-verbal l'emporte sur celle de l'ouverture. Sans allocationDate on retombe
	 * sur le premier jour, ce qui garde un comportement défini avant que l'assemblée se tienne.
	 */
	public function testAllocationDateWins(): void {

		$cAllocation = new \Collection([$this->allocation(\account\AccountSetting::PROFIT_RETAINED_CLASS, 4000.0)]);

		$eFinancialYear = $this->eFinancialYear();

		foreach($this->operations(4000.0, $cAllocation) as $eOperation) {
			$this->assertEquals($eFinancialYear['startDate'], $eOperation['date'], 'sans PV, la date de l\'ouverture');
		}

		foreach($this->operations(4000.0, $cAllocation, '2026-06-12') as $eOperation) {
			$this->assertEquals('2026-06-12', $eOperation['date'], 'avec un PV, sa date');
			$this->assertEquals('2026-06-12', $eOperation['documentDate'], 'la pièce est datée de même');
		}

	}

	/**
	 * Un exercice dont le précédent n'est pas tenu ici a quand même un résultat à affecter : celui
	 * que son ouverture a porté au compte 12. Le rappel de la synthèse et le contrôle de clôture
	 * lisent ce compte ; l'écran d'affectation doit lire le même chiffre, sinon il répond « rien à
	 * affecter » à qui vient d'être invité à le faire.
	 *
	 * Le précédent est une coquille sans écriture, ou il n'existe pas du tout : c'est le premier
	 * exercice d'une structure qui arrive d'un cabinet (six structures en dev le 13/10/2026).
	 * Les deux cas lisent le même 12.
	 */
	public function testResultFallsBackOnTheOpeningWhenThePreviousYearIsEmpty(): void {

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if($eFinancialYearPrevious->empty()) {
			throw new \Exception('La structure du décor n\'a pas d\'exercice précédent');
		}

		$this->assertEquals(
			round(\overview\IncomeStatementLib::computeResult($eFinancialYearPrevious), 2),
			round(ResultAllocationLib::getResult($eFinancialYear, $eFinancialYearPrevious), 2),
			'exercice précédent tenu : le résultat vient de ses charges et produits'
		);

		// Un exercice précédent vide, et une ouverture qui porte un bénéfice puis une perte.
		$eFinancialYearEmpty = new FinancialYear(['id' => $eFinancialYearPrevious['id'], 'startDate' => $eFinancialYearPrevious['startDate'], 'endDate' => $eFinancialYearPrevious['endDate']]);
		\journal\Operation::model()->whereFinancialYear($eFinancialYearEmpty)->delete();
		\journal\Operation::model()->whereFinancialYear($eFinancialYear)->where(new \Sql('SUBSTRING(accountLabel, 1, 2) = "'.\account\AccountSetting::RESULT_CLASS.'"'))->delete();

		$this->assertEquals(0.0, ResultAllocationLib::getResult($eFinancialYear, $eFinancialYearEmpty), 'rien au compte 12 : rien à affecter');
		$this->assertEquals(0.0, ResultAllocationLib::getResult($eFinancialYear, new FinancialYear()), 'sans exercice précédent non plus');

		$write = function(string $class, string $type, float $amount, string $hash) use ($eFinancialYear) {

			$eAccount = \account\AccountLib::askByClass($class);

			$eOperation = new \journal\Operation([
				'accountNumber' => $eAccount['class'],
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => $eFinancialYear['startDate'],
				'description' => 'test',
				'document' => 'test',
				'documentDate' => $eFinancialYear['startDate'],
				'amount' => $amount,
				'type' => $type,
				'financialYear' => $eFinancialYear,
				'hash' => $hash,
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		};

		$write(\account\AccountSetting::PROFIT_RESULT_CLASS, \journal\Operation::CREDIT, 4000.0, '1111111111111111111n');
		$this->assertEquals(4000.0, ResultAllocationLib::getResult($eFinancialYear, $eFinancialYearEmpty), 'un bénéfice porté à l\'ouverture');
		$this->assertEquals(4000.0, ResultAllocationLib::getResult($eFinancialYear, new FinancialYear()), 'le même bénéfice sans exercice précédent');

		// L'affectation elle-même ne change pas le résultat à affecter : c'est elle qui solde le compte.
		$write(\account\AccountSetting::PROFIT_RESULT_CLASS, \journal\Operation::DEBIT, 4000.0, '111111111111111111rn');
		$this->assertEquals(4000.0, ResultAllocationLib::getResult($eFinancialYear, $eFinancialYearEmpty), 'inchangé une fois affecté');

		\journal\Operation::model()->whereFinancialYear($eFinancialYear)->where(new \Sql('SUBSTRING(accountLabel, 1, 2) = "'.\account\AccountSetting::RESULT_CLASS.'"'))->delete();
		$write(\account\AccountSetting::LOSS_RESULT_CLASS, \journal\Operation::DEBIT, 1500.0, '1111111111111111111n');
		$this->assertEquals(-1500.0, ResultAllocationLib::getResult($eFinancialYear, $eFinancialYearEmpty), 'une perte portée à l\'ouverture');
		$this->assertEquals(-1500.0, ResultAllocationLib::getResult($eFinancialYear, new FinancialYear()), 'la même perte sans exercice précédent');

	}

	/**
	 * Sans exercice précédent dans le logiciel, l'affectation s'écrit quand même, dans le sens du
	 * résultat et sous un libellé qui ne nomme pas d'année : de l'exercice tenu ailleurs, on ne
	 * connaît que la fin, la veille de l'exercice courant. Sans repli, le libellé finissait sur
	 * « exercice » suivi de rien.
	 */
	public function testFirstFinancialYearWritesItsAllocation(): void {

		$eFinancialYear = $this->eFinancialYear();

		foreach([[4000.0, \account\AccountSetting::PROFIT_RESULT_CLASS, \journal\Operation::DEBIT, \journal\Operation::CREDIT], [-1500.0, \account\AccountSetting::LOSS_RESULT_CLASS, \journal\Operation::CREDIT, \journal\Operation::DEBIT]] as [$result, $resultClass, $resultType, $destinationType]) {

			$cOperation = ResultAllocationLib::getOperations($eFinancialYear, new FinancialYear(), $result, new \Collection([$this->allocation(\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS, abs($result))]), '111111111111111111rn');

			$this->assertEquals(
				[
					[\account\AccountLabelLib::pad($resultClass), $resultType, abs($result)],
					[\account\AccountLabelLib::pad(\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS), $destinationType, abs($result)],
				],
				$cOperation->makeArray(fn($eOperation) => [$eOperation['accountLabel'], $eOperation['type'], $eOperation['amount']]),
				$result.' : le compte de résultat soldé, l\'associé dans l\'autre sens'
			);

			foreach($cOperation as $eOperation) {
				$this->assertEquals(
					[s("Affectation résultat exercice précédent"), s("À nouveau exercice précédent")],
					[$eOperation['description'], $eOperation['document']],
					$result.' : libellé et pièce sans année, sur '.$eOperation['accountLabel']
				);
			}

		}

	}

	/**
	 * L'assemblée a six mois après la fin de l'exercice précédent, qui est la veille du premier jour de
	 * l'exercice courant. Un premier exercice n'y échappe pas : son précédent a été clôturé ailleurs.
	 * L'exercice 2261#2 de la dev a été clos le 20/05/2026 avec -4 701,98 € au 129, faute d'échéance.
	 */
	public function testDeadlineAlsoBindsTheFirstFinancialYear(): void {

		$this->assertEquals('2025-06-30', ResultAllocationLib::getDeadline(new FinancialYear(['startDate' => '2025-01-01'])), 'clôture le 31/12/2024, assemblée au plus tard le 30/06/2025');
		$this->assertEquals('2026-03-31', ResultAllocationLib::getDeadline(new FinancialYear(['startDate' => '2025-10-01'])), 'clôture le 30/09/2025, assemblée au plus tard le 31/03/2026');
		$this->assertEquals('2025-09-14', ResultAllocationLib::getDeadline(new FinancialYear(['startDate' => '2025-03-15'])), 'clôture le 14/03/2025, assemblée au plus tard le 14/09/2025');

		$eFinancialYear = new FinancialYear(['startDate' => '2025-01-01', 'endDate' => '2025-12-31']);

		$this->setClock('2025-06-30 12:00:00');
		$this->assertFalse(ClosingLib::isResultAllocationLate($eFinancialYear), 'le jour de l\'échéance : pas encore en retard');

		$this->setClock('2025-07-01 12:00:00');
		$this->assertTrue(ClosingLib::isResultAllocationLate($eFinancialYear), 'le lendemain : en retard, même sans exercice précédent dans le logiciel');

	}

	/** Rien à écrire quand il n'y a rien à affecter. */
	public function testNothingToAllocate(): void {

		$this->assertTrue(
			$this->operations(0.0, new \Collection([$this->allocation(\account\AccountSetting::PROFIT_RETAINED_CLASS, 4000.0)]))->empty(),
			'un résultat nul ne produit aucune écriture'
		);

		$this->assertTrue(
			$this->operations(4000.0, new \Collection())->empty(),
			'aucune destination non plus'
		);

	}

	/** Les destinations acceptées, et surtout celles qui ne le sont pas. */
	public function testDestinations(): void {

		foreach([
			\account\AccountSetting::PROFIT_RETAINED_CLASS,
			\account\AccountSetting::LOSS_RETAINED_CLASS,
			\account\AccountSetting::OWNER_S_ACCOUNT_CLASS,
			\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS,
			'45510000', // sous-compte nominatif d'associé, tel qu'en créent 7 structures de dev
			'10610000', // réserve légale
		] as $accountLabel) {

			$this->assertTrue(
				ResultAllocationLib::isDestination(\account\AccountLabelLib::pad((string)$accountLabel)),
				$accountLabel.' est une destination'
			);

		}

		foreach([
			\account\AccountSetting::PROFIT_RESULT_CLASS, // le compte de départ n'est pas une destination
			\account\AccountSetting::LOSS_RESULT_CLASS,
			'51200000', // banque
			'60100000', // charge
			'70100000', // produit
			'31100000', // stock
		] as $accountLabel) {

			$this->assertTrue(
				ResultAllocationLib::isDestination(\account\AccountLabelLib::pad((string)$accountLabel)) === FALSE,
				$accountLabel.' n\'en est pas une'
			);

		}

	}

	/** Ce qu'il reste à répartir, en valeur absolue : une perte se répartit comme un bénéfice. */
	public function testRemaining(): void {

		$eFinancialYear = $this->eFinancialYear();

		$this->assertEquals(
			1000.0,
			ResultAllocationLib::getRemaining($eFinancialYear, 4000.0, new \Collection([$this->allocation(\account\AccountSetting::PROFIT_RETAINED_CLASS, 3000.0)])),
			'bénéfice partiellement réparti'
		);

		$this->assertEquals(
			1000.0,
			ResultAllocationLib::getRemaining($eFinancialYear, -4000.0, new \Collection([$this->allocation(\account\AccountSetting::LOSS_RETAINED_CLASS, 3000.0)])),
			'une perte se compte pareil'
		);

		$this->assertEquals(
			0.0,
			ResultAllocationLib::getRemaining($eFinancialYear, 4000.0, new \Collection([$this->allocation(\account\AccountSetting::PROFIT_RETAINED_CLASS, 4000.0)])),
			'entièrement réparti'
		);

	}

	/**
	 * Le chemin complet : record() écrit vraiment en base, et les écritures relues portent ce
	 * qu'elles doivent porter.
	 *
	 * getOperations() seul ne prouve rien de l'enregistrement : c'est create() qui décide de ce qui
	 * franchit la couche ORM, et une propriété absente de getPropertiesCreate() y disparaîtrait sans
	 * bruit. La transaction du test est annulée en tearDown, rien ne persiste.
	 */
	public function testRecordWritesToTheJournal(): void {

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		$result = \overview\IncomeStatementLib::computeResult($eFinancialYearPrevious);

		if(round($result, 2) === 0.0) {
			throw new \Exception('L\'exercice précédent de la structure du décor a un résultat nul');
		}

		$eResultAllocation = $this->allocation($result >= 0 ? \account\AccountSetting::PROFIT_RETAINED_CLASS : \account\AccountSetting::LOSS_RETAINED_CLASS, abs($result));
		$eResultAllocation['financialYear'] = $eFinancialYear;

		ResultAllocationLib::record($eFinancialYear, $eFinancialYearPrevious, $result, new \Collection([$eResultAllocation]));

		$cOperation = \journal\Operation::model()
			->select(['accountNumber', 'accountLabel', 'type', 'amount', 'hash'])
			->whereFinancialYear($eFinancialYear)
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ALLOCATION.\journal\JournalSetting::HASH_LETTER_RETAINED)
			->getCollection();

		$this->assertEquals(2, $cOperation->count(), 'deux écritures en base');

		foreach($cOperation as $eOperation) {

			$this->assertTrue(
				($eOperation['accountNumber'] ?? NULL) !== NULL,
				'l\'écriture sur '.$eOperation['accountLabel'].' a gardé sa classe en base'
			);

			$this->assertTrue(
				\journal\OperationLib::isResultAllocationHash($eOperation['hash']),
				'et son groupe reste reconnaissable'
			);

		}

	}

	/**
	 * Numérotée par le verrou, l'affectation tient sa place dans la séquence continue que le FEC exige (LPF,
	 * art. A47 A-1) : ni sa suppression ni un nouvel enregistrement ne la remplacent, et le groupe reste entier.
	 */
	public function testAValidatedAllocationIsNotReplaced(): void {

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		$result = \overview\IncomeStatementLib::computeResult($eFinancialYearPrevious);

		$eResultAllocation = $this->allocation($result >= 0 ? \account\AccountSetting::PROFIT_RETAINED_CLASS : \account\AccountSetting::LOSS_RETAINED_CLASS, abs($result));
		$eResultAllocation['financialYear'] = $eFinancialYear;

		ResultAllocationLib::record($eFinancialYear, $eFinancialYearPrevious, $result, new \Collection([$eResultAllocation]));

		$hash = ResultAllocationLib::getByFinancialYear($eFinancialYear)->first()['hash'];
		$cOperation = \journal\OperationLib::getByHash($hash);

		\journal\OperationLib::lockUntil($cOperation->first());

		$this->assertTrue(\journal\OperationLib::isValidated([$hash]), 'le verrou numérote l\'affectation');

		$this->assertWriteRefused(fn() => \journal\OperationLib::deleteResultAllocation($hash), 'la suppression d\'une affectation numérotée est refusée');

		$this->assertWriteRefused(fn() => ResultAllocationLib::record($eFinancialYear, $eFinancialYearPrevious, $result, new \Collection([$eResultAllocation])), 'un nouvel enregistrement d\'une affectation numérotée est refusé');

		$this->assertEquals(
			[$cOperation->count(), $hash],
			[\journal\OperationLib::getByHash($hash)->count(), ResultAllocationLib::getByFinancialYear($eFinancialYear)->first()['hash']],
			'le groupe numéroté reste entier, et l\'affectation le désigne toujours'
		);

	}

	/**
	 * Réenregistrer sans une destination la retire, ligne et écritures comprises.
	 *
	 * C'est le seul chemin de retrait, et ce n'est pas un choix d'ergonomie : toutes les lignes
	 * partagent **un** groupe d'écritures, celui qui solde le compte de résultat en une fois.
	 * Supprimer une ligne pour elle-même emporterait le groupe entier — la jambe d'équilibre
	 * comprise — et laisserait les autres lignes en base avec un hash qui ne désigne plus rien. Le
	 * compte de résultat se retrouverait non soldé sans que rien ne le signale.
	 */
	public function testReRecordingWithoutADestinationRemovesIt(): void {

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		$result = \overview\IncomeStatementLib::computeResult($eFinancialYearPrevious);
		$total = abs($result);

		$retained = ($result >= 0) ? \account\AccountSetting::PROFIT_RETAINED_CLASS : \account\AccountSetting::LOSS_RETAINED_CLASS;

		$build = function(array $parts) use ($eFinancialYear) {

			$cResultAllocation = new \Collection();

			foreach($parts as $accountLabel => $amount) {
				$eResultAllocation = $this->allocation((string)$accountLabel, $amount);
				$eResultAllocation['financialYear'] = $eFinancialYear;
				$cResultAllocation[\account\AccountLabelLib::pad((string)$accountLabel)] = $eResultAllocation;
			}

			return $cResultAllocation;

		};

		// Deux destinations, puis une seule.
		ResultAllocationLib::record($eFinancialYear, $eFinancialYearPrevious, $result, $build([
			$retained => $total - 1000.0,
			\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS => 1000.0,
		]));

		$this->assertEquals(2, ResultAllocationLib::getByFinancialYear($eFinancialYear)->count(), 'deux destinations enregistrées');

		ResultAllocationLib::record($eFinancialYear, $eFinancialYearPrevious, $result, $build([
			$retained => $total,
		]));

		$cResultAllocation = ResultAllocationLib::getByFinancialYear($eFinancialYear);

		$this->assertEquals(1, $cResultAllocation->count(), 'la destination retirée ne survit pas en base');
		$this->assertTrue(
			$cResultAllocation->offsetExists(\account\AccountLabelLib::pad(\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS)) === FALSE,
			'et c\'est bien celle-là qui est partie'
		);

		// Le compte de résultat reste soldé : un seul groupe, écrit en entier, jamais amputé.
		$cOperation = \journal\Operation::model()
			->select(['type', 'amount', 'hash'])
			->whereFinancialYear($eFinancialYear)
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ALLOCATION.\journal\JournalSetting::HASH_LETTER_RETAINED)
			->getCollection();

		$this->assertEquals(2, $cOperation->count(), 'deux écritures, pas les quatre du premier enregistrement');
		$this->assertEquals(0.0, $this->balance($cOperation), 'et le groupe s\'équilibre');

		$hashes = [];

		foreach($cOperation as $eOperation) {
			$hashes[$eOperation['hash']] = TRUE;
		}

		$this->assertEquals(1, count($hashes), 'un seul groupe : le précédent a été remplacé, pas complété');

	}

	/** Le refus, ou non, d'une date de procès-verbal. */
	private function buildDateFails(string $allocationDate): bool {

		$eFinancialYear = $this->eFinancialYear();

		$fw = new \FailWatch();

		$eFinancialYear->build(['allocationDate'], ['allocationDate' => $allocationDate]);

		return $fw->ko();

	}

	/**
	 * La date du procès-verbal reste dans les bornes de l'exercice.
	 *
	 * Ce n'est pas de la prudence de principe : sur un exercice verrouillé jusqu'à son dernier jour,
	 * le contrôle de verrouillage refuse toute date antérieure, et il ne reste plus que l'année
	 * suivante à saisir. L'écriture serait alors rattachée à cet exercice-ci avec une date hors de
	 * ses bornes, que ni le livre journal ni la balance ne situeraient correctement.
	 */
	public function testAllocationDateStaysInsideTheFinancialYear(): void {

		$eFinancialYear = $this->eFinancialYear();

		$this->assertTrue(
			$this->buildDateFails($eFinancialYear['startDate']) === FALSE,
			'le premier jour de l\'exercice est accepté'
		);

		$this->assertTrue(
			$this->buildDateFails($eFinancialYear['endDate']) === FALSE,
			'le dernier jour aussi'
		);

		$this->assertTrue(
			$this->buildDateFails(date('Y-m-d', strtotime($eFinancialYear['startDate'].' -1 day'))),
			'la veille de l\'ouverture est refusée'
		);

		$this->assertTrue(
			$this->buildDateFails(date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day'))),
			'le lendemain de la clôture aussi'
		);

	}

	/**
	 * En entreprise individuelle, l'écriture se pose au premier jour écrivable de l'exercice.
	 *
	 * Il n'y a pas d'assemblée, donc pas de procès-verbal ni de date à respecter : le résultat
	 * revient à l'exploitant. L'écran n'y demande rien, et une date déjà enregistrée — reste d'un
	 * changement de forme juridique — ne doit pas s'imposer pour autant.
	 */
	public function testIndividualWritesAtTheEarliestDate(): void {

		$eFinancialYear = $this->eFinancialYear();
		$legalCategory = $eFinancialYear['legalCategory'];

		$eFinancialYear['allocationDate'] = '2026-09-15';

		$eFinancialYear['legalCategory'] = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

		$this->assertEquals(
			$eFinancialYear['startDate'],
			ResultAllocationLib::getOperationDate($eFinancialYear),
			'sans assemblée, l\'écriture se pose au plus tôt et ignore la date enregistrée'
		);

		$eFinancialYear['legalCategory'] = $legalCategory;

		$this->assertEquals(
			'2026-09-15',
			ResultAllocationLib::getOperationDate($eFinancialYear),
			'en société, c\'est la date du procès-verbal qui compte'
		);

	}

	/**
	 * Le garde de la suppression. C'est le test le plus important du fichier : deleteResultAllocation()
	 * saute délibérément la validation qui protège les écritures d'ouverture, et cette vérification
	 * est la seule chose qui l'empêche de supprimer un bilan d'ouverture entier.
	 */
	public function testDeleteRefusesAnythingButAnAllocation(): void {

		$refused = [
			'0000000000000000000n' => 'un à-nouveau',
			'0000000000000000000o' => 'un inventaire de stock',
			'0000000000000000000w' => 'une écriture saisie',
			'00000000000000000000' => 'un hash sans lettre',
		];

		foreach($refused as $hash => $what) {

			$thrown = FALSE;

			try {
				\journal\OperationLib::deleteResultAllocation($hash);
			} catch(\Exception $e) {
				$thrown = TRUE;
			}

			$this->assertTrue($thrown, $what.' n\'est pas supprimable par ce chemin');

		}

	}

	/**
	 * La répartition se relit aux écritures, et pas seulement à celles que le produit a posées.
	 *
	 * C'est ce qui permet à l'écran d'affichage de montrer une affectation venue d'ailleurs — import
	 * FEC, OpeningLib, saisie à la main — au lieu d'un tableau vide sous un titre qui annonce une
	 * affectation faite. La mesure ne s'appuie sur aucun marqueur de hash : elle sépare les groupes
	 * qui vident le compte de résultat de celui qui l'a alimenté, par le seul sens de l'écriture.
	 */
	public function testAllocatedValuesAreReadFromTheJournal(): void {

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		$result = \overview\IncomeStatementLib::computeResult($eFinancialYearPrevious);

		if(round($result, 2) === 0.0) {
			throw new \Exception('L\'exercice précédent de la structure du décor a un résultat nul');
		}

		$this->openingResult($eFinancialYear, $result);

		// Avant toute affectation, rien à montrer : le bilan d'ouverture alimente le compte de
		// résultat, il ne le vide pas. Sans ce point de départ, le test suivant ne prouverait pas
		// que la mesure sait distinguer les deux.
		$this->assertEquals(
			[],
			\journal\OperationLib::getAllocatedResultValues($eFinancialYear, $result),
			'le bilan d\'ouverture n\'est pas pris pour une affectation'
		);

		$retained = \account\AccountLabelLib::pad(
			($result >= 0) ? \account\AccountSetting::PROFIT_RETAINED_CLASS : \account\AccountSetting::LOSS_RETAINED_CLASS
		);

		$eResultAllocation = $this->allocation($retained, abs($result));
		$eResultAllocation['financialYear'] = $eFinancialYear;

		ResultAllocationLib::record($eFinancialYear, $eFinancialYearPrevious, $result, new \Collection([$eResultAllocation]));

		$allocatedResult = \journal\OperationLib::getAllocatedResultValues($eFinancialYear, $result);

		$this->assertEquals(1, count($allocatedResult), 'la destination écrite est retrouvée');
		$this->assertTrue(array_key_exists($retained, $allocatedResult), 'et c\'est bien celle-là');

		// Positif quel que soit le signe du résultat : une perte se répartit au débit des mêmes
		// comptes qu'un bénéfice au crédit, et l'écran affiche une part reçue, pas un sens.
		$this->assertEquals(
			round(abs($result), 2),
			round($allocatedResult[$retained]['total'], 2),
			'pour le montant du résultat, compté positivement'
		);

	}

	/**
	 * L'ouverture et l'affectation dans un seul groupe d'écritures : le cas des comptabilités reprises.
	 *
	 * Un cabinet écrit couramment le bilan d'ouverture et l'affectation du résultat sous le même
	 * numéro de pièce, donc sous le même hash après import. Le groupe est alors neutre sur le compte
	 * de résultat, qu'il alimente et vide en un seul mouvement : une mesure qui regrouperait par hash
	 * seul ne verrait rien à montrer et rendrait un écran qui annonce une affectation sans pouvoir
	 * l'afficher. C'est le journal qui les sépare, et c'est ce que ce test verrouille.
	 *
	 * Mesuré le 31/08/2026 sur la base de dev : une structure est écrite ainsi.
	 */
	public function testAllocationSharingTheOpeningHashIsStillFound(): void {

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		$result = \overview\IncomeStatementLib::computeResult($eFinancialYearPrevious);

		if(round($result, 2) === 0.0) {
			throw new \Exception('L\'exercice précédent de la structure du décor a un résultat nul');
		}

		$total = round(abs($result), 2);
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED);

		$resultClass = ($result >= 0)
			? \account\AccountSetting::PROFIT_RESULT_CLASS
			: \account\AccountSetting::LOSS_RESULT_CLASS;

		$retained = ($result >= 0)
			? \account\AccountSetting::PROFIT_RETAINED_CLASS
			: \account\AccountSetting::LOSS_RETAINED_CLASS;

		// Le bilan d'ouverture porte le résultat au compte 12, l'affectation l'en sort au report à
		// nouveau. Même hash, deux journaux : c'est la forme exacte de l'écriture importée.
		$this->write($eFinancialYear, $hash, \journal\JournalSetting::JOURNAL_CODE_OD_BILAN, $resultClass, $total, ($result >= 0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT);
		$this->write($eFinancialYear, $hash, \journal\JournalSetting::JOURNAL_CODE_OD_BILAN, \account\AccountSetting::OWNER_S_ACCOUNT_CLASS, $total, ($result >= 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT);

		$this->write($eFinancialYear, $hash, \journal\JournalSetting::JOURNAL_CODE_OD, $resultClass, $total, ($result >= 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT);
		$this->write($eFinancialYear, $hash, \journal\JournalSetting::JOURNAL_CODE_OD, $retained, $total, ($result >= 0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT);

		$allocatedResult = \journal\OperationLib::getAllocatedResultValues($eFinancialYear, $result);
		$retainedLabel = \account\AccountLabelLib::pad($retained);

		$this->assertTrue(array_key_exists($retainedLabel, $allocatedResult), 'la destination de l\'affectation est retrouvée');

		$this->assertEquals(
			$total,
			round($allocatedResult[$retainedLabel]['total'], 2),
			'pour le montant du résultat'
		);

		// Et le compte de l'exploitant, qui n'est que la contrepartie de l'ouverture, reste dehors :
		// sans le tri par journal, tout le bilan d'ouverture se déverserait dans le tableau.
		$this->assertTrue(
			array_key_exists(\account\AccountLabelLib::pad((string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS), $allocatedResult) === FALSE,
			'la contrepartie de l\'ouverture n\'est pas prise pour une destination'
		);

	}

	/**
	 * Une affectation passée ne se réenregistre plus depuis l'écran.
	 *
	 * Le produit ne sait défaire que les écritures dont une ligne d'accountResultAllocation porte le
	 * hash : réenregistrer par-dessus une affectation venue d'ailleurs laisserait les siennes en
	 * place et ajouterait les nouvelles, doublant le résultat sur les comptes de destination. La
	 * garde vit sur l'élément, donc l'API la voit aussi.
	 */
	public function testAllocationClosesOnceTheResultAccountIsSettled(): void {

		$eFinancialYear = $this->eFinancialYear();
		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		$result = \overview\IncomeStatementLib::computeResult($eFinancialYearPrevious);

		if(round($result, 2) === 0.0) {
			throw new \Exception('L\'exercice précédent de la structure du décor a un résultat nul');
		}

		// Sans cette ouverture, acceptAllocationRecord() répond déjà FALSE avant toute affectation :
		// le compte de résultat est vide, et le test passerait au vert pour la mauvaise raison.
		$this->openingResult($eFinancialYear, $result);

		$this->assertTrue(
			$eFinancialYear->acceptAllocationRecord(),
			'tant que le compte de résultat porte le résultat, la saisie est ouverte'
		);

		$acceptAllocationBefore = $eFinancialYear->acceptAllocation();

		$eResultAllocation = $this->allocation(
			($result >= 0) ? \account\AccountSetting::PROFIT_RETAINED_CLASS : \account\AccountSetting::LOSS_RETAINED_CLASS,
			abs($result)
		);
		$eResultAllocation['financialYear'] = $eFinancialYear;

		ResultAllocationLib::record($eFinancialYear, $eFinancialYearPrevious, $result, new \Collection([$eResultAllocation]));

		$this->assertTrue(
			$eFinancialYear->acceptAllocationRecord() === FALSE,
			'une fois le compte de résultat soldé, elle est fermée'
		);

		// Et la fenêtre d'affichage, elle, ne bouge pas : l'écran doit pouvoir montrer ce qui a été
		// décidé, sinon le point de clôture conforme mènerait à une page interdite. acceptAllocation()
		// pèse aussi le membre connecté, que le test n'a pas — c'est son invariance qui compte ici.
		$this->assertEquals(
			$acceptAllocationBefore,
			$eFinancialYear->acceptAllocation(),
			'l\'écran reste consultable dans les mêmes conditions qu\'avant'
		);

	}

}
?>
