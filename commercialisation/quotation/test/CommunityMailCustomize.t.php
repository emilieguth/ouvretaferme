<?php
namespace quotation;

/**
 * Les cinq e-mails des relevés qu'un réseau personnalise, et l'e-mail de test (lot L3-mails du
 * chantier mercuriale/ajustements).
 *
 * Ce qui s'y prouve :
 * 1. un envoi réel reprend l'objet et le texte que le réseau a écrits, et le code garde le bouton ;
 * 1 ter. sous le texte du réseau, seule une ferme sans compte lit une phrase, celle de son lien
 *    personnel ;
 * 1 quater. l'aperçu et l'e-mail de test de la demande, de la relance, de l'invitation et de la
 *    confirmation portent l'adresse de la collecte, que le réseau diffuse, et ne la disent pas
 *    personnelle ;
 * 2. l'objet écrit par le réseau est encodé dans le bandeau de l'e-mail ;
 * 3. une confirmation de retrait, sans aucun prix, garde son texte du code ;
 * 4. l'e-mail de test part à l'adresse donnée, marqué comme tel, sans écrire de message des relevés :
 *    ni la relance ni le relevé ne le comptent ;
 * 4 bis. le relevé de test joint le PDF de la collecte terminée qu'il montre, celle de l'exemple ou à
 *    défaut la plus récente dont le relevé peut partir, et sans elle ne joint ni n'annonce aucune pièce ;
 * 5. l'exemple d'un panneau ne se lit que dans les collectes du réseau, à défaut il mène aux relevés
 *    du réseau, et le panneau ne s'ouvre qu'à un groupe aux relevés allumés ;
 * 6. l'action de test refuse un type inconnu, une collecte d'une autre structure et un simple membre.
 *
 * Décor : `CommunityDecorTest`. L'envoi ne s'observe pas sur `mailEmail` : en dev, `SendLib::send()`
 * n'écrit aucune ligne pour une adresse hors de `MailSetting::$devSendOnly`, et l'y ajouter ferait
 * partir un vrai courriel. Le texte se lit donc sur le rendu que l'envoi appelle, avec la
 * personnalisation qu'il relit, et l'envoi lui-même se joue liste vidée, pour ce qu'il écrit. Tout ce
 * qui s'écrit vit dans la transaction de la méthode. Le texte d'un e-mail se lit ici parce qu'il part
 * chez un tiers.
 *
 * Lancement : dev/test package=quotation file=CommunityMailCustomize
 */
class CommunityMailCustomizeTest extends CommunityDecorTest {

	const EMAIL_TEST = 'zztest.personnalisation@example.org';

	const SUBJECT = 'zzTest objet du réseau @reseau';
	const TEMPLATE = "zzTest premier paragraphe du réseau.\n\nzzTest second paragraphe, jusqu'au @fin.";

	private array $devSendOnlyInitial = [];

	public function setUp(): void {

		parent::setUp();

		// Vidée et non laissée à la configuration du poste, qui peut y lister une adresse réelle.
		$this->devSendOnlyInitial = \mail\MailSetting::$devSendOnly;
		\mail\MailSetting::$devSendOnly = [];

	}

	public function tearDown(): void {

		\mail\MailSetting::$devSendOnly = $this->devSendOnlyInitial;

		parent::tearDown();

	}

	/**
	 * 1. Une demande personnalisée part avec le texte du réseau.
	 */
	public function testSendUsesTheNetworkText(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+5 days')), FALSE, 'zzTest collecte personnalisée');
		$this->customize(CommunityMail::CUSTOMIZE_REQUEST, self::SUBJECT, self::TEMPLATE);

		[$subject, , $html] = $this->renderSent($eCollect, CommunityMail::CUSTOMIZE_REQUEST);

		$this->assertEquals('zzTest objet du réseau '.self::NAME_NETWORK, $subject, 'l\'objet est celui du réseau, la variable remplacée');
		$this->assertTrue(str_contains($html, 'zzTest premier paragraphe du réseau.'), 'le texte est celui du réseau');
		$this->assertTrue(str_contains($html, \util\DateUi::numeric($eCollect['endsAt'], \util\DateUi::DATE)), 'avec la date de fin de la collecte');
		$this->assertTrue(str_contains($html, 'https://example.org/zztest-prix'), 'et le bouton du code, vers le lien de la ferme');

		CommunityMailLib::send($this->eStructureNetwork, $eCollect, CommunityMail::REQUEST, [
			['email' => self::EMAIL_TEST, 'url' => 'https://example.org/zztest-prix', 'personal' => FALSE]
		]);

		$this->assertEquals(1, CommunityMail::model()->whereCommunity($this->eStructureNetwork)->count(), 'l\'envoi s\'écrit comme avant');

	}

	/**
	 * 1 bis. Sans personnalisation, l'e-mail part avec le texte par défaut.
	 */
	public function testSendWithoutCustomizationUsesTheDefault(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+5 days')), FALSE, 'zzTest collecte par défaut');

		[$subjectDefault] = MailUi::getCustomizeDefault(CommunityMail::CUSTOMIZE_REMINDER);
		[$subject] = $this->renderSent($eCollect, CommunityMail::CUSTOMIZE_REMINDER);

		$this->assertEquals(str_replace('@reseau', self::NAME_NETWORK, $subjectDefault), $subject, 'l\'objet est celui du code');

		foreach(CommunityMail::CUSTOMIZE_TYPES as $type) {
			[$subject] = new MailUi()->getCustomizedMail($type, CommunityMailLib::getCustomizeExample($this->eStructureNetwork, \structure\CommunityLib::getByStructure($this->eStructureNetwork), $eCollect), ...CommunityMailLib::getCustomized(new \mail\Customize()));
			$this->assertTrue($subject !== '', $type.' : l\'e-mail de test se rend aussi sans personnalisation');
		}

	}

	/**
	 * 1 ter. Sous le texte du réseau, seule une ferme sans compte lit une phrase, celle de son lien
	 * personnel.
	 */
	public function testCallSaysNothingBeyondTheNetworkText(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = new Collect(['id' => NULL, 'name' => 'zzTest collecte', 'endsAt' => date('Y-m-d', \Clock::shift('+5 days'))]);
		$url = 'https://example.org/zztest-prix';

		[, , $htmlMember] = new MailUi()->getCommunityInvitationMail($this->eStructureNetwork, $eCollect, CommunityMail::CUSTOMIZE_REQUEST, $url, FALSE, NULL, 'zzTest texte du réseau.');
		[, , $htmlPersonal] = new MailUi()->getCommunityInvitationMail($this->eStructureNetwork, $eCollect, CommunityMail::CUSTOMIZE_REQUEST, $url, TRUE, NULL, 'zzTest texte du réseau.');

		$this->assertTrue(str_contains($htmlMember, $url) and str_contains($htmlMember, 'zzTest texte du réseau.'), 'le témoin : une ferme inscrite reçoit le texte du réseau et son bouton');
		$this->assertFalse(str_contains($htmlMember, 'ci-dessous'), 'sans phrase sous le texte du réseau');
		$this->assertTrue(str_contains($htmlPersonal, 'ci-dessous'), 'une ferme sans compte garde la phrase de son lien personnel');

	}

	/**
	 * 1 quater. L'aperçu et l'e-mail de test de la demande, de la relance, de l'invitation et de la
	 * confirmation portent l'adresse de la collecte, que le réseau diffuse, et ne la disent pas
	 * personnelle. Le lien d'une ferme invitée et le lien de retour d'une réponse, eux, le sont.
	 */
	public function testCommonLinkIsNotPersonal(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);
		$eCollect = CommunityMailLib::getCustomizeExample($this->eStructureNetwork, $eCommunity, $this->seedCollect(date('Y-m-d', \Clock::shift('+5 days')), FALSE, 'zzTest collecte diffusée'));
		$personal = 'Ce lien vous est personnel';

		[, , $htmlInvitation] = new MailUi()->getCommunityInvitationMail($this->eStructureNetwork, $eCollect, CommunityMail::CUSTOMIZE_INVITATION, ResponseUi::urlInvitation($eCommunity, 'zztest-jeton'), TRUE);
		$this->assertTrue(str_contains($htmlInvitation, $personal), 'le témoin : le lien d\'une ferme invitée est dit personnel');

		[, , $htmlResponse] = new MailUi()->getResponseMail($this->eStructureNetwork, $eCollect, MailUi::EXAMPLE_PRICES, ResponseUi::urlResponse($eCommunity, 'zztest-jeton'), TRUE);
		$this->assertTrue(str_contains($htmlResponse, $personal), 'le témoin : le lien de retour d\'une réponse est dit personnel');

		foreach([CommunityMail::CUSTOMIZE_REQUEST, CommunityMail::CUSTOMIZE_REMINDER, CommunityMail::CUSTOMIZE_INVITATION, CommunityMail::CUSTOMIZE_RESPONSE] as $type) {

			[, , $html] = new MailUi()->getCustomizedMail($type, $eCollect);

			$this->assertTrue(str_contains($html, 'href="'.ResponseUi::urlCollect($eCommunity, $eCollect).'"'), $type.' : l\'aperçu mène à l\'adresse de la collecte');
			$this->assertFalse(str_contains($html, $personal), $type.' : qu\'il ne dit pas personnelle');
			$this->assertFalse(str_contains($this->prepareTest($eCollect, $type)['html'], $personal), $type.' : l\'e-mail de test non plus');

		}

	}

	/**
	 * 2. Ce que le réseau écrit dans l'objet ne devient pas du HTML dans le bandeau.
	 */
	public function testSubjectIsEncodedInTheHero(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = CommunityMailLib::getCustomizeExample($this->eStructureNetwork, \structure\CommunityLib::getByStructure($this->eStructureNetwork), $this->seedCollect(date('Y-m-d', \Clock::shift('+5 days')), FALSE));

		foreach(CommunityMail::CUSTOMIZE_TYPES as $type) {

			[$subject, , $html] = new MailUi()->getCustomizedMail($type, $eCollect, 'zzTest <b>gras</b> & @reseau', 'zzTest <i>texte</i>');

			$this->assertEquals('zzTest <b>gras</b> & '.self::NAME_NETWORK, $subject, $type.' : l\'objet du message reste le texte écrit');
			$this->assertFalse(str_contains($html, '<b>gras</b>'), $type.' : le bandeau ne rend pas la balise de l\'objet');
			$this->assertFalse(str_contains($html, '<i>texte</i>'), $type.' : ni le texte celle du sien');

		}

	}

	/**
	 * 3. Une ferme qui retire tous ses prix reçoit le texte du code, quel que soit celui du réseau.
	 */
	public function testWithdrawalKeepsTheCodeText(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = new Collect(['id' => NULL, 'name' => 'zzTest collecte']);

		[$subject, , $html] = new MailUi()->getResponseMail($this->eStructureNetwork, $eCollect, 0, 'https://example.org/zztest', TRUE, 'zzTest objet', 'zzTest texte du réseau');
		$this->assertFalse(str_contains($html, 'zzTest texte du réseau'), 'un retrait ne reprend pas le texte du réseau');
		$this->assertFalse(str_contains($subject, 'zzTest objet'), 'ni son objet, qui parle de prix reçus');

		[$subject, , $html] = new MailUi()->getResponseMail($this->eStructureNetwork, $eCollect, 3, 'https://example.org/zztest', TRUE, 'zzTest objet', 'zzTest texte du réseau');
		$this->assertTrue(str_contains($html, 'zzTest texte du réseau') and $subject === 'zzTest objet', 'contrôle du contrôle : une réponse avec des prix reprend les deux');

	}

	/**
	 * 4. L'e-mail de test n'écrit aucun message des relevés, personnalisé ou non.
	 */
	public function testTestMailWritesNothing(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+5 days')), TRUE, 'zzTest collecte essai');
		$this->customize(CommunityMail::CUSTOMIZE_REPORT, 'zzTest relevé @date', 'zzTest texte du relevé.');

		[, , $html] = new MailUi()->getCustomizedMail(CommunityMail::CUSTOMIZE_REPORT, CommunityMailLib::getCustomizeExample($this->eStructureNetwork, \structure\CommunityLib::getByStructure($this->eStructureNetwork), $eCollect), ...CommunityMailLib::getCustomized(\mail\CustomizeLib::getByType($this->eStructureNetwork, CommunityMail::CUSTOMIZE_REPORT)));
		$this->assertTrue(str_contains($html, 'zzTest texte du relevé.'), 'le relevé de test reprend le texte du réseau');

		$recent = CommunityMailLib::getRecent($this->eStructureNetwork, $eCollect);
		$reported = CommunityMailLib::getReported($this->eStructureNetwork, $eCollect);

		foreach(CommunityMail::CUSTOMIZE_TYPES as $type) {
			CommunityMailLib::sendTest(CommunityMailLib::getCustomizeExample($this->eStructureNetwork, \structure\CommunityLib::getByStructure($this->eStructureNetwork), $eCollect), $type, self::EMAIL_TEST);
		}

		$this->assertEquals(0, CommunityMail::model()->whereCommunity($this->eStructureNetwork)->count(), 'aucun message des relevés n\'est écrit');
		$this->assertEquals([$recent, $reported], [CommunityMailLib::getRecent($this->eStructureNetwork, $eCollect), CommunityMailLib::getReported($this->eStructureNetwork, $eCollect)], 'ni la relance ni le relevé ne voient l\'adresse');

	}

	/**
	 * 4 bis. Depuis une collecte ouverte, le relevé de test se rend sur la dernière collecte terminée et
	 * joint son PDF ; depuis une collecte terminée, sur elle, même quand une plus récente publie aussi.
	 */
	public function testReportTestJoinsTheReport(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

		$eCollectOpen = $this->seedCollect(date('Y-m-d', \Clock::shift('+5 days')), TRUE, 'zzTest collecte ouverte');
		$eCollectFirst = $this->seedClosedCollect('zzTest collecte terminée une');
		$eCollectSecond = $this->seedClosedCollect('zzTest collecte terminée deux');

		$this->freeze($eCollectFirst);
		$this->freeze($eCollectSecond);

		$this->customize(CommunityMail::CUSTOMIZE_REPORT, 'zzTest relevé @date', 'zzTest relevé de @collecte.');

		$sent = $this->prepareTest(CommunityMailLib::getCustomizeExample($this->eStructureNetwork, $eCommunity, $eCollectOpen));

		$this->assertEquals(1, count($sent['attachments']), 'le relevé de test porte une pièce');
		$this->assertEquals(
			[PdfLib::getCommunityFilename($eCommunity, $eCollectSecond->getValuationDate(), PdfLib::COMMUNITY), 'application/pdf'],
			[$sent['attachments'][0]['name'], $sent['attachments'][0]['type']],
			'le PDF du relevé, au nom que reçoivent les fermes'
		);
		$this->assertTrue(str_contains($sent['html'], 'zzTest relevé de zzTest collecte terminée deux.'), 'le texte est rendu sur la collecte terminée la plus récente, pas sur la collecte ouverte');

		$sent = $this->prepareTest(CommunityMailLib::getCustomizeExample($this->eStructureNetwork, $eCommunity, $eCollectFirst));

		$this->assertEquals(1, count($sent['attachments']), 'depuis une collecte terminée, la pièce est là aussi');
		$this->assertTrue(str_contains($sent['html'], 'zzTest relevé de zzTest collecte terminée une.'), 'et le texte est celui de cette collecte');

	}

	/**
	 * 4 ter. Sans collecte terminée dont le relevé publie un prix, le relevé de test ne joint aucune pièce
	 * et n'en annonce aucune.
	 */
	public function testReportTestWithoutReportAnnouncesNothing(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

		$eCollectOpen = $this->seedCollect(date('Y-m-d', \Clock::shift('+5 days')), TRUE, 'zzTest collecte ouverte');
		$this->seedClosedCollect('zzTest collecte terminée sans prix');

		$eCollectExample = CommunityMailLib::getCustomizeExample($this->eStructureNetwork, $eCommunity, $eCollectOpen);

		$sent = $this->prepareTest($eCollectExample);

		$this->assertEquals([], $sent['attachments'], 'aucune pièce');

		[, , $htmlAnnounced] = new MailUi()->getCustomizedMail(CommunityMail::CUSTOMIZE_REPORT, $eCollectExample);
		[, , $htmlSilent] = new MailUi()->getCustomizedMail(CommunityMail::CUSTOMIZE_REPORT, $eCollectExample, withAttachment: FALSE);

		$this->assertTrue($htmlAnnounced !== $htmlSilent, 'contrôle du contrôle : l\'annonce de la pièce change l\'e-mail');
		$this->assertEquals($htmlSilent, $sent['html'], 'l\'e-mail parti n\'annonce aucune pièce');

	}

	/**
	 * 5. L'exemple du panneau se lit dans les collectes du réseau, jamais dans celles d'une autre structure.
	 */
	public function testExampleStaysInTheNetwork(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollectOwn = $this->seedCollect(date('Y-m-d', \Clock::shift('+5 days')), FALSE, 'zzTest collecte du réseau');
		$eCollectForeign = $this->seedForeignCollect();

		$example = \mail\CustomizeTypeLib::get(CommunityMail::CUSTOMIZE_REQUEST)['example'];

		$this->assertTrue($example($this->eStructureNetwork, new \shop\Shop(), $eCollectOwn['id'])->is($eCollectOwn), 'la collecte du réseau sert d\'exemple');

		$eCollect = $example($this->eStructureNetwork, new \shop\Shop(), $eCollectForeign['id']);

		$this->assertFalse($eCollect->is($eCollectForeign), 'une collecte d\'une autre structure n\'en sert pas');
		$this->assertTrue($eCollect['community']->is($this->eStructureNetwork), 'l\'exemple reste une collecte du réseau');

	}

	/**
	 * 5 ter. Un réseau sans aucune collecte reçoit un e-mail de test dont le bouton mène à ses relevés.
	 * Le relevé n'a pas de bouton.
	 */
	public function testExampleWithoutCollectLinksToTheNetwork(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);
		$eCollect = CommunityMailLib::getCustomizeExample($this->eStructureNetwork, $eCommunity, new Collect());

		$this->assertFalse($eCollect->exists(), 'l\'exemple est fabriqué');

		foreach(CommunityMail::CUSTOMIZE_TYPES as $type) {
			[, , $html] = new MailUi()->getCustomizedMail($type, $eCollect);
			$this->assertEquals($type !== CommunityMail::CUSTOMIZE_REPORT, str_contains($html, 'href="'.ResponseUi::urlCommunity($eCommunity).'"'), $type.' : le bouton mène à la page des relevés du réseau, sauf dans le relevé, qui n\'en a pas');
		}

	}

	/**
	 * 5 bis. Le panneau ne s'ouvre qu'à un groupe aux relevés allumés, qu'il reçoit réduit à son identifiant.
	 */
	public function testAcceptReadsTheGroup(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$accept = \mail\CustomizeTypeLib::get(CommunityMail::CUSTOMIZE_REPORT)['accept'];

		$this->assertTrue($accept(new \structure\Structure(['id' => $this->eStructureNetwork['id']])), 'le réseau aux relevés allumés personnalise ses e-mails');
		$this->assertFalse($accept(new \structure\Structure(['id' => $this->producers[self::NAME_PRODUCER_FIRST]['id']])), 'une ferme non');

	}

	/**
	 * 6. L'action de test.
	 */
	public function testTestMailAction(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+5 days')), FALSE, 'zzTest collecte action');
		$eCollectForeign = $this->seedForeignCollect();

		$input = ['id' => $this->eStructureNetwork['id'], 'type' => CommunityMail::CUSTOMIZE_REQUEST];

		$this->assertEquals(\NotExpectedAction::class, $this->callTestMail($this->eUserAdmin, ['type' => 'shop-open'] + $input), 'un type d\'un autre package est refusé');
		$this->assertEquals(\NotExpectedAction::class, $this->callTestMail($this->eUserAdmin, ['type' => CommunityMail::REQUEST] + $input), 'comme une valeur de CommunityMail.type');
		$this->assertEquals(\NotExpectedAction::class, $this->callTestMail($this->eUserAdmin, $input + ['collect' => $eCollectForeign['id']]), 'une collecte d\'une autre structure est refusée');
		$this->assertTrue($this->callTestMail($this->eUserMember, $input) !== \ViewAction::class, 'un simple membre n\'envoie rien');

		$this->assertEquals(\ViewAction::class, $this->callTestMail($this->eUserAdmin, $input + ['collect' => $eCollect['id']]), 'l\'administrateur envoie sur sa collecte');
		$this->assertEquals(\ViewAction::class, $this->callTestMail($this->eUserAdmin, $input), 'et sans collecte, depuis l\'onglet E-mails');

		$this->assertEquals(0, CommunityMail::model()->whereCommunity($this->eStructureNetwork)->count(), 'sans écrire de message des relevés');

	}

	/**
	 * L'e-mail de test tel que `sendTest()` le remettrait, le relevé par défaut, la remise remplacée par
	 * un double : rien ne part.
	 */
	private function prepareTest(Collect $eCollect, string $type = CommunityMail::CUSTOMIZE_REPORT): array {

		$libSend = new class extends \mail\SendLib {

			public array $delivered = [];

			protected static function getDevSendOnly(): array {
				return [CommunityMailCustomizeTest::EMAIL_TEST];
			}

			protected function deliver(): void {
				$this->delivered[] = ['attachments' => $this->attachments, 'html' => $this->bodyHtml];
			}

		};

		CommunityMailLib::prepareTestMail($libSend, $eCollect, $type, self::EMAIL_TEST)->send();

		$this->assertEquals(1, count($libSend->delivered), 'un e-mail de test remis');

		return $libSend->delivered[0];

	}

	/**
	 * Une collecte terminée, l'état d'où le relevé part : l'échéance à demain, `build()` refusant une
	 * échéance passée, puis la clôture, comme un réseau qui termine avant la date.
	 */
	private function seedClosedCollect(string $name): Collect {

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+1 day')), TRUE, $name);

		CollectLib::close($eCollect);

		return CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

	}

	/**
	 * Les prix gelés d'une collecte, sur une cotation de base, comme `CommunityReportTest::freeze()` :
	 * `CollectLib::freeze()` gèlerait toutes les collectes de la base.
	 */
	private function freeze(Collect $eCollect): void {

		$eQuotation = $this->getQuotationBaseActive();

		$eQuotation['resultPrivate'] = ['n' => 5, 'price' => 3.0, 'median' => 3.0, 'min' => 2.0, 'max' => 4.0, 'lowest' => 1.0, 'highest' => 6.0];
		$eQuotation['resultPro'] = NULL;

		CollectPriceLib::freezeCollect($eCollect, [(string)$eCollect['community']['id'] => [Reference::ALL => new \Collection([$eQuotation['id'] => $eQuotation])]], FALSE);

	}

	private function customize(string $type, string $subject, string $template): void {

		// Le panneau de base/mail écrit ces lignes après build() ; le test veut exactement ce texte.
		\mail\CustomizeLib::create(new \mail\Customize([
			'structure' => $this->eStructureNetwork,
			'type' => $type,
			'shop' => new \shop\Shop(),
			'subject' => $subject,
			'template' => $template,
		]));

	}

	/**
	 * L'e-mail tel que `CommunityMailLib::send()` le rend : la personnalisation relue, puis le rendu.
	 */
	private function renderSent(Collect $eCollect, string $type): array {

		$eCustomize = \mail\CustomizeLib::getByType($this->eStructureNetwork, $type);

		return new MailUi()->getCommunityInvitationMail($this->eStructureNetwork, $eCollect, $type, 'https://example.org/zztest-prix', FALSE, ...CommunityMailLib::getCustomized($eCustomize));

	}

	/**
	 * Une collecte rattachée à une ferme du décor : une structure qui n'est pas le réseau.
	 */
	private function seedForeignCollect(): Collect {

		$eCollect = new Collect([
			'community' => $this->producers[self::NAME_PRODUCER_FIRST],
			'name' => 'zzTest collecte étrangère',
			'endsAt' => date('Y-m-d', \Clock::shift('+5 days')),
			'requestedAt' => NULL,
		]);

		// Sans build(), qui vérifierait un nom et une échéance posés valides ici. Il ne voit pas `community`,
		// que CollectLib::open() pose depuis le réseau de l'adresse : une collecte d'une ferme ne s'obtient
		// que par le Lib, et c'est elle que le test veut.
		CollectLib::create($eCollect);

		return $eCollect;

	}

	private function callTestMail(\user\User $eUser, array $input): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		$this->forgetMemoization();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'quotation/community:doTestMail'), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($this->eUserInitial);
			$this->forgetMemoization();
		}

	}

}
?>
