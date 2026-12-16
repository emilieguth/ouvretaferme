<?php
namespace amap;

/**
 * L'e-mail à la personne que le bureau désigne référent.
 *
 * Ce qui s'y prouve :
 * 1. le panneau à plusieurs producteurs envoie un seul e-mail, à l'adresse de la fiche d'adhérent de la
 *    personne désignée et non à celle de son compte, au nom de l'AMAP et à l'adresse de réponse du
 *    bureau, qui ne nomme que les producteurs ajoutés ;
 * 2. le panneau d'un producteur en envoie un aussi ;
 * 3. une fiche sans adresse n'en reçoit aucun, même quand le compte en a une ;
 * 4. un envoi refusé n'en envoie aucun, ni le retrait d'une désignation (arbitrage du 23/11).
 *
 * Les e-mails se lisent sur ce que la page pose sous `mailsNotified` (`ReferentLib::notifyCreated()`),
 * jamais dans `mail\Email` : en dev, `SendLib` n'écrit aucune ligne pour une adresse hors de
 * `MailSetting::$devSendOnly`, vidé le temps de chaque méthode pour qu'aucun ne parte.
 *
 * Décor : celui de `ReferentCollectionTest`, la première AMAP seule.
 *
 * Lancement : dev/test package=amap file=ReferentMail
 */
class ReferentMailTest extends SubscriptionFixtureTest {

	// L'adresse de la fiche d'adhérent, distincte de celle du compte : l'e-mail doit aller à la fiche.
	private const EMAIL_CUSTOMER = 'zzreferent.fiche@example.org';

	private array $devSendOnly = [];

	public function setUp(): void {

		parent::setUp();

		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testOneMailForSeveralProducers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eProducerMain = $this->link($this->producer);
		$eProducerFirst = $this->link($this->structureFirst);
		$eProducerSecond = $this->link($this->structureSecond);

		$eUserEmployee = $this->getUser($this->userEmployee);

		$eCustomer = $this->customer($eStructureAmap, 'Salarié', $eUserEmployee, self::EMAIL_CUSTOMER);

		$this->designate($eProducerFirst, $eUserEmployee);

		$this->connect(self::USER);

		$data = new \stdClass();

		$this->executePageAction('amap/referent:doCreateCollection', [
			'amap' => $this->amap,
			'user' => $eUserEmployee['id'],
			'producers' => [$eProducerMain['id'], $eProducerFirst['id'], $eProducerSecond['id']]
		], data: $data);

		$mails = $data->mailsNotified ?? [];

		$this->assertEquals(
			[[$eCustomer['email'], $eStructureAmap['legalEmail']]],
			array_map(fn(array $mail) => [$mail[0], $mail[2]], $mails),
			'un seul e-mail pour trois producteurs cochés, à l\'adresse de la fiche d\'adhérent, et la réponse va au bureau'
		);

		if($this->assertDecorPresent(count($mails) === 1, 'un e-mail remis') === FALSE) {
			return;
		}

		[, $text] = $mails[0][1];

		$this->assertEquals(
			[TRUE, TRUE, FALSE],
			[
				str_contains($text, $this->getStructure($this->producer)['name']),
				str_contains($text, $this->getStructure($this->structureSecond)['name']),
				str_contains($text, $this->getStructure($this->structureFirst)['name'])
			],
			'l\'e-mail nomme les deux producteurs ajoutés, et pas celui que la personne suivait déjà'
		);

	}

	public function testOneMailForOneProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eProducerFirst = $this->link($this->structureFirst);

		$eUserEmployee = $this->getUser($this->userEmployee);

		$eCustomer = $this->customer($eStructureAmap, 'Salarié', $eUserEmployee, self::EMAIL_CUSTOMER);

		$this->connect(self::USER);

		$data = new \stdClass();

		$action = $this->executePageAction('amap/referent:doCreate', [
			'producer' => $eProducerFirst['id'],
			'user' => $eUserEmployee['id']
		], data: $data);

		$this->assertEquals(
			[\ReloadAction::class, [[$eCustomer['email'], $eStructureAmap['legalEmail']]]],
			[$action === NULL ? NULL : $action::class, array_map(fn(array $mail) => [$mail[0], $mail[2]], $data->mailsNotified ?? [])],
			'le panneau d\'un producteur désigne et envoie un e-mail à la personne'
		);

	}

	public function testNoMailWithoutCustomerEmail(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eProducerFirst = $this->link($this->structureFirst);

		$eUserEmployee = $this->getUser($this->userEmployee);

		$this->customer($eStructureAmap, 'Salarié', $eUserEmployee);

		$this->connect(self::USER);

		$data = new \stdClass();

		$this->executePageAction('amap/referent:doCreate', [
			'producer' => $eProducerFirst['id'],
			'user' => $eUserEmployee['id']
		], data: $data);

		$this->assertEquals(
			[TRUE, [], TRUE],
			[
				$eUserEmployee['email'] !== NULL,
				$data->mailsNotified ?? NULL,
				Referent::model()->whereProducer($eProducerFirst)->whereUser($eUserEmployee)->exists()
			],
			'une fiche sans adresse ne reçoit rien, même quand le compte en a une, et la désignation est faite'
		);

	}

	public function testNoMailWhenRefusedOrRemoved(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eProducerFirst = $this->link($this->structureFirst);

		$eUserEmployee = $this->getUser($this->userEmployee);

		$this->customer($eStructureAmap, 'Salarié', $eUserEmployee);

		$eReferent = $this->designate($eProducerFirst, $eUserEmployee);

		$this->connect(self::USER);

		$dataRefused = new \stdClass();
		$dataDeleted = new \stdClass();

		$this->executePageAction('amap/referent:doCreateCollection', [
			'amap' => $this->amap,
			'user' => $eUserEmployee['id'],
			'producers' => [$eProducerFirst['id']]
		], data: $dataRefused);

		$this->executePageAction('amap/referent:doDelete', ['id' => $eReferent['id']], data: $dataDeleted);

		$this->assertEquals(
			[FALSE, FALSE, FALSE],
			[
				property_exists($dataRefused, 'mailsNotified'),
				property_exists($dataDeleted, 'mailsNotified'),
				Referent::model()->whereId($eReferent['id'])->exists()
			],
			'un envoi refusé et un retrait n\'envoient aucun e-mail, et le retrait a bien eu lieu'
		);

	}

	private function designate(Producer $eProducer, \user\User $eUser): Referent {

		$eReferent = new Referent(['producer' => $eProducer, 'user' => $eUser]);

		// Sans `build()` ni la route : la désignation d'avant n'est qu'un décor, et ne doit pas envoyer d'e-mail.
		ReferentLib::create($eReferent);

		return $eReferent;

	}

}
?>
