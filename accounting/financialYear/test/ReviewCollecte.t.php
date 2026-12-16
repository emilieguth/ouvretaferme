<?php
namespace financialYear;

/**
 * La revue lue dans les justificatifs (lot « Revue et collecte » du chantier cloture-gdr, plan validé
 * par l'architecte le 17/10/2026) : quand la structure tient ses justificatifs, la carte grise
 * (D-VEH-3) ne se demande qu'à l'exercice qui a un véhicule de transport à l'actif, le contrat
 * d'assurance (D-ASS-4) qu'à celui qui a payé une prime, et chacun se constate dans les
 * justificatifs au lieu d'être vérifié à la main.
 *
 * Les cas tournent sur l'exercice ouvert de F1, qui n'a ni 2182 ni 616 : chacun pose ce qu'il
 * éprouve. La garde fermée ne se joue pas ici : les justificatifs sont ouverts à toute structure
 * comptable.
 *
 * Lancement : dev/test package=financialYear file=ReviewCollecte
 */
class ReviewCollecteTest extends \proof\ProofFixtureTest {

	/** L'état d'une question sur l'exercice, NULL quand elle ne se pose pas. */
	private function getState(string $questionKey): ?array {

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = $this->getFinancialYear();

		$questions = ReviewLib::getQuestions($eStructure, $eFinancialYear);

		if(array_key_exists($questionKey, $questions) === FALSE) {
			return NULL;
		}

		return ReviewLib::getStates($eStructure, $eFinancialYear, $questions)[$questionKey];

	}

	/**
	 * Le nombre de documents de chaque véhicule que la question montre, dans son ordre, ou de ceux
	 * dont le fichier n'est pas conservé.
	 */
	private function getProofsByAsset(array $state, string $property = 'proofs'): array {

		return $state['reading']['cAsset']->makeArray(function(\asset\Asset $eAsset, &$key) use($property) {
			$key = $eAsset['id'];
			return $eAsset[$property];
		});

	}

	private function assertDecorEmpty(): void {

		$eFinancialYear = $this->getFinancialYear();

		$this->assertDecorPresent(
			\journal\OperationLib::getTotalsByAccount($eFinancialYear, [\account\AccountSetting::TRANSPORT_ASSETS_CLASS, \account\AccountSetting::CHARGE_INSURANCE_ACCOUNT_CLASS])->empty() and
			\asset\Asset::model()->whereAccountLabel('LIKE', \account\AccountSetting::TRANSPORT_ASSETS_CLASS.'%')->count() === 0 and
			\proof\ProofLib::countInFolder(\proof\Proof::INSURANCE) === ['proofs' => 0, 'erased' => 0],
			'F1 n\'a ni véhicule de transport, ni prime d\'assurance, ni contrat au dossier Assurance'
		);

	}

	/**
	 * Un véhicule au 2182, acquis et mis en service à l'ouverture de l'exercice sauf ce que $input
	 * change.
	 */
	private function createVehicle(string $description, array $input = []): \asset\Asset {

		$startDate = $this->getFinancialYear()['startDate'];

		$eAsset = new \asset\Asset($input + [
			'accountNumber' => '2182',
			'accountLabel' => '21820000',
			'value' => 18000.0,
			'residualValue' => 0.0,
			'description' => $description,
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
			'status' => \asset\Asset::ONGOING,
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]);

		\asset\Asset::model()->insert($eAsset); // Sans AssetLib : sa création écrit le plan et les écritures d'acquisition, que la revue ne lit pas ; seule compte la fiche au registre.

		return $eAsset;

	}

	private function createInsurance(string $type, float $amount = 640.0, FinancialYear $eFinancialYear = new FinancialYear()): \journal\Operation {

		if($eFinancialYear->empty()) {
			$eFinancialYear = $this->getFinancialYear();
		}

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'accountNumber' => '616',
			'accountLabel' => '61600000',
			'date' => $eFinancialYear['startDate'],
			'description' => 'Prime d\'assurance',
			// Sans numéro de pièce, qui justifierait la prime à lui seul (décidé le 2026-11-13) : la couverture
			// se lit sur les justificatifs rattachés
			'document' => NULL,
			'documentDate' => $eFinancialYear['startDate'],
			'amount' => $amount,
			'type' => $type,
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
		]);

		// Sans build() ni OperationLib : le cas pose une ligne sans contrepartie, que l'écriture du produit
		// n'admet pas ; la revue ne lit que le compte mouvementé.
		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $eOperation;

	}

	private function depositInsurance(): \proof\Proof {

		$eProof = $this->depositOk(name: 'revue-contrat-assurance.pdf');
		$eProof['folder'] = \proof\Proof::INSURANCE;

		\proof\ProofLib::update($eProof, ['folder']); // Sans build() : le rangement que l'écran construira, dont ce cas n'éprouve que l'effet.

		return $eProof;

	}

	private function trash(\proof\Proof $eProof): void {

		$eProof['status'] = \proof\Proof::DELETED;

		\proof\ProofLib::update($eProof, ['status']); // Sans ProofLib::delete() : il refuse un justificatif rattaché à une fiche, que ce cas met à la corbeille pour éprouver ce que la revue en lit.

	}

	public function testNoVehicleNoQuestion(): void {

		$this->assertDecorEmpty();

		$this->assertTrue($this->getState('D-VEH-3') === NULL, 'sans véhicule de transport à l\'actif, la carte grise ne se demande pas');

		$this->createVehicle('Revue tracteur', ['accountNumber' => '2154', 'accountLabel' => '21540000']);

		$this->assertTrue($this->getState('D-VEH-3') === NULL, 'un matériel au 2154 n\'est pas un véhicule de transport');

	}

	public function testAVehicleWithItsRegistration(): void {

		$this->assertDecorEmpty();

		$eAsset = $this->createVehicle('Revue fourgon');
		$this->attachAsset($this->depositOk(name: 'revue-carte-grise.pdf'), $eAsset);

		$state = $this->getState('D-VEH-3');

		$this->assertEquals(ReviewLib::SCOPE_PROOF, ReviewLib::getQuestions(\structure\Structure::getConnected(), $this->getFinancialYear())['D-VEH-3']['scope'], 'la question se lit dans les justificatifs');
		$this->assertEquals(ReviewLib::STATE_SOFTWARE, $state['state'], 'le véhicule a son justificatif');
		$this->assertEquals([$eAsset['id'] => 1], $this->getProofsByAsset($state), 'la question montre le véhicule et son justificatif');

		$this->attachAsset($this->depositOk(name: 'revue-assurance-fourgon.pdf'), $eAsset);

		$this->assertEquals([$eAsset['id'] => 2], $this->getProofsByAsset($this->getState('D-VEH-3')), 'chaque document de la fiche se compte');

	}

	public function testAVehicleWithoutItsRegistration(): void {

		$this->assertDecorEmpty();

		$eAssetWith = $this->createVehicle('Revue fourgon');
		$this->attachAsset($this->depositOk(name: 'revue-carte-grise.pdf'), $eAssetWith);

		$eAssetWithout = $this->createVehicle('Revue utilitaire', [
			'acquisitionDate' => '2020-06-01',
			'startDate' => '2020-06-01',
			'endDate' => '2025-05-31',
		]);

		$state = $this->getState('D-VEH-3');

		$this->assertEquals(ReviewLib::STATE_WATCH, $state['state'], 'un véhicule sur deux n\'a pas de justificatif');
		$this->assertEquals(1, $state['reading']['missing'], 'la question compte celui qui en manque');
		$this->assertEquals([$eAssetWithout['id'] => 0, $eAssetWith['id'] => 1], $this->getProofsByAsset($state), 'la question montre les deux, chacun avec son compte');
		$this->assertEquals([$eAssetWithout['id'], $eAssetWith['id']], $state['reading']['cAsset']->getIds(), 'dans l\'ordre où ils sont entrés à l\'actif, et non par leur nom');

	}

	public function testAnAmortizedVehicleIsStillAsked(): void {

		$this->assertDecorEmpty();

		$eAsset = $this->createVehicle('Revue utilitaire amorti', [
			'acquisitionDate' => '2018-01-01',
			'startDate' => '2018-01-01',
			'endDate' => '2022-12-31',
			'economicAmortization' => 18000.0,
		]);

		$state = $this->getState('D-VEH-3');

		$this->assertEquals(ReviewLib::STATE_WATCH, $state['state'], 'amorti, le véhicule reste à l\'actif et sa carte grise se demande');
		$this->assertEquals([$eAsset['id'] => 0], $this->getProofsByAsset($state));

	}

	public function testASoldVehicleIsNoLongerAsked(): void {

		$this->assertDecorEmpty();

		$eFinancialYear = $this->getFinancialYear();

		$this->createVehicle('Revue fourgon vendu', [
			'endedDate' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 3 month')),
			'status' => \asset\Asset::SOLD,
			'disposalReason' => \asset\Asset::SALE,
		]);

		$this->assertTrue($this->getState('D-VEH-3') === NULL, 'cédé pendant l\'exercice, le véhicule n\'est plus à l\'actif à la clôture');

	}

	public function testATrashedOrErasedRegistrationDoesNotCount(): void {

		$this->assertDecorEmpty();

		$eAsset = $this->createVehicle('Revue fourgon');
		$eProof = $this->depositOk(name: 'revue-carte-grise.pdf');
		$this->attachAsset($eProof, $eAsset);

		$this->assertEquals(ReviewLib::STATE_SOFTWARE, $this->getState('D-VEH-3')['state'], 'contrôle du décor : le justificatif compte');

		\proof\ProofLib::erase($eProof);

		$state = $this->getState('D-VEH-3');

		$this->assertEquals(ReviewLib::STATE_WATCH, $state['state'], 'effacé, il ne montre plus la carte grise');
		$this->assertEquals([$eAsset['id'] => 0], $this->getProofsByAsset($state), 'il ne se compte plus');
		$this->assertEquals([$eAsset['id'] => 1], $this->getProofsByAsset($state, 'proofsErased'), 'mais la ligne sait qu\'il est là, comme l\'onglet de la fiche');

		$eProofTrashed = $this->depositOk(name: 'revue-carte-grise-bis.pdf');
		$this->attachAsset($eProofTrashed, $eAsset);

		$this->assertEquals(ReviewLib::STATE_SOFTWARE, $this->getState('D-VEH-3')['state'], 'contrôle du décor : un second justificatif compte');

		$this->trash($eProofTrashed);

		$state = $this->getState('D-VEH-3');

		$this->assertEquals(ReviewLib::STATE_WATCH, $state['state'], 'à la corbeille, il ne compte plus');
		$this->assertEquals([$eAsset['id'] => 1], $this->getProofsByAsset($state, 'proofsErased'), 'ni comme fichier non conservé');

	}

	/**
	 * Une question lue dans les justificatifs n'a pas de point de clôture : la liste de la revue et le
	 * panneau s'affichent sans lui, et une fiche reprise sans date d'acquisition reste montrée.
	 */
	public function testAProofQuestionToWatchIsDisplayed(): void {

		$this->assertDecorEmpty();

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = $this->getFinancialYear();

		$this->createVehicle('Revue fourgon repris', ['acquisitionDate' => NULL]);

		$questions = ReviewLib::getQuestions($eStructure, $eFinancialYear);
		$states = ReviewLib::getStates($eStructure, $eFinancialYear, $questions);

		$this->assertEquals(ReviewLib::STATE_WATCH, $states['D-VEH-3']['state'], 'contrôle du décor : la question est à regarder');

		$cycle = array_find(ReviewLib::groupByCycle($questions, $states), fn(array $group) => $group['cycle'] === ReviewLib::CYCLE_EXTERNAL);

		$this->assertTrue(new ReviewUi()->getCycle($eStructure, $eFinancialYear, $cycle, $states) !== '', 'la liste de la revue s\'affiche');
		$this->assertTrue(new ReviewUi()->getQuestion($eStructure, $eFinancialYear, 'D-VEH-3', $questions['D-VEH-3'], $states['D-VEH-3'], [], [], FALSE) instanceof \Panel, 'le panneau de la question s\'affiche');

	}

	public function testNoInsuranceNoQuestion(): void {

		$this->assertDecorEmpty();

		$this->assertTrue($this->getState('D-ASS-4') === NULL, 'sans prime d\'assurance, le contrat ne se demande pas');

	}

	public function testAReversedPremiumStillAsks(): void {

		$this->assertDecorEmpty();

		$this->createInsurance(\journal\Operation::DEBIT);
		$this->createInsurance(\journal\Operation::CREDIT);

		$state = $this->getState('D-ASS-4');

		$this->assertTrue($state !== NULL, 'une prime extournée laisse un solde nul, mais le contrat a existé');
		$this->assertEquals(ReviewLib::STATE_WATCH, $state['state'], 'et le dossier Assurance est vide');
		$this->assertEquals(0, $state['reading']['proofs'], 'la question le dit');

	}

	public function testAnInsuranceContractFromAnEarlierYear(): void {

		$this->assertDecorEmpty();

		$this->createInsurance(\journal\Operation::DEBIT);

		$this->assertEquals(ReviewLib::STATE_WATCH, $this->getState('D-ASS-4')['state'], 'aucun contrat au dossier');

		$eProof = $this->depositInsurance();
		$eProof['date'] = '2024-03-01';

		\proof\ProofLib::update($eProof, ['date']); // Sans build() : la date que la lecture du document aurait posée, que ce cas veut antérieure à l'exercice.

		$this->assertEquals(ReviewLib::STATE_SOFTWARE, $this->getState('D-ASS-4')['state'], 'un contrat daté de 2024 couvre encore l\'exercice');

	}

	public function testATrashedOrErasedContractDoesNotCount(): void {

		$this->assertDecorEmpty();

		$this->createInsurance(\journal\Operation::DEBIT);

		$eProof = $this->depositInsurance();

		$this->assertEquals(ReviewLib::STATE_SOFTWARE, $this->getState('D-ASS-4')['state'], 'contrôle du décor : le contrat compte');

		\proof\ProofLib::erase($eProof);

		$state = $this->getState('D-ASS-4');

		$this->assertEquals(ReviewLib::STATE_WATCH, $state['state'], 'effacé, il ne montre plus le contrat');
		$this->assertEquals(0, $state['reading']['proofs'], 'il ne se compte plus');
		$this->assertEquals(1, $state['reading']['proofsErased'], 'mais la ligne sait qu\'il est au dossier, comme le dossier lui-même');

		$eProofTrashed = $this->depositInsurance();

		$state = $this->getState('D-ASS-4');

		$this->assertEquals(ReviewLib::STATE_SOFTWARE, $state['state'], 'contrôle du décor : un second contrat compte');
		$this->assertEquals(1, $state['reading']['proofs'], 'le contrat effacé ne se compte plus');

		\proof\ProofLib::delete($eProofTrashed);

		$state = $this->getState('D-ASS-4');

		$this->assertEquals(ReviewLib::STATE_WATCH, $state['state'], 'à la corbeille, il ne compte plus');
		$this->assertEquals(1, $state['reading']['proofsErased'], 'ni comme fichier non conservé');

	}

	public function testTheCoverageOfTheInsuranceAccount(): void {

		$this->assertDecorEmpty();

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = $this->getFinancialYear();
		$questions = ReviewLib::getQuestions($eStructure, $eFinancialYear);

		$this->assertEquals(['D-ASS-1', 'I-TAX-1'], array_keys(array_filter($questions, fn(array $question) => $question['coverage'])), 'seules les primes d\'assurance et les impôts et taxes lisent la couverture');

		$this->createInsurance(\journal\Operation::DEBIT);
		$eOperation = $this->createInsurance(\journal\Operation::DEBIT, 360.0);

		$account = ReviewLib::getAccounts($eStructure, $eFinancialYear, $questions['D-ASS-1'])[61600000];

		$this->assertEquals(1000.0, $account['nonJustified'], 'aucune des deux primes n\'a de justificatif');
		$this->assertEquals(100.0, $account['share']);

		$this->assertTrue($this->attachOperation($this->depositOk(name: 'revue-avis-echeance.pdf'), $eOperation['hash'])->ok(), 'contrôle du décor : le justificatif se rattache');

		$account = ReviewLib::getAccounts($eStructure, $eFinancialYear, $questions['D-ASS-1'])[61600000];

		$this->assertEquals(640.0, $account['nonJustified'], 'la prime justifiée sort du non justifié');
		$this->assertEquals(64.0, $account['share'], 'et sa part se lit comme dans la balance');

		$account = ReviewLib::getAccounts($eStructure, $eFinancialYear, $questions['D-ASS-2'])[61600000];

		$this->assertTrue(array_key_exists('nonJustified', $account) === FALSE, 'une question qui ne lit pas la couverture ne la calcule pas, sur le même compte');

	}

	public function testAClosedFinancialYearReadsNoProof(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2025');

		$this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear->isClosed(), 'F1 a un exercice 2025 clos');

		$questions = [
			'D-VEH-3' => ['scope' => ReviewLib::SCOPE_PROOF, 'cAsset' => new \Collection()] + ReviewLib::QUESTIONS['D-VEH-3'] + ReviewLib::QUESTION_DEFAULTS,
		];

		$state = ReviewLib::getStates(\structure\Structure::getConnected(), $eFinancialYear, $questions)['D-VEH-3'];

		$this->assertTrue($state['reading'] === NULL, 'un exercice clos ne lit pas ses justificatifs');
		$this->assertEquals(ReviewLib::STATE_UNREVIEWED, $state['state'], 'il montre ce qui a été vérifié à la main, ici rien');

		$this->createInsurance(\journal\Operation::DEBIT, eFinancialYear: $eFinancialYear);

		$accounts = ReviewLib::getAccounts(\structure\Structure::getConnected(), $eFinancialYear, ReviewLib::getQuestions(\structure\Structure::getConnected(), $eFinancialYear)['D-ASS-1']);

		$this->assertTrue(array_any($accounts, fn(array $account) => array_key_exists('nonJustified', $account)) === FALSE, 'ni la couverture de ses comptes');
		$this->assertEquals(1, $accounts[61600000]['count'], 'contrôle du décor : la prime posée sur l\'exercice clos est lue');

	}

}
