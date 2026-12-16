<?php
namespace journal;

/**
 * Les comptes de tiers en lecture (bout 21 de l'étude de la comptabilité à l'engagement).
 *
 * L'écran ne vaut que si ses deux lectures disent la même somme, et c'est ce que ce fichier éprouve :
 *  - le solde d'un tiers est ce que ses écritures laissent à la date d'arrêté, dans le sens normal
 *    de son compte : le client doit, la structure doit au fournisseur ;
 *  - une ligne sans tiers retrouve le sien par le numéro de compte de sa fiche, du bon côté
 *    seulement, et reste à son compte sinon (97 % des lignes de 401 et 411 du parc n'ont pas de
 *    tiers, mesuré le 20/09/2026) ;
 *  - l'ancienneté ne range que les lignes ouvertes à la date : une lettre posée après la date ne
 *    compte pas encore. La somme des tranches est le solde ;
 *  - le retard part de l'échéance du document, lue chez la structure connectée et chez elle seule,
 *    à défaut de la date de la pièce ;
 *  - les écritures d'un tiers sont celles que sa ligne additionne, ni plus ni moins : le tiers voisin
 *    du même compte n'y entre pas, et le solde est le même avec ou sans les écritures lettrées ;
 *  - la pièce d'une écriture retrouve sa vente, sa facture ou sa facture électronique, chez la
 *    structure connectée seulement ;
 *  - porte close, il n'y a rien à lire ;
 *  - la clôture ne retient que les tiers dont une somme dépasse la dernière tranche (bout 38) ;
 *  - le lettrage manuel (bout 22) ne réunit que des écritures ouvertes du tiers, d'un seul compte et
 *    soldées au centime, sur un exercice à l'engagement qui s'écrit encore ; le délettrage rouvre
 *    toute la lettre ; les deux laissent leur trace, et l'écran ne les propose que là où ils se font.
 *  - le grand livre des tiers (lot C) rend à chaque tiers le livre que sa vue lui donne, lu en une
 *    seule fois pour tout le côté, et se range sous le grand livre, dont il est une page voisine ;
 *    le titre de chaque PDF dit le côté d'abord, et la date seulement quand elle n'est pas la fin de
 *    l'exercice, sauf sans les écritures lettrées.
 *
 * Les comptes du décor sont propres au test (`411TPBA…`, `401TPBA…`) : la structure du décor porte
 * ses propres écritures de tiers, que ces assertions ne doivent ni compter ni craindre.
 *
 * La lecture ne dépend pas de l'assujettissement à la TVA, une ligne de tiers étant toujours TTC :
 * ce qui est parcouru ici, c'est la tenue (engagement, trésorerie), seule lue par la porte.
 *
 * Lancement : dev/test package=journal file=ThirdPartyBalance
 */
class ThirdPartyBalanceTest extends \bank\BankFixtureTest {

	const ACCOUNT_CUSTOMER = '411';
	const ACCOUNT_SUPPLIER = '401';

	const LABEL_CUSTOMER = '411TPBA1';
	const LABEL_CUSTOMER_NUMBERED = '411TPBA2';
	const LABEL_CUSTOMER_ORPHAN = '411TPBA3';
	const LABEL_SUPPLIER = '401TPBA1';
	const LABEL_SUPPLIER_NUMBERED = '401TPBA2';

	public function testBalanceIsWhatLinesLeaveInTheNormalDirection(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdPartyCustomer, $eThirdPartySupplier] = $this->getThirdParties();
		$date = $this->getSituationDate();

		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 120.00, $eThirdPartyCustomer, $this->getDateBefore(10));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 20.00, $eThirdPartyCustomer, $this->getDateBefore(5));

		$this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER, Operation::CREDIT, 300.00, $eThirdPartySupplier, $this->getDateBefore(10));
		$this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER, Operation::DEBIT, 100.00, $eThirdPartySupplier, $this->getDateBefore(5));

		$rowsCustomer = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, FALSE);
		$rowCustomer = $rowsCustomer['thirdParty-'.$eThirdPartyCustomer['id']];

		$this->assertEquals($eThirdPartyCustomer['name'], $rowCustomer['name'], 'la ligne porte le nom du tiers');
		$this->assertEquals([self::LABEL_CUSTOMER], $rowCustomer['accounts'], 'et le compte de ses écritures');
		$this->assertEquals([120.00, 20.00], [$rowCustomer['debit'], $rowCustomer['credit']], 'les mouvements du client : 120 au débit, 20 au crédit');
		$this->assertEquals([100.00, 0.0], [$rowCustomer['balanceDebit'], $rowCustomer['balanceCredit']], 'son solde se range au débit');
		$this->assertEquals(100.00, $rowCustomer['balance'], 'le client doit 100');
		$this->assertFalse(array_key_exists('thirdParty-'.$eThirdPartySupplier['id'], $rowsCustomer), 'le fournisseur ne paraît pas du côté des clients');

		$rowSupplier = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::SUPPLIER, $date, FALSE)['thirdParty-'.$eThirdPartySupplier['id']];

		$this->assertEquals([100.00, 300.00], [$rowSupplier['debit'], $rowSupplier['credit']], 'les mouvements du fournisseur : 100 au débit, 300 au crédit');
		$this->assertEquals([0.0, 200.00], [$rowSupplier['balanceDebit'], $rowSupplier['balanceCredit']], 'son solde se range au crédit');
		$this->assertEquals(200.00, $rowSupplier['balance'], 'la structure lui doit 200, en positif : le sens normal du compte');

	}

	public function testSituationDateLeavesLaterLinesOut(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 120.00, $eThirdParty, $this->getDateBefore(10));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 120.00, $eThirdParty, $this->getDateBefore(5));

		$key = 'thirdParty-'.$eThirdParty['id'];

		$rowBefore = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $this->getDateBefore(7), FALSE)[$key];
		$this->assertEquals([120.00, 0.0, 120.00], [$rowBefore['debit'], $rowBefore['credit'], $rowBefore['balance']], 'arrêté avant le règlement, le client doit encore 120');
		$this->assertFalse(ThirdPartyBalanceLib::isSettled($rowBefore), 'il n\'est pas soldé à cette date');

		$rows = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $this->getSituationDate(), FALSE);
		$this->assertTrue(ThirdPartyBalanceLib::isSettled($rows[$key]), 'il l\'est au jour de la situation');

		$this->assertFalse(array_key_exists($key, ThirdPartyBalanceLib::applyFilters($rows, FALSE)), 'un tiers soldé ne s\'affiche pas par défaut');
		$this->assertTrue(array_key_exists($key, ThirdPartyBalanceLib::applyFilters($rows, TRUE)), 'il s\'affiche quand on le demande');

		$this->assertFalse(
			array_key_exists($key, ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $this->getDateBefore(20), FALSE)),
			'arrêté avant sa première écriture, il n\'existe pas encore'
		);

	}

	public function testSituationDateStaysInsideTheFinancialYear(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$default = ThirdPartyBalanceLib::getSituationDate($eFinancialYear, NULL);

		$this->assertEquals(min(\Clock::date(), $eFinancialYear['endDate']), $default, 'sans date demandée : le jour même, ramené dans l\'exercice');
		$this->assertEquals($this->getDateBefore(7), ThirdPartyBalanceLib::getSituationDate($eFinancialYear, $this->getDateBefore(7)), 'une date de l\'exercice est retenue');
		$this->assertEquals($default, ThirdPartyBalanceLib::getSituationDate($eFinancialYear, date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day'))), 'une date d\'avant l\'exercice ne l\'est pas');
		$this->assertEquals($default, ThirdPartyBalanceLib::getSituationDate($eFinancialYear, 'hier'), 'ni un texte qui n\'est pas une date');

		$choices = ThirdPartyBalanceLib::getSituationChoices($eFinancialYear);

		$this->assertTrue($choices !== [], 'l\'exercice du décor a déjà une fin de mois écoulée');
		$this->assertEquals($choices, array_filter($choices, fn(string $choice) => ($choice === date('Y-m-t', strtotime($choice)) and $choice < $default and $choice >= $eFinancialYear['startDate'])), 'les arrêtés proposés sont des fins de mois écoulées de l\'exercice : '.implode(', ', $choices));
		$this->assertEquals(date('Y-m-t', strtotime(date('Y-m-01', strtotime($default)).' - 1 day')), $choices[0], 'le plus récent d\'abord');

	}

	public function testLineWithoutThirdPartyFindsItByAccountNumber(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdPartyCustomer, $eThirdPartySupplier] = $this->getThirdParties();
		$date = $this->getSituationDate();

		$this->setAccountNumber($eThirdPartyCustomer, 'customerAccountNumber', self::LABEL_CUSTOMER_NUMBERED);
		$this->setAccountNumber($eThirdPartySupplier, 'supplierAccountNumber', self::LABEL_SUPPLIER_NUMBERED);

		// Le client a deux écritures : l'une porte son tiers sur le compte collectif du test, l'autre
		// ne porte rien et n'est reconnue que par le numéro de sa fiche.
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 50.00, $eThirdPartyCustomer, $this->getDateBefore(10));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER_NUMBERED, Operation::DEBIT, 70.00, new \thirdParty\ThirdParty(), $this->getDateBefore(10));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER_ORPHAN, Operation::DEBIT, 30.00, new \thirdParty\ThirdParty(), $this->getDateBefore(10));
		$this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER_NUMBERED, Operation::CREDIT, 90.00, new \thirdParty\ThirdParty(), $this->getDateBefore(10));

		$rowsCustomer = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, TRUE);
		$rowCustomer = $rowsCustomer['thirdParty-'.$eThirdPartyCustomer['id']];

		$this->assertEquals(120.00, $rowCustomer['balance'], 'les deux écritures du client se réunissent sur sa ligne : 50 + 70');
		$this->assertEquals([self::LABEL_CUSTOMER, self::LABEL_CUSTOMER_NUMBERED], $rowCustomer['accounts'], 'qui nomme ses deux comptes');
		$this->assertEquals(120.00, round(array_sum($rowCustomer['ages']), 2), 'l\'ancienneté les réunit de même');

		$this->assertFalse(array_key_exists('account-'.self::LABEL_CUSTOMER_NUMBERED, $rowsCustomer), 'le compte reconnu n\'a pas de ligne à lui');

		$rowOrphan = $rowsCustomer['account-'.self::LABEL_CUSTOMER_ORPHAN];

		$this->assertTrue($rowOrphan['eThirdParty']->empty(), 'un compte qu\'aucune fiche ne porte reste sans tiers');
		$this->assertEquals([30.00, [self::LABEL_CUSTOMER_ORPHAN]], [$rowOrphan['balance'], $rowOrphan['accounts']], 'et garde sa ligne, désignée par son compte');

		$rowSupplier = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::SUPPLIER, $date, FALSE)['thirdParty-'.$eThirdPartySupplier['id']];
		$this->assertEquals(90.00, $rowSupplier['balance'], 'côté fournisseurs, c\'est le numéro de compte fournisseur de la fiche qui reconnaît');

		// Le numéro de compte client d'une fiche ne reconnaît rien du côté des fournisseurs.
		$this->setAccountNumber($eThirdPartySupplier, 'supplierAccountNumber', NULL);
		$this->setAccountNumber($eThirdPartySupplier, 'customerAccountNumber', self::LABEL_SUPPLIER_NUMBERED);

		$rowsSupplier = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::SUPPLIER, $date, FALSE);
		$this->assertTrue(array_key_exists('account-'.self::LABEL_SUPPLIER_NUMBERED, $rowsSupplier), 'un numéro de compte client ne reconnaît pas une écriture de fournisseur');

	}

	public function testAgesRangeOpenLinesAndSumToTheBalance(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty, $eThirdPartyLettered] = $this->getThirdParties();
		$date = $this->getSituationDate();

		// Une écriture par tranche, et un avoir non lettré qui se range à sa propre date.
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 10.00, $eThirdParty, $date);
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 20.00, $eThirdParty, $this->getDateBefore(30));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 30.00, $eThirdParty, $this->getDateBefore(31));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 40.00, $eThirdParty, $this->getDateBefore(90));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 50.00, $eThirdParty, $this->getDateBefore(91));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 5.00, $eThirdParty, $this->getDateBefore(45));

		$row = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, TRUE)['thirdParty-'.$eThirdParty['id']];

		$this->assertEquals([10.00, 20.00, 25.00, 40.00, 50.00], $row['ages'], 'non échu, 1 à 30 j, 31 à 60 j moins l\'avoir, 61 à 90 j, plus de 90 j : '.implode(' / ', $row['ages']));
		$this->assertEquals($row['balance'], round(array_sum($row['ages']), 2), 'la somme des tranches est le solde : '.$row['balance']);

		$this->assertEquals([0, 1, 1, 2, 3, 3, 4], [
			ThirdPartyBalanceLib::getAge($date, $date),
			ThirdPartyBalanceLib::getAge($this->getDateBefore(1), $date),
			ThirdPartyBalanceLib::getAge($this->getDateBefore(30), $date),
			ThirdPartyBalanceLib::getAge($this->getDateBefore(31), $date),
			ThirdPartyBalanceLib::getAge($this->getDateBefore(61), $date),
			ThirdPartyBalanceLib::getAge($this->getDateBefore(90), $date),
			ThirdPartyBalanceLib::getAge($this->getDateBefore(91), $date),
		], 'les bornes des tranches');

		// Une créance de 100 réglée et lettrée : elle ne pèse plus à la date de la situation, et pèse
		// encore à une date d'avant sa lettre.
		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 100.00, $eThirdPartyLettered, $this->getDateBefore(60));
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 100.00, $eThirdPartyLettered, $this->getDateBefore(20));

		$this->assertEquals(1, count(LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationInvoice['hash'], $eOperationPayment['hash']])), 'la créance et son règlement se lettrent');

		$keyLettered = 'thirdParty-'.$eThirdPartyLettered['id'];

		$rowLettered = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, TRUE)[$keyLettered];
		$this->assertEquals([0.0, 0.0, 0.0, 0.0, 0.0], $rowLettered['ages'], 'un groupe lettré ne pèse dans aucune tranche');
		$this->assertEquals([100.00, 100.00, 0.0], [$rowLettered['debit'], $rowLettered['credit'], $rowLettered['balance']], 'ses mouvements restent aux totaux, son solde est nul');

		$rowLetteredBefore = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $this->getDateBefore(25), TRUE)[$keyLettered];
		$this->assertEquals([0.0, 0.0, 100.00, 0.0, 0.0], $rowLetteredBefore['ages'], 'arrêtée avant la lettre, la créance de 35 jours est ouverte : '.implode(' / ', $rowLetteredBefore['ages']));

		$rows = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, TRUE);
		$totals = ThirdPartyBalanceLib::getTotals(array_intersect_key($rows, array_flip(['thirdParty-'.$eThirdParty['id'], $keyLettered])));

		$this->assertEquals([250.00, 105.00, 145.00, 0.0, 145.00], [$totals['debit'], $totals['credit'], $totals['balanceDebit'], $totals['balanceCredit'], $totals['balance']], 'le total des deux tiers');
		$this->assertEquals([10.00, 20.00, 25.00, 40.00, 50.00], $totals['ages'], 'et ses tranches');

	}

	public function testTotalIsTheBalanceOfTheCollectiveAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty, $eThirdPartyOther] = $this->getThirdParties();
		$date = $this->getSituationDate();

		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 80.00, $eThirdParty, $this->getDateBefore(10));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 35.00, $eThirdPartyOther, $this->getDateBefore(10));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER_ORPHAN, Operation::DEBIT, 12.50, new \thirdParty\ThirdParty(), $this->getDateBefore(10));

		$eOperation = Operation::model()
			->select([
				'debit' => new \Sql('SUM(IF(type = "'.Operation::DEBIT.'", amount, 0))', 'float'),
				'credit' => new \Sql('SUM(IF(type = "'.Operation::CREDIT.'", amount, 0))', 'float'),
			])
			->whereFinancialYear($this->getFinancialYear())
			->whereAccountLabel('LIKE', self::ACCOUNT_CUSTOMER.'%')
			->whereDate('<=', $date)
			->get();

		$rows = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, TRUE);
		$totals = ThirdPartyBalanceLib::getTotals($rows);

		$this->assertEquals(round($eOperation['debit'] - $eOperation['credit'], 2), $totals['balance'], 'le total de l\'onglet est le solde de la classe 411, tous tiers affichés');
		$this->assertEquals($totals['balance'], ThirdPartyBalanceLib::getTotals(ThirdPartyBalanceLib::applyFilters($rows, FALSE))['balance'], 'cacher les tiers soldés ne le change pas');
		$this->assertEquals($totals['balance'], round(array_sum($totals['ages']), 2), 'et l\'ancienneté rend la même somme');
		$this->assertEquals(round($totals['balanceDebit'] - $totals['balanceCredit'], 2), $totals['balance'], 'comme les deux colonnes de soldes');

	}

	public function testAgeStartsFromTheDueDateOfTheConnectedStructureOnly(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();
		$date = $this->getSituationDate();

		$eInvoice = $this->createSellingInvoice(200.00);

		$eInvoiceForeign = \selling\Invoice::model()
			->select(['id'])
			->whereStructure('!=', $this->eStructure)
			->sort(['id' => SORT_DESC])
			->get();

		if($this->assertTrue($eInvoiceForeign->notEmpty(), 'la base porte une facture d\'une autre structure, pour le témoin') === FALSE) {
			return;
		}

		// La pièce a 70 jours. Sa facture est payable à 60 jours : le retard est de 10 jours.
		$eOperation = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 200.00, $eThirdParty, $this->getDateBefore(70));
		$key = 'thirdParty-'.$eThirdParty['id'];

		$row = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, TRUE)[$key];
		$this->assertEquals([0.0, 0.0, 0.0, 200.00, 0.0], $row['ages'], 'sans document, le retard part de la date de la pièce : 61 à 90 j');

		// Le témoin d'abord : la même empreinte chez une autre structure, échue depuis bien plus
		// longtemps. Une empreinte n'est propre qu'à sa structure.
		\selling\Invoice::model()
			->whereId($eInvoiceForeign['id'])
			->update(['accountingHash' => $eOperation['hash'], 'dueDate' => $this->getDateBefore(200)]);

		$row = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, TRUE)[$key];
		$this->assertEquals([0.0, 0.0, 0.0, 200.00, 0.0], $row['ages'], 'l\'échéance d\'une facture d\'une autre structure n\'est pas lue');

		\selling\Invoice::model()
			->whereId($eInvoice['id'])
			->update(['accountingHash' => $eOperation['hash'], 'dueDate' => $this->getDateBefore(10)]);

		$row = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, TRUE)[$key];
		$this->assertEquals([0.0, 200.00, 0.0, 0.0, 0.0], $row['ages'], 'avec sa facture, le retard part de l\'échéance : 1 à 30 j');

		\selling\Invoice::model()
			->whereId($eInvoice['id'])
			->update(['dueDate' => date('Y-m-d', strtotime($date.' + 15 day'))]);

		$row = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, TRUE)[$key];
		$this->assertEquals([200.00, 0.0, 0.0, 0.0, 0.0], $row['ages'], 'une échéance à venir : non échu');

	}

	public function testAgeStartsFromTheDueDateOfAnElectronicInvoice(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[, $eThirdParty] = $this->getThirdParties();
		$date = $this->getSituationDate();

		$eInvoicing = $this->createInvoicingReconciled(300.00, 300.00, -300.00)['invoicing'];

		$eOperation = $this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER, Operation::CREDIT, 300.00, $eThirdParty, $this->getDateBefore(70));

		\invoicing\Invoicing::model()
			->whereId($eInvoicing['id'])
			->update(['accountingHash' => $eOperation['hash'], 'paymentDueDate' => $this->getDateBefore(40)]);

		$row = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::SUPPLIER, $date, TRUE)['thirdParty-'.$eThirdParty['id']];
		$this->assertEquals([0.0, 0.0, 300.00, 0.0, 0.0], $row['ages'], 'la facture d\'achat reçue donne son échéance : 31 à 60 j, en positif côté fournisseurs');

	}

	public function testCustomersAreReadForTheConnectedStructureOnly(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty, $eThirdPartyOther] = $this->getThirdParties();

		$eCustomer = $this->getCustomer();

		$eCustomerForeign = \selling\Customer::model()
			->select(['id'])
			->whereStructure('!=', $this->eStructure)
			->sort(['id' => SORT_DESC])
			->get();

		if($this->assertTrue($eCustomerForeign->notEmpty(), 'la base porte un client d\'une autre structure, pour le témoin') === FALSE) {
			return;
		}

		// Un id de tiers n'est unique que dans sa structure : le client d'une autre structure qui porte
		// le même numéro n'est pas celui de ce tiers.
		\selling\Customer::model()->whereId($eCustomer['id'])->update(['thirdParty' => $eThirdParty['id']]);
		\selling\Customer::model()->whereId($eCustomerForeign['id'])->update(['thirdParty' => $eThirdPartyOther['id']]);

		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 10.00, $eThirdParty, $this->getDateBefore(10));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 10.00, $eThirdPartyOther, $this->getDateBefore(10));

		$rows = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $this->getSituationDate(), FALSE);
		$cCustomer = ThirdPartyBalanceLib::getCustomers($rows);

		$this->assertEquals($eCustomer['id'], $cCustomer[$eThirdParty['id']]['id'], 'le tiers mène à son client de vente');
		$this->assertTrue(
			$cCustomer->offsetExists($eThirdPartyOther['id']) === FALSE or $cCustomer[$eThirdPartyOther['id']]['id'] !== $eCustomerForeign['id'],
			'jamais au client d\'une autre structure qui porte le même numéro de tiers'
		);

	}

	public function testOperationsOfAThirdPartyAreWhatItsRowAdds(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty, $eThirdPartyNeighbour] = $this->getThirdParties();
		$date = $this->getSituationDate();

		$this->setAccountNumber($eThirdParty, 'customerAccountNumber', self::LABEL_CUSTOMER_NUMBERED);

		// Deux comptes pour un même tiers : l'un par le tiers de la ligne, l'autre par le numéro de
		// compte de sa fiche. Un voisin écrit sur le premier compte, et un compte sans fiche à côté.
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 120.00, $eThirdParty, $this->getDateBefore(20));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 20.00, $eThirdParty, $this->getDateBefore(10));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER_NUMBERED, Operation::DEBIT, 50.00, new \thirdParty\ThirdParty(), $this->getDateBefore(15));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 999.00, $eThirdPartyNeighbour, $this->getDateBefore(12));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER_ORPHAN, Operation::DEBIT, 70.00, new \thirdParty\ThirdParty(), $this->getDateBefore(5));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 5.00, $eThirdParty, date('Y-m-d', strtotime($date.' + 1 day')));

		$rows = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, FALSE);
		$row = $rows['thirdParty-'.$eThirdParty['id']];

		$book = ThirdPartyBalanceLib::getOperations($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $row, $date, FALSE);

		$this->assertEquals([self::LABEL_CUSTOMER, self::LABEL_CUSTOMER_NUMBERED], array_keys($book['accounts']), 'ses deux comptes, rangés');
		$this->assertEquals(3, $book['count'], 'trois écritures : ni celle du voisin, ni celle du compte sans fiche, ni celle du lendemain');
		$this->assertEquals([$row['debit'], $row['credit'], $row['balance']], [$book['debit'], $book['credit'], $book['balance']], 'les totaux sont ceux de sa ligne : '.$book['debit'].' / '.$book['credit'].' / '.$book['balance']);
		$this->assertEquals([150.00, 0.0], [$book['balanceDebit'], $book['balanceCredit']], 'le solde se range au débit');

		$lines = $book['accounts'][self::LABEL_CUSTOMER]['lines'];

		$this->assertEquals([[120.00, NULL, 120.00, 120.00], [NULL, 20.00, -20.00, 100.00]], array_map(fn(array $line) => [$line['debit'], $line['credit'], $line['amount'], $line['balance']], $lines), 'chaque écriture dans sa colonne, par date, et le solde progressif du compte');
		$this->assertEquals(50.00, $book['accounts'][self::LABEL_CUSTOMER_NUMBERED]['lines'][0]['balance'], 'le solde progressif repart à chaque compte');
		$this->assertTrue($lines[0]['eSale']->empty() and $lines[0]['eInvoice']->empty() and $lines[0]['eInvoicing']->empty() and $lines[0]['dueDate'] === NULL, 'une écriture saisie à la main n\'a ni document ni échéance');

		// Le compte sans fiche se lit aussi, par son numéro.
		$bookOrphan = ThirdPartyBalanceLib::getOperations($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $rows['account-'.self::LABEL_CUSTOMER_ORPHAN], $date, FALSE);
		$this->assertEquals([1, 70.00], [$bookOrphan['count'], $bookOrphan['balance']], 'le compte sans fiche porte sa seule écriture');

		// Côté fournisseurs, ce qui augmente la dette est positif.
		$this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER, Operation::CREDIT, 300.00, $eThirdParty, $this->getDateBefore(10));
		$this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER, Operation::DEBIT, 100.00, $eThirdParty, $this->getDateBefore(5));

		$rowSupplier = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::SUPPLIER, $date, FALSE)['thirdParty-'.$eThirdParty['id']];
		$bookSupplier = ThirdPartyBalanceLib::getOperations($this->getFinancialYear(), ThirdPartyBalanceLib::SUPPLIER, $rowSupplier, $date, FALSE);

		$this->assertEquals([[300.00, 300.00], [-100.00, 200.00]], array_map(fn(array $line) => [$line['amount'], $line['balance']], $bookSupplier['accounts'][self::LABEL_SUPPLIER]['lines']), 'la facture du fournisseur pèse en positif, son règlement en négatif');
		$this->assertEquals([0.0, 200.00, 200.00], [$bookSupplier['balanceDebit'], $bookSupplier['balanceCredit'], $bookSupplier['balance']], 'et le solde se range au crédit');

	}

	/**
	 * Le grand livre des tiers lit tout le côté en une fois : chaque tiers doit y trouver exactement le
	 * livre que sa vue lui donne, voisin, compte sans fiche et second compte compris. Un tiers tout
	 * lettré garde un livre vide, qui dit qu'il reste des écritures lettrées à montrer.
	 */
	public function testBooksAreTheBookOfEachThirdParty(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty, $eThirdPartyNeighbour] = $this->getThirdParties();
		$date = $this->getSituationDate();

		$this->setAccountNumber($eThirdParty, 'customerAccountNumber', self::LABEL_CUSTOMER_NUMBERED);

		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 120.00, $eThirdParty, $this->getDateBefore(20));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 20.00, $eThirdParty, $this->getDateBefore(10));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER_NUMBERED, Operation::DEBIT, 50.00, new \thirdParty\ThirdParty(), $this->getDateBefore(15));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER_ORPHAN, Operation::DEBIT, 70.00, new \thirdParty\ThirdParty(), $this->getDateBefore(5));

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 300.00, $eThirdPartyNeighbour, $this->getDateBefore(30));
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 300.00, $eThirdPartyNeighbour, $this->getDateBefore(25));

		$this->assertEquals(1, count(LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationInvoice['hash'], $eOperationPayment['hash']])), 'le voisin est tout lettré');

		$rows = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, FALSE);
		$keys = ['thirdParty-'.$eThirdParty['id'], 'thirdParty-'.$eThirdPartyNeighbour['id'], 'account-'.self::LABEL_CUSTOMER_ORPHAN];

		foreach([FALSE, TRUE] as $withLettered) {

			$books = ThirdPartyBalanceLib::getBooks($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $rows, $date, $withLettered);

			$this->assertEquals(array_keys($rows), array_keys($books), 'un livre par tiers, dans l\'ordre de la liste');

			foreach($keys as $key) {

				$book = ThirdPartyBalanceLib::getOperations($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $rows[$key], $date, $withLettered);

				$this->assertEquals($this->describeBook($book), $this->describeBook($books[$key]), $key.($withLettered ? ', avec' : ', sans').' les écritures lettrées : le livre de sa vue');

			}

		}

		$books = ThirdPartyBalanceLib::getBooks($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $rows, $date, FALSE);
		$bookNeighbour = $books['thirdParty-'.$eThirdPartyNeighbour['id']];

		$this->assertEquals([0, TRUE], [$bookNeighbour['count'], $bookNeighbour['hasLettered']], 'le voisin tout lettré garde un livre vide, qui dit qu\'il reste de quoi montrer');

		$books = array_intersect_key($books, array_flip($keys));
		$totals = ThirdPartyBalanceLib::getBooksTotals(ThirdPartyBalanceLib::CUSTOMER, $books);

		$this->assertEquals(
			['debit' => 240.00, 'credit' => 20.00, 'balanceDebit' => 220.00, 'balanceCredit' => 0.0, 'balance' => 220.00],
			$totals,
			'le pied additionne les livres affichés'
		);

		$totalsSupplier = ThirdPartyBalanceLib::getBooksTotals(ThirdPartyBalanceLib::SUPPLIER, $books);

		$this->assertEquals([220.00, 0.0, -220.00], [$totalsSupplier['balanceDebit'], $totalsSupplier['balanceCredit'], $totalsSupplier['balance']], 'côté fournisseurs, le même débit se lit en solde négatif');

	}

	/**
	 * Le grand livre des tiers à l'écran : un bloc par tiers dont le nom mène à sa vue, sans les cases
	 * du lettrage. Il se range sous le grand livre : son titre porte les pages voisines du grand livre,
	 * pas celles des balances, et les sous-onglets des balances ne le proposent pas.
	 */
	public function testBookTabShowsEveryThirdPartyWithoutLettering(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();
		$date = $this->getSituationDate();

		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 640.00, $eThirdParty, $this->getDateBefore(10));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER_ORPHAN, Operation::DEBIT, 70.00, new \thirdParty\ThirdParty(), $this->getDateBefore(5));

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		$eStructure['eFinancialYear'] = $this->getFinancialYear();

		$rows = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, FALSE);
		$books = ThirdPartyBalanceLib::getBooks($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $rows, $date, FALSE);
		$books = array_filter($books, fn(array $book) => $book['count'] > 0);

		$html = new ThirdPartyBalanceUi()->getList($eStructure, ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_BOOK, $date, [], $rows, $books, ThirdPartyBalanceLib::getBooksTotals(ThirdPartyBalanceLib::CUSTOMER, $books), []);

		$this->assertTrue(str_contains($html, 'thirdParty=thirdParty-'.$eThirdParty['id'].'"'), 'le nom du tiers mène à sa vue');
		$this->assertEquals([0, 0], [substr_count($html, 'name="batch[]"'), substr_count($html, ':doLetter')], 'ni case ni barre : le lettrage se fait tiers par tiers');

		$empty = new ThirdPartyBalanceUi()->getList($eStructure, ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_BOOK, $date, [], $rows, [], ThirdPartyBalanceLib::getBooksTotals(ThirdPartyBalanceLib::CUSTOMER, []), []);

		$this->assertTrue(str_contains($empty, 'lettered=1'), 'tout lettré, l\'écran mène aux écritures lettrées');

		$title = new ThirdPartyBalanceUi()->getTitle($eStructure, ThirdPartyBalanceLib::SUPPLIER, ThirdPartyBalanceLib::VIEW_BOOK, [], TRUE);

		$this->assertTrue(str_contains($title, '/grand-livre"'), 'ses pages voisines mènent au grand livre général');
		$this->assertFalse(str_contains($title, '/balance"'), 'les pages des balances n\'y sont pas');

		$tabs = new ThirdPartyBalanceUi()->getTabs($eStructure, ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_BALANCE, []);

		$this->assertFalse(str_contains($tabs, 'view=book'), 'les sous-onglets des balances ne mènent pas au grand livre');

	}

	/** Le titre des PDF : le côté d'abord, la date quand ce n'est pas la fin de l'exercice, « provisoire » tant qu'il est ouvert. */
	public function testPdfTitleSaysTheSideFirst(): void {

		$eFinancialYear = new \financialYear\FinancialYear([
			'startDate' => '2025-01-01',
			'endDate' => '2025-12-31',
			'closeDate' => '2026-03-31',
			'status' => \financialYear\FinancialYear::CLOSE,
		]);

		$title = fn(string $side, string $view, string $date, bool $withLettered, array $row = []) => ThirdPartyBalanceUi::getPdfTitle($eFinancialYear, $side, $view, $date, $withLettered, $row);

		$this->assertEquals('Balance des clients', $title(ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_BALANCE, '2025-12-31', FALSE), 'à la fin de l\'exercice, sans date');
		$this->assertEquals('Balance âgée des fournisseurs au 30/06/2025', $title(ThirdPartyBalanceLib::SUPPLIER, ThirdPartyBalanceLib::VIEW_AGED, '2025-06-30', FALSE), 'avant, avec la date');
		$this->assertEquals('Grand-livre des clients, écritures non lettrées au 31/12/2025', $title(ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_BOOK, '2025-12-31', FALSE), 'sans les écritures lettrées, toujours avec la date');
		$this->assertEquals('Grand-livre des clients', $title(ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_BOOK, '2025-12-31', TRUE), 'avec elles, comme une balance');
		$this->assertEquals('Grand-livre du tiers Épicerie, écritures non lettrées au 31/12/2025', $title(ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_BOOK, '2025-12-31', FALSE, ['name' => 'Épicerie', 'accounts' => ['411']]), 'un tiers se nomme');
		$this->assertEquals('Grand-livre du compte 411', $title(ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_BOOK, '2025-12-31', TRUE, ['name' => NULL, 'accounts' => ['411']]), 'un compte sans fiche par son numéro');

		$eFinancialYear['status'] = \financialYear\FinancialYear::OPEN;

		$this->assertEquals('Balance provisoire des clients', $title(ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_BALANCE, '2025-12-31', FALSE), 'provisoire tant que l\'exercice est ouvert');

	}

	public function testLetteredOperationsHideWithoutChangingTheBalance(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();
		$date = $this->getSituationDate();

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 100.00, $eThirdParty, $this->getDateBefore(60));
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 100.00, $eThirdParty, $this->getDateBefore(20));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 40.00, $eThirdParty, $this->getDateBefore(10));

		$key = 'thirdParty-'.$eThirdParty['id'];
		$getBook = function(string $date, bool $withLettered) use($key): array {
			$row = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, FALSE)[$key];
			return ThirdPartyBalanceLib::getOperations($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $row, $date, $withLettered);
		};

		$this->assertEquals([3, FALSE], [$getBook($date, FALSE)['count'], $getBook($date, FALSE)['hasLettered']], 'sans lettre, les trois écritures sont ouvertes et rien n\'est à proposer');

		$this->assertEquals(1, count(LetteringLib::letterSettled($this->getFinancialYear(), [$eOperationInvoice['hash'], $eOperationPayment['hash']])), 'la créance et son règlement se lettrent');

		$book = $getBook($date, FALSE);
		$this->assertEquals([1, TRUE, 40.00], [$book['count'], $book['hasLettered'], $book['balance']], 'lettrées, elles s\'effacent : il reste l\'écriture ouverte, et de quoi proposer les autres');

		$bookAll = $getBook($date, TRUE);
		$letters = array_map(fn(array $line) => $line['lettering'], $bookAll['accounts'][self::LABEL_CUSTOMER]['lines']);

		$this->assertEquals([3, 40.00], [$bookAll['count'], $bookAll['balance']], 'affichées, elles ne changent pas le solde');
		$this->assertTrue($letters[0] !== NULL and $letters[0] === $letters[1] and $letters[2] === NULL, 'la créance et son règlement portent la même lettre, l\'écriture ouverte aucune : '.json_encode($letters));

		// Arrêtée avant la date de la lettre, la situation ne la connaît pas encore. Le lettrage date la
		// lettre du règlement : elle est repoussée au jour de la situation, pour que la veille porte les
		// trois écritures sans la lettre.
		Operation::model()
			->whereId('IN', [$eOperationInvoice['id'], $eOperationPayment['id']])
			->update(['letteredAt' => $date]);

		$before = $this->getDateBefore(1);
		$bookBefore = $getBook($before, FALSE);

		$this->assertEquals([3, FALSE], [$bookBefore['count'], $bookBefore['hasLettered']], 'à une date d\'avant la lettre, les trois écritures sont ouvertes');
		$this->assertEquals([NULL, NULL, NULL], array_map(fn(array $line) => $line['lettering'], $bookBefore['accounts'][self::LABEL_CUSTOMER]['lines']), 'et aucune ne montre de lettre');

	}

	public function testDocumentOfAnOperationIsReadForTheConnectedStructureOnly(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty, $eThirdPartySupplier] = $this->getThirdParties();
		$date = $this->getSituationDate();

		$eInvoice = $this->createSellingInvoice(200.00);
		$eInvoiceForeign = \selling\Invoice::model()->select(['id'])->whereStructure('!=', $this->eStructure)->sort(['id' => SORT_DESC])->get();
		$eSale = $this->createSaleForExport(80.00, $this->getDateBefore(20), withPayment: FALSE);
		$eSaleForeign = \selling\Sale::model()->select(['id'])->whereStructure('!=', $this->eStructure)->whereAccountingHash(NULL)->sort(['id' => SORT_DESC])->get();
		$eInvoicing = $this->createInvoicingReconciled(300.00, 300.00, -300.00)['invoicing'];

		if($this->assertTrue($eInvoiceForeign->notEmpty() and $eSaleForeign->notEmpty(), 'la base porte une facture et une vente d\'une autre structure, pour les témoins') === FALSE) {
			return;
		}

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 200.00, $eThirdParty, $this->getDateBefore(30));
		$eOperationSale = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 80.00, $eThirdParty, $this->getDateBefore(20));
		$eOperationInvoicing = $this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER, Operation::CREDIT, 300.00, $eThirdPartySupplier, $this->getDateBefore(25));

		$getLines = function(string $side, \thirdParty\ThirdParty $eThirdParty, string $accountLabel) use($date): array {
			$row = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), $side, $date, FALSE)['thirdParty-'.$eThirdParty['id']];
			return ThirdPartyBalanceLib::getOperations($this->getFinancialYear(), $side, $row, $date, FALSE)['accounts'][$accountLabel]['lines'];
		};

		// Les témoins d'abord : la même empreinte chez une autre structure ne désigne rien ici.
		\selling\Invoice::model()->whereId($eInvoiceForeign['id'])->update(['accountingHash' => $eOperationInvoice['hash'], 'dueDate' => $this->getDateBefore(200)]);
		\selling\Sale::model()->whereId($eSaleForeign['id'])->update(['accountingHash' => $eOperationSale['hash']]);

		[$lineInvoice, $lineSale] = $getLines(ThirdPartyBalanceLib::CUSTOMER, $eThirdParty, self::LABEL_CUSTOMER);

		$this->assertTrue($lineInvoice['eInvoice']->empty() and $lineInvoice['dueDate'] === NULL, 'la facture d\'une autre structure n\'est pas lue');
		$this->assertTrue($lineSale['eSale']->empty(), 'ni sa vente');

		\selling\Invoice::model()->whereId($eInvoice['id'])->update(['accountingHash' => $eOperationInvoice['hash'], 'dueDate' => $this->getDateBefore(1)]);
		\selling\Sale::model()->whereId($eSale['id'])->update(['accountingHash' => $eOperationSale['hash']]);
		\invoicing\Invoicing::model()->whereId($eInvoicing['id'])->update(['accountingHash' => $eOperationInvoicing['hash'], 'paymentDueDate' => $this->getDateBefore(2)]);

		[$lineInvoice, $lineSale] = $getLines(ThirdPartyBalanceLib::CUSTOMER, $eThirdParty, self::LABEL_CUSTOMER);

		$this->assertEquals([$eInvoice['id'], $this->getDateBefore(1)], [$lineInvoice['eInvoice']['id'] ?? NULL, $lineInvoice['dueDate']], 'la pièce retrouve sa facture de vente et son échéance');
		$this->assertTrue($lineInvoice['eSale']->empty() and $lineInvoice['eInvoicing']->empty(), 'et elle seule');
		$this->assertEquals([$eSale['id'], NULL], [$lineSale['eSale']['id'] ?? NULL, $lineSale['dueDate']], 'la pièce d\'une vente retrouve sa vente, qui n\'a pas d\'échéance');

		[$lineInvoicing] = $getLines(ThirdPartyBalanceLib::SUPPLIER, $eThirdPartySupplier, self::LABEL_SUPPLIER);

		$this->assertEquals([$eInvoicing['id'], $this->getDateBefore(2)], [$lineInvoicing['eInvoicing']['id'] ?? NULL, $lineInvoicing['dueDate']], 'la pièce d\'un achat retrouve sa facture électronique et son échéance');

	}

	/**
	 * Un document importé avec son règlement en une seule pièce ne porte pas d'empreinte : son règlement
	 * la porte. La pièce de règlement d'un document importé à l'engagement est dans le même cas. Les
	 * deux remontent à la facture qu'ils soldent, et à son échéance.
	 */
	public function testDocumentIsFoundThroughItsPayment(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();
		$date = $this->getSituationDate();
		$key = 'thirdParty-'.$eThirdParty['id'];

		$ePayment = $this->createInvoiceReconciled(500.00, 200.00, 200.00)['payment'];
		$ePaymentForeign = \payment\Payment::model()->select(['id', 'invoice'])->whereStructure('!=', $this->eStructure)->where('invoice IS NOT NULL')->whereAccountingHash(NULL)->sort(['id' => SORT_DESC])->get();

		if($this->assertTrue($ePaymentForeign->notEmpty(), 'la base porte un règlement de facture d\'une autre structure, pour le témoin') === FALSE) {
			return;
		}

		$eInvoiceOther = $this->createSellingInvoice(200.00);

		// Un règlement partiel de 20 jours, sur une facture échue depuis 40 jours.
		$eOperation = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 200.00, $eThirdParty, $this->getDateBefore(20));

		\selling\Invoice::model()->whereId($ePayment['invoice']['id'])->update(['accountingHash' => NULL, 'dueDate' => $this->getDateBefore(40)]);
		\selling\Invoice::model()->whereId($ePaymentForeign['invoice']['id'])->update(['dueDate' => $this->getDateBefore(200)]);

		$getLine = function() use($eThirdParty, $date, $key): array {
			$row = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, FALSE)[$key];
			return ThirdPartyBalanceLib::getOperations($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $row, $date, FALSE)['accounts'][self::LABEL_CUSTOMER]['lines'][0];
		};
		$getAges = fn(): array => ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $date, TRUE)[$key]['ages'];

		// Le témoin d'abord : la même empreinte sur le règlement d'une autre structure ne désigne rien ici.
		\payment\Payment::model()->whereId($ePaymentForeign['id'])->update(['accountingHash' => $eOperation['hash']]);

		$line = $getLine();

		$this->assertTrue($line['eInvoice']->empty() and $line['dueDate'] === NULL, 'le règlement d\'une autre structure n\'est pas lu');
		$this->assertEquals([0.0, -200.00, 0.0, 0.0, 0.0], $getAges(), 'et le retard part de la date de la pièce : 1 à 30 j');

		\payment\Payment::model()->whereId($ePayment['id'])->update(['accountingHash' => $eOperation['hash']]);

		$line = $getLine();

		$this->assertEquals([$ePayment['invoice']['id'], $this->getDateBefore(40)], [$line['eInvoice']['id'] ?? NULL, $line['dueDate']], 'la pièce retrouve, par son règlement, la facture qu\'il solde et son échéance');
		$this->assertEquals([0.0, 0.0, -200.00, 0.0, 0.0], $getAges(), 'et le règlement se range dans la tranche de sa facture : 31 à 60 j');

		\selling\Invoice::model()->whereId($eInvoiceOther['id'])->update(['accountingHash' => $eOperation['hash'], 'dueDate' => $this->getDateBefore(5)]);

		$line = $getLine();

		$this->assertEquals([$eInvoiceOther['id'], $this->getDateBefore(5)], [$line['eInvoice']['id'] ?? NULL, $line['dueDate']], 'le document qui porte lui-même l\'empreinte passe devant le règlement');

	}

	public function testCashAccountingReadsNothing(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 120.00, $eThirdParty, $this->getDateBefore(10));

		$rows = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $this->getSituationDate(), TRUE);

		$this->assertTrue($rows !== [], 'à l\'engagement, la ligne se lit');

		$row = $rows['thirdParty-'.$eThirdParty['id']];
		$this->assertEquals(1, ThirdPartyBalanceLib::getOperations($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $row, $this->getSituationDate(), FALSE)['count'], 'et son écriture aussi');

		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$this->assertEquals(0, ThirdPartyBalanceLib::getOperations($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $row, $this->getSituationDate(), FALSE)['count'], 'en trésorerie, porte close, aucune écriture de tiers ne se lit');

		$this->assertEquals([], ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $this->getSituationDate(), TRUE), 'en trésorerie, porte close, rien ne se lit');

	}

	/**
	 * La fiche d'un tiers mène à ses comptes de tiers (chantier fiche-tiers-compte, lot 1) : chaque côté
	 * qu'elle offre est un côté où l'écran trouve le tiers sous la même clé, et aucun autre. Chaque pas
	 * se confronte donc à `getByFinancialYear()`, des deux côtés.
	 */
	public function testKeysByThirdPartyAreTheRowsTheScreenFinds(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty, $eThirdPartyOther] = $this->getThirdParties();
		$key = 'thirdParty-'.$eThirdParty['id'];

		if($this->assertDecorPresent($this->getSituationDate() < $this->getFinancialYear()['endDate'], 'la date de l\'écran précède la fin de l\'exercice, de quoi poser une écriture après elle') === FALSE) {
			return;
		}

		$this->setThirdPartyAccountNumbers($eThirdParty, NULL, NULL);

		$this->assertKeys([], $eThirdParty, 'sans écriture, la fiche ne mène à aucun compte');

		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 40.00, $eThirdParty, $this->getFinancialYear()['endDate']);
		$this->assertKeys([], $eThirdParty, 'une écriture après la date de l\'écran ne compte pas encore');

		// Le numéro de la fiche ne reconnaît pas une écriture qui porte un autre tiers.
		$this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER_NUMBERED, Operation::CREDIT, 60.00, $eThirdPartyOther, $this->getDateBefore(10));
		$this->setThirdPartyAccountNumbers($eThirdParty, self::LABEL_SUPPLIER_NUMBERED, NULL);
		$this->assertKeys([], $eThirdParty, 'une écriture sur le numéro de la fiche mais portant un autre tiers reste à cet autre tiers');

		// Ni un numéro de compte client sur une écriture de fournisseur.
		$this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER_NUMBERED, Operation::CREDIT, 90.00, new \thirdParty\ThirdParty(), $this->getDateBefore(10));
		$this->setThirdPartyAccountNumbers($eThirdParty, NULL, self::LABEL_SUPPLIER_NUMBERED);
		$this->assertKeys([], $eThirdParty, 'un numéro de compte client ne reconnaît pas une écriture de fournisseur');

		$this->setThirdPartyAccountNumbers($eThirdParty, self::LABEL_SUPPLIER_NUMBERED, NULL);
		$this->assertKeys([ThirdPartyBalanceLib::SUPPLIER => $key], $eThirdParty, 'une écriture sans tiers sur le numéro fournisseur de la fiche ouvre le compte fournisseur');

		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 120.00, $eThirdParty, $this->getDateBefore(10));
		$this->assertKeys([ThirdPartyBalanceLib::SUPPLIER => $key, ThirdPartyBalanceLib::CUSTOMER => $key], $eThirdParty, 'une écriture qui porte le tiers ouvre le compte client, sans numéro sur la fiche, et les deux suivent l\'ordre de la fiche');

		// L'autre tiers porte l'écriture de fournisseur posée plus haut, et se fait reconnaître côté
		// clients par le seul numéro de sa fiche.
		$keyOther = 'thirdParty-'.$eThirdPartyOther['id'];
		$this->setThirdPartyAccountNumbers($eThirdPartyOther, NULL, self::LABEL_CUSTOMER_NUMBERED);
		$this->assertKeys([ThirdPartyBalanceLib::SUPPLIER => $keyOther], $eThirdPartyOther, 'avant toute écriture de client, l\'autre tiers n\'a que son compte fournisseur');

		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER_NUMBERED, Operation::DEBIT, 70.00, new \thirdParty\ThirdParty(), $this->getDateBefore(10));
		$this->assertKeys([ThirdPartyBalanceLib::SUPPLIER => $keyOther, ThirdPartyBalanceLib::CUSTOMER => $keyOther], $eThirdPartyOther, 'une écriture sans tiers sur le numéro client de la fiche ouvre le compte client');

		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->assertEquals([], ThirdPartyBalanceLib::getKeysByThirdParty($this->getFinancialYear(), $eThirdParty), 'en trésorerie, aucun compte de tiers');

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);
		$this->setAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS);
		$this->assertEquals([], ThirdPartyBalanceLib::getKeysByThirdParty($this->getFinancialYear(), $eThirdParty), 'au livre des recettes, aucun compte de tiers');

	}

	/**
	 * La clôture ne retient que ce qui dépasse la dernière tranche (bout 38) : un tiers dont rien n'est
	 * si ancien n'y est pas, un tiers soldé non plus, même si ses lignes ouvertes se rangent dans des
	 * tranches qui s'annulent. Clients puis fournisseurs, et rien porte close.
	 */
	public function testOverdueKeepsWhatPassesTheLastAge(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty, $eThirdPartySupplier] = $this->getThirdParties();
		$date = $this->getSituationDate();

		// Un client : 40 à la borne, 50 au-delà. Un fournisseur : une dette de 30 au-delà et un acompte récent.
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 40.00, $eThirdParty, $this->getDateBefore(90));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 50.00, $eThirdParty, $this->getDateBefore(91));
		$this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER, Operation::CREDIT, 30.00, $eThirdPartySupplier, $this->getDateBefore(91));
		$this->createLine(self::ACCOUNT_SUPPLIER, self::LABEL_SUPPLIER, Operation::DEBIT, 10.00, $eThirdPartySupplier, $this->getDateBefore(5));

		// Un compte sans tiers, soldé par deux lignes ouvertes que leurs dates rangent dans deux tranches
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER_ORPHAN, Operation::DEBIT, 100.00, new \thirdParty\ThirdParty(), $this->getDateBefore(91));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER_ORPHAN, Operation::CREDIT, 100.00, new \thirdParty\ThirdParty(), $this->getDateBefore(20));

		$keys = ['thirdParty-'.$eThirdParty['id'], 'thirdParty-'.$eThirdPartySupplier['id'], 'account-'.self::LABEL_CUSTOMER_ORPHAN];
		$rows = array_filter(ThirdPartyBalanceLib::getOverdue($this->getFinancialYear(), $date), fn(array $row) => in_array($row['key'], $keys, TRUE));

		$this->assertEquals([
			['thirdParty-'.$eThirdParty['id'], ThirdPartyBalanceLib::CUSTOMER, [self::LABEL_CUSTOMER], 90.00, 50.00],
			['thirdParty-'.$eThirdPartySupplier['id'], ThirdPartyBalanceLib::SUPPLIER, [self::LABEL_SUPPLIER], 20.00, 30.00],
		], array_values(array_map(fn(array $row) => [$row['key'], $row['side'], $row['accounts'], $row['balance'], $row['overdue']], $rows)), 'le client pour ses 50 au-delà de la borne, le fournisseur pour ses 30, le compte soldé absent');

		$this->assertEquals(90, ThirdPartyBalanceLib::getOverdueDays(), 'le seuil est la dernière borne de l\'ancienneté');

		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$this->assertEquals([], ThirdPartyBalanceLib::getOverdue($this->getFinancialYear(), $date), 'porte close, rien');

	}

	/**
	 * Arbitrage du 20/09/2026 : les tiers soldés ne se cherchent pas dans l'ancienneté, et
	 * l'ancienneté ne se propose pas tant qu'ils sont affichés. Un client soldé dont ni la facture ni le
	 * règlement n'étaient lettrés s'y lisait 720,00 en retard de plus de 90 jours.
	 */
	public function testSettledThirdPartiesStayOutOfTheAgedView(): void {

		$this->assertTrue(ThirdPartyBalanceLib::acceptSettled(ThirdPartyBalanceLib::VIEW_BALANCE), 'les tiers soldés se demandent dans les soldes');
		$this->assertFalse(ThirdPartyBalanceLib::acceptSettled(ThirdPartyBalanceLib::VIEW_AGED), 'et pas dans l\'ancienneté');

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);

		$tabs = new ThirdPartyBalanceUi()->getTabs($eStructure, ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_BALANCE, []);
		$this->assertTrue(str_contains($tabs, 'view='.ThirdPartyBalanceLib::VIEW_AGED), 'sans tiers soldés, les soldes mènent à l\'ancienneté');

		$tabs = new ThirdPartyBalanceUi()->getTabs($eStructure, ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_BALANCE, ['date' => '2026-08-31']);
		$this->assertTrue(str_contains($tabs, 'view='.ThirdPartyBalanceLib::VIEW_AGED), 'une date d\'arrêté ne retire pas l\'ancienneté');

		$tabs = new ThirdPartyBalanceUi()->getTabs($eStructure, ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_BALANCE, ['settled' => '1']);
		$this->assertFalse(str_contains($tabs, 'view='.ThirdPartyBalanceLib::VIEW_AGED), 'tiers soldés affichés, l\'ancienneté ne se propose plus');
		$this->assertTrue(str_contains($tabs, 'side='.ThirdPartyBalanceLib::SUPPLIER), 'les onglets des deux côtés restent');

		$empty = new ThirdPartyBalanceUi()->getList($eStructure, ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_AGED, '2026-09-20', [], ['x' => []], [], [], []);
		$this->assertTrue(str_contains($empty, 'settled=1'), 'l\'ancienneté sans personne à relancer propose les tiers soldés');
		$this->assertFalse(str_contains($empty, 'view='.ThirdPartyBalanceLib::VIEW_AGED), 'et le geste mène aux soldes, où ils se lisent');

	}

	/**
	 * Le lettrage manuel (bout 22) : une facture, son avoir et son règlement cochés dans la vue du
	 * tiers reçoivent la lettre suivante de l'exercice, datée de la dernière écriture, et l'écriture
	 * laissée de côté reste ouverte. Le geste laisse sa trace.
	 */
	public function testManualLetteringLettersASettledSelection(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 1850.00, $eThirdParty, $this->getDateBefore(60));
		$eOperationCreditNote = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 250.00, $eThirdParty, $this->getDateBefore(45));
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 1600.00, $eThirdParty, $this->getDateBefore(30));
		$eOperationOpen = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 640.00, $eThirdParty, $this->getDateBefore(10));

		$ids = [$eOperationInvoice['id'], $eOperationCreditNote['id'], $eOperationPayment['id']];
		$expected = LetteringLib::getNext($this->getFinancialYear());

		$fw = new \FailWatch();
		$lettering = $this->letter($eThirdParty, $ids);

		$this->assertTrue($fw->ok(), 'une sélection soldée se lettre sans refus : '.$fw);
		$this->assertEquals($expected, $lettering, 'sous la lettre suivante de l\'exercice');

		foreach($ids as $id) {
			$eOperation = OperationLib::getById($id);
			$this->assertEquals([$lettering, $this->getDateBefore(30)], [$eOperation['lettering'], $eOperation['letteredAt']], 'chaque écriture cochée porte la lettre, datée de la dernière d\'entre elles');
		}

		$this->assertEquals(NULL, OperationLib::getById($eOperationOpen['id'])['lettering'], 'l\'écriture laissée de côté reste ouverte');

		$eLog = \securing\Log::model()
			->select(['event', 'data'])
			->whereEvent('IN', [\securing\LogSetting::EVENT_OPERATION_LETTER, \securing\LogSetting::EVENT_OPERATION_UNLETTER])
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals([\securing\LogSetting::EVENT_OPERATION_LETTER, $lettering, 3], [$eLog['event'], $eLog['data']['lettering'], $eLog['data']['nOperation']], 'le lettrage laisse sa trace, avec sa lettre et le nombre d\'écritures');

		$book = $this->getBook($eThirdParty, TRUE);
		$this->assertEquals(['count' => 3, 'letteredAt' => $this->getDateBefore(30)], $book['letterings'][$lettering], 'la vue du tiers dit le nombre d\'écritures de la lettre et sa date');
		$this->assertEquals(640.00, $book['balance'], 'et son solde n\'a pas bougé');

		$this->assertEquals(LetteringLib::increment($lettering), LetteringLib::getNext($this->getFinancialYear()), 'le lettrage suivant prendra la lettre d\'après');

	}

	/** Chaque refus porte son nom, et aucun n'écrit : ce que l'écran grise, l'action le refuse aussi. */
	public function testManualLetteringRefusesWhatTheScreenGreysOut(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty, $eThirdPartyOther] = $this->getThirdParties();

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 640.00, $eThirdParty, $this->getDateBefore(40));
		$eOperationOtherAccount = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER_NUMBERED, Operation::CREDIT, 640.00, $eThirdParty, $this->getDateBefore(15));
		$eOperationOtherThirdParty = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 640.00, $eThirdPartyOther, $this->getDateBefore(15));

		$cases = [
			'Operation::lettering.alone' => [$eOperationInvoice['id']],
			'Operation::lettering.accounts' => [$eOperationInvoice['id'], $eOperationOtherAccount['id']],
			'Operation::lettering.scope' => [$eOperationInvoice['id'], $eOperationOtherThirdParty['id']],
		];

		foreach($cases as $fail => $ids) {

			$fw = new \FailWatch();
			$lettering = $this->letter($eThirdParty, $ids);

			$this->assertEquals([TRUE, NULL], [$fw->has($fail), $lettering], $fail.' : le refus est le bon et aucune lettre ne revient : '.$fw);

		}

		// Le témoin : les deux écritures de deux comptes se soldent, c'est bien le compte qui les refuse.
		$this->assertEquals(0.0, $eOperationInvoice['amount'] - $eOperationOtherAccount['amount'], 'le cas des deux comptes était soldé');

		// Une écriture déjà lettrée ne se relettre pas : elle n'est plus une écriture ouverte du tiers.
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 640.00, $eThirdParty, $this->getDateBefore(5));
		$lettering = $this->letter($eThirdParty, [$eOperationInvoice['id'], $eOperationPayment['id']]);
		$this->assertTrue($lettering !== NULL, 'la facture et son règlement se lettrent');

		$eOperationDouble = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 640.00, $eThirdParty, $this->getDateBefore(4));

		$fw = new \FailWatch();
		$this->letter($eThirdParty, [$eOperationInvoice['id'], $eOperationDouble['id']]);

		$this->assertTrue($fw->has('Operation::lettering.scope'), 'une écriture déjà lettrée sort du périmètre : '.$fw);

		$this->assertEquals(
			2,
			Operation::model()->whereFinancialYear($this->getFinancialYear())->whereAccountLabel('LIKE', '411TPBA%')->whereLettering('!=', NULL)->count(),
			'après tous ces refus, seules la facture et son règlement portent une lettre'
		);

	}

	/**
	 * Le lettrage partiel (arbitré le 04/10/2026) : un écart laisse le groupe en minuscules, sans date,
	 * ses écritures restent ouvertes et cochables ; le même groupe recoché ne change rien, un groupe
	 * amputé est refusé, et le règlement qui le complète le passe en majuscules sous la même lettre.
	 */
	public function testManualLetteringLeavesAGapPartial(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 640.00, $eThirdParty, $this->getDateBefore(40));
		$eOperationDeposit = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 200.00, $eThirdParty, $this->getDateBefore(20));

		$expected = strtolower(LetteringLib::getNext($this->getFinancialYear()));

		$fw = new \FailWatch();
		$lettering = $this->letter($eThirdParty, [$eOperationInvoice['id'], $eOperationDeposit['id']]);

		$this->assertTrue($fw->ok(), 'un écart se lettre sans refus : '.$fw);
		$this->assertEquals([$expected, TRUE], [$lettering, LetteringLib::isPartial($lettering)], 'sous la lettre suivante de l\'exercice, en minuscules');

		foreach([$eOperationInvoice, $eOperationDeposit] as $eOperation) {
			$eOperation = OperationLib::getById($eOperation['id']);
			$this->assertEquals([$lettering, NULL], [$eOperation['lettering'], $eOperation['letteredAt']], 'chaque écriture porte la lettre partielle, sans date de lettrage');
		}

		$book = $this->getBook($eThirdParty, FALSE);

		$this->assertEquals([2, TRUE, 440.00], [$book['count'], $book['hasPartial'], $book['balance']], 'les deux écritures restent ouvertes dans la vue du tiers, et son solde n\'a pas bougé');
		$this->assertEquals(['count' => 2, 'letteredAt' => NULL, 'due' => 440.00], $book['letterings'][$lettering], 'la lettre partielle dit ce qui reste à régler');
		$this->assertEquals(440.00, $this->getRow($eThirdParty)['balance'], 'le solde de la liste aussi');

		$this->assertEquals(
			LetteringLib::increment(strtoupper($lettering)),
			LetteringLib::getNext($this->getFinancialYear()),
			'la suite des lettres ignore la casse : la lettre partielle est prise'
		);

		$fw = new \FailWatch();
		$this->assertEquals(NULL, $this->letter($eThirdParty, [$eOperationInvoice['id'], $eOperationDeposit['id']]), 'le même groupe recoché ne change rien');
		$this->assertTrue($fw->has('Operation::lettering.unchanged'), 'et le refus le dit : '.$fw);

		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 440.00, $eThirdParty, $this->getDateBefore(5));

		$fw = new \FailWatch();
		$this->assertEquals(NULL, $this->letter($eThirdParty, [$eOperationInvoice['id'], $eOperationPayment['id']]), 'un groupe partiel ne se coche pas sans toutes ses écritures');
		$this->assertTrue($fw->has('Operation::lettering.scope'), 'le refus est celui du périmètre : '.$fw);
		$this->assertEquals($lettering, OperationLib::getById($eOperationDeposit['id'])['lettering'], 'l\'acompte garde sa lettre partielle');

		$fw = new \FailWatch();
		$letteringSettled = $this->letter($eThirdParty, [$eOperationInvoice['id'], $eOperationDeposit['id'], $eOperationPayment['id']]);

		$this->assertTrue($fw->ok(), 'le groupe complété se lettre sans refus : '.$fw);
		$this->assertEquals(strtoupper($lettering), $letteringSettled, 'sous la même lettre, en majuscules');

		foreach([$eOperationInvoice, $eOperationDeposit, $eOperationPayment] as $eOperation) {
			$eOperation = OperationLib::getById($eOperation['id']);
			$this->assertEquals([$letteringSettled, $this->getDateBefore(5)], [$eOperation['lettering'], $eOperation['letteredAt']], 'chaque écriture porte la lettre soldée, datée du règlement qui solde');
		}

		$this->assertEquals([0, FALSE], [$this->getBook($eThirdParty, FALSE)['count'], $this->getBook($eThirdParty, FALSE)['hasPartial']], 'plus rien d\'ouvert chez le tiers');

	}

	/** Deux groupes partiels cochés ensemble se fondent sous la lettre du plus ancien. */
	public function testManualLetteringMergesPartialGroups(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		$cOperationFirst = new \Collection([
			$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 300.00, $eThirdParty, $this->getDateBefore(50)),
			$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 100.00, $eThirdParty, $this->getDateBefore(40)),
		]);
		$cOperationSecond = new \Collection([
			$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 200.00, $eThirdParty, $this->getDateBefore(30)),
			$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 50.00, $eThirdParty, $this->getDateBefore(20)),
		]);

		$letteringFirst = $this->letter($eThirdParty, $cOperationFirst->getIds());
		$letteringSecond = $this->letter($eThirdParty, $cOperationSecond->getIds());

		$this->assertEquals(LetteringLib::increment(strtoupper($letteringFirst)), strtoupper($letteringSecond), 'le témoin : deux groupes partiels, deux lettres qui se suivent');

		$ids = array_merge($cOperationSecond->getIds(), $cOperationFirst->getIds());

		$fw = new \FailWatch();
		$lettering = $this->letter($eThirdParty, $ids);

		$this->assertTrue($fw->ok(), 'les deux groupes se lettrent ensemble sans refus : '.$fw);
		$this->assertEquals($letteringFirst, $lettering, 'sous la lettre du plus ancien, toujours partielle');

		foreach($ids as $id) {
			$eOperation = OperationLib::getById($id);
			$this->assertEquals([$letteringFirst, NULL], [$eOperation['lettering'], $eOperation['letteredAt']], 'chaque écriture prend la lettre du plus ancien, sans date');
		}

		$this->assertEquals(['count' => 4, 'letteredAt' => NULL, 'due' => 350.00], $this->getBook($eThirdParty, FALSE)['letterings'][$letteringFirst], 'un seul groupe partiel, qui dit ce qui reste dû sur les deux factures');

	}

	/**
	 * Le trop-perçu (décidé le 04/10/2026) : le règlement qui dépasse est coupé dans sa
	 * pièce, la part qui solde la facture prend la lettre, le reste demeure ouvert sans lettre. Sur
	 * une pièce numérotée, qui ne se coupe pas, le groupe reste partiel.
	 */
	public function testManualLetteringSplitsAnOverpayment(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 440.00, $eThirdParty, $this->getDateBefore(40));
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 500.00, $eThirdParty, $this->getDateBefore(20));

		$fw = new \FailWatch();
		$lettering = $this->letter($eThirdParty, [$eOperationInvoice['id'], $eOperationPayment['id']]);

		$this->assertTrue($fw->ok(), 'un trop-perçu se lettre sans refus : '.$fw);
		$this->assertFalse(LetteringLib::isPartial($lettering), 'en majuscules : la facture est réglée');

		$cOperationPiece = Operation::model()
			->select(['id', 'amount', 'type', 'document', 'thirdParty', 'lettering', 'letteredAt'])
			->whereHash($eOperationPayment['hash'])
			->sort(['id' => SORT_ASC])
			->getCollection();

		$this->assertEquals(2, $cOperationPiece->count(), 'la pièce du règlement porte deux lignes de tiers');

		[$eOperationKept, $eOperationExcess] = array_values($cOperationPiece->getArrayCopy());

		$this->assertEquals([$eOperationPayment['id'], 440.00, $lettering, $this->getDateBefore(20)], [$eOperationKept['id'], $eOperationKept['amount'], $eOperationKept['lettering'], $eOperationKept['letteredAt']], 'la ligne d\'origine garde la part qui solde la facture, et la lettre');
		$this->assertEquals([60.00, Operation::CREDIT, NULL, NULL], [$eOperationExcess['amount'], $eOperationExcess['type'], $eOperationExcess['lettering'], $eOperationExcess['letteredAt']], 'la ligne neuve porte le trop-perçu, ouverte');
		$this->assertEquals([$eOperationPayment['document'], $eThirdParty['id']], [$eOperationExcess['document'], $eOperationExcess['thirdParty']['id']], 'dans la même pièce, chez le même tiers');

		$book = $this->getBook($eThirdParty, FALSE);
		$this->assertEquals([1, -60.00], [$book['count'], $book['balance']], 'chez le tiers, il reste le trop-perçu');

		// Une pièce numérotée ne se coupe pas : elle recevrait un autre numéro d'écriture.
		$eOperationInvoiceNumbered = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 100.00, $eThirdParty, $this->getDateBefore(15));
		$eOperationPaymentNumbered = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 130.00, $eThirdParty, $this->getDateBefore(10));

		// Pas de build() : le numéro se pose à la validation de l'exercice, qu'aucun geste du décor ne rejoue.
		Operation::model()->whereId($eOperationPaymentNumbered['id'])->update(['number' => 999001]);

		$letteringNumbered = $this->letter($eThirdParty, [$eOperationInvoiceNumbered['id'], $eOperationPaymentNumbered['id']]);

		$this->assertTrue(LetteringLib::isPartial($letteringNumbered), 'sans règlement à couper, le groupe reste partiel');
		$this->assertEquals([130.00, 1], [OperationLib::getById($eOperationPaymentNumbered['id'])['amount'], Operation::model()->whereHash($eOperationPaymentNumbered['hash'])->count()], 'et la pièce numérotée est intacte');
		$this->assertEquals(-30.00, $this->getBook($eThirdParty, FALSE)['letterings'][$letteringNumbered]['due'], 'la vue dit ce qui a été réglé en trop');

		// Pas de build() : on rend la pièce à son état d'avant validation, qu'aucun geste du produit ne rejoue.
		Operation::model()->whereId($eOperationPaymentNumbered['id'])->update(['number' => NULL]);

		$letteringRetried = $this->letter($eThirdParty, [$eOperationInvoiceNumbered['id'], $eOperationPaymentNumbered['id']]);

		$this->assertEquals(strtoupper($letteringNumbered), $letteringRetried, 'le groupe partiel recoché seul se solde dès que la coupe devient possible');
		$this->assertEquals(2, Operation::model()->whereHash($eOperationPaymentNumbered['hash'])->count(), 'par la coupe de son règlement');

		// Un règlement égal au trop-perçu sort entier du groupe, sans coupe.
		$eOperationInvoiceExact = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 200.00, $eThirdParty, $this->getDateBefore(8));
		$eOperationPaymentExact = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 200.00, $eThirdParty, $this->getDateBefore(6));
		$eOperationPaymentExtra = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 50.00, $eThirdParty, $this->getDateBefore(4));

		$letteringExact = $this->letter($eThirdParty, [$eOperationInvoiceExact['id'], $eOperationPaymentExact['id'], $eOperationPaymentExtra['id']]);

		$this->assertFalse(LetteringLib::isPartial($letteringExact), 'la facture et son règlement se soldent');

		$eOperationExtra = OperationLib::getById($eOperationPaymentExtra['id']);

		$this->assertEquals([50.00, NULL, NULL], [$eOperationExtra['amount'], $eOperationExtra['lettering'], $eOperationExtra['letteredAt']], 'le règlement en trop reste ouvert, entier');
		$this->assertEquals(1, Operation::model()->whereHash($eOperationPaymentExtra['hash'])->count(), 'et sa pièce n\'est pas coupée');
		$this->assertEquals($letteringExact, OperationLib::getById($eOperationPaymentExact['id'])['lettering'], 'le règlement égal à la facture porte la lettre');

	}

	/**
	 * Le délettrage manuel retire la lettre de toutes ses écritures, laisse sa trace, et refuse la
	 * lettre d'un autre tiers.
	 */
	public function testManualUnletteringReopensTheWholeLetter(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty, $eThirdPartyOther] = $this->getThirdParties();

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 920.00, $eThirdParty, $this->getDateBefore(40));
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 920.00, $eThirdParty, $this->getDateBefore(20));
		$this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 10.00, $eThirdPartyOther, $this->getDateBefore(20));

		$lettering = $this->letter($eThirdParty, [$eOperationInvoice['id'], $eOperationPayment['id']]);

		$fw = new \FailWatch();
		$this->assertFalse($this->unletter($eThirdPartyOther, $lettering), 'la lettre d\'un autre tiers ne se délettre pas depuis sa vue');
		$this->assertTrue($fw->has('Operation::lettering.scope'), 'et le refus le dit : '.$fw);
		$this->assertEquals($lettering, OperationLib::getById($eOperationInvoice['id'])['lettering'], 'la lettre est intacte');

		$fw = new \FailWatch();
		$this->assertTrue($this->unletter($eThirdParty, $lettering), 'depuis la vue de son tiers, elle se délettre');
		$this->assertTrue($fw->ok(), 'sans refus : '.$fw);

		foreach([$eOperationInvoice, $eOperationPayment] as $eOperation) {
			$eOperation = OperationLib::getById($eOperation['id']);
			$this->assertEquals([NULL, NULL], [$eOperation['lettering'], $eOperation['letteredAt']], 'chaque écriture perd la lettre et sa date');
		}

		$eLog = \securing\Log::model()
			->select(['event', 'data'])
			->whereEvent('IN', [\securing\LogSetting::EVENT_OPERATION_LETTER, \securing\LogSetting::EVENT_OPERATION_UNLETTER])
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals([\securing\LogSetting::EVENT_OPERATION_UNLETTER, $lettering, 2], [$eLog['event'], $eLog['data']['lettering'], $eLog['data']['nOperation']], 'le délettrage laisse sa trace');

		$this->assertEquals(2, $this->getBook($eThirdParty, FALSE)['count'], 'les deux écritures sont de nouveau ouvertes dans la vue du tiers');

	}

	/**
	 * Un à-nouveau repris de la clôture se lettre avec le règlement de l'exercice, montant inchangé, alors que le
	 * formulaire ne le modifie plus (`Operation::acceptUpdate()`) : la lettre ne dit rien du bilan d'ouverture.
	 */
	public function testACarriedOpeningIsLettered(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		foreach([JournalSetting::HASH_LETTER_RETAINED, JournalSetting::HASH_LETTER_FEC_IMPORT] as $hashLetter) {

			$eOperationOpening = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 300.00, $eThirdParty, $this->getFinancialYear()['startDate']);

			Operation::model()
				->whereId($eOperationOpening['id'])
				->update(['hash' => OperationLib::generateHash($hashLetter), 'isOpening' => TRUE]);

			$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 300.00, $eThirdParty, $this->getDateBefore(20));

			$eOperationOpening = OperationLib::getById($eOperationOpening['id']);

			$this->assertFalse($eOperationOpening->acceptUpdate(), 'lettre '.$hashLetter.' : l\'à-nouveau ne se modifie plus');

			$lettering = $this->letter($eThirdParty, [$eOperationOpening['id'], $eOperationPayment['id']]);

			$eOperationOpening = OperationLib::getById($eOperationOpening['id']);

			$this->assertEquals([TRUE, $lettering, 300.00], [$lettering !== NULL, $eOperationOpening['lettering'], $eOperationOpening['amount']], 'lettre '.$hashLetter.' : il se lettre avec son règlement, au même montant');

			$this->assertTrue($this->unletter($eThirdParty, $lettering), 'lettre '.$hashLetter.' : et se délettre');

		}

	}

	/** Exercice clos ou porte close : ni lettre posée, ni lettre retirée. */
	public function testManualLetteringNeedsAWritableAccrualYear(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();
		$eFinancialYear = $this->getFinancialYear();

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 300.00, $eThirdParty, $this->getDateBefore(40));
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 300.00, $eThirdParty, $this->getDateBefore(20));
		$eOperationLettered = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 50.00, $eThirdParty, $this->getDateBefore(40));
		$eOperationLetteredPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 50.00, $eThirdParty, $this->getDateBefore(20));

		$ids = [$eOperationInvoice['id'], $eOperationPayment['id']];
		$lettering = $this->letter($eThirdParty, [$eOperationLettered['id'], $eOperationLetteredPayment['id']]);

		$row = $this->getRow($eThirdParty);
		$cOperationOpen = ThirdPartyBalanceLib::getOpenOperations($eFinancialYear, $row, $ids);
		$cOperationLettered = ThirdPartyBalanceLib::getLetteredOperations($eFinancialYear, $row, $lettering);

		$this->assertEquals([2, 2], [$cOperationOpen->count(), $cOperationLettered->count()], 'le témoin : les deux périmètres se lisent sur l\'exercice ouvert');

		// L'élément de l'exercice est celui que le Lib interroge : l'état clos se pose sur lui.
		$eFinancialYear['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = $this->getSituationDate();

		$fw = new \FailWatch();
		$this->assertEquals(NULL, LetteringLib::letter($eFinancialYear, $cOperationOpen, $ids), 'exercice clos, rien ne se lettre');
		$this->assertTrue($fw->has('Operation::FinancialYear.notUpdatable'), 'et le refus est celui de l\'exercice : '.$fw);

		$fw = new \FailWatch();
		$this->assertFalse(LetteringLib::unletter($eFinancialYear, $cOperationLettered, $lettering), 'exercice clos, rien ne se délettre');
		$this->assertTrue($fw->has('Operation::FinancialYear.notUpdatable'), 'même refus : '.$fw);

		$eFinancialYear['status'] = \financialYear\FinancialYear::OPEN;
		$eFinancialYear['closeDate'] = NULL;

		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$fw = new \FailWatch();
		$this->assertEquals(NULL, LetteringLib::letter($eFinancialYear, $cOperationOpen, $ids), 'en trésorerie, porte close, rien ne se lettre');
		$this->assertTrue($fw->has('Operation::FinancialYear.notUpdatable'), 'le refus est celui de l\'exercice : '.$fw);
		$this->assertEquals([0, 0], [
			ThirdPartyBalanceLib::getOpenOperations($eFinancialYear, $row, $ids)->count(),
			ThirdPartyBalanceLib::getLetteredOperations($eFinancialYear, $row, $lettering)->count(),
		], 'et aucun des deux périmètres ne se lit');

		$this->assertEquals([NULL, $lettering], [OperationLib::getById($eOperationInvoice['id'])['lettering'], OperationLib::getById($eOperationLettered['id'])['lettering']], 'rien n\'a été écrit : l\'écriture ouverte l\'est restée, la lettrée aussi');

	}

	/**
	 * L'écran du bout 22 : la colonne « Lettre » n'existe qu'avec les écritures lettrées, les cases ne
	 * se posent que sur les écritures sans lettre, la lettre n'ouvre un menu qu'à qui peut délettrer.
	 */
	public function testScreenOffersLetteringOnlyWhereItCanBeDone(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty] = $this->getThirdParties();

		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 920.00, $eThirdParty, $this->getDateBefore(40));
		$eOperationPayment = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 920.00, $eThirdParty, $this->getDateBefore(20));
		$eOperationOpen = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 640.00, $eThirdParty, $this->getDateBefore(10));
		$eOperationDeposit = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::CREDIT, 200.00, $eThirdParty, $this->getDateBefore(5));

		$lettering = $this->letter($eThirdParty, [$eOperationInvoice['id'], $eOperationPayment['id']]);

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		$eStructure['eFinancialYear'] = $this->getFinancialYear();

		$render = fn(array $filters, bool $canLetter): string => new ThirdPartyBalanceUi()->getOperations(
			$eStructure,
			ThirdPartyBalanceLib::CUSTOMER,
			ThirdPartyBalanceLib::VIEW_BALANCE,
			$this->getSituationDate(),
			$filters,
			$this->getRow($eThirdParty),
			$this->getBook($eThirdParty, array_key_exists('lettered', $filters)),
			$canLetter
		);

		$columns = fn(string $h): int => substr_count($h, '<th');

		$default = $render([], TRUE);

		$this->assertEquals(2, substr_count($default, 'name="batch[]"'), 'une case par écriture ouverte');
		$this->assertEquals(1, substr_count($default, 'class="batch-all"'), 'et une par compte pour les cocher toutes');
		$this->assertTrue(str_contains($default, ':doLetter') and str_contains($default, 'id="batch-lettering"'), 'la barre porte « Lettrer »');
		$this->assertTrue(str_contains($default, 'data-batch-amount="640"') and str_contains($default, 'data-batch-amount="-200"'), 'chaque case porte son montant signé, dont la barre tire l\'écart');

		$lettered = $render(['lettered' => '1'], TRUE);

		$this->assertEquals($columns($default) + 1, $columns($lettered), 'avec les écritures lettrées, la colonne « Lettre » revient');
		$this->assertEquals(2, substr_count($lettered, 'name="batch[]"'), 'les écritures lettrées n\'ont pas de case');
		$this->assertEquals(2, substr_count($lettered, 'post-lettering="'.$lettering.'"'), 'chaque lettre délettre sa lettre');
		$this->assertTrue(str_contains($lettered, 'data-confirm='), 'après confirmation');

		$readOnly = $render(['lettered' => '1'], FALSE);

		$this->assertEquals(
			[0, 0, 0],
			[substr_count($readOnly, 'name="batch[]"'), substr_count($readOnly, 'batch-lettering'), substr_count($readOnly, ':doUnletter')],
			'sans le droit, à une date passée ou sur un exercice clos : ni case, ni barre, ni menu'
		);

		// La pièce mène au groupe d'écritures de la ligne, sans aucun droit d'écriture ; le rouage ne
		// s'affiche qu'avec un document à ouvrir (retour du 21/09/2026, qui revient sur la
		// retouche du 20/09).
		$this->assertEquals(
			[2, 0],
			[substr_count($readOnly, '/livre-journal?hash='.$eOperationInvoice['hash'].'"'), substr_count($readOnly, 'href="/facture/')],
			'la pièce mène aux écritures, et aucun rouage sans document à ouvrir'
		);

		$ePayment = $this->createInvoiceReconciled(920.00, 920.00, 920.00)['payment'];

		\selling\Invoice::model()->whereId($ePayment['invoice']['id'])->update(['accountingHash' => NULL, 'dueDate' => $this->getDateBefore(12)]);
		\payment\Payment::model()->whereId($ePayment['id'])->update(['accountingHash' => $eOperationInvoice['hash']]);

		$withInvoice = $render(['lettered' => '1'], FALSE);

		$this->assertEquals(1, substr_count($withInvoice, 'href="/facture/'.$ePayment['invoice']['id'].'"'), 'l\'écriture d\'une facture l\'ouvre par son rouage');

		$lineInvoice = array_find($this->getBook($eThirdParty, TRUE)['accounts'][self::LABEL_CUSTOMER]['lines'], fn(array $line) => $line['eOperation']['id'] === $eOperationInvoice['id']);

		$this->assertEquals([$ePayment['invoice']['id'], $this->getDateBefore(12)], [$lineInvoice['eInvoice']['id'] ?? NULL, $lineInvoice['dueDate']], 'et porte son échéance');

		// Le lettrage partiel : la colonne « Lettre » revient sans le filtre, et la case d'une écriture
		// d'un groupe partiel porte sa lettre, qui coche tout le groupe.
		$letteringPartial = $this->letter($eThirdParty, [$eOperationOpen['id'], $eOperationDeposit['id']]);
		$partial = $render([], TRUE);

		$this->assertEquals($columns($default) + 1, $columns($partial), 'un groupe partiel ouvert fait revenir la colonne « Lettre »');
		$this->assertEquals(
			[2, 2, 1],
			[substr_count($partial, 'name="batch[]"'), substr_count($partial, 'data-lettering="'.$letteringPartial.'"'), substr_count($partial, 'data-label-partial=')],
			'ses deux écritures gardent leur case, qui porte la lettre partielle, et la barre sait dire « Lettrer partiellement »'
		);

	}

	/**
	 * Le lettrage sur les opérations bancaires (arbitré le 05/10/2026) : une opération montre
	 * la lettre de chacune de ses lignes de tiers, une par groupe et dans l'ordre des lettres, avec ce
	 * que le groupe dit à l'écran des comptes de tiers et ce que l'opération laisse sans lettre. Une
	 * opération sans ligne de tiers ne demande pas la colonne ; porte close, aucune ne la demande.
	 */
	public function testBankOperationsCarryTheLettersOfTheirThirdPartyLines(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		[$eThirdParty, $eThirdPartyNumbered] = $this->getThirdParties();

		$this->setAccountNumber($eThirdPartyNumbered, 'customerAccountNumber', self::LABEL_CUSTOMER_NUMBERED);

		$eCashflowOverpaid = $this->createThirdPartyCashflow(500.00, self::LABEL_CUSTOMER, $eThirdParty);
		$eCashflowPartial = $this->createThirdPartyCashflow(200.00, self::LABEL_CUSTOMER, $eThirdParty);
		$eCashflowOpen = $this->createThirdPartyCashflow(100.00, self::LABEL_CUSTOMER, $eThirdParty);
		$eCashflowNumbered = $this->createThirdPartyCashflow(80.00, self::LABEL_CUSTOMER_NUMBERED, new \thirdParty\ThirdParty());
		$eCashflowSalary = $this->createAllocatedCashflow(-150.00);

		// Le virement de 500 règle une facture de 440 : le trop-perçu de 60 est coupé dans sa pièce et
		// reste sans lettre.
		$eOperationInvoice = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 440.00, $eThirdParty, $this->getDateBefore(40));
		$letteringOverpaid = $this->letter($eThirdParty, [$eOperationInvoice['id'], $this->getThirdPartyLine($eCashflowOverpaid)['id']]);

		// Le virement de 200 ne règle qu'en partie une facture de 300.
		$eOperationInvoicePartial = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 300.00, $eThirdParty, $this->getDateBefore(30));
		$letteringPartial = $this->letter($eThirdParty, [$eOperationInvoicePartial['id'], $this->getThirdPartyLine($eCashflowPartial)['id']]);

		// Le virement de 80 n'a pas de tiers sur sa ligne : sa fiche le reconnaît par le numéro de compte.
		$eOperationInvoiceNumbered = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER_NUMBERED, Operation::DEBIT, 80.00, new \thirdParty\ThirdParty(), $this->getDateBefore(20));
		$letteringNumbered = $this->letter($eThirdPartyNumbered, [$eOperationInvoiceNumbered['id'], $this->getThirdPartyLine($eCashflowNumbered)['id']]);

		$this->assertTrue(LetteringLib::isPartial($letteringPartial), 'le témoin : le groupe de 200 sur 300 est partiel');
		$this->assertFalse(LetteringLib::isPartial($letteringOverpaid), 'et celui du trop-perçu soldé');

		$cCashflow = $this->getCashflows([$eCashflowOverpaid, $eCashflowPartial, $eCashflowOpen, $eCashflowNumbered, $eCashflowSalary]);

		ThirdPartyBalanceLib::attachLetterings($cCashflow);

		$eCashflow = $cCashflow[$eCashflowOverpaid['id']];
		$this->assertEquals(3, $eCashflow['cOperationCashflow']->count(), 'le témoin : le virement porte sa ligne de tiers coupée en deux, et la banque');
		$this->assertTrue($eCashflow['hasThirdPartyLine'], 'le virement porte une ligne de tiers');
		$this->assertEquals([[
			'count' => 2,
			'letteredAt' => $eCashflowOverpaid['date'],
			'due' => 0.0,
			'lettering' => $letteringOverpaid,
			'name' => $eThirdParty['name'],
			'side' => ThirdPartyBalanceLib::CUSTOMER,
			'key' => 'thirdParty-'.$eThirdParty['id'],
		]], $this->withoutFinancialYear($eCashflow['letterings']), 'une lettre, soldée, avec le nombre d\'écritures de son groupe et le tiers de la ligne');
		$this->assertEquals($this->getFinancialYear()['id'], $eCashflow['letterings'][0]['eFinancialYear']['id'], 'le lien mène à l\'exercice de l\'écriture');
		$this->assertEquals(60.00, $eCashflow['unletteredAmount'], 'le trop-perçu reste à lettrer');

		$eCashflow = $cCashflow[$eCashflowPartial['id']];
		$this->assertEquals(
			[$letteringPartial, NULL, 100.00, 0.0],
			[$eCashflow['letterings'][0]['lettering'], $eCashflow['letterings'][0]['letteredAt'], $eCashflow['letterings'][0]['due'], $eCashflow['unletteredAmount']],
			'un groupe partiel n\'a pas de date de lettrage, et dit ce qui reste dû sur la facture'
		);

		$eCashflow = $cCashflow[$eCashflowOpen['id']];
		$this->assertEquals([TRUE, [], 100.00], [$eCashflow['hasThirdPartyLine'], $eCashflow['letterings'], $eCashflow['unletteredAmount']], 'un virement affecté au compte de tiers et jamais lettré demande la colonne, et sa case reste vide');

		$eCashflow = $cCashflow[$eCashflowNumbered['id']];
		$this->assertEquals(
			[$letteringNumbered, $eThirdPartyNumbered['name'], 'thirdParty-'.$eThirdPartyNumbered['id']],
			[$eCashflow['letterings'][0]['lettering'], $eCashflow['letterings'][0]['name'], $eCashflow['letterings'][0]['key']],
			'une ligne sans tiers prend celui que sa fiche reconnaît par le numéro de compte'
		);

		$eCashflow = $cCashflow[$eCashflowSalary['id']];
		$this->assertEquals([FALSE, []], [$eCashflow['hasThirdPartyLine'], $eCashflow['letterings']], 'un salaire n\'a pas de ligne de tiers');

		// Le trop-perçu de 60 règle ensuite une autre facture, puis le premier groupe est délettré et
		// relettré : la ligne d'origine, la première du virement, porte alors la lettre la plus haute.
		// Le virement montre ses deux lettres dans l'ordre des lettres, pas dans celui de ses lignes.
		$eOperationExcess = Operation::model()
			->select(['id'])
			->whereHash($this->getThirdPartyLine($eCashflowOverpaid)['hash'])
			->whereLettering(NULL)
			->whereAccountLabel(self::LABEL_CUSTOMER)
			->get();

		$eOperationInvoiceSecond = $this->createLine(self::ACCOUNT_CUSTOMER, self::LABEL_CUSTOMER, Operation::DEBIT, 60.00, $eThirdParty, $this->getDateBefore(10));
		$letteringSecond = $this->letter($eThirdParty, [$eOperationInvoiceSecond['id'], $eOperationExcess['id']]);

		$this->assertTrue($this->unletter($eThirdParty, $letteringOverpaid), 'le témoin : le premier groupe se délettre');
		$letteringThird = $this->letter($eThirdParty, [$eOperationInvoice['id'], $this->getThirdPartyLine($eCashflowOverpaid)['id']]);
		$this->assertTrue($this->getThirdPartyLine($eCashflowOverpaid)['id'] < $eOperationExcess['id'], 'le témoin : la ligne relettrée vient avant le trop-perçu dans le virement');

		$cCashflow = $this->getCashflows([$eCashflowOverpaid]);
		ThirdPartyBalanceLib::attachLetterings($cCashflow);

		$eCashflow = $cCashflow[$eCashflowOverpaid['id']];
		$this->assertEquals([$letteringSecond, $letteringThird], array_column($eCashflow['letterings'], 'lettering'), 'deux lettres, dans l\'ordre des lettres');
		$this->assertEquals(0.0, $eCashflow['unletteredAmount'], 'et plus rien à lettrer');

		$this->setAccountingType(\financialYear\FinancialYear::CASH);

		$cCashflow = $this->getCashflows([$eCashflowOverpaid, $eCashflowOpen]);
		ThirdPartyBalanceLib::attachLetterings($cCashflow);

		$this->assertEquals(
			[FALSE, [], FALSE],
			[$cCashflow[$eCashflowOverpaid['id']]['hasThirdPartyLine'], $cCashflow[$eCashflowOverpaid['id']]['letterings'], $cCashflow[$eCashflowOpen['id']]['hasThirdPartyLine']],
			'en trésorerie, porte close, aucune opération ne demande la colonne'
		);

	}

	private function requireDecor(): bool {

		// En première ligne : requireAccount() mémoïse l'exercice du jour par once(), et l'horloge doit
		// être réglée avant qu'il ne soit lu. Le jour est la veille de la fin du plus ancien exercice
		// ouvert (getOpenFinancialYears() trie par fin décroissante) : l'exercice a alors plus de 91
		// jours derrière lui quel que soit le jour où le test tourne, et le jour reste distinct de la
		// fin d'exercice, que getSituationDate() rendrait aussi s'il ne lisait plus l'heure.
		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();

		if($cFinancialYear->notEmpty()) {
			$this->setClock(date('Y-m-d', strtotime($cFinancialYear->last()['endDate'].' - 1 day')).' 10:00:00');
		}

		if(
			$this->requireAccount(self::ACCOUNT_CUSTOMER) === FALSE or
			$this->requireAccount(self::ACCOUNT_SUPPLIER) === FALSE or
			$this->assertEquals(2, count($this->getThirdParties()), 'deux tiers sont posés') === FALSE or
			$this->assertTrue($this->getDateBefore(91) >= $this->getFinancialYear()['startDate'], 'l\'exercice du décor a commencé depuis plus de 91 jours, de quoi remplir la dernière tranche') === FALSE
		) {
			return FALSE;
		}

		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		return $this->assertTrue($this->getFinancialYear()->isAccrualEnabled(), 'la porte de l\'engagement est ouverte sur l\'exercice du décor');

	}

	/**
	 * La tenue de l'exercice du décor, écrite en base pour la durée de la transaction : c'est ce que la
	 * porte lit. En tableau, l'élément portant un id que `getUpdateCondition()` ajouterait à la
	 * condition ; l'élément du décor est mis à jour lui aussi, le moteur le recevant tel quel.
	 */
	private function setAccountingType(string $accountingType): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingType' => $accountingType]);

		$eFinancialYear['accountingType'] = $accountingType;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Le régime de l'exercice du décor, écrit comme `setAccountingType()` pour la durée de la transaction.
	 * Sans `build()`, dont ce fichier de test est dispensé : le test pose l'état exact que la porte doit
	 * fermer, sans passer par le geste qui change de régime.
	 */
	private function setAccountingMode(string $accountingMode): void {

		$eFinancialYear = $this->getFinancialYear();

		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update(['accountingMode' => $accountingMode]);

		$eFinancialYear['accountingMode'] = $accountingMode;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Les deux numéros de la fiche, en base et sur l'élément, que `getKeysByThirdParty()` lit. */
	private function setThirdPartyAccountNumbers(\thirdParty\ThirdParty $eThirdParty, ?string $supplierAccountNumber, ?string $customerAccountNumber): void {

		$this->setAccountNumber($eThirdParty, 'supplierAccountNumber', $supplierAccountNumber);
		$this->setAccountNumber($eThirdParty, 'customerAccountNumber', $customerAccountNumber);

		$eThirdParty['supplierAccountNumber'] = $supplierAccountNumber;
		$eThirdParty['customerAccountNumber'] = $customerAccountNumber;

	}

	/** Les clés rendues, et pour chaque côté la même réponse que les lignes de l'écran. */
	private function assertKeys(array $expected, \thirdParty\ThirdParty $eThirdParty, string $message): void {

		$keys = ThirdPartyBalanceLib::getKeysByThirdParty($this->getFinancialYear(), $eThirdParty);

		$this->assertEquals($expected, $keys, $message);
		$this->assertEquals(array_keys($expected), array_keys($keys), $message.', dans cet ordre');

		foreach([ThirdPartyBalanceLib::SUPPLIER, ThirdPartyBalanceLib::CUSTOMER] as $side) {

			$rows = ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), $side, $this->getSituationDate(), FALSE);

			$this->assertEquals(array_key_exists($side, $keys), array_key_exists('thirdParty-'.$eThirdParty['id'], $rows), $message.' : l\'écran '.$side.' trouve le tiers si et seulement si la fiche y mène');

		}

	}

	/** Deux tiers posés sans numéro de compte, pour que chaque méthode pose les siens. */
	private function getThirdParties(): array {

		return $this->once('thirdParties', fn() => [
			HistoryFixtureTest::thirdParty('Premier tiers du décor'),
			HistoryFixtureTest::thirdParty('Second tiers du décor'),
		]);

	}

	private function setAccountNumber(\thirdParty\ThirdParty $eThirdParty, string $property, ?string $accountNumber): void {

		\thirdParty\ThirdParty::model()
			->whereId($eThirdParty['id'])
			->update([$property => $accountNumber]);

	}

	private function getRow(\thirdParty\ThirdParty $eThirdParty): array {
		return ThirdPartyBalanceLib::getByFinancialYear($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $this->getSituationDate(), FALSE)['thirdParty-'.$eThirdParty['id']];
	}

	private function getBook(\thirdParty\ThirdParty $eThirdParty, bool $withLettered): array {
		return ThirdPartyBalanceLib::getOperations($this->getFinancialYear(), ThirdPartyBalanceLib::CUSTOMER, $this->getRow($eThirdParty), $this->getSituationDate(), $withLettered);
	}

	/** Ce qu'un livre montre, sans les éléments, que deux lectures ne chargent pas pareil. */
	private function describeBook(array $book): array {

		foreach($book['accounts'] as $accountLabel => $account) {
			$book['accounts'][$accountLabel]['lines'] = array_map(fn(array $line) => [$line['eOperation']['id'], $line['lettering'], $line['amount'], $line['balance']], $account['lines']);
		}

		return $book;

	}

	/** Le geste de la page : le périmètre relu chez le tiers, puis le lettrage. */
	private function letter(\thirdParty\ThirdParty $eThirdParty, array $ids): ?string {

		return LetteringLib::letter(
			$this->getFinancialYear(),
			ThirdPartyBalanceLib::getOpenOperations($this->getFinancialYear(), $this->getRow($eThirdParty), $ids),
			$ids
		);

	}

	private function unletter(\thirdParty\ThirdParty $eThirdParty, string $lettering): bool {

		return LetteringLib::unletter(
			$this->getFinancialYear(),
			ThirdPartyBalanceLib::getLetteredOperations($this->getFinancialYear(), $this->getRow($eThirdParty), $lettering),
			$lettering
		);

	}

	/**
	 * Un virement reçu affecté au compte d'un client par le formulaire du journal, dont la ligne de
	 * tiers reçoit ensuite le sous-compte et le tiers du test.
	 */
	private function createThirdPartyCashflow(float $amount, string $accountLabel, \thirdParty\ThirdParty $eThirdParty): \bank\Cashflow {

		$eCashflow = $this->createAllocatedCashflow($amount, self::ACCOUNT_CUSTOMER, 'TEST comptes de tiers');

		// Pas de build() : il accepterait ces valeurs (huit caractères, classe 411, fiche existante), mais
		// aucun geste du produit ne réécrit le sous-compte d'une ligne déjà rattachée à un virement.
		Operation::model()
			->whereId($this->getThirdPartyLine($eCashflow)['id'])
			->update([
				'accountLabel' => $accountLabel,
				'thirdParty' => $eThirdParty->empty() ? NULL : $eThirdParty['id'],
			]);

		return \bank\CashflowLib::getById($eCashflow['id']);

	}

	/** La ligne d'un virement qui n'est pas la contrepartie de banque. */
	private function getThirdPartyLine(\bank\Cashflow $eCashflow): Operation {
		return $this->splitAllocation($eCashflow['cOperationCashflow']->getColumnCollection('operation'))[0];
	}

	/** Les virements relus comme la page des opérations bancaires les lit. */
	private function getCashflows(array $cashflows): \Collection {

		$cCashflow = new \Collection();

		foreach($cashflows as $eCashflow) {
			$cCashflow[$eCashflow['id']] = \bank\CashflowLib::getById($eCashflow['id']);
		}

		return $cCashflow;

	}

	private function withoutFinancialYear(array $letterings): array {
		return array_map(fn(array $group) => array_diff_key($group, ['eFinancialYear' => TRUE]), $letterings);
	}

	private function getSituationDate(): string {
		return ThirdPartyBalanceLib::getSituationDate($this->getFinancialYear(), NULL);
	}

	private function getDateBefore(int $days): string {
		return date('Y-m-d', strtotime($this->getSituationDate().' - '.$days.' day'));
	}

	/** Une ligne seule dans son groupe d'écritures, telle qu'une pièce importée la pose sur un compte de tiers. */
	private function createLine(string $accountNumber, string $accountLabel, string $type, float $amount, \thirdParty\ThirdParty $eThirdParty, string $date): Operation {

		$eOperation = OperationLib::createFromValues([
			'financialYear' => $this->getFinancialYear()['id'],
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => $accountNumber,
			'accountLabel' => $accountLabel,
			'thirdParty' => $eThirdParty->empty() ? NULL : $eThirdParty['id'],
			'date' => $date,
			'paymentDate' => NULL,
			'description' => 'TEST comptes de tiers',
			'document' => 'TEST-TPB-'.uniqid(),
			'amount' => $amount,
			'type' => $type,
			'vatRate' => 0,
		]);

		return OperationLib::getById($eOperation['id']);

	}

}
?>
