<?php
namespace financialYear;

/**
 * L'attestation de conformité du FEC n'est imprimée et proposée que par une installation qui dit qui
 * atteste (`FinancialYearSetting::FEC_ATTESTATION`, décidé le 2026-11-22). Cette valeur est propre à
 * l'exploitant : la copie publique du dépôt la reçoit vide, et une installation tierce n'atteste pas
 * au nom d'un autre.
 *
 * La constante est pleine dans le dépôt de l'équipe, que `main/subscription/` fait reconnaître comme
 * dans `PublicDataSentinel`, et vide dans la copie. Les autres cas remplacent
 * `FinancialYearSetting::$fecAttestation` par ce que l'export écrit, puis par une valeur à laquelle
 * une clé manque.
 *
 * Des quatre régimes, seul le mode de tenue compte : le livre des recettes n'a pas de fichier à
 * attester, avec ou sans signataire, et aucun lecteur de l'attestation ne lit l'assujettissement à
 * la TVA. Le cas du menu les parcourt.
 *
 * Lancement : dev/test package=financialYear file=FecAttestation
 */
class FecAttestationTest extends \account\AccountingTest {

	private array $initial;

	private \structure\Structure $eStructureConnected;

	public function setUp(): void {

		parent::setUp();

		$this->initial = FinancialYearSetting::$fecAttestation;
		$this->eStructureConnected = \structure\Structure::getConnected();

	}

	public function tearDown(): void {

		FinancialYearSetting::$fecAttestation = $this->initial;
		\structure\Structure::setConnected($this->eStructureConnected);

		parent::tearDown();

	}

	public function testDeclaredValue(): void {

		$isPrivate = is_dir(\dev\SentinelLib::getRoot().'/main/subscription');

		$this->assertEquals($isPrivate, FinancialYearSetting::hasFecAttestation(), 'pleine dans le dépôt de l\'équipe, vide dans la copie publique');

	}

	/**
	 * La constante recopie le nom et la ville de la société, faute de pouvoir les lire : une valeur
	 * marquée ne s'écrit qu'en littéraux. Ce cas tient les deux valeurs recopiées égales à leur source.
	 */
	public function testDeclaredCompany(): void {

		if(is_dir(\dev\SentinelLib::getRoot().'/main/subscription') === FALSE) {
			$this->assertEquals([], FinancialYearSetting::FEC_ATTESTATION, 'vide dans la copie publique');
			return;
		}

		$this->assertEquals('la '.\main\MainSetting::SAS['legalName'], FinancialYearSetting::FEC_ATTESTATION['legalName'], 'le nom de la société, avec son article');
		$this->assertEquals(\main\MainSetting::SAS['legalCity'], FinancialYearSetting::FEC_ATTESTATION['city'], 'la ville du siège');

	}

	public function testMissingOrEmptyKey(): void {

		$complete = ['legalName' => 'la société du décor', 'signatory' => 'Alice Décor', 'quality' => 'gérante', 'city' => 'Décorville'];

		FinancialYearSetting::$fecAttestation = $complete;
		$this->assertEquals(TRUE, FinancialYearSetting::hasFecAttestation(), 'les quatre clés remplies');

		// Ce que l'export écrit à la place d'une liste marquée
		FinancialYearSetting::$fecAttestation = [];
		$this->assertEquals(FALSE, FinancialYearSetting::hasFecAttestation(), 'valeur vidée par l\'export');

		foreach(array_keys($complete) as $key) {

			FinancialYearSetting::$fecAttestation = array_diff_key($complete, [$key => TRUE]);
			$this->assertEquals(FALSE, FinancialYearSetting::hasFecAttestation(), 'clé '.$key.' absente');

			FinancialYearSetting::$fecAttestation = [$key => ''] + $complete;
			$this->assertEquals(FALSE, FinancialYearSetting::hasFecAttestation(), 'clé '.$key.' vide');

		}

	}

	public function testPrintedOnlyWhenComplete(): void {

		FinancialYearSetting::$fecAttestation = ['legalName' => 'la société du décor', 'signatory' => 'Alice Décor', 'quality' => 'gérante', 'city' => 'Décorville'];

		$h = new FecUi()->getAttestation($this->getStructure());

		$this->assertEquals(1, substr_count($h, 'Par la présente, la société du décor atteste'), 'celui qui atteste');
		$this->assertEquals(1, substr_count($h, 'Fait à Décorville, le '.\util\DateUi::numeric(\Clock::date())), 'le lieu et la date');
		$this->assertEquals(1, substr_count($h, '<p>Alice Décor, gérante de la société du décor</p>'), 'le signataire et sa qualité');
		$this->assertEquals(1, substr_count($h, 'Attestation émise par la société du décor.'), 'le pied');

		FinancialYearSetting::$fecAttestation = [];

		$this->assertEquals('', new FecUi()->getAttestation($this->getStructure()), 'rien n\'est imprimé sans personne pour attester');

	}

	public function testOfferedOnlyWhenComplete(): void {

		$offered = fn(string $accountingMode): int => substr_count($this->getDocuments($accountingMode), '/financialYear/:attestation');

		$this->assertEquals(is_dir(\dev\SentinelLib::getRoot().'/main/subscription') ? 1 : 0, $offered(FinancialYear::ACCOUNTING), 'le lien suit la valeur déclarée');

		// La pile ne lit pas l'assujettissement : les deux valeurs de `$hasVat` rendent le même lien
		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($offered): void {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			FinancialYearSetting::$fecAttestation = ['legalName' => 'la société du décor', 'signatory' => 'Alice Décor', 'quality' => 'gérante', 'city' => 'Décorville'];
			$this->assertEquals($accountingMode === FinancialYear::ACCOUNTING ? 1 : 0, $offered($accountingMode), $label.', le lien n\'existe que pour un exercice qui a un fichier à attester');

			FinancialYearSetting::$fecAttestation = [];
			$this->assertEquals(0, $offered($accountingMode), $label.', aucun lien sans personne pour attester');

		});

		$this->assertEquals(1, substr_count($this->getDocuments(FinancialYear::ACCOUNTING), '/financialYear/fec:view'), 'le fichier FEC reste proposé');

	}

	/**
	 * La route est exécutée pour de vrai (`\Page::execute`), comme dans `asset/test/QuickAcquisitionVat.t.php`.
	 * Le côté ouvert imprime le PDF par le navigateur du serveur.
	 */
	public function testRouteOpenOnlyWhenComplete(): void {

		$eFinancialYear = FinancialYearLib::getCurrentOpenFinancialYear();

		if($this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear->isCashReceipts() === FALSE, 'un exercice ouvert tenu en comptabilité d\'engagement sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		FinancialYearSetting::$fecAttestation = ['legalName' => 'la société du décor', 'signatory' => 'Alice Décor', 'quality' => 'gérante', 'city' => 'Décorville'];

		$this->assertEquals(\PdfAction::class, $this->executePage('financialYear/:attestation', ['id' => $eFinancialYear['id']]), 'la route rend le document quand quelqu\'un atteste');

		FinancialYearSetting::$fecAttestation = [];

		$this->assertEquals(\NotExistsAction::class, $this->executePage('financialYear/:attestation', ['id' => $eFinancialYear['id']]), 'la route refuse sans personne pour attester');

	}

	private function executePage(string $path, array $input): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		// StructureLib::load() lit REQUEST('structure'), la route lit GET('id')
		$input = array_map(strval(...), $input) + ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		[$_GET, $_POST, $_REQUEST] = [$input, [], $input];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	private function getStructure(): \structure\Structure {

		return new \structure\Structure([
			'id' => \structure\FixtureLib::F1,
			'name' => 'Structure du décor',
			'legalName' => 'EARL du décor',
			'siret' => NULL,
			'logo' => NULL,
			'legalStreet1' => '1 rue du Décor',
			'legalStreet2' => NULL,
			'legalPostcode' => '63000',
			'legalCity' => 'Décorville',
			'legalCountry' => new \user\Country(),
			'eFinancialYear' => new FinancialYear(['id' => 1, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31']),
		]);

	}

	/**
	 * La pile du FEC parmi les documents de l'exercice, pour un membre qui lit la comptabilité sans la gérer :
	 * c'est le droit qu'exige la route de l'attestation.
	 */
	private function getDocuments(string $accountingMode): string {

		$eStructure = new class(['id' => \structure\FixtureLib::F1]) extends \structure\Structure {

			public function canAnalyzeAccounting(): bool {
				return TRUE;
			}

			public function canManageAccounting(): bool {
				return FALSE;
			}

		};

		// Les liens de la pile portent la structure connectée
		\structure\Structure::setConnected($eStructure);

		$eFinancialYear = new FinancialYear([
			'id' => 1,
			'startDate' => '2025-01-01',
			'endDate' => '2025-12-31',
			'accountingMode' => $accountingMode,
			'hasThresholds' => FALSE,
			'status' => FinancialYear::CLOSE,
			'closeDate' => '2026-03-31',
			'nOperation' => 120,
		]);

		return new \ReflectionMethod(DocumentUi::class, 'getFec')->invoke(new DocumentUi(), $eFinancialYear, FALSE);

	}

}
