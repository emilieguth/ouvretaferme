<?php
namespace company;

/**
 * Demande d'aide à l'initialisation d'une comptabilité.
 *
 * Une structure qui reprend son historique dépose ses pièces (immobilisations, subventions, FEC) et
 * l'équipe s'en charge. La demande vit dans la base principale : c'est l'équipe qui la traite, et
 * elle doit pouvoir les voir toutes. Ce qu'elle porte, pièces, exercices déclarés et messages, vit
 * dans la base de la structure (package `help`) : un document comptable ne quitte pas la base de
 * sa structure, et une requête qui l'oublierait ne peut pas ramasser celui d'une autre.
 *
 * Une seule demande est active à la fois. Tant qu'elle n'est pas traitée, l'écran montre son état
 * plutôt que le formulaire, à n'importe quel membre de la structure. Une fois close, une nouvelle
 * peut être déposée : le besoin se represente d'un exercice à l'autre.
 */
class AccountingHelpLib extends \company\AccountingHelpCrud {

	const EMAIL = 'contact@ouvretaferme.org';

	/**
	 * Au-delà, les pièces ne partent pas avec l'email : un message trop lourd est refusé par le
	 * routeur d'envoi, et l'équipe n'apprendrait alors même pas qu'une demande existe. Elles restent
	 * en base et se téléchargent depuis l'écran de suivi, l'email n'étant qu'une notification.
	 */
	const MAX_ATTACHMENTS_SIZE = 8 * 1024 * 1024;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['software', 'softwareOther'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['status'];
	}

	/**
	 * Assignation et non union : `user` figure déjà dans la sélection de base, et l'opérateur `+`
	 * garde la clé de gauche. L'écran a besoin du nom du demandeur, pas de son seul identifiant.
	 */
	public static function getSelection(): array {

		$select = AccountingHelp::getSelection();

		$select['user'] = ['firstName', 'lastName', 'email'];
		$select['statusBy'] = ['firstName', 'lastName'];

		return $select;

	}

	/**
	 * Ouvre la base de la structure, où vivent les pièces, les exercices et les messages de ses
	 * demandes. Une structure posée comme connectée ne prouve pas que sa base est ouverte : des
	 * scripts et des tests la posent sans l'ouvrir, et connectDatabase() s'arrête alors sans rien faire.
	 */
	public static function connect(\structure\Structure $eStructure): void {

		$eStructure->expects(['id', 'version']);

		if(self::isConnected($eStructure)) {
			return;
		}

		\structure\Structure::resetConnected();
		\structure\StructureLib::connectDatabase($eStructure);

	}

	/**
	 * Refuse de lire ou d'écrire ce que porte une demande dans une autre base que celle de sa structure :
	 * l'identifiant d'une demande désigne la même ligne partout, celui de ses pièces non.
	 */
	public static function expectConnected(AccountingHelp $e): void {

		$e->expects(['structure']);

		if(self::isConnected($e['structure']) === FALSE) {
			throw new \Exception('Database of structure #'.$e['structure']['id'].' is not connected');
		}

	}

	private static function isConnected(\structure\Structure $eStructure): bool {
		return (\Database::getPackages()['help'] ?? NULL) === \structure\StructureSetting::getDatabaseName($eStructure);
	}

	/**
	 * Le dernier envoi de l'échange, lu sur les dates que portent les demandes : l'écran de l'équipe
	 * liste tout le parc et n'ouvre pas la base de chaque structure.
	 */
	public static function fillLastSent(\Collection $cAccountingHelp): void {

		foreach($cAccountingHelp as $eAccountingHelp) {

			$structureSentAt = $eAccountingHelp['structureSentAt'];
			$teamSentAt = $eAccountingHelp['teamSentAt'];

			if($structureSentAt === NULL and $teamSentAt === NULL) {
				$eAccountingHelp['lastSentSide'] = NULL;
				$eAccountingHelp['lastSentAt'] = NULL;
			} else if($teamSentAt === NULL or ($structureSentAt !== NULL and $structureSentAt >= $teamSentAt)) {
				$eAccountingHelp['lastSentSide'] = \help\Message::STRUCTURE;
				$eAccountingHelp['lastSentAt'] = $structureSentAt;
			} else {
				$eAccountingHelp['lastSentSide'] = \help\Message::TEAM;
				$eAccountingHelp['lastSentAt'] = $teamSentAt;
			}

			// Même règle que help\MessageLib::isUnread(), à la seconde : un envoi de la seconde de la lecture reste non lu.
			$eAccountingHelp['unread'] = (
				$structureSentAt !== NULL and
				($eAccountingHelp['teamReadAt'] === NULL or $structureSentAt >= $eAccountingHelp['teamReadAt'])
			);

		}

	}

	/**
	 * La demande en cours d'une structure, celle qui n'a pas encore été traitée.
	 *
	 * Rend un élément vide quand la structure n'a rien demandé ou que tout a été traité : c'est ce
	 * cas qui rouvre le formulaire.
	 */
	public static function getPendingByStructure(\structure\Structure $eStructure): AccountingHelp {

		if($eStructure->empty()) {
			return new AccountingHelp();
		}

		return AccountingHelp::model()
			->select(self::getSelection())
			->whereStructure($eStructure)
			->whereStatus('IN', [AccountingHelp::WAITING, AccountingHelp::PROCESSING, AccountingHelp::INCOMPLETE])
			->sort(['createdAt' => SORT_DESC])
			->get();

	}

	public static function existsByStructure(\structure\Structure $eStructure): bool {

		return AccountingHelp::model()
			->whereStructure($eStructure)
			->exists();

	}

	public static function getLastByStructure(\structure\Structure $eStructure): AccountingHelp {

		if($eStructure->empty()) {
			return new AccountingHelp();
		}

		return AccountingHelp::model()
			->select(self::getSelection())
			->whereStructure($eStructure)
			->sort(['createdAt' => SORT_DESC, 'id' => SORT_DESC])
			->get();

	}

	public static function getByStructureAndId(\structure\Structure $eStructure, int $id): AccountingHelp {

		if($eStructure->empty()) {
			return new AccountingHelp();
		}

		return AccountingHelp::model()
			->select(self::getSelection())
			->whereId($id)
			->whereStructure($eStructure)
			->get();

	}

	public static function getByStructure(\structure\Structure $eStructure): \Collection {

		return AccountingHelp::model()
			->select(self::getSelection())
			->whereStructure($eStructure)
			->sort(['createdAt' => SORT_DESC])
			->getCollection();

	}

	/**
	 * Toutes les demandes du parc, pour l'écran de suivi de l'équipe. La structure est jointe : c'est
	 * elle qu'on lit d'abord dans une liste de demandes.
	 */
	public static function getForAdmin(?string $status = NULL): \Collection {

		$select = AccountingHelp::getSelection();
		$select['user'] = ['firstName', 'lastName', 'email'];
		$select['statusBy'] = ['firstName', 'lastName'];
		$select['structure'] = ['name'];

		return AccountingHelp::model()
			->select($select)
			->whereStatus($status, if: $status !== NULL)
			->sort(['status' => SORT_ASC, 'createdAt' => SORT_DESC])
			->getCollection(index: 'id');

	}

	/**
	 * Ce que Ouvretaferme porte déjà de la structure, lu dans sa base.
	 */
	public static function getKnown(\structure\Structure $eStructure): array {

		if($eStructure->usesAccounting() === FALSE) {
			return [
				'eFinancialYear' => new \financialYear\FinancialYear(),
				'cBankAccount' => new \Collection(),
				'cashflowFirstDate' => NULL,
				'cRegister' => new \Collection(),
			];
		}

		self::connect($eStructure);

		return [
			'eFinancialYear' => \financialYear\FinancialYearLib::getLastOpen(),
			'cBankAccount' => \bank\BankAccountLib::getAll(),
			'cashflowFirstDate' => \bank\CashflowLib::getFirstDate(),
			'cRegister' => \cash\RegisterLib::getActive(),
		];

	}

	/**
	 * Enregistre la demande, ses exercices et leurs FEC, range ses autres pièces, puis prévient
	 * l'équipe.
	 *
	 * L'ordre compte : l'email porte les pièces en jointes, il ne peut partir qu'une fois qu'elles
	 * sont rangées. Et il part hors transaction, pour qu'un incident d'envoi ne fasse pas perdre une
	 * demande déjà valide.
	 */
	public static function create(AccountingHelp $e): void {

		// Au-delà de post_max_size, PHP vide $_POST et $_FILES sans lever d'erreur : sans ce refus,
		// l'envoi tronqué se lirait comme une demande sans structure ni pièce.
		if((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 and $_POST === [] and $_FILES === []) {
			throw new \FailAction('company\\AccountingHelp::requestTooBig');
		}

		$eStructure = \structure\StructureLib::getById(POST('structure'))->validate('canManageAccounting');

		if($eStructure->acceptRealService() === FALSE) {
			throw new \FailAction('company\\AccountingHelp::realService');
		}

		if(self::getPendingByStructure($eStructure)->notEmpty()) {
			throw new \FailAction('company\\AccountingHelp::alreadyPending');
		}

		if(\structure\StructureLib::hasSubscribedFeature($eStructure, \structure\Structure::FEATURE_ACCOUNTING_HELP) === FALSE) {
			throw new \FailAction('company\\AccountingHelp::notSubscribed');
		}

		$fecFiles = \help\FileLib::getUploaded($_FILES['fec'] ?? []);
		$statementFiles = \help\FileLib::getUploadedByIndex($_FILES['financialStatements'] ?? []);

		$files = [];

		foreach(\help\FileLib::TYPES_OTHER as $type) {
			$files[$type] = \help\FileLib::getUploaded($_FILES[$type] ?? []);
		}

		\help\FileLib::checkUploaded(array_merge($fecFiles, ...array_values($statementFiles), ...array_values($files)));

		self::connect($eStructure);

		self::createWithFiles($e, $eStructure, $_POST, $fecFiles, $files, $statementFiles);

		$e = self::getById($e['id'], self::getSelection());

		self::notify($e, $eStructure);

	}

	/**
	 * La base de la structure s'ouvre avant la transaction : ouverte dedans, elle ne se migrerait pas
	 * (`MigrateLib::live()`), et une base en retard refuserait les tables du package `help`.
	 */
	public static function createWithFiles(AccountingHelp $e, \structure\Structure $eStructure, array $input, array $fecFiles, array $files, array $statementFiles = []): void {

		$e['structure'] = $eStructure;
		$e['status'] = AccountingHelp::WAITING;

		self::expectConnected($e);

		AccountingHelp::model()->beginTransaction();

		try {

			parent::create($e);

			\help\YearLib::createFromInput($e, $input, $fecFiles, $statementFiles);

			foreach($files as $type => $filesByType) {

				foreach($filesByType as $file) {
					\help\FileLib::store($e, $type, $file);
				}

			}

		} catch(\Throwable $exception) {
			AccountingHelp::model()->rollBack();
			throw $exception;
		}

		AccountingHelp::model()->commit();

	}

	/**
	 * Prévient l'équipe, pièces jointes comprises.
	 *
	 * Le corps du message vient de l'UI : un Lib ne produit pas de texte affichable.
	 */
	private static function notify(AccountingHelp $e, \structure\Structure $eStructure): void {

		if($eStructure->isFixture()) {
			return;
		}

		$cFile = \help\FileLib::getByAccountingHelp($e);

		$eUser = \user\ConnectionLib::getOnline();

		$size = 0;

		foreach($cFile as $eFile) {
			$size += \help\FileLib::getSize($eFile);
		}

		$content = new AccountingHelpUi()->getRequestMail($e, $eStructure, $eUser, $cFile, $size > self::MAX_ATTACHMENTS_SIZE);

		$send = new \mail\SendLib()
			->setTo(self::EMAIL)
			->setContent(...$content);

		if($eUser['email'] !== NULL) {
			$send->setReplyTo($eUser['email']);
		}

		$contents = [];
		$size = 0;

		foreach($cFile as $eFile) {

			$fileContent = \help\FileLib::getContent($eFile);

			if($fileContent === NULL) {
				continue;
			}

			$contents[] = [$fileContent, $eFile['name']];
			$size += strlen($fileContent);

		}

		if($size <= self::MAX_ATTACHMENTS_SIZE) {

			foreach($contents as [$fileContent, $name]) {
				$send->addAttachment($fileContent, $name, self::getMimeType($name));
			}

		}

		$send->send();

		// Doublé sur Discord : l'email prévient, le salon rend la demande visible de toute l'équipe.
		\communication\TeamChannelLib::send(
			...new AccountingHelpUi()->getRequestDiscord($e, $eStructure, $cFile)
		);

	}

	/**
	 * Le type est déduit de l'extension plutôt que repris de $_FILES : ce que le navigateur annonce
	 * n'engage que lui, et la pièce est de toute façon rendue telle quelle.
	 */
	private static function getMimeType(string $name): string {

		return match(mb_strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
			'pdf' => 'application/pdf',
			'csv' => 'text/csv',
			'txt' => 'text/plain',
			'xls' => 'application/vnd.ms-excel',
			'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'zip' => 'application/zip',
			default => 'application/octet-stream',
		};

	}

	/**
	 * Fait avancer une demande, en horodatant l'état atteint.
	 *
	 * Les deux dates sont posées à la première prise en charge et au premier achèvement, jamais
	 * effacées ensuite : une demande rouverte puis refermée garde la trace de son premier passage,
	 * et updatedAt suffit à dire quand elle a bougé pour la dernière fois. Ce que l'écran de la
	 * structure montre, c'est depuis quand elle attend, pas le détail des allers-retours.
	 *
	 * `$eUser` est vide quand le produit change l'état seul, à la réponse de la structure.
	 */
	public static function updateStatus(AccountingHelp $e, string $status, \user\User $eUser): void {

		$e->expects(['status', 'processingAt', 'doneAt']);

		$properties = ['status', 'updatedAt'];

		if($e['status'] !== $status) {
			$e['statusBy'] = $eUser;
			$e['statusAt'] = new \Sql('NOW()');
			$properties[] = 'statusBy';
			$properties[] = 'statusAt';
		}

		$e['status'] = $status;
		$e['updatedAt'] = new \Sql('NOW()');

		if(in_array($status, [AccountingHelp::PROCESSING, AccountingHelp::INCOMPLETE], TRUE) and $e['processingAt'] === NULL) {
			$e['processingAt'] = new \Sql('NOW()');
			$properties[] = 'processingAt';
		}

		if($status === AccountingHelp::DONE and $e['doneAt'] === NULL) {
			$e['doneAt'] = new \Sql('NOW()');
			$properties[] = 'doneAt';
		}

		parent::update($e, $properties);

	}

	/**
	 * L'état choisi par l'équipe s'annonce à la structure. `updateStatus()` ne le fait pas : l'envoi
	 * annonce l'état avec ses messages, et le retour à « En cours » suit une réponse de la structure.
	 * Le retour à « En attente » corrige un état posé par l'équipe et ne s'annonce pas. « Attente d'un
	 * retour » choisi sans message suit une structure qui a dit revenir vers l'équipe : elle le sait
	 * déjà, et ne le lit qu'avec un message envoyé (décidé le 2026-11-24).
	 */
	public static function updateStatusByTeam(AccountingHelp $e, string $status): void {

		$e->expects(['structure', 'status']);

		$changed = ($e['status'] !== $status);

		self::updateStatus($e, $status, \user\ConnectionLib::getOnline());

		if($changed and in_array($status, [AccountingHelp::WAITING, AccountingHelp::INCOMPLETE], TRUE) === FALSE) {
			\help\NotificationLib::statusChanged($e['structure'], $e);
		}

	}

	/**
	 * Efface les demandes traitées de la structure, à la réinitialisation de la comptabilité
	 * (`ResetLib::reset()`) : elles ont servi à construire la comptabilité qui s'efface. Une demande en
	 * attente reste, avec ses pièces, l'équipe ne l'ayant pas encore ouverte. Les demandes prises en
	 * charge ferment le geste avant d'arriver ici (`ResetLib::getRefusals()`).
	 *
	 * @return array Les identifiants des demandes gardées, lus sous verrou.
	 */
	public static function deleteForReset(\structure\Structure $eStructure): array {

		$cAccountingHelp = AccountingHelp::model()
			->select(['id', 'status'])
			->whereStructure($eStructure)
			->option('for-update')
			->getCollection();

		$accountingHelpKept = [];

		foreach($cAccountingHelp as $eAccountingHelp) {

			if($eAccountingHelp['status'] === AccountingHelp::WAITING) {
				$accountingHelpKept[] = $eAccountingHelp['id'];
			} else {
				self::delete($eAccountingHelp);
			}

		}

		return $accountingHelpKept;

	}

}
?>
