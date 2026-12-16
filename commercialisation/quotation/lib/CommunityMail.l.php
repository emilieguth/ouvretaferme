<?php
namespace quotation;

/**
 * Les messages qu'un réseau a écrits, demandes, relances, envois du relevé et e-mails libres, et
 * le délai qui espace les relances.
 *
 * Une adresse écrite ne se relance pas avant `QuotationSetting::REMINDER_DELAY` jours. Le
 * délai ne vit qu'ici : qui relance lit `getRecent()` pour écarter ces adresses, et tout
 * envoi passe par `send()`, `sendReport()` ou `sendMessage()`, qui écrivent une ligne par message.
 */
class CommunityMailLib extends CommunityMailCrud {

	/**
	 * Les adresses relancées depuis moins de `REMINDER_DELAY` jours : adresse => dates.
	 *
	 * La date de la dernière relance et celle à partir de laquelle l'adresse redevient
	 * relançable, que l'écran affiche toutes les deux. Le tableau se lit par `findByEmail()`,
	 * ses clés étant celles de `getEmailKey()`.
	 *
	 * Le délai se compte dans la collecte qui relance : deux collectes ouvertes n'attendent pas
	 * les mêmes prix, et celle qui part la seconde n'a pas à sauter les adresses que l'autre
	 * vient d'écrire. Sans collecte, le délai se compte sur tout le réseau.
	 */
	public static function getRecent(\structure\Structure $eStructureCommunity, Collect $eCollect = new Collect()): array {

		$cCommunityMail = CommunityMail::model()
			->select([
				'email',
				'remindedAt' => new \Sql('MAX(createdAt)', 'string'),
				'remindableAt' => new \Sql('MAX(createdAt) + INTERVAL '.QuotationSetting::REMINDER_DELAY.' DAY', 'string'),
			])
			->whereCommunity($eStructureCommunity)
			->whereCollect($eCollect, if: $eCollect->notEmpty())
			->whereType('IN', [CommunityMail::REQUEST, CommunityMail::REMINDER])
			->where('createdAt > NOW() - INTERVAL '.QuotationSetting::REMINDER_DELAY.' DAY')
			->group(['email'])
			->getCollection();

		$reminded = [];

		foreach($cCommunityMail as $eCommunityMail) {
			$reminded[self::getEmailKey($eCommunityMail['email'])] = [
				'remindedAt' => $eCommunityMail['remindedAt'],
				'remindableAt' => $eCommunityMail['remindableAt'],
			];
		}

		return $reminded;

	}

	public static function send(\structure\Structure $eStructureCommunity, Collect $eCollect, string $type, array $messages): void {

		$customize = match($type) {
			CommunityMail::REQUEST => CommunityMail::CUSTOMIZE_REQUEST,
			CommunityMail::REMINDER => CommunityMail::CUSTOMIZE_REMINDER
		};

		$eCustomize = \mail\CustomizeLib::getByType($eStructureCommunity, $customize);

		foreach($messages as $message) {

			$content = new MailUi()->getCommunityInvitationMail(
				$eStructureCommunity,
				$eCollect,
				$customize,
				$message['url'],
				$message['personal'],
				...self::getCustomized($eCustomize)
			);

			new \mail\SendLib()
				->setTo($message['email'])
				->setContent(...$content)
				->send();

			self::create(new CommunityMail([
				'community' => $eStructureCommunity,
				'collect' => $eCollect,
				'type' => $type,
				'email' => $message['email'],
			]));

		}

	}

	/**
	 * Le titre et le texte qu'un réseau a écrits, en arguments nommés du rendu, ou rien : le rendu
	 * reprend alors ceux du code.
	 */
	public static function getCustomized(\mail\Customize $eCustomize): array {

		if($eCustomize->empty()) {
			return [];
		}

		return ['subject' => $eCustomize['subject'], 'template' => $eCustomize['template']];

	}

	/**
	 * Les cinq e-mails que le réseau personnalise. Le rendu reste celui de la mercuriale (`mail`) : le
	 * bouton, la phrase propre à chaque ferme, le mot joint au relevé et la confirmation d'un retrait
	 * ne dépendent pas de ce que le réseau écrit.
	 */
	public static function getCustomizeTypes(): array {

		$types = [];

		foreach(CommunityMail::CUSTOMIZE_TYPES as $type) {

			$types[$type] = [
				'variables' => array_keys(MailUi::getCustomizeVariables($type)),
				'blocks' => [],
				// `acceptWrite()` garde aussi la suppression, qui lit la personnalisation en base : la structure
				// n'y est que sa clé étrangère, et les réglages de groupe consultés ici se relisent par elle.
				'accept' => fn(\structure\Structure $eStructure): bool => \structure\StructureLib::getById($eStructure)->acceptGroupQuotation(),
				// L'identifiant vient de l'adresse du panneau : la collecte se relit bornée au réseau.
				'example' => fn(\structure\Structure $eStructure, \Element $eShop, int $example): Collect => self::getCustomizeExample($eStructure, \structure\CommunityLib::getByStructure($eStructure), ($example > 0) ? CollectLib::getByIdForCommunity($eStructure, $example) : new Collect()),
				'ui' => MailUi::class,
				'mail' => fn(\Element $eCollect, ?string $subject, string $template): array => new MailUi()->getCustomizedMail($type, $eCollect, $subject, $template),
				'label' => fn(): string => MailUi::getCustomizeLabel($type)
			];

		}

		return $types;

	}

	/**
	 * La collecte sur laquelle se montrent les e-mails : celle d'où l'on vient, déjà bornée au réseau
	 * par l'appelant, à défaut la dernière ouverte, à défaut la dernière, ou une collecte fabriquée,
	 * jamais écrite, tant que le réseau n'en a aucune. Le réseau et sa communauté sont ceux que
	 * l'appelant tient, entiers : l'e-mail lit le nom et l'adresse du réseau, et le lien sa communauté.
	 */
	public static function getCustomizeExample(\structure\Structure $eStructureCommunity, \structure\Community $eCommunity, Collect $eCollect): Collect {

		if($eCollect->empty()) {

			$mCollect = fn(): CollectModel => Collect::model()
				->select(Collect::getSelection())
				->whereCommunity($eStructureCommunity);

			$eCollect = $mCollect()
				->whereClosedAt(NULL)
				->whereEndsAt('>=', \Clock::date())
				->sort(['endsAt' => SORT_ASC, 'id' => SORT_DESC])
				->get();

			if($eCollect->empty()) {

				$eCollect = $mCollect()
					->sort(['id' => SORT_DESC])
					->get();

			}

		}

		if($eCollect->empty()) {

			$eCollect = new Collect([
				'id' => NULL,
				'community' => $eStructureCommunity,
				'name' => NULL,
				'endsAt' => date('Y-m-d', \Clock::shift('+ 14 day')),
				'closedAt' => NULL,
				'word' => NULL
			]);

		}

		$eCollect['eStructureCommunity'] = $eStructureCommunity;
		$eCollect['eCommunity'] = $eCommunity;

		return $eCollect;

	}

	/**
	 * Un e-mail de test, à l'adresse de qui le demande. Il ne s'écrit pas dans cette table : il ne
	 * compte ni dans le délai de relance (`getRecent()`) ni dans les envois du relevé (`getReported()`).
	 */
	public static function sendTest(Collect $eCollect, string $type, string $email): void {
		self::prepareTestMail(new \mail\SendLib(), $eCollect, $type, $email)->send();
	}

	/**
	 * L'e-mail de test prêt à partir. La remise se passe en argument pour qu'un test lise l'e-mail
	 * construit sans rien envoyer.
	 *
	 * Le relevé de test porte le PDF qu'une ferme a reçu ou recevra, et se rend sur sa collecte pour
	 * que le texte, la pièce et son nom disent la même date. Sans relevé à joindre, il part sans pièce
	 * et sans l'annoncer : l'e-mail montré au réseau ne doit pas promettre un document qui n'est pas là.
	 */
	public static function prepareTestMail(\mail\SendLib $libSend, Collect $eCollect, string $type, string $email): \mail\SendLib {

		$eStructureCommunity = $eCollect['eStructureCommunity'];
		$pdf = NULL;

		if($type === CommunityMail::CUSTOMIZE_REPORT) {

			$eCollectReport = self::getTestReport($eCollect);

			if($eCollectReport->notEmpty()) {
				$eCollect = self::getCustomizeExample($eStructureCommunity, $eCollect['eCommunity'], $eCollectReport);
				$pdf = PdfLib::buildCommunity($eStructureCommunity, $eCollect->getValuationDate(), PdfLib::COMMUNITY, NULL, $eCollect);
			}

		}

		[$subject, $text, $html] = new MailUi()->getCustomizedMail($type, $eCollect, ...self::getCustomized(\mail\CustomizeLib::getByType($eStructureCommunity, $type)), withAttachment: ($pdf !== NULL));

		$libSend
			->setTo($email)
			->setContent('[test] '.$subject, $text, $html);

		if($type === CommunityMail::CUSTOMIZE_REPORT) {

			$libSend
				->setFromName($eStructureCommunity['name'])
				->setReplyTo($eStructureCommunity['legalEmail']);

			if($pdf !== NULL) {
				$libSend->addAttachment($pdf, PdfLib::getCommunityFilename($eCollect['eCommunity'], $eCollect->getValuationDate(), PdfLib::COMMUNITY), 'application/pdf');
			}

		}

		return $libSend;

	}

	/**
	 * La collecte dont le relevé accompagne l'e-mail de test : celle de l'exemple quand elle est
	 * terminée, à défaut la plus récente des collectes terminées du réseau, dans l'ordre de leur
	 * onglet (`CollectLib::getCloseds()`). Seule compte une collecte dont le relevé peut partir
	 * (`acceptSendReport()`) : une collecte terminée du jour n'est gelée que la nuit suivante, une autre
	 * peut ne publier aucun prix, et la précédente montre alors le document que les fermes ont reçu.
	 * Vide quand aucune ne le peut.
	 */
	private static function getTestReport(Collect $eCollectExample): Collect {

		$cCollect = CollectLib::getCloseds(CollectLib::getByCommunity($eCollectExample['eStructureCommunity']));
		$ids = $cCollect->getIds();

		if($eCollectExample->exists() and $cCollect->offsetExists($eCollectExample['id'])) {
			$ids = array_unique([$eCollectExample['id'], ...$ids]);
		}

		foreach($ids as $id) {

			$eCollect = $cCollect[$id];

			CollectLib::fillPublished($eCollect);

			if($eCollect->acceptSendReport()) {
				return $eCollect;
			}

		}

		return new Collect();

	}

	/**
	 * Les adresses qui ont déjà reçu le relevé d'une collecte : adresse => date d'envoi.
	 *
	 * Même forme que `getRecent()`, pour être lu par `findByEmail()`.
	 */
	public static function getReported(\structure\Structure $eStructureCommunity, Collect $eCollect): array {

		$cCommunityMail = CommunityMail::model()
			->select([
				'email',
				'reportedAt' => new \Sql('MAX(createdAt)', 'string'),
			])
			->whereCommunity($eStructureCommunity)
			->whereCollect($eCollect)
			->whereType(CommunityMail::REPORT)
			->group(['email'])
			->getCollection();

		$reported = [];

		foreach($cCommunityMail as $eCommunityMail) {
			$reported[self::getEmailKey($eCommunityMail['email'])] = [
				'reportedAt' => $eCommunityMail['reportedAt'],
			];
		}

		return $reported;

	}

	/**
	 * Le relevé en pièce jointe, une ligne par adresse écrite.
	 *
	 * La ligne suit chaque message et non le lot : si l'envoi s'interrompt, les adresses
	 * déjà servies sont écrites, et le geste suivant ne part qu'aux autres.
	 */
	public static function sendReport(\structure\Structure $eStructureCommunity, \structure\Community $eCommunity, Collect $eCollect, string $pdf, array $messages): void {

		$date = $eCollect->getValuationDate();

		$eCustomize = \mail\CustomizeLib::getByType($eStructureCommunity, CommunityMail::CUSTOMIZE_REPORT);

		foreach($messages as $message) {

			$content = new MailUi()->getCommunityReportMail(
				$eStructureCommunity,
				$eCollect,
				$date,
				...self::getCustomized($eCustomize)
			);

			new \mail\SendLib()
				->setTo($message['email'])
				->setFromName($eStructureCommunity['name'])
				->setReplyTo($eStructureCommunity['legalEmail'])
				->setContent(...$content)
				->addAttachment($pdf, PdfLib::getCommunityFilename($eCommunity, $date, PdfLib::COMMUNITY), 'application/pdf')
				->send();

			self::create(new CommunityMail([
				'community' => $eStructureCommunity,
				'collect' => $eCollect,
				'type' => CommunityMail::REPORT,
				'email' => $message['email'],
				'date' => $date,
			]));

		}

	}

	/**
	 * Le titre et le contenu d'un message aux fermes, sur un `mail\Customize` qui ne s'enregistre
	 * jamais : le formulaire, son aperçu et l'envoi reprennent ainsi le `build()`, les bornes et
	 * l'aperçu de l'onglet E-mails (`mail\CustomizeUi::getPreview()`). Son type n'est celui d'aucune
	 * vente, seule chose que sa validation lise (`mail\Customize::properties()`).
	 */
	public static function getMessageCustomize(\structure\Structure $eStructureCommunity): \mail\Customize {

		return new \mail\Customize([
			'structure' => $eStructureCommunity,
			'type' => CommunityMail::MESSAGE,
			'subject' => NULL,
			'template' => '',
		]);

	}

	/**
	 * Le message qu'un réseau écrit aux fermes cochées d'une collecte
	 * (`CommunityLib::getMessageRecipients()`), une ligne par adresse écrite, comme l'envoi du relevé.
	 * Il part au nom du réseau, qui reçoit les réponses, et ne porte aucun lien de saisie : sa ligne
	 * n'entre pas dans le délai des relances, que `getRecent()` ne compte que sur les demandes et les
	 * relances.
	 *
	 * Le titre et le contenu sont ceux d'un `mail\Customize` construit sur le formulaire, que son
	 * schéma admet vides : un e-mail personnalisé reprend alors ceux du code, un message n'en a pas.
	 */
	public static function sendMessage(\structure\Structure $eStructureCommunity, Collect $eCollect, \mail\Customize $eCustomize, array $recipients): void {

		$fw = new \FailWatch();

		if($eCustomize['subject'] === NULL) {
			CommunityMail::fail('subject.empty');
		}

		if($eCustomize['template'] === '') {
			CommunityMail::fail('template.empty');
		}

		$fw->validate();

		$content = new MailUi()->getCommunityMessageMail($eStructureCommunity, $eCustomize['subject'], $eCustomize['template']);

		foreach($recipients as $recipient) {

			new \mail\SendLib()
				->setTo($recipient['email'])
				->setFromName($eStructureCommunity['name'])
				->setReplyTo($eStructureCommunity['legalEmail'])
				->setContent(...$content)
				->send();

			self::create(new CommunityMail([
				'community' => $eStructureCommunity,
				'collect' => $eCollect,
				'type' => CommunityMail::MESSAGE,
				'email' => $recipient['email'],
			]));

		}

	}

	/**
	 * Les dates de relance d'une adresse dans le tableau de `getRecent()`, NULL si elle n'y est pas.
	 */
	public static function findByEmail(array $reminded, string $email): ?array {
		return $reminded[self::getEmailKey($email)] ?? NULL;
	}

	/**
	 * Ce qui identifie une adresse pour la relance : deux adresses de même clé sont une seule
	 * boîte, relancée une fois.
	 *
	 * L'adresse se compare comme la base la compare. La collation de `email`
	 * (`utf8mb3_general_ci`) ignore la casse : `GROUP BY email` réunit déjà A@x et a@x sous
	 * l'une des deux graphies, et `mb_strtolower()` rend la même équivalence en PHP, une
	 * adresse valide ne portant que des caractères ASCII (`Filter.php`, `email`).
	 */
	public static function getEmailKey(string $email): string {
		return mb_strtolower($email);
	}

}
?>
