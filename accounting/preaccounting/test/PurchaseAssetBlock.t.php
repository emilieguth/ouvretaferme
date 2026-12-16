<?php
namespace preaccounting;

/**
 * Le bloc « À immobiliser » de la synthèse des achats (Q1 du sujet « une immobilisation depuis une ligne »,
 * bout 4) : après l'import d'un mois, les écritures de bien qu'une facture reçue a écrites et qui attendent
 * encore leur fiche (`PurchaseLib::getAssetsByMonth()`).
 *
 * Une écriture y entre tant qu'une part de son montant n'est rattachée à aucune fiche, et seulement si une
 * facture reçue l'a écrite : à l'engagement par la pièce de la facture, en trésorerie par celle de son
 * règlement. Le bloc ne propose rien sur un exercice fermé, ni sur une pièce qui porte une reprise d'acompte
 * (cas-limites, CL-I1-08), ni sur un avoir qu'aucune fiche ne peut recevoir. Le livre des recettes écrit
 * l'achat en charge : le bloc y reste vide.
 *
 * Les montants du décor sont TTC à 20 % : une ligne de 1 200,00 vaut 1 000,00 HT, une de 720,00 vaut
 * 600,00 HT. Une structure non assujettie porte le TTC à l'immobilisation.
 *
 * Lancement : dev/test package=preaccounting file=PurchaseAssetBlock
 */
class PurchaseAssetBlockTest extends AssetPurchaseFixtureTest {

	private const ACCOUNT_ASSET = '2154';

	/** Deux biens et une charge : les deux biens au bloc, à leur nom et à leur montant d'écriture, la charge non. */
	public function testEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$label = $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');

			[$eInvoicing, ] = $this->createPurchase([
				[self::ACCOUNT_ASSET, 1200.00, ['name' => 'Tronçonneuse']],
				[self::ACCOUNT_ASSET, 720.00, ['name' => 'Débroussailleuse']],
				[self::ACCOUNT_PURCHASE, 120.00, ['name' => 'Ficelle']],
			], NULL);

			$this->import($this->getDocumentMonth());

			$expected = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [
					['Tronçonneuse', $hasVat ? 1000.00 : 1200.00],
					['Débroussailleuse', $hasVat ? 600.00 : 720.00],
				],
				// L'achat s'écrit en charge (`RatioTransactionLib::getAccountFromItem()`), aucune écriture de bien
				\financialYear\FinancialYear::CASH_RECEIPTS => [],
			};

			$this->assertEquals($expected, $this->getAssets($eInvoicing, $this->getDocumentMonth()), $label.' : les biens de la facture, sans la charge');

			// Le fournisseur et la facture ne se nomment qu'en tête de la suite de ses biens
			$this->assertEquals(
				match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => [FALSE, TRUE],
					\financialYear\FinancialYear::CASH_RECEIPTS => [],
				},
				$this->getFollowups($eInvoicing, $this->getDocumentMonth()),
				$label.' : seul le premier bien de la facture ouvre sa suite'
			);

		});

		// La structure connectée mémoïse son assujettissement au-delà de la transaction du test
		$this->setHasVat(TRUE);

	}

	/**
	 * En trésorerie, l'écriture du bien est dans la pièce du règlement, dont l'empreinte est sur le règlement et non
	 * sur la facture : le bloc retrouve la facture par lui.
	 */
	public function testCashFindsInvoiceByPayment(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		[$eInvoicing, ] = $this->createPurchase([
			[self::ACCOUNT_ASSET, 1200.00, ['name' => 'Tronçonneuse']],
		], 1200.00);

		$this->import($this->getPaymentMonth());

		$this->assertEquals([['Tronçonneuse', 1000.00]], $this->getAssets($eInvoicing, $this->getPaymentMonth()), 'le bien réglé, retrouvé par son règlement');

	}

	/** Une fiche qui justifie tout le montant sort l'écriture du bloc ; une fiche qui n'en justifie qu'une part l'y laisse. */
	public function testAttachedAssetLeaves(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoicing, ] = $this->createPurchase([
			[self::ACCOUNT_ASSET, 1200.00, ['name' => 'Tronçonneuse']],
			[self::ACCOUNT_ASSET, 720.00, ['name' => 'Débroussailleuse']],
		], NULL);

		$this->import($this->getDocumentMonth());

		$cOperation = $this->getAssetOperations($eInvoicing);

		if($this->assertEquals(2, $cOperation->count(), 'les deux biens sont importés') === FALSE) {
			return;
		}

		$operations = [];

		foreach($cOperation as $eOperation) {
			$operations[] = $eOperation;
		}

		[$eOperationSaw, $eOperationBrush] = $operations;

		$this->attach($eOperationSaw, \journal\OperationAsset::MATCH, 1000.00);
		$this->attach($eOperationBrush, \journal\OperationAsset::MATCH, 400.00);

		$this->assertEquals([['Débroussailleuse', 600.00]], $this->getAssets($eInvoicing, $this->getDocumentMonth()), 'la tronçonneuse a sa fiche entière, la débroussailleuse n\'en a qu\'une part');

	}

	/** Le bloc est celui du mois affiché, et d'un exercice ouvert : une fiche ne se fait pas dans un exercice clos. */
	public function testOtherMonthAndClosedYear(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoicing, ] = $this->createPurchase([
			[self::ACCOUNT_ASSET, 1200.00, ['name' => 'Tronçonneuse']],
		], NULL);

		$this->import($this->getDocumentMonth());

		$monthNext = date('Y-m-d', strtotime($this->getDocumentMonth().' + 1 MONTH'));

		$this->assertEquals([['Tronçonneuse', 1000.00]], $this->getAssets($eInvoicing, $this->getDocumentMonth()), 'le bien est au bloc de son mois');
		$this->assertEquals([], $this->getAssets($eInvoicing, $monthNext), 'il n\'est pas au bloc du mois suivant');

		// L'exercice clos est porté par l'élément seul : clore l'exercice du décor en base fermerait aussi l'import et les autres cas du fichier
		$eFinancialYearClosed = clone $this->getFinancialYear();
		$eFinancialYearClosed['status'] = \financialYear\FinancialYear::CLOSE;
		$eFinancialYearClosed['closeDate'] = $eFinancialYearClosed['endDate'];

		$this->assertEquals([], $this->getAssets($eInvoicing, $this->getDocumentMonth(), $eFinancialYearClosed), 'un exercice clos ne propose rien');

	}

	/** Une écriture de bien saisie à la main n'a pas de facture reçue derrière elle : le journal filtré la propose déjà. */
	public function testHandWrittenEntryIsLeftToJournal(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eFinancialYear = $this->getFinancialYear();

		$eOperation = \journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => self::ACCOUNT_ASSET,
			'accountLabel' => self::ACCOUNT_ASSET.'0000',
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Tracteur saisi à la main',
			'type' => \journal\Operation::DEBIT,
			'amount' => 5000.0,
		]);

		$from = $this->getDocumentMonth();
		$operationIds = \journal\OperationLib::getWithoutAssetByMonth($eFinancialYear, $from, date('Y-m-t', strtotime($from)))->getIds();

		$this->assertTrue(in_array($eOperation['id'], $operationIds), 'l\'écriture attend sa fiche dans le mois');
		$this->assertFalse(PurchaseLib::getAssetsByMonth($this->getStructureAccounting(), $eFinancialYear, $from, date('Y-m-t', strtotime($from)))->offsetExists($eOperation['id']), 'mais n\'est pas au bloc des achats');

	}

	/**
	 * Une pièce qui porte une reprise d'acompte (une ligne au 409) ne donne pas à l'écriture du bien son prix entier :
	 * la fiche se fait à la main (cas-limites, CL-I1-08).
	 */
	public function testDepositTakeoverIsLeftOut(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoicing, ] = $this->createPurchase([
			[self::ACCOUNT_ASSET, 1200.00, ['name' => 'Tronçonneuse']],
		], NULL);

		$this->import($this->getDocumentMonth());

		$eOperation = $this->getAssetOperations($eInvoicing)->first();

		if($this->assertDiffer(NULL, $eOperation, 'le bien est importé') === FALSE) {
			return;
		}

		$this->assertEquals([['Tronçonneuse', 1000.00]], $this->getAssets($eInvoicing, $this->getDocumentMonth()), 'sans reprise, le bien est au bloc');

		// La ligne de reprise posée dans la pièce comme la génération l'y écrit (`FecLib::generateInvoicingDepositTakeover()`),
		// sans monter l'acompte et sa facture : c'est la seule présence du 409 dans la pièce que le bloc lit.
		$eFinancialYear = $this->getFinancialYear();

		\journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => $eOperation['date'],
			'accountNumber' => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS,
			'accountLabel' => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS.'00000',
			'journalCode' => $eOperation['journalCode']['id'],
			'hash' => $eOperation['hash'],
			'description' => $eInvoicing['number'],
			'type' => \journal\Operation::CREDIT,
			'amount' => 200.0,
		]);

		$this->assertEquals([], $this->getAssets($eInvoicing, $this->getDocumentMonth()), 'avec une reprise d\'acompte dans la pièce, le bien n\'est plus proposé');

	}

	/**
	 * Un avoir ne fait pas naître de fiche, il se rattache à celle du bien (ADD, qui baisse sa valeur). Il n'est au bloc
	 * que si une fiche du même compte peut le recevoir : une fiche sortie ne le peut pas (`Asset::acceptAttach()`).
	 */
	public function testCreditNoteNeedsAnAttachableAsset(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		[$eInvoicing, ] = $this->createPurchase([
			[self::ACCOUNT_ASSET, 1200.00, ['name' => 'Tronçonneuse']],
		], NULL, ['type' => 381]);

		$this->import($this->getDocumentMonth());

		$eOperation = $this->getAssetOperations($eInvoicing)->first();

		if($this->assertDiffer(NULL, $eOperation, 'l\'avoir est importé') === FALSE) {
			return;
		}

		$this->assertEquals(\journal\Operation::CREDIT, $eOperation['type'], 'l\'avoir crédite le bien');
		$this->assertFalse($eOperation->acceptCreateAsset(), 'un avoir ne fait pas naître de fiche');

		// Les deux changements de statut ci-dessous passent par le modèle, sans build() ni AssetLib. Aucun
		// formulaire ne pose un statut : une fiche ne sort que par une cession, qui écrit ses écritures de
		// sortie, et AssetLib::update() recalcule la date de fin et le dérogatoire d'une fiche complète. Le
		// cas n'éprouve que la sortie que lit Asset::acceptAttach(), le décor veut ce statut et rien d'autre.
		// Toutes les fiches de ce compte dans la structure du décor sont sorties le temps du test.
		\asset\Asset::model()
			->whereAccountLabel($eOperation['accountLabel'])
			->update(['status' => \asset\Asset::SCRAPPED]);

		$eAsset = $this->createAsset($eOperation['accountLabel'], \asset\Asset::SCRAPPED);

		$this->assertEquals([], $this->getAssets($eInvoicing, $this->getDocumentMonth()), 'aucune fiche du compte ne peut recevoir l\'avoir : il n\'est pas proposé');

		\asset\Asset::model()->update($eAsset, ['status' => \asset\Asset::ONGOING]);

		$this->assertEquals([['Tronçonneuse', -1000.00]], $this->getAssets($eInvoicing, $this->getDocumentMonth()), 'une fiche en service peut le recevoir : il est proposé, en négatif');

	}

	/** Les biens du bloc qui viennent de cette facture, par leur nom et leur montant. */
	private function getAssets(\invoicing\Invoicing $eInvoicing, string $from, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): array {

		if($eFinancialYear->empty()) {
			$eFinancialYear = $this->getFinancialYear();
		}

		return PurchaseLib::getAssetsByMonth($this->getStructureAccounting(), $eFinancialYear, $from, date('Y-m-t', strtotime($from)))
			->find(fn($eOperation) => $eOperation['eInvoicing']->is($eInvoicing))
			->makeArray(fn($eOperation) => [$eOperation['assetName'], $eOperation['assetAmount']]);

	}

	private function getFollowups(\invoicing\Invoicing $eInvoicing, string $from): array {

		return PurchaseLib::getAssetsByMonth($this->getStructureAccounting(), $this->getFinancialYear(), $from, date('Y-m-t', strtotime($from)))
			->find(fn($eOperation) => $eOperation['eInvoicing']->is($eInvoicing))
			->makeArray(fn($eOperation) => $eOperation['isFollowup']);

	}

	/** Les écritures de bien que l'import de la facture a écrites, dans l'ordre de la facture. */
	private function getAssetOperations(\invoicing\Invoicing $eInvoicing): \Collection {

		$hash = \invoicing\Invoicing::model()->select(['accountingHash'])->whereId($eInvoicing['id'])->get()['accountingHash'];

		return \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereHash($hash)
			->whereAccountLabel('LIKE', self::ACCOUNT_ASSET.'%')
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	private function attach(\journal\Operation $eOperation, string $mode, float $amount): void {

		\asset\AssetLib::attach(new \journal\OperationAsset([
			'operation' => $eOperation,
			'asset' => $this->createAsset($eOperation['accountLabel'], \asset\Asset::ONGOING),
			'amount' => $amount,
			'mode' => $mode,
		]));

	}

	/**
	 * Une fiche du compte demandé, sans dotation. Insérée sans `build()` : le test veut une fiche sortie sans les
	 * écritures de sa sortie, que le formulaire ne sait pas faire, et `build()` n'y vérifierait que des bornes que
	 * les valeurs posées tiennent.
	 */
	private function createAsset(string $accountLabel, string $status): \asset\Asset {

		$eFinancialYear = $this->getFinancialYear();
		$startDate = $eFinancialYear['startDate'];

		$eAsset = new \asset\Asset([
			'accountNumber' => self::ACCOUNT_ASSET,
			'accountLabel' => $accountLabel,
			'value' => 1000.0,
			'residualValue' => 0.0,
			'description' => 'Fiche du décor',
			'economicMode' => \asset\Asset::LINEAR,
			'economicDuration' => 60,
			'fiscalMode' => \asset\Asset::LINEAR,
			'fiscalDuration' => 60,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $startDate,
			'startDate' => $startDate,
			'endDate' => date('Y-m-d', strtotime($startDate.' + 60 month - 1 day')),
			'status' => $status,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		\asset\Asset::model()->insert($eAsset);

		return $eAsset;

	}

}
?>
