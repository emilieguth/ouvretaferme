<?php
namespace learning;

/**
 * Les documents de fin de formation d'une date que VIVEA finance (lot G194) : l'équipe dépose le PDF des
 * certificats de réalisation reçu de VIVEA et, si elle en a un, le lien du replay, et chaque présent
 * reçoit un e-mail avec sa seule page en pièce jointe et le replay. Sans replay, une place sans page ne
 * reçoit rien.
 *
 * Le PDF de VIVEA s'ouvre sur un récapitulatif (« Stagiaires présents : », un nom par ligne), puis porte
 * une page par stagiaire (« Madame|Monsieur NOM PRÉNOM a réalisé … »). Au dépôt, la page 1 se lit comme
 * un contrôle : elle nomme les mêmes stagiaires que les pages qui suivent, sinon le fichier est refusé.
 * Chaque page suivante devient une ligne, avec son fichier découpé et le nom qu'elle porte.
 *
 * Une page va à une place par le nom (`fillPages()`), comparé dans les deux ordres au nom et au prénom
 * de la place, sans casse, accents, espaces ni traits d'union. Elle ne part seule que si son nom ne
 * désigne qu'une place et que cette place n'a que cette page ; sinon l'équipe choisit, et l'envoi
 * attend ce choix. Une page ne part donc jamais chez une place qu'elle ne nomme pas sans que l'équipe
 * l'ait choisie.
 *
 * Ce qui se garde : la page de chaque place servie, `DateCertificate::KEEP_YEARS` ans après la date. Le
 * PDF entier et les pages que personne ne réclame s'effacent à l'envoi, ou `DateCertificate::FILE_DAYS`
 * jours après le dépôt (`purge()`).
 */
class DateCertificateLib extends DateCertificateCrud {

	// Le choix d'une place qui part sans page (« Replay seul », ou « Sans certificat » sans replay), posté
	// à côté des identifiants de pages.
	const REPLAY = 'replay';

	public static function getByDate(Date $eDate): \Collection {

		return DateCertificate::model()
			->select(DateCertificate::getSelection())
			->whereDate($eDate)
			->sort(['page' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Le fichier d'une page ou du PDF déposé, lu dans le stockage privé.
	 */
	public static function getContent(string $hash): ?string {

		$path = \storage\DriverLib::directory().'/'.new \media\LearningDateCertificateUi()->getBasenameByHash($hash);

		if(is_file($path) === FALSE) {
			return NULL;
		}

		return file_get_contents($path);

	}

	/**
	 * Ce que la liste des inscrits d'une date dit du mail de clôture, sur ses places déjà chargées :
	 * `closingMailed` et `closingMailedAt`, les places servies et le dernier envoi, et sur chaque place
	 * la page qu'elle a reçue (`eDateCertificate`, vide sans page). Le dépôt en cours se lit dans la même
	 * requête (`fillPages()`), pour que la fiche, la colonne et le panneau jugent sur les mêmes pages. S'y
	 * ajoutent, pour la fiche de la date, parmi les places que l'envoi peut atteindre
	 * (`DateEnrollment::isClosingRecipient()`) : `closingRecipients`, celles qui ont reçu quelque chose
	 * ou l'attendent du prochain envoi (`DateEnrollment::isClosingAwaited()`), et
	 * `closingRecipientsMailed`, celles qui ont reçu quelque chose et n'attendent plus rien ; puis
	 * `closingWithoutEmail`, les places pointées que l'envoi n'atteint pas faute d'adresse, et
	 * `closingPagesMissing`, celles dont la page manque au PDF déposé
	 * (`DateEnrollment::isClosingPageMissing()`, la règle de la colonne et du panneau). Une place
	 * servie du replay seul qu'un second PDF nomme attend sa page. Une place servie puis dépointée
	 * compte dans `closingMailed`, pas dans `closingRecipientsMailed`.
	 *
	 * `$cDateEnrollment` porte toutes les places de la date (`DateEnrollmentLib::getByDate()`) : une page
	 * se donne à une place parce que son nom ne désigne qu'elle parmi les places confirmées, et sur une
	 * partie de la liste, elle partirait chez un homonyme.
	 */
	public static function fillMailed(Date $eDate, \Collection $cDateEnrollment): void {

		$cDateCertificateAll = $eDate->acceptClosing()
			? DateCertificate::model()
				->select(DateCertificateElement::getSelection())
				->whereDate($eDate)
				->sort(['page' => SORT_ASC, 'id' => SORT_ASC])
				->getCollection(index: 'id')
			: new \Collection();

		$cDateCertificateSent = $cDateCertificateAll->find(fn(DateCertificate $e) => $e['mailedAt'] !== NULL, indexByKey: 'dateEnrollment');

		foreach($cDateEnrollment as $eDateEnrollment) {
			$eDateEnrollment['eDateCertificate'] = $cDateCertificateSent->offsetExists($eDateEnrollment['id']) ? $cDateCertificateSent[$eDateEnrollment['id']] : new DateCertificate();
			$eDateEnrollment['eDateCertificateFound'] = new DateCertificate();
			$eDateEnrollment['closingState'] = NULL;
			$eDateEnrollment['closingRequired'] = FALSE;
		}

		if($eDate->acceptClosing()) {
			self::fillPages($eDate, $cDateEnrollment, $cDateCertificateAll->find(fn(DateCertificate $e) => $e['mailedAt'] === NULL));
		} else {
			$eDate['cDateCertificate'] = new \Collection();
		}

		$cDateEnrollmentMailed = $cDateEnrollment->find(fn(DateEnrollment $e) => $e['closingMailedAt'] !== NULL);

		$eDate['closingMailed'] = $cDateEnrollmentMailed->count();
		$eDate['closingMailedAt'] = $cDateEnrollmentMailed->empty() ? NULL : max($cDateEnrollmentMailed->getColumn('closingMailedAt'));

		$cDateEnrollmentAttended = $cDateEnrollment->find(fn(DateEnrollment $e) => $e['status'] === DateEnrollment::CONFIRMED and $e->isAttended());

		$cDateEnrollmentRecipient = $cDateEnrollmentAttended->find(fn(DateEnrollment $e) => $e->isClosingRecipient());

		$eDate['closingRecipients'] = $cDateEnrollmentRecipient->find(fn(DateEnrollment $e) => $e['closingMailedAt'] !== NULL or $e->isClosingAwaited($eDate))->count();
		$eDate['closingRecipientsMailed'] = $cDateEnrollmentRecipient->find(fn(DateEnrollment $e) => $e['closingMailedAt'] !== NULL and $e->isClosingAwaited($eDate) === FALSE)->count();
		$eDate['closingWithoutEmail'] = $cDateEnrollmentAttended->count() - $cDateEnrollmentRecipient->count();
		$eDate['closingPagesMissing'] = $cDateEnrollmentRecipient->find(fn(DateEnrollment $e) => $e->isClosingPageMissing($eDate))->count();

	}

	/**
	 * Ce que le panneau du mail de clôture montre et que l'envoi juge, posé sur la date :
	 * - `cDateCertificate`, les pages du dépôt en cours, celles qui ne sont pas parties ;
	 * - `cDateCertificateFree`, celles dont le nom ne désigne aucune place confirmée ;
	 * - `cDateCertificateUnclaimed`, celles qui ne nomment que des places que l'envoi ne sert pas, avec
	 *   la raison dans `closingReason` : `served` quand l'une a déjà reçu son certificat, sinon `absent`
	 *   quand l'une est absente au pointage, sinon `email`, faute d'adresse ;
	 * - `cDateEnrollmentClosing`, les places à servir : présentes, avec une adresse, sans certificat reçu.
	 *
	 * Sur chaque place à servir :
	 * - `closingState` : `found`, une page à elle seule ; `homonym`, une page qui nomme aussi une autre
	 *   place, ou plusieurs pages à son nom ; `missing`, une place finançable que rien ne nomme ;
	 *   `none`, une place non finançable que rien ne nomme ;
	 * - `eDateCertificateFound`, la page `found` ;
	 * - `cDateCertificateChoice`, les pages entre lesquelles l'équipe choisit : celles à son nom pour
	 *   `homonym`, les pages libres sinon ;
	 * - `closingRequired` : l'envoi attend un choix, faute de quoi la page irait au hasard ou une place
	 *   finançable partirait sans certificat alors qu'une page reste libre.
	 *
	 * `fillMailed()` l'appelle, avec les pages du dépôt en cours.
	 */
	protected static function fillPages(Date $eDate, \Collection $cDateEnrollment, \Collection $cDateCertificate): void {

		// Les noms se comparent sur toutes les places confirmées, et non sur les seules places à servir : une
		// place que VIVEA certifie et que l'envoi ne sert pas (servie, sans adresse, laissée absente au
		// pointage) garde sa page, qui ne doit partir chez aucun homonyme.
		// Sans copie : l'état posé sur chaque place à servir se lit aussi sur la liste de la page (`isClosingAwaited()`).
		$cDateEnrollmentConfirmed = $cDateEnrollment->find(fn(DateEnrollment $e) => $e['status'] === DateEnrollment::CONFIRMED, clone: FALSE);
		$cDateEnrollmentClosing = $cDateEnrollmentConfirmed->find(fn(DateEnrollment $e) => $e->isClosingRecipient() and $e['eDateCertificate']->empty(), clone: FALSE);

		$keys = [];

		foreach($cDateEnrollmentConfirmed as $eDateEnrollment) {
			$keys[$eDateEnrollment['id']] = self::getKeys($eDateEnrollment);
		}

		// Les places que chaque page nomme, et les pages qui nomment chaque place à servir.
		$enrollmentsByPage = [];
		$pagesByEnrollment = array_fill_keys($cDateEnrollmentClosing->getIds(), []);

		foreach($cDateCertificate as $eDateCertificate) {

			$key = toFqn($eDateCertificate['name']);

			$enrollmentsByPage[$eDateCertificate['id']] = array_keys(array_filter($keys, fn(array $keysEnrollment) => in_array($key, $keysEnrollment, TRUE)));

			foreach($enrollmentsByPage[$eDateCertificate['id']] as $enrollmentId) {
				if(array_key_exists($enrollmentId, $pagesByEnrollment)) {
					$pagesByEnrollment[$enrollmentId][] = $eDateCertificate['id'];
				}
			}

		}

		$cDateCertificateFree = $cDateCertificate->find(fn(DateCertificate $e) => $enrollmentsByPage[$e['id']] === []);

		// Une page qui ne nomme que des places que l'envoi ne sert pas ne part chez personne, et l'envoi
		// l'efface : l'écran la nomme avant, avec la raison.
		$cDateCertificateUnclaimed = $cDateCertificate->find(fn(DateCertificate $e) => (
			$enrollmentsByPage[$e['id']] !== [] and
			array_intersect($enrollmentsByPage[$e['id']], array_keys($pagesByEnrollment)) === []
		));

		$served = $cDateEnrollmentConfirmed->find(fn(DateEnrollment $e) => $e['eDateCertificate']->notEmpty())->getIds();

		$absent = $cDateEnrollmentConfirmed->find(fn(DateEnrollment $e) => $e->isAttended() === FALSE)->getIds();

		foreach($cDateCertificateUnclaimed as $eDateCertificate) {

			$named = $enrollmentsByPage[$eDateCertificate['id']];

			if(array_intersect($named, $served) !== []) {
				$eDateCertificate['closingReason'] = 'served';
			} else if(array_intersect($named, $absent) !== []) {
				$eDateCertificate['closingReason'] = 'absent';
			} else {
				$eDateCertificate['closingReason'] = 'email';
			}

		}

		foreach($cDateEnrollmentClosing as $eDateEnrollment) {

			$pages = $pagesByEnrollment[$eDateEnrollment['id']];

			$eDateEnrollment['eDateCertificateFound'] = new DateCertificate();

			if($pages === []) {

				$eDateEnrollment['closingState'] = ($eDateEnrollment['vivea'] === DateEnrollment::FARMER) ? 'missing' : 'none';
				$eDateEnrollment['cDateCertificateChoice'] = $cDateCertificateFree;
				$eDateEnrollment['closingRequired'] = (
					$eDateEnrollment['closingState'] === 'missing' and
					$cDateCertificateFree->notEmpty()
				);

			} else if(
				count($pages) === 1 and
				count($enrollmentsByPage[$pages[0]]) === 1
			) {

				$eDateEnrollment['closingState'] = 'found';
				$eDateEnrollment['eDateCertificateFound'] = $cDateCertificate[$pages[0]];
				$eDateEnrollment['cDateCertificateChoice'] = new \Collection();
				$eDateEnrollment['closingRequired'] = FALSE;

			} else {

				$eDateEnrollment['closingState'] = 'homonym';
				$eDateEnrollment['cDateCertificateChoice'] = $cDateCertificate->find(fn(DateCertificate $e) => in_array($e['id'], $pages, TRUE));
				$eDateEnrollment['closingRequired'] = TRUE;

			}

		}

		$eDate['cDateCertificate'] = $cDateCertificate;
		$eDate['cDateCertificateFree'] = $cDateCertificateFree;
		$eDate['cDateCertificateUnclaimed'] = $cDateCertificateUnclaimed;
		$eDate['cDateEnrollmentClosing'] = $cDateEnrollmentClosing;

	}

	/**
	 * L'e-mail que le panneau montre : celui d'une place retrouvée, avec son certificat, ou celui du
	 * replay seul tant qu'aucune page n'est retrouvée. Il porte le replay de la date, et rien sans lui :
	 * sans replay ni page retrouvée, aucun e-mail ne partirait. `fillMailed()` est posé sur la date.
	 */
	public static function getPreviewMail(Date $eDate): array {

		$eDate->expects(['replayUrl', 'cDateEnrollmentClosing']);

		$cDateEnrollment = $eDate['cDateEnrollmentClosing'];

		$eDateEnrollment = $cDateEnrollment->find(fn(DateEnrollment $e) => $e['closingState'] === 'found')->first() ?? (($eDate['replayUrl'] === NULL) ? NULL : $cDateEnrollment->first());

		if($eDateEnrollment === NULL) {
			return [];
		}

		$eDateEnrollmentPreview = clone $eDateEnrollment;
		$eDateEnrollmentPreview['date'] = clone $eDate;
		$eDateEnrollmentPreview['eDateCertificate'] = $eDateEnrollment['eDateCertificateFound'];

		return DateEnrollmentLib::getPreviewMail(new \Collection([$eDateEnrollmentPreview]), 'closingMailed');

	}

	/**
	 * Le nom de la place dans les deux ordres, VIVEA écrivant le nom puis le prénom sans les séparer.
	 *
	 * @return string[]
	 */
	public static function getKeys(DateEnrollment $eDateEnrollment): array {

		$lastName = $eDateEnrollment->getLastName();
		$firstName = $eDateEnrollment->getFirstName();

		if($firstName === NULL) {
			return [toFqn($lastName)];
		}

		return array_values(array_unique([
			toFqn($lastName.' '.$firstName),
			toFqn($firstName.' '.$lastName),
		]));

	}

	/**
	 * Le nom qu'une page de certificat porte, ou NULL quand elle n'en porte pas.
	 */
	public static function readName(string $text): ?string {

		$text = preg_replace('/\s+/u', ' ', $text);

		if(preg_match('/\b(?:Madame|Monsieur)\s+(.+?)\s+a\s+r[ée]alis[ée]/iu', $text, $match) !== 1) {
			return NULL;
		}

		return trim($match[1]);

	}

	/**
	 * Les noms que le récapitulatif de la page 1 donne sous « Stagiaires présents : », chacun suivi de sa
	 * durée entre parenthèses, ou NULL quand la page n'est pas un récapitulatif de VIVEA. VIVEA pose un
	 * renvoi de note en exposant après chaque durée, que Ghostscript écrit tantôt sur la ligne du dessus,
	 * tantôt dans la parenthèse (« (2h00   1) ») : des chiffres peuvent suivre la durée.
	 *
	 * @return string[]|null
	 */
	public static function readRecap(string $text): ?array {

		$position = preg_match('/Stagiaires\s+pr[ée]sents\s*:/iu', $text, $match, PREG_OFFSET_CAPTURE);

		if($position !== 1) {
			return NULL;
		}

		$list = substr($text, $match[0][1] + strlen($match[0][0]));

		preg_match_all('/([^\r\n()]+?)\s*\(\s*\d{1,3}\s*h\s*\d{0,2}[\s\d]*\)/u', $list, $names);

		return array_map(fn(string $name) => trim($name), $names[1]);

	}

	/**
	 * Ce que le panneau dit du PDF déposé avant l'envoi, posé sur la date dans `closingRecap` : le nombre de
	 * stagiaires que le récapitulatif de la page 1 nomme (`recap`, NULL quand la page 1 n'en est pas un),
	 * le nombre de pages qui portent un nom (`pages`), si les deux listes nomment les mêmes personnes
	 * autant de fois (`same`), et les pages où aucun nom ne se lit (`unread`). Le fichier se relit par la
	 * seule passe du texte de Ghostscript, sans découpe.
	 */
	public static function fillRecap(Date $eDate): void {

		$eDate->expects(['certificateHash']);

		$eDate['closingRecap'] = NULL;

		if($eDate['certificateHash'] === NULL) {
			return;
		}

		$content = self::getContent($eDate['certificateHash']);

		$pages = ($content === NULL) ? NULL : \media\GhostscriptLib::getPages($content, DateCertificate::PAGES_MAX, split: FALSE);

		if($pages === NULL) {
			return;
		}

		[$recap, $names] = self::read($pages);

		$eDate['closingRecap'] = [
			'recap' => ($recap === NULL) ? NULL : count($recap),
			'pages' => count(array_filter($names, fn(?string $name) => $name !== NULL)),
			'same' => ($recap !== NULL and self::isSame($recap, $names)),
			'unread' => array_keys(array_filter($names, fn(?string $name) => $name === NULL)),
		];

	}

	/**
	 * Les pages du PDF qui ne partent chez personne, posées sur la date dans `closingLeft`, dans l'ordre du
	 * PDF et indexées par leur numéro : le certificat de la page (vide pour une page sans nom), et la
	 * raison, `served`, `absent` ou `email` pour une page que seule une place que l'envoi ne sert pas
	 * réclame, `free` pour un nom qu'aucune place ne porte, `unread` pour une page sans nom.
	 * `fillMailed()` et `fillRecap()` sont posés sur la date.
	 */
	public static function fillLeft(Date $eDate): void {

		$eDate->expects(['cDateCertificateFree', 'cDateCertificateUnclaimed', 'closingRecap']);

		$left = [];

		foreach($eDate['cDateCertificateFree'] as $eDateCertificate) {
			$left[$eDateCertificate['page']] = ['eDateCertificate' => $eDateCertificate, 'reason' => 'free'];
		}

		foreach($eDate['cDateCertificateUnclaimed'] as $eDateCertificate) {
			$left[$eDateCertificate['page']] = ['eDateCertificate' => $eDateCertificate, 'reason' => $eDateCertificate['closingReason']];
		}

		foreach(($eDate['closingRecap'] === NULL) ? [] : $eDate['closingRecap']['unread'] as $page) {
			$left[$page] = ['eDateCertificate' => new DateCertificate(), 'reason' => 'unread'];
		}

		ksort($left);

		$eDate['closingLeft'] = $left;

	}

	/**
	 * Le récapitulatif de la page 1, et le nom de chaque page qui suit, indexé par son numéro dans le PDF.
	 *
	 * @return array{0: ?string[], 1: array<int, ?string>}
	 */
	private static function read(array $pages): array {

		$names = [];

		foreach(array_slice($pages, 1) as $index => $page) {
			$names[$index + 2] = self::readName($page['text']);
		}

		return [self::readRecap($pages[0]['text']), $names];

	}

	/**
	 * Le récapitulatif et les pages nomment les mêmes stagiaires, autant de fois chacun.
	 */
	private static function isSame(array $recap, array $names): bool {

		$keysRecap = array_map(fn(string $name) => toFqn($name), $recap);
		$keysPages = array_map(fn(string $name) => toFqn($name), array_values(array_filter($names, fn(?string $name) => $name !== NULL)));

		sort($keysRecap);
		sort($keysPages);

		return ($keysRecap === $keysPages);

	}

	/**
	 * Dépose le PDF des certificats de VIVEA sur la date, à la place du dépôt en cours : les pages qui ne
	 * sont pas parties et l'ancien PDF s'effacent, celles qui sont parties restent. `$name` est le nom du
	 * fichier sans son extension. Les pages font foi : chacune qui porte un nom devient un certificat, et
	 * un récapitulatif qui ne concorde pas avec elles ne retient pas le dépôt, le panneau le nomme
	 * (`fillRecap()`). Seul un PDF dont aucune page ne porte de nom est refusé.
	 */
	public static function upload(Date $eDate, string $name, string $content): void {

		$eDate->expects(['id', 'course']);

		if(strlen($content) > \media\MediaSetting::MAX_ATTACHMENT_SIZE * 1024 * 1024) {
			\Fail::log('media\\attachmentSize');
			return;
		}

		if(\media\UtilLib::detectFileType($content) !== 'pdf') {
			DateCertificate::fail('file.type');
			return;
		}

		$tooMany = FALSE;
		$pages = \media\GhostscriptLib::getPages($content, DateCertificate::PAGES_MAX, $tooMany);

		if($tooMany) {
			DateCertificate::fail('file.pages');
			return;
		}

		if($pages === NULL) {
			DateCertificate::fail('file.read');
			return;
		}

		[, $names] = self::read($pages);

		$names = array_filter($names, fn(?string $name) => $name !== NULL);

		if($names === []) {
			DateCertificate::fail('file.vivea');
			return;
		}

		$libMedia = new \media\LearningDateCertificateLib();

		DateCertificate::model()->beginTransaction();

			DateLib::lock($eDate);

			$eDateLocked = Date::model()
				->select(['id', 'course', 'certificateHash'])
				->whereId($eDate)
				->getForUpdate();

			if($eDateLocked->empty()) {
				DateCertificate::model()->commit();
				DateCertificate::fail('dateDeleted');
				return;
			}

			self::deletePending($eDateLocked, $libMedia);

			$hash = NULL;
			$libMedia->send(new DateCertificate(), $hash, $content, 'pdf');

			$eDate['certificateHash'] = $hash;
			$eDate['certificateName'] = mb_substr($name, 0, 100);
			$eDate['certificateUploadedAt'] = \Clock::datetime();

			DateLib::update($eDate, ['certificateHash', 'certificateName', 'certificateUploadedAt']);

			foreach($names as $page => $pageName) {

				$hashPage = NULL;
				$libMedia->send(new DateCertificate(), $hashPage, $pages[$page - 1]['pdf'], 'pdf');

				self::create(new DateCertificate([
					'date' => $eDate,
					'page' => $page,
					'name' => mb_substr($pageName, 0, 250),
					'hash' => $hashPage,
				]));

			}

		DateCertificate::model()->commit();

		\media\MediaLib::deleteFiles();

	}

	/**
	 * Efface le dépôt en cours d'une date : le PDF entier et les pages qui ne sont pas parties, lignes et
	 * fichiers. Appelée sous la transaction de l'appelant, qui tient le verrou de la date ; les fichiers
	 * quittent le disque après son COMMIT (`MediaLib::deleteFiles()`).
	 */
	private static function deletePending(Date $eDate, \media\LearningDateCertificateLib $libMedia): void {

		$eDate->expects(['certificateHash']);

		$cDateCertificate = DateCertificate::model()
			->select(['id', 'hash'])
			->whereDate($eDate)
			->whereMailedAt(NULL)
			->getCollection();

		foreach($cDateCertificate as $eDateCertificate) {
			$libMedia->deleteByHash($eDateCertificate['hash']);
			self::delete($eDateCertificate);
		}

		if($eDate['certificateHash'] !== NULL) {

			$libMedia->deleteByHash($eDate['certificateHash']);

			$eDate['certificateHash'] = NULL;
			$eDate['certificateName'] = NULL;
			$eDate['certificateUploadedAt'] = NULL;

			DateLib::update($eDate, ['certificateHash', 'certificateName', 'certificateUploadedAt']);

		}

	}

	/**
	 * Les certificats d'une date qui s'efface avec sa formation, envoyés ou non, et le PDF entier : leurs
	 * lignes partent avec la date, et leurs fichiers quittent le disque au COMMIT de l'appelant
	 * (`MediaLib::deleteFiles()`).
	 */
	public static function deleteByDate(Date $eDate): void {

		$libMedia = new \media\LearningDateCertificateLib();

		$cDateCertificate = DateCertificate::model()
			->select(['id', 'hash'])
			->whereDate($eDate)
			->getCollection();

		foreach($cDateCertificate as $eDateCertificate) {
			$libMedia->deleteByHash($eDateCertificate['hash']);
			self::delete($eDateCertificate);
		}

		$certificateHash = Date::model()
			->select('certificateHash')
			->whereId($eDate)
			->getValue('certificateHash');

		if($certificateHash !== NULL) {
			$libMedia->deleteByHash($certificateHash);
		}

	}

	/**
	 * Le choix de l'équipe pour chaque place à servir, lu dans `$choices` (identifiant de place vers
	 * `REPLAY` ou identifiant de page) sur ce que `fillMailed()` a posé : la page trouvée seule, ou un
	 * choix parmi celles que la place propose. Une place qui attend un choix sans en avoir reçu, une page
	 * qui n'est pas dans ses propositions ou qui part chez deux places, refusent l'envoi entier.
	 *
	 * @return array<int, DateCertificate> la page de chaque place à servir, vide pour une place sans page
	 */
	public static function getAssignments(Date $eDate, array $choices): ?array {

		$eDate->expects(['cDateEnrollmentClosing']);

		$assignments = [];
		$pages = [];

		foreach($eDate['cDateEnrollmentClosing'] as $eDateEnrollment) {

			if($eDateEnrollment['closingState'] === 'found') {
				$eDateCertificate = $eDateEnrollment['eDateCertificateFound'];
			} else {

				$choice = (string)($choices[$eDateEnrollment['id']] ?? '');

				if($choice === '') {

					if($eDateEnrollment['closingRequired']) {
						DateCertificate::fail('choiceMissing');
						return NULL;
					}

					$eDateCertificate = new DateCertificate();

				} else if($choice === self::REPLAY) {
					$eDateCertificate = new DateCertificate();
				} else if(
					ctype_digit($choice) and
					$eDateEnrollment['cDateCertificateChoice']->offsetExists((int)$choice)
				) {
					$eDateCertificate = $eDateEnrollment['cDateCertificateChoice'][(int)$choice];
				} else {
					DateCertificate::fail('choiceWrong');
					return NULL;
				}

			}

			if($eDateCertificate->notEmpty()) {

				if(in_array($eDateCertificate['id'], $pages, TRUE)) {
					DateCertificate::fail('choiceTwice');
					return NULL;
				}

				$pages[] = $eDateCertificate['id'];

			}

			$assignments[$eDateEnrollment['id']] = $eDateCertificate;

		}

		return $assignments;

	}

	/**
	 * Envoie les documents de fin de formation de la date, dans la forme de
	 * `DateEnrollmentLib::sendAttestations()` : une transaction par place, la trace posée dans la
	 * condition de l'écriture, et l'e-mail ne part que si la ligne a été écrite. Une place avec une page
	 * la reçoit en pièce jointe, une place sans page reçoit le replay seul, une fois : une place qui l'a
	 * déjà reçu n'en reçoit pas un second sans page neuve. Sans replay, une place sans page ne reçoit
	 * rien et sa trace reste vide, pour qu'un replay saisi ensuite lui parte, sans PDF
	 * (`Date::acceptClosingSend()`). Puis le dépôt s'efface, PDF
	 * entier et pages que personne n'a réclamées. `fillMailed()` est posé sur la date, qui porte le
	 * replay enregistré. Rend le nombre d'e-mails partis.
	 */
	public static function send(Date $eDate, array $assignments): int {

		$eDate->expects(['replayUrl', 'certificateHash', 'cDateEnrollmentClosing']);

		$sent = 0;

		$cDateEnrollmentSent = $eDate['cDateEnrollmentClosing']->find(fn(DateEnrollment $e) => (
			$assignments[$e['id']]->notEmpty() or
			$e->isReplayAwaited($eDate)
		));

		foreach($cDateEnrollmentSent as $eDateEnrollment) {

			$eDateCertificate = $assignments[$eDateEnrollment['id']];

			$eDateEnrollment['date'] = $eDate;
			$eDateEnrollment['eDateCertificate'] = $eDateCertificate;
			$eDateEnrollment['closingMailedAt'] = new \Sql('NOW()');

			DateCertificate::model()->beginTransaction();

				// Les gardes se relisent sous verrou, avant toute écriture, comme pour l'attestation : la place
				// reste confirmée et pointée, le replay seul ne part qu'une fois, et la page n'est pas partie
				// entre la lecture du panneau et l'envoi.
				$accepted = (
					DateEnrollment::model()
						->whereId($eDateEnrollment)
						->whereStatus(DateEnrollment::CONFIRMED)
						->where('attendedAt IS NOT NULL')
						->whereClosingMailedAt(NULL, if: $eDateCertificate->empty())
						->option('for-update')
						->count() > 0 and
					(
						$eDateCertificate->empty() or
						DateCertificate::model()
							->whereId($eDateCertificate)
							->whereMailedAt(NULL)
							->option('for-update')
							->count() > 0
					)
				);

				if($accepted === FALSE) {
					DateCertificate::model()->commit();
					continue;
				}

				if($eDateCertificate->notEmpty()) {

					$eDateCertificate['dateEnrollment'] = $eDateEnrollment;
					$eDateCertificate['mailedAt'] = new \Sql('NOW()');

					self::update($eDateCertificate, ['dateEnrollment', 'mailedAt']);

				}

				DateEnrollmentLib::update($eDateEnrollment, ['closingMailedAt']);

				DateEnrollmentLib::send(DateEnrollmentLib::getMails($eDateEnrollment, 'closingMailed'));

			DateCertificate::model()->commit();

			$sent++;

		}

		$libMedia = new \media\LearningDateCertificateLib();

		DateCertificate::model()->beginTransaction();

			DateLib::lock($eDate);

			$eDateLocked = Date::model()
				->select(['id', 'course', 'certificateHash'])
				->whereId($eDate)
				->getForUpdate();

			// Un dépôt posé pendant l'envoi a remplacé celui que l'équipe a vu : il attend son propre envoi.
			if(
				$eDateLocked->notEmpty() and
				$eDateLocked['certificateHash'] === $eDate['certificateHash']
			) {
				self::deletePending($eDateLocked, $libMedia);
			}

		DateCertificate::model()->commit();

		\media\MediaLib::deleteFiles();

		return $sent;

	}

	/**
	 * La page qu'a reçue la place, vide quand l'e-mail lui est parti sans page.
	 */
	public static function getMailed(DateEnrollment $eDateEnrollment): DateCertificate {

		$eDateEnrollment->expects(['id', 'date']);

		return DateCertificate::model()
			->select(DateCertificate::getSelection())
			->whereDate($eDateEnrollment['date'])
			->whereDateEnrollment($eDateEnrollment)
			->whereMailedAt('!=', NULL)
			->get();

	}

	/**
	 * Renvoie le mail de clôture à une place qui l'a reçu, avec sa page si elle en a une
	 * (`eDateCertificate`, posée par `getMailed()`).
	 */
	public static function resend(DateEnrollment $eDateEnrollment): void {

		$eDateEnrollment->expects(['id', 'date', 'eDateCertificate']);

		$eDateEnrollment['closingMailedAt'] = new \Sql('NOW()');

		DateEnrollment::model()->beginTransaction();

			DateEnrollmentLib::update($eDateEnrollment, ['closingMailedAt']);

			DateEnrollmentLib::send(DateEnrollmentLib::getMails($eDateEnrollment, 'closingMailed'));

		DateEnrollment::model()->commit();

	}

	/**
	 * La passe de nuit : le dépôt en cours de chaque date, PDF entier et pages qui ne sont pas parties,
	 * `DateCertificate::FILE_DAYS` jours après le dépôt, puis les pages parties
	 * `DateCertificate::KEEP_YEARS` ans après la fin de leur date, et les répertoires que gs a laissés. Rend
	 * le nombre de dates et de pages effacées.
	 */
	public static function purge(): int {

		$libMedia = new \media\LearningDateCertificateLib();

		\media\GhostscriptLib::deleteAbandoned();

		$purged = 0;

		$uploadedBefore = date('Y-m-d H:i:s', \Clock::shift('-'.DateCertificate::FILE_DAYS.' DAY'));

		$cDate = Date::model()
			->select(['id', 'course'])
			->whereCertificateUploadedAt('<', $uploadedBefore)
			->getCollection();

		foreach($cDate as $eDate) {

			DateCertificate::model()->beginTransaction();

				DateLib::lock($eDate);

				// Le dépôt se relit sous le verrou : un dépôt neuf posé depuis la lecture de la liste n'a pas
				// l'âge de la purge.
				$eDateLocked = Date::model()
					->select(['id', 'course', 'certificateHash'])
					->whereId($eDate)
					->whereCertificateUploadedAt('<', $uploadedBefore)
					->getForUpdate();

				if($eDateLocked->empty()) {
					DateCertificate::model()->commit();
					continue;
				}

				self::deletePending($eDateLocked, $libMedia);

			DateCertificate::model()->commit();

			\media\MediaLib::deleteFiles();

			$purged++;

		}

		$cDateCertificate = DateCertificate::model()
			->select(['id', 'hash'])
			->whereMailedAt('!=', NULL)
			->whereDate('IN', new DateModel()
				->select('id')
				->whereEndAt('<', date('Y-m-d H:i:s', \Clock::shift('-'.DateCertificate::KEEP_YEARS.' YEAR')))
				->getSql())
			->getCollection();

		foreach($cDateCertificate as $eDateCertificate) {

			DateCertificate::model()->beginTransaction();

				$libMedia->deleteByHash($eDateCertificate['hash']);
				self::delete($eDateCertificate);

			DateCertificate::model()->commit();

			\media\MediaLib::deleteFiles();

			$purged++;

		}

		return $purged;

	}

}
?>
