<?php
namespace help;

/**
 * Les échanges entre la structure et l'équipe sur une demande d'aide.
 *
 * Les messages vivent dans la base de la structure, la demande dans la base commune. Les deux bases
 * partagent la connexion ouverte par `StructureLib::connectDatabase()`, donc une transaction ouverte
 * ici couvre aussi l'écriture de la demande. La date du dernier envoi de chaque côté est recopiée
 * sur la demande (`structureSentAt`, `teamSentAt`) : c'est elle que lit la liste de l'équipe, qui
 * ne peut pas ouvrir la base de chaque structure pour savoir où en est l'échange.
 */
class MessageLib extends MessageCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['content'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['content'];
	}

	public static function getSelection(): array {

		return [
			'id', 'accountingHelp', 'side', 'content', 'sentAt', 'createdAt', 'updatedAt',
			'user' => ['firstName', 'lastName', 'vignette'],
			'sentBy' => ['firstName', 'lastName', 'vignette'],
			'updatedBy' => ['firstName', 'lastName'],
			'cFile' => new FileModel()
				->select(FileLib::getSelection())
				->sort(['id' => SORT_ASC])
				->delegateCollection('message'),
		];

	}

	public static function getByAccountingHelp(\company\AccountingHelp $eAccountingHelp, string $side): \Collection {

		if($eAccountingHelp->empty()) {
			return new \Collection();
		}

		\company\AccountingHelpLib::expectConnected($eAccountingHelp);

		return Message::model()
			->select(self::getSelection())
			->whereAccountingHelp($eAccountingHelp)
			->whereSentAt('!=', NULL, if: $side === Message::STRUCTURE)
			->sort(new \Sql('sentAt IS NULL, sentAt, id'))
			->getCollection();

	}

	public static function fillUnread(\company\AccountingHelp $eAccountingHelp, \Collection $cMessage, string $side): void {

		foreach($cMessage as $eMessage) {
			$eMessage['unread'] = self::isUnread($eAccountingHelp, $eMessage, $side);
		}

	}

	private static function isUnread(\company\AccountingHelp $eAccountingHelp, Message $eMessage, string $side): bool {

		$readAt = match($side) {
			Message::STRUCTURE => $eAccountingHelp['structureReadAt'],
			Message::TEAM => $eAccountingHelp['teamReadAt'],
		};

		return (
			$eMessage['side'] !== $side and
			$eMessage['sentAt'] !== NULL and
			($readAt === NULL or $eMessage['sentAt'] >= $readAt)
		);

	}

	public static function countDrafts(\company\AccountingHelp $eAccountingHelp): int {

		\company\AccountingHelpLib::expectConnected($eAccountingHelp);

		return Message::model()
			->whereAccountingHelp($eAccountingHelp)
			->whereSentAt(NULL)
			->count();

	}

	public static function countUnread(\company\AccountingHelp $eAccountingHelp, string $side): int {

		$eAccountingHelp->expects(['structureReadAt', 'teamReadAt']);

		\company\AccountingHelpLib::expectConnected($eAccountingHelp);

		$readAt = match($side) {
			Message::STRUCTURE => $eAccountingHelp['structureReadAt'],
			Message::TEAM => $eAccountingHelp['teamReadAt'],
		};

		return Message::model()
			->whereAccountingHelp($eAccountingHelp)
			->whereSide('!=', $side)
			->whereSentAt('!=', NULL)
			// Dates à la seconde : un message de la seconde de la lecture reste non lu jusqu'à la suivante, plutôt que lu pour toujours.
			->whereSentAt('>=', $readAt, if: $readAt !== NULL)
			->count();

	}

	public static function markRead(\company\AccountingHelp $eAccountingHelp, string $side): void {

		$property = match($side) {
			Message::STRUCTURE => 'structureReadAt',
			Message::TEAM => 'teamReadAt',
		};

		$eAccountingHelp[$property] = new \Sql('NOW()');

		\company\AccountingHelpLib::update($eAccountingHelp, [$property]);

	}

	public static function createForStructure(\company\AccountingHelp $eAccountingHelp, Message $e, array $files): void {

		$eAccountingHelp->expects(['status', 'processingAt', 'doneAt']);

		if($eAccountingHelp['status'] === \company\AccountingHelp::DONE) {
			throw new \FailAction('company\\AccountingHelp::alreadyDone');
		}

		$e['accountingHelp'] = $eAccountingHelp;
		$e['side'] = Message::STRUCTURE;
		$e['sentAt'] = new \Sql('NOW()');

		self::createWithFiles($eAccountingHelp, $e, $files, function() use($eAccountingHelp) {

			// Écrite après le message, à la même horloge que lui : la date de la demande n'est jamais antérieure au message qu'elle signale.
			$eAccountingHelp['structureSentAt'] = new \Sql('NOW()');

			\company\AccountingHelpLib::update($eAccountingHelp, ['structureSentAt']);

			if($eAccountingHelp['status'] === \company\AccountingHelp::INCOMPLETE) {
				\company\AccountingHelpLib::updateStatus($eAccountingHelp, \company\AccountingHelp::PROCESSING, new \user\User());
			}

		});

	}

	/**
	 * Prévient l'équipe qu'un message de la structure attend, hors transaction : un incident d'envoi
	 * ne doit pas faire perdre un message déjà enregistré.
	 */
	public static function notifyTeam(\company\AccountingHelp $eAccountingHelp, Message $e, \structure\Structure $eStructure): void {

		if($eStructure->isFixture()) {
			return;
		}

		$eUser = \user\ConnectionLib::getOnline();

		$send = new \mail\SendLib()
			->setTo(\company\AccountingHelpLib::EMAIL)
			->setContent(...new \company\AccountingHelpUi()->getMessageMail($eAccountingHelp, $e, $eStructure, $eUser));

		if($eUser['email'] !== NULL) {
			$send->setReplyTo($eUser['email']);
		}

		$send->send();

	}

	public static function createForTeam(\company\AccountingHelp $eAccountingHelp, Message $e, array $files): void {

		$e['accountingHelp'] = $eAccountingHelp;
		$e['side'] = Message::TEAM;
		$e['sentAt'] = NULL;

		self::createWithFiles($eAccountingHelp, $e, $files);

	}

	private static function createWithFiles(\company\AccountingHelp $eAccountingHelp, Message $e, array $files, ?\Closure $after = NULL): void {

		\company\AccountingHelpLib::expectConnected($eAccountingHelp);

		FileLib::checkUploaded($files);

		Message::model()->beginTransaction();

		try {

			self::create($e);

			foreach($files as $file) {
				FileLib::store($eAccountingHelp, File::OTHER, $file, eMessage: $e);
			}

			if($after !== NULL) {
				$after();
			}

		} catch(\Throwable $exception) {
			Message::model()->rollBack();
			throw $exception;
		}

		Message::model()->commit();

	}

	public static function getByAccountingHelpAndId(\company\AccountingHelp $eAccountingHelp, mixed $id): Message {

		if($eAccountingHelp->empty()) {
			return new Message();
		}

		\company\AccountingHelpLib::expectConnected($eAccountingHelp);

		return Message::model()
			->select(self::getSelection())
			->whereId($id)
			->whereAccountingHelp($eAccountingHelp)
			->get();

	}

	public static function update(Message $e, array $properties): void {

		$e['updatedAt'] = new \Sql('NOW()');
		$e['updatedBy'] = \user\ConnectionLib::getOnline();

		parent::update($e, array_merge($properties, ['updatedAt', 'updatedBy']));

	}

	public static function delete(Message $e): void {

		$e->expects(['id']);

		Message::model()->beginTransaction();

		try {

			$cFile = File::model()
				->select('id')
				->whereMessage($e)
				->getCollection();

			foreach($cFile as $eFile) {
				FileLib::delete($eFile);
			}

			parent::delete($e);

		} catch(\Throwable $exception) {
			Message::model()->rollBack();
			throw $exception;
		}

		Message::model()->commit();

	}

	public static function send(\company\AccountingHelp $eAccountingHelp, string $status, array $drafts): \Collection {

		if(in_array($status, [\company\AccountingHelp::INCOMPLETE, \company\AccountingHelp::PROCESSING, \company\AccountingHelp::DONE], TRUE) === FALSE) {
			throw new \FailAction('company\\AccountingHelp::status.check');
		}

		$cMessage = self::getDrafts($eAccountingHelp);

		if($cMessage->empty()) {
			throw new \FailAction('company\\AccountingHelp::nothingToSend');
		}

		$current = $cMessage->getColumn('updatedAt', 'id');
		$posted = array_map(strval(...), $drafts);

		ksort($current);
		ksort($posted);

		if($current !== $posted) {
			throw new \FailAction('company\\AccountingHelp::draftsChanged');
		}

		Message::model()->beginTransaction();

		try {

			$affected = Message::model()
				->whereId('IN', $cMessage)
				->whereSentAt(NULL)
				->update([
					'sentAt' => new \Sql('NOW()'),
					'sentBy' => \user\ConnectionLib::getOnline(),
				]);

			if($affected !== $cMessage->count()) {
				throw new \FailAction('company\\AccountingHelp::draftsChanged');
			}

			$eAccountingHelp['teamSentAt'] = new \Sql('NOW()');

			\company\AccountingHelpLib::update($eAccountingHelp, ['teamSentAt']);

			\company\AccountingHelpLib::updateStatus($eAccountingHelp, $status, \user\ConnectionLib::getOnline());

			NotificationLib::messageSent($eAccountingHelp['structure'], $cMessage->last());

		} catch(\Throwable $exception) {
			Message::model()->rollBack();
			throw $exception;
		}

		Message::model()->commit();

		return $cMessage;

	}

	public static function getDrafts(\company\AccountingHelp $eAccountingHelp): \Collection {

		\company\AccountingHelpLib::expectConnected($eAccountingHelp);

		return Message::model()
			->select(self::getSelection())
			->whereAccountingHelp($eAccountingHelp)
			->whereSentAt(NULL)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	public static function notifyStructure(\company\AccountingHelp $eAccountingHelp, string $status, \structure\Structure $eStructure, \Collection $cMessage): void {

		if($eStructure->isFixture()) {
			return;
		}

		$content = new \company\AccountingHelpUi()->getStructureMail($eAccountingHelp, $status, $eStructure, $cMessage);

		foreach(\structure\MemberLib::getAccountingManagersByStructure($eStructure) as $eMember) {

			new \mail\SendLib()
				->setTo($eMember['user']['email'])
				->setContent(...$content)
				->send();

		}

	}

	/**
	 * Les messages du fil des demandes d'aide que `$accountingHelpKept` ne garde pas, à la réinitialisation de la
	 * comptabilité (`ResetLib::reset()`) : une demande traitée s'efface avec la comptabilité, et ce qui
	 * cite une demande absente aussi. Sans demande gardée, tout s'efface. Rend les identifiants effacés,
	 * lus sous verrou.
	 */
	public static function deleteForReset(array $accountingHelpKept): array {

		$cMessage = Message::model()
			->select('id')
			->whereAccountingHelp('NOT IN', $accountingHelpKept, if: $accountingHelpKept !== [])
			->option('for-update')
			->getCollection();

		foreach($cMessage as $eMessage) {
			self::delete($eMessage);
		}

		return $cMessage->getIds();

	}

}
?>
