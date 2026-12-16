<?php
namespace asset;

/**
 * L'écriture de vente d'une immobilisation à l'engagement : 462 au débit, 757 et 44571 au crédit, à la
 * date de la cession (chantier cession-immo, lot L1, plan du 07/10/2026).
 *
 * Elle part de deux endroits : le panneau de cession, sur oui (`disposeFromInput(sale: TRUE)`), et la
 * fiche, plus tard (`sell()`). Les deux finissent dans `writeSale()`, qui relit la fiche en base : les
 * cas passent donc par les points d'entrée des pages et lisent ce qui a été écrit.
 *
 * Montants posés à la main : 2 000 € HT au taux normal de 20 % (CGI, art. 278) font 400 € de TVA et
 * 2 400 € TTC. La cession est taxée dès que le bien a ouvert droit à déduction, que ce droit ait été
 * exercé ou non (BOI-TVA-SECT-90-20-10-20210813 § 40) : une structure assujettie saisit donc toujours
 * le taux, prérempli à 0 quand la TVA d'achat d'un bien corporel n'a pas été déduite (décision
 * du 08/10).
 *
 * Décor : F1, à l'engagement, assujettie, exercice 2026 ouvert et 2025 clos, TVA exigible sur les
 * débits sauf pour le cas des encaissements (`SaleFixtureTest::setUp()`).
 *
 * Lancement : dev/test package=asset file=SaleWrite
 */
class SaleWriteTest extends SaleFixtureTest {

	// ----- Depuis le panneau de cession -----

	public function testSaleFromTheDisposalPanelWritesTheBalancedPiece(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();
		$eThirdParty = $this->eThirdParty();

		AssetLib::disposeFromInput($eAsset, $this->input(['thirdParty' => $eThirdParty['id']]), sale: TRUE);

		$cOperation = $this->getSaleOperations($eAsset);

		// Le groupe est lu par son hash : trois lignes seulement prouvent qu'il ne partage pas celui de la sortie.
		$this->assertEquals([
			['462', \journal\Operation::DEBIT, 2400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44571', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($cOperation), 'la créance TTC contre le prix HT et la TVA collectée');

		$eOperationProduct = $this->findByClass($cOperation, '757');
		$eOperationVat = $this->findByClass($cOperation, '44571');

		$this->assertEquals([self::ENDED_DATE], array_values(array_unique($cOperation->getColumn('date'))), 'la pièce est datée de la cession');
		$this->assertEquals([\journal\JournalSetting::JOURNAL_CODE_SELL], array_values(array_unique($cOperation->getColumnCollection('journalCode')->getColumn('code'))), 'au journal des ventes');
		$this->assertEquals(self::VAT_RATE, (float)$eOperationProduct['vatRate'], 'le 757 porte le taux');
		$this->assertEquals(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, $eOperationProduct['vatAccountNumber'], 'et le compte de TVA de sa ligne');
		$this->assertEquals($eOperationProduct['id'], $eOperationVat['operation']['id'], 'le 44571 désigne le 757');
		$this->assertEquals([\journal\Operation::VAT_STD_COLLECTED, \journal\Operation::VAT_STD_COLLECTED], [$eOperationProduct['vatRule'], $eOperationVat['vatRule']], 'le 757 et le 44571 portent la même règle, celle de la TVA collectée (vat\DevObserverLib::checkVatRules())');
		$this->assertEquals($eThirdParty['id'], $this->findByClass($cOperation, '462')['thirdParty']['id'], 'la créance est sur l\'acquéreur');

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertEquals(self::VAT_RATE, (float)$eAssetReloaded['vatRate'], 'la fiche garde le taux de la vente');
		$this->assertEquals(Asset::SOLD, $eAssetReloaded['status'], 'et la sortie est faite');

	}

	public function testNoAtTheDisposalPanelWritesNoPiece(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$eAssetReloaded = AssetLib::getById($eAsset['id']);

		$this->assertTrue(AssetLib::getDisposalProducts($eAsset)->empty(), 'sur non, aucun produit au journal');
		$this->assertEquals(NULL, $eAssetReloaded['vatRate'], 'et le taux posté est ignoré');
		$this->assertEquals(Asset::SOLD, $eAssetReloaded['status'], 'la sortie seule est faite');

		AssetLib::prepareSale($eAssetReloaded, AssetLib::getDisposalFinancialYear($eAssetReloaded));

		$this->assertTrue($eAssetReloaded->acceptSale(), 'la fiche propose ensuite l\'écriture de vente');

	}

	public function testNotDeductedAtPurchaseTakesThePostedRate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAssetTaxed = $this->createAsset(acquisitionVat: FALSE);

		AssetLib::disposeFromInput($eAssetTaxed, $this->input(), sale: TRUE);

		$this->assertEquals([
			['462', \journal\Operation::DEBIT, 2400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44571', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($this->getSaleOperations($eAssetTaxed)), 'sans TVA déduite à l\'achat, le taux saisi taxe la vente : le droit à déduction suffit');
		$this->assertEquals(self::VAT_RATE, (float)AssetLib::getById($eAssetTaxed['id'])['vatRate'], 'et la fiche garde le taux saisi');

		$eAssetUntaxed = $this->createAsset(acquisitionVat: FALSE);

		AssetLib::disposeFromInput($eAssetUntaxed, $this->input(['vatRate' => '0']), sale: TRUE);

		$cOperation = $this->getSaleOperations($eAssetUntaxed);

		$this->assertEquals([
			['462', \journal\Operation::DEBIT, 2000.0],
			['757', \journal\Operation::CREDIT, 2000.0],
		], $this->flatten($cOperation), 'à 0 %, ni taux ni 44571');
		// Le 757 ne propose aucune règle : exonérée ou taxable selon le droit à déduction d'origine (article 261 du CGI,
		// 3, 1° a), ce que seule la structure sait
		$this->assertEquals(
			NULL,
			$this->findByClass($cOperation, '757')['vatRule'],
			'une vente non taxée porte la règle que la saisie donne au 757 sur une structure assujettie, aucune'
		);

	}

	/**
	 * Le taux proposé : le taux normal quand la TVA d'achat a été déduite, 0 pour un bien corporel qui
	 * ne l'a pas été, rien pour un incorporel sans TVA déduite (sa cession est une prestation de services
	 * taxable, articles L211-33 et L211-47 du CIBS) ni pour un terrain ou une construction (exonérés sauf
	 * option, ou taxés de plein droit, articles L231-15 à L231-17 du CIBS), qui se saisissent sans valeur par
	 * défaut.
	 */
	public function testSaleVatRateDefault(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eStructure = $this->getStructureComplete();

		$standard = \product\ProductSetting::getVatRate($eStructure, \product\ProductSetting::getStandardVat($eStructure));

		$default = fn(string $accountLabel, ?bool $acquisitionVat) => AssetLib::getSaleVatRateDefault($eStructure, new Asset(['accountLabel' => $accountLabel, 'acquisitionVat' => $acquisitionVat]), self::ENDED_DATE);

		$this->assertEquals(20.0, $standard, 'le taux normal de la structure du décor');

		$this->assertEquals($standard, $default('21540000', TRUE), 'corporel, TVA déduite : le taux normal');
		$this->assertEquals(0.0, $default('21540000', FALSE), 'corporel, TVA non déduite : 0');
		$this->assertEquals(NULL, $default('21540000', NULL), 'corporel, TVA d\'achat inconnue : rien');

		$this->assertEquals($standard, $default('20500000', TRUE), 'incorporel, TVA déduite : le taux normal');
		$this->assertEquals(NULL, $default('20500000', FALSE), 'incorporel, TVA non déduite : rien, il sort de la règle e1');

		foreach(['21100000', '21200000', '21300000', '21400000'] as $accountLabel) {
			$this->assertEquals(NULL, $default($accountLabel, TRUE), $accountLabel.', TVA déduite : rien, terrains et constructions se saisissent');
			$this->assertEquals(NULL, $default($accountLabel, FALSE), $accountLabel.', TVA non déduite : rien non plus');
		}

	}

	public function testSaleVatRateCashAccounting(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eStructure = $this->getStructureComplete();

		$standard = \product\ProductSetting::getVatRate($eStructure, \product\ProductSetting::getStandardVat($eStructure));

		$cash = fn(string $accountLabel, ?bool $acquisitionVat) => AssetLib::getSaleVatRateCashAccounting($eStructure, new Asset(['accountLabel' => $accountLabel, 'acquisitionVat' => $acquisitionVat]), self::ENDED_DATE);

		$this->assertEquals(0.0, $cash('21540000', FALSE), 'trésorerie, corporel non déduit : la consigne ne collecte pas de TVA');
		$this->assertEquals($standard, $cash('21540000', TRUE), 'trésorerie, corporel déduit : le taux normal');
		$this->assertEquals($standard, $cash('21540000', NULL), 'trésorerie, TVA d\'achat inconnue : le taux normal');
		$this->assertEquals($standard, $cash('20500000', FALSE), 'trésorerie, incorporel non déduit : le taux normal');

		foreach(['21100000', '21200000', '21300000', '21400000'] as $accountLabel) {
			$this->assertEquals(NULL, $cash($accountLabel, TRUE), 'trésorerie, '.$accountLabel.' déduit : rien, le taux se saisit dans le panneau');
			$this->assertEquals(NULL, $cash($accountLabel, FALSE), 'trésorerie, '.$accountLabel.' non déduit : rien non plus');
		}

	}

	/**
	 * À partir du 1er janvier 2027, un bien meuble sans TVA déduite à l'achat ne se revend plus exonéré d'office
	 * (articles L213-79 et L213-80 du CIBS) : le panneau demande le taux au lieu de proposer 0, et la trésorerie
	 * part du taux normal (décision du 14/10/2026). La date de cession tranche, pas le jour où on la
	 * lit : la même fiche, lue en 2026 puis en 2027, rend la même réponse de part et d'autre de la borne.
	 */
	public function testUndeductedTangibleRateIsAskedFrom2027(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eStructure = $this->getStructureComplete();

		$standard = \product\ProductSetting::getVatRate($eStructure, \product\ProductSetting::getStandardVat($eStructure));

		$eAssetTangible = new Asset(['accountLabel' => '21540000', 'acquisitionVat' => FALSE]);
		$eAssetIntangible = new Asset(['accountLabel' => '20500000', 'acquisitionVat' => FALSE]);
		$eAssetBuilding = new Asset(['accountLabel' => '21310000', 'acquisitionVat' => FALSE]);

		foreach(['2026-10-14 12:00:00', '2027-03-01 12:00:00'] as $now) {

			$this->setClock($now);

			$this->assertTrue(AssetLib::isSaleExemptWithoutDeduction($eAssetTangible, '2026-12-31'), 'lu le '.$now.', un meuble non déduit cédé le 31/12/2026 se revend exonéré');
			$this->assertFalse(AssetLib::isSaleExemptWithoutDeduction($eAssetTangible, '2027-01-01'), 'lu le '.$now.', cédé le 01/01/2027, il ne l\'est plus d\'office');
			$this->assertFalse(AssetLib::isSaleExemptWithoutDeduction($eAssetIntangible, '2026-12-31'), 'lu le '.$now.', un incorporel ne l\'a jamais été');

			$this->assertFalse(AssetLib::isSaleExemptionClosed($eAssetTangible, '2026-12-31'), 'lu le '.$now.', meuble cédé le 31/12/2026 : la consigne d\'avant');
			$this->assertTrue(AssetLib::isSaleExemptionClosed($eAssetTangible, '2027-01-01'), 'lu le '.$now.', meuble cédé le 01/01/2027 : la consigne de 2027');
			$this->assertFalse(AssetLib::isSaleExemptionClosed($eAssetIntangible, '2027-01-01'), 'lu le '.$now.', un incorporel garde sa consigne');
			$this->assertFalse(AssetLib::isSaleExemptWithoutDeduction($eAssetBuilding, '2026-12-31'), 'lu le '.$now.', une construction ne relève pas de la règle du meuble');
			$this->assertFalse(AssetLib::isSaleExemptionClosed($eAssetBuilding, '2027-01-01'), 'lu le '.$now.', une construction cédée en 2027 garde la consigne d\'avant le lot');

			$this->assertEquals(0.0, AssetLib::getSaleVatRateDefault($eStructure, $eAssetTangible, '2026-12-31'), 'lu le '.$now.', cédé le 31/12/2026 : 0 proposé');
			$this->assertEquals(NULL, AssetLib::getSaleVatRateDefault($eStructure, $eAssetTangible, '2027-01-01'), 'lu le '.$now.', cédé le 01/01/2027 : le taux est demandé');
			$this->assertEquals(0.0, AssetLib::getSaleVatRateCashAccounting($eStructure, $eAssetTangible, '2026-12-31'), 'lu le '.$now.', en trésorerie au 31/12/2026 : la consigne ne collecte pas de TVA');
			$this->assertEquals($standard, AssetLib::getSaleVatRateCashAccounting($eStructure, $eAssetTangible, '2027-01-01'), 'lu le '.$now.', en trésorerie au 01/01/2027 : le taux normal');

			$this->assertEquals(NULL, AssetLib::getSaleVatRateDefault($eStructure, $eAssetIntangible, '2026-12-31'), 'lu le '.$now.', incorporel au 31/12/2026 : rien, comme avant');
			$this->assertEquals(NULL, AssetLib::getSaleVatRateDefault($eStructure, $eAssetIntangible, '2027-01-01'), 'lu le '.$now.', incorporel au 01/01/2027 : rien non plus');
			$this->assertEquals($standard, AssetLib::getSaleVatRateCashAccounting($eStructure, $eAssetIntangible, '2027-01-01'), 'lu le '.$now.', incorporel en trésorerie : le taux normal, comme avant');

		}

	}

	/**
	 * Le champ du taux du panneau Céder suit le défaut de la date saisie tant que l'utilisateur ne l'a pas
	 * touché : le caché `vatRateDefault` dit le défaut que le champ affiche, et les deux sortent du même rendu.
	 */
	public function testSaleVatRateFollowsTheDefaultUntilTyped(): void {

		$input = fn(string $vatRate, string $vatRateDefault) => ['vatRateShown' => '1', 'vatRate' => $vatRate, 'vatRateDefault' => $vatRateDefault];

		$this->assertTrue(AssetLib::isSaleVatRateRender($input('0', '0'), NULL), 'le 0 proposé en 2026, pas touché, se vide quand la date passe en 2027');
		$this->assertFalse(AssetLib::isSaleVatRateRender($input('0', '0'), 0.0), 'le défaut ne change pas : rien à redessiner, 0 et 0.0 sont le même taux');
		$this->assertFalse(AssetLib::isSaleVatRateRender($input('0.0', '0'), NULL), '0.0 tapé dans le champ est une saisie, il n\'est jamais redessiné');
		$this->assertFalse(AssetLib::isSaleVatRateRender($input('5.5', ''), 0.0), 'un taux tapé sous un défaut vide reste');
		$this->assertTrue(AssetLib::isSaleVatRateRender($input('', ''), 0.0), 'un champ vide sous un défaut vide se réécrit à 0 au retour en 2026');
		$this->assertFalse(AssetLib::isSaleVatRateRender($input('', ''), NULL), 'vide, et le défaut reste vide');
		$this->assertFalse(AssetLib::isSaleVatRateRender($input('0', ''), NULL), 'sans le caché, le panneau poste un défaut vide : le taux posté n\'y est pas égal, rien à redessiner');
		$this->assertFalse(AssetLib::isSaleVatRateRender(['vatRateShown' => '', 'vatRate' => '', 'vatRateDefault' => ''], 0.0), 'un panneau sans champ du taux n\'a rien à redessiner, même quand le défaut change');

		$group = new RegisterUi()->getDisposeVatRateGroup(TRUE, 0.0);

		// La valeur que le navigateur repostera : un attribut absent se lit comme un champ vide.
		$value = function(string $name) use($group): ?string {
			if(preg_match('/<input[^>]*\bname="'.$name.'"[^>]*>/', $group, $input) !== 1) {
				return NULL;
			}
			return (preg_match('/\bvalue="([^"]*)"/', $input[0], $match) === 1) ? $match[1] : '';
		};

		$this->assertTrue($value('vatRateDefault') !== NULL, 'le groupe porte le caché du défaut');
		$this->assertTrue($value('vatRate') !== NULL, 'et le champ du taux');
		$this->assertEquals('1', $value('vatRateShown'), 'et le caché qui dit que le panneau a ce champ');
		$this->assertEquals($value('vatRateDefault'), $value('vatRate'), 'tous deux rendus de la même valeur, sans quoi une saisie restée au défaut compterait comme tapée');
		$this->assertFalse(AssetLib::isSaleVatRateRender($input($value('vatRate'), $value('vatRateDefault')), 0.0), 'le rendu, reposté tel quel sous le même défaut, ne se redessine pas');

	}

	public function testUnknownDeductionAcceptsAZeroRate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(acquisitionVat: NULL);

		AssetLib::disposeFromInput($eAsset, $this->input(['vatRate' => '0']), sale: TRUE);

		$cOperation = $this->getSaleOperations($eAsset);

		$this->assertEquals(0.0, (float)AssetLib::getById($eAsset['id'])['vatRate'], 'un taux de 0 est admis et enregistré');
		$this->assertEquals([
			['462', \journal\Operation::DEBIT, 2000.0],
			['757', \journal\Operation::CREDIT, 2000.0],
		], $this->flatten($cOperation), 'à 0 %, aucune ligne de TVA');

	}

	public function testPartialDisposalWritesThePieceOnTheOriginalAsset(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(['disposedValue' => (string)round((float)$eAsset['value'] / 2, 2)]), sale: TRUE);

		$eAssetKept = Asset::model()
			->select(['id'])
			->whereSplitFrom($eAsset)
			->get();

		$this->assertTrue($eAssetKept->notEmpty(), 'la part conservée a sa fiche');
		$this->assertEquals([
			['462', \journal\Operation::DEBIT, 2400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44571', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($this->getSaleOperations($eAsset)), 'la pièce porte le prix de la part cédée, sur la fiche d\'origine');
		$this->assertTrue(AssetLib::getDisposalProducts($eAssetKept)->empty(), 'rien sur la part conservée');

	}

	// ----- Depuis la fiche -----

	public function testSaleFromTheRecordAndItsDuplicate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(acquisitionVat: NULL);

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		AssetLib::sell(AssetLib::getById($eAsset['id']), ['vatRate' => '20']);

		$this->assertEquals([
			['462', \journal\Operation::DEBIT, 2400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44571', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($this->getSaleOperations($eAsset)), 'la pièce écrite depuis la fiche est la même');

		$eAssetAfter = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSale($eAssetAfter, AssetLib::getDisposalFinancialYear($eAssetAfter));

		$this->assertFalse($eAssetAfter->acceptSale(), 'une fois écrite, la fiche ne la propose plus');
		$this->assertEquals(\NotExpectedAction::class, $this->getRefusal(fn() => AssetLib::writeSale($eAssetAfter)), 'et une seconde écriture est refusée');
		$this->assertEquals(1, AssetLib::getDisposalProducts($eAsset)->count(), 'un seul 757 rattaché');

	}

	/** Le contrôle de clôture propose la pièce manquante d'une vente sortie sur non, depuis sa propre sélection. */
	public function testClosingControlProposesTheMissingSale(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$cAssetOrphan = AssetLib::getDisposalReconciliation($this->eFinancialYear())['orphanAssets']
			->find(fn($eAssetOrphan) => $eAssetOrphan->is($eAsset));

		$this->assertEquals(1, $cAssetOrphan->count(), 'la fiche sortie sans produit est signalée');
		$this->assertTrue($cAssetOrphan->first()['assertSale'], 'et sa pièce de vente est proposée');

	}

	/** Le panneau de la fiche montre, avant le clic, la pièce que le clic écrit. */
	public function testRecordPanelPreviewIsThePieceWritten(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(acquisitionVat: NULL);

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$eAssetSold = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSale($eAssetSold, AssetLib::getDisposalFinancialYear($eAssetSold));

		$this->assertTrue($eAssetSold['isSaleTaxable'], 'TVA de l\'achat inconnue : la vente est taxée');
		$this->assertTrue(AssetLib::getSaleOperationsForAsset($eAssetSold, NULL)['sale']->empty(), 'sans taux, rien à montrer');

		$preview = AssetLib::getSaleOperationsForAsset($eAssetSold, self::VAT_RATE);

		$this->assertEquals([], array_filter($preview['sale']->getColumn('date')), 'l\'aperçu n\'est pas daté, la date de cession est au récapitulatif');
		$this->assertEquals([['512', \journal\Operation::DEBIT, 2400.0], ['462', \journal\Operation::CREDIT, 2400.0]], $this->flatten($preview['settlement']), 'puis le règlement par la banque');

		AssetLib::sell($eAssetSold, ['vatRate' => (string)self::VAT_RATE]);

		$this->assertEquals($this->flatten($preview['sale']), $this->flatten($this->getSaleOperations($eAsset)), 'la pièce écrite est celle de l\'aperçu');

	}

	/**
	 * Une immobilisation financière sort du bilan au 6671, et la fiche propose sa vente au 7671, en résultat
	 * financier, sans TVA : la cession de titres est exonérée (cession-immo L10).
	 */
	public function testFinancialAssetSaleWritesTheFinancialProduct(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(acquisitionVat: NULL, input: [
			'accountNumber' => '271',
			'accountLabel' => '27100000',
			'description' => 'Parts sociales vendues',
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
		]);

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$eAssetSold = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSale($eAssetSold, AssetLib::getDisposalFinancialYear($eAssetSold));

		$this->assertEquals(Asset::SOLD, $eAssetSold['status'], 'la fiche est sortie');
		$this->assertTrue($eAssetSold->isOnBalanceSheet(), 'du bilan');
		$this->assertTrue($eAssetSold->acceptSale(), 'et propose son écriture de vente');

		AssetLib::writeSale($eAssetSold);

		$this->assertEquals([
			['462', \journal\Operation::DEBIT, self::AMOUNT],
			['7671', \journal\Operation::CREDIT, self::AMOUNT],
		], $this->flatten($this->getSaleOperations($eAsset)), 'au 7671, sans TVA collectée');

	}

	public function testClosedFinancialYearRefusesTheSale(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYearClosed = $this->findFinancialYearByYear('2025');

		if($this->assertDecorPresent($eFinancialYearClosed->notEmpty() and $eFinancialYearClosed->isClosed(), 'l\'exercice 2025 clos sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		// Une cession sur un exercice déjà clos ne se saisit plus par le panneau, dont la date est bornée
		// à l'exercice ouvert : la date se pose donc en base, sur une fiche déjà sortie.
		Asset::model()->update($eAsset, ['endedDate' => '2025-06-30']);

		$eAssetClosed = AssetLib::getById($eAsset['id']);
		AssetLib::prepareSale($eAssetClosed, AssetLib::getDisposalFinancialYear($eAssetClosed));

		$this->assertTrue($eAssetClosed->isSoldWithoutProduct(), 'la vente reste sans produit au journal');
		$this->assertFalse($eAssetClosed->acceptSale(), 'mais l\'exercice clos ne la propose pas');
		$this->assertEquals(\NotExpectedAction::class, $this->getRefusal(fn() => AssetLib::writeSale($eAssetClosed)), 'et l\'écriture est refusée');
		$this->assertTrue(AssetLib::getDisposalProducts($eAsset)->empty(), 'rien n\'est écrit');

	}

	// ----- Les régimes -----

	/**
	 * Le décor est sur les débits : la TVA de la vente y est due à la cession, et la pièce s'écrit depuis la
	 * fiche au livre des recettes aussi (cession-immo, L3). Sans TVA, le livre des recettes la laisse à
	 * l'encaissement, sans créance. À l'engagement, une structure non assujettie vend sans TVA, quoi que
	 * dise le formulaire.
	 */
	public function testEachRegime(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			// La fiche se saisit à l'engagement : au livre des recettes, le compte du décor ne passe pas
			// le contrôle de cohérence de la saisie.
			$this->setRegime($eFinancialYear, \financialYear\FinancialYear::ACCOUNTING, TRUE);
			$eAsset = $this->createAsset();

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

			$eAssetSold = AssetLib::getById($eAsset['id']);

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS and $hasVat === FALSE) {

				AssetLib::prepareSale($eAssetSold, AssetLib::getDisposalFinancialYear($eAssetSold));

				$this->assertFalse($eAssetSold->acceptSale(), $regime.' : la fiche ne propose pas d\'écriture de vente');
				$this->assertEquals(\NotExpectedAction::class, $this->getRefusal(fn() => AssetLib::writeSale($eAssetSold)), $regime.' : et l\'écriture est refusée');

				return;

			}

			AssetLib::sell($eAssetSold, ['vatRate' => (string)self::VAT_RATE]);

			$expected = $hasVat
				? [['462', \journal\Operation::DEBIT, 2400.0], ['757', \journal\Operation::CREDIT, 2000.0], ['44571', \journal\Operation::CREDIT, 400.0]]
				: [['462', \journal\Operation::DEBIT, 2000.0], ['757', \journal\Operation::CREDIT, 2000.0]];

			$this->assertEquals($expected, $this->flatten($this->getSaleOperations($eAsset)), $regime.' : la pièce');
			$this->assertEquals($hasVat ? self::VAT_RATE : 0.0, AssetLib::getById($eAsset['id'])['vatRate'], $regime.' : le taux enregistré');

			$cOperation = $this->getSaleOperations($eAsset);
			$vatRule = $hasVat ? \journal\Operation::VAT_STD_COLLECTED : \journal\Operation::VAT_0;

			$this->assertEquals($vatRule, $this->findByClass($cOperation, '757')['vatRule'], $regime.' : la règle de TVA du 757');

			if($hasVat) {
				$this->assertEquals($vatRule, $this->findByClass($cOperation, '44571')['vatRule'], $regime.' : celle du 44571, la même');
			}

		});

	}

	/**
	 * La pièce écrite se déclare entière : sur la CA12, la cession a sa propre ligne (0970), base et taxe,
	 * et la ligne du taux normal (0207) ne bouge pas. Sans règle de TVA sur la pièce, la taxe entrait
	 * à la 0970 sans sa base, et sortait de la ligne du taux qui ne la contenait pas
	 * (`vat\RawLib::assetDisposal()`, `assetDisposalTaxByRate()`, `VatLib::getTurnoverOperations()`).
	 *
	 * La déclaration se lit avant et après la pièce, sur le seul jour de la cession : la sortie et ce
	 * que le décor porte ce jour-là s'annulent dans l'écart.
	 */
	public function testSalePieceIsDeclaredWithItsBase(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$before = $this->getCa12();

		AssetLib::sell(AssetLib::getById($eAsset['id']), ['vatRate' => (string)self::VAT_RATE]);

		$after = $this->getCa12();

		$this->assertEquals(['0207', '0207-base', '0970', '0970-base'], array_values(array_intersect(['0207', '0207-base', '0970', '0970-base'], array_keys($after))), 'les quatre cases lues existent, pour qu\'un écart nul ne vienne pas d\'une case absente');

		$delta = fn(string $box) => round(($after[$box] ?? 0) - ($before[$box] ?? 0), 2);

		$this->assertEquals(self::AMOUNT, $delta('0970-base'), 'ligne 10, la base de la cession');
		$this->assertEquals(400.0, $delta('0970'), 'ligne 10, la TVA de la cession');
		$this->assertEquals(0.0, $delta('0207-base'), 'ligne 04, la base du taux normal ne bouge pas');
		$this->assertEquals(0.0, $delta('0207'), 'ligne 04, ni sa taxe');

	}

	/**
	 * Une structure dont la TVA est exigible à l'encaissement (article 298 bis du CGI, I-2°) : la TVA de la cession
	 * attend au 44588, et le 757 désigne ce compte, faute de quoi sa base entrerait à la déclaration sans
	 * sa taxe. Rien ne se déclare à la date de la vente : la base et la taxe n'y entreront qu'au
	 * règlement, par la bascule, qui n'est pas écrite par ce lot.
	 */
	public function testCashChargeabilityLeavesTheVatPending(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setVatChargeability(\structure\Configuration::CASH);

		$eAsset = $this->createAsset();

		AssetLib::disposeFromInput($eAsset, $this->input(), sale: FALSE);

		$before = $this->getCa12();
		$turnoverBefore = $this->getTurnover();

		AssetLib::sell(AssetLib::getById($eAsset['id']), ['vatRate' => (string)self::VAT_RATE]);

		$after = $this->getCa12();
		$turnoverAfter = $this->getTurnover();

		$cOperation = $this->getSaleOperations($eAsset);

		$this->assertEquals([
			['462', \journal\Operation::DEBIT, 2400.0],
			['757', \journal\Operation::CREDIT, 2000.0],
			['44588', \journal\Operation::CREDIT, 400.0],
		], $this->flatten($cOperation), 'la TVA attend son encaissement au 44588');

		$eOperationProduct = $this->findByClass($cOperation, '757');
		$eOperationVat = $this->findByClass($cOperation, '44588');

		$this->assertEquals(\account\AccountSetting::VAT_SELL_PENDING_CLASS, $eOperationProduct['vatAccountNumber'], 'le 757 désigne le compte d\'attente');
		$this->assertEquals($eOperationProduct['id'], $eOperationVat['operation']['id'], 'le 44588 désigne le 757');
		$this->assertEquals([\journal\Operation::VAT_STD_COLLECTED, \journal\Operation::VAT_STD_COLLECTED], [$eOperationProduct['vatRule'], $eOperationVat['vatRule']], 'le 757 et le 44588 portent la même règle (vat\DevObserverLib::checkVatRules())');

		$this->assertEquals($turnoverBefore, $turnoverAfter, 'la base n\'entre pas au chiffre d\'affaires (VatLib::getTurnoverOperations())');

		foreach(['0970-base', '0970', '0207-base', '0207'] as $box) {
			if($this->assertTrue(array_key_exists($box, $after), 'CA12, la case '.$box.' est calculée') === FALSE) {
				continue;
			}
			$this->assertEquals(round($before[$box] ?? 0, 2), round($after[$box], 2), 'CA12, case '.$box.' : rien ne se déclare à la vente');
		}

	}

	/** La structure telle que la page la charge : le taux normal et la déclaration lisent son pays. */
	private function getStructureComplete(): \structure\Structure {

		return \structure\Structure::model()->select(\structure\Structure::getSelection())->whereId(static::STRUCTURE)->get();

	}

	/** Le chiffre d'affaires du jour de la cession, tel que les déclarations le lisent. */
	private function getTurnover(): float {

		$search = new \Search(['minDate' => self::ENDED_DATE, 'maxDate' => self::ENDED_DATE, 'financialYear' => new \financialYear\FinancialYear()]);

		return round(array_sum(\vat\VatLib::getTurnoverOperations($search)->getColumn('amount')), 2);

	}

	/**
	 * Le formulaire se lit sur l'exercice : la CA12 annuelle se pose sur une copie, passée aux calculs.
	 */
	private function getCa12(): array {

		$eFinancialYear = clone $this->eFinancialYear();
		$eFinancialYear['vatSystem'] = \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE;
		$eFinancialYear['vatFrequency'] = \financialYear\FinancialYear::ANNUALLY;

		$eStructure = $this->getStructureComplete();
		$eStructure['eFinancialYear'] = $eFinancialYear;

		$search = new \Search(['minDate' => self::ENDED_DATE, 'maxDate' => self::ENDED_DATE, 'financialYear' => new \financialYear\FinancialYear()]);

		return \vat\VatLib::getVatDataDeclaration($eStructure, $eFinancialYear, $search, precision: 2);

	}

}
?>
