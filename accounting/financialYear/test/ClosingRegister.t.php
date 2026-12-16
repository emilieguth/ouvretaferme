<?php
namespace financialYear;

/**
 * Les points de registre de la clôture : la caisse élevée, les comptes fournisseurs et clients à
 * l'envers, le capital non appelé, les immobilisations en cours, les dépôts de garantie, les salaires,
 * les autres charges et autres produits, les autres organismes sociaux, les charges régulières qui
 * sautent un mois, les charges qui ont beaucoup changé depuis l'exercice précédent, les achats
 * d'immobilisations chez un fournisseur courant, les comptes courants d'associés, le compte de
 * l'exploitant, les débiteurs et créditeurs divers et la part privée des charges mixtes.
 * ClosingLib::getChecksData()
 * les lit sur le décor F1, dont l'exercice du jour ne porte aucune écriture : les écritures posées ici
 * sont les seules que les points voient.
 *
 * Lancement : dev/test package=financialYear file=ClosingRegister
 */
class ClosingRegisterTest extends \preaccounting\FecFixtureTest {

	/** L'assujettissement mémoïsé avant que setHasVat() le change, rendu en fin de cas. */
	private ?bool $hasVatSaved = NULL;

	/**
	 * Le rollback défait la configuration écrite en base, pas sa mémoïsation par la structure
	 * connectée : sans ce retour, les fichiers joués ensuite dans le même processus liraient
	 * l'assujettissement du dernier régime parcouru ici.
	 */
	public function tearDown(): void {

		if($this->hasVatSaved !== NULL) {
			\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVatSaved;
			$this->hasVatSaved = NULL;
		}

		parent::tearDown();

	}

	/**
	 * Les quatre régimes sur les mêmes écritures : la caisse, les dépôts, les salaires et les autres
	 * charges et produits se lisent partout, quand le bilan, le capital et les immobilisations en
	 * cours n'existent qu'en comptabilité complète.
	 */
	public function testAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createOperations([
			['53', \journal\Operation::DEBIT, 6000.00],
			['706', \journal\Operation::CREDIT, 50000.00],
			['401', \journal\Operation::DEBIT, 1234.56],
			['411', \journal\Operation::CREDIT, 24.00],
			['409', \journal\Operation::DEBIT, 100.00],
			['1011', \journal\Operation::CREDIT, 41368.37],
			['275', \journal\Operation::DEBIT, 500.00],
			['641', \journal\Operation::DEBIT, 1000.00],
			['645', \journal\Operation::DEBIT, 300.00],
			['421', \journal\Operation::CREDIT, 700.00],
			['425', \journal\Operation::DEBIT, 100.00],
			['658', \journal\Operation::DEBIT, 80.00],
			['758', \journal\Operation::CREDIT, 20.00],
			['437', \journal\Operation::CREDIT, 150.00],
		]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			[$data, $checks] = $this->getChecks();

			$isAccounting = ($accountingMode === FinancialYear::ACCOUNTING);

			// 6 000 € en caisse pour 50 000 € de ventes : au-dessus de 5 000 € et de 10 % des ventes
			$this->assertEquals([6000.0, 50000.0], [$data['cashBalance'], $data['cashSales']], $label.' : la caisse et les ventes au jour du comptage');
			$this->assertEquals(
				[ClosingLib::STATUS_WATCH, 6000.0, 12.0],
				[$checks['cashHigh']['status'], $checks['cashHigh']['amount'], (float)$checks['cashHigh']['rate']],
				$label.' : la caisse élevée est signalée, à 12 % des ventes'
			);

			// 409 débiteur est un acompte versé, son sens est normal : seuls 401 et 411 sont à l'envers
			if($isAccounting) {

				$this->assertEquals(
					[
						[\journal\ThirdPartyBalanceLib::SUPPLIER, '40100000', TRUE, 1234.56],
						[\journal\ThirdPartyBalanceLib::CUSTOMER, '41100000', TRUE, -24.0],
					],
					array_map(fn(array $balance) => [$balance['side'], $balance['accountLabel'], $balance['eThirdParty']->empty(), $balance['total']], $checks['abnormalBalance']['balances']),
					$label.' : le fournisseur débiteur puis le client créditeur, sans tiers'
				);
				$this->assertEquals([ClosingLib::STATUS_WATCH, 1, 1], [$checks['abnormalBalance']['status'], $checks['abnormalBalance']['suppliers'], $checks['abnormalBalance']['customers']], $label.' : un compte fournisseur et un compte client à l\'envers');

				$this->assertEquals(
					[ClosingLib::STATUS_WATCH, -41368.37, [['accountLabel' => '10110000', 'total' => 41368.37]]],
					[$checks['capitalUncalled']['status'], $checks['capitalUncalled']['amount'], $checks['capitalUncalled']['accounts']],
					$label.' : le n°1011 sans n°109 en face est signalé, en solde créditeur'
				);

				// Le texte de la planche, mot pour mot : aucune structure de la dev n'est une société avec un n°1011 non soldé
				$this->assertEquals(
					"Vos associés se sont engagés à apporter ce capital (n°1011), mais rien n'indique qu'ils le doivent encore à la structure (n°109). S'ils l'ont déjà versé, passez-le du compte n°1011 au compte n°1013. Si la structure ne leur a pas encore demandé de le verser, inscrivez au compte n°109 ce qu'ils doivent encore.",
					FinancialYearUi::getCheckDetail($checks['capitalUncalled'], $this->getFinancialYear()),
					$label.' : l\'aide du capital non appelé, dans une société'
				);

				$this->assertEquals([ClosingLib::STATUS_OK, 0], [$checks['assetInProgress']['status'], $checks['assetInProgress']['cAssetInProgress']->count()], $label.' : aucune immobilisation en cours dans le décor');

			} else {

				$this->assertEquals([NULL, NULL], [$data['abnormalBalances'], $data['capitalUncalled']], $label.' : ni bilan ni capital au livre des recettes');
				$this->assertEquals([FALSE, FALSE, FALSE], [isset($checks['abnormalBalance']), isset($checks['capitalUncalled']), isset($checks['assetInProgress'])], $label.' : les trois points de bilan sont absents');

			}

			$this->assertEquals([ClosingLib::STATUS_INFO, ['27500000']], [$checks['deposit']['status'], $checks['deposit']['cOperationDeposit']->getColumn('accountLabel')], $label.' : le dépôt de garantie est montré');

			$payroll = $checks['payroll']['payroll'];

			// 300 € de charges pour 1 000 € de salaires : 30 € pour 100 € de salaire
			$this->assertEquals(['salary' => 1000.0, 'social' => 300.0, 'rate' => 30.0], array_map(fn($value) => $value === NULL ? NULL : (float)$value, $payroll['current']), $label.' : les salaires, les charges et le taux de l\'exercice');
			$this->assertEquals(['salary' => 0.0, 'social' => 0.0, 'rate' => NULL], $payroll['previous'], $label.' : l\'exercice précédent sans salaire n\'a pas de taux');
			$this->assertEquals([[['accountLabel' => '42100000', 'total' => 700.0]], [['accountLabel' => '42500000', 'total' => -100.0]]], [$payroll['due'], $payroll['advance']], $label.' : le net dû et l\'avance, en crédit moins débit');

			$this->assertEquals(
				[['65800000', 1, 80.0], ['75800000', 1, -20.0]],
				$checks['otherResult']['cOperationAccount']->makeArray(fn(\journal\Operation $eOperation) => [$eOperation['accountLabel'], $eOperation['operations'], $eOperation['total']]),
				$label.' : un total par compte, débit moins crédit'
			);

			$this->assertEquals([['accountLabel' => '43700000', 'total' => 150.0]], $data['otherSocialAccounts'], $label.' : le n°437 créditeur, en crédit moins débit');

		});

	}

	/**
	 * Le n°109 qui répond au n°1011 rend le point conforme, et une entreprise individuelle, qui n'a
	 * pas de capital souscrit, n'a pas de point du tout.
	 */
	public function testCapitalUncalled(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);

		$this->createOperations([
			['1011', \journal\Operation::CREDIT, 41368.37],
			['109', \journal\Operation::DEBIT, 41368.37],
		]);

		[, $checks] = $this->getChecks();

		$this->assertEquals([ClosingLib::STATUS_OK, NULL, []], [$checks['capitalUncalled']['status'], $checks['capitalUncalled']['amount'], $checks['capitalUncalled']['accounts']], 'le n°109 en face du n°1011 : rien à signaler');

		$this->setIndividual();

		[$data, $checks] = $this->getChecks();

		$this->assertEquals([NULL, FALSE], [$data['capitalUncalled'], isset($checks['capitalUncalled'])], 'une entreprise individuelle n\'a pas de point de capital');

	}

	/**
	 * Un exercice sans écriture : les trois points à relire n'ont rien à montrer et se taisent, quand
	 * les points de bilan restent conformes, puisqu'un compte à l'envers ou un capital non appelé
	 * absents sont une réponse.
	 */
	public function testWithoutOperation(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);

		[$data, $checks] = $this->getChecks();

		$this->assertEquals([FALSE, FALSE, FALSE], [isset($checks['deposit']), isset($checks['payroll']), isset($checks['otherResult'])], 'sans dépôt, sans salaire, sans autre charge ni produit : aucun point à relire');
		$this->assertEquals(NULL, $data['payroll'], 'sans salaire, pas de tableau des salaires');
		$this->assertEquals([ClosingLib::STATUS_OK, []], [$checks['abnormalBalance']['status'], $checks['abnormalBalance']['balances']], 'aucun compte à l\'envers : le point est conforme');
		$this->assertEquals(FALSE, isset($checks['cashHigh']), 'une caisse vide n\'a pas de point');

	}

	/**
	 * Une caisse créditrice à côté d'une caisse débitrice plus lourde : le point la nomme seule, sur les
	 * trois plans, l'associatif compris, où le bilan ne la dit pas faute de modèle. Au livre des recettes,
	 * la même balance ne fait naître aucun point.
	 */
	public function testCashCredit(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createEntry($this->getFinancialYear(), $this->getFinancialYear()['startDate'], [
			['5300', \journal\Operation::DEBIT, 900.00],
			['706', \journal\Operation::CREDIT, 900.00],
		]);

		$this->createEntry($this->getFinancialYear(), $this->getFinancialYear()['startDate'], [
			['512', \journal\Operation::DEBIT, 110.00],
			['5301', \journal\Operation::CREDIT, 110.00],
		]);

		$this->setRegime(FinancialYear::ACCOUNTING);

		foreach([FinancialYear::GENERAL, FinancialYear::AGRICULTURAL, FinancialYear::ASSOCIATION] as $plan) {

			$this->setPlan($plan);

			[$data, $checks] = $this->getChecks();

			$this->assertEquals([['accountLabel' => '53010000', 'total' => 110.0]], $data['cashCreditAccounts'], $plan.' : la caisse créditrice seule, en crédit moins débit');
			$this->assertEquals([ClosingLib::STATUS_WATCH, ['53010000']], [$checks['cashCredit']['status'] ?? NULL, array_column($checks['cashCredit']['accounts'] ?? [], 'accountLabel')], $plan.' : un point à vérifier sur ce compte');

		}

		$this->setRegime(FinancialYear::CASH_RECEIPTS);

		[, $checks] = $this->getChecks();

		$this->assertEquals(FALSE, isset($checks['cashCredit']), 'au livre des recettes, pas de point');

	}

	/**
	 * Une immobilisation en cours depuis plus longtemps que le seuil, à la fin de l'exercice, est
	 * signalée ; une plus récente ne l'est pas.
	 */
	public function testAssetInProgress(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);

		$endDate = $this->getFinancialYear()['endDate'];

		$this->createAssetInProgress('Immobilisation ancienne', date('Y-m-d', strtotime($endDate.' -'.(ClosingLib::ASSET_IN_PROGRESS_MONTHS + 1).' months')));
		$this->createAssetInProgress('Immobilisation récente', date('Y-m-d', strtotime($endDate.' -'.(ClosingLib::ASSET_IN_PROGRESS_MONTHS - 1).' months')));

		[, $checks] = $this->getChecks();

		$this->assertEquals(
			[ClosingLib::STATUS_WATCH, ['Immobilisation ancienne']],
			[$checks['assetInProgress']['status'], $checks['assetInProgress']['cAssetInProgress']->getColumn('description')],
			'seule l\'immobilisation en cours depuis plus de '.ClosingLib::ASSET_IN_PROGRESS_MONTHS.' mois est signalée'
		);

	}

	/**
	 * La coche « j'ai vérifié » des trois points à relire tombe quand un montant change sans que le
	 * nombre de lignes bouge : un dépôt corrigé, un salaire ou un net dû repris, une pénalité modifiée.
	 */
	public function testSignature(): void {

		$deposit = fn(float $amount) => ClosingLib::getCheckSignature(['cOperationDeposit' => new \Collection([
			new \journal\Operation(['type' => \journal\Operation::DEBIT, 'amount' => $amount]),
		])]);

		$this->assertEquals(['total' => 500, 'lines' => 1], $deposit(500.0), 'le dépôt signé par son montant');
		$this->assertDiffer($deposit(500.0), $deposit(800.0), 'un dépôt corrigé fait tomber la coche');

		$otherResult = fn(float $total) => ClosingLib::getCheckSignature(['cOperationAccount' => new \Collection([
			new \journal\Operation(['accountLabel' => '65800000', 'operations' => 1, 'total' => $total]),
		])]);

		$this->assertDiffer($otherResult(80.0), $otherResult(120.0), 'une pénalité corrigée fait tomber la coche');

		$payroll = fn(float $salary, float $due) => ClosingLib::getCheckSignature(['payroll' => [
			'current' => ['salary' => $salary, 'social' => 300.0, 'rate' => NULL],
			'previous' => NULL,
			'due' => [['accountLabel' => '42100000', 'total' => $due]],
			'advance' => [],
		]]);

		$this->assertEquals(['total' => 2000, 'lines' => 1], $payroll(1000.0, 700.0), 'les salaires signés par leurs montants et leur net dû');
		$this->assertDiffer($payroll(1000.0, 700.0), $payroll(1200.0, 700.0), 'un salaire repris fait tomber la coche');
		$this->assertDiffer($payroll(1000.0, 700.0), $payroll(1000.0, 900.0), 'un net dû repris fait tomber la coche');

		$assetSupplier = fn(float $amount) => ClosingLib::getCheckSignature(['cOperationAssetSupplier' => new \Collection([
			new \journal\Operation(['type' => \journal\Operation::CREDIT, 'amount' => 20000.0, 'due' => $amount]),
		])]);

		$this->assertEquals(['total' => -12400, 'lines' => 1], $assetSupplier(12400.0), 'l\'achat d\'immobilisation signé par ce qui reste dû sur sa ligne de fournisseur');
		$this->assertDiffer($assetSupplier(12400.0), $assetSupplier(12000.0), 'une facture corrigée fait tomber la coche');

		$movements = fn(float $in) => ClosingLib::getCheckSignature(['movements' => [
			'in' => ['operations' => 2, 'total' => $in, 'lines' => [['accountLabel' => '512', 'operations' => 1, 'total' => $in - 200.0], ['accountLabel' => '60', 'operations' => 2, 'total' => 200.0]]],
			'out' => ['operations' => 1, 'total' => 300.0, 'lines' => [['accountLabel' => '512', 'operations' => 1, 'total' => 300.0]]],
		]]);

		$this->assertEquals(['total' => 900, 'lines' => 3], $movements(600.0), 'les mouvements du compte de l\'exploitant signés par leurs lignes et leurs totaux');
		$this->assertDiffer($movements(600.0), $movements(700.0), 'un apport de plus fait tomber la coche');

	}

	/**
	 * Le seuil de la caisse : au-dessus de 5 000 € et de 10 % des ventes à la fois, jamais sur des
	 * ventes nulles ou négatives, dont la part n'aurait pas de sens.
	 */
	public function testIsCashHigh(): void {

		foreach([
			[6000.0, 50000.0, TRUE, '12 % des ventes, au-dessus de 5 000 €'],
			[6000.0, 70000.0, FALSE, 'moins de 10 % des ventes'],
			[6000.0, 60000.0, FALSE, '10 % des ventes tout juste'],
			[4000.0, 10000.0, FALSE, '40 % des ventes, sous 5 000 €'],
			[5000.0, 10000.0, FALSE, '5 000 € tout juste'],
			[6000.0, 0.0, FALSE, 'sans vente'],
			[6000.0, -100.0, FALSE, 'des ventes négatives'],
		] as [$cashBalance, $sales, $expected, $label]) {
			$this->assertEquals($expected, ClosingLib::isCashHigh($cashBalance, $sales), $label);
		}

	}

	/**
	 * Le sens d'un compte fournisseur et d'un compte client au bilan : un fournisseur débiteur passe
	 * en autres créances (PCG art. 1214-40), un client créditeur en autres dettes (PCG art. 1214-41).
	 * Les acomptes (409, 419) gardent le sens de leur nature, au plan agricole comme au système abrégé.
	 * Le montant se lit débit moins crédit.
	 */
	public function testIsAbnormalBalance(): void {

		foreach(['agricultural', 'abridged'] as $model) {

			foreach([
				['40100000', 50.0, TRUE, 'un fournisseur débiteur'],
				['40100000', -50.0, FALSE, 'un fournisseur créditeur'],
				['41100000', -24.0, TRUE, 'un client créditeur'],
				['41100000', 24.0, FALSE, 'un client débiteur'],
				['40100000', 0.0, FALSE, 'un fournisseur soldé'],
				['40910000', 100.0, FALSE, 'un acompte versé à un fournisseur'],
				['40960000', 100.0, FALSE, 'un avoir à recevoir'],
				['41910000', -100.0, FALSE, 'un acompte reçu d\'un client'],
				['51200000', -100.0, FALSE, 'une banque créditrice, hors du point'],
			] as [$accountLabel, $amount, $expected, $label]) {
				$this->assertEquals($expected, ClosingLib::isAbnormalBalance($model, $accountLabel, $amount, FALSE), $model.' : '.$label);
			}

		}

	}

	/**
	 * Les charges régulières lues jusqu'au dernier mois achevé depuis deux mois : l'assurance qui saute
	 * mai est signalée, le téléphone payé tous les mois et la maintenance arrêtée en juin ne le sont
	 * pas, ni une fourniture achetée au besoin, hors des comptes regardés.
	 */
	public function testPeriodicCharge(): void {

		$this->setClock('2026-10-12 12:00:00');

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();

		foreach(range(1, 8) as $month) {

			$date = sprintf('2026-%02d-15', $month);

			if($month !== 5) {
				$this->createEntry($eFinancialYear, $date, [['616', \journal\Operation::DEBIT, 75.59], ['512', \journal\Operation::CREDIT, 75.59]]);
			}

			$this->createEntry($eFinancialYear, $date, [['626', \journal\Operation::DEBIT, 30.00], ['512', \journal\Operation::CREDIT, 30.00]]);

			if($month <= 6) {
				$this->createEntry($eFinancialYear, $date, [['6156', \journal\Operation::DEBIT, 50.00], ['512', \journal\Operation::CREDIT, 50.00]]);
			}

			if($month !== 3) {
				$this->createEntry($eFinancialYear, $date, [['6063', \journal\Operation::DEBIT, 20.00], ['512', \journal\Operation::CREDIT, 20.00]]);
			}

		}

		// Octobre n'est pas encore attendu, mais son montant paraît dans les barres
		$this->createEntry($eFinancialYear, '2026-10-02', [['616', \journal\Operation::DEBIT, 75.59], ['512', \journal\Operation::CREDIT, 75.59]]);

		// Une facture de mai et son avoir : le mois s'annule et reste sans écriture
		$this->createEntry($eFinancialYear, '2026-05-10', [['616', \journal\Operation::DEBIT, 75.59], ['512', \journal\Operation::CREDIT, 75.59]]);
		$this->createEntry($eFinancialYear, '2026-05-20', [['616', \journal\Operation::CREDIT, 75.59], ['512', \journal\Operation::DEBIT, 75.59]]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			[, $checks] = $this->getChecks();

			$this->assertEquals(
				[ClosingLib::STATUS_WATCH, ClosingLib::PHASE_ENTRY, ['61600000'], ['2026-05']],
				[$checks['periodicCharge']['status'], $checks['periodicCharge']['phase'], array_column($checks['periodicCharge']['accounts'], 'accountLabel'), $checks['periodicCharge']['accounts'][0]['missing']],
				$label.' : l\'assurance sans écriture en mai est la seule signalée'
			);

			$account = $checks['periodicCharge']['accounts'][0];

			$this->assertEquals(
				[12, 0.0, 75.59, 75.59, 604.72],
				[count($account['months']), $account['months']['2026-05'], $account['months']['2026-10'], $account['max'], $account['total']],
				$label.' : les douze mois de l\'exercice, mai à zéro, octobre compté dans le total'
			);

			$this->assertEquals(
				[1.0, 0, 1.0],
				[$account['bars']['2026-01'], $account['bars']['2026-05'], $account['bars']['2026-10']],
				$label.' : le mois le plus chargé fait la hauteur, mai n\'a pas de barre'
			);

		});

	}

	/**
	 * Les mois attendus d'une charge régulière s'arrêtent deux mois avant le jour, et le seuil suit leur
	 * nombre : dix mois sur douze, ramenés aux mois attendus.
	 */
	public function testGetPeriodicCharges(): void {

		$totals = fn(string $startMonth, int $count, array $skipped = []) => [
			'61600000' => array_fill_keys(
				array_values(array_diff(array_map(fn($index) => date('Y-m', strtotime($startMonth.'-01 +'.$index.' months')), range(0, $count - 1)), $skipped)),
				100.0
			),
		];

		$eFinancialYear = new FinancialYear(['startDate' => '2026-01-01', 'endDate' => '2026-12-31']);

		$this->setClock('2026-07-12 12:00:00');
		$periodicCharges = ClosingLib::getPeriodicCharges($totals('2026-01', 5, ['2026-03']), $eFinancialYear, []);
		$this->assertEquals([FALSE, []], [$periodicCharges['isComputed'], $periodicCharges['accounts']], 'cinq mois attendus en juillet : trop tôt pour juger');
		$this->assertEquals([12, []], [count($periodicCharges['charts']['61600000']['bars']), $periodicCharges['charts']['61600000']['missing']], 'trop tôt pour juger, le compte garde ses barres sans mois relevé');

		// Six mois attendus en août, de janvier à juin, et un seuil de cinq mois
		$this->setClock('2026-08-12 12:00:00');
		$this->assertEquals(['2026-03'], ClosingLib::getPeriodicCharges($totals('2026-01', 6, ['2026-03']), $eFinancialYear, [])['accounts'][0]['missing'], 'cinq mois sur six : mars est signalé');
		$periodicCharges = ClosingLib::getPeriodicCharges($totals('2026-01', 6, ['2026-03', '2026-04']), $eFinancialYear, []);
		$this->assertEquals([], $periodicCharges['accounts'], 'quatre mois sur six : la charge n\'est pas régulière');
		$this->assertEquals([[], 1.0], [$periodicCharges['charts']['61600000']['missing'], $periodicCharges['charts']['61600000']['bars']['2026-01']], 'une charge non relevée garde ses barres, sans mois relevé');
		$this->assertEquals(['2026-03'], ClosingLib::getPeriodicCharges($totals('2026-01', 6, ['2026-03']), $eFinancialYear, [])['charts']['61600000']['missing'], 'une charge relevée porte son mois dans ses barres');
		$this->assertEquals([], ClosingLib::getPeriodicCharges($totals('2026-01', 6), $eFinancialYear, [])['accounts'], 'six mois sur six : rien ne manque');

		// Un avoir n'a pas de barre, et la moitié du mois le plus chargé fait une demi-barre
		$bars = ClosingLib::getPeriodicCharges(['61600000' => ['2026-01' => 200.0, '2026-02' => 100.0, '2026-03' => -50.0, '2026-04' => 200.0, '2026-05' => 200.0]], $eFinancialYear, [])['accounts'][0]['bars'];
		$this->assertEquals([1.0, 0.5, 0, 0], [$bars['2026-01'], $bars['2026-02'], $bars['2026-03'], $bars['2026-06']], 'les barres à l\'échelle du mois le plus chargé');

		// Un exercice fini le 30/09 et lu le 12/10 n'accuse pas septembre, dont la facture peut arriver en octobre
		$this->setClock('2026-10-12 12:00:00');
		$eFinancialYearSeptember = new FinancialYear(['startDate' => '2025-10-01', 'endDate' => '2026-09-30']);
		$this->assertEquals([], ClosingLib::getPeriodicCharges($totals('2025-10', 11), $eFinancialYearSeptember, [])['accounts'], 'onze mois sur onze attendus : septembre n\'est pas encore attendu');
		$this->assertEquals(['2026-08'], ClosingLib::getPeriodicCharges($totals('2025-10', 10), $eFinancialYearSeptember, [])['accounts'][0]['missing'], 'août manque, septembre n\'est pas accusé');

		// Seize mois attendus, et un seuil de treize : round(10 × 16 / 12)
		$this->setClock('2027-03-01 12:00:00');
		$eFinancialYearLong = new FinancialYear(['startDate' => '2025-09-01', 'endDate' => '2026-12-31']);
		$this->assertEquals(3, count(ClosingLib::getPeriodicCharges($totals('2025-09', 16, ['2025-10', '2026-02', '2026-06']), $eFinancialYearLong, [])['accounts'][0]['missing']), 'treize mois sur seize : la charge est signalée');
		$this->assertEquals([], ClosingLib::getPeriodicCharges($totals('2025-09', 16, ['2025-10', '2026-02', '2026-06', '2026-10']), $eFinancialYearLong, [])['accounts'], 'douze mois sur seize : la charge n\'est pas régulière');

	}

	/**
	 * Une charge signalée a varié d'au moins 1 000 € et d'au moins la moitié, dans un sens ou dans
	 * l'autre, et un précédent absent compte comme un écart de 100 %.
	 */
	public function testGetPreviousVariations(): void {

		$totals = fn(array $totals) => new \Collection(array_map(
			fn(string $accountLabel, float $total) => new \journal\Operation(['accountLabel' => $accountLabel, 'total' => $total]),
			array_keys($totals),
			array_values($totals)
		));

		$eFinancialYear = new FinancialYear(['startDate' => '2026-01-01', 'endDate' => '2026-12-31']);
		$eFinancialYearPrevious = new FinancialYear(['startDate' => '2025-01-01', 'endDate' => '2025-12-31']);

		$variations = ClosingLib::getPreviousVariations(
			$totals(['61520000' => 4200.0, '62260000' => 1500.0, '62700000' => 1500.0, '63000000' => 3000.0, '61300000' => 2000.0, '61600000' => 6000.0]),
			$totals(['61520000' => 1300.0, '62260000' => 1200.0, '63000000' => 2500.0, '61300000' => 4000.0, '61600000' => 8000.0, '62500000' => 1500.0]),
			$eFinancialYear,
			$eFinancialYearPrevious,
			[]
		);

		$this->assertEquals(
			[
				['61300000', 2000.0, 4000.0, -2000.0],
				['61520000', 4200.0, 1300.0, 2900.0],
				['62500000', 0.0, 1500.0, -1500.0],
				['62700000', 1500.0, 0.0, 1500.0],
			],
			array_map(fn(array $account) => [$account['accountLabel'], $account['total'], $account['previous'], $account['gap']], $variations['accounts']),
			'la baisse de moitié, la hausse, la charge disparue et la charge nouvelle ; ni 300 €, ni 500 €, ni une baisse d\'un quart'
		);
		$this->assertEquals([12, FALSE], [$variations['months'], $variations['isProrated']], 'deux exercices de douze mois');

		// Un précédent de dix-huit mois ramené à douze : 1 800 € y valent 1 200 €
		$variations = ClosingLib::getPreviousVariations(
			$totals(['61520000' => 4200.0]),
			$totals(['61520000' => 1800.0]),
			$eFinancialYear,
			new FinancialYear(['startDate' => '2024-07-01', 'endDate' => '2025-12-31']),
			[]
		);

		$this->assertEquals([[1200.0, 3000.0]], array_map(fn(array $account) => [$account['previous'], $account['gap']], $variations['accounts']), 'le précédent ramené à douze mois');
		$this->assertEquals([12, TRUE], [$variations['months'], $variations['isProrated']], 'l\'en-tête dira sur combien de mois');

	}

	/**
	 * Le point ne compare qu'un exercice terminé, à un précédent tenu de la même façon. Le décor
	 * compare 2027 à 2026, les deux seuls exercices ouverts de F1, où une écriture peut se poser.
	 */
	public function testPreviousVariation(): void {

		$this->setClock('2026-03-15 12:00:00');
		$this->setRegime(FinancialYear::ACCOUNTING);
		$eFinancialYearPrevious = $this->getFinancialYear();

		$this->setClock('2027-03-15 12:00:00');
		$this->setRegime(FinancialYear::ACCOUNTING);
		$eFinancialYear = $this->getFinancialYear();

		if($this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYearPrevious->notEmpty(), 'les exercices 2026 et 2027 de F1') === FALSE) {
			return;
		}

		$this->createEntry($eFinancialYear, '2027-03-15', [['6152', \journal\Operation::DEBIT, 4200.00], ['512', \journal\Operation::CREDIT, 4200.00]]);
		$this->createEntry($eFinancialYearPrevious, '2026-03-15', [['6152', \journal\Operation::DEBIT, 1300.00], ['512', \journal\Operation::CREDIT, 1300.00]]);

		[$data, $checks] = $this->getChecks();

		$this->assertEquals([NULL, FALSE], [$data['previousVariations'], isset($checks['previousVariation'])], 'un exercice en cours ne se compare pas');

		$this->setClock('2028-01-15 12:00:00');

		[, $checks] = $this->getChecks($eFinancialYear);

		$this->assertEquals(
			[ClosingLib::STATUS_WATCH, [['61520000', 4200.0, 1300.0, 2900.0]], $eFinancialYearPrevious['id']],
			[$checks['previousVariation']['status'], array_map(fn(array $account) => [$account['accountLabel'], $account['total'], $account['previous'], $account['gap']], $checks['previousVariation']['accounts']), $checks['previousVariation']['eFinancialYearPrevious']['id']],
			'l\'exercice terminé : l\'entretien a plus que triplé'
		);

		$this->setClock('2027-03-15 12:00:00');
		$this->setRegime(FinancialYear::CASH_RECEIPTS);
		$eFinancialYear = $this->getFinancialYear();
		$this->setClock('2028-01-15 12:00:00');

		[$data] = $this->getChecks($eFinancialYear);

		$this->assertEquals(NULL, $data['previousVariations'], 'un livre des recettes ne se compare pas à une comptabilité complète');

	}

	/**
	 * La ligne d'un fournisseur courant dont l'écriture achète une immobilisation est signalée, pas
	 * celle d'un achat de charge, ni le règlement de l'immobilisation. Au livre des recettes, il n'y a
	 * pas de compte fournisseur.
	 */
	public function testAssetSupplier(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$date = $eFinancialYear['startDate'];

		$this->createEntry($eFinancialYear, $date, [['2154', \journal\Operation::DEBIT, 12400.00], ['401', \journal\Operation::CREDIT, 12400.00]]);
		$this->createEntry($eFinancialYear, $date, [['6061', \journal\Operation::DEBIT, 100.00], ['401', \journal\Operation::CREDIT, 100.00]]);
		$this->createEntry($eFinancialYear, $date, [['401', \journal\Operation::DEBIT, 12400.00], ['512', \journal\Operation::CREDIT, 12400.00]]);
		$this->createEntry($eFinancialYear, $date, [['2815', \journal\Operation::CREDIT, 800.00], ['401', \journal\Operation::DEBIT, 800.00]]);

		// Le groupe d'à-nouveaux : l'immobilisation reprise et, en engagement, le fournisseur repris hors à-nouveau
		$hashOpening = $this->createEntry($eFinancialYear, $date, [['2154', \journal\Operation::DEBIT, 5000.00], ['401', \journal\Operation::CREDIT, 5000.00]]);

		// Écrit hors build() et en masse : createFromValues() ne construit pas isOpening, que seul
		// l'import des à-nouveaux pose, et build() n'y vérifierait qu'un booléen
		\journal\Operation::model()
			->whereHash($hashOpening)
			->whereAccountLabel('LIKE', '2154%')
			->update(['isOpening' => TRUE]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			[, $checks] = $this->getChecks();

			if($accountingMode === FinancialYear::ACCOUNTING) {

				$this->assertEquals(
					[ClosingLib::STATUS_WATCH, ClosingLib::THEME_BALANCE, [['40100000', \journal\Operation::CREDIT, 12400.0, 4300.0]]],
					[$checks['assetSupplier']['status'], $checks['assetSupplier']['theme'], $checks['assetSupplier']['cOperationAssetSupplier']->makeArray(fn(\journal\Operation $eOperation) => [$eOperation['accountLabel'], $eOperation['type'], $eOperation['amount'], $eOperation['due']])],
					$label.' : seule la ligne du fournisseur de l\'achat d\'immobilisation est signalée, pour ce que le 401 sans tiers doit encore (12 400 + 100 + 5 000 - 12 400 - 800)'
				);

			} else {
				$this->assertEquals(FALSE, isset($checks['assetSupplier']), $label.' : pas de point au livre des recettes');
			}

		});

	}

	/**
	 * Le compte de l'exploitant, en entreprise individuelle seulement. Une écriture qui a deux comptes
	 * en face compte une fois dans la tête de son groupe, et le montant est celui des lignes en face,
	 * hors TVA. Le virement au capital et l'affectation du résultat n'en sont pas.
	 */
	public function testOwnerAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$date = $eFinancialYear['startDate'];

		$this->createEntry($eFinancialYear, $date, [['108', \journal\Operation::CREDIT, 500.00], ['512', \journal\Operation::DEBIT, 400.00], ['6061', \journal\Operation::DEBIT, 100.00]]);
		$this->createEntry($eFinancialYear, $date, [['108', \journal\Operation::CREDIT, 120.00], ['6063', \journal\Operation::DEBIT, 100.00], ['44566', \journal\Operation::DEBIT, 20.00]]);
		$this->createEntry($eFinancialYear, $date, [['108', \journal\Operation::DEBIT, 300.00], ['512', \journal\Operation::CREDIT, 300.00]]);
		$this->createEntry($eFinancialYear, $date, [['108', \journal\Operation::DEBIT, 1000.00], ['101', \journal\Operation::CREDIT, 1000.00]]);
		$this->createEntry($eFinancialYear, $date, [['129', \journal\Operation::DEBIT, 50.00], ['108', \journal\Operation::CREDIT, 50.00]]);
		$this->createEntry($eFinancialYear, $date, [['512', \journal\Operation::DEBIT, 999.00], ['706', \journal\Operation::CREDIT, 999.00]]);

		$this->setRegime(FinancialYear::ACCOUNTING);

		[$data, $checks] = $this->getChecks();

		$this->assertEquals([[], FALSE], [$data['ownerMovements'], isset($checks['ownerAccount'])], 'une société n\'a pas de compte de l\'exploitant');

		$this->setIndividual();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			[, $checks] = $this->getChecks();

			$lines = fn(array $group) => array_map(fn(array $line) => [$line['accountLabel'], $line['operations'], $line['total']], $group['lines']);
			$movements = $checks['ownerAccount']['movements'];

			$this->assertEquals([ClosingLib::STATUS_INFO, ['in', 'out']], [$checks['ownerAccount']['status'], array_keys($movements)], $label.' : les apports puis les prélèvements');
			$this->assertEquals([2, 600.0, [['512', 1, 400.0], ['60', 2, 200.0]]], [$movements['in']['operations'], $movements['in']['total'], $lines($movements['in'])], $label.' : deux apports, dont l\'un a deux comptes en face, la TVA écartée');
			$this->assertEquals([1, 300.0, [['512', 1, 300.0]]], [$movements['out']['operations'], $movements['out']['total'], $lines($movements['out'])], $label.' : un prélèvement, sans le virement au capital');

		});

	}

	/**
	 * Un compte de débiteurs ou créditeurs divers non soldé se signale en comptabilité complète, avec
	 * son libellé lu dans le plan et le compte de ses écritures de l'exercice. Le livre des recettes n'a
	 * pas de comptes de tiers à solder.
	 */
	public function testThirdPartyOther(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();

		$this->createEntry($eFinancialYear, $eFinancialYear['endDate'], [['4687', \journal\Operation::DEBIT, 500.00], ['512', \journal\Operation::CREDIT, 500.00]]);
		$this->createEntry($eFinancialYear, $eFinancialYear['endDate'], [['467', \journal\Operation::DEBIT, 80.00], ['512', \journal\Operation::CREDIT, 80.00]]);
		$this->createEntry($eFinancialYear, $eFinancialYear['endDate'], [['467', \journal\Operation::CREDIT, 80.00], ['512', \journal\Operation::DEBIT, 80.00]]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			[, $checks] = $this->getChecks();

			if($accountingMode === FinancialYear::ACCOUNTING) {

				$this->assertEquals(
					[ClosingLib::STATUS_WATCH, [['46870000', 'Compte 4687 du décor', 1, 500.0]]],
					[$checks['thirdPartyOther']['status'], array_map(fn(array $account) => [$account['accountLabel'], $account['description'], $account['operations'], $account['total']], array_values($checks['thirdPartyOther']['accounts']))],
					$label.' : le 4687 non soldé est signalé avec son libellé, le 467 soldé ne l\'est pas'
				);

			} else {
				$this->assertEquals(FALSE, isset($checks['thirdPartyOther']), $label.' : pas de point au livre des recettes');
			}

		});

	}

	/**
	 * La part privée des charges mixtes se propose en comptabilité complète, dans les deux
	 * assujettissements, et se tient conforme une fois l'écriture passée. Le livre des recettes ne
	 * l'a pas : la dépense privée n'y est jamais entrée.
	 */
	public function testPrivateShare(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();

		$this->createEntry($eFinancialYear, $eFinancialYear['startDate'], [['6061', \journal\Operation::DEBIT, 100.00], ['512', \journal\Operation::CREDIT, 100.00]]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			[$data, $checks] = $this->getChecks();

			if($accountingMode === FinancialYear::ACCOUNTING) {

				$this->assertEquals(
					[ClosingLib::STATUS_INFO, ['60610000'], FALSE],
					[$checks['privateShare']['status'], array_map(strval(...), array_keys($checks['privateShare']['privateShares'])), $checks['privateShare']['isWritten']],
					$label.' : la charge mixte est proposée, rien n\'est passé'
				);

			} else {
				$this->assertEquals([NULL, FALSE], [$data['privateShare'], isset($checks['privateShare'])], $label.' : pas de part privée au livre des recettes');
			}

		});

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(FALSE);

		[$data, $checks] = $this->getChecks();

		$check = $checks['privateShare'];
		$rates = ['60610000' => [array_key_first($check['partners']) => 20]];
		$check = ClosingLib::getPrivateShareCheck($eFinancialYear, $data, $rates);

		ClosingPrivateShareLib::writeEntry($eFinancialYear, $check['cReconciliation'], $check['entryGroups'], 'TEST part privée');

		[, $checks] = $this->getChecks();

		$this->assertEquals(
			[ClosingLib::STATUS_OK, TRUE, [array_key_first($check['partners']) => 20.0]],
			[$checks['privateShare']['status'], $checks['privateShare']['isWritten'], $checks['privateShare']['rates']['60610000']],
			'l\'écriture passée se relit à 20 %, et le point est conforme'
		);

	}

	/**
	 * La part privée d'une charge assujettie, passée en entreprise individuelle après le virement de
	 * TVA : elle sort la TVA déduite sur cette charge, au prorata, et rouvre donc le 44566 que le
	 * virement avait soldé. Elle ne touche aucune recette du livre que lit le micro-BA. Ramenée à zéro,
	 * elle retire son groupe et sa ligne de rapprochement.
	 */
	public function testPrivateShareWithVat(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$date = $eFinancialYear['startDate'];

		$hash = $this->createEntry($eFinancialYear, $date, [['6061', \journal\Operation::DEBIT, 100.00], ['44566', \journal\Operation::DEBIT, 20.00], ['512', \journal\Operation::CREDIT, 120.00]]);

		$eOperationCharge = \journal\Operation::model()
			->select('id')
			->whereHash($hash)
			->whereAccountLabel('LIKE', '6061%')
			->get();

		// Écrit hors build() et en masse : createFromValues() ne rattache pas une ligne de TVA à sa
		// charge, ce que la saisie fait en créant les deux ensemble, et build() n'y vérifierait que
		// l'existence de l'écriture visée
		\journal\Operation::model()
			->whereHash($hash)
			->whereAccountLabel('LIKE', '44566%')
			->update(['operation' => $eOperationCharge]);

		// Le virement de TVA de la clôture, qui solde le 44566
		$this->createEntry($eFinancialYear, $eFinancialYear['endDate'], [['44566', \journal\Operation::CREDIT, 20.00], ['44551', \journal\Operation::DEBIT, 20.00]]);
		$this->createEntry($eFinancialYear, $date, [['706', \journal\Operation::CREDIT, 500.00], ['512', \journal\Operation::DEBIT, 500.00]]);

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);
		$this->setIndividual();

		// Relu après setIndividual() : les contreparties se lisent sur la forme juridique de l'exercice
		$eFinancialYear = $this->getFinancialYear();

		$sectionsBefore = $this->getIncomeBook($eFinancialYear);

		[$data, $checks] = $this->getChecks();

		$partner = array_key_first($checks['privateShare']['partners']);
		$check = ClosingLib::getPrivateShareCheck($eFinancialYear, $data, ['60610000' => [$partner => 20]]);

		$this->assertEquals(
			[['10800000', \journal\Operation::DEBIT, 24.0], ['60610000', \journal\Operation::CREDIT, 20.0], ['44566000', \journal\Operation::CREDIT, 4.0]],
			array_map(fn(array $line) => [$line['accountLabel'], $line['type'], $line['amount']], $check['entry']),
			'20 % de la charge et de la TVA déduite sur elle sortent au compte de l\'exploitant'
		);

		ClosingPrivateShareLib::writeEntry($eFinancialYear, $check['cReconciliation'], $check['entryGroups'], 'TEST part privée');

		$this->assertEquals([3, 1], $this->countPrivateShare($eFinancialYear), 'trois lignes passées sous une ligne de rapprochement');
		$this->assertEquals(-4.0, $this->getBalance($eFinancialYear, '44566'), 'le 44566 soldé par le virement se rouvre de la TVA sortie');
		$this->assertEquals(['agricultural' => [500.0, ['TEST 706']]], $sectionsBefore, 'le livre des recettes lit la vente du décor');
		$this->assertEquals($sectionsBefore, $this->getIncomeBook($eFinancialYear), 'la part privée ne change aucune recette du livre');

		[$data] = $this->getChecks();

		$check = ClosingLib::getPrivateShareCheck($eFinancialYear, $data, []);

		ClosingPrivateShareLib::writeEntry($eFinancialYear, $check['cReconciliation'], $check['entryGroups'], 'TEST part privée');

		$this->assertEquals([0, 0], $this->countPrivateShare($eFinancialYear), 'ramenée à zéro, la part privée retire son écriture et sa ligne de rapprochement');

	}

	/** Le livre des recettes de l'année de l'exercice, section par section : son total et ses écritures. */
	private function getIncomeBook(FinancialYear $eFinancialYear): array {

		return array_map(
			fn(array $section) => [$section['total'], $section['cOperation']->getColumn('description')],
			\journal\IncomeBookLib::getBook((int)substr($eFinancialYear['endDate'], 0, 4))['sections']
		);

	}

	/** Les lignes passées par la part privée du cas, et ses lignes de rapprochement. */
	private function countPrivateShare(FinancialYear $eFinancialYear): array {

		return [
			\journal\Operation::model()->whereFinancialYear($eFinancialYear)->whereDescription('TEST part privée')->count(),
			Reconciliation::model()->whereFinancialYear($eFinancialYear)->whereCheckKey(ReconciliationLib::CHECK_PRIVATE_SHARE)->count(),
		];

	}

	/** Le solde d'un compte et de ses sous-comptes sur l'exercice, débit moins crédit. */
	private function getBalance(FinancialYear $eFinancialYear, string $class): float {

		return (float)\journal\Operation::model()
			->select(['total' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount))', 'float')])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', $class.'%')
			->get()['total'];

	}

	/**
	 * Un compte courant soldé au crédit à la fin, mais débiteur pendant l'année, paraît avec son solde
	 * le plus débiteur et sa date. Un compte resté créditeur paraît sans débiteur.
	 */
	public function testAssociateAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);

		$eFinancialYear = $this->getFinancialYear();
		$class = $this->getAssociateAccount()['class'];

		$this->createEntry($eFinancialYear, $eFinancialYear['startDate'], [[$class, \journal\Operation::CREDIT, 200.00], ['512', \journal\Operation::DEBIT, 200.00]]);

		[$data, $checks] = $this->getChecks();

		$this->assertEquals(
			[[-200.0, 0.0, NULL]],
			$data['associateAccounts']->makeArray(fn(\journal\Operation $eOperation) => [$eOperation['amount'], $eOperation['debitMax'], $eOperation['debitMaxDate']]),
			'un compte resté créditeur n\'a pas de solde débiteur'
		);
		$this->assertEquals(FALSE, $checks['associateAccount']['hasDebtor'], 'aucun associé ne doit d\'argent à la structure');

		$dateDebit = date('Y-m-d', strtotime($eFinancialYear['startDate'].' +2 months'));
		$dateCredit = date('Y-m-d', strtotime($eFinancialYear['startDate'].' +4 months'));

		$this->createEntry($eFinancialYear, $dateDebit, [[$class, \journal\Operation::DEBIT, 1000.00], ['512', \journal\Operation::CREDIT, 1000.00]]);
		$this->createEntry($eFinancialYear, $dateCredit, [[$class, \journal\Operation::CREDIT, 900.00], ['512', \journal\Operation::DEBIT, 900.00]]);

		[$data, $checks] = $this->getChecks();

		$this->assertEquals(
			[[-100.0, 800.0, $dateDebit]],
			$data['associateAccounts']->makeArray(fn(\journal\Operation $eOperation) => [$eOperation['amount'], $eOperation['debitMax'], $eOperation['debitMaxDate']]),
			'créditeur à la fin, débiteur de 800 € pendant deux mois'
		);
		$this->assertEquals(TRUE, $checks['associateAccount']['hasDebtor'], 'l\'associé a dû de l\'argent à la structure');

		$monthStart = substr($eFinancialYear['startDate'], 0, 7);
		$monthDebit = substr($dateDebit, 0, 7);
		$monthCredit = substr($dateCredit, 0, 7);

		$this->assertEquals(
			[[[$monthStart => -200.0, $monthDebit => 800.0, $monthCredit => -100.0], [$monthStart => -200.0, $monthDebit => 800.0, $monthCredit => -100.0]]],
			$data['associateAccounts']->makeArray(fn(\journal\Operation $eOperation) => [$eOperation['debitMaxByMonth'], $eOperation['endByMonth']]),
			'les seuls mois écrits : remboursé le premier du mois, l\'associé ne doit rien ce mois-là'
		);

	}

	/**
	 * Un mois compte le solde de la veille de sa première écriture quand cette veille est dans le mois :
	 * un compte crédité pour la première fois en cours de mois valait zéro jusque-là, et un compte
	 * crédité de nouveau en cours de mois a d'abord porté son solde d'avant. Le premier du mois, la
	 * veille appartient au mois précédent.
	 */
	public function testAssociateAccountDayBefore(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);

		$eFinancialYear = $this->getFinancialYear();
		$class = $this->getAssociateAccount()['class'];

		$dateCredit = date('Y-m-d', strtotime($eFinancialYear['startDate'].' +11 days'));

		$this->createEntry($eFinancialYear, $dateCredit, [[$class, \journal\Operation::CREDIT, 15000.00], ['512', \journal\Operation::DEBIT, 15000.00]]);

		$dateCreditFirstDay = date('Y-m-01', strtotime($eFinancialYear['startDate'].' +2 months'));
		$dateCreditInMonth = date('Y-m-15', strtotime($eFinancialYear['startDate'].' +4 months'));

		$this->createEntry($eFinancialYear, $dateCreditFirstDay, [[$class, \journal\Operation::CREDIT, 5000.00], ['512', \journal\Operation::DEBIT, 5000.00]]);
		$this->createEntry($eFinancialYear, $dateCreditInMonth, [[$class, \journal\Operation::CREDIT, 1000.00], ['512', \journal\Operation::DEBIT, 1000.00]]);

		[$data] = $this->getChecks();

		$monthCredit = substr($dateCredit, 0, 7);
		$monthCreditFirstDay = substr($dateCreditFirstDay, 0, 7);
		$monthCreditInMonth = substr($dateCreditInMonth, 0, 7);

		$this->assertEquals(
			[[[$monthCredit => 0.0, $monthCreditFirstDay => -20000.0, $monthCreditInMonth => -20000.0], [$monthCredit => -15000.0, $monthCreditFirstDay => -20000.0, $monthCreditInMonth => -21000.0]]],
			$data['associateAccounts']->makeArray(fn(\journal\Operation $eOperation) => [$eOperation['debitMaxByMonth'], $eOperation['endByMonth']]),
			'à zéro jusqu\'au premier crédit, créditeur de 20 000 € dès le premier du mois, puis jusqu\'au 15'
		);

	}

	/**
	 * Le solde le plus débiteur de chaque mois d'un compte courant : un mois sans écriture garde le
	 * solde du mois précédent, un mois écrit prend le solde que la lecture lui donne, et un mois à venir n'a rien.
	 */
	public function testGetAssociateBars(): void {

		$eFinancialYear = new FinancialYear(['startDate' => '2026-01-01', 'endDate' => '2026-12-31']);

		$this->setClock('2026-07-12 12:00:00');

		// Créditeur de 1 000 € à l'ouverture, débiteur de 500 € un jour de mars, revenu créditeur de
		// 500 € à la fin de mars, puis débiteur de 20 € un jour de juin
		$associateBars = ClosingLib::getAssociateBars(
			$eFinancialYear,
			['2026-01' => -1000.0, '2026-03' => 500.0, '2026-05' => -450.0, '2026-06' => 20.0],
			['2026-01' => -1000.0, '2026-03' => -500.0, '2026-05' => -400.0, '2026-06' => -300.0],
		);

		$this->assertEquals(
			['2026-01' => -1000.0, '2026-02' => -1000.0, '2026-03' => 500.0, '2026-04' => -500.0, '2026-05' => -450.0, '2026-06' => 20.0, '2026-07' => -300.0, '2026-08' => NULL, '2026-09' => NULL, '2026-10' => NULL, '2026-11' => NULL, '2026-12' => NULL],
			$associateBars['months'],
			'février et avril reportés, mars débiteur, les mois à venir sans solde'
		);
		$this->assertEquals(1000.0, $associateBars['max'], 'l\'échelle est le mois le plus éloigné de zéro');
		$this->assertEquals(
			[['up' => 1.0, 'down' => 0], ['up' => 0, 'down' => 0.5], ['up' => 0.45, 'down' => 0], ['up' => 0, 'down' => 0.1], ['up' => 0, 'down' => 0]],
			[$associateBars['bars']['2026-01'], $associateBars['bars']['2026-03'], $associateBars['bars']['2026-05'], $associateBars['bars']['2026-06'], $associateBars['bars']['2026-08']],
			'au-dessus quand l\'associé est resté créditeur, au-dessous quand il a dû de l\'argent, un dixième au moins'
		);

		// Un compte ouvert en mai vaut zéro avant sa première écriture, puis garde son solde
		$associateBars = ClosingLib::getAssociateBars($eFinancialYear, ['2026-05' => 300.0], ['2026-05' => 300.0]);

		$this->assertEquals(
			[0.0, 0.0, 300.0, 300.0, 300.0, NULL],
			[$associateBars['months']['2026-01'], $associateBars['months']['2026-04'], $associateBars['months']['2026-05'], $associateBars['months']['2026-06'], $associateBars['months']['2026-07'], $associateBars['months']['2026-08']],
			'rien avant mai, la dette reportée jusqu\'au mois en cours'
		);
		$this->assertEquals(['up' => 0, 'down' => 0], $associateBars['bars']['2026-01'], 'un mois à zéro n\'a pas de barre');

	}

	/**
	 * Le point des taux de TVA, sur les quatre régimes. Une vente se lit contre la grille, un achat
	 * contre le plus haut taux seulement : 16 % sur un achat est une déduction de 80 % sur 20 %, que la
	 * ligne écrit comme un taux faute de coefficient. Le décor peut porter des lignes à revoir : les
	 * comptes se lisent avant et après les écritures du test.
	 */
	public function testVatRate(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eStructure = $this->getStructureAccounting();
			$eFinancialYear = $this->getFinancialYear();
			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			if($hasVat === FALSE) {

				$this->assertEquals(0, \journal\OperationLib::countVatRateToCheck($eStructure, $eFinancialYear), $regime.' : aucune ligne hors d\'une période assujettie');

				[, $checks] = $this->getChecks();
				$this->assertEquals([FALSE, FALSE], [isset($checks['vatRate']), isset($checks['vatFuel'])], $regime.' : ni taux ni carburant sans TVA');

				return;

			}

			$before = \journal\OperationLib::countVatRateToCheck($eStructure, $eFinancialYear);

			$this->createVatRateLine($eFinancialYear, $eFinancialYear['startDate'], '7011', 5.47);
			$this->createVatRateLine($eFinancialYear, $eFinancialYear['startDate'], '7011', 5.5);
			$this->createVatRateLine($eFinancialYear, $eFinancialYear['startDate'], '6061', 16.0);
			$this->createVatRateLine($eFinancialYear, $eFinancialYear['startDate'], '6061', 24.0);
			$this->createVatRateLine($eFinancialYear, $eFinancialYear['startDate'], '2154', 24.0);
			$this->createVatRateLine($eFinancialYear, $eFinancialYear['startDate'], '6061', 20.25);
			$this->createVatRateLine($eFinancialYear, $eFinancialYear['startDate'], '6061', 20.51);

			$count = \journal\OperationLib::countVatRateToCheck($eStructure, $eFinancialYear);
			$this->assertEquals($before + 4, $count, $regime.' : la vente à 5,47 % et les achats à 24 % et à 20,51 %, ni 5,5 % ni 16 % ni l\'arrondi à 20,25 %');

			$nJournal = \journal\OperationLib::applySearch(new \Search(['financialYear' => $eFinancialYear, 'vatRate' => TRUE]))
				->whereFinancialYear($eFinancialYear)
				->count();
			$this->assertEquals($count, $nJournal, $regime.' : le livre journal liste les lignes que le point compte');

			[, $checks] = $this->getChecks();
			$this->assertEquals(
				[ClosingLib::STATUS_WATCH, $count, TRUE],
				[$checks['vatRate']['status'], $checks['vatRate']['count'], str_ends_with($checks['vatRate']['url'], '/livre-journal?vatRate=1')],
				$regime.' : le point est à vérifier et mène au livre journal filtré'
			);

			$fuelBefore = $this->getFuelAccount($checks);

			// 16 % est un plein déduit à 80 %, seul le plein à 20 % déduit toute sa TVA
			$this->createVatRateLine($eFinancialYear, $eFinancialYear['startDate'], \account\AccountSetting::CHARGE_FUEL_ACCOUNT_CLASS, 20.0);
			$this->createVatRateLine($eFinancialYear, $eFinancialYear['startDate'], \account\AccountSetting::CHARGE_FUEL_ACCOUNT_CLASS, 16.0);

			[, $checks] = $this->getChecks();
			$fuelAfter = $this->getFuelAccount($checks);

			$this->assertEquals(
				[ClosingLib::STATUS_INFO, $fuelBefore['count'] + 1, round($fuelBefore['debit'] + 100.0, 2)],
				[$checks['vatFuel']['status'], $fuelAfter['count'], $fuelAfter['debit']],
				$regime.' : le plein à 20 % entre au point du carburant, pas celui à 16 %'
			);

		});

	}

	/**
	 * Une ligne hors d'une période assujettie n'est pas signalée : l'assujettissement se lit à la date de
	 * l'écriture, et un exercice peut en changer.
	 */
	public function testVatRateOutsideTaxablePeriod(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();
		$change = date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 1 month'));

		// Écrit hors build() : il y vérifierait la date d'effet contre le jour, et le test a besoin d'une
		// date d'effet fixée par l'exercice
		foreach([$eFinancialYear['startDate'] => TRUE, $change => FALSE] as $effectiveAt => $hasVat) {
			$eConfigurationHistory = new \structure\ConfigurationHistory([
				'structure' => $this->eStructure,
				'field' => 'hasVat',
				'value' => ['hasVat' => $hasVat],
				'effectiveAt' => $effectiveAt,
			]);
			\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);
		}

		$this->assertEquals(
			[[$eFinancialYear['startDate'], date('Y-m-d', strtotime($change.' - 1 day'))]],
			\structure\ConfigurationLib::getHasVatPeriods($eStructure, $eFinancialYear['startDate'], $eFinancialYear['endDate']),
			'une seule période assujettie, jusqu\'à la veille du changement'
		);

		$before = \journal\OperationLib::countVatRateToCheck($eStructure, $eFinancialYear);

		$this->createVatRateLine($eFinancialYear, $eFinancialYear['startDate'], '7011', 5.47);
		$this->createVatRateLine($eFinancialYear, $change, '7011', 5.47);

		$this->assertEquals($before + 1, \journal\OperationLib::countVatRateToCheck($eStructure, $eFinancialYear), 'seule la vente de la période assujettie est signalée');

	}

	/** La ligne du compte de carburant au point, à zéro quand le décor n'en a pas. */
	private function getFuelAccount(array $checks): array {

		$accountLabel = \account\AccountLabelLib::pad(\account\AccountSetting::CHARGE_FUEL_ACCOUNT_CLASS);
		$accountEmpty = ['accountLabel' => $accountLabel, 'count' => 0, 'debit' => 0.0];

		// Le point ne s'ouvre que sur un plein déduit en entier
		if(isset($checks['vatFuel']) === FALSE) {
			return $accountEmpty;
		}

		foreach($checks['vatFuel']['accounts'] as $account) {
			if($account['accountLabel'] === $accountLabel) {
				return $account;
			}
		}

		return $accountEmpty;

	}

	/** Une ligne au taux voulu, posée comme une écriture créée par le produit (origine `create`). */
	private function createVatRateLine(FinancialYear $eFinancialYear, string $date, string $class, float $vatRate): void {

		$this->openAccount($class, 'Compte '.$class.' du décor');

		\journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'date' => $date,
			'paymentDate' => NULL,
			'description' => 'TEST '.$class,
			'document' => 'TEST-'.$class,
			'amount' => 100.00,
			'type' => str_starts_with($class, '7') ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
			'vatRate' => $vatRate,
		]);

	}

	/**
	 * Les points comme la page les prépare, indexés par clé, et les données qui les portent : ceux de
	 * l'exercice du jour, ou de celui qu'on lit après sa fin.
	 */
	private function getChecks(FinancialYear $eFinancialYear = new FinancialYear()): array {

		if($eFinancialYear->empty()) {
			$eFinancialYear = $this->getFinancialYear();
		}

		$eStructure = $this->getStructureAccounting();
		$eStructure['eFinancialYear'] = $eFinancialYear;

		$data = ClosingLib::getChecksData($eStructure, $eFinancialYear);
		$checks = [];

		foreach(ClosingLib::getChecks($eStructure, $eFinancialYear, $data) as $check) {
			$checks[$check['key']] = $check;
		}

		return [$data, $checks];

	}

	/** Une écriture d'OD par ligne, au premier jour de l'exercice, sur un compte ouvert au besoin. */
	private function createOperations(array $lines): void {

		$eFinancialYear = $this->getFinancialYear();

		foreach($lines as $line) {
			$this->createEntry($eFinancialYear, $eFinancialYear['startDate'], [$line]);
		}

	}

	/** Une écriture d'OD à ce jour, ses lignes sous un même hash, sur des comptes ouverts au besoin. */
	private function createEntry(FinancialYear $eFinancialYear, string $date, array $lines): string {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach($lines as [$class, $type, $amount]) {

			$this->openAccount($class, 'Compte '.$class.' du décor');

			\journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => $date,
				'paymentDate' => NULL,
				'description' => 'TEST '.$class,
				'document' => 'TEST-'.$class,
				'amount' => $amount,
				'type' => $type,
				'vatRate' => 0,
			]);

		}

		return $hash;

	}

	/** L'exercice du jour passé en entreprise individuelle, comme l'écran des réglages l'écrit. */
	private function setIndividual(): void {

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYear['eOld'] = clone $eFinancialYear;

		// La page des réglages charge le nombre d'écritures, que update() lit pour figer les dates
		$eFinancialYear['nOperation'] = \journal\OperationLib::countByFinancialYear($eFinancialYear);

		$fw = new \FailWatch();

		$eFinancialYear->build(['legalCategory'], ['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL]);

		$fw->validate();

		FinancialYearLib::update($eFinancialYear, ['legalCategory']);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Le plan de comptes de l'exercice du jour, écrit en base comme `setAccountingMode()`. */
	private function setPlan(string $plan): void {

		// Écrit hors build() et hors FinancialYearLib::update() : changer de plan par l'écran remplace tout
		// le plan de comptes, quand le test lit les mêmes comptes et les mêmes écritures sous les trois plans.
		FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update(['plan' => $plan]);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Une immobilisation en cours, enregistrée à cette date. */
	private function createAssetInProgress(string $description, string $createdAt): void {

		// Écrit hors build() et hors AssetLib::create() : build() efface la date d'acquisition d'une
		// immobilisation en cours (étape `inProgress` d'Asset::properties()) et la date d'enregistrement
		// se pose à l'insertion. L'ancienneté que le point mesure ne se fabrique qu'en écrivant createdAt.
		$eAsset = new \asset\Asset([
			'accountNumber' => '231',
			'accountLabel' => \account\AccountLabelLib::pad('231'),
			'value' => 1000.0,
			'residualValue' => 0.0,
			'description' => $description,
			'economicMode' => \asset\Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => \asset\Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'isExcess' => FALSE,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'status' => \asset\Asset::WAITING,
			'createdBy' => \asset\AssetFixtureTest::getUserByStructure($this->eStructure),
			'createdAt' => $createdAt.' 12:00:00',
		]);

		\asset\Asset::model()->insert($eAsset);

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Écrit hors build() : il n'y vérifierait que la présence de la valeur (Configuration::properties(),
		// étape `required`), que le test pose toujours.
		$this->hasVatSaved ??= \structure\Structure::getConnected()->conf()['hasVat'];

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
