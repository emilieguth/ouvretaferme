<?php
namespace mail;

/**
 * Les pièces jointes stockées une fois dans `mailAttachment` et citées par leur id dans
 * `mailEmail.attachments` (chantier campagne-pieces-jointes, lot L1).
 *
 * Ce qui s'y prouve :
 *
 * 1. une pièce de campagne envoyée à trois destinataires n'est stockée qu'une fois, et les trois
 *    e-mails citent le même id ;
 * 2. une pièce d'`addAttachment()`, celle d'une facture, se stocke à la structure de l'envoi, sans
 *    `upload` ;
 * 3. `clean()` garde la pièce d'un e-mail en attente, d'une campagne programmée, d'une campagne
 *    partie depuis moins d'une heure, d'une pièce de moins d'une heure et d'une pièce téléversée
 *    depuis moins d'un jour qu'aucune campagne ne cite encore, et supprime les autres ; la
 *    campagne qui citait une pièce supprimée n'en cite plus aucune et garde son nom de fichier.
 *
 * Ce que chaque fournisseur reçoit de la pièce est éprouvé dans son package
 * (`connector/<service>/test/Message.t.php`).
 *
 * Tout se joue en transaction annulée par tearDown(), la base de dev étant partagée. `clean()` lit
 * toute la table : les pièces d'autres sessions qu'il supprime reviennent avec l'annulation.
 *
 * Lancement : dev/test package=mail file=Attachment
 */
class AttachmentTest extends \dev\TransactionTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	protected \structure\Structure $eStructure;

	public function init(): void {

		$this->eStructure = \structure\StructureLib::getById(self::STRUCTURE);

		if($this->eStructure->empty()) {
			throw new \Exception('Structure du décor #'.self::STRUCTURE.' introuvable : jouer structure/configure/fixtureAi');
		}

	}

	protected function getTransactionModel(): \ModuleModel {
		return Email::model();
	}

	public function testCampaignAttachmentIsStoredOnce(): void {

		$eAttachment = $this->createAttachment('Programme.pdf', upload: TRUE);

		$libSend = new AttachmentAiSendLib();
		$ids = [];

		foreach(['un', 'deux', 'trois'] as $recipient) {

			$libSend
				->setStructure($this->eStructure)
				->addStoredAttachment($eAttachment)
				->setTo('piece-jointe-'.$recipient.'-'.uniqid().'@example.org')
				->setContent('Campagne de test', 'Test', '<p>Test</p>')
				->send();

			$ids[] = $libSend->eEmailRecorded['id'];

		}

		$cEmail = Email::model()
			->select(['attachments', 'hasAttachment'])
			->whereId('IN', $ids)
			->getCollection();

		$this->assertEquals(3, $cEmail->count());

		foreach($cEmail as $eEmail) {
			$this->assertEquals([$eAttachment['id']], $eEmail['attachments']);
			$this->assertTrue($eEmail['hasAttachment']);
		}

		$this->assertEquals(1, Attachment::model()
			->whereContent('Contenu de Programme.pdf')
			->count());

	}

	public function testInvoiceAttachmentIsStoredWithTheStructure(): void {

		$libSend = new AttachmentAiSendLib();

		$libSend
			->setStructure($this->eStructure)
			->addAttachment('Contenu de la facture', 'Facture FA1.pdf', 'application/pdf')
			->setTo('piece-jointe-facture-'.uniqid().'@example.org')
			->setContent('Facture de test', 'Test', '<p>Test</p>')
			->send();

		$eEmail = Email::model()
			->select(['attachments', 'hasAttachment'])
			->whereId($libSend->eEmailRecorded['id'])
			->get();

		$this->assertEquals(1, count($eEmail['attachments']));
		$this->assertTrue($eEmail['hasAttachment']);

		$eAttachment = Attachment::model()
			->select(['structure', 'name', 'type', 'content', 'upload'])
			->whereId(first($eEmail['attachments']))
			->get();

		$this->assertEquals(self::STRUCTURE, $eAttachment['structure']['id']);
		$this->assertEquals('Facture FA1.pdf', $eAttachment['name']);
		$this->assertEquals('application/pdf', $eAttachment['type']);
		$this->assertEquals('Contenu de la facture', $eAttachment['content']);
		$this->assertFalse($eAttachment['upload']);

	}

	public function testEmailWithoutAttachment(): void {

		$libSend = new AttachmentAiSendLib();

		$libSend
			->setStructure($this->eStructure)
			->setTo('piece-jointe-aucune-'.uniqid().'@example.org')
			->setContent('Sans pièce', 'Test', '<p>Test</p>')
			->send();

		$eEmail = Email::model()
			->select(['attachments', 'hasAttachment'])
			->whereId($libSend->eEmailRecorded['id'])
			->get();

		$this->assertEquals(NULL, $eEmail['attachments']);
		$this->assertFalse($eEmail['hasAttachment']);

	}

	public function testClean(): void {

		$this->setClock('2026-10-19 12:00:00');

		$old = '2026-10-19 10:00:00';
		$recent = '2026-10-19 11:30:00';

		$eAttachmentWaiting = $this->createAttachment('En attente.pdf', createdAt: $old);
		$eAttachmentSent = $this->createAttachment('Parti.pdf', createdAt: $old);
		$eAttachmentRecent = $this->createAttachment('Neuf.pdf', createdAt: $recent);
		$eAttachmentOrphan = $this->createAttachment('Retiré.pdf', upload: TRUE, createdAt: '2026-10-18 10:00:00');
		$eAttachmentForm = $this->createAttachment('Formulaire ouvert.pdf', upload: TRUE, createdAt: $old);
		$eAttachmentConfirmed = $this->createAttachment('Programmé.pdf', upload: TRUE, createdAt: $old);
		$eAttachmentJustSent = $this->createAttachment('Juste parti.pdf', upload: TRUE, createdAt: $old);
		$eAttachmentCampaignSent = $this->createAttachment('Campagne partie.pdf', upload: TRUE, createdAt: $old);

		$this->createEmail($eAttachmentWaiting, Email::WAITING);
		$this->createEmail($eAttachmentSent, Email::SENT);

		$eCampaignConfirmed = $this->createCampaign($eAttachmentConfirmed, \selling\Campaign::CONFIRMED, NULL);
		$eCampaignJustSent = $this->createCampaign($eAttachmentJustSent, \selling\Campaign::SENT, $recent);
		$eCampaignSent = $this->createCampaign($eAttachmentCampaignSent, \selling\Campaign::SENT, $old);

		AttachmentLib::clean();

		$idsRemaining = Attachment::model()
			->whereId('IN', [
				$eAttachmentWaiting['id'], $eAttachmentSent['id'], $eAttachmentRecent['id'], $eAttachmentOrphan['id'], $eAttachmentForm['id'],
				$eAttachmentConfirmed['id'], $eAttachmentJustSent['id'], $eAttachmentCampaignSent['id']
			])
			->getColumn('id');

		sort($idsRemaining);

		$idsExpected = [$eAttachmentWaiting['id'], $eAttachmentRecent['id'], $eAttachmentForm['id'], $eAttachmentConfirmed['id'], $eAttachmentJustSent['id']];
		sort($idsExpected);

		$this->assertEquals($idsExpected, $idsRemaining);

		$cCampaign = \selling\Campaign::model()
			->select(['id', 'attachment', 'attachmentName'])
			->whereId('IN', [$eCampaignConfirmed['id'], $eCampaignJustSent['id'], $eCampaignSent['id']])
			->getCollection(index: 'id');

		$this->assertEquals($eAttachmentConfirmed['id'], $cCampaign[$eCampaignConfirmed['id']]['attachment']['id']);
		$this->assertEquals($eAttachmentJustSent['id'], $cCampaign[$eCampaignJustSent['id']]['attachment']['id']);
		$this->assertTrue($cCampaign[$eCampaignSent['id']]['attachment']->empty());
		$this->assertEquals('Campagne partie.pdf', $cCampaign[$eCampaignSent['id']]['attachmentName']);

	}

	protected function createAttachment(string $name, bool $upload = FALSE, ?string $createdAt = NULL): Attachment {

		// Monté sans build() : le test fixe `upload` et `createdAt`, que le téléversement pose seul et
		// que le formulaire ne propose pas.
		$eAttachment = new Attachment([
			'structure' => $this->eStructure,
			'name' => $name,
			'type' => 'application/pdf',
			'content' => 'Contenu de '.$name,
			'upload' => $upload
		]);

		if($createdAt !== NULL) {
			$eAttachment['createdAt'] = $createdAt;
		}

		AttachmentLib::create($eAttachment);

		return $eAttachment;

	}

	protected function createEmail(Attachment $eAttachment, string $status): Email {

		// Monté sans build() : un e-mail s'écrit d'ordinaire par SendLib, qui ne laisse pas choisir son état.
		$eEmail = new Email([
			'structure' => $this->eStructure,
			'subject' => 'Pièce jointe de test',
			'fromEmail' => 'expediteur@example.org',
			'fromName' => 'Test',
			'to' => 'piece-jointe-'.uniqid().'@example.org',
			'attachments' => [$eAttachment['id']],
			'hasAttachment' => TRUE,
			'status' => $status
		]);

		EmailLib::create($eEmail);

		return $eEmail;

	}

	protected function createCampaign(Attachment $eAttachment, string $status, ?string $sentAt): \selling\Campaign {

		// Monté sans build() : l'état et la date d'envoi sont ceux que l'envoi pose, et build() refuserait
		// une programmation dans le passé.
		$eCampaign = new \selling\Campaign([
			'structure' => $this->eStructure,
			'to' => [],
			'subject' => 'Campagne de test',
			'content' => '<p>Test</p>',
			'scheduledAt' => \Clock::datetime(),
			'attachment' => $eAttachment,
			'status' => $status,
			'sentAt' => $sentAt
		]);

		\selling\CampaignLib::create($eCampaign);

		return $eCampaign;

	}

}

/**
 * L'envoi sans le fournisseur : `send()` garde en dev les seules adresses de `getDevSendOnly()`, et
 * `deliver()` appellerait Brevo ou Mailjet. L'e-mail est enregistré comme en production.
 */
class AttachmentAiSendLib extends SendLib {

	public Email $eEmailRecorded;

	private static array $devSendOnly = [];

	protected static function getDevSendOnly(): array {
		return self::$devSendOnly;
	}

	public function send(): static {

		self::$devSendOnly = [mb_strtolower($this->to)];

		return parent::send();

	}

	protected function deliver(): void {
		$this->eEmailRecorded = $this->record();
	}

}
?>
