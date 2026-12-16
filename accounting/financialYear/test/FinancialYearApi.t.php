<?php
namespace financialYear;

/**
 * Test bout-en-bout de l'API publique financialYear\FinancialYear (accounting/financialYear/api/FinancialYear_0_1beta.a.php),
 * via \ApiRoute::run() (cf \dev\ApiTest pour le principe : bypass OAuth + mock php://input).
 *
 * Période 1900 volontairement choisie pour ne chevaucher aucun exercice de la structure
 * (FinancialYear::build() rejette toute période qui chevauche un exercice existant).
 *
 * Le décor tient deux exercices ouverts, le plafond que la création refuse de dépasser : les cas qui
 * créent ferment d'abord le plus tardif. Les écritures que lisent le FEC, le grand livre et la balance
 * sont posées par chaque cas sur l'exercice ouvert le plus ancien.
 *
 * Lancement : dev/test package=financialYear file=FinancialYearApi
 */
class FinancialYearApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new FinancialYearModel();
	}

	/** Les fichiers déposés sur le disque échappent à la transaction que le cas annule. */
	private array $hashesStored = [];

	/** `getOpenFinancialYears()` est mémoïsé par structure, hors de la transaction que le cas annule. */
	public function tearDown(): void {

		foreach($this->hashesStored as $hash) {
			\media\MediaSetting::$mediaDriver->delete(new \media\FinancialYearPdfUi()->getBasenameByHash($hash));
		}

		$this->hashesStored = [];

		parent::tearDown();

		FinancialYearLib::deleteCache($this->eStructure);

	}

	private function closeLatestOpenFinancialYear(): void {

		// Sans build(), qui ne construit pas status, ni ClosingLib::closeFinancialYear(), qui joue écritures, reports et documents quand le cas ne veut que libérer une place d'exercice ouvert.
		FinancialYear::model()->update(FinancialYearLib::getLastOpen(), ['status' => FinancialYear::CLOSE]);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Le corps d'une création que seul le plafond d'exercices ouverts peut refuser. */
	private function assertCreateRefusedByOpenLimit(array $body): void {

		$this->assertEquals(2, FinancialYearLib::getOpenFinancialYears()->count(), 'le décor tient deux exercices ouverts');

		$response = $this->callApi('POST', 'financialYear', body: $body);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('max_financial_year_open', $response['body'][0]['code'] ?? NULL);

	}

	public function testList(): void {

		$response = $this->callApi('GET', 'financialYearList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	public function testCreateReadUpdate(): void {

		// taxSystem 'ba-reel-normal' : accountingMode/accountingType sont de toute façon forcés à
		// 'accounting'/'accrual' par FinancialYear::build() (étapes accountingMode.micro /
		// accountingType.reelNormal), donc peu importe la valeur envoyée ici.
		$body = [
			'taxSystem' => 'ba-reel-normal',
			'incomeTax' => 'is',
			'startDate' => '1900-01-01',
			'endDate' => '1900-12-31',
			'legalCategory' => 1000,
			'gaecFormat' => NULL,
			'associates' => NULL,
			'accountingMode' => 'accounting',
			'accountingType' => 'accrual',
			'plan' => 'agricultural'
		];

		$this->assertCreateRefusedByOpenLimit($body);
		$this->closeLatestOpenFinancialYear();

		$create = $this->callApi('POST', 'financialYear', body: $body);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals('1900-01-01', $create['body']['startDate'] ?? NULL);
		$this->assertEquals('open', $create['body']['status'] ?? NULL);
		$this->assertTrue(($create['body']['id'] ?? NULL) > 0);

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'financialYear/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals('ba-reel-normal', $read['body']['taxSystem'] ?? NULL);
		$this->assertEquals('is', $read['body']['incomeTax'] ?? NULL);

		// startDate/endDate/plan ne sont pas dans FinancialYearLib::getPropertiesUpdate() : seuls
		// taxSystem/legalCategory/gaecFormat/associates/accountingMode/accountingType sont modifiables.
		$update = $this->callApi('PUT', 'financialYear/{id}', body: [
			'taxSystem' => 'ba-reel-simplifie',
			'incomeTax' => 'ir',
			'legalCategory' => 1000,
			'gaecFormat' => NULL,
			'associates' => NULL,
			'accountingMode' => 'accounting',
			'accountingType' => 'accrual'
		], get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('ba-reel-simplifie', $update['body']['taxSystem'] ?? NULL);
		$this->assertEquals('ir', $update['body']['incomeTax'] ?? NULL);

		$body = [
			'legalCategory' => 1000,
			'gaecFormat' => NULL,
			'associates' => NULL,
			'accountingMode' => 'accounting',
			'accountingType' => 'accrual'
		];

		$refused = $this->callApi('PUT', 'financialYear/{id}', body: $body + ['taxSystem' => 'ba-reel-simplifie'], get: ['id' => $id]);
		$this->assertEquals(400, $refused['status'], 'au réel, l\'impôt est demandé');
		$this->assertEquals('FinancialYear::incomeTax.required', $refused['body'][0]['code'] ?? NULL);

		$refused = $this->callApi('PUT', 'financialYear/{id}', body: $body + ['taxSystem' => 'micro-ba', 'incomeTax' => 'is'], get: ['id' => $id]);
		$this->assertEquals(400, $refused['status'], 'au micro, l\'impôt est refusé');
		$this->assertEquals('FinancialYear::incomeTax.micro', $refused['body'][0]['code'] ?? NULL);

		$micro = $this->callApi('PUT', 'financialYear/{id}', body: $body + ['taxSystem' => 'micro-ba'], get: ['id' => $id]);
		$this->assertEquals(200, $micro['status']);
		$this->assertTrue(array_key_exists('incomeTax', $micro['body']) and $micro['body']['incomeTax'] === NULL, 'passé au micro, l\'exercice perd son impôt');

	}

	/** La suppression n'est pas exposée : elle emporterait toute la comptabilité de l'exercice. */
	public function testDeleteIsNotExposed(): void {

		$response = $this->callApi('DELETE', 'financialYear/{id}', get: ['id' => 999999999]);

		$this->assertEquals(405, $response['status']);
		$this->assertEquals('method_not_allowed', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Les états financiers générés d'un exercice clos sont rendus par type, sous l'adresse de la route
	 * de l'API qui sert le PDF, jamais sous celle du stockage ; un échec ne l'est pas, ni le fichier
	 * d'un exercice ouvert, que l'écran régénère à chaque téléchargement.
	 */
	public function testReadDocuments(): void {

		$eFinancialYear = $this->getDoubleEntryFinancialYear();

		// Sans build() : ni PdfContentLib ni DocumentLib ne déclarent de propriétés de création, build() ne construirait rien.

		// La vingtième lettre dit l'extension du fichier (MediaSetting::IMAGES_EXTENSIONS), 'f' pour un PDF.
		$ePdfContent = new PdfContent(['hash' => \media\UtilLib::generateHash().'f']);
		$ePdfContentPrevious = new PdfContent(['hash' => \media\UtilLib::generateHash().'f']);

		PdfContentLib::create($ePdfContent);
		PdfContentLib::create($ePdfContentPrevious);

		$eDocumentGenerated = new Document([
			'financialYear' => $eFinancialYear,
			'type' => DocumentLib::BALANCE,
			'generation' => Document::SUCCESS,
			'generationAt' => \Clock::datetime(),
			'content' => $ePdfContent,
		]);

		// Une génération qui échoue garde le contenu de la précédente : seul le statut l'écarte.
		$eDocumentFailed = new Document([
			'financialYear' => $eFinancialYear,
			'type' => DocumentLib::BOOK,
			'generation' => Document::FAIL,
			'generationAt' => \Clock::datetime(),
			'content' => $ePdfContentPrevious,
		]);

		DocumentLib::create($eDocumentGenerated);
		DocumentLib::create($eDocumentFailed);

		\media\MediaSetting::$mediaDriver->sendBinary('%PDF-1.4', new \media\FinancialYearPdfUi()->getBasenameByHash($ePdfContent['hash']));
		$this->hashesStored[] = $ePdfContent['hash'];

		// L'exercice est encore ouvert : le fichier enregistré n'est ni annoncé ni servi.
		$open = $this->callApi('GET', 'financialYear/{id}', get: ['id' => $eFinancialYear['id']]);

		$this->assertEquals(200, $open['status']);
		$this->assertEquals([], $open['body']['documents'], 'aucun document d\'un exercice ouvert');

		$openDownload = $this->callApi('GET', 'financialYear/{id}/document', get: ['id' => $eFinancialYear['id'], 'type' => DocumentLib::BALANCE]);

		$this->assertEquals(412, $openDownload['status'], 'le fichier d\'un exercice ouvert ne se télécharge pas');
		$this->assertEquals('no_document', $openDownload['body'][0]['code'] ?? NULL);

		// Sans build(), qui ne construit ni status ni closeDate, ni ClosingLib::closeFinancialYear(), qui régénérerait les documents que le cas pose à la main.
		FinancialYear::model()->update($eFinancialYear, ['status' => FinancialYear::CLOSE, 'closeDate' => \Clock::date()]);

		$response = $this->callApi('GET', 'financialYear/{id}', get: ['id' => $eFinancialYear['id']]);

		$this->assertEquals(200, $response['status']);

		$url = $response['body']['documents'][DocumentLib::BALANCE] ?? '';

		$this->assertTrue(str_ends_with($url, '/financialYear/'.$eFinancialYear['id'].'/document?type='.DocumentLib::BALANCE), 'la balance générée, sous la route de l\'API');
		$this->assertFalse(str_contains($url, $ePdfContent['hash']), 'aucune adresse ne porte le hash du fichier');
		$this->assertFalse(array_key_exists(DocumentLib::BOOK, $response['body']['documents']), 'le grand livre en échec n\'est pas rendu');

		$download = $this->callApi('GET', 'financialYear/{id}/document', get: ['id' => $eFinancialYear['id'], 'type' => DocumentLib::BALANCE]);

		$this->assertEquals(200, $download['status']);
		$this->assertEquals('%PDF-1.4', $download['body'] ?? NULL, 'le PDF tel qu\'il est enregistré');

		$failed = $this->callApi('GET', 'financialYear/{id}/document', get: ['id' => $eFinancialYear['id'], 'type' => DocumentLib::BOOK]);

		$this->assertEquals(412, $failed['status'], 'un document en échec ne se télécharge pas');

	}

	/** Un exercice sans document généré rend une liste vide, pas une erreur. */
	public function testReadWithoutDocuments(): void {

		$response = $this->callApi('GET', 'financialYearList', get: ['limit' => 100]);

		$this->assertEquals(200, $response['status']);

		foreach($response['body']['list'] as $financialYear) {
			$this->assertTrue(is_array($financialYear['documents']));
		}

	}

	/**
	 * Le fichier des écritures : son en-tête, autant de lignes que d'écritures, et le nom que le
	 * produit lui donne. Le contenu est rendu tel quel, une adresse de téléchargement demandant une
	 * session web que l'appelant n'a pas.
	 */
	public function testFec(): void {

		$eFinancialYear = $this->createDoubleEntryFinancialYear();

		$operations = \journal\Operation::model()
			->whereDate('>=', $eFinancialYear['startDate'])
			->whereDate('<=', $eFinancialYear['endDate'])
			->where('amount != 0')
			->count();

		$this->assertEquals(7, $operations, 'les sept lignes posées');

		$response = $this->callApi('GET', 'financialYear/{id}/fec', get: ['id' => $eFinancialYear['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($operations, $response['body']['lines'] ?? NULL, 'une ligne par écriture, hors en-tête');
		$this->assertTrue(str_ends_with($response['body']['filename'] ?? '', '.txt'));
		$this->assertTrue(str_contains($response['body']['filename'] ?? '', 'FEC'));

		$lines = explode("\n", trim($response['body']['content'] ?? ''));

		$this->assertEquals($operations + 1, count($lines), 'le fichier porte son en-tête en plus');
		$this->assertTrue(str_starts_with($lines[0], 'JournalCode'), 'la première ligne est l\'en-tête réglementaire');

	}

	/**
	 * Un exercice au livre des recettes n'a pas de FEC : ce régime ne tient pas d'écritures en partie
	 * double. C'est le refus que l'écran rend en 404, dit ici en 412.
	 */
	public function testFecIsRefusedForCashReceipts(): void {

		// L'exercice est posé plutôt que cherché : la structure de référence n'en tient aucun au livre
		// des recettes, et un cas qui se serait contenté de ce qu'il trouve n'aurait rien éprouvé. La
		// transaction du test l'annule.
		$eFinancialYear = new \financialYear\FinancialYear([
			'startDate' => '1900-01-01',
			'endDate' => '1900-12-31',
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS,
			'accountingType' => \financialYear\FinancialYear::CASH,
			'legalCategory' => 1000,
			'status' => \financialYear\FinancialYear::OPEN
		]);

		\financialYear\FinancialYear::model()->insert($eFinancialYear);

		$this->assertTrue($eFinancialYear['id'] > 0, 'l\'exercice au livre des recettes est posé');

		$response = $this->callApi('GET', 'financialYear/{id}/fec', get: ['id' => $eFinancialYear['id']]);

		$this->assertEquals(412, $response['status']);
		$this->assertEquals('no_fec', $response['body'][0]['code'] ?? NULL);

	}

	private function getDoubleEntryFinancialYear(): FinancialYear {

		return FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereAccountingMode(FinancialYear::ACCOUNTING)
			->whereStatus(FinancialYear::OPEN)
			->sort(['startDate' => SORT_ASC])
			->get();

	}

	/**
	 * Le même exercice, avec trois écritures équilibrées sur cinq comptes : un achat au premier jour,
	 * puis une vente ventilée sur deux comptes de la classe 701 et des frais deux mois plus tard. Le
	 * premier mois ne porte donc que l'achat, et la balance à trois chiffres rassemble les deux ventes.
	 */
	private function createDoubleEntryFinancialYear(): FinancialYear {

		$eFinancialYear = $this->getDoubleEntryFinancialYear();

		$this->assertTrue($eFinancialYear->notEmpty(), 'le décor tient un exercice ouvert en comptabilité d\'engagement');

		$later = date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 2 MONTH'));

		$groups = [
			[$eFinancialYear['startDate'], [['606', \journal\Operation::DEBIT, 120.0], ['512', \journal\Operation::CREDIT, 120.0]]],
			[$later, [['512', \journal\Operation::DEBIT, 300.0], ['701', \journal\Operation::CREDIT, 200.0], ['7011', \journal\Operation::CREDIT, 100.0]]],
			[$later, [['627', \journal\Operation::DEBIT, 15.0], ['512', \journal\Operation::CREDIT, 15.0]]],
		];

		foreach($groups as $position => [$date, $lines]) {

			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

			foreach($lines as [$accountNumber, $type, $amount]) {

				\journal\OperationLib::createFromValues([
					'financialYear' => $eFinancialYear['id'],
					'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
					'hash' => $hash,
					'accountNumber' => $accountNumber,
					'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
					'date' => $date,
					'paymentDate' => NULL,
					'description' => 'Écriture de l\'API '.$position,
					'document' => 'API-'.$position,
					'amount' => $amount,
					'type' => $type,
					'vatRate' => 0,
				]);

			}

		}

		return $eFinancialYear;

	}

	/**
	 * Le grand livre : les écritures rangées sous leur compte, le solde qui court d'une ligne à la
	 * suivante, et un livre qui se solde.
	 *
	 * L'équilibre est le contrôle qui porte : en partie double, la somme des débits égale celle des
	 * crédits, et un regroupement qui perdrait ou compterait deux fois une écriture le romprait.
	 */
	public function testBook(): void {

		$eFinancialYear = $this->createDoubleEntryFinancialYear();

		$response = $this->callApi('GET', 'financialYear/{id}/book', get: ['id' => $eFinancialYear['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(count($response['body']['accounts']) > 0, 'l\'exercice porte des comptes mouvementés');
		$this->assertEquals($response['body']['debit'], $response['body']['credit'], 'le livre entier se solde');
		$this->assertEquals(0.0, $response['body']['balance'], 'et son solde est donc nul');

		$debit = 0.0;
		$credit = 0.0;
		$previous = NULL;
		$detailed = 0;

		foreach($response['body']['accounts'] as $account) {

			$ordered = ($previous === NULL or $account['account'] > $previous);
			$previous = $account['account'];

			$debit = round($debit + $account['debit'], 2);
			$credit = round($credit + $account['credit'], 2);

			// Le détail est éprouvé sur les trois premiers comptes seulement : le vérifier sur les
			// milliers d'écritures de l'exercice noierait le nombre d'assertions, qui est le seul
			// signal quand une exception interrompt un cas sans compter d'échec. Ce que le détail
			// prouverait sur l'ensemble, les deux totaux ci-dessous le prouvent en deux assertions.
			if($ordered === FALSE or $detailed >= 3) {

				$this->assertTrue($ordered, 'les comptes se suivent dans l\'ordre');
				continue;

			}

			$detailed++;

			$this->assertEquals(
				round($account['debit'] - $account['credit'], 2),
				$account['balance'],
				'le solde du compte '.$account['account'].' est son débit moins son crédit'
			);

			$running = 0.0;

			foreach($account['operations'] as $operation) {

				// Une ligne porte l'un ou l'autre, jamais les deux : c'est ce qui fait d'elle un débit
				// ou un crédit.
				$this->assertTrue(
					($operation['debit'] === NULL) !== ($operation['credit'] === NULL),
					'l\'écriture '.$operation['id'].' est soit au débit soit au crédit'
				);

				$running = round($running + ($operation['debit'] ?? -$operation['credit']), 2);

				$this->assertEquals($running, $operation['balance'], 'le solde court d\'une ligne à la suivante');

			}

			$this->assertEquals($account['balance'], $running, 'la dernière ligne du compte porte son solde');

		}

		$this->assertEquals(3, $detailed, 'trois comptes au moins ont été éprouvés en détail');
		$this->assertEquals($response['body']['debit'], $debit, 'le total du livre est la somme de ses comptes');
		$this->assertEquals($response['body']['credit'], $credit);

	}

	/**
	 * Le filtre de compte, éprouvé sur un exercice qui en porte plusieurs : une réponse restreinte à
	 * un seul compte serait juste même si le filtre ne s'appliquait pas.
	 */
	public function testBookFiltersByAccount(): void {

		$eFinancialYear = $this->createDoubleEntryFinancialYear();

		$all = $this->callApi('GET', 'financialYear/{id}/book', get: ['id' => $eFinancialYear['id']]);

		$this->assertTrue(count($all['body']['accounts']) > 1, 'l\'exercice mouvemente plusieurs comptes');

		$accountLabel = $all['body']['accounts'][0]['account'];

		$filtered = $this->callApi('GET', 'financialYear/{id}/book', get: [
			'id' => $eFinancialYear['id'],
			'accountLabel' => $accountLabel
		]);

		$this->assertEquals(200, $filtered['status']);
		$this->assertEquals(1, count($filtered['body']['accounts']), 'le filtre écarte les autres comptes');
		$this->assertEquals($accountLabel, $filtered['body']['accounts'][0]['account']);
		$this->assertEquals(
			count($all['body']['accounts'][0]['operations']),
			count($filtered['body']['accounts'][0]['operations']),
			'le compte garde toutes ses écritures'
		);

	}

	/**
	 * La balance dit du même exercice ce que le grand livre déroule : deux calculs sans rapport l'un
	 * avec l'autre, TrialBalanceLib agrégeant en SQL là où OperationLib regroupe en PHP. Leurs totaux
	 * ne peuvent coïncider que s'ils lisent les mêmes écritures.
	 */
	public function testBalanceMatchesBook(): void {

		$eFinancialYear = $this->createDoubleEntryFinancialYear();

		$book = $this->callApi('GET', 'financialYear/{id}/book', get: ['id' => $eFinancialYear['id']]);
		$balance = $this->callApi('GET', 'financialYear/{id}/balance', get: ['id' => $eFinancialYear['id'], 'precision' => 8]);

		$this->assertEquals(200, $balance['status']);
		$this->assertTrue(count($balance['body']['lines']) > 0);

		$this->assertEquals($book['body']['debit'], $balance['body']['debit'], 'même débit total');
		$this->assertEquals($book['body']['credit'], $balance['body']['credit'], 'même crédit total');
		$this->assertEquals($balance['body']['debit'], $balance['body']['credit'], 'la balance se solde');

	}

	/**
	 * La précision commande le regroupement : à 3 chiffres les comptes se rassemblent par classe, à 8
	 * chacun tient sa ligne. Sans cet écart, le paramètre pourrait n'être pas lu du tout.
	 */
	public function testBalancePrecision(): void {

		$eFinancialYear = $this->createDoubleEntryFinancialYear();

		$coarse = $this->callApi('GET', 'financialYear/{id}/balance', get: ['id' => $eFinancialYear['id'], 'precision' => 3]);
		$fine = $this->callApi('GET', 'financialYear/{id}/balance', get: ['id' => $eFinancialYear['id'], 'precision' => 8]);

		$this->assertEquals(3, $coarse['body']['precision'] ?? NULL);
		$this->assertEquals(8, $fine['body']['precision'] ?? NULL);

		$this->assertTrue(
			count($fine['body']['lines']) > count($coarse['body']['lines']),
			'le détail porte plus de lignes que les classes'
		);

		// Le regroupement déplace les montants sans en perdre
		$this->assertEquals($fine['body']['debit'], $coarse['body']['debit']);

		foreach($coarse['body']['lines'] as $line) {
			$this->assertEquals(3, mb_strlen($line['number']), 'une ligne par classe à trois chiffres');
		}

	}

	/** Une précision hors des bornes de l'écran est refusée avant tout calcul. */
	public function testBalanceRejectsOutOfRangePrecision(): void {

		$eFinancialYear = $this->getDoubleEntryFinancialYear();

		$response = $this->callApi('GET', 'financialYear/{id}/balance', get: ['id' => $eFinancialYear['id'], 'precision' => 12]);

		$this->assertEquals(400, $response['status']);

	}

	/**
	 * La balance détaillée et le compte filtré vont jusqu'au numéro propre d'un tiers, de 10 caractères
	 * (chantier longueur-compte-tiers, décidé le 2026-11-07), comme sur l'écran : 9 y est ramené.
	 */
	public function testBalanceAndBookReachTheThirdPartyNumber(): void {

		$eFinancialYear = $this->getDoubleEntryFinancialYear();

		$detailed = $this->callApi('GET', 'financialYear/{id}/balance', get: ['id' => $eFinancialYear['id'], 'precision' => 10]);
		$this->assertEquals(200, $detailed['status'], 'la précision de 10 est admise');
		$this->assertEquals(10, $detailed['body']['precision'] ?? NULL);

		$bounded = $this->callApi('GET', 'financialYear/{id}/balance', get: ['id' => $eFinancialYear['id'], 'precision' => 9]);
		$this->assertEquals(10, $bounded['body']['precision'] ?? NULL, '9 est ramené à 10');

		$this->assertEquals(400, $this->callApi('GET', 'financialYear/{id}/balance', get: ['id' => $eFinancialYear['id'], 'precision' => 11])['status'], 'au-delà de 10, refusé');

		$this->assertEquals(200, $this->callApi('GET', 'financialYear/{id}/balance', get: ['id' => $eFinancialYear['id'], 'accountLabel' => '411DUPONAA'])['status'], 'un compte de 10 caractères filtre la balance');
		$this->assertEquals(200, $this->callApi('GET', 'financialYear/{id}/book', get: ['id' => $eFinancialYear['id'], 'accountLabel' => '411DUPONAA'])['status'], 'et le grand livre');
		$this->assertEquals(400, $this->callApi('GET', 'financialYear/{id}/book', get: ['id' => $eFinancialYear['id'], 'accountLabel' => '411DUPONAAB'])['status'], 'un compte de 11 caractères est refusé');

	}

	/**
	 * La période resserre la balance. Les bornes sont celles de l'exercice quand rien n'est demandé,
	 * et une date hors de l'exercice y est ramenée plutôt que refusée.
	 */
	public function testBalancePeriod(): void {

		$eFinancialYear = $this->createDoubleEntryFinancialYear();

		$full = $this->callApi('GET', 'financialYear/{id}/balance', get: ['id' => $eFinancialYear['id'], 'precision' => 8]);

		$half = $this->callApi('GET', 'financialYear/{id}/balance', get: [
			'id' => $eFinancialYear['id'],
			'precision' => 8,
			'dateFrom' => $eFinancialYear['startDate'],
			'dateTo' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 1 MONTH'))
		]);

		$this->assertEquals(200, $half['status']);
		$this->assertTrue($half['body']['debit'] < $full['body']['debit'], 'un mois porte moins que l\'exercice');

		$beyond = $this->callApi('GET', 'financialYear/{id}/balance', get: [
			'id' => $eFinancialYear['id'],
			'precision' => 8,
			'dateFrom' => '1900-01-01',
			'dateTo' => '2999-12-31'
		]);

		$this->assertEquals(200, $beyond['status']);
		$this->assertEquals($full['body']['debit'], $beyond['body']['debit'], 'les dates débordantes sont ramenées à l\'exercice');

	}

	/**
	 * Ni grand livre ni balance au livre des recettes : sans partie double, il n'y a pas de compte à
	 * solder. L'exercice est posé plutôt que cherché, la structure de référence n'en tenant aucun.
	 */
	public function testBookAndBalanceAreRefusedForCashReceipts(): void {

		$eFinancialYear = new \financialYear\FinancialYear([
			'startDate' => '1901-01-01',
			'endDate' => '1901-12-31',
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS,
			'accountingType' => \financialYear\FinancialYear::CASH,
			'legalCategory' => 1000,
			'status' => \financialYear\FinancialYear::OPEN
		]);

		\financialYear\FinancialYear::model()->insert($eFinancialYear);

		$this->assertTrue($eFinancialYear['id'] > 0, 'l\'exercice au livre des recettes est posé');

		$book = $this->callApi('GET', 'financialYear/{id}/book', get: ['id' => $eFinancialYear['id']]);

		$this->assertEquals(412, $book['status']);
		$this->assertEquals('no_book', $book['body'][0]['code'] ?? NULL);

		$balance = $this->callApi('GET', 'financialYear/{id}/balance', get: ['id' => $eFinancialYear['id']]);

		$this->assertEquals(412, $balance['status']);
		$this->assertEquals('no_balance', $balance['body'][0]['code'] ?? NULL);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'financialYear/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	public function testValidationErrorOverlappingPeriod(): void {

		$eFinancialYear = $this->getDoubleEntryFinancialYear();

		// La période de l'exercice ouvert le plus ancien, que le plafond laisse ensuite au contrôle de chevauchement (FinancialYear::build(), 'startDate.check')
		$body = [
			'taxSystem' => 'ba-reel-normal',
			'startDate' => $eFinancialYear['startDate'],
			'endDate' => $eFinancialYear['endDate'],
			'legalCategory' => 1000,
			'gaecFormat' => NULL,
			'associates' => NULL,
			'accountingMode' => 'accounting',
			'accountingType' => 'accrual',
			'plan' => 'agricultural'
		];

		$this->assertCreateRefusedByOpenLimit($body);
		$this->closeLatestOpenFinancialYear();

		$response = $this->callApi('POST', 'financialYear', body: $body);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('resource_error', $response['body'][0]['type'] ?? NULL);

	}

	/** Un type de document que le produit ne connaît pas se refuse en 400, un type connu reste à 412 tant qu'il n'est pas généré (glaçon G1, gestion#R1). */
	public function testDocumentUnknownType(): void {

		$eFinancialYear = $this->getDoubleEntryFinancialYear();

		foreach(['zzz', '', 'fec'] as $type) {

			$response = $this->callApi('GET', 'financialYear/{id}/document', get: ['id' => $eFinancialYear['id'], 'type' => $type]);

			$this->assertEquals(400, $response['status'], 'type « '.$type.' »');

		}

		$response = $this->callApi('GET', 'financialYear/{id}/document', get: ['id' => $eFinancialYear['id'], 'type' => DocumentLib::BALANCE]);

		$this->assertEquals(412, $response['status'], 'type connu, non généré');

	}

}
?>
