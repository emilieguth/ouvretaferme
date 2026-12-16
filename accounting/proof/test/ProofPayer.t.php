<?php
namespace proof;

/**
 * « Payé par » (Proof::payer, décidé le 2026-10-31) : la réponse que l'associé déposant donnait au dépôt. Le
 * dépôt ne pose plus la question depuis le 2026-12-12 (la saisie des écritures la pose, une fois la nature
 * connue) ; une réponse déjà donnée se lit et se change sur la fiche, d'une valeur à l'autre, tant que le
 * justificatif n'est pas rattaché, et seulement si le déposant est relié à un tiers qui porte un compte
 * courant d'associé et un seul.
 *
 * Lancement : dev/test package=proof file=ProofPayer
 */
class ProofPayerTest extends ProofFixtureTest {

	const CLASS_ASSOCIATE = \account\AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS.'901';

	public function testTheDepositNoLongerTakesTheAnswer(): void {

		$this->connectAsAssociate();

		foreach(['deposit', 'api', NULL] as $origin) {
			$this->assertFalse(in_array('payer', ProofLib::getPropertiesCreate($origin), TRUE), 'aucun dépôt ne prend la réponse ('.($origin ?? 'comptabilité').')');
		}

		// Le panneau d'avant la poste encore : elle est ignorée
		$eProof = new Proof();
		$eProof->build(ProofLib::getPropertiesCreate('deposit'), ['fileName' => 'ticket.pdf', 'payer' => Proof::DEPOSITOR]);
		ProofLib::create($eProof, $this->buildFile());

		$this->assertEquals(NULL, ProofLib::getById($eProof['id'], ['payer'])['payer'], 'le justificatif déposé n\'a pas de réponse');

	}

	public function testAnOutsiderCannotAnswer(): void {

		$this->connectAs(\structure\Role::DENIED);

		$fw = new \FailWatch();
		$eProof = new Proof();
		$eProof->build(['payer'], ['payer' => Proof::DEPOSITOR]);

		$this->assertTrue($fw->has('Proof::payer.depositor'), 'un déposant qui n\'est pas associé ne répond pas');

	}

	public function testTheAnswerDoesNotGoBackToEmpty(): void {

		$this->connectAsAssociate();

		$eProof = $this->depositAnswered(Proof::DEPOSITOR);

		foreach([[['payer' => ''], 'vide'], [[], 'absente']] as [$input, $case]) {

			$fw = new \FailWatch();
			$eProof->build(['payer'], $input);

			$this->assertTrue($fw->has('Proof::payer.required'), 'sur la fiche, une réponse '.$case.' est refusée');

		}

		$this->assertEquals(Proof::DEPOSITOR, ProofLib::getById($eProof['id'], ['payer'])['payer'], 'et la réponse donnée reste');

	}

	public function testTheAnswerChangesOnTheRecord(): void {

		$this->connectAsAssociate();

		$eProof = $this->depositAnswered(Proof::DEPOSITOR);

		$this->assertTrue($eProof->acceptPayer(), 'libre, la réponse se change');

		$fw = new \FailWatch();
		$eProof->build(['payer'], ['payer' => Proof::STRUCTURE]);

		$this->assertTrue($fw->ok(), 'l\'autre réponse passe');

		ProofLib::update($eProof, ['payer']);

		$this->assertEquals(Proof::STRUCTURE, ProofLib::getById($eProof['id'], ['payer'])['payer'], 'elle remplace la première');

	}

	public function testAnotherDepositorIsNotAskedAboutTheAssociateProof(): void {

		$eUser = $this->connectAsAssociate();

		$eProof = $this->depositAnswered(Proof::STRUCTURE);

		// Sans build() : l'auteur d'un dépôt n'est pas une saisie, le cadriciel le pose à la création.
		Proof::model()->update($eProof, ['createdBy' => new \user\User(['id' => self::USER])]);

		$eProof = $this->reload($eProof);
		ProofLib::fillAssociate($eProof);

		$this->assertFalse($eProof->acceptPayer(), 'déposé par un autre que l\'associé, la réponse ne se change pas');

		$fw = new \FailWatch();
		$eProof->build(['payer'], ['payer' => Proof::DEPOSITOR]);

		$this->assertTrue($fw->has('Proof::payer.depositor'), 'même à l\'associé connecté, la réponse est refusée');

		$this->assertEquals($eUser['id'], \user\ConnectionLib::getOnline()['id'], 'contrôle du décor : l\'associé est connecté');

	}

	public function testTheAnswerClosesOnceAttached(): void {

		$this->connectAsAssociate();

		$eProof = $this->depositAnswered(Proof::DEPOSITOR);

		$this->attachOperation($eProof, $this->createOperationGroup(42.0, 'Achat payé par un associé'))->validate();

		$eProof = $this->reload($eProof);
		ProofLib::fillAssociate($eProof);

		$this->assertFalse($eProof->acceptPayer(), 'rattaché, le justificatif garde sa réponse');

	}

	public function testTheAnswerClosesInTheTrash(): void {

		$this->connectAsAssociate();

		$eProof = $this->depositAnswered(Proof::DEPOSITOR);

		ProofLib::delete($eProof);

		$eProof = $this->reload($eProof);
		ProofLib::fillAssociate($eProof);

		$this->assertEquals(Proof::DELETED, $eProof['status'], 'contrôle du décor : le justificatif est à la corbeille');
		$this->assertFalse($eProof->acceptPayer(), 'à la corbeille, le justificatif garde sa réponse');

	}

	public function testAGivenBackFileKeepsItsAnswer(): void {

		$this->connectAsAssociate();

		$content = self::getPdf();

		$eProofFirst = $this->depositAnswered(Proof::STRUCTURE, $content);

		// Sans build() ni eraseExpired() : seul compte ici un fichier dont la copie est effacée, ce que
		// dit un `hash` vide, sans la clôture d'exercice et l'expiration qui y mènent.
		File::model()->whereProof($eProofFirst)->update(['hash' => NULL]);

		$eProof = new Proof();
		$eProof->build(ProofLib::getPropertiesCreate('deposit'), ['fileName' => 'ticket.pdf']);
		ProofLib::create($eProof, $this->buildFile($content));

		$this->assertTrue($eProof['givenBack'], 'contrôle du décor : le fichier est rendu à son justificatif');
		$this->assertEquals(Proof::STRUCTURE, ProofLib::getById($eProofFirst['id'], ['payer'])['payer'], 'le justificatif rendu garde la réponse de son ancien dépôt');

	}

	/**
	 * Un membre réel de l'équipe, relié à un tiers qui porte un compte courant d'associé. Le cache des
	 * membres lui donne le dépôt sans accès à la comptabilité.
	 */
	private function connectAsAssociate(): \user\User {

		$cUser = \structure\MemberLib::getUsersActiveByStructure(\structure\Structure::getConnected());

		$this->assertTrue($cUser->notEmpty(), 'contrôle du décor : la structure a une équipe');

		$eUser = $cUser->first();

		$this->connectAs(\structure\Role::DENIED);
		\user\ConnectionLib::setOnline($eUser);

		$eThirdParty = new \thirdParty\ThirdParty();
		$eThirdParty->build(['name', 'user'], ['name' => 'TEST associé déposant', 'user' => $eUser['id']]);

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		// Sans build() : le compte posé ici éprouve la condition du dépôt, pas la saisie d'un compte du plan.
		$eAccount = new \account\Account([
			'financialYear' => $this->getFinancialYear(),
			'class' => self::CLASS_ASSOCIATE,
			'thirdParty' => $eThirdParty,
			'description' => 'TEST compte courant',
			'custom' => TRUE,
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
			'createdBy' => $eUser,
		]);

		\account\Account::model()->insert($eAccount);

		$this->assertTrue(\thirdParty\ThirdPartyLib::getAssociateByUser($eUser)->notEmpty(), 'contrôle du décor : le membre est un associé');

		return $eUser;

	}

	/**
	 * Un justificatif déposé par l'associé connecté qui porte une réponse, tel qu'un dépôt d'avant le
	 * 2026-12-12 l'a laissé, chargé comme la fiche le charge.
	 */
	private function depositAnswered(string $payer, ?string $content = NULL): Proof {

		$eProof = new Proof();
		$eProof->build(ProofLib::getPropertiesCreate('deposit'), ['fileName' => 'ticket.pdf']);
		ProofLib::create($eProof, $this->buildFile($content));

		// Sans build() : la réponse vient d'un dépôt que plus aucun écran ne fait
		Proof::model()->update($eProof, ['payer' => $payer]);

		$eProof = $this->reload($eProof);
		ProofLib::fillAssociate($eProof);

		return $eProof;

	}

	private function buildFile(?string $content = NULL): File {

		$eFile = new File();
		$eFile->build(['content'], ['content' => $content ?? self::getPdf()]);

		return $eFile;

	}

}
?>
