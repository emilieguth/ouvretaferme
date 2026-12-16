<?php
namespace asset;

/**
 * Le rattachement d'un achat à la fiche qui en porte déjà le prix ne double plus sa valeur (chantier
 * cession-immo, lot L31).
 *
 * Une fiche saisie à part, à 3 000 €, puis l'écriture de son achat, à 3 000 € : rattachée en dépense
 * complémentaire, l'écriture portait la fiche à 6 000 € (`AssetLib::attach()`), et au livre des recettes
 * le prix de revient de la plus-value avec elle. Le refus est celui de l'égalité au centime entre le
 * montant ajouté et ce qui reste à justifier sur la fiche : une vraie dépense complémentaire reste ouverte,
 * sur une fiche justifiée comme sur une fiche dont le prix n'a pas d'écriture.
 *
 * Décor : F1, celui de `SaleFixtureTest`, l'exercice 2026 posé tour à tour dans chacun des quatre régimes.
 *
 * Lancement : dev/test package=asset file=AttachTwin
 */
class AttachTwinTest extends SaleFixtureTest {

	private const VALUE = 3000.0;
	private const EXPENSE = 200.0;

	public function testEachRegimeTheTwinPurchaseIsRefusedAsAComplementaryExpense(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$eAsset = $this->createAssetAlone($accountingMode);
			$eOperation = $this->createOperation(self::VALUE);

			$fw = $this->attach($eOperation, $eAsset, \journal\OperationAsset::ADD, self::VALUE);

			$this->assertTrue($fw->has('OperationAsset::amount.twin'), $regime.' : l\'achat qui fait déjà le prix de la fiche n\'est pas une dépense complémentaire : '.$fw);
			$this->assertEquals(self::VALUE, AssetLib::getById($eAsset['id'])['value'], $regime.' : la fiche garde sa valeur');

			$fw = $this->attach($eOperation, $eAsset, \journal\OperationAsset::MATCH, self::VALUE);

			$this->assertTrue($fw->ok(), $regime.' : le même achat la justifie : '.$fw);

			$eAssetJustified = AssetLib::getById($eAsset['id']);

			$this->assertEquals(self::VALUE, $eAssetJustified['value'], $regime.' : la justification ne change pas la valeur');
			$this->assertEquals(0.0, $eAssetJustified->amountLeftToAttach(), $regime.' : la fiche est entièrement justifiée');

		});

		$this->assertTrue(\journal\AlertUi::getError('OperationAsset::amount.twin', []) !== NULL, 'le refus a son message');

	}

	/** Des frais après coup sur une fiche justifiée par son achat : la valeur monte d'autant. */
	public function testEachRegimeAComplementaryExpenseStillAddsToAJustifiedAsset(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$eAsset = $this->createAssetAlone($accountingMode);

			$this->assertTrue($this->attach($this->createOperation(self::VALUE), $eAsset, \journal\OperationAsset::MATCH, self::VALUE)->ok(), $regime.' : l\'achat justifie la fiche');

			$fw = $this->attach($this->createOperation(self::EXPENSE), $eAsset, \journal\OperationAsset::ADD, self::EXPENSE);

			$this->assertTrue($fw->ok(), $regime.' : les frais se rattachent en dépense complémentaire : '.$fw);
			$this->assertEquals(self::VALUE + self::EXPENSE, AssetLib::getById($eAsset['id'])['value'], $regime.' : la valeur monte du montant des frais');

		});

	}

	/**
	 * Le cas qui interdit une règle plus large : une fiche dont le prix n'a aucune écriture (reprise, achat
	 * jamais rattaché) garde toute sa valeur à justifier, et des frais d'un autre montant s'y ajoutent.
	 */
	public function testEachRegimeAComplementaryExpenseStillAddsToAnUnjustifiedAsset(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$eAsset = $this->createAssetAlone($accountingMode);

			$fw = $this->attach($this->createOperation(self::EXPENSE), $eAsset, \journal\OperationAsset::ADD, self::EXPENSE);

			$this->assertTrue($fw->ok(), $regime.' : des frais d\'un autre montant que le reste à justifier se rattachent : '.$fw);
			$this->assertEquals(self::VALUE + self::EXPENSE, AssetLib::getById($eAsset['id'])['value'], $regime.' : la valeur monte du montant des frais');

		});

	}

	/** Un avoir au montant du reste à justifier baisse la valeur au lieu de la doubler : il se rattache. */
	public function testEachRegimeACreditEqualToTheRemainderStillAdds(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$eAsset = $this->createAssetAlone($accountingMode);

			$fw = $this->attach($this->createOperation(self::VALUE, \journal\Operation::CREDIT), $eAsset, \journal\OperationAsset::ADD, self::VALUE);

			$this->assertTrue($fw->ok(), $regime.' : un avoir n\'est pas une jumelle : '.$fw);
			$this->assertEquals(0.0, AssetLib::getById($eAsset['id'])['value'], $regime.' : l\'avoir baisse la valeur de son montant');

		});

	}

	/**
	 * L'autocomplétion du panneau propose la fiche quand rien n'est écarté. La liste des fiches déjà choisies arrive
	 * en chaîne, vide sur un panneau neuf ; lue telle quelle, elle devenait `['']`, que la requête écarte depuis
	 * 4993ab91a, et le `NOT IN` vidé ne rendait plus aucune fiche.
	 */
	public function testEachRegimeTheAutocompleteOffersTheAssetWithNothingExcluded(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$eAsset = $this->createAssetAlone($accountingMode);

			foreach([\journal\OperationAsset::MATCH, \journal\OperationAsset::ADD] as $mode) {

				$this->assertTrue(in_array($eAsset['id'], $this->queryAssets($mode, '')->getIds()), $regime.', '.$mode.' : rien d\'écarté, la fiche est proposée');
				$this->assertFalse(in_array($eAsset['id'], $this->queryAssets($mode, (string)$eAsset['id'])->getIds()), $regime.', '.$mode.' : écartée, elle ne l\'est plus');

			}

		});

	}

	/** La page `asset/:query` exécutée pour de vrai (`\Page::execute`), comme `runDisposePage()`, avec ce que poste le panneau. */
	private function queryAssets(string $mode, string $excludedAssets): \Collection {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		// StructureLib::load() lit REQUEST('structure'), la page lit GET('accountLabel') et le reste en POST
		$get = ['structure' => (string)static::STRUCTURE, 'accountLabel' => '21540000'];
		$post = ['mode' => $mode, 'query' => '', 'excludedAssets' => $excludedAssets];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$get, $post, $get + $post];

		try {
			\Page::execute([['asset/index', 'query', [], NULL]], new \stdClass());
		} catch(\ViewAction $action) {
			return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cAsset;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		throw new \Exception('asset/index:query n\'a pas rendu sa vue');

	}

	/** Le panneau de rattachement, comme le joue `doAttach` : build() sur ce que le formulaire poste, puis attach(). */
	private function attach(\journal\Operation $eOperation, Asset $eAsset, string $mode, float $amount): \FailWatch {

		$fw = new \FailWatch();

		$eOperationAsset = new \journal\OperationAsset();
		$eOperationAsset->build(['mode', 'asset', 'operation', 'amount'], \journal\OperationAssetLib::getAttachInput($eOperation, [
			'mode' => $mode,
			'asset' => $eAsset['id'],
			'amount' => $amount,
		]));

		if($fw->ok()) {
			AssetLib::attach($eOperationAsset);
		}

		return $fw;

	}

	/** Un achat, ou un avoir, posé par le chemin du formulaire de saisie, sans fiche. */
	private function createOperation(float $amount, string $type = \journal\Operation::DEBIT): \journal\Operation {

		$eFinancialYear = $this->eFinancialYear();

		$this->assertDecorPresent(\account\AccountLib::askByClass('2154', $eFinancialYear)->notEmpty(), 'le compte 2154 sur la structure '.static::STRUCTURE);

		unset($_POST['journalCode']);

		$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => '2154'],
			'accountLabel' => [0 => '21540000'],
			'description' => [0 => 'Achat 2154'],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => $type],
			'amount' => [0 => $amount],
			'vatRate' => [0 => 0.0],
			'vatValue' => [0 => 0.0],
		]);

		if($cOperation->empty()) {
			throw new \Exception('La saisie de référence a échoué');
		}

		return \journal\OperationLib::getByIdWithElements($cOperation->find(fn($e) => $e['accountLabel'] === '21540000', limit: 1)['id']);

	}

	/** Une fiche saisie à part, comme le poste le formulaire de chaque tenue (`RegisterUi`), sans écriture. */
	private function createAssetAlone(string $accountingMode): Asset {

		$eFinancialYear = $this->eFinancialYear();

		$input = [
			'description' => 'Motoculteur',
			'accountNumber' => '2154',
			'value' => (string)self::VALUE,
			'acquisitionDate' => $eFinancialYear['startDate'],
			'acquisitionVat' => '0',
			'startDate' => $eFinancialYear['startDate'],
		];

		if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
			$input += [
				'accountLabel' => '21540000',
				'residualValue' => '0',
				'economicMode' => Asset::WITHOUT,
				'fiscalMode' => Asset::WITHOUT,
			];
		} else {
			$input += [
				'fiscalDuration' => '5',
				'fiscalDurationScale' => 'year',
			];
		}

		$fw = new \FailWatch();

		$eAsset = new Asset();
		$eAsset->build(AssetLib::getPropertiesCreate(), $input);

		$this->assertEquals([], array_map(fn(array $fail) => $fail[1], $fw->get()), 'la fiche du motoculteur se construit');

		AssetLib::createFrom($eAsset, new \journal\Operation(), new Asset());

		return $eAsset;

	}

}
?>
