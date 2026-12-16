<?php
namespace financialYear;

/**
 * Le point de clôture qui compare le solde de chaque cahier tenu sur un compte de caisse, au dernier jour de l'exercice,
 * au solde de son compte au grand livre (`\cash\LedgerGapLib`, le calcul de la page du cahier). Un compte que plusieurs
 * cahiers tiennent se compare à leur somme.
 *
 * Sur F7 : 2026, premier exercice, ouvert, sans écriture ni cahier. Chaque cas pose ses cahiers, leurs opérations
 * validées et les écritures que leur import aurait écrites, rattachées par leur hash comme le fait l'import.
 * Les valeurs attendues sont posées à la main d'après ces mouvements.
 *
 * Lancement : dev/test package=financialYear file=ClosingCashLedger
 */
class ClosingCashLedgerTest extends \preaccounting\FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F7;

	/** L'assujettissement mémoïsé avant que setHasVat() le change, rendu en fin de cas. */
	private ?bool $hasVatSaved = NULL;

	public function tearDown(): void {

		// Un cas qui pose un exercice 2025 le retire du cache, que la transaction annulée ne vide pas
		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		if($this->hasVatSaved !== NULL) {
			\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVatSaved;
			$this->hasVatSaved = NULL;
		}

		parent::tearDown();

	}

	/**
	 * Le cas de la structure qui l'a fait naître : un premier exercice sans à-nouveau, un cahier d'espèces ouvert à
	 * 632,68 € au 1er janvier. Ses opérations importées font 100 € d'entrée et 136,97 € de sortie : le cahier finit à
	 * 595,71 €, le 531 à 136,97 − 100 = 36,97 € créditeur. L'écart est le solde initial, 632,68 €.
	 *
	 * Un cahier de chèques sur le 5311, ouvert à zéro, reçoit ensuite 98 € par une correction de son solde initial,
	 * qui n'est jamais importée : 98 € au cahier, rien au grand livre.
	 */
	public function testFirstFinancialYearWithoutOpening(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eRegisterCash = $this->createRegisterOn('531', 632.68);
		$this->createImported($eRegisterCash, '2026-03-02', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 100.00, '707');
		$this->createImported($eRegisterCash, '2026-04-15', \cash\Cash::DEBIT, \cash\Cash::BUY_MANUAL, 136.97, '607');

		$eRegisterCheck = $this->createRegisterOn('5311', 0.0);
		$this->createCashValidated($eRegisterCheck, '2026-11-01', \cash\Cash::CREDIT, \cash\Cash::INITIAL_CORRECTION, 98.00);

		$this->eachRegimeChecked(function(string $label, array $checks) use ($eRegisterCash, $eRegisterCheck) {

			$check = $checks['cashLedger'];

			$this->assertEquals([ClosingLib::STATUS_WATCH, ClosingLib::PHASE_ENTRY, 2], [$check['status'], $check['phase'], $check['weight']], $label.' : à vérifier, deux cahiers en écart');
			$this->assertFalse(in_array('cashLedger', ClosingLib::CLOSE_REFUSALS, TRUE), $label.' : pas une cause de refus de la clôture');
			$this->assertFalse($check['isOpeningFromClosing'], $label.' : premier exercice, le détail envoie vers les à-nouveaux');

			$this->assertEquals([
				[[$eRegisterCash['id']], '53100000', FALSE, 595.71, -36.97, 632.68],
				[[$eRegisterCheck['id']], '53110000', FALSE, 98.00, 0.0, 98.00],
			], $this->lines($check), $label.' : chaque cahier avec son solde, celui de son compte et l\'écart');

		});

	}

	/** Un cahier dont toutes les opérations sont importées et dont le solde initial est nul n'a pas d'écart. */
	public function testNoGap(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterOn('5313', 0.0);
		$this->createImported($eRegister, '2026-05-04', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 40.00, '707');

		$this->eachRegimeChecked(function(string $label, array $checks) {

			$check = $checks['cashLedger'];

			$this->assertEquals([ClosingLib::STATUS_OK, 0, []], [$check['status'], $check['weight'], $check['accounts']], $label.' : conforme, aucune ligne');

		});

	}

	/**
	 * Une opération validée qui attend son import n'a pas d'écriture : le point cash la réclame et bloque, et elle ne crée
	 * pas d'écart ici. Le cahier sur le 5314, ouvert à zéro, reçoit 40 € importés et 10 € validés non importés : 40 € au
	 * cahier, 40 € au grand livre.
	 */
	public function testValidatedNotImported(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterOn('5314', 0.0);
		$this->createImported($eRegister, '2026-05-04', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 40.00, '707');
		$this->createCashValidated($eRegister, '2026-05-05', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 10.00);

		$this->eachRegimeChecked(function(string $label, array $checks) {

			$check = $checks['cashLedger'];

			$this->assertEquals([ClosingLib::STATUS_OK, 0, []], [$check['status'], $check['weight'], $check['accounts']], $label.' : conforme, l\'opération non importée reste au point cash');

		});

	}

	/**
	 * Deux cahiers sur le même 5312 : le compte se compare à leur somme. Le premier, ouvert à 50 €, reçoit 20 € importés,
	 * le second, ouvert à zéro, 30 € importés, dont l'écriture a été ramenée à 25 € au grand livre. 100 € aux cahiers,
	 * 45 € au 5312 : 55 € d'écart, le solde initial du premier absent des à-nouveaux et les 5 € de l'écriture modifiée.
	 */
	public function testSharedAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eRegisterFirst = $this->createRegisterOn('5312', 50.00);
		$this->createImported($eRegisterFirst, '2026-02-10', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 20.00, '707');

		$eRegisterSecond = $this->createRegisterOn('5312', 0.0);
		$this->createImported($eRegisterSecond, '2026-02-11', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 30.00, '707', 25.00);
		$this->validateUntilEnd();

		$this->eachRegimeChecked(function(string $label, array $checks) use ($eRegisterFirst, $eRegisterSecond) {

			$check = $checks['cashLedger'];

			$this->assertEquals([ClosingLib::STATUS_WATCH, 1], [$check['status'], $check['weight']], $label.' : à vérifier, un compte en écart');

			$this->assertEquals([
				[[$eRegisterFirst['id'], $eRegisterSecond['id']], '53120000', TRUE, 100.00, 45.00, 55.00],
			], $this->lines($check), $label.' : le compte face à la somme de ses deux cahiers');

		});

	}

	/**
	 * L'état normal d'un second exercice : un 2025 clos, où le cahier sur le 5315 s'est ouvert à 200 € et a reçu 60 €
	 * importés, et des à-nouveaux de 2026 qui portent ses 260 € sur le compte. En 2026, 15 € de sortie importés : 245 € au
	 * cahier, 260 − 15 = 245 € au grand livre, sans écart.
	 */
	public function testSecondFinancialYearWithOpening(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::ACCOUNTING);

		$eRegister = $this->createRegisterOn('5315', 200.00, '2025-01-01');
		$this->createImported($eRegister, '2025-06-02', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 60.00, '707');
		$this->closeFinancialYearBefore();
		$this->createOpening('5315', 260.00);
		$this->createImported($eRegister, '2026-03-02', \cash\Cash::DEBIT, \cash\Cash::BUY_MANUAL, 15.00, '607');

		$this->eachRegimeChecked(function(string $label, array $checks) {

			$check = $checks['cashLedger'];

			$this->assertEquals([ClosingLib::STATUS_OK, 0, []], [$check['status'], $check['weight'], $check['accounts']], $label.' : conforme, les à-nouveaux portent le solde de 2025');
			$this->assertTrue($check['isOpeningFromClosing'], $label.' : 2025 clos dans OTF, le détail n\'envoie pas vers les à-nouveaux');

		});

	}

	/**
	 * Un cahier désactivé garde son solde sur le compte : il reste comparé. Celui du 5316, ouvert à zéro, a reçu 40 €
	 * importés, dont l'écriture a été ramenée à 35 €, puis a été désactivé : 5 € d'écart.
	 */
	public function testInactiveRegister(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterOn('5316', 0.0);
		$this->createImported($eRegister, '2026-05-04', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 40.00, '707', 35.00);

		// Sans RegisterLib::update(), qui demanderait que le cahier soit soldé : le cas ne regarde que le statut
		\cash\Register::model()->whereId($eRegister['id'])->update(['status' => \cash\Register::INACTIVE]);

		$this->eachRegimeChecked(function(string $label, array $checks) use ($eRegister) {

			$check = $checks['cashLedger'];

			$this->assertEquals([ClosingLib::STATUS_WATCH, 1], [$check['status'], $check['weight']], $label.' : à vérifier, le cahier désactivé est comparé');

			$this->assertEquals([
				[[$eRegister['id']], '53160000', FALSE, 40.00, 35.00, 5.00],
			], $this->lines($check), $label.' : le cahier désactivé face à son compte');

		});

	}

	/**
	 * Un compte partagé après un exercice au livre des recettes, où l'import écrit aussi la caisse sur le compte du
	 * cahier. Deux cahiers sur le 5317, ouverts au 1er janvier 2025 : le premier à 50 €, avec 20 € importés en 2025 ; le
	 * second à zéro, avec 30 € importés en 2026 dont l'écriture a été ramenée à 25 €. 2026 n'a pas d'à-nouveau : 100 €
	 * aux cahiers, 25 € au compte, 75 € d'écart, les 70 € de 2025 et les 5 € de l'écriture modifiée.
	 */
	public function testSharedAccountAfterCashReceipts(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::CASH_RECEIPTS);

		$eRegisterFirst = $this->createRegisterOn('5317', 50.00, '2025-01-01');
		$this->createImported($eRegisterFirst, '2025-05-02', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 20.00, '707');
		$this->closeFinancialYearBefore();

		$eRegisterSecond = $this->createRegisterOn('5317', 0.0, '2025-01-01');
		$this->createImported($eRegisterSecond, '2026-02-11', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 30.00, '707', 25.00);
		$this->validateUntilEnd();

		$this->eachRegimeChecked(function(string $label, array $checks) use ($eRegisterFirst, $eRegisterSecond) {

			$check = $checks['cashLedger'];

			$this->assertEquals([
				[[$eRegisterFirst['id'], $eRegisterSecond['id']], '53170000', TRUE, 100.00, 25.00, 75.00],
			], $this->lines($check), $label.' : le compte de 2026 sans le solde de 2025 ni les 5 € de l\'écriture modifiée');
			$this->assertFalse($check['isOpeningFromClosing'], $label.' : 2025 au livre des recettes, le détail envoie vers les à-nouveaux');

		});

	}

	/**
	 * Un compte qu'un autre cahier a tenu avant d'en changer garde ses écritures. Le premier cahier a 20 € importés sur le
	 * 5318 puis passe au 5319, le second 30 € importés sur le 5318, qui fait 50 €. Le 5318 a 20 € de plus que son seul
	 * cahier, le 5319 20 € de moins que le sien.
	 */
	public function testAccountLeftByOtherRegister(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eRegisterFirst = $this->createRegisterOn('5318', 0.0);
		$this->createImported($eRegisterFirst, '2026-02-10', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 20.00, '707');

		$eRegisterSecond = $this->createRegisterOn('5318', 0.0);
		$this->createImported($eRegisterSecond, '2026-02-11', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 30.00, '707');

		// Sans RegisterLib::update(), qui reporterait le solde sur le nouveau compte : le cas veut l'ancien compte tel quel
		\cash\Register::model()->whereId($eRegisterFirst['id'])->update(['accountNumber' => '5319']);

		$this->eachRegimeChecked(function(string $label, array $checks) use ($eRegisterFirst, $eRegisterSecond) {

			$this->assertEquals([
				[[$eRegisterSecond['id']], '53180000', FALSE, 30.00, 50.00, -20.00],
				[[$eRegisterFirst['id']], '53190000', FALSE, 20.00, 0.0, 20.00],
			], $this->lines($checks['cashLedger']), $label.' : chaque compte face au cahier qui le tient');

		});

	}

	/**
	 * L'explication de l'écart, sur le texte rendu : elle renvoie au détail de la page du cahier, et ne nomme aucun cahier,
	 * que le tableau du point donne.
	 */
	public function testDetailShared(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createRegisterOn('5312', 0.0);
		$eRegister = $this->createRegisterOn('5312', 0.0);
		$this->createImported($eRegister, '2026-02-11', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 30.00, '707', 25.00);
		$this->validateUntilEnd();

		$this->eachRegimeChecked(function(string $label, array $checks) use ($eRegister) {

			$detail = FinancialYearUi::getCheckDetail($checks['cashLedger'], $this->getFinancialYear());

			$this->assertTrue(str_contains($detail, 'Le bouton « Corriger » de la page du cahier'), $label.' : le renvoi au détail de la page du cahier');
			$this->assertFalse(str_contains($detail, \cash\RegisterUi::getName($eRegister)), $label.' : les cahiers se lisent au tableau');

		});

	}

	/**
	 * L'explication après une clôture, sur le texte rendu : la saisie refuse toute écriture sur le compte d'un cahier
	 * actif, le texte ne doit donc pas y envoyer, ni demander d'aligner un cahier juste sur le grand livre.
	 */
	public function testDetailAfterClosing(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createFinancialYearBefore(\financialYear\FinancialYear::ACCOUNTING);
		$this->createRegisterOn('5315', 200.00, '2025-01-01');
		$this->closeFinancialYearBefore();
		$this->createOpening('5315', 260.00);

		$this->eachRegimeChecked(function(string $label, array $checks) {

			$detail = FinancialYearUi::getCheckDetail($checks['cashLedger'], $this->getFinancialYear());

			$this->assertTrue(str_contains($detail, 'Si le solde initial de votre cahier est faux, corrigez-le depuis le cahier.'), $label.' : la correction du solde initial, au conditionnel');
			$this->assertTrue(str_contains($detail, 'Le solde initial d\'un cahier juste doit rester tel quel'), $label.' : un cahier juste n\'est pas aligné sur le grand livre');
			$this->assertImportAgainBounded($detail, $label);
			$this->assertFalse(str_contains($detail, 'par une écriture dans cet exercice'), $label.' : pas d\'écriture que la saisie refuse');

		});

	}

	/**
	 * Le premier geste du texte d'après une clôture, joué par le produit : le cahier s'est ouvert à 200 € en 2025 alors
	 * que les à-nouveaux de 2026 portent 260 €. La correction du solde initial, datée après l'exercice clos, ramène
	 * l'écart à zéro.
	 */
	public function testInitialCorrectionAfterClosing(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);

		$this->createFinancialYearBefore(\financialYear\FinancialYear::ACCOUNTING);
		$eRegister = $this->createRegisterOn('5315', 200.00, '2025-01-01');
		$this->closeFinancialYearBefore();
		$this->createOpening('5315', 260.00);

		$check = $this->getChecks()['cashLedger'];

		$this->assertTrue($check['isOpeningFromClosing'], '2025 clos dans OTF');
		$this->assertEquals([[[$eRegister['id']], '53150000', FALSE, 200.00, 260.00, -60.00]], $this->lines($check), 'solde initial faux : 60 € d\'écart');

		$this->assertTrue($eRegister->acceptUpdateInitial(), 'le cahier accepte la correction');

		$date = \cash\RegisterLib::getInitialCorrectionDates($eRegister)['min'];

		$this->assertEquals('2026-01-01', $date, 'la correction est datée après l\'exercice clos');

		$this->createCashValidated($eRegister, $date, \cash\Cash::CREDIT, \cash\Cash::INITIAL_CORRECTION, 60.00);

		$check = $this->getChecks()['cashLedger'];

		$this->assertEquals([ClosingLib::STATUS_OK, []], [$check['status'], $check['accounts']], 'solde initial corrigé : aucun écart');

	}

	/**
	 * Le geste que le texte du compte partagé donne, joué par le produit : l'opération importée, son écriture ramenée de
	 * 30 à 25 € laisse 5 € d'écart ; l'écriture supprimée n'en laisse aucun, ni l'opération importée de nouveau.
	 */
	public function testSharedAccountImportedAgain(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->openAccount('707', 'Ventes du décor');

		$eRegisterFirst = $this->createRegisterOn('5312', 0.0);
		$eRegister = $this->createRegisterOn('5312', 0.0);
		$eCash = $this->createCashValidated($eRegister, '2026-02-11', \cash\Cash::CREDIT, \cash\Cash::SELL_MANUAL, 30.00);
		\cash\Cash::model()->update($eCash, ['accountNumber' => '707']);
		$this->validateUntilEnd();

		$import = function() use ($eRegister, $eCash): ?string {

			\preaccounting\ImportLib::do($this->getStructureAccounting(), 'cash', '2026-02-01', $eRegister);

			return \cash\Cash::model()->whereId($eCash['id'])->getValue('accountingHash');

		};

		$hash = $import();

		if($this->assertTrue($hash !== NULL, 'l\'opération est importée') === FALSE) {
			return;
		}

		$this->assertEquals([], $this->getChecks()['cashLedger']['accounts'], 'importée : aucun écart');

		// Sans OperationLib : le cas pose le montant qu'une modification de l'écriture aurait laissé
		\journal\Operation::model()->whereHash($hash)->update(['amount' => 25.00]);

		$this->assertEquals([[[$eRegisterFirst['id'], $eRegister['id']], '53120000', TRUE, 30.00, 25.00, 5.00]], $this->lines($this->getChecks()['cashLedger']), 'modifiée : 5 € d\'écart');

		\journal\OperationLib::deleteByHash($hash);

		$this->assertEquals([], $this->getChecks()['cashLedger']['accounts'], 'supprimée : aucun écart, l\'opération est à importer');

		$this->assertTrue($import() !== NULL, 'l\'opération est importée de nouveau');
		$this->assertEquals([], $this->getChecks()['cashLedger']['accounts'], 'importée de nouveau : aucun écart');

	}

	/**
	 * Les quatre régimes : au livre des recettes, le point n'existe pas, comme cashCredit ; en comptabilité complète, le
	 * scénario reçoit les points de la clôture.
	 */
	private function eachRegimeChecked(\Closure $scenario): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($scenario) {

			$this->setHasVat($hasVat);
			$this->setRegime($accountingMode);

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$checks = $this->getChecks();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertFalse(isset($checks['cashLedger']), $label.' : pas de point au livre des recettes');
				return;
			}

			if($this->assertTrue(isset($checks['cashLedger']), $label.' : le point des cahiers face au grand livre est présent') === FALSE) {
				return;
			}

			$scenario($label, $checks);

		});

	}

	/** Partout où le texte propose de supprimer puis d'importer de nouveau, il dit quand le geste est fermé. */
	private function assertImportAgainBounded(string $detail, string $label): void {

		$this->assertTrue(str_contains($detail, 'importez de nouveau l\'opération'), $label.' : le geste de l\'écriture modifiée');
		$this->assertTrue(str_contains($detail, 'déclaration de TVA ne peut plus être supprimée'), $label.' : l\'écriture qui ne peut plus être supprimée');
		$this->assertTrue(str_contains($detail, 'cahier désactivé'), $label.' : le cahier désactivé est écarté');
		$this->assertTrue(str_contains($detail, 'le compte de l\'autre cahier'), $label.' : le virement entre deux cahiers');

	}

	private function lines(array $check): array {

		return array_map(fn(array $account) => [
			array_values($account['cRegister']->getIds()),
			$account['accountLabel'],
			$account['isShared'],
			$account['register'],
			$account['journal'],
			$account['gap'],
		], $check['accounts']);

	}

	/**
	 * Les cahiers validés jusqu'à la fin de l'exercice, comme le point cash l'exige avant la clôture : un compte partagé
	 * se compare à la plus ancienne date de validation de ses cahiers (`\cash\LedgerGapLib`).
	 *
	 * Sans RegisterLib::close(), qui contrôlerait aussi l'import et le brouillard : le cas ne lit que la date.
	 */
	private function validateUntilEnd(): void {

		\cash\Register::model()
			->where('closedAt IS NULL OR closedAt < '.\cash\Register::model()->format($this->getFinancialYear()['endDate']))
			->update(['closedAt' => $this->getFinancialYear()['endDate']]);

	}

	private function getChecks(): array {

		$eFinancialYear = $this->getFinancialYear();

		$eStructure = $this->getStructureAccounting();

		$checks = [];

		foreach(ClosingLib::getChecks($eStructure, $eFinancialYear, ClosingLib::getChecksData($eStructure, $eFinancialYear)) as $check) {
			$checks[$check['key']] = $check;
		}

		return $checks;

	}

	/**
	 * L'exercice 2025 qui précède celui de F7, ouvert le temps que le cas y écrive ses écritures
	 * (`closeFinancialYearBefore()`) : sa tenue est celle que le cas éprouve.
	 *
	 * Sans build(), qui refuserait un exercice ouvert avant un exercice qui existe déjà : le cas veut un passé.
	 */
	private function createFinancialYearBefore(string $accountingMode): void {

		\financialYear\FinancialYearLib::create(new FinancialYear([
			'startDate' => '2025-01-01',
			'endDate' => '2025-12-31',
			'status' => FinancialYear::OPEN,
			'taxSystem' => FinancialYear::MICRO_BA,
			'plan' => FinancialYear::AGRICULTURAL,
			'accountingMode' => $accountingMode,
			'accountingType' => FinancialYear::CASH,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]));

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

	}

	/**
	 * Clôt l'exercice 2025 une fois ses écritures posées : une écriture ne s'écrit pas dans un exercice clos.
	 *
	 * Sans ClosingLib, qui écrirait la clôture entière : le cas ne regarde que le statut et la date de clôture, qui font
	 * ensemble un exercice clos (`FinancialYear::isClosed()`).
	 */
	private function closeFinancialYearBefore(): void {

		FinancialYear::model()
			->whereStartDate('2025-01-01')
			->update(['status' => FinancialYear::CLOSE, 'closeDate' => '2026-03-31']);

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

	}

	/** L'à-nouveau débiteur du compte `$accountNumber` au premier jour de l'exercice de F7. */
	private function createOpening(string $accountNumber, float $amount): void {

		$eFinancialYear = $this->getFinancialYear();

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => $accountNumber,
			'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
			'journalCode' => \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'À-nouveau du décor',
			'type' => \journal\Operation::DEBIT,
			'amount' => $amount,
			'isOpening' => TRUE,
		]);

		// Sans build() : un à-nouveau ne se saisit pas, l'ouverture de l'exercice ou la reprise d'un FEC l'écrit
		$eOperation['occurredAt'] = $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	/** Un cahier tenu sur le compte de caisse `$accountNumber`, ouvert à `$date` par son solde initial. */
	private function createRegisterOn(string $accountNumber, float $initial, string $date = '2026-01-01'): \cash\Register {

		$eRegister = new \cash\Register([
			'paymentMethod' => $this->getMethod(),
			'hasAccounts' => TRUE,
			'accountNumber' => $accountNumber,
			'bankAccountNumber' => self::ACCOUNT_REGISTER_BANK,
		]);

		// Le compte du cahier se crée au plan au nom de qui crée le cahier (`RegisterLib::buildAccount()`)
		$this->setAdminOnline();

		// Sans build(), qui contrôlerait que le compte est libre et de la classe du mode : le cas pose exactement deux
		// cahiers sur un même compte, comme une structure qui en a changé
		\cash\RegisterLib::create($eRegister);

		\cash\CashLib::create(new \cash\Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => \cash\Cash::CREDIT,
			'source' => \cash\Cash::INITIAL,
			'amountIncludingVat' => $initial,
		]));

		return \cash\RegisterLib::getById($eRegister['id']);

	}

	private function createCashValidated(\cash\Register $eRegister, string $date, string $type, string $source, float $amount): \cash\Cash {

		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => $type,
			'source' => $source,
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
			'description' => 'Ligne du décor de clôture ('.$source.')',
		]);

		// Une correction du solde initial se donne par le solde initial réel, que le cahier tire de `expected`
		if($source === \cash\Cash::INITIAL_CORRECTION) {
			$eCash['expected'] = round(\cash\CashLib::getInitialAmount($eRegister) + $amount, 2);
		}

		// Sans build(), qui borne le compte à la source : le cas ne lit que le montant de la ligne
		\cash\CashLib::create($eCash);
		\cash\CashLib::validateUntilDate($eRegister, $date);

		return $eCash;

	}

	/**
	 * Une opération validée du cahier et l'écriture que son import aurait passée sur le compte du cahier et sur
	 * `$counterpart`, rattachées par le hash que l'import pose sur la ligne (`CashLib::setImported()`). `$amountJournal`
	 * est le montant de l'écriture quand elle a été modifiée après l'import, celui de la ligne sinon.
	 */
	private function createImported(\cash\Register $eRegister, string $date, string $type, string $source, float $amount, string $counterpart, ?float $amountJournal = NULL): void {

		$eCash = $this->createCashValidated($eRegister, $date, $type, $source, $amount);

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
		[$typeRegister, $typeOther] = match($type) {
			\cash\Cash::CREDIT => [\journal\Operation::DEBIT, \journal\Operation::CREDIT],
			\cash\Cash::DEBIT => [\journal\Operation::CREDIT, \journal\Operation::DEBIT],
		};

		foreach([[$eRegister['accountNumber'], $typeRegister], [$counterpart, $typeOther]] as [$class, $typeOperation]) {

			$this->openAccount($class, 'Compte '.$class.' du décor');

			\journal\OperationLib::createFromValues([
				'financialYear' => \financialYear\FinancialYearLib::getFinancialYearForDate($date, \financialYear\FinancialYearLib::getAll())['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'thirdParty' => NULL,
				'date' => $date,
				'paymentDate' => NULL,
				'description' => 'Import du décor de clôture',
				'document' => 'TEST-'.$class,
				'amount' => $amountJournal ?? $amount,
				'type' => $typeOperation,
				'vatRate' => 0,
			]);

		}

		\cash\CashLib::setImported($eCash, $hash);

	}

	private function setHasVat(bool $hasVat): void {

		$this->hasVatSaved ??= \structure\Structure::getConnected()->conf()['hasVat'];

		// Sans build() : il n'y vérifierait que la présence de la valeur, que le test pose toujours
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

	}

}
?>
