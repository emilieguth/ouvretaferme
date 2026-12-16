<?php
namespace amap;

/**
 * La charte d'une AMAP : rédigée sur son écran des paramètres, lue sur sa page
 * publique, et proposée à la lecture partout où l'adhérent coche « J'ai lu la charte ».
 *
 * Ce qui s'y prouve :
 * 1. l'interrupteur « Faire accepter la charte » ne s'allume pas sur une charte vide, et le texte ne
 *    se vide pas tant qu'il est allumé, chaque refus avec son message ;
 * 2. la page publique n'existe qu'avec une charte rédigée, et propose le PDF joint quand il y en
 *    a un ; le téléchargement n'existe qu'avec lui, et un fichier que le
 *    stockage a perdu rend la même page absente, sans avertissement ;
 * 3. un PDF seul est une charte : avec le texte seul, le PDF seul ou les deux, l'interrupteur
 *    s'allume, la page publique propose le PDF s'il existe, et la case se propose au formulaire comme à la
 *    signature ; le PDF ne se retire pas quand il porte seul la charte demandée ;
 * 4. sans texte ni PDF, l'interrupteur des réglages est verrouillé avec un lien vers l'écran de la
 *    charte, qu'il soit allumé ou non ; cet écran s'ouvre et la charte s'y pose formulaire éteint,
 *    mais pas hors du bureau ;
 * 5. chaque échec d'envoi du PDF dit sa propre cause ;
 * 6. le formulaire public ne propose la case qu'avec une charte rédigée, et son libellé mène à la
 *    page publique dans un nouvel onglet ; un collectif qui avait allumé l'interrupteur sans texte
 *    reçoit les demandes sans la case ;
 * 7. la mise en route compte la charte à rédiger tant que l'interrupteur est allumé sans texte ;
 * 8. la signature ne propose et n'exige la case qu'avec une charte rédigée, son libellé mène à la
 *    page publique, et le document d'engagement en porte le lien ;
 * 9. le bandeau de la charte ne porte aucun menu pour un anonyme ni pour un compte sans rôle dans
 *    l'AMAP ;
 * 10. le texte d'accueil, rédigé à côté sur l'écran du formulaire : le bureau l'écrit, le vide et le
 *    voit refusé au-delà de sa borne, le formulaire public le porte quand il existe et rien sinon, une
 *    balise de script n'y passe pas, et il ne s'écrit ni hors du bureau ni formulaire éteint ;
 * 11. la charte éteinte par son interrupteur disparait de partout où elle se propose, rédigée ou
 *    non : souscription, formulaire, Mon espace, page publique et PDF, écran de rédaction, mise en
 *    route ; rallumée, elle revient partout.
 *
 * Décor : la scène des souscriptions (`SubscriptionFixtureTest`), sur l'AMAP semée par
 * `AmapFixtureTest`, dans la transaction annulée de chaque méthode.
 *
 * Lancement : dev/test package=amap file=Charter
 */
class CharterTest extends SubscriptionFixtureTest {

	const CHARTER = '<p>Chaque adhérent assure au moins deux permanences par saison.</p>';

	const WELCOME = '<p>zzTest accueil, le bureau répond à chaque demande sous huit jours.</p>';

	// Un hash qu'aucun fichier ne porte : ce qui s'éprouve est ce que les écrans en font, et la page du
	// PDF le trouve absent du stockage.
	const FILE = 'zzzzzzzzzzzzzzzzzzzf';

	public function testTheSwitchNeedsAWrittenCharter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configureForm($eStructure, [], NULL);

		$this->assertEquals([\FailAction::class, 'Configuration::formFields.charter'], $this->toggleCharter($eStructure, TRUE), 'l\'interrupteur s\'allume sur une charte vide');
		$this->assertTrue(AlertUi::getError('Configuration::formFields.charter') !== NULL, 'et le refus a son message');
		$this->assertEquals([], $this->read($eStructure)['formFields'], 'le refus n\'écrit rien');

		$this->assertEquals([\ViewAction::class, NULL], $this->postCharter($eStructure, self::CHARTER), 'la charte ne s\'écrit pas');
		$this->assertTrue(str_contains((string)$this->read($eStructure)['charter'], 'deux permanences'), 'la charte écrite n\'est pas relue en base');

		$this->assertEquals([\ViewAction::class, NULL], $this->toggleCharter($eStructure, TRUE), 'l\'interrupteur ne s\'allume pas sur une charte rédigée');
		$this->assertEquals([MembershipRequest::FIELD_CHARTER], $this->read($eStructure)['formFields']);

		$this->assertEquals([\FailAction::class, 'Configuration::charter.required'], $this->postCharter($eStructure, ''), 'la charte se vide sous l\'interrupteur allumé');
		$this->assertTrue(AlertUi::getError('Configuration::charter.required') !== NULL, 'et le refus a son message');
		$this->assertTrue(str_contains((string)$this->read($eStructure)['charter'], 'deux permanences'), 'le refus a vidé la charte');

		$this->assertEquals([\ViewAction::class, NULL], $this->toggleCharter($eStructure, FALSE), 'l\'interrupteur ne s\'éteint pas');
		$this->assertEquals([\ViewAction::class, NULL], $this->postCharter($eStructure, ''), 'la charte ne se vide pas sous l\'interrupteur éteint');
		$this->assertEquals(NULL, $this->read($eStructure)['charter']);

		$html = new ConfigurationUi()->getCharterForm($eStructure, $this->read($eStructure));

		$this->assertTrue(str_contains($html, 'name="charter"'), 'l\'écran de la charte n\'a pas de champ pour l\'écrire');

	}

	public function testTheCharterIsWrittenWithoutTheForm(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configureForm($eStructure, [], NULL, features: ['charter']);

		$this->assertEquals([\AmapAction::class, NULL], $this->executePage('ferme/'.$this->amap.'/configuration/charte', [], 'GET'), 'l\'écran de la charte ne s\'ouvre pas formulaire éteint');
		$this->assertEquals([\ViewAction::class, NULL], $this->postCharter($eStructure, self::CHARTER), 'une AMAP sans formulaire ne pose pas sa charte');
		$this->assertTrue(str_contains((string)$this->read($eStructure)['charter'], 'deux permanences'), 'la charte posée formulaire éteint n\'est pas relue en base');

	}

	public function testOutsideTheBoardTheCharterIsNotWritten(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configureForm($eStructure, [], NULL, features: ['charter']);

		$this->connect($this->userProducer);

		// Hors du bureau, l'AMAP ne s'ouvre pas : ses réglages sont introuvables.
		$this->assertEquals(\NotExistsAction::class, $this->postCharter($eStructure, self::CHARTER)[0], 'un compte hors du bureau pose la charte');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('amap/configuration:doDeleteCharterFile', ['amap' => $eStructure['id']])[0], 'un compte hors du bureau retire le PDF');
		$this->assertEquals(NULL, $this->read($eStructure)['charter'], 'le refus a écrit la charte');
		$this->assertEquals([\NotAllowedAction::class, 'canManage'], $this->executePage('ferme/'.$this->amap.'/configuration/charte', [], 'GET'), 'un compte hors du bureau ouvre l\'écran de la charte');

	}

	public function testThePublicPageExistsOnlyWithACharter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$this->configureForm($eStructure, [], NULL);

		$this->assertEquals(\NotExistsAction::class, $this->executePage($this->pathCharter(), [], 'GET')[0], 'la page de la charte existe sans charte');
		$this->assertEquals(\NotExistsAction::class, $this->executePage($this->pathCharter().'/pdf', [], 'GET')[0], 'son PDF aussi');

		$this->configureForm($eStructure, [], self::CHARTER);

		$this->assertEquals([\AmapAction::class, NULL], $this->executePage($this->pathCharter(), [], 'GET'), 'la page de la charte n\'existe pas avec une charte, ni pour un visiteur sans compte');
		$this->assertEquals(\NotExistsAction::class, $this->executePage($this->pathCharter().'/pdf', [], 'GET')[0], 'le PDF existe sans fichier joint');

		$eConfiguration = $this->read($eStructure);
		$html = new ConfigurationUi()->getCharter($eStructure, $eConfiguration);

		$this->assertFalse(str_contains($html, ConfigurationUi::urlCharterFile($eStructure)), 'elle propose un PDF qui n\'est pas joint');

		// Un hash posé en mémoire suffit : ce qui se vérifie est ce que la page propose, pas le fichier.
		$eConfiguration['charterFile'] = str_repeat('a', 19).'f';

		$this->assertTrue(str_contains(new ConfigurationUi()->getCharter($eStructure, $eConfiguration), 'href="'.ConfigurationUi::urlCharterFile($eStructure).'" data-ajax-download'), 'elle ne propose pas le PDF joint en téléchargement');

	}

	/**
	 * La charte se lit sans connexion et sous n'importe quel compte. Le bandeau y porte les menus
	 * du lecteur, aucun pour qui n'a ni fiche ni rôle dans l'AMAP, et jamais ceux du bureau.
	 */
	public function testTheCharterBandCarriesOnlyTheReadersMenus(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);
		$this->configureForm($this->getStructure($this->amap), [], self::CHARTER);

		foreach(['un visiteur sans compte' => new \user\User(), 'un compte sans rôle dans l\'AMAP' => $this->getUser($this->userProducer)] as $who => $eUser) {

			\user\ConnectionLib::setOnline($eUser);
			$this->forgetSeed();

			$this->assertFalse(class_exists($this->renderRoute($this->pathCharter(), $data)), 'la charte ne se rend pas pour '.$who);
			$this->assertEquals([], $data->amapMenus, 'le bandeau de la charte ouvre des menus à '.$who);

		}

	}

	public function testThePdfFileMissingFromStorageIsNotFound(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$this->configureForm($eStructure, [], self::CHARTER, self::FILE);

		$warnings = [];
		set_error_handler(function(int $level, string $message) use(&$warnings): bool {
			$warnings[] = $message;
			return TRUE;
		});

		try {
			$result = $this->executePage($this->pathCharter().'/pdf', [], 'GET');
		} finally {
			restore_error_handler();
		}

		$this->assertEquals(\NotExistsAction::class, $result[0], 'le PDF que le stockage a perdu existe');
		$this->assertEquals([], $warnings, 'la lecture d\'un fichier absent lève un avertissement');

	}

	public function testThePdfAloneIsACharter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->configureForm($eStructureAmap, [], NULL);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Inès'), $eProduct, $ePoint, $cDistribution->getIds()));

		$cases = [
			'le texte seul' => [self::CHARTER, NULL],
			'le PDF seul' => [NULL, self::FILE],
			'le texte et le PDF' => [self::CHARTER, self::FILE],
		];

		foreach($cases as $case => [$charter, $file]) {

			$this->connect(self::USER);

			$this->configureForm($eStructureAmap, [], $charter, $file);

			$this->assertTrue($this->read($eStructureAmap)->hasCharter(), 'avec '.$case.', la charte n\'existe pas');
			$this->assertEquals([\ViewAction::class, NULL], $this->toggleCharter($eStructureAmap, TRUE), 'avec '.$case.', l\'interrupteur ne s\'allume pas');
			$this->assertEquals([\AmapAction::class, NULL], $this->executePage($this->pathCharter(), [], 'GET'), 'avec '.$case.', la page publique n\'existe pas');

			$eConfiguration = $this->read($eStructureAmap);
			$html = new ConfigurationUi()->getCharter($eStructureAmap, $eConfiguration);

			$this->assertEquals($file !== NULL, str_contains($html, 'href="'.ConfigurationUi::urlCharterFile($eStructureAmap).'"'), 'avec '.$case.', la page publique ne propose pas le PDF qui existe, ou en propose un qui n\'existe pas');

			$this->assertTrue(str_contains($this->form(), 'name="fields[charter]"'), 'avec '.$case.', le formulaire public ne propose pas la case');
			$this->connect($this->userProducer);

			$this->assertTrue(str_contains($this->signPanel($eSubscription), 'name="acceptCharter"'), 'avec '.$case.', la signature ne propose pas la case');
			$this->assertFalse(StartLib::getSettings($eConfiguration)['form']['charterMissing'], 'avec '.$case.', la mise en route dit la charte à rédiger');
			$this->assertFalse(str_contains(ConfigurationUi::getFormFieldRow($eConfiguration, MembershipRequest::FIELD_CHARTER), 'disabled'), 'avec '.$case.', l\'interrupteur est verrouillé');

		}

		// La charte allumée ne tient plus que par le PDF : le texte se vide, le PDF ne se retire pas.
		$this->connect(self::USER);

		$this->configureForm($eStructureAmap, [MembershipRequest::FIELD_CHARTER], self::CHARTER, self::FILE);

		$this->assertEquals([\ViewAction::class, NULL], $this->postCharter($eStructureAmap, ''), 'le texte ne se vide pas sous l\'interrupteur allumé alors que le PDF reste');
		$this->assertEquals(NULL, $this->read($eStructureAmap)['charter']);

		$this->assertEquals([\FailAction::class, 'Configuration::charterFile.required'], $this->executePage('amap/configuration:doDeleteCharterFile', ['amap' => $eStructureAmap['id']]), 'le PDF qui porte seul la charte demandée se retire');
		$this->assertTrue(AlertUi::getError('Configuration::charterFile.required') !== NULL, 'et le refus a son message');
		$this->assertEquals(self::FILE, $this->read($eStructureAmap)['charterFile'], 'le refus a retiré le PDF');

	}

	public function testTheSwitchIsLockedWithoutACharter(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		foreach([FALSE, TRUE] as $on) {

			$eConfiguration = $this->configureForm($eStructure, $on ? [MembershipRequest::FIELD_CHARTER] : [], NULL);

			$row = ConfigurationUi::getFormFieldRow($eConfiguration, MembershipRequest::FIELD_CHARTER);
			$state = $on ? 'allumé' : 'éteint';

			$this->assertTrue(str_contains($row, 'field-switch disabled field-switch-'.($on ? 'on' : 'off')), 'l\'interrupteur '.$state.' sans charte n\'est pas verrouillé dans son état');
			$this->assertFalse(str_contains($row, 'data-ajax="'), 'l\'interrupteur '.$state.' sans charte garde son geste');
			$this->assertTrue(str_contains($row, 'href="'.ConfigurationUi::urlCharterSettings($eStructure).'"'), 'sa raison ne mène pas à l\'écran de la charte');

		}

		$this->assertFalse(str_contains(ConfigurationUi::getFormFieldRow($eConfiguration, MembershipRequest::FIELD_ADDRESS), 'disabled'), 'témoin : un autre interrupteur est verrouillé');

	}

	public function testEachUploadFailureSaysItsCause(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configureForm($eStructure, [], NULL);

		$cases = [
			'attachmentSize' => ['error' => UPLOAD_ERR_INI_SIZE, 'tmp_name' => ''],
			'Configuration::charterFile.missing' => ['error' => UPLOAD_ERR_NO_FILE, 'tmp_name' => ''],
			'Configuration::charterFile.received' => ['error' => UPLOAD_ERR_PARTIAL, 'tmp_name' => ''],
		];

		foreach($cases as $fail => $file) {

			$filesInitial = $_FILES;
			$_FILES = ['file' => $file];

			try {
				$result = $this->executePage('amap/configuration:doUploadCharterFile', ['amap' => $eStructure['id']]);
			} finally {
				$_FILES = $filesInitial;
			}

			$this->assertEquals([\FailAction::class, $fail], $result, 'l\'échec d\'envoi '.$file['error'].' ne dit pas sa cause');

			if(str_starts_with($fail, 'Configuration::')) {
				$this->assertTrue(AlertUi::getError($fail) !== NULL, 'le refus '.$fail.' n\'a pas de message');
			}

		}

		$this->assertTrue(AlertUi::getError('Configuration::charterFile.missing') !== AlertUi::getError('Configuration::charterFile.type'), 'un fichier absent se dit comme un fichier qui n\'est pas un PDF');
		$this->assertTrue(AlertUi::getError('Configuration::charterFile.received') !== AlertUi::getError('Configuration::charterFile.type'), 'un envoi interrompu se dit comme un fichier qui n\'est pas un PDF');

	}

	public function testTheFormOffersTheCharterOnlyWhenWritten(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configureForm($eStructure, [MembershipRequest::FIELD_CHARTER], self::CHARTER);

		$form = $this->form();

		$this->assertTrue(str_contains($form, 'name="fields[charter]"'), 'témoin : la case n\'est pas proposée avec une charte rédigée');
		$this->assertTrue(str_contains($form, '<a href="'.ConfigurationUi::urlCharter($eStructure).'" target="_blank">'), 'le libellé de la case ne mène pas à la charte dans un nouvel onglet');
		$this->assertEquals([\FailAction::class, 'MembershipRequest::fields.charter'], $this->executePage($this->pathRequest(), $this->request()), 'la charte rédigée et demandée n\'est pas exigée');

		// L'état que l'interrupteur refuse désormais, et qu'un collectif a pu poser avant : la case
		// renverrait à rien, elle n'est donc ni proposée ni exigée.
		$this->configureForm($eStructure, [MembershipRequest::FIELD_CHARTER], NULL);

		$this->assertFalse(str_contains($this->form(), 'name="fields[charter]"'), 'la case est proposée sans charte rédigée');
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage($this->pathRequest(), $this->request()), 'la case est exigée sans charte rédigée');

	}

	public function testTheBoardWritesAWelcomeText(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configureForm($eStructure, [], NULL);

		$this->assertEquals([\ViewAction::class, NULL], $this->postWelcome($eStructure, ''), 'un texte d\'accueil vide ne s\'enregistre pas');
		$this->assertEquals(NULL, $this->read($eStructure)['formWelcome'], 'un texte d\'accueil vide n\'est pas nul en base');
		$this->assertFalse(str_contains($this->form(), 'zzTest accueil'), 'témoin : le formulaire porte un texte d\'accueil qui n\'existe pas');

		$this->assertEquals([\ViewAction::class, NULL], $this->postWelcome($eStructure, self::WELCOME), 'le texte d\'accueil ne s\'écrit pas');
		$this->assertTrue(str_contains((string)$this->read($eStructure)['formWelcome'], 'zzTest accueil'), 'le texte d\'accueil écrit n\'est pas relu en base');
		$this->assertTrue(str_contains($this->form(), 'zzTest accueil'), 'le formulaire public ne porte pas le texte d\'accueil');

		// Le seul balisage qui compte ici : le texte se lit sur une page ouverte à tout visiteur.
		$this->assertEquals([\ViewAction::class, NULL], $this->postWelcome($eStructure, '<p>zzTest accueil, <a href="javascript:alert(1)">un lien piégé</a>.</p>'), 'un texte qui porte un lien piégé est refusé au lieu d\'être filtré');
		$this->assertFalse(str_contains((string)$this->read($eStructure)['formWelcome'], 'javascript:'), 'le lien piégé s\'écrit en base');
		$form = $this->form();

		$this->assertTrue(str_contains($form, 'un lien piégé'), 'témoin : le texte au lien piégé n\'est pas sur le formulaire public');
		$this->assertFalse(str_contains($form, 'alert(1)'), 'le lien piégé passe sur le formulaire public');

		$this->postWelcome($eStructure, self::WELCOME);

		$this->assertEquals([\FailAction::class, 'Configuration::formWelcome.check'], $this->postWelcome($eStructure, '<p>'.str_repeat('a', Configuration::model()->getPropertyRange('formWelcome')[1] + 1).'</p>'), 'un texte d\'accueil plus long que sa borne s\'écrit');
		$this->assertTrue(AlertUi::getError('Configuration::formWelcome.check') !== NULL, 'et le refus a son message');
		$this->assertTrue(str_contains((string)$this->read($eStructure)['formWelcome'], 'zzTest accueil'), 'le refus a changé le texte d\'accueil');

		$this->connect($this->userProducer);

		$this->assertEquals(\NotExistsAction::class, $this->postWelcome($eStructure, '<p>zzTest hors du bureau</p>')[0], 'un compte hors du bureau écrit le texte d\'accueil');

		$this->connect(self::USER);

		$this->configureForm($eStructure, [], NULL, features: ['charter']);

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateForm'], $this->postWelcome($eStructure, '<p>zzTest formulaire éteint</p>'), 'le texte d\'accueil s\'écrit formulaire éteint');
		$this->assertTrue(str_contains((string)$this->read($eStructure)['formWelcome'], 'zzTest accueil'), 'les refus ont changé le texte d\'accueil');

		$html = new ConfigurationUi()->getFormForm($eStructure, $this->read($eStructure));

		$this->assertTrue(str_contains($html, 'name="formWelcome"'), 'l\'écran du formulaire n\'a pas de champ pour écrire le texte d\'accueil');

		// La carte de Paramètres dit si le texte existe : une seule rangée change entre une configuration
		// sans texte et la même avec, sans que le test recopie ses libellés. La méthode est protégée,
		// seules les cartes la lisent.
		$method = new \ReflectionMethod(ConfigurationUi::class, 'getFeatureSettings');

		$eConfigurationWith = $this->read($eStructure);
		$eConfigurationWithout = clone $eConfigurationWith;
		$eConfigurationWithout['formWelcome'] = NULL;

		$changed = array_keys(array_diff_assoc(
			array_map(fn(array $row) => $row[2], $method->invoke(NULL, $eConfigurationWith, 'form')),
			array_map(fn(array $row) => $row[2], $method->invoke(NULL, $eConfigurationWithout, 'form'))
		));

		$this->assertEquals([1], $changed, 'la carte du formulaire dans Paramètres ne dit pas, juste sous l\'adresse, si le texte d\'accueil existe');

	}

	public function testTheStartSaysTheCharterIsToWrite(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$eConfiguration = $this->configureForm($eStructure, [MembershipRequest::FIELD_CHARTER], NULL);

		$this->assertTrue(StartLib::getSettings($eConfiguration)['form']['charterMissing'], 'la charte demandée sans texte ne manque pas');

		$eConfiguration = $this->configureForm($eStructure, [MembershipRequest::FIELD_CHARTER], self::CHARTER);

		$this->assertFalse(StartLib::getSettings($eConfiguration)['form']['charterMissing'], 'la charte rédigée manque');

		$eConfiguration = $this->configureForm($eStructure, [], NULL);

		$this->assertFalse(StartLib::getSettings($eConfiguration)['form']['charterMissing'], 'la charte que le formulaire ne demande pas manque');

	}

	/**
	 * Ce qui est signé reste dit : charte éteinte, le PDF d'engagement d'une souscription signée la
	 * charte lue dit encore que l'adhérent l'a lue, sans lien vers sa page fermée ; rallumée, le lien
	 * revient. Le PDF est remis à l'adhérent, son texte est le contrat éprouvé.
	 */
	public function testTheSignedCharterStaysSaidWithoutItsLinkWhenOff(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->configureForm($eStructureAmap, [], self::CHARTER);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Inès'), $eProduct, $ePoint, $cDistribution->getIds()));

		SubscriptionLib::sign($eSubscription, $this->consent());

		$link = 'href="'.ConfigurationUi::urlCharterAbsolute($eStructureAmap).'"';

		foreach([['1', TRUE], ['0', FALSE], ['1', TRUE]] as [$value, $on]) {

			$case = $on ? 'charte allumée' : 'charte éteinte';

			$this->connect(self::USER);
			$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateFeatures', ['amap' => $eStructureAmap['id'], 'feature' => 'charter', 'value' => $value]), $case.' : l\'interrupteur ne répond pas');
			$this->forgetSeed();

			$this->connect($this->userProducer);

			$pdf = $this->engagement($eSubscription);

			$this->assertTrue(str_contains($pdf, 'charte de l'), $case.' : le PDF ne dit plus que l\'adhérent a lu la charte');
			$this->assertEquals($on, str_contains($pdf, $link), $case.' : le PDF mène à la page de la charte, ou n\'y mène plus');

		}

	}

	public function testTheSignatureAsksTheCharterOnlyWhenWritten(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->configureForm($eStructureAmap, [], self::CHARTER);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Inès'), $eProduct, $ePoint, $cDistribution->getIds()));

		$body = $this->signPanel($eSubscription);

		$this->assertTrue(str_contains($body, 'name="acceptCharter"'), 'témoin : la case n\'est pas proposée avec une charte rédigée');
		$this->assertTrue(str_contains($body, '<a href="'.ConfigurationUi::urlCharter($eStructureAmap).'" target="_blank">'), 'le libellé de la case ne mène pas à la charte dans un nouvel onglet');
		$this->assertEquals([\FailAction::class, 'Subscription::acceptCharter.check'], $this->executePage('amap/subscription:doSign', ['id' => $eSubscription['id'], 'acceptConditions' => '1']), 'la charte rédigée n\'est pas exigée');

		SubscriptionLib::sign($eSubscription, $this->consent());

		$this->assertTrue(str_contains($this->engagement($eSubscription), 'href="'.ConfigurationUi::urlCharterAbsolute($eStructureAmap).'"'), 'la phrase du document d\'engagement ne mène pas à la charte');

		$this->configureForm($eStructureAmap, [], NULL);

		$eSubscriptionWithout = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Jules'), $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertFalse(str_contains($this->signPanel($eSubscriptionWithout), 'name="acceptCharter"'), 'la case est proposée sans charte rédigée');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionWithout['id'], 'acceptConditions' => '1']), 'la case est exigée sans charte rédigée');

		$eSubscriptionSigned = Subscription::model()
			->select(['status', 'acceptCharter'])
			->whereId($eSubscriptionWithout['id'])
			->get();

		$this->assertEquals(Subscription::SIGNED, $eSubscriptionSigned['status'], 'la souscription sans charte n\'est pas signée');
		$this->assertFalse((bool)$eSubscriptionSigned['acceptCharter'], 'une charte qui n\'existe pas est écrite comme lue');
		$this->assertFalse(str_contains($this->engagement($eSubscriptionWithout), 'href="'.ConfigurationUi::urlCharterAbsolute($eStructureAmap).'"'), 'le document d\'engagement mène à une charte qui n\'existe pas');

	}

	public function testTheCharterOffIsProposedNowhere(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->configureForm($eStructureAmap, [MembershipRequest::FIELD_CHARTER], self::CHARTER, self::FILE);

		$eUserMember = $this->getUser($this->userEmployee);

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Inès', $eUserMember), $eProduct, $ePoint, $cDistribution->getIds()));
		$eSubscriptionOther = $this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Jules'), $eProduct, $ePoint, $cDistribution->getIds()));

		foreach([FALSE, TRUE] as $on) {

			$case = $on ? 'charte rallumée' : 'charte éteinte';

			$this->connect(self::USER);

			$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateFeatures', ['amap' => $eStructureAmap['id'], 'feature' => 'charter', 'value' => $on ? '1' : '0']), $case.' : l\'interrupteur ne répond pas');
			$this->assertEquals($on, $this->read($eStructureAmap)->hasCharter(), $case.' : l\'adhérent a une charte à lire, ou n\'en a plus');

			$this->assertEquals($on ? \AmapAction::class : \NotExistsAction::class, $this->executePage('ferme/'.$this->amap.'/configuration/charte', [], 'GET')[0], $case.' : l\'écran de rédaction');
			$this->assertEquals($on ? [\ViewAction::class, NULL] : [\NotExpectedAction::class, 'acceptUpdateCharter'], $this->postCharter($eStructureAmap, self::CHARTER), $case.' : la rédaction du texte');
			$this->assertEquals($on, str_contains($this->form(), 'name="fields[charter]"'), $case.' : la case du formulaire public');
			$this->assertEquals($on, StartLib::getSettings($this->configureForm($eStructureAmap, [MembershipRequest::FIELD_CHARTER], NULL, features: $on ? ['form', 'charter'] : ['form']))['form']['charterMissing'], $case.' : la mise en route réclame la charte demandée sans texte');

			$this->configureForm($eStructureAmap, [MembershipRequest::FIELD_CHARTER], self::CHARTER, self::FILE, features: $on ? ['form', 'charter'] : ['form']);

			$this->assertEquals($on ? \AmapAction::class : \NotExistsAction::class, $this->executePage($this->pathCharter(), [], 'GET')[0], $case.' : la page publique');
			// Le hash du PDF ne porte aucun fichier : rallumée, la page du PDF le trouve absent du stockage,
			// éteinte elle s'arrête avant, sur la charte.
			[$action, $reason] = $this->executePage($this->pathCharter().'/pdf', [], 'GET');
			$this->assertEquals(\NotExistsAction::class, $action, $case.' : la page du PDF sert un fichier absent');
			$this->assertEquals($on, str_contains((string)$reason, 'amap\\Configuration charterFile'), $case.' : la page du PDF ne s\'arrête pas où il faut');

			$this->connect($eUserMember['id']);

			$this->assertEquals($on, in_array('membership', CustomerLib::getSpace($eStructureAmap), TRUE), $case.' : l\'onglet Adhésion de Mon espace, où se lit la charte');

			$this->connect($this->userProducer);

			$this->assertEquals($on, str_contains($this->signPanel($eSubscription), 'name="acceptCharter"'), $case.' : la case de la signature');

		}

		// Éteinte, la signature ne l'exige pas et ne l'écrit pas lue.
		$this->connect(self::USER);
		$this->configureForm($eStructureAmap, [MembershipRequest::FIELD_CHARTER], self::CHARTER, self::FILE, features: ['form']);
		$this->connect($this->userProducer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/subscription:doSign', ['id' => $eSubscriptionOther['id'], 'acceptConditions' => '1']), 'charte éteinte, la signature exige la case');

		$eSubscriptionSigned = Subscription::model()
			->select(['status', 'acceptCharter'])
			->whereId($eSubscriptionOther['id'])
			->get();

		$this->assertEquals(Subscription::SIGNED, $eSubscriptionSigned['status'], 'charte éteinte, la souscription n\'est pas signée');
		$this->assertFalse((bool)$eSubscriptionSigned['acceptCharter'], 'charte éteinte, la souscription l\'écrit lue');

		// Et le formulaire public reçoit la demande sans la case.
		$this->assertEquals([\ViewAction::class, NULL], $this->executePage($this->pathRequest(), $this->request()), 'charte éteinte, le formulaire exige la case');

	}

	/**
	 * Les réglages du formulaire, posés en entier.
	 *
	 * Sans `build()` : le test pose aussi l'état que l'interrupteur refuse désormais, la charte demandée
	 * sans texte, celui d'un collectif qui l'avait allumé avant que la charte ne s'écrive, et c'est ce
	 * cas qu'il éprouve. Le texte passe par la conversion de l'éditeur, comme `build()` l'aurait fait.
	 * Le hash du PDF est posé sans fichier, que `CharterLib` aurait écrit : les écrans ne lisent
	 * que le hash, et la page du téléchargement doit justement savoir le fichier absent.
	 */
	private function configureForm(\structure\Structure $eStructure, array $fields, ?string $charter, ?string $charterFile = NULL, array $features = ['form', 'charter']): Configuration {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$eConfiguration['features'] = $features;
		$eConfiguration['formFields'] = $fields;
		$eConfiguration['charter'] = ($charter === NULL) ? NULL : new \editor\XmlLib()->fromHtml($charter);
		$eConfiguration['charterFile'] = $charterFile;

		ConfigurationLib::update($eConfiguration, ['features', 'formFields', 'charter', 'charterFile']);

		$this->forgetSeed();

		return $eConfiguration;

	}

	private function read(\structure\Structure $eStructure): Configuration {

		$this->forgetSeed();

		return ConfigurationLib::readByStructure($eStructure);

	}

	private function toggleCharter(\structure\Structure $eStructure, bool $on): array {

		return $this->executePage('amap/configuration:doUpdateFormField', [
			'amap' => $eStructure['id'],
			'field' => MembershipRequest::FIELD_CHARTER,
			'value' => $on ? '1' : '0'
		]);

	}

	private function postCharter(\structure\Structure $eStructure, string $charter): array {

		return $this->executePage('amap/configuration:doUpdateCharter', [
			'amap' => $eStructure['id'],
			'charter' => $charter
		]);

	}

	private function postWelcome(\structure\Structure $eStructure, string $formWelcome): array {

		return $this->executePage('amap/configuration:doUpdateFormWelcome', [
			'amap' => $eStructure['id'],
			'formWelcome' => $formWelcome
		]);

	}

	private function pathCharter(): string {
		return 'amap/'.$this->amap.'/charte';
	}

	private function pathRequest(): string {
		return 'amap/'.$this->amap.'/adherer/:doCreate';
	}

	private function request(): array {

		return [
			'firstName' => 'Camille',
			'lastName' => 'zzTest charte',
			'email' => 'zztest.charte@example.org',
			'phone' => '0639980000'
		];

	}

	/** Le formulaire public, rendu sur ce que sa page prépare. */
	private function form(): string {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/'.$this->amap.'/adherer', [], 'GET'));

		return new MembershipRequestUi()->getForm($data->eStructure, $data->eConfiguration, $data->e);

	}

	private function signPanel(Subscription $eSubscription): string {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/subscription:sign', ['id' => $eSubscription['id']], 'GET'));

		return new SubscriptionUi()->sign($data->e, $data->counts, $data->placeFreeFrom)->body;

	}

}
?>
