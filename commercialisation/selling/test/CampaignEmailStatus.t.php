<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Compter sur une campagne l'état que prennent ses e-mails.
 *
 * `base/mail` reçoit les états du fournisseur, met à jour le contact, puis compte sur la campagne
 * par `CampaignLib::updateEmailStatus()`. Le compteur ne se lit nulle part ailleurs que sur l'écran
 * des campagnes : un appel qui ne part plus le laisse à zéro sans rien signaler.
 *
 * Ce qui s'y prouve :
 *
 * 1. chaque état compté incrémente la colonne qui le porte, et elle seule ;
 * 2. les trois erreurs d'adresse (`ERROR_BOUNCE`, `ERROR_BLOCKED`, `ERROR_INVALID`) se comptent
 *    ensemble sous `failed` ;
 * 3. les états d'attente et la panne du fournisseur ne comptent rien.
 *
 * Tout se joue en transaction annulée par tearDown(), la base de dev étant partagée.
 *
 * Lancement : dev/test package=selling file=CampaignEmailStatus
 */
class CampaignEmailStatusTest extends \Test {

	use \structure\StructureConnectionFixture;

	/** La structure de référence, F1 du décor, dont ce fichier n'exige que d'exister. */
	const STRUCTURE = \structure\FixtureLib::F1;

	const COUNTERS = ['sent', 'delivered', 'opened', 'failed', 'spam'];

	protected \structure\Structure $eStructure;

	/** Ce qui manque au décor, gardé plutôt que levé : voir `assertStructure()`. */
	protected ?string $missing = NULL;

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			$this->missing = 'la structure de référence #'.self::STRUCTURE.' est introuvable : sème le décor par structure/configure/fixtureAi write=1, aucune méthode de ce fichier ne peut être jouée';
		}

	}

	/**
	 * Le décor manquant se rend en échec nommé, méthode par méthode : une exception levée dans
	 * `init()` interrompt le fichier avant sa première ligne `Passed`, et ce qui compte les échecs lit
	 * alors un fichier muet comme un fichier vert.
	 */
	protected function assertStructure(): bool {

		if($this->missing !== NULL) {
			return $this->assertFail($this->missing);
		}

		return TRUE;

	}

	public function setUp(): void {

		Campaign::model()->beginTransaction();

		if($this->missing === NULL) {
			$this->openStructure($this->eStructure);
		}

	}

	public function tearDown(): void {
		Campaign::model()->rollBack();
	}

	protected function createCampaign(): Campaign {

		// Monté sans build() : la campagne n'est qu'un support de compteurs, et build() vérifierait un
		// contenu d'éditeur et une date de programmation que ce test ne lit pas.
		$eCampaign = new Campaign([
			'structure' => $this->eStructure,
			'to' => [],
			'subject' => 'Campagne de test',
			'content' => '<p>Test</p>',
			'scheduledAt' => \Clock::datetime()
		]);

		CampaignLib::create($eCampaign);

		return $eCampaign;

	}

	protected function createEmail(Campaign $eCampaign): \mail\Email {

		$email = 'campagne-'.uniqid().'@example.org';

		// Monté sans build() : le contact se crée d'ordinaire au premier envoi, sans formulaire.
		$eContact = new \mail\Contact([
			'structure' => $this->eStructure,
			'email' => $email
		]);

		\mail\ContactLib::create($eContact);

		// Monté sans build() : un e-mail s'écrit d'ordinaire par SendLib, qui l'envoie aussitôt.
		$eEmail = new \mail\Email([
			'structure' => $this->eStructure,
			'campaign' => $eCampaign,
			'contact' => $eContact,
			'subject' => 'Campagne de test',
			'fromEmail' => 'expediteur@example.org',
			'fromName' => 'Test',
			'to' => $email,
			'hasAttachment' => FALSE
		]);

		\mail\EmailLib::create($eEmail);

		return $eEmail;

	}

	protected function getCounters(Campaign $eCampaign): array {

		$eCampaignRead = Campaign::model()
			->select(self::COUNTERS)
			->whereId($eCampaign)
			->get();

		return $eCampaignRead->extracts(self::COUNTERS);

	}

	protected function playStatus(\mail\Email $eEmail, string $status): void {

		$eEmail['status'] = $status;

		\mail\ContactLib::updateEmailStatus($eEmail);

	}

	public function testEachStatusCountsOnItsColumn(): void {

		if($this->assertStructure() === FALSE) {
			return;
		}

		$statuses = [
			\mail\Email::SENT => 'sent',
			\mail\Email::DELIVERED => 'delivered',
			\mail\Email::OPENED => 'opened',
			\mail\Email::ERROR_SPAM => 'spam',
			\mail\Email::ERROR_BOUNCE => 'failed',
			\mail\Email::ERROR_BLOCKED => 'failed',
			\mail\Email::ERROR_INVALID => 'failed'
		];

		foreach($statuses as $status => $property) {

			$eCampaign = $this->createCampaign();
			$eEmail = $this->createEmail($eCampaign);

			$this->playStatus($eEmail, $status);

			$expected = array_fill_keys(self::COUNTERS, 0);
			$expected[$property] = 1;

			$this->assertEquals($expected, $this->getCounters($eCampaign), $status.' se compte sous '.$property.', et nulle part ailleurs');

		}

	}

	public function testStatusesAddUp(): void {

		if($this->assertStructure() === FALSE) {
			return;
		}

		$eCampaign = $this->createCampaign();

		$eEmailFirst = $this->createEmail($eCampaign);
		$eEmailSecond = $this->createEmail($eCampaign);

		$this->playStatus($eEmailFirst, \mail\Email::SENT);
		$this->playStatus($eEmailFirst, \mail\Email::DELIVERED);
		$this->playStatus($eEmailFirst, \mail\Email::OPENED);
		$this->playStatus($eEmailSecond, \mail\Email::SENT);
		$this->playStatus($eEmailSecond, \mail\Email::ERROR_BOUNCE);

		$this->assertEquals([
			'sent' => 2,
			'delivered' => 1,
			'opened' => 1,
			'failed' => 1,
			'spam' => 0
		], $this->getCounters($eCampaign));

	}

	public function testUncountedStatusesChangeNothing(): void {

		if($this->assertStructure() === FALSE) {
			return;
		}

		$eCampaign = $this->createCampaign();
		$eEmail = $this->createEmail($eCampaign);

		$this->playStatus($eEmail, \mail\Email::WAITING);
		$this->playStatus($eEmail, \mail\Email::SENDING);
		$this->playStatus($eEmail, \mail\Email::ERROR_PROVIDER);

		$this->assertEquals(array_fill_keys(self::COUNTERS, 0), $this->getCounters($eCampaign));

	}

}
?>
