<?php
namespace amap;

/**
 * Une AMAP écrit aux adhérents qu'elle coche dans sa liste (`selling\Campaign::AMAP_SELECTION`,
 * planche 11 des adhérents, lot G).
 *
 * Ce qui s'y prouve :
 * 1. la page d'écriture ne garde que les adhérents cochés qui sont actifs dans cette AMAP et ont une
 *    adresse : une fiche d'une autre structure, un adhérent sorti, une fiche sans adresse ne donnent
 *    rien, et sans fiche cochée la page n'a personne à qui écrire ;
 * 2. la sélection ne lit que les fiches de la structure, même avant de croiser la famille ;
 * 3. la famille est celle de tous les adhérents : un adhérent non coché peut être ajouté, une adresse
 *    hors des adhérents est refusée, et l'envoi sort de la limite de la semaine ;
 * 4. une copie reprend les destinataires de la campagne copiée, bornés aux adhérents actuels ;
 * 5. une structure qui n'est pas une AMAP n'ouvre pas la page ;
 * 6. la barre de la liste propose le geste aux adhérents actifs qui ont une adresse, sauf à ceux dont
 *    l'adhésion a expiré, et seulement sur la liste « Dans l'AMAP ».
 *
 * Décor : `SubscriptionFixtureTest` pour l'AMAP, ses producteurs et ses adhérents. Aucun e-mail ne
 * part : `MailSetting::$devSendOnly` est vidé le temps de chaque méthode.
 *
 * Lancement : dev/test package=amap file=CampaignSelection
 */
class CampaignSelectionTest extends SubscriptionFixtureTest {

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

	public function testThePageKeepsTheCheckedMembers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomerJeanne = $this->customer($eStructureAmap, 'Jeanne', email: 'zzgsel-jeanne@example.org');
		$eCustomerLea = $this->customer($eStructureAmap, 'Léa', email: 'zzgsel-lea@example.org');
		$eCustomerYvon = $this->customer($eStructureAmap, 'Yvon');
		$eCustomerRetired = $this->retired($this->customer($eStructureAmap, 'Marc', email: 'zzgsel-marc@example.org'));
		$eCustomerOther = $this->customer($this->getStructure($this->structureSecond), 'Anatole', email: 'zzgsel-anatole@example.org');

		$this->assertEquals(['zzgsel-jeanne@example.org', 'zzgsel-lea@example.org'], $this->contacts($eStructureAmap, [$eCustomerJeanne['id'], $eCustomerLea['id']]), 'les deux adhérents cochés ne sont pas les destinataires');

		$this->assertEquals(
			['zzgsel-jeanne@example.org'],
			$this->contacts($eStructureAmap, [$eCustomerJeanne['id'], $eCustomerYvon['id'], $eCustomerRetired['id'], $eCustomerOther['id']]),
			'une fiche sans adresse, un adhérent sorti ou une fiche d\'une autre structure est destinataire'
		);

		$this->assertEquals([], $this->contacts($eStructureAmap, []), 'sans fiche cochée, la page écrit à quelqu\'un');

	}

	public function testTheSelectionReadsOnlyTheStructure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomerJeanne = $this->customer($eStructureAmap, 'Jeanne', email: 'ZZgsel-Jeanne@example.org');
		$eCustomerOther = $this->customer($this->getStructure($this->structureSecond), 'Anatole', email: 'zzgsel-anatole@example.org');

		$this->assertEquals([], CampaignLib::getSelectedEmails($eStructureAmap, [$eCustomerOther['id']]), 'la sélection lit la fiche d\'une autre structure');
		$this->assertEquals(['zzgsel-jeanne@example.org'], CampaignLib::getSelectedEmails($eStructureAmap, [$eCustomerJeanne['id'], $eCustomerOther['id']]), 'témoin : la fiche de l\'AMAP ne donne pas son adresse en minuscules');
		$this->assertEquals([], CampaignLib::getSelectedEmails($eStructureAmap, []), 'sans fiche, la sélection donne une adresse');

	}

	public function testTheMembersAreTheBound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->customer($eStructureAmap, 'Jeanne', email: 'zzgsel-jeanne@example.org');
		$this->customer($eStructureAmap, 'Léa', email: 'zzgsel-lea@example.org');

		\mail\ContactLib::autoCreate($eStructureAmap, 'zzgsel-voisin@example.org');

		$fw = $this->build($this->campaign($eStructureAmap), ['zzgsel-jeanne@example.org', 'zzgsel-lea@example.org']);
		$this->assertTrue($fw->ok(), 'un adhérent ajouté à la sélection est refusé : '.json_encode($fw->get()));

		$fw = $this->build($this->campaign($eStructureAmap), ['zzgsel-jeanne@example.org', 'zzgsel-voisin@example.org']);
		$this->assertTrue($fw->has('Campaign::to.source'), 'une adresse hors des adhérents passe hors limite');

		$scheduledAt = date('Y-m-d 10:00:00', \Clock::shift('NOW + 3 DAY'));
		$this->saturate($eStructureAmap, $scheduledAt);

		$fw = $this->build($this->campaign($eStructureAmap), ['zzgsel-jeanne@example.org'], $scheduledAt);
		$this->assertTrue($fw->ok(), 'une sélection d\'adhérents est soumise à la limite de la semaine : '.json_encode($fw->get()));

		$fw = $this->build(new \selling\Campaign(['source' => NULL] + $this->campaign($eStructureAmap)->getArrayCopy()), ['zzgsel-jeanne@example.org'], $scheduledAt);
		$this->assertTrue($fw->has('Campaign::to.limitExceeded'), 'témoin : la semaine n\'est pas pleine');

	}

	public function testACopyKeepsTheCopiedRecipients(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomerJeanne = $this->customer($eStructureAmap, 'Jeanne', email: 'zzgsel-jeanne@example.org');
		$eCustomerLea = $this->customer($eStructureAmap, 'Léa', email: 'zzgsel-lea@example.org');
		$this->customer($eStructureAmap, 'Marc', email: 'zzgsel-marc@example.org');

		$eCampaign = $this->campaign($eStructureAmap);

		$fw = $this->build($eCampaign, ['zzgsel-jeanne@example.org', 'zzgsel-lea@example.org']);
		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('campagne refusée : '.json_encode($fw->get())));

		$eCampaign['subject'] = 'zzG Sélection';
		$eCampaign['content'] = '<p>Bonjour</p>';
		\selling\CampaignLib::create($eCampaign);

		$this->retired($eCustomerLea);

		$this->assertEquals(
			['zzgsel-jeanne@example.org'],
			$this->contacts($eStructureAmap, [$eCustomerJeanne['id']], ['copy' => $eCampaign['id']]),
			'la copie ne reprend pas les destinataires copiés, ou garde un adhérent sorti'
		);

	}

	public function testAStructureThatIsNotAnAmapIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->assertEquals(\DynamicAction::class, get_class($this->executePageAction('selling/campaign:create', ['structure' => $eStructureAmap['id'], 'source' => \selling\Campaign::AMAP_SELECTION], 'GET')), 'témoin : la page d\'une sélection ne s\'ouvre pas à l\'AMAP');
		$this->assertEquals(\NotExpectedAction::class, get_class($this->executePageAction('selling/campaign:create', ['structure' => $this->structureFirst, 'source' => \selling\Campaign::AMAP_SELECTION], 'GET')), 'la page d\'une sélection d\'adhérents s\'ouvre à un producteur');

	}

	public function testTheListOffersTheGesture(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$accepts = fn(array $values, bool $list) => in_array('accept-email', CustomerUi::getBatchAccepted(new \selling\Customer($values + [
			'structure' => $eStructureAmap,
			'user' => new \user\User(),
			'status' => \selling\Customer::ACTIVE,
			'email' => 'zzgsel-jeanne@example.org',
			'contracts' => 0,
			'lapsed' => FALSE
		]), FALSE, $list), TRUE);

		$this->assertTrue($accepts([], TRUE), 'un adhérent actif qui a une adresse n\'a pas le geste');
		$this->assertFalse($accepts(['email' => NULL], TRUE), 'une fiche sans adresse a le geste');
		$this->assertFalse($accepts(['lapsed' => TRUE], TRUE), 'un adhérent dont l\'adhésion a expiré a le geste, que la sélection ne lui écrive pas');
		$this->assertFalse($accepts([], FALSE), 'le geste est proposé hors de la liste « Dans l\'AMAP »');

	}

	/** Les adresses des contacts que la page d'écriture vise pour ces fiches cochées. */
	private function contacts(\structure\Structure $eStructure, array $customers, array $input = []): array {

		$action = $this->executePageAction('selling/campaign:create', [
			'structure' => $eStructure['id'],
			'source' => \selling\Campaign::AMAP_SELECTION,
			'ids' => $customers
		] + $input, 'GET');

		$this->assertEquals(\DynamicAction::class, get_class($action), 'la page d\'écriture ne s\'ouvre pas');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$emails = $data->e['cContact']->getColumn('email');
		sort($emails);

		return $emails;

	}

	private function retired(\selling\Customer $eCustomer): \selling\Customer {

		// Sans `CustomerLib` : la sortie de l'AMAP vérifie les contrats et prévient l'adhérent, et le
		// décor ne veut que le statut, que la sélection lit.
		$eCustomer['status'] = \selling\Customer::INACTIVE;
		\selling\Customer::model()->update($eCustomer, ['status' => \selling\Customer::INACTIVE]);

		return $eCustomer;

	}

	/** Une sélection telle que la page de création la prépare avant `build()`. */
	private function campaign(\structure\Structure $eStructure): \selling\Campaign {

		return new \selling\Campaign([
			'structure' => $eStructure,
			'source' => \selling\Campaign::AMAP_SELECTION,
			'sourceGroup' => new \selling\CustomerGroup(),
			'sourceShop' => new \shop\Shop(),
			'sourcePeriod' => NULL,
			'sourceContract' => NULL,
			'sourceDistribution' => NULL,
			'sourcePoint' => NULL,
			'attachment' => new \mail\Attachment()
		]);

	}

	private function build(\selling\Campaign $eCampaign, array $to, ?string $scheduledAt = NULL): \FailWatch {

		$fw = new \FailWatch();

		$eCampaign->build(['scheduledAt', 'to'], [
			'scheduledAt' => $scheduledAt ?? date('Y-m-d 10:00:00', \Clock::shift('NOW + 3 DAY')),
			'to' => $to
		]);

		return $fw;

	}

	/**
	 * La semaine pleine, par une campagne limitée qui porte autant d'envois que la limite. Sans `build()`
	 * ni Lib : `build()` vérifierait que chaque adresse est un contact et le Lib recompterait `scheduled`
	 * sur elles, alors que le décor ne veut que le compte.
	 */
	private function saturate(\structure\Structure $eStructure, string $scheduledAt): void {

		$eCampaign = new \selling\Campaign([
			'structure' => $eStructure,
			'source' => NULL,
			'to' => [],
			'subject' => 'zzG Semaine pleine',
			'content' => '<p>Bonjour</p>',
			'scheduled' => $eStructure->getCampaignLimit(),
			'scheduledAt' => $scheduledAt,
			'status' => \selling\Campaign::CONFIRMED
		]);

		\selling\Campaign::model()->insert($eCampaign);

	}

}
?>
