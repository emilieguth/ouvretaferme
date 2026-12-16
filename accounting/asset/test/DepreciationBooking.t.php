<?php
namespace asset;

/**
 * L'écriture de la dotation aux dépréciations à la clôture.
 *
 * Une dépréciation produit UNE écriture, à la clôture de l'exercice où elle est constatée : débit
 * 6816 (ou 6876 en exceptionnel), crédit 29x. Rien à l'ouverture de l'exercice suivant — le 29x est
 * un compte de bilan, repris par les à-nouveaux comme tous les autres. Ce qui change ensuite, c'est
 * le plan d'amortissement, pas une écriture de plus.
 *
 * write() lit le mouvement sur la fiche qu'on lui passe, comme la clôture la lit au registre : chaque cas
 * relit donc la fiche après y avoir posé sa dépréciation.
 *
 * Lancement : dev/test package=asset file=DepreciationBooking
 */
class DepreciationBookingTest extends AssetFixtureTest {

	public function setUp(): void {

		parent::setUp();

		// La révision compagne et la dépréciation horodatent au nom de l'utilisateur connecté ; en CLI
		// il n'y en a pas.
		\user\ConnectionLib::setOnline(
			\user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()
		);

	}

	private function eAssetCreated(\financialYear\FinancialYear $eFinancialYear): Asset {

		$eAsset = new Asset([
			'createdBy' => $this->getUser(),
			'isGrant' => FALSE,
			'isExcess' => FALSE,
			'economicAmortization' => 0.0,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'accountLabel' => '21540000',
			'accountNumber' => '215',
			'description' => 'Tracteur test dépréciation',
			'value' => 10000.0,
			'residualValue' => 0.0,
			'acquisitionDate' => '2024-01-01',
			'startDate' => '2024-01-01',
			'acquisitionVat' => TRUE,
			'economicMode' => Asset::LINEAR,
			'economicDuration' => 60,
			'economicDurationScale' => 'month',
			'fiscalMode' => Asset::LINEAR,
			'fiscalDuration' => 60,
			'fiscalDurationScale' => 'month',
			'status' => Asset::ONGOING,
		]);

		Asset::model()->insert($eAsset);

		return AssetLib::getById($eAsset['id']);

	}

	private function eDepreciationCreated(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, string $type, float $amount): Depreciation {

		$eDepreciation = new Depreciation([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear,
			'amount' => $amount,
			'way' => Depreciation::DOTATION,
			'type' => $type,
			'reason' => 'Sinistre, expertise du 12/06',
		]);

		DepreciationLib::create($eDepreciation);

		return $eDepreciation;

	}

	private function eRecoveryCreated(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, float $amount): Depreciation {

		$eRecovery = new Depreciation([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear,
			'amount' => $amount,
			'way' => Depreciation::RECOVERY,
			'type' => DepreciationLib::getTypeToRecover($eAsset),
			'reason' => 'La valeur est remontée',
		]);

		DepreciationLib::create($eRecovery);

		return $eRecovery;

	}

	public function testWriteProducesTheTwoLines(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eAsset = $this->eAssetCreated($eFinancialYear);

		$this->eDepreciationCreated($eAsset, $eFinancialYear, Depreciation::NORMAL, 1500.0);
		$eAsset = AssetLib::getById($eAsset['id']);

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);
		$cOperation = DepreciationLib::write($eFinancialYear, $eAsset, $eJournalCode, simulate: TRUE);

		$this->assertEquals(2, $cOperation->count(), 'une dotation, deux lignes');

		$byType = [];
		foreach($cOperation as $eOperation) {
			$byType[$eOperation['type']] = $eOperation;
		}

		$this->assertEquals('6816', mb_substr($byType['debit']['accountLabel'], 0, 4), 'le débit va au 6816');
		$this->assertEquals('29', mb_substr($byType['credit']['accountLabel'], 0, 2), 'le crédit va au 29x');
		$this->assertEquals(1500.0, (float)$byType['debit']['amount'], '');
		$this->assertEquals(1500.0, (float)$byType['credit']['amount'], 'les deux lignes s\'équilibrent');
		$this->assertEquals($eFinancialYear['endDate'], $byType['debit']['date'], 'datée de la clôture, pas de l\'ouverture suivante');

	}

	/**
	 * Le type pilote le compte de charge : une dépréciation exceptionnelle relève du 6876.
	 */
	public function testExceptionalGoesToItsOwnAccount(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eAsset = $this->eAssetCreated($eFinancialYear);

		$this->eDepreciationCreated($eAsset, $eFinancialYear, Depreciation::EXCEPTIONAL, 800.0);
		$eAsset = AssetLib::getById($eAsset['id']);

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);
		$cOperation = DepreciationLib::write($eFinancialYear, $eAsset, $eJournalCode, simulate: TRUE);

		$eDebit = $cOperation->find(fn($e) => $e['type'] === 'debit', limit: 1, default: new \journal\Operation());

		$this->assertEquals('6876', mb_substr($eDebit['accountLabel'], 0, 4), 'le débit va au 6876');

	}

	/**
	 * Une fiche sans dépréciation sur l'exercice ne produit rien : la fonction est appelée pour chaque
	 * immobilisation de la clôture, elle doit rester muette dans le cas courant.
	 */
	public function testNoDepreciationProducesNothing(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eAsset = $this->eAssetCreated($eFinancialYear);

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);
		$cOperation = DepreciationLib::write($eFinancialYear, $eAsset, $eJournalCode, simulate: TRUE);

		$this->assertEquals(0, $cOperation->count(), 'aucune écriture sans dépréciation');

	}

	/**
	 * Une clôture rejouée ne réécrit pas. Un exercice peut être rouvert puis refermé, et la
	 * dépréciation reste en base : sans garde, chaque nouvelle clôture reposerait la dotation.
	 */
	public function testWritingTwiceProducesNothingTheSecondTime(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eAsset = $this->eAssetCreated($eFinancialYear);

		$this->eDepreciationCreated($eAsset, $eFinancialYear, Depreciation::NORMAL, 1500.0);
		$eAsset = AssetLib::getById($eAsset['id']);

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);

		$cFirst = DepreciationLib::write($eFinancialYear, $eAsset, $eJournalCode, simulate: FALSE);
		$this->assertEquals(2, $cFirst->count(), 'la première clôture écrit');

		$this->assertEquals(TRUE, DepreciationLib::isBooked($eAsset, $eFinancialYear), 'le journal en garde la trace');

		$cSecond = DepreciationLib::write($eFinancialYear, $eAsset, $eJournalCode, simulate: FALSE);
		$this->assertEquals(0, $cSecond->count(), 'la seconde ne réécrit rien');

	}

	/**
	 * Le plafond de reprise est le solde du 29, transfert de l'exercice compris (avis CNC 2006-12, sous
	 * PCG, art. 214-18) : le transfert annuel au 28 referme chaque année l'écart entre le plan déprécié et le
	 * plan d'origine, et la reprise ne ramène pas la valeur nette au-dessus de celle du plan d'origine.
	 *
	 * 10 000 € sur 60 mois depuis le 01/01/2024, soit 2 000 €/an. Dépréciation de 1 500 € constatée
	 * au 31/12/2025 : le plan repart de 4 500 € sur 36 mois, soit 1 500 €/an, et la clôture 2026
	 * transfère 2 000 − 1 500 = 500 € au 28. Le 29 garde 1 000 €, l'écart entre la valeur nette du plan
	 * initial, 4 000 €, et celle du plan réel, 3 000 €. Avant, le 29 gardait 1 500 € et un min sur
	 * l'écart bornait la reprise.
	 */
	public function testRecoveryIsCappedByTheInitialPlan(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		$eAsset = $this->eAssetCreated($eFinancialYear2025);

		$this->eDepreciationCreated($eAsset, $eFinancialYear2025, Depreciation::NORMAL, 1500.0);

		$eAsset = AssetLib::getById($eAsset['id']);

		$this->assertEquals(1000.0, DepreciationLib::getBalance($eAsset, $eFinancialYear2026), 'le compte 29 porte la dépréciation moins le transfert de 2026');
		$this->assertEquals(4000.0, DepreciationLib::getTheoreticalAmortizableBaseAtClosing($eAsset, $eFinancialYear2026), 'la base restant à amortir qu\'aurait donnée le plan initial, sans valeur résiduelle');
		$this->assertEquals(3000.0, DepreciationLib::getNetValueAtClosing($eAsset, $eFinancialYear2026), 'la valeur nette réelle, dépréciation déduite');
		$this->assertEquals(1000.0, DepreciationLib::getRecoverableAmount($eAsset, $eFinancialYear2026), 'on reprend le solde du 29, qui est l\'écart entre les deux');

	}

	/**
	 * Le solde du 29 et la nature à reprendre se lisent sur cDepreciation, que la sélection de la fiche porte
	 * (`Asset::getSelection()`) : la fiche et ses panneaux de dépréciation, de reprise et de révision en font
	 * chacun plusieurs calculs, sans relire la table pour aucun. Le régime ne change rien à cette lecture.
	 */
	public function testBalanceReadsTheLoadedDepreciations(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		$eAsset = $this->eAssetCreated($eFinancialYear2025);
		$this->eDepreciationCreated($eAsset, $eFinancialYear2025, Depreciation::EXCEPTIONAL, 1500.0);
		$eAsset = AssetLib::getById($eAsset['id']);

		$this->assertEquals(0, $this->countQueries(fn() => DepreciationLib::getBalance($eAsset, $eFinancialYear2026)), 'le solde du 29 ne relit pas les dépréciations de la fiche');
		$this->assertEquals(0, $this->countQueries(fn() => DepreciationLib::getTypeToRecover($eAsset)), 'la nature à reprendre non plus');

		$this->assertEquals(1000.0, DepreciationLib::getBalance($eAsset, $eFinancialYear2026), 'et le solde est celui de la dotation, moins le transfert de 2026 (2 000 − 1 500)');
		$this->assertEquals(Depreciation::EXCEPTIONAL, DepreciationLib::getTypeToRecover($eAsset), 'la nature, celle de la dotation');

	}

	/**
	 * Sans dépréciation, rien n'est reprenable : le menu ne doit pas s'afficher sur une fiche qui n'a
	 * jamais été dépréciée.
	 */
	public function testNothingRecoverableWithoutDepreciation(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();
		$eAsset = $this->eAssetCreated($eFinancialYear);

		$this->assertEquals(0.0, DepreciationLib::getBalance($eAsset, $eFinancialYear), '');
		$this->assertEquals(0.0, DepreciationLib::getRecoverableAmount($eAsset, $eFinancialYear), 'rien à reprendre');

	}

	/**
	 * Une reprise ramène la valeur nette vers celle du plan initial, jamais au-delà : reprendre tout
	 * ce qui est reprenable fait exactement rejoindre le plan d'origine.
	 */
	public function testFullRecoveryRejoinsTheInitialPlan(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		$eAsset = $this->eAssetCreated($eFinancialYear2025);

		$this->eDepreciationCreated($eAsset, $eFinancialYear2025, Depreciation::NORMAL, 1500.0);
		$eAsset = AssetLib::getById($eAsset['id']);

		$recoverable = DepreciationLib::getRecoverableAmount($eAsset, $eFinancialYear2026);

		$eRecovery = new Depreciation([
			'asset' => $eAsset,
			'financialYear' => $eFinancialYear2026,
			'amount' => $recoverable,
			'way' => Depreciation::RECOVERY,
			'type' => DepreciationLib::getTypeToRecover($eAsset),
			'reason' => 'La valeur est remontée',
		]);

		DepreciationLib::create($eRecovery);

		$eAsset = AssetLib::getById($eAsset['id']);

		$eRevision = $eAsset['cRevision']->find(fn($e) => $e['date'] > $eFinancialYear2026['endDate'], limit: 1, default: new Revision());

		$this->assertEquals(TRUE, $eRevision->notEmpty(), 'la reprise ouvre son segment');
		$this->assertEquals(4000.0, (float)$eRevision['amortizableBase'], 'qui repart exactement de la valeur nette du plan initial');
		$this->assertEquals(Depreciation::NORMAL, $eRecovery['type'], 'la reprise hérite de la nature de ce qu\'elle reprend');

	}

	/**
	 * L'écriture de reprise est exactement l'inverse de la dotation : elle débite le 29 et crédite un
	 * produit au 7816. Se tromper de sens gonflerait le compte 29 au lieu de le vider.
	 */
	public function testRecoveryProducesTheReversedLines(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		$eAsset = $this->eAssetCreated($eFinancialYear2025);
		$this->eDepreciationCreated($eAsset, $eFinancialYear2025, Depreciation::NORMAL, 1500.0);
		$eAsset = AssetLib::getById($eAsset['id']);

		$this->eRecoveryCreated($eAsset, $eFinancialYear2026, 1000.0);
		$eAsset = AssetLib::getById($eAsset['id']);

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);
		$cOperation = DepreciationLib::write($eFinancialYear2026, $eAsset, $eJournalCode, simulate: TRUE);

		$this->assertEquals(2, $cOperation->count(), 'une reprise, deux lignes');

		$byType = [];
		foreach($cOperation as $eOperation) {
			$byType[$eOperation['type']] = $eOperation;
		}

		$this->assertEquals('29', mb_substr($byType['debit']['accountLabel'], 0, 2), 'le 29 est débité, à l\'inverse de la dotation');
		$this->assertEquals('7816', mb_substr($byType['credit']['accountLabel'], 0, 4), 'et le produit crédité au 7816');
		$this->assertEquals(1000.0, (float)$byType['debit']['amount'], '');
		$this->assertEquals(1000.0, (float)$byType['credit']['amount'], 'les deux lignes s\'équilibrent');

	}

	/**
	 * Une reprise de dépréciation exceptionnelle va au 7876 : la nature suit celle de la dotation
	 * qu'elle reprend, pour que les deux comptes se répondent.
	 */
	public function testExceptionalRecoveryGoesToItsOwnAccount(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		$eAsset = $this->eAssetCreated($eFinancialYear2025);
		$this->eDepreciationCreated($eAsset, $eFinancialYear2025, Depreciation::EXCEPTIONAL, 1500.0);
		$eAsset = AssetLib::getById($eAsset['id']);

		$this->eRecoveryCreated($eAsset, $eFinancialYear2026, 1000.0);
		$eAsset = AssetLib::getById($eAsset['id']);

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);
		$cOperation = DepreciationLib::write($eFinancialYear2026, $eAsset, $eJournalCode, simulate: TRUE);

		$eCredit = $cOperation->find(fn($e) => $e['type'] === 'credit', limit: 1, default: new \journal\Operation());

		$this->assertEquals('7876', mb_substr($eCredit['accountLabel'], 0, 4), 'le produit va au 7876');

	}

	/**
	 * Le registre : la dépréciation y a ses quatre colonnes, et elle se retranche des deux valeurs
	 * nettes. Sans cela le registre annoncerait une valeur que le bilan contredit, celui-ci comptant
	 * déjà le 29 dans ses dépréciations.
	 *
	 * 10 000 € sur 60 mois depuis le 01/01/2024, dépréciés de 1 500 € fin 2025, dont 1 000 € repris
	 * fin 2026. La clôture 2026 transfère aussi 2 000 − 1 500 = 500 € au 28, une reprise du 29 de plus.
	 * Au registre 2026 : cumul antérieur 1 500, reprises 1 000 + 500, cumul fin 0. Avant le transfert,
	 * le registre gardait 500 au 29, que le 145 dotait une seconde fois.
	 */
	public function testRegisterCarriesTheDepreciation(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');
		$eFinancialYear2026 = $this->findFinancialYearByYear('2026');

		$eAsset = $this->eAssetCreated($eFinancialYear2025);
		$this->eDepreciationCreated($eAsset, $eFinancialYear2025, Depreciation::NORMAL, 1500.0);
		$eAsset = AssetLib::getById($eAsset['id']);

		$this->eRecoveryCreated($eAsset, $eFinancialYear2026, 1000.0);
		$eAsset = AssetLib::getById($eAsset['id']);

		$amounts = DepreciationLib::getRegisterAmounts($eAsset, $eFinancialYear2026);

		$this->assertEquals(1500.0, $amounts['startFinancialYearValue'], 'ce qui était déprécié avant l\'exercice');
		$this->assertEquals(0.0, $amounts['currentFinancialYearDepreciation'], 'aucune dotation cette année');
		$this->assertEquals(1500.0, $amounts['currentFinancialYearRecovery'], 'la reprise de l\'exercice et le transfert');
		$this->assertEquals(0.0, $amounts['endFinancialYearValue'], 'le solde du compte 29 à la fin');

		// L'exercice de la dotation, lui, la porte en mouvement et non en antériorité.
		$amounts2025 = DepreciationLib::getRegisterAmounts($eAsset, $eFinancialYear2025);

		$this->assertEquals(0.0, $amounts2025['startFinancialYearValue'], 'rien avant');
		$this->assertEquals(1500.0, $amounts2025['currentFinancialYearDepreciation'], 'la dotation est le mouvement de son exercice');
		$this->assertEquals(1500.0, $amounts2025['endFinancialYearValue'], '');

	}

	/**
	 * La valeur nette du registre est diminuée de la dépréciation, et le bloc de colonnes ne
	 * s'affiche que lorsqu'il y a quelque chose à montrer.
	 */
	public function testRegisterNetValueSubtractsTheDepreciation(): void {

		$eFinancialYear2025 = $this->findFinancialYearByYear('2025');

		$eAsset = $this->eAssetCreated($eFinancialYear2025);
		$this->eDepreciationCreated($eAsset, $eFinancialYear2025, Depreciation::NORMAL, 1500.0);

		$amortizations = AmortizationLib::getByFinancialYear($eFinancialYear2025, 'asset');

		$line = array_find($amortizations, fn($a) => $a['id'] === $eAsset['id']);

		$this->assertDiffer(NULL, $line, 'la fiche figure au registre');
		$this->assertEquals(1500.0, $line['depreciation']['endFinancialYearValue'], 'le registre porte la dépréciation');
		$this->assertEquals(
			round($line['acquisitionValue'] - $line['economic']['endFinancialYearValue'] - 1500.0, 2),
			round($line['netFinancialValue'], 2),
			'et la retranche de la valeur nette'
		);

		$this->assertEquals(TRUE, AmortizationUi::showDepreciationColumns($amortizations), 'le bloc de colonnes s\'affiche');

	}

}
?>
