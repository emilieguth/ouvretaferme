<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * L'e-mail du lien de la visio sur le modèle d'un réseau, et les phrases qui promettent une place à une
 * personne en attente, qu'une date sans liste d'attente ne tient pas.
 *
 * Le modèle se lit dans un package que ce fichier, publié, ne nomme pas : il est passé à `getLinkedMail()`,
 * et le chemin par le panneau se prouve dans `mail/test/CustomizeLinked.t.php`.
 *
 * Aucun e-mail n'est écrit : tout se lit par les rendus.
 *
 * Lancement : dev/test package=learning file=DateLinkedMail
 */
class DateLinkedMailTest extends LearningDateFixtureTest {

	const WAITING = 'personne en attente';

	/**
	 * Le haut de l'e-mail, le lien d'annulation et le contact ne dépendent pas du modèle.
	 */
	public function testKeepsWhatTheNetworkDoesNotWrite(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createRemote();
		$eDateEnrollment = $this->getLine($this->enrollPublicConfirmed($eDate, 'zztest.modele@example.org')['id']);

		$eDateEnrollment['eCommunity'] = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

		[, $text, $html] = $this->render($eDateEnrollment, NULL, 'Un texte du réseau.');

		$this->assertTrue(str_contains($text, 'Un texte du réseau.'), 'le texte du réseau part : '.$text);
		$this->assertTrue(str_contains($text, s("Rejoindre la visio")."\n".$eDate['link']), 'sous le bouton de la visio : '.$text);
		$this->assertTrue(str_contains($text, $eDateEnrollment['token']), 'la ligne publique s\'annule toujours par son jeton : '.$text);
		$this->assertTrue(str_contains($text, 'Pour en savoir plus, écrivez à '), 'et sait à qui écrire : '.$text);
		$this->assertTrue(strpos($html, 'Un texte du réseau.') < strpos($html, 'Un empêchement'), 'le texte du réseau précède l\'annulation');

	}

	/**
	 * La règle du paragraphe et le remplacement passent par une seule fonction, en un seul passage : une
	 * adresse e-mail n'est jamais une variable, une valeur posée ne se relit pas.
	 */
	public function testVariables(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createRemote();
		$eDateEnrollment = $this->getLine($this->enrollConfirmed($eDate, $this->createPerson())['id']);

		[, , $html] = $this->render($eDateEnrollment, NULL, "Écrivez à contact@finances.example.org.\n\nOu à x@dossier.example.org.\n\n@dossier porte tout.\n\nVenez @DATE, de @debut à @fin.\n\n@inconnue reste.");

		$this->assertTrue(str_contains($html, 'contact@finances.example.org'), 'une adresse qui contient @fin reste entière : '.$html);
		$this->assertTrue(str_contains($html, 'x@dossier.example.org'), 'une adresse qui contient @dossier reste entière, et son paragraphe avec elle');
		$this->assertFalse(str_contains($html, 'porte tout'), 'sans dossier sur la date, le paragraphe qui le cite ne part pas');
		$this->assertTrue(str_contains($html, 'Venez '.mb_strtolower(DateUi::getDays($eDate)).', de '), 'les variables, sans égard à la casse : '.$html);
		$this->assertFalse(str_contains($html, '@DATE') or str_contains($html, ' @debut') or str_contains($html, ' @fin'), 'toutes remplacées : '.$html);
		$this->assertTrue(str_contains($html, '@inconnue reste.'), 'un nom qu\'aucune variable ne porte reste écrit');

		$this->writePreparation($eDate, "Lisez @fin avant.\nPuis https://exemple.org/a.");

		[, , $html] = $this->render($this->getLine($eDateEnrollment['id']), NULL, '@preparation');

		$this->assertTrue(str_contains($html, 'Lisez @fin avant.<br/>Puis '), 'une valeur qui contient @fin ne se remplace pas à son tour : '.$html);
		$this->assertEquals(1, preg_match('#<a href="https://exemple\.org/a"[^>]*>https://exemple\.org/a</a>\.#', $html), 'et l\'adresse qu\'elle écrit devient un lien : '.$html);

		$this->writeFolder($eDate, 'https://partage.example.org/zztest');

		[, $text, $html] = $this->render($this->getLine($eDateEnrollment['id']), NULL, '@dossier porte tout.');

		$this->assertEquals(1, preg_match('#<a href="https://partage\.example\.org/zztest"[^>]*>[^<]+</a> porte tout\.#', $html), 'avec un dossier, le paragraphe part : '.$html);
		$this->assertTrue(str_contains($text, 'https://partage.example.org/zztest'), 'et la version texte garde l\'adresse : '.$text);

	}

	public function testSubject(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createRemote();
		$eDateEnrollment = $this->getLine($this->enrollConfirmed($eDate, $this->createPerson())['id']);
		$day = mb_strtolower(DateUi::getDays($eDate));

		$this->assertEquals('Rendez-vous '.$day.' à l\'adresse x@fin.example.org', $this->render($eDateEnrollment, 'Rendez-vous @date à l\'adresse x@fin.example.org', 'Texte')[0], 'le titre passe par la même fonction, sans entité');
		$titleCode = 'Le lien de la visio « '.$eDate['course']['name'].' » du '.$day;

		$this->assertEquals($titleCode, $this->render($eDateEnrollment, NULL, 'Texte')[0], 'sans titre écrit, celui du code, qui nomme la formation');
		$this->assertTrue(str_contains($this->render($eDateEnrollment, NULL, 'Texte')[2], '>Bonjour '.encode($eDateEnrollment->getFirstName()).',</div>'), 'le titre de l\'e-mail salue la personne par son prénom');
		$this->assertEquals($titleCode, $this->render($eDateEnrollment, DateEnrollmentUi::getCustomizeDefault(DateEnrollment::CUSTOMIZE_LINKED)[0], 'Texte')[0], 'le titre par défaut nomme la formation et dit « du » par @dudate, comme celui du code');

		$this->writePreparation($eDate, "Une ligne\nUne autre");

		$this->assertEquals('Une ligne Une autre', $this->render($this->getLine($eDateEnrollment['id']), '@preparation', 'Texte')[0], 'un en-tête de courriel tient sur une ligne');

		$this->assertEquals($titleCode, $this->render($eDateEnrollment, 'Lien @visio et @dossier', 'Texte')[0], 'un titre qui cite une valeur vide reprend celui du code');

		$url = 'https://exemple.org/'.str_repeat('a&b', 100000);

		$this->assertTrue(str_contains($this->render($eDateEnrollment, NULL, 'Avant '.$url.' après')[1], 'Avant '), 'une très longue adresse garde son paragraphe');

		$text = $this->render($eDateEnrollment, NULL, 'Premier'.str_repeat("\n", 50000).'Second')[1];

		$this->assertTrue(str_contains($text, 'Premier') and str_contains($text, 'Second'), 'une très longue suite de lignes vides garde le texte');

	}

	/**
	 * `preparation` est dans la liste de la fiche technique, sans paraitre sur la fiche.
	 */
	public function testRecommendedForPublication(): void {

		$values = array_fill_keys(CourseLib::getPropertiesDetails(), NULL) + ['objectivesListedAt' => NULL, 'cObjective' => new \Collection()];

		$this->assertEquals(['details'], CourseLib::getRecommendedForPublication(new Course(['preparation' => 'Créer un compte.'] + $values)), 'à préparer seul ne remplit pas la fiche');
		$this->assertEquals([], CourseLib::getRecommendedForPublication(new Course(['objectives' => 'Savoir planifier.'] + $values)), 'une rubrique de la fiche la remplit');

	}

	/**
	 * Le modèle est du texte : aucun HTML du réseau n'entre dans un e-mail envoyé sous la marque du produit.
	 */
	public function testEncoded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createRemote();
		$eDateEnrollment = $this->getLine($this->enrollConfirmed($eDate, $this->createPerson())['id']);

		[, $text, $html] = $this->render($eDateEnrollment, NULL, "<script>x</script> <b>gras</b> \"https://exemple.org/page?a=1&b=2\", https://exemple.org/fin.");

		$this->assertFalse(str_contains($html, '<script>x'), 'une balise reste du texte : '.$html);
		$this->assertTrue(str_contains($html, '&lt;b&gt;gras&lt;/b&gt;'), 'et s\'affiche telle quelle');
		$this->assertEquals(1, preg_match('#&quot;<a href="https://exemple\.org/page\?a=1&amp;b=2"[^>]*>https://exemple\.org/page\?a=1&amp;b=2</a>&quot;,#', $html), 'une adresse entre guillemets s\'arrête au guillemet : '.$html);
		$this->assertEquals(1, preg_match('#<a href="https://exemple\.org/fin"[^>]*>https://exemple\.org/fin</a>\.#', $html), 'et hors de la ponctuation qui la suit : '.$html);
		$this->assertTrue(str_contains($text, 'https://exemple.org/page?a=1&b=2'), 'la version texte garde l\'adresse : '.$text);

	}

	/**
	 * Une promesse de place à une personne en attente n'est tenue que par une date qui a une liste. Toutes
	 * les autres dates gardent la phrase d'aujourd'hui, quels que soient ses financeurs.
	 */
	public function testWaitingList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$cases = [
			'VIVEA sans liste' => [TRUE, FALSE, FALSE],
			'VIVEA avec liste' => [TRUE, TRUE, TRUE],
			'hors VIVEA' => [FALSE, FALSE, TRUE],
		];

		$eCourse = $this->seed(Course::REMOTE);

		foreach($cases as $name => [$vivea, $waitingList, $expected]) {

			$eDate = DateLib::getById($this->createDate($eCourse, 5)['id']);

			// Hors de `build()`, qui vérifierait que ces valeurs sont celles de l'enum : le formulaire n'est pas ce que le cas éprouve.
			Date::model()->update($eDate, [
				'priceCustom' => TRUE,
				'funding' => $vivea ? new \Set(Course::VIVEA) : NULL,
				'waitingList' => $waitingList
			]);

			$lines = [
				'membre' => $this->getLine($this->enrollConfirmed($eDate, $this->createPerson())['id']),
				'public' => $this->getLine($this->enrollPublicConfirmed($eDate, 'zztest.attente'.uniqid().'@example.org')['id']),
			];

			foreach($lines as $who => $eDateEnrollment) {

				$eDateEnrollment['accountExists'] = TRUE;
				$eDateEnrollment['levelMissing'] = FALSE;
				$eDateEnrollment['eCommunity'] = \structure\CommunityLib::getByStructure($this->eStructureNetwork);
				$eDateEnrollment['date']['course']['lessons'] = 0;
				VisioLib::fillVisioLink(new \Collection([$eDateEnrollment]));

				$ui = new DateEnrollmentUi();
				$eStructure = \structure\StructureLib::getById($this->eStructureNetwork, ['id', 'name', 'legalEmail']);

				$mails = [
					'remind' => $ui->getRemindMail($eDateEnrollment, $eStructure, new Supervisor()),
					'confirmed' => $ui->getConfirmedMail($eDateEnrollment),
					'seatGiven' => $ui->getSeatGivenMail($eDateEnrollment),
					'linked' => $ui->getLinkedMail($eDateEnrollment, $eStructure, new Supervisor()),
				];

				$eDateEnrollmentRequested = clone $eDateEnrollment;
				$eDateEnrollmentRequested['status'] = DateEnrollment::REQUESTED;

				$mails['received'] = $ui->getReceivedMail($eDateEnrollmentRequested, $eStructure, new Supervisor());
				$mails['seatRequested'] = $ui->getSeatRequestedMail($eDateEnrollmentRequested, $eStructure, new Supervisor());

				foreach($mails as $mail => [, $text]) {
					$this->assertEquals($expected, str_contains($text, self::WAITING), $name.', '.$who.', '.$mail.' : '.$text);
					$this->assertTrue(str_contains($text, 'Un empêchement ?'), $name.', '.$who.', '.$mail.' : l\'annulation reste dite');
				}

			}

			$this->assertEquals($expected, $lines['membre']['date']->hasWaitingList(), $name.' : l\'engagement, qui lit la même date, promet une place en attente');

		}

	}

	/**
	 * Le dossier suit le lien de la visio : une date sans séance en visio n'en porte pas.
	 */
	public function testFolderFollowsTheLink(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->createRemote();

		$this->actAs($this->eUserAdmin);

		$post = fn(string $sharedFolderUrl, string $mode): array => $this->executePage('learning/date:doUpdate', [
			'id' => (string)$eDate['id'],
			'link' => 'https://visio.example.org/zztest',
			'sharedFolderUrl' => $sharedFolderUrl,
			'seats' => '',
		] + $this->postSequences([
			[substr($eDate['startAt'], 0, 10), '09:00', '12:00', $mode, ($mode === DateSequence::ONSITE) ? 'Salle' : ''],
		]));

		$this->assertEquals([\FailAction::class, 'Date::sharedFolderUrl.check'], $post('dossier', DateSequence::REMOTE), 'un dossier qui n\'est pas une adresse est refusé');

		$this->assertEquals([\ReloadAction::class, NULL], $post('https://partage.example.org/zztest', DateSequence::REMOTE), 'une adresse se pose');
		$this->assertEquals('https://partage.example.org/zztest', DateLib::getById($eDate['id'])['sharedFolderUrl'], 'et s\'écrit');

		$this->assertEquals([\ReloadAction::class, NULL], $post('https://partage.example.org/zztest', DateSequence::ONSITE), 'la date passe sur place');

		$eDate = DateLib::getById($eDate['id']);

		$this->assertEquals(NULL, $eDate['sharedFolderUrl'], 'sans séance en visio, le dossier s\'efface');
		$this->assertEquals(NULL, $eDate['link'], 'avec le lien');

	}

	private function createRemote(): Date {
		return DateLib::getById($this->createDate($this->seed(Course::REMOTE), 5)['id']);
	}

	private function render(DateEnrollment $eDateEnrollment, ?string $subject, string $template): array {

		VisioLib::fillVisioLink(new \Collection([$eDateEnrollment]));

		return new DateEnrollmentUi()->getLinkedMail($eDateEnrollment, \structure\StructureLib::getById($this->eStructureNetwork, ['id', 'name', 'legalEmail']), new Supervisor(), $subject, $template);

	}

	/**
	 * Hors de `build()`, qui en borne la longueur : le panneau le tient, ce fichier éprouve le rendu.
	 */
	private function writePreparation(Date $eDate, string $preparation): void {
		Course::model()->update($eDate['course'], ['preparation' => $preparation]);
	}

	/**
	 * Hors de `build()`, qui vérifie que c'est une adresse : celle-ci en est une, ce fichier éprouve le rendu.
	 */
	private function writeFolder(Date $eDate, string $sharedFolderUrl): void {
		Date::model()->update($eDate, ['sharedFolderUrl' => $sharedFolderUrl]);
	}

}
?>
