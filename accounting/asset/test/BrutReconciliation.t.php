<?php
namespace asset;

/**
 * Contrôle de réconciliation du BRUT des immobilisations (AssetLib::getBrutDiscrepancies) :
 * registre des fiches (Σ value) vs journal 2xx fenêtré, par classe. Depuis que le bilan part des
 * écritures (le brut vient du journal), ce contrôle surface les divergences que le bilan ne montre
 * plus de lui-même : fiche sans écriture (gap > 0) ou écriture sans fiche (gap < 0).
 *
 * Sur F5, exercice 2026 : le tracteur de 12 000 € est écrit en 2154 et repris par l'à-nouveau, sans
 * fiche au registre. Les cas posent dans leur transaction les fiches qui les distinguent, et sortent
 * ou mettent en service par le Lib, qui écrit les écritures que le journal rapproche.
 *
 * Lancement : dev/test package=asset file=BrutReconciliation
 */
class BrutReconciliationTest extends AssetFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	public function testDetectsEntryWithoutAsset(): void {

		$eFinancialYear = $this->getFinancialYear();

		$discrepancies = $this->getDiscrepancies($eFinancialYear);

		$this->assertEquals(
			['register' => 0.0, 'journal' => 12000.0, 'gap' => -12000.0],
			$this->round($discrepancies['215'] ?? []),
			'écart sur la classe 215, écriture sans fiche : registre vide, journal et gap de 12 000'
		);

	}

	public function testDetectsAssetsWithoutEntry(): void {

		$eFinancialYear = $this->getFinancialYear();

		self::asset($eFinancialYear, [
			'accountNumber' => '213',
			'accountLabel' => '21310000',
			'value' => 1200.0,
		]);

		$discrepancies = $this->getDiscrepancies($eFinancialYear);

		$this->assertEquals(
			['register' => 1200.0, 'journal' => 0.0, 'gap' => 1200.0],
			$this->round($discrepancies['213'] ?? []),
			'écart sur la classe 213, fiche sans écriture : registre et gap de 1 200, journal vide'
		);

	}

	public function testSilentOnConcordant(): void {

		$eFinancialYear = $this->getFinancialYear();

		self::asset($eFinancialYear, ['value' => 12000.0]);

		$this->assertEquals([], $this->getDiscrepancies($eFinancialYear), 'registre brut concordant avec le journal, aucun écart');

	}

	/** Un bien sorti dans l'exercice a soldé son 2xx : il ne compte plus au brut de la clôture. */
	public function testDisposalInTheYearLeavesTheGross(): void {

		$eFinancialYear = $this->getFinancialYear();

		$eAsset = self::asset($eFinancialYear, ['value' => 12000.0]);

		\user\ConnectionLib::setOnline($this->getUser());

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => '2026-06-30',
		], simulate: FALSE);

		$this->assertEquals([], $this->getDiscrepancies($eFinancialYear), 'le tracteur mis au rebut a quitté le 2154 et le registre du brut, aucun écart');

	}

	/** Une cession partielle garde au brut la part restante, portée par la fiche scindée. */
	public function testPartialDisposalKeepsTheRemainder(): void {

		$eFinancialYear = $this->getFinancialYear();

		$eAsset = self::asset($eFinancialYear, ['value' => 12000.0]);

		\user\ConnectionLib::setOnline($this->getUser());

		AssetLib::disposeFromInput($eAsset, [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => '2026-06-30',
			'disposedValue' => '4000',
		], sale: FALSE);

		$this->assertEquals([], $this->getDiscrepancies($eFinancialYear), 'la part sortie (4 000) a quitté le 2154 et le registre, la part gardée (8 000) reste aux deux');

	}

	/**
	 * Une immobilisation en cours compte au 23x jusqu'à sa mise en service, et la fiche née prend le
	 * relais au 21x. Le décor n'écrit pas l'achat au 2313 : le registre se lit seul, colonne `register`.
	 */
	public function testPutInServiceMovesTheGross(): void {

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYearNext = $this->findFinancialYearByYear('2027');

		$eAssetInProgress = $this->createInProgress(8000.0);

		$this->assertEquals(8000.0, $this->getRegister($eFinancialYear, '231'), 'en attente, elle compte au 231');

		\user\ConnectionLib::setOnline($this->getUser());

		// La date d'achat de la fiche née ne peut pas être future.
		$this->setClock('2027-03-15 12:00:00');

		self::asset($eFinancialYearNext, [
			'accountNumber' => '2131',
			'accountLabel' => '21310000',
			'value' => 8000.0,
			'acquisitionDate' => '2027-03-01',
			'startDate' => '2027-03-01',
		], $eAssetInProgress);

		$this->assertEquals(8000.0, $this->getRegister($eFinancialYear, '231'), 'mise en service l\'exercice suivant, elle compte encore au 231 à la clôture de 2026');
		$this->assertEquals(0.0, $this->getRegister($eFinancialYearNext, '231'), 'et plus à la clôture de 2027');
		$this->assertFalse(array_key_exists('213', $this->getDiscrepancies($eFinancialYearNext)), 'où la fiche née compte au 213, autant que l\'écriture de mise en service');

	}

	/** Le même rapprochement, lu par la clôture : un bien sorti dans l'exercice n'y lève plus d'écart. */
	public function testClosingReadsTheSameGross(): void {

		$eFinancialYear = $this->getFinancialYear();

		$this->assertEquals(
			['register' => 0.0, 'journal' => 12000.0, 'gap' => -12000.0],
			$this->round(\financialYear\ClosingLib::getChecksData($this->eStructure, $eFinancialYear)['brutDiscrepancies']['215'] ?? []),
			'sans fiche, la clôture relève le tracteur comme avant'
		);

		$eAsset = self::asset($eFinancialYear, ['value' => 12000.0]);

		\user\ConnectionLib::setOnline($this->getUser());

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => '2026-06-30',
		], simulate: FALSE);

		$this->assertEquals([], \financialYear\ClosingLib::getChecksData($this->eStructure, $eFinancialYear)['brutDiscrepancies'], 'mis au rebut dans l\'exercice, il n\'y lève plus d\'écart');

	}

	/** Le même rapprochement, lu par la vérification d'une reprise de FEC sur l'exercice repris. */
	public function testFecVerifyReadsTheSameGross(): void {

		$eFinancialYear = $this->getFinancialYear();

		// Sans build() : la vérification ne lit de l'import que son exercice et son statut, et le
		// formulaire ne crée un import que depuis un fichier FEC, que ce cas n'a pas besoin de lire.
		$eImport = new \financialYear\Import([
			'financialYear' => $eFinancialYear,
			'filename' => 'FEC 2026',
			'status' => \financialYear\Import::DONE,
			'content' => '',
			'createdBy' => $this->getUser(),
		]);

		\financialYear\Import::model()->insert($eImport);

		$this->assertEquals(
			['ok' => FALSE, 'lines' => ['215 {"register":0,"journal":12000,"gap":-12000}']],
			$this->getFecVerifyCheck(),
			'sans fiche, la vérification relève le tracteur comme avant'
		);

		$eAsset = self::asset($eFinancialYear, ['value' => 12000.0]);

		\user\ConnectionLib::setOnline($this->getUser());

		AssetLib::dispose($eAsset, [
			'disposalReason' => Asset::SCRAPPING,
			'endedDate' => '2026-06-30',
		], simulate: FALSE);

		$this->assertEquals(['ok' => TRUE, 'lines' => []], $this->getFecVerifyCheck(), 'mis au rebut dans l\'exercice, il n\'y lève plus d\'écart');

	}

	/**
	 * Le contrôle « valeurs brutes au bilan » de la vérification, réduit à son verdict et à ses lignes. La
	 * section des immobilisations se lit seule : les autres relisent le fichier FEC, que l'import du cas ne porte pas.
	 */
	private function getFecVerifyCheck(): array {

		$section = ['checks' => []];

		new \ReflectionMethod(\financialYear\FecVerifyLib::class, 'verifyAsset')
			->invokeArgs(NULL, [new \Collection([$this->findFinancialYearByYear('2026')]), &$section]);

		foreach($section['checks'] as $check) {

			if($check['label'] === 'valeurs brutes au bilan') {
				return ['ok' => $check['ok'], 'lines' => $check['lines']];
			}

		}

		return [];

	}

	/** Le rapprochement sur les fiches de l'exercice, lues une fois comme la liasse les lit. */
	private function getDiscrepancies(\financialYear\FinancialYear $eFinancialYear): array {

		return AssetLib::getBrutDiscrepancies($eFinancialYear, AssetLib::getAssetsByFinancialYear($eFinancialYear));

	}

	/** La valeur que le registre porte sur une classe, que le contrôle ne rend qu'en écart. */
	private function getRegister(\financialYear\FinancialYear $eFinancialYear, string $class): float {

		$discrepancies = $this->getDiscrepancies($eFinancialYear);

		return array_key_exists($class, $discrepancies) ? round($discrepancies[$class]['register'], 2) : 0.0;

	}

	/**
	 * Une immobilisation en cours qui attend sa mise en service. Elle s'écrit sans build() : la fiche n'a ni pièce
	 * d'achat ni amortissement à valider, seul son statut WAITING compte, et le formulaire ne crée une immobilisation en
	 * cours que depuis l'écriture qui la paie, que ce cas n'a pas besoin de poser.
	 */
	private function createInProgress(float $value): Asset {

		$eAsset = new Asset([
			'accountNumber' => '2313',
			'accountLabel' => '23130000',
			'value' => $value,
			'residualValue' => 0.0,
			'description' => 'Hangar en construction',
			'economicMode' => Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => Asset::WITHOUT,
			'fiscalDuration' => NULL,
			'isExcess' => FALSE,
			'isGrant' => FALSE,
			'acquisitionVat' => FALSE,
			'status' => Asset::WAITING,
			'createdBy' => $this->getUser(),
		]);

		Asset::model()->insert($eAsset);

		return $eAsset;

	}

	/** Le triplet d'une classe, arrondi au centime ; vide si le contrôle ne la relève pas. */
	private function round(array $discrepancy): array {

		return array_map(
			fn(float $value) => round($value, 2),
			array_intersect_key($discrepancy, ['register' => TRUE, 'journal' => TRUE, 'gap' => TRUE])
		);

	}

	/**
	 * L'exercice 2026, sans aucune fiche au registre : le contrôle compare les fiches que le cas pose
	 * aux seules écritures du décor.
	 */
	private function getFinancialYear(): \financialYear\FinancialYear {

		$eFinancialYear = $this->findFinancialYearByYear('2026');

		$this->assertEquals(0, Asset::model()->count(), 'aucune fiche d\'immobilisation sur la structure '.static::STRUCTURE.' avant le cas');

		return $eFinancialYear;

	}

}
?>
