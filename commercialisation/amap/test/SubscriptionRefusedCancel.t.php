<?php
namespace amap;

/**
 * L'annulation que le producteur a refusée (souscription-tenue, L4), close par le refus
 * (refus-sans-suite, le 04/12) : la souscription continue, le bureau n'a rien à régler, et le
 * refus se lit en constat sur la fiche de la souscription, des deux côtés.
 *
 * Ce qui s'y prouve :
 * 1. le refus clôt la demande : la souscription reste signée, l'accueil du bureau n'a plus de bloc des
 *    refus, et les deux gestes du bureau n'ont plus de route ;
 * 1 bis. le refus part par e-mail à l'adhérent seul, avec le mot du producteur, et rien au bureau
 *    (décision du 05/12, refus-sans-suite-2) ;
 * 2. le bureau lit le refus et le mot du producteur sur la fiche du collectif, le producteur le relit
 *    sur la sienne, sans aucun geste ;
 * 3. côté collectif, le refus ne se lit que par le bureau : le référent désigné de ce producteur ouvre
 *    la fiche sans lui, le référent d'un autre producteur et l'adhérent n'ouvrent pas la fiche ;
 * 4. rien ne se lit tant que le producteur n'a pas répondu ;
 * 5. une fois la dernière distribution passée, la fiche n'a plus de date et se rend.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de 20 semaines à 12,50 € le panier réglée par la
 * cagnotte, comme `SubscriptionCancelRequest`. Le référent est le compte `userEmployee`.
 *
 * Lancement : dev/test package=amap file=SubscriptionRefusedCancel
 */
class SubscriptionRefusedCancelTest extends SubscriptionFixtureTest {

	const string EMAIL_MEMBER = 'zztest-refus-adherent@example.org';

	const string REASON = 'Je préfère en parler avec elle';

	private array $devSendOnly = [];

	public function setUp(): void {

		parent::setUp();

		// Aucun courriel réel : la demande au producteur passe par `SendLib`, et une adresse du décor peut
		// figurer dans la liste du poste.
		$this->devSendOnly = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnly;

		parent::tearDown();

	}

	public function testTheRefusalClosesTheRequest(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eCustomer, $eSubscription] = $this->cancelScene();

		$this->requested($eCustomer, $eSubscription);

		$eSubscriptionRequest = $this->refused(SubscriptionRequestLib::getWaitingBySubscription($eSubscription));

		$eSubscriptionRequestRead = SubscriptionRequestLib::getById($eSubscriptionRequest['id'], SubscriptionRequest::getSelection());

		$this->assertEquals([SubscriptionRequest::REFUSED, self::REASON], [$eSubscriptionRequestRead['status'], $eSubscriptionRequestRead['refusedReason']], 'le refus ne clôt pas la demande avec le mot du producteur');
		$this->assertEquals(Subscription::SIGNED, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'le refus résilie la souscription');

		$this->assertFalse(array_key_exists('amap-refusals', DashboardLib::getBlocks()), 'l\'accueil du bureau garde un bloc des refus');

		$this->connect(self::USER);

		// Les deux gestes du bureau n'ont plus de route : un formulaire ouvert avant le retrait ne trouve
		// rien, et la souscription reste signée.
		foreach(['doKeep', 'doDeduct'] as $route) {
			$this->assertTrue(in_array($this->executePage('amap/subscriptionRequest:'.$route, ['id' => $eSubscriptionRequest['id']])[0], [\ReloadAction::class, \FailAction::class], TRUE) === FALSE, 'le geste '.$route.' du bureau répond encore');
		}

		$this->assertEquals(Subscription::SIGNED, SubscriptionLib::getById($eSubscription['id'], ['status'])['status'], 'un geste retiré du bureau a résilié la souscription');

	}

	/**
	 * L'e-mail de son retrait a dit à l'adhérent que le producteur lui répondrait : le refus le lui
	 * apprend, avec le mot du producteur. Le bureau, qui le lit sur la fiche, ne reçoit rien.
	 */
	public function testTheRefusalWritesToTheMemberOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eCustomer, $eSubscription] = $this->cancelScene();

		$this->requested($eCustomer, $eSubscription);

		// En dev, un e-mail ne s'enregistre que si son adresse est dans `MailSetting::$devSendOnly` : y
		// entrent l'adhérent et chaque adresse du bureau (l'AMAP, les membres de son équipe), puis celle du
		// producteur, pour qu'un envoi à l'une d'elles se voie. Les requêtes HTTP fermées, le fournisseur
		// n'est jamais appelé, comme dans `MembershipRequestCollectionTest`.
		$eStructureAmap = $eContract['producer']['amap'];

		$emailsBureau = \user\User::model()
			->join(\structure\Member::model(), 'm1.id = m2.user')
			->where('m2.structure', $eStructureAmap)
			->where('m1.email IS NOT NULL')
			->getColumn('email');

		$emailsBureau[] = \structure\StructureLib::getById($eStructureAmap['id'], ['legalEmail'])['legalEmail'];
		$emailsBureau[] = \structure\StructureLib::getById($eContract['producer']['producer']['id'], ['legalEmail'])['legalEmail'];

		$emailsBureau = array_map(mb_strtolower(...), array_filter($emailsBureau));

		$this->assertTrue($emailsBureau !== [], 'témoin : le bureau n\'a aucune adresse');

		\mail\MailSetting::$devSendOnly = array_merge([self::EMAIL_MEMBER], $emailsBureau);
		\util\CurlLib::setLocked(TRUE);
		set_error_handler(fn(int $code, string $message): bool => str_contains($message, 'HTTP requests are locked'));

		$emailLast = (int)\mail\Email::model()->getValue(new \Sql('MAX(id)', 'int'));

		try {
			$this->refused(SubscriptionRequestLib::getWaitingBySubscription($eSubscription));
		} finally {
			restore_error_handler();
			\util\CurlLib::setLocked(FALSE);
		}

		$cEmail = \mail\Email::model()
			->select(['to', 'html'])
			->where('id', '>', $emailLast)
			->getCollection();

		$this->assertEquals(1, $cEmail->count(), 'le refus de l\'annulation ne part pas en un seul e-mail');

		$htmls = $cEmail->getColumn('html', 'to');

		// Une seule adresse, celle de l'adhérent : ni le bureau, ni l'AMAP, ni le producteur ne reçoivent le refus.
		$this->assertEquals([self::EMAIL_MEMBER], array_keys($htmls), 'le refus de l\'annulation ne part pas à l\'adhérent seul');
		$this->assertTrue(str_contains($htmls[self::EMAIL_MEMBER] ?? '', encode(self::REASON)), 'l\'e-mail du refus ne porte pas le mot du producteur');

	}

	public function testBothSheetsSayTheRefusalWithoutGesture(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eCustomer, $eSubscription] = $this->refusedScene();

		$this->connect(self::USER);

		$data = $this->prepared($this->urlCollective($eContract, $eSubscription));

		$this->assertTrue($data->bureau, 'témoin : le compte du bureau n\'est pas lu comme le bureau');

		$eSubscriptionRequest = $data->eSubscriptionRequestRefusedCancel;

		if($eSubscriptionRequest->empty()) {
			$this->assertFail('le bureau ne lit pas l\'annulation refusée sur la fiche');
			return;
		}

		$html = new SubscriptionRequestUi()->getCollective($data->eSubscription, $eSubscriptionRequest, $data->cSubscriptionRequest);

		$this->assertTrue(str_contains($html, encode(self::REASON)), 'la fiche du bureau ne porte pas le mot du producteur');
		$this->assertTrue($eSubscriptionRequest['eDistributionLast']->notEmpty(), 'la fiche du bureau ne prépare pas jusqu\'à quand la souscription continue');
		$this->assertFalse(str_contains($html, 'subscriptionRequest:do'), 'la fiche du bureau offre encore un geste sur le refus');

		$this->connect($this->userProducer);

		$data = $this->prepared($this->urlProducer($eContract, $eSubscription));

		$this->assertTrue($data->eSubscriptionRequestRefusedCancel->is($eSubscriptionRequest), 'le producteur ne relit pas son refus sur sa fiche');

		$html = new SubscriptionRequestUi()->getRefusedProducer($data->eSubscriptionRequestRefusedCancel);

		$this->assertTrue(str_contains($html, encode(self::REASON)) and str_contains($html, 'subscriptionRequest:do') === FALSE, 'la fiche du producteur ne relit pas son mot, ou offre un geste');

	}

	public function testOnlyTheBureauReadsItOnTheCollectiveSide(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eCustomer, $eSubscription] = $this->refusedScene();

		$url = $this->urlCollective($eContract, $eSubscription);

		// Le référent de ce producteur ouvre la fiche, mais le refus se lit par le bureau seul.
		$this->designate($eContract['producer']);

		$data = $this->prepared($url);

		$this->assertFalse($data->bureau, 'témoin : le référent désigné est lu comme le bureau');
		$this->assertTrue($data->eSubscriptionRequestRefusedCancel->empty(), 'le référent désigné lit le refus que le bureau a demandé');

		// Le référent d'un autre producteur de l'AMAP n'ouvre pas cette fiche.
		$this->revoke($eContract['producer']);
		$this->designate($this->link($this->structureSecond));

		$this->assertTrue($this->executePage($url, [], 'GET')[0] !== \DynamicAction::class, 'le référent d\'un autre producteur ouvre la fiche du refus');

		// L'adhérent n'ouvre aucune des deux fiches.
		$this->connect($eCustomer['user']['id']);

		$this->assertTrue($this->executePage($url, [], 'GET')[0] !== \DynamicAction::class, 'l\'adhérent ouvre la fiche du collectif');
		$this->assertTrue($this->executePage($this->urlProducer($eContract, $eSubscription), [], 'GET')[0] !== \DynamicAction::class, 'l\'adhérent ouvre la fiche du producteur');

	}

	public function testNothingIsReadBeforeTheAnswer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eCustomer, $eSubscription] = $this->cancelScene();

		$this->requested($eCustomer, $eSubscription);

		$this->assertEquals([TRUE, TRUE], $this->readBothSides($eContract, $eSubscription), 'une annulation qui attend le producteur se lit comme refusée');

		$this->refused(SubscriptionRequestLib::getWaitingBySubscription($eSubscription));

		$this->assertEquals([FALSE, FALSE], $this->readBothSides($eContract, $eSubscription), 'le refus ne se lit pas sur les deux fiches');

	}

	/**
	 * Une fois la dernière distribution passée, la fiche n'a plus de date jusqu'où la souscription est
	 * livrée : elle se rend sans lire une dernière distribution absente.
	 */
	public function testTheSheetHasNoDateOnceTheLastDistributionIsPast(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eCustomer, $eSubscription] = $this->refusedScene();

		$this->setClock('2030-01-01 08:00:00');

		$this->connect(self::USER);

		$data = $this->prepared($this->urlCollective($eContract, $eSubscription));

		$this->assertTrue($data->eSubscriptionRequestRefusedCancel['eDistributionFirst']->empty(), 'la fiche garde une distribution à venir après la dernière');

		$html = new SubscriptionRequestUi()->getCollective($data->eSubscription, $data->eSubscriptionRequestRefusedCancel, $data->cSubscriptionRequest);

		$this->assertTrue($html !== '', 'la fiche sans livraison à venir ne se rend pas');

	}

	/** La souscription d'un adhérent qui a un compte, comme celle de `SubscriptionCancelRequest`. */
	private function cancelScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 20, privatePrice: 12.5);

		$this->tune($eContract, ['paymentMode' => Contract::WALLET]);

		$eCustomer = $this->customer($eStructureAmap, 'Léa', $this->seedUser(self::EMAIL_MEMBER, 'Adhérent'), self::EMAIL_MEMBER);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 2)).' 08:00:00');

		return [
			ContractLib::getById($eContract['id'], Contract::getSelection()),
			\selling\CustomerLib::getById($eCustomer['id']),
			SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection())
		];

	}

	/** La souscription retirée par le bureau, puis l'annulation refusée par le producteur. */
	private function refusedScene(): array {

		[$eContract, $eCustomer, $eSubscription] = $this->cancelScene();

		$this->requested($eCustomer, $eSubscription);

		$eSubscriptionRequest = $this->refused(SubscriptionRequestLib::getWaitingBySubscription($eSubscription));

		return [$eContract, $eCustomer, $eSubscription, $eSubscriptionRequest];

	}

	/** Le retrait par la page, au nom du bureau, qui demande l'annulation de la souscription. */
	private function requested(\selling\Customer $eCustomer, Subscription $eSubscription): void {

		$this->connect(self::USER);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doRetire', ['id' => $eCustomer['id'], 'notify' => 0, 'leave' => [$eSubscription['id'] => CustomerLib::LEAVE_CANCEL]]), 'témoin : le retrait est refusé');

	}

	private function refused(SubscriptionRequest $eSubscriptionRequest): SubscriptionRequest {

		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscriptionRequest:doRefuse', ['id' => $eSubscriptionRequest['id'], 'refusedReason' => self::REASON]), 'témoin : le producteur ne refuse pas l\'annulation');

		return $eSubscriptionRequest;

	}

	/** Si chaque fiche est sans refus, celle du bureau puis celle du producteur. */
	private function readBothSides(Contract $eContract, Subscription $eSubscription): array {

		$this->connect(self::USER);
		$collective = $this->prepared($this->urlCollective($eContract, $eSubscription))->eSubscriptionRequestRefusedCancel->empty();

		$this->connect($this->userProducer);
		$producer = $this->prepared($this->urlProducer($eContract, $eSubscription))->eSubscriptionRequestRefusedCancel->empty();

		return [$collective, $producer];

	}

	/** Désigne le compte `userEmployee` référent de ce rattachement, puis le connecte. */
	private function designate(Producer $eProducer): void {

		ReferentLib::create(new Referent([
			'producer' => $eProducer,
			'user' => $this->getUser($this->userEmployee)
		]));

		$this->connect($this->userEmployee);

	}

	private function revoke(Producer $eProducer): void {
		ReferentLib::delete(Referent::model()->select(Referent::getSelection())->whereProducer($eProducer)->whereUser($this->getUser($this->userEmployee))->get());
	}

	private function urlCollective(Contract $eContract, Subscription $eSubscription): string {
		return 'ferme/'.$eContract['producer']['amap']['id'].'/producteurs/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id'];
	}

	private function urlProducer(Contract $eContract, Subscription $eSubscription): string {
		return 'ferme/'.$eContract['producer']['producer']['id'].'/amap/'.$eContract['producer']['id'].'/souscriptions/'.$eSubscription['id'];
	}

	/** Ce que la page de la fiche prépare pour sa vue. */
	private function prepared(string $url): \stdClass {

		$action = $this->executePageAction($url, [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

}
?>
