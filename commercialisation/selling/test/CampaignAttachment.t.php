<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * La pièce jointe d'une campagne (chantier campagne-pieces-jointes, lot L1).
 *
 * Ce qui s'y prouve :
 *
 * 1. l'étape `owned` accepte une pièce téléversée par la structure de la campagne, ou pas de pièce,
 *    et refuse la pièce d'une autre structure, une pièce non téléversée de la même structure, celle
 *    d'une facture, une pièce sans structure et un id qui n'existe pas ;
 * 2. une campagne créée avec une pièce qu'une autre cite reçoit une copie, et une campagne qui garde
 *    la sienne ne la duplique pas ; `attachmentName` suit la pièce, et s'efface avec elle ;
 * 3. le téléversement refuse un fichier trop lourd pour PHP, en disant son poids, et un fichier que
 *    PHP n'a pas reçu par téléversement.
 *
 * Tout se joue en transaction annulée par tearDown(), la base de dev étant partagée.
 *
 * Lancement : dev/test package=selling file=CampaignAttachment
 */
class CampaignAttachmentTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const STRUCTURE = \structure\FixtureLib::F1;
	const STRUCTURE_OTHER = \structure\FixtureLib::F2;

	protected \structure\Structure $eStructure;
	protected \structure\Structure $eStructureOther;

	public function init(): void {

		$this->eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		$this->eStructureOther = \structure\StructureLib::getById(self::STRUCTURE_OTHER);

		if($this->eStructure->empty() or $this->eStructureOther->empty()) {
			throw new \Exception('Structures du décor #'.self::STRUCTURE.' et #'.self::STRUCTURE_OTHER.' introuvables : jouer structure/configure/fixtureAi');
		}

	}

	public function setUp(): void {

		parent::setUp();

		$this->openStructure($this->eStructure);

	}

	protected function getTransactionModel(): \ModuleModel {
		return Campaign::model();
	}

	public function testOwned(): void {

		$this->assertTrue($this->buildAttachment(''));
		$this->assertTrue($this->buildAttachment($this->createAttachment($this->eStructure, upload: TRUE)['id']));

		$this->assertFalse($this->buildAttachment($this->inStructure($this->eStructureOther, fn() => $this->createAttachment($this->eStructureOther, upload: TRUE))['id']), 'pièce d\'une autre structure');
		$this->assertFalse($this->buildAttachment($this->createAttachment($this->eStructure, upload: FALSE)['id']), 'pièce d\'une facture de la même structure');
		$this->assertFalse($this->buildAttachment($this->createAttachment(new \structure\Structure(), upload: TRUE)['id']), 'pièce sans structure');

		$idMissing = (int)\mail\Attachment::model()->getValue(new \Sql('MAX(id)', 'int')) + 1000;
		$this->assertFalse($this->buildAttachment($idMissing), 'pièce qui n\'existe pas');

	}

	public function testDuplicate(): void {

		$eAttachment = $this->createAttachment($this->eStructure, upload: TRUE);

		$eCampaign = $this->createCampaign($eAttachment);

		$this->assertEquals($eAttachment['id'], $eCampaign['attachment']['id']);
		$this->assertEquals('Programme.pdf', $eCampaign['attachmentName']);

		$eCampaignCopy = $this->createCampaign($eAttachment);

		$this->assertDiffer($eAttachment['id'], $eCampaignCopy['attachment']['id']);
		$this->assertEquals('Programme.pdf', $eCampaignCopy['attachmentName']);

		$eAttachmentCopy = \mail\Attachment::model()
			->select(['structure', 'name', 'type', 'content', 'upload'])
			->whereId($eCampaignCopy['attachment']['id'])
			->get();

		$this->assertEquals(self::STRUCTURE, $eAttachmentCopy['structure']['id']);
		$this->assertEquals('Contenu de Programme.pdf', $eAttachmentCopy['content']);
		$this->assertTrue($eAttachmentCopy['upload']);

		CampaignLib::update($eCampaign, ['attachment']);

		$this->assertEquals($eAttachment['id'], $eCampaign['attachment']['id']);

		$eCampaign['attachment'] = new \mail\Attachment();

		CampaignLib::update($eCampaign, ['attachment']);

		$eCampaignRead = Campaign::model()
			->select(['attachment', 'attachmentName'])
			->whereId($eCampaign['id'])
			->get();

		$this->assertTrue($eCampaignRead['attachment']->empty());
		$this->assertEquals(NULL, $eCampaignRead['attachmentName']);

	}

	public function testUploadRefused(): void {

		$_SERVER['CONTENT_LENGTH'] = '31457280';

		$fw = new \FailWatch();

		$eAttachment = CampaignLib::createAttachment($this->eStructure, [
			'name' => 'Lourd.pdf',
			'tmp_name' => '',
			'size' => 0,
			'error' => UPLOAD_ERR_INI_SIZE
		]);

		$this->assertTrue($eAttachment->empty());
		$this->assertTrue($fw->has('Campaign::attachment.size'));

		$fw = new \FailWatch();

		$file = tempnam(sys_get_temp_dir(), 'campaign');
		file_put_contents($file, '%PDF-1.4');

		$eAttachment = CampaignLib::createAttachment($this->eStructure, [
			'name' => 'Local.pdf',
			'tmp_name' => $file,
			'size' => 8,
			'error' => UPLOAD_ERR_OK
		]);

		unlink($file);

		$this->assertTrue($eAttachment->empty());
		$this->assertTrue($fw->has('Campaign::attachment.check'), 'un fichier de la machine, qui n\'a pas été téléversé');

		unset($_SERVER['CONTENT_LENGTH']);

	}

	protected function buildAttachment(int|string $id): bool {

		$eCampaign = new Campaign([
			'structure' => $this->eStructure
		]);

		$fw = new \FailWatch();

		$eCampaign->build(['attachment'], ['attachment' => (string)$id]);

		return $fw->ok();

	}

	protected function createAttachment(\structure\Structure $eStructure, bool $upload): \mail\Attachment {

		// Monté sans build() : `upload` et la structure sont posés par le téléversement, que ce test
		// contourne pour éprouver aussi les pièces qu'il refuse.
		$eAttachment = new \mail\Attachment([
			'structure' => $eStructure,
			'name' => 'Programme.pdf',
			'type' => 'application/pdf',
			'content' => 'Contenu de Programme.pdf',
			'upload' => $upload
		]);

		\mail\AttachmentLib::create($eAttachment);

		return $eAttachment;

	}

	protected function createCampaign(\mail\Attachment $eAttachment): Campaign {

		// Monté sans build() : l'étape `owned` s'éprouve dans testOwned(), et build() vérifierait un
		// contenu d'éditeur et une date de programmation que ce test ne lit pas.
		$eCampaign = new Campaign([
			'structure' => $this->eStructure,
			'to' => [],
			'subject' => 'Campagne de test',
			'content' => '<p>Test</p>',
			'scheduledAt' => \Clock::datetime(),
			'attachment' => new \mail\Attachment(['id' => $eAttachment['id']])
		]);

		CampaignLib::create($eCampaign);

		return $eCampaign;

	}

}
?>
