<?php
namespace proof;

/**
 * À qui part la réponse (E-7b, E-7c) : à l'adresse qui a écrit, membre ou non, jamais au spam ni à un
 * e-mail automatique, et ce qu'elle dit : les liens vers les fiches, l'adresse de dépôt en vigueur, l'objet
 * et les noms de fichiers pour un membre qui peut déposer seulement (R-2, R-3, R-4, DM-5), les liens menant
 * à la fiche comptable pour qui voit la comptabilité et à « Mes justificatifs » sinon. Le spam n'est pas
 * non plus importé.
 *
 * Lancement : dev/test package=proof file=EmailReply
 */
class EmailReplyTest extends EmailFixtureTest {

	public function testTheReplyGoesToWhoeverWrote(): void {

		foreach([
			[\structure\Role::LIMITED, FALSE, NULL, TRUE, TRUE, 'un rôle qui consulte la comptabilité'],
			[\structure\Role::FULL, FALSE, NULL, TRUE, TRUE, 'un rôle qui la tient'],
			[\structure\Role::DENIED, TRUE, NULL, TRUE, TRUE, 'un administrateur'],
			[\structure\Role::DENIED, FALSE, NULL, FALSE, TRUE, 'un membre sans accès à la comptabilité, qui dépose (DM-5)'],
			[\structure\Role::DENIED, FALSE, 'ghost', FALSE, FALSE, 'un rôle fantôme, qui ne dépose pas'],
		] as [$accounting, $admin, $fqn, $isReader, $isDepositor, $what]) {

			$eUser = $this->createMember($accounting, $admin, $fqn);

			$payload = $this->getPayload('email-attachment', ['From' => ['Name' => 'Membre', 'Address' => $eUser['email']]]);

			$eEmail = $this->receive($payload)[0];

			$this->assertEquals([$eUser['email'], $isReader, $isDepositor], [$eEmail['to'], $eEmail['isReader'], $eEmail['eUserDepositor']->notEmpty()], $what);
			$this->assertEquals($isDepositor ? $eUser['id'] : NULL, $this->getCreatedBy($eEmail['cProof']->first()), $what.' : le justificatif est à son déposant');

		}

		$eEmail = $this->receive($this->getPayload('email-attachment', ['From' => ['Name' => NULL, 'Address' => 'inconnu@example.org']]))[0];

		$this->assertEquals(['inconnu@example.org', FALSE], [$eEmail['to'], $eEmail['isReader']], 'un inconnu de la structure reçoit sa réponse, sans être lecteur');
		$this->assertEquals(NULL, $this->getCreatedBy($eEmail['cProof']->first()), 'et son justificatif n\'est à personne');

		// Une case décochée n'attribue plus : le justificatif entre comme celui d'un inconnu (DR-4).
		$eUser = $this->createMember(\structure\Role::DENIED, accountingProof: FALSE);

		$eEmail = $this->receive($this->getPayload('email-attachment', ['From' => ['Name' => 'Membre', 'Address' => $eUser['email']]]))[0];

		$this->assertEquals([$eUser['email'], FALSE, FALSE], [$eEmail['to'], $eEmail['isReader'], $eEmail['eUserDepositor']->notEmpty()], 'un membre dont le rôle ne dépose plus reçoit la réponse d\'un inconnu');
		$this->assertEquals(NULL, $this->getCreatedBy($eEmail['cProof']->first()), 'et son justificatif n\'est à personne');

		$eEmail = $this->receive($this->getPayload('email-attachment', ['From' => ['Name' => NULL, 'Address' => 'factures']]))[0];

		$this->assertEquals([1, NULL], [$eEmail['cProof']->count(), $eEmail['to']], 'un expéditeur qui n\'est pas une adresse : importé, sans réponse');

	}

	/**
	 * `MemberLib::getDepositor()` dit, sans session, la règle de `Structure::canDepositProof()` : membre
	 * présent de cette structure, adhésion active, rôle non fantôme, qui dépose ou voit la comptabilité. La
	 * confrontation porte sur le rôle, que `connectAs()` pose sans administrateur : l'administrateur a son
	 * cas à part, case décochée.
	 */
	public function testTheDepositorIsWhoCanDepositProof(): void {

		foreach([
			[\structure\Role::FULL, NULL, TRUE, TRUE],
			[\structure\Role::LIMITED, NULL, TRUE, TRUE],
			[\structure\Role::DENIED, NULL, TRUE, TRUE],
			[\structure\Role::DENIED, 'ghost', TRUE, FALSE],
			[\structure\Role::FULL, NULL, FALSE, TRUE],
			[\structure\Role::LIMITED, NULL, FALSE, TRUE],
			[\structure\Role::DENIED, NULL, FALSE, FALSE],
			[\structure\Role::LIMITED, 'ghost', TRUE, FALSE],
		] as [$accounting, $fqn, $accountingProof, $isDepositor]) {

			$eUser = $this->createMember($accounting, fqn: $fqn, accountingProof: $accountingProof);

			$this->connectAs($accounting, $fqn, $accountingProof);

			$what = 'rôle '.($fqn ?? $accounting).', case '.($accountingProof ? 'cochée' : 'décochée');

			$this->assertEquals($isDepositor, $this->eStructure->canDepositProof(), $what.' : canDepositProof()');
			$this->assertEquals($isDepositor, \structure\MemberLib::getDepositor($eUser['email'], $this->eStructure)->notEmpty(), $what.' : getDepositor() dit la même chose');

		}

		$eUser = $this->createMember(\structure\Role::DENIED, admin: TRUE, accountingProof: FALSE);

		$this->assertTrue(\structure\MemberLib::getDepositor($eUser['email'], $this->eStructure)->notEmpty(), 'un administrateur dépose, case décochée');

		$eUser = $this->createMember(\structure\Role::DENIED);

		$this->assertTrue(\structure\MemberLib::getDepositor($eUser['email'], $this->eStructure)->notEmpty(), 'contrôle du contrôle : le membre dépose');
		$this->assertTrue(\structure\MemberLib::getDepositor($eUser['email'], new \structure\Structure(['id' => \structure\FixtureLib::F2]))->empty(), 'il ne dépose pas dans une structure dont il n\'est pas membre');

		foreach([
			['structureStatus', \structure\Member::CLOSED, 'une adhésion fermée'],
			['status', \structure\Member::OUT, 'un membre parti'],
		] as [$property, $value, $what]) {

			$eUser = $this->createMember(\structure\Role::DENIED);

			// Hors MemberLib : seul compte ici l'état de l'adhésion, sans ce que sa fermeture ou un départ écrivent ailleurs
			\structure\Member::model()
				->whereUser($eUser)
				->whereStructure($this->eStructure)
				->update([$property => $value]);

			$this->assertTrue(\structure\MemberLib::getDepositor($eUser['email'], $this->eStructure)->empty(), $what.' ne dépose plus');

		}

	}

	public function testAnUnknownSenderGetsOnlyNumbers(): void {

		$eUser = $this->createMember(\structure\Role::FULL);

		foreach([1, 2] as $files) {

			$attachments = [];

			for($position = 1; $position <= $files; $position++) {
				$attachments[] = $this->getAttachment('facture-'.$position.'.pdf', 'application/pdf', 'facture-'.$position);
			}

			$attachments[] = $this->getAttachment('devis-serre.docx', 'application/msword', 'devis');

			$titles = [];

			foreach([['inconnu@example.org', FALSE], [$eUser['email'], TRUE]] as [$from, $expected]) {

				$eEmail = $this->receive($this->getPayload('email-attachment', [
					'From' => ['Name' => NULL, 'Address' => $from],
					'Attachments' => $attachments,
				]), ['devis' => FALSE])[0];

				[$subject, $text, $html] = new MailUi()->getReply($eEmail);

				$titles[] = $subject;

				$who = ($expected ? 'un membre lecteur' : 'un inconnu').' et '.$files.' fichier(s) importé(s)';

				$this->assertEquals($files, $eEmail['cProof']->count(), $who);
				$this->assertEquals($expected, str_contains($text.$html, 'Facture électricité octobre'), $who.' : l\'objet de l\'e-mail (R-4)');
				$this->assertEquals($expected, str_contains($text.$html, 'devis-serre.docx'), $who.' : le nom du fichier refusé (R-4)');

				foreach($eEmail['cProof'] as $eProof) {
					$this->assertEquals($expected, str_contains($text.$html, $eProof['fileName']), $who.' : le nom du fichier importé (R-4)');
					$this->assertEquals($expected, str_contains($text.$html, ProofUi::url($eProof, $this->eStructure)), $who.' : le lien vers la fiche (R-2)');
				}

			}

			$this->assertEquals($titles[1], $titles[0], 'le nombre de fichiers importés et non importés est le même pour l\'un et l\'autre, '.$files.' fichier(s)');

		}

	}

	public function testAnUnknownSenderNeverGetsTheSubject(): void {

		$eUser = $this->createMember(\structure\Role::FULL);

		$subject = $this->getPayload('email-text')['items'][0]['Subject'];

		foreach([
			['email-text', [], 'un texte devenu PDF'],
			['email-text', ['RawTextBody' => "  \n", 'RawHtmlBody' => '<div> </div>'], 'un e-mail sans pièce jointe ni texte'],
		] as [$capture, $item, $what]) {

			foreach([['inconnu@example.org', FALSE], [$eUser['email'], TRUE]] as [$from, $expected]) {

				$eEmail = $this->receive($this->getPayload($capture, ['From' => ['Name' => NULL, 'Address' => $from]] + $item))[0];

				[, $text, $html] = new MailUi()->getReply($eEmail);

				$this->assertEquals($expected, str_contains($text.$html, $subject), $what.', '.($expected ? 'un membre lecteur' : 'un inconnu').' : l\'objet de l\'e-mail (R-4)');

			}

		}

	}

	public function testAnExpiredAddressAnswersOnlyADepositor(): void {

		$eUser = $this->createMember(\structure\Role::FULL);

		$this->setClock('2027-11-02 09:00:00');

		$eEmail = $this->receive($this->getPayload('email-attachment', ['From' => ['Name' => NULL, 'Address' => 'inconnu@example.org']]), [self::TOKEN => FALSE])[0];

		$this->assertEquals([EmailLib::EXPIRED, NULL], [$eEmail['reason'], $eEmail['to']], 'un inconnu n\'a pas de réponse sur une adresse expirée, qui ne s\'arrête jamais de répondre');

		$eEmail = $this->receive($this->getPayload('email-attachment', ['From' => ['Name' => NULL, 'Address' => $eUser['email']]]), [self::TOKEN => FALSE])[0];

		[$subject, $text, $html] = new MailUi()->getReply($eEmail);

		$this->assertEquals([EmailLib::EXPIRED, $eUser['email']], [$eEmail['reason'], $eEmail['to']], 'un membre qui voit la comptabilité a sa réponse');
		$this->assertTrue(str_contains($text.$html, $eEmail['eProofAddress']->getEmail()), 'et l\'adresse en vigueur, qui ouvre le dépôt');

		$eEmail['eUserDepositor'] = new \user\User();

		[$subject, $text, $html] = new MailUi()->getReply($eEmail);

		$this->assertFalse(str_contains($text.$html, $eEmail['eProofAddress']->getEmail()), 'la réponse ne la donne qu\'à qui peut déposer');

		$eUserDenied = $this->createMember(\structure\Role::DENIED);

		$eEmail = $this->receive($this->getPayload('email-attachment', ['From' => ['Name' => NULL, 'Address' => $eUserDenied['email']]]), [self::TOKEN => FALSE])[0];

		[$subject, $text, $html] = new MailUi()->getReply($eEmail);

		$this->assertEquals([EmailLib::EXPIRED, $eUserDenied['email']], [$eEmail['reason'], $eEmail['to']], 'un membre sans accès à la comptabilité a aussi sa réponse (DM-5)');
		$this->assertTrue(str_contains($text.$html, $eEmail['eProofAddress']->getEmail()), 'et l\'adresse en vigueur, par laquelle il dépose');

	}

	public function testBeyondTheLimitOnlyADepositorIsAnswered(): void {

		$eUser = $this->createMember(\structure\Role::FULL);
		$eUserDenied = $this->createMember(\structure\Role::DENIED);

		for($email = $this->countEmails(); $email < ProofSetting::EMAIL_PER_DAY; $email++) {
			$this->receive($this->getPayload('email-attachment'));
		}

		foreach([
			['inconnu@example.org', NULL, 'un inconnu n\'a pas de réponse au-delà du plafond, qui n\'arrête que l\'import'],
			[$eUser['email'], $eUser['email'], 'un membre qui voit la comptabilité a la sienne'],
			[$eUserDenied['email'], $eUserDenied['email'], 'un membre sans accès à la comptabilité aussi, puisqu\'il dépose (DM-5)'],
		] as [$from, $expected, $what]) {

			$eEmail = $this->receive($this->getPayload('email-attachment', ['From' => ['Name' => NULL, 'Address' => $from]]), [self::TOKEN => FALSE])[0];

			$this->assertEquals([EmailLib::LIMIT, $expected], [$eEmail['reason'], $eEmail['to']], $what);

		}

	}

	public function testSpamIsNeitherImportedNorAnswered(): void {

		$eUser = $this->createMember(\structure\Role::FULL);

		$emails = $this->countEmails();
		$proofs = $this->countProofs();

		$payload = $this->getPayload('email-attachment', [
			'From' => ['Name' => 'Membre', 'Address' => $eUser['email']],
			'SpamScore' => ProofSetting::EMAIL_SPAM_SCORE + 0.1,
		]);

		$this->assertEquals([], $this->receive($payload), 'rien n\'est traité');
		$this->assertEquals([$emails, $proofs], [$this->countEmails(), $this->countProofs()], 'rien n\'est écrit');

		$payload['items'][0]['SpamScore'] = ProofSetting::EMAIL_SPAM_SCORE;

		$this->assertEquals(1, count($this->receive($payload)), 'contrôle du contrôle : au seuil, il passe');

	}

	public function testAnAutomaticEmailIsImportedWithoutReply(): void {

		$eUser = $this->createMember(\structure\Role::FULL);

		foreach([
			[['Auto-Submitted' => 'auto-generated'], $eUser['email'], 'Auto-Submitted'],
			[['auto-submitted' => 'auto-replied'], $eUser['email'], 'Auto-Submitted en minuscules'],
			[['Precedence' => 'bulk'], $eUser['email'], 'Precedence'],
			[['List-Id' => '<factures.example.org>'], $eUser['email'], 'List-Id'],
			[[], 'MAILER-DAEMON@example.org', 'un avis de non-remise'],
		] as [$headers, $from, $what]) {

			$payload = $this->getPayload('email-attachment', ['From' => ['Name' => NULL, 'Address' => $from]]);
			$payload['items'][0]['Headers'] += $headers;

			$eEmail = $this->receive($payload)[0];

			$this->assertEquals([1, NULL], [$eEmail['cProof']->count(), $eEmail['to']], $what.' : importé, sans réponse');

		}

		$payload = $this->getPayload('email-attachment', ['From' => ['Name' => NULL, 'Address' => $eUser['email']]]);
		$payload['items'][0]['Headers']['Auto-Submitted'] = 'no';

		$this->assertEquals($eUser['email'], $this->receive($payload)[0]['to'], 'contrôle du contrôle : Auto-Submitted à no reçoit sa réponse');

	}

	public function testTheReplyNamesWhatWasRefused(): void {

		$eUser = $this->createMember(\structure\Role::FULL);

		$payload = $this->getPayload('email-attachment', [
			'From' => ['Name' => 'Membre', 'Address' => $eUser['email']],
			'Attachments' => [
				$this->getAttachment('facture.pdf', 'application/pdf', 'facture'),
				$this->getAttachment('devis-serre.docx', 'application/msword', 'devis'),
			],
		]);

		$eEmail = $this->receive($payload, ['devis' => FALSE])[0];

		[$subject, $text] = new MailUi()->getReply($eEmail);

		$eProof = $eEmail['cProof']->first();

		$this->assertTrue(str_contains($text, \Lime::getUrl().ProofUi::url($eProof, $this->eStructure)), 'le fichier importé mène à sa fiche, dans la structure de l\'e-mail');
		$this->assertTrue(str_contains($text, 'devis-serre.docx'), 'le fichier refusé est nommé (E-7d)');

	}

	public function testADepositorIsLedToHisOwnProofs(): void {

		$eUser = $this->createMember(\structure\Role::DENIED);

		foreach([1, 2] as $files) {

			$attachments = [];

			for($position = 1; $position <= $files; $position++) {
				$attachments[] = $this->getAttachment('facture-'.$position.'.pdf', 'application/pdf', 'facture-'.$position);
			}

			$attachments[] = $this->getAttachment('devis-serre.docx', 'application/msword', 'devis');

			$eEmail = $this->receive($this->getPayload('email-attachment', [
				'From' => ['Name' => NULL, 'Address' => $eUser['email']],
				'Attachments' => $attachments,
			]), ['devis' => FALSE])[0];

			[, $text, $html] = new MailUi()->getReply($eEmail);

			$who = 'un membre sans accès à la comptabilité, '.$files.' fichier(s) importé(s)';

			$this->assertTrue(str_contains($text.$html, 'Facture électricité octobre'), $who.' : l\'objet de son e-mail (DM-5)');
			$this->assertTrue(str_contains($text.$html, 'devis-serre.docx'), $who.' : le nom du fichier refusé');

			foreach($eEmail['cProof'] as $eProof) {
				$this->assertTrue(str_contains($text, \Lime::getUrl().ProofUi::urlMineProof($eProof, $this->eStructure)), $who.' : le lien mène à sa fiche dans « Mes justificatifs »');
				$this->assertFalse(str_contains($text, ProofUi::url($eProof, $this->eStructure)), $who.' : et jamais à la fiche comptable');
			}

		}

	}

	/**
	 * Comme au dépôt par l'écran (`DepositMine`), le déposant qui ne voit pas la comptabilité ne se fait
	 * pas rendre le fichier effacé : il recevrait un lien vers une ligne qui n'est pas la sienne. Un
	 * inconnu, un fournisseur qui renvoie sa facture, se le fait rendre, sa réponse n'en disant rien.
	 */
	public function testAnErasedCopyIsNotGivenBackToADepositorWithoutAccounting(): void {

		$eUserReader = $this->createMember(\structure\Role::FULL);
		$eUserDenied = $this->createMember(\structure\Role::DENIED);

		$content = self::getPdf();

		$eProof = $this->receive($this->getPayload('email-attachment', ['From' => ['Name' => NULL, 'Address' => $eUserReader['email']]]), [self::TOKEN => $content])[0]['cProof']->first();

		$this->erase($eProof);

		$eEmail = $this->receive($this->getPayload('email-attachment', ['From' => ['Name' => NULL, 'Address' => $eUserDenied['email']]]), [self::TOKEN => $content])[0];

		$this->assertEquals(0, $eEmail['cProof']->count(), 'le déposant ne se fait pas rendre le fichier effacé');
		$this->assertEquals('File::content.duplicate', $eEmail['refusals'][0][1] ?? NULL, 'il lui est refusé comme un doublon');

		$eEmail = $this->receive($this->getPayload('email-attachment', ['From' => ['Name' => NULL, 'Address' => $eUserReader['email']]]), [self::TOKEN => $content])[0];

		$this->assertEquals([$eProof['id']], $eEmail['cProof']->getIds(), 'un membre qui voit la comptabilité se le fait rendre');

		$this->erase($eProof);

		$eEmail = $this->receive($this->getPayload('email-attachment', ['From' => ['Name' => NULL, 'Address' => 'fournisseur@example.org']]), [self::TOKEN => $content])[0];

		$this->assertEquals([$eProof['id']], $eEmail['cProof']->getIds(), 'un fournisseur qui renvoie sa facture la fait rendre à la comptabilité');

		[, $text, $html] = new MailUi()->getReply($eEmail);

		$this->assertFalse(str_contains($text.$html, ProofUi::url($eProof, $this->eStructure)), 'sans que sa réponse mène à la ligne rendue (R-2)');

	}

	public function testTheTextReplyHasOneFilePerLine(): void {

		$eUser = $this->createMember(\structure\Role::FULL);

		$payload = $this->getPayload('email-attachment', [
			'From' => ['Name' => 'Membre', 'Address' => $eUser['email']],
			'Attachments' => [
				$this->getAttachment('facture.pdf', 'application/pdf', 'facture'),
				$this->getAttachment('releve.pdf', 'application/pdf', 'releve'),
				$this->getAttachment('devis-serre.docx', 'application/msword', 'devis'),
			],
		]);

		$eEmail = $this->receive($payload, ['devis' => FALSE])[0];

		[$subject, $text] = new MailUi()->getReply($eEmail);

		$lines = explode("\n", $text);

		foreach($eEmail['cProof'] as $eProof) {
			$this->assertTrue(in_array($eProof['fileName'].' : '.\Lime::getUrl().ProofUi::url($eProof, $this->eStructure), $lines), 'la version texte, remise à l\'expéditeur, donne à chaque fichier importé sa propre ligne : '.$eProof['fileName']);
		}

		$this->assertEquals(1, count(array_filter($lines, fn(string $line) => str_contains($line, 'devis-serre.docx'))), 'et une ligne à part au refus');

	}

	/**
	 * Sans build() ni eraseExpired() : seul compte ici un fichier dont la copie est effacée, ce que dit un
	 * `hash` vide, sans la clôture d'exercice et l'expiration qui y mènent.
	 */
	private function erase(Proof $eProof): void {
		File::model()->whereProof($eProof)->update(['hash' => NULL]);
	}

	private function getCreatedBy(Proof $eProof): ?int {

		$eUser = Proof::model()->select('createdBy')->whereId($eProof)->get()['createdBy'];

		return $eUser->empty() ? NULL : $eUser['id'];

	}

}
?>
