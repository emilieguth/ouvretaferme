<?php
namespace overview;

/**
 * La page des amortissements à venir du dossier de gestion (R35, R37, R57, CL-52, CL-58, CL-59) : les
 * dotations des cinq exercices qui suivent celui du dossier, pour les immobilisations en place à sa
 * clôture, et la raison d'une page sans tableau.
 *
 * Les montants attendus se posent à la main depuis la fiche (1 200 € en linéaire sur cinq ans, 240 € par an),
 * et non depuis la sortie du calcul. La simulation des amortissements des immobilisations sert de
 * contre-épreuve : ses colonnes 2 à 6 sur l'exercice du dossier sont les cinq colonnes de la page.
 *
 * Décor : F1, à l'engagement, 2025 clos, 2026 et 2027 ouverts, sans fiche ni mouvement aux comptes 20 à 24
 * (`SaleFixtureTest`). Le calcul ne lit pas l'état de l'exercice, que seul `acceptManagementFile()` garde :
 * le dossier se lit sur 2026 sans le clore.
 *
 * Lancement : dev/test package=overview file=ManagementFileProjection
 */
class ManagementFileProjectionTest extends \asset\SaleFixtureTest {

	private function getStarts(array $projection): array {
		return array_map(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear['startDate'], $projection['periods']);
	}

	/** La première période est l'exercice qui suit celui du dossier, réel ou fabriqué, et il y en a cinq (R35). */
	public function testPeriodsStartAfterTheFinancialYear(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertEquals(
			['2026-01-01', '2027-01-01', '2028-01-01', '2029-01-01', '2030-01-01'],
			$this->getStarts(ManagementFileLib::getProjection($this->financialYearByYear('2025'))),
			'le dossier 2025 part de 2026, l\'exercice réel qui le suit'
		);

		$this->assertEquals(
			['2027-01-01', '2028-01-01', '2029-01-01', '2030-01-01', '2031-01-01'],
			$this->getStarts(ManagementFileLib::getProjection($this->eFinancialYear())),
			'le dossier 2026 part de 2027, puis de quatre exercices de douze mois fabriqués'
		);

	}

	/**
	 * Une fiche en place à la clôture dote d'après son plan, sous son compte entier (R35). Une fiche acquise
	 * après la clôture n'y entre pas (R37).
	 */
	public function testProjectionFollowsThePlanByAccount(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eFinancialYear = $this->eFinancialYear();

		$this->createAsset();

		$projection = ManagementFileLib::getProjection($eFinancialYear);

		$this->assertEquals(NULL, $projection['empty'], 'une fiche dote, la page a son tableau');
		$this->assertEquals(['21540000'], array_column($projection['accounts'], 'accountLabel'), 'une ligne par compte entier de la fiche');
		$this->assertEquals([240.0, 240.0, 240.0, 240.0, 0.0], $projection['accounts']['21540000']['amounts'], '1 200 € sur cinq ans depuis le 1er janvier 2026 : 2027 à 2030, puis rien en 2031');
		$this->assertEquals([240.0, 240.0, 240.0, 240.0, 0.0], $projection['totals'], 'le total des dotations');

		// Les colonnes 2 à 6 de la simulation de l'exercice du dossier, sur les mêmes fiches en place
		$simulation = \asset\AmortizationLib::getProjection($eFinancialYear, \asset\AmortizationLib::PROJECTION_FINANCIAL_YEARS, $eFinancialYear['endDate']);

		$this->assertEquals(array_slice($simulation['totals'], 1), $projection['totals'], 'les totaux sont ceux de la simulation des immobilisations, sans sa première colonne');

		// Acquis le 1er janvier 2026, le bien n'est pas en place à la clôture de 2025
		$this->assertEquals([], ManagementFileLib::getProjection($this->financialYearByYear('2025'))['accounts'], 'un bien acquis après la clôture n\'entre pas dans le dossier de l\'exercice');

	}

	/** Le bilan ne porte aucune immobilisation des comptes 20 à 24 : rien à amortir (R57, CL-52). */
	public function testNoFixedAsset(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$projection = ManagementFileLib::getProjection($this->eFinancialYear());

		$this->assertEquals([], $projection['accounts'], 'aucune fiche, aucun compte');
		$this->assertEquals(ManagementFileLib::PROJECTION_EMPTY_NO_FIXED_ASSET, $projection['empty'], 'sans immobilisation au bilan, rien à amortir');

		// Le 25, que le bilan fonctionnel range dans l'actif immobilisé, n'est pas lu ici
		$this->write('2510', '4040', 500.0);

		$this->assertEquals(ManagementFileLib::PROJECTION_EMPTY_NO_FIXED_ASSET, ManagementFileLib::getProjection($this->eFinancialYear())['empty'], 'un 25 au bilan ne porte pas d\'immobilisation à amortir');

	}

	/** Le bilan porte des immobilisations, aucune n'a de fiche : la projection ne peut pas se faire (R57, CL-52). */
	public function testFixedAssetWithoutAsset(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->write('2154', '4040', 1200.0);

		$this->assertEquals(ManagementFileLib::PROJECTION_EMPTY_NO_ASSET, ManagementFileLib::getProjection($this->eFinancialYear())['empty'], 'un 2154 au bilan sans fiche');

		// Une écriture qui solde le compte dans l'exercice : le bilan de clôture n'en porte plus
		$this->write('4040', '2154', 1200.0);

		$this->assertEquals(ManagementFileLib::PROJECTION_EMPTY_NO_FIXED_ASSET, ManagementFileLib::getProjection($this->eFinancialYear())['empty'], 'un compte soldé à la clôture ne porte rien');

		// Deux comptes de soldes opposés : le bilan porte encore un 2154, que le 2135 ne compense pas
		$this->write('2154', '2135', 1200.0);

		$this->assertEquals(ManagementFileLib::PROJECTION_EMPTY_NO_ASSET, ManagementFileLib::getProjection($this->eFinancialYear())['empty'], 'un solde créditeur n\'efface pas une immobilisation d\'un autre compte');

	}

	/**
	 * Des fiches en place, aucune qui dote encore : un bien amorti et un terrain. Ni tableau de zéros, ni
	 * renvoi vers un registre qui est tenu (R57, CL-58).
	 */
	public function testAmortized(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->createAsset(input: ['acquisitionDate' => '2021-01-01', 'startDate' => '2021-01-01', 'description' => 'Amorti en 2025']);
		$this->createAsset(input: ['accountNumber' => '211', 'accountLabel' => '21100000', 'acquisitionDate' => '2024-01-01', 'startDate' => '2024-01-01', 'economicMode' => \asset\Asset::WITHOUT, 'fiscalMode' => \asset\Asset::WITHOUT, 'description' => 'Terrain']);

		$projection = ManagementFileLib::getProjection($this->eFinancialYear());

		$this->assertEquals([], $projection['accounts'], 'aucune dotation à venir');
		$this->assertEquals(ManagementFileLib::PROJECTION_EMPTY_AMORTIZED, $projection['empty'], 'les fiches existent, rien ne dote');

	}

	/**
	 * Des fiches reprises après l'ouverture de l'exercice qui suit le dossier : la dotation de sa première
	 * colonne serait incomplète, la page le dit (CL-59).
	 */
	public function testBeforeTheResume(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset(input: ['acquisitionDate' => '2024-01-01', 'startDate' => '2024-01-01', 'resumeDate' => '2026-01-01', 'economicAmortization' => 480.0]);

		$this->assertEquals(NULL, ManagementFileLib::getProjection($this->financialYearByYear('2025'))['empty'], 'une reprise au premier jour de l\'exercice qui suit le laisse entier');

		// Sans build() : la saisie n'accepte qu'une reprise au premier jour d'un exercice ouvert, mais la page
		// lit la fiche et non la saisie, comme la simulation des immobilisations
		$eAsset['resumeDate'] = '2026-06-01';
		\asset\AssetLib::update($eAsset, ['resumeDate']);

		$projection = ManagementFileLib::getProjection($this->financialYearByYear('2025'));

		$this->assertEquals(ManagementFileLib::PROJECTION_EMPTY_BEFORE_RESUME, $projection['empty'], 'la reprise suit l\'ouverture de 2026');
		$this->assertEquals('2026-06-01', $projection['resumeDate'], 'la date que la page affiche');
		$this->assertEquals($this->financialYearByYear('2027')['id'], \asset\AmortizationLib::getFinancialYearResume($projection['resumeDate'])['id'], 'le lien mène à 2027, le premier exercice entier après la reprise');

	}

	/** Une écriture équilibrée sur l'exercice du dossier, au jour de la vente du décor. */
	private function write(string $debit, string $credit, float $amount): void {

		$eFinancialYear = $this->eFinancialYear();

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([$debit => \journal\Operation::DEBIT, $credit => \journal\Operation::CREDIT] as $class => $type) {

			if(\account\AccountLib::askByClass($class, $eFinancialYear)->empty()) {
				\journal\HistoryFixtureTest::account($eFinancialYear, $class, 'Compte '.$class.' du décor');
			}

			\journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => self::ENDED_DATE,
				'paymentDate' => NULL,
				'description' => 'TEST page 6',
				'document' => 'TEST-'.$class,
				'amount' => $amount,
				'type' => $type,
				'vatRate' => 0,
			]);

		}

	}

}
?>
