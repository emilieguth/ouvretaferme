<?php
namespace amap;

/**
 * Les fonctionnalités d'une AMAP (planche C7, écran 1) : ce qu'un interrupteur écrit, ce qu'il
 * refuse, et qui l'atteint.
 *
 * Ce qui s'y prouve :
 * 1. une AMAP neuve naît avec les rappels aux adhérents et la charte allumés, rien d'autre ;
 * 2. l'étape `toggle` de `Configuration::properties()` allume et éteint une clé, rend la liste dans
 *    l'ordre de `Configuration::FEATURES` et purge une clé qui n'y est plus ;
 * 3. elle refuse une clé forgée et une valeur autre que `0` ou `1`, sans rien écrire ;
 * 4. l'action `doUpdateFeatures`, jouée par sa chaîne de page : écrite par l'administrateur, renvoyée
 *    vers la mise en route quand l'origine le demande, refusée à qui n'administre pas l'AMAP ;
 * 5. la page `/ferme/{id}/configuration/fonctionnalites` : ouverte à l'administrateur de l'AMAP,
 *    à qui elle prépare sa place pour « Ma participation », refusée à une structure productrice, à un
 *    compte sans adhésion et à un membre producteur ou référent, qui ne lisent donc leur rôle nulle
 *    part (décidé le 2026-11-14 : la bande de l'AMAP ne porte plus le menu de la personne) ;
 * 6. les cartes : un interrupteur par fonctionnalité, la confirmation posée sur l'extinction
 *    seulement, l'origine seulement quand l'appelant la donne, aucun réglage dans la mise en route ;
 * 7. la réponse ciblée d'un geste redessine les cartes qui changent et les menus du bandeau,
 *    et laisse la page dans l'état qu'un rechargement rendrait, bandeau compris ;
 * 8. la rangée « La prise des commandes » : dans la carte de la boutique allumée, dans celle du
 *    calendrier boutique éteinte sous une commande par date, nulle part sans l'une ni l'autre, et
 *    l'interrupteur de la boutique la fait passer d'une carte à l'autre ;
 * 9. les rappels et la charte éteints puis rallumés par l'interrupteur rendent intacts les délais,
 *    le texte, le PDF, les permanences exigées et les champs du formulaire, et ce qui les lit
 *    revient avec eux ;
 * 10. aucun lien de Paramètres ni du bandeau ne mène à la page des rappels quand elle n'existe pas,
 *    et cette page, rappels éteints, ne touche pas à leurs délais.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 * Lancement : dev/test package=amap file=Feature
 */
class FeatureTest extends AmapFixtureTest {

	const ACTION = 'amap/configuration:doUpdateFeatures';

	const CHARTER = '<p>Chaque adhérent assure au moins deux permanences par an.</p>';

	/** Un hash qu'aucun fichier ne porte : seule sa valeur s'éprouve ici. */
	const CHARTER_FILE = 'zzzzzzzzzzzzzzzzzzzf';

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	/**
	 * La ligne se crée dans la transaction, sur la structure productrice du décor, qui n'en a pas :
	 * l'AMAP semée porte la sienne depuis son semis, et la relire ne dirait rien de ce que
	 * `createForStructure()` décide aujourd'hui.
	 */
	public function testDefault(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// La boutique que la naissance pose porte son auteur, le compte connecté.
		$this->connect($this->userProducer);

		$eStructure = $this->getStructure($this->structureFirst);

		if($this->assertDecorPresent(ConfigurationLib::readByStructure($eStructure)->empty(), 'la structure productrice du décor n\'a pas de réglages d\'AMAP') === FALSE) {
			return;
		}

		ConfigurationLib::createForStructure($eStructure);

		$this->assertEquals(['remind', 'charter'], ConfigurationLib::readByStructure($eStructure)['features'], 'une AMAP neuve n\'allume que les rappels et la charte');
		$this->assertTrue(Configuration::model()->whereAmap($eStructure)->getValue('featuresDefaultAt') !== NULL, 'une AMAP neuve naît sans la trace que la reprise et le rejeu lisent');

	}

	public function testToggle(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eConfiguration = $this->getConfiguration();
		$eConfiguration['features'] = [];

		$this->assertEquals(['form'], $this->toggle($eConfiguration, 'form', '1'), 'allumer une fonctionnalité');
		$this->assertEquals(['duties', 'form'], $this->toggle($eConfiguration, 'duties', '1'), 'la liste suit l\'ordre de la déclaration, pas celui des gestes');
		$this->assertEquals(['duties', 'form'], $this->toggle($eConfiguration, 'duties', '1'), 'rallumer ne duplique pas');
		$this->assertEquals(['duties'], $this->toggle($eConfiguration, 'form', '0'), 'éteindre une fonctionnalité');
		$this->assertEquals(['duties'], $this->toggle($eConfiguration, 'membership', '0'), 'éteindre une fonctionnalité éteinte ne change rien');

		$this->assertTrue($eConfiguration->hasFeature('duties'), 'hasFeature() lit la liste construite');
		$this->assertFalse($eConfiguration->hasFeature('form'), 'et ne voit pas une clé éteinte');

		$eConfiguration['features'] = ['stale', 'membership'];

		$this->assertEquals(['duties', 'membership'], $this->toggle($eConfiguration, 'duties', '1'), 'une clé qui n\'est plus déclarée disparaît au geste suivant');

	}

	public function testRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$cases = [
			'clé forgée' => ['feature' => 'foo', 'value' => '1'],
			'clé vide' => ['feature' => '', 'value' => '1'],
			'valeur hors 0 et 1' => ['feature' => 'duties', 'value' => '2'],
			'valeur absente' => ['feature' => 'duties'],
		];

		foreach($cases as $case => $input) {

			$eConfiguration = $this->getConfiguration();
			$eConfiguration['features'] = ['membership'];

			$fw = new \FailWatch();

			$eConfiguration->build(['features'], $input);

			$this->assertTrue($fw->has('Configuration::features.toggle'), $case.' : refusée par l\'étape toggle');
			$this->assertEquals(['membership'], $eConfiguration['features'], $case.' : la liste est inchangée');

		}

		$this->assertTrue(AlertUi::getError('Configuration::features.toggle') !== NULL, 'le refus a son message');

	}

	public function testAction(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setConfiguration(['features' => []]);

		$this->assertEquals([\ViewAction::class, 'Configuration::featureEnabled'], $this->runToggle(['amap' => $this->amap, 'feature' => 'duties', 'value' => '1']), 'l\'administrateur allume les permanences, et le message le dit');
		$this->assertEquals(['duties'], $this->getConfiguration()['features'], 'la fonctionnalité est écrite');

		$this->assertEquals([\ViewAction::class, 'Configuration::featureEnabled'], $this->runToggle(['amap' => $this->amap, 'feature' => 'form', 'value' => '1']), 'la seconde s\'allume de la même façon');
		$this->assertEquals(['duties', 'form'], $this->getConfiguration()['features'], 'la seconde est écrite, dans l\'ordre');

		$this->assertEquals([\ViewAction::class, 'Configuration::featureDisabled'], $this->runToggle(['amap' => $this->amap, 'feature' => 'duties', 'value' => '0']), 'l\'administrateur éteint les permanences, et le message le dit');
		$this->assertEquals(['form'], $this->getConfiguration()['features'], 'l\'extinction est écrite');

		$this->assertEquals([\FailAction::class, 'Configuration::features.toggle'], $this->executePage(self::ACTION, ['amap' => $this->amap, 'feature' => 'foo', 'value' => '1']), 'une clé forgée est refusée');
		$this->assertEquals(['form'], $this->getConfiguration()['features'], 'rien n\'est écrit');

		$this->connect($this->userEmployee);

		// Hors du bureau, l'AMAP ne s'ouvre pas : ses réglages sont introuvables.
		$this->assertEquals(\NotExistsAction::class, $this->executePage(self::ACTION, ['amap' => $this->amap, 'feature' => 'duties', 'value' => '1'])[0], 'un compte qui n\'administre pas l\'AMAP est refusé');
		$this->assertEquals(['form'], $this->getConfiguration()['features'], 'rien n\'est écrit');

		$this->connect($this->userProducer);

		[$action, $reason] = $this->executePage(self::ACTION, ['amap' => $this->structureFirst, 'feature' => 'duties', 'value' => '1']);

		$this->assertEquals(\NotExistsAction::class, $action, 'une structure productrice n\'a pas de fonctionnalités d\'AMAP');
		$this->assertTrue(str_contains($reason, 'amap\\Configuration'), 'faute de ligne de réglages : '.$reason);

	}

	/**
	 * Une action ne renvoie que ce qui change : la carte basculée, la charte quand ce sont les
	 * permanences, qui y ajoutent ou y retirent les permanences exigées, la rangée du bandeau, et
	 * la barre du bas avec le panneau de ses feuilles, où les permanences, le formulaire et la
	 * cotisation ajoutent une page à un menu.
	 */
	public function testResponse(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setConfiguration(['features' => []]);

		$this->assertEquals(['#'.ConfigurationUi::getFeatureId('duties'), '#'.ConfigurationUi::getFeatureId('charter'), '.community-tabs-row', '.structure-bar', '#structure-nav'], $this->getToggleTargets(['amap' => $this->amap, 'feature' => 'duties', 'value' => '1']), 'les permanences redessinent leur carte, la charte et le menu d\'Adhérents');
		$this->assertEquals(['#'.ConfigurationUi::getFeatureId('remind'), '.community-tabs-row', '.structure-bar', '#structure-nav'], $this->getToggleTargets(['amap' => $this->amap, 'feature' => 'remind', 'value' => '1']), 'les rappels redessinent leur carte et le menu');
		$this->assertEquals(['#'.ConfigurationUi::getFeatureId('charter'), '.community-tabs-row', '.structure-bar', '#structure-nav'], $this->getToggleTargets(['amap' => $this->amap, 'feature' => 'charter', 'value' => '1']), 'formulaire éteint, la charte ne redessine que sa carte et le menu');
		$this->assertEquals(['#'.ConfigurationUi::getFeatureId('form'), '.community-tabs-row', '.structure-bar', '#structure-nav'], $this->getToggleTargets(['amap' => $this->amap, 'feature' => 'form', 'value' => '1']), 'le formulaire redessine sa carte et le menu d\'Adhérents');
		$this->assertEquals(['#'.ConfigurationUi::getFeatureId('charter'), '#'.ConfigurationUi::getFeatureId('form'), '.community-tabs-row', '.structure-bar', '#structure-nav'], $this->getToggleTargets(['amap' => $this->amap, 'feature' => 'charter', 'value' => '0']), 'formulaire allumé, la charte redessine aussi la carte du formulaire, qui dit si la case est demandée');
		$this->assertEquals(['#'.ConfigurationUi::getFeatureId('membership'), '.community-tabs-row', '.structure-bar', '#structure-nav'], $this->getToggleTargets(['amap' => $this->amap, 'feature' => 'membership', 'value' => '1']), 'la cotisation redessine sa carte et le menu d\'Adhérents');
		$this->assertEquals(['#'.ConfigurationUi::getFeatureId('shop'), '.community-tabs-row', '.structure-bar', '#structure-nav'], $this->getToggleTargets(['amap' => $this->amap, 'feature' => 'shop', 'value' => '1']), 'la boutique en ligne redessine sa carte et le menu');

		// Sous une commande par date, la rangée de la fenêtre change de carte : le calendrier repart aussi.
		$this->orderByDate();

		foreach(['0', '1'] as $value) {
			$this->assertEquals(['#'.ConfigurationUi::getFeatureId('shop'), '#'.ConfigurationUi::getCalendarCardId(), '.community-tabs-row', '.structure-bar', '#structure-nav'], $this->getToggleTargets(['amap' => $this->amap, 'feature' => 'shop', 'value' => $value]), 'shop='.$value.' : sous une commande par date, la boutique en ligne ne redessine pas sa carte, le calendrier et le menu');
		}

	}

	/**
	 * La fenêtre ne se montre qu'à un endroit, et seulement quand quelque chose la lit
	 * (`Configuration::acceptUpdateWindow()`) : la boutique allumée, dans sa carte ; éteinte, une
	 * commande par date, dans la carte du calendrier, sous « Le jour de distribution ».
	 */
	public function testCalendarCard(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->assertEquals([[ConfigurationUi::urlUpdate($eStructure)], []], $this->getWindowRows(), 'sans boutique ni commande par date, la page montre la fenêtre, ou le calendrier perd son jour');

		$this->orderByDate();

		$this->assertEquals([[ConfigurationUi::urlUpdate($eStructure), ConfigurationUi::urlWindow($eStructure)], []], $this->getWindowRows(), 'boutique éteinte sous une commande par date, le calendrier ne porte pas la fenêtre sous son jour');

		$this->enableShop($eStructure);

		$this->assertEquals([[ConfigurationUi::urlUpdate($eStructure)], [ConfigurationUi::urlWindow($eStructure)]], $this->getWindowRows(), 'boutique allumée, la fenêtre n\'est pas dans la seule carte de la boutique');

		$eShop = $this->inStructure($eStructure, fn() => \shop\ShopLib::getByAmap($eStructure));

		if($this->assertDecorPresent($eShop->notEmpty(), 'l\'AMAP du décor a sa boutique') === FALSE) {
			return;
		}

		$outOfStock = ConfigurationUi::urlOutOfStock($eShop);
		$this->assertTrue(in_array($outOfStock, $this->getShopHrefs(), TRUE), 'boutique allumée, la carte de la boutique ne mène pas au réglage des produits en rupture');

	}

	/**
	 * Le garde-fou d'une réponse ciblée : la page d'avant le geste, une fois les instructions de la
	 * réponse appliquées, est celle que rendrait un rechargement, bandeau et barre du bas compris : les
	 * permanences et le formulaire ajoutent une page au menu d'Adhérents, que le chevron de son onglet
	 * ouvre et dont le jeton passe du lien à la feuille. Les adhésions n'y ajoutent rien : la liste des
	 * adhérents porte les cotisations.
	 */
	public function testFingerprint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setConfiguration(['features' => []]);

		foreach([['duties', '1'], ['form', '1'], ['membership', '1'], ['duties', '0'], ['form', '0']] as [$feature, $value]) {

			$this->forgetSeed();

			$before = $this->renderSettings();
			$navBefore = $this->renderNav();

			$instructions = $this->getToggleInstructions(['amap' => $this->amap, 'feature' => $feature, 'value' => $value]);

			$this->forgetSeed();

			$after = $this->renderSettings();

			$this->assertTrue($before !== $after, $feature.'='.$value.' : le geste change la page, sans quoi l\'égalité ne prouverait rien');
			$this->assertEquals($feature !== 'membership', $navBefore !== $this->renderNav(), $feature.'='.$value.' : le geste change le bandeau et la barre selon que la fonctionnalité a sa page au menu');
			$this->assertEquals($this->normalize($after), $this->applyInstructions($before, $instructions), $feature.'='.$value.' : la réponse ciblée laisse la page qu\'un rechargement rendrait');
			$this->assertEquals($this->normalize($this->renderNav()), $this->applyInstructions($navBefore, $instructions), $feature.'='.$value.' : la réponse ciblée laisse le bandeau qu\'un rechargement rendrait');

		}

	}

	/**
	 * Le même garde-fou sur les rappels et la charte, formulaire allumé : la charte y ajoute ou y
	 * retire sa case. Le bandeau n'a pas à changer, la charte ne donnant aucune page au bureau : seule
	 * l'égalité avec un rechargement s'y éprouve.
	 */
	public function testFingerprintRemindCharter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setConfiguration([
			'features' => ['duties', 'form'],
			'formFields' => [MembershipRequest::FIELD_CHARTER],
			'charter' => new \editor\XmlLib()->fromHtml(self::CHARTER),
			'dutiesRequired' => 2,
		]);

		foreach([['remind', '1'], ['charter', '1'], ['remind', '0'], ['charter', '0']] as [$feature, $value]) {

			$this->forgetSeed();

			$before = $this->renderSettings();
			$navBefore = $this->renderNav();

			$instructions = $this->getToggleInstructions(['amap' => $this->amap, 'feature' => $feature, 'value' => $value]);

			$this->forgetSeed();

			$after = $this->renderSettings();

			$this->assertTrue($before !== $after, $feature.'='.$value.' : le geste change la page, sans quoi l\'égalité ne prouverait rien');
			$this->assertEquals($this->normalize($after), $this->applyInstructions($before, $instructions), $feature.'='.$value.' : la réponse ciblée laisse la page qu\'un rechargement rendrait');
			$this->assertEquals($this->normalize($this->renderNav()), $this->applyInstructions($navBefore, $instructions), $feature.'='.$value.' : la réponse ciblée laisse le bandeau qu\'un rechargement rendrait');

		}

	}

	/** Le même garde-fou sur la boutique sous une commande par date, dont la rangée de la fenêtre change de carte. */
	public function testFingerprintShop(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->orderByDate();

		foreach(['1', '0'] as $value) {

			$this->forgetSeed();

			$before = $this->renderSettings();
			$navBefore = $this->renderNav();

			$instructions = $this->getToggleInstructions(['amap' => $this->amap, 'feature' => 'shop', 'value' => $value]);

			$this->forgetSeed();

			$after = $this->renderSettings();

			$this->assertTrue($before !== $after, 'shop='.$value.' : le geste change la page, sans quoi l\'égalité ne prouverait rien');
			$this->assertEquals($this->normalize($after), $this->applyInstructions($before, $instructions), 'shop='.$value.' : la réponse ciblée laisse la page qu\'un rechargement rendrait');
			$this->assertEquals($this->normalize($this->renderNav()), $this->applyInstructions($navBefore, $instructions), 'shop='.$value.' : la réponse ciblée laisse le bandeau qu\'un rechargement rendrait');

		}

	}

	public function testPage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$action = $this->executePageAction($this->getUrl($this->amap), [], 'GET');
		if($this->assertTrue($action instanceof \AmapAction, 'l\'administrateur ouvre la page') === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		$eMemberAdmin = \structure\MemberLib::getByUserAndStructure($this->getUser(self::USER), $this->getStructure($this->amap));

		$this->assertTrue($eMemberAdmin->notEmpty() and $data->eMemberOnline->is($eMemberAdmin), 'la page prépare la place de l\'administrateur pour « Ma participation »');
		$this->assertTrue($data->eMemberOnline['role']['admin'], 'la place préparée porte le rôle du bureau');

		$this->connect($this->userEmployee);

		$this->assertEquals([\NotAllowedAction::class, 'canManage'], $this->executePage($this->getUrl($this->amap), [], 'GET'), 'un compte sans adhésion est refusé');

		$this->connect($this->userProducer);

		$this->assertEquals([\NotExpectedAction::class, 'isAmap'], $this->executePage($this->getUrl($this->structureFirst), [], 'GET'), 'une structure productrice est refusée');

	}

	/**
	 * Un membre qui n'est pas du bureau n'ouvre pas Paramètres : depuis que la bande ne porte plus le
	 * menu de la personne, il ne lit son rôle nulle part, et c'est voulu (décidé le 2026-11-14).
	 */
	public function testPageRefusedToMembers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		foreach(['producer', 'referent'] as $fqn) {

			$eRole = \structure\RoleLib::getOne($eStructureAmap, $fqn);

			if($this->assertDecorPresent($eRole->notEmpty(), 'l\'AMAP semée porte le rôle '.$fqn) === FALSE) {
				return;
			}

		}

		foreach(['producer' => $this->userEmployee, 'referent' => $this->userProducer] as $fqn => $user) {

			// Sans `build()` : son étape `status.can` n'admet un statut posé à la main que pour un
			// fantôme, l'équipe se rejoignant par invitation. Le test pèse ce que la route ouvre à un
			// membre déjà dans l'équipe, pas le chemin qui l'y fait entrer.
			\structure\MemberLib::create(new \structure\Member([
				'user' => $this->getUser($user),
				'structure' => $eStructureAmap,
				'role' => \structure\RoleLib::getOne($eStructureAmap, $fqn),
				'status' => \structure\Member::IN
			]));

			$this->connect($user);

			// Sans elle, un refus ne départagerait pas un membre refusé d'une adhésion absente.
			$eMember = $this->getStructure($this->amap)->getMember();
			$this->assertTrue(($eMember->notEmpty() and $eMember['role']['fqn'] === $fqn), 'le compte est membre '.$fqn.' de l\'AMAP');

			$this->assertEquals([\NotAllowedAction::class, 'canManage'], $this->executePage($this->getUrl($this->amap), [], 'GET'), 'un membre '.$fqn.' n\'ouvre pas Paramètres');

		}

	}

	public function testCards(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eConfiguration = $this->getConfiguration();
		$eConfiguration['features'] = ['membership'];

		$switchOn = ConfigurationUi::getFeatureSwitch($eConfiguration, 'membership');

		$this->assertTrue(str_contains($switchOn, 'post-value="0"'), 'l\'interrupteur allumé poste l\'extinction');
		$this->assertTrue(str_contains($switchOn, 'data-confirm='), 'et demande confirmation');

		$switchOff = ConfigurationUi::getFeatureSwitch($eConfiguration, 'duties');

		$this->assertTrue(str_contains($switchOff, 'post-value="1"'), 'l\'interrupteur éteint poste l\'allumage');
		$this->assertFalse(str_contains($switchOff, 'data-confirm='), 'sans confirmation');
		$this->assertTrue(str_contains($switchOff, 'post-amap="'.$this->amap.'"'), 'la page retrouve la ligne par l\'AMAP');

	}

	/**
	 * Paramètres porte un interrupteur par fonctionnalité, et une carte éteinte ne mène à aucun
	 * réglage : sa carte se replie. Lu par ce que la page rend, les fonctionnalités toutes éteintes
	 * puis toutes allumées.
	 */
	public function testEveryCardHasItsSwitch(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		foreach([[], Configuration::FEATURES] as $features) {

			$this->setConfiguration(['features' => $features]);

			$this->forgetSeed();

			$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$this->renderSettings().'</body>', LIBXML_NOERROR);

			foreach(Configuration::FEATURES as $feature) {

				$on = in_array($feature, $features, TRUE);
				$card = '#'.ConfigurationUi::getFeatureId($feature);

				$this->assertEquals(1, $document->querySelectorAll($card.' [data-ajax="/amap/configuration:doUpdateFeatures"][post-feature="'.$feature.'"][post-value="'.($on ? '0' : '1').'"]')->length, $feature.($on ? ' allumée' : ' éteinte').' : la carte n\'a pas son interrupteur, qui poste l\'état contraire');
				$this->assertEquals($on, $document->querySelectorAll($card.' a[href]')->length > 0, $feature.($on ? ' allumée : la carte ne mène à aucun réglage' : ' éteinte : la carte repliée mène encore à un réglage'));

			}

		}

	}

	/**
	 * Éteindre puis rallumer les rappels et la charte, par l'interrupteur, ne vide aucun réglage : les
	 * deux délais, le texte et le PDF, les permanences exigées et la case de la charte au formulaire
	 * reviennent tels qu'ils étaient, et ce qui les lit avec eux. Charte éteinte, ni case ni part due.
	 */
	public function testOffThenOnKeepsSettings(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$properties = ['remindDistributionDays', 'remindPaymentDays', 'dutyRemindDays', 'charter', 'charterFile', 'dutiesRequired', 'formFields'];

		$this->setConfiguration([
			'features' => ['duties', 'remind', 'form', 'charter'],
			'remindDistributionDays' => 2,
			'remindPaymentDays' => 3,
			'dutyRemindDays' => 1,
			'charter' => new \editor\XmlLib()->fromHtml(self::CHARTER),
			'charterFile' => self::CHARTER_FILE,
			'dutiesRequired' => 2,
			'formFields' => [MembershipRequest::FIELD_ADDRESS, MembershipRequest::FIELD_CHARTER],
		]);

		$before = $this->getConfiguration()->extracts($properties);

		$this->assertEquals(2, $before['remindDistributionDays'], 'témoin : le délai de la distribution est posé');

		foreach(['remind', 'charter'] as $feature) {

			$this->assertEquals([\ViewAction::class, 'Configuration::featureDisabled'], $this->runToggle(['amap' => $this->amap, 'feature' => $feature, 'value' => '0']), $feature.' : l\'interrupteur n\'éteint pas');

			$eConfiguration = $this->getConfiguration();

			$this->assertFalse($eConfiguration->hasFeature($feature), $feature.' : l\'extinction n\'est pas écrite');
			$this->assertEquals($before, $eConfiguration->extracts($properties), $feature.' : l\'extinction a touché un réglage');

		}

		$eConfiguration = $this->getConfiguration();

		$this->assertFalse($eConfiguration->hasCharter(), 'charte éteinte, l\'adhérent a encore une charte à lire');
		$this->assertTrue($eConfiguration->isCharterWritten(), 'charte éteinte, son texte n\'est plus là');
		$this->assertEquals([MembershipRequest::FIELD_ADDRESS], $eConfiguration->getFormFieldsAsked(), 'charte éteinte, le formulaire demande encore la case');
		$this->assertEquals(NULL, $eConfiguration->getDutiesRequired(), 'charte éteinte, des permanences sont encore exigées');

		foreach(['remind', 'charter'] as $feature) {
			$this->assertEquals([\ViewAction::class, 'Configuration::featureEnabled'], $this->runToggle(['amap' => $this->amap, 'feature' => $feature, 'value' => '1']), $feature.' : l\'interrupteur ne rallume pas');
		}

		$eConfiguration = $this->getConfiguration();

		$this->assertEquals(['duties', 'remind', 'form', 'charter'], $eConfiguration['features'], 'le rallumage n\'est pas écrit');
		$this->assertEquals($before, $eConfiguration->extracts($properties), 'le rallumage ne rend pas les réglages d\'avant');
		$this->assertTrue($eConfiguration->hasCharter(), 'charte rallumée, l\'adhérent n\'a plus de charte à lire');
		$this->assertEquals([MembershipRequest::FIELD_ADDRESS, MembershipRequest::FIELD_CHARTER], $eConfiguration->getFormFieldsAsked(), 'charte rallumée, le formulaire ne demande plus la case');
		$this->assertEquals(2, $eConfiguration->getDutiesRequired(), 'charte rallumée, les permanences exigées ne reviennent pas');

	}

	/**
	 * Une page des rappels qui n'existe pas n'a aucun lien qui y mène, ni dans Paramètres ni dans le
	 * bandeau : elle n'existe que rappels ou permanences allumés (`Configuration::acceptUpdateRemind()`).
	 * Chaque lien trouvé s'ouvre, et la page elle-même répond comme ses liens.
	 */
	public function testRemindLinksNeverLeadToAMissingPage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$url = ConfigurationUi::urlRemind($eStructure);

		foreach([[], ['remind'], ['duties'], ['duties', 'remind']] as $features) {

			$this->setConfiguration(['features' => $features]);

			$this->forgetSeed();

			$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$this->renderSettings().$this->renderNav().'</body>', LIBXML_NOERROR);
			$links = $document->querySelectorAll('a[href="'.$url.'"]')->length;

			$case = ($features === []) ? 'tout éteint' : implode(' et ', $features);

			$this->forgetSeed();

			$action = $this->executePage(ltrim($url, '/'), [], 'GET')[0];

			if($features === []) {
				$this->assertEquals(0, $links, $case.' : un lien mène à la page des rappels, qui n\'existe pas');
				$this->assertEquals(\NotExistsAction::class, $action, $case.' : la page des rappels existe');
			} else {
				$this->assertTrue($links > 0, $case.' : aucun lien ne mène à la page des rappels, témoin du contrôle des liens');
				$this->assertEquals(\AmapAction::class, $action, $case.' : un lien mène à la page des rappels, qui ne s\'ouvre pas');
			}

		}

	}

	/**
	 * Rappels éteints sous des permanences allumées, la page ne règle que le rappel d'une permanence, et
	 * son enregistrement ne construit que lui : les délais des rappels, même postés, ne s'écrivent pas.
	 */
	public function testRemindPageWithRemindOff(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->setConfiguration([
			'features' => ['duties'],
			'remindDistributionDays' => 2,
			'remindPaymentDays' => 3,
			'dutyRemindDays' => 1,
		]);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateRemind', ['amap' => $this->amap, 'dutyRemindDays' => '4', 'remindDistributionDays' => '', 'remindPaymentDays' => '9']), 'le rappel de la permanence ne s\'enregistre pas');

		$eConfiguration = $this->getConfiguration();

		$this->assertEquals(4, $eConfiguration['dutyRemindDays'], 'le rappel de la permanence n\'est pas écrit');
		$this->assertEquals([2, 3], [$eConfiguration['remindDistributionDays'], $eConfiguration['remindPaymentDays']], 'rappels éteints, leurs délais ont changé');

		$this->setConfiguration(['features' => []]);

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateRemind'], $this->executePage('amap/configuration:doUpdateRemind', ['amap' => $this->amap, 'remindDistributionDays' => '5']), 'rappels et permanences éteints, la page des rappels enregistre');

	}

	/**
	 * Le geste joué par la vraie action, rendu avec ce que la classe ne dit pas : le message de la
	 * réponse ciblée, propriété protégée de l'action.
	 *
	 * @return array{0: class-string, 1: ?string}
	 */
	private function runToggle(array $input): array {

		$action = $this->executePageAction(self::ACTION, $input);

		if($action instanceof \ViewAction) {
			return [\ViewAction::class, new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->fqn];
		}

		return [$action === NULL ? 'aucune action' : get_class($action), NULL];

	}

	/** Les instructions de la réponse ciblée, en texte, pour y chercher un fragment. */
	private function renderToggle(array $input): string {
		return json_encode($this->getToggleInstructions($input), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

	/** Les instructions de la réponse ciblée, rendues sur les données de l'action comme le fait `ContractIngredientCreateTest`. */
	private function getToggleInstructions(array $input): array {

		// Une requête neuve : la mémoïsation des réglages par la structure (`ConfigurationLib::getByStructure()`)
		// dure le temps d'une requête, et le lanceur enchaîne les deux gestes dans le même processus.
		// Ce que la requête mémoïse avant d'écrire reste donc éprouvé.
		$this->forgetSeed();

		$action = $this->executePageAction(self::ACTION, $input);

		$view = $this->getView('amap/configuration', 'doUpdateFeatures');
		$template = new \AjaxTemplate();
		$template->setData(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action));

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $template->getData(), $template);

		return $template->formatInstructions();

	}

	/** Les cibles de la réponse ciblée, dans l'ordre où elle les pose. */
	private function getToggleTargets(array $input): array {

		$targets = [];

		foreach($this->getToggleInstructions($input) as $instruction) {
			if($instruction[0] === 'qs') {
				$targets[] = $instruction[1];
			}
		}

		return $targets;

	}

	/**
	 * Les adresses des rangées de la carte du calendrier, puis celles de la carte de la boutique qui
	 * mènent à la fenêtre, sur la page que Paramètres rend. Un lien se lit par son adresse, ce qu'il
	 * ouvre, et non par la classe du composant qui le dessine.
	 *
	 * @return array{0: list<string>, 1: list<string>}
	 */
	/** @return list<string> */
	private function getShopHrefs(): array {

		$this->forgetSeed();

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$this->renderSettings().'</body>', LIBXML_NOERROR);

		return array_map(fn(\Dom\Element $node) => $node->getAttribute('href'), iterator_to_array($document->querySelectorAll('#'.ConfigurationUi::getFeatureId('shop').' a[href]')));

	}

	private function getWindowRows(): array {

		$this->forgetSeed();

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$this->renderSettings().'</body>', LIBXML_NOERROR);

		$hrefs = fn(string $selector) => array_map(fn(\Dom\Element $node) => $node->getAttribute('href'), iterator_to_array($document->querySelectorAll($selector)));

		$window = ConfigurationUi::urlWindow($this->getStructure($this->amap));

		return [
			$hrefs('#'.ConfigurationUi::getCalendarCardId().' a[href]'),
			array_values(array_filter($hrefs('#'.ConfigurationUi::getFeatureId('shop').' a[href]'), fn(string $href) => $href === $window))
		];

	}

	/**
	 * Un contrat en commande par date, en brouillon, d'un producteur que l'AMAP du décor rattache : la
	 * fenêtre de l'AMAP le ferme (`ConfigurationLib::fillOrdersByDate()`). Construit comme
	 * `ConfigurationCalendarTest` construit les siens, les dates tenues posées telles quelles : ce test
	 * ne lit aucune date.
	 */
	private function orderByDate(): void {

		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		$eProducer = Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

		$eProducer['holds'] = 1;

		$eContract = ContractLib::getNew($eProducer);

		$fw = new \FailWatch();

		$eContract->build(ContractLib::getPropertiesCreate(), [
			'name' => 'zzTest commande par date '.uniqid(),
			'profile' => Contract::ORDER_BY_DATE,
			'startAt' => new \DateTimeImmutable(\Clock::date())->modify('+30 days')->format('Y-m-d'),
			'endAt' => new \DateTimeImmutable(\Clock::date())->modify('+120 days')->format('Y-m-d'),
			'subscriptionEndAt' => '',
			'places' => ''
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('contrat refusé : '.json_encode($fw->get())));

		ContractLib::create($eContract);

		$this->forgetSeed();

	}

	/** Le corps de Paramètres, rendu sur ce que sa page prépare. */
	private function renderSettings(): string {
		return $this->renderView($this->getUrl($this->amap), 'amap/configuration', '/ferme/{id}/configuration/fonctionnalites', title: FALSE);
	}

	/**
	 * Les trois morceaux du gabarit de Paramètres que la réponse ciblée remplace : la rangée des menus du
	 * bandeau, la barre du bas et le panneau de ses feuilles, rendus comme `AmapTemplate` les rend. Le
	 * gabarit entier demanderait une requête, et les instructions trouvent ces morceaux par leur sélecteur
	 * où qu'ils soient : le reste du gabarit ne change rien à ce que la comparaison éprouve.
	 */
	private function renderNav(): string {

		$eStructure = $this->getStructure($this->amap);
		$amapUi = new \structure\StructureAmapUi();
		$tabs = $amapUi->getGroupTabs($eStructure, \structure\MenuLib::getAmapGroupMenus($eStructure));
		$tokens = $amapUi->getBarTabs($tabs, 'settings', '');

		$h = '<div class="community-header-tabs">';
			$h .= \structure\StructureCommunityUi::getTabsRow($tabs, 'settings');
		$h .= '</div>';
		$h .= \structure\StructureCommunityUi::getBar($tokens);
		$h .= \structure\StructureCommunityUi::getBarSheets($tokens);

		return $h;

	}

	/**
	 * Ce que le navigateur fait d'une réponse ciblée, rejoué sur un document : chaque instruction
	 * `outerHtml` ou `innerHtml` d'un sélecteur présent s'applique, les autres n'ont pas de nœud ici.
	 */
	private function applyInstructions(string $html, array $instructions): string {

		$document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html.'</body>', LIBXML_NOERROR);

		foreach($instructions as $instruction) {

			if($instruction[0] !== 'qs') {
				continue;
			}

			$node = $document->querySelector($instruction[1]);

			if($node === NULL) {
				continue;
			}

			foreach($instruction[2] as [$method, $arguments]) {

				if($method === 'innerHtml') {
					$node->innerHTML = $arguments[0];
				} else if($method === 'outerHtml') {

					// `outerHTML` ne s'écrit pas sur un nœud de `Dom\HTMLDocument` : le fragment s'analyse dans
					// un conteneur, dont les enfants prennent la place du nœud.
					$container = $document->createElement('div');
					$container->innerHTML = $arguments[0];

					$node->replaceWith(...iterator_to_array($container->childNodes));

				} else {
					throw new \Exception('Instruction '.$method.' non rejouée');
				}

			}

		}

		return $document->body->innerHTML;

	}

	/** Le même passage par l'analyseur que `applyInstructions()`, pour que seul le contenu sépare les deux textes. */
	private function normalize(string $html): string {
		return \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html.'</body>', LIBXML_NOERROR)->body->innerHTML;
	}

	/** Un geste construit par `build()`, comme le poste l'interrupteur. */
	private function toggle(Configuration $eConfiguration, string $feature, string $value): array {

		$fw = new \FailWatch();

		$eConfiguration->build(['features'], ['feature' => $feature, 'value' => $value]);

		$this->assertTrue($fw->ok(), $feature.'='.$value.' : accepté');

		return $eConfiguration['features'];

	}

	private function getConfiguration(): Configuration {
		return ConfigurationLib::readByStructure($this->getStructure($this->amap));
	}

	/**
	 * Les réglages de l'AMAP du décor, posés tels quels dans la transaction. Sans `build()` : les
	 * interrupteurs ne postent qu'une clé à la fois, et le test pose d'un coup l'état d'où il part ;
	 * le texte passe par la conversion de l'éditeur, comme `build()` l'aurait fait. Le hash du PDF est
	 * posé sans fichier, aucun écran éprouvé ici ne l'ouvrant.
	 */
	private function setConfiguration(array $values): void {

		$eConfiguration = $this->getConfiguration();

		foreach($values as $property => $value) {
			$eConfiguration[$property] = $value;
		}

		ConfigurationLib::update($eConfiguration, array_keys($values));

		$this->forgetSeed();

	}

	private function getUrl(int $structure): string {
		return 'ferme/'.$structure.'/configuration/fonctionnalites';
	}

	/** Les adhésions du connecté sont mémoïsées par processus : elles se relisent à chaque changement. */
	private function connect(int $user): void {

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser($user));

	}

}
?>
