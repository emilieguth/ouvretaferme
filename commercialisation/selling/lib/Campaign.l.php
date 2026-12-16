<?php
namespace selling;

class CampaignLib extends CampaignCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {

		return ['scheduledAt', 'subject', 'content', 'attachment', 'to'];

	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {

		return ['scheduledAt', 'subject', 'content', 'attachment', 'to'];

	}

	/**
	 * Le contenu de toutes les campagnes, de toutes les structures, pour le seul nettoyage des médias, qui garde
	 * les images qu'elles citent. Elle ne borne rien à une structure, donc une page qui l'appellerait montrerait
	 * les campagnes de toutes les structures.
	 */
	public static function getContents(): array {

		return Campaign::model()->getColumn('content');

	}

	/**
	 * Une campagne garde sa source quand son groupe de clients est supprimé, mais plus le groupe : ses
	 * destinataires sont figés dans `to` depuis sa création, donc rien de son envoi ne lit le groupe.
	 * Écriture de masse, d'où le tableau de valeurs : un groupe peut porter des centaines de campagnes.
	 */
	public static function detachGroup(CustomerGroup $eCustomerGroup): void {

		$eCustomerGroup->expects(['id', 'structure']);

		Campaign::model()
			->whereStructure($eCustomerGroup['structure'])
			->whereSourceGroup($eCustomerGroup)
			->update(['sourceGroup' => NULL]);

	}

	public static function create(Campaign $e): void {

		$e['scheduled'] = count($e['to']);

		// La campagne d'une ouverture de boutique s'écrit sans formulaire, donc sans pièce jointe
		$e->add(['attachment' => new \mail\Attachment()]);

		self::prepareAttachment($e, create: TRUE);

		parent::create($e);

	}

	public static function update(Campaign $e, array $properties): void {

		if(in_array('to', $properties)) {

			$e['scheduled'] = count($e['to']);
			$properties[] = 'scheduled';

		}

		if(in_array('attachment', $properties)) {

			self::prepareAttachment($e, create: FALSE);
			$properties[] = 'attachmentName';

		}

		parent::update($e, $properties);

	}

	/**
	 * Pose le nom du fichier, qui reste lisible quand `AttachmentLib::clean()` a supprimé la pièce
	 * après l'envoi. Une pièce déjà citée par une autre campagne, celle que reprend une copie, est
	 * dupliquée : chaque campagne a la sienne, qui se nettoie après son propre envoi.
	 */
	private static function prepareAttachment(Campaign $e, bool $create): void {

		if($e['attachment']->empty()) {
			$e['attachmentName'] = NULL;
			return;
		}

		$mCampaign = Campaign::model()->whereAttachment($e['attachment']);

		// Une campagne qu'on crée n'a pas encore d'id : toute autre qui cite la pièce la partage
		if($create === FALSE) {
			$mCampaign->whereId('!=', $e['id']);
		}

		$shared = $mCampaign->exists();

		if($shared) {
			$e['attachment'] = \mail\AttachmentLib::duplicate($e['attachment']);
		}

		$e['attachmentName'] = \mail\AttachmentLib::getById($e['attachment']['id'], ['name'])['name'];

	}

	/**
	 * Le nom et le poids de la pièce, que montrent le formulaire et la page d'une campagne programmée.
	 */
	public static function fillAttachment(Campaign $e): void {

		if($e['attachment']->notEmpty()) {
			$e['attachment'] = \mail\AttachmentLib::getById($e['attachment']['id']);
		}

	}

	/**
	 * Le fichier téléversé pour une campagne, avant qu'elle soit enregistrée : `$file` est l'entrée de
	 * `$_FILES`. Le poids se lit avant le contenu, et le type sur le contenu, jamais celui que déclare
	 * le navigateur.
	 */
	public static function createAttachment(\structure\Structure $eStructure, array $file): \mail\Attachment {

		// PHP ne dit pas le poids d'un fichier qu'il a refusé (`size` vaut 0) : la requête, qui le porte
		// presque seul, en donne la mesure.
		if(in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], TRUE)) {
			Campaign::fail('attachment.size', ['name' => $file['name'], 'size' => (int)$_SERVER['CONTENT_LENGTH']]);
			return new \mail\Attachment();
		}

		if(
			$file['error'] !== UPLOAD_ERR_OK or
			is_uploaded_file($file['tmp_name']) === FALSE
		) {
			Campaign::fail('attachment.check');
			return new \mail\Attachment();
		}

		$size = filesize($file['tmp_name']);

		if($size > SellingSetting::CAMPAIGN_ATTACHMENT_SIZE * 1024 * 1024) {
			Campaign::fail('attachment.size', ['name' => $file['name'], 'size' => $size]);
			return new \mail\Attachment();
		}

		$type = new \finfo(FILEINFO_MIME_TYPE)->file($file['tmp_name']);

		if(in_array($type, SellingSetting::CAMPAIGN_ATTACHMENT_TYPES, TRUE) === FALSE) {
			Campaign::fail('attachment.type');
			return new \mail\Attachment();
		}

		$eAttachment = new \mail\Attachment([
			'structure' => $eStructure,
			'upload' => TRUE
		]);

		$properties = \mail\AttachmentLib::getPropertiesCreate();
		// Le formulaire de la campagne n'a qu'un champ pour la pièce : un refus de son nom y sort aussi
		$l = new \PropertyList('create')->setWrapper(fn() => 'attachment');

		$eAttachment->build($properties, [
			'name' => $file['name'],
			'type' => $type,
			'content' => file_get_contents($file['tmp_name'])
		], $l);

		if($l->isBuilt($properties) === FALSE) {
			return new \mail\Attachment();
		}

		\mail\AttachmentLib::create($eAttachment);

		$eAttachment['size'] = $size;

		return $eAttachment;

	}

	/**
	 * La campagne qui citait une pièce supprimée par `AttachmentLib::clean()` n'en cite plus aucune et
	 * garde son `attachmentName`.
	 */
	public static function detachAttachment(Campaign $e): void {

		$e['attachment'] = new \mail\Attachment();

		Campaign::model()
			->select(['attachment'])
			->update($e);

	}


	public static function countByStructure(\structure\Structure $eStructure): int {

		return Campaign::model()
			->whereStructure($eStructure)
			->count();

	}

	public static function getByStructure(\structure\Structure $eStructure, ?int $page = NULL): \Collection {

		$number = ($page === NULL) ? NULL : 100;
		$position = ($page === NULL) ? NULL : $page * $number;

		return Campaign::model()
			->select(Campaign::getSelection())
			->whereStructure($eStructure)
			->sort([
				'scheduledAt' => SORT_DESC,
				'id' => SORT_DESC
			])
			->getCollection($position, $number);

	}

	public static function getLastByStructure(\structure\Structure $eStructure, ?string $source): \Collection {

		return Campaign::model()
			->select(Campaign::getSelection())
			->whereStructure($eStructure)
			->whereSource($source)
			->sort([
				'scheduledAt' => SORT_DESC,
				'id' => SORT_DESC
			])
			->getCollection(0, 5);

	}

	public static function getLastSentByStructure(\structure\Structure $eStructure, string $source, int $number): \Collection {

		return Campaign::model()
			->select(['subject', 'sentAt'])
			->whereStructure($eStructure)
			->whereSource($source)
			->whereStatus(Campaign::SENT)
			->sort([
				'sentAt' => SORT_DESC,
				'id' => SORT_DESC
			])
			->getCollection(0, $number);

	}

	/** Les adresses d'une source de l'AMAP (`Campaign::isAmapSource()`), sans doublon. */
	public static function getAmapEmails(Campaign $eCampaign): array {
		return array_values(array_unique(\amap\CampaignLib::getEmails($eCampaign)));
	}

	/**
	 * Les sources de l'AMAP que le panneau de création propose à la structure, une campagne non
	 * enregistrée par bouton. Chacune porte sous `recipients` le nombre de contacts que la page de
	 * création lui donnera, compté par le même `getContacts()` pour que le bouton et la
	 * page disent le même nombre.
	 */
	public static function getAmapSources(\structure\Structure $eStructure): \Collection {

		$cCampaign = \amap\CampaignLib::getSources($eStructure);

		foreach($cCampaign as $eCampaign) {
			$eCampaign['recipients'] = self::getContacts($eCampaign)->count();
		}

		return $cCampaign;

	}

	/**
	 * Les contacts qu'une campagne vise d'après sa source. Une sélection d'adhérents ne garde que ceux
	 * de la famille : une adresse choisie hors des adhérents actuels de l'AMAP ne donne rien.
	 */
	public static function getContacts(Campaign $eCampaign, bool $withCustomer = FALSE): \Collection {

		$eCampaign->expects(['structure', 'source']);

		if(Campaign::isAmapSource($eCampaign['source'])) {

			$emails = self::getAmapEmails($eCampaign);

			if($eCampaign['source'] === Campaign::AMAP_SELECTION) {
				$eCampaign->expects(['selection']);
				$emails = array_values(array_intersect($emails, $eCampaign['selection']));
			}

			return ($emails === []) ? new \Collection() : \mail\ContactLib::getByEmails($eCampaign['structure'], $emails, withCustomer: $withCustomer);

		}

		$search = \mail\ContactLib::getSearch($eCampaign['structure']);
		$search->set('export', TRUE);

		switch($eCampaign['source']) {

			// Le filtre de l'export, que toutes les sources appliquent, suffit
			case Campaign::ALL :
				break;

			case Campaign::SHOP :
				$search->set('shop', $eCampaign['sourceShop']);
				break;

			case Campaign::GROUP :
				$search->set('group', $eCampaign['sourceGroup']);
				break;

			case Campaign::PERIOD :
				$search->set('period', $eCampaign['sourcePeriod']);
				break;

			case Campaign::NEWSLETTER :
				$search->set('newsletter', TRUE);
				break;

			default :
				return new \Collection();

		}

		return \mail\ContactLib::getByStructure($eCampaign['structure'], withCustomer: $withCustomer, search: $search);

	}

	/**
	 * Compte sur la campagne l'état qu'un de ses e-mails vient de prendre. `failed` compte aussi les
	 * erreurs que le fournisseur renvoie longtemps après l'envoi (`countSent()`).
	 */
	public static function updateEmailStatus(\mail\Email $eEmail): void {

		$eEmail->expects(['campaign', 'status']);

		$property = match($eEmail['status']) {
			\mail\Email::SENT => 'sent',
			\mail\Email::DELIVERED => 'delivered',
			\mail\Email::OPENED => 'opened',
			\mail\Email::ERROR_SPAM => 'spam',
			\mail\Email::ERROR_BOUNCE, \mail\Email::ERROR_BLOCKED, \mail\Email::ERROR_INVALID => 'failed',
			\mail\Email::WAITING, \mail\Email::SENDING, \mail\Email::ERROR_PROVIDER => NULL
		};

		if($property === NULL) {
			return;
		}

		Campaign::model()->update($eEmail['campaign'], [
			$property => new \Sql($property.' + 1')
		]);

	}

	/** Les destinataires enregistrés d'une campagne déjà programmée. */
	public static function getRecordedTo(Campaign $eCampaign): array {

		return Campaign::model()
			->select('to')
			->whereId($eCampaign)
			->get()['to'];

	}

	/**
	 * Les offres qui relèvent la limite d'envoi de la structure, avec leurs limites par semaine et par contact, de la
	 * plus basse à la plus haute. Une offre dont la limite n'est pas au-dessus de celle de la structure n'apporterait rien
	 * à l'écran des campagnes : une structure qui tient Pilotage, AMAP comprise, n'en a aucune.
	 *
	 * @return array<string, array{campaign: int, contact: int}>
	 */
	public static function getLimitOffers(\structure\Structure $eStructure): array {

		return \structure\StructureLib::getCampaignLimitOffers($eStructure, $eStructure->getCampaignLimit());

	}

	/**
	 * Ce que la structure a déjà programmé dans la semaine, contre sa limite d'envoi. Les campagnes hors
	 * limite n'y comptent pas, et une source nulle compte : `NOT IN` seul l'écarterait.
	 *
	 * Une campagne partie compte ce qu'elle a envoyé (`countSent()`), pas ce qu'elle avait programmé : les adresses
	 * qu'elle a écartées à l'envoi, faute de consentement ou au-delà de la limite, n'ont rien pris à la semaine.
	 */
	public static function countScheduled(\structure\Structure $eStructure, string $date, Campaign $eCampaignExclude = new Campaign()): int {

		return Campaign::model()
			->select(['status', 'scheduled', 'consent', 'limited'])
			->whereStructure($eStructure)
			->whereId('!=', $eCampaignExclude, if: $eCampaignExclude->notEmpty())
			->whereScheduledAt('BETWEEN', self::getWeekSql($date))
			->or(
				fn() => $this->whereSource(NULL),
				fn() => $this->whereSource('NOT IN', Campaign::getUnlimitedSources())
			)
			->getCollection()
			->sum(fn(Campaign $eCampaign) => ($eCampaign['status'] === Campaign::SENT) ? self::countSent($eCampaign) : $eCampaign['scheduled']);

	}

	/**
	 * Ce que la structure a déjà envoyé dans la semaine, contre sa limite d'envoi, à l'envoi réel de chaque campagne
	 * partie (`countSent()`). Une campagne encore programmée n'y compte pas : chacune se plafonne à son tour, au moment
	 * où elle part, sur l'offre de ce jour-là.
	 */
	public static function countSentInWeek(\structure\Structure $eStructure, string $date, Campaign $eCampaignExclude): int {

		return Campaign::model()
			->select(['scheduled', 'consent', 'limited'])
			->whereStructure($eStructure)
			->whereId('!=', $eCampaignExclude)
			->whereStatus(Campaign::SENT)
			->whereScheduledAt('BETWEEN', self::getWeekSql($date))
			->or(
				fn() => $this->whereSource(NULL),
				fn() => $this->whereSource('NOT IN', Campaign::getUnlimitedSources())
			)
			->getCollection()
			->sum(fn(Campaign $eCampaign) => self::countSent($eCampaign));

	}

	// `scheduledAt` est un datetime et `week_date_ends()` une date sans heure, que MySQL lit à minuit : sans l'heure, la
	// semaine s'arrêterait au dimanche 00:00.
	private static function getWeekSql(string $date): \Sql {

		$week = toWeek($date);

		return new \Sql(Campaign::model()->format(week_date_starts($week)).' AND '.Campaign::model()->format(week_date_ends($week).' 23:59:59'));

	}

	public static function sendConfirmed(): void {

		$cCampaign = Campaign::model()
			->select(Campaign::getSelection())
			->whereStatus(Campaign::CONFIRMED)
			->where('NOW() > scheduledAt')
			->getCollection();

		foreach($cCampaign as $eCampaign) {

			$affected = Campaign::model()
				->whereStatus(Campaign::CONFIRMED)
				->update($eCampaign, [
					'status' => Campaign::SENT,
					'sentAt' => new \Sql('NOW()')
				]);

			if($affected === 0) {
				continue;
			}

			self::sendRecipients($eCampaign);

		}

	}

	/**
	 * Le nombre d'adresses qui ont reçu la campagne. `failed` ne répond pas à la question : le webhook
	 * l'incrémente aussi à chaque retour d'erreur, longtemps après l'envoi.
	 */
	public static function countSent(Campaign $eCampaign): int {
		return $eCampaign['scheduled'] - count($eCampaign['consent']) - count($eCampaign['limited']);
	}

	/**
	 * Envoie une campagne passée à SENT à chacun de ses destinataires qui peut encore la recevoir, et
	 * pose sur elle les adresses écartées (`consent`, `limited`). Le contenu est celui de la campagne,
	 * ou celui que rend `$content` (`fn(string $to): array`, comme `setContent()`) pour un envoi
	 * programmé dont l'e-mail n'est pas un contenu d'éditeur, qui répond alors à `$replyTo`.
	 *
	 * La limite de la semaine, jugée à l'enregistrement sur l'offre de ce jour-là, se relit ici sur l'offre du jour de
	 * l'envoi : une structure qui a perdu son offre entre les deux n'envoie que ce qui lui reste, et le surplus va dans
	 * `limited`, comme la limite par contact.
	 */
	public static function sendRecipients(Campaign $eCampaign, ?\Closure $content = NULL, ?string $replyTo = NULL): void {

		$eStructure = $eCampaign['structure'];

		$eCampaign['consent'] = [];
		$eCampaign['limited'] = [];

		$weekLeft = $eCampaign->isLimited() ?
			$eStructure->getCampaignLimit() - self::countSentInWeek($eStructure, $eCampaign['scheduledAt'], $eCampaign) :
			NULL;

		foreach($eCampaign['to'] as $to) {

			$eContact = \mail\ContactLib::get($eStructure, $to);

			// Pas de consentement
			if($eContact->canSend() === FALSE) {

				$eCampaign['consent'][] = $to;
				continue;

			}

			// Quota dépassé, sauf pour une campagne hors limite
			if(
				$eCampaign->isLimited() and
				\mail\Email::model()
					->whereStructure($eStructure)
					->whereTo($to)
					->whereCampaign('!=', NULL)
					->whereSentAt('>', new \Sql('NOW() - INTERVAL 6 DAY'))
					->count() >= $eStructure->getContactLimit()
			) {

				$eCampaign['limited'][] = $to;
				continue;

			}

			if($weekLeft !== NULL and $weekLeft <= 0) {

				$eCampaign['limited'][] = $to;
				continue;

			}

			self::sendOne($eStructure, $eCampaign, $to, content: $content, replyTo: $replyTo);

			if($weekLeft !== NULL) {
				$weekLeft--;
			}

		}

		$failed = count($eCampaign['consent']) + count($eCampaign['limited']);

		if($failed > 0) {

			Campaign::model()->update($eCampaign, [
				'failed' => new \Sql('failed + '.$failed),
				'limited' => $eCampaign['limited'],
				'consent' => $eCampaign['consent']
			]);

		}

	}

	public static function sendOne(\structure\Structure $eStructure, Campaign $eCampaign, string $to, bool $test = FALSE, ?\Closure $content = NULL, ?string $replyTo = NULL): void {

		$subject = $eCampaign['subject'];

		if($test) {
			$subject = '[test] '.$subject;
		}

		$libSend = new \mail\SendLib()
			->setStructure($eStructure)
			->setReplyTo($replyTo ?? $eStructure['legalEmail'])
			->setFromName($eStructure['name'])
			->setTo($to)
			->setContent(...($content === NULL ?
				\main\MailStructureUi::format($eStructure, $subject, new \editor\ReadorFormatterUi()->getFromXml($eCampaign['content'], ['isEmail' => TRUE]), footer: \mail\ContactUi::unsubscribe($eStructure, $to)) :
				$content($to)
			));

		if($test === FALSE) {
			$libSend->setCampaign($eCampaign);
		}

		if($eCampaign['attachment']->notEmpty()) {
			$libSend->addStoredAttachment($eCampaign['attachment']);
		}

		$libSend->send();

	}

}
?>
