<?php
namespace main;

/**
 * L'envoi de base, celui de la version publique :
 *
 * 1. sans base/mail, la fabrique rend l'envoi de base, et avec lui celui de mail, qui enregistre
 *    l'e-mail ;
 * 2. en dev, rien ne part vers une adresse hors de `MainSetting::$emailDevSendOnly`, et ce qui part
 *    est préfixé et inscrit au journal de `getSent()` ;
 * 3. une copie cachée hors de `$devSendOnly` tombe en dev ;
 * 4. le nom de l'expéditeur ne peut pas ajouter d'adresse au From ;
 * 5. le message remis porte le texte et le HTML en alternative, et les pièces jointes à côté.
 *
 * La remise est remplacée par un double qui la compte : aucun e-mail ne quitte la machine. Le
 * package et `$devSendOnly` sont remis en place par tearDown(). Aucune écriture en base.
 *
 * Lancement : dev/test package=main file=Mail
 */
class MailTest extends \Test {

	const EMAIL = 'zzmailer@example.org';

	private array $listInitial = [];

	private array $devSendOnlyInitial = [];

	public function setUp(): void {
		$this->listInitial = \Package::getList();
		$this->devSendOnlyInitial = MainSetting::$emailDevSendOnly;
	}

	public function tearDown(): void {
		\Package::setList($this->listInitial);
		MainSetting::$emailDevSendOnly = $this->devSendOnlyInitial;
	}

	/**
	 * Un envoi dont la remise se compte au lieu de partir.
	 */
	protected function getSendLib(): MailLib {

		return new class extends MailLib {

			public array $delivered = [];

			protected function deliver(): void {
				$this->delivered[] = [$this->to, $this->subject, self::getMessage($this->bodyText, $this->bodyHtml, $this->attachments), $this->bcc, $this->getFrom()];
			}

		};

	}

	public function testInstanceFollowsTheMailPackage(): void {

		if(\Package::exists('mail')) {
			$this->assertTrue(MailLib::getInstance() instanceof \mail\SendLib, 'avec base/mail, son envoi, qui enregistre l\'e-mail');
		}

		$list = $this->listInitial;
		unset($list['mail']);
		\Package::setList($list);

		$this->assertEquals(MailLib::class, get_class(MailLib::getInstance()), 'sans base/mail, l\'envoi de base');

	}

	public function testDevSendsOnlyToDevSendOnly(): void {

		MainSetting::$emailDevSendOnly = [];

		$sent = count(MailLib::getSent());

		$libSend = $this->getSendLib();
		$libSend
			->setTo(self::EMAIL)
			->setContent('Sujet', 'Corps')
			->send();

		$this->assertEquals([], $libSend->delivered, 'une adresse hors de devSendOnly ne reçoit rien');
		$this->assertEquals($sent, count(MailLib::getSent()), 'et ne s\'inscrit pas au journal');

		MainSetting::$emailDevSendOnly = [self::EMAIL];

		$libSend = $this->getSendLib();
		$libSend
			->setTo(mb_strtoupper(self::EMAIL))
			->setContent('Sujet', 'Corps')
			->send();

		$this->assertEquals(1, count($libSend->delivered), 'une adresse de devSendOnly reçoit, quelle que soit sa casse');
		$this->assertEquals([self::EMAIL, '[dev] Sujet'], array_slice($libSend->delivered[0], 0, 2), 'avec le sujet préfixé');
		$this->assertEquals([['to' => self::EMAIL, 'subject' => '[dev] Sujet']], array_slice(MailLib::getSent(), $sent), 'et s\'inscrit au journal');

	}

	public function testDevDropsBccOutsideDevSendOnly(): void {

		MainSetting::$emailDevSendOnly = [self::EMAIL];

		$libSend = $this->getSendLib();
		$libSend
			->setTo(self::EMAIL)
			->setBcc('zzmailer-bcc@example.org')
			->setContent('Sujet', 'Corps')
			->send();

		$this->assertEquals(NULL, $libSend->delivered[0][3], 'une copie cachée hors de devSendOnly tombe');

		MainSetting::$emailDevSendOnly = [self::EMAIL, 'zzmailer-bcc@example.org'];

		$libSend = $this->getSendLib();
		$libSend
			->setTo(self::EMAIL)
			->setBcc('ZZMAILER-BCC@example.org')
			->setContent('Sujet', 'Corps')
			->send();

		$this->assertEquals('ZZMAILER-BCC@example.org', $libSend->delivered[0][3], 'une copie cachée de devSendOnly part, quelle que soit sa casse');

	}

	public function testFromNameCannotAddAddresses(): void {

		MainSetting::$emailDevSendOnly = [self::EMAIL];

		$this->assertEquals('"Dupont, Martin <x@example.org>" <zzmailer-from@example.org>', $this->getFrom('Dupont, Martin <x@example.org>'), 'un nom ASCII passe entre guillemets, virgule et chevrons compris');
		$this->assertEquals('"Le \\"Pre\\" \\\\ bas" <zzmailer-from@example.org>', $this->getFrom('Le "Pre" \\ bas'), 'ses guillemets et ses barres obliques échappés');
		$this->assertEquals(mb_encode_mimeheader('Pré, Dupont').' <zzmailer-from@example.org>', $this->getFrom('Pré, Dupont'), 'un nom hors ASCII est encodé, sa virgule avec lui');

	}

	/**
	 * L'en-tête From remis pour un nom d'expéditeur.
	 */
	protected function getFrom(string $name): string {

		$libSend = $this->getSendLib();
		$libSend
			->setTo(self::EMAIL)
			->setFromEmail('zzmailer-from@example.org')
			->setFromName($name)
			->setContent('Sujet', 'Corps')
			->send();

		return $libSend->delivered[0][4];

	}

	public function testMessageCarriesBodiesAndAttachments(): void {

		MainSetting::$emailDevSendOnly = [self::EMAIL];

		$libSend = $this->getSendLib();
		$libSend
			->setTo(self::EMAIL)
			->setContent('Sujet', 'Corps texte', '<p>Corps HTML</p>')
			->send();

		[$contentType, $body] = $libSend->delivered[0][2];

		$this->assertTrue(str_starts_with($contentType, 'multipart/alternative;'), 'sans pièce jointe, le texte et le HTML en alternative');
		$this->assertTrue(str_contains($body, chunk_split(base64_encode('Corps texte'))), 'le texte');
		$this->assertTrue(str_contains($body, chunk_split(base64_encode('<p>Corps HTML</p>'))), 'le HTML');

		$libSend = $this->getSendLib();
		$libSend
			->setTo(self::EMAIL)
			->setContent('Sujet', 'Corps texte')
			->addAttachment('%PDF', 'Facture été.pdf', 'application/pdf')
			->send();

		[$contentType, $body] = $libSend->delivered[0][2];

		$this->assertTrue(str_starts_with($contentType, 'multipart/mixed;'), 'avec une pièce jointe, un message mixte');
		$this->assertTrue(str_contains($body, 'Content-Type: multipart/alternative;'), 'qui porte l\'alternative');
		$this->assertTrue(str_contains($body, 'filename*=UTF-8\'\'Facture%20%C3%A9t%C3%A9.pdf'), 'et la pièce jointe sous son nom, encodé selon la RFC 2231');
		$this->assertTrue(str_contains($body, chunk_split(base64_encode('%PDF'))), 'avec son contenu');

	}

}
?>
