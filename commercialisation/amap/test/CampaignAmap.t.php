<?php
namespace amap;

/**
 * Une AMAP écrit à ses adhérents, aux souscripteurs d'un contrat ou aux permanenciers d'une distribution
 * hors des limites d'envoi (G9-41 T1, planche glacon-9 thème 11).
 *
 * Ce qui s'y prouve :
 * 1. chaque famille rend ses adresses : les adhérents actifs, sans ceux dont l'adhésion a expiré quand
 *    l'AMAP demande l'adhésion, ceux dont l'adhésion n'est pas renouvelée, le titulaire et le second
 *    adhérent d'un contrat côté AMAP, la fiche du producteur côté producteur, les inscrits aux postes
 *    d'une distribution ; une fiche sans adresse n'en donne pas ;
 * 2. la famille est une borne : on en retire une adresse, on n'en ajoute pas (H4). À la modification,
 *    les destinataires déjà programmés restent admis quand ils ont quitté la famille ;
 * 3. une campagne hors limite ne compte pas contre la limite de la semaine, et n'y est pas soumise ;
 *    la page de modification ne la retranche pas non plus de ce qui est déjà programmé ; la semaine
 *    compte jusqu'au dimanche 23:59:59, et une campagne du lundi à minuit va à la suivante ;
 * 4. elle n'est pas soumise non plus à la limite par contact ;
 * 5. les adhérents dont l'adhésion n'est pas renouvelée restent sous les deux limites ;
 * 6. un contrat ou une distribution qui n'est pas celui de la structure est refusé, par le Lib comme
 *    par la page de création ouverte par son adresse ;
 * 7. le producteur dont la relation avec l'AMAP est close ne peut plus écrire aux souscripteurs de ses
 *    contrats, et l'AMAP le peut toujours (H5) ;
 * 8. une AMAP qui a plus d'un point de retrait actif écrit aux adhérents servis à chacun, titulaire et
 *    second adhérent, hors limite ; un seul point n'en propose pas, et ni un producteur ni un point
 *    archivé n'ouvrent la campagne (G11-16) ;
 * 9. le panneau annonce autant d'adhérents que la page en vise et que la campagne enregistrée en compte,
 *    et une adhésion expirée ne passe hors limite ni par un POST forgé ni par une sélection ;
 * 10. « Écrire un e-mail » de la liste des adhérents compte la famille de la sélection : la liste, et la
 *    ligne rendue après l'adresse écrite, le refusent à l'adhésion expirée, qu'il retrouve sans la
 *    fonctionnalité d'adhésion ;
 * 11. le panneau d'une AMAP propose d'écrire à tous les contacts et aux inscrits à la newsletter, et ces
 *    campagnes s'enregistrent, comptent dans la limite de la semaine, figurent dans la liste et partent.
 *
 * Décor : `SubscriptionFixtureTest` pour sa saison, son contrat et ses adhérents. Aucun e-mail ne part :
 * `MailSetting::$devSendOnly` est vidé le temps de chaque méthode.
 *
 * Lancement : dev/test package=amap file=CampaignAmap
 */
class CampaignAmapTest extends SubscriptionFixtureTest {

	private array $devSendOnly = [];

	public function setUp(): void {

		parent::setUp();

		// Aucun courriel réel : l'envoi d'une campagne passe par `SendLib`, et une adresse du décor peut
		// figurer dans la liste du poste.
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testEachFamilyHasItsAddresses(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->features($eStructureAmap, ['duties']);

		$eCustomerJeanne = $this->customer($eStructureAmap, 'Jeanne', email: 'zzg941-jeanne@example.org');
		$eCustomerLea = $this->customer($eStructureAmap, 'Léa', email: 'zzg941-lea@example.org');
		$eCustomerAnatole = $this->customer($eStructureAmap, 'Anatole', email: 'zzg941-anatole@example.org');
		$this->customer($eStructureAmap, 'Yvon');

		// Le contrat d'abord : sous la fonctionnalité d'adhésion, la souscription demande une adhésion
		// valide, que `SubscriptionMembershipTest` éprouve.
		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomerJeanne, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(['zzg941-jeanne@example.org'], $this->emails($eStructureAmap, \selling\Campaign::AMAP_CONTRACT, sourceContract: $eContract['id']), 'le titulaire du contrat n\'est pas seul dans sa famille');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerLea['id']]),
			'témoin : le second adhérent est refusé'
		);

		$this->assertEquals(['zzg941-jeanne@example.org', 'zzg941-lea@example.org'], $this->sorted($this->emails($eStructureAmap, \selling\Campaign::AMAP_CONTRACT, sourceContract: $eContract['id'])), 'le second adhérent manque à la famille du contrat');

		$eCustomerProducer = Subscription::model()
			->select(['customerProducer' => ['email']])
			->whereId($eSubscription['id'])
			->get()['customerProducer'];

		$this->assertEquals([$eCustomerProducer['email']], $this->emails($this->getStructure($this->structureFirst), \selling\Campaign::AMAP_CONTRACT, sourceContract: $eContract['id']), 'le producteur n\'écrit pas à sa propre fiche du titulaire');
		$this->assertEquals([], $this->emails($this->getStructure($this->structureSecond), \selling\Campaign::AMAP_CONTRACT, sourceContract: $eContract['id']), 'une structure étrangère au contrat lit ses souscripteurs');

		$this->features($eStructureAmap, ['membership', 'duties']);

		$this->membership($eStructureAmap, $eCustomerLea, '2025-01-01', '2025-12-31');
		$this->membership($eStructureAmap, $eCustomerAnatole, '2025-01-01', '2025-12-31');
		$this->membership($eStructureAmap, $eCustomerAnatole, \Clock::date(), new \DateTimeImmutable(\Clock::date())->modify('+1 year -1 day')->format('Y-m-d'));

		// Une adhésion annulée n'a pas expiré : elle n'a jamais couru.
		$eMembershipCanceled = $this->membership($eStructureAmap, $this->customer($eStructureAmap, 'Marc', email: 'zzg941-marc@example.org'), '2025-01-01', '2025-12-31');
		MembershipLib::delete(Membership::model()->select(Membership::getSelection())->whereId($eMembershipCanceled['id'])->get());

		$members = $this->emails($eStructureAmap, \selling\Campaign::AMAP_MEMBER);

		// Jeanne n'a jamais adhéré, Anatole a renouvelé, l'adhésion de Marc est annulée : aucune n'a expiré.
		foreach(['zzg941-jeanne@example.org', 'zzg941-anatole@example.org', 'zzg941-marc@example.org'] as $email) {
			$this->assertTrue(in_array($email, $members), 'l\'adhérent actif '.$email.' manque à la famille des adhérents');
		}

		$this->assertFalse(in_array('zzg941-lea@example.org', $members), 'une adhésion expirée reste dans la famille des adhérents, hors limite');
		$this->assertFalse(in_array(NULL, $members, TRUE) or in_array('', $members, TRUE), 'une fiche sans adresse donne une adresse vide');
		$this->assertEquals(['zzg941-lea@example.org'], $this->emails($eStructureAmap, \selling\Campaign::AMAP_LAPSED), 'la famille des adhésions non renouvelées compte une adhésion qui court, ou oublie celle qui a expiré');

		// Sans la fonctionnalité d'adhésion, il n'y a pas de famille des adhésions non renouvelées pour la reprendre.
		$this->features($eStructureAmap, ['duties']);

		$this->assertTrue(in_array('zzg941-lea@example.org', $this->emails($eStructureAmap, \selling\Campaign::AMAP_MEMBER)), 'sans la fonctionnalité d\'adhésion, une adhésion expirée sort de la famille des adhérents');

		$this->features($eStructureAmap, ['membership', 'duties']);

		$eDistribution = $this->nth($cDistribution, 0);
		$eDuty = $this->duty($eDistribution);

		$this->signup($eDuty, $eCustomerAnatole);
		$this->signup($eDuty, $this->customer($eStructureAmap, 'Zoé'));

		$this->assertEquals(['zzg941-anatole@example.org'], $this->emails($eStructureAmap, \selling\Campaign::AMAP_DISTRIBUTION, sourceDistribution: $eDistribution['id']), 'la famille de la distribution n\'est pas celle de ses inscrits avec une adresse');
		$this->assertEquals([], $this->emails($eStructureAmap, \selling\Campaign::AMAP_DISTRIBUTION, sourceDistribution: $this->nth($cDistribution, 1)['id']), 'une distribution sans inscrit a une famille');

	}

	public function testTheFamilyIsABound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->customer($eStructureAmap, 'Jeanne', email: 'zzg941-jeanne@example.org');
		$this->customer($eStructureAmap, 'Léa', email: 'zzg941-lea@example.org');

		// Un contact de la structure qui n'est pas adhérent, comme l'inscrit à la lettre d'information.
		\mail\ContactLib::autoCreate($eStructureAmap, 'zzg941-voisin@example.org');

		$fw = $this->build($this->campaign($eStructureAmap, \selling\Campaign::AMAP_MEMBER), ['zzg941-jeanne@example.org']);
		$this->assertTrue($fw->ok(), 'retirer une adresse de la famille est refusé : '.json_encode($fw->get()));

		$fw = $this->build($this->campaign($eStructureAmap, \selling\Campaign::AMAP_MEMBER), ['zzg941-jeanne@example.org', 'zzg941-lea@example.org']);
		$this->assertTrue($fw->ok(), 'la famille entière est refusée : '.json_encode($fw->get()));

		$fw = $this->build($this->campaign($eStructureAmap, \selling\Campaign::AMAP_MEMBER), ['zzg941-jeanne@example.org', 'zzg941-voisin@example.org']);
		$this->assertTrue($fw->has('Campaign::to.source'), 'une adresse hors de la famille passe hors limite');

		$fw = $this->build($this->campaign($eStructureAmap, NULL), ['zzg941-jeanne@example.org', 'zzg941-voisin@example.org']);
		$this->assertTrue($fw->ok(), 'une campagne limitée est bornée à une famille : '.json_encode($fw->get()));

	}

	public function testAnUpdateKeepsTheRecordedRecipients(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomerJeanne = $this->customer($eStructureAmap, 'Jeanne', email: 'zzg941-jeanne@example.org');
		$this->customer($eStructureAmap, 'Léa', email: 'zzg941-lea@example.org');

		$this->engage($eStructureAmap, $eContract, $eCustomerJeanne, $eProduct, $ePoint, $cDistribution);

		$this->connect(self::USER);

		$eCampaign = $this->campaign($eStructureAmap, \selling\Campaign::AMAP_CONTRACT, sourceContract: $eContract['id']);

		$fw = $this->build($eCampaign, ['zzg941-jeanne@example.org']);
		$this->assertTrue($fw->ok(), 'témoin : la campagne du contrat est refusée : '.json_encode($fw->get()));

		$eCampaign['subject'] = 'zzG941 Contrat';
		$eCampaign['content'] = '<p>Bonjour</p>';
		\selling\CampaignLib::create($eCampaign);

		// Le contrat fini, sa famille est vide.
		$this->setClock(new \DateTimeImmutable($eContract['endAt'])->modify('+5 days')->format('Y-m-d').' 10:00:00');

		$this->assertEquals([], $this->emails($eStructureAmap, \selling\Campaign::AMAP_CONTRACT, sourceContract: $eContract['id']), 'témoin : la famille d\'un contrat fini n\'est pas vide');

		$fw = $this->build(\selling\CampaignLib::getById($eCampaign['id']), ['zzg941-jeanne@example.org']);
		$this->assertTrue($fw->ok(), 'une campagne dont le contrat a fini ne se modifie plus : '.json_encode($fw->get()));

		$fw = $this->build(\selling\CampaignLib::getById($eCampaign['id']), ['zzg941-jeanne@example.org', 'zzg941-lea@example.org']);
		$this->assertTrue($fw->has('Campaign::to.source'), 'la modification ajoute une adresse hors de la famille');

	}

	public function testTheCountIsWhatLeaves(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->features($eStructureAmap, ['membership']);

		$eCustomerJeanne = $this->customer($eStructureAmap, 'Jeanne', email: 'zzg941-jeanne@example.org');
		$eCustomerLea = $this->customer($eStructureAmap, 'Léa', email: 'zzg941-lea@example.org');
		$this->membership($eStructureAmap, $eCustomerLea, '2025-01-01', '2025-12-31');

		$recipients = \selling\CampaignLib::getAmapSources($eStructureAmap)->find(fn($e) => $e['source'] === \selling\Campaign::AMAP_MEMBER)->first()['recipients'];
		$emails = $this->contacts(['structure' => $eStructureAmap['id'], 'source' => \selling\Campaign::AMAP_MEMBER]);

		$this->assertEquals($recipients, count($emails), 'le panneau n\'annonce pas autant d\'adhérents que la page en vise');
		$this->assertTrue(in_array('zzg941-jeanne@example.org', $emails), 'témoin : la page ne vise pas l\'adhérent sans adhésion');
		$this->assertFalse(in_array('zzg941-lea@example.org', $emails), 'la page vise une adhésion expirée');

		$input = [
			'structure' => $eStructureAmap['id'],
			'source' => \selling\Campaign::AMAP_MEMBER,
			'scheduledAt' => $this->scheduledAt(),
			'subject' => 'zzG941 Compte',
			'content' => '<p>Bonjour</p>'
		];

		$action = $this->executePageAction('selling/campaign:doCreate', $input + ['to' => array_merge($emails, ['zzg941-lea@example.org'])]);
		$this->assertEquals(\FailAction::class, get_class($action), 'une adhésion expirée ajoutée au POST part avec les adhérents');

		$action = $this->executePageAction('selling/campaign:doCreate', $input + ['to' => $emails]);
		$this->assertEquals(\RedirectAction::class, get_class($action), 'témoin : la campagne aux adhérents de la page ne s\'enregistre pas');

		$scheduled = \selling\Campaign::model()
			->whereStructure($eStructureAmap)
			->whereSubject('zzG941 Compte')
			->getValue('scheduled');

		$this->assertEquals($recipients, $scheduled, 'la campagne enregistrée ne part pas au nombre d\'adhérents annoncé');

		// Une sélection cochée dans la liste ne fait pas passer l'adhésion expirée hors limite.
		$this->assertEquals(
			['zzg941-jeanne@example.org'],
			$this->contacts(['structure' => $eStructureAmap['id'], 'source' => \selling\Campaign::AMAP_SELECTION, 'ids' => [$eCustomerJeanne['id'], $eCustomerLea['id']]]),
			'la sélection garde une adhésion expirée'
		);

		$this->assertTrue($this->build($this->campaign($eStructureAmap, \selling\Campaign::AMAP_SELECTION), ['zzg941-lea@example.org'])->has('Campaign::to.source'), 'une adhésion expirée passe hors limite par la sélection');

	}

	public function testAnUnlimitedCampaignIsOutOfTheWeeklyLimit(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->features($eStructureAmap, ['membership']);

		$this->customer($eStructureAmap, 'Jeanne', email: 'zzg941-jeanne@example.org');
		$eCustomerLea = $this->customer($eStructureAmap, 'Léa', email: 'zzg941-lea@example.org');
		$this->membership($eStructureAmap, $eCustomerLea, '2025-01-01', '2025-12-31');

		$scheduledAt = $this->scheduledAt();
		$limit = $eStructureAmap->getCampaignLimit();

		$eCampaignFull = $this->saturate($eStructureAmap, $scheduledAt, $limit);

		$this->assertEquals($limit, \selling\CampaignLib::countScheduled($eStructureAmap, $scheduledAt), 'témoin : la semaine n\'est pas pleine');

		$fw = $this->build($this->campaign($eStructureAmap, \selling\Campaign::AMAP_MEMBER), ['zzg941-lea@example.org'], $scheduledAt);
		$this->assertTrue($fw->has('Campaign::to.source'), 'une adhésion expirée passe hors limite par la campagne aux adhérents');

		$eCampaignMember = $this->campaign($eStructureAmap, \selling\Campaign::AMAP_MEMBER);

		$fw = $this->build($eCampaignMember, ['zzg941-jeanne@example.org'], $scheduledAt);
		$this->assertTrue($fw->ok(), 'une campagne aux adhérents est soumise à la limite de la semaine : '.json_encode($fw->get()));

		$eCampaignMember['subject'] = 'zzG941 Adhérents';
		$eCampaignMember['content'] = '<p>Bonjour</p>';
		\selling\CampaignLib::create($eCampaignMember);

		$this->assertEquals($limit, \selling\CampaignLib::countScheduled($eStructureAmap, $scheduledAt), 'une campagne aux adhérents compte contre la limite de la semaine');

		$html = $this->renderPanel('selling/campaign:update', 'update', ['id' => $eCampaignMember['id']]);
		$this->assertFalse(str_contains($html, 'campaign-limit'), 'la page de modification d\'une campagne aux adhérents affiche la limite de la semaine');

		$html = $this->renderPanel('selling/campaign:update', 'update', ['id' => $eCampaignFull['id']]);
		$this->assertTrue(str_contains($html, 'campaign-limit'), 'témoin : la page de modification d\'une campagne aux contacts n\'affiche pas la limite de la semaine');

		$fw = $this->build($this->campaign($eStructureAmap, \selling\Campaign::AMAP_LAPSED), ['zzg941-lea@example.org'], $scheduledAt);
		$this->assertTrue($fw->has('Campaign::to.limitExceeded'), 'une campagne aux adhésions non renouvelées échappe à la limite de la semaine');

		$fw = $this->build($this->campaign($eStructureAmap, NULL), ['zzg941-lea@example.org'], $scheduledAt);
		$this->assertTrue($fw->has('Campaign::to.limitExceeded'), 'témoin : une campagne sans source échappe à la limite de la semaine');

	}

	/** Une campagne programmée le dimanche compte dans sa semaine, jusqu'au dernier instant, et pas dans la suivante. */
	public function testASundayCampaignCountsInItsWeek(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock('2026-10-14 10:00:00');

		$eStructureAmap = $this->getStructure($this->amap);

		$before = \selling\CampaignLib::countScheduled($eStructureAmap, '2026-10-16 10:00:00');
		$beforeNext = \selling\CampaignLib::countScheduled($eStructureAmap, '2026-10-21 10:00:00');

		$this->saturate($eStructureAmap, '2026-10-18 09:00:00', 1);
		$this->saturate($eStructureAmap, '2026-10-18 23:59:59', 2);
		$this->saturate($eStructureAmap, '2026-10-19 00:00:00', 4);

		$this->assertEquals($before + 3, \selling\CampaignLib::countScheduled($eStructureAmap, '2026-10-16 10:00:00'), 'une campagne programmée le dimanche échappe à la limite de sa semaine');
		$this->assertEquals($beforeNext + 4, \selling\CampaignLib::countScheduled($eStructureAmap, '2026-10-21 10:00:00'), 'une campagne programmée le lundi à minuit compte dans la semaine précédente');

	}

	public function testAnUnlimitedCampaignIsOutOfTheContactLimit(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->features($eStructureAmap, ['membership']);

		$this->customer($eStructureAmap, 'Jeanne', email: 'zzg941-jeanne@example.org');
		$eCustomerLea = $this->customer($eStructureAmap, 'Léa', email: 'zzg941-lea@example.org');
		$this->membership($eStructureAmap, $eCustomerLea, '2025-01-01', '2025-12-31');

		$this->received($eStructureAmap, 'zzg941-jeanne@example.org', $eStructureAmap->getContactLimit());
		$this->received($eStructureAmap, 'zzg941-lea@example.org', $eStructureAmap->getContactLimit());

		$this->assertEquals([], $this->send($eStructureAmap, \selling\Campaign::AMAP_MEMBER, 'zzg941-jeanne@example.org'), 'une campagne aux adhérents est soumise à la limite par contact');
		$this->assertEquals(['zzg941-lea@example.org'], $this->send($eStructureAmap, \selling\Campaign::AMAP_LAPSED, 'zzg941-lea@example.org'), 'une campagne aux adhésions non renouvelées échappe à la limite par contact');
		$this->assertEquals(['zzg941-lea@example.org'], $this->send($eStructureAmap, NULL, 'zzg941-lea@example.org'), 'témoin : une campagne sans source échappe à la limite par contact');

	}

	public function testASourceOfAnotherStructureIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();

		$this->features($eStructureAmap, ['duties']);

		$this->connect(self::USER);

		$eStructureFirst = $this->getStructure($this->structureFirst);
		$eStructureSecond = $this->getStructure($this->structureSecond);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->assertTrue(\amap\CampaignLib::acceptSource($this->campaign($eStructureAmap, \selling\Campaign::AMAP_CONTRACT, sourceContract: $eContract['id'])), 'l\'AMAP qui accueille le contrat ne peut pas écrire à ses souscripteurs');
		$this->assertTrue(\amap\CampaignLib::acceptSource($this->campaign($eStructureFirst, \selling\Campaign::AMAP_CONTRACT, sourceContract: $eContract['id'])), 'le producteur du contrat ne peut pas écrire à ses souscripteurs');
		$this->assertFalse(\amap\CampaignLib::acceptSource($this->campaign($eStructureSecond, \selling\Campaign::AMAP_CONTRACT, sourceContract: $eContract['id'])), 'une structure étrangère au contrat écrit à ses souscripteurs');
		$this->assertFalse(\amap\CampaignLib::acceptSource($this->campaign($eStructureAmap, \selling\Campaign::AMAP_CONTRACT)), 'une campagne de contrat sans contrat est acceptée');

		$this->assertTrue(\amap\CampaignLib::acceptSource($this->campaign($eStructureAmap, \selling\Campaign::AMAP_DISTRIBUTION, sourceDistribution: $eDistribution['id'])), 'l\'AMAP ne peut pas écrire aux permanenciers de sa distribution');
		$this->assertFalse(\amap\CampaignLib::acceptSource($this->campaign($eStructureFirst, \selling\Campaign::AMAP_DISTRIBUTION, sourceDistribution: $eDistribution['id'])), 'le producteur écrit aux permanenciers d\'une distribution de l\'AMAP');

		$this->assertTrue(\amap\CampaignLib::acceptSource($this->campaign($eStructureAmap, \selling\Campaign::AMAP_MEMBER)), 'l\'AMAP ne peut pas écrire à ses adhérents');
		$this->assertFalse(\amap\CampaignLib::acceptSource($this->campaign($eStructureFirst, \selling\Campaign::AMAP_MEMBER)), 'un producteur écrit aux adhérents hors limite');
		$this->assertFalse(\amap\CampaignLib::acceptSource($this->campaign($eStructureAmap, \selling\Campaign::AMAP_LAPSED)), 'une AMAP sans adhésion écrit aux adhésions non renouvelées');

		$this->assertEquals(\DynamicAction::class, get_class($this->executePageAction('selling/campaign:create', ['structure' => $eStructureAmap['id'], 'source' => \selling\Campaign::AMAP_CONTRACT, 'sourceContract' => $eContract['id']], 'GET')), 'la page de création d\'une campagne de contrat ne s\'ouvre pas à l\'AMAP');
		$this->assertEquals(\DynamicAction::class, get_class($this->executePageAction('selling/campaign:create', ['structure' => $eStructureAmap['id'], 'source' => \selling\Campaign::AMAP_DISTRIBUTION, 'sourceDistribution' => $eDistribution['id']], 'GET')), 'la page de création d\'une campagne de distribution ne s\'ouvre pas à l\'AMAP');
		$this->assertEquals(\NotExpectedAction::class, get_class($this->executePageAction('selling/campaign:create', ['structure' => $eStructureAmap['id'], 'source' => \selling\Campaign::AMAP_CONTRACT, 'sourceContract' => $eContract['id'] + 1000000], 'GET')), 'la page de création s\'ouvre sur un contrat qui n\'est pas celui de l\'AMAP');
		$this->assertEquals(\NotExpectedAction::class, get_class($this->executePageAction('selling/campaign:create', ['structure' => $eStructureAmap['id'], 'source' => \selling\Campaign::AMAP_LAPSED], 'GET')), 'la page de création s\'ouvre sur les adhésions non renouvelées d\'une AMAP sans adhésion');

		// Le producteur, chez lui : le contrat qu'il tient, mais pas la distribution de l'AMAP qui existe bien.
		$this->connect($this->userProducer);

		$this->assertEquals(\DynamicAction::class, get_class($this->executePageAction('selling/campaign:create', ['structure' => $eStructureFirst['id'], 'source' => \selling\Campaign::AMAP_CONTRACT, 'sourceContract' => $eContract['id']], 'GET')), 'la page de création d\'une campagne de contrat ne s\'ouvre pas au producteur qui le tient');
		$this->assertEquals(\NotExpectedAction::class, get_class($this->executePageAction('selling/campaign:create', ['structure' => $eStructureFirst['id'], 'source' => \selling\Campaign::AMAP_DISTRIBUTION, 'sourceDistribution' => $eDistribution['id']], 'GET')), 'la page de création s\'ouvre au producteur sur une distribution de l\'AMAP');

	}

	public function testAProducerWhoLeftCannotWriteToSubscribers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene();

		$eStructureFirst = $this->getStructure($this->structureFirst);
		$input = ['structure' => $eStructureFirst['id'], 'source' => \selling\Campaign::AMAP_CONTRACT, 'sourceContract' => $eContract['id']];

		$this->assertEquals(\DynamicAction::class, get_class($this->executePageAction('selling/campaign:create', $input, 'GET')), 'témoin : la page de création d\'une campagne de contrat ne s\'ouvre pas au producteur qui le tient');

		ProducerLib::archive($this->producer($eContract));

		$this->assertEquals(\NotExpectedAction::class, get_class($this->executePageAction('selling/campaign:create', $input, 'GET')), 'la page de création s\'ouvre au producteur dont la relation avec l\'AMAP est close');

		$this->connect(self::USER);

		$this->assertEquals(\DynamicAction::class, get_class($this->executePageAction('selling/campaign:create', ['structure' => $eStructureAmap['id']] + $input, 'GET')), 'l\'AMAP ne peut plus écrire aux souscripteurs d\'un producteur parti');

	}

	public function testThePanelOffersTheFamilies(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomerJeanne = $this->customer($eStructureAmap, 'Jeanne', email: 'zzg941-jeanne@example.org');
		$eCustomerAnatole = $this->customer($eStructureAmap, 'Anatole', email: 'zzg941-anatole@example.org');

		$this->engage($eStructureAmap, $eContract, $eCustomerJeanne, $eProduct, $ePoint, $cDistribution);

		// Un brouillon du même producteur : il n'a pas de souscripteur à qui écrire.
		$eContractDraft = $this->contract($this->producer($eContract), $this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, 1)));

		$this->features($eStructureAmap, ['duties']);

		$this->connect(self::USER);

		$this->signup($this->duty($this->nth($cDistribution, 0)), $eCustomerAnatole);

		// Les familles des points de retrait sont écartées : leur nombre suit les points que l'AMAP du décor
		// a reçus en dev, et `testThePanelOffersOnePerPoint()` les éprouve sur des points qu'il pose.
		$sources = function(\Collection $cCampaign): array {

			$sources = [];

			foreach($cCampaign as $eCampaign) {
				if($eCampaign['source'] !== \selling\Campaign::AMAP_POINT) {
					$sources[] = [$eCampaign['source'], $eCampaign['sourceContract'] ?? $eCampaign['sourceDistribution'], $eCampaign['recipients']];
				}
			}

			return $sources;

		};

		$this->assertEquals([
			[\selling\Campaign::AMAP_MEMBER, NULL, 2],
			[\selling\Campaign::AMAP_CONTRACT, $eContract['id'], 1],
			[\selling\Campaign::AMAP_DISTRIBUTION, $this->nth($cDistribution, 0)['id'], 1],
			[\selling\Campaign::AMAP_DISTRIBUTION, $this->nth($cDistribution, 1)['id'], 0]
		], $sources(\selling\CampaignLib::getAmapSources($eStructureAmap)), 'le panneau ne propose pas les familles de l\'AMAP, le contrat ouvert et les deux prochaines dates, ou leurs nombres de destinataires (brouillon '.$eContractDraft['id'].')');

		$this->features($eStructureAmap, []);

		$this->assertEquals([\selling\Campaign::AMAP_MEMBER, \selling\Campaign::AMAP_CONTRACT], array_column($sources(\selling\CampaignLib::getAmapSources($eStructureAmap)), 0), 'l\'AMAP sans permanences a les permanenciers de ses distributions');

		$this->features($eStructureAmap, ['duties', 'membership']);

		$this->assertEquals(\selling\Campaign::AMAP_LAPSED, $sources(\selling\CampaignLib::getAmapSources($eStructureAmap))[4][0] ?? NULL, 'l\'AMAP qui demande l\'adhésion n\'a pas les adhésions non renouvelées');

		$this->assertTrue(\selling\CampaignLib::getAmapSources($this->getStructure($this->structureFirst))->empty(), 'une structure productrice a des familles d\'AMAP');

		$html = $this->renderPanel('selling/campaign:createSelect', 'createSelect', ['id' => $eStructureAmap['id']]);

		$this->assertTrue(str_contains($html, '&source='.\selling\Campaign::AMAP_CONTRACT.'&sourceContract='.$eContract['id'].'"'), 'le bouton du contrat n\'ouvre pas sa campagne');

		// La seconde distribution n'a personne à ses postes : elle n'ouvre pas de campagne.
		$eDistributionEmpty = $this->nth($cDistribution, 1);

		$this->assertFalse(str_contains($html, '&sourceDistribution='.$eDistributionEmpty['id']), 'une distribution sans destinataire ouvre sa campagne');

		$input = ['structure' => $eStructureAmap['id'], 'source' => \selling\Campaign::AMAP_DISTRIBUTION, 'sourceDistribution' => $eDistributionEmpty['id']];

		$html = $this->renderView('selling/campaign:create', 'selling/campaign', 'create', $input);

		$this->assertFalse(str_contains($html, '<form') or str_contains($html, 'name="subject"') or str_contains($html, 'name="scheduledAt"'), 'la page d\'une distribution sans destinataire affiche le formulaire');

		// Jeanne est un contact, mais pas une permanencière : le POST forgé ne l'ajoute pas plus que rien.
		foreach([['zzg941-jeanne@example.org'], []] as $to) {

			$action = $this->executePageAction('selling/campaign:doCreate', $input + [
				'scheduledAt' => $this->scheduledAt(),
				'subject' => 'zzG941 Personne',
				'content' => '<p>Bonjour</p>',
				'to' => $to
			]);

			$this->assertEquals(\FailAction::class, get_class($action), 'une distribution sans destinataire s\'enregistre avec '.json_encode($to));

		}

		$action = $this->executePageAction('selling/campaign:doCreate', ['sourceDistribution' => $this->nth($cDistribution, 0)['id']] + $input + [
			'scheduledAt' => $this->scheduledAt(),
			'subject' => 'zzG941 Anatole',
			'content' => '<p>Bonjour</p>',
			'to' => ['zzg941-anatole@example.org']
		]);

		$this->assertEquals(\RedirectAction::class, get_class($action), 'témoin : la distribution de Anatole ne s\'enregistre pas');

		$html = $this->renderView('selling/campaign:create', 'selling/campaign', 'create', ['structure' => $eStructureAmap['id'], 'source' => \selling\Campaign::AMAP_CONTRACT, 'sourceContract' => $eContract['id']]);

		$this->assertFalse(str_contains($html, 'campaign-limit'), 'la page de création d\'une campagne hors limite affiche la limite de la semaine');

		$html = $this->renderView('selling/campaign:create', 'selling/campaign', 'create', ['structure' => $eStructureAmap['id']]);

		$this->assertTrue(str_contains($html, 'campaign-limit'), 'témoin : la page de création d\'une campagne aux contacts n\'affiche pas la limite de la semaine');

		// La campagne de la liste, programmée tant que le contrat court.
		$eCampaign = $this->campaign($eStructureAmap, \selling\Campaign::AMAP_CONTRACT, sourceContract: $eContract['id']);
		$this->build($eCampaign, ['zzg941-jeanne@example.org']);
		$eCampaign['subject'] = 'zzG941 Liste';
		$eCampaign['content'] = '<p>Bonjour</p>';
		\selling\CampaignLib::create($eCampaign);

		// Le contrat fini, il n'a plus de souscription qui court, et ses distributions sont passées.
		$this->setClock(new \DateTimeImmutable($eContract['endAt'])->modify('+5 days')->format('Y-m-d').' 10:00:00');

		$this->assertEquals([\selling\Campaign::AMAP_MEMBER, \selling\Campaign::AMAP_LAPSED], array_column($sources(\selling\CampaignLib::getAmapSources($eStructureAmap)), 0), 'le panneau propose un contrat terminé ou une distribution passée');

		// La liste en dernier : sa page connecte la base de la structure (`StructureLib::load()`), que le
		// lanceur de tests ne referme pas, et une lecture faite ensuite ne retrouverait pas le décor.
		$html = $this->renderView('ferme/'.$eStructureAmap['id'].'/campagnes', 'selling/campaign', '/ferme/{id}/campagnes');

		$this->assertTrue(str_contains($html, '&source='.\selling\Campaign::AMAP_CONTRACT.'&sourceContract='.$eContract['id'].'&copy='.$eCampaign['id'].'"'), 'la copie d\'une campagne de contrat n\'ouvre pas le même contrat');

	}

	/** Les envois parmi les contacts restent à l'AMAP à côté de ses familles (retour du 28/11). */
	public function testThePanelKeepsTheContactSources(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->customer($eStructureAmap, 'Jeanne', email: 'zzg941-jeanne@example.org');
		\mail\ContactLib::updateOptInByEmail($eStructureAmap, 'zzg941-voisin@example.org', TRUE);

		$this->assertTrue(\selling\CampaignLib::getAmapSources($eStructureAmap)->notEmpty(), 'témoin : le panneau de l\'AMAP n\'a pas de familles');

		$html = $this->renderPanel('selling/campaign:createSelect', 'createSelect', ['id' => $eStructureAmap['id']]);

		$scheduledAt = $this->scheduledAt();
		$campaigns = [];

		foreach([\selling\Campaign::ALL, \selling\Campaign::NEWSLETTER] as $source) {

			$input = ['structure' => $eStructureAmap['id'], 'source' => $source];

			$this->assertTrue(str_contains($html, '"/selling/campaign:create?structure='.$eStructureAmap['id'].'&source='.$source.'"'), 'le panneau de l\'AMAP ne propose pas la source '.$source);

			$to = $this->contacts($input);

			$this->assertTrue(in_array('zzg941-voisin@example.org', $to), 'la source '.$source.' de l\'AMAP oublie l\'inscrit à la newsletter');
			$this->assertEquals($source === \selling\Campaign::ALL, in_array('zzg941-jeanne@example.org', $to), 'la source '.$source.' de l\'AMAP se trompe sur le contact qui n\'est pas inscrit à la newsletter');

			$scheduled = \selling\CampaignLib::countScheduled($eStructureAmap, $scheduledAt);

			$action = $this->executePageAction('selling/campaign:doCreate', $input + [
				'scheduledAt' => $scheduledAt,
				'subject' => 'zzG941 '.$source,
				'content' => '<p>Bonjour</p>',
				'to' => $to
			]);

			$this->assertEquals(\RedirectAction::class, get_class($action), 'la campagne '.$source.' de l\'AMAP ne s\'enregistre pas');
			$this->assertEquals($scheduled + count($to), \selling\CampaignLib::countScheduled($eStructureAmap, $scheduledAt), 'la campagne '.$source.' de l\'AMAP ne compte pas dans la limite de la semaine');

			$eCampaign = \selling\Campaign::model()
				->select(\selling\Campaign::getSelection())
				->whereStructure($eStructureAmap)
				->whereSource($source)
				->whereSubject('zzG941 '.$source)
				->sort(['id' => SORT_DESC])
				->get();

			$campaigns[] = $eCampaign;

		}

		$this->assertEquals([], $this->send($eStructureAmap, \selling\Campaign::ALL, 'zzg941-voisin@example.org'), 'l\'envoi d\'une campagne à tous les contacts de l\'AMAP écarte un contact');

		// La liste en dernier : sa page connecte la base de la structure, comme dans `testThePanelOffersTheFamilies()`.
		$html = $this->renderView('ferme/'.$eStructureAmap['id'].'/campagnes', 'selling/campaign', '/ferme/{id}/campagnes');

		foreach($campaigns as $eCampaign) {
			$this->assertTrue(str_contains($html, '&source='.$eCampaign['source'].'&copy='.$eCampaign['id'].'"'), 'la liste des campagnes de l\'AMAP ne reprend pas la campagne '.$eCampaign['source']);
		}

	}

	public function testThePanelOffersOnePerPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomerJeanne = $this->customer($eStructureAmap, 'Jeanne', email: 'zzg1116-jeanne@example.org');
		$eCustomerLea = $this->customer($eStructureAmap, 'Léa', email: 'zzg1116-lea@example.org');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomerJeanne, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdateSecond', ['id' => $eSubscription['id'], 'customerSecond' => $eCustomerLea['id']]),
			'témoin : le second adhérent est refusé'
		);

		$this->connect(self::USER);

		$points = function() use ($eStructureAmap): array {

			$points = [];

			foreach(\selling\CampaignLib::getAmapSources($eStructureAmap) as $eCampaign) {
				if($eCampaign['source'] === \selling\Campaign::AMAP_POINT) {
					$points[$eCampaign['sourcePoint']] = $eCampaign['recipients'];
				}
			}

			ksort($points);

			return $points;

		};

		$this->solePoint($eStructureAmap);

		$this->assertEquals([], $points(), 'une AMAP qui n\'a qu\'un point propose de lui écrire');

		$ePointOther = $this->otherPoint($eStructureAmap);

		$this->assertEquals([$ePoint['id'] => 2, $ePointOther['id'] => 0], $points(), 'le panneau ne propose pas chaque point avec ses destinataires');

		$this->assertEquals(['zzg1116-jeanne@example.org', 'zzg1116-lea@example.org'], $this->sorted($this->emails($eStructureAmap, \selling\Campaign::AMAP_POINT, sourcePoint: $ePoint['id'])), 'la famille du point n\'est pas le titulaire et le second adhérent qui y sont servis');
		$this->assertEquals([], $this->emails($eStructureAmap, \selling\Campaign::AMAP_POINT, sourcePoint: $ePointOther['id']), 'un point sans souscription a une famille');

		$this->assertFalse(\selling\Campaign::isLimitedSource(\selling\Campaign::AMAP_POINT), 'la campagne d\'un point est soumise aux limites d\'envoi');

		$this->assertTrue(\amap\CampaignLib::acceptSource($this->campaign($eStructureAmap, \selling\Campaign::AMAP_POINT, sourcePoint: $ePoint['id'])), 'l\'AMAP ne peut pas écrire aux adhérents de son point');
		$this->assertFalse(\amap\CampaignLib::acceptSource($this->campaign($this->getStructure($this->structureFirst), \selling\Campaign::AMAP_POINT, sourcePoint: $ePoint['id'])), 'le producteur écrit aux adhérents d\'un point de l\'AMAP');
		$this->assertEquals(\DynamicAction::class, get_class($this->executePageAction('selling/campaign:create', ['structure' => $eStructureAmap['id'], 'source' => \selling\Campaign::AMAP_POINT, 'sourcePoint' => $ePoint['id']], 'GET')), 'la page de création d\'une campagne de point ne s\'ouvre pas à l\'AMAP');

		$ePointOther['status'] = \shop\Point::DELETED;
		\shop\PointLib::update($ePointOther, ['status']);

		$this->assertFalse(\amap\CampaignLib::acceptSource($this->campaign($eStructureAmap, \selling\Campaign::AMAP_POINT, sourcePoint: $ePointOther['id'])), 'l\'AMAP écrit aux adhérents d\'un point archivé');
		$this->assertEquals([], $points(), 'une AMAP revenue à un seul point propose encore de lui écrire');

	}

	public function testTheEntriesOpenTheCampaign(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eCustomerJeanne = $this->customer($eStructureAmap, 'Jeanne', email: 'zzg941-jeanne@example.org');
		$eCustomerAnatole = $this->customer($eStructureAmap, 'Anatole', email: 'zzg941-anatole@example.org');

		$this->engage($eStructureAmap, $eContract, $eCustomerJeanne, $eProduct, $ePoint, $cDistribution);

		$eContractDraft = $this->contract($this->producer($eContract), $this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, 1)));

		$this->features($eStructureAmap, ['duties']);

		$this->connect(self::USER);

		$eDistributionNext = $this->nth($cDistribution, 0);
		$eDutyNext = $this->duty($eDistributionNext);

		// Au-delà des deux prochaines, « Autre date » propose les distributions qui ont un inscrit : la
		// sixième a Anatole, la quatrième une adhérente sans adresse, la cinquième un poste sans inscrit et
		// la troisième aucun poste.
		$eDistributionNoAddress = $this->nth($cDistribution, 3);
		$eDistributionPost = $this->nth($cDistribution, 4);
		$eDistributionVolunteer = $this->nth($cDistribution, 5);

		$this->signup($this->duty($eDistributionNoAddress), $this->customer($eStructureAmap, 'Rose'));
		$this->duty($eDistributionPost);
		$this->signup($this->duty($eDistributionVolunteer), $eCustomerAnatole);

		$sourceDistribution = fn(Distribution $eDistribution) => '&source='.\selling\Campaign::AMAP_DISTRIBUTION.'&sourceDistribution='.$eDistribution['id'].'"';
		$sourceContract = fn(\structure\Structure $eStructure, Contract $eContract) => 'structure='.$eStructure['id'].'&source='.\selling\Campaign::AMAP_CONTRACT.'&sourceContract='.$eContract['id'].'"';

		$cCampaignOther = \selling\CampaignLib::getAmapSources($eStructureAmap)->find(fn(\selling\Campaign $eCampaign) => $eCampaign['isOtherDate']);

		$this->assertEquals(
			[[$eDistributionNoAddress['id'], 0], [$eDistributionVolunteer['id'], 1]],
			$cCampaignOther->makeArray(fn(\selling\Campaign $eCampaign) => [$eCampaign['sourceDistribution'], $eCampaign['recipients']]),
			'« Autre date » ne propose pas les seules distributions qui ont un inscrit, ou leurs nombres de destinataires'
		);

		$html = $this->renderPanel('selling/campaign:createSelect', 'createSelect', ['id' => $eStructureAmap['id']]);

		$this->assertTrue(str_contains($html, $sourceDistribution($eDistributionVolunteer)), '« Autre date » n\'ouvre pas la campagne d\'une distribution qui a un permanencier');
		$this->assertFalse(str_contains($html, $sourceDistribution($eDistributionNoAddress)), '« Autre date » ouvre la campagne d\'une distribution dont l\'inscrite n\'a pas d\'adresse');

		// Le disque de la prochaine distribution : éteint tant que personne n'est inscrit à ses postes.
		$distributions = fn() => $this->renderView('ferme/'.$eStructureAmap['id'].'/distributions', 'amap/distribution', '/ferme/{id}/distributions');

		$html = $distributions();

		$this->assertFalse(str_contains($html, $sourceDistribution($eDistributionNext)), 'le disque d\'une distribution sans permanencier ouvre sa campagne');

		$this->signup($eDutyNext, $eCustomerAnatole);

		$this->assertTrue(str_contains($distributions(), '<a '.attr('href', \selling\CampaignUi::urlCreate(CampaignLib::getByDistribution($eStructureAmap, $eDistributionNext)))), 'le disque de la distribution n\'ouvre pas la campagne de ses permanenciers');

		// Chaque fiche des onglets a la campagne de sa date, sauf une date annulée, que le panneau des
		// campagnes ne propose pas.
		$screen = function() use($eStructureAmap): \stdClass {
			$action = $this->executePageAction('ferme/'.$eStructureAmap['id'].'/distributions', [], 'GET');
			return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		};

		$data = $screen();

		if($this->assertDecorPresent($data->cDistributionComing->count() === DistributionLib::COMING, 'deux dates après la fiche') === FALSE) {
			return;
		}

		$this->assertEquals(
			array_merge([$data->eDistributionUnfolded['id']], $data->cDistributionComing->getIds()),
			array_merge([$data->eDistributionUnfolded['eCampaign']['sourceDistribution']], $data->cDistributionComing->makeArray(fn(Distribution $eDistribution) => $eDistribution['eCampaign']['sourceDistribution'])),
			'une fiche des onglets n\'a pas la campagne de sa date'
		);

		$eDistributionCanceled = $data->cDistributionComing->first();
		DistributionLib::updateStatusCollection(new \Collection([$eDistributionCanceled]), Distribution::CANCELED);

		$this->assertTrue($screen()->cDistributionComing[$eDistributionCanceled['id']]['eCampaign']->empty(), 'la fiche d\'une date annulée écrit à ses permanenciers');

		$this->features($eStructureAmap, []);

		$this->connect(self::USER);

		$data = $screen();

		$this->assertEquals([], array_filter(
			array_merge([$data->eDistributionUnfolded], iterator_to_array($data->cDistributionComing)),
			fn(Distribution $eDistribution) => $eDistribution['eCampaign']->notEmpty()
		), 'le disque d\'une AMAP sans permanences écrit aux permanenciers');

		// La fiche du contrat, du côté du bureau puis du côté du producteur, chacun depuis sa structure.
		$eProducer = $this->producer($eContract);
		$eStructureFirst = $this->getStructure($this->structureFirst);

		$html = $this->renderView('ferme/'.$eStructureAmap['id'].'/producteurs/'.$eProducer['id'].'/contrats/'.$eContract['id'], 'amap/contract', '/ferme/{id}/producteurs/{producer}/contrats/{contract@int}');

		$this->assertTrue(str_contains($html, $sourceContract($eStructureAmap, $eContract)), 'la fiche du contrat n\'ouvre pas au bureau la campagne de ses adhérents');

		$this->connect($this->userProducer);

		$html = $this->renderView('ferme/'.$eStructureFirst['id'].'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'], 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}');

		$this->assertTrue(str_contains($html, $sourceContract($eStructureFirst, $eContract)), 'la fiche du contrat n\'ouvre pas au producteur la campagne de ses adhérents');

		$html = $this->renderView('ferme/'.$eStructureFirst['id'].'/amap/'.$eProducer['id'].'/contrats/'.$eContractDraft['id'], 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}');

		$this->assertFalse(str_contains($html, $sourceContract($eStructureFirst, $eContractDraft)), 'la fiche d\'un brouillon propose d\'écrire à ses adhérents');
		$this->assertEquals(\NotExpectedAction::class, get_class($this->executePageAction('selling/campaign:create', ['structure' => $eStructureFirst['id'], 'source' => \selling\Campaign::AMAP_CONTRACT, 'sourceContract' => $eContractDraft['id']], 'GET')), 'la page de création s\'ouvre sur un brouillon par son adresse');

	}

	public function testTheListGestureCountsTheSelectionFamily(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->features($eStructureAmap, ['membership']);

		$eCustomerJeanne = $this->customer($eStructureAmap, 'Jeanne', email: 'zzg941-jeanne@example.org');
		$eCustomerLea = $this->customer($eStructureAmap, 'Léa', email: 'zzg941-lea@example.org');
		$eCustomerAnatole = $this->customer($eStructureAmap, 'Anatole', email: 'zzg941-anatole@example.org');

		$this->membership($eStructureAmap, $eCustomerLea, '2025-01-01', '2025-12-31');
		$this->membership($eStructureAmap, $eCustomerAnatole, '2025-01-01', '2025-12-31');
		$this->membership($eStructureAmap, $eCustomerAnatole, \Clock::date(), new \DateTimeImmutable(\Clock::date())->modify('+1 year -1 day')->format('Y-m-d'));

		$customers = [$eCustomerJeanne['id'], $eCustomerLea['id'], $eCustomerAnatole['id']];

		// Les fiches du décor auxquelles la liste, ouverte par sa route, propose l'e-mail.
		$gesture = function() use($eStructureAmap, $customers): array {

			$data = $this->viewData('ferme/'.$eStructureAmap['id'].'/adherents', ['name' => 'zzTest G2']);

			return $data->cCustomer
				->find(fn(\selling\Customer $eCustomer) => (
					in_array($eCustomer['id'], $customers) and
					in_array('accept-email', CustomerUi::getBatchAccepted($eCustomer, $data->membershipCreate, TRUE))
				))
				->getIds();

		};

		$family = fn(): array => \selling\Customer::model()
			->whereId('IN', $customers)
			->whereEmail('IN', $this->emails($eStructureAmap, \selling\Campaign::AMAP_MEMBER))
			->getColumn('id');

		$this->assertEquals([$eCustomerJeanne['id'], $eCustomerAnatole['id']], $this->sorted($family()), 'témoin : la famille des adhérents n\'est pas Jeanne et Anatole');
		$this->assertEquals($this->sorted($family()), $this->sorted($gesture()), 'la liste propose l\'e-mail à d\'autres adhérents que ceux de la famille de la sélection');

		// La ligne que rend l'adresse écrite depuis la liste porte la même lecture.
		$eCustomerYvon = $this->customer($eStructureAmap, 'Yvon');
		$eCustomerNour = $this->customer($eStructureAmap, 'Nour');
		$this->membership($eStructureAmap, $eCustomerNour, '2025-01-01', '2025-12-31');

		$updated = function(\selling\Customer $eCustomer, string $email): bool {

			$action = $this->executePageAction('amap/customer:doUpdateEmail', ['id' => $eCustomer['id'], 'origin' => 'list', 'email' => $email]);
			$this->assertTrue($action instanceof \ViewAction, 'l\'adresse ne s\'écrit pas par la liste ('.get_class($action).')');

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

			return in_array('accept-email', CustomerUi::getBatchAccepted($data->e, $data->membershipCreate, TRUE));

		};

		$this->assertTrue($updated($eCustomerYvon, 'zzg941-yvon@example.org'), 'l\'adresse écrite depuis la liste ne donne pas l\'e-mail à l\'adhérent sans adhésion');
		$this->assertFalse($updated($eCustomerNour, 'zzg941-nour@example.org'), 'l\'adresse écrite depuis la liste donne l\'e-mail à une adhésion expirée');

		// Sans la fonctionnalité d'adhésion, la sélection écrit à l'adhésion expirée.
		$this->features($eStructureAmap, ['duties']);

		$this->assertTrue(in_array($eCustomerLea['id'], $gesture()), 'sans la fonctionnalité d\'adhésion, la liste refuse l\'e-mail à une adhésion expirée');

	}

	/**
	 * Le corps d'un panneau, rendu sur ce que sa page a préparé : la vue d'un panneau le rend au lieu de
	 * l'écrire, et `renderView()` ne lit que ce qui est écrit.
	 */
	private function renderPanel(string $path, string $name, array $input): string {

		$action = $this->executePageAction($path, $input, 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$view = $this->getView('selling/campaign', $name);
		$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);
		$template->setData($data);

		return new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template)->body;

	}

	/**
	 * Un second point de retrait actif, par le même chemin que `point()` : repris quand son nom l'est
	 * déjà, l'unique `(structure, name)` survivant à l'archivage.
	 */
	private function otherPoint(\structure\Structure $eStructure): \shop\Point {

		$ePoint = \shop\Point::model()
			->select(\shop\Point::getSelection())
			->whereStructure($eStructure)
			->whereName('zzTest Lavoir')
			->get();

		if($ePoint->notEmpty()) {

			$ePoint['status'] = \shop\Point::ACTIVE;
			\shop\PointLib::update($ePoint, ['status']);

			return $ePoint;

		}

		$ePoint = new \shop\Point([
			'structure' => $eStructure,
			'type' => \shop\Point::PLACE,
			'mode' => NULL,
			'slotStart' => NULL,
			'slotEnd' => NULL
		]);

		$fw = new \FailWatch();

		$ePoint->build(\shop\PointLib::getPropertiesCreate()($ePoint), ['name' => 'zzTest Lavoir', 'address' => 'Rue du Lavoir', 'place' => '69670 Vaugneray']);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('point refusé : '.json_encode($fw->get())));

		\shop\PointLib::create($ePoint);

		return $ePoint;

	}

	/** Les fonctionnalités de l'AMAP, posées hors formulaire, que `FeatureTest` éprouve. */
	private function features(\structure\Structure $eStructure, array $features): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		$this->forgetSeed();

	}

	/** Une adhésion sans cotisation : son état suit ses dates, l'échue expire. */
	private function membership(\structure\Structure $eStructure, \selling\Customer $eCustomer, string $startAt, string $endAt): Membership {

		$eMembership = MembershipLib::getNew($eStructure, $eCustomer);
		$eMembership['amount'] = NULL;
		$eMembership['startAt'] = $startAt;
		$eMembership['endAt'] = $endAt;

		MembershipLib::create($eMembership);

		return $eMembership;

	}

	private function duty(Distribution $eDistribution): Duty {

		$eDuty = new Duty([
			'distribution' => $eDistribution,
			'name' => 'zzTest Accueil',
			'places' => 3
		]);

		DutyLib::create($eDuty);

		return DutyLib::getById($eDuty['id']);

	}

	private function signup(Duty $eDuty, \selling\Customer $eCustomer): void {

		$eVolunteer = VolunteerLib::getNew($eDuty);
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

	}

	/** Une campagne de cette source, telle que la page de création la prépare avant `build()`. */
	private function campaign(\structure\Structure $eStructure, ?string $source, ?int $sourceContract = NULL, ?int $sourceDistribution = NULL, ?int $sourcePoint = NULL): \selling\Campaign {

		return new \selling\Campaign([
			'structure' => $eStructure,
			'source' => $source,
			'sourceGroup' => new \selling\CustomerGroup(),
			'sourceShop' => new \shop\Shop(),
			'sourcePeriod' => NULL,
			'sourceContract' => $sourceContract,
			'sourceDistribution' => $sourceDistribution,
			'sourcePoint' => $sourcePoint
		]);

	}

	/** Les adresses des contacts que la page de création vise. */
	private function contacts(array $input): array {

		$action = $this->executePageAction('selling/campaign:create', $input, 'GET');

		$this->assertEquals(\DynamicAction::class, get_class($action), 'la page de création ne s\'ouvre pas');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$emails = $data->e['cContact']->getColumn('email');
		sort($emails);

		return $emails;

	}

	/** Les adresses de la famille, telles que la campagne les lit. */
	private function emails(\structure\Structure $eStructure, string $source, ?int $sourceContract = NULL, ?int $sourceDistribution = NULL, ?int $sourcePoint = NULL): array {
		return \selling\CampaignLib::getAmapEmails($this->campaign($eStructure, $source, $sourceContract, $sourceDistribution, $sourcePoint));
	}

	private function sorted(array $values): array {

		sort($values);

		return $values;

	}

	/**
	 * Une heure à trois jours, que la campagne ne refuse pas pour trop proche. Toutes les campagnes d'une
	 * méthode la partagent, donc la même semaine.
	 */
	private function scheduledAt(): string {
		return date('Y-m-d 10:00:00', \Clock::shift('NOW + 3 DAY'));
	}

	/** Les destinataires et la date d'une campagne, par la chaîne de validation de la page. */
	private function build(\selling\Campaign $eCampaign, array $to, ?string $scheduledAt = NULL): \FailWatch {

		$fw = new \FailWatch();

		$eCampaign->build(['scheduledAt', 'to'], [
			'scheduledAt' => $scheduledAt ?? $this->scheduledAt(),
			'to' => $to
		]);

		return $fw;

	}

	/**
	 * Une campagne limitée qui porte `$scheduled` envois dans la semaine. Sans `build()` ni Lib : `build()`
	 * vérifierait que chaque adresse est un contact et le Lib recompterait `scheduled` sur elles, alors que
	 * le décor ne veut que le compte, aussi grand que la limite.
	 */
	private function saturate(\structure\Structure $eStructure, string $scheduledAt, int $scheduled): \selling\Campaign {

		$eCampaign = new \selling\Campaign([
			'structure' => $eStructure,
			'source' => NULL,
			'to' => [],
			'subject' => 'zzG941 Semaine pleine',
			'content' => '<p>Bonjour</p>',
			'scheduled' => $scheduled,
			'scheduledAt' => $scheduledAt
		]);

		\selling\Campaign::model()->insert($eCampaign);

		return $eCampaign;

	}

	/**
	 * Des e-mails de campagne reçus cette semaine par l'adresse. Sans `SendLib`, qui n'a ni `build()` ni
	 * Lib d'écriture : en dev, elle n'enregistre rien pour une adresse hors de `MailSetting::$devSendOnly`,
	 * que ce test laisse vide.
	 */
	private function received(\structure\Structure $eStructure, string $to, int $count): void {

		$eCampaign = $this->saturate($eStructure, $this->scheduledAt(), 0);

		for($i = 0; $i < $count; $i++) {

			$eEmail = new \mail\Email([
				'structure' => $eStructure,
				'campaign' => $eCampaign,
				'subject' => 'zzG941 Reçu',
				'fromEmail' => '',
				'fromName' => '',
				'to' => $to,
				'hasAttachment' => FALSE,
				'sentAt' => \Clock::datetime()
			]);

			\mail\Email::model()->insert($eEmail);

		}

	}

	/** Les adresses qu'un envoi de cette source écarte pour la limite par contact. */
	private function send(\structure\Structure $eStructure, ?string $source, string $to): array {

		$eCampaign = $this->campaign($eStructure, $source);
		$eCampaign['to'] = [$to];
		$eCampaign['subject'] = 'zzG941 Envoi';
		$eCampaign['content'] = '<p>Bonjour</p>';
		$eCampaign['scheduledAt'] = $this->scheduledAt();

		\selling\CampaignLib::create($eCampaign);

		\selling\CampaignLib::sendRecipients($eCampaign);

		return $eCampaign['limited'];

	}

}
?>
