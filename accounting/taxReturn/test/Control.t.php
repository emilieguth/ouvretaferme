<?php
namespace taxReturn;

/**
 * Les contrôles de la liasse (lot 5, bout 1) : bloquants et alertes tirés d'une liasse calculée
 * (R110 à R116).
 *
 * Les règles pures (clé du SIRET, ce qui manque à un associé, libellé d'une case) se vérifient sans
 * base. `ControlLib::get()` se vérifie sur la liasse de F5 (`FixtureLib`) en 2026, lue par
 * `getData()` dans la transaction d'AccountingTest, puis retouchée en mémoire pour poser chaque cas :
 * aucun contrôle n'écrit, et une liasse réelle porte toutes les clés que `get()` lit.
 *
 * L'assujettissement entre dans les contrôles par GA (R111.5) : une structure non assujettie n'a
 * aucune déclaration à attendre et ne doit jamais être bloquée par elle. La tenue n'entre pas dans la
 * liasse, mais le parcours des quatre régimes la fait varier quand même, pour que l'oubli se voie.
 *
 * Lancement : dev/test package=taxReturn file=Control
 */
class ControlTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** Le siège de La Poste respecte Luhn, un de ses établissements seulement la somme divisible par 5 */
	const SIRET_POSTE_HEAD = '35600000000048';
	const SIRET_POSTE_BRANCH = '35600000049837';

	/** La France, parmi les pays de \user\UserSetting::COUNTRY_FRANCE */
	const FRANCE = 75;

	private function getTaxReturnData(bool $hasVat = TRUE): array {

		$eFinancialYear = $this->financialYearByYear('2026');

		return TaxReturnLib::getData($this->getStructure(), $eFinancialYear, $hasVat, TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($this->getStructure(), $eFinancialYear)));

	}

	/** `getData()` lit l'identité de la structure (dénomination, adresse, SIRET), que l'élément d'AccountingTest ne charge pas */
	private function getStructure(): \structure\Structure {

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

	}

	/**
	 * Une pièce sur l'exercice 2026 de F5 : un débit, puis un crédit par montant de $creditAmounts,
	 * comme un inventaire qui écrit deux lignes de contrepartie pour un seul compte de stock.
	 */
	private function createPiece(string $debitAccountNumber, string $creditAccountNumber, float ...$creditAmounts): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		$lines = [[\journal\Operation::DEBIT, $debitAccountNumber, array_sum($creditAmounts)]];

		foreach($creditAmounts as $amount) {
			$lines[] = [\journal\Operation::CREDIT, $creditAccountNumber, $amount];
		}

		foreach($lines as [$type, $accountNumber, $amount]) {

			\journal\OperationLib::createFromValues([
				'financialYear' => $this->financialYearByYear('2026')['id'],
				'date' => '2026-12-31',
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'journalCode' => \journal\JournalCodeLib::getById(1)['id'],
				'hash' => $hash,
				'description' => 'Inventaire des avances aux cultures',
				'type' => $type,
				'amount' => $amount,
			]);

		}

	}

	/**
	 * e10 : une variation d'avances aux cultures passée au 603 reste en ET, et l'alerte le dit en regard
	 * de la case. La même variation passée au 7135, ou un 603 sans avance aux cultures dans sa pièce, ne
	 * lève rien.
	 */
	public function testCropAdvances(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->assertEquals([], TaxReturnLib::getCropAdvancesGap($eFinancialYear), 'F5 ne porte aucune avance aux cultures au 603 en 2026');

		$this->createPiece('3115', '7135', 400.0);
		$this->createPiece('3112', '603', 250.0);

		$this->assertEquals([], TaxReturnLib::getCropAdvancesGap($eFinancialYear), 'ni un 7135, ni un 603 face à des animaux');

		$this->createPiece('3115', '603', 500.0);

		$gap = TaxReturnLib::getCropAdvancesGap($eFinancialYear);
		$this->assertEquals(['amount' => -500.0], $gap, 'la ligne du 603, au crédit, dans la pièce du 3115');

		$data = $this->getTaxReturnData();
		$control = $this->find($data['controls'], 'cropAdvances');

		$this->assertEquals([ControlLib::ALERT, 'ET', 500], [$control['level'], $control['case'], $control['amount']], 'une alerte en regard de ET');

		$text = new ControlUi()->getPdf([$control], [], FALSE);
		$this->assertTrue(str_contains($text, s("Extournez ces écritures, puis passez-les de nouveau au compte 7135.")), 'qui dit quoi faire');

		$this->createPiece('3114', '603', 100.0, 200.0);

		$this->assertEquals(['amount' => -800.0], TaxReturnLib::getCropAdvancesGap($eFinancialYear), 'les deux lignes de 603 d\'une même pièce s\'ajoutent');

		$this->createPiece('603', '3115', 500.0);
		$this->createPiece('603', '3114', 300.0);

		$this->assertEquals([], TaxReturnLib::getCropAdvancesGap($eFinancialYear), 'les écritures extournées comme l\'alerte le demande ne lèvent plus rien');

	}

	/**
	 * e10 : l'extourne d'inventaire que l'ouverture écrit (OpeningLib::getReversableData()) partage le
	 * hash des à-nouveaux, mais c'est une variation de l'exercice. Elle lève l'alerte (décision
	 * du 29/09/2026), et l'à-nouveau du 3115 qui l'accompagne n'y compte pas.
	 */
	public function testCropAdvancesOpeningReversal(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED);

		$lines = [
			[\journal\Operation::DEBIT, '3115', 500.0, TRUE],
			[\journal\Operation::CREDIT, '101', 500.0, TRUE],
			[\journal\Operation::DEBIT, '603', 500.0, FALSE],
			[\journal\Operation::CREDIT, '3115', 500.0, FALSE],
		];

		foreach($lines as [$type, $accountNumber, $amount, $isOpening]) {

			$eOperation = \journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'date' => '2026-01-01',
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'journalCode' => \journal\JournalCodeLib::getById(1)['id'],
				'hash' => $hash,
				'description' => 'Ouverture de l\'exercice',
				'type' => $type,
				'amount' => $amount,
			]);

			// build() ne construit pas isOpening : seule l'ouverture le pose (OpeningLib), et le décor
			// reproduit ce qu'elle écrit, un à-nouveau marqué et une extourne qui ne l'est pas
			\journal\Operation::model()->update($eOperation, ['isOpening' => $isOpening]);

		}

		$this->assertEquals(['amount' => 500.0], TaxReturnLib::getCropAdvancesGap($eFinancialYear), 'l\'extourne du 603, au débit, sous le hash des à-nouveaux');

	}

	private function getAdministrator(): \user\User {

		return \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get()['user'];

	}

	private function getCodes(array $controls): array {
		return array_column($controls, 'code');
	}

	private function getChargeTransfers(array $controls): array {

		$chargeTransfers = array_filter($controls, fn($control) => $control['code'] === 'chargeTransfer');

		return array_values(array_map(fn($control) => [$control['level'], $control['case'], $control['gap']], $chargeTransfers));

	}

	private function find(array $controls, string $code): array {

		foreach($controls as $control) {
			if($control['code'] === $code) {
				return $control;
			}
		}

		return [];

	}

	/** Le contrôle attendu, ou un échec qui le nomme : sa lecture ne doit pas interrompre le fichier */
	private function expect(array $controls, string $code): array {

		$control = $this->find($controls, $code);

		if($control === []) {
			$this->assertFail('le contrôle '.$code.' est absent');
			return ['code' => $code, 'level' => NULL, 'case' => NULL, 'key' => NULL, 'associate' => new Associate(), 'amount' => NULL, 'gap' => NULL];
		}

		return $control;

	}

	/** Contrôles 030 et 031 : quatorze chiffres et une clé de Luhn, espaces tolérés. */
	public function testSiretKey(): void {

		$this->assertEquals(TRUE, TaxReturnLib::checkSiretKey('00000005900014'), 'un SIRET à clé juste passe');
		$this->assertEquals(TRUE, TaxReturnLib::checkSiretKey('000 000 059 00014'), 'les espaces de la saisie sont tolérés');
		$this->assertEquals(FALSE, TaxReturnLib::checkSiretKey('00000005900015'), 'un chiffre changé fausse la clé');
		$this->assertEquals(FALSE, TaxReturnLib::checkSiretKey('0000000590001'), 'treize chiffres ne font pas un SIRET');
		$this->assertEquals(FALSE, TaxReturnLib::checkSiretKey('0000000590001A'), 'une lettre non plus');
		$this->assertEquals(FALSE, TaxReturnLib::checkSiretKey('00000000000000'), 'quatorze zéros passent Luhn, et le contrôle 08B les rejette');
		$this->assertEquals(FALSE, TaxReturnLib::checkSiretKey('00000000000018'), 'un SIREN de neuf zéros aussi, quel que soit l\'établissement');
		$this->assertEquals(FALSE, TaxReturnLib::checkSirenKey('000000000'), 'neuf zéros ne font pas un SIREN');

	}

	/** L'exception de La Poste : son siège passe par Luhn, ses établissements par la somme divisible par 5. */
	public function testSiretKeyPoste(): void {

		$this->assertEquals(TRUE, TaxReturnLib::checkSiretKey(self::SIRET_POSTE_HEAD), 'le siège de La Poste passe par Luhn');
		$this->assertEquals(TRUE, TaxReturnLib::checkSiretKey(self::SIRET_POSTE_BRANCH), 'un établissement passe par la somme de ses chiffres');
		$this->assertEquals(FALSE, TaxReturnLib::checkSiretKey('35600000049838'), 'une somme qui n\'est pas multiple de 5 est refusée');
		$this->assertEquals(FALSE, TaxReturnLib::checkSiretKey('12300000049837'), 'la somme divisible par 5 ne vaut que pour La Poste');

	}

	/** Contrôle 049 : l'identité et la naissance, le département seulement pour une naissance en France. */
	public function testAssociateMissing(): void {

		$eAssociate = new Associate([
			'lastName' => 'Dupont',
			'firstNames' => 'Jean',
			'birthDate' => '1980-05-12',
			'birthCity' => 'Aurillac',
			'birthDepartment' => NULL,
			'birthCountry' => new \user\Country(['id' => self::FRANCE]),
		]);

		$this->assertEquals(['birthDepartment'], ControlLib::getAssociateMissing($eAssociate), 'né en France, le département manque');

		$eAssociate['birthCountry'] = $this->getForeignCountry();

		$this->assertEquals([], ControlLib::getAssociateMissing($eAssociate), 'né ailleurs, le département n\'est pas demandé');

		$eAssociate['lastName'] = NULL;
		$eAssociate['birthCountry'] = new \user\Country();

		$this->assertEquals(['lastName', 'birthCountry'], ControlLib::getAssociateMissing($eAssociate), 'les manques suivent l\'ordre de la fiche');

	}

	/** R111.1, R112 : un résultat à 0 se dépose, une liasse sans FS, FT ni D-1-1 bloque. */
	public function testResult(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$data = $this->getTaxReturnData();

		$data['result']['cases']['FS']['value'] = 0;
		$data['result']['cases']['FT']['value'] = NULL;
		$data['declaration']['cases'][DeclarationLib::RESULT_PROFIT]['value'] = NULL;

		$this->assertEquals(FALSE, $data['isEmpty'], 'la liasse de départ porte des écritures');
		$this->assertEquals(FALSE, in_array('result', $this->getCodes(ControlLib::get($eFinancialYear, $data)), TRUE), 'un résultat nul ne bloque pas');

		// CL-168 : sur un dossier repris sans écriture, un résultat saisi à la main se dépose
		$data['isEmpty'] = TRUE;

		$this->assertEquals(FALSE, in_array('result', $this->getCodes(ControlLib::get($eFinancialYear, $data)), TRUE), 'un résultat saisi sur une liasse sans écriture ne bloque pas');

		$data['isEmpty'] = FALSE;
		$data['result']['cases']['FS']['value'] = NULL;

		$controls = ControlLib::get($eFinancialYear, $data);

		$this->assertEquals(ControlLib::BLOCKING, $this->expect($controls, 'result')['level'], 'aucun des trois bloque');
		$this->assertEquals(TRUE, ControlLib::hasBlocking($controls), 'et la liasse ne se dépose pas');

	}

	/**
	 * R111.8, Y14 : les créances et les dettes d'une tenue de trésorerie se constatent à la clôture (article
	 * 74, a du CGI). Avant la date de fin, la liasse ne se dépose pas, le produit ne proposant pas le dépôt
	 * provisoire que le contrôle 018 admet ; après, elle se dépose avec une alerte tant que l'exercice n'est pas clos.
	 */
	public function testCashAccounting(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$eFinancialYear['accountingType'] = \financialYear\FinancialYear::CASH;
		$eFinancialYear['status'] = \financialYear\FinancialYear::OPEN;
		$eFinancialYear['closeDate'] = NULL;
		$eFinancialYear['endDate'] = '2026-12-31';

		$this->setClock('2026-12-30 10:00:00');

		$control = $this->expect(ControlLib::get($eFinancialYear, $data), 'cashAccounting');
		$this->assertEquals([ControlLib::BLOCKING, 'BC'], [$control['level'], $control['case']], 'avant la date de fin, le dépôt est bloqué');
		$this->assertEquals([], $this->find(ControlLib::get($eFinancialYear, $data), 'cashAccountingUnclosed'), 'sans l\'alerte');

		// Le jour de la date de fin, Deposit::acceptCreate() accepte le dépôt
		$this->setClock('2026-12-31 10:00:00');

		$controls = ControlLib::get($eFinancialYear, $data);
		$this->assertEquals([], $this->find($controls, 'cashAccounting'), 'la date de fin passée, plus rien ne bloque');
		$control = $this->expect($controls, 'cashAccountingUnclosed');
		$this->assertEquals([ControlLib::ALERT, 'BC'], [$control['level'], $control['case']], 'une alerte demande les créances et les dettes à la date de clôture');

		$eFinancialYear['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYear['closeDate'] = '2027-01-31';
		$controls = ControlLib::get($eFinancialYear, $data);
		$this->assertEquals([], array_merge($this->find($controls, 'cashAccounting'), $this->find($controls, 'cashAccountingUnclosed')), 'clos, les créances et les dettes sont constatées');

		$eFinancialYear['accountingType'] = \financialYear\FinancialYear::ACCRUAL;
		$eFinancialYear['status'] = \financialYear\FinancialYear::OPEN;
		$eFinancialYear['closeDate'] = NULL;
		$controls = ControlLib::get($eFinancialYear, $data);
		$this->assertEquals([], array_merge($this->find($controls, 'cashAccounting'), $this->find($controls, 'cashAccountingUnclosed')), 'à l\'engagement, rien à attendre de la clôture');

	}

	/** Contrôles 030 et 031 sur la liasse : absent ou à clé fausse bloque, juste ne dit rien. */
	public function testSiret(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$data['declaration']['cases'][DeclarationLib::SIRET]['value'] = '00000005900014';
		$this->assertEquals([], $this->find(ControlLib::get($eFinancialYear, $data), 'siret'), 'un SIRET juste ne se signale pas');

		$data['declaration']['cases'][DeclarationLib::SIRET]['value'] = '00000005900015';
		$this->assertEquals('00000005900015', $this->expect(ControlLib::get($eFinancialYear, $data), 'siret')['gap'], 'une clé fausse bloque et porte la saisie');

		$data['declaration']['cases'][DeclarationLib::SIRET]['value'] = NULL;
		$this->assertEquals(ControlLib::BLOCKING, $this->expect(ControlLib::get($eFinancialYear, $data), 'siret')['level'], 'un SIRET absent bloque');

	}

	/** Y3 et Y20 : 169 et l'impôt sur les bénéfices bloquent en nommant leurs comptes, les comptes nus et la liaison alertent, tout 79 sur un exercice ouvert depuis l'ANC 2022-06. */
	public function testAccounts(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$data['gaps']['bondPremium'] = ['16900000' => 120.4];
		$data['gaps']['corporateTax'] = ['69500000' => 4500.0, '69900000' => -300.0];
		$data['gaps']['bare'] = ['28100000' => 'AR'];
		$data['gaps']['chargeTransfer'] = ['79100000' => 'EN', '79600000' => 'FE'];
		$data['gaps']['liaison'] = ['18100000' => -300.0];

		$controls = ControlLib::get($eFinancialYear, $data);

		$control = $this->expect($controls, 'bondPremium');
		$this->assertEquals([ControlLib::BLOCKING, 120, ['16900000' => 120.4]], [$control['level'], $control['amount'], $control['gap']], '169 bloque');

		$control = $this->expect($controls, 'corporateTax');
		$this->assertEquals([ControlLib::BLOCKING, NULL], [$control['level'], $control['amount']], 'deux comptes de sens différents n\'ont pas de montant');

		$control = $this->expect($controls, 'bare');
		$this->assertEquals([ControlLib::ALERT, 'AR', ['28100000']], [$control['level'], $control['case'], $control['gap']], 'un compte nu demande la ventilation');

		$this->assertEquals([
			[ControlLib::ALERT, 'EN', ['79100000']],
			[ControlLib::ALERT, 'FE', ['79600000']],
		], $this->getChargeTransfers($controls), 'depuis l\'ANC 2022-06, chaque transfert de charges demande son reclassement, sous sa case');

		$eFinancialYearOld = clone $eFinancialYear;

		$eFinancialYearOld['startDate'] = '2024-12-31';
		$this->assertEquals([], $this->getChargeTransfers(ControlLib::get($eFinancialYearOld, $data)), 'avant l\'ANC 2022-06, le transfert de charges a encore sa place au plan et garde sa case sans alerte');

		$eFinancialYearOld['startDate'] = TaxReturnLib::CHARGE_TRANSFER_FROM;
		$this->assertEquals(2, count($this->getChargeTransfers(ControlLib::get($eFinancialYearOld, $data))), 'un exercice ouvert le 1er janvier 2025 relève de l\'ANC 2022-06');

		$control = $this->expect($controls, 'liaison');
		$this->assertEquals([ControlLib::ALERT, 'CS', 300], [$control['level'], $control['case'], $control['amount']]);

		$codes = $this->getCodes($controls);
		$this->assertTrue(array_search('corporateTax', $codes) < array_search('bare', $codes), 'les bloquants d\'abord');

	}

	/** Y16 : une cession d'un 212 ou d'un 217 et une moins-value à court terme sans amortissement déduit alertent, sans bloquer. */
	public function testDisposalNature(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$data['gaps']['disposalNature'] = ['count' => 1, 'accounts' => ['21200000']];
		$data['gaps']['disposalDeferred'] = ['count' => 1, 'amount' => 20000];

		$controls = ControlLib::get($eFinancialYear, $data);

		$nature = $this->expect($controls, 'disposalNature');
		$deferred = $this->expect($controls, 'disposalDeferred');

		$this->assertEquals([ControlLib::ALERT, NULL], [$nature['level'], $nature['amount']], 'la nature attend l\'expert, sans montant');
		$this->assertEquals([ControlLib::ALERT, 20000], [$deferred['level'], $deferred['amount']], 'les moins-values à court terme concernées');

		$pdf = new ControlUi()->getPdf([$nature, $deferred], [], FALSE);

		foreach(['du compte 21200000', 'Des amortissements différés la diminueraient'] as $text) {
			$this->assertEquals(TRUE, str_contains($pdf, $text), 'le texte se rend : '.$text);
		}

	}

	/** Audit du 14/10/2026 : une cession sans date d'acquisition ni de mise en service bloque le dépôt sous son propre motif. */
	public function testUndated(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$data['gaps']['undated'] = 2;

		$controlsUndated = array_values(array_filter(ControlLib::get($eFinancialYear, $data), fn($control) => $control['code'] === 'undated'));

		$this->assertEquals([ControlLib::BLOCKING], array_column($controlsUndated, 'level'), 'un bloquant pour toutes les cessions sans date');

		$pdf = new ControlUi()->getPdf($controlsUndated, [], FALSE);
		$this->assertEquals(TRUE, str_contains($pdf, '2 cessions du registre n\'ont ni date d\'acquisition ni date de mise en service.'), 'le texte compte les cessions');

		$this->assertEquals([], array_filter(ControlLib::get($eFinancialYear, $this->getTaxReturnData()), fn($control) => $control['code'] === 'undated'), 'aucun bloquant quand chaque cession a sa date');

	}

	/** Audit du 14/10/2026 : un bien cédé, acheté au micro et mis en service au réel, alerte avec ses deux dates. */
	public function testDisposalStartReal(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$data['gaps']['disposalStartReal'] = [
			['description' => 'Tracteur', 'acquisitionDate' => '2023-06-01', 'startDate' => '2024-03-01'],
			['description' => 'Pulvérisateur', 'acquisitionDate' => '2023-09-01', 'startDate' => '2024-02-01'],
		];

		$controls = ControlLib::get($eFinancialYear, $data);
		$controlsStartReal = array_values(array_filter($controls, fn($control) => $control['code'] === 'disposalStartReal'));

		$this->assertEquals([ControlLib::ALERT, ControlLib::ALERT], array_column($controlsStartReal, 'level'), 'une alerte par bien');

		$pdf = new ControlUi()->getPdf([$controlsStartReal[0]], [], FALSE);
		$this->assertEquals([TRUE, TRUE, TRUE], [str_contains($pdf, 'Tracteur'), str_contains($pdf, '01/06/2023'), str_contains($pdf, '01/03/2024')], 'le bien et ses deux dates');

		$this->assertEquals([], array_filter(ControlLib::get($eFinancialYear, $this->getTaxReturnData()), fn($control) => $control['code'] === 'disposalStartReal'), 'aucune alerte sans un tel bien');

	}

	/** Bout F de l'audit du 14/10/2026 : une liasse de l'exercice du sinistre déposée avec l'indemnité alerte dans l'exercice de l'accord, sans bloquer. */
	public function testDisposalIndemnityDeposited(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$data['gaps']['disposalIndemnityDeposited'] = [
			['description' => 'Tracteur', 'date' => '2026-02-10', 'lossDate' => '2025-06-30'],
		];

		$controls = array_values(array_filter(ControlLib::get($eFinancialYear, $data), fn($control) => $control['code'] === 'disposalIndemnityDeposited'));

		$this->assertEquals([ControlLib::ALERT], array_column($controls, 'level'), 'une alerte, pas un bloquant');

		$pdf = new ControlUi()->getPdf($controls, [], FALSE);
		$this->assertEquals([TRUE, TRUE, TRUE], [str_contains($pdf, 'Tracteur'), str_contains($pdf, '30/06/2025'), str_contains($pdf, '10/02/2026')], 'le bien, le sinistre et l\'accord');

		$this->assertEquals([], array_filter(ControlLib::get($eFinancialYear, $this->getTaxReturnData()), fn($control) => $control['code'] === 'disposalIndemnityDeposited'), 'aucune alerte sans une telle liasse');

	}

	/** R111.6, R113 : un écart dû aux seuls arrondis est une alerte, tout autre bloque, même d'un euro. */
	public function testBalance(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$data['gaps']['balance'] = ['assets' => 100, 'liabilities' => 101, 'difference' => 1, 'isRounding' => TRUE, 'accounts' => []];
		$controls = ControlLib::get($eFinancialYear, $data);
		$control = $this->expect($controls, 'balanceRounding');

		$this->assertEquals(ControlLib::ALERT, $control['level'], 'les montants exacts équilibrés, une alerte');
		$this->assertEquals('CP', $control['case'], 'qui vise le total du passif');
		$this->assertEquals([], $this->find($controls, 'balance'), 'et aucun blocage');

		$data['gaps']['balance']['isRounding'] = FALSE;
		$codes = $this->getCodes(ControlLib::get($eFinancialYear, $data));

		$this->assertEquals(TRUE, in_array('balance', $codes, TRUE), 'un euro qui ne vient pas des arrondis bloque');
		$this->assertEquals(FALSE, in_array('balanceRounding', $codes, TRUE), 'et n\'est plus annoncé comme un arrondi');

		// Des comptes hors de toute case expliquent l'écart : balance les nomme et mène à leur liste, sans alerte unclassified
		$data['gaps']['balance'] = ['assets' => 100, 'liabilities' => 1300, 'difference' => 1200, 'isRounding' => FALSE, 'accounts' => ['70000000' => -1200.0]];
		$data['gaps']['unclassified'] = [];
		$controls = ControlLib::get($eFinancialYear, $data);
		$control = $this->expect($controls, 'balance');

		$this->assertEquals([ControlLib::BLOCKING, NULL, 1200], [$control['level'], $control['case'], $control['amount']], 'le contrôle bloque sans viser CP, la case des comptes ne se devinant pas');
		$this->assertEquals([], $this->find($controls, 'unclassified'), 'l\'écart ne se dit qu\'une fois');

		$pdf = new ControlUi()->getPdf([$control], ['70000000' => 'Ventes'], FALSE);

		foreach(['Le solde du compte 70000000 Ventes ('.\util\TextUi::money(1200.0).')', 'n\'entre dans aucune case', 'Ventilez-le sur un compte plus précis', 'Comptes non classés'] as $text) {
			$this->assertEquals(TRUE, str_contains($pdf, $text), 'le texte se rend : '.$text);
		}

		$html = new ControlUi()->get($this->getStructure(), $eFinancialYear, [$control], FALSE, ['70000000' => 'Ventes'], TRUE);
		$this->assertEquals(TRUE, str_contains($html, 'href="#tax-return-unclassified"'), 'la ligne mène à la liste des comptes non classés');

		// Un rabais resté en 709 relève de la même alerte que les ventes restées en 701, montant négatif compris
		$data['gaps']['sales'] = -17;
		$control = $this->expect(ControlLib::get($eFinancialYear, $data), 'sales');

		$this->assertEquals([ControlLib::ALERT, -17], [$control['level'], $control['amount']]);
		$this->assertEquals(TRUE, str_contains(new ControlUi()->getPdf([$control], [], FALSE), 'Des ventes ou des rabais sont restés aux comptes 701 ou 709'), 'le texte nomme les deux comptes');

	}

	/** R111.2 : un associé incomplet bloque une société, une entreprise individuelle ne compte pas ses associés. */
	public function testAssociate(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$data['cAssociate'] = new \Collection([
			1 => new Associate([
				'id' => 1,
				'type' => Associate::NATURAL,
				'lastName' => NULL,
				'firstNames' => 'Jean',
				'birthDate' => '1980-05-12',
				'birthCity' => 'Aurillac',
				'birthDepartment' => '15',
				'birthCountry' => new \user\Country(['id' => self::FRANCE]),
			]),
			2 => new Associate([
				'id' => 2,
				'type' => Associate::LEGAL,
				'siren' => '123456789',
				'country' => new \user\Country(['id' => self::FRANCE]),
			]),
			3 => new Associate([
				'id' => 3,
				'type' => Associate::LEGAL,
				'siren' => NULL,
				'country' => new \user\Country(['id' => self::FRANCE]),
			]),
			4 => new Associate([
				'id' => 4,
				'type' => Associate::LEGAL,
				'siren' => NULL,
				'country' => $this->getForeignCountry(),
			]),
			5 => new Associate([
				'id' => 5,
				'type' => Associate::NATURAL,
				'lastName' => 'Martin',
				'firstNames' => 'Anne',
				'birthDate' => '1978-02-03',
				'birthCity' => 'Liège',
				'birthDepartment' => NULL,
				'birthCountry' => $this->getForeignCountry(),
			]),
		]);
		$data['shares']['associates'] = [1 => [], 2 => [], 3 => [], 4 => [], 5 => []];

		$data['declaration']['isCompany'] = TRUE;

		$controls = ControlLib::get($eFinancialYear, $data);

		$this->assertEquals(['lastName'], $this->expect($controls, 'associate')['gap'], 'le nom manque');
		$this->assertEquals(1, $this->expect($controls, 'associate')['associate']['id'], 'sur la personne physique');
		$this->assertEquals(2, $this->expect($controls, 'associateSiren')['associate']['id'], 'et le SIREN à clé fausse de la personne morale bloque');
		$this->assertEquals(ControlLib::BLOCKING, $this->expect($controls, 'associateSiren')['level']);
		$this->assertEquals(3, $this->expect($controls, 'associateSirenMissing')['associate']['id'], 'un SIREN absent se signale sans bloquer, aucun contrôle de la DGFiP ne l\'exige sur la 2139-Ter');
		$this->assertEquals(ControlLib::ALERT, $this->expect($controls, 'associateSirenMissing')['level']);
		$this->assertEquals([3], $this->getAssociateIds($controls, 'associateSirenMissing'), 'I13 : une personne morale établie hors de France n\'a pas de SIREN à signaler');
		$this->assertEquals([1], $this->getAssociateIds($controls, 'associate'), 'Y13 : née hors de France, une fiche sans département n\'est pas incomplète');
		$this->assertEquals([5], $this->getAssociateIds($controls, 'associateBornAbroad'), 'mais son département vide se signale');
		$this->assertEquals(ControlLib::ALERT, $this->expect($controls, 'associateBornAbroad')['level'], 'sans bloquer, faute de convention lue');

		$data['declaration']['isCompany'] = FALSE;

		$codes = $this->getCodes(ControlLib::get($eFinancialYear, $data));

		$this->assertEquals([], array_values(array_intersect(['associate', 'associateSiren', 'associateSirenMissing', 'associateBornAbroad'], $codes)), 'une entreprise individuelle ne contrôle pas ses associés');

	}

	/**
	 * B9, E10 : la part d'un associé passible de l'impôt sur les sociétés se redétermine selon les règles de cet impôt
	 * (article 238 bis K, I du CGI). Rien ne dit qu'une personne morale y est soumise, donc toutes reçoivent l'alerte,
	 * et sa catégorie juridique n'y change rien.
	 */
	public function testSharesCorporateTax(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$data['cAssociate'] = new \Collection([
			1 => new Associate([
				'id' => 1,
				'type' => Associate::NATURAL,
				'lastName' => 'Martin',
				'firstNames' => 'Anne',
				'birthDate' => '1978-02-03',
				'birthCity' => 'Aurillac',
				'birthDepartment' => '15',
				'birthCountry' => new \user\Country(['id' => self::FRANCE]),
			]),
			// 5710, une SAS, ordinairement à l'impôt sur les sociétés
			2 => new Associate([
				'id' => 2,
				'type' => Associate::LEGAL,
				'legalCategory' => 5710,
				'legalName' => 'Recette SAS',
				'siren' => '000000059',
				'country' => new \user\Country(['id' => self::FRANCE]),
			]),
			// 6598, une EARL, ordinairement à l'impôt sur le revenu, alertée quand même faute de savoir si elle a opté
			3 => new Associate([
				'id' => 3,
				'type' => Associate::LEGAL,
				'legalCategory' => 6598,
				'legalName' => 'Recette EARL',
				'siren' => '000000059',
				'country' => new \user\Country(['id' => self::FRANCE]),
			]),
		]);
		$data['shares']['associates'] = [1 => [], 2 => [], 3 => []];

		$data['declaration']['isCompany'] = TRUE;

		$controls = ControlLib::get($eFinancialYear, $data);

		$this->assertEquals([2, 3], $this->getAssociateIds($controls, 'sharesCorporateTax'), 'chaque personne morale, quelle que soit sa catégorie juridique, et pas la personne physique');
		$this->assertEquals(ControlLib::ALERT, $this->expect($controls, 'sharesCorporateTax')['level'], 'sans bloquer, la part restant calculée comme les autres');
		$this->assertEquals(NULL, $this->expect($controls, 'sharesCorporateTax')['amount'], 'sans montant à droite');

		$data['declaration']['isCompany'] = FALSE;

		$this->assertFalse(in_array('sharesCorporateTax', $this->getCodes(ControlLib::get($eFinancialYear, $data)), TRUE), 'une entreprise individuelle ne répartit rien entre associés');

		$text = new ControlUi()->getPdf([$this->expect($controls, 'sharesCorporateTax')], [], FALSE);

		$this->assertTrue(str_contains($text, s("Si l'associé {name} est soumis à l'impôt sur les sociétés, sa part est à redéterminer selon les règles de cet impôt (article 238 bis K, I du CGI).", ['name' => 'Recette SAS'])), 'la phrase nomme la personne morale et cite l\'article');
		$this->assertTrue(str_contains($text, s("2139-Ter, cadre F")), 'et renvoie au cadre F, où se lit la part');

	}

	/**
	 * B10, Y18 : une date de cessation hors de l'exercice lève une alerte sans montant, et la saisie reste
	 * libre. Les deux bornes appartiennent à l'exercice, une date masquée ne lève rien.
	 */
	public function testCessationDate(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$start = $eFinancialYear['startDate'];
		$end = $eFinancialYear['endDate'];

		$before = date('Y-m-d', strtotime($start.' -1 day'));
		$after = date('Y-m-d', strtotime($end.' +1 day'));

		$cases = [
			[NULL, FALSE, 'une date masquée ou vide'],
			[$start, FALSE, 'le premier jour de l\'exercice'],
			[$end, FALSE, 'le jour de la clôture'],
			[$before, TRUE, 'la veille du début'],
			[$after, TRUE, 'le lendemain de la clôture'],
		];

		foreach($cases as [$date, $isAlert, $label]) {

			$data['declaration']['cases'][DeclarationLib::CESSATION_DATE]['value'] = $date;

			$codes = $this->getCodes(ControlLib::get($eFinancialYear, $data));

			$this->assertEquals($isAlert, in_array('cessationDate', $codes, TRUE), $label);

		}

		$control = $this->expect(ControlLib::get($eFinancialYear, $data), 'cessationDate');

		$this->assertEquals(ControlLib::ALERT, $control['level'], 'sans bloquer le dépôt');
		$this->assertEquals(NULL, $control['amount'], 'sans montant à droite');
		$this->assertEquals(DeclarationLib::CESSATION_DATE, $control['case'], 'sur la case de la date, où mène la ligne');

		$text = new ControlUi()->getPdf([$control], [], FALSE);

		$this->assertTrue(str_contains($text, s("La cessation est datée du {date}, hors de l'exercice du {start} au {end}.", [
			'date' => \util\DateUi::numeric($after, \util\DateUi::DATE),
			'start' => \util\DateUi::numeric($start, \util\DateUi::DATE),
			'end' => \util\DateUi::numeric($end, \util\DateUi::DATE),
		])), 'la phrase donne les trois dates');
		$this->assertTrue(str_contains($text, s("2139, cadre A")), 'et renvoie au cadre A, où se saisit la date');

	}

	/**
	 * Audit du 14/10/2026, n° 10 : une cessation avant la date de fin laisse imprimer une période qui la dépasse.
	 * Une alerte le dit, sans bloquer (TDFC 013B). Dans le dernier mois, l'exercice se clôt au dernier jour du
	 * mois et la date se transmet ; plus tôt, c'est la date de fin de l'exercice qui est à corriger.
	 */
	public function testCessationPeriod(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$start = $eFinancialYear['startDate'];
		$end = $eFinancialYear['endDate'];
		$within = date('Y-m-d', strtotime($end.' -20 days'));
		$after = date('Y-m-d', strtotime($end.' +1 day'));

		$cases = [
			[NULL, FALSE, 'une date masquée ou vide'],
			[$end, FALSE, 'le jour de la clôture'],
			[$within, TRUE, 'vingt jours avant la clôture'],
			[$start, TRUE, 'le premier jour de l\'exercice'],
			[$after, FALSE, 'hors de l\'exercice, que cessationDate signale seule'],
		];

		foreach($cases as [$date, $isAlert, $label]) {

			$data['declaration']['cases'][DeclarationLib::CESSATION_DATE]['value'] = $date;

			$codes = $this->getCodes(ControlLib::get($eFinancialYear, $data));

			$this->assertEquals($isAlert, in_array('cessationPeriod', $codes, TRUE), $label);

		}

		$data['declaration']['cases'][DeclarationLib::CESSATION_DATE]['value'] = $within;

		$control = $this->expect(ControlLib::get($eFinancialYear, $data), 'cessationPeriod');

		$this->assertEquals(ControlLib::ALERT, $control['level'], 'sans bloquer le dépôt');
		$this->assertEquals(DeclarationLib::CESSATION_DATE, $control['case'], 'sur la case de la date');

		$text = new ControlUi()->getPdf([$control], [], FALSE);

		$this->assertTrue(str_contains($text, \util\DateUi::numeric($within, \util\DateUi::DATE)), 'la phrase donne la date de cessation');
		$this->assertTrue(str_contains($text, \util\DateUi::numeric($end, \util\DateUi::DATE)), 'et la date de fin imprimée');
		$this->assertFalse(str_contains($text, 'à corriger'), 'dans le dernier mois, la date de fin est la bonne');

		$data['declaration']['cases'][DeclarationLib::CESSATION_DATE]['value'] = $start;

		$text = new ControlUi()->getPdf([$this->expect(ControlLib::get($eFinancialYear, $data), 'cessationPeriod')], [], FALSE);

		$this->assertTrue(str_contains($text, \util\DateUi::numeric(date('Y-m-t', strtotime($start)), \util\DateUi::DATE)), 'plus tôt, la phrase donne le dernier jour du mois de la cessation');
		$this->assertTrue(str_contains($text, 'à corriger'), 'et dit que la date de fin est à corriger');

	}

	/**
	 * BOI-BA-BASE-30-10-30 § 50, 120 et 130 : l'abattement en faveur des jeunes agriculteurs bloque quand il
	 * dépasse le bénéfice et quand il dépasse la part de son bénéficiaire, parce qu'il ne constate aucun
	 * déficit.
	 */
	public function testYoungFarmer(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$codes = $this->getCodes(ControlLib::get($eFinancialYear, $data));

		$this->assertEquals([], array_values(array_intersect(['youngFarmer', 'sharesYoungFarmerExcess'], $codes)), 'sans abattement, aucun des deux contrôles');

		$data['cAssociate'] = new \Collection([
			1 => new Associate([
				'id' => 1,
				'type' => Associate::NATURAL,
				'lastName' => 'Dupont',
				'firstNames' => 'Léa',
				'birthDate' => '1998-05-12',
				'birthCity' => 'Aurillac',
				'birthDepartment' => '15',
				'birthCountry' => new \user\Country(['id' => self::FRANCE]),
			]),
		]);
		$data['shares']['associates'] = [1 => []];

		$data['gaps']['youngFarmer'] = ['allowance' => 40750, 'before' => 40700];
		$data['gaps']['sharesYoungFarmerExcess'] = [1 => ['allowance' => 30000, 'before' => 16000]];

		$controls = ControlLib::get($eFinancialYear, $data);

		$control = $this->expect($controls, 'youngFarmer');

		$this->assertEquals([ControlLib::BLOCKING, DeclarationLib::YOUNG_FARMER, 50], [$control['level'], $control['case'], $control['amount']], 'un bloquant sur la ligne e, du dépassement');

		$control = $this->expect($controls, 'sharesYoungFarmerExcess');

		$this->assertEquals([ControlLib::BLOCKING, 1, 14000], [$control['level'], $control['associate']['id'], $control['amount']], 'sur l\'associé, du dépassement de sa part');

		$data['gaps']['youngFarmer'] = ['allowance' => 1000, 'before' => -5000];

		$this->assertEquals(1000, $this->expect(ControlLib::get($eFinancialYear, $data), 'youngFarmer')['amount'], 'sur un déficit, tout l\'abattement dépasse');

	}

	/**
	 * BOI-BA-BASE-30-45-20 § 60 et § 170 : la déduction pour épargne de précaution qui dépasse le bénéfice
	 * avant elle bloque le dépôt, comme l'abattement des jeunes agriculteurs, parce qu'elle ne crée ni
	 * n'accroît jamais un déficit.
	 */
	public function testDep(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$this->assertEquals(FALSE, in_array('dep', $this->getCodes(ControlLib::get($eFinancialYear, $data)), TRUE), 'sans DEP, aucun contrôle');

		$data['gaps']['dep'] = ['dep' => 25000, 'before' => 20000];

		$control = $this->expect(ControlLib::get($eFinancialYear, $data), 'dep');

		$this->assertEquals([ControlLib::BLOCKING, DeclarationLib::DEP, 5000], [$control['level'], $control['case'], $control['amount']], 'un bloquant sur la ligne de la DEP, du dépassement');

	}

	/** R14 : une case à renseigner restée vide alerte, GA bloque à part, les cadres G et H d'une société se taisent. */
	public function testToFill(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$data['result']['cases']['GA']['isToFill'] = TRUE;

		$controls = ControlLib::get($eFinancialYear, $data);
		$toFill = array_column(array_filter($controls, fn($control) => $control['code'] === 'toFill'), 'case');

		$this->assertEquals(FALSE, in_array('GA', $toFill, TRUE), 'GA n\'est pas une simple alerte');
		$this->assertEquals('GA', $this->expect($controls, 'uncomputed')['case'], 'elle bloque');

		foreach(ResultLib::SPLIT as $code) {
			$data['result']['cases'][$code]['isToFill'] = TRUE;
		}

		$toFill = array_column(array_filter(ControlLib::get($eFinancialYear, $data), fn($control) => $control['code'] === 'toFill'), 'case');

		$this->assertEquals(['HD'], array_values(array_intersect($toFill, ResultLib::SPLIT)), 'la répartition de la superficie ne se signale qu\'une fois (R114)');

		$toFillControls = fn(int $count) => array_fill(0, $count, ['code' => 'toFill']) + [$count => ['code' => 'changed']];

		$this->assertEquals(TRUE, ControlLib::isToFillOpen($toFillControls(\cash\CashSetting::SUMMARY_OPEN_LIMIT - 1)), 'le deck des cases à renseigner s\'ouvre sous le seuil');
		$this->assertEquals(FALSE, ControlLib::isToFillOpen($toFillControls(\cash\CashSetting::SUMMARY_OPEN_LIMIT)), 'il se replie au seuil, les autres contrôles ne comptant pas');

	}

	/** R68 : un calcul changé porte son montant à droite, une surface ou un effectif le dit dans la phrase. */
	public function testChanged(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$data['changed'] = [
			['code' => 'FM', 'key' => NULL, 'from' => 100, 'to' => 120, 'associate' => new Associate()],
			['code' => ResultLib::WORKFORCE, 'key' => NULL, 'from' => 1, 'to' => 2, 'associate' => new Associate()],
			['code' => 'FN', 'key' => NULL, 'from' => 100, 'to' => NULL, 'associate' => new Associate()],
		];

		$changed = array_values(array_filter(ControlLib::get($eFinancialYear, $data), fn($control) => $control['code'] === 'changed'));

		$this->assertEquals(3, count($changed), 'un contrôle par calcul changé');
		$this->assertEquals(120, $changed[0]['amount'], 'un montant se montre');
		$this->assertEquals(NULL, $changed[1]['amount'], 'un effectif non');
		$this->assertEquals([NULL, TRUE], [$changed[2]['amount'], $changed[2]['gap']['isAmount']], 'Y8 : un montant dont le calcul est vide aujourd\'hui ne montre pas 0');
		$this->assertEquals([TRUE, FALSE], [$changed[0]['gap']['isAmount'], $changed[1]['gap']['isAmount']], 'le contrôle dit si sa case est un montant');
		$this->assertEquals(ControlLib::ALERT, $changed[0]['level'], 'c\'est une alerte');

	}

	/**
	 * R78, Y9, Y10 : un « dont » qui dépasse sa ligne, FM créditrice ramenée à 0, et HC qui ne vaut pas sa répartition sont
	 * trois alertes. L'audit du 03/11/2026 y ajoute les amendes et pénalités, et l'abattement jeunes agriculteurs à côté de
	 * recettes accessoires rattachées.
	 */
	public function testGapAlerts(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$data['gaps']['parts'] = [
			'CD' => ['value' => 1200, 'line' => 'CC', 'lineValue' => 800, 'isAmount' => TRUE],
			'HL' => ['value' => 5000, 'line' => 'FR', 'lineValue' => 3000, 'isAmount' => TRUE],
		];
		$data['result']['compensationCredit'] = ['amount' => 2500, 'accounts' => ['64117002' => -2500.0]];
		$data['gaps']['compensationCredit'] = $data['result']['compensationCredit'];
		$data['gaps']['areas'] = ['HC' => 5000, 'sum' => 4000];
		$data['gaps']['sharesInterest'] = ['interests' => 3000];
		$data['result']['replacementIncome'] = ['amount' => 4200, 'accounts' => ['75870000' => -4200.0]];
		$data['gaps']['replacementIncome'] = $data['result']['replacementIncome'];
		$data['gaps']['penalties'] = ['amount' => 600, 'accounts' => ['65800000' => 600.0]];
		$data['gaps']['youngFarmerAncillary'] = ['allowance' => 5000];

		$controls = ControlLib::get($eFinancialYear, $data);

		$parts = array_values(array_filter($controls, fn($control) => $control['code'] === 'parts'));

		$this->assertEquals([['CD', 400], ['HL', 2000]], array_map(fn($control) => [$control['case'], $control['amount']], $parts), 'un contrôle par « dont », qui porte son dépassement');

		$credit = $this->expect($controls, 'compensationCredit');
		$areas = $this->expect($controls, 'areas');
		$interest = $this->expect($controls, 'sharesInterest');
		$replacementIncome = $this->expect($controls, 'replacementIncome');
		$penalties = $this->expect($controls, 'penalties');
		$youngFarmerAncillary = $this->expect($controls, 'youngFarmerAncillary');

		$this->assertEquals(['FM', 2500, ControlLib::ALERT], [$credit['case'], $credit['amount'], $credit['level']], 'FM créditrice, avec son solde');
		$this->assertEquals(['HC', NULL, ControlLib::ALERT], [$areas['case'], $areas['amount'], $areas['level']], 'HC, sans montant');
		$this->assertEquals(['FP', 3000, ControlLib::ALERT], [$interest['case'], $interest['amount'], $interest['level']], 'FP, avec les intérêts statutaires saisis');
		$this->assertEquals(['HN', 4200, ControlLib::ALERT], [$replacementIncome['case'], $replacementIncome['amount'], $replacementIncome['level']], 'HN, avec le produit des comptes');
		$this->assertEquals(['FP', 600, ControlLib::ALERT], [$penalties['case'], $penalties['amount'], $penalties['level']], 'FP, avec la charge du 658');
		$this->assertEquals([DeclarationLib::YOUNG_FARMER, NULL, ControlLib::ALERT], [$youngFarmerAncillary['case'], $youngFarmerAncillary['amount'], $youngFarmerAncillary['level']], 'la ligne e, sans montant');
		$this->assertEquals(FALSE, ControlLib::hasBlocking(array_merge($parts, [$credit, $areas, $interest, $replacementIncome, $penalties, $youngFarmerAncillary])), 'aucun ne bloque le dépôt');

		$descriptions = TaxReturnLib::getControlDescriptions($eFinancialYear, $data);

		$this->assertEquals(TRUE, array_key_exists('64117002', $descriptions), 'les comptes de FM créditrice ont leur libellé, que la liste des comptes non classés ne porte pas');
		$this->assertEquals(TRUE, array_key_exists('75870000', $descriptions), 'les comptes des indemnités journalières aussi');
		$this->assertEquals(TRUE, array_key_exists('65800000', $descriptions), 'et ceux des amendes et pénalités');

		$pdf = new ControlUi()->getPdf($controls, $descriptions, FALSE);

		foreach(['dont elle n\'est qu\'une partie', 'FM est donc portée à 0', 'ne vaut pas la somme de HB, HD, HE et HF', 'aucune ligne libre n\'est saisie en FP', 'ils s\'ajoutent en HN', 'se réintègrent en FP', 'n\'a pas droit à l\'abattement'] as $text) {
			$this->assertEquals(TRUE, str_contains($pdf, $text), 'le texte se rend : '.$text);
		}

	}

	/**
	 * Un « dont » de la ligne 7 du 2143-SD saisi au-dessus de sa case se signale en alerte, comparé à sa propre
	 * case : la chaîne se joue de la saisie au contrôle, sur la liasse de F5 passée en 2143.
	 */
	public function testDeclarationParts(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Le régime fait la 2143 : build() ne s'applique pas à un décor qui pose le régime sans formulaire
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'taxSystem' => \financialYear\FinancialYear::BA_REEL_NORMAL,
			'incomeTax' => \financialYear\FinancialYear::IR,
		]);

		$eFinancialYear = $this->financialYearByYear('2026');

		$parts = [
			Form2143_2026Lib::DECLARATION_LONG_EXEMPT_151 => [900000, Form2143_2026Lib::DECLARATION_LONG_EXEMPT],
			Form2143_2026Lib::DECLARATION_SHORT_EXEMPT_151 => [800000, Form2143_2026Lib::DECLARATION_SHORT_EXEMPT],
		];

		// Une saisie porte son auteur, et le CLI n'a personne de connecté
		\user\ConnectionLib::setOnline($this->getAdministrator());

		foreach($parts as $code => [$value]) {
			EntryLib::saveCase(new Entry(['financialYear' => $eFinancialYear, 'code' => $code, 'value' => $value]), NULL);
		}

		\user\ConnectionLib::setOnline(new \user\User());

		$data = TaxReturnLib::getData2143($this->getStructure(), $eFinancialYear, TRUE, TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($this->getStructure(), $eFinancialYear)));

		$controls = array_values(array_filter(ControlLib::getForm2143($eFinancialYear, $data), fn($control) => $control['code'] === 'declarationParts'));

		$this->assertEquals(array_keys($parts), array_column($controls, 'case'), 'un contrôle par « dont » saisi au-dessus de sa case');

		foreach($controls as $control) {

			[$value, $total] = $parts[$control['case']];
			$line = (int)$data['declaration']['cases'][$total]['value'];

			$this->assertEquals([ControlLib::ALERT, $total, $value - $line], [$control['level'], $control['gap']['total'], $control['amount']], 'le « dont » '.$control['case'].' se compare à sa propre case, en alerte');

		}

	}

	/** Y7 : FS saisie vide FT, et l'inverse. L'écart se mesure au résultat signé du calcul, que le texte nomme, ou à la saisie seule sans calcul. */
	public function testResultTotals(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$data = $this->getTaxReturnData();

		$total = function(string $code, int $value, ?int $fiscal) use($eFinancialYear, $data): array {

			$data['result']['fiscal'] = $fiscal;
			$data['gaps']['totals'] = [$code => ['value' => $value, 'computed' => NULL]];

			$control = $this->expect(ControlLib::get($eFinancialYear, $data), 'totals');
			$pdf = new ControlUi()->getPdf([$control], [], FALSE);

			return [$control['amount'], $pdf];

		};

		[$amount, $pdf] = $total('FT', 100, 42632);
		$this->assertEquals(42732, $amount, 'un déficit saisi sur un bénéfice s\'écarte des deux');
		$this->assertEquals(TRUE, str_contains($pdf, 'le calcul donne un bénéfice de'), 'le texte nomme le bénéfice calculé');

		[$amount, $pdf] = $total('FS', 1000, -3937);
		$this->assertEquals(4937, $amount, 'un bénéfice saisi sur un déficit');
		$this->assertEquals(TRUE, str_contains($pdf, 'le calcul donne un déficit de'), 'le texte nomme le déficit calculé');

		[$amount, $pdf] = $total('FS', 500, 0);
		$this->assertEquals(500, $amount, 'sur un résultat nul');
		$this->assertEquals(TRUE, str_contains($pdf, 'le calcul donne un résultat nul'), 'le texte le dit');

		[$amount, $pdf] = $total('FS', 500, NULL);
		$this->assertEquals(500, $amount, 'CL-144 : un exercice sans écriture n\'a pas de calcul, l\'écart est la saisie');
		$this->assertEquals(TRUE, str_contains($pdf, 'l\'exercice ne porte aucune écriture'), 'le texte ne parle pas d\'un calcul qui n\'existe pas');

	}

	/** R115 : lue hors de son feuillet, une sous-ligne se nomme avec sa ligne, une case de l'actif avec sa colonne, une surface avec sa section. */
	public function testCaseLabel(): void {

		$this->assertEquals("Autres emprunts et dettes assimilées, dont emprunts fonciers", new TaxReturnUi()->getCaseLabel('CO'), 'une sous-ligne du passif');
		$this->assertEquals("Impôts, taxes et versements assimilés, dont taxes foncières", new TaxReturnUi()->getCaseLabel('EO'), 'une sous-ligne du compte de résultat');
		$this->assertEquals("Terrains, brut", new TaxReturnUi()->getCaseLabel('AE'), 'une case de l\'actif se nomme avec sa colonne');
		$this->assertEquals("Terrains, amortissements et provisions", new TaxReturnUi()->getCaseLabel('AF'), 'la seconde case de sa ligne aussi');
		$this->assertEquals("Terrains", new TaxReturnUi()->getLineLabel('AE'), 'sa ligne garde son libellé');
		$this->assertEquals("Divers, dont déduction exceptionnelle (art. 39 decies du CGI)", new ResultUi()->getCaseLabel('HL', NULL), 'une sous-ligne de la section B');
		$this->assertEquals("Superficie de l'exploitation, en fermage", new ResultUi()->getCaseLabel('HE', NULL), 'une surface de la section');
		$this->assertEquals("Superficie mise à la disposition par l'associé", new ResultUi()->getCaseLabel('HB', NULL), 'la surface hors section garde son libellé');
		$this->assertEquals("TVA collectée", new ResultUi()->getCaseLabel('GA', NULL), 'une ligne de section qui se comprend seule');
		$this->assertEquals("Revenu brut social, sommes à déduire", new ResultUi()->getCaseLabel('HN', NULL), 'une somme du revenu brut social');
		$this->assertEquals("À long terme imposables au taux de 12,80 %, déduction des art. 72 D et 72 D bis", new DeclarationUi()->getCaseLabel(DeclarationLib::LONG_DEDUCTION), 'e8 : un rang de la ligne 7 se nomme avec son intertitre, sans perdre ses capitales');
		$this->assertEquals("Taxées selon les règles prévues pour les particuliers, net imposable", new DeclarationUi()->getCaseLabel(DeclarationLib::INDIVIDUAL_NET), 'e8 : les deux « Net imposable » ne se confondent pas');
		$this->assertEquals("Exonération du bénéfice", new DeclarationUi()->getCaseLabel(DeclarationLib::OVERSEAS_PROFIT), 'un rang qui se comprend seul garde son libellé');
		$this->assertEquals("Professionnel de l'expertise comptable, e-mail", new DeclarationUi()->getCaseLabel(DeclarationLib::ACCOUNTANT_EMAIL), 'e5 : une coordonnée se nomme avec son intervenant');
		$this->assertEquals("Conseil, nom", new DeclarationUi()->getCaseLabel(DeclarationLib::ADVISER), 'e5 : la case d\'avant e5 nomme le conseil');
		$this->assertEquals("Capital social ou individuel, dont capital versé", new TaxReturnUi()->getCaseLabel(TaxReturnLib::PAID_CAPITAL), 'Y17 : le capital versé se nomme sous sa ligne');
		$this->assertEquals("Date de la cessation", new DeclarationUi()->getCaseLabel(DeclarationLib::CESSATION_DATE), 'Y18 : la date d\'une cessation, à renseigner sous un motif, se nomme par son rang');

	}

	/** R111.5 : GA n'attend une déclaration que d'une structure assujettie, quelle que soit la tenue. */
	public function testUncomputedByRegime(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eStructure = $this->getStructure();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear, $eStructure) {

			$eFinancialYear['accountingMode'] = $accountingMode;

			$data = TaxReturnLib::getData($eStructure, $eFinancialYear, $hasVat, TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear)));
			$control = $this->find(ControlLib::get($eFinancialYear, $data), 'uncomputed');

			if($hasVat) {
				$this->assertEquals($data['result']['cases']['GA']['isToFill'], $control !== [], $accountingMode.', assujettie : GA bloque si elle reste à renseigner');
			} else {
				$this->assertEquals([], $control, $accountingMode.', non assujettie : GA ne bloque jamais');
			}

		});

	}

	/**
	 * CGI 73 A, I, quatrième alinéa : une dotation de 5 000 € à la provision pour vaches laitières et allaitantes, saisie
	 * au 2139-E d'un exercice clos en 2026, lève l'alerte de la minoration de 20 %, qui la ramène à 4 000 € sans
	 * engagement contractuel pluriannuel de vente. Une dotation de 13 000 € dépasse en plus le plafond minoré de
	 * 12 000 €, sous le plafond de 15 000 €. La saisie part de EntryLib::saveLine(), comme la page, dans chaque régime.
	 */
	public function testCowsReductionByRegime(): void {

		// Une saisie porte son auteur, et le CLI n'a personne de connecté
		\user\ConnectionLib::setOnline($this->getAdministrator());

		$eFinancialYear = $this->financialYearByYear('2026');
		$eStructure = $this->getStructure();

		$this->assertEquals('2026', substr($eFinancialYear['endDate'], 0, 4), 'l\'exercice 2026 de F5 se clôt en 2026');

		$this->createPiece('6872', '148', 13000.0);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear, $eStructure) {

			$eFinancialYear['accountingMode'] = $accountingMode;

			foreach([5000 => [], 13000 => [1000]] as $dotation => $ceiling) {

				$eEntry = new Entry(['financialYear' => $eFinancialYear]);
				$eEntry->build(['code', 'key', 'value'], ['code' => ProvisionLib::COWS, 'key' => 'dotation', 'value' => (string)$dotation]);
				EntryLib::saveLine($eEntry, NULL);

				$data = TaxReturnLib::getData($eStructure, $eFinancialYear, $hasVat, TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear)));
				$controls = ControlLib::get($eFinancialYear, $data);

				$reduction = $this->expect($controls, 'cowsReduction');
				$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').', '.$dotation;

				$this->assertEquals([ControlLib::ALERT, NULL], [$reduction['level'], $reduction['amount']], $label.' : une alerte, sans montant, la case pouvant déjà être minorée');
				$this->assertEquals([], $this->find($controls, 'cows'), $label.' : le compte 148 porte la dotation');

				$pdf = new ControlUi()->getPdf($controls, [], FALSE);
				$this->assertEquals(TRUE, str_contains($pdf, 'minore de 20 %'), $label.' : le taux se dit');
				$this->assertEquals(TRUE, str_contains($pdf, \util\TextUi::money((int)round($dotation * 0.8), precision: 0)), $label.' : le montant minoré se dit');
				$this->assertEquals(TRUE, str_contains($pdf, 'dans la limite de '.\util\TextUi::money(12000, precision: 0)), $label.' : le plafond minoré se dit dans l\'alerte de minoration');

				if($ceiling === []) {
					$this->assertEquals([], $this->find($controls, 'cowsCeiling'), $label.' : sous le plafond minoré');
				} else {
					$control = $this->expect($controls, 'cowsCeiling');
					$this->assertEquals([ControlLib::ALERT, $ceiling[0]], [$control['level'], $control['amount']], $label.' : au-delà du plafond minoré, de ce qui le dépasse');
					$this->assertEquals(TRUE, str_contains($pdf, \util\TextUi::money(12000, precision: 0)), $label.' : le plafond minoré se dit');
				}

			}

		});

		\user\ConnectionLib::setOnline(new \user\User());

	}

	/**
	 * La minoration de CGI 73 A à la 2143 : la dotation saisie en 5I d'un exercice clos en 2026 lève la même alerte qu'au
	 * 2139-E, en regard de 5I, et le plafond minoré entre dans le contrôle du plafond. Dans chaque régime.
	 */
	public function testForm2143CowsReductionByRegime(): void {

		// Une saisie porte son auteur, et le CLI n'a personne de connecté
		\user\ConnectionLib::setOnline($this->getAdministrator());

		[$eFinancialYear] = $this->getTaxReturnData2143();
		$eStructure = $this->getStructure();

		$this->createPiece('6872', '148', 13000.0);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear, $eStructure) {

			$eFinancialYear['accountingMode'] = $accountingMode;

			$eEntry = new Entry(['financialYear' => $eFinancialYear]);
			$eEntry->build(['code', 'value'], ['code' => '2143-5I', 'value' => '13000']);
			EntryLib::saveCase($eEntry, NULL);

			$data = TaxReturnLib::getData2143($eStructure, $eFinancialYear, $hasVat, TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear)));
			$controls = ControlLib::getForm2143($eFinancialYear, $data);
			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$reduction = $this->expect($controls, 'cowsReduction');
			$ceiling = $this->expect($controls, 'cowsCeiling');

			$this->assertEquals([ControlLib::ALERT, '5I', NULL], [$reduction['level'], $reduction['case'], $reduction['amount']], $label.' : la minoration de 20 %, en 5I');
			$this->assertEquals([ControlLib::ALERT, '5I', 1000], [$ceiling['level'], $ceiling['case'], $ceiling['amount']], $label.' : au-delà du plafond minoré de 12 000 €');

			$pdf = new Form2143ControlUi()->getPdf([$reduction, $ceiling], [], FALSE);
			$this->assertEquals(TRUE, str_contains($pdf, \util\TextUi::money(10400, precision: 0)), $label.' : le montant minoré se dit');
			$this->assertEquals(TRUE, str_contains($pdf, 'Avec un tel engagement, le plafond reste de'), $label.' : le plafond entier se dit');

		});

		\user\ConnectionLib::setOnline(new \user\User());

	}

	/**
	 * CGI 73 A, III : une dotation à la provision pour vaches laitières et allaitantes saisie sur un exercice clos en 2029
	 * lève `cowsClosed`, de toute la dotation, sans alerte de minoration ni de plafond ; sur un exercice clos en 2024,
	 * `cowsDeduction`, sans montant, la déduction de l'article 70 de la loi de finances pour 2024 n'ayant aucune case.
	 * F5 n'a pas d'exercice clos en 2024 ni en 2029 : la clôture de l'exercice 2026 se déplace en mémoire, la saisie et la
	 * pièce restant sur lui. À la 2139 par EntryLib::saveLine() et à la 2143 par EntryLib::saveCase(), dans chaque régime.
	 */
	public function testCowsPeriodByRegime(): void {

		// Une saisie porte son auteur, et le CLI n'a personne de connecté
		\user\ConnectionLib::setOnline($this->getAdministrator());

		$eStructure = $this->getStructure();

		$this->createPiece('6872', '148', 13000.0);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eStructure) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			foreach(['2029-12-31' => 'cowsClosed', '2024-12-31' => 'cowsDeduction'] as $endDate => $code) {

				// Une copie, que les autres cas ne lisent pas avec sa clôture déplacée
				$eFinancialYear = clone $this->financialYearByYear('2026');
				$eFinancialYear['accountingMode'] = $accountingMode;

				$eEntry = new Entry(['financialYear' => $eFinancialYear]);
				$eEntry->build(['code', 'key', 'value'], ['code' => ProvisionLib::COWS, 'key' => 'dotation', 'value' => '13000']);
				EntryLib::saveLine($eEntry, NULL);

				$eFinancialYear['endDate'] = $endDate;

				$data = TaxReturnLib::getData($eStructure, $eFinancialYear, $hasVat, TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear)));
				$controls = ControlLib::get($eFinancialYear, $data);

				$control = $this->expect($controls, $code);
				$this->assertEquals([ControlLib::ALERT, ($code === 'cowsClosed') ? 13000 : NULL], [$control['level'], $control['amount']], $label.', '.$endDate.' : '.$code);
				$this->assertEquals([], $this->find($controls, 'cowsReduction'), $label.', '.$endDate.' : aucune minoration');
				$this->assertEquals([], $this->find($controls, 'cowsCeiling'), $label.', '.$endDate.' : sous le plafond entier de 15 000 € en 2024, aucun plafond en 2029');

				$pdf = new ControlUi()->getPdf([$control], [], FALSE);
				$this->assertEquals(TRUE, str_contains($pdf, ($code === 'cowsClosed') ? 'du 1er janvier 2024 au 31 décembre 2028' : 'article 70 de la loi de finances pour 2024'), $label.', '.$endDate.' : la phrase dit le texte');

			}

			$eFinancialYear2143 = clone $this->getTaxReturnData2143()[0];
			$eFinancialYear2143['accountingMode'] = $accountingMode;

			$eEntry = new Entry(['financialYear' => $eFinancialYear2143]);
			$eEntry->build(['code', 'value'], ['code' => '2143-5I', 'value' => '13000']);
			EntryLib::saveCase($eEntry, NULL);

			$eFinancialYear2143['endDate'] = '2029-12-31';

			$data = TaxReturnLib::getData2143($eStructure, $eFinancialYear2143, $hasVat, TaxReturnLib::getAncillary($eFinancialYear2143, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear2143)));
			$controls = ControlLib::getForm2143($eFinancialYear2143, $data);

			$closed = $this->expect($controls, 'cowsClosed');
			$this->assertEquals([ControlLib::ALERT, '5I', 13000], [$closed['level'], $closed['case'], $closed['amount']], $label.' : 2143, la provision n\'est plus ouverte, en 5I');
			$this->assertEquals([[], []], [$this->find($controls, 'cowsReduction'), $this->find($controls, 'cowsCeiling')], $label.' : 2143, ni minoration ni plafond');

			$eFinancialYear2143['endDate'] = '2024-12-31';

			$data = TaxReturnLib::getData2143($eStructure, $eFinancialYear2143, $hasVat, TaxReturnLib::getAncillary($eFinancialYear2143, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear2143)));
			$deduction = $this->expect(ControlLib::getForm2143($eFinancialYear2143, $data), 'cowsDeduction');
			$this->assertEquals([ControlLib::ALERT, '5I', NULL], [$deduction['level'], $deduction['case'], $deduction['amount']], $label.' : 2143, l\'exclusivité de la déduction, en 5I');

			$pdf = new Form2143ControlUi()->getPdf([$closed, $deduction], [], FALSE);
			$this->assertEquals(TRUE, str_contains($pdf, \util\TextUi::money(13000, precision: 0)), $label.' : 2143, la dotation se dit');

		});

		\user\ConnectionLib::setOnline(new \user\User());

	}

	/** Y17 : une entreprise individuelle n'a pas de case FX, qui ne se compare donc pas à CA. */
	public function testPaidCapitalPartByLegalCategory(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eFinancialYear['legalCategory'] = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;
		$data = TaxReturnLib::getData($this->getStructure(), $eFinancialYear, TRUE, TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($this->getStructure(), $eFinancialYear)));

		$this->assertEquals([FALSE, FALSE], [array_key_exists(TaxReturnLib::PAID_CAPITAL, $data['toFill']), array_key_exists(TaxReturnLib::PAID_CAPITAL, $data['gaps']['parts'])], 'entreprise individuelle : ni case FX ni écart');

		$eFinancialYear['legalCategory'] = \structure\StructureSetting::CATEGORIE_GAEC;
		$data = TaxReturnLib::getData($this->getStructure(), $eFinancialYear, TRUE, TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($this->getStructure(), $eFinancialYear)));

		$this->assertEquals(TRUE, array_key_exists(TaxReturnLib::PAID_CAPITAL, $data['toFill']), 'société : la case FX existe');

	}

	/** e7 : le texte de l'écart des parts nomme le côté où tombe leur somme, comme les sous-colonnes du cadre F. */
	public function testSharesResultText(): void {

		$text = fn(int $total, int $base) => new ControlUi()->getPdf([['code' => 'sharesResult', 'level' => ControlLib::ALERT, 'case' => NULL, 'key' => NULL, 'associate' => new Associate(), 'amount' => NULL, 'gap' => ['total' => $total, 'base' => $base]]], [], FALSE);

		$this->assertTrue(str_contains($text(-5000, 42632), s("Les parts des associés font un déficit de")), 'des parts en déficit face à un bénéfice');
		$this->assertTrue(str_contains($text(500, -3937), s("Les parts des associés font un bénéfice de")), 'des parts en bénéfice face à un déficit');
		$this->assertTrue(str_contains($text(30000, 42632), s("Les parts du bénéfice des associés font")), 'un bénéfice mal réparti');
		$this->assertTrue(str_contains($text(-1075, -3937), s("Les parts du déficit des associés font")), 'un déficit mal réparti');

	}

	/** La part saisie dont le calcul a changé se dit en bénéfice ou en déficit, jamais par son signe. */
	public function testSharesChangedText(): void {

		$eAssociate = new Associate(['id' => 1, 'type' => Associate::NATURAL, 'firstNames' => 'Anatole', 'lastName' => 'Recette', 'usageName' => NULL]);

		$text = fn(int $value, ?int $to, ?int $from) => new ControlUi()->getPdf([['code' => 'changed', 'level' => ControlLib::ALERT, 'case' => ShareLib::RESULT, 'key' => NULL, 'associate' => $eAssociate, 'amount' => $to, 'gap' => ['value' => $value, 'to' => $to, 'from' => $from, 'isAmount' => TRUE]]], [], FALSE);
		$money = fn(int $value) => \util\TextUi::money($value, precision: 0);

		$deficit = $text(-5000, 29216, 21316);

		$this->assertTrue(str_contains($deficit, 'à un déficit de '.$money(5000).', alors'), 'une part négative est un déficit');
		$this->assertTrue(str_contains($deficit, 'donne aujourd\'hui un bénéfice de '.$money(29216).' ('), 'la phrase nomme le calcul d\'aujourd\'hui, celui de la colonne Montant');
		$this->assertTrue(str_contains($deficit, '(un bénéfice de '.$money(21316).' lors de la saisie)'), 'le calcul d\'avant est un bénéfice');
		$this->assertFalse(str_contains($deficit, 'manuellement à -'), 'aucun signe moins dans la phrase');

		$this->assertTrue(str_contains($text(0, 100, -300), 'à un bénéfice de '.$money(0).', alors'), 'un zéro reste en bénéfice');
		$this->assertTrue(str_contains($text(-5000, -800, -300), 'aujourd\'hui un déficit de '.$money(800).' (un déficit de '.$money(300).' lors de la saisie)'), 'deux déficits');

		// Y8 : un calcul vide n'est pas un calcul nul, ni aujourd'hui ni lors de la saisie
		$this->assertTrue(str_contains($text(-5000, NULL, 21316), 'à un déficit de '.$money(5000).', alors que la page 1 ne porte plus ni bénéfice ni déficit à répartir, et que son calcul donnait un bénéfice de '.$money(21316).' lors de la saisie.'), 'la page 1 vidée depuis la saisie');
		$this->assertTrue(str_contains($text(7000, NULL, -300), 'à un bénéfice de '.$money(7000).', alors que la page 1 ne porte plus ni bénéfice ni déficit à répartir, et que son calcul donnait un déficit de '.$money(300).' lors de la saisie.'), 'la page 1 vidée, un déficit lors de la saisie');
		$this->assertTrue(str_contains($text(-5000, 29216, NULL), 'aujourd\'hui un bénéfice de '.$money(29216).' (la page 1 ne portait ni bénéfice ni déficit lors de la saisie)'), 'la page 1 vide lors de la saisie');
		$this->assertTrue(str_contains($text(7000, -800, NULL), 'à un bénéfice de '.$money(7000).', alors que son calcul donne aujourd\'hui un déficit de '.$money(800).' (la page 1 ne portait'), 'la page 1 vide lors de la saisie, un déficit aujourd\'hui');
		$this->assertTrue(str_contains($text(-5000, 0, 21316), 'aujourd\'hui un bénéfice de '.$money(0).' (un bénéfice de '.$money(21316).' lors de la saisie)'), 'un calcul à 0 garde la comparaison chiffrée');

	}

	/** Y8 : une autre case saisie dont le calcul était vide lors de la saisie, ou l'est devenu, ne cite pas de 0. */
	public function testChangedEmptyText(): void {

		$eAssociate = new Associate(['id' => 1, 'type' => Associate::NATURAL, 'firstNames' => 'Anatole', 'lastName' => 'Recette', 'usageName' => NULL]);

		$text = fn(Associate $eAssociate, ?int $to, ?int $from) => new ControlUi()->getPdf([['code' => 'changed', 'level' => ControlLib::ALERT, 'case' => 'FM', 'key' => NULL, 'associate' => $eAssociate, 'amount' => $to, 'gap' => ['value' => 1234, 'to' => $to, 'from' => $from, 'isAmount' => TRUE]]], [], FALSE);
		$money = fn(int $value) => \util\TextUi::money($value, precision: 0);

		$this->assertTrue(str_contains($text(new Associate(), 1100, NULL), 'saisie manuellement à '.$money(1234).', et son calcul a changé depuis (il ne donnait rien lors de la saisie).'), 'un calcul vide lors de la saisie');
		$this->assertTrue(str_contains($text(new Associate(), NULL, 1100), 'saisie manuellement à '.$money(1234).', et son calcul ne donne plus rien ('.$money(1100).' lors de la saisie).'), 'un calcul vide aujourd\'hui');
		$this->assertTrue(str_contains($text($eAssociate, NULL, 1100), 'de '.encode($eAssociate->getName()).' est saisie manuellement à '.$money(1234).', et son calcul ne donne plus rien'), 'de même pour la part d\'un associé');
		$this->assertTrue(str_contains($text($eAssociate, 1100, NULL), 'de '.encode($eAssociate->getName()).' est saisie manuellement à '.$money(1234).', et son calcul a changé depuis (il ne donnait rien'), 'une part vide lors de la saisie');
		$this->assertTrue(str_contains($text(new Associate(), 1100, 0), 'et son calcul a changé depuis ('.$money(0).' lors de la saisie).'), 'un calcul à 0 lors de la saisie se chiffre');

	}

	/** La naissance hors de France se dit sans accord. */
	public function testAssociateBornAbroadText(): void {

		$eAssociate = new Associate(['id' => 1, 'type' => Associate::NATURAL, 'firstNames' => 'Paule', 'lastName' => 'Recette', 'usageName' => NULL]);

		$text = new ControlUi()->getPdf([['code' => 'associateBornAbroad', 'level' => ControlLib::ALERT, 'case' => NULL, 'key' => NULL, 'associate' => $eAssociate, 'amount' => NULL, 'gap' => NULL]], [], FALSE);

		$this->assertTrue(str_contains($text, s("Le lieu de naissance de {name} est hors de France.", ['name' => encode($eAssociate->getName())])), 'le lieu de naissance, sans accord');

	}

	/**
	 * Lot 2143, B5 : chaque contrôle qu'apporte la 2143 se lève de son écart, à son niveau et sur sa case, et son
	 * texte se rend. Les écarts sont posés en mémoire sur la liasse de F5 passée en 2143, comme à la 2139.
	 */
	public function testForm2143Gaps(): void {

		[$eFinancialYear, $data] = $this->getTaxReturnData2143();

		$expected = [
			'cropAdvances' => [ControlLib::ALERT, 'GA', 500],
			'titleProvisions' => [ControlLib::ALERT, '5D', 300],
			'disposalNature' => [ControlLib::ALERT, NULL, NULL],
			'disposalDeferred' => [ControlLib::ALERT, NULL, 20000],
			'disposalStartReal' => [ControlLib::ALERT, NULL, NULL],
			'disposalIndemnityDeposited' => [ControlLib::ALERT, NULL, NULL],
			'compensationCredit' => [ControlLib::ALERT, '2143-WB', 2500],
			'replacementIncome' => [ControlLib::ALERT, '2143-SB', 4200],
			'penalties' => [ControlLib::ALERT, '2143-WK', 600],
			'amortizationsClosing' => [ControlLib::ALERT, 'AS', 900],
			'youngFarmerAncillary' => [ControlLib::ALERT, Form2143_2026Lib::DECLARATION_YOUNG_FARMER, NULL],
			'subsidiaryMissing' => [ControlLib::ALERT, NULL, 12000],
			'dep' => [ControlLib::BLOCKING, Form2143_2026Lib::DECLARATION_DEP, 5000],
			'youngFarmer' => [ControlLib::BLOCKING, Form2143_2026Lib::DECLARATION_YOUNG_FARMER, 50],
		];

		$codes = $this->getCodes(ControlLib::getForm2143($eFinancialYear, $data));

		$this->assertEquals([], array_values(array_intersect(array_keys($expected), $codes)), 'la liasse de F5 n\'en lève aucun');

		$data['gaps']['cropAdvances'] = ['amount' => -500.0];
		$data['gaps']['titleProvisions'] = [FixedAssetLib::PROVISION_DOTATION => ['register' => 800, 'account' => 500, 'difference' => 300]];
		$data['gaps']['disposalNature'] = ['count' => 1, 'accounts' => ['21200000']];
		$data['gaps']['disposalDeferred'] = ['count' => 1, 'amount' => 20000];
		$data['gaps']['disposalStartReal'] = [['description' => 'Tracteur', 'acquisitionDate' => '2023-06-01', 'startDate' => '2024-03-01']];
		$data['gaps']['disposalIndemnityDeposited'] = [['description' => 'Hangar', 'date' => '2026-02-10', 'lossDate' => '2025-06-30']];
		$data['gaps']['compensationCredit'] = ['amount' => 2500, 'accounts' => ['64117002' => -2500.0]];
		$data['gaps']['replacementIncome'] = ['amount' => 4200, 'accounts' => ['75870000' => -4200.0]];
		$data['gaps']['penalties'] = ['amount' => 600, 'accounts' => ['65800000' => 600.0]];
		$data['gaps']['amortizationsClosing'] = ['AS' => ['amortizations' => 12900, 'balanceSheet' => 12000]];
		$data['gaps']['youngFarmerAncillary'] = ['allowance' => 5000];
		$data['gaps']['subsidiaryMissing'] = ['26100000' => 12000.0];
		$data['gaps']['dep'] = ['dep' => 25000, 'before' => 20000];
		$data['gaps']['youngFarmer'] = ['allowance' => 40750, 'before' => 40700];

		$controls = ControlLib::getForm2143($eFinancialYear, $data);

		foreach($expected as $code => $values) {
			$control = $this->expect($controls, $code);
			$this->assertEquals($values, [$control['level'], $control['case'], $control['amount']], $code.', son niveau, sa case et son montant');
		}

		$data['gaps']['titleProvisions'] = [FixedAssetLib::PROVISION_RECOVERY => ['register' => 200, 'account' => 0, 'difference' => 200]];

		$this->assertEquals('5E', $this->expect(ControlLib::getForm2143($eFinancialYear, $data), 'titleProvisions')['case'], 'la reprise, en 5E');

		$selected = array_values(array_filter($controls, fn($control) => array_key_exists($control['code'], $expected)));
		$pdf = new Form2143ControlUi()->getPdf($selected, TaxReturnLib::getForm2143Descriptions($eFinancialYear, $data), FALSE);

		foreach(['7135', '2152', 'WB', 'SB', '2154', 'WK', 'du 2148 qui s\'y reportent'] as $text) {
			$this->assertEquals(TRUE, str_contains($pdf, $text), 'le texte se rend : '.$text);
		}

	}

	/** Contrôle 012 à la 2143 : une liasse sans XB, sans XC et sans résultat en ligne 1 du 2143-SD est rejetée, un résultat nul ne l'est pas. */
	public function testForm2143Result(): void {

		[$eFinancialYear, $data] = $this->getTaxReturnData2143();

		$data['result']['cases'][Form2143_2026Lib::RESULT_PROFIT]['value'] = 0;
		$data['result']['cases'][Form2143_2026Lib::RESULT_LOSS]['value'] = NULL;

		$this->assertEquals(FALSE, in_array('result', $this->getCodes(ControlLib::getForm2143($eFinancialYear, $data)), TRUE), 'un résultat nul s\'écrit 0 en XB');

		$data['result']['cases'][Form2143_2026Lib::RESULT_PROFIT]['value'] = NULL;
		$data['declaration']['cases'][Form2143_2026Lib::DECLARATION_RESULT_PROFIT]['value'] = 5000;
		$data['declaration']['cases'][Form2143_2026Lib::DECLARATION_PROFIT]['value'] = NULL;

		$this->assertEquals(FALSE, in_array('result', $this->getCodes(ControlLib::getForm2143($eFinancialYear, $data)), TRUE), 'un résultat saisi en ligne 1 passe, même quand les déductions de la ligne 5 l\'égalent');

		$data['declaration']['cases'][Form2143_2026Lib::DECLARATION_RESULT_PROFIT]['value'] = NULL;
		$data['declaration']['cases'][Form2143_2026Lib::DECLARATION_PROFIT]['value'] = 5000;

		$control = $this->expect(ControlLib::getForm2143($eFinancialYear, $data), 'result');

		$this->assertEquals([ControlLib::BLOCKING, '2143-'.Form2143_2026Lib::RESULT_PROFIT], [$control['level'], $control['case']], 'sans XB, XC ni ligne 1, un bénéfice en ligne 5 ne suffit pas, comme à la 2139 : un bloquant sur XB');

	}

	/** Contrôles 07B et 08B à la 2143 : un SIRET vide ou de clé fausse bloque, sur la case du cadre A. */
	public function testForm2143Siret(): void {

		[$eFinancialYear, $data] = $this->getTaxReturnData2143();

		$data['declaration']['cases'][Form2143_2026Lib::DECLARATION_SIRET]['value'] = self::SIRET_POSTE_HEAD;

		$this->assertEquals(FALSE, in_array('siret', $this->getCodes(ControlLib::getForm2143($eFinancialYear, $data)), TRUE), 'un SIRET valide passe');

		foreach([NULL, '35600000000049'] as $siret) {

			$data['declaration']['cases'][Form2143_2026Lib::DECLARATION_SIRET]['value'] = $siret;
			$control = $this->expect(ControlLib::getForm2143($eFinancialYear, $data), 'siret');

			$this->assertEquals([ControlLib::BLOCKING, Form2143_2026Lib::DECLARATION_SIRET, $siret], [$control['level'], $control['case'], $control['gap']], 'un bloquant pour '.var_export($siret, TRUE));

		}

	}

	/**
	 * R111.5 à la 2143 : ZY tient la place de GA. Une structure non assujettie n'est jamais bloquée, une assujettie
	 * l'est tant que ZY reste à renseigner, et ZY ne se compte jamais une seconde fois dans les cases à renseigner.
	 */
	public function testForm2143UncomputedByRegime(): void {

		[$eFinancialYear] = $this->getTaxReturnData2143();

		$eStructure = $this->getStructure();
		$code = Details2143Lib::getCode(Form2143_2026Lib::DETAILS_COLLECTED_VAT);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear, $eStructure, $code) {

			$eFinancialYear['accountingMode'] = $accountingMode;

			$data = TaxReturnLib::getData2143($eStructure, $eFinancialYear, $hasVat, TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear)));
			$controls = ControlLib::getForm2143($eFinancialYear, $data);
			$control = $this->find($controls, 'uncomputed');

			if($hasVat) {
				$this->assertEquals($data['details']['cases'][$code]['isToFill'], $control !== [], $accountingMode.', assujettie : ZY bloque si elle reste à renseigner');
			} else {
				$this->assertEquals([], $control, $accountingMode.', non assujettie : ZY ne bloque jamais');
			}

			$toFill = array_filter($controls, fn($control) => $control['code'] === 'toFill' and $control['case'] === Form2143_2026Lib::DETAILS_COLLECTED_VAT);
			$this->assertEquals([], $toFill, $accountingMode.' : ZY n\'est jamais une case à renseigner de plus');

		});

	}

	/**
	 * e1 à la 2143 : la DEP se borne au bénéfice XB − XC, plus-value nette à long terme comprise. Seul l'exploitant
	 * individuel la borne sans la plus-value exonérée (A2), comme D-7exempt à la 2139.
	 */
	public function testForm2143DepBound(): void {

		$cases = [
			Form2143_2026Lib::DECLARATION_RESULT_PROFIT => 10000,
			Form2143_2026Lib::DECLARATION_RESULT_LOSS => NULL,
			Form2143_2026Lib::DECLARATION_YOUNG_FARMER => NULL,
			Form2143_2026Lib::DECLARATION_DEP => 11500,
			Form2143_2026Lib::DECLARATION_LONG_EXEMPT => 2000,
			Form2143_2026Lib::DECLARATION_INCOME_NET => NULL,
			Form2143_2026Lib::DECLARATION_INCOME_TAXED => NULL,
		];

		$declaration = ['cases' => array_map(fn($value) => ['value' => $value], $cases)];
		$section = ['lines' => [
			ResultLib::DEDUCTIONS => [['key' => ResultLib::LONG_GAIN, 'value' => 3000]],
			ResultLib::REINTEGRATIONS => [['key' => ResultLib::DEP_REPORTED, 'value' => NULL]],
		]];

		$this->assertEquals(['dep' => 11500, 'before' => 11000], Declaration2143Lib::getBoundGaps($declaration, $section, TRUE)['dep'], 'l\'exploitant individuel, sans A2 : 10 000 + 3 000 − 2 000');
		$this->assertEquals([], Declaration2143Lib::getBoundGaps($declaration, $section, FALSE)['dep'], 'la société garde A2 dans sa borne, 13 000');

		$data = $this->getTaxReturnData();

		// La DEP se rajoute au résultat qui la borne : seule une exonération plus forte que le bénéfice la fait dépasser
		$data['declaration']['cases'][DeclarationLib::DEP]['value'] = 1000;
		$data['declaration']['cases'][DeclarationLib::LONG_EXEMPT]['value'] = 10000000;
		$before = DeclarationLib::getGaps($data['declaration'], $data['result'], TRUE)['dep']['before'];

		$data['declaration']['cases'][DeclarationLib::LONG_EXEMPT]['value'] = 10001500;

		$this->assertEquals($before - 1500, DeclarationLib::getGaps($data['declaration'], $data['result'], TRUE)['dep']['before'], 'à la 2139, D-7exempt abaisse la borne de l\'exploitant individuel d\'autant');
		$this->assertEquals([], DeclarationLib::getGaps($data['declaration'], $data['result'], FALSE)['dep'], 'et laisse celle d\'une société');

	}

	/**
	 * L'exercice 2026 de F5 passé au réel normal, qui fait la 2143, et sa liasse.
	 */
	private function getTaxReturnData2143(): array {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYear['taxSystem'] = \financialYear\FinancialYear::BA_REEL_NORMAL;
		$eFinancialYear['incomeTax'] = \financialYear\FinancialYear::IR;

		// build() ne s'applique pas à un décor qui pose le régime sans formulaire
		\financialYear\FinancialYear::model()->update($eFinancialYear, $eFinancialYear->extracts(['taxSystem', 'incomeTax']));

		$eStructure = $this->getStructure();

		return [
			$eFinancialYear,
			TaxReturnLib::getData2143($eStructure, $eFinancialYear, TRUE, TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear))),
		];

	}

	private function getAssociateIds(array $controls, string $code): array {

		$ids = [];

		foreach($controls as $control) {
			if($control['code'] === $code) {
				$ids[] = $control['associate']['id'];
			}
		}

		return $ids;

	}

	private function getForeignCountry(): \user\Country {

		return \user\Country::model()
			->select('id')
			->whereId('NOT IN', \user\UserSetting::COUNTRY_FRANCE)
			->get();

	}

}
?>
