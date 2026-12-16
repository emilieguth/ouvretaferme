<?php
namespace learning;

require_once __DIR__.'/LearningDateFixture.t.php';

/**
 * Le mail de clôture d'une date que VIVEA finance (lot G194) : la lecture du PDF des certificats, le
 * contrôle de sa page 1 contre les pages qui suivent, l'appariement d'une page à une place par le nom,
 * les choix que l'envoi exige, la pièce de chaque e-mail, le second dépôt, l'effacement du PDF entier
 * et la purge de nuit, puis les droits.
 *
 * Le PDF est fabriqué ici, de la forme de celui de VIVEA, sur des noms fictifs : une page 1 qui
 * récapitule les présents, puis une page par stagiaire. Le dépôt écrit sur le disque du stockage, que
 * le `rollBack()` de la fixture n'annule pas : chaque test efface les fichiers qu'il a posés. Les
 * adresses du décor sont en `example.org`, hors de `MailSetting::$devSendOnly` : aucun e-mail ne part.
 *
 * Lancement : dev/test package=learning file=DateCertificate
 */
class DateCertificateTest extends LearningDateFixtureTest {

	/** L'administrateur du réseau G7 du décor, qui écrit les formations du sien. */
	const EMAIL_OTHER_NETWORK = 'decor.g7.admin@example.org';

	private array $dates = [];

	public function tearDown(): void {

		$libMedia = new \media\LearningDateCertificateUi();

		foreach($this->dates as $dateId) {

			$hashes = DateCertificate::model()
				->select('hash')
				->whereDate($dateId)
				->getColumn('hash');

			$hashes[] = Date::model()
				->select('certificateHash')
				->whereId($dateId)
				->getValue('certificateHash');

			foreach(array_filter($hashes) as $hash) {
				\media\MediaSetting::$mediaDriver->delete($libMedia->getBasenameByHash($hash));
			}

		}

		$this->dates = [];

		parent::tearDown();

	}

	/**
	 * Le nom d'une page et la liste de la page 1 se lisent avec leurs accents, leurs traits d'union et
	 * leurs espaces, et un nom se compare sans eux, dans les deux ordres.
	 */
	public function testRead(): void {

		$this->assertEquals('EXEMPLE-TEST Aïda', DateCertificateLib::readName("CERTIFICAT DE REALISATION\nMadame  EXEMPLE-TEST Aïda\na réalisé 2h00 de formation"), 'un nom sur deux lignes');
		$this->assertEquals('DE LA FONTAINE Jean-Pierre', DateCertificateLib::readName('Monsieur DE LA FONTAINE Jean-Pierre a realise 7h00 de formation'), 'un nom composé, sans accents');
		$this->assertEquals(NULL, DateCertificateLib::readName('Une page sans stagiaire'), 'une page sans nom');

		$this->assertEquals(['EXEMPLE-TEST Aïda', 'DE LA FONTAINE Jean-Pierre'], DateCertificateLib::readRecap("CERTIFICATS DE REALISATION\nStagiaires présents :\nEXEMPLE-TEST Aïda (2h00)\nDE LA FONTAINE Jean-Pierre ( 7 h )"), 'la liste de la page 1');
		$this->assertEquals(NULL, DateCertificateLib::readRecap('Madame EXEMPLE-TEST Aïda a réalisé 2h00 de formation'), 'une page 1 qui n\'est pas un récapitulatif');

		$eDateEnrollment = new DateEnrollment(['user' => new \user\User(), 'firstName' => 'Jean Pierre', 'lastName' => 'de La Fontaine']);

		$this->assertTrue(in_array(toFqn('DE LA FONTAINE Jean-Pierre'), DateCertificateLib::getKeys($eDateEnrollment), TRUE), 'le nom puis le prénom');
		$this->assertTrue(in_array(toFqn('Jean-Pierre DE LA FONTAINE'), DateCertificateLib::getKeys($eDateEnrollment), TRUE), 'le prénom puis le nom');

	}

	/**
	 * Le dépôt refuse ce qui n'est pas un PDF, un PDF dont aucune page ne porte de nom et un PDF trop
	 * long : rien ne s'écrit alors.
	 */
	public function testUploadRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$cases = [
			'file.type' => 'pas un PDF',
			'file.vivea' => $this->getPdf([['Une première page sans récapitulatif'], ['Une page sans nom de stagiaire']]),
			'file.pages' => $this->getPdf(array_fill(0, DateCertificate::PAGES_MAX + 1, ['Une page'])),
		];

		foreach($cases as $fail => $content) {

			$fw = new \FailWatch();

			DateCertificateLib::upload(DateLib::getById($eDate['id']), 'certificats', $content);

			$this->assertTrue($fw->has('DateCertificate::'.$fail), 'refusé : '.$fail);

		}

		$this->assertEquals(0, DateCertificateLib::getByDate($eDate)->count(), 'aucune page écrite');
		$this->assertEquals(NULL, DateLib::getById($eDate['id'])['certificateHash'], 'aucun fichier posé');

	}

	/**
	 * Le récapitulatif tel que Ghostscript lit celui de VIVEA : le renvoi de note « 1 » qui suit chaque
	 * durée tombe sur la ligne au-dessus du nom, et une fois dans la parenthèse. Tous les noms se lisent,
	 * et le récapitulatif concorde avec les pages.
	 */
	public function testRecapFootnote(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$names = ['EXEMPLE-TEST Aïda', 'FICTIF Jérôme', 'DE LA FONTAINE Jean-Pierre'];

		$recap = [
			'CERTIFICATS DE REALISATION FORMATION N° R000/2026/0000',
			'Stagiaires présents :',
			'1',
			'EXEMPLE-TEST Aïda (2h00    )',
			'FICTIF Jérôme (2h00   1)',
			'1',
			'DE LA FONTAINE Jean-Pierre (2h00    )',
		];

		$this->assertEquals($names, DateCertificateLib::readRecap(implode("\n", $recap)), 'le renvoi dans la parenthèse ne fait pas perdre le nom, celui de la ligne au-dessus n\'en devient pas un');

		$eDate = $this->seedClosing();

		$this->upload($eDate, $this->getPdf(array_merge([$recap], $this->getPages($names))));

		$eDate = DateLib::getById($eDate['id']);
		DateCertificateLib::fillRecap($eDate);

		$this->assertEquals(['recap' => 3, 'pages' => 3, 'same' => TRUE, 'unread' => []], $eDate['closingRecap'], 'le récapitulatif concorde avec les pages');

	}

	/**
	 * Un récapitulatif qui ne concorde pas avec les pages ne retient pas le dépôt : les pages font foi,
	 * et la date garde l'écart pour l'envoi. Une page sans nom ne part à personne, et la date la garde
	 * aussi.
	 */
	public function testRecapMismatch(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda', 'FICTIF Jérôme'], ['EXEMPLE-TEST Aïda']));

		$eDate = DateLib::getById($eDate['id']);
		$eDate['cDateCertificate'] = DateCertificateLib::getByDate($eDate);
		DateCertificateLib::fillRecap($eDate);

		$this->assertEquals(2, $eDate['cDateCertificate']->count(), 'chaque page qui porte un nom devient un certificat');
		$this->assertEquals(['recap' => 1, 'pages' => 2, 'same' => FALSE, 'unread' => []], $eDate['closingRecap'], 'l\'écart se lit sur la date');

		$recap = ['CERTIFICATS DE REALISATION FORMATION N° R000/2026/0000', 'Stagiaires présents :', 'EXEMPLE-TEST Aïda (2h00)', 'FICTIF Jérôme (2h00)'];

		$this->upload($eDate, $this->getPdf([$recap, ['Madame EXEMPLE-TEST Aïda a réalisé 2h00 de formation'], ['Une page illisible'], ['Monsieur FICTIF Jérôme a réalisé 2h00 de formation']]));

		$eDate = DateLib::getById($eDate['id']);
		$eDate['cDateCertificate'] = DateCertificateLib::getByDate($eDate);
		DateCertificateLib::fillRecap($eDate);

		$this->assertEquals([2, 4], $eDate['cDateCertificate']->getColumn('page'), 'la page sans nom n\'est pas un certificat, les autres gardent leur numéro');
		$this->assertEquals(['recap' => 2, 'pages' => 2, 'same' => TRUE, 'unread' => [3]], $eDate['closingRecap'], 'la page sans nom se lit sur la date');

	}

	/**
	 * Les pages qui ne partent pas, dans l'ordre du PDF et chacune avec sa raison, quel que soit l'ordre
	 * dans lequel les raisons se trouvent : une place sans adresse, une page sans nom, un nom qu'aucune
	 * place ne porte, une place absente au pointage. La raison `served` est éprouvée par
	 * `testSecondUpload`.
	 */
	public function testLeft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollmentAida = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDateEnrollmentJerome = $this->enrollNamed($eDate, 'Jérôme', 'Fictif', DateEnrollment::FARMER);
		$this->enrollNamed($eDate, 'Inès', 'Garcia-Lopez', DateEnrollment::FARMER);

		// Hors de `build()` : la page publique exige une adresse, le cas éprouve une place qui l'a perdue.
		DateEnrollment::model()->update($eDateEnrollmentJerome, ['email' => NULL]);

		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollmentAida, $eDateEnrollmentJerome]);

		$names = ['FICTIF Jérôme', 'INCONNUE Lou', 'EXEMPLE-TEST Aïda', 'GARCIA-LOPEZ Inès'];
		[$pageJerome, $pageLou, $pageAida, $pageInes] = $this->getPages($names);

		$recap = ['CERTIFICATS DE REALISATION FORMATION N° R000/2026/0000', 'Stagiaires présents :', ...array_map(fn(string $name) => $name.' (2h00)', $names)];

		$this->upload($eDate, $this->getPdf([$recap, $pageJerome, ['Une page illisible'], $pageLou, $pageAida, $pageInes]));

		$eDate = $this->prepareClosing($eDate);
		DateCertificateLib::fillRecap($eDate);
		DateCertificateLib::fillLeft($eDate);

		$this->assertEquals(['2 email', '3 unread', '4 free', '6 absent'], $this->getLeft($eDate), 'les pages qui ne partent pas, dans l\'ordre du PDF, chacune avec sa raison');
		$this->assertEquals('EXEMPLE-TEST Aïda', $eDate['cDateCertificate']->find(fn(DateCertificate $e) => $e['page'] === 5)->first()['name'], 'la page servie n\'y est pas');

	}

	/**
	 * Chaque cas de l'appariement : accents et ordre inversé retrouvés, nom composé retrouvé, deux
	 * places au même nom à départager, une place finançable que rien ne nomme quand une page reste
	 * libre, une place non finançable sans page, et la page 1 jamais comptée.
	 */
	public function testMatch(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();
		$people = $this->seedPeople($eDate);

		$this->upload($eDate, $this->getVivea([
			'EXEMPLE-TEST Aïda',
			'Jérôme FICTIF',
			'DE LA FONTAINE Jean-Pierre',
			'STAGIAIRE zzTest',
			'INCONNUE Lou',
			'GARCIA-LOPEZ Inès',
		]));

		$eDate = $this->prepareClosing($eDate);

		$this->assertEquals([2, 3, 4, 5, 6, 7], $eDate['cDateCertificate']->getColumn('page'), 'une page par stagiaire, numérotées comme dans le PDF, sans la page 1');
		$this->assertEquals([6], $eDate['cDateCertificateFree']->getColumn('page'), 'la page que personne ne porte est libre');
		$this->assertEquals([7], $eDate['cDateCertificateUnclaimed']->getColumn('page'), 'la page de la place absente au pointage ne part chez personne, et l\'écran la nomme');
		$this->assertEquals('absent', $eDate['cDateCertificateUnclaimed']->first()['closingReason'], 'la place n\'a rien reçu, absente au pointage');

		$states = $this->getStates($eDate);

		$this->assertEquals('found', $states[$people['aida']['id']], 'les accents retrouvés');
		$this->assertEquals('found', $states[$people['jerome']['id']], 'le prénom avant le nom retrouvé');
		$this->assertEquals('found', $states[$people['jeanPierre']['id']], 'le nom composé retrouvé');
		$this->assertEquals('homonym', $states[$people['homonymFirst']['id']], 'deux places au même nom');
		$this->assertEquals('homonym', $states[$people['homonymSecond']['id']], 'les deux à départager');
		$this->assertEquals('missing', $states[$people['zoe']['id']], 'une place finançable que rien ne nomme');
		$this->assertEquals('none', $states[$people['marc']['id']], 'une place non finançable sans page');
		$this->assertFalse(array_key_exists($people['absent']['id'], $states), 'une place absente n\'est pas servie');

		$eDateEnrollmentZoe = $this->getClosing($eDate, $people['zoe']);
		$this->assertTrue($eDateEnrollmentZoe['closingRequired'], 'la place finançable attend un choix tant qu\'une page reste libre');
		$this->assertEquals([6], $eDateEnrollmentZoe['cDateCertificateChoice']->getColumn('page'), 'parmi les pages libres');

		$this->assertTrue($this->getClosing($eDate, $people['homonymFirst'])['closingRequired'], 'le même nom attend un choix');
		$this->assertFalse($this->getClosing($eDate, $people['marc'])['closingRequired'], 'la place non finançable part avec le replay seul');

	}

	/**
	 * L'envoi refuse un choix manquant, une page proposée à une autre place et une page choisie deux
	 * fois ; puis chaque place reçoit sa seule page, le replay seul sans pièce, et le dépôt s'efface.
	 */
	public function testSend(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();
		$people = $this->seedPeople($eDate);

		$this->upload($eDate, $this->getVivea([
			'EXEMPLE-TEST Aïda',
			'Jérôme FICTIF',
			'DE LA FONTAINE Jean-Pierre',
			'STAGIAIRE zzTest',
			'INCONNUE Lou',
		]));

		$eDate = $this->prepareClosing($eDate);

		$pages = [];

		foreach($eDate['cDateCertificate'] as $eDateCertificate) {
			$pages[$eDateCertificate['page']] = $eDateCertificate['id'];
		}

		$choices = [
			$people['homonymFirst']['id'] => (string)$pages[5],
			$people['homonymSecond']['id'] => DateCertificateLib::REPLAY,
			$people['zoe']['id'] => (string)$pages[6],
		];

		$refused = [
			'choiceMissing' => [$people['zoe']['id'] => ''] + $choices,
			'choiceWrong' => [$people['marc']['id'] => (string)$pages[2]] + $choices,
			'choiceTwice' => [$people['homonymSecond']['id'] => (string)$pages[5]] + $choices,
		];

		foreach($refused as $fail => $choicesRefused) {

			$fw = new \FailWatch();

			$this->assertEquals(NULL, DateCertificateLib::getAssignments($eDate, $choicesRefused), 'refusé : '.$fail);
			$this->assertTrue($fw->has('DateCertificate::'.$fail), 'le refus nommé : '.$fail);

		}

		$assignments = DateCertificateLib::getAssignments($eDate, $choices);

		$this->assertTrue($assignments[$people['aida']['id']]->is($eDate['cDateCertificate'][$pages[2]]), 'la page retrouvée va à sa place sans choix');
		$this->assertTrue($assignments[$people['marc']['id']]->empty(), 'replay seul par défaut');

		$hashFile = DateLib::getById($eDate['id'])['certificateHash'];

		$eDate['replayUrl'] = 'https://replay.example.org/zztest';
		DateLib::update($eDate, ['replayUrl']);

		$lastMail = $this->getLastMail();

		$this->assertEquals(7, DateCertificateLib::send($eDate, $assignments), 'un e-mail par place présente');
		$this->assertEquals($lastMail, $this->getLastMail(), 'aucun e-mail écrit vers une adresse réelle');

		$expected = [
			'aida' => 'EXEMPLE-TEST Aïda',
			'jerome' => 'Jérôme FICTIF',
			'jeanPierre' => 'DE LA FONTAINE Jean-Pierre',
			'homonymFirst' => 'STAGIAIRE zzTest',
			'zoe' => 'INCONNUE Lou',
		];

		foreach($expected as $person => $name) {

			$eDateEnrollment = $this->getClosingLine($people[$person]);

			$this->assertTrue($eDateEnrollment['closingMailedAt'] !== NULL, $person.' : l\'envoi est marqué');
			$this->assertTrue($eDateEnrollment['eDateCertificate']->notEmpty(), $person.' : une page lui est rattachée');

			// La pièce de l'e-mail, relue comme un PDF : elle porte le nom de la place, et lui seul.
			$mails = DateEnrollmentLib::getMails($eDateEnrollment, 'closingMailed');
			$this->assertEquals(1, count($mails[0]['attachments']), $person.' : une pièce jointe');

			$pagesAttached = \media\GhostscriptLib::getPages($mails[0]['attachments'][0][0], 2);
			$this->assertEquals(1, count($pagesAttached), $person.' : une seule page');
			$this->assertEquals(toFqn($name), toFqn(DateCertificateLib::readName($pagesAttached[0]['text'])), $person.' : sa page');

		}

		foreach(['homonymSecond', 'marc'] as $person) {

			$eDateEnrollment = $this->getClosingLine($people[$person]);

			$this->assertTrue($eDateEnrollment['closingMailedAt'] !== NULL, $person.' : le replay est marqué');
			$this->assertTrue($eDateEnrollment['eDateCertificate']->empty(), $person.' : aucune page');
			$this->assertFalse(array_key_exists('attachments', DateEnrollmentLib::getMails($eDateEnrollment, 'closingMailed')[0]), $person.' : aucune pièce');

		}

		$this->assertEquals(NULL, $this->getClosingLine($people['absent'])['closingMailedAt'], 'rien pour l\'absent');

		$eDateAfter = DateLib::getById($eDate['id']);
		$this->assertEquals([NULL, NULL], [$eDateAfter['certificateHash'], $eDateAfter['certificateName']], 'le PDF entier s\'efface à l\'envoi');
		// Le fichier quitte le disque au COMMIT (`MediaLib::deleteFiles()`), que la transaction du test retient.
		$this->assertEquals(\media\Media::DELETED, \media\Media::model()->select('status')->whereHash($hashFile)->getValue('status'), 'et son fichier est marqué à effacer');
		$this->assertEquals(5, DateCertificateLib::getByDate($eDate)->count(), 'les pages envoyées restent, rien d\'autre');

	}

	/**
	 * Un second PDF ne sert que les places qui n'ont pas reçu de certificat : la page d'une place déjà
	 * servie ne part chez personne, et une place qui a reçu le replay seul ne le reçoit pas une seconde
	 * fois.
	 */
	public function testSecondUpload(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollmentAida = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDateEnrollmentZoe = $this->enrollNamed($eDate, 'Zoé', 'Absente', DateEnrollment::FARMER);
		$eDateEnrollmentMarc = $this->enrollNamed($eDate, 'Marc', 'Public', DateEnrollment::PUBLIC);

		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollmentAida, $eDateEnrollmentZoe, $eDateEnrollmentMarc]);

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));
		$queriesFirst = $this->countFillMailed($eDate);
		$this->sendAll($eDate, []);

		$this->assertTrue($this->getClosingLine($eDateEnrollmentZoe)['closingMailedAt'] !== NULL, 'premier envoi : le replay seul à Zoé');

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda', 'ABSENTE Zoé']));

		$eDatePrepared = $this->prepareClosing($eDate);

		$this->assertEquals([$eDateEnrollmentZoe['id'], $eDateEnrollmentMarc['id']], $eDatePrepared['cDateEnrollmentClosing']->getIds(), 'la place servie n\'est plus à servir');
		$this->assertEquals('found', $this->getClosing($eDatePrepared, $eDateEnrollmentZoe)['closingState'], 'le second PDF retrouve Zoé');
		$this->assertTrue($eDatePrepared['cDateCertificateFree']->empty(), 'la page d\'Aïda n\'est pas libre');
		$this->assertEquals([2], $eDatePrepared['cDateCertificateUnclaimed']->getColumn('page'), 'l\'écran nomme la page d\'Aïda avant l\'envoi');
		$this->assertEquals('served', $eDatePrepared['cDateCertificateUnclaimed']->first()['closingReason'], 'comme celle d\'une personne déjà servie');
		$this->assertEquals(1, $eDatePrepared['closingRecipients'] - $eDatePrepared['closingRecipientsMailed'], 'la fiche compte Zoé à envoyer, comme le panneau');
		$this->assertEquals('awaited', $this->getClosing($eDatePrepared, $eDateEnrollmentZoe)->getClosingStatus($eDatePrepared), 'la colonne aussi, et non plus « Replay seul »');

		// La page de la liste et chaque réponse du pointage le paient : le même nombre de requêtes avec la
		// page d'Aïda seule au premier dépôt, et avec sa page partie et les deux pages du second.
		$this->assertEquals($queriesFirst, $this->countFillMailed($eDate), 'les pages se lisent sans une requête de plus par page');

		DateCertificateLib::fillRecap($eDatePrepared);
		DateCertificateLib::fillLeft($eDatePrepared);

		$this->assertEquals(['2 served'], $this->getLeft($eDatePrepared), 'la page d\'Aïda ne part pas, déjà envoyée');

		$this->assertEquals(1, $this->sendAll($eDate, []), 'seule Zoé reçoit, Marc a déjà son replay');

		$this->assertEquals(1, DateCertificate::model()->whereDateEnrollment($eDateEnrollmentAida)->count(), 'Aïda garde sa seule page');
		$this->assertTrue($this->getClosingLine($eDateEnrollmentZoe)['eDateCertificate']->notEmpty(), 'Zoé a la sienne');
		$this->assertEquals(2, DateCertificateLib::getByDate($eDate)->count(), 'la seconde page d\'Aïda s\'efface');

	}

	/**
	 * La nuit, le dépôt en cours s'efface trente jours après, et les pages envoyées trois ans après la
	 * date.
	 */
	public function testPurge(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollment = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollment]);

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));
		$this->sendAll($eDate, []);

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));

		$now = \Clock::datetime();

		$this->setClock(date('Y-m-d H:i:s', strtotime($now.' + 29 DAY')));
		DateCertificateLib::purge();
		$this->assertTrue(DateLib::getById($eDate['id'])['certificateHash'] !== NULL, 'le dépôt reste vingt-neuf jours');

		$this->setClock(date('Y-m-d H:i:s', strtotime($now.' + 31 DAY')));
		DateCertificateLib::purge();
		$this->assertEquals(NULL, DateLib::getById($eDate['id'])['certificateHash'], 'il s\'efface après trente jours');
		$this->assertEquals(1, DateCertificateLib::getByDate($eDate)->count(), 'la page envoyée reste');

		$this->setClock(date('Y-m-d H:i:s', strtotime($now.' + 3 YEAR + 1 DAY')));
		DateCertificateLib::purge();
		$this->assertEquals(0, DateCertificateLib::getByDate($eDate)->count(), 'la page envoyée s\'efface trois ans après la date');

	}

	/**
	 * Un compte sans le droit d'écrire la formation, du réseau ou d'une ferme, n'ouvre ni le panneau,
	 * ni son aperçu, ni l'envoi, ni une page, pas plus qu'une personne non connectée ; et le geste ne
	 * s'ouvre pas sur une date que VIVEA ne finance pas. Les refus n'écrivent rien.
	 */
	public function testRights(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollment = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollment]);

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));

		$eDateCertificate = DateCertificateLib::getByDate($eDate)->first();

		$post = ['id' => (string)$eDate['id'], 'replayUrl' => 'https://replay.example.org/zztest'];

		$eUserOther = $this->getOtherNetworkAdmin();

		if($eUserOther->empty()) {
			return;
		}

		$users = [
			'un lecteur de la ferme' => $this->eUserReader,
			'une personne de la ferme' => $this->createPerson(),
			'l\'administrateur d\'un autre réseau' => $eUserOther,
		];

		foreach($users as $who => $eUser) {

			$this->actAs($eUser);

			$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/date:doUploadCertificates', ['id' => (string)$eDate['id']]), $who.' : le dépôt refusé');
			$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/date:doSendClosing', $post), $who.' : l\'envoi refusé');
			$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/date:sendClosing', ['id' => (string)$eDate['id']], 'GET'), $who.' : le panneau refusé');
			$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/date:doClosingPreview', $post), $who.' : l\'aperçu refusé');
			$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('formation/date/certificat/'.$eDateCertificate['id'], [], 'GET'), $who.' : la page refusée');
			$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('formation/date/certificats/'.$eDate['id'], [], 'GET'), $who.' : le PDF entier refusé');

		}

		$this->actAs(new \user\User());

		$this->assertTrue($this->executePage('learning/date:doClosingPreview', $post)[0] !== \ViewAction::class, 'sans connexion, l\'aperçu refusé');

		$this->assertEquals(NULL, $this->getClosingLine($eDateEnrollment)['closingMailedAt'], 'rien n\'est parti');
		$this->assertEquals(NULL, DateLib::getById($eDate['id'])['replayUrl'], 'et la date n\'a pas de replay');

		$this->actAs($this->eUserAdmin);

		[$eCourseFree] = $this->seedCourse(quiz: FALSE, first: FALSE);
		$eDateFree = $this->moveDate($this->createDate($eCourseFree, 2), -2);

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/date:sendClosing', ['id' => (string)$eDateFree['id']], 'GET'), 'pas sur une date que VIVEA ne finance pas');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doSendClosing', $post), 'l\'équipe envoie');

		$mailedAt = $this->getClosingLine($eDateEnrollment)['closingMailedAt'];
		$this->assertTrue($mailedAt !== NULL, 'et l\'envoi est marqué');

		foreach($users as $who => $eUser) {

			$this->actAs($eUser);

			$this->assertEquals([\NotAllowedAction::class, NULL], $this->executePage('learning/dateEnrollment:doResendClosing', ['id' => (string)$eDateEnrollment['id']]), $who.' : le renvoi refusé');

		}

		$this->assertEquals($mailedAt, $this->getClosingLine($eDateEnrollment)['closingMailedAt'], 'rien n\'est reparti');

		$this->actAs($this->eUserAdmin);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doResendClosing', ['id' => (string)$eDateEnrollment['id']]), 'l\'équipe renvoie');

	}

	/**
	 * Deux places au même nom, dont une que l'envoi ne sert pas, laissée absente au pointage que VIVEA
	 * contredit : la page qui porte ce nom attend un choix, et ne part pas seule chez l'homonyme présent.
	 */
	public function testHomonymNotServed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollmentPresent = $this->enrollConfirmed($eDate, $this->createPerson());
		$this->enrollConfirmed($eDate, $this->createPerson());

		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollmentPresent]);

		$this->upload($eDate, $this->getVivea(['STAGIAIRE zzTest']));

		$eDatePrepared = $this->prepareClosing($eDate);

		$this->assertEquals([$eDateEnrollmentPresent['id']], $eDatePrepared['cDateEnrollmentClosing']->getIds(), 'seule la place pointée est à servir');

		$eDateEnrollment = $this->getClosing($eDatePrepared, $eDateEnrollmentPresent);

		$this->assertEquals('homonym', $eDateEnrollment['closingState'], 'la page nomme aussi la place absente');
		$this->assertTrue($eDateEnrollment['closingRequired'], 'l\'envoi attend le choix de l\'équipe');

		$fw = new \FailWatch();

		$this->assertEquals(NULL, DateCertificateLib::getAssignments($eDatePrepared, []), 'sans choix, rien ne part');
		$this->assertTrue($fw->has('DateCertificate::choiceMissing'), 'le choix manque');

	}

	/**
	 * Un dépôt posé pendant l'envoi remplace celui que l'équipe a vu : la fin de l'envoi le laisse en
	 * place, avec ses pages.
	 */
	public function testSendKeepsNewUpload(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollment = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollment]);

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));

		$eDatePrepared = $this->prepareClosing($eDate);
		$eDatePrepared['replayUrl'] = 'https://replay.example.org/zztest';
		$assignments = DateCertificateLib::getAssignments($eDatePrepared, []);

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));

		$hashNew = DateLib::getById($eDate['id'])['certificateHash'];

		$this->assertEquals(0, DateCertificateLib::send($eDatePrepared, $assignments), 'la page vue a disparu avec son dépôt, rien ne part');
		$this->assertEquals($hashNew, DateLib::getById($eDate['id'])['certificateHash'], 'le nouveau dépôt reste');
		$this->assertEquals(1, DateCertificateLib::getByDate($eDate)->count(), 'avec sa page');

	}

	/**
	 * Le replay est facultatif. Sans replay ni PDF, l'envoi est refusé faute de PDF ; sans replay, il
	 * ne porte que les certificats : l'e-mail ne parle pas de replay et n'a pas de bouton, et une place
	 * sans page ne reçoit rien et garde sa trace vide. Un replay saisi ensuite lui part par la même
	 * route, sans PDF, le premier envoi l'ayant porté ; un envoi refusé ne vide pas le replay enregistré.
	 */
	public function testSendWithoutReplay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollmentAida = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDateEnrollmentMarc = $this->enrollNamed($eDate, 'Marc', 'Public', DateEnrollment::PUBLIC);
		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollmentAida, $eDateEnrollmentMarc]);

		$this->actAs($this->eUserAdmin);

		$post = ['id' => (string)$eDate['id'], 'replayUrl' => ''];

		$this->assertEquals([\FailAction::class, 'DateCertificate::fileMissing'], $this->executePage('learning/date:doSendClosing', $post), 'sans replay ni PDF, l\'envoi est refusé faute de PDF');

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));

		$eDatePrepared = $this->prepareClosing($eDate);

		$this->assertEquals(NULL, $eDatePrepared['replayUrl'], 'la date n\'a pas de replay');
		$this->assertEquals(0, count(DateCertificateLib::getPreviewMail($this->prepareClosingWithout($eDate, $eDateEnrollmentAida))), 'sans replay ni page retrouvée, aucun aperçu');

		[$title, $text, $html] = DateCertificateLib::getPreviewMail($eDatePrepared);
		$this->assertFalse(str_contains(mb_strtolower($title.$text.$html), 'replay'), 'l\'aperçu ne parle pas de replay : '.$title);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doSendClosing', $post), 'sans replay, l\'envoi part avec le PDF');

		$eDateEnrollmentAida = $this->getClosingLine($eDateEnrollmentAida);

		$this->assertTrue($eDateEnrollmentAida['closingMailedAt'] !== NULL, 'Aïda reçoit son certificat');
		$this->assertEquals(NULL, $this->getClosingLine($eDateEnrollmentMarc)['closingMailedAt'], 'Marc, sans page, ne reçoit rien et sa trace reste vide');

		$mail = DateEnrollmentLib::getMails($eDateEnrollmentAida, 'closingMailed', preview: TRUE)[0]['content'];

		$this->assertEquals('Votre certificat de réalisation de la formation '.$eDatePrepared['course']['name'], $mail[0], 'le titre ne promet pas de replay');
		$this->assertFalse(str_contains(mb_strtolower($mail[1].$mail[2]), 'replay'), 'ni le texte, ni le bouton');

		$replayUrl = 'https://replay.example.org/zztest';

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doSendClosing', ['replayUrl' => $replayUrl] + $post), 'un replay saisi ensuite part sans PDF');
		$this->assertTrue($this->getClosingLine($eDateEnrollmentMarc)['closingMailedAt'] !== NULL, 'à Marc, dont la trace est posée');
		$this->assertEquals($replayUrl, DateLib::getById($eDate['id'])['replayUrl'], 'et la date garde son replay');

		$this->assertEquals([\FailAction::class, 'learning\\DateCertificate::nothingSent'], $this->executePage('learning/date:doSendClosing', $post), 'tout est servi, le replay vidé ne fait rien partir');
		$this->assertEquals($replayUrl, DateLib::getById($eDate['id'])['replayUrl'], 'et l\'envoi refusé ne vide pas le replay');

	}

	/**
	 * L'état relevé par un glaçon le 10/12 : une stagiaire présente, le replay saisi, aucun PDF déposé.
	 * Le bouton d'envoi reste éteint, marqué sans PDF pour que le script ne le rallume pas, et l'envoi
	 * est refusé faute de PDF : rien ne part.
	 */
	public function testSendWithoutFile(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollment = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollment]);

		$eDate = DateLib::getById($eDate['id']);
		$eDate['replayUrl'] = 'https://replay.example.org/zztest';
		DateLib::update($eDate, ['replayUrl']);

		$eDatePrepared = $this->prepareClosing($eDate);

		$this->assertEquals([$eDateEnrollment['id']], $eDatePrepared['cDateEnrollmentClosing']->getIds(), 'la présente est à servir');
		$this->assertTrue($eDatePrepared['cDateCertificate']->empty(), 'aucun PDF déposé');

		// La règle qui éteint le bouton et pose la marque que lit `LearningDateCertificate.count()` (`DateCertificateUi::getSubmit()`).
		$this->assertFalse($eDatePrepared->acceptClosingSend(), 'sans PDF ni premier envoi, l\'envoi n\'est pas ouvert');

		$this->actAs($this->eUserAdmin);

		$this->assertEquals([\FailAction::class, 'DateCertificate::fileMissing'], $this->executePage('learning/date:doSendClosing', ['id' => (string)$eDate['id'], 'replayUrl' => 'https://replay.example.org/zztest']), 'avec le replay et sans PDF, l\'envoi est refusé faute de PDF');
		$this->assertEquals(NULL, $this->getClosingLine($eDateEnrollment)['closingMailedAt'], 'rien n\'est parti');

	}

	/**
	 * Ce qu'une place a reçu ne se perd pas avec le lien de la date : Marc reçoit le replay seul, puis un
	 * second envoi part sans replay pour Zoé et vide le lien de la date. Marc garde sa trace, sans page,
	 * donc sa mention « replay envoyé le … » ; son renvoi n'est offert que tant que la date a un lien.
	 */
	public function testReplayHistoryKept(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollmentAida = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDateEnrollmentZoe = $this->enrollNamed($eDate, 'Zoé', 'Absente', DateEnrollment::FARMER);
		$eDateEnrollmentMarc = $this->enrollNamed($eDate, 'Marc', 'Public', DateEnrollment::PUBLIC);
		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollmentAida, $eDateEnrollmentZoe, $eDateEnrollmentMarc]);

		$this->actAs($this->eUserAdmin);

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doSendClosing', ['id' => (string)$eDate['id'], 'replayUrl' => 'https://replay.example.org/zztest']), 'premier envoi, avec le replay');

		$mailedAt = $this->getClosingLine($eDateEnrollmentMarc)['closingMailedAt'];
		$this->assertTrue($mailedAt !== NULL, 'Marc reçoit le replay seul');

		$this->upload($eDate, $this->getVivea(['ABSENTE Zoé']));
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doSendClosing', ['id' => (string)$eDate['id'], 'replayUrl' => '']), 'second envoi, sans replay');

		$this->assertEquals(NULL, DateLib::getById($eDate['id'])['replayUrl'], 'la date n\'a plus de lien');
		$this->assertTrue($this->getClosingLine($eDateEnrollmentZoe)['eDateCertificate']->notEmpty(), 'Zoé reçoit son certificat');

		$eDateEnrollmentMarcAfter = $this->getClosingLine($eDateEnrollmentMarc);
		$this->assertEquals($mailedAt, $eDateEnrollmentMarcAfter['closingMailedAt'], 'Marc garde sa trace');
		$this->assertTrue($eDateEnrollmentMarcAfter['eDateCertificate']->empty(), 'sans page : la mention du replay envoyé reste');

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/dateEnrollment:doResendClosing', ['id' => (string)$eDateEnrollmentMarc['id']]), 'sans lien sur la date, le replay ne se renvoie pas');

		$eDateAfter = DateLib::getById($eDate['id']);
		$eDateAfter['replayUrl'] = 'https://replay.example.org/zztest-bis';
		DateLib::update($eDateAfter, ['replayUrl']);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doResendClosing', ['id' => (string)$eDateEnrollmentMarc['id']]), 'un lien saisi de nouveau rouvre le renvoi');

	}

	/**
	 * Le renvoi d'une place repart avec sa page ou le replay de la date : une place servie sans replay
	 * se renvoie son certificat, une place qui n'a reçu que le replay ne se renvoie plus rien quand la
	 * date n'en a plus.
	 */
	public function testResendWithoutReplay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollmentAida = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDateEnrollmentMarc = $this->enrollNamed($eDate, 'Marc', 'Public', DateEnrollment::PUBLIC);
		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollmentAida, $eDateEnrollmentMarc]);

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));
		$this->sendAll($eDate, []);

		$eDate = DateLib::getById($eDate['id']);
		$eDate['replayUrl'] = NULL;
		DateLib::update($eDate, ['replayUrl']);

		$this->actAs($this->eUserAdmin);

		$mailedAt = $this->getClosingLine($eDateEnrollmentMarc)['closingMailedAt'];

		$this->assertEquals([\NotExpectedAction::class, NULL], $this->executePage('learning/dateEnrollment:doResendClosing', ['id' => (string)$eDateEnrollmentMarc['id']]), 'le replay seul ne se renvoie plus sans replay');
		$this->assertEquals($mailedAt, $this->getClosingLine($eDateEnrollmentMarc)['closingMailedAt'], 'rien n\'est reparti à Marc');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/dateEnrollment:doResendClosing', ['id' => (string)$eDateEnrollmentAida['id']]), 'le certificat se renvoie sans replay');

	}

	/**
	 * Une formation qui s'efface emporte les certificats de ses dates, envoyés ou non, et le PDF entier :
	 * aucune ligne ne reste, et chaque fichier est marqué à effacer.
	 */
	public function testCourseDelete(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollment = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollment]);

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));
		$this->sendAll($eDate, []);

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));

		$hashes = DateCertificate::model()
			->select('hash')
			->whereDate($eDate)
			->getColumn('hash');
		$hashes[] = DateLib::getById($eDate['id'])['certificateHash'];

		$this->assertEquals(3, count(array_filter($hashes)), 'décor : la page envoyée, la page en attente et le PDF entier');

		// Hors de `DateEnrollmentLib` : une place confirmée retient la formation (`Course::acceptDelete()`), et le
		// cas éprouve ce que l'effacement emporte, pas ce qui le retient.
		DateEnrollment::model()->update($eDateEnrollment, ['status' => DateEnrollment::CANCELED]);

		$this->actAs($this->eUserAdmin);

		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('learning/course:doDelete', ['id' => (string)$eDate['course']['id']]), 'la formation s\'efface');

		$this->assertEquals(0, DateCertificate::model()->whereDate($eDate)->count(), 'aucun certificat ne reste');
		$this->assertEquals([\media\Media::DELETED], array_values(array_unique(\media\Media::model()->select('status')->whereHash('IN', $hashes)->getColumn('status'))), 'chaque fichier est marqué à effacer');

	}

	/**
	 * Ce que la fiche de la date compte des documents de fin de formation (lot G196) : les places que
	 * l'envoi peut atteindre, et à part les places pointées sans adresse, qui ne recevront jamais rien.
	 * Tout parti aux premières, l'envoi est complet, la place sans adresse ne le retient pas. Une place
	 * servie puis dépointée sort des deux comptes, et ne laisse pas croire tout envoyé quand une autre
	 * attend.
	 */
	public function testFillMailedRecipients(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollmentAida = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDateEnrollmentMarc = $this->enrollNamed($eDate, 'Marc', 'Public', DateEnrollment::PUBLIC);
		$eDateEnrollmentNoEmail = $this->enrollNamed($eDate, 'Hugo', 'Bernard', DateEnrollment::FARMER);
		$eDateEnrollmentAbsent = $this->enrollNamed($eDate, 'Inès', 'Garcia-Lopez', DateEnrollment::FARMER);

		// Hors de `build()` : l'inscription publique exige une adresse, et le cas est la place qui n'en a
		// plus, comme une ligne saisie avant que l'adresse soit demandée.
		DateEnrollment::model()->update($eDateEnrollmentNoEmail, ['email' => NULL]);

		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollmentAida, $eDateEnrollmentMarc, $eDateEnrollmentNoEmail]);

		$fill = function() use($eDate): Date {
			$eDateFilled = DateLib::getById($eDate['id']);
			DateCertificateLib::fillMailed($eDateFilled, DateEnrollmentLib::getByDate($eDateFilled));
			return $eDateFilled;
		};

		$eDateFilled = $fill();
		$this->assertEquals([0, 0, 1], [$eDateFilled['closingRecipientsMailed'], $eDateFilled['closingRecipients'], $eDateFilled['closingWithoutEmail']], 'avant l\'envoi et sans replay, rien à compter, une place sans adresse, l\'absente hors du compte');

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));
		$this->assertEquals(2, $this->sendAll($eDate, []), 'le certificat à Aïda, le replay à Marc');

		$eDateFilled = $fill();
		$this->assertEquals([2, 2, 1], [$eDateFilled['closingRecipientsMailed'], $eDateFilled['closingRecipients'], $eDateFilled['closingWithoutEmail']], 'tout est parti aux places atteignables');
		$this->assertEquals(NULL, $this->getClosingLine($eDateEnrollmentAbsent)['closingMailedAt'], 'l\'absente ne reçoit rien');

		// Inès pointée après l'envoi, sans page ; Aïda, servie, dépointée.
		$this->attendAll([$eDateEnrollmentAbsent]);
		DateEnrollmentLib::unattend(DateEnrollmentLib::getById($eDateEnrollmentAida['id']));

		$eDateFilled = $fill();
		$this->assertEquals([2, 1, 1, 1], [$eDateFilled['closingMailed'], $eDateFilled['closingRecipientsMailed'], $eDateFilled['closingRecipients'], $eDateFilled['closingWithoutEmail']], 'la servie dépointée sort du compte, et sans replay Inès n\'a rien à recevoir');

		$eDateReplay = DateLib::getById($eDate['id']);
		$eDateReplay['replayUrl'] = 'https://replay.example.org/zztest';
		DateLib::update($eDateReplay, ['replayUrl']);

		$this->assertEquals([1, 2], [$fill()['closingRecipientsMailed'], $fill()['closingRecipients']], 'le replay saisi, Inès l\'attend');

	}

	/**
	 * Une place laissée « Sans certificat » par un envoi n'attend rien tant que la date n'a ni replay
	 * ni page neuve à son nom, et la fiche ne la compte pas : la colonne Certificat, la fiche et le
	 * panneau en jugent par `DateEnrollment::isClosingAwaited()`. Le replay saisi, ou un second PDF qui
	 * la nomme, la remet en attente.
	 */
	public function testClosingAwaited(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollmentAida = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDateEnrollmentMarc = $this->enrollNamed($eDate, 'Marc', 'Public', DateEnrollment::PUBLIC);
		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollmentAida, $eDateEnrollmentMarc]);

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));

		$this->actAs($this->eUserAdmin);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('learning/date:doSendClosing', ['id' => (string)$eDate['id'], 'replayUrl' => '']), 'Aïda reçoit son certificat, Marc rien');

		// L'attente de Marc et le compte de la fiche, sur ce que la page de la date prépare.
		$read = function() use($eDate, $eDateEnrollmentMarc): array {
			$eDateFilled = DateLib::getById($eDate['id']);
			$cDateEnrollment = DateEnrollmentLib::getByDate($eDateFilled);
			DateCertificateLib::fillMailed($eDateFilled, $cDateEnrollment);
			return [$cDateEnrollment->find(fn(DateEnrollment $e) => $e->is($eDateEnrollmentMarc))->first()->isClosingAwaited($eDateFilled), $eDateFilled['closingRecipients']];
		};

		$this->assertEquals([FALSE, 1], $read(), 'sans replay ni page, Marc n\'attend rien et la fiche ne le compte pas');

		$eDateReplay = DateLib::getById($eDate['id']);
		$eDateReplay['replayUrl'] = 'https://replay.example.org/zztest';
		DateLib::update($eDateReplay, ['replayUrl']);

		$this->assertEquals([TRUE, 2], $read(), 'le replay saisi, Marc l\'attend');

		$eDateReplay['replayUrl'] = NULL;
		DateLib::update($eDateReplay, ['replayUrl']);

		$this->upload($eDate, $this->getVivea(['PUBLIC Marc']));

		$this->assertEquals([TRUE, 2], $read(), 'sans replay, un second PDF à son nom le remet en attente');

	}

	/**
	 * Ce que la colonne Certificat dit de chaque place (`DateEnrollment::getClosingStatus()`) : la page
	 * manque au PDF déposé quand rien ne la nomme et qu'aucune page libre ne peut la servir, pas avant
	 * le dépôt, et la fiche de la date la compte à part (`closingPagesMissing`) ; une place pointée sans
	 * adresse est « Sans adresse » ; une absente n'a rien à dire.
	 */
	public function testClosingStatus(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollmentAida = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDateEnrollmentZoe = $this->enrollNamed($eDate, 'Zoé', 'Absente', DateEnrollment::FARMER);
		$eDateEnrollmentNoEmail = $this->enrollNamed($eDate, 'Hugo', 'Bernard', DateEnrollment::FARMER);
		$eDateEnrollmentAbsent = $this->enrollNamed($eDate, 'Inès', 'Garcia-Lopez', DateEnrollment::FARMER);

		// Hors de `build()`, comme dans testFillMailedRecipients().
		DateEnrollment::model()->update($eDateEnrollmentNoEmail, ['email' => NULL]);

		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollmentAida, $eDateEnrollmentZoe, $eDateEnrollmentNoEmail]);

		$read = function() use($eDate, $eDateEnrollmentAida, $eDateEnrollmentZoe, $eDateEnrollmentNoEmail, $eDateEnrollmentAbsent): array {
			$eDateFilled = DateLib::getById($eDate['id']);
			$cDateEnrollment = DateEnrollmentLib::getByDate($eDateFilled);
			DateCertificateLib::fillMailed($eDateFilled, $cDateEnrollment);
			return [
				...array_map(
					fn(DateEnrollment $eDateEnrollment) => $cDateEnrollment->find(fn(DateEnrollment $e) => $e->is($eDateEnrollment))->first()->getClosingStatus($eDateFilled),
					[$eDateEnrollmentAida, $eDateEnrollmentZoe, $eDateEnrollmentNoEmail, $eDateEnrollmentAbsent]
				),
				$eDateFilled['closingPagesMissing']
			];
		};

		$this->assertEquals(['withoutCertificate', 'withoutCertificate', 'withoutEmail', NULL, 0], $read(), 'avant le dépôt, aucune page ne manque encore');

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));

		$this->assertEquals(['awaited', 'pageMissing', 'withoutEmail', NULL, 1], $read(), 'la page de Zoé manque au PDF, et la fiche la compte à part');

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda', 'DURAND Odile']));

		$this->assertEquals(['awaited', 'awaited', 'withoutEmail', NULL, 0], $read(), 'une page libre peut la servir, l\'équipe choisit');

	}

	/**
	 * L'e-mail du panneau suit le replay saisi, comme le bouton d'envoi, sans rien enregistrer : avec un
	 * lien saisi, l'aperçu porte le bouton du replay, et la date n'a toujours pas de lien.
	 */
	public function testClosingPreviewFollowsReplay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollment = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollment]);

		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));

		$this->actAs($this->eUserAdmin);

		$replayUrl = 'https://replay.example.org/zztest-apercu';

		$panel = $this->executeView('learning/date:sendClosing', ['id' => (string)$eDate['id']]);
		$this->assertFalse(str_contains($panel->mail[2], $replayUrl), 'sans replay, l\'aperçu n\'a pas de lien');

		$preview = $this->executeView('learning/date:doClosingPreview', ['id' => (string)$eDate['id'], 'replayUrl' => $replayUrl], 'POST');
		$this->assertTrue($preview instanceof \stdClass, 'l\'aperçu se redessine');
		$this->assertTrue(str_contains($preview->mail[2], $replayUrl), 'avec le replay saisi, l\'aperçu porte son lien');
		$this->assertEquals(NULL, DateLib::getById($eDate['id'])['replayUrl'], 'et la date n\'enregistre rien');

	}

	/**
	 * La page d'une date et le panneau des documents de fin de formation, qui s'ouvre par-dessus, ne
	 * portent aucun identifiant deux fois. Le 10/12, la rangée « Fin de formation » de la fiche et le
	 * formulaire du panneau portaient tous deux `learning-date-closing` : le bouton d'envoi et les choix
	 * (`form="learning-date-closing"`) se rattachaient à la rangée, et rien ne partait.
	 */
	public function testPageIdsUnique(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eDate = $this->seedClosing();

		$eDateEnrollmentAida = $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER);
		$eDateEnrollmentMarc = $this->enrollNamed($eDate, 'Marc', 'Public', DateEnrollment::PUBLIC);
		$eDate = $this->moveDate($eDate, -2);
		$this->attendAll([$eDateEnrollmentAida, $eDateEnrollmentMarc]);

		// Un premier envoi, puis un second PDF déposé : la fiche porte la rangée « Fin de formation » et le panneau ses pages.
		$this->upload($eDate, $this->getVivea(['EXEMPLE-TEST Aïda']));
		$this->sendAll($eDate, []);
		$this->upload($eDate, $this->getVivea(['PUBLIC Marc']));

		$this->actAs($this->eUserAdmin);

		$page = $this->executeView('formation/date/'.$eDate['id'], []);
		$this->assertTrue($page instanceof \stdClass, 'la page de la date s\'ouvre');

		$panel = $this->executeView('learning/date:sendClosing', ['id' => (string)$eDate['id']]);
		$this->assertTrue($panel instanceof \stdClass, 'le panneau s\'ouvre');

		// Ce que rend la vue de la page (`view/dateEnrollment.v.php`), puis le panneau (`view/date.v.php`).
		$ui = new DateEnrollmentUi();
		$gear = new DateUi()->getEnrolledGear($page->eDate, $page->publicUrl);

		$html = $ui->getListTitle($page->eDate, $page->origin);
		$html .= $ui->getDateFilter($page->eDate, $page->cDate, $gear, $page->origin);
		$html .= $ui->getListRecord($page->eDate, $page->cDate, $page->cDateEnrollment, $gear);
		$html .= $ui->getList($page->eDate, $page->cDateEnrollment, $page->cDateSheet, $page->publicUrl);

		$panelClosing = new DateCertificateUi()->getPanel($panel->e, $panel->mail, 'list');
		$html .= $panelClosing->header.$panelClosing->body.$panelClosing->footer;

		$this->assertTrue(str_contains($html, 'id="learning-date-closing"'), 'le formulaire du panneau est rendu');

		$ids = [];

		foreach(\Dom\HTMLDocument::createFromString('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR)->querySelectorAll('[id]') as $node) {
			$ids[] = $node->getAttribute('id');
		}

		$this->assertEquals([], array_values(array_unique(array_diff_assoc($ids, array_unique($ids)))), 'identifiants portés deux fois sur la page de la date');

	}

	/**
	 * L'administrateur d'un autre réseau du décor : il écrit les formations du sien, et n'est pas membre
	 * de celui des formations du cas.
	 */
	private function getOtherNetworkAdmin(): \user\User {

		$eUser = \user\UserLib::getByEmail(self::EMAIL_OTHER_NETWORK);

		$isForeign = (
			$eUser->notEmpty() and
			\structure\MemberLib::getByUserAndStructure($eUser, $this->eStructureNetwork)->empty()
		);

		if($this->assertDecorPresent($isForeign, self::EMAIL_OTHER_NETWORK.' administre un réseau du décor sans être membre du réseau '.$this->eStructureNetwork['id']) === FALSE) {
			return new \user\User();
		}

		return $this->getUser($eUser['id']);

	}

	/**
	 * Une date de la formation que VIVEA finance, à venir, pour y inscrire le décor.
	 */
	private function seedClosing(): Date {

		[$eCourse] = $this->seedCourse(quiz: FALSE);

		$this->fundByVivea($eCourse);

		$eDate = $this->createDate($eCourse, 2);

		$this->dates[] = $eDate['id'];

		return $eDate;

	}

	/**
	 * Les places du cas de l'appariement, pointées présentes sur la date passée, sauf l'absent.
	 *
	 * @return array<string, DateEnrollment>
	 */
	private function seedPeople(Date $eDate): array {

		$people = [
			'aida' => $this->enrollNamed($eDate, 'Aïda', 'Exemple-Test', DateEnrollment::FARMER),
			'jerome' => $this->enrollNamed($eDate, 'Jérôme', 'Fictif', DateEnrollment::FARMER),
			'jeanPierre' => $this->enrollNamed($eDate, 'Jean Pierre', 'de La Fontaine', DateEnrollment::FARMER),
			'homonymFirst' => $this->enrollConfirmed($eDate, $this->createPerson()),
			'homonymSecond' => $this->enrollConfirmed($eDate, $this->createPerson()),
			'zoe' => $this->enrollNamed($eDate, 'Zoé', 'Absente', DateEnrollment::FARMER),
			'marc' => $this->enrollNamed($eDate, 'Marc', 'Public', DateEnrollment::PUBLIC),
			'absent' => $this->enrollNamed($eDate, 'Inès', 'Garcia-Lopez', DateEnrollment::FARMER),
		];

		$this->moveDate($eDate, -2);

		$this->attendAll(array_values(array_filter($people, fn(string $person) => $person !== 'absent', ARRAY_FILTER_USE_KEY)));

		return $people;

	}

	/**
	 * Une place sans compte de la page publique, au nom donné, confirmée par le réseau, avec son statut
	 * VIVEA.
	 */
	private function enrollNamed(Date $eDate, string $firstName, string $lastName, string $vivea): DateEnrollment {

		$eStructureCommunity = \structure\StructureLib::getById($this->eStructureNetwork['id']);
		$eStructureCommunity['community'] = \structure\CommunityLib::getByStructure($eStructureCommunity);

		$e = DateEnrollmentLib::getPublicCreateElement(DateLib::getById($eDate['id']), $eStructureCommunity, new \user\User());
		$e['firstName'] = $firstName;
		$e['lastName'] = $lastName;
		$e['email'] = 'zztest.certificat-'.toFqn($firstName.' '.$lastName).'@example.org';
		$e['trainee'] = DateEnrollment::FARMER;
		$e['vivea'] = $vivea;
		$e['committedAt'] = \Clock::datetime();

		$fw = new \FailWatch();

		$this->writeBefore($eDate, fn() => DateEnrollmentLib::createPublic($e));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('inscription publique refusée : '.json_encode($this->getFails($fw))));

		$e = DateEnrollmentLib::getById($e['id'], DateEnrollment::getSelection());

		if($e['status'] === DateEnrollment::REQUESTED) {
			DateEnrollmentLib::confirm($e);
		}

		// Hors de `build()` : le statut VIVEA se pose par le suivi de l'équipe, que le cas n'éprouve pas.
		DateEnrollment::model()->update($e, ['vivea' => $vivea]);

		return DateEnrollmentLib::getById($e['id'], DateEnrollment::getSelection());

	}

	private function attendAll(array $people): void {

		foreach($people as $eDateEnrollment) {
			DateEnrollmentLib::attend($this->getLine($eDateEnrollment['id']));
		}

	}

	private function upload(Date $eDate, string $content): void {

		$fw = new \FailWatch();

		DateCertificateLib::upload(DateLib::getById($eDate['id']), 'certificats-vivea', $content);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('dépôt refusé : '.json_encode($this->getFails($fw))));

	}

	/**
	 * Les pages qui ne partent pas que `fillLeft()` pose, dans leur ordre, chacune avec sa raison.
	 */
	private function getLeft(Date $eDate): array {

		$left = [];

		foreach($eDate['closingLeft'] as $page => ['reason' => $reason]) {
			$left[] = $page.' '.$reason;
		}

		return $left;

	}

	/** Les requêtes de `fillMailed()` sur la liste de la date, chargée avant. */
	private function countFillMailed(Date $eDate): int {

		$eDate = DateLib::getById($eDate['id']);
		$cDateEnrollment = DateEnrollmentLib::getByDate($eDate);
		$eDate->acceptClosing();

		return $this->countQueries(fn() => DateCertificateLib::fillMailed($eDate, $cDateEnrollment));

	}

	private function prepareClosing(Date $eDate): Date {

		$eDate = DateLib::getById($eDate['id']);

		DateCertificateLib::fillMailed($eDate, DateEnrollmentLib::getByDate($eDate));

		return $eDate;

	}

	/**
	 * La date préparée sans la place donnée, pour juger l'aperçu quand aucune page n'est retrouvée.
	 */
	private function prepareClosingWithout(Date $eDate, DateEnrollment $eDateEnrollment): Date {

		$eDate = $this->prepareClosing($eDate);
		$eDate['cDateEnrollmentClosing'] = $eDate['cDateEnrollmentClosing']->find(fn(DateEnrollment $e) => $e->is($eDateEnrollment) === FALSE);

		return $eDate;

	}

	private function sendAll(Date $eDate, array $choices): int {

		$eDate = $this->prepareClosing($eDate);
		$eDate['replayUrl'] = 'https://replay.example.org/zztest';

		return DateCertificateLib::send($eDate, DateCertificateLib::getAssignments($eDate, $choices));

	}

	/** @return array<int, string> l'état de chaque place à servir */
	private function getStates(Date $eDate): array {

		$states = [];

		foreach($eDate['cDateEnrollmentClosing'] as $eDateEnrollment) {
			$states[$eDateEnrollment['id']] = $eDateEnrollment['closingState'];
		}

		return $states;

	}

	private function getClosing(Date $eDate, DateEnrollment $eDateEnrollment): DateEnrollment {
		return $eDate['cDateEnrollmentClosing']->find(fn(DateEnrollment $e) => $e->is($eDateEnrollment))->first();
	}

	/** La place, sa date et la page qu'elle a reçue, comme l'e-mail les lit. */
	private function getClosingLine(DateEnrollment $eDateEnrollment): DateEnrollment {

		$e = $this->getLine($eDateEnrollment['id']);
		$e['eDateCertificate'] = DateCertificate::model()
			->select(DateCertificate::getSelection())
			->whereDateEnrollment($e)
			->get();

		return $e;

	}

	/**
	 * Le PDF de VIVEA : la page 1 récapitule les présents, puis une page par stagiaire. `$recap` à NULL
	 * reprend les noms des pages.
	 */
	private function getVivea(array $names, ?array $recap = NULL): string {

		$pages = [array_merge(
			['CERTIFICATS DE REALISATION FORMATION N° R000/2026/0000', 'Stagiaires présents :'],
			array_map(fn(string $name) => $name.' (2h00)', $recap ?? $names)
		)];

		return $this->getPdf(array_merge($pages, $this->getPages($names)));

	}

	/**
	 * Une page de certificat par nom.
	 */
	private function getPages(array $names): array {

		$pages = [];

		foreach($names as $index => $name) {
			$pages[] = [
				'CERTIFICAT DE REALISATION FORMATION N° R000/2026/0000',
				(($index % 2 === 0) ? 'Madame ' : 'Monsieur ').$name.' a réalisé 2h00 de formation',
			];
		}

		return $pages;

	}

	/**
	 * Un PDF minimal, une ligne par texte, en Helvetica : ce que Ghostscript lit comme un document
	 * texte, accents compris.
	 */
	private function getPdf(array $pages): string {

		$objects = [
			1 => '<< /Type /Catalog /Pages 2 0 R >>',
			3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
		];

		$kids = [];
		$number = 4;

		foreach($pages as $lines) {

			$stream = "BT /F1 11 Tf 50 780 Td 14 TL\n";

			foreach($lines as $line) {
				$stream .= '('.strtr(mb_convert_encoding($line, 'Windows-1252', 'UTF-8'), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']).") Tj T*\n";
			}

			$stream .= 'ET';

			$objects[$number] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.($number + 1).' 0 R >>';
			$objects[$number + 1] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";

			$kids[] = $number.' 0 R';
			$number += 2;

		}

		$objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';

		ksort($objects);

		$pdf = "%PDF-1.4\n";
		$offsets = [];

		foreach($objects as $index => $object) {
			$offsets[] = strlen($pdf);
			$pdf .= $index." 0 obj\n".$object."\nendobj\n";
		}

		$xref = strlen($pdf);

		$pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

		foreach($offsets as $offset) {
			$pdf .= sprintf("%010d 00000 n \n", $offset);
		}

		$pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";

		return $pdf;

	}

}
?>
