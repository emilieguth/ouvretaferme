<?php
namespace asset;

/**
 * Au livre des recettes, l'achat d'une immobilisation se range au registre des achats et porte sa fiche
 * (chantier cession-immo, lot L29).
 *
 * Le formulaire du livre n'a pas de champ journal, et un compte de classe 2 n'en porte aucun : l'achat d'un
 * motoculteur sortait de l'onglet du registre des achats. Le lien d'une fiche n'y était admis que sur le
 * produit de cession, si bien que la fiche créée depuis la fiche d'immobilisation ne se rattachait pas à son
 * achat, que l'écriture restait comptée « sans fiche », et que la saisie renvoyait sur un journal filtré où
 * rien ne permettait de la créer.
 *
 * Décor : F1, celui de `SaleFixtureTest`, l'exercice 2026 posé tour à tour dans chacun des quatre régimes.
 *
 * Lancement : dev/test package=asset file=CashReceiptsAssetPurchase
 */
class CashReceiptsAssetPurchaseTest extends SaleFixtureTest {

	public function testEachRegimeTheBookFilesTheAssetPurchaseUnderPurchases(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$eJournalCodeBuy = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_BUY);
			$this->assertDecorPresent($eJournalCodeBuy->notEmpty(), 'le journal ACH sur la structure '.static::STRUCTURE);

			$eOperationAsset = $this->createOperation('2154', '21540000');

			if($isCashReceipts) {
				$this->assertEquals($eJournalCodeBuy['id'], $eOperationAsset['journalCode']['id'] ?? NULL, $regime.' : l\'achat du bien est au registre des achats');
			} else {
				$this->assertTrue($eOperationAsset['journalCode']->empty(), $regime.' : à l\'engagement, le journal reste celui que la saisie choisit');
			}

			// Un achat courant garde le journal de son compte, dans tous les régimes
			$eOperationCharge = $this->createOperation('6063', '60630000');
			$expected = \account\AccountLib::askByClass('6063', $this->eFinancialYear())['journalCode'];

			$this->assertEquals($expected['id'] ?? NULL, $eOperationCharge['journalCode']['id'] ?? NULL, $regime.' : le 6063 garde le journal de son compte');

		});

	}

	public function testEachRegimeThePurchaseCarriesItsAsset(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$eOperation = $this->createOperation('2154', '21540000');

			$this->assertTrue($eOperation->acceptCreateAsset(), $regime.' : l\'achat du bien crée sa fiche');
			$this->assertTrue($eOperation->assertCreateAsset(), $regime.' : et le bouton de sa ligne la propose');
			$this->assertTrue(new \journal\Operation(['accountLabel' => '21540000'])->acceptAssetSelection($this->eFinancialYear()), $regime.' : la saisie propose le champ Immobilisation');
			$this->assertTrue(in_array($eOperation['id'], \journal\OperationLib::getWithoutAsset($this->eFinancialYear())->getIds()), $regime.' : avant sa fiche, l\'écriture est comptée sans fiche');

			$eAsset = $this->buildAsset($accountingMode);

			AssetLib::createFrom($eAsset, \journal\OperationLib::getByIdWithElements($eOperation['id']), new Asset());

			$eOperationLinked = \journal\OperationLib::getByIdWithElements($eOperation['id']);

			$this->assertEquals(1, $eOperationLinked['cOperationAsset']->count(), $regime.' : la fiche est rattachée à son achat');
			$this->assertEquals(\journal\OperationAsset::MATCH, $eOperationLinked['cOperationAsset']->first()['mode'], $regime.' : par un lien qui justifie la fiche');
			$this->assertTrue($eOperationLinked->isNotLinkedToAssetValue(), $regime.' : et ne fige pas l\'écriture');
			$this->assertFalse(in_array($eOperation['id'], \journal\OperationLib::getWithoutAsset($this->eFinancialYear())->getIds()), $regime.' : l\'écriture n\'est plus comptée sans fiche');

		});

	}

	/**
	 * Le rattachement d'une dépense complémentaire (ADD) augmente la valeur brute. Au livre, qui n'enregistre
	 * aucune dotation, seule la sortie du bien le ferme : sans elle, il changeait la plus-value d'une cession.
	 */
	public function testEachRegimeADisposedAssetTakesNoComplementaryExpense(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$eOperation = $this->createOperation('2154', '21540000');
			AssetLib::createFrom($this->buildAsset($accountingMode), \journal\OperationLib::getByIdWithElements($eOperation['id']), new Asset());

			$eAsset = AssetLib::getById(\journal\OperationLib::getByIdWithElements($eOperation['id'])['cOperationAsset']->first()['asset']['id']);

			$this->assertTrue($eAsset->acceptAttach(), $regime.' : un bien en service reçoit une dépense complémentaire');

			foreach([Asset::SOLD, Asset::SCRAPPED] as $status) {

				// Sans build() ni dispose() : le cas ne porte que sur l'état de sortie, que la cession écrirait avec ses écritures
				Asset::model()->update($eAsset, ['status' => $status]);

				$this->assertFalse(AssetLib::getById($eAsset['id'])->acceptAttach(), $regime.' : un bien '.$status.' n\'en reçoit plus');

			}

			$this->assertTrue(\journal\AlertUi::getError('OperationAsset::asset.canAttach', []) !== NULL, 'le refus a son message');

		});

	}

	/** Au livre, ni l'immobilisation en cours ni la dépréciation ne désignent un bien, et la subvention n'y a pas de fiche. */
	public function testEachRegimeTheBookLinksNoOtherBalanceSheetAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			foreach(['23130000', '29100000', '13100000'] as $accountLabel) {
				$this->assertEquals($isCashReceipts === FALSE, new \journal\Operation(['accountLabel' => $accountLabel])->acceptAssetLink($this->eFinancialYear()), $regime.' : lien d\'une fiche sur le '.$accountLabel);
			}

			$this->assertFalse(new \journal\Operation(['accountLabel' => '28154000'])->acceptAssetSelection($this->eFinancialYear()), $regime.' : un amortissement n\'appelle aucune fiche');

		});

	}

	/**
	 * Le toast de la saisie annonce le geste de la ligne. Au livre, une subvention ou une dépréciation n'en a
	 * pas, et une dépréciation ou une immobilisation en cours n'est pas un achat.
	 */
	public function testEachRegimeTheBookPromisesOnlyTheGestureItShows(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($this->eFinancialYear(), $accountingMode, $hasVat);

			$eJournalCodeBuy = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_BUY);

			$eOperationAsset = $this->createOperation('2154', '21540000');
			$this->assertTrue(\journal\OperationLib::containsWithoutAsset(new \Collection([$eOperationAsset])), $regime.' : l\'achat du bien annonce sa fiche');

			foreach(['291' => '29100000', '131' => '13100000'] as $accountNumber => $accountLabel) {

				$eOperation = $this->createOperation($accountNumber, $accountLabel);

				if($isCashReceipts) {
					$this->assertFalse(\journal\OperationLib::containsWithoutAsset(new \Collection([$eOperation])), $regime.' : le '.$accountLabel.' n\'annonce aucune fiche');
				}

				$this->assertFalse(($eOperation['journalCode']['id'] ?? NULL) === $eJournalCodeBuy['id'], $regime.' : le '.$accountLabel.' n\'est pas un achat');

			}

			$eOperationInProgress = $this->createOperation('231', '23100000');
			$this->assertFalse(($eOperationInProgress['journalCode']['id'] ?? NULL) === $eJournalCodeBuy['id'], $regime.' : le 23100000 n\'est pas l\'achat d\'un bien');

		});

	}

	/** Le numéro de compte vient du POST (`asset/view/index.v.php`) : il ressort encodé. */
	public function testTheDurationRecommendationEncodesTheAccount(): void {

		$cAmortizationDuration = \company\AmortizationDurationLib::getAll();

		$this->assertDecorPresent($cAmortizationDuration->notEmpty(), 'les durées d\'amortissement de référence');

		$text = new RegisterUi()->getDurationRecommandation('2154<script>alert(1)</script>', $cAmortizationDuration);

		$this->assertTrue($text !== '', 'le compte 2154 a une durée recommandée');
		$this->assertFalse(str_contains($text, '<script>'), 'la balise ne passe pas');
		$this->assertTrue(str_contains($text, '&lt;script&gt;'), 'elle sort encodée');

	}

	/** Une écriture posée par le chemin du formulaire, sans champ journal comme au livre. */
	private function createOperation(string $accountNumber, string $accountLabel): \journal\Operation {

		$eFinancialYear = $this->eFinancialYear();

		$this->assertDecorPresent(\account\AccountLib::askByClass($accountNumber, $eFinancialYear)->notEmpty(), 'le compte '.$accountNumber.' sur la structure '.static::STRUCTURE);

		unset($_POST['journalCode']);

		$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $eFinancialYear['id'],
			'date' => [0 => $eFinancialYear['startDate']],
			'accountNumber' => [0 => $accountNumber],
			'accountLabel' => [0 => $accountLabel],
			'description' => [0 => 'Achat '.$accountNumber],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => \journal\Operation::DEBIT],
			'amount' => [0 => 3000.00],
			'vatRate' => [0 => 0.0],
			'vatValue' => [0 => 0.0],
		]);

		if($cOperation->empty()) {
			throw new \Exception('La saisie de référence a échoué sur le compte '.$accountNumber);
		}

		return \journal\OperationLib::getByIdWithElements($cOperation->find(fn($e) => $e['accountLabel'] === $accountLabel, limit: 1)['id']);

	}

	/** Ce que poste le formulaire de chaque tenue (`RegisterUi`), comme `CashReceiptsAssetTest`. */
	private function buildAsset(string $accountingMode): Asset {

		$eFinancialYear = $this->eFinancialYear();

		$input = [
			'description' => 'Motoculteur',
			'accountNumber' => '2154',
			'value' => '3000',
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

		return $eAsset;

	}

}
?>
