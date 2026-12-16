<?php
namespace portability;

/**
 * La demande d'archive d'une structure, une ligne par structure, et la tâche de la file qui écrit le fichier.
 *
 * Le fichier vit hors de tout vhost, sous `PortabilitySetting::getDirectory()`, au nom de la structure puis de la
 * ligne : seule la page de téléchargement le sert, après avoir jugé le droit sur la structure de la ligne.
 */
class RequestLib extends RequestCrud {

	// Le dossier d'un essai de la tâche, unique par essai : deux essais servis ensemble après une reprise de la
	// file n'écrivent jamais dans les mêmes fichiers.
	const PART = '.part';

	/**
	 * La demande de la structure avec son état, ou une demande neuve à l'état `NONE`. La tâche se lit avant la
	 * ligne, que la méthode relit : la file efface la tâche après que la préparation a posé sa date, et une ligne
	 * lue sans date juste avant se dirait sinon en échec.
	 */
	public static function getByStructure(\structure\Structure $eStructure): Request {

		$eRequest = Request::model()
			->select('id')
			->whereStructure($eStructure)
			->get();

		if($eRequest->empty()) {
			return new Request([
				'structure' => $eStructure,
				'status' => Request::NONE,
				'expiresAt' => NULL,
				'night' => NULL,
			]);
		}

		$eRequest['structure'] = $eStructure;

		self::fillStatus($eRequest);

		return $eRequest;

	}

	public static function fillStatus(Request $eRequest): void {

		$eRequest->expects(['id', 'structure']);

		$cTask = \queue\TaskLib::getByElements($eRequest['structure']['id'], PortabilitySetting::ARCHIVE, [$eRequest['id']]);
		$eTask = $cTask->offsetExists($eRequest['id']) ? $cTask[$eRequest['id']] : new \queue\Task();

		$found = Request::model()
			->select(Request::getSelection())
			->whereId($eRequest['id'])
			->get($eRequest);

		if($found === FALSE) {
			$status = Request::NONE;
		} else if($eRequest['readyAt'] !== NULL) {
			// Une archive échue que la purge de la nuit n'a pas encore effacée ne se télécharge plus
			$status = ($eRequest['readyAt'] > self::getExpiredAt()) ? Request::READY : Request::NONE;
		} else if($eTask->empty()) {
			$status = Request::FAILED;
		} else {
			$status = match($eTask['status']) {
				\queue\Task::PENDING, \queue\Task::RUNNING => Request::PREPARING,
				\queue\Task::FAILED => Request::FAILED,
			};
		}

		$eRequest['status'] = $status;
		$eRequest['expiresAt'] = ($status === Request::READY) ? self::getExpiresAt($eRequest['readyAt']) : NULL;

		// Une préparation reprise après la fin du runner attend la nuit suivante : la nuit attendue part de
		// maintenant quand la demande est plus ancienne. Celle qui a échoué part de la demande : la dernière reprise
		// peut tomber la nuit d'après, mais la préparation de cette première nuit n'a pas abouti, et c'est elle que
		// le propriétaire attendait
		$eRequest['night'] = match($status) {
			Request::PREPARING => self::getNight(max($eRequest['createdAt'], \Clock::datetime())),
			Request::FAILED => self::getNight($eRequest['createdAt']),
			Request::NONE, Request::READY => NULL,
		};

	}

	public static function getExpiresAt(string $readyAt): string {
		return date('Y-m-d H:i:s', strtotime($readyAt.' + '.PortabilitySetting::DAYS.' days'));
	}

	/**
	 * La nuit où la file prépare une archive demandée à `$datetime`, ses deux dates en `['from', 'to']`. Le runner
	 * lancé à `PortabilitySetting::NIGHT` sert la file pendant `CRON_PERMANENT_LIFETIME` : une demande faite avant
	 * la fin de ce service est préparée dans la nuit qui finit ce jour-là, une demande plus tardive la nuit suivante.
	 */
	public static function getNight(string $datetime): array {

		$end = strtotime(substr($datetime, 0, 10).' '.PortabilitySetting::NIGHT.':00') + \dev\DevSetting::CRON_PERMANENT_LIFETIME;
		$to = (strtotime($datetime) < $end) ? substr($datetime, 0, 10) : date('Y-m-d', strtotime(substr($datetime, 0, 10).' + 1 day'));

		return [
			'from' => date('Y-m-d', strtotime($to.' - 1 day')),
			'to' => $to,
		];

	}

	// L'heure avant laquelle une archive prête est échue
	public static function getExpiredAt(): string {
		return date('Y-m-d H:i:s', \Clock::shift('-'.PortabilitySetting::DAYS.' days'));
	}

	/**
	 * Demande l'archive de la structure ouverte pour `$eUser`. Une archive en préparation reste seule : la demande
	 * ne fait rien. Une archive prête ou échouée perd son fichier, et la ligne repart à neuf sous le même
	 * identifiant. La ligne et la tâche s'écrivent dans la même transaction : une ligne sans tâche se dirait en
	 * échec sans qu'aucune préparation ait été tentée.
	 *
	 * La ligne se relit sous verrou dans la transaction : de deux demandes lancées ensemble, la seconde attend la
	 * première et la trouve en préparation.
	 */
	public static function request(\structure\Structure $eStructure, \user\User $eUser): void {

		$eStructure->expects(['id']);
		$eUser->expects(['id']);

		Request::model()->beginTransaction();

		$eRequest = Request::model()
			->select('id')
			->whereStructure($eStructure)
			->option('for-update')
			->get();

		if($eRequest->notEmpty()) {

			$eRequest['structure'] = $eStructure;

			self::fillStatus($eRequest);

			if($eRequest->acceptRequest() === FALSE) {
				Request::model()->commit();
				return;
			}

			self::deleteFile($eRequest);

			\user\MailCodeLib::closeOpen(\user\MailCode::PORTABILITY, $eRequest['id'], \user\MailCode::REQUESTED);

			$eRequest['user'] = $eUser;
			$eRequest['size'] = NULL;
			$eRequest['createdAt'] = \Clock::datetime();
			$eRequest['readyAt'] = NULL;

			self::update($eRequest, ['user', 'size', 'createdAt', 'readyAt']);

		} else {

			$eRequest = new Request([
				'structure' => $eStructure,
				'user' => $eUser,
				'createdAt' => \Clock::datetime(),
			]);

			self::create($eRequest);

		}

		\queue\QueueLib::push($eStructure['id'], PortabilitySetting::ARCHIVE, $eRequest['id']);

		Request::model()->commit();

	}

	/**
	 * La tâche de la file. La ligne est relue sous la structure ouverte, et abandonnée, effacée sans fichier ni
	 * e-mail, quand l'archive n'a plus lieu d'être : drapeau fermé, structure que l'export refuse, ou demandeur
	 * qui n'en est plus propriétaire. L'export relit ce dernier point dans son instantané, et lève si le
	 * propriétaire a changé entre les deux lectures.
	 *
	 * ⚠️ Revenir est un succès, et la file efface la tâche (`\queue\QueueLib::run()`).
	 */
	public static function buildByTask(\queue\Task $eTask): void {

		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		// La base migre ici : l'export refuse une base qui n'est pas au niveau du code
		\structure\StructureLib::connectDatabase($eStructure);

		$eRequest = Request::model()
			->select(Request::getSelection())
			->whereId($eTask['element'])
			->whereStructure($eStructure)
			->get();

		if(
			$eRequest->empty() or
			$eRequest['readyAt'] !== NULL
		) {
			return;
		}

		if(
			PortabilitySetting::isOpen($eStructure) === FALSE or
			$eStructure->canManageBy($eRequest['user']) === FALSE
		) {
			self::delete($eRequest);
			return;
		}

		$eUser = \user\UserLib::getById($eRequest['user']['id'], ['id', 'email']);
		$email = self::getRecipient($eUser);

		$size = self::build($eStructure, $eUser, self::getFile($eRequest));

		$eRequest['size'] = $size;
		$eRequest['readyAt'] = \Clock::datetime();
		$eRequest['expiresAt'] = self::getExpiresAt($eRequest['readyAt']);

		Request::model()
			->select(['size', 'readyAt'])
			->whereReadyAt(NULL)
			->update($eRequest);

		if($email !== NULL) {

			\main\MailLib::getInstance()
				->setStructure($eStructure)
				->setTo($email)
				->setContent(...RequestUi::getReadyMail($eStructure, $eRequest))
				->send();

		}

	}

	// Le demandeur seul, jamais l'adresse de la structure ni les autres administrateurs : l'archive ne se
	// télécharge que sous son compte
	public static function getRecipient(\user\User $eUser): ?string {

		$eUser->expects(['email']);

		return $eUser['email'];

	}

	/**
	 * Écrit l'archive dans un dossier d'essai, puis la pose sous son nom par un `rename()` dans le même dossier :
	 * un téléchargement ne lit jamais un fichier à moitié écrit. Le dossier d'essai s'efface en sortant, sur
	 * succès comme sur échec. Rend la taille du fichier.
	 */
	public static function build(\structure\Structure $eStructure, \user\User $eUser, string $file): int {

		$directory = dirname($file);
		self::makeDirectory($directory);

		$work = $directory.'/'.basename($file, '.tar.gz').'-'.getmypid().'-'.uniqid().self::PART;
		self::makeDirectory($work);

		try {

			$files = [
				'commune.sql' => $work.'/commune.sql',
				'structure.sql' => $work.'/structure.sql',
				'LISEZMOI.txt' => $work.'/LISEZMOI.txt',
			];

			$writer = new SqlLib($files['commune.sql'], $files['structure.sql']);

			try {

				$head = ExportLib::exportPortability(
					$eStructure,
					$eUser,
					fn(array $head) => $writer->begin($head, $eStructure),
					fn(string $part) => $writer->send($part)
				);

				$writer->end();

			} finally {
				$writer->close();
			}

			self::writeFile($files['LISEZMOI.txt'], RequestUi::getReadme($eStructure, $head, \Clock::datetime()));

			$archive = $work.'/archive.tar.gz';

			TarLib::write($archive, $files);

			chmod($archive, 0640);

			if(rename($archive, $file) === FALSE) {
				throw new \Exception('The archive of structure #'.$eStructure['id'].' cannot be moved in place');
			}

			clearstatcache(TRUE, $file);

			return filesize($file);

		} finally {
			self::deleteDirectory($work);
		}

	}

	/**
	 * La demande prête de la structure ouverte, dont le fichier est sur le disque, ou une demande vide. Le droit
	 * sur la structure se juge avant, par la page.
	 */
	public static function getReady(\structure\Structure $eStructure, int $id): Request {

		if(PortabilitySetting::isOpen($eStructure) === FALSE) {
			return new Request();
		}

		$eRequest = new Request([
			'id' => $id,
			'structure' => $eStructure,
		]);

		self::fillStatus($eRequest);

		if(
			$eRequest['status'] !== Request::READY or
			$eRequest['structure']->is($eStructure) === FALSE or
			is_file(self::getFile($eRequest)) === FALSE
		) {
			return new Request();
		}

		return $eRequest;

	}

	public static function getFile(Request $eRequest): string {

		$eRequest->expects(['id', 'structure']);

		return PortabilitySetting::getDirectory().'/'.(int)$eRequest['structure']['id'].'/'.(int)$eRequest['id'].'.tar.gz';

	}

	public static function deleteFile(Request $eRequest): void {

		$file = self::getFile($eRequest);

		if(is_file($file)) {
			unlink($file);
		}

	}

	public static function delete(Request $e): void {

		$e->expects(['id', 'structure']);

		self::deleteFile($e);

		\user\MailCodeLib::deleteByReference(\user\MailCode::PORTABILITY, $e['id']);

		parent::delete($e);

	}

	/**
	 * Envoie au compte le code qui ouvre le téléchargement de cette archive (`\user\MailCodeLib`). La ligne de la
	 * demande se verrouille après celle du compte, dans la transaction du code : une nouvelle demande lancée en même
	 * temps (`request()`) attend l'envoi, puis ferme le code qu'il vient d'ouvrir.
	 */
	public static function sendCode(Request $eRequest, \user\User $eUser): \user\MailCode {

		$eRequest->expects(['id', 'structure' => ['name']]);

		return \user\MailCodeLib::open(
			$eUser,
			\user\MailCode::PORTABILITY,
			$eRequest['id'],
			fn(): bool => Request::model()
				->select('id')
				->whereId($eRequest)
				->option('for-update')
				->get()
				->notEmpty(),
			fn(string $code): array => CodeUi::getMail($eRequest, $code)
		);

	}

	/**
	 * Le code que la session attend pour télécharger cette archive, s'il court encore.
	 */
	public static function getPendingCode(Request $eRequest, \user\User $eUser): \user\MailCode {

		$eRequest->expects(['id']);

		return \user\MailCodeLib::getPending($eUser, \user\MailCode::PORTABILITY, $eRequest['id']);

	}

	/**
	 * La purge de la nuit. Elle ne lit pas le drapeau : une archive écrite pendant qu'il était ouvert s'efface
	 * aussi après sa fermeture. Elle efface les archives échues, les demandes restées sans archive au-delà du même
	 * délai, et les dossiers d'essai qu'un processus a laissés derrière lui au-delà du temps qu'une tâche peut
	 * durer. Rend le nombre de demandes et de dossiers effacés.
	 *
	 * @return array{requests: int, directories: int}
	 */
	public static function purge(): array {

		$expiredAt = self::getExpiredAt();

		$cRequest = Request::model()
			->select('id', 'structure')
			// Une archive prête échoit après sa date de fin, une demande restée sans archive après sa date de demande
			->where(new \Sql('IFNULL(m1.readyAt, m1.createdAt)'), '<=', $expiredAt)
			->getCollection();

		foreach($cRequest as $eRequest) {

			self::delete($eRequest);

		}

		return [
			'requests' => $cRequest->count(),
			'directories' => self::purgeDirectories(),
		];

	}

	private static function purgeDirectories(): int {

		$root = PortabilitySetting::getDirectory();

		if(is_dir($root) === FALSE) {
			return 0;
		}

		$limit = \Clock::timestamp() - 2 * \queue\QueueLib::EXPIRE;
		$purged = 0;

		foreach(glob($root.'/*/*'.self::PART, GLOB_ONLYDIR) as $work) {

			if(filemtime($work) < $limit) {
				self::deleteDirectory($work);
				$purged++;
			}

		}

		return $purged;

	}

	// 0750 et non le masque du processus : seul le compte de la tâche écrit, et le groupe du serveur web lit
	private static function makeDirectory(string $directory): void {

		if(is_dir($directory) === FALSE and mkdir($directory, 0750, TRUE) === FALSE and is_dir($directory) === FALSE) {
			throw new \Exception('The directory '.$directory.' cannot be created');
		}

		chmod($directory, 0750);

	}

	private static function writeFile(string $file, string $content): void {

		if(file_put_contents($file, $content) === FALSE) {
			throw new \Exception('The file '.$file.' cannot be written');
		}

		chmod($file, 0640);

	}

	// Le dossier d'un essai n'a que des fichiers, aucun sous-dossier
	private static function deleteDirectory(string $directory): void {

		if(is_dir($directory) === FALSE) {
			return;
		}

		foreach(glob($directory.'/{,.}[!.]*', GLOB_BRACE) as $file) {
			unlink($file);
		}

		rmdir($directory);

	}

}
?>
