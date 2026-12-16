<?php
namespace help;

/**
 * Ce que la structure apprend de sa demande d'aide comptable par le centre de notifications : un
 * envoi de l'équipe met en file une notification qui compte ses messages et dit l'état, un
 * changement d'état décidé par l'équipe en met une autre, et rien d'autre n'en met : ni le même état
 * reposé, ni le retour à « En attente », ni le retour automatique à « En cours » qui suit une réponse
 * de la structure.
 *
 * La demande et la file vivent dans la base commune, les messages dans la base de la structure F1.
 * Les deux partagent la connexion : tout se joue dans une transaction annulée par `tearDown()`, la
 * tâche mise en file comprise. Un message se relit aussi par une autre structure, F2, dont la base
 * s'ouvre à la place de celle de F1 : il ne doit rien y trouver. L'état d'une demande, qui vit dans
 * la base commune, est éprouvé dans les deux sens avec les autres types dans
 * `base/notification/test/NotificationDescribe.t.php`.
 *
 * Lancement : dev/test package=help file=Notification
 */
class NotificationTest extends \dev\TransactionTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	private \Closure $enabledInitial;

	protected function getTransactionModel(): \ModuleModel {
		return \company\AccountingHelp::model();
	}

	/**
	 * La base de la structure s'ouvre avant la transaction du test : ouverte dedans, elle ne se
	 * migrerait pas, et une base en retard n'aurait pas les tables du package.
	 *
	 * Les notifications ne sont ouvertes qu'à quelques structures (`FEATURE_NOTIFICATION`) : le test
	 * les ouvre à F1 le temps d'une méthode, sans quoi `emit()` ne met rien en file.
	 */
	public function setUp(): void {

		\company\AccountingHelpLib::connect(\structure\StructureLib::getById(self::STRUCTURE));

		parent::setUp();

		// `user` vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		\user\ConnectionLib::setOnline(new \user\User(['id' => 1]));

		$this->enabledInitial = \notification\NotificationSetting::$enabled;

		\notification\NotificationSetting::$enabled = fn(\structure\Structure $eStructure): bool => TRUE;

	}

	public function tearDown(): void {

		\notification\NotificationSetting::$enabled = $this->enabledInitial;

		parent::tearDown();

		\user\ConnectionLib::setOnline(new \user\User());

	}

	public function testASendIsAnnouncedWithItsMessagesAndStatus(): void {

		$eAccountingHelp = $this->createAccountingHelp();

		$this->createTeamMessage($eAccountingHelp, 'Il manque le tableau des immobilisations.');
		$eMessageLast = $this->createTeamMessage($eAccountingHelp, 'Et le FEC de 2024.');

		MessageLib::send($eAccountingHelp, \company\AccountingHelp::INCOMPLETE, MessageLib::getDrafts($eAccountingHelp)->getColumn('updatedAt', 'id'));

		$this->assertEquals(1, $this->countTasks(NotificationLib::MESSAGE, $eMessageLast['id']), 'l\'envoi est mis en file sous son dernier message');
		$this->assertEquals(0, $this->countTasks(NotificationLib::STATUS, $eAccountingHelp['id']), 'l\'état choisi à l\'envoi ne s\'annonce pas à part');

		$this->assertEquals(['messages' => 2, 'status' => \company\AccountingHelp::INCOMPLETE], $this->describe(NotificationLib::MESSAGE, $eMessageLast['id']), 'la notification compte les deux messages de l\'envoi et dit l\'état');
		$this->assertTrue(NotificationLib::describe(NotificationLib::MESSAGE, new \structure\Structure(['id' => \structure\FixtureLib::F2]), $eMessageLast['id'])->empty(), 'le message ne se lit pas par une autre structure');

		$this->createTeamMessage($eAccountingHelp, 'Merci pour le tableau.');
		$eMessageNext = $this->createTeamMessage($eAccountingHelp, 'La reprise est faite.');

		$this->setClock('2030-01-01 10:00:00');

		MessageLib::send($this->reload($eAccountingHelp), \company\AccountingHelp::DONE, MessageLib::getDrafts($eAccountingHelp)->getColumn('updatedAt', 'id'));

		$this->assertEquals(['messages' => 2, 'status' => \company\AccountingHelp::DONE], $this->describe(NotificationLib::MESSAGE, $eMessageNext['id']), 'un envoi suivant ne compte que ses propres messages');
		$this->assertEquals(['messages' => 2, 'status' => \company\AccountingHelp::DONE], $this->describe(NotificationLib::MESSAGE, $eMessageLast['id']), 'il laisse le compte du premier, dont l\'état se relit au traitement : c\'est le dernier qui s\'annonce');

	}

	public function testADraftOrAStructureMessageIsNotAnnounced(): void {

		$eAccountingHelp = $this->createAccountingHelp();

		$eMessageDraft = $this->createTeamMessage($eAccountingHelp, 'Brouillon de l\'équipe.');
		$eMessageStructure = $this->createStructureMessage($eAccountingHelp, 'Question de la structure.');

		$this->assertTrue(NotificationLib::describe(NotificationLib::MESSAGE, $this->getStructure(), $eMessageDraft['id'])->empty(), 'un brouillon ne se lit pas');
		$this->assertTrue(NotificationLib::describe(NotificationLib::MESSAGE, $this->getStructure(), $eMessageStructure['id'])->empty(), 'un message de la structure ne se lit pas');
		$this->assertEquals(0, $this->countTasks(NotificationLib::MESSAGE, $eMessageStructure['id']), 'ni ne se met en file');

	}

	public function testAStatusChangedByTheTeamIsAnnounced(): void {

		$eAccountingHelp = $this->createAccountingHelp();

		\company\AccountingHelpLib::updateStatusByTeam($eAccountingHelp, \company\AccountingHelp::PROCESSING);

		$this->assertEquals(1, $this->countTasks(NotificationLib::STATUS, $eAccountingHelp['id']), 'l\'état changé par l\'équipe est mis en file sous la demande');
		$this->assertEquals(['status' => \company\AccountingHelp::PROCESSING], $this->describe(NotificationLib::STATUS, $eAccountingHelp['id']), 'la notification dit l\'état');

		$this->setClock('2030-01-01 10:00:00');

		\company\AccountingHelpLib::updateStatusByTeam($this->reload($eAccountingHelp), \company\AccountingHelp::PROCESSING);

		$this->assertEquals(0, $this->countTasks(NotificationLib::STATUS, $eAccountingHelp['id'], '2030-01-01 10:00:00'), 'le même état reposé ne s\'annonce pas');

		\company\AccountingHelpLib::updateStatusByTeam($this->reload($eAccountingHelp), \company\AccountingHelp::DONE);

		$this->assertEquals(1, $this->countTasks(NotificationLib::STATUS, $eAccountingHelp['id'], '2030-01-01 10:00:00'), 'un autre état s\'annonce de nouveau');

	}

	public function testIncompleteChosenWithoutMessageIsNotAnnounced(): void {

		$eAccountingHelp = $this->createAccountingHelp();

		\company\AccountingHelpLib::updateStatusByTeam($eAccountingHelp, \company\AccountingHelp::PROCESSING);

		$this->setClock('2030-01-01 10:00:00');

		\company\AccountingHelpLib::updateStatusByTeam($this->reload($eAccountingHelp), \company\AccountingHelp::INCOMPLETE);

		$this->assertEquals(\company\AccountingHelp::INCOMPLETE, $this->reload($eAccountingHelp)['status'], 'la demande passe en attente d\'un retour');
		$this->assertEquals(0, $this->countTasks(NotificationLib::STATUS, $eAccountingHelp['id'], '2030-01-01 10:00:00'), 'sans l\'annoncer : la structure a dit revenir vers l\'équipe');
		$this->assertEquals([], $this->describe(NotificationLib::STATUS, $eAccountingHelp['id']), 'et la tâche du changement précédent, encore en file, ne l\'annonce pas non plus');

	}

	public function testTheAutomaticReturnToProcessingIsNotAnnounced(): void {

		$eAccountingHelp = $this->createAccountingHelp();

		\company\AccountingHelpLib::updateStatusByTeam($eAccountingHelp, \company\AccountingHelp::INCOMPLETE);

		$this->setClock('2030-01-01 10:00:00');

		$eAccountingHelp = $this->reload($eAccountingHelp);

		$this->createStructureMessage($eAccountingHelp, 'Voici le tableau.');

		$this->assertEquals(\company\AccountingHelp::PROCESSING, $this->reload($eAccountingHelp)['status'], 'la réponse de la structure remet la demande en cours');
		$this->assertEquals(0, $this->countTasks(NotificationLib::STATUS, $eAccountingHelp['id'], '2030-01-01 10:00:00'), 'sans l\'annoncer à la structure, qui vient d\'écrire');

	}

	/**
	 * Les deux lignes ne paraissent dans les réglages qu'à partir de la première demande, et jamais
	 * chez un groupe, qui ne demande pas de reprise de comptabilité.
	 */
	public function testTheSettingsShowOnlyOnceAFarmHasAsked(): void {

		$eStructure = \structure\StructureLib::getById(self::STRUCTURE);
		$eMember = new \structure\Member(['id' => 1, 'role' => new \structure\Role(['admin' => TRUE]), 'notifications' => []]);

		$types = [NotificationLib::MESSAGE, NotificationLib::STATUS];

		// F1 sert aussi aux recettes de l'écran et peut porter une demande laissée en dev : la structure
		// sans demande est la première structure fictive qui n'en a pas.
		$eStructureWithout = new \structure\Structure();

		foreach([\structure\FixtureLib::F2, \structure\FixtureLib::F3, \structure\FixtureLib::F4] as $id) {

			$eStructureCandidate = \structure\StructureLib::getById($id);

			if(\company\AccountingHelpLib::existsByStructure($eStructureCandidate) === FALSE) {
				$eStructureWithout = $eStructureCandidate;
				break;
			}

		}

		if($eStructureWithout->empty()) {
			$this->assertTrue(FALSE, 'F2, F3 et F4 portent toutes une demande d\'aide : il faut une structure fictive sans demande');
			return;
		}

		$this->assertEquals([], array_intersect($types, array_keys(\notification\NotificationLib::getSettings($eStructureWithout, $eMember))), 'une ferme sans demande ne les voit pas');

		$this->createAccountingHelp();

		$this->assertEquals($types, array_values(array_intersect($types, array_keys(\notification\NotificationLib::getSettings($eStructure, $eMember)))), 'une ferme qui a fait une demande les voit');

		$eStructureCommunity = new \structure\Structure($eStructure->getArrayCopy());
		$eStructureCommunity['type'] = \structure\Structure::COMMUNITY;
		$eStructureCommunity['communityType'] = \structure\Structure::NETWORK;

		$this->assertEquals([], array_intersect($types, array_keys(\notification\NotificationLib::getSettings($eStructureCommunity, $eMember))), 'un groupe ne les voit pas, même avec une demande');

	}

	public function testTheReturnToWaitingIsNotAnnounced(): void {

		$eAccountingHelp = $this->createAccountingHelp();

		\company\AccountingHelpLib::updateStatusByTeam($eAccountingHelp, \company\AccountingHelp::PROCESSING);

		$this->setClock('2030-01-01 10:00:00');

		\company\AccountingHelpLib::updateStatusByTeam($this->reload($eAccountingHelp), \company\AccountingHelp::WAITING);

		$this->assertEquals(\company\AccountingHelp::WAITING, $this->reload($eAccountingHelp)['status'], 'la demande revient en attente');
		$this->assertEquals(0, $this->countTasks(NotificationLib::STATUS, $eAccountingHelp['id'], '2030-01-01 10:00:00'), 'sans l\'annoncer : l\'équipe corrige un état qu\'elle avait posé');
		$this->assertEquals([], $this->describe(NotificationLib::STATUS, $eAccountingHelp['id']), 'et la tâche du changement précédent, encore en file, ne l\'annonce pas non plus');

	}

	public function testAMessageDoesNotAnnounceTheReturnToWaiting(): void {

		$eAccountingHelp = $this->createAccountingHelp();

		$eMessage = $this->createTeamMessage($eAccountingHelp, 'Le FEC est bien reçu.');

		MessageLib::send($eAccountingHelp, \company\AccountingHelp::PROCESSING, MessageLib::getDrafts($eAccountingHelp)->getColumn('updatedAt', 'id'));

		$this->assertEquals(1, count($this->getDetails($eMessage)), 'le message dit l\'état choisi à l\'envoi');

		\company\AccountingHelpLib::updateStatusByTeam($this->reload($eAccountingHelp), \company\AccountingHelp::WAITING);

		$this->assertEquals([], $this->getDetails($eMessage), 'remise en attente avant le passage de la file, la demande ne l\'annonce pas sous le message');

	}

	/**
	 * Le détail affiché sous la notification du message, telle que la file l'écrirait maintenant.
	 */
	private function getDetails(Message $eMessage): array {

		$eNotification = NotificationLib::describe(NotificationLib::MESSAGE, $this->getStructure(), $eMessage['id']);
		$eNotification['type'] = NotificationLib::MESSAGE;

		return new NotificationUi()->getDetails($eNotification);

	}

	private function getStructure(): \structure\Structure {
		return new \structure\Structure(['id' => self::STRUCTURE]);
	}

	/**
	 * Ce que la notification porterait, ou un tableau vide quand elle n'a rien à dire.
	 */
	private function describe(string $type, int $reference): array {

		$eNotification = NotificationLib::describe($type, $this->getStructure(), $reference);

		return $eNotification->empty() ? [] : $eNotification['content'];

	}

	/**
	 * Une demande d'un exercice, avec son FEC : la plus petite que `createWithFiles()` accepte.
	 */
	private function createAccountingHelp(): \company\AccountingHelp {

		$input = [
			'endDate' => [0 => '2025-12-31'],
			'taxSystem' => [0 => Year::BA_REEL_SIMPLIFIE],
			'accountingMode' => [0 => Year::ACCOUNTING],
			'accountingType' => [0 => Year::CASH],
		];

		$fec = 'JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise'."\n";

		$eAccountingHelp = new \company\AccountingHelp();

		\company\AccountingHelpLib::createWithFiles(
			$eAccountingHelp,
			new \structure\Structure(['id' => self::STRUCTURE, 'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL]),
			$input,
			[0 => ['name' => 'fec-2025.txt', 'size' => strlen($fec), 'content' => $fec]],
			[]
		);

		return $this->reload($eAccountingHelp);

	}

	private function reload(\company\AccountingHelp $eAccountingHelp): \company\AccountingHelp {
		return \company\AccountingHelpLib::getById($eAccountingHelp['id'], \company\AccountingHelpLib::getSelection());
	}

	private function createTeamMessage(\company\AccountingHelp $eAccountingHelp, string $content): Message {

		$eMessage = $this->buildMessage($content);

		MessageLib::createForTeam($eAccountingHelp, $eMessage, []);

		return $eMessage;

	}

	private function createStructureMessage(\company\AccountingHelp $eAccountingHelp, string $content): Message {

		$eMessage = $this->buildMessage($content);

		MessageLib::createForStructure($eAccountingHelp, $eMessage, []);

		return $eMessage;

	}

	private function buildMessage(string $content): Message {

		$eMessage = new Message();

		$fw = new \FailWatch();
		$eMessage->build(MessageLib::getPropertiesCreate(), ['content' => $content]);
		$fw->validate();

		return $eMessage;

	}

	/**
	 * Une demande déjà en file s'y fond, et sa date de passage avance avec la nouvelle (`QueueLib::push()`) :
	 * `$since` distingue la demande faite à partir de l'heure figée de celles qui la précèdent.
	 */
	private function countTasks(string $type, int $reference, ?string $since = NULL): int {

		return \queue\Task::model()
			->whereReference(self::STRUCTURE)
			->whereAction(\notification\NotificationLib::getAction($type))
			->whereElement($reference)
			->whereRunAt('>=', $since, if: $since !== NULL)
			->count();

	}

}
?>
