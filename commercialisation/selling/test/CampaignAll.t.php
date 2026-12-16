<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Une campagne envoyée à tous les contacts (`Campaign::ALL`) part à chaque contact de la structure que l'export retient,
 * sans autre critère.
 *
 * Ce qui s'y prouve :
 * 1. elle retient les contacts consentants ou sans réponse, inscrits ou non à la newsletter, et écarte ceux qui ont
 *    refusé, les contacts désactivés et ceux dont tous les clients sont désactivés ;
 * 2. elle ne retient aucun contact d'une autre structure ;
 * 3. elle compte dans la limite d'envoi de la semaine, comme le choix manuel.
 *
 * Décor : F1 et F2, dont ce fichier n'exige que d'exister. Tout se joue en transaction annulée par tearDown(), la base de
 * dev étant partagée.
 *
 * Lancement : dev/test package=selling file=CampaignAll
 */
class CampaignAllTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const STRUCTURE = \structure\FixtureLib::F1;
	const STRUCTURE_OTHER = \structure\FixtureLib::F2;

	private \Collection $cStructure;

	public function init(): void {

		$this->cStructure = new \Collection([
			self::STRUCTURE => \structure\StructureLib::getById(self::STRUCTURE),
			self::STRUCTURE_OTHER => \structure\StructureLib::getById(self::STRUCTURE_OTHER)
		]);

	}

	protected function getTransactionModel(): \ModuleModel {
		return new \mail\ContactModel();
	}

	public function setUp(): void {

		parent::setUp();

		if($this->cStructure[self::STRUCTURE]->notEmpty()) {
			$this->openStructure($this->cStructure[self::STRUCTURE]);
		}

	}

	private function assertDecor(): bool {

		return (
			$this->assertDecorPresent($this->cStructure[self::STRUCTURE]->notEmpty(), 'la structure #'.self::STRUCTURE.' existe') and
			$this->assertDecorPresent($this->cStructure[self::STRUCTURE_OTHER]->notEmpty(), 'la structure #'.self::STRUCTURE_OTHER.' existe')
		);

	}

	/**
	 * Posé sans build() : le formulaire des contacts ne saisit ni le consentement ni l'état actif, que ce test fait varier.
	 */
	private function createContact(int $structure, string $name, ?bool $optIn, bool $newsletter = FALSE, bool $active = TRUE, ?bool $activeCustomer = NULL): string {

		$email = 'zzcampaignall.'.$name.'.'.uniqid().'@example.org';

		$eContact = new \mail\Contact([
			'structure' => $this->cStructure[$structure],
			'email' => $email,
			'optIn' => $optIn,
			'newsletter' => $newsletter,
			'active' => $active,
			'activeCustomer' => $activeCustomer
		]);

		\mail\Contact::model()->insert($eContact);

		return $email;

	}

	private function getEmails(string $source): array {

		$eCampaign = new Campaign([
			'structure' => $this->cStructure[self::STRUCTURE],
			'source' => $source
		]);

		return CampaignLib::getContacts($eCampaign)->getColumn('email');

	}

	public function testAllContacts(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$consenting = $this->createContact(self::STRUCTURE, 'consenting', TRUE);
		$unanswered = $this->createContact(self::STRUCTURE, 'unanswered', NULL);
		$subscribed = $this->createContact(self::STRUCTURE, 'subscribed', TRUE, newsletter: TRUE);
		$customer = $this->createContact(self::STRUCTURE, 'customer', NULL, activeCustomer: TRUE);
		$refused = $this->createContact(self::STRUCTURE, 'refused', FALSE);
		$inactive = $this->createContact(self::STRUCTURE, 'inactive', TRUE, active: FALSE);
		$customerInactive = $this->createContact(self::STRUCTURE, 'customer-inactive', TRUE, activeCustomer: FALSE);
		$other = $this->inStructure($this->cStructure[self::STRUCTURE_OTHER], fn() => $this->createContact(self::STRUCTURE_OTHER, 'other', TRUE));

		$emails = $this->getEmails(Campaign::ALL);

		foreach([$consenting, $unanswered, $subscribed, $customer] as $email) {
			$this->assertTrue(in_array($email, $emails, TRUE), 'tous les contacts : '.$email.' est retenu');
		}

		foreach([$refused, $inactive, $customerInactive, $other] as $email) {
			$this->assertFalse(in_array($email, $emails, TRUE), 'tous les contacts : '.$email.' est écarté');
		}

		// La newsletter, témoin : elle écarte le contact qui n'y est pas inscrit, que tous les contacts retiennent.
		$emailsNewsletter = $this->getEmails(Campaign::NEWSLETTER);

		$this->assertTrue(in_array($subscribed, $emailsNewsletter, TRUE), 'newsletter : le contact inscrit est retenu');
		$this->assertFalse(in_array($consenting, $emailsNewsletter, TRUE), 'newsletter : le contact non inscrit est écarté');

	}

	public function testLimited(): void {

		$this->assertTrue(Campaign::isLimitedSource(Campaign::ALL), 'tous les contacts : la limite de la semaine s\'applique');
		$this->assertFalse(Campaign::isAmapSource(Campaign::ALL), 'tous les contacts : les destinataires se lisent dans selling');

	}

}
?>
