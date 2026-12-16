<?php
namespace amap;

/**
 * La relance d'adhésion avant l'échéance (lot D5) : le cron `amap/cron/membership:remind`, les
 * deux réglages de la page Cotisation, l'e-mail et la date de relance que lit la fiche de l'adhérent.
 *
 * Ce qui s'y prouve :
 *
 * 1. une adhésion saisie avant sa fenêtre est relancée quand la fenêtre s'ouvre, et une seule fois ;
 * 2. une adhésion saisie dans sa fenêtre, un adhérent sans e-mail ou retiré : aucune relance et
 *    `renewEmailedAt` reste NULL, donc un e-mail ajouté ensuite relance au passage suivant ;
 * 3. les bords : fenêtre pas encore ouverte, délai réglé, adhésion suivie d'une autre, adhésion qui
 *    n'est pas valide, relance coupée, cotisation éteinte, autre AMAP, AMAP fermée, expiration du
 *    même jour ;
 * 4. la personnalisation de l'e-mail : titre et contenu enregistrés, valeurs des variables, titre
 *    vidé enregistré NULL, « Réinitialiser » ;
 * 5. les deux champs de la page Cotisation, et le délai gardé quand la relance est coupée ; la section
 *    de l'e-mail sous le formulaire, son exemple (la dernière adhésion, ou une adhésion fictive sans
 *    rien écrire) et « Réinitialiser » une fois l'e-mail personnalisé ;
 * 6. la date de relance que la fiche de l'adhérent dit sur la ligne de l'adhésion relancée, qui reste
 *    après le renouvellement.
 *
 * L'envoi se lit sur `renewEmailedAt`, écrit juste après `SendLib::send()`, et sur le compte que rend
 * `remind()` : en dev, `send()` n'écrit rien pour une adresse hors de `MailSetting::$devSendOnly`, et
 * l'y ajouter ferait partir un vrai e-mail.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). `remind()` parcourt toutes les AMAP
 * de la base : les assertions ne portent que sur les adhésions posées par la méthode.
 *
 * Lancement : dev/test package=amap file=MembershipRemind
 */
class MembershipRemindTest extends AmapFixtureTest {

	public function setUp(): void {

		$this->forgetSeed();

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->forgetSeed();

	}

	protected function getTransactionModel(): \ModuleModel {
		return Membership::model();
	}

	public function testRemindedOnceWhenTheWindowOpens(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare();
		$eCustomer = $this->createCustomer($eStructure, 'Anouk', 'zztest.anouk@example.org');

		$eMembership = $this->insertMembership($eStructure, $eCustomer, Membership::VALID, $this->inDays(30), $this->inDays(-10));

		$this->assertEquals([$eMembership['id']], $this->getRemindable($eStructure)->getIds(), 'saisie à J-40, la fenêtre s\'ouvre à J-30');

		$this->assertTrue(MembershipLib::remind() >= 1, 'le cron envoie');

		$remindedAt = $this->readRenewEmailedAt($eMembership);

		$this->assertTrue($remindedAt !== NULL and str_starts_with($remindedAt, \Clock::date()), 'la relance est datée du jour : '.var_export($remindedAt, TRUE));

		MembershipLib::remind();

		$this->assertEquals($remindedAt, $this->readRenewEmailedAt($eMembership), 'le second passage ne relance pas');
		$this->assertTrue($this->getRemindable($eStructure)->empty(), 'plus rien à relancer');

	}

	public function testAClosedAmapIsNotReminded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare();
		$eCustomer = $this->createCustomer($eStructure, 'Fanny', 'zztest.fanny@example.org');

		$eMembership = $this->insertMembership($eStructure, $eCustomer, Membership::VALID, $this->inDays(30), $this->inDays(-10));

		// Sans `StructureLib::close()` : la fermeture finirait l'AMAP, dont rien ne court, et couperait
		// ses adhésions. Seul le statut que lit la relance est éprouvé.
		\structure\Structure::model()->update($eStructure, ['status' => \structure\Structure::CLOSED]);

		MembershipLib::remind();

		$this->assertEquals(NULL, $this->readRenewEmailedAt($eMembership), 'une AMAP fermée relance ses adhérents');

		\structure\Structure::model()->update($eStructure, ['status' => \structure\Structure::ACTIVE]);

		MembershipLib::remind();

		$this->assertTrue($this->readRenewEmailedAt($eMembership) !== NULL, 'témoin : rouverte, l\'AMAP ne relance pas');

	}

	public function testNoReminderInsideTheWindowOrWithoutEmail(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare();

		// Saisie à J-10 : la fenêtre était déjà ouverte
		$eCustomerLate = $this->createCustomer($eStructure, 'Basile', 'zztest.basile@example.org');
		$eMembershipLate = $this->insertMembership($eStructure, $eCustomerLate, Membership::VALID, $this->inDays(10), \Clock::datetime());

		// Saisie le jour où sa fenêtre s'ouvre, à une heure passée
		$eCustomerOpening = $this->createCustomer($eStructure, 'Capucine', 'zztest.capucine@example.org');
		$eMembershipOpening = $this->insertMembership($eStructure, $eCustomerOpening, Membership::VALID, $this->inDays(30), \Clock::date().' 00:00:01');

		// Sans e-mail, puis retiré
		$eCustomerNoEmail = $this->createCustomer($eStructure, 'Dorian', NULL);
		$eMembershipNoEmail = $this->insertMembership($eStructure, $eCustomerNoEmail, Membership::VALID, $this->inDays(20), $this->inDays(-60));

		$eCustomerInactive = $this->createCustomer($eStructure, 'Elsa', 'zztest.elsa@example.org');
		\selling\Customer::model()->update($eCustomerInactive, ['status' => \selling\Customer::INACTIVE]);
		$eMembershipInactive = $this->insertMembership($eStructure, $eCustomerInactive, Membership::VALID, $this->inDays(20), $this->inDays(-60));

		$this->assertEquals([$eMembershipNoEmail['id'], $eMembershipInactive['id']], $this->getRemindable($eStructure)->getIds(), 'saisies dans leur fenêtre, les deux premières ne sont même pas lues');

		MembershipLib::remind();

		foreach([$eMembershipLate, $eMembershipOpening, $eMembershipNoEmail, $eMembershipInactive] as $eMembership) {
			$this->assertEquals(NULL, $this->readRenewEmailedAt($eMembership), 'aucune ligne écrite pour l\'adhésion '.$eMembership['id']);
		}

		// L'e-mail ajouté dans la fenêtre relance au passage suivant
		\selling\Customer::model()->update($eCustomerNoEmail, ['email' => 'zztest.dorian@example.org']);

		MembershipLib::remind();

		$this->assertTrue($this->readRenewEmailedAt($eMembershipNoEmail) !== NULL, 'l\'e-mail posé, la relance part');
		$this->assertEquals(NULL, $this->readRenewEmailedAt($eMembershipInactive), 'un adhérent retiré n\'est jamais relancé');

	}

	public function testWindowAndScope(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare(days: 20);

		$eCustomer = $this->createCustomer($eStructure, 'Félix', 'zztest.felix@example.org');
		$eMembershipClosed = $this->insertMembership($eStructure, $eCustomer, Membership::VALID, $this->inDays(21), $this->inDays(-60));

		$this->assertTrue($this->getRemindable($eStructure)->empty(), 'à J-21 avec un délai de 20 jours, la fenêtre n\'est pas ouverte');

		$this->prepare();

		$this->assertEquals([$eMembershipClosed['id']], $this->getRemindable($eStructure)->getIds(), 'avec un délai de 30 jours, elle l\'est');

		// Suivie d'une adhésion valide du même adhérent
		$eCustomerRenewed = $this->createCustomer($eStructure, 'Gaspard', 'zztest.gaspard@example.org');
		$this->insertMembership($eStructure, $eCustomerRenewed, Membership::VALID, $this->inDays(10), $this->inDays(-300));
		$this->insertMembership($eStructure, $eCustomerRenewed, Membership::VALID, $this->inDays(375), \Clock::datetime());

		// Ni valide, ni expirée
		$eCustomerOther = $this->createCustomer($eStructure, 'Inès', 'zztest.ines@example.org');
		$this->insertMembership($eStructure, $eCustomerOther, Membership::CANCELED, $this->inDays(10), $this->inDays(-300));
		$this->insertMembership($eStructure, $eCustomerOther, Membership::EXPIRED, $this->inDays(-1), $this->inDays(-300));

		$this->assertEquals([$eMembershipClosed['id']], $this->getRemindable($eStructure)->getIds(), 'une adhésion suivie d\'une autre, annulée ou expirée n\'est pas relancée');

		// Une adhésion valide dont la fin est passée : l'expiration de la nuit la sort avant la relance
		$eCustomerPast = $this->createCustomer($eStructure, 'Jade', 'zztest.jade@example.org');
		$eMembershipPast = $this->insertMembership($eStructure, $eCustomerPast, Membership::VALID, $this->inDays(-1), $this->inDays(-300));

		MembershipLib::expire();
		MembershipLib::remind();

		$this->assertEquals(NULL, $this->readRenewEmailedAt($eMembershipPast), 'expirée la nuit, elle n\'est pas relancée le matin');
		$this->assertTrue($this->readRenewEmailedAt($eMembershipClosed) !== NULL, 'la seule relancée');

		// Relance coupée, puis cotisation éteinte
		$eCustomerOff = $this->createCustomer($eStructure, 'Kylian', 'zztest.kylian@example.org');
		$eMembershipOff = $this->insertMembership($eStructure, $eCustomerOff, Membership::VALID, $this->inDays(20), $this->inDays(-60));

		$this->prepare(email: FALSE);
		MembershipLib::remind();
		$this->assertEquals(NULL, $this->readRenewEmailedAt($eMembershipOff), 'relance coupée : rien');

		$this->prepare(features: []);
		MembershipLib::remind();
		$this->assertEquals(NULL, $this->readRenewEmailedAt($eMembershipOff), 'cotisation éteinte : rien');

		// Une autre AMAP n'est pas lue avec celle-ci
		$eConfigurationOther = Configuration::model()
			->select(['amap', 'emailMembershipDays'])
			->whereAmap('!=', $eStructure)
			->get();

		$this->assertTrue($eConfigurationOther->empty() or MembershipLib::getRemindable($eConfigurationOther)->find(fn(Membership $e) => $e->is($eMembershipOff))->empty(), 'la lecture est bornée à son AMAP');

	}

	public function testCustomizedMail(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare(amount: 25.0);
		$eCustomer = $this->createCustomer($eStructure, 'Noé', 'zztest.noe@example.org');

		$endAt = $this->inDays(30);
		$date = \util\DateUi::numeric($endAt, \util\DateUi::DATE);

		$eMembership = $this->getMailMembership($eStructure, $endAt, $eCustomer);

		$eCustomizeExisting = \mail\CustomizeLib::getByType($eStructure, Membership::CUSTOMIZE_RENEW);

		if($eCustomizeExisting->notEmpty()) {
			\mail\CustomizeLib::delete($eCustomizeExisting);
		}

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('mail/customize:doCreate', [
			'structure' => $eStructure['id'],
			'type' => Membership::CUSTOMIZE_RENEW,
			'subject' => '@customer, fin le @endDate',
			'template' => "Bonjour @customer,\n\n@membership\nMontant : @amount.\n@structure"
		]), 'le panneau enregistre le titre et le contenu');

		// La lecture que fait remind(), une fois par AMAP
		$eCustomize = \mail\CustomizeLib::getByType($eStructure, Membership::CUSTOMIZE_RENEW);

		$this->assertEquals(['@customer, fin le @endDate', "Bonjour @customer,\n\n@membership\nMontant : @amount.\n@structure"], [$eCustomize['subject'], $eCustomize['template']], 'remind() lit le titre et le contenu que le bureau a saisis');

		$values = MembershipUi::getCustomizeValues(Membership::CUSTOMIZE_RENEW, $eMembership);

		$this->assertEquals([encode($eCustomer->getName()), encode($eStructure['name']), $date], [$values['customer'], $values['structure'], $values['endDate']], 'les variables reçoivent l\'adhérent, l\'AMAP et la fin de l\'adhésion');

		// Un titre vidé revient au titre par défaut, le contenu reste personnalisé
		$this->executePage('mail/customize:doCreate', [
			'structure' => $eStructure['id'],
			'type' => Membership::CUSTOMIZE_RENEW,
			'subject' => '',
			'template' => 'Montant : @amount.'
		]);

		$eCustomize = \mail\CustomizeLib::getByType($eStructure, Membership::CUSTOMIZE_RENEW);

		$this->assertEquals(NULL, $eCustomize['subject'], 'un titre vide est enregistré NULL');

		$this->prepare(amount: NULL);

		$this->assertEquals('', MembershipUi::getCustomizeValues(Membership::CUSTOMIZE_RENEW, $this->getMailMembership($eStructure, $endAt, $eCustomer))['amount'], 'sans cotisation, @amount est vide');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('mail/customize:doDelete', ['id' => $eCustomize['id']]), '« Réinitialiser »');

		$this->assertTrue(\mail\CustomizeLib::getByType($eStructure, Membership::CUSTOMIZE_RENEW)->empty(), 'et remind() ne lit plus de personnalisation, le défaut revient');

	}

	public function testRenewExample(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare();

		$this->assertEquals(0, Membership::model()->whereAmap($eStructure)->count(), 'le décor ne porte aucune adhésion, condition de l\'exemple fictif');

		$eMembershipFictive = MembershipLib::getRenewExample($eStructure);

		$this->assertTrue($eMembershipFictive->empty() === FALSE and $eMembershipFictive->exists() === FALSE, 'sans adhésion, un exemple fictif');
		$this->assertTrue($eMembershipFictive['customer']->empty(), 'sans adhérent');
		$this->assertEquals(MembershipLib::getDefaultEndAt($eMembershipFictive['eConfiguration'], \Clock::date()), $eMembershipFictive['endAt'], 'qui finit à la date qu\'aurait une adhésion saisie ce jour');
		$this->assertEquals($eStructure['name'], $eMembershipFictive['eConfiguration']['amap']['name'], 'l\'AMAP entière est posée sur la configuration');
		$this->assertEquals(0, Membership::model()->whereAmap($eStructure)->count(), 'rien n\'est écrit');
		$this->assertTrue(is_int($eStructure->conf(Configuration::class)['amap']['id']) and $eStructure->conf(Configuration::class)['amap']->offsetExists('name') === FALSE, 'la configuration mémorisée n\'est pas modifiée');

		// L'exemple fictif se rend : une exception y ferait échouer le test.
		MembershipUi::getRenewMail($eMembershipFictive, new \mail\Customize());

		$eCustomer = $this->createCustomer($eStructure, 'Olga', 'zztest.olga@example.org');
		$this->insertMembership($eStructure, $eCustomer, Membership::VALID, $this->inDays(100), $this->inDays(-200));
		$eMembershipLast = $this->insertMembership($eStructure, $eCustomer, Membership::VALID, $this->inDays(200), $this->inDays(-100));

		$eMembershipExample = MembershipLib::getRenewExample($eStructure);

		$this->assertEquals($eMembershipLast['id'], $eMembershipExample['id'], 'la dernière adhésion saisie sert d\'exemple');
		$this->assertEquals($eCustomer->getName(), $eMembershipExample['customer']->getName(), 'avec son adhérent');

	}

	public function testMailSection(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare(days: 12);

		$html = $this->renderView('ferme/'.$eStructure['id'].'/configuration/cotisation', 'amap/configuration', '/ferme/{id}/configuration/cotisation');

		$link = '/mail/customize:create?structure='.$eStructure['id'].'&type='.Membership::CUSTOMIZE_RENEW;

		$this->assertTrue(str_contains($html, $link), 'relance allumée, le lien du panneau');
		$this->assertFalse(str_contains($html, 'customize:doDelete'), 'sans personnalisation, pas de « Réinitialiser »');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('mail/customize:create', ['structure' => $eStructure['id'], 'type' => Membership::CUSTOMIZE_RENEW], 'GET'), 'le panneau s\'ouvre pour l\'AMAP');
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('mail/customize:doPreview', ['structure' => $eStructure['id'], 'type' => Membership::CUSTOMIZE_RENEW, 'template' => 'Aperçu'], 'POST'), 'son aperçu répond');

		$eCustomize = new \mail\Customize([
			'structure' => $eStructure,
			'type' => Membership::CUSTOMIZE_RENEW,
			'shop' => new \shop\Shop(),
			'subject' => NULL,
			'template' => '@membership'
		]);

		$body = new \mail\CustomizeUi()->createDeclared($eCustomize, MembershipUi::class, MembershipLib::getRenewExample($eStructure))->body;

		$this->assertTrue(str_contains($body, 'id="mail-customize-preview"') and str_contains($body, 'data-variable="@membership"'), 'le panneau porte l\'aperçu et les variables en boutons');

		$this->executePage('mail/customize:doCreate', [
			'structure' => $eStructure['id'],
			'type' => Membership::CUSTOMIZE_RENEW,
			'subject' => 'Titre zzTest',
			'template' => 'Contenu zzTest'
		]);

		$html = $this->renderView('ferme/'.$eStructure['id'].'/configuration/cotisation', 'amap/configuration', '/ferme/{id}/configuration/cotisation');

		$this->assertTrue(str_contains($html, 'customize:doDelete') and str_contains($html, 'data-confirm'), 'personnalisé, « Réinitialiser » avec sa confirmation');

		$this->prepare(email: FALSE);

		$html = $this->renderView('ferme/'.$eStructure['id'].'/configuration/cotisation', 'amap/configuration', '/ferme/{id}/configuration/cotisation');

		$this->assertFalse(str_contains($html, $link), 'relance coupée, pas de section');

	}

	public function testSettings(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare();

		$html = $this->renderView('ferme/'.$eStructure['id'].'/configuration/cotisation', 'amap/configuration', '/ferme/{id}/configuration/cotisation');

		$this->assertTrue(str_contains($html, 'name="emailMembership"') and str_contains($html, 'name="emailMembershipDays"'), 'la page porte les deux champs');
		$this->assertEquals(1, preg_match('/<input[^>]*name="emailMembershipDays"[^>]*>/', $html, $input));
		$this->assertTrue(str_contains($input[0], 'min="1"') and str_contains($input[0], 'max="30"'), 'le champ porte les bornes du schéma : '.$input[0]);

		$this->assertEquals([\ReloadAction::class, NULL], $this->postSettings($eStructure, '1', '20'));
		$this->assertEquals(20, $this->getConfiguration($eStructure)['emailMembershipDays'], 'le délai est écrit');

		$this->assertEquals([\FailAction::class, 'Configuration::emailMembershipDays.check'], $this->postSettings($eStructure, '1', '0'), 'un délai de 0 est refusé');
		$this->assertEquals([\FailAction::class, 'Configuration::emailMembershipDays.check'], $this->postSettings($eStructure, '1', '31'), 'un délai de 31 est refusé');
		$this->assertEquals(20, $this->getConfiguration($eStructure)['emailMembershipDays'], 'et rien n\'est écrit');
		$this->assertEquals([\FailAction::class, 'Configuration::emailMembershipDays.check'], $this->postSettings($eStructure, '1', ''), 'relance allumée, un délai vide est refusé');

		$this->assertEquals([\ReloadAction::class, NULL], $this->postSettings($eStructure, '0', ''), 'relance coupée, un délai vide passe');

		$this->forgetSeed();

		$eConfiguration = $this->getConfiguration($eStructure);

		$this->assertFalse($eConfiguration['emailMembership']);
		$this->assertEquals(20, $eConfiguration['emailMembershipDays'], 'et le délai enregistré est gardé');

	}

	public function testTraceOnTheSheet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare();

		$eCustomer = $this->createCustomer($eStructure, 'Léna', 'zztest.lena@example.org');
		$eMembershipOld = $this->insertMembership($eStructure, $eCustomer, Membership::VALID, $this->inDays(20), $this->inDays(-300));

		MembershipLib::remind();

		$eCustomerNew = $this->createCustomer($eStructure, 'Malo', 'zztest.malo@example.org');
		$this->insertMembership($eStructure, $eCustomerNew, Membership::VALID, $this->inDays(300), \Clock::datetime());

		// Le renouvellement de Léna ne retire pas la trace de l'adhésion relancée
		$this->insertMembership($eStructure, $eCustomer, Membership::VALID, $this->inDays(385), \Clock::datetime());

		// La fiche de chaque adhérent, où le bureau lit la relance sur la ligne de l'adhésion relancée
		$cMembership = MembershipLib::getByCustomer($eCustomer);
		$cMembershipNew = MembershipLib::getByCustomer($eCustomerNew);

		$this->assertEquals([2, 1], [$cMembership->count(), $cMembershipNew->count()], 'les trois adhésions sont sur les fiches');
		$cMembershipReminded = $cMembership->find(fn(Membership $eMembership) => $eMembership['renewEmailedAt'] !== NULL);

		$this->assertEquals([$eMembershipOld['id']], $cMembershipReminded->getIds(), 'seule l\'adhésion relancée, renouvelée depuis, porte une date de relance');
		$this->assertEquals(\Clock::date(), substr($cMembershipReminded->first()['renewEmailedAt'], 0, 10), 'celle de la relance');

		$reminder = s("Rappel de renouvellement envoyé le {date}", ['date' => \util\DateUi::numeric(\Clock::date(), \util\DateUi::DATE)]);

		$this->assertEquals(
			[1, 0],
			[substr_count(new MembershipUi()->getHistory($cMembership), $reminder), substr_count(new MembershipUi()->getHistory($cMembershipNew), 'Rappel de renouvellement')],
			'la fiche ne dit pas la relance sur la seule ligne de l\'adhésion relancée'
		);

	}

	/** L'AMAP du décor, relance allumée ou coupée, avec son délai : aucune valeur ne vient de ce qu'une base rechargée aura semé. */
	private function prepare(?float $amount = 25.0, array $features = ['membership'], bool $email = TRUE, int $days = 30): \structure\Structure {

		$eStructure = $this->getStructure($this->amap);

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$eConfiguration['features'] = $features;
		$eConfiguration['membershipRenewAt'] = Configuration::ANNIVERSARY;
		$eConfiguration['membershipRenewDate'] = NULL;
		$eConfiguration['emailMembership'] = $email;
		$eConfiguration['emailMembershipDays'] = $days;

		Configuration::model()
			->select(['features', 'membershipRenewAt', 'membershipRenewDate', 'emailMembership', 'emailMembershipDays'])
			->update($eConfiguration);

		$this->setMembershipPrice($eStructure, $amount);

		$this->forgetSeed();

		return $this->getStructure($this->amap);

	}

	private function getConfiguration(\structure\Structure $eStructure): Configuration {

		$selection = Configuration::getSelection();

		return Configuration::model()
			->select(['amap' => \structure\StructureElement::getSelection(), 'features', 'cMembershipPrice' => $selection['cMembershipPrice'], 'membershipPriceFrom' => $selection['membershipPriceFrom'], 'membershipPriceTo' => $selection['membershipPriceTo'], 'emailMembership', 'emailMembershipDays'])
			->whereAmap($eStructure)
			->get();

	}

	/** L'adhésion telle que remind() la passe à l'e-mail : son adhérent et les réglages de son AMAP. */
	private function getMailMembership(\structure\Structure $eStructure, string $endAt, \selling\Customer $eCustomer = new \selling\Customer()): Membership {

		return new Membership([
			'endAt' => $endAt,
			'customer' => $eCustomer,
			'eConfiguration' => $this->getConfiguration($eStructure)
		]);

	}

	private function getRemindable(\structure\Structure $eStructure): \Collection {
		return MembershipLib::getRemindable($this->getConfiguration($eStructure));
	}

	private function createCustomer(\structure\Structure $eStructure, string $firstName, ?string $email): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $firstName,
			'lastName' => 'zzTest D5',
			'email' => $email ?? '',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client '.$firstName.' refusé : '.json_encode($fw->get())));

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	/** Un état que le temps produit et qu'aucun geste ne pose : une adhésion saisie à une date passée. */
	private function insertMembership(\structure\Structure $eStructure, \selling\Customer $eCustomer, string $status, string $endAt, string $createdAt): Membership {

		$eMembership = new Membership([
			'amap' => $eStructure,
			'customer' => $eCustomer,
			'amount' => NULL,
			'startAt' => date('Y-m-d', strtotime($endAt.' - 1 year + 1 day')),
			'endAt' => $endAt,
			'status' => $status,
			'source' => Membership::OFFICE,
			'sale' => new \selling\Sale(),
			'renewEmailedAt' => NULL,
			'createdAt' => $createdAt
		]);

		Membership::model()->insert($eMembership);

		return $eMembership;

	}

	private function readRenewEmailedAt(Membership $eMembership): ?string {

		return Membership::model()
			->whereId($eMembership['id'])
			->getValue('renewEmailedAt');

	}

	/**
	 * L'exigence d'une adhésion valide ne se règle plus : une cotisation allumée l'impose toujours
	 * (`SubscriptionLib`). L'interrupteur qui prétendait la lever n'avait aucun effet (D4, voie A), et
	 * sa colonne `amapConfiguration.membershipRequired` est retirée (DROP-config) : ce test garde
	 * l'écran de ne pas la reproposer. Témoin : le délai de relance, posté dans la même requête, s'enregistre.
	 */
	public function testRequiredIsHidden(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->prepare();

		$html = $this->renderView('ferme/'.$eStructure['id'].'/configuration/cotisation', 'amap/configuration', '/ferme/{id}/configuration/cotisation');

		$this->assertTrue(str_contains($html, 'name="emailMembershipDays"'), 'témoin : le délai de relance est rendu');
		$this->assertFalse(str_contains($html, 'name="membershipRequired"'), 'l\'interrupteur d\'exigence n\'est plus rendu');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdateMembership', [
			'amap' => $eStructure['id'],
			'name' => ['Cotisation'],
			'amount' => ['25'],
			'membershipPer' => Configuration::MEMBER,
			'membershipPaidOn' => Configuration::DISTRIBUTION,
			'membershipRenewAt' => Configuration::ANNIVERSARY,
			'membershipRenewDate' => '',
			'emailMembership' => '1',
			'emailMembershipDays' => '12'
		]));

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$this->assertEquals(12, $eConfiguration['emailMembershipDays'], 'témoin : le délai posté dans la même requête s\'enregistre');

	}

	private function postSettings(\structure\Structure $eStructure, string $email, string $days): array {

		return $this->executePage('amap/configuration:doUpdateMembership', [
			'amap' => $eStructure['id'],
			'name' => ['Cotisation'],
			'amount' => ['25'],
			'membershipPer' => Configuration::MEMBER,
			'membershipPaidOn' => Configuration::DISTRIBUTION,
			'membershipRenewAt' => Configuration::ANNIVERSARY,
			'membershipRenewDate' => '',
			'emailMembership' => $email,
			'emailMembershipDays' => $days
		]);

	}

	private function inDays(int $days): string {
		return date('Y-m-d', strtotime(\Clock::date().' '.($days < 0 ? '- '.abs($days) : '+ '.$days).' days'));
	}

}
?>
