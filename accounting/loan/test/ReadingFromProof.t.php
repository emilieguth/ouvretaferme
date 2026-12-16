<?php
namespace loan;

/**
 * L'emprunt saisi depuis un justificatif du dossier Emprunts (lot 2 du prévisionnel, bout 7c) : la lecture part
 * du justificatif, qu'elle cite sans le copier, et la liste comme la fiche des justificatifs mènent ensuite à
 * l'emprunt créé (`ReadingLib::getLoansByProofs()`, `\proof\ProofLib::fillLoans()`). La lecture est simulée,
 * par ce que rendrait `ReaderLib::read()`.
 *
 * Lancement : dev/test package=loan file=ReadingFromProof
 */
class ReadingFromProofTest extends ReadingFixtureTest {

	public function testTheLoanIsCreatedFromTheProof(): void {

		$eProof = $this->createProof('offre-de-pret.pdf', \proof\Proof::LOAN);

		$this->assertEquals(['loanLink' => TRUE, 'eLoan' => NULL, 'loanCreate' => TRUE], $this->getLoanState($eProof), 'le justificatif propose de créer l\'emprunt');

		$proofs = \proof\Proof::model()->count();

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']], $dataView), 'la lecture part du justificatif');

		$eReading = ReadingLib::getById($dataView->e['id']);

		$this->assertEquals(Reading::PROCESSING, $eReading['status'], 'elle attend sa lecture');
		$this->assertEquals(Reading::CREATE, $eReading['purpose'], 'pour la saisie d\'un emprunt');
		$this->assertEquals($eProof['id'], $eReading['proof']['id'], 'elle cite le justificatif');
		$this->assertEquals(NULL, $eReading['hash'], 'sans rien copier dans le stockage des médias');
		$this->assertEquals('offre-de-pret.pdf', $eReading['filename'], 'sous le nom du justificatif');

		$this->assertEquals(1, \queue\Task::model()
			->whereReference(static::STRUCTURE)
			->whereElement($eReading['id'])
			->whereAction(ReadLib::TREAT)
			->count(), 'sa lecture attend dans la file');

		$pdf = NULL;

		ReadLib::treatByTask(
			new \queue\Task(['reference' => static::STRUCTURE, 'element' => $eReading['id'], 'tries' => 0]),
			function(string $content, string $purpose, \structure\Structure $eStructure, int $deadline) use(&$pdf) {
				$pdf = $content;
				return $this->getValues();
			}
		);

		$this->assertEquals(\proof\FileLib::getContent(\proof\FileLib::getByProof($eProof)->first()), $pdf, 'la lecture lit le fichier du justificatif');
		$this->assertEquals(Reading::READ, ReadingLib::getById($eReading['id'])['status'], 'le document est lu');

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['reading' => $eReading['id'], 'accountLabel' => ''])), 'l\'emprunt se crée depuis la lecture');

		$eReading = ReadingLib::getById($eReading['id']);

		$this->assertTrue($eReading['loan']->notEmpty(), 'la lecture est rattachée');
		$this->assertEquals($eProof['id'], $eReading['proof']['id'], 'et cite toujours le même justificatif');
		$this->assertEquals($proofs, \proof\Proof::model()->count(), 'aucun justificatif n\'est créé');

		$cLoan = ReadingLib::getLoansByProofs(new \Collection([$eProof]));

		$this->assertEquals([$eProof['id']], array_keys($cLoan->getArrayCopy()), 'l\'emprunt se retrouve par son justificatif');
		$this->assertEquals('Prêt du tracteur', $cLoan[$eProof['id']]['name'], 'avec son nom');

		$this->assertEquals(['loanLink' => TRUE, 'eLoan' => $eReading['loan']['id'], 'loanCreate' => FALSE], $this->getLoanState($eProof), 'le justificatif mène à l\'emprunt, et ne propose plus d\'en créer un');

		$readings = Reading::model()->count();

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']], $dataView), 'l\'action envoyée depuis une fiche périmée aboutit');
		$this->assertEquals($eReading['loan']['id'], $dataView->e['loan']['id'], 'et mène à l\'emprunt du justificatif');
		$this->assertFalse($dataView->e->acceptCreateLoan(), 'sans rouvrir de saisie');
		$this->assertEquals($readings, Reading::model()->count(), 'ni déposer de seconde lecture');

		LoanLib::delete(LoanLib::getById($eReading['loan']['id']));

		$this->assertEquals(\proof\Proof::ACTIVE, \proof\ProofLib::getById($eProof['id'], ['status'])['status'], 'l\'emprunt supprimé laisse le justificatif');
		$this->assertTrue(\proof\FileLib::getContent(\proof\FileLib::getByProof($eProof)->first()) !== NULL, 'et son fichier');
		$this->assertEquals(['loanLink' => TRUE, 'eLoan' => NULL, 'loanCreate' => TRUE], $this->getLoanState($eProof), 'qui propose de nouveau de créer l\'emprunt');

	}

	public function testASecondSendResumesTheWaitingReading(): void {

		$eProof = $this->createProof('offre-de-pret.pdf', \proof\Proof::LOAN);

		$dataView = new \stdClass();
		$this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']], $dataView);

		$eReading = ReadingLib::getById($dataView->e['id']);

		$tasks = \queue\Task::model()
			->whereReference(static::STRUCTURE)
			->whereAction(ReadLib::TREAT)
			->count();

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']], $dataView), 'un second envoi pendant la lecture aboutit');
		$this->assertEquals($eReading['id'], $dataView->e['id'], 'sur la lecture en cours');
		$this->assertTrue($dataView->e->acceptCreateLoan(), 'dont la saisie s\'ouvre');
		$this->assertEquals(1, Reading::model()->whereProof($eProof)->count(), 'sans seconde lecture du justificatif');
		$this->assertEquals($tasks, \queue\Task::model()
			->whereReference(static::STRUCTURE)
			->whereAction(ReadLib::TREAT)
			->count(), 'ni seconde lecture');

		$this->treat($eReading, fn() => NULL);

		$this->assertEquals(Reading::UNREADABLE, ReadingLib::getById($eReading['id'])['status'], 'une réponse sans capital rend la lecture illisible');

		$dataView = new \stdClass();
		$this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']], $dataView);

		$this->assertEquals($eReading['id'], $dataView->e['id'], 'une lecture illisible est reprise de même, son formulaire disant ce qui manque');

	}

	public function testAnInterruptedReadingIsReplaced(): void {

		$eProof = $this->createProof('offre-de-pret.pdf', \proof\Proof::LOAN);

		$dataView = new \stdClass();
		$this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']], $dataView);

		$eReadingInterrupted = ReadingLib::getById($dataView->e['id']);

		$failed = FALSE;

		try {
			$this->treat($eReadingInterrupted, fn() => throw new \Exception('reader is unreachable'), \queue\QueueLib::TRIES - 1);
		} catch(\Exception) {
			$failed = TRUE;
		}

		$this->assertTrue($failed, 'l\'échec remonte à la file');

		$this->assertEquals(Reading::INTERRUPTED, ReadingLib::getById($eReadingInterrupted['id'])['status'], 'le dernier essai qui échoue interrompt la lecture');

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']], $dataView), 'un nouveau clic sur le justificatif aboutit');
		$this->assertTrue(ReadingLib::getById($eReadingInterrupted['id'])->empty(), 'la lecture interrompue est annulée');
		$this->assertTrue($dataView->e['id'] !== $eReadingInterrupted['id'], 'au profit d\'une lecture neuve');
		$this->assertEquals(Reading::PROCESSING, ReadingLib::getById($dataView->e['id'])['status'], 'mise en lecture');
		$this->assertEquals(1, Reading::model()->whereProof($eProof)->count(), 'seule celle-ci reste au justificatif');

	}

	public function testAWithdrawnReadingGivesWayToANewOne(): void {

		$eProof = $this->createProof('offre-de-pret.pdf', \proof\Proof::LOAN);

		$dataView = new \stdClass();
		$this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']], $dataView);

		$readingCancelled = $dataView->e['id'];

		ReadingLib::cancel(ReadingLib::getById($readingCancelled));

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']], $dataView), 'une lecture annulée ne retient pas le justificatif');
		$this->assertTrue($dataView->e['id'] !== $readingCancelled, 'qui repart sur une lecture neuve');
		$this->assertEquals(Reading::PROCESSING, ReadingLib::getById($dataView->e['id'])['status'], 'mise en lecture');

		// Une lecture laissée sans emprunt au-delà de `LoanSetting::READING_ABANDONED` est effacée au dépôt suivant
		$readingAbandoned = $dataView->e['id'];

		$this->setClock(date('Y-m-d H:i:s', \Clock::timestamp() + LoanSetting::READING_ABANDONED + 60));

		$dataView = new \stdClass();
		$this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']], $dataView);

		$this->assertTrue($dataView->e['id'] !== $readingAbandoned, 'une lecture abandonnée laisse la place à une neuve');
		$this->assertEquals(1, Reading::model()->whereProof($eProof)->count(), 'et seule celle-ci reste');

	}

	public function testPhotosAreReadAsAPdf(): void {

		$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

		$eProof = $this->createProof('offre-de-pret.png', \proof\Proof::LOAN, $png);

		$fw = new \FailWatch();

		$eReading = ReadingLib::depositFromProof(\structure\Structure::getConnected(), \proof\ProofLib::getById($eProof['id'], ['id', 'fileName', 'type', 'files']));

		$fw->validate();

		$pdf = ReadingLib::getPdf(ReadingLib::getById($eReading['id']));

		$this->assertTrue(\help\FileLib::isPdf($pdf), 'la photo part à l\'OCR en PDF');
		$this->assertEquals(1, $this->countPages($pdf), 'd\'une page');

	}

	public function testOnlyAnActiveProofOfTheLoanFolder(): void {

		$eProofOutside = $this->createProof('facture.pdf', content: self::getPdf(3));
		$this->assertEquals(['loanLink' => FALSE, 'eLoan' => NULL, 'loanCreate' => FALSE], $this->getLoanState($eProofOutside), 'un justificatif hors du dossier Emprunts ne parle pas d\'emprunt');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProofOutside['id']]), 'et ne se lit pas pour un emprunt');

		$eProofDeleted = $this->createProof('ancien-contrat.pdf', \proof\Proof::LOAN, self::getPdf(4));

		$fw = new \FailWatch();
		\proof\ProofLib::delete(\proof\ProofLib::getById($eProofDeleted['id']));
		$fw->validate();

		$this->assertFalse($this->getLoanState($eProofDeleted)['loanCreate'], 'un justificatif à la corbeille ne propose rien');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProofDeleted['id']]), 'et ne se lit pas');

		$eProofErased = $this->createProof('contrat-efface.pdf', \proof\Proof::LOAN, self::getPdf(5));
		\proof\ProofLib::erase($eProofErased);

		$this->assertFalse($this->getLoanState($eProofErased)['loanCreate'], 'un justificatif dont le fichier est effacé ne propose rien');
		$this->assertEquals(\NotExpectedAction::class, $this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProofErased['id']]), 'et ne se lit pas');

		$this->assertEquals(0, Reading::model()->count(), 'aucun refus ne laisse de lecture');

	}

	public function testAReaderOfTheAccountingDoesNotCreate(): void {

		$eProof = $this->createProof('offre-de-pret.pdf', \proof\Proof::LOAN);

		$this->connectAs(\structure\Role::LIMITED);

		$this->assertEquals(['loanLink' => TRUE, 'eLoan' => NULL, 'loanCreate' => FALSE], $this->getLoanState($eProof), 'qui ne fait que lire la comptabilité voit l\'absence d\'emprunt, sans le geste');
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']]), 'et l\'action le refuse');

		$this->connectAuthor();

	}

	public function testTheCapOnReadingsHolds(): void {

		for($deposit = 0; $deposit < LoanSetting::READING_MAX; $deposit++) {
			$this->deposit();
		}

		$eProof = $this->createProof('offre-de-pret.pdf', \proof\Proof::LOAN, self::getPdf(3));

		$fw = new \FailWatch();

		$eReading = ReadingLib::depositFromProof(\structure\Structure::getConnected(), \proof\ProofLib::getById($eProof['id'], ['id', 'fileName', 'type', 'files']));

		$this->assertTrue($eReading->empty() and $fw->has('Reading::documentProcessing'), 'le plafond des lectures en cours vaut aussi depuis un justificatif, lu : '.json_encode($fw->get()));

	}

	public function testTheCapSparesTheWaitingReading(): void {

		$eProof = $this->createProof('offre-de-pret.pdf', \proof\Proof::LOAN, self::getPdf(3));

		$dataView = new \stdClass();
		$this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']], $dataView);

		$reading = $dataView->e['id'];

		for($deposit = 1; $deposit < LoanSetting::READING_MAX; $deposit++) {
			$this->deposit();
		}

		$this->assertEquals(LoanSetting::READING_MAX, ReadingLib::countProcessing(), 'le plafond des lectures en cours est atteint, celle du justificatif comprise');

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']], $dataView), 'un second clic n\'est pas refusé par le plafond');
		$this->assertEquals($reading, $dataView->e['id'], 'il rend la lecture en cours du justificatif');

	}

	public function testALoanIsReachedBeyondThePageCap(): void {

		$eProof = $this->createProof('offre-de-pret.pdf', \proof\Proof::LOAN, self::getPdf(LoanSetting::DOCUMENT_PAGES_MAX + 1));

		// La lecture se pose sans `depositFromProof()`, qui refuserait ce nombre de pages à une lecture neuve : le
		// cas éprouvé est celui d'un emprunt déjà créé, et `build()` ne construit aucune de ces propriétés
		$eReading = new Reading([
			'loan' => new Loan(),
			'purpose' => Reading::CREATE,
			'filename' => $eProof['fileName'],
			'hash' => NULL,
			'proof' => $eProof,
			'status' => Reading::PROCESSING,
			'values' => [],
		]);

		ReadingLib::create($eReading);

		$this->treat($eReading, fn() => $this->getValues());

		$eLoan = $this->createLoan(['reading' => $eReading['id'], 'accountLabel' => '']);

		$dataView = new \stdClass();
		$this->assertEquals(\ViewAction::class, $this->executePage('POST', 'loan/reading:doCreateFromProof', ['proof' => $eProof['id']], $dataView), 'un justificatif au-delà du plafond de pages n\'est pas refusé');
		$this->assertEquals($eLoan['id'], $dataView->e['loan']['id'], 'quand il mène à son emprunt');

		LoanLib::delete($eLoan);

		$fw = new \FailWatch();

		$eReading = ReadingLib::depositFromProof(\structure\Structure::getConnected(), \proof\ProofLib::getById($eProof['id'], ['id', 'fileName', 'type', 'files']));

		$this->assertTrue($eReading->empty() and $fw->has('Reading::documentPages'), 'une lecture neuve, elle, est refusée');

	}

	/** Ce que la liste des justificatifs pose sur la ligne, l'emprunt réduit à son id. */
	private function getLoanState(\proof\Proof $eProof): array {

		$eProof = \proof\ProofLib::getById($eProof['id'], \proof\Proof::getSelection());

		\proof\ProofLib::fillLoans(new \Collection([$eProof['id'] => $eProof]));

		return [
			'loanLink' => $eProof['loanLink'],
			'eLoan' => $eProof['eLoan']->empty() ? NULL : $eProof['eLoan']['id'],
			'loanCreate' => $eProof['loanCreate'],
		];

	}

	private function countPages(string $pdf): ?int {
		return \bank\ImportLib::countPages($this->writeFile($pdf));
	}

}
?>
