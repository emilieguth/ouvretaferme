<?php
namespace proof;

/**
 * La réception d'un e-mail à l'adresse de dépôt (E-3 à E-6) : la pièce jointe devient un justificatif
 * qui garde l'e-mail d'origine, le texte d'un e-mail sans pièce jointe devient un PDF, un rejeu de
 * Brevo n'ajoute rien, un code inconnu ne mène nulle part.
 *
 * Le PDF du texte passe par le générateur du produit (node et Puppeteer), qui doit répondre en dev.
 *
 * Lancement : dev/test package=proof file=EmailReceive
 */
class EmailReceiveTest extends EmailFixtureTest {

	public function testAnAttachmentBecomesAProof(): void {

		$payload = $this->getPayload('email-attachment');

		$emails = $this->receive($payload);

		$this->assertEquals(1, count($emails), 'un e-mail traité');

		$eEmail = $emails[0];

		$this->assertEquals(NULL, $eEmail['reason'], 'importé');
		$this->assertEquals(1, $eEmail['cProof']->count(), 'un justificatif');
		$this->assertEquals([], $eEmail['refusals'], 'aucun refus');

		$eProof = ProofLib::getById($eEmail['cProof']->first()['id']);

		$this->assertEquals($eEmail['id'], $eProof['email']['id'], 'le justificatif garde l\'e-mail qui l\'apporte (E-6)');
		$this->assertEquals(\Normalizer::normalize('Facture électricité octobre.pdf', \Normalizer::FORM_C), $eProof['fileName'], 'le nom est décodé et recomposé en NFC');
		$this->assertTrue(\Normalizer::isNormalized($eProof['fileName'], \Normalizer::FORM_C), 'aucun accent décomposé ne reste');

		$eEmailSaved = EmailLib::getById($eEmail['id']);

		$this->assertEquals(
			['Camille Exemple', 'camille@example.org', 'Facture électricité octobre', self::NOW],
			[$eEmailSaved['fromName'], $eEmailSaved['fromEmail'], $eEmailSaved['subject'], $eEmailSaved['createdAt']],
			'l\'expéditeur, l\'objet et la date de réception sont gardés'
		);

		$this->assertEquals(['camille@example.org', FALSE], [$eEmail['to'], $eEmail['isReader']], 'un expéditeur inconnu de la structure reçoit sa réponse, sans lien vers les fiches (E-7b, R-2)');

	}

	public function testAReplayAddsNothing(): void {

		$payload = $this->getPayload('email-attachment');

		$this->receive($payload);

		$emails = $this->countEmails();
		$proofs = $this->countProofs();

		$this->assertEquals([], $this->receive($payload), 'Brevo rejoue l\'appel : rien n\'est traité, aucune réponse ne repart');
		$this->assertEquals([$emails, $proofs], [$this->countEmails(), $this->countProofs()], 'ni e-mail ni justificatif de plus');

	}

	public function testAnUnknownCodeLeadsNowhere(): void {

		$emails = $this->countEmails();

		$payload = $this->getPayload('email-attachment', ['Recipients' => ['exemple-zzzzzzzz@'.ProofSetting::EMAIL_DOMAIN]]);

		$this->assertEquals([], $this->receive($payload), 'un code inconnu : rien, et pas de réponse (E-7c)');
		$this->assertEquals($emails, $this->countEmails(), 'rien n\'est écrit');

	}

	public function testTheCodeAloneFindsTheStructure(): void {

		$payload = $this->getPayload('email-attachment', ['Recipients' => ['Autre-Nom-'.mb_strtoupper($this->eProofAddress['code']).'@'.mb_strtoupper(ProofSetting::EMAIL_DOMAIN)]]);

		$this->assertEquals(1, count($this->receive($payload)), 'la partie lisible et la casse ne comptent pas, seul le code désigne la structure (E-1b)');

	}

	public function testAnInlineImageIsNotAProof(): void {

		$payload = $this->getPayload('email-attachment', [
			'RawHtmlBody' => '<p>Voici la facture.</p><img src="cid:logo@example.org">',
			'Attachments' => [
				$this->getAttachment('logo.png', 'image/png', 'logo', contentId: '<logo@example.org>'),
				$this->getAttachment('facture.pdf', 'application/pdf', 'facture'),
			],
		]);

		$eEmail = $this->receive($payload, ['logo' => FALSE])[0];

		$this->assertEquals([1, 1], [$eEmail['files'], $eEmail['cProof']->count()], 'le logo collé dans le texte n\'est ni téléchargé ni compté (E-3)');

	}

	public function testATextBecomesAPdf(): void {

		$eEmail = $this->receive($this->getPayload('email-text'))[0];

		$this->assertTrue($eEmail['text'], 'un e-mail sans pièce jointe : son texte est importé (E-4)');
		$this->assertEquals(1, $eEmail['cProof']->count(), 'en un justificatif');

		$eProof = ProofLib::getById($eEmail['cProof']->first()['id']);

		$this->assertEquals([Proof::PDF, 'abonnement-telephone.pdf'], [$eProof['type'], $eProof['fileName']], 'un PDF nommé d\'après l\'objet');
		$this->assertEquals($eEmail['id'], $eProof['email']['id'], 'qui garde son e-mail');

		$text = $this->getPdfText($eProof);

		$this->assertEquals([TRUE, FALSE], [str_contains($text, '19,99 €'), str_contains($text, 'Mot de passe')], 'le PDF porte le texte de l\'e-mail');

	}

	public function testTheSenderHtmlCannotLeaveThePage(): void {

		// La page de connexion du site, que le générateur imprimerait s'il suivait la redirection
		$html = '<html><head><meta http-equiv="refresh" content="0;url='.\Lime::getUrl().'/user/log:form"></head><body><p>Votre commande n°48213</p><meta http-equiv="refresh" content="0;url='.\Lime::getUrl().'/user/log:form"></body></html>';

		$eEmail = $this->receive($this->getPayload('email-text', ['RawHtmlBody' => $html]))[0];

		$text = $this->getPdfText($eEmail['cProof']->first());

		$this->assertEquals([TRUE, FALSE], [str_contains($text, 'Votre commande n°48213'), str_contains($text, 'Mot de passe')], 'le PDF porte le texte de l\'e-mail, pas la page vers laquelle il redirige');

		// Le même `meta`, caché dans un contenu étranger qui se lit autrement une fois le HTML reparsé
		$html = '<p>Votre commande n°48214</p><math><mtext><table><mglyph><style><meta http-equiv="refresh" content="0;url='.\Lime::getUrl().'/user/log:form">';

		$eEmail = $this->receive($this->getPayload('email-text', ['RawHtmlBody' => $html]))[0];

		$text = $this->getPdfText($eEmail['cProof']->first());

		$this->assertEquals([TRUE, FALSE], [str_contains($text, 'Votre commande n°48214'), str_contains($text, 'Mot de passe')], 'ni quand le HTML change de lecture au reparsage');

	}

	public function testTwoAddressesOfTheSameStructureCountOnce(): void {

		// Les 48 h où l'ancienne et la nouvelle adresse marchent toutes les deux (E-1c)
		$this->setClock('2027-10-26 10:00:00');

		$cProofAddress = \company\ProofAddressLib::getValid($this->getStructureFull());

		$this->assertEquals(2, $cProofAddress->count(), 'contrôle du décor : deux adresses');

		$recipients = [];

		foreach($cProofAddress as $eProofAddress) {
			$recipients[] = $eProofAddress->getEmail();
		}

		$payload = $this->getPayload('email-attachment', ['Recipients' => $recipients]);

		$this->assertEquals(1, count($this->receive($payload)), 'envoyé aux deux, il n\'est importé qu\'une fois');

	}

	/**
	 * Le texte du PDF d'un justificatif. Le générateur imprime ce que la page lui rend, refus de signature
	 * ou page vers laquelle elle redirige compris : seul ce texte dit qu'il porte bien l'e-mail.
	 */
	private function getPdfText(Proof $eProof): string {

		$file = tempnam('/tmp', 'proof-email-').'.pdf';
		file_put_contents($file, FileLib::getContent(FileLib::getByProof($eProof)->first()));

		$text = (string)shell_exec('gs -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=txtwrite -sOutputFile=- '.escapeshellarg($file).' 2>/dev/null');
		unlink($file);

		return $text;

	}

}
?>
