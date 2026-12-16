<?php
namespace proof;

/**
 * La réception des e-mails envoyés à l'adresse de dépôt d'une structure (E-3 à E-9) : chaque pièce
 * jointe devient un justificatif par la même chaîne que le dépôt, le texte d'un e-mail sans pièce
 * jointe devient un PDF, et une réponse dit à l'expéditeur ce qui a été importé.
 *
 * Brevo appelle la réception une fois par lot d'e-mails, et la rejoue tant qu'elle n'a pas abouti :
 * tout ce qui peut échouer hors de nous, le téléchargement des pièces, se fait avant la première
 * écriture, et la clé de l'e-mail arrête un rejeu qui suit une réception aboutie.
 */
class EmailLib extends EmailCrud {

	// Ce que la réponse dit quand rien n'est importé
	const EXPIRED = 'expired';
	const LIMIT = 'limit';
	const EMPTY = 'empty';

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['messageKey', 'fromName', 'fromEmail', 'subject'];
	}

	/**
	 * Traite les e-mails reçus et rend ceux qui ont été traités, chacun avec ce que sa réponse dit
	 * (`reply()`). `$download` rend le contenu d'une pièce jointe par son jeton de téléchargement.
	 *
	 * Un e-mail envoyé à plusieurs structures est traité dans chacune.
	 *
	 * @return Email[]
	 */
	public static function receive(array $payload, \Closure $download): array {

		$emails = [];

		foreach($payload['items'] as $item) {

			[$addresses, $unknown] = self::getAddresses($item['Recipients']);

			// Une seule trace par e-mail : un envoi à cent adresses inventées n'en écrit pas cent
			if($addresses === [] and $unknown === []) {
				self::trace($item, \company\ProofEmailHistory::NO_RECIPIENT);
				continue;
			}

			if($addresses === []) {
				self::trace($item, \company\ProofEmailHistory::UNKNOWN_ADDRESS, recipient: $unknown[0]);
				continue;
			}

			foreach($addresses as $eProofAddress) {

				$eEmail = self::receiveByAddress($item, $eProofAddress, $download);

				if($eEmail->notEmpty()) {
					$emails[] = $eEmail;
				}

			}

		}

		return $emails;

	}

	/**
	 * Les adresses de dépôt connues parmi les destinataires, une par structure, et les destinataires du
	 * domaine qui ne mènent à aucune. Un e-mail envoyé à l'ancienne et à la nouvelle adresse pendant les
	 * 48 h où les deux marchent n'est traité qu'une fois, et par celle qui n'a pas expiré. Un destinataire
	 * hors du domaine n'est pas rendu : c'est l'adresse d'un tiers, que la trace ne garde pas.
	 *
	 * @return array [\company\ProofAddress[], string[]]
	 */
	public static function getAddresses(array $recipients): array {

		$addresses = [];
		$unknown = [];

		foreach($recipients as $recipient) {

			if(self::isDomain($recipient) === FALSE) {
				continue;
			}

			$code = self::getCode($recipient);

			$eProofAddress = ($code === NULL) ? new \company\ProofAddress() : \company\ProofAddressLib::getByCode($code);

			if($eProofAddress->empty()) {
				$unknown[] = mb_strtolower($recipient);
				continue;
			}

			$structure = $eProofAddress['structure']['id'];

			if(
				array_key_exists($structure, $addresses) === FALSE or
				$addresses[$structure]->isExpired()
			) {
				$addresses[$structure] = $eProofAddress;
			}

		}

		return [array_values($addresses), $unknown];

	}

	private static function isDomain(string $recipient): bool {
		return str_ends_with(mb_strtolower($recipient), '@'.ProofSetting::EMAIL_DOMAIN);
	}

	/**
	 * Le code d'une adresse de dépôt : le dernier segment de la partie locale, la partie lisible ayant
	 * pu être retapée de travers ou omise (E-1b).
	 */
	public static function getCode(string $recipient): ?string {

		if(self::isDomain($recipient) === FALSE) {
			return NULL;
		}

		$recipient = mb_strtolower($recipient);
		$domain = '@'.ProofSetting::EMAIL_DOMAIN;

		$segments = explode('-', substr($recipient, 0, -strlen($domain)));
		$code = last($segments);

		if(preg_match('/^['.\company\ProofAddressLib::CODE_CHARACTERS.']{'.\company\ProofAddressLib::CODE_LENGTH.'}$/', $code) === 0) {
			return NULL;
		}

		return $code;

	}

	private static function receiveByAddress(array $item, \company\ProofAddress $eProofAddress, \Closure $download): Email {

		$eStructure = $eProofAddress['structure'];

		// Avant `connectDatabase()`, qui migre la base qu'il ouvre : une structure fermée ne reçoit
		// aucune écriture, pas même celle-là (E-8, E-9)
		if(\company\ProofAddressLib::acceptStructure($eStructure) === FALSE) {
			self::trace($item, \company\ProofEmailHistory::CLOSED, $eProofAddress);
			return new Email();
		}

		// Un avis de non-remise peut arriver sans expéditeur : rien ne dirait d'où vient le justificatif. Un
		// refus ici plutôt qu'à `build()` garde les autres e-mails du même appel
		if(self::getValue($item['From']['Address'] ?? NULL) === NULL) {
			self::trace($item, \company\ProofEmailHistory::NO_SENDER, $eProofAddress);
			return new Email();
		}

		\structure\StructureLib::connectDatabase($eStructure);

		$eEmail = self::prepare($item, $eStructure);

		// Un rejeu de Brevo, ou un appel qui en croise un autre : la réponse est déjà partie
		if(Email::model()->whereMessageKey($eEmail['messageKey'])->exists()) {
			return new Email();
		}

		// Répondre au spam confirmerait l'adresse à qui l'a envoyé
		if($item['SpamScore'] > ProofSetting::EMAIL_SPAM_SCORE) {
			self::trace($item, \company\ProofEmailHistory::SPAM, $eProofAddress);
			return new Email();
		}

		$eEmail['to'] = self::isAutomatic($item) ? NULL : self::getRecipient($eEmail['fromEmail']);
		$eEmail['eUserDepositor'] = \structure\MemberLib::getDepositor($eEmail['fromEmail'], $eStructure);
		$eEmail['isReader'] = self::isReader($eEmail['eUserDepositor'], $eStructure);

		// Une adresse expirée se retrouve sans fin et le plafond n'arrête que l'import : passé l'un ou
		// l'autre, répondre à un inconnu ferait de l'adresse un relais sans borne vers n'importe qui (R-1)
		if($eProofAddress->isExpired()) {

			if($eEmail['eUserDepositor']->empty()) {
				$eEmail['to'] = NULL;
			}

			$eEmail['reason'] = self::EXPIRED;
			$eEmail['eProofAddress'] = \company\ProofAddressLib::getCurrent($eStructure);

			return self::createOnce($eEmail);

		}

		if(self::countToday() >= ProofSetting::EMAIL_PER_DAY) {

			if($eEmail['eUserDepositor']->empty()) {
				$eEmail['to'] = NULL;
			}

			$eEmail['reason'] = self::LIMIT;

			return self::createOnce($eEmail);

		}

		// Tout ce qui peut échouer, téléchargement et PDF, passe avant la ligne de l'e-mail : un échec ne
		// laisse rien qui arrêterait le rejeu de Brevo
		$files = self::download($item, $download, $eEmail);

		if($files === [] and $eEmail['refusals'] === []) {

			$content = self::getText($item);

			if($content === NULL) {
				$eEmail['reason'] = self::EMPTY;
			} else {
				$files[] = [self::getTextName($eEmail), self::buildPdf($eEmail, $content)];
				$eEmail['text'] = TRUE;
			}

		}

		if(self::createOnce($eEmail)->empty()) {
			return new Email();
		}

		foreach($files as [$name, $content]) {
			self::createProof($eEmail, $name, $content);
		}

		// Après les justificatifs, jamais avant : le rejeu de Brevo s'arrête à la ligne de l'e-mail. Seul un e-mail
		// importé laisse sa trace, sous le plafond du jour qui borne l'import ; une adresse expirée ou le plafond
		// atteint, que rien ne borne, ont déjà leur ligne dans la structure
		self::trace($item, NULL, $eProofAddress);

		return $eEmail;

	}

	/**
	 * La trace d'un e-mail reçu (`company\ProofEmailHistory`), écarté avec son motif ou importé sans. Elle n'arrête
	 * jamais la réception, pas même une valeur que `build()` refuse : Brevo rejouerait l'appel entier, et les e-mails des
	 * autres structures avec lui. L'expéditeur y est dans les deux cas : l'administration ne lit que la base commune, et
	 * la ligne d'un e-mail importé vit dans celle de la structure.
	 */
	private static function trace(array $item, ?string $reason, \company\ProofAddress $eProofAddress = new \company\ProofAddress(), ?string $recipient = NULL): void {

		try {

			\company\ProofEmailHistoryLib::trace(new \company\ProofEmailHistory([
				'structure' => $eProofAddress->empty() ? new \structure\Structure() : $eProofAddress['structure'],
				'proofAddress' => $eProofAddress,
			]), [
				'recipient' => $recipient,
				'fromEmail' => self::getValue($item['From']['Address'] ?? NULL),
				'spamScore' => is_numeric($item['SpamScore'] ?? NULL) ? (float)$item['SpamScore'] : NULL,
				'reason' => $reason,
				'messageKey' => sha1(self::getValue($item['Uuid'])),
			]);

		} catch(\Throwable $e) {
			\dev\ErrorPhpLib::handleException($e);
		}

	}

	/**
	 * L'e-mail tel que la fiche le garde (E-6), et ce que sa réponse dira, rempli ensuite. L'expéditeur et
	 * l'objet sont coupés à ce que la table accepte plutôt que de perdre l'e-mail entier.
	 */
	private static function prepare(array $item, \structure\Structure $eStructure): Email {

		$fromName = self::getValue($item['From']['Name']);
		$subject = self::getValue($item['Subject']);

		$eEmail = new Email([
			'eStructure' => $eStructure,
			'files' => 0,
			'cProof' => new \Collection(),
			'refusals' => [],
			'reason' => NULL,
			'text' => FALSE,
			'to' => NULL,
			'eUserDepositor' => new \user\User(),
			'isReader' => FALSE,
			'eProofAddress' => new \company\ProofAddress(),
		]);

		$fw = new \FailWatch();

		$eEmail->build(self::getPropertiesCreate(), [
			'messageKey' => sha1(self::getValue($item['Uuid'])),
			'fromName' => ($fromName === NULL) ? NULL : mb_substr($fromName, 0, Email::model()->getPropertyRange('fromName')[1]),
			'fromEmail' => $item['From']['Address'],
			'subject' => ($subject === NULL) ? NULL : mb_substr($subject, 0, Email::model()->getPropertyRange('subject')[1]),
		], new \PropertyList('create'));

		$fw->validate();

		$eEmail['createdAt'] = \Clock::datetime();

		return $eEmail;

	}

	/**
	 * La ligne de l'e-mail, sous l'unicité de sa clé : de deux appels qui se croisent, un seul l'écrit,
	 * et l'autre s'arrête sans rien importer ni répondre.
	 */
	private static function createOnce(Email $eEmail): Email {

		try {
			self::create($eEmail);
		} catch(\DuplicateException) {
			return new Email();
		}

		return $eEmail;

	}

	public static function countToday(): int {

		return Email::model()
			->whereCreatedAt('>=', \Clock::date().' 00:00:00')
			->count();

	}

	/**
	 * Un e-mail que personne n'a écrit (RFC 3834) : un répondeur d'absence, un avis de non-remise, une
	 * liste de diffusion. Ses pièces s'importent, mais il ne reçoit pas de réponse, qui pourrait lui en
	 * renvoyer une à son tour.
	 */
	public static function isAutomatic(array $item): bool {

		$headers = array_change_key_case($item['Headers'], CASE_LOWER);

		$autoSubmitted = mb_strtolower(self::getValue($headers['auto-submitted'] ?? NULL) ?? 'no');
		$precedence = mb_strtolower(self::getValue($headers['precedence'] ?? NULL) ?? '');
		$sender = mb_strtolower(strstr($item['From']['Address'], '@', TRUE));

		return (
			$autoSubmitted !== 'no' or
			in_array($precedence, ['bulk', 'junk', 'list'], TRUE) or
			array_key_exists('list-id', $headers) or
			in_array($sender, ['mailer-daemon', 'postmaster'], TRUE)
		);

	}

	/**
	 * La réponse part à l'adresse qui a écrit, membre ou non (E-7b, décidé le 2026-10-28). Usurpée, elle
	 * arrive chez le titulaire de l'adresse et non chez l'usurpateur. À qui ne peut pas déposer (DM-5),
	 * elle ne dit que des nombres, sans objet ni nom de fichier, puisque l'usurpateur les choisit (R-4), et
	 * le nom de la structure, que connaît quiconque a son adresse de dépôt (R-3).
	 */
	private static function getRecipient(string $address): ?string {
		return \Filter::check('email', $address) ? $address : NULL;
	}

	/**
	 * Le déposant qui voit la comptabilité est mené à la fiche comptable, les autres à leur propre fiche
	 * dans « Mes justificatifs » (DM-5).
	 */
	private static function isReader(\user\User $eUser, \structure\Structure $eStructure): bool {

		return (
			$eUser->notEmpty() and
			\structure\MemberLib::isAccountingObserver($eUser, $eStructure)
		);

	}

	/**
	 * Les pièces jointes, téléchargées avant toute écriture. Une image collée dans le texte (citée en
	 * `cid:`) n'est pas une pièce : c'est une signature ou un logo. Une pièce d'un autre type, ou plus
	 * lourde que ce que le dépôt accepte, est refusée sans être téléchargée.
	 *
	 * @return array [nom, contenu]
	 */
	private static function download(array $item, \Closure $download, Email $eEmail): array {

		$files = [];
		$refusals = [];

		foreach($item['Attachments'] as $attachment) {

			if(self::isInline($attachment, self::getValue($item['RawHtmlBody']) ?? '')) {
				continue;
			}

			$name = \Normalizer::normalize(rawurldecode($attachment['Name']), \Normalizer::FORM_C);

			if(self::isAccepted($name, self::getValue($attachment['ContentType']) ?? '') === FALSE) {
				$refusals[] = [$name, 'File::content.type', []];
			} else if($attachment['ContentLength'] > ProofSetting::UPLOAD_SIZE) {
				$refusals[] = [$name, 'File::content.tooBig', ['size' => (int)$attachment['ContentLength']]];
			} else {
				$files[] = [$name, $download($attachment['DownloadToken'])];
			}

		}

		$eEmail['refusals'] = $refusals;
		$eEmail['files'] = count($refusals) + count($files);

		return $files;

	}

	private static function isInline(array $attachment, string $html): bool {

		// Brevo ne donne la clé qu'aux pièces citées dans le texte
		$contentId = self::getValue($attachment['ContentID'] ?? NULL);

		return (
			$contentId !== NULL and
			str_contains($html, 'cid:'.trim($contentId, '<>'))
		);

	}

	/**
	 * Le type se juge sur le contenu, par la chaîne du dépôt. Ici on écarte seulement ce qui ne peut pas
	 * en être un, par le nom et par le type annoncé, pour ne pas télécharger un tableur pour rien.
	 */
	private static function isAccepted(string $name, string $contentType): bool {

		$extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));

		return (
			in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'heic', 'heif'], TRUE) or
			in_array(mb_strtolower($contentType), ['application/pdf', 'image/jpeg', 'image/png', 'image/heic', 'image/heif'], TRUE)
		);

	}

	/**
	 * Un fichier passe par la chaîne du dépôt (`proof.p.php`, `doCreate`) : mêmes refus, mêmes plafonds,
	 * même lecture. `File::canCreate()` n'est pas appelé, il lit le rôle du membre en ligne, et il n'y en
	 * a pas : la réception est authentifiée par le jeton de Brevo, et l'adresse borne la structure.
	 */
	private static function createProof(Email $eEmail, string $name, string $content): void {

		$fw = new \FailWatch();

		// Le déposant qui ne voit pas la comptabilité ne se fait pas rendre le fichier effacé d'un autre,
		// comme au dépôt par l'écran : sa réponse mènerait à une ligne qu'il ne peut pas ouvrir. Un inconnu
		// se le fait rendre, sa réponse ne portant ni lien ni nom
		$isDepositOnly = (
			$eEmail['eUserDepositor']->notEmpty() and
			$eEmail['isReader'] === FALSE
		);

		$eFile = new File();
		$eFile->build(['content'], ['content' => $content], new \PropertyList('create', $isDepositOnly ? 'deposit' : NULL));

		$eProof = new Proof([
			'eStructure' => $eEmail['eStructure'],
			'createdBy' => $eEmail['eUserDepositor'],
		]);
		$eProof->build(ProofLib::getPropertiesCreate(), ['fileName' => $name], new \PropertyList('create'));

		$trialMax = ProofLib::getTrialDepositMax($eEmail['eStructure']);

		if($trialMax !== NULL) {
			Proof::fail('trialMax', ['max' => $trialMax]);
		}

		try {
			$fw->validate();
		} catch(\FailAction) {

			[, $fail, $arguments] = first($fw->get());

			// Le refus du dépôt reçoit l'élément et le contenu, la réponse n'a besoin que du poids
			if($fail === 'File::content.tooBig') {
				$arguments = ['size' => strlen($content)];
			}

			$eEmail['refusals'][] = [$name, $fail, $arguments];

			return;

		}

		ProofLib::create($eProof, $eFile, eEmail: $eEmail);

		$eEmail['cProof'][$eProof['id']] = $eProof;

	}

	/**
	 * Le texte d'un e-mail sans pièce jointe (E-4), en HTML d'origine si l'expéditeur en a écrit, sinon
	 * en texte. NULL quand l'e-mail n'a ni l'un ni l'autre.
	 */
	private static function getText(array $item): ?array {

		$html = self::getValue($item['RawHtmlBody']);

		if($html !== NULL) {

			$html = self::getPrintableHtml($html);

			if(trim(strip_tags($html)) !== '') {
				return ['html' => $html, 'text' => NULL];
			}

		}

		$text = self::getValue($item['RawTextBody']);

		if($text !== NULL) {
			return ['html' => NULL, 'text' => $text];
		}

		return NULL;

	}

	/**
	 * Le corps HTML de l'expéditeur, privé de ce qui ferait quitter la page au générateur de PDF. La
	 * politique de contenu de `page/pdf/email.p.php` arrête les scripts et tout chargement venu d'ailleurs,
	 * mais aucune de ses directives n'arrête une redirection par `<meta http-equiv="refresh">` : le
	 * générateur suivrait l'adresse choisie par l'expéditeur, interne comprise, et en imprimerait la
	 * réponse dans le justificatif. Le reste de la liste ouvre un autre document ou change la base des
	 * adresses de la page.
	 *
	 * Le navigateur relit ce qu'on lui rend, et un HTML nettoyé peut se lire autrement à la seconde
	 * lecture : un `<style>` pris dans `math` ou `svg` y contient du texte, puis redevient des balises une
	 * fois hors de ce contenu étranger. Les deux sont retirés, et le nettoyage se reprend jusqu'à ce que
	 * sa sortie ne change plus d'une lecture à l'autre ; un corps qui bouge encore est abandonné au
	 * profit du texte de l'e-mail.
	 */
	private static function getPrintableHtml(string $html): string {

		for($pass = 0; $pass < 5; $pass++) {

			$document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');

			foreach($document->querySelectorAll('meta, base, link, script, noscript, iframe, frame, frameset, object, embed, form, math, svg') as $node) {
				$node->remove();
			}

			$printable = $document->body->innerHTML;

			if($printable === $html) {
				return $printable;
			}

			$html = $printable;

		}

		return '';

	}

	/**
	 * Brevo écrit `null` pour un champ absent de l'e-mail (un expéditeur sans nom, un e-mail sans HTML),
	 * et un en-tête répété arrive en liste : on en garde la première valeur.
	 */
	private static function getValue(mixed $value): ?string {

		if(is_array($value)) {
			$value = first($value);
		}

		if(is_string($value) === FALSE or trim($value) === '') {
			return NULL;
		}

		return trim($value);

	}

	private static function getTextName(Email $eEmail): string {

		$name = ($eEmail['subject'] === NULL) ? '' : toFqn($eEmail['subject']);

		return ($name === '' ? 'e-mail' : $name).'.pdf';

	}

	/**
	 * Le PDF du texte (E-4), imprimé par le générateur du produit. Le corps passe par une clé à usage
	 * unique, effacée dès le PDF rendu : il ne reste nulle part ailleurs que dans le justificatif (E-6).
	 */
	private static function buildPdf(Email $eEmail, array $content): string {

		$key = 'proof-email-'.bin2hex(random_bytes(16));

		\Cache::redis()->set($key, $content + [
			'fromName' => $eEmail['fromName'],
			'fromEmail' => $eEmail['fromEmail'],
			'subject' => $eEmail['subject'],
			'createdAt' => $eEmail['createdAt'],
		], 60);

		try {
			return \overview\PdfLib::build(\Lime::getUrl().'/proof/pdf/email?key='.$key, $eEmail['subject'], NULL, NULL, isolated: TRUE);
		} finally {
			\Cache::redis()->delete($key);
		}

	}

	/**
	 * Le contenu posé par `buildPdf()`, pour la page que le générateur imprime. NULL quand la clé est
	 * inconnue ou déjà effacée.
	 */
	public static function getPdfContent(string $key): ?array {

		if(str_starts_with($key, 'proof-email-') === FALSE) {
			return NULL;
		}

		$content = \Cache::redis()->get($key);

		return is_array($content) ? $content : NULL;

	}

	/**
	 * La réponse (E-7), seulement quand `receive()` lui a trouvé un destinataire.
	 */
	public static function reply(Email $eEmail): void {

		if($eEmail['to'] === NULL) {
			return;
		}

		new \mail\SendLib()
			->setTo($eEmail['to'])
			->setContent(...new MailUi()->getReply($eEmail))
			->setAutoReplied()
			->send();

	}

}
?>
